<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Document;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use RuntimeException;
use Throwable;

/**
 * A document issued by hand on an order, as the order screen's Issue Document form issues it, and a credit note's
 * pay-in to the customer's credit account: the one code the screen's tasks and the REST API's routes run.
 *
 * issue() takes what the form posts and reads each part only where the form shows it: a credit's corrected document,
 * its charge amounts and its destination for a credit type alone, the buyer for a sales type alone, the movement block
 * where the type shows one (OrderModel::issueFormShowsMovement()). A credit is judged, answered by
 * onDocumentBeforeIssue and numbered under the order lock, the customer's account asked before a number is drawn when
 * the note is sent there; a sales document claims the order's remaining charges through DocumentDraft. A refusal
 * throws, and nothing is issued.
 *
 * payIn() pays a committed credit note into the customer's account, a step of its own, and says what became of it.
 *
 * @since  3.0.0
 */
final class OrderDocumentIssue
{
    /**
     * How many times a credit is answered by onDocumentBeforeIssue and sized
     * under the order lock before a credit that keeps changing is refused.
     *
     * @var int
     * @since 2.0.0
     */
    private const CREDIT_ROUNDS = 3;

    /**
     * A pay-in that landed: the note's amount is in the account.
     *
     * @since 3.0.0
     */
    public const PAID_IN = 'paid_in';

    /**
     * A pay-in the note was owed nothing for: its credit is already in the account, or was refunded.
     *
     * @since 3.0.0
     */
    public const ALREADY_PAID_IN = 'already_paid_in';

    /**
     * A pay-in that did not land while the note still waits for it: the note's row offers it again.
     *
     * @since 3.0.0
     */
    public const WAITS = 'waits';

    /**
     * A pay-in refused for a note that no longer stands (voided, or gone): it waits for nothing.
     *
     * @since 3.0.0
     */
    public const REFUSED = 'refused';

    /**
     * Issue a document on an order.
     *
     * @param int $orderId The order.
     * @param string $docType The document type's alias.
     * @param int $seriesId The numbering series; 0 = the type's default series.
     * @param array $lines The lines picked, [line id => ['selected' => 1, 'quantity' => n]]: the order's own on a
     *                     sales document, the corrected document's on a credit.
     * @param array $charges The charges picked, ['shipping' => int[], 'fees' => int[]]; a credit's may carry their
     *                       'amounts' (OrderChargeLines::manualCreditPicks()), a sales document takes none.
     * @param bool $isCombined Whether a sales document also serves as delivery note.
     * @param array $movement movement_purpose, carrier_name and vehicle_number, read where the type shows the block.
     * @param string|null $printNote The printed remark, or null.
     * @param int $correctsId The document a credit corrects; read for a credit alone.
     * @param bool $toCredit Whether a credit note goes to the customer's credit account; read for a credit alone.
     * @param array $buyer The buyer block (VoidAndReplace::EDITABLE_BUYER keys), read for a sales document alone: a
     *                     credit is made out to the buyer of the document it corrects.
     * @param int $actorId Who issues it.
     *
     * @return object{document: object, credit: CreditResult|null, toCredit: bool} The issued row; for a credit, the
     *                                                                             calculation it was issued from and whether it goes to the customer's account, which payIn()
     *                                                                             then pays it into.
     *
     * @throws DocumentRefusedException|RuntimeException When the document is refused; nothing is issued.
     *
     * @since  3.0.0
     */
    public static function issue(
        int $orderId,
        string $docType,
        int $seriesId = 0,
        array $lines = [],
        array $charges = [],
        bool $isCombined = false,
        array $movement = [],
        ?string $printNote = null,
        int $correctsId = 0,
        bool $toCredit = false,
        array $buyer = [],
        int $actorId = 0,
    ): object {
        // The movement block is read only where the form shows it:
        // a hidden control still posts, and the hidden purpose list's
        // default (Sale) printed a Movement block on invoices and credits.
        $shown = OrderModel::issueFormShowsMovement(docType: $docType, isCombined: $isCombined);

        $header = [
            'is_combined' => $isCombined,
            'movement_purpose' => $shown ? ((string) ($movement['movement_purpose'] ?? '') ?: null) : null,
            'carrier_name' => $shown ? ((string) ($movement['carrier_name'] ?? '') ?: null) : null,
            'vehicle_number' => $shown ? ((string) ($movement['vehicle_number'] ?? '') ?: null) : null,
        ];

        if (!\in_array($docType, DocumentHelper::creditTypes(), true)) {
            // A sales document claims the order's remaining charges, and
            // takes no stated amount: that belongs to a credit alone. The
            // lines and charges are assembled by DocumentDraft, the same
            // assembler a proposed correction uses.
            unset($charges['amounts']);

            $language = DocumentHelper::defaultLanguageTag();
            $buyerBlock = [];

            foreach (VoidAndReplace::EDITABLE_BUYER as $key) {
                $buyerBlock[$key] = (string) ($buyer[$key] ?? '');
            }

            $document = DocumentIssuer::issue([
                'doc_type' => $docType,
                'id_order' => $orderId,
                'id_series' => $seriesId,
                'id_corrects' => 0,
                'language' => $language,
                'print_note' => $printNote,
                'lines' => DocumentDraft::lines(
                    orderId:     $orderId,
                    docType:     $docType,
                    picks:       $lines,
                    chargePicks: $charges,
                    correctsId:  0,
                    language:    $language,
                ),
            ] + $buyerBlock + $header);

            return (object) ['document' => $document, 'credit' => null, 'toCredit' => false];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $toWallet = $toCredit;

        // Only what was posted: everything that reads the order's
        // state runs under the lock below.
        $creditInput = new CreditInput(
            orderId:       $orderId,
            docType:       $docType,
            seriesId:      $seriesId,
            correctsId:    $correctsId,
            itemPicks:     $lines,
            postedCharges: $charges,
            actorId:       $actorId,
            printNote:     $printNote,
        );

        // The draft is answered by onDocumentBeforeIssue before any
        // transaction opens, so no subscriber acts inside the envelope.
        // The destination is frozen with the number (see below).
        $answeredHeader = $header;

        if ($toWallet) {
            $answeredHeader['credit_destination'] = CustomerCreditLedger::CREDIT_NOTE_DESTINATION;
        }

        $unlocked = CreditCalculator::calculate(input: $creditInput);

        if (!$unlocked->outcome->issuable()) {
            throw $unlocked->reasonKey !== ''
                ? new DocumentRefusedException(message: $unlocked->detail !== '' ? $unlocked->detail : $unlocked->operatorText(), key: $unlocked->reasonKey, values: $unlocked->reasonValues)
                : new RuntimeException($unlocked->detail);
        }

        $base = $unlocked->draft + $answeredHeader;
        $answered = [];

        $work = static function () use ($db, $orderId, $creditInput, $toWallet, $header, &$base, &$answered): array {
            // The note is judged and numbered under one order lock.
            $db->setQuery(
                'SELECT ' . $db->quoteName('id_user') . ', ' . $db->quoteName('id_currency')
                . ' FROM ' . $db->quoteName('#__alfa_orders')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $orderId . ' FOR UPDATE',
            );
            $order = $db->loadObject() ?? throw new RuntimeException("order #{$orderId} not found.");

            $result = CreditCalculator::calculate(input: $creditInput);

            if (!$result->outcome->issuable()) {
                throw $result->reasonKey !== ''
                    ? new DocumentRefusedException(message: $result->detail !== '' ? $result->detail : $result->operatorText(), key: $result->reasonKey, values: $result->reasonValues)
                    : new RuntimeException($result->detail);
            }

            if ($toWallet) {
                // The wallet is judged under the same lock, before a number is drawn.
                self::assertAccountTakesCredit(
                    orderId:      $orderId,
                    userId:       (int) $order->id_user,
                    currencyId:   (int) $order->id_currency,
                    currencyCode: (string) $result->preview->currency_code,
                    amount:       (float) $result->preview->totals->incl,
                );

                // The destination is frozen on the note with its number: until
                // its credit is paid in, the note holds its amount against what
                // the order can still give back.
                $header['credit_destination'] = CustomerCreditLedger::CREDIT_NOTE_DESTINATION;
            }

            // The credit as it stands under the lock must be the one
            // that was answered: the order may have changed since.
            if ($result->draft + $header !== $base) {
                throw new CreditChangedUnderLock(
                    draft:   $result->draft + $header,
                    refusal: new DocumentRefusedException(
                        message: "the credit for order #{$orderId} changed after it was asked about, because the order changed in the meantime; nothing was issued.",
                        key:     'COM_ALFA_CORRECTION_REASON_PREVIEW_CHANGED',
                    ),
                );
            }

            $document = DocumentIssuer::issue(draft: $answered, manageTransaction: false);

            // What landed, before it is allowed to stay. A draft can be amended
            // while it is issued. A note for the customer's account that landed
            // without that destination would hold nothing while its credit
            // waits; a note sent elsewhere that landed with it would hold its
            // amount and offer a pay-in nobody chose. So the landed value is the
            // one the operator chose, none included, whatever the draft carried
            // on its way. Refusing here still undoes the number.
            if (($document->credit_destination ?? null) !== ($toWallet ? CustomerCreditLedger::CREDIT_NOTE_DESTINATION : null)) {
                throw new DocumentRefusedException(
                    message: "credit note {$document->number_formatted} did not land with the customer credit destination it was issued with.",
                    key:     'COM_ALFA_CREDIT_DESTINATION_NOT_KEPT',
                );
            }

            return [$document, $result];
        };

        // A credit sized under the lock that is no longer the one
        // answered is answered again, outside the transaction the
        // envelope rolled back, and sized again under the lock.
        for ($round = 1; ; $round++) {
            $answered = DocumentIssuer::beforeIssue(draft: $base);

            try {
                [$document, $result] = DocumentIssuer::envelope(work: $work);

                break;
            } catch (CreditChangedUnderLock $changed) {
                if ($round >= self::CREDIT_ROUNDS) {
                    throw $changed->refusal;
                }

                $base = $changed->draft;
            }
        }

        return (object) ['document' => $document, 'credit' => $result, 'toCredit' => $toWallet];
    }

    /**
     * The credit note of an order that waits to be paid into the customer's credit account, as its row on the
     * Documents panel offers Pay in: a note of that order, issued to customer credit. Any other note's money went
     * another way, and paying it in would send it twice, so it is refused before the ledger is asked; the ledger then
     * judges the note itself ({@see self::payIn()}).
     *
     * @param int $orderId The order the request names.
     * @param int $documentId The note.
     *
     * @throws RefusedException When it is not such a note (409).
     *
     * @since  3.0.0
     */
    public static function waitingCreditNote(int $orderId, int $documentId): object
    {
        $document = DocumentHelper::getById($documentId);

        if ($document === null
            || (int) $document->id_order !== $orderId
            || ($document->credit_destination ?? null) !== CustomerCreditLedger::CREDIT_NOTE_DESTINATION) {
            throw RefusedException::conflict(code: 'not_waiting', sentence: Text::_('COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_NOT_WAITING'));
        }

        return $document;
    }

    /**
     * What a pay-in says, the Documents panel's message and the REST answer's: the amount credited and the balance, the
     * note already paid in, or why it was not.
     *
     * @param object $payIn The pay-in's outcome ({@see self::payIn()}).
     * @param object $document The note.
     * @param bool $html Whether the sentence is for a page: the note's number and the reason are escaped.
     *
     * @return array{0: string, 1: string} The sentence and its kind (success, notice, warning).
     *
     * @since  3.0.0
     */
    public static function payInSaid(object $payIn, object $document, bool $html): array
    {
        $money = DocumentMoney::formatter($document);
        $text = static fn (string $value): string => $html ? htmlspecialchars($value, ENT_QUOTES, 'UTF-8') : $value;

        return match ($payIn->state) {
            self::PAID_IN => [Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_CREDITED', $money((float) $document->total_tax_incl), $money((float) $payIn->entry->balance_after)), 'success'],
            self::ALREADY_PAID_IN => [Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_ALREADY_PAID_IN', $text((string) $document->number_formatted)), 'notice'],
            self::WAITS => [Text::sprintf('COM_ALFA_CREDIT_ACCOUNT_FAILED', $text(rtrim($payIn->reason, '.'))), 'warning'],
            default => [Text::sprintf('COM_ALFA_CREDIT_WALLET_REFUSED', $text($payIn->reason)), 'warning'],
        };
    }

    /**
     * Pay a committed credit note into the customer's credit account, and say what became of it.
     *
     * A step of its own, taken once the note is numbered and committed. The
     * note is immutable, so a credit that is not paid in never unwinds it. The
     * ledger judged the account before the number was drawn, so what can still
     * refuse the credit happened afterwards (the note voided, the account
     * blocked or deleted, a refund recorded on the order's payments), or the
     * write itself failed.
     *
     * What is true of the note once the pay-in did not land is read afresh
     * (creditNoteWaits()):
     *
     * - WAITS: the note still waits. It keeps holding what it is owed against
     *   what the order can still give back until it is paid in, voided, or a
     *   refund is recorded against it. The reason is the ledger's plain one,
     *   or COM_ALFA_CREDIT_ACCOUNT_WRITE_FAILED when the write failed. The
     *   Documents panel offers this same pay-in again; credit added by hand
     *   is tied to no note, so a later pay-in would pay the customer twice.
     * - ALREADY_PAID_IN: the note is owed nothing: its credit is already in
     *   the account (a second click, another tab) or was refunded. Nothing
     *   failed, and no failure is logged.
     * - REFUSED: the note no longer stands (voided, or gone). It waits for
     *   nothing; the reason is the ledger's.
     *
     * A pay-in that did not land and was owed something is written to the
     * credit log with its technical message, which outlives the one-shot
     * message a screen shows.
     *
     * @param object $document The committed credit note.
     *
     * @return object{state: string, entry: object|null, reason: string} PAID_IN with the ledger's entry (its
     *                                                                   balance_after), or ALREADY_PAID_IN, WAITS or REFUSED with the reason in plain words.
     *
     * @since   3.0.0
     */
    public static function payIn(object $document): object
    {
        $orderId = (int) $document->id_order;

        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $db->setQuery(
                'SELECT ' . $db->quoteName('id_user') . ' FROM ' . $db->quoteName('#__alfa_orders')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $orderId,
            );
            $entry = CustomerCreditLedger::applyCreditNote(
                document: $document,
                userId:   (int) $db->loadResult(),
            );

            return (object) ['state' => self::PAID_IN, 'entry' => $entry, 'reason' => ''];
        } catch (Throwable $e) {
            $waits = self::creditNoteWaits(documentId: (int) $document->id);

            // Owed nothing: the credit is already in the account, or was
            // refunded. The ledger refused a second credit; nothing failed.
            if ($waits === false && $e instanceof CreditNoteRefusedException) {
                return (object) ['state' => self::ALREADY_PAID_IN, 'entry' => null, 'reason' => ''];
            }

            // The document is committed; the missing wallet leg must
            // survive the one-shot flash message somewhere durable.
            CustomerCreditLedger::ensureLogger();
            Log::add(
                entry:    sprintf(
                    'Credit note %s (order %d): wallet credit of %s FAILED - %s',
                    (string) $document->number_formatted,
                    $orderId,
                    (string) $document->total_tax_incl,
                    ErrorText::of($e),
                ),
                priority: Log::ERROR,
                category: 'com_alfa.credit',
            );

            return (object) [
                'state' => $waits === true ? self::WAITS : self::REFUSED,
                'entry' => null,
                'reason' => $e instanceof CreditNoteRefusedException ? $e->reason() : Text::_('COM_ALFA_CREDIT_ACCOUNT_WRITE_FAILED'),
            ];
        }
    }

    /**
     * Whether a credit note still waits for its customer credit, asked once a pay-in did not land.
     *
     * Read afresh: the note may have been voided, paid in or refunded since
     * the caller read it. True while the note stands and is owed something;
     * false once it stands and is owed nothing; null when it no longer stands
     * (voided, or gone). A state that cannot be read is taken for a note that
     * waits, which is what it was when the pay-in began.
     *
     * @param int $documentId The credit note.
     *
     *
     * @since   2.0.0
     */
    private static function creditNoteWaits(int $documentId): ?bool
    {
        try {
            $note = DocumentHelper::getById($documentId);

            if ($note === null || (int) $note->status === DocumentHelper::STATUS_VOIDED) {
                return null;
            }

            return CustomerCreditLedger::creditNoteOwed(documentId: $documentId)->isPositive();
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Refuse a credit note that the customer's credit account cannot take.
     *
     * Asked under the order lock, before the note is numbered, by every act of
     * this screen that numbers a note for the account: Issue, and the
     * replacement of a note that was sent there. The ledger's one contract
     * answers. A check it could not make refuses the note as every other
     * answer of that check does, in the ledger's plain words, and every
     * refusal reaches staff inside the one sentence that frames them.
     *
     * @param int $orderId The order the note is issued on.
     * @param int $userId The order's customer.
     * @param int $currencyId The currency the order stores.
     * @param string $currencyCode The note's currency code, as a refusal names it.
     * @param float $amount The note's total, tax included.
     *
     *
     * @throws DocumentRefusedException When the account cannot take the note.
     *
     * @since   2.0.0
     */
    private static function assertAccountTakesCredit(int $orderId, int $userId, int $currencyId, string $currencyCode, float $amount): void
    {
        try {
            $refusal = CustomerCreditLedger::creditNoteRefusal(
                userId:       $userId,
                orderId:      $orderId,
                currencyId:   $currencyId,
                currencyCode: $currencyCode,
                amount:       $amount,
            );
        } catch (DocumentRefusedException $unchecked) {
            $refusal = $unchecked->operatorText();
        }

        if ($refusal !== null) {
            throw new DocumentRefusedException(message: $refusal, key: 'COM_ALFA_CREDIT_WALLET_REFUSED', values: [$refusal]);
        }
    }

    /**
     * The account's answer for a replacement, asked inside the Void & Replace act.
     *
     * Handed to the act (VoidAndReplace::execute()'s beforeNumbering) by the
     * screen's Void & Replace and the REST API's alike; the act asks it once
     * the source is voided and before
     * the replacement is numbered, under the order lock: what the source held
     * on the order, and what the account gave back for it, no longer count
     * against the replacement that restates them. A source that was not sent
     * to the customer's credit account asks nothing.
     *
     * @param object $source The source document, as the act locked it.
     * @param object $preview The replacement's preview.
     *
     *
     * @throws DocumentRefusedException When the account cannot take the replacement.
     * @throws RuntimeException When the order is gone.
     *
     * @since   2.0.0
     */
    public static function accountTakesReplacement(object $source, object $preview): void
    {
        if (($source->credit_destination ?? null) !== CustomerCreditLedger::CREDIT_NOTE_DESTINATION) {
            return;
        }

        $orderId = (int) $source->id_order;
        $db = Factory::getContainer()->get('DatabaseDriver');
        $db->setQuery(
            'SELECT ' . $db->quoteName('id_user') . ', ' . $db->quoteName('id_currency')
            . ' FROM ' . $db->quoteName('#__alfa_orders')
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $orderId,
        );
        $order = $db->loadObject() ?? throw new RuntimeException("order #{$orderId} not found.");

        self::assertAccountTakesCredit(
            orderId:      $orderId,
            userId:       (int) $order->id_user,
            currencyId:   (int) $order->id_currency,
            currencyCode: (string) $preview->currency_code,
            amount:       (float) $preview->totals->incl,
        );
    }
}

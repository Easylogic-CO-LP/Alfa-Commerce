<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Document;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryLineUnresolvedException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryPhysicalFloorException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryReservedFloorException;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * What staff read of a document that was refused or that failed: the one reader of what the document services throw,
 * for the screens, the REST answers and the notices.
 *
 *  - A refusal ({@see DocumentRefusedException}), wherever it stands in the chain, in its own sentence: the issuer
 *    wraps what it refuses in its own "issue failed" exception.
 *  - A refusal of the stock service, in the sentence it has for staff.
 *  - A database failure, in one sentence. Its text names tables and columns, so it goes to the documents log.
 *  - Anything else, in its own words: a plugin's onDocumentBeforeIssue listener refuses with the sentence staff are to
 *    read. What a failure puts before the words of the one it wraps ("DocumentIssuer: issue failed: ") is left out.
 *
 * Plain text: the screen that prints it escapes it.
 *
 * Usage:
 *   } catch (Throwable $e) {
 *       $app->enqueueMessage(htmlspecialchars(DocumentWords::said($e), ENT_QUOTES, 'UTF-8'), 'error');
 *   }
 *
 * @since  3.0.0
 */
final class DocumentWords
{
    /**
     * The buyer's fields of a document, by the labels its forms give them.
     *
     * @since  3.0.0
     */
    private const BUYER_FIELDS = [
        'buyer_name' => 'COM_ALFA_DOCUMENTS_FIELD_BUYER_NAME',
        'buyer_vat_number' => 'COM_ALFA_DOCUMENTS_FIELD_BUYER_VAT',
        'buyer_tax_office' => 'COM_ALFA_DOCUMENTS_FIELD_BUYER_TAX_OFFICE',
        'buyer_activity' => 'COM_ALFA_DOCUMENTS_FIELD_BUYER_ACTIVITY',
        'buyer_email' => 'JGLOBAL_EMAIL',
    ];

    /**
     * The whole of what staff read of a failure, in the request's language.
     *
     * @param Throwable $failure What was thrown.
     *
     * @since  3.0.0
     */
    public static function said(Throwable $failure): string
    {
        $sentence = self::sentence($failure);
        $own = $sentence === null ? self::own($failure) : '';

        if ($sentence === null && $own === '') {
            self::log($failure);
            $sentence = NotificationText::key('COM_ALFA_DOCUMENTS_FAILED_UNKNOWN');
        }

        StaffWords::load();

        return $sentence === null ? $own : NotificationText::readParameter($sentence);
    }

    /**
     * What staff read of a draft the issuer's preview refused; '' for one it would issue.
     *
     * @param object $preview {@see DocumentIssuer::preview()}'s answer.
     *
     * @since  3.0.0
     */
    public static function previewed(object $preview): string
    {
        return $preview->refusal_key !== ''
            ? StaffWords::of($preview->refusal_key, ...$preview->refusal_values)
            : (string) $preview->reason;
    }

    /**
     * The failure's sentence of the language file, as a language key and its values: a refusal's, the stock service's
     * or a database failure's, which writes the failure to the documents log, as its sentence says. Null when it has
     * none.
     *
     * @param Throwable $failure What was thrown.
     *
     * @return array{k: string, a: list<mixed>}|null
     *
     * @since  3.0.0
     */
    public static function sentence(Throwable $failure): ?array
    {
        $refusal = self::refusal($failure);

        if ($refusal !== null || !self::fromDatabase($failure)) {
            return $refusal;
        }

        self::log($failure);

        return NotificationText::key('COM_ALFA_DOCUMENTS_FAILED_DATABASE');
    }

    /**
     * A refusal's sentence, as a language key and its values: the one a document refusal carries, or the stock
     * service's. Null for a failure that is no refusal of either.
     *
     * @param Throwable $failure What was thrown.
     *
     * @return array{k: string, a: list<mixed>}|null
     *
     * @since  3.0.0
     */
    public static function refusal(Throwable $failure): ?array
    {
        $refused = DocumentRefusedException::in($failure);

        if ($refused !== null) {
            return NotificationText::key($refused->key(), ...$refused->values());
        }

        $stock = self::stock($failure);

        return $stock === null ? null : NotificationText::key(NotificationText::SENTENCES, $stock);
    }

    /**
     * The stock service's refusal in a failure's chain, in its words for staff: stock that reservations hold, a record
     * that would go below zero, an order line whose goods are gone, a unit without stock records, or the sentence of a
     * plugin that refused the movement. Null when the failure is none of these.
     *
     * @param Throwable $failure What was thrown.
     *
     * @return array<string, mixed>|string|null
     *
     * @since  3.0.0
     */
    public static function stock(Throwable $failure): array|string|null
    {
        for ($step = $failure; $step !== null; $step = $step->getPrevious()) {
            if ($step instanceof InventoryRefusedException) {
                return $step->sentence();
            }

            if ($step instanceof InventoryReservedFloorException || $step instanceof InventoryPhysicalFloorException
                || $step instanceof InventoryIntegrityException || $step instanceof InventoryLineUnresolvedException) {
                return $step->noticeText();
            }
        }

        return null;
    }

    /**
     * Whether the database stopped it: a failure, or one it wraps, that carries a MySQL error number.
     *
     * @param Throwable $failure What was thrown.
     *
     * @since  3.0.0
     */
    public static function fromDatabase(Throwable $failure): bool
    {
        for ($step = $failure; $step !== null; $step = $step->getPrevious()) {
            if (MysqlError::number($step) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The failure's own words, sanitised, without what the exceptions around it put before them.
     *
     * @param Throwable $failure What was thrown.
     *
     * @since  3.0.0
     */
    public static function own(Throwable $failure): string
    {
        for ($said = $failure; ($cause = $said->getPrevious()) !== null && trim($cause->getMessage()) !== ''
            && str_ends_with($said->getMessage(), $cause->getMessage()); $said = $cause);

        return trim(ErrorText::of($said));
    }

    /**
     * Fields of a document's buyer by their labels, as one value of a sentence.
     *
     * @param string[] $columns The fields' columns (buyer_name, ...).
     *
     * @return array{list: list<mixed>, sep: string, and?: string}
     *
     * @since  3.0.0
     */
    public static function buyerFields(array $columns): array
    {
        return NotificationText::join(
            items:     array_map(static fn (string $column): array => NotificationText::key(self::BUYER_FIELDS[$column]), array_values($columns)),
            separator: ', ',
        );
    }

    /**
     * Write a failure whose sentence sends staff to the documents log.
     *
     * @param Throwable $failure What was thrown.
     *
     * @since  3.0.0
     */
    public static function log(Throwable $failure): void
    {
        try {
            AlfaLog::register();
            Log::add(
                entry:    'A document was not issued, voided or shown: ' . $failure::class . ' at ' . basename($failure->getFile()) . ':' . $failure->getLine() . ': ' . ErrorText::of($failure),
                priority: Log::ERROR,
                category: 'com_alfa.documents',
            );
        } catch (Throwable) {
            // Unwritable log: the answer stands as it is.
        }
    }
}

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
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryWords;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Log\Log;
use RuntimeException;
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
     * The words of a refusal, '' for a failure: the one way the two are told apart where they are answered differently
     * (the REST API's 409 and 500).
     *
     * A refusal is one the issuer or the stock service states ({@see self::refusal()}), or a plain RuntimeException at
     * the root of what was thrown: the issuer's own statement of what a draft lacks, and what a plugin throws in
     * onDocumentBeforeIssue and the stock events to say no, in words staff read. Any other exception at the root (the
     * database's, the file system's, PHP's) is a failure.
     *
     * @param Throwable $failure What was thrown.
     *
     * @since  3.0.0
     */
    public static function refused(Throwable $failure): string
    {
        $sentence = self::refusal($failure);

        if ($sentence !== null) {
            StaffWords::load();

            return NotificationText::readParameter($sentence);
        }

        for ($root = $failure; ($cause = $root->getPrevious()) !== null; $root = $cause);

        return $root::class === RuntimeException::class && !MysqlError::stopped($failure) ? self::own($failure) : '';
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

        if ($refusal !== null || !MysqlError::stopped($failure)) {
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

        $stock = InventoryWords::refusal($failure);

        return $stock === null ? null : NotificationText::key(NotificationText::SENTENCES, $stock);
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

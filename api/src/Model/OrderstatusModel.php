<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\OrderstatusModel as AdminOrderstatusModel;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Api\Helper\ApiInclude;

/**
 * API Orderstatus model: the admin model plus resolved translations.
 *
 * Admin getItem() leaves translatable fields to the form layer (per-language
 * keys); an API item response needs them resolved in the request language,
 * which getApiItem() does for the answer alone.
 *
 * @since  2.0.0
 */
class OrderstatusModel extends AdminOrderstatusModel implements AnswersItem
{
    /**
     * The record as the REST API answers it (the administrator's getItem() stays the one every method reads):
     * get the item with translatable fields resolved to the current language.
     *
     * @param int|null $pk The record id.
     *
     * @return mixed Object on success, false on failure.
     *
     * @since  2.0.0
     */
    public function getApiItem($pk = null)
    {
        $item = $this->getItem($pk);

        if ($item && !empty($item->id)) {
            foreach (['name', 'name_customer'] as $field) {
                $item->$field = MultilingualHelper::getTranslatedValue(
                    id:                (int) $item->id,
                    tableName:         '#__alfa_orders_statuses',
                    primaryColumnName: 'id_orderstatus',
                    field:             $field,
                );
            }
        }

        if ($item && !empty($item->id)) {
            // Per-language map pruned to the status labels: the lang rows also carry the e-mails' parts, which read
            // under their own keys (email_positions_customer, email_positions_admin) in the shape their write takes.
            // Every content language's texts, only when the read asks for them (include=translations).
            if (ApiInclude::asks(ApiInclude::TRANSLATIONS)) {
                $item->translations = array_map(
                    static fn (array $row): array => array_intersect_key($row, array_flip(['name', 'name_customer'])),
                    MultilingualHelper::getMultilingualData(
                        currentId:         (int) $item->id,
                        primaryColumnName: 'id_orderstatus',
                        tableName:         '#__alfa_orders_statuses',
                    ),
                );
            }

            // Who entering the status mails: notify_customer is the customer, notifies_staff whether one of the
            // status's administrator recipients (admin_recipient_ids, hydrated by the parent) may receive mail, by
            // the definition the status e-mail reads.
            $item->notifies_staff = (int) EmailService::notifiesForStatus(statusId: (int) $item->id, customer: false);

            // The sales-document rules (rows of doc_type, id_series and their groups, the first matching row wins), as
            // its Documents tab keeps them.
            $rules = \is_string($item->issues_doc_rules ?? null) ? json_decode($item->issues_doc_rules, true) : ($item->issues_doc_rules ?? []);
            $item->issues_doc_rules = \is_array($rules) ? array_values($rules) : [];

            // The e-mails' parts in every content language, as its Emails tab keeps them: {"en_gb": {"subject": ...,
            // "<position>": html, "_show_<part>": "1" or "0"}}, the customer's and the staff's.
            foreach (self::emailPositionsOf(statusId: (int) $item->id) as $field => $languages) {
                $item->$field = $languages;
            }
        }

        return $item;
    }

    /**
     * A status's e-mail parts by language, the customer's and the staff's: each language's stored parts, a language
     * with none left out.
     *
     * @param int $statusId The status.
     *
     * @return array{email_positions_customer: array<string, array<string, string>>, email_positions_admin: array<string, array<string, string>>}
     *
     * @since  2.3.0
     */
    public static function emailPositionsOf(int $statusId): array
    {
        $positions = ['email_positions_customer' => [], 'email_positions_admin' => []];

        foreach (MultilingualHelper::getMultilingualData(currentId: $statusId, primaryColumnName: 'id_orderstatus', tableName: '#__alfa_orders_statuses') as $language => $row) {
            foreach (array_keys($positions) as $field) {
                $parts = json_decode((string) ($row[$field] ?? ''), true);

                if (\is_array($parts) && $parts !== []) {
                    $positions[$field][(string) $language] = array_map('strval', $parts);
                }
            }
        }

        return $positions;
    }
}

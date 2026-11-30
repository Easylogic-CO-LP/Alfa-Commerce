<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Inventory;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;

/**
 * The bell notice of the stock check, by the rule of the dashboard's Stock tile (StockAuditStore::attention()): raised
 * when the stored result has inconsistencies or the last run failed, brought up to date when that changes, withdrawn
 * when neither is left (ConditionNotice::follow()); never for a check that never ran. Written by the check's job from
 * the result it just kept, and when a run fails for good or staff resolve a failed one, never from a page. Its facts are
 * the categories found and the failure, not their counts, so a count that moves within the same categories does not
 * ring the bell again; a new category or a failure does. Super Users see it and open the stock check from it.
 *
 * @since  2.3.0
 */
final class StockAuditNotice
{
    /**
     * The notice's dedup key.
     *
     * @since  2.3.0
     */
    public const KEY = 'stock-audit';

    /**
     * The fact of a last run that failed, beside the categories found.
     *
     * @since  2.3.0
     */
    public const FACT_FAILED = 'failed';

    /**
     * Follow where the check stands: raise, update or withdraw the notice.
     *
     * @param array $status A status, as StockAuditStore::status() answers it.
     *
     * @return list<string> The facts it names; empty when it is withdrawn.
     *
     * @since  2.3.0
     */
    public static function follow(array $status): array
    {
        $attention = StockAuditStore::attention(status: $status);
        $failure = StockAuditStore::failureWords(status: $status);
        $facts = array_keys($attention['counts']);
        $sentences = [];

        // The counts and the failure as keys and parameters: the notice is said in its reader's language.
        if ($attention['counts'] !== []) {
            $sentences[] = NotificationText::key('COM_ALFA_NOTIFY_STOCK_AUDIT_MSG', StockAuditStore::sentence(counts: $attention['counts']));
        }

        if ($failure !== '') {
            $facts[] = self::FACT_FAILED;
            $sentences[] = NotificationText::key('COM_ALFA_NOTIFY_STOCK_AUDIT_FAILED_MSG', $failure instanceof NotificationText ? $failure->parameter() : $failure);
        }

        ConditionNotice::follow(
            key: self::KEY,
            facts: $facts,
            push: static fn () => NotificationHelper::push(
                dedupKey: self::KEY,
                title: NotificationText::of('COM_ALFA_NOTIFY_STOCK_AUDIT_TITLE'),
                options: [
                    'group' => NotificationHelper::GROUP_GENERAL,
                    'severity' => 'warning',
                    'message' => NotificationText::sentences(...$sentences),
                    'url' => 'index.php?option=com_alfa&view=inventoryaudit',
                    'dismissible' => true,
                    'view' => ['action' => 'core.admin', 'asset' => 'com_alfa'],
                    'link' => ['action' => 'core.admin', 'asset' => 'com_alfa'],
                ],
            ),
        );

        return $facts;
    }
}

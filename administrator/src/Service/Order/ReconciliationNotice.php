<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;

/**
 * The bell notice of the orders' reconciliation check, by the rule of the Dashboard's Reconciliation tile
 * (ReconciliationStore::attention()): raised when the kept result lists orders that need reconciliation or are
 * overpaid, or the last run failed; brought up to date when that changes; withdrawn when neither is left
 * (ConditionNotice::follow()); never for a check that never ran. Written by the check's job from the result it just
 * kept, and when a run fails for good or staff resolve a failed one, never from a page. Its facts are the kinds found
 * and the failure, not the counts, so a count that moves within the same kinds does not ring the bell again. Seen by who
 * may view orders; it opens the orders list with the filter of the first kind found.
 *
 * @since  2.3.0
 */
final class ReconciliationNotice
{
    /**
     * The notice's dedup key.
     *
     * @since  2.3.0
     */
    public const KEY = 'order-reconciliation';

    /**
     * The fact of a last run that failed, beside the kinds found.
     *
     * @since  2.3.0
     */
    public const FACT_FAILED = 'failed';

    /**
     * Follow where the check stands: raise, update or withdraw the notice.
     *
     * @param array $status A status, as ReconciliationStore::status() answers it.
     *
     * @return list<string> The facts it names; empty when it is withdrawn.
     *
     * @since  2.3.0
     */
    public static function follow(array $status): array
    {
        $attention = ReconciliationStore::attention(status: $status);
        $failure = ReconciliationStore::failureWords(status: $status);
        $facts = array_keys($attention['counts']);
        $sentences = [];

        // The counts and the failure as keys and parameters: the notice is said in its reader's language.
        if ($attention['counts'] !== []) {
            $sentences[] = NotificationText::key('COM_ALFA_NOTIFY_RECONCILIATION_MSG', ReconciliationStore::sentence(counts: $attention['counts']));
        }

        if ($failure !== '') {
            $facts[] = self::FACT_FAILED;
            $sentences[] = NotificationText::key('COM_ALFA_NOTIFY_RECONCILIATION_FAILED_MSG', $failure instanceof NotificationText ? $failure->parameter() : $failure);
        }

        $filter = isset($attention['counts'][ReconciliationStore::SECTION_NEEDS]) || $attention['counts'] === [] ? 'reconciliation' : 'overpaid';

        ConditionNotice::follow(
            key: self::KEY,
            facts: $facts,
            push: static fn () => NotificationHelper::push(
                dedupKey: self::KEY,
                title: NotificationText::of('COM_ALFA_NOTIFY_RECONCILIATION_TITLE'),
                options: [
                    'group' => NotificationHelper::GROUP_ORDERS,
                    'severity' => isset($attention['counts'][ReconciliationStore::SECTION_NEEDS]) ? 'danger' : 'warning',
                    'message' => NotificationText::sentences(...$sentences),
                    'url' => 'index.php?option=com_alfa&view=orders&filter[' . $filter . ']=1',
                    'dismissible' => true,
                    'view' => ['action' => 'alfa.orders.view', 'asset' => 'com_alfa'],
                    'link' => ['action' => 'alfa.orders.view', 'asset' => 'com_alfa'],
                ],
            ),
        );

        return $facts;
    }
}

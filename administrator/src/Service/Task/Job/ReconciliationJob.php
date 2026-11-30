<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\Enqueued;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationNotice;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResultJob;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredStep;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettleListener;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettlement;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;

/**
 * Check the orders' reconciliation: every order walked by id a batch at a time, the orders the facts call broken and
 * the orders holding more than they ask kept (ReconciliationStore) for the orders list's two attention filters, the
 * Dashboard tile and the bell, which read nothing else. Owed once a day (the span of its policy), a few minutes after a
 * write that can change an order's facts, by "Check again" on the list and the tile; one job, a second ask joining it.
 *
 * Each step reads the next orders by id after a cursor, the runner sizing the batch by the time the last one took; of
 * those, the ones that can carry a verdict (an issued document, or a completed payment) are judged by the same class
 * the order screen asks (ReconciliationFacts), and an order that names no currency is listed with the orders that need
 * reconciliation, as the list always listed it. A change made while a run is on leaves its result out of date, and the
 * run owes the next one. Light: it reads, and writes the result only.
 *
 * @since  2.3.0
 */
final class ReconciliationJob extends StoredResultJob implements TaskSettleListener
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'order.reconciliation';

    /**
     * The orders a first step reads: a batch, from which the runner sizes the next by the time it took.
     *
     * @since  2.3.0
     */
    private const FIRST_BATCH = 100;

    /**
     * Owe a check: the job, or the one already waiting or running.
     *
     * @since  2.3.0
     */
    public static function enqueue(): Enqueued
    {
        return ReconciliationStore::owe();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_ORDER_RECONCILIATION', weight: JobPolicy::LIGHT, priority: 5, initialUnits: self::FIRST_BATCH, rerunOnMerge: false, everyMinutes: 1440);
    }

    public function total(JobRun $run): int
    {
        $state = self::stateOf(run: $run);

        // One unit an order, as the run counted them when it began.
        return $state === null ? self::orderCount(db: Factory::getContainer()->get('DatabaseDriver')) : (int) ($state['total'] ?? 0);
    }

    protected function store(DatabaseDriver $db): StoredResult
    {
        return new ReconciliationStore(db: $db);
    }

    protected function begin(DatabaseDriver $db): array
    {
        return ['after' => 0, 'total' => self::orderCount(db: $db)];
    }

    protected function step(DatabaseDriver $db, array $state, int $units): StoredStep
    {
        $ids = array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_orders')
            . ' WHERE ' . $db->quoteName('id') . ' > ' . (int) $state['after'] . ' ORDER BY ' . $db->quoteName('id'),
            0,
            $units,
        )->loadColumn() ?: []);
        $needs = [];
        $overpaid = [];

        if ($ids !== []) {
            $list = implode(',', $ids);

            // An order that names no currency has no facts to be judged by: it needs repair before anything else.
            foreach ($db->setQuery(
                'SELECT ' . $db->quoteName('o.id') . ' FROM ' . $db->quoteName('#__alfa_orders', 'o')
                . ' WHERE ' . $db->quoteName('o.id') . ' IN (' . $list . ')'
                . ' AND NOT EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_currencies', 'c') . ' WHERE ' . $db->quoteName('c.id') . ' = ' . $db->quoteName('o.id_currency') . ')',
            )->loadColumn() ?: [] as $id) {
                $needs[(int) $id] = true;
            }

            // Only an order with an issued document can carry a verdict, and only one with a completed payment can be
            // overpaid: those two tests are provable supersets of the answer, the facts still decide.
            $candidates = $db->setQuery(
                'SELECT ' . $db->quoteName('o.id') . ' FROM ' . $db->quoteName('#__alfa_orders', 'o')
                . ' WHERE ' . $db->quoteName('o.id') . ' IN (' . $list . ')'
                . ' AND (EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_documents', 'd') . ' WHERE ' . $db->quoteName('d.id_order') . ' = ' . $db->quoteName('o.id')
                . ' AND ' . $db->quoteName('d.status') . ' = ' . DocumentHelper::STATUS_ISSUED . ')'
                . ' OR EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_order_payments', 'p') . ' WHERE ' . $db->quoteName('p.id_order') . ' = ' . $db->quoteName('o.id')
                . ' AND ' . $db->quoteName('p.payment_type') . ' = ' . $db->quote('payment') . ' AND ' . $db->quoteName('p.transaction_status') . ' = ' . $db->quote('completed') . '))',
            )->loadColumn() ?: [];

            foreach (ReconciliationFacts::forOrders(array_map('intval', $candidates)) as $orderId => $facts) {
                if ($facts->needs_reconciliation) {
                    $needs[(int) $orderId] = true;
                }

                if ($facts->overpaid) {
                    $overpaid[(int) $orderId] = true;
                }
            }

            $state['after'] = (int) end($ids);
        }

        ksort($needs);
        ksort($overpaid);
        $rows = array_filter([
            ReconciliationStore::SECTION_NEEDS => array_map(static fn (int $id): array => ['id' => $id], array_keys($needs)),
            ReconciliationStore::SECTION_OVERPAID => array_map(static fn (int $id): array => ['id' => $id], array_keys($overpaid)),
        ]);

        return new StoredStep(state: $state, units: \count($ids), done: \count($ids) < $units, rows: $rows);
    }

    protected function kept(StoredResult $store, array $summary): void
    {
        ReconciliationNotice::follow(status: $store->status());

        // A change made while the run was on is not in what it kept: the next run is owed.
        $stale = $store->staleSince();

        if ($stale !== null && $stale >= (string) $summary['now']) {
            ReconciliationStore::owe(minutes: ReconciliationStore::CHANGE_MINUTES);
        }
    }

    protected function sentence(array $summary): ?NotificationText
    {
        $counts = ReconciliationStore::counts(summary: $summary);

        return $counts === [] ? null : NotificationText::of(NotificationText::SENTENCES, ReconciliationStore::sentence(counts: $counts));
    }

    /**
     * A run ended failed for good, or staff marked a failed one resolved: the bell follows where the check now stands.
     *
     * @param TaskSettlement $settlement What happened.
     *
     * @since  2.3.0
     */
    public function settled(TaskSettlement $settlement): void
    {
        ReconciliationNotice::follow(status: (new ReconciliationStore())->status());
    }

    /**
     * The shop's orders, the progress's total.
     *
     * @param DatabaseDriver $db The connection.
     *
     * @since  2.3.0
     */
    private static function orderCount(DatabaseDriver $db): int
    {
        return (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_orders'))->loadResult();
    }
}

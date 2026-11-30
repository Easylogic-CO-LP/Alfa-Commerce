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
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditNotice;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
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
 * Check the stock: the inventory audit of the whole catalogue in bounded steps, its result kept (StockAuditStore) for
 * the stock check page, the dashboard tile and the bell, which read nothing else. Owed by the runner once a day (the
 * span of its policy), queued by "Check again" on the page and the tile and after a repair made on the page (one job:
 * a second ask joins the one waiting, and one made once it has started runs it once more from the start when it ends),
 * and runnable from Background.
 *
 * Each step audits the next batch of item ids the audit covers (the catalogue's items and every item the stock records,
 * movements, open reservations, order lines and open holds name, InventoryIntegrityReader::idsAfter()), the runner
 * sizing the batch by the time the last one took, and gathers the batch's findings beside the kept result. A step runs
 * in the runner's chunk transaction, so every figure it compares is read at one moment, the batch's; a finding is about
 * the items of its batch alone, so the batches together are the whole audit, in the reader's order. The inventory
 * version is read when the run begins: a stock command journaled after it leaves the kept result out of date. Light:
 * it reads, and writes the result only.
 *
 * It hears how its runs end (TaskSettleListener): a run that failed for good, and a failed one staff marked resolved,
 * bring the bell in line with where the check then stands.
 *
 * @since  2.3.0
 */
final class StockAuditJob extends StoredResultJob implements TaskSettleListener
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'stock.audit';

    /**
     * The items a first step audits: a batch, from which the runner sizes the next by the time it took.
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
        return StockAuditStore::owe();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_STOCK_AUDIT', weight: JobPolicy::LIGHT, priority: 5, initialUnits: self::FIRST_BATCH, rerunOnMerge: true, everyMinutes: 1440);
    }

    public function total(JobRun $run): int
    {
        $state = self::stateOf(run: $run);

        // One unit an item; the items as the run counted them when it began.
        return $state === null ? self::itemCount(db: Factory::getContainer()->get('DatabaseDriver')) : (int) ($state['total'] ?? 0);
    }

    protected function store(DatabaseDriver $db): StoredResult
    {
        return new StockAuditStore(db: $db);
    }

    protected function begin(DatabaseDriver $db): array
    {
        return [
            'version' => InventoryAvailabilityService::inventoryVersion(db: $db),
            'after' => 0,
            'total' => self::itemCount(db: $db),
            'scanned' => ['units' => 0, 'rows' => 0],
            'products' => [],
        ];
    }

    protected function step(DatabaseDriver $db, array $state, int $units): StoredStep
    {
        $reader = new InventoryIntegrityReader(db: $db);
        $ids = $reader->idsAfter(after: (int) $state['after'], limit: $units);
        $rows = [];

        if ($ids !== []) {
            $report = $reader->audit(itemIds: $ids);

            foreach ([...$report['findings'], ...$report['classifications']] as $section => $found) {
                if ($found === []) {
                    continue;
                }

                $rows[(string) $section] = $found;
                // The products a section names: the batches name disjoint products, so their counts add up.
                $named = \count(array_unique(array_filter(array_map(static fn (array $finding): int => (int) $finding['item_id'], $found))));
                $state['products'][(string) $section] = (int) ($state['products'][(string) $section] ?? 0) + $named;
            }

            $state['scanned']['units'] = (int) $state['scanned']['units'] + (int) $report['scanned']['units'];
            $state['scanned']['rows'] = (int) $state['scanned']['rows'] + (int) $report['scanned']['rows'];
            $state['after'] = (int) end($ids);
        }

        $done = \count($ids) < $units;
        $facts = [];

        if ($done) {
            foreach (StockAuditStore::sections() as $section) {
                $facts[$section] = ['products' => (int) ($state['products'][$section] ?? 0)];
            }
        }

        return new StoredStep(state: $state, units: \count($ids), done: $done, rows: $rows, sections: $facts);
    }

    protected function describe(DatabaseDriver $db, array $state): array
    {
        return ['version' => (int) $state['version'], 'scanned' => $state['scanned']];
    }

    protected function kept(StoredResult $store, array $summary): void
    {
        StockAuditNotice::follow(status: $store->status());
    }

    protected function sentence(array $summary): ?NotificationText
    {
        $counts = StockAuditStore::counts(summary: $summary);

        return $counts === [] ? null : NotificationText::of(NotificationText::SENTENCES, StockAuditStore::sentence(counts: $counts));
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
        StockAuditNotice::follow(status: (new StockAuditStore())->status());
    }

    /**
     * The catalogue's items, the progress's total: the items a stock record of a removed item names are walked beyond it.
     *
     * @param DatabaseDriver $db The connection.
     *
     * @since  2.3.0
     */
    private static function itemCount(DatabaseDriver $db): int
    {
        return (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items'))->loadResult();
    }
}

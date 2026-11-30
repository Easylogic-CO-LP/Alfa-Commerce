<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Background\Enqueued;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditNotice;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResultJob;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredStep;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettleListener;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettlement;
use Joomla\Database\DatabaseDriver;

/**
 * Check the prices: the whole price check computed in bounded steps from a checkpoint, its result stored
 * (PriceAuditStore) for the price check page, the dashboard tile and the bell, which read nothing else. Owed by the
 * runner once a day (the span of its policy), queued by "Check again" on the page and the tile (one job: a second ask
 * joins the one waiting, and one made once it has started runs it once more from the start when it ends), and runnable
 * from Background; every trigger runs this same handler.
 *
 * The steps, in order: each section read as a set, its count in one statement with its first page, then its rows a page
 * at a time in a fixed order, each page after the last row of the one before (one unit a section); then the sale rows,
 * read by id after a cursor and judged by the engine a batch at a time, every one of them (one unit a row), the runner
 * sizing the batches by the time the last one took; last the price index counters, with which the result is kept whole
 * and the bell notice brought in line. Each step's findings are gathered beside the kept result as they are found
 * ({@see StoredResultJob}), so the checkpoint holds where the check is and never its findings, the previous complete
 * result stays readable while a run is in progress, and a run that stops goes on from its checkpoint. The sale rows
 * are counted once, when the run begins. Light: it reads and prices, it writes the result only.
 *
 * It hears how its runs end (TaskSettleListener): a run that failed for good, and a failed one staff marked resolved,
 * bring the bell in line with where the check then stands, as the last step does with a stored result.
 *
 * @since  2.3.0
 */
final class PriceAuditJob extends StoredResultJob implements TaskSettleListener
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'price.audit';

    /**
     * The rows a first chunk reads: a batch, from which the runner sizes the next by the time it took.
     *
     * @since  2.3.0
     */
    private const FIRST_BATCH = 50;

    /**
     * Owe a check: the job, or the one already waiting or running.
     *
     * @since  2.3.0
     */
    public static function enqueue(): Enqueued
    {
        return BackgroundWork::core()->job(self::NAME)->enqueue();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_PRICE_AUDIT', weight: JobPolicy::LIGHT, priority: 5, initialUnits: self::FIRST_BATCH, rerunOnMerge: true, ownTransactions: true, everyMinutes: 1440);
    }

    public function total(JobRun $run): int
    {
        $state = self::stateOf(run: $run);

        // One unit a set section, one a sale row, one the index; the sale rows as the run counted them when it began.
        return \count(PriceAudit::SET_SECTIONS) + ($state === null ? PriceAudit::begin()->saleCount() : (int) ($state['sales'] ?? 0)) + 1;
    }

    protected function store(DatabaseDriver $db): StoredResult
    {
        return new PriceAuditStore(db: $db);
    }

    protected function begin(DatabaseDriver $db): array
    {
        $audit = PriceAudit::begin(db: $db);

        return [
            'now' => $audit->now(),
            'context' => $audit->context(),
            'options' => $audit->optionsUsed(),
            'phase' => 'sets',
            'section' => 0,
            'page' => 0,
            'after' => null,
            'sale' => 0,
            'sales' => $audit->saleCount(),
            'engine' => ['runs' => 0, 'unchecked' => 0],
        ];
    }

    protected function step(DatabaseDriver $db, array $state, int $units): StoredStep
    {
        $audit = PriceAudit::resume(db: $db, state: $state);

        if ($state['phase'] === 'sets') {
            $key = PriceAudit::SET_SECTIONS[(int) $state['section']];
            $facts = [];
            $page = ['rows' => [], 'after' => null];
            $sectionDone = false;

            // The section's first page: its count, in one statement; a section that counts none is not paged.
            if ((int) $state['page'] === 0) {
                $count = $audit->count(section: $key);
                $facts[$key] = ['count' => (int) $count['count'], 'available' => $audit->available(section: $key)] + (isset($count['taxes']) ? ['taxes' => (int) $count['taxes']] : []);
                $sectionDone = (int) $count['count'] === 0;
            }

            if (!$sectionDone) {
                $page = $audit->page(section: $key, after: \is_array($state['after']) ? $state['after'] : null, limit: $units);
                $sectionDone = \count($page['rows']) < $units;
            }

            $state['page'] = (int) $state['page'] + 1;
            $state['after'] = $page['after'] ?? $state['after'];

            if ($sectionDone) {
                $state['section'] = (int) $state['section'] + 1;
                $state['page'] = 0;
                $state['after'] = null;

                if ((int) $state['section'] >= \count(PriceAudit::SET_SECTIONS)) {
                    $state['phase'] = 'sales';
                }
            }

            return new StoredStep(state: $state, units: $sectionDone ? 1 : 0, rows: $page['rows'] === [] ? [] : [$key => $page['rows']], sections: $facts);
        }

        if ($state['phase'] === 'sales') {
            $rows = $audit->saleRows(after: (int) $state['sale'], limit: $units);
            $judged = $audit->judgeSales(rows: $rows);
            $state['engine']['runs'] = (int) $state['engine']['runs'] + (int) $judged['runs'];
            $state['engine']['unchecked'] = (int) $state['engine']['unchecked'] + (int) $judged['unchecked'];
            $facts = [];

            if ($rows !== []) {
                $state['sale'] = (int) end($rows)->id;
            }

            if (\count($rows) < $units) {
                $state['phase'] = 'index';
                // The sale sections are counted by the rows they found.
                $facts = array_fill_keys(PriceAudit::SALE_SECTIONS, ['available' => true]);
            }

            return new StoredStep(state: $state, units: \count($rows), rows: array_filter((array) $judged['sections']), sections: $facts);
        }

        // The last step: the index counters, then the result kept whole and the bell brought in line with it.
        $state['index'] = $audit->index();

        return new StoredStep(state: $state, units: 1, done: true);
    }

    protected function describe(DatabaseDriver $db, array $state): array
    {
        return [
            'context' => $state['context'],
            'options' => $state['options'],
            'engine' => $state['engine'],
            'index' => $state['index'] ?? [],
        ];
    }

    protected function kept(StoredResult $store, array $summary): void
    {
        PriceAuditNotice::follow(status: $store->status());
    }

    protected function sentence(array $summary): ?NotificationText
    {
        return PriceAudit::counts(summary: $summary) === [] ? null : NotificationText::of(NotificationText::SENTENCES, PriceAudit::sentence(summary: $summary));
    }

    /**
     * A run ended failed for good, or staff marked a failed one resolved: the bell follows where the check now stands
     * (raised with the failure, or back to the findings of the stored result, or withdrawn).
     *
     * @param TaskSettlement $settlement What happened.
     *
     * @since  2.3.0
     */
    public function settled(TaskSettlement $settlement): void
    {
        PriceAuditNotice::follow(status: (new PriceAuditStore())->status());
    }
}

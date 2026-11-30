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
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFigures;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResultJob;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredStep;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\Database\DatabaseDriver;

/**
 * Compute the Dashboard's figures: the four tiles, and for each period the switcher offers (DashboardPeriod::OPTIONS)
 * the takings chart's series and every signal of the alert strip, kept (DashboardFiguresStore) for core's cards, which
 * read nothing else. Owed every hour (the span of its policy), by a Dashboard opened on figures out of date
 * (DashboardFiguresStore::owedOnOpening()), and by its Refresh; one job, a second ask joining the one waiting, and one
 * made once it has started running it once more from the start when it ends.
 *
 * One figure a step, the runner sizing how many a chunk computes by the time the last took: each step is one or two
 * statements of DashboardFigures or DashboardStatsService, so no figure waits for another inside one long piece. The
 * signals judge everything they look at: the best seller running low is looked for among every product sold in the
 * window, the promotion that gives away more than it carries among every rule used in it. The figures gather in the
 * checkpoint (a few kilobytes) and are kept whole with the last step. Light: it reads, and writes the figures only.
 *
 * @since  2.3.0
 */
final class DashboardFiguresJob extends StoredResultJob
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'dashboard.figures';

    /**
     * Owe the figures: the job, or the one already waiting or running.
     *
     * @since  2.3.0
     */
    public static function enqueue(): Enqueued
    {
        return DashboardFiguresStore::owe();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_DASHBOARD_FIGURES', weight: JobPolicy::LIGHT, priority: 6, initialUnits: 1, rerunOnMerge: true, everyMinutes: 60);
    }

    public function total(JobRun $run): int
    {
        $state = self::stateOf(run: $run);

        // One unit a figure.
        return \count($state === null ? self::figures() : (array) ($state['steps'] ?? []));
    }

    protected function store(DatabaseDriver $db): StoredResult
    {
        return new DashboardFiguresStore(db: $db);
    }

    protected function begin(DatabaseDriver $db): array
    {
        return [
            'steps' => self::figures(),
            'index' => 0,
            'date' => DashboardFiguresStore::shopDay(),
            'version' => (new DashboardFiguresStore(db: $db))->inventoryVersion(),
            'tiles' => [],
            'any' => [],
            'periods' => [],
        ];
    }

    protected function step(DatabaseDriver $db, array $state, int $units): StoredStep
    {
        $steps = (array) $state['steps'];
        $from = (int) $state['index'];
        $to = min(\count($steps), $from + $units);

        for ($index = $from; $index < $to; $index++) {
            [$kind, $name, $days] = explode(':', (string) $steps[$index]) + [2 => '0'];
            $days = (int) $days;

            switch ($kind) {
                case 'tile':
                    $state['tiles'][$name] = match ($name) {
                        'orders_today' => DashboardFigures::ordersToday(),
                        'orders_awaiting' => DashboardFigures::ordersAwaiting(),
                        'takings_today' => DashboardFigures::takingsToday(),
                        'low_stock' => DashboardFigures::lowStockUnits(),
                        default => null,
                    };

                    break;

                case 'money':
                    $state['periods'][$days]['money'] = (new DashboardStatsService($days))->money();

                    break;

                case 'signal':
                    // A signal of no window reads none: any period's service answers it.
                    $finding = (new DashboardStatsService($days === 0 ? DashboardPeriod::DEFAULT_DAYS : $days))->signal(key: $name);

                    if ($days === 0) {
                        $state['any'][$name] = $finding;
                    } else {
                        $state['periods'][$days]['signals'][$name] = $finding;
                    }

                    break;
            }
        }

        $state['index'] = $to;

        return new StoredStep(state: $state, units: $to - $from, done: $to >= \count($steps));
    }

    protected function describe(DatabaseDriver $db, array $state): array
    {
        $periods = [];

        foreach ((array) $state['periods'] as $days => $period) {
            $periods[(int) $days] = [
                'money' => (array) ($period['money'] ?? []),
                'signals' => array_values(array_filter((array) ($period['signals'] ?? []))),
            ];
        }

        return [
            'version' => (int) $state['version'],
            'figures' => [
                'date' => (string) $state['date'],
                'tiles' => (array) $state['tiles'],
                'any' => array_values(array_filter((array) $state['any'])),
                'periods' => $periods,
            ],
        ];
    }

    /**
     * The figures a run computes, in order, one a step: kind:name[:days].
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    private static function figures(): array
    {
        $steps = ['tile:orders_today', 'tile:orders_awaiting', 'tile:takings_today', 'tile:low_stock'];

        foreach (DashboardStatsService::SIGNALS_ANY_PERIOD as $signal) {
            $steps[] = 'signal:' . $signal . ':0';
        }

        foreach (array_keys(DashboardPeriod::OPTIONS) as $days) {
            $steps[] = 'money:period:' . (int) $days;

            foreach (DashboardStatsService::SIGNALS_OF_PERIOD as $signal) {
                $steps[] = 'signal:' . $signal . ':' . (int) $days;
            }
        }

        return $steps;
    }
}

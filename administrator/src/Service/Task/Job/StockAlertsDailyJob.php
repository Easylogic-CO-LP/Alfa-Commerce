<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\StockAlert\BuyableUnit;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;

/**
 * stock.alerts_daily: the back-in-stock requests looked over once a day, two things in one walk.
 *
 * The sent ones end: kept the days Options give (Stock: Keep sent requests for), then deleted with their address. One
 * whose e-mail did not go ends once no task could send it any more ({@see StockAlerts::deleteEnded()}).
 *
 * The waiting ones are looked at again: a unit that came back in stock while it could not be bought (the product
 * unpublished, outside its period, with no price) has no later rise to wait for. A unit somebody waits for that is on
 * sale now ({@see BuyableUnit::onSale()}) is owed to the job its rise would have owed it to ({@see StockAlertsJob}),
 * which judges each request's customer and writes each e-mail once. Nothing is sent here.
 *
 * Light, maintenance, owed by the runner (the span of its policy), a bite a chunk: the oldest ended ones first, then
 * the units after the last one looked at.
 *
 * @since  2.3.0
 */
final class StockAlertsDailyJob implements JobHandler
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'stock.alerts_daily';

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_STOCK_ALERTS_DAILY', weight: JobPolicy::LIGHT, priority: 0, initialUnits: 200, rerunOnMerge: false, everyMinutes: 1440);
    }

    public function total(JobRun $run): int
    {
        $state = self::state(run: $run);

        return $state['deleted'] + $state['looked'] + $this->alerts()->countEnded(before: $this->before())
            + $this->alerts()->countWaitingUnits(after: ['item' => $state['item'], 'combination' => $state['combination']]);
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $units = max(1, $units);
        $state = self::state(run: $run);
        $deleted = $this->alerts()->deleteEnded(before: $this->before(), limit: $units);
        $state['deleted'] += $deleted;

        if ($deleted >= $units) {
            return new JobChunk(units: $deleted, checkpoint: $state, finished: false);
        }

        $bite = $units - $deleted;
        $waiting = $this->alerts()->waitingUnits(after: ['item' => $state['item'], 'combination' => $state['combination']], limit: $bite);
        $buyable = new BuyableUnit(Factory::getContainer()->get('DatabaseDriver'));

        foreach ($waiting as $unit) {
            $state = [...$state, ...$unit];
            $state['looked']++;

            if ($buyable->onSale(itemId: $unit['item'], combinationId: $unit['combination'])) {
                StockAlertsJob::owe(itemId: $unit['item'], combinationId: $unit['combination']);
                $state['owed']++;
            }
        }

        $done = $deleted + \count($waiting);

        if (\count($waiting) >= $bite) {
            return new JobChunk(units: $done, checkpoint: $state, finished: false);
        }

        return new JobChunk(units: $done, checkpoint: null, finished: true, result: (string) json_encode(['deleted' => $state['deleted'], 'looked' => $state['looked'], 'owed' => $state['owed']]));
    }

    /**
     * Where the walk stands: the last unit looked at, and what it did so far.
     *
     * @param JobRun $run The run.
     *
     * @return array{item: int, combination: int, deleted: int, looked: int, owed: int}
     *
     * @since  2.3.0
     */
    private static function state(JobRun $run): array
    {
        $kept = $run->checkpoint ?? [];

        return [
            'item' => (int) ($kept['item'] ?? 0),
            'combination' => (int) ($kept['combination'] ?? 0),
            'deleted' => (int) ($kept['deleted'] ?? 0),
            'looked' => (int) ($kept['looked'] ?? 0),
            'owed' => (int) ($kept['owed'] ?? 0),
        ];
    }

    /**
     * The moment a request sent before it has been kept long enough, UTC.
     *
     * @since  2.3.0
     */
    private function before(): string
    {
        return gmdate('Y-m-d H:i:s', time() - StockAlerts::keepDays() * 86400);
    }

    /**
     * The requests, on the site's connection.
     *
     * @since  2.3.0
     */
    private function alerts(): StockAlerts
    {
        return new StockAlerts(Factory::getContainer()->get('DatabaseDriver'));
    }
}

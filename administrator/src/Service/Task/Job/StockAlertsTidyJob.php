<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;

/**
 * The end of a back-in-stock request: once its e-mail is sent it is kept the days Options give (Stock: Keep sent
 * requests for), then deleted with its address. A request that waits is never touched: it ends when its e-mail is
 * sent, or with its product, its variant or its customer's account.
 *
 * Light, maintenance, owed once a day by the runner (the span of its policy), a bite of the oldest a chunk.
 *
 * @since  2.3.0
 */
final class StockAlertsTidyJob implements JobHandler
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'stock.alerts_tidy';

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_STOCK_ALERTS_TIDY', weight: JobPolicy::LIGHT, priority: 0, initialUnits: 500, rerunOnMerge: false, everyMinutes: 1440);
    }

    public function total(JobRun $run): int
    {
        return $this->alerts()->countSentBefore(before: $this->before());
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $deleted = $this->alerts()->deleteSentBefore(before: $this->before(), limit: $units);

        return new JobChunk(units: $deleted, checkpoint: null, finished: $deleted < $units);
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

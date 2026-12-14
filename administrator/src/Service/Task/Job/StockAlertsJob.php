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
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\Task\StockAlertEmail;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * stock.alerts: the back-in-stock e-mails of one unit (a product, or one variant of it), owed when its available
 * quantity rose and someone waits for it ({@see StockAlerts::owe()}). One waiting or running job a unit, its scope the
 * unit: a rise while it waits joins it, a rise while it runs makes it run once more when it ends.
 *
 * Each step reads whether the unit can be bought now (published, and the shop's stock rule) and the shop sells online;
 * if not, the run ends with nothing written and the requests wait for the unit's next rise. Otherwise it walks the
 * unit's waiting requests, oldest first, a bite a step after the last id of the bite before, and writes one e-mail a
 * request (stock.alert_email, once a request): the e-mail is sent after the step commits, by the e-mail's own task, and
 * calls nothing else here. Light: it runs after the shop's correctness work.
 *
 * @since  2.3.0
 */
final class StockAlertsJob implements JobHandler
{
    /**
     * The handler's name.
     *
     * @since  2.3.0
     */
    public const NAME = 'stock.alerts';

    /**
     * The requests a first step takes: a bite, from which the runner sizes the next by the time it took.
     *
     * @since  2.3.0
     */
    private const FIRST_BATCH = 50;

    /**
     * Owe a unit's e-mails, in the caller's transaction: the unit's job, or the one already waiting or running.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for a product without variants.
     *
     * @since  2.3.0
     */
    public static function owe(int $itemId, int $combinationId): void
    {
        BackgroundWork::core()
            ->job(self::NAME)
            ->scope($itemId . ':' . $combinationId)
            ->with(['item' => $itemId, 'combination' => $combinationId])
            ->enqueue();
    }

    /**
     * {@inheritdoc}
     *
     * @since  2.3.0
     */
    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_STOCK_ALERTS', weight: JobPolicy::LIGHT, initialUnits: self::FIRST_BATCH);
    }

    /**
     * {@inheritdoc}
     *
     * @since  2.3.0
     */
    public function total(JobRun $run): int
    {
        return (int) ($run->checkpoint['written'] ?? 0) + self::alerts()->waitingFor(
            itemId: (int) ($run->payload['item'] ?? 0),
            combinationId: (int) ($run->payload['combination'] ?? 0),
        );
    }

    /**
     * {@inheritdoc}
     *
     * @since  2.3.0
     */
    public function chunk(JobRun $run, int $units): JobChunk
    {
        $itemId = (int) ($run->payload['item'] ?? 0);
        $combinationId = (int) ($run->payload['combination'] ?? 0);
        $state = \is_array($run->checkpoint) ? $run->checkpoint : ['after' => 0, 'written' => 0];
        $alerts = self::alerts();

        if (!ShopMode::sellsOnline() || !$alerts->sellable(itemId: $itemId, combinationId: $combinationId)) {
            return new JobChunk(units: 0, checkpoint: null, finished: true, result: (string) json_encode(['written' => (int) $state['written'], 'sellable' => false]));
        }

        $ids = $alerts->waitingAfter(itemId: $itemId, combinationId: $combinationId, afterId: (int) $state['after'], limit: max(1, $units));

        foreach ($ids as $id) {
            BackgroundWork::core()
                ->task(StockAlertEmail::NAME)
                ->about('item', $itemId)
                ->with(['alert' => $id])
                ->once('stock.alert:' . $id)
                ->enqueue();
        }

        $state['after'] = $ids === [] ? (int) $state['after'] : $ids[array_key_last($ids)];
        $state['written'] = (int) $state['written'] + \count($ids);

        if (\count($ids) >= max(1, $units)) {
            return new JobChunk(units: \count($ids), checkpoint: $state, finished: false);
        }

        return new JobChunk(units: \count($ids), checkpoint: null, finished: true, result: (string) json_encode(['written' => $state['written'], 'sellable' => true]));
    }

    /**
     * The requests, on the shop's connection.
     *
     * @since  2.3.0
     */
    private static function alerts(): StockAlerts
    {
        return new StockAlerts(Factory::getContainer()->get(DatabaseInterface::class));
    }
}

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
use Alfa\Component\Alfa\Administrator\Service\StockAlert\BuyableUnit;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\Task\StockAlertEmail;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * stock.alerts: the back-in-stock e-mails of one unit (a product, or one variant of it), owed when its available
 * quantity rose and someone waits for it ({@see StockAlerts::owe()}). One waiting or running job a unit, its scope the
 * unit: a rise while it waits joins it, a rise while it runs makes it run once more when it ends.
 *
 * Each step reads whether the unit is on sale now ({@see BuyableUnit::onSale()}); if not, the run ends with nothing
 * written and the requests wait. Otherwise it walks the unit's waiting requests, oldest first, a bite a step after the
 * last id of the bite before, and writes one e-mail (stock.alert_email, once a request) for each whose customer can buy
 * the unit ({@see BuyableUnit::by()}) and whose earlier e-mail is not with staff: the e-mail is sent after the step
 * commits, by the e-mail's own task, and calls nothing else here. Light: it runs after the shop's correctness work.
 *
 * The daily job ({@see StockAlertsDailyJob}) owes it for a unit that waits and is on sale, so a request whose unit came
 * back in stock before it could be bought is not left waiting for another rise.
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
        $buyable = new BuyableUnit(self::db());

        if (!$buyable->onSale(itemId: $itemId, combinationId: $combinationId)) {
            return new JobChunk(units: 0, checkpoint: null, finished: true, result: (string) json_encode(['written' => (int) $state['written'], 'sellable' => false]));
        }

        $waiting = $alerts->waitingAfter(itemId: $itemId, combinationId: $combinationId, afterId: (int) $state['after'], limit: max(1, $units));
        $ids = array_keys($waiting);
        $withStaff = $waiting === [] ? [] : self::withStaff(itemId: $itemId);
        $can = [];

        foreach ($waiting as $id => $asked) {
            $customer = $asked['user'] . ':' . $asked['place'];
            $can[$customer] ??= $buyable->by(itemId: $itemId, combinationId: $combinationId, userId: $asked['user'], placeId: $asked['place']);

            if (!$can[$customer] || isset($withStaff[$id])) {
                continue;
            }

            BackgroundWork::core()
                ->task(StockAlertEmail::NAME)
                ->about('item', $itemId)
                ->with(['alert' => $id])
                ->once('stock.alert:' . $id)
                ->enqueue();
            $state['written'] = (int) $state['written'] + 1;
        }

        $state['after'] = $ids === [] ? (int) $state['after'] : $ids[array_key_last($ids)];

        if (\count($ids) >= max(1, $units)) {
            return new JobChunk(units: \count($ids), checkpoint: $state, finished: false);
        }

        return new JobChunk(units: \count($ids), checkpoint: null, finished: true, result: (string) json_encode(['written' => $state['written'], 'sellable' => true]));
    }

    /**
     * A product's requests whose e-mail did not go and is with staff: failed for good, held with no answer, or settled
     * by them (the Background screen: Resend). None is written again by itself, so a request gets one e-mail, and a
     * broken address fails once, not every day.
     *
     * @param int $itemId The product.
     *
     * @return array<int, true> By the request's id.
     *
     * @since  2.3.0
     */
    private static function withStaff(int $itemId): array
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->select($db->quoteName('payload'))
            ->from($db->quoteName(Tasks::TABLE))
            ->where($db->quoteName('subject_type') . ' = ' . $db->quote('item'))
            ->where($db->quoteName('subject_id') . ' = :item')
            ->where($db->quoteName('handler') . ' = ' . $db->quote(StockAlertEmail::NAME))
            ->whereIn($db->quoteName('state'), [Tasks::STATE_FAILED, Tasks::STATE_HELD, Tasks::STATE_RESOLVED], ParameterType::STRING)
            ->bind(':item', $itemId, ParameterType::INTEGER);
        $requests = [];

        foreach ($db->setQuery($query)->loadColumn() ?: [] as $payload) {
            $payload = json_decode((string) $payload, true);

            if (\is_array($payload) && isset($payload['alert'])) {
                $requests[(int) $payload['alert']] = true;
            }
        }

        return $requests;
    }

    /**
     * The requests, on the shop's connection.
     *
     * @since  2.3.0
     */
    private static function alerts(): StockAlerts
    {
        return new StockAlerts(self::db());
    }

    /**
     * The shop's connection.
     *
     * @since  2.3.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}

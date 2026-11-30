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
use Alfa\Component\Alfa\Administrator\Service\Cart\CartPurge;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRetention;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;

/**
 * The end of the cart lifecycle as background work: every cart nobody has touched for longer than its retention
 * window (CartRetention: 7 days empty, 90 days with lines) deleted with everything that belongs to it, by the same
 * operation the Carts screen ran by hand (CartPurge), now the shop's own: owed once a day (the span of its policy), and
 * queued by the Carts screen's Purge expired carts.
 *
 * One instant a run, read when it begins, so the whole walk measures every cart's silence from the same moment; each
 * step one bite of the walk (the runner sizes it by the time the last took), after the last cart id of the bite before,
 * so a cart a shopper touched meanwhile (left alone, the purge losing that race on purpose) is never offered again in
 * the same run. The walk ends at the first bite that finds fewer carts than it could take. Each cart goes in a
 * transaction of its own inside the step's, so a step the fence rolls back deletes nothing. What the run did (carts
 * deleted, left in use, examined) is its result. Light, maintenance: it runs after the shop's correctness work.
 *
 * @since  2.3.0
 */
final class CartRetentionJob implements JobHandler
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'cart.retention';

    /**
     * The carts a first step considers: a bite, from which the runner sizes the next by the time it took.
     *
     * @since  2.3.0
     */
    private const FIRST_BATCH = 50;

    /**
     * Owe the retention: the job, or the one already waiting or running.
     *
     * @since  2.3.0
     */
    public static function enqueue(): Enqueued
    {
        return BackgroundWork::core()->job(self::NAME)->enqueue();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_CART_RETENTION', weight: JobPolicy::LIGHT, priority: 1, initialUnits: self::FIRST_BATCH, rerunOnMerge: false, everyMinutes: 1440);
    }

    public function total(JobRun $run): int
    {
        $retention = new CartRetention();
        $now = (string) ($run->checkpoint['now'] ?? gmdate('Y-m-d H:i:s'));

        // The carts examined so far and the expired ones still there: the walk's length as it stands.
        return (int) ($run->checkpoint['examined'] ?? 0) + (new CartRepository(Factory::getContainer()->get('DatabaseDriver')))->countExpiredCarts(
            emptyBefore: $retention->emptyExpiredBefore($now),
            linesBefore: $retention->linesExpiredBefore($now),
        );
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $state = \is_array($run->checkpoint) && isset($run->checkpoint['now']) ? $run->checkpoint : ['now' => gmdate('Y-m-d H:i:s'), 'after' => 0, 'purged' => 0, 'skipped' => 0, 'examined' => 0];
        $result = (new CartPurge(new CartRepository(Factory::getContainer()->get('DatabaseDriver')), new CartRetention()))
            ->run(limit: max(1, $units), now: (string) $state['now'], after: (int) $state['after']);

        $state['after'] = (int) $result['last'];
        $state['purged'] = (int) $state['purged'] + (int) $result['purged'];
        $state['skipped'] = (int) $state['skipped'] + (int) $result['skipped'];
        $state['examined'] = (int) $state['examined'] + (int) $result['examined'];

        if ($result['more']) {
            return new JobChunk(units: (int) $result['examined'], checkpoint: $state, finished: false);
        }

        return new JobChunk(
            units: (int) $result['examined'],
            checkpoint: null,
            finished: true,
            result: (string) json_encode([
                'purged' => $state['purged'],
                'skipped' => $state['skipped'],
                'examined' => $state['examined'],
                'windows' => $result['windows'],
            ]),
        );
    }

    /**
     * What a run reports, from its row: the carts deleted, left in use and examined, and the windows it kept; null
     * while it has not finished.
     *
     * @param array<string, mixed> $row The job's row.
     *
     * @return array{purged: int, skipped: int, examined: int, windows: array}|null
     *
     * @since  2.3.0
     */
    public static function reportOf(array $row): ?array
    {
        $result = json_decode((string) ($row['result'] ?? ''), true);

        return \is_array($result) && isset($result['purged'], $result['examined'])
            ? ['purged' => (int) $result['purged'], 'skipped' => (int) ($result['skipped'] ?? 0), 'examined' => (int) $result['examined'], 'windows' => (array) ($result['windows'] ?? [])]
            : null;
    }
}

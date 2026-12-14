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
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartPurge;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRetention;
use Alfa\Component\Alfa\Administrator\Service\Customer\UnusedGuestDetails;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;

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
 * transaction of its own inside the step's, so a step the fence rolls back deletes nothing.
 *
 * After the carts, the details that visitors without an account typed and nothing uses any more ({@see
 * UnusedGuestDetails}): a cart takes its own with it, and this takes the ones left behind before it did, or by an order
 * that was not completed, in the same bites. A record of details carries no date, so each run writes down the newest
 * one there is and when, and a later run looks no further than the one written down at least the retention's floor ago
 * (CartRetention::MINIMUM_RETENTION_DAYS): a record younger than that is never among them.
 *
 * What the run did (carts deleted, left in use, examined, details deleted) is its result. Light, maintenance: it runs
 * after the shop's correctness work.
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

        $db = TransactionState::driver(db: Factory::getContainer()->get('DatabaseDriver'));
        $seen = self::seen(db: $db);

        // The carts and details examined so far and the ones still there: the walk's length as it stands.
        return (int) ($run->checkpoint['examined'] ?? 0) + (int) ($run->checkpoint['details'] ?? 0)
            + (isset($run->checkpoint['upTo']) ? 0 : (new CartRepository($db))->countExpiredCarts(
                emptyBefore: $retention->emptyExpiredBefore($now),
                linesBefore: $retention->linesExpiredBefore($now),
            ))
            + (new UnusedGuestDetails(db: $db))->countLeftBehind(
                upTo: (int) ($run->checkpoint['upTo'] ?? self::oldEnough(seen: $seen, now: $now)),
                after: (int) ($run->checkpoint['detailsAfter'] ?? 0),
            );
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $state = \is_array($run->checkpoint) && isset($run->checkpoint['now']) ? $run->checkpoint : ['now' => gmdate('Y-m-d H:i:s'), 'after' => 0, 'purged' => 0, 'skipped' => 0, 'examined' => 0];
        $units = max(1, $units);

        return isset($state['upTo']) ? self::details(state: $state, units: $units) : self::carts(state: $state, units: $units);
    }

    /**
     * One bite of the expired carts; the details' walk begins where the last one ends.
     *
     * @param array<string, mixed> $state Where the run is.
     * @param int $units The carts to consider.
     *
     * @since  2.3.0
     */
    private static function carts(array $state, int $units): JobChunk
    {
        $db = TransactionState::driver(db: Factory::getContainer()->get('DatabaseDriver'));
        $result = (new CartPurge(new CartRepository($db), new CartRetention()))->run(limit: $units, now: (string) $state['now'], after: (int) $state['after']);

        $state['after'] = (int) $result['last'];
        $state['purged'] = (int) $state['purged'] + (int) $result['purged'];
        $state['skipped'] = (int) $state['skipped'] + (int) $result['skipped'];
        $state['examined'] = (int) $state['examined'] + (int) $result['examined'];

        if (!$result['more']) {
            $seen = self::seen(db: $db);
            $upTo = self::oldEnough(seen: $seen, now: (string) $state['now']);
            $state += [
                'upTo' => $upTo,
                'detailsAfter' => 0,
                'details' => 0,
                // The note the next runs read: a new one once this one was of use, the same one until it is.
                'seen' => $upTo > 0 || $seen === null ? ['id' => (new UnusedGuestDetails(db: $db))->newest(), 'at' => (string) $state['now']] : $seen,
            ];
        }

        return new JobChunk(units: (int) $result['examined'], checkpoint: $state, finished: false);
    }

    /**
     * One bite of the details left behind, up to the newest one known to be old enough; the run ends with the last.
     *
     * @param array<string, mixed> $state Where the run is.
     * @param int $units The records to delete.
     *
     * @since  2.3.0
     */
    private static function details(array $state, int $units): JobChunk
    {
        $unused = new UnusedGuestDetails(db: TransactionState::driver(db: Factory::getContainer()->get('DatabaseDriver')));
        $ids = (int) $state['upTo'] > 0 ? $unused->leftBehind(upTo: (int) $state['upTo'], limit: $units, after: (int) $state['detailsAfter']) : [];
        $state['details'] = (int) $state['details'] + $unused->delete(ids: $ids);

        if (\count($ids) === $units) {
            $state['detailsAfter'] = max($ids);

            return new JobChunk(units: \count($ids), checkpoint: $state, finished: false);
        }

        return new JobChunk(
            units: \count($ids),
            checkpoint: null,
            finished: true,
            result: (string) json_encode([
                'purged' => $state['purged'],
                'skipped' => $state['skipped'],
                'examined' => $state['examined'],
                'details' => $state['details'],
                'windows' => (new CartRetention())->windows(),
                'seen' => $state['seen'],
            ]),
        );
    }

    /**
     * The newest record of details an earlier run wrote down, and when; null when none did.
     *
     * @param DatabaseDriver $db The shop's connection.
     *
     * @return array{id: int, at: string}|null
     *
     * @since  2.3.0
     */
    private static function seen(DatabaseDriver $db): ?array
    {
        // The newest finished run stays in the queue's table however old it is (TaskRetention).
        $result = json_decode((string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('result'))
                ->from($db->quoteName(Tasks::TABLE))
                ->where($db->quoteName('handler') . ' = ' . $db->quote(self::NAME))
                ->where($db->quoteName('state') . ' = ' . $db->quote(Tasks::STATE_DONE))
                ->where($db->quoteName('result') . ' IS NOT NULL')
                ->order($db->quoteName('id') . ' DESC'),
            0,
            1,
        )->loadResult(), true);
        $seen = \is_array($result) ? ($result['seen'] ?? null) : null;

        return \is_array($seen) && isset($seen['id'], $seen['at']) ? ['id' => (int) $seen['id'], 'at' => (string) $seen['at']] : null;
    }

    /**
     * The newest record of details that is at least the retention's floor old at a moment; 0 when none is known to be.
     *
     * @param array{id: int, at: string}|null $seen What an earlier run wrote down.
     * @param string $now The moment, UTC.
     *
     * @since  2.3.0
     */
    private static function oldEnough(?array $seen, string $now): int
    {
        return $seen !== null && $seen['at'] <= gmdate('Y-m-d H:i:s', (int) strtotime($now . ' UTC') - CartRetention::MINIMUM_RETENTION_DAYS * 86400) ? $seen['id'] : 0;
    }

    /**
     * What a run reports, from its row: the carts deleted, left in use and examined, the details left behind it
     * deleted, and the windows it kept; null while it has not finished.
     *
     * @param array<string, mixed> $row The job's row.
     *
     * @return array{purged: int, skipped: int, examined: int, details: int, windows: array}|null
     *
     * @since  2.3.0
     */
    public static function reportOf(array $row): ?array
    {
        $result = json_decode((string) ($row['result'] ?? ''), true);

        return \is_array($result) && isset($result['purged'], $result['examined'])
            ? ['purged' => (int) $result['purged'], 'skipped' => (int) ($result['skipped'] ?? 0), 'examined' => (int) $result['examined'], 'details' => (int) ($result['details'] ?? 0), 'windows' => (array) ($result['windows'] ?? [])]
            : null;
    }
}

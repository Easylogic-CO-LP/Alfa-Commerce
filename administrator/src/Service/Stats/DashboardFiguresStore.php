<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stats;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\DashboardFiguresJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use DateTimeImmutable;
use DateTimeZone;
use Joomla\CMS\Factory;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * The stored figures of the Dashboard: the row of tiles (orders today, orders waiting, today's takings, units running
 * low), and for each period the switcher offers the takings chart's series and the alert strip's signals, as the
 * Dashboard's job last computed them ({@see StoredResult}). Core's cards read nothing else; the latest orders and the
 * background-work card stay live, each a few rows.
 *
 * The figures are kept in the summary (`figures`): `date` (the shop's day they were read on), `tiles`, `any` (the
 * signals that read no window) and `periods` (days => money, signals).
 *
 * Out of date: a write the figures read (an order placed or moved, a payment, a document, an admin save of a product,
 * a status, a discount or a tax) marks them after its commit; a stock command is read from the inventory's own journal;
 * and the shop's new day makes today's tiles yesterday's. A Dashboard opened on figures out of date for longer than
 * REFRESH_MINUTES owes a run, which the page follows.
 *
 * It also keeps the Dashboard's last Update all (`<key>.update`): the jobs it ran, so the background-work card says the
 * update as one entry while any of them runs, and Background marks its jobs as part of it.
 *
 * @since  2.3.0
 */
final class DashboardFiguresStore extends StoredResult
{
    /**
     * How old out of date figures may be before a Dashboard opened on them owes a run: a work bound, so a busy shop's
     * Dashboard is computed again at most this often by its own opening.
     *
     * @since  2.3.0
     */
    public const REFRESH_MINUTES = 5;

    public static function key(): string
    {
        return 'dashboard_figures';
    }

    public static function handler(): string
    {
        return DashboardFiguresJob::NAME;
    }

    /**
     * The figures are kept in the summary; no section of rows.
     *
     * @since  2.3.0
     */
    public static function sections(): array
    {
        return [];
    }

    /**
     * Nothing to act on of their own: the figures are the Dashboard, its signals its alert strip.
     *
     * @since  2.3.0
     */
    public static function counts(array $summary): array
    {
        return [];
    }

    /**
     * The kept figures, or null when none were kept.
     *
     * @return array{date: string, tiles: array, any: array, periods: array<int, array{money: array, signals: list<array>}>}|null
     *
     * @since  2.3.0
     */
    public function figures(): ?array
    {
        $figures = $this->summary()['figures'] ?? null;

        return \is_array($figures) ? $figures : null;
    }

    /**
     * The shop's day now, as the figures name it: Y-m-d in the site's time zone.
     *
     * @since  2.3.0
     */
    public static function shopDay(): string
    {
        try {
            $zone = new DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));
        } catch (Throwable) {
            $zone = new DateTimeZone('UTC');
        }

        return (new DateTimeImmutable('now', $zone))->format('Y-m-d');
    }

    /**
     * Whether a Dashboard opened now owes a run: never computed, out of date for longer than REFRESH_MINUTES, or
     * computed on another day; and no run is waiting or running already.
     *
     * @param array $status A status, as status() answers it.
     *
     * @since  2.3.0
     */
    public static function owedOnOpening(array $status): bool
    {
        if (($status['state'] ?? '') === self::STATE_RUNNING) {
            return false;
        }

        $summary = $status['summary'] ?? null;

        if (!\is_array($summary) || ($status['state'] ?? '') === self::STATE_NEVER) {
            return true;
        }

        if (($status['state'] ?? '') !== self::STATE_STALE) {
            return false;
        }

        $finished = strtotime((string) ($summary['finished_at'] ?? '') . ' UTC');

        return $finished === false || $finished < time() - self::REFRESH_MINUTES * 60;
    }

    /**
     * Out of date by a change marked after the run began, by a stock command journaled after the inventory version the
     * run began at, or by the shop's day having changed since: from the earliest of those moments.
     *
     * @param array $summary The stored summary.
     *
     * @since  2.3.0
     */
    protected function outOfDateSince(array $summary): ?string
    {
        $moments = [parent::outOfDateSince(summary: $summary)];
        $db = $this->db;
        $operation = $db->setQuery(
            'SELECT ' . $db->quoteName('created') . ' FROM ' . $db->quoteName('#__alfa_inventory_operations')
            . ' WHERE ' . $db->quoteName('id') . ' > ' . (int) ($summary['version'] ?? 0) . ' ORDER BY ' . $db->quoteName('id'),
            0,
            1,
        )->loadRow();

        if (\is_array($operation)) {
            $moments[] = $operation[0] === null ? (string) $summary['now'] : (string) $operation[0];
        }

        // Today's tiles were read on the shop's day they name; the next day they are yesterday's, from its midnight.
        $day = (string) ($summary['figures']['date'] ?? '');

        if ($day !== '' && $day !== self::shopDay()) {
            try {
                $zone = new DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));
                $moments[] = (new DateTimeImmutable($day . ' 00:00:00', $zone))->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            } catch (Throwable) {
                $moments[] = (string) $summary['now'];
            }
        }

        $moments = array_filter($moments, static fn (?string $moment): bool => $moment !== null);

        return $moments === [] ? null : min($moments);
    }

    /**
     * The cards' cache scope of the Dashboard: the viewer's period and the kept figures' run, so figures computed again
     * are never served from cards cached over the figures before them.
     *
     * @param array $status The figures' status (status()).
     *
     * @since  2.3.0
     */
    public static function cardScope(array $status): string
    {
        return DashboardPeriod::scope() . '.' . substr((string) ($status['summary']['run'] ?? 'none'), 0, 16);
    }

    /**
     * Keep the jobs an Update all ran, in place of the last one's.
     *
     * @param list<int> $jobs The jobs, each a check's own, waiting or running.
     *
     * @since  2.3.0
     */
    public function keepUpdate(array $jobs): void
    {
        $this->write(name: self::key() . '.update', value: (string) json_encode(['jobs' => array_values(array_unique(array_map('intval', $jobs))), 'at' => gmdate('Y-m-d H:i:s')]));
    }

    /**
     * The jobs of the last Update all, as it ran them; none before the first.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public function updateJobs(): array
    {
        $kept = json_decode((string) $this->value(name: self::key() . '.update'), true);

        return \is_array($kept) ? array_values(array_filter(array_map('intval', (array) ($kept['jobs'] ?? [])))) : [];
    }

    /**
     * The last Update all while any of its jobs waits or runs: its jobs, how many there are, how many have ended, and
     * the ones still waiting or running; null once all have ended, and before the first. One read of the jobs' states.
     *
     * @return array{jobs: list<int>, total: int, done: int, active: list<int>}|null
     *
     * @since  2.3.0
     */
    public function update(): ?array
    {
        $jobs = $this->updateJobs();

        if ($jobs === []) {
            return null;
        }

        $db = $this->db;
        $active = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(Tasks::TABLE))
                ->whereIn($db->quoteName('id'), $jobs)
                ->whereIn($db->quoteName('state'), [Tasks::STATE_PENDING, Tasks::STATE_RUNNING], ParameterType::STRING),
        )->loadColumn() ?: []);

        return $active === [] ? null : ['jobs' => $jobs, 'total' => \count($jobs), 'done' => \count($jobs) - \count($active), 'active' => $active];
    }

    /**
     * The inventory version now, which a run keeps to read the stock commands after it.
     *
     * @since  2.3.0
     */
    public function inventoryVersion(): int
    {
        return InventoryAvailabilityService::inventoryVersion(db: $this->db);
    }
}

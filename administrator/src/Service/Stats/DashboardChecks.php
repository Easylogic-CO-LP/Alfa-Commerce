<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stats;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Alfa\Component\Alfa\Administrator\Service\Task\WorkDeclarations;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * The checks the Dashboard reads for its viewer: its figures, and the stored result each attention tile the viewer may
 * see reads, core's tiles and the plugins' alike. Its top line says how fresh they are, and Update all runs them; all
 * of it in the background, every check in bounded steps, nothing of it computed while a page is served.
 *
 * @since  2.3.0
 */
final class DashboardChecks
{
    /**
     * The stored results the Dashboard reads for this viewer, one each, by class: its figures first.
     *
     * @return array<class-string<StoredResult>, StoredResult>
     *
     * @since  2.3.0
     */
    public static function sources(): array
    {
        return [DashboardFiguresStore::class => new DashboardFiguresStore()]
            + AttentionStrip::sources(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD));
    }

    /**
     * Where each of them stands, one read each, with its job's name in the reader's language: what the top line says. A
     * result whose state cannot be read is left out, logged.
     *
     * @param array<class-string<StoredResult>, StoredResult> $sources The results (sources()).
     *
     * @return list<array{label: string, status: array}>
     *
     * @since  2.3.0
     */
    public static function statuses(array $sources): array
    {
        $checks = [];

        foreach ($sources as $source) {
            try {
                $checks[] = ['label' => self::label(source: $source), 'status' => $source->status()];
            } catch (Throwable $e) {
                Log::add('Dashboard: the state of ' . $source::key() . ' could not be read: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            }
        }

        return $checks;
    }

    /**
     * A check's name, in the reader's language: its job's label, as Background lists it.
     *
     * @param StoredResult $source The result.
     *
     * @since  2.3.0
     */
    public static function label(StoredResult $source): string
    {
        WorkDeclarations::loadLanguage(owner: $source::owner());
        $label = (string) (Runner::handler(name: $source::handler(), owner: $source::owner())?->policy()->label ?? '');

        return $label !== '' ? Text::_($label) : $source::handler();
    }

    /**
     * Update all: run every check the Dashboard reads, due now, each joining a run of its kind already waiting or
     * running rather than doubling it (a run already under way checks once more from the start when it ends), and keep
     * them as the Dashboard's last update, which the background-work card says as one entry. A check that cannot be
     * asked for is logged and counted; the others run.
     *
     * @return array{queued: int, joined: int, failed: int}
     *
     * @since  2.3.0
     */
    public static function updateAll(): array
    {
        $jobs = [];
        $joined = 0;
        $failed = 0;

        foreach (self::sources() as $source) {
            try {
                $queued = $source::owe();
                TaskStaff::dueNow(id: $queued->id);
                $jobs[] = $queued->id;
                $joined += $queued->joined ? 1 : 0;
            } catch (Throwable $e) {
                $failed++;
                Log::add('Dashboard: ' . $source::key() . ' could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
            }
        }

        if ($jobs !== []) {
            (new DashboardFiguresStore())->keepUpdate(jobs: $jobs);
        }

        return ['queued' => \count($jobs), 'joined' => $joined, 'failed' => $failed];
    }

    /**
     * Whether any of the runs a page follows has ended (or is gone): one read of their states.
     *
     * @param list<int> $jobs The runs.
     *
     * @since  2.3.0
     */
    public static function ended(array $jobs): bool
    {
        if ($jobs === []) {
            return false;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $active = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName(Tasks::TABLE))
                ->whereIn($db->quoteName('id'), $jobs)
                ->where($db->quoteName('state') . ' IN (' . $db->quote(Tasks::STATE_PENDING) . ', ' . $db->quote(Tasks::STATE_RUNNING) . ')'),
        )->loadResult();

        return $active < \count($jobs);
    }
}

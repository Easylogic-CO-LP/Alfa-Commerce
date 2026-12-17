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
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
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
 * @since  3.0.0
 */
final class DashboardChecks
{
    /**
     * The stored results the Dashboard reads for this viewer, one each, by class: its figures first.
     *
     * @return array<class-string<StoredResult>, StoredResult>
     *
     * @since  3.0.0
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
     * @return list<array{key: string, label: string, status: array}>
     *
     * @since  3.0.0
     */
    public static function statuses(array $sources): array
    {
        $checks = [];

        foreach ($sources as $source) {
            try {
                $checks[] = ['key' => $source::key(), 'label' => self::label(source: $source), 'status' => $source->status()];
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
     * @since  3.0.0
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
     * @return array{queued: int, joined: int, failed: int, jobs: list<int>, message: string} How many checks were
     *                                                                                        asked for (joined among them) and how many could not be, the runs, and what the Dashboard says after it.
     *
     * @since  3.0.0
     */
    public static function updateAll(): array
    {
        $jobs = [];
        $joined = 0;
        $failed = 0;

        foreach (self::sources() as $source) {
            try {
                $queued = $source::checkNow();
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

        $message = $jobs === [] ? Text::_('COM_ALFA_DASHBOARD_UPDATE_FAILED')
            : Text::plural('COM_ALFA_DASHBOARD_UPDATE_STARTED', \count($jobs)) . ($failed > 0 ? ' ' . Text::plural('COM_ALFA_DASHBOARD_UPDATE_SOME_FAILED', $failed) : '');

        return ['queued' => \count($jobs), 'joined' => $joined, 'failed' => $failed, 'jobs' => $jobs, 'message' => $message];
    }

    /**
     * Check again on one tile this viewer sees, named by its key (its extension and its name, as core.com_alfa:prices):
     * the job of the stored result it reads, due now, joining one of its kind already waiting or running (one waiting
     * for a start ahead is so started now), as the tile's button.
     *
     * @param string $tile The tile's key, as core.com_alfa:prices.
     *
     * @return array{job: int, joined: bool, result: StoredResult, message: string}|null The run, whether it was a run
     *                                                                                   already under way, the result checked and what the Dashboard says after it; null when the viewer sees no
     *                                                                                   such tile.
     *
     * @throws FailedException When the check could not be queued (logged; the sentence says so).
     *
     * @since  3.0.0
     */
    public static function recheck(string $tile): ?array
    {
        $found = AttentionStrip::find(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD), key: $tile);
        $result = $found?->result();

        if ($result === null) {
            return null;
        }

        try {
            // A check waiting for a start ahead is started now: the ask joins its job, which becomes due now.
            $waited = StoredResult::startsAt(status: $result->status()) !== null;
            $queued = $result::checkNow();
        } catch (Throwable $e) {
            Log::add('Dashboard: ' . $result::key() . ' could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            throw new FailedException(sentence: Text::_('COM_ALFA_DASHBOARD_RECHECK_FAILED'), previous: $e);
        }

        $joined = $queued->joined && !$waited;

        return [
            'job' => $queued->id,
            'joined' => $joined,
            'result' => $result,
            'message' => Text::sprintf($joined ? 'COM_ALFA_DASHBOARD_RECHECK_JOINED' : 'COM_ALFA_DASHBOARD_RECHECK_STARTED', self::label(source: $result)),
        ];
    }

    /**
     * Whether any of the runs a page follows has ended (or is gone): one read of their states.
     *
     * @param list<int> $jobs The runs.
     *
     * @since  3.0.0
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

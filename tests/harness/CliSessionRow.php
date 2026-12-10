<?php

/**
 * A suite removes the session row it started.
 *
 * WHY THIS EXISTS. A suite boots the application from the command line, and
 * the first thing that asks for the session starts one. The site records every
 * session it starts as a row in the session table (guests included), so each
 * run left one row behind: 120 per run of the core gate. No census counts
 * that table, because real visitors write to it all day, and the rows went
 * unnoticed until the platform's own collection removed them hours later.
 *
 * WHAT IT DOES. It listens for the start of a session in THIS PROCESS and
 * records that session's id. When the process ends, whatever ended it, the
 * rows carrying a recorded id are removed. Nothing else is touched: a row is
 * removed by an id this process was given when its own session started, never
 * by its age, its user or its client.
 *
 * WHO CALLS IT. Every suite that was measured leaving a row, once, as soon as
 * the container exists and before anything can start the session:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
 *   CliSessionRow::watch();
 *
 * A suite that starts itself again as a child process is covered in the child
 * by the same two lines: each process removes its own row.
 *
 * THE SHARED BOOTSTRAP STEP. Being the step these suites take as soon as the
 * container exists, watch() also detaches Joomla's database debug monitor on a
 * site that debugs (DebugMonitorOff, since 2.1.0), so a long suite does not keep
 * every query of its run in memory. JDEBUG is never defined here.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/DefaultSeal.php';

use Joomla\CMS\Factory;
use Joomla\Event\DispatcherInterface;
use Joomla\Session\SessionEvent;
use Joomla\Session\SessionEvents;

final class CliSessionRow
{
    /** @var string[] The ids of the sessions this process started. */
    private static array $started = [];

    /** @var bool Whether this process is already watched. */
    private static bool $watching = false;

    /**
     * Record every session this process starts, and remove their rows when it ends.
     *
     * The removal is queued from inside a shutdown function, so it runs after
     * every shutdown function the suite itself registers: a sweep that closes
     * a transaction a fatal left open has run by then, and the removal is not
     * undone with it.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function watch(): void
    {
        if (self::$watching) {
            return;
        }

        self::$watching = true;
        // The default seal's record watches the site's driver from here at the latest (harness DefaultSeal).
        DefaultSeal::begin();

        require_once __DIR__ . '/DebugMonitorOff.php';
        \DebugMonitorOff::apply();

        Factory::getContainer()->get(DispatcherInterface::class)->addListener(
            SessionEvents::START,
            static function (SessionEvent $event): void {
                $id = (string) $event->getSession()->getId();

                if ($id !== '' && !\in_array($id, self::$started, true)) {
                    self::$started[] = $id;
                }
            },
        );

        register_shutdown_function(static function (): void {
            register_shutdown_function([self::class, 'remove']);
        });
    }

    /**
     * Remove the rows of the sessions this process started.
     *
     * A process that recorded no session asks nothing and removes nothing.
     *
     * @return int How many rows still carry one of those ids afterwards: 0
     *             when they are gone or no session was started; -1 when a
     *             session is running whose start was never recorded (the
     *             process is not watched, or was watched too late), so its
     *             row cannot be named and stays.
     *
     * @since  1.14.0
     */
    public static function remove(): int
    {
        if (self::$started === []) {
            try {
                $running = Factory::$application !== null && Factory::$application->getSession()->isStarted();
            } catch (\Throwable) {
                $running = false;
            }

            return $running ? -1 : 0;
        }

        $db  = Factory::getContainer()->get('DatabaseDriver');
        $ids = implode(',', array_map(static fn (string $id): string => $db->quote($id), self::$started));

        $db->setQuery('DELETE FROM ' . $db->quoteName('#__session') . ' WHERE ' . $db->quoteName('session_id') . ' IN (' . $ids . ')')->execute();

        return (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName('#__session') . ' WHERE ' . $db->quoteName('session_id') . ' IN (' . $ids . ')',
        )->loadResult();
    }
}

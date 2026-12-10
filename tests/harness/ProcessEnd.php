<?php

/**
 * TEST ONLY: what a process of a suite must remove when it ends, removed however it ends, but by SIGKILL.
 *
 * A run's tables and folders (harness IsolatedRun), a process's tables of kept rows (harness RowSums) and the seam's
 * cache and log folders (harness ProcessSeam) are removed when the process that made them ends. A shutdown function
 * alone does not do it on every path: PHP stops calling the shutdown functions left once one of them calls exit() or
 * throws (a suite's own end that exits with its failure, a helper's end that throws on a table already gone), and it
 * calls none when the process is stopped by a signal. A destructor alone does not either: PHP calls none after a fatal
 * error such as memory exhausted.
 *
 * last() keeps the work once, for the process that asked, and does it at the first of these:
 *   - a shutdown function queued three deep, so it comes after every shutdown function the suite and the helpers
 *     queue (their own ends first): the exit with a failure, an uncaught exception, a fatal error, memory exhausted;
 *   - the destructor of an object of its own, which PHP calls after the shutdown functions even when one of them
 *     exited or threw;
 *   - SIGTERM, SIGINT and SIGHUP, which end the process with exit(128 + the signal), so both of the above follow (the
 *     runner stops a suite past its time with SIGTERM, and with SIGKILL only once it has had its time to end).
 * Each work is done once, in the order it was kept, and only in the process that kept it: a child forked after that
 * point ends without doing it. A work that fails is named on the error output, and the next is done all the same.
 * Only SIGKILL leaves what was made: the next run of the same word sweeps it (IsolatedRun, RowSums).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

final class ProcessEnd
{
    /** The signals that end the process through exit(), so its end is done. */
    public const SIGNALS = [15 => 'SIGTERM', 2 => 'SIGINT', 1 => 'SIGHUP'];

    /** @var list<array{0: string, 1: \Closure(): void}> The works not done yet, each with what it removes. */
    private static array $works = [];

    /** The process that keeps the works: none is done in another. */
    private static ?int $pid = null;

    /** The object whose destructor does the works left once the shutdown functions are through. */
    private static ?self $keeper = null;

    /**
     * Keep a work for the end of this process, however it ends but by SIGKILL (the header).
     *
     * @param string   $what What the work removes, as a failure names it.
     * @param \Closure $work The work.
     */
    public static function last(string $what, \Closure $work): void
    {
        if (self::$pid !== getmypid()) {
            // A process forked from one that kept works keeps its own, none of its parent's: the keeper it was copied
            // with goes, doing nothing, and one of its own is made.
            self::$works = [];
            self::$pid = getmypid();
            self::$keeper = null;
            self::queue();
            self::listen();
        }

        self::$keeper ??= new self();
        self::$works[] = [$what, $work];
    }

    /**
     * Keep the removal of a folder this process made, with everything in it, for its end (last()).
     *
     * @param string $folder The folder's path.
     */
    public static function folder(string $folder): void
    {
        self::last(what: 'the folder ' . $folder, work: static fn () => self::removeTree($folder));
    }

    /**
     * A path removed now: a folder with everything in it, a file, or a link (the link alone, never what it leads to:
     * a link inside a folder is removed as a link too); nothing when it is not there. The one way a suite's process
     * removes a folder or a file of its own (folder(), and a sweep of what an earlier process left).
     *
     * @param string $folder The path.
     */
    public static function removeTree(string $folder): void
    {
        if (is_link($folder) || is_file($folder)) {
            unlink($folder);

            return;
        }

        if (!is_dir($folder)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($folder);
    }

    /** Whether works are kept for this process's end, not done yet. */
    public static function pending(): int
    {
        return self::$pid === getmypid() ? \count(self::$works) : 0;
    }

    /**
     * Do the works not done yet, in the order they were kept, each once; in any other process than the one that kept
     * them, none.
     */
    public static function run(): void
    {
        if (self::$pid !== getmypid()) {
            return;
        }

        while (self::$works !== []) {
            [$what, $work] = array_shift(self::$works);

            try {
                $work();
            } catch (\Throwable $e) {
                fwrite(STDERR, 'ProcessEnd: ' . $what . ' was not removed: ' . $e->getMessage() . "\n");
            }
        }
    }

    public function __destruct()
    {
        self::run();
    }

    /** The shutdown function, three deep: after every one the suite and the helpers queue. */
    private static function queue(): void
    {
        register_shutdown_function(static function (): void {
            register_shutdown_function(static function (): void {
                register_shutdown_function(static fn () => self::run());
            });
        });
    }

    /** The signals that would end the process with no shutdown function end it through exit(). */
    private static function listen(): void
    {
        if (!\function_exists('pcntl_signal') || !\function_exists('pcntl_async_signals')) {
            return;
        }

        pcntl_async_signals(true);

        foreach (array_keys(self::SIGNALS) as $signal) {
            pcntl_signal($signal, static function (int $signo): void {
                exit(128 + $signo);
            });
        }
    }
}

<?php

/**
 * TEST ONLY: one suite run in a process of its own, and what its output says.
 *
 * The runner of the suites (tests/run-suites.php) and the comparison of a clean install with an update
 * (tests/harness/InstallCompare.php) both run suites this way and read their results by the same rules:
 *
 *   - passed      it exits 0 and its last line is its count line ("N passed, 0 failed", "N/N passed");
 *   - failed      it exits 1, or its count line counts a failure;
 *   - skipped     it exits 2: it cannot run here, and its last line says why (no browser, no MySQL, a file only the
 *                 repository holds); an environment, never a pass and never a failure;
 *   - incomplete  it exits 0 before its count line, stops with any other code (a fatal error exits 255), or runs past
 *                 its time and is stopped.
 *
 * Its last line is its last line that is not empty, the harness's "fixture ids:" trailer aside. A FAIL line is a
 * failure's label, an ENV line a change another writer made meanwhile (tests/harness/ShopChanges.php and
 * ProcessSeam::untouched(): a person, or the shop's own work; printed, not counted), a SKIP line an arm this site cannot
 * run. A line ends at a line end only: \R without the u flag also takes
 * the byte 0x85, which ends a star and many Greek letters in UTF-8.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

final class SuiteRun
{
    /** The longest a suite may run, in seconds, as the build runs allow it. */
    public const TIMEOUT = 900;

    public const PASSED = 'passed';
    public const FAILED = 'failed';
    public const SKIPPED = 'skipped';
    public const INCOMPLETE = 'incomplete';

    /**
     * Run a command in a process of its own, its input empty, its output and errors together.
     *
     * @param list<string> $command The command and its arguments.
     * @param string $cwd The folder it runs in.
     * @param int $timeout The most seconds it may run before it is stopped.
     *
     * @return array{code: int, output: string, timedOut: bool, started: bool}
     */
    public static function run(array $command, string $cwd, int $timeout = self::TIMEOUT): array
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'alfa-suite-');
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $cwd);

        if (!\is_resource($process)) {
            @unlink($log);

            return ['code' => -1, 'output' => '', 'timedOut' => false, 'started' => false];
        }

        $started = time();
        $code = -1;
        $timedOut = false;

        while (true) {
            $status = proc_get_status($process);

            if (!$status['running']) {
                $code = (int) $status['exitcode'];

                break;
            }

            if (time() - $started > $timeout) {
                proc_terminate($process, 9);
                $timedOut = true;

                break;
            }

            usleep(200000);
        }

        proc_close($process);
        $output = (string) file_get_contents($log);
        @unlink($log);

        return ['code' => $code, 'output' => $output, 'timedOut' => $timedOut, 'started' => true];
    }

    /**
     * What a run's exit code and output say.
     *
     * @param int $code The exit code.
     * @param string $output Everything it printed.
     * @param bool $timedOut Whether it was stopped at its time.
     *
     * @return array{state: string, last: string, fails: list<string>, env: list<string>, skips: list<string>}
     */
    public static function verdict(int $code, string $output, bool $timedOut = false): array
    {
        $fails = [];
        $env = [];
        $skips = [];
        $last = '';

        foreach (preg_split('~\r\n|\r|\n~', $output) ?: [] as $line) {
            if (preg_match('~^\s*(FAIL|ENV|SKIP)\s+(.+)$~', $line, $match) === 1) {
                match ($match[1]) {
                    'FAIL' => $fails[] = trim($match[2]),
                    'ENV' => $env[] = trim($match[2]),
                    default => $skips[] = trim($match[2]),
                };
            }

            if (trim($line) !== '' && !str_starts_with(trim($line), 'fixture ids:')) {
                $last = trim($line);
            }
        }

        $counted = preg_match('~(\d+) passed, (\d+) failed|(\d+)/(\d+) passed~', $last, $count) === 1;
        $failedCount = $counted && (($count[2] ?? '') !== '' ? (int) $count[2] > 0 : (int) $count[3] !== (int) $count[4]);
        $state = match (true) {
            $timedOut => self::INCOMPLETE,
            $code === 2 => self::SKIPPED,
            $code === 1 => self::FAILED,
            $code !== 0, !$counted => self::INCOMPLETE,
            $failedCount => self::FAILED,
            default => self::PASSED,
        };

        return ['state' => $state, 'last' => $last, 'fails' => $fails, 'env' => $env, 'skips' => $skips];
    }
}

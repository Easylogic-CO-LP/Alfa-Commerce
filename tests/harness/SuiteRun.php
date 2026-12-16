<?php

/**
 * TEST ONLY: one suite run in a process of its own, and what its output says.
 *
 * The runner of the suites (tests/run-suites.php) and the comparison of a clean install with an update
 * (tests/harness/InstallCompare.php) both run suites this way and read their results by the same rules:
 *
 *   - passed      it exits 0 and its last line is its count line ("N passed, 0 failed", "N/N passed"), N above 0;
 *   - failed      it exits 1, or its count line counts a failure;
 *   - skipped     it exits 2: it cannot run here, and its last line says why (no browser, no MySQL, a file only the
 *                 repository holds); an environment, never a pass and never a failure. So is one that exits 0 having
 *                 passed nothing and skipped something: its first SKIP line says why, in place of its count line;
 *   - incomplete  it exits 0 before its count line, or with a count line of nothing at all ("0 passed, 0 failed"),
 *                 stops with any other code (a fatal error exits 255), or runs past its time and is stopped.
 *
 * Its last line is its last line that is not empty, the harness's "fixture ids:" trailer aside. A FAIL line is a
 * failure's label, an ENV line a change another writer made meanwhile (tests/harness/ShopChanges.php and
 * ProcessSeam::untouched(): a person, or the shop's own work; printed, not counted), a SKIP line an arm this site cannot
 * run. A line ends at a line end only: \R without the u flag also takes
 * the byte 0x85, which ends a star and many Greek letters in UTF-8.
 *
 * No PHP process of a suite it runs reaches the mailer: the suite, and every PHP process the suite starts, runs
 * harness/SuiteStart.php first (mail off, webhooks' requests off), named in an ini file of its own that PHP_INI_SCAN_DIR adds to PHP's own folders of
 * ini files. The SuiteStart is the one of the tests folder the suite's script is in, so the harness it starts with is
 * the harness the suite requires (build 89: the comparison ran the clean site's suites with the demo's SuiteStart, and
 * the clean site's own DefaultSeal could not be declared); a script in no tests folder starts with this one's. Each
 * file is written once, in a folder of its own in the system's temporary folder, and removed when the process that
 * wrote it ends.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/ProcessEnd.php';
require_once __DIR__ . '/DefaultSeal.php';

final class SuiteRun
{
    /** The longest a suite may run, in seconds, as the build runs allow it. */
    public const TIMEOUT = 900;

    /**
     * The seconds a suite stopped past its time is given to end (SIGTERM: its end runs, its run's tables and folders
     * removed, harness ProcessEnd) before it is killed (SIGKILL), which leaves them for the next run of its word.
     */
    public const GRACE = 60;

    /** @var array<string, string> Per SuiteStart.php, the folder of the ini file that names it, once written. */
    private static array $mailOff = [];

    public const PASSED = 'passed';
    public const FAILED = 'failed';
    public const SKIPPED = 'skipped';
    public const INCOMPLETE = 'incomplete';

    /**
     * Run a command in a process of its own, its input empty, its output and errors together, with a record of the
     * default seal of its own (harness DefaultSeal), which every process it starts writes to as well.
     *
     * @param list<string> $command The command and its arguments.
     * @param string $cwd The folder it runs in.
     * @param int $timeout The most seconds it may run before it is stopped.
     *
     * @return array{code: int, output: string, timedOut: bool, started: bool, sealed: list<string>} sealed: what the
     *         default seal refused in its processes (DefaultSeal::lines()).
     */
    public static function run(array $command, string $cwd, int $timeout = self::TIMEOUT): array
    {
        // A PHP process shows its errors on its error output, whatever the server's php.ini says: a fatal error with the
        // site's display_errors off left an exit 255 and nothing else (build 88, savings-percent). Joomla's framework
        // sets it again only where the site's configuration asks for error reporting of its own.
        if (preg_match('~(^|/)php[0-9.]*$~', (string) ($command[0] ?? '')) === 1) {
            array_splice($command, 1, 0, ['-d', 'display_errors=stderr']);
        }

        $log = (string) tempnam(sys_get_temp_dir(), 'alfa-suite-');
        $record = (string) tempnam(sys_get_temp_dir(), 'alfa-seal-');
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $cwd, [...self::environment(start: self::startOf(command: $command, cwd: $cwd)), DefaultSeal::RECORD => $record]);

        if (!\is_resource($process)) {
            @unlink($log);
            @unlink($record);

            return ['code' => -1, 'output' => '', 'timedOut' => false, 'started' => false, 'sealed' => []];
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
                $timedOut = true;
                $code = self::stop(process: $process);

                break;
            }

            usleep(200000);
        }

        proc_close($process);
        $output = (string) file_get_contents($log);
        @unlink($log);
        $sealed = DefaultSeal::lines($record);
        @unlink($record);

        return ['code' => $code, 'output' => $output, 'timedOut' => $timedOut, 'started' => true, 'sealed' => $sealed];
    }

    /**
     * Stop a suite past its time: SIGTERM, so it ends as on any other path, its end done (harness ProcessEnd), then
     * SIGKILL if it has not ended within GRACE.
     *
     * @param resource $process The suite's process.
     *
     * @return int Its exit code, -1 when it was killed or none is known.
     */
    private static function stop($process): int
    {
        proc_terminate($process, 15);
        $asked = time();

        while (time() - $asked <= self::GRACE) {
            $status = proc_get_status($process);

            if (!$status['running']) {
                return (int) $status['exitcode'];
            }

            usleep(200000);
        }

        ProcessEnd::kill($process);

        return -1;
    }

    /**
     * The SuiteStart.php a command's suite starts with: the one of the tests folder its PHP script is in, found by
     * walking up from the script to a folder that holds harness/SuiteStart.php; this one's when the command names no
     * script in a tests folder (a script of its own in the temporary folder, php -r).
     *
     * @param list<string> $command The command and its arguments.
     * @param string       $cwd     The folder it runs in, which a relative script is read from.
     */
    public static function startOf(array $command, string $cwd): string
    {
        foreach (\array_slice($command, 1) as $argument) {
            if (!str_ends_with($argument, '.php') || str_starts_with($argument, '-')) {
                continue;
            }

            $script = realpath(str_starts_with($argument, '/') ? $argument : rtrim($cwd, '/') . '/' . $argument);

            for ($folder = $script === false ? '' : \dirname($script); $folder !== '' && $folder !== '/' && $folder !== '.'; $folder = \dirname($folder)) {
                if (is_file($folder . '/harness/SuiteStart.php')) {
                    return $folder . '/harness/SuiteStart.php';
                }
            }

            break;
        }

        return __DIR__ . '/SuiteStart.php';
    }

    /**
     * The environment a suite runs in: this process's, and PHP's folders of ini files with one more, whose ini file
     * prepends harness/SuiteStart.php to every PHP script of the suite. The folders this process read stay first, by
     * name: the ones the environment names, else the one PHP was built with (PHP_CONFIG_FILE_SCAN_DIR), whose files load
     * the extensions on many servers (mysqli among them): a list without it would start PHP without them. A file this
     * process's configuration prepends, but SuiteStart itself, is named to SuiteStart, which runs it first. The folder
     * of this one comes last, so its file is the one PHP prepends.
     *
     * @param string $start The SuiteStart.php to prepend (startOf()).
     *
     * @return array<string, string>
     */
    private static function environment(string $start): array
    {
        if (!isset(self::$mailOff[$start])) {
            $folder = sys_get_temp_dir() . '/alfa-mail-off-' . bin2hex(random_bytes(4));

            if (!is_file($start) || !mkdir($folder, 0700) || file_put_contents($folder . '/alfa-mail-off.ini', 'auto_prepend_file="' . $start . "\"\n") === false) {
                throw new RuntimeException('SuiteRun: mail cannot be switched off for the suites (' . $folder . ')');
            }

            // Removed at this process's end, however it ends but by SIGKILL (harness ProcessEnd).
            ProcessEnd::folder($folder);
            self::$mailOff[$start] = $folder;
        }

        $folders = getenv('PHP_INI_SCAN_DIR');
        $folders = \is_string($folders) ? $folders : PHP_CONFIG_FILE_SCAN_DIR;
        $earlier = (string) ini_get('auto_prepend_file');

        return array_merge(getenv(), [
            'PHP_INI_SCAN_DIR' => ($folders !== '' ? $folders . PATH_SEPARATOR : '') . self::$mailOff[$start],
            // A runner run by a runner prepends SuiteStart already: what it ran first is still run first, once.
            'ALFA_MAIL_OFF_EARLIER' => basename($earlier) === 'SuiteStart.php' ? (string) getenv('ALFA_MAIL_OFF_EARLIER') : $earlier,
        ]);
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

        $counted = preg_match('~(\d+) passed, (\d+) failed(?:, (\d+) skipped)?|(\d+)/(\d+) passed~', $last, $count, PREG_UNMATCHED_AS_NULL) === 1;
        $error = self::firstError(output: $output);
        $failedCount = $counted && (isset($count[2]) ? (int) $count[2] > 0 : (int) $count[4] !== (int) $count[5]);
        $nothingPassed = $counted && !$failedCount && (int) ($count[1] ?? $count[4]) === 0;
        $skippedSome = $skips !== [] || (int) ($count[3] ?? 0) > 0;
        $state = match (true) {
            $timedOut => self::INCOMPLETE,
            $code === 2 => self::SKIPPED,
            $code === 1 => self::FAILED,
            $code !== 0, !$counted => self::INCOMPLETE,
            $failedCount => self::FAILED,
            $nothingPassed => $skippedSome ? self::SKIPPED : self::INCOMPLETE,
            default => self::PASSED,
        };

        // A suite that passed nothing is named by why it was skipped, not by a count line of zeros.
        if ($state === self::SKIPPED && $nothingPassed && $skips !== []) {
            $last = $skips[0];
        }

        // A run that stopped before its count line is named by its first error, not by its last line (a dump's closing
        // brace, build 88): the runner's line and the comparison's say what stopped it.
        if ($state === self::INCOMPLETE && $error !== '') {
            $last = $error;
        }

        return ['state' => $state, 'last' => $last, 'fails' => $fails, 'env' => $env, 'skips' => $skips];
    }

    /**
     * The first error a run's output names: a fatal or parse error PHP printed, or the class and the message of a
     * Throwable Joomla's error handler dumped; '' when it names none.
     *
     * @param string $output Everything the run printed.
     */
    public static function firstError(string $output): string
    {
        $lines = preg_split('~\r\n|\r|\n~', $output) ?: [];
        $class = '';

        foreach ($lines as $at => $line) {
            if (preg_match('~^\s*(?:PHP )?(?:Fatal|Parse) error:\s+(.+)$~', $line, $found) === 1) {
                return trim($found[1]);
            }

            if (preg_match('~^\s*([A-Za-z_\\\\][A-Za-z0-9_\\\\]*) \{#\d+$~', $line, $found) === 1) {
                $class = substr((string) strrchr('\\' . $found[1], '\\'), 1);
            }

            if (preg_match('~^\s*#message: (.*)$~', $line, $found) === 1) {
                $message = trim($found[1]);

                // A message of several lines is dumped between triple quotes: its first line is the next one.
                if ($message === '"""') {
                    $message = trim((string) ($lines[$at + 1] ?? ''));
                }

                // The dump writes a line's end inside the message as \n.
                $message = (string) preg_replace('~\\\\n$~', '', trim($message, '"'));

                return $class !== '' ? $class . ': ' . $message : $message;
            }
        }

        return '';
    }
}

<?php

/**
 * WHAT A PROCESS OF A SUITE MADE IS REMOVED HOWEVER IT ENDS, BUT BY SIGKILL.
 *
 * tests/harness/ProcessEnd.php keeps the work a process must do when it ends (a run's tables and folders, a process's
 * tables of kept rows, the seam's cache and log folders) and does it on every way a process ends: its last shutdown
 * function, the destructor of an object of its own after a shutdown function that exited or threw, and SIGTERM,
 * SIGINT and SIGHUP turned into an exit. Build 86 left run tables and tables of kept rows behind on the paths a
 * shutdown function alone misses.
 *
 *   [PE1] ★ a process that kept two works, and a third between them that fails, does both, once each, in the order
 *         kept, and names the one that failed, on every path: its end, an exit with a failure, an uncaught exception,
 *         a fatal error (its time limit run out), memory exhausted, a shutdown function of the suite's that exits or throws first, SIGTERM,
 *         SIGINT, SIGHUP
 *   [PE2] ★ SIGKILL leaves them (the one path it may), and a process forked from one that kept works does none of
 *         them: they are its parent's
 *   [PE3] ★ the runner stops a suite past its time with SIGTERM first (SuiteRun::stop()): the suite's works are done
 *         and it ends with 128 + SIGTERM, not killed
 *   [PE4] ★ the run (IsolatedRun), the tables of kept rows (RowSums) and the seam's folders (ProcessSeam) queue their
 *         end only through ProcessEnd (last(), folder()), no shutdown function of their own
 *   [PE5] ★ a folder kept for the end goes after every other work, so a work that still writes a line of the log in it
 *         does not bring it back; a process killed through ProcessEnd::kill() leaves no cache and no log folder of the
 *         seam's in the temporary folder, and another process's stays
 *
 * No site, no database: each path is a process of its own, which writes a line in a file of the suite's own for each
 * work it does.
 *
 *   php tests/setup/process-end-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

// A process that keeps two works and a failing one between them, then ends the way it is asked to.
if (isset($options['child'])) {
    $marks = (string) $options['marks'];
    ProcessEnd::last(what: 'the first mark', work: static fn () => file_put_contents($marks, 'first ' . getmypid() . "\n", FILE_APPEND));
    ProcessEnd::last(what: 'the failing work', work: static function (): void {
        throw new RuntimeException('it fails on purpose');
    });
    ProcessEnd::last(what: 'the second mark', work: static fn () => file_put_contents($marks, 'second ' . getmypid() . "\n", FILE_APPEND));

    match ($options['child']) {
        'end' => null,
        'exit' => exit(1),
        'throw' => throw new RuntimeException('the process stops here'),
        // A fatal error that is no exception: the time limit run out.
        'fatal' => (static function (): void {
            set_time_limit(1);

            for ($turn = 0; $turn < PHP_INT_MAX; $turn++) {
                $turn += 0;
            }
        })(),
        'memory' => (static function (): void {
            ini_set('memory_limit', '16M');
            $kept = [];

            for ($piece = 0; $piece < PHP_INT_MAX; $piece++) {
                $kept[] = str_repeat('x', 1 << 16);
            }
        })(),
        'shutdown-exit' => register_shutdown_function(static function (): void {
            exit(1);
        }),
        'shutdown-throw' => register_shutdown_function(static function (): void {
            throw new RuntimeException('a shutdown function of the suite\'s throws');
        }),
        'fork' => (static function (): void {
            $child = pcntl_fork();

            if ($child === 0) {
                exit(0);
            }

            pcntl_waitpid($child, $status);
        })(),
        'wait' => (static function (): void {
            echo "ready\n";
            fflush(STDOUT);

            for ($second = 0; $second < 30; $second++) {
                sleep(1);
            }
        })(),
        // A folder kept first, and a work kept after it that writes in it, making it again when it is gone.
        'late-line' => (static function () use ($marks): void {
            mkdir($marks . '-log', 0700);
            ProcessEnd::folder($marks . '-log');
            ProcessEnd::last(what: 'the late line', work: static function () use ($marks): void {
                is_dir($marks . '-log') || mkdir($marks . '-log', 0700);
                file_put_contents($marks . '-log/line', 'late');
            });
        })(),
        // The folders the seam makes a process of its copies, by its id.
        'seam-folders' => (static function (): void {
            foreach (['cache', 'log'] as $kind) {
                mkdir(sys_get_temp_dir() . '/alfa-process-seam-' . $kind . '-' . getmypid() . '-' . bin2hex(random_bytes(4)), 0700);
            }

            echo getmypid(), "\n";
            fflush(STDOUT);
            sleep(30);
        })(),
        default => exit(3),
    };

    exit(0);
}

$pass = 0;
$fail = 0;
$skip = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "What a process made is removed however it ends\n" . str_repeat('=', 70) . "\n";
$folder = sys_get_temp_dir() . '/alfa-process-end-suite-' . bin2hex(random_bytes(4));
mkdir($folder, 0700);
ProcessEnd::folder($folder);

/**
 * A process ended the way given; a signal, when one is given, sent once it says it is ready. What it did: its exit
 * code, the works it did in order (by name, each with the process that did it), and whether it named the failing one.
 *
 * @return array{code: int, done: list<string>, others: int, named: bool}
 */
$ended = static function (string $mode, ?int $signal = null) use ($folder): array {
    $marks = $folder . '/' . $mode . '.marks';
    $process = proc_open([PHP_BINARY, __FILE__, 'child=' . ($signal === null ? $mode : 'wait'), 'marks=' . $marks], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

    if ($signal !== null) {
        fgets($pipes[1]);
        proc_terminate($process, $signal);
    }

    stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $lines = array_values(array_filter(explode("\n", (string) @file_get_contents($marks))));
    $pids = array_unique(array_map(static fn (string $line): string => (string) substr($line, strpos($line, ' ') + 1), $lines));

    return [
        'code' => $status,
        'done' => array_map(static fn (string $line): string => (string) strtok($line, ' '), $lines),
        'others' => \count($pids) > 1 ? \count($pids) - 1 : 0,
        'named' => str_contains($errors, 'ProcessEnd: the failing work was not removed: it fails on purpose'),
    ];
};

$both = ['done' => ['first', 'second'], 'others' => 0, 'named' => true];

// ── PE1 ─────────────────────────────────────────────────────────────────────
echo "PE1 every way a process ends\n";
$paths = [
    'its end' => ['end', null, 0],
    'an exit with a failure' => ['exit', null, 1],
    'an uncaught exception' => ['throw', null, 255],
    'a fatal error' => ['fatal', null, 255],
    'memory exhausted' => ['memory', null, 255],
    'a shutdown function of the suite\'s that exits first' => ['shutdown-exit', null, 1],
    'a shutdown function of the suite\'s that throws first' => ['shutdown-throw', null, 255],
];
$signals = \function_exists('pcntl_signal') ? ['SIGTERM' => 15, 'SIGINT' => 2, 'SIGHUP' => 1] : [];

foreach ($signals as $name => $signal) {
    $paths[$name] = [strtolower($name), $signal, 128 + $signal];
}

$got = [];
$want = [];

foreach ($paths as $path => [$mode, $signal, $code]) {
    $got[$path] = $ended(mode: $mode, signal: $signal);
    $want[$path] = ['code' => $code] + $both;
}

$check('[PE1] ★ both works done, once each, in the order kept, the failing one named, on every path', $got, $want);

if ($signals === []) {
    $skip++;
    echo "  SKIP [PE1] the signals: this PHP has no pcntl\n";
}

// ── PE2 ─────────────────────────────────────────────────────────────────────
echo "PE2 SIGKILL, and a forked process\n";
// proc_close() answers the signal that killed a process.
$check('[PE2] ★ SIGKILL leaves the works undone: the one path a run may leave its tables, for its next sweep', $ended(mode: 'sigkill', signal: 9), [
    'code' => 9, 'done' => [], 'others' => 0, 'named' => false,
]);

if (\function_exists('pcntl_fork')) {
    $check('[PE2] ★ a process forked from one that kept works does none of them: the parent does each once', $ended(mode: 'fork'), ['code' => 0] + $both);
} else {
    $skip++;
    echo "  SKIP [PE2] a forked process: this PHP has no pcntl\n";
}

// ── PE3 ─────────────────────────────────────────────────────────────────────
echo "PE3 the runner stops a suite past its time\n";
require_once \dirname(__DIR__) . '/harness/SuiteRun.php';
$marks = $folder . '/runner.marks';
$stopped = SuiteRun::run([PHP_BINARY, __FILE__, 'child=wait', 'marks=' . $marks], getcwd() ?: sys_get_temp_dir(), timeout: 1);
$check('[PE3] ★ stopped with SIGTERM: its works done, its exit 128 + SIGTERM, not killed', [
    $stopped['timedOut'], $stopped['code'], array_values(array_map(static fn (string $line): string => (string) strtok($line, ' '), array_filter(explode("\n", (string) @file_get_contents($marks))))),
], [true, $signals === [] ? -1 : 143, $signals === [] ? [] : ['first', 'second']]);

// ── PE4 ─────────────────────────────────────────────────────────────────────
echo "PE4 one way to the end\n";
$own = [];

foreach (['IsolatedRun.php', 'RowSums.php', 'ProcessSeam.php'] as $file) {
    $text = (string) file_get_contents(\dirname(__DIR__) . '/harness/' . $file);
    $own[$file] = [substr_count($text, 'register_shutdown_function('), preg_match('/ProcessEnd::(last|folder)\(/', $text) === 1];
}

$check('[PE4] ★ the run, the tables of kept rows and the seam\'s folders end through ProcessEnd (last(), folder()) alone', $own, [
    'IsolatedRun.php' => [0, true], 'RowSums.php' => [0, true], 'ProcessSeam.php' => [0, true],
]);

// ── PE5 ─────────────────────────────────────────────────────────────────────
echo "PE5 the folders of the temporary folder\n";
$late = $ended(mode: 'late-line');
$check('[PE5] ★ a folder goes after every other work: a line written at the end does not bring it back', [$late['done'], is_dir($folder . '/late-line.marks-log')], [['first', 'second'], false]);
$ofSeam = static fn (int $id): int => \count(glob(sys_get_temp_dir() . '/alfa-process-seam-*-' . $id . '-*', GLOB_ONLYDIR) ?: []);
$killed = proc_open([PHP_BINARY, __FILE__, 'child=seam-folders', 'marks=' . $folder . '/killed.marks'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
$ids = [(int) trim((string) fgets($pipes[1])), getmypid()];
// A folder of another process of the seam's: this one's.
$other = sys_get_temp_dir() . '/alfa-process-seam-cache-' . $ids[1] . '-' . bin2hex(random_bytes(4));
mkdir($other, 0700);
ProcessEnd::folder($other);
$stood = array_map($ofSeam, $ids);
ProcessEnd::kill($killed);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($killed);
$check('[PE5] ★ a process killed on purpose leaves no cache and no log folder of the seam\'s, and another process\'s stays', [$stood, array_map($ofSeam, $ids)], [[2, 1], [0, 1]]);

echo "\nprocess end: {$pass} passed, {$fail} failed, {$skip} skipped\n";
exit($fail === 0 ? 0 : 1);

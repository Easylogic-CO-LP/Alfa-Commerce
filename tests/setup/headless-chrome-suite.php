<?php

/**
 * A SUITE'S HEADLESS CHROME ENDS WITH IT, AND ITS FOLDER GOES, WHATEVER WAY THE SUITE ENDS.
 *
 * Build 103, the Mac the lanes work on: seven headless Chromes of runs long over, each with a profile of 160 MB in the
 * temporary folder. HeadlessChrome ended its Chrome in a finally block, which PHP does not run on an exit, a fatal error
 * or a signal, nor when the pipe a suite writes to is closed.
 *
 *   [HC1] ★ a page acted on, a page's DOM and its picture, the suite going on to its end: each read gives what it did,
 *         and no Chrome and no folder of it is left, right after the read
 *   [HC2] ★ the suite stopped while a page is open: an exit, an uncaught error, memory exhausted, the pipe it writes to
 *         closed, SIGTERM, SIGINT, SIGHUP, and SIGTERM while a DOM is read: nothing is left
 *   [HC3] ★ killed (SIGKILL), it leaves its Chrome running and its folder; the next process that opens a page ends that
 *         Chrome and removes the folder, as it does after a command line's time limit (SIGALRM), and leaves the page of a
 *         process that lives alone
 *
 * No site, no database: each way is a process of its own, whose folders are told by the process's number in their name.
 *
 *   php tests/setup/headless-chrome-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';

$page = '<!DOCTYPE html><html><body><p id="said">before</p><script>document.getElementById("said").textContent = "after";</script></body></html>';

// A process that opens a page and then ends the way it is asked to.
if (str_starts_with((string) ($argv[1] ?? ''), 'child=')) {
    $way = substr((string) $argv[1], 6);
    $open = static function (HeadlessChromeTab $tab) use ($way): mixed {
        echo "open\n";
        fflush(STDOUT);

        match ($way) {
            'exit' => exit(1),
            'error' => throw new Error('the suite stops here'),
            'memory' => (static function (): void {
                ini_set('memory_limit', '16M');
                $kept = [];

                for ($piece = 0; $piece < PHP_INT_MAX; $piece++) {
                    $kept[] = str_repeat('x', 1 << 16);
                }
            })(),
            // Its reader is gone: PHP stops at a write to the closed pipe.
            'pipe' => (static function (): void {
                for ($line = 0; $line < 400; $line++) {
                    echo "still here\n";
                    flush();
                    usleep(50000);
                }
            })(),
            'wait' => $tab->wait(25000),
            default => null,
        };

        return $tab->evaluate('document.getElementById("said").textContent');
    };

    if ($way === 'dom') {
        // A page that never ends its reading: Chrome runs to its limit.
        echo "open\n";
        fflush(STDOUT);
        HeadlessChrome::dom('<!DOCTYPE html><html><body><script>for (;;) {}</script></body></html>');
        exit(0);
    }

    HeadlessChrome::session($page, $open);
    exit(0);
}

$pass = 0;
$fail = 0;
$unmeasured = [];
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A suite's headless Chrome ends with it\n" . str_repeat('=', 70) . "\n";

/** What is left of a process's pages: [its folders, the programs that name one]. */
$left = static function (int $pid): array {
    $folders = \count(glob(sys_get_temp_dir() . '/alfa-chrome-' . $pid . '-*') ?: []);
    // Read with no shell, whose own words would hold the name looked for.
    $process = proc_open(['ps', 'axww', '-o', 'command='], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    $commands = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    \is_resource($process) && proc_close($process);

    return [$folders, substr_count($commands, '/alfa-chrome-' . $pid . '-') > 0];
};

if (HeadlessChrome::binary() === '') {
    $unmeasured = ['[HC1]', '[HC2]', '[HC3]'];
} else {
    // ── HC1 ─────────────────────────────────────────────────────────────────
    echo "HC1 the suite goes on\n";
    $own = (int) getmypid();
    $during = null;
    $read = HeadlessChrome::session($page, static function (HeadlessChromeTab $tab) use ($left, $own, &$during): mixed {
        $during = $left($own);

        return $tab->evaluate('document.getElementById("said").textContent');
    });
    $check('[HC1] ★ a page acted on: its script\'s word, its Chrome there meanwhile and gone right after, its folder too', [$read, $during, $left($own)], ['after', [1, true], [0, false]]);
    $dom = (string) HeadlessChrome::dom($page);
    $check('[HC1] ★ a page\'s DOM, once its script ran; nothing is left', [str_contains($dom, '<p id="said">after</p>'), $left($own)], [true, [0, false]]);

    if (\function_exists('imagecreatefrompng')) {
        $picture = HeadlessChrome::picture('<!DOCTYPE html><html><body style="margin:0;background:#00ff00"></body></html>', 600);
        $check('[HC1] ★ a page\'s picture, as wide as asked and of its colour; nothing is left', [$picture ? [imagesx($picture), imagecolorat($picture, 10, 10) & 0xffffff] : null, $left($own)], [[600, 0x00ff00], [0, false]]);
    }

    // ── HC2 ─────────────────────────────────────────────────────────────────
    echo "HC2 the suite is stopped while a page is open\n";

    /** A process stopped the way given, once its page is open: its number, and whether the page was. */
    $stopped = static function (string $way, ?int $signal = null): array {
        $process = proc_open([PHP_BINARY, __FILE__, 'child=' . $way], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $pid = \is_resource($process) ? proc_get_status($process)['pid'] : 0;
        $opened = fgets($pipes[1]) === "open\n";
        $way === 'dom' && usleep(1500000);
        $way === 'pipe' && fclose($pipes[1]);
        $signal !== null && posix_kill($pid, $signal);
        $way !== 'pipe' && stream_get_contents($pipes[1]);
        \is_resource($process) && proc_close($process);

        return [$pid, $opened];
    };
    $ways = ['an exit' => ['exit', null], 'an uncaught error' => ['error', null], 'memory exhausted' => ['memory', null], 'the pipe it writes to closed' => ['pipe', null]];

    if (\function_exists('pcntl_signal') && \function_exists('posix_kill')) {
        $ways += ['SIGTERM' => ['wait', 15], 'SIGINT' => ['wait', 2], 'SIGHUP' => ['wait', 1], 'SIGTERM while a DOM is read' => ['dom', 15]];
    } else {
        $unmeasured[] = '[HC2] the signals and [HC3]: this PHP has no pcntl or posix';
    }

    $got = [];

    foreach ($ways as $name => [$way, $signal]) {
        [$pid, $opened] = $stopped($way, $signal);
        $got[$name] = [$opened, $left($pid)];
    }

    $check('[HC2] ★ its Chrome and its folder are gone once it has ended', $got, array_fill_keys(array_keys($ways), [true, [0, false]]));

    // ── HC3 ─────────────────────────────────────────────────────────────────
    if (\function_exists('posix_kill')) {
        echo "HC3 the suite is killed\n";
        [$killed, $opened] = $stopped('wait', 9);
        $check('[HC3] ★ killed, it leaves both', [$opened, $left($killed)], [true, [1, true]]);
        [$late, $opened] = $stopped('wait', 14);
        // PHP takes the signal for its own time limit on some systems, and ends as after a fatal error.
        echo '  note [HC3] stopped by its command line\'s time limit, this PHP leaves ', json_encode($left($late)), "\n";
        $check('[HC3] ★ the page it had opened swept the killed one\'s', [$opened, $left($killed)], [true, [0, false]]);
        // A process that lives, its page open.
        $living = proc_open([PHP_BINARY, __FILE__, 'child=wait'], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $livingPid = \is_resource($living) ? proc_get_status($living)['pid'] : 0;
        fgets($pipes[1]);
        $stopped('end');
        $check('[HC3] ★ nothing is left of the one whose time ran out either; the page of a process that lives is left alone', [$left($late), $left($livingPid)], [[0, false], [1, true]]);
        posix_kill($livingPid, 15);
        stream_get_contents($pipes[1]);
        \is_resource($living) && proc_close($living);
        $check('[HC3] and it ends as any other', $left($livingPid), [0, false]);
    }
}

echo "\nheadless chrome: {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

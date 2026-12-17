<?php

/**
 * THE SUITES' RUNNER SAYS OF EACH SUITE WHETHER IT PASSED, FAILED, COULD NOT RUN HERE OR DID NOT FINISH.
 *
 * tests/run-suites.php runs the suites one after another and reads each by the rules of tests/harness/SuiteRun.php,
 * which the comparison of a clean install with an update reads them by too.
 *
 *   [RS1] ★ the rules: a count line of no failure after exit 0 passed; exit 1, or a count line of a failure, failed;
 *         exit 2 skipped, for its environment; exit 0 before the count line, any other code, or a run stopped at its
 *         time incomplete; the last line skips the fixture ids trailer; FAIL, ENV and SKIP lines are kept whole (a star
 *         and Greek letters too); a suite that passed nothing is never passed, whatever it exits with: skipped when it
 *         skipped something, named by why in place of its count line, incomplete when it counted nothing at all (builds
 *         104 to 109: two suites that tested nothing counted as passed)
 *   [RS2] ★ a run past its time is stopped, and says so
 *   [RS3] ★ the runner on a site's installed tests folder: each suite from the site's root, one line each, a failure's
 *         labels and another writer's changes under it, the count line keeping the four apart, each suite's output in
 *         its file, exit 1 when one failed or stopped (one that stopped alone too); only= and list= choose the suites;
 *         all of them passed exits 0
 *   [RS4] ★ a run that stopped before its count line is named by its first error, not by its last line: a fatal error
 *         PHP printed, or the class and the message of a Throwable Joomla's handler dumped, a message of several lines
 *         by its first; and a suite's process shows its errors on its error output whatever php.ini says (build 88:
 *         exit 255 and "}", or nothing)
 *   [RS5] ★ a suite starts with the SuiteStart of its own tests folder, so the harness it starts with is the harness it
 *         requires; a script in no tests folder starts with this one's (build 89: the comparison ran the clean site's
 *         suites with the demo's SuiteStart, and the clean site's own DefaultSeal could not be declared)
 *
 * Writes only in a folder of its own in the system's temporary folder, removed at the end.
 *
 *   php tests/setup/run-suites-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once \dirname(__DIR__) . '/harness/SuiteRun.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The suites' runner\n" . str_repeat('=', 70) . "\n";

// ── RS1 ─────────────────────────────────────────────────────────────────────
echo "RS1 the rules\n";
$state = static fn (int $code, string $output, bool $timedOut = false): string => SuiteRun::verdict(code: $code, output: $output, timedOut: $timedOut)['state'];
$check('[RS1] ★ passed, failed, skipped and incomplete, each by its exit code and its count line', [
    $state(0, "  ok   one\na: 3 passed, 0 failed\nfixture ids: 4\n\n"),
    $state(0, "b: 12/12 passed\n"),
    $state(1, "  FAIL [B1] red\nb: 1 passed, 1 failed\n"),
    $state(1, "NOTE a sentence and no count line\n"),
    $state(0, "c: 2 passed, 1 failed\n"),
    $state(0, "c: 11/12 passed\n"),
    $state(2, "Chrome is needed: the page is drawn by a browser.\n"),
    $state(0, "d: 2 passed\n{\"error\":\"refused\"}\n"),
    $state(255, "PHP Fatal error: stopped\n"),
    $state(0, "e: 1 passed, 0 failed\n", true),
], [SuiteRun::PASSED, SuiteRun::PASSED, SuiteRun::FAILED, SuiteRun::FAILED, SuiteRun::FAILED, SuiteRun::FAILED, SuiteRun::SKIPPED, SuiteRun::INCOMPLETE, SuiteRun::INCOMPLETE, SuiteRun::INCOMPLETE]);
$check('[RS1] ★ the last line skips the trailer; FAIL, ENV and SKIP lines are kept whole', SuiteRun::verdict(code: 1, output: "  FAIL  [F1] \u{2605} υπάρχει, a star and Greek\r\n  ENV   product 12 changed by user 40 at 10:02\n  SKIP [S1] no order here\nf: 4 passed, 1 failed, 1 skipped\nfixture ids: 9\n"), [
    'state' => SuiteRun::FAILED,
    'last' => 'f: 4 passed, 1 failed, 1 skipped',
    'fails' => ["[F1] \u{2605} υπάρχει, a star and Greek"],
    'env' => ['product 12 changed by user 40 at 10:02'],
    'skips' => ['[S1] no order here'],
]);
$none = "  SKIP the plugin is not installed here\ng: 0 passed, 0 failed, 1 skipped\n";
$check('[RS1] ★ a suite that passed nothing is never passed: skipped when it skipped something, incomplete when it counted nothing; one arm that passed or failed decides as before', [
    $state(0, $none),
    $state(0, "g: 0 passed, 0 failed, 1 skipped\n"),
    $state(0, "g: 0 passed, 0 failed\n"),
    $state(0, "g: 0/0 passed\n"),
    $state(0, "  SKIP [G2] no browser\ng: 3 passed, 0 failed, 1 skipped\n"),
    $state(0, "  SKIP [G2] no browser\ng: 0 passed, 1 failed, 1 skipped\n"),
], [SuiteRun::SKIPPED, SuiteRun::SKIPPED, SuiteRun::INCOMPLETE, SuiteRun::INCOMPLETE, SuiteRun::PASSED, SuiteRun::FAILED]);
$check('[RS1] ★ it is named by why it was skipped, whether it exits 0 or 2; one that passed an arm by its count line', [
    SuiteRun::verdict(code: 0, output: $none)['last'],
    SuiteRun::verdict(code: 2, output: $none)['last'],
    SuiteRun::verdict(code: 2, output: "  SKIP [G2] no browser\ng: 3 passed, 0 failed, 1 skipped\n")['last'],
], ['the plugin is not installed here', 'the plugin is not installed here', 'g: 3 passed, 0 failed, 1 skipped']);

// ── RS2 ─────────────────────────────────────────────────────────────────────
echo "RS2 a run past its time\n";
$root = sys_get_temp_dir() . '/alfa-run-suites-' . bin2hex(random_bytes(3));
$write = static function (string $path, string $content) use ($root): void {
    @mkdir(\dirname($root . '/' . $path), 0700, true);
    file_put_contents($root . '/' . $path, $content);
};
ProcessEnd::folder($root);
$write('slow.php', "<?php\necho \"started\\n\";\nsleep(5);\necho \"s: 1 passed, 0 failed\\n\";\n");
$started = microtime(true);
$slow = SuiteRun::run(command: [PHP_BINARY, 'slow.php'], cwd: $root, timeout: 1);
$check('[RS2] ★ stopped at its time, said so, incomplete', [$slow['timedOut'], microtime(true) - $started < 4, SuiteRun::verdict(code: $slow['code'], output: $slow['output'], timedOut: $slow['timedOut'])['state']], [true, true, SuiteRun::INCOMPLETE]);

// ── RS3 ─────────────────────────────────────────────────────────────────────
echo "RS3 the runner on a site's installed tests folder\n";
$site = $root . '/site';
$tests = 'site/administrator/components/com_alfa/tests';
$write($tests . '/run-suites.php', (string) file_get_contents(\dirname(__DIR__) . '/run-suites.php'));
$write($tests . '/harness/SuiteRun.php', (string) file_get_contents(\dirname(__DIR__) . '/harness/SuiteRun.php'));
$write($tests . '/harness/ProcessEnd.php', (string) file_get_contents(\dirname(__DIR__) . '/harness/ProcessEnd.php'));
$write($tests . '/harness/DefaultSeal.php', (string) file_get_contents(\dirname(__DIR__) . '/harness/DefaultSeal.php'));
$write($tests . '/harness/SuiteStart.php', (string) file_get_contents(\dirname(__DIR__) . '/harness/SuiteStart.php'));
$write($tests . '/harness/OutboundOff.php', (string) file_get_contents(\dirname(__DIR__) . '/harness/OutboundOff.php'));
$write($tests . '/harness/MailOff.php', (string) file_get_contents(\dirname(__DIR__) . '/harness/MailOff.php'));
$write($tests . '/harness/not-a-suite.php', "<?php\nexit(1);\n");
$write($tests . '/a/green-suite.php', "<?php\necho is_file('administrator/components/com_alfa/tests/a/green-suite.php') ? \"  ok   from the root\\n\" : \"  FAIL [G1] not from the site's root\\n\";\necho \"green: 1 passed, 0 failed\\n\";\n");
$write($tests . '/a/red-suite.php', "<?php\necho \"  FAIL [R1] \u{2605} the red one\\n\";\necho \"red: 1 passed, 1 failed\\n\";\nexit(1);\n");
$write($tests . '/b/env-suite.php', "<?php\necho \"  ENV   product 7 changed by user 3 at 09:00\\n\";\necho \"env: 2 passed, 0 failed\\n\";\n");
$write($tests . '/b/none-suite.php', "<?php\necho \"  SKIP the plugin is not installed here\\n\\nnone: 0 passed, 0 failed, 1 skipped\\n\";\n");
$write($tests . '/b/skip-suite.php', "<?php\necho \"MySQL is needed: the run makes its own tables.\\n\";\nexit(2);\n");
$write($tests . '/c/fatal-suite.php', "<?php\necho \"c: starting\\n\";\nexit(255);\n");
$write('list.txt', "# the green ones\na/green-suite.php\n\nb/env-suite.php\n");
$runner = static function (array $arguments) use ($site): array {
    $run = SuiteRun::run(command: [PHP_BINARY, 'administrator/components/com_alfa/tests/run-suites.php', ...$arguments], cwd: $site, timeout: 60);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', $run['output']) ?: [], static fn (string $line): bool => $line !== '' && !str_starts_with($line, 'Each suite')));

    return [$run['code'], $lines];
};
[$code, $lines] = $runner(['out=' . $root . '/out']);
$check('[RS3] ★ each suite one line, a failure\'s labels and another writer\'s changes under it, the count line keeping the four apart, exit 1', [$code, $lines], [1, [
    'ok         a/green-suite.php: exit 0, green: 1 passed, 0 failed',
    'FAILED     a/red-suite.php: exit 1, red: 1 passed, 1 failed',
    "           FAIL [R1] \u{2605} the red one",
    'ok         b/env-suite.php: exit 0, env: 2 passed, 0 failed',
    '           ENV  product 7 changed by user 3 at 09:00',
    'SKIPPED    b/none-suite.php: exit 0, the plugin is not installed here',
    'SKIPPED    b/skip-suite.php: exit 2, MySQL is needed: the run makes its own tables.',
    'INCOMPLETE c/fatal-suite.php: exit 255, c: starting',
    '6 suites: 2 passed, 1 failed, 2 skipped (environment), 1 incomplete; 1 with changes of other writers meanwhile (ENV, not counted)',
]]);
$files = glob($root . '/out/*.txt') ?: [];
sort($files);
$check('[RS3] each suite\'s whole output in its own file', [array_map('basename', $files), (string) file_get_contents($root . '/out/a_red-suite.txt')], [
    ['a_green-suite.txt', 'a_red-suite.txt', 'b_env-suite.txt', 'b_none-suite.txt', 'b_skip-suite.txt', 'c_fatal-suite.txt'],
    "  FAIL [R1] \u{2605} the red one\nred: 1 passed, 1 failed\n",
]);
[$code, $lines] = $runner(['only=b/', 'out=' . $root . '/out-b']);
$check('[RS3] only= keeps the suites of a folder; a skipped one fails nothing', [$code, end($lines)], [0, '3 suites: 1 passed, 0 failed, 2 skipped (environment), 0 incomplete; 1 with changes of other writers meanwhile (ENV, not counted)']);
[$code, $lines] = $runner(['only=c/', 'out=' . $root . '/out-c']);
$check('[RS3] a suite that stopped before its end alone fails the run', [$code, end($lines)], [1, '1 suites: 0 passed, 0 failed, 0 skipped (environment), 1 incomplete']);
[$code, $lines] = $runner(['list=' . $root . '/list.txt', 'out=' . $root . '/out-list']);
$check('[RS3] list= runs the suites it names, comments and empty lines aside; all passed exits 0', [$code, end($lines)], [0, '2 suites: 2 passed, 0 failed, 0 skipped (environment), 0 incomplete; 1 with changes of other writers meanwhile (ENV, not counted)']);

// ── RS4 ─────────────────────────────────────────────────────────────────────
echo "RS4 a run that stopped says what stopped it\n";
$check('[RS4] ★ named by its first error: a dump\'s class and message, a message of several lines by its first, a fatal error PHP printed', [
    SuiteRun::verdict(code: 255, output: "  ok   one\nRuntimeException {#171\n  #message: \"Configuration class does not exist.\"\n  #code: 0\n}\n")['last'],
    SuiteRun::verdict(code: 255, output: "Symfony\\Component\\ErrorHandler\\Error\\ClassNotFoundError {#194\n  #message: \"\"\"\n    Attempted to load class \"Runner\" from namespace \"X\".\\n\n    Did you forget\n    \"\"\"\n}\n")['last'],
    SuiteRun::verdict(code: 255, output: "PHP Fatal error:  Uncaught Error: Class \"JLoader\" not found in /x.php:12\n")['last'],
    SuiteRun::verdict(code: 255, output: "  ok   one\n}\n")['last'],
], [
    'RuntimeException: Configuration class does not exist.',
    'ClassNotFoundError: Attempted to load class "Runner" from namespace "X".',
    'Uncaught Error: Class "JLoader" not found in /x.php:12',
    '}',
]);
$write('fatal.php', "<?php\necho ini_get('display_errors'), \"\\n\";\nnew RunSuitesNoSuchClass();\n");
$fatal = SuiteRun::run(command: [PHP_BINARY, 'fatal.php'], cwd: $root, timeout: 30);
$check('[RS4] ★ a suite\'s process shows its errors on its error output, and its fatal error names its run', [
    (string) strtok($fatal['output'], "\n"),
    SuiteRun::verdict(code: $fatal['code'], output: $fatal['output'])['last'],
], ['stderr', 'Uncaught Error: Class "RunSuitesNoSuchClass" not found in ' . realpath($root) . '/fatal.php:3']);

// ── RS5 ─────────────────────────────────────────────────────────────────────
echo "RS5 a suite starts with its own tests folder's SuiteStart\n";
// Another tests folder, as another site's: its SuiteStart says it ran; its suite says which ran.
$write('other/tests/harness/SuiteStart.php', "<?php\n\$GLOBALS['alfa_rs5_start'] = __FILE__;\n");
$write('other/tests/setup/rs5-suite.php', "<?php\necho \$GLOBALS['alfa_rs5_start'] ?? 'another SuiteStart', \"\\n\";\n");
// A script in no tests folder: this folder's SuiteStart, which switches the outbound requests off first.
$write('plain.php', "<?php\necho class_exists('OutboundOff', false) ? 'this SuiteStart' : 'none', \"\\n\";\n");
$ran = static fn (array $run): string => trim((string) strtok($run['output'], "\n"));
$check('[RS5] ★ a suite of another tests folder starts with that folder\'s SuiteStart; a script in none with this one\'s', [
    $ran(SuiteRun::run(command: [PHP_BINARY, 'other/tests/setup/rs5-suite.php'], cwd: $root, timeout: 30)),
    $ran(SuiteRun::run(command: [PHP_BINARY, realpath($root) . '/other/tests/setup/rs5-suite.php'], cwd: sys_get_temp_dir(), timeout: 30)),
    $ran(SuiteRun::run(command: [PHP_BINARY, 'plain.php'], cwd: $root, timeout: 30)),
], [realpath($root) . '/other/tests/harness/SuiteStart.php', realpath($root) . '/other/tests/harness/SuiteStart.php', 'this SuiteStart']);

echo "\nrun suites: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

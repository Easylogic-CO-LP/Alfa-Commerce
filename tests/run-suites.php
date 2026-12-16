<?php

/**
 * TEST ONLY: run the suites one after another and say, for each, whether it passed, failed, could not run here or did
 * not finish, then one count line that keeps them apart.
 *
 * Each suite runs in a process of its own, at most SuiteRun::TIMEOUT seconds, and is read by the rules of
 * tests/harness/SuiteRun.php: passed, FAILED, SKIPPED (it cannot run here: its environment, said in its last line, or
 * in its first SKIP line when it passed nothing) or INCOMPLETE (it stopped before its count line, counted nothing at
 * all, or was stopped at its time). A change another person or the shop's own work made while a suite ran is printed as
 * its ENV lines and never counted against it. What the default seal refused in a suite's processes (a write to a table
 * of the shop's outside a run or the seam's copies, harness DefaultSeal) is printed as its SEAL lines; the refusal is
 * thrown in the suite, which fails or stops by it. Only a failed or incomplete suite makes the run fail.
 *
 * On a site, from its root, the installed copy's suites:
 *
 *   php administrator/components/com_alfa/tests/run-suites.php [list=<file>] [only=<folder/ or suite>] [out=<folder>]
 *
 * In the repository, on a Joomla docroot of the harness:
 *
 *   php tests/run-suites.php joomla=<docroot> [list=<file>] [only=<folder/ or suite>] [out=<folder>]
 *
 * list= names the suites, one per line relative to the tests folder ("#" starts a comment); without it, every
 * *-suite.php under the tests folder but the harness, in order. only= keeps the suites whose path starts with it.
 * out= is the folder each suite's whole output is written to (one file per suite); without it, a folder of its own in
 * the system's temporary folder, named at the end. Besides, SuiteRun writes the one ini file that switches mail off in
 * every PHP process of a suite, in a folder of its own in the system's temporary folder, removed at the end
 * (tests/harness/SuiteRun.php), and each suite's record of the default seal's refusals, a file of the system's
 * temporary folder removed once read. Nothing else is written.
 *
 * Exit code 0 when no suite failed or stopped before its end.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/harness/SuiteRun.php';

/** The SEAL lines printed for a suite; every one is in its output file. */
const SEALED = 20;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$tests = __DIR__;
$installed = basename(\dirname($tests)) === 'com_alfa' && basename(\dirname($tests, 2)) === 'components';

if ($installed) {
    $cwd = \dirname($tests, 4);
    $command = static fn (string $suite): array => [PHP_BINARY, 'administrator/components/com_alfa/tests/' . $suite];
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "In the repository, name the harness's Joomla docroot: php tests/run-suites.php joomla=<docroot>\n");
        exit(2);
    }

    $cwd = \dirname($tests);
    $command = static fn (string $suite): array => [PHP_BINARY, 'tests/' . $suite, 'joomla=' . $docroot];
}

if (($options['list'] ?? '') !== '') {
    if (!is_file($options['list'])) {
        fwrite(STDERR, "The list {$options['list']} is not there.\n");
        exit(2);
    }

    $suites = array_values(array_filter(array_map('trim', file($options['list']) ?: []), static fn (string $line): bool => $line !== '' && !str_starts_with($line, '#')));
} else {
    $suites = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tests, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr($file->getPathname(), \strlen($tests) + 1);

        if (str_ends_with($path, '-suite.php') && !str_starts_with($path, 'harness/')) {
            $suites[] = $path;
        }
    }

    sort($suites);
}

$suites = array_values(array_filter($suites, static fn (string $suite): bool => str_starts_with($suite, (string) ($options['only'] ?? ''))));
$out = ($options['out'] ?? '') !== '' ? rtrim($options['out'], '/') : sys_get_temp_dir() . '/alfa-suites-' . date('Ymd-His');

if (!is_dir($out) && !mkdir($out, 0700, true)) {
    fwrite(STDERR, "The output folder {$out} cannot be made.\n");
    exit(2);
}

$counts = [SuiteRun::PASSED => 0, SuiteRun::FAILED => 0, SuiteRun::SKIPPED => 0, SuiteRun::INCOMPLETE => 0];
$marks = [SuiteRun::PASSED => 'ok        ', SuiteRun::FAILED => 'FAILED    ', SuiteRun::SKIPPED => 'SKIPPED   ', SuiteRun::INCOMPLETE => 'INCOMPLETE'];
$withEnv = 0;
$withSeal = 0;

foreach ($suites as $suite) {
    if (!is_file($tests . '/' . $suite)) {
        $counts[SuiteRun::INCOMPLETE]++;
        echo $marks[SuiteRun::INCOMPLETE] . ' ' . $suite . ": not in the tests folder\n";

        continue;
    }

    $run = SuiteRun::run(command: $command($suite), cwd: $cwd);
    file_put_contents($out . '/' . str_replace('/', '_', substr($suite, 0, -4)) . '.txt', $run['output']);
    $verdict = SuiteRun::verdict(code: $run['code'], output: $run['output'], timedOut: $run['timedOut']);
    $counts[$verdict['state']]++;
    $said = $run['timedOut'] ? 'stopped after ' . SuiteRun::TIMEOUT . ' s' : 'exit ' . $run['code'] . ', ' . mb_substr($verdict['last'], 0, 160);
    echo $marks[$verdict['state']] . ' ' . $suite . ': ' . $said . "\n";

    foreach ($verdict['state'] === SuiteRun::FAILED ? \array_slice($verdict['fails'], 0, 5) : [] as $label) {
        echo '           FAIL ' . mb_substr($label, 0, 200) . "\n";
    }

    if ($verdict['env'] !== []) {
        $withEnv++;

        foreach ($verdict['env'] as $line) {
            echo '           ENV  ' . mb_substr($line, 0, 200) . "\n";
        }
    }

    // What the default seal refused in the suite's processes, each refusal also thrown in the suite: the first SEALED
    // here, every one in the suite's output file.
    if ($run['sealed'] !== []) {
        // A suite whose record only says where the seal began (DefaultSeal::LATE) had nothing refused.
        $withSeal += array_filter($run['sealed'], static fn (string $line): bool => !str_starts_with($line, DefaultSeal::LATE)) !== [] ? 1 : 0;
        $sealed = array_map(static fn (string $line): string => '           SEAL ' . $line, $run['sealed']);
        echo implode("\n", \array_slice($sealed, 0, SEALED)) . "\n";

        if (\count($sealed) > SEALED) {
            echo '           SEAL and ' . (\count($sealed) - SEALED) . " more in the suite's output file\n";
        }

        file_put_contents($out . '/' . str_replace('/', '_', substr($suite, 0, -4)) . '.txt', "\n" . implode("\n", $sealed) . "\n", FILE_APPEND);
    }
}

echo "\n" . \count($suites) . " suites: {$counts[SuiteRun::PASSED]} passed, {$counts[SuiteRun::FAILED]} failed, {$counts[SuiteRun::SKIPPED]} skipped (environment), {$counts[SuiteRun::INCOMPLETE]} incomplete"
    . ($withEnv > 0 ? "; {$withEnv} with changes of other writers meanwhile (ENV, not counted)" : '')
    . ($withSeal > 0 ? "; {$withSeal} with statements the default seal refused (SEAL)" : '') . "\n";
echo "Each suite's output: {$out}\n";

exit($counts[SuiteRun::FAILED] + $counts[SuiteRun::INCOMPLETE] === 0 ? 0 : 1);

<?php

/**
 * THE SUITES THAT MEASURE IN HEADLESS CHROME ARE SKIPPED WHERE THERE IS NONE, NEVER PASSED.
 * Found on the demo server, which has no Chrome: listing/storefront-look and listing/storefront-access said each check
 * they could not measure on a SKIP line and exited 0, so the runner counted them as passed; admin/fold-steps looked for
 * Chrome by itself, in other places than the suites' helper, and exited 0 too.
 *   [CA1] ★ one helper runs Chrome for the suites (tests/harness/HeadlessChrome.php): no suite outside it names
 *         Chrome's flags or the places it installs, and each suite that measures in it ends through its exitCode()
 *   [CA2] ★ its ending: a check that failed fails the suite, with Chrome or without; without Chrome and no failure,
 *         the last line says "skipped: environment" and the checks not measured, exit 2; with Chrome, 0
 *   [CA3] ★ run by tests/run-suites.php where there is no Chrome (CHROME_BIN=none): each of them SKIPPED, exit 2, its
 *         last line saying what it did not measure, and the run fails nothing
 * Writes only in a folder of its own in the system's temporary folder, removed at the end.
 *   php tests/setup/chrome-absent-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/chrome-absent-suite.php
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
    $options[ltrim($name, '-')] = $value;
}

$tests = \dirname(__DIR__);
$installed = basename(\dirname($tests)) === 'com_alfa' && basename(\dirname($tests, 2)) === 'components';
$docroot = $installed ? \dirname($tests, 4) : rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

require_once $tests . '/harness/SuiteRun.php';
require_once $tests . '/harness/HeadlessChrome.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The suites that measure in headless Chrome, where there is none\n" . str_repeat('=', 70) . "\n";

// Every suite but the harness, by its path under the tests folder.
$suites = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tests, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = substr($file->getPathname(), \strlen($tests) + 1);

    if (str_ends_with($path, '.php') && !str_starts_with($path, 'harness/')) {
        $suites[$path] = (string) file_get_contents($file->getPathname());
    }
}

ksort($suites);
$measuring = array_keys(array_filter($suites, static fn (string $code): bool => str_contains($code, 'HeadlessChrome::')));
$measuring = array_values(array_filter($measuring, static fn (string $path): bool => $path !== 'setup/chrome-absent-suite.php'));

// CA1
echo "CA1 one helper runs Chrome\n";
$check('[CA1] ★ the suites that measure in Chrome, each ending through the helper', array_combine($measuring, array_map(
    static fn (string $path): bool => str_contains($suites[$path], 'exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));'),
    $measuring,
)), ['admin/fold-steps-suite.php' => true, 'listing/storefront-access-suite.php' => true, 'listing/storefront-look-suite.php' => true]);
$check('[CA1] ★ no suite outside the helper names Chrome\'s flags or the places it installs', array_keys(array_filter(
    $suites,
    static fn (string $code, string $path): bool => $path !== 'setup/chrome-absent-suite.php' && preg_match('~--headless|--dump-dom|Google Chrome\.app|Chromium\.app|command -v (?:google-chrome|chromium)~', $code) === 1,
    ARRAY_FILTER_USE_BOTH,
)), []);

// CA2
echo "CA2 how such a suite ends\n";
$ending = static function (int $fail, array $unmeasured): array {
    ob_start();
    $code = HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured);

    return [$code, (string) ob_get_clean()];
};
$check('[CA2] ★ a failure fails it with Chrome or without; without Chrome and no failure, skipped for its environment on its last line; with Chrome, passed', [
    'failed, Chrome here' => $ending(2, []),
    'failed, no Chrome' => $ending(1, ['[X1]']),
    'no Chrome' => $ending(0, ['[X1]', '[X2] in the browser']),
    'Chrome here' => $ending(0, []),
], [
    'failed, Chrome here' => [1, ''],
    'failed, no Chrome' => [1, ''],
    'no Chrome' => [2, "skipped: environment, no headless Chrome here (CHROME_BIN names one): not measured [X1], [X2] in the browser\n"],
    'Chrome here' => [0, ''],
]);
$check('[CA2] CHROME_BIN=none says there is none', (static function (): string {
    $named = getenv('CHROME_BIN');
    putenv('CHROME_BIN=none');
    $binary = HeadlessChrome::binary();
    putenv($named === false ? 'CHROME_BIN' : 'CHROME_BIN=' . $named);

    return $binary;
})(), '');

// CA3
echo "CA3 the runner, where there is no Chrome\n";
$root = sys_get_temp_dir() . '/alfa-chrome-absent-' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
register_shutdown_function(static function () use ($root): void {
    exec('rm -rf ' . escapeshellarg($root));
});
file_put_contents($root . '/list.txt', implode("\n", $measuring) . "\n");
$named = getenv('CHROME_BIN');
putenv('CHROME_BIN=none');
$run = SuiteRun::run(
    command: $installed
        ? [PHP_BINARY, 'administrator/components/com_alfa/tests/run-suites.php', 'list=' . $root . '/list.txt', 'out=' . $root . '/out']
        : [PHP_BINARY, 'tests/run-suites.php', 'joomla=' . $docroot, 'list=' . $root . '/list.txt', 'out=' . $root . '/out'],
    cwd: $installed ? $docroot : \dirname($tests),
);
putenv($named === false ? 'CHROME_BIN' : 'CHROME_BIN=' . $named);
$lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', $run['output']) ?: [], static fn (string $line): bool => $line !== '' && !str_starts_with($line, 'Each suite')));
// The checks each suite names where it finds no Chrome, in its own order: an arm added to one is in its line too.
$unmeasuredIn = static fn (string $code): array => preg_match_all("~(?:\\\$noBrowser\\('|\\\$unmeasured\\[\\] = ')(\\[[^']+)'~", $code, $named) ? $named[1] : [];
$check('[CA3] each suite names the checks it measures in Chrome', array_map(static fn (string $path): array => $unmeasuredIn($suites[$path]), array_combine($measuring, $measuring)), [
    'admin/fold-steps-suite.php' => ['[FS2]', '[FS4] in the browser'],
    'listing/storefront-access-suite.php' => ['[SA2]', '[SA3]', '[SA4]', '[SA5]', '[SA6]'],
    'listing/storefront-look-suite.php' => ['[SL1]', '[SL1] device', '[SL2]', '[SL3]'],
]);
$check('[CA3] ★ each SKIPPED, exit 2, its last line saying what it did not measure; the run fails nothing', [$run['code'], $lines], [0, [
    ...array_map(
        static fn (string $path): string => 'SKIPPED    ' . $path . ': exit 2, ' . mb_substr('skipped: environment, no headless Chrome here (CHROME_BIN names one): not measured ' . implode(', ', $unmeasuredIn($suites[$path])), 0, 160),
        $measuring,
    ),
    \count($measuring) . ' suites: 0 passed, 0 failed, ' . \count($measuring) . ' skipped (environment), 0 incomplete',
]]);

echo "\nChrome absent: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

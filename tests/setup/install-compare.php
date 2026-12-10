<?php

/**
 * A CLEAN INSTALL AND AN UPDATE END IN THE SAME STATE: ONE COMMAND COMPARES TWO SITES ON ONE SERVER.
 * One site has Alfa Commerce installed clean, the other updated to the same release; both run the same Joomla. Each is
 * read in a process of its own through its own configuration.php, and the two are judged side by side
 * (tests/harness/InstallCompare.php): the app's files by content, the package's extension rows and versions and
 * com_alfa's schema version, the structure of every table the package installs, the default settings and the seeded
 * rows, and the results of a named set of suites that make their own data (InstallCompare::SUITES), run on both; a
 * suite that runs only on a site the relay laid fresh for the run and refuses on the other is not compared, named with
 * the reason. A difference that is the site's own (a setting it changed, a file it put in an app folder) is named and kept, never
 * counted as a failure; what is not compared by design is listed with every run.
 *   php install-compare.php clean=<site root> updated=<site root> [before=<file>] [suites=default|none|<list file>] [php=<binary>]
 *   php install-compare.php save=<site root> to=<file>      (the updated site before its update, for before=)
 * Run it as a user that can read both sites (the suites run as that user, from each site's root). A list file names
 * one suite a line, relative to administrator/components/com_alfa/tests. The output holds no schema name, user,
 * password or host: a site's process cleans its suites' lines before they leave it, and a database error is named by
 * its class and code only. Exit code 0 when nothing failed, 1 when something did, 2 when a site could not be read.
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

\define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);

require_once __DIR__ . '/../harness/InstallCompare.php';

$siteRoot = static fn (string $path): string => rtrim((string) (realpath($path) ?: $path), '/');
$usage = "usage: php install-compare.php clean=<site root> updated=<site root> [before=<file>] [suites=default|none|<list file>] [php=<binary>]\n"
    . "       php install-compare.php save=<site root> to=<file>\n";

// One site, in a process of its own: read it and write the snapshot. Nothing is printed, a database's words included.
if (isset($options['snapshot'])) {
    ini_set('display_errors', '0');
    $root = $siteRoot($options['snapshot']);
    $out = (string) ($options['out'] ?? '');

    try {
        \define('JPATH_BASE', $root . '/administrator');
        require $root . '/administrator/includes/defines.php';
        require JPATH_LIBRARIES . '/bootstrap.php';
        \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $root . '/administrator/components/com_alfa/src');
        $suites = array_values(array_filter(explode(',', (string) ($options['suites'] ?? ''))));
        $snapshot = InstallCompare::snapshot(root: $root, suites: $suites, php: (string) ($options['php'] ?? PHP_BINARY));
    } catch (\Throwable $e) {
        $snapshot = ['error' => 'the site could not be read (' . (new \ReflectionClass($e))->getShortName() . ' ' . $e->getCode() . ')'];
    }

    file_put_contents($out, json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    exit(0);
}

/**
 * Read one site in a process of its own.
 *
 * @param string $root The site's root.
 * @param string[] $suites The suites to run there.
 * @param string $php The PHP binary.
 *
 * @return array<string, mixed>
 */
$read = static function (string $root, array $suites, string $php): array {
    if (!is_file($root . '/configuration.php') || !is_file($root . '/administrator/components/com_alfa/alfa.xml')) {
        return ['error' => 'no Joomla site with Alfa Commerce installed at the root given'];
    }

    $out = (string) tempnam(sys_get_temp_dir(), 'alfa-snapshot-');
    $process = proc_open(
        [PHP_BINARY, __FILE__, 'snapshot=' . $root, 'out=' . $out, 'suites=' . implode(',', $suites), 'php=' . $php],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes,
        $root,
    );
    $code = \is_resource($process) ? proc_close($process) : -1;
    $snapshot = json_decode((string) @file_get_contents($out), true);
    @unlink($out);

    return \is_array($snapshot) ? $snapshot : ['error' => 'its process ended without a result (exit ' . $code . '); its own output is not shown, as it can hold the database\'s words'];
};

if (isset($options['save'])) {
    $to = (string) ($options['to'] ?? '');

    if ($to === '') {
        fwrite(STDERR, $usage);
        exit(2);
    }

    $snapshot = $read($siteRoot($options['save']), [], PHP_BINARY);

    if (isset($snapshot['error'])) {
        echo 'The site could not be read: ' . $snapshot['error'] . "\n";
        exit(2);
    }

    file_put_contents($to, json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    echo 'Saved: ' . \count((array) $snapshot['files']['app']) . ' app files and ' . \count((array) $snapshot['files']['overrides']) . " overrides, for before=.\n";
    exit(0);
}

if (($options['clean'] ?? '') === '' || ($options['updated'] ?? '') === '') {
    fwrite(STDERR, $usage);
    exit(2);
}

$chosen = (string) ($options['suites'] ?? 'default');
$suites = match (true) {
    $chosen === 'default' => InstallCompare::SUITES,
    $chosen === 'none' => [],
    is_file($chosen) => array_values(array_filter(array_map('trim', (array) file($chosen)), static fn (string $line): bool => $line !== '' && $line[0] !== '#')),
    default => null,
};

if ($suites === null) {
    fwrite(STDERR, "No list of suites at {$chosen}.\n" . $usage);
    exit(2);
}

$before = null;

if (($options['before'] ?? '') !== '') {
    $before = json_decode((string) @file_get_contents($options['before']), true);

    if (!\is_array($before) || !isset($before['files'])) {
        fwrite(STDERR, "No snapshot at {$options['before']}: make one with save=<site root> to=<file> before the update.\n");
        exit(2);
    }
}

$php = (string) ($options['php'] ?? PHP_BINARY);
echo 'Reading the clean site' . ($suites === [] ? '' : ' and running ' . \count($suites) . ' suites there') . "...\n";
$clean = $read($siteRoot($options['clean']), $suites, $php);
echo "Reading the updated site...\n";
$updated = $read($siteRoot($options['updated']), $suites, $php);

if (!isset($clean['files']) || !isset($updated['files'])) {
    foreach (['clean' => $clean, 'updated' => $updated] as $site => $snapshot) {
        if (!isset($snapshot['files'])) {
            echo "The {$site} site could not be read: {$snapshot['error']}\n";
        }
    }

    exit(2);
}

echo "\nClean install against update: Alfa Commerce " . ($clean['package']['version'] ?? '?') . ' clean, ' . ($updated['package']['version'] ?? '?') . ' updated'
    . ($before === null ? '' : ', with the updated site as it was before its update') . "\n\n";
$findings = InstallCompare::judge(clean: $clean, updated: $updated, before: $before);
echo InstallCompare::report(findings: $findings);
exit(\in_array('fail', array_column($findings, 'kind'), true) ? 1 : 0);

<?php

/**
 * Obsolete files suite: every file the last release installed is installed by this release too, or listed for the
 * update to remove.
 *
 * Joomla copies a release's folders over the old ones and never deletes a file a newer release dropped. script.php
 * removes the files OBSOLETE_FILES and OBSOLETE_LANGUAGE_FILES name, while their content is one a release installed;
 * a file the new release drops and neither list names stays on every updated site, its code still loadable and its
 * layout still an override's target. The base is the last release's source, origin/main by default, read from git;
 * the head is this checkout. Both are mapped to the paths they install by the head's
 * PackageHelper::enumerateFromPackage(), the mapping the integrity check uses: the component's administrator, site and
 * API folders, its media, and the plugins and modules its manifest bundles.
 *
 *   OF0  the judge itself: a file the base installs and the head does not is reported unless a list names it
 *   OF1  both trees were read, each with files of the component, its media, its plugins and its modules
 *   OF2  every file the base installs is installed by the head, or listed in OBSOLETE_FILES or OBSOLETE_LANGUAGE_FILES
 *   OF3  a listed file the base installs lists the base's copy (PackageHelper::contentHash()), so the update removes it
 *   OF4  no listed file is one the head installs
 *
 * Reads files and git only: no Joomla, no database; the base is unpacked in the system temp folder and removed.
 *
 *   php scripts/obsolete-files/obsolete-files-suite.php [--base=<git ref, origin/main when not given>]
 *
 * Exit code 0 when every arm passes.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\define('_JEXEC', 1);

$root = \dirname(__DIR__, 2);
$base = 'origin/main';

foreach (\array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--base=')) {
        $base = substr($argument, \strlen('--base='));
    }
}

require $root . '/administrator/src/Helper/PackageHelper.php';

use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;

$pass = 0;
$fail = 0;

/**
 * @param string $what What is asserted, in words.
 * @param mixed $got What the code did.
 * @param mixed $want What it had to do.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

/**
 * A constant of script.php's installer class, read from its source: the array literal after the name, evaluated alone.
 *
 * @return array<string, mixed>
 */
$constant = static function (string $source, string $name): array {
    if (preg_match('/public const ' . preg_quote($name, '/') . ' = (\[.*?\n    \]|\[\]);/s', $source, $match) !== 1) {
        throw new RuntimeException('script.php has no constant ' . $name);
    }

    return (array) eval('return ' . $match[1] . ';');
};

/**
 * The files the base installs that the head does not install and no list names.
 *
 * @param array<string, string|false> $baseFiles Installed path => content hash, of the base.
 * @param array<string, string|false> $headFiles Installed path => content hash, of the head.
 * @param array<string, true> $listed The paths the lists name.
 *
 * @return string[]
 */
$dropped = static fn (array $baseFiles, array $headFiles, array $listed): array => array_keys(array_diff_key($baseFiles, $headFiles, $listed));

/**
 * The files a package tree installs, by installed path, with each one's content hash.
 *
 * @return array<string, string|false>
 */
$installed = static function (string $tree): array {
    $files = [];

    foreach (PackageHelper::enumerateFromPackage(packageRoot: $tree) as $path => $entry) {
        $files[$path] = PackageHelper::contentHash(path: $entry['abs']);
    }

    ksort($files);

    return $files;
};

echo "Obsolete files: the base {$base} against this checkout\n";

$work = sys_get_temp_dir() . '/alfa-obsolete-' . bin2hex(random_bytes(4));
mkdir($work, 0700, true);

try {
    exec('git -C ' . escapeshellarg($root) . ' archive --format=tar ' . escapeshellarg($base) . ' | tar -x -C ' . escapeshellarg($work) . ' 2>&1', $output, $code);

    if ($code !== 0 || !is_file($work . '/alfa.xml')) {
        throw new RuntimeException('The base ' . $base . ' could not be read from git: ' . implode(' ', $output));
    }

    $baseFiles = $installed($work);
} finally {
    exec('rm -rf ' . escapeshellarg($work));
}

$headFiles = $installed($root);
$script = (string) file_get_contents($root . '/script.php');
$obsolete = [];

foreach ($constant($script, 'OBSOLETE_FILES') as $release) {
    foreach ((array) $release as $path => $hashes) {
        $obsolete[(string) $path] = array_values((array) $hashes);
    }
}

$languageFiles = $constant($script, 'OBSOLETE_LANGUAGE_FILES');
$listed = array_fill_keys(array_merge(array_keys($obsolete), array_map('strval', array_keys($languageFiles))), true);

// OF0: the judge, on files of its own.
$check(
    'OF0 the judge reports a file the base installs and the head does not, unless a list names it',
    [
        $dropped(['a/kept.php' => 'h1', 'a/gone.php' => 'h2'], ['a/kept.php' => 'h1'], []),
        $dropped(['a/kept.php' => 'h1', 'a/gone.php' => 'h2'], ['a/kept.php' => 'h1'], ['a/gone.php' => true]),
    ],
    [['a/gone.php'], []],
);

// OF1: both trees were read whole.
$areas = static fn (array $files): array => [
    \count($files) >= 1000,
    preg_grep('#^administrator/components/com_alfa/src/#', array_keys($files)) !== [],
    preg_grep('#^components/com_alfa/#', array_keys($files)) !== [],
    preg_grep('#^media/com_alfa/#', array_keys($files)) !== [],
    preg_grep('#^plugins/[^/]+/[^/]+/#', array_keys($files)) !== [],
    preg_grep('#^modules/mod_[^/]+/#', array_keys($files)) !== [],
];
$check('OF1 the base and the head were read: the component, its media, its plugins and its modules',
    [$areas($baseFiles), $areas($headFiles)], [array_fill(0, 6, true), array_fill(0, 6, true)]);

// OF2: nothing the base installs is left behind unlisted.
$check('OF2 every file the base installs is installed by the head or listed for the update to remove',
    $dropped($baseFiles, $headFiles, $listed), []);

// OF3: the update removes what the base installed.
$unremovable = [];

foreach ($obsolete as $path => $hashes) {
    if (isset($baseFiles[$path]) && !\in_array($baseFiles[$path], $hashes, true)) {
        $unremovable[] = $path . ' (the base\'s copy is ' . $baseFiles[$path] . ')';
    }
}

$check('OF3 every listed file the base installs lists the base\'s copy among its hashes', $unremovable, []);

// OF4: a listed file is one the head no longer installs.
$check('OF4 no listed file is one the head installs', array_keys(array_intersect_key($listed, $headFiles)), []);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

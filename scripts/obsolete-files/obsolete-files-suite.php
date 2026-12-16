<?php

/**
 * Obsolete files suite: every file the last release installed is installed by this release too, listed for the
 * update to remove, or a file of a module that left the package.
 *
 * Joomla copies a release's folders over the old ones and never deletes a file a newer release dropped. script.php
 * removes the files OBSOLETE_FILES and OBSOLETE_LANGUAGE_FILES name, while their content is one a release installed;
 * a file the new release drops and neither list names stays on every updated site, its code still loadable and its
 * layout still an override's target. The base is the last release's source, origin/main by default, read from git;
 * the head is this checkout. Both are mapped to the paths they install by the head's
 * PackageHelper::enumerateFromPackage(), the mapping the integrity check uses: the component's administrator, site and
 * API folders, its media, and the plugins and modules its manifest bundles.
 *
 * A module the base's manifest bundles and the head's does not has left the package. The update installs and updates the
 * modules the package carries and touches no other: a site that has such a module keeps it as it is, its files are
 * its own, never obsolete, and no list may name them. A plugin the base's manifest bundles and the head's does not is
 * one the update uninstalls when script.php's REMOVED_PLUGINS names it, and Joomla's uninstall removes its files with
 * it; one REMOVED_PLUGINS does not name leaves its files behind, and they are reported like any other.
 *
 * Several bases may be given, each checked on its own: the last release, and the builds of the release in progress
 * that test sites installed, so the update also removes what an earlier build left on them.
 *
 *   OF0  the judge itself: a file the base installs and the head does not is reported unless a list names it or it is
 *        a file of a module that left the package
 *   OF1  both trees were read, each with files of the component, its media, its plugins and its modules
 *   OF2  every file the base installs is installed by the head, listed in OBSOLETE_FILES or OBSOLETE_LANGUAGE_FILES, a
 *        file of a module that left the package, or a file of a plugin the update uninstalls
 *   OF3  a listed file the base installs lists the base's copy (PackageHelper::contentHash()), so the update removes it
 *   OF4  no listed file is one the head installs
 *   OF5  no list (OBSOLETE_FILES, OBSOLETE_FOLDERS, OBSOLETE_LANGUAGE_FILES) names a file or a folder of a module that
 *        left the package, so the update deletes none of it
 *   OF6  no listed folder (OBSOLETE_FOLDERS) holds a file the head installs: one is listed only when it held
 *        nothing but obsolete files
 *
 * Reads files and git only: no Joomla, no database; each base is unpacked in the system temp folder and removed.
 *
 *   php scripts/obsolete-files/obsolete-files-suite.php [--base=<git ref, origin/main when not given>] [--base=<git ref> ...]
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
$bases = [];

foreach (\array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--base=')) {
        $bases[] = substr($argument, \strlen('--base='));
    }
}

$bases = $bases === [] ? ['origin/main'] : array_values(array_unique($bases));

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
    if (preg_match('/(?:public|private) const ' . preg_quote($name, '/') . ' = (\[.*?\n    \]|\[\]);/s', $source, $match) !== 1) {
        throw new RuntimeException('script.php has no constant ' . $name);
    }

    return (array) eval('return ' . $match[1] . ';');
};

/**
 * The files the base installs that the head does not install, no list names, no module that left the package owns and
 * no plugin the update uninstalls owns.
 *
 * @param array<string, string|false> $baseFiles Installed path => content hash, of the base.
 * @param array<string, string|false> $headFiles Installed path => content hash, of the head.
 * @param array<string, true> $listed The paths the lists name.
 * @param array<string, true> $left The paths of the files of the modules that left the package and of the plugins the
 *                                  update uninstalls.
 *
 * @return string[]
 */
$dropped = static fn (array $baseFiles, array $headFiles, array $listed, array $left = []): array => array_keys(array_diff_key($baseFiles, $headFiles, $listed, $left));

/**
 * The modules a package tree's manifest bundles, by element.
 *
 * @return string[]
 */
$bundledModules = static function (string $tree): array {
    $manifest = simplexml_load_file($tree . '/alfa.xml');

    if ($manifest === false) {
        throw new RuntimeException('The manifest of ' . $tree . ' could not be read.');
    }

    $modules = [];

    foreach ($manifest->modules->module ?? [] as $module) {
        $modules[] = (string) $module['module'];
    }

    return $modules;
};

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

/**
 * The plugins a package tree's manifest bundles, as group/element.
 *
 * @return string[]
 */
$bundledPlugins = static function (string $tree): array {
    $manifest = simplexml_load_file($tree . '/alfa.xml');

    if ($manifest === false) {
        throw new RuntimeException('The manifest of ' . $tree . ' could not be read.');
    }

    $plugins = [];

    foreach ($manifest->plugins->plugin ?? [] as $plugin) {
        $plugins[] = (string) $plugin['group'] . '/' . (string) $plugin['plugin'];
    }

    return $plugins;
};

/**
 * The files a package tree installs for one of its modules or plugins, by installed path: its code, its media and its
 * language files.
 *
 * @param string $folder The extension's folder in the package: modules/<module> or plugins/<group>/<element>.
 *
 * @return array<string, true>
 */
$extensionFiles = static function (string $tree, string $folder): array {
    $files = [];

    foreach (PackageHelper::enumerateFromPackage(packageRoot: $tree) as $path => $entry) {
        if (str_starts_with($entry['repo'], $folder . '/')) {
            $files[$path] = true;
        }
    }

    return $files;
};

$script = (string) file_get_contents($root . '/script.php');
$removedPlugins = [];

foreach ($constant($script, 'REMOVED_PLUGINS') as $group => $elements) {
    foreach ((array) $elements as $element) {
        $removedPlugins[] = $group . '/' . $element;
    }
}

/**
 * A base read from git: the files it installs, the files of each module that left the package since, and the files of
 * the plugins the update uninstalls.
 *
 * @return array{files: array<string, string|false>, leftByModule: array<string, array<string, true>>, uninstalled: array<string, true>}
 */
$readBase = static function (string $base) use ($root, $installed, $bundledModules, $bundledPlugins, $extensionFiles, $removedPlugins): array {
    $work = sys_get_temp_dir() . '/alfa-obsolete-' . bin2hex(random_bytes(4));
    mkdir($work, 0700, true);

    try {
        exec('git -C ' . escapeshellarg($root) . ' archive --format=tar ' . escapeshellarg($base) . ' | tar -x -C ' . escapeshellarg($work) . ' 2>&1', $output, $code);

        if ($code !== 0 || !is_file($work . '/alfa.xml')) {
            throw new RuntimeException('The base ' . $base . ' could not be read from git: ' . implode(' ', $output));
        }

        $read = ['files' => $installed($work), 'leftByModule' => [], 'uninstalled' => []];

        foreach (array_diff($bundledModules($work), $bundledModules($root)) as $module) {
            $read['leftByModule'][$module] = $extensionFiles($work, 'modules/' . $module);
        }

        foreach (array_intersect(array_diff($bundledPlugins($work), $bundledPlugins($root)), $removedPlugins) as $plugin) {
            $read['uninstalled'] += $extensionFiles($work, 'plugins/' . $plugin);
        }

        return $read;
    } finally {
        exec('rm -rf ' . escapeshellarg($work));
    }
};

echo 'Obsolete files: the base' . (\count($bases) > 1 ? 's ' : ' ') . implode(', ', $bases) . " against this checkout\n";

$headFiles = $installed($root);
$obsolete = [];

foreach ($constant($script, 'OBSOLETE_FILES') as $release) {
    foreach ((array) $release as $path => $hashes) {
        $obsolete[(string) $path] = array_values((array) $hashes);
    }
}

$languageFiles = $constant($script, 'OBSOLETE_LANGUAGE_FILES');
$languagePaths = [];

foreach ($languageFiles as $release) {
    foreach (array_keys((array) $release) as $path) {
        $languagePaths[] = (string) $path;
    }
}

$listed = array_fill_keys(array_merge(array_keys($obsolete), $languagePaths), true);
$folders = [];

foreach ($constant($script, 'OBSOLETE_FOLDERS') as $release) {
    foreach ((array) $release as $folder) {
        $folders[] = (string) $folder;
    }
}

// OF0: the judge, on files of its own.
$check(
    'OF0 the judge reports a file the base installs and the head does not, unless a list names it or a module that left or a plugin the update uninstalls owns it',
    [
        $dropped(['a/kept.php' => 'h1', 'a/gone.php' => 'h2'], ['a/kept.php' => 'h1'], []),
        $dropped(['a/kept.php' => 'h1', 'a/gone.php' => 'h2'], ['a/kept.php' => 'h1'], ['a/gone.php' => true]),
        $dropped(['a/kept.php' => 'h1', 'a/gone.php' => 'h2'], ['a/kept.php' => 'h1'], [], ['a/gone.php' => true]),
    ],
    [['a/gone.php'], [], []],
);

// OF4: a listed file is one the head no longer installs.
$check('OF4 no listed file is one the head installs', array_keys(array_intersect_key($listed, $headFiles)), []);

// OF6: a listed folder held only obsolete files, so the head installs nothing inside it.
$check('OF6 no listed folder holds a file the head installs', array_values(array_filter(
    $folders,
    static fn (string $folder): bool => array_filter(array_keys($headFiles), static fn ($path): bool => str_starts_with((string) $path, $folder . '/')) !== [],
)), []);

$areas = static fn (array $files): array => [
    \count($files) >= 1000,
    preg_grep('#^administrator/components/com_alfa/src/#', array_keys($files)) !== [],
    preg_grep('#^components/com_alfa/#', array_keys($files)) !== [],
    preg_grep('#^media/com_alfa/#', array_keys($files)) !== [],
    preg_grep('#^plugins/[^/]+/[^/]+/#', array_keys($files)) !== [],
    preg_grep('#^modules/mod_[^/]+/#', array_keys($files)) !== [],
];

foreach ($bases as $base) {
    $read = $readBase($base);
    $baseFiles = $read['files'];
    $leftByModule = $read['leftByModule'];
    $left = $read['uninstalled'];

    foreach ($leftByModule as $files) {
        $left += $files;
    }

    $on = \count($bases) > 1 ? ' [' . $base . ']' : '';

    // OF1: both trees were read whole.
    $check('OF1' . $on . ' the base and the head were read: the component, its media, its plugins and its modules',
        [$areas($baseFiles), $areas($headFiles)], [array_fill(0, 6, true), array_fill(0, 6, true)]);

    // OF2: nothing the base installs is left behind unlisted.
    $check('OF2' . $on . ' every file the base installs is installed by the head, listed for the update to remove, a module\'s that left or an uninstalled plugin\'s',
        $dropped($baseFiles, $headFiles, $listed, $left), []);

    // OF3: the update removes what the base installed.
    $unremovable = [];

    foreach ($obsolete as $path => $hashes) {
        if (isset($baseFiles[$path]) && !\in_array($baseFiles[$path], $hashes, true)) {
            $unremovable[] = $path . ' (the base\'s copy is ' . $baseFiles[$path] . ')';
        }
    }

    $check('OF3' . $on . ' every listed file the base installs lists the base\'s copy among its hashes', $unremovable, []);

    // OF5: nothing of a module that left the package is listed, so the update deletes none of it.
    $owned = static fn (string $path, string $module): bool => isset($leftByModule[$module][$path])
        || str_starts_with($path . '/', 'modules/' . $module . '/')
        || str_starts_with($path . '/', 'media/' . $module . '/')
        || preg_match('#^(?:administrator/)?language/[^/]+/(?:[^/.]+\\.)?' . preg_quote($module, '#') . '(?:\\.sys)?\\.ini$#', $path) === 1;
    $named = [];

    foreach (array_keys($leftByModule) as $module) {
        foreach ([...array_keys($listed), ...$folders] as $path) {
            if ($owned($path, $module)) {
                $named[] = $path;
            }
        }
    }

    $check('OF5' . $on . ' no list names a file or a folder of a module that left the package (' . implode(', ', array_keys($leftByModule)) . ')', $named, []);
}

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

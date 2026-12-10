<?php

/**
 * AN UPDATE OVER AN OLDER TREE LEAVES NO FILE THE PACKAGE NO LONGER SHIPS.
 * Joomla copies a package's folders over the installed ones and never deletes a file the new package dropped; the
 * installer removes the files script.php lists (OBSOLETE_FILES), each only while its content is a copy a release
 * installed (com_alfaInstallerScript::removeObsoleteFiles(), run by postflight on every update). The removal is run
 * here as the installer runs it, its own code:
 *   [OR1] ★ the removal itself, on a site root of its own: a listed file whose copy is listed goes, one changed since
 *         stays, a path the package ships stays, and a listed folder the removal emptied goes.
 *   [OR2] ★ (from the repository) for each older tree, read from git: a site that holds the files that tree installs
 *         and this package does not, once the update's removal has run, holds only the files of a module that left
 *         the package (the site's own from then on) and of a plugin the update uninstalls (Joomla's uninstall takes
 *         them). The trees are the last release (origin/main) unless given: base=<git ref>, once per tree, for the
 *         builds a test site installed.
 *   [OR3] ★ (installed) on this site: no listed file is left as a copy a release installed, so the update that put
 *         this package here removed every one, and no listed folder is left empty. A listed file whose content changed
 *         since is kept by design and named on its own line.
 * Needs Joomla's classes only (the installer's parent class): no database, no application. The older trees are
 * unpacked in the system temp folder, one at a time, and removed.
 *   php tests/setup/obsolete-files-removal-suite.php joomla=<docroot> [base=<git ref> ...]     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/obsolete-files-removal-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];
$bases = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $name = ltrim($name, '-');

    if ($name === 'base') {
        $bases[] = $value;

        continue;
    }

    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$bases = $bases === [] ? ['origin/main'] : array_values(array_unique($bases));

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($component . '/script.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no installer script beside the tests: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
// The component's classes from this copy's sources, as Joomla maps its namespace once it is installed.
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);

require_once $component . '/script.php';

use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

$script = new ReflectionClass('com_alfaInstallerScript');
$installer = $script->newInstanceWithoutConstructor();
$removal = $script->getMethod('removeObsoleteFiles');

/**
 * The installer's removal, its own code, on a site root.
 *
 * @param array<string, mixed> $arguments The method's arguments by name: root and shipped, and files and folders when
 *                                        not the installer's own lists.
 *
 * @return array<string, string[]>
 */
$remove = static fn (array $arguments): array => $removal->invokeArgs($installer, $arguments);

/** Every file under a folder, as paths relative to it, sorted. */
$filesUnder = static function (string $root): array {
    $files = [];

    if (!is_dir($root)) {
        return $files;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()) {
            $files[] = substr($file->getPathname(), \strlen($root) + 1);
        }
    }

    sort($files);

    return $files;
};

require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

/** A folder of the run's own in the system temp folder. */
$scratch = static function (string $name): string {
    $folder = sys_get_temp_dir() . '/alfa-' . $name . '-' . bin2hex(random_bytes(4));
    mkdir($folder, 0700, true);

    return $folder;
};

$write = static function (string $root, string $relative, string $content): void {
    @mkdir(\dirname($root . '/' . $relative), 0700, true);
    file_put_contents($root . '/' . $relative, $content);
};

echo "OR1 the installer's removal\n";
$site = $scratch('removal-judge');

try {
    $write($site, 'media/com_x/js/old.js', "one copy\n");
    $write($site, 'media/com_x/js/changed.js', "a copy changed since\n");
    $write($site, 'media/com_x/js/shipped.js', "shipped again\n");
    $write($site, 'media/com_x/old/only.js', "the folder's only file\n");
    $write($site, 'media/com_x/js/kept.js', "never listed\n");
    $hash = static fn (string $relative): string => (string) PackageHelper::contentHash(path: $site . '/' . $relative);
    $result = $remove([
        'root' => $site,
        'shipped' => ['media/com_x/js/shipped.js'],
        'files' => ['9.9.9' => [
            'media/com_x/js/old.js' => [$hash('media/com_x/js/old.js')],
            'media/com_x/js/changed.js' => [hash('sha256', 'the copy a release installed')],
            'media/com_x/js/shipped.js' => [$hash('media/com_x/js/shipped.js')],
            'media/com_x/old/only.js' => [$hash('media/com_x/old/only.js')],
        ]],
        'folders' => ['9.9.9' => ['media/com_x/old']],
    ]);
    $check('[OR1] ★ a listed copy goes, a changed one stays, a shipped path stays, the folder it emptied goes', [
        $result['removed'], $result['kept'], $result['shipped'], $result['folders'], $filesUnder($site),
    ], [
        ['media/com_x/js/old.js', 'media/com_x/old/only.js'],
        ['media/com_x/js/changed.js'],
        ['media/com_x/js/shipped.js'],
        ['media/com_x/old'],
        ['media/com_x/js/changed.js', 'media/com_x/js/kept.js', 'media/com_x/js/shipped.js'],
    ]);
} finally {
    ProcessEnd::removeTree($site);
}

$listedFiles = [];

foreach ($script->getConstant('OBSOLETE_FILES') as $release) {
    foreach ((array) $release as $path => $hashes) {
        $listedFiles[(string) $path] = array_values((array) $hashes);
    }
}

$listedFolders = [];

foreach ($script->getConstant('OBSOLETE_FOLDERS') as $release) {
    foreach ((array) $release as $folder) {
        $listedFolders[] = (string) $folder;
    }
}

if (!$installed) {
    echo "OR2 an update over an older tree, from the repository\n";
    $repository = $component;
    $shipped = array_keys(PackageHelper::enumerateFromPackage(packageRoot: $repository));

    /** The modules and the plugins (group/element) a package tree's manifest bundles. */
    $bundled = static function (string $tree): array {
        $manifest = simplexml_load_file($tree . '/alfa.xml');

        if ($manifest === false) {
            throw new RuntimeException('The manifest of ' . $tree . ' could not be read.');
        }

        $modules = [];
        $plugins = [];

        foreach ($manifest->modules->module ?? [] as $module) {
            $modules[] = (string) $module['module'];
        }

        foreach ($manifest->plugins->plugin ?? [] as $plugin) {
            $plugins[] = (string) $plugin['group'] . '/' . (string) $plugin['plugin'];
        }

        return [$modules, $plugins];
    };

    [$headModules, $headPlugins] = $bundled($repository);
    $uninstalled = [];

    foreach ($script->getConstant('REMOVED_PLUGINS') as $group => $elements) {
        foreach ((array) $elements as $element) {
            $uninstalled[] = $group . '/' . $element;
        }
    }

    foreach ($bases as $base) {
        $tree = $scratch('removal-base');
        $site = $scratch('removal-site');

        try {
            exec('git -C ' . escapeshellarg($repository) . ' archive --format=tar ' . escapeshellarg($base) . ' | tar -x -C ' . escapeshellarg($tree) . ' 2>&1', $output, $code);

            if ($code !== 0 || !is_file($tree . '/alfa.xml')) {
                $check('[OR2] [' . $base . '] the tree was read from git', false, true);

                continue;
            }

            [$baseModules, $basePlugins] = $bundled($tree);
            $owners = [
                ...array_map(static fn (string $module): string => 'modules/' . $module . '/', array_diff($baseModules, $headModules)),
                ...array_map(static fn (string $plugin): string => 'plugins/' . $plugin . '/', array_intersect(array_diff($basePlugins, $headPlugins), $uninstalled)),
            ];
            $dropped = array_diff_key(PackageHelper::enumerateFromPackage(packageRoot: $tree), array_flip($shipped));

            foreach ($dropped as $path => $entry) {
                $write($site, $path, (string) file_get_contents($entry['abs']));
            }

            $owned = array_keys(array_filter($dropped, static function (array $entry) use ($owners): bool {
                foreach ($owners as $owner) {
                    if (str_starts_with($entry['repo'], $owner)) {
                        return true;
                    }
                }

                return false;
            }));
            sort($owned);
            $result = $remove(['root' => $site, 'shipped' => $shipped]);
            $check('[OR2] ★ [' . $base . '] the ' . \count($dropped) . ' files it installs and this package does not: after the update\'s removal only a left module\'s or an uninstalled plugin\'s stay', [
                array_values(array_diff($filesUnder($site), $owned)), $result['failed'],
            ], [[], []]);
        } finally {
            ProcessEnd::removeTree($tree);
            ProcessEnd::removeTree($site);
        }
    }
} else {
    echo "OR3 this site, after the update that installed it\n";
    $left = [];
    $changed = [];

    foreach ($listedFiles as $path => $hashes) {
        $file = $docroot . '/' . $path;

        if (is_link($file) || !is_file($file)) {
            continue;
        }

        if (\in_array(PackageHelper::contentHash(path: $file), $hashes, true)) {
            $left[] = $path;
        } else {
            $changed[] = $path;
        }
    }

    $emptyFolders = array_values(array_filter($listedFolders, static fn (string $folder): bool => is_dir($docroot . '/' . $folder)
        && array_diff((array) scandir($docroot . '/' . $folder), ['.', '..']) === []));
    $check('[OR3] ★ no listed file is left as a copy a release installed, and no listed folder is left empty', [$left, $emptyFolders], [[], []]);

    foreach ($changed as $path) {
        echo "  NOTE  kept, its content changed since a release installed it: {$path}\n";
    }
}

echo "\nobsolete files removal: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

<?php

/**
 * THE CORE NAMES NO PREMIUM PLUGIN: NOT IN WHAT A PERSON READS, NOT IN ITS CODE OR COMMENTS, NOT IN ITS RELEASE NOTES.
 *
 * Whoever has a premium plugin knows they have it; Alfa Commerce neither mentions it nor depends on it. The words of an
 * item field's placement sent the shop to "the editor's Alfa Commerce button, on its Fields tab", which only a premium
 * plugin adds; the forms, the docblocks and the 3.0.0 notes named that plugin, its codes and its button's key, and the
 * API routes' search gave a premium connector's routes as its example. Each now says what the core itself does; where
 * a code needs a name to show its form, the name is made up (system.mycodes, {mycard 12}, plg_alfa_mypack).
 *
 *   [NP1] the judge: it finds the name in any case and inside a longer name, in a compressed copy too, and leaves out
 *         a third-party library shipped as its release made it.
 *   [NP2] ★ no file the package ships (the export's own list: language, PHP, JS, CSS, XML, the changelog, the
 *         installer script) contains spotlight, case ignored, nor a premium connector's names.
 *   [NP3] ★ no other file of the repository (build, scripts, the notes beside the code) contains them either; tests/
 *         and the bundled libraries are left out. In the repository only.
 *   [NP4] ★ the words: the item field's placement says its code in a product's text, the one its note gives, or a
 *         section of it shows its values elsewhere too, and names no editor button and no example code; no language file holds a premium plugin's codes
 *         ({aitem}, {acategory}, {amanufacturer}, a field of another product) or its button and window.
 *   [NP5] ★ the notes of 3.0.0 say what the core changed, and they and the notes of every release since hold no
 *         premium plugin's name or codes; no code asks Joomla whether a premium plugin is installed or enabled: every
 *         plugin a check names is Joomla's or ours.
 *
 * The changelog travels in the package beside the manifest; Joomla's installer copies the files the manifest declares,
 * the manifest and its installer script, and not the changelog. NP2's changelog and NP5's notes are therefore read in
 * the repository, and on an installed site that has no copy of it they are left out with that reason, as NP3 is.
 *
 * Nothing is run: the files are read.
 *
 *   php tests/admin/no-premium-names-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/no-premium-names-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);

/**
 * The names no core file holds, as patterns, case ignored: the premium plugin that draws products in a text (its
 * element alfaspotlight holds the word), and the premium connector to Base.com, by its plugin, its routes and its
 * service.
 */
const PREMIUM_NAMES = [
    'spotlight' => '/spotlight/i',
    'plg_alfa_base' => '/plg_alfa_base\b/i',
    'ext/base' => '~\bext/base\b~i',
    'baselinker' => '/baselinker/i',
];

/**
 * The codes only a premium plugin draws, as a language file would write them.
 */
const PREMIUM_CODES = [
    '{aitem' => '/\{aitems?\b/i',
    '{acategory' => '/\{acategory\b/i',
    '{amanufacturer' => '/\{amanufacturer\b/i',
    '{afield N item=M}' => '/\{afield\s+\d+[^}]*\bitem=/i',
    'the editor\'s Alfa Commerce button' => '/Alfa Commerce button|editor\'s Alfa|on its Fields tab/i',
];

/**
 * Joomla's own extensions a check of the core may name, as group.element (a component as its element alone); the
 * plugins this package installs are read from its files.
 */
const JOOMLA_NAMED = ['system.guidedtours', 'system.cache', 'system.languagefilter', 'cache', 'languagefilter', 'com_languages'];

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$component = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) : null;
$installed = $component === null;
$docroot = rtrim((string) ($options['joomla'] ?? ($installed ? \dirname(__DIR__, 5) : getcwd())), '/');
$component ??= $docroot . '/administrator/components/com_alfa';

$pass = 0;
$fail = 0;

$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

/**
 * A third-party library shipped as its release made it: its words are its authors'.
 */
$vendored = static fn (string $path): bool => preg_match('#(^|/)libraries/#', $path) === 1;

/**
 * What a file says, a compressed copy unpacked.
 */
$contents = static function (string $abs): string {
    $raw = (string) file_get_contents($abs);

    return str_ends_with($abs, '.gz') ? (string) @gzdecode($raw) : $raw;
};

/**
 * The names of PREMIUM_NAMES a text holds, each once.
 *
 * @return list<string>
 */
$namesIn = static function (string $text): array {
    $found = [];

    foreach (PREMIUM_NAMES as $name => $pattern) {
        if (preg_match($pattern, $text) === 1) {
            $found[] = $name;
        }
    }

    return $found;
};

/**
 * Every file of a list that holds a premium name: path => the names.
 *
 * @param array<string, string> $files path => absolute path
 *
 * @return array<string, string>
 */
$sweep = static function (array $files) use ($vendored, $contents, $namesIn): array {
    $hits = [];

    foreach ($files as $path => $abs) {
        if ($vendored($path) || !is_file($abs)) {
            continue;
        }

        $names = $namesIn($contents($abs));

        if ($names !== []) {
            $hits[$path] = implode(', ', $names);
        }
    }

    ksort($hits);

    return $hits;
};

echo "The core names no premium plugin\n" . str_repeat('=', 70) . "\n";

// NP1
echo "NP1 the judge\n";
$check('[NP1] it finds the name in any case and inside a longer name, and the connector by its plugin and routes', [
    $namesIn('Alfa Commerce Spotlight'),
    $namesIn("\$event->codes('system.alfaspotlight', ['x']);"),
    $namesIn('SPOTLIGHT'),
    $namesIn('see plg_alfa_base, GET v1/alfa/ext/base/orders'),
    $namesIn('a spot of light, a database, ext/basement'),
], [['spotlight'], ['spotlight'], ['spotlight'], ['plg_alfa_base', 'ext/base'], []]);

$plant = rtrim(sys_get_temp_dir(), '/') . '/alfa-np-' . getmypid();
@mkdir($plant . '/media/com_alfa/js/libraries', 0777, true);
file_put_contents($plant . '/a.min.js.gz', (string) gzencode('var s = "spotlight";'));
file_put_contents($plant . '/media/com_alfa/js/libraries/lib.min.js', 'feSpotLight');
file_put_contents($plant . '/clean.php', '<?php // a plain file');
$check('[NP1] it reads a compressed copy and leaves out a third-party library', $sweep([
    'a.min.js.gz' => $plant . '/a.min.js.gz',
    'media/com_alfa/js/libraries/lib.min.js' => $plant . '/media/com_alfa/js/libraries/lib.min.js',
    'clean.php' => $plant . '/clean.php',
]), ['a.min.js.gz' => 'spotlight']);

require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
ProcessEnd::removeTree($plant);

$check('[NP1] the planted folder is gone', is_dir($plant), false);

// NP2
echo "NP2 the files the package ships\n";
$helper = $installed ? $component . '/src/Helper/PackageHelper.php' : $component . '/administrator/src/Helper/PackageHelper.php';
$shipped = [];

if (is_file($helper)) {
    require_once $helper;
    $map = $installed
        ? \Alfa\Component\Alfa\Administrator\Helper\PackageHelper::enumerateShippedFiles(installRoot: $docroot)
        : \Alfa\Component\Alfa\Administrator\Helper\PackageHelper::enumerateFromPackage(packageRoot: $component);

    foreach ($map as $live => $info) {
        // Named as the repository keeps it, so a finding reads the same in both modes.
        $shipped[(string) ($info['repo'] ?? $live)] = (string) $info['abs'];
    }
}

$check('[NP2] the export lists the shipped files', \count($shipped) > 1000, true);
$kinds = [];

foreach (array_keys($shipped) as $path) {
    $kinds[strtolower(pathinfo($path, PATHINFO_EXTENSION))] = true;
}

$check('[NP2] among them the language files, PHP, JS, CSS and XML, the manifest and the installer script', [
    isset($kinds['ini'], $kinds['php'], $kinds['js'], $kinds['css'], $kinds['xml']),
    isset($shipped['script.php'], $shipped['alfa.xml']),
], [true, true]);

/** The changelog is the package's: an installed site holds it only where someone put a copy. */
$noChangelog = $installed && !isset($shipped['changelog.xml']);

if ($noChangelog) {
    echo "  --    the changelog stays in the package, Joomla's installer does not copy it: it is read in the repository\n";
} else {
    $check('[NP2] and the changelog', isset($shipped['changelog.xml']), true);
}
$check('[NP2] ★ no shipped file names a premium plugin', $sweep($shipped), []);

// NP3
echo "NP3 the rest of the repository\n";

if ($installed) {
    echo "  --    the repository's other files are not on an installed site\n";
} else {
    $others = [];
    $listed = [];
    exec('git -C ' . escapeshellarg($component) . ' ls-files -z 2>/dev/null', $listed, $status);

    if ($status === 0 && $listed !== []) {
        foreach (explode("\0", implode("\n", $listed)) as $path) {
            if ($path !== '' && !str_starts_with($path, 'tests/') && !isset($shipped[$path])) {
                $others[$path] = $component . '/' . $path;
            }
        }
    }

    $check('[NP3] the repository lists its other files (build, scripts, the notes beside the code)', \count($others) > 50, true);
    $check('[NP3] ★ none of them names a premium plugin (tests/ and the bundled libraries left out)', $sweep($others), []);
}

// NP4
echo "NP4 the words\n";
$languages = array_filter($shipped, static fn (string $abs, string $path): bool => str_ends_with($path, '.ini'), ARRAY_FILTER_USE_BOTH);
$check('[NP4] the language files of the core: the administrator\'s, the site\'s, the plugins\' and the modules\'', [
    isset($languages['administrator/languages/en-GB/com_alfa.ini'], $languages['administrator/languages/en-GB/com_alfa.sys.ini']),
    \count(array_filter(array_keys($languages), static fn (string $path): bool => str_starts_with($path, 'plugins/'))) > 10,
    \count(array_filter(array_keys($languages), static fn (string $path): bool => str_starts_with($path, 'modules/'))) > 4,
    \count(array_filter(array_keys($languages), static fn (string $path): bool => str_starts_with($path, 'site/'))) > 0,
], [true, true, true, true]);
$codes = [];

foreach ($languages as $path => $abs) {
    preg_match_all('/^([A-Z0-9_]+)\s*=.*$/m', (string) file_get_contents($abs), $lines, PREG_SET_ORDER);

    foreach ($lines as [$line, $key]) {
        foreach (PREMIUM_CODES as $code => $pattern) {
            if (preg_match($pattern, $line) === 1) {
                $codes[] = basename($path) . ' ' . $key . ': ' . $code;
            }
        }
    }
}

$check('[NP4] ★ no language file holds a premium plugin\'s codes, its button or its window', $codes, []);

$ini = (string) file_get_contents($languages['administrator/languages/en-GB/com_alfa.ini'] ?? '/dev/null');
$word = static fn (string $key): string => preg_match('/^' . preg_quote($key, '/') . '="(.*)"$/m', $ini, $m) === 1 ? $m[1] : '';

foreach (['COM_ALFA_FORM_DESC_ITEMFIELD_PLACEMENT', 'COM_ALFA_FORM_NOTE_ITEMFIELD_PLACEMENT_CHOICE'] as $key) {
    $text = $word($key);
    $check("[NP4] ★ {$key}: its code in a product's text, or a section of it, shows its values elsewhere too; no editor button, no example code", [
        str_contains($text, "Its code in a product's text, or a section of it, shows them elsewhere too."),
        preg_match('/button|Fields tab|editor|\\{afield/i', $text),
    ], [true, 0]);
}

$check('[NP4] the API routes\' search says what it finds, with no example, and where the extensions\' routes are', $word('COM_ALFA_TOOLS_API_ROUTES_SEARCH_DESC'), 'Finds the endpoints whose address holds the text typed, in capitals or not. ext/ finds the ones the extensions add.');

// NP5
echo "NP5 the notes and the code\n";
$changelog = (string) file_get_contents($shipped['changelog.xml'] ?? '/dev/null');
preg_match_all('~<changelog>.*?</changelog>~s', $changelog, $releases);
// The changelog lists the newest release first: the notes of 3.0.0, found by their version, and of every release since.
$of300 = '';
$since = [];

foreach ($releases[0] as $release) {
    $since[] = $release;

    if (str_contains($release, '<version>3.0.0</version>')) {
        $of300 = $release;

        break;
    }
}

$current = $of300 !== '' ? implode("\n", $since) : '';
$notes = [];

foreach (PREMIUM_CODES as $code => $pattern) {
    if (preg_match($pattern, $current) === 1) {
        $notes[] = $code;
    }
}

if ($noChangelog) {
    echo "  --    the 3.0.0 notes are the package's changelog, which this installed site has not: they are read in the repository\n";
} else {
    $check('[NP5] the changelog holds the notes of 3.0.0', $of300 !== '', true);
    $check('[NP5] ★ they and the notes of every release since name no premium plugin, nor its codes, its button or a premium plugin at all', [
        $namesIn($current),
        $notes,
        preg_match('/premium plugin/i', $current),
    ], [[], [], 0]);
    $check('[NP5] ★ the notes of 3.0.0 say what the core does: no button or window of its own on the editors, and a code it does not draw prints as typed', [
        str_contains($of300, 'Alfa Commerce puts no button or window of its own on the editors of the administrator'),
        str_contains($of300, 'prints as typed unless an installed extension draws it'),
    ], [true, true]);
}

// Every plugin the core's code names in a check of Joomla's (installed, enabled, its settings, its import), against
// Joomla's own and the package's: plugins/<group>/<element>/ among the shipped files, and the component itself.
$ours = ['com_alfa' => true];

foreach (array_keys($shipped) as $path) {
    if (preg_match('#^plugins/([a-z0-9-]+)/([a-z0-9_]+)/#', $path, $plugin) === 1) {
        $ours[$plugin[1] . '.' . $plugin[2]] = true;
        $ours[$plugin[2]] = true;
    }
}

$known = static fn (string $name): bool => isset($ours[$name]) || \in_array($name, JOOMLA_NAMED, true);
/**
 * The extensions a piece of code names to Joomla: a plugin it asks PluginHelper about (group.element), and an element
 * it reads from the extensions table, written into the query or into the variable the query binds.
 *
 * @return list<string>
 */
$asksAbout = static function (string $code): array {
    $names = [];
    preg_match_all('/PluginHelper::(?:isEnabled|getPlugin|importPlugin)\(\s*\'([a-z0-9-]+)\'\s*,\s*\'([a-z0-9_]+)\'/', $code, $calls, PREG_SET_ORDER);

    foreach ($calls as [, $group, $element]) {
        $names[] = $group . '.' . $element;
    }

    preg_match_all('/quoteName\(\'(?:e\.)?element\'\)\s*\.\s*\' = \'\s*\.\s*\$(?:this->)?db->quote\(\'([a-z0-9_]+)\'\)|\$element\s*=\s*\'([a-z0-9_]+)\';/', $code, $rows, PREG_SET_ORDER);

    foreach ($rows as $row) {
        $names[] = ($row[2] ?? '') !== '' ? $row[2] : $row[1];
    }

    return $names;
};

$check('[NP5] the check reads a plugin asked about and an element read from the extensions table, ours and others\'', [
    $asksAbout("PluginHelper::isEnabled('system', 'mypremium'); PluginHelper::getPlugin('system', 'alfasync');"),
    $asksAbout("->where(\$db->quoteName('element') . ' = ' . \$db->quote('mypremium')); \$element = 'cache';"),
    array_values(array_filter(['system.mypremium', 'mypremium', 'system.alfasync', 'cache', 'com_alfa'], static fn (string $name): bool => !$known($name))),
], [['system.mypremium', 'system.alfasync'], ['mypremium', 'cache'], ['system.mypremium', 'mypremium']]);

$named = [];
$asked = 0;

foreach ($shipped as $path => $abs) {
    if (!str_ends_with($path, '.php') || $vendored($path)) {
        continue;
    }

    foreach ($asksAbout((string) file_get_contents($abs)) as $name) {
        $asked++;

        if (!$known($name)) {
            $named[] = $path . ': ' . $name;
        }
    }
}

$check('[NP5] the core\'s code names extensions to Joomla in several places', $asked > 10, true);
$check('[NP5] ★ no code asks Joomla about a premium plugin by name: each plugin a check names is Joomla\'s or ours', $named, []);

echo "\nno premium names: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

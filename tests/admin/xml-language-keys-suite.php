<?php

/**
 * EVERY LANGUAGE KEY THE PACKAGE'S XML NAMES IS A KEY SOMEONE DEFINES.
 *
 * A form, a list's filters, a manifest or a menu item's XML names its words by key, and Joomla shows a key it finds
 * in no loaded file as the key itself. The Labels list's sort choices showed COM_ALFA_ORDERING_ASC and its kin to the
 * shop (the owner's Chrome walk of 14 Dec): no file defined them. Every other list names Joomla's own keys there.
 *
 *   [XK1] the package's XML is read: the component's manifest, its Options, its permissions, its forms and its
 *         filters, the storefront's forms and its menu items' XML, and every module's and plugin's manifest, forms
 *         and settings, as the component's manifest lists them (on a site the installed alfa.xml, read by
 *         InstallCompare::package()); and the package's en-GB files, as their manifests list them.
 *   [XK2] ★ every key one of them names (a label, a help, a hint, a title, a heading, a choice's text, a manifest's
 *         name, description and menu, a menu item's message; a key being capitals, digits and underscores, with an
 *         underscore) is defined in the words the screen that reads it holds: the component's administrator side and
 *         its menu items in the administrator's com_alfa.ini and com_alfa.sys.ini, the storefront's forms in the
 *         storefront's com_alfa.ini, a module or a plugin in its own files; each with Joomla's own words of that side
 *         (the en-GB files of the site's language folder, the package's own copies there aside, so an older copy of
 *         ours never stands in). A key the storefront's file alone defines shows as itself on an administrator's
 *         screen.
 *   [XK3] ★ no XML of the package holds text beside its elements: an element that holds elements holds only them and
 *         white space between them, so a stray letter typed into a form (the gi after a field of usergroup.xml)
 *         fails here; an element of text alone (a choice, a message, a description) holds what it holds. Every XML
 *         file of the component's administrator and storefront folders, its REST folder and every module's and
 *         plugin's folder, the manifests among them, and in the repository the changelog.
 *
 * Reads files only: nothing is written.
 *
 *   php tests/admin/xml-language-keys-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/xml-language-keys-suite.php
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

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/includes/defines.php') || !is_dir($docroot . '/administrator/language/en-GB')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot);
require_once $docroot . '/includes/defines.php';
require_once __DIR__ . '/../harness/InstallCompare.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "Every language key the package's XML names is defined\n" . str_repeat('=', 70) . "\n";

// Where the files are: the repository this suite sits in (tests/admin, two folders below its root), else the site the
// component is installed on.
$repository = \dirname(__DIR__, 2);
$inRepository = is_file($repository . '/administrator/forms/item.xml');
$root = $inRepository ? $repository : $docroot;
$admin = $inRepository ? $repository . '/administrator' : $docroot . '/administrator/components/com_alfa';
$site = $inRepository ? $repository . '/site' : $docroot . '/components/com_alfa';

try {
    $own = InstallCompare::ownExtensions(root: $root, repository: $inRepository);
    $iniFiles = InstallCompare::ownLanguageFiles(root: $root, repository: $inRepository);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

// XK1 the files.
echo "XK1 the package's XML and its en-GB files\n";
$xmlGlobs = [
    $inRepository ? $repository . '/alfa.xml' : $admin . '/alfa.xml',
    $admin . '/config.xml', $admin . '/access.xml', $admin . '/forms/*.xml', $site . '/forms/*.xml', $site . '/tmpl/*/*.xml',
];

foreach ($own as $extension) {
    array_push($xmlGlobs, $extension['folder'] . '/*.xml', $extension['folder'] . '/forms/*.xml', $extension['folder'] . '/params/*.xml', $extension['folder'] . '/tmpl/*.xml');
}

$xmlFiles = [];

foreach ($xmlGlobs as $glob) {
    foreach (glob($glob) ?: [] as $path) {
        $xmlFiles[$path] = true;
    }
}

$xmlFiles = array_keys($xmlFiles);
sort($xmlFiles);
$iniFiles = array_values(array_unique($iniFiles));
$check('[XK1] the package\'s en-GB files, as its manifests list them, are where they install', array_values(array_filter($iniFiles, static fn (string $path): bool => !is_file($path))), []);
$check('[XK1] the package\'s XML is read: the component\'s forms and the storefront\'s menu items among it (' . \count($xmlFiles) . ' files)', [
    \count(array_filter($xmlFiles, static fn (string $path): bool => str_contains($path, '/forms/filter_labels.xml'))),
    \count(array_filter($xmlFiles, static fn (string $path): bool => preg_match('#/tmpl/[a-z]+/default\.xml$#', $path) === 1)) > 0,
], [1, true]);

// The words of a file, by key.
$words = static fn (array $paths): array => array_merge(...array_map(static fn (string $path): array => (array) (@parse_ini_file($path, false, INI_SCANNER_RAW) ?: []), $paths ?: ['']));
// Joomla's own, by side: the en-GB files of the site's two language folders, a copy of one of the package's there aside
// (an older copy of ours never stands in).
$ours = array_map('basename', $iniFiles);
$joomlaOf = static fn (string $folder): array => array_values(array_filter(glob($folder . '/*.ini') ?: [], static fn (string $path): bool => !\in_array(basename($path), $ours, true)));
$joomlaAdmin = $words($joomlaOf($docroot . '/administrator/language/en-GB'));
$joomlaSite = $words($joomlaOf($docroot . '/language/en-GB'));
// The package's files of one extension (its name before .ini or .sys.ini), on one side or both.
$ownWords = static fn (string $extension, ?bool $administrator = null): array => $words(array_values(array_filter($iniFiles, static fn (string $path): bool => preg_replace('/(\.sys)?\.ini$/', '', basename($path)) === $extension
    && ($administrator === null || str_starts_with($path, $root . '/administrator/') === $administrator))));

// XK2 every key named.
echo "XK2 every key named is defined\n";
$isKey = static fn (string $text): bool => preg_match('/^[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+$/', $text) === 1;
$attributes = ['label', 'description', 'hint', 'title', 'header', 'text', 'placeholder', 'buttontext', 'legend'];
$texts = ['option', 'name', 'description', 'menu', 'message'];
$named = [];

foreach ($xmlFiles as $path) {
    $dom = new DOMDocument();

    if (!@$dom->load($path)) {
        $named['unreadable XML'][] = substr($path, \strlen($root) + 1);

        continue;
    }

    foreach ((new DOMXPath($dom))->query('//*') ?: [] as $element) {
        if (!$element instanceof DOMElement) {
            continue;
        }

        $values = array_map(static fn (string $attribute): string => trim($element->getAttribute($attribute)), $attributes);

        if (\in_array($element->localName, $texts, true) && $element->childElementCount === 0) {
            $values[] = trim($element->textContent);
        }

        foreach ($values as $value) {
            if ($isKey($value)) {
                $named[$value][] = substr($path, \strlen($root) + 1);
            }
        }
    }
}

// The words a file's screen holds: the screen that reads it loads them, and nothing else stands in. The component's
// administrator side (its manifest, Options, permissions, forms and filters) and its menu items (the menu manager reads
// them with the administrator's file and the sys file): the administrator's files and Joomla's administrator words.
// The storefront's forms: the storefront's file and Joomla's site words. A module or a plugin: its own files and
// Joomla's administrator words, where its manager shows its settings.
$contexts = [];
$componentAdmin = $ownWords('com_alfa', true) + $joomlaAdmin;
$componentSite = $ownWords('com_alfa', false) + $joomlaSite;
$extensionOf = [];

foreach ($own as $extension) {
    $prefix = str_starts_with($extension['name'], 'modules/') ? $extension['element'] : 'plg_' . str_replace('/', '_', substr($extension['name'], \strlen('plugins/')));
    $extensionOf[$extension['folder'] . '/'] = $ownWords($prefix) + $joomlaAdmin;
}

$wordsFor = static function (string $path) use ($site, $componentAdmin, $componentSite, $extensionOf): array {
    foreach ($extensionOf as $folder => $held) {
        if (str_starts_with($path, $folder)) {
            return $held;
        }
    }

    return str_starts_with($path, $site . '/forms/') ? $componentSite : $componentAdmin;
};
$undefined = [];

foreach ($named as $key => $files) {
    foreach (array_unique($files) as $file) {
        if (!\array_key_exists($key, $wordsFor($root . '/' . $file))) {
            $undefined[$key][] = $file;
        }
    }
}

ksort($undefined);
$check('[XK2] ★ every key the package\'s XML names (' . \count($named) . ') is defined in the words the screen that reads it holds: the package\'s en-GB files of that side or Joomla\'s own', $undefined, []);

// XK3 no text beside elements.
echo "XK3 no text beside elements\n";
$everyXml = static function (string $folder): array {
    if (!is_dir($folder)) {
        return [];
    }

    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'xml' && !str_contains($file->getPathname(), '/tests/')) {
            $found[] = $file->getPathname();
        }
    }

    return $found;
};
$api = $inRepository ? $repository . '/api' : $docroot . '/api/components/com_alfa';
$scanned = array_merge(
    $xmlFiles,
    $everyXml($admin),
    $everyXml($site),
    $everyXml($api),
    ...array_map(static fn (array $extension): array => $everyXml((string) $extension['folder']), $own),
);

if ($inRepository) {
    $scanned[] = $repository . '/changelog.xml';
}

$scanned = array_values(array_unique(array_filter($scanned, 'is_file')));
sort($scanned);
$stray = [];
$unread = [];

foreach ($scanned as $path) {
    $document = new DOMDocument();

    if (!@$document->load($path, LIBXML_NONET)) {
        $unread[] = substr($path, \strlen($root) + 1);

        continue;
    }

    foreach ((new DOMXPath($document))->query('//*[*]/text()[normalize-space()]') ?: [] as $text) {
        $stray[] = substr($path, \strlen($root) + 1) . ':' . $text->getLineNo() . ' "' . trim((string) $text->nodeValue) . '" in <' . $text->parentNode?->nodeName . '>';
    }
}

$check('[XK3] ★ no XML of the package (' . \count($scanned) . ' files) holds text beside its elements, and every one reads', ['stray' => $stray, 'unread' => $unread], ['stray' => [], 'unread' => []]);

echo "\nXML language keys: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

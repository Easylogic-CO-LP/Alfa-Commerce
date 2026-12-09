<?php

/**
 * A FIELD'S HELP SAYS WHAT THE SETTING DOES IN GENERAL WORDS, AND THE PRODUCT'S NEW CHOICE NAMES NO PLACE OF THE LABEL.
 *
 * Some helps explained a setting by a case: a dated product, a tax rate, a count in the warehouse, a file name. A case
 * is not what the setting does, and a reader takes it for a rule of it. The product's New label and New until helps ran
 * to some 200 words, and the New label's help named where the label shows, which the display settings, the layout or
 * the template may change.
 *
 *   [DN1] ★ no help of a field of the component, its modules or its plugins gives an example (the payment and the
 *         shipping plugins aside, whose words their own lane keeps): no "example", "e.g.", "for instance", "such as",
 *         "(say". The extensions are the package's own, as the component's manifest lists them (on a site the
 *         installed alfa.xml, read by InstallCompare::package()), with the en-GB files their manifests list: another
 *         extension the site holds is not judged.
 *   [DN2] ★ the product's New label and New until helps are short, at most 50 words each, name no setting's path in
 *         the Options and give no date or number of days.
 *   [DN3] ★ the New label's help names no place of the label: the item model draws no line of places under it, and
 *         the words of that line are gone.
 *   [DN4] the line under New until, the product's state now, stands apart from the help: a line of its own, set off.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/descriptions-no-examples-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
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

echo "A field's help gives no example, and the New choice names no place\n" . str_repeat('=', 70) . "\n";

// Where the files are: the repository this suite sits in (tests/admin, two folders below its root), else the site the
// component is installed on.
$repository = \dirname(__DIR__, 2);
$inRepository = is_file($repository . '/administrator/forms/item.xml');
$admin = $inRepository ? $repository . '/administrator' : JPATH_ADMINISTRATOR . '/components/com_alfa';
$site = $inRepository ? $repository . '/site' : JPATH_SITE . '/components/com_alfa';

/** Whether a path belongs to the payment or the shipping plugins, whose words another lane keeps. */
$elsewhere = static fn (string $path): bool => (bool) preg_match('#/plugins/alfa-(payments|shipments)/|plg_alfa-(payments|shipments)_#', $path);

// The package's own extensions, as the component's manifest lists them: on a site the installed alfa.xml, the list
// Joomla installed (InstallCompare::package()), in the repository the alfa.xml at its root. Only their forms and their
// en-GB files are judged, never another extension the site holds.
$manifest = $inRepository ? @simplexml_load_file($repository . '/alfa.xml') : false;

try {
    $package = $inRepository ? ($manifest !== false ? InstallCompare::bundled(manifest: $manifest) : null) : InstallCompare::package(root: JPATH_ROOT);
    $manifest = $inRepository ? $manifest : simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/alfa.xml');
} catch (RuntimeException) {
    $package = null;
}

if ($package === null || $manifest === false) {
    fwrite(STDERR, "The component's manifest (alfa.xml) is not where this suite looks for it.\n");
    exit(2);
}

/**
 * The en-GB files a manifest's languages element lists: in the repository beside the manifest, in its folder; on a
 * site where Joomla installs them, the language folder of the side (site or administrator) they belong to.
 */
$english = static function (?SimpleXMLElement $languages, string $source, string $installed) use ($inRepository): array {
    $files = [];

    foreach ($languages?->language ?? [] as $language) {
        if ((string) $language['tag'] === 'en-GB') {
            $file = trim((string) $language);
            $files[] = $inRepository ? $source . '/' . trim((string) $languages['folder']) . '/' . $file : $installed . '/language/en-GB/' . basename($file);
        }
    }

    return $files;
};

$xmlGlobs = [$admin . '/config.xml', $admin . '/forms/*.xml', $site . '/tmpl/*/*.xml'];
$iniFiles = [...$english($manifest->languages, $repository, JPATH_SITE), ...$english($manifest->administration->languages, $repository, JPATH_ADMINISTRATOR)];

foreach ([...array_map(static fn (array $plugin): array => ['plugins/' . $plugin[0] . '/' . $plugin[1], $plugin[1], JPATH_ADMINISTRATOR], $package['plugins']),
    ...array_map(static fn (array $module): array => ['modules/' . $module[0], $module[0], $module[1] === 1 ? JPATH_ADMINISTRATOR : JPATH_SITE], $package['modules'])] as [$folder, $element, $side]) {
    $root = ($inRepository ? $repository : ($side === JPATH_ADMINISTRATOR && str_starts_with($folder, 'modules/') ? JPATH_ADMINISTRATOR : JPATH_ROOT)) . '/' . $folder;
    array_push($xmlGlobs, $root . '/*.xml', $root . '/forms/*.xml', $root . '/params/*.xml');
    $own = is_file($root . '/' . $element . '.xml') ? simplexml_load_file($root . '/' . $element . '.xml') : false;
    array_push($iniFiles, ...($own !== false ? $english($own->languages, $root, $side) : []));
}

$iniFiles = array_values(array_filter(array_unique($iniFiles), static fn (string $path): bool => !$elsewhere($path)));
$missing = array_values(array_filter($iniFiles, static fn (string $path): bool => !is_file($path)));

$words = [];

foreach ($iniFiles as $path) {
    $words += (array) (parse_ini_file($path, false, INI_SCANNER_RAW) ?: []);
}

$helps = [];

foreach ($xmlGlobs as $glob) {
    foreach (glob($glob) ?: [] as $path) {
        if ($elsewhere($path)) {
            continue;
        }

        preg_match_all('/\sdescription="([A-Z][A-Z0-9_]+)"/', (string) file_get_contents($path), $keys);

        foreach ($keys[1] as $key) {
            if (isset($words[$key]) && !str_starts_with($key, 'PLG_ALFA_PAYMENTS_') && !str_starts_with($key, 'PLG_ALFA_SHIPMENTS_')) {
                $helps[$key] = (string) $words[$key];
            }
        }
    }
}

$model = (string) @file_get_contents($admin . '/src/Model/ItemModel.php');

if (\count($helps) < 100 || $model === '') {
    fwrite(STDERR, "The component's forms, words or item model are not where this suite looks for them.\n");
    exit(2);
}

echo 'DN1 no example (' . \count($helps) . ' helps read, from ' . \count($iniFiles) . " files of the package)\n";
$check('[DN1] the package\'s en-GB files, as its manifests list them, are where they install', $missing, []);
$check(
    '[DN1] ★ no help of a field gives an example',
    array_keys(array_filter($helps, static fn (string $text): bool => preg_match('/\b(examples?|for instance|such as)\b|\be\.g\.|\(say\b/i', $text) === 1)),
    [],
);

echo "\nDN2 the New label and New until\n";
$count = static fn (string $text): int => \count(preg_split('/\s+/u', trim(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY) ?: []);

foreach (['COM_ALFA_FORM_DESC_ITEM_NEW_LABEL_SHOWN', 'COM_ALFA_FORM_DESC_ITEM_NEW_UNTIL'] as $key) {
    $text = $helps[$key] ?? '';
    $check(
        "[DN2] ★ {$key}: there, at most 50 words, no path in the Options, no date or number of days",
        [$text !== '', $count($text) <= 50, (bool) preg_match('/Options[,>]|\(Options|General, Products/', $text), (bool) preg_match('/\d|January|February|March|April|May |June|July|August|September|October|November|December/', $text)],
        [true, true, false, false],
    );
}

echo "\nDN3 no place of the New label\n";
$check(
    '[DN3] ★ the item model draws no line of places under the New choice, and its words are gone',
    [str_contains($model, 'COM_ALFA_ITEM_NEW_LABEL_PLACES'), array_key_exists('COM_ALFA_ITEM_NEW_LABEL_PLACES', $words), str_contains($model, 'private function offerNewLabelCorner(Form $form): void')],
    [false, false, true],
);

echo "\nDN4 the line of the product's state\n";
$check(
    '[DN4] the line under New until is a line of its own, set off from the help',
    str_contains($model, "'<span class=\"d-block mt-1 fst-italic\">' . htmlspecialchars(\$line, ENT_QUOTES, 'UTF-8') . '</span>'"),
    true,
);

echo "\ndescriptions with no example: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

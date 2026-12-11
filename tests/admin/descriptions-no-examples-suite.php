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
 *   [DN5] ★ no key of the storefront's com_alfa.ini is one the administrator's com_alfa.ini holds with other words. A
 *         screen that loads both files shows the words of the one loaded last, so a second wording of a key replaces
 *         the first: the administrator's sort choices read as the storefront's on the screens that load the site's
 *         file for its sort choices. Where the two sides need two texts they are two keys. com_alfa.sys.ini the same,
 *         against both: every administrator's screen loads it with the administrator's file (the menu, and the menu
 *         manager for a menu item's type), and the screens that load the storefront's file in the administrator (the
 *         cart, an Items menu item's preset filters) load it too. A menu item's words are the menu manager's, read
 *         from the administrator's file and the sys file: the storefront's file keeps no copy of them ([DN7]).
 *   [DN6] ★ no label, help, hint or choice of an administrator's form is copied into the storefront's com_alfa.ini
 *         unless a file of the storefront names it (the component's site folder, the package's modules and
 *         plugins): an administrator's screen loads the administrator's file, and the copy only replaced its words.
 *   [DN7] ★ every key of the component's three files has a reader: a file of the package names it (its code, forms,
 *         layouts and scripts, the tests and the language files aside), or builds it from a name it holds (a plural
 *         of a key it names, a key it names with an ending it names, a beginning it names ending in an underscore, a
 *         key it writes once for both kinds of method, {KIND} or {KINDS}, as MethodKind::textKey() fills it in for
 *         each kind, the payment and the shipping methods, and for no other),
 *         or Joomla builds it (a list controller's text prefix with _N_ITEMS_, the Options' title), or a notification
 *         an earlier release wrote still carries it (the four chargeback keys: the bell says a row by its stored key).
 *         The administrator's file and the sys file hold no key that only the storefront's own files read (its
 *         dispatcher, controllers, views, router and page layouts), which load the storefront's file; a menu item's
 *         XML is no reader of the storefront's file, which the menu manager does not load for it.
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

use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;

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

// The package's own extensions and language files, as the component's manifest lists them: on a site the installed
// alfa.xml (InstallCompare::package()), in the repository the alfa.xml at its root. Only their forms and their en-GB
// files are judged, never another extension the site holds.
$root = $inRepository ? $repository : JPATH_ROOT;

try {
    $own = InstallCompare::ownExtensions(root: $root, repository: $inRepository);
    $iniFiles = InstallCompare::ownLanguageFiles(root: $root, repository: $inRepository);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

$xmlGlobs = [$admin . '/config.xml', $admin . '/forms/*.xml', $site . '/tmpl/*/*.xml'];

foreach ($own as $extension) {
    array_push($xmlGlobs, $extension['folder'] . '/*.xml', $extension['folder'] . '/forms/*.xml', $extension['folder'] . '/params/*.xml');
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

echo "\nDN5 one wording for a key two files hold\n";
$componentFiles = array_values(array_filter($iniFiles, static fn (string $path): bool => basename($path) === 'com_alfa.ini'));
$adminFile = array_values(array_filter($componentFiles, static fn (string $path): bool => (bool) preg_match('#/administrator/languages?/en-GB/com_alfa\.ini$#', $path)))[0] ?? '';
$siteFile = array_values(array_filter($componentFiles, static fn (string $path): bool => $path !== $adminFile))[0] ?? '';
$adminWords = $adminFile !== '' ? (array) (parse_ini_file($adminFile, false, INI_SCANNER_RAW) ?: []) : [];
$siteWords = $siteFile !== '' ? (array) (parse_ini_file($siteFile, false, INI_SCANNER_RAW) ?: []) : [];
$sysFile = array_values(array_filter($iniFiles, static fn (string $path): bool => (bool) preg_match('#/administrator/languages?/en-GB/com_alfa\.sys\.ini$#', $path)))[0] ?? '';
$sysWords = $sysFile !== '' ? (array) (parse_ini_file($sysFile, false, INI_SCANNER_RAW) ?: []) : [];

/** The keys two files hold with other words. */
$otherWords = static fn (array $one, array $other): array => array_keys(array_filter(array_intersect_key($one, $other), static fn (string $text, string $key): bool => $text !== (string) $other[$key], ARRAY_FILTER_USE_BOTH));
$check('[DN5] the three files of the component are read', [\count($adminWords) > 1000, \count($siteWords) > 100, \count($sysWords) > 50], [true, true, true]);
$check('[DN5] ★ no key of the site\'s file has other words in the administrator\'s file', $otherWords($siteWords, $adminWords), []);
$check('[DN5] ★ no key of the sys file has other words in the administrator\'s file or in the site\'s', [$otherWords($sysWords, $adminWords), $otherWords($sysWords, $siteWords)], [[], []]);

echo "\nDN6 no copy of an administrator's form words in the site's file\n";
$formKeys = [];

foreach (array_merge([$admin . '/config.xml'], glob($admin . '/forms/*.xml') ?: []) as $path) {
    $xml = (string) file_get_contents($path);
    preg_match_all('/\s(?:label|description|hint)="([A-Z][A-Z0-9_]+)"|<option\b[^>]*>\s*([A-Z][A-Z0-9_]+)\s*<\/option>/', $xml, $found);
    $formKeys += array_fill_keys(array_filter(array_merge($found[1], $found[2])), true);
}

$storefrontNames = '';
$folders = array_merge([$site], array_column($own, 'folder'));

foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)) as $file) {
        if (\in_array($file->getExtension(), ['php', 'xml', 'js'], true)) {
            $storefrontNames .= (string) file_get_contents($file->getPathname()) . "\n";
        }
    }
}

$copies = array_keys(array_filter(
    array_intersect_key($siteWords, $formKeys),
    static fn (string $key): bool => preg_match('/\b' . preg_quote($key, '/') . '\b/', $storefrontNames) !== 1,
    ARRAY_FILTER_USE_KEY,
));
$check('[DN6] the administrator\'s forms and the storefront\'s files are read', [\count($formKeys) > 1000, \strlen($storefrontNames) > 100000], [true, true]);
$check('[DN6] ★ no form word of the administrator is copied into the site\'s file without a storefront reader', $copies, []);

echo "\nDN7 every key of the three files has a reader\n";

/**
 * The keys a notification written by an earlier release carries: the bell says a row by its stored key in the
 * reader's language (NotificationText), and no code of this release writes them any more. 2.2 told of a chargeback
 * and of its reversal; 2.3.0 tells of a dispute.
 */
$storedKeys = ['COM_ALFA_NOTIFY_CHARGEBACK_TITLE', 'COM_ALFA_NOTIFY_CHARGEBACK_MSG', 'COM_ALFA_NOTIFY_CHARGEBACK_REVERSED_TITLE', 'COM_ALFA_NOTIFY_CHARGEBACK_REVERSED_MSG'];

// The package's files that may read a key: the component's folders, its media, its install script and manifest, and
// its modules' and plugins' folders and media. Its tests and language files read none for a shop.
$packageFolders = $inRepository
    ? array_merge([$admin, $site, $repository . '/api', $repository . '/media'], array_column($own, 'folder'))
    : array_merge([$admin, $site, JPATH_API . '/components/com_alfa', JPATH_ROOT . '/media/com_alfa'], array_column($own, 'folder'), array_map(
        static fn (array $extension): string => JPATH_ROOT . '/media/' . (str_starts_with($extension['name'], 'plugins/') ? 'plg_' . basename(\dirname($extension['name'])) . '_' : '') . $extension['element'],
        $own,
    ));
$packageFiles = $inRepository ? [$repository . '/script.php', $repository . '/alfa.xml'] : [];

foreach ($packageFolders as $folder) {
    if (!is_dir($folder)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)) as $file) {
        if (\in_array($file->getExtension(), ['php', 'xml', 'js', 'mjs', 'json'], true) && preg_match('#/(tests|languages?)/#', $file->getPathname()) !== 1) {
            $packageFiles[] = $file->getPathname();
        }
    }
}

// What each file names: the names it holds, the beginnings and endings it builds a key with, a list controller's
// text prefix. A storefront file is one only the storefront runs.
$named = [];
$namedOffMenu = [];
$storefrontOnly = [];
$beginnings = [];
$endings = [];
$textPrefixes = ['COM_ALFA' => true];
// The kinds of method a key written once for both is filled in for ({KIND}, {KINDS}): the component's own enum, so the
// built keys are exactly those MethodKind::textKey() makes, for the payment and the shipping methods.
require_once $admin . '/src/Service/Catalog/MethodKind.php';
$storefrontFile = '#^' . preg_quote($site, '#') . '/(src/(Dispatcher|Controller|View)/|src/Service/Router\.php$|tmpl/.*\.php$)#';
$menuFile = '#^' . preg_quote($site, '#') . '/tmpl/[^/]+/[^/]+\.xml$#';

foreach (array_unique($packageFiles) as $path) {
    $text = (string) file_get_contents($path);
    preg_match_all('/[A-Z][A-Z0-9_]*[A-Z0-9]/', $text, $names);
    $fromStorefront = preg_match($storefrontFile, $path) === 1;
    $fromMenu = preg_match($menuFile, $path) === 1;

    // A key written once for both kinds of method is a name of each kind it is filled in for; one that ends in an
    // underscore is a beginning of each.
    preg_match_all('/[\'"`](COM_ALFA_[A-Z0-9_]*\{KINDS?\}[A-Z0-9_{}]*)[\'"`]/', $text, $perKind);

    foreach (array_unique($perKind[1]) as $pattern) {
        foreach (MethodKind::cases() as $kind) {
            $built = $kind->textKey($pattern);

            if (str_ends_with($built, '_')) {
                $beginnings[$built] = true;
            } else {
                $names[0][] = $built;
            }
        }
    }

    foreach (array_unique($names[0]) as $name) {
        if (!$fromMenu) {
            $namedOffMenu[$name] = true;
        }

        if ($fromStorefront) {
            $storefrontOnly[$name] ??= true;
        } else {
            $storefrontOnly[$name] = false;
        }

        $named[$name] = true;
    }

    preg_match_all('/[\'"`](COM_ALFA_[A-Z0-9_]*_)[\'"`]/', $text, $found);
    $beginnings += array_fill_keys($found[1], true);
    preg_match_all('/[\'"`](_[A-Z0-9_]*[A-Z0-9])[\'"`]/', $text, $found);
    $endings += array_fill_keys($found[1], true);
    preg_match_all('/\$text_prefix\s*=\s*[\'"]([A-Z0-9_]+)[\'"]/', $text, $found);
    $textPrefixes += array_fill_keys($found[1], true);
}

/** Whether the rest of a key is made of endings the package names, one after the other. */
$builtOf = static function (string $rest) use (&$builtOf, $endings): bool {
    if ($rest === '') {
        return true;
    }

    foreach (array_keys($endings) as $ending) {
        if (str_starts_with($rest, (string) $ending) && $builtOf(substr($rest, \strlen((string) $ending)))) {
            return true;
        }
    }

    return false;
};

/** Whether a key has a reader among these names: named, or built from a name, or Joomla's, or a stored notification's. */
$read = static function (string $key, array $named) use (&$read, $beginnings, $textPrefixes, $storedKeys, $builtOf): bool {
    if (isset($named[$key]) || \in_array($key, $storedKeys, true) || $key === 'COM_ALFA_CONFIGURATION') {
        return true;
    }

    if (preg_match('/^(.+)_(0|1|MORE)$/', $key, $plural) === 1 && (isset($named[$plural[1]]) || $read($plural[1], $named))) {
        return true;
    }

    foreach (array_keys($beginnings) as $beginning) {
        if (str_starts_with($key, (string) $beginning)) {
            return true;
        }
    }

    foreach (array_keys($textPrefixes) as $prefix) {
        if (preg_match('/^' . preg_quote((string) $prefix, '/') . '_N_ITEMS_[A-Z_]+$/', $key) === 1) {
            return true;
        }
    }

    $parts = explode('_', $key);

    for ($cut = \count($parts) - 1; $cut > 1; $cut--) {
        $name = implode('_', \array_slice($parts, 0, $cut));

        if (isset($named[$name]) && $builtOf(substr($key, \strlen($name)))) {
            return true;
        }
    }

    return false;
};

$check('[DN7] the package\'s files are read', [\count($packageFiles) > 1000, \count($named) > 5000], [true, true]);
// The keys written once for both kinds of method are read for those two kinds exactly: a third kind's is read by
// nothing, so a key no reader builds still fails.
$check('[DN7] a key written for both kinds of method is read as the payment and the shipping methods\' key, never a third kind\'s', [
    $read('COM_ALFA_PAYMENT_DELETE_CONFIRM_1', $named), $read('COM_ALFA_SHIPMENT_DELETE_CONFIRM_1', $named),
    $read('COM_ALFA_PAYMENT_STATE_CONFIRM_TRASH', $named), $read('COM_ALFA_COUPON_DELETE_CONFIRM_1', $named),
    $read('COM_ALFA_API_ITEM_PAYMENTS_LIST', $named), $read('COM_ALFA_API_ITEM_COUPONS_LIST', $named),
], [true, true, true, false, true, false]);
$check('[DN7] ★ every key of the administrator\'s file, the sys file and the storefront\'s has a reader, a menu item\'s XML none of the storefront\'s', [
    'administrator' => array_values(array_filter(array_keys($adminWords), static fn (string $key): bool => !$read($key, $named))),
    'sys' => array_values(array_filter(array_keys($sysWords), static fn (string $key): bool => !$read($key, $named))),
    'storefront' => array_values(array_filter(array_keys($siteWords), static fn (string $key): bool => !$read($key, $namedOffMenu))),
], ['administrator' => [], 'sys' => [], 'storefront' => []]);

/** The keys of a file that only the storefront's own files read. */
$storefrontOnlyKeys = static fn (array $words): array => array_values(array_filter(array_keys($words), static fn (string $key): bool => ($storefrontOnly[$key] ?? false) === true));
$check(
    '[DN7] ★ the administrator\'s file and the sys file hold no key that only the storefront\'s own files read',
    ['administrator' => $storefrontOnlyKeys($adminWords), 'sys' => $storefrontOnlyKeys($sysWords)],
    ['administrator' => [], 'sys' => []],
);

echo "\ndescriptions with no example: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

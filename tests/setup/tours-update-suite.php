<?php

/**
 * THE TOURS OF LABELS AND SECTIONS, AND AN UPDATE THAT INSTALLS THEM BESIDE THE OTHERS.
 *
 * Two guided tours for the screens of Product data: Labels (com_alfa.labels) and Sections (com_alfa.pagesections),
 * written for the screens as they are: a label's text, look, places, categories, filter switch and publishing; a
 * section's title, key, placement, categories, access, publishing, text, variables and Try on a product. They are
 * files of administrator/tours like every tour, which TourSeeder makes the guided tours of the site on every
 * installation and update.
 *
 *   [TU1] ★ each tour is a tour of the component: its uid, a version, its place in the list of tours, the screens'
 *         addresses, and every step's title and text in the tours' language file.
 *   [TU2] ★ every step points at what the screen draws: the menu's entry, the form's fields by their ids, the Content
 *         tab, the editor, the Variables panel and the Try on a product button.
 *   [TU3] the words are plain: no dash, no ano teleia, no example.
 *   [TU4] ★ an update on a site that has the other tours (run by TourSeeder on SQLite): the two are created with their
 *         steps in order, the other tours are left as they are, their ids and a user's finished tour kept, Joomla's
 *         own tour untouched, nothing removed; a second run writes nothing.
 *   [TU5] a new installation creates every tour, the two among them.
 *   [TU6] ★ the stock tours say what the code does: stock is held by placed orders (the shipped reservation policy
 *         reserves at placement, and the reservations are made only by orders), never by a basket, and a hold has no
 *         expiry date; their files' versions moved, so an update rewrites them on a site that has them.
 *   [TU7] ★ every step of a tour of the component's own screens that points at a form's field (#jform_<name>) names a
 *         field the component's forms or its Options have, so no step shows centred on a field that is not there;
 *         and the Help button of each screen with a tour starts it, the Labels and the Sections screens among them.
 *
 * Joomla is not booted: the seeder runs on SQLite in memory, with the application's user and language as stand-ins;
 * the tours' files are read from the repository, or from an installed site, and copied for the run into a folder of
 * its own, which is removed at its end. Nothing is written to a shop.
 *
 *   php tests/setup/tours-update-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/tours-update-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

// Joomla's Factory::getLanguage() says it is deprecated each time the seeder dates a row.
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
define('_JEXEC', 1);

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
    fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PHP's pdo_sqlite is needed: the seeder runs on SQLite in memory.\n");
    exit(2);
}

$loader = require $docroot . '/libraries/vendor/autoload.php';
// The repository's root, or the installed component's administrator folder, which holds the tests.
$root = \dirname(__DIR__, 2);
$installed = !is_dir($root . '/administrator/src');
$admin = $installed ? $root : $root . '/administrator';
$languageFile = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.tours.ini' : $admin . '/languages/en-GB/com_alfa.tours.ini';
$loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $admin . '/src');

// The run's own folder: the tours the seeder reads, as Joomla installs them under the administrator.
$own = sys_get_temp_dir() . '/alfa-tours-update-' . getmypid() . '-' . bin2hex(random_bytes(4));
$tours = $own . '/administrator/components/com_alfa/tours';
mkdir($tours, 0700, true);
\define('JPATH_ADMINISTRATOR', $own . '/administrator');
\define('JPATH_PLUGINS', $own . '/plugins');

use Alfa\Component\Alfa\Administrator\Setup\TourSeeder;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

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
$try = static function (callable $read): mixed {
    try {
        return $read();
    } catch (\Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    }
};

echo "The tours of Labels and Sections, and an update that installs them\n" . str_repeat('=', 70) . "\n";

$files = glob($admin . '/tours/*.json') ?: [];
$read = static fn (string $file): array => (array) json_decode((string) file_get_contents($file), true);
$all = array_combine(array_map('basename', $files), array_map($read, $files));
$new = ['labels.json' => 'com_alfa.labels', 'page-sections.json' => 'com_alfa.pagesections'];
$words = (array) parse_ini_file($languageFile, false, INI_SCANNER_RAW);

// ── TU1 ─────────────────────────────────────────────────────────────────────
echo "TU1 two tours of the component\n";
$orderings = array_map(static fn (array $tour): int => (int) ($tour['ordering'] ?? 0), $all);
$heads = [];

foreach ($new as $file => $uid) {
    $tour = $all[$file] ?? [];
    $keys = [(string) ($tour['title'] ?? ''), (string) ($tour['description'] ?? '')];

    foreach ((array) ($tour['steps'] ?? []) as $step) {
        $keys[] = (string) ($step['title'] ?? '');
        $keys[] = (string) ($step['description'] ?? '');
    }

    $heads[$file] = [
        $tour['uid'] ?? null,
        \is_int($tour['version'] ?? null) && $tour['version'] >= 1,
        $tour['extensions'] ?? null,
        \count(array_keys($orderings, $orderings[$file] ?? -1, true)) === 1 && ($orderings[$file] ?? 0) > $orderings['manufacturers.json'] && ($orderings[$file] ?? 0) < $orderings['currencies.json'],
        array_values(array_unique(array_map(static fn (array $step): string => (string) preg_replace('/&layout=edit$/', '', (string) ($step['url'] ?? '')), (array) ($tour['steps'] ?? [])))),
        array_values(array_filter($keys, static fn (string $key): bool => trim((string) ($words[$key] ?? '')) === '')),
    ];
}

$check('[TU1] ★ each is the component\'s tour of its screen, after Manufacturers in the list, its steps on the list and on the form, every word in the tours\' language file', $heads, [
    'labels.json' => ['com_alfa.labels', true, ['com_alfa'], true, ['administrator/index.php?option=com_alfa&view=labels', 'administrator/index.php?option=com_alfa&view=label'], []],
    'page-sections.json' => ['com_alfa.pagesections', true, ['com_alfa'], true, ['administrator/index.php?option=com_alfa&view=pagesections', 'administrator/index.php?option=com_alfa&view=pagesection'], []],
]);

// ── TU2 ─────────────────────────────────────────────────────────────────────
echo "TU2 every step points at what the screen draws\n";
$text = static fn (string $file): string => is_file($admin . '/' . $file) ? (string) file_get_contents($admin . '/' . $file) : '';
$menu = $text('menu.xml');
$forms = ['label' => $text('forms/label.xml') . $text('forms/label_look.xml'), 'pagesection' => $text('forms/pagesection.xml')];
$templates = ['label' => $text('tmpl/label/edit.php'), 'pagesection' => $text('tmpl/pagesection/edit.php')];
$drawn = static function (string $target, string $screen) use ($menu, $forms, $templates, $text): bool {
    if ($target === '' || $target === '.button-new' || $target === '#toolbar') {
        return true;
    }

    if (preg_match('/view=(\w+)"\]$/', $target, $view) === 1) {
        return str_contains($menu, 'view="' . $view[1] . '"');
    }

    if (preg_match('/^\.control-group:not\(\.hidden\):has\(\[id\^="jform_(\w+)_"\]\)$/', $target, $field) === 1) {
        return preg_match('/name="' . $field[1] . '"[^>]*type="Multilingual/s', $forms[$screen]) === 1 || preg_match('/name="' . $field[1] . '" type="Multilingual/', $forms[$screen]) === 1;
    }

    if (preg_match('/^\.control-group:not\(\.hidden\):has\(#jform_(\w+)\), #jform_\1$/', $target, $field) === 1) {
        return str_contains($forms[$screen], 'name="' . $field[1] . '"') && str_contains($templates[$screen], "renderField('" . $field[1] . "')");
    }

    return match ($target) {
        'joomla-tab#myTab button[aria-controls="content"]' => str_contains($templates[$screen], "'myTab', 'content'"),
        'joomla-tab[id^="mlEditor_jform_body"], .tox-tinymce, joomla-editor-none' => preg_match('/name="body"\s+type="MultilingualEditor"/', $forms[$screen]) === 1
            && str_contains($text('src/Field/MultilingualEditorField.php'), "'mlEditor_' . \$this->id"),
        '.alfa-section-panel' => str_contains($forms[$screen], 'parentclass="alfa-section-panel"'),
        '[data-section-trial-open]' => str_contains($text('layouts/pagesection/try_open.php'), 'data-section-trial-open'),
        default => false,
    };
};
$missing = [];

foreach ($new as $file => $uid) {
    foreach ((array) ($all[$file]['steps'] ?? []) as $index => $step) {
        $screen = str_contains((string) ($step['url'] ?? ''), 'view=pagesection') ? 'pagesection' : 'label';

        if (!$drawn((string) ($step['target'] ?? ''), $screen)) {
            $missing[] = $file . ' step ' . ($index + 1) . ': ' . ($step['target'] ?? '');
        }
    }
}

$check('[TU2] ★ the menu\'s entries, the forms\' fields drawn by the edit screens, the Content tab, the editor, the Variables panel and the Try button', $missing, []);
$check('[TU2] the label\'s tour speaks of its categories, the section\'s of its categories and its text', [
    array_values(array_map(static fn (array $step): string => (string) $step['target'], array_filter((array) ($all['labels.json']['steps'] ?? []), static fn (array $step): bool => str_contains((string) $step['target'], 'categories')))),
    array_values(array_map(static fn (array $step): string => (string) $step['target'], array_filter((array) ($all['page-sections.json']['steps'] ?? []), static fn (array $step): bool => str_contains((string) $step['target'], 'categories') || str_contains((string) $step['target'], 'body')))),
], [
    ['.control-group:not(.hidden):has(#jform_categories), #jform_categories'],
    ['.control-group:not(.hidden):has(#jform_categories), #jform_categories', 'joomla-tab[id^="mlEditor_jform_body"], .tox-tinymce, joomla-editor-none'],
]);

// ── TU3 ─────────────────────────────────────────────────────────────────────
echo "TU3 the words\n";
$ours = array_filter($words, static fn (string $key): bool => str_starts_with($key, 'COM_ALFA_GUIDEDTOUR_LABELS_') || str_starts_with($key, 'COM_ALFA_GUIDEDTOUR_PAGESECTIONS_'), ARRAY_FILTER_USE_KEY);
$check('[TU3] plain: no dash, no ano teleia, no example', [
    \count($ours) >= 40,
    array_keys(array_filter($ours, static fn (string $words): bool => preg_match('/\x{2014}|\x{2013}|--|\x{0387}|e\.g\.|for example|such as|for instance/iu', $words) === 1)),
], [true, []]);

// ── TU4 ─────────────────────────────────────────────────────────────────────
echo "TU4 an update on a site that has the other tours\n";
$lite = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
$container = new \Joomla\DI\Container();
$container->share(DatabaseInterface::class, $lite);
$container->share('DatabaseDriver', $lite);
Factory::$container = $container;
// The application's user and the language Joomla dates the rows in: Joomla's own classes, made without their
// constructors, which would read a site.
$user = (new \ReflectionClass(\Joomla\CMS\User\User::class))->newInstanceWithoutConstructor();
$user->id = 42;
$application = (new \ReflectionClass(\Joomla\CMS\Application\AdministratorApplication::class))->newInstanceWithoutConstructor();
$application->loadIdentity($user);
Factory::$application = $application;
$language = (new \ReflectionClass(\Joomla\CMS\Language\Language::class))->newInstanceWithoutConstructor();
(new \ReflectionProperty(\Joomla\Language\Language::class, 'metadata'))->setValue($language, ['tag' => 'en-GB']);
Factory::$language = $language;

foreach ([
    'CREATE TABLE `x_guidedtours` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `uid` TEXT, `title` TEXT, `description` TEXT, `extensions` TEXT, `url` TEXT,'
    . ' `autostart` INTEGER, `ordering` INTEGER, `published` INTEGER, `language` TEXT, `note` TEXT, `access` INTEGER, `created` TEXT, `created_by` INTEGER,'
    . ' `modified` TEXT, `modified_by` INTEGER)',
    'CREATE TABLE `x_guidedtour_steps` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `tour_id` INTEGER, `title` TEXT, `description` TEXT, `position` TEXT,'
    . ' `target` TEXT, `type` INTEGER, `interactive_type` INTEGER, `url` TEXT, `params` TEXT, `published` INTEGER, `ordering` INTEGER, `created` TEXT,'
    . ' `created_by` INTEGER, `modified` TEXT, `modified_by` INTEGER, `language` TEXT, `note` TEXT)',
    'CREATE TABLE `x_user_profiles` (`user_id` INTEGER, `profile_key` TEXT, `profile_value` TEXT, `ordering` INTEGER)',
    // Joomla's own tour, which no seeding of Alfa's touches.
    "INSERT INTO `x_guidedtours` (`uid`, `title`, `note`, `published`) VALUES ('joomla-welcome', 'COM_GUIDEDTOURS_TOUR_WELCOME_TOUR_TITLE', '', 1)",
] as $statement) {
    $lite->setQuery($statement)->execute();
}

$stored = static fn (): array => array_column($lite->setQuery('SELECT `uid`, `id` FROM `x_guidedtours` ORDER BY `id`')->loadAssocList() ?: [], 'id', 'uid');
$stepsOf = static fn (string $uid): array => $lite->setQuery(
    'SELECT `s`.`title` FROM `x_guidedtour_steps` AS `s` INNER JOIN `x_guidedtours` AS `t` ON `t`.`id` = `s`.`tour_id` WHERE `t`.`uid` = '
    . $lite->quote($uid) . ' ORDER BY `s`.`ordering`',
)->loadColumn() ?: [];
$copy = static function (array $names) use ($admin, $tours): void {
    foreach ($names as $name) {
        copy($admin . '/tours/' . $name, $tours . '/' . $name);
    }
};

// The site before the update: every tour but the two, seeded by the seeder as an earlier installation did, and a user
// who finished the Manufacturers tour.
$others = array_values(array_diff(array_keys($all), array_keys($new)));
$copy($others);
$before = $try(static fn (): array => TourSeeder::seedAll());
$idsBefore = $stored();
$manufacturers = (int) ($idsBefore['com_alfa.manufacturers'] ?? 0);
$lite->setQuery("INSERT INTO `x_user_profiles` VALUES (42, 'guidedtour.id.{$manufacturers}', 'completed', 0)")->execute();

// The update ships the two files with the others.
$copy(array_keys($new));
$update = $try(static fn (): array => TourSeeder::seedAll());
$idsAfter = $stored();
$check('[TU4] ★ the site had every other tour, and Joomla\'s', [\is_array($before) ? [\count($before['seeded']), $before['errors']] : $before, isset($idsBefore['joomla-welcome'])], [[\count($others), []], true]);
$check('[TU4] ★ the update creates the two, leaves the others as they are, removes nothing, with no error', \is_array($update) ? [
    $update['seeded'], \count($update['skipped']), $update['removed'], $update['errors'],
] : $update, [array_values($new), \count($others), [], []]);
$check('[TU4] ★ the others keep their ids, and the user who finished Manufacturers still has it finished; Joomla\'s tour is untouched', [
    array_intersect_key($idsAfter, $idsBefore) === $idsBefore,
    $lite->setQuery("SELECT `profile_value` FROM `x_user_profiles` WHERE `profile_key` = 'guidedtour.id.{$manufacturers}'")->loadResult(),
    $lite->setQuery("SELECT `title` FROM `x_guidedtours` WHERE `uid` = 'joomla-welcome'")->loadResult(),
], [true, 'completed', 'COM_GUIDEDTOURS_TOUR_WELCOME_TOUR_TITLE']);
$check('[TU4] ★ each new tour holds its steps in the file\'s order, under its title, in its place in the list', [
    $stepsOf('com_alfa.labels') === array_column((array) ($all['labels.json']['steps'] ?? []), 'title'),
    $stepsOf('com_alfa.pagesections') === array_column((array) ($all['page-sections.json']['steps'] ?? []), 'title'),
    $lite->setQuery("SELECT `title`, `ordering`, `published` FROM `x_guidedtours` WHERE `uid` IN ('com_alfa.labels', 'com_alfa.pagesections') ORDER BY `ordering`")->loadRowList(),
], [true, true, [
    [$all['labels.json']['title'] ?? '', (int) ($all['labels.json']['ordering'] ?? 0), 1],
    [$all['page-sections.json']['title'] ?? '', (int) ($all['page-sections.json']['ordering'] ?? 0), 1],
]]);
$again = $try(static fn (): array => TourSeeder::seedAll());
$check('[TU4] a second run writes nothing', \is_array($again) ? [$again['seeded'], $again['removed'], $again['errors']] : $again, [[], [], []]);

// ── TU5 ─────────────────────────────────────────────────────────────────────
echo "TU5 a new installation\n";
$lite->setQuery('DELETE FROM `x_guidedtour_steps`')->execute();
$lite->setQuery("DELETE FROM `x_guidedtours` WHERE `uid` <> 'joomla-welcome'")->execute();
$fresh = $try(static fn (): array => TourSeeder::seedAll());
$check('[TU5] a new installation creates every tour, the two among them', \is_array($fresh) ? [
    \count($fresh['seeded']), \in_array('com_alfa.labels', $fresh['seeded'], true), \in_array('com_alfa.pagesections', $fresh['seeded'], true), $fresh['errors'],
] : $fresh, [\count($all), true, true, []]);

// ── TU6 ─────────────────────────────────────────────────────────────────────
echo "TU6 the stock tours say what the code does\n";
$stockWords = array_filter($words, static fn (string $key): bool => str_starts_with($key, 'COM_ALFA_GUIDEDTOUR_STOCK_RESERVATIONS_') || $key === 'COM_ALFA_GUIDEDTOUR_STOCK_MOVEMENTS_STEP_5_DESC', ARRAY_FILTER_USE_KEY);
$policy = is_file($admin . '/src/Service/Inventory/DefaultReservationPolicy.php') ? (string) file_get_contents($admin . '/src/Service/Inventory/DefaultReservationPolicy.php') : '';
$reservations = is_file(\dirname($admin) . '/api/src/Controller/ReservationsController.php') ? (string) file_get_contents(\dirname($admin) . '/api/src/Controller/ReservationsController.php') : '';
$check('[TU6] ★ the code: an order reserves at placement, and only orders make and release reservations', [
    preg_match('/function shouldReserve\(object \$order\): bool\s*\{\s*return true;/', $policy) === 1,
    $reservations === '' || str_contains($reservations, 'Reservations are made and let go by the orders they hold stock for'),
], [true, true]);
$check('[TU6] ★ the stock tours speak of placed orders, never of a basket holding stock or of a hold that expires', [
    array_keys(array_filter($stockWords, static fn (string $text): bool => preg_match('/basket|cart\b|expires|expiry is|abandoned/i', $text) === 1)),
    str_contains($stockWords['COM_ALFA_GUIDEDTOUR_STOCK_RESERVATIONS_STEP_3_DESC'] ?? '', 'placed'),
    str_contains($stockWords['COM_ALFA_GUIDEDTOUR_STOCK_RESERVATIONS_STEP_4_DESC'] ?? '', 'no expiry date'),
    [(int) ($all['stock-reservations.json']['version'] ?? 0) >= 5, (int) ($all['stock-movements.json']['version'] ?? 0) >= 5],
], [[], true, true, [true, true]]);

// ── TU7 ─────────────────────────────────────────────────────────────────────
echo "TU7 every field a tour points at is there, and the Help button starts each screen's tour\n";
$formXml = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), array_merge(glob($admin . '/forms/*.xml') ?: [], [$admin . '/config.xml'])));
// The ids a field draws beside its own: <its id>_<part>, as a field class of the component writes it.
$fieldCode = implode("\n", array_map(static fn (string $file): string => (string) file_get_contents($file), glob($admin . '/src/Field/*.php') ?: []));
preg_match_all('/\$this->id \. \'_([a-z0-9_]+)/', $fieldCode, $drawnParts);
$isField = static function (string $name) use ($formXml, $drawnParts): bool {
    if (str_contains($formXml, 'name="' . $name . '"')) {
        return true;
    }

    foreach (array_unique($drawnParts[1]) as $part) {
        if (str_ends_with($name, '_' . $part) && str_contains($formXml, 'name="' . substr($name, 0, -\strlen('_' . $part)) . '"')) {
            return true;
        }
    }

    return false;
};
$absent = [];

foreach ($all as $file => $tour) {
    foreach ((array) ($tour['steps'] ?? []) as $index => $step) {
        $url = (string) ($step['url'] ?? '');

        if (!str_contains($url, 'option=com_alfa') && !str_contains($url, 'component=com_alfa')) {
            continue;
        }

        preg_match_all('/#jform_([A-Za-z0-9_]+)/', (string) ($step['target'] ?? ''), $fields);

        foreach (array_unique($fields[1]) as $field) {
            if (!$isField($field)) {
                $absent[] = $file . ' step ' . ($index + 1) . ': #jform_' . $field;
            }
        }
    }
}

$check('[TU7] ★ every field a step of the component\'s screens points at is a field of its forms or its Options', $absent, []);
$viewTours = (array) (new \ReflectionClassConstant(\Alfa\Component\Alfa\Administrator\Helper\TourHelper::class, 'VIEW_TOURS'))->getValue();
$uids = array_map(static fn (array $tour): string => (string) ($tour['uid'] ?? ''), $all);
$check('[TU7] ★ the Help button of each mapped screen starts a tour that ships, the Labels and the Sections screens\' their own', [
    array_values(array_diff($viewTours, $uids)),
    [$viewTours['labels'] ?? null, $viewTours['pagesections'] ?? null],
], [[], ['com_alfa.labels', 'com_alfa.pagesections']]);

// The run's own folder goes.
foreach (glob($tours . '/*.json') ?: [] as $file) {
    unlink($file);
}

foreach ([$tours, \dirname($tours), \dirname($tours, 2), \dirname($tours, 3), $own] as $folder) {
    @rmdir($folder);
}

echo "\ntours update: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

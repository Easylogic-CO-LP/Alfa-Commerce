<?php

/**
 * A SUITE MAKES, LOADS, ORDERS AND DELETES PLACES IN ITS OWN COPIES OF THE PLACES.
 * tests/harness/HeldPlaces.php holds the places' tables, and what a place's save or delete writes or locks beside them,
 * in this process's copies (ProcessSeam): suites wrote places inside a transaction rolled back after, and the shop's
 * own tables held the run's places and their locks while it ran.
 *   [HP1] ★ from a site's listing it holds the places, their names in each language and their order, and beside them
 *         Joomla's action log and the place scopes of the discounts, the taxes and the methods, of the site's prefix
 *         alone, and nothing else
 *   [HP2] ★ every table the places' code names is held, or left to the shop with its reason (LEFT), and every table
 *         left is one the code names; the place scopes the scope guard locks for a place and the ones a delete empties
 *         are held
 *   [HP3]   holding the places holds what the shop derives from them: the group sets, the price contexts and the index
 *
 * The code and a listing are read; no database is reached.
 *
 *   php tests/setup/held-places-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/held-places-suite.php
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
    $options[$name] = $value;
}

$repository = \dirname(__DIR__, 2);
$installed = !is_dir($repository . '/administrator/src');

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
    // The installed component's classes, as Joomla's namespace map names them: no application is made here to load it.
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', JPATH_ADMINISTRATOR . '/components/com_alfa/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', JPATH_SITE . '/components/com_alfa/src');
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $repository . '/administrator/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $repository . '/site/src');
}

require_once \dirname(__DIR__) . '/harness/HeldPlaces.php';

use Alfa\Component\Alfa\Administrator\Service\Catalog\RuleScopeGuard;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Places of a suite's own, in its own copies of the places\n" . str_repeat('=', 70) . "\n";
$held = static fn (array $tables): array => HeldPlaces::tables(listed: array_map(static fn (string $t): string => 'jos_' . $t, $tables), prefix: 'jos_');

// ── HP1 ─────────────────────────────────────────────────────────────────────
echo "HP1 what a listing gives\n";
$listing = [
    'jos_alfa_places', 'jos_alfa_places_en_gb', 'jos_alfa_places_el_gr', 'jos_alfa_places_tree', 'jos_action_logs',
    'jos_alfa_discount_places', 'jos_alfa_tax_places', 'jos_alfa_payment_places', 'jos_alfa_shipment_places',
    // Not the places': another record that begins alike, the addresses, the rules and the methods themselves, Joomla's.
    'jos_alfa_placesx', 'jos_alfa_user_info', 'jos_alfa_orders', 'jos_alfa_discounts', 'jos_alfa_payments', 'jos_alfa_shipments',
    'jos_alfa_discount_categories', 'jos_users', 'jos_action_logs_users', 'jos_alfa_currencies',
    // Another site's tables in the same database.
    'abc_alfa_places', 'abc_action_logs',
];
$check('[HP1] ★ the places, their names and their order, Joomla\'s action log and the place scopes, of the site\'s prefix alone, sorted; nothing else', HeldPlaces::tables(listed: $listing, prefix: 'jos_'), [
    'action_logs', 'alfa_discount_places', 'alfa_payment_places', 'alfa_places', 'alfa_places_el_gr', 'alfa_places_en_gb',
    'alfa_places_tree', 'alfa_shipment_places', 'alfa_tax_places',
]);

// ── HP2 ─────────────────────────────────────────────────────────────────────
echo "HP2 every table the places' code names\n";
$administrator = $installed ? \dirname(__DIR__, 2) . '/src' : $repository . '/administrator/src';
$site = $installed ? JPATH_SITE . '/components/com_alfa/src' : $repository . '/site/src';
$sources = [
    $administrator . '/Model/PlaceModel.php', $administrator . '/Model/PlacesModel.php', $administrator . '/Table/PlaceTable.php',
    ...(glob($administrator . '/Service/Place/*.php') ?: []), ...(glob($site . '/Service/Place/*.php') ?: []),
];
$named = [];

foreach ($sources as $file) {
    preg_match_all("/'#__([a-z0-9_]+)'/", (string) file_get_contents($file), $found);

    foreach ($found[1] as $table) {
        // A stem a language suffix is added to ('#__alfa_places_') is not a table.
        if (!str_ends_with($table, '_')) {
            $named[$table] = true;
        }
    }
}

ksort($named);
$named = array_keys($named);
$check('[HP2] ★ every table the places\' code names is held or left with its reason (' . \count($named) . ' named in ' . \count($sources) . ' files)',
    array_values(array_diff($named, $held($named), array_keys(HeldPlaces::LEFT))), []);
$check('[HP2] ★ every table left is one the places\' code names, and none is held too', [
    array_values(array_diff(array_keys(HeldPlaces::LEFT), $named)),
    array_values(array_intersect(array_keys(HeldPlaces::LEFT), $held(array_keys(HeldPlaces::LEFT)))),
], [[], []]);
$axes = (new \ReflectionClassConstant(RuleScopeGuard::class, 'AXES'))->getValue();
$locked = array_map(static fn (array $pivot): string => substr($pivot[0], 3), array_values($axes[RuleScopeGuard::AXIS_PLACE]['pivots'] ?? []));
preg_match('/foreach \(\[([^\]]*_places[^\]]*)\] as \$pivotTable\)/', (string) file_get_contents($administrator . '/Model/PlaceModel.php'), $emptied);
preg_match_all("/'#__([a-z_]+)'/", $emptied[1] ?? '', $emptiedTables);
$check('[HP2] ★ the place scopes the scope guard locks for a place, and those a delete empties, are held', [
    \count($locked), \count($emptiedTables[1]),
    array_values(array_diff([...$locked, ...$emptiedTables[1]], $held([...$locked, ...$emptiedTables[1]]))),
], [4, 4, []]);

// ── HP3 ─────────────────────────────────────────────────────────────────────
echo "HP3 what the shop derives from the places\n";
$check('[HP3] holding the places holds the group sets, the price contexts and the index with them', array_values(array_diff(
    ['alfa_price_group_sets', 'alfa_price_contexts', 'alfa_items_price_index', 'alfa_items_price_index_discounts'],
    ProcessSeam::copies(HeldPlaces::tables(listed: ['jos_alfa_places'], prefix: 'jos_')),
)), []);

echo "\nheld places: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

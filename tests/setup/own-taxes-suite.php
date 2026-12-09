<?php

/**
 * A RUN'S TAXES ARE ITS OWN, IN ITS OWN PROCESS.
 *
 * tests/harness/OwnTaxes.php holds the tax table, its names and its scope tables in this process's copies and writes the
 * run's taxes there. This suite proves what a tax of the run's own is, as the pricing reads it.
 *
 *   [OT1] ★ make() holds the tax table, its name tables and its scope tables in this process's copies, with the price
 *         index the shop derives from them (ProcessSeam::DERIVATIONS); a tax is of the run's range with its value,
 *         behavior and state, named in every language table, the categories it names or the 0 row, the 0 row of every
 *         other scope it writes; none of it is in the shop's tables
 *   [OT2] ★ as the pricing loads a product's taxes (PriceDataLoader), after it loaded them once before the taxes were
 *         made: a tax that names no category reaches the product, one that names the product's category reaches it,
 *         one that names a category no product is in and an unpublished one do not
 *   [OT3] a tax the kit cannot write is refused before anything is written: an empty name, an empty list of
 *         categories, a category that is not an id
 *   [OT4] no shop row changed and none of the run's reached the shop (ProcessSeam::untouched())
 *
 * Run from the site root: php administrator/components/com_alfa/tests/setup/own-taxes-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnTaxes.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
// The shop's tables as committed, never a copy this process holds.
$oracle = BackgroundTables::second();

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

echo "A run's taxes are its own\n" . str_repeat('=', 70) . "\n";

$run = 'OT' . strtoupper(bin2hex(random_bytes(3)));
// A published product of the shop's and one of its categories, read only: the run's taxes are matched to it in the
// copies. A category no product is in: one above every category the shop has.
[$item, $category] = array_map('intval', $db->setQuery(
    "SELECT ic.item_id, ic.category_id FROM `{$p}alfa_items_categories` ic JOIN `{$p}alfa_items` i ON i.id = ic.item_id WHERE i.state = 1 ORDER BY ic.item_id, ic.category_id",
    0,
    1,
)->loadRow() ?: [0, 0]);
$ghost = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_categories`")->loadResult();
// The product's taxes as the pricing loads them for the anonymous visitor with no place: their ids, new to the run's.
$context = PriceContext::forIndex(currencyId: Currency::getDefault()->getId(), placeId: 0, usergroupId: 0);
$taxesOf = static function () use ($item, $context): array {
    $ids = array_values(array_unique(array_map(static fn (object $tax): int => (int) $tax->id, (new PriceDataLoader())->loadBatch([$item], $context)->getTaxesFor($item))));
    sort($ids);

    return $ids;
};
// Loaded once before the taxes are made: the loader keeps what it loaded, and make() must have it read again.
$shopTaxes = $item > 0 ? $taxesOf() : [];

$every = OwnTaxes::make($db, name: $run . ' every', value: 13.0, behavior: 1);
$here = $category > 0 ? OwnTaxes::make($db, name: $run . ' here', value: 6.5, behavior: 2, categories: [$category]) : 0;
$elsewhere = OwnTaxes::make($db, name: $run . ' elsewhere', value: 24.0, behavior: 0, categories: [$ghost]);
$off = OwnTaxes::make($db, name: $run . ' off', value: 17.0, behavior: 1, state: 0);
$ours = array_values(array_filter([$every, $here, $elsewhere, $off]));

// [OT1]
$names = array_keys(ProcessSeam::languageTables($db, 'alfa_taxes'));
$scopes = ['alfa_tax_categories' => 'category_id', 'alfa_tax_manufacturers' => 'manufacturer_id', 'alfa_tax_places' => 'place_id',
    'alfa_tax_usergroups' => 'usergroup_id', 'alfa_tax_users' => 'user_id'];
$held = ['alfa_taxes', ...$names, ...array_keys($scopes), 'alfa_price_contexts', 'alfa_items_price_index'];
$base = ProcessSeam::base();
$row = static fn (int $tax): array => array_values(array_map('strval', $db->setQuery("SELECT value, behavior, state FROM `{$p}alfa_taxes` WHERE id = {$tax}")->loadRow() ?: []));
$named = static fn (int $tax): array => array_map(
    static fn (string $table): string => (string) $db->setQuery('SELECT name FROM ' . $db->quoteName($p . $table) . " WHERE id_tax = {$tax}")->loadResult(),
    $names,
);
$scopeOf = static function (int $tax) use ($db, $p, $scopes): array {
    $out = [];

    foreach ($scopes + ['alfa_tax_items' => 'item_id'] as $table => $column) {
        $out[$table] = array_map('intval', $db->setQuery("SELECT {$column} FROM `{$p}{$table}` WHERE tax_id = {$tax} ORDER BY {$column}")->loadColumn() ?: []);
    }

    return $out;
};
$everyOne = ['alfa_tax_categories' => [0], 'alfa_tax_manufacturers' => [0], 'alfa_tax_places' => [0], 'alfa_tax_usergroups' => [0], 'alfa_tax_users' => [0], 'alfa_tax_items' => []];
$inShop = 0;

foreach (['alfa_taxes', ...array_keys($scopes), 'alfa_tax_items'] as $table) {
    $key = $table === 'alfa_taxes' ? 'id' : 'tax_id';
    $inShop += (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$key} IN (" . implode(',', $ours) . ')')->loadResult();
}

foreach ($names as $table) {
    $inShop += (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($p . $table) . ' WHERE id_tax IN (' . implode(',', $ours) . ')')->loadResult();
}

$check('[OT1] ★ the tax table, its name tables, its scope tables and the price index are this process\'s copies; the run\'s taxes are of its range', [
    array_values(array_filter($held, static fn (string $table): bool => !ProcessSeam::holds($table))), array_values(array_filter($ours, static fn (int $tax): bool => $tax <= $base)),
], [[], []]);
$check('[OT1] ★ a tax\'s value, behavior and state, its name in every language table, and its scope: the 0 row of each, or the categories it names; no product row', [
    $row($every), $row($elsewhere), $row($off), $named($every), $scopeOf($every), $scopeOf($elsewhere)['alfa_tax_categories'], $scopeOf($off),
], [
    ['13.000', '1', '1'], ['24.000', '0', '1'], ['17.000', '1', '0'], array_fill(0, \count($names), $run . ' every'), $everyOne, [$ghost], $everyOne,
]);
$check('[OT1] none of the run\'s taxes, names or scope rows is in the shop\'s tables', $inShop, 0);

// [OT2]
if ($item > 0) {
    $check('[OT2] ★ loaded again after make(): the tax of every category and the one of the product\'s category reach the product; the one of a category no product is in and the unpublished one do not', [
        array_values(array_diff($taxesOf(), $shopTaxes)), $scopeOf($here)['alfa_tax_categories'],
    ], [[$every, $here], [$category]]);
} else {
    echo "  note [OT2] the shop holds no published product in a category: the pricing is not asked\n";
}

// [OT3]
$taxes = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_taxes`")->loadResult();
$refusal = static function (callable $write) use ($taxes): string {
    $before = $taxes();

    try {
        $write();

        return 'written';
    } catch (\InvalidArgumentException) {
        return $taxes() === $before ? 'refused' : 'refused after a row was written';
    }
};
$check('[OT3] refused before anything is written: an empty name, an empty list of categories, a category that is not an id', [
    $refusal(static fn () => OwnTaxes::make($db, name: ' ', value: 1.0, behavior: 1)),
    $refusal(static fn () => OwnTaxes::make($db, name: $run . ' x', value: 1.0, behavior: 1, categories: [])),
    $refusal(static fn () => OwnTaxes::make($db, name: $run . ' x', value: 1.0, behavior: 1, categories: [0])),
], ['refused', 'refused', 'refused']);

// [OT4]
$check('[OT4] no shop row changed and none of the run\'s reached the shop', ProcessSeam::untouched(), []);

echo "\nown taxes: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * A change another person makes while a run runs is named as theirs, and the run's own leak never passes for one.
 *
 * The shared base reads the tables a run writes before and after it (tests/harness/ShopChanges.php) and judges every
 * row that changed: another person's change is an ENV line naming the product, the user and the time, anything else a
 * failure. This suite proves the judgement on rows made by hand, with no database:
 *
 *   SC1  a real user's stock edit inside the run's window (the movement and the product's row name them) is theirs,
 *        named with the user and the latest time
 *   SC2  a change by user 0 (the command line, as a run writes) is the run's
 *   SC3  a change by a user the run acted as (actedAs(), or the identity the application holds) is the run's
 *   SC4  a change on a record the run made (its product, by FixtureIds) is the run's, whoever is named on it
 *   SC5  a removed row, alone or beside a person's change on the same product, and a row that names nobody (a stock
 *        row alone), are the run's
 *   SC6  a change by a user made while the run ran is the run's
 *   SC7  a name dated before the run's window explains nothing: the change is the run's
 *   SC8  a person's change and the run's own on one product: the product counts against the run, so a leak cannot hide
 *        behind a person's edit
 *
 *   php tests/setup/shop-changes-suite.php joomla=<docroot>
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

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

require_once __DIR__ . '/../harness/ShopChanges.php';

use Joomla\CMS\Factory;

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

// A census opened at 15:00 on a shop whose users were 7, 42 and 812; its verdict on a group of rows, by its own rule.
$since = '2026-12-09 15:00:00';
$person = static function (array $rows, array $known = [7 => true, 42 => true, 812 => true]) use ($since): ?array {
    $census = (new ReflectionClass(ShopChanges::class))->newInstanceWithoutConstructor();

    foreach (['since' => $since, 'rows' => false, 'known' => $known] as $property => $value) {
        (new ReflectionProperty(ShopChanges::class, $property))->setValue($census, $value);
    }

    return (new ReflectionMethod(ShopChanges::class, 'person'))->invoke($census, $rows);
};

$movement = static fn (int $user, string $time, int $item = 149764): array => [
    'alfa_inventory_movements', 9001, 'added',
    ['id' => 9001, 'item_id' => $item, 'combination_id' => null, 'location_id' => 3, 'qty_change' => '-2.0000', 'source_type' => 'admin', 'created_by' => $user, 'created' => $time],
];
$product = static fn (int $user, string $time, int $item = 149764): array => [
    'alfa_items', $item, 'changed',
    ['id' => $item, 'sku' => 'SHOP-1', 'stock' => '8.0000', 'modified_by' => $user, 'modified' => $time, 'created_by' => 7, 'created' => '2026-01-02 10:00:00'],
];
$stock = static fn (int $item = 149764): array => [
    'alfa_inventory_stock', 77, 'changed', ['id' => 77, 'item_id' => $item, 'location_id' => 3, 'quantity' => '8.0000', 'created' => '2026-01-02 10:00:00', 'modified' => '2026-12-09 15:39:10'],
];

echo "SC1 another person's change\n";
$check('[SC1] ★ a real user\'s stock edit inside the window: the product\'s change is theirs, named with the user and the latest time',
    $person([$movement(812, '2026-12-09 15:39:10'), $product(812, '2026-12-09 15:39:11'), $stock()]), [812, '2026-12-09 15:39:11']);

echo "SC2 to SC8 what stays the run's\n";
// Even on a shop whose users table held a row 0, user 0 is the command line's.
$check('[SC2] ★ a change by user 0, as a command-line run writes, is the run\'s',
    $person([$movement(0, '2026-12-09 15:39:10'), $stock()], [0 => true, 7 => true, 42 => true, 812 => true]), null);

ShopChanges::actedAs(42);
$check('[SC3] ★ a change by a user the run acted as is the run\'s', $person([$movement(42, '2026-12-09 15:39:10')]), null);
Factory::$application = new class () {
    public function getIdentity(): object
    {
        return (object) ['id' => 812];
    }
};
$check('[SC3] ★ a change by the user the application acts as is the run\'s', $person([$movement(812, '2026-12-09 15:39:10')]), null);
Factory::$application = null;

FixtureIds::record('alfa_items', 5551);
$check('[SC4] ★ a change on a product the run made is the run\'s, though a real user is named on it',
    $person([$movement(812, '2026-12-09 15:39:10', 5551)]), null);

$check('[SC5] ★ a removed row is the run\'s', $person([['alfa_inventory_movements', 9002, 'removed', null]]), null);
$check('[SC5] ★ a removed row beside a person\'s change on one product: the product is the run\'s',
    $person([$movement(812, '2026-12-09 15:39:10'), ['alfa_inventory_stock', 78, 'removed', null]]), null);
$check('[SC5] ★ a stock row that names nobody, alone, is the run\'s', $person([$stock()]), null);
$check('[SC6] ★ a change by a user made while the run ran is the run\'s', $person([$movement(9300, '2026-12-09 15:39:10')]), null);
$check('[SC7] ★ a name dated before the window explains nothing: the change is the run\'s',
    $person([$product(812, '2026-12-09 14:59:59'), $stock()]), null);
$check('[SC8] ★ a person\'s edit and the run\'s own movement on one product: the product counts against the run',
    $person([$movement(812, '2026-12-09 15:39:10'), ['alfa_inventory_movements', 9003, 'added', ['id' => 9003, 'item_id' => 149764, 'created_by' => 0, 'created' => '2026-12-09 15:40:00']]]), null);

echo "\nshop changes: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

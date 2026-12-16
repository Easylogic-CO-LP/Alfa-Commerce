<?php

/**
 * AN ALIAS THAT IS A NUMBER OPENS ITS OWN RECORD, AND NOT THE ONE THAT HAS THAT NUMBER.
 *
 * The links name a record with no alias by its number, so the router reads a number in an address as one. But a product
 * called 501 has the alias 501, and where a category or a product had the number 501 its address opened that one. An
 * alias is asked before a number, over every kind of record the place may name: a category of the one the path has
 * reached, then a product; in the manufacturers, a manufacturer.
 *
 *   [AN1] ★ a category, a product and a manufacturer whose alias is another's number, beside that one, of the same kind
 *         and of another: the link of each opens it, without a language in the address and with one; a product's opens
 *         it on the path of a category it is not in too, as any alias of a product does.
 *   [AN2] an address by number, no alias being that number there, opens the record of that number: with an alias of its
 *         own or without; the link of a category or a product with none also where its number is the alias of one
 *         elsewhere in the shop.
 *         ★ A product with no alias whose number a category with an alias has too: the address is the product's, on a
 *         path and at the top. Where the category has none either, the address is the category's at its place alone.
 *   [AN3] ★ of two categories with one alias, at the top and in another one, the address at the top opens the one there.
 *   [AN4] ★ a record with no alias whose number is another's alias at the same place: the address is the other's.
 *   [AN5] an address of aliases asks the catalogue once for each category of its path, and once more for a product.
 *
 * Joomla's own application, router, menu and language filter, on a site with its database in memory
 * (tests/harness/MemorySite.php).
 *
 *   php tests/listing/alias-that-is-a-number-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/alias-that-is-a-number-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\Monitor\DebugMonitor;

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

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
require_once \dirname(__DIR__) . '/harness/MemorySite.php';
ThisCopy::orRefuse(docroot: $docroot, parts: ['component', 'site']);

/** The categories: number => the one it is in, its alias. */
const CATEGORIES = [
    10 => [0, 'shoes'],
    11 => [10, 'boots'],
    // At the top after the one of the same alias in shoes.
    12 => [0, 'boots'],
    13 => [10, '11'],
    14 => [0, '12'],
    15 => [11, '20'],
    // The numbers of products with no alias.
    42 => [10, 'sandals'],
    41 => [0, 'hats'],
    // With no alias: their links name them by their number.
    16 => [10, ''],
    17 => [10, ''],
    18 => [10, ''],
    19 => [10, '17'],
    20 => [0, ''],
    21 => [10, ''],
];

/** The products: number => the category it is in, its alias. */
const ITEMS = [
    16 => [10, ''],
    30 => [10, 'laces'],
    31 => [10, '10'],
    32 => [11, '30'],
    33 => [10, '34'],
    34 => [12, 'gloves'],
    35 => [10, '18'],
    36 => [10, ''],
    37 => [10, ''],
    38 => [10, '37'],
    39 => [12, '21'],
    40 => [12, '36'],
    41 => [10, ''],
    42 => [10, ''],
];

/** The manufacturers: number => its alias. */
const MANUFACTURERS = [50 => 'acme', 51 => '50', 52 => '', 53 => '', 54 => '53'];

/** The rows of a table, from its records by number. */
$rows = static fn (array $records, Closure $row): array => array_map($row, array_keys($records), $records);

/** The catalogue, open to every visitor. */
$tables = [
    'alfa_categories' => ['id INTEGER PRIMARY KEY, parent_id INTEGER, state INTEGER, list_options TEXT, ordering INTEGER', $rows(CATEGORIES, static fn (int $id, array $one): array => ['id' => $id, 'parent_id' => $one[0], 'state' => 1])],
    'alfa_categories_en_gb' => ['id_category INTEGER PRIMARY KEY, name TEXT, alias TEXT', $rows(CATEGORIES, static fn (int $id, array $one): array => ['id_category' => $id, 'name' => 'Category ' . $id, 'alias' => $one[1]])],
    'alfa_categories_users' => ['category_id INTEGER, user_id INTEGER', []],
    'alfa_categories_usergroups' => ['category_id INTEGER, usergroup_id INTEGER', []],
    'alfa_items' => ['id INTEGER PRIMARY KEY, state INTEGER', $rows(ITEMS, static fn (int $id): array => ['id' => $id, 'state' => 1])],
    'alfa_items_en_gb' => ['id_item INTEGER PRIMARY KEY, name TEXT, alias TEXT', $rows(ITEMS, static fn (int $id, array $one): array => ['id_item' => $id, 'name' => 'Product ' . $id, 'alias' => $one[1]])],
    'alfa_items_categories' => ['item_id INTEGER, category_id INTEGER', $rows(ITEMS, static fn (int $id, array $one): array => ['item_id' => $id, 'category_id' => $one[0]])],
    'alfa_items_users' => ['item_id INTEGER, user_id INTEGER', []],
    'alfa_manufacturers' => ['id INTEGER PRIMARY KEY, state INTEGER', $rows(MANUFACTURERS, static fn (int $id): array => ['id' => $id, 'state' => 1])],
    'alfa_manufacturers_en_gb' => ['id_manufacturer INTEGER PRIMARY KEY, name TEXT, alias TEXT', $rows(MANUFACTURERS, static fn (int $id, string $alias): array => ['id_manufacturer' => $id, 'name' => 'Manufacturer ' . $id, 'alias' => $alias])],
];

if (($request = MemorySite::requested()) !== null) {
    $site = MemorySite::start(docroot: $docroot, request: $request, modules: [], tables: $tables);

    MemorySite::answer(match ($request['do']) {
        'link' => array_map(static fn (string $what): string => Route::_('index.php?option=com_alfa&' . $what, false), $request['to']),
        'open' => $site->page,
        // How often the address, read again, asks whose alias a part of it is.
        'asked' => (static function () use ($site, $request): int {
            $monitor = new DebugMonitor();
            $site->db->setMonitor($monitor);
            $address = new Uri('http://shop.example' . $request['page']);
            $site->router->parse($address);

            return \count(preg_grep('/HAVING [^,]*alias/', $monitor->getLogs()));
        })(),
        default => 'no such request',
    });
    exit(0);
}

require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "An alias that is a number opens its own record\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-number-alias-' . bin2hex(random_bytes(4));
ProcessEnd::folder($run);
mkdir($run);
$request = static fn (array $what): mixed => MemorySite::ask(docroot: $docroot, request: $what, folder: $run);

/** What an address opens: the kind of record and its number. */
$opens = static function (string $address, array $site = []) use ($request): string {
    $page = $request(['do' => 'open', 'page' => $address] + $site);

    return \is_array($page) ? $page['view'] . ' ' . ($page['view'] === 'items' ? $page['category_id'] : $page['id'] ?? '') : (string) $page;
};
$category = static fn (int $id): string => 'view=items&category_id=' . $id;
$item = static fn (int $id, int $in): string => 'view=item&id=' . $id . ($in > 0 ? '&category_id=' . $in : '');
$maker = static fn (int $id): string => 'view=manufacturer&id=' . $id;

// AN1
$links = [
    'a category, the number of the category beside it' => [$category(13), '/shop/shoes/11', 'items 13'],
    'a category at the top, the number of another there' => [$category(14), '/shop/12', 'items 14'],
    'a category, the number of one elsewhere' => [$category(15), '/shop/shoes/boots/20', 'items 15'],
    'a product, the number of the category it is in' => [$item(31, 10), '/shop/shoes/10', 'item 31'],
    'a product, the number of another product' => [$item(32, 11), '/shop/shoes/boots/30', 'item 32'],
    'a product, the number of a product elsewhere' => [$item(33, 10), '/shop/shoes/34', 'item 33'],
    'a manufacturer, the number of another' => [$maker(51), '/brands/50', 'manufacturer 51'],
];

foreach (['no language in the address' => [[], ''], 'a language in the address' => [['languages' => true], '/en']] as $place => [$site, $prefix]) {
    $made = $request(['do' => 'link', 'to' => array_column($links, 0)] + $site);
    $check("[AN1] the links, {$place}: each by its alias", $made, array_map(static fn (string $path): string => $prefix . $path, array_column($links, 1)));
    $opened = array_map(static fn (array $link): string => $opens($prefix . $link[1], $site), $links);
    $check("[AN1] ★ {$place}: each opens the record whose alias it is", $opened, array_map(static fn (array $link): string => $link[2], $links));
}

$check('[AN1] ★ a product whose alias is a category\'s or a product\'s number, with no category in its path, and with one it is not in', array_map(static fn (string $address): string => $opens($address), [
    '/shop/10', '/shop/boots/10', '/shop/34', '/shop/boots/34',
]), ['item 31', 'item 31', 'item 33', 'item 33']);

// AN2
$check('[AN2] a category by its number: with an alias, also in another one, and where the alias is of a category elsewhere; with none', array_map(static fn (string $address): string => $opens($address), [
    '/shop/13', '/shop/shoes/14', '/shop/11', '/shop/20', '/shop/shoes/16', '/shop/shoes/21',
]), ['items 13', 'items 14', 'items 11', 'items 20', 'items 16', 'items 21']);
$check('[AN2] a product by its number: with an alias, in a category and in none; with none', array_map(static fn (string $address): string => $opens($address), [
    '/shop/shoes/31', '/shop/31', '/shop/shoes/36',
]), ['item 31', 'item 31', 'item 36']);
$check('[AN2] ★ the link of a product with no alias, the number also of a category with one, beside it or at the top: on a path and with none', [
    $request(['do' => 'link', 'to' => [$item(42, 10), $item(41, 10)]]), $opens('/shop/shoes/42'), $opens('/shop/shoes/41'), $opens('/shop/42'), $opens('/shop/41'), $opens('/shop/shoes/sandals'), $opens('/shop/hats'),
], [['/shop/shoes/42', '/shop/shoes/41'], 'item 42', 'item 41', 'item 42', 'item 41', 'items 42', 'items 41']);
$check('[AN2] ★ neither the category nor the product of that number has an alias: at the category\'s place it is the category, elsewhere the product', [
    $opens('/shop/shoes/16'), $opens('/shop/16'), $opens('/shop/boots/16'),
], ['items 16', 'item 16', 'item 16']);
$check('[AN2] a manufacturer by its number: with an alias, and with none', [$opens('/brands/51'), $opens('/brands/52')], ['manufacturer 51', 'manufacturer 52']);

// AN3
$check('[AN3] ★ boots at the top, and boots in shoes', [$request(['do' => 'link', 'to' => [$category(12), $category(11)]]), $opens('/shop/boots'), $opens('/shop/shoes/boots')], [['/shop/boots', '/shop/shoes/boots'], 'items 12', 'items 11']);

// AN4
$check('[AN4] ★ the link of a category with no alias, of a product and of a manufacturer, the number the alias of one beside it: it opens the one whose alias it is', [
    $request(['do' => 'link', 'to' => [$category(17), $category(18), $item(37, 10), $maker(53)]]), $opens('/shop/shoes/17'), $opens('/shop/shoes/18'), $opens('/shop/shoes/37'), $opens('/brands/53'),
], [['/shop/shoes/17', '/shop/shoes/18', '/shop/shoes/37', '/brands/53'], 'items 19', 'item 35', 'item 38', 'manufacturer 54']);

// AN5
$check('[AN5] a category, one in it, a product in a category, a manufacturer', array_map(static fn (string $page): mixed => $request(['do' => 'asked', 'page' => $page]), [
    '/shop/shoes', '/shop/shoes/boots', '/shop/shoes/laces', '/brands/acme',
]), [1, 2, 3, 1]);

echo "\nalias that is a number: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

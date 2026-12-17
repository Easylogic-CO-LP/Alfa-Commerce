<?php

/**
 * A PRODUCT'S PAGE IS NAMED BY ONE ADDRESS, THE ONE IT WAS OPENED AT, CATEGORY AND ALL.
 *
 * Joomla's language filter writes the page's own address in its head for search engines (hreflang), from the values the
 * router read in the address. A product's category was not among them: Joomla's rules hand a child view its parent's key
 * and then drop the parent's own, and here both are category_id. So the canonical address held the category's path, and
 * the two links beside it, of the page's own language and of no language (x-default), did not.
 *
 *   [PO1] ★ the values the router reads in a product's address hold the category of its path, the last one of it; an
 *         address with no category has none, and a category's and a manufacturer's page read as before.
 *   [PO2] ★ the link made from these values, as the language filter makes it, is the address of the page: of a product
 *         at the top of a category, in one inside another, on the path of a category it is not in, with none, with a
 *         language in the address and without; of a category; of a manufacturer.
 *   [PO3] an address read after a product's holds no category of the one before it.
 *   [PO4] a category asked for after the address does not replace the one of its path.
 *
 * Joomla's own application, router, menu and language filter, on a site with its database in memory
 * (tests/harness/MemorySite.php).
 *
 *   php tests/listing/product-own-address-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/product-own-address-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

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
const CATEGORIES = [10 => [0, 'shoes'], 11 => [10, 'boots'], 12 => [0, 'sale']];

/** The products: number => the category it is in, its alias. */
const ITEMS = [30 => [10, 'laces'], 31 => [11, 'chelsea']];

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
    'alfa_manufacturers' => ['id INTEGER PRIMARY KEY, state INTEGER', [['id' => 50, 'state' => 1]]],
    'alfa_manufacturers_en_gb' => ['id_manufacturer INTEGER PRIMARY KEY, name TEXT, alias TEXT', [['id_manufacturer' => 50, 'name' => 'Acme', 'alias' => 'acme']]],
];

if (($request = MemorySite::requested()) !== null) {
    $site = MemorySite::start(docroot: $docroot, request: $request, modules: [], tables: $tables);
    $read = [];

    // Each address read as Joomla's application reads the page's, its values kept in the router; then the link the
    // language filter makes of them (LanguageFilter::onAfterDispatch()).
    foreach ($request['addresses'] as $address) {
        $uri = new Uri('http://shop.example' . $address);
        $site->router->setVars([], false);
        $values = $site->router->parse($uri, true);
        $read[] = [
            $values['view'] ?? null,
            (int) ($values['id'] ?? 0),
            (int) ($values['category_id'] ?? 0),
            Route::_('index.php?' . http_build_query($site->router->getVars()), false),
        ];
    }

    MemorySite::answer($read);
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

echo "A product's page is named by the address it was opened at\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-own-address-' . bin2hex(random_bytes(4));
ProcessEnd::folder($run);
mkdir($run);

/** What the router reads in some addresses, one after the other in one request: view, number, category, its own link. */
$read = static fn (array $addresses, array $site = []): mixed => MemorySite::ask(docroot: $docroot, request: ['addresses' => $addresses] + $site, folder: $run);

// The page's address => the kind of record, its number and the category of its path.
$pages = [
    '/shop/shoes/laces' => ['item', 30, 10],
    '/shop/shoes/boots/chelsea' => ['item', 31, 11],
    '/shop/sale/chelsea' => ['item', 31, 12],
    '/shop/chelsea' => ['item', 31, 0],
    '/shop/shoes/boots' => ['items', 0, 11],
    '/brands/acme' => ['manufacturer', 50, 0],
];

foreach (['no language in the address' => [[], ''], 'a language in the address' => [['languages' => true], '/en']] as $place => [$site, $prefix]) {
    $got = array_map(static fn (string $address): mixed => $read([$prefix . $address], $site)[0] ?? null, array_keys($pages));
    $check("[PO1] ★ {$place}: the record and the category of its path", array_map(static fn (mixed $one): mixed => \is_array($one) ? \array_slice($one, 0, 3) : $one, $got), array_values($pages));
    $check("[PO2] ★ {$place}: the page's own link is its address", array_map(static fn (mixed $one): mixed => $one[3] ?? null, $got), array_map(static fn (string $address): string => $prefix . $address, array_keys($pages)));
}

$check('[PO3] one address after the other', array_column($read(['/shop/shoes/boots/chelsea', '/shop/chelsea', '/brands/acme', '/shop/shoes/laces']), 2), [11, 0, 0, 10]);
$check('[PO4] a category asked for after the address', array_column($read(['/shop/shoes/laces?category_id=12']), 2), [10]);

echo "\nproduct own address: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

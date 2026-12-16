<?php

/**
 * A CATEGORY WITH NO ALIAS IS NAMED IN ITS LINKS BY ITS NUMBER, AND ITS ADDRESS OPENS IT.
 *
 * A shop can have one. The alias is made from the name of the same language, and a name of signs alone spells none; and
 * a category whose name is written in one language alone has none in the others until it is translated, the site's
 * default language among them once that is changed. In the address of such a category its place stood empty: the link
 * was its parent's, and those of its subcategories and products opened nothing.
 *
 *   [CW1] a category can have none: what makes every missing alias makes none of a name of signs alone, nor where there
 *         is no name; of a name with a letter it makes one.
 *   [CW2] ★ the links of such a category, at the top and in another one, of a subcategory of it, of a product in it,
 *         without a language in the address and with one: each names it, and the address opens what the link is for. A
 *         category with an alias is named by it, and a product and a manufacturer with none are named by their number.
 *   [CW3] ★ the link to the category in another language has the alias it has there, its number where it has none.
 *
 * Joomla's own application, router, menu and language filter, on a site with its database in memory
 * (tests/harness/MemorySite.php).
 *
 *   php tests/listing/category-without-alias-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/category-without-alias-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\CMS\Router\Route;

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

/**
 * The catalogue, open to every visitor. Categories: 5 tops; in it 6 of signs alone, 7 named in Greek alone and 10 named
 * with its alias still to make; 8 kids in 6; 9 of signs alone at the top. Products: 3 in 6, 41 of signs alone in 5.
 * Manufacturers: 4 of signs alone.
 */
const TABLES = [
    'alfa_categories' => ['id INTEGER PRIMARY KEY, parent_id INTEGER, state INTEGER, list_options TEXT, ordering INTEGER', [
        ['id' => 5, 'parent_id' => 0, 'state' => 1], ['id' => 6, 'parent_id' => 5, 'state' => 1], ['id' => 7, 'parent_id' => 5, 'state' => 1],
        ['id' => 8, 'parent_id' => 6, 'state' => 1], ['id' => 9, 'parent_id' => 0, 'state' => 1], ['id' => 10, 'parent_id' => 5, 'state' => 1],
    ]],
    'alfa_categories_en_gb' => ['id_category INTEGER PRIMARY KEY, name TEXT, alias TEXT', [
        ['id_category' => 5, 'name' => 'Tops', 'alias' => 'tops'], ['id_category' => 6, 'name' => '***', 'alias' => ''], ['id_category' => 8, 'name' => 'Kids', 'alias' => 'kids'],
        ['id_category' => 9, 'name' => '%', 'alias' => ''], ['id_category' => 10, 'name' => 'Tops!', 'alias' => ''],
    ]],
    'alfa_categories_el_gr' => ['id_category INTEGER PRIMARY KEY, name TEXT, alias TEXT', [['id_category' => 7, 'name' => 'Νέα', 'alias' => 'nea']]],
    'alfa_categories_users' => ['category_id INTEGER, user_id INTEGER', []],
    'alfa_categories_usergroups' => ['category_id INTEGER, usergroup_id INTEGER', []],
    'alfa_items' => ['id INTEGER PRIMARY KEY, state INTEGER', [['id' => 3, 'state' => 1], ['id' => 41, 'state' => 1]]],
    'alfa_items_en_gb' => ['id_item INTEGER PRIMARY KEY, name TEXT, alias TEXT', [['id_item' => 3, 'name' => 'Shirt', 'alias' => 'shirt'], ['id_item' => 41, 'name' => '?', 'alias' => '']]],
    'alfa_items_categories' => ['item_id INTEGER, category_id INTEGER', [['item_id' => 3, 'category_id' => 6], ['item_id' => 41, 'category_id' => 5]]],
    'alfa_items_users' => ['item_id INTEGER, user_id INTEGER', []],
    'alfa_manufacturers' => ['id INTEGER PRIMARY KEY, state INTEGER', [['id' => 4, 'state' => 1]]],
    'alfa_manufacturers_en_gb' => ['id_manufacturer INTEGER PRIMARY KEY, name TEXT, alias TEXT', [['id_manufacturer' => 4, 'name' => '&', 'alias' => '']]],
];

if (($request = MemorySite::requested()) !== null) {
    $site = MemorySite::start(docroot: $docroot, request: $request, modules: [], tables: TABLES);

    MemorySite::answer(match ($request['do']) {
        'made' => array_map(static fn (array $one): string => MultilingualHelper::fillMissingAlias(
            tableName:         '#__alfa_categories',
            primaryColumnName: 'id_category',
            id:                $one[0],
            langCode:          $one[1],
        ), $request['of']),
        'link' => array_map(static fn (string $what): string => Route::_('index.php?option=com_alfa&' . $what, false), $request['to']),
        'open' => $site->page,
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
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A category with no alias is named in its links by its number\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-category-alias-' . bin2hex(random_bytes(4));
ProcessEnd::folder($run);
mkdir($run);
$request = static fn (array $what): mixed => MemorySite::ask(docroot: $docroot, request: $what, folder: $run);

// CW1
$check(
    '[CW1] no alias is made of a name of signs alone, nor where a language has no name; one is made, unique in its parent, of a name with a letter',
    $request(['do' => 'made', 'of' => [[6, 'en_gb'], [9, 'en_gb'], [7, 'en_gb'], [10, 'en_gb']]]),
    ['', '', '', 'tops'],
);

// CW2
$links = [
    'one with an alias' => ['view=items&category_id=5', '/shop/tops', ['view' => 'items', 'category_id' => '5']],
    'one with none, in it' => ['view=items&category_id=6', '/shop/tops/6', ['view' => 'items', 'category_id' => '6']],
    'one with none, at the top' => ['view=items&category_id=9', '/shop/9', ['view' => 'items', 'category_id' => '9']],
    'one named in another language alone' => ['view=items&category_id=7', '/shop/tops/7', ['view' => 'items', 'category_id' => '7']],
    'a subcategory of one with none' => ['view=items&category_id=8', '/shop/tops/6/kids', ['view' => 'items', 'category_id' => '8']],
    'a product in one with none' => ['view=item&id=3&category_id=6', '/shop/tops/6/shirt', ['view' => 'item', 'id' => '3']],
    'a product with none' => ['view=item&id=41&category_id=5', '/shop/tops/41', ['view' => 'item', 'id' => '41']],
    'a manufacturer with none' => ['view=manufacturer&id=4', '/brands/4', ['view' => 'manufacturer', 'id' => '4']],
];

foreach (['no language in the address' => [[], ''], 'a language in the address' => [['languages' => true], '/en']] as $place => [$site, $prefix]) {
    $made = $request(['do' => 'link', 'to' => array_map(static fn (array $link): string => $link[0], $links)] + $site);
    $check("[CW2] ★ the links, {$place}: each names its category, by its number where it has no alias", $made, array_map(static fn (array $link): string => $prefix . $link[1], $links));
    $opened = [];

    foreach (\is_array($made) ? $made : [] as $to => $address) {
        $page = $request(['do' => 'open', 'page' => $address] + $site);
        $opened[$to] = \is_array($page) ? array_map(strval(...), array_intersect_key($page, $links[$to][2])) : $page;
    }

    $sorted = static function (array $page): array {
        ksort($page);

        return $page;
    };
    $check("[CW2] ★ the links, {$place}: each address opens what its link is for", array_map(static fn (mixed $page): mixed => \is_array($page) ? $sorted($page) : $page, $opened), array_map(static fn (array $link): array => $sorted($link[2]), $links));
}

// CW3
$check('[CW3] ★ in Greek, from an English page: by its alias there, by its number where it has none', $request([
    'do' => 'link', 'languages' => true, 'to' => ['view=items&category_id=7&lang=el-GR', 'view=items&category_id=6&lang=el-GR', 'view=items&category_id=7&lang=en-GB'],
]), ['/el/shop/tops/nea', '/el/shop/tops/6', '/en/shop/tops/7']);

echo "\ncategory without an alias: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

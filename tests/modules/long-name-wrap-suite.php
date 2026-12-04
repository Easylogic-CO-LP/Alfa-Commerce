<?php

/**
 * A PRODUCT NAME THAT IS ONE LONG WORD WRAPS WHEREVER THE SHOP SHOWS IT, NEVER CUT AT AN EDGE OR WIDENING THE PAGE.
 *
 * The search module's results kept a name on one line (nowrap) in a flex column as wide as its longest word, so a name
 * of one long word ran out of the popup and was cut at its edge. In CSS only: the name places wrap anywhere, and a flex
 * column holding a name may be narrower than its longest word.
 *
 *   [L1] the search module's result names (product, category, manufacturer) and their lines wrap anywhere; no name is
 *        kept on one line; the product's text column may shrink below its longest word.
 *   [L2] every other place a product name shows wraps anywhere: the products list's cards, the product page and its
 *        breadcrumb, the catalogue module's cards and list, the cart module, the cart page's lines, the added-to-cart
 *        window, the order's lines, the search page's suggestions.
 *   [L3] the minified stylesheets the pages load are made from these sources (the same rule in each).
 *
 * Reads files only: nothing is written. Checked in headless Chrome too: the popup's scroll width equals its width with
 * the new rules at 1280 and 500 wide, and was 95 pixels wider with the old ones at 500.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/long-name-wrap-suite.php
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

echo "A product name that is one long word wraps wherever the shop shows it\n" . str_repeat('=', 70) . "\n";

/** The declarations of the rule whose selector list holds $selector, '' when none does. */
$ruleOf = static function (string $css, string $selector): string {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

    foreach (preg_split('/}/', $css) ?: [] as $block) {
        [$selectors, $body] = array_pad(explode('{', $block, 2), 2, '');

        foreach (explode(',', $selectors) as $one) {
            if (trim((string) preg_replace('/\s+/', ' ', $one)) === $selector) {
                return $body;
            }
        }
    }

    return '';
};

$media = JPATH_ROOT . '/media';
$places = [
    // [stylesheet under media, selector, what]
    ['mod_alfa_search/css/searchbar.css', ':where(.alfasearch-wrapper) .searchbar-popup .search-product-item .search-product-title', '[L1] a product result\'s name'],
    ['mod_alfa_search/css/searchbar.css', ':where(.alfasearch-wrapper) .searchbar-popup .search-category-title', '[L1] a category result\'s name'],
    ['mod_alfa_search/css/searchbar.css', ':where(.alfasearch-wrapper) .searchbar-popup .search-manufacturer-title', '[L1] a manufacturer result\'s name'],
    ['mod_alfa_search/css/searchbar.css', ':where(.alfasearch-wrapper) .searchbar-popup .search-product-description', '[L1] a product result\'s line'],
    ['com_alfa/css/site/list.css', ':where(.alfa-app) .item-title', '[L2] the products list\'s card'],
    ['com_alfa/css/site/item.css', ':where(.alfa-app) :where(.item-name)', '[L2] the product page\'s name'],
    ['mod_alfa_catalog/css/catalog.css', ':where(.mod-alfa-catalog) .item-card-title', '[L2] the catalogue module\'s card'],
    ['mod_alfa_catalog/css/catalog.css', ':where(.mod-alfa-catalog) .entry-name', '[L2] the catalogue module\'s list'],
    ['mod_alfa_cart/css/cart.css', ':where(.mod-alfa-cart) .cart-item-name', '[L2] the cart module\'s line'],
    ['com_alfa/css/site/cart.css', ':where(.alfa-app) .cart-wrapper .cart-item-col-name', '[L2] the cart page\'s line'],
    ['com_alfa/css/site/cart-added.css', ':where(.alfa-app.cart-added) .cart-added-name', '[L2] the added-to-cart window'],
    ['com_alfa/css/site/order-completed.css', ':where(.alfa-app) .order-completed .order-item-name', '[L2] the order\'s line'],
    ['com_alfa/css/site/search.css', ':where(.alfa-app.search-enhance) .search-row-title', '[L2] the search page\'s suggestion'],
];

foreach ($places as [$file, $selector, $what]) {
    $source = is_file($media . '/' . $file) ? (string) file_get_contents($media . '/' . $file) : '';
    $minified = is_file($media . '/' . substr($file, 0, -4) . '.min.css') ? (string) file_get_contents($media . '/' . substr($file, 0, -4) . '.min.css') : '';
    $rule = $ruleOf($source, $selector);
    $check("{$what} wraps anywhere", str_contains($rule, 'overflow-wrap: anywhere'), true);
    $check("{$what} is never kept on one line", str_contains($rule, 'white-space: nowrap'), false);
    $check("[L3] {$what}: the minified stylesheet has the rule", str_contains($minified, 'overflow-wrap:anywhere'), true);
}

$search = (string) file_get_contents($media . '/mod_alfa_search/css/searchbar.css');
$check('[L1] the product\'s text column may be narrower than its longest word', str_contains($ruleOf($search, ':where(.alfasearch-wrapper) .searchbar-popup .search-info-container'), 'min-width: 0'), true);
$check('[L2] the cart module\'s line text too', str_contains($ruleOf((string) file_get_contents($media . '/mod_alfa_cart/css/cart.css'), ':where(.mod-alfa-cart) .cart-item-details'), 'min-width: 0'), true);

echo "\nlong name wrap: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

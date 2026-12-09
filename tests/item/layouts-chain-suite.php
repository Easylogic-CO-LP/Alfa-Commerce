<?php

/**
 * THE PRODUCT PAGE'S LAYOUTS: ONE CHAIN, THE SECTIONS DISPLAY ON IT.
 *
 * How the product page shows its sections (one under the other, tabs or an accordion) is chosen like every other
 * choice of the page's Layouts: on the product's Layouts tab, else on its default category's, else on the menu item,
 * else in the Options. An empty value at a level is real inheritance: it passes to the next. The page reads every one
 * of those choices through one method of its view, chosen(), never a second resolver; before, the sections display
 * read only the menu item and the Options. A product in several categories takes its default category's choice,
 * whichever category the visitor came through, so the page looks the same at its one address.
 *
 *   [LC1] ★ the product's and the category's Layouts tab offer Sections as the menu item does: a list named sections
 *         in the layouts group, Inherit (empty) and the three choices, the menu item's label and help, validated
 *         against its options, between the product page's categories and its related products, as on the menu item;
 *         the menu item and the Options offer the same three choices.
 *   [LC2] ★ each level of the chain, with the view's own method: the product's choice wins; empty, the default
 *         category's; empty, the menu item's; Use Global on the menu item (empty, merged as Joomla merges it), the
 *         Options'; nothing saved anywhere, one under the other. A product or category saved before the choice existed
 *         (no key) inherits as an empty one does.
 *   [LC3] ★ a product in two categories set differently: the default category's choice, whether the visitor came
 *         through it or through the other; the default changed, the other's; a default category the page does not
 *         load (unpublished, or not for the visitor) passes to the menu item.
 *   [LC4] ★ every choice of the page's Layouts goes through that method, with its key and its option: the page
 *         layout, the images and their grid columns, the manufacturers, the categories, the related products and how
 *         many, and the sections; none is read any other way, and no second resolver is left.
 *   [LC5] the other values on the same chain: a category's grid columns reach a product that sets none; 0 related
 *         products on the product is a value (none), not an empty one.
 *   [LC6] the Options' help says a product, then its default category, then a menu item can set their own.
 *
 * Joomla's libraries with no database: the forms are read from this copy's files, the view is built without its
 * constructor and only its chain method is called, on a product as the site's model loads it.
 *
 *   php tests/item/layouts-chain-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/layouts-chain-suite.php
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
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$siteRoot = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
$formsDir = $installed ? $component . '/forms' : $component . '/administrator/forms';
$configFile = $installed ? $component . '/config.xml' : $component . '/administrator/config.xml';
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$language = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($siteRoot . '/src/View/Item/HtmlView.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot);
require $docroot . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteRoot . '/src');

use Alfa\Component\Alfa\Site\View\Item\HtmlView;
use Joomla\Registry\Registry;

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

// LC1
echo "LC1 the product's and the category's Layouts tab offer Sections as the menu item does\n";

/**
 * A field of a form's group, read: its type, label, help, validation, options, and the fields before and after it.
 *
 * @return array<string, mixed>
 */
$fieldOf = static function (string $file, string $name, string $parent): array {
    $xml = simplexml_load_file($file);
    $found = $xml->xpath($parent . '/field[@name="' . $name . '"]')[0] ?? null;

    if ($found === null) {
        return [];
    }

    $siblings = array_map(static fn (\SimpleXMLElement $field): string => (string) $field['name'], $xml->xpath($parent . '/field'));
    $at = array_search($name, $siblings, true);

    return [
        'type' => (string) $found['type'],
        'label' => (string) $found['label'],
        'description' => (string) $found['description'],
        'validate' => (string) $found['validate'],
        'options' => array_map(static fn (\SimpleXMLElement $option): array => [(string) $option['value'], (string) $option], $found->xpath('option')),
        'between' => [$siblings[$at - 1] ?? null, $siblings[$at + 1] ?? null],
    ];
};
$choices = [
    ['stacked', 'COM_ALFA_LAYOUT_ITEM_SECTIONS_STACKED'],
    ['tabs', 'COM_ALFA_LAYOUT_ITEM_SECTIONS_TABS'],
    ['accordion', 'COM_ALFA_LAYOUT_ITEM_SECTIONS_ACCORDION'],
];
$want = [
    'type' => 'list',
    'label' => 'COM_ALFA_LAYOUT_ITEM_SECTIONS',
    'description' => 'COM_ALFA_LAYOUT_ITEM_SECTIONS_DESC',
    'validate' => 'options',
    'options' => [['', 'COM_ALFA_LAYOUT_INHERIT'], ...$choices],
    'between' => ['categories', 'related'],
];
$layoutsGroup = '//fields[@name="layouts"]/fieldset[@name="layouts"]';
$check('[LC1] ★ the product\'s Layouts tab: Sections, Inherit and the three choices, the menu item\'s words, validated, between the categories and the related products', $fieldOf($formsDir . '/item.xml', 'sections', $layoutsGroup), $want);
$check('[LC1] ★ the category\'s Layouts tab: the same', $fieldOf($formsDir . '/category.xml', 'sections', $layoutsGroup), $want);
$menu = $fieldOf($siteRoot . '/tmpl/item/default.xml', 'item_sections', '//fields[@name="params"]/fieldset');
$global = $fieldOf($configFile, 'item_sections', '//fieldset[field[@name="item_sections"]]');
$check('[LC1] the menu item offers Use Global and the same three choices, the Options the three, so each level chooses among the same', [
    \array_slice($menu['options'] ?? [], 1), ($menu['options'][0] ?? [])[0] ?? null, $global['options'] ?? [],
], [$choices, '', $choices]);

// LC2
echo "LC2 each level of the chain, with the view's own method\n";
$view = (new ReflectionClass(HtmlView::class))->newInstanceWithoutConstructor();
$chosen = new ReflectionMethod(HtmlView::class, 'chosen');

/**
 * The page's options as Joomla gives them on the site: the Options' with the menu item's merged over them
 * (SiteApplication::getParams() merges the menu item's parameters, and an empty one, Use Global, does not count).
 */
$pageOptions = static function (array $global, array $menuItem): Registry {
    return (new Registry($global))->merge(new Registry($menuItem));
};

/**
 * The sections display of a product as the site's model loads it: its own Layouts, and its categories (those the
 * page loads) with theirs, the default one named.
 *
 * @param array<int, array<string, string>> $categories Each category's Layouts, by id.
 */
$sectionsOf = static function (array $own, array $categories, int $default, array $menuItem, array $global, int $cameThrough = 0) use ($view, $chosen, $pageOptions): string {
    $item = new stdClass();
    $item->id = 41;
    $item->layouts = $own;
    $item->id_category_default = $default;
    $item->categories = array_map(static fn (array $layouts): array => ['name' => 'Category', 'media' => [], 'layouts' => $layouts], $categories);

    foreach (['item' => $item, 'params' => $pageOptions($global, $menuItem), 'category_id' => $cameThrough] as $property => $value) {
        (new ReflectionProperty(HtmlView::class, $property))->setValue($view, $value);
    }

    return $chosen->invoke($view, 'sections', 'item_sections', 'stacked');
};

$check('[LC2] ★ the levels in turn: the product\'s; empty, its category\'s; empty, the menu item\'s; Use Global there, the Options\'; nothing saved anywhere, one under the other', [
    $sectionsOf(['sections' => 'tabs'], [5 => ['sections' => 'accordion']], 5, ['item_sections' => 'stacked'], ['item_sections' => 'accordion']),
    $sectionsOf(['sections' => ''], [5 => ['sections' => 'accordion']], 5, ['item_sections' => 'tabs'], ['item_sections' => 'stacked']),
    $sectionsOf(['sections' => ''], [5 => ['sections' => '']], 5, ['item_sections' => 'tabs'], ['item_sections' => 'accordion']),
    $sectionsOf(['sections' => ''], [5 => ['sections' => '']], 5, ['item_sections' => ''], ['item_sections' => 'accordion']),
    $sectionsOf([], [5 => []], 5, [], []),
], ['tabs', 'accordion', 'tabs', 'accordion', 'stacked']);
$check('[LC2] ★ a product and a category saved before the choice existed (no key in their Layouts) inherit as empty ones do', [
    $sectionsOf([], [5 => ['images' => 'grid']], 5, ['item_sections' => 'tabs'], ['item_sections' => 'stacked']),
    $sectionsOf(['images' => 'grid'], [5 => ['sections' => 'accordion']], 5, [], ['item_sections' => 'tabs']),
], ['tabs', 'accordion']);

// LC3
echo "LC3 a product in two categories set differently\n";
$two = [5 => ['sections' => 'tabs'], 6 => ['sections' => 'accordion']];
$check('[LC3] ★ the default category\'s choice, whether the visitor came through it or through the other; the default changed, the other\'s', [
    $sectionsOf([], $two, 5, [], ['item_sections' => 'stacked'], cameThrough: 5),
    $sectionsOf([], $two, 5, [], ['item_sections' => 'stacked'], cameThrough: 6),
    $sectionsOf([], $two, 6, [], ['item_sections' => 'stacked'], cameThrough: 5),
], ['tabs', 'tabs', 'accordion']);
$check('[LC3] a default category the page does not load (unpublished, or not for the visitor) passes to the menu item, not to the other category', $sectionsOf([], [6 => ['sections' => 'accordion']], 5, ['item_sections' => 'tabs'], ['item_sections' => 'stacked'], cameThrough: 6), 'tabs');

// LC4
echo "LC4 every choice of the page's Layouts goes through that method\n";
$source = (string) file_get_contents($siteRoot . '/src/View/Item/HtmlView.php');
$display = preg_match('/public function display\(.*?\n    \}\n/s', $source, $body) === 1 ? $body[0] : '';
$keys = [
    'layout' => "chosen(key: 'layout', param: 'item_layout', categoryKey: 'item')",
    'images' => "chosen(key: 'images', param: 'item_images_layout')",
    'images_grid_columns' => "chosen(key: 'images_grid_columns', param: 'item_images_grid_columns', default: '2')",
    'manufacturers' => "chosen(key: 'manufacturers', param: 'item_manufacturers_layout')",
    'categories' => "chosen(key: 'categories', param: 'item_categories_layout')",
    'related' => "chosen(key: 'related', param: 'item_related_layout')",
    'related_count' => "chosen(key: 'related_count', param: 'item_related_count', default: (string) RelatedProducts::ALL)",
    'sections' => "chosen(key: 'sections', param: 'item_sections', default: 'stacked')",
];
$check('[LC4] ★ each choice is read through chosen() with its key and its option', array_map(static fn (string $call): bool => str_contains($display, '$this->' . $call), $keys), array_fill_keys(array_keys($keys), true));
$check('[LC4] ★ and no other way: no Layouts read beside it, none of those options asked for directly, no second resolver', [
    preg_match('/->layouts\b|\[\'layouts\'\]/', $display),
    preg_match_all("/params->get\\('(item_[a-z_]+)'/", $display, $asked) > 0 ? array_values(array_intersect($asked[1], ['item_layout', 'item_images_layout', 'item_images_grid_columns', 'item_manufacturers_layout', 'item_categories_layout', 'item_related_layout', 'item_related_count', 'item_sections'])) : [],
    str_contains($source, 'firstSet'),
], [0, [], false]);
$productKeys = array_map(static fn (\SimpleXMLElement $field): string => (string) $field['name'], simplexml_load_file($formsDir . '/item.xml')->xpath($layoutsGroup . '/field'));
$check('[LC4] the product\'s Layouts tab holds those, and the keys of its cards in the lists, which the lists read', array_values(array_diff($productKeys, array_keys($keys))), ['card', 'card_images', 'card_images_count']);

// LC5
echo "LC5 the other values on the same chain\n";
$valueOf = static function (string $key, string $param, string $default, array $own, array $category, array $global, string $categoryKey = '') use ($view, $chosen, $pageOptions): string {
    $item = new stdClass();
    $item->layouts = $own;
    $item->id_category_default = 5;
    $item->categories = [5 => ['name' => 'Category', 'media' => [], 'layouts' => $category]];
    (new ReflectionProperty(HtmlView::class, 'item'))->setValue($view, $item);
    (new ReflectionProperty(HtmlView::class, 'params'))->setValue($view, $pageOptions($global, []));

    return $chosen->invoke($view, $key, $param, $default, $categoryKey);
};
$check('[LC5] a category\'s grid columns reach a product that sets none; the main layout reads the category\'s under its own key', [
    $valueOf('images_grid_columns', 'item_images_grid_columns', '2', ['images_grid_columns' => ''], ['images_grid_columns' => '3'], ['item_images_grid_columns' => '4']),
    $valueOf('layout', 'item_layout', '', ['layout' => ''], ['item' => 'compact', 'layout' => 'wide'], ['item_layout' => 'default'], 'item'),
], ['3', 'compact']);
$check('[LC5] 0 related products on the product is a value, none, not an empty one', $valueOf('related_count', 'item_related_count', '-1', ['related_count' => '0'], ['related_count' => '4'], ['item_related_count' => '6']), '0');

// LC6
echo "LC6 the words\n";
$strings = parse_ini_file($language, false, INI_SCANNER_RAW) ?: [];
$check('[LC6] the Options\' help says a product, then its default category, then a menu item can set their own', str_contains((string) ($strings['COM_ALFA_CONFIG_LAYOUT_ITEM_SECTIONS_DESC'] ?? ''), 'A product can set its own, then its default category, then a menu item; this is the shop\'s default.'), true);

echo "\nlayouts chain: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

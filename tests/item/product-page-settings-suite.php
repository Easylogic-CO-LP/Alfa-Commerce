<?php

/**
 * THE PRODUCT PAGE'S SETTINGS ON THE LIST MENU ITEM, AND THE RELATED PRODUCTS WITHOUT A COUNT.
 *
 * A products list menu item carries the product page's settings in a group of its own, Product page display, with a
 * note that they are for the product page opened through the menu item and not for the list's cards: the seven the
 * single product menu item carries, the same fields in the same order. The product page reads them as it reads the
 * single product menu item's, through Joomla's active menu item (SiteApplication::getParams() merges its parameters
 * over the Options'), on the page's one chain (the view's chosen()); no resolver of their own. Joomla has no include
 * for form files (Form::loadFile() reads one file, and Joomla's own com_content repeats its article options in its
 * config.xml and in each menu item file), so the copies are held equal here, field for field.
 *
 * The related products have no count: the page shows every related product the listing shows the visitor, in the
 * order of the Related tab, through the listing's own read and no rule of its own; a link naming what its product no
 * longer offers opens the card as the listing opens it; with none to show, the part draws nothing, its heading
 * included.
 *
 *   [PS1] ★ no count is left: no field in the Options, the menu items, a product's or a category's Layouts tab, no
 *         language key, no reader, no parameter of RelatedProducts::visible(), RelatedResolveEvent::of() or
 *         RelatedItems::links(), no limit() on the event.
 *   [PS2] ★ the related products have no rule of their own: visible() reads its links' products through the listing's
 *         model and shows each one the listing returned, in the links' order, with no stock rule, no skip of a link
 *         and no limit; a link's choice is how its card opens (selectionOf()): a published combination and its
 *         values, values carried together by one, an offered option; a combination no longer published, or values no
 *         combination carries together, give no choice, and the card opens as the listing's does.
 *   [PS3] ★ with no related product to show, the part draws nothing, its heading included; the page asks for them on
 *         every full page, with no count to stop it.
 *   [PS4] ★ the list menu item: a group of its own, Product page display, with its note, after the list's Layouts,
 *         holding the seven product page settings in the single product menu item's order, each field equal to the
 *         single product menu item's, attribute for attribute and option for option; the list's Layouts keep the
 *         list's five and nothing of the product page.
 *   [PS5] ★ every menu item type with a product page setting carries all seven, equal; the Options carry the same
 *         seven in the same order, of the same type and label, with the same choices less Use Global.
 *   [PS6] ★ the list menu item's two new settings (related products layout, sections) resolve on a product page whose
 *         address goes through it: posted on the menu item's form as Joomla's menu item screen loads it, validated and
 *         kept; merged over the Options as Joomla merges the active menu item; read by the view's chain (the menu
 *         item's when the product and its category set none, the Options' on Use Global, the product's own first).
 *   [PS7] ★ the list's cards read none of the product page settings: the list's view, model and templates ask for
 *         none of the seven.
 *   [PS8] the words: the view says the menu level is the active menu item, which follows the address through the
 *         listing's category (CategoryAncestry::linkCategory()), and no longer that the page never depends on the way
 *         in.
 *   [PS9] ★ the payment and shipping methods on the product page have no setting of the page (decision 1 of 11 Dec):
 *         no field in the Options or either menu item, no language key, no reader; the buy box draws each kind's block
 *         by each method's own switch, unless a page section the product shows holds the whole block.
 *   [PS10] ★ a link to a sold-out variant of a product that sells in another opens its card on the link's variant,
 *         shown as sold out, with the shop hiding products out of stock and without (decision 10 of 11 Dec: no
 *         change): the card would open on the selling one with no link; the link's choice is the sold-out one, and the
 *         card resolves on it, complete and not to be added to the cart; the shop's hiding changes none of it. That
 *         the listing keeps such a product while it hides sold-out ones (one published combination sells) is its SQL
 *         rule (StockVisibilityPolicy::condition()), read by the database suites.
 *
 * Joomla's libraries with no database: the forms are read from this copy's files, the view is built without its
 * constructor and only its chain method is called, the related part is drawn with a stand-in for its view.
 *
 *   php tests/item/product-page-settings-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/product-page-settings-suite.php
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
$adminRoot = $installed ? $component : $component . '/administrator';
$formsDir = $adminRoot . '/forms';
$configFile = $adminRoot . '/config.xml';
$adminSrc = $adminRoot . '/src';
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
require_once \dirname(__DIR__) . '/harness/Components.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteRoot . '/src');

use Alfa\Component\Alfa\Administrator\Event\Catalog\RelatedResolveEvent;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedLink;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockVisibilityPolicy;
use Alfa\Component\Alfa\Site\Service\Catalog\RelatedProducts;
use Alfa\Component\Alfa\Site\Service\Variant\CombinationResolver;
use Alfa\Component\Alfa\Site\View\Item\HtmlView;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\User\User;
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

// The seven product page settings, in the single product menu item's order.
$seven = ['item_layout', 'item_images_layout', 'item_images_grid_columns', 'item_manufacturers_layout', 'item_categories_layout', 'item_sections', 'item_related_layout'];
$itemMenu = $siteRoot . '/tmpl/item/default.xml';
$listMenu = $siteRoot . '/tmpl/items/default.xml';
$strings = parse_ini_file($language, false, INI_SCANNER_RAW) ?: [];
$read = static fn (string $file): string => (string) file_get_contents($file);
$names = static fn (array $fields): array => array_map(static fn (\SimpleXMLElement $field): string => (string) $field['name'], $fields);

/**
 * The PHP files under a folder, with their text.
 *
 * @return array<string, string>
 */
$sources = static function (string $dir): array {
    $out = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $out[$file->getPathname()] = (string) file_get_contents($file->getPathname());
        }
    }

    return $out;
};

/**
 * A method's parameters by name.
 *
 * @return list<string>
 */
$parametersOf = static fn (string $class, string $method): array => array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), (new ReflectionMethod($class, $method))->getParameters());

/**
 * A method's body as written.
 */
$bodyOf = static function (string $file, string $method): string {
    return preg_match('/function ' . preg_quote($method, '/') . '\(.*?\n    \}\n/s', (string) file_get_contents($file), $found) === 1 ? $found[0] : '';
};

// PS1
echo "PS1 no count is left\n";
$forms = [$configFile, $formsDir . '/item.xml', $formsDir . '/category.xml', $itemMenu, $listMenu];
$check('[PS1] ★ no count field in the Options, the product\'s and the category\'s Layouts tab, or a menu item', array_values(array_filter($forms, static fn (string $file): bool => simplexml_load_file($file)->xpath('//field[@name="item_related_count" or @name="related_count"]') !== [])), []);
$check('[PS1] ★ no language key of the count', array_values(array_filter(array_keys($strings), static fn (string $key): bool => str_contains($key, 'RELATED_COUNT'))), []);
$readers = array_keys(array_filter($sources($siteRoot) + $sources($adminSrc) + $sources($adminRoot . '/tmpl'), static fn (string $text): bool => preg_match('/related_count|RelatedProducts::(ALL|SHOWN_MAX|READ_MAX)\b/', $text) === 1));
$check('[PS1] ★ no reader of a count in the site or the administrator', $readers, []);
$check('[PS1] ★ visible() takes the product alone, the event its product and links, links() the database and the product; the event has no limit()', [
    $parametersOf(RelatedProducts::class, 'visible'),
    $parametersOf(RelatedResolveEvent::class, 'of'),
    $parametersOf(RelatedItems::class, 'links'),
    (new ReflectionClass(RelatedResolveEvent::class))->hasMethod('limit'),
    array_keys((new ReflectionClass(RelatedProducts::class))->getConstants()),
], [['itemId'], ['itemId', 'links'], ['db', 'itemId'], false, ['BATCH']]);
$relatedFile = $siteRoot . '/src/Service/Catalog/RelatedProducts.php';
$check('[PS1] the event a listener hears names every link, with no limit', array_keys((new ReflectionProperty(RelatedResolveEvent::class, 'arguments'))->getValue(RelatedResolveEvent::of(itemId: 7, links: [RelatedLink::to(8)]))), ['itemId', 'links']);

// PS2
echo "PS2 the related products have no rule of their own\n";
$visible = $bodyOf($relatedFile, 'visible');
$check('[PS2] ★ visible() reads the products through the listing\'s model by id and shows each one it returned, in the links\' order', [
    str_contains($visible, 'Models::create(ItemsModel::class'),
    str_contains($visible, "\$model->setState('filter.id', \$ids);"),
    preg_match('/foreach \(\$chunk as \$link\) \{\s*if \(isset\(\$byId\[\$link->itemId\]\)\) \{\s*\$shown\[\] = \$byId\[\$link->itemId\];\s*\}\s*\}/', $visible),
], [true, true, 1]);
$check('[PS2] ★ and no rule of its own: no stock rule, no judgement of a card after the read, no skip of a link, no limit', [
    preg_match('/StockVisibilityPolicy|stands\(|in_stock|continue;|break;|array_slice|count\(\$shown\)|LIMIT/', $visible),
    (new ReflectionClass(RelatedProducts::class))->hasMethod('stands'),
], [0, false]);

$product = new stdClass();
$product->fields = [
    (object) ['id' => 1, 'values' => [(object) ['id' => 11], (object) ['id' => 12]]],
    (object) ['id' => 2, 'values' => [(object) ['id' => 21], (object) ['id' => 22]]],
    (object) ['id' => 3, 'values' => [(object) ['id' => 31]]],
];
// Two published combinations: red small (11, 21) and blue large (12, 22); gift wrap (31) is an option.
$product->combinations = [(object) ['id' => 501, 'value_ids' => [11, 21]], (object) ['id' => 502, 'value_ids' => [12, 22]]];
$product->options = [(object) ['value_id' => 31]];
$choiceOf = static fn (RelatedLink $link): ?array => RelatedProducts::selectionOf(data: $product, link: $link);
$check('[PS2] ★ a link\'s choice is how its card opens: a published combination with its values, values carried together, an offered option', [
    $choiceOf(RelatedLink::to(9)->onCombination(502)),
    $choiceOf(RelatedLink::to(9)->withValue(1, 11)->withValue(2, 21)),
    $choiceOf(RelatedLink::to(9)->withValue(3, 31)),
], [
    ['selection' => [1 => 12, 2 => 22], 'optionValueIds' => []],
    ['selection' => [1 => 11, 2 => 21], 'optionValueIds' => []],
    ['selection' => [], 'optionValueIds' => [3 => 31]],
]);
$check('[PS2] ★ a combination no longer published, or values no combination carries together, give no choice: the card opens as the listing\'s does', [
    $choiceOf(RelatedLink::to(9)->onCombination(503)),
    $choiceOf(RelatedLink::to(9)->withValue(1, 11)->withValue(2, 22)),
    $choiceOf(RelatedLink::to(9)->onCombination(501)->withValue(2, 22)),
], [null, null, null]);
$check('[PS2] a link with no choice opens its card with none: visible() hands the model only the choices that stand', [
    str_contains($visible, '$selection = $link->isPreselected() && isset($data[$link->itemId]) ? self::selectionOf(data: $data[$link->itemId], link: $link) : null;'),
    str_contains($visible, "\$model->setState('card.selections', \$selections);"),
], [true, true]);

// PS3
echo "PS3 nothing to show, nothing drawn\n";
$part = $siteRoot . '/tmpl/item/default_related.php';
$drawn = static function (array $cards) use ($part): string {
    $stand = new class ($cards) {
        /** @param array<int, string> $relatedCards */
        public function __construct(public array $relatedCards)
        {
        }
    };
    $draw = \Closure::bind(function (string $file): string {
        ob_start();
        include $file;

        return (string) ob_get_clean();
    }, $stand, $stand::class);

    return $draw($part);
};
$check('[PS3] ★ a product with no related product to show draws no part at all, no heading, no list', $drawn([]), '');
$partText = $read($part);
$check('[PS3] the heading and the list are drawn after the part returns on none', [
    strpos($partText, 'if ($this->relatedCards === []) {') < strpos($partText, 'COM_ALFA_ITEM_RELATED_HEADING'),
    substr_count($partText, '<section'),
], [true, 1]);
$itemView = $siteRoot . '/src/View/Item/HtmlView.php';
$display = $bodyOf($itemView, 'display');
$check('[PS3] ★ the page asks for its related products on every full page, with no count to stop it, and keeps none when none shows', [
    str_contains($display, "if (RequestScalar::cmd(\$input, 'tmpl', '') === '' && !empty(\$this->item->id)) {\n            \$this->relatedCards = \$this->relatedCards(itemId: (int) \$this->item->id);"),
    preg_match('/\$shown = RelatedProducts::visible\(itemId: \$itemId\);\s*if \(\$shown === \[\]\) \{\s*return \[\];/', $bodyOf($itemView, 'relatedCards')),
], [true, 1]);

// PS4
echo "PS4 the list menu item's group of the product page\n";
$list = simplexml_load_file($listMenu);
$group = $list->xpath('//fields[@name="params"]/fieldset[@name="product_page"]')[0] ?? null;
$fieldsets = $names($list->xpath('//fields[@name="params"]/fieldset'));
$check('[PS4] ★ a group of its own after the list\'s Layouts, labelled Product page display, with its note', [
    \array_slice($fieldsets, -2),
    (string) ($group['label'] ?? ''),
    $strings[(string) ($group['label'] ?? '')] ?? null,
    $strings[(string) ($group['description'] ?? '')] ?? null,
], [
    ['layouts', 'product_page'],
    'COM_ALFA_MENU_FIELDSET_PRODUCT_PAGE',
    'Product page display',
    'These settings are for the product page opened through this menu item, not for the cards of the list.',
]);
$check('[PS4] ★ it holds the seven product page settings, in the single product menu item\'s order', $group === null ? [] : $names($group->xpath('field')), $seven);

/**
 * A field as written: its attributes and its options, comparable between files.
 */
$asWritten = static function (?\SimpleXMLElement $field): array {
    if ($field === null) {
        return [];
    }

    $attributes = [];

    foreach ($field->attributes() as $name => $value) {
        $attributes[$name] = (string) $value;
    }

    ksort($attributes);

    return ['attributes' => $attributes, 'options' => array_map(static fn (\SimpleXMLElement $option): array => [(string) $option['value'], (string) $option], $field->xpath('option'))];
};
$fieldIn = static fn (string $file, string $name): ?\SimpleXMLElement => simplexml_load_file($file)->xpath('//fields[@name="params"]//field[@name="' . $name . '"]')[0] ?? null;
$unequal = array_values(array_filter($seven, static fn (string $name): bool => $asWritten($fieldIn($listMenu, $name)) !== $asWritten($fieldIn($itemMenu, $name)) || $asWritten($fieldIn($listMenu, $name)) === []));
$check('[PS4] ★ each is the single product menu item\'s field, attribute for attribute and option for option', $unequal, []);
$check('[PS4] the list\'s Layouts keep the list\'s five, and no product page setting is anywhere else on the list menu item', [
    $names($list->xpath('//fields[@name="params"]/fieldset[@name="layouts"]/field')),
    array_values(array_diff($names($list->xpath('//fields[@name="params"]/fieldset[@name!="product_page"]/field')), array_diff($names($list->xpath('//fields[@name="params"]/fieldset[@name!="product_page"]/field')), $seven))),
], [['items_layout', 'items_card_layout', 'items_card_images_layout', 'items_card_images_count', 'items_categories_layout'], []]);

// PS5
echo "PS5 every menu item type and the Options carry the same seven\n";
$menuFiles = glob($siteRoot . '/tmpl/*/*.xml') ?: [];
$carrying = [];

foreach ($menuFiles as $file) {
    $carried = array_values(array_intersect($names(simplexml_load_file($file)->xpath('//fields[@name="params"]//field')), $seven));

    if ($carried !== []) {
        $carrying[basename(\dirname($file)) . '/' . basename($file)] = $carried === $seven && array_filter($seven, static fn (string $name): bool => $asWritten($fieldIn($file, $name)) !== $asWritten($fieldIn($itemMenu, $name))) === [];
    }
}

ksort($carrying);
$check('[PS5] ★ the menu item types with a product page setting carry all seven, equal: the single product and the products list', $carrying, ['item/default.xml' => true, 'items/default.xml' => true]);
$options = simplexml_load_file($configFile)->xpath('//fieldset[@name="layouts_item"]')[0] ?? null;

/**
 * A field's kind: its type, label and choices, the menu item's Use Global left out.
 */
$kindOf = static fn (?\SimpleXMLElement $field): array => $field === null ? [] : [
    (string) $field['type'],
    (string) $field['label'],
    array_values(array_filter(array_map(static fn (\SimpleXMLElement $option): string => (string) $option['value'], $field->xpath('option')), static fn (string $value): bool => $value !== '')),
];
$check('[PS5] ★ the Options carry the same seven in the same order, each of the same type, label and choices less Use Global', [
    $options === null ? [] : $names($options->xpath('field')),
    array_values(array_filter($seven, static fn (string $name): bool => $kindOf($options?->xpath('field[@name="' . $name . '"]')[0] ?? null) !== $kindOf($fieldIn($itemMenu, $name)))),
], [$seven, []]);

// PS6
echo "PS6 the two resolve through the list menu item\n";
// The list menu item's group, its fields as the file writes them, in the item's params as Joomla's menu item screen
// loads a layout's file. The group alone: the list's other settings load their choices from the shop's database.
$form = new Form('com_menus.item.test');
$form->load('<form><fields name="params">' . ($group?->asXML() ?: '') . '</fields></form>');
// A form's fields ask for the user, and those that show the shop's value for the Options; an editor with no rights
// of note stands in for the one saving, and the Options as a new shop has them.
$form->setCurrentUser(new User());
Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
$posted = ['params' => ['item_related_layout' => 'wide', 'item_sections' => 'tabs']];
$kept = $form->filter($posted);
$check('[PS6] ★ the menu item\'s form takes the two, validates them against their choices and keeps them on save', [
    $form->validate($kept) === true,
    (static function (array $kept): array {
        ksort($kept);

        return $kept;
    })(array_intersect_key((array) ($kept['params'] ?? []), $posted['params'])),
    $form->validate(['params' => ['item_sections' => 'carousel']]) === true,
], [true, ['item_related_layout' => 'wide', 'item_sections' => 'tabs'], false]);

$view = (new ReflectionClass(HtmlView::class))->newInstanceWithoutConstructor();
$chosen = new ReflectionMethod(HtmlView::class, 'chosen');

/**
 * The product page's choices with the list menu item active: the Options' with the menu item's parameters merged over
 * them, as SiteApplication::getParams() merges the active menu item's (MenuItem::getParams(), Registry::merge()).
 *
 * @return array{related: string, sections: string}
 */
$pageOf = static function (array $menuParams, array $own = [], array $category = []) use ($view, $chosen): array {
    $menuItem = new MenuItem(['id' => 101, 'query' => ['option' => 'com_alfa', 'view' => 'items', 'category_id' => '5'], 'params' => json_encode($menuParams)]);
    $params = (new Registry(['item_related_layout' => 'default', 'item_sections' => 'stacked']))->merge($menuItem->getParams());
    $item = new stdClass();
    $item->layouts = $own;
    $item->id_category_default = 5;
    $item->categories = [5 => ['name' => 'Category', 'media' => [], 'layouts' => $category]];
    (new ReflectionProperty(HtmlView::class, 'item'))->setValue($view, $item);
    (new ReflectionProperty(HtmlView::class, 'params'))->setValue($view, $params);

    return [
        'related' => $chosen->invoke($view, 'related', 'item_related_layout'),
        'sections' => $chosen->invoke($view, 'sections', 'item_sections'),
    ];
};
$saved = (array) ($kept['params'] ?? []);
$check('[PS6] ★ a product and category that set none take the list menu item\'s two', $pageOf($saved), ['related' => 'wide', 'sections' => 'tabs']);
$check('[PS6] ★ Use Global on the list menu item gives the Options\'', $pageOf(['item_related_layout' => '', 'item_sections' => '']), ['related' => 'default', 'sections' => 'stacked']);
$check('[PS6] ★ the product\'s own and then its default category\'s still come first', $pageOf($saved, ['related' => 'compact'], ['sections' => 'accordion']), ['related' => 'compact', 'sections' => 'accordion']);
$check('[PS6] the page reads them through the page\'s options, Joomla\'s merge of the active menu item, with no resolver of their own', [
    str_contains($display, '$this->params = PageParams::of($app);'),
    str_contains($read($siteRoot . '/src/Helper/PageParams.php'), "\$app->getParams('com_alfa')"),
    str_contains($display, "\$this->chosen(key: 'related', param: 'item_related_layout')"),
    str_contains($display, "\$this->chosen(key: 'sections', param: 'item_sections')"),
], [true, true, true, true]);

// PS7
echo "PS7 the list's cards read none of them\n";
$listing = [$siteRoot . '/src/View/Items/HtmlView.php', $siteRoot . '/src/Model/ItemsModel.php', ...(glob($siteRoot . '/tmpl/items/*.php') ?: [])];
$asking = array_values(array_filter($listing, static fn (string $file): bool => preg_match("/'(" . implode('|', $seven) . ")'/", (string) file_get_contents($file)) === 1));
$check('[PS7] ★ the list\'s view, model and templates ask for none of the seven', array_map('basename', $asking), []);

// PS8
echo "PS8 the words\n";
$viewText = $read($itemView);
$check('[PS8] the view says the menu level is the active menu item, which follows the address through the listing\'s category, and not that the page never depends on the way in', [
    str_contains($viewText, 'NEVER depends on the navigation path'),
    str_contains($viewText, 'ACTIVE MENU ITEM'),
    str_contains($viewText, 'CategoryAncestry::linkCategory()'),
    str_contains($viewText, 'the page looks the same at its one address, whichever list opened it'),
], [false, true, true, false]);

// PS9
echo "PS9 the payment and shipping methods have no setting of the page\n";
$itemPage = $read($siteRoot . '/tmpl/item/default.php');
$check('[PS9] ★ no field in the Options or either menu item, no language key, no reader', [
    'options' => \count(simplexml_load_file($adminRoot . '/config.xml')->xpath('//field[@name="item_methods"]') ?: []),
    'menus' => \count(simplexml_load_file($itemMenu)->xpath('//field[@name="item_methods"]') ?: []) + \count(simplexml_load_file($listMenu)->xpath('//field[@name="item_methods"]') ?: []),
    'keys' => array_values(array_filter(array_keys($strings), static fn (string $key): bool => str_contains($key, 'ITEM_METHODS'))),
    'readers' => array_map('basename', array_keys(array_filter(
        $sources($siteRoot) + $sources($adminSrc) + $sources($adminRoot . '/tmpl'),
        static fn (string $text): bool => str_contains($text, 'item_methods') || str_contains($text, 'methodsShown'),
    ))),
], ['options' => 0, 'menus' => 0, 'keys' => [], 'readers' => []]);
$check('[PS9] ★ the buy box draws each kind\'s block by each method\'s own switch, unless a page section the product shows holds the whole block', [
    str_contains($itemPage, "<?php if (!PageSections::holds(\$this->item, TextTokens::PAYMENT)): ?>\n        <?php echo Layout::render('item.methods', ['item' => \$this->item, 'kind' => 'payment', 'heading' => true]); ?>"),
    str_contains($itemPage, "<?php if (!PageSections::holds(\$this->item, TextTokens::SHIPPING)): ?>\n        <?php echo Layout::render('item.methods', ['item' => \$this->item, 'kind' => 'shipment', 'heading' => true]); ?>"),
], [true, true]);

// PS10
echo "PS10 a link to a sold-out variant of a product that sells in another\n";
// The product: red small (501) sold out, blue large (502) in stock, red small first in order and set as its default;
// the link names red small. Each read once with the shop hiding products out of stock and once without.
$selling = clone $product;
$selling->combinations = [
    (object) ['id' => 501, 'value_ids' => [11, 21], 'in_stock' => false, 'ordering' => 1, 'default_on' => 1],
    (object) ['id' => 502, 'value_ids' => [12, 22], 'in_stock' => true, 'ordering' => 2, 'default_on' => 0],
];
$soldOutLink = RelatedLink::to(9)->onCombination(501);
$opened = [];

foreach (['hiding' => StockVisibilityPolicy::ACTION_HIDE_OUT_OF_STOCK, 'not hiding' => StockVisibilityPolicy::ACTION_NONE] as $shop => $action) {
    Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => json_encode(['stock_action' => $action])])]);
    $choice = RelatedProducts::selectionOf(data: $selling, link: $soldOutLink);
    // As the listing opens a preselected card (ItemsModel): the link's dimensions constrain it, drawn or not.
    $card = CombinationResolver::resolve($selling->fields, $selling->combinations, $choice['selection'] ?? [], array_keys($choice['selection'] ?? []));
    $opened[$shop] = [
        'the shop hides' => (new StockVisibilityPolicy())->globalAction() === StockVisibilityPolicy::ACTION_HIDE_OUT_OF_STOCK,
        'with no link' => CombinationResolver::defaultSelection($selling->fields, $selling->combinations),
        'the link\'s choice' => $choice,
        'opens on' => $card->activeCombination->id ?? null,
        'complete' => $card->complete,
        'to the cart' => $card->canAddToCart,
    ];
}

Components::set(['com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
$want = [
    'with no link' => [1 => 12, 2 => 22],
    'the link\'s choice' => ['selection' => [1 => 11, 2 => 21], 'optionValueIds' => []],
    'opens on' => 501,
    'complete' => true,
    'to the cart' => false,
];
$check('[PS10] ★ the card opens on the link\'s sold-out variant, complete and not to be added to the cart, where with no link it opens on the selling one: the shop hiding products out of stock', $opened['hiding'], ['the shop hides' => true] + $want);
$check('[PS10] ★ and the same with the shop not hiding them', $opened['not hiding'], ['the shop hides' => false] + $want);

echo "\nproduct page settings: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

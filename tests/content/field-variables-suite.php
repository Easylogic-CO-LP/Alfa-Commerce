<?php

/**
 * A PRODUCT'S FIELDS AND DETAILS IN A TEXT: {afield ID}, {afield ID item=ID show=...} AND {aproduct DETAIL}.
 *
 * Alfa Commerce's system plugin draws the shop's variables in a text that runs Joomla's content plugins
 * (TextVariables, through the layouts tokens/afield.php and tokens/aproduct.php). {afield 3} shows the name of field 3
 * and the values a product carries for it; show=value the values only, show=label the name only. On a product page
 * (the context com_alfa.item, the page's product set by its view) a variable without item= names the page's product;
 * with item= it names that product in any text. A field the product has no value of, a product the visitor cannot
 * open or a variable that names no product prints nothing. A field the customer chooses shows the values the product
 * offers, its published variants' and its options'. The values of a text's products come in one read, never one per
 * variable. Every arm runs the real path: the text through HTMLHelper::_('content.prepare') with the system plugin
 * as installed and enabled.
 *
 *   [AF1] ★ own product: on its page, {afield N show=value} shows the page's product's values in the product's order,
 *         joined as its specifications join them; {afield N} its name and its values; show=label its name only; a
 *         name is escaped.
 *   [AF2] ★ item=ID: in an article, a variable shows the product it names; an unpublished product, a product restricted
 *         to another group and a product that does not exist print nothing.
 *   [AF3] ★ nothing to show: a number no field has, a field the product does not carry, a variable without item=
 *         outside a product page, and a product page's variable on another view print nothing; a text without a
 *         variable is left as it is.
 *   [AF4] ★ many variables, one query: forty variables naming five products and three fields read the products' field
 *         values in one batch; the same text again reads none.
 *   [AF5] the display limit: the products a text names beyond the first TextVariables::PRODUCTS_PER_TEXT print
 *         nothing and are not read; the page's product is not counted and still shows.
 *   [AF6] ★ a meta description made from a text (AlfaHelper::metaDescription()) keeps its words and drops every
 *         variable and plugin token ({afield}, {loadmodule}, {loadmoduleid}, {loadposition}, {emailcloak=off}) and
 *         the markup; the product page with no meta description of its own describes itself that way, before the
 *         plugins run; the category and manufacturer pages use the same helper.
 *   [AF7] ★ a value of a product named with item= reads exactly as the product's Specifications table names it, in a
 *         language other than the default.
 *   [AF8] ★ a product's, category's or manufacturer's text shown outside its own page never shows a variable as typed
 *         (AlfaHelper::withoutPluginTokens(), the search's PlainText::fromHtml(), the search index's document, the
 *         modules and the manufacturers list); the REST API's translated read returns the text as stored. Only the
 *         variables and Joomla's own tags are tokens: "sizes {S M}" stays.
 *   [AF9] ★ a category's page and a manufacturer's page run their description through the content plugins, in the
 *         contexts com_alfa.category and com_alfa.manufacturer, once in a request, after their meta description.
 *   [AF10] ★ a field the customer chooses shows the values the product offers: its published variants' values, each
 *         once, in the variants' order; an unpublished variant's value does not show.
 *   [AF11] ★ {aproduct DETAIL}: the product's SKU, weight with its unit and the page language's decimal mark, and its
 *         dimensions; a weight of 0 and sizes of 0 print nothing, their name included.
 *   [AF12] ★ a line or a paragraph a variable leaves empty goes; the shop's own words beside a variable stay.
 *   [AF13] ★ a product whose field values come only from its variants (Black / S, White / M, Navy / S, an unpublished
 *         Red / M), its colour marked as a specification: the variables print Black, White, Navy and S, M, as its page
 *         offers them, and the editor's window (ItemfieldsModel::productValues()) lists exactly those values; the
 *         window knows a published product prints and an unpublished one does not (VisibleProducts::out()).
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: one published category, four products of this run's own (two published, one priced for its page, one
 * unpublished, one published and restricted to the Super Users group), a fifth with two variants (one unpublished),
 * and five choice fields scoped to the category, three of them informational, with the values the products carry, and
 * for [AF13] a product of four variants made of two more fields, one of them informational; all
 * written inside the fixture transaction and rolled back. Nothing survives the run and no shop stock is read or moved.
 * The visitor is a guest. [AF7] reads in a second content language when the site has one, else in the default.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/field-variables-suite.php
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
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemfieldsModel;
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchHit;
use Alfa\Component\Alfa\Administrator\Service\Search\PlainText;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchDocumentBuilder;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEntity;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Service\Catalog\FieldValues;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductDetails;
use Alfa\Component\Alfa\Site\Service\Catalog\VisibleProducts;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->getLanguage()->load('com_alfa', JPATH_SITE);

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

// The system plugin draws the variables on onContentPrepare: subscribed as a web request subscribes it.
PluginHelper::importPlugin('system', 'alfasync');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

echo "A product's fields and details in a text\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

/** The request of a page: the product view of a product (its view sets the page's product), or another view. */
$onPage = static function (string $option, string $view, int $id) use ($app): void {
    $input = $app->getInput();
    $input->set('option', $option);
    $input->set('view', $view);
    $input->set('id', $id);
    PageProduct::set($option === 'com_alfa' && $view === 'item' && $id > 0 ? (object) ['id' => $id] : null);
};

/** A text as the content plugins leave it, in a context, with nothing remembered from an earlier arm. */
$prepare = static function (string $text, string $context, bool $fresh = true): string {
    if ($fresh) {
        FieldValues::forget();
        ProductDetails::forget();
    }

    return (string) HTMLHelper::_('content.prepare', $text, '', $context);
};

/** The statements a call runs that read the products' specification values. */
$reads = static function (callable $call) use ($db): array {
    $monitor = new DebugMonitor();
    $db->setMonitor($monitor);

    try {
        $result = $call();
    } finally {
        $db->setMonitor(null);
    }

    return [$result, \count(array_filter($monitor->getLogs(), static fn (string $sql): bool => str_contains($sql, 'alfa_item_info_values')))];
};

/** A field variable's markup: the values only, the name only, or both, as tokens/afield.php draws them. */
$span = static fn (array $field, string $html): string => '<span class="afield" data-field-id="' . (int) $field['field_id'] . '"><span class="afield-values">' . $html . '</span></span>';
$both = static fn (array $field, string $label, string $html): string => '<span class="afield" data-field-id="' . (int) $field['field_id'] . '"><span class="afield-label">' . $label . '</span>: <span class="afield-values">' . $html . '</span></span>';
$named = static fn (array $field, string $label): string => '<span class="afield" data-field-id="' . (int) $field['field_id'] . '"><span class="afield-label">' . $label . '</span></span>';

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'AF' . $run);
$fx->begin();

try {
    $category = $fx->category(state: 1);
    $own = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->price(itemId: $own, combinationId: null, value: 10.0);
    $other = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $hidden = $fx->item(columns: ['state' => 0, 'manage_stock' => 0, 'id_category_default' => $category]);
    $restricted = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->restrictToGroup(itemId: $restricted, groupId: $fx->superUserGroupId());

    $colour = $fx->choiceField(values: ['Red', 'Blue'], categoryId: $category);
    $size = $fx->choiceField(values: ['XL & XXL'], categoryId: $category);
    $material = $fx->choiceField(values: ['Wool'], categoryId: $category);
    $fabric = $fx->choiceField(values: ['Linen', 'Unnamed', 'Elsewhere'], categoryId: $category);

    // Colour, size and fabric are specifications; material stays a field the buyer answers.
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('informational') . ' = 1'
        . ' WHERE ' . $db->quoteName('id') . ' IN (' . (int) $colour['field_id'] . ', ' . (int) $size['field_id'] . ', ' . (int) $fabric['field_id'] . ')',
    )->execute();

    /** The content languages that have a language table of an entity, as lower-snake tags. */
    $langTags = static function (string $base): array {
        $tags = [];

        foreach (array_keys(LanguageHelper::getLanguages('lang_code') ?: []) as $code) {
            $tag = MultilingualHelper::normaliseTag(tag: (string) $code);

            if (MultilingualHelper::hasLanguageTable(tableName: $base, langTag: $tag)) {
                $tags[] = $tag;
            }
        }

        return $tags;
    };

    // The fabric's names: Linen in the default language only, Unnamed in none, Elsewhere only in a third language when
    // the site has one (else in none). The language [AF7] reads in: a second one when the site has it.
    $default = MultilingualHelper::getDefaultLanguageTag();
    $valueTags = $langTags('#__alfa_item_field_values');
    $others = array_values(array_diff($valueTags, [$default]));
    $reading = $others[0] ?? $default;
    $third = $others[1] ?? '';
    $names = [
        (int) $fabric['values']['Linen'] => static fn (string $tag): string => $tag === $default ? 'Linen' : '',
        (int) $fabric['values']['Unnamed'] => static fn (string $tag): string => '',
        (int) $fabric['values']['Elsewhere'] => static fn (string $tag): string => $tag === $third ? 'Elsewhere' : '',
    ];

    foreach ($valueTags as $tag) {
        foreach ($names as $valueId => $name) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_item_field_values_' . $tag) . ' SET ' . $db->quoteName('name') . ' = ' . $db->quote($name($tag))
                . ' WHERE ' . $db->quoteName('id_item_field_value') . ' = ' . $valueId,
            )->execute();
        }
    }

    $carry = static function (int $itemId, array $valueIds) use ($db): void {
        foreach (array_values($valueIds) as $ordering => $valueId) {
            $db->setQuery(
                'INSERT INTO ' . $db->quoteName('#__alfa_item_info_values') . ' (' . implode(', ', $db->quoteName(['item_id', 'value_id', 'ordering'])) . ')'
                . ' VALUES (' . $itemId . ', ' . (int) $valueId . ', ' . $ordering . ')',
            )->execute();
        }
    };

    $carry($own, [$colour['values']['Red'], $colour['values']['Blue'], $size['values']['XL & XXL'], $material['values']['Wool']]);
    $carry($other, [$colour['values']['Blue'], $fabric['values']['Linen'], $fabric['values']['Unnamed'], $fabric['values']['Elsewhere']]);
    $carry($hidden, [$colour['values']['Red']]);
    $carry($restricted, [$colour['values']['Red']]);

    $colourId = (int) $colour['field_id'];
    $sizeId = (int) $size['field_id'];
    $materialId = (int) $material['field_id'];
    $fabricId = (int) $fabric['field_id'];
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_items'))->loadResult();
    $noField = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_item_fields'))->loadResult();

    // The fields and values exist before any product is read: the catalogue keeps what a product carries per request.
    ItemFieldsHelper::clearCache();
    $colourName = htmlspecialchars(FieldValues::labels(fieldIds: [$colourId])[$colourId] ?? '', ENT_QUOTES, 'UTF-8');

    // [AF1] The page's own product.
    $onPage('com_alfa', 'item', $own);
    check(
        '[AF1] ★ on its page, show=value shows the product\'s values in its order, joined as its specifications join them',
        $prepare('<p>Colour: {afield ' . $colourId . ' show=value}.</p>', 'com_alfa.item'),
        '<p>Colour: ' . $span($colour, 'Red, Blue') . '.</p>',
    );
    check(
        '[AF1] ★ without show= the field\'s name and its values; show=label its name only',
        [$prepare('<p>{afield ' . $colourId . '}</p>', 'com_alfa.item'), $prepare('<p>{afield ' . $colourId . ' show=label}</p>', 'com_alfa.item')],
        ['<p>' . $both($colour, $colourName, 'Red, Blue') . '</p>', '<p>' . $named($colour, $colourName) . '</p>'],
    );
    check(
        '[AF1] ★ a value\'s name is escaped',
        $prepare('{afield ' . $sizeId . ' show=value}', 'com_alfa.item'),
        $span($size, 'XL &amp; XXL'),
    );

    // [AF2] item=ID anywhere.
    $onPage('com_content', 'article', 1);
    check(
        '[AF2] ★ in an article, item= shows the product it names',
        $prepare('A {afield ' . $colourId . ' item=' . $other . ' show=value} B {afield ' . $colourId . ' show=value item=' . $own . '}', 'com_content.article'),
        'A ' . $span($colour, 'Blue') . ' B ' . $span($colour, 'Red, Blue'),
    );
    check(
        '[AF2] ★ an unpublished product, a product restricted to another group and a product that does not exist print nothing',
        $prepare('[{afield ' . $colourId . ' item=' . $hidden . '}|{afield ' . $colourId . ' item=' . $restricted . '}|{afield ' . $colourId . ' item=' . $missing . '}]', 'com_content.article'),
        '[||]',
    );

    // [AF3] Nothing to show.
    $onPage('com_alfa', 'item', $own);
    check(
        '[AF3] ★ a number no field has and a field the product does not offer print nothing',
        $prepare('[{afield ' . $noField . '}|{afield ' . $materialId . '}]', 'com_alfa.item'),
        '[|]',
    );
    $onPage('com_content', 'article', 1);
    check(
        '[AF3] ★ a variable without item= outside a product page prints nothing',
        $prepare('[{afield ' . $colourId . '}]', 'com_content.article'),
        '[]',
    );
    $onPage('com_alfa', 'items', 0);
    check(
        '[AF3] a product page\'s variable drawn on another view names no product',
        $prepare('[{afield ' . $colourId . '}]', 'com_alfa.item'),
        '[]',
    );
    check('[AF3] a text without a variable is left as it is', $prepare('<p>{afields ' . $colourId . '} stays.</p>', 'com_content.article'), '<p>{afields ' . $colourId . '} stays.</p>');

    // [AF4] Many variables, one query.
    $onPage('com_content', 'article', 1);
    $products = [$own, $other, $hidden, $restricted, $missing];
    $fields = [$colourId, $sizeId, $noField];
    $text = '';

    for ($i = 0; $i < 40; $i++) {
        $text .= '{afield ' . $fields[$i % 3] . ' show=value item=' . $products[$i % 5] . '}|';
    }

    [$first, $firstReads] = $reads(static fn (): string => $prepare($text, 'com_content.article'));
    [$again, $againReads] = $reads(static fn (): string => $prepare($text, 'com_content.article', false));
    check('[AF4] ★ forty variables naming five products and three fields read the products\' values in one statement', $firstReads, 1);
    check('[AF4] ★ the same text again reads none, and reads the same', [$againReads, $again], [0, $first]);
    // The first fifteen variables name each pair of a field and a product once: only the product's own values show.
    check(
        '[AF4] and each variable shows its own product\'s values, or nothing',
        \array_slice(explode('|', $first), 0, 15),
        [$span($colour, 'Red, Blue'), '', '', '', '', '', $span($colour, 'Blue'), '', '', '', $span($size, 'XL &amp; XXL'), '', '', '', ''],
    );

    // [AF5] The display limit.
    $onPage('com_alfa', 'item', $own);
    $text = '';

    for ($i = 1; $i <= TextVariables::PRODUCTS_PER_TEXT; $i++) {
        $text .= '{afield ' . $colourId . ' item=' . ($missing + $i) . '}';
    }

    [$limited, $limitedReads] = $reads(static fn (): string => $prepare($text . '[{afield ' . $colourId . ' item=' . $other . '}|{afield ' . $colourId . ' show=value}]', 'com_alfa.item'));
    check('[AF5] a product named beyond the display limit prints nothing; the page\'s own product still shows', $limited, '[|' . $span($colour, 'Red, Blue') . ']');
    check('[AF5] the products of the text are still read in one statement', $limitedReads, 1);

    // [AF6] The meta description made from a text.
    $written = '<p>Soft wool {afield ' . $colourId . '} jumper{afield ' . $colourId . ' item=' . $other . '}.</p>'
        . '<p>{loadmodule mod_custom,Promo}{loadmoduleid 5} {loadposition banner}{emailcloak=off}</p>';
    check('[AF6] ★ a meta description made from a text keeps its words and drops every plugin token and the markup', AlfaHelper::metaDescription(text: $written), 'Soft wool jumper.');
    check('[AF6] a text of tokens only makes none, so the menu item\'s stays', AlfaHelper::metaDescription(text: '<p>{afield ' . $colourId . '}</p>{loadposition banner}'), '');

    // The product page itself: the own product has no meta description of its own, and the tokens in its short
    // description, in every language.
    foreach ($langTags('#__alfa_items') as $tag) {
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__alfa_items_' . $tag) . ' SET ' . $db->quoteName('short_desc') . ' = ' . $db->quote($written)
            . ', ' . $db->quoteName('meta_desc') . " = '' WHERE " . $db->quoteName('id_item') . ' = ' . $own,
        )->execute();
    }

    $params = ComponentHelper::getParams('com_alfa');
    $cacheCategories = $params->get('cache_categories');
    $params->set('cache_categories', 0);

    try {
        $onPage('com_alfa', 'item', $own);
        $page = $factory->createModel('Item', 'Site', ['ignore_request' => true])->getItem($own);
        $view = $factory->createView('Item', 'Site', 'Html');
        $view->setDocument($app->getDocument());
        (function () use ($page): void {
            $this->item = $page;
            $this->params = new Registry();
            $this->category_id = 0;
            $this->_prepareDocument();
        })->call($view);
        $described = (string) $app->getDocument()->getDescription();
    } finally {
        $cacheCategories === null ? $params->remove('cache_categories') : $params->set('cache_categories', $cacheCategories);
    }

    check(
        '[AF6] ★ the product page with no meta description of its own describes itself with its short description\'s words: no token, no markup, none of the values a token shows',
        [$described, str_contains($described, 'Red')],
        ['Soft wool jumper.', false],
    );

    $sources = [];

    foreach (['Item', 'Items', 'Manufacturer'] as $name) {
        $sources[$name] = (string) @file_get_contents(JPATH_SITE . '/components/com_alfa/src/View/' . $name . '/HtmlView.php');
    }

    check(
        '[AF6] the product, category and manufacturer pages make their meta description with the one helper',
        array_map(static fn (string $code): bool => str_contains($code, 'AlfaHelper::metaDescription(text:') && !str_contains($code, 'cleanContent('), $sources),
        ['Item' => true, 'Items' => true, 'Manufacturer' => true],
    );
    check(
        '[AF6] the product page makes it before the content plugins run on the short description',
        strpos($sources['Item'], '$this->_prepareDocument();') < strpos($sources['Item'], 'ContentPrepare::text('),
        true,
    );

    // [AF7] A value's name, as the Specifications table names it. Each side reads its names afresh.
    $onPage('com_content', 'article', 1);
    MultilingualHelper::setContentLanguage($reading);

    try {
        ItemFieldsHelper::clearCache();
        $fabricText = $prepare('{afield ' . $fabricId . ' item=' . $other . ' show=value}', 'com_content.article');
        ItemFieldsHelper::clearCache();
        $table = array_values(array_map(
            static fn (object $value): string => (string) $value->display_name,
            array_filter(
                (array) ItemFieldsHelper::getDataForItem(itemId: $other)->informational,
                static fn (object $value): bool => (int) $value->item_field_id === $fabricId,
            ),
        ));
    } finally {
        MultilingualHelper::setContentLanguage(null);
        ItemFieldsHelper::clearCache();
    }

    check(
        '[AF7] ★ in ' . $reading . ', a value named in the default language only shows that name and a value named in none its number, in the Specifications table',
        \array_slice($table, 0, 2),
        ['Linen', '#' . (int) $fabric['values']['Unnamed']],
    );
    check(
        '[AF7] ★ and every value of the variable reads exactly as the table names it' . ($third !== '' ? ' (one named only in ' . $third . ')' : ''),
        $fabricText,
        $span($fabric, htmlspecialchars(implode(', ', $table), ENT_QUOTES, 'UTF-8')),
    );

    // [AF8] A text shown outside its own page.
    $html = '<p>Soft <b>wool</b> {afield ' . $colourId . '}{loadmoduleid 5}</p><p>{loadposition banner} warm.</p>';
    check('[AF8] ★ the one helper keeps the HTML and takes every variable and plugin token out', AlfaHelper::withoutPluginTokens(html: $html), '<p>Soft <b>wool</b> </p><p> warm.</p>');
    check('[AF8] ★ the search\'s plain text drops them too', PlainText::fromHtml($html), 'Soft wool warm.');
    check(
        '[AF8] ★ only the plugins\' own tags are tokens: text the shop writes in braces stays',
        [
            AlfaHelper::withoutPluginTokens(html: '<p>Sizes {S M}, {1} and {afields x}{loadposition banner}{aitem 12}{acategory 5 count=2}{apayment}</p>'),
            PlainText::fromHtml('<p>Sizes {S M} {afield ' . $colourId . ' show=value}</p>'),
            AlfaHelper::metaDescription(text: '<p>Sizes {S M}{emailcloak=off}</p>'),
        ],
        ['<p>Sizes {S M}, {1} and {afields x}</p>', 'Sizes {S M}', 'Sizes S M'],
    );

    // The search index's document of the own product, whose short and full descriptions hold tokens in every
    // language, and a search result's line made from its row.
    foreach ($langTags('#__alfa_items') as $tag) {
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__alfa_items_' . $tag) . ' SET ' . $db->quoteName('full_desc') . ' = ' . $db->quote($html)
            . ' WHERE ' . $db->quoteName('id_item') . ' = ' . $own,
        )->execute();
    }

    $indexed = (new SearchDocumentBuilder($db))->buildDocument($own, $default);
    $indexText = $indexed === null ? null : $indexed->descriptions->short . ' | ' . $indexed->descriptions->full;
    check(
        '[AF8] ★ the search index\'s document holds the texts\' words and no variable: a search for "afield" finds no product by them',
        $indexText === null ? null : [$indexText, (bool) preg_match('/afield|loadmodule|loadposition|emailcloak/i', $indexText)],
        ['Soft wool jumper. | Soft wool warm.', false],
    );
    $hit = CatalogSearchHit::fromRow(SearchEntity::ITEM, (object) ['id' => $own, 'name' => 'Jumper', 'short_desc' => $written]);
    check('[AF8] a search result\'s line holds no token either', $hit->description, 'Soft wool jumper.');

    $files = [
        'the search module\'s result lines' => [JPATH_SITE . '/modules/mod_alfa_search/tmpl/result.php', 'AlfaHelper::metaDescription(text:', 3],
        'the catalogue module\'s category cards' => [JPATH_SITE . '/modules/mod_alfa_catalog/src/Provider/CategoriesProvider.php', 'AlfaHelper::withoutPluginTokens(html:', 1],
        'the manufacturers list' => [JPATH_SITE . '/components/com_alfa/tmpl/manufacturers/default.php', 'AlfaHelper::withoutPluginTokens(html:', 1],
    ];
    $uses = [];

    foreach ($files as $place => [$file, $call, $times]) {
        $code = (string) @file_get_contents($file);
        $uses[$place] = substr_count($code, $call) === $times && !str_contains($code, 'cleanContent(');
    }

    check('[AF8] the places that show these texts without the content plugins use the helper', $uses, array_fill_keys(array_keys($files), true));
    check(
        '[AF8] the translated read the REST API answers with returns the text as stored, tokens included',
        MultilingualHelper::getTranslatedValue(id: $own, tableName: '#__alfa_items', primaryColumnName: 'id_item', field: 'full_desc', langTag: $default),
        $html,
    );

    // [AF9] A category's page and a manufacturer's page.
    $onPage('com_alfa', 'items', 0);
    FieldValues::forget();
    $described = '<p>In {afield ' . $colourId . ' item=' . $other . ' show=value}{afield ' . $colourId . '}.</p>';
    $prepared = [
        ContentPrepare::CATEGORY_CONTEXT => ContentPrepare::text(text: $described, context: ContentPrepare::CATEGORY_CONTEXT),
        ContentPrepare::MANUFACTURER_CONTEXT => ContentPrepare::text(text: $described, context: ContentPrepare::MANUFACTURER_CONTEXT),
    ];
    check(
        '[AF9] ★ on a category\'s or a manufacturer\'s page a variable naming a product shows its values, one naming no product nothing',
        $prepared,
        array_fill_keys([ContentPrepare::CATEGORY_CONTEXT, ContentPrepare::MANUFACTURER_CONTEXT], '<p>In ' . $span($colour, 'Blue') . '.</p>'),
    );
    $memo = (new ReflectionProperty(ContentPrepare::class, 'prepared'))->getValue();
    check(
        '[AF9] each text is prepared once in a request, per context',
        [isset($memo[ContentPrepare::CATEGORY_CONTEXT][$described]), isset($memo[ContentPrepare::MANUFACTURER_CONTEXT][$described])],
        [true, true],
    );

    $pages = [
        'the category\'s page' => [$sources['Items'], 'ContentPrepare::text(text: (string) ($this->category->desc ?? \'\'), context: ContentPrepare::CATEGORY_CONTEXT)'],
        'the manufacturer\'s page' => [$sources['Manufacturer'], 'ContentPrepare::text(text: (string) ($this->item->desc ?? \'\'), context: ContentPrepare::MANUFACTURER_CONTEXT)'],
    ];
    $order = [];

    foreach ($pages as $page => [$code, $call]) {
        $document = strpos($code, '$this->_prepareDocument();');
        $runs = strpos($code, $call);
        $order[$page] = $document !== false && $runs !== false && $document < $runs;
    }

    check('[AF9] ★ both pages run the plugins on the description after their meta description was made from it as written', $order, array_fill_keys(array_keys($pages), true));

    // [AF10] A field the customer chooses: the values the product offers.
    $tone = $fx->choiceField(values: ['Grey', 'Navy', 'Olive'], categoryId: $category);
    $toneId = (int) $tone['field_id'];
    $variants = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);

    foreach ([['Navy', 1, 1], ['Grey', 1, 2], ['Olive', 0, 3], ['Navy', 1, 4]] as [$valueName, $state, $ordering]) {
        $fx->linkValues(combinationId: $fx->combination(itemId: $variants, columns: ['state' => $state, 'ordering' => $ordering]), valueIds: [$tone['values'][$valueName]]);
    }

    ItemFieldsHelper::clearCache();
    $onPage('com_content', 'article', 1);
    check(
        '[AF10] ★ a field the customer chooses shows the values its published variants offer, each once, in the variants\' order; an unpublished variant\'s value does not show',
        $prepare('{afield ' . $toneId . ' item=' . $variants . ' show=value}', 'com_content.article'),
        $span($tone, 'Navy, Grey'),
    );

    // [AF11] A product's details.
    $detailed = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => 'AF-' . $run . '-SKU', 'weight' => 0.6, 'width' => 40, 'height' => 30, 'depth' => 5]);
    $bare = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $mark = Joomla\CMS\Language\Text::_('DECIMALS_SEPARATOR');
    $detail = static fn (string $name, string $label, string $value): string => '<span class="aproduct" data-detail="' . $name . '">'
        . ($label === '' ? '' : '<span class="aproduct-label">' . $label . '</span>: ')
        . '<span class="aproduct-value">' . $value . '</span></span>';
    check(
        '[AF11] ★ the SKU, the weight with its unit and the decimal mark of the page\'s language, the dimensions',
        [
            $prepare('{aproduct sku item=' . $detailed . ' show=value}', 'com_content.article'),
            $prepare('{aproduct weight item=' . $detailed . '}', 'com_content.article'),
            $prepare('{aproduct dimensions item=' . $detailed . ' show=value}', 'com_content.article'),
        ],
        [
            $detail('sku', '', 'AF-' . $run . '-SKU'),
            $detail('weight', htmlspecialchars(Joomla\CMS\Language\Text::_('COM_ALFA_VARIABLE_DETAIL_WEIGHT'), ENT_QUOTES, 'UTF-8'), htmlspecialchars(Joomla\CMS\Language\Text::sprintf('COM_ALFA_VARIABLE_UNIT_KG', '0' . $mark . '6'), ENT_QUOTES, 'UTF-8')),
            $detail('dimensions', '', htmlspecialchars(Joomla\CMS\Language\Text::sprintf('COM_ALFA_VARIABLE_UNIT_CM', '40 x 30 x 5'), ENT_QUOTES, 'UTF-8')),
        ],
    );
    check(
        '[AF11] ★ a weight of 0 and sizes of 0 print nothing, their name included',
        $prepare('[{aproduct weight item=' . $bare . '}|{aproduct dimensions item=' . $bare . '}]', 'com_content.article'),
        '[|]',
    );

    // [AF12] The lines a variable leaves empty.
    $onPage('com_alfa', 'item', $own);
    check(
        '[AF12] ★ a paragraph a variable leaves empty goes; one that shows stays, and so do the shop\'s own words beside an empty one',
        $prepare("<p>{afield " . $colourId . " show=value}</p>\n<p>{afield " . $fabricId . "}</p>\n<p>Fit: {afield " . $fabricId . " show=value}</p>", 'com_alfa.item'),
        '<p>' . $span($colour, 'Red, Blue') . "</p>\n<p>Fit: </p>",
    );

    // [AF13] A product whose fields carry values only through its variants, the colour marked as a specification (as a
    // shop may mark it) but used to build them: Black / S, White / M, Navy / S, and an unpublished Red / M.
    $shade = $fx->choiceField(values: ['Black', 'White', 'Navy', 'Red'], categoryId: $category);
    $fit = $fx->choiceField(values: ['S', 'M'], categoryId: $category);
    $shadeId = (int) $shade['field_id'];
    $fitId = (int) $fit['field_id'];
    $db->setQuery(
        'UPDATE ' . $db->quoteName('#__alfa_item_fields') . ' SET ' . $db->quoteName('informational') . ' = 1'
        . ' WHERE ' . $db->quoteName('id') . ' = ' . $shadeId,
    )->execute();
    $built = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);

    foreach ([['Black', 'S', 1, 1], ['White', 'M', 1, 2], ['Navy', 'S', 1, 3], ['Red', 'M', 0, 4]] as [$shadeName, $fitName, $state, $ordering]) {
        $fx->linkValues(
            combinationId: $fx->combination(itemId: $built, columns: ['state' => $state, 'ordering' => $ordering]),
            valueIds: [$shade['values'][$shadeName], $fit['values'][$fitName]],
        );
    }

    ItemFieldsHelper::clearCache();
    $onPage('com_content', 'article', 1);
    $printed = $prepare('{afield ' . $shadeId . ' item=' . $built . '}|{afield ' . $fitId . ' item=' . $built . ' show=value}', 'com_content.article');
    $shadeLabel = htmlspecialchars(FieldValues::labels(fieldIds: [$shadeId])[$shadeId] ?? '', ENT_QUOTES, 'UTF-8');
    check(
        '[AF13] ★ a field the variants are made of prints its published variants\' values, each once, in their order, a field marked as a specification included',
        $printed,
        $both($shade, $shadeLabel, 'Black, White, Navy') . '|' . $span($fit, 'S, M'),
    );
    FieldValues::forget();
    $window = Models::create(ItemfieldsModel::class)->productValues(itemId: $built, fieldIds: [$shadeId, $fitId, $colourId]);
    check(
        '[AF13] ★ the editor\'s window lists exactly those values beside each field, and none for a field the product does not carry',
        $window,
        [$shadeId => ['Black', 'White', 'Navy'], $fitId => ['S', 'M']],
    );
    check(
        '[AF13] the window knows which products print at all: a published one does, an unpublished one does not',
        VisibleProducts::out(itemIds: [$built, $hidden]),
        [$built => true, $hidden => false],
    );
} finally {
    $fx->rollback();
}

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

echo "\nfield and product variables: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

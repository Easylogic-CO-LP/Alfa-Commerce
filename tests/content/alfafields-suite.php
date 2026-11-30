<?php

/**
 * A PRODUCT'S SPECIFICATION VALUES IN A TEXT: {alfafield KEY} AND {alfafield KEY item=ID}.
 *
 * The content plugin Content - Alfa Commerce Fields (plg_content_alfafields) replaces a token in a text that runs
 * Joomla's content plugins with the values a product carries for the informational field whose machine name the token
 * gives, as the product's specifications list them. On a product page (the context com_alfa.item, the product view)
 * a token without item= names the page's product; with item= it names that product in any text. A token whose field
 * the product has no value of, whose product the visitor cannot open or that names no product prints nothing. The
 * values of a text's products come in one read, never one per token. Every arm runs the real path: the text through
 * HTMLHelper::_('content.prepare') with the plugin as installed and enabled.
 *
 *   [AF1] ★ own product: on its page, a token without item= shows the page's product's values in the product's order,
 *         joined as the specifications join them, in the plugin's layout; a key is read without regard to case and a
 *         name is escaped.
 *   [AF2] ★ item=ID: in an article, a token shows the product it names; an unpublished product, a product restricted to
 *         another group and a product that does not exist print nothing.
 *   [AF3] ★ unknown key: a key no field has, the key of a field that is not a specification, a token without item=
 *         outside a product page, and a product page's token on another view print nothing; a text without a token is
 *         left as it is.
 *   [AF4] ★ many tokens, one query: forty tokens naming five products and three keys read the specification values in
 *         one statement; the same text again reads none.
 *   [AF5] the display limit: the products a text names beyond the first Alfafields::PRODUCTS_PER_TEXT print nothing
 *         and are not read; the page's product is not counted and still shows.
 *   [AF6] ★ a meta description made from a text (AlfaHelper::metaDescription()) keeps its words and drops every
 *         plugin token ({alfafield}, {loadmodule}, {loadmoduleid}, {loadposition}, {emailcloak=off}) and the markup;
 *         the product page with no meta description of its own describes itself that way, before the plugins run, so
 *         neither a token nor a value it shows reaches it; the category and manufacturer pages use the same helper.
 *   [AF7] ★ a value of a product named with item= reads exactly as the product's Specifications table names it, in a
 *         language other than the default: a value named in the default language only shows that name, a value named
 *         in no language its number, and every value the same in both.
 *   [AF8] ★ a product's, category's or manufacturer's text shown outside its own page never shows a plugin token as
 *         typed: the one helper keeps the HTML and takes the tokens out (AlfaHelper::withoutPluginTokens()); the
 *         search's plain text (PlainText::fromHtml()) drops them, so the search index's document and a search
 *         result's line hold none and a search for "alfafield" finds no product by them; the search module's
 *         result lines, the catalogue module's category cards and the manufacturers list use the helper; the
 *         translated read the REST API answers with still returns the text as stored. Only the plugins' own tags
 *         are tokens: text the shop writes in braces, such as "sizes {S M}", stays.
 *   [AF9] ★ a category's page and a manufacturer's page run their description through the content plugins, in the
 *         contexts com_alfa.category and com_alfa.manufacturer, once in a request, after their meta description was
 *         made from the text as written: a token naming a product with item= shows its values there, and one naming
 *         no product shows nothing.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: one published category, four products of this run's own (two published, one priced for its page, one
 * unpublished, one published and restricted to the Super Users group) and four choice fields scoped to the category,
 * three of them informational, with the specification values the products carry; all written inside the fixture
 * transaction and rolled back. Nothing survives the run and no shop stock is read or moved. The visitor is a guest.
 * The category path of the product page is not stored in the categories' cache while the page arm runs (its category
 * is rolled back). [AF7] reads in a second content language when the site has one, else in the default language.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/alfafields-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogSearchHit;
use Alfa\Component\Alfa\Administrator\Service\Search\PlainText;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchDocumentBuilder;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEntity;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Service\Catalog\SpecificationValues;
use Alfa\Plugin\Content\Alfafields\Extension\Alfafields;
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

if (!PluginHelper::isEnabled('content', 'alfafields')) {
    fwrite(STDERR, "Content - Alfa Commerce Fields (plg_content_alfafields) is not installed and enabled on this site.\n");
    exit(2);
}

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

echo "A product's specification values in a text\n", str_repeat('=', 70), "\n";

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

/** The request of a page: the product view of a product, or another view. */
$onPage = static function (string $option, string $view, int $id) use ($app): void {
    $input = $app->getInput();
    $input->set('option', $option);
    $input->set('view', $view);
    $input->set('id', $id);
};

/** A text as the content plugins leave it, in a context, with nothing remembered from an earlier arm. */
$prepare = static function (string $text, string $context, bool $fresh = true): string {
    if ($fresh) {
        SpecificationValues::forget();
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

$span = static fn (string $html): string => '<span class="spec-field-values">' . $html . '</span>';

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

    $keyOf = static fn (array $field): string => (string) $db->setQuery(
        'SELECT ' . $db->quoteName('field_name') . ' FROM ' . $db->quoteName('#__alfa_item_fields') . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $field['field_id'],
    )->loadResult();
    $colourKey = $keyOf($colour);
    $sizeKey = $keyOf($size);
    $materialKey = $keyOf($material);
    $fabricKey = $keyOf($fabric);
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_items'))->loadResult();

    // The fields and values exist before any product is read: the catalogue keeps what a product carries per request.
    ItemFieldsHelper::clearCache();

    // [AF1] The page's own product.
    $onPage('com_alfa', 'item', $own);
    check(
        '[AF1] ★ on its page, a token without item= shows the product\'s values in its order, joined as its specifications join them',
        $prepare('<p>Colour: {alfafield ' . $colourKey . '}.</p>', 'com_alfa.item'),
        '<p>Colour: ' . $span('Red, Blue') . '.</p>',
    );
    check(
        '[AF1] ★ the key is read without regard to letter case, and a value\'s name is escaped',
        $prepare('{alfafield ' . strtoupper($sizeKey) . '}', 'com_alfa.item'),
        $span('XL &amp; XXL'),
    );

    // [AF2] item=ID anywhere.
    $onPage('com_content', 'article', 1);
    check(
        '[AF2] ★ in an article, item= shows the product it names',
        $prepare('A {alfafield ' . $colourKey . ' item=' . $other . '} B {alfafield ' . $colourKey . ' item=' . $own . '}', 'com_content.article'),
        'A ' . $span('Blue') . ' B ' . $span('Red, Blue'),
    );
    check(
        '[AF2] ★ an unpublished product, a product restricted to another group and a product that does not exist print nothing',
        $prepare('[{alfafield ' . $colourKey . ' item=' . $hidden . '}|{alfafield ' . $colourKey . ' item=' . $restricted . '}|{alfafield ' . $colourKey . ' item=' . $missing . '}]', 'com_content.article'),
        '[||]',
    );

    // [AF3] Unknown keys and tokens that name no product.
    $onPage('com_alfa', 'item', $own);
    check(
        '[AF3] ★ a key no field has and the key of a field that is not a specification print nothing',
        $prepare('[{alfafield no-such-key-' . $run . '}|{alfafield ' . $materialKey . '}]', 'com_alfa.item'),
        '[|]',
    );
    $onPage('com_content', 'article', 1);
    check(
        '[AF3] ★ a token without item= outside a product page prints nothing',
        $prepare('[{alfafield ' . $colourKey . '}]', 'com_content.article'),
        '[]',
    );
    $onPage('com_alfa', 'items', 0);
    check(
        '[AF3] a product page\'s token drawn on another view names no product',
        $prepare('[{alfafield ' . $colourKey . '}]', 'com_alfa.item'),
        '[]',
    );
    check('[AF3] a text without a token is left as it is', $prepare('<p>{alfafields ' . $colourKey . '} stays.</p>', 'com_content.article'), '<p>{alfafields ' . $colourKey . '} stays.</p>');

    // [AF4] Many tokens, one query.
    $onPage('com_content', 'article', 1);
    $products = [$own, $other, $hidden, $restricted, $missing];
    $keys = [$colourKey, $sizeKey, 'no-such-key-' . $run];
    $text = '';

    for ($i = 0; $i < 40; $i++) {
        $text .= '{alfafield ' . $keys[$i % 3] . ' item=' . $products[$i % 5] . '}|';
    }

    [$first, $firstReads] = $reads(static fn (): string => $prepare($text, 'com_content.article'));
    [$again, $againReads] = $reads(static fn (): string => $prepare($text, 'com_content.article', false));
    check('[AF4] ★ forty tokens naming five products and three keys read the specification values in one statement', $firstReads, 1);
    check('[AF4] ★ the same text again reads none, and reads the same', [$againReads, $again], [0, $first]);
    // The first fifteen tokens name each pair of a key and a product once: only the product's own values show.
    check(
        '[AF4] and each token shows its own product\'s values, or nothing',
        \array_slice(explode('|', $first), 0, 15),
        [$span('Red, Blue'), '', '', '', '', '', $span('Blue'), '', '', '', $span('XL &amp; XXL'), '', '', '', ''],
    );

    // [AF5] The display limit.
    $onPage('com_alfa', 'item', $own);
    $text = '';

    for ($i = 1; $i <= Alfafields::PRODUCTS_PER_TEXT; $i++) {
        $text .= '{alfafield ' . $colourKey . ' item=' . ($missing + $i) . '}';
    }

    [$limited, $limitedReads] = $reads(static fn (): string => $prepare($text . '[{alfafield ' . $colourKey . ' item=' . $other . '}|{alfafield ' . $colourKey . '}]', 'com_alfa.item'));
    check('[AF5] a product named beyond the display limit prints nothing; the page\'s own product still shows', $limited, '[|' . $span('Red, Blue') . ']');
    check('[AF5] the products of the text are still read in one statement', $limitedReads, 1);

    // [AF6] The meta description made from a text.
    $written = '<p>Soft wool {alfafield ' . $colourKey . '} jumper{alfafield ' . $colourKey . ' item=' . $other . '}.</p>'
        . '<p>{loadmodule mod_custom,Promo}{loadmoduleid 5} {loadposition banner}{emailcloak=off}</p>';
    check('[AF6] ★ a meta description made from a text keeps its words and drops every plugin token and the markup', AlfaHelper::metaDescription(text: $written), 'Soft wool jumper.');
    check('[AF6] a text of tokens only makes none, so the menu item\'s stays', AlfaHelper::metaDescription(text: '<p>{alfafield ' . $colourKey . '}</p>{loadposition banner}'), '');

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
        $named = $prepare('{alfafield ' . $fabricKey . ' item=' . $other . '}', 'com_content.article');
        ItemFieldsHelper::clearCache();
        $fabricId = (int) $fabric['field_id'];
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
        '[AF7] ★ and every value of the token reads exactly as the table names it' . ($third !== '' ? ' (one named only in ' . $third . ')' : ''),
        $named,
        $span(htmlspecialchars(implode(', ', $table), ENT_QUOTES, 'UTF-8')),
    );

    // [AF8] A text shown outside its own page.
    $html = '<p>Soft <b>wool</b> {alfafield ' . $colourKey . '}{loadmoduleid 5}</p><p>{loadposition banner} warm.</p>';
    check('[AF8] ★ the one helper keeps the HTML and takes every plugin token out', AlfaHelper::withoutPluginTokens(html: $html), '<p>Soft <b>wool</b> </p><p> warm.</p>');
    check('[AF8] ★ the search\'s plain text drops them too', PlainText::fromHtml($html), 'Soft wool warm.');
    check(
        '[AF8] ★ only the plugins\' own tags are tokens: text the shop writes in braces stays',
        [
            AlfaHelper::withoutPluginTokens(html: '<p>Sizes {S M}, {1} and {alfafields x}{loadposition banner}</p>'),
            PlainText::fromHtml('<p>Sizes {S M} {alfafield ' . $colourKey . '}</p>'),
            AlfaHelper::metaDescription(text: '<p>Sizes {S M}{emailcloak=off}</p>'),
        ],
        ['<p>Sizes {S M}, {1} and {alfafields x}</p>', 'Sizes {S M}', 'Sizes S M'],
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
        '[AF8] ★ the search index\'s document holds the texts\' words and no token: a search for "alfafield" finds no product by them',
        $indexText === null ? null : [$indexText, (bool) preg_match('/alfafield|loadmodule|loadposition|emailcloak/i', $indexText)],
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
    SpecificationValues::forget();
    $described = '<p>In {alfafield ' . $colourKey . ' item=' . $other . '}{alfafield ' . $colourKey . '}.</p>';
    $prepared = [
        ContentPrepare::CATEGORY_CONTEXT => ContentPrepare::text(text: $described, context: ContentPrepare::CATEGORY_CONTEXT),
        ContentPrepare::MANUFACTURER_CONTEXT => ContentPrepare::text(text: $described, context: ContentPrepare::MANUFACTURER_CONTEXT),
    ];
    check(
        '[AF9] ★ on a category\'s or a manufacturer\'s page a token naming a product shows its values, one naming no product nothing',
        $prepared,
        array_fill_keys([ContentPrepare::CATEGORY_CONTEXT, ContentPrepare::MANUFACTURER_CONTEXT], '<p>In ' . $span('Blue') . '.</p>'),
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

echo "\nalfafield tokens: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

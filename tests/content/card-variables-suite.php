<?php

/**
 * A SHOP'S PRODUCTS IN A TEXT: {aitem ID}, {aitem ID variant=ID}, {aitem sku=SKU} AND {acategory ID show=products}.
 *
 * Alfa Commerce's system plugin draws the shop's variables in a text that runs Joomla's content plugins (TextVariables,
 * through the layouts tokens/aitem.php and tokens/acategory_products.php): the card the shop's lists draw for a product (the
 * listing's own card, with its price and its add to cart), opening on a variant when one is named, or a category's
 * first products as a grid of those cards, and a link to the category. What the visitor may not see draws nothing, the
 * products and categories of a text are read one read per kind whatever the number of variables, and the cards' assets
 * reach only a page that draws one. Every arm runs the real path: the text through HTMLHelper::_('content.prepare') with
 * the system plugin as installed and enabled, on a page of the site.
 *
 *   [AI1] ★ the grammar: {aitem ID}, {aitem sku=SKU} in any letter case or in quotes, {acategory ID}; markup an editor
 *         put inside the braces and a non-breaking space are read through; a paragraph holding a card alone gives way to
 *         it; a variable that says anything else prints nothing; a text without a variable is left as it is.
 *   [AI2] ★ the card is the listing's own: exactly the card the shop's listing view draws for the product, in the
 *         listing's grid under the root .alfa-products, with its buy form while the shop sells online.
 *   [AI3] ★ visibility as the shop's: an unpublished product, one past its publish window, one restricted to another
 *         group, one out of stock while it hides such products, and one that does not exist print nothing, by number
 *         and by SKU.
 *   [AI4] ★ a category's products (show=products): its first products in its own order (its listing option, else the Options'), as many as count=
 *         says (8 without it), its subcategories' products as the shop includes them, then a link to its page; two
 *         categories of two orders in one text each keep their own; an unpublished category, one under an unpublished
 *         category, one restricted to another group, and one with no product to show print nothing. A category shown as
 *         a card, its subcategories or its path is the category-variable-live-suite's.
 *   [AI5] ★ bounded: a text of many variables reads the SKUs, the categories, the categories' first products and the
 *         cards with one statement each, as a text of few does; the same text again reads none.
 *   [AI6] the display limits: a card beyond TextVariables::CARDS_PER_TEXT and a category beyond
 *         TextVariables::CATEGORIES_PER_TEXT print nothing, even when the visitor may see them.
 *   [AI7] ★ the assets: a page whose variables draw nothing gets none of the cards' styles or scripts; a page that draws
 *         a card gets the listing's styles and, while the shop sells online, the buy form's scripts and the form token.
 *   [AI8] ★ the variables are taken out where no card is drawn: in the search index's context, and by the one helper of
 *         the texts shown without the content plugins (AlfaHelper::withoutPluginTokens(), metaDescription()).
 *   [AI9] ★ a variant: {aitem ID variant=ID} draws the card opening on that variant (its link carries the variant's
 *         values), {aitem sku=SKU} of a variant's SKU the same card; an unpublished variant prints nothing; a number and
 *         sku= in one variable: the first written counts.
 *   [AI10] ★ a category's choices: order= of the shop's sorts, featured=1 only its featured products, link=0 no link.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: categories (two published, a subcategory, an unpublished one, one under it, one restricted to the Super
 * Users group) and products of this run's own, one with three variants, named and priced for their cards, their SKUs in
 * the shop's SKU registry; all written inside the fixture transaction and rolled back. Nothing survives the run and no
 * shop stock is read or moved. The visitor is a guest. The categories' cache is not used while the run's categories are
 * read (they are rolled back), and the Options' order is put back as it was.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/card-variables-suite.php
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
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\Monitor\DebugMonitor;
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

echo "A shop's products in a text\n", str_repeat('=', 70), "\n";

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

/** The request of an article's page. */
$input = $app->getInput();
$input->set('option', 'com_content');
$input->set('view', 'article');
$input->set('id', 1);

/** A text as the content plugins leave it, in a context, with nothing remembered from an earlier arm. */
$prepare = static function (string $text, string $context = 'com_content.article', bool $fresh = true): string {
    if ($fresh) {
        ProductCards::forget();
    }

    return (string) HTMLHelper::_('content.prepare', $text, '', $context);
};

/** The statements a call runs, by what they read: the SKUs, the categories, the categories' first products, the cards. */
$reads = static function (callable $call) use ($db): array {
    $monitor = new DebugMonitor();
    $db->setMonitor($monitor);

    try {
        $result = $call();
    } finally {
        $db->setMonitor(null);
    }

    $logs = $monitor->getLogs();
    $count = static fn (string $marker): int => \count(array_filter($logs, static fn (string $sql): bool => str_contains($sql, $marker)));

    return [$result, [
        'skus' => $count('`sku` IN ('),
        'categories' => $count('`list_options`'),
        'first' => $count('ROW_NUMBER() OVER (PARTITION BY'),
        'cards' => $count('GROUP_CONCAT(cat.category_id'),
    ]];
};

/** The listing's own card of a product: the listing's view drawing a read of the listing model of its own. */
$cardOf = static function (int $itemId) use ($app): string {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
    $model->setCategoryContext(categoryId: 0);
    $model->setState('filter.id', [$itemId]);
    $model->setState('list.limit', 0);
    $model->setState('list.start', 0);
    $model->setState('list.ordering', 'a.id');
    $model->setState('list.direction', 'ASC');
    $model->setState('list.fullordering', 'a.id ASC');
    $model->setState('card.context', 'related');
    $rows = array_values(array_filter((array) $model->getItems(), 'is_object'));
    // The component's assets are known to the page, as the listing's own page knows them.
    $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
    $view = $factory->createView('Items', 'Site', 'Html', ['base_path' => JPATH_SITE . '/components/com_alfa', 'option' => 'com_alfa']);
    $view->setDocument($app->getDocument());

    return $rows === [] ? '' : ($view->cardsFor(items: $rows)[$itemId] ?? '');
};

/** The products the listing lists to the visitor, of these. */
$listed = static function (array $itemIds) use ($app): array {
    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Items', 'Site', ['ignore_request' => true]);
    $model->setCategoryContext(categoryId: 0);
    $model->setState('filter.id', $itemIds);
    $model->setState('list.limit', 0);
    $model->setState('list.start', 0);
    $model->setState('list.ordering', 'a.id');
    $model->setState('list.direction', 'ASC');
    $model->setState('list.fullordering', 'a.id ASC');

    return array_map(static fn (object $row): int => (int) $row->id, array_values(array_filter((array) $model->getItems(), 'is_object')));
};

/** A variable's layout of the component drawn with its data, as the engine draws it. */
$layout = static fn (string $name, array $displayData): string => TextVariables::draw(name: $name, displayData: $displayData);

/** A fixture product's SKU, and its variants', in the shop's SKU registry, as the writers of a SKU keep it. */
$register = static function (string $sku, int $itemId, int $combinationId) use ($db): void {
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_skus') . ' (' . implode(', ', $db->quoteName(['sku', 'item_id', 'combination_id'])) . ')'
        . ' VALUES (' . $db->quote($sku) . ', ' . $itemId . ', ' . $combinationId . ')',
    )->execute();
};

/** The product ids of a text's cards, in their order. */
$cardIds = static function (string $html): array {
    preg_match_all('/<article class="list-item" data-item-id="(\d+)"/', $html, $ids);

    return array_map('intval', $ids[1]);
};

$assetActive = static function (string $type, string $name) use ($app): bool {
    $assets = $app->getDocument()->getWebAssetManager();

    return $assets->assetExists($type, $name) && $assets->isAssetActive($type, $name);
};

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'AI' . $run);
$params = ComponentHelper::getParams('com_alfa');
$kept = ['cache_categories' => $params->get('cache_categories'), 'items_ordering' => $params->get('items_ordering')];
$fx->begin();

try {
    // The categories' cache is never filled with this run's categories, which are rolled back.
    $params->set('cache_categories', 0);
    CategoryHelper::clearCache();

    $sku = 'ai-' . $run . '-own';
    $category = $fx->category(state: 1);
    $own = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => strtoupper($sku)]);
    $fx->price(itemId: $own, combinationId: null, value: 10.0);
    $hidden = $fx->item(columns: ['state' => 0, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => 'ai-' . $run . '-hidden']);
    $expired = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'publish_down' => '2000-01-01 00:00:00']);
    $restricted = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->restrictToGroup(itemId: $restricted, groupId: $fx->superUserGroupId());
    // Tracked, no stock, no backorder, hidden while out of stock: the listing hides it.
    $soldOut = $fx->item(columns: ['state' => 1, 'manage_stock' => 1, 'stock_action' => 2, 'backorder' => 'deny', 'id_category_default' => $category]);
    $register(strtoupper($sku), $own, 0);
    $register('ai-' . $run . '-hidden', $hidden, 0);
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_items'))->loadResult();

    // [AI7] first, on a page that has drawn no card yet: tokens that draw nothing add no asset.
    $nothing = $prepare('<p>[{aitem ' . $hidden . '}|{aitem ' . $missing . '}]</p>');
    check(
        '[AI7] ★ a page whose tokens draw nothing gets none of the cards\' styles or scripts',
        [$nothing, $assetActive('style', 'com_alfa.list'), $assetActive('script', 'com_alfa.item.variant')],
        ['<p>[|]</p>', false, false],
    );

    // [AI1] The grammar.
    $card = $cardOf($own);
    check('[AI1] fixture: the listing draws the product\'s card', [$card !== '', $cardIds($card)], [true, [$own]]);
    $wrapped = $layout('aitem', ['itemId' => $own, 'variantId' => 0, 'card' => $card]);
    check(
        '[AI1] ★ {aitem ID} and {aitem sku=SKU} in other letter case draw the card; a paragraph holding a card alone gives way to it',
        $prepare('<p>{aitem ' . $own . '}</p><p>Then {AITEM&nbsp;' . $own . '} and {aitem <b>sku</b>=' . $sku . '}.</p>'),
        $wrapped . '<p>Then ' . $wrapped . ' and ' . $wrapped . '.</p>',
    );
    check(
        '[AI1] a SKU in quotes is read as the SKU',
        $prepare('{aitem sku="' . $sku . '"}'),
        $wrapped,
    );
    check(
        '[AI1] ★ a variable that says anything else prints nothing',
        $prepare('[{aitem}|{aitem 0}|{aitem 1.5}|{acategory sku=' . $sku . '}|{aitem ' . $own . ' ' . $own . '}]'),
        '[||||]',
    );
    check('[AI1] a text without a variable is left as it is', $prepare('<p>{aitems ' . $own . '} and {S M} stay.</p>'), '<p>{aitems ' . $own . '} and {S M} stay.</p>');

    // [AI2] The listing's own card.
    check('[AI2] ★ the card is exactly the one the shop\'s listing view draws, in the listing\'s grid under .alfa-products', [
        str_starts_with(trim($wrapped), '<div class="alfa-products">'),
        str_contains($wrapped, '<div class="list-container">'),
        str_contains($prepare('{aitem ' . $own . '}'), $card),
    ], [true, true, true]);
    check(
        '[AI2] with its buy form posting to the cart while the shop sells online, a plain block in catalogue-only mode',
        ShopMode::sellsOnline() ? [str_contains($card, 'data-item-form'), str_contains($card, 'cart.addToCart')] : [str_contains($card, 'list-item-catalogue'), false],
        ShopMode::sellsOnline() ? [true, true] : [true, false],
    );

    // [AI3] Visibility.
    check('[AI3] fixture: the listing lists none of the hidden products', $listed([$hidden, $expired, $restricted, $soldOut]), []);
    check(
        '[AI3] ★ an unpublished product, one past its window, one restricted, one sold out while hidden and one that does not exist print nothing',
        $prepare('[{aitem ' . $hidden . '}|{aitem ' . $expired . '}|{aitem ' . $restricted . '}|{aitem ' . $soldOut . '}|{aitem ' . $missing . '}|{aitem sku=ai-' . $run . '-hidden}|{aitem sku=no-such-' . $run . '}]'),
        '[||||||]',
    );

    // [AI4] Categories.
    $default = MultilingualHelper::getDefaultLanguageTag();
    $tags = [];

    foreach (array_keys(LanguageHelper::getLanguages('lang_code') ?: []) as $code) {
        $tag = MultilingualHelper::normaliseTag(tag: (string) $code);

        if (MultilingualHelper::hasLanguageTable(tableName: '#__alfa_items', langTag: $tag)) {
            $tags[] = $tag;
        }
    }

    $name = static function (int $itemId, string $name) use ($db, $tags): void {
        foreach ($tags as $tag) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_items_' . $tag) . ' SET ' . $db->quoteName('name') . ' = ' . $db->quote($name)
                . ' WHERE ' . $db->quoteName('id_item') . ' = ' . $itemId,
            )->execute();
        }
    };

    // Category A lists by name, its own option; category B leaves its order to the Options, set to name descending.
    $byName = $fx->category(state: 1);
    $bySetting = $fx->category(state: 1);
    $sub = $fx->category(state: 1);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName('parent_id') . ' = ' . $byName . ' WHERE ' . $db->quoteName('id') . ' = ' . $sub)->execute();
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName('list_options') . ' = ' . $db->quote('{"items_ordering":"name ASC"}') . ' WHERE ' . $db->quoteName('id') . ' = ' . $byName)->execute();
    $params->set('items_ordering', 'name DESC');

    $beta = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $byName]);
    $alpha = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $byName]);
    $gamma = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $byName]);
    $aardvark = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $sub]);
    $alpha2 = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $bySetting]);
    $beta2 = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $bySetting]);

    foreach ([$beta => 'Beta ' . $run, $alpha => 'Alpha ' . $run, $gamma => 'Gamma ' . $run, $aardvark => 'Aardvark ' . $run, $alpha2 => 'Alpha two ' . $run, $beta2 => 'Beta two ' . $run] as $itemId => $label) {
        $name($itemId, $label);
    }

    $includes = (bool) $app->getParams('com_alfa')->get('include_subcategories', 1);
    $grids = $prepare('{acategory ' . $byName . ' show=products count=2}{acategory ' . $bySetting . ' show=products count=2}');
    preg_match_all('/<div class="alfa-products">(.*?)<p class="products-more">\s*<a href="([^"]*)">(.*?)<\/a>/s', $grids, $parts, PREG_SET_ORDER);

    check(
        '[AI4] ★ each category shows its first products in its own order, as many as count= says, its subcategories\' as the shop includes them',
        array_map(static fn (array $part): array => $cardIds($part[1]), $parts),
        [$includes ? [$aardvark, $alpha] : [$alpha, $beta], [$beta2, $alpha2]],
    );
    check(
        '[AI4] ★ then a link to each category\'s page, naming it',
        array_map(static fn (array $part): array => [html_entity_decode($part[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), str_contains($part[3], Text::sprintf('COM_ALFA_VARIABLE_CATEGORY_LINK', ''))], $parts),
        [
            [Route::_('index.php?option=com_alfa&view=items&category_id=' . $byName, false), true],
            [Route::_('index.php?option=com_alfa&view=items&category_id=' . $bySetting, false), true],
        ],
    );

    check(
        '[AI4] a larger count shows more of the same order',
        $cardIds($prepare('{acategory ' . $byName . ' show=products count=3}')),
        $includes ? [$aardvark, $alpha, $beta] : [$alpha, $beta, $gamma],
    );

    $unpublished = $fx->category(state: 0);
    $under = $fx->category(state: 1);
    $closed = $fx->category(state: 1);
    $empty = $fx->category(state: 1);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName('parent_id') . ' = ' . $unpublished . ' WHERE ' . $db->quoteName('id') . ' = ' . $under)->execute();
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_categories_usergroups') . ' (' . implode(', ', $db->quoteName(['category_id', 'usergroup_id'])) . ')'
        . ' VALUES (' . $closed . ', ' . $fx->superUserGroupId() . ')',
    )->execute();

    foreach ([$unpublished, $under, $closed] as $holder) {
        $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $holder]);
    }

    $fx->item(columns: ['state' => 0, 'manage_stock' => 0, 'id_category_default' => $empty]);
    CategoryHelper::clearCache();
    check(
        '[AI4] ★ an unpublished category, one under an unpublished category, one restricted and one with no product to show print nothing',
        $prepare('[{acategory ' . $unpublished . ' show=products}|{acategory ' . $under . ' show=products}|{acategory ' . $closed . ' show=products}|{acategory ' . $empty . ' show=products}|{acategory ' . ($missing + 7) . ' show=products}]'),
        '[||||]',
    );

    // [AI5] One statement per kind.
    $few = '{aitem ' . $own . '}{aitem sku=' . $sku . '}{acategory ' . $byName . ' show=products count=2}';
    $many = '';

    foreach ([$own, $alpha2, $alpha, $beta, $gamma, $hidden, $expired, $missing] as $itemId) {
        $many .= '{aitem ' . $itemId . '}|';
    }

    foreach ([$sku, 'ai-' . $run . '-hidden', 'no-such-' . $run] as $named) {
        $many .= '{aitem sku=' . $named . '}|';
    }

    foreach ([$byName, $bySetting, $closed] as $categoryId) {
        $many .= '{acategory ' . $categoryId . ' show=products count=2}|';
    }

    [, $fewReads] = $reads(static fn (): string => $prepare($few));
    [$manyText, $manyReads] = $reads(static fn (): string => $prepare($many . $many));
    [$again, $againReads] = $reads(static fn (): string => $prepare($many . $many, 'com_content.article', false));
    check('[AI5] ★ a text of few tokens reads the SKUs, the categories, their first products and the cards once each', $fewReads, ['skus' => 1, 'categories' => 1, 'first' => 1, 'cards' => 1]);
    check('[AI5] ★ and a text of many variables, each named twice, the same', $manyReads, ['skus' => 1, 'categories' => 1, 'first' => 1, 'cards' => 1]);
    check('[AI5] ★ the same text again reads none of them, and reads the same', [$againReads, $again === $manyText], [['skus' => 0, 'categories' => 0, 'first' => 0, 'cards' => 0], true]);

    // [AI6] The display limits.
    $limit = '';

    for ($i = 1; $i <= TextVariables::CARDS_PER_TEXT; $i++) {
        $limit .= '{aitem ' . ($missing + 100 + $i) . '}';
    }

    $categories = '';

    for ($i = 1; $i <= TextVariables::CATEGORIES_PER_TEXT; $i++) {
        $categories .= '{acategory ' . ($missing + 100 + $i) . ' show=products}';
    }

    check(
        '[AI6] a product beyond the products a text names, and a category beyond its categories, print nothing even when shown to the visitor',
        $prepare($limit . '[{aitem ' . $own . '}]' . $categories . '[{acategory ' . $byName . ' show=products}]'),
        '[][]',
    );

    // [AI7] A page that draws a card.
    $prepare('{aitem ' . $own . '}');
    $sells = ShopMode::sellsOnline();
    check(
        '[AI7] ★ a page that draws a card gets the listing\'s styles, and while the shop sells online the buy form\'s scripts and the form token',
        [
            $assetActive('style', 'com_alfa.list'),
            $assetActive('style', 'com_alfa.item'),
            $assetActive('script', 'com_alfa.item.variant'),
            $assetActive('script', 'com_alfa.item.addtocart'),
            ($app->getDocument()->getScriptOptions('csrf.token') ?: '') !== '',
        ],
        [true, true, $sells, $sells, $sells],
    );

    // [AI8] Where no card is drawn.
    check(
        '[AI8] ★ in the search index\'s context the variables are taken out, the paragraph that held one alone with it',
        $prepare('<p>{aitem ' . $own . '}</p><p>Words {acategory ' . $byName . ' show=products} stay.</p>', 'com_finder.indexer'),
        '<p>Words  stay.</p>',
    );
    check(
        '[AI8] ★ the texts shown without the content plugins drop them through the one helper',
        [
            AlfaHelper::withoutPluginTokens(html: '<p>A {aitem 12} B {aitem sku=AB-12} C {acategory 5 show=products count=2} D {aitems 3}</p>'),
            AlfaHelper::metaDescription(text: '<p>Soft {aitem 12}wool{acategory 5}.</p>'),
        ],
        ['<p>A  B  C  D {aitems 3}</p>', 'Soft wool.'],
    );

    // [AI9] A variant.
    $tone = $fx->choiceField(values: ['Grey', 'Navy', 'Olive'], categoryId: $category);
    $toneId = (int) $tone['field_id'];
    $multi = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => 'ai-' . $run . '-multi']);
    $fx->price(itemId: $multi, combinationId: null, value: 12.0);
    $register('ai-' . $run . '-multi', $multi, 0);
    $variantOf = [];

    foreach ([['Grey', 1, 'gry'], ['Navy', 1, 'nav'], ['Olive', 0, 'olv']] as $ordering => [$valueName, $state, $code]) {
        $variantOf[$valueName] = $fx->combination(itemId: $multi, columns: ['state' => $state, 'ordering' => $ordering, 'sku' => 'ai-' . $run . '-' . $code]);
        $fx->linkValues(combinationId: $variantOf[$valueName], valueIds: [$tone['values'][$valueName]]);
        $register('ai-' . $run . '-' . $code, $multi, $variantOf[$valueName]);
    }

    $navy = $prepare('{aitem ' . $multi . ' variant=' . $variantOf['Navy'] . '}');
    check(
        '[AI9] ★ {aitem ID variant=ID} draws the product\'s card opening on that variant: its link carries the variant\'s value',
        [$cardIds($navy), str_contains($navy, 'sel[' . $toneId . ']=' . (int) $tone['values']['Navy'])],
        [[$multi], true],
    );
    check(
        '[AI9] ★ a variant\'s SKU draws the same card; an unpublished variant, by number or by SKU, prints nothing',
        [$prepare('{aitem sku=AI-' . $run . '-NAV}') === $navy, $prepare('[{aitem ' . $multi . ' variant=' . $variantOf['Olive'] . '}|{aitem sku=ai-' . $run . '-olv}]')],
        [true, '[|]'],
    );
    check(
        '[AI9] ★ a number and sku= in one variable: the first written counts',
        [$prepare('{aitem sku=ai-' . $run . '-nav ' . $multi . '}') === $navy, $prepare('{aitem ' . $multi . ' sku=ai-' . $run . '-nav}') === $prepare('{aitem ' . $multi . '}')],
        [true, true],
    );

    // [AI10] A category's choices.
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('featured') . ' = 1 WHERE ' . $db->quoteName('id') . ' = ' . $gamma)->execute();
    $plain = $prepare('{acategory ' . $byName . ' show=products count=2 order=name-desc link=0}');
    check(
        '[AI10] ★ order= of the shop\'s sorts, featured=1 only its featured products, link=0 no link to the category',
        [
            $cardIds($plain),
            str_contains($plain, 'products-more'),
            $cardIds($prepare('{acategory ' . $byName . ' show=products featured=1}')),
        ],
        [$includes ? [$gamma, $beta] : [$gamma, $beta], false, [$gamma]],
    );
} finally {
    $fx->rollback();

    foreach ($kept as $key => $value) {
        $value === null ? $params->remove($key) : $params->set($key, $value);
    }

    CategoryHelper::clearCache();
    ProductCards::forget();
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

echo "\ncard variables: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

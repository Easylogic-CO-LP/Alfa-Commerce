<?php

/**
 * THE PRODUCTS LIST SHOWS WHAT A VISITOR PAYS, AND ITS PRICE WINDOW CHANGES THE PRICES THROUGH THE ITEM SAVE.
 *
 * The Price column of the items list (ItemListPrices, layouts/prices/figure.php) shows one figure per product: what a
 * visitor who is not signed in pays a piece, with tax, in the shop's default currency (AlfapricesField::anyContext()),
 * at the product's opening quantity as the shop's cards price it; with a sale, the price it was taken off; for variants
 * priced differently, the lowest to the highest; no price when none applies. It is read from the price rows by the shop's
 * engine, never from the storefront's price index, once for each different price. A product whose published variants
 * have more than ItemListPrices::VARIANT_PRICES different prices is not summed up (display bound). A click opens the
 * price window (PriceWindow, layout prices), whose Save (item.applyPrices) and Save & Close (item.savePrices) write the
 * product's price rows and its variants' price cells through the item save.
 *
 *   [LP1] ★ one figure: a product without variants shows what the engine charges, the price card's after-discounts
 *         figure for its any-context row.
 *   [LP2] ★ a sale: the sale and the price it was taken off.
 *   [LP3] ★ variants priced differently: the lowest to the highest of the product's own price (for a variant priced
 *         as the product) and the variants' own prices; an unpublished variant is not one the visitor can buy.
 *   [LP4] ★ no price: a product with no price row says so.
 *   [LP5] a variant that cannot be priced is left out of the figure and counted.
 *   [LP6] ★ the display bound: 20 different variant prices are summed up, from 20 engine units; 21 are not, and no
 *         unit of that product is priced.
 *   [LP7] ★ the bound counts different prices, not variants: 30 variants at one price are one engine unit.
 *   [LP8] the list's cell: the figure as a link into the price window, or as text for a user who may not change it;
 *         on sale, the price before the sale struck through, then the price paid, the word sale for screen readers
 *         (visually hidden) and in the title alone.
 *   [LP9] the list draws the cell with the figure layout and loads the frame and the window's script.
 *   [LP10] ★ a range whose variants are partly on sale: the range alone with a small sale mark, the sale said for
 *         screen readers and in the title; a range with no sale carries none.
 *   [LW1] the window: up to 20 variants in the grid, editable, read on the stored prices' state.
 *   [LW2] a cell posts its variant's price under combination_price_cells, with the cell as it was drawn.
 *   [LW3] the product form's grid and the window draw the cell with the one layout and the one coefficient helper.
 *   [LW4] ★ each variant's own discount rules switch: one coefficient set for each switch the variants hold, and each
 *         cell names the set of its variant (data-quick-rules), in the window as in the grid.
 *   [LW5] past 20, the variants listed with the price a visitor pays for each, at most PriceWindow::LISTED_VARIANTS.
 *   [LW6] ★ Save writes the product's rows and the changed variant cell, nothing else of the variants or the product,
 *         and the list's figure follows.
 *   [LW7] the window sends the list the saved product's figure as its price cell, taken only from the frame the list
 *         opened (item-window.js, the list's windows' one script).
 *   [LW8] ★ a variant price the column cannot store is refused with the grid's own sentence, nothing written, and the
 *         typed rows are kept for the window.
 *   [LW9] ★ a cell that would take a variant's custom discount with it is refused, nothing written.
 *   [LW10] ★ a save over prices changed since the window read them is refused, nothing written.
 *   [LW11] ★ a product another user holds checked out opens read only and its save is refused, nothing written.
 *   [LW12] ★ the window's buttons do what they say: Save (Joomla's Apply) comes back to the window open, Save & Close
 *         asks it to close, in that order; a refused Save & Close comes back open, and a window shown read only has
 *         neither. What closes it: admin/list-windows-suite.php.
 *   [LE1] the product's price editor posts a presence marker with it; a variant's editor (its Studio) does not.
 *   [LE2] ★ the product form's save with its editor emptied of every row removes them; a form without the editor
 *         keeps them.
 *   [LE3] ★ the window's save with its editor emptied of every row removes them.
 *   [LE4] ★ a write built in code that leaves prices out keeps them, as a REST write does.
 *   [LU1] ★ the price editor lists no account but those its rows hold; a row's User is Joomla's fancy select searching
 *         the accounts as typed (users.search, the account pickers' one search).
 *   [LU2] ★ the search finds an account by its name, username or e-mail, and nothing for a term of one letter.
 *   [LU3] ★ the search answers a page at most (AccountSearch::PAGE, the REST lists' page size), by name.
 *   [LU4] the endpoint asks the form's token and an account picker's permission (AccountSearch::permitted()), and the
 *         copy of a row keeps its account.
 *   [LQ1] ★ a product sold from several pieces is priced at its opening quantity, as the shop's cards and its price
 *         index price it, not at one piece.
 *   [LQ2] the opening quantity is the shop's catalogue rule (PricingIntent::catalog()); the cell says it only above one.
 *   [LQ3] ★ a variant is priced at its product's opening quantity, in the list and in the window's list.
 *   [LA1] the page's work bound is 100 products (ItemListPrices::PAGE_PRODUCTS).
 *   [LA2] ★ a page of more products (the list limit All, 200, 500) prices its first 100, as each is priced alone, and
 *         does not work out the others; a page within the bound prices every product.
 *   [LA3] ★ a product past the bound shows a plain Price link into its price window; without the window, a note.
 *   [LA4] the list prices its page under the bound and says once, above the list, why.
 *   [LT1] ★ the figure (prices/figure.php) and the variant's price cell (combinations/quickprice.php) are read as
 *         Joomla reads a component's layouts, so an administrator template's override of either
 *         (html/layouts/com_alfa/prices/figure.php, html/layouts/com_alfa/combinations/quickprice.php) is the one drawn:
 *         every render of them names com_alfa's administrator layouts, none the component's folder as its base path,
 *         and such a layout looks in the template's html/layouts/com_alfa before the component's folder.
 *   [T1] every table of the schema holds exactly the rows it held, read on a second connection,
 *        but those the shop writes on its own meanwhile (harness BackgroundTables); no row of the shop's changed, and
 *        the work reached no table this process holds no copy of (ProcessSeam::untouched()).
 *
 * Fixtures: products of this run's own through the real item model, unpublished and excluded from every discount rule
 * (their own switch), so the shop's running discounts never move a figure; their variants and the variants' price rows
 * written directly; all in this process's own copies of every table the work writes (harness ProcessSeam, with the
 * rules and the price index the shop derives from the prices, harness HeldRules). The work is sealed: a statement that
 * would write or lock a table of the shop's is refused before it runs, so no shop table is written, not even for a
 * moment. The products live in a published category of the run's own (harness OwnCatalogue). The account search's 101 accounts are made in a copy of the accounts alone, after the run's own Super
 * User is removed ([LU2], [LU3]).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/list-price-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', dirname(__DIR__, 5));
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemListPrices;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemPriceFigure;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\PricingIntent;
use Alfa\Component\Alfa\Site\Service\Pricing\VariantSelection;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$english->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The price editor and the account picker it draws ask the document for their scripts.
$app->loadDocument();

// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "The products list shows what a visitor pays, and its price window changes the prices\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The language tables the saves write, before this process's copies of them are made: made here when the installation
// has not made them yet, so no save below runs DDL, which the seal refuses.
\Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::ensureCombinationLangSchema();

$before = $census();

// The category the products live in: the run's own, made in the copies once they are held (below).
$category = 0;

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
$itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
$hook = new \ReflectionMethod($itemController, 'preSaveHook');
$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$currency = Currency::getDefault();

/** The item screen's save of a new product: the post validated, passed through the controller's hook and saved. */
$saveItem = static function (array $data) use ($app, $itemModel, $itemController, $hook): int {
    $app->getInput()->post->set('jform', $data);
    $form = $itemModel->getForm($data, false);
    $valid = $form ? $itemModel->validate($form, $data) : false;

    if ($valid === false) {
        throw new \RuntimeException('item validate refused: ' . implode(' ', array_map('strval', $itemModel->getErrors())));
    }

    $valid = $hook->invoke($itemController, $itemModel, $valid);

    if (!$itemModel->save($valid)) {
        throw new \RuntimeException('item save refused: ' . $itemModel->getError());
    }

    return (int) $itemModel->getState('item.id');
};

/** A price row as the editor posts it. */
$posted = static fn (string $value, string $sale = '', string $saleType = ''): array => [
    'id' => 0, 'value' => $value, 'override_value' => $sale, 'override_type' => $saleType, 'price_status' => '1',
    'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
    'publish_up' => '', 'publish_down' => '',
];

/** What the item screen posts for each disposable product, to save it again as the screen does. */
$posts = [];

/** A disposable product: unpublished, excluded from every discount rule, with the price rows and the fields given. */
$product = static function (string $tag, array $rows, array $fields = []) use ($saveItem, $tags, $run, &$category, &$posts): int {
    $data = $fields + [
        'id' => 0, 'state' => 0, 'discount_rules' => '0',
        'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [],
        'prices' => $rows,
    ];

    foreach ($tags as $languageTag) {
        $key = MultilingualHelper::normaliseTag(tag: (string) $languageTag);
        $data['name_' . $key] = 'LP disposable ' . $tag . ' ' . $run;
        $data['alias_' . $key] = 'lp-disposable-' . $tag . '-' . $run . '-' . $key;
    }

    $itemId = $saveItem($data);
    $posts[$itemId] = ['id' => $itemId] + $data;

    return $itemId;
};

/**
 * A variant of a product, written directly, with its own price rows ([mode, value, sale, sale type, operation]) and its
 * own discount rules switch (null as the product).
 */
$variant = static function (int $itemId, int $n, array $rows = [], int $state = 1, ?int $rules = null): int {
    $combinationId = ProcessSeam::insert('alfa_item_combinations', [
        'item_id' => $itemId, 'signature' => 'lp-' . $n, 'sku' => '', 'state' => $state, 'ordering' => $n, 'default_on' => $n === 1 ? 1 : 0,
        'manage_stock' => 0, 'discount_rules' => $rules,
    ]);

    foreach ($rows as [$mode, $value, $sale, $saleType, $operation]) {
        ProcessSeam::insert('alfa_items_prices', [
            'item_id' => $itemId, 'combination_id' => $combinationId, 'mode' => $mode, 'value' => $value, 'override_value' => $sale,
            'override_type' => $saleType, 'operation' => $operation, 'currency_id' => 0, 'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'state' => 1,
        ]);
    }

    return $combinationId;
};

/** What the engine charges for one piece of a unit, under the price card's context: the oracle the figures are held to. */
$charged = static function (int $itemId, int $combinationId = 0): ?Money {
    PriceDataLoader::forgetLoaded();

    if ($combinationId > 0) {
        return AlfapricesField::chargedPrice(itemId: $itemId, combinationId: $combinationId);
    }

    $result = (new PriceCalculator())->calculate(productIds: $itemId, quantities: 1, context: AlfapricesField::anyContext());

    return $result->isPriced() ? $result->getPrice() : null;
};

$shown = static fn (?Money $money): ?string => $money?->format(false);
$extremes = static function (array $moneys): array {
    $moneys = array_values(array_filter($moneys));
    $low = $moneys[0];
    $high = $moneys[0];

    foreach ($moneys as $money) {
        $low = $money->lessThan($low) ? $money : $low;
        $high = $money->greaterThan($high) ? $money : $high;
    }

    return [$low->format(false), $high->format(false)];
};
$figureOf = static function (int $itemId): ItemPriceFigure {
    PriceDataLoader::forgetLoaded();

    return ItemListPrices::forItems(itemIds: [$itemId])[$itemId];
};
$described = static fn (ItemPriceFigure $f): array => [
    'kind' => $f->kind, 'low' => $f->low?->format(false), 'high' => $f->high?->format(false), 'from' => $f->from?->format(false),
    'unpriced' => $f->unpriced, 'prices' => $f->prices,
];

/**
 * The window's Save & Close, or its Save (applyPrices), as the toolbar posts it: the task of the real controller, with
 * the form's token.
 */
$saveWindow = static function (int $itemId, array $jform, string $state, string $task = 'savePrices') use ($app, $factory): array {
    $input = $app->getInput();
    $input->post->set('jform', $jform);
    $input->post->set('prices_state', $state);
    $input->post->set(Session::getFormToken(), '1');
    $input->set('id', $itemId);
    $input->set('prices_state', $state);
    $app->getMessageQueue(true);

    $controller = $factory->createController('Item', 'Administrator', [], $app, $input);
    $controller->{$task}();
    $read = static fn (string $name) => (new \ReflectionProperty($controller, $name))->getValue($controller);

    return [
        'saved' => str_contains((string) $read('redirect'), 'saved=1'),
        'closes' => str_contains((string) $read('redirect'), 'close=1'),
        'message' => (string) $read('message'),
        'queue' => array_map(static fn (array $m): string => (string) $m['message'], $app->getMessageQueue(true)),
    ];
};

/** The toolbar of the window as its view draws it: each Save's task and its word, in their order, none when read only. */
$saveButtons = static function (object $window, string $property, string $method) use ($app, $factory): array {
    $document = new HtmlDocument();
    $view = $factory->createView('Item', 'Administrator', 'Html');
    $view->setDocument($document);
    $view->setCurrentUser($app->getIdentity());
    $view->{$property} = $window;
    (new \ReflectionMethod($view, $method))->invoke($view);
    $buttons = [];

    foreach ($document->getToolbar()->getItems() as $button) {
        $task = (string) $button->getTask();

        if ($task !== '') {
            $buttons[] = [$task, (string) $button->getText()];
        }
    }

    return $buttons;
};

/** What a window save must leave alone: the product's own columns and links, and every variant's own columns. */
$untouched = static function (int $itemId) use ($db, $p): array {
    return [
        'item' => $db->setQuery("SELECT state, sku, id_category_default, manage_stock, discount_rules FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadAssoc(),
        'categories' => $db->setQuery("SELECT category_id FROM `{$p}alfa_items_categories` WHERE item_id = {$itemId} ORDER BY category_id")->loadColumn(),
        'variants' => $db->setQuery("SELECT id, sku, state, default_on, ordering, discount_rules FROM `{$p}alfa_item_combinations` WHERE item_id = {$itemId} ORDER BY id")->loadAssocList(),
    ];
};
$rowsOf = static function (int $itemId) use ($db, $p): array {
    return $db->setQuery(
        "SELECT IFNULL(combination_id, 0) AS unit, mode, value, override_value, override_type FROM `{$p}alfa_items_prices` WHERE item_id = {$itemId} ORDER BY id",
    )->loadAssocList();
};

$result = ['error' => 'not run'];
// Every table the products' saves and the price window write, this process's copies from here (HeldCatalogue), the
// work sealed.
HeldCatalogue::engage($db);
ProcessSeam::seal();

$runSuperUser = OwnShop::superUser($db, 'list-price');
// The operator: a super user.
$super = $runSuperUser;
$operator = new User($super);
$app->loadIdentity($operator);
$category = OwnCatalogue::category($db, name: 'LP category ' . $run);

try {
    // [LP1] [LP2] [LP4] products without variants.
    $pOne = $product('one', [$posted('50')]);
    $pSale = $product('sale', [$posted('50', '39', 'final')]);
    $pNone = $product('none', []);

    // [LP3] variants: S its own 10, M as the product (20), L its own 22.58, U unpublished at 1.
    $pVar = $product('var', [$posted('20')]);
    $vS = $variant($pVar, 1, [['price', '10', null, 'start', null]]);
    $vM = $variant($pVar, 2);
    $vL = $variant($pVar, 3, [['price', '22.58', null, 'start', null]]);
    $vU = $variant($pVar, 4, [['price', '1', null, 'start', null]], 0);

    // [LP5] a product with no price of its own: one variant priced, one adjusting a price that is not there.
    $pPart = $product('part', []);
    $vPriced = $variant($pPart, 1, [['price', '7', null, 'start', null]]);
    $vAdjust = $variant($pPart, 2, [['adjust', '5', null, 'final', '+']]);

    // [LP6] 20 and 21 different variant prices; [LP7] 30 variants at one price.
    $pTwenty = $product('twenty', [$posted('100')]);
    $twenty = [];

    for ($n = 1; $n <= 20; $n++) {
        $twenty[] = $variant($pTwenty, $n, [['price', (string) (10 + $n), null, 'start', null]]);
    }

    $pTwentyOne = $product('twentyone', [$posted('100')]);
    $twentyOne = [];

    for ($n = 1; $n <= 21; $n++) {
        $twentyOne[] = $variant($pTwentyOne, $n, [['price', (string) (10 + $n), null, 'start', null]]);
    }

    $pSame = $product('same', [$posted('100')]);

    for ($n = 1; $n <= 30; $n++) {
        $variant($pSame, $n, [['price', '33', null, 'start', null]]);
    }

    // [LP10] a range with one of its variants on sale: 10 taken down to 8, beside 22.
    $pRangeSale = $product('rangesale', [$posted('20')]);
    $variant($pRangeSale, 1, [['price', '10', '8', 'final', null]]);
    $variant($pRangeSale, 2, [['price', '22', null, 'start', null]]);

    // [LW9] a variant with a custom discount of its own.
    $pDisc = $product('disc', [$posted('40')]);
    $vDisc = $variant($pDisc, 1, [['price', '30', '25', 'start', null]]);

    echo 'fixture ids: alfa_items=' . implode(',', [$pOne, $pSale, $pNone, $pVar, $pPart, $pTwenty, $pTwentyOne, $pSame, $pRangeSale, $pDisc]) . " (in this process's copies)\n";

    $page = ItemListPrices::forItems(itemIds: [$pOne, $pSale, $pNone, $pVar, $pPart, $pTwenty, $pTwentyOne, $pSame]);
    $plan = ItemListPrices::plan(itemIds: [$pOne, $pSale, $pNone, $pVar, $pPart, $pTwenty, $pTwentyOne, $pSame]);
    $card = AlfapricesField::rowPreview($pOne, []);
    $saleUnit = (new PriceCalculator())->calculate(productIds: $pSale, quantities: 1, context: AlfapricesField::anyContext());

    $result = [
        'order' => array_keys($page),
        'one' => $described($page[$pOne]),
        'one_engine' => $shown($charged($pOne)),
        'one_card' => round(max(0.0, ($card['a'] * 50) + $card['b']), $currency->getDecimalPlaces()),
        'one_amount' => round($page[$pOne]->low->getAmount(), $currency->getDecimalPlaces()),
        'sale' => $described($page[$pSale]),
        'sale_from' => $shown($saleUnit->getBasePriceWithTax()),
        'none' => $described($page[$pNone]),
        'var' => $described($page[$pVar]),
        'var_range' => $extremes([$charged($pVar), $charged($pVar, $vS), $charged($pVar, $vL)]),
        'var_units' => $plan['units'][$pVar] ?? null,
        'part' => $described($page[$pPart]),
        'part_price' => $shown($charged($pPart, $vPriced)),
        'part_adjust' => $charged($pPart, $vAdjust),
        'twenty' => $described($page[$pTwenty]),
        'twenty_range' => $extremes(array_map(static fn (int $id): ?Money => $charged($pTwenty, $id), [$twenty[0], $twenty[19]])),
        'twenty_units' => \count($plan['units'][$pTwenty] ?? []),
        'twentyone' => $described($page[$pTwentyOne]),
        'twentyone_units' => $plan['units'][$pTwentyOne] ?? null,
        'twentyone_beyond' => $plan['beyond'][$pTwentyOne] ?? null,
        'same' => $described($page[$pSame]),
        'same_units' => \count($plan['units'][$pSame] ?? []),
        'same_weight' => array_values($plan['weights'][$pSame] ?? []),
        'same_price' => $shown($charged($pSame, (int) ($plan['units'][$pSame][0] ?? 0))),
    ];

    // [LP8] the list's cell.
    $figureLayout = new FileLayout('prices.figure', JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    $windowUrl = 'index.php?option=com_alfa&view=item&layout=prices&id=' . $pSale;
    $linked = $figureLayout->render(['id' => $pSale, 'figure' => $page[$pSale], 'name' => 'Lamp', 'url' => $windowUrl]);
    $plain = $figureLayout->render(['id' => $pNone, 'figure' => $page[$pNone], 'name' => 'Sample', 'url' => '']);
    $escaped = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $saleWords = $result['sale']['low'] . ' ' . Text::sprintf('COM_ALFA_ITEMS_PRICE_SALE_FROM', $result['sale_from']);
    // What a sighted reader sees: the markup without its visually hidden text and its attributes.
    $seen = static fn (string $markup): string => trim((string) preg_replace('~\s+~', ' ', strip_tags((string) preg_replace('~<span class="visually-hidden">.*?</span>~s', '', $markup))));
    $result['cell'] = [
        'marked' => str_contains($linked, 'data-inline-cell="price" data-id="' . $pSale . '"'),
        'link' => str_contains($linked, 'href="' . $escaped($windowUrl) . '"') && str_contains($linked, 'data-action-frame-link'),
        'title' => str_contains($linked, 'data-frame-title="' . $escaped(Text::sprintf('COM_ALFA_PRICE_WINDOW_TITLE', 'Lamp')) . '"'),
        'struck' => (bool) preg_match('~<del class="price-was" aria-hidden="true">' . preg_quote($escaped($result['sale_from']), '~') . '</del>\s*<span class="price-now" aria-hidden="true">'
            . preg_quote($escaped($result['sale']['low']), '~') . '</span>~', $linked),
        'seen' => $seen($linked),
        'heard' => str_contains($linked, '<span class="visually-hidden">' . $escaped($saleWords) . '</span>'),
        'hovered' => str_contains($linked, 'title="' . $escaped($saleWords . "\n" . Text::_('COM_ALFA_ITEMS_PRICE_CHANGE')) . '"'),
        'plain_no_link' => !str_contains($plain, '<a ') && str_contains($plain, Text::_('COM_ALFA_ITEMS_PRICE_NONE')),
    ];

    // [LP10] the range with a variant on sale, and the range with none.
    $rangeSale = $figureOf($pRangeSale);
    $rangeWords = Text::sprintf('COM_ALFA_ITEMS_PRICE_RANGE', $shown($rangeSale->low), $shown($rangeSale->high));
    $rangeLinked = $figureLayout->render(['id' => $pRangeSale, 'figure' => $rangeSale, 'name' => 'Range', 'url' => $windowUrl]);
    $rangePlain = $figureLayout->render(['id' => $pVar, 'figure' => $page[$pVar], 'name' => 'Var', 'url' => $windowUrl]);
    $result['range_sale'] = [
        'figure' => [$rangeSale->kind, $shown($rangeSale->low), $shown($rangeSale->high), $rangeSale->sale, $rangeSale->from],
        'engine' => $extremes([$charged($pRangeSale, (int) $db->setQuery("SELECT MIN(id) FROM `{$p}alfa_item_combinations` WHERE item_id = {$pRangeSale}")->loadResult()),
            $charged($pRangeSale, (int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_item_combinations` WHERE item_id = {$pRangeSale}")->loadResult())]),
        'seen' => $seen($rangeLinked),
        'heard' => str_contains($rangeLinked, '<span class="visually-hidden">' . $escaped($rangeWords . ' ' . Text::_('COM_ALFA_ITEMS_PRICE_RANGE_SALE')) . '</span>'),
        'hovered' => str_contains($rangeLinked, 'title="' . $escaped($rangeWords . ' ' . Text::_('COM_ALFA_ITEMS_PRICE_RANGE_SALE') . "\n" . Text::_('COM_ALFA_ITEMS_PRICE_CHANGE')) . '"'),
        'none' => [$page[$pVar]->sale, str_contains($rangePlain, 'price-sale-mark'), str_contains($rangePlain, '<del')],
    ];

    // [LW1] the window of the product with three current variants: the grid, its cells posting the price cells.
    $windowVar = PriceWindow::open(itemId: $pVar, userId: $super);
    $cellOfS = (new FileLayout('combinations.quickprice', JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'))->render([
        'combination' => $windowVar->combinations[0],
        'itemId' => $pVar,
        'base' => 'jform[combination_price_cells][' . $vS . ']',
        'priceCoef' => [],
        'openEdit' => false,
    ]);
    $result['window_grid'] = [
        'variants' => $windowVar->variants,
        'count' => $windowVar->variantCount,
        'first' => (int) $windowVar->combinations[0]->id,
        'editable' => $windowVar->editable(),
        'state' => $windowVar->pricesState === (PricesState::ofItems([$pVar])[$pVar] ?? null),
        'cell_value' => str_contains($cellOfS, 'name="jform[combination_price_cells][' . $vS . '][quick][value]"'),
        'cell_baseline' => str_contains($cellOfS, 'name="jform[combination_price_cells][' . $vS . '][quick_baseline][value]" value="10.00000000"'),
    ];

    // [LW4] variants with their own discount rules switch: one coefficient set for each switch, named by each cell.
    $pRules = $product('rules', [$posted('60')]);
    $variant($pRules, 1, [['price', '10', null, 'start', null]]);
    $vApply = $variant($pRules, 2, [['price', '11', null, 'start', null]], 1, 1);
    $variant($pRules, 3, [['price', '12', null, 'start', null]], 1, 0);
    $windowRules = PriceWindow::open(itemId: $pRules, userId: $super);
    $rulesCoef = AlfapricesField::gridCoefficients(itemId: $pRules, combinations: $windowRules->combinations);
    $cellLayout = new FileLayout('combinations.quickprice', JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    $namedSet = static function (object $combination) use ($cellLayout, $pRules, $rulesCoef): string {
        $html = $cellLayout->render(['combination' => $combination, 'itemId' => $pRules, 'base' => 'x', 'priceCoef' => $rulesCoef, 'openEdit' => false]);

        return preg_match('~data-quick-rules="([a-z]+)"~', $html, $found) ? $found[1] : '';
    };
    $applyPreview = AlfapricesField::rowPreview($pRules, [], combinationId: $vApply);
    $result['rules'] = [
        'sets' => array_keys($rulesCoef['sets']),
        'shape' => array_map(static fn (array $set): array => array_keys($set), $rulesCoef['sets']),
        'apply' => [$rulesCoef['sets']['apply']['a'] ?? null, $rulesCoef['sets']['apply']['b'] ?? null],
        'apply_preview' => [$applyPreview['a'], $applyPreview['b']],
        'cells' => array_map($namedSet, $windowRules->combinations),
    ];

    // [LW5] past the grid's bound: the variants listed with their prices.
    $windowMany = PriceWindow::open(itemId: $pTwentyOne, userId: $super);
    $listedVariants = $windowMany->combinations;
    $lastListed = (int) end($listedVariants)->id;
    $result['window_list'] = [
        'variants' => $windowMany->variants,
        'count' => $windowMany->variantCount,
        'listed' => \count($windowMany->combinations) <= PriceWindow::LISTED_VARIANTS && \count($windowMany->combinations) === 21,
        'first' => $described($windowMany->figures[$twentyOne[0]]),
        'first_engine' => $shown($charged($pTwentyOne, $twentyOne[0])),
        'last' => $windowMany->figures[$lastListed]->low?->format(false),
        'last_engine' => $shown($charged($pTwentyOne, $lastListed)),
    ];

    // [LW6] Save: the product's row from 20 to 25, S's cell from 10 to 12, L's posted as drawn, M's left empty.
    $keptVariants = $untouched($pVar);
    $productRow = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items_prices` WHERE item_id = {$pVar} AND combination_id IS NULL")->loadResult();
    $state = PricesState::ofItems([$pVar])[$pVar];
    $cell = static fn (string $mode, string $value, string $drawn): array => [
        'quick' => ['mode' => $mode, 'operation' => '+', 'value' => $value, 'target' => 'final'],
        'quick_baseline' => ['mode' => $mode, 'operation' => '+', 'value' => $drawn, 'target' => 'final'],
    ];
    $jform = [
        'prices' => [['id' => $productRow] + $posted('25')],
        'combination_price_cells' => [
            $vS => $cell('price', '12', '10.00000000'),
            $vM => $cell('adjust', '', ''),
            $vL => $cell('price', '22.58000000', '22.58000000'),
        ],
    ];
    $saved = $saveWindow($pVar, $jform, $state);
    $after = $figureOf($pVar);
    $result['save'] = [
        'saved' => $saved['saved'],
        'closes' => $saved['closes'],
        'message' => $saved['message'],
        'rows' => $rowsOf($pVar),
        'untouched' => $untouched($pVar) === $keptVariants,
        'figure' => [$after->kind, $after->low?->format(false), $after->high?->format(false)],
        'figure_engine' => $extremes([$charged($pVar), $charged($pVar, $vS), $charged($pVar, $vL)]),
    ];

    // [LW8] a variant price the column cannot store: refused before anything is written, the typed rows kept.
    $rowsBefore = $rowsOf($pVar);
    $state = PricesState::ofItems([$pVar])[$pVar];
    $jform['prices'] = [['id' => $productRow] + $posted('26')];
    $jform['combination_price_cells'] = [$vS => $cell('price', '1.123456789', '12.00000000')];
    $refused = $saveWindow($pVar, $jform, $state);
    $kept = $app->getUserState(PriceWindow::KEPT_POST);
    $result['invalid'] = [
        'saved' => $refused['saved'],
        'closes' => $refused['closes'],
        'said' => \in_array(Text::sprintf('COM_ALFA_COMBI_QUICK_PRICE_INVALID', '#' . $vS, '1.123456789'), $refused['queue'], true),
        'rows' => $rowsOf($pVar) === $rowsBefore,
        'kept' => [(int) ($kept['id'] ?? 0), (string) ($kept['prices'][0]['value'] ?? '')],
    ];
    $app->setUserState(PriceWindow::KEPT_POST, null);

    // [LW9] switching the variant with a custom discount to an adjustment: refused, nothing written.
    $discRows = $rowsOf($pDisc);
    $discRow = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items_prices` WHERE item_id = {$pDisc} AND combination_id IS NULL")->loadResult();
    $refusedDisc = $saveWindow($pDisc, [
        'prices' => [['id' => $discRow] + $posted('40')],
        'combination_price_cells' => [$vDisc => [
            'quick' => ['mode' => 'adjust', 'operation' => '+', 'value' => '2', 'target' => 'final'],
            'quick_baseline' => ['mode' => 'price', 'operation' => '+', 'value' => '30.00000000', 'target' => 'final'],
        ]],
    ], PricesState::ofItems([$pDisc])[$pDisc]);
    $result['discount'] = [
        'saved' => $refusedDisc['saved'],
        'said' => \in_array(Text::sprintf('COM_ALFA_COMBI_QUICK_KEEPS_DISCOUNT', '#' . $vDisc), $refusedDisc['queue'], true),
        'rows' => $rowsOf($pDisc) === $discRows,
    ];

    // [LW10] a save made on the prices as they were before [LW6]: refused, nothing written.
    $rowsBefore = $rowsOf($pVar);
    $stale = $saveWindow($pVar, [
        'prices' => [['id' => $productRow] + $posted('30')],
        'combination_price_cells' => [],
    ], PricesState::ofItems([$pOne])[$pOne]);
    $result['stale'] = [
        'saved' => $stale['saved'],
        'closes' => $stale['closes'],
        'message' => $stale['message'],
        'rows' => $rowsOf($pVar) === $rowsBefore,
    ];

    // [LW11] another user holds the product: the window is read only and the save is refused.
    ProcessSeam::update('alfa_items', ['checked_out' => $super + 100000, 'checked_out_time' => gmdate('Y-m-d H:i:s')], ['id' => $pVar]);
    $held = PriceWindow::open(itemId: $pVar, userId: $super);
    $rowsBefore = $rowsOf($pVar);
    $heldSave = $saveWindow($pVar, [
        'prices' => [['id' => $productRow] + $posted('31')],
        'combination_price_cells' => [],
    ], PricesState::ofItems([$pVar])[$pVar]);
    $result['held'] = [
        'editable' => $held->editable(),
        'by' => $held->heldBy,
        'saved' => $heldSave['saved'],
        'closes' => $heldSave['closes'],
        'message' => $heldSave['message'],
        'rows' => $rowsOf($pVar) === $rowsBefore,
    ];

    // [LW12] the buttons: read only as held, then free again; a Save of the product's row as it stands.
    $result['buttons'] = ['held' => $saveButtons($held, 'priceWindow', 'addPriceWindowToolbar')];
    ProcessSeam::update('alfa_items', ['checked_out' => null, 'checked_out_time' => null], ['id' => $pVar]);
    $result['buttons']['free'] = $saveButtons(PriceWindow::open(itemId: $pVar, userId: $super), 'priceWindow', 'addPriceWindowToolbar');
    $applied = $saveWindow($pVar, [
        'prices' => [['id' => $productRow] + $posted('25')],
        'combination_price_cells' => [],
    ], PricesState::ofItems([$pVar])[$pVar], 'applyPrices');
    $result['buttons']['applied'] = [$applied['saved'], $applied['closes']];

    // [LE1] the product's editor posts its presence marker; a variant's editor (its Studio) does not.
    $pEmpty = $product('empty', [$posted('70'), $posted('71')]);
    $pKeep = $product('keep', [$posted('80')]);
    $pWindowEmpty = $product('windowempty', [$posted('90')]);
    $editorForm = $itemModel->getForm([], false);
    $editorForm->bind(['id' => $pKeep, 'prices' => []]);
    $studioEditor = AlfapricesField::renderPrices(controlBase: 'jform[combination_prices][1]', rows: [], showModify: true, itemId: $pKeep);
    $result['presence'] = [
        'form' => str_contains((string) $editorForm->getInput('prices'), 'name="jform[prices_posted]" value="1" data-price-presence'),
        'studio' => str_contains($studioEditor, 'data-price-presence'),
    ];

    // [LE2] the product form's save with its editor emptied of every row removes them; a form without the editor keeps
    // them.
    $emptied = $posts[$pEmpty];
    unset($emptied['prices']);
    $saveItem($emptied + ['prices_posted' => '1']);
    $kept = $posts[$pKeep];
    unset($kept['prices']);
    $saveItem($kept);
    $result['presence']['screen'] = [\count($rowsOf($pEmpty)), \count($rowsOf($pKeep))];

    // [LE3] the window's save with its editor emptied of every row removes them.
    $windowEmptied = $saveWindow($pWindowEmpty, ['prices_posted' => '1', 'combination_price_cells' => []], PricesState::ofItems([$pWindowEmpty])[$pWindowEmpty]);
    $result['presence']['window'] = [$windowEmptied['saved'], \count($rowsOf($pWindowEmpty))];

    // [LE4] a write built in code that leaves prices out keeps them.
    $codeWrite = ItemWriteService::change(id: $pKeep)->with(['sku' => 'LP-' . strtoupper($run)])->save();
    $result['presence']['code'] = [$codeWrite->saved, \count($rowsOf($pKeep))];

    // [LU1] an editor names only the accounts its rows hold: a row's User offers Any and its own account, the new row
    // Any alone.
    $userEditor = AlfapricesField::renderPrices(controlBase: 'jform[prices]', rows: [['id' => 0, 'value' => '5', 'user_id' => $super, 'state' => 1]], itemId: $pKeep);
    $optionsOf = static function (string $html, string $name): array {
        if (!preg_match('~<select name="' . preg_quote($name, '~') . '"[^>]*>(.*?)</select>~s', $html, $select)) {
            return ['missing'];
        }

        preg_match_all('~<option value="([^"]*)"~', $select[1], $values);

        return $values[1];
    };
    // The attributes of the first element of that name, each read on its own (a bare one is ''), its value unescaped:
    // never by its place among the others, so a mark added beside them (data-alfa-search) changes nothing here.
    $attributesOf = static function (string $html, string $element): array {
        if (!preg_match('~<' . preg_quote($element, '~') . '\b([^>]*)>~', $html, $tag)) {
            return [];
        }

        preg_match_all('~([^\s=/>"]+)(?:="([^"]*)")?~', $tag[1], $pairs, PREG_SET_ORDER);
        $attributes = [];

        foreach ($pairs as $pair) {
            $attributes[$pair[1]] = html_entity_decode($pair[2] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    };
    $userSearch = $attributesOf($userEditor, 'joomla-field-fancy-select');
    $result['users'] = [
        'held' => $optionsOf($userEditor, 'jform[prices][0][user_id]'),
        'new' => $optionsOf($userEditor, 'jform[prices][__PIDX__][user_id]'),
        'searchable' => [
            'remote-search' => $userSearch['remote-search'] ?? null,
            'term-key' => $userSearch['term-key'] ?? null,
            'min-term-length' => $userSearch['min-term-length'] ?? null,
            'url' => preg_match('~^index\.php\?option=com_alfa&task=users\.search&format=json&[0-9a-f]{32}=1$~', $userSearch['url'] ?? '') === 1,
        ],
    ];

    // [LQ1] [LQ2] [LQ3] a product sold from 3 pieces, with a price for 1 or 2 and a lower one from 3: priced at 3, as the
    // shop's cards price it; and a variant of such a product, in the window's list.
    $tier = static fn (string $value, string $from, string $to): array => ['quantity_start' => $from, 'quantity_end' => $to] + $posted($value);
    $pTier = $product('tier', [$tier('10', '1', '2'), $tier('8', '3', '')], ['quantity_min' => '3']);
    $pTierVariant = $product('tiervariant', [$posted('10')], ['quantity_min' => '3']);
    $vTier = ProcessSeam::insert('alfa_item_combinations', ['item_id' => $pTierVariant, 'signature' => 'lp-tier', 'sku' => '', 'state' => 1, 'ordering' => 1, 'default_on' => 1, 'manage_stock' => 0]);

    foreach ([['20', 1, 2], ['18', 3, null]] as [$value, $from, $to]) {
        ProcessSeam::insert('alfa_items_prices', [
            'item_id' => $pTierVariant, 'combination_id' => $vTier, 'mode' => 'price', 'value' => $value, 'override_type' => 'start', 'currency_id' => 0,
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'quantity_start' => $from, 'quantity_end' => $to, 'state' => 1,
        ]);
    }

    PriceDataLoader::forgetLoaded();
    $atQuantity = static function (int $itemId, int $quantity, int $combinationId = 0): ?string {
        PriceDataLoader::forgetLoaded();
        $priced = (new PriceCalculator())->calculate(
            productIds: $itemId,
            quantities: $quantity,
            context: AlfapricesField::anyContext(),
            selection: $combinationId > 0 ? new VariantSelection(combinationId: $combinationId) : null,
        );

        return $priced->isPriced() ? $priced->getPrice()->format(false) : null;
    };
    $tierPlan = ItemListPrices::plan(itemIds: [$pTier, $pOne]);
    $tierFigures = ItemListPrices::forItems(itemIds: [$pTier, $pTierVariant, $pOne]);
    $tierRow = $db->setQuery("SELECT id, quantity_min FROM `{$p}alfa_items` WHERE id = {$pTier}")->loadObject();
    $result['opening'] = [
        'tier' => [$tierFigures[$pTier]->kind, $tierFigures[$pTier]->low?->format(false), $tierFigures[$pTier]->quantity],
        'tier_engine' => [$atQuantity($pTier, 3), $atQuantity($pTier, 1)],
        'quantities' => [$tierPlan['quantities'][$pTier] ?? null, $tierPlan['quantities'][$pOne] ?? null],
        'catalog_rule' => PricingIntent::catalog()->getQuantityForItem($tierRow),
        'cells' => [
            str_contains($figureLayout->render(['id' => $pTier, 'figure' => $tierFigures[$pTier], 'url' => '']), htmlspecialchars(Text::sprintf('COM_ALFA_ITEMS_PRICE_MINIMUM', 3), ENT_QUOTES, 'UTF-8')),
            str_contains($figureLayout->render(['id' => $pOne, 'figure' => $tierFigures[$pOne], 'url' => '']), htmlspecialchars(Text::sprintf('COM_ALFA_ITEMS_PRICE_MINIMUM', 1), ENT_QUOTES, 'UTF-8')),
        ],
        'variant_list' => [$tierFigures[$pTierVariant]->low?->format(false), ItemListPrices::forVariants(itemId: $pTierVariant, combinationIds: [$vTier])[$vTier]->low?->format(false)],
        'variant_engine' => $atQuantity($pTierVariant, 3, $vTier),
    ];

    // [LA2] [LA3] a page of 101 products: the first 100 priced, the 101st not worked out. The page is the fixtures of this
    // run and ids no product holds (priced as no price), with the product of variants last.
    $fixtures = [$pOne, $pSale, $pNone, $pPart, $pTwenty, $pTwentyOne, $pSame, $pTier];
    $absent = (int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_items`")->loadResult() + 1000;
    $pageIds = $fixtures;

    while (\count($pageIds) < ItemListPrices::PAGE_PRODUCTS) {
        $pageIds[] = $absent++;
    }

    $pageIds[] = $pVar;
    PriceDataLoader::forgetLoaded();
    $bounded = ItemListPrices::forPage(itemIds: $pageIds);
    $result['bound'] = [
        'count' => \count($bounded),
        'order' => array_keys($bounded) === $pageIds,
        'first' => [$bounded[$pOne]->kind, $bounded[$pOne]->low?->format(false)],
        'first_alone' => ItemListPrices::forItems(itemIds: [$pOne])[$pOne]->low?->format(false),
        'absent' => $bounded[$pageIds[ItemListPrices::PAGE_PRODUCTS - 1]]->kind,
        'last' => $bounded[$pVar]->kind,
        'small' => array_map(static fn (ItemPriceFigure $f): string => $f->kind, ItemListPrices::forPage(itemIds: [$pOne, $pVar])),
        'link' => $figureLayout->render(['id' => $pVar, 'figure' => $bounded[$pVar], 'name' => 'Vest', 'url' => 'index.php?option=com_alfa&view=item&layout=prices&id=' . $pVar]),
        'text' => $figureLayout->render(['id' => $pVar, 'figure' => $bounded[$pVar], 'name' => 'Vest', 'url' => '']),
    ];
    // The ids the arms below name, read from here: the fixtures were made in this block.
    $result['ids'] = ['one' => $pOne, 'var' => $pVar, 'S' => $vS, 'L' => $vL, 'U' => $vU];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
} finally {
    $app->setUserState(PriceWindow::KEPT_POST, null);
    ProcessSeam::unseal();
}

// [LU2] [LU3] The account search, by name, username or e-mail, a page at most, nothing for a term shorter than two
// letters: over this process's copy of the accounts, with the run's page and one more of accounts made in it alone.
$searched = ['error' => 'not run'];

try {
    ProcessSeam::engage($db, 'users');
    ProcessSeam::seal();
    $prefix = 'lp-disposable-' . $run . '-';
    $accounts = [];

    for ($n = 1; $n <= AccountSearch::PAGE + 1; $n++) {
        $accounts[$n] = ProcessSeam::insert('users', [
            'name' => 'LP disposable ' . $run . ' ' . $n, 'username' => $prefix . $n, 'email' => $prefix . $n . '@example.invalid', 'password' => '',
            'block' => 1, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'activation' => '', 'otpKey' => '', 'otep' => '',
        ]);
    }

    $found = AccountSearch::search(term: $prefix . '1');
    $page = AccountSearch::search(term: $prefix);
    $searched = [
        'found' => \in_array((string) $accounts[1], array_column($found, 'value'), true),
        'shape' => array_keys($found[0] ?? []),
        'short' => AccountSearch::search(term: substr($prefix, 0, 1)),
        'page' => \count($page),
        'ordered' => ($page[0]['text'] ?? '') === 'LP disposable ' . $run . ' 1 (' . $prefix . '1)',
    ];
} catch (\Throwable $e) {
    $searched = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
}

if (isset($result['error'])) {
    $check('[LP0] the fixtures and the arms run', $result, []);
} else {
    ['one' => $pOne, 'var' => $pVar, 'S' => $vS, 'L' => $vL, 'U' => $vU] = $result['ids'];
    echo "\nthe figure\n";
    $check('[LP1] the page answers every product it asked for, in its order', \count($result['order']), 8);
    $check('[LP1] ★ a product without variants: one figure, what the engine charges for one piece',
        [$result['one']['kind'], $result['one']['low'], $result['one']['from']], [ItemPriceFigure::PRICE, $result['one_engine'], null]);
    $check('[LP1] ★ the same figure as the price card\'s after-discounts figure for its any-context row', $result['one_amount'], $result['one_card']);
    $check('[LP2] ★ a sale typed as the final price: the sale, and the price it was taken off',
        [$result['sale']['kind'], $result['sale']['low'], $result['sale']['from']],
        [ItemPriceFigure::PRICE, Money::of('39', $currency)->format(false), $result['sale_from']]);
    $check('[LP3] ★ variants priced differently: the lowest to the highest of the product\'s price and the variants\' own',
        [$result['var']['kind'], $result['var']['low'], $result['var']['high']],
        [ItemPriceFigure::RANGE, $result['var_range'][0], $result['var_range'][1]]);
    $check('[LP3] the units priced: the product for M, which sells at its price, then S and L; U is unpublished', $result['var_units'], [0, $vS, $vL]);
    $check('[LP4] ★ a product with no price row: no price', [$result['none']['kind'], $result['none']['low']], [ItemPriceFigure::NONE, null]);
    $check('[LP5] a variant that cannot be priced is left out of the figure and counted',
        [$result['part']['kind'], $result['part']['low'], $result['part']['unpriced'], $result['part_adjust']],
        [ItemPriceFigure::PRICE, $result['part_price'], 1, null]);

    echo "\nthe display bound\n";
    $check('[LP6] the bound is 20 different variant prices', ItemListPrices::VARIANT_PRICES, 20);
    $check('[LP6] ★ 20 different prices: summed up, the lowest to the highest, from 20 engine units',
        [$result['twenty']['kind'], $result['twenty']['low'], $result['twenty']['high'], $result['twenty_units']],
        [ItemPriceFigure::RANGE, $result['twenty_range'][0], $result['twenty_range'][1], 20]);
    $check('[LP6] ★ 21 different prices: not summed up, the number said, no unit of it priced',
        [$result['twentyone']['kind'], $result['twentyone']['prices'], $result['twentyone_units'], $result['twentyone_beyond']],
        [ItemPriceFigure::BEYOND, 21, null, 21]);
    $check('[LP7] ★ 30 variants at one price: one figure from one engine unit that stands for all 30',
        [$result['same']['kind'], $result['same']['low'], $result['same_units'], $result['same_weight']],
        [ItemPriceFigure::PRICE, $result['same_price'], 1, [30]]);

    echo "\nthe list's cell\n";
    $check('[LP8] the cell is the list\'s price cell of the product, a link into its price window titled with its name',
        [$result['cell']['marked'], $result['cell']['link'], $result['cell']['title']], [true, true, true]);
    $check('[LP8] without the window\'s address (a user who may not change prices): text, no link', $result['cell']['plain_no_link'], true);
    $check('[LP8] ★ on sale: the price before the sale struck through, then the price paid; seen as the two figures alone',
        [$result['cell']['struck'], $result['cell']['seen']], [true, $result['sale_from'] . ' ' . $result['sale']['low']]);
    $check('[LP8] ★ the word sale only for screen readers (visually hidden) and in the title, above the window\'s hint',
        [$result['cell']['heard'], $result['cell']['hovered']], [true, true]);
    $check('[LP10] ★ a range with a variant on sale: the lowest to the highest the engine charges, marked as on sale, with no price it was taken off',
        $result['range_sale']['figure'], [ItemPriceFigure::RANGE, $result['range_sale']['engine'][0], $result['range_sale']['engine'][1], true, null]);
    $check('[LP10] ★ seen as the range alone with a small sale mark; the sale for screen readers and in the title',
        [$result['range_sale']['seen'], $result['range_sale']['heard'], $result['range_sale']['hovered']],
        [Text::sprintf('COM_ALFA_ITEMS_PRICE_RANGE', $result['range_sale']['engine'][0], $result['range_sale']['engine'][1]) . ' %', true, true]);
    $check('[LP10] a range with no sale carries no mark and strikes nothing', $result['range_sale']['none'], [false, false, false]);

    echo "\nthe price window\n";
    $check('[LW1] up to 20 variants: the grid of every current variant, editable, read on the stored prices\' state',
        [$result['window_grid']['variants'], $result['window_grid']['count'], $result['window_grid']['first'], $result['window_grid']['editable'], $result['window_grid']['state']],
        [PriceWindow::VARIANTS_GRID, 4, $vS, true, true]);
    $check('[LW2] a cell posts the variant\'s price under combination_price_cells, with the cell as it was drawn',
        [$result['window_grid']['cell_value'], $result['window_grid']['cell_baseline']], [true, true]);
    $check('[LW4] ★ one coefficient set for each switch the variants hold, in their order, each with its own a, b and discounts',
        [$result['rules']['sets'], $result['rules']['shape']],
        [['apply', 'excluded'], ['apply' => ['a', 'b', 'discounts'], 'excluded' => ['a', 'b', 'discounts']]]);
    $check('[LW4] the apply set is the preview of a variant that applies the rules', $result['rules']['apply'], $result['rules']['apply_preview']);
    $check('[LW4] ★ each cell names its variant\'s set: the one that follows the product, the one that applies, the one excluded',
        $result['rules']['cells'], ['product', 'apply', 'excluded']);
    $check('[LW5] 21 variants: listed, each with the price a visitor pays',
        [$result['window_list']['variants'], $result['window_list']['count'], $result['window_list']['listed'], $result['window_list']['first']['low'], $result['window_list']['last']],
        [PriceWindow::VARIANTS_LIST, 21, true, $result['window_list']['first_engine'], $result['window_list']['last_engine']]);

    $check('[LW6] ★ Save writes through the item save and comes back to the window saved', [$result['save']['saved'], $result['save']['message']], [true, Text::_('COM_ALFA_PRICE_WINDOW_SAVED')]);
    $check('[LW6] ★ the product\'s row and S\'s cell are written; L, posted as drawn, M, left empty, and U are not',
        $result['save']['rows'],
        [
            ['unit' => '0', 'mode' => 'price', 'value' => '25.00000000', 'override_value' => null, 'override_type' => 'start'],
            ['unit' => (string) $vS, 'mode' => 'price', 'value' => '12.00000000', 'override_value' => null, 'override_type' => 'start'],
            ['unit' => (string) $vL, 'mode' => 'price', 'value' => '22.58000000', 'override_value' => null, 'override_type' => 'start'],
            ['unit' => (string) $vU, 'mode' => 'price', 'value' => '1.00000000', 'override_value' => null, 'override_type' => 'start'],
        ]);
    $check('[LW6] ★ nothing else of the product or its variants changes (state, SKU, category, stock tracking, switch, order, default)', $result['save']['untouched'], true);
    $check('[LW6] the list\'s figure follows the save', $result['save']['figure'], [ItemPriceFigure::RANGE, $result['save']['figure_engine'][0], $result['save']['figure_engine'][1]]);

    $check('[LW8] ★ a variant price the column cannot store is refused with the grid\'s sentence, nothing written',
        [$result['invalid']['saved'], $result['invalid']['said'], $result['invalid']['rows']], [false, true, true]);
    $check('[LW8] the typed rows are kept for the window of that product', $result['invalid']['kept'], [$pVar, '26']);
    $check('[LW9] ★ a cell that would take the variant\'s custom discount with it is refused, nothing written',
        [$result['discount']['saved'], $result['discount']['said'], $result['discount']['rows']], [false, true, true]);
    $check('[LW10] ★ a save over prices changed since the window read them is refused, nothing written',
        [$result['stale']['saved'], $result['stale']['message'], $result['stale']['rows']], [false, Text::_('COM_ALFA_PRICE_WINDOW_CHANGED'), true]);
    $check('[LW11] ★ another user holds the product: the window is read only, the save refused with the list\'s notice, nothing written',
        [$result['held']['editable'], $result['held']['by'], $result['held']['saved'], $result['held']['message'], $result['held']['rows']],
        [false, $super + 100000, false, Text::_('COM_ALFA_INLINE_LOCKED'), true]);
    $check('[LW12] ★ the buttons: Save, then Save & Close; a window shown read only has neither',
        [$result['buttons']['free'], $result['buttons']['held']],
        [[['item.applyPrices', 'JTOOLBAR_APPLY'], ['item.savePrices', 'JTOOLBAR_SAVE']], []]);
    $check('[LW12] ★ Save comes back to the window open, Save & Close asks it to close',
        [$result['buttons']['applied'], [$result['save']['saved'], $result['save']['closes']]], [[true, false], [true, true]]);
    $check('[LW12] ★ a refused Save & Close comes back open (a price refused, prices changed elsewhere, another user\'s hold)',
        [$result['invalid']['closes'], $result['stale']['closes'], $result['held']['closes']], [false, false, false]);

    echo "\nan editor emptied of every row\n";
    $check('[LE1] the product\'s editor posts its presence marker; a variant\'s editor does not',
        [$result['presence']['form'], $result['presence']['studio']], [true, false]);
    $check('[LE2] ★ the product form\'s save with its editor emptied removes every row; a form without the editor keeps them',
        $result['presence']['screen'], [0, 1]);
    $check('[LE3] ★ the window\'s save with its editor emptied removes every row', $result['presence']['window'], [true, 0]);
    $check('[LE4] ★ a write built in code that leaves prices out keeps them', $result['presence']['code'], [true, 1]);

    echo "\na price row's User\n";
    $check('[LU1] ★ an editor names only the accounts its rows hold: the row\'s User offers Any and its own account, a new row Any alone',
        [$result['users']['held'], $result['users']['new']], [['0', (string) $super], ['0']]);
    $check('[LU1] the User is Joomla\'s fancy select searching the accounts as typed through users.search, with the form\'s token',
        $result['users']['searchable'], ['remote-search' => '', 'term-key' => 'like', 'min-term-length' => '2', 'url' => true]);

    echo "\nthe opening quantity\n";
    $check('[LQ1] ★ a product sold from 3 pieces is priced at 3, as the shop\'s cards price it: the price from 3, not the price of one',
        [$result['opening']['tier'], $result['opening']['tier_engine'][0] !== $result['opening']['tier_engine'][1]],
        [[ItemPriceFigure::PRICE, $result['opening']['tier_engine'][0], 3], true]);
    $check('[LQ2] the quantity is the shop\'s catalogue rule (its minimum), one for a product with none; the cell says it only above one',
        [$result['opening']['quantities'], $result['opening']['catalog_rule'], $result['opening']['cells']], [[3, 1], 3, [true, false]]);
    $check('[LQ3] ★ a variant is priced at its product\'s opening quantity, in the list and in the window\'s list',
        $result['opening']['variant_list'], [$result['opening']['variant_engine'], $result['opening']['variant_engine']]);

    echo "\nthe page's work bound\n";
    $check('[LA1] the work bound is 100 products a page', ItemListPrices::PAGE_PRODUCTS, 100);
    $check('[LA2] ★ a page of 101 products: the first 100 are priced as they are alone, the 101st is not worked out',
        [$result['bound']['count'], $result['bound']['order'], $result['bound']['first'], $result['bound']['absent'], $result['bound']['last']],
        [101, true, [ItemPriceFigure::PRICE, $result['bound']['first_alone']], ItemPriceFigure::NONE, ItemPriceFigure::DEFERRED]);
    $check('[LA2] a page within the bound prices every product', $result['bound']['small'], [$pOne => ItemPriceFigure::PRICE, $pVar => ItemPriceFigure::RANGE]);
    $check('[LA3] ★ the cell past the bound is a plain Price link into its price window; without the window, a note',
        [
            (bool) preg_match('~<a [^>]*>\s*' . preg_quote(Text::_('COM_ALFA_ITEMS_PRICE_OPEN'), '~') . '\s*</a>~', $result['bound']['link']),
            str_contains($result['bound']['link'], 'data-action-frame-link') && !str_contains($result['bound']['link'], 'fst-italic'),
            str_contains($result['bound']['text'], Text::_('COM_ALFA_ITEMS_PRICE_NOT_SHOWN')) && !str_contains($result['bound']['text'], '<a '),
        ],
        [true, true, true]);
}

echo "\nthe account search\n";

if (isset($searched['error'])) {
    $check('[LU2] the run\'s accounts and the search', $searched, []);
} else {
    $check('[LU2] ★ the search finds an account by its username, as value and text, and nothing for one letter',
        [$searched['found'], $searched['shape'], $searched['short']], [true, ['value', 'text'], []]);
    $check('[LU3] ★ the page bound: of 101 accounts that match, the search answers 100, by name', [$searched['page'], $searched['ordered']], [AccountSearch::PAGE, true]);
}

echo "\nthe sources\n";
$priceLayouts = ['component' => 'com_alfa', 'client' => 1];
$readFirst = static function (string $layoutId) use ($priceLayouts): array {
    $paths = array_map(static fn (string $path): string => rtrim($path, '/'), (new FileLayout($layoutId, null, $priceLayouts))->getDefaultIncludePaths());
    $override = array_search(JPATH_THEMES . '/' . Factory::getApplication()->getTemplate() . '/html/layouts/com_alfa', $paths, true);
    $own = array_search(JPATH_ADMINISTRATOR . '/components/com_alfa/layouts', $paths, true);

    return [$override !== false, $own !== false && ($override === false || $override < $own)];
};
$rendersOf = [
    'item/prices_variants.php' => SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/prices_variants.php'),
    'item/edit_combinations.php' => SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/edit_combinations.php'),
    'item/prices.php' => SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/prices.php'),
    'items/default.php' => SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/items/default.php'),
];
$withFolder = array_keys(array_filter($rendersOf, static fn (string $source): bool => (bool) preg_match(
    "~(?:FileLayout|LayoutHelper::render)\\('(?:prices\\.figure|combinations\\.quickprice)',[^;]*?/components/com_alfa/layouts'~s",
    $source,
)));
$check('[LT1] ★ every render of the figure and of the variant\'s price cell names com_alfa\'s administrator layouts, none the component\'s folder as its base path',
    [
        $withFolder,
        str_contains($rendersOf['item/prices_variants.php'], "\$layouts = ['component' => 'com_alfa', 'client' => 1];")
            && str_contains($rendersOf['item/prices_variants.php'], "new FileLayout('combinations.quickprice', null, \$layouts)")
            && str_contains($rendersOf['item/prices_variants.php'], "new FileLayout('prices.figure', null, \$layouts)"),
        str_contains($rendersOf['item/edit_combinations.php'], "FileLayout('combinations.quickprice', null, ['component' => 'com_alfa', 'client' => 1])"),
        (bool) preg_match("~LayoutHelper::render\\('prices\\.figure', \\[.*?\\], null, \\['component' => 'com_alfa', 'client' => 1\\]\\)~s", $rendersOf['item/prices.php']),
        (bool) preg_match("~LayoutHelper::render\\('prices\\.figure', \\[.*?\\], null, \\['component' => 'com_alfa', 'client' => 1\\]\\)~s", $rendersOf['items/default.php']),
    ],
    [[], true, true, true, true]);
$check('[LT1] ★ such a layout looks in the administrator template\'s html/layouts/com_alfa before the component\'s folder',
    [$readFirst('prices.figure'), $readFirst('combinations.quickprice')], [[true, true], [true, true]]);
$listTemplate = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/items/default.php');
$gridTemplate = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/edit_combinations.php');
$windowScript = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/item-window.js');
$windowPage = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/prices.php');
$check('[LP9] the list draws its Price cell with the figure layout and the window\'s address, and loads the frame and the window\'s script',
    [
        str_contains($listTemplate, "LayoutHelper::render('prices.figure'"),
        str_contains($listTemplate, "view=item&layout=prices&id="),
        str_contains($listTemplate, "->useScript('com_alfa.actions')"),
        str_contains($listTemplate, "->useScript('com_alfa.admin.item-window')"),
    ],
    [true, true, true, true]);
$windowTemplate = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/prices_variants.php');
$check('[LW3] the product form\'s grid and the window draw the price cell with the one layout and the one coefficient helper',
    [
        str_contains($gridTemplate, "'combinations.quickprice'"), str_contains($windowTemplate, "'combinations.quickprice'"),
        str_contains($gridTemplate, 'AlfapricesField::gridCoefficients('), str_contains($windowTemplate, 'AlfapricesField::gridCoefficients('),
    ],
    [true, true, true, true]);
$check('[LW7] the window sends the list the figure of the product saved as its price cell, and the list takes it only from the frame it opened',
    [
        str_contains($windowPage, '<template data-item-window-cell="price"'),
        str_contains($windowScript, "'alfa:item-cells'"),
        str_contains($windowScript, 'event.source !== frame.contentWindow'),
        str_contains($windowScript, "'[data-inline-cell=\"' + name + '\"][data-id=\"' + id + '\"]'"),
    ],
    [true, true, true, true]);
$usersSource = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/UsersController.php');
$pricesScript = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/prices.js');
$accountSearch = (string) strstr($usersSource, 'public function search(): void');
$check('[LU4] the endpoint asks the form\'s token and an account picker\'s permission and answers the search; the copy of a row gives its account to the copy',
    [
        str_contains($accountSearch, "\$this->requireToken('get');"),
        str_contains($accountSearch, 'AccountSearch::permitted(audience: $audience, user: $app->getIdentity())'),
        str_contains($accountSearch, 'AccountSearch::search('),
        str_contains($pricesScript, "twin.closest('joomla-field-fancy-select')"),
    ],
    [true, true, true, true]);
$listView = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/View/Items/HtmlView.php');
$check('[LA4] the list prices its page under the bound and says once, above the list, why the products past it show Price',
    [
        str_contains($listView, 'ItemListPrices::forPage('),
        str_contains($listView, '> ItemListPrices::PAGE_PRODUCTS'),
        str_contains($listTemplate, '<?php if ($this->pricesBounded) : ?>'),
        str_contains($listTemplate, "Text::sprintf('COM_ALFA_ITEMS_PRICE_PAGE_BOUND'"),
    ],
    [true, true, true, true]);

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no shop row was changed and no table of the shop\'s was reached: the products, their prices, the price index and the accounts were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nlist price: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

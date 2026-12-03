<?php

/**
 * PRODUCTS OF AN UNPUBLISHED CATEGORY: THE OPTIONS' HIDDEN (THE DEFAULT) AND SHOWN, ON A LIVE SITE.
 *
 * Options > General > Catalog > Products of an unpublished category (CatalogAccessPolicy::CATEGORY_RULE_OPTION).
 * Hidden: a product shows only when at least one of its categories opens to the visitor (published, under published
 * ones, his to see); a product in no category shows as before. Shown: a product shows by its own state. One rule, in
 * CatalogAccessPolicy::applyToItems(), read by every storefront reader: each arm below asks the real reader, once with
 * each choice.
 *
 *   [UC1]  ★ the product's own page (the site's product model, as the page reads it), to the guest: with Hidden the
 *          product only in an unpublished category and the one only under an unpublished category answer 404; the one
 *          also in a published category, the one in no category and the control open. With Shown every one opens.
 *   [UC2]  ★ whoever may edit products (the site's first Super User not blocked) opens both hidden ones with Hidden, as
 *          he opens a draft; who may see the categories is still asked: a product whose only category is kept for the
 *          guest group stays refused to him with Hidden (it is not refused to the guest), and opens with Shown.
 *   [UC3]  ★ the products list (the listing's model, no category, the run's manufacturer): with Hidden the control, the
 *          one also in a published category and the one in no category; with Shown all of them.
 *   [UC4]  ★ the search (the listing's model searching the run's word): the same, as the list.
 *   [UC5]  ★ a module (the catalogue module's products tab of the run's manufacturer): the same, as the list.
 *   [UC6]  ★ {aitem ID} of each and {acategory all show=products manufacturer=M}: the same, as the list.
 *   [UC7]  ★ the REST API's catalogue reads (v1/alfa/catalog/items/:id and the list, their models): a hidden product is
 *          refused with a 404 and left out of the list, with Hidden; with Shown it is read.
 *   [UC8]  ★ a cart line: with Hidden the line of the product only in an unpublished category stays in the cart,
 *          unavailable, with the sentence of a line of an unpublished product; with Shown it is available.
 *   [UC9]  ★ a product's link in a list goes through its main category when that one's page opens, else through the
 *          first of its categories whose page opens, else through none (category_id 0), with either choice.
 *   [UC10] ★ the product page's breadcrumb goes through the same category: the one of the address when it opens, else
 *          as the link; none for a product none of whose categories opens.
 *   [UC11] ★ the update's count: the published products now hidden because all their categories are unpublished or
 *          inside an unpublished one (CatalogAccessPolicy::hiddenByUnpublishedCategories()) grow by the run's two; the
 *          update's line says the count and where the setting is, one product or many.
 *   [UC12] a category published, unpublished or moved tells the search engines of every product filed under it or
 *          under a category below it (CatalogAccessPolicy::itemsAffectedBy()).
 *   [UC13] the Options: config.xml declares the setting in General > Catalog with Hidden and Shown, Hidden by default;
 *          no installation writes it (not in ComponentOptions::DEFAULTS); absent, it reads Hidden.
 *   [T1]   every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *          writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: categories of this run's own, P (published), X (as "Christmas 2025", unpublished), M (as "Mugs",
 * published), U (unpublished) with C inside it (published), G (published, kept for the guest group); a manufacturer of
 * the run's own; products of the run, published and not tracking stock, each of the manufacturer: the control in P,
 * one only in X, one in X (its main category) and in M, one only in C, one in no category, one only in G with its own
 * group list Public, and an unpublished one in P; each priced 10; a guest cart holding a line of the control, of the
 * one only in X and of the unpublished one. All written inside the fixture transaction and rolled back. Nothing
 * survives the run and no shop stock is read or moved. The choice is set in the request's Options only, never saved.
 * The visitor is a guest, with the guest group, but for [UC2]'s editor. The categories' cache is not used while the
 * run's categories are read (they are rolled back).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/unpublished-category-products-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchIntent;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Api\Model\CatalogitemModel;
use Alfa\Component\Alfa\Api\Model\CatalogitemsModel;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemModel as SiteItemModel;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\Service\Catalog\CategoryCards;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\View\Item\HtmlView as ItemHtmlView;
use Alfa\Module\AlfaCatalog\Site\Provider\Providers;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
// The visitor is a guest, with the guest group Joomla gives one.
$app->loadIdentity(new User(0));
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

echo "Products of an unpublished category\n", str_repeat('=', 70), "\n";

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

/** The request of an article's page, where the variables are drawn. */
$input = $app->getInput();
$input->set('option', 'com_content');
$input->set('view', 'article');
$input->set('id', 1);

$params = ComponentHelper::getParams('com_alfa');
$option = CatalogAccessPolicy::CATEGORY_RULE_OPTION;
$kept = ['cache_categories' => $params->get('cache_categories'), $option => $params->get($option)];

/** The choice, in the request's Options only; nothing remembered from the other one. */
$choose = static function (string $choice) use ($params, $option): void {
    $params->set($option, $choice);
    CategoryHelper::clearCache();
    CategoryCards::forget();
    ProductCards::forget();
};

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'UC' . $run);
$word = strtolower('UC' . $run);
$fx->begin();

try {
    // The categories' cache is never filled with this run's categories, which are rolled back.
    $params->set('cache_categories', 0);
    $params->remove($option);
    CategoryHelper::clearCache();

    // [UC13] first: absent, the setting reads Hidden.
    $absent = CatalogAccessPolicy::categoriesHideProducts();
    $hiddenBefore = CatalogAccessPolicy::hiddenByUnpublishedCategories(db: $db);

    $setColumn = static function (int $categoryId, string $column, int $value) use ($db): void {
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName($column) . ' = ' . $value
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $categoryId,
        )->execute();
    };
    $pairsInto = static function (string $table, array $columns, array $rows) use ($db): void {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', $db->quoteName($columns)) . ') VALUES '
            . implode(', ', array_map(static fn (array $row): string => '(' . implode(', ', array_map('intval', $row)) . ')', $rows)),
        )->execute();
    };

    $guestGroup = (int) ComponentHelper::getParams('com_users')->get('guest_usergroup', 1);
    $publicGroup = (int) $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__usergroups') . ' WHERE ' . $db->quoteName('parent_id') . ' = 0', 0, 1)->loadResult();

    $catP = $fx->category(state: 1);
    $catX = $fx->category(state: 0);
    $catM = $fx->category(state: 1);
    $catU = $fx->category(state: 0);
    $catC = $fx->category(state: 1);
    $catG = $fx->category(state: 1);
    $setColumn($catC, 'parent_id', $catU);
    $pairsInto('#__alfa_categories_usergroups', ['category_id', 'usergroup_id'], [[$catG, $guestGroup]]);

    $moment = Factory::getDate()->toSql();
    $maker = (object) ['state' => 1, 'modified' => $moment];
    $db->insertObject('#__alfa_manufacturers', $maker, 'id');
    $maker = (int) $maker->id;

    $product = static fn (int $categoryId, int $state = 1): int => $fx->item(columns: ['state' => $state, 'manage_stock' => 0, 'id_category_default' => $categoryId]);
    $control = $product($catP);
    $only = $product($catX);
    $both = $product($catX);
    $under = $product($catC);
    $none = $product(0);
    $guestOnly = $product($catG);
    $draft = $product($catP, 0);
    $pairsInto('#__alfa_items_categories', ['item_id', 'category_id'], [[$both, $catM]]);
    $fx->restrictToGroup(itemId: $guestOnly, groupId: $publicGroup);
    $pairsInto('#__alfa_items_manufacturers', ['item_id', 'manufacturer_id'], array_map(static fn (int $id): array => [$id, $maker], [$control, $only, $both, $under, $none, $guestOnly, $draft]));

    foreach ([$control, $only, $both, $under, $none, $guestOnly, $draft] as $priced) {
        $fx->price(itemId: $priced, combinationId: null, value: 10.0);
    }

    CategoryHelper::clearCache();

    $all = [$control, $only, $both, $under, $none, $guestOnly];
    $shownByHidden = [$control, $both, $none, $guestOnly];
    sort($all);
    sort($shownByHidden);
    $sorted = static function (array $ids): array {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    };
    $ofRun = static fn (array $ids): array => $sorted(array_intersect(array_map('intval', $ids), [$control, $only, $both, $under, $none, $guestOnly, $draft]));

    /** The product's own page, as its model reads it for a user: its id, or the code it is refused with. */
    $pageOf = static function (int $itemId, User $user): array {
        $model = Models::create(SiteItemModel::class, ['ignore_request' => true]);
        $model->setState('plugin.layouts', false);
        $model->setCurrentUser($user);

        try {
            $item = $model->getItem($itemId);

            return [\is_object($item) ? (int) $item->id : null, null];
        } catch (\Throwable $e) {
            return [null, (int) $e->getCode()];
        }
    };

    /** The listing's model over the run's manufacturer, with these states: product id => link. */
    $listed = static function (array $states = []) use ($maker): array {
        $model = Models::create(ItemsModel::class, ['ignore_request' => true]);

        foreach ($states + ['filter.manufacturer' => [$maker], 'list.limit' => 0, 'list.start' => 0, 'list.ordering' => 'a.id', 'list.direction' => 'ASC', 'list.fullordering' => 'a.id ASC'] as $key => $value) {
            $model->setState($key, $value);
        }

        $out = [];

        foreach ($model->getItems() ?: [] as $item) {
            $out[(int) $item->id] = (string) ($item->link ?? '');
        }

        ksort($out);

        return $out;
    };

    /** The products of a text, as the content plugins draw it. */
    $drawn = static function (string $text): array {
        ProductCards::forget();
        CategoryCards::forget();
        preg_match_all('/<article class="list-item" data-item-id="(\d+)"/', (string) HTMLHelper::_('content.prepare', $text, '', 'com_content.article'), $ids);

        return array_map('intval', $ids[1]);
    };

    /** The REST API's catalogue: one product's read (its id, or the code it is refused with), and the list's ids. */
    $restOne = static function (int $itemId) use ($app): array {
        $model = new CatalogitemModel(['ignore_request' => true]);
        $model->setCurrentUser($app->getIdentity());

        try {
            $item = $model->getItem($itemId);

            return [\is_object($item) ? (int) $item->id : null, null];
        } catch (\Throwable $e) {
            return [null, (int) $e->getCode()];
        }
    };
    $restList = static function () use ($maker): array {
        $model = new CatalogitemsModel(['ignore_request' => true]);

        foreach (['filter.manufacturer' => [$maker], 'list.limit' => 50, 'list.start' => 0, 'list.ordering' => 'a.id', 'list.direction' => 'ASC'] as $key => $value) {
            $model->setState($key, $value);
        }

        return array_map(static fn (object $item): int => (int) $item->id, $model->getItems() ?: []);
    };

    /** A guest cart holding a line of each product: by product, whether its line is unavailable and why. */
    $cartLines = static function (array $itemIds) use ($db): array {
        $cart = (object) [
            'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => (int) Currency::getDefault()->getId(), 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'), 'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $cart, 'id');

        foreach ($itemIds as $itemId) {
            $line = (object) ['id_cart' => (int) $cart->id, 'id_item' => $itemId, 'id_combination' => null, 'quantity' => 1];
            $db->insertObject('#__alfa_cart_items', $line, 'id');
        }

        $out = [];

        foreach (CartInternals::open((int) $cart->id, CartSubject::shopper(new User(0)))->hydrator->current()->lines() as $line) {
            $out[(int) $line->id_item] = [!empty($line->unavailable), (string) ($line->unavailable_reason ?? '')];
        }

        ksort($out);

        return $out;
    };

    $itemLink = static fn (int $itemId, int $categoryId): string => Route::_('index.php?option=com_alfa&view=item&id=' . $itemId . '&category_id=' . $categoryId);
    $trail = static function (int $itemId, int $asked, User $user): ?array {
        $model = Models::create(SiteItemModel::class, ['ignore_request' => true]);
        $model->setState('plugin.layouts', false);
        $model->setCurrentUser($user);

        try {
            $item = $model->getItem($itemId);
        } catch (\Throwable) {
            return null;
        }

        return array_map(static fn (array $category): int => (int) $category['id'], ItemHtmlView::breadcrumbCategories(item: $item, asked: $asked));
    };

    $guest = $app->getIdentity();
    $editorId = (int) $db->setQuery(
        'SELECT m.user_id FROM ' . $db->quoteName('#__user_usergroup_map', 'm')
        . ' INNER JOIN ' . $db->quoteName('#__users', 'u') . ' ON u.id = m.user_id AND u.block = 0'
        . ' WHERE m.group_id = ' . $fx->superUserGroupId() . ' ORDER BY m.user_id',
        0,
        1,
    )->loadResult();
    $editor = new User($editorId);
    $sellsOnline = ShopMode::sellsOnline();
    $unavailable = Text::_('COM_ALFA_CART_LINE_UNAVAILABLE');
    $catalogue = static fn (): array => Providers::of('products')->records(
        Providers::of('products')->query(['manufacturers' => [$maker], 'limit' => 20], 'grid'),
        new Registry(['tabs' => [], 'owncache' => 0]),
    );

    foreach ([CatalogAccessPolicy::CATEGORY_RULE_HIDDEN, CatalogAccessPolicy::CATEGORY_RULE_SHOWN] as $choice) {
        $choose($choice);
        $hidden = $choice === CatalogAccessPolicy::CATEGORY_RULE_HIDDEN;
        $label = $hidden ? 'Hidden' : 'Shown';
        $shown = $hidden ? $shownByHidden : $all;
        echo "With {$label}\n";

        // [UC1] The product's own page, to the guest.
        check(
            "[UC1] ★ {$label}: to the guest, the control, the one also in Mugs and the one in no category open; the one only in Christmas 2025 and the one only under an unpublished category " . ($hidden ? 'answer 404' : 'open too'),
            [$pageOf($control, $guest), $pageOf($both, $guest), $pageOf($none, $guest), $pageOf($only, $guest), $pageOf($under, $guest), $pageOf($guestOnly, $guest)],
            [[$control, null], [$both, null], [$none, null], $hidden ? [null, 404] : [$only, null], $hidden ? [null, 404] : [$under, null], [$guestOnly, null]],
        );

        // [UC2] Whoever may edit products.
        if ($editorId <= 0) {
            echo "  skip [UC2] the site has no Super User who is not blocked\n";
        } else {
            $app->loadIdentity($editor);

            try {
                $editorPages = [$pageOf($only, $editor), $pageOf($under, $editor), $pageOf($guestOnly, $editor)];
            } finally {
                $app->loadIdentity($guest);
            }

            check(
                "[UC2] ★ {$label}: whoever may edit products opens the one only in Christmas 2025 and the one only under an unpublished category",
                \array_slice($editorPages, 0, 2),
                [[$only, null], [$under, null]],
            );

            if ($guestGroup === $publicGroup) {
                echo "  skip [UC2] the guest group is the Public group: no category can be kept for guests alone\n";
            } else {
                check(
                    "[UC2] ★ {$label}: who may see the categories is still asked of him: the product whose only category is kept for the guest group is " . ($hidden ? 'refused with a 404' : 'opened'),
                    $editorPages[2],
                    $hidden ? [null, 404] : [$guestOnly, null],
                );
            }
        }

        // [UC3] The products list.
        $list = $listed();
        check("[UC3] ★ {$label}: the products list holds " . ($hidden ? 'the control, the one also in Mugs, the one in no category and the guests\' one' : 'every published one'), $ofRun(array_keys($list)), $shown);

        // [UC4] The search.
        $found = $ofRun(array_keys($listed(['filter.search' => $word, 'search.intent' => SearchIntent::SYSTEM->value])));

        if (!\in_array($control, $found, true)) {
            echo "  skip [UC4] {$label}: the search did not find the control by the run's word ({$word}); the shop's search index covers it later\n";
        } else {
            check("[UC4] ★ {$label}: the search finds the same products as the list", $found, $shown);
        }

        // [UC5] A module.
        check("[UC5] ★ {$label}: the catalogue module's products tab holds the same products as the list", $ofRun(array_map(static fn (object $item): int => (int) $item->id, $catalogue())), $shown);

        // [UC6] {aitem} and {acategory all show=products}.
        $cards = [];

        foreach ($all as $itemId) {
            $cards[$itemId] = $drawn('{aitem ' . $itemId . '}') === [$itemId];
        }

        check(
            "[UC6] ★ {$label}: {aitem ID} draws the card of each product the list holds, and nothing for the others",
            $cards,
            array_combine($all, array_map(static fn (int $itemId): bool => \in_array($itemId, $shown, true), $all)),
        );
        check(
            "[UC6] ★ {$label}: {acategory all show=products manufacturer=M} draws the same products as the list",
            $ofRun($drawn('{acategory all show=products count=8 manufacturer=' . $maker . '}')),
            $shown,
        );

        // [UC7] The REST API's catalogue.
        check(
            "[UC7] ★ {$label}: the REST API reads the control and " . ($hidden ? 'refuses the one only in Christmas 2025 with a 404' : 'the one only in Christmas 2025'),
            [$restOne($control), $restOne($only)],
            [[$control, null], $hidden ? [null, 404] : [$only, null]],
        );
        check("[UC7] ★ {$label}: the REST API's list holds the same products as the list", $ofRun($restList()), $shown);

        // [UC8] A cart line.
        if (!$sellsOnline) {
            echo "  skip [UC8] the shop sells from its catalogue only: no cart is priced\n";
        } else {
            $lines = $cartLines([$control, $only, $draft]);
            check(
                "[UC8] ★ {$label}: the line of the one only in Christmas 2025 " . ($hidden ? 'stays, unavailable, with the sentence of the unpublished product\'s line' : 'is available') . '; the control\'s is available',
                [$lines[$control] ?? null, $lines[$only] ?? null, $lines[$draft] ?? null],
                [[false, ''], $hidden ? [true, $unavailable] : [false, ''], [true, $unavailable]],
            );
        }

        // [UC9] Links.
        $want = [$control => $itemLink($control, $catP), $both => $itemLink($both, $catM), $none => $itemLink($none, 0), $guestOnly => $itemLink($guestOnly, $catG)];

        if (!$hidden) {
            $want += [$only => $itemLink($only, 0), $under => $itemLink($under, 0)];
        }

        ksort($want);
        check(
            "[UC9] ★ {$label}: a link goes through the main category when it opens (the control), else the first category that opens (the one in Christmas 2025 and Mugs: Mugs), else none" . ($hidden ? '' : ' (the one only in Christmas 2025, the one only under an unpublished category)'),
            array_intersect_key($list, $want),
            $want,
        );

        // [UC10] The breadcrumb.
        check(
            "[UC10] ★ {$label}: the breadcrumb of the one in Christmas 2025 and Mugs is Mugs, opened by itself or at an address through Christmas 2025; the control's is its category",
            [$trail($both, 0, $guest), $trail($both, $catX, $guest), $trail($control, 0, $guest), $trail($control, $catM, $guest)],
            [[$catM], [$catM], [$catP], [$catM]],
        );

        if (!$hidden) {
            check(
                '[UC10] ★ Shown: the one only in Christmas 2025 and the one only under an unpublished category have no category in their breadcrumb, opened at an address through it or not',
                [$trail($only, 0, $guest), $trail($only, $catX, $guest), $trail($under, $catC, $guest)],
                [[], [], []],
            );
        }
    }

    $choose(CatalogAccessPolicy::CATEGORY_RULE_HIDDEN);

    // [UC11] The update's count and line, in English whatever the site's language (Text::plural's _1 for one).
    $english = Language::getInstance('en-GB');
    $english->load('com_alfa.sys', JPATH_ADMINISTRATOR);
    $updateKey = 'COM_ALFA_INSTALL_UNPUBLISHED_CATEGORY_PRODUCTS';
    check(
        '[UC11] ★ the products now hidden because all their categories are unpublished, or inside an unpublished one, grow by the run\'s two',
        CatalogAccessPolicy::hiddenByUnpublishedCategories(db: $db) - $hiddenBefore,
        2,
    );
    check(
        '[UC11] ★ the update says the count and where the setting is, one product or many',
        [sprintf($english->_($updateKey), 23, '2.3.0'), sprintf($english->_($updateKey . '_1'), 1, '2.3.0')],
        [
            'Alfa Commerce 2.3.0: 23 products are now hidden because all their categories are unpublished, or inside an unpublished category. To show them, Options > General > Catalog > Products of an unpublished category > Shown.',
            'Alfa Commerce 2.3.0: 1 product is now hidden because all its categories are unpublished, or inside an unpublished category. To show it, Options > General > Catalog > Products of an unpublished category > Shown.',
        ],
    );

    // [UC12] The search engines' copy.
    $policy = new CatalogAccessPolicy();
    check(
        '[UC12] a category changed tells the engines of the products filed under it and under the categories below it',
        [$ofRun($policy->itemsAffectedBy(categoryIds: [$catX])), $ofRun($policy->itemsAffectedBy(categoryIds: [$catU]))],
        [$sorted([$only, $both]), [$under]],
    );

    // [UC13] The Options.
    $config = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/config.xml');
    $field = $config === false ? [] : $config->xpath('//fieldset[@name="general_catalog"]/field[@name="' . $option . '"]');
    $field = $field[0] ?? null;
    check(
        '[UC13] config.xml declares the setting in General > Catalog, Hidden or Shown, Hidden by default; no installation writes it; absent, it reads Hidden',
        [
            $field === null ? null : [(string) $field['default'], array_map(static fn ($o): string => (string) $o['value'], iterator_to_array($field->option, false))],
            \array_key_exists($option, (array) (new \ReflectionClassConstant(ComponentOptions::class, 'DEFAULTS'))->getValue()),
            $absent,
        ],
        [['hidden', ['hidden', 'shown']], false, true],
    );
} finally {
    $fx->rollback();

    foreach ($kept as $key => $value) {
        $value === null ? $params->remove($key) : $params->set($key, $value);
    }

    CategoryHelper::clearCache();
    CategoryCards::forget();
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

echo "\nproducts of an unpublished category: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

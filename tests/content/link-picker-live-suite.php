<?php

/**
 * THE LINK WINDOW'S TABS LIST THE SHOP'S RECORDS, AND EACH LINK THEY PUT OPENS ITS RECORD'S PAGE, ON A SHOP'S OWN DATA.
 *
 * The Product, Category and Manufacturer tabs of the editor's Link window open the modal layouts of the products,
 * categories and manufacturers lists; a click on a row puts the row's link (data-uri, EditorLinks) in the window's
 * address box, and Joomla's System - SEF plugin routes that link each time the text is shown. This suite renders the
 * three modals as a Super User sees them and routes their links as the storefront does.
 *
 *   [LL1] ★ each modal renders for a Super User: the page's published records, each row's name carrying
 *         data-content-select, its type, its number and its link; the link is the record's (EditorLinks), and a
 *         product's goes through the category the product page's canonical address names (CategoryAncestry::
 *         linkCategory() from its categories as the database holds them).
 *   [LL2] ★ each link, routed as System - SEF routes it on the storefront (Route::link() on the site), is a search
 *         engine friendly address when the site has them on, and the site's router reads it back as that record's
 *         page: the product (view=item, its number), the category's products (view=items, its category_id), the
 *         manufacturer (view=manufacturer, its number). Up to five records of each list.
 *   [LL3] ★ an alias changed: the run's own product's link, drawn again by its tab, is the same; routed again, its
 *         address carries the new alias, and the router still reads it as the same product; the alias put back, the
 *         address is the one before.
 *   [T1]  no row of the shop's changed, and the work reached no table this process holds no copy of
 *         (ProcessSeam::untouched()).
 *
 * Fixtures: a published category, manufacturer and product of the run's own, named in every name table, in this
 * process's own copies of those tables (harness ProcessSeam), so every list has a record to draw and route whatever
 * the shop holds; LL3 changes the alias of the run's own product alone. The work is sealed: a statement that would
 * write or lock a table of the shop's is refused before it runs. Nothing is sent.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/link-picker-live-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

// The site's root at the server's root, as the storefront's addresses are read: the router takes the root's path and
// the entry script (index.php, where addresses keep it) off an address before it reads the rest.
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = JPATH_BASE . '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Alfa\Component\Alfa\Administrator\Service\Catalog\EditorLinks;
use Alfa\Component\Alfa\Site\Service\Router as AlfaRouter;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

// Rendering a view needs a template, and a suite runs from the site docroot, where the administrator's template is out
// of reach: an installed one is pinned, which overrides none of the modal layouts.
$installed = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installed !== []) {
    (new ReflectionProperty(CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installed[0]), 'params' => new Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/** A section that stops is one failure; the next section still runs. */
$stopped = static function (string $name, Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL  [{$name}] stopped: " . $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
};

echo "The Link window's tabs list the shop's records, and each link opens its record's page\n", str_repeat('=', 70), "\n";

// A Super User, who holds every permission without a grant: the run's own (OwnShop), never a person of the shop.
$superId = OwnShop::superUser($db, 'link-picker-live');

$super = new User($superId);
$app->loadIdentity($super);

// The run's own records, one of each list, published, in this process's copies of their tables and name tables: the
// name tables are read before their copies are made. The work is sealed from here.
$names = [];

foreach (['alfa_categories', 'alfa_manufacturers', 'alfa_items'] as $base) {
    $names[$base] = ProcessSeam::languageTables($db, $base);
}

ProcessSeam::engage($db, 'alfa_categories', 'alfa_manufacturers', 'alfa_items', 'alfa_items_categories', ...array_keys(array_merge(...array_values($names))));
$now = gmdate('Y-m-d H:i:s');

/**
 * A record's name, and its alias where the table keeps one, in every name table of its kind.
 *
 * @return array<string, string> The alias written, by name table.
 */
$named = static function (string $base, string $key, int $id, string $label) use ($names, $run): array {
    $aliases = [];

    foreach ($names[$base] as $table => $columns) {
        $row = [$key => $id, 'name' => 'LP ' . $label . ' ' . $run];

        if (\in_array('alias', $columns, true)) {
            $row['alias'] = $aliases[$table] = 'lp-' . $label . '-' . $run;
        }

        ProcessSeam::link($table, $row);
    }

    return $aliases;
};
$ownCategory = ProcessSeam::insert('alfa_categories', ['parent_id' => 0, 'state' => 1, 'modified' => $now]);
$named('alfa_categories', 'id_category', $ownCategory, 'category');
$ownManufacturer = ProcessSeam::insert('alfa_manufacturers', ['state' => 1, 'modified' => $now]);
$named('alfa_manufacturers', 'id_manufacturer', $ownManufacturer, 'manufacturer');
$ownItem = ProcessSeam::insert('alfa_items', ['id_category_default' => $ownCategory, 'state' => 1, 'manage_stock' => 0, 'modified' => $now, 'created' => $now]);
$ownAliases = $named('alfa_items', 'id_item', $ownItem, 'product');
ProcessSeam::link('alfa_items_categories', ['item_id' => $ownItem, 'category_id' => $ownCategory]);
echo "fixture ids: alfa_categories={$ownCategory} alfa_manufacturers={$ownManufacturer} alfa_items={$ownItem} (in this process's copies)\n";
ProcessSeam::seal();

/**
 * One list's modal as its tab opens it: the view's modal layout, its first page of published records by number (those
 * a search names, when one is given), its own state (modal=1) left as it was.
 *
 * @return array{rows: list<array{type: string, id: int, uri: string}>, trs: int, empty: bool} The rows' names in the
 *         page's order, the number of rows the table draws, and whether the page says no record matched.
 */
$modalRows = static function (string $viewName, string $search = '') use ($app, $factory, $super): array {
    $input = $app->getInput();

    foreach (['option' => 'com_alfa', 'view' => strtolower($viewName), 'layout' => 'modal', 'tmpl' => 'component', 'modal' => 1] as $key => $value) {
        $input->set($key, $value);
    }

    $model = $factory->createModel($viewName, 'Administrator', ['ignore_request' => true]);
    $model->setState('filter.search', $search);
    $model->setState('filter.state', '1');
    $model->setState('list.limit', 20);
    $model->setState('list.start', 0);
    $model->setState('list.ordering', 'a.id');
    $model->setState('list.direction', 'ASC');

    $view = $factory->createView($viewName, 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
    $view->setModel($model, true);
    $view->setDocument($app->getDocument());
    $view->setLayout('modal');

    $level = ob_get_level();
    ob_start();

    try {
        $view->display();
        $html = (string) ob_get_contents();
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        foreach (['view', 'layout', 'tmpl', 'modal'] as $key) {
            $input->set($key, null);
        }
    }

    preg_match_all('/data-content-select data-content-type="([^"]+)"\s+data-id="(\d+)" data-title="[^"]*"\s+data-uri="([^"]*)"/', $html, $matches, PREG_SET_ORDER);

    return [
        'rows' => array_map(static fn (array $match): array => [
            'type' => $match[1],
            'id' => (int) $match[2],
            'uri' => html_entity_decode($match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        ], $matches),
        'trs' => substr_count($html, '<tr class="row'),
        'empty' => str_contains($html, 'alert alert-info'),
    ];
};

/** The category a product's link must go through: its page's canonical rule, from the database's rows. */
$canonicalCategory = static function (int $itemId) use ($db): int {
    $default = (int) $db->setQuery(
        'SELECT ' . $db->quoteName('id_category_default') . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $db->quoteName('id') . ' = ' . $itemId,
    )->loadResult();
    $categories = array_map('intval', $db->setQuery(
        'SELECT ' . $db->quoteName('category_id') . ' FROM ' . $db->quoteName('#__alfa_items_categories') . ' WHERE ' . $db->quoteName('item_id') . ' = ' . $itemId,
    )->loadColumn() ?: []);

    return CategoryAncestry::linkCategory(default: $default, categoryIds: $categories);
};

$tabs = [
    'Items' => ['type' => 'com_alfa.item', 'link' => static fn (int $id): string => EditorLinks::product(itemId: $id, categoryId: $canonicalCategory($id))],
    'Categories' => ['type' => 'com_alfa.category', 'link' => static fn (int $id): string => EditorLinks::category(categoryId: $id)],
    'Manufacturers' => ['type' => 'com_alfa.manufacturer', 'link' => static fn (int $id): string => EditorLinks::manufacturer(manufacturerId: $id)],
];
$rendered = [];

// [LL1] The three modals.
echo "\n[LL1] the three modals, as a Super User sees them\n";

foreach ($tabs as $viewName => $tab) {
    try {
        $page = $modalRows($viewName);
        $rendered[$viewName] = $page['rows'];
        $check("[LL1] ★ {$viewName}: every row's name carries data-content-select, its type, its number and its link", [\count($page['rows']) > 0, \count($page['rows']), array_values(array_unique(array_column($page['rows'], 'type')))], [true, $page['trs'], [$tab['type']]]);
        $check("[LL1] ★ {$viewName}: each link is the record's" . ($viewName === 'Items' ? ', through the category its page\'s canonical address names' : ''), array_map(
            static fn (array $row): string => $row['uri'],
            $page['rows'],
        ), array_map(static fn (array $row): string => ($tab['link'])($row['id']), $page['rows']));
    } catch (Throwable $e) {
        $stopped('LL1 ' . $viewName, $e);
    }
}

// [LL2] The links, routed and read back.
echo "\n[LL2] each link opens its record's page\n";

$siteApp = $container->get(SiteApplication::class);

if ($siteApp->getLanguage() === null) {
    $siteApp->loadLanguage($english);
}

$siteRouter = $container->get(SiteRouter::class);
$sef = (bool) $app->get('sef');

/**
 * Each build and each read is a request of its own, and a request starts with no active menu item. Joomla's raw route
 * parse, which runs after the search engine friendly one on every read, makes the home menu item active when an
 * address names another component (component/alfa/...), and its Nomenu rule reads a component/ address only while none
 * is active: in one process the second read found the first one's active item, left item/<alias> unread and answered
 * Page not found (Router.php:166), which no storefront request does. A build prefers an active item of the shop's own
 * as well. The router's menu is cleared before each.
 */
$routerMenu = (new ReflectionProperty(SiteRouter::class, 'menu'))->getValue($siteRouter);
$activeItem = new ReflectionProperty(AbstractMenu::class, 'active');
$newRequest = static function () use ($routerMenu, $activeItem): void {
    $activeItem->setValue($routerMenu, 0);
};

/** A link as System - SEF routes it on the storefront. */
$route = static function (string $uri) use ($newRequest): string {
    $newRequest();

    return Route::link(client: 'site', url: $uri, xhtml: false);
};

/**
 * What the site's router reads from an address: its query, with the query of the menu item it lands on, as the
 * storefront takes a page's request from both. The address is read as the storefront receives it, with its scheme and
 * host, as every request has them; the scheme is https, as on a site that serves its pages only over https (Force
 * HTTPS: Entire Site), where Joomla's router sends any other request to its https copy before reading it. A bare path
 * has no scheme, so on such a site the router answered it with a redirect to https:// with no host, which ends the
 * process. It reads as a new request ($newRequest).
 *
 * @return array<string, mixed>
 */
$read = static function (string $address) use ($siteRouter, $siteApp, $newRequest): array {
    $newRequest();
    $uri = new Uri($address);

    if ($uri->getHost() === null) {
        $uri->setScheme('https');
        $uri->setHost($_SERVER['HTTP_HOST']);
    }

    $vars = $siteRouter->parse($uri);
    $itemId = (int) ($vars['Itemid'] ?? 0);
    $menuItem = $itemId > 0 ? $siteApp->getMenu()->getItem($itemId) : null;

    return $vars + (array) ($menuItem->query ?? []);
};

/** The record an address's request names: its view and its number. */
$names = static function (array $vars): array {
    $view = (string) ($vars['view'] ?? '');

    return [
        (string) ($vars['option'] ?? ''),
        $view,
        (int) ($view === 'items' ? ($vars['category_id'] ?? 0) : ($vars['id'] ?? 0)),
    ];
};

/** The record an address names, read as the storefront reads it; an address the router does not read is named with its answer. */
$opens = static function (string $address) use ($read, $names): array {
    try {
        return $names($read($address));
    } catch (Throwable $e) {
        return [$address, $e::class . ': ' . $e->getMessage()];
    }
};

$views = ['Items' => 'item', 'Categories' => 'items', 'Manufacturers' => 'manufacturer'];

foreach ($views as $viewName => $siteView) {
    try {
        $rows = \array_slice($rendered[$viewName] ?? [], 0, 5);

        if ($rows === []) {
            echo "  skip  [LL2] {$viewName}: no row to route\n";

            continue;
        }

        $got = [];
        $want = [];

        foreach ($rows as $row) {
            $address = $route($row['uri']);
            $got[$row['id']] = [$sef ? !str_contains($address, 'option=com_alfa') : true, $opens($address)];
            $want[$row['id']] = [true, ['com_alfa', $siteView, $row['id']]];
        }

        $check("[LL2] ★ {$viewName}: each link routes to an address" . ($sef ? ' without the query' : '') . ' that the site\'s router reads as the record\'s page', $got, $want);
    } catch (Throwable $e) {
        $stopped('LL2 ' . $viewName, $e);
    }
}

// [LL3] An alias changed.
echo "\n[LL3] an alias changed\n";

/** Forget every alias this process read of a product, as a new request would. */
$forget = static function (int $itemId) use ($siteRouter): void {
    MultilingualHelper::forget(tableName: '#__alfa_items', id: $itemId);
    (new ReflectionProperty(AlfaRouter::class, 'itemAliasCache'))->setValue(null, []);
    (new ReflectionProperty(Router::class, 'cache'))->setValue($siteRouter, []);
};

try {
    $itemId = $ownItem;
    $forget($itemId);
    $uri = (string) (array_column($modalRows('Items', 'id:' . $itemId)['rows'], 'uri', 'id')[$itemId] ?? '');
    $check('[LL3] the run\'s own product is drawn by its tab, with its link', $uri, EditorLinks::product(itemId: $itemId, categoryId: $canonicalCategory($itemId)));
    $before = $route($uri);
    $suffix = '-lp' . $run;

    foreach ($ownAliases as $table => $alias) {
        ProcessSeam::update($table, ['alias' => $alias . $suffix], ['id_item' => $itemId]);
    }

    $forget($itemId);
    $after = $route($uri);
    $again = array_column($modalRows('Items', 'id:' . $itemId)['rows'], 'uri', 'id');
    $check('[LL3] ★ the product\'s link is the same, drawn again by its tab', $again[$itemId] ?? null, $uri);
    $check('[LL3] ★ routed again, its address carries the new alias' . ($sef ? '' : ' (skipped: the site has search engine friendly addresses off)'), $sef ? [$after !== $before, str_contains($after, $suffix)] : [true, true], [true, true]);
    $check('[LL3] ★ and the site\'s router still reads it as the same product', $opens($after), ['com_alfa', 'item', $itemId]);

    foreach ($ownAliases as $table => $alias) {
        ProcessSeam::update($table, ['alias' => $alias], ['id_item' => $itemId]);
    }

    $forget($itemId);
    $check('[LL3] the alias put back, the address is the one before', $route($uri), $before);
} catch (Throwable $e) {
    $stopped('LL3', $e);
}

// The work is done: the seal ends before the removal of the run's own Super User.
ProcessSeam::unseal();
$check('[T1] no shop row was changed and no table of the shop\'s was reached: the run\'s records were this process\'s copies alone', ProcessSeam::untouched(), []);

$app->loadIdentity(new User(0));

echo "\nlink picker live: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

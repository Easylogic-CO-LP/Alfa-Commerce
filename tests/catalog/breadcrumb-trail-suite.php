<?php

/**
 * THE STOREFRONT'S BREADCRUMB TRAIL UNDER A MENU ITEM, ON A LIVE SITE.
 *
 * Joomla starts a page's breadcrumb trail with the page's menu item and that one's parents (SitePathway), and the
 * page's view adds the rest. Alfa's views told what the trail held already by NAME: a category of the path was left
 * out when a part of the trail had its name, and added otherwise. Under a menu item of a category below the first
 * level the trail then read "Home, Migration, Plugins" (the parent after the menu item, the category dropped), a menu
 * item titled otherwise got its own category again after it, a product named like a part of the trail lost its part,
 * the list of manufacturers under a menu item "Brands" read "Brands, Manufacturer" and a blank page "Offers, Blank
 * Page". A menu item is now told by what it shows (HtmlView::menuShows(), HtmlView::addToTrail()): a page on its own
 * menu item adds nothing, and a category's or a product's page adds the categories below the menu item's own.
 *
 *   [BT1] ★ a category's page (Plugins, Migration): nothing on its own menu item, whatever the menu item is titled and
 *         wherever it stands in the menu; the categories below it under a menu item of a category above; the whole
 *         path under the shop's menu item, a menu item of a category outside the path, another kind of page, the
 *         home page and no menu item.
 *   [BT2] ★ a category two levels below its menu item's category adds both; one level below, one.
 *   [BT3] ★ a product's page: nothing on the product's own menu item; elsewhere the categories below the menu item's
 *         own, then the product, and a product named like a part of the trail keeps its part.
 *   [BT4] ★ the list of manufacturers and a manufacturer's page: nothing on their own menu item; a manufacturer under
 *         the list's menu item adds itself alone; elsewhere the list, then the manufacturer.
 *   [BT5] ★ a blank page adds nothing on its own menu item.
 *   [BT6] ★ the data Alfa gives search engines (BreadcrumbData) says the same trail after the home page, each address
 *         whole, the page itself last.
 *   [BT7] the rule itself (HtmlView::menuShows()): a menu item of another component, of another view or of another
 *         record is not the page's own.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean.
 *
 * Fixtures: categories of the run's own (Plugins, with Migration inside it and WooCommerce inside that one, and
 * Themes), a manufacturer, and two products in Migration, one of them named as the category Plugins; all written in
 * this process's copies, the work sealed (InventoryFixtures, ProcessSeam::seal()). THE MENU is the run's own too, held
 * in memory in place of the site's (TrailMenu): no row of the shop's menu is read or written, and each arm starts its
 * trail as Joomla starts a request's (SitePathway) from the menu item it names. Nothing survives the run and no shop
 * stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/breadcrumb-trail-suite.php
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
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Service\Head\BreadcrumbData;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\View\HtmlView as SiteHtmlView;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Menu\AbstractMenu;
use Joomla\CMS\Menu\MenuItem;
use Joomla\CMS\Pathway\SitePathway;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

/**
 * The site's menu for the run: the run's own menu items, held in memory. Nothing is read from the shop's menu.
 */
final class TrailMenu extends AbstractMenu
{
    public function load(): bool
    {
        return true;
    }

    /**
     * The run's menu items, the home page's among them.
     *
     * @param list<MenuItem> $own
     */
    public function fill(array $own): void
    {
        $this->getMenu();
        $this->items = [];
        $this->default = [];

        foreach ($own as $item) {
            $this->items[(int) $item->id] = $item;

            if ($item->home) {
                $this->default[trim((string) $item->language)] = (int) $item->id;
            }
        }
    }

    /** The request has this menu item, or none (0), as its own. */
    public function stand(int $id): void
    {
        $this->active = $id;
    }
}

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

SiteTemplate::pin($app);
$app->loadDocument();
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

// The menu is the run's own from here on, before anything routes: the site's router takes the application's menu
// when it is first asked for.
$menu = new TrailMenu([]);
(new ReflectionProperty(CMSApplication::class, 'menus'))->setValue($app, ['site' => $menu]);
AbstractMenu::$instances['site'] = $menu;

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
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
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR;
    echo "  FAIL {$what}\n    got  ", json_encode($got, $flags), "\n    want ", json_encode($want, $flags), "\n";
};

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

echo "The storefront's breadcrumb trail under a menu item\n", str_repeat('=', 70), "\n";

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'BT' . $run);
$endRefused = '';
$options = ComponentHelper::getParams('com_alfa');
$kept = $options->toArray();
$picture = 'media/com_alfa/images/placeholders/no-image.webp';

// The shop's own taxes and discounts in this process's copies, switched off; the media and the manufacturer's links
// too. Then the fixtures' copies and the seal.
HeldRules::engage($db, 'tax');
HeldRules::engage($db, 'discount');
HeldRules::quiet('tax');
HeldRules::quiet('discount');
OwnRows::hold($db, 'alfa_media', 'alfa_items_manufacturers');
$brandName = 'BT Keramos ' . $run;
$brand = OwnCatalogue::manufacturer($db, $brandName);
$fx->begin();

try {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $tags = MultilingualHelper::getLanguageTags();
    $app->loadIdentity(new User());

    foreach (['structured_data' => 1, 'share_tags' => 1, 'catalogue_only' => 0, 'zero_price_display' => 'show', 'unpriced_display' => 'text',
        'final_price_show' => 1, 'base_price_with_tax_show' => 0, 'unit_display_precision' => 'auto'] as $name => $value) {
        $options->set($name, $value);
    }

    /** A record of the run's named the same in every content language. */
    $name = static function (string $table, string $key, int $id, string $name, array $more = []) use ($db, $tags): void {
        foreach ($tags as $tag) {
            $set = [$db->quoteName('name') . ' = ' . $db->quote($name)];

            foreach ($more as $column => $value) {
                $set[] = $db->quoteName($column) . ' = ' . $db->quote($value);
            }

            $db->setQuery('UPDATE ' . $db->quoteName('#__' . $table . '_' . $tag) . ' SET ' . implode(', ', $set) . ' WHERE ' . $db->quoteName($key) . ' = ' . $id)->execute();
        }
    };

    /** A published category of the run's, named, inside another or at the top. */
    $category = static function (string $named, int $parent = 0) use ($fx, $db, $name): int {
        $id = $fx->category(state: 1);
        $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName('parent_id') . ' = ' . $parent . ' WHERE ' . $db->quoteName('id') . ' = ' . $id)->execute();
        $name('alfa_categories', 'id_category', $id, $named);

        return $id;
    };

    $plugins = 'BT Plugins ' . $run;
    $migration = 'BT Migration ' . $run;
    $woo = 'BT WooCommerce ' . $run;
    $themes = 'BT Themes ' . $run;
    $top = $category($plugins);
    $middle = $category($migration, $top);
    $deep = $category($woo, $middle);
    $other = $category($themes);
    CategoryHelper::clearCache();

    /** A published product of the run's in Migration, named, with a price and the picture Alfa ships. */
    $product = static function (string $named) use ($fx, $db, $name, $middle, $brand, $picture): int {
        $itemId = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $middle]);
        $fx->price(itemId: $itemId, combinationId: null, value: 10.0);
        $name('alfa_items', 'id_item', $itemId, $named, ['short_desc' => '<p>Soft wool.</p>', 'meta_title' => '', 'meta_desc' => '']);
        OwnRows::link($db, 'alfa_items_manufacturers', ['item_id' => $itemId, 'manufacturer_id' => $brand]);
        OwnRows::insert($db, 'alfa_media', ['item_id' => $itemId, 'origin' => 'item', 'type' => 'image', 'path' => $picture, 'thumbnail' => $picture, 'ordering' => 1]);

        return $itemId;
    };

    $mugName = 'BT mug ' . $run;
    $mug = $product($mugName);
    // A product named as the category at the top of its path.
    $twin = $product($plugins);

    // THE MENU, the run's own. Its titles are the merchant's words: some a category's name, some another word.
    $component = (int) ComponentHelper::getComponent('com_alfa')->id;
    $menuItem = static function (int $id, string $title, string $link, array $above = [], bool $home = false) use ($component): MenuItem {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
        $alias = 'bt-' . $id;
        $isAlfa = ($query['option'] ?? '') === 'com_alfa';

        return new MenuItem([
            'id' => $id, 'menutype' => 'btmenu', 'title' => $title, 'alias' => $alias, 'note' => '',
            'route' => implode('/', array_map(static fn (int $one): string => 'bt-' . $one, [...$above, $id])), 'link' => $link, 'type' => 'component',
            'level' => \count($above) + 1, 'language' => '*', 'browserNav' => 0, 'access' => 1, 'params' => '{}', 'home' => $home ? 1 : 0, 'img' => '',
            'template_style_id' => 0, 'component_id' => $isAlfa ? $component : 0, 'parent_id' => $above === [] ? 1 : (int) end($above),
            'component' => (string) ($query['option'] ?? ''), 'tree' => [...$above, $id], 'query' => $query,
        ]);
    };
    $items = 'index.php?option=com_alfa&view=items';
    $titles = [
        'home' => 'BT Home ' . $run, 'shop' => 'BT Shop ' . $run, 'tools' => 'BT Migration tools ' . $run, 'all' => 'BT All plugins ' . $run,
        'ours' => 'BT Our mug ' . $run, 'brands' => 'BT Brands ' . $run, 'maker' => 'BT Our maker ' . $run, 'offers' => 'BT Offers ' . $run,
        'shelf' => 'BT Other shelf ' . $run, 'about' => 'BT About ' . $run,
    ];
    $at = [
        'home' => 9001, 'shop' => 9002, 'tools' => 9003, 'top' => 9004, 'all' => 9005, 'nested' => 9006, 'ours' => 9007, 'brands' => 9008, 'maker' => 9009,
        'offers' => 9010, 'shelf' => 9011, 'about' => 9012,
    ];
    $menu->fill([
        $menuItem($at['home'], $titles['home'], 'index.php?option=com_content&view=featured', home: true),
        // Every product.
        $menuItem($at['shop'], $titles['shop'], $items),
        // Migration, a category of the second level, at the top of the menu under another word.
        $menuItem($at['tools'], $titles['tools'], $items . '&category_id=' . $middle),
        // Plugins, titled as the category.
        $menuItem($at['top'], $plugins, $items . '&category_id=' . $top),
        // Plugins under another word, inside the shop's menu item, and Migration inside it, titled as the category.
        $menuItem($at['all'], $titles['all'], $items . '&category_id=' . $top, [$at['shop']]),
        $menuItem($at['nested'], $migration, $items . '&category_id=' . $middle, [$at['shop'], $at['all']]),
        $menuItem($at['ours'], $titles['ours'], 'index.php?option=com_alfa&view=item&id=' . $mug),
        $menuItem($at['brands'], $titles['brands'], 'index.php?option=com_alfa&view=manufacturers'),
        $menuItem($at['maker'], $titles['maker'], 'index.php?option=com_alfa&view=manufacturer&id=' . $brand),
        $menuItem($at['offers'], $titles['offers'], 'index.php?option=com_alfa&view=blank'),
        // A category outside the path, and a page that is no shop page.
        $menuItem($at['shelf'], $titles['shelf'], $items . '&category_id=' . $other),
        $menuItem($at['about'], $titles['about'], 'index.php?option=com_content&view=article&id=1'),
    ]);
    $check('[BT0] fixture: the application and the site\'s router read the run\'s menu, twelve menu items and its home page', [
        $app->getMenu() === $menu, (new ReflectionProperty(SiteRouter::class, 'menu'))->getValue($container->get(SiteRouter::class)) === $menu,
        \count($menu->getMenu()), (int) ($menu->getDefault()->id ?? 0),
    ], [true, true, 12, $at['home']]);

    /** The price settings of the visitor are resolved once a request: each draw is one. */
    $forget = static function (): void {
        (new ReflectionProperty(PriceSettings::class, 'userCache'))->setValue(null, []);
        (new ReflectionProperty(PriceSettings::class, 'globalCache'))->setValue(null, null);
        PriceDataLoader::forgetLoaded();
        ItemFieldsHelper::clearCache();
    };

    /**
     * The trail of a page as a visitor's request under a menu item draws it: Joomla's own start of it for that menu
     * item, then the page's view. Returns the trail's names, and the trail as Alfa gives it to search engines.
     *
     * @param string               $under The menu item the request has as its own, '' for none.
     * @param array<string, mixed> $query The request, by name.
     *
     * @return array{0: list<string>, 1: array<string, mixed>|null}
     */
    $trail = static function (string $under, string $view, array $query = []) use ($app, $factory, $forget, $menu, $at): array {
        $forget();
        $input = $app->getInput();
        $input->set('option', 'com_alfa');
        $input->set('view', strtolower($view));

        foreach ($query + ['id' => 0, 'category_id' => 0, 'tmpl' => '', 'sel' => []] as $name => $value) {
            $input->set($name, $value);
        }

        $menu->stand($under === '' ? 0 : $at[$under]);
        $app->getPathway()->setPathway((new SitePathway($app))->getPathway());
        $page = $factory->createView($view, 'Site', 'Html', ['base_path' => JPATH_SITE . '/components/com_alfa']);

        if ($view !== 'Blank') {
            $model = $factory->createModel($view, 'Site', ['ignore_request' => $view === 'Item']);
            $view === 'Item' && $model->setState('item.id', (int) $query['id']);
            $page->setModel($model, true);
        }

        $page->setDocument($app->getDocument());
        ob_start();

        try {
            $page->display();
        } finally {
            ob_end_clean();
        }

        return [array_values($app->getPathway()->getPathwayNames()), BreadcrumbData::of($app)];
    };
    $names = static fn (string $under, string $view, array $query = []): array => $trail($under, $view, $query)[0];

    // [BT1] A category's page.
    $page = ['category_id' => $middle];
    $check('[BT1] ★ (changelog: the breadcrumb trail under a menu item) Migration on its own menu item adds nothing: at the top of the menu under another word, and inside two others under its own name', [
        $names('tools', 'Items', $page), $names('nested', 'Items', $page),
    ], [[$titles['tools']], [$titles['shop'], $titles['all'], $migration]]);
    $check('[BT1] ★ under a menu item of Plugins it adds Migration alone, the menu item titled as the category or otherwise', [
        $names('top', 'Items', $page), $names('all', 'Items', $page),
    ], [[$plugins, $migration], [$titles['shop'], $titles['all'], $migration]]);
    $check('[BT1] ★ under the shop\'s menu item, a category\'s outside the path, another kind of page, the home page and none it adds the whole path', [
        $names('shop', 'Items', $page), $names('shelf', 'Items', $page), $names('about', 'Items', $page), $names('home', 'Items', $page), $names('', 'Items', $page),
    ], [
        [$titles['shop'], $plugins, $migration], [$titles['shelf'], $plugins, $migration], [$titles['about'], $plugins, $migration], [$plugins, $migration], [$plugins, $migration],
    ]);
    $check('[BT1] the list of every product adds nothing, and Plugins on its own menu item neither', [
        $names('shop', 'Items'), $names('top', 'Items', ['category_id' => $top]), $names('all', 'Items', ['category_id' => $top]),
    ], [[$titles['shop']], [$plugins], [$titles['shop'], $titles['all']]]);

    // [BT2] A category deeper below its menu item.
    $page = ['category_id' => $deep];
    $check('[BT2] ★ WooCommerce, inside Migration inside Plugins: one category below Migration\'s menu item, two below Plugins\'s, three below the shop\'s', [
        $names('tools', 'Items', $page), $names('all', 'Items', $page), $names('shop', 'Items', $page),
    ], [[$titles['tools'], $woo], [$titles['shop'], $titles['all'], $migration, $woo], [$titles['shop'], $plugins, $migration, $woo]]);

    // [BT3] A product's page.
    $page = ['id' => $mug, 'category_id' => $middle];
    $check('[BT3] ★ (changelog: the breadcrumb trail under a menu item) a product of Migration: nothing on its own menu item; under Migration\'s the product alone; under Plugins\'s Migration and the product; under the shop\'s the whole path', [
        $names('ours', 'Item', $page), $names('tools', 'Item', $page), $names('top', 'Item', $page), $names('shop', 'Item', $page), $names('', 'Item', $page),
    ], [
        [$titles['ours']], [$titles['tools'], $mugName], [$plugins, $migration, $mugName], [$titles['shop'], $plugins, $migration, $mugName], [$plugins, $migration, $mugName],
    ]);
    $page = ['id' => $twin, 'category_id' => $middle];
    $check('[BT3] ★ a product named as a category of its path keeps its part, and another product\'s menu item is not its own', [
        $names('shop', 'Item', $page), $names('top', 'Item', $page), $names('ours', 'Item', $page),
    ], [[$titles['shop'], $plugins, $migration, $plugins], [$plugins, $migration, $plugins], [$titles['ours'], $plugins, $migration, $plugins]]);

    // [BT4] The manufacturers.
    $list = Text::_('COM_ALFA_TITLE_MANUFACTURERS');
    $check('[BT4] ★ the list of manufacturers adds nothing on its own menu item, and its name elsewhere', [
        $names('brands', 'Manufacturers'), $names('shop', 'Manufacturers'), $list,
    ], [[$titles['brands']], [$titles['shop'], 'Manufacturers'], 'Manufacturers']);
    $page = ['id' => $brand];
    $check('[BT4] ★ a manufacturer\'s page: nothing on its own menu item, itself alone under the list\'s, the list and itself elsewhere', [
        $names('maker', 'Manufacturer', $page), $names('brands', 'Manufacturer', $page), $names('shop', 'Manufacturer', $page),
    ], [[$titles['maker']], [$titles['brands'], $brandName], [$titles['shop'], $list, $brandName]]);

    // [BT5] A blank page.
    $check('[BT5] ★ a blank page adds nothing on its own menu item, and its name under another', [
        $names('offers', 'Blank'), $names('shop', 'Blank'),
    ], [[$titles['offers']], [$titles['shop'], Text::_('COM_ALFA_TITLE_BLANK')]]);

    // [BT6] The same trail for search engines.
    $said = static fn (?array $data): array => array_map(
        static fn (array $part): array => [(string) ($part['name'] ?? ''), isset($part['item']) ? (preg_match('#^https?://[^/]+/#', (string) $part['item']) === 1 ? 'whole' : (string) $part['item']) : 'none'],
        (array) ($data['itemListElement'] ?? []),
    );
    $check('[BT6] ★ a category\'s page under its own menu item says the home page and the menu item; a product\'s under Plugins\'s says Plugins, Migration and the product, the page itself last without an address', [
        $said($trail('tools', 'Items', ['category_id' => $middle])[1]),
        $said($trail('top', 'Item', ['id' => $mug, 'category_id' => $middle])[1]),
    ], [
        [[$titles['home'], 'whole'], [$titles['tools'], 'whole']],
        [[$titles['home'], 'whole'], [$plugins, 'whole'], [$migration, 'whole'], [$mugName, 'none']],
    ]);

    // [BT7] The rule itself.
    $shows = Closure::bind(static fn (?MenuItem $menu, string $view, int $id = 0): bool => self::menuShows(menu: $menu, view: $view, id: $id), null, SiteHtmlView::class);
    $one = static fn (string $link): MenuItem => $menuItem(9100, 'BT one', $link);
    $check('[BT7] a menu item is the page\'s own by its component, its view and its record, and no menu item is none', [
        $shows($one('index.php?option=com_alfa&view=item&id=7'), 'item', 7), $shows($one('index.php?option=com_alfa&view=item&id=7'), 'item', 8),
        $shows($one('index.php?option=com_alfa&view=items&category_id=7'), 'item', 7), $shows($one('index.php?option=com_content&view=item&id=7'), 'item', 7),
        $shows($one('index.php?option=com_alfa&view=manufacturers'), 'manufacturers'), $shows(null, 'items'),
    ], [true, false, false, false, true, false]);
} catch (\Throwable $e) {
    $check('the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $options->loadObject((object) $kept);
    $app->loadIdentity(new User());

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nbreadcrumb trail: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

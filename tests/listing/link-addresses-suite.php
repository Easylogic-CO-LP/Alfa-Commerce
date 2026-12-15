<?php

/**
 * AN ADDRESS ON A STOREFRONT PAGE IS WRITTEN ONCE: PLAIN IN THE RECORD, ESCAPED WHERE IT IS PRINTED.
 *
 * On a shop with Joomla's pretty addresses off a product's link is index.php?option=com_alfa&view=item&id=7. The
 * models gave it with its ampersands already as HTML codes, and the card, the modules and the Notify me button escaped
 * it again when they printed it: href="...option=com_alfa&amp;amp;view=item...". Joomla repairs such an address when it
 * is opened, so the page still came, at an address that is not the product's own. The manufacturers' and the
 * categories' templates printed theirs as it came. A model now gives the address itself, as a script or a JSON answer
 * reads it, and each template escapes it.
 *
 *   [LA1] ★ with pretty addresses off, the links the models give, of a product, its buy form, a category and a
 *         manufacturer, are the addresses themselves.
 *   [LA2] ★ the product's card as the listing draws it, with its Notify me button, and the Catalog module's products,
 *         categories and manufacturers in its three presentations, and Easy Articles' cards and View all links, to
 *         the featured articles and to a category: every address printed has each ampersand escaped once, and read back
 *         the product's is the address the model gave.
 *   [LA4] ★ the list answered as JSON: the links of its pages are the addresses themselves.
 *   [LA3] ★ the code: every address a site model or a module keeps is made plain, and every template prints a
 *         record's address escaped. The modules read are the ones the package ships, by its manifest (alfa.xml), each
 *         named in the output: a module an earlier release left on the site is not the package's.
 *   [T1]  no row of the shop's changed.
 *
 * Fixtures: a manufacturer, a category and a published product of both, in this process's copies of their tables
 * (harness HeldCatalogue), the reads sealed. Pretty addresses are off in this process's configuration alone.
 * A module's arms need it installed. The article of Easy Articles' cards is an object of the suite's own; its category
 * is the first the shop shows its visitors, read only.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/link-addresses-suite.php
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
use Alfa\Component\Alfa\Administrator\Helper\Views;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\View\Items\HtmlView as ItemsView;
use Alfa\Component\Alfa\Site\View\Items\JsonView as ItemsJsonView;
use Alfa\Module\AlfaCatalog\Site\Helper\AlfaCatalogHelper;
use Easy\Module\EasyArticles\Site\Helper\EasyArticlesHelper;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Categories\Categories;
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$harness = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/';
require_once $harness . 'HeldCatalogue.php';
require_once $harness . 'SiteTemplate.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
// Read when the site's router is made, at the first address: pretty addresses off.
$app->set('sef', 0);
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->getLanguage()->load('mod_alfa_catalog', JPATH_SITE);
$app->getLanguage()->load('mod_easy_articles', JPATH_SITE);
$app->getLanguage()->load('com_alfa', JPATH_SITE);

$db = $container->get(DatabaseInterface::class);
$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "An address on a storefront page is written once\n", str_repeat('=', 70), "\n";

$run = bin2hex(random_bytes(3));
$names = [];

foreach (['alfa_items', 'alfa_manufacturers', 'alfa_categories'] as $table) {
    $names[$table] = ProcessSeam::languageTables($db, $table);
}

HeldCatalogue::engage($db);
ProcessSeam::seal();
SiteTemplate::pin($app);
$now = gmdate('Y-m-d H:i:s');
/** A record's name and address in every language. */
$named = static function (string $table, string $key, int $id, string $word) use ($names, $run): void {
    foreach ($names[$table] as $language => $columns) {
        ProcessSeam::link($language, [$key => $id, 'name' => 'LA ' . $word . ' ' . $run] + (\in_array('alias', $columns, true) ? ['alias' => 'la-' . $word . '-' . $run] : []));
    }
};
/** The addresses a piece of a page prints, as written in their attributes. */
$printed = static function (string $html): array {
    preg_match_all('/\s(?:href|action|data-action|data-product-url)="([^"]*[?][^"]*)"/', $html, $found);

    return array_values(array_unique($found[1]));
};
/** Of those, the ones not escaped once: an ampersand left as it is, or escaped twice. */
$wrong = static fn (array $addresses): array => array_values(array_filter($addresses, static fn (string $address): bool => preg_match('/&(?!amp;)|&amp;amp;/', $address) === 1));
$given = [];
$drawn = [];
$viewAll = [];

try {
    $maker = ProcessSeam::insert('alfa_manufacturers', ['state' => 1, 'modified' => $now]);
    $named('alfa_manufacturers', 'id_manufacturer', $maker, 'maker');
    $shelf = ProcessSeam::insert('alfa_categories', ['parent_id' => 0, 'state' => 1, 'modified' => $now]);
    $named('alfa_categories', 'id_category', $shelf, 'shelf');
    $sold = ProcessSeam::insert('alfa_items', ['id_category_default' => $shelf, 'state' => 1, 'manage_stock' => 0, 'modified' => $now, 'created' => $now]);
    $named('alfa_items', 'id_item', $sold, 'product');
    ProcessSeam::link('alfa_items_manufacturers', ['item_id' => $sold, 'manufacturer_id' => $maker]);
    ProcessSeam::link('alfa_items_categories', ['item_id' => $sold, 'category_id' => $shelf]);

    $listing = Models::create(ItemsModel::class, ['ignore_request' => true]);

    foreach (['filter.manufacturer' => [$maker], 'list.limit' => 0, 'list.start' => 0, 'list.ordering' => 'a.id', 'list.direction' => 'ASC', 'list.fullordering' => 'a.id ASC'] as $key => $value) {
        $listing->setState($key, $value);
    }

    $items = $listing->getItems() ?: [];
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $record = static function (string $model, int $id) use ($factory): object {
        $found = array_values(array_filter($factory->createModel($model, 'Site', ['ignore_request' => true])->getItems() ?: [], static fn (object $one): bool => (int) $one->id === $id));

        return $found[0] ?? throw new RuntimeException("{$model}: the run's own record is not there");
    };
    $category = $record('Categories', $shelf);
    $manufacturer = $record('Manufacturers', $maker);
    $given = [
        'the product' => (string) ($items[0]->link ?? ''), 'its buy form' => (string) ($items[0]->addToCartUrl ?? ''), 'the category' => (string) $category->link,
        'the manufacturer\'s products' => (string) $manufacturer->link, 'the manufacturer' => (string) $manufacturer->details_link,
    ];

    $view = Views::create(ItemsView::class, ['base_path' => JPATH_SITE . '/components/com_alfa']);
    $view->setDocument($app->getDocument());
    $drawn['the listing\'s card'] = implode('', $view->cardsFor(items: $items));
    $outOfStock = clone $items[0];
    $outOfStock->cartState = (object) ['mayNotify' => false, 'showNotify' => true, 'notifyCombination' => 0, 'notifySelection' => []];
    $drawn['the Notify me button'] = LayoutHelper::render('cart.notify', $outOfStock, null, ['component' => 'com_alfa', 'client' => 0]);

    if (is_file(JPATH_SITE . '/modules/mod_alfa_catalog/mod_alfa_catalog.xml')) {
        foreach (['products' => ['kind' => 'products', 'limit' => 4, 'manufacturers' => [$maker], 'show_link' => 1], 'categories' => ['kind' => 'categories', 'cat_limit' => 4], 'manufacturers' => ['kind' => 'manufacturers', 'man_limit' => 4, 'show_link' => 1]] as $kind => $row) {
            foreach (['grid', 'slider', 'list'] as $display) {
                $params = new Registry(['tabs' => [$row + ['card' => json_encode(['base' => ['display' => $display]])]], 'owncache' => 0]);
                $groups = AlfaCatalogHelper::getGroups($params, 0);
                $drawn["the module's {$kind}, {$display}"] = $groups === [] ? '' : AlfaCatalogHelper::renderGroup((object) ['id' => 0, 'title' => 'Catalog'], $params, $groups[0]);
            }
        }
    }

    if (is_file(JPATH_SITE . '/modules/mod_easy_articles/mod_easy_articles.xml')) {
        $shown = array_map(static fn (object $one): int => (int) $one->id, Categories::getInstance('Content')->get('root')->getChildren());
        $article = (object) ['id' => 7, 'alias' => 'la-article-' . $run, 'catid' => $shown[0] ?? 2, 'language' => '*', 'title' => 'LA article ' . $run, 'publish_up' => $now];
        $params = new Registry(['tabs' => [
            ['source' => 'featured', 'show_link' => 1],
            ['source' => 'latest', 'categories' => \array_slice($shown, 0, 1), 'show_link' => 1],
        ]]);

        foreach ((new ReflectionMethod(EasyArticlesHelper::class, 'groupDefinitions'))->invoke(null, $params) as $group) {
            $drawn["Easy Articles, {$group['source']}"] = EasyArticlesHelper::renderGroup((object) ['id' => 0, 'title' => 'Articles'], $params, $group + ['items' => [$article], 'lazy' => false, 'first' => false]);
            $viewAll["Easy Articles, {$group['source']}"] = $group['link'];
        }
    }
} catch (Throwable $e) {
    $check('the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    ProcessSeam::unseal();
}

echo "\nthe models\n";
$check('[LA1] ★ each link is the address itself, its ampersands plain', array_map(static fn (string $address): array => [str_contains($address, '&'), str_contains($address, '&amp;')], $given), array_fill_keys(
    ['the product', 'its buy form', 'the category', 'the manufacturer\'s products', 'the manufacturer'],
    [true, false],
));

echo "\nthe pages\n";

foreach ($drawn as $what => $html) {
    $addresses = $printed($html);
    $check("[LA2] ★ {$what}: addresses printed, each ampersand escaped once", [$addresses !== [], $wrong($addresses)], [true, []]);
}

if ($viewAll !== []) {
    $check('[LA2] ★ Easy Articles: each View all link read back is the address the module made, its ampersands plain', array_map(
        static fn (string $address, string $what): bool => str_contains($address, '&') && !str_contains($address, '&amp;') && \in_array($address, array_map(static fn (string $one): string => html_entity_decode($one, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $printed($drawn[$what])), true),
        $viewAll,
        array_keys($viewAll),
    ), array_fill(0, \count($viewAll), true));
}

$product = $given['the product'] ?? '';
$check('[LA2] ★ the card\'s link and the button\'s address read back are the one the model gave', [
    \in_array($product, array_map(static fn (string $address): string => html_entity_decode($address, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $printed($drawn['the listing\'s card'] ?? '')), true),
    array_map(static fn (string $address): string => html_entity_decode($address, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $printed($drawn['the Notify me button'] ?? '')),
], [true, [$product]]);

// [LA4]
$json = (new ReflectionClass(ItemsJsonView::class))->newInstanceWithoutConstructor();
$pagination = new Pagination(50, 10, 10, '', $app);
$pagination->setAdditionalUrlParam('option', 'com_alfa');
$pagination->setAdditionalUrlParam('view', 'items');
(new ReflectionProperty($json, 'pagination'))->setValue($json, $pagination);
$pages = (new ReflectionMethod($json, 'preparePaginationLinks'))->invoke($json);
$addresses = array_merge(array_filter($pages, is_string(...)), array_filter(array_column((array) ($pages['pages'] ?? []), 'link')));
$check('[LA4] ★ the pages of the list as JSON: each link is the address itself', [
    isset($pages['previous'], $pages['next'], $pages['end']), array_filter($addresses, static fn (string $address): bool => str_contains($address, '&')) !== [],
    array_values(array_filter($addresses, static fn (string $address): bool => str_contains($address, '&amp;'))),
], [true, true, []]);

// [LA3] The code: where an address is kept, and where one is printed.
echo "\nthe code\n";
$kept = [];
$raw = [];
$manifest = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/alfa.xml');
$shipped = array_map(static fn (SimpleXMLElement $module): string => (string) $module['module'], $manifest instanceof SimpleXMLElement ? $manifest->xpath('/extension/modules/module') ?: [] : []);
$folders = ['components/com_alfa/src/Model', 'components/com_alfa/tmpl', 'components/com_alfa/layouts', ...array_map(static fn (string $module): string => 'modules/' . $module, $shipped)];
$absent = array_values(array_filter($folders, static fn (string $folder): bool => !is_dir(JPATH_SITE . '/' . $folder)));
echo '  read: ', implode(', ', array_diff($folders, $absent)), "\n";
$check('[LA3] the package\'s manifest names its modules, and every folder to read is on the site', [$shipped !== [], $absent], [true, []]);

foreach (array_diff($folders, $absent) as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(JPATH_SITE . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $code = (string) file_get_contents($file->getPathname());
        // The address's own brackets in pairs, however deep: a route helper's call inside Route::_().
        preg_match_all('~(?:(?:->|\[\')\w*(?:link|Url|Action)(?:\'\])?\s*=|\'link\'\s*=>|\breturn\b)\s*[^;]*?Route::_(\((?:[^()]++|(?1))*\))~', $code, $made);

        foreach ($made[0] as $one) {
            if (preg_match('~,\s*(?:false|xhtml:\s*false),?\s*\)$~', $one) !== 1) {
                $kept[] = $file->getBasename() . ': ' . mb_substr((string) preg_replace('/\s+/', ' ', $one), 0, 120);
            }
        }

        preg_match_all('~<\?(?:php echo|=)\s*\$[\w>-]+->\w*(?:link|Url)\s*;?\s*\?>~', $code, $echoed);

        foreach ($echoed[0] as $one) {
            $raw[] = $file->getBasename() . ': ' . $one;
        }
    }
}

$check('[LA3] ★ no address is kept with its ampersands already escaped', $kept, []);
$check('[LA3] ★ no template prints a record\'s address as it is', $raw, []);
$check('[T1] no row of the shop\'s changed', ProcessSeam::untouched(), []);

echo "\nlink addresses: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * A PRODUCT, A CATEGORY OR A MANUFACTURER IS FEATURED BY THE STAR OF ITS LIST OR THE SWITCH OF ITS FORM, AND EVERY PLACE
 * THAT ASKS FOR THE FEATURED ONES READS THE ONE COLUMN.
 *
 * featured (#__alfa_items, #__alfa_categories, #__alfa_manufacturers) is written by the lists' Featured and Unfeatured
 * (the star of a row, the toolbar's actions: HasFeaturedTasks over HasFeaturedTrait::featured()) and by the records'
 * forms, the edit screens and the REST API alike. It is read by the lists' Featured filter and sort, the REST lists'
 * filter[featured], the storefront listing (a menu item's preset, a module's View all link, the Featured first order)
 * and the catalogue module's tabs through the storefront models. The module's own part of that (what its tabs ask of
 * the models) is proven against stand-ins by tests/modules/catalog-suite.php, arm [CT11]; this suite proves what the
 * component writes and answers.
 *
 *   [FE1] the schema: each table holds featured, tinyint NOT NULL, 0 by default, after state, and the key
 *         idx_featured_state (featured, state); the install SQL, the 2.3.0 update and the installer's NEW_COLUMNS and
 *         NEW_KEYS state the same definitions.
 *   [FE2] ★ products: the form's switch writes the column on a save, a REST shape too (true is featured, null is not);
 *         the list's Featured writes the selected products not featured yet, and marks those alone changed
 *         (commerce_changed_at), Unfeatured takes them off; an empty selection and a user without Change state are
 *         refused and nothing is written; that user's form shows the switch read only and drops a posted value.
 *   [FE3] ★ categories and manufacturers: their form's switch and the list's Featured and Unfeatured as the products';
 *         their description editors show the editor buttons.
 *   [FE4] ★ the back office lists: the Featured filter lists the featured ones (1) or the others (0), the Featured
 *         sort puts the featured ones first, on each of the three lists; the star draws the row's task (featured,
 *         unfeatured), the state's icon and words, read only when told; featured and unfeatured are vouched for as
 *         Change state tasks of the three lists only.
 *   [FE5] ★ the storefront: the listing takes filter[featured] from a request (and the categories and manufacturers
 *         models do not), the Products menu item's Presets tab mounts it as a radio of Featured only, a stored preset
 *         reads as the filter's state, and that state lists the featured products alone; the listing's bar shows the
 *         filter only while it is active; Featured first lists the featured products, then the others, each the newest
 *         first, and says so to a search provider.
 *   [FE6] ★ the storefront models the catalogue module reads: the Categories model and the children of a category
 *         read the featured categories alone when asked, the Manufacturers model the featured manufacturers.
 *   [FE7] ★ the REST API: a product's, a category's and a manufacturer's record and list row carry featured, the
 *         catalogue's too; filter[featured] is read by the products', categories', manufacturers' and catalogue's lists
 *         and takes 1 or 0 (the catalogue 1 alone), anything else answering 400; the API's item read states it.
 *   [FE8] ★ the Manufacturers menu item: its display options offer Only featured (a switch, No by default); the
 *         page's options read it, and the page's own model then lists the featured manufacturers alone.
 *   [T1]  ★ no row of the shop's changed and nothing was written outside this process's copies, the process sealed
 *         around the work (ProcessSeam::untouched()); every table of the schema holds exactly the rows it held, read on
 *         a second connection, but those the shop writes on its own meanwhile (harness BackgroundTables), and no table
 *         of the run is left.
 *
 * Fixtures: a category of this run's own with three categories inside it, three manufacturers and four products in it,
 * made in this process's copies of the catalogue (tests/harness/HeldCatalogue.php), sealed; the products through the
 * real product model, the others by SQL with their names. The operator is a Super User of the run's own, made before
 * the copies; the refusals are read as a guest.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/featured-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Button\FeaturedButton;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestValueRefused;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Model\CategoriesModel as SiteCategoriesModel;
use Alfa\Component\Alfa\Site\Model\ItemsModel as SiteItemsModel;
use Alfa\Component\Alfa\Site\Model\ManufacturersModel as SiteManufacturersModel;
use Alfa\Component\Alfa\Site\Service\Facet\FilterKeyWhitelist;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
CliSessionRow::watch();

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
$english->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$app->loadDocument();

// The administrator's layouts render here as a page draws them, asking the application for its template; a suite runs
// from the site docroot, where the administrator's template is not among the installed templates, so an installed one
// is pinned, as the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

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

/** What a call threw: its class and its code, or 'none'. */
function thrown(callable $call): string
{
    try {
        $call();
    } catch (\Throwable $e) {
        return \get_class($e) . ':' . $e->getCode();
    }

    return 'none';
}

echo "A product, a category or a manufacturer is featured, and every place that asks for the featured ones reads it\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$runSuperUser = OwnShop::superUser($db, 'featured');
$before = $census();
$tables = ['#__alfa_items', '#__alfa_categories', '#__alfa_manufacturers'];

// [FE1] The schema, as the update left it, and the three places that state it.
echo "\nthe schema\n";

foreach ($tables as $table) {
    $real = $db->replacePrefix($table);
    $column = $db->setQuery(
        'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
        . ' AND TABLE_NAME = ' . $db->quote($real) . " AND COLUMN_NAME = 'featured'",
    )->loadAssoc();
    $columns = $db->setQuery(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($real) . ' ORDER BY ORDINAL_POSITION',
    )->loadColumn();
    $position = array_search('featured', $columns, true);
    $key = array_column(array_filter(
        $db->setQuery('SHOW KEYS FROM ' . $db->quoteName($real))->loadAssocList() ?: [],
        static fn (array $row): bool => $row['Key_name'] === 'idx_featured_state',
    ), 'Column_name', 'Seq_in_index');
    ksort($key);

    check("[FE1] {$table}: featured is tinyint(1) NOT NULL, 0 by default, after state",
        [$column === null ? null : [preg_replace('/\s+unsigned/i', '', (string) $column['COLUMN_TYPE']), $column['IS_NULLABLE'], trim((string) $column['COLUMN_DEFAULT'], "'")], $position === false ? null : ($columns[$position - 1] ?? null)],
        [['tinyint(1)', 'NO', '0'], 'state']);
    check("[FE1] {$table}: the key idx_featured_state reads featured, then state", array_values($key), ['featured', 'state']);
}

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$install = is_file($admin . '/sql/install.mysql.utf8.sql') ? (string) file_get_contents($admin . '/sql/install.mysql.utf8.sql') : '';
$update = is_file($admin . '/sql/updates/mysql/2.3.0.sql') ? (string) file_get_contents($admin . '/sql/updates/mysql/2.3.0.sql') : '';
$stated = ['error' => 'not read'];

try {
    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $admin . '/script.php';
    }

    $newColumns = (new \ReflectionClassConstant('com_alfaInstallerScript', 'NEW_COLUMNS'))->getValue();
    $newKeys = (new \ReflectionClassConstant('com_alfaInstallerScript', 'NEW_KEYS'))->getValue();
    $stated = [];

    foreach ($tables as $table) {
        [$definition, $after] = $newColumns[$table]['featured'] ?? ['', ''];
        $keyDefinition = $newKeys[$table]['idx_featured_state'] ?? '';
        preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \((.*?)\n\) ENGINE/s', $install, $create);
        $stated[$table] = [
            'after' => $after,
            'install' => $definition !== '' && str_contains($create[1] ?? '', '  `featured` ' . $definition . ','),
            'update' => $definition !== '' && str_contains($update, 'ALTER TABLE `' . $table . '` ADD COLUMN `featured` ' . $definition . ' AFTER `state` /** CAN FAIL **/;'),
            'key_install' => $keyDefinition !== '' && str_contains($create[1] ?? '', '  ' . $keyDefinition),
            'key_update' => $keyDefinition !== '' && str_contains($update, 'ALTER TABLE `' . $table . '` ADD ' . $keyDefinition . ' /** CAN FAIL **/;'),
        ];
    }
} catch (\Throwable $e) {
    $stated = ['error' => \get_class($e) . ': ' . $e->getMessage()];
}

$same = ['after' => 'state', 'install' => true, 'update' => true, 'key_install' => true, 'key_update' => true];
check('[FE1] the install SQL, the 2.3.0 update and the installer\'s NEW_COLUMNS and NEW_KEYS state the same column and key', $stated, array_fill_keys($tables, $same));

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$operatorId = $runSuperUser;

if ($operatorId <= 0) {
    echo "\nThe site needs a Super User to act as; it has none.\n";
    echo "\nfeatured: {$pass} passed, " . ($fail + 1) . " failed\n";
    exit(1);
}

$operator = new User($operatorId);
$app->loadIdentity($operator);

$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$now = gmdate('Y-m-d H:i:s');
$result = ['error' => 'not run'];
// The catalogue in this process's copies (HeldCatalogue), sealed: the run's records are made there alone, and a
// statement that would write a table not held is refused and named.
HeldCatalogue::engage($db);
ProcessSeam::seal();

try {
    /** A record's name in every language table of its entity. */
    $nameIn = static function (string $base, string $langKey, int $id, string $name) use ($db, $p): void {
        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}{$base}\\_%'")->loadColumn() as $table) {
            if (!preg_match('/^' . preg_quote($p . $base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (\in_array($langKey, $columns, true) && \in_array('name', $columns, true)) {
                $row = (object) [$langKey => $id, 'name' => $name];

                if (\in_array('alias', $columns, true)) {
                    $row->alias = 'fe-' . $id . '-' . bin2hex(random_bytes(3));
                }

                $db->insertObject($table, $row);
            }
        }
    };
    $category = static function (string $label, int $parent) use ($db, $now, $nameIn, $run): int {
        $row = (object) ['parent_id' => $parent, 'state' => 1, 'modified' => $now];
        $db->insertObject('#__alfa_categories', $row, 'id');
        $nameIn('alfa_categories', 'id_category', (int) $row->id, 'FE category ' . $label . ' ' . $run);

        return (int) $row->id;
    };
    $manufacturer = static function (string $label) use ($db, $now, $nameIn, $run): int {
        $row = (object) ['state' => 1, 'modified' => $now];
        $db->insertObject('#__alfa_manufacturers', $row, 'id');
        $nameIn('alfa_manufacturers', 'id_manufacturer', (int) $row->id, 'FE manufacturer ' . $label . ' ' . $run);

        return (int) $row->id;
    };

    $c0 = $category('shelf', 0);
    $c1 = $category('one', $c0);
    $c2 = $category('two', $c0);
    $c3 = $category('three', $c0);
    $m1 = $manufacturer('one');
    $m2 = $manufacturer('two');
    $m3 = $manufacturer('three');

    $itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
    $hook = new \ReflectionMethod($itemController, 'preSaveHook');

    /** A product saved as the item screen saves it: the form's validation, the controller's hook, the model's save. */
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

    /** A product's data as the item screen posts it, untracked stock so it is listed whatever the shop's stock rule. */
    $productData = static function (string $tag, mixed $featured) use ($tags, $run, $c0, $m1): array {
        $data = [
            'id' => 0, 'state' => 1, 'featured' => $featured, 'sku' => 'FE-' . strtoupper($run) . '-' . $tag,
            'id_category_default' => $c0, 'categories' => [$c0], 'manufacturers' => [$m1], 'manage_stock' => '0',
            'prices' => [[
                'id' => 0, 'value' => '100.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
                'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
                'publish_up' => '', 'publish_down' => '',
            ]],
        ];

        foreach ($tags as $langTag) {
            $key = MultilingualHelper::normaliseTag(tag: (string) $langTag);
            $data['name_' . $key] = 'FE product ' . $tag . ' ' . $run;
            $data['alias_' . $key] = 'fe-product-' . $tag . '-' . $run . '-' . $key;
        }

        return $data;
    };
    $flag = static fn (string $table, int $id): ?int => ($value = $db->setQuery('SELECT featured FROM ' . $db->quoteName($table) . ' WHERE id = ' . $id)->loadResult()) === null ? null : (int) $value;
    $flags = static function (string $table, array $ids) use ($flag): array {
        $out = [];

        foreach ($ids as $id) {
            $out[$id] = $flag($table, $id);
        }

        return $out;
    };

    // [FE2] Products: the switch, a REST shape, the list's tasks and the permission.
    $p1 = $saveItem($productData('one', '1'));
    $p2 = $saveItem($productData('two', '0'));
    $p3 = $saveItem($productData('three', true));
    $p4 = $saveItem($productData('four', null));
    $products = [$p1, $p2, $p3, $p4];
    echo 'fixture ids: categories=' . implode(',', [$c0, $c1, $c2, $c3]) . ' manufacturers=' . implode(',', [$m1, $m2, $m3])
        . ' items=' . implode(',', $products) . " (in this process's copies)\n";
    $saved = $flags('#__alfa_items', $products);

    $db->setQuery("UPDATE `{$p}alfa_items` SET commerce_changed_at = '2001-01-01 00:00:00.000000' WHERE id IN (" . implode(',', $products) . ')')->execute();
    $changed = static fn (array $ids): array => array_map(
        static fn (string $at): bool => $at !== '2001-01-01 00:00:00.000000',
        $db->setQuery("SELECT id, commerce_changed_at FROM `{$p}alfa_items` WHERE id IN (" . implode(',', $ids) . ') ORDER BY id')->loadAssocList('id', 'commerce_changed_at') ?: [],
    );

    $toggles = [];
    $toggles['feature'] = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->featured(pks: [$p1, $p2, 0, $p2], value: 1);
    $toggles['afterFeature'] = $flags('#__alfa_items', $products);
    $toggles['marked'] = $changed($products);
    $toggles['unfeature'] = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->featured(pks: [$p3], value: 0);
    $toggles['afterUnfeature'] = $flags('#__alfa_items', $products);
    $empty = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $toggles['empty'] = [$empty->featured(pks: [0, -3], value: 1), (string) $empty->getError()];

    // A guest: no Change state.
    $app->loadIdentity(new User(0));
    $guestModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $toggles['guest'] = [$guestModel->featured(pks: [$p4], value: 1), (string) $guestModel->getError()];
    $guestForm = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getForm([], false);
    $toggles['guestForm'] = [$guestForm->getFieldAttribute('featured', 'disabled'), $guestForm->getFieldAttribute('featured', 'filter')];
    $guestCategory = $factory->createModel('Category', 'Administrator', ['ignore_request' => true]);
    $toggles['guestCategory'] = [$guestCategory->featured(pks: [$c2], value: 1), (string) $guestCategory->getError()];
    $app->loadIdentity($operator);
    $toggles['afterGuest'] = [$flag('#__alfa_items', $p4), $flag('#__alfa_categories', $c2)];
    $operatorForm = $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->getForm([], false);
    $toggles['form'] = [
        $operatorForm->getFieldAttribute('featured', 'type'), $operatorForm->getFieldAttribute('featured', 'layout'),
        $operatorForm->getFieldAttribute('featured', 'default'), $operatorForm->getFieldAttribute('featured', 'disabled', ''),
    ];

    // [FE3] Categories and manufacturers: their forms and the list's tasks.
    $records = [];
    $categoryModel = $factory->createModel('Category', 'Administrator', ['ignore_request' => true]);
    $records['categories'] = [$categoryModel->featured(pks: [$c1, $c3], value: 1), $flags('#__alfa_categories', [$c0, $c1, $c2, $c3])];
    $records['categoriesOff'] = [$factory->createModel('Category', 'Administrator', ['ignore_request' => true])->featured(pks: [$c3], value: 0), $flag('#__alfa_categories', $c3)];
    $factory->createModel('Category', 'Administrator', ['ignore_request' => true])->featured(pks: [$c3], value: 1);
    $records['manufacturers'] = [$factory->createModel('Manufacturer', 'Administrator', ['ignore_request' => true])->featured(pks: [$m2], value: 1), $flags('#__alfa_manufacturers', [$m1, $m2, $m3])];
    $categoryForm = $factory->createModel('Category', 'Administrator', ['ignore_request' => true])->getForm([], false);
    $manufacturerForm = $factory->createModel('Manufacturer', 'Administrator', ['ignore_request' => true])->getForm([], false);
    $records['forms'] = [
        [$categoryForm->getFieldAttribute('featured', 'layout'), $categoryForm->getFieldAttribute('featured', 'default'), $categoryForm->getFieldAttribute('desc', 'buttons')],
        [$manufacturerForm->getFieldAttribute('featured', 'layout'), $manufacturerForm->getFieldAttribute('featured', 'default'), $manufacturerForm->getFieldAttribute('desc', 'buttons')],
    ];

    // [FE4] The back office lists: the filter and the sort, read over this run's records alone.
    $listed = static function (string $name, array $state, array $ids) use ($factory, $db): array {
        $model = $factory->createModel($name, 'Administrator', ['ignore_request' => true]);

        foreach ($state as $key => $value) {
            $model->setState($key, $value);
        }

        $query = (new \ReflectionMethod($model, 'getListQuery'))->invoke($model);
        $query->whereIn($db->quoteName('a.id'), $ids);

        return array_map('intval', array_column($db->setQuery($query)->loadAssocList() ?: [], 'id'));
    };
    $lists = [];
    $byId = ['list.ordering' => 'a.id', 'list.direction' => 'ASC'];
    $lists['items'] = [
        $listed('Items', ['filter.featured' => '1'] + $byId, $products),
        $listed('Items', ['filter.featured' => '0'] + $byId, $products),
        $listed('Items', ['list.ordering' => 'a.featured', 'list.direction' => 'DESC'], $products),
    ];
    $lists['categories'] = [
        $listed('Categories', ['filter.featured' => '1'] + $byId, [$c0, $c1, $c2, $c3]),
        $listed('Categories', ['filter.featured' => '0'] + $byId, [$c0, $c1, $c2, $c3]),
    ];
    $lists['manufacturers'] = [
        $listed('Manufacturers', ['filter.featured' => '1'] + $byId, [$m1, $m2, $m3]),
        $listed('Manufacturers', ['filter.featured' => '0'] + $byId, [$m1, $m2, $m3]),
    ];
    $lists['filterForms'] = [];

    foreach (['items', 'categories', 'manufacturers'] as $list) {
        $xml = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/filter_' . $list . '.xml');
        $field = $xml ? ($xml->xpath('//fields[@name="filter"]/field[@name="featured"]')[0] ?? null) : null;
        $values = $xml ? array_map(static fn ($node): string => (string) $node['value'], $xml->xpath('//fields[@name="list"]/field[@name="fullordering"]/option') ?: []) : [];
        $lists['filterForms'][$list] = [
            $field === null ? null : array_map(static fn ($node): string => (string) $node['value'], $field->xpath('option')),
            \in_array('a.featured ASC', $values, true) && \in_array('a.featured DESC', $values, true),
        ];
    }

    // [FE5] The storefront.
    $site = ['error' => null];

    try {
        $site['whitelist'] = [
            FilterKeyWhitelist::accepts('featured', FilterKeyWhitelist::forModel(SiteItemsModel::class)),
            FilterKeyWhitelist::accepts('featured', FilterKeyWhitelist::forModel(SiteCategoriesModel::class)),
            FilterKeyWhitelist::accepts('featured', FilterKeyWhitelist::forModel(SiteManufacturersModel::class)),
        ];

        // The Presets tab of the Products menu item mounts the listing's filter form under the menu item's params, as
        // PresetFiltersField does, and renders each field of it.
        $presetForm = Form::getInstance('com_alfa.fe_presets.' . $run, JPATH_SITE . '/components/com_alfa/forms/filter_items.xml', ['control' => 'jform[params][presets]']);
        $presetField = $presetForm->getField('featured', 'filter');
        $presetHtml = $presetField ? $presetField->renderField() : '';
        $site['preset'] = [
            $presetField ? $presetField->type : null,
            str_contains($presetHtml, 'name="jform[params][presets][filter][featured]"'),
            str_contains($presetHtml, 'value="1"'),
            str_contains($presetHtml, Text::_('COM_ALFA_FILTER_FEATURED_YES')),
        ];
        $orderings = array_map(static fn ($node): string => (string) $node['value'], simplexml_load_file(JPATH_SITE . '/components/com_alfa/forms/filter_items.xml')->xpath('//fields[@name="list"]/field[@name="fullordering"]/option') ?: []);
        $site['firstOrder'] = \in_array('a.featured DESC', $orderings, true);

        // A menu item's stored preset, as the listing reads it from the active menu item.
        $menuItem = new class () {
            public function getParams(): Registry
            {
                return new Registry(['presets' => ['filter' => ['featured' => '1', 'on_sale' => '', 'category' => []]]]);
            }
        };
        $storefront = static function (array $state) use ($factory, $products): SiteItemsModel {
            $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
            $model->setState('filter.id', $products);
            $model->setState('plugin.layouts', false);
            $model->setState('list.media', false);
            $model->setState('list.price', false);
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);

            foreach ($state as $key => $value) {
                $model->setState($key, $value);
            }

            return $model;
        };
        $ids = static fn (array $items): array => array_values(array_map(static fn (object $item): int => (int) $item->id, $items));
        $probe = $storefront([]);
        $preset = (new \ReflectionMethod($probe, 'getMenuPresets'))->invoke($probe, $menuItem);
        $site['presetState'] = [$preset, (new \ReflectionMethod($probe, 'normalizeFilterValue'))->invoke($probe, $preset['featured'] ?? null, 'featured')];

        $all = $ids($storefront([])->getItems() ?: []);
        sort($all);
        $site['listed'] = [$all, $ids($storefront(['filter.featured' => '1'])->getItems() ?: [])];

        $firstModel = $storefront(['list.ordering' => 'a.featured', 'list.direction' => 'DESC', 'list.fullordering' => 'a.featured DESC']);
        $site['first'] = [$ids($firstModel->getItems() ?: []), $firstModel->shownOrder()];

        $withBar = $storefront(['filter.featured' => '1'])->getFilterForm();
        $withoutBar = $storefront([])->getFilterForm();
        $site['bar'] = [$withBar && $withBar->getField('featured', 'filter') !== false, $withoutBar && $withoutBar->getField('featured', 'filter') !== false];
    } catch (\Throwable $e) {
        $site['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    // [FE6] The storefront models the catalogue module reads.
    $module = ['error' => null];

    try {
        $siteList = static function (string $name, array $state) use ($factory): array {
            $model = $factory->createModel($name, 'Site', ['ignore_request' => true]);
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);
            $model->setState('list.ordering', 'a.id');
            $model->setState('list.direction', 'ASC');

            foreach ($state as $key => $value) {
                $model->setState($key, $value);
            }

            return array_values(array_map(static fn (object $row): int => (int) $row->id, $model->getItems() ?: []));
        };
        $module['categories'] = [
            $siteList('Categories', ['filter.parent_id' => $c0, 'filter.featured' => 1]),
            $siteList('Categories', ['filter.parent_id' => $c0]),
            $siteList('Categories', ['filter.categories' => [$c1, $c2], 'filter.featured' => 1]),
        ];
        $children = static fn (bool $featuredOnly): array => array_values(array_map(static fn (object $row): int => (int) $row->id, CategoryHelper::getChildren(parentIds: [$c0], featuredOnly: $featuredOnly)[$c0] ?? []));
        $module['children'] = [$children(true), $children(false)];
        $module['manufacturers'] = [
            $siteList('Manufacturers', ['filter.manufacturers' => [$m1, $m2, $m3], 'filter.featured' => 1]),
            $siteList('Manufacturers', ['filter.manufacturers' => [$m1, $m2, $m3]]),
        ];
    } catch (\Throwable $e) {
        $module['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    // The star, the tasks the lists run and their permission.
    $star = ['error' => null];

    try {
        $off = (new FeaturedButton())->render(0, 3, ['task_prefix' => 'items.', 'id' => 'featured-fe-off']);
        $on = (new FeaturedButton())->render(1, 4, ['task_prefix' => 'categories.', 'id' => 'featured-fe-on', 'disabled' => true]);
        $star['off'] = [str_contains($off, 'data-item-task="items.featured"'), str_contains($off, 'data-item-id="cb3"'), str_contains($off, 'icon-unfeatured'), str_contains($off, Text::_('COM_ALFA_FEATURED_NO')), str_contains($off, 'disabled')];
        $star['on'] = [str_contains($on, 'data-item-task="categories.unfeatured"'), str_contains($on, 'icon-star'), str_contains($on, Text::_('COM_ALFA_FEATURED_YES')), (bool) preg_match('/<button[^>]*\sdisabled/', $on)];
    } catch (\Throwable $e) {
        $star['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $star['tasks'] = [];

    foreach (['items', 'categories', 'manufacturers', 'currencies'] as $controller) {
        $star['tasks'][$controller] = [AlfaHelper::taskPermission($controller . '.featured'), AlfaHelper::taskPermission($controller . '.unfeatured')];
    }

    // [FE7] The REST API, its application and its controllers.
    $rest = ['error' => null];
    $apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);

    try {
        Factory::$application = $apiApp;
        $apiApp->loadLanguage($english);
        $apiApp->loadIdentity($operator);
        $apiFactory = $apiApp->bootComponent('com_alfa')->getMVCFactory();
        $rendered = static function (string $view, string $property): bool {
            $class = 'Alfa\\Component\\Alfa\\Api\\View\\' . $view . '\\JsonapiView';

            return \in_array('featured', (array) (new \ReflectionProperty($class, $property))->getDefaultValue(), true);
        };
        $rest['fields'] = [];

        foreach (['Items', 'Categories', 'Manufacturers', 'Catalogitems'] as $view) {
            $rest['fields'][$view] = [$rendered($view, 'fieldsToRenderItem'), $rendered($view, 'fieldsToRenderList')];
        }

        /** A list request of an API controller with the given filter, its answer read up to the filter's refusal. */
        $listWith = static function (string $controller, array $filter) use ($apiFactory, $apiApp): string {
            $input = new Input(['filter' => $filter]);
            $instance = $apiFactory->createController($controller, 'Api', [], $apiApp, $input);

            try {
                $instance->displayList();
            } catch (Save $e) {
                return 'Save:' . $e->getCode() . ':' . $e->getMessage();
            } catch (\Throwable $e) {
                return 'other:' . \get_class($e);
            }

            return 'answered';
        };
        $rest['refused'] = [];

        foreach (['Items', 'Categories', 'Manufacturers', 'Catalogitems'] as $controller) {
            $rest['refused'][$controller] = $listWith($controller, ['featured' => '2']);
        }

        $rest['catalogueOthers'] = $listWith('Catalogitems', ['featured' => '0']);
        $itemsController = $apiFactory->createController('Items', 'Api', [], $apiApp, new Input([]));
        $read = new \ReflectionMethod($itemsController, 'featuredFilter');
        $rest['read'] = [
            $read->invoke($itemsController, ['featured' => '1']),
            $read->invoke($itemsController, ['featured' => ' 0 ']),
            $read->invoke($itemsController, []),
            thrown(static fn () => $read->invoke($itemsController, ['featured' => 'yes'])),
            str_starts_with(thrown(static fn () => $read->invoke($itemsController, ['featured' => ['1']])), RequestValueRefused::class),
        ];
        $apiItem = $apiFactory->createModel('Item', 'Api', ['ignore_request' => true])->getApiItem($p1);
        $rest['item'] = [(int) ($apiItem->featured ?? -1), (int) (($factory->createModel('Category', 'Administrator', ['ignore_request' => true])->getItem($c1))->featured ?? -1)];
    } catch (\Throwable $e) {
        $rest['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        Factory::$application = $app;
    }

    // [FE8] The Manufacturers menu item's Only featured.
    $menu = ['error' => null];

    try {
        $menuXml = simplexml_load_file(JPATH_SITE . '/components/com_alfa/tmpl/manufacturers/default.xml');
        $option = $menuXml ? ($menuXml->xpath('//fields[@name="params"]/fieldset[@name="basic"]/field[@name="' . SiteManufacturersModel::FEATURED_PARAM . '"]')[0] ?? null) : null;
        $menu['field'] = $option === null ? null : [
            (string) $option['type'], (string) $option['layout'], (string) $option['default'],
            array_map(static fn ($node): string => (string) $node['value'], $option->xpath('option')),
        ];
        $menu['reads'] = [
            SiteManufacturersModel::menuFeaturedOnly(params: new Registry([SiteManufacturersModel::FEATURED_PARAM => '1'])),
            SiteManufacturersModel::menuFeaturedOnly(params: new Registry([SiteManufacturersModel::FEATURED_PARAM => '0'])),
            SiteManufacturersModel::menuFeaturedOnly(params: new Registry([])),
        ];

        // The page itself, on the storefront's application: its options are the active menu item's merged over the
        // component's, so the option set on the component's options reaches the page as the menu item's would. The
        // application keeps the first options it reads for the process, and none were read before this.
        $siteApp = $container->get(\Joomla\CMS\Application\SiteApplication::class);
        $componentParams = ComponentHelper::getParams('com_alfa');
        $keptOption = $componentParams->get(SiteManufacturersModel::FEATURED_PARAM);
        $componentParams->set(SiteManufacturersModel::FEATURED_PARAM, '1');

        try {
            Factory::$application = $siteApp;
            $siteApp->loadLanguage($english);
            $siteApp->loadIdentity($operator);
            $page = $siteApp->bootComponent('com_alfa')->getMVCFactory()->createModel('Manufacturers', 'Site', []);
            // The first read of the state populates it from the request and the page's options.
            $featuredState = $page->getState('filter.featured');
            $page->setState('filter.manufacturers', [$m1, $m2, $m3]);
            $page->setState('list.limit', 0);
            $page->setState('list.start', 0);
            $page->setState('list.ordering', 'a.id');
            $page->setState('list.direction', 'ASC');
            $menu['page'] = [$featuredState, array_values(array_map(static fn (object $row): int => (int) $row->id, $page->getItems() ?: []))];
        } finally {
            Factory::$application = $app;

            if ($keptOption === null) {
                $componentParams->remove(SiteManufacturersModel::FEATURED_PARAM);
            } else {
                $componentParams->set(SiteManufacturersModel::FEATURED_PARAM, $keptOption);
            }
        }
    } catch (\Throwable $e) {
        $menu['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    $result = [
        'ids' => compact('p1', 'p2', 'p3', 'p4', 'c0', 'c1', 'c2', 'c3', 'm1', 'm2', 'm3'),
        'saved' => $saved, 'toggles' => $toggles, 'records' => $records, 'lists' => $lists, 'site' => $site, 'module' => $module,
        'star' => $star, 'rest' => $rest, 'menu' => $menu,
    ];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    Factory::$application = $app;
    $app->getMessageQueue(true);
    ProcessSeam::unseal();
    $app->loadIdentity(new User(0));
}

if (isset($result['error'])) {
    check('the fixtures and the readings', $result, 'readings');
} else {
    ['p1' => $p1, 'p2' => $p2, 'p3' => $p3, 'p4' => $p4, 'c0' => $c0, 'c1' => $c1, 'c2' => $c2, 'c3' => $c3, 'm1' => $m1, 'm2' => $m2, 'm3' => $m3] = $result['ids'];
    $toggles = $result['toggles'];

    echo "\nproducts\n";
    check('[FE2] ★ the form\'s switch writes the column on a save: Yes featured, No not; a REST shape too, true featured and null not',
        $result['saved'], [$p1 => 1, $p2 => 0, $p3 => 1, $p4 => 0]);
    check('[FE2] ★ Featured on two products, one listed twice and a zero among them, features them and touches no other',
        [$toggles['feature'], $toggles['afterFeature']], [true, [$p1 => 1, $p2 => 1, $p3 => 1, $p4 => 0]]);
    check('[FE2] ★ the product that became featured is marked changed (filter[changed_since]); the one featured already, and the others, are not',
        $toggles['marked'], [$p1 => false, $p2 => true, $p3 => false, $p4 => false]);
    check('[FE2] ★ Unfeatured takes a product off', [$toggles['unfeature'], $toggles['afterUnfeature']], [true, [$p1 => 1, $p2 => 1, $p3 => 0, $p4 => 0]]);
    check('[FE2] a selection of no product is refused with Joomla\'s words', $toggles['empty'], [false, Text::_('JGLOBAL_NO_ITEM_SELECTED')]);
    check('[FE2] ★ a user without Change state is refused, for a product and for a category, and nothing is written',
        [$toggles['guest'], $toggles['guestCategory'], $toggles['afterGuest']],
        [[false, Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED')], [false, Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED')], [0, 0]]);
    check('[FE2] ★ that user\'s product form shows the switch read only and drops a posted value', $toggles['guestForm'], ['true', 'unset']);
    check('[FE2] the operator\'s product form has the switch: a Joomla switcher, No by default, not read only', $toggles['form'], ['radio', 'joomla.form.field.radio.switcher', '0', '']);

    echo "\ncategories and manufacturers\n";
    check('[FE3] ★ Featured on two categories features them alone', $result['records']['categories'], [true, [$c0 => 0, $c1 => 1, $c2 => 0, $c3 => 1]]);
    check('[FE3] Unfeatured takes a category off', $result['records']['categoriesOff'], [true, 0]);
    check('[FE3] ★ Featured on a manufacturer features it alone', $result['records']['manufacturers'], [true, [$m1 => 0, $m2 => 1, $m3 => 0]]);
    check('[FE3] their forms have the switch, No by default, and their description editors the editor buttons',
        $result['records']['forms'], [['joomla.form.field.radio.switcher', '0', 'true'], ['joomla.form.field.radio.switcher', '0', 'true']]);

    echo "\nthe back office lists\n";
    check('[FE4] ★ the Items list\'s Featured filter: the featured products, then the others; Featured descending puts them first',
        [$result['lists']['items'][0], $result['lists']['items'][1], \array_slice($result['lists']['items'][2], 0, 2), \array_slice($result['lists']['items'][2], 2)],
        [[$p1, $p2], [$p3, $p4], [$p2, $p1], [$p4, $p3]]);
    check('[FE4] ★ the Categories list\'s Featured filter', [$result['lists']['categories'][0], $result['lists']['categories'][1]], [[$c1, $c3], [$c0, $c2]]);
    check('[FE4] ★ the Manufacturers list\'s Featured filter', [$result['lists']['manufacturers'][0], $result['lists']['manufacturers'][1]], [[$m2], [$m1, $m3]]);
    check('[FE4] each list\'s filter form offers the Featured filter (any, featured, not featured) and the Featured sort both ways',
        $result['lists']['filterForms'], ['items' => [['', '1', '0'], true], 'categories' => [['', '1', '0'], true], 'manufacturers' => [['', '1', '0'], true]]);

    if ($result['star']['error'] !== null) {
        check('[FE4] ★ the star renders in this process', $result['star']['error'], null);
    } else {
        check('[FE4] ★ the star of a product not featured posts items.featured for its row, with the empty star and its words, clickable',
            $result['star']['off'], [true, true, true, true, false]);
        check('[FE4] ★ the star of a featured category posts categories.unfeatured, with the star and its words; read only when told',
            $result['star']['on'], [true, true, true, true]);
    }

    $changeState = static fn (string $section): array => [['section' => $section, 'action' => 'edit.state'], ['section' => $section, 'action' => 'edit.state']];
    check('[FE4] ★ featured and unfeatured are Change state tasks of the three lists, and of no list that does not run them',
        $result['star']['tasks'], ['items' => $changeState('items'), 'categories' => $changeState('categories'), 'manufacturers' => $changeState('manufacturers'), 'currencies' => [null, null]]);

    echo "\nthe storefront\n";
    $site = $result['site'];

    if ($site['error'] !== null) {
        check('[FE5] ★ the storefront models run in this process', $site['error'], null);
    } else {
        check('[FE5] ★ the listing takes filter[featured] from a request; the categories and manufacturers models do not', $site['whitelist'], [true, false, false]);
        check('[FE5] ★ the Products menu item\'s Presets tab mounts the filter: a radio under the menu item\'s presets, with Featured only',
            $site['preset'], ['Radio', true, true, true]);
        check('[FE5] the listing\'s sort list offers Featured first, so the Options, a menu item and a category offer it too', $site['firstOrder'], true);
        check('[FE5] ★ a stored preset of Featured only reads as the filter\'s state', $site['presetState'], [['featured' => '1'], '1']);
        check('[FE5] ★ the listing holds the four products, and the featured two alone under the filter', $site['listed'], [[$p1, $p2, $p3, $p4], [$p2, $p1]]);
        check('[FE5] ★ Featured first: the featured products, then the others, each the newest first; a search provider is told sort:featured:desc',
            $site['first'], [[$p2, $p1, $p4, $p3], 'sort:featured:desc']);
        check('[FE5] ★ the listing\'s bar shows the featured filter while it is active, and not otherwise', $site['bar'], [true, false]);
    }

    $module = $result['module'];

    if ($module['error'] !== null) {
        check('[FE6] ★ the storefront models of the catalogue module run in this process', $module['error'], null);
    } else {
        check('[FE6] ★ the Categories model: the featured categories inside a category, all of them without the filter, the featured among chosen ones',
            $module['categories'], [[$c1, $c3], [$c1, $c2, $c3], [$c1]]);
        check('[FE6] ★ the children of a category, the featured ones when asked (a tree\'s first level)', $module['children'], [[$c1, $c3], [$c1, $c2, $c3]]);
        check('[FE6] ★ the Manufacturers model: the featured manufacturer alone, all three without the filter', $module['manufacturers'], [[$m2], [$m1, $m2, $m3]]);
    }

    echo "\nthe REST API\n";
    $rest = $result['rest'];

    if ($rest['error'] !== null) {
        check('[FE7] ★ the REST API runs in this process', $rest['error'], null);
    } else {
        check('[FE7] ★ the record and the list row of a product, a category, a manufacturer and the catalogue carry featured',
            $rest['fields'], ['Items' => [true, true], 'Categories' => [true, true], 'Manufacturers' => [true, true], 'Catalogitems' => [true, true]]);
        $refusal = 'Save:400:filter[featured] must be 1 (the featured ones) or 0 (the others).';
        check('[FE7] ★ the four lists read filter[featured], and a value neither 1 nor 0 answers 400',
            $rest['refused'], ['Items' => $refusal, 'Categories' => $refusal, 'Manufacturers' => $refusal, 'Catalogitems' => $refusal]);
        check('[FE7] ★ the catalogue answers 0 with 400: it lists the featured products only, never the others',
            $rest['catalogueOthers'], 'Save:400:filter[featured] takes 1 here, the featured products only: the catalogue has no list of the others.');
        check('[FE7] filter[featured] reads 1, 0 (trimmed) and nothing; a word is refused 400 and a list is refused as a request value',
            $rest['read'], [1, 0, null, Save::class . ':400', true]);
        check('[FE7] ★ the API\'s product read and the category record state featured', $rest['item'], [1, 1]);
    }

    echo "\nthe Manufacturers menu item\n";
    $menu = $result['menu'];

    if ($menu['error'] !== null) {
        check('[FE8] ★ the Manufacturers page runs in this process', $menu['error'], null);
    } else {
        check('[FE8] ★ the menu item\'s display options offer Only featured: a Joomla switch, No by default',
            $menu['field'], ['radio', 'joomla.form.field.radio.switcher', '0', ['0', '1']]);
        check('[FE8] the page\'s options read Yes as featured only, No and nothing as every manufacturer', $menu['reads'], [true, false, false]);
        check('[FE8] ★ with the option on, the page\'s model holds the featured filter and lists the featured manufacturer alone',
            $menu['page'], [1, [$m2]]);
    }
}

echo "\nthe tables as they were\n";
check('[T1] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nfeatured: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

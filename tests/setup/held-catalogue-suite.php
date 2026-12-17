<?php

/**
 * A SUITE SAVES CATALOGUE RECORDS THROUGH THE PRODUCT'S MODELS IN ITS OWN COPIES OF THE CATALOGUE.
 * tests/harness/HeldCatalogue.php holds the catalogue's tables, and what a model's save writes beside them, in this
 * process's copies (ProcessSeam): suites saved products, categories and manufacturers inside a transaction rolled back
 * after, and the shop's own tables held the run's rows and their locks while it ran.
 *   [HC1] ★ from a site's listing it holds every table of a family (the products and every table named after them, the
 *         variants, options and field values, the categories, the manufacturers and the labels with theirs, the media,
 *         the page sections with theirs, the search tables, the inventory's tables) and beside them Joomla's action
 *         log, the SKU index and the shipping and payment methods, of the site's prefix alone, and nothing else; and
 *         the tables of the enabled plugins of Alfa's groups, by the name Joomla gives a plugin, and no other plugin's
 *         or group's
 *   [HC2] ★ every catalogue table the product's code names is of a family; the SKU index SkuIndex writes, the methods
 *         of both kinds ItemMethods locks, each in the table its kind names, and every table the inventory's code names
 *         are held; holding the catalogue holds what the shop derives from its prices: the group sets, the price
 *         contexts and the index
 *   [HC3] ★ on a site, sealed: a product saved through the item screen's model with a price, a category and a
 *         manufacturer of the run's own and the run's own shipping method (OwnMethods), then featured from the list,
 *         then saved again with another SKU and its stock tracking switched on with an opening figure, runs; the SKU
 *         index, the product's methods and its stock read back from the copies; untouched() counts nothing, every
 *         table of the shop holds the rows it held, and the shop's products table never holds the run's product
 *   [HC4] ★ on a run of its own tables (harness IsolatedRun) the run's tables are the process's own: engage() names
 *         the run's tables of the catalogue, the table of an enabled plugin of Alfa's groups among them and not a
 *         disabled one's, reading the plugins from the run's extensions; it holds none of them in a copy
 *         (OwnRows::hold()), and a write reaches the run's own table beside the row the run laid (build 88: a kit's
 *         copies on a run hid the run's rows and the run's drop took them in place of its tables)
 *
 * HC1 and HC2 read the code and a listing; HC4 a run's tables in SQLite in memory; HC3 runs only on a site (the
 * installed copy) and SKIPs in the repository. No table is made among the shop's: a plugin's table is made among the
 * run's (HC4).
 *
 *   php tests/setup/held-catalogue-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/held-catalogue-suite.php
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
    $options[$name] = $value;
}

$repository = \dirname(__DIR__, 2);
$installed = !is_dir($repository . '/administrator/src');

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
}

// The component's code, which HC2 reads and whose classes the suite loads: the repository's, or on a site the
// installed copy this suite is part of. The suite maps the component's two namespaces to it in either place: on a
// site no application has mapped the extensions' namespaces when HC1 and HC2 run (HC3 starts the first one), and HC2
// reads MethodKind (build 99: its class was not found there).
$sources = $installed
    ? [$repository . '/src', JPATH_SITE . '/components/com_alfa/src']
    : [$repository . '/administrator/src', $repository . '/site/src'];
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $sources[0]);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $sources[1]);

require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/HeldCatalogue.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/OwnShop.php';
require_once \dirname(__DIR__) . '/harness/MailOff.php';
require_once \dirname(__DIR__) . '/harness/OwnMethods.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Catalogue records of a suite's own, in its own copies of the catalogue\n" . str_repeat('=', 70) . "\n";

// ── HC1 ─────────────────────────────────────────────────────────────────────
echo "HC1 what a listing gives\n";
$listing = [
    'jos_alfa_items', 'jos_alfa_items_en_gb', 'jos_alfa_items_el_gr', 'jos_alfa_items_prices', 'jos_alfa_items_categories',
    'jos_alfa_items_price_index', 'jos_alfa_item_combinations', 'jos_alfa_item_combinations_en_gb', 'jos_alfa_item_option_values',
    'jos_alfa_item_field_values', 'jos_alfa_item_labels', 'jos_alfa_categories', 'jos_alfa_categories_en_gb', 'jos_alfa_categories_users',
    'jos_alfa_manufacturers', 'jos_alfa_manufacturers_el_gr', 'jos_alfa_labels', 'jos_alfa_labels_en_gb', 'jos_alfa_label_categories',
    'jos_alfa_label_excluded_categories', 'jos_alfa_media',
    'jos_alfa_search_words', 'jos_alfa_inventory_stock', 'jos_alfa_inventory_movements', 'jos_action_logs', 'jos_alfa_skus',
    'jos_alfa_shipments', 'jos_alfa_payments', 'jos_alfa_page_sections', 'jos_alfa_page_sections_en_gb', 'jos_alfa_page_section_categories',
    'jos_alfa_page_section_excluded_categories',
    // Not the catalogue's: another record that begins alike, the orders, the rules, the customers' details, Joomla's, the
    // methods' names and scopes (OwnMethods holds them for the methods of the run's own).
    'jos_alfa_itemsx', 'jos_alfa_categoriesx', 'jos_alfa_order_items', 'jos_alfa_discounts', 'jos_alfa_tax_items', 'jos_alfa_user_info',
    'jos_users', 'jos_action_logs_users', 'jos_alfa_mediax', 'jos_alfa_inventoryx', 'jos_alfa_skusx', 'jos_alfa_shipments_en_gb',
    'jos_alfa_shipment_taxes', 'jos_alfa_shipment_categories', 'jos_alfa_payments_en_gb', 'jos_alfa_payment_categories', 'jos_alfa_pages',
    // Another site's tables in the same database.
    'abc_alfa_items', 'abc_action_logs',
];
$check('[HC1] ★ every table of a family, Joomla\'s action log, the SKU index and the shipping and payment methods, of the site\'s prefix alone, sorted; nothing else', HeldCatalogue::tables(listed: $listing, prefix: 'jos_'), [
    'action_logs', 'alfa_categories', 'alfa_categories_en_gb', 'alfa_categories_users', 'alfa_inventory_movements', 'alfa_inventory_stock',
    'alfa_item_combinations', 'alfa_item_combinations_en_gb', 'alfa_item_field_values', 'alfa_item_labels', 'alfa_item_option_values',
    'alfa_items', 'alfa_items_categories', 'alfa_items_el_gr', 'alfa_items_en_gb', 'alfa_items_price_index', 'alfa_items_prices',
    'alfa_label_categories', 'alfa_label_excluded_categories', 'alfa_labels', 'alfa_labels_en_gb', 'alfa_manufacturers',
    'alfa_manufacturers_el_gr', 'alfa_media', 'alfa_page_section_categories',
    'alfa_page_section_excluded_categories', 'alfa_page_sections', 'alfa_page_sections_en_gb', 'alfa_payments', 'alfa_search_words', 'alfa_shipments',
    'alfa_skus',
]);
$plugins = [HeldCatalogue::plugin(group: 'alfa-search', element: 'x'), HeldCatalogue::plugin(group: 'alfa', element: 'base')];
$check('[HC1] ★ the tables of the enabled plugins of Alfa\'s groups, by the name Joomla gives a plugin: not another plugin\'s whose name begins alike, not a disabled one\'s, not another group\'s, not another site\'s', [
    HeldCatalogue::tables(listed: [
        'jos_plg_alfa_search_x', 'jos_plg_alfa_search_x_terms', 'jos_plg_alfa_search_x_postings', 'jos_plg_alfa_base_state',
        'jos_plg_alfa_search_xy_terms', 'jos_plg_alfa_search_off_terms', 'jos_plg_system_x_terms', 'jos_plg_alfa_searchx_terms',
        'abc_plg_alfa_search_x_terms',
    ], prefix: 'jos_', plugins: $plugins),
    array_map(static fn (string $group): bool => preg_match(HeldCatalogue::PLUGIN_GROUPS, $group) === 1, ['alfa', 'alfa-search', 'alfa-payments', 'alfasearch', 'system', 'content']),
], [
    ['plg_alfa_base_state', 'plg_alfa_search_x', 'plg_alfa_search_x_postings', 'plg_alfa_search_x_terms'],
    [true, true, true, false, false, false],
]);

// ── HC2 ─────────────────────────────────────────────────────────────────────
echo "HC2 every catalogue table the code names, and what the shop derives\n";
$named = [];

foreach ($sources as $source) {
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all("/'#__((?:alfa_items|alfa_item_|alfa_categor|alfa_manufactur|alfa_label|alfa_media|alfa_page_|alfa_search_)[a-z0-9_]*)'/", (string) file_get_contents($file->getPathname()), $found);

        foreach ($found[1] as $table) {
            // A stem a language suffix or a name is added to ('#__alfa_items_') is not a table.
            if (!str_ends_with($table, '_')) {
                $named[$table] = true;
            }
        }
    }
}

ksort($named);
$named = array_keys($named);
$check('[HC2] ★ every catalogue table the product\'s code names is held (' . \count($named) . ' named)', array_values(array_diff($named, HeldCatalogue::tables(listed: array_map(static fn (string $t): string => 'jos_' . $t, $named), prefix: 'jos_'))), []);
// What a product save reaches beyond the catalogue's own names: the SKU index SkuIndex writes, the methods
// ItemMethods reads under a shared lock, and every table the inventory's code names, which a stock figure and the
// switch of stock tracking write. ItemMethods names the methods' table by the kind it is given
// (MethodKind::methodTable()), and a product's save gives it every kind (ItemModel): a file that names a table so
// reaches the table of every kind.
$beyond = ['alfa_skus' => [], 'alfa_shipments' => [], 'alfa_payments' => [], 'alfa_inventory_' => []];
$reaching = [$sources[0] . '/Service/Catalog/SkuIndex.php', $sources[0] . '/Service/Catalog/ItemMethods.php', ...(glob($sources[0] . '/Service/Inventory/*.php') ?: [])];

foreach ($reaching as $file) {
    $code = (string) file_get_contents($file);
    preg_match_all("/'#__(alfa_skus|alfa_shipments|alfa_payments|alfa_inventory_[a-z_]+)'/", $code, $found);
    $tables = $found[1];

    if (str_contains($code, '->methodTable()')) {
        foreach (MethodKind::cases() as $kind) {
            $tables[] = substr($kind->methodTable(), \strlen('#__'));
        }
    }

    foreach ($tables as $table) {
        $beyond[str_starts_with($table, 'alfa_inventory_') ? 'alfa_inventory_' : $table][$table] = true;
    }
}

$beyond = array_map(static fn (array $tables): array => array_keys($tables), $beyond);
$reached = array_merge(...array_values($beyond));
$check('[HC2] ★ the SKU index, the shipping and the payment methods and every inventory table a product save reaches are held (' . \count($beyond['alfa_inventory_']) . ' inventory tables named)', [
    array_map(static fn (array $tables): bool => $tables !== [], $beyond),
    array_values(array_diff($reached, HeldCatalogue::tables(listed: array_map(static fn (string $t): string => 'jos_' . $t, $reached), prefix: 'jos_'))),
], [['alfa_skus' => true, 'alfa_shipments' => true, 'alfa_payments' => true, 'alfa_inventory_' => true], []]);
$check('[HC2] holding the catalogue holds the group sets, the price contexts and the index with it', array_values(array_diff(
    ['alfa_price_group_sets', 'alfa_price_contexts', 'alfa_items_price_index', 'alfa_items_price_index_discounts'],
    ProcessSeam::copies(HeldCatalogue::tables(listed: ['jos_alfa_items', 'jos_alfa_items_prices'], prefix: 'jos_')),
)), []);

// ── HC4 ─────────────────────────────────────────────────────────────────────
echo "HC4 on a run\n";
// The run this process is on, as IsolatedRun keeps a site's run, for this arm alone; its tables in SQLite in memory.
$onRun = (static function (): array {
    $state = new ReflectionProperty(IsolatedRun::class, 'run');
    $state->setValue(null, ['prefix' => 'zhc_', 'site' => 'zhs_', 'log' => sys_get_temp_dir()]);
    $memory = new IsolatedSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'zhc_']);

    try {
        foreach ([
            'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `type` TEXT, `folder` TEXT, `element` TEXT, `enabled` INTEGER)',
            "INSERT INTO `#__extensions` (`type`, `folder`, `element`, `enabled`) VALUES ('plugin', 'alfa-fields', 'hc', 1), ('plugin', 'alfa-fields', 'hcoff', 0), ('plugin', 'system', 'hc', 1)",
            'CREATE TABLE `#__alfa_items` (`id` INTEGER PRIMARY KEY, `state` INTEGER)',
            'INSERT INTO `#__alfa_items` (`id`, `state`) VALUES (1, 1)',
            'CREATE TABLE `#__alfa_items_prices` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__alfa_categories` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__plg_alfa_fields_hc_values` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__plg_alfa_fields_hcoff` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__plg_system_hc` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__alfa_orders` (`id` INTEGER PRIMARY KEY)',
        ] as $statement) {
            $memory->setQuery($statement)->execute();
        }

        $named = HeldCatalogue::engage($memory);
        $memory->setQuery('INSERT INTO `#__alfa_items` (`id`, `state`) VALUES (2, 0)')->execute();

        return [
            'named' => $named,
            'held' => array_values(array_filter($named, static fn (string $table): bool => ProcessSeam::holds($table))),
            'rows' => array_map('intval', $memory->setQuery('SELECT `id` FROM `#__alfa_items` ORDER BY `id`')->loadColumn() ?: []),
        ];
    } catch (\Throwable $e) {
        return ['error' => $e::class . ': ' . mb_substr($e->getMessage(), 0, 240)];
    } finally {
        $state->setValue(null, null);
    }
})();
$check('[HC4] ★ on a run: the run\'s tables of the catalogue named, an enabled plugin\'s of Alfa\'s groups among them and not a disabled one\'s or another group\'s, none held in a copy, and a write reaches the run\'s own table beside the row the run laid', $onRun, [
    'named' => ['alfa_categories', 'alfa_items', 'alfa_items_prices', 'plg_alfa_fields_hc_values'],
    'held' => [],
    'rows' => [1, 2],
]);

// ── HC3 ─────────────────────────────────────────────────────────────────────
if (!$installed) {
    echo "  SKIP [HC3] a sealed save through the product's model needs a site: run the installed copy\n";
} else {
    echo "HC3 a sealed save through the product's model\n";
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(Session::class, 'session.cli')
        ->alias(SessionInterface::class, 'session.cli');
    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
    Factory::$application = $app;
    $app->loadLanguage();
    $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
    $app->createExtensionNamespaceMap();
    MailOff::engage();
    \defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
    \defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
    \defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

    $db = $container->get('DatabaseDriver');
    $p = $db->getPrefix();
    $oracle = BackgroundTables::second();
    $census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
    $before = $census();
    $held = HeldCatalogue::engage($db);
    // The run's Super User, in the copies the kit holds: OwnShop makes it there only under the seal (build 88, refused
    // unsealed), and the work below seals itself where it says.
    ProcessSeam::seal();

    try {
        $operatorId = OwnShop::superUser($db, 'held-catalogue');
    } finally {
        ProcessSeam::unseal();
    }

    $app->loadIdentity(new User($operatorId));
    $run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
    // The run's own shipping method, in the copies (OwnMethods holds the methods' names and scopes with them).
    [, $carrier] = OwnMethods::engage(
        $db,
        payment: ['type' => 'standard', 'name' => 'HC payment ' . $run, 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
        shipment: ['type' => 'standard', 'name' => 'HC carrier ' . $run, 'params' => OwnMethods::charging('5.00')],
    );
    $tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
    $done = ['error' => 'not run'];
    ProcessSeam::seal();

    try {
        $factory = $app->bootComponent('com_alfa')->getMVCFactory();
        $now = gmdate('Y-m-d H:i:s');
        // A category and a manufacturer of the run's own, by SQL in the copies, named in every language.
        $record = static function (string $base, string $langKey, array $row) use ($db, $run): int {
            $row = (object) $row;
            $db->insertObject('#__' . $base, $row, 'id');

            foreach (ProcessSeam::languageTables($db, $base) as $table => $columns) {
                $name = (object) [$langKey => (int) $row->id, 'name' => 'HC ' . $base . ' ' . $run];

                if (\in_array('alias', $columns, true)) {
                    $name->alias = 'hc-' . $run . '-' . (int) $row->id;
                }

                $db->insertObject('#__' . $table, $name);
            }

            return (int) $row->id;
        };
        $category = $record('alfa_categories', 'id_category', ['parent_id' => 0, 'state' => 1, 'modified' => $now]);
        $manufacturer = $record('alfa_manufacturers', 'id_manufacturer', ['state' => 1, 'modified' => $now]);
        $itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
        $hook = new \ReflectionMethod($itemController, 'preSaveHook');

        /** A product saved as the item screen saves it: the form's validation, the controller's hook, the model's save. */
        $save = static function (array $data) use ($app, $factory, $itemController, $hook): array {
            $itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
            $app->getInput()->post->set('jform', $data);
            $form = $itemModel->getForm($data, false);
            $valid = $form ? $itemModel->validate($form, $data) : false;
            $valid = $valid === false ? false : $hook->invoke($itemController, $itemModel, $valid);
            $saved = $valid !== false && $itemModel->save($valid);

            // What the save said beside its result: a stock refusal is a warning of a saved product.
            foreach ($app->getMessageQueue(true) as $message) {
                if (\in_array($message['type'] ?? '', ['error', 'warning'], true)) {
                    echo '  note [HC3] the save said: ' . strip_tags((string) $message['message']) . "\n";
                }
            }

            return [$saved ? 'saved' : 'refused: ' . implode(' ', array_map('strval', $itemModel->getErrors())), (int) $itemModel->getState('item.id')];
        };
        $price = [
            'id' => 0, 'value' => '10.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
            'publish_up' => '', 'publish_down' => '',
        ];
        $data = [
            'id' => 0, 'state' => 1, 'featured' => '0', 'sku' => 'HC-' . strtoupper($run) . '-A', 'id_category_default' => $category,
            'categories' => [$category], 'manufacturers' => [$manufacturer], 'manage_stock' => '0',
            'shipments_scope' => 'only', 'shipments' => [$carrier], 'prices' => [$price],
        ];

        foreach ($tags as $langTag) {
            $key = MultilingualHelper::normaliseTag(tag: (string) $langTag);
            $data['name_' . $key] = 'HC product ' . $run;
            $data['alias_' . $key] = 'hc-product-' . $run . '-' . $key;
        }

        $skus = static fn (int $itemId): array => $db->setQuery("SELECT sku FROM `{$p}alfa_skus` WHERE item_id = {$itemId} ORDER BY sku")->loadColumn() ?: [];

        // The product, untracked, with the run's carrier: the SKU index written, the carrier read under its lock.
        [$saved, $itemId] = $save($data);
        $created = $skus($itemId);
        $featured = $itemId > 0 && $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->featured(pks: [$itemId], value: 1);

        // Saved again: another SKU, and its stock tracked from an opening figure of 3 at the default location. The
        // figures are posted as the item screen posts them when tracking is switched on: the plain figure where the
        // shop stocks one location, else one for every location the screen lists (the default first), 3 at the
        // default and 0 at the others.
        $priceId = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items_prices` WHERE item_id = {$itemId} ORDER BY id", 0, 1)->loadResult();
        $locations = array_map('intval', array_column((new InventoryAvailabilityService())->locationBreakdown(itemId: $itemId), 'location_id'));
        $opening = \count($locations) > 1
            ? ['inventory_stock' => array_combine($locations, array_map(static fn (int $at): string => $at === 0 ? '3' : '0', array_keys($locations)))]
            : ['stock' => '3'];
        [$changed] = $save(['id' => $itemId, 'featured' => '1', 'sku' => 'HC-' . strtoupper($run) . '-B', 'manage_stock' => '1', 'prices' => [['id' => $priceId] + $price]] + $opening + $data);
        $done = [
            'saved' => [$saved, $changed],
            'featured' => $featured,
            'flag' => (int) $db->setQuery("SELECT featured FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadResult(),
            'priced' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_prices` WHERE item_id = {$itemId}")->loadResult(),
            'skus' => [$created, $skus($itemId)],
            'carriers' => array_map('intval', $db->setQuery("SELECT shipment_id FROM `{$p}alfa_items_shipments` WHERE item_id = {$itemId} AND combination_id = 0")->loadColumn() ?: []),
            'stock' => [
                (int) $db->setQuery("SELECT manage_stock FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadResult(),
                (float) $db->setQuery("SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$itemId}")->loadResult(),
            ],
            'shop' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadResult(),
        ];
    } catch (\Throwable $e) {
        $done = ['error' => $e::class . ': ' . $e->getMessage()];
    } finally {
        ProcessSeam::unseal();
    }

    echo 'held: ' . \count($held) . " tables of the catalogue\n";
    $code = 'HC-' . strtoupper($run);
    $check('[HC3] ★ sealed, the product saved through the item screen\'s model with its price, a category, a manufacturer and a carrier of the run\'s own, featured from the list, then saved again with another SKU and its stock tracked from an opening figure: each runs, in the copies alone', $done, [
        'saved' => ['saved', 'saved'], 'featured' => true, 'flag' => 1, 'priced' => 1,
        // The SKU index: the first SKU written, then replaced by the second (SkuIndex::keep(), alfa_skus held).
        'skus' => [[$code . '-A'], [$code . '-B']],
        // The run's carrier, named under its shared lock (ItemMethods, alfa_shipments held by OwnMethods and the kit).
        'carriers' => [$carrier],
        // Tracking switched on, the opening figure at the default location (the inventory's tables held).
        'stock' => [1, 3.0],
        'shop' => 0,
    ]);
    // A table the kit does not hold is refused under the seal and named here: dropping the SKU index or the inventory's
    // family from the kit turns this check red (a refused stock switch still saves the product, with a warning); the
    // shipping methods are held by OwnMethods as well, so their lock is proven here and their place in the kit by HC1
    // and HC2.
    $check('[HC3] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
    $counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
    BackgroundTables::say(judged: $counted, arm: 'HC3');
    $check('[HC3] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of the run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
}

echo "\nheld catalogue: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

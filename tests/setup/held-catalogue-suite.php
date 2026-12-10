<?php

/**
 * A SUITE SAVES CATALOGUE RECORDS THROUGH THE PRODUCT'S MODELS IN ITS OWN COPIES OF THE CATALOGUE.
 * tests/harness/HeldCatalogue.php holds the catalogue's tables, and what a model's save writes beside them, in this
 * process's copies (ProcessSeam): suites saved products, categories and manufacturers inside a transaction rolled back
 * after, and the shop's own tables held the run's rows and their locks while it ran.
 *   [HC1] ★ from a site's listing it holds every table of a family (the products and every table named after them, the
 *         variants, options and field values, the categories, the manufacturers and the labels with theirs, the media,
 *         the search tables) and Joomla's action log, of the site's prefix alone, and nothing else
 *   [HC2] ★ every catalogue table the product's code names is of a family, and holding the catalogue holds what the
 *         shop derives from its prices: the group sets, the price contexts and the index
 *   [HC3] ★ on a site, sealed: a product saved through the item screen's model with a price, a category and a
 *         manufacturer of the run's own, then featured from the list, runs; untouched() counts nothing, every table of
 *         the shop holds the rows it held, and the shop's products table never holds the run's product
 *
 * HC1 and HC2 read the code and a listing; HC3 runs only on a site (the installed copy) and SKIPs in the repository.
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
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $repository . '/administrator/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $repository . '/site/src');
}

require_once \dirname(__DIR__) . '/harness/CliSessionRow.php';
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/HeldCatalogue.php';
require_once \dirname(__DIR__) . '/harness/OwnShop.php';
require_once \dirname(__DIR__) . '/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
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
    'jos_alfa_manufacturers', 'jos_alfa_manufacturers_el_gr', 'jos_alfa_labels', 'jos_alfa_labels_en_gb', 'jos_alfa_media',
    'jos_alfa_search_words', 'jos_action_logs',
    // Not the catalogue's: another record that begins alike, the orders, the rules, the customers' details, Joomla's.
    'jos_alfa_itemsx', 'jos_alfa_categoriesx', 'jos_alfa_order_items', 'jos_alfa_discounts', 'jos_alfa_tax_items', 'jos_alfa_user_info',
    'jos_users', 'jos_action_logs_users', 'jos_alfa_mediax',
    // Another site's tables in the same database.
    'abc_alfa_items', 'abc_action_logs',
];
$check('[HC1] ★ every table of a family and Joomla\'s action log, of the site\'s prefix alone, sorted; nothing else', HeldCatalogue::tables(listed: $listing, prefix: 'jos_'), [
    'action_logs', 'alfa_categories', 'alfa_categories_en_gb', 'alfa_categories_users', 'alfa_item_combinations', 'alfa_item_combinations_en_gb',
    'alfa_item_field_values', 'alfa_item_labels', 'alfa_item_option_values', 'alfa_items', 'alfa_items_categories', 'alfa_items_el_gr',
    'alfa_items_en_gb', 'alfa_items_price_index', 'alfa_items_prices', 'alfa_labels', 'alfa_labels_en_gb', 'alfa_manufacturers',
    'alfa_manufacturers_el_gr', 'alfa_media', 'alfa_search_words',
]);

// ── HC2 ─────────────────────────────────────────────────────────────────────
echo "HC2 every catalogue table the code names, and what the shop derives\n";
$named = [];
$component = $installed ? \dirname(__DIR__, 2) : $repository;
$sources = $installed
    ? [$component . '/src', JPATH_SITE . '/components/com_alfa/src']
    : [$repository . '/administrator/src', $repository . '/site/src'];

foreach ($sources as $source) {
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all("/'#__((?:alfa_items|alfa_item_|alfa_categor|alfa_manufactur|alfa_label|alfa_media|alfa_search_)[a-z0-9_]*)'/", (string) file_get_contents($file->getPathname()), $found);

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
$check('[HC2] holding the catalogue holds the group sets, the price contexts and the index with it', array_values(array_diff(
    ['alfa_price_group_sets', 'alfa_price_contexts', 'alfa_items_price_index', 'alfa_items_price_index_discounts'],
    ProcessSeam::copies(HeldCatalogue::tables(listed: ['jos_alfa_items', 'jos_alfa_items_prices'], prefix: 'jos_')),
)), []);

// ── HC3 ─────────────────────────────────────────────────────────────────────
if (!$installed) {
    echo "  SKIP [HC3] a sealed save through the product's model needs a site: run the installed copy\n";
} else {
    echo "HC3 a sealed save through the product's model\n";
    CliSessionRow::watch();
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
    // The run's Super User first: it is written in the shop's tables, before the seal.
    $operatorId = OwnShop::superUser($db, 'held-catalogue');
    $before = $census();
    $app->loadIdentity(new User($operatorId));
    $held = HeldCatalogue::engage($db);
    $run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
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
        $itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
        $itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
        $hook = new \ReflectionMethod($itemController, 'preSaveHook');
        $data = [
            'id' => 0, 'state' => 1, 'featured' => '0', 'sku' => 'HC-' . strtoupper($run), 'id_category_default' => $category,
            'categories' => [$category], 'manufacturers' => [$manufacturer], 'manage_stock' => '0',
            'prices' => [[
                'id' => 0, 'value' => '10.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
                'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
                'publish_up' => '', 'publish_down' => '',
            ]],
        ];

        foreach ($tags as $langTag) {
            $key = MultilingualHelper::normaliseTag(tag: (string) $langTag);
            $data['name_' . $key] = 'HC product ' . $run;
            $data['alias_' . $key] = 'hc-product-' . $run . '-' . $key;
        }

        // Saved as the item screen saves it: the form's validation, the controller's hook, the model's save.
        $app->getInput()->post->set('jform', $data);
        $form = $itemModel->getForm($data, false);
        $valid = $form ? $itemModel->validate($form, $data) : false;
        $valid = $valid === false ? false : $hook->invoke($itemController, $itemModel, $valid);
        $saved = $valid !== false && $itemModel->save($valid);
        $itemId = (int) $itemModel->getState('item.id');
        $featured = $itemId > 0 && $factory->createModel('Item', 'Administrator', ['ignore_request' => true])->featured(pks: [$itemId], value: 1);
        $done = [
            'saved' => $saved ? 'saved' : 'refused: ' . implode(' ', array_map('strval', $itemModel->getErrors())),
            'featured' => $featured,
            'flag' => (int) $db->setQuery("SELECT featured FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadResult(),
            'priced' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_prices` WHERE item_id = {$itemId}")->loadResult(),
            'shop' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadResult(),
        ];
    } catch (\Throwable $e) {
        $done = ['error' => $e::class . ': ' . $e->getMessage()];
    } finally {
        ProcessSeam::unseal();
    }

    echo 'held: ' . \count($held) . " tables of the catalogue\n";
    $check('[HC3] ★ sealed, the product saved through the item screen\'s model with its price, a category and a manufacturer of the run\'s own, then featured from the list: each runs, in the copies alone', $done, [
        'saved' => 'saved', 'featured' => true, 'flag' => 1, 'priced' => 1, 'shop' => 0,
    ]);
    $check('[HC3] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
    $counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
    BackgroundTables::say(judged: $counted, arm: 'HC3');
    $check('[HC3] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of the run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
}

echo "\nheld catalogue: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

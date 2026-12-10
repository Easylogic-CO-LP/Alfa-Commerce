<?php

/**
 * A PRODUCT'S STOCK, PRICES AND IMAGES ARE WRITTEN AND READ OVER REST AS THE 2.3.0 CHANGELOG SAYS. Each arm names
 * the entries it proves in their own words, in short.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own, mail off in that process
 * (MailOff). A request in another process reads only what is committed, so the fixtures are committed rows of the
 * run's own: five copies of a shop product without combinations (OwnProduct): one that tracks stock and holds none
 * (stock written by the units at a location of the run's own), one that tracks no stock (its prices and its image
 * written), one in the trash holding stock at the run's location, and two whose stock figures are empty (one tracking
 * stock, one not). The image is fetched by the shop from its own public address (Uri::root(): the configuration's
 * live_site, else https://alfa.demosites.gr/, the demo's), a picture the package ships; every file and thumbnail the
 * fetch stored is removed after. The
 * shop's own products and locations are only read. Everything is removed by id on every exit path, with what the shop
 * derives from it: the products' search words and price index rows (OwnProduct::cleanup()), the delayed run of the
 * shop's checks their saves owed (DelayedRuns), and the lines the API's writes left in Joomla's action log, which go
 * with the run's user (ApiCall::close()). Every table is counted again after, and every inventory table must read as
 * it did.
 *
 * THE QUEUE. The singles and jobs the run's requests queued in the shop's queue are the run's, in any state: the
 * shop's runner may run them on the run's rows, and they go with the run's user (ApiCall::close()). The end arm reads
 * that none is left, and a job of the run's user left behind for a moment turns it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [IU0]  the fixtures were made
 *   [IU1]  ★ a product that tracks stock and holds none reads stock 0 and available_quantity 0, not null; one that
 *          tracks no stock and holds none reads null
 *   [IU2]  ★ (changelog: stock in a shape the product does not take answers 422) stock as an object or a list,
 *          inventory_stock as a list or a single value or keyed by anything but the shop's location ids, answers 422
 *          naming the shape, on an update and on a create; nothing is written
 *   [IU3]  ★ (changelog: prices_state on a product's read) the read carries prices_state (32 hexadecimal digits); an
 *          update with the prices and the state read is written; the same state sent after the prices changed is
 *          refused 409 with the changelog's sentence and nothing of it saved; prices_state on a create, without prices,
 *          or in another shape 422
 *   [IU4]  ★ PATCH v1/alfa/items/units answers each unit on its own, in the request's order: 200 with prices_state,
 *          stock and available_quantity for each unit written (stock at a location, prices with the state read), the
 *          status and the pointer for each refused (a unit named twice, a product not current, a product that does not
 *          exist, an id that is not one, a key a unit does not take, a unit not an object); the units written are
 *          written
 *   [IU5]  ★ (changelog: PATCH v1/alfa/items/units) a unit's stale prices_state 409 at /units/0/prices_state, nothing
 *          of it saved; stock with inventory_stock 422; a body that is not a list of 1 to 100 units (none, an empty
 *          list, an object, 101 units, a key beside units) refused 422 whole, nothing written
 *   [IU6]  ★ (changelog: the products whose stock or prices changed since a time) a stock move marks
 *          commerce_changed_at and leaves modified as it was; the read and the list carry commerce_changed_at;
 *          filter[changed_since] lists the products changed at or after the bound (UTC without a zone, its own zone
 *          with one) and leaves the others out; a bound that is not a date 400
 *   [IU7]  ★ GET v1/alfa/stockprices lists the run's rows (one per product without combinations, a trashed one left
 *          out) with sku, gtin, state, the stock figures and the selling price gross and net; page[after] from
 *          links.next continues after the last row, each row once; page[limit] up to 1,000, 1,001 400; a key that is
 *          not one 400; filter[changed_since] keeps the products changed since
 *   [IU8]  ★ (changelog: deleting from the trash a product that holds stock answers 409) DELETE from the trash of a
 *          product holding stock answers 409 with the reason (the shop's sentence naming the product and its stock),
 *          not 500; the product stays
 *   [IU9]  ★ (changelog: a product's image given by its address) a media row {"type": "image", "url": ...} is fetched
 *          and stored as an upload is (the catalogue folder, a thumbnail, the dominant colour), the row keeping the
 *          address (source_url) and its hash; the same address again is not fetched again; an address the shop may not
 *          fetch answers 422 at its pointer with the product's id in meta.id, the product saved with everything else
 *          the request sent
 *   [IU10] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *          held, counted on a second connection, no table of the run is left, and no search word of the run's
 *          products is there; no line of the run's user is left in the action log, no job it queued, no price index
 *          row of the run's products, which the count leaves out; no file
 *          the fetch stored is left; every inventory table reads as it did; no delayed run of the shop's checks the
 *          run's writes owed is left; a search word of the run's product and a line of the run's user, each left behind
 *          for a moment, turn it red
 *
 * Not proved here: the permissions the routes ask (Items: Edit for the units, Items: View for the list): the run's
 * user is a Super User.
 *
 * Run from the site root: cd <docroot> && php administrator/components/com_alfa/tests/api/items-units-rest-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

// The site's public address, the one Uri::root() gives this process when the configuration names no live_site: the
// image the shop fetches is asked at it, and the shop fetches only from a host whose addresses are public. The request
// path is the site's root, so the address is the site's and not its administrator's.
$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetch;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressGuard;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

MailOff::engage();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// Joomla's own words, as the administrator loads them when it starts (CMSApplication::loadLibraryLanguage()).
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
// The census's own connection: the real tables, what is committed, never a copy this process holds.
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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

echo "A product's stock, prices and images over REST\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
// When the run began: a committed write of the run's (a product's stock, its prices) can owe the shop's checks a
// delayed run that no id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);
$run = 'IU' . strtoupper(bin2hex(random_bytes(3)));
$logSince = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
$languages = array_map(static fn (string $one): string => MultilingualHelper::normaliseTag(tag: $one), MultilingualHelper::getLanguageTags());
$itemTexts = array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_items\\_%'")->loadColumn() ?: [], static function (string $one) use ($db): bool {
    return preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $one) === 1 && \in_array('id_item', $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($one))->loadColumn() ?: [], true);
}));

// The image the shop fetches: a picture the package ships, at the site's own address.
$saveFolder = trim((string) ComponentHelper::getParams('com_alfa')->get('media_save_location', 'images/commerce'), '/');
$imageUrl = rtrim(Uri::root(), '/') . '/media/com_alfa/images/placeholders/no-image.webp';
/** The files of the save folder named like the fetched picture: the fetch stores its file and thumbnail there. */
$pictureFiles = static function () use ($saveFolder): array {
    $folder = JPATH_ROOT . '/' . $saveFolder;
    $out = [];

    if (!is_dir($folder)) {
        return [];
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && str_starts_with($file->getFilename(), 'no-image')) {
            $out[] = $file->getPathname();
        }
    }

    sort($out);

    return $out;
};
$picturesBefore = $pictureFiles();

$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};

// The tables that hold a product's own rows by item_id beyond OwnProduct's, as this site has them: what a product's
// save over REST writes beside its row.
$itemTables = array_values(array_filter(
    ['alfa_skus', 'alfa_items_shipments', 'alfa_item_field_overrides', 'alfa_item_combination_field_params', 'alfa_item_sections', 'alfa_item_labels',
        'alfa_item_downloads', 'alfa_items_links', 'alfa_items_categories', 'alfa_items_prices', 'alfa_items_manufacturers', 'alfa_items_usergroups', 'alfa_items_users',
        'alfa_items_price_index', 'alfa_items_price_index_discounts', 'alfa_item_info_values', 'alfa_item_option_values', 'alfa_item_field_value_index'],
    static fn (string $table): bool => \in_array('item_id', $db->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== null
        ? ($db->setQuery("SHOW COLUMNS FROM `{$p}{$table}`")->loadColumn() ?: []) : [], true),
));

// The run's rows, removed by id on every exit path.
$owned = ['items' => []];
// The run's products, kept past the teardown (which empties $owned): [IU10] reads what is left of them.
$runItems = [];
$teardown = static function () use (&$owned, $db, $p, $itemTables, $itemTexts, $run, $saveFolder, $pictureFiles, $picturesBefore, $logSince, $since, $api): void {
    // The run's products: OwnProduct's, and any a refused create made all the same (its sku names the run).
    $strays = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_items` WHERE sku LIKE " . $db->quote($run . '-%'))->loadColumn() ?: []);
    $items = array_values(array_unique(array_filter(array_merge(array_map('intval', $owned['items']), $strays))));

    if ($items !== []) {
        $list = implode(',', $items);

        // The pictures the fetch stored for them: each file and thumbnail their media rows name in the save folder.
        foreach ($db->setQuery("SELECT path, thumbnail FROM `{$p}alfa_media` WHERE origin = 'item' AND item_id IN ({$list})")->loadObjectList() ?: [] as $media) {
            foreach ([(string) $media->path, (string) $media->thumbnail] as $file) {
                $file = ltrim($file, '/');

                if ($file !== '' && str_starts_with($file, $saveFolder . '/') && is_file(JPATH_ROOT . '/' . $file)) {
                    @unlink(JPATH_ROOT . '/' . $file);
                }
            }
        }

        $db->setQuery("DELETE FROM `{$p}alfa_media` WHERE origin = 'item' AND item_id IN ({$list})")->execute();

        foreach ($itemTables as $table) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$list})")->execute();
        }

        // A stock write of the units records its operation by the product (catalog_edit): the run's products' are
        // the run's.
        $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'catalog_edit' AND source_id IN ({$list})")->execute();

        if ($strays !== []) {
            $in = implode(',', $strays);

            foreach (['alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_stock', 'alfa_item_combinations'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$in})")->execute();
            }

            foreach ($itemTexts as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item IN ({$in})")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id IN ({$in})")->execute();
        }

        // What the API's writes wrote to Joomla's action log as the run's user.
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND user_id = " . (int) $api->userId
            . ' AND log_date >= ' . $db->quote($logSince))->execute();
    }

    // Any other file the fetch left beside them (a copy a media plugin made): every picture file new since the run began.
    foreach (array_diff($pictureFiles(), $picturesBefore) as $left) {
        @unlink($left);
    }

    // The run's products' own rows, their stock ledger, their location and the search terms, last of the products.
    OwnProduct::cleanup(db: $db);
    $owned['items'] = [];

    // Last, after every write above: the delayed runs of the shop's checks the run's writes owed and that have not
    // started.
    DelayedRuns::withdraw(db: $db, since: $since);
};
register_shutdown_function($teardown);

$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
$title = static fn (array $answer): string => ApiCall::errorTitle($answer);
$count = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();
// A key's value as the answer carries it: null when it is there as null, 'absent' when the answer leaves it out.
$keyed = static fn (array $values, string $key): mixed => \array_key_exists($key, $values) ? $values[$key] : 'absent';
$asFigure = static fn (mixed $value): mixed => $value === null || $value === 'absent' ? $value : round((float) $value, 4);
$stockRows = static fn (int $item): int => $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item}");
// What a product holds over all its stock records.
$held = static fn (int $item): float => round((float) $oracle->setQuery("SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$item}")->loadResult(), 4);
$priceValues = static fn (int $item): array => array_map(static fn ($value): float => round((float) $value, 2), $oracle->setQuery(
    "SELECT value FROM `{$p}alfa_items_prices` WHERE item_id = {$item} ORDER BY id",
)->loadColumn() ?: []);
$itemColumn = static fn (int $item, string $column): string => (string) $oracle->setQuery('SELECT ' . $oracle->quoteName($column) . " FROM `{$p}alfa_items` WHERE id = {$item}")->loadResult();

/**
 * A key's sentence in each language the site has the component's words in: a request answers in the language its own
 * application loads, so a refusal is matched against every one.
 */
$sentences = static function (string $key): array {
    $out = [];

    foreach (array_merge(glob(JPATH_ADMINISTRATOR . '/language/*/com_alfa.ini') ?: [], glob(JPATH_ADMINISTRATOR . '/components/com_alfa/language/*/com_alfa.ini') ?: []) as $file) {
        $strings = LanguageHelper::parseIniFile($file);

        if (isset($strings[$key])) {
            $out[] = (string) $strings[$key];
        }
    }

    return array_values(array_unique($out));
};
/** Whether a text says the key's sentence in one of the site's languages, with these values. */
$says = static function (string $text, string $key, array $values) use ($sentences): bool {
    foreach ($sentences($key) as $sentence) {
        try {
            if (str_contains($text, vsprintf($sentence, $values))) {
                return true;
            }
        } catch (\ValueError) {
            continue;
        }
    }

    return false;
};
/** The answers of a units request, each as its row's attributes. */
$units = static fn (array $answer): array => array_map(static fn (array $row): array => (array) ($row['attributes'] ?? []), (array) ($answer['json']['data'] ?? []));
/** The run's rows of the stock and price list from a key on, keyed by their own key. */
$stockprices = static function (string $query) use ($ask): array {
    $answer = $ask('GET', 'v1/alfa/stockprices?' . $query);
    $rows = [];

    foreach ((array) ($answer['json']['data'] ?? []) as $row) {
        $rows[(string) ($row['id'] ?? '')] = (array) ($row['attributes'] ?? []);
    }

    return [$answer, $rows];
};

try {
    $defaultCurrency = (int) Currency::getDefault()->getId();
    $currencyCode = (string) Currency::getDefault()->getCode();
    // The shop product the copies are made of: the first published, priced one without combinations or options. It
    // is only read.
    $shopProduct = (int) $db->setQuery(
        "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1"
        . " AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id)"
        . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_item_combinations` c WHERE c.item_id = i.id)"
        . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_item_option_values` o WHERE o.item_id = i.id) ORDER BY i.id",
        0,
        1,
    )->loadResult();

    if ($shopProduct <= 0) {
        throw new RuntimeException('the shop has no published, priced product without combinations or options to copy');
    }

    $quiet = ['low_stock_notify' => 0];
    // Tracks stock and holds none: the units write its stock at the run's location.
    $tracked = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run, columns: $quiet + ['manage_stock' => 1]);
    // Tracks no stock: its prices and its image are written.
    $priced = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run, columns: $quiet);
    // Holds stock at a location OwnProduct makes for it, then goes to the trash as the list's Trash puts it there.
    $trashed = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run, stock: 3.0, columns: $quiet);
    $db->setQuery("UPDATE `{$p}alfa_items` SET state = -2 WHERE id = {$trashed}")->execute();
    // Figures empty, as a product created with stock 0 holds them: one tracking stock, one not.
    $emptyTracked = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run, columns: $quiet + ['manage_stock' => 1, 'stock' => null, 'available_quantity' => null]);
    $emptyUntracked = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run, columns: $quiet + ['manage_stock' => 0, 'stock' => null, 'available_quantity' => null]);
    $owned['items'] = [$tracked, $priced, $trashed, $emptyTracked, $emptyUntracked];
    $runItems = $owned['items'];
    $location = OwnProduct::location(db: $db, tag: $run);
    $ghostLocation = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_inventory_locations`")->loadResult();
    $ghostItem = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_items`")->loadResult();
    $price = static fn (string $value): array => [['id' => 0, 'value' => $value, 'currency_id' => $defaultCurrency, 'quantity_start' => 1]];
    $named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
    check('[IU0] the fixtures: five products of the run\'s own, one in the trash holding stock, a location of the run\'s own', [
        $tracked > 0 && $priced > 0 && $trashed > 0 && $emptyTracked > 0 && $emptyUntracked > 0, $itemColumn($trashed, 'state'), $held($trashed), $location > 0,
    ], [true, '-2', 3.0, true]);

    // [IU1] The stock a product with no stock record reads.
    $emptyRead = $attributes($ask('GET', 'v1/alfa/items/' . $emptyTracked));
    $untrackedRead = $attributes($ask('GET', 'v1/alfa/items/' . $emptyUntracked));
    check('[IU1] ★ a product that tracks stock and holds none reads stock 0 and available_quantity 0, not null; one that tracks no stock reads null', [
        $asFigure($keyed($emptyRead, 'stock')), $asFigure($keyed($emptyRead, 'available_quantity')), $keyed($untrackedRead, 'stock'), $keyed($untrackedRead, 'available_quantity'),
    ], [0.0, 0.0, null, null]);

    // [IU2] Stock in shapes a product does not take.
    $modified = $itemColumn($tracked, 'modified');
    $shapes = [
        'stock as an object' => [['stock' => ['a' => '1']], 'stock: '],
        'stock as a list' => [['stock' => ['1', '2']], 'stock: '],
        'inventory_stock as a list' => [['inventory_stock' => ['1']], 'inventory_stock: '],
        'inventory_stock as a single value' => [['inventory_stock' => '5'], 'inventory_stock: '],
        'inventory_stock keyed by a word' => [['inventory_stock' => ['main' => '1']], 'inventory_stock.main '],
        'inventory_stock keyed by no location' => [['inventory_stock' => [(string) $ghostLocation => '1']], 'inventory_stock.' . $ghostLocation . ' '],
    ];
    $got = [];

    foreach ($shapes as $what => [$body, $lead]) {
        $answer = $ask('PATCH', 'v1/alfa/items/' . $tracked, $body);
        $got[$what] = [$answer['status'], str_starts_with($title($answer), $lead)];
    }

    $created = $ask('POST', 'v1/alfa/items', $named($run . ' shape') + ['sku' => $run . '-shape', 'state' => 0, 'stock' => ['a' => '1']]);
    check('[IU2] ★ (changelog: stock in a shape the product does not take answers 422) stock and inventory_stock in a shape the product does not take answer 422 naming the shape; nothing written', [
        $got, $created['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE sku = " . $oracle->quote($run . '-shape')), $stockRows($tracked), $itemColumn($tracked, 'modified'),
    ], [array_fill_keys(array_keys($shapes), [422, true]), 422, 0, 0, $modified]);

    // [IU3] The state of the product's prices.
    $route = 'v1/alfa/items/' . $priced;
    $state0 = (string) ($attributes($ask('GET', $route))['prices_state'] ?? '');
    $written = $ask('PATCH', $route, ['prices' => $price('17.30'), 'prices_state' => $state0]);
    $state1 = (string) ($attributes($ask('GET', $route))['prices_state'] ?? '');
    $stale = $ask('PATCH', $route, ['prices' => $price('18.40'), 'prices_state' => $state0]);
    check('[IU3] ★ (changelog: prices_state on a product\'s read) the read carries prices_state; prices sent with the state read are written; the same state after they changed 409 with the sentence, nothing saved', [
        preg_match('/^[0-9a-f]{32}$/D', $state0), $written['status'], $state1 !== $state0 && preg_match('/^[0-9a-f]{32}$/D', $state1) === 1, $stale['status'], $title($stale),
        $priceValues($priced), (string) ($attributes($ask('GET', $route))['prices_state'] ?? ''),
    ], [1, 200, true, 409, 'prices: the product\'s prices changed since you read them (prices_state). Read it again. Nothing was saved.', [17.3], $state1]);

    $stateRefusals = [
        'on a create' => $ask('POST', 'v1/alfa/items', $named($run . ' state') + ['sku' => $run . '-state', 'state' => 0, 'prices' => $price('5.00'), 'prices_state' => $state1]),
        'without prices' => $ask('PATCH', $route, ['prices_state' => $state1]),
        'in another shape' => $ask('PATCH', $route, ['prices' => $price('19.50'), 'prices_state' => 'not-a-state']),
    ];
    check('[IU3] ★ (changelog: prices_state on a product\'s read) prices_state on a create, without prices, or in another shape 422 at prices_state; nothing saved', [
        array_map(static fn (array $answer): array => [$answer['status'], str_starts_with($title($answer), 'prices_state: ')], $stateRefusals),
        $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE sku = " . $oracle->quote($run . '-state')), $priceValues($priced),
    ], [array_fill_keys(array_keys($stateRefusals), [422, true]), 0, [17.3]]);

    // [IU4] Units in one request: two written, the rest refused one by one.
    $batch = $ask('PATCH', 'v1/alfa/items/units', ['units' => [
        ['item_id' => $tracked, 'inventory_stock' => [(string) $location => '4']],
        ['item_id' => $priced, 'prices' => $price('12.00'), 'prices_state' => $state1],
        ['item_id' => $priced, 'stock' => '1'],
        ['item_id' => $trashed, 'inventory_stock' => [(string) $location => '1']],
        ['item_id' => $ghostItem, 'stock' => '1'],
        ['item_id' => 'abc', 'stock' => '1'],
        ['item_id' => $ghostItem + 1, 'colour' => 'red'],
        ['1', '2'],
    ]]);
    $answers = $units($batch);
    $written = array_map(static fn (array $one): array => [
        (int) ($one['status'] ?? 0), (string) ($one['pointer'] ?? ''), preg_match('/^[0-9a-f]{32}$/D', (string) ($one['prices_state'] ?? '')) === 1,
        round((float) ($one['stock'] ?? -1), 4), round((float) ($one['available_quantity'] ?? -1), 4),
    ], \array_slice($answers, 0, 2));
    $refused = array_map(static fn (array $one): array => [(int) ($one['status'] ?? 0), (string) ($one['pointer'] ?? '')], \array_slice($answers, 2));
    check('[IU4] ★ (changelog: PATCH v1/alfa/items/units) each unit answered on its own in order; the two written 200 with prices_state, stock and available_quantity', [
        $batch['status'], \count($answers), $written,
    ], [200, 8, [[200, '/units/0', true, 4.0, 4.0], [200, '/units/1', true, 0.0, 0.0]]]);
    check('[IU4] ★ (changelog: PATCH v1/alfa/items/units) the refused answered with their status at their pointer: named twice, not current, no such product, not an id, a key not taken, not an object', $refused, [
        [422, '/units/2'], [404, '/units/3/item_id'], [404, '/units/4/item_id'], [422, '/units/5/item_id'], [422, '/units/6/colour'], [422, '/units/7'],
    ]);
    $state2 = (string) ($answers[1]['prices_state'] ?? '');
    check('[IU4] ★ (changelog: PATCH v1/alfa/items/units) the units written are written: the stock at the location, the prices replaced; the trashed product\'s stock as it was', [
        $asFigure($keyed($attributes($ask('GET', 'v1/alfa/items/' . $tracked)), 'stock')), $held($tracked), $priceValues($priced),
        (string) ($attributes($ask('GET', $route))['prices_state'] ?? ''), $held($trashed),
    ], [4.0, 4.0, [12.0], $state2, 3.0]);

    // [IU5] A stale state, both kinds of stock, and bodies refused whole.
    $staleUnit = $units($ask('PATCH', 'v1/alfa/items/units', ['units' => [['item_id' => $priced, 'prices' => $price('13.00'), 'prices_state' => $state1]]]));
    $both = $units($ask('PATCH', 'v1/alfa/items/units', ['units' => [['item_id' => $tracked, 'stock' => '1', 'inventory_stock' => [(string) $location => '1']]]]));
    check('[IU5] ★ (changelog: PATCH v1/alfa/items/units) a unit\'s stale prices_state 409 at /units/0/prices_state, nothing of it saved; stock with inventory_stock 422', [
        [(int) ($staleUnit[0]['status'] ?? 0), (string) ($staleUnit[0]['pointer'] ?? '')], $priceValues($priced),
        [(int) ($both[0]['status'] ?? 0), (string) ($both[0]['pointer'] ?? '')], $asFigure($keyed($attributes($ask('GET', 'v1/alfa/items/' . $tracked)), 'stock')),
    ], [[409, '/units/0/prices_state'], [12.0], [422, '/units/0/inventory_stock'], 4.0]);

    $many = array_fill(0, 101, ['item_id' => $tracked, 'inventory_stock' => [(string) $location => '9']]);
    $wholes = [
        'no units' => $ask('PATCH', 'v1/alfa/items/units', ['unit' => []]),
        'an empty list' => $ask('PATCH', 'v1/alfa/items/units', ['units' => []]),
        'an object' => $ask('PATCH', 'v1/alfa/items/units', ['units' => ['first' => ['item_id' => $tracked, 'stock' => '9']]]),
        '101 units' => $ask('PATCH', 'v1/alfa/items/units', ['units' => $many]),
        'a key beside units' => $ask('PATCH', 'v1/alfa/items/units', ['units' => [['item_id' => $tracked, 'inventory_stock' => [(string) $location => '9']]], 'dry_run' => true]),
    ];
    check('[IU5] ★ (changelog: PATCH v1/alfa/items/units) a body that is not a list of 1 to 100 units refused 422 whole, nothing written', [
        array_map(static fn (array $answer): array => [$answer['status'], str_starts_with($title($answer), 'units: ')], $wholes),
        $asFigure($keyed($attributes($ask('GET', 'v1/alfa/items/' . $tracked)), 'stock')),
    ], [array_fill_keys(array_keys($wholes), [422, true]), 4.0]);

    // [IU6] The products changed since a time: the two set back to 2001, then a stock move of one of them.
    $db->setQuery("UPDATE `{$p}alfa_items` SET commerce_changed_at = '2001-01-01 00:00:00.000000' WHERE id IN ({$tracked}, {$priced})")->execute();
    $modified = $itemColumn($tracked, 'modified');
    $bound = (string) $db->setQuery("SELECT DATE_FORMAT(UTC_TIMESTAMP() - INTERVAL 2 SECOND, '%Y-%m-%dT%H:%i:%sZ')")->loadResult();
    $moved = $units($ask('PATCH', 'v1/alfa/items/units', ['units' => [['item_id' => $tracked, 'inventory_stock' => [(string) $location => '5']]]]));
    $skuOf = static fn (int $item): string => $itemColumn($item, 'sku');
    $listed = static function (string $bound, int $item) use ($ask, $skuOf): array {
        return array_map(static fn (array $row): int => (int) $row['id'], (array) ($ask('GET', 'v1/alfa/items?filter[changed_since]=' . rawurlencode($bound) . '&filter[sku]=' . rawurlencode($skuOf($item)))['json']['data'] ?? []));
    };
    $trackedRead = $attributes($ask('GET', 'v1/alfa/items/' . $tracked));
    check('[IU6] ★ (changelog: the products whose stock or prices changed since a time) a stock move marks commerce_changed_at (read on the product) and leaves modified as it was', [
        (int) ($moved[0]['status'] ?? 0), \is_string($trackedRead['commerce_changed_at'] ?? null) && $trackedRead['commerce_changed_at'] !== '',
        $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$tracked} AND commerce_changed_at >= " . $oracle->quote(str_replace(['T', 'Z'], [' ', ''], $bound))),
        $itemColumn($tracked, 'modified'),
    ], [200, true, 1, $modified]);
    $badBound = $ask('GET', 'v1/alfa/items?filter[changed_since]=yesterday');
    $listRow = (array) (($ask('GET', 'v1/alfa/items?filter[sku]=' . rawurlencode($skuOf($tracked)))['json']['data'] ?? [])[0]['attributes'] ?? []);
    check('[IU6] ★ (changelog: the products whose stock or prices changed since a time) filter[changed_since] lists the product changed at or after the bound and leaves out the one changed before, in UTC and in a bound\'s own zone; the list carries commerce_changed_at; a bound that is not a date 400', [
        $listed($bound, $tracked), $listed($bound, $priced), $listed('2001-01-01T02:00:00+02:00', $priced), $listed('2001-01-01T02:00:01+02:00', $priced),
        \array_key_exists('commerce_changed_at', $listRow), $badBound['status'],
    ], [[$tracked], [], [$priced], [], true, 400]);

    // [IU7] The stock and price list, from the key before the run's first product.
    $start = ($tracked - 1) . ':9999999999';
    [$firstPage, $firstRows] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1');
    $row = $firstRows[$tracked . ':0'] ?? [];
    // links.next is the list's own address with the next page's query: the query is asked again as a client follows it.
    $next = (string) ($firstPage['json']['links']['next'] ?? '');
    $nextQuery = (string) parse_url($next, PHP_URL_QUERY);
    [, $nextRows] = $nextQuery === '' ? [[], []] : $stockprices($nextQuery);
    $nextKeys = array_keys($nextRows);
    $nextItem = (int) explode(':', (string) ($nextKeys[0] ?? '0:0'))[0];
    check('[IU7] ★ (changelog: GET v1/alfa/stockprices) the run\'s product listed after the key before it, with its sku, gtin, state, stock figures; links.next continues after it, the row not again', [
        $firstPage['status'], array_keys($firstRows), [$row['sku'] ?? 'absent', \is_string($row['gtin'] ?? null), $row['state'] ?? 'absent', $row['manage_stock'] ?? 'absent'],
        [$asFigure($keyed($row, 'stock')), $asFigure($keyed($row, 'available_quantity'))], \array_key_exists('price', $row) && \array_key_exists('changed_at', $row),
        str_contains(rawurldecode($next), 'page[after]=' . $tracked . ':0'), $nextItem > $tracked, \in_array($tracked . ':0', $nextKeys, true),
    ], [200, [$tracked . ':0'], [$skuOf($tracked), true, 1, 1], [5.0, 5.0], true, true, true, false]);

    [, $runRows] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1000');
    $pricedRow = $runRows[$priced . ':0'] ?? [];
    check('[IU7] ★ (changelog: GET v1/alfa/stockprices) the trashed product left out; the priced one\'s selling price gross and net in the shop\'s currency', [
        isset($runRows[$priced . ':0']), isset($runRows[$trashed . ':0']), \is_array($pricedRow['price'] ?? null),
        is_numeric(($pricedRow['price'] ?? [])['gross'] ?? null) && is_numeric(($pricedRow['price'] ?? [])['net'] ?? null), ($pricedRow['price'] ?? [])['currency'] ?? 'absent',
    ], [true, false, true, true, $currencyCode]);

    [$changedPage, $changedRows] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1000&filter[changed_since]=' . rawurlencode($bound));
    check('[IU7] ★ (changelog: GET v1/alfa/stockprices) filter[changed_since] keeps the product changed since; page[limit] 1,000 taken, 1,001 and a key that is not one 400, and a bound that is not a date 400', [
        $changedPage['status'], isset($changedRows[$tracked . ':0']), isset($changedRows[$priced . ':0']),
        $ask('GET', 'v1/alfa/stockprices?page[limit]=1001')['status'], $ask('GET', 'v1/alfa/stockprices?page[after]=first')['status'],
        $ask('GET', 'v1/alfa/stockprices?filter[changed_since]=yesterday')['status'],
    ], [200, true, false, 400, 400, 400]);

    // [IU8] The trashed product that holds stock: the sentence names its stock records not at zero, none reserved, no
    // open reservation and no pending stock effect.
    $notZero = $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$trashed} AND quantity <> 0");
    $deleted = $ask('DELETE', 'v1/alfa/items/' . $trashed);
    check('[IU8] ★ (changelog: deleting from the trash a product that holds stock answers 409) DELETE from the trash of a product holding stock answers 409 with the reason, not 500; the product and its stock stay', [
        $notZero > 0, $deleted['status'], $says($title($deleted), 'COM_ALFA_ITEM_DELETE_STOCK_HELD', [$trashed, $notZero, InventoryAvailabilityService::formatQuantity(value: 0.0), 0, 0]),
        $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$trashed}"), $held($trashed),
    ], [true, 409, true, 1, 3.0]);

    // [IU9] The priced product's image given by its address.
    $host = (string) parse_url($imageUrl, PHP_URL_HOST);

    if (!OutboundAddressGuard::isPublicHost(host: $host)) {
        echo "  note [IU9] {$host} does not resolve to public addresses from this server, so the shop may not fetch {$imageUrl}\n";
    }

    $media = static fn (): array => $oracle->setQuery("SELECT type, path, thumbnail, color, source_url, source_url_hash FROM `{$p}alfa_media` WHERE origin = 'item' AND item_id = {$priced} ORDER BY id")->loadAssocList() ?: [];
    $fetched = $ask('PATCH', $route, ['media' => [['type' => 'image', 'url' => $imageUrl, 'alt' => $run]]]);
    $stored = $media();
    $one = (array) ($stored[0] ?? []);
    check('[IU9] ★ (changelog: a product\'s image given by its address) an image given by its address is fetched and stored as an upload: in the catalogue folder, with a thumbnail and its colour, the row keeping the address and its hash', [
        $fetched['status'], $title($fetched), \count($stored), (string) ($one['type'] ?? ''), str_starts_with(ltrim((string) ($one['path'] ?? ''), '/'), $saveFolder . '/'),
        is_file(JPATH_ROOT . '/' . ltrim((string) ($one['path'] ?? ''), '/')), (string) ($one['thumbnail'] ?? '') !== '' && is_file(JPATH_ROOT . '/' . ltrim((string) $one['thumbnail'], '/')),
        (string) ($one['color'] ?? '') !== '', (string) ($one['source_url'] ?? ''), (string) ($one['source_url_hash'] ?? ''),
    ], [200, '', 1, 'image', true, true, true, true, $imageUrl, MediaFetch::urlHash($imageUrl)]);

    $again = $ask('PATCH', $route, ['media' => [['type' => 'image', 'url' => $imageUrl, 'alt' => $run]]]);
    $refusedUrl = 'http://127.0.0.1/media/com_alfa/images/placeholders/no-image.webp';
    $notFetched = $ask('PATCH', $route, ['stock_low' => 7, 'media' => [['type' => 'image', 'url' => $refusedUrl]]]);
    check('[IU9] ★ (changelog: a product\'s image given by its address) the same address again is not fetched again; an address the shop may not fetch 422 at its pointer, the id in meta.id, the product saved with the rest', [
        $again['status'], \count($media()), $notFetched['status'], (string) ($notFetched['json']['errors'][0]['source']['pointer'] ?? ''),
        str_starts_with($title($notFetched), '/media/0/url: the image at ' . $refusedUrl), (int) ($notFetched['json']['meta']['id'] ?? 0), round((float) $itemColumn($priced, 'stock_low'), 2),
    ], [200, 1, 422, '/media/0/url', true, $priced, 7.0]);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [IU10]
check('[IU10] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId], 'item_id' => $runItems];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'IU10', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[IU10] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the run's user's lines in the action
// log and the singles and jobs it queued, in any state (ApiCall::close() removes both), and the price index rows of the
// run's products and the rules beside them. A price index row of a product that is gone cannot be planted: the shop's
// foreign key removes it with its product, so the read of them after the teardown is its own proof.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[IU10] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, no single or job it queued, in any state, in the shop\'s queue, and no price index row of the run\'s products', $runLeft(), []);
// The search words the shop wrote for the run's products, which its saves owed: gone with the products.
$itemList = implode(',', array_map('intval', array_filter($runItems)));
check('[IU10] no search word of the run\'s products is left', $itemList === '' ? 0 : $count("SELECT COUNT(*) FROM `{$p}alfa_search_words` WHERE item_id IN ({$itemList})"), 0);
check('[IU10] no file the fetch stored is left in the save folder', array_values(array_diff($pictureFiles(), $picturesBefore)), []);
check('[IU10] every inventory table reads as it did before the run\'s products were made', OwnProduct::asFound(), []);
check('[IU10] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
check('[IU10] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued', [
    BackgroundTables::planted(db: $db, left: static fn (): array => BackgroundTables::judge(before: $before, after: $census(), prefix: $p)['moved'],
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => (int) ($runItems[0] ?? 0)]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], [], []]);

echo "\nitems units rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

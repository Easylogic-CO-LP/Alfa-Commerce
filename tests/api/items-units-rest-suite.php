<?php

/**
 * A PRODUCT'S STOCK, PRICES AND IMAGES ARE WRITTEN AND READ OVER REST AS THE 3.0.0 CHANGELOG SAYS. Each arm names
 * the entries it proves in their own words, in short.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another
 * process reads only what is committed, so the fixtures are committed rows of the run's own: five products made from
 * nothing the shop holds (OwnProduct): one that tracks stock and holds none (stock written by the units at a location
 * of the run's own), one that tracks no stock (its prices and its image written), one in the trash holding stock at
 * the run's location, and two whose stock figures are empty (one tracking stock, one not). The image is fetched by the
 * shop from its own public address (Uri::root(): the configuration's live_site, else https://alfa.demosites.gr/, the
 * demo's), a picture the package ships.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the catalogue, the currencies, the languages, the permissions), the accounts,
 * the stock's ledgers and the queue empty; Joomla's other tables empty. Every request's process adopts the run
 * (ApiCallWorker) and turns mail off, so what one request writes is there for the next; the run's runner gates are
 * shut, so no request runs the work its writes owe. The run's drop takes every row the suite and its requests wrote,
 * the one end there is, the files the fetch stores with them: a run's settings name an upload folder of its own
 * (IsolatedRun::uploadFolder(), tmp/<the run's prefix>media), removed with the run, so no file of the run is in the
 * shop's upload folder.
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
 *          not one 400; filter[changed_since] keeps the products changed since. While the prices a guest reads in the
 *          shop's currency wait for their job, meta.prices says "not prepared"; once prepared, "read"
 *   [IU8]  ★ (changelog: deleting from the trash a product that holds stock answers 409) DELETE from the trash of a
 *          product holding stock answers 409 with the reason (the shop's sentence naming the product and its stock),
 *          not 500; the product stays
 *   [IU9]  ★ (changelog: a product's image given by its address) a media row {"type": "image", "url": ...} is
 *          fetched and stored as an upload is (the upload folder, the run's own and none of it in the shop's; a
 *          thumbnail; the dominant colour), the row keeping the address (source_url) and its hash; the same address
 *          again is not fetched again; an address the shop may not fetch answers 422 at its pointer with the
 *          product's id in meta.id, the product saved with everything else the request sent
 *   [IU11] ★ (changelog: a field refusal answers 422 at the field) a SKU another product holds, given to a product,
 *          answers 422 at /sku (409 before) with the registry's sentence naming it; the product keeps its own
 *   [IU12] ★ (changelog: a field refusal answers 422 at the field) POST v1/alfa/inventory/adjustments with a line named
 *          by a SKU two products hold and one named by the SKU of an archived product answers 422 at each line's sku
 *          (409 before); nothing changed
 *   [IU13] ★ (changelog: a field refusal answers 422 at the field) the same with lines named by item_id: the archived
 *          product, an id no product has and a product that tracks no stock answer 422 at each line's item_id (409 at
 *          the line before), as a line named by its SKU; nothing changed
 *   [IU14] ★ (changelog: a field refusal answers 422 at the field) a stock line at a location no location has answers
 *          422 at its location_id (at the line before); nothing changed
 *   [IU10] no PHP warning or error in any request; every table of the shop's holds exactly the rows it held, read on
 *          a connection of the census's own under the shop's prefix, no table was made there, and the media folders
 *          hold the files they held (BackgroundTables::FILES); no statement of the run, in
 *          any of its processes, named a table outside its prefix (IsolatedRun::refused())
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetch;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressGuard;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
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

// The run, before anything reads the database (harness IsolatedRun): every table an order reaches under a prefix of its
// own, the configuration with the shop's rows, the rest empty; Joomla's other tables empty. The session's row, if any,
// is the run's own, dropped with its tables. The run turns mail off in every process of its own.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zitemunits', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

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
// A connection of the census's own: by the configuration's prefix, the run's, it reads what a request committed; the
// shop's tables are counted on it by the shop's prefix.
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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "A product's stock, prices and images over REST\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'IU' . strtoupper(bin2hex(random_bytes(3)));
// The run's Super User and its token, rows of the run's: every request signs in on the run.
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));
$languages = array_map(static fn (string $one): string => MultilingualHelper::normaliseTag(tag: $one), MultilingualHelper::getLanguageTags());

// The image the shop fetches: a picture the package ships, at the site's own address. The upload folder the run's
// settings name, the run's own (IsolatedRun::uploadFolder()); the shop's own, read from the shop's settings.
$saveFolder = trim((string) ComponentHelper::getParams('com_alfa')->get('media_save_location', 'images/commerce'), '/');
$runFolder = (string) IsolatedRun::uploadFolder();
$shopFolder = trim((string) ((json_decode((string) $oracle->setQuery(
    "SELECT params FROM `{$sitePrefix}extensions` WHERE type = 'component' AND element = 'com_alfa'",
)->loadResult(), true) ?: [])['media_save_location'] ?? '') ?: 'images/commerce', '/');
$imageUrl = rtrim(Uri::root(), '/') . '/media/com_alfa/images/placeholders/no-image.webp';

$logs = [];

/**
 * One request as a REST client sends it, its PHP problems kept.
 *
 * @param array<string, string> $headers Request headers besides the token (Idempotency-Key), by name.
 */
$ask = static function (string $method, string $route, ?array $body = null, array $headers = []) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true, headers: $headers);
    $logs[] = $answer['log'];

    return $answer;
};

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
    // The products are made from nothing the shop holds (OwnProduct).
    $quiet = ['low_stock_notify' => 0];
    // Tracks stock and holds none: the units write its stock at the run's location.
    $tracked = OwnProduct::make(db: $db, tag: $run, columns: $quiet + ['manage_stock' => 1]);
    // Tracks no stock: its prices and its image are written.
    $priced = OwnProduct::make(db: $db, tag: $run, columns: $quiet);
    // Holds stock at a location OwnProduct makes for it, then goes to the trash as the list's Trash puts it there.
    $trashed = OwnProduct::make(db: $db, tag: $run, stock: 3.0, columns: $quiet);
    $db->setQuery("UPDATE `{$p}alfa_items` SET state = -2 WHERE id = {$trashed}")->execute();
    // Figures empty, as a product created with stock 0 holds them: one tracking stock, one not.
    $emptyTracked = OwnProduct::make(db: $db, tag: $run, columns: $quiet + ['manage_stock' => 1, 'stock' => null, 'available_quantity' => null]);
    $emptyUntracked = OwnProduct::make(db: $db, tag: $run, columns: $quiet + ['manage_stock' => 0, 'stock' => null, 'available_quantity' => null]);
    $location = OwnProduct::location(db: $db, tag: $run);
    $ghostLocation = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_inventory_locations`")->loadResult();
    $ghostItem = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_items`")->loadResult();
    $price = static fn (string $value): array => [['id' => 0, 'value' => $value, 'currency_id' => $defaultCurrency, 'quantity_start' => 1]];
    $named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
    $check('[IU0] the fixtures: five products of the run\'s own, one in the trash holding stock, a location of the run\'s own', [
        $tracked > 0 && $priced > 0 && $trashed > 0 && $emptyTracked > 0 && $emptyUntracked > 0, $itemColumn($trashed, 'state'), $held($trashed), $location > 0,
    ], [true, '-2', 3.0, true]);

    // [IU1] The stock a product with no stock record reads.
    $emptyRead = $attributes($ask('GET', 'v1/alfa/items/' . $emptyTracked));
    $untrackedRead = $attributes($ask('GET', 'v1/alfa/items/' . $emptyUntracked));
    $check('[IU1] ★ a product that tracks stock and holds none reads stock 0 and available_quantity 0, not null; one that tracks no stock reads null', [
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
    $check('[IU2] ★ (changelog: stock in a shape the product does not take answers 422) stock and inventory_stock in a shape the product does not take answer 422 naming the shape; nothing written', [
        $got, $created['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE sku = " . $oracle->quote($run . '-shape')), $stockRows($tracked), $itemColumn($tracked, 'modified'),
    ], [array_fill_keys(array_keys($shapes), [422, true]), 422, 0, 0, $modified]);

    // [IU3] The state of the product's prices.
    $route = 'v1/alfa/items/' . $priced;
    $state0 = (string) ($attributes($ask('GET', $route))['prices_state'] ?? '');
    $written = $ask('PATCH', $route, ['prices' => $price('17.30'), 'prices_state' => $state0]);
    $state1 = (string) ($attributes($ask('GET', $route))['prices_state'] ?? '');
    $stale = $ask('PATCH', $route, ['prices' => $price('18.40'), 'prices_state' => $state0]);
    $check('[IU3] ★ (changelog: prices_state on a product\'s read) the read carries prices_state; prices sent with the state read are written; the same state after they changed 409 with the sentence, nothing saved', [
        preg_match('/^[0-9a-f]{32}$/D', $state0), $written['status'], $state1 !== $state0 && preg_match('/^[0-9a-f]{32}$/D', $state1) === 1, $stale['status'], $title($stale),
        $priceValues($priced), (string) ($attributes($ask('GET', $route))['prices_state'] ?? ''),
    ], [1, 200, true, 409, 'prices: the product\'s prices changed since you read them (prices_state). Read it again. Nothing was saved.', [17.3], $state1]);

    $stateRefusals = [
        'on a create' => $ask('POST', 'v1/alfa/items', $named($run . ' state') + ['sku' => $run . '-state', 'state' => 0, 'prices' => $price('5.00'), 'prices_state' => $state1]),
        'without prices' => $ask('PATCH', $route, ['prices_state' => $state1]),
        'in another shape' => $ask('PATCH', $route, ['prices' => $price('19.50'), 'prices_state' => 'not-a-state']),
    ];
    $check('[IU3] ★ (changelog: prices_state on a product\'s read) prices_state on a create, without prices, or in another shape 422 at prices_state; nothing saved', [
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
    $check('[IU4] ★ (changelog: PATCH v1/alfa/items/units) each unit answered on its own in order; the two written 200 with prices_state, stock and available_quantity', [
        $batch['status'], \count($answers), $written,
    ], [200, 8, [[200, '/units/0', true, 4.0, 4.0], [200, '/units/1', true, 0.0, 0.0]]]);
    $check('[IU4] ★ (changelog: PATCH v1/alfa/items/units) the refused answered with their status at their pointer: named twice, not current, no such product, not an id, a key not taken, not an object', $refused, [
        [422, '/units/2'], [404, '/units/3/item_id'], [404, '/units/4/item_id'], [422, '/units/5/item_id'], [422, '/units/6/colour'], [422, '/units/7'],
    ]);
    $state2 = (string) ($answers[1]['prices_state'] ?? '');
    $check('[IU4] ★ (changelog: PATCH v1/alfa/items/units) the units written are written: the stock at the location, the prices replaced; the trashed product\'s stock as it was', [
        $asFigure($keyed($attributes($ask('GET', 'v1/alfa/items/' . $tracked)), 'stock')), $held($tracked), $priceValues($priced),
        (string) ($attributes($ask('GET', $route))['prices_state'] ?? ''), $held($trashed),
    ], [4.0, 4.0, [12.0], $state2, 3.0]);

    // [IU5] A stale state, both kinds of stock, and bodies refused whole.
    $staleUnit = $units($ask('PATCH', 'v1/alfa/items/units', ['units' => [['item_id' => $priced, 'prices' => $price('13.00'), 'prices_state' => $state1]]]));
    $both = $units($ask('PATCH', 'v1/alfa/items/units', ['units' => [['item_id' => $tracked, 'stock' => '1', 'inventory_stock' => [(string) $location => '1']]]]));
    $check('[IU5] ★ (changelog: PATCH v1/alfa/items/units) a unit\'s stale prices_state 409 at /units/0/prices_state, nothing of it saved; stock with inventory_stock 422', [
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
    $check('[IU5] ★ (changelog: PATCH v1/alfa/items/units) a body that is not a list of 1 to 100 units refused 422 whole, nothing written', [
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
    $check('[IU6] ★ (changelog: the products whose stock or prices changed since a time) a stock move marks commerce_changed_at (read on the product) and leaves modified as it was', [
        (int) ($moved[0]['status'] ?? 0), \is_string($trackedRead['commerce_changed_at'] ?? null) && $trackedRead['commerce_changed_at'] !== '',
        $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$tracked} AND commerce_changed_at >= " . $oracle->quote(str_replace(['T', 'Z'], [' ', ''], $bound))),
        $itemColumn($tracked, 'modified'),
    ], [200, true, 1, $modified]);
    $badBound = $ask('GET', 'v1/alfa/items?filter[changed_since]=yesterday');
    $listRow = (array) (($ask('GET', 'v1/alfa/items?filter[sku]=' . rawurlencode($skuOf($tracked)))['json']['data'] ?? [])[0]['attributes'] ?? []);
    $check('[IU6] ★ (changelog: the products whose stock or prices changed since a time) filter[changed_since] lists the product changed at or after the bound and leaves out the one changed before, in UTC and in a bound\'s own zone; the list carries commerce_changed_at; a bound that is not a date 400', [
        $listed($bound, $tracked), $listed($bound, $priced), $listed('2001-01-01T02:00:00+02:00', $priced), $listed('2001-01-01T02:00:01+02:00', $priced),
        \array_key_exists('commerce_changed_at', $listRow), $badBound['status'],
    ], [[$tracked], [], [$priced], [], true, 400]);

    // [IU7] The stock and price list, from the key before the run's first product. Where the run's price is the first
    // in the shop's currency and the shop has more products than a save prepares, the job prepares that currency's
    // prices. On every shop they wait here, and are then prepared as the job does it, a chunk at a time.
    $start = ($tracked - 1) . ':9999999999';
    $db->setQuery(
        "UPDATE `{$p}alfa_price_contexts` SET is_live = NULL, prepared_at = NULL, prepared_through = 0, requested_at = UTC_TIMESTAMP()"
        . " WHERE currency_id = {$defaultCurrency} AND user_id = 0 AND retired_at IS NULL",
    )->execute();
    [$waitingPage] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1');
    $index = new PriceIndexSyncService();

    foreach (array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_price_contexts` WHERE prepared_at IS NULL AND retired_at IS NULL ORDER BY id")->loadColumn() ?: []) as $waiting) {
        do {
            $preparation = $index->prepareContextChunk(contextId: $waiting, limit: 200);
        } while ($preparation['state'] === 'chunk');
    }

    [$firstPage, $firstRows] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1');
    $check('[IU7] ★ while the shop still prepares the prices of its currency the list says so in meta.prices; once they are prepared it says they were read', [
        $waitingPage['status'], $waitingPage['json']['meta']['prices'] ?? 'absent', $firstPage['json']['meta']['prices'] ?? 'absent',
    ], [200, 'not prepared', 'read']);
    $row = $firstRows[$tracked . ':0'] ?? [];
    // links.next is the list's own address with the next page's query: the query is asked again as a client follows it.
    $next = (string) ($firstPage['json']['links']['next'] ?? '');
    $nextQuery = (string) parse_url($next, PHP_URL_QUERY);
    [, $nextRows] = $nextQuery === '' ? [[], []] : $stockprices($nextQuery);
    $nextKeys = array_keys($nextRows);
    $nextItem = (int) explode(':', (string) ($nextKeys[0] ?? '0:0'))[0];
    $check('[IU7] ★ (changelog: GET v1/alfa/stockprices) the run\'s product listed after the key before it, with its sku, gtin, state, stock figures; links.next continues after it, the row not again', [
        $firstPage['status'], array_keys($firstRows), [$row['sku'] ?? 'absent', \is_string($row['gtin'] ?? null), $row['state'] ?? 'absent', $row['manage_stock'] ?? 'absent'],
        [$asFigure($keyed($row, 'stock')), $asFigure($keyed($row, 'available_quantity'))], \array_key_exists('price', $row) && \array_key_exists('changed_at', $row),
        str_contains(rawurldecode($next), 'page[after]=' . $tracked . ':0'), $nextItem > $tracked, \in_array($tracked . ':0', $nextKeys, true),
    ], [200, [$tracked . ':0'], [$skuOf($tracked), true, 1, 1], [5.0, 5.0], true, true, true, false]);

    [, $runRows] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1000');
    $pricedRow = $runRows[$priced . ':0'] ?? [];
    $check('[IU7] ★ (changelog: GET v1/alfa/stockprices) the trashed product left out; the priced one\'s selling price gross and net in the shop\'s currency', [
        isset($runRows[$priced . ':0']), isset($runRows[$trashed . ':0']), \is_array($pricedRow['price'] ?? null),
        is_numeric(($pricedRow['price'] ?? [])['gross'] ?? null) && is_numeric(($pricedRow['price'] ?? [])['net'] ?? null), ($pricedRow['price'] ?? [])['currency'] ?? 'absent',
    ], [true, false, true, true, $currencyCode]);

    [$changedPage, $changedRows] = $stockprices('page[after]=' . rawurlencode($start) . '&page[limit]=1000&filter[changed_since]=' . rawurlencode($bound));
    $check('[IU7] ★ (changelog: GET v1/alfa/stockprices) filter[changed_since] keeps the product changed since; page[limit] 1,000 taken, 1,001 and a key that is not one 400, and a bound that is not a date 400', [
        $changedPage['status'], isset($changedRows[$tracked . ':0']), isset($changedRows[$priced . ':0']),
        $ask('GET', 'v1/alfa/stockprices?page[limit]=1001')['status'], $ask('GET', 'v1/alfa/stockprices?page[after]=first')['status'],
        $ask('GET', 'v1/alfa/stockprices?filter[changed_since]=yesterday')['status'],
    ], [200, true, false, 400, 400, 400]);

    // [IU8] The trashed product that holds stock: the sentence names its stock records not at zero, none reserved, no
    // open reservation and no pending stock effect.
    $notZero = $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$trashed} AND quantity <> 0");
    $deleted = $ask('DELETE', 'v1/alfa/items/' . $trashed);
    $check('[IU8] ★ (changelog: deleting from the trash a product that holds stock answers 409) DELETE from the trash of a product holding stock answers 409 with the reason, not 500; the product and its stock stay', [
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

    // Where the fetch stored its picture and thumbnail: the run's upload folder, and no file of those names in the
    // shop's.
    $where = static function (string $file) use ($runFolder, $shopFolder): array {
        $file = ltrim($file, '/');

        return [$file !== '' && str_starts_with($file, $runFolder . '/') && is_file(JPATH_ROOT . '/' . $file), $file !== '' && is_file(JPATH_ROOT . '/' . $shopFolder . '/' . basename($file))];
    };

    $check('[IU9] ★ (changelog: a product\'s image given by its address) an image given by its address is fetched and stored as an upload: in the upload folder the run\'s settings name, the run\'s own, and none of it in the shop\'s, with a thumbnail and its colour, the row keeping the address and its hash', [
        $fetched['status'], $title($fetched), \count($stored), (string) ($one['type'] ?? ''), $saveFolder === $runFolder,
        $where((string) ($one['path'] ?? '')), $where((string) ($one['thumbnail'] ?? '')),
        (string) ($one['color'] ?? '') !== '', (string) ($one['source_url'] ?? ''), (string) ($one['source_url_hash'] ?? ''),
    ], [200, '', 1, 'image', true, [true, false], [true, false], true, $imageUrl, MediaFetch::urlHash($imageUrl)]);

    $again = $ask('PATCH', $route, ['media' => [['type' => 'image', 'url' => $imageUrl, 'alt' => $run]]]);
    $refusedUrl = 'http://127.0.0.1/media/com_alfa/images/placeholders/no-image.webp';
    $notFetched = $ask('PATCH', $route, ['stock_low' => 7, 'media' => [['type' => 'image', 'url' => $refusedUrl]]]);
    $check('[IU9] ★ (changelog: a product\'s image given by its address) the same address again is not fetched again; an address the shop may not fetch 422 at its pointer, the id in meta.id, the product saved with the rest', [
        $again['status'], \count($media()), $notFetched['status'], (string) ($notFetched['json']['errors'][0]['source']['pointer'] ?? ''),
        str_starts_with($title($notFetched), '/media/0/url: the image at ' . $refusedUrl), (int) ($notFetched['json']['meta']['id'] ?? 0), round((float) $itemColumn($priced, 'stock_low'), 2),
    ], [200, 1, 422, '/media/0/url', true, $priced, 7.0]);

    // [IU11] A SKU another product holds, given to the priced product: refused at the field, nothing saved.
    $heldSku = $skuOf($tracked);
    $ownSku = $skuOf($priced);
    $taken = $ask('PATCH', 'v1/alfa/items/' . $priced, ['sku' => $heldSku]);
    $check('[IU11] ★ (changelog: a field refusal answers 422 at the field) a SKU another product holds answers 422 at /sku (409 before) with the registry\'s sentence naming it; the product keeps its own', [
        $taken['status'], (string) ($taken['json']['errors'][0]['source']['pointer'] ?? ''), str_contains($title($taken), $heldSku), $skuOf($priced),
    ], [422, '/sku', true, $ownSku]);

    // [IU12] Stock lines named by a SKU that names no unit a line can take: one SKU two products hold (written to their
    // rows, so the registry holds neither), and the SKU of a product archived after the save that registered it.
    $twinSku = 'OWNP-' . $run . '-TWIN';
    $twins = [OwnProduct::make(db: $db, tag: $run, columns: $quiet + ['sku' => $twinSku]), OwnProduct::make(db: $db, tag: $run, columns: $quiet + ['sku' => $twinSku])];
    $archived = OwnProduct::make(db: $db, tag: $run, columns: $quiet);
    $archivedSku = 'OWNP-' . $run . '-ARCHIVED';
    $registered = $ask('PATCH', 'v1/alfa/items/' . $archived, ['sku' => $archivedSku]);
    $db->setQuery("UPDATE `{$p}alfa_items` SET state = " . CombinationState::ARCHIVED . " WHERE id = {$archived}")->execute();
    $skuItems = implode(', ', [...$twins, $archived]);
    $bySku = $ask('POST', 'v1/alfa/inventory/adjustments', ['reason' => $run . ' lines by SKU', 'lines' => [
        ['sku' => $twinSku, 'location_id' => $location, 'set' => '1'],
        ['sku' => $archivedSku, 'location_id' => $location, 'set' => '1'],
    ]], ['Idempotency-Key' => $run . '-lines-by-sku']);
    $check('[IU12] ★ (changelog: a field refusal answers 422 at the field) a stock line named by a SKU two products hold, and one named by an archived product\'s SKU, answer 422 at each line\'s sku (409 before); nothing changed', [
        $registered['status'], $bySku['status'],
        array_map(static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''), (array) ($bySku['json']['errors'] ?? [])),
        $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE item_id IN ({$skuItems})"),
    ], [200, 422, ['422 /lines/0/sku', '422 /lines/1/sku'], 0]);

    // [IU13] Stock lines named by item_id whose unit takes no stock: the archived product (IU12's), an id no product
    // has, and a product that tracks no stock.
    $byId = $ask('POST', 'v1/alfa/inventory/adjustments', ['reason' => $run . ' lines by id', 'lines' => [
        ['item_id' => $archived, 'location_id' => $location, 'set' => '1'],
        ['item_id' => $ghostItem, 'location_id' => $location, 'set' => '1'],
        ['item_id' => $emptyUntracked, 'location_id' => $location, 'set' => '1'],
    ]], ['Idempotency-Key' => $run . '-lines-by-id']);
    $check('[IU13] ★ (changelog: a field refusal answers 422 at the field) a stock line named by item_id whose unit is archived, gone or tracks no stock answers 422 at its item_id (409 at the line before), as a line named by its SKU; nothing changed', [
        $byId['status'],
        array_map(static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''), (array) ($byId['json']['errors'] ?? [])),
        $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE item_id IN ({$archived}, {$ghostItem}, {$emptyUntracked})"),
    ], [422, ['422 /lines/0/item_id', '422 /lines/1/item_id', '422 /lines/2/item_id'], 0]);

    // [IU14] A stock line of the tracked product at a location no location has.
    $trackedMoves = "SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE item_id = {$tracked}";
    $movesBefore = $count($trackedMoves);
    $noLocation = $ask('POST', 'v1/alfa/inventory/adjustments', ['reason' => $run . ' no location', 'lines' => [
        ['item_id' => $tracked, 'location_id' => $ghostLocation, 'set' => '1'],
    ]], ['Idempotency-Key' => $run . '-no-location']);
    $check('[IU14] ★ (changelog: a field refusal answers 422 at the field) a stock line at a location no location has answers 422 at its location_id (at the line before); nothing changed', [
        $noLocation['status'],
        array_map(static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''), (array) ($noLocation['json']['errors'] ?? [])),
        $count($trackedMoves),
    ], [422, ['422 /lines/0/location_id'], $movesBefore]);
} catch (\Throwable $e) {
    $check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
}

// [IU10]
$check('[IU10] no PHP warning or error in any request', array_values(array_filter(array_merge(...($logs ?: [[]])))), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'IU10');
$check('[IU10] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held, the fetch\'s removed' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[IU10] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nitems units rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * A product's and a variant's shipping list over REST, read and written as the item form's Logistics tab and the
 * variant window's write them, with their checks.
 *
 * The product's list is its shipments_scope, all (every method, no row) or only, and shipments, the methods of only
 * ([] for every method); a variant's is inherit (as the product, no row), all (every method whatever the product says,
 * the wildcard row) or only, shipments null as the product. A write sends them as the form posts them, or shipments
 * alone, read as its scope; it is refused, nothing saved, when only names no method, when a scope or a list has another
 * shape, and when a method is not one the form offers: a published or unpublished shipping method, or an archived or
 * trashed one the list holds already. A product's write writes its own list only: a variant's list is written on its own route, one
 * variant at a time, as its window writes it, and a product's write that carries one in its combinations is refused.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed: four shipping methods of the run's own offered to no
 * customer (A and B published, C archived, D not published), an unpublished category and an unpublished product of the run's own
 * made over REST (not tracking stock, so no stock or price is told to anyone), and a variant field of the run's with two
 * values and the product's two combinations of them. Everything is removed by id on every exit path, the product and the
 * category through the API's own delete, with what the shop derives from them: the product's search words and price
 * index rows go with its delete, the delayed run of the shop's checks its saves owed is withdrawn (DelayedRuns), and the
 * lines the API's writes left in Joomla's action log go with the run's user (ApiCall::close()).
 *
 * THE QUEUE. The singles and jobs the run's requests queued in the shop's queue are the run's, in any state: the
 * shop's runner may run them on the run's rows, and they go with the run's user (ApiCall::close()). The end arm reads
 * that none is left, and a job of the run's user left behind for a moment turns it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [IR1] ★ the reads: the product's shipments_scope all and shipments []; each combination's inherit and null, in the
 *         product's read and on the combinations' route
 *   [IR2] ★ a PATCH of the product with only and A writes A alone; shipments alone, [A, B], is read as only; [] as all;
 *         shipments_scope all alone empties the list; a write that sends neither leaves it as it is
 *   [IR3] ★ refused, nothing saved: only with no method, a scope or a list of another shape, a method archived that the
 *         list does not hold, a method that does not exist; each at its pointer; a method not published is taken
 *   [IR4] ★ a method archived that the product's list holds already is kept by a write that names it
 *   [IR5] ★ a variant's PATCH on its route: only with B, all (the wildcard row), shipments alone, null as the product;
 *         read back on the route and in the product's read; refused as the product's are
 *   [IR6] ★ a product's write that carries a variant's list in its combinations is refused at its pointer, nothing saved
 *   [IR7] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it held,
 *         read on a second connection, and no table of the run is left; nor is a line of the run's user in the action
 *         log or a delayed run its writes owed, which the count leaves out; a search word of the run's product and a line
 *         of the run's user, each left behind for a moment, turn it red
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/item-shipments-rest-suite.php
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

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemShipments;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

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

echo "A product's and a variant's shipping list over REST\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
// When the run began: a committed save or delete of a product owes the shop's setup checklist a delayed run that no id
// of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);
$run = 'IR' . strtoupper(bin2hex(random_bytes(3)));
// When the run began to the second, as the action log stamps its rows: the teardown removes the run's own rows there.
$began = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

/** The shipping methods' language tables that hold their names. */
$nameTables = array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$p}alfa_shipments\\_%'")->loadColumn() ?: [], static function (string $table) use ($db): bool {
    if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
        return false;
    }

    $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

    return \in_array('id_shipment', $columns, true) && \in_array('name', $columns, true);
}));

$logs = [];

/** One request as a REST client sends it, its PHP problems kept; a body with name_<language> keys goes as translations. */
$ask = static function (string $method, string $route, ?array $body = null, bool $raw = true) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: $raw);
    $logs[] = $answer['log'];

    return $answer;
};

// The run's rows, removed by id on every exit path: the product and the category through the API's own delete, the
// rest by the ids recorded here. An empty list skips its statement.
$owned = ['methods' => [], 'item' => 0, 'category' => 0, 'field' => 0, 'values' => [], 'combinations' => [], 'user' => $api->userId];
// The run's product, kept after the teardown for [IR7].
$runItem = 0;
$teardown = static function () use (&$owned, $db, $p, $nameTables, $languages, $since, $began, $ask): void {
    try {
        $item = (int) $owned['item'];
        $logged = array_values(array_filter([$item, (int) $owned['category']], static fn (int $id): bool => $id > 0));
        $combinations = array_values(array_filter(array_map('intval', $owned['combinations']), static fn (int $id): bool => $id > 0));

        if ($item > 0) {
            $ask('PATCH', 'v1/alfa/items/' . $item, ['state' => -2]);
            $ask('DELETE', 'v1/alfa/items/' . $item);
            $db->setQuery("DELETE FROM `{$p}alfa_items_shipments` WHERE item_id = {$item}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_skus` WHERE item_id = {$item}")->execute();
            // A product's delete records the retirement of its stock units as an operation of its own (the inventory's
            // audit keeps it after the product): the run's product's are the run's.
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'catalog_edit' AND source_id = {$item}")->execute();
            $owned['item'] = 0;
        }

        if ($combinations !== []) {
            $list = implode(',', $combinations);
            $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE combination_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_item_combination_values` WHERE combination_id IN ({$list})")->execute();

            foreach ($languages as $language) {
                foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_item\\_combinations\\_{$language}'")->loadColumn() ?: [] as $table) {
                    $db->setQuery('DELETE FROM ' . $db->quoteName((string) $table) . " WHERE id_item_combination IN ({$list})")->execute();
                }
            }

            $db->setQuery("DELETE FROM `{$p}alfa_item_combinations` WHERE id IN ({$list})")->execute();
            $owned['combinations'] = [];
        }

        $values = array_values(array_filter(array_map('intval', $owned['values']), static fn (int $id): bool => $id > 0));

        if ($values !== []) {
            $list = implode(',', $values);

            foreach ($languages as $language) {
                $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_item_field_values_' . $language) . " WHERE id_item_field_value IN ({$list})")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_item_field_values` WHERE id IN ({$list})")->execute();
            $owned['values'] = [];
        }

        if ((int) $owned['field'] > 0) {
            $db->setQuery("DELETE FROM `{$p}alfa_item_fields` WHERE id = " . (int) $owned['field'])->execute();
            $owned['field'] = 0;
        }

        if ((int) $owned['category'] > 0) {
            $ask('PATCH', 'v1/alfa/categories/' . (int) $owned['category'], ['state' => -2]);
            $ask('DELETE', 'v1/alfa/categories/' . (int) $owned['category']);
            $owned['category'] = 0;
        }

        $methods = array_values(array_filter(array_map('intval', $owned['methods']), static fn (int $id): bool => $id > 0));

        if ($methods !== []) {
            $list = implode(',', $methods);
            $db->setQuery("DELETE FROM `{$p}alfa_items_shipments` WHERE shipment_id IN ({$list})")->execute();

            foreach (['alfa_shipment_categories', 'alfa_shipment_excluded_categories', 'alfa_shipment_manufacturers', 'alfa_shipment_places',
                'alfa_shipment_usergroups', 'alfa_shipment_users', 'alfa_shipment_taxes'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE shipment_id IN ({$list})")->execute();
            }

            foreach ($nameTables as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_shipment IN ({$list})")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_shipments` WHERE id IN ({$list})")->execute();
            $owned['methods'] = [];
        }

        // What the API's writes of the run's product and category wrote to Joomla's action log as the run's user.
        if ($logged !== []) {
            $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $owned['user']
                . ' AND log_date >= ' . $db->quote($began))->execute();
        }
    } finally {
        // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: last,
        // after the API's own deletes of the run's product and category, and even when one of them failed.
        DelayedRuns::withdraw(db: $db, since: $since);
    }
};
register_shutdown_function($teardown);

/** A shipping method of the run's own, offered to no customer: its customers scope names an account that does not exist. */
$nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}users`")->loadResult();
$carrier = static function (string $label, int $state) use ($db, $p, $run, $nameTables, $nobody, &$owned): int {
    $row = (object) [
        'type' => 'standard', 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)', 'params' => '{}', 'price_entry_mode' => 'tax_included',
        'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => $state,
    ];
    $db->insertObject('#__alfa_shipments', $row, 'id');
    $id = (int) $row->id;

    if ($id <= 0) {
        throw new RuntimeException('The shipping method ' . $label . ' was not made.');
    }

    $owned['methods'][] = $id;

    foreach (['alfa_shipment_categories' => ['category_id', 0], 'alfa_shipment_manufacturers' => ['manufacturer_id', 0],
        'alfa_shipment_places' => ['place_id', 0], 'alfa_shipment_usergroups' => ['usergroup_id', 0], 'alfa_shipment_users' => ['user_id', $nobody]] as $table => [$column, $value]) {
        $db->setQuery("INSERT INTO `{$p}{$table}` (shipment_id, {$column}) VALUES ({$id}, {$value})")->execute();
    }

    foreach ($nameTables as $table) {
        $name = (object) ['id_shipment' => $id, 'name' => $run . ' carrier ' . $label];
        $db->insertObject($table, $name);
    }

    return $id;
};

/** A text in every content language, as a write sends it. */
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
// The rows a unit's list holds, read on the second connection: the product's (combination 0) or a combination's.
$rows = static fn (int $itemId, int $combinationId): array => array_map('intval', $oracle->setQuery(
    "SELECT shipment_id FROM `{$p}alfa_items_shipments` WHERE item_id = {$itemId} AND combination_id = {$combinationId} ORDER BY shipment_id",
)->loadColumn() ?: []);

try {
    $a = $carrier('A', 1);
    $b = $carrier('B', 1);
    $c = $carrier('C', 2);
    $d = $carrier('D', 0);
    sort($owned['methods']);

    $category = $ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]);
    $owned['category'] = (int) ($category['json']['data']['id'] ?? 0);
    $currency = (int) $db->setQuery("SELECT id FROM `{$p}alfa_currencies` WHERE number = " . (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 0))->loadResult();
    $made = $ask('POST', 'v1/alfa/items', $named($run . ' product') + [
        'sku' => $run, 'state' => 0, 'manage_stock' => 0, 'id_category_default' => $owned['category'], 'categories' => [$owned['category']],
        'prices' => [['id' => 0, 'value' => '10.00', 'currency_id' => $currency, 'quantity_start' => 1]],
    ]);
    $item = (int) ($made['json']['data']['id'] ?? 0);
    $owned['item'] = $runItem = $item;

    // A fixture that was not made stops the run: nothing is written for an id that is not the run's.
    if ($owned['category'] <= 0 || $item <= 0) {
        throw new RuntimeException('The category or the product was not made: ' . ApiCall::errorTitle($item <= 0 ? $made : $category));
    }

    // The variant field, its two values and the product's two combinations of them, as the price index suites write them.
    $field = (object) ['type' => 'choice', 'informational' => 0, 'required' => 0,
        'show_on_listing' => 0, 'params' => '{}', 'state' => 1, 'ordering' => 0];
    $db->insertObject('#__alfa_item_fields', $field, 'id');
    $owned['field'] = (int) $field->id;
    $variants = [];

    foreach (['S', 'M'] as $n => $label) {
        $value = (object) ['item_field_id' => (int) $field->id, 'params' => '{}', 'state' => 1, 'ordering' => $n];
        $db->insertObject('#__alfa_item_field_values', $value, 'id');
        $owned['values'][] = (int) $value->id;

        foreach ($languages as $language) {
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_field_values_' . $language) . ' (id_item_field_value, name, alias) VALUES ('
                . (int) $value->id . ', ' . $db->quote($label) . ', ' . $db->quote(strtolower($label) . '-' . $value->id) . ')')->execute();
        }

        $combination = (object) ['item_id' => $item, 'signature' => (string) $value->id, 'sku' => $run . '-' . $label, 'default_on' => $n === 0 ? 1 : 0,
            'state' => 1, 'ordering' => $n];
        $db->insertObject('#__alfa_item_combinations', $combination, 'id');

        if ((int) $combination->id <= 0 || (int) $value->id <= 0) {
            throw new RuntimeException('A value or a combination of the run was not made.');
        }

        $owned['combinations'][] = (int) $combination->id;
        $db->setQuery("INSERT INTO `{$p}alfa_item_combination_values` (combination_id, value_id) VALUES (" . (int) $combination->id . ', ' . (int) $value->id . ')')->execute();
        $variants[] = (int) $combination->id;
    }

    check('[IR0] the fixtures: four methods, a category, a product and its two combinations', [
        $a > 0 && $b > 0 && $c > 0 && $d > 0, $owned['category'] > 0, [$made['status'], $item > 0], \count($variants),
    ], [true, true, [201, true], 2]);
    [$small, $medium] = $variants;
    $route = 'v1/alfa/items/' . $item;
    $variantRoute = $route . '/combinations/' . $small;

    // [IR1]
    $read = $ask('GET', $route);
    $own = [];

    foreach ((array) ($attributes($read)['combinations'] ?? []) as $one) {
        $own[(int) $one['id']] = [$one['shipments_scope'] ?? 'absent', \array_key_exists('shipments', $one) ? $one['shipments'] : 'absent'];
    }

    ksort($own);
    $variantRead = $ask('GET', $variantRoute);
    check('[IR1] ★ the product\'s read: shipments_scope all, shipments []', [$read['status'], $attributes($read)['shipments_scope'] ?? 'absent', $attributes($read)['shipments'] ?? 'absent'],
        [200, ItemShipments::ALL, []]);
    check('[IR1] ★ each combination\'s: inherit and null, in the product\'s read and on its route', [$own, $attributes($variantRead)['shipments_scope'] ?? 'absent',
        \array_key_exists('shipments', $attributes($variantRead)) ? $attributes($variantRead)['shipments'] : 'absent'],
        [[$small => [ItemShipments::AS_PRODUCT, null], $medium => [ItemShipments::AS_PRODUCT, null]], ItemShipments::AS_PRODUCT, null]);

    // [IR2]
    $only = $ask('PATCH', $route, ['shipments_scope' => ItemShipments::ONLY, 'shipments' => [$a]]);
    check('[IR2] ★ only with A writes A alone, and the answer reads it', [$only['status'], $errors($only), $attributes($only)['shipments_scope'] ?? null,
        $attributes($only)['shipments'] ?? null, $rows($item, 0)], [200, [], ItemShipments::ONLY, [$a], [$a]]);
    $alone = $ask('PATCH', $route, ['shipments' => [$b, $a]]);
    check('[IR2] ★ shipments alone, [B, A], is read as only', [$alone['status'], $attributes($alone)['shipments_scope'] ?? null, $rows($item, 0)],
        [200, ItemShipments::ONLY, [$a, $b]]);
    $untouched = $ask('PATCH', $route, ['mpn' => $run . '-MPN']);
    check('[IR2] a write that sends neither leaves the list as it is', [$untouched['status'], $rows($item, 0)], [200, [$a, $b]]);
    $every = $ask('PATCH', $route, ['shipments' => []]);
    check('[IR2] ★ shipments [] is every method: no row', [$every['status'], $attributes($every)['shipments_scope'] ?? null, $rows($item, 0)], [200, ItemShipments::ALL, []]);
    $ask('PATCH', $route, ['shipments' => [$a]]);
    $scopeAll = $ask('PATCH', $route, ['shipments_scope' => ItemShipments::ALL]);
    check('[IR2] shipments_scope all alone empties the list', [$scopeAll['status'], $rows($item, 0)], [200, []]);

    // [IR3]
    $ask('PATCH', $route, ['shipments' => [$a]]);
    $missing = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_shipments`")->loadResult();
    $refusals = [
        'only with no method' => $ask('PATCH', $route, ['shipments_scope' => ItemShipments::ONLY, 'shipments' => []]),
        'only with none sent' => $ask('PATCH', $route, ['shipments_scope' => ItemShipments::ONLY]),
        'a scope that is not one' => $ask('PATCH', $route, ['shipments_scope' => 'some']),
        'a scope of a variant' => $ask('PATCH', $route, ['shipments_scope' => ItemShipments::AS_PRODUCT]),
        'a list of text' => $ask('PATCH', $route, ['shipments' => 'A']),
        'null for a product' => $ask('PATCH', $route, ['shipments' => null]),
        'an id of zero' => $ask('PATCH', $route, ['shipments' => [0]]),
        'a method archived' => $ask('PATCH', $route, ['shipments' => [$c]]),
        'a method that does not exist' => $ask('PATCH', $route, ['shipments' => [$a, $missing]]),
    ];
    check('[IR3] ★ refused, each at its pointer', array_map($errors, $refusals), [
        'only with no method' => ['422 /shipments'],
        'only with none sent' => ['422 /shipments'],
        'a scope that is not one' => ['422 /shipments_scope'],
        'a scope of a variant' => ['422 /shipments_scope'],
        'a list of text' => ['422 /shipments'],
        'null for a product' => ['422 /shipments'],
        'an id of zero' => ['422 /shipments'],
        'a method archived' => ['422 /shipments'],
        'a method that does not exist' => ['422 /shipments'],
    ]);
    check('[IR3] ★ the refusals name the methods not taken, and nothing was saved', [
        str_contains(ApiCall::errorTitle($refusals['a method archived']), (string) $c), str_contains(ApiCall::errorTitle($refusals['a method that does not exist']), (string) $missing),
        str_contains(ApiCall::errorTitle($refusals['a method that does not exist']), (string) $a . ','), $rows($item, 0),
    ], [true, true, false, [$a]]);

    $unpublished = $ask('PATCH', $route, ['shipments' => [$d]]);
    check('[IR3] ★ a method not published, which the form offers, marked, is taken', [$unpublished['status'], $errors($unpublished), $rows($item, 0)], [200, [], [$d]]);

    // [IR4] C is archived and the product's list holds it already: a write that names it keeps it.
    ItemShipments::replace(db: $db, itemId: $item, combinationId: 0, shipmentIds: [$a, $c]);
    $held = $ask('PATCH', $route, ['shipments' => [$c]]);
    check('[IR4] ★ a method archived that the list holds already is kept by a write that names it', [$held['status'], $errors($held), $rows($item, 0)], [200, [], [$c]]);

    // [IR5]
    $variantOnly = $ask('PATCH', $variantRoute, ['shipments_scope' => ItemShipments::ONLY, 'shipments' => [$b]]);
    check('[IR5] ★ a variant\'s only with B: B alone on its own rows, read back on its route', [$variantOnly['status'], $errors($variantOnly),
        $attributes($variantOnly)['shipments_scope'] ?? null, $attributes($variantOnly)['shipments'] ?? null, $rows($item, $small), $rows($item, $medium)],
        [200, [], ItemShipments::ONLY, [$b], [$b], []]);
    $variantAll = $ask('PATCH', $variantRoute, ['shipments_scope' => ItemShipments::ALL]);
    check('[IR5] ★ all: the wildcard row, every method whatever the product says', [$variantAll['status'], $attributes($variantAll)['shipments_scope'] ?? null,
        $attributes($variantAll)['shipments'] ?? null, $rows($item, $small)], [200, ItemShipments::ALL, [], [ItemShipments::EVERY_METHOD]]);
    $variantAlone = $ask('PATCH', $variantRoute, ['shipments' => [$a]]);
    $inProduct = [];

    // A combination as the product's own is a null its read carries: a key left out reads absent (?? would read the null
    // as absent too).
    foreach ((array) ($attributes($ask('GET', $route))['combinations'] ?? []) as $one) {
        $inProduct[(int) $one['id']] = \array_key_exists('shipments', $one) ? $one['shipments'] : 'absent';
    }

    check('[IR5] shipments alone is read as only, and the product\'s read carries it', [$variantAlone['status'], $attributes($variantAlone)['shipments_scope'] ?? null,
        $rows($item, $small), $inProduct[$small] ?? 'absent', \array_key_exists($medium, $inProduct) ? $inProduct[$medium] : 'absent'],
        [200, ItemShipments::ONLY, [$a], [$a], null]);
    $variantInherit = $ask('PATCH', $variantRoute, ['shipments' => null]);
    check('[IR5] ★ null is as the product: no row', [$variantInherit['status'], $attributes($variantInherit)['shipments_scope'] ?? null,
        \array_key_exists('shipments', $attributes($variantInherit)) ? $attributes($variantInherit)['shipments'] : 'absent', $rows($item, $small)],
        [200, ItemShipments::AS_PRODUCT, null, []]);
    $ask('PATCH', $variantRoute, ['shipments' => [$a]]);
    check('[IR5] ★ a variant\'s write is refused as the product\'s, nothing saved', [
        $errors($ask('PATCH', $variantRoute, ['shipments_scope' => 'every'])), $errors($ask('PATCH', $variantRoute, ['shipments_scope' => ItemShipments::ONLY, 'shipments' => []])),
        $errors($ask('PATCH', $variantRoute, ['shipments' => [$c]])), $rows($item, $small),
    ], [['422 /shipments_scope'], ['422 /shipments'], ['422 /shipments'], [$a]]);

    // [IR6]
    $graph = $ask('PATCH', $route, ['combinations' => [['values' => [(string) $owned['field'] => (int) $owned['values'][0]], 'shipments' => [$b]]]]);
    check('[IR6] ★ a product\'s write carrying a variant\'s list in its combinations is refused at its pointer, nothing saved', [
        $errors($graph), $rows($item, $small), $rows($item, 0),
    ], [['422 /combinations/0/shipments'], [$a], [$c]]);
} catch (\Throwable $e) {
    check('[IR0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [IR7]
check('[IR7] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId]];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'IR7', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[IR7] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the run's user's lines in the action
// log and the singles and jobs it queued, in any state (ApiCall::close() removes both), and a price context of it,
// which none of its writes makes.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[IR7] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued, in any state, in the shop\'s queue', $runLeft(), []);
check('[IR7] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
check('[IR7] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued', [
    BackgroundTables::planted(db: $db, left: static fn (): array => BackgroundTables::judge(before: $before, after: $census(), prefix: $p)['moved'],
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => $runItem]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], [], []]);

echo "\nitem shipments rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

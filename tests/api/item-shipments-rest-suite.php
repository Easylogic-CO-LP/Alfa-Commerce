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
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another
 * process reads only what is committed, so the fixtures are committed: four shipping methods of the run's own offered
 * to no customer (A and B published, C archived, D not published), an unpublished category and an unpublished product
 * of the run's own made over REST (not tracking stock, so no stock or price is told to anyone), and a variant field of
 * the run's with two values and the product's two combinations of them.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the catalogue, the languages, the permissions), the accounts, the shipping
 * methods and the queue empty; Joomla's other tables empty. Every request's process adopts the run (ApiCallWorker), so
 * what one request writes is there for the next; the run's runner gates are shut, so no request runs the work its
 * writes owe. The run's drop takes every row the suite and its requests wrote (the methods, the category, the product
 * and its variants, the field and its values, the run's user and its token, the action log's lines, the queue's
 * tasks), the one end there is.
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
 *   [IR8] ★ the payment lists on the same base: the product's read gives payments_scope all and payments []; a PATCH
 *         with only and a payment method writes it alone in the payments' table and leaves the shipping list as it
 *         is; [] is every method; a variant's only, its all (the wildcard row 0) and its null as the product; refused
 *         at their pointers as the shipping lists are; a variant's payment list in a product's combinations refused
 *   [IR7] no PHP warning or error in any request; every table of the shop's holds exactly the rows it held, read on a
 *         connection of the census's own under the shop's prefix, no table was made there, and the media folders hold
 *         the files they held; no statement of the run, in any of its processes, named a table outside its prefix
 *         (IsolatedRun::refused())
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun): every table an order reaches under a prefix of its
// own, the configuration with the shop's rows, the rest empty; Joomla's other tables empty. The session's row, if any,
// is the run's own, dropped with its tables.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zitemships', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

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
// The census's own connection; the shop's tables are counted on it by the shop's prefix.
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

echo "A product's and a variant's shipping list over REST\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'IR' . strtoupper(bin2hex(random_bytes(3)));
// The run's Super User and its token, rows of the run's: every request signs in on the run.
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

/** The language tables that hold a kind of method's names: the shipping methods' (id_shipment), the payment methods' (id_payment). */
$namesOf = static fn (string $kind): array => array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$p}alfa_{$kind}s\\_%'")->loadColumn() ?: [], static function (string $table) use ($db, $kind): bool {
    if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
        return false;
    }

    $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

    return \in_array('id_' . $kind, $columns, true) && \in_array('name', $columns, true);
}));
$nameTables = $namesOf('shipment');

$logs = [];

/** One request as a REST client sends it, its PHP problems kept; a body with name_<language> keys goes as translations. */
$ask = static function (string $method, string $route, ?array $body = null, bool $raw = true) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: $raw);
    $logs[] = $answer['log'];

    return $answer;
};

// The run's fixtures, as the arms name them.
$owned = ['category' => 0, 'field' => 0, 'values' => []];

/** A shipping method of the run's own, offered to no customer: its customers scope names an account that does not exist. */
$nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}users`")->loadResult();
$carrier = static function (string $label, int $state) use ($db, $p, $run, $nameTables, $nobody): int {
    $row = (object) [
        'type' => 'standard', 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)', 'params' => '{}', 'price_entry_mode' => 'tax_included',
        'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => $state,
    ];
    $db->insertObject('#__alfa_shipments', $row, 'id');
    $id = (int) $row->id;

    if ($id <= 0) {
        throw new RuntimeException('The shipping method ' . $label . ' was not made.');
    }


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

/** A payment method of the run's own, offered to no customer, as the carriers are: its customers scope names an account that does not exist. */
$payer = static function (string $label, int $state) use ($db, $p, $run, $namesOf, $nobody): int {
    $row = (object) [
        'type' => 'standard', 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)', 'params' => '{}',
        'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => $state,
    ];
    $db->insertObject('#__alfa_payments', $row, 'id');
    $id = (int) $row->id;

    if ($id <= 0) {
        throw new RuntimeException('The payment method ' . $label . ' was not made.');
    }

    foreach (['alfa_payment_categories' => ['category_id', 0], 'alfa_payment_manufacturers' => ['manufacturer_id', 0], 'alfa_payment_places' => ['place_id', 0],
        'alfa_payment_usergroups' => ['usergroup_id', 0], 'alfa_payment_users' => ['user_id', $nobody], 'alfa_payment_shipments' => ['shipment_id', 0]] as $table => [$column, $value]) {
        $db->setQuery("INSERT INTO `{$p}{$table}` (payment_id, {$column}) VALUES ({$id}, {$value})")->execute();
    }

    foreach ($namesOf('payment') as $table) {
        // insertObject() takes its row by reference: a variable, never an expression.
        $name = (object) ['id_payment' => $id, 'name' => $run . ' payment ' . $label];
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

    $category = $ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]);
    $owned['category'] = (int) ($category['json']['data']['id'] ?? 0);
    $currency = (int) $db->setQuery("SELECT id FROM `{$p}alfa_currencies` WHERE number = " . (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 0))->loadResult();
    $made = $ask('POST', 'v1/alfa/items', $named($run . ' product') + [
        'sku' => $run, 'state' => 0, 'manage_stock' => 0, 'id_category_default' => $owned['category'], 'categories' => [$owned['category']],
        'prices' => [['id' => 0, 'value' => '10.00', 'currency_id' => $currency, 'quantity_start' => 1]],
    ]);
    $item = (int) ($made['json']['data']['id'] ?? 0);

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

        $db->setQuery("INSERT INTO `{$p}alfa_item_combination_values` (combination_id, value_id) VALUES (" . (int) $combination->id . ', ' . (int) $value->id . ')')->execute();
        $variants[] = (int) $combination->id;
    }

    // A fixture that was not made has stopped the run above: here, what was made is what the arms need.
    $check('[IR0] the fixtures: four methods, a category, a product and its two combinations', [
        \count(array_unique([$a, $b, $c, $d])), $made['status'], \count(array_unique($variants)),
    ], [4, 201, 2]);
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
    $check('[IR1] ★ the product\'s read: shipments_scope all, shipments []', [$read['status'], $attributes($read)['shipments_scope'] ?? 'absent', $attributes($read)['shipments'] ?? 'absent'],
        [200, ItemMethods::ALL, []]);
    $check('[IR1] ★ each combination\'s: inherit and null, in the product\'s read and on its route', [$own, $attributes($variantRead)['shipments_scope'] ?? 'absent',
        \array_key_exists('shipments', $attributes($variantRead)) ? $attributes($variantRead)['shipments'] : 'absent'],
        [[$small => [ItemMethods::AS_PRODUCT, null], $medium => [ItemMethods::AS_PRODUCT, null]], ItemMethods::AS_PRODUCT, null]);

    // [IR2]
    $only = $ask('PATCH', $route, ['shipments_scope' => ItemMethods::ONLY, 'shipments' => [$a]]);
    $check('[IR2] ★ only with A writes A alone, and the answer reads it', [$only['status'], $errors($only), $attributes($only)['shipments_scope'] ?? null,
        $attributes($only)['shipments'] ?? null, $rows($item, 0)], [200, [], ItemMethods::ONLY, [$a], [$a]]);
    $alone = $ask('PATCH', $route, ['shipments' => [$b, $a]]);
    $check('[IR2] ★ shipments alone, [B, A], is read as only', [$alone['status'], $attributes($alone)['shipments_scope'] ?? null, $rows($item, 0)],
        [200, ItemMethods::ONLY, [$a, $b]]);
    $untouched = $ask('PATCH', $route, ['mpn' => $run . '-MPN']);
    $check('[IR2] a write that sends neither leaves the list as it is', [$untouched['status'], $rows($item, 0)], [200, [$a, $b]]);
    $every = $ask('PATCH', $route, ['shipments' => []]);
    $check('[IR2] ★ shipments [] is every method: no row', [$every['status'], $attributes($every)['shipments_scope'] ?? null, $rows($item, 0)], [200, ItemMethods::ALL, []]);
    $ask('PATCH', $route, ['shipments' => [$a]]);
    $scopeAll = $ask('PATCH', $route, ['shipments_scope' => ItemMethods::ALL]);
    $check('[IR2] shipments_scope all alone empties the list', [$scopeAll['status'], $rows($item, 0)], [200, []]);

    // [IR3]
    $ask('PATCH', $route, ['shipments' => [$a]]);
    $missing = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_shipments`")->loadResult();
    $refusals = [
        'only with no method' => $ask('PATCH', $route, ['shipments_scope' => ItemMethods::ONLY, 'shipments' => []]),
        'only with none sent' => $ask('PATCH', $route, ['shipments_scope' => ItemMethods::ONLY]),
        'a scope that is not one' => $ask('PATCH', $route, ['shipments_scope' => 'some']),
        'a scope of a variant' => $ask('PATCH', $route, ['shipments_scope' => ItemMethods::AS_PRODUCT]),
        'a list of text' => $ask('PATCH', $route, ['shipments' => 'A']),
        'null for a product' => $ask('PATCH', $route, ['shipments' => null]),
        'an id of zero' => $ask('PATCH', $route, ['shipments' => [0]]),
        'a method archived' => $ask('PATCH', $route, ['shipments' => [$c]]),
        'a method that does not exist' => $ask('PATCH', $route, ['shipments' => [$a, $missing]]),
    ];
    $check('[IR3] ★ refused, each at its pointer', array_map($errors, $refusals), [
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
    $check('[IR3] ★ the refusals name the methods not taken, and nothing was saved', [
        str_contains(ApiCall::errorTitle($refusals['a method archived']), (string) $c), str_contains(ApiCall::errorTitle($refusals['a method that does not exist']), (string) $missing),
        str_contains(ApiCall::errorTitle($refusals['a method that does not exist']), (string) $a . ','), $rows($item, 0),
    ], [true, true, false, [$a]]);

    $unpublished = $ask('PATCH', $route, ['shipments' => [$d]]);
    $check('[IR3] ★ a method not published, which the form offers, marked, is taken', [$unpublished['status'], $errors($unpublished), $rows($item, 0)], [200, [], [$d]]);

    // [IR4] C is archived and the product's list holds it already: a write that names it keeps it.
    ItemMethods::replace(db: $db, kind: MethodKind::Shipment, itemId: $item, combinationId: 0, methodIds: [$a, $c]);
    $held = $ask('PATCH', $route, ['shipments' => [$c]]);
    $check('[IR4] ★ a method archived that the list holds already is kept by a write that names it', [$held['status'], $errors($held), $rows($item, 0)], [200, [], [$c]]);

    // [IR5]
    $variantOnly = $ask('PATCH', $variantRoute, ['shipments_scope' => ItemMethods::ONLY, 'shipments' => [$b]]);
    $check('[IR5] ★ a variant\'s only with B: B alone on its own rows, read back on its route', [$variantOnly['status'], $errors($variantOnly),
        $attributes($variantOnly)['shipments_scope'] ?? null, $attributes($variantOnly)['shipments'] ?? null, $rows($item, $small), $rows($item, $medium)],
        [200, [], ItemMethods::ONLY, [$b], [$b], []]);
    $variantAll = $ask('PATCH', $variantRoute, ['shipments_scope' => ItemMethods::ALL]);
    $check('[IR5] ★ all: the wildcard row, every method whatever the product says', [$variantAll['status'], $attributes($variantAll)['shipments_scope'] ?? null,
        $attributes($variantAll)['shipments'] ?? null, $rows($item, $small)], [200, ItemMethods::ALL, [], [ItemMethods::EVERY_METHOD]]);
    $variantAlone = $ask('PATCH', $variantRoute, ['shipments' => [$a]]);
    $inProduct = [];

    // A combination as the product's own is a null its read carries: a key left out reads absent (?? would read the null
    // as absent too).
    foreach ((array) ($attributes($ask('GET', $route))['combinations'] ?? []) as $one) {
        $inProduct[(int) $one['id']] = \array_key_exists('shipments', $one) ? $one['shipments'] : 'absent';
    }

    $check('[IR5] shipments alone is read as only, and the product\'s read carries it', [$variantAlone['status'], $attributes($variantAlone)['shipments_scope'] ?? null,
        $rows($item, $small), $inProduct[$small] ?? 'absent', \array_key_exists($medium, $inProduct) ? $inProduct[$medium] : 'absent'],
        [200, ItemMethods::ONLY, [$a], [$a], null]);
    $variantInherit = $ask('PATCH', $variantRoute, ['shipments' => null]);
    $check('[IR5] ★ null is as the product: no row', [$variantInherit['status'], $attributes($variantInherit)['shipments_scope'] ?? null,
        \array_key_exists('shipments', $attributes($variantInherit)) ? $attributes($variantInherit)['shipments'] : 'absent', $rows($item, $small)],
        [200, ItemMethods::AS_PRODUCT, null, []]);
    $ask('PATCH', $variantRoute, ['shipments' => [$a]]);
    $check('[IR5] ★ a variant\'s write is refused as the product\'s, nothing saved', [
        $errors($ask('PATCH', $variantRoute, ['shipments_scope' => 'every'])), $errors($ask('PATCH', $variantRoute, ['shipments_scope' => ItemMethods::ONLY, 'shipments' => []])),
        $errors($ask('PATCH', $variantRoute, ['shipments' => [$c]])), $rows($item, $small),
    ], [['422 /shipments_scope'], ['422 /shipments'], ['422 /shipments'], [$a]]);

    // [IR6]
    $graph = $ask('PATCH', $route, ['combinations' => [['values' => [(string) $owned['field'] => (int) $owned['values'][0]], 'shipments' => [$b]]]]);
    $check('[IR6] ★ a product\'s write carrying a variant\'s list in its combinations is refused at its pointer, nothing saved', [
        $errors($graph), $rows($item, $small), $rows($item, 0),
    ], [['422 /combinations/0/shipments'], [$a], [$c]]);

    // [IR8] the payment lists, on the same base and the same run.
    $pa = $payer('A', 1);
    $pb = $payer('B', 1);
    $pc = $payer('C', 2);
    $paid = static fn (int $itemId, int $combinationId): array => array_map('intval', $oracle->setQuery(
        "SELECT payment_id FROM `{$p}alfa_items_payments` WHERE item_id = {$itemId} AND combination_id = {$combinationId} ORDER BY payment_id",
    )->loadColumn() ?: []);
    $shipping = $rows($item, 0);
    $paymentRead = $ask('GET', $route);
    $check('[IR8] ★ the product\'s read: payments_scope all, payments []', [$paymentRead['status'], $attributes($paymentRead)['payments_scope'] ?? 'absent', $attributes($paymentRead)['payments'] ?? 'absent'],
        [200, ItemMethods::ALL, []]);
    $paidOnly = $ask('PATCH', $route, ['payments_scope' => ItemMethods::ONLY, 'payments' => [$pa]]);
    $check('[IR8] ★ only with a payment method writes it alone in the payments\' table, the answer reads it, the shipping list stays', [$paidOnly['status'], $errors($paidOnly),
        $attributes($paidOnly)['payments_scope'] ?? null, $attributes($paidOnly)['payments'] ?? null, $paid($item, 0), $rows($item, 0)], [200, [], ItemMethods::ONLY, [$pa], [$pa], $shipping]);
    $paidEvery = $ask('PATCH', $route, ['payments' => []]);
    $check('[IR8] ★ payments [] is every method: no row', [$paidEvery['status'], $attributes($paidEvery)['payments_scope'] ?? null, $paid($item, 0)], [200, ItemMethods::ALL, []]);
    $check('[IR8] ★ refused at their pointers as the shipping lists are, nothing saved', [
        $errors($ask('PATCH', $route, ['payments_scope' => ItemMethods::ONLY, 'payments' => []])),
        $errors($ask('PATCH', $route, ['payments_scope' => ItemMethods::AS_PRODUCT])),
        $errors($ask('PATCH', $route, ['payments' => [$pc]])),
        $errors($ask('PATCH', $route, ['payments' => [$pa], 'shipments' => [$missing]])),
        $paid($item, 0),
    ], [['422 /payments'], ['422 /payments_scope'], ['422 /payments'], ['422 /shipments'], []]);
    $variantPaid = $ask('PATCH', $variantRoute, ['payments_scope' => ItemMethods::ONLY, 'payments' => [$pb]]);
    $check('[IR8] ★ a variant\'s only on its route writes its own rows and is read back', [$variantPaid['status'], $errors($variantPaid),
        $attributes($variantPaid)['payments_scope'] ?? null, $attributes($variantPaid)['payments'] ?? null, $paid($item, $small)], [200, [], ItemMethods::ONLY, [$pb], [$pb]]);
    $variantEvery = $ask('PATCH', $variantRoute, ['payments_scope' => ItemMethods::ALL]);
    $check('[IR8] ★ a variant\'s all is the wildcard row 0, whatever the product says', [$variantEvery['status'], $attributes($variantEvery)['payments_scope'] ?? null,
        $attributes($variantEvery)['payments'] ?? null, $paid($item, $small)], [200, ItemMethods::ALL, [], [ItemMethods::EVERY_METHOD]]);
    $variantAsProduct = $ask('PATCH', $variantRoute, ['payments' => null]);
    $check('[IR8] ★ a variant\'s null is as the product: no row', [$variantAsProduct['status'], $attributes($variantAsProduct)['payments_scope'] ?? null,
        \array_key_exists('payments', $attributes($variantAsProduct)) ? $attributes($variantAsProduct)['payments'] : 'absent', $paid($item, $small)], [200, ItemMethods::AS_PRODUCT, null, []]);
    $paymentGraph = $ask('PATCH', $route, ['combinations' => [['values' => [(string) $owned['field'] => (int) $owned['values'][0]], 'payments' => [$pb]]]]);
    $check('[IR8] ★ a product\'s write carrying a variant\'s payment list in its combinations is refused at its pointer, nothing saved', [
        $errors($paymentGraph), $paid($item, $small), $paid($item, 0),
    ], [['422 /combinations/0/payments'], [], []]);
} catch (\Throwable $e) {
    $check('[IR0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
}

// [IR7]
$check('[IR7] no PHP warning or error in any request', array_values(array_filter(array_merge(...($logs ?: [[]])))), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'IR7');
$check('[IR7] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[IR7] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nitem shipments rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

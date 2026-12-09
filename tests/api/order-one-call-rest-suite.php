<?php

/**
 * AN ORDER IS CREATED IN ONE CALL OVER REST, AND CHANGED, PAID AND SHIPPED OVER REST, BY THE RULES THE ORDER SCREEN
 * KEEPS, as the 2.3.0 changelog says. Each arm names the entries it proves in their own words, in short.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own, mail off in that process
 * (MailOff). A request in another process reads only what is committed, so the fixtures are committed rows of the run's
 * own: two products (copies of a shop product that tracks no stock, OwnProduct), two order statuses (published, as an
 * order may only open in a published one, with no role, no recipient and nothing e-mailed), two payment methods
 * (Standard, unpublished), three shipping methods (offered to no customer: one serving every category, one serving
 * none, one whose charge carries a tax of the run's own that reaches no product), two currencies (one published, one
 * not), and for the update arms a required delivery field of the run's own, made by POST as small-parity-rest-suite
 * SP24 makes checkout fields; it is published for the arms that need it and removed with its column right after them.
 * Every order is a guest's at test@easylogic.gr, placed in a status of the run's own with "silent": true. Everything is
 * removed by id on every exit path, with what the shop derives from it: the products' search words and price index
 * rows (OwnProduct::cleanup()), the delayed run of the shop's checks the run's writes owed (DelayedRuns), and the lines
 * the API's writes left in Joomla's action log, which go with the run's user (ApiCall::close()); what the runner owed
 * for the run's writes stays in the copies of its tables this process and its requests hold (ProcessSeam). Every
 * table is counted again after, and every inventory table must read as it did.
 *
 * THE QUEUE. The run's requests and this process hold the runner's tables as copies (ProcessSeam), so what they owed
 * the background never reached the shop's queue; the end arm reads that the shop's queue holds no single or job of the
 * run's user, in any state, and a job of the run's user written there for a moment, on the census's connection, turns
 * it red.
 *
 *   [OC0]  the fixtures were made
 *   [OC1]  ★ (changelog: an order is created in one call; the parcel of a one-call order carries its lines; creating an
 *          order keeps its customer_note; the client names where an order comes from; an order keeps the other system's
 *          id) POST v1/alfa/orders creates the order in one call: 201 with its Location; its lines with id_item,
 *          quantity, a custom unit price and a manual discount; its parcel carrying the order's lines with their units,
 *          its method, the carrier as carrier_name and the tracking number; its payment with its method, amount,
 *          pending status and transaction_id; customer_note kept; source and the external pair kept; the status it
 *          opened in; the order's methods are the parcel's and the payment's; no id_currency places it in the shop's
 *          default currency
 *   [OC2]  ★ (changelog: the parcel of a one-call order carries its lines) a shipping method that does not deliver a
 *          line refuses the create 409 at /shipment, the reason naming the method and the product; no order is left
 *   [OC3]  ★ (changelog: an order is created in one call; the order's methods follow its payments and parcels) a part
 *          not in its shape 422 (/lines/0/quantity), a part refused 409 (a combination that is not the product's at
 *          /lines/0, a payment beyond what the order owes at /payment), the top-level method keys and the read's lists
 *          422 naming them; no order is left. On an update, lines, shipment and payment are refused 422
 *   [OC4]  ★ (changelog: an order is created in one call; an order placed in the currency its id_currency names; the
 *          client names where an order comes from) a create sent twice makes two orders; an id_currency the shop
 *          publishes places the order in it at the rate the checkout uses (1); no source reads api
 *   [OC5]  ★ (changelog: an order placed in the currency its id_currency names) an id_currency unpublished, unknown or
 *          not an id answers 400 naming the field with the shop's sentence; nothing is created
 *   [OC6]  ★ (changelog: an order keeps the other system's id) one half of the pair alone 422 at the other's pointer; a
 *          source not in its shape 422; the same pair again 409 with meta.existing_id and nothing created; PATCH gives
 *          an order without a pair one once, a change of it 422, another order's pair 409 with meta.existing_id;
 *          filter[external_source] and filter[external_reference] find the orders of the system and the one order of a
 *          pair
 *   [OC7]  ★ (changelog: the client names where an order comes from) storefront, admin and renewal refused 422 at
 *          /source; source not changed by PATCH (422, kept); filter[source] finds the orders of the channel
 *   [OC8]  ★ (changelog: an update without the delivery details) with a required delivery field of the run's own, a
 *          PATCH of customer_note alone 200; a PATCH of the delivery details without it, on an order that holds none,
 *          400 naming it; with it 200; a later PATCH of the details without it 200, the stored value kept; a create
 *          without it 400 naming it, nothing made
 *   [OC9]  ★ (changelog: a guest order's e-mail stays required) a PATCH of a guest order's delivery details that
 *          empties the e-mail is refused 400, the order's e-mail kept
 *   [OC10] ★ (changelog: the delivery details alone keep the invoice details) a PATCH of the delivery details alone
 *          keeps the order's own invoice details and answers them (invoice_address not null); invoice_differs 0
 *          invoices the order to its delivery details
 *   [OC11] ★ (changelog: a refused payment or parcel answers 409 with the reason) a second payment while a pending one
 *          covers what the order owes answers 409 with the sentence naming that pending payment and the order
 *   [OC12] ★ (changelog: the order's methods follow its payments and parcels) the order follows its payments (a
 *          cancelled one replaced by another moves it to the new method, with its name) and its first parcel fills its
 *          shipping method
 *   [OC13] ★ (changelog: the order screen's changes of payments and parcels) PATCH of a payment's method, reference and
 *          note, the order's method following; the amount, the status and a key the window has not refused 422, a
 *          method that does not exist 422; DELETE of a pending payment 200 with the order, the history recording it;
 *          DELETE of a parcel releases its lines, the history recording it
 *   [OC14] ★ (changelog: an order's payments and parcels listed on their own) GET .../payments and .../shipments list
 *          the rows the order's read gives, with page[limit] and page[offset]; an order that does not exist 404
 *   [OC15] ★ (changelog: an order's history) the history is the status changes, newest first, each with from_status and
 *          to_status (id and name), the note to the customer and customer_emailed; the internal note, created_by,
 *          id_order_status and the order's other entries (payments, parcels) are not in it
 *   [OC16] ★ (changelog: each parcel carries its status) a parcel reads its status, shipment_method_name, carrier_name,
 *          shipped, delivered and items (the lines with their units); a cancelled parcel reads cancelled
 *   [OC17] ★ (changelog: carrier written as carrier_name, a note refused) carrier is written as carrier_name, on an add
 *          and on a PATCH; a note is refused 422 naming note, on an add and on a PATCH
 *   [OC18] ★ (changelog: a charge set to 0 or a cut line said in meta.warnings) a parcel charged while another open one
 *          already charges shipping, and a parcel line asked beyond what the line has left, are said in meta.warnings
 *          with code, detail and pointer
 *   [OC19] ★ (changelog: a parcel with no charge on taxed shipping) a parcel with no charge (the method alone, 0.00
 *          alone, 0.00 and 0.00 with another rate) on a method whose shipping is taxed is accepted and takes the tax
 *          that applies, with its rate
 *   [OC20] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *          held, counted on a second connection, and no table of the run is left; no line of the run's user is left in
 *          the action log, which the count leaves out; the run's column is gone from the customers' table; every
 *          inventory table reads as it did; no delayed run of the shop's checks the run's writes owed is left; no shop
 *          row was changed: the run's two order statuses lived in this process's copies of the status tables
 *          (harness/OwnStatuses.php) and in its requests', which adopt them; a search word of the run's product and a
 *          line of the run's user, each left behind for a moment, turn it red
 *
 * Not proved here, each proved elsewhere: an update changes only the fields it sends (order-parity-rest-suite OP12),
 * filter[changed_since] on the orders (order-api-coupons-sync-suite S1), meta.reconciliation on the orders
 * (orders/reconciliation), a renewal line's quantity (order-line-authority-suite).
 *
 * Run from the site root: cd <docroot> && php administrator/components/com_alfa/tests/api/order-one-call-rest-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Session\Session;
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
$conf = $app->getConfig();
// The census's own connection: it reads what is committed, in the real tables, never this process's copies.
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

echo "An order created in one call, changed, paid and shipped over REST\n", str_repeat('=', 70), "\n";

// The REST client acts as the run's own Super User (ApiCall, OwnShop), made before the first count and before this
// process holds a copy of any table.
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());

// Every table's row count, on the second connection.
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
// When the run began: a committed write of the run's (an order's lines, a parcel) can owe the shop's checks a delayed
// run that no id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);
$run = 'OC' . strtoupper(bin2hex(random_bytes(3)));
$tag = strtolower($run);
$logSince = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$languages = array_map(static fn (string $one): string => MultilingualHelper::normaliseTag(tag: $one), MultilingualHelper::getLanguageTags());

/** The language tables of a record kind: <table>_<language> holding its key. */
$languageTables = static function (string $table, string $key) use ($db): array {
    return array_values(array_filter($db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . str_replace('_', '\\_', $table) . "\\_%'")->loadColumn() ?: [], static function (string $one) use ($db, $key): bool {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $one)) {
            return false;
        }

        return \in_array($key, $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($one))->loadColumn() ?: [], true);
    }));
};
$fieldTexts = $languageTables('alfa_form_fields', 'id_formfield');
$paymentTexts = $languageTables('alfa_payments', 'id_payment');
$shipmentTexts = $languageTables('alfa_shipments', 'id_shipment');
$taxTexts = $languageTables('alfa_taxes', 'id_tax');
$itemTexts = $languageTables('alfa_items', 'id_item');

/** A record's name in each of its language tables, every other column the table requires given an empty value. */
$nameRows = static function (array $tables, array $values) use ($db): void {
    foreach ($tables as $table) {
        $row = $values;

        foreach ($db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadObjectList() ?: [] as $column) {
            if (!\array_key_exists($column->Field, $row) && $column->Null === 'NO' && $column->Default === null && !str_contains((string) $column->Extra, 'auto_increment')) {
                $row[$column->Field] = preg_match('/int|decimal|float|double/i', (string) $column->Type) === 1 ? 0 : '';
            }
        }

        $object = (object) $row;
        $db->insertObject($table, $object);
    }
};

/** The tables that hold an order's own rows by id_order, as this site has them. */
$orderTables = array_values(array_filter(
    ['alfa_order_shipment_items', 'alfa_order_item_fields', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_disputes', 'alfa_order_shipments',
        'alfa_order_activity_log', 'alfa_order_cart_rule', 'alfa_order_contributions', 'alfa_order_downloads'],
    static fn (string $table): bool => \in_array('id_order', $db->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== null
        ? ($db->setQuery("SHOW COLUMNS FROM `{$p}{$table}`")->loadColumn() ?: []) : [], true),
));

$logs = [];
// The run's rows, removed by id on every exit path. An empty list skips its statement.
$owned = ['orders' => [], 'addresses' => [], 'fields' => [], 'payments' => [], 'shipments' => [], 'taxes' => [], 'currencies' => []];

/**
 * One request as a REST client sends it, its PHP problems kept. An order a create made is the run's whatever the
 * answer says, and the details records an order's write points at are the run's.
 */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs, &$owned, $db, $p): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    if ($method === 'POST' && $route === 'v1/alfa/orders' && (int) ($answer['json']['data']['id'] ?? 0) > 0) {
        $owned['orders'][] = (int) $answer['json']['data']['id'];
    }

    if (preg_match('#^v1/alfa/orders/(\d+)#', $route, $match) === 1 || ($method === 'POST' && $route === 'v1/alfa/orders' && (int) ($answer['json']['data']['id'] ?? 0) > 0)) {
        $orderId = (int) ($match[1] ?? $answer['json']['data']['id']);

        foreach ($db->setQuery("SELECT id_address_delivery, id_address_invoice FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadRow() ?: [] as $address) {
            if ((int) $address > 0) {
                $owned['addresses'][] = (int) $address;
            }
        }
    }

    return $answer;
};

$userInfoColumns = static fn (): array => array_map('strval', $oracle->setQuery('SHOW COLUMNS FROM ' . $oracle->quoteName($p . 'alfa_user_info'))->loadColumn() ?: []);
// The column the run's delivery field made in the customers' table, named by its own field row.
$runColumns = static function () use ($userInfoColumns, $tag): array {
    return array_values(array_filter($userInfoColumns(), static fn (string $column): bool => str_contains($column, $tag)));
};
$nameColumn = RoleRegistry::column(RoleRegistry::NAME);
$emailColumn = RoleRegistry::column(RoleRegistry::EMAIL);

/** The run's delivery fields and their columns: removed with their texts and pivots. */
$dropFields = static function () use (&$owned, $db, $p, $fieldTexts, $runColumns): void {
    foreach (array_map('intval', $owned['fields']) as $field) {
        foreach ($fieldTexts as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_formfield = {$field}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_form_fields_users` WHERE field_id = {$field}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_form_fields_usergroups` WHERE field_id = {$field}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_form_fields` WHERE id = {$field}")->execute();
    }

    foreach ($runColumns() as $made) {
        $db->setQuery('ALTER TABLE ' . $db->quoteName($p . 'alfa_user_info') . ' DROP COLUMN ' . $db->quoteName($made))->execute();
    }
};

// The task engine's attention notice, which a failed e-mail of the run raises: removed after only when it was not up.
$attentionBefore = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = 'alfa.tasks.attention'")->loadResult() > 0;
$teardown = static function () use (&$owned, $db, $p, $paymentTexts, $shipmentTexts, $taxTexts, $orderTables, $logSince, $since, $api, $attentionBefore, $dropFields, $run, $nameColumn): void {
    $logged = [];
    // The run's orders: every one a create answered, and any that names the run, whatever its create answered.
    $orders = array_values(array_unique(array_filter(array_merge(
        array_map('intval', $owned['orders']),
        array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_orders` WHERE customer_note LIKE " . $db->quote('%' . $run . '%')
            . ' OR customer_name LIKE ' . $db->quote('%' . $run . '%'))->loadColumn() ?: []),
    ))));

    if ($orders !== []) {
        $list = implode(',', $orders);
        $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $orders)) . ')'
            . ' OR url IN (' . implode(',', array_map(static fn (int $id): string => $db->quote('index.php?option=com_alfa&task=order.edit&id=' . $id), $orders)) . ')')->execute();

        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_order\\_item\\_cart\\_rule'")->loadColumn() ?: [] as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName((string) $table) . " WHERE id_order_item IN (SELECT id FROM `{$p}alfa_order_items` WHERE id_order IN ({$list}))")->execute();
        }

        foreach ($orderTables as $table) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->execute();

        if (!$attentionBefore) {
            $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = 'alfa.tasks.attention'")->execute();
        }

        if ((string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_outbound_deliveries'")->loadResult() !== '') {
            $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id IN ({$list})")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id IN ({$list})")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})")->execute();
        $owned['addresses'] = array_merge($owned['addresses'], array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list}) UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
        )->loadColumn() ?: []));
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute();
        $logged = $orders;
    }

    $owned['orders'] = [];
    // The details records of the run's orders: every one their writes pointed at, and any that carries the run's name
    // (a record an order's history names is never written over: a change lands on a new one).
    $addresses = array_values(array_unique(array_filter(array_map('intval', $owned['addresses']))));

    if ($addresses !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute();
    }

    if ($nameColumn !== null) {
        $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE " . $db->quoteName($nameColumn) . ' LIKE ' . $db->quote('%' . $run . '%'))->execute();
    }

    $owned['addresses'] = [];

    // The run's products, after the orders that named them: their rows, their stock ledger and the search terms.
    OwnProduct::cleanup(db: $db);

    $logged = array_merge($logged, array_map('intval', $owned['fields']));
    $dropFields();
    $owned['fields'] = [];

    foreach (array_map('intval', $owned['shipments']) as $method) {
        foreach (['alfa_items_shipments', 'alfa_shipment_categories', 'alfa_shipment_excluded_categories', 'alfa_shipment_manufacturers', 'alfa_shipment_places',
            'alfa_shipment_usergroups', 'alfa_shipment_users', 'alfa_shipment_taxes', 'alfa_payment_shipments'] as $table) {
            if ($db->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== null) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE shipment_id = {$method}")->execute();
            }
        }

        foreach ($shipmentTexts as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_shipment = {$method}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_shipments` WHERE id = {$method}")->execute();
    }

    $owned['shipments'] = [];

    foreach (array_map('intval', $owned['payments']) as $method) {
        $db->setQuery("DELETE FROM `{$p}alfa_payment_shipments` WHERE payment_id = {$method}")->execute();

        foreach ($paymentTexts as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_payment = {$method}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_payments` WHERE id = {$method}")->execute();
    }

    $owned['payments'] = [];

    foreach (array_map('intval', $owned['taxes']) as $tax) {
        foreach (['alfa_tax_categories', 'alfa_tax_places', 'alfa_tax_usergroups', 'alfa_tax_users', 'alfa_tax_manufacturers', 'alfa_shipment_taxes'] as $table) {
            if ($db->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== null) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE tax_id = {$tax}")->execute();
            }
        }

        foreach ($taxTexts as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_tax = {$tax}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_taxes` WHERE id = {$tax}")->execute();
    }

    $owned['taxes'] = [];

    if ($owned['currencies'] !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_currencies` WHERE id IN (" . implode(',', array_map('intval', $owned['currencies'])) . ')')->execute();
        $owned['currencies'] = [];
    }

    // What the API's writes wrote to Joomla's action log as the run's user.
    if ($logged !== []) {
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $api->userId
            . ' AND log_date >= ' . $db->quote($logSince))->execute();
    }

    // Last, after every write above: the delayed runs of the shop's checks the run's writes owed and that have not
    // started.
    DelayedRuns::withdraw(db: $db, since: $since);
};
register_shutdown_function($teardown);

$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
$title = static fn (array $answer): string => ApiCall::errorTitle($answer);
// A key's value as the answer carries it: null when it is there as null, 'absent' when the answer leaves it out. The
// null coalescing operator reads a key sent as null as one left out, so it is not used for these reads.
$keyed = static fn (array $values, string $key): mixed => \array_key_exists($key, $values) ? $values[$key] : 'absent';
$count = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();
// An amount as the read gives it: a money block's amount, or the figure itself.
$money = static fn (mixed $value): string => \is_array($value) ? (string) ($value['amount'] ?? '') : (string) $value;
$figure = static fn (mixed $value): ?float => $value === null ? null : round((float) (\is_array($value) ? ($value['amount'] ?? 0) : $value), 4);
// How many orders carry a customer note: a create refused leaves none.
$madeWith = static fn (string $note): int => $count("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE customer_note = " . $oracle->quote($note));
$stored = static fn (int $orderId, string $column): string => (string) $oracle->setQuery('SELECT ' . $oracle->quoteName($column) . " FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult();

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
/** Whether a text says the key's sentence in one of the site's languages, with these values; null stands for any text. */
$says = static function (string $text, string $key, array $values) use ($sentences): bool {
    foreach ($sentences($key) as $sentence) {
        try {
            $marked = vsprintf($sentence, array_map(static fn (mixed $value): mixed => $value ?? "\x01", $values));
        } catch (\ValueError) {
            continue;
        }

        if (preg_match('/' . str_replace("\x01", '.+?', preg_quote($marked, '/')) . '/u', $text) === 1) {
            return true;
        }
    }

    return false;
};
// The newest row of an order's part (payments, shipments) in an answer.
$newest = static function (array $answer, string $part): array {
    $rows = (array) (($answer['json']['data']['attributes'] ?? [])[$part] ?? []);
    usort($rows, static fn (array $one, array $other): int => (int) $other['id'] <=> (int) $one['id']);

    return (array) ($rows[0] ?? []);
};
$parcelItems = static function (array $parcel): array {
    $items = array_map(static fn (array $item): array => [(int) ($item['id_order_item'] ?? 0), (int) ($item['quantity'] ?? 0)], (array) ($parcel['items'] ?? []));
    sort($items);

    return $items;
};
$warnings = static fn (array $answer): array => array_values(array_map(
    static fn (array $warning): array => ['code' => (string) ($warning['code'] ?? ''), 'detail' => (string) ($warning['detail'] ?? ''), 'pointer' => (string) ($warning['pointer'] ?? '')],
    (array) ($answer['json']['meta']['warnings'] ?? []),
));
$events = static fn (int $orderId, string $event): int => $count("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = " . $oracle->quote($event));

// The run's first product, kept after the teardown for [OC20].
$runItem = 0;

try {
    // A Standard payment method of the run's own, unpublished: staff record its payments, no customer is offered it.
    $paymentMethod = static function (string $label) use ($db, $nameRows, $paymentTexts, $run, &$owned): int {
        $method = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 0];
        $db->insertObject('#__alfa_payments', $method, 'id');
        $owned['payments'][] = $id = (int) $method->id;
        $nameRows($paymentTexts, ['id_payment' => $id, 'name' => $run . ' ' . $label, 'description' => '']);

        return $id;
    };
    // A shipping method of the run's own, offered to no customer (its customers scope names an account that does not
    // exist): $categories null serves every category, [] serves none; $tax names the tax its charge carries. Its
    // shipping tax is fixed, the taxes it names (the column's default, proportional, follows the goods' taxes, which
    // the run's own tax does not reach).
    $nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}users`")->loadResult();
    $shippingMethod = static function (string $label, ?array $categories, int $tax = 0) use ($db, $p, $nameRows, $shipmentTexts, $run, $nobody, &$owned): int {
        $row = (object) ['type' => 'standard', 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)', 'params' => '{}', 'price_entry_mode' => 'tax_included',
            'shipping_tax_mode' => 'fixed', 'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1];
        $db->insertObject('#__alfa_shipments', $row, 'id');
        $owned['shipments'][] = $id = (int) $row->id;

        foreach ($categories ?? [0] as $category) {
            $db->setQuery("INSERT INTO `{$p}alfa_shipment_categories` (shipment_id, category_id) VALUES ({$id}, " . (int) $category . ')')->execute();
        }

        foreach (['alfa_shipment_manufacturers' => ['manufacturer_id', 0], 'alfa_shipment_places' => ['place_id', 0], 'alfa_shipment_usergroups' => ['usergroup_id', 0],
            'alfa_shipment_users' => ['user_id', $nobody]] as $table => [$column, $value]) {
            $db->setQuery("INSERT INTO `{$p}{$table}` (shipment_id, {$column}) VALUES ({$id}, {$value})")->execute();
        }

        if ($tax > 0) {
            $db->setQuery("INSERT INTO `{$p}alfa_shipment_taxes` (shipment_id, tax_id) VALUES ({$id}, {$tax})")->execute();
        }

        $nameRows($shipmentTexts, ['id_shipment' => $id, 'name' => $run . ' ' . $label]);

        return $id;
    };
    // A currency of the run's own, its code one the shop does not use.
    $currency = static function (int $state) use ($db, $p, $run, &$owned): int {
        do {
            $code = 'Q' . \chr(random_int(65, 90)) . \chr(random_int(65, 90));
        } while ((int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE code = " . $db->quote($code))->loadResult() > 0);

        $row = (object) ['name' => $run . ' money ' . $state, 'code' => $code, 'symbol' => $code, 'decimal_place' => 2, 'decimal_separator' => '.',
            'thousand_separator' => ',', 'format_pattern' => '{number} {symbol}', 'ordering' => 0, 'state' => $state, 'created_by' => 0, 'modified_by' => 0];
        $db->insertObject('#__alfa_currencies', $row, 'id');
        $owned['currencies'][] = $id = (int) $row->id;

        return $id;
    };

    // Two order statuses of the run's own (OwnStatuses, quiet): published (an order opens and moves only in a published
    // one), no role, no stock operation, no document, nobody e-mailed, named in every language; in this process's
    // copies, which each request's process adopts (ApiCall).
    $q1 = OwnStatuses::make($db, $run . ' opened');
    $q2 = OwnStatuses::make($db, $run . ' moved');
    $payOne = $paymentMethod('pay one');
    $payTwo = $paymentMethod('pay two');
    // A category no product is in: the run's tax is scoped to it, so it reaches no product's price.
    $ghostCategory = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_categories`")->loadResult();
    $tax = (object) ['value' => '13.000', 'behavior' => 1, 'state' => 1, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0, 'ordering' => 0];
    $db->insertObject('#__alfa_taxes', $tax, 'id');
    $owned['taxes'][] = $taxId = (int) $tax->id;
    $nameRows($taxTexts, ['id_tax' => $taxId, 'name' => $run . ' shipping tax']);
    $db->setQuery("INSERT INTO `{$p}alfa_tax_categories` (tax_id, category_id) VALUES ({$taxId}, {$ghostCategory})")->execute();
    $methodA = $shippingMethod('method A', null);
    $methodB = $shippingMethod('method B', []);
    $methodT = $shippingMethod('method T', null, $taxId);
    $published = $currency(1);
    $unpublished = $currency(0);
    $defaultCurrency = (int) Currency::getDefault()->getId();

    // The lines' products: copies of the shop's first published, priced product that is shipped, has no combination and
    // no option, tracking no stock (OwnProduct). The shop's product is only read. Each copy is named for the run.
    $shopProduct = (int) $db->setQuery(
        "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1 AND i.is_virtual = 0"
        . " AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id)"
        . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_item_combinations` c WHERE c.item_id = i.id)"
        . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_item_option_values` o WHERE o.item_id = i.id) ORDER BY i.id",
        0,
        1,
    )->loadResult();

    if ($shopProduct <= 0) {
        throw new RuntimeException('the shop has no published, priced, shipped product without combinations or options to copy');
    }

    $one = $runItem = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run);
    $two = OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run);

    foreach ([$one => $run . ' product one', $two => $run . ' product two'] as $item => $name) {
        foreach ($itemTexts as $table) {
            $db->setQuery('UPDATE ' . $db->quoteName($table) . ' SET name = ' . $db->quote($name) . " WHERE id_item = {$item}")->execute();
        }
    }

    // The customer's details as a create sends them: every field of the delivery section (and of the invoice section),
    // as the operator's form shows them, each filled as its kind takes it; the e-mail test@easylogic.gr.
    $place = (int) $db->setQuery("SELECT id FROM `{$p}alfa_places` WHERE parent_id = 0 AND state = 1 ORDER BY id", 0, 1)->loadResult();
    $choices = [];
    $form = UserInfoHelper::adminForm(null, 0);

    foreach ($form->getGroup(FieldsHelper::FIELDS_KEY) as $formField) {
        $xml = $form->getFieldXml((string) $formField->fieldname, FieldsHelper::FIELDS_KEY);

        foreach ($xml instanceof SimpleXMLElement ? $xml->option : [] as $candidate) {
            if ((string) $candidate['value'] !== '') {
                $choices[(string) $formField->fieldname] = (string) $candidate['value'];

                break;
            }
        }
    }

    $details = static function (string $context, string $flavour) use ($api, $run, $place, $choices): array {
        $out = [];

        foreach (FieldsHelper::getFields($context, null, (int) $api->userId) as $field) {
            $name = (string) $field->field_name;
            $role = (string) ($field->role ?? '');
            $type = strtolower((string) ($field->type ?? ''));
            $out[$name] = match (true) {
                $role === RoleRegistry::EMAIL => 'test@easylogic.gr',
                $role === RoleRegistry::PHONE || $type === 'tel' => '2101234567',
                $role === RoleRegistry::COUNTRY || $type === 'country' => $place,
                $role === RoleRegistry::POSTCODE => '10431',
                isset($choices[$name]) => $choices[$name],
                default => $run . ' ' . $flavour . ' ' . substr($name, 0, 16),
            };
        }

        return $out;
    };
    $delivery = $details('cart.shipping', 'd');
    $billing = $details('cart.billing', 'b');
    // A text field of the delivery section that is not the name, the e-mail or the postcode, and whose filter keeps a
    // value as it is written: the one a PATCH changes. A field's filter is the shop's choice and the write applies it,
    // so a field kept to letters and digits (alnum), whole numbers, numbers or a phone stores what its filter leaves
    // ("a b" as "ab"), which these arms do not judge; such a field is passed over and named.
    $keepsText = ['', '0', 'string', 'raw', 'safehtml', '\\Joomla\\CMS\\Component\\ComponentHelper::filterText'];
    $textColumn = '';
    $textFilter = '';
    $passedOver = [];

    foreach (FieldsHelper::getFields('cart.shipping', null, (int) $api->userId) as $field) {
        if (!\in_array((string) ($field->type ?? ''), ['text', 'textarea'], true) || \in_array((string) ($field->role ?? ''), [RoleRegistry::NAME, RoleRegistry::EMAIL, RoleRegistry::POSTCODE], true)) {
            continue;
        }

        $params = \is_string($field->params ?? null) ? (json_decode($field->params, true) ?: []) : (array) ($field->params ?? []);
        $filter = (string) ($params['filter'] ?? '');

        if (!\in_array($filter, $keepsText, true)) {
            $passedOver[] = $field->field_name . ' (filter ' . $filter . ')';

            continue;
        }

        $textColumn = (string) $field->field_name;
        $textFilter = $filter;

        break;
    }

    $textColumn = $textColumn !== '' ? $textColumn : (string) $nameColumn;
    echo '  note the details arms write the delivery field ' . $textColumn . ' (filter ' . ($textFilter !== '' ? $textFilter : 'as the field has it') . ')'
        . ($passedOver !== [] ? '; passed over, their filter changing what is written: ' . implode(', ', $passedOver) : '') . "\n";
    /** A create's body: the customer's details, the run's quiet status, nobody told; $more laid over it. */
    $order = static fn (string $note, array $more = []): array => array_replace([
        FieldsHelper::FIELDS_KEY => $delivery, 'customer_note' => $note, 'id_order_status' => $q1, 'silent' => true,
    ], $more);

    check('[OC0] the fixtures: two statuses, two payment methods, three shipping methods, a tax, two currencies, two products, the details', [
        $q1 > 0 && $q2 > 0, $payOne > 0 && $payTwo > 0, $methodA > 0 && $methodB > 0 && $methodT > 0, $taxId > 0, $published > 0 && $unpublished > 0,
        $one > 0 && $two > 0, $place > 0, $emailColumn !== null && ($delivery[$emailColumn] ?? '') === 'test@easylogic.gr', $nameColumn !== null && isset($billing[$nameColumn]),
    ], [true, true, true, true, true, true, true, true, true]);

    // [OC1] The order in one call: two lines, its parcel, its payment, its note, its source and its pair, invoiced to
    // details of its own.
    $o1Note = $run . ' one call';
    $made = $ask('POST', 'v1/alfa/orders', $order($o1Note, [
        'invoice_differs' => 1, FieldsHelper::BILLING_FIELDS_KEY => $billing,
        'source' => 'suite_' . $tag, 'external_source' => 'ext-' . $tag, 'external_reference' => $run . '-1',
        'lines' => [
            ['id_item' => $one, 'quantity' => 2, 'custom_unit_price_tax_incl' => '12.50'],
            ['id_item' => $two, 'quantity' => 1, 'manual_discount_percent' => '10'],
        ],
        'shipment' => ['id_shipment_method' => $methodA, 'shipping_cost_tax_incl' => '0.00', 'tracking_number' => $run . '-T1', 'carrier' => $run . ' carrier'],
        'payment' => ['id_payment_method' => $payOne, 'amount' => '1.00', 'transaction_id' => $run . '-tx1'],
    ]));
    $o1 = (int) ($made['json']['data']['id'] ?? 0);

    if ($o1 <= 0) {
        throw new RuntimeException('the order in one call was not made: ' . $made['status'] . ' ' . $title($made));
    }

    $read = $attributes($made);
    $lines = (array) ($read['lines'] ?? []);
    $lineIds = array_map(static fn (array $line): int => (int) $line['id'], $lines);
    $parcel = (array) (($read['shipments'] ?? [])[0] ?? []);
    $payment = (array) (($read['payments'] ?? [])[0] ?? []);
    $wantItems = [[$lineIds[0] ?? 0, 2], [$lineIds[1] ?? 0, 1]];
    sort($wantItems);
    check('[OC1] ★ (changelog: an order is created in one call) the create answers 201 with its Location, the order whole', [
        $made['status'], str_ends_with((string) ($made['headers']['location'] ?? ''), '/v1/alfa/orders/' . $o1), (int) ($read['id_order_status'] ?? 0),
    ], [201, true, $q1]);
    check('[OC1] ★ (changelog: an order is created in one call) the lines with id_item, quantity, the custom unit price and the manual discount', array_map(static fn (array $line): array => [
        (int) $line['id_item'], (int) $line['quantity'], $figure($line['custom_unit_price_tax_incl'] ?? null), (float) $figure($line['manual_discount_percent'] ?? 0),
    ], $lines), [[$one, 2, 12.5, 0.0], [$two, 1, null, 10.0]]);
    check('[OC1] ★ (changelog: an order is created in one call; the parcel of a one-call order carries its lines) the parcel carries the order\'s lines with their units, its method, the carrier as carrier_name and the tracking number', [
        \count((array) ($read['shipments'] ?? [])), (int) ($parcel['id_shipment_method'] ?? 0), (string) ($parcel['carrier_name'] ?? ''), (string) ($parcel['tracking_number'] ?? ''),
        $parcelItems($parcel),
    ], [1, $methodA, $run . ' carrier', $run . '-T1', $wantItems]);
    check('[OC1] ★ (changelog: an order is created in one call) the payment with its method, amount, pending status and transaction_id', [
        \count((array) ($read['payments'] ?? [])), (int) ($payment['id_payment_method'] ?? 0), $figure($payment['amount'] ?? null), (string) ($payment['transaction_status'] ?? ''),
        (string) ($payment['transaction_id'] ?? ''),
    ], [1, $payOne, 1.0, 'pending', $run . '-tx1']);
    check('[OC1] ★ (changelog: creating an order keeps its customer_note; the client names where an order comes from; an order keeps the other system\'s id; the order\'s methods follow its payments and parcels; an order placed in the currency its id_currency names) customer_note kept, source and the pair kept, the order\'s methods the parcel\'s and the payment\'s, the default currency', [
        $keyed($read, 'customer_note'), $stored($o1, 'customer_note'), $keyed($read, 'source'), [$keyed($read, 'external_source'), $keyed($read, 'external_reference')],
        [(int) ($read['id_payment_method'] ?? 0), (string) ($read['payment_method_name'] ?? '')], [(int) ($read['id_shipment_method'] ?? 0), (string) ($read['shipment_method_name'] ?? '')],
        (int) ($read['id_currency'] ?? 0),
    ], [$o1Note, $o1Note, 'suite_' . $tag, ['ext-' . $tag, $run . '-1'], [$payOne, $run . ' pay one'], [$methodA, $run . ' method A'], $defaultCurrency]);

    // [OC2] A shipping method that serves no category: it delivers neither product.
    $refusedB = $ask('POST', 'v1/alfa/orders', $order($run . ' refused B', ['lines' => [['id_item' => $one, 'quantity' => 1]], 'shipment' => ['id_shipment_method' => $methodB]]));
    check('[OC2] ★ (changelog: the parcel of a one-call order carries its lines) a method that does not deliver a line refuses the create 409 at /shipment, naming the method and the product; no order left', [
        $refusedB['status'], str_starts_with($title($refusedB), '/shipment: '), str_contains($title($refusedB), $run . ' method B'),
        str_contains($title($refusedB), $run . ' product one'), $madeWith($run . ' refused B'),
    ], [409, true, true, true, 0]);

    // [OC3] Parts refused: each create leaves no order.
    $parts = [
        'a quantity of 0' => [['lines' => [['id_item' => $one, 'quantity' => 0]]], 422, '/lines/0/quantity: '],
        'a combination not the product\'s' => [['lines' => [['id_item' => $one, 'quantity' => 1, 'id_combination' => 2000000000]]], 409, '/lines/0: '],
        'a payment beyond what the order owes' => [['lines' => [['id_item' => $one, 'quantity' => 1, 'custom_unit_price_tax_incl' => '5.00']],
            'payment' => ['id_payment_method' => $payOne, 'amount' => '900000.00']], 409, '/payment: '],
    ];
    $got = [];

    foreach ($parts as $what => [$more, $status, $pointer]) {
        $note = $run . ' part ' . $what;
        $answer = $ask('POST', 'v1/alfa/orders', $order($note, $more));
        $got[$what] = [$answer['status'], str_starts_with($title($answer), $pointer), $madeWith($note)];
    }

    check('[OC3] ★ (changelog: an order is created in one call) a part not in its shape 422 at its pointer, a part refused 409 at its pointer; no order left', $got, [
        'a quantity of 0' => [422, true, 0],
        'a combination not the product\'s' => [409, true, 0],
        'a payment beyond what the order owes' => [409, true, 0],
    ]);

    $keys = [];

    foreach (['id_payment_method' => $payOne, 'payment_method_name' => 'x', 'id_shipment_method' => $methodA, 'shipment_method_name' => 'x', 'payments' => [], 'shipments' => [], 'items' => []] as $key => $value) {
        $note = $run . ' key ' . $key;
        $answer = $ask('POST', 'v1/alfa/orders', $order($note, [$key => $value]));
        $keys[$key] = [$answer['status'], str_contains($title($answer), $key), $madeWith($note)];
    }

    check('[OC3] ★ (changelog: an order is created in one call; the order\'s methods follow its payments and parcels) the top-level method keys and the read\'s lists refused 422 naming them; no order left', $keys, array_fill_keys(
        ['id_payment_method', 'payment_method_name', 'id_shipment_method', 'shipment_method_name', 'payments', 'shipments', 'items'],
        [422, true, 0],
    ));

    // [OC4] The same create twice, in the run's published currency, with no source.
    $twiceNote = $run . ' twice';
    $first = $ask('POST', 'v1/alfa/orders', $order($twiceNote, ['id_currency' => $published]));
    $second = $ask('POST', 'v1/alfa/orders', $order($twiceNote, ['id_currency' => $published]));
    $o2 = (int) ($first['json']['data']['id'] ?? 0);
    $o2b = (int) ($second['json']['data']['id'] ?? 0);
    check('[OC4] ★ (changelog: an order is created in one call; an order placed in the currency its id_currency names; the client names where an order comes from) a create sent twice makes two orders, each in the published currency it names at rate 1, its source api', [
        [$first['status'], $second['status']], $o2 > 0 && $o2b > 0 && $o2 !== $o2b, $madeWith($twiceNote),
        [(int) ($attributes($first)['id_currency'] ?? 0), $figure($attributes($first)['conversion_rate'] ?? null), (int) ($attributes($second)['id_currency'] ?? 0)],
        [$keyed($attributes($first), 'source'), $stored($o2, 'source')],
    ], [[201, 201], true, 2, [$published, 1.0, $published], ['api', 'api']]);

    // [OC5] Currencies the shop does not publish.
    $unknown = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_currencies`")->loadResult();
    $currencies = [];

    foreach (['unpublished' => $unpublished, 'unknown' => $unknown, 'not an id' => 'abc'] as $what => $sent) {
        $note = $run . ' currency ' . $what;
        $answer = $ask('POST', 'v1/alfa/orders', $order($note, ['id_currency' => $sent]));
        $currencies[$what] = [$answer['status'], $says($title($answer), 'COM_ALFA_ORDER_ERROR_CURRENCY_NOT_PUBLISHED', [(string) $sent]), $madeWith($note)];
    }

    check('[OC5] ★ (changelog: an order placed in the currency its id_currency names) an id_currency unpublished, unknown or not an id answers 400 naming the field with the shop\'s sentence; nothing created', $currencies, [
        'unpublished' => [400, true, 0], 'unknown' => [400, true, 0], 'not an id' => [400, true, 0],
    ]);

    // [OC6] The external pair.
    $halves = [
        'external_reference alone' => [['external_reference' => $run . '-h'], '/external_source: '],
        'external_source alone' => [['external_source' => 'ext-' . $tag], '/external_reference: '],
        'a source not in its shape' => [['external_source' => 'Not A Source', 'external_reference' => $run . '-s'], '/external_source: '],
    ];
    $got = [];

    foreach ($halves as $what => [$more, $pointer]) {
        $note = $run . ' pair ' . $what;
        $answer = $ask('POST', 'v1/alfa/orders', $order($note, $more));
        $got[$what] = [$answer['status'], str_starts_with($title($answer), $pointer), $madeWith($note)];
    }

    $again = $ask('POST', 'v1/alfa/orders', $order($run . ' pair again', ['external_source' => 'ext-' . $tag, 'external_reference' => $run . '-1']));
    check('[OC6] ★ (changelog: an order keeps the other system\'s id) one half alone 422 at the other\'s pointer, a source not in its shape 422; the same pair again 409 with meta.existing_id; nothing created', [
        $got, $again['status'], (int) ($again['json']['meta']['existing_id'] ?? 0), $madeWith($run . ' pair again'),
    ], [array_fill_keys(array_keys($halves), [422, true, 0]), 409, $o1, 0]);

    $taken = $ask('PATCH', 'v1/alfa/orders/' . $o2, ['external_source' => 'ext-' . $tag, 'external_reference' => $run . '-1']);
    $given = $ask('PATCH', 'v1/alfa/orders/' . $o2, ['external_source' => 'ext-' . $tag, 'external_reference' => $run . '-2']);
    $changed = $ask('PATCH', 'v1/alfa/orders/' . $o2, ['external_source' => 'ext-' . $tag, 'external_reference' => $run . '-3']);
    check('[OC6] ★ (changelog: an order keeps the other system\'s id) PATCH with another order\'s pair 409 (meta.existing_id); a pair given once 200; a change of it 422; the stored pair the one given', [
        $taken['status'], (int) ($taken['json']['meta']['existing_id'] ?? 0), $given['status'], [$keyed($attributes($given), 'external_source'), $keyed($attributes($given), 'external_reference')],
        $changed['status'], str_starts_with($title($changed), '/external_reference: '), $stored($o2, 'external_reference'),
    ], [409, $o1, 200, ['ext-' . $tag, $run . '-2'], 422, true, $run . '-2']);

    $listed = static function (string $query) use ($ask): array {
        $ids = array_map(static fn (array $row): int => (int) $row['id'], (array) ($ask('GET', 'v1/alfa/orders?' . $query . '&page[limit]=100')['json']['data'] ?? []));
        sort($ids);

        return $ids;
    };
    $pairOrders = [$o1, $o2];
    sort($pairOrders);
    check('[OC6] ★ (changelog: an order keeps the other system\'s id) filter[external_source] finds the system\'s orders, with filter[external_reference] the one order of a pair', [
        $listed('filter[external_source]=' . rawurlencode('ext-' . $tag)),
        $listed('filter[external_source]=' . rawurlencode('ext-' . $tag) . '&filter[external_reference]=' . rawurlencode($run . '-2')),
    ], [$pairOrders, [$o2]]);

    // [OC7] The source.
    $sources = [];

    foreach (['storefront', 'admin', 'renewal'] as $core) {
        $note = $run . ' source ' . $core;
        $answer = $ask('POST', 'v1/alfa/orders', $order($note, ['source' => $core]));
        $sources[$core] = [$answer['status'], str_starts_with($title($answer), '/source: '), $madeWith($note)];
    }

    $resourced = $ask('PATCH', 'v1/alfa/orders/' . $o1, ['source' => 'other_' . $tag]);
    check('[OC7] ★ (changelog: the client names where an order comes from) core\'s sources refused 422 at /source; source not changed by PATCH (422, kept); filter[source] finds the channel\'s orders', [
        $sources, $resourced['status'], $stored($o1, 'source'), $listed('filter[source]=' . rawurlencode('suite_' . $tag)),
    ], [array_fill_keys(['storefront', 'admin', 'renewal'], [422, true, 0]), 422, 'suite_' . $tag, [$o1]]);

    $updates = [];

    foreach (['lines' => [['id_item' => $one, 'quantity' => 1]], 'shipment' => ['id_shipment_method' => $methodA], 'payment' => ['id_payment_method' => $payOne, 'amount' => '1.00']] as $key => $value) {
        $updates[$key] = $ask('PATCH', 'v1/alfa/orders/' . $o2, [$key => $value])['status'];
    }

    check('[OC3] ★ (changelog: an order is created in one call) lines, shipment and payment on an update refused 422', $updates, ['lines' => 422, 'shipment' => 422, 'payment' => 422]);

    // [OC8] A required delivery field of the run's own, made by POST as the list's New makes one; published and
    // required in the delivery section, for the arms below only.
    $madeField = $ask('POST', 'v1/alfa/formfields', [
        'translations' => array_fill_keys($languages, ['name' => $run . ' code', 'field_label' => $run . ' code']),
        'type' => 'text', 'field_name' => 'oc_' . $tag . '_code', 'state' => 1, 'registration' => 0, 'billing' => 0, 'shipping' => 2,
    ]);
    $fieldId = (int) ($madeField['json']['data']['id'] ?? 0);

    if ($fieldId > 0) {
        $owned['fields'][] = $fieldId;
    }

    $runColumn = (string) $db->setQuery("SELECT field_name FROM `{$p}alfa_form_fields` WHERE id = {$fieldId}")->loadResult();
    $namesField = static fn (array $answer): bool => str_contains($title($answer), $run . ' code') || ($runColumn !== '' && str_contains($title($answer), $runColumn));
    $deliveryValue = static fn (int $orderId, string $column): string => (string) $oracle->setQuery('SELECT ' . $oracle->quoteName($column) . " FROM `{$p}alfa_user_info` WHERE id = (SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id = {$orderId})")->loadResult();
    check('[OC8] the run\'s required delivery field was made, its column in the customers\' table', [$madeField['status'], $fieldId > 0, \in_array($runColumn, $userInfoColumns(), true)], [201, true, true]);

    $noteOnly = $ask('PATCH', 'v1/alfa/orders/' . $o1, ['customer_note' => $o1Note . ' changed']);
    $without = $ask('PATCH', 'v1/alfa/orders/' . $o1, [FieldsHelper::FIELDS_KEY => [$textColumn => $run . ' first move']]);
    $with = $ask('PATCH', 'v1/alfa/orders/' . $o1, [FieldsHelper::FIELDS_KEY => [$runColumn => $run . '-v']]);
    $kept = $ask('PATCH', 'v1/alfa/orders/' . $o1, [FieldsHelper::FIELDS_KEY => [$textColumn => $run . ' second move']]);
    check('[OC8] ★ (changelog: an update without the delivery details) a PATCH of customer_note alone 200; the details without the required field, on an order holding none, 400 naming it; with it 200; without it later 200, its value kept', [
        $noteOnly['status'], $stored($o1, 'customer_note'), $without['status'], $namesField($without), $with['status'], $kept['status'],
        $deliveryValue($o1, $runColumn), $deliveryValue($o1, $textColumn),
    ], [200, $o1Note . ' changed', 400, true, 200, 200, $run . '-v', $run . ' second move']);

    $noField = $ask('POST', 'v1/alfa/orders', $order($run . ' no field'));
    check('[OC8] ★ (changelog: an update without the delivery details) a create without the required field 400 naming it; nothing made', [$noField['status'], $namesField($noField), $madeWith($run . ' no field')], [400, true, 0]);

    // [OC10] The PATCH above sent the delivery details alone: the order keeps its own invoice details.
    $keptRead = $attributes($kept);
    check('[OC10] ★ (changelog: the delivery details alone keep the invoice details) a PATCH of the delivery details alone keeps the order\'s own invoice details and answers them', [
        \is_array($keptRead['invoice_address'] ?? null), (string) (($keptRead['invoice_address'] ?? [])[$nameColumn] ?? ''),
        (int) $stored($o1, 'id_address_invoice') !== (int) $stored($o1, 'id_address_delivery'),
    ], [true, (string) $billing[$nameColumn], true]);

    // The run's field goes now, its column with it: the orders below are made without it.
    $dropFields();
    $owned['fields'] = [];
    check('[OC8] the run\'s field and its column are gone', [$count("SELECT COUNT(*) FROM `{$p}alfa_form_fields` WHERE id = {$fieldId}"), $runColumns()], [0, []]);

    // [OC9] A guest order's e-mail.
    $emptied = $ask('PATCH', 'v1/alfa/orders/' . $o1, [FieldsHelper::FIELDS_KEY => [$emailColumn => '']]);
    check('[OC9] ★ (changelog: a guest order\'s e-mail stays required) a PATCH of the delivery details that empties a guest order\'s e-mail is refused 400, the e-mail kept', [
        $emptied['status'], $stored($o1, 'customer_email'), $deliveryValue($o1, (string) $emailColumn),
    ], [400, 'test@easylogic.gr', 'test@easylogic.gr']);

    $toDelivery = $ask('PATCH', 'v1/alfa/orders/' . $o1, ['invoice_differs' => 0, FieldsHelper::FIELDS_KEY => [$textColumn => $run . ' third move']]);
    check('[OC10] ★ (changelog: the delivery details alone keep the invoice details) invoice_differs 0 invoices the order to its delivery details', [
        $toDelivery['status'], $keyed($attributes($toDelivery), 'invoice_address'), (int) $stored($o1, 'id_address_invoice') === (int) $stored($o1, 'id_address_delivery'),
    ], [200, null, true]);

    // [OC11] [OC12] [OC13] [OC14] [OC15] An order of one line, its payments and its parcel added over REST.
    $o3 = (int) ($ask('POST', 'v1/alfa/orders', $order($run . ' paid', ['lines' => [['id_item' => $one, 'quantity' => 1, 'custom_unit_price_tax_incl' => '25.00']]]))['json']['data']['id'] ?? 0);

    if ($o3 <= 0) {
        throw new RuntimeException('the order to pay was not made');
    }

    $route = 'v1/alfa/orders/' . $o3;
    $o3Line = (int) ((($attributes($ask('GET', $route))['lines'] ?? [])[0] ?? [])['id'] ?? 0);
    $owed = $money($attributes($ask('GET', $route))['order_total'] ?? '');
    $pendingAnswer = $ask('POST', $route . '/payments', ['id_payment_method' => $payOne, 'amount' => $owed, 'transaction_status' => 'pending']);
    $pending = (int) ($newest($pendingAnswer, 'payments')['id'] ?? 0);
    $second = $ask('POST', $route . '/payments', ['id_payment_method' => $payTwo, 'amount' => '1.00', 'transaction_status' => 'pending']);
    check('[OC11] ★ (changelog: a refused payment or parcel answers 409 with the reason) a second payment while a pending one covers what the order owes answers 409 with the sentence naming that payment and the order', [
        $pendingAnswer['status'], $pending > 0, $second['status'], $says($title($second), 'COM_ALFA_PAYMENT_REFUSED_OPEN_ATTEMPT', [null, (string) $o3, $pending, null]),
        $count("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$o3}"),
    ], [200, true, 409, true, 1]);

    $cancelled = $ask('POST', $route . '/payments/' . $pending . '/settle', ['to_status' => 'cancelled']);
    $replaced = $ask('POST', $route . '/payments', ['id_payment_method' => $payTwo, 'amount' => '1.00', 'transaction_status' => 'pending']);
    $latest = (int) ($newest($replaced, 'payments')['id'] ?? 0);
    $shipped = $ask('POST', $route . '/shipments', ['id_shipment_method' => $methodA, 'items' => [['id_order_item' => $o3Line, 'quantity' => 1]]]);
    $o3Parcel = (int) ($newest($shipped, 'shipments')['id'] ?? 0);
    check('[OC12] ★ (changelog: the order\'s methods follow its payments and parcels) the order follows its payments (the pending one cancelled, the new one\'s method and name) and its first parcel fills its shipping method', [
        (int) ($attributes($pendingAnswer)['id_payment_method'] ?? 0), $cancelled['status'], $replaced['status'],
        [(int) ($attributes($replaced)['id_payment_method'] ?? 0), (string) ($attributes($replaced)['payment_method_name'] ?? '')],
        $shipped['status'], [(int) ($attributes($shipped)['id_shipment_method'] ?? 0), (string) ($attributes($shipped)['shipment_method_name'] ?? '')],
    ], [$payOne, 200, 200, [$payTwo, $run . ' pay two'], 200, [$methodA, $run . ' method A']]);

    // [OC14] The lists of the order's payments and parcels.
    $readNow = $attributes($ask('GET', $route));
    $asRows = static function (array $rows): array {
        return array_map(static function (array $row): array {
            $row['id'] = (int) ($row['id'] ?? 0);
            ksort($row);

            return $row;
        }, array_values($rows));
    };
    $listRows = static fn (array $answer): array => $asRows(array_map(
        static fn (array $resource): array => ['id' => (int) ($resource['id'] ?? 0)] + (array) ($resource['attributes'] ?? []),
        (array) ($answer['json']['data'] ?? []),
    ));
    $paymentsList = $ask('GET', $route . '/payments');
    $shipmentsList = $ask('GET', $route . '/shipments');
    $firstPage = $ask('GET', $route . '/payments?page[limit]=1');
    $secondPage = $ask('GET', $route . '/payments?page[limit]=1&page[offset]=1');
    $readPayments = $asRows((array) ($readNow['payments'] ?? []));
    check('[OC14] ★ (changelog: an order\'s payments and parcels listed on their own) the payments and the parcels listed with the values the order\'s read gives them; a page of one and the next', [
        $paymentsList['status'], json_encode($listRows($paymentsList)) === json_encode($readPayments), \count($readPayments),
        $shipmentsList['status'], json_encode($listRows($shipmentsList)) === json_encode($asRows((array) ($readNow['shipments'] ?? []))),
        array_map(static fn (array $row): int => $row['id'], $listRows($firstPage)), array_map(static fn (array $row): int => $row['id'], $listRows($secondPage)),
    ], [200, true, 2, 200, true, [$readPayments[0]['id'] ?? 0], [$readPayments[1]['id'] ?? 0]]);
    $missing = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}alfa_orders`")->loadResult();
    check('[OC14] ★ (changelog: an order\'s payments and parcels listed on their own) an order that does not exist answers 404 on both lists', [
        $ask('GET', 'v1/alfa/orders/' . $missing . '/payments')['status'], $ask('GET', 'v1/alfa/orders/' . $missing . '/shipments')['status'],
    ], [404, 404]);

    // [OC13] The payment window's changes, and the removals.
    $paymentRoute = $route . '/payments/' . $latest;
    $retold = $ask('PATCH', $paymentRoute, ['transaction_id' => $run . '-tx2', 'note' => $run . ' paid note']);
    $remethod = $ask('PATCH', $paymentRoute, ['id_payment_method' => $payOne]);
    $refusedKeys = [
        'amount' => $ask('PATCH', $paymentRoute, ['amount' => '2.00'])['status'],
        'transaction_status' => $ask('PATCH', $paymentRoute, ['transaction_status' => 'completed'])['status'],
        'a method that does not exist' => $ask('PATCH', $paymentRoute, ['id_payment_method' => 2000000000])['status'],
    ];
    $row = $oracle->setQuery("SELECT id_payment_method, transaction_id, note, amount, transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$latest}")->loadAssoc() ?: [];
    check('[OC13] ★ (changelog: the order screen\'s changes of payments and parcels) a payment\'s reference, note and method changed by PATCH, the order\'s method following; the amount, the status and an unknown method refused 422, nothing of them written', [
        $retold['status'], $remethod['status'], (int) ($attributes($remethod)['id_payment_method'] ?? 0), $refusedKeys,
        [(int) ($row['id_payment_method'] ?? 0), (string) ($row['transaction_id'] ?? ''), (string) ($row['note'] ?? ''), round((float) ($row['amount'] ?? 0), 2), (string) ($row['transaction_status'] ?? '')],
    ], [200, 200, $payOne, ['amount' => 422, 'transaction_status' => 422, 'a method that does not exist' => 422], [$payOne, $run . '-tx2', $run . ' paid note', 1.0, 'pending']]);

    $paymentGone = $ask('DELETE', $paymentRoute);
    $parcelGone = $ask('DELETE', $route . '/shipments/' . $o3Parcel);
    check('[OC13] ★ (changelog: the order screen\'s changes of payments and parcels) DELETE of a pending payment and of a parcel answer 200 with the order; the parcel\'s lines released; the history records each', [
        $paymentGone['status'], (int) ($paymentGone['json']['data']['id'] ?? 0), $count("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id = {$latest}"),
        $parcelGone['status'], \count((array) ($attributes($parcelGone)['shipments'] ?? [])), $count("SELECT COUNT(*) FROM `{$p}alfa_order_shipment_items` WHERE id_order = {$o3}"),
        $events($o3, 'payment.deleted'), $events($o3, 'shipment.deleted'),
    ], [200, $o3, 0, 200, 0, 0, 1, 1]);

    // [OC15] Two status changes, the first with an internal note and a note to the customer.
    $moved = $ask('POST', $route . '/status', ['id_order_status' => $q2, 'note' => $run . ' internal', 'note_to_customer' => $run . ' to the customer', 'silent' => true]);
    $back = $ask('POST', $route . '/status', ['id_order_status' => $q1, 'silent' => true]);
    $history = (array) ($attributes($back)['history'] ?? []);
    $step = static fn (array $entry): array => [
        (string) ($entry['kind'] ?? ''), (int) (($entry['from_status'] ?? [])['id'] ?? 0), (string) (($entry['from_status'] ?? [])['name'] ?? ''),
        (int) (($entry['to_status'] ?? [])['id'] ?? 0), (string) (($entry['to_status'] ?? [])['name'] ?? ''), $keyed($entry, 'note'), $keyed($entry, 'customer_emailed'),
        isset($entry['id'], $entry['created']),
    ];
    $kinds = array_values(array_unique(array_map(static fn (array $entry): string => (string) ($entry['kind'] ?? ''), $history)));
    $leaked = array_values(array_filter($history, static fn (array $entry): bool => \array_key_exists('id_order_status', $entry) || \array_key_exists('created_by', $entry)));
    check('[OC15] ★ (changelog: an order\'s history) the history is the status changes, newest first, each with from_status and to_status, the note to the customer and customer_emailed', [
        $moved['status'], $back['status'], $step((array) ($history[0] ?? [])), $step((array) ($history[1] ?? [])),
    ], [200, 200, ['status_change', $q2, $run . ' moved', $q1, $run . ' opened', null, false, true], ['status_change', $q1, $run . ' opened', $q2, $run . ' moved', $run . ' to the customer', false, true]]);
    check('[OC15] ★ (changelog: an order\'s history) the internal note, created_by, id_order_status and the order\'s other entries (payments, parcels) are not in it', [
        array_values(array_diff($kinds, ['status_change', 'status_email_again'])), str_contains((string) json_encode($history), $run . ' internal'), $leaked,
    ], [[], false, []]);

    // [OC16] [OC17] [OC18] An order of one line of three units, its parcels added over REST.
    $o4 = (int) ($ask('POST', 'v1/alfa/orders', $order($run . ' parcels', ['lines' => [['id_item' => $one, 'quantity' => 3, 'custom_unit_price_tax_incl' => '10.00']]]))['json']['data']['id'] ?? 0);

    if ($o4 <= 0) {
        throw new RuntimeException('the order to ship was not made');
    }

    $route = 'v1/alfa/orders/' . $o4;
    $o4Line = (int) ((($attributes($ask('GET', $route))['lines'] ?? [])[0] ?? [])['id'] ?? 0);
    $firstParcel = $ask('POST', $route . '/shipments', ['id_shipment_method' => $methodA, 'carrier' => $run . ' courier', 'tracking_number' => $run . '-T4',
        'shipping_cost_tax_incl' => '5.00', 'items' => [['id_order_item' => $o4Line, 'quantity' => 1]]]);
    $s1 = $newest($firstParcel, 'shipments');
    check('[OC16] ★ (changelog: each parcel carries its status) a parcel reads its status, its method\'s name, carrier_name, shipped, delivered and its lines with their units', [
        $firstParcel['status'], (string) ($s1['status'] ?? ''), (string) ($s1['shipment_method_name'] ?? ''), \array_key_exists('shipped', $s1), \array_key_exists('delivered', $s1),
        $parcelItems($s1), (string) ($s1['tracking_number'] ?? ''),
    ], [200, 'pending', $run . ' method A', true, true, [[$o4Line, 1]], $run . '-T4']);
    check('[OC17] ★ (changelog: carrier written as carrier_name, a note refused) carrier is written as the parcel\'s carrier_name', [(string) ($s1['carrier_name'] ?? ''), (string) $oracle->setQuery(
        "SELECT carrier_name FROM `{$p}alfa_order_shipments` WHERE id = " . (int) ($s1['id'] ?? 0),
    )->loadResult()], [$run . ' courier', $run . ' courier']);

    $parcelsBefore = $count("SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order = {$o4}");
    $noted = $ask('POST', $route . '/shipments', ['id_shipment_method' => $methodA, 'note' => $run . ' parcel note']);
    $patchedNote = $ask('PATCH', $route . '/shipments/' . (int) ($s1['id'] ?? 0), ['note' => $run . ' parcel note']);
    $recarried = $ask('PATCH', $route . '/shipments/' . (int) ($s1['id'] ?? 0), ['carrier' => $run . ' other courier']);
    check('[OC17] ★ (changelog: carrier written as carrier_name, a note refused) a note refused 422 naming note, on an add and on a PATCH, nothing written; carrier on a PATCH written as carrier_name', [
        $noted['status'], str_contains($title($noted), 'note'), $patchedNote['status'], str_contains($title($patchedNote), 'note'),
        $count("SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order = {$o4}") === $parcelsBefore,
        $recarried['status'], (string) $oracle->setQuery("SELECT carrier_name FROM `{$p}alfa_order_shipments` WHERE id = " . (int) ($s1['id'] ?? 0))->loadResult(),
    ], [422, true, 422, true, true, 200, $run . ' other courier']);

    $secondParcel = $ask('POST', $route . '/shipments', ['id_shipment_method' => $methodA, 'shipping_cost_tax_incl' => '3.00', 'items' => [['id_order_item' => $o4Line, 'quantity' => 5]]]);
    $s2 = $newest($secondParcel, 'shipments');
    $byCode = [];

    foreach ($warnings($secondParcel) as $warning) {
        $byCode[$warning['code']] = $warning;
    }

    check('[OC18] ★ (changelog: a charge set to 0 or a cut line said in meta.warnings) the charge set to 0 under another open parcel\'s charge, and the line cut to what it has left, said in meta.warnings with code, detail and pointer', [
        $secondParcel['status'], $figure($s2['shipping_cost_tax_incl'] ?? null), $parcelItems($s2),
        ($byCode['shipping_charged_once']['pointer'] ?? ''), $says((string) ($byCode['shipping_charged_once']['detail'] ?? ''), 'COM_ALFA_SHIPMENT_CHARGED_ONCE', [$o4]),
        ($byCode['quantity_cut']['pointer'] ?? ''), $says((string) ($byCode['quantity_cut']['detail'] ?? ''), 'COM_ALFA_SHIPMENT_QUANTITY_CUT', [$o4Line, 5, 2]),
    ], [200, 0.0, [[$o4Line, 2]], '/shipping_cost_tax_incl', true, '/items', true]);

    $cancelledParcel = $ask('PATCH', $route . '/shipments/' . (int) ($s1['id'] ?? 0), ['status' => 'cancelled']);
    $statuses = [];

    foreach ((array) ($attributes($cancelledParcel)['shipments'] ?? []) as $parcelRow) {
        $statuses[(int) $parcelRow['id']] = (string) ($parcelRow['status'] ?? '');
    }

    check('[OC16] ★ (changelog: each parcel carries its status) a cancelled parcel is told from an open one', [$cancelledParcel['status'], $statuses[(int) ($s1['id'] ?? 0)] ?? '', $statuses[(int) ($s2['id'] ?? 0)] ?? ''], [200, 'cancelled', 'pending']);

    // [OC19] A method whose charge carries the run's tax, the order's parcels free.
    $taxed = $ask('POST', 'v1/alfa/orders', $order($run . ' taxed', ['lines' => [['id_item' => $one, 'quantity' => 1, 'custom_unit_price_tax_incl' => '10.00']],
        'shipment' => ['id_shipment_method' => $methodT]]));
    $o5 = (int) ($taxed['json']['data']['id'] ?? 0);
    $route = 'v1/alfa/orders/' . $o5;
    $zero = $ask('POST', $route . '/shipments', ['id_shipment_method' => $methodT, 'shipping_cost_tax_incl' => '0.00']);
    $otherRate = $ask('POST', $route . '/shipments', ['id_shipment_method' => $methodT, 'shipping_cost_tax_incl' => '0.00', 'shipping_cost_tax_excl' => '0.00', 'shipping_tax_rate' => '5']);
    $rateOf = static fn (array $parcel): array => [$figure($parcel['shipping_cost_tax_incl'] ?? null), $figure($parcel['shipping_tax_rate'] ?? null)];
    check('[OC19] ★ (changelog: a parcel with no charge on taxed shipping) a parcel with no charge on a method whose shipping is taxed is accepted and takes the tax that applies with its rate: the method alone, 0.00 alone, 0.00 and 0.00 with another rate', [
        [$taxed['status'], $rateOf((array) (($attributes($taxed)['shipments'] ?? [])[0] ?? []))],
        [$zero['status'], $rateOf($newest($zero, 'shipments'))],
        [$otherRate['status'], $rateOf($newest($otherRate, 'shipments'))],
    ], [[201, [0.0, 13.0]], [200, [0.0, 13.0]], [200, [0.0, 13.0]]]);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [OC20]
check('[OC20] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'OC20');
check('[OC20] nothing of the run is left: every table holds exactly the rows it held, and no table of this run is left (' . \count($before) . ' read on a second connection)' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[OC20] the run\'s column is gone from the customers\' table', $runColumns(), []);
check('[OC20] every inventory table reads as it did before the run\'s products were made', OwnProduct::asFound(), []);
check('[OC20] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
check('[OC20] no shop row was changed: the run\'s two statuses lived in this process and its requests\' only', ProcessSeam::untouched(), []);
// What the shop derives from the run's rows in the tables the count leaves out, beside the runner's own, which this
// process and its requests held as copies: the run's user's lines in the action log (and a price context of it, which
// none of its writes makes).
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: ['user_id' => [$api->userId], 'created_by' => [$api->userId]]);
check('[OC20] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued, in any state, in the shop\'s queue', $runLeft(), []);
check('[OC20] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued in the shop\'s queue', [
    BackgroundTables::planted(db: $db, left: static fn (): array => BackgroundTables::judge(before: $before, after: $census(), prefix: $p)['moved'],
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => $runItem]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], [], []]);

echo "\norder one call rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

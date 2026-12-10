<?php

/**
 * The order screen's and the customer screen's buttons over REST, each run by the code the button runs: an order line
 * with the product's options chosen, Pay from credit, Issue Document, the correction and Void & Replace, the payment and
 * shipment plugins' actions, a customer's Credit tab and saved addresses.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. The orders are the disputes
 * suites' disposable ones (DisputeKit.php: placed without touching stock, removed by id), each placed for the run's own
 * customer with the kit's product of the run's own, which tracks no stock and has no variants, so a line added or a
 * document issued takes no shop stock; the rest is the run's own and removed by id on every exit path: a customer (a
 * Joomla account and its profile, and a profile without an account), an unpublished category and an unpublished
 * product that tracks no stock made over REST, a variant field (two sizes) and a required option field (two colours,
 * both made options of the product over REST) of the run's category, two document series of the run's (a retail
 * receipt's and a credit receipt's), the documents, the credit ledger rows and the addresses the run makes. The receipt
 * series is the type's default for the run alone (the correction draws from the default): the document series are this
 * process's copy and every request's (harness ProcessSeam), where the run's two series are made and the shop's default
 * receipt series step down; what a request writes there, the next number it drew, is held for the next request
 * (ProcessSeam::carry()). No series of the shop's is written.
 *
 * THE QUEUE. The run's requests and this process hold the runner's tables as copies (ProcessSeam), so what they owed
 * the background never reached the shop's queue; the end arm reads that the shop's queue holds no single or job of the
 * run's user, nor one about the run's orders whoever queued it (a task names its record by subject_type and
 * subject_id, BackgroundTables::aboutRun()), in any state; a job of the run's user and a single of no user about the
 * run's order, each written there for a moment on the census's connection, turn it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [OP1]  ★ the routes: each new route is routed to its task and asks what its button asks (Orders edit; Issue
 *          Document, the correction: Orders edit and Sales Documents create; Void & Replace: Replace; the customer's
 *          reads: Customers view, its writes: Customers edit)
 *   [OP2]  ★ gap 23, a line with the product's options: POST .../lines with selection and options by id gives the line
 *          the variant of the size chosen and freezes the size and the colour; without the required colour, 409 and no
 *          line; refused at its pointer: selection a list, a value that is not an id, an option field that is not an id,
 *          selection beside id_combination; each option the run makes over REST named in Location at its address as
 *          before (http://localhost/api/index.php/ and its route)
 *   [OP3]  ★ gap 23, a line changed: another size without a price command, 409, the line unchanged; with a price, the
 *          other variant and the colour kept (a part not sent is the line's own); another colour alone, the size kept; a
 *          quantity alone, the configuration kept
 *   [OP4]  ★ gap 35, the Credit tab: the balance and history read; Add credit and Deduct credit through the ledger's
 *          manual entry, meta.entry, the history newest first; refused: more than the account holds (409), above the
 *          ceiling (409), no reason (422 /reason), a negative amount and one finer than the money (422 /amount), a
 *          profile without an account (409), a profile that does not exist (404); the balance unmoved by a refusal
 *   [OP5]  ★ gap 25, Pay from credit: an order of the customer paid 20.00 from the account, meta.credit_payment, the
 *          order's payment row; refused: no amount, zero, not a number (422 /amount), a key the route does not take
 *          (422), more than the account holds (409), nothing paid
 *   [OP6]  ★ gap 36, saved addresses: listed, added (201), changed in place (200, the fields not sent kept); one an order
 *          names is changed as a new address (201, meta.warnings saved_as_new) and is not deleted (409); deleted (204),
 *          again 404; fields that are not an object refused at /fields
 *   [OP7]  ★ gap 28, Issue Document: refused at its pointer, nothing issued (a type that is not one, no lines, a field
 *          the type does not take, a line that is not an id, a quantity of 0, a credit without what it corrects); a
 *          retail receipt issued in the run's series, meta.document, read with the seller's address as an object, as
 *          the other address snapshots; a credit receipt of it sent to the customer's credit account, paid in
 *          (meta.credit_pay_in paid_in), the balance up by the note
 *   [OP8]  ★ gap 29, Void & Replace: the preview with a buyer edit (available, a fingerprint); refused: no reason
 *          (422 /reason), a fingerprint that is not the preview's (409); replaced: the receipt voided, the replacement
 *          names it and carries the buyer edit; the read: the replacement's id_replaces the receipt, the receipt's null
 *   [OP9]  ★ gap 29, the correction: with nothing changed, not available, with its reason and sentence; a line added,
 *          available (positive) with a fingerprint; a fingerprint that is not the preview's is 409 with meta.code and
 *          nothing issued; the preview's fingerprint issues it, meta.document
 *   [OP10] ★ gap 31, the plugins' actions: the actions of an order holding a payment and a parcel (booked over REST)
 *          read by payment and by shipment, the order screen's own (the administrator's model's order handed to
 *          ActionRegistry), with no PHP problem; refused: no once
 *          (422 /once), fields a list (422 /fields), an action the plugin does not offer (422), a payment of another
 *          order (404)
 *   [OP12] ★ an order's delivery details changed by PATCH: the order's change history gets the entry the order
 *          screen's save writes (order.edited, the field from its stored text to the new); GET answers what the PATCH
 *          answered, and every other attribute as before the change but the address rows the details are kept in (a
 *          row an order's history names is never written over: the change lands on a new one)
 *   [OP11] no PHP warning or error in any request; nothing of the run is left: every table of the site holds the rows
 *          it held (the kit's [census]), the one-time keys by their rows (none the run claimed left, none the shop
 *          still keeps gone), and the shop's default series are as they were (second connection). The jobs its
 *          writes owed, a delayed run of the shop's checks among them, were in the queue its processes held of their
 *          own (harness ProcessSeam). No line of the run's user is left in the action log, no price index row of the
 *          run's product, which the count leaves out, no single or job it queued or about the run's orders whoever
 *          queued it in the shop's queue, and no search word of the run's product; a search word of the run's
 *          product, a line of the run's user, a job it queued and a single of no user about the run's order, each
 *          left behind for a moment, turn it red
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/order-parity-rest-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;

// The queue's highest id before the run's first write, the kit's included: every row after it was made while the run
// ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: Factory::getContainer()->get('DatabaseDriver'));
$k = new DisputeKit('order-parity-rest');
$db = $k->db;
$p = $k->p;
$run = 'OP' . $k->run;
$api = ApiCall::open($db, (string) Factory::getApplication()->get('secret'));
register_shutdown_function(static fn () => $api->close());
$logSince = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];
    // What the request wrote to its copy of the document series (the next number it drew), held for the next one.
    ProcessSeam::carry((array) ($answer['runner'] ?? []), 'alfa_document_series');

    return $answer;
};
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
$meta = static fn (array $answer, string $key): array => (array) ($answer['json']['meta'][$key] ?? []);
// An amount as the routes publish it: the money's digits as text, never a float.
$amount = static fn (mixed $money): ?string => \is_string($money) ? $money : null;
$count = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];

// Every table of the site is counted by the kit, before its first fixture and at finish() (DisputeKit, its [census]).
/**
 * The one-time keys claimed, each user's key with when it was claimed (UTC). Claiming a key also removes claims older
 * than the shop keeps them (ActionRegistry::ONCE_KEEP_DAYS), so the run's own keys may take others' expired claims with
 * them: the table is judged by its rows, not by its count.
 */
$claims = static fn (): array => array_column($db->setQuery(
    'SELECT CONCAT(id_user, ' . $db->quote(':') . ', key_hash) AS claim, claimed FROM ' . $db->quoteName('#__alfa_action_once'),
)->loadAssocList() ?: [], 'claimed', 'claim');
$claimsBefore = $claims();
$receiptType = DocumentHelper::TYPE_RETAIL_RECEIPT;
$creditType = DocumentHelper::TYPE_CREDIT_RECEIPT;
$defaults = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_document_series` WHERE is_default = 1 AND doc_type = " . $db->quote($receiptType))->loadColumn() ?: []);
// The document series, this process's copy and every request's from here: the run's series are made there and the
// shop's default receipt series step down there alone. Each request answers what it wrote there (readBack()).
ProcessSeam::engage($db, 'alfa_document_series');
ProcessSeam::readBack('alfa_document_series');
$fieldNames = array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_item\\_fields\\_%'")->loadColumn() ?: [], static function (string $table) use ($db): bool {
    $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

    return preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table) === 1 && \in_array('id_item_field', $columns, true) && \in_array('name', $columns, true);
}));

// The run's rows, removed by id on every exit path; the orders and their rows go with the kit's teardown.
$owned = ['user' => 0, 'profiles' => [], 'items' => [], 'categories' => [], 'fields' => [], 'values' => [], 'addresses' => []];
// The run's products, kept after the teardown for [OP11].
$runItems = [];
$torn = false;
$teardown = static function () use (&$owned, &$torn, $k, $db, $p, $ask, $languages, $fieldNames, $logSince, $api): void {
    if ($torn) {
        return;
    }

    $torn = true;
    $exec = static function (string $sql) use ($db): void {
        try {
            $db->setQuery($sql)->execute();
        } catch (Throwable $e) {
            echo '  teardown: ', $e->getMessage(), "\n";
        }
    };
    $orders = array_values(array_unique(array_filter(array_map('intval', $k->owned['orders']))));

    if ($orders !== []) {
        $list = implode(',', $orders);
        $documents = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order IN ({$list})")->loadColumn() ?: []);

        if ($documents !== []) {
            $ids = implode(',', $documents);

            foreach (['alfa_document_taxes', 'alfa_document_items'] as $table) {
                $exec("DELETE FROM `{$p}{$table}` WHERE id_document IN ({$ids})");
            }

            $exec("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id IN ({$ids})");
            $exec("DELETE FROM `{$p}alfa_documents` WHERE id IN ({$ids})");
        }

        $exec("DELETE FROM `{$p}alfa_order_item_fields` WHERE id_order IN ({$list})");
        $exec("DELETE FROM `{$p}alfa_order_shipments` WHERE id_order IN ({$list})");

        $exec("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})");
    }

    // The kit's orders and their lines next: a product sold on an order line is never deleted, so the run's product goes
    // after them.
    $k->teardown();

    // The customer: its ledger, its account, its addresses, its profiles, its Joomla account.
    $user = (int) $owned['user'];

    if ($user > 0) {
        $exec("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$user}");
        $exec("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$user}");
        $exec("DELETE FROM `{$p}alfa_user_info` WHERE id_user = {$user}");
        $exec("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = {$user}");
        $exec("DELETE FROM `{$p}users` WHERE id = {$user}");
        $owned['user'] = 0;
    }

    foreach ($owned['profiles'] as $profile) {
        $exec("DELETE FROM `{$p}alfa_users` WHERE id = " . (int) $profile);
    }

    $owned['profiles'] = [];

    // The series lived in the copies, which go with the connection.

    // The catalogue: the product and its variants, the fields and their values, the category.
    $items = array_values(array_filter(array_map('intval', $owned['items'])));

    if ($items !== []) {
        $list = implode(',', $items);
        $combinations = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id IN ({$list})")->loadColumn() ?: []);

        // The stock ledger of the run's products, with the stock records it moved: by product, never by order or
        // document, so a movement of the run's on a product that is not the run's is left for the census to name. It
        // goes first: a product's delete retires its stock units, which a record holding stock or a reservation blocks.
        foreach (['alfa_inventory_reservations', 'alfa_inventory_movements', 'alfa_inventory_stock'] as $table) {
            $exec("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$list})");
        }

        foreach ($items as $item) {
            $ask('PATCH', 'v1/alfa/items/' . $item, ['state' => -2]);
            $ask('DELETE', 'v1/alfa/items/' . $item);
        }

        foreach (['alfa_items_shipments', 'alfa_skus', 'alfa_item_field_overrides', 'alfa_item_combination_field_params', 'alfa_items_price_index', 'alfa_item_option_values'] as $table) {
            $exec("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$list})");
        }

        // A product's delete records the retirement of its stock units as an operation of its own (the inventory's
        // audit keeps it after the product): the run's product's are the run's.
        $exec("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'catalog_edit' AND source_id IN ({$list})");

        if ($combinations !== []) {
            $ids = implode(',', $combinations);
            $exec("DELETE FROM `{$p}alfa_items_prices` WHERE combination_id IN ({$ids})");
            $exec("DELETE FROM `{$p}alfa_item_combination_values` WHERE combination_id IN ({$ids})");

            foreach ($languages as $language) {
                foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_item\\_combinations\\_{$language}'")->loadColumn() ?: [] as $table) {
                    $exec('DELETE FROM ' . $db->quoteName((string) $table) . " WHERE id_item_combination IN ({$ids})");
                }
            }

            $exec("DELETE FROM `{$p}alfa_item_combinations` WHERE id IN ({$ids})");
        }

        $owned['items'] = [];
    }

    $values = array_values(array_filter(array_map('intval', $owned['values'])));

    if ($values !== []) {
        $list = implode(',', $values);

        foreach ($languages as $language) {
            $exec('DELETE FROM ' . $db->quoteName('#__alfa_item_field_values_' . $language) . " WHERE id_item_field_value IN ({$list})");
        }

        $exec("DELETE FROM `{$p}alfa_item_field_values` WHERE id IN ({$list})");
        $owned['values'] = [];
    }

    foreach (array_map('intval', $owned['fields']) as $field) {
        foreach ($fieldNames as $table) {
            $exec('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item_field = {$field}");
        }

        $exec("DELETE FROM `{$p}alfa_item_field_categories` WHERE item_field_id = {$field}");
        $exec("DELETE FROM `{$p}alfa_item_fields` WHERE id = {$field}");
    }

    $owned['fields'] = [];
    $logged = $items;

    foreach (array_map('intval', $owned['categories']) as $category) {
        $ask('PATCH', 'v1/alfa/categories/' . $category, ['state' => -2]);
        $ask('DELETE', 'v1/alfa/categories/' . $category);
        $logged[] = $category;
    }

    $owned['categories'] = [];

    // What the API's writes of the run's product and category wrote to Joomla's action log as the run's user.
    if ($logged !== []) {
        $exec("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $api->userId
            . ' AND log_date >= ' . $db->quote($logSince));
    }
};
register_shutdown_function($teardown);

try {
    // The customer: a Joomla account (in Registered, never signed in, no password) and its profile; a profile without an
    // account.
    $now = gmdate('Y-m-d H:i:s');
    $account = (object) ['name' => 'Order parity ' . $run, 'username' => strtolower($run) . '.suite', 'email' => strtolower($run) . '.suite@example.test',
        'password' => '', 'block' => 0, 'sendEmail' => 0, 'registerDate' => $now, 'params' => '{}'];
    $db->insertObject('#__users', $account, 'id');
    $owned['user'] = $customer = (int) $account->id;
    $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$customer}, " . OwnShop::registeredGroup() . ")")->execute();
    $profile = (object) ['id_user' => $customer, 'note' => $run];
    $db->insertObject('#__alfa_users', $profile, 'id');
    $owned['profiles'][] = $profileId = (int) $profile->id;
    $orphan = (object) ['id_user' => 0, 'note' => $run . ' no account'];
    $db->insertObject('#__alfa_users', $orphan, 'id');
    $owned['profiles'][] = $orphanId = (int) $orphan->id;
    $missingProfile = $count("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_users`");

    // The catalogue: a category and a product of the run's over REST, a size field (the variants) and a required colour
    // field (an option) of the category, the variants of both sizes made by the grid's Generate.
    $made = $ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]);
    $owned['categories'][] = $category = (int) ($made['json']['data']['id'] ?? 0);
    $currency = $count("SELECT id FROM `{$p}alfa_currencies` WHERE number = " . (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 0));
    $made = $ask('POST', 'v1/alfa/items', $named($run . ' product') + [
        'sku' => $run, 'state' => 0, 'manage_stock' => 0, 'id_category_default' => $category, 'categories' => [$category],
        'prices' => [['id' => 0, 'value' => '10.00', 'currency_id' => $currency, 'quantity_start' => 1]],
    ]);
    $owned['items'][] = $runItems[] = $product = (int) ($made['json']['data']['id'] ?? 0);

    if ($category <= 0 || $product <= 0) {
        throw new RuntimeException('The category or the product was not made: ' . ApiCall::errorTitle($made));
    }

    $field = static function (string $name, int $required, array $labels) use ($db, $p, $fieldNames, $languages, $category, &$owned): array {
        $row = (object) ['type' => 'choice', 'informational' => 0, 'required' => $required, 'show_on_listing' => 0, 'params' => '{}', 'state' => 1, 'ordering' => 0];
        $db->insertObject('#__alfa_item_fields', $row, 'id');
        $owned['fields'][] = $id = (int) $row->id;

        foreach ($fieldNames as $table) {
            $db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (id_item_field, name) VALUES (' . $id . ', ' . $db->quote($name) . ')')->execute();
        }

        $db->setQuery("INSERT INTO `{$p}alfa_item_field_categories` (item_field_id, category_id) VALUES ({$id}, {$category})")->execute();
        $values = [];

        foreach ($labels as $n => $label) {
            $value = (object) ['item_field_id' => $id, 'params' => '{}', 'state' => 1, 'ordering' => $n];
            $db->insertObject('#__alfa_item_field_values', $value, 'id');
            $owned['values'][] = $values[] = (int) $value->id;

            foreach ($languages as $language) {
                $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_field_values_' . $language) . ' (id_item_field_value, name, alias) VALUES ('
                    . (int) $value->id . ', ' . $db->quote($label) . ', ' . $db->quote(strtolower($label) . '-' . $value->id) . ')')->execute();
            }
        }

        return [$id, $values];
    };
    [$size, [$small, $medium]] = $field($run . ' size', 0, ['S', 'M']);
    [$colour, [$red, $blue]] = $field($run . ' colour', 1, ['Red', 'Blue']);
    $generated = $ask('POST', 'v1/alfa/items/' . $product . '/combinations/generate', ['values' => [(string) $size => [$small, $medium]]]);

    // The colours made options of the product, as its Options tab adds them: a field of the category is the product's
    // option only once a value of it is added.
    $optionAddresses = [];

    foreach ([$red, $blue] as $colourValue) {
        $optioned = $ask('POST', 'v1/alfa/items/' . $product . '/options', ['value_id' => $colourValue]);

        if ((int) $optioned['status'] >= 300) {
            throw new RuntimeException('A colour was not made an option of the product: ' . ApiCall::errorTitle($optioned));
        }

        $optionAddresses[] = (string) ($optioned['headers']['location'] ?? '');
    }

    // ApiCall's worker calls http://localhost/api/index.php/, the address the hand-built Location gave before.
    $k->check('[OP2] ★ each option made is named in Location at its address, as before', $optionAddresses, [
        'http://localhost/api/index.php/v1/alfa/items/' . $product . '/options/' . $red, 'http://localhost/api/index.php/v1/alfa/items/' . $product . '/options/' . $blue,
    ]);
    $comboOf = static fn (int $value): int => (int) $db->setQuery(
        "SELECT c.id FROM `{$p}alfa_item_combinations` c JOIN `{$p}alfa_item_combination_values` v ON v.combination_id = c.id WHERE c.item_id = {$product} AND v.value_id = {$value}",
    )->loadResult();
    $comboS = $comboOf($small);
    $comboM = $comboOf($medium);

    // The series of the run's, in the copies: a retail receipt's, the type's default for the run alone, and a credit
    // receipt's.
    $series = static fn (string $docType, string $code, int $default): int => ProcessSeam::insert('alfa_document_series', [
        'doc_type' => $docType, 'code' => $code, 'title' => 'order parity suite ' . $run, 'prefix' => $code . '-', 'padding' => 4,
        'next_number' => 1, 'year_scoped' => 0, 'current_year' => null, 'is_default' => $default, 'state' => 1, 'created' => gmdate('Y-m-d H:i:s'),
        'created_by' => 0, 'modified_by' => 0, 'seller_address' => $run . ' seller street 1',
    ]);
    ProcessSeam::update('alfa_document_series', ['is_default' => 0], ['doc_type' => $receiptType]);
    $receipts = $series($receiptType, 'R' . $k->run, 1);
    $credits = $series($creditType, 'C' . $k->run, 0);

    // The orders: o1 paid (the lines and the actions), o2 unpaid (Pay from credit), o3 and o4 paid (the documents),
    // all four placed by the kit for the run's own customer, the account made above, and no other account.
    $k->member = $customer;
    [$o1, $pay1] = $k->paidOrder();
    $o2 = $k->order($k->method());
    [$o3, $pay3] = $k->paidOrder();
    [$o4] = $k->paidOrder();
    $k->check('[OP0] the fixtures: a customer, a profile without an account, the product with its two variants, two series, four orders', [
        $customer > 0, $profileId > 0, $orphanId > 0, (int) $generated['status'], $comboS > 0, $comboM > 0, $receipts > 0, $credits > 0, min($o1, $o2, $o3, $o4) > 0,
    ], [true, true, true, 200, true, true, true, true, true]);
    $orderLines = $db->setQuery(
        "SELECT DISTINCT oi.id_item, COALESCE(pv.tracked, -1) AS tracked FROM `{$p}alfa_order_items` oi"
        . " LEFT JOIN `{$p}alfa_inventory_line_provenance` pv ON pv.order_item_id = oi.id WHERE oi.id_order IN ({$o1}, {$o2}, {$o3}, {$o4})",
    )->loadAssocList() ?: [];
    $k->check('[OP0] ★ the four orders\' lines name the run\'s own product, placed as no stock claim: no shop stock is ever taken by them', [
        array_map(static fn (array $row): array => [(int) $row['id_item'], (int) $row['tracked']], $orderLines),
    ], [[[$k->item, 0]]]);

    // [OP1] The routes and what each asks.
    $routes = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        $pattern = $entry['route']->getPattern();

        // This area's routes, each named whole: a route another area adds beside them (an order document's pay-in) is
        // that area's suite's.
        if (preg_match('#^v1/alfa/(orders/:id/(credit-payments|documents|correction|actions|(payments/:paymentId|shipments/:shipmentId)/actions/:actionId)|users/:id/(credit(/add|/deduct)?|addresses(/:addressId)?)|credit-accounts/:id|documents/:id/(replacement|replace))$#', $pattern)) {
            foreach ($entry['route']->getMethods() as $method) {
                $routes[$method . ' ' . $pattern] = [$entry['route']->getController(), $entry['access']?->permissions];
            }
        }
    }

    ksort($routes);
    $edit = ['alfa.orders.edit'];
    $issue = ['alfa.orders.edit', 'alfa.documents.create'];
    $k->check('[OP1] ★ each route runs its task and asks what its button asks', $routes, [
        'DELETE v1/alfa/users/:id/addresses/:addressId' => ['users.deleteAddress', ['alfa.users.edit']],
        'GET v1/alfa/credit-accounts/:id' => ['users.creditAccount', ['alfa.users.view']],
        'GET v1/alfa/documents/:id/replacement' => ['documents.replacement', ['alfa.documents.replace']],
        'GET v1/alfa/orders/:id/actions' => ['orderops.actions', $edit],
        'GET v1/alfa/orders/:id/correction' => ['orderops.correction', $issue],
        'GET v1/alfa/users/:id/addresses' => ['users.addresses', ['alfa.users.view']],
        'GET v1/alfa/users/:id/credit' => ['users.credit', ['alfa.users.view']],
        'PATCH v1/alfa/users/:id/addresses/:addressId' => ['users.updateAddress', ['alfa.users.edit']],
        'POST v1/alfa/documents/:id/replace' => ['documents.replace', ['alfa.documents.replace']],
        'POST v1/alfa/orders/:id/correction' => ['orderops.issueCorrection', $issue],
        'POST v1/alfa/orders/:id/credit-payments' => ['orderops.payFromCredit', $edit],
        'POST v1/alfa/orders/:id/documents' => ['orderops.issueDocument', $issue],
        'POST v1/alfa/orders/:id/payments/:paymentId/actions/:actionId' => ['orderops.runPaymentAction', $edit],
        'POST v1/alfa/orders/:id/shipments/:shipmentId/actions/:actionId' => ['orderops.runShipmentAction', $edit],
        'POST v1/alfa/users/:id/addresses' => ['users.addAddress', ['alfa.users.edit']],
        'POST v1/alfa/users/:id/credit/add' => ['users.addCredit', ['alfa.users.edit']],
        'POST v1/alfa/users/:id/credit/deduct' => ['users.deductCredit', ['alfa.users.edit']],
    ]);

    // [OP2] A line with the product's options chosen.
    $lines = static fn (int $order): array => array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$order} ORDER BY id")->loadColumn() ?: []);
    $frozen = static fn (int $line): array => array_map(
        static fn (array $row): array => [(int) $row['id_item_field'], (int) $row['id_item_field_value']],
        $db->setQuery("SELECT id_item_field, id_item_field_value FROM `{$p}alfa_order_item_fields` WHERE id_order_item = {$line} ORDER BY id_item_field")->loadAssocList() ?: [],
    );
    $lineRow = static fn (int $line): array => (array) $db->setQuery("SELECT id_combination, quantity, custom_unit_price_tax_incl FROM `{$p}alfa_order_items` WHERE id = {$line}")->loadAssoc();
    $linesRoute = "v1/alfa/orders/{$o1}/lines";
    $base = ['id_item' => $product, 'quantity' => 1, 'custom_unit_price_tax_incl' => '10.00'];
    $held = $lines($o1);
    $refused = [
        'without the required colour' => $ask('POST', $linesRoute, $base + ['selection' => [(string) $size => $small]])['status'],
        'selection a list' => $errors($ask('POST', $linesRoute, $base + ['selection' => [$small], 'options' => [(string) $colour => $red]])),
        'a value that is not an id' => $errors($ask('POST', $linesRoute, $base + ['selection' => [(string) $size => 'S'], 'options' => [(string) $colour => $red]])),
        'an option field that is not an id' => $errors($ask('POST', $linesRoute, $base + ['selection' => [(string) $size => $small], 'options' => ['colour' => $red]])),
        'selection beside id_combination' => $errors($ask('POST', $linesRoute, $base + ['id_combination' => $comboS, 'selection' => [(string) $size => $small]])),
    ];
    $k->check('[OP2] ★ refused, no line added: the required colour missing (409), each malformed part at its pointer (422)', [$refused, $lines($o1)], [[
        'without the required colour' => 409,
        'selection a list' => ['422 /selection'],
        'a value that is not an id' => ['422 /selection/' . $size],
        'an option field that is not an id' => ['422 /options/colour'],
        'selection beside id_combination' => ['422 /id_combination'],
    ], $held]);
    $added = $ask('POST', $linesRoute, $base + ['selection' => [(string) $size => $small], 'options' => [(string) $colour => $red]]);
    $line = (int) (array_values(array_diff($lines($o1), $held))[0] ?? 0);

    // A refusal names its cause: the order screen's own sentence, which the checks below do not show.
    if ((int) $added['status'] !== 200) {
        echo '  note [OP2] the line was refused ' . (int) $added['status'] . ': ' . ApiCall::errorTitle($added) . "\n";
    }

    $k->check('[OP2] ★ a line with the small size and the red colour: 200, the small variant, both choices frozen', [
        (int) $added['status'], $line > 0, (int) ($lineRow($line)['id_combination'] ?? 0) === $comboS, $frozen($line),
    ], [200, true, true, [[$size, $small], [$colour, $red]]]);

    // [OP3] The line changed.
    $lineRoute = "v1/alfa/orders/{$o1}/lines/{$line}";
    $unpriced = $ask('PATCH', $lineRoute, ['selection' => [(string) $size => $medium]]);
    $k->check('[OP3] ★ another size without a price command: 409, the line unchanged', [
        (int) $unpriced['status'], (int) ($lineRow($line)['id_combination'] ?? 0) === $comboS, $frozen($line),
    ], [409, true, [[$size, $small], [$colour, $red]]]);
    $resized = $ask('PATCH', $lineRoute, ['selection' => [(string) $size => $medium], 'custom_unit_price_tax_incl' => '12.00']);
    $k->check('[OP3] ★ another size with a price: the medium variant, the colour the line\'s own (options not sent)', [
        (int) $resized['status'], (int) ($lineRow($line)['id_combination'] ?? 0) === $comboM, $frozen($line),
    ], [200, true, [[$size, $medium], [$colour, $red]]]);
    $recoloured = $ask('PATCH', $lineRoute, ['options' => [(string) $colour => $blue], 'custom_unit_price_tax_incl' => '12.00']);
    $k->check('[OP3] ★ another colour alone: the blue colour, the size the line\'s own', [
        (int) $recoloured['status'], (int) ($lineRow($line)['id_combination'] ?? 0) === $comboM, $frozen($line),
    ], [200, true, [[$size, $medium], [$colour, $blue]]]);
    $doubled = $ask('PATCH', $lineRoute, ['quantity' => 2]);
    $k->check('[OP3] a quantity alone: 2, the configuration kept', [(int) $doubled['status'], (int) ($lineRow($line)['quantity'] ?? 0), $frozen($line)],
        [200, 2, [[$size, $medium], [$colour, $blue]]]);

    // [OP4] The Credit tab.
    $creditRoute = "v1/alfa/users/{$profileId}/credit";
    $balance = static fn (): ?string => $amount($attributes($ask('GET', $creditRoute))['balance'] ?? null);
    $opened = $ask('GET', $creditRoute);
    $k->check('[OP4] ★ the account read: no balance, no history', [(int) $opened['status'], $amount($attributes($opened)['balance'] ?? null), $attributes($opened)['entries'] ?? null],
        [200, '0.00', []]);
    $credited = $ask('POST', $creditRoute . '/add', ['amount' => '30.00', 'reason' => $run . ' goodwill']);
    $debited = $ask('POST', $creditRoute . '/deduct', ['amount' => '5.00', 'reason' => $run . ' correction']);
    $history = (array) ($attributes($debited)['entries'] ?? []);
    $k->check('[OP4] ★ Add credit 30.00 and Deduct credit 5.00: meta.entry each, the balance 25.00, the history newest first', [
        [(int) $credited['status'], $amount($meta($credited, 'entry')['amount'] ?? null), $amount($meta($credited, 'entry')['balance_after'] ?? null)],
        [(int) $debited['status'], $amount($meta($debited, 'entry')['amount'] ?? null), $amount($attributes($debited)['balance'] ?? null)],
        array_map(static fn (array $entry): array => [$amount($entry['amount'] ?? null), (string) ($entry['note'] ?? '')], $history),
    ], [
        [200, '30.00', '30.00'],
        [200, '-5.00', '25.00'],
        [['-5.00', $run . ' correction'], ['30.00', $run . ' goodwill']],
    ]);
    $refused = [
        'more than it holds' => $ask('POST', $creditRoute . '/deduct', ['amount' => '100.00', 'reason' => 'x'])['status'],
        'above the ceiling' => $ask('POST', $creditRoute . '/add', ['amount' => '20000.00', 'reason' => 'x'])['status'],
        'no reason' => $errors($ask('POST', $creditRoute . '/add', ['amount' => '1.00'])),
        'a negative amount' => $errors($ask('POST', $creditRoute . '/add', ['amount' => '-1.00', 'reason' => 'x'])),
        'finer than the money' => $errors($ask('POST', $creditRoute . '/add', ['amount' => '1.001', 'reason' => 'x'])),
        'a profile without an account' => $ask('POST', "v1/alfa/users/{$orphanId}/credit/add", ['amount' => '1.00', 'reason' => 'x'])['status'],
        'a profile that does not exist' => $ask('GET', "v1/alfa/users/{$missingProfile}/credit")['status'],
    ];
    $k->check('[OP4] ★ refused, the balance unmoved', [$refused, $balance()], [[
        'more than it holds' => 409,
        'above the ceiling' => 409,
        'no reason' => ['422 /reason'],
        'a negative amount' => ['422 /amount'],
        'finer than the money' => ['422 /amount'],
        'a profile without an account' => 409,
        'a profile that does not exist' => 404,
    ], '25.00']);

    // [OP5] Pay from credit.
    $payRoute = "v1/alfa/orders/{$o2}/credit-payments";
    $paymentRows = static fn (int $order): array => array_map(static fn ($v): string => number_format((float) $v, 2, '.', ''), $db->setQuery("SELECT amount FROM `{$p}alfa_order_payments` WHERE id_order = {$order} ORDER BY id")->loadColumn() ?: []);
    $refused = [
        'no amount' => $errors($ask('POST', $payRoute, [])),
        'zero' => $errors($ask('POST', $payRoute, ['amount' => '0'])),
        'not a number' => $errors($ask('POST', $payRoute, ['amount' => 'twenty'])),
        'a key it does not take' => $errors($ask('POST', $payRoute, ['amount' => '1.00', 'method' => 'wallet'])),
        'more than it holds' => $ask('POST', $payRoute, ['amount' => '50.00'])['status'],
    ];
    $k->check('[OP5] ★ refused, nothing paid', [$refused, $paymentRows($o2), $balance()], [[
        'no amount' => ['422 /amount'],
        'zero' => ['422 /amount'],
        'not a number' => ['422 /amount'],
        'a key it does not take' => ['422 /method'],
        'more than it holds' => 409,
    ], [], '25.00']);
    $paid = $ask('POST', $payRoute, ['amount' => '20.00']);
    $k->check('[OP5] ★ 20.00 paid from credit: meta.credit_payment, the order\'s payment row, 5.00 left', [
        (int) $paid['status'], (int) ($meta($paid, 'credit_payment')['payment_id'] ?? 0) > 0, $amount($meta($paid, 'credit_payment')['amount'] ?? null),
        $amount($meta($paid, 'credit_payment')['balance_after'] ?? null), $paymentRows($o2), $balance(),
    ], [200, true, '20.00', '5.00', ['20.00'], '5.00']);

    // [OP6] The saved addresses: every field of the tab's form filled as its kind takes it.
    $country = $count("SELECT id FROM `{$p}alfa_places` WHERE parent_id = 0 AND state = 1 ORDER BY id");
    $fields = [];
    $textField = '';
    $form = UserInfoHelper::adminForm(null, $customer);

    foreach ($form->getGroup(FieldsHelper::FIELDS_KEY) as $formField) {
        $name = (string) $formField->fieldname;
        $type = strtolower((string) $formField->type);
        $xml = $form->getFieldXml($name, FieldsHelper::FIELDS_KEY);
        $option = '';

        foreach ($xml instanceof SimpleXMLElement ? $xml->option : [] as $candidate) {
            if ((string) $candidate['value'] !== '') {
                $option = (string) $candidate['value'];

                break;
            }
        }

        $fields[$name] = match (true) {
            str_contains($type, 'country') => $country,
            str_contains($type, 'email') => strtolower($run) . '.suite@example.test',
            str_contains($type, 'tel') => '2101234567',
            $option !== '' => $option,
            default => $run . ' ' . $name,
        };

        if ($textField === '' && $fields[$name] === $run . ' ' . $name) {
            $textField = $name;
        }
    }

    $addressesRoute = "v1/alfa/users/{$profileId}/addresses";
    $listed = $ask('GET', $addressesRoute);
    $refused = [$errors($ask('POST', $addressesRoute, ['fields' => ['a', 'b']])), $errors($ask('POST', $addressesRoute, []))];
    $saved = $ask('POST', $addressesRoute, ['fields' => $fields]);
    $owned['addresses'][] = $address = (int) ($saved['json']['data']['id'] ?? 0);
    // A text as the tab's form keeps it: a field stores what its own filter makes of what is sent (a shop's postcode
    // field with Letters and numbers only keeps no space).
    $asStored = static fn (string $text): string => (string) ($form->filter([FieldsHelper::FIELDS_KEY => [$textField => $text]])[FieldsHelper::FIELDS_KEY][$textField] ?? '');
    $k->check('[OP6] ★ listed (none), refused at /fields, added: 201 with its fields', [
        (int) $listed['status'], (array) ($listed['json']['data'] ?? []), $refused, (int) $saved['status'], $address > 0,
        (string) ($attributes($saved)['fields'][$textField] ?? ''),
    ], [200, [], [['422 /fields'], ['422 /fields']], 201, true, $asStored($run . ' ' . $textField)]);
    $changed = $ask('PATCH', $addressesRoute . '/' . $address, ['fields' => [$textField => $run . ' changed']]);
    $others = static fn (array $answer): array => array_diff_key((array) ($attributes($answer)['fields'] ?? []), [$textField => true]);
    $k->check('[OP6] ★ changed in place: 200, the same address, the field changed, the others kept', [
        (int) $changed['status'], (int) ($changed['json']['data']['id'] ?? 0) === $address, (string) ($attributes($changed)['fields'][$textField] ?? ''),
        $others($changed) === $others($saved),
    ], [200, true, $asStored($run . ' changed'), true]);
    $deliveryBefore = $count("SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id = {$o2}");
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_address_delivery = {$address} WHERE id = {$o2}")->execute();
    $asNew = $ask('PATCH', $addressesRoute . '/' . $address, ['fields' => [$textField => $run . ' moved']]);
    $owned['addresses'][] = $newAddress = (int) ($asNew['json']['data']['id'] ?? 0);
    $kept = $ask('DELETE', $addressesRoute . '/' . $address);
    $k->check('[OP6] ★ one an order names: the change saved as a new address (201, saved_as_new), the address not deleted (409)', [
        (int) $asNew['status'], $newAddress > 0 && $newAddress !== $address, array_column((array) ($asNew['json']['meta']['warnings'] ?? []), 'code'), (int) $kept['status'],
        $count("SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id = {$address}"),
    ], [201, true, ['saved_as_new'], 409, 1]);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_address_delivery = {$deliveryBefore} WHERE id = {$o2}")->execute();
    $k->check('[OP6] ★ deleted: 204, again 404', [(int) $ask('DELETE', $addressesRoute . '/' . $newAddress)['status'], (int) $ask('DELETE', $addressesRoute . '/' . $newAddress)['status']], [204, 404]);

    // [OP7] Issue Document.
    $documentsRoute = "v1/alfa/orders/{$o3}/documents";
    $o3Line = $lines($o3)[0] ?? 0;
    $receipt = ['doc_type' => $receiptType, 'id_series' => $receipts, 'lines' => [(string) $o3Line => 1]];
    $documentsOf = static fn (int $order): int => $count("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$order}");
    $refused = [
        'a type that is not one' => $errors($ask('POST', $documentsRoute, ['doc_type' => 'core.nothing'] + $receipt)),
        'no lines' => $errors($ask('POST', $documentsRoute, ['doc_type' => $receiptType, 'id_series' => $receipts])),
        'a field the type does not take' => $errors($ask('POST', $documentsRoute, $receipt + ['id_corrects' => 1])),
        'a line that is not an id' => $errors($ask('POST', $documentsRoute, ['lines' => ['first' => 1]] + $receipt)),
        'a quantity of 0' => $errors($ask('POST', $documentsRoute, ['lines' => [(string) $o3Line => 0]] + $receipt)),
        'a credit without what it corrects' => $errors($ask('POST', $documentsRoute, ['doc_type' => $creditType, 'id_series' => $credits, 'lines' => [(string) $o3Line => 1]])),
    ];
    $k->check('[OP7] ★ refused at its pointer, nothing issued', [$refused, $documentsOf($o3)], [[
        'a type that is not one' => ['422 /doc_type'],
        'no lines' => ['422 /lines'],
        'a field the type does not take' => ['422 /id_corrects'],
        'a line that is not an id' => ['422 /lines/first'],
        'a quantity of 0' => ['422 /lines/' . $o3Line],
        'a credit without what it corrects' => ['422 /id_corrects'],
    ], 0]);
    $issued = $ask('POST', $documentsRoute, $receipt);
    $first = (int) ($meta($issued, 'document')['id'] ?? 0);
    $k->check('[OP7] ★ a retail receipt in the run\'s series: 200, meta.document, the series\' number', [
        (int) $issued['status'], $first > 0, (string) ($meta($issued, 'document')['doc_type'] ?? ''), str_starts_with((string) ($meta($issued, 'document')['number'] ?? ''), 'R' . $k->run . '-'),
        $count("SELECT id_series FROM `{$p}alfa_documents` WHERE id = {$first}") === $receipts,
    ], [200, true, $receiptType, true, true]);

    // The credit receipt of o4's receipt to the customer's account.
    $o4Line = $lines($o4)[0] ?? 0;
    $o4Receipt = $ask('POST', "v1/alfa/orders/{$o4}/documents", ['doc_type' => $receiptType, 'id_series' => $receipts, 'lines' => [(string) $o4Line => 1]]);
    $o4Document = (int) ($meta($o4Receipt, 'document')['id'] ?? 0);
    // The seller's address the receipt froze from its series is read as an object, as the buyer's address is.
    $readReceipt = $ask('GET', "v1/alfa/documents/{$o4Document}");
    $k->check('[OP7] the receipt read over REST states the seller\'s address as an object, as its other address snapshots', [
        (int) $readReceipt['status'], $attributes($readReceipt)['seller_address'] ?? null,
    ], [200, ['text' => $run . ' seller street 1']]);
    // A credit names the order's lines too, those the corrected document charged.
    $credited = $ask('POST', "v1/alfa/orders/{$o4}/documents", [
        'doc_type' => $creditType, 'id_series' => $credits, 'id_corrects' => $o4Document, 'lines' => [(string) $o4Line => 1], 'credit_destination' => 'credit_account',
    ]);
    $note = (int) ($meta($credited, 'document')['id'] ?? 0);
    $k->check('[OP7] ★ a credit receipt of it to the customer\'s account: issued, paid in, the balance up by the note', [
        (int) $o4Receipt['status'], (int) $credited['status'], $note > 0, (string) ($meta($credited, 'credit_pay_in')['state'] ?? ''),
        $count("SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = {$note} AND id_user = {$customer}"),
        $balance() === number_format(5 + abs((float) $db->setQuery("SELECT total_tax_incl FROM `{$p}alfa_documents` WHERE id = {$note}")->loadResult()), 2, '.', ''),
    ], [200, 200, true, 'paid_in', 1, true]);

    // [OP8] Void & Replace of o3's receipt.
    $buyerName = $run . ' Buyer';
    $preview = $ask('GET', "v1/alfa/documents/{$first}/replacement?buyer[buyer_name]=" . rawurlencode($buyerName));
    $fingerprint = (string) ($attributes($preview)['fingerprint'] ?? '');
    $k->check('[OP8] ★ the preview with a buyer edit: available, the buyer edited, a fingerprint', [
        (int) $preview['status'], $attributes($preview)['available'] ?? null, (string) ($attributes($preview)['buyer']['buyer_name'] ?? ''), $fingerprint !== '',
    ], [200, true, $buyerName, true]);
    $replaceRoute = "v1/alfa/documents/{$first}/replace";
    $refused = [
        'no reason' => $errors($ask('POST', $replaceRoute, ['fingerprint' => $fingerprint, 'buyer' => ['buyer_name' => $buyerName]])),
        'another fingerprint' => $ask('POST', $replaceRoute, ['reason' => $run, 'fingerprint' => 'not-the-preview', 'buyer' => ['buyer_name' => $buyerName]])['status'],
        'a buyer key it does not take' => $errors($ask('POST', $replaceRoute, ['reason' => $run, 'fingerprint' => $fingerprint, 'buyer' => ['vat' => '1']])),
    ];
    $k->check('[OP8] ★ refused, the receipt standing', [$refused, $count("SELECT status FROM `{$p}alfa_documents` WHERE id = {$first}")], [[
        'no reason' => ['422 /reason'],
        'another fingerprint' => 409,
        'a buyer key it does not take' => ['422 /buyer/vat'],
    ], 1]);
    $replaced = $ask('POST', $replaceRoute, ['reason' => $run . ' wrong buyer', 'fingerprint' => $fingerprint, 'buyer' => ['buyer_name' => $buyerName]]);
    $second = (int) ($replaced['json']['data']['id'] ?? 0);
    $k->check('[OP8] ★ replaced: the receipt voided, the replacement names it and carries the buyer edit', [
        (int) $replaced['status'], $second > 0 && $second !== $first, $count("SELECT status FROM `{$p}alfa_documents` WHERE id = {$first}"),
        $count("SELECT id_replaces FROM `{$p}alfa_documents` WHERE id = {$second}") === $first,
        (string) $db->setQuery("SELECT buyer_name FROM `{$p}alfa_documents` WHERE id = {$second}")->loadResult(),
    ], [200, true, 2, true, $buyerName]);
    // The read names what a document replaced: the replacement the receipt, the receipt nothing.
    $replacementRead = $attributes($ask('GET', "v1/alfa/documents/{$second}"));
    $receiptRead = $attributes($ask('GET', "v1/alfa/documents/{$first}"));
    $k->check('[OP8] ★ the read: the replacement\'s id_replaces is the receipt, the receipt\'s null', [
        \array_key_exists('id_replaces', $replacementRead) ? (int) $replacementRead['id_replaces'] : 'absent',
        \array_key_exists('id_replaces', $receiptRead) ? $receiptRead['id_replaces'] : 'absent',
    ], [$first, null]);

    // [OP9] The correction of o3.
    $correctionRoute = "v1/alfa/orders/{$o3}/correction";
    $quiet = $attributes($ask('GET', $correctionRoute));
    $k->check('[OP9] ★ nothing changed: not available, with its reason and sentence, no fingerprint', [
        $quiet['available'] ?? null, (string) ($quiet['reason'] ?? '') !== '', (string) ($quiet['sentence'] ?? '') !== '',
        \array_key_exists('fingerprint', $quiet) ? $quiet['fingerprint'] : 'absent',
    ], [false, true, true, null]);
    $grown = $ask('POST', "v1/alfa/orders/{$o3}/lines", $base + ['selection' => [(string) $size => $small], 'options' => [(string) $colour => $red]]);

    if ((int) $grown['status'] !== 200) {
        echo '  note [OP9] the line was refused ' . (int) $grown['status'] . ': ' . ApiCall::errorTitle($grown) . "\n";
    }

    $proposal = $attributes($ask('GET', $correctionRoute));
    $documents = $documentsOf($o3);
    $stale = $ask('POST', $correctionRoute, ['fingerprint' => 'not-the-preview']);
    $k->check('[OP9] ★ a line added: available (positive) with a fingerprint; another fingerprint, 409 with meta.code, nothing issued', [
        (int) $grown['status'], $proposal['available'] ?? null, $proposal['direction'] ?? null, (string) ($proposal['fingerprint'] ?? '') !== '',
        (int) $stale['status'], (string) ($stale['json']['meta']['code'] ?? '') !== '', $documentsOf($o3) === $documents,
    ], [200, true, 'positive', true, 409, true, true]);
    $corrected = $ask('POST', $correctionRoute, ['fingerprint' => (string) ($proposal['fingerprint'] ?? '')]);
    $k->check('[OP9] ★ the preview\'s fingerprint: 200, meta.document, one document more', [
        (int) $corrected['status'], (int) ($meta($corrected, 'document')['id'] ?? 0) > 0, $documentsOf($o3) === $documents + 1,
    ], [200, true, true]);

    // [OP10] The plugins' actions of o1, which holds a payment and, booked over REST, a parcel of the kit's own shipping
    // method.
    // The route answers the order (200), its parcels with it, as the order screen shows the order after its parcel form.
    $method = $k->carrier;
    $parcels = static fn (): int => $count("SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order = {$o1}");
    $parcelsBefore = $parcels();
    $parcel = $ask('POST', "v1/alfa/orders/{$o1}/shipments", ['id_shipment_method' => $method]);

    if ((int) $parcel['status'] !== 200 || $parcels() !== $parcelsBefore + 1) {
        throw new RuntimeException('The parcel of o1 (shipping method ' . $method . ') was not booked: ' . (int) $parcel['status'] . ', '
            . $parcels() . ' parcels where ' . ($parcelsBefore + 1) . ' were meant, the answer ' . substr((string) $parcel['body'], 0, 2000));
    }

    $read = $ask('GET', "v1/alfa/orders/{$o1}/actions");
    // What the order screen's panels read of the same order, loaded by the administrator's model as the screen loads it.
    $screenOrder = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true])->getItem($o1);
    $screen = ActionRegistry::orderActions(order: $screenOrder);
    $byRow = static fn (array $rows): array => array_map(static fn (array $actions): array => array_column($actions, 'id'), $rows);
    $actionRoute = "v1/alfa/orders/{$o1}/payments/{$pay1}/actions/";
    $k->check('[OP10] ★ the actions of an order with a payment and a parcel: 200, the order screen\'s own by payment and by shipment, no PHP problem', [
        (int) $read['status'], \count((array) ($screenOrder->payments ?? [])), \count((array) ($screenOrder->shipments ?? [])),
        $byRow((array) ($attributes($read)['payments'] ?? [])), $byRow((array) ($attributes($read)['shipments'] ?? [])),
        array_values(array_filter((array) $read['log'])),
    ], [200, 1, 1, $byRow($screen['payments']), $byRow($screen['shipments']), []]);
    $refused = [
        'no once' => $errors($ask('POST', $actionRoute . 'capture', [])),
        'fields a list' => $errors($ask('POST', $actionRoute . 'capture', ['once' => $run . '-a', 'fields' => ['x']])),
        'an action it does not offer' => $ask('POST', $actionRoute . 'nosuch' . strtolower($k->run), ['once' => $run . '-b'])['status'],
        'a payment of another order' => $ask('POST', "v1/alfa/orders/{$o1}/payments/{$pay3}/actions/capture", ['once' => $run . '-c'])['status'],
    ];
    $k->check('[OP10] ★ refused', $refused, [
        'no once' => ['422 /once'],
        'fields a list' => ['422 /fields'],
        'an action it does not offer' => 422,
        'a payment of another order' => 404,
    ]);

    // [OP12] o2's delivery details changed by PATCH: the order's change history as the order screen's save writes it
    // (OrderModel::logOrderChanges(), reading the order as stored before the change), and the read unchanged beside it.
    $orderRoute = "v1/alfa/orders/{$o2}";
    $detailed = $ask('PATCH', $orderRoute, [FieldsHelper::FIELDS_KEY => $fields]);
    $readBefore = $ask('GET', $orderRoute);
    $edited = $ask('PATCH', $orderRoute, [FieldsHelper::FIELDS_KEY => [$textField => $run . ' moved on']]);
    $after = $ask('GET', $orderRoute);
    $entry = $db->setQuery("SELECT event, summary, context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$o2} AND event = 'order.edited' ORDER BY id DESC LIMIT 1")->loadAssoc() ?: [];
    $context = json_decode((string) ($entry['context'] ?? ''), true);
    $k->check('[OP12] ★ a PATCH of the delivery details: 200, the history entry the screen writes (order.edited, the field from its stored text to the new)', [
        (int) $detailed['status'], (int) $edited['status'], (string) ($entry['event'] ?? ''),
        \in_array($textField, explode(', ', substr((string) ($entry['summary'] ?? ''), \strlen('Edited: '))), true),
        \is_array($context) ? ($context[$textField] ?? null) : null,
    ], [200, 200, 'order.edited', true, ['from' => $asStored($run . ' ' . $textField), 'to' => $asStored($run . ' moved on')]]);
    // The details are kept in an address row the order points at; a row an order's history names is never written
    // over, so the change lands on a new row and the order points at it (OrderModel's save): the pointers may move.
    $moved = ['delivery_address', 'invoice_address', 'id_address_delivery', 'id_address_invoice', 'modified', 'modified_by'];
    $differing = static function (array $one, array $other) use ($moved): array {
        $keys = array_diff(array_unique(array_merge(array_keys($one), array_keys($other))), $moved);

        return array_values(array_filter($keys, static fn (string $key): bool => json_encode($one[$key] ?? null) !== json_encode($other[$key] ?? null)));
    };
    $k->check('[OP12] ★ the read: GET answers what the PATCH answered (the attributes that differ named), and every attribute but the details, the rows they are kept in and the time of the change as before it', [
        $differing($attributes($after), $attributes($edited)), $differing($attributes($after), $attributes($readBefore)),
        (string) ($attributes($after)['delivery_address'][$textField] ?? ''),
    ], [[], [], $asStored($run . ' moved on')]);
} catch (Throwable $e) {
    $k->check('[run] the run went through', $e::class . ': ' . $e->getMessage(), '');
}

// [OP11]
$k->check('[OP11] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_map(static fn ($log): array => (array) $log, $logs ?: [[]])))), []);
$teardown();
// The one-time keys: a claim the run left, or one gone that the shop still keeps, is the run's; a claim older than the
// shop keeps them went with the clean-up the run's own claims ran.
$claimsAfter = $claims();
$expiredBefore = gmdate('Y-m-d H:i:s', time() - (int) (new ReflectionClassConstant(ActionRegistry::class, 'ONCE_KEEP_DAYS'))->getValue() * 86400);
$claimsGone = array_diff_key($claimsBefore, $claimsAfter);
$k->check('[OP11] the one-time keys: none the run claimed is left, and none the shop still keeps is gone', [
    array_keys(array_diff_key($claimsAfter, $claimsBefore)), array_keys(array_filter($claimsGone, static fn (string $claimed): bool => $claimed >= $expiredBefore)),
], [[], []]);
// The run's Super User and its token go now, with every line its requests left in Joomla's action log, which the
// count leaves out (ApiCall::close()). What is left of the run there, and in the search words its product's saves
// wrote, is read on a connection of the census's own.
$api->close();
$oracle = BackgroundTables::second();
$k->check('[OP11] the shop\'s default receipt series are as they were (second connection)', array_map('intval', $oracle->setQuery("SELECT id FROM `{$p}alfa_document_series` WHERE is_default = 1 AND doc_type = " . $oracle->quote($receiptType))->loadColumn() ?: []), $defaults);
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId], 'item_id' => $runItems];
BackgroundTables::say(judged: [], arm: 'OP11', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
$wordsLeft = static fn (): array => array_filter([$p . 'alfa_search_words' => (int) $oracle->setQuery(
    'SELECT COUNT(*) FROM ' . $oracle->quoteName('#__alfa_search_words') . ' WHERE item_id IN (' . implode(',', array_map('intval', $runItems ?: [0])) . ')',
)->loadResult()]);
// The price index rows of the run's product are read by its id with the rest: a row of a product that is gone cannot be
// planted, as the shop's foreign key removes it with its product, so the read after the teardown is its own proof.
$k->check('[OP11] no line of the run\'s user is left in Joomla\'s action log, no single or job it queued or about the run\'s orders in the shop\'s queue, in any state, no price index row of the run\'s product, and no search word of it', [$runLeft(), $wordsLeft()], [[], []]);
$k->check('[OP11] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued in the shop\'s queue, a single of no user about the run\'s order', [
    BackgroundTables::planted(db: $db, left: $wordsLeft,
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => (int) ($runItems[0] ?? 0)]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'subject_type' => 'order', 'subject_id' => (int) (FixtureIds::of('alfa_orders')[0] ?? 0)]]),
], [[], [], [], []]);
$k->finish();

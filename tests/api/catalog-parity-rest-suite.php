<?php

/**
 * The product and category screens' buttons over REST, each run by the code the button runs: the lists' Batch, Save as
 * Copy, the variants grid's Generate, the Downloads tab, the field order and Required choices, a field's Visibility and
 * its plugin's actions, the prices editor's preview, a discount's Reach card, and the reads that lacked what the forms
 * show (a category's audience and layouts, an item field's visibility rule, a discount's badge).
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed: two unpublished categories and an unpublished product of
 * the run's own made over REST (not tracking stock, so no stock or price is told to anyone), a variant field of the
 * run's scoped to the run's category with two values, an unpublished checkout field hidden in every section and an
 * unpublished checkout group, and an unpublished discount of the run's category. Everything is removed by id on every
 * exit path, the products and the categories through the API's own delete, the files of the downloads through the code
 * the Downloads tab deletes them with, and what the shop derives from them: the products' search words and price index
 * rows go with their delete, the delayed run of the shop's checks their saves owed is withdrawn (DelayedRuns), and the
 * lines the API's writes left in Joomla's action log go with the run's user (ApiCall::close()).
 *
 * THE QUEUE. The singles and jobs the run's requests queued in the shop's queue are the run's, in any state: the
 * shop's runner may run them on the run's rows, and they go with the run's user (ApiCall::close()). The end arm reads
 * that none is left, and a job of the run's user left behind for a moment turns it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [CP1]  ★ the one batch route: POST <resource>/batch is routed for the Products, Categories and Checkout fields lists
 *          alone, the three whose model declares batch commands, each asking its list's Edit; a resource without them
 *          (manufacturers) has no route, 404. ★ The Products list's Batch by it: {"cid": [...], "batch":
 *          {"category_id": [...]}} gives the products those categories, meta.batch names the records and the fields run;
 *          refused at its pointer by the item model's batch, nothing written: no cid, a record that does not exist, an
 *          empty batch, label_place without label_add, a category that does not exist. ★ The list's Batch button runs the
 *          same model: the dialog's post (strings, its label places left empty) gives the product one category, and a
 *          manufacturer that does not exist is refused whole with its field named, nothing written
 *   [CP2]  ★ the Categories list's Batch by the same route moves a category under another and back to the root ("root")
 *   [CP3]  ★ the Checkout fields list's Batch by the same route puts a field in a group, and "No group" (0) takes it out
 *          of it; a group that does not exist is refused at its field
 *   [CP4]  ★ Save as Copy: 201, Location, a new product with the original's names in every language, its categories,
 *          its own addresses, and no SKU (the original's), said in meta.warnings; a body is refused; a product that does
 *          not exist is 404. ★ Its images: by REST and by the form's Save as Copy (the item screen's controller, as the
 *          form posts it), the copy has the original's images as rows of its own, the same files in their order with
 *          their alt texts, and the original's rows are not touched; a write naming another product's rows passes them
 *          over
 *   [CP5]  ★ Generate: the product's two variants of the field's two values, meta.generated.created 2; refused at its
 *          pointer: no values, a field the panel does not offer, a value not of the field
 *   [CP6]  ★ the Downloads tab: a file sent as base64 is stored (201, Location, its name, size and hash, no storage key),
 *          listed, its title and limits changed, replaced by another file (a new hash), deleted (204); a body without a
 *          file and bytes that are not base64 are refused; every field a file is read with is a column of its row, but
 *          the file name, which is the one the customer receives
 *   [CP7]  ★ the field order and the Required choices, read and written as the Variants tab posts them; an order that
 *          is not the product's fields is refused
 *   [CP8]  ★ a field's Visibility for the product: read (none), saved, read back with its state, removed with null; a
 *          rule that is not JSON is refused
 *   [CP9]  a field's actions: the list its plugin offers (200), an action it does not run refused, nothing written
 *   [CP10] ★ the prices editor's preview: a saved product's row (200, a, b, the tax factor, the taxes and discounts), a
 *          product not saved yet without a category (422, the editor's sentence) and with one (200); an id of another
 *          shape refused at its pointer
 *   [CP11] ★ the reads: a category's allowedUsers, allowedUserGroups and layouts; an item field's showon and
 *          showon_effect; a discount's tag_list_slot, tag_item_slot, tag_bg, tag_color, tag_class and tag_corner
 *   [CP12] ★ an item field's PATCH that leaves the rule, its effect and the plugin's settings out keeps them; showon null
 *          removes the rule alone
 *   [CP13] ★ a discount's Reach card: read (no check yet), Check again (200 with the check, or 202 with the job's address),
 *          read back with the check
 *   [CP14] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it held,
 *          read on a second connection, and no table of the run is left; nor is a line of the run's user in the action
 *          log, a job it queued, a delayed run its writes owed or the reach the shop keeps of its discount, which the
 *          count leaves out; the run's checkout field made no column in the customers' table; a search word of the
 *          run's product, a line of the run's user, a job it queued and its discount's reach, each left behind for a
 *          moment, turn it red
 *   [CP15] ★ Location names each record a write created at its address as before (http://localhost/api/index.php/ and
 *          its route): a category and a product made by the create, Save as Copy, a download, a field value made over
 *          REST, a combination made over REST of that value
 *   [CP16] ★ two categories named alike, the name ending in a number (Offers <run> 2026), made by POST with their
 *          names alone: the first's address is offers-<run>-2026 in every language, the second's offers-<run>-2026-2
 *          after it, never offers-<run>-2027. The run's product, made by POST with its names alone, has its address
 *          in every language too
 *   [CP17] ★ an address longer than its column: two categories named alike in 255 characters, the name's full length,
 *          the last ones a letter written in two (ß, ss), so the address made from it runs past 255: the first's
 *          address is cut to 255 characters, the second's to 253 with -2, in every language (with Unicode aliases on,
 *          the letter stays one and the address is 255 from the start)
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/catalog-parity-rest-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Download\ItemDownloadFiles;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// Joomla's own words, as the administrator loads them when it starts (CMSApplication::loadLibraryLanguage()): the
// screens' controllers say a refusal in them (the list's Batch: JLIB_APPLICATION_ERROR_BATCH_FAILED with the refusal).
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

echo "The product and category screens' buttons over REST\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
$run = 'CP' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
// When the run began: a committed save or delete of a product owes the shop's setup checklist a delayed run that no id
// of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$owedSince = DelayedRuns::since(db: $db);
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

/** The language tables of a record kind that hold its names: <table>_<language> with its key and a name column. */
$nameTables = static function (string $table, string $key) use ($db): array {
    return array_values(array_filter($db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . str_replace('_', '\\_', $table) . "\\_%'")->loadColumn() ?: [], static function (string $one) use ($db, $key): bool {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $one)) {
            return false;
        }

        $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($one))->loadColumn() ?: [];

        return \in_array($key, $columns, true) && \in_array('name', $columns, true);
    }));
};
$fieldNames = $nameTables('alfa_item_fields', 'id_item_field');

$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};

// The run's rows, removed by id on every exit path: the products and the categories through the API's own delete, the
// downloads' files through the code the Downloads tab deletes them with, the rest by the ids recorded here. An empty
// list skips its statement.
$owned = ['items' => [], 'categories' => [], 'field' => 0, 'values' => [], 'formfield' => 0, 'group' => 0, 'discount' => 0, 'user' => $api->userId];
// The run's products and its discount, kept after the teardown for [CP14].
$runItems = [];
$runDiscount = 0;
$teardown = static function () use (&$owned, $db, $p, $fieldNames, $languages, $since, $owedSince, $ask): void {
    $items = array_values(array_filter(array_map('intval', $owned['items']), static fn (int $id): bool => $id > 0));
    $logged = $items;

    if ($items !== []) {
        $list = implode(',', $items);
        $combinations = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id IN ({$list})")->loadColumn() ?: []);

        // The files first, through the Downloads tab's delete: the row and its stored object.
        foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName(ItemDownloadFiles::TABLE) . " WHERE item_id IN ({$list})")->loadObjectList() ?: [] as $row) {
            ItemDownloadFiles::delete(row: $row);
        }

        foreach ($items as $item) {
            $ask('PATCH', 'v1/alfa/items/' . $item, ['state' => -2]);
            $ask('DELETE', 'v1/alfa/items/' . $item);
        }

        foreach (['alfa_items_shipments', 'alfa_skus', 'alfa_item_field_overrides', 'alfa_item_combination_field_params'] as $table) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$list})")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_media` WHERE origin = 'item' AND item_id IN ({$list})")->execute();
        // A product's delete records the retirement of its stock units as an operation of its own (the inventory's
        // audit keeps it after the product): the run's products' are the run's.
        $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'catalog_edit' AND source_id IN ({$list})")->execute();

        if ($combinations !== []) {
            $ids = implode(',', $combinations);
            $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE combination_id IN ({$ids})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_item_combination_values` WHERE combination_id IN ({$ids})")->execute();

            foreach ($languages as $language) {
                foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_item\\_combinations\\_{$language}'")->loadColumn() ?: [] as $table) {
                    $db->setQuery('DELETE FROM ' . $db->quoteName((string) $table) . " WHERE id_item_combination IN ({$ids})")->execute();
                }
            }

            $db->setQuery("DELETE FROM `{$p}alfa_item_combinations` WHERE id IN ({$ids})")->execute();
        }

        $owned['items'] = [];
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
        $field = (int) $owned['field'];

        foreach ($fieldNames as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_item_field = {$field}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_item_field_categories` WHERE item_field_id = {$field}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_item_fields` WHERE id = {$field}")->execute();
        $owned['field'] = 0;
    }

    if ((int) $owned['discount'] > 0) {
        $discount = (int) $owned['discount'];
        $db->setQuery("DELETE FROM `{$p}alfa_discount_categories` WHERE discount_id = {$discount}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(DiscountReach::META_PREFIX . $discount))->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_discounts` WHERE id = {$discount}")->execute();
        $owned['discount'] = 0;
    }

    if ((int) $owned['formfield'] > 0) {
        $db->setQuery("DELETE FROM `{$p}alfa_form_fields` WHERE id = " . (int) $owned['formfield'])->execute();
        $owned['formfield'] = 0;
    }

    if ((int) $owned['group'] > 0) {
        $db->setQuery("DELETE FROM `{$p}alfa_form_field_groups` WHERE id = " . (int) $owned['group'])->execute();
        $owned['group'] = 0;
    }

    // The categories, the child first: a category with a child is not deleted.
    $categories = array_reverse(array_values(array_filter(array_map('intval', $owned['categories']), static fn (int $id): bool => $id > 0)));

    foreach ($categories as $category) {
        $ask('PATCH', 'v1/alfa/categories/' . $category, ['parent_id' => 0]);
    }

    foreach ($categories as $category) {
        $ask('PATCH', 'v1/alfa/categories/' . $category, ['state' => -2]);
        $ask('DELETE', 'v1/alfa/categories/' . $category);
        $logged[] = $category;
    }

    $owned['categories'] = [];

    // What the API's writes of the run's products and categories wrote to Joomla's action log as the run's user.
    if ($logged !== []) {
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $owned['user']
            . ' AND log_date >= ' . $db->quote($since))->execute();
    }

    DelayedRuns::withdraw(db: $db, since: $owedSince);
};
register_shutdown_function($teardown);

/** A text in every content language, as a write sends it. */
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
$data = static fn (array $answer): array => (array) ($answer['json']['data'] ?? []);
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
$column = static fn (string $sql): array => array_map('intval', $oracle->setQuery($sql)->loadColumn() ?: []);

try {
    $first = $ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]);
    $cat = (int) ($first['json']['data']['id'] ?? 0);
    $owned['categories'][] = $cat;
    $second = $ask('POST', 'v1/alfa/categories', $named($run . ' second category') + ['parent_id' => 0, 'state' => 0]);
    $cat2 = (int) ($second['json']['data']['id'] ?? 0);
    $owned['categories'][] = $cat2;
    $currency = (int) $db->setQuery("SELECT id FROM `{$p}alfa_currencies` WHERE number = " . (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 0))->loadResult();
    $made = $ask('POST', 'v1/alfa/items', $named($run . ' product') + [
        'sku' => $run, 'state' => 0, 'manage_stock' => 0, 'id_category_default' => $cat, 'categories' => [$cat],
        'prices' => [['id' => 0, 'value' => '10.00', 'currency_id' => $currency, 'quantity_start' => 1]],
    ]);
    $item = (int) ($made['json']['data']['id'] ?? 0);
    $owned['items'][] = $runItems[] = $item;

    // A fixture that was not made stops the run: nothing is written for an id that is not the run's.
    if ($cat <= 0 || $cat2 <= 0 || $item <= 0) {
        throw new RuntimeException('A category or the product was not made: ' . ApiCall::errorTitle($item <= 0 ? $made : ($cat <= 0 ? $first : $second)));
    }

    // The variant field of the run's category, named in every language, and its two values.
    $field = (object) ['type' => 'choice', 'informational' => 0, 'required' => 0,
        'show_on_listing' => 0, 'params' => '{}', 'state' => 1, 'ordering' => 0];
    $db->insertObject('#__alfa_item_fields', $field, 'id');
    $fid = (int) $field->id;
    $owned['field'] = $fid;

    foreach ($fieldNames as $table) {
        $db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (id_item_field, name) VALUES (' . $fid . ', ' . $db->quote($run . ' size') . ')')->execute();
    }

    $db->setQuery("INSERT INTO `{$p}alfa_item_field_categories` (item_field_id, category_id) VALUES ({$fid}, {$cat})")->execute();
    $values = [];

    foreach (['S', 'M'] as $n => $label) {
        $value = (object) ['item_field_id' => $fid, 'params' => '{}', 'state' => 1, 'ordering' => $n];
        $db->insertObject('#__alfa_item_field_values', $value, 'id');
        $owned['values'][] = (int) $value->id;
        $values[] = (int) $value->id;

        foreach ($languages as $language) {
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_field_values_' . $language) . ' (id_item_field_value, name, alias) VALUES ('
                . (int) $value->id . ', ' . $db->quote($label) . ', ' . $db->quote(strtolower($label) . '-' . $value->id) . ')')->execute();
        }
    }

    // A checkout group and a checkout field of the run's, unpublished and hidden in every section.
    $group = (object) ['ordering' => 0, 'state' => 0, 'created_by' => 0];
    $db->insertObject('#__alfa_form_field_groups', $group, 'id');
    $owned['group'] = (int) $group->id;
    $formfield = (object) ['group_id' => 0, 'type' => 'text', 'params' => '{}', 'field_name' => strtolower($run . '_note'), 'registration' => 0, 'billing' => 0,
        'shipping' => 0, 'ordering' => 0, 'created_by' => 0, 'state' => 0];
    $db->insertObject('#__alfa_form_fields', $formfield, 'id');
    $owned['formfield'] = (int) $formfield->id;

    // An unpublished discount of the run's category: it reaches the run's product, and prices nothing.
    $rule = (object) ['value' => 5, 'is_amount' => 0, 'behavior' => 0, 'apply_before_tax' => 0, 'state' => 0, 'ordering' => 0, 'created_by' => 0,
        'modified' => $since, 'modified_by' => 0, 'tag_bg' => '#123456', 'tag_corner' => 'top-right'];
    $db->insertObject('#__alfa_discounts', $rule, 'id');
    $owned['discount'] = $runDiscount = (int) $rule->id;
    $db->setQuery("INSERT INTO `{$p}alfa_discount_categories` (discount_id, category_id) VALUES (" . (int) $rule->id . ", {$cat})")->execute();

    check('[CP0] the fixtures: two categories, a product, a field with two values, a checkout field and group, a discount', [
        [$first['status'], $second['status'], $made['status']], $fid > 0, \count($values), $owned['group'] > 0, $owned['formfield'] > 0, $owned['discount'] > 0,
    ], [[201, 201, 201], true, 2, true, true, true]);
    $route = 'v1/alfa/items/' . $item;
    $missing = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_items`")->loadResult();
    $categoriesOf = static fn (int $id): array => $column("SELECT category_id FROM `{$p}alfa_items_categories` WHERE item_id = {$id} ORDER BY category_id");

    // [CP1] The batch routes core registers, and what each asks.
    $batchRoutes = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_ends_with($entry['route']->getPattern(), '/batch')) {
            $batchRoutes[$entry['route']->getPattern()] = [$entry['route']->getMethods(), $entry['route']->getController(), $entry['access']?->permissions];
        }
    }

    ksort($batchRoutes);
    check('[CP1] ★ POST <resource>/batch is routed for the three lists whose model declares batch commands, each asking its list\'s Edit', $batchRoutes, [
        'v1/alfa/categories/batch' => [['POST'], 'categories.batch', ['alfa.categories.edit']],
        'v1/alfa/formfields/batch' => [['POST'], 'formfields.batch', ['alfa.formfields.edit']],
        'v1/alfa/items/batch' => [['POST'], 'items.batch', ['alfa.items.edit']],
    ]);
    check('[CP1] a resource whose list has no Batch has no batch route: 404', $ask('POST', 'v1/alfa/manufacturers/batch', ['cid' => [1], 'batch' => ['x' => 1]])['status'], 404);

    $batch = $ask('POST', 'v1/alfa/items/batch', ['cid' => [$item], 'batch' => ['category_id' => [$cat, $cat2]]]);
    check('[CP1] ★ the Products list\'s Batch gives the product both categories, meta.batch names them', [$batch['status'], $errors($batch),
        $batch['json']['meta']['batch']['cid'] ?? null, $batch['json']['meta']['batch']['changed'] ?? null, $categoriesOf($item)],
        [200, [], [$item], ['category_id'], [min($cat, $cat2), max($cat, $cat2)]]);
    $refused = [
        'no cid' => $ask('POST', 'v1/alfa/items/batch', ['batch' => ['category_id' => [$cat]]]),
        'a record that does not exist' => $ask('POST', 'v1/alfa/items/batch', ['cid' => [$missing], 'batch' => ['category_id' => [$cat]]]),
        'an empty batch' => $ask('POST', 'v1/alfa/items/batch', ['cid' => [$item], 'batch' => []]),
        'label_place alone' => $ask('POST', 'v1/alfa/items/batch', ['cid' => [$item], 'batch' => ['label_place' => ['corner' => 'top-left']]]),
        'a category that does not exist' => $ask('POST', 'v1/alfa/items/batch', ['cid' => [$item], 'batch' => ['category_id' => [$missing + 50000]]]),
    ];
    check('[CP1] ★ refused at its pointer, nothing written', [array_map($errors, $refused), $categoriesOf($item)], [[
        'no cid' => ['422 /cid'],
        'a record that does not exist' => ['422 /cid/0'],
        'an empty batch' => ['422 /batch'],
        'label_place alone' => ['422 /batch/label_place'],
        'a category that does not exist' => ['422 /batch/category_id/0'],
    ], [min($cat, $cat2), max($cat, $cat2)]]);

    // The list's Batch button, as the dialog posts it: the item screen's controller, the form token, cid and batch.
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $input = $app->getInput();
    $dialog = static function (array $cid, array $fields) use ($app, $input, $factory, &$owned): array {
        $app->loadIdentity(new User((int) $owned['user']));
        $token = Session::getFormToken();
        $input->post->set($token, '1');
        $input->post->set('cid', $cid);
        $input->post->set('batch', $fields);
        $controller = $factory->createController('Item', 'Administrator', [], $app, $input);

        try {
            $controller->execute('batch');
            $told = [(new ReflectionProperty($controller, 'messageType'))->getValue($controller), (string) (new ReflectionProperty($controller, 'message'))->getValue($controller)];
        } catch (\Throwable $e) {
            $told = ['thrown', \get_class($e) . ': ' . $e->getMessage()];
        } finally {
            $input->post->set($token, null);
            $input->post->set('cid', null);
            $input->post->set('batch', null);
            $app->loadIdentity(new User(0));
        }

        return $told;
    };
    $place = ['list_slot' => '', 'item_slot' => '', 'corner' => ''];
    $oneCategory = $dialog([(string) $item], ['category_id' => [(string) $cat], 'label_place' => $place]);
    $categoriesByDialog = $categoriesOf($item);
    $badManufacturer = $dialog([(string) $item], ['category_id' => [(string) $cat2], 'manufacturer_id' => [(string) ($missing + 50000)], 'label_place' => $place]);
    check('[CP1] ★ the list\'s Batch button runs the same model: the dialog\'s post gives the product one category; a manufacturer that does not exist refuses it whole, its field named, nothing written', [
        $oneCategory[0], $categoriesByDialog, $badManufacturer[0], str_contains($badManufacturer[1], 'batch.manufacturer_id[0]'), $categoriesOf($item),
    ], ['message', [$cat], 'warning', true, [$cat]]);
    $back = $ask('POST', 'v1/alfa/items/batch', ['cid' => [$item], 'batch' => ['category_id' => [$cat, $cat2]]]);
    check('[CP1] and the route gives it both again', [$back['status'], $categoriesOf($item)], [200, [min($cat, $cat2), max($cat, $cat2)]]);

    // [CP2]
    $parentOf = static fn (int $id): int => (int) $oracle->setQuery("SELECT parent_id FROM `{$p}alfa_categories` WHERE id = {$id}")->loadResult();
    $under = $ask('POST', 'v1/alfa/categories/batch', ['cid' => [$cat2], 'batch' => ['parent_id' => $cat]]);
    $underParent = $parentOf($cat2);
    $root = $ask('POST', 'v1/alfa/categories/batch', ['cid' => [$cat2], 'batch' => ['parent_id' => 'root']]);
    check('[CP2] ★ the Categories list\'s Batch moves a category under another and back to the root', [$under['status'], $errors($under), $underParent,
        $root['status'], $parentOf($cat2)], [200, [], $cat, 200, 0]);

    // [CP3]
    $groupOf = static fn (): int => (int) $oracle->setQuery("SELECT group_id FROM `{$p}alfa_form_fields` WHERE id = " . (int) $owned['formfield'])->loadResult();
    $into = $ask('POST', 'v1/alfa/formfields/batch', ['cid' => [$owned['formfield']], 'batch' => ['group_id' => $owned['group']]]);
    $inGroup = $groupOf();
    $none = $ask('POST', 'v1/alfa/formfields/batch', ['cid' => [$owned['formfield']], 'batch' => ['group_id' => 0]]);
    $noGroup = $groupOf();
    $badGroup = $ask('POST', 'v1/alfa/formfields/batch', ['cid' => [$owned['formfield']], 'batch' => ['group_id' => $owned['group'] + 100000]]);
    check('[CP3] ★ the Checkout fields list\'s Batch: into the group, then "No group" (0) out of it; a group that does not exist refused', [
        $into['status'], $inGroup, $none['status'], $noGroup, $errors($badGroup), $groupOf(),
    ], [200, $owned['group'], 200, 0, ['422 /batch/group_id'], 0]);

    // [CP4] The product's two images, rows of its own (their files need not exist: a copy names the same files).
    foreach (['a' => 0, 'b' => 1] as $tag => $place) {
        $image = (object) ['item_id' => $item, 'type' => 'image', 'path' => 'images/commerce/' . strtolower($run) . '-' . $tag . '.jpg',
            'thumbnail' => 'images/commerce/' . strtolower($run) . '-' . $tag . '-thumb.jpg', 'color' => '#11223' . $place, 'alt' => $run . ' ' . $tag,
            'ordering' => $place, 'origin' => 'item', 'thumbnail_origin' => 'image'];
        $db->insertObject('#__alfa_media', $image, 'id');
    }

    // An item's image rows as they stand, on the second connection: whole for the original, its image for a copy.
    $imagesOf = static fn (int $id, bool $whole): array => array_map(
        static fn (array $row): array => $whole ? $row : array_intersect_key($row, array_flip(['type', 'path', 'thumbnail', 'color', 'alt', 'ordering', 'origin', 'thumbnail_origin'])),
        $oracle->setQuery("SELECT * FROM `{$p}alfa_media` WHERE item_id = {$id} AND origin = 'item' ORDER BY ordering, id")->loadAssocList() ?: [],
    );
    $originalImages = $imagesOf($item, true);
    $copy = $ask('POST', $route . '/copy');
    $copyId = (int) ($copy['json']['data']['id'] ?? 0);

    if ($copyId > 0) {
        $owned['items'][] = $runItems[] = $copyId;
    }

    $original = $ask('GET', $route . '?include=translations');
    $copied = $ask('GET', 'v1/alfa/items/' . $copyId . '?include=translations');
    $names = static fn (array $answer): array => array_map(static fn (array $one): string => (string) ($one['name'] ?? ''), (array) ($attributes($answer)['translations'] ?? []));
    $aliases = static fn (array $answer): array => array_map(static fn (array $one): string => (string) ($one['alias'] ?? ''), (array) ($attributes($answer)['translations'] ?? []));
    check('[CP4] ★ Save as Copy: 201, Location, a new product with the original\'s names and categories', [$copy['status'], $copyId > 0 && $copyId !== $item,
        str_ends_with((string) ($copy['headers']['location'] ?? ''), '/v1/alfa/items/' . $copyId), $names($copied) === $names($original) && $names($original) !== [],
        $categoriesOf($copyId)], [201, true, true, true, $categoriesOf($item)]);
    $sameAlias = array_intersect_assoc(array_filter($aliases($copied)), array_filter($aliases($original)));
    check('[CP4] ★ its own addresses, and no SKU: the original\'s, said in meta.warnings', [$sameAlias, \array_key_exists('sku', $attributes($copied)),
        (string) ($attributes($copied)['sku'] ?? ''), \count((array) ($copy['json']['meta']['warnings'] ?? [])) > 0], [[], true, '', true]);
    check('[CP4] a body is refused; a product that does not exist is 404', [$ask('POST', $route . '/copy', ['sku' => 'x'])['status'],
        $ask('POST', 'v1/alfa/items/' . $missing . '/copy')['status']], [422, 404]);
    check('[CP4] ★ the copy has the original\'s images as rows of its own, in their order with their alt texts; the original\'s rows are not touched', [
        \count($originalImages), $imagesOf($copyId, false), array_intersect(array_column($imagesOf($copyId, true), 'id'), array_column($originalImages, 'id')),
        $imagesOf($item, true),
    ], [2, $imagesOf($item, false), [], $originalImages]);

    // The form's Save as Copy, run by the item screen's controller as the form posts it: the original as its form loads
    // it, its images as the form's tiles by the original's row ids, the task save2copy with the original's id. The
    // request carries the task as Joomla's dispatcher leaves it (item.save2copy split, task save2copy): the models read
    // a copy off it, as Joomla's own do.
    $reader = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
    $loaded = $reader->getItem($item);
    $tiles = [];

    foreach ($originalImages as $row) {
        $tiles[(string) $row['id']] = ['source' => $row['path'], 'thumbnail' => $row['thumbnail'], 'alt' => $row['alt'], 'type' => $row['type'], 'delete' => 0];
    }

    $jform = ['media' => $tiles] + MultilingualHelper::getMultilingualDataFlat(currentId: $item, primaryColumnName: 'id_item', tableName: '#__alfa_items')
        + array_diff_key(get_object_vars($loaded), array_flip(['medias', 'asset_id', 'checked_out', 'checked_out_time', 'created', 'created_by', 'modified', 'modified_by',
            'hits', 'stock', 'available_quantity', 'inventory_stock', 'inventory_stock_baseline', 'projection_dirty_at', 'commerce_changed_at', 'version', 'typeAlias',
            'tagsHelper']));
    $screen = static function (string $task, int $id, ?array $post) use ($app, $input, $factory, &$owned): string {
        $app->loadIdentity(new User((int) $owned['user']));
        $token = Session::getFormToken();
        $input->post->set($token, '1');
        $input->post->set('jform', $post);
        $input->set('id', $id);
        $input->set('task', $task);
        $controller = $factory->createController('Item', 'Administrator', [], $app, $input);

        try {
            $controller->execute($task);
            $redirect = (new ReflectionProperty($controller, 'redirect'))->getValue($controller);
        } catch (\Throwable $e) {
            $redirect = \get_class($e) . ': ' . $e->getMessage();
        } finally {
            $input->post->set($token, null);
            $input->post->set('jform', null);
            $input->set('id', null);
            $input->set('task', null);
            $app->loadIdentity(new User(0));
        }

        return (string) $redirect;
    };
    $screen('edit', $item, null);
    $landed = $screen('save2copy', $item, $jform);
    parse_str((string) parse_url($landed, PHP_URL_QUERY), $landing);
    $formCopy = (int) ($landing['id'] ?? 0);

    if ($formCopy > 0 && $formCopy !== $item) {
        $owned['items'][] = $runItems[] = $formCopy;
        // The copy's form closed, as its Close button closes it: checked in, its id let go.
        $screen('cancel', $formCopy, null);
    }

    check('[CP4] ★ by the form: the copy has the original\'s images as rows of its own; the original\'s rows are not touched', [
        $formCopy > 0 && $formCopy !== $item && $formCopy !== $copyId, $imagesOf($formCopy, false),
        array_intersect(array_column($imagesOf($formCopy, true), 'id'), array_column($originalImages, 'id')), $imagesOf($item, true),
    ], [true, $imagesOf($item, false), [], $originalImages]);

    // A write that names another product's image rows passes them over: the original's rows stay as they are, and so do
    // the copy's own.
    $copyImages = $imagesOf($copyId, true);
    $foreign = $ask('PATCH', 'v1/alfa/items/' . $copyId, ['medias' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'path' => $row['path'],
        'thumbnail' => $row['thumbnail'], 'alt' => 'changed', 'type' => 'image'], $originalImages)]);
    check('[CP4] ★ a write naming another product\'s image rows leaves them as they are', [$foreign['status'], $imagesOf($item, true), $imagesOf($copyId, true)],
        [200, $originalImages, $copyImages]);

    // [CP5]
    $generate = $ask('POST', $route . '/combinations/generate', ['values' => [(string) $fid => $values]]);
    $variants = $column("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$item}");
    check('[CP5] ★ Generate: the two variants of the two values', [$generate['status'], $errors($generate), $generate['json']['meta']['generated']['created'] ?? null,
        \count($variants), \count($data($generate))], [200, [], 2, 2, 2]);
    check('[CP5] ★ refused at its pointer, nothing written', [
        $errors($ask('POST', $route . '/combinations/generate', ['values' => []])),
        $errors($ask('POST', $route . '/combinations/generate', ['values' => [(string) ($fid + 100000) => $values]])),
        $errors($ask('POST', $route . '/combinations/generate', ['values' => [(string) $fid => [$values[0] + 100000]]])),
        \count($column("SELECT id FROM `{$p}alfa_item_combinations` WHERE item_id = {$item}")),
    ], [['422 /values'], ['422 /values/' . ($fid + 100000)], ['422 /values/' . $fid . '/0'], 2]);

    // [CP6]
    $upload = $ask('POST', $route . '/downloads', ['title' => $run . ' manual', 'file' => ['name' => 'manual.txt', 'content' => base64_encode($run . ' first')]]);
    $file = $attributes($upload);
    $downloadId = (int) ($upload['json']['data']['id'] ?? 0);
    check('[CP6] ★ a file sent as base64 is stored: 201, Location, its name, size and hash, no storage key', [$upload['status'], $errors($upload), $downloadId > 0,
        str_ends_with((string) ($upload['headers']['location'] ?? ''), '/downloads/' . $downloadId), $file['filename'] ?? null, $file['file_size'] ?? null,
        $file['sha256'] ?? null, \array_key_exists('storage_key', $file) || \array_key_exists('storage_disk', $file)],
        [201, [], true, true, 'manual.txt', \strlen($run . ' first'), hash('sha256', $run . ' first'), false]);
    // Every field but the name the customer receives is read from a column of the file's row: none is always empty.
    $fileColumns = array_keys($db->getTableColumns(ItemDownloadFiles::TABLE));
    check('[CP6] every field a file is read with is a column of its row, but the name the customer receives', [
        array_values(array_diff(array_keys($file), $fileColumns, ['filename'])), \array_key_exists('filename', $file),
    ], [[], true]);
    $listed = $ask('GET', $route . '/downloads');
    $changed = $ask('PATCH', $route . '/downloads/' . $downloadId, ['title' => $run . ' guide', 'max_downloads' => 3, 'days_valid' => 30]);
    check('[CP6] ★ listed; its title and limits changed', [$listed['status'], array_column($data($listed), 'id'), $changed['status'],
        [$attributes($changed)['title'] ?? null, $attributes($changed)['max_downloads'] ?? null, $attributes($changed)['days_valid'] ?? null]],
        [200, [(string) $downloadId], 200, [$run . ' guide', 3, 30]]);
    $replaced = $ask('POST', $route . '/downloads/' . $downloadId . '/file', ['file' => ['name' => 'manual-2.txt', 'content' => base64_encode($run . ' second')]]);
    check('[CP6] ★ replaced by another file: its new name and hash', [$replaced['status'], $attributes($replaced)['filename'] ?? null, $attributes($replaced)['sha256'] ?? null],
        [200, 'manual-2.txt', hash('sha256', $run . ' second')]);
    check('[CP6] a body without a file, and bytes that are not base64, are refused', [
        $errors($ask('POST', $route . '/downloads', ['title' => 'x'])),
        $errors($ask('POST', $route . '/downloads', ['file' => ['name' => 'x.txt', 'content' => '***']])),
    ], [['422 /file'], ['422 /file']]);
    $deleted = $ask('DELETE', $route . '/downloads/' . $downloadId);
    check('[CP6] ★ deleted: 204, its row gone', [$deleted['status'], $column('SELECT id FROM ' . $db->replacePrefix(ItemDownloadFiles::TABLE) . " WHERE item_id = {$item}")], [204, []]);

    // [CP7]
    $read = $attributes($ask('GET', $route));
    $order = array_map('intval', (array) ($read['field_order'] ?? []));
    $reversed = array_reverse($order);
    $ordered = $ask('PATCH', $route, ['field_order' => $reversed, 'field_required' => [(string) $fid => true]]);
    $after = $attributes($ask('GET', $route));
    check('[CP7] ★ the field order and Required, written as the Variants tab posts them and read back', [\in_array($fid, $order, true), $ordered['status'], $errors($ordered),
        array_map('intval', (array) ($after['field_order'] ?? [])), (array) ($after['field_required'] ?? [])], [true, 200, [], $reversed, [(string) $fid => true]]);
    $unpinned = $ask('PATCH', $route, ['field_required' => [(string) $fid => null]]);
    check('[CP7] null follows the field again; an order that is not the product\'s fields is refused', [$unpinned['status'], (array) ($attributes($ask('GET', $route))['field_required'] ?? []),
        $errors($ask('PATCH', $route, ['field_order' => [$fid + 100000]]))], [200, [], ['422 /field_order']]);

    // [CP8]
    $visibility = $route . '/fields/' . $fid . '/visibility';
    $rule = ['action' => 'show', 'match' => 'all', 'rules' => [['operand' => $fid . '.value', 'operator' => '=', 'value' => [$values[0]]]]];
    $none = $ask('GET', $visibility);
    $saved = $ask('PUT', $visibility, ['rule' => $rule]);
    $again = $ask('GET', $visibility);
    $cleared = $ask('PUT', $visibility, ['rule' => null]);
    // A rule of none is a null the answer carries: a key left out reads absent (?? would read the null as absent too).
    $ruleOf = static fn (array $answer): mixed => \array_key_exists('rule', $attributes($answer)) ? $attributes($answer)['rule'] : 'absent';
    check('[CP8] ★ a field\'s Visibility: none, saved and read back with its state, removed with null', [
        [$none['status'], $ruleOf($none), $attributes($none)['state'] ?? null],
        [$saved['status'], $attributes($saved)['rule'] ?? null, ($attributes($saved)['state'] ?? 'none') !== 'none'],
        $attributes($again)['rule'] ?? null,
        [$cleared['status'], $ruleOf($cleared), $attributes($cleared)['state'] ?? null],
    ], [[200, null, 'none'], [200, $rule, true], $rule, [200, null, 'none']]);
    check('[CP8] a rule that is not JSON is refused; a field the product does not have is 404', [$errors($ask('PUT', $visibility, ['rule' => '{not json'])),
        $ask('GET', $route . '/fields/' . ($fid + 100000) . '/visibility')['status']], [['422 /rule'], 404]);

    // [CP9]
    $actions = $ask('GET', $route . '/fields/' . $fid . '/actions');
    $act = $ask('POST', $route . '/fields/' . $fid . '/actions/' . strtolower($run) . '_none', ['scope' => 'item']);
    check('[CP9] a field\'s actions: the list its plugin offers; an action it does not run refused', [$actions['status'], \is_array($actions['json']['data'] ?? null),
        \in_array($act['status'], [409, 422], true), $errors($act) !== []], [200, true, true, true]);

    // [CP10]
    $preview = $ask('POST', $route . '/prices/preview', ['currency_id' => $currency, 'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'quantity_start' => 1]);
    $keys = array_intersect(['a', 'b', 'taxFactor', 'decimals', 'taxes', 'discounts', 'baseNet', 'baseSale', 'excluded'], array_keys($attributes($preview)));
    $unsaved = $ask('POST', 'v1/alfa/items/prices/preview', ['currency_id' => $currency]);
    $unsavedWith = $ask('POST', 'v1/alfa/items/prices/preview', ['currency_id' => $currency, 'id_category_default' => $cat, 'categories' => [$cat]]);
    check('[CP10] ★ the prices editor\'s preview: a saved product\'s row, a product not saved yet without and with a category', [
        $preview['status'], \count($keys), $errors($unsaved), ApiCall::errorTitle($unsaved) !== '', $unsavedWith['status'],
    ], [200, 9, ['422 '], true, 200]);
    check('[CP10] an id of another shape is refused at its pointer', $errors($ask('POST', $route . '/prices/preview', ['currency_id' => 'euro'])), ['422 /currency_id']);

    // [CP11]
    $category = $attributes($ask('GET', 'v1/alfa/categories/' . $cat));
    $itemfield = $attributes($ask('GET', 'v1/alfa/itemfields/' . $fid));
    $discount = $attributes($ask('GET', 'v1/alfa/discounts/' . $owned['discount']));
    check('[CP11] ★ a category\'s audience and layouts, an item field\'s visibility rule, a discount\'s badge', [
        [$category['allowedUsers'] ?? 'absent', $category['allowedUserGroups'] ?? 'absent', \array_key_exists('layouts', $category)],
        [\array_key_exists('showon', $itemfield) ? $itemfield['showon'] : 'absent', $itemfield['showon_effect'] ?? 'absent'],
        array_intersect_key($discount, array_flip(['tag_list_slot', 'tag_item_slot', 'tag_bg', 'tag_color', 'tag_class', 'tag_corner'])),
    ], [[[], [], true], [null, 'hide'], ['tag_list_slot' => '', 'tag_item_slot' => '', 'tag_bg' => '#123456', 'tag_color' => '', 'tag_class' => '', 'tag_corner' => 'top-right']]);

    // [CP12] The field's params as its form saves them: the rule, its effect and a setting of the plugin's.
    $stored = static fn (): array => json_decode((string) $oracle->setQuery("SELECT params FROM `{$p}alfa_item_fields` WHERE id = {$fid}")->loadResult(), true) ?: [];
    $ruleText = (string) json_encode($rule, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $db->setQuery("UPDATE `{$p}alfa_item_fields` SET params = " . $db->quote((string) json_encode(['showon' => $ruleText, 'showon_effect' => 'disable', 'cp_setting' => 'kept'])) . " WHERE id = {$fid}")->execute();
    $other = $ask('PATCH', 'v1/alfa/itemfields/' . $fid, ['state' => 1]);
    $afterOther = $stored();
    $ruleOff = $ask('PATCH', 'v1/alfa/itemfields/' . $fid, ['showon' => null]);
    check('[CP12] ★ a PATCH of another key keeps the rule, its effect and the plugin\'s settings; showon null removes the rule alone', [
        $other['status'], $errors($other), [$afterOther['showon'] ?? null, $afterOther['showon_effect'] ?? null, $afterOther['cp_setting'] ?? null],
        $ruleOff['status'], [$stored()['showon'] ?? null, $stored()['showon_effect'] ?? null, $stored()['cp_setting'] ?? null],
    ], [200, [], [$ruleText, 'disable', 'kept'], 200, ['', 'disable', 'kept']]);

    // [CP13]
    $reach = 'v1/alfa/discounts/' . $owned['discount'] . '/reach';
    $unchecked = $ask('GET', $reach);
    $checked = $ask('POST', $reach);

    for ($tries = 0; $checked['status'] === 202 && $tries < 20; $tries++) {
        usleep(250000);
        $checked = $ask('POST', $reach);
    }

    $readBack = $ask('GET', $reach);
    check('[CP13] ★ a discount\'s Reach card: no check yet, Check again, read back with its check', [
        [$unchecked['status'], \array_key_exists('check', $attributes($unchecked)) ? $attributes($unchecked)['check'] : 'absent', \is_array($attributes($unchecked)['reached'] ?? null)],
        [$checked['status'], isset($attributes($checked)['check']['computed_at'])],
        [$readBack['status'], isset($attributes($readBack)['check']['computed_at'])],
    ], [[200, null, true], [200, true], [200, true]]);

    // [CP15] Location names each record a write created at its address, in the form the request was made in. ApiCall's
    // worker calls http://localhost/api/index.php/, the address the hand-built copies gave (Uri::root() under its
    // live_site, then api/index.php/), so each is as it was.
    $valueMade = $ask('POST', 'v1/alfa/itemfields/' . $fid . '/values', $named('L'));
    $valueId = (int) ($valueMade['json']['data']['id'] ?? 0);

    if ($valueId > 0) {
        $owned['values'][] = $valueId;
    }

    $variantMade = $ask('POST', $route . '/combinations', ['values' => [(string) $fid => $valueId]]);
    $variantId = (int) ($variantMade['json']['data']['id'] ?? 0);
    $located = static fn (array $answer): string => (string) ($answer['headers']['location'] ?? '');
    $apiRoot = 'http://localhost/api/index.php/';
    check('[CP15] ★ each record a write created is named at its address, as before: a category and a product (the create), Save as Copy, a download, a field value, a combination', [
        $located($first), $located($made), $located($copy), $located($upload),
        [$valueMade['status'], $located($valueMade)], [$variantMade['status'], $located($variantMade)],
    ], [
        $apiRoot . 'v1/alfa/categories/' . $cat, $apiRoot . 'v1/alfa/items/' . $item, $apiRoot . 'v1/alfa/items/' . $copyId,
        $apiRoot . 'v1/alfa/items/' . $item . '/downloads/' . $downloadId,
        [201, $apiRoot . 'v1/alfa/itemfields/' . $fid . '/values/' . $valueId], [201, $apiRoot . 'v1/alfa/items/' . $item . '/combinations/' . $variantId],
    ]);

    // [CP16] Two categories of one name that ends in a number, side by side at the top: the second's address.
    $offers = 'Offers ' . $run . ' 2026';
    $offersAlias = 'offers-' . strtolower($run) . '-2026';
    $offerIds = [];
    $offerStatus = [];

    foreach ([1, 2] as $copyNumber) {
        $offer = $ask('POST', 'v1/alfa/categories', $named($offers) + ['parent_id' => 0, 'state' => 0]);
        $offerIds[] = $offerId = (int) ($offer['json']['data']['id'] ?? 0);
        $owned['categories'][] = $offerId;
        $offerStatus[] = $offer['status'];
    }

    $aliasesOf = static fn (int $id): array => array_map(
        static fn (string $language): string => (string) $oracle->setQuery('SELECT alias FROM ' . $oracle->quoteName($p . 'alfa_categories_' . $language) . ' WHERE id_category = ' . $id)->loadResult(),
        $languages,
    );
    check('[CP16] ★ two categories named "Offers <run> 2026": the first\'s address offers-<run>-2026 in every language, the second\'s -2 after it, never the next year', [
        $offerStatus, $aliasesOf($offerIds[0]), $aliasesOf($offerIds[1]),
    ], [[201, 201], array_fill(0, \count($languages), $offersAlias), array_fill(0, \count($languages), $offersAlias . '-2')]);
    check('[CP16] ★ the run\'s product, made by POST with its names alone, has its address in every language', array_map(
        static fn (string $language): string => (string) $oracle->setQuery('SELECT alias FROM ' . $oracle->quoteName($p . 'alfa_items_' . $language) . ' WHERE id_item = ' . $item)->loadResult(),
        $languages,
    ), array_fill(0, \count($languages), strtolower($run) . '-product'));

    // [CP17] Two categories whose name, at the name column's 255 characters, gives an address longer than its column.
    $longName = 'Offers ' . $run . ' ';
    $longName .= str_repeat('ß', 255 - mb_strlen($longName, 'UTF-8'));
    $longIds = [];
    $longStatus = [];

    foreach ([1, 2] as $copyNumber) {
        $long = $ask('POST', 'v1/alfa/categories', $named($longName) + ['parent_id' => 0, 'state' => 0]);
        $longIds[] = $longId = (int) ($long['json']['data']['id'] ?? 0);
        $owned['categories'][] = $longId;
        $longStatus[] = $long['status'];
    }

    $firstLong = $aliasesOf($longIds[0]);
    $secondLong = $aliasesOf($longIds[1]);
    check('[CP17] ★ a name of 255 characters whose address runs past 255: the first\'s address is cut to 255 characters in every language', [
        $longStatus, array_map(static fn (string $alias): int => mb_strlen($alias, 'UTF-8'), $firstLong),
        array_map(static fn (string $alias): bool => str_starts_with($alias, 'offers-' . strtolower($run) . '-'), $firstLong),
    ], [[201, 201], array_fill(0, \count($languages), 255), array_fill(0, \count($languages), true)]);
    check('[CP17] ★ the second\'s address is the first\'s 253 characters with -2, within 255', $secondLong, array_map(
        static fn (string $alias): string => rtrim(mb_substr($alias, 0, 253, 'UTF-8'), '-') . '-2',
        $firstLong,
    ));
} catch (\Throwable $e) {
    check('[CP0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [CP14]
check('[CP14] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId]];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'CP14', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[CP14] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the run's user's lines in the action
// log and the singles and jobs it queued, in any state (ApiCall::close() removes both), and a price context of it,
// which none of its writes makes.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[CP14] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued, in any state, in the shop\'s queue', $runLeft(), []);
// The fact the shop keeps of the run's discount's reach (DiscountReach), in the shop's facts the count leaves out.
$metaLeft = static fn (): array => BackgroundTables::metaOf(db: $oracle, prefix: $p, names: [DiscountReach::META_PREFIX . $runDiscount]);
check('[CP14] nor in the shop\'s facts: no reach of the run\'s discount is kept', $metaLeft(), []);
check('[CP14] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $owedSince), []);
check('[CP14] the run\'s checkout field made no column in the customers\' table: the batch moves it between groups only', array_values(array_filter(
    array_map('strval', $oracle->setQuery('SHOW COLUMNS FROM ' . $oracle->quoteName($p . 'alfa_user_info'))->loadColumn() ?: []),
    static fn (string $column): bool => str_contains(strtolower($column), strtolower($run)),
)), []);
check('[CP14] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued, the reach of the run\'s discount', [
    BackgroundTables::planted(db: $db, left: static fn (): array => BackgroundTables::judge(before: $before, after: $census(), prefix: $p)['moved'],
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => (int) ($runItems[0] ?? 0)]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $metaLeft, rows: ['#__alfa_meta' => ['name' => DiscountReach::META_PREFIX . $runDiscount, 'value' => '{}']]),
], [[], [], [], []]);

echo "\ncatalog parity rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

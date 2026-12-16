<?php

/**
 * What a REST route answers when the work behind it fails, and that a refusal is still told from a failure.
 *
 * A refusal of a service is the answer to the request: it keeps its words and its 4xx. A failure is 500 in a plain
 * sentence, its reason in the log: the text of a failure is the database's or the server's, and an answer never holds
 * it. Routes that answered what they caught gave the caller the table's name, or called a failure a refusal (409, 422).
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A database failure is
 * raised at each route by taking away, for that request alone, a table of the run's the work needs (renamed, and named
 * back after it), or, where the work only writes, by a constraint on the run's table that keeps its row out: the
 * database's own words then name the table and the schema. A plugin's failure is raised in this process, where the
 * suite can stand a field's plugin of its own in the place of the choice plugin.
 *
 * THE RUN. All of it is rows of a run of the suite's own tables (harness IsolatedRun, word zfrest, through DisputeKit):
 * the shop's configuration with its rows, every table of people's or orders' data empty, every request on the run's
 * tables. The orders are the kit's disposable ones, placed for the run's own customer without touching stock. The run's
 * log lines are in the run's own log folder. The census reads every table of the shop on the shop's prefix, and no
 * statement of any process of the run may name a table of the shop's (IsolatedRun::refused()).
 *
 *   [SF1] ★ at each route, the database failing: 500, the route's own plain sentence, nothing of the database's in the
 *         answer (no table, no schema, no SQL), and the reason, the table's name in it, in the log
 *   [SF2] ★ what failed was not done, read back with the table there again: no document issued or voided, no credit
 *         moved, no payment, no rule saved, no file kept in the store of an upload or a replace, the file of a replace
 *         still there, the Options as they were
 *   [SF3] ★ the same requests with the table there are answered 200 or 201: the refusal and the failure were the
 *         table's, not the request's. Reset to default is left out: it would name the shop's own folders again
 *   [SF4] ★ a field's plugin that throws while it runs an action: 500 in plain words, the reason in the log and not in
 *         the answer; one that refuses with its own sentence: 422 with it
 *   [SF5] ★ a record kept for good, not in the trash: 409 with the rule that keeps it, never the trash first: a payment
 *         method and a shipping method an order names, the default currency, a system checkout field
 *   [SF6] no PHP warning or error in any request, the failures raised aside; the run went through
 *   [SF7] ★ a product saved whose stock the database does not take: the product is saved, and the warning says the log
 *         says why, with nothing of the database's
 *   [SF8] ★ a code another record has (a currency's, sent new and by a change; a coupon's; a document series' of one
 *         document type): 422 at /code with the sentence that names it, where the database's own was answered; no
 *         second record. A code that holds markup is escaped in the sentence a page prints
 *   [SF9] ★ a plugin asked before a save (onAlfaAdminValidate, onAlfaAdminBeforeSave, Joomla's onContentBeforeSave):
 *         one that throws is 500 in the shop's sentence, its reason in the log; a refusal it throws is the refusal, at
 *         its field; one that answers false with no words is said to have given no reason, on the screen and over REST,
 *         and one that says why keeps its words; nothing is saved each time
 *   [SF10] ★ a step of the setup whose fix a plugin gives: one that says no (a typed refusal, or in a plain sentence of
 *         its own) is 409 with its words; one that fails is 500 in plain words, its reason in the log
 *   [SF11] ★ combinations asked of other fields than the product's have: 409 with the generator's sentence, none made
 *   [SF12] ★ Clear Data of an extension whose audit record the database does not take: nothing is cleared, and the
 *         extension's outcome says that the log says why, with nothing of the database's
 *   [SF13] ★ the lock an update takes on its record, of a category, a product and an order: given back when
 *         the update is saved, refused and failed; a record its account already had open keeps its lock, the account
 *         and the time, each time; one another account has open is refused and keeps it. An update that cannot give the
 *         record back answers as it ended, with the reason in the log; and one that began while its account had the
 *         record open does not lock it again when the screen gave it back meanwhile
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/service-failures-rest-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';

use Alfa\Component\Alfa\Administrator\Event\Setup\CollectSetupChecksEvent;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\ItemFieldsPlugin;
use Alfa\Component\Alfa\Administrator\Service\ClearData\ClearDataExtensions;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Alfa\Component\Alfa\Api\Controller\CategoriesController;
use Alfa\Component\Alfa\Api\Controller\ProductfieldsController;
use Alfa\Component\Alfa\Api\Controller\SetupController;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\User\User;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

/** A field's plugin of the suite's: an action throws what the suite gave it, or is refused in the plugin's words. */
final class ServiceFailuresFieldPlugin extends ItemFieldsPlugin
{
    public static ?Throwable $throws = null;

    public const REFUSES = 'This field keeps its setting.';

    public function onExecuteFieldAction($event): void
    {
        if (self::$throws !== null) {
            throw self::$throws;
        }

        $event->setError(self::REFUSES);
    }
}

$k = new DisputeKit('service-failures-rest', run: 'zfrest');
$db = $k->db;
$p = $k->p;
$run = 'SF' . $k->run;
$app = Factory::getApplication();
\assert($app instanceof AdministratorApplication);
$api = ApiCall::open($db, (string) $app->get('secret'));
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
/** @var list<list<string>> $logs What each request left in PHP's log, the failures raised aside. */
$logs = [];
$ask = static function (string $method, string $route, ?array $body = null, array $headers = []) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true, headers: $headers);
    $logs[] = $answer['log'];

    return $answer;
};
$count = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
// A request answers in the language its own application loads, so a sentence is matched against every one installed.
$inEach = static function (callable $sentence): array {
    $sentences = [];

    foreach (glob(JPATH_ADMINISTRATOR . '/language/*/com_alfa.ini') ?: [] as $file) {
        $texts = LanguageHelper::parseIniFile($file);
        $sentences[] = $sentence(static fn (string $key): string => html_entity_decode((string) ($texts[$key] ?? $key), ENT_QUOTES));
    }

    return $sentences;
};
$inWords = static fn (string $key, string|int|null ...$with): array => $inEach(
    static fn (callable $text): string => $with === [] ? $text($key) : vsprintf($text($key), $with),
);
// The run's own log files, and what was written to them since.
$logFiles = static function () use ($app): array {
    $held = [];

    foreach (glob(rtrim((string) $app->get('log_path'), '/') . '/*.php') ?: [] as $file) {
        $held[$file] = (string) file_get_contents($file);
    }

    return $held;
};
$loggedSince = static function (array $before) use ($logFiles): string {
    $since = '';

    foreach ($logFiles() as $file => $text) {
        $since .= substr($text, \strlen($before[$file] ?? ''));
    }

    return $since;
};
// The work of one request while the database has a table's copy renamed, or a constraint on it keeps the request's row
// out, or, where the work changes the table itself, a view of it stands in its place. The copies hold the shop's rows,
// and the database takes no constraint that a row already there breaks, so each constraint names the run's own record.
$without = static function (string $table, string $keepsOut, callable $work) use ($db, $p): array {
    [$raise, $end] = match ($keepsOut) {
        '' => [["RENAME TABLE `{$p}{$table}` TO `{$p}{$table}_gone`"], ["RENAME TABLE `{$p}{$table}_gone` TO `{$p}{$table}`"]],
        'a view' => [
            ["RENAME TABLE `{$p}{$table}` TO `{$p}{$table}_gone`", "CREATE VIEW `{$p}{$table}` AS SELECT * FROM `{$p}{$table}_gone`"],
            ["DROP VIEW `{$p}{$table}`", "RENAME TABLE `{$p}{$table}_gone` TO `{$p}{$table}`"],
        ],
        default => [["ALTER TABLE `{$p}{$table}` ADD CONSTRAINT sf_keeps_out CHECK ({$keepsOut})"], ["ALTER TABLE `{$p}{$table}` DROP CONSTRAINT sf_keeps_out"]],
    };

    foreach ($raise as $sql) {
        $db->setQuery($sql)->execute();
    }

    try {
        return $work();
    } finally {
        foreach ($end as $sql) {
            $db->setQuery($sql)->execute();
        }
    }
};

try {
    // The catalogue: a product with a price, a field of its category, a discount on the category.
    $category = (int) ($ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0])['json']['data']['id'] ?? 0);
    $currency = $count("SELECT id FROM `{$p}alfa_currencies` WHERE number = " . (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 0));
    $product = (int) ($ask('POST', 'v1/alfa/items', $named($run . ' product') + ['sku' => $run, 'state' => 0, 'manage_stock' => 0, 'id_category_default' => $category,
        'categories' => [$category], 'prices' => [['id' => 0, 'value' => '10.00', 'currency_id' => $currency, 'quantity_start' => 1]]])['json']['data']['id'] ?? 0);
    $fieldIds = [];

    foreach (['first', 'second'] as $name) {
        $field = (object) ['type' => 'choice', 'informational' => 0, 'required' => 0, 'show_on_listing' => 0, 'params' => '{}', 'state' => 1, 'ordering' => 0];
        $db->insertObject('#__alfa_item_fields', $field, 'id');
        $fieldIds[] = (int) $field->id;

        foreach ($languages as $language) {
            $db->setQuery("INSERT INTO `{$p}alfa_item_fields_{$language}` (id_item_field, name) VALUES (" . (int) $field->id . ', ' . $db->quote($run . ' ' . $name) . ')')->execute();
        }

        $db->setQuery("INSERT INTO `{$p}alfa_item_field_categories` (item_field_id, category_id) VALUES (" . (int) $field->id . ", {$category})")->execute();
    }

    [$fieldId, $operandId] = $fieldIds;
    $rule = ['action' => 'show', 'match' => 'all', 'rules' => [['operand' => $operandId . '.value', 'operator' => '=', 'value' => ['1']]]];
    $discount = (object) ['value' => 5, 'is_amount' => 0, 'behavior' => 0, 'apply_before_tax' => 0, 'state' => 0, 'ordering' => 0, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0];
    $db->insertObject('#__alfa_discounts', $discount, 'id');
    $discountId = (int) $discount->id;
    $db->setQuery("INSERT INTO `{$p}alfa_discount_categories` (discount_id, category_id) VALUES ({$discountId}, {$category})")->execute();

    // The customer's credit, and a series receipts are issued from.
    $profile = (object) ['id_user' => $k->member, 'note' => $run];
    $db->insertObject('#__alfa_users', $profile, 'id');
    $profileId = (int) $profile->id;
    $credit = "v1/alfa/users/{$profileId}/credit/add";
    $ask('POST', $credit, ['amount' => '50.00', 'reason' => $run . ' credit']);
    $type = DocumentHelper::TYPE_RETAIL_RECEIPT;
    $db->setQuery("UPDATE `{$p}alfa_document_series` SET is_default = 0 WHERE doc_type = " . $db->quote($type))->execute();
    $row = (object) ['doc_type' => $type, 'code' => 'R' . $k->run, 'title' => $run . ' receipts', 'prefix' => 'R' . $k->run . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
        'current_year' => null, 'is_default' => 1, 'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0, 'seller_address' => '1 Test Street, 10000 Test City'];
    $db->insertObject('#__alfa_document_series', $row, 'id');
    $series = (int) $row->id;

    // Orders: one to issue on, three with a document issued (to void, to replace, and to correct: a line added after
    // it), and one that waits for its payment.
    $lineOf = static fn (int $order): int => $count("SELECT MIN(id) FROM `{$p}alfa_order_items` WHERE id_order = {$order}");
    $issueBody = static fn (int $order): array => ['doc_type' => $type, 'id_series' => $series, 'lines' => [(string) $lineOf($order) => 1]];
    $issue = static fn (int $order): int => (int) ($ask('POST', "v1/alfa/orders/{$order}/documents", $issueBody($order))['json']['meta']['document']['id'] ?? 0);
    [$plain, $payment] = $k->paidOrder();
    [$voided] = $k->paidOrder();
    [$replaced] = $k->paidOrder();
    [$corrected] = $k->paidOrder();
    $unpaid = $k->order($k->method());
    $toVoid = $issue($voided);
    $toReplace = $issue($replaced);
    $toCorrect = $issue($corrected);
    $line = ['id_item' => $product, 'quantity' => 1, 'custom_unit_price_tax_incl' => '10.00'];
    $added = $ask('POST', "v1/alfa/orders/{$corrected}/lines", $line);
    $replacement = $attributes($ask('GET', "v1/alfa/documents/{$toReplace}/replacement"));
    $correction = $attributes($ask('GET', "v1/alfa/orders/{$corrected}/correction"));

    // What the saves need: a product with stock of its own, one with a variant field's two values, a checkout field,
    // and an order with two products.
    $location = $count("SELECT MIN(id) FROM `{$p}alfa_inventory_locations` WHERE state = 1");
    $record = ['state' => 0, 'id_category_default' => $category, 'categories' => [$category]];
    $stocked = (int) ($ask('POST', 'v1/alfa/items', $named($run . ' stocked') + ['sku' => $run . 'S', 'manage_stock' => 1] + $record)['json']['data']['id'] ?? 0);
    $valueIds = [];

    foreach (['red', 'blue', 'green'] as $name) {
        $valueIds[] = (int) ($ask('POST', "v1/alfa/itemfields/{$fieldId}/values", $named($run . ' ' . $name) + ['code' => $name])['json']['data']['id'] ?? 0);
    }

    $checkoutField = (int) ($ask('POST', 'v1/alfa/formfields', ['field_name' => 'sf_one', 'type' => 'text',
        'translations' => array_fill_keys($languages, ['name' => $run . ' field', 'field_label' => $run . ' field'])])['json']['data']['id'] ?? 0);
    $edited = $k->order($k->method());
    $ask('POST', "v1/alfa/orders/{$edited}/lines", $line);
    $editedLines = array_map(intval(...), $db->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$edited} ORDER BY id")->loadColumn());
    $k->check('[SF0] the fixtures of the saves: a product with stock, three values, a checkout field, an order with two products', [
        $location > 0, $stocked > 0, \count(array_filter($valueIds)), $checkoutField > 0, \count($editedLines),
    ], [true, true, 3, true, 2]);

    // What the writes of an order's payments and parcels need: an order of 100.00 with 40.00 paid, a payment waiting
    // for each request, its amount its own, and two parcels. The order's payment and shipping method follow its latest
    // live payment and parcel, whose methods are others than the first ones'.
    [$paying, $paid, $byHand] = $k->paidOrder(amount: 40.0);
    [$otherMethod, $newMethod] = [$k->method(), $k->method()];
    [$carrier, $otherCarrier, $newCarrier] = array_map(static fn (string $name): int => OwnMethods::shipment(['type' => 'standard', 'name' => $run . ' ' . $name, 'params' => OwnMethods::charging('0.00')]), ['carrier', 'second', 'third']);
    [$toChange, $toSettle, $toMark] = [$k->pay($paying, 5.0, $byHand, 'pending'), $k->pay($paying, 6.0, $byHand, 'pending'), $k->pay($paying, 7.0, $byHand, 'pending')];
    $toDrop = $k->pay($paying, 4.0, $otherMethod, 'pending');
    $ask('POST', "v1/alfa/orders/{$paying}/lines", $line);
    $unsent = $count("SELECT MAX(id) FROM `{$p}alfa_order_items` WHERE id_order = {$paying}");
    $goods = [['id_order_item' => $lineOf($paying), 'quantity' => 1]];
    $moreGoods = [['id_order_item' => $unsent, 'quantity' => 1]];
    $ask('POST', "v1/alfa/orders/{$paying}/shipments", ['id_shipment_method' => $carrier, 'tracking_number' => $run . '-1', 'items' => $goods]);
    $ask('POST', "v1/alfa/orders/{$paying}/shipments", ['id_shipment_method' => $otherCarrier, 'tracking_number' => $run . '-2']);
    [$parcel, $spare] = array_pad(array_map(intval(...), $db->setQuery("SELECT id FROM `{$p}alfa_order_shipments` WHERE id_order = {$paying} ORDER BY id")->loadColumn()), 2, 0);
    $k->check('[SF0] the fixtures of the payments and the parcels: four payments that wait, two parcels, one with the order\'s product, and the methods the order follows', [
        \count(array_filter([$paid, $toChange, $toSettle, $toMark, $toDrop])), $unsent > $lineOf($paying), $parcel > 0, $spare > 0, $count("SELECT COUNT(*) FROM `{$p}alfa_order_shipment_items` WHERE id_order_shipment = {$parcel}"),
        array_map(intval(...), (array) $db->setQuery("SELECT id_payment_method, id_shipment_method FROM `{$p}alfa_orders` WHERE id = {$paying}")->loadRow()),
    ], [5, true, true, true, 1, [$otherMethod, $otherCarrier]]);

    // What the screens' buttons need: a task held for staff, a record locked, a file to download, a webhook, a status
    // with an e-mail of its own.
    $task = (object) ['type' => 'single', 'handler' => 'order.status_event', 'owner' => 'com_alfa', 'batch' => md5($run), 'state' => 'held', 'origin' => 'admin',
        'subject_type' => 'order', 'subject_id' => $plain, 'payload' => '{}', 'history' => '[]', 'last_error' => $run, 'run_after' => gmdate('Y-m-d H:i:s'), 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')];
    $db->insertObject('#__alfa_tasks', $task, 'id');
    $held = (int) $task->id;
    $db->setQuery("UPDATE `{$p}alfa_categories` SET checked_out = {$api->userId}, checked_out_time = UTC_TIMESTAMP(), ordering = 990001 WHERE id = {$category}")->execute();
    $download = (int) ($ask('POST', "v1/alfa/items/{$product}/downloads", ['title' => $run . ' first', 'file' => ['name' => 'first.txt', 'content' => base64_encode($run . ' first')]])['json']['data']['id'] ?? 0);
    $hook = (object) ['kind' => 'webhook', 'name' => $run . ' hook', 'url' => 'https://example.com/' . strtolower($run), 'secret' => 'sf', 'topics' => 'stock', 'state' => 0,
        'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0];
    $db->insertObject('#__alfa_outbound_consumers', $hook, 'id');
    $hookId = (int) $hook->id;
    $status = $count("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$plain}");
    $moved = OwnStatuses::make($db, $run . ' moved');
    $k->check('[SF0] the fixtures of the buttons: a task held, a file to download, a webhook, the order\'s status', [$held > 0, $download > 0, $hookId > 0, $status > 0], [true, true, true, true]);

    // What a shop in use holds beside the run's records: a category under another, a field's settings on another
    // product, and that product's file, named as the one a request below sends.
    $under = (int) ($ask('POST', 'v1/alfa/categories', $named($run . ' shelf') + ['parent_id' => (int) ($ask('POST', 'v1/alfa/categories', $named($run . ' aisle') + ['parent_id' => 0, 'state' => 0])['json']['data']['id'] ?? 0), 'state' => 0])['json']['data']['id'] ?? 0);
    $db->setQuery("INSERT INTO `{$p}alfa_item_field_overrides` (item_id, field_id, params) VALUES ({$k->item}, {$operandId}, '{}')")->execute();
    $db->setQuery("INSERT INTO `{$p}alfa_item_downloads` (item_id, title, storage_key, original_filename) VALUES ({$k->item}, " . $db->quote($run) . ", '" . hash('sha256', $run) . "', 'second.txt')")->execute();
    $k->check('[SF0] the rows of a shop in use: a category under another, a field\'s settings and a file of another product', [
        $count("SELECT COUNT(*) FROM `{$p}alfa_categories` WHERE id = {$under} AND parent_id > 0"), $count("SELECT COUNT(*) FROM `{$p}alfa_item_field_overrides` WHERE item_id = {$k->item}"), $count("SELECT COUNT(*) FROM `{$p}alfa_item_downloads` WHERE item_id = {$k->item}"),
    ], [1, 1, 1]);
    $k->check('[SF0] the fixtures: a category, a product, two fields, a discount, the customer\'s credit, three documents, a replacement and a correction offered', [
        $category > 0, $product > 0, \count(array_filter($fieldIds)), $discountId > 0, $count("SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions`"),
        \count(array_filter([$toVoid, $toReplace, $toCorrect])), $added['status'], $replacement['available'] ?? null, $correction['available'] ?? null,
    ], [true, true, 2, true, 1, 3, 200, true, true]);

    // What the requests below must leave as it stands when they fail.
    $options = "SELECT params FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'";
    $objects = static fn (): array => array_map(strval(...), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) IsolatedRun::downloadStore(), FilesystemIterator::SKIP_DOTS)), false));
    $fileNames = static function (array $paths): array {
        $names = array_map(basename(...), array_values($paths));
        sort($names);

        return $names;
    };
    $stored = static fn (): array => [
        'documents' => $db->setQuery("SELECT id, status, number, id_order FROM `{$p}alfa_documents` ORDER BY id")->loadAssocList(),
        'numbers' => $count("SELECT next_number FROM `{$p}alfa_document_series` WHERE id = {$series}"),
        'credit' => $db->setQuery("SELECT id, amount FROM `{$p}alfa_customer_credit_transactions` ORDER BY id")->loadAssocList(),
        'payments' => $db->setQuery("SELECT id, id_order, payment_type, transaction_status, amount, note FROM `{$p}alfa_order_payments` ORDER BY id")->loadAssocList(),
        'parcels' => $db->setQuery("SELECT id, id_order, status, tracking_number FROM `{$p}alfa_order_shipments` ORDER BY id")->loadAssocList(),
        'parcelled' => $db->setQuery("SELECT id_order_shipment, id_order_item, quantity FROM `{$p}alfa_order_shipment_items` ORDER BY id")->loadAssocList(),
        'rules' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_field_overrides`"),
        'downloads' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_downloads`"),
        // The objects of the run's store, each named by its 64 letters and digits, not the files that close it.
        'files' => $fileNames(preg_grep('~/[0-9a-f]{64}$~', $objects()) ?: []),
        'options' => md5((string) $db->setQuery($options)->loadResult()),
        'records' => array_map(static fn (string $table): int => $count("SELECT COUNT(*) FROM `{$p}{$table}`"), [
            'alfa_categories', 'alfa_items', 'alfa_items_prices', 'alfa_item_combinations', 'alfa_inventory_movements', 'alfa_orders', 'alfa_order_items',
        ]),
        'saved' => $db->setQuery("SELECT c.name AS currency, f.field_name AS field, o.note AS note, SUM(l.quantity) AS quantity FROM `{$p}alfa_currencies` AS c, `{$p}alfa_form_fields` AS f, `{$p}alfa_orders` AS o, `{$p}alfa_order_items` AS l"
            . " WHERE c.id = {$currency} AND f.id = {$checkoutField} AND o.id = {$edited} AND l.id_order = o.id GROUP BY c.name, f.field_name, o.note")->loadAssoc(),
        'columns' => array_keys($db->getTableColumns('#__alfa_user_info')),
    ];
    $asItWas = $stored();

    // [SF1] Each route, the table its work needs, the sentence it answers, and the status it answers with the table
    // there (null where the suite does not run it).
    $notFinished = 'COM_ALFA_API_NOT_FINISHED';
    $documents = 'COM_ALFA_DOCUMENTS_FAILED_DATABASE';
    $upload = ['title' => $run . ' manual', 'file' => ['name' => 'manual.txt', 'content' => base64_encode($run)]];
    $money = "v1/alfa/orders/{$paying}/payments";
    $parcels = "v1/alfa/orders/{$paying}/shipments";
    $onPaying = "id_order <> {$paying} OR ";
    $newParcel = ['id_shipment_method' => $newCarrier, 'tracking_number' => $run . '-3'];
    $notSaved = 'COM_ALFA_ERROR_ORDER_SAVE_FAILED';
    $newFile = ['file' => ['name' => 'second.txt', 'content' => base64_encode($run . ' second')]];
    $routes = [
        'a price row previewed' => ['POST', "v1/alfa/items/{$product}/prices/preview", ['currency_id' => $currency, 'quantity_start' => 1], 'alfa_taxes', '', 'COM_ALFA_PRICES_PREVIEW_FAILED', 200],
        'the prices of a product not saved yet' => ['POST', 'v1/alfa/items/prices/preview', ['currency_id' => $currency, 'id_category_default' => $category, 'categories' => [$category]], 'alfa_taxes', '', 'COM_ALFA_PRICES_PREVIEW_FAILED', 200],
        'a field\'s visibility rule' => ['PUT', "v1/alfa/items/{$product}/fields/{$fieldId}/visibility", ['rule' => $rule], 'alfa_item_field_overrides', "item_id <> {$product}", 'COM_ALFA_FORMFIELD_VISIBILITY_FAILED', 200],
        'an order\'s product previewed' => ['POST', "v1/alfa/orders/{$unpaid}/lines/preview", $line, 'alfa_taxes', '', 'COM_ALFA_ORDER_ITEM_PREVIEW_FAILED', 200],
        'a payment\'s action' => ['POST', "v1/alfa/orders/{$plain}/payments/{$payment}/actions/view_details", ['once' => $run . '-action'], 'alfa_order_shipments', '', $notFinished, null],
        'an order served first' => ['POST', 'v1/alfa/inventoryaudit/serve-first', ['order_id' => $unpaid, 'reason' => $run], 'alfa_inventory_reservations', '', $notFinished, null],
        'Reset to default' => ['POST', 'v1/alfa/reset-defaults', ['confirm' => true], 'alfa_usergroups', '', $notFinished, null],
        'a tool' => ['POST', 'v1/alfa/tools/run', ['action' => 'pricing.check'], 'alfa_items_price_index', '', $notFinished, 200],
        'a download\'s file' => ['POST', "v1/alfa/items/{$product}/downloads", $upload, 'alfa_item_downloads', "title <> '{$run} manual'", 'COM_ALFA_DOWNLOADS_NOT_STORED', 201],
        'a download\'s file replaced' => ['POST', "v1/alfa/items/{$product}/downloads/{$download}/file", $newFile, 'alfa_item_downloads', "item_id <> {$product} OR original_filename <> 'second.txt'", 'COM_ALFA_DOWNLOADS_NOT_STORED', 200],
        'a credit entry' => ['POST', $credit, ['amount' => '5.00', 'reason' => $run . ' more'], 'alfa_customer_credit_transactions', '', 'COM_ALFA_USER_CREDIT_NOT_RECORDED', 200],
        'a discount\'s reach' => ['POST', "v1/alfa/discounts/{$discountId}/reach", null, 'alfa_items_categories', '', 'COM_ALFA_DISCOUNT_REACH_FAILED', 200],
        'a document issued' => ['POST', "v1/alfa/orders/{$plain}/documents", $issueBody($plain), 'alfa_document_items', '', $documents, 200],
        'an order\'s correction' => ['POST', "v1/alfa/orders/{$corrected}/correction", ['fingerprint' => (string) ($correction['fingerprint'] ?? '')], 'alfa_document_series', '', $documents, 200],
        'a document voided' => ['POST', "v1/alfa/documents/{$toVoid}/void", ['reason' => $run], 'alfa_order_activity_log', '', $documents, 200],
        'a document replaced' => ['POST', "v1/alfa/documents/{$toReplace}/replace", ['reason' => $run, 'fingerprint' => (string) ($replacement['fingerprint'] ?? '')], 'alfa_document_series', '', $documents, 200],
        'a category saved' => ['POST', 'v1/alfa/categories', $named($run . ' under') + ['parent_id' => $category, 'state' => 0], 'alfa_categories', "parent_id <> {$category}", $notFinished, 201],
        'a currency saved' => ['PATCH', "v1/alfa/currencies/{$currency}", ['name' => $run], 'alfa_currencies', "name <> '{$run}'", $notFinished, 200],
        'a product saved' => ['POST', 'v1/alfa/items', $named($run . ' more') + ['sku' => $run . 'M', 'manage_stock' => 0] + $record, 'alfa_items', "sku <> '{$run}M'", 'COM_ALFA_ITEM_SAVE_ROLLED_BACK', 201],
        'a product copied' => ['POST', "v1/alfa/items/{$product}/copy", null, 'alfa_items_prices', "item_id <= {$product}", 'COM_ALFA_ITEM_SAVE_ROLLED_BACK', 201],
        'a combination saved' => ['POST', "v1/alfa/items/{$product}/combinations", ['values' => [(string) $fieldId => $valueIds[0]]], 'alfa_item_combinations', "item_id <> {$product}", 'COM_ALFA_COMBI_DATABASE_REFUSED', 201],
        'combinations generated' => ['POST', "v1/alfa/items/{$product}/combinations/generate", ['values' => [(string) $fieldId => [$valueIds[1], $valueIds[2]]]], 'alfa_item_combinations', "item_id <> {$product}", 'COM_ALFA_COMBI_DATABASE_REFUSED', 200],
        'a stock adjustment' => ['POST', 'v1/alfa/inventory/adjustments', ['reason' => $run, 'lines' => [['item_id' => $stocked, 'location_id' => $location, 'set' => '3']]], 'alfa_inventory_movements', "item_id <> {$stocked}",
            static fn (callable $text): string => 'lines[0]: ' . $text('COM_ALFA_INVENTORY_FAILED_DATABASE') . ' ' . $text('COM_ALFA_INVENTORY_NOTHING_CHANGED'), 200, ['Idempotency-Key' => $run . '-adjust']],
        'a checkout field\'s column renamed' => ['PATCH', "v1/alfa/formfields/{$checkoutField}", ['field_name' => 'sf_two'], 'alfa_user_info', 'a view',
            static fn (callable $text): string => sprintf($text('COM_ALFA_FORMFIELD_SAVE_COLUMN_FAILED'), 'sf_two', $text('COM_ALFA_LOG_SAYS_WHY')), 200],
        'a product added to an order' => ['POST', "v1/alfa/orders/{$edited}/lines", ['id_item' => $k->item, 'quantity' => 7] + $line, 'alfa_order_items', "id_order <> {$edited} OR quantity < 7", 'COM_ALFA_ERROR_ORDER_SAVE_FAILED', 200],
        'an order\'s product changed' => ['PATCH', "v1/alfa/orders/{$edited}/lines/" . ($editedLines[0] ?? 0), ['quantity' => 8], 'alfa_order_items', "id_order <> {$edited} OR quantity < 8", 'COM_ALFA_ERROR_ORDER_SAVE_FAILED', 200],
        'an order\'s product removed' => ['DELETE', "v1/alfa/orders/{$edited}/lines/" . ($editedLines[1] ?? 0), null, 'alfa_order_activity_log', '', 'COM_ALFA_ERROR_ORDER_SAVE_FAILED', 200],
        'an order changed' => ['PATCH', "v1/alfa/orders/{$edited}", ['note' => $run], 'alfa_orders', "note <> '{$run}'", 'COM_ALFA_ERROR_ORDER_SAVE_FAILED', 200],
        // Of each write, the row itself kept out, and where the write owes more than its row, what it owes: the ledgers
        // answer the first and throw the other.
        'a payment added' => ['POST', $money, ['id_payment_method' => $newMethod, 'amount' => '3.00'], 'alfa_order_payments', $onPaying . 'amount <> 3', $notSaved, 200],
        'a payment added, the order\'s method' => ['POST', $money, ['id_payment_method' => $newMethod, 'amount' => '3.00'], 'alfa_orders', "id_payment_method <> {$newMethod}", $notSaved, null],
        'a payment changed' => ['PATCH', "{$money}/{$toChange}", ['note' => $run], 'alfa_order_payments', "note <> '{$run}'", $notSaved, 200],
        'a payment changed, the order\'s method' => ['PATCH', "{$money}/{$toDrop}", ['id_payment_method' => $newMethod], 'alfa_orders', "id_payment_method <> {$newMethod}", $notSaved, null],
        'a payment removed, the order\'s method' => ['DELETE', "{$money}/{$toDrop}", null, 'alfa_orders', "id_payment_method <> {$byHand}", $notSaved, 200],
        'a payment settled' => ['POST', "{$money}/{$toSettle}/settle", ['to_status' => 'completed'], 'alfa_order_payments', $onPaying . "amount <> 6 OR transaction_status <> 'completed'", $notSaved, 200],
        'a payment settled, the order\'s method' => ['POST', "{$money}/{$toDrop}/settle", ['to_status' => 'failed'], 'alfa_orders', "id_payment_method <> {$byHand}", $notSaved, null],
        'a payment refunded' => ['POST', "{$money}/{$paid}/refund", ['amount' => '9.00'], 'alfa_order_payments', $onPaying . "payment_type <> 'refund'", $notSaved, 200],
        'a payment refunded, its task' => ['POST', "{$money}/{$paid}/refund", ['amount' => '9.00'], 'alfa_tasks', "handler <> 'payment.refund_flip'", $notSaved, null],
        'a payment marked paid by its action' => ['POST', "{$money}/{$toMark}/actions/mark_paid", ['once' => $run . '-mark'], 'alfa_order_payments', $onPaying . "amount <> 7 OR transaction_status <> 'completed'", $notFinished, null],
        'a parcel added' => ['POST', $parcels, $newParcel, 'alfa_order_shipments', "tracking_number <> '{$run}-3'", $notSaved, 200],
        'a parcel added, its products' => ['POST', $parcels, ['items' => $moreGoods] + $newParcel, 'alfa_order_shipment_items', "id_order_item <> {$unsent}", $notSaved, null],
        'a parcel added, the order\'s method' => ['POST', $parcels, $newParcel, 'alfa_orders', "id_shipment_method <> {$newCarrier}", $notSaved, null],
        'a parcel changed' => ['PATCH', "{$parcels}/{$parcel}", ['tracking_number' => $run . '-4'], 'alfa_order_shipments', "tracking_number <> '{$run}-4'", $notSaved, 200],
        'a parcel changed, its products' => ['PATCH', "{$parcels}/{$parcel}", ['tracking_number' => $run . '-5', 'items' => [...$goods, ...$moreGoods]], 'alfa_order_shipment_items', "id_order_item <> {$unsent}", $notSaved, null],
        'a parcel changed, the order\'s method' => ['PATCH', "{$parcels}/{$spare}", ['id_shipment_method' => $newCarrier], 'alfa_orders', "id_shipment_method <> {$newCarrier}", $notSaved, null],
        'a parcel removed, the order\'s method' => ['DELETE', "{$parcels}/{$spare}", null, 'alfa_orders', "id_shipment_method <> {$carrier}", $notSaved, 200],
        'a parcel shipped by its action' => ['POST', "{$parcels}/{$parcel}/actions/mark_shipped", ['once' => $run . '-ship'], 'alfa_order_shipments', $onPaying . "status <> 'shipped'", $notFinished, null],
        'an order moved to another status' => ['POST', "v1/alfa/orders/{$paying}/status", ['id_order_status' => $moved, 'silent' => true], 'alfa_orders', "id_order_status <> {$moved}", $notSaved, null],
        'a coupon added to an order' => ['POST', "v1/alfa/orders/{$paying}/coupons", ['code' => $run], 'alfa_cart_rules', '', $notSaved, null],
        'a step of the setup fixed' => ['POST', 'v1/alfa/setup/provision', ['check' => 'storefront.menu'], 'menu_types', "menutype <> 'alfa-storefront'", $notFinished, null],
        'a check of the Dashboard started' => ['POST', 'v1/alfa/dashboard/tiles/core.com_alfa:stock/recheck', null, 'alfa_tasks', "handler <> 'stock.audit'", 'COM_ALFA_DASHBOARD_RECHECK_FAILED', 202],
        'a task resolved' => ['POST', "v1/alfa/tasks/{$held}/resolve", ['reason' => $run], 'alfa_tasks', "batch <> '" . md5($run) . "' OR state = 'held'", 'COM_ALFA_TASKS_ACTION_ERROR', 200],
        'a record\'s lock released' => ['POST', 'v1/alfa/categories/checkin', ['cid' => [$category]], 'alfa_categories', 'ordering <> 990001 OR checked_out IS NOT NULL', $notFinished, 200],
        'a webhook\'s new secret' => ['POST', "v1/alfa/webhooks/{$hookId}/secret", ['rotation' => 'now'], 'alfa_outbound_consumers', "secret = 'sf'", $notFinished, 200],
        'a status e-mail sent again' => ['POST', "v1/alfa/orders/{$plain}/status-email", null, 'alfa_tasks', "handler <> 'order.status_email'", $notFinished, 201],
        'a test e-mail' => ['POST', "v1/alfa/orderstatuses/{$status}/test-email", ['order_id' => $plain, 'destination' => 'test@easylogic.gr'], 'alfa_order_items', '',
            static fn (callable $text): string => $text('COM_ALFA_ORDEREMAIL_TEST_RESULT_FAILED') . ': ' . $text('COM_ALFA_LOG_SAYS_WHY') . '.', null],
        'an order paid from credit, its payment' => ['POST', "v1/alfa/orders/{$paying}/credit-payments", ['amount' => '5.00'], 'alfa_order_payments', "payment_method_type <> 'credit'", 'COM_ALFA_ORDER_CREDIT_NOT_SPENT', null],
        'an order paid from credit' => ['POST', "v1/alfa/orders/{$unpaid}/credit-payments", ['amount' => '5.00'], 'alfa_customer_credit_transactions', '', 'COM_ALFA_ORDER_CREDIT_NOT_SPENT', 200],
    ];
    $schema = (string) $app->get('db');

    foreach ($routes as $what => [$method, $route, $body, $table, $keepsOut, $key]) {
        $before = $logFiles();
        $headers = $routes[$what][7] ?? [];
        $answer = $without($table, $keepsOut, static fn (): array => $api->request($method, $route, $body, raw: true, headers: $headers));
        $since = $loggedSince($before);
        $says = ApiCall::errorTitle($answer);
        $k->check("[SF1] ★ {$what}, the database failing: 500, the plain sentence, nothing of the database's in the answer, the reason in the log", [
            (int) $answer['status'], \in_array($says, \is_string($key) ? $inWords($key) : $inEach($key), true) ? '' : $says,
            preg_match('/' . preg_quote($p, '/') . '|' . preg_quote($schema, '/') . '|sf_keeps_out|SQLSTATE|mysqli|SELECT |INSERT /i', $answer['body']),
            str_contains($since, $keepsOut === '' || $keepsOut === 'a view' ? $p . $table : 'sf_keeps_out'),
        ], [500, '', 0, true]);
    }

    // [SF2]
    $left = $stored();
    $k->check('[SF2] ★ what failed was not done: the documents and their numbers, the credit, the payments, the rules, the downloads and their files, and the Options are as they were',
        array_keys(array_filter($left, static fn (mixed $value, string $what): bool => $value !== $asItWas[$what], ARRAY_FILTER_USE_BOTH)), []);

    // [SF3]
    $answers = [];

    foreach ($routes as $what => [$method, $route, $body, , , , $status]) {
        if ($status !== null) {
            $answer = $ask($method, $route, $body, $routes[$what][7] ?? []);
            $answers[$what] = $answer['status'] === $status || ($what === 'a discount\'s reach' && $answer['status'] === 202) ? 'answered' : $answer['status'] . ' ' . ApiCall::errorTitle($answer);
        }
    }

    $k->check('[SF3] ★ with the table there the download\'s file is in the store and the one replaced has its new file, the old one gone, so [SF2] saw what a kept or a lost file would change', [
        \count($asItWas['files']), \count($stored()['files']), array_intersect($asItWas['files'], $stored()['files']),
    ], [1, 2, []]);
    $k->check('[SF3] ★ the same requests with the table there are answered', array_filter($answers, static fn (string $answer): bool => $answer !== 'answered'), []);

    // [SF11] The product's combinations are the first field's by now.
    $otherValue = (int) ($ask('POST', "v1/alfa/itemfields/{$operandId}/values", $named($run . ' large') + ['code' => 'large'])['json']['data']['id'] ?? 0);
    $combinations = "SELECT COUNT(*) FROM `{$p}alfa_item_combinations` WHERE item_id = {$product}";
    $had = $count($combinations);
    $other = $ask('POST', "v1/alfa/items/{$product}/combinations/generate", ['values' => [(string) $operandId => [$otherValue]]]);
    $says = ApiCall::errorTitle($other);
    $k->check('[SF11] ★ combinations asked of other fields than the product\'s have: 409 with the generator\'s sentence, none made', [
        $otherValue > 0, $had > 0, $other['status'], array_filter($inWords('COM_ALFA_COMBI_GENERATE_DEPTH_LOCK'), static fn (string $sentence): bool => $says === rtrim($sentence) . ' Nothing was saved.') !== [] ? '' : $says, $count($combinations) === $had,
    ], [true, true, 409, '', true]);

    // [SF7] The product's own row is stored; the stock, written after it, is kept out.
    $before = $logFiles();
    $half = $without('alfa_inventory_movements', "item_id <> {$stocked} OR qty_change = 3", static fn (): array => $api->request('PATCH', "v1/alfa/items/{$stocked}", ['mpn' => $run, 'inventory_stock' => [(string) $location => '9']], raw: true));
    $since = $loggedSince($before);
    $warned = array_column((array) ($half['json']['meta']['warnings'] ?? []), 'title');
    $k->check('[SF7] ★ a product saved whose stock the database does not take: saved, the warning says that the log says why, and the log does', [
        (int) $half['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id = {$stocked} AND mpn = " . $db->quote($run)),
        array_values(array_diff($warned, $inEach(static fn (callable $text): string => sprintf($text('COM_ALFA_ITEM_SAVED_STOCK_REFUSED'), $text('COM_ALFA_LOG_SAYS_WHY'))))), \count($warned),
        str_contains($since, 'sf_keeps_out'),
    ], [200, 1, [], 1, true]);

    // [SF12] The record is written before anything is cleared, so the extension's data is never touched. Asked only of
    // one the screen lists as able to clear its data.
    $clears = array_values(array_filter((array) ($ask('GET', 'v1/alfa/extensions')['json']['data'] ?? []), static fn (array $row): bool => ($row['attributes']['support']['status'] ?? '') === 'supported'))[0] ?? null;

    if ($clears === null) {
        echo "  note [SF12] the shop lists no extension that can clear its data\n";
    } else {
        $before = $logFiles();
        $answer = $without('action_logs', '', static fn (): array => $api->request('POST', 'v1/alfa/extensions/clear', ['ids' => [(int) $clears['id']], 'phrase' => ClearDataExtensions::PHRASE], raw: true));
        $since = $loggedSince($before);
        $outcome = (array) ($answer['json']['data'][0]['attributes'] ?? []);
        $k->check('[SF12] ★ Clear Data whose audit record the database does not take: not started, the outcome says that the log says why, and the log does', [
            $answer['status'], $outcome['status'] ?? null,
            \in_array($outcome['message'] ?? '', $inEach(static fn (callable $text): string => sprintf($text('COM_ALFA_EXTENSIONS_AUDIT_FAILED'), (string) ($outcome['name'] ?? ''), $text('COM_ALFA_LOG_SAYS_WHY'))), true) ? '' : $outcome['message'] ?? null,
            str_contains($since, $p . 'action_logs'),
        ], [200, 'refused', '', true]);
    }

    // [SF8] Each code as another record of the run's has it.
    $code = (string) $db->setQuery("SELECT code FROM `{$p}alfa_currencies` WHERE id = {$currency}")->loadResult();
    $other = $count("SELECT MIN(id) FROM `{$p}alfa_currencies` WHERE id <> {$currency}");
    $currencyBody = ['name' => $run, 'number' => 987, 'code' => $code, 'symbol' => 'E', 'format_pattern' => '{number}', 'decimal_place' => 2, 'decimal_symbol' => ',', 'thousand_separator' => '.', 'state' => 0];
    $coupon = $named($run . ' coupon') + ['code' => $run . 'C', 'discount_class' => 'order', 'action_value' => 5, 'state' => 0];
    $seriesBody = ['doc_type' => $type, 'code' => 'R' . $k->run, 'seller_name' => $run, 'title' => $run];
    $first = $ask('POST', 'v1/alfa/cartrules', $coupon);
    $counted = static fn (): array => [$count("SELECT COUNT(*) FROM `{$p}alfa_currencies`"), $count("SELECT COUNT(*) FROM `{$p}alfa_cart_rules`"), $count("SELECT COUNT(*) FROM `{$p}alfa_document_series`")];
    $had = $counted();
    $taken = [];

    foreach ([
        'a new currency' => ['POST', 'v1/alfa/currencies', $currencyBody, 'COM_ALFA_ERROR_CURRENCY_CODE_TAKEN', $code],
        'a currency changed' => ['PATCH', "v1/alfa/currencies/{$other}", ['code' => strtolower($code)], 'COM_ALFA_ERROR_CURRENCY_CODE_TAKEN', $code],
        'a coupon' => ['POST', 'v1/alfa/cartrules', ['code' => strtolower($run . 'C')] + $coupon, 'COM_ALFA_ERROR_CARTRULE_CODE_TAKEN', $run . 'C'],
        'a document series' => ['POST', 'v1/alfa/documentseries', $seriesBody, 'COM_ALFA_ERROR_SERIES_CODE_TAKEN', 'R' . $k->run],
    ] as $what => [$method, $route, $body, $key, $value]) {
        $answer = $ask($method, $route, $body);
        $says = ApiCall::errorTitle($answer);
        $taken[$what] = [$answer['status'], $answer['json']['errors'][0]['source']['pointer'] ?? null, array_filter($inWords($key, $value), static fn (string $sentence): bool => str_ends_with($says, $sentence)) !== [] ? 'its sentence' : $says];
    }

    $k->check('[SF8] ★ a code another record has: 422 at /code in a sentence that names it, and no second record', [$first['status'], $taken, $counted()], [
        201, array_fill_keys(array_keys($taken), [422, '/code', 'its sentence']), $had,
    ]);

    // The page prints the same refusal: the code is the value staff typed.
    $marked = strtoupper('<b>' . $run . '</b>');
    $ruleSaved = static function () use ($app, $marked, $run): array {
        $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Cartrule', 'Administrator', ['ignore_request' => true]);
        $saved = $model->save(['id' => 0, 'name' => $run . ' marked', 'code' => $marked, 'discount_class' => 'order', 'action_value' => 5, 'state' => 0]);
        $stated = $model->getError(null, false);

        return [$saved, (string) $model->getError(), $stated instanceof RefusedException ? $stated->refusal->sentence : $stated];
    };
    $takenSentence = Text::sprintf('COM_ALFA_ERROR_CARTRULE_CODE_TAKEN', $marked);
    $k->check('[SF8] ★ a taken code that holds markup: the page prints it escaped, the API reads it as it was typed', [$ruleSaved()[0], $ruleSaved()], [
        true, [false, htmlspecialchars($takenSentence, ENT_QUOTES, 'UTF-8'), $takenSentence],
    ]);

    // [SF9] The plugin is heard in this process, so the API's controller runs here, on the run's category.
    $app->loadIdentity(new User($api->userId));
    $saves = static function (string $event, callable $listener) use ($app, $category): string {
        $was = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'PATCH';
        $GLOBALS['HTTP_RAW_POST_DATA'] = json_encode(['ordering' => 990003]);
        $controller = new CategoriesController(['option' => 'com_alfa'], $app->bootComponent('com_alfa')->getMVCFactory(), $app, new Input(['id' => $category]));
        // The model reads the record's id from the request, the application's here.
        $app->getInput()->set('id', $category);
        $app->getDispatcher()->addListener($event, $listener);

        try {
            $controller->edit();

            return 'saved';
        } catch (Throwable $e) {
            return ($e instanceof Save ? '' : $e::class . ' ') . $e->getCode() . ' ' . $e->getMessage();
        } finally {
            $app->getDispatcher()->removeListener($event, $listener);
            $app->getInput()->set('id', null);
            unset($GLOBALS['HTTP_RAW_POST_DATA']);

            if ($was === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $was;
            }
        }
    };
    $row = static fn (): array => (array) $db->setQuery("SELECT * FROM `{$p}alfa_categories` WHERE id = {$category}")->loadAssoc();
    $stood = $row();

    foreach (['onAlfaAdminValidate', 'onAlfaAdminBeforeSave', 'onContentBeforeSave'] as $event) {
        $before = $logFiles();
        $fails = $saves($event, static function () use ($schema, $p): void {
            throw new RuntimeException("Table '{$schema}.{$p}sf_gone' doesn't exist");
        });
        $since = $loggedSince($before);
        $refuses = $saves($event, static function () use ($run): void {
            throw RefusedException::invalid(code: 'invalid', sentence: $run . ' keeps its name.', pointer: '/name');
        });
        $k->check("[SF9] ★ {$event}: a plugin that throws is 500 in plain words with the reason in the log; a refusal it throws is the refusal; nothing saved", [
            $fails, str_contains($since, $p . 'sf_gone'), $refuses, $row() === $stood,
        ], ['500 ' . Text::_('COM_ALFA_SAVE_LISTENER_FAILED'), true, RefusedException::class . ' 422 ' . $run . ' keeps its name.', true]);
    }

    // [SF9] The screen prints the model's error in the same sentence of Joomla's that the API answers (400: core throws
    // it with no code).
    $app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
    $stopsWith = static function (callable $listener) use ($saves, $app, $category): array {
        $app->getMessageQueue(true);
        $rest = $saves('onContentBeforeSave', $listener);
        $app->getMessageQueue(true);
        $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Category', 'Administrator', ['ignore_request' => true]);
        $app->getDispatcher()->addListener('onContentBeforeSave', $listener);

        try {
            $saved = $model->save(['id' => $category, 'ordering' => 990003]);
        } finally {
            $app->getDispatcher()->removeListener('onContentBeforeSave', $listener);
        }

        return [$rest, $saved, (string) $model->getError(), array_column($app->getMessageQueue(true), 'message')];
    };
    $core = static fn (string $said): string => '0 ' . Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', $said);
    $noReason = Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON');
    $k->check('[SF9] ★ a plugin that answers onContentBeforeSave with false and no words is said to have given no reason, on the screen and over REST; one that says why on the record, or in a message, keeps its words; nothing saved', [
        $stopsWith(static fn (BeforeSaveEvent $event) => $event->addResult(false)),
        $stopsWith(static function (BeforeSaveEvent $event) use ($run): void {
            $event->getItem()->setError($run . ' says no.');
            $event->addResult(false);
        }),
        $stopsWith(static function (BeforeSaveEvent $event) use ($run, $app): void {
            $app->enqueueMessage($run . ' says no.', 'error');
            $event->addResult(false);
        }),
        $stopsWith(static function (BeforeSaveEvent $event) use ($run, $app): void {
            $app->enqueueMessage($run . ' warns.', 'warning');
            $event->addResult(false);
        }),
        $row() === $stood,
    ], [
        [$core($noReason), false, $noReason, []], [$core($run . ' says no.'), false, $run . ' says no.', []], [$core($run . ' says no.'), false, '', [$run . ' says no.']],
        [$core($run . ' warns.'), false, '', [$run . ' warns.']], true,
    ]);

    // An order's save tells the two apart again, inside its transaction.
    $savesOrder = static function (callable $listener) use ($app, $edited): array {
        $orders = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
        $app->getMessageQueue(true);
        $app->getDispatcher()->addListener('onContentBeforeSave', $listener);

        try {
            $saved = $orders->save($orders->prefillData($edited, ['note' => 'SF9']));
        } finally {
            $app->getDispatcher()->removeListener('onContentBeforeSave', $listener);
        }

        return [$saved, $orders->getError(null, false), array_column($app->getMessageQueue(true), 'message')];
    };
    $k->check('[SF9] ★ an order a plugin refuses to save, with no words or with a message: the refusal, not a failure; the order as it was', [
        $savesOrder(static fn (BeforeSaveEvent $event) => $event->addResult(false)),
        $savesOrder(static function (BeforeSaveEvent $event) use ($run, $app): void {
            $app->enqueueMessage($run . ' says no.', 'error');
            $event->addResult(false);
        }),
        $count("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$edited} AND note = 'SF9'"),
    ], [[false, $noReason, []], [false, false, [$run . ' says no.']], 0]);

    // [SF13] Each record, its table, a write that is saved, the writes that are refused once the record is checked out,
    // and the constraint that makes the saved one fail, its value not stored yet.
    $lockOf = static fn (string $table, int $id): array => (array) $db->setQuery("SELECT checked_out, checked_out_time FROM `{$p}{$table}` WHERE id = {$id}")->loadRow();
    $lock = static fn (string $table, int $id, int $user): mixed => $db->setQuery("UPDATE `{$p}{$table}` SET checked_out = " . ($user ?: 'NULL') . ', checked_out_time = ' . ($user > 0 ? "'2026-01-02 03:04:05'" : 'NULL') . " WHERE id = {$id}")->execute();
    $free = [null, null];
    $mine = [$api->userId, '2026-01-02 03:04:05'];
    $theirs = [$k->member, '2026-01-02 03:04:05'];
    $ask('PATCH', "v1/alfa/orders/{$edited}", ['external_source' => 'sf-lock', 'external_reference' => $run . '-1']);

    foreach ([
        'a category' => ["v1/alfa/categories/{$category}", 'alfa_categories', $category, ['ordering' => 990002], ['a choice that is none' => [422, ['state' => 7]]], 'ordering <> 990002'],
        'a product' => ["v1/alfa/items/{$product}", 'alfa_items', $product, ['mpn' => $run . 'L'], [
            'a choice that is none' => [422, ['state' => 7]],
            'prices read before they changed' => [409, ['prices_state' => md5($run), 'prices' => [['id' => 0, 'value' => '11.00', 'currency_id' => $currency, 'quantity_start' => 1]]]],
            'a variant of no field' => [422, ['combinations' => [['values' => ['999999999' => 1]]]]],
        ], "mpn <> '{$run}L'"],
        'an order' => ["v1/alfa/orders/{$edited}", 'alfa_orders', $edited, ['note' => $run . ' lock'], ['a reference written once' => [422, ['external_source' => 'sf-lock', 'external_reference' => $run . '-2']]], "note <> '{$run} lock'"],
    ] as $what => [$route, $table, $id, $body, $refused, $keepsOut]) {
        $locks = [];
        $wanted = [];

        foreach (['free' => [0, $free], 'open on the account\'s screen' => [(int) $api->userId, $mine]] as $how => [$user, $kept]) {
            $lock($table, $id, $user);

            foreach ($refused as $why => [$status, $sent]) {
                $locks["{$how}, refused: {$why}"] = [$ask('PATCH', $route, $sent)['status'], $lockOf($table, $id)];
                $wanted["{$how}, refused: {$why}"] = [$status, $kept];
            }

            $failed = $without($table, $keepsOut, static fn (): array => $api->request('PATCH', $route, $body, raw: true));
            $locks["{$how}, failed"] = [$failed['status'], $lockOf($table, $id)];
            $wanted["{$how}, failed"] = [500, $kept];
        }

        foreach (['open on the account\'s screen' => [(int) $api->userId, 200, $mine], 'open on another account\'s screen' => [$k->member, 400, $theirs], 'free' => [0, 200, $free]] as $how => [$user, $status, $kept]) {
            $lock($table, $id, $user);
            $locks["{$how}, sent whole"] = [$ask('PATCH', $route, $body)['status'], $lockOf($table, $id)];
            $wanted["{$how}, sent whole"] = [$status, $kept];
        }

        $k->check("[SF13] ★ {$what}: an update gives back the lock it took, however it ends, and leaves one that was there", $locks, $wanted);
    }

    $lock('alfa_items', $product, (int) $api->userId);
    $copied = $ask('POST', "v1/alfa/items/{$product}/copy");
    $k->check('[SF13] a product copied while its account has it open: the copy is free, the product keeps its lock', [
        $copied['status'], $lockOf('alfa_items', (int) ($copied['json']['data']['id'] ?? 0)), $lockOf('alfa_items', $product),
    ], [201, $free, $mine]);
    $lock('alfa_items', $product, 0);

    // The listener is heard once the record is checked out. The constraint it adds keeps the lock there.
    $keepsLocked = static function (Throwable $throws) use ($saves, $db, $p, $category, $lock, $lockOf, $logFiles, $loggedSince): array {
        $lock('alfa_categories', $category, 0);
        $before = $logFiles();

        try {
            $said = $saves('onAlfaAdminBeforeSave', static function () use ($db, $p, $throws): void {
                $db->setQuery("ALTER TABLE `{$p}alfa_categories` ADD CONSTRAINT sf_keeps_out CHECK (ordering <> 990002 OR checked_out IS NOT NULL)")->execute();

                throw $throws;
            });
            $left = $lockOf('alfa_categories', $category);
        } finally {
            $db->setQuery("ALTER TABLE `{$p}alfa_categories` DROP CONSTRAINT sf_keeps_out")->execute();
        }

        return [$said, (int) ($left[0] ?? 0), str_contains($loggedSince($before), 'sf_keeps_out')];
    };
    $k->check('[SF13] ★ a record that cannot be given back: the update answers as it ended, a refusal and a failure, and the log says why the record stays locked', [
        $keepsLocked(RefusedException::invalid(code: 'invalid', sentence: $run . ' keeps its name.', pointer: '/name')), $keepsLocked(new RuntimeException($run)),
    ], [[RefusedException::class . ' 422 ' . $run . ' keeps its name.', $api->userId, true], ['500 ' . Text::_('COM_ALFA_SAVE_LISTENER_FAILED'), $api->userId, true]]);

    // Joomla's save has read the record by onContentBeforeSave, its lock with it. The answer is not drawn in this
    // process, which has no page, so the row says that it was saved.
    $lock('alfa_categories', $category, (int) $api->userId);
    $ordering = $row()['ordering'];
    $saves('onContentBeforeSave', static fn () => $lock('alfa_categories', $category, 0));
    $k->check('[SF13] ★ a record its account had open, given back on the screen while the update ran: it stays free', [
        $ordering, $row()['ordering'], $lockOf('alfa_categories', $category),
    ], [990002, 990003, $free]);

    // [SF10] The step is a listener's of this process, so the API's controller runs here too.
    $provisions = static function (callable $fix) use ($app, $run): string {
        $was = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['HTTP_RAW_POST_DATA'] = json_encode(['check' => 'sf.fix']);
        $listener = static function (CollectSetupChecksEvent $event) use ($fix, $run): void {
            $event->add('alfa.suite', 'sf.fix', $run)->tier(SetupCheck::TIER_RECOMMENDED)->reason($run)->probe(static fn (): bool => false)->provision($fix);
        };
        $app->getDispatcher()->addListener(CollectSetupChecksEvent::NAME, $listener);

        try {
            (new SetupController(['option' => 'com_alfa'], $app->bootComponent('com_alfa')->getMVCFactory(), $app, new Input([])))->provision();

            return 'fixed';
        } catch (Throwable $e) {
            return ($e instanceof Save ? '' : $e::class . ' ') . $e->getCode() . ' ' . $e->getMessage();
        } finally {
            $app->getDispatcher()->removeListener(CollectSetupChecksEvent::NAME, $listener);
            unset($GLOBALS['HTTP_RAW_POST_DATA']);

            if ($was === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $was;
            }
        }
    };
    $before = $logFiles();
    $fails = $provisions(static function () use ($schema, $p): void {
        throw new ExecutionFailureException('SELECT 1', "Table '{$schema}.{$p}sf_gone' doesn't exist");
    });
    $since = $loggedSince($before);
    $k->check('[SF10] ★ a step of the setup: a fix that says no is 409 with its words, one that fails 500 in plain words with the reason in the log', [
        $provisions(static function () use ($run): void {
            throw RefusedException::conflict(code: 'refused', sentence: $run . ' needs a menu first.');
        }),
        $provisions(static function () use ($run): void {
            throw new RuntimeException($run . ' needs a page first.');
        }),
        $fails, str_contains($since, $p . 'sf_gone'),
    ], ['409 ' . $run . ' needs a menu first. Nothing was saved.', '409 ' . $run . ' needs a page first. Nothing was saved.', '500 ' . Text::_($notFinished), true]);

    // [SF4] The field's plugin stands in this process, so the API's controller runs here, its request in the input.
    $app->loadIdentity(new User($api->userId));
    $slot = 'choice:alfa-item-fields';
    $real = $app->bootPlugin('choice', 'alfa-item-fields');
    $stand = new ServiceFailuresFieldPlugin(['name' => 'choice', 'type' => 'alfa-item-fields', 'params' => new Registry()]);
    $stand->setApplication($app);
    [$methodWas, $postWas] = [$_SERVER['REQUEST_METHOD'] ?? null, $_POST];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['id' => (string) $product, 'fieldId' => (string) $fieldId, 'actionId' => 'sf.action'];
    $act = static function (?Throwable $throws) use ($app, $product, $fieldId): string {
        ServiceFailuresFieldPlugin::$throws = $throws;
        $controller = new ProductfieldsController(['option' => 'com_alfa'], $app->bootComponent('com_alfa')->getMVCFactory(), $app, new Input(['id' => $product, 'fieldId' => $fieldId]));

        try {
            $controller->act();
        } catch (Throwable $e) {
            return ($e instanceof Save ? '' : $e::class . ' ') . $e->getCode() . ' ' . $e->getMessage();
        }

        return 'answered';
    };
    ExtensionHelper::$extensions[PluginInterface::class][$slot] = $stand;
    $before = $logFiles();

    try {
        $failed = $act(new RuntimeException("Table '{$schema}.{$p}sf_gone' doesn't exist"));
        $since = $loggedSince($before);
        $refused = $act(null);
    } finally {
        ExtensionHelper::$extensions[PluginInterface::class][$slot] = $real;
        $_POST = $postWas;

        if ($methodWas === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $methodWas;
        }
    }

    $k->check('[SF4] ★ a field\'s plugin that throws: 500 in plain words with the reason in the log; one that refuses in its own words: 422 with them', [
        $failed, str_contains($since, $p . 'sf_gone'), $refused,
    ], ['500 ' . Text::_($notFinished), true, '422 ' . ServiceFailuresFieldPlugin::REFUSES . ' Nothing was saved.']);

    // [SF5] Each record as it stands, published or not, none of them in the trash.
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_shipment_method = {$k->carrier} WHERE id = {$plain}")->execute();
    $method = $count("SELECT id_payment_method FROM `{$p}alfa_order_payments` WHERE id = {$payment}");
    $system = $count("SELECT id FROM `{$p}alfa_form_fields` WHERE field_name = 'email'");
    $keptForGood = [];

    // Each record, its table, and the rule's sentence (the currency's begins with its name, so the end is compared).
    foreach ([
        "v1/alfa/paymentmethods/{$method}" => ['alfa_payments', $method, $inWords('COM_ALFA_PAYMENT_DELETE_HAS_ORDERS', $method, 1, 1)],
        "v1/alfa/shipmentmethods/{$k->carrier}" => ['alfa_shipments', $k->carrier, $inWords('COM_ALFA_SHIPMENT_DELETE_HAS_ORDERS', $k->carrier, 1, 0)],
        "v1/alfa/currencies/{$currency}" => ['alfa_currencies', $currency, $inWords('COM_ALFA_CURRENCY_ERR_DEFAULT_PROTECTED', '')],
        "v1/alfa/formfields/{$system}" => ['alfa_form_fields', $system, $inWords('COM_ALFA_FORMFIELD_SYSTEM_KEPT')],
    ] as $route => [$table, $id, $sentences]) {
        $answer = $ask('DELETE', $route);
        $says = ApiCall::errorTitle($answer);
        $rule = array_filter($sentences, static fn (string $sentence): bool => str_ends_with($says, $sentence));
        $keptForGood[$route] = [$answer['status'], $rule !== [] ? 'its rule' : $says, $count("SELECT COUNT(*) FROM `{$p}{$table}` WHERE id = {$id} AND state <> -2")];
    }

    $k->check('[SF5] ★ a record its own rule keeps for good, not in the trash: 409 with that rule and not to be moved to the trash first; it is there', array_values($keptForGood), array_fill(0, 4, [409, 'its rule', 1]));
} catch (\Throwable $e) {
    $k->check('[SF6] the run went through', $e::class . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
}

$k->check('[SF6] no PHP warning or error in any request, the failures raised aside', array_values(array_filter(array_merge(...($logs ?: [[]])))), []);
$k->finish();

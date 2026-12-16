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
 *         moved, no payment, no rule saved, no file kept, the Options as they were
 *   [SF3] ★ the same requests with the table there are answered 200 or 201: the refusal and the failure were the
 *         table's, not the request's. Reset to default is left out: it would name the shop's own folders again
 *   [SF4] ★ a field's plugin that throws while it runs an action: 500 in plain words, the reason in the log and not in
 *         the answer; one that refuses with its own sentence: 422 with it
 *   [SF5] ★ a record kept for good, not in the trash: 409 with the rule that keeps it, never the trash first: a payment
 *         method and a shipping method an order names, the default currency, a system checkout field
 *   [SF6] no PHP warning or error in any request, the failures raised aside; the run went through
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

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\ItemFieldsPlugin;
use Alfa\Component\Alfa\Api\Controller\ProductfieldsController;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

/** A field's plugin of the suite's: it runs an action by throwing what the suite gave it, or refuses it in its words. */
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
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};
$count = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
// A request answers in the language its own application loads, so a sentence is matched against every one installed.
$inWords = static function (string $key, string|int|null ...$with): array {
    $sentences = [];

    foreach (glob(JPATH_ADMINISTRATOR . '/language/*/com_alfa.ini') ?: [] as $file) {
        $text = html_entity_decode((string) (LanguageHelper::parseIniFile($file)[$key] ?? $key), ENT_QUOTES);
        $sentences[] = $with === [] ? $text : vsprintf($text, $with);
    }

    return $sentences;
};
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
// The work of one request while the database has a table's copy renamed, or a constraint on it keeps every new row out.
$without = static function (string $table, string $keepsOut, callable $work) use ($db, $p): array {
    $db->setQuery($keepsOut === '' ? "RENAME TABLE `{$p}{$table}` TO `{$p}{$table}_gone`" : "ALTER TABLE `{$p}{$table}` ADD CONSTRAINT sf_keeps_out CHECK ({$keepsOut})")->execute();

    try {
        return $work();
    } finally {
        $db->setQuery($keepsOut === '' ? "RENAME TABLE `{$p}{$table}_gone` TO `{$p}{$table}`" : "ALTER TABLE `{$p}{$table}` DROP CONSTRAINT sf_keeps_out")->execute();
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
    $k->check('[SF0] the fixtures: a category, a product, two fields, a discount, the customer\'s credit, three documents, a replacement and a correction offered', [
        $category > 0, $product > 0, \count(array_filter($fieldIds)), $discountId > 0, $count("SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions`"),
        \count(array_filter([$toVoid, $toReplace, $toCorrect])), $added['status'], $replacement['available'] ?? null, $correction['available'] ?? null,
    ], [true, true, 2, true, 1, 3, 200, true, true]);

    // What the requests below must leave as it stands when they fail.
    $options = "SELECT params FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'";
    $objects = static fn (): array => array_map(strval(...), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) IsolatedRun::downloadStore(), FilesystemIterator::SKIP_DOTS)), false));
    $stored = static fn (): array => [
        'documents' => $db->setQuery("SELECT id, status, number, id_order FROM `{$p}alfa_documents` ORDER BY id")->loadAssocList(),
        'numbers' => $count("SELECT next_number FROM `{$p}alfa_document_series` WHERE id = {$series}"),
        'credit' => $db->setQuery("SELECT id, amount FROM `{$p}alfa_customer_credit_transactions` ORDER BY id")->loadAssocList(),
        'payments' => $db->setQuery("SELECT id, id_order, amount FROM `{$p}alfa_order_payments` ORDER BY id")->loadAssocList(),
        'rules' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_field_overrides`"),
        'downloads' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_downloads`"),
        // The objects of the run's store, each named by its 64 letters and digits; the files that close it are made once.
        'files' => \count(preg_grep('~/[0-9a-f]{64}$~', $objects()) ?: []),
        'options' => md5((string) $db->setQuery($options)->loadResult()),
    ];
    $asItWas = $stored();

    // [SF1] Each route, the table its work needs, the sentence it answers, and the status it answers with the table
    // there (null where the suite does not run it).
    $notFinished = 'COM_ALFA_API_NOT_FINISHED';
    $documents = 'COM_ALFA_DOCUMENTS_FAILED_DATABASE';
    $upload = ['title' => $run . ' manual', 'file' => ['name' => 'manual.txt', 'content' => base64_encode($run)]];
    $routes = [
        'a price row previewed' => ['POST', "v1/alfa/items/{$product}/prices/preview", ['currency_id' => $currency, 'quantity_start' => 1], 'alfa_taxes', '', 'COM_ALFA_PRICES_PREVIEW_FAILED', 200],
        'the prices of a product not saved yet' => ['POST', 'v1/alfa/items/prices/preview', ['currency_id' => $currency, 'id_category_default' => $category, 'categories' => [$category]], 'alfa_taxes', '', 'COM_ALFA_PRICES_PREVIEW_FAILED', 200],
        'a field\'s visibility rule' => ['PUT', "v1/alfa/items/{$product}/fields/{$fieldId}/visibility", ['rule' => $rule], 'alfa_item_field_overrides', 'params IS NULL', 'COM_ALFA_FORMFIELD_VISIBILITY_FAILED', 200],
        'an order\'s product previewed' => ['POST', "v1/alfa/orders/{$unpaid}/lines/preview", $line, 'alfa_taxes', '', 'COM_ALFA_ORDER_ITEM_PREVIEW_FAILED', 200],
        'a payment\'s action' => ['POST', "v1/alfa/orders/{$plain}/payments/{$payment}/actions/view_details", ['once' => $run . '-action'], 'alfa_order_shipments', '', $notFinished, null],
        'an order served first' => ['POST', 'v1/alfa/inventoryaudit/serve-first', ['order_id' => $unpaid, 'reason' => $run], 'alfa_inventory_reservations', '', $notFinished, null],
        'Reset to default' => ['POST', 'v1/alfa/reset-defaults', ['confirm' => true], 'alfa_usergroups', '', $notFinished, null],
        'a tool' => ['POST', 'v1/alfa/tools/run', ['action' => 'pricing.check'], 'alfa_items_price_index', '', $notFinished, 200],
        'a download\'s file' => ['POST', "v1/alfa/items/{$product}/downloads", $upload, 'alfa_item_downloads', 'item_id = 0', 'COM_ALFA_DOWNLOADS_NOT_STORED', 201],
        'a credit entry' => ['POST', $credit, ['amount' => '5.00', 'reason' => $run . ' more'], 'alfa_customer_credit_transactions', '', 'COM_ALFA_USER_CREDIT_NOT_RECORDED', 200],
        'a discount\'s reach' => ['POST', "v1/alfa/discounts/{$discountId}/reach", null, 'alfa_items_categories', '', 'COM_ALFA_DISCOUNT_REACH_FAILED', 200],
        'a document issued' => ['POST', "v1/alfa/orders/{$plain}/documents", $issueBody($plain), 'alfa_document_items', '', $documents, 200],
        'an order\'s correction' => ['POST', "v1/alfa/orders/{$corrected}/correction", ['fingerprint' => (string) ($correction['fingerprint'] ?? '')], 'alfa_document_series', '', $documents, 200],
        'a document voided' => ['POST', "v1/alfa/documents/{$toVoid}/void", ['reason' => $run], 'alfa_order_activity_log', '', $documents, 200],
        'a document replaced' => ['POST', "v1/alfa/documents/{$toReplace}/replace", ['reason' => $run, 'fingerprint' => (string) ($replacement['fingerprint'] ?? '')], 'alfa_document_series', '', $documents, 200],
        'an order paid from credit' => ['POST', "v1/alfa/orders/{$unpaid}/credit-payments", ['amount' => '5.00'], 'alfa_customer_credit_transactions', '', 'COM_ALFA_ORDER_CREDIT_NOT_SPENT', 200],
    ];
    $schema = (string) $app->get('db');

    foreach ($routes as $what => [$method, $route, $body, $table, $keepsOut, $key]) {
        $before = $logFiles();
        $answer = $without($table, $keepsOut, static fn (): array => $api->request($method, $route, $body, raw: true));
        $since = $loggedSince($before);
        $says = ApiCall::errorTitle($answer);
        $k->check("[SF1] ★ {$what}, the database failing: 500, the plain sentence, nothing of the database's in the answer, the reason in the log", [
            (int) $answer['status'], \in_array($says, $inWords($key), true) ? '' : $says,
            preg_match('/' . preg_quote($p, '/') . '|' . preg_quote($schema, '/') . '|sf_keeps_out|SQLSTATE|mysqli|SELECT |INSERT /i', $answer['body']),
            str_contains($since, $keepsOut === '' ? $p . $table : 'sf_keeps_out'),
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
            $answer = $ask($method, $route, $body);
            $answers[$what] = $answer['status'] === $status || ($what === 'a discount\'s reach' && $answer['status'] === 202) ? 'answered' : $answer['status'] . ' ' . ApiCall::errorTitle($answer);
        }
    }

    $k->check('[SF3] the file of the download sent with the table there is in the store, so [SF2] counted what a kept file would add', $stored()['files'], 1);
    $k->check('[SF3] ★ the same requests with the table there are answered', array_filter($answers, static fn (string $answer): bool => $answer !== 'answered'), []);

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

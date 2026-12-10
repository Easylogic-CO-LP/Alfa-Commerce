<?php

/**
 * A REST create takes what its edit screen would have posted, a model's refusal reaches the answer as its sentence,
 * and a media row takes only the types the shop writes.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed, all of the run's own and unpublished: a category, a
 * discount and a tax that reach only that category (it holds no product, so no price is worked out again), a currency,
 * a payment method, a shipping method and an order status. Each is removed through the API's own delete, from the
 * trash, on every exit path, with what the shop derives from it: their names in each language go with them, the
 * category holds no product (no search word or price index row names it), and the lines the API's writes left in
 * Joomla's action log go with the run's user (ApiCall::close()). No order, no stock and no mail is touched.
 *
 * THE QUEUE. The singles and jobs the run's requests queued in the shop's queue are the run's, in any state: the
 * shop's runner may run them on the run's rows, and they go with the run's user (ApiCall::close()). The end arm reads
 * that none is left, and a job of the run's user left behind for a moment turns it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [RC1] ★ a create that leaves out a column its table has no default for, or one whose default the edit screen
 *         does not show, stores the default the edit screen shows (the form's declared default, read from the form
 *         here): a discount's behavior, apply_before_tax and badge colours, a tax's behavior, a currency's
 *         separators, decimal places and format, a payment method's colours and show_on_product, a shipping method's
 *         type, colours, show_on_product and Shipping tax, an order status's colours and stock_operation; a value the
 *         body sends is kept (the currency's thousands separator)
 *   [RC2] ★ a value the record cannot do without is refused, naming the field: a discount without its value, 400,
 *         Joomla's "Field required" with the field's label; nothing saved
 *   [RC3] ★ a model's refusal told only as its screen shows one (a queued message) reaches the answer as its sentence:
 *         a currency whose format has no {number}, one of 12 decimal places, 400 with the model's sentence; nothing
 *         saved
 *   [RC4] ★ a media row's type is image or url: "video", a list and "placeholder" (the row a read without media shows)
 *         refused, 422 at media/0/type naming the two; nothing saved
 *   [RC9] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *         held, counted on a second connection, and no table of the run is left; nor is a line of the run's user in
 *         the action log, which the count leaves out; a line of the run's user left behind for a moment turns it red
 *
 * Run from the site root: php administrator/components/com_alfa/tests/api/rest-creates-suite.php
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
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\Text;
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

echo "REST creates: the screen's defaults, the model's sentence, the media types\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
$run = 'RC' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};

// The run's records, removed through the API's own delete from the trash on every exit path: the discount and the tax
// before the category they reach; then what the API's writes logged as the run's user.
$owned = ['discounts' => [], 'taxes' => [], 'categories' => [], 'currencies' => [], 'paymentmethods' => [], 'shipmentmethods' => [], 'orderstatuses' => [], 'user' => $api->userId];
$teardown = static function () use (&$owned, $db, $p, $since, $ask, $oracle): void {
    $tables = ['discounts' => '#__alfa_discounts', 'taxes' => '#__alfa_taxes', 'categories' => '#__alfa_categories', 'currencies' => '#__alfa_currencies',
        'paymentmethods' => '#__alfa_payments', 'shipmentmethods' => '#__alfa_shipments', 'orderstatuses' => '#__alfa_orders_statuses'];
    $logged = [];

    foreach ($tables as $resource => $table) {
        foreach (array_values(array_filter(array_map('intval', $owned[$resource]), static fn (int $id): bool => $id > 0)) as $id) {
            $ask('POST', 'v1/alfa/' . $resource . '/state', ['cid' => [$id], 'state' => -2]);
            $ask('DELETE', 'v1/alfa/' . $resource . '/' . $id);
            $logged[] = $id;

            if ((int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($table) . ' WHERE id = ' . $id)->loadResult() > 0) {
                echo "  note [teardown] {$resource} #{$id} of the run was not deleted: remove it by hand\n";
            }
        }

        $owned[$resource] = [];
    }

    if ($logged !== []) {
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', array_unique($logged)) . ') AND user_id = ' . (int) $owned['user']
            . ' AND log_date >= ' . $db->quote($since))->execute();
    }
};
register_shutdown_function($teardown);

/** A text in every content language, as a write sends it. */
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
/** The id a create answered, kept for the teardown; 0 when it made none. */
$made = static function (array $answer, string $resource) use (&$owned): int {
    $id = (int) ($answer['json']['data']['id'] ?? 0);

    if ($id > 0) {
        $owned[$resource][] = $id;
    }

    return $id;
};
/** The default a form's top-level field declares, as the edit screen shows it. */
$declared = static function (string $form, string $field): ?string {
    $xml = simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/' . $form . '.xml');
    $element = $xml === false ? null : ($xml->xpath('//field[@name="' . $field . '" and not(ancestor::fields[@name]) and not(ancestor::field)]')[0] ?? null);

    return $element !== null && isset($element['default']) ? (string) $element['default'] : null;
};
/** Columns of one row, read on the second connection, as text. */
$stored = static function (string $table, int $id, array $columns) use ($oracle): array {
    $row = $oracle->setQuery('SELECT ' . implode(', ', array_map([$oracle, 'quoteName'], $columns)) . ' FROM ' . $oracle->quoteName($table) . ' WHERE id = ' . $id)->loadAssoc() ?: [];

    return array_map(static fn ($value): ?string => $value === null ? null : (string) $value, $row);
};
/** The defaults the forms declare for those columns. */
$defaults = static function (string $form, array $columns) use ($declared): array {
    return array_combine($columns, array_map(static fn (string $column): ?string => $declared($form, $column), $columns));
};
$count = static fn (string $table): int => (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($table))->loadResult();
// A sentence the API wrote in its user's language: this run's administrator language, or English.
$english = $container->get(LanguageFactoryInterface::class)->createLanguage('en-GB', false);
$english->load('lib_joomla', JPATH_ADMINISTRATOR);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$says = static function (string $title, string $key) use ($english): bool {
    foreach ([Text::_($key), $english->_($key)] as $text) {
        if ($text !== $key && $text !== '' && str_contains($title, $text)) {
            return true;
        }
    }

    return false;
};

try {
    // The category the discount and the tax reach: unpublished, no product in it.
    $categoryId = $made($ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]), 'categories');

    if ($categoryId === 0) {
        throw new RuntimeException('the run\'s category was not made');
    }

    // [RC1] Each create sends its required values only (and its state, so nothing of the run is shown).
    // new_days is not read: the table keeps 0 for a discount that does not set its own days (DiscountTable::check()).
    $discountColumns = ['behavior', 'apply_before_tax', 'tag_bg', 'tag_color'];
    $discount = $ask('POST', 'v1/alfa/discounts', $named($run . ' discount') + ['value' => 5, 'categories' => [$categoryId], 'state' => 0]);
    $discountId = $made($discount, 'discounts');
    check('[RC1] ★ a discount without behavior, apply_before_tax and badge colours: 201, each the form\'s default', [
        (int) $discount['status'], ApiCall::errorTitle($discount), $stored('#__alfa_discounts', $discountId, $discountColumns),
    ], [201, '', $defaults('discount', $discountColumns)]);

    $tax = $ask('POST', 'v1/alfa/taxes', $named($run . ' tax') + ['value' => 5, 'categories' => [$categoryId], 'state' => 0]);
    $taxId = $made($tax, 'taxes');
    check('[RC1] ★ a tax without behavior: 201, the form\'s default', [
        (int) $tax['status'], ApiCall::errorTitle($tax), $stored('#__alfa_taxes', $taxId, ['behavior']),
    ], [201, '', $defaults('tax', ['behavior'])]);

    $taken = array_map('strval', $oracle->setQuery('SELECT code FROM ' . $oracle->quoteName('#__alfa_currencies'))->loadColumn());
    $code = '';

    do {
        $code = 'Q' . chr(random_int(65, 90)) . chr(random_int(65, 90));
    } while (\in_array($code, $taken, true));

    $numbers = array_map('intval', $oracle->setQuery('SELECT number FROM ' . $oracle->quoteName('#__alfa_currencies') . ' WHERE number IS NOT NULL')->loadColumn());
    $number = 990;

    while (\in_array($number, $numbers, true) && $number > 900) {
        $number--;
    }

    $currencyBody = ['name' => $run . ' currency', 'code' => $code, 'number' => $number, 'symbol' => 'Q', 'state' => 0];
    $currencyColumns = ['decimal_separator', 'thousand_separator', 'decimal_place', 'format_pattern'];
    $currency = $ask('POST', 'v1/alfa/currencies', $currencyBody + ['thousand_separator' => ' ']);
    $currencyId = $made($currency, 'currencies');
    check('[RC1] ★ a currency without its decimal separator, decimal places and format: 201, each the form\'s default; the thousands separator sent is kept', [
        (int) $currency['status'], ApiCall::errorTitle($currency), $stored('#__alfa_currencies', $currencyId, $currencyColumns),
    ], [201, '', array_replace($defaults('currency', $currencyColumns), ['thousand_separator' => ' '])]);

    $methodColumns = ['color', 'bg_color', 'show_on_product'];
    $payment = $ask('POST', 'v1/alfa/paymentmethods', $named($run . ' payment') + ['state' => 0]);
    $paymentId = $made($payment, 'paymentmethods');
    check('[RC1] ★ a payment method without its colours and show_on_product: 201, each the form\'s default', [
        (int) $payment['status'], ApiCall::errorTitle($payment), $stored('#__alfa_payments', $paymentId, $methodColumns),
    ], [201, '', $defaults('payment', $methodColumns)]);

    $shipmentColumns = ['type', 'color', 'bg_color', 'show_on_product', 'shipping_tax_mode'];
    $shipment = $ask('POST', 'v1/alfa/shipmentmethods', $named($run . ' shipment') + ['state' => 0]);
    $shipmentId = $made($shipment, 'shipmentmethods');
    check('[RC1] ★ a shipping method without its type, colours, show_on_product and Shipping tax: 201, each the form\'s default', [
        (int) $shipment['status'], ApiCall::errorTitle($shipment), $stored('#__alfa_shipments', $shipmentId, $shipmentColumns),
    ], [201, '', $defaults('shipment', $shipmentColumns)]);

    $statusColumns = ['color', 'bg_color', 'stock_operation'];
    $status = $ask('POST', 'v1/alfa/orderstatuses', $named($run . ' status') + ['state' => 0]);
    $statusId = $made($status, 'orderstatuses');
    check('[RC1] ★ an order status without its colours and stock_operation: 201, each the form\'s default (the table\'s own stock_operation is not the screen\'s)', [
        (int) $status['status'], ApiCall::errorTitle($status), $stored('#__alfa_orders_statuses', $statusId, $statusColumns),
    ], [201, '', $defaults('orderstatus', $statusColumns)]);

    // [RC2] The discount's value has no default: the form's required rule refuses it, naming it.
    $discounts = $count('#__alfa_discounts');
    $valueless = $ask('POST', 'v1/alfa/discounts', $named($run . ' valueless') + ['categories' => [$categoryId], 'state' => 0]);
    $made($valueless, 'discounts');
    check('[RC2] ★ a discount without its value: 400, the sentence naming the field (its label), nothing saved', [
        (int) $valueless['status'], $says(ApiCall::errorTitle($valueless), 'COM_ALFA_FORM_LBL_DISCOUNT_VALUE'), $count('#__alfa_discounts'),
    ], [400, true, $discounts]);

    // [RC3] CurrencyModel::save() tells these two as its screen shows them, a queued error message, before anything is
    // written (so the code the first currency holds is never reached).
    $currencies = $count('#__alfa_currencies');
    $patternless = $ask('POST', 'v1/alfa/currencies', ['format_pattern' => '{symbol}'] + $currencyBody);
    $made($patternless, 'currencies');
    $scaled = $ask('POST', 'v1/alfa/currencies', ['decimal_place' => 12] + $currencyBody);
    $made($scaled, 'currencies');
    $scaledTitle = ApiCall::errorTitle($scaled);
    check('[RC3] ★ a currency whose format has no {number}: 400 with the model\'s sentence; one of 12 decimal places: 400 naming 12 and the range; nothing saved', [
        (int) $patternless['status'], $says(ApiCall::errorTitle($patternless), 'COM_ALFA_ERROR_FORMAT_PATTERN'),
        (int) $scaled['status'], str_contains($scaledTitle, '12') && str_contains($scaledTitle, (string) Currency::SCALE_MAX),
        $scaledTitle !== Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', '') && $scaledTitle !== sprintf($english->_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), ''),
        $count('#__alfa_currencies'),
    ], [400, true, 400, true, true, $currencies]);

    // [RC4] A media row's type: refused before anything is saved, so no category is made.
    $categories = $count('#__alfa_categories');
    $types = [];

    foreach (['video', ['image'], 'placeholder'] as $index => $type) {
        $asked = $ask('POST', 'v1/alfa/categories', $named($run . ' media ' . $index) + ['parent_id' => 0, 'state' => 0,
            'media' => [['type' => $type, 'path' => MediaHelper::PLACEHOLDER]]]);
        $made($asked, 'categories');
        $title = ApiCall::errorTitle($asked);
        $types[] = [(int) $asked['status'], str_starts_with($title, 'media/0/type: '), str_contains($title, 'image') && str_contains($title, 'url'),
            \is_string($type) ? str_contains($title, '"' . $type . '"') : true];
    }

    check('[RC4] ★ media of type "video", a list and "placeholder": 422 at media/0/type naming image and url (and the word sent); no category made', [
        $types, $count('#__alfa_categories'),
    ], [array_fill(0, 3, [422, true, true, true]), $categories]);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [RC9]
check('[RC9] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId]];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'RC9', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[RC9] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the run's user's lines in the action
// log and the singles and jobs it queued, in any state (ApiCall::close() removes both), and a price context of it,
// which none of its writes makes.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[RC9] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued, in any state, in the shop\'s queue', $runLeft(), []);
check('[RC9] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a line of the run\'s user in the action log, a job the run\'s user queued', [
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], []]);

echo "\nrest creates: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

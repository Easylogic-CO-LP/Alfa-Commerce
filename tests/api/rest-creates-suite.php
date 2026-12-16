<?php

/**
 * A REST create takes what its edit screen would have posted, a model's refusal reaches the answer as its sentence,
 * and a media row takes only the types the shop writes.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another
 * process reads only what is committed, so the fixtures are committed, all of the run's own and unpublished: a
 * category, a discount and a tax that reach only that category (it holds no product, so no price is worked out again),
 * a currency, a payment method, a shipping method and an order status. No order, no stock and no mail is touched.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the currencies, the statuses, the languages, the permissions), the accounts, the
 * methods and the queue empty; Joomla's other tables empty. Every request's process adopts the run (ApiCallWorker),
 * so what one request makes is there for the next. The run's drop takes every row the suite and its requests wrote
 * (the records, their names, the run's user and its token, the action log's lines, the queue's tasks), the one end
 * there is.
 *
 *   [RC1] ★ a create that leaves out a column its table has no default for, or one whose default the edit screen
 *         does not show, stores the default the edit screen shows (the form's declared default, read from the form
 *         here): a discount's behavior, apply_before_tax and badge colours, a tax's behavior, a currency's
 *         separators, decimal places and format, a payment method's colours and show_on_product, a shipping method's
 *         type, colours, show_on_product and Shipping tax, an order status's colours and stock_operation; a value the
 *         body sends is kept (the currency's thousands separator)
 *   [RC2] ★ a value the record cannot do without is refused, naming the field: a discount without its value, 422 at
 *         /value (it answered 400 with the sentence alone), Joomla's "Field required" with the field's label; nothing
 *         saved
 *   [RC3] ★ a model's refusal reaches the answer as its sentence, at its field: a currency whose format has no
 *         {number}, 422 at /format_pattern, one of 12 decimal places, 422 at /decimal_place (both 400 before); nothing
 *         saved
 *   [RC4] ★ a media row's type is image or url: "video", a list and "placeholder" (the row a read without media shows)
 *         refused, 422 at media/0/type naming the two; nothing saved
 *   [RC5] ★ every field the form's rules refuse is named, one error each at its name (FormRefusals, from the shared
 *         save): a currency without its number, 422 at /number; one without its name and its number, 422 at /name and
 *         /number, in the form's order; nothing saved
 *   [RC6] ★ a table's own check of a field reaches the answer at the field: a currency code of four letters, 422 at
 *         /code (CurrencyTable::check(), 400 before); nothing saved
 *   [RC7] ★ a shipping method's cost row: a cost left out, empty, 5,25 with a comma, a word or below zero, and a limit
 *         with a comma, 422 saying which, nothing saved; 0 and 5.25 written are kept as they are written
 *   [RC9] no PHP warning or error in any request; every table of the shop's holds exactly the rows it held, read on a
 *         connection of the census's own under the shop's prefix, no table was made there, and the media folders hold
 *         the files they held; no statement of the run, in any of its processes, named a table outside its prefix
 *         (IsolatedRun::refused())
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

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

// The run, before anything reads the database (harness IsolatedRun): every table an order reaches under a prefix of its
// own, the configuration with the shop's rows, the rest empty; Joomla's other tables empty. The session's row, if any,
// is the run's own, dropped with its tables.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zrcreates', settings: []);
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

/**
 * The checks passed and failed so far (read through a function: check() writes them).
 *
 * @return array{0: int, 1: int}
 */
function tally(): array
{
    global $pass, $fail;

    return [(int) $pass, (int) $fail];
}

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

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'RC' . strtoupper(bin2hex(random_bytes(3)));
// The run's Super User and its token, rows of the run's: every request signs in on the run.
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());

$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};

/** A text in every content language, as a write sends it. */
$named = static fn (string $text): array => ['translations' => array_fill_keys($languages, ['name' => $text])];
/** The id a create answered; 0 when it made none. */
$made = static fn (array $answer): int => (int) ($answer['json']['data']['id'] ?? 0);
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
/** The JSON pointers of an answer's errors, in order. */
$pointers = static fn (array $answer): array => array_map(static fn (array $error): string => (string) ($error['source']['pointer'] ?? ''), (array) ($answer['json']['errors'] ?? []));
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
    $categoryId = $made($ask('POST', 'v1/alfa/categories', $named($run . ' category') + ['parent_id' => 0, 'state' => 0]));

    if ($categoryId === 0) {
        throw new RuntimeException('the run\'s category was not made');
    }

    // [RC1] Each create sends its required values only (and its state, so nothing of the run is shown).
    // new_days is not read: the table keeps 0 for a discount that does not set its own days (DiscountTable::check()).
    $discountColumns = ['behavior', 'apply_before_tax', 'tag_bg', 'tag_color'];
    $discount = $ask('POST', 'v1/alfa/discounts', $named($run . ' discount') + ['value' => 5, 'categories' => [$categoryId], 'state' => 0]);
    $discountId = $made($discount);
    check('[RC1] ★ a discount without behavior, apply_before_tax and badge colours: 201, each the form\'s default', [
        (int) $discount['status'], ApiCall::errorTitle($discount), $stored('#__alfa_discounts', $discountId, $discountColumns),
    ], [201, '', $defaults('discount', $discountColumns)]);

    $tax = $ask('POST', 'v1/alfa/taxes', $named($run . ' tax') + ['value' => 5, 'categories' => [$categoryId], 'state' => 0]);
    $taxId = $made($tax);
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
    $currencyId = $made($currency);
    check('[RC1] ★ a currency without its decimal separator, decimal places and format: 201, each the form\'s default; the thousands separator sent is kept', [
        (int) $currency['status'], ApiCall::errorTitle($currency), $stored('#__alfa_currencies', $currencyId, $currencyColumns),
    ], [201, '', array_replace($defaults('currency', $currencyColumns), ['thousand_separator' => ' '])]);

    $methodColumns = ['color', 'bg_color', 'show_on_product'];
    $payment = $ask('POST', 'v1/alfa/paymentmethods', $named($run . ' payment') + ['state' => 0]);
    $paymentId = $made($payment);
    check('[RC1] ★ a payment method without its colours and show_on_product: 201, each the form\'s default', [
        (int) $payment['status'], ApiCall::errorTitle($payment), $stored('#__alfa_payments', $paymentId, $methodColumns),
    ], [201, '', $defaults('payment', $methodColumns)]);

    $shipmentColumns = ['type', 'color', 'bg_color', 'show_on_product', 'shipping_tax_mode'];
    $shipment = $ask('POST', 'v1/alfa/shipmentmethods', $named($run . ' shipment') + ['state' => 0]);
    $shipmentId = $made($shipment);
    check('[RC1] ★ a shipping method without its type, colours, show_on_product and Shipping tax: 201, each the form\'s default', [
        (int) $shipment['status'], ApiCall::errorTitle($shipment), $stored('#__alfa_shipments', $shipmentId, $shipmentColumns),
    ], [201, '', $defaults('shipment', $shipmentColumns)]);

    $statusColumns = ['color', 'bg_color', 'stock_operation'];
    $status = $ask('POST', 'v1/alfa/orderstatuses', $named($run . ' status') + ['state' => 0]);
    $statusId = $made($status);
    check('[RC1] ★ an order status without its colours and stock_operation: 201, each the form\'s default (the table\'s own stock_operation is not the screen\'s)', [
        (int) $status['status'], ApiCall::errorTitle($status), $stored('#__alfa_orders_statuses', $statusId, $statusColumns),
    ], [201, '', $defaults('orderstatus', $statusColumns)]);

    // [RC2] The discount's value has no default: the form's required rule refuses it, naming it.
    $discounts = $count('#__alfa_discounts');
    $valueless = $ask('POST', 'v1/alfa/discounts', $named($run . ' valueless') + ['categories' => [$categoryId], 'state' => 0]);
    check('[RC2] ★ a discount without its value: 422 at /value (400 before), the sentence naming the field (its label), nothing saved', [
        (int) $valueless['status'], $pointers($valueless), $says(ApiCall::errorTitle($valueless), 'COM_ALFA_FORM_LBL_DISCOUNT_VALUE'), $count('#__alfa_discounts'),
    ], [422, ['/value'], true, $discounts]);

    // [RC3] CurrencyModel::save() tells these two as its screen shows them, a queued error message, before anything is
    // written (so the code the first currency holds is never reached).
    $currencies = $count('#__alfa_currencies');
    $patternless = $ask('POST', 'v1/alfa/currencies', ['format_pattern' => '{symbol}'] + $currencyBody);
    $scaled = $ask('POST', 'v1/alfa/currencies', ['decimal_place' => 12] + $currencyBody);
    $scaledTitle = ApiCall::errorTitle($scaled);
    check('[RC3] ★ a currency whose format has no {number}: 422 at /format_pattern with the model\'s sentence; one of 12 decimal places: 422 at /decimal_place naming 12 and the range; nothing saved', [
        (int) $patternless['status'], $pointers($patternless), $says(ApiCall::errorTitle($patternless), 'COM_ALFA_ERROR_FORMAT_PATTERN'),
        (int) $scaled['status'], $pointers($scaled), str_contains($scaledTitle, '12') && str_contains($scaledTitle, (string) Currency::SCALE_MAX),
        $scaledTitle !== Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', '') && $scaledTitle !== sprintf($english->_('JLIB_APPLICATION_ERROR_SAVE_FAILED'), ''),
        $count('#__alfa_currencies'),
    ], [422, ['/format_pattern'], true, 422, ['/decimal_place'], true, true, $currencies]);

    // [RC6] A table's own check: the currency code is three letters (CurrencyTable::check()).
    $fourLetters = $ask('POST', 'v1/alfa/currencies', ['code' => 'QQQQ'] + $currencyBody);
    check('[RC6] ★ a currency code of four letters: 422 at /code (the table\'s check), nothing saved', [
        (int) $fourLetters['status'], $pointers($fourLetters), $count('#__alfa_currencies'),
    ], [422, ['/code'], $currencies]);

    // [RC5] The form's rules, one error per field at its name.
    $currencies = $count('#__alfa_currencies');
    $numberless = $ask('POST', 'v1/alfa/currencies', array_diff_key($currencyBody, ['number' => true]));
    $bare = $ask('POST', 'v1/alfa/currencies', array_diff_key($currencyBody, ['number' => true, 'name' => true]));
    check('[RC5] ★ a currency without its number: 422 at /number, naming it; without its name and its number: 422 at /name and /number; nothing saved', [
        (int) $numberless['status'], $pointers($numberless), $says(ApiCall::errorTitle($numberless), 'COM_ALFA_FORM_LBL_CURRENCY_NUMBER'),
        (int) $bare['status'], $pointers($bare), $count('#__alfa_currencies'),
    ], [422, ['/number'], true, 422, ['/name', '/number'], $currencies]);

    // [RC4] A media row's type: refused before anything is saved, so no category is made.
    $categories = $count('#__alfa_categories');
    $types = [];

    foreach (['video', ['image'], 'placeholder'] as $index => $type) {
        $asked = $ask('POST', 'v1/alfa/categories', $named($run . ' media ' . $index) + ['parent_id' => 0, 'state' => 0,
            'media' => [['type' => $type, 'path' => MediaHelper::PLACEHOLDER]]]);
        $title = ApiCall::errorTitle($asked);
        $types[] = [(int) $asked['status'], str_starts_with($title, 'media/0/type: '), str_contains($title, 'image') && str_contains($title, 'url'),
            \is_string($type) ? str_contains($title, '"' . $type . '"') : true];
    }

    check('[RC4] ★ media of type "video", a list and "placeholder": 422 at media/0/type naming image and url (and the word sent); no category made', [
        $types, $count('#__alfa_categories'),
    ], [array_fill(0, 3, [422, true, true, true]), $categories]);

    // [RC7] A cost is always written, and read as it is written: 0 is free only where it says 0.
    $methods = $count('#__alfa_shipments');
    $row = ['zip-start' => '0', 'zip-end' => '0', 'weight-max' => 0, 'amount-start' => 0];
    $priced = static fn (array $cells): array => $ask('POST', 'v1/alfa/shipmentmethods', $named($run . ' priced') + ['state' => 0, 'type' => 'standard',
        'shipmentsparams' => ['cost-per-place' => [['places' => [0], 'costs' => [$cells + $row]]]]]);
    $words = Factory::getApplication()->getLanguage();
    $words->load('plg_alfa-shipments_standard', JPATH_ADMINISTRATOR) || $words->load('plg_alfa-shipments_standard', JPATH_PLUGINS . '/alfa-shipments/standard');
    $missing = Text::sprintf('JLIB_FORM_VALIDATE_FIELD_REQUIRED', Text::_('PLG_ALFA_SHIPMENTS_STANDARD_FORM_SHIPMENT_COST'));
    $notNumber = static fn (string $typed): string => Text::sprintf('COM_ALFA_ERROR_DECIMAL_NOT_A_NUMBER', $typed);
    $refused = [
        [[], $missing], [['cost' => ''], $missing], [['cost' => '5,25'], $notNumber('5,25')], [['cost' => 'free'], $notNumber('free')],
        [['cost' => -1], Text::sprintf('COM_ALFA_ERROR_DECIMAL_TOO_SMALL', '-1', '0')], [['cost' => 5, 'weight-max' => '2,5'], $notNumber('2,5')],
    ];
    $told = [];

    foreach ($refused as [$cells, $why]) {
        $asked = $priced($cells);
        $title = ApiCall::errorTitle($asked);
        $told[] = [(int) $asked['status'], str_contains($title, $why) ? $why : $title];
    }

    check('[RC7] ★ a cost left out, empty, with a comma, a word, below zero, and a limit with a comma: 422, each saying why; no method made', [
        $told, $count('#__alfa_shipments'),
    ], [array_map(static fn (array $row): array => [422, $row[1]], $refused), $methods]);
    $kept = [];

    foreach ([0, '5.25'] as $cost) {
        $asked = $priced(['cost' => $cost]);
        $params = json_decode((string) ($stored('#__alfa_shipments', $made($asked), ['params'])['params'] ?? ''), true);
        $kept[] = [(int) $asked['status'], (string) (array_values(array_values((array) ($params['cost-per-place'] ?? []))[0]['costs'] ?? [])[0]['cost'] ?? 'none')];
    }

    check('[RC7] ★ a cost of 0 and one of 5.25: 201, kept as written', $kept, [[201, '0'], [201, '5.25']]);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
}

// [RC9]
check('[RC9] no PHP warning or error in any request', array_values(array_filter(array_merge(...($logs ?: [[]])))), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'RC9');
check('[RC9] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[RC9] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

[$passed, $failed] = tally();
echo "\nrest creates: {$passed} passed, {$failed} failed\n";

exit($failed === 0 ? 0 : 1);

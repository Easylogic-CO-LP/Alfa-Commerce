<?php

/**
 * EVERY EVENT CORE WRITES TO AN ORDER'S HISTORY IS SAID TO STAFF IN THEIR OWN LANGUAGE.
 *
 * Core stores an English summary, the record, and the facts. The History tab says the facts in the reader's language
 * (OrderHistoryHelper::line()); an entry it has no line for is shown as stored, in English, to every reader.
 *
 *   [E1] ★ every call of core and of the shipped plugins that writes an order activity, read from the code: the event
 *        of each is readable (a literal, a constant, or one carried from a literal of the same file). The shipped
 *        plugins are those the package's manifest lists, not another one the shop has; one without its folder, or a
 *        manifest that lists none, stops the suite red.
 *   [E2] ★ every event found so has its line in this suite, and none is listed here that no code writes: a new event
 *        without a sentence turns this red. Each has a label for what happened and for what it happened to, and is one
 *        the History knows as core's (OrderHistoryHelper::EVENTS).
 *   [E3] ★ each event's line, from the facts its writer stores: an amount in the order's currency, a product by the
 *        name the order holds, a status, a method and a document by name or number, an edit by what changed from what
 *        to what.
 *   [E4] ★ each of those lines is made of the reader's language file: with every text of the file marked, the line
 *        starts with the mark, and no stored word is left.
 *   [E5] ★ every fact those entries keep has a label for the Details box.
 *   [E6] ★ every fact a line is said from is named in the files that write its event: no line rests on a fact that no
 *        writer knows.
 *   [E7] ★ a code of core is read in the Details box, and in the table of an edit's changes, by the label the product
 *        has for it: every value core can store of each; an order status, a document's type and who wrote the entry by
 *        name; a fact stored as 1 or 0 as Yes or No. Of every entry here, no fact is shown as its bare code.
 *   [E8] ★ facts core stores as a group are said part by part: the totals, a guest's details, the status of a stock
 *        movement by name with its claim, a change from what to what, a list of plain values joined. A group with no
 *        part that has a label, and one in a group of a group, stay as stored.
 *   [P2] ★ an extension's facts, under names of its own or of core's, read as it stored them: no group is taken
 *        apart, and no word that only an entry of core is read by is used.
 *   [O1] ★ an entry of an earlier version, which lacks a fact a later writer stores, reads from the facts it has (the
 *        price of one as the order's row held it, a product by the order's own name, a refund without its reason), or
 *        keeps its stored words (no name of the product at hand).
 *   [O2] a status the shop no longer has: the name a stock movement kept, else its number; an edit too large to keep
 *        whole, a document that is not there and facts of another shape: the stored words.
 *   [P1] ★ an event of a plugin keeps the words it was stored with, whatever facts it carries; a value it keeps as a
 *        text of its language file is read in the reader's language in the Details box.
 *   [D1] ★ what decides whether a payment or a shipment may be deleted is read from the same entries and did not
 *        change: a payment completed and then cancelled, and a shipment sent and then set back, hold their status
 *        before the edit where OrderEvidence reads it, and the line says the same change by name.
 *   [W1] ★ the entries the real writers gave this run's orders are all said: none is shown in its stored words. Those
 *        of a product added, a product edited and a coupon removed hold the price, the name and the free shipping
 *        their lines are said from.
 *   [T1] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under the
 *        shop's prefix, and no statement of the run named a table outside its prefix (IsolatedRun::refused()).
 *
 * THE RUN. The suite and its REST requests run on tables of their own (harness IsolatedRun; ApiCallWorker adopts the
 * run): every table an order reaches under the run's prefix, the configuration with the shop's rows, the orders empty.
 * The statuses, the methods, the product, the order, its documents and the Super User are rows of the run; the run's
 * drop takes them. Mail is off (MailOff).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/history-lines-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

foreach (['IsolatedRun', 'OwnShop', 'OwnRows', 'OwnStatuses', 'OwnMethods', 'OwnProduct', 'BackgroundTables', 'MailOff', 'ApiCall', 'HistoryLines', 'InstallCompare'] as $harness) {
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/' . $harness . '.php';
}

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderLabels;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ManualDiscountScope;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCoupons;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderEvidence;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderSource;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\StockPolicy;
use Alfa\Component\Alfa\Site\Service\Pricing\CustomPriceAction;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingChargeBasis;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxMode;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun).
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zhistline', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
MailOff::engage();

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    $said = static fn (mixed $value): string => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo "  FAIL  {$what}\n        got  ", $said($got), "\n        want ", $said($want), "\n";
};

echo "The order's History, every event in the reader's language\n", str_repeat('=', 70), "\n";

/** What an event's name looks like: what it happened to, a dot, what happened. */
const EVENT = '/^(?:order|item|payment|shipment|document|stock|downloads|coupon|dispute)\.[a-z_]+$/';

/** The calls that write an order activity. */
const WRITERS = ['logOrderActivity', 'logOrderActivityStrict', 'logAction'];

/**
 * A PHP file's code, without spaces and comments.
 *
 * @return list<array{0: int, 1: string}> Each token's kind (0 = a sign) and its text.
 */
function codeOf(string $file): array
{
    $code = [];

    foreach (token_get_all((string) file_get_contents($file)) as $token) {
        if (!\is_array($token) || !\in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $code[] = \is_array($token) ? [$token[0], $token[1]] : [0, $token];
        }
    }

    return $code;
}

/**
 * The arguments of a call, by their place or by their name.
 *
 * @param list<array{0: int, 1: string}> $code The file's code.
 * @param int $at The call's opening bracket.
 *
 * @return array<int|string, list<array{0: int, 1: string}>>
 */
function argumentsAt(array $code, int $at): array
{
    $arguments = [];
    $place = 0;
    $name = 0;
    $depth = 1;

    for ($i = $at + 1; isset($code[$i]); $i++) {
        $sign = $code[$i][1];
        $depth += match (true) {
            \in_array($sign, ['(', '[', '{'], true) => 1,
            \in_array($sign, [')', ']', '}'], true) => -1,
            default => 0,
        };

        if ($depth === 0) {
            break;
        }

        if ($depth === 1 && $sign === ',') {
            $name = ++$place;
        } elseif ($depth === 1 && $code[$i][0] === T_STRING && ($code[$i + 1][1] ?? '') === ':' && ($arguments[$name] ?? []) === []) {
            $name = $sign;
            $i++;
        } else {
            $arguments[$name][] = $code[$i];
        }
    }

    return $arguments;
}

$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$opening = $census();

// The run's own Super User, who makes the requests as well.
$operator = OwnShop::superUser($db, 'history-lines');
$app->loadIdentity(new User($operator));
$api = ApiCall::signedIn($isolated->db, (string) $app->get('secret'), $operator);
$actor = (string) (new User($operator))->name;
$run = 'HL' . strtoupper(bin2hex(random_bytes(3)));

OwnStatuses::alone($db);
$open = OwnStatuses::make($db, $run . ' open', ['is_initial' => 1]);
$sent = OwnStatuses::make($db, $run . ' sent');
$holding = OwnStatuses::make($db, $run . ' holding', ['stock_operation' => 1]);
$cancelled = OwnStatuses::make($db, $run . ' cancelled', ['is_cancelled' => 1]);
[$payBy, $sendBy] = OwnMethods::engage(
    $db,
    ['type' => 'standard', 'name' => $run . ' bank', 'params' => []],
    ['type' => 'standard', 'name' => $run . ' courier', 'params' => []],
);
$payByCard = OwnMethods::payment(['type' => 'standard', 'name' => $run . ' card', 'params' => []]);
$gone = 2000000000;

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$model = static fn (): OrderModel => $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);

try {
    // ── The run's order ─────────────────────────────────────────────────────
    $product = OwnProduct::make($db, $run);
    $orderId = (int) OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => $run, 'customer_email' => 'test@easylogic.gr', 'customer_is_guest' => 1, 'id_order_status' => $open,
        'id_address_delivery' => 0, 'id_address_invoice' => 0, 'source' => 'admin', 'created_by' => $operator, 'actor_name' => $run,
        'allow_empty' => true, 'lines' => [],
    ])->orderId;
    $api->request('POST', "v1/alfa/orders/{$orderId}/lines", ['id_item' => $product, 'quantity' => 2, 'custom_unit_price_tax_incl' => '12.40'], raw: true);
    $shown = $model()->getItem($orderId);
    $line = (int) $shown->items[0]->id;
    $coat = (string) $shown->items[0]->name;
    $currency = OrderCurrency::of(orderId: $orderId);
    $code = $currency->getCode();
    $money = static fn (string $amount): string => Money::of($amount, $currency)->format();
    $day = static fn (string $at): string => HTMLHelper::_('date', $at, Text::_('DATE_FORMAT_LC5'));
    $document = static fn (string $number): int => OwnRows::insert($db, 'alfa_documents', [
        'doc_type' => 'invoice', 'status' => 1, 'id_order' => $orderId, 'id_currency' => (int) $currency->getId(), 'number_formatted' => $number,
    ]);
    [$first, $second] = [$document($run . '-1'), $document($run . '-2')];
    $invoice = DocumentHelper::typeLabel('invoice');

    /** An entry's line as the History tab says it, its stored words marked. */
    $said = static fn (string $event, array $context, int $entity = 0, ?object $order = null): string => OrderHistoryHelper::line(
        entry: (object) [
            'event' => $event, 'summary' => HistoryLines::STORED, 'context' => (string) json_encode($context), 'entity_id' => $entity,
            'id_employee' => $operator, 'employee_name' => $actor,
        ],
        order: $order ?? $shown,
    );

    // ── The facts each writer stores, and the line they make ────────────────
    $totals = ['totals_before' => ['grand_total_tax_incl' => 24.8], 'totals_after' => ['grand_total_tax_incl' => 49.6]];
    $from = ['id' => $open, 'name' => $run . ' open', 'claim' => 'none'];
    $to = ['id' => $sent, 'name' => $run . ' sent', 'claim' => 'physical'];
    $moved = "Stock for the change from {$run} open to {$run} sent: ";
    $change = static fn (mixed $was, mixed $is): array => ['from' => $was, 'to' => $is];
    $text = static fn (string $key, mixed ...$args): array => ['text' => ['key' => $key, 'args' => $args]];
    $email = ['key' => 'COM_ALFA_ORDER_TASK_STATUS_EMAIL', 'args' => [['status' => $sent]]];
    $hook = ['key' => 'COM_ALFA_ORDER_TASK_STATUS_EVENT', 'args' => [['status' => $sent]]];
    $task = ['task' => 41, 'handler' => 'order.status_email'];
    $customer = [['unit' => 'customer:test@easylogic.gr', 'at' => '2026-12-14 10:00:00']];
    $reached = OrderHistoryHelper::details(['sent' => $customer])[0][1];
    $dispute = ['dispute' => 5, 'payment' => 7, 'state_before' => null, 'state_after' => 'open', 'outcome' => null, 'amount' => '20.00', 'stated_amount' => '20.00',
        'stated_currency' => $code, 'reference' => 'dp_1', 'writer' => 'user:' . $operator];
    $moves = ['amount' => 20.0, 'payment_method' => $run . ' bank', 'transaction_status' => 'completed', 'payment_type' => 'payment', 'transaction_id' => 'tr_1',
        'refund_type' => null, 'refund_reason' => null, 'id_refunded_payment' => null];
    $fact = ['amount' => 20.0, 'payment_method' => $run . ' bank', 'transaction_id' => 'tr_2', 'id_reversed_payment' => null, 'id_refunded_payment' => null, 'id_dispute' => null, 'note' => null];
    $stated = ['provider_amount' => '20.00', 'provider_currency' => $code];
    $provider = ['provider_refund_id' => 're_1'] + $stated;
    $waits = ' No other refund starts on this order until report %s is recorded, reconciled to an existing refund, or resolved as a duplicate or invalid report.';

    // Per event: the stored facts, the line, and the number of what the entry is about.
    /** @var array<string, list<array{0: array<string, mixed>, 1: string, 2?: int}>> $events */
    $events = [
        'order.created' => [
            [['source' => 'storefront', 'initial_status' => $open, 'actor_name' => 'System', 'taken_over' => false], "Order created in the status {$run} open"],
            [['source' => 'admin', 'initial_status' => $open, 'actor_name' => $run, 'taken_over' => true], "Order created in the status {$run} open from a customer's cart that staff took over"],
        ],
        'order.unpaid_exception' => [
            [['status' => $sent], "Order created unpaid in the status {$run} sent, which requires payment"],
            [['status' => $sent, 'balance' => 12.4, 'actor' => 'user:' . $operator], "The order entered the status {$run} sent, which requires payment, with {$money('12.40')} still due"],
        ],
        'order.customer_changed' => [
            [['before' => ['name' => 'Eleni', 'email' => null], 'after' => ['name' => 'Eleni', 'email' => 'test@easylogic.gr']], 'Customer details corrected: Email from None to test@easylogic.gr'],
            [['before' => ['name' => 'Eleni', 'email' => null], 'after' => ['name' => 'Eleni K.', 'email' => 'test@easylogic.gr']], 'Customer details corrected: Name from Eleni to Eleni K.; Email from None to test@easylogic.gr'],
        ],
        'order.edited' => [
            [['note' => $change('', 'Call first')], 'Internal note saved: Call first'],
            [['id_payment_method' => $change((string) $payBy, (string) $payByCard), 'customer_note' => $change('', 'Ring twice'), 'city' => $change('Volos', 'Larisa')],
                "Order edited: Payment method from {$run} bank to {$run} card; Customer note; City"],
            [['id_shipment_method' => $change(0, $sendBy), 'id_address_delivery' => $change(3, 4)], "Order edited: Shipping method from None to {$run} courier; Delivery address"],
        ],
        'order.status_changed' => [[['old_status' => $open, 'new_status' => $sent, 'actor' => 'user:' . $operator, 'note' => 'Packed', 'note_to_customer' => 'On its way', 'customer_emailed' => true],
            "Status changed from {$run} open to {$run} sent by {$actor}: Packed Note to the customer: On its way The customer is e-mailed about it."]],
        'order.transition_refused' => [[
            ['from' => $open, 'to' => $sent, 'persisted' => $open, 'reason' => NotificationText::pack(NotificationText::of('COM_ALFA_REFUSE_STATUS_LOG')), 'actor' => 'user:' . $operator],
            "Status change from {$run} open to {$run} sent by {$actor} refused: " . Text::_('COM_ALFA_REFUSE_STATUS_LOG') . '.',
        ]],
        'order.status_followup_failed' => [[['from' => $open, 'to' => $sent, 'persisted' => $sent] + $text('COM_ALFA_ORDER_HISTORY_STATUS_FOLLOWUP_FAILED', ['status' => $sent]),
            "The order entered the status {$run} sent, but the work that follows the change failed. The reason is in the orders log."]],
        'order.stock_failed' => [[
            ['from' => $open, 'to' => $sent, 'error' => NotificationText::pack(NotificationText::of('COM_ALFA_INVENTORY_FAILED_DATABASE')), 'refused' => true, 'staff_decides' => false],
            "Stock was not moved for the change from {$run} open to {$run} sent: " . Text::_('COM_ALFA_INVENTORY_FAILED_DATABASE')
            . ' If a stock identity can still be recorded for the product on the Inventory audit page, the movement is queued again once it is.',
        ]],
        'order.email_sent' => [[$task + ['sent' => $customer] + $text('COM_ALFA_ORDER_TASK_EMAIL_SENT', $email, 41, ['recipients' => $customer]), "Sent the e-mail for the status {$run} sent to {$reached}."]],
        'order.email_resent' => [[$task + $text('COM_ALFA_ORDER_TASK_EMAIL_AGAIN_NOTE', $email, 41, 'On request') + ['note_to_customer' => 'On request'],
            "Staff sent the e-mail for the status {$run} sent again, with the note: On request (task #41)."]],
        'order.email_failed' => [[$task + ['reason' => 'as written'] + $text('COM_ALFA_ORDER_TASK_FAILED_FOR', $email, 41, 'test@easylogic.gr'),
            "Task #41 (the e-mail for the status {$run} sent) failed for test@easylogic.gr. Staff decide in Background."]],
        'order.email_held' => [[$task + $text('COM_ALFA_ORDER_TASK_HELD', $email, 41), "Task #41 (the e-mail for the status {$run} sent) is held: its outcome is unknown. Staff decide in Background."]],
        'order.email_skipped' => [[$task + ['skipped' => 'Maria'] + $text('COM_ALFA_ORDER_TASK_EMAIL_SKIPPED', $email, 41, 'Maria'),
            "Did not send the e-mail for the status {$run} sent to Maria: the account can no longer log in to the administrator, so it is not sent the order's details."]],
        'order.hook_failed' => [[$task + $text('COM_ALFA_ORDER_TASK_FAILED_NO_REASON', $hook, 41), "Task #41 (the plugin reactions to the status {$run} sent) failed. Staff decide in Background."]],
        'order.hook_held' => [[$task + $text('COM_ALFA_ORDER_TASK_INTERRUPTED', $hook, 41),
            "Task #41 (the plugin reactions to the status {$run} sent) is held: its run stopped before its outcome was recorded. Staff decide in Background."]],
        'order.hook_rerun' => [[$task + ['new_task' => 42] + $text('COM_ALFA_ORDER_TASK_RUN_AGAIN', $hook, 41, 42), "Task #41 (the plugin reactions to the status {$run} sent) was run again as task #42."]],
        'order.task_resolved' => [[$task + ['reason' => 'Sent by phone'] + $text('COM_ALFA_ORDER_TASK_RESOLVED', $email, 41, 'Sent by phone'),
            "Task #41 (the e-mail for the status {$run} sent) was marked resolved: Sent by phone"]],
        'order.automation_superseded' => [[$task + $text('COM_ALFA_ORDER_TASK_SUPERSEDED', ['key' => 'COM_ALFA_ORDER_TASK_PAYMENT_AUTOMATION', 'args' => [7]], 41, ['status' => $open]),
            "The automatic status change after payment #7 was not made: the order, or the payment or shipment it follows, had changed before it could run, and the order stays at {$run} open (task #41)."]],

        'item.added' => [
            [['id_item' => $product, 'id_combination' => null, 'name' => 'As stored', 'quantity' => 2, 'unit' => '12.40', 'unit_price_tax_incl' => 12.4, 'unit_price_tax_excl' => 10.0, 'custom_unit_price_tax_incl' => 12.4,
                'manual_discount_percent' => 0, 'manual_discount_scope' => null, 'tax_rate' => 24.0, 'price_command' => 'set', 'reconfigured' => false] + $totals, "Product added: {$coat} x2 at {$money('12.40')} each", $line],
            [['name' => 'Thread', 'quantity' => 1000, 'unit' => '0.125', 'unit_price_tax_incl' => 0.125], 'Product added: Thread x1000 at ' . $currency->formatStored('0.125', auto: true) . ' each', $gone],
        ],
        'item.edited' => [
            [['quantity' => $change(2, 3), 'unit_price_tax_incl' => $change('10.00', '9.00'), 'unit_price_tax_excl' => $change('8.06', '7.26'), 'total_price_tax_incl' => $change('20.00', '27.00'),
                'custom_unit_price_tax_incl' => $change(null, '10.125'), 'manual_discount_percent' => $change('0', '10.00'), 'manual_discount_scope' => $change('exclude_custom_price', 'apply_to_custom_price'),
                'product' => 'As stored', 'price_command' => 'set', 'reconfigured' => false] + $totals,
                "Product {$coat} edited: Quantity from 2 to 3; Product total with tax from {$money('20.00')} to {$money('27.00')}; Custom unit price with tax from None to "
                . $currency->formatStored('10.125', auto: true) . '; Manual discount (%) from 0% to 10%; Manual discount on the custom price from No to Yes', $line],
            [['id_combination' => $change(4, 5), 'tax_rate' => $change('24.000', '13.000'), 'product' => 'Hat', 'price_command' => 'clear', 'reconfigured' => true] + $totals,
                'Product Hat edited: Tax rate from 24% to 13%; Options changed; Price calculated again', $gone],
        ],
        'item.deleted' => [[['id_item' => $product, 'name' => 'Hat', 'quantity' => 3, 'unit' => '12.00', 'unit_price_tax_incl' => 12.0, 'unit_price_tax_excl' => 9.68, 'tax_rate' => 24.0, 'stock_restored' => true] + $totals,
            "Product removed: Hat x3 at {$money('12.00')} each. Its stock was put back.", $gone]],

        'coupon.added' => [
            [['code' => 'SPRING', 'name' => 'Spring', 'discount_class' => 'order', 'value_tax_incl' => '5.00', 'value_tax_excl' => '4.03', 'free_shipping' => false, 'replaces' => null] + $totals, "Coupon SPRING added: {$money('5.00')} off"],
            [['code' => 'POST', 'name' => 'Post', 'discount_class' => 'shipping', 'value_tax_incl' => '0.00', 'value_tax_excl' => '0.00', 'free_shipping' => true, 'replaces' => null] + $totals, 'Coupon POST added: free shipping'],
        ],
        'coupon.edited' => [[['code' => 'SUMMER', 'name' => 'Summer', 'discount_class' => 'order', 'value_tax_incl' => '6.00', 'value_tax_excl' => '4.84', 'free_shipping' => true, 'replaces' => 'SPRING'] + $totals,
            "Coupon SUMMER added in place of SPRING: {$money('6.00')} off; free shipping"]],
        'coupon.deleted' => [[['code' => 'SUMMER', 'name' => 'Summer', 'discount_class' => 'order', 'value_tax_incl' => '6.00', 'value_tax_excl' => '4.84', 'free_shipping' => false] + $totals,
            "Coupon SUMMER removed, with what it gave: {$money('6.00')} off"]],

        'document.issued' => [[['id_document' => $first, 'doc_type' => 'invoice', 'number' => $run . '-1'], "{$invoice} {$run}-1 issued"]],
        'document.voided' => [[['id_document' => $first, 'reason' => 'Wrong buyer'], "{$invoice} {$run}-1 voided: Wrong buyer"]],
        'document.replaced' => [[['id_document' => $second, 'replaces' => $first, 'strategy' => 'void_and_replace', 'reason' => 'Wrong buyer', 'previewed' => false], "{$invoice} {$run}-1 replaced by {$run}-2: Wrong buyer"]],
        'document.credit_charges' => [[['id_document' => $second, 'number' => $run . '-2', 'id_corrects' => $first, 'corrected' => $run . '-1', 'currency' => $code, 'scale' => 2, 'entries' => [], 'shipping_discounts' => []],
            "Shipping and fee choices on {$run}-2 (corrects {$run}-1)"]],

        'downloads.granted' => [[['count' => 2], 'Downloads granted: 2']],
        'downloads.revoked' => [[['count' => 2], 'Downloads revoked: 2']],
        'downloads.reconciled' => [
            [['line' => $line, 'count' => 1], "Downloads of {$coat} reduced or revoked after a change to it: 1"],
            [['line' => $gone, 'count' => 1], 'Downloads of a product no longer in the order reduced or revoked after a change to it: 1'],
        ],
        'stock.deducted' => [[['old_status' => $from, 'new_status' => $to, 'deducted_quantity' => 2, 'lines' => [$line]], $moved . '2 deducted']],
        'stock.restored' => [[['old_status' => $from, 'new_status' => $to, 'restored_quantity' => 2, 'released_quantity' => 1.5], $moved . '2 put back, 1.5 released from hold']],
        'stock.reserved' => [[['old_status' => $from, 'new_status' => $to], $moved . 'held for the order, not deducted']],
        'stock.reconciled' => [
            [['status' => $to, 'deducted_quantity' => 2, 'lines' => [$line]], "Stock matched to the status {$run} sent: 2 deducted"],
            [['status' => $from, 'restored_quantity' => 2, 'released_quantity' => 0], "Stock matched to the status {$run} open: 2 put back, 0 released from hold"],
        ],

        'payment.added' => [[$moves, "Payment added: {$money('20.00')} ({$run} bank)", 7]],
        'payment.refunded' => [[['payment_type' => 'refund', 'transaction_status' => 'refunded', 'id_refunded_payment' => 7] + $moves, "Refunded: {$money('20.00')} ({$run} bank)", 8]],
        'payment.refund_reserved' => [[['payment_type' => 'refund', 'transaction_status' => 'pending', 'id_refunded_payment' => 7] + $moves, "Refund reserved, not completed yet: {$money('20.00')} ({$run} bank)", 8]],
        'payment.deleted' => [[$moves, "Payment deleted: {$money('20.00')} ({$run} bank)", 7]],
        'payment.charged_back' => [[['id_refunded_payment' => 7, 'id_dispute' => 5] + $fact, "Charged back: {$money('20.00')} ({$run} bank), payment #7", 9]],
        'payment.refund_reversed' => [[['id_reversed_payment' => 8] + $fact, "Refund reversed: {$money('20.00')} ({$run} bank), refund #8", 9]],
        'payment.chargeback_reversed' => [[['id_reversed_payment' => 9, 'id_dispute' => 5] + $fact, "Chargeback reversed: {$money('20.00')} ({$run} bank), chargeback #9", 10]],
        'payment.edited' => [
            [['amount' => $change('20.00000000', '25.00'), 'transaction_status' => $change('completed', 'cancelled'), 'id_payment_method' => $change($payBy, $payByCard), 'payment_method' => $change($run . ' bank', $run . ' card')],
                "Payment #7 edited: Amount from {$money('20.00')} to {$money('25.00')}; Payment state from Completed to Cancelled; Payment method from {$run} bank to {$run} card", 7],
            [['payment_type' => $change('payment', 'refund'), 'refund_type' => $change(null, 'partial'), 'id_document' => $change(null, $first), 'processed_at' => $change(null, '2026-12-14 10:00:00'), 'transaction_id' => $change('tr_1', '')],
                'Payment #7 edited: Payment type from Payment to Refund; Refund type from None to ' . OrderLabels::refundType(type: 'partial') . "; Document from None to {$invoice} {$run}-1; Processed at from None to "
                . $day('2026-12-14 10:00:00') . '; Transaction ID from tr_1 to None', 7],
        ],
        'payment.callback_rejected' => [[['attempt' => 7, 'gateway' => 'standard', 'reference' => 'tr_1'],
            AlfaPluginHelper::get()->storedName('alfa-payments', 'standard') . ' sent an update for payment attempt #7, which staff had moved to Standard. It was rejected and nothing changed (provider reference tr_1).', 7]],
        'payment.refund_reevaluated' => [[['id_payment' => 7, 'id_refund' => 8, 'refund_status' => 'cancelled', 'refunds_standing' => '0.00', 'payment_amount' => '20.00', 'changes' => ['transaction_status' => $change('refunded', 'completed')]],
            "Payment #7 set back from refunded to completed: refund #8 is Cancelled now, and the refunds that stand ({$money('0.00')}) no longer cover the payment ({$money('20.00')}). What the refund set off earlier was not reversed."]],
        'payment.refund_unreconciled' => [
            [['id_refund' => 8, 'id_payment' => 7, 'refused' => NotificationText::pack(NotificationText::of('COM_ALFA_REFUSE_REFUND_KEPT_BOOKS'))] + $provider,
                "Refund #8: the provider settled {$money('20.00')} (re_1), which is not in the books: it is more than the payment or its order has left to refund." . sprintf($waits, 'reservation:8')],
            [['id_refund' => 8, 'id_payment' => 7, 'held' => true, 'staff_decides' => true, 'provider_refund_id' => null, 'refused' => NotificationText::pack(NotificationText::of('COM_ALFA_REFUSE_REFUND_KEPT_OTHER_AMOUNT', 6))] + $provider,
                "Refund #8: the provider holds {$money('20.00')} (" . Text::_('COM_ALFA_NOTIFY_NO_PROVIDER_ID') . '), which is not in the books: it came without a provider refund ID, at another amount than refund #6.' . sprintf($waits, 'reservation:8')],
        ],
        'payment.refund_word_added' => [
            [['id_refund' => 8, 'id_payment' => 7, 'kind' => 'settled'] + $provider, "Refund #8, which waits for staff: the provider settled {$money('20.00')} (re_1)." . sprintf($waits, 'reservation:8')],
            [['id_refund' => 8, 'id_payment' => 7, 'kind' => 'pending', 'again' => true, 'provider_currency' => 'XTS'] + $provider,
                'Refund #8, which waits for staff: the provider holds 20.00 XTS again (re_1), and this is its latest word.' . sprintf($waits, 'reservation:8')],
        ],
        'payment.refund_identified' => [[['id_refund' => 8, 'id_payment' => 7, 'provider_refund_id' => 're_1', 'request_key' => 'rk-1'], 'Refund #8: the provider gave its refund ID, re_1 (refund request rk-1)']],
        'payment.refund_beyond_decision' => [
            [['id_payment' => 7, 'id_refund' => 8, 'request_key' => 'rk-1', 'booked' => 1] + $provider,
                "Payment #7: the provider refunded {$money('20.00')} under refund request rk-1 (provider refund re_1), beyond what was decided and reserved for it; booked as refund #8."],
            [['id_payment' => 7, 'id_refund' => 8, 'request_key' => 'rk-1', 'booked' => 0, 'provider_refund_id' => ''] + $provider,
                "Payment #7: the provider refunded {$money('20.00')} under refund request rk-1, beyond what was decided and reserved for it; the books refused it: row #8 keeps it and holds the refund block until its report reservation:8 goes through the way out."],
        ],
        'payment.refund_unbooked_reported' => [[['id_payment' => 7, 'report_id' => 'report-1', 'amount_known' => 1] + $provider,
            "Payment #7: the provider reports a refund of {$money('20.00')} (re_1) that is not in the books." . sprintf($waits, 'report-1')]],
        'payment.refund_attempt_failed' => [
            [['id_refund' => 8, 'id_payment' => 7, 'provider_refund_id' => 're_1', 'request_key' => 'rk-1', 'reason' => ''], "Refund #8: the provider's refund re_1 failed. The amount stays reserved for the next try, refund request rk-1."],
            [['id_refund' => 8, 'id_payment' => 7, 'provider_refund_id' => 're_1', 'request_key' => 'rk-1', 'reason' => 'Account closed.'],
                "Refund #8: the provider's refund re_1 failed: Account closed. The amount stays reserved for the next try, refund request rk-1."],
        ],
        'payment.refund_report_reconciled' => [[['id_payment' => 7, 'payment_method' => $run . ' bank', 'reference' => 're_1', 'id_refund' => 8, 'reason' => 'The same refund'] + $stated,
            "Refund re_1 ({$money('20.00')}) reported by the payment provider, resolved as refund #8, already in the books: The same refund"]],
        'payment.refund_report_dismissed' => [[['id_payment' => 7, 'payment_method' => $run . ' bank', 'reference' => 're_1', 'id_refund' => null, 'reason' => 'Sent twice'] + $stated,
            "Refund re_1 ({$money('20.00')}) reported by the payment provider, resolved as a duplicate or invalid report: Sent twice"]],

        'shipment.added' => [[
            ['shipping_cost_tax_incl' => 3.0, 'shipping_cost_tax_excl' => 2.42, 'shipping_tax_rate' => '24', 'shipping_charge_basis' => 'tax_included', 'shipping_tax_chain' => '', 'shipping_tax_mode' => '', 'shipping_tax_parts' => '',
                'shipment_method_name' => $run . ' courier', 'tracking_number' => '', 'assigned_items' => [$line => 2]],
            "Shipment added: {$money('3.00')} ({$run} courier): {$coat} x2", 11,
        ]],
        'shipment.deleted' => [[['shipping_cost_tax_incl' => 3.0, 'shipment_method_name' => $run . ' courier', 'id_shipment_method' => $sendBy, 'tracking_number' => ''], "Shipment deleted: {$money('3.00')} ({$run} courier)", 11]],
        'shipment.edited' => [
            [['shipping_cost_tax_incl' => $change('3.00000000', '4.00'), 'shipping_cost_tax_excl' => $change('2.42', '3.23'), 'shipping_tax_rate' => $change('24', '24.000'), 'status' => $change('pending', 'shipped'),
                'shipped' => $change(null, '2026-12-14 10:00:00'), 'tracking_number' => $change(null, 'T1'), 'assigned_items' => ['from' => [$line => 1], 'to' => [$line => 2]]],
                "Shipment #11 edited: Shipping cost with tax from {$money('3.00')} to {$money('4.00')}; Status from Pending to Shipped; Shipped from None to " . $day('2026-12-14 10:00:00')
                . "; Tracking number from None to T1; Products in the shipment from {$coat} x1 to {$coat} x2", 11],
            [['id_shipment_method' => $change($gone, $sendBy), 'weight' => $change('1.500', '2.000')], "Shipment #11 edited: Shipping method from #{$gone} to {$run} courier; Weight from 1.5 to 2", 11],
        ],

        'dispute.recorded' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_RECORDED', 5, 7, ['key' => 'COM_ALFA_DISPUTE_STATE_OPEN', 'args' => []], $money('20.00')),
            "Dispute #5 recorded by hand on payment #7: " . Text::_('COM_ALFA_DISPUTE_STATE_OPEN') . ", {$money('20.00')}"]],
        'dispute.reported' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_REPORTED', 5, $run . ' card', 7, ['key' => 'COM_ALFA_DISPUTE_STATE_OPEN', 'args' => []], $money('20.00')),
            "Dispute #5 reported by {$run} card on payment #7: " . Text::_('COM_ALFA_DISPUTE_STATE_OPEN') . ", {$money('20.00')}"]],
        'dispute.changed' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_CHANGED', 5, ['key' => 'COM_ALFA_DISPUTE_FACT_AMOUNT', 'args' => []], '20.00', '25.00'), 'Dispute #5: the amount changed from 20.00 to 25.00']],
        'dispute.evidence_sent' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_EVIDENCE_SENT', 5), 'Dispute #5: evidence sent']],
        'dispute.won' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_WON', 5), 'Dispute #5 won']],
        'dispute.lost' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_LOST', 5), 'Dispute #5 lost']],
        'dispute.closed' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_CLOSED', 5, ['key' => 'COM_ALFA_DISPUTE_CLOSED_IN_ERROR', 'args' => []]), 'Dispute #5 closed: recorded in error']],
        'dispute.reopened' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_REOPENED', 5, 2), 'Dispute #5 opened again: round 2']],
        'dispute.waits' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_WAITS', 5, ['key' => 'COM_ALFA_DISPUTE_WAITS_AMOUNT_UNKNOWN', 'args' => []]), 'Dispute #5 waits for staff: the amount in the order\'s currency']],
        'dispute.joined' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_JOINED', 5, 6), 'Dispute #5 is the same case as dispute #6']],
        'dispute.separate' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_SEPARATE', 5, '#6'), 'Dispute #5 is a different case from dispute #6']],
        'dispute.noted' => [[$dispute + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_NOTED', 5, 'Bank called'), 'Dispute #5: Bank called']],
    ];

    // ── E1, E2 ──────────────────────────────────────────────────────────────
    echo "E1, E2 the events the code writes\n";
    $base = JPATH_ADMINISTRATOR . '/components/com_alfa';
    $roots = [
        $base . '/src', JPATH_SITE . '/components/com_alfa/src', JPATH_ROOT . '/api/components/com_alfa/src',
        ...InstallCompare::ownFolders(root: JPATH_ROOT, repository: false, kind: 'plugins'),
    ];
    $files = [];

    foreach ($roots as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = substr((string) $file, \strlen(JPATH_ROOT) + 1);
            }
        }
    }

    // A writer is a file that calls one of WRITERS, or whose class hands its event to the one it extends. Only a file
    // whose text names one is read as code, one at a time: the code of all of them does not fit a suite's memory.
    $naming = static fn (string $pattern): array => array_filter($files, static fn (string $name): bool => preg_match($pattern, (string) file_get_contents(JPATH_ROOT . '/' . $name)) === 1);
    $calls = [];
    $parents = [];

    foreach ($naming('/\b(?:' . implode('|', WRITERS) . ')\s*\(/') as $name) {
        $code = codeOf(JPATH_ROOT . '/' . $name);

        foreach ($code as $at => [$kind, $word]) {
            if ($kind === T_STRING && \in_array($word, WRITERS, true) && ($code[$at + 1][1] ?? '') === '(' && ($code[$at - 1][1] ?? '') !== 'function') {
                $calls[$name][] = argumentsAt(code: $code, at: $at + 1);
                $parents[basename($name, '.php')] = true;
            }
        }
    }

    $family = $calls;

    foreach ($naming('/\bextends\s+[\w\\\\]*\b(?:' . implode('|', array_keys($parents)) . ')\b/') as $name) {
        $code = codeOf(JPATH_ROOT . '/' . $name);

        foreach ($code as $at => [$kind, $word]) {
            if ($kind === T_EXTENDS && isset($parents[ltrim(strrchr('\\' . $code[$at + 1][1], '\\') ?: '', '\\')])) {
                $family[$name] ??= [];
            }
        }
    }

    $written = [];
    $writtenIn = [];
    $unread = [];

    foreach (array_keys($family) as $name) {
        $code = codeOf(JPATH_ROOT . '/' . $name);
        $constants = [];
        $literals = [];

        foreach ($code as $at => [$kind, $word]) {
            $value = $kind === T_CONSTANT_ENCAPSED_STRING ? substr($word, 1, -1) : '';

            if ($value === '') {
                continue;
            }

            // The name of a piece of work and a page's own state are no events.
            $constant = ($code[$at - 1][1] ?? '') === '=' ? (string) ($code[$at - 2][1] ?? '') : '';

            if (preg_match(EVENT, $value) === 1 && !\in_array($constant, ['NAME', 'SEQUENCE'], true) && !\in_array($code[$at - 2][1] ?? '', ['getState', 'setState'], true)) {
                $literals[] = $value;
            }

            if (preg_match('/^[A-Z_]+$/', $constant) === 1) {
                $constants[$constant] = $value;
            }

            // An event put together from two words cannot be read; the one there is, 'dispute.' and the state a bank's
            // decision leaves, has its whole names in the same file, where the action log says them.
            if ($value !== 'dispute.' && preg_match(EVENT, $value . 'x') === 1 && str_ends_with($value, '.')) {
                $unread[] = $name . ': ' . $value;
            }
        }

        array_push($written, ...$literals);

        foreach ($literals as $event) {
            $writtenIn[$event][] = $name;
        }

        foreach ($calls[$name] ?? [] as $arguments) {
            $event = $arguments['event'] ?? $arguments[$name === 'administrator/components/com_alfa/src/Service/Document/DocumentIssuer.php' ? 'event' : 1] ?? [];
            $words = array_column($event, 1);
            $literal = array_filter($words, static fn (string $word): bool => preg_match(EVENT, substr($word, 1, -1)) === 1);
            $constant = array_filter($words, static fn (string $word): bool => preg_match(EVENT, $constants[$word] ?? '') === 1);
            // Carried to the call by a variable: the file's own literals hold it.
            $carried = str_starts_with($words[0] ?? '', '$') && !\in_array('.', $words, true) && ($literals !== [] || str_contains($name, '/OrderModel.php'));

            if ($literal === [] && $constant === [] && !$carried) {
                $unread[] = $name . ': ' . implode(' ', $words);
            }
        }
    }

    $written = array_values(array_unique($written));
    sort($written);
    $listed = array_keys($events);
    sort($listed);
    $found = array_sum(array_map(\count(...), $calls));
    $check('[E1] ★ the event of every call that writes an order activity is read (' . $found . ' calls in ' . \count($calls) . ' files)', [$unread, $found > 40], [[], true]);
    $check('[E2] ★ each of the ' . \count($written) . ' events the code writes has its line here', array_values(array_diff($written, $listed)), []);
    $check('[E2] ★ and no event is listed here that no code writes', array_values(array_diff($listed, $written)), []);
    $unnamed = array_values(array_filter($listed, static function (string $event): bool {
        [$about, $what] = explode('.', $event, 2);

        return OrderLabels::historyEntity($about) === $about || OrderLabels::historyAction($what) === $what;
    }));
    $check('[E2] ★ each has a label for what happened and for what it happened to', $unnamed, []);
    $known = array_merge(...array_map(
        static fn (string $about, array $what): array => array_map(static fn (string $one): string => $about . '.' . $one, $what),
        array_keys(OrderHistoryHelper::EVENTS),
        OrderHistoryHelper::EVENTS,
    ));
    sort($known);
    $check('[E2] ★ and the History knows them, and no other, as core\'s', $known, $written);

    // ── E3 ──────────────────────────────────────────────────────────────────
    echo "E3 the line of each event\n";

    foreach ($events as $event => $cases) {
        $check('[E3] ★ ' . $event, array_map(static fn (array $case): string => $said($event, $case[0], $case[2] ?? 0), $cases), array_column($cases, 1));
    }

    // ── E4 ──────────────────────────────────────────────────────────────────
    echo "E4 the reader's own language\n";
    $was = $app->getLanguage();
    $marked = clone $was;
    $strings = new ReflectionProperty(Language::class, 'strings');
    $strings->setValue($marked, array_map(static fn (string $word): string => '¤' . $word, $strings->getValue($was)));
    $app->loadLanguage($marked);
    Factory::$language = $marked;

    try {
        $foreign = [];

        foreach ($events as $event => $cases) {
            foreach ($cases as $case) {
                $read = $said($event, $case[0], $case[2] ?? 0);

                if (!str_starts_with($read, '¤') || str_contains($read, HistoryLines::STORED)) {
                    $foreign[] = $event . ': ' . $read;
                }
            }
        }
    } finally {
        $app->loadLanguage($was);
        Factory::$language = $was;
    }

    $check('[E4] ★ every line is made of the reader\'s language file, and none is in its stored words', $foreign, []);

    // ── E5 ──────────────────────────────────────────────────────────────────
    $unlabelled = [];

    foreach ($events as $event => $cases) {
        // A credit's shipping and fee choices have a table of their own in the box.
        foreach ($event === 'document.credit_charges' ? [] : $cases as $case) {
            foreach (array_keys($case[0]) as $field) {
                if (!\in_array($field, ['text', 'handler', 'email', 'city'], true) && !\in_array($field, OrderHistoryHelper::FIELDS, true)) {
                    $unlabelled[$field][$event] = true;
                }
            }
        }
    }

    $check('[E5] ★ every fact the entries keep has a label for the Details box (a customer\'s field the one the shop gave it)', [
        array_map(array_keys(...), $unlabelled),
        array_values(array_filter(OrderHistoryHelper::FIELDS, static fn (string $field): bool => !$was->hasKey('COM_ALFA_ORDER_HISTORY_FIELD_' . strtoupper($field)))),
    ], [[], []]);

    // ── E7 ──────────────────────────────────────────────────────────────────
    echo "E7 the codes of the Details box\n";
    $constantsOf = static fn (string $class, string $pattern): array => array_values(array_filter(
        (new ReflectionClass($class))->getConstants(),
        static fn (string $name): bool => preg_match($pattern, $name) === 1,
        ARRAY_FILTER_USE_KEY,
    ));
    $valuesOf = static fn (array $cases): array => array_column($cases, 'value');
    $payments = $constantsOf(PaymentLedger::class, '/^STATUS_/');
    $parcels = $constantsOf(ShipmentLedger::class, '/^STATUS_/');
    $storable = [
        'claim' => $constantsOf(StockPolicy::class, '/^CLAIM_/'),
        'discount_class' => array_map(
            static fn (SimpleXMLElement $option): string => (string) $option['value'],
            simplexml_load_file(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/cartrule.xml')->xpath('//field[@name="discount_class"]/option'),
        ),
        'kind' => [PaymentLedger::REPORT_STATUS_SETTLED, PaymentLedger::REPORT_STATUS_PENDING, PaymentLedger::STATUS_FAILED, PaymentLedger::STATUS_CANCELLED],
        'manual_discount_scope' => $valuesOf(ManualDiscountScope::cases()),
        'outcome' => [DisputeLedger::STATE_WON, DisputeLedger::STATE_LOST],
        'payment_type' => $constantsOf(PaymentLedger::class, '/^TYPE_/'),
        'price_command' => array_map(static fn (CustomPriceAction $one): string => strtolower($one->name), CustomPriceAction::cases()),
        'refund_status' => $payments,
        'refund_type' => [PaymentLedger::REFUND_FULL, PaymentLedger::REFUND_PARTIAL],
        'resolution' => [PaymentLedger::REPORT_RECORDED, PaymentLedger::REPORT_RECONCILED, PaymentLedger::REPORT_DISMISSED],
        'shipping_charge_basis' => $valuesOf(ShippingChargeBasis::cases()),
        'shipping_tax_mode' => $valuesOf(ShippingTaxMode::cases()),
        'source' => [...OrderSource::CORE, OrderSource::API],
        'state_after' => DisputeLedger::STATES,
        'state_before' => DisputeLedger::STATES,
        'status' => [...$payments, ...$parcels],
        'strategy' => ['void_and_replace'],
        'transaction_status' => $payments,
    ];
    $bare = [];

    foreach ($storable as $field => $codes) {
        foreach ($codes as $one) {
            if (OrderHistoryHelper::fieldValue(name: $field, value: $one, event: 'payment.edited') === $one) {
                $bare[$field][] = $one;
            }
        }
    }

    $check('[E7] ★ every code core can store has its label (' . \count(array_merge(...array_values($storable))) . ' codes of ' . \count($storable) . ' facts)', $bare, []);

    $coded = [];

    foreach ($events as $event => $cases) {
        foreach ($cases as $case) {
            foreach ($case[0] as $field => $value) {
                $one = \is_array($value) && \array_key_exists('to', $value) ? $value['to'] : $value;

                if (\is_string($one) && preg_match('/^[a-z]+(_[a-z]+)*$/', $one) === 1 && OrderHistoryHelper::fieldValue(name: $field, value: $one, event: $event) === $one) {
                    $coded[] = $event . ': ' . $field . ' ' . $one;
                }
            }
        }
    }

    $check('[E7] ★ no fact of the entries here is shown as a bare code', $coded, []);
    $box = static fn (string $event, array $context): array => array_column(OrderHistoryHelper::details(context: $context, event: $event), 1);
    $check('[E7] ★ a coupon\'s discount in the words of the discount rules, a price change in those of the product\'s form: today\'s price where the product is new', [
        $box('coupon.added', ['discount_class' => 'product']), $box('coupon.added', ['discount_class' => 'order']), $box('coupon.deleted', ['discount_class' => 'shipping']),
        $box('item.added', ['price_command' => 'leave']), $box('item.edited', ['price_command' => 'leave']), $box('item.edited', ['price_command' => 'set']),
    ], [
        ['Line items (the matching items)'], ['Order subtotal'], ['Shipping cost'],
        ["Today's price"], ["Leave unchanged: keep this line's own prices"], ['Set a custom unit price'],
    ]);
    $check('[E7] ★ an order\'s status, the document\'s type and who wrote it by name, a 1 or a 0 as Yes or No, the names of details not kept by their labels', [
        $box('order.transition_refused', ['from' => $open, 'to' => $sent, 'persisted' => $open, 'actor' => 'user:' . $operator]),
        $box('document.issued', ['doc_type' => 'invoice']), $box('dispute.recorded', ['writer' => 'user:' . $operator]),
        $box('payment.refund_beyond_decision', ['booked' => 0]), $box('payment.refund_unreconciled', ['held' => 1]),
        $box('item.edited', ['keys' => ['quantity', 'tax_rate']]),
    ], [
        [$run . ' open', $run . ' sent', $run . ' open', $actor], [$invoice], [$actor], ['No'], ['Yes'], ['Quantity; Tax rate'],
    ]);
    $check('[E7] ★ where an order was placed from, a client\'s own name for it as stored; the provider\'s word, the carrier\'s charge and how staff resolved a report', [
        $box('order.created', ['source' => 'storefront']), $box('order.created', ['source' => 'admin']), $box('order.created', ['source' => 'renewal']),
        $box('order.created', ['source' => 'api']), $box('order.created', ['source' => 'base']),
        $box('payment.refund_word_added', ['kind' => 'settled']), $box('shipment.added', ['shipping_charge_basis' => 'carrier_stated']),
        $box('payment.refund_unreconciled', ['resolution' => PaymentLedger::REPORT_RECORDED]), $box('payment.refund_unreconciled', ['resolution' => PaymentLedger::REPORT_RECONCILED]),
        $box('payment.refund_unreconciled', ['resolution' => PaymentLedger::REPORT_DISMISSED]),
    ], [['Storefront'], ['Administrator'], ['Renewal'], ['REST API'], ['base'], ['Settled'], ["The carrier's price"], ['Recorded'], ['Reconciled'], ['Duplicate or invalid report']]);

    // ── E8, P2 ──────────────────────────────────────────────────────────────
    echo "E8, P2 the facts stored as a group, and those of an extension\n";
    $check('[E8] ★ a group part by part: the totals, a guest\'s details, a change, a status with its claim, a list', [
        $box('item.edited', ['totals_before' => ['grand_total_tax_incl' => 37.2, 'grand_total_tax_excl' => 30]]),
        $box('order.customer_changed', ['before' => ['name' => 'Eleni', 'email' => null]]),
        $box('payment.refund_reevaluated', ['changes' => ['transaction_status' => $change('refunded', 'completed')]]),
        $box('stock.deducted', ['old_status' => $from, 'new_status' => $to, 'lines' => [4, 5]]),
        $box('stock.reserved', ['new_status' => ['id' => $gone, 'name' => 'Packed', 'claim' => 'reservation']]),
    ], [
        ['Order total with tax: 37.2; Order total without tax: 30'],
        ['Name: Eleni; ' . OrderHistoryHelper::fieldLabel(name: 'email') . ': None'],
        ['Payment state from Refunded to Completed'],
        [$run . ' open; Stock claim: ' . Text::_('COM_ALFA_DOCUMENTTYPE_MOVEMENT_NONE'), $run . ' sent; Stock claim: Deducted', '4; 5'],
        ['Packed; Stock claim: Reserved'],
    ]);
    $check('[E8] ★ a group in a group the same way, the next one as stored; and a group none of whose parts has a label as stored', [
        $box('item.edited', ['changes' => ['totals_after' => ['amount' => 5, 'before' => ['amount' => 4]]]]),
        $box('shipment.edited', ['assigned_items' => [$line => 2]]), $box('shipment.added', ['shipping_tax_chain' => [['rule' => 3, 'rate' => 24]]]),
        $box('shipment.added', ['shipping_tax_parts' => '{"24":{"net":2}}']), $box('item.edited', ['lines' => []]),
    ], [
        ['Order totals after: Amount: 5; Before: {"amount":4}'], ['{"' . $line . '":2}'], ['[{"rule":3,"rate":24}]'], ['{"24":{"net":2}}'], ['[]'],
    ]);
    $ofCore = ['totals_before' => ['grand_total_tax_incl' => 37.2], 'before' => ['name' => 'Eleni'], 'new_status' => $to, 'lines' => [4, 5], 'changes' => ['amount' => $change(1, 2)]];
    $check('[P2] ★ an extension\'s groups, even under core\'s names and with core\'s parts, read as it stored them', [
        $box('payment.captured', $ofCore), $box('shipment.tracking_updated', ['parcel' => ['status' => 'left', 'amount' => 2]]),
    ], [array_map(json_encode(...), array_values($ofCore)), ['{"status":"left","amount":2}']]);
    $check('[P2] ★ its source, kind, claim and charge basis as stored, as are a number, a code and a field of its own; Yes, No and a status word of core as before', [
        $box('payment.captured', ['source' => 'api', 'kind' => 'settled', 'claim' => 'physical', 'shipping_charge_basis' => 'carrier_stated']),
        $box('shipment.tracking_updated', ['from' => $open, 'status' => 'in_transit', 'quantity' => 1, 'x_scan' => 'hub']),
        $box('payment.captured', ['x_live' => true, 'transaction_status' => 'completed']),
    ], [['api', 'settled', 'physical', 'carrier_stated'], [(string) $open, 'in_transit', '1', 'hub'], ['Yes', 'Completed']]);

    // The words of a file, and of the class that hands it its facts: the one an order's task extends, and the one that
    // makes the record of a credit's charges.
    $services = 'administrator/components/com_alfa/src/Service/';
    $handed = static fn (string $event, string $name): array => match (true) {
        str_contains($name, '/Order/Task/') => [$services . 'Order/Task/OrderTaskHandler.php'],
        $event === 'document.credit_charges' => [$services . 'Document/CreditCalculator.php'],
        default => [],
    };
    $named = static function (string $name): array {
        static $words = [];

        return $words[$name] ??= array_values(array_unique(array_map(
            static fn (array $token): string => substr($token[1], 1, -1),
            array_filter(codeOf(JPATH_ROOT . '/' . $name), static fn (array $token): bool => $token[0] === T_CONSTANT_ENCAPSED_STRING),
        )));
    };
    $foreign = [];

    foreach ($events as $event => $cases) {
        $known = array_merge(...array_map($named, [...$writtenIn[$event] ?? [], ...$handed($event, $writtenIn[$event][0] ?? '')]));

        foreach ($cases as $case) {
            foreach (array_diff(array_keys($case[0]), $known, ['city']) as $field) {
                $foreign[] = $event . ': ' . $field;
            }
        }
    }

    $check('[E6] ★ every fact used here is named by the code that writes the event (an order\'s edit also keeps the customer\'s fields of the shop)', $foreign, []);

    // ── O1, O2 ──────────────────────────────────────────────────────────────
    echo "O1, O2 entries of an earlier version, and facts that are not there\n";
    $check('[O1] ★ a product added and one removed, with no price as the entry said it: the price the order\'s row held', [
        $said('item.added', ['name' => 'Hat', 'quantity' => 2, 'unit_price_tax_incl' => 12.4], $gone),
        $said('item.deleted', ['name' => 'Hat', 'quantity' => 2, 'unit_price_tax_incl' => 12.4, 'stock_restored' => true], $gone),
    ], ["Product added: Hat x2 at {$money('12.40')} each", "Product removed: Hat x2 at {$money('12.40')} each. Its stock was put back."]);
    $check('[O1] ★ a product edited, with no name in the entry: by the order\'s own name while the order has it, else the stored words', [
        $said('item.edited', ['quantity' => $change(2, 3)], $line), $said('item.edited', ['quantity' => $change(2, 3)], $gone),
    ], ["Product {$coat} edited: Quantity from 2 to 3", HistoryLines::STORED]);
    $check('[O1] ★ a refund that is not in the books, its reason kept in English words: without it, and the Details box shows the words', [
        $said('payment.refund_unreconciled', ['id_refund' => 8, 'id_payment' => 7, 'refused' => 'refused by the books'] + $provider),
        OrderHistoryHelper::details(['refused' => 'refused by the books'])[0][1],
    ], ["Refund #8: the provider settled {$money('20.00')} (re_1), which is not in the books." . sprintf($waits, 'reservation:8'), 'refused by the books']);
    $check('[O1] a coupon removed by an earlier version, which gave free shipping alone: the entry does not say so, so the stored words', $said('coupon.deleted', ['code' => 'POST', 'value_tax_incl' => '0.00', 'value_tax_excl' => '0.00']), HistoryLines::STORED);

    $check('[O2] a status the shop no longer has: the name a stock movement kept, else its number', [
        $said('stock.reserved', ['old_status' => ['id' => $gone, 'name' => 'Old name', 'claim' => 'physical'], 'new_status' => $to]),
        $said('order.created', ['initial_status' => $gone]),
    ], ["Stock for the change from Old name to {$run} sent: held for the order, not deducted", "Order created in the status #{$gone}"]);
    $check('[O2] an edit too large to keep whole, a document that is not there, facts of another shape: the stored words', [
        $said('order.edited', ['truncated' => true, 'original_bytes' => 70000, 'keys' => ['note']]),
        $said('document.voided', ['id_document' => $gone, 'reason' => 'x']),
        $said('item.added', ['name' => ['x'], 'quantity' => 'many'], $gone),
        $said('stock.deducted', ['old_status' => 'Open', 'new_status' => 'Sent', 'deducted_quantity' => 2]),
        $said('payment.edited', [], 7),
    ], array_fill(0, 5, HistoryLines::STORED));

    // ── P1 ──────────────────────────────────────────────────────────────────
    echo "P1 an event of a plugin\n";
    $own = ['reference' => 'ch_1', 'answer' => NotificationText::pack(NotificationText::of('COM_ALFA_REFUSE_STATUS_LOG'))];
    $check('[P1] ★ the words it was stored with, whatever its facts are; a text it keeps for its readers is read in the Details box', [
        $said('payment.captured', $own), $said('shipment.tracking_updated', $own + $text('COM_ALFA_ORDER_HISTORY_DISPUTE_WON', 5)),
        OrderHistoryHelper::details($own),
    ], [HistoryLines::STORED, HistoryLines::STORED, [[Text::_('COM_ALFA_ORDER_HISTORY_FIELD_REFERENCE'), 'ch_1'], ['answer', Text::_('COM_ALFA_REFUSE_STATUS_LOG')]]]);

    // ── D1 ──────────────────────────────────────────────────────────────────
    echo "D1 the entries that decide a delete\n";
    $entry = static fn (string $event, int $id): object => $db->setQuery(
        "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = " . $db->quote($event) . " AND entity_id = {$id} ORDER BY id DESC LIMIT 1",
    )->loadObject() ?? (object) ['event' => '', 'context' => '{}'];
    $order = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadObject();
    $paid = (int) PaymentLedger::for($order)->method($payBy)->completed()->amount('5.00')->save();
    $untouched = (int) PaymentLedger::for($order)->method($payBy)->pending()->amount('6.00')->save();
    PaymentLedger::load($paid)->cancelled()->save();
    $row = static fn (string $table, int $id): object => $db->setQuery("SELECT * FROM `{$p}{$table}` WHERE id = {$id}")->loadObject();
    $edit = $entry('payment.edited', $paid);
    $check('[D1] ★ a payment completed, then cancelled: the entry holds what it was where OrderEvidence reads it, it stays on its order, and the line says the change; one never completed does not stay', [
        json_decode((string) $edit->context, true)['transaction_status'] ?? null,
        OrderEvidence::moneyOnceMoved($row('alfa_order_payments', $paid)), OrderEvidence::paymentStays($row('alfa_order_payments', $paid)), OrderEvidence::moneyOnceMoved($row('alfa_order_payments', $untouched)),
        str_contains(OrderHistoryHelper::line(entry: $edit, order: $shown), 'Payment state from Completed to Cancelled'),
    ], [['from' => 'completed', 'to' => 'cancelled'], true, true, false, true]);

    $parcel = (int) ShipmentLedger::for($order)->method($sendBy)->pending()->cost(0.0, 0.0)->withItems([$line])->save();
    ShipmentLedger::load($parcel)->shipped()->save();
    ShipmentLedger::update($parcel, ['id_order' => $orderId, 'status' => ShipmentLedger::STATUS_PENDING], entered: true);
    $edit = $entry('shipment.edited', $parcel);
    $check('[D1] ★ a shipment sent, then set back: the same', [
        json_decode((string) $edit->context, true)['status'] ?? null, OrderEvidence::parcelStays($row('alfa_order_shipments', $parcel)),
        str_contains(OrderHistoryHelper::line(entry: $edit, order: $shown), 'Status from Shipped to Pending'),
    ], [['from' => 'shipped', 'to' => 'pending'], true, true]);

    // ── W1 ──────────────────────────────────────────────────────────────────
    echo "W1 the entries of this run's order\n";
    $api->request('PATCH', "v1/alfa/orders/{$orderId}/lines/{$line}", ['quantity' => 3], raw: true);

    // The stock of a status change, by what each status asks of it: deduct, put back, hold; then matched to the status.
    foreach ([[$cancelled, $sent], [$sent, $cancelled], [$cancelled, $holding]] as [$left, $entered]) {
        StockPolicy::handleStatusTransition($orderId, $left, $entered);
    }

    StockPolicy::reconcileOrderClaim($orderId);
    $coupon = OwnRows::insert($db, 'alfa_order_cart_rule', [
        'id_order' => $orderId, 'id_cart_rule' => 0, 'name' => $run . ' delivery', 'code' => 'SHIPFREE', 'discount_class' => 'shipping', 'free_shipping' => 1,
    ]);
    $check('[W1] a coupon that gave free shipping is taken off the order', OrderCoupons::remove(orderId: $orderId, orderRuleId: $coupon), OrderCoupons::REMOVED);
    $real = HistoryLines::lines(db: $db);
    $facts = [];

    foreach ($real as [$event, , $context]) {
        $facts[$event] ??= (array) json_decode($context, true);
    }

    $check('[W1] ★ the entries hold the product\'s price as the order asked it, its name, and that the coupon gave free shipping', [
        (float) ($facts['item.added']['unit'] ?? 0) > 0, $facts['item.edited']['product'] ?? null, $facts['coupon.deleted']['free_shipping'] ?? null,
    ], [true, $coat, true]);
    $check('[W1] ★ each of the ' . \count($real) . ' entries its writers gave it has its line', HistoryLines::unsaid(db: $db), []);
    $check('[W1] the order was created, a product, a payment and a shipment added and edited, its stock moved each way', array_values(array_diff(
        ['order.created', 'item.added', 'item.edited', 'payment.added', 'payment.edited', 'shipment.added', 'shipment.edited', 'stock.deducted', 'stock.restored', 'stock.reserved', 'stock.reconciled', 'coupon.deleted'],
        array_column($real, 0),
    )), []);
} catch (Throwable $e) {
    $fail++;
    echo '  FAIL  stopped: ', $e::class, ': ', $e->getMessage(), ' (', basename($e->getFile()), ':', $e->getLine(), ")\n";
} finally {
    $app->loadIdentity(new User(0));
}

$counted = BackgroundTables::judge(before: $opening, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held, and no table was made there' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nhistory lines: ", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);

<?php

/**
 * AN ORDER A PERSON CANCELLED IS NOT PAID FROM THE BROWSER THAT PLACED IT, AND MONEY THAT COMES IN ON A CANCELLED OR
 * TRASHED ORDER IS TOLD TO STAFF.
 *
 * The payment page of the visitor who placed an order asked nothing about its status, on purpose: a payment that
 * failed may itself have set the order to a cancelled status, and its buyer tries again from the same page. So an
 * order staff had cancelled, its stock back, was paid from that page too, and when the money arrived nobody was told:
 * a payment's status map never takes an order out of the cancelled family, and said so in the log only. The page now
 * tells a cancel a person made from one plugins made (Transition::cancelledByPluginsAlone(), read from the order's
 * timeline), and the payments ledger tells staff when a payment or an authorization stands completed or authorized on
 * an order that is cancelled or in the trash, unless a person wrote it (PaymentLedger::tellMoneyOnClosedOrder()).
 *
 *   [CP1] ★ the payment page's verdict for the visitor who placed the order, over the ways an order reaches a
 *         cancelled status: open for an order its failed payment's status map cancelled, also after staff took it back
 *         and the payment failed again, and for an order that is not cancelled; closed for one staff cancelled on the
 *         order screen or over REST, one its customer cancelled, one a plugin cancelled and staff moved to another
 *         cancelled status, one staff cancelled and a plugin moved to another, and one whose timeline holds no change.
 *   [CP2] closed in the trash, as before.
 *   [CP3] ★ a completed payment a provider's write records on an order staff cancelled: one notice to staff, a warning
 *         of the payments group that links the order, with the amount and the payment; the order stays cancelled and
 *         the money is in its books.
 *   [CP4] ★ the same for an order in the trash, in the trash's words, also when it is cancelled as well; for an
 *         authorization that stands authorized; and for a pending payment at the write that completes it, once: the
 *         write repeated adds no notice and changes none.
 *   [CP5] ★ no notice when a person wrote it (the payment form's create, staff's update, the Standard method's own
 *         write), for a payment that failed, for a refund, nor on an order that is neither cancelled nor in the trash.
 *   [CP6] ★ the reader itself: Transition::cancelledByPluginsAlone() answers true for the two orders plugins alone
 *         cancelled and false for every other, an order that is not cancelled and one that is not there among them.
 *   [log] no PHP warning or error in any request.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/closed-order-payment-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Site\Service\Order\CustomerCancel;
use Alfa\Component\Alfa\Site\Service\Order\PayAgain;
use Joomla\CMS\Factory;

$k = new DisputeKit('closed order payment', run: 'zclosedpay');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$run = 'CP' . $k->run;
$api = ApiCall::open($db, (string) $app->get('secret'));
$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};
$statusOf = static fn (int $order): int => (int) $db->setQuery("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$order}")->loadResult();
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
/** The order screen's save of a status. */
$screenMove = static function (int $order, int $status) use ($app, $factory): bool {
    /** @var OrderModel $model */
    $model = $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $saved = (bool) $model->save($model->prefillData($order, ['id_order_status' => $status]));
    $app->getMessageQueue(true);

    return $saved;
};
/**
 * The staff notice of a payment row as its reader reads it: [severity, group, title, message, link], null when there
 * is none. The title and the message are read by their keys, as the bell reads them, in this run's own language: the
 * words a notice keeps beside its keys are in the shop's administrator language, which is the shop's to choose.
 */
$notice = static function (int $payment) use ($db, $p): ?array {
    $kept = $db->setQuery("SELECT * FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('payments.closed_order.' . $payment))->loadObject();

    return $kept === null ? null : [
        (string) $kept->severity, (string) $kept->notify_group, NotificationText::title(row: $kept), NotificationText::message(row: $kept), (string) $kept->url,
    ];
};
$notices = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key LIKE 'payments.closed\\_order.%'")->loadResult();
$written = static fn (int $payment): array => (array) $db->setQuery(
    "SELECT created, modified FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('payments.closed_order.' . $payment),
)->loadRow();
/** A row the ledger writes for a provider: no person's write, no plugin's name. */
$row = static fn (int $order, int $method, float $amount, string $status, string $type = 'payment', array $more = []): int => (int) PaymentLedger::create([
    'id_order' => $order, 'payment_type' => $type, 'transaction_status' => $status, 'amount' => $amount, 'id_payment_method' => $method,
    'transaction_id' => 'cp_' . $k->run . '_' . bin2hex(random_bytes(3)), 'note' => $run,
] + $more);

try {
    $method = $k->method();
    $cancelled = OwnStatuses::make($db, 'Cancelled ' . $run, ['is_cancelled' => 1]);
    $cancelledToo = OwnStatuses::make($db, 'Cancelled too ' . $run, ['is_cancelled' => 1]);
    // A method whose status map cancels the order when a payment of it fails.
    $mapped = $k->method(params: ['status_on_failed' => $cancelled]);
    /** A pending payment of the order fails, and its method's status map moves the order: [written, who moved it, as the timeline says]. */
    $fails = static function (int $order) use ($db, $p, $mapped, $row): array {
        $payment = $row($order, $mapped, 100.0, 'pending');
        $written = (bool) PaymentLedger::update($payment, ['id_order' => $order, 'transaction_status' => 'failed']);
        $context = json_decode((string) $db->setQuery("SELECT context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order} AND event = 'order.status_changed' ORDER BY id DESC LIMIT 1")->loadResult(), true);

        return [$written, (string) ($context['actor'] ?? ''), (string) ($context['note'] ?? '') === 'Payment #' . $payment . ' -> failed'];
    };
    /** A plugin's own move of an order. */
    $pluginMove = static fn (int $order, int $status): bool => (bool) Transition::for($order)->to($status)->byPlugin('standard')->silent()->save();

    // The customer's own cancel. The role is the run's own status's: the shop's holder gives it up in the run's tables.
    $db->setQuery("UPDATE `{$p}alfa_orders_statuses` SET is_customer_cancel = 0")->execute();
    $mayCancel = OwnStatuses::make($db, 'May cancel ' . $run, ['customer_can_cancel' => 1]);
    $byCustomer = OwnStatuses::make($db, 'By the customer ' . $run, ['is_cancelled' => 1, 'is_customer_cancel' => 1]);

    // Nine orders, each cancelled another way, or not at all.
    $o = [];

    foreach (['its payment failed', 'staff, the order screen', 'staff, REST', 'its customer', 'a plugin, then staff', 'staff, then a plugin', 'staff took it back, its payment failed again', 'no change on its timeline', 'not cancelled'] as $way) {
        $o[$way] = $k->order(\in_array($way, ['its payment failed', 'staff took it back, its payment failed again'], true) ? $mapped : $method);
    }

    $moved = [
        'its payment failed' => $fails($o['its payment failed']),
        'staff, the order screen' => $screenMove($o['staff, the order screen'], $cancelled),
        'staff, REST' => (int) $ask('POST', "v1/alfa/orders/{$o['staff, REST']}/status", ['id_order_status' => $cancelled, 'silent' => true])['status'],
        'its customer' => [
            Transition::for($o['its customer'])->to($mayCancel)->silent()->save(),
            CustomerCancel::cancel(orderId: $o['its customer'], customerId: $k->member, shownStatusId: $mayCancel),
        ],
        'a plugin, then staff' => [$pluginMove($o['a plugin, then staff'], $cancelled), $screenMove($o['a plugin, then staff'], $cancelledToo)],
        'staff, then a plugin' => [$screenMove($o['staff, then a plugin'], $cancelled), $pluginMove($o['staff, then a plugin'], $cancelledToo)],
        'staff took it back, its payment failed again' => [
            $screenMove($o['staff took it back, its payment failed again'], $cancelled),
            (int) $ask('POST', "v1/alfa/orders/{$o['staff took it back, its payment failed again']}/status", ['id_order_status' => $k->status, 'silent' => true, 'force' => true])['status'],
            $fails($o['staff took it back, its payment failed again']),
        ],
    ];
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_order_status = {$cancelled} WHERE id = {$o['no change on its timeline']}")->execute();
    $k->check('[CP0] fixtures: every order was moved as its way says, the failed payment\'s own status map moving its order as the plugin of its method, and stands in the status that way leaves it in', [$moved, array_map($statusOf, $o)], [
        [
            'its payment failed' => [true, 'plugin:standard', true], 'staff, the order screen' => true, 'staff, REST' => 200,
            'its customer' => [true, CustomerCancel::CANCELLED], 'a plugin, then staff' => [true, true], 'staff, then a plugin' => [true, true],
            'staff took it back, its payment failed again' => [true, 200, [true, 'plugin:standard', true]],
        ],
        [
            'its payment failed' => $cancelled, 'staff, the order screen' => $cancelled, 'staff, REST' => $cancelled, 'its customer' => $byCustomer,
            'a plugin, then staff' => $cancelledToo, 'staff, then a plugin' => $cancelledToo, 'staff took it back, its payment failed again' => $cancelled,
            'no change on its timeline' => $cancelled, 'not cancelled' => $k->status,
        ],
    ]);
    $alone = ['its payment failed' => true, 'staff took it back, its payment failed again' => true];

    // [CP1] The payment page's verdict for the visitor who placed the order.
    $open = $alone + ['not cancelled' => true];
    $k->check('[CP1] ★ (changelog: an order a person cancelled is not paid from its payment page) the payment page is open where its failed payment\'s status map cancelled the order and for an order that is not cancelled, and closed for every other',
        array_map(static fn (int $order): string => PayAgain::checkoutVerdict(orderId: $order), $o),
        array_map(static fn (string $way): string => ($open[$way] ?? false) ? PayAgain::OPEN : PayAgain::CLOSED, array_combine(array_keys($o), array_keys($o))),
    );
    $trashed = $k->order($method);
    $got = [PayAgain::checkoutVerdict(orderId: $trashed)];
    $db->setQuery("UPDATE `{$p}alfa_orders` SET state = -2 WHERE id = {$trashed}")->execute();
    $got[] = PayAgain::checkoutVerdict(orderId: $trashed);
    $k->check('[CP2] the payment page is closed for an order in the trash, as before', $got, [PayAgain::OPEN, PayAgain::CLOSED]);

    // [CP3] A provider's write records a completed payment on an order staff cancelled.
    $closed = $o['staff, the order screen'];
    $paid = $row($closed, $method, 40.0, 'completed');
    $k->check('[CP3] ★ (changelog: money that comes in on a cancelled or trashed order is told to staff) a completed payment recorded on an order staff cancelled: one warning of the payments group that links the order, with the amount and the payment; the order stays cancelled, the money is in its books', [
        $paid > 0, $notice($paid), $notices(), $statusOf($closed), PaymentLedger::paidTotal(orderId: $closed)->format(),
    ], [
        true,
        [
            'warning', 'COM_ALFA_NOTIFY_GROUP_PAYMENTS', "Order #{$closed}: a payment came in while the order is cancelled",
            "Payment #{$paid} of " . $k->money(40.0)->format() . ' was recorded on this order, which stays cancelled. Return the money from the order, or move the order to another status.',
            'index.php?option=com_alfa&task=order.edit&id=' . $closed,
        ],
        1, $cancelled, $k->money(40.0)->format(),
    ]);

    // [CP4] In the trash, also cancelled as well; an authorization; a pending payment completed.
    $inTrash = $row($trashed, $method, 25.0, 'completed');
    $both = $o['staff, REST'];
    $db->setQuery("UPDATE `{$p}alfa_orders` SET state = -2 WHERE id = {$both}")->execute();
    $onBoth = $row($both, $method, 15.0, 'completed');
    $held = $row($o['its customer'], $method, 30.0, 'authorized', 'authorization');
    $pending = $row($o['a plugin, then staff'], $method, 20.0, 'pending');
    $before = [$notice($pending), $notices()];
    $completes = PaymentLedger::update($pending, ['id_order' => $o['a plugin, then staff'], 'transaction_status' => 'completed']);
    $first = $written($pending);
    $again = PaymentLedger::update($pending, ['id_order' => $o['a plugin, then staff'], 'transaction_status' => 'completed']);
    $trashWords = static fn (int $order, int $payment, float $amount): array => [
        'warning', 'COM_ALFA_NOTIFY_GROUP_PAYMENTS', "Order #{$order}: a payment came in while the order is in the trash",
        "Payment #{$payment} of " . $k->money($amount)->format() . ' was recorded on this order, which stays in the trash. Return the money from the order, or take the order out of the trash.',
        'index.php?option=com_alfa&task=order.edit&id=' . $order,
    ];
    $cancelledWords = static fn (int $order, int $payment, float $amount): array => [
        'warning', 'COM_ALFA_NOTIFY_GROUP_PAYMENTS', "Order #{$order}: a payment came in while the order is cancelled",
        "Payment #{$payment} of " . $k->money($amount)->format() . ' was recorded on this order, which stays cancelled. Return the money from the order, or move the order to another status.',
        'index.php?option=com_alfa&task=order.edit&id=' . $order,
    ];
    $k->check('[CP4] ★ (changelog: money that comes in on a cancelled or trashed order is told to staff) an order in the trash is told in the trash\'s words, also when it is cancelled as well', [
        $notice($inTrash), $notice($onBoth),
    ], [$trashWords($trashed, $inTrash, 25.0), $trashWords($both, $onBoth, 15.0)]);
    $k->check('[CP4] ★ an authorization that stands authorized on a cancelled order is told too', $notice($held), $cancelledWords($o['its customer'], $held, 30.0));
    $k->check('[CP4] ★ a pending payment is told at the write that completes it, once: before it no notice, the write repeated adds none and changes none', [
        $before, (bool) $completes, $notice($pending), (bool) $again, $written($pending) === $first, $notices(),
    ], [[null, 4], true, $cancelledWords($o['a plugin, then staff'], $pending, 20.0), true, true, 5]);

    // [CP5] Nothing to tell: a person wrote it, the money did not come in, or the order is neither.
    $told = $notices();
    $quiet = $o['staff, then a plugin'];
    $form = (int) PaymentLedger::create(data: [
        'id_order' => $quiet, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => 10.0, 'id_payment_method' => $method,
        'transaction_id' => 'cp_form_' . $k->run, 'note' => $run,
    ], byHand: true);
    $standard = (int) PaymentLedger::create(data: [
        'id_order' => $quiet, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => 10.0, 'id_payment_method' => $method,
        'transaction_id' => 'cp_standard_' . $k->run, 'note' => $run,
    ], writer: 'standard');
    $byStaff = $row($quiet, $method, 10.0, 'pending');
    $staffCompletes = PaymentLedger::update(id: $byStaff, data: ['id_order' => $quiet, 'transaction_status' => 'completed'], staff: true);
    $failed = $row($quiet, $method, 10.0, 'failed');
    $refund = $row($closed, $method, 5.0, 'refunded', 'refund', ['id_refunded_payment' => $paid]);
    $live = $row($o['not cancelled'], $method, 10.0, 'completed');
    $k->check('[CP5] ★ no notice when a person wrote it (the payment form\'s create, the Standard method\'s own write, staff\'s update), for a payment that failed, for a refund, nor on an order that is neither cancelled nor in the trash', [
        [$form > 0, $standard > 0, $byStaff > 0, (bool) $staffCompletes, $failed > 0, $refund > 0, $live > 0],
        [$notice($form), $notice($standard), $notice($byStaff), $notice($failed), $notice($refund), $notice($live)],
        $notices() - $told,
    ], [[true, true, true, true, true, true, true], [null, null, null, null, null, null], 0]);

    // [CP6] The reader itself.
    $k->check('[CP6] ★ plugins alone cancelled an order its failed payment\'s status map cancelled, also after staff took it back; never one a person cancelled, moved within the family or not, one whose timeline holds no change, one that is not cancelled, nor one that is not there',
        array_map(static fn (int $order): bool => Transition::cancelledByPluginsAlone(orderId: $order), $o + ['not there' => 0]),
        array_map(static fn (string $way): bool => $alone[$way] ?? false, array_combine(array_keys($o + ['not there' => 0]), array_keys($o + ['not there' => 0]))),
    );
} catch (Throwable $e) {
    $k->check('[run] the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), '');
}

$k->check('[log] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_map(static fn ($log): array => (array) $log, $logs ?: [[]])))), []);
$k->finish();

<?php

/**
 * AN ORDER THAT IS EVIDENCE IS NEVER DELETED: IT CAN ONLY BE CANCELLED.
 *
 * One decision (OrderEvidence) answers every reason of an order at once, for the model's delete (the list, the edit
 * screen) and the REST API: before any plugin is asked, and again under the order's lock.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): the suite is whole on tables of its own (harness
 * IsolatedRun), the orders, the product, its stock and every request's writes rows of the run, dropped with it; the
 * census reads the shop's tables on their own prefix, and no statement of the run may name one.
 *
 *   [OE1] ★ refused through the model and through REST (409), whatever the order's other rows: a manual payment that
 *         came in, with no document; a provider's payment that came in; one authorized, at a provider or by hand; a
 *         captured authorization; a payment refunded in full; a refund not settled; a payment from the customer's
 *         credit, and credit the order holds with no payment saying so; a dispute won, lost (with its chargeback) and
 *         not decided; an unpaid order whose parcel was shipped, delivered or returned; a parcel of a status core does
 *         not write; a sales document, a voided one too. The sentence names the order and its records and says to
 *         cancel. Nothing is written: every table of the run reads the same before and after both.
 *   [OE2] ★ deleted from the trash as before, its rows gone and its stock back as it was, reserved and deducted: an
 *         order with no payment, with a payment pending, failed or cancelled, with an authorization given back, with a
 *         refund that failed, with a parcel not sent, held or cancelled. Over REST: 204.
 *   [OE3] ★ a selection that holds one such order is refused whole: none is deleted, the sentence says so and names the
 *         one; the others are then deleted on their own.
 *   [OE4] ★ a payment that completes between the question and the lock keeps its order: refused under the lock with the
 *         same sentence, the order, its payment and its stock there.
 *   [OE5] ★ the way around it is closed: a parcel that left is not deleted from its order, by staff, over REST or by
 *         its shipping plugin; nor is a payment that came in, a settled refund or a payment a provider holds. A pending
 *         payment and a parcel not sent still are.
 *   [OE6] ★ a status changed by hand does not undo it: a provider's payment and one from the customer's credit that
 *         came in and were set cancelled, and a parcel that was shipped and was set back to pending, stay, and so does
 *         their order.
 *   [OE7] a manual payment is judged by its present status: typed as completed by mistake and set cancelled, it is
 *         deleted, and so is its order.
 *   [OE8] ★ staff do not move a payment or a parcel to another order.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * Fixtures: the kit's customer, its product with stock of the run's own, its Standard method and carrier, a method of a
 * provider that is not installed, two order statuses (one reserves the stock, one takes it). Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-evidence-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/AccountColumns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;

$k = new DisputeKit('order evidence', run: 'zevidence', stock: 500.0);
MailOff::engage();

$app = Factory::getContainer()->get(AdministratorApplication::class);
$db = $k->db;
$p = $k->p;
$api = ApiCall::open($db, (string) $app->get('secret'));
$standard = $k->method();
$provider = OwnMethods::payment(['type' => 'zprovider', 'name' => 'A provider ' . $k->run, 'params' => [], 'state' => 0]);
$reserving = OwnStatuses::make($db, 'Evidence reserves ' . $k->run, ['stock_operation' => 1]);
$taking = OwnStatuses::make($db, 'Evidence takes ' . $k->run, ['stock_operation' => 0]);
CustomerCreditLedger::credit(userId: $k->member, amount: '500.00', note: 'order evidence suite ' . $k->run);

$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$scalar = static fn (string $sql): mixed => $db->setQuery($sql)->loadResult();
$exists = static fn (int $order): bool => (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$order}") === 1;

/** An order of two units of the kit's product in a status that reserves or takes its stock, in the trash. */
$order = static function (int $status) use ($k, $db, $p, $standard): int {
    $made = OrderCreator::create(draft: [
        'id_payment_method' => $standard,
        'id_user' => $k->member,
        'customer_is_guest' => 0,
        'customer_name' => 'Evidence ' . $k->run,
        'customer_email' => 'evidence.' . strtolower($k->run) . '@example.invalid',
        'id_currency' => (int) $k->currency->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $status,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => $k->name . ' ' . $k->run,
        'lines' => [['id_item' => $k->item, 'quantity' => 2, 'total_price_tax_excl' => 100.0, 'total_price_tax_incl' => 100.0]],
    ]);
    $id = FixtureIds::id('alfa_orders', (int) $made->orderId);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET state = -2 WHERE id = {$id}")->execute();

    return $id;
};

/** A payment of an order through the ledger. */
$pay = static fn (int $order, string $status, ?int $method = null, string $type = 'payment', float $amount = 100.0): int => (int) PaymentLedger::create([
    'id_order' => $order, 'payment_type' => $type, 'transaction_status' => $status, 'amount' => $amount, 'id_payment_method' => $method ?? $standard,
    'transaction_id' => 'ev_' . $k->run . '_' . bin2hex(random_bytes(3)),
]);

/** A parcel of an order through the ledger, then moved to the status given. */
$parcel = static function (int $order, string $status = 'pending') use ($k): int {
    $id = (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending']);

    return $id > 0 && ($status === 'pending' || ShipmentLedger::update($id, ['id_order' => $order, 'status' => $status])) ? $id : 0;
};

/** A dispute of a payment, then what the bank said. */
$dispute = static function (int $payment, ?callable $decided = null) use ($k): int {
    $id = (int) (DisputeLedger::for(paymentId: $payment, reference: '', writer: $k->staff())->open()->amount(amount: '100.00', currency: $k->code())->save()->disputeId);

    if ($decided !== null) {
        $decided(DisputeLedger::load(disputeId: $id, writer: $k->staff()))->save();
    }

    return $id;
};

/** Every table of the component's in the run, by its checksum: what a refused delete may not change. */
$tables = array_map(static fn (string $table): string => '`' . $table . '`', $db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $p . 'alfa_') . '%'))->loadColumn());
$shop = static fn (): array => array_column($db->setQuery('CHECKSUM TABLE ' . implode(', ', $tables))->loadRowList(), 1, 0);

/** What one delete through the model answered: [deleted, the refusal as text]. */
$delete = static function (array $orders) use ($app, $model): array {
    $app->getMessageQueue(true);
    $m = $model();
    $pks = $orders;
    $done = $m->delete($pks);
    $error = (string) $m->getError();
    $app->getMessageQueue(true);

    return [$done, html_entity_decode($error, ENT_QUOTES, 'UTF-8')];
};

/** What one DELETE over REST answered: [status, the error's title]. */
$ask = static function (string $path) use ($api): array {
    $answer = $api->request('DELETE', $path, raw: true);

    return [(int) $answer['status'], (string) ($answer['json']['errors'][0]['title'] ?? '')];
};

$rule = 'An order with a sales document, a payment that came in or that the payment provider holds, a refund, a dispute or a shipment that left the shop is kept on record.';
$kept = static fn (int $order, string $records): string => 'This order cannot be deleted. Order #' . $order . ' has ' . $records . '. ' . $rule . ' Cancel the order instead.';

/** The stock of the kit's product: on hand, reserved and for sale. */
$stock = static fn (): array => [
    $db->setQuery("SELECT stock, available_quantity FROM `{$p}alfa_items` WHERE id = {$k->item}")->loadRow(),
    $db->setQuery("SELECT quantity, reserved_quantity FROM `{$p}alfa_inventory_stock` WHERE item_id = {$k->item}")->loadRowList(),
];

// [OE1]
/** Each case: an order of its own, and the records its refusal names. */
$cases = [
    'a manual payment that came in' => static fn (int $o): string => 'payment #' . $pay($o, 'completed') . ' (Completed)',
    'a provider\'s payment that came in' => static fn (int $o): string => 'payment #' . $pay($o, 'completed', $provider) . ' (Completed)',
    'a payment its provider holds' => static fn (int $o): string => 'payment #' . $pay($o, 'authorized', $provider) . ' (Authorized)',
    'a payment recorded as authorized, its method with no plugin to ask' => static fn (int $o): string => 'payment #' . $pay($o, 'authorized') . ' (Authorized)',
    'an authorization that was captured' => static fn (int $o): string => 'payment #' . $pay($o, 'completed', $provider, 'authorization') . ' (Completed)',
    'a payment refunded in full' => static function (int $o) use ($pay, $k): string {
        $payment = $pay($o, 'completed');
        $refund = (int) (PaymentLedger::refundPayment(paymentId: $payment, amount: $k->money('100.00'), options: ['reason' => 'returned'])['refund_id'] ?? 0);

        return 'payment #' . $payment . ' (Refunded), refund #' . $refund . ' (Refunded)';
    },
    'a refund not settled, of a payment set back to pending' => static function (int $o) use ($pay, $standard, $k): string {
        $payment = $pay($o, 'completed');
        $refund = (int) PaymentLedger::create([
            'id_order' => $o, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => 20.0, 'id_payment_method' => $standard,
            'id_refunded_payment' => $payment, 'transaction_id' => 'ev_' . $k->run . '_back',
        ]);
        PaymentLedger::update($payment, ['id_order' => $o, 'transaction_status' => 'pending']);

        return 'refund #' . $refund . ' (Pending)';
    },
    'a payment from the customer\'s credit' => static function (int $o) use ($db, $p): string {
        $spent = CustomerCreditLedger::spendOnOrder(order: $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$o}")->loadObject(), amount: '30.00');

        return 'payment #' . (int) $spent->payment_id . ' (Completed)';
    },
    'credit the order holds, its payment row gone' => static function (int $o) use ($db, $p): string {
        $spent = CustomerCreditLedger::spendOnOrder(order: $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$o}")->loadObject(), amount: '30.00');
        $db->setQuery("DELETE FROM `{$p}alfa_order_payments` WHERE id = " . (int) $spent->payment_id)->execute();

        return 'money from the customer\'s credit account';
    },
    'a dispute the bank decided for the shop' => static function (int $o) use ($pay, $dispute): string {
        $payment = $pay($o, 'completed');

        return 'payment #' . $payment . ' (Completed), dispute #' . $dispute($payment, static fn (DisputeLedger $d): DisputeLedger => $d->won()) . ' (Won)';
    },
    'a dispute lost, with its chargeback' => static function (int $o) use ($pay, $dispute, $scalar, $p): string {
        $payment = $pay($o, 'completed');
        $case = $dispute($payment, static fn (DisputeLedger $d): DisputeLedger => $d->lost());
        $back = (int) $scalar("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$o} AND payment_type = 'chargeback'");

        return 'payment #' . $payment . ' (Completed), chargeback #' . $back . ' (Completed), dispute #' . $case . ' (Lost)';
    },
    'a dispute the bank has not decided' => static function (int $o) use ($pay, $dispute): string {
        $payment = $pay($o, 'completed');

        return 'payment #' . $payment . ' (Completed), dispute #' . $dispute($payment) . ' (Open)';
    },
    'unpaid, its parcel shipped' => static fn (int $o): string => 'shipment #' . $parcel($o, 'shipped') . ' (Shipped)',
    'unpaid, its parcel delivered' => static fn (int $o): string => 'shipment #' . $parcel($o, 'delivered') . ' (Delivered)',
    'unpaid, its parcel returned' => static fn (int $o): string => 'shipment #' . $parcel($o, 'returned') . ' (Returned)',
    'a parcel of a status core does not write' => static function (int $o) use ($parcel, $db, $p): string {
        $id = $parcel($o);
        $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET status = 'lost_at_sea' WHERE id = {$id}")->execute();

        return 'shipment #' . $id . ' (status lost_at_sea, which Alfa Commerce does not know)';
    },
    'a sales document issued' => static function (int $o) use ($db, $k): string {
        AccountColumns::plant($db, 'alfa_documents', ['id_order' => $o, 'doc_type' => 'invoice', 'status' => DocumentHelper::STATUS_ISSUED, 'number_formatted' => 'EV-<b>' . $o . '</b>', 'id_currency' => (int) $k->currency->getId()]);

        return 'sales document EV-<b>' . $o . '</b>';
    },
    'a sales document voided, with no number' => static function (int $o) use ($db, $k): string {
        $where = AccountColumns::plant($db, 'alfa_documents', ['id_order' => $o, 'doc_type' => 'invoice', 'status' => DocumentHelper::STATUS_VOIDED, 'number_formatted' => '', 'id_currency' => (int) $k->currency->getId()]);

        return 'sales document #' . (int) preg_replace('/\D+/', '', $where);
    },
];

foreach ($cases as $what => $build) {
    $id = $order($taking);
    $records = DisputeKit::attempt(static fn () => $build($id));
    $sentence = \is_string($records) ? $kept($id, $records) : json_encode($records);
    $before = $shop();
    $refused = DisputeKit::attempt(static fn () => $delete([$id]));
    $afterModel = array_keys(array_diff_assoc($before, $shop()));
    $rest = $ask('v1/alfa/orders/' . $id);
    $k->check('[OE1] ★ ' . $what . ': not deleted, by the model and over REST (409), with the sentence; nothing is written', [
        $refused, $afterModel, $rest, array_keys(array_diff_assoc($before, $shop())),
    ], [[false, $sentence], [], [409, $sentence], []]);
}

// [OE2]
$gone = static fn (int $o): array => array_filter(array_combine(
    ['orders', 'lines', 'payments', 'shipments', 'history'],
    array_map(static fn (string $table): int => (int) $scalar("SELECT COUNT(*) FROM `{$p}{$table}` WHERE " . ($table === 'alfa_orders' ? 'id' : 'id_order') . " = {$o}"), [
        'alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log',
    ]),
));
$free = [
    'no payment, its stock reserved' => [$reserving, static fn (int $o): bool => true],
    'no payment, its stock taken' => [$taking, static fn (int $o): bool => true],
    'a payment pending' => [$taking, static fn (int $o): bool => $pay($o, 'pending') > 0],
    'a payment that failed' => [$taking, static fn (int $o): bool => $pay($o, 'failed') > 0],
    'a payment cancelled' => [$reserving, static fn (int $o): bool => $pay($o, 'cancelled') > 0],
    'an authorization given back' => [$taking, static fn (int $o): bool => PaymentLedger::update($pay($o, 'authorized'), ['id_order' => $o, 'transaction_status' => 'cancelled'])],
    'a refund that failed' => [$taking, static fn (int $o): bool => $pay($o, 'failed', type: 'refund', amount: 5.0) > 0],
    'a parcel not sent, one held and one cancelled' => [$taking, static fn (int $o): bool => $parcel($o) > 0 && $parcel($o, 'on_hold') > 0 && $parcel($o, 'cancelled') > 0],
];

foreach ($free as $what => [$status, $build]) {
    $was = $stock();
    $id = $order($status);
    $held = $stock() !== $was;
    $built = DisputeKit::attempt(static fn () => $build($id));
    $k->check('[OE2] ★ ' . $what . ': deleted from the trash, every row of it gone, its stock back', [
        $held, $built, $delete([$id]), $gone($id), $stock(),
    ], [true, true, [true, ''], [], $was]);
}

$was = $stock();
$id = $order($taking);
$pay($id, 'failed');
$k->check('[OE2] ★ over REST: 204, every row of it gone, its stock back', [$ask('v1/alfa/orders/' . $id), $gone($id), $stock()], [[204, ''], [], $was]);

// [OE3]
$was = $stock();
$one = $order($taking);
$paid = $order($taking);
$two = $order($reserving);
$payment = $pay($paid, 'completed');
$before = $shop();
$refused = $delete([$one, $paid, $two]);
$untouched = array_keys(array_diff_assoc($before, $shop()));
$k->check('[OE3] ★ a selection with one paid order: none is deleted, the sentence says so and names it, nothing is written; the other two are then deleted', [
    $refused, $untouched, $delete([$one, $two]), [$exists($one), $exists($paid), $exists($two)],
], [
    [false, 'None of the selected orders were deleted. Order #' . $paid . ' has payment #' . $payment . ' (Completed). ' . $rule
        . ' Cancel these orders instead; the other selected orders can be deleted on their own.'],
    [], [true, ''], [false, true, false],
]);

// [OE4] The delete asks Joomla's onContentBeforeDelete after the plugins and before the lock: the payment completes
// there.
$id = $order($taking);
$payment = $pay($id, 'pending');
$held = $stock();
$completes = static function () use ($id, $payment): void {
    PaymentLedger::update($payment, ['id_order' => $id, 'transaction_status' => 'completed']);
};
$app->getDispatcher()->addListener('onContentBeforeDelete', $completes);
$refused = $delete([$id]);
$app->getDispatcher()->removeListener('onContentBeforeDelete', $completes);
$k->check('[OE4] ★ a payment that completes between the question and the lock: refused with the sentence; the order, its payment and its stock are there', [
    $refused, $exists($id), $scalar("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$payment}"), $stock() === $held,
], [[false, $kept($id, 'payment #' . $payment . ' (Completed)')], true, 'completed', true]);

// [OE5]
/** What the delete of one payment or parcel answered, by the model and over REST, and whether its row is there. */
$row = static function (string $of, int $order, int $id) use ($app, $model, $ask, $scalar, $p): array {
    $app->getMessageQueue(true);
    $done = $of === 'payments' ? $model()->deleteOrderPayment($id, $order) : $model()->deleteOrderShipment($id, $order);
    $app->getMessageQueue(true);

    return [$done, $ask("v1/alfa/orders/{$order}/{$of}/{$id}")[0], (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_order_{$of}` WHERE id = {$id}")];
};
$id = $order($taking);
$stays = [];

foreach (['shipped', 'delivered', 'returned'] as $status) {
    $stays[$status] = $row('shipments', $id, $parcel($id, $status));
}

$refunded = $pay($id, 'completed', amount: 40.0);
$refund = (int) (PaymentLedger::refundPayment(paymentId: $refunded, amount: $k->money('10.00'), options: ['reason' => 'part'])['refund_id'] ?? 0);
$stays['a payment that came in'] = $row('payments', $id, $pay($id, 'completed', amount: 20.0));
$stays['a settled refund'] = $row('payments', $id, $refund);
$stays['a payment a provider holds'] = $row('payments', $id, $pay($id, 'authorized', $provider, amount: 10.0));
$k->check('[OE5] ★ a parcel that left, a payment that came in, a settled refund and a payment a provider holds stay on their order, by staff and over REST (409)', $stays, array_fill_keys(array_keys($stays), [false, 409, 1]));

$shipped = $parcel($id, 'shipped');
$app->getMessageQueue(true);
$byPlugin = ShipmentLedger::delete($shipped, $id, writer: 'standard');
$said = array_column($app->getMessageQueue(true), 'message');
$k->check('[OE5] ★ nor does its shipping plugin delete a parcel that left; the sentence says what to do with one recorded by mistake', [$byPlugin, $said], [
    false, ['Shipment #' . $shipped . ' was not deleted: it left the shop, so it stays on the order (its status now: Shipped). If it was recorded by mistake, set its status to Cancelled.'],
]);
$k->check('[OE5] a payment pending and a parcel not sent are deleted', [$model()->deleteOrderPayment($pay($id, 'pending', amount: 5.0), $id), $model()->deleteOrderShipment($parcel($id), $id)], [true, true]);

// [OE6]
$edited = [
    'a provider\'s payment set cancelled' => static function (int $o) use ($pay, $provider, $row): array {
        $payment = $pay($o, 'completed', $provider);
        PaymentLedger::update($payment, ['id_order' => $o, 'transaction_status' => 'cancelled'], staff: true);

        return [$row('payments', $o, $payment), 'payment #' . $payment . ' (it came in; now Cancelled)'];
    },
    'a payment from the customer\'s credit set cancelled' => static function (int $o) use ($row, $db, $p): array {
        $payment = (int) CustomerCreditLedger::spendOnOrder(order: $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$o}")->loadObject(), amount: '30.00')->payment_id;
        PaymentLedger::update($payment, ['id_order' => $o, 'transaction_status' => 'cancelled'], staff: true);

        return [$row('payments', $o, $payment), 'payment #' . $payment . ' (it came in; now Cancelled)'];
    },
    'a parcel shipped, set back to pending' => static function (int $o) use ($parcel, $row): array {
        $id = $parcel($o, 'shipped');
        ShipmentLedger::update($id, ['id_order' => $o, 'status' => 'pending'], entered: true);

        return [$row('shipments', $o, $id), 'shipment #' . $id . ' (it left the shop; now Pending)'];
    },
];

foreach ($edited as $what => $build) {
    $id = $order($taking);
    [$stands, $records] = $build($id);
    $k->check('[OE6] ★ ' . $what . ': it stays on its order, and the order is not deleted', [$stands, $delete([$id]), $exists($id)], [[false, 409, 1], [false, $kept($id, $records)], true]);
}

// [OE7]
$id = $order($taking);
$payment = $pay($id, 'completed');
PaymentLedger::update($payment, ['id_order' => $id, 'transaction_status' => 'cancelled'], staff: true);
$k->check('[OE7] a manual payment typed as completed by mistake and set cancelled is deleted, and so is its order', [$model()->deleteOrderPayment($payment, $id), $delete([$id]), $exists($id)], [true, [true, ''], false]);

// [OE8]
$own = $order($taking);
$other = $order($taking);
$payment = $pay($own, 'completed');
$sent = $parcel($own, 'shipped');
$app->getMessageQueue(true);
$data = ['id' => $payment, 'id_order' => $other, 'note' => 'moved'];
$movedPayment = $model()->saveOrderPayment($data);
$data = ['id' => $sent, 'id_order' => $other, 'tracking_number' => 'MOVED'];
$movedParcel = $model()->saveOrderShipment($data);
$said = array_values(array_unique(array_column($app->getMessageQueue(true), 'message')));
$k->check('[OE8] ★ a payment and a parcel posted under another order stay on their own, with the sentence', [
    $movedPayment, $movedParcel, $said,
    (int) $scalar("SELECT id_order FROM `{$p}alfa_order_payments` WHERE id = {$payment}"), (int) $scalar("SELECT id_order FROM `{$p}alfa_order_shipments` WHERE id = {$sent}"),
], [false, false, [
    'Payment #' . $payment . ' belongs to order #' . $own . ' and stays there. Nothing was saved.',
    'Shipment #' . $sent . ' belongs to order #' . $own . ' and stays there. Nothing was saved.',
], $own, $own]);

$k->finish();

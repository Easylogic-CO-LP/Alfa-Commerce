<?php

/**
 * AN ORDER THAT IS EVIDENCE IS NEVER DELETED: IT CAN ONLY BE CANCELLED.
 *
 * One decision (OrderEvidence) answers every reason of an order at once, for the model's delete (the orders
 * list) and the REST API: before any plugin is asked, and again under the order's lock.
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
 *         not write, or of none; a document, a voided one too. The sentence names the order and its records and says
 *         that it can be cancelled. Nothing is written: every table of the run reads the same before and after both.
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
 *         their order. So do a provider's payment moved to a manual method after it was cancelled, and a manual refund
 *         that was completed and set failed.
 *   [OE7] ★ a manual payment is held by the order's history as a provider's is, whichever way it became completed: at
 *         its first save in the payment window, by a later save there, by the Standard method's Mark as paid, by the
 *         settle over REST, or added over REST as completed. Set cancelled afterwards, in the window or over REST, the
 *         payment stays and the order is not deleted.
 *   [OE8] ★ staff do not move a payment or a parcel to another order.
 *   [OE9] ★ each refusal of a payment's, a refund's or a parcel's delete is a sentence of the language file: what
 *         stands in the way, and what to do where there is something to do. A parcel of a status core does not write is
 *         not said to have left, and one cancelled already is not told to be cancelled. A refund not completed is
 *         deleted once it is set failed, and a parcel of an unknown status once it is set cancelled.
 *   [OE10] ★ a payment row and its order are judged by one rule: for each kind of row, by hand and of a provider, and
 *         each status, one core does not know and none too, the row is deleted exactly when it does not keep its order.
 *         A provider's payment or authorization is put to its plugin first (onAdminPaymentCancel), so one whose plugin
 *         is not installed stays until that plugin can be asked. What staff read about a row with no status, an unknown
 *         one or no type.
 *   [OE11] ★ the refusal has an end. An order with a hundred documents names its first five records and says how many
 *         more there are, the model and REST alike: its money first (the credit it holds too), then its dispute, its
 *         parcel, and the documents last, though they were written first. Of many orders the first ten are named, then
 *         how many more and how many in all; an order asked twice counts once, and one is found wherever it stands in a
 *         selection of hundreds.
 *   [OE12] ★ an order line on many documents is not removed, and that sentence has the same end, made by the one
 *         writer of such a list (StaffWords::few()), which every refusal that names any number of records uses.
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
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderEvidence;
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
$dispute = static function (int $payment, ?callable $decided = null, string $amount = '100.00') use ($k): int {
    $id = (int) (DisputeLedger::for(paymentId: $payment, reference: '', writer: $k->staff())->open()->amount(amount: $amount, currency: $k->code())->save()->disputeId);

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

$rule = 'An order with a document, a payment that was completed or is authorized, a refund that was completed or is still open, a chargeback, a dispute or a shipment that left the shop is kept on record, also when a status was changed later.';
$kept = static fn (int $order, string $records): string => 'This order cannot be deleted. Order #' . $order . ' has ' . $records . '. ' . $rule . ' It can be cancelled, not deleted.';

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

        return 'payment #' . $payment . ' (it was completed; now Pending), refund #' . $refund . ' (Pending)';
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
    'a parcel with no status' => static function (int $o) use ($parcel, $db, $p): string {
        $id = $parcel($o);
        $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET status = '' WHERE id = {$id}")->execute();

        return 'shipment #' . $id . ' (no status)';
    },
    'a document issued' => static function (int $o) use ($db, $k): string {
        AccountColumns::plant($db, 'alfa_documents', ['id_order' => $o, 'doc_type' => 'invoice', 'status' => DocumentHelper::STATUS_ISSUED, 'number_formatted' => 'EV-<b>' . $o . '</b>', 'id_currency' => (int) $k->currency->getId()]);

        return 'document EV-<b>' . $o . '</b>';
    },
    'a document voided, with no number' => static function (int $o) use ($db, $k): string {
        $where = AccountColumns::plant($db, 'alfa_documents', ['id_order' => $o, 'doc_type' => 'invoice', 'status' => DocumentHelper::STATUS_VOIDED, 'number_formatted' => '', 'id_currency' => (int) $k->currency->getId()]);

        return 'document #' . (int) preg_replace('/\D+/', '', $where);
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
        . ' It can be cancelled, not deleted. The other selected orders can be deleted on their own.'],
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

        return [$row('payments', $o, $payment), 'payment #' . $payment . ' (it was completed; now Cancelled)'];
    },
    'a payment from the customer\'s credit set cancelled' => static function (int $o) use ($row, $db, $p): array {
        $payment = (int) CustomerCreditLedger::spendOnOrder(order: $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$o}")->loadObject(), amount: '30.00')->payment_id;
        PaymentLedger::update($payment, ['id_order' => $o, 'transaction_status' => 'cancelled'], staff: true);

        return [$row('payments', $o, $payment), 'payment #' . $payment . ' (it was completed; now Cancelled)'];
    },
    'a provider\'s payment set cancelled, then moved to a manual method' => static function (int $o) use ($provider, $standard, $row, $model, $scalar, $p): array {
        $payment = (int) PaymentLedger::create(['id_order' => $o, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => 100.0, 'id_payment_method' => $provider]);
        $saved = [];

        foreach ([['transaction_status' => 'cancelled'], ['id_payment_method' => $standard]] as $change) {
            $data = ['id' => $payment, 'id_order' => $o] + $change;
            $saved[] = $model()->saveOrderPayment($data);
        }

        $moved = [$saved, $scalar("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$payment}")] === [[true, true], 'standard'];

        return [$moved ? $row('payments', $o, $payment) : ['not moved', $saved], 'payment #' . $payment . ' (it was completed; now Cancelled)'];
    },
    'a manual refund set failed, of a manual payment set cancelled' => static function (int $o) use ($pay, $row, $k): array {
        $payment = $pay($o, 'completed');
        $refund = (int) (PaymentLedger::refundPayment(paymentId: $payment, amount: $k->money('20.00'), options: ['reason' => 'part'])['refund_id'] ?? 0);
        PaymentLedger::update($refund, ['id_order' => $o, 'transaction_status' => 'failed'], staff: true);
        PaymentLedger::update($payment, ['id_order' => $o, 'transaction_status' => 'cancelled'], staff: true);

        return [$row('payments', $o, $refund), 'payment #' . $payment . ' (it was completed; now Cancelled), refund #' . $refund . ' (it was completed; now Failed)'];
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

// [OE7] Each way a manual payment becomes completed, then the correction: in the payment window or over REST.
/** One save of the order screen's payment window; answers the payment's id. */
$window = static function (int $order, array $fields) use ($model, $standard): int {
    $data = ['id_order' => $order] + $fields + ['id_payment_method' => $standard, 'payment_type' => 'payment', 'amount' => '100.00'];

    return $model()->saveOrderPayment($data) ? (int) $data['id'] : 0;
};
/** One POST of an order's payments over REST; answers its status. */
$post = static fn (int $order, string $path, array $body): int => (int) $api->request('POST', "v1/alfa/orders/{$order}/payments{$path}", $body, raw: true)['status'];
$newest = static fn (int $order): int => (int) $scalar("SELECT MAX(id) FROM `{$p}alfa_order_payments` WHERE id_order = {$order}");
$ways = [
    'typed as completed at its first save' => static fn (int $o): int => $window($o, ['transaction_status' => 'completed']),
    'set completed in the payment window' => static fn (int $o): int => $window($o, ['id' => $window($o, ['transaction_status' => 'pending']), 'transaction_status' => 'completed']),
    'marked as paid with its button' => static function (int $o) use ($window, $post): int {
        $payment = $window($o, ['transaction_status' => 'pending']);

        return $post($o, "/{$payment}/actions/mark_paid", ['once' => 'paid-' . $payment]) === 200 ? $payment : 0;
    },
    'settled over REST' => static function (int $o) use ($window, $post): int {
        $payment = $window($o, ['transaction_status' => 'pending']);

        return $post($o, "/{$payment}/settle", ['to_status' => 'completed']) === 200 ? $payment : 0;
    },
    'added over REST as completed' => static fn (int $o): int => $post($o, '', ['id_payment_method' => $standard, 'amount' => '100.00', 'transaction_status' => 'completed']) === 200 ? $newest($o) : 0,
];
$corrections = [
    'in the payment window' => static fn (int $o, int $payment): bool => $window($o, ['id' => $payment, 'transaction_status' => 'cancelled']) === $payment,
    'over REST' => static fn (int $o, int $payment): bool => $post($o, "/{$payment}/settle", ['to_status' => 'cancelled']) === 200,
];
$status = static fn (int $payment): string => (string) $scalar("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$payment}");

foreach ($ways as $what => $complete) {
    foreach ($corrections as $where => $correct) {
        $id = $order($taking);
        $payment = DisputeKit::attempt(static fn () => $complete($id));
        $came = $status((int) $payment);
        $corrected = [$correct($id, (int) $payment), $status((int) $payment)];
        $k->check('[OE7] ★ a manual payment ' . $what . ', set cancelled ' . $where . ': it stays on its order, and the order is not deleted', [
            $came, $corrected, $row('payments', $id, (int) $payment), $delete([$id]), $exists($id),
        ], ['completed', [true, 'cancelled'], [false, 409, 1], [false, $kept($id, 'payment #' . $payment . ' (it was completed; now Cancelled)')], true]);
    }
}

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

// [OE9]
/** What staff read when they delete a payment or a parcel of an order: the one refusal, or '' when it went. */
$told = static function (string $of, int $order, int $id) use ($app, $model): string {
    $app->getMessageQueue(true);
    $done = $of === 'payment' ? $model()->deleteOrderPayment($id, $order) : $model()->deleteOrderShipment($id, $order);
    $said = array_column($app->getMessageQueue(true), 'message');

    return $done && $said === [] ? '' : html_entity_decode(implode(' | ', $said), ENT_QUOTES, 'UTF-8');
};
$write = static function (string $table, int $id, string $column, string $value) use ($db, $p): int {
    $db->setQuery("UPDATE `{$p}{$table}` SET {$column} = " . $db->quote($value) . " WHERE id = {$id}")->execute();

    return $id;
};
$back = static fn (int $payment, string $amount): int => (int) (PaymentLedger::refundPayment(paymentId: $payment, amount: $k->money($amount), options: ['reason' => 'part'])['refund_id'] ?? 0);
$id = $order($taking);
$asked = [];
$kinds = [];
$expect = static function (string $what, string $of, int $row, string $sentence) use (&$asked, &$kinds, $told, $id): void {
    $asked[$what] = $told($of, $id, $row);
    $kinds[$what] = $sentence;
};

// The order's 100.00 in parts: the ledger takes no payment beyond what is owed.
$collected = $pay($id, 'completed', amount: 10.0);
$expect('collected', 'payment', $collected, "Payment #{$collected} was not deleted: its money came in, so it stays on the order. If the money goes back to the customer, refund it. If it was recorded by mistake, set its status to Cancelled: the payment then stays on the order as cancelled, and the order can be cancelled but not deleted.");
$given = $write('alfa_order_payments', $pay($id, 'completed', amount: 5.0), 'transaction_status', 'refunded');
$expect('refunded', 'payment', $given, "Payment #{$given} was not deleted: its money came in and was refunded, so it stays on the order.");

// Before the provider's payments: while its plugin is not installed no refund of the order starts.
$payment = $pay($id, 'completed', amount: 20.0);
$refund = $back($payment, '10.00');
$expect('collected, with a refund', 'payment', $payment, "Payment #{$payment} was not deleted: its money came in, so it stays on the order. If the money goes back to the customer, refund it. If it was recorded by mistake, set its status to Cancelled: the payment then stays on the order as cancelled, and the order can be cancelled but not deleted.");
$expect('refund settled', 'payment', $refund, "Refund #{$refund} was not deleted: its money went back to the customer, so it stays on the order. If the payment provider reports that it failed, use its action Record failed refund.");
PaymentLedger::recordReversal(rowId: $refund, options: ['transaction_id' => 'ev_back_' . $k->run]);
$expect('refund reversed', 'payment', $refund, "Refund #{$refund} was not deleted: the payment provider reported that it failed after it was completed. The refund and the record of its failure both stay on the order.");
$reversal = (int) $scalar("SELECT id FROM `{$p}alfa_order_payments` WHERE id_reversed_payment = {$refund}");
$expect('reversal', 'payment', $reversal, "Reversal #{$reversal} was not deleted: it records money that came back to the shop, so it stays on the order.");

$held = $pay($id, 'authorized', $provider, amount: 5.0);
$expect('authorized', 'payment', $held, "Payment #{$held} was not deleted: the payment provider holds its money. Release the money with the payment's own actions; then the payment can be deleted.");
$once = $pay($id, 'completed', $provider, amount: 5.0);
PaymentLedger::update($once, ['id_order' => $id, 'transaction_status' => 'cancelled'], staff: true);
$expect('once', 'payment', $once, "Payment #{$once} was not deleted: it was completed before its status was changed (now: Cancelled), so it stays on the order.");
$typedHeld = $pay($id, 'authorized', amount: 5.0);
$expect('authorized by hand', 'payment', $typedHeld, "Payment #{$typedHeld} was not deleted: its status is Authorized, so its money is still expected. If it will not come in, set its status to Cancelled, then delete the payment.");
PaymentLedger::update($typedHeld, ['id_order' => $id, 'transaction_status' => 'cancelled'], staff: true);
$expect('authorized by hand, set cancelled', 'payment', $typedHeld, '');

$typed = $pay($id, 'completed', $provider, 'refund', 5.0);
PaymentLedger::update($typed, ['id_order' => $id, 'transaction_status' => 'failed']);
$expect('refund once', 'payment', $typed, "Refund #{$typed} was not deleted: it was completed before its status was changed (now: Failed), so it stays on the order.");

$open = (int) PaymentLedger::create([
    'id_order' => $id, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $standard, 'id_refunded_payment' => $collected,
]);
$expect('refund open', 'payment', $open, "Refund #{$open} was not deleted: it is not completed yet, and its amount is kept for it. If it will not be completed, set its status to Failed or Cancelled; then it can be deleted.");
PaymentLedger::update($open, ['id_order' => $id, 'transaction_status' => 'failed'], staff: true);
$expect('refund open, set failed', 'payment', $open, '');
$unlinked = $pay($id, 'pending', type: 'refund', amount: 5.0);
$expect('refund open that names no payment', 'payment', $unlinked, "Refund #{$unlinked} was not deleted: it is not completed yet, and its amount is kept for it. If it will not be completed, set its status to Failed or Cancelled; then it can be deleted.");
PaymentLedger::update($unlinked, ['id_order' => $id, 'transaction_status' => 'cancelled'], staff: true);
$expect('refund open that names no payment, set cancelled', 'payment', $unlinked, '');

// A payment whose history does not say that it was completed, as an order of an earlier version has it: the refund that
// names it is all that keeps it.
$named = $pay($id, 'completed', amount: 5.0);
$naming = (int) PaymentLedger::create([
    'id_order' => $id, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $standard, 'id_refunded_payment' => $named,
]);
$write('alfa_order_payments', $named, 'transaction_status', 'pending');
$expect('has a refund', 'payment', $named, "Payment #{$named} was not deleted: it has a refund (#{$naming}). If the refund did not go through, set its status to Failed or Cancelled, then delete the payment.");
PaymentLedger::update($naming, ['id_order' => $id, 'transaction_status' => 'failed'], staff: true);
$expect('has a refund, set failed', 'payment', $named, '');
$reported = (int) PaymentLedger::create([
    'id_order' => $id, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $standard, 'id_refunded_payment' => $collected,
]);
AccountColumns::plant($db, 'alfa_order_activity_log', ['id_order' => $id, 'event' => PaymentLedger::EVENT_REFUND_UNRECONCILED, 'entity_id' => $reported, 'context' => '{}']);
$expect('refund reported', 'payment', $reported, "Refund #{$reported} was not deleted: a provider refund report about it is still open. Settle the report in the order's payments; it decides what becomes of the refund.");

$disputed = $pay($id, 'completed', amount: 20.0);
$case = $dispute($disputed, static fn (DisputeLedger $d): DisputeLedger => $d->lost(), '20.00');
$taken = (int) $scalar("SELECT id FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$disputed} AND payment_type = 'chargeback'");
$expect('chargeback', 'payment', $taken, "Chargeback #{$taken} was not deleted: it records money the customer's bank took back, so it stays on the order. If the bank decides for the shop, record that on the dispute.");
$expect('disputed', 'payment', $disputed, "Payment #{$disputed} was not deleted: it is disputed (dispute #{$case}), so it stays on the order as the record of the case.");
$db->setQuery("DELETE FROM `{$p}alfa_order_disputes` WHERE id = {$case}")->execute();
$expect('charged back', 'payment', $disputed, "Payment #{$disputed} was not deleted: the customer's bank took money of it back (chargeback), so it stays on the order.");

$sent = $parcel($id, 'shipped');
ShipmentLedger::update($sent, ['id_order' => $id, 'status' => 'on_hold'], entered: true);
$expect('parcel that left', 'shipment', $sent, "Shipment #{$sent} was not deleted: it left the shop, so it stays on the order (its status now: On Hold). If it was recorded by mistake, set its status to Cancelled.");
ShipmentLedger::update($sent, ['id_order' => $id, 'status' => 'cancelled'], entered: true);
$expect('parcel that left, cancelled', 'shipment', $sent, "Shipment #{$sent} was not deleted: it was recorded as having left the shop before it was cancelled, so it stays on the order.");
$none = $write('alfa_order_shipments', $parcel($id), 'status', '');
$expect('parcel with no status', 'shipment', $none, "Shipment #{$none} was not deleted: it has no status, so it is not known whether it left the shop. If it did not, set its status to Cancelled, then delete it.");
$strange = $write('alfa_order_shipments', $parcel($id), 'status', 'lost_at_sea');
$expect('parcel of an unknown status', 'shipment', $strange, "Shipment #{$strange} was not deleted: Alfa Commerce does not know its status (lost_at_sea), so it is not known whether it left the shop. If it did not, set its status to Cancelled, then delete it.");
ShipmentLedger::update($strange, ['id_order' => $id, 'status' => 'cancelled'], entered: true);
$expect('parcel of an unknown status, set cancelled', 'shipment', $strange, '');
$k->check('[OE9] ★ what staff read when a payment, a refund or a parcel is not deleted, each in its own sentence of the language file', $asked, $kinds);

$app->getMessageQueue(true);
$k->check('[OE9] ★ a payment that is not there any more: not deleted, and said so', [PaymentLedger::delete($strange + 900000, $id, writer: 'standard'), array_column($app->getMessageQueue(true), 'message')], [
    false, ['Payment #' . ($strange + 900000) . ' was not deleted: it no longer exists. Open the order again to see its payments.'],
]);

// [OE10] The run's own table takes a status and a type its columns do not name.
$db->setQuery("ALTER TABLE `{$p}alfa_order_payments` MODIFY transaction_status varchar(20) NOT NULL, MODIFY payment_type varchar(20) NOT NULL")->execute();
$id = $order($taking);
$statuses = [...PaymentLedger::allStatuses(), 'on_approval', ''];
$going = [
    'payment' => ['pending', 'failed', 'cancelled'],
    'authorization' => ['pending', 'failed', 'cancelled'],
    'refund' => ['failed', 'cancelled'],
    '' => [],
];
$judged = [];
$expected = [];

foreach ($going as $type => $go) {
    foreach (['by hand' => 'standard', 'of no method' => '', 'of a provider' => 'zprovider'] as $whose => $element) {
        foreach ($statuses as $state) {
            $what = trim(($type ?: 'no type') . ' ' . $whose . ': ' . ($state ?: 'no status'));
            AccountColumns::plant($db, 'alfa_order_payments', [
                'id_order' => $id, 'payment_type' => $type, 'transaction_status' => $state, 'amount' => '5.00', 'id_payment_method' => $standard,
                'payment_method_type' => $element, 'id_currency' => (int) $k->currency->getId(),
            ]);
            $one = $newest($id);
            $keeps = OrderEvidence::refusal(orderIds: [$id]) !== null;
            $judged[$what] = ['keeps its order' => $keeps, 'stays itself' => $told('payment', $id, $one) !== ''];
            // A provider's payment or authorization is put to its plugin before its delete: this one's is not installed.
            $unasked = $element === 'zprovider' && \in_array($type, ['payment', 'authorization'], true);
            $expected[$what] = ['keeps its order' => !\in_array($state, $go, true), 'stays itself' => !\in_array($state, $go, true) || $unasked];
            $db->setQuery("DELETE FROM `{$p}alfa_order_payments` WHERE id = {$one}")->execute();
        }
    }
}

$k->check('[OE10] ★ a payment row is deleted exactly when it does not keep its order, whatever its kind, its status and who took it; a provider\'s payment whose plugin is not installed stays until it can be asked', $judged, $expected);

$asked = [];
$kinds = [];
// The money the refunds below return.
$pay($id, 'completed', amount: 20.0);

foreach ([
    ['payment', '', 'Payment #%d was not deleted: it has no status, so it is not known whether its money came in. If it did not, set its status to Cancelled, then delete it.'],
    ['payment', 'on_approval', 'Payment #%d was not deleted: Alfa Commerce does not know its status (on_approval), so it is not known whether its money came in. If it did not, set its status to Cancelled, then delete it.'],
    ['refund', '', 'Refund #%d was not deleted: it has no status, so it is not known whether its money went back to the customer. If it did not, set its status to Cancelled, then delete it.'],
    ['refund', 'on_approval', 'Refund #%d was not deleted: Alfa Commerce does not know its status (on_approval), so it is not known whether its money went back to the customer. If it did not, set its status to Cancelled, then delete it.'],
] as [$type, $state, $sentence]) {
    $one = $write('alfa_order_payments', $pay($id, 'pending', type: $type, amount: 5.0), 'transaction_status', $state);
    $expect($type . ': ' . ($state ?: 'no status'), 'payment', $one, sprintf($sentence, $one));
    PaymentLedger::update($one, ['id_order' => $id, 'transaction_status' => 'cancelled'], staff: true);
    $expect($type . ': ' . ($state ?: 'no status') . ', set cancelled', 'payment', $one, '');
}

$one = $write('alfa_order_payments', $pay($id, 'pending', amount: 5.0), 'payment_type', '');
$expect('no type', 'payment', $one, "Payment #{$one} was not deleted: it has no type, so it is not known whether it is a payment or a refund. Choose its type and save it.");
$typed = ['id' => $one, 'id_order' => $id, 'payment_type' => 'payment'];
$k->check('[OE10] a payment with no type takes one in the payment window', $model()->saveOrderPayment($typed), true);
$expect('no type, its type chosen', 'payment', $one, '');
$k->check('[OE10] ★ what staff read about a row with no status, an unknown one or no type, and that it goes once that is corrected', $asked, $kinds);

// [OE11]
/** Documents of an order, numbered from 1 after the order. */
$documents = static function (int $order, int $many) use ($db, $k): array {
    $ids = [];

    for ($one = 1; $one <= $many; $one++) {
        $where = AccountColumns::plant($db, 'alfa_documents', ['id_order' => $order, 'doc_type' => 'invoice', 'status' => DocumentHelper::STATUS_ISSUED, 'number_formatted' => 'EV-' . $order . '-' . $one, 'id_currency' => (int) $k->currency->getId()]);
        $ids[] = (int) preg_replace('/\D+/', '', $where);
    }

    return $ids;
};
/** The first documents of an order as its refusal names them. */
$first = static fn (int $order, int $many): string => implode(', ', array_map(static fn (int $one): string => "document EV-{$order}-{$one}", range(1, $many)));

$id = $order($taking);
$documents($id, 100);
$sent = $parcel($id, 'shipped');
$payment = $pay($id, 'completed');
$case = $dispute($payment);
$sentence = $kept($id, "payment #{$payment} (Completed), dispute #{$case} (Open), shipment #{$sent} (Shipped), " . $first($id, 2) . ' and 98 more');
$k->check('[OE11] ★ an order with a hundred documents: the money, the dispute and the parcel first, five records and how many more, by the model and over REST', [
    $delete([$id]), $ask('v1/alfa/orders/' . $id),
], [[false, $sentence], [409, $sentence]]);

$id = $order($taking);
$documents($id, 5);
$five = $delete([$id]);
CustomerCreditLedger::spendOnOrder(order: $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$id}")->loadObject(), amount: '30.00');
$db->setQuery("DELETE FROM `{$p}alfa_order_payments` WHERE id_order = {$id}")->execute();
$k->check('[OE11] ★ five records are all named; a sixth, the credit the order holds, is named first, and one document is left to say', [$five, $delete([$id])], [
    [false, $kept($id, $first($id, 5))],
    [false, $kept($id, "money from the customer's credit account, " . $first($id, 4) . ' and 1 more')],
]);

$paid = [];

for ($one = 1; $one <= 12; $one++) {
    $o = $order($taking);
    $paid[$o] = $pay($o, 'completed');
}

$free = $order($taking);
/** The refusal of a selection that holds these paid orders, and what it says of the ones it does not name. */
$selection = static fn (array $orders, string $more): string => 'None of the selected orders were deleted. '
    . implode(' ', array_map(static fn (int $o): string => "Order #{$o} has payment #{$paid[$o]} (Completed).", $orders)) . $more . ' ' . $rule
    . ' It can be cancelled, not deleted. The other selected orders can be deleted on their own.';
$orders = array_keys($paid);
$ten = \array_slice($orders, 0, 10);
$k->check('[OE11] ★ twelve paid orders and a free one: ten are named, then how many more and how many in all; nothing is deleted', [$delete([$free, ...$orders]), $exists($free)], [
    [false, $selection($ten, ' 2 more of the selected orders have such records, 12 in all.')], true,
]);
$asks = static fn (array $orders): ?string => OrderEvidence::refusal(orderIds: $orders, selected: \count($orders))?->plain;
$nowhere = range(2000000000, 2000000599);
$k->check('[OE11] ★ ten are all named, one more is said as one, an order asked twice counts once, and one of hundreds is found wherever it stands', [
    $asks($ten), $asks(\array_slice($orders, 0, 11)), $asks([...$ten, ...$nowhere, ...$ten]), $asks([$orders[0], ...$nowhere, $orders[1]]), $asks([...$nowhere, $free]),
], [
    $selection($ten, ''), $selection($ten, ' 1 more of the selected orders has such records, 11 in all.'), $selection($ten, ''), $selection([$orders[0], $orders[1]], ''), null,
]);

// [OE12]
$id = $order($taking);
$line = (int) $scalar("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$id}");

foreach ($documents($id, 7) as $document) {
    AccountColumns::plant($db, 'alfa_document_items', ['id_document' => $document, 'id_order_item' => $line]);
}

$app->getMessageQueue(true);
$m = $model();
$removed = $m->deleteOrderItem($line, $id);
$said = array_column($app->getMessageQueue(true), 'message');
$rest = $api->request('DELETE', "v1/alfa/orders/{$id}/lines/{$line}", raw: true);
$sentence = 'This line cannot be removed: it appears on sales documents (' . implode(', ', array_map(static fn (int $one): string => "EV-{$id}-{$one}", range(1, 5))) . ' and 2 more), which must keep pointing at it.';
$k->check('[OE12] ★ an order line on seven documents is not removed, on the order screen and over REST (409): five are named and how many more; the line is there', [
    $removed, (string) $m->getError(), $said, (int) $rest['status'], ApiCall::errorTitle($rest), (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id = {$line}"),
], [false, $sentence, [$sentence], 409, $sentence, 1]);
$k->check('[OE12] ★ the one writer of the list: none, one and five as they are, a sixth as 1 more, whatever stands between two', [
    StaffWords::few([]), StaffWords::few([3]), StaffWords::few(range(3, 7), ', #'), StaffWords::few(range(3, 8), ', #'), StaffWords::few(range(3, 102)),
], ['', '3', '3, #4, #5, #6, #7', '3, #4, #5, #6, #7 and 1 more', '3, 4, 5, 6, 7 and 95 more']);

$k->finish();

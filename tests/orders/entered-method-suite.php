<?php

/**
 * A PAYMENT OR A PARCEL ENTERED BY HAND NAMES A METHOD THE SHOP HAS.
 *
 * The REST API's order operations took a shipping method or a payment method that does not exist (POST and PATCH
 * orders/:id/shipments, POST orders/:id/payments): the row was written on it and recorded no plugin, so no plugin
 * acted on it, and a PATCH of a parcel with method 0 wrote 0 beside the plugin the parcel recorded. A payment sent
 * without a method was not recorded and answered 500. The order screen lists the shop's methods, and a form sent
 * after its method was deleted wrote the same row. The order model, where the order screen, the REST operations and
 * the one-call create write a payment and a parcel, now refuses an id that is no method of the shop
 * (MethodState::of() answers MISSING), and the REST operations answer 422 at the key. The one-call create's own refusals are in
 * api/order-one-call-rest-suite.php [OC3].
 *
 * A METHOD OF THE SHOP IS NAMED BY ITS STATE. The order screen's payment form and shipment form listed the methods of
 * every state, the archived ones and those in the trash with nothing telling them apart, and the save and the REST
 * operations took a method of any state. They now follow the one rule of the record pickers, as the product form's
 * lists do (MethodState::refusing()): [EM8] to [EM10].
 *
 *   [EM1] ★ POST orders/:id/shipments with an id that is no shipping method, and with 0: 422 at /id_shipment_method,
 *         the sentence; without the key, and with null: 422 saying it is needed; no parcel is written.
 *   [EM2] ★ PATCH orders/:id/shipments/:id with an id that is no shipping method, and with 0: 422 at
 *         /id_shipment_method; nothing of the PATCH is written, its other fields included.
 *   [EM3] ★ POST orders/:id/payments with an id that is no payment method, and with 0: 422 at /id_payment_method;
 *         without the key, and with null: 422 saying it is needed (500 before); no payment is written.
 *   [EM4] ★ kept: a payment and a parcel on a method of the shop, an unpublished one included and an id sent as
 *         text, record its name and its plugin; a parcel is moved to another method of the shop, and a PATCH
 *         without the key, or with null, leaves the parcel on its method.
 *   [EM5] ★ the order screen's save: a new parcel, a parcel's change, a new payment and a payment's change that name
 *         an id that is no method are refused with the sentence; nothing is written.
 *   [EM6] ★ the same save on an id of 0 or below, or on what is no whole number (a post made by hand), is refused
 *         with the sentence and writes nothing; a change that names no method, and one that names its method by its
 *         id as text, are saved.
 *   [EM7] ★ the plugin a parcel records is the one it was booked with: a save on the same method after the
 *         method was given another plugin keeps it (the order screen's save and a PATCH; the next save wrote the
 *         method's new plugin, so the first plugin was no longer asked before a delete or a cancel and its actions
 *         left the parcel), a save that names a plugin itself writes none, a move to another method records that
 *         method's plugin, and a parcel that records none takes its method's.
 *   [EM8] ★ the order screen's two forms list the methods by the one rule of the record pickers: the published
 *         ones plainly, the unpublished ones marked, an archived one or one in the trash only on the payment or the
 *         shipment that is on it, marked, and on a new payment of an order that is on it (the form opens on the
 *         order's method); before, both forms listed the methods of every state with nothing telling them apart.
 *   [EM9] ★ the order screen's save holds every write to that choice: a new payment or shipment, and the change of
 *         one, on an archived method or one in the trash that it is not on is refused in the pickers' sentence,
 *         naming the method with its state, and writes nothing; the row that is on such a method keeps it on a
 *         save, a new row takes it when its order is on it, and a shipment moved off it cannot be moved back.
 *   [EM10] ★ the REST operations the same: 422 at the key with their sentence, nothing written; the row on such a
 *         method, and a new payment of an order on it, are saved.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/entered-method-suite.php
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

use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

$k = new DisputeKit('entered method', run: 'zentmethod');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$method = $k->method();
$order = $k->order($method, 1000.0);
$second = OwnMethods::shipment(['type' => 'standard', 'name' => 'Second ' . $k->run, 'params' => []]);
$resting = OwnMethods::shipment(['type' => 'standard', 'name' => 'Resting ' . $k->run, 'params' => [], 'state' => 0]);
$carrierName = $k->name . ' carrier';

// An id no method of either kind holds: above every id of the run's range.
$none = 2000000001;

$parcels = static fn (): array => $db->setQuery("SELECT id, CAST(COALESCE(id_shipment_method, 0) AS CHAR), COALESCE(shipment_method_type, ''), COALESCE(shipment_method_name, ''), COALESCE(tracking_number, '') FROM `{$p}alfa_order_shipments` WHERE id_order = {$order} ORDER BY id")->loadRowList();
$payments = static fn (): array => $db->setQuery("SELECT id, CAST(COALESCE(id_payment_method, 0) AS CHAR), COALESCE(payment_method_type, ''), COALESCE(payment_method, ''), COALESCE(note, '') FROM `{$p}alfa_order_payments` WHERE id_order = {$order} ORDER BY id")->loadRowList();
$parcelOf = static fn (int $id): ?array => $db->setQuery("SELECT CAST(COALESCE(id_shipment_method, 0) AS CHAR), COALESCE(shipment_method_type, ''), COALESCE(shipment_method_name, ''), COALESCE(tracking_number, '') FROM `{$p}alfa_order_shipments` WHERE id = {$id}")->loadRow();
$paymentOf = static fn (int $id): ?array => $db->setQuery("SELECT CAST(COALESCE(id_payment_method, 0) AS CHAR), COALESCE(payment_method_type, ''), COALESCE(payment_method, ''), COALESCE(note, '') FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadRow();
$newest = static fn (array $rows): array => \array_slice($rows[array_key_last($rows)], 1);

$api = ApiCall::open($db, (string) $app->get('secret'));
$base = 'v1/alfa/orders/' . $order;

/** One REST call's refusal: [status, pointer, title]. */
$refusal = static fn (array $answer): array => [
    (int) $answer['status'],
    (string) ($answer['json']['errors'][0]['source']['pointer'] ?? ''),
    ApiCall::errorTitle($answer),
];
$notShipping = [422, '/id_shipment_method', 'id_shipment_method must be the id of a shipping method of the shop. Nothing was saved.'];
$notPayment = [422, '/id_payment_method', 'id_payment_method must be the id of a payment method of the shop. Nothing was saved.'];
$shippingNeeded = [422, '/id_shipment_method', 'id_shipment_method is required. Nothing was saved.'];
$paymentNeeded = [422, '/id_payment_method', 'id_payment_method is required. Nothing was saved.'];

// [EM1]
$before = $parcels();
$got = [];

foreach (['an id that is no method' => ['id_shipment_method' => $none], '0' => ['id_shipment_method' => 0], 'without the key' => [], 'null' => ['id_shipment_method' => null]] as $what => $named) {
    $got[$what] = $refusal($api->request('POST', $base . '/shipments', $named + ['tracking_number' => 'EM1-' . $k->run], raw: true));
}

$k->check('[EM1] ★ POST a parcel on an id that is no shipping method, and on 0: 422 at /id_shipment_method; without one: 422 saying it is needed', $got, [
    'an id that is no method' => $notShipping, '0' => $notShipping, 'without the key' => $shippingNeeded, 'null' => $shippingNeeded,
]);
$k->check('[EM1] ★ no parcel is written', $parcels(), $before);

// [EM2]
$x = (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending']);
$stood = $parcelOf($x);
$got = [];

foreach (['an id that is no method' => $none, '0' => 0] as $what => $id) {
    $got[$what] = [$refusal($api->request('PATCH', $base . '/shipments/' . $x, ['id_shipment_method' => $id, 'tracking_number' => 'EM2-' . $k->run], raw: true)), $parcelOf($x)];
}

$k->check('[EM2] ★ PATCH a parcel to an id that is no shipping method, and to 0: 422 at /id_shipment_method, nothing of the PATCH written', $got, [
    'an id that is no method' => [$notShipping, $stood], '0' => [$notShipping, $stood],
]);

// [EM3]
$before = $payments();
$got = [];

foreach (['an id that is no method' => ['id_payment_method' => $none], '0' => ['id_payment_method' => 0], 'without the key' => [], 'null' => ['id_payment_method' => null]] as $what => $named) {
    $got[$what] = $refusal($api->request('POST', $base . '/payments', $named + ['amount' => '1.00', 'note' => 'EM3-' . $k->run], raw: true));
}

$k->check('[EM3] ★ POST a payment on an id that is no payment method, and on 0: 422 at /id_payment_method; without one: 422 saying it is needed', $got, [
    'an id that is no method' => $notPayment, '0' => $notPayment, 'without the key' => $paymentNeeded, 'null' => $paymentNeeded,
]);
$k->check('[EM3] ★ no payment is written', $payments(), $before);

// [EM4]
$methodName = 'Dispute suite ' . $k->run;
$got = [];
$answer = $api->request('POST', $base . '/payments', ['amount' => '1.00', 'id_payment_method' => $method, 'note' => 'EM4 unpublished'], raw: true);
$got['a payment on an unpublished method'] = [(int) $answer['status'], $newest($payments())];
$answer = $api->request('POST', $base . '/shipments', ['id_shipment_method' => $k->carrier, 'tracking_number' => 'EM4-A'], raw: true);
$got['a parcel on a method'] = [(int) $answer['status'], $newest($parcels())];
$answer = $api->request('POST', $base . '/shipments', ['id_shipment_method' => (string) $resting, 'tracking_number' => 'EM4-B'], raw: true);
$got['a parcel on an unpublished method, its id as text'] = [(int) $answer['status'], $newest($parcels())];
$answer = $api->request('PATCH', $base . '/shipments/' . $x, ['id_shipment_method' => $second, 'tracking_number' => 'EM4-C'], raw: true);
$got['a parcel moved to another method'] = [(int) $answer['status'], $parcelOf($x)];
$answer = $api->request('PATCH', $base . '/shipments/' . $x, ['tracking_number' => 'EM4-D'], raw: true);
$got['a parcel changed without the key'] = [(int) $answer['status'], $parcelOf($x)];
$answer = $api->request('PATCH', $base . '/shipments/' . $x, ['id_shipment_method' => null, 'tracking_number' => 'EM4-E'], raw: true);
$got['a parcel changed with null'] = [(int) $answer['status'], $parcelOf($x)];

$k->check('[EM4] ★ kept: a payment and a parcel on a method of the shop, an unpublished one included, a move, and a change that names no method', $got, [
    'a payment on an unpublished method' => [200, [(string) $method, 'standard', $methodName, 'EM4 unpublished']],
    'a parcel on a method' => [200, [(string) $k->carrier, 'standard', $carrierName, 'EM4-A']],
    'a parcel on an unpublished method, its id as text' => [200, [(string) $resting, 'standard', 'Resting ' . $k->run, 'EM4-B']],
    'a parcel moved to another method' => [200, [(string) $second, 'standard', 'Second ' . $k->run, 'EM4-C']],
    'a parcel changed without the key' => [200, [(string) $second, 'standard', 'Second ' . $k->run, 'EM4-D']],
    'a parcel changed with null' => [200, [(string) $second, 'standard', 'Second ' . $k->run, 'EM4-E']],
]);

// [EM5]
$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** One save of the order screen's: [saved, what staff read]. */
$save = static function (string $write, array $data) use ($app, $model): array {
    $app->getMessageQueue(true);
    $saved = $model()->$write($data);

    return [$saved, html_entity_decode(implode(' ', array_column($app->getMessageQueue(true), 'message')), ENT_QUOTES, 'UTF-8')];
};
$y = (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending']);
$pending = (int) PaymentLedger::create(['id_order' => $order, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $method, 'note' => 'EM5']);
$noShipping = sprintf(Text::_('COM_ALFA_ORDER_SHIPMENT_METHOD_UNKNOWN'), $none);
$noPayment = sprintf(Text::_('COM_ALFA_ORDER_PAYMENT_METHOD_UNKNOWN'), $none);
$before = [$parcels(), $payments()];
$got = [
    'a new parcel' => $save('saveOrderShipment', ['id' => 0, 'id_order' => $order, 'id_shipment_method' => $none, 'status' => 'pending', 'tracking_number' => 'EM5-A']),
    'a parcel\'s change' => $save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => $none, 'tracking_number' => 'EM5-B']),
    'a new payment' => $save('saveOrderPayment', ['id' => 0, 'id_order' => $order, 'id_payment_method' => $none, 'amount' => '1.00', 'payment_type' => 'payment', 'transaction_status' => 'pending', 'note' => 'EM5-C']),
    'a payment\'s change' => $save('saveOrderPayment', ['id' => $pending, 'id_order' => $order, 'id_payment_method' => $none, 'note' => 'EM5-D']),
];

$k->check('[EM5] ★ the order screen\'s save of a parcel or a payment on an id that is no method is refused with the sentence', $got, [
    'a new parcel' => [false, $noShipping], 'a parcel\'s change' => [false, $noShipping],
    'a new payment' => [false, $noPayment], 'a payment\'s change' => [false, $noPayment],
]);
$k->check('[EM5] ★ nothing is written', [$parcels(), $payments()], $before);

// [EM6] The order screen posts text, and a post made by hand carries anything.
$noShippingWith = static fn (int $id): string => sprintf(Text::_('COM_ALFA_ORDER_SHIPMENT_METHOD_UNKNOWN'), $id);
$noPaymentWith = static fn (int $id): string => sprintf(Text::_('COM_ALFA_ORDER_PAYMENT_METHOD_UNKNOWN'), $id);
$before = [$parcels(), $payments()];
$got = [
    'a parcel\'s change to 0' => $save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => '0', 'tracking_number' => 'EM6-A']),
    'a parcel\'s change to an id below 0' => $save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => '-5', 'tracking_number' => 'EM6-B']),
    'a new parcel on text that is no number' => $save('saveOrderShipment', ['id' => 0, 'id_order' => $order, 'id_shipment_method' => '1 or 2', 'status' => 'pending', 'tracking_number' => 'EM6-C']),
    'a new payment on an id below 0' => $save('saveOrderPayment', ['id' => 0, 'id_order' => $order, 'id_payment_method' => -5, 'amount' => '1.00', 'payment_type' => 'payment', 'transaction_status' => 'pending', 'note' => 'EM6-D']),
    'a payment\'s change to 0' => $save('saveOrderPayment', ['id' => $pending, 'id_order' => $order, 'id_payment_method' => 0, 'note' => 'EM6-E']),
    'a payment\'s change to a list' => $save('saveOrderPayment', ['id' => $pending, 'id_order' => $order, 'id_payment_method' => [(string) $method], 'note' => 'EM6-F']),
];

$k->check('[EM6] ★ the order screen\'s save on an id of 0 or below, or on what is no whole number, is refused with the sentence', $got, [
    'a parcel\'s change to 0' => [false, $noShippingWith(0)], 'a parcel\'s change to an id below 0' => [false, $noShippingWith(-5)],
    'a new parcel on text that is no number' => [false, $noShippingWith(0)],
    'a new payment on an id below 0' => [false, $noPaymentWith(-5)], 'a payment\'s change to 0' => [false, $noPaymentWith(0)],
    'a payment\'s change to a list' => [false, $noPaymentWith(0)],
]);
$k->check('[EM6] ★ nothing is written', [$parcels(), $payments()], $before);
$got = [
    'a payment\'s change that names no method' => [$save('saveOrderPayment', ['id' => $pending, 'id_order' => $order, 'note' => 'EM6 kept']), $paymentOf($pending)],
    'a parcel\'s change on its method\'s id as text' => [$save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => (string) $k->carrier, 'tracking_number' => 'EM6 kept']), $parcelOf($y)],
];
$k->check('[EM6] ★ kept: a change that names no method, and one that names its method by its id as text', $got, [
    'a payment\'s change that names no method' => [[true, ''], [(string) $method, 'standard', $methodName, 'EM6 kept']],
    'a parcel\'s change on its method\'s id as text' => [[true, ''], [(string) $k->carrier, 'standard', $carrierName, 'EM6 kept']],
]);

// [EM7] The plugin a parcel records is the one it was booked with: it moves with the method, never with a later
// change of the method's own plugin. The run's two methods are given another plugin under the parcel.
$z = (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending']);
$db->setQuery("UPDATE `{$p}alfa_shipments` SET `type` = 'zentgiven' WHERE id = " . (int) $k->carrier)->execute();
$db->setQuery("UPDATE `{$p}alfa_shipments` SET `type` = 'zentsecond' WHERE id = " . (int) $second)->execute();
$got = [];
$got['the order screen\'s save on the same method'] = [$save('saveOrderShipment', ['id' => $z, 'id_order' => $order, 'id_shipment_method' => (string) $k->carrier, 'tracking_number' => 'EM7-A'])[0], $parcelOf($z)];
$answer = $api->request('PATCH', $base . '/shipments/' . $z, ['id_shipment_method' => $k->carrier, 'tracking_number' => 'EM7-B'], raw: true);
$got['a PATCH on the same method'] = [(int) $answer['status'], $parcelOf($z)];
$got['a save that names a plugin itself'] = [$save('saveOrderShipment', ['id' => $z, 'id_order' => $order, 'shipment_method_type' => 'zentposted', 'tracking_number' => 'EM7-C'])[0], $parcelOf($z)];
$answer = $api->request('PATCH', $base . '/shipments/' . $z, ['id_shipment_method' => $second, 'tracking_number' => 'EM7-D'], raw: true);
$got['moved to another method'] = [(int) $answer['status'], $parcelOf($z)];
$db->setQuery("UPDATE `{$p}alfa_order_shipments` SET shipment_method_type = '' WHERE id = " . $y)->execute();
$got['a parcel that records no plugin, saved on its method'] = [$save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => (string) $k->carrier, 'tracking_number' => 'EM7-E'])[0], $parcelOf($y)];

$k->check('[EM7] ★ (changelog: a parcel keeps the plugin it was booked with when it is saved after its shipping method was given another plugin) the plugin a parcel records moves with its method only, and fills a parcel that records none', $got, [
    'the order screen\'s save on the same method' => [true, [(string) $k->carrier, 'standard', $carrierName, 'EM7-A']],
    'a PATCH on the same method' => [200, [(string) $k->carrier, 'standard', $carrierName, 'EM7-B']],
    'a save that names a plugin itself' => [true, [(string) $k->carrier, 'standard', $carrierName, 'EM7-C']],
    'moved to another method' => [200, [(string) $second, 'zentsecond', 'Second ' . $k->run, 'EM7-D']],
    'a parcel that records no plugin, saved on its method' => [true, [(string) $k->carrier, 'zentgiven', $carrierName, 'EM7-E']],
]);

// [EM8] to [EM10] A method of the shop is named by its state. Four methods of the run are in service while the rows
// on them are made: an order placed with one payment method and sent with one carrier, another with the other two.
// Then one of each kind is archived and one of each put in the trash.
$oldCarrier = OwnMethods::shipment(['type' => 'standard', 'name' => 'Old carrier ' . $k->run, 'params' => []]);
$binCarrier = OwnMethods::shipment(['type' => 'standard', 'name' => 'Bin carrier ' . $k->run, 'params' => []]);
$oldMethod = OwnMethods::payment(['type' => 'standard', 'name' => 'Old method ' . $k->run, 'params' => []]);
$binMethod = OwnMethods::payment(['type' => 'standard', 'name' => 'Bin method ' . $k->run, 'params' => []]);
$oldOrder = $k->order($oldMethod, 100.0);
$binOrder = $k->order($binMethod, 100.0);
$onOld = (int) ShipmentLedger::create(['id_order' => $oldOrder, 'id_shipment_method' => $oldCarrier, 'status' => 'pending']);
$onBin = (int) ShipmentLedger::create(['id_order' => $binOrder, 'id_shipment_method' => $binCarrier, 'status' => 'pending']);
$paidOld = (int) PaymentLedger::create(['id_order' => $oldOrder, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $oldMethod, 'note' => 'EM8 old']);
$paidBin = (int) PaymentLedger::create(['id_order' => $binOrder, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $binMethod, 'note' => 'EM8 bin']);
$db->setQuery("UPDATE `{$p}alfa_shipments` SET state = IF(id = {$oldCarrier}, 2, -2) WHERE id IN ({$oldCarrier}, {$binCarrier})")->execute();
$db->setQuery("UPDATE `{$p}alfa_payments` SET state = IF(id = {$oldMethod}, 2, -2) WHERE id IN ({$oldMethod}, {$binMethod})")->execute();
$methodsOf = static fn (int $id): array => array_map('intval', (array) $db->setQuery("SELECT COALESCE(id_payment_method, 0), COALESCE(id_shipment_method, 0) FROM `{$p}alfa_orders` WHERE id = " . $id)->loadRow());

$k->check('[EM8] the run: the first order is on methods in service, one order on the archived method and carrier, one on those in the trash', [
    $methodsOf($order)[0], $methodsOf($oldOrder), $methodsOf($binOrder),
], [$method, [$oldMethod, $oldCarrier], [$binMethod, $binCarrier]]);

$mark = static fn (string $name, string $state): string => $name . ' (' . Text::_('COM_ALFA_PICKER_MARK_' . $state) . ')';
$carriers = [$k->carrier, $second, $resting, $oldCarrier, $binCarrier];
$methods = [$method, $oldMethod, $binMethod];

/**
 * The run's methods the order screen's form offers for a payment or a shipment, the form made as the view makes it
 * (the row, the order, the form): each method's text as the list's option holds it, with ", disabled" for one that
 * cannot be chosen and ", selected" for the one the list opens on (the field's value).
 */
$offers = static function (string $kind, int $orderId, int $rowId, array $of) use ($model): array {
    $screen = $model();
    $row = match (true) {
        $rowId < 1 => [],
        $kind === 'payment' => $screen->getPaymentData($rowId),
        default => $screen->getShipmentData($rowId),
    };
    $screen->getItem($orderId);
    $field = ($kind === 'payment' ? $screen->getPaymentForm($row) : $screen->getShipmentForm($row))->getField('id_' . $kind . '_method');
    $listed = [];

    foreach ($field->options as $option) {
        $option = (array) $option;
        $id = (int) ($option['value'] ?? 0);

        if (\in_array($id, $of, true)) {
            $listed[$id] = trim((string) ($option['text'] ?? '')) . (!empty($option['disable']) ? ', disabled' : '') . ((string) $field->value === (string) $id ? ', selected' : '');
        }
    }

    ksort($listed);

    return $listed;
};
/** The same list as it is expected, in the order of the methods' ids. */
$inOrder = static function (array $listed): array {
    ksort($listed);

    return $listed;
};
$inService = [$k->carrier => $carrierName, $second => 'Second ' . $k->run, $resting => $mark('Resting ' . $k->run, 'UNPUBLISHED')];

$k->check('[EM8] ★ (changelog: the order screen\'s payment and shipment forms offer the methods by their state) the shipment form lists the published carriers plainly and the unpublished one marked; the archived one and the one in the trash only on the shipment that is on it, marked', [
    'a new shipment' => $offers('shipment', $order, 0, $carriers),
    'a shipment on a carrier in service' => $offers('shipment', $order, $y, $carriers),
    'the shipment on the archived carrier' => $offers('shipment', $oldOrder, $onOld, $carriers),
    'the shipment on the carrier in the trash' => $offers('shipment', $binOrder, $onBin, $carriers),
], [
    'a new shipment' => $inOrder($inService),
    'a shipment on a carrier in service' => $inOrder([$k->carrier => $carrierName . ', selected'] + $inService),
    'the shipment on the archived carrier' => $inOrder($inService + [$oldCarrier => $mark('Old carrier ' . $k->run, 'ARCHIVED') . ', selected']),
    'the shipment on the carrier in the trash' => $inOrder($inService + [$binCarrier => $mark('Bin carrier ' . $k->run, 'TRASHED') . ', selected']),
]);
$k->check('[EM8] ★ (changelog: the order screen\'s payment and shipment forms offer the methods by their state) the payment form the same: a new payment opens on its order\'s method, an archived one or one in the trash listed only while the order or the payment is on it', [
    'a new payment of the first order' => $offers('payment', $order, 0, $methods),
    'a payment of the first order' => $offers('payment', $order, $pending, $methods),
    'a new payment of the order on the archived method' => $offers('payment', $oldOrder, 0, $methods),
    'the payment on the archived method' => $offers('payment', $oldOrder, $paidOld, $methods),
    'the payment on the method in the trash' => $offers('payment', $binOrder, $paidBin, $methods),
], [
    'a new payment of the first order' => [$method => $mark($methodName, 'UNPUBLISHED') . ', selected'],
    'a payment of the first order' => [$method => $mark($methodName, 'UNPUBLISHED') . ', selected'],
    'a new payment of the order on the archived method' => $inOrder([$method => $mark($methodName, 'UNPUBLISHED'), $oldMethod => $mark('Old method ' . $k->run, 'ARCHIVED') . ', selected']),
    'the payment on the archived method' => $inOrder([$method => $mark($methodName, 'UNPUBLISHED'), $oldMethod => $mark('Old method ' . $k->run, 'ARCHIVED') . ', selected']),
    'the payment on the method in the trash' => $inOrder([$method => $mark($methodName, 'UNPUBLISHED'), $binMethod => $mark('Bin method ' . $k->run, 'TRASHED') . ', selected']),
]);

// [EM9]
$notNew = static fn (string $field, string $name, string $state): string => Text::sprintf('COM_ALFA_PICKER_NEW_REFUSED', Text::_($field), $mark($name, $state));
$oldCarrierRefused = $notNew('COM_ALFA_SHIPMENT_METHOD', 'Old carrier ' . $k->run, 'ARCHIVED');
$binCarrierRefused = $notNew('COM_ALFA_SHIPMENT_METHOD', 'Bin carrier ' . $k->run, 'TRASHED');
$oldMethodRefused = $notNew('COM_ALFA_PAYMENT_METHOD', 'Old method ' . $k->run, 'ARCHIVED');
$binMethodRefused = $notNew('COM_ALFA_PAYMENT_METHOD', 'Bin method ' . $k->run, 'TRASHED');
$rowsOf = static fn (int $id): array => [
    (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order = " . $id)->loadResult(),
    (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = " . $id)->loadResult(),
];
$before = [$parcels(), $payments()];
$got = [
    'a new shipment on the archived carrier' => $save('saveOrderShipment', ['id' => 0, 'id_order' => $order, 'id_shipment_method' => (string) $oldCarrier, 'status' => 'pending', 'tracking_number' => 'EM9-A']),
    'a new shipment on the carrier in the trash' => $save('saveOrderShipment', ['id' => 0, 'id_order' => $order, 'id_shipment_method' => (string) $binCarrier, 'status' => 'pending', 'tracking_number' => 'EM9-B']),
    'a shipment moved to the archived carrier' => $save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => (string) $oldCarrier, 'tracking_number' => 'EM9-C']),
    'a shipment moved to the carrier in the trash' => $save('saveOrderShipment', ['id' => $y, 'id_order' => $order, 'id_shipment_method' => (string) $binCarrier, 'tracking_number' => 'EM9-D']),
    'a new payment on the archived method' => $save('saveOrderPayment', ['id' => 0, 'id_order' => $order, 'id_payment_method' => (string) $oldMethod, 'amount' => '1.00', 'payment_type' => 'payment', 'transaction_status' => 'pending', 'note' => 'EM9-E']),
    'a new payment on the method in the trash' => $save('saveOrderPayment', ['id' => 0, 'id_order' => $order, 'id_payment_method' => (string) $binMethod, 'amount' => '1.00', 'payment_type' => 'payment', 'transaction_status' => 'pending', 'note' => 'EM9-F']),
    'a payment moved to the archived method' => $save('saveOrderPayment', ['id' => $pending, 'id_order' => $order, 'id_payment_method' => (string) $oldMethod, 'note' => 'EM9-G']),
    'a payment moved to the method in the trash' => $save('saveOrderPayment', ['id' => $pending, 'id_order' => $order, 'id_payment_method' => (string) $binMethod, 'note' => 'EM9-H']),
    'a new payment of the order on the archived method, on the one in the trash' => $save('saveOrderPayment', ['id' => 0, 'id_order' => $oldOrder, 'id_payment_method' => (string) $binMethod, 'amount' => '1.00', 'payment_type' => 'payment', 'transaction_status' => 'pending', 'note' => 'EM9-I']),
];

$k->check('[EM9] ★ (changelog: the order screen\'s payment and shipment forms offer the methods by their state) a new payment or shipment, and the change of one, on an archived method or one in the trash it is not on: refused in the pickers\' sentence, the method named with its state', $got, [
    'a new shipment on the archived carrier' => [false, $oldCarrierRefused], 'a new shipment on the carrier in the trash' => [false, $binCarrierRefused],
    'a shipment moved to the archived carrier' => [false, $oldCarrierRefused], 'a shipment moved to the carrier in the trash' => [false, $binCarrierRefused],
    'a new payment on the archived method' => [false, $oldMethodRefused], 'a new payment on the method in the trash' => [false, $binMethodRefused],
    'a payment moved to the archived method' => [false, $oldMethodRefused], 'a payment moved to the method in the trash' => [false, $binMethodRefused],
    'a new payment of the order on the archived method, on the one in the trash' => [false, $binMethodRefused],
]);
$k->check('[EM9] ★ nothing is written', [$parcels(), $payments(), $rowsOf($oldOrder)], [$before[0], $before[1], [1, 1]]);

$got = [];
$got['the shipment on the archived carrier, saved on it'] = [$save('saveOrderShipment', ['id' => $onOld, 'id_order' => $oldOrder, 'id_shipment_method' => (string) $oldCarrier, 'tracking_number' => 'EM9 kept'])[0], $parcelOf($onOld)];
$got['the payment on the method in the trash, saved on it'] = [$save('saveOrderPayment', ['id' => $paidBin, 'id_order' => $binOrder, 'id_payment_method' => (string) $binMethod, 'note' => 'EM9 kept'])[0], $paymentOf($paidBin)];
$newPayment = ['id' => 0, 'id_order' => $oldOrder, 'id_payment_method' => (string) $oldMethod, 'amount' => '1.00', 'payment_type' => 'payment', 'transaction_status' => 'pending', 'note' => 'EM9 new'];
$got['a new payment of the order on the archived method, on it'] = [$save('saveOrderPayment', $newPayment)[0], $paymentOf((int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_order_payments` WHERE id_order = " . $oldOrder)->loadResult())];
$newShipment = ['id' => 0, 'id_order' => $oldOrder, 'id_shipment_method' => (string) $oldCarrier, 'status' => 'pending', 'tracking_number' => 'EM9 new'];
$got['a new shipment of the order on the archived carrier, on it'] = [$save('saveOrderShipment', $newShipment)[0], $parcelOf((int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_order_shipments` WHERE id_order = " . $oldOrder)->loadResult())];
$got['the shipment on the carrier in the trash, moved to an unpublished one'] = [$save('saveOrderShipment', ['id' => $onBin, 'id_order' => $binOrder, 'id_shipment_method' => (string) $resting, 'tracking_number' => 'EM9 moved'])[0], $parcelOf($onBin)];
$got['and moved back'] = [$save('saveOrderShipment', ['id' => $onBin, 'id_order' => $binOrder, 'id_shipment_method' => (string) $binCarrier, 'tracking_number' => 'EM9 back']), $parcelOf($onBin)];

$k->check('[EM9] ★ (changelog: the order screen\'s payment and shipment forms offer the methods by their state) kept: the row on such a method is saved on it, a new row takes it when its order is on it, and a shipment moved off it cannot be moved back', $got, [
    'the shipment on the archived carrier, saved on it' => [true, [(string) $oldCarrier, 'standard', 'Old carrier ' . $k->run, 'EM9 kept']],
    'the payment on the method in the trash, saved on it' => [true, [(string) $binMethod, 'standard', 'Bin method ' . $k->run, 'EM9 kept']],
    'a new payment of the order on the archived method, on it' => [true, [(string) $oldMethod, 'standard', 'Old method ' . $k->run, 'EM9 new']],
    'a new shipment of the order on the archived carrier, on it' => [true, [(string) $oldCarrier, 'standard', 'Old carrier ' . $k->run, 'EM9 new']],
    'the shipment on the carrier in the trash, moved to an unpublished one' => [true, [(string) $resting, 'standard', 'Resting ' . $k->run, 'EM9 moved']],
    'and moved back' => [[false, $binCarrierRefused], [(string) $resting, 'standard', 'Resting ' . $k->run, 'EM9 moved']],
]);

// [EM10]
$rest = static fn (string $key, string $names, string $row): array => [422, '/' . $key, $key . ' names ' . $names . ': only a ' . $row . ' that is on it already keeps it. Nothing was saved.'];
$oldCarrierRest = $rest('id_shipment_method', 'an archived shipping method', 'shipment');
$binCarrierRest = $rest('id_shipment_method', 'a shipping method in the trash', 'shipment');
$oldMethodRest = $rest('id_payment_method', 'an archived payment method', 'payment');
$binMethodRest = $rest('id_payment_method', 'a payment method in the trash', 'payment');
$before = [$parcels(), $payments()];
$got = [
    'POST a shipment on the archived carrier' => $refusal($api->request('POST', $base . '/shipments', ['id_shipment_method' => $oldCarrier, 'tracking_number' => 'EM10-A'], raw: true)),
    'POST a shipment on the carrier in the trash' => $refusal($api->request('POST', $base . '/shipments', ['id_shipment_method' => $binCarrier, 'tracking_number' => 'EM10-B'], raw: true)),
    'PATCH a shipment to the archived carrier' => $refusal($api->request('PATCH', $base . '/shipments/' . $y, ['id_shipment_method' => $oldCarrier, 'tracking_number' => 'EM10-C'], raw: true)),
    'PATCH a shipment to the carrier in the trash' => $refusal($api->request('PATCH', $base . '/shipments/' . $y, ['id_shipment_method' => (string) $binCarrier, 'tracking_number' => 'EM10-D'], raw: true)),
    'POST a payment on the archived method' => $refusal($api->request('POST', $base . '/payments', ['amount' => '1.00', 'id_payment_method' => $oldMethod, 'note' => 'EM10-E'], raw: true)),
    'POST a payment on the method in the trash' => $refusal($api->request('POST', $base . '/payments', ['amount' => '1.00', 'id_payment_method' => $binMethod, 'note' => 'EM10-F'], raw: true)),
    'PATCH a payment to the archived method' => $refusal($api->request('PATCH', $base . '/payments/' . $pending, ['id_payment_method' => $oldMethod, 'note' => 'EM10-G'], raw: true)),
    'PATCH a payment to the method in the trash' => $refusal($api->request('PATCH', $base . '/payments/' . $pending, ['id_payment_method' => $binMethod, 'note' => 'EM10-H'], raw: true)),
];

$k->check('[EM10] ★ (changelog: the order screen\'s payment and shipment forms offer the methods by their state) the REST operations: an archived method or one in the trash the row is not on is refused 422 at the key', $got, [
    'POST a shipment on the archived carrier' => $oldCarrierRest, 'POST a shipment on the carrier in the trash' => $binCarrierRest,
    'PATCH a shipment to the archived carrier' => $oldCarrierRest, 'PATCH a shipment to the carrier in the trash' => $binCarrierRest,
    'POST a payment on the archived method' => $oldMethodRest, 'POST a payment on the method in the trash' => $binMethodRest,
    'PATCH a payment to the archived method' => $oldMethodRest, 'PATCH a payment to the method in the trash' => $binMethodRest,
]);
$k->check('[EM10] ★ nothing is written', [$parcels(), $payments()], $before);

$got = [];
$answer = $api->request('PATCH', 'v1/alfa/orders/' . $oldOrder . '/shipments/' . $onOld, ['id_shipment_method' => $oldCarrier, 'tracking_number' => 'EM10 kept'], raw: true);
$got['PATCH the shipment on the archived carrier, on it'] = [(int) $answer['status'], $parcelOf($onOld)];
$answer = $api->request('PATCH', 'v1/alfa/orders/' . $binOrder . '/payments/' . $paidBin, ['id_payment_method' => $binMethod, 'note' => 'EM10 kept'], raw: true);
$got['PATCH the payment on the method in the trash, on it'] = [(int) $answer['status'], $paymentOf($paidBin)];
$answer = $api->request('POST', 'v1/alfa/orders/' . $oldOrder . '/payments', ['amount' => '1.00', 'id_payment_method' => $oldMethod, 'note' => 'EM10 new'], raw: true);
$got['POST a payment of the order on the archived method, on it'] = [(int) $answer['status'], $paymentOf((int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_order_payments` WHERE id_order = " . $oldOrder)->loadResult())];

$k->check('[EM10] ★ kept: the row on such a method, and a new payment of an order that is on it', $got, [
    'PATCH the shipment on the archived carrier, on it' => [200, [(string) $oldCarrier, 'standard', 'Old carrier ' . $k->run, 'EM10 kept']],
    'PATCH the payment on the method in the trash, on it' => [200, [(string) $binMethod, 'standard', 'Bin method ' . $k->run, 'EM10 kept']],
    'POST a payment of the order on the archived method, on it' => [200, [(string) $oldMethod, 'standard', 'Old method ' . $k->run, 'EM10 new']],
]);

$k->finish();

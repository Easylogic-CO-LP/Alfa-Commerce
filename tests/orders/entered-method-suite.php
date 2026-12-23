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

$k->finish();

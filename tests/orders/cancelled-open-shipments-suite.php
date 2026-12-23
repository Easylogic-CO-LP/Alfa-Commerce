<?php

/**
 * AN ORDER MOVED TO A CANCELLED STATUS SAYS WHICH OF ITS SHIPMENTS A CARRIER MAY STILL HOLD.
 *
 * Moving an order to a cancelled status cancels none of its shipments and asks no carrier: the stock came back, the
 * parcel stayed booked or on its way, and nobody was told. A shipment's plugin is asked only when that one shipment is
 * deleted, cancelled or moved (onAdminShipmentCancel). The status change (Transition) now reads, under the order's
 * lock, the shipments a carrier may still hold (ShipmentLedger::openWithCarrier(): shipped, or pending or on hold
 * with a tracking number), and whoever made the change tells staff: the order screen as a warning of the save, the
 * REST API in meta.warnings (shipments_left_open), the customer's own cancel in its notice to staff. Nothing is
 * refused and no carrier is asked.
 *
 *   [CO1] ★ over REST, an order with one shipped shipment that has a tracking number: 200, the order is cancelled,
 *         meta.warnings names the shipment with its status and tracking number at /id_order_status; the shipment is
 *         as it was.
 *   [CO2] ★ on the order screen, an order with shipments of every kind: one warning names the four a carrier may
 *         hold, oldest first (pending and on hold with a tracking number, shipped with and without one), and none of
 *         the others (pending and on hold without one, delivered, returned, cancelled); no shipment is changed.
 *   [CO3] an order whose only shipment waits in the shop with no tracking number is cancelled with no warning, over
 *         REST and on the screen.
 *   [CO4] ★ the warning is of the move into the cancelled family: none from one cancelled status to another, none
 *         when the order leaves the family, and again when it is cancelled again.
 *   [CO5] ★ the customer's own cancel: the notice to staff names the shipments too; with none to name it says what
 *         it said.
 *   [CO6] the reader itself: ShipmentLedger::openWithCarrier() answers nothing for an order with no shipment and for
 *         an order that is not there.
 *   [log] no PHP warning or error in any request.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/cancelled-open-shipments-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Site\Service\Order\CustomerCancel;
use Joomla\CMS\Factory;

$k = new DisputeKit('cancelled open shipments', run: 'zcancopen');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$run = 'CO' . $k->run;
$api = ApiCall::open($db, (string) $app->get('secret'));
$logs = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};
/** The warnings of an answer that say shipments were left open: [detail, pointer]. */
$leftOpen = static fn (array $answer): array => array_values(array_map(
    static fn (array $warning): array => [(string) ($warning['detail'] ?? ''), (string) ($warning['pointer'] ?? '')],
    array_filter((array) ($answer['json']['meta']['warnings'] ?? []), static fn (array $warning): bool => ($warning['code'] ?? '') === 'shipments_left_open'),
));
$statusOf = static fn (int $order): int => (int) $db->setQuery("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$order}")->loadResult();
$shipments = static fn (int $order): array => $db->setQuery("SELECT id, status, COALESCE(tracking_number, '') FROM `{$p}alfa_order_shipments` WHERE id_order = {$order} ORDER BY id")->loadRowList() ?: [];
/** A shipment of an order in a status, with a tracking number or none. */
$shipment = static fn (int $order, string $status, string $tracking = ''): int => (int) ShipmentLedger::create(
    ['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => $status] + ($tracking !== '' ? ['tracking_number' => $tracking] : []),
);
$factory = $app->bootComponent('com_alfa')->getMVCFactory();
/** The order screen's save of a status: [saved, the warnings staff read]. */
$screenMove = static function (int $order, int $status) use ($app, $factory): array {
    $app->getMessageQueue(true);
    /** @var OrderModel $model */
    $model = $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $saved = (bool) $model->save($model->prefillData($order, ['id_order_status' => $status]));
    $warnings = array_values(array_filter($app->getMessageQueue(true), static fn (array $message): bool => ($message['type'] ?? '') === 'warning'));

    return [$saved, array_map(static fn (array $message): string => html_entity_decode((string) $message['message'], ENT_QUOTES, 'UTF-8'), $warnings)];
};
$one = static fn (int $order, string $named): string => "One shipment of order #{$order} was not cancelled with the order, and no carrier was asked: {$named}. "
    . 'If the parcel is with a carrier, cancel it there, or set the shipment to Cancelled, which asks its shipping plugin.';
$more = static fn (int $order, array $named): string => count($named) . " shipments of order #{$order} were not cancelled with the order, and no carrier was asked: " . implode('; ', $named) . '. '
    . 'If a parcel is with a carrier, cancel it there, or set its shipment to Cancelled, which asks its shipping plugin.';

try {
    $method = $k->method();
    $cancelled = OwnStatuses::make($db, 'Cancelled ' . $run, ['is_cancelled' => 1]);
    $cancelledToo = OwnStatuses::make($db, 'Cancelled too ' . $run, ['is_cancelled' => 1]);

    // [CO1] Over REST, one shipped shipment with a tracking number.
    $o1 = $k->order($method);
    $a = $shipment($o1, 'shipped', 'TRK-A-' . $k->run);
    $before = $shipments($o1);
    $moved = $ask('POST', "v1/alfa/orders/{$o1}/status", ['id_order_status' => $cancelled, 'silent' => true]);
    $k->check('[CO1] ★ (changelog: an order cancelled while a carrier may hold a shipment says so) over REST: 200, the order cancelled, meta.warnings names the shipment with its status and tracking number at /id_order_status, the shipment as it was', [
        (int) $moved['status'], $statusOf($o1), $leftOpen($moved), $shipments($o1) === $before,
    ], [200, $cancelled, [[$one($o1, "shipment #{$a} (Shipped, tracking number TRK-A-{$k->run})"), '/id_order_status']], true]);

    // [CO2] On the order screen, shipments of every kind.
    $o2 = $k->order($method);
    $made = [
        'pending' => $shipment($o2, 'pending'),
        'pending, tracked' => $shipment($o2, 'pending', 'TRK-B'),
        'on hold, tracked' => $shipment($o2, 'on_hold', 'TRK-C'),
        'on hold' => $shipment($o2, 'on_hold'),
        'shipped' => $shipment($o2, 'shipped'),
        'shipped, tracked' => $shipment($o2, 'shipped', 'TRK-D'),
        'delivered' => $shipment($o2, 'delivered', 'TRK-E'),
        'returned' => $shipment($o2, 'returned', 'TRK-F'),
        'cancelled' => $shipment($o2, 'cancelled', 'TRK-G'),
    ];
    $before = $shipments($o2);
    $saved = $screenMove($o2, $cancelled);
    $k->check('[CO2] ★ (changelog: an order cancelled while a carrier may hold a shipment says so) on the order screen: saved, one warning names the four a carrier may hold, oldest first, and no other; no shipment is changed', [
        !\in_array(0, $made, true), $saved, $statusOf($o2), $shipments($o2) === $before,
    ], [true, [true, [$more($o2, [
        "shipment #{$made['pending, tracked']} (Pending, tracking number TRK-B)",
        "shipment #{$made['on hold, tracked']} (On Hold, tracking number TRK-C)",
        "shipment #{$made['shipped']} (Shipped)",
        "shipment #{$made['shipped, tracked']} (Shipped, tracking number TRK-D)",
    ])]], $cancelled, true]);

    // [CO3] A shipment that waits in the shop with no tracking number.
    $o3 = $k->order($method);
    $o4 = $k->order($method);
    $shipment($o3, 'pending');
    $shipment($o4, 'pending');
    $quiet = $ask('POST', "v1/alfa/orders/{$o3}/status", ['id_order_status' => $cancelled, 'silent' => true]);
    $k->check('[CO3] an order whose only shipment waits in the shop with no tracking number is cancelled with no warning, over REST and on the screen', [
        (int) $quiet['status'], $statusOf($o3), $leftOpen($quiet), $screenMove($o4, $cancelled), $statusOf($o4),
    ], [200, $cancelled, [], [true, []], $cancelled]);

    // [CO4] The move into the family, not a move within it or out of it.
    $within = $ask('POST', "v1/alfa/orders/{$o1}/status", ['id_order_status' => $cancelledToo, 'silent' => true]);
    $out = $ask('POST', "v1/alfa/orders/{$o1}/status", ['id_order_status' => $k->status, 'silent' => true, 'force' => true]);
    $again = $screenMove($o1, $cancelled);
    $k->check('[CO4] ★ from one cancelled status to another: no warning; out of the family: none; cancelled again: the warning again', [
        [(int) $within['status'], $leftOpen($within)], [(int) $out['status'], $leftOpen($out), $statusOf($o1) === $cancelled], $again,
    ], [[200, []], [200, [], true], [true, [$one($o1, "shipment #{$a} (Shipped, tracking number TRK-A-{$k->run})")]]]);

    // [CO5] The customer's own cancel. The role is the run's own status's: the shop's holder gives it up in the run's
    // tables, and the status made next is read with it.
    $db->setQuery("UPDATE `{$p}alfa_orders_statuses` SET is_customer_cancel = 0")->execute();
    $mayCancel = OwnStatuses::make($db, 'May cancel ' . $run, ['customer_can_cancel' => 1]);
    $byCustomer = OwnStatuses::make($db, 'By the customer ' . $run, ['is_cancelled' => 1, 'is_customer_cancel' => 1]);
    // The notice as its reader reads it: the message by its key, as the bell reads it, in this run's own language. The
    // words a notice keeps beside its key are in the shop's administrator language, which is the shop's to choose.
    $notice = static function (int $order) use ($db, $p): ?array {
        $kept = $db->setQuery("SELECT * FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('order.customer_cancel.' . $order))->loadObject();

        return $kept === null ? null : [(string) $kept->severity, NotificationText::message(row: $kept)];
    };
    $o5 = $k->order($method);
    $o6 = $k->order($method);
    $b = $shipment($o5, 'pending', 'TRK-H');
    $shipment($o6, 'pending');

    foreach ([$o5, $o6] as $order) {
        Transition::for($order)->to($mayCancel)->silent()->save();
    }

    $plain = static fn (int $order): string => "The customer cancelled order #{$order} from their account. Nothing was refunded: refund what it was paid, if anything, from the order.";
    $got = [
        CustomerCancel::target(), CustomerCancel::cancel(orderId: $o5, customerId: $k->member, shownStatusId: $mayCancel), $statusOf($o5), $notice($o5),
        CustomerCancel::cancel(orderId: $o6, customerId: $k->member, shownStatusId: $mayCancel), $statusOf($o6), $notice($o6),
    ];
    $numbered = static fn (int $order): string => (string) preg_replace('/#\S+/', '#' . $order, (string) ($notice($order)[1] ?? ''), 1);
    $k->check('[CO5] ★ (changelog: an order cancelled while a carrier may hold a shipment says so) the customer\'s own cancel: the notice to staff names the shipment a carrier may hold; with none to name it says what it said', [
        $got[0], $got[1], $got[2], $got[3][0] ?? null, $numbered($o5), $got[4], $got[5], $got[6][0] ?? null, $numbered($o6), $shipments($o5),
    ], [
        $byCustomer, CustomerCancel::CANCELLED, $byCustomer, 'warning', $plain($o5) . ' ' . $one($o5, "shipment #{$b} (Pending, tracking number TRK-H)"),
        CustomerCancel::CANCELLED, $byCustomer, 'warning', $plain($o6), [[$b, 'pending', 'TRK-H']],
    ]);

    // [CO6] The reader itself.
    $bare = $k->order($method);
    $k->check('[CO6] the reader answers nothing for an order with no shipment and for an order that is not there, and the rows oldest first for one that has them', [
        ShipmentLedger::openWithCarrier(orderId: $bare), ShipmentLedger::openWithCarrier(orderId: 0),
        array_map(static fn (object $row): int => (int) $row->id, ShipmentLedger::openWithCarrier(orderId: $o2)),
    ], [[], [], [$made['pending, tracked'], $made['on hold, tracked'], $made['shipped'], $made['shipped, tracked']]]);
} catch (Throwable $e) {
    $k->check('[run] the run went through', $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), '');
}

$k->check('[log] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_map(static fn ($log): array => (array) $log, $logs ?: [[]])))), []);
$k->finish();

<?php

/**
 * THE METHOD RECORD A PAYMENT, A PARCEL AND AN ORDER CARRY: THE RECORD, OR NULL.
 *
 * A payment read through the payments ledger (what getPayment() hands a plugin) carried on ->params false when its
 * method's row was gone, Joomla's blank new record when it named no method, and null when the method could not be
 * read, which nothing logged. The order's read and the order screen's reads of one payment or one parcel answered
 * false and the blank record too, for both kinds, and an order whose method could not be read was not read at all. A
 * parcel read through the shipments ledger answered null in all three and logged the failed read. One reader
 * (MethodRecord) now answers at every one of those places, for both kinds: the method's record, or null, and the
 * failed read is in the orders log with whose method it was.
 *
 *   [MR1] ★ PaymentLedger::get(): ->params is the method's record; null when the method's row is gone, when the
 *         payment names no method, and when the method cannot be read, which the orders log says once.
 *   [MR2] ShipmentLedger::get(): the same four answers, as before.
 *   [MR3] ★ the order's read: its payment's and its parcel's ->params, and the order's ->selected_payment and
 *         ->selected_shipment, answer the same four; an order whose method cannot be read is read, and the log
 *         names the row and the order.
 *   [MR4] ★ the order screen's reads of one payment and of one parcel: the same four.
 *   [MR5] a second read of the same method after a failed one answers the whole record, never the half the failed
 *         read had begun.
 *   [MR6] ★ the placement's hook: an order that came back from its save without the record of its payment method
 *         is not handed to its payment plugin, the payment side is reported as not set up, and the orders log says
 *         that the plugin was not asked. An order with the record is handed over as before.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * HOW A METHOD IS MADE UNREADABLE. The method's model reads the method's row and then its scopes; the run's own copy
 * of one scope table (the user groups') is renamed for the read and renamed back, so the read fails after the row
 * was found, and nothing else the order's read asks is touched.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/method-record-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Order\MethodRecord;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Registry\Registry;

/** A payment plugin that notes each order it is handed once the order is placed, and whether it carries the method's record. */
final class MethodRecordPlacedGateway extends DisputeKitGateway
{
    /** @var list<array{int, bool}> */
    public array $handed = [];

    public function onOrderAfterPlace($event): void
    {
        $order = $event->getOrder();
        $this->handed[] = [$order->id(), $order->paymentMethod() !== null];
    }
}

$k = new DisputeKit('method record', run: 'zmethrec');
MailOff::engage();

$db = $k->db;
$p = $k->p;
$method = $k->method();
$order = $k->order($method, 100.0);
$payment = $k->pay($order, 30.0, $method, 'pending');
ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending', 'shipping_cost_tax_incl' => '10.00', 'shipping_cost_tax_excl' => '10.00']);
$parcel = (int) $db->setQuery("SELECT MIN(id) FROM `{$p}alfa_order_shipments` WHERE id_order = {$order}")->loadResult();

// An id no method of either kind holds: above every id of the run's range.
$none = 2000000001;

// The orders log, as the run writes it: each line up to the reason.
$said = [];
Log::addLogger(['logger' => 'callback', 'callback' => static function ($entry) use (&$said): void {
    $said[] = (string) preg_replace('/ could not be read: .*$/s', ' could not be read', (string) $entry->message);
}], Log::ALL, ['com_alfa.orders']);

/** What a reader found: a record by its id and whether it is whole (its last scope was read), else the value itself. */
$shape = static fn (mixed $v): mixed => \is_object($v) ? ['a record', (int) ($v->id ?? 0), \is_array($v->usergroups ?? null)] : $v;

/** One read: [what it answered, what the orders log said meanwhile]; a read that throws says so. */
$read = static function (callable $reader) use (&$said): array {
    $said = [];

    try {
        $answer = $reader();
    } catch (\Throwable $e) {
        $answer = 'throws ' . $e::class;
    }

    return [$answer, array_values(array_filter($said, static fn (string $line): bool => str_contains($line, 'could not be read')))];
};

$orderModel = static fn () => Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$rowOf = static function (array $rows, int $id): ?object {
    foreach ($rows as $row) {
        if ((int) $row->id === $id) {
            return $row;
        }
    }

    return null;
};

$kinds = [
    'payment' => [
        'row' => $payment, 'rows' => 'alfa_order_payments', 'column' => 'id_payment_method', 'own' => $method, 'scope' => 'alfa_payment_usergroups',
        'ledger' => static fn (): mixed => PaymentLedger::get($payment)->params,
        'list' => 'payments', 'selected' => 'selected_payment', 'single' => 'getPaymentData', 'for' => 'Payment #' . $payment,
    ],
    'shipment' => [
        'row' => $parcel, 'rows' => 'alfa_order_shipments', 'column' => 'id_shipment_method', 'own' => $k->carrier, 'scope' => 'alfa_shipment_usergroups',
        'ledger' => static fn (): mixed => ShipmentLedger::get($parcel)->params,
        'list' => 'shipments', 'selected' => 'selected_shipment', 'single' => 'getShipmentData', 'for' => 'Shipment #' . $parcel,
    ],
];

$got = [];
$want = [];
$again = [];

foreach ($kinds as $kind => $of) {
    $record = ['a record', $of['own'], true];
    $failed = $of['for'] . ': its ' . $kind . ' method #' . $of['own'] . ' could not be read';
    $failedOrder = 'Order #' . $order . ': its ' . $kind . ' method #' . $of['own'] . ' could not be read';

    foreach (['its method is there' => $of['own'], 'its method\'s row is gone' => $none, 'it names no method' => 0, 'its method cannot be read' => $of['own']] as $what => $named) {
        $db->setQuery("UPDATE `{$p}{$of['rows']}` SET {$of['column']} = {$named} WHERE id = {$of['row']}")->execute();
        $db->setQuery("UPDATE `{$p}alfa_orders` SET {$of['column']} = {$named} WHERE id = {$order}")->execute();
        $away = $what === 'its method cannot be read';
        $away && $db->setQuery("RENAME TABLE `{$p}{$of['scope']}` TO `{$p}{$of['scope']}_away`")->execute();

        try {
            $got[$kind]['the ledger'][$what] = $read(static fn (): mixed => $shape($of['ledger']()));
            $got[$kind]['the order'][$what] = $read(static function () use ($orderModel, $order, $of, $rowOf, $shape): array {
                $item = $orderModel()->getItem($order);

                return [(int) ($item->id ?? 0) === $order, $shape($rowOf((array) $item->{$of['list']}, $of['row'])?->params), $shape($item->{$of['selected']})];
            });
            $got[$kind]['one row'][$what] = $read(static fn (): mixed => $shape($orderModel()->{$of['single']}($of['row'])->params));
        } finally {
            $away && $db->setQuery("RENAME TABLE `{$p}{$of['scope']}_away` TO `{$p}{$of['scope']}`")->execute();
        }

        $answer = $what === 'its method is there' ? $record : null;
        $want[$kind]['the ledger'][$what] = [$answer, $away ? [$failed] : []];
        $want[$kind]['the order'][$what] = [[true, $answer, $answer], $away ? [$failed, $failedOrder] : []];
        $want[$kind]['one row'][$what] = [$answer, $away ? [$failed] : []];
    }

    // The row and the order back on their method, read once more after the failed read.
    $db->setQuery("UPDATE `{$p}{$of['rows']}` SET {$of['column']} = {$of['own']} WHERE id = {$of['row']}")->execute();
    $db->setQuery("UPDATE `{$p}alfa_orders` SET {$of['column']} = {$of['own']} WHERE id = {$order}")->execute();
    $again[$kind] = $read(static function () use ($orderModel, $order, $of, $rowOf, $shape): array {
        $item = $orderModel()->getItem($order);

        return [$shape($rowOf((array) $item->{$of['list']}, $of['row'])?->params), $shape($item->{$of['selected']})];
    });
}

$k->check('[MR1] ★ PaymentLedger::get(): the method\'s record, or null when the method\'s row is gone, when the payment names no method, and when the method cannot be read, which the orders log says once',
    $got['payment']['the ledger'], $want['payment']['the ledger']);
$k->check('[MR2] ShipmentLedger::get(): the same four answers, as before', $got['shipment']['the ledger'], $want['shipment']['the ledger']);
$k->check('[MR3] ★ the order\'s read: its payment\'s ->params and its ->selected_payment answer the same four, and the order whose method cannot be read is read, the log naming the payment and the order',
    $got['payment']['the order'], $want['payment']['the order']);
$k->check('[MR3] ★ the order\'s read: its parcel\'s ->params and its ->selected_shipment answer the same four, and the order whose method cannot be read is read, the log naming the parcel and the order',
    $got['shipment']['the order'], $want['shipment']['the order']);
$k->check('[MR4] ★ the order screen\'s read of one payment: the same four', $got['payment']['one row'], $want['payment']['one row']);
$k->check('[MR4] ★ the order screen\'s read of one parcel: the same four', $got['shipment']['one row'], $want['shipment']['one row']);
$k->check('[MR5] read again once the method can be read: the whole record on the row and on the order, and nothing logged', $again, [
    'payment' => [[['a record', $method, true], ['a record', $method, true]], []],
    'shipment' => [[['a record', $k->carrier, true], ['a record', $k->carrier, true]], []],
]);

// [MR5] One reader, the failed read and the next: the half record the failed read began is never handed out.
$halves = [];

try {
    $reader = new MethodRecord();

    foreach ($kinds as $kind => $of) {
        $db->setQuery("RENAME TABLE `{$p}{$of['scope']}` TO `{$p}{$of['scope']}_away`")->execute();

        try {
            $first = $read(static fn (): mixed => $shape($reader->read(kind: $kind, methodId: $of['own'], for: 'Reader')));
            $second = $read(static fn (): mixed => $shape($reader->read(kind: $kind, methodId: $of['own'], for: 'Reader')));
        } finally {
            $db->setQuery("RENAME TABLE `{$p}{$of['scope']}_away` TO `{$p}{$of['scope']}`")->execute();
        }

        $halves[$kind] = [$first[0], \count($first[1]), $second[0], \count($second[1]), $read(static fn (): mixed => $shape($reader->read(kind: $kind, methodId: $of['own'], for: 'Reader')))];
    }
} catch (\Throwable $e) {
    $halves = 'throws ' . $e::class . ': ' . $e->getMessage();
}

$k->check('[MR5] ★ one reader asked for the same method twice while it cannot be read answers null and logs both times; asked again once it can, the whole record', $halves, [
    'payment' => [null, 1, null, 1, [['a record', $method, true], []]],
    'shipment' => [null, 1, null, 1, [['a record', $k->carrier, true], []]],
]);

// [MR6] The placement's hook after the order is saved, asked with the order as its read answered it.
$stand = new MethodRecordPlacedGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);

/** One placement's hooks for an order as read: [the sides reported as not set up, what the plugin was handed, what the orders log said of it]. */
$hooks = static function (object $placed) use ($k, $stand, &$said): array {
    $stand->handed = [];
    $said = [];
    $placement = (new ReflectionClass(OrderPlacement::class))->newInstanceWithoutConstructor();

    foreach (['subject' => CartSubject::ambient(), 'order' => $placed, 'payment_type' => 'standard', 'shipment_type' => ''] as $property => $value) {
        (new ReflectionProperty(OrderPlacement::class, $property))->setValue($placement, $value);
    }

    $failed = $k->withStandard($stand, static fn (): array => (new ReflectionMethod(OrderPlacement::class, 'triggerAfterPlaceEvents'))->invoke($placement));

    return [$failed, $stand->handed, array_values(array_filter($said, static fn (string $line): bool => str_contains($line, 'onOrderAfterPlace')))];
};

$placedHooks = [];

try {
    $whole = $orderModel()->getItem($order);
    $db->setQuery("RENAME TABLE `{$p}{$kinds['payment']['scope']}` TO `{$p}{$kinds['payment']['scope']}_away`")->execute();

    try {
        $without = $orderModel()->getItem($order);
    } finally {
        $db->setQuery("RENAME TABLE `{$p}{$kinds['payment']['scope']}_away` TO `{$p}{$kinds['payment']['scope']}`")->execute();
    }

    $placedHooks = ['with its record' => $hooks($whole), 'without it' => [$shape($without->selected_payment ?? null), $hooks($without)]];
} catch (\Throwable $e) {
    $placedHooks = 'throws ' . $e::class . ': ' . $e->getMessage();
}

$k->check('[MR6] ★ (changelog: an order that comes back from its placement without the record of its payment method is not handed to its payment plugin) the plugin is handed the order with its record; without it the payment side is reported, the plugin is not asked and the orders log says so', $placedHooks, [
    'with its record' => [[], [[$order, true]], []],
    'without it' => [null, [['payment'], [], [
        'Skipped onOrderAfterPlace for order #' . $order . ': the order came without the record of its payment method #' . $method . ', so its plugin "standard" was not asked. THE PLUGIN\'S PAYMENT ROW WAS NOT CREATED.',
    ]]],
]);

$k->finish();

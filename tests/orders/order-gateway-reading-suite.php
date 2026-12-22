<?php

/**
 * WHAT A GATEWAY READS OF AN ORDER: ITS TOTALS ON THE COMPLETED PAGE, ITS PLUGINS' CHARGES, AND THE ATTEMPT IT CLOSES.
 *
 * The order handed to a gateway on the order completed page, and on the order's page in the customer's account, was the
 * bare row: total() answered 0.00 and items() nothing. An order's plugin charges had no reader, so the lines a gateway
 * sends could not add up to the total by name. And a pending attempt was closed by its status alone, also when another
 * visit had sent it to the provider since it was read.
 *
 *   [GR1] ★ on an order with goods, two parcels (one cancelled), a shipping discount, a discount and two charges, the
 *         completed page's order answers the total, the shipping, the lines and hasComputedTotal() as the payment
 *         page's order does (the order model's), and the total is not 0.00.
 *   [GR2] a handler that changes the order it was handed changes neither the next one nor the page's figures.
 *   [GR3] ★ contributions(): each charge's code, source, name, amount, net, tax and rate, in the order of the totals;
 *         the same from a bare row; none for an order without charges.
 *   [GR4] ★ the lines a gateway builds (goods, shippingTotal, charges, less the discounts) add up to total().
 *   [GR5] ★ supersedeAttemptVerdict() with the reference the caller read: written while the attempt holds it, raced and
 *         nothing written once it holds another, or one where none was expected; without it, by the status alone.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-gateway-reading-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/AccountColumns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Site\Service\Order\Order;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Alfa\Component\Alfa\Site\Service\Order\OrderDiscount;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/** The Standard gateway, its protected close within the suite's reach. */
final class OrderGatewayReadingGateway extends DisputeKitGateway
{
    public function close(int $id, ?string $expected = null, bool $named = true): string
    {
        return ($named ? $this->supersedeAttemptVerdict($id, 'New visit', expectedReference: $expected) : $this->supersedeAttemptVerdict($id, 'New visit'))->kind;
    }
}

$k = new DisputeKit('order gateway reading', run: 'zgwread');
MailOff::engage();
$db = $k->db;
$p = $k->p;
$method = $k->method();
$order = $k->order($method, 100.0);
$bare = $k->order($method, 30.0);
$model = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

foreach (['pending' => '10.00', 'cancelled' => '7.00'] as $status => $cost) {
    ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => $status, 'shipping_cost_tax_incl' => $cost, 'shipping_cost_tax_excl' => $cost]);
}

foreach ([['shipping', '4.00', '4.00'], ['order', '9.00', '11.16']] as [$class, $excl, $incl]) {
    AccountColumns::plant($db, 'alfa_order_cart_rule', ['id_order' => $order, 'name' => 'Rule ' . $class, 'discount_class' => $class, 'value_tax_excl' => $excl, 'value_tax_incl' => $incl, 'deleted' => 0]);
}

foreach ([['wrap', 'zz.wrap', 'Gift wrapping', '2.00', '0.12', '2.12', '6.000', 2], ['fee', 'zz.fee', 'Pay on delivery', '3.00', '0.72', '3.72', '24.000', 1]] as [$code, $source, $label, $excl, $tax, $incl, $rate, $sort]) {
    $charge = (object) ['id_order' => $order, 'code' => $code, 'source' => $source, 'name' => $label, 'amount_tax_excl' => $excl, 'tax_amount' => $tax,
        'amount_tax_incl' => $incl, 'tax_rate' => $rate, 'sort_order' => $sort, 'created' => gmdate('Y-m-d H:i:s')];
    $db->insertObject('#__alfa_order_contributions', $charge, 'id');
}

$text = static fn ($money): string => number_format($money->getAmount(), 2, '.', '');
$read = static fn (Order $o): array => [$text($o->total()), $text($o->shipmentTotal()), $text($o->shipmentTotalExcl()), $o->hasComputedTotal(),
    array_map(static fn (object $line): array => [(int) $line->id, (int) $line->quantity, $text($line->total_price_tax_incl)], array_values($o->items()))];

// [GR1] 100.00 + 10.00 - 4.00 + 2.12 + 3.72 - 11.16
$page = OrderConfirmation::read($order);
$paying = $read(Order::of($model->getItem($order)));
$completed = $read(Order::of($page->gatewaySubject()));
$k->check('[GR1] ★ the completed page\'s order answers as the payment page\'s: total, shipping, lines', [$completed === $paying, \array_slice($completed, 0, 4), \count($completed[4])], [true, ['100.68', '6.00', '6.00', true], 1]);

// [GR2]
$handed = $page->gatewaySubject();
$handed->total_paid_tax_incl = null;
$handed->items = [];
$k->check('[GR2] a handler that changes its order changes no other', $read(Order::of($page->gatewaySubject())), $completed);

// [GR3]
$charges = static fn (Order $o): array => array_map(static fn ($c): array => [$c->id() > 0, $c->code(), $c->source(), $c->name(), $text($c->amount()), $text($c->amountExcl()), $text($c->tax()), $c->taxRate()], $o->contributions());
$want = [[true, 'fee', 'zz.fee', 'Pay on delivery', '3.72', '3.00', '0.72', '24.000'], [true, 'wrap', 'zz.wrap', 'Gift wrapping', '2.12', '2.00', '0.12', '6.000']];
$row = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$order}")->loadObject();
$k->check('[GR3] ★ contributions(): each charge with its own money and rate, in the totals\' order; none where there are none', [
    $charges(Order::of($page->gatewaySubject())), $charges(Order::of($row)), Order::of($model->getItem($bare))->contributions(),
], [$want, $want, []]);

// [GR4]
$o = Order::of($page->gatewaySubject());
$sum = $o->shipmentTotal();

foreach ($o->items() as $line) {
    $sum = $sum->add($line->total_price_tax_incl);
}

foreach ($o->contributions() as $charge) {
    $sum = $sum->add($charge->amount());
}

foreach ($o->discounts() as $discount) {
    $sum = $discount->kind() === OrderDiscount::KIND_SHIPPING ? $sum : $sum->subtract($discount->amount());
}

$k->check('[GR4] ★ the lines a gateway builds add up to the order\'s total', $text($sum), $text($o->total()));

// [GR5]
$gateway = new OrderGatewayReadingGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
$attempt = static function (string $reference) use ($k, $method, $db, $p): int {
    $id = $k->pay($k->order($method), 100.0, $method, 'pending');
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET transaction_id = " . ($reference === '' ? 'NULL' : $db->quote($reference)) . " WHERE id = {$id}")->execute();

    return $id;
};
$status = static fn (int $id): string => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$got = [];

foreach (['the one read' => ['A1', 'A1'], 'another since' => ['A2', 'A1'], 'one where none was' => ['A3', ''], 'none, none expected' => ['', ''], 'letters\' case' => ['a5', 'A5']] as $what => [$holds, $expects]) {
    $id = $attempt($holds . ($holds !== '' ? $k->run : ''));
    $got[$what] = [$gateway->close($id, $expects . ($expects !== '' ? $k->run : '')), $status($id)];
}

$id = $attempt('A6' . $k->run);
$got['no reference given'] = [$gateway->close($id, named: false), $status($id)];
$k->check('[GR5] ★ an attempt is closed only while it holds the reference its caller read', $got, [
    'the one read' => ['written', 'cancelled'], 'another since' => ['raced', 'pending'], 'one where none was' => ['raced', 'pending'],
    'none, none expected' => ['written', 'cancelled'], 'letters\' case' => ['raced', 'pending'], 'no reference given' => ['written', 'cancelled'],
]);

$k->finish();

<?php

/**
 * A LOAD OF AN ORDER ASKS NO PLUGIN FOR ITS STAFF BUTTONS.
 *
 * The order model's load asked the plugin of every payment and of every shipment for its staff buttons (onGetActions)
 * and put the answer on the row, where nothing read it: the order page, its JSON answer and the REST API's actions
 * route each ask for the buttons themselves. The same load serves the buyer's payment page, the placement, the e-mails
 * and a plugin's own read of its order, so the buttons code ran there too, a plugin whose buttons code read its own
 * order went round for ever, and what a failing plugin tells staff was put on the page of whoever loaded the order.
 *
 *   [LB1] ★ a load asks neither the payment's plugin nor the shipment's and puts no buttons on its rows; a plugin's own
 *         read of its order asks none either.
 *   [LB2] ★ where the buttons are drawn they are asked for once a row and given: the order page's own question, and the
 *         answer by row of the page's JSON and of the REST API's actions route.
 *   [LB3] ★ a plugin whose buttons code reads its own order gives its buttons, asked once.
 *   [LB4] ★ a plugin whose buttons code fails: a load says nothing to the page; the order page's question says it.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-load-buttons-suite.php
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

use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

/** The Standard payment plugin, which counts how often its buttons were asked for and does what the arm sets. */
final class OrderLoadButtonsGateway extends PaymentsPlugin
{
    public int $asked = 0;

    /** What the buttons code does besides: '' nothing, 'reads' its own order first, 'fails'. */
    public string $does = '';

    private int $depth = 0;

    public function onGetActions($event): void
    {
        $this->asked++;

        if ($this->does === 'fails') {
            throw new RuntimeException('LB4 down');
        }

        if ($this->does === 'reads') {
            // The check's own stop: a read that asks for the buttons again would never come back.
            if ($this->depth >= 3) {
                throw new RuntimeException('LB3 went round');
            }

            $this->depth++;

            try {
                $this->getOrder($event->getOrder()->id());
            } finally {
                $this->depth--;
            }
        }

        $event->add('lb_pay', 'LB pay')->readOnly();
    }

    public function readMine(int $order): bool
    {
        return $this->getOrder($order) !== null;
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }

    public function onOrderProcessView($event): void
    {
    }

    public function onOrderCompleteView($event): void
    {
    }
}

/** The Standard carrier's plugin, which counts how often its buttons were asked for. */
final class OrderLoadButtonsCarrier extends ShipmentsPlugin
{
    public int $asked = 0;

    public function onGetActions($event): void
    {
        $this->asked++;
        $event->add('lb_ship', 'LB ship')->readOnly();
    }

    public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
    {
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }
}

$k = new DisputeKit('order load buttons', run: 'zloadbtn');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$method = $k->method();
$order = $k->order($method, 1000.0);
$gateway = new OrderLoadButtonsGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
$carrier = new OrderLoadButtonsCarrier(['name' => 'standard', 'type' => 'alfa-shipments', 'params' => new Registry()]);
$app->bootPlugin('standard', 'alfa-payments');
$app->bootPlugin('standard', 'alfa-shipments');
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-payments'] = $gateway;
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-shipments'] = $carrier;

$pay = (int) PaymentLedger::create([
    'id_order' => $order, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => 5.0, 'id_payment_method' => $method,
    'transaction_id' => 'lb_' . $k->run . '_' . bin2hex(random_bytes(3)),
]);
$parcel = (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending']);
$load = static fn (): ?object => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true])->getItem($order);
$ids = static fn (array $actions): array => array_values(array_map(static fn ($action): string => (string) (\is_array($action) ? ($action['id'] ?? '') : ($action->id ?? '')), $actions));

/** One act: [what it gave, what the page was told, how often the payment's plugin and the shipment's were asked for buttons]. */
$act = static function (callable $do, string $does = '') use ($app, $gateway, $carrier): array {
    $app->getMessageQueue(true);
    $gateway->asked = 0;
    $carrier->asked = 0;
    $gateway->does = $does;

    try {
        $gave = $do();
    } finally {
        $gateway->does = '';
    }

    return [$gave, html_entity_decode(implode(' ', array_column($app->getMessageQueue(true), 'message')), ENT_QUOTES, 'UTF-8'), [$gateway->asked, $carrier->asked]];
};

// [LB1]
$got = $act(static function () use ($load): array {
    $read = $load();

    return [
        \is_object($read), \count($read->payments ?? []), \count($read->shipments ?? []),
        property_exists($read->payments[0], 'actions'), property_exists($read->shipments[0], 'actions'),
    ];
});
$k->check('[LB1] ★ a load of an order asks neither the payment\'s plugin nor the shipment\'s for its buttons and puts none on its rows', $got, [[true, 1, 1, false, false], '', [0, 0]]);
$k->check('[LB1] ★ a plugin\'s own read of its order asks none either', $act(static fn (): bool => $gateway->readMine($order)), [true, '', [0, 0]]);

// [LB2]
$got = $act(static function () use ($load, $ids): array {
    $read = $load();

    return [
        \in_array('lb_pay', $ids(ActionRegistry::getPaymentActions($read->payments[0], $read)), true),
        \in_array('lb_ship', $ids(ActionRegistry::getShipmentActions($read->shipments[0], $read)), true),
    ];
});
$k->check('[LB2] ★ the order page\'s own question gives each row its buttons, each plugin asked once', $got, [[true, true], '', [1, 1]]);
$got = $act(static function () use ($load, $ids, $pay, $parcel): array {
    $all = ActionRegistry::orderActions(order: $load());

    return [\in_array('lb_pay', $ids($all['payments'][$pay] ?? []), true), \in_array('lb_ship', $ids($all['shipments'][$parcel] ?? []), true)];
});
$k->check('[LB2] ★ the answer by row (the page\'s JSON, the REST API\'s actions route) gives them too, each plugin asked once', $got, [[true, true], '', [1, 1]]);

// Over REST the requests run in processes of their own, where the Standard plugins themselves answer.
$api = ApiCall::open($db, (string) $app->get('secret'));
$read = $api->request('GET', 'v1/alfa/orders/' . $order, raw: true);
$offered = $api->request('GET', 'v1/alfa/orders/' . $order . '/actions', raw: true);
$k->check('[LB2] ★ over REST the order is read without buttons on its payment, and the actions route gives the payment\'s', [
    (int) $read['status'], \array_key_exists('actions', (array) ($read['json']['data']['attributes']['payments'][0] ?? ['actions' => 'no payment read'])),
    (int) $offered['status'], \in_array('mark_paid', $ids((array) ($offered['json']['data']['attributes']['payments'][$pay] ?? [])), true),
], [200, false, 200, true]);

// [LB3]
$got = $act(static function () use ($load, $ids): bool {
    $read = $load();

    return \in_array('lb_pay', $ids(ActionRegistry::getPaymentActions($read->payments[0], $read)), true);
}, 'reads');
$k->check('[LB3] ★ a plugin whose buttons code reads its own order gives its buttons, asked once, and nothing is said', $got, [true, '', [1, 0]]);

// [LB4]
$loaded = $act(static fn (): bool => \is_object($load()), 'fails');
$drawn = $act(static function () use ($load): int {
    $read = $load();
    ActionRegistry::getPaymentActions($read->payments[0], $read);

    return 0;
}, 'fails');
$k->check('[LB4] ★ a plugin whose buttons code fails: a load says nothing to the page, the order page\'s question names the payment and the failure', [
    'the load' => $loaded,
    'the order page' => [str_contains($drawn[1], "Payment #{$pay}: EXCEPTION: "), str_contains($drawn[1], 'LB4 down'), $drawn[2]],
], [
    'the load' => [true, '', [0, 0]],
    'the order page' => [true, true, [1, 0]],
]);

$k->finish();

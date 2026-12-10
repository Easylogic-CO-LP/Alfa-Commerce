<?php

/**
 * EVERY ORDER LINE CARRIES ITS AUTHORITY, SO ITS QUANTITY CAN BE CHANGED.
 *
 * A line's authority is the whole-line money its price was made of (OrderLineMoney: the undiscounted and the ordinary
 * totals beside the charged one, the saving, the unit a piece is paid). A change of the line's quantity on its own
 * terms rescales it; a line written without it was refused (409 over REST, "This line has no authoritative line
 * totals" on the order screen). Every writer of an order line now takes the line's money from OrderLineMoney: the
 * order screen's line writer, the checkout through OrderCreator, and OrderCreator for a line whose writer states its
 * money (a subscription renewal).
 *
 *   [LA1] ★ an order created on the order screen with a line (OrderModel::save(), the create the REST API runs too):
 *         the line carries its authority
 *   [LA2] ★ its quantity changed through the order model (saveOrderItem(), price left unchanged): saved, the gross
 *         rescaled from its own, rounded once, the net its split at the line's rate
 *   [LA3] ★ its quantity changed over REST (PATCH v1/alfa/orders/:id/lines/:lineId with the quantity alone): 200,
 *         rescaled the same way
 *   [LA4] ★ a renewal's line (the Subscriptions plugin's own draft when the plugin is installed, else a draft of the
 *         same keys) written by OrderCreator: base and reference are the cycle's total, no saving, the payable unit the
 *         gross a piece
 *   [LA5] ★ its quantity changed through the order model and over REST: rescaled as the order screen's line is
 *   [LA6] ★ a renewal at an agreed rate finer than the money (0.125 a piece, 1000 pieces): the rate is the line's custom
 *         price and its own whole line is the total; a new quantity re-extends the rate, through the order model (2000:
 *         250.00) and over REST (3000: 375.00)
 *   [LA7] refused before anything is written, in the sentence that says why: a line stating half a pair, a line that
 *         states no total, money that is not an OrderLineMoney
 *   [LA8] the order read over REST (GET v1/alfa/orders/:id): every field of its line is a column of the line's row, so
 *         none is always empty
 *   [census] nothing of the run is left, the line tables the order screen writes included
 *
 * Fixtures: the disputes kit's (DisputeKit.php): a product of the run's own that tracks no stock, a quiet status, the
 * shop's default currency; every order is the run's own, placed without touching stock, and removed by id. All of it
 * is rows of a run of the suite's own tables (harness IsolatedRun, word zola), as every request's writes are, dropped
 * with it; the census reads the shop's tables on their own prefix, and no statement of the run may name one. No mail is
 * sent (MailOff).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-line-authority-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderLineMoney;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use Joomla\CMS\Factory;

MailOff::engage();

$k = new DisputeKit('order-line-authority', run: 'zola');
$db = $k->db;
$p = $k->p;
$run = 'LA' . $k->run;
$currency = $k->currency;
$api = ApiCall::open($db, (string) Factory::getApplication()->get('secret'));
register_shutdown_function(static fn () => $api->close());

// The line tables the order screen's writer reaches beyond the kit's, counted before and after, emptied of the run's
// orders before the kit removes them.
$lineTables = array_values(array_filter(
    ['alfa_order_item_fields', 'alfa_order_contributions', 'alfa_order_shipment_items', 'alfa_order_downloads', 'alfa_order_item_cart_rule'],
    static fn (string $table): bool => (string) $db->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== '',
));
$count = static function () use ($db, $p, $lineTables): array {
    $counts = [];

    foreach ($lineTables as $table) {
        $counts[$table] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$table}`")->loadResult();
    }

    return $counts;
};
$linesBefore = $count();
$clearLines = static function () use ($k, $db, $p, $lineTables): void {
    $orders = array_values(array_unique(array_filter(array_map('intval', $k->owned['orders']))));

    if ($orders === []) {
        return;
    }

    foreach ($lineTables as $table) {
        try {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order IN (" . implode(',', $orders) . ')')->execute();
        } catch (\Throwable $e) {
            echo '  teardown: ', $e->getMessage(), "\n";
        }
    }
};
register_shutdown_function($clearLines);

/** @var OrderModel $model The order screen's model, as the order screen and the REST API run it. */
$model = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** A stored line, as text. */
$row = static fn (int $line): array => (array) $db->setQuery(
    'SELECT quantity, tax_rate, total_price_tax_excl, total_price_tax_incl, base_total_tax_excl, base_total_tax_incl, reference_total_tax_excl,'
    . ' reference_total_tax_incl, discount_amount_tax_incl, payable_unit, custom_unit_price_tax_incl, custom_total_tax_excl, custom_total_tax_incl'
    . " FROM `{$p}alfa_order_items` WHERE id = {$line}",
)->loadAssoc();
/** An amount as minor units of the order's money; null for NULL. */
$minor = static fn (mixed $amount): ?int => $amount === null ? null : Money::of((string) $amount, $currency)->getMinorUnits();
/** Whether each authority column holds a figure. */
$authority = static fn (array $line): array => array_map(
    static fn (string $column): bool => ($line[$column] ?? null) !== null,
    array_combine($names = ['base_total_tax_excl', 'base_total_tax_incl', 'reference_total_tax_excl', 'reference_total_tax_incl', 'payable_unit'], $names),
);
$allHeld = array_fill_keys(['base_total_tax_excl', 'base_total_tax_incl', 'reference_total_tax_excl', 'reference_total_tax_incl', 'payable_unit'], true);
/** A whole-line gross at another quantity: its minor units times the new over the old quantity, rounded once, half away from zero. */
$rescaled = static function (int $gross, int $from, int $to): int {
    $numerator = $gross * $to;
    $quotient = intdiv($numerator, $from);

    if (2 * abs($numerator - $quotient * $from) >= $from) {
        $quotient += $numerator < 0 ? -1 : 1;
    }

    return $quotient;
};
/** The net of a gross split at a stored rate, in minor units. */
$split = static fn (int $gross, mixed $rate): int => OrderLineMoney::netAtStoredRate(gross: Money::ofMinor($gross, $currency), taxRate: (float) $rate)->getMinorUnits();
/** The money of a stored line: [quantity, gross, net, base gross, saving gross], in minor units. */
$money = static fn (array $line): array => [(int) $line['quantity'], $minor($line['total_price_tax_incl']), $minor($line['total_price_tax_excl']), $minor($line['base_total_tax_incl']), $minor($line['discount_amount_tax_incl'])];
/** A line's quantity changed through the order model, the price left unchanged; the refusal's sentence when refused. */
$byModel = static function (int $orderId, int $lineId, int $quantity) use ($model, $k): ?string {
    $data = ['id' => $lineId, 'id_order' => $orderId, 'id_item' => $k->item, 'quantity' => $quantity];
    $told = \count(Factory::getApplication()->getMessageQueue());
    $saved = $model->saveOrderItem($data);
    $queue = \array_slice(Factory::getApplication()->getMessageQueue(), $told);

    return $saved ? null : (string) ($queue[0]['message'] ?? $model->getError() ?: 'refused');
};
/** A line's quantity changed over REST, the quantity alone; [status, the refusal's title]. */
$byRest = static function (int $orderId, int $lineId, int $quantity) use ($api): array {
    $answer = $api->request('PATCH', "v1/alfa/orders/{$orderId}/lines/{$lineId}", ['quantity' => $quantity], raw: true);

    return [(int) $answer['status'], (int) $answer['status'] === 200 ? '' : ApiCall::errorTitle($answer)];
};
/** The expected money after a quantity change of a line kept on its own terms: [quantity, gross, net, base gross, saving gross]. */
$expected = static function (array $before, int $to) use ($minor, $rescaled, $split): array {
    $from = (int) $before['quantity'];
    $gross = $rescaled($minor($before['total_price_tax_incl']), $from, $to);
    $base = $rescaled($minor($before['base_total_tax_incl']), $from, $to);

    return [$to, $gross, $split($gross, $before['tax_rate']), $base, max(0, $base - $gross)];
};

try {
    // [LA1] An order created on the order screen with a line: the create the screen and the REST API run.
    $data = [
        'id' => 0, 'id_user' => $k->member, 'id_order_status' => $k->status, 'id_currency' => (string) $currency->getId(), 'silent' => 1,
        'note' => $run . ' order screen', 'lines' => [['id_item' => $k->item, 'quantity' => 2]],
    ];
    $created = $model->save($data);
    $orderA = (int) $model->getState('order.id');

    if ($orderA > 0) {
        $k->owned['orders'][] = FixtureIds::id('alfa_orders', $orderA);
    }

    $lineA = $orderA > 0 ? (int) $db->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderA}")->loadResult() : 0;

    if (!$created || $lineA <= 0) {
        echo '  note [LA1] the order was not created: ', json_encode(Factory::getApplication()->getMessageQueue(), JSON_UNESCAPED_UNICODE), "\n";
    }

    $placedA = $lineA > 0 ? $row($lineA) : [];
    $k->check('[LA1] ★ an order created on the order screen with a line: the line carries its authority', [$created, $lineA > 0, $placedA === [] ? null : $authority($placedA)], [true, true, $allHeld]);

    if ($lineA > 0) {
        $refusal = $byModel($orderA, $lineA, 3);
        $k->check('[LA2] ★ its quantity changed through the order model: saved, rescaled from its own money', [$refusal, $money($row($lineA))], [null, $expected($placedA, 3)]);

        $afterModel = $row($lineA);
        $k->check('[LA3] ★ its quantity changed over REST: 200, rescaled from its own money', [$byRest($orderA, $lineA, 4), $money($row($lineA))], [[200, ''], $expected($afterModel, 4)]);
    }

    // [LA8] The order read over REST: every field of a line is read from a column of its row.
    if ($lineA > 0) {
        $read = $api->request('GET', "v1/alfa/orders/{$orderA}", null, raw: true);
        $lines = (array) ($read['json']['data']['attributes']['lines'] ?? []);
        $k->check('[LA8] the order read over REST: every field of its line is a column of the line\'s row', [
            (int) $read['status'], \count($lines),
            array_values(array_diff(array_keys((array) ($lines[0] ?? [])), array_keys($db->getTableColumns('#__alfa_order_items')))),
        ], [200, 1, []]);
    }

    // [LA4] A renewal's line: the Subscriptions plugin's own draft when it is installed, else one of the same keys.
    $engineClass = 'Alfa\\Plugin\\Alfa\\Subscriptions\\Engine\\SubscriptionEngine';
    $renewal = static function (int $quantity, ?string $rate, string $total) use ($engineClass, $k, $currency, $run): array {
        $subscription = (object) [
            'id_user' => $k->member, 'id_currency' => $currency->getId(), 'id_payment_method' => 0, 'id_item' => $k->item, 'id_combination' => null,
            'quantity' => $quantity, 'name' => json_encode(['en_gb' => 'Renewal line ' . $run], JSON_UNESCAPED_UNICODE), 'sku' => $run,
            'tax_rate' => 24.0, 'tax_name' => 'VAT 24% ' . $run, 'custom_unit_price_tax_incl' => $rate, 'total_price_tax_incl' => $total,
        ];

        if (class_exists($engineClass)) {
            $engine = new $engineClass();
            $draft = (new \ReflectionMethod($engineClass, 'buildRenewalDraft'))->invoke($engine, $subscription, null);
        } else {
            // The keys the renewal's draft states: its whole line, its net the split of its gross, the agreed rate with its pair.
            $gross = $rate === null ? Money::of($total, $currency) : Money::ofRateTimesQuantity(rate: $rate, quantity: $quantity, currency: $currency);
            $net = OrderLineMoney::netAtStoredRate(gross: $gross, taxRate: 24.0);
            $draft = ['id_user' => $k->member, 'id_currency' => $currency->getId(), 'source' => 'renewal', 'actor_name' => 'Subscriptions', 'created_by' => $k->member, 'lines' => [[
                'id_item' => $k->item, 'quantity' => $quantity, 'name' => $subscription->name, 'sku' => $run,
                'total_price_tax_excl' => StoredDecimal::of(value: $net), 'total_price_tax_incl' => StoredDecimal::of(value: $gross),
                'custom_unit_price_tax_incl' => $rate,
                'custom_total_tax_excl' => $rate === null ? null : StoredDecimal::of(value: $net),
                'custom_total_tax_incl' => $rate === null ? null : StoredDecimal::of(value: $gross),
                'tax_rate' => 24.0, 'tax_name' => $subscription->tax_name,
            ]]];
        }

        // The run's own order: the kit's customer, its quiet status, no stock taken; the rest is the renewal's.
        $draft = ['customer_name' => 'Renewal ' . $run, 'customer_email' => 'test@easylogic.gr', 'id_order_status' => $k->status, 'deduct_stock' => false] + $draft;
        $made = OrderCreator::create(draft: $draft);
        $k->owned['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

        return [(int) $made->orderId, (int) $made->lineIds[0], (string) $draft['source']];
    };

    if (!class_exists($engineClass)) {
        echo "  note [LA4] the Subscriptions plugin is not installed: the renewal's draft is written with the keys it states\n";
    }

    [$orderR, $lineR, $source] = $renewal(3, null, '100.00');
    $placedR = $row($lineR);
    $k->check('[LA4] ★ a renewal\'s line (3 a cycle, 100.00 with 24% VAT): base and reference are the total, no saving, the payable unit the gross a piece', [
        $source, $authority($placedR), $money($placedR), $minor($placedR['reference_total_tax_incl']), (string) $placedR['payable_unit'],
    ], ['renewal', $allHeld, [3, 10000, 8065, 10000, 0], 10000, '33.33333333']);

    $refusal = $byModel($orderR, $lineR, 5);
    $k->check('[LA5] ★ the renewal line\'s quantity changed through the order model (3 to 5): 166.67, its net 134.41', [$refusal, $money($row($lineR))], [null, [5, 16667, 13441, 16667, 0]]);
    $k->check('[LA5] ★ the renewal line\'s quantity changed over REST (5 to 6): 200, 200.00, its net 161.29', [$byRest($orderR, $lineR, 6), $money($row($lineR))], [[200, ''], [6, 20000, 16129, 20000, 0]]);

    // [LA6] A renewal at an agreed rate finer than the money.
    [$orderT, $lineT] = $renewal(1000, '0.125', '125.00');
    $placedT = $row($lineT);
    $pair = static fn (array $line): array => [$minor($line['custom_total_tax_incl']), $minor($line['custom_total_tax_excl'])];
    $k->check('[LA6] ★ a renewal at 0.125 a piece for 1000: the rate is the custom price, its own whole line the total (125.00, its net 100.81)', [
        $authority($placedT), (string) $placedT['custom_unit_price_tax_incl'], $money($placedT), $pair($placedT),
    ], [$allHeld, '0.12500000', [1000, 12500, 10081, 12500, 0], [12500, 10081]]);

    $refusal = $byModel($orderT, $lineT, 2000);
    $atModel = $row($lineT);
    $k->check('[LA6] ★ 2000 through the order model: the rate re-extended, 250.00, its net 201.61', [$refusal, $money($atModel)[1], $money($atModel)[2], $pair($atModel)], [null, 25000, 20161, [25000, 20161]]);
    $atRest = $byRest($orderT, $lineT, 3000);
    $k->check('[LA6] ★ 3000 over REST: 200, the rate re-extended, 375.00, its net 302.42', [$atRest, $money($row($lineT))[1], $money($row($lineT))[2], $pair($row($lineT))], [[200, ''], 37500, 30242, [37500, 30242]]);

    // [LA7] Refused before anything is written.
    $lastOrder = static fn (): int => (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_orders`")->loadResult();
    $refused = static function (array $line) use ($k, $currency, $run): string {
        try {
            $made = OrderCreator::create(draft: ['id_user' => $k->member, 'customer_name' => 'Refused ' . $run, 'customer_email' => 'test@easylogic.gr',
                'id_order_status' => $k->status, 'id_currency' => $currency->getId(), 'deduct_stock' => false, 'source' => 'admin', 'created_by' => 0,
                'lines' => [['id_item' => $k->item, 'quantity' => 1] + $line]]);
            $k->owned['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

            return 'written';
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
    };
    $last = $lastOrder();
    $sentences = [
        'half' => $refused(['total_price_tax_excl' => '10.00', 'total_price_tax_incl' => '12.40', 'base_total_tax_incl' => '15.00']),
        'no total' => $refused(['unit_price_tax_excl' => '10.00', 'unit_price_tax_incl' => '12.40']),
        'not money' => $refused(['money' => ['total_price_tax_incl' => '12.40']]),
    ];
    $k->check('[LA7] refused before anything is written, each in its sentence', [
        str_contains($sentences['half'], 'base_total_tax_excl and base_total_tax_incl together'),
        str_contains($sentences['no total'], 'total_price_tax_excl and total_price_tax_incl'),
        str_contains($sentences['not money'], 'not an OrderLineMoney'),
        $lastOrder() === $last,
    ], [true, true, true, true]);

    if (!str_contains($sentences['half'], 'together')) {
        echo '  note [LA7] ', json_encode($sentences, JSON_UNESCAPED_UNICODE), "\n";
    }
} catch (\Throwable $thrown) {
    $k->check('the suite ran to its end', \get_class($thrown) . ': ' . $thrown->getMessage() . ' @ ' . basename($thrown->getFile()) . ':' . $thrown->getLine(), null);
}

Factory::getApplication()->getMessageQueue(true);
$clearLines();
$k->check('[census] the line tables the order screen writes hold the rows they held', $count(), $linesBefore);
$k->finish();

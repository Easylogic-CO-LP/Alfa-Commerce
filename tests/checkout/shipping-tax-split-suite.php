<?php

/**
 * THE SHIPPING TAX OF A MIXED ORDER: ONE CALCULATION, FIXED, PROPORTIONAL OR HIGHEST, FROZEN ON THE PARCEL.
 *
 * A shipping method says how its charge is taxed (Shipping tax): Fixed, its own tax rules; Proportional to the items,
 * the charge split by the value of the order's shipped items at each tax rate (each line's net after its own
 * discounts), each part taxed at its rate; Highest rate of the items. Items at 0% take their part untaxed, only
 * untaxed items leave the shipping untaxed, virtual products take no part. ShippingTaxSplit is the one calculation;
 * the cart (CartPluginDispatch) and the parcel ledger (ShipmentLedger) both ask it.
 *
 *   [C1]-[C9] the calculation, against this suite's own integer arithmetic: the owner's example (10.00 at 6% and
 *        50.00 at 24%, 5.00 net: 0.83 + 0.05 at 6%, 4.17 + 1.00 at 24%), the same entered with tax included, Highest,
 *        Fixed, a 0% item, a discounted item, one rate, free items, no items, a split again by its frozen parts, the
 *        weighted rate, and the parts' stored text read back and refused when it is not a list of parts.
 *   [G1]-[G2] the cart hands the calculation its shipped goods: payable lines only, virtual products left out, each
 *        line's effective rate, its first tax rule's name and its net after its own discounts.
 *   [L1]-[L15] the parcel ledger, on orders and shipping methods of the run's own: a charge entered on a Proportional
 *        method (tax excluded and tax included), a Highest method, a Fixed method; a 0% item, a discounted item, only
 *        untaxed items, a virtual item; a figure or a rate that is not the calculation's refused, naming the split;
 *        a change of a split parcel split again by its frozen parts, its rate kept; the placement parcel a carrier
 *        writes with its order's parts, refused when they do not make its charge, and a further parcel at no charge
 *        holding the same split of nothing.
 *   [S1]-[S6] the setting and the schema: the resolver reads the method's mode; the method form offers the three
 *        choices, Proportional by default, and its Shipping taxes only under Fixed; the install SQL, the update file
 *        (an updated shop's methods at Fixed, a new method at Proportional) and script.php NEW_COLUMNS agree; no other
 *        path computes a shipping charge's tax.
 *   [T1]-[T3] every row the run wrote is gone and every table it can reach holds the rows it held; of the task queue,
 *        the bells and the price index, which the shop writes meanwhile (harness BackgroundTables), none of the run's
 *        own rows is left.
 *
 * FIXTURES. The shipping methods live in this process's own copies of the method tables (tests/harness/ProcessSeam.php):
 * no visitor sees them and no shop method is written. The run's products (unpublished, no stock), orders, parcels and
 * addresses are its own and removed by id on every exit path; every id is printed on the "fixture ids:" line. No mail
 * is sent: the orders are created through OrderCreator, which sends none.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/shipping-tax-split-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or define('_JEXEC', 1);
\defined('JPATH_BASE') or define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Service\Cart\CartIdentity;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartResolution;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Site\Service\Cart\CartPluginDispatch;
use Alfa\Component\Alfa\Site\Service\Cart\HydratedCart;
use Alfa\Component\Alfa\Site\Service\Order\Order;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedTax;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\TaxSummary;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingCharge;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingPriceEntryMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxModeResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxPart;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxSplit;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;

/**
 * One assertion, compared strictly.
 *
 * @param string $label The check label.
 * @param mixed  $got   What happened.
 * @param mixed  $want  What had to happen.
 */
function sts_check(string $label, $got, $want): bool
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return true;
    }

    $fail++;
    echo "  FAIL {$label}\n       got:  " . var_export($got, true) . "\n       want: " . var_export($want, true) . "\n";

    return false;
}

/** @param string $title The section about to run. */
function sts_section(string $title): void
{
    echo "\n{$title}\n";
}

echo "The shipping tax of a mixed order\n", str_repeat('=', 78), "\n";

// The oracle: committed rows on a second connection, which never sees this process's copies of the method tables.
$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);
$op = $oracle->getPrefix();
$run = bin2hex(random_bytes(4));
$tag = 'STS' . strtoupper($run);

$existing = array_map('strval', $oracle->setQuery('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->loadColumn() ?: []);

/** The per-language tables of a base table that carry the given key column and a name. */
$languageTables = static function (string $base, string $key) use ($oracle, $op, $existing): array {
    return array_values(array_filter($existing, static function (string $table) use ($oracle, $op, $base, $key): bool {
        if (!preg_match('/^' . preg_quote($op . $base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            return false;
        }

        $columns = $oracle->setQuery('SHOW COLUMNS FROM `' . $table . '`')->loadColumn() ?: [];

        return \in_array($key, $columns, true) && \in_array('name', $columns, true);
    }));
};
$itemNameTables = $languageTables('alfa_items', 'id_item');
$methodNameTables = $languageTables('alfa_shipments', 'id_shipment');

$censusTables = array_values(array_filter(array_merge(array_map(static fn (string $t): string => $op . $t, [
    'alfa_orders', 'alfa_order_items', 'alfa_order_shipments', 'alfa_order_shipment_items', 'alfa_order_activity_log',
    'alfa_order_cart_rule', 'alfa_order_item_fields', 'alfa_order_contributions', 'alfa_order_payments', 'alfa_user_info',
    'alfa_items', 'alfa_items_categories', 'alfa_items_prices', 'alfa_items_price_index', 'alfa_shipments', 'alfa_shipment_taxes',
    'alfa_inventory_stock', 'alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_operations',
    'alfa_inventory_effect_outbox', 'alfa_inventory_line_provenance', 'alfa_outbound_deliveries', 'alfa_notifications', 'alfa_tasks',
]), $itemNameTables, $methodNameTables), static fn (string $t): bool => \in_array($t, $existing, true)));

$census = static function () use ($oracle, $censusTables): array {
    $counts = [];

    foreach ($censusTables as $table) {
        $counts[$table] = (int) $oracle->setQuery('SELECT COUNT(*) FROM `' . $table . '`')->loadResult();
    }

    return $counts;
};
$openingCensus = $census();
// When the run began: the delayed runs of the shop's checks its writes owe are withdrawn from then (DelayedRuns).
$since = DelayedRuns::since(db: $oracle);
$userInfoMark = (int) $oracle->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$op}alfa_user_info`")->loadResult();

// Teardown, registered before the first fixture.
$state = ['torn' => false, 'orders' => [], 'items' => [], 'userinfo' => []];

$sweep = static function () use (&$state, $db, $p, $itemNameTables, $userInfoMark, $since): void {
    try {
        while ($db->getConnection() && (int) $db->setQuery('SELECT @@in_transaction')->loadResult() !== 0) {
            $db->transactionRollback();
        }
    } catch (\Throwable) {
    }

    if ($state['torn']) {
        return;
    }

    $failed = false;
    $group = static function (callable $work) use (&$failed): void {
        try {
            $work();
        } catch (\Throwable $e) {
            $failed = true;
            echo '  note [T-sweep] a teardown group did not complete: ', $e->getMessage(), "\n";
        }
    };
    $ids = static fn (string $key): array => array_values(array_filter(array_unique(array_map('intval', $state[$key])), static fn (int $id): bool => $id > 0));

    foreach ($ids('orders') as $orderId) {
        $group(static function () use (&$state, $db, $p, $orderId, $userInfoMark): void {
            foreach ($db->setQuery(
                "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id = {$orderId}
                 UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id = {$orderId}",
            )->loadColumn() ?: [] as $addressId) {
                if ((int) $addressId > $userInfoMark) {
                    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $addressId);
                }
            }

            foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_cart_rule', 'alfa_order_activity_log', 'alfa_order_payments',
                'alfa_order_shipments', 'alfa_order_contributions', 'alfa_order_item_fields'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = {$orderId}")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = {$orderId}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = {$orderId}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id = {$orderId}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId}")->execute();
            $db->setQuery(
                "DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('order:' . $orderId)
                . ' OR dedup_key = ' . $db->quote('orders.activitylog.' . $orderId)
                . ' OR url = ' . $db->quote('index.php?option=com_alfa&task=order.edit&id=' . $orderId),
            )->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = {$orderId}")->execute();
        });
    }

    foreach ($ids('userinfo') as $addressId) {
        $group(static fn () => $db->setQuery(
            "DELETE FROM `{$p}alfa_user_info` WHERE id = {$addressId}
               AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orders` o WHERE o.id_address_delivery = {$addressId} OR o.id_address_invoice = {$addressId})",
        )->execute());
    }

    $items = $ids('items');

    if ($items !== []) {
        $group(static function () use ($db, $p, $items, $itemNameTables): void {
            $list = implode(',', $items);

            // The stock ledger of the run's products, with the stock records it moved: by product, never by order or
            // document, so a movement of the run's on a product that is not the run's is left for the census to name.
            foreach (['alfa_inventory_reservations', 'alfa_inventory_movements', 'alfa_inventory_stock'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE item_id IN ({$list})")->execute();
            }

            foreach ($itemNameTables as $table) {
                $db->setQuery('DELETE FROM `' . $table . '` WHERE id_item IN (' . $list . ')')->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_items_price_index` WHERE item_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_items_categories` WHERE item_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE item_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id IN ({$list})")->execute();
        });
    }

    // The delayed runs of the shop's checks the run's writes owed and that have not started.
    $group(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    $state['torn'] = !$failed;
};

$verified = false;

$verify = static function () use (&$state, &$verified, $oracle, $op, $census, $openingCensus, $since): void {
    if ($verified) {
        return;
    }

    $verified = true;
    $ids = static fn (string $key): array => array_values(array_filter(array_unique(array_map('intval', $state[$key])), static fn (int $id): bool => $id > 0));
    $countIn = static fn (string $table, string $column, array $rows): int => $rows === [] ? 0
        : (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$op}{$table}` WHERE `{$column}` IN (" . implode(',', $rows) . ')')->loadResult();

    sts_section('[T] teardown');
    sts_check('[T1] no order, line, parcel, history row or address of the run is left',
        $countIn('alfa_orders', 'id', $ids('orders')) + $countIn('alfa_order_items', 'id_order', $ids('orders'))
        + $countIn('alfa_order_shipments', 'id_order', $ids('orders')) + $countIn('alfa_order_activity_log', 'id_order', $ids('orders'))
        + $countIn('alfa_user_info', 'id', $ids('userinfo')), 0);
    sts_check('[T2] no product of the run is left', $countIn('alfa_items', 'id', $ids('items')), 0);

    $closing = $census();
    $moved = [];

    foreach ($openingCensus as $table => $before) {
        if (($closing[$table] ?? -1) !== $before && !BackgroundTables::owns(table: $table, prefix: $op)) {
            $moved[$table] = ['before' => $before, 'after' => $closing[$table] ?? -1];
        }
    }

    // The task queue, the bells and the price index are written by the shop meanwhile: the run's own rows in them are
    // counted instead, by its orders and its products.
    $orders = $ids('orders');
    $orderList = implode(',', $orders ?: [0]);
    $notices = array_merge(
        array_map(static fn (int $id): string => $oracle->quote('order:' . $id), $orders),
        array_map(static fn (int $id): string => $oracle->quote('orders.activitylog.' . $id), $orders),
    );
    $links = array_map(static fn (int $id): string => $oracle->quote('index.php?option=com_alfa&task=order.edit&id=' . $id), $orders);
    $ownRows = [
        // Its orders' tasks, and the delayed runs of the shop's checks its writes owed (DelayedRuns).
        'alfa_tasks' => ($orders === [] ? 0 : (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$op}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$orderList})")->loadResult())
            + \count(DelayedRuns::left(db: $oracle, since: $since)),
        'alfa_notifications' => $orders === [] ? 0 : (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$op}alfa_notifications` WHERE dedup_key IN (" . implode(',', $notices) . ') OR url IN (' . implode(',', $links) . ')',
        )->loadResult(),
        'alfa_items_price_index' => $countIn('alfa_items_price_index', 'item_id', $ids('items')),
    ];

    foreach (array_filter($ownRows) as $table => $rows) {
        $moved[$op . $table] = ['rows of the run' => $rows];
    }

    $busy = BackgroundTables::movedLine(before: $openingCensus, after: $closing, prefix: $op);

    if ($busy !== '') {
        echo "  note [T3] {$busy}\n";
    }

    sts_check('[T3] every table the run can reach holds exactly the rows it held, the real method tables included (' . \count($openingCensus) . ' tables)', [$moved, ProcessSeam::untouched()], [[], []]);
    echo "\nshipping tax split: {$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";
};

register_shutdown_function(static function () use ($sweep, $verify): void {
    $sweep();
    $verify();

    if ($GLOBALS['fail'] > 0) {
        exit(1);
    }
});

// The oracle's arithmetic: whole minor units and thousandths of a percent, rounded half away from zero, never the code
// under test.
$half = static fn (int $numerator, int $denominator): int => intdiv(2 * $numerator + $denominator, 2 * $denominator);
$cumulative = static function (int $amount, array $weights) use ($half): array {
    $whole = array_sum($weights);
    $sofar = 0;
    $given = 0;
    $parts = [];

    foreach ($weights as $weight) {
        $sofar += $weight;
        $target = $half($amount * $sofar, $whole);
        $parts[] = $target - $given;
        $given = $target;
    }

    return $parts;
};
/** The parts of a net split by values, each taxed on its net: [rate text, value, net, tax] in minor units. */
$splitNet = static function (int $net, array $groups) use ($cumulative, $half): array {
    $nets = $cumulative($net, array_column($groups, 1));
    $out = [];

    foreach ($groups as $i => [$rate, $value, $thousandths]) {
        $out[] = [$rate, $value, $nets[$i], $half($nets[$i] * $thousandths, 100000)];
    }

    return $out;
};
/** The parts of a gross split by value times (1 + rate), each net divided back at its rate. */
$splitGross = static function (int $gross, array $groups) use ($cumulative, $half): array {
    $grosses = $cumulative($gross, array_map(static fn (array $g): int => $g[1] * (100000 + $g[2]), $groups));
    $out = [];

    foreach ($groups as $i => [$rate, $value, $thousandths]) {
        $partNet = $half($grosses[$i] * 100000, 100000 + $thousandths);
        $out[] = [$rate, $value, $partNet, $grosses[$i] - $partNet];
    }

    return $out;
};
/** The values' weighted rate at three places, as the rate column prints it. */
$weighted = static function (array $groups) use ($half): string {
    $thousandths = $half(array_sum(array_map(static fn (array $g): int => $g[1] * $g[2], $groups)), array_sum(array_column($groups, 1)));

    return intdiv($thousandths, 1000) . '.' . str_pad((string) ($thousandths % 1000), 3, '0', STR_PAD_LEFT);
};

// [0] preconditions
sts_section('[0] preconditions');

$superUserId = 0;

foreach ($db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 ORDER BY id ASC")->loadColumn() ?: [] as $candidate) {
    if (Access::check((int) $candidate, 'core.admin')) {
        $superUserId = (int) $candidate;
        break;
    }
}

$quietStatus = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_orders_statuses`
      WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0 AND stock_operation = 0
        AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
        AND grants_downloads = 0 AND requires_paid = 0
      ORDER BY id ASC",
    0,
    1,
)->loadResult();
$currency = Currency::getDefault();
$scale = $currency->getDecimalPlaces();
$columns = static fn (string $table): array => array_map('strval', $oracle->setQuery('SHOW COLUMNS FROM `' . $op . $table . '`')->loadColumn() ?: []);

$ready = sts_check('[0a] the run can judge: a Super User, a quiet status, a two-place currency, the method and parcel columns of the Shipping tax',
    [
        $superUserId > 0,
        $quietStatus > 0,
        $scale,
        \in_array('shipping_tax_mode', $columns('alfa_shipments'), true),
        array_values(array_intersect(['shipping_tax_mode', 'shipping_tax_parts'], $columns('alfa_order_shipments'))),
    ],
    [true, true, 2, true, ['shipping_tax_mode', 'shipping_tax_parts']]);

if (!$ready) {
    exit(1);
}

$app->loadIdentity(new User($superUserId));
$minor = static fn (Money $money): int => $money->getMinorUnits();
$text = static fn (int $amount): string => intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
$m = static fn (string $amount): Money => Money::of($amount, $currency);
$partsOf = static fn (ShippingCharge|null $charge): array => $charge === null ? [] : array_map(
    static fn (ShippingTaxPart $part): array => [$part->rate, $minor($part->itemsNet), $minor($part->net), $minor($part->tax)],
    $charge->parts,
);

// [C] the calculation
sts_section('[C] the calculation (ShippingTaxSplit)');

$book = ['rate' => 6.0, 'name' => 'VAT 6% ' . $tag, 'net' => $m('10.00')];
$lamp = ['rate' => 24.0, 'name' => 'VAT 24% ' . $tag, 'net' => $m('50.00')];
$mixed = [['6', 1000, 6000], ['24', 5000, 24000]];

$c1 = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$book, $lamp]);
sts_check('[C1] the owner\'s example: 10.00 at 6% and 50.00 at 24%, shipping 5.00 without tax, is 0.83 + 0.05 at 6% and 4.17 + 1.00 at 24%: 6.05, a rate of 21.000, no chain of its own',
    [$partsOf($c1), $minor($c1->taxExcl), $minor($c1->tax), $minor($c1->taxIncl), ShippingTaxSplit::rateOf($c1->parts), $c1->chain, $c1->mode],
    [array_map(static fn (array $p): array => [$p[0], $p[1], $p[2], $p[3]], $splitNet(500, $mixed)), 500, 105, 605, $weighted($mixed), [], ShippingTaxMode::Proportional]);
sts_check('[C1b] the figures are the owner\'s, literally', $partsOf($c1), [['6', 1000, 83, 5], ['24', 5000, 417, 100]]);

$c2 = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxIncluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$book, $lamp]);
sts_check('[C2] the same charge entered with tax included: the gross shared by value times (1 + rate), each part divided back at its rate, the customer pays exactly 5.00',
    [$partsOf($c2), $minor($c2->taxIncl)],
    [$splitGross(500, $mixed), 500]);

$c3 = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Highest, chain: [], goods: [$book, $lamp]);
sts_check('[C3] Highest rate of the items: the whole charge at 24%, one chain naming its rule, no parts',
    [$minor($c3->tax), $minor($c3->taxIncl), $c3->chain, $c3->parts, $c3->mode],
    [$half(500 * 24000, 100000), 620, [['rate' => '24', 'name' => 'VAT 24% ' . $tag]], [], ShippingTaxMode::Highest]);

$vat24 = new AppliedTax(id: 0, name: 'Method VAT', rate: 24.0, jurisdiction: 'national');
$c4 = ShippingTaxSplit::charge(entered: $m('10.00'), entry: ShippingPriceEntryMode::TaxIncluded, mode: ShippingTaxMode::Fixed, chain: [$vat24], goods: [$book, $lamp]);
sts_check('[C4] Fixed: the method\'s own rule, whatever the items, exactly as before (10.00 with tax at 24% is 8.06 + 1.94)',
    [$minor($c4->taxExcl), $minor($c4->tax), $c4->chain, $c4->parts, $c4->mode],
    [806, 194, [['rate' => '24', 'name' => 'Method VAT']], [], ShippingTaxMode::Fixed]);

$exempt = ['rate' => 0.0, 'name' => '', 'net' => $m('20.00')];
$lamp40 = ['rate' => 24.0, 'name' => 'VAT 24% ' . $tag, 'net' => $m('40.00')];
$c5 = ShippingTaxSplit::charge(entered: $m('6.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$exempt, $lamp40]);
sts_check('[C5] an item at 0% takes its part untaxed: 6.00 over 20.00 at 0% and 40.00 at 24% is 2.00 untaxed and 4.00 + 0.96',
    [$partsOf($c5), ShippingTaxSplit::rateOf($c5->parts)],
    [$splitNet(600, [['0', 2000, 0], ['24', 4000, 24000]]), $weighted([['0', 2000, 0], ['24', 4000, 24000]])]);

// A lamp of 50.00 sold at 40.00 after its own discount weighs 40.00.
$c6 = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$book, $lamp40]);
sts_check('[C6] a discounted item weighs its net after its discount: 10.00 and 40.00 split 5.00 as 1.00 + 0.06 and 4.00 + 0.96, a rate of 20.400',
    [$partsOf($c6), ShippingTaxSplit::rateOf($c6->parts)],
    [$splitNet(500, [['6', 1000, 6000], ['24', 4000, 24000]]), '20.400']);

$c7a = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$exempt]);
$c7b = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Highest, chain: [], goods: [$exempt]);
$c7c = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: []);
$c7d = ShippingTaxSplit::charge(entered: $m('10.00'), entry: ShippingPriceEntryMode::TaxIncluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$lamp, $lamp40]);
$c7e = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [
    ['rate' => 6.0, 'name' => 'A', 'net' => $m('0')], ['rate' => 24.0, 'name' => 'B', 'net' => $m('0')],
]);
sts_check('[C7] only untaxed items, no items: untaxed under Proportional and Highest; items at one rate: that rate as one chain, no parts; free items only: their highest rate',
    [
        [$minor($c7a->tax), $c7a->chain, $c7a->parts], [$minor($c7b->tax), $c7b->chain], [$minor($c7c->tax), $c7c->chain],
        [$minor($c7d->taxExcl), $c7d->chain, $c7d->parts], [$minor($c7e->tax), $c7e->chain],
    ],
    [
        [0, [], []], [0, []], [0, []],
        [806, [['rate' => '24', 'name' => 'VAT 24% ' . $tag]], []], [120, [['rate' => '24', 'name' => 'B']]],
    ]);

$c8 = ShippingTaxSplit::again(entered: $m('7.00'), entry: ShippingPriceEntryMode::TaxExcluded, parts: $c1->parts);
sts_check('[C8] a changed charge is split again by the values its parts froze, its rate unchanged',
    [$partsOf($c8), ShippingTaxSplit::rateOf($c8->parts)],
    [$splitNet(700, $mixed), '21.000']);

$stored = ShippingTaxPart::listText($c1->parts);
sts_check('[C9] the parts as the parcel stores them, read back whole; a single part, a rate with more than three places, a figure finer than the money and two parts at one rate are none',
    [
        $stored,
        $partsOf(ShippingTaxSplit::again(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, parts: ShippingTaxPart::listOf($stored, $currency))),
        ShippingTaxPart::listOf('[]', $currency),
        ShippingTaxPart::listOf('[{"rate":"6","name":"","items_net":"1.00","net":"1.00","tax":"0.06"}]', $currency),
        ShippingTaxPart::listOf('[{"rate":"6.0001","name":"","items_net":"1.00","net":"1.00","tax":"0.06"},{"rate":"24","name":"","items_net":"1.00","net":"1.00","tax":"0.24"}]', $currency),
        ShippingTaxPart::listOf('[{"rate":"6","name":"","items_net":"1.001","net":"1.00","tax":"0.06"},{"rate":"24","name":"","items_net":"1.00","net":"1.00","tax":"0.24"}]', $currency),
        ShippingTaxPart::listOf('[{"rate":"6","name":"","items_net":"1.00","net":"1.00","tax":"0.06"},{"rate":"6.000","name":"","items_net":"1.00","net":"1.00","tax":"0.06"}]', $currency),
    ],
    [
        '[{"rate":"6","name":"VAT 6% ' . $tag . '","items_net":"10.00","net":"0.83","tax":"0.05"},{"rate":"24","name":"VAT 24% ' . $tag . '","items_net":"50.00","net":"4.17","tax":"1.00"}]',
        $partsOf($c1),
        [],
        null,
        null,
        null,
        null,
    ]);

// [G] the cart hands the calculation its shipped goods
sts_section('[G] the cart\'s goods (CartPluginDispatch)');

/** A cart line as the hydrator gives one: its price object answers the tax summary and the net the engine priced. */
$cartLine = static function (int $id, float $rate, string $name, string $net, bool $virtual = false, bool $unavailable = false) use ($m): object {
    $netMoney = $m($net);
    $price = new class ($netMoney, $rate, $name) {
        public function __construct(private Money $net, private float $rate, private string $name)
        {
        }

        public function getTaxes(): TaxSummary
        {
            return new TaxSummary(
                $this->net->percentage($this->rate),
                $this->rate,
                $this->rate > 0 ? [new AppliedTax(id: 0, name: $this->name, rate: $this->rate, jurisdiction: 'national')] : [],
            );
        }

        public function getSubtotal(): Money
        {
            return $this->net;
        }
    };

    return (object) ['id' => $id, 'id_item' => $id, 'quantity' => 1, 'unavailable' => $unavailable ? 'gone' : null, 'data' => (object) ['is_virtual' => $virtual ? 1 : 0, 'price' => $price]];
};
$cart = HydratedCart::of(
    identity: CartIdentity::of(cartId: 0, recognizeKey: '', mode: CartResolution::Current),
    subject: CartSubject::ambient(),
    row: null,
    lines: [
        // The rate a chain of rates charges reads as its float: 24% is 23.999999999999996.
        $cartLine(1, 6.0, 'VAT 6% ' . $tag, '10.00'),
        $cartLine(2, (1.24 - 1) * 100, 'VAT 24% ' . $tag, '50.00'),
        $cartLine(3, 6.0, 'VAT 6% ' . $tag, '30.00', virtual: true),
        $cartLine(4, 13.0, 'VAT 13% ' . $tag, '99.00', unavailable: true),
    ],
);
$shippedGoods = new \ReflectionMethod(CartPluginDispatch::class, 'shippedGoods');
$goods = $shippedGoods->invoke(null, $cart);

sts_check('[G1] the cart hands the shipped goods: the payable lines that are not virtual, each with its rate, its first rule\'s name and its net',
    array_map(static fn (array $line): array => [ShippingTaxPart::rateText($line['rate']), $line['name'], $minor($line['net'])], $goods),
    [['6', 'VAT 6% ' . $tag, 1000], ['24', 'VAT 24% ' . $tag, 5000]]);
sts_check('[G2] and the charge the cart prices from them is the one calculation\'s, the owner\'s example',
    $partsOf(ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: $goods)),
    [['6', 1000, 83, 5], ['24', 5000, 417, 100]]);

// [L] the parcel ledger, on orders and methods of the run's own
sts_section('[L] the parcel ledger (ShipmentLedger)');

$methodNames = [];

foreach ($methodNameTables as $table) {
    $methodNames[substr($table, \strlen($op))] = array_map('strval', $oracle->setQuery('SHOW COLUMNS FROM `' . $table . '`')->loadColumn() ?: []);
}

ProcessSeam::engage($db, 'alfa_shipments', 'alfa_shipment_taxes', ...array_keys($methodNames));

$makeMethod = static function (string $name, string $entry, string $mode) use ($methodNames, $tag): int {
    $id = ProcessSeam::insert('alfa_shipments', [
        'type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 0, 'ordering' => 0,
        'created_by' => 0, 'modified_by' => 0, 'state' => 0, 'price_entry_mode' => $entry, 'shipping_tax_mode' => $mode,
    ]);

    foreach ($methodNames as $table => $tableColumns) {
        $row = ['id_shipment' => $id, 'name' => $name . ' ' . $tag];

        if (\in_array('description', $tableColumns, true)) {
            $row['description'] = '';
        }

        ProcessSeam::link($table, $row);
    }

    return $id;
};

$proportionalExcl = $makeMethod('Proportional, prices without tax', 'tax_excluded', 'proportional');
$proportionalIncl = $makeMethod('Proportional, prices with tax', 'tax_included', 'proportional');
$highest = $makeMethod('Highest rate', 'tax_excluded', 'highest');
$fixed = $makeMethod('Fixed, no shipping taxes', 'tax_excluded', 'fixed');
echo "       methods: proportional/excl {$proportionalExcl}, proportional/incl {$proportionalIncl}, highest {$highest}, fixed {$fixed}\n";

$makeItem = static function (string $sku, int $virtual) use ($db, $itemNameTables, &$state): int {
    $item = (object) [
        'id_category_default' => 0, 'sku' => $sku, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0.5, 'is_virtual' => $virtual, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $state['items'][] = FixtureIds::id('alfa_items', (int) $item->id);

    foreach ($itemNameTables as $table) {
        $row = (object) ['id_item' => (int) $item->id, 'name' => 'Shipping tax split ' . $sku, 'alias' => 'shipping-tax-split-' . (int) $item->id];
        $db->insertObject($table, $row);
    }

    return (int) $item->id;
};

$bookItem = $makeItem($tag . '-BOOK', 0);
$lampItem = $makeItem($tag . '-LAMP', 0);
$exemptItem = $makeItem($tag . '-EXEMPT', 0);
$downloadItem = $makeItem($tag . '-DOWNLOAD', 1);

/** An order line as frozen: its whole amounts, its rate and its rule's name. */
$line = static fn (int $itemId, string $excl, string $incl, float $rate, string $taxName, string $discountExcl = '0', string $discountIncl = '0'): array => [
    'id_item' => $itemId, 'quantity' => 1, 'name' => json_encode(['en_gb' => 'Shipping tax split line'], JSON_UNESCAPED_UNICODE),
    'sku' => 'STS-' . $itemId, 'unit_price_tax_excl' => $excl, 'unit_price_tax_incl' => $incl,
    'total_price_tax_excl' => $excl, 'total_price_tax_incl' => $incl, 'tax_rate' => $rate, 'tax_name' => $taxName,
    'discount_amount_tax_excl' => $discountExcl, 'discount_amount_tax_incl' => $discountIncl,
];
$bookLine = $line($bookItem, '10.00', '10.60', 6.0, 'VAT 6% ' . $tag);
$lampLine = $line($lampItem, '50.00', '62.00', 24.0, 'VAT 24% ' . $tag);
$lamp40Line = $line($lampItem, '40.00', '49.60', 24.0, 'VAT 24% ' . $tag, '10.00', '12.40');

$makeOrder = static function (string $who, array $lines) use ($db, $quietStatus, $tag, &$state): int {
    $address = (object) ['id_user' => 0, 'name' => 'Shipping Tax ' . $who . ' ' . $tag, 'email' => 'shipping.tax.' . strtolower($who) . '@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);

    $created = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => (string) $address->name, 'customer_email' => (string) $address->email, 'customer_is_guest' => 1,
        'id_order_status' => $quietStatus, 'id_address_delivery' => (int) $address->id, 'id_address_invoice' => (int) $address->id,
        'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Shipping tax split suite', 'id_currency' => 0, 'lines' => $lines,
    ]);
    $state['orders'][] = FixtureIds::id('alfa_orders', (int) $created->orderId);

    return (int) $created->orderId;
};

/** A charge entered on an order as the order screen's parcel popup or the REST API enters it; the queue it left. */
$enter = static function (int $orderId, int $methodId, array $figures) use ($app): array {
    $app->getMessageQueue(true);
    $id = ShipmentLedger::create(['id_order' => $orderId, 'id_shipment_method' => $methodId, 'status' => 'pending'] + $figures, entered: true);

    return [(int) $id, implode(' ', array_map(static fn (array $message): string => (string) $message['message'], $app->getMessageQueue(true)))];
};

/** A parcel as stored, on the second connection. */
$parcel = static function (int $id) use ($oracle, $op): ?array {
    $row = $oracle->setQuery(
        "SELECT shipping_cost_tax_excl, shipping_cost_tax_incl, shipping_tax_rate, shipping_tax_chain, shipping_tax_mode, shipping_tax_parts, shipping_charge_basis
           FROM `{$op}alfa_order_shipments` WHERE id = {$id}",
    )->loadAssoc();

    return $row === null ? null : [
        'excl' => (int) round((float) $row['shipping_cost_tax_excl'] * 100),
        'incl' => (int) round((float) $row['shipping_cost_tax_incl'] * 100),
        'rate' => (string) $row['shipping_tax_rate'],
        'chain' => json_decode((string) $row['shipping_tax_chain'], true),
        'mode' => (string) $row['shipping_tax_mode'],
        'parts' => json_decode((string) $row['shipping_tax_parts'], true),
        'basis' => (string) $row['shipping_charge_basis'],
    ];
};
/** Parts as the parcel stores them, from the oracle's figures. */
$storedParts = static fn (array $parts, array $names): array => array_map(
    static fn (array $part, string $name): array => ['rate' => $part[0], 'name' => $name, 'items_net' => $text($part[1]), 'net' => $text($part[2]), 'tax' => $text($part[3])],
    $parts,
    $names,
);
$mixedNames = ['VAT 6% ' . $tag, 'VAT 24% ' . $tag];

$orderL1 = $makeOrder('L1', [$bookLine, $lampLine]);
[$parcelL1] = $enter($orderL1, $proportionalExcl, ['shipping_cost_tax_excl' => '5.00']);
sts_check('[L1] Proportional, prices without tax: 5.00 entered alone on the book and the lamp is frozen as 5.00 net, 6.05 gross, 21.000, no chain, its two parts',
    $parcel($parcelL1),
    ['excl' => 500, 'incl' => 605, 'rate' => $weighted($mixed), 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts($splitNet(500, $mixed), $mixedNames), 'basis' => 'tax_excluded']);

$orderL2 = $makeOrder('L2', [$bookLine, $lampLine]);
[$parcelL2] = $enter($orderL2, $proportionalIncl, ['shipping_cost_tax_incl' => '5.00']);
$l2 = $splitGross(500, $mixed);
sts_check('[L2] Proportional, prices with tax: 5.00 entered alone is the gross; the net and the parts are worked out',
    $parcel($parcelL2),
    ['excl' => $l2[0][2] + $l2[1][2], 'incl' => 500, 'rate' => '21.000', 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts($l2, $mixedNames), 'basis' => 'tax_included']);

$orderL3 = $makeOrder('L3', [$bookLine, $lampLine]);
[$parcelL3] = $enter($orderL3, $highest, ['shipping_cost_tax_excl' => '5.00']);
sts_check('[L3] Highest rate of the items: 5.00 net at 24%, one chain naming the lamp\'s rule, no parts',
    $parcel($parcelL3),
    ['excl' => 500, 'incl' => 620, 'rate' => '24.000', 'chain' => [['rate' => '24', 'name' => 'VAT 24% ' . $tag]], 'mode' => 'highest', 'parts' => [], 'basis' => 'tax_excluded']);

$orderL4 = $makeOrder('L4', [$bookLine, $lampLine]);
[$parcelL4, $l4Queue] = $enter($orderL4, $fixed, ['shipping_cost_tax_excl' => '5.00']);
[$parcelL4b] = $enter($orderL4, $fixed, ['shipping_cost_tax_excl' => '5.00', 'shipping_cost_tax_incl' => '5.00']);
sts_check('[L4] Fixed, as before: a method with no shipping taxes is untaxed whatever the items, and its figures are stated whole (the net alone is refused: the gross reads as 0)',
    [$parcelL4, $l4Queue !== '', $parcel($parcelL4b)],
    [0, true, ['excl' => 500, 'incl' => 500, 'rate' => '0.000', 'chain' => [], 'mode' => 'fixed', 'parts' => [], 'basis' => 'tax_excluded']]);

$zeroGroups = [['0', 2000, 0], ['24', 4000, 24000]];
$orderL5 = $makeOrder('L5', [$line($exemptItem, '20.00', '20.00', 0.0, ''), $line($lampItem, '40.00', '49.60', 24.0, 'VAT 24% ' . $tag)]);
[$parcelL5] = $enter($orderL5, $proportionalExcl, ['shipping_cost_tax_excl' => '6.00']);
sts_check('[L5] a 0% item: 6.00 over 20.00 at 0% and 40.00 at 24% is a 0% part of 2.00 and 4.00 + 0.96, a rate of 16.000',
    $parcel($parcelL5),
    ['excl' => 600, 'incl' => 696, 'rate' => $weighted($zeroGroups), 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts($splitNet(600, $zeroGroups), ['', 'VAT 24% ' . $tag]), 'basis' => 'tax_excluded']);

$discountGroups = [['6', 1000, 6000], ['24', 4000, 24000]];
$orderL6 = $makeOrder('L6', [$bookLine, $lamp40Line]);
[$parcelL6] = $enter($orderL6, $proportionalExcl, ['shipping_cost_tax_excl' => '5.00']);
sts_check('[L6] a discounted item: the lamp sold at 40.00 after 10.00 off weighs 40.00',
    $parcel($parcelL6),
    ['excl' => 500, 'incl' => 602, 'rate' => '20.400', 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts($splitNet(500, $discountGroups), $mixedNames), 'basis' => 'tax_excluded']);

$orderL7 = $makeOrder('L7', [$line($exemptItem, '20.00', '20.00', 0.0, '')]);
$orderL7b = $makeOrder('L7b', [$line($exemptItem, '20.00', '20.00', 0.0, '')]);
[$parcelL7] = $enter($orderL7, $proportionalExcl, ['shipping_cost_tax_excl' => '5.00']);
[$parcelL7b] = $enter($orderL7b, $highest, ['shipping_cost_tax_excl' => '5.00']);
sts_check('[L7] only untaxed items: the shipping is untaxed under Proportional and under Highest',
    [$parcel($parcelL7), $parcel($parcelL7b)],
    [
        ['excl' => 500, 'incl' => 500, 'rate' => '0.000', 'chain' => [], 'mode' => 'proportional', 'parts' => [], 'basis' => 'tax_excluded'],
        ['excl' => 500, 'incl' => 500, 'rate' => '0.000', 'chain' => [], 'mode' => 'highest', 'parts' => [], 'basis' => 'tax_excluded'],
    ]);

$orderL8 = $makeOrder('L8', [$line($downloadItem, '30.00', '31.80', 6.0, 'VAT 6% ' . $tag), $lampLine]);
[$parcelL8] = $enter($orderL8, $proportionalExcl, ['shipping_cost_tax_excl' => '5.00']);
sts_check('[L8] a virtual product takes no part: beside the lamp, the shipping is all at 24%',
    $parcel($parcelL8),
    ['excl' => 500, 'incl' => 620, 'rate' => '24.000', 'chain' => [['rate' => '24', 'name' => 'VAT 24% ' . $tag]], 'mode' => 'proportional', 'parts' => [], 'basis' => 'tax_excluded']);

$orderL9 = $makeOrder('L9', [$bookLine, $lampLine]);
[$refusedL9, $queueL9] = $enter($orderL9, $proportionalExcl, ['shipping_cost_tax_excl' => '5.00', 'shipping_cost_tax_incl' => '6.00']);
[$refusedL10, $queueL10] = $enter($orderL9, $proportionalExcl, ['shipping_cost_tax_excl' => '5.00', 'shipping_tax_rate' => '24']);
sts_check('[L9] a gross that is not the calculation\'s is refused, naming the gross the items make and each part; nothing is written',
    [$refusedL9, str_contains($queueL9, '6.05'), str_contains($queueL9, '0.83 + 0.05') && str_contains($queueL9, '4.17 + 1.00')],
    [0, true, true]);
sts_check('[L10] a rate that is not the weighted rate is refused, naming it; and the order still holds no parcel',
    [$refusedL10, str_contains($queueL10, '21%'), (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$op}alfa_order_shipments` WHERE id_order = {$orderL9}")->loadResult()],
    [0, true, 0]);

$app->getMessageQueue(true);
$changed = ShipmentLedger::update($parcelL1, ['id_order' => $orderL1, 'shipping_cost_tax_excl' => '7.00'], entered: true);
sts_check('[L11] a change of a split parcel\'s charge is split again by the values its parts froze: 7.00 net, the gross and the parts worked out, the rate kept',
    [$changed, $parcel($parcelL1)],
    [true, ['excl' => 700, 'incl' => 700 + array_sum(array_column($splitNet(700, $mixed), 3)), 'rate' => '21.000', 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts($splitNet(700, $mixed), $mixedNames), 'basis' => 'tax_excluded']]);

$before = $parcel($parcelL1);
$app->getMessageQueue(true);
$rerated = ShipmentLedger::update($parcelL1, ['id_order' => $orderL1, 'shipping_cost_tax_excl' => '8.00', 'shipping_tax_rate' => '24'], entered: true);
sts_check('[L12] a split parcel keeps its rate: a change stating another is refused and the parcel is as it was',
    [$rerated, $parcel($parcelL1)],
    [false, $before]);

// The placement parcel: the order as placement hands it to the parcel writer, with the charge it froze.
$orderL13 = $makeOrder('L13', [$bookLine, $lampLine]);
$placed = static function (int $orderId, int $methodId, Money $gross, Money $net, float $rate, array $parts) use ($oracle, $op): Order {
    $row = $oracle->setQuery("SELECT * FROM `{$op}alfa_orders` WHERE id = {$orderId}")->loadObject();
    $row->id_shipment_method = $methodId;
    $row->items = [];
    $row->total_shipping_tax_incl = $gross;
    $row->total_shipping_tax_excl = $net;
    $row->shipping_tax_rate = $rate;
    $row->shipping_charge_basis = 'tax_excluded';
    $row->shipping_tax_chain = [];
    $row->shipping_tax_mode = 'proportional';
    $row->shipping_tax_parts = array_map(static fn (ShippingTaxPart $part): array => $part->toArray(), $parts);

    return Order::of($row);
};
$c1Named = ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: [$book, $lamp]);
$orderObject = $placed($orderL13, $proportionalExcl, $c1Named->taxIncl, $c1Named->taxExcl, $c1Named->taxRate, $c1Named->parts);
$carrierParcel = (int) ShipmentLedger::for($orderObject)->pending()->cost($orderObject->shipmentTotal(), $orderObject->shipmentTotalExcl(), $orderObject->shipmentTaxRate())->save();
sts_check('[L13] the placement parcel freezes the order\'s split: its parts, Proportional, no chain, the weighted rate, how its figures were formed',
    $parcel($carrierParcel),
    ['excl' => 500, 'incl' => 605, 'rate' => '21.000', 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts($splitNet(500, $mixed), $mixedNames), 'basis' => 'tax_excluded']);

$orderL14 = $makeOrder('L14', [$bookLine, $lampLine]);
$wrong = $placed($orderL14, $proportionalExcl, $m('6.00'), $m('5.00'), 21.0, $c1Named->parts);
$app->getMessageQueue(true);
$refusedCarrier = ShipmentLedger::for($wrong)->pending()->cost($wrong->shipmentTotal(), $wrong->shipmentTotalExcl(), $wrong->shipmentTaxRate())->save();
sts_check('[L14] a carrier\'s write whose parts do not make the charge it states is refused; nothing is written',
    [$refusedCarrier, (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$op}alfa_order_shipments` WHERE id_order = {$orderL14}")->loadResult()],
    [false, 0]);

// A further parcel a carrier records at no charge on the same order, as its documentation shows: cost(0, 0, the rate).
$app->getMessageQueue(true);
$furtherParcel = (int) ShipmentLedger::for($orderObject)->pending()->cost(0, 0, $orderObject->shipmentTaxRate())->save();
sts_check('[L15] a further parcel at no charge on a split order is the same split of nothing: Proportional, the weighted rate, its parts at zero over the same values',
    $parcel($furtherParcel),
    ['excl' => 0, 'incl' => 0, 'rate' => '21.000', 'chain' => [], 'mode' => 'proportional',
        'parts' => $storedParts([['6', 1000, 0, 0], ['24', 5000, 0, 0]], $mixedNames), 'basis' => 'tax_excluded']);

// [S] the setting and the schema
sts_section('[S] the setting and the schema');

sts_check('[S1] the resolver reads each method\'s own Shipping tax; no method, or one that is gone, is Fixed',
    [
        ShippingTaxModeResolver::ofMethod($proportionalExcl), ShippingTaxModeResolver::ofMethod($highest), ShippingTaxModeResolver::ofMethod($fixed),
        ShippingTaxModeResolver::ofMethod(0), ShippingTaxModeResolver::ofMethod(2147483000),
    ],
    [ShippingTaxMode::Proportional, ShippingTaxMode::Highest, ShippingTaxMode::Fixed, ShippingTaxMode::Fixed, ShippingTaxMode::Fixed]);

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$form = SourceFile::read($admin . '/forms/shipment.xml');
sts_check('[S2] the method form offers the three choices, Proportional by default, a REST create without it takes the form\'s default (every create takes the defaults its edit screen shows), and Shipping taxes shows only under Fixed',
    [
        (bool) preg_match('/name="shipping_tax_mode"[^>]*default="proportional"/s', $form),
        substr_count($form, 'COM_ALFA_SHIPMENT_TAX_MODE_'),
        (bool) preg_match('/name="taxes"[^>]*showon="shipping_tax_mode:fixed"/s', $form),
        str_contains(SourceFile::code(JPATH_ROOT . '/api/components/com_alfa/src/Controller/HasApiGuards.php'), '$data = $this->withScreenDefaults($data);'),
    ],
    [true, 3, true, true]);

$install = SourceFile::read($admin . '/sql/install.mysql.utf8.sql');
$update = SourceFile::read($admin . '/sql/updates/mysql/2.3.0.sql');
$definition = static function (string $sql, string $table, string $column): string {
    $start = strpos($sql, 'CREATE TABLE IF NOT EXISTS `' . $table . '` (');
    $body = $start === false ? '' : substr($sql, $start, strpos($sql, ') ENGINE', $start) - $start);

    return preg_match('/^\s*`' . preg_quote($column, '/') . '` (.+?),?$/m', $body, $match) === 1 ? rtrim($match[1], ',') : '';
};
$methodMode = $definition($install, '#__alfa_shipments', 'shipping_tax_mode');
$parcelMode = $definition($install, '#__alfa_order_shipments', 'shipping_tax_mode');
$parcelParts = $definition($install, '#__alfa_order_shipments', 'shipping_tax_parts');
$addAt = strpos($update, "ALTER TABLE `#__alfa_shipments` ADD COLUMN `shipping_tax_mode` " . str_replace("DEFAULT 'proportional'", "DEFAULT 'fixed'", $methodMode));
$modifyAt = strpos($update, "ALTER TABLE `#__alfa_shipments` MODIFY `shipping_tax_mode` " . $methodMode . ';');
sts_check('[S3] a new shop\'s methods start at Proportional; an updated shop\'s are added at Fixed, then the default is Proportional for a method made after; the parcels\' columns are in both files',
    [
        str_starts_with($methodMode, "enum('fixed','proportional','highest') NOT NULL DEFAULT 'proportional'"),
        $addAt !== false && $modifyAt !== false && $addAt < $modifyAt,
        str_contains($update, "ADD COLUMN `shipping_tax_mode` " . $parcelMode . ' AFTER `shipping_tax_chain` /** CAN FAIL **/;'),
        str_contains($update, "ADD COLUMN `shipping_tax_parts` " . $parcelParts . ' AFTER `shipping_tax_mode` /** CAN FAIL **/;'),
        str_starts_with($parcelMode, "varchar(16) NOT NULL DEFAULT 'fixed'"),
        str_starts_with($parcelParts, "text NOT NULL DEFAULT ('[]')"),
    ],
    [true, true, true, true, true, true]);

$script = SourceFile::read($admin . '/script.php');
sts_check('[S4] script.php adds the three columns to a shop that recorded 2.3.0 before them, each exactly as the install SQL defines it',
    [
        str_contains($script, "'shipping_tax_mode' => [\"" . str_replace('"', '\\"', $methodMode) . "\", 'price_entry_mode']"),
        str_contains($script, "'shipping_tax_mode' => [\"" . str_replace('"', '\\"', $parcelMode) . "\", 'shipping_tax_chain']"),
        str_contains($script, "'shipping_tax_parts' => [\"" . str_replace('"', '\\"', $parcelParts) . "\", 'shipping_tax_mode']"),
    ],
    [true, true, true]);

$columnDefault = static fn (string $table, string $column): string => trim((string) $oracle->setQuery(
    "SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$op}{$table}' AND COLUMN_NAME = '{$column}'",
)->loadResult(), "'");
sts_check('[S5] this shop\'s tables: a method made now starts at Proportional, a parcel written without a mode is Fixed with no parts',
    [$columnDefault('alfa_shipments', 'shipping_tax_mode'), $columnDefault('alfa_order_shipments', 'shipping_tax_mode')],
    ['proportional', 'fixed']);

$site = JPATH_SITE . '/components/com_alfa';
$dispatch = SourceFile::code($site . '/src/Service/Cart/CartPluginDispatch.php');
$ledger = SourceFile::code($admin . '/src/Service/Order/ShipmentLedger.php');
sts_check('[S6] one calculation: the cart and the ledger price and check a shipping charge only through ShippingTaxSplit, and the placement freezes the mode and the parts',
    [
        str_contains($dispatch, 'ShippingTaxSplit::charge('), str_contains($dispatch, 'ShippingCharge::fromEntered('),
        str_contains($ledger, 'ShippingTaxSplit::charge('), str_contains($ledger, 'ShippingTaxSplit::again('), str_contains($ledger, 'ShippingCharge::fromEntered('),
        str_contains(SourceFile::code($site . '/src/Service/Checkout/OrderPlacement.php'), "\$this->order->shipping_tax_parts = \$this->completedTotals['shipping_parts'];"),
    ],
    [true, false, true, true, false, true]);

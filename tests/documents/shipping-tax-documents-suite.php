<?php

/**
 * A SHIPPING CHARGE SPLIT OVER SEVERAL TAX RATES IS DOCUMENTED ONE LINE PER RATE.
 *
 * A parcel whose charge was split by the order's items (Proportional, items at more than one rate) holds its parts
 * (shipping_tax_parts). Its documents print the shipping one line per part, at the part's rate with the name of the
 * rule the items at that rate carry, so each rate's VAT summary carries its part; a partial document claims what the
 * parcel has left, never twice; a credit note (the refund document) gives back from the invoice's lines rate by rate;
 * a shipping discount follows the shipping's rates. A charge at one rate (Fixed, Highest, Proportional over one rate)
 * is one line, as before. The order's own views read the same frozen parts.
 *
 *   [D1] the full invoice of a mixed order (10.00 at 6% and 50.00 at 24%, shipping 5.00 net): two shipping lines, 0.83
 *        + 0.05 at 6% and 4.17 + 1.00 at 24%, each naming its rule; VAT summary 6%: 10.83 / 0.65, 24%: 54.17 / 13.00.
 *   [D2] a partial invoice: the book with the shipping, then the lamp with none; the parcel has nothing left after the
 *        first.
 *   [D3] the refund: a credit note of 3.00 of the invoiced shipping, shared over its two rates by what each has left
 *        (0.44 and 2.56, nets 0.42 and 2.06), then one of the rest, which takes each rate's exact remainder.
 *   [D4] free shipping on a mixed order: the discount lines follow the shipping's rates and cancel each part exactly.
 *   [D5] Highest, Fixed and Proportional over one rate: one shipping line, at its one rate.
 *   [D6] a 0% item: its part is a 0% line, and the 0% summary carries it untaxed.
 *   [D7] a discounted item: the split follows the net after the discount.
 *   [D8] the order reconciliation takes each part's line at its own rate as consistent.
 *   [D9] the customer's order view and the order e-mail print the shipping's tax at each rate; free shipping prints
 *        none.
 *   [T1]-[T3] every row the run wrote is gone and every table it can reach holds the rows it held; of the task queue,
 *        the bells and the price index, which the shop writes meanwhile (harness BackgroundTables), none of the run's
 *        own rows is left.
 *
 * SEEDED, and why. The parcels are written as rows, with the figures the one calculation (ShippingTaxSplit) makes for
 * the order's items, as the placement freezes them: the demo's carrier does not price these orders. Every expected
 * figure is this suite's own integer arithmetic in minor units, never a figure the code under test hands back. The
 * run's products (unpublished, no stock), orders, parcels, rules, series, documents and addresses are its own and are
 * removed by id on every exit path.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/documents/shipping-tax-documents-suite.php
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
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderChargeLines;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedTax;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingCharge;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingPriceEntryMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxBreakdown;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxPart;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxSplit;
use Alfa\Component\Alfa\Site\Service\Summary\SummaryRow;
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

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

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
function std_check(string $label, $got, $want): bool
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
function std_section(string $title): void
{
    echo "\n{$title}\n";
}

echo "A shipping charge split over several tax rates is documented one line per rate\n", str_repeat('=', 78), "\n";

$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);
$op = $oracle->getPrefix();
$run = bin2hex(random_bytes(4));
$tag = 'STD' . strtoupper($run);

$existing = array_map('strval', $oracle->setQuery('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->loadColumn() ?: []);
$itemNameTables = array_values(array_filter($existing, static function (string $table) use ($oracle, $op): bool {
    if (!preg_match('/^' . preg_quote($op . 'alfa_items', '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
        return false;
    }

    $columns = $oracle->setQuery('SHOW COLUMNS FROM `' . $table . '`')->loadColumn() ?: [];

    return \in_array('id_item', $columns, true) && \in_array('name', $columns, true);
}));

$censusTables = array_values(array_filter(array_merge(array_map(static fn (string $t): string => $op . $t, [
    'alfa_documents', 'alfa_document_items', 'alfa_document_taxes', 'alfa_document_series',
    'alfa_orders', 'alfa_order_items', 'alfa_order_shipments', 'alfa_order_shipment_items', 'alfa_order_activity_log',
    'alfa_order_cart_rule', 'alfa_order_item_cart_rule', 'alfa_order_item_fields', 'alfa_order_contributions', 'alfa_order_payments',
    'alfa_user_info', 'alfa_items', 'alfa_items_categories', 'alfa_items_prices', 'alfa_items_price_index',
    'alfa_inventory_stock', 'alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_operations',
    'alfa_inventory_effect_outbox', 'alfa_inventory_line_provenance', 'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions',
    'alfa_outbound_deliveries', 'alfa_notifications', 'alfa_tasks',
]), $itemNameTables), static fn (string $t): bool => \in_array($t, $existing, true)));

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
$seriesCodes = ['STDI' . strtoupper($run), 'STDC' . strtoupper($run)];

// Teardown, registered before the first fixture.
$state = ['torn' => false, 'orders' => [], 'items' => [], 'userinfo' => [], 'series' => [], 'documents' => []];

$sweep = static function () use (&$state, $db, $p, $itemNameTables, $userInfoMark, $seriesCodes, $since): void {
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
    $orders = $ids('orders');

    if ($orders !== []) {
        $group(static function () use (&$state, $db, $p, $orders, $userInfoMark): void {
            $list = implode(',', $orders);

            foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order IN ({$list})")->loadColumn() ?: [] as $documentId) {
                $state['documents'][] = FixtureIds::id('alfa_documents', (int) $documentId);
            }

            foreach ($db->setQuery(
                "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
                 UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
            )->loadColumn() ?: [] as $addressId) {
                if ((int) $addressId > $userInfoMark) {
                    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $addressId);
                }
            }
        });
    }

    $documents = $ids('documents');

    if ($documents !== []) {
        $group(static function () use ($db, $p, $documents): void {
            $list = implode(',', $documents);
            $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_document_items` WHERE id_document IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'document' AND subject_id IN ({$list})")->execute();
            $db->setQuery(
                "DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ("
                . implode(',', array_map(static fn (int $id): string => $db->quote('documents.stockfailed.' . $id), $documents)) . ')',
            )->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id IN ({$list})")->execute();
        });
    }

    foreach ($orders as $orderId) {
        $group(static function () use ($db, $p, $orderId): void {
            foreach (['alfa_order_item_cart_rule', 'alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_cart_rule', 'alfa_order_activity_log',
                'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_contributions', 'alfa_order_item_fields'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = {$orderId}")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = {$orderId}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = {$orderId}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id = {$orderId}")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId}")->execute();
            $db->setQuery(
                "DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('order:' . $orderId)
                . ' OR dedup_key = ' . $db->quote('orders.activitylog.' . $orderId)
                . ' OR dedup_key LIKE ' . $db->quote('documents.autoissue.' . $orderId . '.%')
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

    $group(static function () use ($db, $p, $ids, $seriesCodes): void {
        $series = $ids('series');

        if ($series !== []) {
            $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id IN (" . implode(',', $series) . ')')->execute();
        }

        // The codes carry this run's random suffix, so they name no series of the shop's.
        $db->setQuery(
            "DELETE FROM `{$p}alfa_document_series` WHERE code IN (" . implode(',', array_map([$db, 'quote'], $seriesCodes)) . ')',
        )->execute();
    });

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

    std_section('[T] teardown');
    std_check('[T1] no document, document line or VAT summary row of the run is left, nor a series of its own',
        $countIn('alfa_documents', 'id', $ids('documents')) + $countIn('alfa_documents', 'id_order', $ids('orders'))
        + $countIn('alfa_document_items', 'id_document', $ids('documents')) + $countIn('alfa_document_taxes', 'id_document', $ids('documents'))
        + $countIn('alfa_document_series', 'id', $ids('series')), 0);
    std_check('[T2] no order, line, parcel, rule, history row, address or product of the run is left',
        $countIn('alfa_orders', 'id', $ids('orders')) + $countIn('alfa_order_items', 'id_order', $ids('orders'))
        + $countIn('alfa_order_shipments', 'id_order', $ids('orders')) + $countIn('alfa_order_cart_rule', 'id_order', $ids('orders'))
        + $countIn('alfa_order_activity_log', 'id_order', $ids('orders')) + $countIn('alfa_user_info', 'id', $ids('userinfo'))
        + $countIn('alfa_items', 'id', $ids('items')), 0);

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

    std_check('[T3] every table the run can reach holds exactly the rows it held (' . \count($openingCensus) . ' tables)', $moved, []);
    echo "\nshipping tax documents: {$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";
};

register_shutdown_function(static function () use ($sweep, $verify): void {
    $sweep();
    $verify();

    if ($GLOBALS['fail'] > 0) {
        exit(1);
    }
});

// The oracle's arithmetic: whole minor units and thousandths of a percent, rounded half away from zero.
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
/** A net split by values, each part taxed on its net: [rate text, value, net, tax]. */
$splitNet = static function (int $net, array $groups) use ($cumulative, $half): array {
    $nets = $cumulative($net, array_column($groups, 1));
    $out = [];

    foreach ($groups as $i => [$rate, $value, $thousandths]) {
        $out[] = [$rate, $value, $nets[$i], $half($nets[$i] * $thousandths, 100000)];
    }

    return $out;
};

// [0] preconditions
std_section('[0] preconditions');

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

$ready = std_check('[0a] the run can judge: com_alfa issues, the credit type draws on the credit pool, a Super User, a quiet status, a two-place currency, the parcel columns of the Shipping tax',
    [
        DocumentHelper::isIssuerEnabled(),
        DocumentHelper::poolOf(DocumentHelper::TYPE_CREDIT_INVOICE),
        $superUserId > 0,
        $quietStatus > 0,
        $currency->getDecimalPlaces(),
        array_values(array_intersect(['shipping_tax_mode', 'shipping_tax_parts'], array_map('strval', $oracle->setQuery("SHOW COLUMNS FROM `{$op}alfa_order_shipments`")->loadColumn() ?: []))),
    ],
    [true, DocumentHelper::POOL_CREDIT, true, true, 2, ['shipping_tax_mode', 'shipping_tax_parts']]);

if (!$ready) {
    exit(1);
}

$app->loadIdentity(new User($superUserId));
$m = static fn (string $amount): Money => Money::of($amount, $currency);

$makeItem = static function (string $sku) use ($db, $itemNameTables, &$state): int {
    $item = (object) [
        'id_category_default' => 0, 'sku' => $sku, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0.5, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $state['items'][] = FixtureIds::id('alfa_items', (int) $item->id);

    foreach ($itemNameTables as $table) {
        $row = (object) ['id_item' => (int) $item->id, 'name' => 'Shipping tax documents ' . $sku, 'alias' => 'shipping-tax-documents-' . (int) $item->id];
        $db->insertObject($table, $row);
    }

    return (int) $item->id;
};

$bookItem = $makeItem($tag . '-BOOK');
$lampItem = $makeItem($tag . '-LAMP');
$exemptItem = $makeItem($tag . '-EXEMPT');

$makeSeries = static function (string $docType, string $code) use ($db, $run, &$state): int {
    $series = (object) [
        'doc_type' => $docType, 'code' => $code, 'title' => 'shipping tax documents fixture ' . $run, 'prefix' => $code . '-',
        'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'current_year' => null, 'is_default' => 0, 'state' => 1,
        'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
    ];
    $db->insertObject('#__alfa_document_series', $series, 'id');
    $state['series'][] = FixtureIds::id('alfa_document_series', (int) $series->id);

    return (int) $series->id;
};

$salesSeries = $makeSeries(DocumentHelper::TYPE_INVOICE, $seriesCodes[0]);
$creditSeries = $makeSeries(DocumentHelper::TYPE_CREDIT_INVOICE, $seriesCodes[1]);

$names = ['VAT 6% ' . $tag, 'VAT 24% ' . $tag];
$line = static fn (int $itemId, string $excl, string $incl, float $rate, string $taxName, string $discountExcl = '0', string $discountIncl = '0'): array => [
    'id_item' => $itemId, 'quantity' => 1, 'name' => json_encode(['en_gb' => 'Shipping tax documents line'], JSON_UNESCAPED_UNICODE),
    'sku' => 'STD-' . $itemId, 'unit_price_tax_excl' => $excl, 'unit_price_tax_incl' => $incl,
    'total_price_tax_excl' => $excl, 'total_price_tax_incl' => $incl, 'tax_rate' => $rate, 'tax_name' => $taxName,
    'discount_amount_tax_excl' => $discountExcl, 'discount_amount_tax_incl' => $discountIncl,
];
$bookLine = $line($bookItem, '10.00', '10.60', 6.0, $names[0]);
$lampLine = $line($lampItem, '50.00', '62.00', 24.0, $names[1]);

$makeOrder = static function (string $who, array $lines) use ($db, $quietStatus, $tag, &$state): int {
    $address = (object) ['id_user' => 0, 'name' => 'Shipping Tax Documents ' . $who . ' ' . $tag, 'email' => 'shipping.tax.documents.' . strtolower($who) . '@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);

    $created = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => (string) $address->name, 'customer_email' => (string) $address->email, 'customer_is_guest' => 1,
        'id_order_status' => $quietStatus, 'id_address_delivery' => (int) $address->id, 'id_address_invoice' => (int) $address->id,
        'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Shipping tax documents suite', 'id_currency' => 0, 'lines' => $lines,
    ]);
    $state['orders'][] = FixtureIds::id('alfa_orders', (int) $created->orderId);

    return (int) $created->orderId;
};

/** The order's goods as the calculation reads them, from its frozen lines. */
$goodsOf = static function (int $orderId) use ($oracle, $op, $m): array {
    return array_map(
        static fn (object $row): array => ['rate' => (string) $row->tax_rate, 'name' => (string) $row->tax_name, 'net' => $m((string) $row->total_price_tax_excl)],
        $oracle->setQuery("SELECT tax_rate, tax_name, total_price_tax_excl FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadObjectList() ?: [],
    );
};

/** A parcel written as the placement freezes one: the charge the one calculation makes, its mode, chain and parts. */
$parcel = static function (int $orderId, ShippingCharge $charge, string $name) use ($db, $currency): int {
    $row = (object) [
        'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => $name, 'shipment_method_type' => '',
        'id_currency' => (int) $currency->getId(),
        'shipping_cost_tax_excl' => $charge->taxExcl->getAmount(), 'shipping_cost_tax_incl' => $charge->taxIncl->getAmount(),
        'shipping_tax_rate' => $charge->parts !== [] ? ShippingTaxSplit::rateOf($charge->parts) : number_format($charge->taxRate, 3, '.', ''),
        'shipping_charge_basis' => $charge->basis->value,
        'shipping_tax_chain' => (string) json_encode($charge->chain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'shipping_tax_mode' => $charge->mode->value,
        'shipping_tax_parts' => ShippingTaxPart::listText($charge->parts),
        'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
    ];
    $db->insertObject('#__alfa_order_shipments', $row, 'id');

    return (int) $row->id;
};

$orderItemLines = static function (int $orderId, ?array $only = null) use ($oracle, $op): array {
    $lines = [];

    foreach ($oracle->setQuery(
        "SELECT id, sku, quantity, unit_price_tax_excl, unit_price_tax_incl, total_price_tax_excl, total_price_tax_incl, tax_rate
           FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id",
    )->loadObjectList() ?: [] as $row) {
        if ($only !== null && !\in_array((int) $row->id, $only, true)) {
            continue;
        }

        $lines[] = [
            'line_type' => DocumentHelper::LINE_ITEM, 'id_order_item' => (int) $row->id, 'sku' => (string) $row->sku,
            'name' => 'Shipping tax documents line', 'quantity' => (float) $row->quantity,
            'unit_price_tax_excl' => (float) $row->unit_price_tax_excl, 'unit_price_tax_incl' => (float) $row->unit_price_tax_incl,
            'tax_rate' => (float) $row->tax_rate, 'total_tax_excl' => (float) $row->total_price_tax_excl, 'total_tax_incl' => (float) $row->total_price_tax_incl,
        ];
    }

    return $lines;
};
$lineIds = static fn (int $orderId): array => array_map('intval', $oracle->setQuery("SELECT id FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadColumn() ?: []);

/** A draft issued through the one write path; its id, or the error that refused it. */
$issue = static function (array $draft) use (&$state): array {
    try {
        $document = DocumentIssuer::issue($draft);
        $id = (int) ($document->id ?? 0);

        if ($id > 0) {
            $state['documents'][] = FixtureIds::id('alfa_documents', $id);
        }

        return ['doc' => $id, 'error' => ''];
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => $e->getMessage()];
    }
};

/** A sales invoice of the given item lines with the charges the sales builder adds. */
$invoice = static function (int $orderId, array $items, bool $final) use ($issue, $salesSeries, $tag): array {
    try {
        $lines = array_merge($items, OrderChargeLines::buildLines(orderId: $orderId, docType: DocumentHelper::TYPE_INVOICE, itemLines: $items, picks: null, finalForItems: $final));
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => 'sales builder: ' . $e->getMessage()];
    }

    return $issue(['doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderId, 'id_series' => $salesSeries, 'buyer_name' => 'Shipping Tax ' . $tag, 'lines' => $lines]);
};

/** A credit note of an amount of the invoice's shipping, as the order screen's credit posts it (a decimal comma). */
$credit = static function (int $orderId, int $invoiceId, int $parcelId, string $amount) use ($issue, $creditSeries): array {
    try {
        $picks = OrderChargeLines::manualCreditPicks(correctsId: $invoiceId, posted: ['shipping' => [(string) $parcelId], 'fees' => [], 'amounts' => ['shipping' => [$parcelId => $amount]]]);
        $lines = OrderChargeLines::buildLines(orderId: $orderId, docType: DocumentHelper::TYPE_CREDIT_INVOICE, itemLines: [], picks: $picks, finalForItems: false, correctsId: $invoiceId);
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => 'credit builder: ' . $e->getMessage()];
    }

    return $issue(['doc_type' => DocumentHelper::TYPE_CREDIT_INVOICE, 'id_order' => $orderId, 'id_series' => $creditSeries, 'id_corrects' => $invoiceId, 'lines' => $lines]
        + DocumentIssuer::frozenBuyer(DocumentHelper::getById($invoiceId)));
};

/** A document's lines of one kind: [rate, net, tax, gross, source, tax name], amounts in minor units. */
$linesOf = static fn (int $documentId, string $type) => array_map(
    static fn (object $row) => [number_format((float) $row->tax_rate, 3, '.', ''), (int) round((float) $row->total_tax_excl * 100), (int) round((float) $row->tax_amount * 100), (int) round((float) $row->total_tax_incl * 100), $row->id_source === null ? null : (int) $row->id_source, (string) $row->tax_name],
    $oracle->setQuery("SELECT tax_rate, total_tax_excl, tax_amount, total_tax_incl, id_source, tax_name FROM `{$op}alfa_document_items` WHERE id_document = {$documentId} AND line_type = " . $oracle->quote($type) . ' ORDER BY id')->loadObjectList() ?: [],
);
/** A document's VAT summary: rate => [base, tax] in minor units. */
$summaryOf = static function (int $documentId) use ($oracle, $op): array {
    $out = [];

    foreach ($oracle->setQuery("SELECT tax_rate, base_tax_excl, tax_amount FROM `{$op}alfa_document_taxes` WHERE id_document = {$documentId} ORDER BY tax_rate")->loadObjectList() ?: [] as $row) {
        $out[number_format((float) $row->tax_rate, 3, '.', '')] = [(int) round((float) $row->base_tax_excl * 100), (int) round((float) $row->tax_amount * 100)];
    }

    return $out;
};
$totalOf = static fn (int $documentId): int => (int) round((float) $oracle->setQuery("SELECT total_tax_incl FROM `{$op}alfa_documents` WHERE id = {$documentId}")->loadResult() * 100);

$mixed = [['6', 1000, 6000], ['24', 5000, 24000]];
$mixedParts = $splitNet(500, $mixed);
$proportional = static fn (int $orderId, string $net): ShippingCharge => ShippingTaxSplit::charge(entered: $m($net), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: $goodsOf($orderId));

// [D1] the full invoice of a mixed order
std_section('[D1] a mixed order\'s invoice');

$orderM = $makeOrder('M', [$bookLine, $lampLine]);
$parcelM = $parcel($orderM, $proportional($orderM, '5.00'), 'Courier ' . $tag);
$invM = $invoice($orderM, $orderItemLines($orderM), true);
$shippingM = $invM['doc'] > 0 ? $linesOf($invM['doc'], DocumentHelper::LINE_SHIPPING) : [];

std_check('[D1a] the invoice is issued', $invM['error'], '');
std_check('[D1b] its shipping is two lines of the one parcel: 0.83 + 0.05 at 6% and 4.17 + 1.00 at 24%, each naming the rule the items at its rate carry',
    $shippingM,
    [
        ['6.000', $mixedParts[0][2], $mixedParts[0][3], $mixedParts[0][2] + $mixedParts[0][3], $parcelM, $names[0]],
        ['24.000', $mixedParts[1][2], $mixedParts[1][3], $mixedParts[1][2] + $mixedParts[1][3], $parcelM, $names[1]],
    ]);
std_check('[D1c] each rate\'s VAT summary carries its part: 6% on 10.83 is 0.65, 24% on 54.17 is 13.00; the invoice totals 78.65',
    [$invM['doc'] > 0 ? $summaryOf($invM['doc']) : [], $invM['doc'] > 0 ? $totalOf($invM['doc']) : 0],
    [['6.000' => [1000 + $mixedParts[0][2], 60 + $mixedParts[0][3]], '24.000' => [5000 + $mixedParts[1][2], 1200 + $mixedParts[1][3]]], 7260 + 605]);

// [D2] a partial invoice
std_section('[D2] partial invoices');

$orderP = $makeOrder('P', [$bookLine, $lampLine]);
$parcelP = $parcel($orderP, $proportional($orderP, '5.00'), 'Courier ' . $tag);
[$bookId, $lampId] = $lineIds($orderP);
$invP1 = $invoice($orderP, $orderItemLines($orderP, [$bookId]), false);
$leftP = OrderChargeLines::remaining(orderId: $orderP)->shipping[0] ?? null;
$invP2 = $invoice($orderP, $orderItemLines($orderP, [$lampId]), true);

std_check('[D2a] the first partial (the book) carries the whole shipping, a line per rate, and the parcel has nothing left at either rate',
    [
        $invP1['error'],
        $invP1['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[3]], $linesOf($invP1['doc'], DocumentHelper::LINE_SHIPPING)) : [],
        $leftP === null ? null : [ExactAmount::of((string) $leftP->remaining_incl)->text(), array_map(static fn (object $part): string => ExactAmount::of((string) $part->remaining_incl)->text(), $leftP->parts)],
    ],
    ['', [['6.000', 88], ['24.000', 517]], ['0', ['0', '0']]]);
std_check('[D2b] the second partial (the lamp) claims no shipping again; its summary is the lamp\'s alone',
    [$invP2['error'], $invP2['doc'] > 0 ? $linesOf($invP2['doc'], DocumentHelper::LINE_SHIPPING) : null, $invP2['doc'] > 0 ? $summaryOf($invP2['doc']) : null],
    ['', [], ['24.000' => [5000, 1200]]]);

// [D3] the refund: credit notes of the invoiced shipping
std_section('[D3] the refund of the shipping');

$credit1 = $invM['doc'] > 0 ? $credit($orderM, $invM['doc'], $parcelM, '3,00') : ['doc' => 0, 'error' => 'no invoice'];
// 3.00 over what each rate has left (0.88 and 5.17), cumulatively; each part's net by its own net over its gross.
$share = $cumulative(300, [88, 517]);
$net1 = [$half(83 * $share[0], 88), $half(417 * $share[1], 517)];
std_check('[D3a] a credit of 3.00 of the shipping gives it back rate by rate: 0.44 at 6% and 2.56 at 24%, each net at its own line\'s ratio',
    [$credit1['error'], $credit1['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[2], $l[3], $l[4]], $linesOf($credit1['doc'], DocumentHelper::LINE_SHIPPING)) : []],
    ['', [['6.000', $net1[0], $share[0] - $net1[0], $share[0], $parcelM], ['24.000', $net1[1], $share[1] - $net1[1], $share[1], $parcelM]]]);

$credit2 = $invM['doc'] > 0 ? $credit($orderM, $invM['doc'], $parcelM, '3,05') : ['doc' => 0, 'error' => 'no invoice'];
std_check('[D3b] the credit of the rest takes each rate\'s exact remainder, so the two notes give back the invoice\'s shipping whole, net and tax',
    [$credit2['error'], $credit2['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[3]], $linesOf($credit2['doc'], DocumentHelper::LINE_SHIPPING)) : []],
    ['', [['6.000', 83 - $net1[0], 88 - $share[0]], ['24.000', 417 - $net1[1], 517 - $share[1]]]]);
std_check('[D3c] and nothing of it is left to credit',
    $invM['doc'] > 0 ? ExactAmount::of((string) (OrderChargeLines::correctedCharges(correctsId: $invM['doc'])->shipping[0]->remaining_incl ?? '-1'))->text() : null,
    '0');

// [D4] free shipping on a mixed order
std_section('[D4] free shipping');

$orderF = $makeOrder('F', [$bookLine, $lampLine]);
$parcelF = $parcel($orderF, $proportional($orderF, '5.00'), 'Courier ' . $tag);
$freeRow = (object) [
    'id_order' => $orderF, 'id_cart_rule' => 0, 'name' => 'Free shipping ' . $tag, 'code' => 'STDF' . strtoupper($run),
    'value_tax_excl' => '5.00', 'value_tax' => '1.05', 'value_tax_incl' => '6.05', 'discount_class' => 'shipping', 'free_shipping' => 1, 'deleted' => 0,
];
$db->insertObject('#__alfa_order_cart_rule', $freeRow, 'id_order_cart_rule');
$invF = $invoice($orderF, $orderItemLines($orderF), true);

std_check('[D4a] the free shipping discount follows the shipping\'s two rates and cancels each part, net and tax',
    [$invF['error'], $invF['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[3]], $linesOf($invF['doc'], DocumentHelper::LINE_ADJUSTMENT)) : []],
    ['', [['6.000', -83, -88], ['24.000', -417, -517]]]);
std_check('[D4b] so the VAT summary is the goods\' alone and the invoice totals the goods',
    [$invF['doc'] > 0 ? $summaryOf($invF['doc']) : [], $invF['doc'] > 0 ? $totalOf($invF['doc']) : 0],
    [['6.000' => [1000, 60], '24.000' => [5000, 1200]], 7260]);

// [D5] one rate: Highest, Fixed, Proportional over one rate
std_section('[D5] a charge at one rate');

$orderH = $makeOrder('H', [$bookLine, $lampLine]);
$parcelH = $parcel($orderH, ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Highest, chain: [], goods: $goodsOf($orderH)), 'Courier ' . $tag);
$invH = $invoice($orderH, $orderItemLines($orderH), true);
$orderX = $makeOrder('X', [$bookLine, $lampLine]);
$methodVat = new AppliedTax(id: 0, name: 'Method VAT ' . $tag, rate: 24.0, jurisdiction: 'national');
$parcelX = $parcel($orderX, ShippingTaxSplit::charge(entered: $m('10.00'), entry: ShippingPriceEntryMode::TaxIncluded, mode: ShippingTaxMode::Fixed, chain: [$methodVat], goods: []), 'Courier ' . $tag);
$invX = $invoice($orderX, $orderItemLines($orderX), true);
$orderS = $makeOrder('S', [$lampLine]);
$parcelS = $parcel($orderS, $proportional($orderS, '5.00'), 'Courier ' . $tag);
$invS = $invoice($orderS, $orderItemLines($orderS), true);

std_check('[D5a] Highest: one line at 24% naming the lamp\'s rule; Fixed: one line at the method\'s rule, 8.06 + 1.94; Proportional over the lamp alone: one line at 24%',
    [
        [$invH['error'], $invH['doc'] > 0 ? $linesOf($invH['doc'], DocumentHelper::LINE_SHIPPING) : []],
        [$invX['error'], $invX['doc'] > 0 ? $linesOf($invX['doc'], DocumentHelper::LINE_SHIPPING) : []],
        [$invS['error'], $invS['doc'] > 0 ? $linesOf($invS['doc'], DocumentHelper::LINE_SHIPPING) : []],
    ],
    [
        ['', [['24.000', 500, 120, 620, $parcelH, $names[1]]]],
        ['', [['24.000', 806, 194, 1000, $parcelX, 'Method VAT ' . $tag]]],
        ['', [['24.000', 500, 120, 620, $parcelS, $names[1]]]],
    ]);

// [D6] a 0% item
std_section('[D6] a 0% item');

$orderZ = $makeOrder('Z', [$line($exemptItem, '20.00', '20.00', 0.0, ''), $line($lampItem, '40.00', '49.60', 24.0, $names[1])]);
$parcelZ = $parcel($orderZ, $proportional($orderZ, '6.00'), 'Courier ' . $tag);
$invZ = $invoice($orderZ, $orderItemLines($orderZ), true);
$zeroParts = $splitNet(600, [['0', 2000, 0], ['24', 4000, 24000]]);

std_check('[D6a] the 0% item\'s part is an untaxed line at 0%, and the 0% summary carries it untaxed',
    [
        $invZ['error'],
        $invZ['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[2]], $linesOf($invZ['doc'], DocumentHelper::LINE_SHIPPING)) : [],
        $invZ['doc'] > 0 ? $summaryOf($invZ['doc']) : [],
    ],
    [
        '',
        [['0.000', $zeroParts[0][2], 0], ['24.000', $zeroParts[1][2], $zeroParts[1][3]]],
        ['0.000' => [2000 + $zeroParts[0][2], 0], '24.000' => [4000 + $zeroParts[1][2], 960 + $zeroParts[1][3]]],
    ]);

// [D7] a discounted item
std_section('[D7] a discounted item');

$orderD = $makeOrder('D', [$bookLine, $line($lampItem, '40.00', '49.60', 24.0, $names[1], '10.00', '12.40')]);
$parcelD = $parcel($orderD, $proportional($orderD, '5.00'), 'Courier ' . $tag);
$invD = $invoice($orderD, $orderItemLines($orderD), true);
$discountParts = $splitNet(500, [['6', 1000, 6000], ['24', 4000, 24000]]);

std_check('[D7a] the lamp sold at 40.00 after its discount weighs 40.00: 1.00 + 0.06 at 6% and 4.00 + 0.96 at 24%',
    [$invD['error'], $invD['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[2]], $linesOf($invD['doc'], DocumentHelper::LINE_SHIPPING)) : []],
    ['', [['6.000', $discountParts[0][2], $discountParts[0][3]], ['24.000', $discountParts[1][2], $discountParts[1][3]]]]);

// [D8] the order reconciliation
std_section('[D8] the order reconciliation');

$mismatches = array_values(array_filter(
    (array) (ReconciliationFacts::forOrder(orderId: $orderM)->mismatches ?? []),
    static fn (object $mismatch): bool => (string) ($mismatch->line_type ?? '') === DocumentHelper::LINE_SHIPPING,
));
std_check('[D8a] a split parcel\'s lines at their parts\' rates are consistent: no shipping tax rate mismatch', $mismatches, []);

// [D9] the customer's order view and the order e-mail
std_section('[D9] the order view and the e-mail');

$parcelRows = static fn (int $orderId): array => $oracle->setQuery(
    "SELECT shipping_cost_tax_incl, shipping_cost_tax_excl, shipping_tax_rate, shipping_tax_parts FROM `{$op}alfa_order_shipments` WHERE id_order = {$orderId}",
)->loadObjectList() ?: [];
$byRate = static fn (array $rows): array => array_map(static fn (array $row): array => [$row['rate'], $row['net']->getMinorUnits(), $row['tax']->getMinorUnits()], $rows);

std_check('[D9a] the shipping per rate the order charges: the parts as frozen; free shipping charges none',
    [$byRate(ShippingTaxBreakdown::charged(parcels: $parcelRows($orderM), charged: $m('6.05'))), $byRate(ShippingTaxBreakdown::charged(parcels: $parcelRows($orderF), charged: $m('0')))],
    [[['6', $mixedParts[0][2], $mixedParts[0][3]], ['24', $mixedParts[1][2], $mixedParts[1][3]]], []]);

$emailRows = (new \ReflectionMethod(EmailService::class, 'shippingTaxParts'))->invoke(null, $orderM, $m('6.05'));
std_check('[D9b] the order e-mail prints one row a rate under the shipping, naming the rate, its amount the tax',
    array_map(static fn (object $row): array => [str_contains((string) $row->label, '%'), $row->amount->getMinorUnits()], $emailRows),
    [[true, $mixedParts[0][3]], [true, $mixedParts[1][3]]]);

try {
    $confirmation = OrderConfirmation::read(orderId: $orderM);
    $summaryRows = $confirmation === null ? null : array_values(array_map(
        static fn (SummaryRow $row): int => $row->amount->getMinorUnits(),
        array_filter($confirmation->summary, static fn (SummaryRow $row): bool => $row->type === SummaryRow::SHIPPING_TAX),
    ));
} catch (\Throwable $e) {
    $summaryRows = 'refused: ' . $e->getMessage();
}

std_check('[D9c] the customer\'s order view shows the shipping\'s tax at each rate under the shipping row', $summaryRows, [$mixedParts[0][3], $mixedParts[1][3]]);

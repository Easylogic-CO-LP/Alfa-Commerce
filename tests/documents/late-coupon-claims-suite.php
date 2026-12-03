<?php

/**
 * A COUPON ADDED TO AN ORDER AFTER A PARTIAL INVOICE: WHAT THE INVOICES STILL CLAIM OF IT, AND WHAT NONE CAN.
 *
 * A coupon added to a placed order (OrderCoupons::add()) is frozen as its shares of the order lines, a line already
 * invoiced included. A sales document claims such a rule by its lines' shares for the quantities it invoices
 * (OrderChargeLines::shareClaims()), so the share of what was invoiced before the coupon is claimed by no sales
 * document: the correction flow gives it back with a credit note. The document screen names it from the moment the
 * coupon is added (OrderChargeLines::unclaimableDiscounts(), read by the document charges field and by the automatic
 * issue's notice), never only once the last invoice is out, and an invoice never claims it.
 *
 *   [LC1] the partial invoice of the book is issued and states no discount (no coupon yet).
 *   [LC2] the coupon is added after it: applied, frozen as two shares (the book's and the lamp's) that add up to the
 *         rule, held as shares.
 *   [LC3] ★ the book's share is named unclaimable at once, and nothing else of the rule.
 *   [LC4] ★ the lamp's invoice (the last goods) claims the lamp's share alone, at the lamp's rate.
 *   [LC5] ★ after it the book's share is still named, and it is all the rule has left.
 *   [LC6] ★ a coupon on the order before any invoice: nothing unclaimable at any point; the two invoices claim the two
 *         shares and the rule is claimed whole.
 *   [LC7] ★ a line invoiced in part before the coupon: the share of the quantity invoiced (the share times the
 *         quantity over the line's, rounded once) is named; the next invoice claims the rest of the line's share and the
 *         other line's share, and the part named stays named.
 *   [T1]-[T3] every row the run wrote is gone and every table it can reach holds the rows it held; of the task queue
 *        and the bells, which the shop writes meanwhile (harness BackgroundTables), none of the run's own rows is left,
 *        nor a delayed run of the shop's checks that its writes owed (DelayedRuns), which the teardown withdraws.
 *
 * SEEDED, and why. Two products of the run's own (unpublished, no stock), orders placed by OrderCreator with their
 * prices given (a book 10.00 at 6%, a lamp 50.00 at 24%), invoice series of the run's own, and a coupon of the run's
 * own: 10% off the order, no conditions, open to everyone, taking lines whose price was given by hand. The coupon is
 * added through OrderCoupons::add(), as the order screen adds it; the expected figures are the frozen shares as read
 * from the order, and the suite's own arithmetic in minor units on them, never a figure the code under test hands
 * back. Everything is removed by id on every exit path.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/documents/late-coupon-claims-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or define('_JEXEC', 1);
\defined('JPATH_BASE') or define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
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
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCoupons;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Site\Service\CartRules\CouponOutcome;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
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
function lcc_check(string $label, $got, $want): bool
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
function lcc_section(string $title): void
{
    echo "\n{$title}\n";
}

echo "A coupon added after a partial invoice: what the invoices still claim of it, and what none can\n", str_repeat('=', 78), "\n";

$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);
$op = $oracle->getPrefix();
$run = bin2hex(random_bytes(4));
$tag = 'LCC' . strtoupper($run);

$existing = array_map('strval', $oracle->setQuery('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->loadColumn() ?: []);

/** The language tables of a base table that hold its name, by the key column they name the record with. */
$nameTables = static function (string $base, string $key) use ($existing, $oracle, $op): array {
    return array_values(array_filter($existing, static function (string $table) use ($oracle, $op, $base, $key): bool {
        if (!preg_match('/^' . preg_quote($op . $base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            return false;
        }

        $columns = $oracle->setQuery('SHOW COLUMNS FROM `' . $table . '`')->loadColumn() ?: [];

        return \in_array($key, $columns, true) && \in_array('name', $columns, true);
    }));
};
$itemNameTables = $nameTables('alfa_items', 'id_item');
$ruleNameTables = $nameTables('alfa_cart_rules', 'id_cart_rule');

$censusTables = array_values(array_filter(array_merge(array_map(static fn (string $t): string => $op . $t, [
    'alfa_documents', 'alfa_document_items', 'alfa_document_taxes', 'alfa_document_series',
    'alfa_orders', 'alfa_order_items', 'alfa_order_shipments', 'alfa_order_shipment_items', 'alfa_order_activity_log',
    'alfa_order_cart_rule', 'alfa_order_item_cart_rule', 'alfa_order_item_fields', 'alfa_order_contributions', 'alfa_order_payments',
    'alfa_user_info', 'alfa_items', 'alfa_items_categories', 'alfa_items_prices', 'alfa_items_price_index',
    'alfa_inventory_stock', 'alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_operations',
    'alfa_inventory_effect_outbox', 'alfa_inventory_line_provenance', 'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions',
    'alfa_cart_rules', 'alfa_cart_rules_users', 'alfa_cart_rules_usergroups',
    'alfa_outbound_deliveries', 'alfa_notifications', 'alfa_tasks',
]), $itemNameTables, $ruleNameTables), static fn (string $t): bool => \in_array($t, $existing, true)));

$census = static function () use ($oracle, $censusTables): array {
    $counts = [];

    foreach ($censusTables as $table) {
        $counts[$table] = (int) $oracle->setQuery('SELECT COUNT(*) FROM `' . $table . '`')->loadResult();
    }

    return $counts;
};
$openingCensus = $census();
// When the run began: the delayed runs of the shop's checks its writes owe (a document issued, a coupon added) are
// withdrawn from then (DelayedRuns).
$since = DelayedRuns::since(db: $db);
$userInfoMark = (int) $oracle->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$op}alfa_user_info`")->loadResult();
$seriesCode = 'LCCI' . strtoupper($run);
$code = 'LATE' . strtoupper($run);

// Teardown, registered before the first fixture.
$state = ['torn' => false, 'orders' => [], 'items' => [], 'userinfo' => [], 'series' => [], 'documents' => [], 'rules' => []];

$sweep = static function () use (&$state, $db, $p, $itemNameTables, $ruleNameTables, $userInfoMark, $seriesCode, $code, $since): void {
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

    $group(static function () use ($db, $p, $ids, $ruleNameTables, $code): void {
        // The coupon carries this run's random code, so it names no rule of the shop's.
        $rules = array_values(array_unique(array_merge($ids('rules'), array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_cart_rules` WHERE code = " . $db->quote($code),
        )->loadColumn() ?: []))));

        if ($rules !== []) {
            $list = implode(',', $rules);

            foreach ($ruleNameTables as $table) {
                $db->setQuery('DELETE FROM `' . $table . '` WHERE id_cart_rule IN (' . $list . ')')->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_cart_rules_users` WHERE id_cart_rule IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_cart_rules_usergroups` WHERE id_cart_rule IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_cart_rules` WHERE id IN ({$list})")->execute();
        }
    });

    $group(static function () use ($db, $p, $ids, $seriesCode): void {
        $series = $ids('series');

        if ($series !== []) {
            $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id IN (" . implode(',', $series) . ')')->execute();
        }

        // The code carries this run's random suffix, so it names no series of the shop's.
        $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE code = " . $db->quote($seriesCode))->execute();
    });

    // Last, after every write above: the delayed runs of the shop's checks the run's writes owed and that have not
    // started.
    DelayedRuns::withdraw(db: $db, since: $since);

    $state['torn'] = !$failed;
};

$verified = false;

$verify = static function () use (&$state, &$verified, $oracle, $op, $census, $openingCensus, $db, $since): void {
    if ($verified) {
        return;
    }

    $verified = true;
    $ids = static fn (string $key): array => array_values(array_filter(array_unique(array_map('intval', $state[$key])), static fn (int $id): bool => $id > 0));
    $countIn = static fn (string $table, string $column, array $rows): int => $rows === [] ? 0
        : (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$op}{$table}` WHERE `{$column}` IN (" . implode(',', $rows) . ')')->loadResult();

    lcc_section('[T] teardown');
    lcc_check('[T1] no document, document line or VAT summary row of the run is left, nor a series of its own',
        $countIn('alfa_documents', 'id', $ids('documents')) + $countIn('alfa_documents', 'id_order', $ids('orders'))
        + $countIn('alfa_document_items', 'id_document', $ids('documents')) + $countIn('alfa_document_taxes', 'id_document', $ids('documents'))
        + $countIn('alfa_document_series', 'id', $ids('series')), 0);
    lcc_check('[T2] no order, line, rule, share, history row, address, coupon or product of the run is left',
        $countIn('alfa_orders', 'id', $ids('orders')) + $countIn('alfa_order_items', 'id_order', $ids('orders'))
        + $countIn('alfa_order_cart_rule', 'id_order', $ids('orders')) + $countIn('alfa_order_item_cart_rule', 'id_order', $ids('orders'))
        + $countIn('alfa_order_activity_log', 'id_order', $ids('orders')) + $countIn('alfa_user_info', 'id', $ids('userinfo'))
        + $countIn('alfa_cart_rules', 'id', $ids('rules')) + $countIn('alfa_items', 'id', $ids('items')), 0);

    $closing = $census();
    $moved = [];

    foreach ($openingCensus as $table => $before) {
        if (($closing[$table] ?? -1) !== $before && !BackgroundTables::owns(table: $table, prefix: $op)) {
            $moved[$table] = ['before' => $before, 'after' => $closing[$table] ?? -1];
        }
    }

    // The task queue and the bells are written by the shop meanwhile: the run's own rows in them are counted instead.
    $orders = $ids('orders');
    $orderList = implode(',', $orders ?: [0]);
    $notices = array_merge(
        array_map(static fn (int $id): string => $oracle->quote('order:' . $id), $orders),
        array_map(static fn (int $id): string => $oracle->quote('orders.activitylog.' . $id), $orders),
    );
    $links = array_map(static fn (int $id): string => $oracle->quote('index.php?option=com_alfa&task=order.edit&id=' . $id), $orders);
    $ownRows = [
        'alfa_tasks' => $orders === [] ? 0 : (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$op}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$orderList})")->loadResult(),
        'alfa_notifications' => $orders === [] ? 0 : (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$op}alfa_notifications` WHERE dedup_key IN (" . implode(',', $notices) . ') OR url IN (' . implode(',', $links) . ')',
        )->loadResult(),
    ];

    foreach (array_filter($ownRows) as $table => $rows) {
        $moved[$op . $table] = ['rows of the run' => $rows];
    }

    $busy = BackgroundTables::movedLine(before: $openingCensus, after: $closing, prefix: $op);

    if ($busy !== '') {
        echo "  note [T3] {$busy}\n";
    }

    lcc_check('[T3] every table the run can reach holds exactly the rows it held (' . \count($openingCensus) . ' tables)', $moved, []);
    lcc_check('[T3] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
    echo "\nlate coupon claims: {$GLOBALS['pass']} passed, {$GLOBALS['fail']} failed\n";
};

register_shutdown_function(static function () use ($sweep, $verify): void {
    $sweep();
    $verify();

    if ($GLOBALS['fail'] > 0) {
        exit(1);
    }
});

// The oracle's arithmetic: whole minor units, rounded half away from zero.
$half = static fn (int $numerator, int $denominator): int => intdiv(2 * $numerator + $denominator, 2 * $denominator);

// [0] preconditions
lcc_section('[0] preconditions');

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

$ready = lcc_check('[0a] the run can judge: com_alfa issues, a Super User, a quiet status, a two-place currency, the rule shares table',
    [
        DocumentHelper::isIssuerEnabled(),
        $superUserId > 0,
        $quietStatus > 0,
        $currency->getDecimalPlaces(),
        \in_array($op . 'alfa_order_item_cart_rule', $existing, true),
    ],
    [true, true, true, 2, true]);

if (!$ready) {
    exit(1);
}

$app->loadIdentity(new User($superUserId));
$minor = static fn (mixed $amount): int => Money::of((string) $amount, $currency)->getMinorUnits();

$makeItem = static function (string $sku) use ($db, $itemNameTables, &$state): int {
    $item = (object) [
        'id_category_default' => 0, 'sku' => $sku, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0.5, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $state['items'][] = FixtureIds::id('alfa_items', (int) $item->id);

    foreach ($itemNameTables as $table) {
        $row = (object) ['id_item' => (int) $item->id, 'name' => 'Late coupon claims ' . $sku, 'alias' => 'late-coupon-claims-' . (int) $item->id];
        $db->insertObject($table, $row);
    }

    return (int) $item->id;
};

$bookItem = $makeItem($tag . '-BOOK');
$lampItem = $makeItem($tag . '-LAMP');

$series = (object) [
    'doc_type' => DocumentHelper::TYPE_INVOICE, 'code' => $seriesCode, 'title' => 'late coupon claims fixture ' . $run, 'prefix' => $seriesCode . '-',
    'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'current_year' => null, 'is_default' => 0, 'state' => 1,
    'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
];
$db->insertObject('#__alfa_document_series', $series, 'id');
$state['series'][] = FixtureIds::id('alfa_document_series', (int) $series->id);
$salesSeries = (int) $series->id;

// The run's coupon: 10% off the order, open to everyone, combining with every class, taking lines whose price was given.
$now = gmdate('Y-m-d H:i:s');
$rule = (object) [
    'code' => $code, 'discount_class' => 'order', 'action' => 'percent', 'action_value' => '10.00000000', 'overridden_lines' => 'allow',
    'combines_product' => 1, 'combines_order' => 1, 'combines_shipping' => 1, 'state' => 1, 'created' => $now, 'modified' => $now,
];
$db->insertObject('#__alfa_cart_rules', $rule, 'id');
$state['rules'][] = FixtureIds::id('alfa_cart_rules', (int) $rule->id);

foreach ($ruleNameTables as $table) {
    $named = (object) ['id_cart_rule' => (int) $rule->id, 'name' => 'Late coupon claims ' . $tag];
    $db->insertObject($table, $named);
}

$line = static fn (int $itemId, int $quantity, string $totalExcl, string $totalIncl, float $rate): array => [
    'id_item' => $itemId, 'quantity' => $quantity, 'name' => json_encode(['en_gb' => 'Late coupon claims line'], JSON_UNESCAPED_UNICODE),
    'sku' => 'LCC-' . $itemId,
    'total_price_tax_excl' => $totalExcl, 'total_price_tax_incl' => $totalIncl, 'tax_rate' => $rate, 'tax_name' => 'VAT ' . $rate . '% ' . 'LCC',
    'discount_amount_tax_excl' => '0', 'discount_amount_tax_incl' => '0',
];
$bookLine = $line($bookItem, 1, '10.00', '10.60', 6.0);
$lampLine = $line($lampItem, 1, '50.00', '62.00', 24.0);
$twoBooks = $line($bookItem, 2, '20.00', '21.20', 6.0);

$makeOrder = static function (string $who, array $lines) use ($db, $quietStatus, $tag, &$state): int {
    $address = (object) ['id_user' => 0, 'name' => 'Late Coupon Claims ' . $who . ' ' . $tag, 'email' => 'late.coupon.claims.' . strtolower($who) . '@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);

    $created = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => (string) $address->name, 'customer_email' => (string) $address->email, 'customer_is_guest' => 1,
        'id_order_status' => $quietStatus, 'id_address_delivery' => (int) $address->id, 'id_address_invoice' => (int) $address->id,
        'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Late coupon claims suite', 'id_currency' => 0, 'lines' => $lines,
    ]);
    $state['orders'][] = FixtureIds::id('alfa_orders', (int) $created->orderId);

    return (int) $created->orderId;
};

/** The order's lines in their order: [book line id, lamp line id]. */
$lineIds = static fn (int $orderId): array => array_map('intval', $oracle->setQuery("SELECT id FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadColumn() ?: []);

/** The order screen's draft item lines (OrderItemLines::buildSalesLines()) of the order's lines, each for the quantity given. */
$itemLinesOf = static fn (int $orderId, array $quantities): array => OrderItemLines::buildSalesLines(
    orderId: $orderId,
    docType: DocumentHelper::TYPE_INVOICE,
    picks: array_map(static fn (int $quantity): array => ['selected' => 1, 'quantity' => $quantity], $quantities),
    language: DocumentHelper::defaultLanguageTag(),
);

/** A sales invoice of the given item lines with the charges the sales builder adds; its id, or why it was refused. */
$invoice = static function (int $orderId, array $items, bool $final) use (&$state, $salesSeries, $tag): array {
    try {
        $lines = array_merge($items, OrderChargeLines::buildLines(orderId: $orderId, docType: DocumentHelper::TYPE_INVOICE, itemLines: $items, picks: null, finalForItems: $final));
        $document = DocumentIssuer::issue(['doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderId, 'id_series' => $salesSeries, 'buyer_name' => 'Late Coupon ' . $tag, 'lines' => $lines]);
        $id = (int) ($document->id ?? 0);

        if ($id > 0) {
            $state['documents'][] = FixtureIds::id('alfa_documents', $id);
        }

        return ['doc' => $id, 'error' => ''];
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => $e->getMessage()];
    }
};

/** A document's discount lines of a rule: [rate, gross] in minor units, gross negative. */
$discountLinesOf = static fn (int $documentId, int $ruleId): array => array_map(
    static fn (object $row): array => [number_format((float) $row->tax_rate, 3, '.', ''), (int) round((float) $row->total_tax_incl * 100)],
    $oracle->setQuery(
        "SELECT tax_rate, total_tax_incl FROM `{$op}alfa_document_items` WHERE id_document = {$documentId} AND line_type = "
        . $oracle->quote(DocumentHelper::LINE_ADJUSTMENT) . " AND id_source = {$ruleId} ORDER BY id",
    )->loadObjectList() ?: [],
);

/** The order's coupon as it was frozen: its row and its shares by order line, in minor units. */
$frozen = static function (int $orderId) use ($oracle, $op, $minor): array {
    $row = $oracle->setQuery("SELECT id_order_cart_rule, line_shares, value_tax_incl FROM `{$op}alfa_order_cart_rule` WHERE id_order = {$orderId} AND deleted = 0 ORDER BY id_order_cart_rule DESC", 0, 1)->loadObject();
    $shares = [];

    if ($row !== null) {
        foreach ($oracle->setQuery("SELECT id_order_item, value_tax_incl FROM `{$op}alfa_order_item_cart_rule` WHERE id_order_cart_rule = " . (int) $row->id_order_cart_rule . ' ORDER BY id_order_item')->loadObjectList() ?: [] as $share) {
            $shares[(int) $share->id_order_item] = $minor($share->value_tax_incl);
        }
    }

    return ['id' => (int) ($row->id_order_cart_rule ?? 0), 'held' => (int) ($row->line_shares ?? 0), 'total' => $row === null ? 0 : $minor($row->value_tax_incl), 'shares' => $shares];
};

/** What the document screen names as unclaimable, in minor units by the order's rule. */
$unclaimable = static fn (int $orderId): array => array_map(static fn (Money $amount): int => $amount->getMinorUnits(), OrderChargeLines::unclaimableDiscounts(orderId: $orderId));

/** What the rule has left to claim, in minor units. */
$leftOf = static function (int $orderId, int $ruleId) use ($minor): ?int {
    foreach (OrderChargeLines::remaining(orderId: $orderId)->rules as $entry) {
        if ((int) $entry->id === $ruleId) {
            return $minor($entry->remaining_incl);
        }
    }

    return null;
};

// [LC1] to [LC5]: the coupon added after the book's invoice
lcc_section('[LC1] to [LC5] a coupon added after the book was invoiced');

$orderL = $makeOrder('L', [$bookLine, $lampLine]);
[$bookL, $lampL] = $lineIds($orderL);
$invL1 = $invoice($orderL, $itemLinesOf($orderL, [$bookL => 1]), false);

lcc_check('[LC1] the partial invoice of the book is issued and states no discount', [$invL1['error'], $invL1['doc'] > 0 ? (int) $oracle->setQuery(
    "SELECT COUNT(*) FROM `{$op}alfa_document_items` WHERE id_document = " . (int) $invL1['doc'] . ' AND line_type = ' . $oracle->quote(DocumentHelper::LINE_ADJUSTMENT),
)->loadResult() : null], ['', 0]);

$addedL = OrderCoupons::add(orderId: $orderL, code: $code);
$couponL = $frozen($orderL);
$bookShare = $couponL['shares'][$bookL] ?? 0;
$lampShare = $couponL['shares'][$lampL] ?? 0;

lcc_check('[LC2] the coupon is added after it: applied, held as its two shares of the lines, which add up to the rule', [
    $addedL->outcome, $couponL['held'], array_keys($couponL['shares']), $bookShare > 0 && $lampShare > 0, $bookShare + $lampShare === $couponL['total'],
], [CouponOutcome::APPLIED, 1, [$bookL, $lampL], true, true]);

lcc_check('[LC3] ★ the book\'s share (invoiced before the coupon) is named unclaimable at once, and nothing else of the rule',
    $unclaimable($orderL), [$couponL['id'] => $bookShare]);

$invL2 = $invoice($orderL, $itemLinesOf($orderL, [$lampL => 1]), true);

lcc_check('[LC4] ★ the lamp\'s invoice (the last goods) claims the lamp\'s share alone, at the lamp\'s rate', [
    $invL2['error'], $invL2['doc'] > 0 ? $discountLinesOf($invL2['doc'], $couponL['id']) : null,
], ['', [['24.000', -$lampShare]]]);

lcc_check('[LC5] ★ after it the book\'s share is still named, and it is all the rule has left', [
    $unclaimable($orderL), $leftOf($orderL, $couponL['id']),
], [[$couponL['id'] => $bookShare], $bookShare]);

// [LC6]: the coupon on the order before any invoice
lcc_section('[LC6] a coupon on the order before any invoice');

$orderC = $makeOrder('C', [$bookLine, $lampLine]);
[$bookC, $lampC] = $lineIds($orderC);
$addedC = OrderCoupons::add(orderId: $orderC, code: $code);
$couponC = $frozen($orderC);
$unclaimedAtFirst = $unclaimable($orderC);
$invC1 = $invoice($orderC, $itemLinesOf($orderC, [$bookC => 1]), false);
$unclaimedBetween = $unclaimable($orderC);
$invC2 = $invoice($orderC, $itemLinesOf($orderC, [$lampC => 1]), true);

lcc_check('[LC6] ★ nothing unclaimable at any point; the book\'s invoice claims the book\'s share, the lamp\'s the lamp\'s, and the rule is claimed whole', [
    $addedC->outcome, $unclaimedAtFirst, $invC1['error'], $unclaimedBetween, $invC2['error'],
    $invC1['doc'] > 0 ? $discountLinesOf($invC1['doc'], $couponC['id']) : null,
    $invC2['doc'] > 0 ? $discountLinesOf($invC2['doc'], $couponC['id']) : null,
    $unclaimable($orderC), $leftOf($orderC, $couponC['id']),
], [
    CouponOutcome::APPLIED, [], '', [], '',
    [['6.000', -($couponC['shares'][$bookC] ?? 0)]],
    [['24.000', -($couponC['shares'][$lampC] ?? 0)]],
    [], 0,
]);

// [LC7]: a line invoiced in part before the coupon
lcc_section('[LC7] a line invoiced in part before the coupon');

$orderQ = $makeOrder('Q', [$twoBooks, $lampLine]);
[$booksQ, $lampQ] = $lineIds($orderQ);
$invQ1 = $invoice($orderQ, $itemLinesOf($orderQ, [$booksQ => 1]), false);
$addedQ = OrderCoupons::add(orderId: $orderQ, code: $code);
$couponQ = $frozen($orderQ);
$booksShare = $couponQ['shares'][$booksQ] ?? 0;
// The share of the one book invoiced before the coupon: the share times 1 over 2, rounded once.
$invoicedPart = $half($booksShare * 1, 2);
$namedBefore = $unclaimable($orderQ);
$invQ2 = $invoice($orderQ, $itemLinesOf($orderQ, [$booksQ => 1, $lampQ => 1]), true);

lcc_check('[LC7] ★ the share of the book invoiced before is named; the next invoice claims the rest of the books\' share and the lamp\'s; the part named stays named', [
    $invQ1['error'], $addedQ->outcome, $namedBefore, $invQ2['error'],
    $invQ2['doc'] > 0 ? $discountLinesOf($invQ2['doc'], $couponQ['id']) : null,
    $unclaimable($orderQ),
], [
    '', CouponOutcome::APPLIED, [$couponQ['id'] => $invoicedPart], '',
    [['6.000', -($booksShare - $invoicedPart)], ['24.000', -($couponQ['shares'][$lampQ] ?? 0)]],
    [$couponQ['id'] => $invoicedPart],
]);

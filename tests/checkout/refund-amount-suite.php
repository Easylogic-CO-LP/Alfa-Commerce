<?php

/**
 * Only the ABSENCE of an amount means "refund everything remaining".
 *
 * THE DEFECT THIS PINS. PaymentLedger::refundPayment() selected the amount with
 * `($amount !== null && $amount->isPositive()) ? $amount : $remainder`, so a
 * monetary ZERO chose the whole remainder. The admin store-credit dialog built
 * that zero out of anything the operator typed — `(float) $input->getString(
 * 'amount', '0')` turns '', 'abc' and a missing parameter into 0.0 — and the
 * REST endpoint converted a posted 0 into "no amount" on purpose. A blank field
 * therefore returned the customer's entire remaining balance and fired the
 * order's refunded automation with it.
 *
 * THE RULE NOW, one contract for core, admin, REST and plugins:
 *   null / omitted → the full refundable remainder;
 *   a positive Money → that amount, then the normal refundable caps;
 *   zero → refused;   negative → refused.
 * A monetary zero never stands for "no amount was supplied", and every partial
 * boundary validates in order — present, a valid decimal, greater than zero,
 * expressible at the order's currency scale — BEFORE a Money exists.
 *
 * WHAT IT ASSERTS WITH. Never refundableRemainder(), which is the class under
 * test: the oracle is raw SQL over the rows the ledger wrote, the wallet the
 * customer got back, the order's status and its activity log, plus a second
 * database connection that proves the per-arm rollback really isolates.
 *
 * Every row it creates is removed on every exit path, and it censuses itself.
 *
 * Run against a real install, as the site user:
 *
 *   ssh … 'cd <docroot> && su -s /bin/bash <user> -c "<php> <this file>"'
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DebugMonitorOff.php';
\DebugMonitorOff::apply();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeWriter;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\ParameterType;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('plg_alfa-payments_standard', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

// A suite whose JPATH_COMPONENT is the SITE path cannot load the admin forms the
// order model asks for.
Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

$pass = 0;
$fail = 0;
$skip = 0;

/**
 * @param string $label What is being asserted.
 * @param mixed  $got   What happened.
 * @param mixed  $want  What had to happen.
 */
$check = static function (string $label, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n";
    echo '    got  ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    echo '    want ', json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

/** A precondition that is not there is a SKIP on the record, never a pass. */
$skipped = static function (string $label, string $why) use (&$skip): void {
    $skip++;
    echo "  SKIP {$label} — {$why}\n";
};

echo "Only absence means everything\n", str_repeat('=', 70), "\n\n";

// ── the oracle: rows, wallet, order — never refundableRemainder() ───────────
$eight = static fn ($value): string => number_format((float) $value, 8, '.', '');

$originalStatus = static fn (int $paymentId): string => (string) $db->setQuery(
    "SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = " . $paymentId,
)->loadResult();

$refundFacts = static function (int $paymentId) use ($db, $p, $eight): array {
    $row = $db->setQuery(
        "SELECT COUNT(*) AS c, COALESCE(SUM(ABS(amount)), 0) AS s,
                COALESCE(GROUP_CONCAT(refund_type ORDER BY id), '') AS t
           FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = " . $paymentId,
    )->loadAssoc() ?: [];

    return [
        'rows'  => (int) ($row['c'] ?? 0),
        'sum'   => $eight($row['s'] ?? 0),
        'types' => (string) ($row['t'] ?? ''),
    ];
};

$walletSum = static fn (int $userId): string => $eight($db->setQuery(
    "SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . $userId,
)->loadResult());

$orderStatus = static fn (int $orderId): int => (int) $db->setQuery(
    "SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = " . $orderId,
)->loadResult();

$activityCount = static fn (int $orderId): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $orderId,
)->loadResult();

// The shipped standard plugin keeps its own log table, which the gate's census
// does not count — so this suite counts it, because its partial-refund arm
// writes there.
$standardLogTable = (string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult();

// ── census over the tables run-gates.php counts, PLUS the ones it does not ──
$tables = [
    'alfa_cart', 'alfa_cart_items', 'alfa_cart_item_fields', 'alfa_cart_coupons',
    'alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments',
    'alfa_order_shipment_items', 'alfa_order_cart_rule', 'alfa_order_activity_log', 'alfa_user_info', 'alfa_inventory_operations',
    'alfa_notifications', 'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions',
    'alfa_items_prices', 'alfa_items_price_index',
    'alfa_cart_rules', 'alfa_cart_rules_usergroups',
    'alfa_shipments', 'alfa_shipment_usergroups', 'alfa_shipment_places',
    'alfa_shipment_categories', 'alfa_shipment_manufacturers', 'alfa_shipment_users',
    'users', 'user_usergroup_map', 'usergroups',
];

if ($standardLogTable !== '') {
    $tables[] = 'alfa_payments_standard_logs';
}

$census = static function () use ($db, $p, $tables): array {
    $counts = [];

    foreach ($tables as $table) {
        $counts[$table] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$table}`")->loadResult();
    }

    return $counts;
};

$before = $census();

// ── what the fixtures need ─────────────────────────────────────────────────
$shopCurrency = Currency::getDefault();
// 2026-10-09 (final gate, Lane DEMO; main's finding C): the wallet member was the site's first unblocked
// user, a real account (the owner's), and every run moved its credit account's modified time. It is now a
// disposable user of this run, made once the teardown is registered (below).
$memberId     = 0;
$memberMade   = 0;
// The orders' line is a product of the run's own (OwnProduct, made below once the teardown is registered): a copy of
// the catalogue presence of the shop's first published, priced product that tracks no stock. The shop's product is
// only read.
$shopItemId   = (int) $db->setQuery(
    "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1
       AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id) ORDER BY i.id",
)->loadResult();
$itemId       = 0;
$quietStatus  = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_orders_statuses`
      WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
        AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
        AND grants_downloads = 0 AND requires_paid = 0
      ORDER BY id ASC",
)->loadResult();

// A published 'standard' method whose params carry NO status_on_refunded: that
// absence is what makes "no order-wide automation fired" an observation rather
// than luck, and it is asserted, not assumed.
$methodId = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_payments`
      WHERE state = 1 AND type = 'standard'
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.status_on_refunded')), '') IN ('', '0', 'null')
      ORDER BY id ASC",
)->loadResult();

$otherCurrencyId = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_currencies` WHERE state = 1 AND id <> " . (int) $shopCurrency->getId()
    . ' AND code <> ' . $db->quote($shopCurrency->getCode()) . ' ORDER BY id ASC',
)->loadResult();
$threeDecimalId  = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_currencies` WHERE state = 1 AND decimal_place = 3 ORDER BY id ASC",
)->loadResult();

// The Super User the REST arms act as — the project grants component
// permissions to Super Users only, so the guard is real and the arms are not
// vacuous 403s.
$superId = 0;

foreach ($db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 ORDER BY id", 0, 50)->loadColumn() ?: [] as $candidate) {
    if (AlfaHelper::can(section: 'orders', action: 'edit', user: new User((int) $candidate))) {
        $superId = (int) $candidate;

        break;
    }
}

// ── teardown, registered before the first fixture row ───────────────────────
// PHP runs neither the rest of the script nor a `finally` on exit() or a fatal,
// and this suite places real orders and moves real wallet money — both COMMIT.
// Registered here, called explicitly at the normal end so the census still sees
// a clean table; the flag makes the second call a no-op.
$torn                  = false;
$created               = ['orders' => []];
$creditRowIds          = [];
$creditAccountsCreated = [];
$creditUsers           = [];
$onceClaims            = [];
$shopDefaultNumber     = (int) ComponentHelper::getParams('com_alfa')->get('default_currency', 978);
$userInfoMark          = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
$walletMark            = (int) $db->setQuery(
    "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_transactions`",
)->loadResult();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since                 = DelayedRuns::since(db: $db);

$teardown = static function () use (
    $since,
    &$db,
    &$p,
    &$created,
    &$creditRowIds,
    &$creditAccountsCreated,
    &$creditUsers,
    &$shopDefaultNumber,
    &$userInfoMark,
    &$walletMark,
    &$standardLogTable,
    &$onceClaims,
    &$superId,
    &$memberMade,
    &$torn
): void {
    if ($torn) {
        return;
    }

    // 2026-10-08 (TEST-CLEANUP): EVERY STATEMENT IS GUARDED. A statement that throws (a lost connection, a
    // lock wait, a driver error) is noted and the sweep goes on with the next one; the sweep is final
    // only after a pass in which every statement ran, so a shutdown pass retries what failed. Every
    // statement is keyed by recorded ids, so a second pass removes nothing the first one did not.
    $sweepFailed = false;
    $guarded = static function (callable $statement) use (&$sweepFailed): void {
        try {
            $statement();
        } catch (\Throwable $e) {
            $sweepFailed = true;
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };

    // A process-global in-memory Registry value: neither the rollback wrapper
    // nor the row census can put it back, so it is restored explicitly.
    ComponentHelper::getParams('com_alfa')->set('default_currency', $shopDefaultNumber);

    $ownedOrders = array_values(array_unique(array_map('intval', $created['orders'] ?? [])));

    // COLLECTED WHILE THE ORDERS STILL EXIST: the address ids live ON the order
    // row, so reading them after the orders are gone returns nothing.
    $ownedAddresses = [];

    if ($ownedOrders !== []) {
        $list = implode(',', $ownedOrders);
        $ownedAddresses = array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
             UNION
             SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
        )->loadColumn() ?: [])));
    }

    foreach ($ownedOrders as $orderId) {

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments',
            'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = " . $orderId)->execute());
        }

        // The work the order's changes owed after their commit, with the order.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . $orderId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . $orderId)->execute());
    }

    if ($ownedOrders !== [] && $standardLogTable !== '') {
        // The shipped plugin's own log rows, by order: a net for a run that
        // stops inside an arm (2026-10-06, PDO-FIX: the plugin path no longer
        // commits inside the arm's transaction).
        $guarded(static fn () => $db->setQuery(
            "DELETE FROM `{$standardLogTable}` WHERE id_order IN (" . implode(',', $ownedOrders) . ')',
        )->execute());
    }

    if ($ownedOrders !== []) {
        // Stock audit rows carry the order that caused them.
        $guarded(static fn () => $db->setQuery(
            "DELETE FROM `{$p}alfa_inventory_operations`
              WHERE source_type = 'order' AND source_id IN (" . implode(',', $ownedOrders) . ')',
        )->execute());

        // Notifications are NOT swept by a high-water mark: the component raises
        // deduplicated alert rows about itself, and a sweep by id deletes an
        // alert this run never made. Only the keys this run caused.
        $keys = array_map(static fn ($id) => $db->quote('order:' . (int) $id), $ownedOrders);
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', $keys) . ')')->execute());
    }

    // The run's product, after the orders that named it: its rows, its stock ledger and its location, by their ids.
    $guarded(static fn () => OwnProduct::cleanup(db: $db));

    // OWNERSHIP IS THE INTERSECTION OF TWO FACTS. "Named on an order I created"
    // alone deletes a shopper's pre-existing address (UserInfoHelper REUSES it);
    // "newer than my mark" alone deletes a concurrent run's row.
    $ownedAddresses = array_values(array_filter(
        $ownedAddresses,
        static fn ($addressId): bool => (int) $addressId > $userInfoMark,
    ));

    if ($ownedAddresses !== []) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $ownedAddresses) . ')')->execute());
    }

    // Wallet rows by the ids recorded when they were written, plus a safety net
    // scoped to BOTH this run's customers and its mark — never a bare mark, and
    // never a row belonging to a customer this run never touched.
    $ours = array_map('intval', $creditRowIds);

    foreach (array_unique(array_map('intval', $creditUsers)) as $userId) {
        $ours = array_merge($ours, array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_customer_credit_transactions`
              WHERE id_user = {$userId} AND id > {$walletMark}",
        )->loadColumn() ?: []));
    }

    $ours = array_values(array_unique(array_filter($ours)));

    if ($ours !== []) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id IN ("
            . implode(',', $ours) . ')')->execute());
    }

    foreach (array_unique(array_map('intval', $creditUsers)) as $userId) {
        if (\in_array($userId, array_map('intval', $creditAccountsCreated), true)) {
            // Only when this run opened the account.
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = " . $userId)->execute());

            continue;
        }

        // Deleting transactions leaves the cached balance stale: put it back to
        // the arithmetic truth of the rows that remain.
        $guarded(static fn () => $db->setQuery(
            "UPDATE `{$p}alfa_customer_credit_accounts`
                SET balance = COALESCE((SELECT SUM(amount) FROM `{$p}alfa_customer_credit_transactions`
                                         WHERE id_user = {$userId}), 0)
              WHERE id_user = " . $userId,
        )->execute());
    }

    // The one-time keys this run presented, by the Super User's id and the key
    // hash (added 2026-09-26: a used key is a claim row). A claim made inside a
    // rolled-back arm is already gone; since 2026-10-06 (PDO-FIX) that is every
    // claim, the plugin path's included, and this is the net for a run that stops.
    foreach ($onceClaims as $hash) {
        $userId = $superId;
        $query  = $db->createQuery()
            ->delete($db->quoteName('#__alfa_action_once'))
            ->where($db->quoteName('id_user') . ' = :user')
            ->where($db->quoteName('key_hash') . ' = :hash')
            ->bind(':user', $userId, ParameterType::INTEGER)
            ->bind(':hash', $hash);
        $guarded(static fn () => $db->setQuery(query: $query)->execute());
    }

    // 2026-10-09 (final gate, Lane DEMO): the disposable wallet member, by its recorded id, after its
    // wallet rows and credit account above: its group link, then the user.
    if ($memberMade > 0) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . (int) $memberMade)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = " . (int) $memberMade)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = " . (int) $memberMade)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}users` WHERE id = " . (int) $memberMade)->execute());
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($teardown);

// The wallet member: a registered customer of this run alone, no password, so it cannot sign in.
$memberRow = (object) [
    'name' => 'Alfa Probe Member', 'username' => 'alfa.probe.member.' . bin2hex(random_bytes(4)),
    'email' => 'invfx-ra-' . bin2hex(random_bytes(5)) . '@example.invalid', 'password' => '',
    'block' => 0, 'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
];
$db->insertObject('#__users', $memberRow, 'id');
$memberMade = (int) ($memberRow->id ?? 0);
$memberId = $memberMade;

if ($memberMade > 0) {
    $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$memberMade}, 2)")->execute();
}

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'ras' . bin2hex(random_bytes(4))) : 0;

// ═══ fixtures ═══════════════════════════════════════════════════════════════

/**
 * One fixture order in the quiet status, priced so a partial refund is possible.
 *
 * @param int   $currencyId The order's currency row id.
 * @param float $unitPrice  The single line's unit price, tax in and out.
 *
 * @return int The new order id.
 */
$makeOrder = static function (int $currencyId, float $unitPrice) use (
    $memberId,
    $itemId,
    $quietStatus,
    $methodId,
    &$created
): int {
    $made = OrderCreator::create(draft: [
        'id_user'           => $memberId,
        'customer_is_guest' => 0,
        'customer_name'     => 'Refund Amount',
        'customer_email'    => 'refund.amount@example.test',
        'id_currency'       => $currencyId,
        'conversion_rate'   => 1.0,
        'id_order_status'   => $quietStatus,
        'id_payment_method' => $methodId,
        'source'            => 'backend',
        'created_by'        => 0,
        'actor_name'        => 'refund-amount-suite',
        'deduct_stock'      => false,
        'lines'             => [[
            'id_item'             => $itemId,
            'quantity'            => 1,
            'total_price_tax_excl' => $unitPrice,
            'total_price_tax_incl' => $unitPrice,
        ]],
    ]);

    $created['orders'][] = (int) $made->orderId;

    return (int) $made->orderId;
};

/**
 * Pay a fixture order from the customer's wallet, through the production path.
 *
 * @param int   $orderId The fixture order.
 * @param float $amount  What the wallet pays.
 *
 * @return int The credit payment row id.
 */
$payFromWallet = static function (int $orderId, float $amount) use (
    $db,
    $p,
    $memberId,
    &$creditRowIds,
    &$creditAccountsCreated,
    &$creditUsers
): int {
    $hadAccount = (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = " . $memberId,
    )->loadResult() > 0;

    $creditUsers[] = $memberId;

    $entry = CustomerCreditLedger::credit($memberId, $amount, note: 'refund-amount-suite: fixture top-up');
    $creditRowIds[] = (int) $entry->id;

    if (!$hadAccount) {
        $creditAccountsCreated[] = $memberId;
    }

    $order = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . $orderId)->loadObject();
    // spendOnOrder() answers {entry: the wallet's debit row, payment_id}: the debit is recorded by its own id.
    $spend = CustomerCreditLedger::spendOnOrder($order, $amount);
    $creditRowIds[] = (int) ($spend->entry->id ?? 0);

    return (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_order_payments`
          WHERE id_order = {$orderId} AND payment_method_type = 'credit' ORDER BY id DESC",
        0,
        1,
    )->loadResult();
};

$fixturesReady = $memberId > 0 && $itemId > 0 && $quietStatus > 0 && $methodId > 0
    && $otherCurrencyId > 0 && $threeDecimalId > 0 && $superId > 0;

if (!$fixturesReady) {
    echo "  FAIL fixtures: this install cannot host the suite\n";
    echo '    got  ', json_encode([
        'member' => $memberId, 'item' => $itemId, 'quiet_status' => $quietStatus,
        'standard_method_without_status_on_refunded' => $methodId,
        'second_currency' => $otherCurrencyId, 'three_decimal_currency' => $threeDecimalId,
        'super_user' => $superId,
    ]), "\n";
    echo "    want every value above to be positive\n";
    $teardown();

    echo "\nrefund-amount: 0 passed, 1 failed\n";

    exit(1);
}

$creditOrderId   = $makeOrder((int) $shopCurrency->getId(), 40.0);
$creditPaymentId = $payFromWallet($creditOrderId, 20.0);

$standardOrderId   = $makeOrder((int) $shopCurrency->getId(), 40.0);
$standardPaymentId = (int) PaymentLedger::create([
    'id_order'            => $standardOrderId,
    'payment_type'        => 'payment',
    'transaction_status'  => 'completed',
    'amount'              => 20.0,
    'id_payment_method'   => $methodId,
    'payment_method'      => 'Refund amount suite',
    'payment_method_type' => 'standard',
    'transaction_id'      => 'RAS' . $standardOrderId,
]);

$remainder = PaymentLedger::refundableRemainder($creditPaymentId);
$half      = Money::ofMinor((int) floor($remainder->getMinorUnits() / 2), $remainder->getCurrency());
$overBy1   = Money::ofMinor($remainder->getMinorUnits() + 1, $remainder->getCurrency());
$other     = Currency::loadById($otherCurrencyId);

$walletBase       = $walletSum($memberId);
$creditStatusBase = $orderStatus($creditOrderId);
$creditActivity   = $activityCount($creditOrderId);

// ONE non-vacuity assertion naming every precondition the arms depend on. Each
// element is required by a specific arm: without the second currency [L7]
// asserts nothing; with a one-minor-unit remainder "half" quantises back to the
// remainder and every partial arm is silently a full one; without a method that
// carries no status_on_refunded, "no order-wide automation fired" is luck.
$check(
    'non-vacuous: two currencies, a remainder of at least two minor units, a three-decimal'
    . ' currency, a quiet status, a credit payment, a standard payment, a Super User, and a'
    . ' payment method with NO status_on_refunded',
    [
        'credit payment completed' => $originalStatus($creditPaymentId),
        'standard payment completed' => $originalStatus($standardPaymentId),
        'remainder minor units' => $remainder->getMinorUnits() >= 2,
        'half is strictly smaller' => $half->lessThan($remainder) && $half->isPositive(),
        'second currency differs' => $other->getCode() !== $remainder->getCurrency()->getCode(),
        'three-decimal currency' => Currency::loadById($threeDecimalId)->getDecimalPlaces(),
        'standard remainder' => PaymentLedger::refundableRemainder($standardPaymentId)->getMinorUnits() >= 2,
        'no status_on_refunded' => (string) $db->setQuery(
            "SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.status_on_refunded')), '') FROM `{$p}alfa_payments`
              WHERE id = " . $methodId,
        )->loadResult(),
    ],
    [
        'credit payment completed' => 'completed',
        'standard payment completed' => 'completed',
        'remainder minor units' => true,
        'half is strictly smaller' => true,
        'second currency differs' => true,
        'three-decimal currency' => 3,
        'standard remainder' => true,
        'no status_on_refunded' => '',
    ],
);

// ── [X0] the rollback wrapper really holds ─────────────────────────────────
// Proved BEFORE any arm depends on it, with an oracle that is not the wrapper:
// a second connection sees only what has really been committed.
$observer = (new DatabaseFactory())->getDriver($app->get('dbtype'), [
    'host'     => $app->get('host'),
    'user'     => $app->get('user'),
    'password' => $app->get('password'),
    'database' => $app->get('db'),
    'prefix'   => $app->get('dbprefix'),
]);
$committedRefunds = static fn (int $paymentId): int => (int) $observer->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = " . $paymentId,
)->loadResult();

$db->transactionStart(false);
$insideRows     = ['visible' => -1, 'committed' => -1];

try {
    // A PARTIAL refund: the proof must not depend on the null/remainder semantics the arms
    // below test, or a broken remainder rule reads as a broken wrapper and stops the run.
    PaymentLedger::refundPayment($creditPaymentId, $half, ['reason' => 'refund-amount-suite: wrapper proof']);
    $insideRows = [
        'visible'   => $refundFacts($creditPaymentId)['rows'],
        'committed' => $committedRefunds($creditPaymentId),
    ];
} finally {
    $db->transactionRollback(false);
}

$check('[X0] a write inside the wrapper is visible here and NOT committed', $insideRows, ['visible' => 1, 'committed' => 0]);
$check('[X0] …and the rollback removes it', $refundFacts($creditPaymentId)['rows'], 0);

if ($insideRows !== ['visible' => 1, 'committed' => 0] || $refundFacts($creditPaymentId)['rows'] !== 0) {
    echo "\n  the per-arm isolation is broken; refusing to report on arms that would silently commit\n";
    $teardown();

    echo "\nrefund-amount: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

    exit(1);
}

/**
 * Run one arm against the fixture and undo everything it did.
 *
 * @param callable $arm The arm; its return value is handed back.
 *
 * @return mixed
 */
$isolated = static function (callable $arm) use ($db) {
    $db->transactionStart(false);

    try {
        return $arm();
    } finally {
        $db->transactionRollback(false);
    }
};

// ═══ [L] the ledger verb ════════════════════════════════════════════════════

echo "[L] the ledger verb\n";

$ledger = static fn (?Money $amount): array => PaymentLedger::refundPayment(
    $creditPaymentId,
    $amount,
    ['reason' => 'refund-amount-suite: ledger arm'],
);

$L = $isolated(static fn (): array => [
    'outcome' => $ledger(null)['outcome'],
    'status'  => $originalStatus($creditPaymentId),
    'facts'   => $refundFacts($creditPaymentId),
    'wallet'  => $walletSum($memberId),
]);
$check('[L1] null refunds the remainder', [$L['outcome'], $L['status'], $L['facts']['rows'], $L['facts']['types']],
    [PaymentLedger::OUTCOME_OK, 'refunded', 1, 'full']);
$check('[L1] …and the whole remaining spend comes back to the wallet', $L['wallet'],
    $eight((float) $walletBase + $remainder->getAmount()));

$L = $isolated(static fn (): array => [
    'result' => $ledger(Money::zero($remainder->getCurrency())),
    'status' => $originalStatus($creditPaymentId),
    'rows'   => $refundFacts($creditPaymentId)['rows'],
    'wallet' => $walletSum($memberId),
]);
$check('[L2] a zero Money is refused', $L['result']['outcome'], PaymentLedger::OUTCOME_NOT_REFUNDABLE);
$check('[L2] …naming the zero, not a cap', str_contains($L['result']['reason'] ?? '', 'zero'), true);
$check('[L2] …and writes no refund row', $L['rows'], 0);
$check('[L2] …and leaves the original completed', $L['status'], 'completed');
$check('[L2] …and returns nothing to the wallet', $L['wallet'], $walletBase);

$L = $isolated(static fn (): array => [
    'result' => $ledger(Money::of(-1.0, $remainder->getCurrency())),
    'rows'   => $refundFacts($creditPaymentId)['rows'],
]);
$check('[L3] a negative Money is refused', $L['result']['outcome'], PaymentLedger::OUTCOME_NOT_REFUNDABLE);
$check('[L3] …naming the negative', str_contains($L['result']['reason'] ?? '', 'negative'), true);
$check('[L3] …and writes no refund row', $L['rows'], 0);

$L = $isolated(static fn (): array => [
    'outcome' => $ledger($remainder)['outcome'],
    'status'  => $originalStatus($creditPaymentId),
    'facts'   => $refundFacts($creditPaymentId),
]);
$check('[L4] the exact remaining amount completes the refund',
    [$L['outcome'], $L['status'], $L['facts']['types'], $L['facts']['sum']],
    [PaymentLedger::OUTCOME_OK, 'refunded', 'full', $eight($remainder->getAmount())]);

$L = $isolated(static fn (): array => [
    'result' => $ledger($overBy1),
    'rows'   => $refundFacts($creditPaymentId)['rows'],
    'status' => $originalStatus($creditPaymentId),
]);
$check('[L5] one minor unit over the remainder is REFUSED, not capped',
    [$L['result']['outcome'], $L['rows'], $L['status']],
    [PaymentLedger::OUTCOME_NOT_REFUNDABLE, 0, 'completed']);
$check('[L5] …by the remainder cap, not the order pool',
    [
        str_contains($L['result']['reason'] ?? '', 'refundable remainder on payment #'),
        str_contains($L['result']['reason'] ?? '', 'refundable; store credit'),
    ],
    [true, false]);

$L = $isolated(static fn (): array => [
    'outcome' => $ledger($half)['outcome'],
    'status'  => $originalStatus($creditPaymentId),
    'facts'   => $refundFacts($creditPaymentId),
    'wallet'  => $walletSum($memberId),
]);
$check('[L6] a positive amount below the remainder is a PARTIAL refund',
    [$L['outcome'], $L['status'], $L['facts']['types'], $L['facts']['sum']],
    [PaymentLedger::OUTCOME_OK, 'completed', 'partial', $eight($half->getAmount())]);
$check('[L6] …and exactly that figure comes back to the wallet', $L['wallet'],
    $eight((float) $walletBase + $half->getAmount()));

$L = $isolated(static fn (): array => $ledger(Money::zero($other)));
$check('[L7] a zero in a foreign currency is refused AS A ZERO',
    [$L['outcome'], str_contains($L['reason'] ?? '', 'zero'), str_contains($L['reason'] ?? '', 'convert before refunding')],
    [PaymentLedger::OUTCOME_NOT_REFUNDABLE, true, false]);

// The fixture order carries a STANDARD method, and the credit payment rides it
// (status automation needs the order's method). Before the owned classification
// the refund row was typed and named after that gateway, which then answered
// for money it never held. Owner ruling 2026-09-24.
$refundClass = static fn (int $paymentId): array => array_map(
    static fn (array $row): array => [(string) $row['payment_method_type'], (string) $row['payment_method']],
    $db->setQuery(
        "SELECT payment_method_type, payment_method FROM `{$p}alfa_order_payments`
          WHERE id_refunded_payment = {$paymentId} ORDER BY id",
    )->loadAssocList() ?: [],
);

$L = $isolated(static fn (): array => ['outcome' => $ledger($half)['outcome'], 'rows' => $refundClass($creditPaymentId)]);
$check('[L8] a wallet refund on an order whose method is a gateway is classified credit and named after the credit payment, never after the order\'s gateway',
    [$L['outcome'], $L['rows']], [PaymentLedger::OUTCOME_OK, [['credit', 'Customer credit']]]);

// ═══ [A] the admin store-credit boundary ════════════════════════════════════

echo "[A] the admin store-credit action\n";

$_SERVER['REQUEST_METHOD'] = 'POST';
$app->loadIdentity(new User($superId));

/**
 * Drive the production entry point the action page uses.
 *
 * Not executeCreditAction() directly: the offer re-derivation, the POST rule and
 * the one-time key are part of the path an operator's click really takes.
 *
 * @param string      $action  The action id.
 * @param string|null $amount  The raw 'amount' parameter; null omits it entirely.
 * @param int|null    $payment The payment to act on; defaults to the credit fixture.
 *
 * @return array The refusal/success facts this suite asserts on.
 */
$adminArm = static function (string $action, ?string $amount, ?int $payment = null) use (
    $creditPaymentId,
    $creditOrderId,
    $originalStatus,
    $refundFacts,
    $walletSum,
    $orderStatus,
    $activityCount,
    $memberId,
    &$onceClaims
): array {
    $paymentId    = $payment ?? $creditPaymentId;
    $once         = bin2hex(random_bytes(8));
    $onceClaims[] = hash(algo: 'sha256', data: $once);
    $source       = [
        'group'      => 'alfa-payments',
        'payment_id' => $paymentId,
        'action'     => $action,
        'once'       => $once,
    ];

    if ($amount !== null) {
        $source['amount'] = $amount;
    }

    try {
        $page  = ActionRegistry::resolveActionPage(new Input($source));
        $event = $page['event'];
        // setError() IS setSuccess(false) + setMessage(): one field carries both
        // the operator's refusal and the success sentence.
        $out   = ['error' => $event->getMessage(), 'success' => $event->isSuccess()];
    } catch (\Throwable $e) {
        $out = ['error' => \get_class($e) . ': ' . $e->getMessage(), 'success' => false];
    }

    return $out + [
        'status'   => $originalStatus($paymentId),
        'rows'     => $refundFacts($paymentId)['rows'],
        'types'    => $refundFacts($paymentId)['types'],
        'sum'      => $refundFacts($paymentId)['sum'],
        'wallet'   => $walletSum($memberId),
        'order'    => $orderStatus($creditOrderId),
        'activity' => $activityCount($creditOrderId),
    ];
};

$failedWith = static fn (string $key, ...$args): string => Text::sprintf(
    'COM_ALFA_CREDIT_REFUND_FAILED',
    Text::sprintf($key, ...$args),
);

$A = $isolated(static fn (): array => $adminArm('credit_refund', null));
$check('[A1] the full arm refunds the remainder — it passes null',
    [$A['success'], $A['status'], $A['types'], $A['sum']],
    [true, 'refunded', 'full', $eight($remainder->getAmount())]);

$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', number_format($half->getAmount(), $remainder->getCurrency()->getDecimalPlaces(), '.', '')));
$check('[A2] a typed half is a partial refund of exactly that figure',
    [$A['success'], $A['status'], $A['types'], $A['sum']],
    [true, 'completed', 'partial', $eight($half->getAmount())]);
$check('[A2] …and exactly that figure reaches the wallet', $A['wallet'], $eight((float) $walletBase + $half->getAmount()));

$untouched = static fn (array $a): array => [
    'rows' => $a['rows'], 'status' => $a['status'], 'wallet' => $a['wallet'],
    'order' => $a['order'], 'activity' => $a['activity'],
];
$nothingMoved = [
    'rows' => 0, 'status' => 'completed', 'wallet' => $walletBase,
    'order' => $creditStatusBase, 'activity' => $creditActivity,
];

$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', ''));
$check('[A3] a blank amount is refused with the operator\'s own sentence', $A['error'],
    $failedWith('COM_ALFA_CREDIT_REFUND_AMOUNT_MISSING', $remainder->format()));
$check('[A3] …and nothing at all moved', $untouched($A), $nothingMoved);

$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', null));
$check('[A4] a missing amount parameter is refused the same way', $A['error'],
    $failedWith('COM_ALFA_CREDIT_REFUND_AMOUNT_MISSING', $remainder->format()));
$check('[A4] …and nothing at all moved', $untouched($A), $nothingMoved);

$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', 'abc'));
$check('[A5] text is refused as not an amount', $A['error'],
    $failedWith('COM_ALFA_CREDIT_REFUND_AMOUNT_INVALID', 'abc'));
$check('[A5] …and nothing at all moved', $untouched($A), $nothingMoved);

foreach (['0', '0,00', '0.00'] as $zero) {
    $A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', $zero));
    $check("[A6] '{$zero}' is refused as not positive", $A['error'],
        $failedWith('COM_ALFA_CREDIT_REFUND_AMOUNT_NOT_POSITIVE', $remainder->format()));
    $check("[A6] '{$zero}' moves nothing", $untouched($A), $nothingMoved);
}

$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', '-5'));
$check('[A7] a negative is refused with the operator\'s sentence, not the ledger\'s', $A['error'],
    $failedWith('COM_ALFA_CREDIT_REFUND_AMOUNT_NOT_POSITIVE', $remainder->format()));
$check('[A7] …and nothing at all moved', $untouched($A), $nothingMoved);

foreach (['1e2', ' 5', '5 ', '.5', '5.5.5'] as $bad) {
    $A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', $bad));
    $check("[A8] '{$bad}' is not a decimal this shop accepts", [$A['error'], $A['rows']],
        [$failedWith('COM_ALFA_CREDIT_REFUND_AMOUNT_INVALID', $bad), 0]);
}

foreach (['5.004', '0.004'] as $fine) {
    $A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', $fine));
    $check("[A9] '{$fine}' has more decimals than the order's currency can express", $A['error'], $failedWith(
        'COM_ALFA_CREDIT_REFUND_AMOUNT_SCALE',
        $fine,
        $remainder->getCurrency()->getCode(),
        $remainder->getCurrency()->getDecimalPlaces(),
    ));
    $check("[A9] '{$fine}' moves nothing", $untouched($A), $nothingMoved);
}

$commaHalf = number_format($half->getAmount(), $remainder->getCurrency()->getDecimalPlaces(), ',', '');
$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', $commaHalf));
$check('[A10] the operator\'s comma is an accepted decimal separator',
    [$A['success'], $A['types'], $A['sum']], [true, 'partial', $eight($half->getAmount())]);

// The currency's scale is a CEILING, not a requirement: an operator who types a
// round figure has typed an amount.
$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', '5'));
$check('[A10] a whole number is an amount too',
    [$A['success'], $A['types'], $A['sum']], [true, 'partial', $eight(5.0)]);

$check('[A11] the refusal strings are translated, not raw keys', array_values(array_filter(
    ['COM_ALFA_CREDIT_REFUND_AMOUNT_MISSING', 'COM_ALFA_CREDIT_REFUND_AMOUNT_INVALID',
        'COM_ALFA_CREDIT_REFUND_AMOUNT_NOT_POSITIVE', 'COM_ALFA_CREDIT_REFUND_AMOUNT_SCALE'],
    static fn (string $key): bool => Text::_($key) === $key,
)), []);

$exact = number_format($remainder->getAmount(), $remainder->getCurrency()->getDecimalPlaces(), '.', '');
$A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', $exact));
$check('[A12] the AMOUNT decides what a refund is: the whole remainder through the partial arm is full',
    [$A['success'], $A['status'], $A['types']], [true, 'refunded', 'full']);

// ── [A9] the three-decimal arm ─────────────────────────────────────────────
// CustomerCreditLedger scales the wallet through Currency::getDefault(), not the
// order's currency, so "exactly the typed figure came back" can only be observed
// while the shop default IS the three-decimal currency. The swap is a
// process-global in-memory Registry value and is restored on both exit paths.
$params = ComponentHelper::getParams('com_alfa');
$three  = Currency::loadById($threeDecimalId);
$params->set('default_currency', $three->getNumber());

try {
    $fineOrderId   = $makeOrder($threeDecimalId, 40.0);
    $finePaymentId = $payFromWallet($fineOrderId, 20.0);
    $fineWallet    = $walletSum($memberId);
    $fineRemainder = PaymentLedger::refundableRemainder($finePaymentId);

    $check('[A9] non-vacuous: the shop default is now a three-decimal currency, on a real credit payment',
        [Currency::getDefault()->getDecimalPlaces(), $originalStatus($finePaymentId), $fineRemainder->getMinorUnits() > 4],
        [3, 'completed', true]);

    $A = $isolated(static fn (): array => $adminArm('credit_refund_partial_do', '0.004', $finePaymentId));
    $check('[A9] a thousandth IS an amount when the order is priced in thousandths',
        [$A['success'], $A['status'], $A['types'], $A['sum']], [true, 'completed', 'partial', $eight(0.004)]);
    $check('[A9] …and exactly 0.004 comes back to the wallet', $A['wallet'], $eight((float) $fineWallet + 0.004));
} catch (\Throwable $e) {
    $check('[A9] the three-decimal arm ran without raising', \get_class($e) . ': ' . $e->getMessage(), null);
} finally {
    $params->set('default_currency', $shopDefaultNumber);
}

// ═══ [V] the action page, as the modal frame receives it ════════════════════
//
// The order screen's Payments and Shipments buttons open view=action in a modal
// frame, and everything below is read off the page the REAL view renders there.
//
// A REFUSED CLICK IS A NOTICE, NOT AN ERROR PAGE (F-33). A stale button — the row
// was refunded or shipped in another tab — or a replayed one-time key threw a 409
// into the frame: Joomla's error page, no Close, no Reload, and the stale row
// still on screen behind it. The refusal now answers with the result notice,
// whose OK closes the frame and reloads the order.
//
// A PARTIAL REFUND IS TYPED, NOT PREFILLED (C-3). The core "Partial refund to
// wallet" dialog arrived holding the whole remainder, so confirming it untouched
// was a full refund. It now follows the gateway forms' rule: no value, the
// remainder as a placeholder and a max, step and min one minor unit.

echo "[V] the action page\n";

$mvc = $app->bootComponent('com_alfa')->getMVCFactory();

/**
 * Render view=action exactly as the frame's POST reaches it.
 *
 * @param array $fields The posted fields (group, the row id, action, once, amount…).
 *
 * @return array{thrown: string, html: string, script: bool}
 */
$actionPage = static function (array $fields) use ($app, $mvc, $superId, &$onceClaims): array {
    $app->loadIdentity(new User($superId));

    if (isset($fields['once'])) {
        $onceClaims[] = hash(algo: 'sha256', data: (string) $fields['once']);
    }

    $input = $app->getInput();
    $input->server->set('REQUEST_METHOD', 'POST');
    $fields[Session::getFormToken()] = 1;

    foreach ($fields as $key => $value) {
        $input->set($key, $value);
        $input->request->set($key, $value);
    }

    // A page of its own per render, with com_alfa's asset registry as a real
    // request has it, so "the page loads the frame script" is this page's answer.
    $page = new \Joomla\CMS\Document\HtmlDocument();
    $app->loadDocument($page);
    $page->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
    $app->getMessageQueue(true);

    $html   = '';
    $thrown = '';
    $level  = ob_get_level();
    ob_start();

    try {
        $view = $mvc->createView('Action', 'Administrator', 'Html', ['base_path' => JPATH_ADMINISTRATOR . '/components/com_alfa']);
        $view->setDocument($page);
        $view->display();
        $html = (string) ob_get_contents();
    } catch (\Throwable $e) {
        $thrown = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        foreach (array_keys($fields) as $key) {
            $input->set($key, null);
            $input->request->set($key, null);
        }

        $app->getMessageQueue(true);
    }

    return [
        'thrown' => $thrown,
        'html'   => $html,
        'script' => $page->getWebAssetManager()->isAssetActive('script', 'com_alfa.action-page'),
    ];
};

/** The footer buttons of a rendered page: what each does, and what it says. */
$pageButtons = static function (string $html): array {
    preg_match_all('/<button\b([^>]*)>(.*?)<\/button>/s', $html, $found, PREG_SET_ORDER);

    return array_map(static fn (array $b): array => [
        'does'  => str_contains($b[1], 'data-action-reload') ? 'reload' : (str_contains($b[1], 'data-action-close') ? 'close' : 'other'),
        'label' => trim(html_entity_decode(strip_tags($b[2]), ENT_QUOTES, 'UTF-8')),
    ], $found);
};

/** The refusal notice as the operator reads it, with its one button. */
$refusalNotice = [
    'thrown'     => '',
    'says'       => true,
    'error_card' => true,
    'no_ids'     => true,
    'buttons'    => [['does' => 'reload', 'label' => Text::_('COM_ALFA_ACTION_OK')]],
    'script'     => true,
];

$readRefusal = static fn (array $page, string $key, string $actionId): array => [
    'thrown'     => $page['thrown'],
    'says'       => Text::_($key) !== $key && str_contains($page['html'], htmlspecialchars(Text::_($key), ENT_QUOTES, 'UTF-8')),
    'error_card' => str_contains($page['html'], 'action-notice__card--error'),
    // The operator is never shown the action's internal id.
    'no_ids'     => !str_contains($page['html'], $actionId),
    'buttons'    => $pageButtons($page['html']),
    'script'     => $page['script'],
];

// A key is spent when the Super User's claim row for it exists. The arms run
// inside $isolated on this connection, so they see their own uncommitted claim,
// and the rollback removes it (re-authored 2026-09-26: the used keys moved from
// the session to #__alfa_action_once).
$keyBurned = static function (string $key) use ($db, $superId): bool {
    $userId = $superId;
    $hash   = hash(algo: 'sha256', data: $key);
    $query  = $db->createQuery()
        ->select('COUNT(*)')
        ->from($db->quoteName('#__alfa_action_once'))
        ->where($db->quoteName('id_user') . ' = :user')
        ->where($db->quoteName('key_hash') . ' = :hash')
        ->bind(':user', $userId, ParameterType::INTEGER)
        ->bind(':hash', $hash);

    return (int) $db->setQuery(query: $query)->loadResult() > 0;
};

// ── [V1] a stale click on a refunded payment ────────────────────────────────
$V = $isolated(static function () use ($actionPage, $readRefusal, $keyBurned, $creditPaymentId, $refundFacts): array {
    // A colleague refunded it in another tab; this tab still shows "Refund to wallet".
    PaymentLedger::refundPayment($creditPaymentId, null, ['reason' => 'refund-amount-suite: [V1] the other tab']);

    $key  = 'once-v1-' . bin2hex(random_bytes(6));
    $page = $actionPage(['group' => 'alfa-payments', 'payment_id' => $creditPaymentId, 'action' => 'credit_refund', 'once' => $key]);

    return $readRefusal($page, 'COM_ALFA_ACTION_REFUSED_STALE', 'credit_refund') + [
        'rows'   => $refundFacts($creditPaymentId)['rows'],
        'burned' => $keyBurned($key),
    ];
});
$check('[V1] ★ a stale payment button answers with the refusal notice — its own sentence, OK reloads the order, the frame script loaded — not a 409 error page',
    $V, $refusalNotice + ['rows' => 1, 'burned' => false]);

// ── [V2] the same one-time key submitted twice ──────────────────────────────
$V = $isolated(static function () use ($actionPage, $readRefusal, $pageButtons, $creditPaymentId, $refundFacts, $half, $remainder, $eight): array {
    $key    = 'once-v2-' . bin2hex(random_bytes(6));
    $fields = [
        'group'      => 'alfa-payments',
        'payment_id' => $creditPaymentId,
        'action'     => 'credit_refund_partial_do',
        'amount'     => number_format($half->getAmount(), $remainder->getCurrency()->getDecimalPlaces(), '.', ''),
        'once'       => $key,
    ];
    $first  = $actionPage($fields);
    $second = $actionPage($fields);

    return [
        'first'  => [$first['thrown'], str_contains($first['html'], 'action-notice__card--ok'), $pageButtons($first['html'])],
        'second' => $readRefusal($second, 'COM_ALFA_ACTION_REFUSED_REPEATED', 'credit_refund_partial_do'),
        'rows'   => $refundFacts($creditPaymentId)['rows'],
        'sum'    => $refundFacts($creditPaymentId)['sum'],
    ];
});
$check('[V2] ★ a replayed one-time key answers with the refusal notice and moves no money twice',
    $V, [
        'first'  => ['', true, [['does' => 'reload', 'label' => Text::_('COM_ALFA_ACTION_OK')]]],
        'second' => $refusalNotice,
        'rows'   => 1,
        'sum'    => $eight($half->getAmount()),
    ]);

// ── [V3] a stale click on a shipment that was already shipped ───────────────
$standardShipmentMethod = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_shipments` WHERE state = 1 AND type = 'standard' ORDER BY id ASC",
    0,
    1,
)->loadResult();

if ($standardShipmentMethod <= 0) {
    $skipped('[V3] the shipment refusal', 'this install has no published standard shipment method');
} else {
    $V = $isolated(static function () use ($actionPage, $readRefusal, $keyBurned, $db, $p, $creditOrderId, $shopCurrency, $standardShipmentMethod): array {
        $shipment = (object) [
            'id_order'             => $creditOrderId,
            'id_shipment_method'   => $standardShipmentMethod,
            'shipment_method_name' => 'Refund amount suite',
            'shipment_method_type' => 'standard',
            'id_currency'          => (int) $shopCurrency->getId(),
            'added'                => gmdate('Y-m-d H:i:s'),
            'shipped'              => gmdate('Y-m-d H:i:s'),
            'status'               => 'shipped',
        ];
        $db->insertObject('#__alfa_order_shipments', $shipment, 'id');

        // Another tab already marked it shipped; this one still shows "Mark shipped".
        $key  = 'once-v3-' . bin2hex(random_bytes(6));
        $page = $actionPage(['group' => 'alfa-shipments', 'shipment_id' => (int) $shipment->id, 'action' => 'mark_shipped', 'once' => $key]);

        return $readRefusal($page, 'COM_ALFA_ACTION_REFUSED_STALE', 'mark_shipped') + [
            'status' => (string) $db->setQuery("SELECT status FROM `{$p}alfa_order_shipments` WHERE id = " . (int) $shipment->id)->loadResult(),
            'burned' => $keyBurned($key),
        ];
    });
    $check('[V3] ★ a stale shipment button answers with the same refusal notice, and the key it carried is not spent',
        $V, $refusalNotice + ['status' => 'shipped', 'burned' => false]);
}

// ── [V4] OK on the notice reaches the order screen ──────────────────────────
// The notice's button is data-action-reload; action-page.js turns that click into
// the frame message, and the order screen's listener closes the frame and
// reloads. The gate host has no browser, so the two scripts are read.
$pageJs  = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/action-page.js');
$frameJs = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/actions.js');
$check('[V4] ★ OK posts alfa:action-frame with reload, and the order screen closes the frame and reloads on it', [
    'click'   => (bool) preg_match("/hasAttribute\\('data-action-reload'\\)\\) \\{\\s*AlfaAction\\.reload\\(\\);/", $pageJs),
    'reload'  => (bool) preg_match('/reload: function \\(\\) \\{\\s*this\\.close\\(true\\);/', $pageJs),
    'message' => str_contains($pageJs, "{ messageType: 'alfa:action-frame', reload: !!reload }"),
    'opener'  => (bool) preg_match("/if \\(msg\\.messageType !== 'alfa:action-frame'\\) \\{ return; \\}[\\s\\S]*?inst\\.hide\\(\\);[\\s\\S]*?if \\(msg\\.reload\\) \\{/", $frameJs),
], ['click' => true, 'reload' => true, 'message' => true, 'opener' => true]);

// ── [V5] the partial refund to the wallet arrives empty ─────────────────────
/**
 * The amount input of the rendered partial-refund dialog, as attributes.
 *
 * @param int $paymentId The credit payment.
 *
 * @return array
 */
$refundForm = static function (int $paymentId) use ($actionPage): array {
    $page = $actionPage(['group' => 'alfa-payments', 'payment_id' => $paymentId, 'action' => 'credit_refund_partial']);
    $tag  = preg_match('/<input\b[^>]*\bid="credit-refund-amount"[^>]*>/s', $page['html'], $m) ? $m[0] : '';
    $attr = static fn (string $name): ?string => preg_match('/\s' . $name . '="([^"]*)"/', $tag, $a) ? $a[1] : null;

    return [
        'thrown'      => $page['thrown'],
        'value'       => $attr('value'),
        'placeholder' => $attr('placeholder'),
        'step'        => $attr('step'),
        'min'         => $attr('min'),
        'max'         => $attr('max'),
        'required'    => (bool) preg_match('/\srequired\b/', $tag),
    ];
};

/** What the dialog must say for a remainder: nothing typed, one minor unit, the remainder as the cap. */
$emptyForm = static function (Money $cap): array {
    $scale = $cap->getCurrency()->getDecimalPlaces();
    $minor = $scale > 0 ? '0.' . str_repeat('0', $scale - 1) . '1' : '1';
    $max   = number_format($cap->getAmount(), $scale, '.', '');

    return ['thrown' => '', 'value' => null, 'placeholder' => $max, 'step' => $minor, 'min' => $minor, 'max' => $max, 'required' => true];
};

$check('[V5] ★ the partial refund to the wallet opens with no amount filled in: the remainder is the placeholder and the max, step and min one minor unit',
    $refundForm($creditPaymentId), $emptyForm($remainder));

if (!isset($finePaymentId) || $finePaymentId <= 0) {
    $skipped('[V5] the three-decimal dialog', 'the three-decimal fixture was not created');
} else {
    $fineCap = PaymentLedger::refundableRemainder($finePaymentId);
    $check('[V5] …and on an order priced in thousandths the step, min and max are thousandths',
        [$fineCap->getCurrency()->getDecimalPlaces(), $refundForm($finePaymentId)],
        [3, $emptyForm($fineCap)]);
}

$app->loadIdentity(new User(0));

// ═══ [R] the REST endpoint ══════════════════════════════════════════════════

echo "[R] the REST endpoint\n";

/**
 * The API controller with its response rendering stubbed.
 *
 * Only displayItem() is replaced: it renders a JSON:API document that a CLI
 * harness has no application for, and it runs AFTER the money has moved. The
 * guard, the task map, the body seam and refundPayment() itself are the shipped
 * ones. $name is pinned so the anonymous-subclass name never decides the model.
 */
class AlfaRefundProbeOrderopsController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
{
    /**
     * @var string
     */
    protected $name = 'orders';

    /**
     * @var int[] Order ids the controller answered with.
     */
    public array $answered = [];

    /**
     * @param   integer|null  $id  The order id the verb finished on.
     *
     * @return  static
     */
    public function displayItem($id = null)
    {
        $this->answered[] = (int) $id;

        return $this;
    }
}

$factory = $app->bootComponent('com_alfa')->getMVCFactory();

/**
 * One REST call, exactly as the route reaches the controller.
 *
 * @param array $body The decoded JSON body; an absent 'amount' key is the omitted case.
 *
 * @return array The facts this suite asserts on.
 */
$restArm = static function (array $body) use (
    $app,
    $factory,
    $superId,
    $creditPaymentId,
    $creditOrderId,
    $originalStatus,
    $refundFacts,
    $walletSum,
    $memberId
): array {
    $input = new Input([]);
    $input->post->set('id', $creditOrderId);
    $input->post->set('paymentId', $creditPaymentId);
    $input->set('data', $body);

    $controller = new AlfaRefundProbeOrderopsController([], $factory, $app, $input);

    $app->loadIdentity(new User($superId));

    try {
        $controller->execute('refundPayment');
        $thrown = ['class' => '', 'code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        $thrown = ['class' => \get_class($e), 'code' => (int) $e->getCode(), 'message' => $e->getMessage()];
    } finally {
        $app->loadIdentity(new User(0));
    }

    return [
        'thrown' => $thrown,
        'status' => $originalStatus($creditPaymentId),
        'facts'  => $refundFacts($creditPaymentId),
        'wallet' => $walletSum($memberId),
    ];
};

$noThrow = ['class' => '', 'code' => 0, 'message' => ''];

// The non-vacuity gate: an authorised, amount-less body must really write a
// refund row. Every refusal arm below is only meaningful because this one passed.
$R = $isolated(static fn (): array => $restArm([]));
$check('[R1] an omitted amount refunds the remainder',
    [$R['thrown']['class'], $R['status'], $R['facts']['types'], $R['facts']['rows']],
    ['', 'refunded', 'full', 1]);

$restLive = $R['thrown']['class'] === '' && $R['facts']['rows'] === 1;

if (!$restLive) {
    $skipped('[R2]–[R8] the REST arms', 'the authorised baseline call did not reach the ledger: ' . json_encode($R['thrown']));
} else {
    $R = $isolated(static fn (): array => $restArm(['amount' => null]));
    $check('[R2] an explicit null is absence, not a zero',
        [$R['thrown']['class'], $R['status'], $R['facts']['types']], ['', 'refunded', 'full']);

    $R = $isolated(static fn (): array => $restArm(['amount' => 0]));
    $check('[R3] a posted zero is a 400, never a full refund',
        [$R['thrown']['class'], $R['thrown']['code']], [Save::class, 400]);
    $check('[R3] …and writes no refund row', [$R['facts']['rows'], $R['status']], [0, 'completed']);

    $R = $isolated(static fn (): array => $restArm(['amount' => -1]));
    $check('[R4] a posted negative is a 400',
        [$R['thrown']['class'], $R['thrown']['code'], $R['facts']['rows']], [Save::class, 400, 0]);

    foreach ([['', 'a blank string'], ['abc', 'text'], [true, 'a boolean'], [' 5', 'a padded figure']] as [$value, $what]) {
        $R = $isolated(static fn (): array => $restArm(['amount' => $value]));
        $check("[R5] {$what} is a 400, not an amount",
            [$R['thrown']['class'], $R['thrown']['code'], $R['facts']['rows'], $R['status']],
            [Save::class, 400, 0, 'completed']);
    }

    $R = $isolated(static fn (): array => $restArm(['amount' => $half->getAmount()]));
    $check('[R6] a positive amount below the remainder is a partial refund',
        [$R['thrown']['class'], $R['status'], $R['facts']['types'], $R['facts']['sum']],
        ['', 'completed', 'partial', $eight($half->getAmount())]);

    $R = $isolated(static fn (): array => $restArm(['amount' => $remainder->getAmount()]));
    $check('[R6] the exact remainder is a full refund',
        [$R['thrown']['class'], $R['status'], $R['facts']['types']], ['', 'refunded', 'full']);

    $R = $isolated(static fn (): array => $restArm(['amount' => $overBy1->getAmount()]));
    $check('[R7] an over-remainder amount is the LEDGER\'s 422, not a syntax 400',
        [$R['thrown']['class'], $R['thrown']['code'], $R['facts']['rows']], [Save::class, 422, 0]);

    if ($remainder->getCurrency()->getDecimalPlaces() >= 3) {
        $skipped('[R8] an over-scale amount', 'this shop prices in ' . $remainder->getCurrency()->getCode()
            . ' at ' . $remainder->getCurrency()->getDecimalPlaces() . ' decimal places');
    } else {
        $R = $isolated(static fn (): array => $restArm(['amount' => 5.004]));
        $check('[R8] more decimals than the order can express is a 400',
            [$R['thrown']['class'], $R['thrown']['code'], $R['facts']['rows']], [Save::class, 400, 0]);
    }

    // The REST verb refuses a method-0 payment, so it only ever meets the
    // gateway-method shape — the one whose refund row used to claim the gateway.
    $R = $isolated(static fn (): array => $restArm([]) + ['class' => $refundClass($creditPaymentId)]);
    $check('[R10] the REST refund of a credit payment writes a credit-classified row named after the credit payment',
        [$R['thrown']['class'], $R['class']], ['', [['credit', 'Customer credit']]]);
}

$restSource = SourceFile::read(JPATH_BASE . '/api/components/com_alfa/src/Controller/OrderopsController.php');
// "or sending 0" alone would also match the unrelated line-price docblock in the
// same file, so the refund endpoint's own sentence is what is pinned.
$check('[R9] the REST-only 0 -> null conversion and its promise are gone', [
    'still converts a positive into an amount and everything else into null' => str_contains($restSource, 'if ($requested > 0)'),
    'the refund docblock still promises "the amount (or sending 0)"' => str_contains($restSource, 'the amount (or sending 0)'),
    'the refund docblock states the new rule' => str_contains($restSource, 'Sending 0 is a 400'),
    'the body is still the seam' => str_contains($restSource, 'private function body(): array'),
], [
    'still converts a positive into an amount and everything else into null' => false,
    'the refund docblock still promises "the amount (or sending 0)"' => false,
    'the refund docblock states the new rule' => true,
    'the body is still the seam' => true,
]);

// ═══ [P] the plugin boundary ════════════════════════════════════════════════

echo "[P] the plugin boundary\n";

$standardRemainder = PaymentLedger::refundableRemainder($standardPaymentId);
$standardHalf      = Money::ofMinor((int) floor($standardRemainder->getMinorUnits() / 2), $standardRemainder->getCurrency());
$standardOver      = Money::ofMinor($standardRemainder->getMinorUnits() + 1, $standardRemainder->getCurrency());
$appInput          = $app->getInput();

/**
 * Undo a plugin arm by id, after the rollback wrapper.
 *
 * A successful partial refund ends in Plugin::log(). Its ensureLogTable() used
 * to issue CREATE TABLE IF NOT EXISTS, which MySQL performs as an implicit
 * COMMIT, so the refund row was durable before transactionRollback() ran.
 * Since 2026-10-06 (PDO-FIX) a log write runs no DDL inside a transaction and
 * the wrapper undoes the arm; the reset by id is kept as the net. Everything
 * touched belongs to this suite's own standard-method fixture, and it is put
 * back exactly as the fixture left it.
 */
$pluginReset = static function () use ($db, $p, $standardLogTable, $standardPaymentId, $standardOrderId): void {
    $db->setQuery("DELETE FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = " . $standardPaymentId)->execute();
    $db->setQuery(
        "UPDATE `{$p}alfa_order_payments` SET transaction_status = 'completed' WHERE id = " . $standardPaymentId,
    )->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $standardOrderId)->execute();

    if ($standardLogTable !== '') {
        $db->setQuery("DELETE FROM `{$standardLogTable}` WHERE id_order = " . $standardOrderId)->execute();
    }
};

/**
 * Run one plugin arm, then put the fixture back by id.
 *
 * @param callable $arm The arm; its return value is handed back.
 *
 * @return mixed
 */
$pluginIsolated = static function (callable $arm) use ($db, $pluginReset) {
    $db->transactionStart(false);

    try {
        return $arm();
    } finally {
        $db->transactionRollback(false);
        $pluginReset();
    }
};

/**
 * Drive the SHIPPED standard plugin's partial-refund arm through the same
 * dispatcher the core credit dialog uses — a different methodType() branch of
 * the very same method.
 *
 * handleRefundPartial() reads the APPLICATION's input, not the dispatched one,
 * so the figure is set there; null removes the parameter entirely.
 *
 * @param string|null $amount The raw 'amount' parameter.
 *
 * @return array The facts this suite asserts on.
 */
$pluginArm = static function (?string $amount) use (
    $app,
    $superId,
    $appInput,
    $standardPaymentId,
    $originalStatus,
    $refundFacts,
    &$onceClaims
): array {
    $appInput->set('amount', $amount);
    // A state-changing action is claimed for the signed-in operator; without one
    // it is refused before the plugin runs (2026-09-26: a claim row per user).
    $app->loadIdentity(identity: new User(identifier: $superId));

    try {
        $once         = bin2hex(random_bytes(8));
        $onceClaims[] = hash(algo: 'sha256', data: $once);
        $page         = ActionRegistry::resolveActionPage(new Input([
            'group'      => 'alfa-payments',
            'payment_id' => $standardPaymentId,
            'action'     => 'refund_partial_do',
            'once'       => $once,
        ]));
        $event = $page['event'];
        // This plugin never calls setSuccess(true) on its partial arm, so the
        // message — the refusal or the "Refunded %s" sentence — is the field,
        // and the rows are the verdict.
        $out   = ['error' => $event->getMessage()];
    } catch (\Throwable $e) {
        $out = ['error' => \get_class($e) . ': ' . $e->getMessage()];
    } finally {
        $appInput->set('amount', null);
        $app->loadIdentity(identity: new User(identifier: 0));
    }

    return $out + [
        'status' => $originalStatus($standardPaymentId),
        'rows'   => $refundFacts($standardPaymentId)['rows'],
        'types'  => $refundFacts($standardPaymentId)['types'],
        'sum'    => $refundFacts($standardPaymentId)['sum'],
    ];
};

$P = $pluginIsolated(static fn (): array => $pluginArm(number_format($standardOver->getAmount(), $standardRemainder->getCurrency()->getDecimalPlaces(), '.', '')));
$check('[P1] the shipped plugin still refuses an over-remainder figure before the ledger',
    [$P['error'], $P['rows'], $P['status']],
    [Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT', $standardRemainder->format()), 0, 'completed']);

$standardSource = SourceFile::read(JPATH_BASE . '/plugins/alfa-payments/standard/src/Extension/Standard.php');
$check('[P1] …and its FULL arm hands the ledger null',
    str_contains($standardSource, '$this->refundPayment((int) $payment->id, null, ['), true);

// The protected wrapper every gateway plugin inherits, driven on the real booted
// plugin rather than re-implemented: a third-party Money::zero() is refused.
$wrapper = new \ReflectionMethod(
    \Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin::class,
    'refundPayment',
);
$wrapper->setAccessible(true);
$standardPlugin = $app->bootPlugin('standard', 'alfa-payments');

// p262 r3 (REVIEW-c9 H residual): the wrapper names its plugin, so the Standard plugin's own payment carries the
// arm; the customer's credit payment (no plugin owns it) is refused through it, nothing written.
$P = $isolated(static fn (): array => [
    'result' => $wrapper->invoke($standardPlugin, $standardPaymentId, Money::zero($standardRemainder->getCurrency()), []),
    'rows'   => $refundFacts($standardPaymentId)['rows'],
]);
$check('[P2] a plugin that passes Money::zero() gets a refusal, not everything left',
    [$P['result']['outcome'] ?? '', $P['rows']], [PaymentLedger::OUTCOME_NOT_REFUNDABLE, 0]);

$P = $isolated(static fn (): array => [
    'result' => $wrapper->invoke($standardPlugin, $standardPaymentId, null, []),
    'types'  => $refundFacts($standardPaymentId)['types'],
]);
$check('[P2] …and null through the same wrapper still refunds the remainder',
    [$P['result']['outcome'] ?? '', $P['types']], [PaymentLedger::OUTCOME_OK, 'full']);

$P = $isolated(static fn (): array => [
    'result' => $wrapper->invoke($standardPlugin, $creditPaymentId, null, []),
    'rows'   => $refundFacts($creditPaymentId)['rows'],
]);
$check('[P2] (p262 r3) the Standard plugin\'s wrapper refuses a payment that is not its own (the customer\'s credit): nothing written',
    [$P['result']['outcome'] ?? '', $P['rows']], [PaymentLedger::OUTCOME_REFUSED, 0]);

// The two EXTRA gateways are outside shipped scope and are NOT changed here;
// what is pinned is that neither can hand the ledger a non-positive amount.
// 2026-09-25: Cardlink now parses the typed amount exactly (postedAmount(), a
// malformed or over-precise input gives null) and refuses null, non-positive
// and over-remainder in one guard; the pin follows it, no weaker.
// 2026-10-19 (G17): the payments session's 2.1.0 Cardlink and Viva (refund API
// v2) moved these guards. Cardlink's partial form caps at core's
// refundFormMaximum(), and every refund it sends refuses a non-positive amount
// first. Viva refuses a typed partial that is missing or not positive, and
// every refund passes its wire check, which answers null below one minor unit.
// Each guard must occur exactly once in its file. Neither gateway ships with the
// component: each is pinned where it is installed, and one that is not is named
// as skipped, never read as a pass.
$guardOnce  = static fn (string $source, string $guard): bool => substr_count($source, $guard) === 1;
$extraGuards = [
    'cardlink' => [
        'file'   => JPATH_BASE . '/plugins/alfa-payments/cardlink/src/Extension/Cardlink.php',
        'guards' => [
            'cardlink partial form' => 'if ($amount === null || !$amount->isPositive() || $amount->greaterThan($maximum)) {',
            'cardlink every refund' => 'if (!$amount->isPositive()) {',
        ],
    ],
    'viva' => [
        'file'   => JPATH_BASE . '/plugins/alfa-payments/viva/src/Extension/Viva.php',
        'guards' => [
            'viva typed partial'      => 'if ($partial && ($asked === null || !$asked->isPositive())) {',
            'viva wire check'         => 'if ($this->vivaWire(amount: $asked) === null) {',
            'viva wire refuses below' => 'return $wire >= 1 ? $wire : null;',
        ],
    ],
];
$extraFound = [];

foreach ($extraGuards as $gateway => $pin) {
    if (!is_file($pin['file'])) {
        $skipped('[P3] the ' . $gateway . ' gateway\'s refund guards', 'the ' . $gateway . ' payment plugin is not installed here');

        continue;
    }

    $source = SourceFile::read($pin['file']);

    foreach ($pin['guards'] as $label => $guard) {
        $extraFound[$label] = $guardOnce($source, $guard);
    }
}

if ($extraFound !== []) {
    $check('[P3] the extra gateways still refuse a non-positive amount before calling the ledger or the provider',
        $extraFound, array_fill_keys(array_keys($extraFound), true));
}

// ONE DECISION, ONE POST (2026-09-25). A refund popup that calls
// AlfaAction.run() from its own script got three provider refunds from three
// clicks while the first call was slow: run() minted a new one-time key per
// call. The action page now submits once per page view and names the view in
// its key; the behaviour is proven by admin/action-page-behaviour.js (node, by
// hand), and this pin keeps the guard in the file the gate ships.
$actionPageCode = SourceFile::read(JPATH_ROOT . '/media/com_alfa/js/admin/action-page.js');
$check('[P-DBL] the action page submits at most once per page view, with a key that names the view', [
    'guard'   => str_contains($actionPageCode, 'if (submitted) {') && str_contains($actionPageCode, 'submitted = true;'),
    'key'     => str_contains($actionPageCode, 'once: pageOnce'),
    'freshed' => str_contains($actionPageCode, "window.addEventListener('pageshow'"),
], ['guard' => true, 'key' => true, 'freshed' => true]);

// PARITY. The same keystrokes must be answered the same way by the shipped
// plugin and by the core credit dialog: no 5.00 is ever booked for a typed 5.004.
if ($standardRemainder->getCurrency()->getDecimalPlaces() >= 3) {
    $skipped('[P4] the over-scale parity arm', 'this shop prices in '
        . $standardRemainder->getCurrency()->getCode() . ' at '
        . $standardRemainder->getCurrency()->getDecimalPlaces() . ' decimal places');
} else {
    $P = $pluginIsolated(static fn (): array => $pluginArm('5.004'));
    $check('[P4] the shipped plugin REFUSES a typed 5.004 instead of booking 5.00', [$P['error'], $P['rows'], $P['sum']], [
        Text::sprintf(
            'PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT_SCALE',
            '5.004',
            $standardRemainder->getCurrency()->getCode(),
            $standardRemainder->getCurrency()->getDecimalPlaces(),
        ),
        0,
        $eight(0),
    ]);
}

$P = $pluginIsolated(static fn (): array => $pluginArm('abc'));
$check('[P4] …and refuses text as not an amount', [$P['error'], $P['rows']],
    [Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT_INVALID', 'abc'), 0]);

$P = $pluginIsolated(static fn (): array => $pluginArm(''));
$check('[P4] …and refuses a blank field', [$P['error'], $P['rows']],
    [Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT', $standardRemainder->format()), 0]);

$P = $pluginIsolated(static fn (): array => $pluginArm(null));
$check('[P4] …and refuses a missing parameter', [$P['error'], $P['rows']],
    [Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT', $standardRemainder->format()), 0]);

// The plugin's own "greater than zero" arm. Green on both sides of the fix —
// the shipped plugin never handed the ledger a zero — so this is the net that
// keeps it that way: without check 3 a typed '0' passes the regex, clears the
// remainder cap and the exact-remainder delegation, and books a 0.00 refund
// row; '-5' books a negative one, and the ledger has no positivity guard of
// its own on the create path.
foreach (['0', '0,00', '-5'] as $bad) {
    $P = $pluginIsolated(static fn (): array => $pluginArm($bad));
    $check("[P4] the shipped plugin refuses '{$bad}' as not positive", [$P['error'], $P['rows'], $P['sum']],
        [Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT', $standardRemainder->format()), 0, $eight(0)]);
}

$P = $pluginIsolated(static fn (): array => $pluginArm(number_format($standardHalf->getAmount(), $standardRemainder->getCurrency()->getDecimalPlaces(), '.', '')));
$check('[P4] …and books exactly the figure that WAS typed',
    [$P['error'], $P['status'], $P['types'], $P['sum']],
    [
        Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_MSG_REFUNDED_PARTIAL', $standardHalf->format(), $standardPaymentId),
        'completed',
        'partial',
        $eight($standardHalf->getAmount()),
    ]);

$check('[P4] every plugin arm left the fixture payment as it found it',
    [$refundFacts($standardPaymentId)['rows'], $originalStatus($standardPaymentId)], [0, 'completed']);

$check('[P4] the plugin\'s two new refusal strings are translated, not raw keys', array_values(array_filter(
    ['PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT_INVALID', 'PLG_ALFA_PAYMENTS_STANDARD_ERROR_REFUND_AMOUNT_SCALE'],
    static fn (string $key): bool => Text::_($key) === $key,
)), []);

// ── [SA1] the Standard plugin offers a refund only on a payment (bb's finding a) ──
// A refund row stored 'completed', as the demo's refund line #65418 is, is money
// going back, not money to give back: Refund and Partial refund are not offered
// on it. The fixture payment, still completed after a partial refund, offers both.
$SA = $pluginIsolated(static function () use ($app, $standardPaymentId, $standardOrderId, $standardRemainder, $db, $p): array {
    $partial  = PaymentLedger::refundPayment($standardPaymentId, Money::ofMinor(100, $standardRemainder->getCurrency()), ['reason' => 'refund amount suite: [SA1]']);
    $refundId = (int) ($partial['refund_id'] ?? 0);
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET transaction_status = 'completed' WHERE id = " . $refundId)->execute();

    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $order = $model->getItem($standardOrderId);
    $ids   = static fn (object $row): array => array_values(array_intersect(
        array_map(static fn ($action): string => (string) $action->id, ActionRegistry::getPaymentActions(payment: $row, order: $order)),
        ['refund', 'refund_partial'],
    ));

    return [
        'setup'   => [$partial['outcome'] ?? '', PaymentLedger::refundableNow($standardOrderId)->isPositive(), (string) $model->getPaymentData($refundId)?->transaction_status, (string) $model->getPaymentData($standardPaymentId)?->transaction_status],
        'refund'  => $ids($model->getPaymentData($refundId)),
        'payment' => $ids($model->getPaymentData($standardPaymentId)),
    ];
});
$check('[SA1] ★ a completed refund row is offered neither Refund nor Partial refund by the Standard plugin; the completed payment still is (non-vacuous: the order can still give money back)',
    $SA,
    [
        'setup'   => [PaymentLedger::OUTCOME_OK, true, 'completed', 'completed'],
        'refund'  => [],
        'payment' => ['refund', 'refund_partial'],
    ]);

// A payment the bank took back in full stays 'completed' (a chargeback flips
// nothing), so the order's pool alone kept Refund on offer while another payment
// still held money, and every click was refused: the payment's own remainder
// decides too (review finding R4, 2026-09-25).
// A chargeback is booked only by its dispute's decision: staff record the bank's case on the payment by hand, for the
// whole payment, then record that the bank decided it for the customer, which books the chargeback row.
$saOrderId = $makeOrder((int) $shopCurrency->getId(), 150.0);
$SA3 = $pluginIsolated(static function () use ($app, $db, $p, $eight, $saOrderId, $methodId, $shopCurrency, $superId): array {
    $newPayment = static fn (float $amount, string $tag): int => (int) PaymentLedger::create([
        'id_order'           => $saOrderId,
        'payment_type'       => 'payment',
        'transaction_status' => 'completed',
        'amount'             => $amount,
        'id_payment_method'  => $methodId,
        'payment_method'     => 'Refund amount suite ' . $tag,
        'transaction_id'     => 'RAS-SA1-' . $tag . '-' . $saOrderId,
    ]);
    $chargedBack = $newPayment(100.0, 'A');
    $other       = $newPayment(50.0, 'B');
    $staff       = DisputeWriter::staff(user: new User($superId));
    $opened      = DisputeLedger::for(paymentId: $chargedBack, reference: '', writer: $staff)
        ->open()
        ->amount(amount: number_format(100.0, $shopCurrency->getDecimalPlaces(), '.', ''), currency: $shopCurrency->getCode())
        ->save();
    $lost        = DisputeLedger::load(disputeId: $opened->disputeId, writer: $staff)->lost()->save();
    $chargeback  = $db->setQuery(
        "SELECT COUNT(*) AS c, COALESCE(SUM(ABS(amount)), 0) AS s FROM `{$p}alfa_order_payments`
          WHERE id_refunded_payment = {$chargedBack} AND payment_type = 'chargeback' AND transaction_status = 'completed'
            AND id_dispute = " . (int) $opened->disputeId,
    )->loadAssoc() ?: [];

    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $order = $model->getItem($saOrderId);
    $ids   = static fn (object $row): array => array_values(array_intersect(
        array_map(static fn ($action): string => (string) $action->id, ActionRegistry::getPaymentActions(payment: $row, order: $order)),
        ['refund', 'refund_partial'],
    ));

    return [
        'setup'         => [
            [$opened->kind, $lost->kind, (int) ($chargeback['c'] ?? 0), $eight($chargeback['s'] ?? 0)],
            PaymentLedger::refundableRemainder($chargedBack)->isPositive(),
            PaymentLedger::refundableNow($saOrderId)->isPositive(),
            (string) $model->getPaymentData($chargedBack)?->transaction_status,
        ],
        'charged back'  => $ids($model->getPaymentData($chargedBack)),
        'other payment' => $ids($model->getPaymentData($other)),
    ];
});
$check('[SA1] (iii) ★ a payment the bank took back in full is offered neither Refund nor Partial refund while the order still holds money on another payment, which still is (non-vacuous: the order can give money back)',
    $SA3,
    [
        'setup'         => [[DisputeVerdict::WRITTEN, DisputeVerdict::WRITTEN, 1, $eight(100.0)], false, true, 'completed'],
        'charged back'  => [],
        'other payment' => ['refund', 'refund_partial'],
    ]);

// ═══ [X1] nothing left behind ═══════════════════════════════════════════════

$app->loadIdentity(new User(0));
$_SERVER['REQUEST_METHOD'] = 'GET';

// This run's claim rows, for any user or for one (added 2026-09-26, review: a
// census that only knew keys were presented could not tell a claim recorded
// under the wrong user, or a run that committed no claim at all).
$runClaims = static function (?int $userId) use ($db, &$onceClaims): int {
    if ($onceClaims === []) {
        return 0;
    }

    $query = $db->createQuery()
        ->select('COUNT(*)')
        ->from($db->quoteName('#__alfa_action_once'))
        ->whereIn($db->quoteName('key_hash'), array_values(array_unique($onceClaims)), ParameterType::STRING);

    if ($userId !== null) {
        $query->where($db->quoteName('id_user') . ' = :user')
            ->bind(':user', $userId, ParameterType::INTEGER);
    }

    return (int) $db->setQuery(query: $query)->loadResult();
};

// Counted before the teardown removes them: the arms inside a rolled-back
// transaction leave none, the plugin path's included (2026-10-06, PDO-FIX).
$claimsBefore = [$runClaims(null), $runClaims($superId)];

// Also registered as a shutdown function, so exit()/fatal cleans up too; calling
// it here is what lets the census below assert a clean table.
$teardown();

$after = $census();
$destroyed = [];
$leftBehind = [];

foreach ($after as $table => $count) {
    $delta = $count - $before[$table];

    if ($delta < 0) {
        $destroyed[$table] = $delta;
    } elseif ($delta > 0) {
        $leftBehind[$table] = $delta;
    }
}

$check('[X1] the suite destroyed nothing that was there before it', $destroyed, []);
$check('[X1] the suite left nothing behind', $leftBehind, []);
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $created['orders']), []);
$check('[X1] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

// Re-authored 2026-10-06 (PDO-FIX). This pinned that the plugin path had
// COMMITTED its claim, which it did only because the plugin's first log write
// ran CREATE TABLE IF NOT EXISTS inside the arm's transaction (on the PDO
// driver the wrapper's rollback then threw and the suite stopped). A log write
// runs no DDL inside a transaction any more: the plugin path's claim rolls
// back with its arm, as every other arm's does.
$check('[X1] every claim of this run was made inside an arm that rolled back: none was committed before the teardown, under any user or under the Super User',
    $claimsBefore, [0, 0]);
$check('[X1] no one-time key claim of this run is left, under any user (non-vacuous: the arms presented keys)',
    [$onceClaims !== [], $runClaims(null)], [true, 0]);

echo "\nrefund-amount: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

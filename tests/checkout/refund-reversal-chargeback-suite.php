<?php

/**
 * Refund reversals and chargebacks are facts the ledger records, never history it rewrites.
 *
 * Owner ruling w16-refund-reversal-and-chargeback C, with the owner's change: a
 * refund the provider failed or took back, and a chargeback, are recorded as their
 * own immutable rows (types 'reversal' and 'chargeback'); a won dispute is a
 * reversal of the chargeback row. When a reversed refund leaves its payment holding
 * money again, the payment's row is corrected as BOOKKEEPING only: no
 * status_on_completed, no order status move, no customer email. A chargeback is
 * an orthogonal fact and moves no order status either.
 *
 * What is pinned:
 *   [RC1]        the vocabulary and the schema
 *   [RC2]-[RC7]  recordReversal(): the row, the bookkeeping flip, repeats, the
 *                lock, and every refusal
 *   [RC8]-[RC9]  only the verbs write facts; facts, reversed refunds and charged-
 *                back payments keep their money
 *   [RC10]       credit-note figures and the Void & Replace test, net of reversals
 *   [RC11]-[RC17] recordChargeback(): the row, what it takes out of what can be
 *                refunded, recorded whole, never a refund, the won dispute, the
 *                refusals, and the class of both fact types
 *   [RC18]-[RC19] the dashboard, the takings card and analytics
 *   [RC20]-[RC21] the panel's core-owned actions, never dispatched to a plugin
 *   [RC22]-[RC25] the popup's type list, the customer email, and REST
 *   [RC26]       a provider reference is matched whole (w17-refund-dedup-matching B)
 *   [RC27]       a payment the bank took back is never marked refunded by hand
 *   [RC28]       the Standard plugin's Refund says what the ledger booked
 *
 * A chargeback is booked only for a dispute of its payment, and reversed only for
 * the dispute that booked it: each chargeback here names a dispute record the
 * suite writes for its payment.
 *
 * Every row hangs off disposable orders, customers, methods, dispute records and one credit note,
 * all removed by collected id on every exit path (fact rows by raw DELETE, as an
 * order delete removes them), and so are the one-time key claims its action pages
 * made (by user and key hash); it censuses itself. [RC6] runs a second PHP process
 * that holds the order row, so it needs proc_open and the mysqli extension.
 *
 * Run against a real install, as the site user, while no other suite writes:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/refund-reversal-chargeback-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since      1.14.0
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
// Every id this run records is printed on its "fixture ids:" line (added 2026-10-08, FROZEN-STACK).
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;
use Joomla\Event\DispatcherInterface;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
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
$app->createExtensionNamespaceMap();
$app->loadDocument();

define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

// Declared once the component's namespace is mapped: the spy extends a core class, which the autoloader finds only then.
/**
 * Stands in for the booted standard payment plugin and records every row the core
 * asks it about, then lets the real plugin answer. With $offerNothing it adds no
 * action, standing in for a plugin that offers nothing (a disabled one, under PAY-03).
 *
 * The core boots a payment plugin only when it is a PaymentsPlugin (any other
 * instance is refused as the wrong family and never asked), so the spy is one,
 * named as the plugin it stands in for. Every handler and family operation the
 * real plugin has is passed to it, so the core meets the same answers through
 * the spy as without it.
 */
final class RefundReversalChargebackSuitePluginSpy extends PaymentsPlugin
{
    /** @var array<int, array{0: string, 1: int}> [hook, payment row id] per question asked. */
    public array $asked = [];

    public function __construct(private readonly object $inner, private readonly bool $offerNothing = false)
    {
        parent::__construct(['name' => 'standard', 'type' => 'alfa-payments', 'params' => $inner->params ?? '{}']);
    }

    public function onGetActions($event): void
    {
        $this->asked[] = ['onGetActions', (int) ($event->getPayment()->id ?? 0)];

        if (!$this->offerNothing) {
            $this->inner->onGetActions($event);
        }
    }

    public function onExecuteAction($event): void
    {
        $this->asked[] = ['onExecuteAction', (int) ($event->getPayment()->id ?? 0)];
        $this->inner->onExecuteAction($event);
    }

    public function onAdminOrderDelete($event): void
    {
        $this->asked[] = ['onAdminOrderDelete', (int) ($event->getArgument('method')->id ?? 0)];
        $this->inner->onAdminOrderDelete($event);
    }

    public function onCartView($event): void
    {
        $this->inner->onCartView($event);
    }

    public function onCartViewAssets($event): void
    {
        $this->inner->onCartViewAssets($event);
    }

    public function onItemView($event): void
    {
        $this->inner->onItemView($event);
    }

    public function onOrderProcessView($event): void
    {
        $this->inner->onOrderProcessView($event);
    }

    public function onOrderCompleteView($event): void
    {
        $this->inner->onOrderCompleteView($event);
    }

    public function onOrderAfterPlace($event): void
    {
        $this->inner->onOrderAfterPlace($event);
    }

    public function onPaymentCheckup($event): void
    {
        $this->inner->onPaymentCheckup($event);
    }

    public function unbookedProviderRefunds(int $paymentId): array
    {
        return $this->inner->unbookedProviderRefunds($paymentId);
    }

    public function supportsRecurring(): bool
    {
        return $this->inner->supportsRecurring();
    }

    public function supportsOperatorPlacement(): bool
    {
        return $this->inner->supportsOperatorPlacement();
    }

    public function supportsPayAgain(): bool
    {
        return $this->inner->supportsPayAgain();
    }

    public function __call(string $name, array $arguments): mixed
    {
        return $this->inner->{$name}(...$arguments);
    }
}

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// How deep in a transaction the connection is: a run that dies inside a ledger
// write must not have its teardown rolled back with it.
$transactionDepth = (static function () use ($db): \Closure {
    $property = new \ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'transactionDepth');

    return static fn (): int => (int) $property->getValue($db);
})();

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
    echo "  SKIP {$label}: {$why}\n";
};

/** A call into what the unchanged ledger lacks prints red instead of stopping the suite. */
$attempt = static function (\Closure $f): mixed {
    try {
        return $f();
    } catch (\Throwable $e) {
        return ['threw' => get_class($e) . ': ' . $e->getMessage()];
    }
};

echo "Refund reversals and chargebacks\n", str_repeat('=', 70), "\n\n";

// ── census: what the gate counts, plus what this suite writes ───────────────
$tables = [
    'alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments',
    'alfa_order_shipment_items', 'alfa_order_cart_rule', 'alfa_order_activity_log', 'alfa_user_info',
    'alfa_inventory_operations', 'alfa_notifications', 'alfa_customer_credit_transactions',
    'alfa_payments', 'alfa_documents', 'alfa_document_items', 'users', 'user_usergroup_map',
    // The dispute records the chargebacks are booked for.
    'alfa_order_disputes',
];

// The Standard plugin's log table: [RC28] refunds through the plugin, which logs.
foreach (['alfa_payments_en_gb', 'alfa_payments_el_gr', 'alfa_customer_credit_accounts', 'alfa_payments_standard_logs'] as $optional) {
    if ((string) $db->setQuery("SHOW TABLES LIKE '{$p}{$optional}'")->loadResult() !== '') {
        $tables[] = $optional;
    }
}

$census = static function () use ($db, $p, $tables): array {
    $counts = [];

    foreach ($tables as $table) {
        // The run's own Super User and its rows are not counted (BackgroundTables::rows()): it is made after the
        // first count and taken away when the run ends.
        $counts[$table] = BackgroundTables::rows(db: $db, table: $p . $table, prefix: $p);
    }

    return $counts;
};

$before = $census();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

// ── what the fixtures need ─────────────────────────────────────────────────
$shopCurrency = Currency::getDefault();
// The customer the fixture orders are placed for, and whose total [RC19] reads: an account of this run alone, made
// once the teardown is registered (below), never an account of the shop's.
$memberId     = 0;
$superId      = OwnShop::superUser($db, 'refund-reversal-chargeback');
$super  = new User($superId);
// The orders' line is a product of the run's own (OwnProduct, made below once the teardown is registered): a copy of
// the catalogue presence of the shop's first published, priced product that tracks no stock. The shop's product is
// only read.
$shopItemId = (int) $db->setQuery(
    "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1
       AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id) ORDER BY i.id",
)->loadResult();
$itemId = 0;

// Two quiet statuses: nothing notifies, issues, grants or requires payment.
$quiet = array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_orders_statuses`
      WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
        AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
        AND grants_downloads = 0 AND requires_paid = 0
      ORDER BY id ASC",
    0,
    2,
)->loadColumn() ?: []);
$statusQA = $quiet[0] ?? 0;
$statusQB = $quiet[1] ?? 0;

// A published standard method that maps no order status: shared demo configuration, never written.
$methodPlain = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_payments`
      WHERE state = 1 AND type = 'standard'
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.status_on_refunded')), '') IN ('', '0', 'null')
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.status_on_completed')), '') IN ('', '0', 'null')
      ORDER BY id ASC",
)->loadResult();

$foreignCurrencyId = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_currencies` WHERE state = 1 AND number <> " . (int) $shopCurrency->getNumber() . ' ORDER BY id ASC',
    0,
    1,
)->loadResult();

$config = $app->getConfig();
$run    = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

$languageTables = array_values(array_filter(
    ['alfa_payments_en_gb', 'alfa_payments_el_gr'],
    static fn (string $table): bool => (string) $db->setQuery("SHOW TABLES LIKE '{$p}{$table}'")->loadResult() !== '',
));

// ── teardown, registered before the first fixture row ───────────────────────
$owned        = ['orders' => [], 'methods' => [], 'users' => [], 'userinfo' => [], 'documents' => [], 'once' => []];
$torn         = false;
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();

$teardown = static function () use ($since, &$db, &$p, &$owned, &$userInfoMark, &$torn, $transactionDepth, $languageTables): void {
    if ($torn) {
        return;
    }

    try {
        for ($guard = 0; $guard < 8 && $transactionDepth() > 0; $guard++) {
            echo '  teardown: a transaction was left open at depth ', $transactionDepth(), ", rolling it back\n";
            $db->transactionRollback(true);
        }
    } catch (\Throwable $e) {
        echo '  teardown: rollback: ', $e->getMessage(), "\n";
    }

    $run = static function (string $sql) use ($db): void {
        try {
            $db->setQuery($sql)->execute();
        } catch (\Throwable $e) {
            echo '  teardown: ', $e->getMessage(), "\n";
        }
    };

    $orders = array_values(array_unique(array_filter(array_map('intval', $owned['orders']))));

    if ($orders !== []) {
        $list = implode(',', $orders);

        // The notices the ledger raised for this run's rows, and the order-keyed ones.
        try {
            $keys = [];

            foreach ($db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order IN ({$list})")->loadColumn() ?: [] as $rowId) {
                foreach (['payments.refund.reversed.', 'payments.chargeback.', 'payments.chargeback.reversed.', 'payments.refund.unreconciled.'] as $prefix) {
                    $keys[] = $db->quote($prefix . (int) $rowId);
                }
            }

            foreach ($orders as $orderId) {
                $keys[] = $db->quote('order:' . $orderId);
            }

            $run("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', $keys) . ')');
        } catch (\Throwable $e) {
            echo '  teardown: notifications: ', $e->getMessage(), "\n";
        }

        // 2026-10-15 (P2-59): and every notice that links to this run's orders, by the exact link to each:
        // a notice kind not named above, or one about a payment row already removed, is never left behind
        // pointing at an order that is gone (tests/harness/OrderNotifications.php).
        try {
            OrderNotifications::forget(db: $db, orderIds: $orders);
        } catch (\Throwable $e) {
            echo '  teardown: notifications by order link: ', $e->getMessage(), "\n";
        }

        $addresses = [];

        try {
            $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
                "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
                 UNION
                 SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
            )->loadColumn() ?: [])));
        } catch (\Throwable $e) {
            echo '  teardown: addresses: ', $e->getMessage(), "\n";
        }

        // Fact rows included, by raw DELETE: PaymentLedger::delete() refuses them. The dispute
        // records go the same way, as an order's delete removes its decided disputes.
        foreach (['alfa_order_disputes', 'alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments',
            'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
            $run("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})");
        }

        // The work the orders' changes owed after their commit, with the orders.
        $run("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})");
        $run("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})");
        $run("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})");

        // The Standard plugin's own log rows ([RC28]).
        try {
            if ((string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult() !== '') {
                $run("DELETE FROM `{$p}alfa_payments_standard_logs` WHERE id_order IN ({$list})");
            }
        } catch (\Throwable $e) {
            echo '  teardown: standard logs: ', $e->getMessage(), "\n";
        }

        $addresses = array_values(array_filter($addresses, static fn (int $id): bool => $id > $userInfoMark));

        if ($addresses !== []) {
            $run("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')');
        }
    }

    foreach ($owned['documents'] as $documentId) {
        $run("DELETE FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $documentId);
        $run("DELETE FROM `{$p}alfa_documents` WHERE id = " . (int) $documentId);
    }

    // The run's product, after the orders and the document that named it: its rows, its stock ledger and its
    // location, by their ids.
    try {
        OwnProduct::cleanup(db: $db);
    } catch (\Throwable $e) {
        echo '  teardown: the run\'s product: ', $e->getMessage(), "\n";
    }

    foreach ($owned['users'] as $userId) {
        $run("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . (int) $userId);
        $run("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = " . (int) $userId);
        $run("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = " . (int) $userId);
        $run("DELETE FROM `{$p}users` WHERE id = " . (int) $userId);
    }

    foreach ($owned['userinfo'] as $infoId) {
        $run("DELETE FROM `{$p}alfa_user_info` WHERE id = " . (int) $infoId);
    }

    // The disposable methods: names first, then the base rows.
    foreach ($owned['methods'] as $methodId) {
        foreach ($languageTables as $names) {
            $run("DELETE FROM `{$p}{$names}` WHERE id_payment = " . (int) $methodId);
        }

        $run("DELETE FROM `{$p}alfa_payments` WHERE id = " . (int) $methodId);
    }

    // The one-time keys this run's action pages claimed, by user and key hash
    // (added 2026-09-26: a used key is a committed claim row).
    foreach ($owned['once'] as [$userId, $hash]) {
        try {
            $query = $db->createQuery()
                ->delete($db->quoteName('#__alfa_action_once'))
                ->where($db->quoteName('id_user') . ' = :user')
                ->where($db->quoteName('key_hash') . ' = :hash')
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':hash', $hash);
            $db->setQuery(query: $query)->execute();
        } catch (\Throwable $e) {
            echo '  teardown: one-time keys: ', $e->getMessage(), "\n";
        }
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);

    $torn = true;
};

register_shutdown_function($teardown);

// The customer of the fixture orders: a registered account of this run alone, no password, so it cannot sign in.
// Recorded with the run's users before anything is written for it, so the teardown removes its wallet rows, credit
// account, group link and the account itself, by its id, after the orders that name it.
$memberRow = (object) [
    'name'         => 'Ledger RC Member ' . $run,
    'username'     => 'ledger.rc.member.' . strtolower($run),
    'email'        => 'ledger.rc.member.' . strtolower($run) . '@example.test',
    'password'     => '',
    'block'        => 0,
    'sendEmail'    => 0,
    'registerDate' => Factory::getDate()->toSql(),
    'params'       => '{}',
];
$db->insertObject('#__users', $memberRow, 'id');
$memberId = (int) ($memberRow->id ?? 0);

if ($memberId > 0) {
    $owned['users'][] = FixtureIds::id('users', $memberId);
    $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$memberId}, 2)")->execute();
}

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rrc' . bin2hex(random_bytes(4))) : 0;

$fixturesReady = $memberId > 0 && $superId > 0 && $itemId > 0 && $statusQA > 0 && $statusQB > 0
    && $statusQA !== $statusQB && $methodPlain > 0 && $foreignCurrencyId > 0;

if (!$fixturesReady) {
    echo "  FAIL [RC0] fixtures: this install cannot host the suite\n";
    echo '    got  ', json_encode([
        'member' => $memberId, 'super' => $superId, 'item' => $itemId, 'quiet' => $quiet,
        'standard_method_without_status_maps' => $methodPlain, 'foreign_currency' => $foreignCurrencyId,
    ]), "\n";
    $teardown();

    echo "\nrefund-reversal-chargeback: 0 passed, 1 failed\n";

    exit(1);
}

// ═══ fixtures ═══════════════════════════════════════════════════════════════
/** A disposable, unpublished standard method, its name in every language table. */
$newMethod = static function (string $tag, array $params) use ($db, $run, $languageTables, &$owned): int {
    $method = (object) [
        'type'            => 'standard',
        'color'           => '',
        'bg_color'        => '',
        'params'          => json_encode($params),
        'show_on_product' => 0,
        'ordering'        => 0,
        'created_by'      => 0,
        'modified_by'     => 0,
        // Unpublished: no checkout ever offers a fixture method.
        'state'           => 0,
    ];
    $db->insertObject('#__alfa_payments', $method, 'id');
    $owned['methods'][] = FixtureIds::id('alfa_payments', (int) $method->id);

    foreach ($languageTables as $table) {
        $name = (object) ['id_payment' => (int) $method->id, 'name' => "Ledger RC {$tag} {$run}", 'description' => ''];
        $db->insertObject('#__' . $table, $name);
    }

    return (int) $method->id;
};

$methodMapped = $newMethod('mapped', ['status_on_refunded' => $statusQA, 'status_on_completed' => $statusQB]);
$methodRetype = $newMethod('retype', []);

/** A disposable order of the member, in the shop currency. */
$newOrder = static function (string $tag, int $methodId, int $status, float $total = 100.0, int $userId = 0) use ($memberId, $shopCurrency, $itemId, $run, &$owned): int {
    $made = OrderCreator::create(draft: ($methodId > 0 ? ['id_payment_method' => $methodId] : []) + [
        'id_user'           => $userId > 0 ? $userId : $memberId,
        'customer_is_guest' => 0,
        'customer_name'     => 'Ledger RC ' . $tag,
        'customer_email'    => 'ledger.rc.' . strtolower($tag) . '@example.test',
        'id_currency'       => (int) $shopCurrency->getId(),
        'conversion_rate'   => 1.0,
        'id_order_status'   => $status,
        'source'            => 'backend',
        'created_by'        => 0,
        'actor_name'        => 'refund-reversal-chargeback-suite ' . $run,
        'deduct_stock'      => false,
        'lines'             => [[
            'id_item'             => $itemId,
            'quantity'            => 1,
            'total_price_tax_excl' => $total,
            'total_price_tax_incl' => $total,
        ]],
    ]);
    $owned['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

    return (int) $made->orderId;
};

$pay = static fn (int $orderId, float $amount, int $methodId, string $status = 'completed', string $reference = ''): int => (int) PaymentLedger::create(
    // A method-less row names itself: the name column has no default.
    ($methodId > 0 ? [] : ['payment_method' => 'Ledger RC manual ' . $run]) + [
        'id_order'           => $orderId,
        'payment_type'       => 'payment',
        'transaction_status' => $status,
        'amount'             => $amount,
        'id_payment_method'  => $methodId,
        'transaction_id'     => $reference,
        'note'               => 'RC' . $run,
    ],
);
$money  = static fn (float $amount): Money => Money::of($amount, $shopCurrency);
$minor  = static fn (Money|array $m): mixed => $m instanceof Money ? $m->getMinorUnits() : $m;
$raw    = static fn (int $id): ?array => $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id = " . $id)->loadAssoc() ?: null;
$status = static fn (int $orderId): int => (int) $db->setQuery("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = " . $orderId)->loadResult();
$mark   = static fn (int $orderId): int => (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $orderId)->loadResult();
$eventsAfter = static fn (int $orderId, int $after): array => array_map('strval', $db->setQuery(
    "SELECT event FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND id > {$after} ORDER BY id",
)->loadColumn() ?: []);
$activityOf = static fn (int $orderId, string $event): array => $db->setQuery(
    "SELECT entity_id, context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = " . $db->quote($event) . ' ORDER BY id',
)->loadAssocList() ?: [];
$notice = static fn (string $key): ?array => $db->setQuery(
    "SELECT severity, url FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key),
)->loadAssoc() ?: null;
$factsOf = static function (int $orderId): array {
    $f = OrderFacts::forOrder($orderId);

    return [
        'refunded_real'  => $f->refunded_real,
        'returned_real'  => $f->returned_real,
        'charged_back'   => $f->charged_back ?? null,
        'still_held'     => $f->still_held,
        'balance'        => $f->balance,
        'is_paid'        => $f->is_paid,
        'payment_status' => $f->payment_status,
        'overpaid'       => $f->overpaid,
    ];
};
$outcome  = static fn (mixed $result): mixed => \is_array($result) && isset($result['outcome']) ? $result['outcome'] : $result;
$rowIdOf  = static fn (mixed $result): int => \is_array($result) ? (int) ($result['row_id'] ?? 0) : 0;
/** Reversal rows naming a target; -1 when the column does not exist yet. */
$reversalRows = static function (int $targetId) use ($attempt, $db, $p): int {
    $count = $attempt(static fn (): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE payment_type = 'reversal' AND id_reversed_payment = " . $targetId,
    )->loadResult());

    return \is_int($count) ? $count : -1;
};
$rowsCarrying = static fn (string $reference): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE BINARY transaction_id = " . $db->quote($reference),
)->loadResult();

/**
 * The dispute record of a payment, one a payment, decided lost and made by hand: the ledger books a chargeback only
 * for a dispute that names its payment, and reverses one only for the dispute that booked it. Written raw, as a
 * fixture: the disputes ledger's own save would also queue mails, reminders and outbound events this suite does not
 * own, and the verbs under test read only which payment the record names.
 */
$disputes  = [];
$disputeOf = static function (int $paymentId) use ($db, $p, $run, $shopCurrency, &$disputes): int {
    if (isset($disputes[$paymentId])) {
        return $disputes[$paymentId];
    }

    $payment = $db->setQuery(
        "SELECT op.id_order, op.amount, op.payment_method_type, o.id_currency, o.currency_scale
           FROM `{$p}alfa_order_payments` op JOIN `{$p}alfa_orders` o ON o.id = op.id_order
          WHERE op.id = " . $paymentId,
    )->loadObject();

    if ($payment === null) {
        return 0;
    }

    $now    = Factory::getDate('now', 'UTC')->toSql();
    $record = (object) [
        'id_order'            => (int) $payment->id_order,
        'id_payment'          => $paymentId,
        'payment_method_type' => (string) $payment->payment_method_type,
        'source'              => 'staff',
        'joined'              => 0,
        'state'               => 'lost',
        'outcome'             => 'lost',
        'stage'               => 1,
        'id_currency'         => (int) $payment->id_currency,
        'currency_scale'      => $payment->currency_scale === null ? $shopCurrency->getDecimalPlaces() : (int) $payment->currency_scale,
        'amount'              => (string) $payment->amount,
        'stated_amount'       => (string) $payment->amount,
        'stated_currency'     => (string) $shopCurrency->getCode(),
        'reason_code'         => 'other',
        'note'                => 'RC' . $run,
        'decided_at'          => $now,
        'created'             => $now,
        'created_by'          => 0,
        'modified'            => $now,
        'modified_by'         => 0,
    ];
    $db->insertObject('#__alfa_order_disputes', $record, 'id');

    return $disputes[$paymentId] = (int) FixtureIds::id('alfa_order_disputes', (int) $record->id);
};

$orderModel = static function () use ($app, $super): object {
    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $model->setCurrentUser($super);

    return $model;
};

// A disposable customer with a wallet, for the wallet rows the verbs must refuse.
$walletUser = (object) [
    'name'         => 'Ledger RC Wallet ' . $run,
    'username'     => 'ledger.rc.wallet.' . strtolower($run),
    'email'        => 'ledger.rc.wallet.' . strtolower($run) . '@example.test',
    'password'     => '',
    'block'        => 0,
    'sendEmail'    => 0,
    'registerDate' => Factory::getDate()->toSql(),
    'params'       => '{}',
];
$db->insertObject('#__users', $walletUser, 'id');
$owned['users'][] = FixtureIds::id('users', (int) $walletUser->id);
$walletInfo = (object) ['id_user' => (int) $walletUser->id, 'name' => $walletUser->name, 'email' => $walletUser->email];
$db->insertObject('#__alfa_user_info', $walletInfo, 'id');
$owned['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $walletInfo->id);

CustomerCreditLedger::credit(userId: (int) $walletUser->id, amount: 30.00, note: 'refund-reversal-chargeback-suite: funds ' . $run);
$orderW = $newOrder('W', 0, $statusQB, 100.0, (int) $walletUser->id);
CustomerCreditLedger::spendOnOrder($db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderW}")->loadObject(), 20.00);
$spendW  = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderW} AND payment_method_type = 'credit' AND payment_type = 'payment' ORDER BY id DESC",
    0,
    1,
)->loadResult();
$refundW = (int) (PaymentLedger::refundPayment($spendW, $money(5.0), ['reason' => 'RC' . $run . ' wallet'])['refund_id'] ?? 0);

// ═══ [RC0] / [RC1] ══════════════════════════════════════════════════════════
$mappedParams = json_decode((string) $db->setQuery("SELECT params FROM `{$p}alfa_payments` WHERE id = {$methodMapped}")->loadResult(), true);
$plainParams  = json_decode((string) $db->setQuery("SELECT params FROM `{$p}alfa_payments` WHERE id = {$methodPlain}")->loadResult(), true) ?: [];

$check('[RC0] fixtures: two different quiet statuses, the mapped method maps both, the plain one neither; a wallet spend and its refund exist',
    [
        $statusQA !== $statusQB,
        [(int) ($mappedParams['status_on_refunded'] ?? 0), (int) ($mappedParams['status_on_completed'] ?? 0)],
        [(int) ($plainParams['status_on_refunded'] ?? 0), (int) ($plainParams['status_on_completed'] ?? 0)],
        [$spendW > 0, $refundW > 0, (string) ($raw($refundW)['payment_method_type'] ?? '')],
    ],
    [true, [$statusQA, $statusQB], [0, 0], [true, true, 'credit']]);

$constant = static fn (string $class, string $name): mixed => \defined($class . '::' . $name) ? \constant($class . '::' . $name) : null;
$typeEnum = (string) ($db->setQuery("SHOW COLUMNS FROM `{$p}alfa_order_payments` LIKE 'payment_type'")->loadAssoc()['Type'] ?? '');

$check('[RC1] ★ the vocabulary: two fact types, the outcomes, the type lists, the plugin mirrors, the enum, the reversal link and its key',
    [
        'ledger'  => [$constant(PaymentLedger::class, 'TYPE_REVERSAL'), $constant(PaymentLedger::class, 'TYPE_CHARGEBACK'), $constant(PaymentLedger::class, 'FACT_TYPES')],
        'outcome' => [$constant(PaymentLedger::class, 'OUTCOME_RECORDED'), $constant(PaymentLedger::class, 'OUTCOME_REFUSED')],
        'lists'   => [PaymentLedger::allTypes(), $attempt(static fn () => PaymentLedger::recordableTypes())],
        'plugin'  => [$constant(PaymentsPlugin::class, 'TYPE_REVERSAL'), $constant(PaymentsPlugin::class, 'TYPE_CHARGEBACK'), $constant(PaymentsPlugin::class, 'OUTCOME_RECORDED'), $constant(PaymentsPlugin::class, 'OUTCOME_REFUSED')],
        'enum'    => [str_contains($typeEnum, "'reversal'"), str_contains($typeEnum, "'chargeback'")],
        'column'  => (string) $db->setQuery("SHOW COLUMNS FROM `{$p}alfa_order_payments` LIKE 'id_reversed_payment'")->loadResult(),
        'key'     => (string) ($db->setQuery("SHOW INDEX FROM `{$p}alfa_order_payments` WHERE Key_name = 'idx_id_reversed_payment'")->loadAssoc()['Column_name'] ?? ''),
    ],
    [
        'ledger'  => ['reversal', 'chargeback', ['reversal', 'chargeback']],
        'outcome' => ['recorded', 'refused'],
        'lists'   => [['payment', 'refund', 'authorization', 'reversal', 'chargeback'], ['payment', 'refund', 'authorization']],
        'plugin'  => ['reversal', 'chargeback', 'recorded', 'refused'],
        'enum'    => [true, true],
        'column'  => 'id_reversed_payment',
        'key'     => 'id_reversed_payment',
    ]);

// ═══ [RC2] a partial refund reversal ═══════════════════════════════════════
echo "recordReversal()\n";

$order2  = $newOrder('O2', $methodPlain, $statusQB);
$paid2   = $pay($order2, 100.0, $methodPlain);
$refund2 = (int) (PaymentLedger::refundPayment($paid2, $money(30.0), ['transaction_id' => 're_RC2_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$refund2Before = $raw($refund2);
$rc2 = $attempt(static fn () => PaymentLedger::recordReversal($refund2, null, ['transaction_id' => 're_RC2_' . $run, 'reason' => 'RC2']));
$rv2 = $raw($rowIdOf($rc2));

$check('[RC2] ★ a partial reversal is recorded as its own row: reversal, completed, 30,00, naming the refund, no payment link, no document, the refund\'s class, name and method, the reason as its note, processed',
    [
        'result' => \is_array($rc2) ? [$rc2['outcome'] ?? null, $rc2['amount'] ?? null, $rc2['reopened'] ?? null] : $rc2,
        'row'    => $rv2 === null ? null : [
            $rv2['payment_type'], $rv2['transaction_status'], $minor($money((float) $rv2['amount'])),
            (int) $rv2['id_reversed_payment'], $rv2['id_refunded_payment'], $rv2['id_document'],
            [$rv2['payment_method_type'], $rv2['payment_method'], (int) $rv2['id_payment_method']],
            $rv2['note'], $rv2['processed_at'] !== null,
        ],
    ],
    [
        'result' => ['recorded', 30.0, false],
        'row'    => [
            'reversal', 'completed', 3000, $refund2, null, null,
            [(string) $refund2Before['payment_method_type'], (string) $refund2Before['payment_method'], (int) $refund2Before['id_payment_method']],
            'RC2', true,
        ],
    ]);
$check('[RC2] ★ the refund row is byte-identical to its capture: nothing of the original history is rewritten', $raw($refund2) === $refund2Before, true);
$check('[RC2] ★ the figures count the refund net of its reversal: the payment holds all its money again',
    [
        (string) ($raw($paid2)['transaction_status'] ?? ''),
        $minor(PaymentLedger::refundableRemainder($paid2)),
        $minor(PaymentLedger::refundableNow($order2)),
        $minor(PaymentLedger::refundedTotal($order2)),
        $factsOf($order2),
    ],
    [
        'completed', 10000, 10000, 0,
        ['refunded_real' => 0.0, 'returned_real' => 0.0, 'charged_back' => 0.0, 'still_held' => 100.0, 'balance' => 0.0, 'is_paid' => true, 'payment_status' => 'paid', 'overpaid' => false],
    ]);
$check('[RC2] its timeline entry names the new row, and the admin notice links the order through the edit task',
    [
        array_map(static fn (array $a): int => (int) $a['entity_id'], $activityOf($order2, 'payment.refund_reversed')),
        $notice('payments.refund.reversed.' . $rowIdOf($rc2)),
    ],
    [
        [$rowIdOf($rc2)],
        ['severity' => 'danger', 'url' => 'index.php?option=com_alfa&task=order.edit&id=' . $order2],
    ]);

// ═══ [RC3] THE BOOKKEEPING FLIP ═════════════════════════════════════════════
$order3 = $newOrder('O3', $methodMapped, $statusQB);
$paid3  = $pay($order3, 100.0, $methodMapped);
$full3  = PaymentLedger::refundPayment($paid3, null, ['transaction_id' => 're_RC3_' . $run, 'gateway_moved' => true]);
$paymentAfterRefund3 = (string) ($raw($paid3)['transaction_status'] ?? '');
$statusAfterRefund3  = $status($order3);
$changed3 = \count(array_filter($eventsAfter($order3, 0), static fn (string $e): bool => $e === 'order.status_changed'));
$mark3  = $mark($order3);
$rc3    = $attempt(static fn () => PaymentLedger::recordReversal((int) ($full3['refund_id'] ?? 0), null, ['transaction_id' => 'rv_RC3_' . $run]));
$after3 = $eventsAfter($order3, $mark3);
$edited3 = array_values(array_filter($activityOf($order3, 'payment.edited'), static fn (array $a): bool => (int) $a['entity_id'] === $paid3));
$lastEdit3 = $edited3 === [] ? null : json_decode((string) end($edited3)['context'], true);
sort($after3);

$check('[RC3] non-vacuous: the full refund flipped the payment and the mapped method moved the order to QA, once',
    [$full3['outcome'] ?? null, $paymentAfterRefund3, $statusAfterRefund3, $changed3],
    [PaymentLedger::OUTCOME_OK, 'refunded', $statusQA, 1]);
$check('[RC3] ★★ the owner\'s bookkeeping flip: the reversal reopens the payment, the order stays in QA, no status change, and the only entries are the reversal and the payment\'s own edit',
    [
        'result'   => \is_array($rc3) ? [$rc3['outcome'] ?? null, $rc3['reopened'] ?? null] : $rc3,
        'payment'  => (string) ($raw($paid3)['transaction_status'] ?? ''),
        'order'    => $status($order3),
        'activity' => $after3,
        'edit'     => $lastEdit3,
        'facts'    => $factsOf($order3)['payment_status'],
    ],
    [
        'result'   => ['recorded', true],
        'payment'  => 'completed',
        'order'    => $statusQA,
        'activity' => ['payment.edited', 'payment.refund_reversed'],
        'edit'     => ['transaction_status' => ['from' => 'refunded', 'to' => 'completed']],
        'facts'    => 'paid',
    ]);

// ═══ [RC4] a partial reversal of a full refund ══════════════════════════════
$order4  = $newOrder('O4', $methodPlain, $statusQB);
$paid4   = $pay($order4, 100.0, $methodPlain);
$full4   = PaymentLedger::refundPayment($paid4, null, ['transaction_id' => 're_RC4_' . $run, 'gateway_moved' => true]);
$refund4 = (int) ($full4['refund_id'] ?? 0);
$rc4     = $attempt(static fn () => PaymentLedger::recordReversal($refund4, $money(40.0), ['transaction_id' => 'rv_RC4_' . $run]));
$reopened4 = [(string) ($raw($paid4)['transaction_status'] ?? ''), $minor(PaymentLedger::refundableRemainder($paid4)), $factsOf($order4)];
$again4  = PaymentLedger::refundPayment($paid4, null, ['transaction_id' => 're_RC4b_' . $run, 'gateway_moved' => true]);

$check('[RC4] ★ a partial reversal of a full refund reopens the payment with the reversed part refundable',
    [$outcome($rc4), $rc4['reopened'] ?? null, $reopened4[0], $reopened4[1], [$reopened4[2]['returned_real'], $reopened4[2]['still_held'], $reopened4[2]['payment_status']]],
    ['recorded', true, 'completed', 4000, [60.0, 40.0, 'partially_refunded']]);
$check('[RC4] ★ refunding that part again is a full refund once more: the payment flips, the order holds nothing, 100,00 refunded net',
    [
        [$again4['outcome'] ?? null, $again4['amount'] ?? null, (string) ($raw((int) ($again4['refund_id'] ?? 0))['refund_type'] ?? '')],
        (string) ($raw($paid4)['transaction_status'] ?? ''),
        [$factsOf($order4)['still_held'], $factsOf($order4)['payment_status']],
        $minor(PaymentLedger::refundedTotal($order4)),
    ],
    [[PaymentLedger::OUTCOME_OK, 40.0, 'full'], 'refunded', [0.0, 'refunded'], 10000]);

// ═══ [RC5] one event, one row ═══════════════════════════════════════════════
$repeat2 = $attempt(static fn () => PaymentLedger::recordReversal($refund2, null, ['transaction_id' => 're_RC2_' . $run, 'reason' => 'RC2']));
$rv4b    = $attempt(static fn () => PaymentLedger::recordReversal($refund4, $money(60.0), ['transaction_id' => 'rv2_RC4_' . $run]));
$rv4c    = $attempt(static fn () => PaymentLedger::recordReversal($refund4, null, ['transaction_id' => 'rv3_RC4_' . $run]));

$check('[RC5] ★ a repeat of the same event is a duplicate that writes nothing and names the row already recorded; a new reference for the rest is recorded; after that nothing is left',
    [
        $outcome($repeat2), $rowIdOf($repeat2), str_contains((string) ($repeat2['reason'] ?? ''), '#' . $rowIdOf($rc2)), $reversalRows($refund2),
        $outcome($rv4b), $outcome($rv4c), $reversalRows($refund4),
    ],
    ['duplicate', 0, true, 1, 'recorded', 'nothing_left', 2]);

// ═══ [RC6] concurrency: the decision is made under the order lock ═══════════
$childCode = <<<'CHILD'
$in = json_decode(stream_get_contents(STDIN), true);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $m = new mysqli($in['host'], $in['user'], $in['password'], $in['db']);
    $m->set_charset('utf8mb4');
    $m->query('SET SESSION innodb_lock_wait_timeout = 20');
    $m->begin_transaction();
    foreach ($in['statements'] as $sql) {
        $m->query($sql);
    }
    echo 'LOCKED ', $m->insert_id, "\n";
    fflush(STDOUT);
    sleep(3);
    $m->commit();
    echo "COMMITTED\n";
} catch (Throwable $e) {
    echo 'CHILD ERROR ', $e->getMessage(), "\n";
}
CHILD;

/**
 * Make one call while another process holds an order row and runs statements.
 *
 * @param int           $orderId    The order the other process holds.
 * @param array<string> $statements Run after the lock, before the commit.
 * @param \Closure      $call       fn(): mixed, the call under test.
 *
 * @return array{line:string,rest:string,result:mixed,waited:float}
 */
$whileAnotherBooks = static function (int $orderId, array $statements, \Closure $call) use ($childCode, $config, $p): array {
    $line   = '';
    $rest   = '';
    $result = null;
    $waited = 0.0;

    $child = proc_open(
        [PHP_BINARY, '-r', $childCode],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );

    if (!\is_resource($child)) {
        return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
    }

    fwrite($pipes[0], (string) json_encode([
        'host'       => (string) $config->get('host'),
        'user'       => (string) $config->get('user'),
        'password'   => (string) $config->get('password'),
        'db'         => (string) $config->get('db'),
        'statements' => array_merge(["SELECT id FROM `{$p}alfa_orders` WHERE id = {$orderId} FOR UPDATE"], $statements),
    ]));
    fclose($pipes[0]);

    stream_set_timeout($pipes[1], 15);
    $line = trim((string) fgets($pipes[1]));

    if (str_starts_with($line, 'LOCKED ')) {
        $started = microtime(true);
        $result  = $call();
        $waited  = microtime(true) - $started;
    }

    $rest = trim((string) stream_get_contents($pipes[1]) . ' ' . (string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($child);

    return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
};

/** A reversal row as another writer would insert it: raw SQL, no ledger. */
$reversalInsert = static function (int $targetId, float $amount, string $reference) use ($db, $p): string {
    $target = $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id = " . $targetId)->loadObject();
    $now    = Factory::getDate('now', 'UTC')->toSql();

    return "INSERT INTO `{$p}alfa_order_payments`
        (id_order, id_currency, currency_scale, amount, id_payment_method, payment_method, payment_method_type,
         id_reversed_payment, payment_type, transaction_status, transaction_id, note, added, processed_at)
        VALUES (" . implode(',', [
            (int) $target->id_order,
            (int) $target->id_currency,
            ($target->currency_scale ?? null) === null ? 'NULL' : (int) $target->currency_scale,
            $db->quote(sprintf('%.8F', $amount)),
            (int) $target->id_payment_method,
            $db->quote((string) $target->payment_method),
            $db->quote((string) $target->payment_method_type),
            $targetId,
            $db->quote('reversal'),
            $db->quote('completed'),
            $db->quote($reference),
            $db->quote('refund-reversal-chargeback-suite concurrent writer'),
            $db->quote($now),
            $db->quote($now),
        ]) . ')';
};

$order6  = $newOrder('O6', $methodPlain, $statusQB, 200.0);
$order6b = $newOrder('O6b', $methodPlain, $statusQB, 100.0);
$paid6   = $pay($order6, 100.0, $methodPlain);
$refund6 = (int) (PaymentLedger::refundPayment($paid6, $money(50.0), ['transaction_id' => 're_RC6_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$refX = 'rv_RC6X_' . $run;
$refY = 'rv_RC6Y_' . $run;
$refZ = 'rv_RC6Z_' . $run;

$d6a = $whileAnotherBooks($order6, [$reversalInsert($refund6, 10.0, $refX)], static fn () => $attempt(static fn () => PaymentLedger::recordReversal($refund6, null, ['transaction_id' => $refX])));
$check('[RC6] (a) ★ a concurrent booking of the same reversal is seen under the lock: the waiting call answers duplicate and one row carries the reference',
    [str_starts_with($d6a['line'], 'LOCKED '), str_contains($d6a['rest'], 'COMMITTED'), $d6a['waited'] >= 2.0, $outcome($d6a['result']), $rowsCarrying($refX)],
    [true, true, true, 'duplicate', 1]);

$d6b = $whileAnotherBooks($order6, [$reversalInsert($refund6, 40.0, $refY)], static fn () => $attempt(static fn () => PaymentLedger::recordReversal($refund6, null, ['transaction_id' => $refZ])));
$check('[RC6] (b) ★ another writer reversing the whole remainder meanwhile leaves the waiting call nothing',
    [str_starts_with($d6b['line'], 'LOCKED '), $d6b['waited'] >= 2.0, $outcome($d6b['result']), $rowsCarrying($refZ)],
    [true, true, 'nothing_left', 0]);

$unlinked6 = static fn (float $amount, string $tag): int => (int) PaymentLedger::create([
    'id_order'           => $order6,
    'payment_type'       => 'refund',
    'transaction_status' => 'refunded',
    'amount'             => $amount,
    'id_payment_method'  => $methodPlain,
    'refund_reason'      => 'RC' . $run . ' ' . $tag,
]);
$u6  = $unlinked6(5.0, 'U');
$refW = 'rv_RC6W_' . $run;
$d6c = $whileAnotherBooks($order6, ["UPDATE `{$p}alfa_order_payments` SET id_order = {$order6b} WHERE id = {$u6}"], static fn () => $attempt(static fn () => PaymentLedger::recordReversal($u6, null, ['transaction_id' => $refW])));
$check('[RC6] (c) a refund moved to another order while the verb waited is answered failed, and nothing is written',
    [$u6 > 0, $d6c['waited'] >= 2.0, $outcome($d6c['result']), str_contains((string) ($d6c['result']['reason'] ?? ''), 'moved or vanished'), $rowsCarrying($refW)],
    [true, true, 'failed', true, 0]);

$u62  = $unlinked6(5.0, 'U2');
$refW2 = 'rv_RC6W2_' . $run;
$d6d = $whileAnotherBooks($order6, ["UPDATE `{$p}alfa_order_payments` SET payment_type = 'payment' WHERE id = {$u62}"], static fn () => $attempt(static fn () => PaymentLedger::recordReversal($u62, null, ['transaction_id' => $refW2])));
$check('[RC6] (d) ★ a refund retyped to a payment while the verb waited is refused for what it now is, not "already reversed in full"',
    [$d6d['waited'] >= 2.0, $outcome($d6d['result']), (string) ($d6d['result']['reason'] ?? ''), $rowsCarrying($refW2)],
    // Re-authored (copy-clean 2026-10-12, owner ruling): the refusal reads '...is a payment; only a refund...'.
    [true, 'refused', "row #{$u62} is a payment; only a refund or a chargeback can be reversed", 0]);

$p6e  = $pay($order6, 10.0, $methodPlain);
$refW3 = 'cb_RC6W3_' . $run;
// The payment's dispute is written before the other process takes the lock, so the wait is the verb's alone.
$dispute6e = $disputeOf($p6e);
$d6e = $whileAnotherBooks($order6, ["UPDATE `{$p}alfa_order_payments` SET payment_type = 'refund' WHERE id = {$p6e}"], static fn () => $attempt(static fn () => PaymentLedger::recordChargeback($p6e, $money(1.0), ['transaction_id' => $refW3, 'dispute' => $dispute6e])));
$check('[RC6] (e) ★ a payment retyped to a refund while the chargeback waited is refused for what it now is, not failed',
    [$p6e > 0 && $dispute6e > 0, $d6e['waited'] >= 2.0, $outcome($d6e['result']), (string) ($d6e['result']['reason'] ?? ''), $rowsCarrying($refW3)],
    // Re-authored (copy-clean 2026-10-12, owner ruling): the refusal reads '...is a refund; only a payment...'.
    [true, true, 'refused', "row #{$p6e} is a refund; only a payment can be charged back", 0]);

// ═══ [RC7] reversal refusals ════════════════════════════════════════════════
$order7   = $newOrder('O7', $methodPlain, $statusQB, 200.0);
$paid7    = $pay($order7, 100.0, $methodPlain);
$refund7  = (int) (PaymentLedger::refundPayment($paid7, $money(20.0), ['transaction_id' => 're_RC7_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$pending7 = (int) PaymentLedger::create([
    'id_order'            => $order7,
    'payment_type'        => 'refund',
    'transaction_status'  => 'pending',
    'amount'              => 1.0,
    'id_refunded_payment' => $paid7,
    'id_payment_method'   => $methodPlain,
]);
$missing7 = 100000 + (int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_order_payments`")->loadResult();
$foreign  = Money::of(1.0, Currency::loadById($foreignCurrencyId));
$refused7 = [
    'wallet'   => $attempt(static fn () => PaymentLedger::recordReversal($refundW, null, ['transaction_id' => 'rv7w_' . $run])),
    'pending'  => $attempt(static fn () => PaymentLedger::recordReversal($pending7, null, ['transaction_id' => 'rv7p_' . $run])),
    'payment'  => $attempt(static fn () => PaymentLedger::recordReversal($paid7, null, ['transaction_id' => 'rv7x_' . $run])),
    'missing'  => $attempt(static fn () => PaymentLedger::recordReversal($missing7, null, ['transaction_id' => 'rv7m_' . $run])),
    'empty'    => $attempt(static fn () => PaymentLedger::recordReversal($refund7, null, [])),
    'zero'     => $attempt(static fn () => PaymentLedger::recordReversal($refund7, $money(0.0), ['transaction_id' => 'rv70_' . $run])),
    'negative' => $attempt(static fn () => PaymentLedger::recordReversal($refund7, $money(-1.0), ['transaction_id' => 'rv7n_' . $run])),
    'over'     => $attempt(static fn () => PaymentLedger::recordReversal($refund7, $money(20.01), ['transaction_id' => 'rv7o_' . $run])),
    'foreign'  => $attempt(static fn () => PaymentLedger::recordReversal($refund7, $foreign, ['transaction_id' => 'rv7f_' . $run])),
    'moment'   => $attempt(static fn () => PaymentLedger::recordReversal($refund7, null, ['transaction_id' => 'rv7t_' . $run, 'processed_at' => 'yesterday'])),
];

$check('[RC7] ★ every request the ledger cannot take is refused and writes nothing: a wallet refund, a pending refund, a payment, a missing row, no reference, zero, negative, over the remainder, another currency, an unparseable time',
    [array_map($outcome, $refused7), $reversalRows($refundW) + $reversalRows($pending7) + $reversalRows($paid7) + $reversalRows($refund7)],
    [array_fill_keys(array_keys($refused7), 'refused'), 0]);

// ═══ [RC8] only the verbs write facts, and facts are immutable ═════════════
$order8   = $newOrder('O8', $methodPlain, $statusQB, 300.0);
$paid8a   = $pay($order8, 100.0, $methodPlain);
$paid8b   = $pay($order8, 100.0, $methodPlain);
$refund8a = (int) (PaymentLedger::refundPayment($paid8a, $money(30.0), ['transaction_id' => 're_RC8a_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$refund8b = (int) (PaymentLedger::refundPayment($paid8b, $money(20.0), ['transaction_id' => 're_RC8b_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$rv8a = $rowIdOf($attempt(static fn () => PaymentLedger::recordReversal($refund8a, $money(10.0), ['transaction_id' => 'rv_RC8a_' . $run])));
$rv8b = $rowIdOf($attempt(static fn () => PaymentLedger::recordReversal($refund8b, null, ['transaction_id' => 'rv_RC8b_' . $run])));
$cb8  = $rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid8a, $money(10.0), ['transaction_id' => 'cb_RC8_' . $run, 'dispute' => $disputeOf($paid8a)])));
$captured8 = array_map($raw, ['rv8a' => $rv8a, 'rv8b' => $rv8b, 'cb8' => $cb8, 'refund8a' => $refund8a, 'refund8b' => $refund8b, 'paid8a' => $paid8a, 'paid8b' => $paid8b]);

$app->getMessageQueue(true);
$formPost8 = [
    'id'                 => 0,
    'id_order'           => (string) $order8,
    'id_payment_method'  => (string) $methodPlain,
    'amount'             => '1.00',
    'payment_type'       => 'chargeback',
    'transaction_status' => 'completed',
    'note'               => 'RC' . $run . ' form',
];
$form8  = $orderModel()->saveOrderPayment($formPost8);
$queue8 = array_map(static fn ($m): string => (string) (\is_array($m) ? ($m['message'] ?? '') : ''), $app->getMessageQueue(true));

$writes8 = [
    'create_reversal'   => PaymentLedger::create(['id_order' => $order8, 'payment_type' => 'reversal', 'transaction_status' => 'completed', 'amount' => 1.0, 'id_reversed_payment' => $refund8a, 'id_payment_method' => $methodPlain]),
    'create_chargeback' => PaymentLedger::create(['id_order' => $order8, 'payment_type' => 'chargeback', 'transaction_status' => 'completed', 'amount' => 1.0, 'id_refunded_payment' => $paid8a, 'id_payment_method' => $methodPlain]),
    'create_linked_pay' => PaymentLedger::create(['id_order' => $order8, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => 1.0, 'id_reversed_payment' => $refund8a, 'id_payment_method' => $methodPlain]),
    'form'              => [$form8, \in_array(Text::_('COM_ALFA_PAYMENT_FACT_TYPE_REFUSED'), $queue8, true)],
    'note_reversal'     => PaymentLedger::update($rv8a, ['id_order' => $order8, 'note' => 'RC8']),
    'cas_reversal'      => PaymentLedger::updateIfStatus($rv8a, ['id_order' => $order8, 'note' => 'RC8'], 'completed'),
    'amount_chargeback' => PaymentLedger::update($cb8, ['id_order' => $order8, 'amount' => 5.0]),
    'become_reversal'   => PaymentLedger::update($paid8b, ['id_order' => $order8, 'payment_type' => 'reversal']),
    'delete'            => [
        PaymentLedger::delete($rv8a, $order8),
        PaymentLedger::delete($cb8, $order8),
        PaymentLedger::delete($refund8a, $order8),
        PaymentLedger::delete($paid8a, $order8),
        PaymentLedger::delete($paid8b, $order8),
    ],
];

$check('[RC8] ★ only the verbs write a reversal or a chargeback; a fact row is never edited or deleted, and neither is a row a fact names or a payment whose refund was reversed',
    [$rv8a > 0 && $rv8b > 0 && $cb8 > 0, $writes8],
    [
        true,
        [
            'create_reversal'   => false,
            'create_chargeback' => false,
            'create_linked_pay' => false,
            'form'              => [false, true],
            'note_reversal'     => false,
            'cas_reversal'      => PaymentLedger::WRITE_FAILED,
            'amount_chargeback' => false,
            'become_reversal'   => false,
            'delete'            => [false, false, false, false, false],
        ],
    ]);
$check('[RC8] ★ and every row compares equal to its capture', array_map($raw, ['rv8a' => $rv8a, 'rv8b' => $rv8b, 'cb8' => $cb8, 'refund8a' => $refund8a, 'refund8b' => $refund8b, 'paid8a' => $paid8a, 'paid8b' => $paid8b]) === $captured8, true);

// A row a fact names stays even when nothing else holds it: the reversed refund,
// set to failed by hand outside the ledger, is still refused (then put back).
$db->setQuery("UPDATE `{$p}alfa_order_payments` SET transaction_status = 'failed' WHERE id = {$refund8b}")->execute();
$deleted8b = PaymentLedger::delete($refund8b, $order8);
$db->setQuery("UPDATE `{$p}alfa_order_payments` SET transaction_status = 'refunded' WHERE id = {$refund8b}")->execute();

$check('[RC8b] ★ a row a reversal names is never deleted, even when no other guard holds it',
    [$rv8b > 0, $deleted8b, $raw($refund8b) !== null],
    [true, false, true]);

// ═══ [RC9] a reversed refund's and a charged-back payment's money is fixed ══
$check('[RC9] ★ a refund with a reversal keeps its status and amount but not its reason; a payment with a chargeback stays collected at its amount, but its note may change',
    [
        PaymentLedger::update($refund8a, ['id_order' => $order8, 'transaction_status' => 'failed']),
        PaymentLedger::update($refund8a, ['id_order' => $order8, 'amount' => 10.0]),
        PaymentLedger::update($refund8a, ['id_order' => $order8, 'refund_reason' => 'RC9 reason']),
        PaymentLedger::update($paid8a, ['id_order' => $order8, 'transaction_status' => 'cancelled']),
        PaymentLedger::update($paid8a, ['id_order' => $order8, 'amount' => 50.0]),
        PaymentLedger::update($paid8a, ['id_order' => $order8, 'note' => 'RC9 note']),
    ],
    [false, false, true, false, false, true]);

// ═══ [RC10] credit-note figures, net of reversals ═══════════════════════════
$order10 = $newOrder('O10', $methodPlain, $statusQB);
$paid10  = $pay($order10, 100.0, $methodPlain);
$note10  = (object) [
    'doc_type'         => DocumentHelper::TYPE_CREDIT_INVOICE,
    'status'           => 1,
    'id_order'         => $order10,
    'number_formatted' => 'RC-CN-' . $run,
    'issue_date'       => gmdate('Y-m-d H:i:s'),
    'id_currency'      => (int) $shopCurrency->getId(),
    'currency_code'    => (string) $shopCurrency->getCode(),
    'conversion_rate'  => 1.0,
    'total_tax_excl'   => 30.0,
    'total_tax_incl'   => 30.0,
    'created'          => gmdate('Y-m-d H:i:s'),
];
$db->insertObject('#__alfa_documents', $note10, 'id');
$owned['documents'][] = FixtureIds::id('alfa_documents', (int) $note10->id);
$doc10    = (int) $note10->id;
$refund10 = (int) (PaymentLedger::refundPayment($paid10, $money(30.0), ['document' => $doc10, 'transaction_id' => 're_RC10_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$docFigures = static fn (): array => [
    PaymentLedger::settledRefundForDocument($doc10),
    $attempt(static fn () => PaymentLedger::settledRefundsForDocuments([$doc10])),
    $attempt(static fn () => PaymentLedger::documentHasLiveRefund($doc10)),
];
$beforeReversal10 = $docFigures();
$rc10 = $attempt(static fn () => PaymentLedger::recordReversal($refund10, null, ['transaction_id' => 'rv_RC10_' . $run]));
$afterReversal10 = $docFigures();
$afterReversal10[1] = \is_array($afterReversal10[1]) && !isset($afterReversal10[1]['threw']) && ($afterReversal10[1][$doc10] ?? 0.0) === 0.0 ? [$doc10 => 0.0] : $afterReversal10[1];
$recon10 = ReconciliationFacts::forOrder($order10)->credit_settlement->documents->{$doc10}->refunded ?? 'missing';

$check('[RC10] ★ a credit note\'s settled refund, and the Void & Replace test, count a refund net of its reversals',
    [$refund10 > 0, $beforeReversal10, $outcome($rc10), $afterReversal10, $recon10],
    [true, [30.0, [$doc10 => 30.0], true], 'recorded', [0.0, [$doc10 => 0.0], false], 0.0]);

$methodBody = static function (string $path, string $method): string {
    $code = \SourceFile::code($path);

    return preg_match('/function\s+' . preg_quote($method, '/') . '\s*\(.*?\n    \}\n/s', $code, $m) ? $m[0] : '';
};
$guard10  = $methodBody(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/DocumentIssuer.php', 'guardReplaceable');
$settle10 = $methodBody(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/VoidAndReplace.php', 'refundSettled');

$check('[RC10] ★ source pin: guardReplaceable() and refundSettled() ask PaymentLedger::documentHasLiveRefund() and carry no payment-table SQL of their own',
    [$guard10 !== '', str_contains($guard10, 'PaymentLedger::documentHasLiveRefund'), str_contains($guard10, 'alfa_order_payments'), $settle10 !== '', str_contains($settle10, 'PaymentLedger::documentHasLiveRefund'), str_contains($settle10, 'alfa_order_payments')],
    [true, true, false, true, true, false]);

// ═══ [RC11] a chargeback ═════════════════════════════════════════════════════
echo "recordChargeback()\n";

$order11 = $newOrder('O11', $methodPlain, $statusQB);
$paid11  = $pay($order11, 100.0, $methodPlain);
$paid11Before = $raw($paid11);
$mark11  = $mark($order11);
$dispute11 = $disputeOf($paid11);
$rc11    = $attempt(static fn () => PaymentLedger::recordChargeback($paid11, $money(100.0), ['transaction_id' => 'cb_RC11_' . $run, 'dispute' => $dispute11]));
$cb11    = $rowIdOf($rc11);
$cbRow11 = $raw($cb11);
$after11 = $eventsAfter($order11, $mark11);

$check('[RC11] ★ a chargeback is its own row: chargeback, completed, 100,00, naming the payment and the dispute that booked it, the payment\'s class',
    [$outcome($rc11), $cbRow11 === null ? null : [$cbRow11['payment_type'], $cbRow11['transaction_status'], $minor($money((float) $cbRow11['amount'])), (int) $cbRow11['id_refunded_payment'], $cbRow11['id_reversed_payment'], $cbRow11['payment_method_type'], (int) $cbRow11['id_dispute']]],
    ['recorded', ['chargeback', 'completed', 10000, $paid11, null, (string) $paid11Before['payment_method_type'], $dispute11]]);
$check('[RC11] ★ an orthogonal fact: the payment is not flipped or edited, the order does not move, and only the chargeback is on the timeline',
    [$raw($paid11) === $paid11Before, $status($order11), $after11],
    [true, $statusQB, ['payment.charged_back']]);
// Staff hear of a chargeback from the dispute that booked it: the verb raises no notice of
// its own, and the dispute's notice for a lost case is a danger one.
$check('[RC11] ★ money taken back is out of what can be refunded, is not a refund, and is owed again; staff are told by the dispute\'s danger notice, not by one of the verb',
    [
        $minor(PaymentLedger::refundableRemainder($paid11)), $minor(PaymentLedger::refundableNow($order11)), $minor(PaymentLedger::refundedTotal($order11)),
        $factsOf($order11),
        [$notice('payments.chargeback.' . $cb11), $attempt(static fn () => DisputeLedger::noticeTexts(DisputeLedger::get($dispute11), DisputeLedger::STATE_LOST)[2])],
    ],
    [
        0, 0, 0,
        ['refunded_real' => 0.0, 'returned_real' => 0.0, 'charged_back' => 100.0, 'still_held' => 0.0, 'balance' => 100.0, 'is_paid' => false, 'payment_status' => 'partial', 'overpaid' => false],
        [null, 'danger'],
    ]);

// ═══ [RC12] money already taken back is never paid out again ═══════════════
$order12b = $newOrder('O12b', $methodPlain, $statusQB, 150.0);
$paidA12  = $pay($order12b, 100.0, $methodPlain);
$paidB12  = $pay($order12b, 50.0, $methodPlain);
$cb12     = $attempt(static fn () => PaymentLedger::recordChargeback($paidA12, $money(100.0), ['transaction_id' => 'cb_RC12_' . $run, 'dispute' => $disputeOf($paidA12)]));

$check('[RC12] ★ after a chargeback of the whole payment, neither a refund of it nor an unlinked refund is written, and nothing is refundable on the order',
    [
        PaymentLedger::refundPayment($paid11)['outcome'] ?? null,
        PaymentLedger::refundPayment($paid11, $money(1.0))['outcome'] ?? null,
        PaymentLedger::create(['id_order' => $order11, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => 1.0, 'id_payment_method' => $methodPlain]),
        $minor(PaymentLedger::refundableNow($order11)),
    ],
    [PaymentLedger::OUTCOME_NOTHING_LEFT, PaymentLedger::OUTCOME_NOTHING_LEFT, false, 0]);
$check('[RC12] ★ the linked cap counts the chargeback too: on a two-payment order the charged-back payment refuses a refund the pool could still take, and the other payment refunds',
    [
        $outcome($cb12),
        PaymentLedger::create(['id_order' => $order12b, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => 10.0, 'id_refunded_payment' => $paidA12, 'id_payment_method' => $methodPlain]),
        PaymentLedger::refundPayment($paidA12, $money(10.0))['outcome'] ?? null,
        PaymentLedger::refundPayment($paidB12, $money(10.0))['outcome'] ?? null,
    ],
    ['recorded', false, PaymentLedger::OUTCOME_NOTHING_LEFT, PaymentLedger::OUTCOME_OK]);

// ═══ [RC13] recorded whole, never capped ═══════════════════════════════════
$order13 = $newOrder('O13', $methodPlain, $statusQB);
$paid13  = $pay($order13, 100.0, $methodPlain);
PaymentLedger::refundPayment($paid13, $money(30.0), ['transaction_id' => 're_RC13_' . $run, 'gateway_moved' => true]);
$rc13 = $attempt(static fn () => PaymentLedger::recordChargeback($paid13, $money(100.0), ['transaction_id' => 'cb_RC13_' . $run, 'dispute' => $disputeOf($paid13)]));

$check('[RC13] ★ a chargeback is recorded as the bank reports it, even beyond what the refunds left: the order reads as owing more than its total',
    [$outcome($rc13), $rc13['amount'] ?? null, $minor(PaymentLedger::refundableRemainder($paid13)), $minor(PaymentLedger::refundableNow($order13)), $factsOf($order13)],
    ['recorded', 100.0, 0, 0, ['refunded_real' => 30.0, 'returned_real' => 30.0, 'charged_back' => 100.0, 'still_held' => -30.0, 'balance' => 130.0, 'is_paid' => false, 'payment_status' => 'partially_refunded', 'overpaid' => false]]);

// ═══ [RC14] a chargeback never makes a refund full ═════════════════════════
$order14 = $newOrder('O14', $methodMapped, $statusQB);
$paid14  = $pay($order14, 100.0, $methodMapped);
$rc14cb  = $attempt(static fn () => PaymentLedger::recordChargeback($paid14, $money(40.0), ['transaction_id' => 'cb_RC14_' . $run, 'dispute' => $disputeOf($paid14)]));
$type14  = $attempt(static fn () => PaymentLedger::refundTypeFor($paid14, null));
$mark14  = $mark($order14);
$ref14   = PaymentLedger::refundPayment($paid14, null, ['transaction_id' => 're_RC14_' . $run, 'gateway_moved' => true]);

$check('[RC14] ★ refunds alone decide "full": after a 40,00 chargeback, refunding what is left is a partial refund, the payment stays completed and status_on_refunded never fires',
    [
        $outcome($rc14cb), $type14,
        [$ref14['outcome'] ?? null, $ref14['amount'] ?? null, (string) ($raw((int) ($ref14['refund_id'] ?? 0))['refund_type'] ?? '')],
        (string) ($raw($paid14)['transaction_status'] ?? ''),
        $status($order14),
        \in_array('order.status_changed', $eventsAfter($order14, $mark14), true),
        $factsOf($order14)['payment_status'],
    ],
    ['recorded', 'partial', [PaymentLedger::OUTCOME_OK, 60.0, 'partial'], 'completed', $statusQB, false, 'partially_refunded']);

// ═══ [RC15] a won dispute ═══════════════════════════════════════════════════
$paid11Now = $raw($paid11);
$mark15    = $mark($order11);
// A chargeback is reversed for the dispute that booked it, and that dispute's won notice
// tells staff; the verb raises none of its own.
$rc15      = $attempt(static fn () => PaymentLedger::recordReversal($cb11, null, ['transaction_id' => 'cbr_RC11_' . $run, 'dispute' => $dispute11]));
$rv15      = $raw($rowIdOf($rc15));

$check('[RC15] ★ a won dispute is a reversal of the chargeback, for the dispute that booked it: the order is paid again, the payment untouched, no status change, and staff are told by the dispute\'s success notice, not by one of the verb',
    [
        $outcome($rc15),
        $rv15 === null ? null : [$rv15['payment_type'], (int) $rv15['id_reversed_payment'], (int) $rv15['id_dispute']],
        [$factsOf($order11)['charged_back'], $factsOf($order11)['still_held'], $factsOf($order11)['balance'], $factsOf($order11)['is_paid'], $factsOf($order11)['payment_status']],
        $raw($paid11) === $paid11Now,
        $eventsAfter($order11, $mark15),
        [$notice('payments.chargeback.reversed.' . $rowIdOf($rc15)), $attempt(static fn () => DisputeLedger::noticeTexts(DisputeLedger::get($dispute11), DisputeLedger::STATE_WON)[2])],
        $minor(PaymentLedger::refundableRemainder($paid11)),
    ],
    ['recorded', ['reversal', $cb11, $dispute11], [0.0, 100.0, 0.0, true, 'paid'], true, ['payment.chargeback_reversed'], [null, 'success'], 10000]);

// ═══ [RC16] chargeback refusals ═════════════════════════════════════════════
$order16   = $newOrder('O16', $methodPlain, $statusQB, 200.0);
$paid16    = $pay($order16, 100.0, $methodPlain);
$pending16 = $pay($order16, 10.0, $methodPlain, 'pending');
$flip16    = $pay($order16, 50.0, $methodPlain);
$refund16  = (int) (PaymentLedger::refundPayment($flip16, null, ['transaction_id' => 're_RC16_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
// Each refused call names a dispute of its own row, so the one thing wrong with it is the
// one named; 'no dispute' and 'another payment's dispute' are the dispute rule itself.
$refused16 = [
    'wallet'        => $attempt(static fn () => PaymentLedger::recordChargeback($spendW, $money(1.0), ['transaction_id' => 'cb16w_' . $run, 'dispute' => $disputeOf($spendW)])),
    'pending'       => $attempt(static fn () => PaymentLedger::recordChargeback($pending16, $money(1.0), ['transaction_id' => 'cb16p_' . $run, 'dispute' => $disputeOf($pending16)])),
    'refund'        => $attempt(static fn () => PaymentLedger::recordChargeback($refund16, $money(1.0), ['transaction_id' => 'cb16x_' . $run, 'dispute' => $disputeOf($refund16)])),
    'empty'         => $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(1.0), ['dispute' => $disputeOf($paid16)])),
    'zero'          => $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(0.0), ['transaction_id' => 'cb160_' . $run, 'dispute' => $disputeOf($paid16)])),
    'foreign'       => $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $foreign, ['transaction_id' => 'cb16f_' . $run, 'dispute' => $disputeOf($paid16)])),
    'no dispute'    => $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(1.0), ['transaction_id' => 'cb16d_' . $run])),
    'other dispute' => $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(1.0), ['transaction_id' => 'cb16o_' . $run, 'dispute' => $disputeOf($pending16)])),
];
$chargebacksOf = static fn (array $ids): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE payment_type = 'chargeback' AND id_refunded_payment IN (" . implode(',', array_map('intval', $ids)) . ')',
)->loadResult();
$refusedCount16 = $attempt(static fn () => $chargebacksOf([$spendW, $pending16, $refund16, $paid16]));
// A bank may take back a payment the shop already returned: the order then owes that second return.
$refunded16 = $attempt(static fn () => PaymentLedger::recordChargeback($flip16, $money(1.0), ['transaction_id' => 'cb16r_' . $run, 'dispute' => $disputeOf($flip16)]));
$first16  = $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(10.0), ['transaction_id' => 'cb_RC16_' . $run, 'dispute' => $disputeOf($paid16)]));
$repeat16 = $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(10.0), ['transaction_id' => 'cb_RC16_' . $run, 'dispute' => $disputeOf($paid16)]));
$second16 = $attempt(static fn () => PaymentLedger::recordChargeback($paid16, $money(10.0), ['transaction_id' => 'cb_RC16b_' . $run, 'dispute' => $disputeOf($paid16)]));

$check('[RC16] ★ a chargeback is refused on wallet money, a pending payment, a refund row, with no reference, zero, another currency, no dispute or another payment\'s dispute, and nothing is written; a payment already refunded is charged back; the same reference is a duplicate; a new one on a payment with room is recorded',
    [array_map($outcome, $refused16), $refusedCount16, [$outcome($refunded16), $chargebacksOf([$flip16])], [$outcome($first16), $outcome($repeat16), $outcome($second16)], $chargebacksOf([$paid16])],
    [array_fill_keys(array_keys($refused16), 'refused'), 0, ['recorded', 1], ['recorded', 'duplicate', 'recorded'], 2]);

// ═══ [RC17] the class of a fact is its target's ═════════════════════════════
$order17  = $newOrder('O17', $methodRetype, $statusQB);
$paid17   = $pay($order17, 100.0, $methodRetype);
$refund17 = (int) (PaymentLedger::refundPayment($paid17, $money(40.0), ['transaction_id' => 're_RC17_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$db->setQuery("UPDATE `{$p}alfa_payments` SET type = 'cardlink' WHERE id = {$methodRetype}")->execute();
$rv17 = $raw($rowIdOf($attempt(static fn () => PaymentLedger::recordReversal($refund17, null, ['transaction_id' => 'rv_RC17_' . $run]))));
$cb17 = $raw($rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid17, $money(10.0), ['transaction_id' => 'cb_RC17_' . $run, 'dispute' => $disputeOf($paid17)]))));

$check('[RC17] ★ a fact takes its class and name from its target, never from the method id: after the method is retyped, both still read standard',
    [
        (string) ($raw($refund17)['payment_method_type'] ?? ''),
        $rv17 === null ? null : [$rv17['payment_method_type'], $rv17['payment_method'] === $raw($refund17)['payment_method']],
        $cb17 === null ? null : $cb17['payment_method_type'],
    ],
    ['standard', ['standard', true], 'standard']);

// ═══ [RC18] / [RC19] dashboard and analytics ═══════════════════════════════
echo "dashboard, analytics, panel, email, REST\n";

$app->bootPlugin('analytics', 'alfa');
$analyticsClass = '\\Alfa\\Plugin\\Alfa\\Analytics\\Stats\\AnalyticsService';
$dashboard = static function () use ($analyticsClass, $memberId): array {
    $stats = new DashboardStatsService(1);
    $m     = $stats->money();
    $split = [];
    $top   = [];

    if (class_exists($analyticsClass)) {
        $service = new $analyticsClass(new DashboardStatsService(1));

        foreach ($service->paymentSplit() as $row) {
            $split[$row['type']] = [$row['total'], $row['count']];
        }

        foreach ($service->topCustomers(1000) as $row) {
            $top[(int) $row['id']] = $row['total'];
        }
    }

    return [
        'total'       => round((float) $m['total'], 2),
        'refunded'    => round((float) $m['refunded'], 2),
        'chargedBack' => isset($m['chargedBack']) ? round((float) $m['chargedBack'], 2) : null,
        'revenue'     => round((float) ($m['revenue'][0] ?? 0), 2),
        'refunds'     => round((float) ($m['refunds'][0] ?? 0), 2),
        'chargebacks' => isset($m['chargebacks']) ? round((float) ($m['chargebacks'][0] ?? 0), 2) : null,
        'standard'    => $split['standard'] ?? [0.0, 0],
        'member'      => round((float) ($top[$memberId] ?? 0), 2),
    ];
};

$dashBefore = $dashboard();
$order18  = $newOrder('O18', $methodPlain, $statusQB);
$paid18   = $pay($order18, 100.0, $methodPlain);
$refund18 = (int) (PaymentLedger::refundPayment($paid18, $money(40.0), ['transaction_id' => 're_RC18_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$attempt(static fn () => PaymentLedger::recordReversal($refund18, null, ['transaction_id' => 'rv_RC18_' . $run]));
$cb18 = $rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid18, $money(20.0), ['transaction_id' => 'cb_RC18_' . $run, 'dispute' => $disputeOf($paid18)])));
$attempt(static fn () => PaymentLedger::recordReversal($cb18, $money(5.0), ['transaction_id' => 'cbr_RC18_' . $run, 'dispute' => $disputeOf($paid18)]));
$dashAfter = $dashboard();
$delta = static fn (?float $a, ?float $b): ?float => $a === null || $b === null ? null : round($b - $a, 2);

$check('[RC18] ★ the takings drop by a chargeback and come back with a won dispute; a reversed refund is no refund; chargebacks are their own figure and series',
    [
        'total'       => $delta($dashBefore['total'], $dashAfter['total']),
        'refunded'    => $delta($dashBefore['refunded'], $dashAfter['refunded']),
        'chargedBack' => $delta($dashBefore['chargedBack'], $dashAfter['chargedBack']),
        'revenue'     => $delta($dashBefore['revenue'], $dashAfter['revenue']),
        'refunds'     => $delta($dashBefore['refunds'], $dashAfter['refunds']),
        'chargebacks' => $delta($dashBefore['chargebacks'], $dashAfter['chargebacks']),
    ],
    ['total' => 85.0, 'refunded' => 0.0, 'chargedBack' => 15.0, 'revenue' => 85.0, 'refunds' => 0.0, 'chargebacks' => 15.0]);

$trend = (new StatsCards(new DashboardStatsService(1)))->trend();
// The takings tile shows the figure the Dashboard's job keeps; DashboardFigures::takingsToday() is where it is summed.
$takingsBody = $methodBody(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Stats/DashboardFigures.php', 'takingsToday');

$check('[RC18] the trend card carries a charged-back figure, and the takings tile\'s figure is summed through the ledger\'s predicates',
    [
        \in_array(Text::_('COM_ALFA_DASHCARD_TREND_CHARGED_BACK'), array_map(static fn (array $f): string => (string) ($f['label'] ?? ''), $trend['figures'] ?? []), true),
        Text::_('COM_ALFA_DASHCARD_TREND_CHARGED_BACK') !== 'COM_ALFA_DASHCARD_TREND_CHARGED_BACK',
        [$takingsBody !== '', str_contains($takingsBody, 'takingsPredicate'), str_contains($takingsBody, 'takingsAmount')],
    ],
    [true, true, [true, true, true]]);

// The Analytics plugin does not ship with the component: [RC19] is pinned where it is installed, and where it is not it
// is named as skipped, never read as a pass.
if (!is_file(JPATH_PLUGINS . '/alfa/analytics/src/Stats/AnalyticsService.php')) {
    $skipped('[RC19] analytics reads the same takings', 'the Analytics plugin (plg_alfa_analytics) is not installed here');
} else {
    $check('[RC19] ★ analytics reads the same takings: the payment method\'s split and the customer\'s total rise by 85,00, and only the payment is counted as a row',
        [
            class_exists($analyticsClass),
            [round($dashAfter['standard'][0] - $dashBefore['standard'][0], 2), $dashAfter['standard'][1] - $dashBefore['standard'][1]],
            $delta($dashBefore['member'], $dashAfter['member']),
        ],
        [true, [85.0, 1], 85.0]);
}

// A refund stored 'completed' by hand is settled for the ledger (it offers Record
// failed refund on it) but was never in the dashboard's refund figure, which counts
// refundPredicate()'s rows: its reversal must take nothing out of that figure.
$dashBefore18c = $dashboard();
$order18c  = $newOrder('O18c', $methodPlain, $statusQB);
$paid18c   = $pay($order18c, 100.0, $methodPlain);
$refund18c = (int) PaymentLedger::create(['id_order' => $order18c, 'payment_type' => 'refund', 'transaction_status' => 'completed', 'amount' => 30.0, 'id_payment_method' => $methodPlain, 'refund_reason' => 'RC' . $run . ' 18c']);
$rv18c     = $outcome($attempt(static fn () => PaymentLedger::recordReversal($refund18c, null, ['transaction_id' => 'rv_RC18c_' . $run])));
$dashAfter18c = $dashboard();
$flow18c   = $attempt(static fn (): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_order_payments` AS p" . PaymentLedger::reversalTargetJoin('p', 't')
    . " WHERE p.id_order = {$order18c} AND " . PaymentLedger::refundFlowPredicate('p', 't'),
)->loadResult());

$check('[RC18] ★ a reversal of a refund the figure never counted (one stored completed) takes nothing out of it: the refund figure, its series and the refund-flow predicate of the previous period leave it out',
    [
        'reversal'  => [$refund18c > 0, $rv18c],
        'total'     => $delta($dashBefore18c['total'], $dashAfter18c['total']),
        'refunded'  => $delta($dashBefore18c['refunded'], $dashAfter18c['refunded']),
        'refunds'   => $delta($dashBefore18c['refunds'], $dashAfter18c['refunds']),
        'flow_rows' => $flow18c,
    ],
    ['reversal' => [true, 'recorded'], 'total' => 100.0, 'refunded' => 0.0, 'refunds' => 0.0, 'flow_rows' => 0]);

// ═══ [RC20] the panel's core-owned actions ═════════════════════════════════
$order20  = $newOrder('O20', $methodPlain, $statusQB, 200.0);
$paid20   = $pay($order20, 100.0, $methodPlain);
$refund20 = (int) (PaymentLedger::refundPayment($paid20, $money(30.0), ['transaction_id' => 're_RC20_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$refund20b = (int) (PaymentLedger::refundPayment($paid20, $money(10.0), ['transaction_id' => 're_RC20b_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$rv20b = $rowIdOf($attempt(static fn () => PaymentLedger::recordReversal($refund20b, null, ['transaction_id' => 'rv_RC20b_' . $run])));
$cb20  = $rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid20, $money(5.0), ['transaction_id' => 'cb_RC20_' . $run, 'dispute' => $disputeOf($paid20)])));
$order20m   = $newOrder('O20m', 0, $statusQB, 100.0);
$paid20m    = $pay($order20m, 50.0, 0);
$refund20m  = (int) PaymentLedger::create(['id_order' => $order20m, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => 5.0, 'id_payment_method' => 0, 'payment_method' => 'RC' . $run]);

$spyKey       = 'standard:alfa-payments';
$realStandard = $app->bootPlugin('standard', 'alfa-payments');

/**
 * Run a callable with the standard plugin swapped for a spy, then put it back.
 *
 * @return array{result:mixed,error:string,wired:bool,asked:array}
 */
$underSpy = static function (callable $act, bool $offerNothing = false) use ($app, $realStandard, $spyKey): array {
    $spy = new RefundReversalChargebackSuitePluginSpy($realStandard, $offerNothing);
    $spy->setApplication($app);
    ExtensionHelper::$extensions[PluginInterface::class][$spyKey] = $spy;
    $wired  = $app->bootPlugin('standard', 'alfa-payments') === $spy;
    $error  = '';
    $result = null;

    try {
        $result = $act();
    } catch (\Throwable $e) {
        $error = $e::class . ': ' . $e->getMessage();
    } finally {
        ExtensionHelper::$extensions[PluginInterface::class][$spyKey] = $realStandard;
    }

    return ['result' => $result, 'error' => $error, 'wired' => $wired, 'asked' => $spy->asked];
};
$ledgerIds = static fn (array $actions): array => array_values(array_filter(
    array_map(static fn ($action): string => (string) $action->id, $actions),
    static fn (string $id): bool => str_starts_with($id, 'ledger_'),
));
$panelOf = static function (int $orderId) use ($orderModel, $ledgerIds): array {
    $order = $orderModel()->getItem($orderId);
    $out   = [];

    foreach ($order->payments ?? [] as $row) {
        $out[(int) $row->id] = ['direct' => $ledgerIds(ActionRegistry::getPaymentActions($row, $order)), 'loaded' => $ledgerIds($row->actions ?? [])];
    }

    return $out;
};

$panel20  = $underSpy(static fn () => $panelOf($order20));
$panelW   = $panelOf($orderW);
$panel20m = $panelOf($order20m);
$askedAbout = array_map(static fn (array $q): int => $q[1], array_filter($panel20['asked'], static fn (array $q): bool => $q[0] === 'onGetActions'));

// A won dispute is no longer an action of the chargeback row: it is the Close its dispute's
// card offers (the card's actions are not on the payment's row). A lost record made by hand
// is offered Close, Reopen and Change.
$card20 = $attempt(static fn (): array => array_map(
    static fn ($action): string => (string) $action->id,
    ActionRegistry::disputeActions(DisputeLedger::get($disputeOf($paid20)), (object) $raw($paid20)),
));

$check('[RC20] ★ the ledger actions: Record a dispute on a completed gateway payment, Record failed refund on a settled gateway refund with something left, nothing on a chargeback, a reversal or a fully reversed refund; the won dispute is the Close of the dispute\'s card',
    [
        $panel20['wired'], $panel20['error'],
        $panel20['result'][$paid20] ?? null,
        $panel20['result'][$refund20] ?? null,
        $panel20['result'][$refund20b] ?? null,
        $panel20['result'][$cb20] ?? null,
        $panel20['result'][$rv20b] ?? null,
        $card20,
    ],
    [
        true, '',
        ['direct' => ['ledger_dispute_record'], 'loaded' => ['ledger_dispute_record']],
        ['direct' => ['ledger_reversal'], 'loaded' => ['ledger_reversal']],
        ['direct' => [], 'loaded' => []],
        ['direct' => [], 'loaded' => []],
        ['direct' => [], 'loaded' => []],
        ['ledger_dispute_close', 'ledger_dispute_reopen', 'ledger_dispute_change'],
    ]);
// A pin, not a fail-first arm (re-labelled 2026-09-25, review finding F1): the
// unchanged code offers no ledger action at all, so this check was red there only
// through a fixture defect since fixed. It kills L44 and L54.
$check('[RC20] pin: no ledger action on wallet money or on a row with no gateway, and the plugin is never asked about a fact row',
    [
        [$panelW[$spendW] ?? null, $panelW[$refundW] ?? null],
        [$panel20m[$paid20m] ?? null, $panel20m[$refund20m] ?? null],
        [\in_array($paid20, $askedAbout, true), \in_array($cb20, $askedAbout, true), \in_array($rv20b, $askedAbout, true)],
    ],
    [
        [['direct' => [], 'loaded' => []], ['direct' => [], 'loaded' => []]],
        [['direct' => [], 'loaded' => []], ['direct' => [], 'loaded' => []]],
        [true, false, false],
    ]);

// ═══ [RC21] the ledger arm is never dispatched to a plugin ═════════════════
$order21 = $newOrder('O21', $methodPlain, $statusQB);
$paid21  = $pay($order21, 100.0, $methodPlain);
$u21     = (int) PaymentLedger::create(['id_order' => $order21, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => 30.0, 'id_payment_method' => $methodPlain, 'refund_reason' => 'RC' . $run . ' U21']);
$u21b    = (int) PaymentLedger::create(['id_order' => $order21, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => 10.0, 'id_payment_method' => $methodPlain, 'refund_reason' => 'RC' . $run . ' U21b']);

$actionInput = static function (int $paymentId, string $action, array $fields = [], string $method = 'POST') use ($app, &$owned): Input {
    $once  = bin2hex(random_bytes(8));
    $input = new Input(['group' => 'alfa-payments', 'payment_id' => $paymentId, 'action' => $action, 'once' => $once] + $fields);
    $input->server->set('REQUEST_METHOD', $method);

    // The claim a state-changing page makes is committed: the teardown removes it.
    $owned['once'][] = [(int) ($app->getIdentity()?->id ?? 0), hash(algo: 'sha256', data: $once)];

    return $input;
};

$app->loadIdentity($super);
$app->getMessageQueue(true);
$rc21a = $underSpy(static function () use ($actionInput, $u21, $run): array {
    $event = ActionRegistry::resolveActionPage($actionInput($u21, 'ledger_reversal_do', ['amount' => '30.00', 'reference' => 'rv_RC21a_' . $run, 'reason' => 'RC21']))['event'];

    return [$event->isSuccess(), $event->getMessage()];
});
$dispatched = array_values(array_filter($rc21a['asked'], static fn (array $q): bool => $q[0] === 'onExecuteAction'));

$check('[RC21] (a) ★ Record failed refund through the action page records the reversal and never reaches the plugin\'s onExecuteAction',
    [$rc21a['wired'], $rc21a['error'], $rc21a['result'][0] ?? null, $reversalRows($u21), $dispatched],
    [true, '', true, 1, []]);

$rc21b = $underSpy(static function () use ($orderModel, $order21, $u21b, $ledgerIds): array {
    $order = $orderModel()->getItem($order21);

    foreach ($order->payments ?? [] as $row) {
        if ((int) $row->id === $u21b) {
            return $ledgerIds(ActionRegistry::getPaymentActions($row, $order));
        }
    }

    return ['not loaded'];
}, true);

$check('[RC21] (b) ★ a plugin that offers nothing (as a disabled one will) still leaves Record failed refund offered',
    [$rc21b['wired'], $rc21b['error'], $rc21b['result'], \count(array_filter($rc21b['asked'], static fn (array $q): bool => $q[0] === 'onGetActions')) > 0],
    [true, '', ['ledger_reversal'], true]);

// Rendering needs a template, and a suite runs from the site docroot, where the
// admin's atum is out of reach: an installed template is pinned, as
// void-replace-suite does. None overrides the component's action layouts.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

// The component's asset registry, as its dispatcher loads it on a real request.
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

$form21 = $attempt(static function () use ($actionInput, $u21b): array {
    $page  = ActionRegistry::resolveActionPage($actionInput($u21b, 'ledger_reversal', [], 'GET'));
    $event = $page['event'];

    return [
        'type'   => $page['type'],
        'layout' => $event->getLayout(),
        'html'   => PluginLayoutHelper::pluginLayout('alfa-payments', (string) $page['type'], $event->getLayout())->render($event->getLayoutData()),
    ];
});
$html21  = (string) ($form21['html'] ?? '');
$tagOf   = static fn (string $name): string => preg_match('/<input[^>]*name="' . preg_quote($name, '/') . '"[^>]*>/s', $html21, $m) ? $m[0] : '';

$check('[RC21] (c) ★ the Record form is the component\'s own: an amount with no value, a required reference with no length limit, a reason, and the _do arm named on its button',
    [
        $form21['type'] ?? $form21, $form21['layout'] ?? null,
        [$tagOf('amount') !== '', str_contains($tagOf('amount'), 'required'), str_contains($tagOf('amount'), 'value=')],
        [$tagOf('reference') !== '', str_contains($tagOf('reference'), 'required'), str_contains($tagOf('reference'), 'maxlength')],
        $tagOf('reason') !== '',
        str_contains($html21, 'data-ledger-fact-action="ledger_reversal_do"'),
    ],
    ['ledger', 'action_ledger_fact', [true, true, false], [true, true, false], true, true]);

$again21 = $attempt(static function () use ($actionInput, $u21, $run): array {
    $event = ActionRegistry::resolveActionPage($actionInput($u21, 'ledger_reversal_do', ['amount' => '1.00', 'reference' => 'rv_RC21d_' . $run]))['event'];

    return [$event->isSuccess(), $event->getMessage()];
});
$app->loadIdentity(new User(0));

$check('[RC21] (d) once nothing is left to reverse, a second submission is refused with the operator\'s stale-action notice and writes nothing',
    [$again21, $reversalRows($u21)],
    [[false, Text::_('COM_ALFA_ACTION_REFUSED_STALE')], 1]);

// A refused submission comes back as the form, holding what the operator typed,
// with the refusal above the fields (review finding R7). Every refusal is plain
// text escaped once, by the page (R5). The reference is stored as typed (R6).
$app->loadIdentity($super);

$pageOf = static function (Input $input): array {
    $page   = ActionRegistry::resolveActionPage($input);
    $event  = $page['event'];
    $layout = (string) $event->getLayout();

    return [
        'success' => $event->isSuccess(),
        'message' => $event->getMessage(),
        'layout'  => $layout,
        'html'    => $layout === '' ? '' : PluginLayoutHelper::pluginLayout('alfa-payments', (string) $page['type'], $layout)->render($event->getLayoutData()),
    ];
};
/** The value attribute of a named input: null when it has none, 'no field' when the input is missing. */
$valueOf = static fn (string $html, string $name): ?string => preg_match('/<input[^>]*name="' . preg_quote($name, '/') . '"[^>]*>/s', $html, $tag)
    ? (preg_match('/\svalue="([^"]*)"/', $tag[0], $value) ? $value[1] : null)
    : 'no field';
$once   = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$failed = static fn (string $why): string => Text::sprintf('COM_ALFA_LEDGER_ACTION_FAILED', $why);
$shown  = static fn (array $page, string $message): array => [
    $page['success'], $page['message'] === $message, $page['layout'],
    str_contains($page['html'], $once($message)), str_contains($page['html'], $once($once($message))),
];

// Record failed refund is the component's one Record form: a chargeback is booked by its
// dispute's own acts, so the form is submitted on u21b, a settled refund with room left.
$typedRef21    = 'RV&"' . $run . '<b>y</b> ';
$typedReason21 = 'RC21e <i>why</i>';

$badAmount21 = $attempt(static fn (): array => $pageOf($actionInput($u21b, 'ledger_reversal_do', ['amount' => "1'5", 'reference' => $typedRef21, 'reason' => $typedReason21])));
$blankRef21  = $attempt(static fn (): array => $pageOf($actionInput($u21b, 'ledger_reversal_do', ['amount' => '1.00', 'reference' => '   ', 'reason' => $typedReason21])));
$first21     = $attempt(static fn (): array => $pageOf($actionInput($u21b, 'ledger_reversal_do', ['amount' => '1.00', 'reference' => $typedRef21, 'reason' => $typedReason21])));
$rvRow21     = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_order_payments` WHERE payment_type = 'reversal' AND id_reversed_payment = {$u21b} ORDER BY id DESC",
    0,
    1,
)->loadResult();
$repeat21    = $attempt(static fn (): array => $pageOf($actionInput($u21b, 'ledger_reversal_do', ['amount' => '1.00', 'reference' => $typedRef21, 'reason' => $typedReason21])));
$app->loadIdentity(new User(0));

$amountSaid21    = $failed(Text::sprintf('COM_ALFA_LEDGER_AMOUNT_INVALID', "1'5"));
$referenceSaid21 = $failed(Text::_('COM_ALFA_LEDGER_REFERENCE_MISSING'));
$duplicateSaid21 = $failed(sprintf(
    // The duplicate reads '...as row #N: a repeat of the same event...'.
    'reversal %s is already recorded against row #%d as row #%d: a repeat of the same event, nothing written',
    $typedRef21,
    $u21b,
    $rvRow21,
));
$typedBack = static fn (array $page): array => [$valueOf($page['html'], 'amount'), $valueOf($page['html'], 'reference'), $valueOf($page['html'], 'reason')];

$check('[RC21] (e) ★ a refused Record form comes back as the form with the refusal above it, escaped once, and keeps what was typed: a bad amount, a blank reference, a reference already recorded',
    [
        'bad amount'      => isset($badAmount21['threw']) ? $badAmount21 : [$shown($badAmount21, $amountSaid21), $typedBack($badAmount21)],
        'blank reference' => isset($blankRef21['threw']) ? $blankRef21 : [$shown($blankRef21, $referenceSaid21), $typedBack($blankRef21)],
        'repeated'        => isset($repeat21['threw']) ? $repeat21 : [$shown($repeat21, $duplicateSaid21), $typedBack($repeat21)],
    ],
    [
        'bad amount'      => [[false, true, 'action_ledger_fact', true, false], [$once("1'5"), $once($typedRef21), $once($typedReason21)]],
        'blank reference' => [[false, true, 'action_ledger_fact', true, false], ['1.00', $once('   '), $once($typedReason21)]],
        'repeated'        => [[false, true, 'action_ledger_fact', true, false], ['1.00', $once($typedRef21), $once($typedReason21)]],
    ]);

$check('[RC21] (f) ★ the provider reference is stored exactly as typed: markup, an ampersand, a quote and a trailing space are part of it, and the repeat wrote nothing',
    [
        $first21['success'] ?? $first21,
        $rvRow21 > 0 ? (string) ($raw($rvRow21)['transaction_id'] ?? '') : null,
        $rowsCarrying($typedRef21),
    ],
    [true, $typedRef21, 1]);

// ═══ [RC22] the popup's type list ═══════════════════════════════════════════
$formModel = $orderModel();
$paymentForm = $formModel->getPaymentForm([], false);
$typeOptions = [];

foreach (($paymentForm ? ($paymentForm->getFieldXml('payment_type')?->option ?? []) : []) as $option) {
    $typeOptions[] = (string) $option['value'];
}

$check('[RC22] pin: the Add payment popup offers exactly Payment, Refund and Authorization', $typeOptions, ['payment', 'refund', 'authorization']);

// ═══ [RC23] the customer email ══════════════════════════════════════════════
$order23  = $newOrder('O23', $methodPlain, $statusQB);
$paid23   = $pay($order23, 100.0, $methodPlain);
$refund23 = (int) (PaymentLedger::refundPayment($paid23, $money(30.0), ['transaction_id' => 're_RC23_' . $run, 'gateway_moved' => true])['refund_id'] ?? 0);
$attempt(static fn () => PaymentLedger::recordReversal($refund23, null, ['transaction_id' => 'rv_RC23_' . $run]));
PaymentLedger::refundPayment($paid23, $money(20.0), ['transaction_id' => 're_RC23b_' . $run, 'gateway_moved' => true]);
$attempt(static fn () => PaymentLedger::recordChargeback($paid23, $money(10.0), ['transaction_id' => 'cb_RC23_' . $run, 'dispute' => $disputeOf($paid23)]));

$emailRows = new \ReflectionMethod(EmailService::class, 'emailPaymentRows');
$emailRows->setAccessible(true);
$formatter = new \ReflectionMethod(EmailService::class, 'formatMoney');
$formatter->setAccessible(true);
$rows23 = array_map(static fn (object $r): string => $r->amount, $emailRows->invoke(null, $orderModel()->getItem($order23), $shopCurrency));
sort($rows23);
$want23 = [$formatter->invoke(null, 100.0, $shopCurrency), '−' . $formatter->invoke(null, 20.0, $shopCurrency)];
sort($want23);

$check('[RC23] ★ the customer email lists the payment and the refund that stands at its net: a fully reversed refund, a reversal and a chargeback are not listed', $rows23, $want23);

// ═══ [RC24] / [RC25] REST ═══════════════════════════════════════════════════
/**
 * The REST controller the route reaches; $name is pinned so the model is the order's.
 */
final class RefundReversalChargebackSuiteOrderopsController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
{
    /**
     * @var string
     */
    protected $name = 'orders';

    /**
     * @param   integer|null  $id  The order id the verb finished on.
     *
     * @return  static
     */
    public function displayItem($id = null)
    {
        return $this;
    }
}

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$rest = static function (string $task, int $orderId, int $paymentId, array $body) use ($app, $factory, $super): array {
    $input = new Input([]);
    $input->post->set('id', $orderId);
    $input->post->set('paymentId', $paymentId);
    $input->set('data', $body);
    $app->loadIdentity($super);

    try {
        (new RefundReversalChargebackSuiteOrderopsController([], $factory, $app, $input))->execute($task);

        return ['code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        return ['code' => (int) $e->getCode(), 'message' => $e->getMessage(), 'save' => $e instanceof Save];
    } finally {
        $app->loadIdentity(new User(0));
    }
};

$restAdd1 = $rest('addPayment', $order16, 0, ['amount' => 1.0, 'payment_type' => 'chargeback']);
$restAdd2 = $rest('addPayment', $order16, 0, ['amount' => 1.0, 'payment_type' => 'reversal']);
$restSettle = $rest('settlePayment', $order16, $rowIdOf($first16), ['to_status' => 'completed']);

$apiSource = \SourceFile::read(JPATH_ROOT . '/api/components/com_alfa/src/Model/OrderModel.php');
$paymentKeys = preg_match('/\$item->payments\s*=\s*array_map\((.*?)\$rows\(\$item->payments/s', $apiSource, $m)
    ? (preg_match_all("/'(\w+)'\s*=>/", $m[1], $k) ? $k[1] : [])
    : [];

// The sentence, not only the code: a refused model write is a 409 too, so only
// the words tell REST's own refusal from the ledger's.
$check('[RC24] ★ REST never adds a reversal or a chargeback as a payment, and a fact row has no status to settle, each a 409 saying so',
    [
        [$restAdd1['code'], $restAdd1['save'] ?? null, str_contains($restAdd1['message'], "recorded from the provider's report, never added as a payment")],
        [$restAdd2['code'], $restAdd2['save'] ?? null, str_contains($restAdd2['message'], "recorded from the provider's report, never added as a payment")],
        // Re-authored (copy-clean 2026-10-12, owner ruling): the 409 reads '...recorded from the provider; it has no status to settle'.
        [$restSettle['code'], str_contains($restSettle['message'], 'recorded from the provider; it has no status to settle')],
    ],
    [[409, true, true], [409, true, true], [409, true]]);
// The entries carry the row's own time as 'added' and the refund's reason; 'created', a
// column the table never had, is gone.
$check('[RC24] pin: the REST payment payload keeps today\'s keys, no field is added unasked',
    $paymentKeys,
    ['id', 'id_payment_method', 'payment_type', 'transaction_status', 'transaction_id', 'amount', 'conversion_rate', 'refund_type', 'refund_reason', 'note', 'id_document', 'added']);

$order25 = $newOrder('O25', $methodPlain, $statusQB);
$paid25  = $pay($order25, 100.0, $methodPlain);
$cb25    = $attempt(static fn () => PaymentLedger::recordChargeback($paid25, $money(40.0), ['transaction_id' => 'cb_RC25_' . $run, 'dispute' => $disputeOf($paid25)]));
$full25  = $rest('refundPayment', $order25, $paid25, ['refund_type' => 'full']);
$part25  = $rest('refundPayment', $order25, $paid25, ['refund_type' => 'partial']);

$check('[RC25] ★ REST derives the refund label from the ledger: after a 40,00 chargeback, refunding what is left is partial: "full" is a 409 naming "partial", "partial" is booked',
    [$outcome($cb25), [$full25['code'], str_contains($full25['message'], '"partial"')], $part25['code'], (string) ($raw($paid25)['transaction_status'] ?? '')],
    ['recorded', [409, true], 0, 'completed']);

// ═══ [RC26] a provider reference is matched whole ══════════════════════════
$order26 = $newOrder('O26', $methodPlain, $statusQB);
$refPay  = 'pi_' . $run . '_' . str_repeat('Q', 300);
$paid26p = $pay($order26, 10.0, $methodPlain, 'pending', $refPay);
$paid26q = $pay($order26, 10.0, $methodPlain, 'pending', 'pi_Case_' . $run);
$lookup  = new \ReflectionMethod(PaymentsPlugin::class, 'gatewayPaymentByReference');
$lookup->setAccessible(true);
$byRef   = static fn (string $reference): int => (int) ($lookup->invoke($realStandard, [$reference], $order26)?->id ?? 0);

$check('[RC26] ★ the gateway lookup matches a reference whole and byte for byte: the full 300+ character reference finds its payment, its first 254 characters do not, and letter case counts',
    $attempt(static fn () => [
        $byRef($refPay) === $paid26p,
        $byRef(mb_substr($refPay, 0, 254)),
        $byRef('PI_CASE_' . $run),
        $byRef('pi_Case_' . $run) === $paid26q,
    ]),
    [true, 0, 0, true]);

// ═══ [RC27] a payment the bank took back is never marked refunded by hand ══
// The ledger never flips a payment with a chargeback that stands to 'refunded'
// (refunds alone make a refund full), so only a hand edit could: the popup, which
// offers every status, or REST settlePayment. The books would then take the same
// money out twice (review finding R1).
$order27  = $newOrder('O27', $methodPlain, $statusQB);
$paid27   = $pay($order27, 100.0, $methodPlain);
$cb27     = $rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid27, $money(100.0), ['transaction_id' => 'cb_RC27_' . $run, 'dispute' => $disputeOf($paid27)])));
$order27b = $newOrder('O27b', $methodPlain, $statusQB);
$paid27b  = $pay($order27b, 100.0, $methodPlain);
$cb27b    = $rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid27b, $money(40.0), ['transaction_id' => 'cb_RC27b_' . $run, 'dispute' => $disputeOf($paid27b)])));
$facts27  = $factsOf($order27);
$hand27   = [
    PaymentLedger::update($paid27, ['id_order' => $order27, 'transaction_status' => 'refunded']),
    PaymentLedger::updateIfStatus($paid27, ['id_order' => $order27, 'transaction_status' => 'refunded'], 'completed'),
    PaymentLedger::update($paid27b, ['id_order' => $order27b, 'transaction_status' => 'refunded']),
];

$check('[RC27] (a) ★ a payment with a chargeback that stands is never marked refunded by hand: the edit and the compare-and-set are refused, it stays completed, and the order still reads what it owes',
    [
        [$cb27 > 0, $cb27b > 0],
        $hand27,
        [(string) ($raw($paid27)['transaction_status'] ?? ''), (string) ($raw($paid27b)['transaction_status'] ?? '')],
        $factsOf($order27) === $facts27,
        [$facts27['charged_back'], $facts27['balance'], $facts27['payment_status']],
    ],
    [[true, true], [false, PaymentLedger::WRITE_FAILED, false], ['completed', 'completed'], true, [100.0, 100.0, 'partial']]);

// The other side of the same rule: once every chargeback is won back, the payment
// holds all its money again, and refunding it all flips it as any full refund does.
$order27w = $newOrder('O27w', $methodPlain, $statusQB);
$paid27w  = $pay($order27w, 100.0, $methodPlain);
$cb27w    = $rowIdOf($attempt(static fn () => PaymentLedger::recordChargeback($paid27w, $money(100.0), ['transaction_id' => 'cb_RC27w_' . $run, 'dispute' => $disputeOf($paid27w)])));
$won27w   = $outcome($attempt(static fn () => PaymentLedger::recordReversal($cb27w, null, ['transaction_id' => 'cbr_RC27w_' . $run, 'dispute' => $disputeOf($paid27w)])));
$ref27w   = PaymentLedger::refundPayment($paid27w, null, ['transaction_id' => 're_RC27w_' . $run, 'gateway_moved' => true]);

$check('[RC27] (b) pin: once the chargeback is won back, refunding everything is a full refund again and flips the payment',
    [
        $won27w,
        [$ref27w['outcome'] ?? null, $ref27w['amount'] ?? null, (string) ($raw((int) ($ref27w['refund_id'] ?? 0))['refund_type'] ?? '')],
        (string) ($raw($paid27w)['transaction_status'] ?? ''),
    ],
    ['recorded', [PaymentLedger::OUTCOME_OK, 100.0, 'full'], 'refunded']);

// ═══ [RC28] the Standard plugin's Refund says what the ledger booked ═══════
// After a chargeback the ledger books the rest as a partial refund (refunds alone
// make one full); the plugin's message, its log row and the refund's reason must
// say the same, not a second, hard-coded "full" (review finding R3).
$app->loadIdentity($super);

$standardRefund = static fn (int $paymentId): array => $attempt(static function () use ($actionInput, $paymentId): array {
    $event = ActionRegistry::resolveActionPage($actionInput($paymentId, 'refund'))['event'];

    return [$event->isSuccess(), $event->getMessage()];
});
$bookedRefund = static fn (int $paymentId): ?array => $db->setQuery(
    "SELECT refund_type, refund_reason FROM `{$p}alfa_order_payments` WHERE payment_type = 'refund' AND id_refunded_payment = {$paymentId} ORDER BY id DESC",
    0,
    1,
)->loadAssoc() ?: null;
$standardLog = static fn (int $paymentId): ?array => (string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult() === ''
    ? null
    : ($db->setQuery(
        "SELECT action, refund_type FROM `{$p}alfa_payments_standard_logs` WHERE id_order_payment = {$paymentId} ORDER BY id DESC",
        0,
        1,
    )->loadAssoc() ?: null);

$order28  = $newOrder('O28', $methodPlain, $statusQB);
$paid28   = $pay($order28, 100.0, $methodPlain);
$cb28     = $outcome($attempt(static fn () => PaymentLedger::recordChargeback($paid28, $money(40.0), ['transaction_id' => 'cb_RC28_' . $run, 'dispute' => $disputeOf($paid28)])));
$std28    = $standardRefund($paid28);
$order28f = $newOrder('O28f', $methodPlain, $statusQB);
$paid28f  = $pay($order28f, 100.0, $methodPlain);
$std28f   = $standardRefund($paid28f);
$app->loadIdentity(new User(0));

$check('[RC28] (a) ★ after a 40,00 chargeback the Standard plugin\'s Refund books 60,00 as partial and says so: the message, its log row and the refund\'s reason; the payment stays completed',
    [
        $cb28,
        Text::_('PLG_ALFA_PAYMENTS_STANDARD_MSG_REFUNDED_PARTIAL') !== 'PLG_ALFA_PAYMENTS_STANDARD_MSG_REFUNDED_PARTIAL',
        $std28,
        $bookedRefund($paid28),
        $standardLog($paid28),
        (string) ($raw($paid28)['transaction_status'] ?? ''),
    ],
    [
        'recorded',
        true,
        [true, Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_MSG_REFUNDED_PARTIAL', $money(60.0)->format(), $paid28)],
        ['refund_type' => 'partial', 'refund_reason' => Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_LOG_REFUNDED_PARTIAL', $paid28)],
        ['action' => 'refund', 'refund_type' => 'partial'],
        'completed',
    ]);

$check('[RC28] (b) pin: with no chargeback the same Refund is full, flips the payment and says so',
    [
        $std28f,
        $bookedRefund($paid28f),
        $standardLog($paid28f),
        (string) ($raw($paid28f)['transaction_status'] ?? ''),
    ],
    [
        [true, Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_MSG_REFUNDED', $paid28f)],
        ['refund_type' => 'full', 'refund_reason' => Text::sprintf('PLG_ALFA_PAYMENTS_STANDARD_LOG_REFUNDED', $paid28f)],
        ['action' => 'refund', 'refund_type' => 'full'],
        'refunded',
    ]);

$check('[X0] the run left no transaction open', $transactionDepth(), 0);

// ═══ [X1] nothing left behind ═══════════════════════════════════════════════

// This run's claim rows, under the user each was recorded with or under any
// user (added 2026-09-26, review: a census that only knew keys were presented
// could not tell a claim recorded under the wrong user, or a run that committed
// no claim at all).
$runClaims = static function (bool $recordedUser) use ($db, &$owned): int {
    $count = 0;

    foreach ($owned['once'] as [$userId, $hash]) {
        $query = $db->createQuery()
            ->select('COUNT(*)')
            ->from($db->quoteName('#__alfa_action_once'))
            ->where($db->quoteName('key_hash') . ' = :hash')
            ->bind(':hash', $hash);

        if ($recordedUser) {
            $query->where($db->quoteName('id_user') . ' = :user')
                ->bind(':user', $userId, ParameterType::INTEGER);
        }

        $count += (int) $db->setQuery(query: $query)->loadResult();
    }

    return $count;
};

// Counted before the teardown removes them: every action page this run posted
// committed its claim.
$claimsBefore = [$runClaims(false), $runClaims(true)];

$teardown();

$after      = $census();
$destroyed  = [];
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
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $owned['orders']), []);

$check('[X1] non-vacuous: before the teardown this run had committed claims, every one under the user recorded for it, which the teardown deletes by',
    [$claimsBefore[0] > 0, $claimsBefore[0] === $claimsBefore[1]], [true, true]);
$check('[X1] no one-time key claim of this run is left, under any user (non-vacuous: its action pages presented keys)',
    [$owned['once'] !== [], $runClaims(false)], [true, 0]);
$check('[X1] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\nrefund-reversal-chargeback: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

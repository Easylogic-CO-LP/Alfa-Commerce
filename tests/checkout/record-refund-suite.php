<?php

/**
 * The way out of the refund block (2.1.0, P2-51b and P2-51c): Record this refund, the
 * typed amount, Reconcile to an existing refund, Duplicate or invalid report.
 *
 * THE RULES (owner, 29 September and 13 October 2026). A refund the payment provider
 * reports as made outside Alfa holds the order-wide refund block until it is booked or
 * resolved. Record this refund books the provider's exact figures through the canonical
 * refund verb (PaymentLedger::refundPayment()) with gateway_moved and no provider call:
 * with the provider's refund id when there is one, with Alfa's own report reference
 * when there is none (never an invented provider id). Only when no exact amount in the
 * order's currency can be derived does an authorised user type the amount to book,
 * with a reason. A report that adds no unbooked money is resolved, with a reason, as
 * reconciled to an existing refund of the order or as a duplicate or invalid report.
 * Every outcome is kept per report (gateway, payment, report reference); once booked or
 * resolved, a repeated report brings back neither the notice, nor an action, nor the
 * block. The gateway answers each report as {reportId, id, amount, providerAmount,
 * providerCurrency, reportedOn, status}; a malformed entry holds the block, shown with
 * what is wrong. A refund typed by hand into the payment form, and the REST settle of a
 * failed refund row, are refused while the block holds.
 *
 * The 2.1.0 fix round (P2-51d) adds: a report's status at the provider (settled or
 * pending; a pending report holds the block and is never booked as a settled refund,
 * owner ruling of 29 September 2026); facts the outcome table cannot store (not UTF-8,
 * longer than their columns) and an operator's reason over 1000 characters are refused
 * instead of failing every write; a refund recorded by hand under a reported id without
 * gateway_moved is a new refund and waits (owner ruling O5).
 *
 * The contract text as amended for 2.1.0 (c6): a refund keeps its reportId from pending to
 * settled; rule 3's time is one the provider states identically in every report; one rule
 * per provider; and rule 4, a refund request this site sent whose outcome the provider has
 * not reported in a form rules 1-3 can match, listed pending under 'request:' and the
 * request's idempotency key ([RR16]: core takes such an entry as it is).
 *
 * Re-authored for 2.1.0 P2-51e (owner ruling 39, 14 October 2026): a pending report whose exact
 * amount in the order's currency is known reserves it in the order-wide refundable pool and does
 * not block; one whose amount cannot be quantified exactly still blocks ([RR12]). A request entry
 * is ended only by its gateway: the core's two resolutions refuse it ([RR16]). The reservation
 * itself is proven by refund-reservation-suite.
 *
 * WHAT IT DRIVES. A stub gateway made by this suite (never shipped, never written to
 * disk: put into Joomla's booted-extension cache under the element 'p251bstub', and
 * installed and enabled by a plugin row in this process's own copy of the extensions
 * table, which the shop and every other process never see) reports refunds on its
 * own payment of a fixture order and reads the books the way a real gateway does (a
 * refund row of that payment under the provider's id ends the report). Then the order
 * screen's offer, the action page, the ledger's verbs, the notice layout, the payment
 * form's save and the REST settle verb are asked.
 *
 * Every arm that writes runs inside a transaction that is rolled back, but one: the
 * whole payment recorded in [RR4] commits on an order of its own, because the flip it
 * proves runs only after the staff verb's commit. The fixture orders carry the leak
 * census's mark (invfx-...@invalid) and are removed on every exit path, with the work
 * their commits owed. The orders are paid with a Standard method of the run's own
 * (harness/OwnMethods.php) and placed in a quiet status of its own
 * (harness/OwnStatuses.php), in this process's copies of their tables, and the
 * staff verbs act as the run's own Super User (harness/OwnShop.php). [X1] counts
 * every table of the site on a connection of its own (harness/BackgroundTables.php).
 *
 * The permissions and the CSRF token of the action page are proven over HTTP on a
 * throwaway site (recon/release-2.1.0/p251b/tools/u251b.sh, e2e); this suite proves
 * the POST and one-time-key rules the page applies after them.
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/record-refund-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LockedCaller.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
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

Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// The stub gateway's plugin row is written to this process's own copy of the extensions table, never to the shop's
// (tests/harness/ProcessSeam.php).
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
ProcessSeam::engage($db, 'extensions');

$pass = 0;
$fail = 0;

/**
 * @param string $label What is being asserted.
 * @param mixed  $got   What happened.
 * @param mixed  $want  What had to happen.
 */
$check = static function (string $label, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n";
    echo '    got  ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    echo '    want ', json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "The way out of the refund block (P2-51b, P2-51c)\n\n";

/**
 * A gateway of this suite's own. It reports what the suite tells it to and reads the
 * books as a real gateway does: a refund row of the payment carrying the reported id
 * ends the report. It counts how often it was asked, and records every action of its
 * own that ran: recording a reported refund must run none (no provider call).
 */
final class P251bStubGateway extends PaymentsPlugin
{
    /** @var array<int, list<array>> The provider's reports, per payment id. */
    public static array $reported = [];

    /** @var bool Report every entry, even one the books hold (a webhook repeated before the gateway matched it). */
    public static bool $ignoreBooks = false;

    /** @var \Throwable|null What the answer throws, when set. */
    public static ?\Throwable $throws = null;

    /** @var list<string> Every action of this gateway that was run. */
    public static array $executed = [];

    public function unbookedProviderRefunds(int $paymentId): array
    {
        if (self::$throws !== null) {
            throw self::$throws;
        }

        if (self::$ignoreBooks) {
            return array_values(self::$reported[$paymentId] ?? []);
        }

        return array_values(array_filter(
            self::$reported[$paymentId] ?? [],
            static fn ($refund): bool => !\is_array($refund) || !\is_string($refund['id'] ?? null)
                || PaymentLedger::findLinkedRow(paymentId: $paymentId, type: PaymentLedger::TYPE_REFUND, reference: $refund['id']) === null,
        ));
    }

    public function onGetActions($event): void
    {
        $event->add('view_details', 'Details')->readOnly();
        $event->add('refund', 'Refund')->mutating()->startsRefund();
        $event->add('refund_partial', 'Partial refund')->startsRefund();
    }

    public function onExecuteAction($event): void
    {
        self::$executed[] = (string) $event->getAction();
        $event->setError('the stub gateway ran ' . $event->getAction());
    }

    public function onOrderProcessView($event): void
    {
    }

    public function onOrderCompleteView($event): void
    {
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }
}

// The names this unit fixes.
$const = static fn (string $name, string $fallback): string => \defined(ActionRegistry::class . '::' . $name) ? (string) \constant(ActionRegistry::class . '::' . $name) : $fallback;
$recordId = 'ledger_record_refund';
$typedId = 'ledger_record_refund_typed';
$reconcileId = 'ledger_reconcile_report';
$dismissId = 'ledger_dismiss_report';
$field = 'report';
$table = $p . 'alfa_refund_report_outcomes';
$resolveRight = 'alfa.orders.refund.resolve';

// The refusal of the block, agreed with the payments session, reworded in 2.1.0 (P2-51c).
$agreed = 'the payment provider has reported refunds of payment #%1$d that the books do not hold, each listed with its amount and the time it was reported: %2$s. No new refund is sent until each one is recorded with Record this refund on this payment, or resolved there as reconciled to an existing refund or as a duplicate or invalid report';
$listOf = static fn (array $refunds): string => implode('; ', array_map(static fn (array $r): string => ($r['id'] ?? '[' . $r['reportId'] . ']') . ' (' . ($r['amount']?->format() ?? $r['providerAmount'] . ' ' . $r['providerCurrency']) . ', ' . $r['reportedOn'] . ')', $refunds));
$refOf = static fn (array $r): string => $r['id'] ?? Text::sprintf('COM_ALFA_REPORT_NO_ID', $r['reportId']);

$public = static fn (string $class, string $method): bool => method_exists($class, $method) && (new \ReflectionMethod($class, $method))->isPublic();
$absent = static fn (string $verb): array => ['outcome' => $verb . '() does not exist', 'refund_id' => 0, 'reason' => '', 'amount' => 0.0];
$record = static fn (int $paymentId, string $reportId): array => $public(PaymentLedger::class, 'recordReportedRefund') ? PaymentLedger::recordReportedRefund($paymentId, $reportId) : $absent('recordReportedRefund');
$recordTyped = static fn (int $paymentId, string $reportId, Money $amount, string $reason): array => $public(PaymentLedger::class, 'recordReportedRefundTyped') ? PaymentLedger::recordReportedRefundTyped($paymentId, $reportId, $amount, $reason) : $absent('recordReportedRefundTyped');
$reconcile = static fn (int $paymentId, string $reportId, int $refundId, string $reason): array => $public(PaymentLedger::class, 'reconcileReportedRefund') ? PaymentLedger::reconcileReportedRefund($paymentId, $reportId, $refundId, $reason) : $absent('reconcileReportedRefund');
$dismiss = static fn (int $paymentId, string $reportId, string $reason): array => $public(PaymentLedger::class, 'dismissReportedRefund') ? PaymentLedger::dismissReportedRefund($paymentId, $reportId, $reason) : $absent('dismissReportedRefund');
$refusalOf = static fn (int $orderId): ?string => PaymentLedger::refundStartRefusal(orderId: $orderId);
$hasTable = (string) $db->setQuery("SHOW TABLES LIKE '{$table}'")->loadResult() !== '';

// Fixtures.
$run = bin2hex(random_bytes(3));
$shopCurrency = Currency::getDefault();
// The orders' line is a product of the run's own (OwnProduct, made below once the teardown is registered): a copy of
// the catalogue presence of the shop's first published, priced product that tracks no stock. The shop's product is
// only read.
$shopItemId = (int) $db->setQuery(
    "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1
       AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id) ORDER BY i.id",
)->loadResult();
$itemId = 0;
// The status the run's orders are placed in: a quiet one of the run's own (OwnStatuses), in this process's copies of
// the status tables, never the shop's.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
$quietStatus = OwnStatuses::make($db, 'record-refund quiet');
// The run's own Standard method that maps no order status to a refunded payment, in this process's copies of the
// method tables (OwnMethods), before the first fixture; the shipping method engage() asks for is never used.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
[$methodId] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'record-refund payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'record-refund carrier', 'params' => []],
);
// The staff verbs act as the run's own Super User, never as a person of the shop.
$superId = OwnShop::superUser($db, 'record-refund');

$standardLogTable = (string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult();

// Teardown, registered before the first fixture row.
$torn = false;
$orders = [];
$onceClaims = [];
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use (&$db, &$p, &$orders, &$onceClaims, &$superId, &$userInfoMark, &$standardLogTable, &$torn, $hasTable, $table, $since): void {
    if ($torn) {
        return;
    }

    $failed = false;
    $guarded = static function (callable $statement) use (&$failed): void {
        try {
            $statement();
        } catch (\Throwable $e) {
            $failed = true;
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };

    $owned = array_values(array_unique(array_map('intval', $orders)));
    $addresses = [];

    if ($owned !== []) {
        $list = implode(',', $owned);
        $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
             UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
        )->loadColumn() ?: []), static fn (int $id): bool => $id > $userInfoMark));

        if ($hasTable) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$table}` WHERE id_order IN ({$list})")->execute());
        }

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $t) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$t}` WHERE id_order IN ({$list})")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id_order IN ({$list})")->execute());
        $keys = implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $owned));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$keys})")->execute());
        // p262 delta: the notices core raises for settled provider refunds the books do not hold, of these orders.
        $urls = implode(',', array_map(static fn (int $id): string => $db->quote('index.php?option=com_alfa&task=order.edit&id=' . $id), $owned));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE 'payments.unbooked.%' AND url IN ({$urls})")->execute());

        if ($standardLogTable !== '') {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$standardLogTable}` WHERE id_order IN ({$list})")->execute());
        }

        // The work the run's committed changes owed after their commit (singles, notices), with the orders.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute());
    }

    // The run's product, after the orders that named it: its rows, its stock ledger and its location, by their ids.
    $guarded(static fn () => OwnProduct::cleanup(db: $db));

    if ($addresses !== []) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute());
    }

    foreach ($onceClaims as $hash) {
        $userId = $superId;
        $query = $db->createQuery()
            ->delete($db->quoteName('#__alfa_action_once'))
            ->where($db->quoteName('id_user') . ' = :user')
            ->where($db->quoteName('key_hash') . ' = :hash')
            ->bind(':user', $userId, ParameterType::INTEGER)
            ->bind(':hash', $hash);
        $guarded(static fn () => $db->setQuery(query: $query)->execute());
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    $torn = !$failed;
};

register_shutdown_function($teardown);

// The census: every table of the site, on a connection of the census's own, which never counts this process's copies.
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rrf' . bin2hex(random_bytes(4))) : 0;

$makeOrder = static function (string $tag) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => 0,
        'customer_is_guest' => 1,
        'customer_name' => 'Record Refund ' . $tag,
        'customer_email' => 'invfx-rr-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) $shopCurrency->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'record-refund-suite',
        'deduct_stock' => false,
        'lines' => [[
            'id_item' => $itemId,
            'quantity' => 1,
            'total_price_tax_excl' => 40.0,
            'total_price_tax_incl' => 40.0,
        ]],
    ]);
    $orders[] = (int) $made->orderId;
    // A provider word inside a caller's transaction is refused; this suite's arms run their words inside transactions
    // it rolls back, so the run's own orders stand where core's locked staff verb stands (harness/LockedCaller.php).
    \LockedCaller::adopt(orderId: (int) $made->orderId);

    return (int) $made->orderId;
};

$payStandard = static fn (int $orderId, string $tag, float $amount = 20.0): int => (int) PaymentLedger::create([
    'id_order' => $orderId,
    'payment_type' => 'payment',
    'transaction_status' => 'completed',
    'amount' => $amount,
    'id_payment_method' => $methodId,
    'payment_method' => 'Record refund ' . $tag,
    'transaction_id' => 'RR-' . $run . '-' . $tag,
]);

// A payment of the stub gateway, or of another class: a completed payment whose
// recorded method element is the stub's (so the core boots the stub for it, as it
// boots any gateway), or the customer's credit.
$payAs = static function (int $orderId, string $tag, string $element, float $amount) use ($db, $p, $payStandard): int {
    $id = $payStandard($orderId, $tag, $amount);
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET payment_method_type = " . $db->quote($element) . " WHERE id = {$id}")->execute();

    return $id;
};

$ready = $itemId > 0 && $quietStatus > 0 && $methodId > 0 && $superId > 0;

if (!$ready) {
    $check('[RR0] fixtures: this install can host the suite', ['item' => $itemId, 'quiet' => $quietStatus, 'standard' => $methodId, 'super' => $superId], 'every value positive');
    $teardown();
    echo "\nrecord-refund: {$pass} passed, {$fail} failed\n";

    exit(1);
}

// "mixed" (40.00): a Standard payment of 10.00, a stub payment of 20.00 (the reporting
// one) and a credit row of 10.00.
$orderMixed = $makeOrder('mixed');
$standardId = $payStandard($orderMixed, 'S1', 10.0);
$stubId = $payAs($orderMixed, 'G1', 'p251bstub', 20.0);
$creditId = $payAs($orderMixed, 'C1', 'credit', 10.0);

// "other": an order nothing is reported on.
$orderOther = $makeOrder('other');
$otherId = $payStandard($orderOther, 'S2');

$stub = new P251bStubGateway(['name' => 'p251bstub', 'type' => 'alfa-payments', 'params' => '{}']);
$stub->setApplication($app);
ExtensionHelper::$extensions[PluginInterface::class]['p251bstub:alfa-payments'] = $stub;
// The core asks a payment plugin only when it is installed and Joomla lists it as enabled for the request: the stub is
// given its own row, enabled and public, named by its element, in this process's copy of the extensions table. The
// list of enabled plugins this process already read is dropped and read again now, under the run's guest identity.
ProcessSeam::insert('extensions', [
    'package_id' => 0, 'name' => 'p251bstub', 'type' => 'plugin', 'element' => 'p251bstub', 'folder' => 'alfa-payments',
    'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
    'manifest_cache' => '{}', 'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
]);
(new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
PluginHelper::getPlugin('alfa-payments');

$status = static fn (int $id): string => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$refundRows = static fn (int $paymentId): array => $db->setQuery(
    "SELECT id, id_order, payment_type, transaction_status, amount, transaction_id, refund_type, refund_reason, id_payment_method
       FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$paymentId} AND payment_type = 'refund' ORDER BY id",
)->loadAssocList() ?: [];
$orderRefunds = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund'")->loadResult();
$outcomes = static fn (int $paymentId): array => $hasTable ? ($db->setQuery(
    "SELECT plugin_folder, plugin_element, id_payment, id_order, report_id, outcome, id_refund_row, amount_typed, booked_amount, booked_currency,
            provider_refund_id, provider_amount, provider_currency, reported_on, reason, id_user
       FROM `{$table}` WHERE id_payment = {$paymentId} ORDER BY id",
)->loadAssocList() ?: []) : [];
$untouched = static fn (): array => ['refund rows' => $orderRefunds($orderMixed), 'stub' => $status($stubId), 'standard' => $status($standardId), 'outcomes' => \count($outcomes($stubId))];
$clean = ['refund rows' => 0, 'stub' => 'completed', 'standard' => 'completed', 'outcomes' => 0];

$check(
    '[RR0] non-vacuous: two fixture orders; the mixed one holds a completed Standard payment, a completed payment of the stub gateway (20.00) and a credit row; the core boots the stub for its element',
    [
        [$status($standardId), $status($stubId), $status($creditId), $status($otherId)],
        (string) $db->setQuery("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$stubId}")->loadResult(),
        $app->bootPlugin('p251bstub', 'alfa-payments') === $stub,
        AlfaPluginHelper::get()->isAvailable(PluginId::from('alfa-payments', 'p251bstub')),
        PaymentLedger::refundableRemainder($stubId)->getAmount(),
    ],
    [['completed', 'completed', 'completed', 'completed'], 'p251bstub', true, true, 20.0],
);

$isolated = static function (callable $arm) use ($db) {
    $db->transactionStart(false);

    try {
        return $arm();
    } finally {
        $db->transactionRollback(false);
    }
};

// The Super User, and an operator who may edit orders but holds no right to resolve reports.
$editorOnly = new class ($superId) extends User {
    public function authorise($action, $assetname = null)
    {
        return $action !== 'alfa.orders.refund.resolve' && parent::authorise($action, $assetname);
    }
};

$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$offer = static function (int $paymentId, ?User $as = null) use ($model, $app, $superId): array {
    $app->loadIdentity($as ?? new User($superId));

    try {
        $m = $model();
        $payment = $m->getPaymentData($paymentId);

        return ActionRegistry::getPaymentActions(payment: $payment, order: $m->getItem((int) $payment->id_order));
    } finally {
        $app->loadIdentity(new User(0));
    }
};
$ids = static fn (array $actions): array => array_map(static fn ($action): string => (string) $action->id, $actions);
$reportActions = static fn (int $paymentId, ?User $as = null): array => array_values(array_map(
    static fn ($action): string => $action->id . ':' . ($action->data[$field] ?? ''),
    array_filter($offer($paymentId, $as), static fn ($action): bool => \in_array($action->id, [$recordId, $typedId, $reconcileId, $dismissId], true)),
));
$refundIds = static fn (array $actions): array => array_values(array_intersect($ids($actions), ['refund', 'refund_partial']));

$page = static function (int $paymentId, string $action, array $extra = [], string $method = 'POST', bool $withKey = true) use ($app, $superId, $db, &$onceClaims): array {
    $once = bin2hex(random_bytes(8));
    $hash = hash(algo: 'sha256', data: $once);
    $onceClaims[] = $hash;
    $_SERVER['REQUEST_METHOD'] = $method;
    $app->loadIdentity(new User($superId));
    $event = null;

    try {
        $result = ActionRegistry::resolveActionPage(new Input(['group' => 'alfa-payments', 'payment_id' => $paymentId, 'action' => $action] + ($withKey ? ['once' => $once] : []) + $extra));
        $event = $result['event'];
        $out = ['message' => (string) $event->getMessage(), 'success' => (bool) $event->isSuccess(), 'reload' => (bool) $event->getRefresh(), 'layout' => (string) $event->getLayout()];
    } catch (\Throwable $e) {
        $out = ['message' => \get_class($e) . ': ' . $e->getMessage(), 'success' => false, 'reload' => false, 'layout' => ''];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $app->loadIdentity(new User(0));
    }

    $out['key used'] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$db->getPrefix()}alfa_action_once` WHERE key_hash = " . $db->quote($hash))->loadResult() > 0;
    $out['html'] = $event !== null && $event->getLayout() !== ''
        ? PluginLayoutHelper::pluginLayout('alfa-payments', ActionRegistry::LEDGER_LAYOUT_OWNER, $event->getLayout())->render($event->getLayoutData())
        : '';

    return $out;
};
$short = static fn (array $answer): array => array_diff_key($answer, ['html' => 1, 'layout' => 1]);

$notice = static function (int $orderId) use ($public): string {
    if (!$public(PaymentLedger::class, 'unbookedProviderRefunds')) {
        return 'PaymentLedger::unbookedProviderRefunds() is not public';
    }

    return trim(LayoutHelper::render('order.unbooked_refunds', ['unbooked' => PaymentLedger::unbookedProviderRefunds(orderId: $orderId), 'currency' => Currency::getDefault()], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'));
};
$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

// The payment form's save, as the order screen's payment popup posts it.
$typed = static function (array $data) use ($app, $model, $superId): array {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User($superId));

    try {
        $saved = $model()->saveOrderPayment($data);
    } catch (\Throwable $e) {
        $saved = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $app->loadIdentity(new User(0));
    }

    return ['saved' => $saved, 'messages' => array_values(array_map(static fn (array $m): string => (string) $m['message'], array_filter($app->getMessageQueue(true), static fn (array $m): bool => \in_array((string) ($m['type'] ?? ''), ['error', 'warning'], true)))) /* p262 r3: core sentences only */];
};
$handRefund = static fn (int $orderId, string $reference): array => [
    'id' => 0,
    'id_order' => $orderId,
    'payment_type' => 'refund',
    'transaction_status' => 'refunded',
    'amount' => '5.00',
    'id_payment_method' => $methodId,
    'transaction_id' => $reference,
    'refund_reason' => 'record-refund-suite: typed by hand',
];

// The REST settle verb, with its JSON:API answer stubbed (it runs after the books are decided).
final class P251bSettleProbeController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
{
    /** @var string */
    protected $name = 'orders';

    public function displayItem($id = null)
    {
        return $this;
    }
}

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$settle = static function (int $orderId, int $paymentId, array $body) use ($app, $factory, $superId): array {
    $input = new Input([]);
    $input->post->set('id', $orderId);
    $input->post->set('paymentId', $paymentId);
    $input->set('data', $body);
    $controller = new P251bSettleProbeController([], $factory, $app, $input);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $app->loadIdentity(new User($superId));

    try {
        $controller->execute('settlePayment');

        return ['class' => '', 'code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        return ['class' => \get_class($e), 'code' => (int) $e->getCode(), 'message' => $e->getMessage()];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $app->loadIdentity(new User(0));
    }
};

$money = static fn (float $amount): Money => Money::of($amount, $shopCurrency);
$code = $shopCurrency->getCode();
$foreignCode = $code === 'USD' ? 'GBP' : 'USD';
$entry = static fn (string $reportId, ?string $id, ?Money $amount, string $providerAmount, string $providerCurrency, string $reportedOn, string $status = 'settled'): array => [
    'reportId' => $reportId, 'id' => $id, 'amount' => $amount, 'providerAmount' => $providerAmount, 'providerCurrency' => $providerCurrency, 'reportedOn' => $reportedOn, 'status' => $status,
];
// A: an exact refund with the provider's id. N: an exact refund the provider gave no id for.
// F: a refund stated in another currency (no exact amount). B: a second exact refund.
$A = $entry('rpt-' . $run . '-A', 're_rr' . $run . '_A', $money(5.0), '5.00', $code, '2026-10-13 14:00');
$N = $entry('rpt-' . $run . '-N', null, $money(4.0), '4.00', $code, '2026-10-13 14:10');
$F = $entry('rpt-' . $run . '-F', 're_rr' . $run . '_F', null, '21.70', $foreignCode, '2026-10-13 14:20');
$B = $entry('rpt-' . $run . '-B', 're_rr' . $run . '_B', $money(1.5), '1.50', $code, '2026-10-13 14:30');
$reported = static function (array ...$entries) use ($stubId): void {
    P251bStubGateway::$reported = [$stubId => $entries];
};
$lifted = static fn (): array => [$refusalOf($orderMixed), $notice($orderMixed), $reportActions($stubId), $refundIds($offer($standardId))];
$liftedWant = [null, '', [], ['refund', 'refund_partial']];

// [RR1] the contract.
echo "[RR1] the contract\n";

$signature = static function (string $method) use ($public): ?array {
    if (!$public(PaymentLedger::class, $method)) {
        return null;
    }

    $r = new \ReflectionMethod(PaymentLedger::class, $method);

    return [$r->isStatic(), array_map(static fn (\ReflectionParameter $param): string => $param->getType() . ' $' . $param->getName() . ($param->isDefaultValueAvailable() ? ' =' : ''), $r->getParameters()), (string) $r->getReturnType()];
};
$check(
    '[RR1] the ledger\'s verbs: record, record with a typed amount, reconcile to an existing refund, dismiss as duplicate or invalid; all public and static, keyed by the payment and the report, no default parameters',
    [$signature('recordReportedRefund'), $signature('recordReportedRefundTyped'), $signature('reconcileReportedRefund'), $signature('dismissReportedRefund')],
    [
        [true, ['int $paymentId', 'string $reportId'], 'array'],
        [true, ['int $paymentId', 'string $reportId', Money::class . ' $amount', 'string $reason'], 'array'],
        [true, ['int $paymentId', 'string $reportId', 'int $refundId', 'string $reason'], 'array'],
        [true, ['int $paymentId', 'string $reportId', 'string $reason'], 'array'],
    ],
);
$check(
    '[RR1] the readers are public; the action ids and the field the buttons post are fixed',
    [
        $public(PaymentLedger::class, 'unbookedProviderRefunds'),
        $public(PaymentLedger::class, 'unbookedProviderRefundsOfPayment'),
        $public(PaymentLedger::class, 'reconcilableRefunds'),
        [$const('RECORD_REFUND', ''), $const('RECORD_REFUND_TYPED', ''), $const('RECONCILE_REPORT', ''), $const('DISMISS_REPORT', ''), $const('REPORT_FIELD', '')],
    ],
    [true, true, true, [$recordId, $typedId, $reconcileId, $dismissId, $field]],
);

$columns = $hasTable ? array_keys($db->getTableColumns('#__alfa_refund_report_outcomes')) : [];
$keys = $hasTable ? array_values(array_unique(array_map(static fn ($k): string => $k->Key_name . ($k->Non_unique ? '' : ' unique'), $db->setQuery("SHOW INDEX FROM `{$table}`")->loadObjectList()))) : [];
$check(
    '[RR1] the outcome of each report is kept in a core table: keyed by the gateway, the payment and the report reference (unique), the linked refund row unique, the provider facts, the booked figure, the reason, the user and the time',
    [$columns, $keys],
    [
        ['id', 'plugin_folder', 'plugin_element', 'id_payment', 'id_order', 'report_id', 'report_id_hash', 'outcome', 'id_refund_row', 'amount_typed', 'booked_amount', 'booked_currency', 'provider_refund_id', 'provider_amount', 'provider_currency', 'reported_on', 'reason', 'id_user', 'created'],
        ['PRIMARY unique', 'uq_report unique', 'uq_refund_row unique', 'idx_order'],
    ],
);

$actions = array_map(static fn ($action): string => (string) $action->name, Access::getActionsFromFile(JPATH_ADMINISTRATOR . '/components/com_alfa/access.xml') ?: []);
$rules = implode('|', $db->setQuery("SELECT rules FROM `{$p}assets` WHERE name IN ('root.1', 'com_alfa')")->loadColumn() ?: []);
$check(
    '[RR1] a new right, Orders: Resolve provider refund reports, declared beside the other order rights and granted to no group',
    [\in_array($resolveRight, $actions, true), array_search($resolveRight, $actions, true) === array_search('alfa.orders.delete', $actions, true) + 1, str_contains($rules, $resolveRight)],
    [true, true, false],
);

$textKeys = ['COM_ALFA_RECORD_REFUND', 'COM_ALFA_RECORD_REFUND_TYPED', 'COM_ALFA_RECONCILE_REPORT', 'COM_ALFA_DISMISS_REPORT', 'COM_ALFA_REPORT_NO_ID',
    'COM_ALFA_RECORD_REFUND_TIP', 'COM_ALFA_RECORD_REFUND_CONFIRM', 'COM_ALFA_RECORD_REFUND_REASON', 'COM_ALFA_RECORD_REFUND_REASON_TYPED',
    'COM_ALFA_RECORD_REFUND_DONE', 'COM_ALFA_RECORD_REFUND_FAILED', 'COM_ALFA_REPORT_ALREADY', 'COM_ALFA_REPORT_OUTCOME_RECORDED',
    'COM_ALFA_REPORT_OUTCOME_RECONCILED', 'COM_ALFA_REPORT_OUTCOME_DISMISSED', 'COM_ALFA_REPORT_OUTCOME_BOOKED', 'COM_ALFA_RECORD_REFUND_NOT_PAYMENT',
    'COM_ALFA_REPORT_NONE', 'COM_ALFA_REPORT_NOT_REPORTED', 'COM_ALFA_RECORD_REFUND_AMOUNT_UNKNOWN', 'COM_ALFA_RECORD_REFUND_AMOUNT_EXACT',
    'COM_ALFA_RECORD_REFUND_UNREAD', 'COM_ALFA_REPORT_REASON_MISSING', 'COM_ALFA_REPORT_REFUND_NOT_CANDIDATE', 'COM_ALFA_REPORT_RESOLVE_FAILED',
    'COM_ALFA_REPORT_RECONCILED_DONE', 'COM_ALFA_REPORT_DISMISSED_DONE', 'COM_ALFA_REPORT_FORM_PROVIDER', 'COM_ALFA_REPORT_FORM_REFERENCE',
    'COM_ALFA_REPORT_FORM_REPORTED', 'COM_ALFA_REPORT_FORM_AMOUNT', 'COM_ALFA_REPORT_FORM_REASON', 'COM_ALFA_REPORT_TYPED_INTRO',
    'COM_ALFA_REPORT_RECONCILE_INTRO', 'COM_ALFA_REPORT_RECONCILE_NONE', 'COM_ALFA_REPORT_RECONCILE_ROW', 'COM_ALFA_REPORT_DISMISS_INTRO',
    'COM_ALFA_UNBOOKED_REFUNDS_TITLE', 'COM_ALFA_UNBOOKED_REFUNDS_INTRO', 'COM_ALFA_UNBOOKED_REFUNDS_ITEM', 'COM_ALFA_UNBOOKED_REFUNDS_ITEM_UNKNOWN',
    'COM_ALFA_UNBOOKED_REFUNDS_UNREAD', 'COM_ALFA_PAYMENT_REFUND_TYPED_BLOCKED', 'COM_ALFA_ACCESS_ORDERS_REFUND_RESOLVE', 'COM_ALFA_ACCESS_ORDERS_REFUND_RESOLVE_DESC'];
$en = parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: [];
$el = is_file(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini') ? (parse_ini_file(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini') ?: []) : [];
$check(
    '[RR1] every text in en-GB (plain ASCII) and in the Greek file, translated',
    array_values(array_filter(array_map(static fn (string $key): ?string => isset($en[$key]) && !preg_match('/[^\x20-\x7E]/', $en[$key]) && isset($el[$key]) && $el[$key] !== $en[$key] ? null : $key, $textKeys))),
    [],
);
$check(
    '[RR1] the block\'s sentence, reworded with its placeholders kept, points to Record this refund and the resolutions, never to a row typed by hand',
    [Text::_('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND'), isset($el['COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND']) && substr_count($el['COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND'], '%1$d') === 1 && substr_count($el['COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND'], '%2$s') === 1],
    [$agreed, true],
);

// [RR2] the answer's shape.
echo "\n[RR2] the gateway's answer, checked entry by entry\n";

$reported($A, $N, $F);
$check(
    '[RR2] well-formed entries are listed in the gateway\'s order: with the provider id, without one (shown by the report reference), and in another currency (shown as the provider stated it)',
    $refusalOf($orderMixed),
    sprintf($agreed, $stubId, $listOf([$A, $N, $F])),
);

$bad = [
    ['id' => 're_x'],
    $entry('', 're_y', $money(1.0), '1.00', $code, 't'),
    ['reportId' => 'rpt-' . $run . '-E', 'id' => '', 'amount' => $money(1.0), 'providerAmount' => '1.00', 'providerCurrency' => $code, 'reportedOn' => 't', 'status' => 'settled'],
    $entry('rpt-' . $run . '-C', 're_z', Money::of(1.0, Currency::loadByCode($code === 'EUR' ? 'USD' : 'EUR')), '1.00', 'XXX', 't'),
    ['reportId' => 'rpt-' . $run . '-P', 'id' => null, 'amount' => null, 'reportedOn' => 't'],
    $entry('rpt-' . $run . '-S', 're_s', $money(1.0), '1.00', $code, 't', 'refunded'),
];
$reported($A, ...$bad);
$problems = 'report ?: no reportId, no amount, no providerAmount, no providerCurrency, no reportedOn, no status; report ?: no reportId; report rpt-' . $run . '-E: id is neither null nor a provider refund id; report rpt-' . $run . '-C: amount is in ' . ($code === 'EUR' ? 'USD' : 'EUR') . ', not in the order\'s ' . $code . '; report rpt-' . $run . '-P: no providerAmount, no providerCurrency, no status; report rpt-' . $run . '-S: status is neither \'settled\' nor \'pending\'';
$check(
    '[RR2] a malformed entry holds the block, said with what is wrong in each (a status missing or neither settled nor pending included); the well-formed one beside it is still listed and can still be recorded',
    [$refusalOf($orderMixed), $reportActions($stubId)],
    [sprintf($agreed, $stubId, $listOf([$A])) . '; ' . Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $stubId, $problems), [$recordId . ':' . $A['reportId'], $reconcileId . ':' . $A['reportId'], $dismissId . ':' . $A['reportId']]],
);
$check(
    '[RR2] the notice shows what is wrong, and recording the good one leaves the block on the malformed ones',
    [str_contains($notice($orderMixed), $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_UNREAD', $stubId, $problems))), $isolated(static fn (): bool => $record($stubId, $A['reportId'])['outcome'] === PaymentLedger::OUTCOME_OK && $refusalOf($orderMixed) === Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $stubId, $problems))],
    [true, true],
);

// [RR3] the offer.
echo "\n[RR3] what the order screen offers, and to whom\n";

$reported();
$check('[RR3] nothing reported: no report action anywhere, and Refund is offered on the stub payment', [$reportActions($stubId), $reportActions($standardId), $refundIds($offer($stubId))], [[], [], ['refund', 'refund_partial']]);

$reported($A, $N, $F, $A);
$check(
    '[RR3] the Super User: Record this refund for each exact report (with or without the provider id), Record this refund with an amount to enter for the one in another currency, and both resolutions for every report; a report listed twice once',
    $reportActions($stubId),
    [
        $recordId . ':' . $A['reportId'], $reconcileId . ':' . $A['reportId'], $dismissId . ':' . $A['reportId'],
        $recordId . ':' . $N['reportId'], $reconcileId . ':' . $N['reportId'], $dismissId . ':' . $N['reportId'],
        $typedId . ':' . $F['reportId'], $reconcileId . ':' . $F['reportId'], $dismissId . ':' . $F['reportId'],
    ],
);
$check(
    '[RR3] an operator who may edit orders but not resolve reports: Record this refund for the exact ones only',
    $reportActions($stubId, $editorOnly),
    [$recordId . ':' . $A['reportId'], $recordId . ':' . $N['reportId']],
);

// The form an action opens is the layout its action page answers when the order screen's button opens it: an action
// that writes at once is submitted (POST, a one-time key), any other is opened with a GET. Rolled back, so Record this
// refund books nothing here.
$formOf = static fn (int $paymentId, object $action): string => $isolated(
    static fn (): string => $page($paymentId, (string) $action->id, (array) $action->data, $action->mutates ? 'POST' : 'GET')['layout'],
);
$shape = static function (array $actions, string $id, string $report) use ($field, $formOf, $stubId): ?array {
    foreach ($actions as $action) {
        if ($action->id === $id && ($action->data[$field] ?? null) === $report) {
            return ['mutates' => $action->mutates, 'confirm' => $action->requires_confirmation, 'starts refund' => $action->starts_refund, 'posts' => $action->data, 'form' => $formOf($stubId, $action), 'label' => $action->label];
        }
    }

    return null;
};
$offered = $offer($stubId);
$check(
    '[RR3] Record this refund posts the report reference and nothing else, submitted (POST and a one-time key) after a confirmation naming the provider\'s figures; the typed and the resolutions open a form; none of them starts a refund',
    [
        $shape($offered, $recordId, $A['reportId']),
        $shape($offered, $typedId, $F['reportId']),
        $shape($offered, $reconcileId, $F['reportId']),
        $shape($offered, $dismissId, $F['reportId']),
    ],
    [
        ['mutates' => true, 'confirm' => true, 'starts refund' => false, 'posts' => [$field => $A['reportId']], 'form' => '', 'label' => Text::sprintf('COM_ALFA_RECORD_REFUND', $A['amount']->format())],
        ['mutates' => false, 'confirm' => false, 'starts refund' => false, 'posts' => [$field => $F['reportId']], 'form' => 'action_refund_report', 'label' => Text::_('COM_ALFA_RECORD_REFUND_TYPED')],
        ['mutates' => false, 'confirm' => false, 'starts refund' => false, 'posts' => [$field => $F['reportId']], 'form' => 'action_refund_report', 'label' => Text::_('COM_ALFA_RECONCILE_REPORT')],
        ['mutates' => false, 'confirm' => false, 'starts refund' => false, 'posts' => [$field => $F['reportId']], 'form' => 'action_refund_report', 'label' => Text::_('COM_ALFA_DISMISS_REPORT')],
    ],
);
$confirmN = null;

foreach ($offered as $action) {
    if ($action->id === $recordId && ($action->data[$field] ?? null) === $N['reportId']) {
        $confirmN = $action->confirmation_message;
    }
}

$check(
    '[RR3] the confirmation of a report without a provider id names it by its report reference, never an invented provider id',
    $confirmN,
    Text::sprintf('COM_ALFA_RECORD_REFUND_CONFIRM', $refOf($N), $N['amount']->format(), $stubId, $N['reportedOn']),
);
$check(
    '[RR3] it is the reporting payment\'s alone: the Standard payment and the credit row offer none',
    [$reportActions($standardId), $reportActions($creditId)],
    [[], []],
);
$check(
    '[RR3] the typed path and the resolutions need the new right on the action page, as well as orders: edit; Record this refund needs orders: edit',
    array_map(static fn (string $action): ?array => ActionRegistry::actionPagePermissions(new Input(['group' => 'alfa-payments', 'action' => $action])), [$recordId, $typedId, $typedId . '_do', $reconcileId, $reconcileId . '_do', $dismissId, $dismissId . '_do']),
    array_merge(
        [[['section' => 'orders', 'action' => 'edit']]],
        array_fill(0, 6, [['section' => 'orders', 'action' => 'edit'], ['section' => 'orders', 'action' => 'refund.resolve']]),
    ),
);

// [RR4] Record this refund.
echo "\n[RR4] Record this refund: the provider's exact figures\n";

$reported($A);
P251bStubGateway::$executed = [];
$R = $isolated(static fn (): array => [$page($stubId, $recordId, [$field => $A['reportId']]), $refundRows($stubId), $status($stubId), $outcomes($stubId), $lifted(), P251bStubGateway::$executed]);
$row = $R[1][0] ?? [];
$check(
    '[RR4] with the provider id: recorded through the action page, the result says what and that nothing was sent to the provider, the page reloads, the key is used',
    $short($R[0]),
    ['message' => Text::sprintf('COM_ALFA_RECORD_REFUND_DONE', $A['id'], $A['amount']->format(), $stubId), 'success' => true, 'reload' => true, 'key used' => true],
);
$check(
    '[RR4] one refund row, linked, under the provider id byte for byte, exactly 5.00, partial, refunded, the payment\'s method, the reason; the payment stays completed; no gateway action ran',
    [\count($R[1]), (int) ($row['id_order'] ?? 0), $row['transaction_id'] ?? null, $row['amount'] ?? null, $row['refund_type'] ?? null, $row['transaction_status'] ?? null, (int) ($row['id_payment_method'] ?? 0), $row['refund_reason'] ?? null, $R[2], $R[5]],
    [1, $orderMixed, $A['id'], '5.00000000', 'partial', 'refunded', $methodId, Text::sprintf('COM_ALFA_RECORD_REFUND_REASON', $A['reportedOn']), 'completed', []],
);
$check(
    '[RR4] its outcome is kept: recorded, the refund row, the provider facts, the booked figure, not typed, the user',
    array_map(static fn (array $o): array => array_diff_key($o, ['reason' => 1]), $R[3]),
    [['plugin_folder' => 'alfa-payments', 'plugin_element' => 'p251bstub', 'id_payment' => $stubId, 'id_order' => $orderMixed, 'report_id' => $A['reportId'], 'outcome' => 'recorded', 'id_refund_row' => (int) ($row['id'] ?? 0), 'amount_typed' => 0, 'booked_amount' => '5.00000000', 'booked_currency' => $code, 'provider_refund_id' => $A['id'], 'provider_amount' => '5.00', 'provider_currency' => $code, 'reported_on' => $A['reportedOn'], 'id_user' => $superId]],
);
$check('[RR4] the block lifts (it was the only report): no refusal, no notice, no report action, Refund back', $R[4], $liftedWant);

$reported($N);
$R = $isolated(static fn (): array => [$page($stubId, $recordId, [$field => $N['reportId']]), $refundRows($stubId), array_column($outcomes($stubId), 'outcome'), $lifted()]);
$check(
    '[RR4] without a provider id: booked exactly 4.00 through the same verb, the refund row carries no provider id (none invented), the outcome is kept under the report reference, the block lifts',
    [$short($R[0]), array_map(static fn (array $r): array => [$r['amount'], $r['transaction_id']], $R[1]), $R[2], $R[3]],
    [['message' => Text::sprintf('COM_ALFA_RECORD_REFUND_DONE', $refOf($N), $N['amount']->format(), $stubId), 'success' => true, 'reload' => true, 'key used' => true], [['4.00000000', null]], ['recorded'], $liftedWant],
);

$reported($A, $B);
$R = $isolated(static function () use ($page, $stubId, $recordId, $field, $A, $B, $refusalOf, $orderMixed, $offer, $refundIds, $standardId, $agreed, $listOf): array {
    $first = $page($stubId, $recordId, [$field => $A['reportId']])['success'];
    $between = [$refusalOf($orderMixed) === sprintf($agreed, $stubId, $listOf([$B])), $refundIds($offer($standardId))];
    $second = $page($stubId, $recordId, [$field => $B['reportId']])['success'];

    return [$first, $between, $second, $refusalOf($orderMixed), $refundIds($offer($standardId))];
});
$check('[RR4] two reports: the first recorded leaves the block on the second alone; the last lifts it', $R, [true, [true, []], true, null, ['refund', 'refund_partial']]);

// The flip of a payment that Record this refund covers, and its status automation, wait for the outermost commit of
// the staff verb, whatever transaction it runs in: this arm runs the verb as staff run it, outside any transaction, on
// an order of its own.
$orderWhole = $makeOrder('whole');
$wholeId = $payAs($orderWhole, 'G9', 'p251bstub', 20.0);
$whole = $entry('rpt-' . $run . '-W', 're_rr' . $run . '_W', $money(20.0), '20.00', $code, '2026-10-13 16:00');
P251bStubGateway::$reported = [$wholeId => [$whole]];
$R = [$record($wholeId, $whole['reportId'])['outcome'], array_column($refundRows($wholeId), 'refund_type'), $status($wholeId)];
P251bStubGateway::$reported = [];
$check('[RR4] a reported refund of the whole payment is recorded as the canonical verb records any: full, the payment refunded once the verb has committed', $R, [PaymentLedger::OUTCOME_OK, ['full'], 'refunded']);

$reported($F);
$R = $isolated(static fn (): array => [$record($stubId, $F['reportId']), $untouched()]);
$check(
    '[RR4] Record this refund does not take a report without an exact amount: refused, saying what to do, nothing written',
    [$R[0]['outcome'], $R[0]['reason'], $R[1]],
    [PaymentLedger::OUTCOME_REFUSED, Text::sprintf('COM_ALFA_RECORD_REFUND_AMOUNT_UNKNOWN', $refOf($F), $F['providerAmount'], $F['providerCurrency'], $code), $clean],
);

// [RR5] the typed amount.
echo "\n[RR5] Record this refund with an amount to enter (a report in another currency)\n";

$reported($F);
$R = $page($stubId, $typedId, [$field => $F['reportId']], 'GET');
$check(
    '[RR5] the form shows the provider\'s figure, currency and reference unchanged, asks the amount in the order\'s currency and a reason, and posts the report reference',
    [$R['layout'], str_contains($R['html'], $esc($F['providerAmount'] . ' ' . $F['providerCurrency'])), str_contains($R['html'], $esc($F['id'])), str_contains($R['html'], $esc($F['reportId'])), str_contains($R['html'], $esc(Text::sprintf('COM_ALFA_REPORT_TYPED_INTRO', $code))), (bool) preg_match('/name="amount"[^>]*required/s', $R['html']), (bool) preg_match('/name="reason"[^>]*required/s', $R['html']), str_contains($R['html'], 'value="' . $typedId . '_do"')],
    ['action_refund_report', true, true, true, true, true, true, true],
);
$R = $isolated(static fn (): array => [$page($stubId, $typedId . '_do', [$field => $F['reportId'], 'amount' => '18.40', 'reason' => 'the bank statement shows 18.40 credited']), $refundRows($stubId), $outcomes($stubId), $lifted()]);
$row = $R[1][0] ?? [];
$check(
    '[RR5] recorded: 18.40 in the order\'s currency through the same verb, under the provider id, partial, refunded, the reason naming the provider figure and the operator\'s',
    [$short($R[0]), \count($R[1]), $row['amount'] ?? null, $row['transaction_id'] ?? null, $row['refund_type'] ?? null, $row['refund_reason'] ?? null],
    [['message' => Text::sprintf('COM_ALFA_RECORD_REFUND_DONE', $F['id'], $money(18.4)->format(), $stubId), 'success' => true, 'reload' => true, 'key used' => true], 1, '18.40000000', $F['id'], 'partial', mb_substr(Text::sprintf('COM_ALFA_RECORD_REFUND_REASON_TYPED', $F['providerAmount'], $F['providerCurrency'], 'the bank statement shows 18.40 credited'), 0, 255)],
);
$check(
    '[RR5] both figures in the outcome: the provider\'s 21.70 in the other currency and the 18.40 booked, typed, with the operator\'s reason and the user; the block lifts',
    [array_map(static fn (array $o): array => [$o['outcome'], $o['amount_typed'], $o['booked_amount'], $o['booked_currency'], $o['provider_amount'], $o['provider_currency'], $o['reason'], $o['id_user']], $R[2]), $R[3]],
    [[['recorded', 1, '18.40000000', $code, '21.70', $foreignCode, 'the bank statement shows 18.40 credited', $superId]], $liftedWant],
);

$refusedTyped = static function (array $post) use ($isolated, $page, $stubId, $typedId, $field, $F, $untouched): array {
    return $isolated(static fn (): array => [$page($stubId, $typedId . '_do', [$field => $F['reportId']] + $post), $untouched()]);
};
$R = [$refusedTyped(['amount' => '18.40', 'reason' => '   ']), $refusedTyped(['reason' => 'no amount']), $refusedTyped(['amount' => '0', 'reason' => 'zero']), $refusedTyped(['amount' => '18.405', 'reason' => 'finer than the currency']), $refusedTyped(['amount' => '25.00', 'reason' => 'more than the payment'])];
$check(
    '[RR5] refused, the form back with the refusal and nothing written: no reason, no amount, zero, finer than the order\'s currency, above what the payment can still return',
    array_map(static fn (array $r): array => [$r[0]['success'], $r[0]['layout'], $r[1]], $R),
    array_fill(0, 5, [false, 'action_refund_report', $clean]),
);
$check(
    '[RR5] the reasons: the reason is required; the amount checks; the canonical verb\'s own refusal',
    [$R[0][0]['message'], $R[1][0]['message'], str_contains($R[4][0]['message'], 'refundable remainder')],
    [Text::sprintf('COM_ALFA_REPORT_RESOLVE_FAILED', Text::_('COM_ALFA_REPORT_REASON_MISSING')), Text::sprintf('COM_ALFA_REPORT_RESOLVE_FAILED', Text::_('COM_ALFA_LEDGER_AMOUNT_MISSING')), true],
);
$reported($A);
$R = $isolated(static fn (): array => [$recordTyped($stubId, $A['reportId'], $money(5.0), 'typing an exact one'), $untouched()]);
$check(
    '[RR5] an amount is typed only when none can be derived: on an exact report the typed path is refused, nothing written',
    [$R[0]['outcome'], $R[0]['reason'], $R[1]],
    [PaymentLedger::OUTCOME_REFUSED, Text::sprintf('COM_ALFA_RECORD_REFUND_AMOUNT_EXACT', $refOf($A)), $clean],
);
$reported($F);
$check(
    '[RR5] the verb takes only the order\'s currency',
    $isolated(static fn (): string => $recordTyped($stubId, $F['reportId'], Money::of(18.4, Currency::loadByCode($foreignCode)), 'wrong currency')['outcome']),
    PaymentLedger::OUTCOME_NOT_REFUNDABLE,
);

// [RR6] the resolutions.
echo "\n[RR6] Reconcile to an existing refund; Duplicate or invalid report\n";

// A refund of this order already in the books (made earlier, before the report), a
// refund of the other order, a failed refund of this order.
$existing = static function () use ($stubId, $otherId, $orderMixed, $methodId, $money): array {
    // Made before anything is reported: they are refunds that already happened.
    P251bStubGateway::$reported = [];
    $here = PaymentLedger::refundPayment($stubId, $money(3.0), ['reason' => 'record-refund-suite: an earlier refund'])['refund_id'];
    $there = PaymentLedger::refundPayment($otherId, $money(2.0), ['reason' => 'record-refund-suite: the other order'])['refund_id'];
    $failed = (int) PaymentLedger::create(['id_order' => $orderMixed, 'payment_type' => 'refund', 'transaction_status' => 'failed', 'amount' => 1.0, 'id_payment_method' => $methodId, 'payment_method' => 'Record refund failed', 'transaction_id' => 'failed-rr']);

    return [(int) $here, (int) $there, $failed];
};

$R = $isolated(static function () use ($existing, $reported, $A, $page, $stubId, $reconcileId, $field, $public, $orderMixed): array {
    [$here, $there, $failed] = $existing();
    $reported($A);
    $form = $page($stubId, $reconcileId, [$field => $A['reportId']], 'GET');
    $candidates = $public(PaymentLedger::class, 'reconcilableRefunds') ? array_map(static fn ($r): int => (int) $r->id, PaymentLedger::reconcilableRefunds(orderId: $orderMixed)) : null;

    return [$here, $there, $failed, $form['layout'], str_contains($form['html'], 'value="' . $here . '"'), str_contains($form['html'], 'value="' . $there . '"'), str_contains($form['html'], 'value="' . $failed . '"'), $candidates];
});
$check(
    '[RR6] reconcile: the form offers the settled refunds of this order that no report is linked to: not a refund of another order, not a failed one',
    \array_slice($R, 3),
    ['action_refund_report', true, false, false, [$R[0]]],
);

$R = $isolated(static function () use ($existing, $reported, $A, $page, $stubId, $reconcileId, $field, $orderRefunds, $orderMixed, $outcomes, $lifted): array {
    [$here] = $existing();
    $reported($A);
    $refundsBefore = $orderRefunds($orderMixed);
    $answer = $page($stubId, $reconcileId . '_do', [$field => $A['reportId'], 'refund' => (string) $here, 'reason' => 'the earlier refund was this provider refund']);

    return [$here, $answer, $orderRefunds($orderMixed) - $refundsBefore, $outcomes($stubId), $lifted()];
});
$check(
    '[RR6] reconciled: no refund booked, the outcome links the report to that refund with its figure, the provider facts, the reason and the user; the block lifts',
    [$short($R[1]), $R[2], array_map(static fn (array $o): array => [$o['outcome'], $o['id_refund_row'], $o['booked_amount'], $o['amount_typed'], $o['provider_refund_id'], $o['reason'], $o['id_user']], $R[3]), $R[4]],
    [['message' => Text::sprintf('COM_ALFA_REPORT_RECONCILED_DONE', $A['id'], $stubId, $R[0]), 'success' => true, 'reload' => true, 'key used' => true], 0, [['reconciled', $R[0], '3.00000000', 0, $A['id'], 'the earlier refund was this provider refund', $superId]], $liftedWant],
);

$R = $isolated(static function () use ($existing, $reported, $A, $B, $reconcile, $stubId, $untouched): array {
    [$here, $there, $failed] = $existing();
    $reported($A, $B);
    $other = $reconcile($stubId, $A['reportId'], $there, 'another order');
    $failedOne = $reconcile($stubId, $A['reportId'], $failed, 'a failed one');
    $noReason = $reconcile($stubId, $A['reportId'], $here, '');
    $first = $reconcile($stubId, $A['reportId'], $here, 'the first report');
    $taken = $reconcile($stubId, $B['reportId'], $here, 'the same refund again');

    return [[$here, $there, $failed], [[$other['outcome'], $other['reason']], [$failedOne['outcome'], $failedOne['reason']], [$noReason['outcome'], $noReason['reason']], $first['outcome'], [$taken['outcome'], $taken['reason']]]];
});
[$here, $there, $failed] = $R[0];
$notCandidate = static fn (int $row): array => [PaymentLedger::OUTCOME_REFUSED, Text::sprintf('COM_ALFA_REPORT_REFUND_NOT_CANDIDATE', $row)];
$check(
    '[RR6] reconcile refuses a refund of another order, a failed refund, a missing reason, and a refund another report is already linked to',
    $R[1],
    [$notCandidate($there), $notCandidate($failed), [PaymentLedger::OUTCOME_REFUSED, Text::_('COM_ALFA_REPORT_REASON_MISSING')], PaymentLedger::OUTCOME_RECORDED, $notCandidate($here)],
);

$reported($F);
$R = $isolated(static fn (): array => [$page($stubId, $dismissId, [$field => $F['reportId']], 'GET'), $page($stubId, $dismissId . '_do', [$field => $F['reportId'], 'reason' => 'the provider sent this report twice under two references']), $orderRefunds($orderMixed), $outcomes($stubId), $lifted()]);
$check(
    '[RR6] duplicate or invalid: a form asking why; then resolved with no money written, the outcome kept with the provider facts, the reason and the user; the block lifts',
    [$R[0]['layout'], (bool) preg_match('/name="reason"[^>]*required/s', $R[0]['html']), $short($R[1]), $R[2], array_map(static fn (array $o): array => [$o['outcome'], $o['id_refund_row'], $o['booked_amount'], $o['provider_amount'], $o['provider_currency'], $o['reason'], $o['id_user']], $R[3]), $R[4]],
    ['action_refund_report', true, ['message' => Text::sprintf('COM_ALFA_REPORT_DISMISSED_DONE', $F['id'], $stubId), 'success' => true, 'reload' => true, 'key used' => true], 0, [['duplicate_or_invalid', null, null, '21.70', $foreignCode, 'the provider sent this report twice under two references', $superId]], $liftedWant],
);
$R = $isolated(static fn (): array => [$page($stubId, $dismissId . '_do', [$field => $F['reportId'], 'reason' => '']), $untouched()]);
$check('[RR6] duplicate or invalid needs a reason: refused, the form back, nothing written', [$R[0]['success'], $R[0]['layout'], $R[0]['message'], $R[1]], [false, 'action_refund_report', Text::sprintf('COM_ALFA_REPORT_RESOLVE_FAILED', Text::_('COM_ALFA_REPORT_REASON_MISSING')), $clean]);

// [RR7] once, whatever repeats it.
echo "\n[RR7] recorded or resolved once; a repeated report brings nothing back\n";

$after = static function (callable $settle, array $report, ?callable $again = null) use ($isolated, $reported, $lifted): array {
    return $isolated(static function () use ($settle, $report, $again, $reported, $lifted): array {
        $reported($report);
        $first = $settle();
        // The webhook repeated, the gateway still listing it (it has not matched the outcome).
        P251bStubGateway::$ignoreBooks = true;

        try {
            return [$first, $lifted(), $again === null ? null : $again()];
        } finally {
            P251bStubGateway::$ignoreBooks = false;
        }
    });
};
$alreadyText = static fn (array $r, int $payment, string $outcomeKey, int $row) => Text::sprintf('COM_ALFA_REPORT_ALREADY', $r['id'] ?? Text::sprintf('COM_ALFA_REPORT_NO_ID', $r['reportId']), $payment, $row > 0 ? Text::sprintf($outcomeKey, $row) : Text::_($outcomeKey));

$R = $after(static fn () => $page($stubId, $recordId, [$field => $A['reportId']]), $A, static fn () => [$page($stubId, $recordId, [$field => $A['reportId']]), \count($refundRows($stubId)), (int) ($refundRows($stubId)[0]['id'] ?? 0)]);
$check(
    '[RR7] after Record this refund (provider id): the repeated report brings back no notice, no action, no block; a second click answers "already recorded", one row',
    [$R[1], [$R[2][0]['message'], $R[2][0]['success']], $R[2][1]],
    [$liftedWant, [$alreadyText($A, $stubId, 'COM_ALFA_REPORT_OUTCOME_RECORDED', $R[2][2]), true], 1],
);
$R = $after(static fn () => $page($stubId, $recordId, [$field => $N['reportId']]), $N, static fn () => [$page($stubId, $recordId, [$field => $N['reportId']]), \count($refundRows($stubId)), (int) ($refundRows($stubId)[0]['id'] ?? 0)]);
$check(
    '[RR7] after Record this refund (no provider id): the same, held by the report reference alone',
    [$R[1], [$R[2][0]['message'], $R[2][0]['success']], $R[2][1]],
    [$liftedWant, [$alreadyText($N, $stubId, 'COM_ALFA_REPORT_OUTCOME_RECORDED', $R[2][2]), true], 1],
);
$R = $after(static fn () => $page($stubId, $typedId . '_do', [$field => $F['reportId'], 'amount' => '18.40', 'reason' => 'typed']), $F, static fn () => [$page($stubId, $typedId . '_do', [$field => $F['reportId'], 'amount' => '18.40', 'reason' => 'typed again']), \count($refundRows($stubId)), (int) ($refundRows($stubId)[0]['id'] ?? 0)]);
$check(
    '[RR7] after the typed amount: the same; a second submission records nothing',
    [$R[1], [$R[2][0]['message'], $R[2][0]['success']], $R[2][1]],
    [$liftedWant, [$alreadyText($F, $stubId, 'COM_ALFA_REPORT_OUTCOME_RECORDED', $R[2][2]), true], 1],
);
$R = $after(static fn () => $dismiss($stubId, $F['reportId'], 'invalid'), $F, static fn () => [$page($stubId, $dismissId . '_do', [$field => $F['reportId'], 'reason' => 'again']), \count($outcomes($stubId))]);
$check(
    '[RR7] after Duplicate or invalid: the same; a second submission resolves nothing again',
    [$R[1], [$R[2][0]['message'], $R[2][0]['success']], $R[2][1]],
    [$liftedWant, [$alreadyText($F, $stubId, 'COM_ALFA_REPORT_OUTCOME_DISMISSED', 0), true], 1],
);
// One transaction for the whole arm: a nested START TRANSACTION would commit the outer one.
$R = $isolated(static function () use ($existing, $reported, $reconcile, $stubId, $A, $page, $reconcileId, $field, $outcomes, $lifted): array {
    [$here] = $existing();
    $reported($A);
    $first = $reconcile($stubId, $A['reportId'], $here, 'reconciled');
    P251bStubGateway::$ignoreBooks = true;

    try {
        return [$here, [$first, $lifted(), [$page($stubId, $reconcileId . '_do', [$field => $A['reportId'], 'refund' => (string) $here, 'reason' => 'again']), \count($outcomes($stubId))]]];
    } finally {
        P251bStubGateway::$ignoreBooks = false;
    }
});
$check(
    '[RR7] after Reconcile: the same; a second submission links nothing again',
    [$R[1][1], [$R[1][2][0]['message'], $R[1][2][0]['success']], $R[1][2][1]],
    [$liftedWant, [$alreadyText($A, $stubId, 'COM_ALFA_REPORT_OUTCOME_RECONCILED', $R[0]), true], 1],
);
$R = $after(static fn () => PaymentLedger::refundPayment($stubId, $A['amount'], ['gateway_moved' => true, 'transaction_id' => $A['id'], 'reason' => 'record-refund-suite: the gateway booked it']), $A, static fn () => [$page($stubId, $recordId, [$field => $A['reportId']]), (int) ($refundRows($stubId)[0]['id'] ?? 0)]);
$check(
    '[RR7] booked by the gateway\'s own booking under the provider id, then reported again: nothing comes back; the action answers "already booked"',
    [$R[1], $R[2][0]['message']],
    [$liftedWant, $alreadyText($A, $stubId, 'COM_ALFA_REPORT_OUTCOME_BOOKED', $R[2][1])],
);
$R = $isolated(static fn (): array => [$record($stubId, $A['reportId'])['outcome'], $record($stubId, $A['reportId'])['outcome'], \count($refundRows($stubId))]);
$check('[RR7] the verb asked twice: recorded, then duplicate', $R, [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, 1]);
$R = $isolated(static function () use ($stubId, $A, $methodId, $orderMixed, $reportActions, $refusalOf, $reported, $recordId, $field): array {
    $reported($A);
    PaymentLedger::create(['id_order' => $orderMixed, 'payment_type' => 'refund', 'transaction_status' => 'failed', 'amount' => 5.0, 'id_refunded_payment' => $stubId, 'id_payment_method' => $methodId, 'payment_method' => 'Record refund failed', 'transaction_id' => $A['id']]);

    return [\in_array($recordId . ':' . $A['reportId'], $reportActions($stubId), true), $refusalOf($orderMixed) !== null];
});
$check('[RR7] a failed refund row under the provider id books nothing: the report, the action and the block stay', $R, [true, true]);

// [RR8] what does not lift the block.
echo "\n[RR8] the block lifts only by a booking or a resolution\n";

$reported($A);
$R = $isolated(static function () use ($otherId, $money, $refusalOf, $orderMixed, $typed, $handRefund, $orderRefunds): array {
    PaymentLedger::refundPayment($otherId, $money(1.0), ['reason' => 'another order']);
    $hand = $typed($handRefund($orderMixed, 'cash-typed'));

    return [$refusalOf($orderMixed) !== null, $hand['saved'], $orderRefunds($orderMixed)];
});
$check('[RR8] a refund on another order, and a refund typed by hand here (refused), lift nothing', $R, [true, false, 0]);
$R = $isolated(static fn (): array => [$record($stubId, 'rpt-unknown'), $record($standardId, $A['reportId'])['outcome'], $record($creditId, $A['reportId'])['outcome'], $record($stubId, '')['reason'], $refusalOf($orderMixed) !== null, $untouched()]);
$check(
    '[RR8] a report the gateway does not list, the Standard payment and the credit row, an empty reference: refused, nothing written, the block holds',
    [[$R[0]['outcome'], $R[0]['reason']], $R[1], $R[2], $R[3], $R[4], $R[5]],
    [[PaymentLedger::OUTCOME_REFUSED, Text::sprintf('COM_ALFA_REPORT_NOT_REPORTED', 'rpt-unknown', $stubId)], PaymentLedger::OUTCOME_REFUSED, PaymentLedger::OUTCOME_REFUSED, Text::_('COM_ALFA_REPORT_NONE'), true, $clean],
);
$R = $isolated(static fn (): array => [$record($stubId, $A['reportId'] . ' ')['outcome'], $record($stubId, strtoupper($A['reportId']))['outcome'], $untouched()]);
$check('[RR8] the report reference is matched byte for byte', $R, [PaymentLedger::OUTCOME_REFUSED, PaymentLedger::OUTCOME_REFUSED, $clean]);
// Re-authored 2026-10-15 (2.1.0, P3-71): the reason is the fixed sentence naming the plugin; the
// exception's own text goes to the payments log only (refund-block-suite [RB9] proves the log line).
P251bStubGateway::$throws = new \RuntimeException('the stub provider log cannot be read');
$R = $isolated(static fn (): array => [$record($stubId, $A['reportId']), $untouched()]);
P251bStubGateway::$throws = null;
$check(
    '[RR8] a gateway whose answer cannot be read: refused with the fixed sentence naming its plugin (never the exception\'s text), nothing written',
    [$R[0]['outcome'], $R[0]['reason'], $R[1]],
    [PaymentLedger::OUTCOME_REFUSED, Text::sprintf('COM_ALFA_RECORD_REFUND_UNREAD', $stubId, Text::sprintf('COM_ALFA_REFUND_REPORTS_PLUGIN_FAILED', 'p251bstub')), $clean],
);

// [RR9] the action page's request rules.
echo "\n[RR9] the action page's request rules\n";

$reported($A);
$R = $isolated(static fn (): array => [$page($stubId, $recordId, [$field => $A['reportId']], 'GET'), $untouched()]);
$check('[RR9] Record this refund opened as a URL (GET): refused as not submitted, nothing written, no key used', [$R[0]['message'], $R[0]['key used'], $R[1]], [Text::_('COM_ALFA_ACTION_REFUSED_REPEATED'), false, $clean]);
$R = $isolated(static fn (): array => [$page($stubId, $recordId, [$field => $A['reportId']], 'POST', false), $page($stubId, $dismissId . '_do', [$field => $A['reportId'], 'reason' => 'x'], 'GET'), $untouched()]);
$check('[RR9] without a one-time key, or a resolution opened as a URL: refused, nothing written', [$R[0]['message'], $R[1]['message'], $R[2]], [Text::_('COM_ALFA_ACTION_REFUSED_REPEATED'), Text::_('COM_ALFA_ACTION_REFUSED_REPEATED'), $clean]);

// [RR10] the notice.
echo "\n[RR10] the notice on the order screen\n";

$reported();
$check('[RR10] nothing reported: no notice', $notice($orderMixed), '');

$odd = $entry('rpt-<b>' . $run, 're_<b>rr' . $run . '&"', $money(2.25), '2.25', $code, '2026-10-13 18:00');
$reported($A, $N, $F, $odd);
$html = $notice($orderMixed);
$check(
    '[RR10] while the block holds: the title, how to clear it, and one line per report: with the provider id, without one, and in another currency (the provider\'s figure, what to do)',
    [
        str_contains($html, $esc(Text::_('COM_ALFA_UNBOOKED_REFUNDS_TITLE'))),
        str_contains($html, $esc(Text::_('COM_ALFA_UNBOOKED_REFUNDS_INTRO'))),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_ITEM', $stubId, $refOf($A), $A['amount']->format(), $A['reportedOn']))),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_ITEM', $stubId, $refOf($N), $N['amount']->format(), $N['reportedOn']))),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_ITEM_UNKNOWN', $stubId, $refOf($F), $F['providerAmount'], $F['providerCurrency'], $F['reportedOn'], $code))),
    ],
    [true, true, true, true, true],
);
$check('[RR10] the provider\'s values are printed escaped, never as markup', [str_contains($html, '<b>rr'), str_contains($html, '&lt;b&gt;rr' . $run . '&amp;&quot;')], [false, true]);
$template = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_payments.php');
$check('[RR10] the order screen\'s payments section renders the notice from the ledger\'s answer', [str_contains($template, "'order.unbooked_refunds'"), str_contains($template, 'PaymentLedger::unbookedProviderRefunds(')], [true, true]);

// [RR11] staff writes while the block holds.
echo "\n[RR11] refunds written by staff while the block holds\n";

$reported($A);
$refusal = sprintf($agreed, $stubId, $listOf([$A]));
$R = $isolated(static fn (): array => [$typed($handRefund($orderMixed, $A['id'])), $orderRefunds($orderMixed)]);
$check(
    '[RR11] a refund typed into the payment form: refused, even under the provider id, pointing to Record this refund and the resolutions; nothing written',
    [$R[0]['saved'], $R[0]['messages'], $R[1], str_contains(Text::_('COM_ALFA_PAYMENT_REFUND_TYPED_BLOCKED'), 'Record this refund')],
    [false, [htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_TYPED_BLOCKED', $refusal), ENT_QUOTES, 'UTF-8')], 0, true],
);
$R = $isolated(static fn (): array => [$typed($handRefund($orderOther, 'cash-rr' . $run)), $orderRefunds($orderOther)]);
$check('[RR11] control: the same row on an order with nothing reported is saved', [$R[0]['saved'], $R[1]], [true, 1]);
$R = $isolated(static function () use ($typed, $orderMixed, $methodId, $standardId, $db, $p): array {
    $edit = $typed(['id' => $standardId, 'id_order' => $orderMixed, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '10.00', 'id_payment_method' => $methodId]);

    return [$edit['saved'], (string) $db->setQuery("SELECT payment_type FROM `{$p}alfa_order_payments` WHERE id = {$standardId}")->loadResult()];
});
$check('[RR11] a payment edited into a refund: refused, the row unchanged', $R, [false, 'payment']);

// A failed refund row, written before anything was reported, brought back.
$reported();
$R = $isolated(static function () use ($typed, $settle, $orderMixed, $methodId, $db, $p, $reported, $A, $refusal, $run): array {
    $failedRow = (int) PaymentLedger::create(['id_order' => $orderMixed, 'payment_type' => 'refund', 'transaction_status' => 'failed', 'amount' => 3.0, 'id_payment_method' => $methodId, 'payment_method' => 'Record refund F', 'transaction_id' => 'failed-rr' . $run]);
    $reported($A);
    $form = $typed(['id' => $failedRow, 'id_order' => $orderMixed, 'transaction_status' => 'refunded'])['saved'];
    $rest = $settle($orderMixed, $failedRow, ['to_status' => 'completed']);
    $reported();
    $restFree = $settle($orderMixed, $failedRow, ['to_status' => 'pending']);

    return [$form, [$rest['class'], $rest['code'], $rest['message']], (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$failedRow}")->loadResult() === 'pending', $restFree['class']];
});
$check(
    '[RR11] a failed refund row brought back: refused by the form and by the REST settle verb (409, the block\'s reason) while the block holds; the REST settle is allowed once nothing is reported',
    $R,
    [false, [Save::class, 409, $refusal], true, ''],
);

// A refund row that records or reconciles a report is history.
$reported($A);
$R = $isolated(static function () use ($record, $stubId, $A, $refundRows, $orderMixed, $typed): array {
    $record($stubId, $A['reportId']);
    $row = (int) ($refundRows($stubId)[0]['id'] ?? 0);
    $edit = $typed(['id' => $row, 'id_order' => $orderMixed, 'transaction_status' => 'failed']);
    $amount = $typed(['id' => $row, 'id_order' => $orderMixed, 'amount' => '4.00']);

    return [$row > 0, $edit['saved'], $amount['saved'], $refundRows($stubId)[0]['transaction_status'] ?? null, $refundRows($stubId)[0]['amount'] ?? null];
});
// p262: rule 7 now allows the one correction R4 allows a settled refund (failed or cancelled, P2-55 runs); the amount
// stays fixed.
$check('[RR11] (p262) the refund row that records a report may be set to failed (R4); its amount stays fixed: that edit is refused', $R, [true, true, false, 'failed', '5.00000000']);

// [RR12] a refund the provider has not settled yet (2.1.0 fix round, P2-51d).
echo "\n[RR12] a refund the provider has not settled yet\n";

$attempt = static function (callable $arm) {
    try {
        return $arm();
    } catch (\Throwable $e) {
        return \get_class($e) . ': ' . $e->getMessage();
    }
};
$newKeys = ['COM_ALFA_RECORD_REFUND_PENDING', 'COM_ALFA_RECORD_REFUND_PENDING_UNKNOWN', 'COM_ALFA_UNBOOKED_REFUNDS_ITEM_PENDING', 'COM_ALFA_REPORT_REASON_TOO_LONG',
    'COM_ALFA_REFUND_RESERVATIONS_ITEM'];
// p262: COM_ALFA_REPORT_REQUEST_ONLY_GATEWAY and COM_ALFA_UNBOOKED_REFUNDS_REQUEST are gone with rule 4.
$check(
    '[RR12] the new texts are in en-GB (plain ASCII) and in the Greek file, translated',
    array_values(array_filter(array_map(static fn (string $key): ?string => isset($en[$key]) && !preg_match('/[^\x20-\x7E]/', $en[$key]) && isset($el[$key]) && $el[$key] !== $en[$key] ? null : $key, $newKeys))),
    [],
);

$Pp = $entry('rpt-' . $run . '-Pp', 're_rr' . $run . '_Pp', $money(6.0), '6.00', $code, '2026-10-13 19:00', 'pending');
$Pq = $entry('rpt-' . $run . '-Pq', null, null, '7.10', $foreignCode, '2026-10-13 19:10', 'pending');
// Re-authored for 2.1.0 P2-51e (owner ruling 39, 14 October 2026): a pending report whose exact amount in the
// order's currency is known RESERVES that amount in the order's refundable pool and does not block; one whose
// amount cannot be quantified exactly still holds the block. Record this refund refuses both, each in its words.
$pendingText = static fn (array $r): string => Text::sprintf('COM_ALFA_RECORD_REFUND_PENDING', $refOf($r), $r['reportedOn']);
$pendingUnknownText = static fn (array $r): string => Text::sprintf('COM_ALFA_RECORD_REFUND_PENDING_UNKNOWN', $refOf($r), $r['reportedOn']);
$reported();
$poolBefore = PaymentLedger::refundableNow(orderId: $orderMixed)->getMinorUnits();
$reported($Pp);
$check(
    '[RR12] a pending report with an exact amount reserves it and does not block: no refusal, Refund offered, 6.00 kept out of what the order may still refund',
    [$refusalOf($orderMixed), $refundIds($offer($standardId)), $poolBefore - PaymentLedger::refundableNow(orderId: $orderMixed)->getMinorUnits()],
    [null, ['refund', 'refund_partial'], 600],
);
$reported($Pp, $Pq);
$check(
    '[RR12] a pending report with no exact amount holds the block: the agreed refusal names it alone, Refund withheld on every payment of the order',
    [$refusalOf($orderMixed), $refundIds($offer($standardId))],
    [sprintf($agreed, $stubId, $listOf([$Pq])), []],
);
$check(
    '[RR12] no booking is offered for a pending report: neither Record this refund nor the typed amount; the two resolutions stay for an authorised user (the blocking report first, then the reserving one), nothing for an order editor',
    [$reportActions($stubId), $reportActions($stubId, $editorOnly)],
    [[$reconcileId . ':' . $Pq['reportId'], $dismissId . ':' . $Pq['reportId'], $reconcileId . ':' . $Pp['reportId'], $dismissId . ':' . $Pp['reportId']], []],
);
$html = $notice($orderMixed);
$check(
    '[RR12] the notice shows the reserving report as a reservation with its exact amount, and the other under the block with the provider\'s figure and what happens next',
    [
        str_contains($html, $esc(Text::sprintf('COM_ALFA_REFUND_RESERVATIONS_ITEM', $stubId, $refOf($Pp), $Pp['amount']->format(), $Pp['reportedOn']))),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_ITEM_PENDING', $stubId, $refOf($Pq), $Pq['providerAmount'], $Pq['providerCurrency'], $Pq['reportedOn'], $code))),
    ],
    [true, true],
);
$R = $isolated(static fn (): array => [
    $attempt(static fn () => $record($stubId, $Pp['reportId'])),
    $attempt(static fn () => $recordTyped($stubId, $Pq['reportId'], $money(6.5), 'typed while pending')),
    $page($stubId, $recordId, [$field => $Pp['reportId']]),
    $untouched(),
    $refusalOf($orderMixed) !== null,
]);
$check(
    '[RR12] Record this refund, its typed amount and the action page refuse a pending report: it is never booked as a settled refund; nothing is written and the block holds',
    [\is_array($R[0]) ? [$R[0]['outcome'], $R[0]['reason']] : $R[0], \is_array($R[1]) ? [$R[1]['outcome'], $R[1]['reason']] : $R[1], [$R[2]['message'], $R[2]['success']], $R[3], $R[4]],
    [[PaymentLedger::OUTCOME_REFUSED, $pendingText($Pp)], [PaymentLedger::OUTCOME_REFUSED, $pendingUnknownText($Pq)], [Text::sprintf('COM_ALFA_RECORD_REFUND_FAILED', $refOf($Pp), $pendingText($Pp)), false], $clean, true],
);
$settledPp = ['status' => 'settled'] + $Pp;
$R = $isolated(static function () use ($reported, $settledPp, $record, $stubId, $refundRows, $outcomes, $lifted): array {
    $reported($settledPp);
    $first = $record($stubId, $settledPp['reportId']);

    return [$first['outcome'], array_map(static fn (array $r): array => [$r['amount'], $r['transaction_id'], $r['transaction_status']], $refundRows($stubId)), array_column($outcomes($stubId), 'outcome'), $lifted()];
});
$check(
    '[RR12] once the provider settles it (the same reportId, status settled), Record this refund books it exactly, under its id, and the block lifts',
    $R,
    [PaymentLedger::OUTCOME_OK, [['6.00000000', $Pp['id'], 'refunded']], ['recorded'], $liftedWant],
);
$R = $isolated(static function () use ($reported, $Pq, $dismiss, $stubId, $outcomes, $orderRefunds, $orderMixed, $lifted): array {
    $reported($Pq);

    return [$dismiss($stubId, $Pq['reportId'], 'the provider announced a refund it never made')['outcome'], array_column($outcomes($stubId), 'outcome'), $orderRefunds($orderMixed), $lifted()];
});
$check('[RR12] a pending report can still be resolved as a duplicate or invalid report: no money booked, the block lifts', $R, [PaymentLedger::OUTCOME_RECORDED, ['duplicate_or_invalid'], 0, $liftedWant]);
$reported();
$check('[RR12] a pending refund the provider then reports failed or cancelled is listed no more: the block lifts with nothing written', [$lifted(), $untouched()], [$liftedWant, $clean]);

// [RR13] facts the books cannot keep, and the operator's reason (P2-51d).
echo "\n[RR13] facts the books cannot keep, and the operator's reason\n";

$L1 = $entry('rpt-' . $run . '-L1', 're_rr' . $run . '_L1', $money(1.0), str_repeat('1', 65), $code, '2026-10-13 19:20');
$L2 = $entry('rpt-' . $run . '-L2', 're_rr' . $run . '_L2', $money(1.0), '1.00', str_repeat('X', 17), '2026-10-13 19:21');
$L3 = $entry('rpt-' . $run . '-L3', 're_rr' . $run . '_L3', $money(1.0), '1.00', $code, str_repeat('2', 65));
$L4 = $entry('rpt-' . $run . "-L4\xff", "re_rr\xfe", $money(1.0), "1.00\xff", $code, '2026-10-13 19:22');
$L5 = $entry('rpt-' . $run . '-L5', 're_rr' . $run . '_L5', $money(1.0), str_repeat('3', 64), str_repeat('Y', 16), str_repeat('4', 64));
$faults = 'report rpt-' . $run . '-L1: providerAmount is longer than 64 characters; report rpt-' . $run . '-L2: providerCurrency is longer than 16 characters; report rpt-' . $run . '-L3: reportedOn is longer than 64 characters; report rpt-' . $run . '-L4?: reportId is not valid UTF-8, id is not valid UTF-8, providerAmount is not valid UTF-8';
$reported($A, $L1, $L2, $L3, $L4, $L5);
$check(
    '[RR13] a fact the outcome table cannot store (longer than its column, not valid UTF-8) makes the entry malformed: it holds the block, said with what is wrong; the entries at the limits are listed',
    $refusalOf($orderMixed),
    sprintf($agreed, $stubId, $listOf([$A, $L5])) . '; ' . Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $stubId, $faults),
);
$check(
    '[RR13] only the storable reports are offered; the notice prints the faults, the bad bytes replaced',
    [$reportActions($stubId), str_contains($notice($orderMixed), $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_UNREAD', $stubId, $faults)))],
    [[$recordId . ':' . $A['reportId'], $reconcileId . ':' . $A['reportId'], $dismissId . ':' . $A['reportId'], $recordId . ':' . $L5['reportId'], $reconcileId . ':' . $L5['reportId'], $dismissId . ':' . $L5['reportId']], true],
);
$R = $isolated(static fn (): array => [$attempt(static fn () => $record($stubId, $L1['reportId'])), $untouched()]);
$check(
    '[RR13] recording a report with an over-long figure is refused with what is wrong, never a database error; nothing written',
    [\is_array($R[0]) ? [$R[0]['outcome'], $R[0]['reason']] : $R[0], $R[1]],
    [[PaymentLedger::OUTCOME_REFUSED, Text::sprintf('COM_ALFA_RECORD_REFUND_UNREAD', $stubId, $faults)], $clean],
);
$R = $isolated(static fn (): array => [$attempt(static fn () => $record($stubId, $L5['reportId'])['outcome']), array_map(static fn (array $o): array => [mb_strlen($o['provider_amount']), mb_strlen($o['provider_currency']), mb_strlen($o['reported_on'])], $outcomes($stubId))]);
$check('[RR13] a report whose figures are exactly at the limits is recorded, its figures kept whole', $R, [PaymentLedger::OUTCOME_OK, [[64, 16, 64]]]);

$too = Text::sprintf('COM_ALFA_REPORT_REASON_TOO_LONG', 1000);
$reported($F);
$R = $isolated(static fn (): array => [
    $attempt(static fn () => $recordTyped($stubId, $F['reportId'], $money(18.4), str_repeat('r', 1001))),
    $attempt(static fn () => $dismiss($stubId, $F['reportId'], str_repeat('r', 1001))),
    $attempt(static fn () => $dismiss($stubId, $F['reportId'], "a reason with a bad \xff byte")),
    $untouched(),
]);
$check(
    '[RR13] a reason over 1000 characters, or not valid UTF-8, is refused before anything is written: typed amount, duplicate or invalid',
    [\is_array($R[0]) ? [$R[0]['outcome'], $R[0]['reason']] : $R[0], \is_array($R[1]) ? [$R[1]['outcome'], $R[1]['reason']] : $R[1], \is_array($R[2]) ? [$R[2]['outcome'], $R[2]['reason']] : $R[2], $R[3]],
    [[PaymentLedger::OUTCOME_REFUSED, $too], [PaymentLedger::OUTCOME_REFUSED, $too], [PaymentLedger::OUTCOME_REFUSED, $too], $clean],
);
$R = $isolated(static function () use ($existing, $reported, $A, $reconcile, $stubId, $attempt, $outcomes): array {
    [$here] = $existing();
    $reported($A);
    $long = $attempt(static fn () => $reconcile($stubId, $A['reportId'], $here, str_repeat('r', 1001)));

    return [\is_array($long) ? [$long['outcome'], $long['reason']] : $long, \count($outcomes($stubId))];
});
$check('[RR13] reconcile refuses it too, nothing kept', $R, [[PaymentLedger::OUTCOME_REFUSED, $too], 0]);
$reported($F);
$R = $isolated(static fn (): array => [$dismiss($stubId, $F['reportId'], str_repeat("\u{3b1}", 1000))['outcome'], array_map(static fn (array $o): int => mb_strlen($o['reason']), $outcomes($stubId))]);
$check('[RR13] a reason of 1000 characters (two bytes each) is taken and kept whole', $R, [PaymentLedger::OUTCOME_RECORDED, [1000]]);
$R = $isolated(static fn (): array => [$page($stubId, $typedId . '_do', [$field => $F['reportId'], 'amount' => '18.40', 'reason' => str_repeat('r', 1001)]), $untouched()]);
$check(
    '[RR13] the typed form submitted with 1001 characters comes back with the refusal, nothing written',
    [$R[0]['success'], $R[0]['layout'], $R[0]['message'], $R[1]],
    [false, 'action_refund_report', Text::sprintf('COM_ALFA_REPORT_RESOLVE_FAILED', $too), $clean],
);

// [RR14] the way out is Record this refund, never a refund by hand under a reported id (P2-51d, owner ruling O5).
echo "\n[RR14] a refund by hand under a reported id is a new refund\n";

$reported($A);
$R = $isolated(static fn (): array => [PaymentLedger::refundPayment($stubId, $A['amount'], ['transaction_id' => $A['id'], 'reason' => 'record-refund-suite: by hand under the reported id']), $refundRows($stubId), $refusalOf($orderMixed)]);
$check(
    '[RR14] refundPayment() without gateway_moved under the reported provider id is refused as a new refund: blocked with the agreed reason, nothing written, the block holds',
    [$R[0]['outcome'], $R[0]['reason'], $R[1], $R[2]],
    [PaymentLedger::OUTCOME_BLOCKED, sprintf($agreed, $stubId, $listOf([$A])), [], sprintf($agreed, $stubId, $listOf([$A]))],
);
$R = $isolated(static fn (): array => [PaymentLedger::refundPayment($stubId, $A['amount'], ['gateway_moved' => true, 'transaction_id' => $A['id'], 'reason' => 'record-refund-suite: the gateway booked what the provider did'])['outcome'], $lifted()]);
$check('[RR14] control: the gateway booking the refund the provider made (gateway_moved) is written and lifts the block', $R, [PaymentLedger::OUTCOME_OK, $liftedWant]);

// [RR15] the frame of the four verbs closes its own level on every answer (P2-51d: the ledger's transaction rule).
echo "\n[RR15] every answer of the four verbs leaves no transaction open\n";

$reported($A, $Pp);
$open = [];

foreach ([
    'unknown report' => static fn () => $record($stubId, 'rpt-unknown'),
    'pending' => static fn () => $record($stubId, $Pp['reportId']),
    'typed on an exact report' => static fn () => $recordTyped($stubId, $A['reportId'], $money(5.0), 'exact'),
    'reconcile to no candidate' => static fn () => $reconcile($stubId, $A['reportId'], 999999999, 'none'),
] as $what => $verb) {
    $answer = $attempt($verb);
    $open[$what] = [\is_array($answer) ? $answer['outcome'] : $answer, \Alfa\Component\Alfa\Administrator\Helper\TransactionState::isOpen($db)];
}

$check(
    '[RR15] at the top level, a refused answer of each verb leaves no transaction open and nothing written',
    [$open, $untouched()],
    [['unknown report' => [PaymentLedger::OUTCOME_REFUSED, false], 'pending' => [PaymentLedger::OUTCOME_REFUSED, false], 'typed on an exact report' => [PaymentLedger::OUTCOME_REFUSED, false], 'reconcile to no candidate' => [PaymentLedger::OUTCOME_REFUSED, false]], $clean],
);

// [RR16] the reportId contract as amended, and rule 4: a refund request this site sent (2.1.0, c6).
echo "\n[RR16] the reportId contract; a refund request the provider has not reported yet (rule 4)\n";

$contractFile = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Plugin/PaymentsPlugin.php';
$contract = is_file($contractFile) ? (string) preg_replace('/\s*\n\s*\*\s*/', ' ', (string) file_get_contents($contractFile)) : '';
$check(
    '[RR16] the contract says: the status is not part of the identity (a refund keeps its reportId from pending to settled); rule 3\'s time is stated identically in every report; one rule per provider, rule 3 for every report of a refund whose reports do not always carry its id; rule 4 for a refund request this site sent',
    [
        $contract !== '',
        str_contains($contract, 'The status is not part of the identity: a refund keeps its reportId when it goes from pending to settled'),
        str_contains($contract, 'The time is one the provider states identically in every report of that refund'),
        str_contains($contract, 'ONE rule per provider, never per report'),
        str_contains($contract, 'uses rule 3 for every report of it'),
        // p262: rule 4 is retired (P2-63).
        str_contains($contract, 'A refund REQUEST this site sends is never listed: the core holds it as a reservation in the books, made before the provider is asked (reserveRefund())'),
        str_contains($contract, 'A reportId that starts with REPORT_REQUEST_PREFIX is malformed and holds the block'),
    ],
    [true, true, true, true, true, true, true],
);

$Rq = $entry('request:idem-' . $run . '-Rq', null, $money(3.0), '3.00', $code, '2026-10-14 08:00', 'pending');
$reported($Rq);
// Re-authored for p262 (P2-63, owner's full ruling 15 October 2026): rule 4 is retired. A refund request this site
// sends is a reservation the core writes before the provider is asked; a 'request:' entry is malformed: it reserves
// nothing, holds the block as unread, and no booking or resolution is offered or taken for it.
$fault = 'report ' . $Rq['reportId'] . ': a refund request is not a provider report: the core holds it as a reservation (reserveRefund()), so a gateway lists provider reports only';
$check(
    '[RR16] (p262) a request entry (reportId request: and the idempotency key, pending, an exact amount) is malformed: it holds the block as unread, no booking and no resolution is offered; the notice names what is wrong and shows no reservation',
    [
        $refusalOf($orderMixed),
        $reportActions($stubId),
        str_contains($notice($orderMixed), $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_UNREAD', $stubId, $fault))),
        str_contains($notice($orderMixed), $esc(Text::sprintf('COM_ALFA_REFUND_RESERVATIONS_ITEM', $stubId, $refOf($Rq), $Rq['amount']->format(), $Rq['reportedOn']))),
    ],
    [Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $stubId, $fault), [], true, false],
);
$R = $isolated(static fn (): array => [
    $attempt(static fn () => $record($stubId, $Rq['reportId'])),
    $attempt(static fn () => $recordTyped($stubId, $Rq['reportId'], $money(3.0), 'typed for a request')),
    $untouched(),
]);
$gatewayOnly = Text::sprintf('COM_ALFA_RECORD_REFUND_UNREAD', $stubId, $fault);
$check(
    '[RR16] (p262) Record this refund and its typed amount find no report to book (the answer is unread); nothing is written',
    [\is_array($R[0]) ? [$R[0]['outcome'], $R[0]['reason']] : $R[0], \is_array($R[1]) ? [$R[1]['outcome'], $R[1]['reason']] : $R[1], $R[2]],
    [[PaymentLedger::OUTCOME_REFUSED, $gatewayOnly], [PaymentLedger::OUTCOME_REFUSED, $gatewayOnly], $clean],
);
$R = $isolated(static function () use ($existing, $reported, $Rq, $reconcile, $stubId, $outcomes, $attempt): array {
    [$here] = $existing();
    $reported($Rq);
    $answer = $attempt(static fn () => $reconcile($stubId, $Rq['reportId'], $here, 'the request became this refund'));

    return [\is_array($answer) ? [$answer['outcome'], $answer['reason']] : $answer, $outcomes($stubId)];
});
$check(
    '[RR16] (p262) reconcile to an existing refund refuses a request entry (the answer is unread); nothing kept',
    $R,
    [[PaymentLedger::OUTCOME_REFUSED, $gatewayOnly], []],
);
$R = $isolated(static function () use ($dismiss, $stubId, $Rq, $outcomes, $orderRefunds, $orderMixed, $attempt): array {
    $answer = $attempt(static fn () => $dismiss($stubId, $Rq['reportId'], 'the request never reached the provider'));

    return [\is_array($answer) ? [$answer['outcome'], $answer['reason']] : $answer, $outcomes($stubId), $orderRefunds($orderMixed)];
});
$check('[RR16] (p262) duplicate or invalid refuses it too (the answer is unread): nothing kept, no money booked', $R, [[PaymentLedger::OUTCOME_REFUSED, $gatewayOnly], [], 0]);
$matched = $entry('refund:re_rr' . $run . '_Rq', 're_rr' . $run . '_Rq', $money(3.0), '3.00', $code, '2026-10-14 08:05');
$R = $isolated(static function () use ($reported, $matched, $record, $stubId, $refusalOf, $orderMixed, $agreed, $listOf, $refundRows, $lifted): array {
    // The plugin ends the request entry once the provider's report of that refund is one it can match.
    $reported($matched);
    $listed = $refusalOf($orderMixed) === sprintf($agreed, $stubId, $listOf([$matched]));
    $booked = $record($stubId, $matched['reportId'])['outcome'];

    return [$listed, $booked, array_map(static fn (array $r): array => [$r['amount'], $r['transaction_id']], $refundRows($stubId)), $lifted()];
});
$check(
    '[RR16] once the provider reports that refund in a form the plugin can match, the plugin lists that report instead (rule 1 here): it is recorded exactly, and the block lifts',
    $R,
    [true, PaymentLedger::OUTCOME_OK, [['3.00000000', $matched['id']]], $liftedWant],
);

// [X] the run left nothing.
P251bStubGateway::$reported = [];
unset(ExtensionHelper::$extensions[PluginInterface::class]['p251bstub:alfa-payments']);
$teardown();
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
$check('[X1] every table holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'X1');
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X2] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X3] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[SH] no shop row was changed: the stub\'s plugin row, the run\'s method and its status lived in this process only', ProcessSeam::untouched(), []);

echo "\nrecord-refund: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

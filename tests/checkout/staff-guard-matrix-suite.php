<?php

/**
 * The staff guard, proven cell by cell (2.1.0, round 8, class B: REVIEW-c9 R7-1 and its neighbours).
 *
 * One staff guard at the lowest write door of payment and refund rows (PaymentLedger::staffWriteRefusal(), asked by
 * update() and updateIfStatus() under the order's lock for a write a staff entry point marked: update()'s and
 * updateIfStatus()'s $staff, the builder's ->asStaff()). It enforces, for staff writes only: S (the amount and the
 * reference of a gateway payment's pending or authorized refund are fixed), R4-6/R5-3 (staff never move a gateway
 * payment's refund into a settled status, from any status), main's rule 1 (a gateway-collected payment keeps its method)
 * and R6-2 (a gateway payment keeps its provider transaction id). A write no staff entry point marked (the core's own,
 * a payment plugin's builder save or compare-and-set, inside a staff user's request or not) is never refused by it.
 *
 * ONE table-driven arm set: every staff entry point (listed from the code) x every rule, each cell with its expected
 * answer and the stored row unchanged; then one cell per plugin write kind proving it is written. Every arm runs inside
 * a transaction that is rolled back; the suite censuses itself.
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/staff-guard-matrix-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderMoneyLock;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\RefundMark;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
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

echo "The staff guard: every staff entry point x every rule; plugin writes never refused (round 8, class B)\n\n";

/** A gateway of this suite's own: it lists what the suite tells it to, less what the books hold under the provider id. */
final class P262StubGateway extends PaymentsPlugin
{
    /** @var array<int, list<array>> The provider's reports, per payment id. */
    public static array $reported = [];

    /** @var bool List every report, even one the books hold (so the core's own exclusion is what is tested). */
    public static bool $ignoreBooks = false;

    /** @var int How often the core asked this gateway whether an order may be deleted. */
    public static int $deleteAsked = 0;

    public function onAdminOrderDelete($event): void
    {
        self::$deleteAsked++;
        $event->setResult(true);
    }

    public function unbookedProviderRefunds(int $paymentId): array
    {
        if (self::$ignoreBooks) {
            return array_values(self::$reported[$paymentId] ?? []);
        }

        return array_values(array_filter(
            self::$reported[$paymentId] ?? [],
            static fn ($refund): bool => !\is_array($refund) || !\is_string($refund['id'] ?? null)
                || PaymentLedger::findLinkedRow(paymentId: $paymentId, type: PaymentLedger::TYPE_REFUND, reference: $refund['id']) === null,
        ));
    }

    /** What the gateway's own refund form is told: the payment's remainder and the order's pool. */
    public function figures(int $paymentId, object $order): array
    {
        return [$this->refundableRemainder($paymentId), $this->refundableNow($order)];
    }

    /** The gateway's reserve call, as a 2.1.0 gateway makes it. */
    public function reserve(int $paymentId, ?Money $amount, array $options = []): array
    {
        return $this->reserveRefund($paymentId, $amount, $options);
    }

    /** The gateway's outcome calls and its form maximum (the delta of 16 October). */
    public function settle(int $reservationId, Money $amount, ?string $providerRefundId, array $options = []): array
    {
        return $this->settleRefund($reservationId, $amount, $providerRefundId, $options);
    }

    public function hold(int $reservationId, ?string $providerRefundId, ?Money $amount = null): array
    {
        return $this->holdRefund($reservationId, $providerRefundId, $amount);
    }

    public function release(int $reservationId, string $reason): array
    {
        return $this->releaseRefund($reservationId, $reason);
    }

    public function formMaximum(int $paymentId): Money
    {
        return $this->refundFormMaximum($paymentId);
    }

    /** The gateway books money its provider moved (round 3, REVIEW-c9 H residual: the wrapper names the plugin). */
    public function moved(int $paymentId, ?Money $amount, array $options = []): array
    {
        return $this->refundPayment($paymentId, $amount, $options);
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

$attempt = static function (callable $arm) {
    try {
        return $arm();
    } catch (\Throwable $e) {
        return \get_class($e) . ': ' . $e->getMessage();
    }
};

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
$quietStatus = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_orders_statuses`
      WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
        AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
        AND grants_downloads = 0 AND requires_paid = 0
      ORDER BY id ASC",
)->loadResult();
$methodId = (int) $db->setQuery(
    "SELECT id FROM `{$p}alfa_payments`
      WHERE state = 1 AND type = 'standard'
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.status_on_refunded')), '') IN ('', '0', 'null')
        AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(params, '$.status_on_completed')), '') IN ('', '0', 'null')
      ORDER BY id ASC",
)->loadResult();
$superId = 0;

foreach ($db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 ORDER BY id", 0, 50)->loadColumn() ?: [] as $candidate) {
    if (AlfaHelper::can(section: 'orders', action: 'edit', user: new User((int) $candidate))) {
        $superId = (int) $candidate;

        break;
    }
}

$outcomeTable = $p . 'alfa_refund_report_outcomes';
$torn = false;
$orders = [];
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use (&$db, &$p, &$orders, &$userInfoMark, &$torn, $outcomeTable, $since): void {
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

    if ($owned !== []) {
        $list = implode(',', $owned);
        $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
             UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
        )->loadColumn() ?: []), static fn (int $id): bool => $id > $userInfoMark));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$outcomeTable}` WHERE id_order IN ({$list})")->execute());
        // The payments of these orders, read before their rows go (their notifications are keyed by payment id).
        $payKeys = $db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order IN ({$list})")->loadColumn() ?: [];

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $t) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$t}` WHERE id_order IN ({$list})")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id_order IN ({$list})")->execute());
        $keys = implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $owned));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$keys})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE 'payments.refund.unreconciled.%' AND dedup_key IN ('" . implode("','", array_map(static fn ($id): string => 'payments.refund.unreconciled.' . (int) $id, $payKeys ?: [0])) . "')")->execute());

        foreach ($payKeys ?: [] as $payKey) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $db->quote('payments.refund.beyond.' . (int) $payKey . '.%'))->execute());
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $db->quote('payments.unbooked.' . (int) $payKey . '.%'))->execute());
        }

        // The work the orders' changes owed after their commit, in any state, goes with the orders.
        $guarded(static fn () => OrderTasks::remove(db: $db, orderIds: $owned));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute());

        if ($addresses !== []) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute());
        }
    }

    // The run's product, after the orders that named it: its rows, its stock ledger and its location, by their ids.
    $guarded(static fn () => OwnProduct::cleanup(db: $db));

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    $torn = !$failed;
};

register_shutdown_function($teardown);

$tables = ['alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_activity_log', 'alfa_user_info', 'alfa_documents', 'alfa_notifications', 'alfa_refund_report_outcomes'];
$census = static function () use ($db, $p, $tables): array {
    $counts = [];

    foreach ($tables as $t) {
        $counts[$t] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$t}`")->loadResult();
    }

    return $counts;
};
$before = $census();

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'sgm' . bin2hex(random_bytes(4))) : 0;

$makeOrder = static function (string $tag, float $price, ?Currency $currency = null) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => 0,
        'customer_is_guest' => 1,
        'customer_name' => 'Refund Start ' . $tag,
        'customer_email' => 'invfx-sg-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) ($currency ?? $shopCurrency)->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'staff-guard-matrix-suite',
        'deduct_stock' => false,
        'lines' => [['id_item' => $itemId, 'quantity' => 1, 'total_price_tax_excl' => $price, 'total_price_tax_incl' => $price]],
    ]);
    $orders[] = (int) $made->orderId;
    // A provider word inside a caller's transaction is refused; this suite's arms run their words inside transactions
    // it rolls back, so the run's own orders stand where core's locked staff verb stands (harness/LockedCaller.php).
    \LockedCaller::adopt(orderId: (int) $made->orderId);

    return (int) $made->orderId;
};
$payStandard = static fn (int $orderId, string $tag, float $amount): int => (int) PaymentLedger::create([
    'id_order' => $orderId,
    'payment_type' => 'payment',
    'transaction_status' => 'completed',
    'amount' => $amount,
    'id_payment_method' => $methodId,
    'payment_method' => 'Refund start ' . $tag,
    'transaction_id' => 'SR-' . $run . '-' . $tag,
]);
$payStub = static function (int $orderId, string $tag, float $amount) use ($db, $p, $payStandard): int {
    $id = $payStandard($orderId, $tag, $amount);
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET payment_method_type = 'p262stub', payment_method = 'p262 stub gateway' WHERE id = {$id}")->execute();

    return $id;
};

$ready = $itemId > 0 && $quietStatus > 0 && $methodId > 0 && $superId > 0;

if (!$ready) {
    $check('[SR0] fixtures: this install can host the suite', ['item' => $itemId, 'quiet' => $quietStatus, 'standard' => $methodId, 'super' => $superId], 'every value positive');
    $teardown();
    echo "\nstaff-guard-matrix: {$pass} passed, {$fail} failed\n";

    exit(1);
}

$stub = new P262StubGateway(['name' => 'p262stub', 'type' => 'alfa-payments', 'params' => '{}']);
$stub->setApplication($app);
ExtensionHelper::$extensions[PluginInterface::class]['p262stub:alfa-payments'] = $stub;
// The core asks a payment plugin only when it is installed and Joomla lists it as enabled for the request: the stub is
// given its own row, enabled and public, named by its element, in this process's copy of the extensions table. The
// list of enabled plugins this process already read is dropped and read again now, under the run's guest identity.
ProcessSeam::insert('extensions', [
    'package_id' => 0, 'name' => 'p262stub', 'type' => 'plugin', 'element' => 'p262stub', 'folder' => 'alfa-payments',
    'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
    'manifest_cache' => '{}', 'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
]);
(new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
PluginHelper::getPlugin('alfa-payments');

$money = static fn (string $amount, ?Currency $currency = null): Money => Money::of($amount, $currency ?? $shopCurrency);
$code = $shopCurrency->getCode();
$minor = static fn (Money $m): int => $m->getMinorUnits();
$poolOf = static fn (int $orderId): int => PaymentLedger::refundableNow(orderId: $orderId)->getMinorUnits();
$leftOn = static fn (int $paymentId): int => PaymentLedger::refundableRemainder($paymentId)->getMinorUnits();
$bookedOf = static fn (int $orderId): int => PaymentLedger::bookedRefundable(orderId: $orderId)->getMinorUnits();
$reservedOf = static fn (int $orderId): int => PaymentLedger::refundReservations(orderId: $orderId)['total']->getMinorUnits();
$status = static fn (int $id): string => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$rowOf = static fn (int $id): ?array => $db->setQuery("SELECT id, amount, transaction_status, transaction_id, refund_type, id_refunded_payment, note FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadAssoc() ?: null;
$refundsOf = static fn (int $orderId): array => array_map(
    static fn (array $r): array => [$r['amount'], $r['transaction_status']],
    $db->setQuery("SELECT amount, transaction_status FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund' ORDER BY id")->loadAssocList() ?: [],
);
$entry = static fn (string $reportId, ?string $id, ?Money $amount, string $providerAmount, string $reportedOn, string $status = 'pending'): array => [
    'reportId' => $reportId, 'id' => $id, 'amount' => $amount, 'providerAmount' => $providerAmount, 'providerCurrency' => $amount?->getCurrency()->getCode() ?? 'XXX', 'reportedOn' => $reportedOn, 'status' => $status,
];
$reported = static function (array $byPayment): void {
    P262StubGateway::$reported = $byPayment;
};
// An arm that throws (a call the code under test does not have) fails its check instead of ending the run.
$isolated = static function (callable $arm) use ($db) {
    $db->transactionStart(false);

    try {
        return $arm();
    } catch (\Throwable $e) {
        return \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $db->transactionRollback(false);
    }
};
$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$coreSentences = static fn (array $queue): array => array_values(array_map(
    static fn (array $m): string => (string) $m['message'],
    array_filter($queue, static fn (array $m): bool => \in_array((string) ($m['type'] ?? ''), ['error', 'warning'], true)),
));
$form = static function (array $data) use ($app, $model, $superId, $coreSentences): array {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User($superId));

    try {
        $saved = $model()->saveOrderPayment($data);
    } catch (\Throwable $e) {
        $saved = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $app->loadIdentity(new User(0));
    }

    // Round 3 (the bench's [RS16]): only the core's own sentences, its refusals and warnings, are compared; a message
    // another plugin queues meanwhile (a notification core pushes is saved through the admin model, whose after-save
    // event any plugin may answer with a message) is not this suite's business.
    return ['saved' => $saved, 'messages' => $coreSentences($app->getMessageQueue(true)), 'id' => (int) ($data['id'] ?? 0)];
};
$pendingRow = static fn (int $orderId, int $paymentId, string $amount, string $reference = '', string $state = 'pending'): int => (int) PaymentLedger::create(array_filter([
    'id_order' => $orderId, 'payment_type' => 'refund', 'transaction_status' => $state, 'amount' => $amount,
    'id_refunded_payment' => $paymentId ?: null, 'id_payment_method' => $methodId, 'transaction_id' => $reference ?: null,
    'refund_reason' => 'refund-start-reservation-suite: a refund not settled yet',
], static fn ($v): bool => $v !== null));
$rowItem = static function (int $paymentId, int $rowId, string $amount, string $state) use ($db, $p, $money): string {
    $added = (string) $db->setQuery("SELECT added FROM `{$p}alfa_order_payments` WHERE id = {$rowId}")->loadResult();
    $statusText = Text::_('COM_ALFA_STATUS_' . strtoupper($state));

    return $paymentId > 0
        ? Text::sprintf('COM_ALFA_REFUND_RESERVATION_ROW_ITEM', $paymentId, $rowId, $money($amount)->format(), $statusText, $added)
        : Text::sprintf('COM_ALFA_REFUND_RESERVATION_ROW_ITEM_ORDER', $rowId, $money($amount)->format(), $statusText, $added);
};
$overReserved = static fn (string $requested, int $orderId, string $left, string $reserved, array $items): string => Text::sprintf(
    'COM_ALFA_REFUND_RESERVED_REFUSAL',
    $money($requested)->format(),
    $orderId,
    $money($left)->format(),
    $money($reserved)->format(),
    implode('; ', $items),
);
$api = static fn (string $method): bool => \is_callable([PaymentLedger::class, $method]);
$outcomeOf = static fn ($result): string => \is_array($result) ? (string) ($result['outcome'] ?? '?') : (string) $result;

// The REST order verbs, with their JSON:API answer stubbed (it runs after the books are decided).
final class P262GuardProbeController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
{
    /** @var string */
    protected $name = 'orders';

    public function displayItem($id = null)
    {
        return $this;
    }

    /**
     * The order model asked with no prefix is the API's, as the API application resolves it (this suite runs in the
     * CLI, whose own prefix is the site's). A model asked by its prefix is that one: the order verbs run on the
     * administrator's order model, the one the order screen runs.
     */
    public function getModel($name = '', $prefix = '', $config = [])
    {
        return strtolower((string) $name) === 'order' && $prefix === ''
            ? $this->factory->createModel('Order', 'Api', ['ignore_request' => true])
            : parent::getModel($name, $prefix, $config);
    }
}

// A REST request runs on Joomla's API application, and the verbs are asked on it: the ledger tells staff and API clients
// why it refused a write, never a storefront request, so a verb asked on this suite's site application could not answer
// with the rule's sentence. The API application shares this run's language; the site application is put back after.
$apiApp = $container->get(\Joomla\CMS\Application\ApiApplication::class);
$apiApp->loadLanguage($app->getLanguage());

$rest = static function (string $task, int $orderId, int $paymentId, array $body) use ($app, $apiApp, $superId): array {
    $input = new \Joomla\Input\Input([]);
    $input->post->set('id', $orderId);
    $input->post->set('paymentId', $paymentId);
    $input->set('data', $body);
    $controller = new P262GuardProbeController([], $app->bootComponent('com_alfa')->getMVCFactory(), $apiApp, $input);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    Factory::$application = $apiApp;
    $apiApp->getMessageQueue(true);
    $app->loadIdentity(new User($superId));
    $apiApp->loadIdentity(new User($superId));

    try {
        $controller->execute($task);

        return ['code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        return ['code' => (int) $e->getCode(), 'message' => $e->getMessage()];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $apiApp->loadIdentity(new User(0));
        $apiApp->getMessageQueue(true);
        Factory::$application = $app;
        $app->loadIdentity(new User(0));
        $app->getMessageQueue(true);
    }
};
// A staff user's request: what a plugin writes inside it carries no staff mark (the guard never keys on the user).
$asStaffUser = static function (callable $write) use ($app, $superId) {
    $app->loadIdentity(new User($superId));

    try {
        return $write();
    } finally {
        $app->loadIdentity(new User(0));
    }
};
$snap = static fn (int $id): array => $db->setQuery("SELECT amount, transaction_status, transaction_id, id_payment_method, payment_method_type, plugin_data, note FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadAssoc() ?: [];
$protected = static fn (array $row): array => array_intersect_key($row, array_flip(['amount', 'transaction_status', 'transaction_id', 'id_payment_method', 'payment_method_type']));
$otherMethod = static function () use ($db, $run): int {
    $method = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 0];
    $db->insertObject('#__alfa_payments', $method, 'id');

    foreach (['alfa_payments_en_gb', 'alfa_payments_el_gr'] as $t) {
        if ((string) $db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . $t . "'")->loadResult() !== '') {
            $name = (object) ['id_payment' => (int) $method->id, 'name' => 'Staff guard other ' . $run, 'description' => ''];
            $db->insertObject('#__' . $t, $name);
        }
    }

    return (int) $method->id;
};
// A gateway payment (the stub's, completed, carrying its provider id) with a refund of 60.00 held by its provider under
// a provider refund id (pending); or (rule 1, R6-2) one with no refund.
$fixture = static function (string $tag, bool $refund = true, float $price = 100.0) use ($makeOrder, $payStub, $stub, $money, $run, $db, $p): array {
    $order = $makeOrder('G' . $tag, $price);
    $pay = $payStub($order, 'G' . $tag, 100.0);
    $f = ['order' => $order, 'pay' => $pay, 'payId' => (string) $db->setQuery("SELECT transaction_id FROM `{$p}alfa_order_payments` WHERE id = {$pay}")->loadResult(), 'refund' => 0, 'pid' => ''];

    if ($refund) {
        $f['pid'] = 'rg-' . $tag . '-' . $run;
        $r = $stub->reserve($pay, $money('60.00'));
        $stub->hold((int) $r['reservation'], $f['pid']);
        $f['refund'] = (int) $r['reservation'];
    }

    return $f;
};
// An authorized gateway payment carrying the provider's authorization id (a capture or a void writes over it).
$authorized = static function (string $tag) use ($makeOrder, $methodId, $db, $p, $run): array {
    $order = $makeOrder('A' . $tag, 100.0);
    $id = (int) PaymentLedger::create(['id_order' => $order, 'payment_type' => 'payment', 'transaction_status' => 'authorized', 'amount' => '100.00', 'id_payment_method' => $methodId, 'transaction_id' => 'auth-' . $tag . '-' . $run]);
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET payment_method_type = 'p262stub', payment_method = 'p262 stub gateway' WHERE id = {$id}")->execute();

    return ['order' => $order, 'pay' => $id];
};
$sentence = static fn (string $key, ...$args): string => Text::sprintf($key, ...$args);
$escaped = static fn (string $key, ...$args): string => htmlspecialchars(Text::sprintf($key, ...$args), ENT_QUOTES, 'UTF-8');

// THE CLASS B MATRIX (round 8). Rows: every staff entry point that writes payment or refund rows, from the code.
//   E1 the payment form's save: OrderController::savePayment() -> OrderModel::saveOrderPayment() (its check asks the
//      guard first; its write is PaymentLedger::update($id, $data, staff: true));
//   E2 the REST settle verb: OrderopsController::settlePayment() (the builder ->asStaff(): a refund row through
//      update(), a payment row through the compare-and-set);
//   E3 update()'s staff path: PaymentLedger::update(..., staff: true) (the door E1 writes through), with no user loaded
//      (the guard keys on the mark, never on a user);
//   E4 the compare-and-set's staff path: updateIfStatus(..., staff: true) and the builder ->asStaff()->expectStatus()
//      (the door E2 writes a payment row through);
//   E5 the REST payments verb: OrderopsController::addPayment() -> saveOrderPayment() with no row id (a new row only).
// Columns: S (amount; reference) of a gateway payment's pending refund; R4-6 (settle it); R5-3 (revive it from failed
// into settled); rule 1 (re-method a gateway-collected payment); R6-2 (clear; change its provider id). Each cell states
// what is answered and that the stored row is unchanged. "n/a" cells: the entry point cannot express the change; its
// field is not read (nothing is written).
// Not marked, by design (listed in the report): the REST refund verb, the order screen's ledger, report and credit
// actions (the ledger's own verbs: a new row or the provider's word through the way out), its plugin actions (the
// plugin's own writes, below), and the payment and order deletes (no field write).
echo "\n[GB] the staff guard: every staff entry point x every rule (round 8, class B)\n";

$cells = [];
$rules = [
    'S amount' => ['refund' => true, 'data' => static fn (array $f): array => ['amount' => '10.00'], 'key' => 'COM_ALFA_PAYMENT_REFUND_PENDING_FIXED', 'row' => 'refund'],
    'S reference' => ['refund' => true, 'data' => static fn (array $f): array => ['transaction_id' => 'typed-' . $f['pid']], 'key' => 'COM_ALFA_PAYMENT_REFUND_PENDING_FIXED', 'row' => 'refund'],
    'R4-6 settle' => ['refund' => true, 'data' => static fn (array $f): array => ['transaction_status' => 'refunded'], 'key' => 'COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', 'row' => 'refund'],
    'R5-3 revive' => ['refund' => true, 'failed' => true, 'data' => static fn (array $f): array => ['transaction_status' => 'completed'], 'key' => 'COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', 'row' => 'refund'],
    'rule 1 re-method' => ['refund' => false, 'data' => static fn (array $f): array => ['id_payment_method' => $f['other']], 'key' => 'COM_ALFA_PAYMENT_METHOD_GATEWAY_FIXED', 'row' => 'pay'],
    'R6-2 clear' => ['refund' => false, 'data' => static fn (array $f): array => ['transaction_status' => 'pending', 'transaction_id' => ''], 'key' => 'COM_ALFA_PAYMENT_PROVIDER_ID_FIXED', 'row' => 'pay'],
    'R6-2 change' => ['refund' => false, 'data' => static fn (array $f): array => ['transaction_id' => 'other-' . $f['payId']], 'key' => 'COM_ALFA_PAYMENT_PROVIDER_ID_FIXED', 'row' => 'pay'],
];
$sentenceArgs = static fn (string $rule, array $f): array => match ($rule) {
    'rule 1 re-method' => [$f['pay'], 'p262stub'],
    'R6-2 clear', 'R6-2 change' => [$f['pay'], 'p262stub', $f['payId']],
    default => [$f['refund']],
};
// What each entry point is asked to write for a rule (its own shape), and what it answers.
$doors = [
    'E1 payment form' => static function (string $rule, array $f, array $data) use ($form): array {
        $r = $form(['id' => $f[$f['row']], 'id_order' => $f['order']] + $data);

        return [$r['saved'], $r['messages']];
    },
    'E2 REST settle' => static function (string $rule, array $f, array $data) use ($rest, $snap): array {
        $row = $f[$f['row']];
        $current = (string) $snap($row)['transaction_status'];
        // The verb writes a status move, with transaction_id and a note when given. The S amount and rule 1 fields are
        // not among them (n/a): sent beside the row's own status, the verb answers 200 and writes nothing.
        $body = match ($rule) {
            'S amount' => ['to_status' => $current, 'amount' => '10.00'],
            'S reference' => ['to_status' => 'authorized', 'transaction_id' => $data['transaction_id']],
            // 'refunded' is not a status this verb writes (the refund verb returns money): a settle is 'completed'.
            'R4-6 settle' => ['to_status' => 'completed'],
            'rule 1 re-method' => ['to_status' => $current, 'id_payment_method' => $data['id_payment_method']],
            'R6-2 change' => ['to_status' => 'pending', 'transaction_id' => $data['transaction_id']],
            default => ['to_status' => $data['transaction_status']] + (\array_key_exists('transaction_id', $data) ? ['transaction_id' => $data['transaction_id']] : []),
        };
        $r = $rest('settlePayment', $f['order'], $row, $body);

        return [$r['code'], $r['message']];
    },
    'E3 update() staff path' => static function (string $rule, array $f, array $data): array {
        return [PaymentLedger::update($f[$f['row']], ['id_order' => $f['order']] + $data, staff: true)];
    },
    'E4 compare-and-set staff path' => static function (string $rule, array $f, array $data) use ($snap): array {
        $row = $f[$f['row']];
        $status = (string) $snap($row)['transaction_status'];
        $cas = PaymentLedger::updateIfStatus($row, ['id_order' => $f['order']] + $data, $status, staff: true);
        $builder = PaymentLedger::load($row)->asStaff()->expectStatus($status);

        foreach ($data as $column => $value) {
            $builder->set($column, $value);
        }

        return [$cas, $builder->saveVerdict()];
    },
    'E5 REST payments' => static function (string $rule, array $f, array $data) use ($rest, $db, $p): array {
        // No row id is read: a refund is refused (the refund verb returns money), anything else is a new row.
        $rows = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = " . (int) $f['order'])->loadResult();
        $body = $f['row'] === 'refund'
            ? ['amount' => '10.00', 'payment_type' => 'refund', 'transaction_status' => 'completed']
            : $data + ['amount' => '1.00', 'id' => $f['pay'], 'transaction_status' => 'pending', 'id_payment_method' => $f['other']];
        $before = $rows();
        $r = $rest('addPayment', $f['order'], 0, $body);

        return [$r['code'], $rows() - $before];
    },
];
$wants = static function (string $door, string $rule, array $f) use ($rules, $sentence, $escaped, $sentenceArgs): array {
    $args = $sentenceArgs($rule, $f);

    return match ($door) {
        'E1 payment form' => [false, [$escaped($rules[$rule]['key'], ...$args)]],
        'E2 REST settle' => \in_array($rule, ['S amount', 'rule 1 re-method'], true) ? [0, ''] : [422, $sentence($rules[$rule]['key'], ...$args)],
        'E3 update() staff path' => [false],
        'E4 compare-and-set staff path' => [PaymentLedger::WRITE_FAILED, PaymentLedger::WRITE_FAILED],
        'E5 REST payments' => $rules[$rule]['row'] === 'refund' ? [409, 0] : [0, 1],
    };
};

foreach ($doors as $door => $write) {
    foreach ($rules as $rule => $spec) {
        $R = $isolated(static function () use ($door, $write, $rule, $spec, $fixture, $snap, $protected, $otherMethod, $wants): array {
            // E5 on an order of 200.00 (the gateway payment 100.00): room for a new payment, so the verb's answer is its own.
            $f = $fixture(substr(md5($door . $rule), 0, 6), $spec['refund'], $door === 'E5 REST payments' ? 200.0 : 100.0);
            $f['row'] = $spec['row'];
            $f['other'] = $otherMethod();

            if ($spec['failed'] ?? false) {
                // The refund declined, written by its plugin's compare-and-set (never refused).
                PaymentLedger::updateIfStatus($f['refund'], ['id_order' => $f['order'], 'transaction_status' => 'failed'], 'pending');
            }

            $before = $protected($snap($f[$f['row']]));
            $got = $write($rule, $f, ($spec['data'])($f));

            return [[$got, $protected($snap($f[$f['row']])) === $before], [$wants($door, $rule, $f), true]];
        });
        $na = $door === 'E2 REST settle' && \in_array($rule, ['S amount', 'rule 1 re-method'], true);
        $label = sprintf('[GB] %s x %s: %s; the stored row unchanged', $door, $rule, match (true) {
            $na => 'n/a (the verb writes no such field): 200, nothing written',
            $door === 'E1 payment form' => 'refused before the write with the rule\'s sentence',
            $door === 'E2 REST settle' => '422 with the rule\'s sentence',
            $door === 'E5 REST payments' => $spec['row'] === 'refund' ? 'n/a (a refund is not added here): 409, nothing written' : 'n/a (no stored row is named): a new row of its own (200)',
            default => 'refused under the lock',
        });
        $cells[] = [$door, $rule];
        \is_array($R) && \count($R) === 2 ? $check($label, $R[0], $R[1]) : $check($label, $R, 'the cell ran');
    }
}

// The plugin write kinds: none carries the staff mark, so the guard never refuses them, inside a staff user's request
// or not (main's caution: plugins write payment rows through the plain builder save in webhooks, checkout returns and
// staff-clicked requests, touching amount, payload or bookkeeping; and their compare-and-set ->failed()/->cancelled(),
// captures and settlements).
echo "\n[GP] plugin writes are never refused by the staff guard (round 8, class B)\n";

$plugin = [
    'P1 compare-and-set ->failed() of its held refund' => static function () use ($fixture, $snap): array {
        $f = $fixture('P1');

        return [PaymentLedger::load($f['refund'])->expectStatus('pending')->failed()->saveVerdict(), $snap($f['refund'])['transaction_status']];
    },
    'P2 compare-and-set ->cancelled() of its held refund' => static function () use ($fixture, $snap): array {
        $f = $fixture('P2');

        return [PaymentLedger::load($f['refund'])->expectStatus('pending')->cancelled()->saveVerdict(), $snap($f['refund'])['transaction_status']];
    },
    'P3 capture: compare-and-set ->completed()->transactionId() over the authorization id' => static function () use ($authorized, $snap, $run): array {
        $a = $authorized('P3');

        return [PaymentLedger::load($a['pay'])->expectStatus('authorized')->completed()->transactionId('cap-P3-' . $run)->saveVerdict(), $snap($a['pay'])['transaction_id'] === 'cap-P3-' . $run];
    },
    'P4 settlement: settleRefund() of its held refund' => static function () use ($fixture, $stub, $money, $snap): array {
        $f = $fixture('P4');

        return [$stub->settle($f['refund'], $money('60.00'), $f['pid'], ['final' => true])['outcome'], $snap($f['refund'])['transaction_status']];
    },
    'P5 builder ->save() of a gateway payment\'s amount (no compare-and-set)' => static function () use ($fixture, $snap): array {
        $f = $fixture('P5', false);

        return [PaymentLedger::load($f['pay'])->amount('90.00')->save() === $f['pay'], (string) $snap($f['pay'])['amount']];
    },
    'P6 builder ->save() of its payload' => static function () use ($fixture, $snap): array {
        $f = $fixture('P6', false);

        return [PaymentLedger::load($f['pay'])->pluginData(['p262' => 'payload'])->save() === $f['pay'], str_contains((string) $snap($f['pay'])['plugin_data'], 'p262')];
    },
    'P7 builder ->save() as bookkeeping (a note)' => static function () use ($fixture, $snap): array {
        $f = $fixture('P7', false);

        return [PaymentLedger::load($f['pay'])->note('p262 bookkeeping')->bookkeeping()->save() === $f['pay'], (string) $snap($f['pay'])['note']];
    },
    'P8 the header recipe: ->completed()->transactionId()->save() over the authorization id (N1)' => static function () use ($authorized, $snap, $run): array {
        $a = $authorized('P8');

        return [PaymentLedger::load($a['pay'])->completed()->transactionId('ch-P8-' . $run)->save() === $a['pay'], $snap($a['pay'])['transaction_id'] === 'ch-P8-' . $run];
    },
    'P9 Standard\'s void recipe: ->cancelled()->transactionId()->save() (N1)' => static function () use ($authorized, $snap, $run): array {
        $a = $authorized('P9');

        return [PaymentLedger::load($a['pay'])->cancelled()->transactionId('void-P9-' . $run)->save() === $a['pay'], $snap($a['pay'])['transaction_id'] === 'void-P9-' . $run];
    },
    'P10 builder ->save() settling its own held refund (no compare-and-set)' => static function () use ($fixture, $snap): array {
        $f = $fixture('P10');

        return [PaymentLedger::load($f['refund'])->refunded()->save() === $f['refund'], $snap($f['refund'])['transaction_status']];
    },
    'P11 builder ->save() of its held refund\'s amount (the provider\'s new figure)' => static function () use ($fixture, $snap): array {
        $f = $fixture('P11');

        return [PaymentLedger::load($f['refund'])->amount('50.00')->save() === $f['refund'], (string) $snap($f['refund'])['amount']];
    },
];
$pluginWants = [
    'P1 compare-and-set ->failed() of its held refund' => [PaymentLedger::WRITE_OK, 'failed'],
    'P2 compare-and-set ->cancelled() of its held refund' => [PaymentLedger::WRITE_OK, 'cancelled'],
    'P3 capture: compare-and-set ->completed()->transactionId() over the authorization id' => [PaymentLedger::WRITE_OK, true],
    'P4 settlement: settleRefund() of its held refund' => [PaymentLedger::OUTCOME_OK, 'refunded'],
    'P5 builder ->save() of a gateway payment\'s amount (no compare-and-set)' => [true, '90.00000000'],
    'P6 builder ->save() of its payload' => [true, true],
    'P7 builder ->save() as bookkeeping (a note)' => [true, 'p262 bookkeeping'],
    'P8 the header recipe: ->completed()->transactionId()->save() over the authorization id (N1)' => [true, true],
    'P9 Standard\'s void recipe: ->cancelled()->transactionId()->save() (N1)' => [true, true],
    'P10 builder ->save() settling its own held refund (no compare-and-set)' => [true, 'refunded'],
    'P11 builder ->save() of its held refund\'s amount (the provider\'s new figure)' => [true, '50.00000000'],
];

foreach ($plugin as $kind => $write) {
    $R = $isolated(static fn () => $asStaffUser($write));
    $check(sprintf('[GP] %s, inside a staff user\'s request: written, never refused', $kind), $R, $pluginWants[$kind]);
}

// Main's pair: the same plugin-style builder save inside a staff user's request is written; through a staff entry
// point (the mark) that changes a protected field it is refused.
$R = $isolated(static function () use ($fixture, $snap, $asStaffUser): array {
    $f = $fixture('M1', false);
    $plain = $asStaffUser(static fn () => PaymentLedger::load($f['pay'])->amount('95.00')->pluginData(['p262' => 'm1'])->save() === $f['pay']);
    $before = $snap($f['pay']);
    $marked = $asStaffUser(static fn () => PaymentLedger::load($f['pay'])->asStaff()->transactionId('other-' . $f['payId'])->save());
    $markedAmount = PaymentLedger::load($f['refund'] ?: $f['pay'])->asStaff()->set('transaction_status', 'pending')->transactionId('')->save();

    return [$plain, (string) $before['amount'], $marked, $markedAmount, $snap($f['pay'])['transaction_id'] === $f['payId']];
});
$check('[GP] (main) a plugin-style builder ->save() of a gateway payment\'s amount and payload inside a staff user\'s request: written; the same builder marked as a staff write (->asStaff()) changing or clearing its provider id: refused, the id stands', $R, [true, '95.00000000', false, false, true]);
$check('[GB0] non-vacuous: every staff entry point x every rule ran (5 x 7 cells)', \count($cells), 35);

// [X] the run left nothing.
P262StubGateway::$reported = [];
unset(ExtensionHelper::$extensions[PluginInterface::class]['p262stub:alfa-payments']);
$check('[X1] no transaction is left open', TransactionState::isOpen($db), false);
$teardown();
$after = $census();
$moved = [];

foreach ($after as $t => $count) {
    if ($count !== $before[$t]) {
        $moved[$t] = $count - $before[$t];
    }
}

$check('[X2] the suite left every table it touched as it found it (rows counted)', $moved, []);
$check('[X2] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X3] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X4] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[SH] no shop row was changed: the stub\'s plugin row lived in this process only', ProcessSeam::untouched(), []);

echo "\nstaff-guard-matrix: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

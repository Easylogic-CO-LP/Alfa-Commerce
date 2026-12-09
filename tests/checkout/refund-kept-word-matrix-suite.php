<?php

/**
 * Later provider words about a word core keeps for staff, proven cell by cell (2.1.0, round 8, class A: REVIEW-c9 R7-2,
 * R7-3, the payments session's Viva finding and their neighbours).
 *
 * A word is KEPT while core holds it on a row for staff: a refund row, pending or authorized, marked
 * EVENT_REFUND_UNRECONCILED, whose report core lists (settled-kept, held-kept, a beyond row, a split row, a reservation
 * carrying a kept word, a books-refused gateway_moved row, an H-kept row). Main's rule: every later provider word about
 * a kept word is only ADDED to what staff see; it is never booked, re-figured, re-marked as another state, released or
 * split by itself. The row's own one word again (the same id, or with none the same row, key or report; the same figure
 * and kind) is answered as before. Any other figure under the same identity, a hold after a settle or a settle after a
 * hold is recorded on the row's report. Round 8b (main's corrections): a NEW provider id is a NEW refund, booked or
 * kept on a row of its own, never added to another id's row; an id-less word kept beyond its request's booked refund,
 * or a bare one, is named by its figure, so an id-less word at another figure is another word, on a row of its own (every figure and id, latest first, with its kind; one timeline entry per new fact; the
 * listing and the notification name the figures), the answer is OUTCOME_UNRECONCILED naming the row, and nothing in the
 * books changes. Record this refund books the latest settled figure and names the earlier ones in its audit; reconcile
 * and dismiss resolve the report as a whole.
 *
 * Round 8c (REVIEW-c9 R8-1, R8-2; main's N8-1, N8-2; the payments session's Stripe RB-8): a word under a request key
 * finds the key's one refund whatever kept it (its reservation, 'beyond:K', beyondDecision() under the provider id,
 * resurface()); the row's own word again is decided under the order's lock and asked again where the books are
 * written; Record books the latest figure received, in arrival order, repeats included; the key's one refund kept with
 * no provider id, named under the key at the same figure with an id, is that refund (added; the row takes the id); a
 * provider id no row carries, named on a settled or released reservation, is a new refund on its own row.
 *
 * ONE table-driven arm set: {18 kept states} x {settle, a part, hold, hold with no figure, gateway_moved by reference,
 * by request key, bare, the provider's failure report} x {the same provider id, a new one, none} x {the same figure,
 * one below, one above}, each cell with its expected answer; then the book-when-room pin, the whole-report
 * resolutions, two provider ids under one request ([KD]), the key's refund however kept ([KE]), two deliveries at
 * once in three processes ([KF]), arrival order ([KG]), the id given late ([KH]) and a new id on a settled or released
 * reservation ([KI]). Every arm but [KF] runs inside a transaction that is rolled back ([KF]'s committed fixtures are
 * removed by the teardown). The orders are paid with a Standard method and placed in a quiet status of the run's own
 * (harness/OwnMethods.php, harness/OwnStatuses.php, in this process's copies of their tables, which [KF]'s workers
 * adopt), the staff verbs act as the run's own Super User (harness/OwnShop.php), and [X2] counts every table of the
 * site on a connection of its own (harness/BackgroundTables.php).
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/refund-kept-word-matrix-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LockedCaller.php';
// A notice raised inside an arm's rolled-back transaction stands in the notice journal until a commit that never comes:
// it is read through the journal, as the row the commit would write.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/JournalNotices.php';

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeWriter;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderMoneyLock;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\RefundMark;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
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

echo "Later provider words about a word kept for staff: only added to what staff see (round 8, class A)\n\n";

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
// The status the run's orders are placed in: a quiet one of the run's own (OwnStatuses), in this process's copies.
$quietStatus = OwnStatuses::make($db, 'refund-kept-word-matrix quiet');
// The run's own Standard method that maps no order status, in this process's copies of the method tables (OwnMethods),
// before the first fixture; the shipping method engage() asks for is never used.
[$methodId] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'refund-kept-word-matrix payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'refund-kept-word-matrix carrier', 'params' => []],
);
// The staff verbs act as the run's own Super User, never as a person of the shop.
$superId = OwnShop::superUser($db, 'refund-kept-word-matrix');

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
        // The disputes that booked the run's chargebacks, should one outlive its isolated arm: their notices and their
        // outgoing rows, then the records, before the payment rows they name (the work they queued goes with the
        // orders' own, below).
        $disputeIds = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_order_disputes` WHERE id_order IN ({$list})")->loadColumn() ?: []);

        foreach ($disputeIds as $disputeId) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(DisputeLedger::NOTICE_PREFIX . $disputeId))->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic = " . $db->quote(OutboundTopics::ORDER_DISPUTE) . " AND subject_id IN ({$list})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_order_disputes` WHERE id_order IN ({$list})")->execute());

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
        // The work the run's committed changes owed after their commit (singles, notices, the disputes' e-mail and
        // event work), with the orders.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->execute());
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

// The census: every table of the site, on a connection of the census's own, which never counts this process's copies.
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rkw' . bin2hex(random_bytes(4))) : 0;

$makeOrder = static function (string $tag, float $price, ?Currency $currency = null) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => 0,
        'customer_is_guest' => 1,
        'customer_name' => 'Refund Start ' . $tag,
        'customer_email' => 'invfx-kw-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) ($currency ?? $shopCurrency)->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'refund-kept-word-matrix-suite',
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
    echo "\nrefund-kept-word-matrix: {$pass} passed, {$fail} failed\n";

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
// A chargeback is booked by its dispute only. $lostDispute: the payment's own plugin tells core that the bank decided a
// dispute of the amount against the shop, and core books that chargeback. $wonDispute: the same dispute is then decided
// for the shop, and core books the money's return. A dispute core does not write throws, so the arm fails with why.
$disputeWriter = static fn (int $paymentId): DisputeWriter => DisputeWriter::gateway(element: (string) $db->setQuery("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$paymentId}")->loadResult());
$disputeSaved = static function (DisputeVerdict $verdict): DisputeVerdict {
    if (!$verdict->isWritten()) {
        throw new \RuntimeException('the dispute was not written: ' . $verdict->message);
    }

    return $verdict;
};
$lostDispute = static function (int $paymentId, Money $amount, string $reference) use ($disputeWriter, $disputeSaved): array {
    $disputeSaved(DisputeLedger::for(paymentId: $paymentId, reference: $reference, writer: $disputeWriter($paymentId))
        ->amount(amount: PublishedDecimal::money(money: $amount), currency: $amount->getCurrency()->getCode())
        ->lost()
        ->save());

    return ['payment' => $paymentId, 'reference' => $reference];
};
$wonDispute = static fn (array $lost): DisputeVerdict => $disputeSaved(
    DisputeLedger::for(paymentId: $lost['payment'], reference: $lost['reference'], writer: $disputeWriter($lost['payment']))->won()->save(),
);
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

$settledSum = static fn (int $paymentId): string => (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$paymentId} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();
$rowState = static fn (int $id): array => $db->setQuery("SELECT amount, transaction_status, transaction_id FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadAssoc() ?: [];
$wordEntries = static fn (int $orderId, int $rowId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND entity_id = {$rowId} AND event = 'payment.refund_word_added'")->loadResult();
// The core's report of a kept row, as the order screen and the way out read it: [id, amount (minor), status, words (latest first)].
$reportOfRow = static function (int $paymentId, int $rowId): ?array {
    foreach (PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'] as $report) {
        if ($report['reportId'] === PaymentLedger::REPORT_RESERVATION_PREFIX . $rowId) {
            return [
                $report['id'],
                $report['amount']?->getMinorUnits(),
                $report['status'],
                array_map(static fn (array $w): array => [$w['kind'], $w['id'], $w['amount']], (array) ($report['words'] ?? [])),
            ];
        }
    }

    return null;
};
$minorOf = static fn (string $figure): int => $money($figure)->getMinorUnits();
$less = static fn (string $figure): string => number_format((float) $figure - 2.0, 2, '.', '');

// THE KEPT STATES (each built on its own order: 100.00 paid through the stub gateway unless said otherwise). 'keyed':
// the row is the kept refund of a request key (a word under that key is about it); 'bare': the row keeps a word with no
// id and no key (the bare lane names it by its figure only); 'figureNamed' (round 8b, main's correction): the row keeps
// an id-less word beyond its request's booked refund, or a bare one, whose figure IS its identity, so an id-less word at
// another figure is another word, on a row of its own, also when it names this row; 'collect': what lets the books
// take it, for Record. Round 8c: 'room' (collected, room left: another refund is booked on its own), 'holdApart' (a
// hold under a new id is held on a row of its own that reserves), 'H' (the word is another plugin's: kept for staff,
// never released by it), 'keyedOne' (the request's ONE refund kept with no provider id, N8-2).
$states = [
    'K1a settled-kept (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money, $run): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    'K1b settled-kept (no id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->settle((int) $r['reservation'], $money('30.00'), null, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => null, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false, 'keyedOne' => true,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    'K2a held-kept (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->hold((int) $r['reservation'], 'p-' . $t, $money('30.00'));

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'pending', 'key' => $key, 'keyed' => true, 'bare' => false,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    'K2b held-kept (no id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->hold((int) $r['reservation'], null, $money('30.00'));

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => null, 'figure' => '30.00', 'kind' => 'pending', 'key' => $key, 'keyed' => true, 'bare' => false, 'keyedOne' => true,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    'K3 beyond row' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        // The request's one refund with no id is booked at 30.00; the provider then says 28.00 with no id: kept for staff.
        $stub->settle((int) $r['reservation'], $money('30.00'), null, ['final' => true]);
        $kept = $stub->settle((int) $r['reservation'], $money('28.00'), null, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '28.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false, 'figureNamed' => true,
            'room' => true, 'holdApart' => true, 'collect' => static fn () => null];
    },
    'K4 split row' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('60.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        // A part (30.00 of 60.00, under its own id) settled while the payment is not collected: split off and kept.
        $part = $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $part['refund_id'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => false, 'bare' => false,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    'K5 reservation keeping a word the books refused (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money, $lostDispute, $wonDispute): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        // 95.00 charged back meanwhile: 5.00 of room; the provider settles the 30.00.
        $cb = $lostDispute(paymentId: $pay, amount: $money('95.00'), reference: 'cb-' . $t);
        $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false, 'holdApart' => true,
            'collect' => static fn () => $wonDispute($cb)];
    },
    'K5b reservation keeping a word (R6-1 lane)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        // Held under its id while collected; the payment then set cancelled; the gateway books that id: kept on it.
        $stub->hold((int) $r['reservation'], 'p-' . $t);
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    'K6a books-refused gateway_moved row (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money, $lostDispute, $wonDispute): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $cb = $lostDispute(paymentId: $pay, amount: $money('50.00'), reference: 'cb-' . $t);
        $kept = $stub->moved($pay, $money('60.00'), ['gateway_moved' => true, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => 'p-' . $t, 'figure' => '60.00', 'kind' => 'settled', 'key' => null, 'keyed' => false, 'bare' => false, 'holdApart' => true,
            'collect' => static fn () => $wonDispute($cb)];
    },
    'K6b books-refused gateway_moved row (bare)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money, $lostDispute, $wonDispute): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $cb = $lostDispute(paymentId: $pay, amount: $money('50.00'), reference: 'cb-' . $t);
        $kept = $stub->moved($pay, $money('60.00'), ['gateway_moved' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '60.00', 'kind' => 'settled', 'key' => null, 'keyed' => false, 'bare' => true, 'figureNamed' => true, 'holdApart' => true,
            'collect' => static fn () => $wonDispute($cb)];
    },
    'K7a H-kept row (id)' => static function (string $t) use ($makeOrder, $payStandard, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStandard($order, $t, 100.0);
        $kept = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => null, 'keyed' => false, 'bare' => false,
            'H' => true, 'collect' => static fn () => null];
    },
    'K7b H-kept row (request key)' => static function (string $t) use ($makeOrder, $payStandard, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStandard($order, $t, 100.0);
        $kept = $stub->moved($pay, $money('20.00'), ['gateway_moved' => true, 'request_key' => 'k-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '20.00', 'kind' => 'settled', 'key' => 'k-' . $t, 'keyed' => true, 'bare' => false, 'figureNamed' => true,
            'H' => true, 'collect' => static fn () => null];
    },
    // Round 8c (REVIEW-c9 section 15.1: the kept states the matrix lacked). A RESURFACED row: kept 30.00 under P (the
    // payment cancelled), collected, staff dismissed its report, the provider's P 30.00 came back once for staff.
    'K8 resurfaced row (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t, ['final' => true]);
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
        PaymentLedger::dismissReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $r['reservation'], 'p262: the provider says it was not refunded');
        $back = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $back['refund_id'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'room' => true, 'holdApart' => true, 'collect' => static fn () => null];
    },
    // beyondDecision(): the request's reservation released, 95.00 charged back, the provider moves 30.00 under the key:
    // the books refuse it, kept on 'beyond:K' (no id) or under the provider's id P.
    'K9a beyondDecision row (no id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money, $lostDispute, $wonDispute): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::releaseRefund(reservationId: (int) $r['reservation'], reason: 'p262: the provider declined it', options: ['plugin' => 'p262stub']);
        $cb = $lostDispute(paymentId: $pay, amount: $money('95.00'), reference: 'cb-' . $t);
        $kept = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'request_key' => $key]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'keyedOne' => true, 'holdApart' => true,
            'collect' => static fn () => $wonDispute($cb)];
    },
    'K9b beyondDecision row (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money, $lostDispute, $wonDispute): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::releaseRefund(reservationId: (int) $r['reservation'], reason: 'p262: the provider declined it', options: ['plugin' => 'p262stub']);
        $cb = $lostDispute(paymentId: $pay, amount: $money('95.00'), reference: 'cb-' . $t);
        $kept = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'request_key' => $key, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'holdApart' => true,
            'collect' => static fn () => $wonDispute($cb)];
    },
    // ownRow(): another provider refund (Q 20.00) kept on its own row beside a reservation held under P (the payment
    // cancelled meanwhile). The row is Q's, not the request's: a word under the key is about the reservation.
    'K10 ownRow beside a reservation (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('60.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        $stub->hold((int) $r['reservation'], 'h-' . $t, $money('60.00'));
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $own = $stub->settle((int) $r['reservation'], $money('20.00'), 'p-' . $t);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $own['refund_id'], 'id' => 'p-' . $t, 'figure' => '20.00', 'kind' => 'settled', 'key' => $key, 'keyed' => false, 'bare' => false,
            'collect' => static fn () => PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed'])];
    },
    // keepNotTheirs() HELD: a plugin that is not the payment's own holds a reservation of it under Q (an H-kept held row).
    'K11 H-kept HELD row (id)' => static function (string $t) use ($makeOrder, $payStandard, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStandard($order, $t, 100.0);
        $r = PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('30.00'));
        $kept = $stub->hold((int) $r['reservation'], 'p-' . $t, $money('30.00'));

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'pending', 'key' => null, 'keyed' => false, 'bare' => false,
            'H' => true, 'collect' => static fn () => null];
    },
    // keepForStaff() HELD: the request's one refund with no id booked at 30.00; the provider then HOLDS 28.00 with no id.
    'K12 keepForStaff HELD beyond row (no id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        $stub->settle((int) $r['reservation'], $money('30.00'), null, ['final' => true]);
        $kept = $stub->hold((int) $r['reservation'], null, $money('28.00'));

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '28.00', 'kind' => 'pending', 'key' => $key, 'keyed' => true, 'bare' => false, 'figureNamed' => true,
            'room' => true, 'holdApart' => true, 'collect' => static fn () => null];
    },
];
// Which kept states carry a provider id (a row that carries none has no "same id").
$carriesId = static fn (string $stateName): bool => str_contains($stateName, '(id)') || str_starts_with($stateName, 'K4') || str_starts_with($stateName, 'K5b');
// Round 8c (REVIEW-c9 section 15.1): a settle that is not final (a part), a hold with no figure (the whole), a figure
// above the kept one.
$channels = ['settle', 'settle part', 'hold', 'hold no figure', 'gateway_moved reference', 'gateway_moved request_key', 'gateway_moved bare', 'release'];
$identities = ['same id', 'new id', 'no id'];
$figures = ['same figure', 'other figure', 'figure above'];
$figureOf = static fn (string $kept, string $fig): string => match ($fig) {
    'same figure' => $kept,
    'other figure' => number_format((float) $kept - 2.0, 2, '.', ''),
    default => number_format((float) $kept + 4.0, 2, '.', ''),
};
$deliver = static function (array $s, string $channel, ?string $id, string $figure, string $t) use ($stub, $money): array {
    return match ($channel) {
        'settle' => $stub->settle($s['row'], $money($figure), $id, ['final' => true]),
        'settle part' => $stub->settle($s['row'], $money($figure), $id),
        'hold' => $stub->hold($s['row'], $id, $money($figure)),
        'hold no figure' => $stub->hold($s['row'], $id),
        'gateway_moved reference' => $stub->moved($s['pay'], $money($figure), ['gateway_moved' => true, 'transaction_id' => (string) $id]),
        'gateway_moved request_key' => $stub->moved($s['pay'], $money($figure), ['gateway_moved' => true, 'request_key' => $s['key'] ?? 'fresh-' . $t] + ($id !== null ? ['transaction_id' => $id] : [])),
        'gateway_moved bare' => $stub->moved($s['pay'], $money($figure), ['gateway_moved' => true]),
        // The provider reports the refund failed (round 8b: releaseRefund() is a later word too).
        'release' => PaymentLedger::releaseRefund(reservationId: $s['row'], reason: 'p262: the provider reports it failed', options: ['plugin' => 'p262stub'] + ($id !== null ? ['provider_refund_id' => $id] : [])),
    };
};
// The cells a channel has: a reference always carries an id; the bare lane never does; a key with no id or a new id
// (round 8b: the new-id rule through every entry point); a release and a hold with no figure state none (one cell per
// id); a row that carries no provider id has no "same id".
$valid = static fn (bool $hasId, string $channel, string $identity, string $fig): bool => !($identity === 'same id' && !$hasId)
    && !($channel === 'gateway_moved reference' && $identity === 'no id')
    && !($channel === 'gateway_moved request_key' && $identity === 'same id')
    && !($channel === 'gateway_moved bare' && $identity !== 'no id')
    && !(\in_array($channel, ['release', 'hold no figure'], true) && $fig !== 'same figure');
// Whether the word is about the kept word (its identity names the row). Round 8b (main's corrections): a NEW provider id
// is a NEW refund (different money), never a word about the kept one; an id-less word named by its figure at another
// figure is another word. Round 8c (main's N8-2): the request's ONE refund kept with no provider id ('keyedOne': its
// reservation, or 'beyond:K'), named under its key (a settle or hold naming the row, or the request key) at the SAME
// figure with a provider id, is that refund identified: added, and the row takes the id. R8-1: a word under the key
// finds the key's kept refund whatever kept it (the reservation, 'beyond:K', beyondDecision() under the id, resurface()).
$reaches = static function (array $s, string $channel, string $identity, string $fig): bool {
    if ($identity === 'new id') {
        return ($s['keyedOne'] ?? false) && $fig === 'same figure' && \in_array($channel, ['settle', 'settle part', 'hold', 'hold no figure', 'gateway_moved request_key'], true);
    }

    if (($s['figureNamed'] ?? false) && $identity === 'no id' && $fig !== 'same figure') {
        return false;
    }

    return match ($channel) {
        'settle', 'settle part', 'hold', 'hold no figure' => true,
        // A failure the provider reports about the kept word is added to its report; a plugin not the payment's own may
        // not release (H rows: refused, nothing ends).
        'release' => !($s['H'] ?? false),
        'gateway_moved reference' => $identity === 'same id',
        'gateway_moved request_key' => $s['keyed'],
        'gateway_moved bare' => $s['bare'] && $fig === 'same figure',
    };
};
// Another refund or word the books take on its own ('room': collected, room left): a settle or gateway_moved word under a
// new provider id, a reference, or a bare word; never an id-less word beyond the booked request (kept for staff, V).
$booksTakeOf = static fn (array $s, string $channel, string $identity): bool => ($s['room'] ?? false)
    && (\in_array($channel, ['gateway_moved reference', 'gateway_moved bare'], true) || (\in_array($channel, ['settle', 'settle part', 'gateway_moved request_key'], true) && $identity === 'new id'));
// A hold under a new provider id on a payment that is the gateway's own and collected: held on its own row, which reserves.
$heldApartOf = static fn (array $s, string $channel, string $identity): bool => $channel === 'hold' && $identity === 'new id' && ($s['holdApart'] ?? false);
$kindOf = static fn (string $channel): string => match ($channel) { 'hold', 'hold no figure' => 'pending', 'release' => 'failed', default => 'settled' };

echo "\n[KA] every kept state x every later word (round 8, class A; round 8c: 18 kept states, 8 channels, 3 figures)\n";

$cells = 0;
$tally = ['unchanged' => 0, 'added' => 0, 'identified' => 0, 'another word' => 0];

foreach ($states as $stateName => $build) {
    foreach ($channels as $channel) {
        foreach ($identities as $identity) {
            foreach ($figures as $fig) {
                if (!$valid($carriesId($stateName), $channel, $identity, $fig)) {
                    continue;
                }

                $cells++;
                $R = $isolated(static function () use ($stateName, $build, $channel, $identity, $fig, $deliver, $reaches, $kindOf, $booksTakeOf, $heldApartOf, $figureOf, $settledSum, $rowState, $wordEntries, $reportOfRow, $minorOf, $money, $db, $p, $app): array {
                    $t = 'ka' . substr(md5($stateName . $channel . $identity . $fig), 0, 8);
                    $s = $build($t) + ['name' => $stateName];
                    $id = match ($identity) { 'same id' => $s['id'], 'new id' => 'n-' . $t, default => null };
                    $figure = $figureOf($s['figure'], $fig);
                    // A release states no figure: its word on the report has none; a hold with no figure is the whole the
                    // report states.
                    $wordFigure = $channel === 'release' ? '' : $figure;
                    $reach = $reaches($s, $channel, $identity, $fig);
                    $kind = $kindOf($channel);
                    $own = $reach && $kind === $s['kind'] && $fig === 'same figure' && $identity !== 'new id';
                    $added = $reach && !$own;
                    // N8-2: the key's one refund kept with no id, named at its figure with a provider id: the row takes it.
                    $takesId = $reach && $identity === 'new id';
                    $before = [$rowState($s['row']), $settledSum($s['pay']), $wordEntries($s['order'], $s['row'])];
                    $w0 = [$s['kind'], (string) $s['id'], $s['figure']];

                    $answer = $deliver($s, $channel, $id, $figure, $t);
                    $class = static fn (array $a): string|int => (int) $a['refund_id'] === $s['row'] ? 'R' : ((int) $a['refund_id'] > 0 ? 'other' : 0);
                    $report = $reportOfRow($s['pay'], $s['row']);

                    // What staff must see: every word, latest first; the report states the latest settled figure.
                    $words = $added ? [[$kind, (string) $id, $wordFigure], $w0] : [$w0];
                    $settledWords = array_values(array_filter($words, static fn (array $w): bool => $w[0] === 'settled'));
                    $figuredWords = array_values(array_filter($words, static fn (array $w): bool => \in_array($w[0], ['settled', 'pending'], true)));
                    $stated = $settledWords[0] ?? $figuredWords[0] ?? $words[0];
                    $ids = array_values(array_filter(array_column($words, 1), static fn (string $x): bool => $x !== ''));
                    $wantReport = [$stated[1] !== '' ? $stated[1] : ($ids[0] ?? null), $minorOf($stated[2]), $settledWords !== [] ? 'settled' : 'pending', $words];

                    // Another word (its identity does not name the row): its own handling; the kept row unchanged.
                    $booksTake = !$reach && $booksTakeOf($s, $channel, $identity);
                    $heldApart = !$reach && $heldApartOf($s, $channel, $identity);
                    $got = [
                        'answer' => [$answer['outcome'], $class($answer)],
                        'row' => $rowState($s['row']),
                        'report' => $report,
                        'listed and blocking' => $report !== null && PaymentLedger::refundStartRefusal(orderId: $s['order']) !== null,
                        'timeline' => $wordEntries($s['order'], $s['row']) - $before[2],
                        'books' => number_format((float) $settledSum($s['pay']) - (float) $before[1], 2, '.', ''),
                    ];
                    $want = [
                        'answer' => match (true) {
                            $reach => [PaymentLedger::OUTCOME_UNRECONCILED, 'R'],
                            // A release of another refund with no row of its own, or by a plugin that is not the payment's.
                            $channel === 'release' => [PaymentLedger::OUTCOME_REFUSED, 0],
                            // Another refund held with no figure: the gateway names the figure (an H row keeps the row's).
                            $channel === 'hold no figure' && !($s['H'] ?? false) => [PaymentLedger::OUTCOME_REFUSED, 0],
                            $booksTake => [PaymentLedger::OUTCOME_OK, 'other'],
                            $heldApart => [PaymentLedger::OUTCOME_RESERVED, 'other'],
                            default => [PaymentLedger::OUTCOME_UNRECONCILED, 'other'],
                        },
                        'row' => $takesId ? ['transaction_id' => $id] + $before[0] : $before[0],
                        'report' => $wantReport,
                        'listed and blocking' => true,
                        'timeline' => $added ? 1 : 0,
                        'books' => $booksTake ? $figure : '0.00',
                    ];
                    $got['row'] = ['transaction_id' => $got['row']['transaction_id'] ?? null] + $got['row'];
                    $want['row'] = ['transaction_id' => $want['row']['transaction_id'] ?? null] + $want['row'];

                    if ($reach) {
                        // The same word again: nothing new is written.
                        $again = $deliver($s, $channel, $id, $figure, $t);
                        $got['again'] = [$again['outcome'], $class($again), $wordEntries($s['order'], $s['row']) - $before[2]];
                        $want['again'] = [PaymentLedger::OUTCOME_UNRECONCILED, 'R', $added ? 1 : 0];
                    }

                    if ($added) {
                        // The listing and the notification name the figures.
                        $html = LayoutHelper::render('order.unbooked_refunds', ['unbooked' => PaymentLedger::unbookedProviderRefunds(orderId: $s['order']), 'currency' => PaymentLedger::paidTotal($s['order'])->getCurrency()], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
                        $note = (string) (\JournalNotices::row($db, 'payments.refund.unreconciled.' . $s['pay'])['message'] ?? '');
                        // The stored notice is in the shop's default administrator language: it names the payment and
                        // the refund row as that language's sentence does.
                        $named = NotificationText::snapshot(NotificationText::of('COM_ALFA_NOTIFY_KEPT_WORD_MSG', $s['pay'], $s['row'], '', '', '', ''));
                        $rowAt = strpos($named, '#' . $s['row'], (int) strpos($named, '#' . $s['pay']) + \strlen('#' . $s['pay']));
                        $named = $rowAt === false ? $named : substr($named, 0, $rowAt + \strlen('#' . $s['row']));
                        $got['shown'] = [str_contains($html, $s['figure']) && str_contains($html, $wordFigure), str_contains($note, $named) && str_contains($note, $s['figure'])];
                        $want['shown'] = [true, true];

                        // Record this refund, once the books can take it: the latest settled figure; the earlier words in its audit.
                        ($s['collect'])();
                        $recorded = PaymentLedger::recordReportedRefund($s['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $s['row']);
                        $audit = (string) $db->setQuery("SELECT reason FROM `{$p}alfa_refund_report_outcomes` WHERE id_payment = {$s['pay']} AND report_id = " . $db->quote(PaymentLedger::REPORT_RESERVATION_PREFIX . $s['row']))->loadResult();
                        $settledReport = $wantReport[2] === 'settled';
                        $earlier = explode('%s', Text::_('COM_ALFA_RECORD_REFUND_EARLIER'))[0];
                        $got['record'] = [$recorded['outcome'], $settledReport ? (string) $rowState($s['row'])['amount'] : null, $settledReport ? str_contains($audit, $earlier) : null];
                        $want['record'] = [$settledReport ? PaymentLedger::OUTCOME_OK : PaymentLedger::OUTCOME_REFUSED, $settledReport ? number_format((float) $stated[2], 8, '.', '') : null, $settledReport ? true : null];
                    }

                    return [$got, $want, $reach ? ($own ? 'unchanged' : ($takesId ? 'identified' : 'added')) : 'another word'];
                });

                if (!\is_array($R) || \count($R) !== 3) {
                    $check(sprintf('[KA] %s x %s x %s x %s', $stateName, $channel, $identity, $fig), $R, 'the cell ran');

                    continue;
                }

                [$got, $want, $verdict] = $R;
                $tally[$verdict]++;
                $s = ['H' => str_starts_with($stateName, 'K7') || str_starts_with($stateName, 'K11')];
                $label = sprintf('[KA] %s x %s x %s x %s: %s', $stateName, $channel, $identity, \in_array($channel, ['release', 'hold no figure'], true) ? 'no figure' : $fig, match ($verdict) {
                    'unchanged' => 'the row\'s own word again: answered as before (UNRECONCILED naming it), nothing added, books unchanged',
                    'added' => 'added to the row\'s report (UNRECONCILED naming it; every word, latest first; one timeline entry; listing and notice name the figures; books unchanged); a repeat adds nothing; Record books the latest settled figure (a report still pending is not recorded)',
                    'identified' => 'N8-2: the key\'s one refund kept with no provider id, named at its figure with an id: the same refund identified: added to its report, the row takes the id, a repeat adds nothing; Record books it once',
                    default => match (true) {
                        $channel === 'release' => ($identity === 'new id' ? 'a release of another refund with no row of its own: REFUSED, nothing ends' : 'a release by a plugin that is not the payment\'s own: REFUSED, nothing ends') . '; the kept row unchanged, listed and blocking',
                        $channel === 'hold no figure' && !$s['H'] => 'another refund held with no figure: REFUSED (name the figure); the kept row unchanged, listed and blocking',
                        default => ($identity === 'new id' ? 'another refund (a new provider id): ' : 'another word (its identity names no kept row): ') . ($want['answer'][0] === PaymentLedger::OUTCOME_OK ? 'booked on its own' : ($want['answer'][0] === PaymentLedger::OUTCOME_RESERVED ? 'held on a row of its own (it reserves)' : 'kept on a row of its own')) . '; the kept row unchanged, listed and blocking',
                    },
                });
                $check($label, $got, $want);
            }
        }
    }
}

$check('[KA0] non-vacuous: 18 kept states (11 carrying a provider id: 48 cells each; 7 not: 34 each) = 766 cells, each ran; every verdict occurs', [$cells, $tally['unchanged'] > 0, $tally['added'] > 0, $tally['identified'] > 0, $tally['another word'] > 0], [766, true, true, true, true]);
echo '  note  verdicts: ', json_encode($tally), "\n";

echo "\n[KB] the same fact books once the books have room; a row with more than one word waits for staff\n";

$R = $isolated(static function () use ($states, $stub, $money, $rowState, $settledSum, $reportOfRow): array {
    $s = $states['K5 reservation keeping a word the books refused (id)']('kb1');
    ($s['collect'])();
    $retry = $stub->settle($s['row'], $money('30.00'), $s['id'], ['final' => true]);
    $t = $states['K5 reservation keeping a word the books refused (id)']('kb2');
    $other = $stub->settle($t['row'], $money('28.00'), $t['id'], ['final' => true]);
    ($t['collect'])();
    $retryAfter = $stub->settle($t['row'], $money('30.00'), $t['id'], ['final' => true]);
    $stillListed = $reportOfRow($t['pay'], $t['row']) !== null;
    $record = PaymentLedger::recordReportedRefund($t['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $t['row']);

    return [[$retry['outcome'], (string) $rowState($s['row'])['amount'], $settledSum($s['pay'])], [$other['outcome'], $retryAfter['outcome'], $stillListed, $record['outcome'], (string) $rowState($t['row'])['amount']]];
});
// Round 8c (main's N8-1): the retry of the first figure after another one is the latest figure received.
$check('[KB] (pin) the provider\'s 30.00 kept because the books refused it (a chargeback): once the chargeback is reversed its retry books it (unchanged behaviour); a row that received another figure (28.00) is not booked by the same retry: it stays listed for staff; the retry\'s 30.00 is the latest figure received (N8-1), so Record books 30.00', $R, [[PaymentLedger::OUTCOME_OK, '30.00000000', '30.00000000'], [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_OK, '30.00000000']]);

echo "\n[KC] reconcile, dismiss and Record resolve the kept row's report as a whole\n";

$R = $isolated(static function () use ($states, $stub, $money, $rowState, $reportOfRow): array {
    // Dismissed: a later word under any id the row's report showed comes back once for staff, then the resolution stands.
    $s = $states['K1a settled-kept (id)']('kc1');
    $stub->settle($s['row'], $money('28.00'), $s['id'], ['final' => true]);
    ($s['collect'])();
    $dismissed = PaymentLedger::dismissReportedRefund($s['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $s['row'], 'p262: the provider sent one refund twice')['outcome'];
    // The earlier id (P, which the dismissed report showed under the latest one) passed again.
    $back = $stub->moved($s['pay'], $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $s['id']]);
    $backRow = (int) $back['refund_id'];
    $again = PaymentLedger::dismissReportedRefund($s['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $backRow, 'p262: still one refund')['outcome'];
    $stands = $stub->moved($s['pay'], $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $s['id']]);
    // Recorded: every id the row's words named is that booked row.
    $t = $states['K1a settled-kept (id)']('kc2');
    $stub->settle($t['row'], $money('28.00'), $t['id'], ['final' => true]);
    ($t['collect'])();
    $record = PaymentLedger::recordReportedRefund($t['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $t['row']);
    $earlierId = $stub->moved($t['pay'], $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $t['id']]);
    $named = $stub->settle($t['row'], $money('30.00'), $t['id'], ['final' => true]);
    // Reconciled to a refund already in the books: the same, through the reconciled resolution.
    $u = $states['K1a settled-kept (id)']('kc3');
    $stub->settle($u['row'], $money('28.00'), $u['id'], ['final' => true]);
    ($u['collect'])();
    $existing = $stub->moved($u['pay'], $money('28.00'), ['gateway_moved' => true, 'transaction_id' => 'other-kc3']);
    $reconciled = PaymentLedger::reconcileReportedRefund($u['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $u['row'], (int) $existing['refund_id'], 'p262: the same refund')['outcome'];
    $after = $stub->moved($u['pay'], $money('28.00'), ['gateway_moved' => true, 'transaction_id' => $u['id']]);

    return [
        [$dismissed, $rowState($s['row'])['transaction_status'], $back['outcome'], $backRow > 0 && $backRow !== $s['row'], $again, $stands['outcome']],
        // The refund verb's duplicate names the booked row in its reason (its refund_id is 0 on that lane: [RQ68]).
        [$record['outcome'], (string) $rowState($t['row'])['amount'], [$earlierId['outcome'], str_contains($earlierId['reason'], 'refund row #' . $t['row'])], [$named['outcome'], (int) $named['refund_id'] === $t['row']]],
        [$reconciled, $rowState($u['row'])['transaction_status'], [$after['outcome'], (int) $after['refund_id'] === (int) $existing['refund_id']]],
    ];
});
$check(
    '[KC] (the once rules on the row as a whole) a kept 30.00 (P) that received 28.00 under P: dismissed, the row is released; the provider\'s later P 30.00 (the earlier figure of that report) comes back once for staff on a row of its own (never booked); dismissed again, the resolution stands (DUPLICATE). Recorded: 28.00 (the latest) booked on the row; P\'s later word at 30.00, and a settle naming the row with P, are that row (DUPLICATE). Reconciled to a booked refund of 28.00: released; P 28.00 later is that refund (DUPLICATE)',
    $R,
    [
        [PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_RECORDED, PaymentLedger::OUTCOME_DUPLICATE],
        [PaymentLedger::OUTCOME_OK, '28.00000000', [PaymentLedger::OUTCOME_DUPLICATE, true], [PaymentLedger::OUTCOME_DUPLICATE, true]],
        [PaymentLedger::OUTCOME_RECORDED, 'cancelled', [PaymentLedger::OUTCOME_DUPLICATE, true]],
    ],
);

echo "\n[KD] two provider refund ids under one request are two refunds on two rows; a failure ends only its own row (round 8b, the Klarna case)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $rowState, $reportOfRow, $settledSum): array {
    $order = $makeOrder('kd1', 100.0);
    $pay = $payStub($order, 'kd1', 100.0);
    $r = $stub->reserve($pay, $money('60.00'));
    $res = (int) $r['reservation'];
    // The payment set cancelled; the provider settles A 30.00 (kept on the request's reservation), then the gateway sends
    // B 20.00 to the same reservation (several refunds under one request reference), and B again.
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $a = $stub->settle($res, $money('30.00'), 'kd1-A', ['final' => true]);
    $b = $stub->settle($res, $money('20.00'), 'kd1-B', ['final' => true]);
    $bAgain = $stub->settle($res, $money('20.00'), 'kd1-B', ['final' => true]);
    $rowB = (int) $b['refund_id'];
    $listed = [$reportOfRow($pay, $res), $reportOfRow($pay, $rowB)];
    // Collected again: Record each report; each books its own figure on its own row.
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    $recA = PaymentLedger::recordReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . $res)['outcome'];
    $recB = PaymentLedger::recordReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . $rowB)['outcome'];

    return [
        [$a['outcome'], (int) $a['refund_id'] === $res, $b['outcome'], $rowB > 0 && $rowB !== $res, $bAgain['outcome'], (int) $bAgain['refund_id'] === $rowB],
        $listed,
        [$recA, $recB, $rowState($res)['amount'], $rowState($res)['transaction_status'], $rowState($rowB)['amount'], $rowState($rowB)['transaction_status'], $settledSum($pay)],
    ];
});
$check(
    '[KD] (Klarna: settleTarget sends a new id to the request\'s reservation) A 30.00 kept on the reservation (the payment not collected), then B 20.00 sent to that reservation: B is another refund, kept on a row of its own (UNRECONCILED naming that row; B again names it too); two reports, each its own id and figure, one word each; collected again, Record of each books its own figure on its own row (50.00)',
    $R,
    [
        [PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_UNRECONCILED, true],
        [['kd1-A', 3000, 'settled', [['settled', 'kd1-A', '30.00']]], ['kd1-B', 2000, 'settled', [['settled', 'kd1-B', '20.00']]]],
        [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, '30.00000000', 'refunded', '20.00000000', 'refunded', '50.00000000'],
    ],
);

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $rowState, $reportOfRow, $settledSum, $lostDispute): array {
    // A kept on the request's reservation (the books refused it: 40.00 charged back, the provider settled 70.00), B
    // then held beside it on its own row (not kept: the payment collected); the provider reports B failed: only B's row
    // ends, the reservation keeping A stays pending, listed and blocking.
    $order = $makeOrder('kd2', 100.0);
    $pay = $payStub($order, 'kd2', 100.0);
    $res = (int) $stub->reserve($pay, $money('60.00'))['reservation'];
    $lostDispute(paymentId: $pay, amount: $money('40.00'), reference: 'cb-kd2');
    $a = $stub->settle($res, $money('70.00'), 'kd2-A', ['final' => true]);
    $b = $stub->hold($res, 'kd2-B', $money('20.00'));
    $failB = PaymentLedger::releaseRefund(reservationId: $res, reason: 'the provider reports B failed', options: ['provider_refund_id' => 'kd2-B', 'plugin' => 'p262stub']);
    $first = [$a['outcome'], (int) $a['refund_id'] === $res, $b['outcome'], (int) $b['refund_id'] !== $res, $failB['outcome'], (int) $failB['refund_id'] === (int) $b['refund_id'], $rowState((int) $b['refund_id'])['transaction_status'], $rowState($res)['transaction_status'], $reportOfRow($pay, $res)[0] ?? null, PaymentLedger::refundStartRefusal(orderId: $order) !== null];
    // The same with B settled and booked beside A (the books take its 20.00): a release naming B ends nothing (a settled
    // refund is corrected only in the payment form); B's settled refund and A's kept word both stand.
    $o2 = $makeOrder('kd3', 100.0);
    $p2 = $payStub($o2, 'kd3', 100.0);
    $res2 = (int) $stub->reserve($p2, $money('60.00'))['reservation'];
    $lostDispute(paymentId: $p2, amount: $money('40.00'), reference: 'cb-kd3');
    $stub->settle($res2, $money('70.00'), 'kd3-A', ['final' => true]);
    $b2 = $stub->settle($res2, $money('20.00'), 'kd3-B', ['final' => true]);
    $failB2 = PaymentLedger::releaseRefund(reservationId: $res2, reason: 'the provider reports B failed', options: ['provider_refund_id' => 'kd3-B', 'plugin' => 'p262stub']);
    $second = [$b2['outcome'], (int) $b2['refund_id'] !== $res2, $failB2['outcome'], $rowState((int) $b2['refund_id'])['transaction_status'], $settledSum($p2), $rowState($res2)['transaction_status'], $reportOfRow($p2, $res2)[0] ?? null];

    return [$first, $second];
});
$check(
    '[KD] a release naming one provider id ends only that id\'s own row: A kept on the reservation (the books refused 70.00), B held beside it (RESERVED, its own row), B reported failed: B\'s row released, the reservation keeping A stays pending, listed and blocking; B settled and booked beside the kept A instead: a release naming B ends nothing (REFUSED: a settled refund is corrected in the payment form), B\'s 20.00 and A\'s kept word stand',
    $R,
    [
        [PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_RESERVED, true, PaymentLedger::OUTCOME_RELEASED, true, 'failed', 'pending', 'kd2-A', true],
        [PaymentLedger::OUTCOME_OK, true, PaymentLedger::OUTCOME_REFUSED, 'refunded', '20.00000000', 'pending', 'kd3-A'],
    ],
);

$R = $isolated(static function () use ($states, $stub, $money, $rowState, $reportOfRow): array {
    // A release about the kept word itself (its id, or none): nothing ends; the failure is on the report; the block holds.
    $s = $states['K1a settled-kept (id)']('kd4');
    $fail = PaymentLedger::releaseRefund(reservationId: $s['row'], reason: 'the provider reports it failed', options: ['provider_refund_id' => $s['id'], 'plugin' => 'p262stub']);
    $kept = [$fail['outcome'], (int) $fail['refund_id'] === $s['row'], $rowState($s['row'])['transaction_status'], $reportOfRow($s['pay'], $s['row']), PaymentLedger::refundStartRefusal(orderId: $s['order']) !== null];
    // PayPal-like: a kept id-less word on the request's reservation; the provider declines ANOTHER refund under the same
    // request (its id): nothing ends, the kept word stays (REFUSED: no row of that refund is open).
    $t = $states['K1b settled-kept (no id)']('kd5');
    $decline = PaymentLedger::releaseRefund(reservationId: $t['row'], reason: 'the provider declined another refund', options: ['provider_refund_id' => 'other-kd5', 'plugin' => 'p262stub']);

    return [$kept, [$decline['outcome'], $rowState($t['row'])['transaction_status'], $reportOfRow($t['pay'], $t['row']), PaymentLedger::refundStartRefusal(orderId: $t['order']) !== null]];
});
$check(
    '[KD] releaseRefund() on a kept row never ends it: the provider reports the kept word failed: UNRECONCILED naming the row, still pending, its report shows the failure word above the settled one (the figure it states unchanged), the block holds; PayPal-like: a decline of another refund under the same request never removes a kept id-less word (REFUSED; the row, its report and the block unchanged)',
    $R,
    [
        [PaymentLedger::OUTCOME_UNRECONCILED, true, 'pending', ['p-kd4', 3000, 'settled', [['failed', 'p-kd4', ''], ['settled', 'p-kd4', '30.00']]], true],
        [PaymentLedger::OUTCOME_REFUSED, 'pending', [null, 3000, 'settled', [['settled', '', '30.00']]], true],
    ],
);

echo "\n[KE] a word under a request key finds the key's one refund whatever kept it (round 8c, R8-1)\n";

$listedOf = static fn (int $paymentId): array => array_map(static fn (array $r): string => (string) $r['reportId'], PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds']);
$R = $isolated(static function () use ($states, $stub, $money, $reportOfRow, $listedOf, $wordEntries): array {
    $on = static fn (array $a, int $row): array => [$a['outcome'], (int) $a['refund_id'] === $row];
    // (a) kept on 'beyond:K' by beyondDecision() (no id): 28 under the key, the first 30 again under the key, 26 naming the row.
    $s = $states['K9a beyondDecision row (no id)']('ke1');
    $a = [$on($stub->moved($s['pay'], $money('28.00'), ['gateway_moved' => true, 'request_key' => $s['key']]), $s['row']),
        $on($stub->moved($s['pay'], $money('30.00'), ['gateway_moved' => true, 'request_key' => $s['key']]), $s['row']),
        $on($stub->settle($s['row'], $money('26.00'), null, ['final' => true]), $s['row']),
        $listedOf($s['pay']), $reportOfRow($s['pay'], $s['row'])[3] ?? null];
    // (b) kept under the provider id P by beyondDecision(): 28, then 30, with no id under the key.
    $u = $states['K9b beyondDecision row (id)']('ke2');
    $b = [$on($stub->moved($u['pay'], $money('28.00'), ['gateway_moved' => true, 'request_key' => $u['key']]), $u['row']),
        $on($stub->moved($u['pay'], $money('30.00'), ['gateway_moved' => true, 'request_key' => $u['key']]), $u['row']),
        $listedOf($u['pay']), $reportOfRow($u['pay'], $u['row'])[3] ?? null];
    // (c) resurfaced after a dismissal: 30 with no id under the key (the same refund, the same figure), then 28.
    $v = $states['K8 resurfaced row (id)']('ke3');
    $c = [$on($stub->moved($v['pay'], $money('30.00'), ['gateway_moved' => true, 'request_key' => $v['key']]), $v['row']), $wordEntries($v['order'], $v['row']), $listedOf($v['pay']),
        $on($stub->moved($v['pay'], $money('28.00'), ['gateway_moved' => true, 'request_key' => $v['key']]), $v['row']), $listedOf($v['pay']), $reportOfRow($v['pay'], $v['row'])[3] ?? null];

    return [$a, $b, $c, [$s['row'], $u['row'], $v['row']]];
});
$keRows = \is_array($R) ? $R[3] : [0, 0, 0];
$check(
    '[KE] (R8-1) one refund, one report, however core kept it: (a) kept on \'beyond:K\' by beyondDecision(): 28 under the key added to it, the first 30 again under the key re-dated (N8-1), 26 naming the row added; (b) kept under P by beyondDecision(): 28 and 30 with no id under the key added to that row; (c) resurfaced: 30 with no id under the key is the row\'s own word (nothing written), 28 added; never a second kept row',
    \is_array($R) ? array_slice($R, 0, 3) : $R,
    [
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], [PaymentLedger::OUTCOME_UNRECONCILED, true], [PaymentLedger::OUTCOME_UNRECONCILED, true], ['reservation:' . $keRows[0]], [['settled', '', '26.00'], ['settled', '', '30.00'], ['settled', '', '28.00']]],
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], [PaymentLedger::OUTCOME_UNRECONCILED, true], ['reservation:' . $keRows[1]], [['settled', 'p-ke2', '30.00'], ['settled', '', '28.00']]],
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], 0, ['reservation:' . $keRows[2]], [PaymentLedger::OUTCOME_UNRECONCILED, true], ['reservation:' . $keRows[2]], [['settled', '', '28.00'], ['settled', 'p-ke3', '30.00']]],
    ],
);

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $rowState, $settledSum, $db, $p): array {
    // (d) the request's reservation still open, held under the provider's id P (the payment collected): an id-less word
    // under the key is that reservation's settle (booked on it), never another refund beside it.
    $order = $makeOrder('ke4', 100.0);
    $pay = $payStub($order, 'ke4', 100.0);
    $r = $stub->reserve($pay, $money('60.00'));
    $res = (int) $r['reservation'];
    $stub->hold($res, 'p-ke4', $money('60.00'));
    $word = $stub->moved($pay, $money('60.00'), ['gateway_moved' => true, 'request_key' => (string) $r['key']]);
    $rows = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay} AND payment_type = 'refund'")->loadResult();

    return [$word['outcome'], (int) $word['refund_id'] === $res, $rowState($res), $settledSum($pay), $rows];
});
$check(
    '[KE] (R8-1, the reservation) the request\'s reservation held under P, still open: 60.00 with no id under the key is its settle: booked on that reservation (it keeps P), one refund row, 60.00 settled; never a second refund under the key',
    $R,
    [PaymentLedger::OUTCOME_OK, true, ['amount' => '60.00000000', 'transaction_status' => 'refunded', 'transaction_id' => 'p-ke4'], '60.00000000', 1],
);

echo "\n[KF] two deliveries at once (round 8c, R8-2): decided under the order's lock and asked again where the books are written\n";

$workerFile = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RefundStartWorker.php';
// One JSON answer from a worker, waited for with a deadline; a line that is not an answer (a PHP notice) is skipped.
$read = static function (array $w, float $deadline = 45.0): array {
    $until = microtime(true) + $deadline;

    while (($left = $until - microtime(true)) > 0) {
        $readable = [$w['pipes'][1]];
        $none = null;

        if (@stream_select($readable, $none, $none, (int) $left, (int) (($left - (int) $left) * 1e6)) < 1) {
            break;
        }

        $line = fgets($w['pipes'][1]);

        if ($line === false) {
            return ['error' => 'the worker ended'];
        }

        $answer = json_decode(trim($line), true);

        if (\is_array($answer)) {
            return $answer;
        }
    }

    return ['error' => 'no answer within ' . $deadline . ' s'];
};
$spawn = static function () use ($workerFile, $superId, $read): ?array {
    $log = (string) ini_get('error_log');
    $proc = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . ($log !== '' ? $log : '/dev/null'), $workerFile, (string) $superId],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']],
        $pipes,
        JPATH_BASE,
    );

    if (!\is_resource($proc)) {
        return null;
    }

    $w = ['proc' => $proc, 'pipes' => $pipes];

    return ($read($w)['ready'] ?? false) === true ? $w : null;
};
$send = static function (array $w, array $command): void {
    fwrite($w['pipes'][0], json_encode($command) . "\n");
    fflush($w['pipes'][0]);
};
$stop = static function (?array $w): void {
    if ($w === null) {
        return;
    }

    @fwrite($w['pipes'][0], json_encode(['op' => 'exit']) . "\n");
    @fclose($w['pipes'][0]);
    @fclose($w['pipes'][1]);
    proc_close($w['proc']);
};
// Committed fixtures (the other processes must see them; the teardown removes them): 30.00 kept under P while the payment
// was cancelled, then collected again (the books have room). A third process holds the order's lock while the two
// deliveries queue behind it, the first one 0.8 s before the second.
$race = static function (string $tag, array $first, array $second) use ($makeOrder, $payStandard, $money, $spawn, $send, $read, $stop, $rowState, $settledSum, $reportOfRow, $wordEntries): array {
    $order = $makeOrder($tag, 100.0);
    $pay = $payStandard($order, $tag, 100.0);
    $res = (int) PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('30.00'))['reservation'];
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    PaymentLedger::settleRefund(reservationId: $res, amount: $money('30.00'), providerRefundId: $tag . '-P', options: ['final' => true]);
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    $workers = [$spawn(), $spawn(), $spawn()];

    if (\in_array(null, $workers, true)) {
        array_map($stop, $workers);

        return ['the workers did not start'];
    }

    [$holder, $w1, $w2] = $workers;
    $send($holder, ['op' => 'holdorder', 'order' => $order, 'seconds' => 3]);
    $held = (string) ($read($holder)['phase'] ?? '');
    $at = microtime(true) + 0.3;
    $word = static fn (string $figure): array => ['op' => 'settle', 'row' => $res, 'amount' => $figure, 'provider' => $tag . '-P', 'final' => true];
    $send($w1, $word($first[1]) + ['at' => $at]);
    $send($w2, $word($second[1]) + ['at' => $at + 0.8]);
    $a1 = $read($w1);
    $a2 = $read($w2);
    $read($holder);
    array_map($stop, $workers);
    $report = $reportOfRow($pay, $res);
    $answers = [$first[0] => $a1, $second[0] => $a2];
    ksort($answers);
    // The refund_id contract: an UNRECONCILED answer names a row core keeps, lists and blocks on.
    $contract = array_map(static fn (array $a): bool => ($a['outcome'] ?? '') !== PaymentLedger::OUTCOME_UNRECONCILED || ((int) ($a['id'] ?? 0) === $res && $report !== null && ($rowState($res)['transaction_status'] ?? '') === 'pending'), $answers);

    return [
        $held,
        array_map(static fn (array $a): array => [$a['outcome'] ?? ($a['error'] ?? '?'), (int) ($a['id'] ?? 0) === $res], $answers),
        $contract,
        [(string) ($rowState($res)['transaction_status'] ?? ''), $settledSum($pay)],
        $report === null ? null : [$report[1], $report[2], $report[3]],
        PaymentLedger::refundStartRefusal(orderId: $order) !== null,
        $wordEntries($order, $res),
    ];
};
// Round 8d (main: every provider word in ONE transaction under the order's lock): the retry that reaches the lock first is
// processed whole before the 28 is read: it books the 30 (the row held that one word and the books have room), and the
// 28 then names a booked refund under the same id (DUPLICATE), exactly as the two in this order one after the other.
$check(
    '[KF] (R8-2, the retry first; round 8d) the retry of the kept 30 (P) and the provider\'s 28 (P) at once: each word runs whole inside one transaction under the order\'s lock, so the outcome is the one of the two in arrival order: the retry books 30.00 (the row held that one word), the 28 then names that booked refund (DUPLICATE naming it); nothing listed, no block',
    $race('kfa', ['retry', '30.00'], ['other', '28.00']),
    ['held', ['other' => [PaymentLedger::OUTCOME_DUPLICATE, true], 'retry' => [PaymentLedger::OUTCOME_OK, true]], ['other' => true, 'retry' => true], ['refunded', '30.00000000'], null, false, 0],
);
$check(
    '[KF] (R8-2, the 28 first) the provider\'s 28 (P) added first; the retry of the 30 (P) then finds two words under the lock: never booked; the 30 received last is re-dated as the latest word (N8-1); both answers UNRECONCILED naming the kept row, listed and blocking',
    $race('kfb', ['other', '28.00'], ['retry', '30.00']),
    ['held', ['other' => [PaymentLedger::OUTCOME_UNRECONCILED, true], 'retry' => [PaymentLedger::OUTCOME_UNRECONCILED, true]], ['other' => true, 'retry' => true], ['pending', '0.00000000'], [3000, 'settled', [['settled', 'kfb-P', '30.00'], ['settled', 'kfb-P', '28.00']]], true, 2],
);
$check(
    '[KF] two deliveries of one new word at once (28 P twice): one timeline entry, both answers UNRECONCILED naming the kept row',
    $race('kfc', ['one', '28.00'], ['two', '28.00']),
    ['held', ['one' => [PaymentLedger::OUTCOME_UNRECONCILED, true], 'two' => [PaymentLedger::OUTCOME_UNRECONCILED, true]], ['one' => true, 'two' => true], ['pending', '0.00000000'], [2800, 'settled', [['settled', 'kfc-P', '28.00'], ['settled', 'kfc-P', '30.00']]], true, 1],
);

echo "\n[KG] Record books the latest figure received, in arrival order, repeats included (round 8c, N8-1)\n";

$R = $isolated(static function () use ($states, $stub, $money, $rowState, $reportOfRow, $wordEntries): array {
    $out = [];

    foreach (['K1a settled-kept (id)' => 'kg1', 'K1b settled-kept (no id)' => 'kg2'] as $name => $tag) {
        $s = $states[$name]($tag);
        $answers = [];

        foreach (['28.00', '30.00', '30.00'] as $figure) {
            $answers[] = $stub->settle($s['row'], $money($figure), $s['id'], ['final' => true])['outcome'];
        }

        $report = $reportOfRow($s['pay'], $s['row']);
        $entries = $wordEntries($s['order'], $s['row']);
        ($s['collect'])();
        $recorded = PaymentLedger::recordReportedRefund($s['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $s['row']);
        $out[] = [$answers, $report === null ? null : [$report[1], $report[3]], $entries, $recorded['outcome'], (string) $rowState($s['row'])['amount']];
    }

    return $out;
});
$check(
    '[KG] (N8-1) kept 30, then 28, then 30 again (under P, and with no id): the repeat of 30 is re-dated as the latest word (one more timeline entry; the same word once more writes nothing); the report states 30 and Record books 30.00',
    $R,
    [
        [array_fill(0, 3, PaymentLedger::OUTCOME_UNRECONCILED), [3000, [['settled', 'p-kg1', '30.00'], ['settled', 'p-kg1', '28.00']]], 2, PaymentLedger::OUTCOME_OK, '30.00000000'],
        [array_fill(0, 3, PaymentLedger::OUTCOME_UNRECONCILED), [3000, [['settled', '', '30.00'], ['settled', '', '28.00']]], 2, PaymentLedger::OUTCOME_OK, '30.00000000'],
    ],
);

echo "\n[KH] the key's one refund kept with no id, then named with its provider id at the same figure: the same refund (round 8c, N8-2)\n";

$R = $isolated(static function () use ($states, $stub, $money, $rowState, $reportOfRow, $listedOf, $settledSum): array {
    $on = static fn (array $a, int $row): array => [$a['outcome'], (int) $a['refund_id'] === $row];
    // (1) Kept 30 with no id on the request's reservation (the payment cancelled); the gateway names it under the key with
    // its id P at 30: added, the row takes P; P again by reference is that row; Q at 28 under the key is a new refund.
    $s = $states['K1b settled-kept (no id)']('kh1');
    $a = $on($stub->moved($s['pay'], $money('30.00'), ['gateway_moved' => true, 'request_key' => $s['key'], 'transaction_id' => 'kh1-P']), $s['row']);
    $carries = (string) $rowState($s['row'])['transaction_id'];
    $again = $on($stub->moved($s['pay'], $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'kh1-P']), $s['row']);
    $q = $stub->moved($s['pay'], $money('28.00'), ['gateway_moved' => true, 'request_key' => $s['key'], 'transaction_id' => 'kh1-Q']);
    $words = $reportOfRow($s['pay'], $s['row']);
    ($s['collect'])();
    $recorded = PaymentLedger::recordReportedRefund($s['pay'], PaymentLedger::REPORT_RESERVATION_PREFIX . $s['row']);
    $one = [$a, $carries, $again, [$q['outcome'], (int) $q['refund_id'] > 0 && (int) $q['refund_id'] !== $s['row']], $words, [$recorded['outcome'], $rowState($s['row'])], $settledSum($s['pay']), $reportOfRow($s['pay'], (int) $q['refund_id']) !== null];
    // (2) Kept 30 on 'beyond:K' (beyondDecision(), no id): P at 30 under the key: added, the row takes P; an id-less 28
    // under the key later is still that refund (the row carries P now).
    $u = $states['K9a beyondDecision row (no id)']('kh2');
    $b = $on($stub->moved($u['pay'], $money('30.00'), ['gateway_moved' => true, 'request_key' => $u['key'], 'transaction_id' => 'kh2-P']), $u['row']);
    $carriesB = (string) $rowState($u['row'])['transaction_id'];
    $later = $on($stub->moved($u['pay'], $money('28.00'), ['gateway_moved' => true, 'request_key' => $u['key']]), $u['row']);
    $two = [$b, $carriesB, $later, $listedOf($u['pay']), $reportOfRow($u['pay'], $u['row'])];

    return [$one, $two, [$s['row'], $u['row']]];
});
$khRows = \is_array($R) ? $R[2] : [0, 0];
$check(
    '[KH] (N8-2) (1) the request\'s reservation kept 30 with no id; P at 30 under the key is that refund: added, the row takes P (P again by reference names it; nothing new); Q at 28 under the key is a new refund on its own row; collected, Record books 30.00 once under P; (2) kept on \'beyond:K\': P at 30 under the key added, the row takes P, a later id-less 28 under the key is still that refund',
    \is_array($R) ? array_slice($R, 0, 2) : $R,
    [
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], 'kh1-P', [PaymentLedger::OUTCOME_UNRECONCILED, true], [PaymentLedger::OUTCOME_UNRECONCILED, true], ['kh1-P', 3000, 'settled', [['settled', 'kh1-P', '30.00'], ['settled', '', '30.00']]],
            [PaymentLedger::OUTCOME_OK, ['amount' => '30.00000000', 'transaction_status' => 'refunded', 'transaction_id' => 'kh1-P']], '30.00000000', true],
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], 'kh2-P', [PaymentLedger::OUTCOME_UNRECONCILED, true], ['reservation:' . $khRows[1]], ['kh2-P', 2800, 'settled', [['settled', '', '28.00'], ['settled', 'kh2-P', '30.00'], ['settled', '', '30.00']]]],
    ],
);

echo "\n[KI] a provider refund id no row carries, named on a settled or released reservation, is a new refund (round 8c, Stripe RB-8)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $rowState, $reportOfRow, $settledSum): array {
    // (1) The request settled under P (30.00 booked); the provider then HOLDS 20.00 under Q naming that reservation: its
    // own held row (pending, a provider fact), listed PENDING per R3-1 and blocking; the provider settles Q: added;
    // Record books it and the block ends.
    $order = $makeOrder('ki1', 100.0);
    $pay = $payStub($order, 'ki1', 100.0);
    $res = (int) $stub->reserve($pay, $money('30.00'))['reservation'];
    $stub->settle($res, $money('30.00'), 'ki1-P', ['final' => true]);
    $hold = $stub->hold($res, 'ki1-Q', $money('20.00'));
    $row = (int) $hold['refund_id'];
    $first = [$hold['outcome'], $row > 0 && $row !== $res, $rowState($row), $reportOfRow($pay, $row), PaymentLedger::refundStartRefusal(orderId: $order) !== null, PaymentLedger::refundableNow(orderId: $order)->getMinorUnits()];
    $again = $stub->hold($res, 'ki1-Q', $money('20.00'));
    $settled = $stub->settle($res, $money('20.00'), 'ki1-Q', ['final' => true]);
    $recorded = PaymentLedger::recordReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . $row);
    $then = [[$again['outcome'], (int) $again['refund_id'] === $row], [$settled['outcome'], (int) $settled['refund_id'] === $row], $recorded['outcome'], $settledSum($pay), PaymentLedger::refundStartRefusal(orderId: $order) === null];
    // (2) A hold under another new id with no figure: the gateway names the figure (nothing written).
    $noFigure = $stub->hold($res, 'ki1-R', null);
    $count = \count(PaymentLedger::unbookedProviderRefundsOfPayment($pay)['refunds']);
    // (3) The same on a reservation the provider declined (released): its own held row, listed pending.
    $o2 = $makeOrder('ki2', 100.0);
    $p2 = $payStub($o2, 'ki2', 100.0);
    $res2 = (int) $stub->reserve($p2, $money('30.00'))['reservation'];
    PaymentLedger::releaseRefund(reservationId: $res2, reason: 'p262: declined', options: ['plugin' => 'p262stub']);
    $hold2 = $stub->hold($res2, 'ki2-Q', $money('20.00'));
    $released = [$hold2['outcome'], (int) $hold2['refund_id'] > 0 && (int) $hold2['refund_id'] !== $res2, $reportOfRow($p2, (int) $hold2['refund_id'])];
    // (4) A settle under a new id naming a settled or a released reservation: a new refund booked on its own row.
    $s1 = $stub->settle($res, $money('15.00'), 'ki1-S', ['final' => true]);
    $s2 = $stub->settle($res2, $money('10.00'), 'ki2-S', ['final' => true]);
    $settles = [[$s1['outcome'], $rowState((int) $s1['refund_id'])], [$s2['outcome'], $rowState((int) $s2['refund_id'])]];

    return [$first, $then, [$noFigure['outcome'], $count], $released, $settles];
});
$check(
    '[KI] (RB-8) the request settled under P; holdRefund(reservation, Q, 20) is a new refund: its own held row under Q (UNRECONCILED naming it: listed PENDING, blocking; refundableNow 100 - 30 - 20 = 50.00); the same hold again names it; the provider settling Q is added to it (settle after hold) and Record books 20.00, the block ends; a hold under another new id with no figure is REFUSED, nothing written; the same on a released reservation; a settle under a new id naming a settled or released reservation is booked on its own row',
    $R,
    [
        [PaymentLedger::OUTCOME_UNRECONCILED, true, ['amount' => '20.00000000', 'transaction_status' => 'pending', 'transaction_id' => 'ki1-Q'], ['ki1-Q', 2000, 'pending', [['pending', 'ki1-Q', '20.00']]], true, 5000],
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], [PaymentLedger::OUTCOME_UNRECONCILED, true], PaymentLedger::OUTCOME_OK, '50.00000000', true],
        [PaymentLedger::OUTCOME_REFUSED, 0],
        [PaymentLedger::OUTCOME_UNRECONCILED, true, ['ki2-Q', 2000, 'pending', [['pending', 'ki2-Q', '20.00']]]],
        [[PaymentLedger::OUTCOME_OK, ['amount' => '15.00000000', 'transaction_status' => 'refunded', 'transaction_id' => 'ki1-S']], [PaymentLedger::OUTCOME_OK, ['amount' => '10.00000000', 'transaction_status' => 'refunded', 'transaction_id' => 'ki2-S']]],
    ],
);

echo "\n[KJ] the request's one refund BOOKED with no id, then named with a new provider id at its figure: the same refund (round 8d, main's decision on section 16's N8C-1)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $rowState, $reportOfRow, $settledSum, $listedOf): array {
    $on = static fn (array $a, int $row): array => [$a['outcome'], (int) $a['refund_id'] === $row];
    // (1) The reservation booked at 30.00 with no id. The provider names it: settle(reservation, 30, P): the same refund:
    // DUPLICATE naming it, the row takes P, nothing booked twice; P again by reference is that row; an id-less 30 under
    // the key is that refund (DUPLICATE); an id-less 28 under the key is kept for staff on its own row (V).
    $order = $makeOrder('kj1', 100.0);
    $pay = $payStub($order, 'kj1', 100.0);
    $r = $stub->reserve($pay, $money('30.00'));
    $res = (int) $r['reservation'];
    $stub->settle($res, $money('30.00'), null, ['final' => true]);
    $a = $on($stub->settle($res, $money('30.00'), 'kj1-P', ['final' => true]), $res);
    $carries = (string) $rowState($res)['transaction_id'];
    $again = $on($stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'kj1-P']), $res);
    $idless = $on($stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'request_key' => (string) $r['key']]), $res);
    $other = $stub->moved($pay, $money('28.00'), ['gateway_moved' => true, 'request_key' => (string) $r['key']]);
    $one = [$a, $carries, $again, $idless, [$other['outcome'], (int) $other['refund_id'] !== $res && (int) $other['refund_id'] > 0], $settledSum($pay)];
    // (2) The same named through the request key (request_key K + P at 30.00): DUPLICATE, the row takes P. A DIFFERENT
    // figure with a new id (Q 25.00 naming the reservation) is a new refund, booked on its own row.
    $o2 = $makeOrder('kj2', 100.0);
    $p2 = $payStub($o2, 'kj2', 100.0);
    $r2 = $stub->reserve($p2, $money('30.00'));
    $res2 = (int) $r2['reservation'];
    $stub->settle($res2, $money('30.00'), null, ['final' => true]);
    $b = $on($stub->moved($p2, $money('30.00'), ['gateway_moved' => true, 'request_key' => (string) $r2['key'], 'transaction_id' => 'kj2-P']), $res2);
    $q = $stub->settle($res2, $money('25.00'), 'kj2-Q', ['final' => true]);
    $two = [$b, (string) $rowState($res2)['transaction_id'], [$q['outcome'], (int) $q['refund_id'] !== $res2, $rowState((int) $q['refund_id'])], $settledSum($p2)];
    // (3) The one refund booked beyond its released request ('beyond:K', no id): request_key K + P at its figure: the
    // same refund (DUPLICATE, the row takes P); a hold with no figure under a new id naming the released reservation is
    // a new refund held for staff (RB-8).
    $o3 = $makeOrder('kj3', 100.0);
    $p3 = $payStub($o3, 'kj3', 100.0);
    $r3 = $stub->reserve($p3, $money('30.00'));
    PaymentLedger::releaseRefund(reservationId: (int) $r3['reservation'], reason: 'p262: declined', options: ['plugin' => 'p262stub']);
    $beyond = $stub->moved($p3, $money('30.00'), ['gateway_moved' => true, 'request_key' => (string) $r3['key']]);
    $c = $on($stub->moved($p3, $money('30.00'), ['gateway_moved' => true, 'request_key' => (string) $r3['key'], 'transaction_id' => 'kj3-P']), (int) $beyond['refund_id']);
    $three = [$beyond['outcome'], $c, (string) $rowState((int) $beyond['refund_id'])['transaction_id'], $settledSum($p3), $listedOf($p3)];

    return [$one, $two, $three];
});
$check(
    '[KJ] (main\'s decision of round 8d) (1) a reservation booked at 30.00 with no id; settle(reservation, 30, P): the same refund identified: DUPLICATE naming it, the row carries P, 30.00 booked once; P again by reference names it; an id-less 30 under the key is that refund (DUPLICATE); an id-less 28 under the key is kept for staff on its own row; (2) request_key K + P at 30.00: the same; Q at 25.00 naming the reservation: a new refund booked on its own row (55.00); (3) the one refund booked on \'beyond:K\': request_key K + P at its figure: DUPLICATE, the row carries P',
    $R,
    [
        [[PaymentLedger::OUTCOME_DUPLICATE, true], 'kj1-P', [PaymentLedger::OUTCOME_DUPLICATE, false], [PaymentLedger::OUTCOME_DUPLICATE, true], [PaymentLedger::OUTCOME_UNRECONCILED, true], '30.00000000'],
        [[PaymentLedger::OUTCOME_DUPLICATE, true], 'kj2-P', [PaymentLedger::OUTCOME_OK, true, ['amount' => '25.00000000', 'transaction_status' => 'refunded', 'transaction_id' => 'kj2-Q']], '55.00000000'],
        [PaymentLedger::OUTCOME_OK, [PaymentLedger::OUTCOME_DUPLICATE, true], 'kj3-P', '30.00000000', []],
    ],
);

// [X] the run left nothing.
P262StubGateway::$reported = [];
unset(ExtensionHelper::$extensions[PluginInterface::class]['p262stub:alfa-payments']);
$check('[X1] no transaction is left open', TransactionState::isOpen($db), false);
$teardown();
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
$check('[X2] every table holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'X2');
$check('[X2] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X3] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X4] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[SH] no shop row was changed: the stub\'s plugin row, the run\'s method and its status lived in this process only', ProcessSeam::untouched(), []);

echo "\nrefund-kept-word-matrix: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

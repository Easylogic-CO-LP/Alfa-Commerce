<?php

/**
 * Refunds in the books that are not settled reserve, and every refund start is reserved before money moves
 * (2.1.0, P2-62 and P2-63; the owner's ruling of 15 October 2026 and its approval of the model).
 *
 * P2-62 (REVIEW-c8 R1). A refund row in the books that is not settled (pending or authorized) RESERVES its amount,
 * order-wide and on its own payment, exactly as a pending provider report with an exact amount does: refundableNow(),
 * refundableRemainder(), the decision under the lock and every refusal count it, once (a provider report under the
 * row's provider id is the row's own); bookedRefundable() does not. Its settle moves the amount from reserved to booked
 * in one write and is never refused for its own reservation; raising it is a start for the increase; lowering, failing
 * or cancelling it gives the difference back. It NEVER makes its payment refunded: only a settled refund does (the
 * owner's invariant, pinned here).
 *
 * P2-63 (REVIEW-c8 R2, the owner's full ruling). No lock is held across a provider's call. A refund a gateway sends is
 * decided and reserved first (PaymentLedger::reserveRefund(): a pending refund row whose reference is 'request:' and a
 * key the core makes), under the order's short lock; then the provider is asked; its answer moves the same row
 * (settleRefund(), holdRefund(), releaseRefund()). Every other start (the payment form, the ledger's refund verb used by
 * the Standard method, the REST verb and the credit refunds, a failed refund brought back, a credit note paid into the
 * customer's credit) counts the reservation from its commit, so two actors can never pass the order's ceiling in the
 * provider's window. Rule 4 ('request:' entries listed by a gateway) is retired. reportOutcome() reads a kept report
 * outcome without asking the gateway; a refund that records a report may be set to failed or cancelled (rule 7).
 *
 * WHAT IT DRIVES. A stub gateway of this suite (never shipped, never written to disk: put into Joomla's booted-extension
 * cache under 'p262stub') reports refunds on its own payments of fixture orders. Two-process arms start
 * harness/RefundStartWorker.php (a second actor with its own connection). Every single-process arm that writes runs
 * inside a transaction that is rolled back; the concurrent arms use this run's own orders. Fixture orders carry the leak
 * census's mark (invfx-...@invalid) and are removed on every exit path; the suite censuses itself.
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/refund-start-reservation-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LedgerSingles.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LockedCaller.php';
// A notice raised inside an arm's sandbox stands in its notice journal until the commit; the arms read their notices
// through it (the row the commit would write), and staff archiving one is a clear.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/JournalNotices.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The ledger tells staff and an API client why it refused a payment record, on their request, never on a storefront
// request; this suite reads what it tells staff, so it runs as staff's (administrator) request.
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('plg_alfa-payments_standard', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

// An administrator request run from the site root in CLI finds no template of its own (JPATH_THEMES is the site's
// templates folder, so getTemplate() would throw). The site's default template style, the one this suite renders its
// layouts and e-mails with as a storefront request, is pinned, so they render as before; a site with none stops the
// run.
$siteStyle = $container->get('DatabaseDriver')->setQuery(
    "SELECT template, params, parent FROM #__template_styles WHERE client_id = 0 AND home = '1'",
    0,
    1,
)->loadObject();

if ($siteStyle === null || !is_file(JPATH_THEMES . '/' . $siteStyle->template . '/index.php')) {
    throw new \RuntimeException('the site has no default template to render with');
}

(new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))->setValue($app, (object) [
    'template' => (string) $siteStyle->template,
    'params'   => new \Joomla\Registry\Registry((string) $siteStyle->params),
    'parent'   => (string) ($siteStyle->parent ?? ''),
]);
$app->set('themeInherits', (string) ($siteStyle->parent ?? ''));

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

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

echo "Refund rows not settled reserve; every refund start is reserved before money moves (P2-62, P2-63)\n\n";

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
        // The disputes that booked the run's chargebacks (the refused variant of the two-actor arms commits one):
        // their notices and their outgoing rows, then the records, before the payment rows they name.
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

        // The work the orders' changes owed after their commit, in any state and of every kind (a refund's flip, the
        // stock, the documents, a dispute's e-mail and event), goes with the orders.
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

$tables = ['alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_activity_log', 'alfa_user_info', 'alfa_documents', 'alfa_notifications', 'alfa_refund_report_outcomes', 'alfa_order_disputes'];
$census = static function () use ($db, $p, $tables): array {
    $counts = [];

    foreach ($tables as $t) {
        $counts[$t] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$t}`")->loadResult();
    }

    return $counts;
};
$before = $census();

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rsr' . bin2hex(random_bytes(4))) : 0;

$makeOrder = static function (string $tag, float $price, ?Currency $currency = null) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => 0,
        'customer_is_guest' => 1,
        'customer_name' => 'Refund Start ' . $tag,
        'customer_email' => 'invfx-sr-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) ($currency ?? $shopCurrency)->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'refund-start-reservation-suite',
        'deduct_stock' => false,
        'lines' => [['id_item' => $itemId, 'quantity' => 1, 'total_price_tax_excl' => $price, 'total_price_tax_incl' => $price]],
    ]);
    $orders[] = (int) $made->orderId;
    // A provider word inside a caller's transaction is refused; this suite's single-process arms run their words inside
    // transactions it rolls back, so the run's own orders stand where core's locked staff verb stands
    // (harness/LockedCaller.php). The workers adopt nothing.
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
    echo "\nrefund-start-reservation: {$pass} passed, {$fail} failed\n";

    exit(1);
}

// The stub gateway is installed and enabled for this process only: Alfa boots a payment plugin only when Joomla lists
// it as enabled, and names why from its #__extensions row. The row is in this process's copy of #__extensions
// (harness/ProcessSeam.php); the shop's table is never written. Joomla's plugin list and the payment policy's memo are
// read again from the copy. The second actor (harness/RefundStartWorker.php) pays through Standard only.
ProcessSeam::engage($db, 'extensions');
ProcessSeam::insert('extensions', [
    'package_id' => 0, 'name' => 'p262stub', 'type' => 'plugin', 'element' => 'p262stub', 'folder' => 'alfa-payments',
    'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
    'manifest_cache' => json_encode(['name' => 'p262stub', 'type' => 'plugin', 'version' => '1.0.0']),
    'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
]);
(new \ReflectionProperty(\Joomla\CMS\Plugin\PluginHelper::class, 'plugins'))->setValue(null, null);
\Alfa\Component\Alfa\Administrator\Service\Cart\OperatorPaymentPolicy::forget();

$stub = new P262StubGateway(['name' => 'p262stub', 'type' => 'alfa-payments', 'params' => '{}']);
$stub->setApplication($app);
ExtensionHelper::$extensions[PluginInterface::class]['p262stub:alfa-payments'] = $stub;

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

// O1: the review's R1 order: payment A 50.00 (Standard), payment B 50.00 (the stub).
$order1 = $makeOrder('O1', 100.0);
$pay1A = $payStandard($order1, 'A1', 50.0);
$pay1B = $payStub($order1, 'B1', 50.0);
// O2: one stub payment of 100.00; O3: one Standard payment of 100.00, 30.00 settled earlier (the ruling's example).
$order2 = $makeOrder('O2', 100.0);
$pay2 = $payStub($order2, 'G2', 100.0);
$order3 = $makeOrder('O3', 100.0);
$pay3 = $payStub($order3, 'G3', 100.0);
$settled3 = (int) (PaymentLedger::refundPayment($pay3, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 're_sr' . $run . '_S3'])['refund_id'] ?? 0);
// OJ and OK: JPY and KWD (the no-decimal and the three-decimal arms).
$jpy = Currency::loadByCode('JPY');
$kwd = Currency::loadByCode('KWD');
$orderJ = $jpy !== null ? $makeOrder('OJ', 1000.0, $jpy) : 0;
$payJ = $orderJ > 0 ? $payStub($orderJ, 'GJ', 1000.0) : 0;
$orderK = $kwd !== null ? $makeOrder('OK', 10.0, $kwd) : 0;
$payK = $orderK > 0 ? $payStub($orderK, 'GK', 10.0) : 0;

$check(
    '[SR0] non-vacuous: the fixture orders hold what the arms need; nothing reserved; the core boots the stub, which Joomla lists as an installed, enabled plugin; the money lock is free',
    [[$poolOf($order1), $poolOf($order2), $poolOf($order3)], [$leftOn($pay1A), $leftOn($pay1B)], $settled3 > 0, $app->bootPlugin('p262stub', 'alfa-payments') === $stub, \Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper::get()->isAvailable(\Alfa\Component\Alfa\Administrator\Plugin\PluginId::from('alfa-payments', 'p262stub')), [$jpy !== null, $kwd !== null]],
    [[10000, 10000, 7000], [5000, 5000], true, true, true, [true, true]],
);

// [PR1] REVIEW-c8 R1, scenario 1.
echo "\n[PR1] R1: a pending refund typed by staff reserves; the gateway's start on B is held to what is left\n";

$R = $isolated(static function () use ($form, $order1, $pay1A, $pay1B, $methodId, $poolOf, $leftOn, $bookedOf, $money, $refundsOf, $attempt, $stub, $db, $p, $status): array {
    $typed = $form(['id' => 0, 'id_order' => $order1, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '60.00', 'id_payment_method' => $methodId, 'refund_reason' => 'R1: typed pending']);
    $row = (int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_order_payments` WHERE id_order = {$order1} AND payment_type = 'refund'")->loadResult();
    $figures = [$poolOf($order1), $bookedOf($order1), $leftOn($pay1A), $leftOn($pay1B)];
    $start = $attempt(static fn () => PaymentLedger::refundPayment($pay1B, $money('50.00'), ['reason' => 'R1: a start on B']));
    $fits = $attempt(static fn () => PaymentLedger::refundPayment($pay1B, $money('40.00'), ['reason' => 'R1: what is left']));
    $settle = $form(['id' => $row, 'id_order' => $order1, 'transaction_status' => 'refunded']);

    return [$typed['saved'], $figures, \is_array($start) ? $start['outcome'] : $start, \is_array($fits) ? $fits['outcome'] : $fits, $settle['saved'], $status($row), $refundsOf($order1), $poolOf($order1)];
});
$check(
    '[PR1] staff type a refund of 60.00 in status pending (written): it reserves 60.00, so the order has 40.00 left (books still 100.00); a start of 50.00 on B is refused, 40.00 is booked; marking the 60.00 refunded is never refused for its own reservation; the order paid out 100.00, never 110.00',
    $R,
    [true, [4000, 10000, 5000, 5000], PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK, true, 'refunded', [['60.00000000', 'refunded'], ['40.00000000', 'refunded']], 0],
);

// [PR2] REVIEW-c8 R1, the [RS16] variant: the raise.
echo "\n[PR2] R1 variant: raising a pending refund is a start for the increase\n";

$P2 = $entry('refund:re_sr' . $run . '_P2', 're_sr' . $run . '_P2', $money('20.00'), '20.00', '2026-10-15 09:00');
$reported([$pay1B => [$P2]]);
$R = $isolated(static function () use ($pendingRow, $order1, $pay1A, $form, $status, $poolOf, $db, $p, $money): array {
    $row = $pendingRow($order1, 0, '10.00');
    $raised = $form(['id' => $row, 'id_order' => $order1, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '90.00']);
    $told = str_starts_with((string) ($raised['messages'][0] ?? ''), htmlspecialchars(explode('%s', Text::_('COM_ALFA_PAYMENT_REFUND_TYPED_RESERVED'))[0], ENT_QUOTES, 'UTF-8'))
        && str_contains((string) ($raised['messages'][0] ?? ''), htmlspecialchars($money('90.00')->format(), ENT_QUOTES, 'UTF-8'));
    $ledgerRaise = PaymentLedger::update($row, ['id_order' => $order1, 'amount' => '90.00']);
    $fits = PaymentLedger::update($row, ['id_order' => $order1, 'amount' => '80.00']);
    $amount = (string) $db->setQuery("SELECT amount FROM `{$p}alfa_order_payments` WHERE id = {$row}")->loadResult();
    $settled = $form(['id' => $row, 'id_order' => $order1, 'transaction_status' => 'refunded']);

    return [$raised['saved'], $told, $ledgerRaise, $fits, $amount, $settled['saved'], $status($row), $poolOf($order1)];
});
$check(
    '[PR2] a pending 10.00 (unlinked) while 20.00 is reserved on B: raising it to 90.00 is refused by the payment form, which says why (the reservation sentence, before the write), and by update() under the lock (only 80.00 may be in it); 80.00 is written; its settle is written; nothing left (80.00 booked, 20.00 reserved)',
    $R,
    [false, true, false, true, '80.00000000', true, 'refunded', 0],
);
$reported([]);

// The payment form says why, before the write, when another pending refund row takes the room.
$R = $isolated(static function () use ($pendingRow, $order2, $form, $methodId, $rowItem, $overReserved, $refundsOf): array {
    $row = $pendingRow($order2, 0, '60.00');
    $typed = $form(['id' => 0, 'id_order' => $order2, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00', 'id_payment_method' => $methodId]);
    $want = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_TYPED_RESERVED', $overReserved('50.00', $order2, '40.00', '60.00', [$rowItem(0, $row, '60.00', 'pending')])), ENT_QUOTES, 'UTF-8');

    return [$typed['saved'], $typed['messages'] === [$want], \count($refundsOf($order2))];
});
$check('[PR2] a refund of 50.00 typed while another pending refund of 60.00 reserves (40.00 left): the payment form refuses it before the write with the reservation sentence naming that row; nothing written', $R, [false, true, 1]);

// [PR3] counted exactly once: a pending row and the provider's report of it.
echo "\n[PR3] a pending refund row and its provider report are counted once; settle, fail, cancel, lower\n";

$R = $isolated(static function () use ($pendingRow, $reported, $entry, $money, $order2, $pay2, $run, $poolOf, $reservedOf, $leftOn, $form, $status): array {
    $id = 're_sr' . $run . '_P3';
    $row = $pendingRow($order2, $pay2, '20.00', $id);
    P262StubGateway::$ignoreBooks = true;
    $reported([$pay2 => [$entry('refund:' . $id, $id, $money('20.00'), '20.00', '2026-10-15 09:05')]]);
    $once = [$poolOf($order2), $reservedOf($order2), $leftOn($pay2)];
    $lowered = PaymentLedger::update($row, ['id_order' => $order2, 'amount' => '5.00'], staff: true); // p262 r8 (class B): the staff path
    $afterLower = [$poolOf($order2), $leftOn($pay2)];
    // p262 round 5 (R4-6): staff do not settle it; the provider's word does (its gateway books it under its id).
    $byStaff = $form(['id' => $row, 'id_order' => $order2, 'transaction_status' => 'refunded'])['saved'];
    $settled = [$byStaff, PaymentLedger::refundPayment($pay2, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => $id])['refund_id'] === $row];
    $end = [$poolOf($order2), $reservedOf($order2), $leftOn($pay2)];
    P262StubGateway::$ignoreBooks = false;

    return [$once, $lowered, $afterLower, $settled, $status($row), $end];
});
P262StubGateway::$ignoreBooks = false;
// p262 round 3 (the owner's rule S, 19 October): the row is a pending refund of a gateway payment (the stub), so staff
// may not lower it (it was lowered to 5.00 before: 95.00 left); lowering a Standard payment's pending refund still
// gives the difference back ([RQ38] (3)).
$check(
    '[PR3] a pending row of 20.00 under re_..._P3 and the provider\'s pending report of it: 20.00 reserved once (80.00 left on the order and on the payment); a gateway payment\'s pending refund is not lowered by staff (the owner\'s rule S): still 80.00; staff do not settle it (round 5, R4-6), its gateway does, on that row: 80.00 left, nothing reserved, never 60.00',
    $R,
    [[8000, 2000, 8000], false, [8000, 8000], [false, true], 'refunded', [8000, 0, 8000]],
);
foreach (['failed', 'cancelled'] as $end) {
    $R = $isolated(static function () use ($pendingRow, $reported, $order2, $pay2, $run, $poolOf, $status, $end): array {
        $row = $pendingRow($order2, $pay2, '20.00', 're_sr' . $run . '_E' . $end);
        $reported([]);
        $before = $poolOf($order2);
        $ok = PaymentLedger::update($row, ['id_order' => $order2, 'transaction_status' => $end]);

        return [$before, $ok, $status($row), $poolOf($order2), $status($pay2)];
    });
    $check("[PR3] a pending row of 20.00 set {$end}: its reservation is released (80.00 -> 100.00); the payment stays completed", $R, [8000, true, $end, 10000, 'completed']);
}
$reported([]);

// [PR4] its own payment's remainder.
echo "\n[PR4] a pending row reserves on its own payment's remainder too\n";

$R = $isolated(static function () use ($pendingRow, $order1, $pay1B, $leftOn, $poolOf, $money): array {
    $pendingRow($order1, $pay1B, '20.00', 'pr4');
    $refused = PaymentLedger::refundPayment($pay1B, $money('30.01'), ['reason' => 'PR4']);
    $fits = PaymentLedger::refundPayment($pay1B, $money('30.00'), ['reason' => 'PR4']);

    return [$refused['outcome'], $fits['outcome'], $leftOn($pay1B), $poolOf($order1)];
});
$check('[PR4] B 50.00 with its own pending 20.00: B has 30.00 left; 30.01 on B is refused, 30.00 booked; B 0.00, the order 50.00 (A untouched)', $R, [PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK, 0, 5000]);

// [PR5] the settle of a pending row is never refused for its own reservation, by any door.
echo "\n[PR5] settling a pending refund books it in one write, whatever door\n";

// p262 round 5 (R4-6): the two staff doors (the payment form, update()) settle a Standard payment's pending refund; a
// gateway payment's pending refund is settled by its provider's word only ([RQ58]).
$doors = [
    'form' => static fn (int $row, int $orderId) => $form(['id' => $row, 'id_order' => $orderId, 'transaction_status' => 'refunded'])['saved'] === true,
    'update' => static fn (int $row, int $orderId) => PaymentLedger::update($row, ['id_order' => $orderId, 'transaction_status' => 'completed']),
    'compare-and-set' => static fn (int $row, int $orderId) => PaymentLedger::updateIfStatus($row, ['id_order' => $orderId, 'transaction_status' => 'refunded'], 'pending') === PaymentLedger::WRITE_OK,
    'refundPayment(gateway_moved)' => static fn (int $row, int $orderId) => PaymentLedger::refundPayment($pay2, null, ['gateway_moved' => true, 'transaction_id' => 're_sr' . $run . '_P5'])['refund_id'] === $row,
    'settleRefund' => static fn (int $row, int $orderId) => $api('settleRefund') && PaymentLedger::settleRefund(reservationId: $row, amount: $money('100.00'), providerRefundId: 're_sr' . $run . '_P5')['refund_id'] === $row,
];

foreach ($doors as $door => $settleBy) {
    $R = $isolated(static function () use ($door, $pendingRow, $order2, $pay2, $run, $settleBy, $poolOf, $status, $refundsOf, $attempt, $makeOrder, $payStandard): array {
        [$orderId, $payId] = \in_array($door, ['form', 'update'], true)
            ? (static fn (int $o): array => [$o, $payStandard($o, 'P5' . $door, 100.0)])($makeOrder('P5' . $door, 100.0))
            : [$order2, $pay2];
        $row = $pendingRow($orderId, $payId, '100.00', 're_sr' . $run . '_P5');
        $before = [$poolOf($orderId), $status($payId)];
        $done = $attempt(static fn () => $settleBy($row, $orderId));

        return [$before, $done, $status($row) !== 'pending', $refundsOf($orderId), $poolOf($orderId)];
    });
    $check(
        "[PR5] ({$door}) a pending 100.00 reserves all of the payment (0.00 left, the payment still completed); its settle is written, as that same row (no second row), nothing left",
        [$R[0], $R[1], $R[2], \count($R[3]), $R[4]],
        [[0, 'completed'], true, true, 1, 0],
    );
}

// A settle is never refused for ANY reservation: the money moved. A pending 60.00 typed while nothing was reserved,
// then the provider reports another pending 50.00 (110.00 reserved on a pool of 100.00): the 60.00 still settles.
$R = $isolated(static function () use ($pendingRow, $order2, $pay2, $run, $reported, $entry, $money, $form, $status, $poolOf): array {
    $row = $pendingRow($order2, $pay2, '60.00', 're_sr' . $run . '_P5b');
    $reported([$pay2 => [$entry('refund:re_sr' . $run . '_P5o', 're_sr' . $run . '_P5o', $money('50.00'), '50.00', '2026-10-15 09:06')]]);
    $over = $poolOf($order2);
    // p262 round 5 (R4-6): its gateway settles it (the provider's word), not the payment form.
    $byProvider = PaymentLedger::refundPayment($pay2, $money('60.00'), ['gateway_moved' => true, 'transaction_id' => 're_sr' . $run . '_P5b'])['refund_id'] === $row;
    $reported([]);

    return [$over, $byProvider, $status($row)];
});
$check('[PR5] a pending 60.00 while the provider reserves another 50.00 (110.00 reserved on 100.00, 0.00 left): its settle is still written; no reservation, its own or another, refuses money that moved', $R, [0, true, 'refunded']);
$R = $isolated(static function () use ($pendingRow, $order2, $pay2, $run, $reported, $entry, $money, $status): array {
    $row = $pendingRow($order2, $pay2, '60.00', 're_sr' . $run . '_P5c');
    $reported([$pay2 => [$entry('refund:re_sr' . $run . '_P5p', 're_sr' . $run . '_P5p', $money('50.00'), '50.00', '2026-10-15 09:07')]]);
    $cas = PaymentLedger::updateIfStatus($row, ['id_order' => $order2, 'transaction_status' => 'refunded'], 'pending');
    $reported([]);

    return [$cas, $status($row)];
});
$check('[PR5] the same through the compare-and-set door', $R, [PaymentLedger::WRITE_OK, 'refunded']);
$reported([]);

// [PR6] 0- and 3-decimal currencies.
echo "\n[PR6] exact in JPY and KWD\n";

if ($orderJ > 0 && $orderK > 0) {
    $R = $isolated(static fn (): array => [
        $pendingRow($orderJ, $payJ, '333') > 0, $poolOf($orderJ), $leftOn($payJ),
        PaymentLedger::refundPayment($payJ, Money::of('668', $jpy), ['reason' => 'PR6'])['outcome'],
        PaymentLedger::refundPayment($payJ, Money::of('667', $jpy), ['reason' => 'PR6'])['outcome'],
        $pendingRow($orderK, $payK, '3.333') > 0, $poolOf($orderK), $leftOn($payK),
        PaymentLedger::refundPayment($payK, Money::of('6.668', $kwd), ['reason' => 'PR6'])['outcome'],
        PaymentLedger::refundPayment($payK, Money::of('6.667', $kwd), ['reason' => 'PR6'])['outcome'],
    ]);
    $check(
        '[PR6] JPY 1000 with a pending row of 333: 667 left (minor units), 668 refused, 667 booked; KWD 10.000 with a pending 3.333: 6667 fils left, 6.668 refused, 6.667 booked',
        $R,
        [true, 667, 667, PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK, true, 6667, 6667, PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK],
    );
}

// [PR7] the refusal names the reserving row; bookedRefundable() ignores it; R4 still holds.
echo "\n[PR7] what staff are told; the books' figure; R4\n";

$R = $isolated(static function () use ($pendingRow, $order1, $pay1A, $money, $rowItem, $overReserved, $bookedOf, $poolOf): array {
    $row = $pendingRow($order1, $pay1A, '30.00');
    $refused = PaymentLedger::refundPayment($pay1A, $money('20.01'), ['reason' => 'PR7']);
    $item = $rowItem($pay1A, $row, '30.00', 'pending');
    $figures = [$bookedOf($order1), $poolOf($order1)];
    $back = PaymentLedger::update($row, ['id_order' => $order1, 'transaction_status' => 'refunded']);
    $toPending = PaymentLedger::update($row, ['id_order' => $order1, 'transaction_status' => 'pending']);

    return [$refused['outcome'], $refused['reason'], $figures, $back, $toPending, $item];
});
$check(
    '[PR7] A 50.00 with its pending 30.00: 20.01 on A is refused naming the row (payment, row, amount, status, since); the books\' figure stays 100.00 while 70.00 may be refunded; settled, it is never set back to pending (R4)',
    [$R[0], str_contains($R[1], $R[5]), $R[2], $R[3], $R[4]],
    [PaymentLedger::OUTCOME_NOT_REFUNDABLE, true, [10000, 7000], true, false],
);

// [OI] the owner's invariant: a reservation reduces what may be refunded and never makes the payment refunded.
echo "\n[OI] a pending or reserved refund never by itself makes the payment refunded\n";

$R = $isolated(static function () use ($api, $stub, $pay2, $order2, $money, $poolOf, $status, $attempt): array {
    $r = $attempt(static fn () => $stub->reserve($pay2, $money('100.00')));
    $id = \is_array($r) ? (int) $r['reservation'] : 0;
    $held = $id > 0 ? $attempt(static fn () => PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 're_oi1')) : 'no reservation';

    return [\is_array($r) ? $r['outcome'] : $r, \is_array($r) ? $r['full'] : null, $poolOf($order2), $status($pay2), \is_array($held) ? $held['outcome'] : $held, $poolOf($order2), $status($pay2)];
});
$check(
    '[OI1] a reservation of the payment\'s FULL amount (reserveRefund, "full"), then held pending at the provider (holdRefund): the payment stays completed, while what may be refunded drops to 0.00',
    $R,
    ['reserved', true, 0, 'completed', 'reserved', 0, 'completed'],
);
$R = $isolated(static fn (): array => [$pendingRow($order2, $pay2, '100.00') > 0, $poolOf($order2), $status($pay2)]);
$check('[OI2] a pending refund row of the FULL amount: the payment stays completed, 0.00 left', $R, [true, 0, 'completed']);
$R = $isolated(static fn (): array => [$pendingRow($order2, $pay2, '100.00', '', 'authorized') > 0, $poolOf($order2), $status($pay2)]);
$check('[OI2] an authorized refund row of the FULL amount: the same', $R, [true, 0, 'completed']);
$R = $isolated(static function () use ($reported, $pay2, $order2, $entry, $money, $run, $poolOf, $status): array {
    $reported([$pay2 => [$entry('refund:re_sr' . $run . '_OI3', 're_sr' . $run . '_OI3', $money('100.00'), '100.00', '2026-10-15 09:10')]]);

    return [$poolOf($order2), $status($pay2)];
});
$check('[OI3] a provider-pending report of the FULL amount: 0.00 left, the payment stays completed', $R, [0, 'completed']);
$reported([]);
$R = $isolated(static function () use ($api, $stub, $pay2, $order2, $money, $status, $poolOf, $attempt, $db): array {
    $whole = $attempt(static fn () => $stub->reserve($pay2, $money('100.00')));
    $settled = \is_array($whole) ? PaymentLedger::settleRefund(reservationId: $whole['reservation'], amount: $money('100.00'), providerRefundId: 're_oi4', options: ['final' => true]) : $whole;
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $order2);

    return [\is_array($settled) ? $settled['outcome'] : $settled, $status($pay2), $poolOf($order2)];
});
$check('[OI4] only the settle books it: the full reservation settled, the payment becomes refunded (status_on_refunded path), nothing left', $R, [PaymentLedger::OUTCOME_OK, 'refunded', 0]);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $status, $poolOf, $attempt): array {
    $part = $attempt(static fn () => $stub->reserve($pay2, $money('40.00')));
    $settled = \is_array($part) ? PaymentLedger::settleRefund(reservationId: $part['reservation'], amount: $money('40.00'), providerRefundId: 're_oi5', options: ['final' => true]) : $part;

    return [\is_array($part) ? $part['full'] : $part, \is_array($settled) ? $settled['outcome'] : $settled, $status($pay2), $poolOf($order2)];
});
$check('[OI5] a partial reservation settled: booked, the payment stays completed (a partial refund never flips it), 60.00 left', $R, [false, PaymentLedger::OUTCOME_OK, 'completed', 6000]);
foreach ([PaymentLedger::STATUS_FAILED, PaymentLedger::STATUS_CANCELLED] as $end) {
    $R = $isolated(static function () use ($stub, $pay2, $order2, $money, $status, $poolOf, $attempt, $end): array {
        $r = $attempt(static fn () => $stub->reserve($pay2, $money('100.00')));
        $released = \is_array($r) ? PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'declined', options: ['status' => $end]) : $r;

        return [\is_array($released) ? $released['outcome'] : $released, \is_array($r) ? $status($r['reservation']) : '', $status($pay2), $poolOf($order2)];
    });
    $check("[OI6] a full reservation released ({$end}): the payment's status never moves, 100.00 refundable again", $R, ['released', $end, 'completed', 10000]);
}

// [RQ1] the ruling's example and the reservation itself.
echo "\n[RQ1] the owner's example: ceiling 100, settled 30, pending exact 20 -> 50, never 70\n";

$P20 = $entry('refund:re_sr' . $run . '_P20', 're_sr' . $run . '_P20', $money('20.00'), '20.00', '2026-10-15 09:20');
$reported([$pay3 => [$P20]]);
$R = $isolated(static function () use ($stub, $pay3, $order3, $money, $poolOf, $leftOn, $rowOf, $attempt): array {
    $figures = [$poolOf($order3), $leftOn($pay3)];
    $over = $attempt(static fn () => $stub->reserve($pay3, $money('50.01')));
    $r = $attempt(static fn () => $stub->reserve($pay3, $money('50.00'), ['reason' => 'RQ1']));
    $row = \is_array($r) ? $rowOf($r['reservation']) : null;
    $again = $attempt(static fn () => $stub->reserve($pay3, $money('0.01')));

    return [
        $figures,
        \is_array($over) ? $over['outcome'] : $over,
        \is_array($r) ? [$r['outcome'], (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $r['key']), $r['amount']?->getMinorUnits()] : $r,
        $row === null ? null : [$row['amount'], $row['transaction_status'], $row['transaction_id'] === PaymentLedger::REPORT_REQUEST_PREFIX . ($r['key'] ?? '?'), (int) $row['id_refunded_payment']],
        [$poolOf($order3), $leftOn($pay3)],
        \is_array($again) ? $again['outcome'] : $again,
    ];
});
$check(
    '[RQ1] 50.00 may still be refunded (never 70.00); 50.01 is refused; 50.00 is reserved: a pending refund row of the payment carrying request: and a version 4 UUID key, counted at once (0.00 left on the order and the payment); one more cent is refused',
    $R,
    [[5000, 5000], PaymentLedger::OUTCOME_NOT_REFUNDABLE, ['reserved', true, 5000], ['50.00000000', 'pending', true, $pay3], [0, 0], PaymentLedger::OUTCOME_NOT_REFUNDABLE],
);
$R = $isolated(static fn (): array => [$attempt(static fn () => ($stub->reserve($pay3, null))['amount']?->getMinorUnits()), $poolOf($order3)]);
$check('[RQ1] no amount reserves what may start (50.00)', $R, [5000, 0]);
$reported([]);

// [RQ2] the double submit: the mark.
echo "\n[RQ2] a form posted twice reserves once\n";

$R = $isolated(static function () use ($stub, $pay2, $money, $attempt, $order2, $poolOf): array {
    $mark = RefundMark::of(paymentId: $pay2);
    $first = $attempt(static fn () => $stub->reserve($pay2, $money('10.00'), ['mark' => $mark]));
    $second = $attempt(static fn () => $stub->reserve($pay2, $money('10.00'), ['mark' => $mark]));

    return [\is_array($first) ? $first['outcome'] : $first, \is_array($second) ? [$second['outcome'], $second['reason']] : $second, $poolOf($order2)];
});
$check('[RQ2] the same mark twice: the first reserves 10.00, the second is refused as stale with the translated sentence; 90.00 left', $R, ['reserved', ['stale', Text::sprintf('COM_ALFA_REFUND_STALE', $pay2)], 9000]);

// [RQ3] the outcomes: settled whole, settled in parts, pending, released; idempotent.
echo "\n[RQ3] the provider's answer moves the same row\n";

P262StubGateway::$ignoreBooks = false;
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $rowOf, $poolOf, $attempt, $reported, $entry, $run, $reservedOf): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    $id = $r['reservation'];
    $a = PaymentLedger::settleRefund(reservationId: $id, amount: $money('20.00'), providerRefundId: 'rq3-p1');
    $afterA = [$rowOf($id)['amount'], $poolOf($order2)];
    $b = PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 'rq3-p2', amount: $money('10.00'));
    P262StubGateway::$ignoreBooks = true;
    $reported([$pay2 => [$entry('refund:rq3-p2', 'rq3-p2', $money('10.00'), '10.00', '2026-10-15 09:30')]]);
    $afterB = [$rowOf($id)['amount'], $poolOf($order2), $reservedOf($order2)];
    $c = PaymentLedger::releaseRefund(reservationId: $id, reason: 'the decision is complete', options: ['status' => PaymentLedger::STATUS_CANCELLED]);
    $repeat = [PaymentLedger::settleRefund(reservationId: $a['refund_id'], amount: $money('20.00'), providerRefundId: 'rq3-p1')['outcome'], PaymentLedger::releaseRefund(reservationId: $id, reason: 'again')['outcome']];
    $reported([]);
    P262StubGateway::$ignoreBooks = false;

    return [$a['outcome'], $afterA, $b['outcome'], $afterB, $c['outcome'], $rowOf($id)['transaction_status'], $poolOf($order2), $repeat, $rowOf($b['refund_id'])['transaction_id']];
});
$check(
    '[RQ3] 50.00 reserved: 20.00 settles (its own row; the reservation 30.00; 50.00 left); 10.00 goes pending under rq3-p2 (split off; the reservation 20.00; its report counted once: 30.00 reserved, 50.00 left); the decision closes: 20.00 released (70.00 left); a repeated settle and release write nothing',
    $R,
    [PaymentLedger::OUTCOME_OK, ['30.00000000', 5000], 'reserved', ['20.00000000', 5000, 3000], 'released', 'cancelled', 7000, [PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_DUPLICATE], 'rq3-p2'],
);
$R = $isolated(static function () use ($stub, $pay2, $money, $rowOf, $poolOf, $order2): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('45.00'), providerRefundId: 'rq3-final', options: ['final' => true]);
    $row = $rowOf($r['reservation']);

    return [$settled['refund_id'] === $r['reservation'], $row['amount'], $row['transaction_status'], $row['transaction_id'], $poolOf($order2)];
});
$check('[RQ3] final: the provider refunded 45.00 of the 50.00 reserved: the reservation itself becomes the 45.00 booking (one write), the 5.00 is released with it: 55.00 left', $R, [true, '45.00000000', 'refunded', 'rq3-final', 5500]);

// [RQ4] an unknown answer: the reservation stays; the way out; the books refuse a settle: it stays reserved.
echo "\n[RQ4] unknown outcomes stay reserved; staff resolve them; a refused settle keeps the reservation\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $form, $poolOf, $status, $rowOf): array {
    $r = $stub->reserve($pay2, $money('30.00'));
    $visible = str_contains((string) PaymentLedger::refundReservations(orderId: $order2)['list'], '#' . $r['reservation']);
    $byStaff = $form(['id' => $r['reservation'], 'id_order' => $order2, 'transaction_status' => 'refunded', 'transaction_id' => 'found-in-portal']);
    $told = $byStaff['messages'] === [htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_REQUEST_FIXED', $r['reservation']), ENT_QUOTES, 'UTF-8')];
    $byLedger = PaymentLedger::update($r['reservation'], ['id_order' => $order2, 'transaction_status' => 'completed'], staff: true); // p262 r8 (class B): the staff path
    $failed = $form(['id' => $r['reservation'], 'id_order' => $order2, 'transaction_status' => 'failed']);

    return [$visible, $byStaff['saved'], $told, $byLedger, $rowOf($r['reservation'])['transaction_id'] === PaymentLedger::REPORT_REQUEST_PREFIX . $r['key'], $failed['saved'], $status($r['reservation']), $poolOf($order2), $status($pay2)];
});
$check('[RQ4] (main, (d)) a reservation whose provider never answered stays pending and is named among the reservations; the payment form does NOT settle a gateway\'s refund request (its sentence), nor does a staff update(); it keeps its key; staff may still fail it once the provider shows nothing was refunded: 100.00 left, the payment completed', $R, [true, false, true, false, true, true, 'failed', 10000, 'completed']);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $poolOf, $status, $db, $p, $run, $lostDispute): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    // The bank took 50.00 back meanwhile (a chargeback the provider reported): only 50.00 of the payment is left in the books.
    $lostDispute(paymentId: $pay2, amount: $money('50.00'), reference: 'cb-' . $run);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: 'rq4-over', options: ['final' => true]);

    return [$settled['outcome'], $status($r['reservation']), $poolOf($order2) <= 0];
});
$check('[RQ4] a settle the books refuse (60.00 when only 50.00 is left after a chargeback): OUTCOME_UNRECONCILED, logged, and the reservation stays pending so the order stays protected', $R, [PaymentLedger::OUTCOME_UNRECONCILED, 'pending', true]);

// [RQ5] rule 4 is retired; reportOutcome(); rule 7 (Viva D7); refundReservation().
echo "\n[RQ5] rule 4 retired; reportOutcome(); a recorded refund set failed; refundReservation()\n";

$Rq = $entry('request:' . $run, null, $money('5.00'), '5.00', '2026-10-15 09:40');
$reported([$pay2 => [$Rq]]);
$check('[RQ5] a gateway that still lists a \'request:\' entry holds the block (malformed): nothing is reserved by it', [PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $poolOf($order2)], [true, 10000]);
$noId = $entry('facts:' . hash('sha256', 'sr' . $run), null, $money('7.00'), '7.00', '2026-10-15 09:41', 'settled');
$reported([$pay2 => [$noId]]);
$R = $isolated(static function () use ($api, $pay2, $order2, $noId, $status, $poolOf, $reported, $db, $p): array {
    $before = $api('reportOutcome') ? PaymentLedger::reportOutcome(paymentId: $pay2, reportId: $noId['reportId']) : 'missing';
    $booked = PaymentLedger::recordReportedRefund($pay2, $noId['reportId']);
    $kept = $api('reportOutcome') ? PaymentLedger::reportOutcome(paymentId: $pay2, reportId: $noId['reportId']) : 'missing';
    $reported([]);
    $row = (int) ($kept['refundRow'] ?? 0);
    $toFailed = $row > 0 ? PaymentLedger::updateIfStatus($row, ['id_order' => $order2, 'transaction_status' => 'failed'], 'refunded') : -9;
    $amountEdit = $row > 0 ? PaymentLedger::update($row, ['id_order' => $order2, 'amount' => '6.00']) : null;
    $reeval = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order2} AND event = " . $db->quote(PaymentLedger::EVENT_REFUND_REEVALUATED))->loadResult();

    return [
        $before,
        $booked['outcome'],
        \is_array($kept) ? [$kept['outcome'], $kept['refundRow'] === (int) $booked['refund_id'], $kept['bookedAmount']?->getMinorUnits(), $kept['providerRefundId']] : $kept,
        $toFailed, $status($row), $amountEdit, $poolOf($order2), $status($pay2), $reeval,
    ];
});
$check(
    '[RQ5] (Viva D7) a settled report with no provider id is recorded; reportOutcome() (never asking the gateway) gives the booked row; the provider later reports it failed: the row is set failed by compare-and-set (rule 7 allows it, R4), its amount stays fixed, 100.00 refundable again, the payment completed',
    $R,
    [null, PaymentLedger::OUTCOME_OK, [PaymentLedger::REPORT_RECORDED, true, 700, null], PaymentLedger::WRITE_OK, 'failed', false, 10000, 'completed', 0],
);
$reported([]);
$R = $isolated(static function () use ($stub, $pay2, $money, $order2): array {
    $r = $stub->reserve($pay2, $money('12.00'));
    $read = PaymentLedger::refundReservation(reservationId: $r['reservation']);
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq5-held');
    $held = PaymentLedger::refundReservation(reservationId: $r['reservation']);

    return [[$read['payment'], $read['order'], $read['amount']->getMinorUnits(), $read['status'], $read['key'] === $r['key'], $read['providerRefundId']], [$held['key'], $held['providerRefundId']]];
});
$check('[RQ5] refundReservation(): payment, order, amount, status and the key while the provider has not named the refund; then its refund id instead', $R, [[$pay2, $order2, 1200, 'pending', true, null], [null, 'rq5-held']]);

// [RQ6] the form's maximum: min(refundableRemainder(payment), refundableNow(order)).
echo "\n[RQ6] the figures a gateway draws its form from\n";

$R = $isolated(static function () use ($stub, $pay1A, $pay1B, $order1, $money, $reported, $entry, $run, $pendingRow, $model): array {
    $pendingRow($order1, $pay1A, '10.00');
    $reported([$pay1B => [$entry('refund:re_sr' . $run . '_Q6', 're_sr' . $run . '_Q6', $money('15.00'), '15.00', '2026-10-15 09:50')]]);
    $reserveB = $stub->reserve($pay1B, $money('5.00'));
    $hydrated = $model()->getItem($order1);
    [$leftB, $now] = $stub->figures($pay1B, $hydrated);
    [$leftA] = $stub->figures($pay1A, $hydrated);
    $over = $stub->reserve($pay1B, $money('30.01'))['outcome'];
    $max = $stub->reserve($pay1B, $leftB->lessThan($now) ? $leftB : $now)['outcome'];
    $reported([]);

    return [$leftA->getMinorUnits(), $leftB->getMinorUnits(), $now->getMinorUnits(), $over, $max];
});
$check(
    '[RQ6] A 50.00 (its pending row 10.00), B 50.00 (its report 15.00, its reservation 5.00): refundableRemainder A 40.00, B 30.00 (books less its OWN report and rows); refundableNow 70.00 (books less every reservation); the form maximum min(B, now) = 30.00 reserves, 30.01 does not',
    $R,
    [4000, 3000, 7000, PaymentLedger::OUTCOME_NOT_REFUNDABLE, 'reserved'],
);

// [RQ10] (main, 15 October) no amount = the form's maximum; 'full' is net of the payment's own other reservations.
echo "\n[RQ10] no amount reserves the form's maximum; 'full' is net of the payment's other reservations\n";

$R = $isolated(static function () use ($stub, $pay2, $pay1A, $order1, $money, $pendingRow): array {
    $first = $stub->reserve($pay2, $money('30.00'));
    $rest = $stub->reserve($pay2, null);
    $pendingRow($order1, 0, '70.00');
    // p262 delta (REVIEW-c9 H): A is a Standard payment, so the core's own call, not the stub gateway's.
    $capped = PaymentLedger::reserveRefund(paymentId: $pay1A, amount: null);

    return [$first['outcome'], $first['full'], $rest['outcome'], $rest['amount']?->getMinorUnits(), $rest['full'], $capped['outcome'], $capped['amount']?->getMinorUnits(), $capped['full']];
});
// p262 r8d (main's L17 ruling, the payments session's Adyen pass): 'full' is net: a reservation of the form's maximum takes
// everything left to refund on the payment now (30.00: what the order has left), so it is full; before r8d it compared
// with the payment's own room (50.00) and said not full, and a gateway's "refund the rest" never went through.
$check(
    '[RQ10] payment 100.00 with an open reservation of 30.00 (not full): no amount reserves 70.00 and it is full (all the payment may still cover, net of its other reservation); A 50.00 on an order with an order-level pending 70.00: no amount reserves 30.00 (what the order has left, the form\'s maximum), full (r8d, L17: \'full\' is net)',
    $R,
    ['reserved', false, 'reserved', 7000, true, 'reserved', 3000, true],
);

// (19 October) an explicit amount is held to what the ORDER has left once every reservation is kept apart, not only to
// its own payment's remainder: an order-level pending refund and a reservation on another payment take the room.
$R = $isolated(static function () use ($stub, $pay1A, $pay1B, $order1, $money, $pendingRow): array {
    $pendingRow($order1, 0, '30.00');
    $onB = $stub->reserve($pay1B, $money('40.00'));
    $over = PaymentLedger::reserveRefund(paymentId: $pay1A, amount: $money('30.01'));
    $fits = PaymentLedger::reserveRefund(paymentId: $pay1A, amount: $money('30.00'));

    return [$onB['outcome'], $over['outcome'], $fits['outcome'], PaymentLedger::refundableNow(orderId: $order1)->getMinorUnits()];
});
$check(
    '[RQ10] an explicit amount, order-wide: A 50.00 + B 50.00, an order-level pending 30.00 and 40.00 reserved on B leave 30.00 on the order; a reservation of 30.01 on A (its own remainder is 50.00) is refused, 30.00 is reserved, nothing is left',
    $R,
    ['reserved', PaymentLedger::OUTCOME_NOT_REFUNDABLE, 'reserved', 0],
);

// [RQ11] (main, 15 October) a settle the books refuse is money moved that the books do not hold: the core lists its
// own settled report of the reservation, which holds the block until the canonical way out ends it.
echo "\n[RQ11] an unreconciled settle holds the refund block until its report goes through the way out\n";

$unreconciled = static function (string $tag, string $earlier = '') use ($stub, $pay2, $money, $run, $lostDispute): array {
    $before = $earlier === '' ? 0 : (int) PaymentLedger::refundPayment($pay2, $money($earlier), ['gateway_moved' => true, 'transaction_id' => 'earlier-' . $tag . '-' . $run])['refund_id'];
    $r = $stub->reserve($pay2, $money('60.00'));
    // The bank took 50.00 back meanwhile: the books can no longer take the 60.00 the provider then settles.
    $chargeback = $lostDispute(paymentId: $pay2, amount: $money('50.00'), reference: 'cb-' . $tag . '-' . $run);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: 'moved-' . $tag . '-' . $run, options: ['final' => true]);

    return [$r['reservation'], $settled['outcome'], $chargeback, $before];
};
$reportOf = static fn (int $id): string => PaymentLedger::REPORT_RESERVATION_PREFIX . $id;
$listedAs = static fn (int $paymentId, string $reportId): ?array => array_values(array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'], static fn (array $r): bool => $r['reportId'] === $reportId))[0] ?? null;

$R = $isolated(static function () use ($unreconciled, $reportOf, $listedAs, $stub, $pay2, $order2, $money, $form, $methodId, $rowOf, $attempt, $run, $db, $p): array {
    [$id, $outcome] = $unreconciled('a');
    $entry = $listedAs($pay2, $reportOf($id));
    $refusal = (string) PaymentLedger::refundStartRefusal(orderId: $order2);
    $typed = $form(['id' => 0, 'id_order' => $order2, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '1.00', 'id_payment_method' => $methodId]);
    $paths = [
        $attempt(static fn () => $stub->reserve($pay2, $money('1.00'))['outcome']),
        $attempt(static fn () => PaymentLedger::refundPayment($pay2, $money('1.00'), ['reason' => 'RQ11'])['outcome']),
        $typed['saved'],
    ];
    $fixed = Text::sprintf('COM_ALFA_PAYMENT_REFUND_UNRECONCILED_FIXED', $id, $reportOf($id));
    $cancel = $form(['id' => $id, 'id_order' => $order2, 'transaction_status' => 'cancelled']);
    $lower = $form(['id' => $id, 'id_order' => $order2, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00']);
    $staff = [$cancel['saved'], $cancel['messages'] === [htmlspecialchars($fixed, ENT_QUOTES, 'UTF-8')], $lower['saved'], PaymentLedger::update($id, ['id_order' => $order2, 'transaction_status' => 'failed'], staff: true)]; // p262 r8 (class B): the staff path
    $row = $rowOf($id);
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, $reportOf($id), 'the provider confirmed this money is accounted for elsewhere');
    $kept = PaymentLedger::reportOutcome(paymentId: $pay2, reportId: $reportOf($id));

    return [
        $outcome,
        $entry === null ? null : [$entry['status'], $entry['id'], $entry['amount']?->getMinorUnits()],
        str_contains($refusal, 'moved-a-' . $run),
        $paths, $staff,
        [$row['transaction_status'], $row['transaction_id']],
        $dismissed['outcome'], $rowOf($id)['transaction_status'], $kept['outcome'] ?? null,
        PaymentLedger::refundStartRefusal(orderId: $order2),
    ];
});
$check(
    '[RQ11] the provider settles a reserved 60.00 the books refuse (a 50.00 chargeback meanwhile): OUTCOME_UNRECONCILED; the core lists its own settled report (reservation:<row>, the provider\'s id, 60.00) and the order holds the block in the agreed words: another gateway start and the ledger\'s refund verb answer blocked, a typed refund is refused; staff cannot cancel it, lower it or fail it by hand (the way-out sentence); the row stays pending under the provider\'s id; resolved as a duplicate or invalid report (audited): the reservation is released with it and the block ends',
    $R,
    ['unreconciled', ['settled', 'moved-a-' . $run, 6000], true, ['blocked', 'blocked', false], [false, true, false, false], ['pending', 'moved-a-' . $run], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::REPORT_DISMISSED, null],
);
$R = $isolated(static function () use ($unreconciled, $reportOf, $pay2, $order2, $rowOf): array {
    [$id, $outcome, , $earlier] = $unreconciled('b', '10.00');
    $reconciled = PaymentLedger::reconcileReportedRefund($pay2, $reportOf($id), $earlier, 'this provider refund is the one already booked');

    return [$outcome, $reconciled['outcome'], $rowOf($id)['transaction_status'], PaymentLedger::reportOutcome(paymentId: $pay2, reportId: $reportOf($id))['outcome'] ?? null, PaymentLedger::refundStartRefusal(orderId: $order2)];
});
$check('[RQ11] reconciled to an existing refund instead (audited): the reservation is released with it and the block ends', $R, ['unreconciled', PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::REPORT_RECONCILED, null]);
$R = $isolated(static function () use ($unreconciled, $reportOf, $pay2, $order2, $rowOf, $wonDispute): array {
    [$id, $outcome, $chargeback] = $unreconciled('c');
    $tooEarly = PaymentLedger::recordReportedRefund($pay2, $reportOf($id));
    $stillBlocked = PaymentLedger::refundStartRefusal(orderId: $order2) !== null;
    // The dispute is won: the bank's 50.00 comes back, and the books can take the 60.00 the provider moved.
    $wonDispute($chargeback);
    $recorded = PaymentLedger::recordReportedRefund($pay2, $reportOf($id));
    $row = $rowOf($id);

    return [$outcome, $tooEarly['outcome'], $stillBlocked, $recorded['outcome'], $recorded['refund_id'] === $id, [$row['amount'], $row['transaction_status'], $row['transaction_id']], PaymentLedger::reportOutcome(paymentId: $pay2, reportId: $reportOf($id))['outcome'] ?? null, PaymentLedger::refundStartRefusal(orderId: $order2)];
});
$check(
    '[RQ11] Record this refund while the books still refuse it: not booked, the block stays; once the chargeback is reversed, Record this refund books the reservation itself at the provider\'s figure under its id (one row, audited as recorded) and the block ends',
    $R,
    ['unreconciled', PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_OK, true, ['60.00000000', 'refunded', 'moved-c-' . $run], PaymentLedger::REPORT_RECORDED, null],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $rowOf, $reportOf, $listedAs, $run, $db, $p, $lostDispute, $wonDispute): array {
    // A provider that names no refund: the core's report carries none either (never invented).
    $r = $stub->reserve($pay2, $money('60.00'));
    $chargeback = $lostDispute(paymentId: $pay2, amount: $money('50.00'), reference: 'cb-e-' . $run);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: null, options: ['final' => true]);
    $entry = $listedAs($pay2, $reportOf($r['reservation']));
    $wonDispute($chargeback);
    $recorded = PaymentLedger::recordReportedRefund($pay2, $reportOf($r['reservation']));
    $refunds = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();

    return [$settled['outcome'], $entry === null ? null : [$entry['id'], $entry['amount']?->getMinorUnits()], $recorded['outcome'], $recorded['refund_id'] === $r['reservation'], $rowOf($r['reservation'])['transaction_status'], $refunds, PaymentLedger::refundStartRefusal(orderId: $order2)];
});
$check('[RQ11] the same with a provider that names no refund: the core\'s report carries no id (none invented); Record this refund books the reservation itself (one settled row, never a second), and the block ends', $R, ['unreconciled', [null, 6000], PaymentLedger::OUTCOME_OK, true, 'refunded', 1, null]);
$R = $isolated(static function () use ($unreconciled, $pay2, $order2, $rowOf): array {
    [$id, $outcome] = $unreconciled('d');
    $released = PaymentLedger::releaseRefund(reservationId: $id, reason: 'the provider reports this refund failed');

    return [$outcome, [$released['outcome'], $released['refund_id'] === $id], $rowOf($id)['transaction_status'], PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
});
// p262 r8b (main's ruling of 20 October): a release the provider reports about a word core keeps for staff is a later
// word: added to the row's report, never ending the row (before round 8b it released it and the block ended).
$check('[RQ11] (round 8b) when the provider reports a kept refund failed, releaseRefund() never ends the row: the failure is added to its report (UNRECONCILED naming it), the row stays pending and the block holds until staff resolve it', $R, ['unreconciled', [PaymentLedger::OUTCOME_UNRECONCILED, true], 'pending', true]);

// [RQ12] (main, 15 October) what the gateways' suites rely on.
echo "\n[RQ12] confirmations for gateways\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $reported, $entry, $run, $pendingRow, $form, $methodId, $db, $p): array {
    // (e) a report with no exact amount under a reservation's provider id is not absorbed: it blocks.
    $r = $stub->reserve($pay2, $money('20.00'));
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 're_e_' . $run);
    P262StubGateway::$ignoreBooks = true;
    $reported([$pay2 => [$entry('refund:re_e_' . $run, 're_e_' . $run, null, '25.00', '2026-10-15 10:00')]]);
    $blocked = PaymentLedger::refundStartRefusal(orderId: $order2);
    // Q1: reserveRefund's BLOCKED reason is refundStartRefusal()'s sentence.
    $q1 = $stub->reserve($pay2, $money('1.00'));
    P262StubGateway::$ignoreBooks = false;
    $reported([]);

    return [$blocked !== null && str_contains($blocked, 're_e_' . $run), $q1['outcome'], $q1['reason'] === $blocked, \is_callable([PaymentLedger::class, 'refundStartRefusal'])];
});
$check('[RQ12] (e) a pending report with no exact amount under a reservation\'s provider id is never absorbed by it: it holds the block (ruling 39); Q1: reserveRefund answers BLOCKED with refundStartRefusal()\'s own sentence, and that method is public', $R, [true, 'blocked', true, true]);

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $pendingRow, $reported, $entry, $run, $poolOf, $form, $methodId, $db, $p): array {
    // (d) a staff-typed pending row: one typed in the payment form is the order's (the form links no new row), so a
    // provider report under its id is not matched to it and settleRefund() refuses it; a pending row linked to the
    // payment (as the ledger writes one) is matched by the provider's id and settled by settleRefund(rowId).
    $typed = $form(['id' => 0, 'id_order' => $order2, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '10.00', 'id_payment_method' => $methodId, 'transaction_id' => 're_d1_' . $run]);
    $typedRow = (int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund'")->loadResult();
    P262StubGateway::$ignoreBooks = true;
    $reported([$pay2 => [$entry('refund:re_d1_' . $run, 're_d1_' . $run, $money('10.00'), '10.00', '2026-10-15 10:05')]]);
    $besides = $poolOf($order2);
    $settleTyped = PaymentLedger::settleRefund(reservationId: $typedRow, amount: $money('10.00'), providerRefundId: 're_d1_' . $run)['outcome'];
    $linked = $pendingRow($order2, $pay2, '15.00', 're_d2_' . $run);
    $reported([$pay2 => [$entry('refund:re_d2_' . $run, 're_d2_' . $run, $money('15.00'), '15.00', '2026-10-15 10:06')]]);
    $matched = $poolOf($order2);
    $settleLinked = PaymentLedger::settleRefund(reservationId: $linked, amount: $money('15.00'), providerRefundId: 're_d2_' . $run);
    P262StubGateway::$ignoreBooks = false;
    $reported([]);

    return [$typed['saved'], $besides, $settleTyped, $matched, $settleLinked['outcome'], $settleLinked['refund_id'] === $linked];
});
$check('[RQ12] (d) a pending row typed in the payment form is the order\'s: the provider\'s report under its id is counted beside it (100 - 10 - 10 = 80.00) and settleRefund() refuses it (not a refund of a payment); a pending row linked to the payment carries the provider\'s id: its report is matched (100 - 10 - 15 = 75.00) and settleRefund(rowId) books that row', $R, [true, 8000, PaymentLedger::OUTCOME_REFUSED, 7500, PaymentLedger::OUTCOME_OK, true]);

$R = $isolated(static function () use ($stub, $pay2, $money): array {
    // Q2: a posted mark newer than the payment's is stale too. Q3/Q4: refundReservation() gives the row's status as it
    // is, and a released reservation keeps its key.
    $newer = $stub->reserve($pay2, $money('5.00'), ['mark' => RefundMark::of(paymentId: $pay2) + 1000])['outcome'];
    $r = $stub->reserve($pay2, $money('5.00'));
    $before = PaymentLedger::refundReservation(reservationId: $r['reservation']);
    PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'declined');
    $after = PaymentLedger::refundReservation(reservationId: $r['reservation']);

    return [$newer, [$before['status'], $before['key'] === $r['key']], [$after['status'], $after['key'] === $r['key'], $after['providerRefundId']]];
});
$check('[RQ12] Q2: a mark newer than the payment\'s is STALE; Q3: status is the row\'s transaction_status (pending, then failed), key while it carries request:; Q4: a released reservation keeps request: and its key', $R, ['stale', ['pending', true], ['failed', true, null]]);

$R = $isolated(static function () use ($unreconciled, $reportOf, $listedAs, $pay2, $order2, $money, $run, $wonDispute): array {
    // Q8: a retried settle books a reservation marked unreconciled once the books have room; Q7: the core's report
    // view lists reservation:<row> meanwhile.
    [$id, $outcome, $chargeback] = $unreconciled('q8');
    $listed = $listedAs($pay2, $reportOf($id)) !== null;
    $wonDispute($chargeback);
    $retried = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-q8-' . $run, options: ['final' => true]);

    return [$outcome, $listed, $retried['outcome'], $retried['refund_id'] === $id, $listedAs($pay2, $reportOf($id)), PaymentLedger::refundStartRefusal(orderId: $order2)];
});
$check('[RQ12] Q7: the report view lists reservation:<row> while it is unreconciled; Q8: once the books have room, the gateway\'s retried settleRefund() books the reservation itself, and the report and the block are gone', $R, ['unreconciled', true, PaymentLedger::OUTCOME_OK, true, null, null]);

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $status, $run): array {
    // Q9: refundPayment() with gateway_moved and no amount books the payment's whole books remainder, beside its own
    // reservation (money moved is booked against the books alone); that reservation's later settle finds no room.
    $r = $stub->reserve($pay2, $money('30.00'));
    $moved = PaymentLedger::refundPayment($pay2, null, ['gateway_moved' => true, 'transaction_id' => 'q9-' . $run]);
    $settle = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('30.00'), providerRefundId: 'q9-r-' . $run, options: ['final' => true])['outcome'];

    return [$moved['outcome'], $moved['amount'], $settle, $status($r['reservation'])];
});
$check('[RQ12] Q9: refundPayment(gateway_moved) with no amount beside the payment\'s own reservation of 30.00 books the whole books remainder (100.00) and the reservation\'s settle is then UNRECONCILED (pass the provider\'s figure)', $R, [PaymentLedger::OUTCOME_OK, 100.0, 'unreconciled', 'pending']);

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $status, $run): array {
    // Q10: the payment set to refunded by hand while the provider was being asked: the settle is booked; the flip is
    // not made twice.
    $r = $stub->reserve($pay2, $money('40.00'));
    $byHand = PaymentLedger::update($pay2, ['id_order' => $order2, 'transaction_status' => 'refunded']);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: 'q10-' . $run, options: ['final' => true]);

    return [$byHand, $settled['outcome'], $status($r['reservation']), $status($pay2)];
});
$check('[RQ12] Q10: the payment set refunded by hand during the provider call: the reservation\'s settle is still booked (not unreconciled), the payment stays refunded', $R, [true, PaymentLedger::OUTCOME_OK, 'refunded', 'refunded']);

// Q5: a settle the order's lock keeps from writing is a failure to retry, never an unreconciled mark. Committed fixtures:
// another connection holds the order's row while the settle runs.
$order5 = $makeOrder('Q5', 100.0);
$pay5 = $payStub($order5, 'G5', 100.0);
$r5 = $attempt(static fn () => $stub->reserve($pay5, $money('10.00')));
$holder = <<<'CHILD'
$in = json_decode(stream_get_contents(STDIN), true);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $m = new mysqli($in['host'], $in['user'], $in['password'], $in['db']);
    $m->begin_transaction();
    $m->query($in['lock']);
    echo "LOCKED\n";
    fflush(STDOUT);
    sleep(4);
    $m->commit();
} catch (Throwable $e) {
    echo 'CHILD ERROR ', $e->getMessage(), "\n";
}
CHILD;
$q5 = null;

if (\is_array($r5) && $r5['outcome'] === 'reserved') {
    $config = $app->getConfig();
    $child = proc_open([PHP_BINARY, '-r', $holder], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], (string) json_encode(['host' => (string) $config->get('host'), 'user' => (string) $config->get('user'), 'password' => (string) $config->get('password'), 'db' => (string) $config->get('db'), 'lock' => "SELECT id FROM `{$p}alfa_orders` WHERE id = {$order5} FOR UPDATE"]));
    fclose($pipes[0]);
    $line = trim((string) fgets($pipes[1]));
    $wait = (string) $db->setQuery('SELECT @@SESSION.innodb_lock_wait_timeout')->loadResult();
    $db->setQuery('SET SESSION innodb_lock_wait_timeout = 1')->execute();
    $busy = $attempt(static fn () => PaymentLedger::settleRefund(reservationId: $r5['reservation'], amount: $money('10.00'), providerRefundId: 'q5-' . $run, options: ['final' => true]));
    $db->setQuery('SET SESSION innodb_lock_wait_timeout = ' . (int) $wait)->execute();
    stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($child);
    $marked = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order5} AND event = 'payment.refund_unreconciled'")->loadResult();
    $state = $status($r5['reservation']);
    $later = $attempt(static fn () => PaymentLedger::settleRefund(reservationId: $r5['reservation'], amount: $money('10.00'), providerRefundId: 'q5-' . $run, options: ['final' => true]));
    $q5 = [$line, \is_array($busy) ? $busy['outcome'] : $busy, $marked, $state, PaymentLedger::refundStartRefusal(orderId: $order5), \is_array($later) ? $later['outcome'] : $later];
}

$check('[RQ12] Q5: settleRefund() while another connection holds the order (the lock wait runs out) answers FAILED and writes nothing: no unreconciled mark, no block, the reservation still pending; retried once the order is free, it is booked', $q5, ['LOCKED', PaymentLedger::OUTCOME_FAILED, 0, 'pending', null, PaymentLedger::OUTCOME_OK]);

// (lane A, 16 October) a lock wait of 1 s answers FAILED for a part too (a settle split off, a hold split off): nothing
// is written and a retry once the order is free is booked.
$order5b = $makeOrder('Q5B', 100.0);
$pay5b = $payStub($order5b, 'G5B', 100.0);
$r5b = $attempt(static fn () => $stub->reserve($pay5b, $money('50.00')));
$q5b = null;

if (\is_array($r5b) && $r5b['outcome'] === 'reserved') {
    $config = $app->getConfig();
    $child = proc_open([PHP_BINARY, '-r', $holder], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fwrite($pipes[0], (string) json_encode(['host' => (string) $config->get('host'), 'user' => (string) $config->get('user'), 'password' => (string) $config->get('password'), 'db' => (string) $config->get('db'), 'lock' => "SELECT id FROM `{$p}alfa_orders` WHERE id = {$order5b} FOR UPDATE"]));
    fclose($pipes[0]);
    $line = trim((string) fgets($pipes[1]));
    $wait = (string) $db->setQuery('SELECT @@SESSION.innodb_lock_wait_timeout')->loadResult();
    $db->setQuery('SET SESSION innodb_lock_wait_timeout = 1')->execute();
    $part = $attempt(static fn () => PaymentLedger::settleRefund(reservationId: $r5b['reservation'], amount: $money('20.00'), providerRefundId: 'q5b-part-' . $run));
    $heldPart = $attempt(static fn () => PaymentLedger::holdRefund(reservationId: $r5b['reservation'], providerRefundId: 'q5b-held-' . $run, amount: $money('10.00')));
    $db->setQuery('SET SESSION innodb_lock_wait_timeout = ' . (int) $wait)->execute();
    stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($child);
    $rows = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order5b} AND payment_type = 'refund'")->loadResult();
    $amountNow = (string) $db->setQuery("SELECT amount FROM `{$p}alfa_order_payments` WHERE id = " . (int) $r5b['reservation'])->loadResult();
    $later = $attempt(static fn () => PaymentLedger::settleRefund(reservationId: $r5b['reservation'], amount: $money('20.00'), providerRefundId: 'q5b-part-' . $run));
    $q5b = [$line, \is_array($part) ? $part['outcome'] : $part, \is_array($heldPart) ? $heldPart['outcome'] : $heldPart, $rows, $amountNow, \is_array($later) ? $later['outcome'] : $later];
}

$check('[RQ12] (lane A) a lock wait of 1 s answers FAILED for a part too: a settle and a hold that split a provider refund off the reservation, while another connection holds the order, write nothing (one refund row, still 50.00); retried once the order is free, the part is booked', $q5b, ['LOCKED', PaymentLedger::OUTCOME_FAILED, PaymentLedger::OUTCOME_FAILED, 1, '50.00000000', PaymentLedger::OUTCOME_OK]);

// The delta (16 October): the payments session's two gaps, the owner's rulings 43-45 and REVIEW-c9 A, C, D, E, H, I, J.
$reported([]);
P262StubGateway::$ignoreBooks = false;
// The core's own reports of a payment ('reservation:'), as [provider id, amount in minor units], smallest first.
$coreReports = static function (int $paymentId): array {
    $reports = array_map(
        static fn (array $r): array => [$r['id'], $r['amount']?->getMinorUnits()],
        array_values(array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'], static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX))),
    );
    usort($reports, static fn (array $a, array $b): int => [$a[1], (string) $a[0]] <=> [$b[1], (string) $b[0]]);

    return $reports;
};
$coreReportOf = static fn (int $paymentId, string $providerId): ?string => array_values(array_filter(
    PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'],
    static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX) && $r['id'] === $providerId,
))[0]['reportId'] ?? null;
$refundRows = static fn (int $orderId): array => array_map(
    static fn (array $r): array => [$r['amount'], $r['transaction_status'], $r['transaction_id']],
    $db->setQuery("SELECT amount, transaction_status, transaction_id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund' ORDER BY id")->loadAssocList() ?: [],
);
$editedAmounts = static function (int $rowId) use ($db, $p): array {
    $amounts = [];

    foreach ($db->setQuery("SELECT context FROM `{$p}alfa_order_activity_log` WHERE entity_id = {$rowId} AND event = 'payment.edited' ORDER BY id")->loadColumn() ?: [] as $context) {
        $diff = json_decode((string) $context, true);

        if (\is_array($diff['amount'] ?? null)) {
            $amounts[] = array_map(static fn ($v): string => number_format((float) $v, 2, '.', ''), array_values($diff['amount']));
        }
    }

    return $amounts;
};

// [RQ13] (gap 1) several provider refunds the books refuse under one reservation.
echo "\n[RQ13] several refused provider refunds under one reservation: one report each, each recorded on its own\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $coreReports, $coreReportOf, $reservedOf, $poolOf, $db, $p, $lostDispute, $wonDispute): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    // The bank took 95.00 back meanwhile: the books have 5.00 left and refuse each provider refund that follows.
    $chargeback = $lostDispute(paymentId: $pay2, amount: $money('95.00'), reference: 'cb-rq13-' . $run);
    $outcomes = [];

    foreach (['p1' => '10.00', 'p2' => '20.00', 'p3' => '30.00'] as $tag => $figure) {
        $outcomes[] = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money($figure), providerRefundId: 'rq13-' . $tag . '-' . $run)['outcome'];
    }

    $again = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('10.00'), providerRefundId: 'rq13-p1-' . $run)['outcome'];
    $listed = $coreReports($pay2);
    $whileOpen = [$reservedOf($order2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $poolOf($order2)];
    // The dispute is won: the books can take what the provider moved.
    $wonDispute($chargeback);
    $steps = [];

    foreach (['p1', 'p2', 'p3'] as $tag) {
        $reportId = $coreReportOf($pay2, 'rq13-' . $tag . '-' . $run);
        $recorded = $reportId === null ? ['outcome' => 'not listed'] : PaymentLedger::recordReportedRefund($pay2, $reportId);
        $steps[] = [$recorded['outcome'], $reservedOf($order2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, \count($coreReports($pay2))];
    }

    $resend = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('10.00'), providerRefundId: 'rq13-p1-' . $run)['outcome'];
    $released = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status IN ('failed', 'cancelled')")->loadResult();
    $booked = (string) $db->setQuery("SELECT SUM(amount) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status = 'refunded'")->loadResult();

    return [$outcomes, $again, $listed, $whileOpen, $steps, $resend, $released, $booked, $poolOf($order2)];
});
$check(
    '[RQ13] 60.00 reserved, then a 95.00 chargeback: the provider settles 10.00, 20.00 and 30.00 under three ids and the books refuse each (UNRECONCILED; a retry of the first stays unreconciled, still one report): the core lists ONE report per provider refund (each id, each figure), 60.00 stays reserved and the block holds; the chargeback reversed, each report is recorded on its own: after each the others stay reserved and listed and the block holds until the last; the books record exactly 60.00 under the three ids, nothing is released, a resend is a duplicate',
    $R,
    [
        [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED],
        PaymentLedger::OUTCOME_UNRECONCILED,
        [['rq13-p1-' . $run, 1000], ['rq13-p2-' . $run, 2000], ['rq13-p3-' . $run, 3000]],
        [6000, true, 0],
        [[PaymentLedger::OUTCOME_OK, 5000, true, 2], [PaymentLedger::OUTCOME_OK, 3000, true, 1], [PaymentLedger::OUTCOME_OK, 0, false, 0]],
        PaymentLedger::OUTCOME_DUPLICATE,
        0,
        '60.00000000',
        4000,
    ],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $coreReports, $coreReportOf, $reservedOf, $rowOf, $lostDispute, $wonDispute): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $chargeback = $lostDispute(paymentId: $pay2, amount: $money('95.00'), reference: 'cb-rq13b-' . $run);
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('10.00'), providerRefundId: 'rq13b-p1-' . $run);
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: 'rq13b-p2-' . $run);
    // The gateway closes its decision with 30.00 unused, and one of the two refused refunds proves to be a duplicate.
    $closed = PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the decision is complete', options: ['status' => PaymentLedger::STATUS_CANCELLED]);
    $afterClose = [$reservedOf($order2), $coreReports($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, (string) $coreReportOf($pay2, 'rq13b-p2-' . $run), 'the provider shows this refund twice');
    $afterDismiss = [$reservedOf($order2), $coreReports($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
    $wonDispute($chargeback);
    $recorded = PaymentLedger::recordReportedRefund($pay2, (string) $coreReportOf($pay2, 'rq13b-p1-' . $run));

    return [$closed['outcome'], $afterClose, $dismissed['outcome'], $afterDismiss, $recorded['outcome'], $reservedOf($order2), PaymentLedger::refundStartRefusal(orderId: $order2)];
});
$check(
    '[RQ13] the gateway releases what its reservation still holds (30.00 unused) while two refused refunds are open: they stay reserved (30.00) and listed and the block holds; one resolved as a duplicate releases only its own 20.00; the other is recorded once the books have room; then nothing is reserved and the block ends',
    $R,
    ['released', [3000, [['rq13b-p1-' . $run, 1000], ['rq13b-p2-' . $run, 2000]], true], PaymentLedger::OUTCOME_RECORDED, [1000, [['rq13b-p1-' . $run, 1000]], true], PaymentLedger::OUTCOME_OK, 0, null],
);

// [RQ14] (gap 2) a reservation carries at most one provider refund id.
echo "\n[RQ14] a different provider refund under a reservation that holds one: every figure and id kept, nothing counted twice\n";

$R = $isolated(static function () use ($pay2, $order2, $money, $run, $stub, $rowOf, $status, $reservedOf, $poolOf, $refundRows, $db): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $id = $r['reservation'];
    $a = PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 'rq14-a-' . $run);
    $b = PaymentLedger::settleRefund(reservationId: $id, amount: $money('15.00'), providerRefundId: 'rq14-b-' . $run);
    $row = $rowOf($id);
    $afterB = [$row['amount'], $row['transaction_id'], $row['transaction_status'], $reservedOf($order2), $poolOf($order2)];
    $c = PaymentLedger::settleRefund(reservationId: $id, amount: $money('25.00'), providerRefundId: 'rq14-c-' . $run, options: ['final' => true]);
    $row = $rowOf($id);
    $afterC = [$row['amount'], $row['transaction_id'], $row['transaction_status'], $reservedOf($order2), $poolOf($order2), $status($pay2)];
    $repeat = PaymentLedger::settleRefund(reservationId: $id, amount: $money('15.00'), providerRefundId: 'rq14-b-' . $run)['outcome'];
    $settledA = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'rq14-a-' . $run);
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $order2);

    return [$a['outcome'], $b['outcome'], $b['refund_id'] !== $id, $afterB, $c['outcome'], $c['refund_id'] !== $id, $afterC, $repeat, $settledA['outcome'], $settledA['refund_id'] === $id, $refundRows($order2), $reservedOf($order2), $status($pay2)];
});
$check(
    '[RQ14] 60.00 reserved and held whole under A; B settles 15.00 (not final) and C 25.00 (final) under the same key: each is its own booked row, the reservation keeps A and its 60.00 (never lowered, never overwritten, never released by C\'s final): booked 40.00, reserved 60.00, 0.00 left, the payment completed; a resent B is a duplicate; A then settles at 60.00 on the reservation itself: 100.00 booked under A, B and C, nothing reserved, and the payment is refunded because the books say so',
    $R,
    [
        'reserved', PaymentLedger::OUTCOME_OK, true, ['60.00000000', 'rq14-a-' . $run, 'pending', 6000, 2500],
        PaymentLedger::OUTCOME_OK, true, ['60.00000000', 'rq14-a-' . $run, 'pending', 6000, 0, 'completed'],
        PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_OK, true,
        [['60.00000000', 'refunded', 'rq14-a-' . $run], ['15.00000000', 'refunded', 'rq14-b-' . $run], ['25.00000000', 'refunded', 'rq14-c-' . $run]],
        0, 'refunded',
    ],
);
$R = $isolated(static function () use ($pay2, $order2, $money, $run, $stub, $rowOf, $reservedOf, $refundRows): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $id = $r['reservation'];
    PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 'rq14d-a-' . $run);
    $b = PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 'rq14d-b-' . $run, amount: $money('10.00'));
    $released = PaymentLedger::releaseRefund(reservationId: $id, reason: 'the provider reports B failed', options: ['provider_refund_id' => 'rq14d-b-' . $run]);

    return [$b['outcome'], $b['refund_id'] !== $id, $released['outcome'], $rowOf($id)['transaction_status'], $rowOf($id)['transaction_id'], $refundRows($order2), $reservedOf($order2)];
});
$check(
    '[RQ14] held whole under A, the provider then holds B 10.00 under the same key: B is its own pending row (reserved beside A, never overwriting it: 70.00 reserved); the provider reports B failed: B\'s own row is released, A untouched (60.00 reserved)',
    $R,
    ['reserved', true, 'released', 'pending', 'rq14d-a-' . $run, [['60.00000000', 'pending', 'rq14d-a-' . $run], ['10.00000000', 'failed', 'rq14d-b-' . $run]], 6000],
);

// [RQ15] (owner, rulings 43-45) the provider's figure wins: above, below, beyond the ceiling; a hold grows.
echo "\n[RQ15] the provider's figure is booked or held as it is; the reserved amount stays in the audit\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $poolOf, $editedAmounts, $pendingRow): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    // Another reservation takes everything else the order has.
    $pendingRow($order2, 0, '60.00');
    $above = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('55.00'), providerRefundId: 'rq15-up-' . $run);
    $row = $rowOf($r['reservation']);

    return [$above['outcome'], $above['refund_id'] === $r['reservation'], [$row['amount'], $row['transaction_status'], $row['transaction_id']], $editedAmounts($r['reservation']), $poolOf($order2)];
});
$check(
    '[RQ15] above (not final): 40.00 reserved, the rest of the order reserved by another row; the provider settles 55.00: the reservation itself is booked at 55.00 in one write (never refused for being above, never truncated, never refused for any reservation), the reserved 40.00 kept in the audit (40.00 -> 55.00); 0.00 left',
    $R,
    [PaymentLedger::OUTCOME_OK, true, ['55.00000000', 'refunded', 'rq15-up-' . $run], [['40.00', '55.00']], 0],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $poolOf): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    $above = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('45.00'), providerRefundId: 'rq15-upf-' . $run, options: ['final' => true]);
    $s = $stub->reserve($pay2, $money('50.00'));
    $below = PaymentLedger::settleRefund(reservationId: $s['reservation'], amount: $money('30.00'), providerRefundId: 'rq15-down-' . $run, options: ['final' => true]);

    return [$above['outcome'], $rowOf($r['reservation'])['amount'], $below['outcome'], $rowOf($s['reservation'])['amount'], $rowOf($s['reservation'])['transaction_status'], $poolOf($order2)];
});
$check('[RQ15] above (final): 40.00 reserved, 45.00 booked on the reservation; below (final): 50.00 reserved, 30.00 booked and the 20.00 released (as before): 25.00 left', $R, [PaymentLedger::OUTCOME_OK, '45.00000000', PaymentLedger::OUTCOME_OK, '30.00000000', 'refunded', 2500]);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $coreReports): array {
    PaymentLedger::refundPayment($pay2, $money('50.00'), ['gateway_moved' => true, 'transaction_id' => 'rq15-earlier-' . $run]);
    $r = $stub->reserve($pay2, $money('40.00'));
    $beyond = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: 'rq15-beyond-' . $run);

    return [$beyond['outcome'], $rowOf($r['reservation'])['transaction_status'], $coreReports($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
});
$check('[RQ15] beyond the books: 50.00 booked earlier, 40.00 reserved, the provider settles 60.00 (the books hold 50.00 more): UNRECONCILED, never refused, never truncated: the core\'s report states 60.00 and starts are blocked', $R, [PaymentLedger::OUTCOME_UNRECONCILED, 'pending', [['rq15-beyond-' . $run, 6000]], true]);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $poolOf, $reservedOf, $editedAmounts, $attempt): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    $grown = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq15-hold-' . $run, amount: $money('55.00'));
    $row = $rowOf($r['reservation']);
    $first = [$grown['outcome'], $grown['refund_id'] === $r['reservation'], [$row['amount'], $row['transaction_status'], $row['transaction_id']], $editedAmounts($r['reservation']), $reservedOf($order2), $poolOf($order2)];
    $beyond = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq15-hold-' . $run, amount: $money('120.00'));
    $starts = [$attempt(static fn () => $stub->reserve($pay2, $money('1.00'))['outcome']), $attempt(static fn () => PaymentLedger::refundPayment($pay2, $money('1.00'), ['reason' => 'RQ15'])['outcome'])];

    return [$first, $beyond['outcome'], $rowOf($r['reservation'])['amount'], $reservedOf($order2), $poolOf($order2), $starts];
});
$check(
    '[RQ15] a hold grows: 40.00 reserved, the provider holds 55.00 under its id: the reservation becomes 55.00 pending (40.00 -> 55.00 in the audit; 45.00 left); then it holds 120.00 (beyond the ceiling): kept at 120.00, refundableNow() is 0.00 and every start is refused',
    $R,
    [
        ['reserved', true, ['55.00000000', 'pending', 'rq15-hold-' . $run], [['40.00', '55.00']], 5500, 4500],
        'reserved', '120.00000000', 12000, 0,
        [PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_NOT_REFUNDABLE],
    ],
);

// [RQ16] (owner, ruling 45) one figure for every refund form's maximum.
echo "\n[RQ16] refundFormMaximum(): min(refundableRemainder(payment), refundableNow(order))\n";

$R = $isolated(static function () use ($stub, $pay1A, $pay1B, $order1, $money, $pendingRow, $attempt): array {
    $pendingRow($order1, $pay1A, '20.00');
    $max = static fn (int $paymentId): int => PaymentLedger::refundFormMaximum($paymentId)->getMinorUnits();
    $first = [$max($pay1A), $max($pay1B), $stub->formMaximum($pay1B)->getMinorUnits()];
    $pendingRow($order1, 0, '40.00');
    $second = [$max($pay1A), $max($pay1B), $stub->formMaximum($pay1B)->getMinorUnits()];
    $mins = [
        min(PaymentLedger::refundableRemainder($pay1A)->getMinorUnits(), PaymentLedger::refundableNow(orderId: $order1)->getMinorUnits()),
        min(PaymentLedger::refundableRemainder($pay1B)->getMinorUnits(), PaymentLedger::refundableNow(orderId: $order1)->getMinorUnits()),
    ];
    $reserved = $stub->reserve($pay1B, null);

    return [$first, $second, $mins === [$second[0], $second[1]], $reserved['amount']?->getMinorUnits(), $max($pay1B), $attempt(static fn () => PaymentLedger::refundFormMaximum(0)->getMinorUnits())];
});
$check(
    '[RQ16] A 50.00 with its pending 20.00, B 50.00: the form maximum is A 30.00, B 50.00 (the gateway wrapper says the same); an order-level pending 40.00 more: A 30.00, B 40.00, each exactly min(refundableRemainder, refundableNow); no amount reserves that figure on B (40.00), after which B\'s maximum is 0.00; no payment: 0.00',
    $R,
    [[3000, 5000, 5000], [3000, 4000, 4000], true, 4000, 0, 0],
);

// [RQ17] (REVIEW-c9 A) the payment window's Delete never ends a reservation: only the way out does.
echo "\n[RQ17] a reservation or an unreconciled refund is never deleted\n";

$R = $isolated(static function () use ($unreconciled, $model, $pay2, $order2, $money, $rowOf, $poolOf, $db, $p): array {
    [$id, $outcome] = $unreconciled('del');
    $deleted = $model()->deleteOrderPayment($id, $order2);
    $byLedger = PaymentLedger::delete($id, $order2);
    $start = PaymentLedger::refundPayment($pay2, $money('50.00'), ['reason' => 'RQ17: the review\'s new start'])['outcome'];

    $paidOut = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();

    return [$outcome, $deleted, $byLedger, $rowOf($id)['transaction_status'] ?? 'gone', PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $poolOf($order2), $start, (float) $paidOut];
});
$check(
    '[RQ17] the review\'s scenario: 60.00 reserved, a 50.00 chargeback, the provider settles 60.00 (UNRECONCILED); the payment window\'s Delete and PaymentLedger::delete() are refused, the row stays pending, the block holds (0.00 left) and a new 50.00 start is blocked: 110.00 of 100.00 cannot happen',
    $R,
    [PaymentLedger::OUTCOME_UNRECONCILED, false, false, 'pending', true, 0, PaymentLedger::OUTCOME_BLOCKED, 0.0],
);
$R = $isolated(static function () use ($stub, $model, $pay2, $order2, $money, $run, $rowOf, $pendingRow, $form): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $inFlight = $model()->deleteOrderPayment($r['reservation'], $order2);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: 'rq17-late-' . $run, options: ['final' => true]);
    $typed = $pendingRow($order2, $pay2, '20.00');
    $typedDeleted = $model()->deleteOrderPayment($typed, $order2);
    $failed = $form(['id' => $typed, 'id_order' => $order2, 'transaction_status' => 'failed']);
    $failedDeleted = $model()->deleteOrderPayment($typed, $order2);

    return [$inFlight, $settled['outcome'], $typedDeleted, $failed['saved'], $failedDeleted, $rowOf($typed)];
});
$check('[RQ17] an in-flight gateway reservation is not deleted (its later settle is booked); a pending refund typed by staff is not deleted while it reserves; once failed (audited) it may be deleted', $R, [false, PaymentLedger::OUTCOME_OK, false, true, true, null]);

// [RQ18] (REVIEW-c9 C) a settle or hold with no provider id is idempotent: it is the request's one provider refund.
echo "\n[RQ18] a provider that names no refund: a resent notice never books twice\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $rowOf, $poolOf, $reservedOf, $db, $p): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    $first = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: null);
    $again = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: null);
    $settled = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status = 'refunded'")->loadResult();
    $row = $rowOf($r['reservation']);

    return [$first['outcome'], $first['refund_id'] === $r['reservation'], $again['outcome'], [$row['amount'], $row['transaction_status']], $settled, $reservedOf($order2), $poolOf($order2)];
});
$check('[RQ18] 50.00 reserved; the provider settles 20.00 with no refund id: the reservation itself is booked at 20.00 (the request\'s one refund; 30.00 released); the same notice again is a duplicate: one booked row, nothing reserved, 80.00 left', $R, [PaymentLedger::OUTCOME_OK, true, PaymentLedger::OUTCOME_DUPLICATE, ['20.00000000', 'refunded'], 1, 0, 8000]);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $rowOf, $reservedOf, $db, $p): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    $first = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: null, amount: $money('20.00'));
    $again = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: null, amount: $money('20.00'));
    $pending = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status IN ('pending', 'authorized')")->loadResult();

    return [$first['outcome'], $first['refund_id'] === $r['reservation'], $again['outcome'], $rowOf($r['reservation'])['amount'], $pending, $reservedOf($order2)];
});
$check('[RQ18] 50.00 reserved; the provider holds 20.00 with no refund id: the reservation itself holds 20.00 (30.00 released); the same notice again writes nothing: one pending row, 20.00 reserved', $R, ['reserved', true, PaymentLedger::OUTCOME_DUPLICATE, '20.00000000', 1, 2000]);

// [RQ19] (REVIEW-c9 D) a part under the reservation's own provider id is the whole.
echo "\n[RQ19] a settle under the id the reservation already carries\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $poolOf): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq19-' . $run);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('45.00'), providerRefundId: 'rq19-' . $run);
    $row = $rowOf($r['reservation']);

    return [$settled['outcome'], $settled['refund_id'] === $r['reservation'], [$row['amount'], $row['transaction_status']], $poolOf($order2)];
});
$check('[RQ19] 50.00 held under P; the provider settles 45.00 under P (not final): the reservation itself is booked at 45.00 (never "try again" forever); 55.00 left', $R, [PaymentLedger::OUTCOME_OK, true, ['45.00000000', 'refunded'], 5500]);

// [RQ20] (REVIEW-c9 E) decision (d) whole: staff never re-reference or re-amount a gateway's refund request.
echo "\n[RQ20] a refund request a gateway sent: staff may only fail or cancel it\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $form, $rowOf, $poolOf): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $id = $r['reservation'];
    $told = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_REQUEST_FIXED', $id), ENT_QUOTES, 'UTF-8');
    $reference = PaymentLedger::update($id, ['id_order' => $order2, 'transaction_id' => 'typed-by-staff'], staff: true); // p262 r8 (class B): the staff path
    $lowered = PaymentLedger::update($id, ['id_order' => $order2, 'amount' => '10.00'], staff: true); // p262 r8 (class B): the staff path
    $formLower = $form(['id' => $id, 'id_order' => $order2, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '10.00']);
    $formReference = $form(['id' => $id, 'id_order' => $order2, 'transaction_id' => 'typed-by-staff']);
    $row = $rowOf($id);
    $kept = [$row['amount'], $row['transaction_id'] === PaymentLedger::REPORT_REQUEST_PREFIX . $r['key'], $poolOf($order2)];
    $failed = $form(['id' => $id, 'id_order' => $order2, 'transaction_status' => 'failed']);

    return [$reference, $lowered, $formLower['saved'], $formLower['messages'] === [$told], $formReference['saved'], $kept, $failed['saved'], $poolOf($order2)];
});
$check('[RQ20] a 60.00 request in flight: a staff update() of its reference or its amount is refused, and so is the payment form (its sentence); it keeps 60.00 and its key (40.00 left); staff may still fail it (the orphan release): 100.00 left', $R, [false, false, false, true, false, ['60.00000000', true, 4000], true, 10000]);

// [RQ21] (REVIEW-c9 H) a gateway acts only on its own payments' reservations.
echo "\n[RQ21] another plugin's payment is refused\n";

$R = $isolated(static function () use ($stub, $pay1A, $order1, $money, $run, $rowOf): array {
    $reserve = $stub->reserve($pay1A, $money('10.00'));
    $core = PaymentLedger::reserveRefund(paymentId: $pay1A, amount: $money('10.00'));
    $id = (int) $core['reservation'];
    $answers = [
        $stub->settle($id, $money('10.00'), 'rq21-' . $run)['outcome'],
        $stub->hold($id, 'rq21-' . $run)['outcome'],
        $stub->release($id, 'not mine')['outcome'],
    ];

    return [$reserve['outcome'], $core['outcome'], $answers, $rowOf($id)['transaction_status']];
});
// p262 round 6 (main's H rule): money the stub's provider moved or holds on a payment not its own is kept for staff
// (UNRECONCILED, its own row, blocking), never refused; a reservation and a release (nothing moved) stay refused.
$check('[RQ21] the stub gateway asks to reserve on a Standard payment: OUTCOME_REFUSED; a reservation the core made on that payment: the stub\'s settle and hold are kept for staff (UNRECONCILED), its release is refused, the row stays pending', $R, [PaymentLedger::OUTCOME_REFUSED, 'reserved', [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_REFUSED], 'pending']);
// Round 3 (REVIEW-c9 H residual): the ledger's refund verb through the plugin's wrapper is held to the same rule, on
// every lane: money moved with no reference, under a reservation's reference, and under a request key.
$R = $isolated(static function () use ($stub, $pay1A, $pay2, $order1, $money, $run, $rowOf, $refundsOf): array {
    $core = PaymentLedger::reserveRefund(paymentId: $pay1A, amount: $money('10.00'));
    PaymentLedger::holdRefund(reservationId: (int) $core['reservation'], providerRefundId: 'rq21-ref-' . $run);
    $other = PaymentLedger::reserveRefund(paymentId: $pay1A, amount: $money('5.00'));
    $answers = [
        $stub->moved($pay1A, $money('10.00'), ['gateway_moved' => true, 'transaction_id' => 'rq21-m-' . $run])['outcome'],
        $stub->moved($pay1A, $money('10.00'), ['gateway_moved' => true, 'transaction_id' => 'rq21-ref-' . $run])['outcome'],
        $stub->moved($pay1A, $money('5.00'), ['gateway_moved' => true, 'request_key' => (string) $other['key']])['outcome'],
        $stub->moved($pay1A, $money('1.00'), ['reason' => 'RQ21: a start'])['outcome'],
    ];
    $own = $stub->moved($pay2, $money('3.00'), ['gateway_moved' => true, 'transaction_id' => 'rq21-own-' . $run])['outcome'];
    // Round 6: each kept word is listed as the core's report (the held reservation under the id among them).
    $kept = \count(array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($pay1A)['refunds'], static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX)));

    return [$answers, [$rowOf((int) $core['reservation'])['transaction_status'], $rowOf((int) $other['reservation'])['transaction_status']], \count($refundsOf($order1)), $own, $kept];
});
// p262 round 6 (main's H rule): the three gateway_moved lanes are kept for staff (two rows of their own, the held
// reservation that carries the id marked), only the start is refused.
$check('[RQ21] (round 3, H; round 6) the stub\'s refundPayment() on a Standard payment: money moved is kept for staff on every lane (no reference, a reservation\'s reference, a request key: UNRECONCILED, each listed as the core\'s report), a start is refused; nothing booked, both reservations stay pending; on its own payment it books', $R, [[PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_REFUSED], ['pending', 'pending'], 4, PaymentLedger::OUTCOME_OK, 3]);

// [RQ22] (REVIEW-c9 I, J) the contract texts say what the code does.
echo "\n[RQ22] contract texts\n";

$source = static fn (string $path): string => (string) @file_get_contents($path);
$ledgerText = $source(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/PaymentLedger.php');
$pluginText = $source(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Plugin/PaymentsPlugin.php');
$standardText = $source(JPATH_PLUGINS . '/alfa-payments/standard/src/Extension/Standard.php');
$check(
    '[RQ22] no retired flow is taught: no "PREFLIGHT ONLY" refund recipe, no "resolve the row in the payment form" for an unreconciled refund, no "send the provider\'s full refund"; the Standard plugin teaches the reservation flow; a plugin MUST NOT keep listing a refund it passed to settleRefund() with no provider id',
    [
        [$ledgerText !== '', $pluginText !== '', $standardText !== ''],
        [str_contains($ledgerText, 'PREFLIGHT ONLY'), str_contains($ledgerText, 'resolve the row in the payment form'), str_contains($ledgerText, 'documented PaymentsPlugin::refundableNow() preflight')],
        str_contains($pluginText, "send the provider's full refund"),
        [str_contains($standardText, 'refund at the gateway FIRST'), str_contains($standardText, 'reserveRefund')],
        str_contains($pluginText, 'must not keep listing'),
        // Round 3 (REVIEW-c9 I): no compensation is left in the ledger's refund verb.
        str_contains($pluginText, 'its compensation'),
    ],
    [[true, true, true], [false, false, false], false, [false, true], true, false],
);


// [RQ23] (lane A, 16 October) an order is never deleted while a refund of it is not settled.
echo "\n[RQ23] an order with a reservation or an unreconciled refund is not deleted\n";

$deleteOrder = static function (int $orderId) use ($app, $model, $superId): array {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User($superId));

    try {
        $m = $model();
        $pks = [$orderId];
        $done = $m->delete($pks);
        $error = (string) $m->getError();
    } catch (\Throwable $e) {
        $done = \get_class($e) . ': ' . $e->getMessage();
        $error = '';
    } finally {
        $app->loadIdentity(new User(0));
    }

    return [$done, $error];
};
$orderExists = static fn (int $id): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$id}")->loadResult() === 1;
$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $deleteOrder, $orderExists, $pendingRow, $run): array {
    $order = $makeOrder('DEL1', 100.0);
    $pay = $payStub($order, 'DEL1', 100.0);
    $r = $stub->reserve($pay, $money('60.00'));
    [$refused, $said] = $deleteOrder($order);
    $sentence = (string) PaymentLedger::orderDeleteRefusal(orderId: $order);
    $first = [$refused, $said === $sentence, str_contains($said, '#' . $r['reservation']), $orderExists($order)];
    $typedOrder = $makeOrder('DEL2', 100.0);
    $payStub($typedOrder, 'DEL2', 100.0);
    $pendingRow($typedOrder, 0, '20.00');
    [$typedRefused] = $deleteOrder($typedOrder);
    PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the provider declined it');
    [$afterRelease] = $deleteOrder($order);
    $settledOrder = $makeOrder('DEL3', 100.0);
    $settledPay = $payStub($settledOrder, 'DEL3', 100.0);
    PaymentLedger::refundPayment($settledPay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'del3-' . $run]);
    [$settledDeleted] = $deleteOrder($settledOrder);

    return [$first, [$typedRefused, $orderExists($typedOrder)], [$afterRelease, $orderExists($order)], [$settledDeleted, $orderExists($settledOrder)]];
});
$check(
    '[RQ23] an order with a gateway\'s refund request in flight is not deleted (the model, as the admin list, the edit screen and the REST API use it): the sentence names the reservation; nor one with a typed refund not settled; once the request is released the order is deleted, and an order whose refund is settled is deleted (the existing rules allow both)',
    $R,
    [[false, true, true, true], [false, true], [true, false], [true, false]],
);
$R = $isolated(static function () use ($unreconciled, $order2, $deleteOrder, $orderExists): array {
    [$id, $outcome] = $unreconciled('odel');
    [$refused, $said] = $deleteOrder($order2);

    return [$outcome, $refused, str_contains($said, '#' . $id), $orderExists($order2)];
});
$check('[RQ23] an order with an unreconciled refund (the provider moved money the books do not hold) is not deleted: the sentence names it', $R, [PaymentLedger::OUTCOME_UNRECONCILED, false, true, true]);

// [RQ24] (lane A, 16 October) what a split-off row carries: the provider's refund id; the reservation keeps the key.
echo "\n[RQ24] a row split off a reservation\n";

$R = $isolated(static function () use ($stub, $pay2, $money, $run): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    $part = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: 'rq24-' . $run);
    $child = PaymentLedger::refundReservation($part['refund_id']);
    $parent = PaymentLedger::refundReservation($r['reservation']);

    return [$part['refund_id'] !== $r['reservation'], [\array_key_exists('key', $child) ? $child['key'] : 'x', $child['providerRefundId'] ?? null], [$parent['key'] === $r['key'], $parent['providerRefundId']]];
});
$check('[RQ24] a part settled under its own provider id is split off: its row carries the provider\'s refund id (refundReservation(): no key), the reservation keeps the request\'s key; the gateway knows the split row by the answer\'s refund_id or by the provider id', $R, [true, [null, 'rq24-' . $run], [true, null]]);


// [RQ25] (lane B, 16 October; payments rulings 43/44) money a provider moved under a request beyond what was decided.
echo "\n[RQ25] a provider refund beyond the decision: booked or kept and blocking, surfaced to staff once\n";

$beyondTold = static fn (int $orderId): array => [
    (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = 'payment.refund_beyond_decision'")->loadResult(),
    \count(array_filter(
        array_merge([], ...array_map(
            static fn ($paymentId): array => \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::keys('payments.refund.beyond.' . (int) $paymentId . '.'),
            $db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'payment'")->loadColumn() ?: [],
        )),
        static fn (string $key): bool => (\JournalNotices::row($db, $key)['severity'] ?? '') === 'danger',
    )),
];
$unreconciledNotes = static fn (int $paymentId): int => \JournalNotices::row($db, 'payments.refund.unreconciled.' . $paymentId) !== null ? 1 : 0;
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $beyondTold, $poolOf, $db, $p): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: 'rq25-a1-' . $run, options: ['final' => true]);
    $further = PaymentLedger::refundPayment($pay2, $money('15.00'), ['gateway_moved' => true, 'transaction_id' => 'rq25-a2-' . $run, 'request_key' => $r['key']]);
    $told = $beyondTold($order2);
    $again = PaymentLedger::refundPayment($pay2, $money('15.00'), ['gateway_moved' => true, 'transaction_id' => 'rq25-a2-' . $run, 'request_key' => $r['key']]);
    $afterAgain = $beyondTold($order2);
    $idless = PaymentLedger::refundPayment($pay2, $money('5.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $idlessAgain = PaymentLedger::refundPayment($pay2, $money('5.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);

    $title = (string) (\JournalNotices::row($db, 'payments.refund.beyond.' . $pay2 . '.' . (int) $further['refund_id'])['title'] ?? '');

    return [$further['outcome'], $told, $again['outcome'], $afterAgain, [$idless['outcome'], $idlessAgain['outcome'], $idlessAgain['refund_id'] === $idless['refund_id']], $beyondTold($order2), $poolOf($order2), $title === NotificationText::snapshot(NotificationText::of('COM_ALFA_NOTIFY_REFUND_BEYOND_TITLE', $pay2))];
});
$check(
    '[RQ25] after a used-up reservation (40.00 settled), the provider refunds 15.00 more under the same key: booked (the books hold it) and surfaced once (one timeline entry, one danger notification); the same report again is a duplicate and tells nobody again; an id-less 5.00 more under the key: booked and surfaced, its resend a duplicate of the same row; 40.00 left',
    $R,
    [PaymentLedger::OUTCOME_OK, [1, 1], PaymentLedger::OUTCOME_DUPLICATE, [1, 1], [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, true], [2, 2], 4000, true],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $beyondTold): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the provider declined it');
    $further = PaymentLedger::refundPayment($pay2, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => 'rq25-b-' . $run, 'request_key' => $r['key']]);
    $open = $stub->reserve($pay2, $money('40.00'));
    $covered = PaymentLedger::refundPayment($pay2, $money('25.00'), ['gateway_moved' => true, 'transaction_id' => 'rq25-d-' . $run, 'request_key' => $open['key']]);

    return [$further['outcome'], $beyondTold($order2), $covered['outcome'], $covered['refund_id'] !== $open['reservation'], PaymentLedger::refundReservation($open['reservation'])['amount']->getMinorUnits(), $beyondTold($order2)];
});
$check('[RQ25] after a released reservation, the provider refunds 20.00 under its key: booked and surfaced once; under the key of a reservation still open, 25.00 is that reservation\'s settle (split off; 15.00 still reserved), nothing surfaced', $R, [PaymentLedger::OUTCOME_OK, [1, 1], PaymentLedger::OUTCOME_OK, true, 1500, [1, 1]]);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $beyondTold, $unreconciledNotes, $coreReports, $rowOf, $lostDispute): array {
    $lostDispute(paymentId: $pay2, amount: $money('70.00'), reference: 'cb-rq25-' . $run);
    $r = $stub->reserve($pay2, $money('30.00'));
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('30.00'), providerRefundId: 'rq25-c1-' . $run, options: ['final' => true]);
    $further = PaymentLedger::refundPayment($pay2, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => 'rq25-c2-' . $run, 'request_key' => $r['key']]);
    $kept = $rowOf((int) $further['refund_id']);
    $state = [$coreReports($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $beyondTold($order2), $unreconciledNotes($pay2)];
    $retry = PaymentLedger::refundPayment($pay2, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => 'rq25-c2-' . $run, 'request_key' => $r['key']]);

    return [$further['outcome'], [$kept['amount'] ?? null, $kept['transaction_status'] ?? null, $kept['transaction_id'] ?? null], $state, [$retry['outcome'], $retry['refund_id'] === $further['refund_id']], $beyondTold($order2), $unreconciledNotes($pay2)];
});
$check(
    '[RQ25] the books refuse it (a 70.00 chargeback, 30.00 reserved and settled, then 20.00 more under the key): UNRECONCILED, kept on its own pending row (20.00, the provider\'s id), listed as the core\'s report, the order blocked, surfaced once (one timeline entry, one danger notification "beyond the staff decision", no second notification); the retry answers the same row and tells nobody again',
    $R,
    [
        PaymentLedger::OUTCOME_UNRECONCILED, ['20.00000000', 'pending', 'rq25-c2-' . $run],
        [[['rq25-c2-' . $run, 2000]], true, [1, 1], 0],
        [PaymentLedger::OUTCOME_UNRECONCILED, true], [1, 1], 0,
    ],
);

// [RQ26] (lane B, 16 October) behaviours the payments lanes rely on, each pinned.
echo "\n[RQ26] confirmations for the payments lanes\n";

$R = array_map(static fn (string $byHand) => $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $status, $byHand): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    $set = PaymentLedger::update($pay2, ['id_order' => $order2, 'transaction_status' => $byHand]);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: 'rq26-1-' . $byHand . '-' . $run, options: ['final' => true]);

    return [$byHand, $set, $settled['outcome'], $status($r['reservation']), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
}), ['pending', 'cancelled']);
$check('[RQ26] (1) the payment set pending, or cancelled, by hand during the provider call: the settle answers UNRECONCILED (the order\'s books no longer hold that payment\'s money), the reservation stays pending under the provider\'s id and the order holds the refund block', $R, [['pending', true, PaymentLedger::OUTCOME_UNRECONCILED, 'pending', true], ['cancelled', true, PaymentLedger::OUTCOME_UNRECONCILED, 'pending', true]]);
$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $deleteOrder, $orderExists): array {
    $order = $makeOrder('DEL4', 100.0);
    $pay = $payStub($order, 'DEL4', 100.0);
    $r = $stub->reserve($pay, $money('30.00'));
    P262StubGateway::$deleteAsked = 0;
    [$refused] = $deleteOrder($order);
    $askedWhileRefused = P262StubGateway::$deleteAsked;
    PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the provider declined it');
    [$deleted] = $deleteOrder($order);
    $method = new \ReflectionMethod(PaymentLedger::class, 'orderDeleteRefusal');

    return [$refused, $askedWhileRefused, $deleted, P262StubGateway::$deleteAsked > 0, $orderExists($order), $method->isPublic() && $method->isStatic()];
});
$check('[RQ26] (2) an order with a reservation is refused before any payment plugin is asked (the stub gateway was asked nothing); released, it is deleted and the plugin is asked; PaymentLedger::orderDeleteRefusal() is public static', $R, [false, 0, true, true, false, true]);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $refundRows): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq26-3a-' . $run);
    $b = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq26-3b-' . $run, amount: $money('10.00'), options: ['final' => true]);
    $c = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('5.00'), providerRefundId: 'rq26-3c-' . $run, options: ['final' => false]);

    return [$b['refund_id'] !== $r['reservation'], $c['refund_id'] !== $r['reservation'], $refundRows($order2)];
});
$check('[RQ26] (3) one reservation carries one provider id, whatever \'final\' says: held under A, a hold of B with final true and a settle of C with final false each go on their own row; the reservation keeps A and its 60.00', $R, [true, true, [['60.00000000', 'pending', 'rq26-3a-' . $run], ['10.00000000', 'pending', 'rq26-3b-' . $run], ['5.00000000', 'refunded', 'rq26-3c-' . $run]]]);
$R = $isolated(static function () use ($stub, $pay2, $money, $run, $db, $p): array {
    $response = static fn (int $id): string => (string) $db->setQuery("SELECT gateway_response FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
    $r = $stub->reserve($pay2, $money('50.00'));
    $part = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: 'rq26-4a-' . $run, options: ['gateway_response' => '{"part":20}']);
    $whole = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('35.00'), providerRefundId: 'rq26-4b-' . $run, options: ['final' => true, 'gateway_response' => '{"asked":30,"booked":35}']);
    $s = $stub->reserve($pay2, $money('10.00'));
    PaymentLedger::holdRefund(reservationId: $s['reservation'], providerRefundId: 'rq26-4c-' . $run);
    $beside = PaymentLedger::settleRefund(reservationId: $s['reservation'], amount: $money('5.00'), providerRefundId: 'rq26-4d-' . $run, options: ['gateway_response' => '{"beside":5}']);

    return [$response((int) $part['refund_id']), $response((int) $whole['refund_id']), $response((int) $beside['refund_id'])];
});
$check('[RQ26] (4) settleRefund() stores the gateway_response it is given on the row it books: a part split off, the whole (asked 30.00, booked 35.00, the audit of asked and booked), a refund booked beside a reservation', $R, ['{"part":20}', '{"asked":30,"booked":35}', '{"beside":5}']);
$R = $isolated(static function () use ($unreconciled, $reportOf, $pay2, $order2, $money, $run, $rowOf, $coreReports, $coreReportOf, $db, $p, $wonDispute): array {
    [$id, $outcome, $chargeback] = $unreconciled('sr');
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, $reportOf($id), 'staff found no such refund at the provider');
    $afterDismiss = [$rowOf($id)['transaction_status'], PaymentLedger::refundStartRefusal(orderId: $order2)];
    $late = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-sr-' . $run, options: ['final' => true]);
    $new = (int) $late['refund_id'];
    $state = [$new !== $id, $rowOf($new) === null ? null : [$rowOf($new)['amount'], $rowOf($new)['transaction_status']], $coreReports($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
    $wonDispute($chargeback);
    $retries = [
        PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-sr-' . $run, options: ['final' => true]),
        PaymentLedger::refundPayment($pay2, $money('60.00'), ['gateway_moved' => true, 'transaction_id' => 'moved-sr-' . $run]),
    ];
    $rows = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund'")->loadResult();
    $recorded = PaymentLedger::recordReportedRefund($pay2, (string) $coreReportOf($pay2, 'moved-sr-' . $run));

    return [
        $outcome, $dismissed['outcome'], $afterDismiss, $late['outcome'], $state,
        array_map(static fn (array $a): array => [$a['outcome'], $a['refund_id'] === $new], $retries), $rows,
        [$recorded['outcome'], $recorded['refund_id'] === $new, $rowOf($new)['transaction_status']],
        PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-sr-' . $run)['outcome'],
    ];
});
$check(
    '[RQ26] (5) staff resolved an unreconciled refund as a duplicate or invalid report (the reservation cancelled, the block ended); the provider\'s settle of it then arrives: it is not booked over that resolution, it comes back on a new pending row (60.00) whose report holds the block, so staff decide again; the gateway\'s retries (settleRefund(), refundPayment() with gateway_moved) answer UNRECONCILED on that row and write nothing, even once the books have room; staff Record this refund books it; a later resend is a duplicate',
    $R,
    [
        PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_RECORDED, ['cancelled', null], PaymentLedger::OUTCOME_UNRECONCILED,
        [true, ['60.00000000', 'pending'], [['moved-sr-' . $run, 6000]], true],
        [[PaymentLedger::OUTCOME_UNRECONCILED, true], [PaymentLedger::OUTCOME_UNRECONCILED, true]], 2,
        [PaymentLedger::OUTCOME_OK, true, 'refunded'],
        PaymentLedger::OUTCOME_DUPLICATE,
    ],
);

// (lane A rev 9) a refund made in the provider's portal (no key) is booked as before: no beyond-decision event, the
// timeline records the booking.
$R = $isolated(static function () use ($pay2, $order2, $money, $run, $beyondTold, $db, $p): array {
    $portal = PaymentLedger::refundPayment($pay2, $money('12.00'), ['gateway_moved' => true, 'transaction_id' => 'rq26-portal-' . $run]);
    $logged = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order2} AND event = 'payment.refunded' AND entity_id = " . (int) $portal['refund_id'])->loadResult();

    return [$portal['outcome'], $beyondTold($order2), $logged];
});
$check('[RQ26] (lane A rev 9) a refund made in the provider\'s portal, booked with refundPayment(gateway_moved) and no request_key: booked as before, no beyond-decision event and no notification; the order timeline records the booking (payment.refunded)', $R, [PaymentLedger::OUTCOME_OK, [0, 0], 1]);

// [RQ27] (lane B, 16 October) staff are told once that a gateway lists a refund its provider made that the books do
// not hold; the notice is archived when the report is resolved.
echo "\n[RQ27] a settled provider refund not in the books: one timeline entry, one notification, archived on resolution\n";

$R = $isolated(static function () use ($pay2, $order2, $money, $run, $reported, $entry, $db, $p): array {
    $key = static fn (string $reportId): string => 'payments.unbooked.' . $pay2 . '.' . substr(hash('sha256', $reportId), 0, 40);
    $notice = static fn (string $reportId): ?array => \JournalNotices::row($db, $key($reportId));
    $events = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order2} AND event = 'payment.refund_unbooked_reported'")->loadResult();
    $exact = 'refund:rq27-' . $run;
    $other = 'refund:rq27x-' . $run;
    $reported([$pay2 => [
        $entry($exact, 'rq27-' . $run, $money('10.00'), '10.00', '2026-10-16 08:00', 'settled'),
        $entry($other, 'rq27x-' . $run, null, '12.00', '2026-10-16 08:05', 'settled'),
    ]]);
    $blocked = PaymentLedger::refundStartRefusal(orderId: $order2) !== null;
    $first = [$events(), $notice($exact) === null ? null : [$notice($exact)['severity'], (string) $notice($exact)['title'] === NotificationText::snapshot(NotificationText::of('COM_ALFA_NOTIFY_REFUND_UNBOOKED_TITLE', $pay2)), $notice($exact)['dismissed']], $notice($other) !== null];
    PaymentLedger::refundStartRefusal(orderId: $order2);
    PaymentLedger::unbookedProviderRefundsOfPayment($pay2);
    $relisted = [$events(), \JournalNotices::count($db, 'payments.unbooked.' . $pay2 . '.')];
    $recorded = PaymentLedger::recordReportedRefund($pay2, $exact);
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, $other, 'the provider shows this refund twice');
    $reported([]);

    return [$blocked, $first, $relisted, [$recorded['outcome'], $notice($exact)['dismissed'] !== null], [$dismissed['outcome'], $notice($other)['dismissed'] !== null], $events()];
});
$check(
    '[RQ27] the gateway lists two settled refunds the books do not hold (one with an exact amount, one in another currency with none): the order is blocked; core raises one timeline entry and one danger notification for each ("a refund the provider made is not in the books"); listed again, nothing new is raised; recorded, and resolved as a duplicate, each notification is archived; no further timeline entry',
    $R,
    [true, [2, ['danger', true, null], true], [2, 2], [PaymentLedger::OUTCOME_OK, true], [PaymentLedger::OUTCOME_RECORDED, true], 2],
);

// ROUND 3 (19 October, REVIEW-c9 second pass L-X and the owner's rules S and X): each arm red on the round's base
// (p262/stage-r2) for the reason it names, green after.

// The core's own reports of a payment with their status, as [provider id, amount in minor units, status].
$coreReportsWithStatus = static fn (int $paymentId): array => array_map(
    static fn (array $r): array => [$r['id'], $r['amount']?->getMinorUnits(), $r['status']],
    array_values(array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'], static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX))),
);
$beyondConst = \defined(PaymentLedger::class . '::REFUND_BEYOND_PREFIX') ? (string) \constant(PaymentLedger::class . '::REFUND_BEYOND_PREFIX') : 'beyond:';

// [RQ28] (L) lowering a reservation is never judged as if its rest were settled.
echo "\n[RQ28] a part split off a reservation, and a lower figure held, after the books shrank (L)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $poolOf, $reservedOf, $db, $p, $lostDispute): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $lostDispute(paymentId: $pay2, amount: $money('50.00'), reference: 'cb-rq28-' . $run);
    $part = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('30.00'), providerRefundId: 'rq28-p-' . $run);
    $again = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('30.00'), providerRefundId: 'rq28-p-' . $run);
    $row = $rowOf($r['reservation']);
    $mid = [$row['amount'], $row['transaction_status'], $reservedOf($order2), $poolOf($order2)];
    $closed = PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the provider closed the request: the rest is not refunded', options: ['status' => PaymentLedger::STATUS_CANCELLED]);
    $left = $poolOf($order2);
    $tooMuch = PaymentLedger::refundPayment($pay2, $money('50.00'), ['reason' => 'RQ28: a new start'])['outcome'];
    $fits = PaymentLedger::refundPayment($pay2, $money('20.00'), ['reason' => 'RQ28: what is left'])['outcome'];
    $out = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND ((payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')) OR payment_type = 'chargeback')")->loadResult();

    return [$part['outcome'], $part['refund_id'] !== $r['reservation'], $again['outcome'], $mid, $closed['outcome'], $left, $tooMuch, $fits, $out];
});
$check(
    '[RQ28] [RQ13]\'s fixture with a 50.00 chargeback (the books hold 50.00): 60.00 reserved, the provider settles a part of 30.00 (it fits, part + rest do not): the part is booked on its own row and the reservation keeps 30.00 (a resend is a duplicate; 0.00 left); the provider closes the request: 20.00 left, a new start of 50.00 is refused and one of 20.00 booked: 100.00 out of 100.00 (chargeback included), never 130.00',
    $R,
    [PaymentLedger::OUTCOME_OK, true, PaymentLedger::OUTCOME_DUPLICATE, ['30.00000000', 'pending', 3000, 0], 'released', 2000, PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK, '100.00000000'],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $rowOf, $refundRows, $reservedOf, $makeOrder, $payStub, $lostDispute): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $lostDispute(paymentId: $pay2, amount: $money('70.00'), reference: 'cb-rq28h-' . $run);
    $h1 = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq28-h-' . $run, amount: $money('40.00'));
    $h2 = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq28-h-' . $run, amount: $money('40.00'));
    $first = [$h1['outcome'], $h1['refund_id'] !== $r['reservation'], $h2['outcome'], $refundRows($order2), $reservedOf($order2)];
    $order = $makeOrder('RQ28H', 100.0);
    $pay = $payStub($order, 'RQ28H', 100.0);
    $t = $stub->reserve($pay, $money('60.00'));
    $lostDispute(paymentId: $pay, amount: $money('70.00'), reference: 'cb-rq28f-' . $run);
    $h3 = PaymentLedger::holdRefund(reservationId: $t['reservation'], providerRefundId: 'rq28-hf-' . $run, amount: $money('40.00'), options: ['final' => true]);
    $row = $rowOf($t['reservation']);

    return [$first, [$h3['outcome'], $h3['refund_id'] === $t['reservation'], $row['amount'], $row['transaction_status'], $row['transaction_id'], $reservedOf($order)], $r['key']];
});
$check(
    '[RQ28] the hold below after a 70.00 chargeback (the books hold 30.00): the provider holds 40.00 of a 60.00 reservation under its id: its own pending row (40.00) beside the reservation\'s 20.00, 60.00 still reserved, a resend writes nothing; held 40.00 with final: the reservation itself takes 40.00 under the provider\'s id (20.00 released)',
    [$R[0], $R[1]],
    [
        ['reserved', true, PaymentLedger::OUTCOME_DUPLICATE, [['20.00000000', 'pending', PaymentLedger::REPORT_REQUEST_PREFIX . $R[2]], ['40.00000000', 'pending', 'rq28-h-' . $run]], 6000],
        ['reserved', true, '40.00000000', 'pending', 'rq28-hf-' . $run, 4000],
    ],
);

// [RQ29] (M, main's decision (b)) one request key is ONE refund with no provider id; a different figure is kept for staff.
echo "\n[RQ29] a provider that names no refund, beyond the decision: one refund per request key, a different figure kept for staff (M, b)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $refundRows, $coreReportsWithStatus, $beyondTold, $rowOf, $db, $p, $beyondConst): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    // The reservation itself is booked with no provider id: it is the request's one such refund.
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: null, options: ['final' => true]);
    $five = PaymentLedger::refundPayment($pay2, $money('5.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $again = PaymentLedger::refundPayment($pay2, $money('5.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $seven = PaymentLedger::refundPayment($pay2, $money('7.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $same = PaymentLedger::refundPayment($pay2, $money('40.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $rows = $refundRows($order2);
    $listed = $coreReportsWithStatus($pay2);
    $refusal = (string) PaymentLedger::refundStartRefusal(orderId: $order2);
    $view = static fn (int $id, string $field): mixed => \array_key_exists($field, $v = PaymentLedger::refundReservation($id) ?? []) ? $v[$field] : 'no answer';
    $reservationView = [$view((int) $five['refund_id'], 'providerRefundId'), $view((int) $seven['refund_id'], 'key')];
    $html = LayoutHelper::render('order.unbooked_refunds', ['unbooked' => PaymentLedger::unbookedProviderRefunds(orderId: $order2), 'currency' => Currency::getDefault()], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    $told = $beyondTold($order2);
    $recorded = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $five['refund_id']);
    $recordedAgain = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $five['refund_id']);
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $seven['refund_id'], 'the provider shows this figure twice');
    $kept = PaymentLedger::reportOutcome(paymentId: $pay2, reportId: PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $five['refund_id']);
    $after = [$rowOf((int) $five['refund_id'])['transaction_status'], $rowOf((int) $seven['refund_id'])['transaction_status'], PaymentLedger::refundStartRefusal(orderId: $order2)];
    $settledSum = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status = 'refunded'")->loadResult();

    return [
        [$five['outcome'], $again['outcome'], $again['refund_id'] === $five['refund_id'], $seven['outcome'], $seven['refund_id'] !== $five['refund_id'], $same['outcome'], $same['refund_id'] === $r['reservation']],
        $rows, $listed,
        [str_contains($refusal, $beyondConst), str_contains($html, $beyondConst), $reservationView],
        $told,
        [$recorded['outcome'], $recordedAgain['outcome'], $dismissed['outcome'], \is_array($kept) && \array_key_exists('providerRefundId', $kept) ? $kept['providerRefundId'] : 'no outcome', $after, $settledSum],
        $r['key'],
    ];
});
// p262 r8b (main's correction of 20 October): an id-less word beyond the request's booked refund is named by its
// figure, so 7.00 is a word of its own beside the kept 5.00 (both listed and blocking; each recorded or resolved on its
// own), as before round 8.
$check(
    '[RQ29] the reservation itself booked with no provider id (40.00) is the request\'s one refund: 5.00 more under its key with no id is never booked by itself: UNRECONCILED, kept on its own pending row (beyond:<key>:5.00), listed with no provider id and blocking; the same word again finds that row (one kept row); 7.00 is another row; 40.00 again is a duplicate of the reservation; beyond: never shows as a provider id (the block\'s sentence, the order screen\'s notice, refundReservation()); each kept row surfaced once; Record this refund books 5.00 once (again: a duplicate), the 7.00 resolved as a duplicate is released; the kept outcome names no provider id; 45.00 booked',
    [$R[0], $R[1], $R[2], $R[3], $R[4], $R[5]],
    [
        [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_UNRECONCILED, true, PaymentLedger::OUTCOME_DUPLICATE, true],
        [['40.00000000', 'refunded', PaymentLedger::REPORT_REQUEST_PREFIX . $R[6]], ['5.00000000', 'pending', $beyondConst . $R[6] . ':5.00'], ['7.00000000', 'pending', $beyondConst . $R[6] . ':7.00']],
        [[null, 500, 'settled'], [null, 700, 'settled']],
        [false, false, [null, null]],
        [2, 2],
        [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_RECORDED, null, ['refunded', 'cancelled', null], '45.00000000'],
    ],
);

// [RQ35] (V) an id-less settle under a request already booked: the same figure is a resend, a different one is kept.
echo "\n[RQ35] an id-less settle at a different figure after the request is booked (V)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $refundRows, $coreReportsWithStatus, $unreconciledNotes, $db, $p, $beyondConst): array {
    $r = $stub->reserve($pay2, $money('50.00'));
    $twenty = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: null);
    $resend = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: null);
    $other = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('25.00'), providerRefundId: null);
    $otherAgain = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('25.00'), providerRefundId: null);
    // The gateway retries the row it was answered with (its refund_id): it waits for staff, nothing is written.
    $direct = PaymentLedger::settleRefund(reservationId: (int) $other['refund_id'], amount: $money('25.00'), providerRefundId: null, options: ['final' => true]);
    $state = [$refundRows($order2), $coreReportsWithStatus($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $unreconciledNotes($pay2), $direct['outcome']];
    $recorded = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $other['refund_id']);
    $late = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('25.00'), providerRefundId: null);
    $booked = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status = 'refunded'")->loadResult();

    return [[$twenty['outcome'], $resend['outcome'], $other['outcome'], $otherAgain['outcome'], $otherAgain['refund_id'] === $other['refund_id']], $state, [$recorded['outcome'], $late['outcome'], $booked, PaymentLedger::refundStartRefusal(orderId: $order2)], $r['key']];
});
$check(
    '[RQ35] 50.00 reserved; the provider settles 20.00 with no id (booked, the request\'s one refund), 20.00 again: a duplicate; 25.00 with no id: never silent, never booked by itself: UNRECONCILED on its own pending row (beyond:<key>:25.00), listed with no id (25.00) and blocking, one notification; 25.00 again: the same row; the gateway\'s settleRefund() of that row (its refund_id) waits for staff: UNRECONCILED, nothing booked; staff Record it: booked once (45.00), a later 25.00 is a duplicate, the block ends',
    [$R[0], $R[1], $R[2]],
    [
        [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, true],
        [[['20.00000000', 'refunded', PaymentLedger::REPORT_REQUEST_PREFIX . $R[3]], ['25.00000000', 'pending', $beyondConst . $R[3] . ':25.00']], [[null, 2500, 'settled']], true, 1, PaymentLedger::OUTCOME_UNRECONCILED],
        [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, '45.00000000', null],
    ],
);

// [RQ30] (N, and the amendment of 15:20Z) a refund staff resolved through the way out comes back for them, with or
// without a provider id, once per provider refund (or per figure under a request key), however often re-reported.
echo "\n[RQ30] a provider refund staff resolved, re-reported: one new blocking report, one notice (N)\n";

// The payment's notices about refunds (the unreconciled one, beyond-the-decision ones, unbooked reports): staff archive
// them once they resolved the report; the arm counts what is open afterwards.
$paymentNotices = static function (int $paymentId, bool $archive) use ($db, $p): int {
    $open = static fn (): array => array_values(array_filter(
        array_unique([
            'payments.refund.unreconciled.' . $paymentId,
            ...\Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::keys('payments.refund.beyond.' . $paymentId . '.'),
            ...\Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::keys('payments.unbooked.' . $paymentId . '.'),
        ]),
        static fn (string $key): bool => ($row = \JournalNotices::row($db, $key)) !== null && $row['dismissed'] === null,
    ));

    if ($archive) {
        foreach ($open() as $key) {
            \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::clear($key);
        }
    }

    return \count($open());
};
$idlessUnreconciled = static function (string $tag) use ($stub, $pay2, $money, $run, $lostDispute, $wonDispute): array {
    $r = $stub->reserve($pay2, $money('60.00'));
    $chargeback = $lostDispute(paymentId: $pay2, amount: $money('50.00'), reference: 'cb-' . $tag . '-' . $run);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: null, options: ['final' => true]);
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . $r['reservation'], 'staff found no such refund at the provider');
    $wonDispute($chargeback);

    return [$r, $settled['outcome'], $dismissed['outcome']];
};
$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $idlessUnreconciled, $pay2, $order2, $money, $coreReportsWithStatus, $paymentNotices, $refundRows): array {
    [$r, $first, $dismissed] = $idlessUnreconciled('rq30' . $lane);
    $blockedBefore = PaymentLedger::refundStartRefusal(orderId: $order2) !== null;
    $paymentNotices($pay2, true);
    $word = static fn (): array => $lane === 'settle'
        ? PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: null, options: ['final' => true])
        : PaymentLedger::refundPayment($pay2, $money('60.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $a = $word();
    $b = $word();
    $state = [$coreReportsWithStatus($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $paymentNotices($pay2, false), \count($refundRows($order2))];
    $recorded = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $a['refund_id']);

    return [$lane, $first, $dismissed, $blockedBefore, [$a['outcome'], $b['outcome'], $a['refund_id'] === $b['refund_id'] && $a['refund_id'] !== $r['reservation']], $state, [$recorded['outcome'], PaymentLedger::refundStartRefusal(orderId: $order2)]];
}), ['settle', 'request_key']);
$check(
    '[RQ30] with no provider id: 60.00 reserved, a 50.00 chargeback, the provider settles 60.00 (UNRECONCILED), staff resolve it as a duplicate or invalid report (released, no block) and archive its notices, the chargeback is reversed; the provider\'s settle comes again, twice, through settleRefund() and through refundPayment(gateway_moved, request_key): never booked over the resolution: UNRECONCILED on ONE new pending row (no provider id, 60.00) that holds the block, ONE open notice; staff Record it: booked, the block ends',
    $R,
    array_map(static fn (string $lane): array => [$lane, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_RECORDED, false, [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, true], [[[null, 6000, 'settled']], true, 1, 2], [PaymentLedger::OUTCOME_OK, null]], ['settle', 'request_key']),
);
$R = $isolated(static function () use ($unreconciled, $reportOf, $pay2, $order2, $money, $run, $coreReportsWithStatus, $paymentNotices, $refundRows, $wonDispute): array {
    [$id, $outcome, $chargeback] = $unreconciled('rq30id');
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, $reportOf($id), 'staff found no such refund at the provider');
    $paymentNotices($pay2, true);
    $wonDispute($chargeback);
    $a = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-rq30id-' . $run, options: ['final' => true]);
    $b = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-rq30id-' . $run, options: ['final' => true]);

    return [$outcome, $dismissed['outcome'], [$a['outcome'], $b['outcome'], $a['refund_id'] === $b['refund_id']], $coreReportsWithStatus($pay2), $paymentNotices($pay2, false), \count($refundRows($order2))];
});
$check('[RQ30] with a provider id: the same dismissed refund re-reported twice gives one new blocking report and ONE open notice, even though staff archived the earlier one', $R, [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_RECORDED, [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, true], [['moved-rq30id-' . $run, 6000, 'settled']], 1, 2]);

// [RQ31] (O) a payment a live refund names is never deleted, whatever its status.
echo "\n[RQ31] a payment named by a refund not failed or cancelled is not deleted (O)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $run, $model, $rowOf): array {
    $order = $makeOrder('RQ31', 100.0);
    $pay = $payStub($order, 'RQ31', 100.0);
    $r = $stub->reserve($pay, $money('40.00'));
    $set = PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $settled = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: 'rq31-' . $run, options: ['final' => true]);
    $byWindow = $model()->deleteOrderPayment($pay, $order);
    $byLedger = PaymentLedger::delete($pay, $order);
    $first = [$set, $settled['outcome'], $byWindow, $byLedger, $rowOf($pay) !== null, PaymentLedger::refundStartRefusal(orderId: $order) !== null];
    $other = $makeOrder('RQ31B', 100.0);
    $otherPay = $payStub($other, 'RQ31B', 100.0);
    PaymentLedger::refundPayment($otherPay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'rq31b-' . $run]);
    $setOther = PaymentLedger::update($otherPay, ['id_order' => $other, 'transaction_status' => 'cancelled']);

    return [$first, [$setOther, $model()->deleteOrderPayment($otherPay, $other), $rowOf($otherPay) !== null]];
});
$check(
    '[RQ31] lane B (1): 40.00 reserved, the payment set cancelled, the provider settles 40.00 (UNRECONCILED, blocking); the payment window\'s Delete and PaymentLedger::delete() are refused: the payment stays and the block stays; a cancelled payment with a settled refund of 30.00 is not deleted either',
    $R,
    [[true, PaymentLedger::OUTCOME_UNRECONCILED, false, false, true, true], [true, false, true]],
);

// [RQ32] (P) lane B (1) on an order with other collected money.
echo "\n[RQ32] the payment set cancelled during the provider call, another payment completed (P)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $run, $coreReportsWithStatus, $rowOf): array {
    $order = $makeOrder('RQ32', 200.0);
    $payA = $payStub($order, 'RQ32A', 100.0);
    $payStub($order, 'RQ32B', 100.0);
    $first = $stub->reserve($payA, $money('40.00'));
    $second = $stub->reserve($payA, $money('30.00'));
    PaymentLedger::update($payA, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $settled = PaymentLedger::settleRefund(reservationId: $first['reservation'], amount: $money('40.00'), providerRefundId: 'rq32-s-' . $run, options: ['final' => true]);
    $held = PaymentLedger::holdRefund(reservationId: $second['reservation'], providerRefundId: 'rq32-h-' . $run);
    $state = [$rowOf($first['reservation'])['transaction_status'], $coreReportsWithStatus($payA), PaymentLedger::refundStartRefusal(orderId: $order) !== null];
    $recordHeld = PaymentLedger::recordReportedRefund($payA, PaymentLedger::REPORT_RESERVATION_PREFIX . $second['reservation'])['outcome'];
    $back = PaymentLedger::update($payA, ['id_order' => $order, 'transaction_status' => 'completed']);
    $listedBack = $coreReportsWithStatus($payA);
    $retry = PaymentLedger::settleRefund(reservationId: $first['reservation'], amount: $money('40.00'), providerRefundId: 'rq32-s-' . $run, options: ['final' => true]);

    return [$settled['outcome'], $held['outcome'], $state, $recordHeld, $back, $listedBack, $retry['outcome'], PaymentLedger::refundStartRefusal(orderId: $order)];
});
$check(
    '[RQ32] A and B 100.00 each; 40.00 and 30.00 reserved on A; staff set A cancelled; the provider settles the 40.00: UNRECONCILED (never booked against B\'s money), the reservation stays pending, listed and blocking; it holds the 30.00 under its id: UNRECONCILED too, listed as pending (Record this refund waits); A set completed again: only the settled one stays listed and the gateway\'s retry books it, the block ends',
    $R,
    [
        PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED,
        ['pending', [['rq32-s-' . $run, 4000, 'settled'], ['rq32-h-' . $run, 3000, 'pending']], true],
        PaymentLedger::OUTCOME_REFUSED, true, [['rq32-s-' . $run, 4000, 'settled']], PaymentLedger::OUTCOME_OK, null,
    ],
);

// [RQ33] (Q) a held reservation's own refund reported with its request key is not money beyond the decision.
echo "\n[RQ33] a held reservation settled with its request key and its provider id (Q)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $beyondTold, $status): array {
    $r = $stub->reserve($pay2, $money('30.00'));
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq33-h-' . $run);
    $s = PaymentLedger::refundPayment($pay2, $money('30.00'), ['gateway_moved' => true, 'request_key' => $r['key'], 'transaction_id' => 'rq33-h-' . $run]);

    return [$s['outcome'], $s['refund_id'] === $r['reservation'], $status($r['reservation']), $beyondTold($order2)];
});
$check('[RQ33] 30.00 reserved and held under H; refundPayment(gateway_moved, request_key, H) books the reservation itself, and raises no beyond-the-decision event and no notification', $R, [PaymentLedger::OUTCOME_OK, true, 'refunded', [0, 0]]);

// [RQ34] (T) the notice of a settled report the books do not hold is archived once its gateway books it.
echo "\n[RQ34] a 'refund not in the books' notice is archived when the gateway books that refund itself (T)\n";

$R = array_map(static fn (bool $keepsListing) => $isolated(static function () use ($keepsListing, $stub, $pay2, $order2, $money, $run, $reported, $entry, $db, $p): array {
    P262StubGateway::$ignoreBooks = $keepsListing;
    $pid = 'rq34-' . ($keepsListing ? 'k' : 'c') . '-' . $run;
    $reportId = 'refund:' . $pid;
    $key = 'payments.unbooked.' . $pay2 . '.' . substr(hash('sha256', $reportId), 0, 40);
    $open = static fn (): bool => ($row = \JournalNotices::row($db, $key)) !== null && $row['dismissed'] === null;
    $reported([$pay2 => [$entry($reportId, $pid, $money('30.00'), '30.00', '2026-10-19 10:00', 'settled')]]);
    $before = [PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $open()];
    $booked = $stub->moved($pay2, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $pid])['outcome'];
    $after = [PaymentLedger::refundStartRefusal(orderId: $order2), $open(), \JournalNotices::row($db, $key) !== null ? 1 : 0];
    $reported([]);
    P262StubGateway::$ignoreBooks = false;

    return [$keepsListing, $before, $booked, $after];
}), [false, true]);
P262StubGateway::$ignoreBooks = false;
$check(
    '[RQ34] the gateway lists a settled 30.00 the books do not hold (blocked, the notice open), then books it with refundPayment(gateway_moved) under its id: the block ends and the notice is archived (kept as history), whether the gateway then lists it no more (the contract) or keeps listing it',
    $R,
    [[false, [true, true], PaymentLedger::OUTCOME_OK, [null, false, 1]], [true, [true, true], PaymentLedger::OUTCOME_OK, [null, false, 1]]],
);

// [RQ36] (W) the form maximum of a payment that is not completed.
echo "\n[RQ36] refundFormMaximum() of a payment that is not completed (W)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub): array {
    $order = $makeOrder('RQ36', 200.0);
    $payA = $payStub($order, 'RQ36A', 100.0);
    $payB = $payStub($order, 'RQ36B', 100.0);
    PaymentLedger::update($payA, ['id_order' => $order, 'transaction_status' => 'cancelled']);

    return [PaymentLedger::refundFormMaximum($payA)->getMinorUnits(), $stub->formMaximum($payA)->getMinorUnits(), PaymentLedger::refundFormMaximum($payB)->getMinorUnits()];
});
$check('[RQ36] A cancelled, B completed (100.00 each): the form maximum of A is 0.00 (every start on A is refused), the gateway wrapper says the same, B 100.00', $R, [0, 0, 10000]);

// [RQ38] (S, the owner's rule of 19 October) a refund pending at a gateway's provider keeps its amount and reference
// for staff; the provider's own calls still move them.
echo "\n[RQ38] a gateway payment's pending refund: amount and reference fixed for staff, fail and cancel kept (S)\n";

// The REST settle verb, with its JSON:API answer stubbed (it runs after the books are decided).
final class P262SettleProbeController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
{
    /** @var string */
    protected $name = 'orders';

    public function displayItem($id = null)
    {
        return $this;
    }
}

$restSettle = static function (int $orderId, int $paymentId, array $body) use ($app, $superId): array {
    $input = new \Joomla\Input\Input([]);
    $input->post->set('id', $orderId);
    $input->post->set('paymentId', $paymentId);
    $input->set('data', $body);
    $controller = new P262SettleProbeController([], $app->bootComponent('com_alfa')->getMVCFactory(), $app, $input);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $app->getMessageQueue(true);
    $app->loadIdentity(new User($superId));

    try {
        $controller->execute('settlePayment');

        return ['code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        return ['code' => (int) $e->getCode(), 'message' => $e->getMessage()];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $app->loadIdentity(new User(0));
        $app->getMessageQueue(true);
    }
};
$fixedSentence = static fn (int $id): string => htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_PENDING_FIXED', $id), ENT_QUOTES, 'UTF-8');

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $form, $rowOf, $poolOf, $restSettle, $fixedSentence, $db, $p, $methodId): array {
    // REVIEW-c9 rev-c9b n11: the provider holds 60.00 under H; staff lower it to 10.00 in the payment form.
    $r = $stub->reserve($pay2, $money('60.00'));
    $id = $r['reservation'];
    PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 'rq38-h-' . $run);
    $lower = $form(['id' => $id, 'id_order' => $order2, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '10.00', 'id_refunded_payment' => $pay2, 'id_payment_method' => $methodId, 'transaction_id' => 'rq38-h-' . $run]);
    $byUpdate = PaymentLedger::update($id, ['id_order' => $order2, 'amount' => '10.00'], staff: true); // p262 r8 (class B): the staff path
    $reference = PaymentLedger::update($id, ['id_order' => $order2, 'transaction_id' => 'typed-' . $run], staff: true); // p262 r8 (class B): the staff path
    $rest = $restSettle($order2, $id, ['to_status' => 'authorized', 'transaction_id' => 'typed-rest-' . $run]);
    $row = $rowOf($id);
    $kept = [$row['amount'], $row['transaction_id'], $row['transaction_status'], $poolOf($order2)];
    $start = PaymentLedger::refundPayment($pay2, $money('90.00'), ['reason' => 'RQ38: a new start'])['outcome'];
    $completed = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'rq38-h-' . $run, options: ['final' => true]);
    $out = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$order2} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();

    return [[$lower['saved'], $lower['messages'] === [$fixedSentence($id)]], $byUpdate, $reference, [$rest['code'], $rest['message'] === html_entity_decode($fixedSentence($id), ENT_QUOTES | ENT_HTML5, 'UTF-8')], $kept, $start, $completed['outcome'], $out];
});
$check(
    '[RQ38] (rev-c9b n11) 60.00 reserved and held by the provider under H; staff lower it to 10.00 in the payment form: refused with the rule\'s sentence; update() and the REST settle verb refuse a new amount or a new reference (422 with the sentence); it keeps 60.00 under H (40.00 left); a new start of 90.00 is refused; the provider completes H at 60.00: booked; 60.00 out, never 150.00',
    $R,
    [[false, true], false, false, [422, true], ['60.00000000', 'rq38-h-' . $run, 'pending', 4000], PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK, '60.00000000'],
);
$R = $isolated(static function () use ($pendingRow, $order2, $pay2, $order1, $pay1A, $form, $rowOf, $restSettle, $fixedSentence, $run): array {
    // A refund typed in the payment form and linked to the gateway payment (the ledger writes the link), pending.
    $typed = $pendingRow($order2, $pay2, '20.00', 'typed-rq38-' . $run);
    $amount = $form(['id' => $typed, 'id_order' => $order2, 'amount' => '15.00']);
    $reference = $form(['id' => $typed, 'id_order' => $order2, 'transaction_id' => 'other-rq38-' . $run]);
    $failed = $form(['id' => $typed, 'id_order' => $order2, 'transaction_status' => 'failed']);
    $second = $pendingRow($order2, $pay2, '10.00', 'typed2-rq38-' . $run);
    $cancelled = $restSettle($order2, $second, ['to_status' => 'cancelled']);
    // A Standard (manual) payment's pending refund: no provider can complete it; staff may change it.
    $standard = $pendingRow($order1, $pay1A, '20.00', 'std-rq38-' . $run);
    $stdAmount = PaymentLedger::update($standard, ['id_order' => $order1, 'amount' => '5.00']);
    $stdReference = $form(['id' => $standard, 'id_order' => $order1, 'transaction_id' => 'std2-rq38-' . $run]);

    return [
        [$amount['saved'], $amount['messages'] === [$fixedSentence($typed)], $reference['saved']],
        [$failed['saved'], $rowOf($typed)['transaction_status'], $cancelled['code'], $rowOf($second)['transaction_status']],
        [$stdAmount, $stdReference['saved'], $rowOf($standard)['amount'], $rowOf($standard)['transaction_id']],
    ];
});
$check(
    '[RQ38] a pending refund typed in the payment form on a gateway payment: its amount and its reference are refused (the sentence), it may still be set failed in the form or cancelled through the REST settle verb; a Standard payment\'s pending refund stays editable (amount 5.00, a new reference)',
    $R,
    [[false, true, false], [true, 'failed', 0, 'cancelled'], [true, true, '5.00000000', 'std2-rq38-' . $run]],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $order1, $pay1A, $money, $model, $pendingRow, $run): array {
    // The admin form renders both fields read-only for such a row, and editable for a Standard payment's pending refund.
    $r = $stub->reserve($pay2, $money('30.00'));
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq38-f-' . $run);
    $standard = $pendingRow($order1, $pay1A, '12.00', 'std-f-' . $run);
    $render = static function (int $id, int $orderId, string $reference, string $amount) use ($model): array {
        $f = $model()->getPaymentForm(['id' => $id, 'id_order' => $orderId, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => $amount, 'transaction_id' => $reference], false);

        return $f === false ? ['no form'] : [str_contains((string) $f->getInput('amount'), 'readonly'), str_contains((string) $f->getInput('transaction_id'), 'readonly'), str_contains((string) $f->getInput('transaction_status'), 'readonly')];
    };

    return [$render($r['reservation'], $order2, 'rq38-f-' . $run, '30.00'), $render($standard, $order1, 'std-f-' . $run, '12.00'), PaymentLedger::refundIdentityFixed(refundId: $r['reservation']), PaymentLedger::refundIdentityFixed(refundId: $standard)];
});
$check('[RQ38] the payment form, rendered: a gateway payment\'s held refund shows its amount and its reference read-only (its status stays editable for fail or cancel); a Standard payment\'s pending refund shows them editable', $R, [[true, true, false], [false, false, false], true, false]);
$R = $isolated(static function () use ($stub, $pay2, $money, $run, $rowOf, $app, $superId): array {
    // Main's precision: the rule is the staff edit door only. Inside a request a logged-in staff user makes (Check with
    // provider, the Refund click's answer, Record this refund), the provider's own calls still move the row.
    $r = $stub->reserve($pay2, $money('40.00'));
    $app->loadIdentity(new User($superId));

    try {
        $grown = $stub->hold($r['reservation'], 'rq38-g-' . $run, $money('55.00'));
        $afterHold = [$rowOf($r['reservation'])['amount'], $rowOf($r['reservation'])['transaction_id']];
        $settled = $stub->settle($r['reservation'], $money('50.00'), 'rq38-g-' . $run, ['final' => true]);
        $s = $stub->reserve($pay2, $money('20.00'));
        $part = $stub->settle($s['reservation'], $money('5.00'), 'rq38-p-' . $run);
    } finally {
        $app->loadIdentity(new User(0));
    }

    return [$grown['outcome'], $afterHold, [$settled['outcome'], $rowOf($r['reservation'])['amount'], $rowOf($r['reservation'])['transaction_status']], [$part['outcome'], $rowOf($s['reservation'])['amount']]];
});
$check('[RQ38] (main\'s precision) inside a staff user\'s request, holdRefund() still grows a gateway payment\'s pending reservation to the provider\'s 55.00 under its id, settleRefund() books it at 50.00, and a part splits a 20.00 reservation (15.00 left on it): the provider\'s figures win; only the staff edit is refused', $R, ['reserved', ['55.00000000', 'rq38-g-' . $run], [PaymentLedger::OUTCOME_OK, '50.00000000', 'refunded'], [PaymentLedger::OUTCOME_OK, '15.00000000']]);

// [RQ39] (X, the owner's rule of 19 October) a payment is refunded from the settled state, whatever path settled it.
echo "\n[RQ39] a linked refund settled through update(), the payment form or the REST settle verb flips its covered payment, once (X)\n";

$xStatus = static function (string $tag) use ($db, $run): int {
    $row = (object) [
        'color' => '#ffffff', 'bg_color' => '#6c757d', 'stock_operation' => 0, 'is_initial' => 0, 'is_cancelled' => 0,
        'is_completed' => 0, 'notify_customer' => 0, 'email_layout_customer' => 'emails.order.default',
        'email_layout_admin' => 'emails.order.default', 'issues_delivery_note' => 0, 'attach_document_pdf' => 0,
        'requires_paid' => 0, 'allow_unpaid_exception' => 0, 'grants_downloads' => 0, 'documents_require_paid' => 0,
        'state' => 1, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0, 'ordering' => 0,
    ];
    $db->insertObject('#__alfa_orders_statuses', $row, 'id');

    foreach (['alfa_orders_statuses_en_gb', 'alfa_orders_statuses_el_gr'] as $t) {
        if ((string) $db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . $t . "'")->loadResult() !== '') {
            $name = (object) ['id_orderstatus' => (int) $row->id, 'name' => 'Refund start X ' . $tag . ' ' . $run, 'name_customer' => 'Refund start X ' . $tag];
            $db->insertObject('#__' . $t, $name);
        }
    }

    return (int) $row->id;
};
$xMethod = static function (int $refundedStatus) use ($db, $run): int {
    $method = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => json_encode(['status_on_refunded' => (string) $refundedStatus]), 'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 0];
    $db->insertObject('#__alfa_payments', $method, 'id');

    foreach (['alfa_payments_en_gb', 'alfa_payments_el_gr'] as $t) {
        if ((string) $db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . $t . "'")->loadResult() !== '') {
            $name = (object) ['id_payment' => (int) $method->id, 'name' => 'Refund start X ' . $run, 'description' => ''];
            $db->insertObject('#__' . $t, $name);
        }
    }

    return (int) $method->id;
};
$R = $isolated(static function () use ($xStatus, $xMethod, $makeOrder, $money, $run, $status, $form, $restSettle, $db, $p): array {
    $refundedStatus = $xStatus('refunded');
    $method = $xMethod($refundedStatus);
    $moves = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event LIKE 'order.status%'")->loadResult();
    $orderStatus = static fn (int $orderId): int => (int) $db->setQuery("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult();
    $paid = static fn (int $orderId, string $tag): int => (int) PaymentLedger::create(['id_order' => $orderId, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => '100.00', 'id_payment_method' => $method, 'transaction_id' => 'X-' . $tag . '-' . $run]);
    $pending = static fn (int $orderId, int $paymentId, string $amount): int => (int) PaymentLedger::create(['id_order' => $orderId, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => $amount, 'id_refunded_payment' => $paymentId, 'id_payment_method' => $method]);
    $results = [];

    // update() (rev-c9b n2 N7): a pending linked refund of 100.00 settled, then saved again.
    $o = $makeOrder('X1', 100.0);
    $pay = $paid($o, 'X1');
    $refund = $pending($o, $pay, '100.00');
    $first = PaymentLedger::update($refund, ['id_order' => $o, 'transaction_status' => 'completed']);
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $o);
    $once = [$status($pay), $moves($o), $orderStatus($o) === $refundedStatus];
    $again = PaymentLedger::update($refund, ['id_order' => $o, 'transaction_status' => 'completed', 'note' => 'saved again']);
    LedgerSingles::run($db, $o);
    $results['update'] = [$first, $once, $again, $status($pay), $moves($o)];

    // The payment form.
    $o = $makeOrder('X2', 100.0);
    $pay = $paid($o, 'X2');
    $refund = $pending($o, $pay, '100.00');
    $saved = $form(['id' => $refund, 'id_order' => $o, 'transaction_status' => 'refunded'])['saved'];
    LedgerSingles::run($db, $o);
    $results['form'] = [$saved, $status($pay), $moves($o)];

    // The REST settle verb, twice.
    $o = $makeOrder('X3', 100.0);
    $pay = $paid($o, 'X3');
    $refund = $pending($o, $pay, '100.00');
    $rest = $restSettle($o, $refund, ['to_status' => 'completed']);
    LedgerSingles::run($db, $o);
    $restAgain = $restSettle($o, $refund, ['to_status' => 'completed']);
    LedgerSingles::run($db, $o);
    $results['rest'] = [$rest['code'], $restAgain['code'], $status($pay), $moves($o)];

    // A partial settle that does not cover the payment.
    $o = $makeOrder('X4', 100.0);
    $pay = $paid($o, 'X4');
    $refund = $pending($o, $pay, '40.00');
    $partialSaved = PaymentLedger::update($refund, ['id_order' => $o, 'transaction_status' => 'completed']);
    LedgerSingles::run($db, $o);
    $results['partial'] = [$partialSaved, $status($pay), $moves($o)];

    // A plugin's compare-and-set (the builder with expectStatus): the same rule.
    $o = $makeOrder('X5', 100.0);
    $pay = $paid($o, 'X5');
    $refund = $pending($o, $pay, '100.00');
    $casVerdict = PaymentLedger::updateIfStatus($refund, ['id_order' => $o, 'transaction_status' => 'refunded'], 'pending');
    LedgerSingles::run($db, $o);
    $results['cas'] = [$casVerdict, $status($pay), $moves($o)];

    return $results;
});
$check(
    '[RQ39] (rev-c9b n2 N7) a pending linked refund of 100.00 settled through update(): the payment is refunded and status_on_refunded fires once (one order status move); saved again: nothing fires; the same through the payment form and the REST settle verb (a repeated REST settle fires nothing); a plugin\'s compare-and-set too; a settle of 40.00 that does not cover the payment leaves it completed',
    $R,
    [
        'update' => [true, ['refunded', 1, true], true, 'refunded', 1],
        'form' => [true, 'refunded', 1],
        'rest' => [0, 0, 'refunded', 1],
        'partial' => [true, 'completed', 0],
        'cas' => [PaymentLedger::WRITE_OK, 'refunded', 1],
    ],
);

// ROUND 4 (19 October, the round 3 review's R3-1 .. R3-7): each arm red on p262/stage-r3 for the reason it names.
$reportsOf = static fn (int $paymentId): array => array_map(
    static fn (array $r): array => [$r['id'], $r['amount']?->getMinorUnits(), $r['status']],
    array_values(array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'], static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX))),
);
$staffCancel = static fn (int $rowId, int $orderId): array => $form(['id' => $rowId, 'id_order' => $orderId, 'transaction_status' => 'cancelled']);

// [RQ40] (R3-1) a provider HOLD of a refund kept for staff is listed (pending) and blocking, never invisible and
// never listed as settled; when the provider then settles it, its report turns settled and Record may book it.
echo "\n[RQ40] a provider hold under a request whose one refund is booked or staff-resolved (R3-1)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $reportsOf, $poolOf, $rowOf): array {
    // V-hold (rev-r3 r3d): the request booked 20.00 with no id, then the provider HOLDS 25.00 with no id.
    $r = $stub->reserve($pay2, $money('50.00'));
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: null);
    $h = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: null, amount: $money('25.00'));
    $held = [$h['outcome'], $reportsOf($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $poolOf($order2)];
    $recordTooEarly = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $h['refund_id'])['outcome'];
    // The provider then settles 25.00 with no id: the same row, its report now settled; Record books it once.
    $s = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('25.00'), providerRefundId: null, options: ['final' => true]);
    $settled = [$s['outcome'], $s['refund_id'] === $h['refund_id'], $reportsOf($pay2)];
    $recorded = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $h['refund_id']);

    return [$held, $recordTooEarly, $settled, [$recorded['outcome'], $rowOf((int) $h['refund_id'])['transaction_status'], PaymentLedger::refundStartRefusal(orderId: $order2)]];
});
$check(
    '[RQ40] (r3d V-hold) 20.00 booked with no id, then the provider holds 25.00 with no id: kept for staff, listed as a PENDING report (no id, 25.00) and blocking (55.00 left); Record this refund waits (refused while pending); the provider then settles 25.00: the same row, its report now settled; Record books it, the block ends',
    $R,
    [[PaymentLedger::OUTCOME_UNRECONCILED, [[null, 2500, 'pending']], true, 5500], PaymentLedger::OUTCOME_REFUSED, [PaymentLedger::OUTCOME_UNRECONCILED, true, [[null, 2500, 'settled']]], [PaymentLedger::OUTCOME_OK, 'refunded', null]],
);
$R = $isolated(static function () use ($idlessUnreconciled, $pay2, $order2, $money, $reportsOf, $poolOf, $rowOf, $staffCancel): array {
    // N-hold (rev-r3 r3d): staff resolved the request's id-less refund, then the provider HOLDS 60.00 with no id.
    [$r] = $idlessUnreconciled('rq40n');
    $h = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: null, amount: $money('60.00'));
    $held = [$h['outcome'], $reportsOf($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
    $s = PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('60.00'), providerRefundId: null, options: ['final' => true]);
    $afterSettle = [$s['outcome'], $s['refund_id'] === $h['refund_id'], $reportsOf($pay2)];
    $recorded = PaymentLedger::recordReportedRefund($pay2, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $h['refund_id'])['outcome'];

    return [$held, $afterSettle, $recorded, $rowOf((int) $h['refund_id'])['transaction_status']];
});
$check(
    '[RQ40] (r3d N-hold) staff resolved the id-less refund as a duplicate; the provider then holds 60.00 with no id: kept for staff, listed PENDING and blocking (never a pending row nobody sees); it then settles 60.00: the same row turns settled; Record books it',
    $R,
    [[PaymentLedger::OUTCOME_UNRECONCILED, [[null, 6000, 'pending']], true], [PaymentLedger::OUTCOME_UNRECONCILED, true, [[null, 6000, 'settled']]], PaymentLedger::OUTCOME_OK, 'refunded'],
);
$R = $isolated(static function () use ($unreconciled, $reportOf, $pay2, $order2, $money, $run, $reportsOf, $rowOf, $staffCancel, $wonDispute): array {
    // r3e: the same with a provider id: staff dismissed refund P, then the provider HOLDS P.
    [$id, , $chargeback] = $unreconciled('rq40e');
    PaymentLedger::dismissReportedRefund($pay2, $reportOf($id), 'staff found no such refund at the provider');
    $wonDispute($chargeback);
    $h = PaymentLedger::holdRefund(reservationId: $id, providerRefundId: 'moved-rq40e-' . $run, amount: $money('60.00'));
    $held = [$h['outcome'], $reportsOf($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
    $recordTooEarly = PaymentLedger::recordReportedRefund($pay2, $reportOf((int) $h['refund_id']));
    $tooEarly = [$recordTooEarly['outcome'], $rowOf((int) $h['refund_id'])['transaction_status']];
    $s = PaymentLedger::settleRefund(reservationId: $id, amount: $money('60.00'), providerRefundId: 'moved-rq40e-' . $run, options: ['final' => true]);
    $settled = [$s['outcome'], $reportsOf($pay2)];
    $recorded = PaymentLedger::recordReportedRefund($pay2, $reportOf((int) $h['refund_id']));

    return [$held, $tooEarly, $settled, [$recorded['outcome'], $rowOf((int) $h['refund_id'])['transaction_status']]];
});
$check(
    '[RQ40] (r3e) with a provider id: staff dismissed P, the provider then HOLDS P: a new row listed as a PENDING report under P and blocking; Record this refund refuses it (the provider only holds it: ruling 39) and the row stays pending; the provider settles P: the report turns settled; Record books it',
    $R,
    [[PaymentLedger::OUTCOME_UNRECONCILED, [['moved-rq40e-' . $run, 6000, 'pending']], true], [PaymentLedger::OUTCOME_REFUSED, 'pending'], [PaymentLedger::OUTCOME_UNRECONCILED, [['moved-rq40e-' . $run, 6000, 'settled']]], [PaymentLedger::OUTCOME_OK, 'refunded']],
);
$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $reportsOf, $poolOf, $rowOf, $staffCancel): array {
    // R3-1 (d): staff may end a held word kept for them (no money moved): fail or cancel releases it.
    $r = $stub->reserve($pay2, $money('50.00'));
    PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('20.00'), providerRefundId: null);
    $h = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: null, amount: $money('25.00'));
    $lower = PaymentLedger::update((int) $h['refund_id'], ['id_order' => $order2, 'amount' => '10.00'], staff: true); // p262 r8 (class B): the staff path
    $cancel = $staffCancel((int) $h['refund_id'], $order2);

    return [$lower, $cancel['saved'], $rowOf((int) $h['refund_id'])['transaction_status'], $reportsOf($pay2), PaymentLedger::refundStartRefusal(orderId: $order2), $poolOf($order2)];
});
$check('[RQ40] (R3-1 d) a held word kept for staff: its amount is not changed by hand, but staff may cancel it (no money moved): released, nothing listed, no block, 80.00 left', $R, [false, true, 'cancelled', [], null, 8000]);

// [RQ41] (R3-2) P's held row stays resolvable by staff after the payment is collected again.
echo "\n[RQ41] a held refund of a payment set cancelled, then collected again: staff may end it (R3-2)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $stub, $money, $run, $reportsOf, $poolOf, $rowOf, $staffCancel): array {
    $order = $makeOrder('RQ41', 100.0);
    $pay = $payStub($order, 'RQ41', 100.0);
    $r = $stub->reserve($pay, $money('30.00'));
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $h = PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq41-' . $run);
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    $collected = [$reportsOf($pay), PaymentLedger::refundStartRefusal(orderId: $order), $poolOf($order)];
    $cancel = $staffCancel($r['reservation'], $order);

    return [$h['outcome'], $collected, [$cancel['saved'], $rowOf($r['reservation'])['transaction_status'], $poolOf($order)]];
});
$check('[RQ41] (rev-r3 r3b P held) 30.00 reserved, the payment set cancelled, the provider holds it (UNRECONCILED); the payment collected again: nothing listed, no block, 70.00 left; staff cancel the held refund in the payment form: allowed (no money moved), released, 100.00 left', $R, [PaymentLedger::OUTCOME_UNRECONCILED, [[], null, 7000], [true, 'cancelled', 10000]]);

// [RQ44] (R3-5, main's rule "once") a provider refund blocks the order at most once after a staff resolution.
echo "\n[RQ44] a staff resolution of a refund that came back sticks: identical re-reports log a warning, nothing else (R3-5)\n";

$logPath = rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/') . '/alfa_payments.php';
$standsLines = static fn (int $paymentId): int => \count(array_filter(
    is_file($logPath) ? (file($logPath) ?: []) : [],
    static fn (string $line): bool => str_contains($line, 'WARNING') && str_contains($line, 'Payment #' . $paymentId . ': provider refund') && str_contains($line, 'resolved it a second time'),
));
$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $idlessUnreconciled, $unreconciled, $reportOf, $pay2, $order2, $money, $run, $reportsOf, $paymentNotices, $standsLines, $refundRows, $wonDispute): array {
    if ($lane === 'no id') {
        [$r] = $idlessUnreconciled('rq44n');
        $word = static fn (string $figure): array => PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money($figure), providerRefundId: null, options: ['final' => true]);
    } else {
        [$id, , $chargeback] = $unreconciled('rq44i');
        PaymentLedger::dismissReportedRefund($pay2, $reportOf($id), 'staff found no such refund at the provider');
        $wonDispute($chargeback);
        $word = static fn (string $figure): array => PaymentLedger::settleRefund(reservationId: $id, amount: $money($figure), providerRefundId: 'moved-rq44i-' . $run, options: ['final' => true]);
    }

    $paymentNotices($pay2, true);
    // Back once after the first resolution: it blocks.
    $back = $word('60.00');
    $once = [$back['outcome'], PaymentLedger::refundStartRefusal(orderId: $order2) !== null];
    PaymentLedger::dismissReportedRefund($pay2, $reportOf((int) $back['refund_id']), 'staff checked again: no such refund');
    $paymentNotices($pay2, true);
    $rowsBefore = \count($refundRows($order2));
    $linesBefore = $standsLines($pay2);
    // Identical re-reports after the second resolution: the resolution stands.
    $again = [$word('60.00'), $word('60.00')];
    $stands = [array_map(static fn (array $a): string => $a['outcome'], $again), \count($refundRows($order2)) - $rowsBefore, PaymentLedger::refundStartRefusal(orderId: $order2), $paymentNotices($pay2, false), $standsLines($pay2) - $linesBefore];
    // Another figure is a new fact: kept, blocking.
    $other = $word('55.00');

    return [$lane, $once, $stands, [$other['outcome'], PaymentLedger::refundStartRefusal(orderId: $order2) !== null]];
}), ['no id', 'with id']);
$check(
    '[RQ44] (rev-r3 r3b) dismissed, the provider\'s word comes back once (UNRECONCILED, blocking); staff dismiss it again: two identical re-reports answer DUPLICATE, write no row, raise no block and no notice, and each writes a WARNING line in the payments log; a re-report at another figure is a new fact: kept, blocking (with and without a provider id)',
    $R,
    array_map(static fn (string $lane): array => [$lane, [PaymentLedger::OUTCOME_UNRECONCILED, true], [[PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_DUPLICATE], 0, null, 0, 2], [PaymentLedger::OUTCOME_UNRECONCILED, true]], ['no id', 'with id']),
);

// [RQ45] (R3-6) a report that drops out of the listing and comes back, still unbooked and unresolved, is told again.
echo "\n[RQ45] a settled report listed, dropped, listed again: its notice and timeline entry are raised again (R3-6)\n";

$R = $isolated(static function () use ($pay2, $order2, $money, $run, $reported, $entry, $db, $p): array {
    $reportId = 'refund:rq45-' . $run;
    $key = 'payments.unbooked.' . $pay2 . '.' . substr(hash('sha256', $reportId), 0, 40);
    $open = static fn (): bool => ($row = \JournalNotices::row($db, $key)) !== null && $row['dismissed'] === null;
    $timeline = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order2} AND event = 'payment.refund_unbooked_reported'")->loadResult();
    $listing = [$entry($reportId, 'rq45-' . $run, $money('30.00'), '30.00', '2026-10-19 11:00', 'settled')];
    $reported([$pay2 => $listing]);
    $first = [PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $open(), $timeline()];
    $reported([]);
    $dropped = [PaymentLedger::refundStartRefusal(orderId: $order2), $open()];
    $reported([$pay2 => $listing]);
    $again = [PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $open(), $timeline()];
    $reported([]);

    return [$first, $dropped, $again];
});
$check('[RQ45] (rev-r3 r3b T) listed: blocked, notice open, one timeline entry; dropped out (not booked, not resolved): no block, no open notice; listed again: blocked, the notice open again and a second timeline entry', $R, [[true, true, 1], [null, false], [true, true, 2]]);


// [RQ43] (R3-4) a payment that live refunds name keeps its method: S and H cannot be lifted by re-methoding it.
echo "\n[RQ43] a payment named by a refund not failed or cancelled keeps its payment method (R3-4)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $xStatus, $xMethod, $form, $rowOf, $db, $p, $makeOrder, $payStub, $payStandard): array {
    $otherMethod = $xMethod($xStatus('rq43'));
    $typeOf = static fn (int $id): string => (string) $db->setQuery("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
    $r = $stub->reserve($pay2, $money('60.00'));
    PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: 'rq43-' . $run);
    $sentence = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_METHOD_FIXED', $pay2, '#' . $r['reservation']), ENT_QUOTES, 'UTF-8');
    $byUpdate = PaymentLedger::update($pay2, ['id_order' => $order2, 'id_payment_method' => $otherMethod]);
    $byForm = $form(['id' => $pay2, 'id_order' => $order2, 'id_payment_method' => $otherMethod]);
    $payStatus = (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$pay2}")->loadResult();
    $byCas = PaymentLedger::updateIfStatus($pay2, ['id_order' => $order2, 'id_payment_method' => $otherMethod], $payStatus, staff: true); // p262 r8 (class B): the staff path
    $lowered = PaymentLedger::update($r['reservation'], ['id_order' => $order2, 'amount' => '10.00'], staff: true); // p262 r8 (class B): the staff path
    $settled = $stub->settle($r['reservation'], $money('60.00'), 'rq43-' . $run, ['final' => true]);
    $after = [$typeOf($pay2), $rowOf($r['reservation'])['amount'], $settled['outcome']];
    // Once nothing live names a payment, its method may change (the existing rule).
    $freeOrder = $makeOrder('RQ43B', 100.0);
    $free = $payStub($freeOrder, 'RQ43B', 100.0);
    // A refund the provider declined (failed) names it no more.
    $declined = $stub->reserve($free, $money('10.00'));
    $stub->release($declined['reservation'], 'declined');
    // p262 round 6 (main's rule 1): a payment its gateway collected keeps its method at any time; a Standard payment
    // whose only refund was declined may still change it.
    $freeMoved = [(string) $rowOf($declined['reservation'])['transaction_status'], PaymentLedger::updateIfStatus($free, ['id_order' => $freeOrder, 'id_payment_method' => $otherMethod], 'completed', staff: true)]; // p262 r8 (class B): the staff path
    $stdOrder = $makeOrder('RQ43C', 100.0);
    $std = $payStandard($stdOrder, 'RQ43C', 100.0);
    $stdRefund = PaymentLedger::reserveRefund(paymentId: $std, amount: $money('10.00'));
    PaymentLedger::releaseRefund(reservationId: (int) $stdRefund['reservation'], reason: 'declined');
    $freeMoved[] = PaymentLedger::updateIfStatus($std, ['id_order' => $stdOrder, 'id_payment_method' => $otherMethod], 'completed');

    return [$byUpdate, [$byForm['saved'], $byForm['messages'] === [$sentence]], $byCas, $lowered, $after, $freeMoved];
});
$check(
    '[RQ43] (rev-r3 r3b S) a gateway payment with a held refund of 60.00: staff change the payment\'s method through update(), the payment form and the compare-and-set: refused (the rule\'s sentence names the refund); the payment stays the gateway\'s, its held refund keeps 60.00, and the gateway\'s settle is booked; once its only refund was declined (failed), a gateway payment still keeps its method (round 6, rule 1), a Standard payment may change it',
    $R,
    [false, [false, true], PaymentLedger::WRITE_FAILED, false, ['p262stub', '60.00000000', PaymentLedger::OUTCOME_OK], [PaymentLedger::STATUS_FAILED, PaymentLedger::WRITE_FAILED, PaymentLedger::WRITE_OK]],
);

// [RQ46] (R3-7, the owner's X) a linked refund born settled through the builder's create flips its covered payment.
echo "\n[RQ46] a linked refund created already settled through the builder flips its covered payment, once (R3-7)\n";

$R = $isolated(static function () use ($xStatus, $xMethod, $makeOrder, $money, $run, $status, $db, $p, $model): array {
    $refundedStatus = $xStatus('rq46');
    $method = $xMethod($refundedStatus);
    $moves = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event LIKE 'order.status%'")->loadResult();
    $o = $makeOrder('RQ46', 100.0);
    $pay = (int) PaymentLedger::create(['id_order' => $o, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => '100.00', 'id_payment_method' => $method, 'transaction_id' => 'RQ46-' . $run]);
    $order = $model()->getItem($o);
    $id = PaymentLedger::for($order)->refund()->refundedPayment($pay)->amount($money('100.00'))->completed()->transactionId('rq46-' . $run)->save();
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $o);
    $first = [(int) $id > 0, $status($pay), $moves($o)];
    $again = PaymentLedger::update((int) $id, ['id_order' => $o, 'note' => 'saved again']);
    LedgerSingles::run($db, $o);
    $o2 = $makeOrder('RQ46B', 100.0);
    $pay2nd = (int) PaymentLedger::create(['id_order' => $o2, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => '100.00', 'id_payment_method' => $method, 'transaction_id' => 'RQ46B-' . $run]);
    $partial = PaymentLedger::for($model()->getItem($o2))->refund()->refundedPayment($pay2nd)->amount($money('40.00'))->completed()->transactionId('rq46b-' . $run)->save();
    LedgerSingles::run($db, $o2);

    return [$first, [$again, $status($pay), $moves($o)], [(int) $partial > 0, $status($pay2nd), $moves($o2)]];
});
$check('[RQ46] (rev-r3 r3c) a plugin\'s builder creates a settled refund of 100.00 of a 100.00 payment: the payment is refunded and status_on_refunded fires once; saved again: nothing more; a settled 40.00 that does not cover: the payment stays completed', $R, [[true, 'refunded', 1], [true, 'refunded', 1], [true, 'completed', 0]]);

// MAIN'S B AND C (19 October): a staff resolution of ANY report, the core's or one the gateway listed itself. The
// gateway passes every provider word, naming the report it listed it under ('report_id'); the core matches the
// resolution by the provider id, else by that report: back once for staff, then the resolution stands.
echo "\n[RQ47] a gateway-listed report staff dismissed, passed again with its provider id: back once, then it stands (main's B)\n";

// The settle lane's provider figure (25.00) differs from what its reservation holds (30.00): the resolution is
// matched on the provider's figure.
$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $stub, $pay2, $order2, $money, $run, $reported, $entry, $reportOf, $refundRows, $paymentNotices, $standsLines, $poolOf): array {
    $pid = 'rq47-' . $lane . '-' . $run;
    $listed = 'refund:' . $pid;
    $same = $lane === 'settle' ? '25.00' : '30.00';
    $r = $lane === 'settle' ? $stub->reserve($pay2, $money('30.00')) : null;
    $reported([$pay2 => [$entry($listed, $pid, $money($same), $same, '2026-10-19 12:00', 'settled')]]);
    $listedBlocks = PaymentLedger::refundStartRefusal(orderId: $order2) !== null;
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, $listed, 'staff: the provider shows no such refund')['outcome'];
    $paymentNotices($pay2, true);
    $word = static fn (string $figure): array => $lane === 'settle'
        ? $stub->settle($r['reservation'], $money($figure), $pid, ['final' => true, 'report_id' => $listed])
        : $stub->moved($pay2, $money($figure), ['gateway_moved' => true, 'transaction_id' => $pid, 'report_id' => $listed]);
    // Back once: kept for staff and blocking (on the reservation itself while it is open: nothing reserved twice).
    $back = $word($same);
    // p262 round 5 (R4-1): kept on a row of its own, split off the open reservation (never the reservation itself).
    $once = [$back['outcome'], $back['refund_id'] > 0 && ($r === null || $back['refund_id'] !== $r['reservation']), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $paymentNotices($pay2, false), $poolOf($order2)];
    PaymentLedger::dismissReportedRefund($pay2, $reportOf((int) $back['refund_id']), 'staff checked again: no such refund');
    $paymentNotices($pay2, true);
    $rowsBefore = \count($refundRows($order2));
    $linesBefore = $standsLines($pay2);
    $again = [$word($same), $word($same)];
    $stands = [array_map(static fn (array $a): string => $a['outcome'], $again), \count($refundRows($order2)) - $rowsBefore, PaymentLedger::refundStartRefusal(orderId: $order2), $paymentNotices($pay2, false), $standsLines($pay2) - $linesBefore];
    $reported([]);

    return [$lane, $listedBlocks, $dismissed, $once, $stands];
}), ['settle', 'moved']);
$check(
    '[RQ47] (main B) the gateway lists refund:P (settled), staff dismiss it; the gateway passes P again (settleRefund() on its open reservation of 30.00 at 25.00, final, or refundPayment(gateway_moved) under P at 30.00) naming report_id: back once (UNRECONCILED, blocking, one notice; round 5: on a row of its own, the reservation\'s rest released: 75.00 left, never reserved twice); staff dismiss it again: two identical re-reports answer DUPLICATE, no row, no block, no notice, a WARNING line each',
    $R,
    array_map(static fn (string $lane): array => [$lane, true, PaymentLedger::OUTCOME_RECORDED, [PaymentLedger::OUTCOME_UNRECONCILED, true, true, 1, $lane === 'settle' ? 7500 : 7000], [[PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_DUPLICATE], 0, null, 0, 2]], ['settle', 'moved']),
);

echo "\n[RQ48] the same with no provider id: the report the gateway names matches the resolution (main's B)\n";

$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $stub, $pay2, $order2, $money, $run, $reported, $entry, $reportOf, $refundRows, $paymentNotices, $standsLines, $poolOf): array {
    $listed = 'facts:rq48-' . $lane . '-' . $run;
    $same = $lane === 'settle' ? '25.00' : '30.00';
    $r = $lane !== 'key' ? $stub->reserve($pay2, $money('30.00')) : null;
    $key = $r['key'] ?? ('rq48-' . $run);
    $reported([$pay2 => [$entry($listed, null, $money($same), $same, '2026-10-19 12:30', 'settled')]]);
    $listedBlocks = PaymentLedger::refundStartRefusal(orderId: $order2) !== null;
    $dismissed = PaymentLedger::dismissReportedRefund($pay2, $listed, 'staff: a duplicate of the request\'s own refund')['outcome'];
    $paymentNotices($pay2, true);
    $word = static fn (string $figure): array => $lane === 'settle'
        ? $stub->settle($r['reservation'], $money($figure), null, ['final' => true, 'report_id' => $listed])
        : $stub->moved($pay2, $money($figure), ['gateway_moved' => true, 'request_key' => $key, 'report_id' => $listed]);
    // With neither a provider id nor a request key nothing identifies the word: not booked over the resolution.
    $rowsBare = \count($refundRows($order2));
    $bare = $stub->moved($pay2, $money($same), ['gateway_moved' => true, 'report_id' => $listed]);
    $bare = [$bare['outcome'], \count($refundRows($order2)) - $rowsBare];
    $back = $word($same);
    // p262 round 5 (R4-1): kept on a row of its own, split off the open reservation (never the reservation itself).
    $once = [$back['outcome'], $back['refund_id'] > 0 && ($r === null || $back['refund_id'] !== $r['reservation']), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $paymentNotices($pay2, false), $poolOf($order2)];
    PaymentLedger::dismissReportedRefund($pay2, $reportOf((int) $back['refund_id']), 'staff checked again: a duplicate');
    $paymentNotices($pay2, true);
    $rowsBefore = \count($refundRows($order2));
    $linesBefore = $standsLines($pay2);
    $again = [$word($same), $word($same)];
    $stands = [array_map(static fn (array $a): string => $a['outcome'], $again), \count($refundRows($order2)) - $rowsBefore, PaymentLedger::refundStartRefusal(orderId: $order2), $paymentNotices($pay2, false), $standsLines($pay2) - $linesBefore];
    // Another figure is a new fact: kept, blocking.
    $other = $word('35.00');
    $reported([]);

    return [$lane, $listedBlocks, $dismissed, $bare, $once, $stands, [$other['outcome'], PaymentLedger::refundStartRefusal(orderId: $order2) !== null]];
}), ['settle', 'key', 'key-open']);
$check(
    '[RQ48] (main B, no provider id) the gateway lists an id-less word, staff dismiss it; passed with neither id nor key: REFUSED, nothing written; passed with no id naming report_id (settleRefund() on its open reservation at 25.00, final; refundPayment(gateway_moved, request_key) with nothing under the key, or with the reservation open): back once (UNRECONCILED, blocking, one notice; round 5: on a row of its own, the reservation released: 75.00 left on the 25.00 settle, 70.00 otherwise); dismissed again: two identical re-reports DUPLICATE, nothing written, no block, no notice, a WARNING line each; 35.00 is a new fact: kept, blocking',
    $R,
    array_map(static fn (string $lane): array => [$lane, true, PaymentLedger::OUTCOME_RECORDED, [PaymentLedger::OUTCOME_REFUSED, 0], [PaymentLedger::OUTCOME_UNRECONCILED, true, true, 1, $lane === 'settle' ? 7500 : 7000], [[PaymentLedger::OUTCOME_DUPLICATE, PaymentLedger::OUTCOME_DUPLICATE], 0, null, 0, 2], [PaymentLedger::OUTCOME_UNRECONCILED, true]], ['settle', 'key', 'key-open']),
);

echo "\n[RQ49] a word whose report staff recorded is a duplicate of the row Record booked, with or without a provider id (main's B)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $reported, $entry, $refundRows): array {
    $listed = 'facts:rq49-' . $run;
    $reported([$pay2 => [$entry($listed, null, $money('25.00'), '25.00', '2026-10-19 13:00', 'settled')]]);
    $recorded = PaymentLedger::recordReportedRefund($pay2, $listed);
    $reported([]);
    $rows = \count($refundRows($order2));
    $r = $stub->reserve($pay2, $money('20.00'));
    $words = [
        $stub->moved($pay2, $money('25.00'), ['gateway_moved' => true, 'request_key' => 'rq49-' . $run, 'report_id' => $listed]),
        $stub->settle($r['reservation'], $money('25.00'), null, ['final' => true, 'report_id' => $listed]),
        $stub->moved($pay2, $money('25.00'), ['gateway_moved' => true, 'transaction_id' => 'rq49-later-id-' . $run, 'report_id' => $listed]),
        $stub->moved($pay2, $money('25.00'), ['gateway_moved' => true, 'report_id' => $listed]),
    ];

    return [$recorded['outcome'], array_map(static fn (array $w): array => [$w['outcome'], $w['refund_id'] === $recorded['refund_id']], $words), \count($refundRows($order2)) - $rows];
});
$check(
    '[RQ49] (main B) staff recorded an id-less report of 25.00; the gateway passes that word naming report_id (request_key lane, a settle of a reservation, later with a provider id, with neither): each answers DUPLICATE naming the recorded row, and nothing is written but the one reservation',
    $R,
    [PaymentLedger::OUTCOME_OK, array_fill(0, 4, [PaymentLedger::OUTCOME_DUPLICATE, true]), 1],
);

echo "\n[RQ52] a report staff resolved with no provider id, the word passed later with one: matched by the report (main's B)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $reported, $entry, $reportOf, $refundRows, $standsLines): array {
    $listed = 'facts:rq52-' . $run;
    $pid = 'rq52-id-' . $run;
    $reported([$pay2 => [$entry($listed, null, $money('20.00'), '20.00', '2026-10-19 13:15', 'settled')]]);
    PaymentLedger::dismissReportedRefund($pay2, $listed, 'staff: the provider shows no such refund');
    $reported([]);
    $word = static fn (): array => $stub->moved($pay2, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => $pid, 'report_id' => $listed]);
    $back = $word();
    $once = [$back['outcome'], PaymentLedger::refundStartRefusal(orderId: $order2) !== null, (string) ($refundRows($order2)[\count($refundRows($order2)) - 1][2] ?? '')];
    PaymentLedger::dismissReportedRefund($pay2, $reportOf((int) $back['refund_id']), 'staff checked again: no such refund');
    $rows = \count($refundRows($order2));
    $lines = $standsLines($pay2);
    $again = $word();

    return [$once, [$again['outcome'], \count($refundRows($order2)) - $rows, PaymentLedger::refundStartRefusal(orderId: $order2), $standsLines($pay2) - $lines]];
});
$check('[RQ52] (main B, Klarna) an id-less report of 20.00 dismissed; the gateway then passes the word WITH a provider id, naming the report: back once (UNRECONCILED, blocking, kept under that id, never booked); dismissed again: the same word answers DUPLICATE, nothing written, no block, a WARNING line', $R, [[PaymentLedger::OUTCOME_UNRECONCILED, true, 'rq52-id-' . $run], [PaymentLedger::OUTCOME_DUPLICATE, 0, null, 1]]);

echo "\n[RQ53] the core's own reference of a kept id-less word is never settled over by reference (R3-3, found in round 4)\n";

// What a racing second delivery did when the books refused both words: it reached refundPayment() under the core's
// reference of the first one's kept row. Driven here directly, so no timing decides it.
$R = $isolated(static function () use ($stub, $pay2, $money, $run, $reportsOf, $lostDispute): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    $stub->settle($r['reservation'], $money('40.00'), 'rq53-' . $run, ['final' => true]);
    $lostDispute(paymentId: $pay2, amount: $money('60.00'), reference: 'cb-rq53-' . $run);
    $first = $stub->moved($pay2, $money('5.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);
    $direct = PaymentLedger::refundPayment($pay2, $money('7.00'), ['gateway_moved' => true, 'transaction_id' => PaymentLedger::REFUND_BEYOND_PREFIX . $r['key']]);
    $afterDirect = $reportsOf($pay2);
    $lane = $stub->moved($pay2, $money('7.00'), ['gateway_moved' => true, 'request_key' => $r['key']]);

    return [$first['outcome'], $direct['outcome'], $afterDirect, $lane['outcome'], $reportsOf($pay2)];
});
// Round 8c (REVIEW-c9 R8-1, main's rule): the kept row on beyond:<key> is the key's one refund, however core kept it, so the
// 7.00 through the key's lane is added to it (the latest figure received is what it states), never a second kept row.
$check('[RQ53] the books refuse an id-less 5.00 beyond the decision (kept on beyond:<key>); refundPayment() under that core reference at 7.00 answers DUPLICATE and leaves the kept word at 5.00; the 7.00 through its lane is added to that kept row (R8-1: the key\'s one refund; one report, stating 7.00)', $R, [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_DUPLICATE, [[null, 500, 'settled']], PaymentLedger::OUTCOME_UNRECONCILED, [[null, 700, 'settled']]]);

echo "\n[RQ50] a resolved refund that comes back with a request key raises one notice, not two (main's C)\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $run, $reported, $entry, $paymentNotices, $beyondTold, $unreconciledNotes): array {
    $r = $stub->reserve($pay2, $money('40.00'));
    $stub->settle($r['reservation'], $money('40.00'), 'rq50-a-' . $run, ['final' => true]);
    $pid = 'rq50-b-' . $run;
    $listed = 'refund:' . $pid;
    $reported([$pay2 => [$entry($listed, $pid, $money('15.00'), '15.00', '2026-10-19 13:30', 'settled')]]);
    PaymentLedger::dismissReportedRefund($pay2, $listed, 'staff: not a refund of this request');
    $reported([]);
    $paymentNotices($pay2, true);
    $told = $beyondTold($order2);
    $back = $stub->moved($pay2, $money('15.00'), ['gateway_moved' => true, 'transaction_id' => $pid, 'request_key' => $r['key'], 'report_id' => $listed]);
    $after = $beyondTold($order2);

    return [$back['outcome'], PaymentLedger::refundStartRefusal(orderId: $order2) !== null, [$after[0] - $told[0], $after[1] - $told[1]], $paymentNotices($pay2, false)];
});
$check('[RQ50] (main C) a provider refund staff dismissed comes back under its request key: kept, blocking, and staff are told once (the unreconciled notice): no beyond-the-decision event or notice beside it', $R, [PaymentLedger::OUTCOME_UNRECONCILED, true, [0, 0], 1]);

echo "\n[RQ51] a held word that came back and was then settled still counts as having come back: its second resolution stands (R3-5)\n";

// p262 round 5: a second lane settles at another figure than the hold (55.00): the provider's figure on the row's mark
// is the one the resolution is matched on.
$R = array_map(static fn (string $settledAt) => $isolated(static function () use ($settledAt, $unreconciled, $reportOf, $pay2, $order2, $money, $run, $refundRows, $wonDispute): array {
    $tag = $settledAt === '60.00' ? 'rq51' : 'rq51b';
    [$id, , $chargeback] = $unreconciled($tag);
    PaymentLedger::dismissReportedRefund($pay2, $reportOf($id), 'staff found no such refund at the provider');
    $wonDispute($chargeback);
    // The provider's id of the refund $unreconciled() settled.
    $pid = 'moved-' . $tag . '-' . $run;
    $h = PaymentLedger::holdRefund(reservationId: $id, providerRefundId: $pid, amount: $money('60.00'));
    $s = PaymentLedger::settleRefund(reservationId: $id, amount: $money($settledAt), providerRefundId: $pid, options: ['final' => true]);
    PaymentLedger::dismissReportedRefund($pay2, $reportOf((int) $h['refund_id']), 'staff checked again: no such refund');
    $rows = \count($refundRows($order2));
    $again = PaymentLedger::settleRefund(reservationId: $id, amount: $money($settledAt), providerRefundId: $pid, options: ['final' => true]);

    return [$h['outcome'], $s['outcome'], $again['outcome'], \count($refundRows($order2)) - $rows, PaymentLedger::refundStartRefusal(orderId: $order2)];
}), ['60.00', '55.00']);
$check('[RQ51] dismissed P comes back held (new row), the provider then settles it (marked settled; at 60.00, or at 55.00 below the hold), staff dismiss it again: P re-reported at that figure answers DUPLICATE, no row, no block', $R, array_fill(0, 2, [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_DUPLICATE, 0, null]));

// ROUND 5 (19 October, the final review's blockers R4-1 .. R4-4 and R4-6, and the payments session's P2-55 question):
// each arm red on p262/stage-r4 for the reason it names.
echo "\n[RQ54] a word that comes back on its open reservation is kept apart: other words and the release of the rest work as before (R4-1)\n";

$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $stub, $pay2, $order2, $money, $run, $reported, $entry, $reportsOf, $poolOf): array {
    $pid = 'rq54-' . $lane . '-' . $run;
    $listed = 'refund:' . $pid;
    $r = $stub->reserve($pay2, $money('30.00'));
    $reported([$pay2 => [$entry($listed, $pid, $money('25.00'), '25.00', '2026-10-19 14:00', 'settled')]]);
    PaymentLedger::dismissReportedRefund($pay2, $listed, 'staff: the provider shows no such refund');
    $reported([]);
    // P comes back (not final): kept for staff on a row of its own, the reservation keeps the rest.
    $back = $lane === 'held'
        ? $stub->hold($r['reservation'], $pid, $money('25.00'))
        : $stub->settle($r['reservation'], $money('25.00'), $pid, ['report_id' => $listed]);
    $apart = [$back['outcome'], $back['refund_id'] > 0 && $back['refund_id'] !== $r['reservation'], $reportsOf($pay2)];
    // Then another provider refund on the reservation, or the gateway's release of its unused rest.
    $next = $lane === 'release'
        ? $stub->release($r['reservation'], 'the request closed with its rest unused')
        : $stub->settle($r['reservation'], $money('5.00'), $pid . '-2', []);

    return [$lane, $apart, [$next['outcome'], $next['refund_id'] === $r['reservation']], $reportsOf($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $poolOf($order2)];
}), ['second', 'held', 'release']);
$check(
    '[RQ54] (rev-r4 r4e/r4e2/r4f) refund:P dismissed; P comes back at 25.00 on its open reservation of 30.00: kept for staff on a row of its own (listed, blocking), the reservation keeps 5.00; a second provider refund P2 of 5.00 on the reservation is booked on it (represented); a held P stays listed pending (not overwritten by P2); the gateway\'s release of the rest ends only the 5.00: P stays kept, the block holds, 75.00 left',
    $R,
    [
        ['second', [PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq54-second-' . $run, 2500, 'settled']]], [PaymentLedger::OUTCOME_OK, true], [['rq54-second-' . $run, 2500, 'settled']], true, 7000],
        ['held', [PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq54-held-' . $run, 2500, 'pending']]], [PaymentLedger::OUTCOME_OK, true], [['rq54-held-' . $run, 2500, 'pending']], true, 7000],
        ['release', [PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq54-release-' . $run, 2500, 'settled']]], [PaymentLedger::OUTCOME_RELEASED, true], [['rq54-release-' . $run, 2500, 'settled']], true, 7500],
    ],
);

echo "\n[RQ55] staff resolved a word the provider only held: its later settle comes back once, as settled (R4-2)\n";

$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $reportsOf, $reportOf): array {
    $order = $makeOrder('RQ55', 100.0);
    $pay = $payStub($order, 'RQ55' . ($lane === 'with id' ? 'I' : 'N'), 100.0);
    $hp = $lane === 'with id' ? 'rq55-' . $run : null;

    if ($hp !== null) {
        // r4b idful: the payment set cancelled during the call, the provider holds HP; staff dismiss it; the payment
        // collected again, HP held again (back once); staff dismiss it again.
        $r = $stub->reserve($pay, $money('30.00'));
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $h1 = $stub->hold($r['reservation'], $hp, $money('30.00'));
        PaymentLedger::dismissReportedRefund($pay, $reportOf((int) $h1['refund_id']), 'staff: no such refund at the provider');
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
        $figure = '30.00';
    } else {
        // r4b idless: 20.00 booked with no id; the provider holds 25.00 (kept, pending); dismissed; held again.
        $r = $stub->reserve($pay, $money('50.00'));
        $stub->settle($r['reservation'], $money('20.00'), null, []);
        $h1 = $stub->hold($r['reservation'], null, $money('25.00'));
        PaymentLedger::dismissReportedRefund($pay, $reportOf((int) $h1['refund_id']), 'staff: a duplicate');
        $figure = '25.00';
    }

    $h2 = $stub->hold($r['reservation'], $hp, $money($figure));
    PaymentLedger::dismissReportedRefund($pay, $reportOf((int) $h2['refund_id']), 'staff checked again');
    // The same HOLD again is the word staff resolved twice: it stands.
    $h3 = $stub->hold($r['reservation'], $hp, $money($figure));
    $h3 = [$h3['outcome'], $reportsOf($pay)];
    // The provider now SETTLES it: staff never resolved a settle.
    $back = $stub->settle($r['reservation'], $money($figure), $hp, ['final' => true]);
    $once = [$back['outcome'], $reportsOf($pay), PaymentLedger::refundStartRefusal(orderId: $order) !== null];
    // Resolved as settled now: the same settle again stands.
    PaymentLedger::dismissReportedRefund($pay, $reportOf((int) $back['refund_id']), 'staff: settled, but a duplicate');
    $again = $stub->settle($r['reservation'], $money($figure), $hp, ['final' => true]);

    return [$lane, [$h1['outcome'], $h2['outcome']], $h3, $once, [$again['outcome'], PaymentLedger::refundStartRefusal(orderId: $order)]];
}), ['with id', 'no id']);
$check(
    '[RQ55] (rev-r4 r4b) a held word dismissed, held again (back once), dismissed again; the same hold again stands (DUPLICATE, nothing listed); the provider then SETTLES it at the same figure: back once as a SETTLED report, blocking (never swallowed as a duplicate); once staff resolve the settle, the same settle stands (with and without a provider id)',
    $R,
    [
        ['with id', [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED], [PaymentLedger::OUTCOME_DUPLICATE, []], [PaymentLedger::OUTCOME_UNRECONCILED, [['rq55-' . $run, 3000, 'settled']], true], [PaymentLedger::OUTCOME_DUPLICATE, null]],
        ['no id', [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED], [PaymentLedger::OUTCOME_DUPLICATE, []], [PaymentLedger::OUTCOME_UNRECONCILED, [[null, 2500, 'settled']], true], [PaymentLedger::OUTCOME_DUPLICATE, null]],
    ],
);

echo "\n[RQ56] a payment's recorded plugin type does not move without its method id: S and H hold after any save (R4-3)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $money, $run, $form, $db, $p): array {
    $order = $makeOrder('RQ56', 100.0);
    // The stub's payment names the Standard method's id with the stub's own type: what a payment whose method row was
    // later edited to another plugin type looks like.
    $pay = $payStub($order, 'RQ56', 100.0);
    $typeOf = static fn (int $id): string => (string) $db->setQuery("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
    $method = (int) $db->setQuery("SELECT id_payment_method FROM `{$p}alfa_order_payments` WHERE id = {$pay}")->loadResult();
    $r = $stub->reserve($pay, $money('60.00'));
    $stub->hold($r['reservation'], 'rq56-' . $run);
    // Saves that post the payment's own method id: the payment form (a note), update() and the compare-and-set.
    $saves = [
        $form(['id' => $pay, 'id_order' => $order, 'id_payment_method' => $method, 'note' => 'rq56: a note'])['saved'],
        PaymentLedger::update($pay, ['id_order' => $order, 'id_payment_method' => $method, 'note' => 'rq56: update']),
        PaymentLedger::updateIfStatus($pay, ['id_order' => $order, 'id_payment_method' => $method, 'note' => 'rq56: compare-and-set'], 'completed'),
    ];
    $type = $typeOf($pay);
    $lowered = PaymentLedger::update($r['reservation'], ['id_order' => $order, 'amount' => '10.00'], staff: true); // p262 r8 (class B): the staff path
    $settled = $stub->settle($r['reservation'], $money('60.00'), 'rq56-' . $run, ['final' => true]);
    $start = PaymentLedger::refundPayment($pay, $money('90.00'));

    return [$saves, $type, $lowered, $settled['outcome'], $start['outcome']];
});
$check('[RQ56] (rev-r4 r4a) a gateway payment with a held 60.00 is saved posting its own method id (form, update(), compare-and-set): saved, its type stays the gateway\'s; staff still cannot lower the held refund (S), the gateway\'s settle is booked (H), a 90.00 start is refused: never 150.00 out of 100.00', $R, [[true, true, PaymentLedger::WRITE_OK], 'p262stub', false, PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_NOT_REFUNDABLE]);

echo "\n[RQ57] a late hold after a settle never turns the money moved back into a hold (R4-4)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $money, $run, $reportsOf, $staffCancel, $rowOf): array {
    $order = $makeOrder('RQ57', 100.0);
    $pay = $payStub($order, 'RQ57', 100.0);
    $pid = 'rq57-' . $run;
    $r = $stub->reserve($pay, $money('30.00'));
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $settled = $stub->settle($r['reservation'], $money('30.00'), $pid, ['final' => true]);
    // Webhooks are not ordered: a pending event after the succeeded one.
    $late = $stub->hold($r['reservation'], $pid, $money('30.00'));
    $listed = $reportsOf($pay);
    $whileCancelled = $staffCancel($r['reservation'], $order)['saved'];
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    $collected = $staffCancel($r['reservation'], $order)['saved'];
    $start = PaymentLedger::refundPayment($pay, $money('100.00'));

    return [$settled['outcome'], $late['outcome'], $listed, $whileCancelled, $collected, $rowOf($r['reservation'])['transaction_status'], $start['outcome'] === PaymentLedger::OUTCOME_OK];
});
$check('[RQ57] (rev-r4 r4g) the payment set cancelled, the provider settles P (kept, listed settled); a late hold of P: still listed settled; staff cancel refused while the payment is cancelled and once it is collected again; the row stays; a 100.00 start is not booked: never 130.00 out of 100.00', $R, [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED, [['rq57-' . $run, 3000, 'settled']], false, false, 'pending', false]);

echo "\n[RQ58] staff never settle a gateway payment's pending refund: the provider's word does (R4-6, main's route (a))\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $money, $run, $form, $restSettle, $rowOf, $db, $p, $xStatus, $xMethod, $status): array {
    $order = $makeOrder('RQ58', 100.0);
    $pay = $payStub($order, 'RQ58', 100.0);
    $pid = 'rq58-' . $run;
    $r = $stub->reserve($pay, $money('60.00'));
    $stub->hold($r['reservation'], $pid);
    $sentence = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', $r['reservation']), ENT_QUOTES, 'UTF-8');
    $byForm = $form(['id' => $r['reservation'], 'id_order' => $order, 'transaction_status' => 'completed']);
    $byRest = $restSettle($order, $r['reservation'], ['to_status' => 'completed']);
    $byUpdate = PaymentLedger::update($r['reservation'], ['id_order' => $order, 'transaction_status' => 'refunded'], staff: true); // p262 r8 (class B): the staff path
    $still = $rowOf($r['reservation'])['transaction_status'];
    // The provider completes it at its own figure: the books hold that figure.
    $provider = $stub->settle($r['reservation'], $money('59.50'), $pid, ['final' => true]);
    $books = (string) $db->setQuery("SELECT SUM(amount) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();
    // A Standard payment's pending refund: staff settle it as before, and its payment is refunded (X).
    $method = $xMethod($xStatus('rq58'));
    $o2 = $makeOrder('RQ58B', 100.0);
    $std = (int) PaymentLedger::create(['id_order' => $o2, 'payment_type' => 'payment', 'transaction_status' => 'completed', 'amount' => '100.00', 'id_payment_method' => $method, 'transaction_id' => 'RQ58B-' . $run]);
    $pending = (int) PaymentLedger::create(['id_order' => $o2, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '100.00', 'id_refunded_payment' => $std, 'id_payment_method' => $method]);
    $standard = $form(['id' => $pending, 'id_order' => $o2, 'transaction_status' => 'completed']);
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $o2);

    return [[$byForm['saved'], $byForm['messages'] === [$sentence]], [$byRest['code'], str_contains($byRest['message'], 'payment provider')], $byUpdate, $still, $provider['outcome'], $books, [$standard['saved'], $status($std)]];
});
$check('[RQ58] (rev-r4 r4h) a gateway payment\'s refund held under P (60.00): staff set it completed in the payment form, the REST settle verb and update(): refused (the rule\'s sentence; REST 422), it stays pending; the provider completes P at 59.50: booked, the books hold 59.50; a Standard payment\'s pending refund is still settled by staff and its payment refunded', $R, [[false, true], [422, true], false, 'pending', PaymentLedger::OUTCOME_OK, '59.50000000', [true, 'refunded']]);

echo "\n[RQ59] a plugin's compare-and-set fails a settled refund inside a staff request: written, and its payment re-evaluated (P2-55)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $money, $run, $app, $superId, $status, $rowOf, $db, $p): array {
    $order = $makeOrder('RQ59', 100.0);
    $pay = $payStub($order, 'RQ59', 100.0);
    $r = $stub->reserve($pay, $money('100.00'));
    $booked = $stub->settle($r['reservation'], $money('100.00'), 'rq59-' . $run, ['final' => true]);
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $order);
    $refund = (int) $booked['refund_id'];
    $before = [$status($pay), (string) $rowOf($refund)['transaction_status']];
    $moves = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order} AND event LIKE 'order.status%'")->loadResult();
    $movesBefore = $moves();
    // The provider says the booked refund failed; its plugin marks it failed through the compare-and-set while a staff
    // user's request runs (Check with provider).
    $app->loadIdentity(new User($superId));

    try {
        $verdict = PaymentLedger::load($refund)->expectStatus($before[1])->failed()->saveVerdict();
    } finally {
        $app->loadIdentity(new User(0));
    }

    LedgerSingles::run($db, $order);
    $reevaluated = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order} AND event = " . $db->quote(PaymentLedger::EVENT_REFUND_REEVALUATED))->loadResult();

    return [$booked['outcome'], $before[0], $verdict, (string) $rowOf($refund)['transaction_status'], $status($pay), $reevaluated, $moves() - $movesBefore];
});
$check('[RQ59] (payments session) a gateway refund of 100.00 booked, its payment refunded; the plugin\'s compare-and-set ->failed() inside a staff user\'s request: written (never refused as a staff settle), and the payment is set back to completed by P2-55 (one re-evaluation entry, no status automation)', $R, [PaymentLedger::OUTCOME_OK, 'refunded', PaymentLedger::WRITE_OK, 'failed', 'completed', 1, 0]);

echo "\n[RQ60] a held report staff resolved while its reservation carries the provider id: the reservation ends with the resolution; the settle is never booked over it (payments lane B)\n";

$R = array_map(static fn (array $lane) => $isolated(static function () use ($lane, $stub, $pay2, $order2, $money, $run, $reported, $reportsOf, $rowOf, $shopCurrency, $db, $p): array {
    [$resolution, $door, $figure] = $lane;
    $pid = 'rq60-' . $resolution . '-' . $door . '-' . $figure . '-' . $run;
    $listed = 'refund:' . $pid;
    $settledSum = static fn (): string => (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay2} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();
    // A refund already in the books that staff may reconcile the report to.
    $earlier = $resolution === 'reconcile' ? (int) PaymentLedger::refundPayment($pay2, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'rq60-earlier-' . $run])['refund_id'] : 0;
    $r = $stub->reserve($pay2, $money('30.00'));
    $stub->hold($r['reservation'], $pid);
    // The gateway lists the held refund with no exact amount in the order's currency: not absorbed by the
    // reservation that carries its id, so staff may resolve it.
    $foreign = $shopCurrency->getCode() === 'USD' ? 'GBP' : 'USD';
    P262StubGateway::$ignoreBooks = true;
    $reported([$pay2 => [['reportId' => $listed, 'id' => $pid, 'amount' => null, 'providerAmount' => '30.00', 'providerCurrency' => $foreign, 'reportedOn' => '2026-10-19 15:00', 'status' => 'pending']]]);
    $resolved = $resolution === 'reconcile'
        ? PaymentLedger::reconcileReportedRefund($pay2, $listed, $earlier, 'staff: it is the refund already booked')
        : PaymentLedger::dismissReportedRefund($pay2, $listed, 'staff: not a refund of this payment');
    $reported([]);
    P262StubGateway::$ignoreBooks = false;
    $ended = (string) $rowOf($r['reservation'])['transaction_status'];
    $before = $settledSum();
    $word = $door === 'settle'
        ? $stub->settle($r['reservation'], $money($figure), $pid, ['final' => true, 'report_id' => $listed])
        : $stub->moved($pay2, $money($figure), ['gateway_moved' => true, 'transaction_id' => $pid, 'report_id' => $listed]);

    return [$lane, $resolved['outcome'], $ended, $word['outcome'], $resolution === 'reconcile' && $figure === '30.00' ? $word['refund_id'] === $earlier : $word['refund_id'] > 0, $reportsOf($pay2), PaymentLedger::refundStartRefusal(orderId: $order2) !== null, $settledSum() === $before];
}), [['dismiss', 'settle', '30.00'], ['dismiss', 'moved', '30.00'], ['reconcile', 'settle', '30.00'], ['reconcile', 'moved', '30.00'], ['reconcile', 'settle', '35.00'], ['reconcile', 'moved', '35.00']]);
$check(
    '[RQ60] (payments lane B) a reservation held under P; the gateway lists P pending with no exact amount; staff dismiss it, or reconcile it to a refund of 30.00 already booked: the reservation is released with the resolution; then the provider settles P (settleRefund() on the reservation, or refundPayment(gateway_moved) under P, with report_id): dismissed -> back once as a settled report (UNRECONCILED, blocking); reconciled at that refund\'s figure -> DUPLICATE naming it; reconciled at another figure -> kept for staff (UNRECONCILED, blocking); never booked',
    $R,
    [
        [['dismiss', 'settle', '30.00'], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq60-dismiss-settle-30.00-' . $run, 3000, 'settled']], true, true],
        [['dismiss', 'moved', '30.00'], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq60-dismiss-moved-30.00-' . $run, 3000, 'settled']], true, true],
        [['reconcile', 'settle', '30.00'], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_DUPLICATE, true, [], false, true],
        [['reconcile', 'moved', '30.00'], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_DUPLICATE, true, [], false, true],
        [['reconcile', 'settle', '35.00'], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq60-reconcile-settle-35.00-' . $run, 3500, 'settled']], true, true],
        [['reconcile', 'moved', '35.00'], PaymentLedger::OUTCOME_RECORDED, 'cancelled', PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq60-reconcile-moved-35.00-' . $run, 3500, 'settled']], true, true],
    ],
);
P262StubGateway::$ignoreBooks = false;

// ROUND 6 (20 October, the focused check's R5-1 .. R5-3 and main's H rule): each arm red on p262/stage-r5.
echo "\n[RQ61] a late hold never re-figures a word the provider already settled (R5-1)\n";

$R = array_map(static fn (array $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $reportsOf, $rowOf, $poolOf): array {
    [$figure, $mode] = $lane;
    $order = $makeOrder('RQ61', 100.0);
    $pay = $payStub($order, 'RQ61' . $mode . $figure, 100.0);
    $pid = 'rq61-' . $mode . '-' . $figure . '-' . $run;
    $r = $stub->reserve($pay, $money('30.00'));
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $settled = $stub->settle($r['reservation'], $money('30.00'), $pid, ['final' => true]);

    if ($mode === 'collected') {
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    }

    $late = $stub->hold($r['reservation'], $pid, $money($figure));
    $after = [$late['outcome'], (string) $rowOf($r['reservation'])['amount'], $reportsOf($pay)];
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    $recorded = PaymentLedger::recordReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . $r['reservation']);
    $again = $stub->settle($r['reservation'], $money('30.00'), $pid, ['final' => true]);

    return [$lane, $settled['outcome'], $after, [$recorded['outcome'], (string) $rowOf($r['reservation'])['amount'], $poolOf($order)], $again['outcome']];
}), [['28.00', 'cancelled'], ['32.00', 'cancelled'], ['28.00', 'collected'], ['32.00', 'collected']]);
$check(
    '[RQ61] (rev-r5 r5a) the payment set cancelled, the provider settles P at 30.00 (kept, listed settled); a late HOLD of P at 28.00 or 32.00 (the payment still cancelled, or collected first): nothing written, the row keeps 30.00, listed 30.00 settled; collected, Record this refund books 30.00 (70.00 left); the provider\'s next settle is a duplicate of it',
    $R,
    array_map(static fn (array $lane): array => [$lane, PaymentLedger::OUTCOME_UNRECONCILED, [PaymentLedger::OUTCOME_UNRECONCILED, '30.00000000', [['rq61-' . $lane[1] . '-' . $lane[0] . '-' . $run, 3000, 'settled']]], [PaymentLedger::OUTCOME_OK, '30.00000000', 7000], PaymentLedger::OUTCOME_DUPLICATE], [['28.00', 'cancelled'], ['32.00', 'cancelled'], ['28.00', 'collected'], ['32.00', 'collected']]),
);

echo "\n[RQ62] a reconcile stands only while the refund it names is settled (R5-2)\n";

$R = array_map(static fn (array $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $reported, $entry, $reportsOf, $poolOf, $form): array {
    [$door, $failed] = $lane;
    $order = $makeOrder('RQ62', 100.0);
    $pay = $payStub($order, 'RQ62' . $door . ($failed ? 'F' : 'S'), 100.0);
    $pid = 'rq62-' . $door . '-' . ($failed ? 'f' : 's') . '-' . $run;
    $listed = 'refund:' . $pid;
    $x = (int) PaymentLedger::refundPayment($pay, $money('25.00'), ['gateway_moved' => true, 'transaction_id' => 'rq62-x-' . $pid])['refund_id'];
    $reported([$pay => [$entry($listed, $pid, $money('25.00'), '25.00', '2026-10-20 09:00', 'settled')]]);
    $reconciled = PaymentLedger::reconcileReportedRefund($pay, $listed, $x, 'staff: it is the refund already booked')['outcome'];
    $reported([]);
    // Staff correct #X to failed (rule 7 allows it), or leave it standing.
    $corrected = $failed ? $form(['id' => $x, 'id_order' => $order, 'transaction_status' => 'failed'])['saved'] : null;
    $r = $door === 'settle' ? $stub->reserve($pay, $money('25.00')) : null;
    $word = $door === 'settle'
        ? $stub->settle($r['reservation'], $money('25.00'), $pid, ['final' => true, 'report_id' => $listed])
        : $stub->moved($pay, $money('25.00'), ['gateway_moved' => true, 'transaction_id' => $pid, 'report_id' => $listed]);

    return [$lane, $reconciled, $corrected, $word['outcome'], $word['refund_id'] === $x, $reportsOf($pay), PaymentLedger::refundStartRefusal(orderId: $order) !== null, $poolOf($order)];
}), [['moved', true], ['settle', true], ['moved', false], ['settle', false]]);
$check(
    '[RQ62] (rev-r5 r5b) staff reconcile refund:P (25.00) to #X 25.00; #X set failed in the payment form: the provider\'s P at 25.00 (refundPayment(gateway_moved) or settleRefund() on a reservation, with report_id) comes back once for staff (UNRECONCILED, listed settled, blocking, 75.00 left), never DUPLICATE; with #X still settled: DUPLICATE naming #X (75.00 left; 50.00 while the gateway\'s own reservation is not released yet)',
    $R,
    [
        [['moved', true], PaymentLedger::OUTCOME_RECORDED, true, PaymentLedger::OUTCOME_UNRECONCILED, false, [['rq62-moved-f-' . $run, 2500, 'settled']], true, 7500],
        [['settle', true], PaymentLedger::OUTCOME_RECORDED, true, PaymentLedger::OUTCOME_UNRECONCILED, false, [['rq62-settle-f-' . $run, 2500, 'settled']], true, 7500],
        [['moved', false], PaymentLedger::OUTCOME_RECORDED, null, PaymentLedger::OUTCOME_DUPLICATE, true, [], false, 7500],
        // The gateway's own reservation stays until it releases it, the refund being booked elsewhere (its duty).
        [['settle', false], PaymentLedger::OUTCOME_RECORDED, null, PaymentLedger::OUTCOME_DUPLICATE, true, [], false, 5000],
    ],
);

echo "\n[RQ63] staff never settle a gateway payment's refund, also by reviving one they set failed (R5-3)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $payStandard, $money, $run, $form, $restSettle, $rowOf, $status, $db, $p): array {
    $order = $makeOrder('RQ63', 100.0);
    $pay = $payStub($order, 'RQ63', 100.0);
    $pid = 'rq63-' . $run;
    $r = $stub->reserve($pay, $money('60.00'));
    $stub->hold($r['reservation'], $pid);
    $sentence = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', $r['reservation']), ENT_QUOTES, 'UTF-8');
    $direct = $form(['id' => $r['reservation'], 'id_order' => $order, 'transaction_status' => 'completed'])['saved'];
    $failed = $form(['id' => $r['reservation'], 'id_order' => $order, 'transaction_status' => 'failed'])['saved'];
    $revived = $form(['id' => $r['reservation'], 'id_order' => $order, 'transaction_status' => 'completed']);
    $byUpdate = PaymentLedger::update($r['reservation'], ['id_order' => $order, 'transaction_status' => 'refunded'], staff: true); // p262 r8 (class B): the staff path
    $byRest = $restSettle($order, $r['reservation'], ['to_status' => 'completed']);
    $still = (string) $rowOf($r['reservation'])['transaction_status'];
    // The provider's own word books its figure.
    $provider = $stub->moved($pay, $money('59.50'), ['gateway_moved' => true, 'transaction_id' => $pid]);
    $books = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();
    // A Standard payment's failed refund is still revived by staff, and its payment refunded (X).
    $o2 = $makeOrder('RQ63B', 100.0);
    $std = $payStandard($o2, 'RQ63B', 100.0);
    $refund = (int) PaymentLedger::create(['id_order' => $o2, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '100.00', 'id_refunded_payment' => $std, 'id_payment_method' => (int) $db->setQuery("SELECT id_payment_method FROM `{$p}alfa_order_payments` WHERE id = {$std}")->loadResult()]);
    $stdFailed = $form(['id' => $refund, 'id_order' => $o2, 'transaction_status' => 'failed'])['saved'];
    $stdRevived = $form(['id' => $refund, 'id_order' => $o2, 'transaction_status' => 'completed'])['saved'];
    // The flip and the order move a ledger write owes are singles run after the outermost
    // commit; inside this rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $o2);

    return [[$direct, $failed, $revived['saved'], $revived['messages'] === [$sentence], $byUpdate, $byRest['code']], $still, $provider['outcome'], $books, [$stdFailed, $stdRevived, $status($std)]];
});
$check('[RQ63] (rev-r5 r5d) a gateway payment\'s refund held under P (60.00): staff settle refused; staff set it failed (allowed), then completed: refused with the rule\'s sentence (form, update(), REST 422); it stays failed; the provider\'s 59.50 is booked: the books hold 59.50; a Standard payment\'s failed refund is still revived by staff and its payment refunded', $R, [[false, true, false, true, false, 422], 'failed', PaymentLedger::OUTCOME_OK, '59.50000000', [true, true, 'refunded']]);

echo "\n[RQ64] a payment its gateway collected keeps its method (main's rule 1); money moved on a payment not the gateway's own is kept, never refused (main's H rule)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $payStandard, $money, $run, $form, $xStatus, $xMethod, $db, $p, $methodId, $reportsOf): array {
    $order = $makeOrder('RQ64', 100.0);
    $pay = $payStub($order, 'RQ64', 100.0);
    $other = $xMethod($xStatus('rq64'));
    $typeOf = static fn (int $id): string => (string) $db->setQuery("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
    // A completed gateway payment with no refund at all (rev-r5 N1): re-methoding it is refused.
    $sentence = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_METHOD_GATEWAY_FIXED', $pay, 'p262stub'), ENT_QUOTES, 'UTF-8');
    $byForm = $form(['id' => $pay, 'id_order' => $order, 'id_payment_method' => $other]);
    $byCas = PaymentLedger::updateIfStatus($pay, ['id_order' => $order, 'id_payment_method' => $other], 'completed', staff: true); // p262 r8 (class B): the staff path
    $gateway = [$byForm['saved'], $byForm['messages'] === [$sentence], $byCas, $typeOf($pay)];
    // A Standard payment may change its method; so may a gateway checkout attempt still pending with no provider id
    // (nothing at the provider names it yet); one that carries the provider's id may not.
    $o2 = $makeOrder('RQ64S', 100.0);
    $std = $payStandard($o2, 'RQ64S', 100.0);
    // Each attempt on an order of its own (the order's collected payments do not judge it).
    $attempt = static function (?string $providerId) use ($makeOrder, $methodId, $db, $p): array {
        $o = $makeOrder('RQ64A', 100.0);
        $id = (int) PaymentLedger::create(['id_order' => $o, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => '50.00', 'id_payment_method' => $methodId]);
        $db->setQuery("UPDATE `{$p}alfa_order_payments` SET payment_method_type = 'p262stub', transaction_id = " . ($providerId === null ? 'NULL' : $db->quote($providerId)) . " WHERE id = {$id}")->execute();

        return [$o, $id];
    };
    [$bareOrder, $bare] = $attempt(null);
    [$namedOrder, $named] = $attempt('rq64-attempt-' . $run);
    $others = [
        PaymentLedger::update($std, ['id_order' => $o2, 'id_payment_method' => $other]),
        PaymentLedger::update($bare, ['id_order' => $bareOrder, 'id_payment_method' => $other]),
        PaymentLedger::update($named, ['id_order' => $namedOrder, 'id_payment_method' => $other], staff: true),
    ];
    // H, defence in depth: the stub's provider moved money on the Standard payment (not the stub's own): kept for staff
    // on every lane, refund_id always the kept row; a reservation and a release by the stub stay refused.
    $pid = 'rq64-' . $run;
    $words = [
        $stub->moved($std, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $pid]),
        $stub->moved($std, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $pid]),
        $stub->moved($std, $money('20.00'), ['gateway_moved' => true, 'request_key' => 'rq64-k-' . $run]),
        $stub->moved($std, $money('10.00'), ['gateway_moved' => true]),
    ];
    $core = PaymentLedger::reserveRefund(paymentId: $std, amount: $money('5.00'));
    $kept = [
        array_map(static fn (array $w): array => [$w['outcome'], $w['refund_id'] > 0], $words),
        $words[1]['refund_id'] === $words[0]['refund_id'],
        \count($reportsOf($std)),
        PaymentLedger::refundStartRefusal(orderId: $o2) !== null,
        $stub->reserve($std, $money('5.00'))['outcome'],
        $stub->release((int) $core['reservation'], 'not mine')['outcome'],
    ];

    return [$gateway, $others, $kept];
});
$check(
    '[RQ64] (main\'s rule 1) a completed gateway payment with no refund: re-methoding refused (form with the rule\'s sentence, compare-and-set), its type stays the gateway\'s; a Standard payment and a pending gateway attempt with no provider id may change method, an attempt carrying the provider\'s id may not; (main\'s H rule) the stub\'s money moved on the Standard payment is kept for staff on every lane (refund_id the kept row, the same word the same row), listed and blocking; the stub\'s reservation and release there: REFUSED',
    $R,
    [
        [false, true, PaymentLedger::WRITE_FAILED, 'p262stub'],
        [true, true, false],
        [array_fill(0, 4, [PaymentLedger::OUTCOME_UNRECONCILED, true]), true, 3, true, PaymentLedger::OUTCOME_REFUSED, PaymentLedger::OUTCOME_REFUSED],
    ],
);

echo "\n[RQ65] a gateway that sends no refund id, key or report: what core answers to the same booking twice (pin for the payments session)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $money, $run, $reported, $entry, $refundRows): array {
    $order = $makeOrder('RQ65', 100.0);
    $pay = $payStub($order, 'RQ65', 100.0);
    // The bare lane: refundPayment(gateway_moved) with no transaction_id, request_key or report_id, twice.
    $bare = [$stub->moved($pay, $money('30.00'), ['gateway_moved' => true])['outcome'], $stub->moved($pay, $money('30.00'), ['gateway_moved' => true])['outcome'], \count($refundRows($order))];
    // The way out: the gateway lists the id-less refund; staff Record it, then click Record again.
    $o2 = $makeOrder('RQ65B', 100.0);
    $pay2nd = $payStub($o2, 'RQ65B', 100.0);
    $listed = 'facts:rq65-' . $run;
    $reported([$pay2nd => [$entry($listed, null, $money('30.00'), '30.00', '2026-10-20 10:00', 'settled')]]);
    $blocked = PaymentLedger::refundStartRefusal(orderId: $o2) !== null;
    $first = PaymentLedger::recordReportedRefund($pay2nd, $listed)['outcome'];
    $second = PaymentLedger::recordReportedRefund($pay2nd, $listed)['outcome'];
    $reported([]);

    return [$bare, [$blocked, $first, $second, \count($refundRows($o2))]];
});
$check('[RQ65] (pin, Cardlink) the same bare gateway_moved booking twice books twice (the bare lane is not idempotent: API point 9); the way out instead: a listed id-less refund blocks, Record books it once, a second Record answers DUPLICATE (one row)', $R, [[PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, 2], [true, PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, 1]]);

echo "\n[RQ66] the contract gateways read: OUTCOME_UNRECONCILED carries refund_id > 0 exactly when core kept a row it lists (pin)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $payStandard, $money, $run, $lostDispute): array {
    $listedRows = static fn (int $paymentId): array => array_values(array_map(
        static fn (array $r): int => (int) substr($r['reportId'], \strlen(PaymentLedger::REPORT_RESERVATION_PREFIX)),
        array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($paymentId)['refunds'], static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX)),
    ));
    // H kept: the stub's provider moved money on a Standard payment: core keeps a row, lists it, blocks.
    $o1 = $makeOrder('RQ66H', 100.0);
    $std = $payStandard($o1, 'RQ66H', 100.0);
    $kept = $stub->moved($std, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'rq66-h-' . $run]);
    // Refused by the books with no row: 50.00 of the stub's own payment charged back; its provider's refund of 60.00
    // under an id, with no request key: core keeps nothing and lists nothing (the gateway keeps listing its word).
    $o2 = $makeOrder('RQ66B', 100.0);
    $pay = $payStub($o2, 'RQ66B', 100.0);
    $lostDispute(paymentId: $pay, amount: $money('50.00'), reference: 'cb-rq66-' . $run);
    $refused = $stub->moved($pay, $money('60.00'), ['gateway_moved' => true, 'transaction_id' => 'rq66-b-' . $run]);

    return [
        [$kept['outcome'], $kept['refund_id'] > 0, $listedRows($std) === [(int) $kept['refund_id']], PaymentLedger::refundStartRefusal(orderId: $o1) !== null],
        [$refused['outcome'], $refused['refund_id'] > 0, $listedRows($pay) === [(int) $refused['refund_id']], PaymentLedger::refundStartRefusal(orderId: $o2) !== null],
    ];
});
// The same for the books' refusal under the order's lock: [RC10]. refund_id 0 is left for a write that failed.
$check('[RQ66] (pin, payments lane B) H kept: UNRECONCILED, refund_id > 0, that row listed as the core\'s report and blocking; a gateway_moved word the books refuse (a chargeback meanwhile), with no request key: kept the same way (round 6, main: kept, not refused)', $R, [[PaymentLedger::OUTCOME_UNRECONCILED, true, true, true], [PaymentLedger::OUTCOME_UNRECONCILED, true, true, true]]);

echo "\n[RQ67] money moved that the books refuse is kept, never refused, on every lane of refundPayment(gateway_moved) (main, round 6)\n";

$R = array_map(static fn (array $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $refundRows, $reportsOf, $lostDispute, $wonDispute): array {
    [$word, $then] = $lane;
    $order = $makeOrder('RQ67', 100.0);
    $pay = $payStub($order, 'RQ67' . $word . $then, 100.0);
    // 50.00 charged back: the books have 50.00 of room; the provider moved 60.00.
    $chargeback = $lostDispute(paymentId: $pay, amount: $money('50.00'), reference: 'cb-rq67-' . $word . $then . '-' . $run);
    $options = ['gateway_moved' => true] + ($word === 'with id' ? ['transaction_id' => 'rq67-' . $then . '-' . $run] : []);
    $first = $stub->moved($pay, $money('60.00'), $options);
    $kept = [$first['outcome'], $first['refund_id'] > 0, \count($reportsOf($pay)), PaymentLedger::refundStartRefusal(orderId: $order) !== null];
    // The same word again (a repeat record click): the same row.
    $repeat = $stub->moved($pay, $money('60.00'), $options);
    $rows = \count($refundRows($order));
    // The dispute is won: the books have room again; staff Record this refund, or the gateway's retry, books the kept row.
    $wonDispute($chargeback);
    $booked = $then === 'record'
        ? PaymentLedger::recordReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $first['refund_id'])
        : $stub->moved($pay, $money('60.00'), $options);

    return [$lane, $kept, [$repeat['outcome'], $repeat['refund_id'] === $first['refund_id'], $rows], [$booked['outcome'], $booked['refund_id'] === $first['refund_id'], \count($refundRows($order)), PaymentLedger::refundStartRefusal(orderId: $order)]];
}), [['bare', 'record'], ['bare', 'retry'], ['with id', 'record'], ['with id', 'retry']]);
$check(
    '[RQ67] (main, Cardlink) 50.00 of a 100.00 payment charged back; the gateway books 60.00 it moved with refundPayment(gateway_moved) (no id, no key; or under its id): kept for staff (UNRECONCILED, refund_id > 0, listed, blocking); the same word again: the same row; the chargeback reversed, Record this refund or the gateway\'s retry books that row (one row, the block ends)',
    $R,
    array_map(static fn (array $lane): array => [$lane, [PaymentLedger::OUTCOME_UNRECONCILED, true, 1, true], [PaymentLedger::OUTCOME_UNRECONCILED, true, 1], [PaymentLedger::OUTCOME_OK, true, 1, null]], [['bare', 'record'], ['bare', 'retry'], ['with id', 'record'], ['with id', 'retry']]),
);

echo "\n[RQ68] a word the books already hold under its id stays a duplicate of that row, also when the books are full (pin, payments Stripe F9)\n";

$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $refundRows, $lostDispute): array {
    $order = $makeOrder('RQ68', 100.0);
    $pay = $payStub($order, 'RQ68' . $lane, 100.0);
    $x = 'rq68-' . $lane . '-' . $run;
    $figure = $lane === 'refunded' ? '100.00' : '60.00';
    $booked = $stub->moved($pay, $money($figure), ['gateway_moved' => true, 'transaction_id' => $x]);

    if ($lane === 'full') {
        // The rest of the payment charged back: no room left in the books.
        $lostDispute(paymentId: $pay, amount: $money('40.00'), reference: 'cb-rq68-' . $run);
    }

    $rows = \count($refundRows($order));
    $again = $stub->moved($pay, $money($figure), ['gateway_moved' => true, 'transaction_id' => $x]);

    // The duplicate names the booked row in its reason (refund_id is that row on the kept path, 0 on the 2.0 lane).
    return [$lane, $booked['outcome'], $again['outcome'], str_contains($again['reason'], 'refund row #' . $booked['refund_id']), \count($refundRows($order)) - $rows];
}), ['full', 'refunded']);
$check('[RQ68] (pin) the gateway booked 60.00 under X (the payment\'s rest then charged back: no room), or 100.00 (the payment refunded); the same word under X again: DUPLICATE naming the booked row, no new row (the duplicate is decided before the books\' refusal)', $R, [['full', PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, true, 0], ['refunded', PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE, true, 0]]);

// ROUND 7 (20 October, the round-6 focused check's R6-1 .. R6-3): each arm red on p262/stage-r6. Queue comparisons:
// the core's error and warning sentences only ($form).
echo "\n[RQ69] refundPayment(gateway_moved) under a held reservation's id, the payment not collected or refunded: the reservation keeps the word, marked and listed (R6-1)\n";

$R = array_map(static fn (string $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $reportsOf, $staffCancel, $status): array {
    $order = $makeOrder('RQ69', 100.0);
    $pay = $payStub($order, 'RQ69' . $lane, 100.0);
    $pid = 'rq69-' . $lane . '-' . $run;
    $r = $stub->reserve($pay, $money('30.00'));

    if ($lane === 'held while cancelled') {
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->hold($r['reservation'], $pid);
    } else {
        $stub->hold($r['reservation'], $pid);

        if ($lane === 'refunded') {
            // Two other provider refunds took the whole payment: it is refunded.
            $stub->moved($pay, $money('70.00'), ['gateway_moved' => true, 'transaction_id' => $pid . '-2']);
            $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $pid . '-3']);
        } else {
            PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => $lane]);
        }
    }

    $word = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => $pid]);
    $kept = [$word['outcome'], $word['refund_id'] === $r['reservation'], $reportsOf($pay), PaymentLedger::refundStartRefusal(orderId: $order) !== null];

    if ($lane !== 'refunded') {
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    }

    $cancel = $staffCancel($r['reservation'], $order)['saved'];
    $start = PaymentLedger::refundPayment($pay, $money('100.00'));

    return [$lane, $kept, $cancel, $start['outcome'] === PaymentLedger::OUTCOME_OK, $status($r['reservation'])];
}), ['cancelled', 'pending', 'held while cancelled', 'refunded']);
$check(
    '[RQ69] (rev-r6 r6b B4/B5, r6b2, r6b3) a reservation held under P; the payment set cancelled or pending (or P held while it was cancelled), or refunded by two other provider refunds; the gateway books P with refundPayment(gateway_moved): UNRECONCILED naming the reservation, which is marked, listed "P 30 settled" and blocking; staff cancel of it refused; a 100.00 start not booked: never 130.00 out of 100.00',
    $R,
    array_map(static fn (string $lane): array => [$lane, [PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq69-' . $lane . '-' . $run, 3000, 'settled']], true], false, false, 'pending'], ['cancelled', 'pending', 'held while cancelled', 'refunded']),
);

echo "\n[RQ70] a gateway payment keeps its provider's transaction id: rule 1 holds whatever status staff set (R6-2)\n";

$R = $isolated(static function () use ($makeOrder, $payStub, $payStandard, $money, $run, $form, $xStatus, $xMethod, $db, $p): array {
    $order = $makeOrder('RQ70', 100.0);
    $pay = $payStub($order, 'RQ70', 100.0);
    $row = static fn (int $id): array => $db->setQuery("SELECT transaction_status, transaction_id, payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadAssoc();
    $before = $row($pay);
    $other = $xMethod($xStatus('rq70'));
    $sentence = htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_PROVIDER_ID_FIXED', $pay, 'p262stub', (string) $before['transaction_id']), ENT_QUOTES, 'UTF-8');
    // r6c D3 / D4: one save sets it pending and clears its provider id.
    $byForm = $form(['id' => $pay, 'id_order' => $order, 'transaction_status' => 'pending', 'transaction_id' => '']);
    $byUpdate = PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'pending', 'transaction_id' => ''], staff: true); // p262 r8 (class B): the staff path
    $changed = PaymentLedger::update($pay, ['id_order' => $order, 'transaction_id' => 'another-' . $run], staff: true); // p262 r8 (class B): the staff path
    $unchanged = $row($pay) === $before;
    // Setting it pending alone stays allowed (lane B (1)); the method stays locked (it still carries the id).
    $pending = PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'pending']);
    $remethod = $form(['id' => $pay, 'id_order' => $order, 'id_payment_method' => $other])['saved'];
    // A Standard payment's transaction id stays editable.
    $o2 = $makeOrder('RQ70S', 100.0);
    $std = $payStandard($o2, 'RQ70S', 100.0);
    $stdChanged = PaymentLedger::update($std, ['id_order' => $o2, 'transaction_id' => 'typed-' . $run]);

    return [[$byForm['saved'], $byForm['messages'] === [$sentence]], $byUpdate, $changed, $unchanged, $pending, $remethod, (string) $row($pay)['transaction_id'] === (string) $before['transaction_id'], $stdChanged];
});
$check('[RQ70] (rev-r6 r6c D3/D4) a completed gateway payment: a save that sets it pending and clears its provider id is refused (form with the rule\'s sentence, update()), so is a changed id, nothing written; set pending alone: saved; the method then stays locked (it still carries the id); a Standard payment\'s transaction id stays editable', $R, [[false, true], false, false, true, true, false, true, true]);

echo "\n[RQ71] a settle at another figure over a word kept settled never re-figures or books it (R6-3)\n";

$R = array_map(static fn (array $lane) => $isolated(static function () use ($lane, $stub, $makeOrder, $payStub, $money, $run, $reportsOf, $rowOf, $db, $p): array {
    [$named, $mode] = $lane;
    $order = $makeOrder('RQ71', 100.0);
    $pay = $payStub($order, 'RQ71' . ($named ? 'I' : 'N') . $mode, 100.0);
    $pid = $named ? 'rq71-' . $mode . '-' . $run : null;
    $settledSum = static fn (): float => (float) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();
    $r = $stub->reserve($pay, $money('30.00'));
    PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
    $first = $stub->settle($r['reservation'], $money('30.00'), $pid, ['final' => true]);

    if ($mode === 'collected') {
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
    }

    // The provider then says 28.00 (another figure).
    $other = $stub->settle($r['reservation'], $money('28.00'), $pid, ['final' => true]);
    $after = [$other['outcome'], $other['refund_id'] === $r['reservation'], $reportsOf($pay), (string) $rowOf($r['reservation'])['amount'], $settledSum()];

    return [$lane, $first['outcome'], $after];
}), [[false, 'cancelled'], [false, 'collected'], [true, 'cancelled'], [true, 'collected']]);
// p262 r8 (class A, main's rule): the later figure is a later word about the word kept on the reservation: it is added
// to that row's report (which now states the latest settled figure, 28.00, and lists 30.00 under it), with or without
// a provider id; before round 8 an id-less 28.00 was kept on a row of its own and an id'd one only in the payments log.
// The full matrix is checkout/refund-kept-word-matrix-suite.php.
$check(
    '[RQ71] (rev-r6 r6d; round 8 class A) the payment set cancelled, the provider settles 30.00 (kept on the reservation, listed settled); then a settle at 28.00 (the payment still cancelled, or collected first), with no provider id or the same id: added to the reservation\'s report (UNRECONCILED naming it; the report states 28.00, the latest settled figure, and lists both); nothing booked, the row keeps 30.00; never booked or re-figured at 28.00',
    $R,
    [
        [[false, 'cancelled'], PaymentLedger::OUTCOME_UNRECONCILED, [PaymentLedger::OUTCOME_UNRECONCILED, true, [[null, 2800, 'settled']], '30.00000000', 0.0]],
        [[false, 'collected'], PaymentLedger::OUTCOME_UNRECONCILED, [PaymentLedger::OUTCOME_UNRECONCILED, true, [[null, 2800, 'settled']], '30.00000000', 0.0]],
        [[true, 'cancelled'], PaymentLedger::OUTCOME_UNRECONCILED, [PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq71-cancelled-' . $run, 2800, 'settled']], '30.00000000', 0.0]],
        [[true, 'collected'], PaymentLedger::OUTCOME_UNRECONCILED, [PaymentLedger::OUTCOME_UNRECONCILED, true, [['rq71-collected-' . $run, 2800, 'settled']], '30.00000000', 0.0]],
    ],
);

// [RQ72] (round 8d, main's L17 rule, the payments session's Adyen pass) 'full' is net: the reservation takes everything
// left to refund on the payment now, the form's maximum (refundFormMaximum()), never the payment's own room alone.
echo "\n[RQ72] a reservation's 'full' is net of the order's pool and of chargebacks (L17)\n";

$R = $isolated(static function () use ($stub, $makeOrder, $payStub, $money, $run, $pendingRow, $lostDispute): array {
    $out = [];
    // (a) 80.00 of 100.00 refunded (the payment's remainder 20.00); an order-level pending refund of 3.00 leaves the
    // order 17.00: the form's maximum is 17.00; reserving 17.00 takes everything left.
    $o1 = $makeOrder('RQ72A', 100.0);
    $p1 = $payStub($o1, 'RQ72A', 100.0);
    $stub->moved($p1, $money('80.00'), ['gateway_moved' => true, 'transaction_id' => 'rq72a-' . $run]);
    $pendingRow($o1, 0, '3.00');
    $max1 = PaymentLedger::refundFormMaximum($p1)->getMinorUnits();
    $r1 = $stub->reserve($p1, $money('17.00'));
    $out[] = [$max1, $r1['outcome'], $r1['full']];
    // (b) 80.00 refunded and a 4.00 chargeback: the form's maximum is 16.00; reserving 16.00 takes everything left; no
    // amount reserves 16.00, full.
    $o2 = $makeOrder('RQ72B', 100.0);
    $p2 = $payStub($o2, 'RQ72B', 100.0);
    $stub->moved($p2, $money('80.00'), ['gateway_moved' => true, 'transaction_id' => 'rq72b-' . $run]);
    $lostDispute(paymentId: $p2, amount: $money('4.00'), reference: 'cb-rq72b-' . $run);
    $max2 = PaymentLedger::refundFormMaximum($p2)->getMinorUnits();
    $r2 = $stub->reserve($p2, $money('16.00'));
    $o3 = $makeOrder('RQ72C', 100.0);
    $p3 = $payStub($o3, 'RQ72C', 100.0);
    $stub->moved($p3, $money('80.00'), ['gateway_moved' => true, 'transaction_id' => 'rq72c-' . $run]);
    $lostDispute(paymentId: $p3, amount: $money('4.00'), reference: 'cb-rq72c-' . $run);
    $r3 = $stub->reserve($p3, null);
    $out[] = [$max2, $r2['outcome'], $r2['full'], $r3['outcome'], $r3['amount']?->getMinorUnits(), $r3['full']];
    // (c) a part below the form's maximum: not full.
    $o4 = $makeOrder('RQ72D', 100.0);
    $p4 = $payStub($o4, 'RQ72D', 100.0);
    $stub->moved($p4, $money('80.00'), ['gateway_moved' => true, 'transaction_id' => 'rq72d-' . $run]);
    $lostDispute(paymentId: $p4, amount: $money('4.00'), reference: 'cb-rq72d-' . $run);
    $r4 = $stub->reserve($p4, $money('10.00'));
    $out[] = [$r4['outcome'], $r4['full']];

    return $out;
});
$check(
    '[RQ72] (L17) \'full\' is net: (a) remainder 20.00, the order 17.00 (an order-level pending 3.00): the form\'s maximum 17.00, reserving 17.00 is full; (b) after a 4.00 chargeback the form\'s maximum 16.00: reserving 16.00 is full, and no amount reserves 16.00, full; (c) reserving 10.00 below it is not full',
    $R,
    [[1700, PaymentLedger::OUTCOME_RESERVED, true], [1600, PaymentLedger::OUTCOME_RESERVED, true, PaymentLedger::OUTCOME_RESERVED, 1600, true], [PaymentLedger::OUTCOME_RESERVED, false]],
);

// [RQ7] the core never takes OrderMoneyLock for a refund; nothing is held when a call returns.
echo "\n[RQ7] no lock across the provider's call\n";

$lockName = OrderMoneyLock::name($db, $order2);
$R = $isolated(static function () use ($stub, $pay2, $money, $db, $lockName, $order2, $attempt): array {
    $r = $attempt(static fn () => $stub->reserve($pay2, $money('10.00')));
    $free = (int) $db->setQuery('SELECT IS_FREE_LOCK(' . $db->quote($lockName) . ')')->loadResult();

    return [\is_array($r) ? $r['outcome'] : $r, $free, TransactionState::isOpen($db)];
});
$check('[RQ7] after reserveRefund() returns, the order\'s money lock is free and the call left its own transaction closed (only the arm\'s isolation is open)', $R, ['reserved', 1, true]);

$source = static fn (string $file): string => (string) preg_replace('/\s*\n\s*\*\s*/', ' ', (string) @file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/' . $file));
$ledgerSource = (string) @file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/PaymentLedger.php');
$check(
    '[RQ7] the contract: PaymentsPlugin tells gateways to reserve first and hold no lock across the provider call; OrderMoneyLock is not for refunds; PaymentLedger never calls OrderMoneyLock',
    [
        str_contains($source('Plugin/PaymentsPlugin.php'), 'No lock (OrderMoneyLock, a transaction, a row lock) is ever held across a call to the provider'),
        str_contains($source('Plugin/PaymentsPlugin.php'), 'reserveRefund() FIRST (it decides and reserves under the order\'s lock), then the provider with the reservation\'s key and no lock held'),
        str_contains($source('Service/Order/OrderMoneyLock.php'), 'NOT for a refund. A refund start is decided and reserved in the books before the provider is asked'),
        str_contains($ledgerSource, 'OrderMoneyLock::'),
    ],
    [true, true, true, false],
);

// [RQ9] the order's timeline: a reservation is not money returned.
echo "\n[RQ9] the timeline says a reservation is reserved, not refunded\n";

$R = $isolated(static function () use ($stub, $pay2, $order2, $money, $db, $p, $attempt): array {
    $r = $attempt(static fn () => $stub->reserve($pay2, $money('15.00')));
    $entry = $db->setQuery("SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order2} ORDER BY id DESC", 0, 1)->loadObject();
    $history = class_exists(\Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper::class) && $entry !== null
        ? \Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper::line($entry, (object) ['currency' => Currency::getDefault(), 'items' => []])
        : '';
    $prefix = explode('%1$s', Text::_('COM_ALFA_ORDER_HISTORY_PAYMENT_REFUND_RESERVED'))[0];

    return [\is_array($r) ? $r['outcome'] : $r, (string) ($entry->event ?? ''), str_starts_with((string) ($entry->summary ?? ''), 'Refund reserved, not completed yet: '), $prefix !== '' && $prefix !== 'COM_ALFA_ORDER_HISTORY_PAYMENT_REFUND_RESERVED' && str_starts_with($history, $prefix)];
});
$check('[RQ9] reserving writes the timeline entry payment.refund_reserved ("Refund reserved, not completed yet: ..."), and the History tab shows it as reserved, never as refunded', $R, ['reserved', 'payment.refund_reserved', true, true]);

// [RQ8] the texts and the constants.
echo "\n[RQ8] the texts and the constants\n";

$constant = static fn (string $name): ?string => \defined(PaymentLedger::class . '::' . $name) ? (string) \constant(PaymentLedger::class . '::' . $name) : null;
$check(
    '[RQ8] the outcomes this suite spells out are the ledger\'s and the plugins\' constants (reserved, stale, released)',
    [$constant('OUTCOME_RESERVED'), $constant('OUTCOME_STALE'), $constant('OUTCOME_RELEASED'), \defined(PaymentsPlugin::class . '::OUTCOME_RESERVED') ? PaymentsPlugin::OUTCOME_RESERVED : null],
    ['reserved', 'stale', 'released', 'reserved'],
);

$keys = ['COM_ALFA_REFUND_RESERVATION_ROW_ITEM', 'COM_ALFA_REFUND_RESERVATION_ROW_ITEM_ORDER', 'COM_ALFA_REFUND_STALE', 'COM_ALFA_REFUND_RESERVED_REFUSAL', 'COM_ALFA_REFUND_RESERVED_PAYMENT_REFUSAL', 'COM_ALFA_REFUND_RESERVATIONS_TITLE', 'COM_ALFA_REFUND_RESERVATIONS_INTRO', 'COM_ALFA_CREDIT_NOTE_RESERVED', 'COM_ALFA_ORDER_HISTORY_PAYMENT_REFUND_RESERVED', 'COM_ALFA_PAYMENT_REFUND_UNRECONCILED_FIXED', 'COM_ALFA_PAYMENT_REFUND_REQUEST_FIXED'];
$en = parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: [];
$elFile = JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini';
$el = is_file($elFile) ? (parse_ini_file($elFile) ?: []) : [];
$check(
    '[RQ8] every new or reworded text is in en-GB (plain ASCII) and in the Greek file, translated, with the same placeholders; the two request texts are gone from both',
    [
        array_values(array_filter(array_map(static function (string $key) use ($en, $el): ?string {
            $placeholders = static fn (string $text): array => (preg_match_all('/%(\d\$)?[sd]/', $text, $m) !== false) ? array_values(array_unique($m[0])) : [];

            return isset($en[$key]) && !preg_match('/[^\x20-\x7E]/', $en[$key]) && isset($el[$key]) && $el[$key] !== $en[$key]
                && $placeholders($en[$key]) === $placeholders($el[$key]) ? null : $key;
        }, $keys))),
        [isset($en['COM_ALFA_UNBOOKED_REFUNDS_REQUEST']), isset($en['COM_ALFA_REPORT_REQUEST_ONLY_GATEWAY']), isset($el['COM_ALFA_UNBOOKED_REFUNDS_REQUEST'])],
    ],
    [[], [false, false, false]],
);
$R = $isolated(static function () use ($pendingRow, $order1, $pay1A, $rowItem): array {
    $row = $pendingRow($order1, $pay1A, '12.00');
    $html = LayoutHelper::render('order.unbooked_refunds', ['unbooked' => PaymentLedger::unbookedProviderRefunds(orderId: $order1), 'currency' => Currency::getDefault()], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');

    return [str_contains($html, 'data-refund-reservations'), str_contains($html, htmlspecialchars($rowItem($pay1A, $row, '12.00', 'pending'), ENT_QUOTES, 'UTF-8'))];
});
$check('[RQ8] the order screen\'s reservations notice names a pending refund row (payment, row, amount, status, since)', $R, [true, true]);

// [RC] two actors: the provider's window.
echo "\n[RC] two actors, two connections: the provider's window\n";

$workerFile = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RefundStartWorker.php';
// One JSON answer from a worker, waited for with a deadline (a pipe has no read timeout of its own); a line that is
// not an answer (a PHP notice) is skipped.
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
$sum = static fn (int $orderId): array => [
    (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult(),
    (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund' AND transaction_status IN ('pending', 'authorized')")->loadResult(),
];

$worker = $spawn();
$check('[RC0] the second actor starts (its own process and connection)', $worker !== null, true);

if ($worker !== null) {
    // [RC0] for the record: a gateway that does not reserve (the 2.0 flow) leaves the R2 window open.
    $orderOld = $makeOrder('OLD', 100.0);
    $payOld = $payStandard($orderOld, 'OLD', 100.0);
    $send($worker, ['op' => 'oldflow', 'payment' => $payOld, 'amount' => '60.00', 'provider' => 'old-' . $run, 'sleep' => 2]);
    $checked = $read($worker);
    $staff = PaymentLedger::refundPayment($payOld, $money('50.00'), ['reason' => 'RC0: staff in the window']);
    $gateway = $read($worker);
    $check(
        // p262 round 6 (main): the books still cannot take the 60.00, but the money moved is kept for staff (a row of its
        // own, listed, blocking), never refused.
        '[RC0] (the race the fix closes, reproduced with a gateway that does not reserve) the gateway checked 100.00, staff booked 50.00 in its provider window, and the books cannot take the 60.00 the provider moved (only 50.00 left): 110.00 paid out; round 6: the 60.00 is kept for staff (UNRECONCILED, a row of its own), not refused. Every 2.1.0 gateway must reserve first',
        [$checked['fits'] ?? null, $staff['outcome'], $gateway['outcome'] ?? $gateway['error'] ?? null],
        [true, PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_UNRECONCILED],
    );

    // [RC1] the window with the reservation, against every other start path.
    $paths = [
        // p262 delta (REVIEW-c9 H): the payment is a Standard one, so another start through the core's own call.
        'reserveRefund (another gateway start)' => static fn (int $pay, int $ord) => PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('50.00'))['outcome'],
        'refundPayment (Standard, REST refund, credit refunds)' => static fn (int $pay, int $ord) => PaymentLedger::refundPayment($pay, $money('50.00'), ['reason' => 'RC1'])['outcome'],
        'payment form (typed refund)' => static fn (int $pay, int $ord) => $form(['id' => 0, 'id_order' => $ord, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00', 'id_payment_method' => $methodId])['saved'] === true ? 'saved' : 'refused',
        'revival of a failed refund' => static function (int $pay, int $ord) use ($db, $p, $methodId): string {
            $failed = (int) PaymentLedger::create(['id_order' => $ord, 'payment_type' => 'refund', 'transaction_status' => 'failed', 'amount' => '50.00', 'id_refunded_payment' => $pay, 'id_payment_method' => $methodId]);
            $ok = PaymentLedger::update($failed, ['id_order' => $ord, 'transaction_status' => 'refunded']);

            return $ok ? 'saved' : 'refused';
        },
        // The credit note paid into the customer's credit is decided under the order's lock on refundableNow()
        // (CustomerCreditLedger::applyCreditNote(); [RS12] drives it whole): what it reads in the window.
        'credit note into customer credit (the figure its ceiling reads)' => static fn (int $pay, int $ord) => PaymentLedger::refundableNow(orderId: $ord)->getMinorUnits() < 5000 ? 'refused' : 'saved',
    ];

    foreach ($paths as $label => $other) {
        $ord = $makeOrder('RC1', 100.0);
        $pay = $payStandard($ord, 'RC1', 100.0);
        $send($worker, ['op' => 'reserve', 'payment' => $pay, 'amount' => '60.00', 'then' => 'settle', 'provider' => 'rc1-' . $run . '-' . $ord, 'sleep' => 2]);
        $first = $read($worker);
        $t = microtime(true);
        $answer = $attempt(static fn () => $other($pay, $ord));
        $took = microtime(true) - $t;
        $done = ($first['phase'] ?? '') === 'reserved' ? $read($worker) : $first;
        $after = $attempt(static fn () => PaymentLedger::refundPayment($pay, $money('40.00'), ['reason' => 'RC1: what is left'])['outcome']);
        $check(
            "[RC1] {$label}: while the gateway's provider holds its reserved 60.00 (no lock held), a start of 50.00 is refused at once (not waiting); the gateway's settle is booked; then 40.00 is booked; 100.00 paid out, never more",
            [$first['outcome'] ?? $first['error'] ?? null, \in_array($answer, [PaymentLedger::OUTCOME_NOT_REFUNDABLE, 'refused'], true) ? 'refused' : $answer, $took < 1.5, $done['thenOutcome'] ?? $done['error'] ?? null, $after, $sum($ord)],
            ['reserved', 'refused', true, PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, ['100.00000000', '0.00000000']],
        );
    }

    // [RC2] 200 interleavings of two actors on the same orders: never past the ceiling, no deadlock, no answer
    // unreconciled, and each payment refunded exactly when its settled refunds cover it.
    $second = $spawn();
    $violations = [];
    $unreconciled = [];
    $uncovered = [];
    $errors = [];
    $both = 0;
    $rounds = 0;

    if ($second !== null) {
        $ops = static function (int $pay, int $ord, string $tag) use ($methodId): array {
            $amount = number_format(5 * random_int(1, 9), 2, '.', '');

            return match (random_int(0, 3)) {
                0 => ['op' => 'reserve', 'payment' => $pay, 'amount' => $amount, 'then' => ['settle', 'hold', 'release'][random_int(0, 2)], 'provider' => 'rc2-' . $tag, 'sleep' => random_int(0, 30) / 1000],
                1 => ['op' => 'refund', 'payment' => $pay, 'amount' => $amount],
                2 => ['op' => 'typed', 'order' => $ord, 'amount' => $amount, 'method' => $methodId],
                default => ['op' => 'reserve', 'payment' => $pay, 'amount' => $amount, 'then' => 'settle', 'provider' => 'rc2-' . $tag, 'sleep' => 0.02],
            };
        };

        for ($o = 0; $o < 20; $o++) {
            $ord = $makeOrder('RC2-' . $o, 100.0);
            $payA = $payStandard($ord, 'RC2A' . $o, 60.0);
            $payB = $payStandard($ord, 'RC2B' . $o, 40.0);

            for ($k = 0; $k < 10; $k++) {
                $at = microtime(true) + 0.05;
                $c1 = $ops(random_int(0, 1) ? $payA : $payB, $ord, $run . '-' . $o . '-' . $k . 'a') + ['at' => $at];
                $c2 = $ops(random_int(0, 1) ? $payA : $payB, $ord, $run . '-' . $o . '-' . $k . 'b') + ['at' => $at];
                $send($worker, $c1);
                $send($second, $c2);
                $answers = [];

                foreach ([[$worker, $c1], [$second, $c2]] as [$w, $c]) {
                    $a = $read($w);

                    if ($c['op'] === 'reserve' && ($a['phase'] ?? '') === 'reserved') {
                        $a = $read($w);
                    }

                    $answers[] = $a;
                }

                $rounds++;
                $ok = 0;

                foreach ($answers as $a) {
                    if (($a['error'] ?? '') !== '') {
                        $errors[] = $a['error'];
                    }

                    if (($a['outcome'] ?? '') === PaymentLedger::OUTCOME_UNRECONCILED || ($a['thenOutcome'] ?? '') === PaymentLedger::OUTCOME_UNRECONCILED) {
                        $unreconciled[] = ($a['op'] ?? '?') . '/' . ($a['then'] ?? '-') . ': ' . (($a['outcome'] ?? '') === PaymentLedger::OUTCOME_UNRECONCILED ? ($a['reason'] ?? '') : ($a['thenReason'] ?? ''));
                    }

                    $ok += \in_array($a['outcome'] ?? '', ['reserved', PaymentLedger::OUTCOME_OK, 'saved'], true) ? 1 : 0;
                }

                $both += $ok === 2 ? 1 : 0;
                // Every live refund row (settled or reserving), in cents: order-wide and per payment.
                $live = (int) $db->setQuery("SELECT ROUND(COALESCE(SUM(amount), 0) * 100) FROM `{$p}alfa_order_payments` WHERE id_order = {$ord} AND payment_type = 'refund' AND transaction_status NOT IN ('failed', 'cancelled')")->loadResult();
                $perPayment = array_map('intval', $db->setQuery("SELECT id_refunded_payment AS pid, ROUND(SUM(amount) * 100) AS s FROM `{$p}alfa_order_payments` WHERE id_order = {$ord} AND payment_type = 'refund' AND transaction_status NOT IN ('failed', 'cancelled') AND id_refunded_payment IS NOT NULL GROUP BY id_refunded_payment")->loadAssocList('pid', 's') ?: []);

                if ($live > 10000 || ($perPayment[$payA] ?? 0) > 6000 || ($perPayment[$payB] ?? 0) > 4000) {
                    $violations[] = [$ord, $live, $perPayment];
                }

                // A payment is refunded exactly when its settled refunds cover it (the owner's invariant and P2-55).
                foreach ([$payA => 6000, $payB => 4000] as $pid => $gross) {
                    $settledCents = (int) $db->setQuery("SELECT ROUND(COALESCE(SUM(amount), 0) * 100) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pid} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();

                    if (($status($pid) === 'refunded') !== ($settledCents >= $gross)) {
                        $uncovered[] = [$pid, $status($pid), $settledCents, $c1['op'], $c2['op']];
                    }
                }
            }
        }
    }

    $stop($second);
    $check(
        '[RC2] 200 interleavings of two actors (reserve then settle, hold or release after a random provider latency; the ledger\'s refund verb; a typed refund) on 20 orders of 100.00 (60.00 + 40.00): booked plus reserved never passes the order or a payment, no answer is ever unreconciled (any operation), each payment is refunded exactly when its settled refunds cover it, no actor errs or deadlocks, and both actors succeed together in some rounds (the test is not vacuous)',
        [$rounds, $violations, array_slice($unreconciled, 0, 3), array_slice($uncovered, 0, 3), array_slice($errors, 0, 3), $both > 0],
        [200, [], [], [], [], true],
    );

    // [RC4] [RC5] (REVIEW-c9 B) whether a settle covers its payment is decided under the lock, from the books: a
    // third connection holds the order so both writers have decided before either writes.
    $holder = $spawn();
    $writerA = $spawn();
    $writerB = $spawn();
    $race = static function (int $ord, array $first, array $second) use ($holder, $writerA, $writerB, $send, $read): array {
        $t = microtime(true) + 0.5;
        $send($holder, ['op' => 'holdorder', 'order' => $ord, 'seconds' => 2.5, 'at' => $t]);
        $send($writerA, $first + ['at' => $t + 0.5]);
        $send($writerB, $second + ['at' => $t + 0.9]);
        $held = $read($holder);
        $released = $read($holder);

        return [$held['phase'] ?? $held['error'] ?? null, $released['error'] ?? '', $read($writerA), $read($writerB)];
    };

    if ($holder !== null && $writerA !== null && $writerB !== null) {
        $rounds = [];

        for ($round = 0; $round < 2; $round++) {
            $ord = $makeOrder('RC4', 100.0);
            $pay = $payStandard($ord, 'RC4' . $round, 100.0);
            $r30 = PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('30.00'));
            $r70 = PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('70.00'));
            [$held, $heldError, $a, $b] = $race(
                $ord,
                ['op' => 'settle', 'row' => $r30['reservation'], 'amount' => '30.00', 'provider' => 'rc4-30-' . $run . '-' . $round, 'final' => true],
                ['op' => 'settle', 'row' => $r70['reservation'], 'amount' => '70.00', 'provider' => 'rc4-70-' . $run . '-' . $round, 'final' => true],
            );
            $rounds[] = [$held, $heldError, $a['outcome'] ?? $a['error'] ?? null, $b['outcome'] ?? $b['error'] ?? null, $a['t1'] - $a['t0'] > 1.0 && $b['t1'] - $b['t0'] > 1.0, $status($pay)];
        }

        $check(
            '[RC4] (REVIEW-c9 B1) a payment of 100.00 with reservations of 30.00 and 70.00, both settled by the provider at once while a third connection holds the order (both decided before either writes): both are booked and the payment is refunded (the second writer finds the books cover it, under the lock), twice',
            $rounds,
            array_fill(0, 2, ['held', '', PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, true, 'refunded']),
        );

        $rounds = [];

        for ($round = 0; $round < 2; $round++) {
            $ord = $makeOrder('RC5', 100.0);
            $pay = $payStandard($ord, 'RC5' . $round, 100.0);
            $earlier = (int) PaymentLedger::refundPayment($pay, $money('30.00'), ['gateway_moved' => true, 'transaction_id' => 'rc5-30-' . $run . '-' . $round])['refund_id'];
            $r70 = PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('70.00'));
            [$held, $heldError, $a, $b] = $race(
                $ord,
                ['op' => 'update', 'row' => $earlier, 'order' => $ord, 'status' => 'failed'],
                ['op' => 'settle', 'row' => $r70['reservation'], 'amount' => '70.00', 'provider' => 'rc5-70-' . $run . '-' . $round, 'final' => true],
            );
            $rounds[] = [$held, $heldError, $a['outcome'] ?? $a['error'] ?? null, $b['outcome'] ?? $b['error'] ?? null, $status($earlier), $status($pay), PaymentLedger::refundableRemainder($pay)->getMinorUnits()];
        }

        $check(
            '[RC5] (REVIEW-c9 B2, P2-55) 30.00 booked earlier and 70.00 reserved on a payment of 100.00; staff fail the 30.00 while the provider settles the 70.00 (both decided while a third connection holds the order, the failure first): the payment stays completed with 70.00 of 100.00 standing, and 30.00 may still be refunded, twice',
            $rounds,
            array_fill(0, 2, ['held', '', 'saved', PaymentLedger::OUTCOME_OK, 'failed', 'completed', 3000]),
        );

        // [RC6] (the cause of an unreconciled answer [RC2] once gave under load) a full refund through the ledger's
        // refund verb never marks its payment refunded before its refund row is in the books. Before, it flipped the
        // payment first and wrote the row afterwards: a reservation released in between re-evaluated the payment
        // (P2-55: no settled refund covered it yet) and set it back to completed, so the payment then stayed
        // completed under a full refund, or the verb's own undo found it completed and reported it "stranded"
        // (OUTCOME_UNRECONCILED, a danger notification) when nothing was wrong. Sequenced on the order row's lock
        // queue (first come, first served): a holder keeps the order; Y reserves 20.00 on B (queued first) and
        // releases it at once; X refunds all 40.00 of B (it looked before Y's reservation existed; queued second);
        // in the second variant W refunds 20.00 of B (queued third); a second holder keeps the order again. Third
        // variant: two partial refunds of 20.00 that together cover B, both decided partial before either is booked:
        // the second booking finds B covered under the lock and flips it (before, neither flipped it).
        $holder2 = $spawn();
        $writerC = $spawn();

        if ($holder2 !== null && $writerC !== null) {
            $rounds = [];

            foreach (['inverse', 'stranded'] as $variant) {
                $ord = $makeOrder('RC6', 100.0);
                $payA = $payStandard($ord, 'RC6A' . $variant, 60.0);
                $payB = $payStandard($ord, 'RC6B' . $variant, 40.0);
                $t = microtime(true) + 0.3;
                $send($holder, ['op' => 'holdorder', 'order' => $ord, 'seconds' => 2.0, 'at' => $t]);
                $send($writerA, ['op' => 'reserve', 'payment' => $payB, 'amount' => '20.00', 'then' => 'release', 'provider' => 'rc6-' . $run, 'sleep' => 0, 'at' => $t + 0.3]);
                $send($writerB, ['op' => 'refund', 'payment' => $payB, 'amount' => '40.00', 'at' => $t + 0.8]);

                if ($variant === 'stranded') {
                    $send($writerC, ['op' => 'refund', 'payment' => $payB, 'amount' => '20.00', 'at' => $t + 1.2]);
                }

                $send($holder2, ['op' => 'holdorder', 'order' => $ord, 'seconds' => 1.0, 'at' => $t + 1.6]);
                $held = [$read($holder), $read($holder)];
                $y = $read($writerA);
                $y = ($y['phase'] ?? '') === 'reserved' ? $read($writerA) : $y;
                $x = $read($writerB);
                $w = $variant === 'stranded' ? $read($writerC) : null;
                $again = [$read($holder2), $read($holder2)];
                $settledB = (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$payB} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult();
                $notices = \JournalNotices::row($db, 'payments.refund.unreconciled.' . $payB) !== null ? 1 : 0;
                $rounds[$variant] = [
                    $held[0]['phase'] ?? $held[0]['error'] ?? null, $again[0]['phase'] ?? $again[0]['error'] ?? null,
                    $y['outcome'] ?? $y['error'] ?? null, $y['thenOutcome'] ?? null,
                    $x['outcome'] ?? $x['error'] ?? null, $w === null ? null : ($w['outcome'] ?? $w['error'] ?? null),
                    $status($payB), $settledB, $notices,
                ];
            }

            $ord = $makeOrder('RC6', 100.0);
            $payStandard($ord, 'RC6Acover', 60.0);
            $payB = $payStandard($ord, 'RC6Bcover', 40.0);
            $t = microtime(true) + 0.3;
            $send($holder, ['op' => 'holdorder', 'order' => $ord, 'seconds' => 1.5, 'at' => $t]);
            $send($writerB, ['op' => 'refund', 'payment' => $payB, 'amount' => '20.00', 'at' => $t + 0.3]);
            $send($writerC, ['op' => 'refund', 'payment' => $payB, 'amount' => '20.00', 'at' => $t + 0.7]);
            $held = [$read($holder), $read($holder)];
            $x = $read($writerB);
            $w = $read($writerC);
            $rounds['cover'] = [
                $held[0]['phase'] ?? $held[0]['error'] ?? null, $x['outcome'] ?? $x['error'] ?? null, $w['outcome'] ?? $w['error'] ?? null,
                $status($payB), (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$payB} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult(),
            ];

            $check(
                '[RC6] a full refund of B (40.00) through the ledger\'s refund verb while a reservation of 20.00 on B is made and released: the verb decides with the reservation counted and writes nothing (refused), the payment never leaves completed, no "stranded" answer, no notification; with a refund of 20.00 booked meanwhile, the same: B completed with 20.00 refunded; two partial refunds of 20.00 started together that cover B: both booked and B refunded',
                $rounds,
                [
                    'inverse' => ['held', 'held', 'reserved', PaymentLedger::OUTCOME_RELEASED, PaymentLedger::OUTCOME_NOT_REFUNDABLE, null, 'completed', '0.00000000', 0],
                    'stranded' => ['held', 'held', 'reserved', PaymentLedger::OUTCOME_RELEASED, PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_OK, 'completed', '20.00000000', 0],
                    'cover' => ['held', PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, 'refunded', '40.00000000'],
                ],
            );
        } else {
            $check('[RC6] the second holder and the third writer start', [$holder2 !== null, $writerC !== null], [true, true]);
        }

        $stop($holder2);
        $stop($writerC);

        // [RC7] (M, main's decision (b)) two deliveries of ONE provider refund with no id under a used-up request,
        // arriving together (both decided while a third connection holds the order): decided under the order's lock
        // from a row reference, never from the timeline. Booked under a provider id before ([RQ25]'s fixture): one
        // booked, the other a duplicate of it. The reservation itself booked with no id (rev-c9b n4): the request's
        // one such refund; the 5.00 is kept for staff on ONE row. One beyond-the-decision event and notice each.
        $rounds = [];
        $keysOf = [];

        foreach (['under-id', 'no-id'] as $variant) {
            $ord = $makeOrder('RC7', 100.0);
            $pay = $payStandard($ord, 'RC7' . $variant, 100.0);
            $r = PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('40.00'));
            $first = $variant === 'under-id' ? 'rc7-' . $run . '-' . $ord : null;
            PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: $first, options: ['final' => true]);
            $delivery = ['op' => 'moved', 'payment' => $pay, 'amount' => '5.00', 'request_key' => $r['key']];
            [$held, $heldError, $a, $b] = $race($ord, $delivery, $delivery);
            $outcomes = [$a['outcome'] ?? $a['error'] ?? null, $b['outcome'] ?? $b['error'] ?? null];
            sort($outcomes);
            $rounds[$variant] = [$held, $heldError, $outcomes, ($a['t1'] ?? 0) - ($a['t0'] ?? 0) > 1.0 && ($b['t1'] ?? 0) - ($b['t0'] ?? 0) > 1.0, $refundRows($ord), $beyondTold($ord)];
            $keysOf[$variant] = [$r['key'], $first];
        }

        $beyondPrefix = \defined(PaymentLedger::class . '::REFUND_BEYOND_PREFIX') ? (string) \constant(PaymentLedger::class . '::REFUND_BEYOND_PREFIX') : 'beyond:';
        $outcomesSorted = static function (array $o): array {
            sort($o);

            return $o;
        };
        $check(
            '[RC7] (M) two deliveries of one 5.00 with no provider id under a used-up request, together (both waited on the order): after a reservation booked under a provider id, one is booked (beyond:<key>) and the other answers a duplicate of that row; after a reservation booked with no id (the request\'s one such refund), both answer UNRECONCILED on ONE kept row (beyond:<key>:5.00); each: one beyond-the-decision event, one notification',
            $rounds,
            [
                'under-id' => ['held', '', $outcomesSorted([PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_DUPLICATE]), true, [['40.00000000', 'refunded', $keysOf['under-id'][1]], ['5.00000000', 'refunded', $beyondPrefix . $keysOf['under-id'][0]]], [1, 1]],
                'no-id' => ['held', '', [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED], true, [['40.00000000', 'refunded', PaymentLedger::REPORT_REQUEST_PREFIX . $keysOf['no-id'][0]], ['5.00000000', 'pending', $beyondPrefix . $keysOf['no-id'][0] . ':5.00']], [1, 1]],
            ],
        );

        // [RC8] (G16) two starts of 60.00 on a payment of 100.00, both past their checks before either is written: the
        // second is refused under the lock and told why (the remainder), never "rejected by the ledger".
        $ord = $makeOrder('RC8', 100.0);
        $pay = $payStandard($ord, 'RC8', 100.0);
        [$held, $heldError, $a, $b] = $race($ord, ['op' => 'refund', 'payment' => $pay, 'amount' => '60.00'], ['op' => 'refund', 'payment' => $pay, 'amount' => '60.00']);
        $answers = [[$a['outcome'] ?? $a['error'] ?? null, $a['reason'] ?? null], [$b['outcome'] ?? $b['error'] ?? null, $b['reason'] ?? null]];
        sort($answers);
        $check(
            '[RC8] (G16) two Standard starts of 60.00 on a payment of 100.00 decided together while a third connection holds the order: one is booked, the other answers NOT_REFUNDABLE with the remainder sentence (REST: 422), never FAILED',
            [$held, $heldError, $answers, $status($pay)],
            ['held', '', [[PaymentLedger::OUTCOME_NOT_REFUNDABLE, sprintf('requested %s, refundable remainder on payment #%d is %s', $money('60.00')->format(), $pay, $money('40.00')->format())], [PaymentLedger::OUTCOME_OK, '']], 'completed'],
        );

        // [RC9] (R3-3) two deliveries with DIFFERENT figures and no provider id under a request with nothing under it,
        // together: one is the request's one refund (booked under beyond:<key>), the other is judged against it and
        // kept for staff (beyond:<key>:<figure>), never a silent duplicate.
        $rounds = [];
        $keysOf = [];

        foreach (['released', 'under-id', 'refused'] as $variant) {
            $ord = $makeOrder('RC9', 200.0);
            $pay = $payStandard($ord, 'RC9' . $variant, 200.0);
            $r = PaymentLedger::reserveRefund(paymentId: $pay, amount: $money('40.00'));

            if ($variant === 'released') {
                PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the provider declined the request');
            } else {
                PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $money('40.00'), providerRefundId: 'rc9-' . $run . '-' . $ord, options: ['final' => true]);
            }

            if ($variant === 'refused') {
                // The bank took the rest back: the books hold none of this payment's money, so they refuse both words.
                // This dispute commits, and core would then e-mail the shop's address about it: the address is blank in
                // this process while it is written, so no e-mail is queued. Outside an isolated arm a dispute core does
                // not write would end the run with the workers still up: it is printed instead, and the check below
                // then fails on what the books took.
                $shopParams = ComponentHelper::getParams('com_alfa');
                $storeEmail = $shopParams->get('store_email', '');
                $shopParams->set('store_email', '');

                try {
                    $charged = $attempt(static fn (): array => $lostDispute(paymentId: $pay, amount: $money('160.00'), reference: 'rc9cb-' . $run . '-' . $ord));
                } finally {
                    $shopParams->set('store_email', $storeEmail);
                }

                if (\is_string($charged)) {
                    echo '  note the refused variant\'s chargeback was not booked: ', $charged, "\n";
                }
            }

            [$held, $heldError, $a, $b] = $race(
                $ord,
                ['op' => 'moved', 'payment' => $pay, 'amount' => '5.00', 'request_key' => $r['key']],
                ['op' => 'moved', 'payment' => $pay, 'amount' => '7.00', 'request_key' => $r['key']],
            );
            $outcomes = [$a['outcome'] ?? $a['error'] ?? null, $b['outcome'] ?? $b['error'] ?? null];
            sort($outcomes);
            $beyondRows = array_values(array_filter($refundRows($ord), static fn (array $row): bool => str_starts_with((string) $row[2], 'beyond:')));
            $booked = array_values(array_filter($beyondRows, static fn (array $row): bool => $row[1] === 'refunded'));
            $kept = array_values(array_filter($beyondRows, static fn (array $row): bool => $row[1] === 'pending'));
            // Round 8c (REVIEW-c9 R8-1): the words the core's reports of this payment show, every figure.
            $shown = [];

            foreach (PaymentLedger::unbookedProviderRefundsOfPayment($pay)['refunds'] as $report) {
                foreach ((array) ($report['words'] ?? []) as $w) {
                    $shown[] = (string) $w['amount'];
                }
            }

            sort($shown);
            $rounds[$variant] = [
                $held, $heldError, $outcomes,
                $variant === 'refused'
                    // Both kept on the request's one refund under beyond:<key>: the first word kept there, the other figure
                    // added to it (round 8c, R8-1: the key's one refund while kept takes every id-less figure under the key).
                    ? \count($booked) === 0 && \count($kept) === 1 && $kept[0][2] === 'beyond:' . $r['key'] && $shown === ['5.00', '7.00']
                    : \count($booked) === 1 && \count($kept) === 1 && $booked[0][2] === 'beyond:' . $r['key'] && $kept[0][2] === 'beyond:' . $r['key'] . ':' . number_format((float) $kept[0][0], 2, '.', '')
                        && $booked[0][0] !== $kept[0][0],
                PaymentLedger::refundStartRefusal(orderId: $ord) !== null,
                str_contains((string) (($a['reason'] ?? '') . ($b['reason'] ?? '')), 'refund beyond:'),
            ];
        }

        $check(
            '[RC9] (R3-3, rev-r3 r3a) 5.00 and 7.00 with no provider id under one key with nothing under it (the reservation released, or booked under a provider id), together while a third connection holds the order: one is booked under beyond:<key>, the other kept UNRECONCILED on beyond:<key>:<its figure> and blocking; never a duplicate, and no answer names the core\'s reference as a refund; when the books refuse both (round 4: the payment charged back), both are kept: round 8c (R8-1), on the one row of the key\'s refund (beyond:<key>), the second figure added to its report',
            $rounds,
            ['released' => ['held', '', [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_UNRECONCILED], true, true, false], 'under-id' => ['held', '', [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_UNRECONCILED], true, true, false], 'refused' => ['held', '', [PaymentLedger::OUTCOME_UNRECONCILED, PaymentLedger::OUTCOME_UNRECONCILED], true, true, false]],
        );

        // [RC10] (round 6 pin, payments lane B) two gateway_moved words under two provider ids, 60.00 each on a payment
        // of 100.00, together: one is booked; the books refuse the other under the order's lock: kept for staff
        // (UNRECONCILED, refund_id its row, listed), never refused (main).
        $ord = $makeOrder('RC10', 100.0);
        $pay = $payStandard($ord, 'RC10', 100.0);
        [$held, $heldError, $a, $b] = $race(
            $ord,
            ['op' => 'moved', 'payment' => $pay, 'amount' => '60.00', 'provider' => 'rc10-a-' . $run],
            ['op' => 'moved', 'payment' => $pay, 'amount' => '60.00', 'provider' => 'rc10-b-' . $run],
        );
        $answers = [[$a['outcome'] ?? $a['error'] ?? null, (int) ($a['id'] ?? -1) > 0], [$b['outcome'] ?? $b['error'] ?? null, (int) ($b['id'] ?? -1) > 0]];
        sort($answers);
        $coreReports = \count(array_filter(PaymentLedger::unbookedProviderRefundsOfPayment($pay)['refunds'], static fn (array $r): bool => str_starts_with($r['reportId'], PaymentLedger::REPORT_RESERVATION_PREFIX)));
        $check('[RC10] (pin) two gateway_moved words of 60.00 on 100.00 together: one booked (refund_id > 0); the other, refused by the books under the lock, is kept: UNRECONCILED with refund_id > 0, listed as the core\'s report', [$held, $heldError, $answers, $coreReports], ['held', '', [[PaymentLedger::OUTCOME_OK, true], [PaymentLedger::OUTCOME_UNRECONCILED, true]], 1]);
    } else {
        $check('[RC4] the holder and the two writers start', [$holder !== null, $writerA !== null, $writerB !== null], [true, true, true]);
    }

    $stop($holder);
    $stop($writerA);
    $stop($writerB);

    // [RC3] an orphan: the process dies after reserving, before the provider is asked.
    $orphanOrder = $makeOrder('ORPHAN', 100.0);
    $orphanPay = $payStandard($orphanOrder, 'ORPHAN', 100.0);
    $send($worker, ['op' => 'reserve', 'payment' => $orphanPay, 'amount' => '70.00', 'then' => 'none', 'sleep' => 30]);
    $orphan = $read($worker);
    proc_terminate($worker['proc'], 9);
    @fclose($worker['pipes'][0]);
    @fclose($worker['pipes'][1]);
    proc_close($worker['proc']);
    $worker = null;
    $state = [$status((int) ($orphan['id'] ?? 0)), $poolOf($orphanOrder), str_contains((string) PaymentLedger::refundReservations(orderId: $orphanOrder)['list'], '#' . (int) ($orphan['id'] ?? 0))];
    $resolved = $form(['id' => (int) ($orphan['id'] ?? 0), 'id_order' => $orphanOrder, 'transaction_status' => 'failed']);
    $check(
        '[RC3] a process killed after reserving 70.00 (before or during its provider call): the reservation stays pending, reserved (30.00 left) and named, never released by time; staff release it in the payment form (failed): 100.00 left',
        [$orphan['outcome'] ?? $orphan['error'] ?? null, $state, $resolved['saved'], $poolOf($orphanOrder)],
        ['reserved', ['pending', 3000, true], true, 10000],
    );
}

$stop($worker);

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
$check('[X5] no shop row changed: the stub gateway\'s #__extensions row was this process\'s copy alone', ProcessSeam::untouched(), []);

echo "\nrefund-start-reservation: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

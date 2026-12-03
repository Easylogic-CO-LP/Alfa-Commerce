<?php

/**
 * The renewal chain, end to end, through a stub gateway.
 *
 * A subscription renews unattended, so every link of the chain is checked on
 * real rows: the gateway's stored-credential question at checkout
 * (onPaymentCredentialIntent), the credential it hands back when the origin
 * order completes (onPaymentStoreReference, then the vault), a renewal charged
 * against it (onPaymentChargeReference), and the payment row and schedule the
 * charge leaves behind.
 *
 * The gateway is a stub: it records what it is handed and answers what the arm
 * tells it to. It is reached through the engine's gateway seam and, for code
 * that boots a gateway by element, through the application's cache of booted
 * plugins — no real provider is ever called and no plugin is installed or
 * enabled.
 *
 * What is pinned, each against the defect it closes:
 *  - the intent is answered for an order with a subscription line: the order
 *    reader has no ->id, and reading it answered "no" for every order;
 *  - the credential is derived from the gateway's OWN completed payment — a
 *    refund row, another gateway's payment or a failed one is never handed
 *    over, and with none of its own the gateway is not asked at all;
 *  - the gateway is handed the order the admin model loads, behind the reader,
 *    not a bare row that answers the default currency and no lines;
 *  - re-entering the completed family stores no second credential;
 *  - a renewal charges the frozen price, books exactly one completed payment of
 *    that gateway, and advances the schedule once;
 *  - the next cycle gets its own order: a paid renewal order the method never
 *    moved to a completed status is not charged again (the ledger refused
 *    that second payment as an overpayment after the gateway had taken it);
 *  - a refusal enters dunning; a gateway that throws mid-charge does NOT (the
 *    money may have moved) — it is left for review and never charged again;
 *  - a charge the gateway answers PENDING (the provider may have taken the
 *    money) is booked as a pending payment carrying the provider's reference,
 *    and its cycle waits: scheduler re-runs never charge it again and never
 *    dun it, past the configured bound it is reported, never retried; the
 *    webhook's settlement advances the subscription once, a later refusal by
 *    the provider takes the ordinary failed-charge path, and a gateway that
 *    returns without answering is treated as unknown, never as a refusal;
 *  - a refusal books nothing and leaves the renewal order owed in full: the
 *    receivable, open for the customer to pay;
 *  - a pending row closed without the provider's word goes to review, never
 *    to a retry;
 *  - an alert retired before a new incident is raised again for it, and one
 *    the merchant dismissed during the incident stays dismissed, but never
 *    hides a later alert that says something else;
 *  - no second charge behind a pending answer: not when the bookkeeping
 *    after it fails, not when the ledger refuses the pending row, not when
 *    the reference is empty or carries a control character (nothing can
 *    settle those, so they go to review at once and nothing is booked);
 *  - a subscription closed while a renewal charge is unconcluded (cancelled
 *    now, at period end, with its origin order, or at its scheduled end)
 *    keeps that renewal order open and the merchant alerted, since the
 *    provider may still confirm money on it; so does an awaited charge whose
 *    pending row was closed without the provider's word, an authorised
 *    payment, and an order whose charges cannot be read. One owed with no
 *    charge in flight, or whose awaited charge the provider refused, is
 *    voided and its alerts retired;
 *  - a payment confirmed after a close never undoes it: a cancelled or
 *    expired subscription is not revived; a pending cancellation is granted
 *    the paid period and still closes;
 *  - every reference, pending or confirmed, is booked exactly as sent or not
 *    at all: surrounding spaces are kept and one as long as the ledger's
 *    column is booked whole, while one longer, one with a control character
 *    (C0 or C1), one that is not UTF-8, or an empty one is refused and goes
 *    to review at once;
 *  - one subscription's error does not end a scheduler run for the rest;
 *  - a failure never takes back an answer that says money may have moved;
 *  - a close that arrives while the gateway is being called stands, whatever
 *    the call answers: a confirmed charge does not revive or advance a
 *    cancelled subscription and leaves its alert standing; a pending
 *    cancellation is granted the paid period and still closes; a refusal
 *    does not put a closed subscription back into dunning, and the renewal
 *    order the close kept open is voided once the refusal concluded it;
 *  - an answer that the money may have moved never reaches dunning, even
 *    when writing it down fails;
 *  - the reference width is read before the gateway is called: an error
 *    there fails the cycle with nothing sent;
 *  - the one write of next_payment is conditional: a close, a resume or
 *    another advance since the row was read wins, and so does a close that
 *    lands while a cycle turns into a manual renewal;
 *  - no mandate is asked for, and no stored one charged, while the gateway
 *    says the method does not allow automatic renewals (renewalsAllowed()):
 *    the cycle renews through the payment link, never through dunning, and
 *    the stored credential is kept;
 *  - a subscription with no resolvable currency is not charged in the shop's
 *    default; a credential is charged only through the gateway that stored it;
 *  - the frozen unit prices keep the order line's precision (decimal(24,8)):
 *    a custom unit rate of 0.12345678 is not rounded at activation, so its
 *    renewal at 100000 is 12345.68, never 12345.70
 *    (w15-custom-price-finer-than-scale);
 *  - a renewal charges the subscription's frozen cycle authority and states
 *    its own money from it: the agreed unit rate times the quantity, rounded
 *    once, or the whole-line gross the origin line charged (100.00 for three
 *    renews at 100.00, never 33.33 x 3 = 99.99); the draft's gross IS
 *    renewalAmount() on a 0-, 2- and 3-place currency, its net is that gross
 *    split at the stored tax rate (0.07 x 1000 at 5.5% is 70.00 / 66.35,
 *    never 70.00 / 70.00), and every figure is exact decimal text
 *    (w25-renewals-with-main-release, w24-frozen-money-tiny-line-vat);
 *  - the agreed rate is frozen at activation from an origin line that charges
 *    it uncut and carried to every renewal with its custom pair, even after
 *    the origin's custom price is cleared (w24-renewal-keeps-custom-rate); a
 *    line that charges it under a cut renews at what it charged, with no rate;
 *  - a subscription with no frozen cycle total, or whose cycle would charge
 *    0.00 for goods priced above zero, is refused: no order, no charge;
 *  - the run leaves no stock-effect obligation of its orders behind
 *    (#__alfa_inventory_effect_outbox, one per status move of a renewal order).
 *
 * Every row is this run's own and removed by id; the census counts, in every
 * table the chain writes, the rows that belong to this run (other sessions run
 * suites on the same site at the same time, so a global count proves
 * nothing). The scheduler entry point (processDue) runs for real, but its due
 * set is narrowed to this run's subscriptions, so no subscription of the shop
 * is ever charged, dunned or swept by a run.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/subscriptions/renewal-chain-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Event\Payments\ChargeReferenceEvent;
use Alfa\Component\Alfa\Administrator\Event\Payments\StoreReferenceEvent;
use Alfa\Component\Alfa\Administrator\Event\Payments\StoredCredentialIntentEvent;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentReferenceVault;
use Alfa\Component\Alfa\Site\Service\Order\Order;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Plugin\Alfa\Subscriptions\Engine\SubscriptionEngine;
use Alfa\Plugin\Alfa\Subscriptions\Extension\Subscriptions;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('plg_alfa_subscriptions', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));
$app->loadDocument();

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

$pass = 0;
$fail = 0;
$skip = 0;

function check(string $label, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n       got:  " . var_export($got, true) . "\n       want: " . var_export($want, true) . "\n";
}

function skip(string $reason): void
{
    global $skip;

    $skip++;
    echo "  SKIP {$reason}\n";
}

/** One arm; a throw fails that arm and the run goes on. */
function arm(string $label, callable $body): void
{
    global $fail;

    try {
        $body();
    } catch (\Throwable $e) {
        $fail++;
        echo "  FAIL {$label} raised " . $e::class . ': ' . $e->getMessage() . "\n       at " . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

// The subscriptions plugin is not shipped with the component. Where it is not installed there is no engine to run,
// and the class below could not even be declared: the run says so and ends, on the record, before it.
if (!class_exists(SubscriptionEngine::class)) {
    echo "Subscriptions: the renewal chain\n", str_repeat('=', 70), "\n\n";
    skip('the subscriptions plugin is not installed on this install');
    echo "\nrenewal chain: {$pass} passed, {$fail} failed, {$skip} skipped\n";

    exit(0);
}

/**
 * The engine as the scheduler runs it, with its gateway seam pointed at this
 * run's stubs and its cycle and payment lookup reachable from here.
 */
final class RenewalChainEngine extends SubscriptionEngine
{
    /** @var array<string, object> element => stub */
    public array $gateways = [];

    protected function gatewayPlugin(string $gateway): ?object
    {
        return $this->gateways[$gateway] ?? null;
    }

    public function runCycle(object $subscription): string
    {
        return $this->chargeCycle(subscription: $subscription);
    }

    /** The renewal draft a cycle hands to OrderCreator. */
    public function draft(object $subscription): array
    {
        return $this->buildRenewalDraft(subscription: $subscription, origin: null);
    }

    /** What one cycle charges. */
    public function amount(object $subscription): Money
    {
        return $this->renewalAmount(subscription: $subscription);
    }

    public function completedPayment(int $orderId, string $gateway): ?object
    {
        return $this->loadCompletedPayment(orderId: $orderId, gateway: $gateway);
    }

    public function enabledGateway(string $gateway): ?object
    {
        return parent::gatewayPlugin($gateway);
    }

    /** @var int[] The only subscriptions processDue() may see: this run's. */
    public array $dueScope = [];

    /** A later scheduler run: the moment the due set is read at (null = now). */
    public ?string $clock = null;

    protected function dueSubscriptions(string $now, int $limit): array
    {
        // The engine's own due query, narrowed to this run's rows.
        return \array_slice(array_values(array_filter(
            parent::dueSubscriptions(now: $this->clock ?? $now, limit: 100000),
            fn (object $row): bool => \in_array((int) $row->id, $this->dueScope, true),
        )), 0, $limit);
    }

    protected function sweepOrphanNotices(): void
    {
        // Housekeeping over every subscription's alerts, not this run's.
    }

    /** An attempt result whose write fails, as a lost database write would (null = none). */
    public ?int $crashOnResult = null;

    /** Whether an attempt's error write without a result fails, as the unknown-outcome branch writes it. */
    public bool $crashOnErrorStamp = false;

    protected function stampAttempt(int $attemptId, ?int $orderId = null, ?int $result = null, ?string $error = null): void
    {
        if ($result !== null && $result === $this->crashOnResult) {
            throw new \RuntimeException('suite: the attempt row could not be written');
        }

        if ($this->crashOnErrorStamp && $result === null && $error !== null) {
            throw new \RuntimeException('suite: the attempt row could not be written');
        }

        parent::stampAttempt(attemptId: $attemptId, orderId: $orderId, result: $result, error: $error);
    }

    /** Whether reading an order's charges fails, as a lost database connection would. */
    public bool $crashOnUnconcluded = false;

    protected function chargeUnconcluded(int $subscriptionId, int $orderId): bool
    {
        if ($this->crashOnUnconcluded) {
            throw new \RuntimeException('suite: the charges on the order could not be read');
        }

        return parent::chargeUnconcluded(subscriptionId: $subscriptionId, orderId: $orderId);
    }

    /** Whether reading the ledger's reference width fails, as a lost database connection would. */
    public bool $crashOnWidth = false;

    protected function referenceWidth(): int
    {
        if ($this->crashOnWidth) {
            throw new \RuntimeException('suite: the ledger\'s reference column could not be read');
        }

        return parent::referenceWidth();
    }

    /** A subscription whose status write fails (0 = none). */
    public int $crashOnStatusFor = 0;

    protected function setStatus(int $subscriptionId, int $status): void
    {
        if ($subscriptionId === $this->crashOnStatusFor) {
            throw new \RuntimeException('suite: the subscription status could not be written');
        }

        parent::setStatus(subscriptionId: $subscriptionId, status: $status);
    }
}

/** A gateway that stores and charges nothing real: it records and answers. */
$makeStub = static fn (string $element): CMSPlugin => new class (['type' => 'alfa-payments', 'name' => $element, 'params' => '{}']) extends CMSPlugin {
    public array $stored = [];
    public array $charged = [];
    public string $mode = 'succeed';
    public string $transaction = '';
    public array $payload = [];
    /** What renewalsAllowed() answers, and the methods it was asked about. */
    public bool $renewals = true;
    public array $asked = [];
    /** Run while the charge is in the gateway's hands, before it answers. */
    public ?\Closure $during = null;
    /** Run while the gateway is asked whether the method renews, before it answers. */
    public ?\Closure $whileAsked = null;

    /**
     * Why the arms that charge through the stub in 'succeed' or 'pending' mode are red: said once on the run, where the
     * stub is first driven so, and again under the tally when an arm failed.
     */
    public const CHARGE_CONTRACT = 'the subscriptions plugin books its own renewal payment and does not take the payment row id a 2.3.0 gateway answers with;'
        . ' the stub keeps the old calls (setSuccess and setPending without that id, which the event refuses), so the arms that charge'
        . ' through it fail until the plugin follows the charge contract';

    /** Whether the run has been told CHARGE_CONTRACT: both stubs are this one class, so it is said once. */
    public static bool $toldContract = false;

    public function supportsRecurring(): bool
    {
        return true;
    }

    public function renewalsAllowed(int $methodId): bool
    {
        $this->asked[] = $methodId;

        if ($this->whileAsked !== null) {
            ($this->whileAsked)();
        }

        return $this->renewals;
    }

    public function onPaymentStoreReference(StoreReferenceEvent $event): void
    {
        $order = $event->getOrder();
        $this->stored[] = [
            'reader' => $order instanceof Order,
            'order' => $order->id(),
            'lines' => \count($order->items()),
            'currency' => $order->currency()->getId(),
            'payment' => (int) ($event->getPayment()->id ?? 0),
        ];

        $event->setReference($this->payload, 'Stub 0000');
    }

    public function onPaymentChargeReference(ChargeReferenceEvent $event): void
    {
        $order = $event->getOrder();
        $amount = $event->getAmount();
        $this->charged[] = [
            'order' => $order->id(),
            'lines' => \count($order->items()),
            'currency' => $order->currency()->getId(),
            'minor' => $amount->getMinorUnits(),
            'code' => $event->getCurrencyCode(),
            'amountCode' => $amount->getCurrency()->getCode(),
            'reference' => $event->getReference(),
            'operation' => $event->getOperation(),
        ];

        if ($this->during !== null) {
            ($this->during)();
        }

        // A success or a pending answer below is the one a gateway gave before it booked its own attempt row: it names no
        // row, and the event refuses it with an ArgumentCountError. The engine reads that as an outcome nobody knows, and
        // every arm drives the stub inside arm(), which catches whatever escapes, so the later arms and the teardown still
        // run. The calls stay as they are until the subscriptions plugin follows the charge contract.
        if (!self::$toldContract && \in_array($this->mode, ['succeed', 'pending'], true)) {
            self::$toldContract = true;
            echo '  NOTE ', self::CHARGE_CONTRACT, "\n";
        }

        match ($this->mode) {
            'succeed' => $event->setSuccess($this->transaction),
            'refuse' => $event->setFailure('declined by the stub'),
            'pending' => $event->setPending($this->transaction, 'the provider is still processing the charge'),
            'silent' => null,
            'throw' => throw new \RuntimeException('stub: the connection dropped after the request was sent'),
        };
    }
};

/** Source with comments stripped; an empty read is an error, never a pass. */
$code = static function (string $path): string {
    $source = is_file($path) ? (string) file_get_contents($path) : '';

    if ($source === '') {
        throw new \RuntimeException('nothing to read at ' . $path);
    }

    $out = '';

    foreach (token_get_all($source) as $token) {
        if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $out .= \is_string($token) ? $token : $token[1];
    }

    return $out;
};

echo "Subscriptions: the renewal chain\n", str_repeat('=', 70), "\n\n";

$tag = bin2hex(random_bytes(3));
$stubType = 'rcstub' . $tag;
$otherType = 'rcother' . $tag;

$stub = $makeStub($stubType);
$other = $makeStub($otherType);
// Booted by element, the stubs are what the application hands out: seeded
// where it keeps booted plugins, so no plugin is installed or enabled.
ExtensionHelper::$extensions[PluginInterface::class][$stubType . ':alfa-payments'] = $stub;
ExtensionHelper::$extensions[PluginInterface::class][$otherType . ':alfa-payments'] = $other;

// ── the census ──────────────────────────────────────────────────────────────
// Scoped to this run: other sessions run suites on the same site at the same
// time, so a global row count proves nothing. Every table that carries an
// order id is swept and counted for this run's orders.
$orderTables = array_values(array_filter(
    $db->setQuery("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'id_order'")->loadColumn() ?: [],
    static fn (string $table): bool => str_starts_with($table, $p . 'alfa_'),
));

$made = ['orders' => [], 'methods' => [], 'items' => [], 'nameTables' => [], 'fields' => [], 'values' => [],
    'options' => [], 'addresses' => [], 'subscriptions' => [], 'references' => [], 'currencies' => [], 'users' => []];
$tornDown = false;

$ids = static fn (array $list): array => array_values(array_unique(array_filter(array_map('intval', $list))));

/**
 * What this run owns, resolved from what it made: its orders, every renewal
 * order linked to its subscriptions and every order paid with its methods; its
 * subscriptions, and every subscription of its orders or methods.
 */
$owned = static function () use ($db, $p, $ids, &$made): array {
    $methods = $ids($made['methods']);
    $orders = $ids($made['orders']);
    $subscriptions = $ids($made['subscriptions']);
    $in = static fn (array $list): string => $list !== [] ? implode(',', $list) : 'NULL';

    $subscriptions = $ids(array_merge($subscriptions, $db->setQuery(
        "SELECT id FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order IN ({$in($orders)}) OR id_payment_method IN ({$in($methods)})",
    )->loadColumn() ?: []));
    $orders = $ids(array_merge($orders, $db->setQuery(
        "SELECT id_order FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_subscription IN ({$in($subscriptions)})",
    )->loadColumn() ?: [], $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders` WHERE id_payment_method IN ({$in($methods)})",
    )->loadColumn() ?: []));

    return ['orders' => $orders, 'subscriptions' => $subscriptions, 'methods' => $methods, 'items' => $ids($made['items']),
        'fields' => $ids($made['fields']), 'values' => $ids($made['values']), 'options' => $ids($made['options']),
        'addresses' => $ids($made['addresses']), 'currencies' => $ids($made['currencies']), 'users' => $ids($made['users']),
        'nameTables' => array_values(array_unique($made['nameTables']))];
};

/** Every alert key this run can raise. */
$alertKeys = static function (array $own) use ($db): string {
    $keys = [];

    foreach ($own['subscriptions'] as $id) {
        $keys[] = $db->quote('subscription:' . $id . ':failure');
        $keys[] = $db->quote('subscription:' . $id . ':review');
    }

    foreach ($own['orders'] as $id) {
        $keys[] = $db->quote('order:' . $id);
    }

    return $keys !== [] ? implode(',', $keys) : 'NULL';
};

/** The rows of this run still in the database, per table: empty after the teardown, whatever other sessions do. */
$censusOf = static function (array $own) use ($db, $p, $orderTables, $alertKeys): array {
    $in = static fn (array $list): string => $list !== [] ? implode(',', $list) : 'NULL';
    $count = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
    [$orders, $subs, $methods, $items, $fields] = [$in($own['orders']), $in($own['subscriptions']), $in($own['methods']), $in($own['items']), $in($own['fields'])];

    $counts = [
        'plg_alfa_subscriptions' => $count("SELECT COUNT(*) FROM `{$p}plg_alfa_subscriptions` WHERE id IN ({$subs}) OR id_payment_method IN ({$methods})"),
        'plg_alfa_subscriptions_orders' => $count("SELECT COUNT(*) FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_subscription IN ({$subs}) OR id_order IN ({$orders})"),
        'plg_alfa_subscriptions_attempts' => $count("SELECT COUNT(*) FROM `{$p}plg_alfa_subscriptions_attempts` WHERE id_subscription IN ({$subs})"),
        'alfa_orders' => $count("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id IN ({$orders}) OR id_payment_method IN ({$methods})"),
        'alfa_payments' => $count("SELECT COUNT(*) FROM `{$p}alfa_payments` WHERE id IN ({$methods})"),
        'alfa_payment_references' => $count("SELECT COUNT(*) FROM `{$p}alfa_payment_references` WHERE id_payment_method IN ({$methods}) OR id_origin_order IN ({$orders})"),
        'alfa_inventory_operations' => $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$orders})"),
        // A status move of an order that changes its stock claim records the obligation here, keyed by order_id
        // (not id_order), so the id_order sweep below does not reach it.
        'alfa_inventory_effect_outbox' => $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id IN ({$orders})"),
        'alfa_notifications' => $count("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$alertKeys($own)})"),
        // An order created or moved is told to the shop's webhook receivers: a row of the outgoing queue, keyed by
        // subject_id (not id_order), so the id_order sweep below does not reach it.
        'alfa_outbound_deliveries' => $count("SELECT COUNT(*) FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id IN ({$orders})"),
        'alfa_items' => $count("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id IN ({$items})"),
        'alfa_items_prices' => $count("SELECT COUNT(*) FROM `{$p}alfa_items_prices` WHERE item_id IN ({$items})"),
        'alfa_items_categories' => $count("SELECT COUNT(*) FROM `{$p}alfa_items_categories` WHERE item_id IN ({$items})"),
        'alfa_item_fields' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_fields` WHERE id IN ({$fields})"),
        'alfa_item_field_values' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_field_values` WHERE id IN ({$in($own['values'])}) OR item_field_id IN ({$fields})"),
        'alfa_item_option_values' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_option_values` WHERE id IN ({$in($own['options'])}) OR item_id IN ({$items})"),
        'alfa_item_combination_field_params' => $count("SELECT COUNT(*) FROM `{$p}alfa_item_combination_field_params` WHERE field_id IN ({$fields}) OR item_id IN ({$items})"),
        'alfa_user_info' => $count("SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id IN ({$in($own['addresses'])})"),
        'alfa_currencies' => $count("SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE id IN ({$in($own['currencies'])})"),
        'users' => $count("SELECT COUNT(*) FROM `{$p}users` WHERE id IN ({$in($own['users'])})"),
    ];

    foreach ($orderTables as $table) {
        $counts[substr($table, \strlen($p))] = $count('SELECT COUNT(*) FROM ' . $db->quoteName($table) . " WHERE id_order IN ({$orders})");
    }

    foreach ($own['nameTables'] as $table) {
        $counts[substr($table, \strlen($p))] = $count('SELECT COUNT(*) FROM ' . $db->quoteName($table) . " WHERE id_item IN ({$items})");
    }

    return array_filter($counts);
};

// When the run began, before its first fixture: a committed write of an order's facts (a renewal payment the ledger
// books, a settled or superseded payment row) owes the shop's reconciliation check a delayed run that no id of the run
// names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use ($db, $p, $since, $owned, $alertKeys, $censusOf, $orderTables, &$tornDown): void {
    if ($tornDown) {
        return;
    }

    $tornDown = true;
    $own = $owned();
    $before = $censusOf($own);
    $orders = $own['orders'];
    $subscriptions = $own['subscriptions'];
    $methods = $own['methods'];

    try {
        if ($subscriptions !== []) {
            $list = implode(',', $subscriptions);

            $db->setQuery("DELETE FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_subscription IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}plg_alfa_subscriptions_attempts` WHERE id_subscription IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}plg_alfa_subscriptions` WHERE id IN ({$list})")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$alertKeys($own)})")->execute();

        if ($orders !== [] || $methods !== []) {
            $where = [];
            $orders !== [] && $where[] = 'id_origin_order IN (' . implode(',', $orders) . ')';
            $methods !== [] && $where[] = 'id_payment_method IN (' . implode(',', $methods) . ')';
            $db->setQuery("DELETE FROM `{$p}alfa_payment_references` WHERE " . implode(' OR ', $where))->execute();
        }

        if ($orders !== []) {
            $list = implode(',', $orders);

            foreach ($orderTables as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_order IN ({$list})")->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})")->execute();
            // Exactly the stock-effect obligations of this run's own orders.
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id IN ({$list})")->execute();
            // What the outgoing queue holds to tell of these orders, so no receiver is told of an order that is gone.
            $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id IN ({$list})")->execute();
        }

        foreach ($methods as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_payments` WHERE id = " . $id)->execute();
        }

        foreach ($own['options'] as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_item_combination_field_params` WHERE scope = 'option' AND scope_id = " . $id)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_item_option_values` WHERE id = " . $id)->execute();
        }

        foreach ($own['values'] as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_item_field_values` WHERE id = " . $id)->execute();
        }

        foreach ($own['fields'] as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_item_combination_field_params` WHERE field_id = " . $id)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_item_fields` WHERE id = " . $id)->execute();
        }

        foreach ($own['items'] as $id) {
            foreach ($own['nameTables'] as $table) {
                $db->setQuery('DELETE FROM ' . $db->quoteName($table) . ' WHERE id_item = ' . $id)->execute();
            }

            $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE item_id = " . $id)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_items_categories` WHERE item_id = " . $id)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id = " . $id)->execute();
        }

        foreach ($own['addresses'] as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id = " . $id)->execute();
        }

        foreach ($own['currencies'] as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_currencies` WHERE id = " . $id)->execute();
        }

        // The subscriber last: every row above that names the account is gone by now.
        foreach ($own['users'] as $id) {
            $db->setQuery("DELETE FROM `{$p}users` WHERE id = " . $id)->execute();
        }
    } finally {
        // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: the
        // last write, after every one above, and even when one of them failed. It never throws.
        DelayedRuns::withdraw(db: $db, since: $since);
    }

    // The census sees this run's rows before the sweep, so an empty one after it means something.
    check('the run left no row of its own behind, in any table it writes, the stock-effect obligations of its orders included',
        [($before['alfa_orders'] ?? 0) > 0 && ($before['alfa_order_payments'] ?? 0) > 0 && ($before['plg_alfa_subscriptions'] ?? 0) > 0,
            ($before['alfa_inventory_effect_outbox'] ?? 0) > 0, $censusOf($own)],
        [true, true, []]);
    check('no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
};

register_shutdown_function(static function () use ($teardown, &$tornDown): void {
    if (!$tornDown) {
        $teardown();
        fwrite(STDERR, "renewal-chain-suite: fixtures removed by the shutdown net — the run did not finish.\n");
    }
});

/** One column-complete INSERT: NOT NULL columns without a default get a neutral value. */
$insert = static function (string $table, array $values) use ($db): int {
    $row = [];

    foreach ($db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadObjectList() as $column) {
        if ($column->Extra === 'auto_increment') {
            continue;
        }

        if (\array_key_exists($column->Field, $values)) {
            $row[$column->Field] = $values[$column->Field];
            continue;
        }

        if ($column->Null === 'YES' || $column->Default !== null) {
            continue;
        }

        $type = strtolower($column->Type);
        $row[$column->Field] = (str_contains($type, 'int') || str_contains($type, 'decimal') || str_contains($type, 'float')) ? 0
            : (str_contains($type, 'date') ? Factory::getDate()->toSql() : '');
    }

    $object = (object) $row;
    $db->insertObject($table, $object);

    return (int) $db->insertid();
};

try {
    // ── fixtures ────────────────────────────────────────────────────────────
    // The subscriber is an account of this run's own, never a customer of the shop: a renewal order takes its name and
    // address from the account, and the run stores a card reference and writes orders for it.
    $account = (object) ['name' => 'Renewal Chain', 'username' => 'alfa.renewalchain.' . $tag, 'email' => 'renewal-chain-' . $tag . '@example.test',
        'password' => '', 'block' => 0, 'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'activation' => '', 'params' => '{}', 'authProvider' => ''];
    $db->insertObject('#__users', $account, 'id');
    $subscriber = (int) $account->id;
    $made['users'][] = $subscriber;
    $quiet = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND is_completed = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();
    $category = (int) $db->setQuery("SELECT category_id FROM `{$p}alfa_items_categories` WHERE category_id > 0 ORDER BY category_id ASC", 0, 1)->loadResult();

    check('0. the run has an account of its own, and the shop a quiet open status and a category to build on', [$subscriber > 0, $quiet > 0, $category > 0], [true, true, true]);

    if ($subscriber <= 0 || $quiet <= 0 || $category <= 0) {
        throw new \RuntimeException('the fixture preconditions are not met on this database');
    }

    $stamp = gmdate('Y-m-d H:i:s');

    // Two unpublished methods of two stub gateways.
    $methodId = $insert('#__alfa_payments', ['type' => $stubType, 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 0, 'state' => 0]);
    $made['methods'][] = $methodId;
    $otherMethodId = $insert('#__alfa_payments', ['type' => $otherType, 'color' => '', 'bg_color' => '', 'params' => '{}', 'show_on_product' => 0, 'state' => 0]);
    $made['methods'][] = $otherMethodId;

    // An unpublished item with a subscription field of this run's own. Its stock
    // is not tracked, so it carries no stock figures: only the inventory service
    // writes those.
    $item = (object) ['id_category_default' => $category, 'sku' => 'ALFA-RENEW-' . $tag,
        'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0, 'weight' => 0.5, 'is_virtual' => 1, 'state' => 0, 'modified' => $stamp];
    $db->insertObject('#__alfa_items', $item, 'id');
    $itemId = (int) $item->id;
    $made['items'][] = $itemId;
    $link = (object) ['item_id' => $itemId, 'category_id' => $category];
    $db->insertObject('#__alfa_items_categories', $link);

    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_items\\_%'")->loadColumn() as $table) {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            continue;
        }

        $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

        if (!\in_array('id_item', $columns, true) || !\in_array('name', $columns, true)) {
            continue;
        }

        $nameRow = (object) ['id_item' => $itemId, 'name' => 'Renewal chain fixture', 'alias' => 'renewal-chain-fixture-' . $itemId];
        $db->insertObject($table, $nameRow);
        $made['nameTables'][] = $table;
    }

    // An item field is named by its id; a database the update has not reached yet still holds the old key column.
    $fieldKey = array_key_exists('field_name', $db->getTableColumns('#__alfa_item_fields'));
    $field = (object) (($fieldKey ? ['field_name' => 'renew-plan-' . $itemId] : []) + ['type' => 'subscription', 'informational' => 0, 'required' => 0,
        'filterable' => 0, 'searchable' => 0, 'show_on_listing' => 0, 'params' => '{}', 'state' => 0, 'ordering' => 0,
        'created_by' => 0, 'modified_by' => 0]);
    $db->insertObject('#__alfa_item_fields', $field, 'id');
    $fieldId = (int) $field->id;
    $made['fields'][] = $fieldId;

    $value = (object) ['item_field_id' => $fieldId, 'params' => '{}', 'state' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0];
    $db->insertObject('#__alfa_item_field_values', $value, 'id');
    $valueId = (int) $value->id;
    $made['values'][] = $valueId;

    $option = (object) ['item_id' => $itemId, 'value_id' => $valueId, 'operation' => null, 'amount' => null, 'apply_on' => null, 'ordering' => 0];
    $db->insertObject('#__alfa_item_option_values', $option, 'id');
    $made['options'][] = (int) $option->id;

    $terms = (object) ['scope' => 'option', 'scope_id' => (int) $option->id, 'field_id' => $fieldId, 'item_id' => $itemId,
        'params' => json_encode(['period' => 'month', 'interval_count' => 1, 'trial_days' => 0, 'signup_fee' => 0])];
    $db->insertObject('#__alfa_item_combination_field_params', $terms);

    $address = (object) ['id_user' => $subscriber, 'name' => 'Renewal Chain', 'email' => 'renewal-chain@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $made['addresses'][] = (int) $address->id;

    /** An order on the stub method; with $subscribe, its line carries the plan. */
    $order = static function (bool $subscribe) use ($db, $subscriber, $quiet, $itemId, $fieldId, $valueId, $address, $methodId, &$made): int {
        $created = OrderCreator::create(draft: [
            'id_user' => $subscriber,
            'customer_name' => 'Renewal Chain',
            'customer_email' => (string) $address->email,
            'id_order_status' => $quiet,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice' => (int) $address->id,
            'id_payment_method' => $methodId,
            'source' => 'admin',
            'created_by' => 0,
            'actor_name' => 'Renewal chain suite',
            'deduct_stock' => false,
            'lines' => [['id_item' => $itemId, 'quantity' => 1, 'total_price_tax_excl' => '10.00', 'total_price_tax_incl' => '12.40',
                'tax_rate' => 24.0, 'tax_name' => 'VAT 24%']],
        ]);
        $orderId = (int) $created->orderId;
        $made['orders'][] = $orderId;

        if ($subscribe) {
            $choice = (object) ['id_order_item' => (int) $created->lineIds[0], 'id_order' => $orderId, 'id_item_field' => $fieldId, 'id_item_field_value' => $valueId];
            $db->insertObject('#__alfa_order_item_fields', $choice, 'id');
        }

        return $orderId;
    };

    $origin = $order(true);      // subscribes; the stub's own payment among others
    $unpaid = $order(true);      // subscribes; no payment of the stub's own
    $plain = $order(false);      // no subscription line

    $currencyId = (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$origin}")->loadResult();
    $scale = Currency::loadById($currencyId)->getDecimalPlaces();

    /** A payment row written by hand: this run decides its type, gateway and status. */
    $payment = static function (int $orderId, int $method, string $gateway, string $type, string $status, string $txn, ?int $refunds = null)
        use ($insert, $currencyId, $scale): int {
        return $insert('#__alfa_order_payments', ['id_order' => $orderId, 'id_currency' => $currencyId, 'currency_scale' => $scale,
            'amount' => 12.4, 'id_payment_method' => $method, 'payment_method' => 'Renewal chain', 'payment_method_type' => $gateway,
            'id_refunded_payment' => $refunds, 'payment_type' => $type, 'transaction_status' => $status, 'transaction_id' => $txn,
            'added' => gmdate('Y-m-d H:i:s')]);
    };

    // Oldest first: the stub's own payment, then a refund of it, another
    // gateway's payment and a failed try — every one newer than the right answer.
    $own = $payment($origin, $methodId, $stubType, 'payment', 'completed', 'RC-OWN-' . $tag);
    $refund = $payment($origin, $methodId, $stubType, 'refund', 'completed', 'RC-REFUND-' . $tag, $own);
    $foreign = $payment($origin, $otherMethodId, $otherType, 'payment', 'completed', 'RC-FOREIGN-' . $tag);
    $failed = $payment($origin, $methodId, $stubType, 'payment', 'failed', 'RC-FAILED-' . $tag);

    // The unpaid order: a refund and another gateway's payment, nothing of the stub's.
    $payment($unpaid, $methodId, $stubType, 'refund', 'completed', 'RC-U-REFUND-' . $tag);
    $payment($unpaid, $otherMethodId, $otherType, 'payment', 'completed', 'RC-U-FOREIGN-' . $tag);

    $row = static fn (int $orderId): object => $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadObject();
    $modelOrder = static fn (int $orderId): Order => Order::of(
        $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true])->getItem($orderId),
    );

    $engine = new RenewalChainEngine();
    $engine->gateways = [$stubType => $stub, $otherType => $other];

    // ── A. the intent ───────────────────────────────────────────────────────
    echo "[A] the stored-credential question at checkout\n";

    arm('A', static function () use ($app, $origin, $plain, $row, $modelOrder): void {
        $plugin = $app->bootPlugin('subscriptions', 'alfa');
        $ask = static function (object $order) use ($plugin): bool {
            $event = new StoredCredentialIntentEvent('onPaymentCredentialIntent', ['order' => $order]);
            $plugin->onPaymentCredentialIntent($event);

            return $event->isRequired();
        };

        check('A1. an order with a subscription line needs a stored credential (the reader a gateway passes)', $ask($modelOrder($origin)), true);
        check('A2. and so it does when the gateway holds a bare order row', $ask(Order::of($row($origin))), true);
        check('A3. an order without one does not', $ask($modelOrder($plain)), false);
    });

    arm('A4', static function () use ($app, $origin, $modelOrder): void {
        if (!PluginHelper::isEnabled('alfa', 'subscriptions')) {
            skip('A4. the dispatched question: the subscriptions plugin is not enabled on this install');

            return;
        }

        // The way every gateway asks: dispatched, to whoever listens.
        PluginHelper::importPlugin('alfa');
        $event = new StoredCredentialIntentEvent('onPaymentCredentialIntent', ['order' => $modelOrder($origin)]);
        $app->getDispatcher()->dispatch('onPaymentCredentialIntent', $event);

        check('A4. dispatched as a gateway dispatches it, the question is answered yes', $event->isRequired(), true);
    });

    // ── B. the credential ───────────────────────────────────────────────────
    echo "\n[B] the credential stored when the origin order completes\n";

    arm('B0', static function () use ($engine, $origin, $unpaid, $own, $foreign, $stubType, $otherType): void {
        check('B0a. the payment a credential comes from is the gateway\'s own completed PAYMENT — not the newer refund, foreign payment or failed try',
            (int) ($engine->completedPayment($origin, $stubType)->id ?? 0), $own);
        check('B0b. another gateway\'s is its own', (int) ($engine->completedPayment($origin, $otherType)->id ?? 0), $foreign);
        check('B0c. an order holding only a refund and a foreign payment has none for the stub, and no gateway names none',
            [$engine->completedPayment($unpaid, $stubType), $engine->completedPayment($origin, '')], [null, null]);
    });

    arm('B1', static function () use ($engine, $stub, $db, $p, $origin, $own, $row, $methodId, $stubType, $currencyId, $tag): void {
        $stub->stored = [];
        $stub->payload = ['token' => 'mandate-' . $tag];
        $created = $engine->activateForOrder($row($origin));

        check('B1a. activation subscribes the line and asks the stub once', [$created, \count($stub->stored)], [1, 1]);
        check('B1b. handing it its own completed payment and the order as the admin model loads it, behind the reader',
            $stub->stored[0] ?? null,
            ['reader' => true, 'order' => $origin, 'lines' => 1, 'currency' => $currencyId, 'payment' => $own]);

        $subscription = $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$origin}")->loadObject();
        $vault = $subscription === null ? null : PaymentReferenceVault::findActive((int) $subscription->id_payment_reference);

        check('B1c. the credential is in the vault under the stub gateway and the method, bound to the origin order',
            $vault === null ? null : [$vault->gateway, (int) $vault->id_payment_method, (int) $vault->id_origin_order, $vault->reference],
            [$stubType, $methodId, $origin, ['token' => 'mandate-' . $tag]]);
        check('B1d. and the subscription renews automatically on it',
            $subscription === null ? null : [(int) $subscription->requires_manual_renewal, (int) $subscription->id_payment_method], [0, $methodId]);
    });

    arm('B2', static function () use ($engine, $stub, $db, $p, $origin, $row): void {
        $stub->stored = [];
        $created = $engine->activateForOrder($row($origin));

        check('B2. re-entering the completed family creates nothing and stores no second credential',
            [$created, \count($stub->stored), (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_payment_references` WHERE id_origin_order = {$origin}")->loadResult()],
            [0, 0, 1]);
    });

    arm('B3', static function () use ($engine, $stub, $db, $p, $unpaid, $row): void {
        $stub->stored = [];
        $created = $engine->activateForOrder($row($unpaid));
        $subscription = $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$unpaid}")->loadObject();

        check('B3. with no completed payment of its own the gateway is not asked, and the subscription renews manually',
            [$created, \count($stub->stored), $subscription === null ? null : [(int) $subscription->requires_manual_renewal, $subscription->id_payment_reference],
                (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_payment_references` WHERE id_origin_order = {$unpaid}")->loadResult()],
            [1, 0, [1, null], 0]);
    });

    // ── C. the renewal ──────────────────────────────────────────────────────
    echo "\n[C] a renewal charged against the stored credential\n";

    // A subscription of its own, so the charge arms stand on the charge path
    // alone: seeded on the plain order, with a credential in the vault.
    $now = gmdate('Y-m-d H:i:s');
    $referenceId = PaymentReferenceVault::store(userId: $subscriber, paymentMethodId: $methodId, gateway: $stubType,
        originOrderId: $plain, reference: ['token' => 'seeded-' . $tag], label: 'Stub 0000');
    $seed = (object) ['id_user' => $subscriber, 'id_origin_order' => $plain, 'id_payment_method' => $methodId,
        'id_payment_reference' => $referenceId, 'id_item' => $itemId, 'id_combination' => null, 'quantity' => 1,
        'name' => json_encode(['*' => 'Renewal chain fixture']), 'sku' => 'ALFA-RENEW-' . $tag,
        'unit_price_tax_excl' => '10.00', 'unit_price_tax_incl' => '12.40', 'total_price_tax_incl' => '12.40', 'custom_unit_price_tax_incl' => null,
        'tax_rate' => '24.000', 'tax_name' => 'VAT 24%', 'id_currency' => $currencyId, 'period' => 'month', 'interval_count' => 1, 'trial_end' => null,
        'next_payment' => '2026-01-15 10:00:00', 'end_date' => null, 'status' => 1, 'requires_manual_renewal' => 0,
        'failure_count' => 0, 'suspension_count' => 0, 'created' => $now, 'created_by' => $subscriber, 'modified' => $now, 'modified_by' => $subscriber];
    $db->insertObject('#__plg_alfa_subscriptions', $seed, 'id');
    $subscriptionId = (int) $seed->id;
    $made['subscriptions'][] = $subscriptionId;

    $load = static fn (): object => $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id = {$subscriptionId}")->loadObject();
    $attempt = static fn (string $cycle): ?object => $db->setQuery(
        "SELECT * FROM `{$p}plg_alfa_subscriptions_attempts` WHERE id_subscription = {$subscriptionId} AND cycle = " . $db->quote($cycle),
    )->loadObject() ?: null;
    $renewals = static fn (): array => array_map('intval', $db->setQuery(
        "SELECT id_order FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_subscription = {$subscriptionId} AND relation = 'renewal' ORDER BY id_order",
    )->loadColumn() ?: []);
    $expected = Money::of(12.4, Currency::loadById($currencyId));

    arm('C1', static function () use ($engine, $stub, $db, $p, $load, $attempt, $renewals, $expected, $currencyId, $methodId, $stubType, $referenceId, $tag): void {
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-RENEW-' . $tag;

        $outcome = $engine->runCycle($load());
        $renewal = $renewals()[0] ?? 0;

        check('C1a. the cycle is charged, once, through the stub', [$outcome, \count($stub->charged), $renewal > 0], ['charged', 1, true]);
        check('C1b. handed the renewal order as the model loads it, the frozen price exactly, in its currency, and the stored credential',
            $stub->charged[0] ?? null,
            ['order' => $renewal, 'lines' => 1, 'currency' => $currencyId, 'minor' => $expected->getMinorUnits(),
                'code' => $expected->getCurrency()->getCode(), 'amountCode' => $expected->getCurrency()->getCode(),
                'reference' => ['token' => 'seeded-' . $tag], 'operation' => 'charge']);

        $rows = $db->setQuery("SELECT payment_type, transaction_status, transaction_id, payment_method_type, id_payment_method, amount
            FROM `{$p}alfa_order_payments` WHERE id_order = {$renewal}")->loadObjectList() ?: [];

        check('C1c. the renewal order carries ONE completed payment of that gateway, for that transaction and amount',
            array_map(static fn (object $r): array => [$r->payment_type, $r->transaction_status, $r->transaction_id, $r->payment_method_type,
                (int) $r->id_payment_method, Money::of((float) $r->amount, $expected->getCurrency())->getMinorUnits()], $rows),
            [['payment', 'completed', 'RC-RENEW-' . $tag, $stubType, $methodId, $expected->getMinorUnits()]]);

        $after = $load();
        $cycle = $attempt('2026-01-15 10:00:00');

        check('C1d. the attempt is handled and bound to that order; the schedule moves exactly one month',
            [(int) ($cycle->result ?? -1), (int) ($cycle->id_renewal_order ?? 0), $after->next_payment, (int) $after->status, (int) $after->failure_count],
            [SubscriptionEngine::ATTEMPT_HANDLED, $renewal, '2026-02-15 10:00:00', 1, 0]);
        check('C1e. and the credential is stamped as used',
            $db->setQuery("SELECT last_used_at IS NOT NULL FROM `{$p}alfa_payment_references` WHERE id = {$referenceId}")->loadResult() == 1, true);
    });

    arm('C2', static function () use ($engine, $stub, $db, $p, $load, $attempt, $renewals, $expected, $stubType, $tag): void {
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-RENEW2-' . $tag;

        // The first cycle's order is paid, but no completed status is mapped
        // on the method, so it still sits in an open status.
        $outcome = $engine->runCycle($load());
        $orders = $renewals();
        $second = $orders[1] ?? 0;
        $cycle = $attempt('2026-02-15 10:00:00');
        $rows = $second > 0 ? $db->setQuery("SELECT transaction_status, transaction_id, payment_method_type, amount
            FROM `{$p}alfa_order_payments` WHERE id_order = {$second}")->loadObjectList() : [];

        check('C2a. the next cycle gets an order of its own instead of re-charging the settled one',
            [$outcome, \count($orders), (int) ($cycle->id_renewal_order ?? 0) === $second && $second > 0], ['charged', 2, true]);
        check('C2b. and its payment is booked there, so the charge the gateway took is on the ledger',
            array_map(static fn (object $r): array => [$r->transaction_status, $r->transaction_id, $r->payment_method_type,
                Money::of((float) $r->amount, $expected->getCurrency())->getMinorUnits()], $rows),
            [['completed', 'RC-RENEW2-' . $tag, $stubType, $expected->getMinorUnits()]]);
        check('C2c. the schedule moves one more month', [(string) $load()->next_payment, (int) ($cycle->result ?? -1)],
            ['2026-03-15 10:00:00', SubscriptionEngine::ATTEMPT_HANDLED]);
    });

    arm('C3', static function () use ($engine, $stub, $db, $p, $load, $attempt, $renewals): void {
        $stub->charged = [];
        $stub->mode = 'refuse';
        $before = gmdate('Y-m-d H:i:s', time() + 23 * 3600);

        $outcome = $engine->runCycle($load());
        $after = $load();
        $cycle = $attempt('2026-03-15 10:00:00');
        $paid = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE transaction_status = 'completed' AND id_order IN ("
            . implode(',', $renewals() ?: [0]) . ')')->loadResult();

        check('C3a. a refusal is a failed cycle after one call, with nothing booked',
            [$outcome, \count($stub->charged), $paid], ['failed', 1, 2]);
        check('C3b. that enters dunning: the attempt failed with the gateway\'s reason, the subscription on hold, the cycle re-timed',
            [(int) ($cycle->result ?? -1), (string) ($cycle->error ?? ''), (int) $after->status, (int) $after->failure_count, $after->next_payment >= $before],
            [SubscriptionEngine::ATTEMPT_FAILED, 'declined by the stub', 2, 1, true]);
    });

    arm('C4', static function () use ($engine, $stub, $db, $p, $load, $attempt, $subscriptionId): void {
        $stub->charged = [];
        $stub->mode = 'throw';
        $before = $load();

        $outcome = $engine->runCycle($before);
        $after = $load();
        $cycle = $attempt((string) $before->next_payment);

        check('C4a. a gateway that throws mid-charge was called once and the cycle reports failed', [$outcome, \count($stub->charged)], ['failed', 1]);
        check('C4b. but it does NOT enter dunning: the attempt stays pending, no failure is counted, the cycle is not re-timed',
            [(int) ($cycle->result ?? -1), (int) $after->failure_count, $after->next_payment, (int) $after->status],
            [SubscriptionEngine::ATTEMPT_PENDING, (int) $before->failure_count, $before->next_payment, (int) $before->status]);
        check('C4c. it is raised for review instead',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('subscription:' . $subscriptionId . ':review'))->loadResult(), 1);

        $stub->charged = [];
        $engine->runCycle($load());

        check('C4d. and a second run of that cycle never calls the gateway again', \count($stub->charged), 0);
    });

    arm('C5', static function () use ($engine, $stub, $db, $load, $attempt, $subscriptionId, $currencyId): void {
        $stub->charged = [];
        $stub->mode = 'succeed';
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET id_currency = 0, status = 1, failure_count = 0, next_payment = '
            . $db->quote('2026-05-15 10:00:00') . ' WHERE id = ' . $subscriptionId)->execute();

        try {
            $outcome = $engine->runCycle($load());
            $cycle = $attempt('2026-05-15 10:00:00');

            check('C5. a subscription whose currency cannot be resolved is not charged in the shop default: no gateway call, a failed cycle',
                [$outcome, \count($stub->charged), (int) ($cycle->result ?? -1)], ['failed', 0, SubscriptionEngine::ATTEMPT_FAILED]);
        } finally {
            $db->setQuery('UPDATE #__plg_alfa_subscriptions SET id_currency = ' . $currencyId . ' WHERE id = ' . $subscriptionId)->execute();
        }
    });

    arm('C6', static function () use ($engine, $stub, $other, $db, $load, $attempt, $subscriptionId, $referenceId, $stubType, $otherType): void {
        $stub->charged = [];
        $other->charged = [];
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET status = 1, failure_count = 0, next_payment = '
            . $db->quote('2026-06-15 10:00:00') . ' WHERE id = ' . $subscriptionId)->execute();
        $db->setQuery('UPDATE #__alfa_payment_references SET gateway = ' . $db->quote($otherType) . ' WHERE id = ' . $referenceId)->execute();

        try {
            $outcome = $engine->runCycle($load());

            check('C6. a credential stored by another gateway than the method\'s is never charged: neither plugin is called',
                [$outcome, \count($stub->charged), \count($other->charged)], ['manual', 0, 0]);
        } finally {
            $db->setQuery('UPDATE #__alfa_payment_references SET gateway = ' . $db->quote($stubType) . ' WHERE id = ' . $referenceId)->execute();
        }
    });

    // ── E. a charge the provider has not confirmed ─────────────────────────
    echo "\n[E] a charge the provider has not confirmed, and what settles it\n";

    // The scheduler entry point, for real, over this run's subscription only.
    // Dunning retries after 48 hours here, so a retry of these cycles can never
    // share a cycle stamp with the one C4 left pending 24 hours out.
    $scheduler = new RenewalChainEngine(new Registry(['retry_interval_hours' => 48]));
    $scheduler->gateways = $engine->gateways;
    $scheduler->dueScope = [$subscriptionId];
    $prompt = new RenewalChainEngine(new Registry(['retry_interval_hours' => 48, 'awaiting_review_hours' => 1]));
    $prompt->gateways = $engine->gateways;
    $prompt->dueScope = [$subscriptionId];

    /** processDue() — refused, not run, when the engine cannot narrow its due set to this run. */
    $runDue = static function (RenewalChainEngine $with): array {
        if (!method_exists(SubscriptionEngine::class, 'dueSubscriptions')) {
            throw new \RuntimeException('the engine has no due-set seam, so processDue() would run over every due subscription of the shop: not run');
        }

        return $with->processDue();
    };

    $cycleAt = static fn (int $daysAgo): string => gmdate('Y-m-d 10:00:00', time() - $daysAgo * 86400);
    $monthAfter = static fn (string $cycle): string => (new \DateTime($cycle, new \DateTimeZone('UTC')))->modify('+1 month')->format('Y-m-d H:i:s');
    $reviewKey = 'subscription:' . $subscriptionId . ':review';
    $failureKey = 'subscription:' . $subscriptionId . ':failure';

    $startCycle = static function (string $cycle) use ($db, $subscriptionId): void {
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET status = 1, failure_count = 0, next_payment = ' . $db->quote($cycle)
            . ' WHERE id = ' . $subscriptionId)->execute();
    };

    /** The payment rows a cycle's attempt wrote on its own renewal order. */
    $cycleRows = static function (string $cycle) use ($db, $p, $attempt): array {
        $row = $attempt($cycle);

        if ($row === null || (int) $row->id_renewal_order <= 0) {
            return [];
        }

        return $db->setQuery("SELECT id, payment_type, transaction_status, transaction_id, payment_method_type, id_payment_method, amount
            FROM `{$p}alfa_order_payments` WHERE id_order = " . (int) $row->id_renewal_order . ' AND added >= ' . $db->quote($row->created)
            . ' ORDER BY id')->loadObjectList() ?: [];
    };

    $shape = static fn (array $rows): array => array_map(static fn (object $r): array => [$r->payment_type, $r->transaction_status,
        $r->transaction_id, $r->payment_method_type, (int) $r->id_payment_method, Money::of((float) $r->amount, $expected->getCurrency())->getMinorUnits()], $rows);

    /** Settle a pending row as a gateway's finaliser does: compare-and-set from pending. */
    $settle = static function (int $paymentId, bool $paid, string $transactionId = ''): int {
        $write = PaymentLedger::load($paymentId)->expectStatus(PaymentLedger::STATUS_PENDING);
        $paid ? $write->completed() : $write->failed();

        if ($transactionId !== '') {
            $write->transactionId($transactionId);
        }

        return $write->saveVerdict();
    };

    /** Every payment row an order carries (timestamps are to the second, so arms that share an order count rows). */
    $orderRows = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId}")->loadResult();

    /** What the order still owes, and whether it is still an open receivable. */
    $receivable = static fn (int $orderId): array => [
        PaymentLedger::balance($orderId)->getMinorUnits(),
        (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` o JOIN `{$p}alfa_orders_statuses` s ON s.id = o.id_order_status
            WHERE o.id = {$orderId} AND o.state = 1 AND s.is_completed = 0 AND s.is_cancelled = 0")->loadResult() === 1,
    ];

    // This run's own alerts from the arms above: the E arms start with none.
    $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . $db->quote($reviewKey) . ', ' . $db->quote($failureKey) . ')')->execute();

    $cycleA = $cycleAt(2);
    $cycleB = $cycleAt(3);
    $cycleC = $cycleAt(4);
    $cycleD = $cycleAt(5);
    $cycleE = $cycleAt(6);
    $cycleF = $cycleAt(7);
    $cycleG = $cycleAt(8);

    arm('E1', static function () use ($scheduler, $stub, $runDue, $startCycle, $attempt, $load, $cycleRows, $shape, $cycleA, $reviewKey, $failureKey,
        $expected, $stubType, $methodId, $tag): void {
        $startCycle($cycleA);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-A-' . $tag;

        $stats = $runDue($scheduler);
        $cycle = $attempt($cycleA);
        $after = $load();

        check('E1a. the gateway answers pending: one call, and the scheduler counts the cycle as awaiting confirmation',
            [\count($stub->charged), $stats['processed'] ?? null, $stats['awaiting'] ?? null, $stats['charged'] ?? null, $stats['failed'] ?? null],
            [1, 1, 1, 0, 0]);
        check('E1b. the cycle is marked awaiting confirmation, bound to its renewal order, with the gateway\'s reason',
            [(int) ($cycle->result ?? -1), (int) ($cycle->id_renewal_order ?? 0) > 0, (string) ($cycle->error ?? '')],
            [SubscriptionEngine::ATTEMPT_AWAITING, true, 'the provider is still processing the charge']);
        check('E1c. the renewal order carries ONE pending payment of that gateway, with the provider\'s reference and the amount charged',
            $shape($cycleRows($cycleA)), [['payment', 'pending', 'RC-PEND-A-' . $tag, $stubType, $methodId, $expected->getMinorUnits()]]);
        check('E1d. and it does not enter dunning: no failure counted, the cycle not re-timed, no alert',
            [(int) $after->failure_count, $after->next_payment, (int) $after->status, NotificationHelper::isOpen($reviewKey), NotificationHelper::isOpen($failureKey)],
            [0, $cycleA, 1, false, false]);
    });

    arm('E2', static function () use ($scheduler, $stub, $runDue, $attempt, $load, $cycleRows, $cycleA, $tag): void {
        // A wrongful second charge would be taken, and counted.
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-PEND-A-AGAIN-' . $tag;

        $now = $runDue($scheduler);

        try {
            // The scheduler two days and a week later, past any dunning retry.
            $scheduler->clock = gmdate('Y-m-d H:i:s', time() + 49 * 3600);
            $twoDaysLater = $runDue($scheduler);
            $scheduler->clock = gmdate('Y-m-d H:i:s', time() + 8 * 86400);
            $weekLater = $runDue($scheduler);
        } finally {
            $scheduler->clock = null;
        }

        $direct = $scheduler->runCycle($load());
        $cycle = $attempt($cycleA);
        $after = $load();

        check('E2a. scheduler re-runs now, two days and a week later, and the cycle run itself, never call the gateway again for that cycle',
            [\count($stub->charged), $now['awaiting'] ?? null, $twoDaysLater['awaiting'] ?? null, $weekLater['awaiting'] ?? null, $direct],
            [0, 1, 1, 1, 'awaiting']);
        check('E2b. the pending row stays the only one, the cycle still awaiting, and no dunning',
            [\count($cycleRows($cycleA)), (int) ($cycle->result ?? -1), (int) $after->failure_count, $after->next_payment],
            [1, SubscriptionEngine::ATTEMPT_AWAITING, 0, $cycleA]);
    });

    arm('E3', static function () use ($scheduler, $prompt, $stub, $runDue, $db, $p, $attempt, $load, $cycleA, $reviewKey, $subscriptionId): void {
        $stub->charged = [];
        // The charge was sent two hours ago.
        $db->setQuery("UPDATE `{$p}plg_alfa_subscriptions_attempts` SET created = DATE_SUB(created, INTERVAL 2 HOUR)
            WHERE id_subscription = {$subscriptionId} AND cycle = " . $db->quote($cycleA))->execute();

        $runDue($scheduler);
        $withinDefault = NotificationHelper::isOpen($reviewKey);

        $stats = $runDue($prompt);
        $cycle = $attempt($cycleA);
        $after = $load();
        $message = (string) $db->setQuery("SELECT message FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($reviewKey))->loadResult();

        check('E3a. two hours unconfirmed is within the default bound of 24: no alert', $withinDefault, false);
        check('E3b. past a bound of one hour it is reported for review, naming the bound and the renewal order',
            [NotificationHelper::isOpen($reviewKey), $message],
            [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_AWAITING_OVERDUE', 1, (int) ($cycle->id_renewal_order ?? 0))]);
        check('E3c. and still never retried: no call, the cycle awaiting, no dunning',
            [\count($stub->charged), $stats['awaiting'] ?? null, (int) ($cycle->result ?? -1), (int) $after->failure_count, $after->next_payment],
            [0, 1, SubscriptionEngine::ATTEMPT_AWAITING, 0, $cycleA]);
    });

    arm('E4', static function () use ($scheduler, $stub, $runDue, $settle, $attempt, $load, $cycleRows, $shape, $monthAfter, $cycleA, $reviewKey,
        $expected, $stubType, $methodId, $tag): void {
        $stub->charged = [];
        $pending = $cycleRows($cycleA)[0] ?? null;
        $verdict = $pending === null ? null : $settle((int) $pending->id, true, 'RC-PEND-A-SETTLED-' . $tag);

        $stats = $runDue($scheduler);
        $cycle = $attempt($cycleA);
        $after = $load();

        check('E4a. the webhook settles the pending row through the finaliser\'s compare-and-set', $verdict, PaymentLedger::WRITE_OK);
        check('E4b. the next run finds it settled: no call, and the subscription advances exactly one period',
            [\count($stub->charged), $stats['charged'] ?? null, $after->next_payment, (int) $after->status, (int) $after->failure_count],
            [0, 1, $monthAfter($cycleA), 1, 0]);
        check('E4c. the cycle is handled, its order holds exactly the one completed payment, and the review alert is retired',
            [(int) ($cycle->result ?? -1), $shape($cycleRows($cycleA)), NotificationHelper::isOpen($reviewKey)],
            [SubscriptionEngine::ATTEMPT_HANDLED, [['payment', 'completed', 'RC-PEND-A-SETTLED-' . $tag, $stubType, $methodId, $expected->getMinorUnits()]], false]);

        $stub->charged = [];
        $again = $runDue($scheduler);

        check('E4d. the next period is not due yet, so another run charges nothing', [\count($stub->charged), $again['processed'] ?? null], [0, 0]);
    });

    arm('E5', static function () use ($scheduler, $stub, $runDue, $startCycle, $settle, $attempt, $load, $cycleRows, $monthAfter, $cycleA, $cycleB, $tag): void {
        $startCycle($cycleB);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-B-' . $tag;

        $runDue($scheduler);
        $orderId = (int) ($attempt($cycleB)->id_renewal_order ?? 0);
        $pending = $cycleRows($cycleB)[0] ?? null;
        $verdict = $pending === null ? null : $settle((int) $pending->id, true);

        // What the completed-status automation reaches when the settled payment moves the order.
        $renewed = $scheduler->handleRenewalPaid($orderId);

        check('E5a. the settled first cycle\'s order is not reused: the new cycle has an order of its own',
            [$orderId > 0, $orderId !== (int) ($attempt($cycleA)->id_renewal_order ?? 0)], [true, true]);
        check('E5b. settled through the order-status hook instead, the subscription advances once and the cycle is handled',
            [$verdict, $renewed, $load()->next_payment, (int) ($attempt($cycleB)->result ?? -1)],
            [PaymentLedger::WRITE_OK, true, $monthAfter($cycleB), SubscriptionEngine::ATTEMPT_HANDLED]);

        $stub->charged = [];
        $again = $runDue($scheduler);

        check('E5c. and nothing is charged afterwards', [\count($stub->charged), $again['processed'] ?? null], [0, 0]);
    });

    arm('E6', static function () use ($scheduler, $prompt, $stub, $runDue, $startCycle, $settle, $db, $p, $load, $cycleRows, $monthAfter, $cycleC,
        $reviewKey, $subscriptionId, $tag): void {
        $startCycle($cycleC);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-C-' . $tag;
        $runDue($scheduler);

        // The alert E4 retired was retired three hours ago; this charge was sent two hours ago.
        $db->setQuery("UPDATE `{$p}alfa_notifications` SET dismissed = DATE_SUB(dismissed, INTERVAL 3 HOUR) WHERE dedup_key = " . $db->quote($reviewKey))->execute();
        $db->setQuery("UPDATE `{$p}plg_alfa_subscriptions_attempts` SET created = DATE_SUB(created, INTERVAL 2 HOUR)
            WHERE id_subscription = {$subscriptionId} AND cycle = " . $db->quote($cycleC))->execute();

        $archived = [NotificationHelper::exists($reviewKey), NotificationHelper::isOpen($reviewKey)];
        $runDue($prompt);
        $raised = NotificationHelper::isOpen($reviewKey);

        // The merchant dismisses it: seen, not now.
        NotificationHelper::clear(dedupKey: $reviewKey);
        $runDue($prompt);
        $afterDismissal = NotificationHelper::isOpen($reviewKey);

        check('E6a. an alert retired by an earlier incident is raised again for this one', [$archived, $raised], [[true, false], true]);
        check('E6b. one the merchant dismissed during this incident stays dismissed', $afterDismissal, false);
        check('E6c. and none of it called the gateway again', \count($stub->charged), 1);

        $pending = $cycleRows($cycleC)[0] ?? null;
        $verdict = $pending === null ? null : $settle((int) $pending->id, true);
        $runDue($scheduler);

        check('E6d. settled, the subscription moves on one period', [$verdict, $load()->next_payment], [PaymentLedger::WRITE_OK, $monthAfter($cycleC)]);
    });

    arm('E7', static function () use ($scheduler, $stub, $runDue, $startCycle, $settle, $attempt, $load, $cycleRows, $receivable, $cycleD, $expected, $tag): void {
        $startCycle($cycleD);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-D-' . $tag;
        $runDue($scheduler);

        $pending = $cycleRows($cycleD)[0] ?? null;
        $verdict = $pending === null ? null : $settle((int) $pending->id, false);
        $retimed = gmdate('Y-m-d H:i:s', time() + 23 * 3600);

        $stub->charged = [];
        $stats = $runDue($scheduler);
        $cycle = $attempt($cycleD);
        $after = $load();

        check('E7a. the provider refuses it after all: the finaliser marks the row failed', $verdict, PaymentLedger::WRITE_OK);
        check('E7b. the next run takes the ordinary failed-charge path without calling the gateway: the cycle failed with that reason, on hold, re-timed',
            [\count($stub->charged), $stats['failed'] ?? null, (int) ($cycle->result ?? -1), (string) ($cycle->error ?? ''), (int) $after->status,
                (int) $after->failure_count, $after->next_payment >= $retimed],
            [0, 1, SubscriptionEngine::ATTEMPT_FAILED, Text::_('PLG_ALFA_SUBSCRIPTIONS_CHARGE_REFUSED_LATER'), 2, 1, true]);
        check('E7c. and the renewal order stays an open receivable, owed in full, for the customer to pay',
            $receivable((int) ($cycle->id_renewal_order ?? 0)), [$expected->getMinorUnits(), true]);
    });

    arm('E8', static function () use ($scheduler, $stub, $runDue, $startCycle, $attempt, $load, $orderRows, $receivable, $cycleD, $cycleE, $expected): void {
        $startCycle($cycleE);
        $stub->charged = [];
        $stub->mode = 'refuse';
        $open = (int) ($attempt($cycleD)->id_renewal_order ?? 0);
        $rowsBefore = $orderRows($open);

        $stats = $runDue($scheduler);
        $cycle = $attempt($cycleE);
        $after = $load();
        $orderId = (int) ($cycle->id_renewal_order ?? 0);

        check('E8a. a refusal answered at once is one call, a failed cycle and nothing booked on the renewal order',
            [\count($stub->charged), $stats['failed'] ?? null, (int) ($cycle->result ?? -1), $orderRows($open) - $rowsBefore], [1, 1, SubscriptionEngine::ATTEMPT_FAILED, 0]);
        check('E8b. the order is the same open receivable the last cycle left, still owed in full, open for the customer to pay',
            [$open > 0 && $orderId === $open, $receivable($orderId)], [true, [$expected->getMinorUnits(), true]]);
        check('E8c. and it enters dunning', [(int) $after->status, (int) $after->failure_count], [2, 1]);
    });

    arm('E9', static function () use ($scheduler, $stub, $runDue, $startCycle, $db, $p, $attempt, $load, $orderRows, $cycleE, $cycleF, $reviewKey): void {
        $startCycle($cycleF);
        $stub->charged = [];
        $stub->mode = 'silent';

        // The merchant dismissed E6's alert in a request of their own, an hour
        // ago. (One process freezes Factory::getDate()'s 'now' per timezone
        // key, so a dismissal written in THIS run can read as later than it is.)
        $db->setQuery("UPDATE `{$p}alfa_notifications` SET dismissed = DATE_SUB(dismissed, INTERVAL 1 HOUR)
            WHERE dismissed IS NOT NULL AND dedup_key = " . $db->quote($reviewKey))->execute();
        $open = (int) ($attempt($cycleE)->id_renewal_order ?? 0);
        $rowsBefore = $orderRows($open);

        $runDue($scheduler);
        $cycle = $attempt($cycleF);
        $after = $load();

        check('E9a. a gateway that returns without answering is not a refusal: nothing booked, no failure counted, the cycle not re-timed',
            [\count($stub->charged), (int) ($cycle->result ?? -1), (int) ($cycle->id_renewal_order ?? 0) === $open, $orderRows($open) - $rowsBefore,
                (int) $after->failure_count, $after->next_payment, (int) $after->status],
            [1, SubscriptionEngine::ATTEMPT_PENDING, true, 0, 0, $cycleF, 1]);
        check('E9b. it is raised for review at once, even though the merchant dismissed an earlier alert', NotificationHelper::isOpen($reviewKey), true);

        $stub->charged = [];
        $stub->mode = 'succeed';
        $runDue($scheduler);

        check('E9c. and a later run never charges that cycle', \count($stub->charged), 0);
    });

    arm('E11', static function () use ($scheduler, $stub, $runDue, $startCycle, $db, $p, $attempt, $load, $cycleRows, $cycleF, $cycleG, $reviewKey, $tag): void {
        $startCycle($cycleG);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-G-' . $tag;
        $orderId = (int) ($attempt($cycleF)->id_renewal_order ?? 0);

        // The rows already on that order were written by earlier scheduler
        // runs. (One process freezes 'now', so without this they would share
        // this attempt's second and read as its own.)
        $db->setQuery("UPDATE `{$p}alfa_order_payments` SET added = DATE_SUB(added, INTERVAL 1 HOUR) WHERE id_order = {$orderId}")->execute();

        $runDue($scheduler);
        $pending = $cycleRows($cycleG)[0] ?? null;

        // Somebody closes the pending row by hand, and the provider never said anything.
        $closed = $pending === null ? null : PaymentLedger::supersedeAttempt((int) $pending->id, 'closed by hand');
        $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($reviewKey))->execute();

        $stub->charged = [];
        $stub->mode = 'succeed';
        $stats = $runDue($scheduler);
        $cycle = $attempt($cycleG);
        $after = $load();
        $message = (string) $db->setQuery("SELECT message FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($reviewKey))->loadResult();

        check('E11a. a pending row closed without the provider\'s word is neither paid nor refused', [$closed, $pending === null ? null : $pending->transaction_id],
            [PaymentLedger::WRITE_OK, 'RC-PEND-G-' . $tag]);
        check('E11b. so it goes to a human at once and is never retried: no call, the cycle still awaiting, no dunning',
            [\count($stub->charged), $stats['manual'] ?? null, (int) ($cycle->result ?? -1), (int) $after->failure_count, $after->next_payment,
                NotificationHelper::isOpen($reviewKey), $message],
            [0, 1, SubscriptionEngine::ATTEMPT_AWAITING, 0, $cycleG, true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_AWAITING_UNRESOLVED', $orderId)]);
    });

    // ── the second-charge nets, and what closing a subscription leaves open ─
    // Each arm below runs on a subscription of its own, on the seeded
    // credential, so none inherits another's renewal orders or alerts.
    $seedSubscription = static function (string $cycle, int $originOrder) use ($db, $seed, &$made): int {
        $row = clone $seed;
        unset($row->id);
        $row->id_origin_order = $originOrder;
        $row->next_payment = $cycle;
        $row->status = Subscriptions::STATUS_ACTIVE;
        $row->failure_count = 0;
        $db->insertObject('#__plg_alfa_subscriptions', $row, 'id');
        $made['subscriptions'][] = (int) $row->id;

        return (int) $row->id;
    };

    $loadOf = static fn (int $id): object => $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id = {$id}")->loadObject();
    $attemptOf = static fn (int $id, string $cycle): ?object => $db->setQuery(
        "SELECT * FROM `{$p}plg_alfa_subscriptions_attempts` WHERE id_subscription = {$id} AND cycle = " . $db->quote($cycle),
    )->loadObject() ?: null;
    $startOf = static function (int $id, string $cycle) use ($db): void {
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET status = 1, failure_count = 0, next_payment = ' . $db->quote($cycle)
            . ' WHERE id = ' . $id)->execute();
    };

    /** The scheduler over one subscription only. */
    $schedulerOf = static function (int $id, array $params = []) use ($engine): RenewalChainEngine {
        $with = new RenewalChainEngine(new Registry($params + ['retry_interval_hours' => 48]));
        $with->gateways = $engine->gateways;
        $with->dueScope = [$id];

        return $with;
    };

    /** Whether the subscription's review alert stands, and what it says. */
    $alertOf = static fn (int $id): array => [
        NotificationHelper::isOpen('subscription:' . $id . ':review'),
        (string) $db->setQuery("SELECT message FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('subscription:' . $id . ':review'))->loadResult(),
    ];

    /** Scheduler runs now, two days and a week later (past any dunning retry): the gateway calls they make. */
    $laterRuns = static function (RenewalChainEngine $with) use ($stub, $runDue, $tag): int {
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-AGAIN-' . $tag;

        try {
            foreach ([0, 49 * 3600, 8 * 86400] as $ahead) {
                $with->clock = $ahead === 0 ? null : gmdate('Y-m-d H:i:s', time() + $ahead);
                $runDue($with);
            }
        } finally {
            $with->clock = null;
        }

        return \count($stub->charged);
    };

    /** The order's pending payment row. */
    $pendingOn = static fn (int $orderId): int => (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND transaction_status = 'pending' ORDER BY id DESC",
        0,
        1,
    )->loadResult();

    arm('E12', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $laterRuns, $plain, $tag): void {
        $cycle = $cycleAt(9);
        $id = $seedSubscription($cycle, $plain);
        $crash = $schedulerOf($id);
        $crash->crashOnResult = SubscriptionEngine::ATTEMPT_AWAITING;
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-H-' . $tag;

        $stats = $runDue($crash);
        $row = $attemptOf($id, $cycle);
        $after = $loadOf($id);

        check('E12a. a pending answer whose bookkeeping then fails: one call, and the cycle is NOT failed into dunning',
            [\count($stub->charged), $stats['failed'] ?? null, (int) ($row->result ?? -1), (int) $after->failure_count, $after->next_payment, (int) $after->status],
            [1, 1, SubscriptionEngine::ATTEMPT_PENDING, 0, $cycle, Subscriptions::STATUS_ACTIVE]);
        check('E12b. it goes to a human at once', $alertOf($id)[0], true);
        check('E12c. and no run charges it again: now, two days or a week later', $laterRuns($schedulerOf($id)), 0);
    });

    arm('E13', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $startOf, $loadOf, $attemptOf, $alertOf, $laterRuns,
        $payment, $orderRows, $plain, $methodId, $stubType, $tag): void {
        $first = $cycleAt(10);
        $id = $seedSubscription($first, $plain);
        $with = $schedulerOf($id);

        // A refused cycle leaves its renewal order open and owed, and a payment
        // for the whole of it is already recorded there, pending.
        $stub->mode = 'refuse';
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $first)->id_renewal_order ?? 0);
        $payment($orderId, $methodId, $stubType, 'payment', 'pending', 'RC-HAND-I-' . $tag);
        $rowsBefore = $orderRows($orderId);

        $second = $cycleAt(11);
        $startOf($id, $second);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-I-' . $tag;

        $stats = $runDue($with);
        $row = $attemptOf($id, $second);
        $after = $loadOf($id);

        check('E13a. the ledger refuses the pending row (the order is already fully recorded): one call on that order, nothing booked',
            [\count($stub->charged), $orderId > 0 && (int) ($row->id_renewal_order ?? 0) === $orderId, $orderRows($orderId) - $rowsBefore, $stats['failed'] ?? null],
            [1, true, 0, 1]);
        check('E13b. the cycle is NOT failed into dunning, and it goes to a human at once',
            [(int) ($row->result ?? -1), (int) $after->failure_count, $after->next_payment, (int) $after->status, $alertOf($id)[0]],
            [SubscriptionEngine::ATTEMPT_PENDING, 0, $second, Subscriptions::STATUS_ACTIVE, true]);
        check('E13c. and no run charges it again', $laterRuns($with), 0);
    });

    arm('E14', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $startOf, $loadOf, $attemptOf, $alertOf, $laterRuns,
        $orderRows, $db, $p, $plain, $tag): void {
        $cycle = $cycleAt(12);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = '';

        $stats = $runDue($with);
        $row = $attemptOf($id, $cycle);
        $after = $loadOf($id);
        $orderId = (int) ($row->id_renewal_order ?? 0);

        check('E14a. a pending answer with no reference: one call, nothing booked, the cycle neither awaiting nor failed into dunning',
            [\count($stub->charged), $stats['failed'] ?? null, (int) ($row->result ?? -1), $orderId > 0 ? $orderRows($orderId) : -1,
                (int) $after->failure_count, $after->next_payment, (int) $after->status],
            [1, 1, SubscriptionEngine::ATTEMPT_PENDING, 0, 0, $cycle, Subscriptions::STATUS_ACTIVE]);
        check('E14b. nothing could ever settle it, so it goes to a human at once, not after the bound', $alertOf($id)[0], true);
        check('E14c. and no run charges it again', $laterRuns($with), 0);

        // A reference carrying a control character is refused the same way,
        // never cut or cleaned into another.
        $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('subscription:' . $id . ':review'))->execute();
        $next = $cycleAt(13);
        $startOf($id, $next);
        $stub->charged = [];
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-J-' . $tag . "\n";

        $runDue($with);
        $row = $attemptOf($id, $next);

        check('E14d. a reference with a control character: one call, nothing booked under it or cleaned from it, no dunning, review at once',
            [\count($stub->charged), (int) ($row->result ?? -1), (int) ($row->id_renewal_order ?? 0) === $orderId, $orderRows($orderId),
                (int) $loadOf($id)->failure_count, $alertOf($id)[0]],
            [1, SubscriptionEngine::ATTEMPT_PENDING, true, 0, 0, true]);
        check('E14e. and no run charges it again', $laterRuns($with), 0);
    });

    arm('E15', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $receivable, $settle,
        $pendingOn, $plain, $expected, $tag): void {
        $cycle = $cycleAt(14);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-K-' . $tag;
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);
        $pendingId = $pendingOn($orderId);

        $cancelled = $with->cancelNow($id);

        check('E15a. cancelled now while its renewal charge awaits the provider: the subscription is cancelled, its renewal order is NOT',
            [$pendingId > 0, $cancelled, (int) $loadOf($id)->status, $receivable($orderId)],
            [true, true, Subscriptions::STATUS_CANCELLED, [$expected->getMinorUnits(), true]]);
        check('E15b. and the merchant is told at once, naming the order', $alertOf($id),
            [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_RENEWAL_KEPT_OPEN', $orderId)]);

        // The provider confirms it after all.
        $verdict = $settle($pendingId, true);
        $renewed = $with->handleRenewalPaid($orderId);

        check('E15c. confirmed later, the money lands on that open order, the cancelled subscription is not revived, and the alert stands',
            [$verdict, $receivable($orderId)[0], $renewed, (int) $loadOf($id)->status, $alertOf($id)[0]],
            [PaymentLedger::WRITE_OK, 0, false, Subscriptions::STATUS_CANCELLED, true]);
    });

    arm('E16', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $receivable,
        $plain, $expected, $tag): void {
        $cycle = $cycleAt(15);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-L-' . $tag;
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);

        $requested = $with->requestCancellation($id);
        $stub->charged = [];
        $stats = $runDue($with);

        check('E16a. a cancellation at period end completes while the charge awaits the provider: closed, no call, the renewal order NOT voided',
            [$requested, $stats['closed'] ?? null, \count($stub->charged), (int) $loadOf($id)->status, $receivable($orderId)],
            [true, 1, 0, Subscriptions::STATUS_CANCELLED, [$expected->getMinorUnits(), true]]);
        check('E16b. and the merchant is told at once', $alertOf($id), [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_RENEWAL_KEPT_OPEN', $orderId)]);
    });

    arm('E17', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $receivable,
        $db, $plain, $expected): void {
        $cycle = $cycleAt(16);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'throw';
        $runDue($with);
        $row = $attemptOf($id, $cycle);
        $orderId = (int) ($row->id_renewal_order ?? 0);
        $raised = $alertOf($id)[0];

        // The merchant saw that alert and dismissed it; then the subscription's
        // scheduled end passes.
        NotificationHelper::clear(dedupKey: 'subscription:' . $id . ':review');
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET end_date = ' . $db->quote($cycle) . ' WHERE id = ' . $id)->execute();
        $stub->charged = [];
        $stats = $runDue($with);

        check('E17a. the scheduled end arrives while a charge\'s outcome is unknown: expired, no call, the renewal order NOT voided',
            [$raised, (int) ($row->result ?? -1), $stats['closed'] ?? null, \count($stub->charged), (int) $loadOf($id)->status, $receivable($orderId)],
            [true, SubscriptionEngine::ATTEMPT_PENDING, 1, 0, Subscriptions::STATUS_EXPIRED, [$expected->getMinorUnits(), true]]);
        check('E17b. and the merchant is told again, though the earlier alert was dismissed', $alertOf($id),
            [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_RENEWAL_KEPT_OPEN', $orderId)]);
    });

    arm('E18', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $receivable,
        $order, $expected, $tag): void {
        $origin = $order(false);
        $cycle = $cycleAt(17);
        $id = $seedSubscription($cycle, $origin);
        $with = $schedulerOf($id);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-M-' . $tag;
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);

        $count = $with->cancelForOrigin($origin);

        check('E18. its origin order cancelled while the charge awaits the provider: the subscription is cancelled, the renewal order is NOT, the merchant is told',
            [$count, (int) $loadOf($id)->status, $receivable($orderId), $alertOf($id)],
            [1, Subscriptions::STATUS_CANCELLED, [$expected->getMinorUnits(), true], [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_RENEWAL_KEPT_OPEN', $orderId)]]);
    });

    arm('E19', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $attemptOf, $receivable, $plain, $expected): void {
        $cycle = $cycleAt(18);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'refuse';
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);
        $owed = $receivable($orderId);

        // An earlier review alert still stands beside the dunning one.
        NotificationHelper::push(dedupKey: 'subscription:' . $id . ':review', title: 'Renewal chain suite', options: ['message' => 'An earlier review.']);
        $before = [NotificationHelper::isOpen('subscription:' . $id . ':failure'), NotificationHelper::isOpen('subscription:' . $id . ':review')];

        $cancelled = $with->cancelNow($id);

        check('E19a. a renewal owed with no charge in flight is voided with the subscription',
            [$owed, $cancelled, $receivable($orderId)[1]], [[$expected->getMinorUnits(), true], true, false]);
        check('E19b. and the subscription\'s alerts are retired',
            [$before, [NotificationHelper::isOpen('subscription:' . $id . ':failure'), NotificationHelper::isOpen('subscription:' . $id . ':review')]],
            [[true, true], [false, false]]);
    });

    arm('E20', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $attemptOf, $alertOf, $pendingOn, $db, $p, $plain, $tag): void {
        $cycle = $cycleAt(19);
        $id = $seedSubscription($cycle, $plain);
        $prompt = $schedulerOf($id, ['awaiting_review_hours' => 1]);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-N-' . $tag;
        $runDue($prompt);
        $row = $attemptOf($id, $cycle);
        $orderId = (int) ($row->id_renewal_order ?? 0);

        // Sent two hours ago: past the bound, so the wait is reported.
        $db->setQuery("UPDATE `{$p}plg_alfa_subscriptions_attempts` SET created = DATE_SUB(created, INTERVAL 2 HOUR) WHERE id = " . (int) ($row->id ?? 0))->execute();
        $runDue($prompt);
        $overdue = $alertOf($id);

        // The merchant dismisses it; then the pending row is closed without the provider's word.
        NotificationHelper::clear(dedupKey: 'subscription:' . $id . ':review');
        $closed = PaymentLedger::supersedeAttempt($pendingOn($orderId), 'closed by hand');
        $runDue($prompt);

        check('E20a. the wait is reported past the bound', $overdue, [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_AWAITING_OVERDUE', 1, $orderId)]);
        check('E20b. dismissing that alert does not hide the next, different one: the payment is no longer pending and was not completed',
            [$closed, $alertOf($id)], [PaymentLedger::WRITE_OK, [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_AWAITING_UNRESOLVED', $orderId)]]);
    });

    $keptOpen = static fn (int $orderId): array => [true, Text::sprintf('PLG_ALFA_SUBSCRIPTIONS_RENEWAL_KEPT_OPEN', $orderId)];

    arm('E21', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $receivable, $settle,
        $pendingOn, $keptOpen, $db, $plain, $tag): void {
        $cycle = $cycleAt(20);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-O-' . $tag;
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);
        $pendingId = $pendingOn($orderId);

        // The scheduled end passes while the charge awaits the provider.
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET end_date = ' . $db->quote($cycle) . ' WHERE id = ' . $id)->execute();
        $stats = $runDue($with);
        $closed = [(int) $loadOf($id)->status, $receivable($orderId)[1], $alertOf($id)[0]];

        // The provider confirms it after all.
        $verdict = $settle($pendingId, true);
        $renewed = $with->handleRenewalPaid($orderId);
        $after = $loadOf($id);

        check('E21a. expired while its renewal charge awaits the provider: closed, the renewal order kept open, the merchant told',
            [$pendingId > 0, $stats['closed'] ?? null, $closed], [true, 1, [Subscriptions::STATUS_EXPIRED, true, true]]);
        check('E21b. confirmed later, the money lands on that open order, and the expired subscription is neither revived nor moved on; the alert stands',
            [$verdict, $receivable($orderId)[0], $renewed, (int) $after->status, $after->next_payment, $alertOf($id)],
            [PaymentLedger::WRITE_OK, 0, false, Subscriptions::STATUS_EXPIRED, $cycle, $keptOpen($orderId)]);
    });

    arm('E22', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $settle, $pendingOn, $monthAfter,
        $plain, $tag): void {
        $cycle = $cycleAt(21);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-P-' . $tag;
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);

        // The customer asks to cancel at period end; the provider confirms the
        // charge before the next run.
        $requested = $with->requestCancellation($id);
        $verdict = $settle($pendingOn($orderId), true);
        $renewed = $with->handleRenewalPaid($orderId);
        $after = $loadOf($id);

        check('E22a. confirmed while a cancellation at period end is pending: the paid period is granted, and the cancellation stands',
            [$requested, $verdict, $renewed, (int) $after->status, $after->next_payment],
            [true, PaymentLedger::WRITE_OK, true, Subscriptions::STATUS_PENDING_CANCEL, $monthAfter($cycle)]);

        // The paid period runs out.
        $stub->charged = [];
        $stub->mode = 'succeed';

        try {
            $with->clock = gmdate('Y-m-d H:i:s', strtotime($monthAfter($cycle) . ' UTC') + 3600);
            $stats = $runDue($with);
        } finally {
            $with->clock = null;
        }

        check('E22b. and when it ends the subscription closes, with no charge', [$stats['closed'] ?? null, \count($stub->charged), (int) $loadOf($id)->status],
            [1, 0, Subscriptions::STATUS_CANCELLED]);
    });

    arm('E23', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $attemptOf, $alertOf, $receivable, $settle,
        $pendingOn, $keptOpen, $plain, $expected, $tag): void {
        $cycle = $cycleAt(22);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'pending';
        $stub->transaction = 'RC-PEND-Q-' . $tag;
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);

        // A new gateway visit on the renewal order closes the pending row
        // without the provider's word; the next run asks for review.
        $closed = PaymentLedger::supersedeAttempt($pendingOn($orderId), 'New gateway visit');
        $stats = $runDue($with);
        $unresolved = $alertOf($id)[0];
        $cancelled = $with->cancelNow($id);

        check('E23a. cancelled while its awaited charge is unresolved (the pending row closed without the provider\'s word): the renewal order is NOT voided, the merchant is told',
            [$closed, $stats['manual'] ?? null, $unresolved, (int) ($attemptOf($id, $cycle)->result ?? -1), $cancelled, $receivable($orderId), $alertOf($id)],
            [PaymentLedger::WRITE_OK, 1, true, SubscriptionEngine::ATTEMPT_AWAITING, true, [$expected->getMinorUnits(), true], $keptOpen($orderId)]);

        // The provider refused an awaited charge, and the subscription is
        // cancelled before a run has read that.
        $refusedCycle = $cycleAt(23);
        $other = $seedSubscription($refusedCycle, $plain);
        $withOther = $schedulerOf($other);
        $stub->transaction = 'RC-PEND-R-' . $tag;
        $runDue($withOther);
        $refusedOrder = (int) ($attemptOf($other, $refusedCycle)->id_renewal_order ?? 0);
        $verdict = $settle($pendingOn($refusedOrder), false);
        $cancelledOther = $withOther->cancelNow($other);

        check('E23b. one the provider refused carries no money: its renewal order is voided with the subscription, and no alert stands',
            [$verdict, (int) ($attemptOf($other, $refusedCycle)->result ?? -1), $cancelledOther, $receivable($refusedOrder)[1], $alertOf($other)[0]],
            [PaymentLedger::WRITE_OK, SubscriptionEngine::ATTEMPT_AWAITING, true, false, false]);
    });

    arm('E24', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $attemptOf, $alertOf, $receivable, $payment,
        $keptOpen, $db, $plain, $methodId, $stubType, $expected, $tag): void {
        $cycle = $cycleAt(24);
        $id = $seedSubscription($cycle, $plain);
        // It renews by hand: no stored credential.
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET id_payment_reference = NULL, requires_manual_renewal = 1 WHERE id = ' . $id)->execute();
        $with = $schedulerOf($id);
        $stub->charged = [];
        $stats = $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);

        // The customer pays on the gateway's page, and the provider authorises
        // the payment without capturing it yet.
        $payment($orderId, $methodId, $stubType, 'payment', 'authorized', 'RC-AUTH-S-' . $tag);
        $cancelled = $with->cancelNow($id);

        check('E24. a manual renewal carrying an authorised, uncaptured payment is NOT voided with its subscription, and the merchant is told',
            [$stats['manual'] ?? null, \count($stub->charged), (int) ($attemptOf($id, $cycle)->result ?? -1), $cancelled, $receivable($orderId), $alertOf($id)],
            [1, 0, SubscriptionEngine::ATTEMPT_HANDLED, true, [$expected->getMinorUnits(), true], $keptOpen($orderId)]);
    });

    /** Characters the ledger's reference column holds, from its declaration. */
    $width = preg_match('/^(?:var)?char\((\d+)\)/i', (string) ($db->getTableColumns('#__alfa_order_payments', false)['transaction_id']->Type ?? ''), $match) === 1
        ? (int) $match[1] : 0;

    /** One cycle on a subscription of its own, the gateway answering $mode under $reference: what it left behind. */
    $answeredUnder = static function (int $daysAgo, string $mode, string $reference) use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf,
        $loadOf, $attemptOf, $alertOf, $db, $p, $plain): array {
        $cycle = $cycleAt($daysAgo);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->charged = [];
        $stub->mode = $mode;
        $stub->transaction = $reference;
        $stats = $runDue($with);
        $row = $attemptOf($id, $cycle);
        $orderId = (int) ($row->id_renewal_order ?? 0);
        $after = $loadOf($id);

        return ['with' => $with, 'cycle' => $cycle, 'calls' => \count($stub->charged), 'stats' => $stats, 'result' => (int) ($row->result ?? -1),
            'booked' => $db->setQuery("SELECT transaction_status, transaction_id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} ORDER BY id")->loadRowList() ?: [],
            'failures' => (int) $after->failure_count, 'next' => $after->next_payment, 'review' => $alertOf($id)[0]];
    };

    arm('E25', static function () use ($answeredUnder, $laterRuns, $monthAfter, $width, $tag): void {
        $padded = '  RC-PEND-T-' . $tag . '  ';
        $pending = $answeredUnder(25, 'pending', $padded);
        $paddedId = ' RC-PAID-T-' . $tag . ' ';
        $paid = $answeredUnder(26, 'succeed', $paddedId);
        // The ledger's column declares a width today; once it stores references
        // whole it declares none, and a long reference must still be booked whole.
        $span = $width > 0 ? $width : 300;
        $prefix = 'RC-WIDE-T-' . $tag . '-';
        $full = $prefix . str_repeat('é', max(0, $span - mb_strlen($prefix)));
        $wide = $answeredUnder(27, 'pending', $full);

        check('E25a. a pending reference with surrounding spaces is booked exactly as sent, and the cycle awaits the provider',
            [$pending['calls'], $pending['result'], $pending['booked'], $pending['review']],
            [1, SubscriptionEngine::ATTEMPT_AWAITING, [['pending', $padded]], false]);
        check('E25b. so is a confirmed charge\'s id: booked completed exactly as sent, and the subscription moves on once',
            [$paid['calls'], $paid['result'], $paid['booked'], $paid['next']],
            [1, SubscriptionEngine::ATTEMPT_HANDLED, [['completed', $paddedId]], $monthAfter($paid['cycle'])]);
        check('E25c. a reference ' . ($width > 0 ? 'exactly as long as the ledger\'s column holds' : 'of 300 characters (the column declares no width)') . ', in two-byte characters, is booked whole',
            [mb_strlen($full) === $span && \strlen($full) > $span, $wide['result'], $wide['booked']],
            [true, SubscriptionEngine::ATTEMPT_AWAITING, [['pending', $full]]]);

        // Refused, never cut or cleaned into another reference.
        $longer = static fn (string $start): string => $start . str_repeat('x', max(0, $width + 1 - \strlen($start)));
        $refused = $width > 0 ? [
            'a pending reference one character longer than the column' => [28, 'pending', $longer('RC-LONG-U-' . $tag . '-')],
            'a confirmed charge\'s id one character longer than the column' => [29, 'succeed', $longer('RC-LONG-V-' . $tag . '-')],
        ] : [];
        $refused += [
            'a pending reference with a C1 control character' => [30, 'pending', 'RC-C1-W-' . $tag . "\u{0085}"],
            'a pending reference whose bytes are not UTF-8' => [31, 'pending', 'RC-BAD-X-' . $tag . "\xFF"],
            'a confirmed charge with no id' => [32, 'succeed', ''],
        ];

        foreach ($refused as $label => [$daysAgo, $mode, $reference]) {
            $run = $answeredUnder($daysAgo, $mode, $reference);

            check('E25d. ' . $label . ': one call, nothing booked, the cycle neither handled nor dunned, review at once, never charged again',
                [$run['calls'], $run['stats']['failed'] ?? null, $run['result'], $run['booked'], $run['failures'], $run['next'], $run['review'], $laterRuns($run['with'])],
                [1, 1, SubscriptionEngine::ATTEMPT_PENDING, [], 0, $run['cycle'], true, 0]);
        }
    });

    arm('E26', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $receivable,
        $keptOpen, $plain, $expected): void {
        $cycle = $cycleAt(33);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->mode = 'refuse';
        $runDue($with);
        $orderId = (int) ($attemptOf($id, $cycle)->id_renewal_order ?? 0);

        // Reading what the renewal order carries fails.
        $with->crashOnUnconcluded = true;
        $cancelled = $with->cancelNow($id);
        $with->crashOnUnconcluded = false;

        check('E26. cancelled while the charges on its renewal order cannot be read: the subscription is cancelled, the order kept open, the merchant told',
            [$cancelled, (int) $loadOf($id)->status, $receivable($orderId), $alertOf($id)],
            [true, Subscriptions::STATUS_CANCELLED, [$expected->getMinorUnits(), true], $keptOpen($orderId)]);
    });

    arm('E27', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $monthAfter, $db, $plain, $tag): void {
        // One subscription's processing throws; the next due one is still charged.
        $brokenCycle = $cycleAt(35);
        $healthyCycle = $cycleAt(34);
        $broken = $seedSubscription($brokenCycle, $plain);
        $db->setQuery('UPDATE #__plg_alfa_subscriptions SET end_date = ' . $db->quote($brokenCycle) . ' WHERE id = ' . $broken)->execute();
        $healthy = $seedSubscription($healthyCycle, $plain);
        $both = $schedulerOf($broken);
        $both->dueScope = [$broken, $healthy];
        $both->crashOnStatusFor = $broken;
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-NET-Y-' . $tag;
        $stats = $runDue($both);

        check('E27. a subscription whose processing throws is counted failed, and the run still charges the next one',
            [$stats['processed'] ?? null, $stats['failed'] ?? null, $stats['charged'] ?? null, \count($stub->charged), (int) $loadOf($broken)->status,
                $loadOf($healthy)->next_payment],
            [2, 1, 1, 1, Subscriptions::STATUS_ACTIVE, $monthAfter($healthyCycle)]);
    });

    // ── a close while the gateway is being called, and the renewals gate ────
    /** One cycle charged while $close runs inside the gateway call; what it left behind. */
    $closedDuring = static function (int $daysAgo, string $mode, string $close) use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf,
        $loadOf, $attemptOf, $plain, $tag): array {
        $cycle = $cycleAt($daysAgo);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $closed = null;
        $stub->charged = [];
        $stub->mode = $mode;
        $stub->transaction = 'RC-RACE-' . $daysAgo . '-' . $tag;
        $stub->during = static function () use ($with, $id, $close, &$closed): void {
            $closed = $close === 'now' ? $with->cancelNow($id) : $with->requestCancellation($id);
        };

        try {
            $stats = $runDue($with);
        } finally {
            $stub->during = null;
        }

        $row = $attemptOf($id, $cycle);

        return ['id' => $id, 'with' => $with, 'cycle' => $cycle, 'closed' => $closed, 'calls' => \count($stub->charged), 'stats' => $stats,
            'result' => (int) ($row->result ?? -1), 'order' => (int) ($row->id_renewal_order ?? 0), 'after' => $loadOf($id)];
    };

    arm('E28', static function () use ($closedDuring, $receivable, $alertOf, $keptOpen, $laterRuns): void {
        $run = $closedDuring(36, 'succeed', 'now');

        check('E28a. cancelled now while a charge is being confirmed: one call, the money booked on its renewal order, the attempt handled',
            [$run['closed'], $run['calls'], $run['stats']['charged'] ?? null, $run['result'], $receivable($run['order'])[0]],
            [true, 1, 1, SubscriptionEngine::ATTEMPT_HANDLED, 0]);
        check('E28b. the cancellation stands: not revived, not moved on, and the alert about that order stands',
            [(int) $run['after']->status, $run['after']->next_payment, $alertOf($run['id'])],
            [Subscriptions::STATUS_CANCELLED, $run['cycle'], $keptOpen($run['order'])]);
        check('E28c. and no later run charges it', $laterRuns($run['with']), 0);
    });

    arm('E29', static function () use ($closedDuring, $monthAfter, $laterRuns, $loadOf): void {
        $run = $closedDuring(37, 'succeed', 'period');

        check('E29a. a cancellation at period end asked for while a charge is being confirmed: the paid period is granted, and the cancellation stands',
            [$run['closed'], $run['calls'], $run['result'], (int) $run['after']->status, $run['after']->next_payment],
            [true, 1, SubscriptionEngine::ATTEMPT_HANDLED, Subscriptions::STATUS_PENDING_CANCEL, $monthAfter($run['cycle'])]);
        check('E29b. and when that period ends it closes, with no further charge', [$laterRuns($run['with']), (int) $loadOf($run['id'])->status],
            [0, Subscriptions::STATUS_CANCELLED]);
    });

    arm('E30', static function () use ($closedDuring, $receivable, $alertOf, $laterRuns): void {
        $run = $closedDuring(38, 'refuse', 'now');

        check('E30a. cancelled now while the charge is refused: one call, the attempt failed, and the subscription stays cancelled, not dunned',
            [$run['closed'], $run['calls'], $run['stats']['failed'] ?? null, $run['result'], (int) $run['after']->status, (int) $run['after']->failure_count, $run['after']->next_payment],
            [true, 1, 1, SubscriptionEngine::ATTEMPT_FAILED, Subscriptions::STATUS_CANCELLED, 0, $run['cycle']]);
        check('E30b. the refusal moved no money, so the renewal order the close kept open is voided and no alert stands',
            [$receivable($run['order'])[1], $alertOf($run['id'])[0], NotificationHelper::isOpen('subscription:' . $run['id'] . ':failure')],
            [false, false, false]);
        check('E30c. and no later run charges it', $laterRuns($run['with']), 0);
    });

    arm('E31', static function () use ($closedDuring, $receivable, $laterRuns, $loadOf): void {
        $run = $closedDuring(39, 'refuse', 'period');

        check('E31a. a cancellation at period end asked for while the charge is refused: the attempt failed, the cancellation kept, no dunning',
            [$run['closed'], $run['calls'], $run['result'], (int) $run['after']->status, (int) $run['after']->failure_count, $run['after']->next_payment],
            [true, 1, SubscriptionEngine::ATTEMPT_FAILED, Subscriptions::STATUS_PENDING_CANCEL, 0, $run['cycle']]);
        check('E31b. the next run closes it with no charge and voids the renewal order',
            [$laterRuns($run['with']), (int) $loadOf($run['id'])->status, $receivable($run['order'])[1]],
            [0, Subscriptions::STATUS_CANCELLED, false]);
    });

    arm('E32', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $alertOf, $laterRuns, $plain, $width, $tag): void {
        $answers = ['the gateway throws mid-charge' => [40, 'throw', 'RC-UNK-A-' . $tag]];

        if ($width > 0) {
            $long = 'RC-UNK-B-' . $tag . '-';
            $answers['the gateway confirms under an id one character longer than the column'] = [41, 'succeed', $long . str_repeat('x', $width + 1 - \strlen($long))];
        }

        foreach ($answers as $label => [$daysAgo, $mode, $reference]) {
            $cycle = $cycleAt($daysAgo);
            $id = $seedSubscription($cycle, $plain);
            $crash = $schedulerOf($id);
            $crash->crashOnErrorStamp = true;
            $stub->charged = [];
            $stub->mode = $mode;
            $stub->transaction = $reference;

            $stats = $runDue($crash);
            $row = $attemptOf($id, $cycle);
            $after = $loadOf($id);

            check('E32. ' . $label . ', and writing that down fails: one call, NOT failed into dunning, review at once, never charged again',
                [\count($stub->charged), $stats['failed'] ?? null, (int) ($row->result ?? -1), (int) $after->failure_count, $after->next_payment, (int) $after->status,
                    $alertOf($id)[0], $laterRuns($schedulerOf($id))],
                [1, 1, SubscriptionEngine::ATTEMPT_PENDING, 0, $cycle, Subscriptions::STATUS_ACTIVE, true, 0]);
        }
    });

    arm('E33', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $plain, $tag): void {
        $cycle = $cycleAt(42);
        $id = $seedSubscription($cycle, $plain);
        $blind = $schedulerOf($id);
        $blind->crashOnWidth = true;
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-WIDTH-' . $tag;

        $stats = $runDue($blind);
        $row = $attemptOf($id, $cycle);
        $after = $loadOf($id);

        check('E33. the reference width cannot be read: the cycle fails with NOTHING sent, and dunning retries it',
            [\count($stub->charged), $stats['failed'] ?? null, (int) ($row->result ?? -1), (int) $after->failure_count, (int) $after->status],
            [0, 1, SubscriptionEngine::ATTEMPT_FAILED, 1, Subscriptions::STATUS_ON_HOLD]);
    });

    arm('E34', static function () use ($engine, $stub, $db, $p, $order, $payment, $row, $methodId, $stubType, $tag): void {
        $origin = $order(true);
        $payment($origin, $methodId, $stubType, 'payment', 'completed', 'RC-GATE-A-' . $tag);
        $stub->stored = [];
        $stub->asked = [];
        $stub->renewals = false;

        try {
            $created = $engine->activateForOrder($row($origin));
        } finally {
            $stub->renewals = true;
        }

        $subscription = $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$origin}")->loadObject();

        check('E34. the method does not allow automatic renewals: the gateway is asked about THAT method, no mandate is requested or stored, and it renews manually',
            [$created, $stub->asked, \count($stub->stored), $subscription === null ? null : [(int) $subscription->requires_manual_renewal, $subscription->id_payment_reference],
                (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_payment_references` WHERE id_origin_order = {$origin}")->loadResult()],
            [1, [$methodId], 0, [1, null], 0]);
    });

    arm('E35', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $attemptOf, $receivable, $plain, $methodId, $referenceId, $expected): void {
        $cycle = $cycleAt(43);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->charged = [];
        $stub->asked = [];
        $stub->mode = 'succeed';
        $stub->renewals = false;

        try {
            $stats = $runDue($with);
        } finally {
            $stub->renewals = true;
        }

        $row = $attemptOf($id, $cycle);
        $orderId = (int) ($row->id_renewal_order ?? 0);
        $after = $loadOf($id);

        check('E35a. a stored mandate while the method does not allow automatic renewals: NOT charged; the cycle takes the manual path, never dunning',
            [\count($stub->charged), \in_array($methodId, $stub->asked, true), $stats['manual'] ?? null, $stats['failed'] ?? null, (int) ($row->result ?? -1),
                (int) $after->status, (int) $after->failure_count, $after->next_payment],
            [0, true, 1, 0, SubscriptionEngine::ATTEMPT_HANDLED, Subscriptions::STATUS_ON_HOLD, 0, $cycle]);
        check('E35b. the renewal order stays owed for the customer to pay, no dunning alert is raised, and the stored credential is kept',
            [$receivable($orderId), NotificationHelper::isOpen('subscription:' . $id . ':failure'), (int) $after->id_payment_reference,
                PaymentReferenceVault::findActive($referenceId) !== null],
            [[$expected->getMinorUnits(), true], false, $referenceId, true]);
    });

    arm('E37', static function () use ($stub, $runDue, $cycleAt, $seedSubscription, $schedulerOf, $loadOf, $plain): void {
        $cycle = $cycleAt(48);
        $id = $seedSubscription($cycle, $plain);
        $with = $schedulerOf($id);
        $stub->charged = [];
        $stub->renewals = false;
        $stub->whileAsked = static function () use ($with, $id): void {
            $with->cancelNow($id);
        };

        try {
            $stats = $runDue($with);
        } finally {
            $stub->renewals = true;
            $stub->whileAsked = null;
        }

        check('E37. cancelled while the cycle turns into a manual renewal: nothing charged, and the cancellation stands (not put on hold)',
            [\count($stub->charged), $stats['manual'] ?? null, (int) $loadOf($id)->status], [0, 1, Subscriptions::STATUS_CANCELLED]);
    });

    arm('E36', static function () use ($cycleAt, $seedSubscription, $schedulerOf, $loadOf, $monthAfter, $plain): void {
        $base = static fn (object $row): \Joomla\CMS\Date\Date => Factory::getDate($row->next_payment, 'UTC');

        $closed = $seedSubscription($cycleAt(44), $plain);
        $with = $schedulerOf($closed);
        $stale = $loadOf($closed);
        $with->cancelNow($closed);
        $advanced = $with->schedule($stale, $base($stale));
        check('E36a. a copy read before a cancellation cannot advance or revive it', [$advanced, (int) $loadOf($closed)->status, $loadOf($closed)->next_payment],
            [false, Subscriptions::STATUS_CANCELLED, $stale->next_payment]);

        $pending = $seedSubscription($cycleAt(45), $plain);
        $stale = $loadOf($pending);
        $with->requestCancellation($pending);
        $advanced = $with->schedule($stale, $base($stale));
        check('E36b. one read before a cancellation at period end advances and stays pending', [$advanced, (int) $loadOf($pending)->status, $loadOf($pending)->next_payment],
            [true, Subscriptions::STATUS_PENDING_CANCEL, $monthAfter($stale->next_payment)]);

        $resumed = $seedSubscription($cycleAt(46), $plain);
        $with->requestCancellation($resumed);
        $stale = $loadOf($resumed);
        $with->resume($resumed);
        $advanced = $with->schedule($stale, $base($stale));
        check('E36c. one read before a resume does not undo it', [$advanced, (int) $loadOf($resumed)->status], [true, Subscriptions::STATUS_ACTIVE]);

        $moved = $seedSubscription($cycleAt(47), $plain);
        $stale = $loadOf($moved);
        $first = $with->schedule($stale, $base($stale));
        $fresh = $loadOf($moved);
        $second = $with->schedule($fresh, $base($fresh));
        $again = $with->schedule($stale, $base($stale));
        check('E36d. a copy read before the schedule moved on never moves it back', [$first, $second, $again, $loadOf($moved)->next_payment],
            [true, true, false, $monthAfter($monthAfter($stale->next_payment))]);
    });

    arm('E10', static function () use ($expected): void {
        $answer = static fn (): ChargeReferenceEvent => new ChargeReferenceEvent('onPaymentChargeReference', [
            'order' => null, 'amount' => $expected, 'currencyCode' => $expected->getCurrency()->getCode(), 'reference' => [],
        ]);
        $read = static fn (ChargeReferenceEvent $event): array => [$event->getOutcome(), $event->isSuccess(), $event->isPending(), $event->getTransactionId(),
            $event->getPendingReference(), $event->getPendingReason(), $event->getError(), $event->getPaymentId()];

        // A success or a pending answer names the payment row the gateway booked for the attempt before it called the
        // provider. The event only carries the row's id, so these are ids, not rows.
        [$pendingRow, $paidRow, $otherRow] = [41, 42, 43];

        $event = $answer();
        $fresh = $read($event);
        $event->setPending('REF-1', 'processing', $pendingRow);
        $pending = $read($event);
        $event->setFailure('declined');
        $pendingThenFailure = $read($event);
        $event->setSuccess('TX-1', $paidRow);
        $paid = $read($event);
        $event->setFailure('declined');
        $paidThenFailure = $read($event);

        $other = $answer();
        $other->setFailure('declined');
        $failed = $read($other);
        $other->setPending('REF-2', 'processing', $otherRow);
        $failedThenPending = $read($other);

        $success = [ChargeReferenceEvent::OUTCOME_SUCCESS, true, false, 'TX-1', '', '', '', $paidRow];

        check('E10a. unanswered, the event claims nothing and names no row', $fresh, ['', false, false, '', '', '', '', 0]);
        check('E10b. pending carries its reference, its reason and the row it booked, and is neither a success nor a failure', $pending,
            [ChargeReferenceEvent::OUTCOME_PENDING, false, true, '', 'REF-1', 'processing', '', $pendingRow]);
        check('E10c. a failure never takes back an answer that says money may have moved', [$pendingThenFailure, $paidThenFailure], [$pending, $success]);
        check('E10d. any other answer replaces the last whole, and a failure names no row', [$failed, $paid, $failedThenPending],
            [[ChargeReferenceEvent::OUTCOME_FAILURE, false, false, '', '', '', 'declined', 0], $success,
                [ChargeReferenceEvent::OUTCOME_PENDING, false, true, '', 'REF-2', 'processing', '', $otherRow]]);
    });

    // ── D. the gateway seam and the reader reads ────────────────────────────
    echo "\n[D] the gateway boot and the order reader\n";

    arm('D1', static function () use ($engine, $db, $p, $stubType): void {
        $installed = $db->setQuery("SELECT element, enabled FROM `{$p}extensions` WHERE type = 'plugin' AND folder = 'alfa-payments' ORDER BY element")->loadAssocList('element', 'enabled') ?: [];
        $enabled = array_keys(array_filter($installed, static fn ($flag): bool => (int) $flag === 1));
        $disabled = array_keys(array_filter($installed, static fn ($flag): bool => (int) $flag === 0));

        check('D1a. a gateway that is not installed is never booted', $engine->enabledGateway($stubType), null);

        if ($disabled !== []) {
            check('D1b. nor is a disabled one (' . $disabled[0] . ')', $engine->enabledGateway($disabled[0]), null);
        } elseif ($enabled === []) {
            skip('D1b. a disabled gateway: no alfa-payments plugin is installed');
        } else {
            // Every gateway is enabled here, and no flag is ever changed: drop
            // one from the plugin list this request loaded, which is what
            // "disabled" reads as, and put the list back.
            $loaded = new \ReflectionProperty(PluginHelper::class, 'plugins');
            PluginHelper::isEnabled('alfa-payments', $enabled[0]);
            $list = $loaded->getValue();

            try {
                $loaded->setValue(null, array_values(array_filter(
                    (array) $list,
                    static fn (object $row): bool => !($row->type === 'alfa-payments' && $row->name === $enabled[0]),
                )));

                check('D1b. nor is a disabled one (' . $enabled[0] . ', dropped from this request\'s plugin list)',
                    [PluginHelper::isEnabled('alfa-payments', $enabled[0]), $engine->enabledGateway($enabled[0])], [false, null]);
            } finally {
                $loaded->setValue(null, $list);
            }
        }

        if ($enabled === []) {
            skip('D1c. an enabled gateway: none is enabled on this install');
        } else {
            check('D1c. an enabled one (' . $enabled[0] . ') is', $engine->enabledGateway($enabled[0]) instanceof PluginInterface, true);
        }
    });

    arm('D2', static function () use ($code): void {
        $root = JPATH_PLUGINS . '/alfa/subscriptions/src';
        $sources = [
            'Extension/Subscriptions.php' => $code($root . '/Extension/Subscriptions.php'),
            'Engine/SubscriptionEngine.php' => $code($root . '/Engine/SubscriptionEngine.php'),
        ];
        $reads = [];

        foreach ($sources as $file => $source) {
            // A property read straight off a reader: getOrder()->x or getPayment()->x with no call.
            if (preg_match_all('/get(?:Order|Payment)\(\)->(\w+)\b(?!\s*\()/', $source, $m)) {
                foreach ($m[1] as $property) {
                    $reads[] = $file . ': ->' . $property;
                }
            }
        }

        check('D2a. no property is read off an Order or Payment reader anywhere in the plugin', $reads, []);
        check('D2b. the intent reads the reader\'s id()',
            (bool) preg_match('/function onPaymentCredentialIntent\(.{0,300}?\$event->getOrder\(\)->id\(\)/s', $sources['Extension/Subscriptions.php']), true);
        check('D2c. every hook of the plugin catches Throwable, none a bare Exception',
            (bool) preg_match('/catch \(Exception /', $sources['Extension/Subscriptions.php']), false);
    });

    // [SUB-M] The renewal's money: the cycle's frozen authority, its net split
    // at the stored tax rate, exact decimal text throughout. In-memory rows on
    // throwaway unpublished currencies, plus real activations and renewals on
    // this run's own item and orders.
    echo "\n[SUB-M] a renewal charges the frozen cycle authority and states its own money from it\n";

    /** A throwaway, unpublished currency at a scale; removed by id in the teardown. */
    $fixtureCurrency = static function (int $places) use ($db, $p, $insert, $tag, &$made): Currency {
        do {
            $currencyCode = 'Q' . \chr(65 + random_int(0, 25)) . \chr(65 + random_int(0, 25));
        } while ((int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE code = " . $db->quote($currencyCode))->loadResult() > 0);

        $id = $insert('#__alfa_currencies', ['name' => 'Renewal chain fixture ' . $tag, 'code' => $currencyCode, 'number' => 0, 'symbol' => '',
            'decimal_place' => $places, 'decimal_separator' => '.', 'thousand_separator' => ',', 'format_pattern' => '{number}', 'ordering' => 0, 'state' => 0]);
        $made['currencies'][] = $id;

        return Currency::loadById($id);
    };

    $c0 = $fixtureCurrency(0);
    $c2 = $fixtureCurrency(2);
    $c3 = $fixtureCurrency(3);

    /** A subscription row in memory: the draft and the amount read nothing else. */
    $frozen = static fn (Currency $currency, int $quantity, string $unitExcl, string $unitIncl, ?string $total, ?string $rate, string $taxRate): object => (object) [
        'id' => 0, 'id_user' => $subscriber, 'id_currency' => $currency->getId(), 'id_payment_method' => $methodId, 'id_item' => $itemId,
        'id_combination' => null, 'quantity' => $quantity, 'name' => json_encode(['*' => 'Renewal chain fixture']), 'sku' => 'ALFA-RENEW-' . $tag,
        'unit_price_tax_excl' => $unitExcl, 'unit_price_tax_incl' => $unitIncl, 'total_price_tax_incl' => $total,
        'custom_unit_price_tax_incl' => $rate, 'tax_rate' => $taxRate, 'tax_name' => 'VAT',
    ];

    /** A drafted figure in minor units of its currency, whatever form the draft hands it in; null stays null. */
    $minor = static fn ($value, Currency $currency): ?int => $value === null ? null : Money::of($value, $currency)->getMinorUnits();

    /** A subscribing order of this run's own with one stated line; [order id, line id]. */
    $subscribedOrder = static function (array $line) use ($db, $subscriber, $quiet, $itemId, $fieldId, $valueId, $address, $methodId, &$made): array {
        $created = OrderCreator::create(draft: [
            'id_user' => $subscriber,
            'customer_name' => 'Renewal Chain',
            'customer_email' => (string) $address->email,
            'id_order_status' => $quiet,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice' => (int) $address->id,
            'id_payment_method' => $methodId,
            'source' => 'admin',
            'created_by' => 0,
            'actor_name' => 'Renewal chain suite',
            'deduct_stock' => false,
            'lines' => [['id_item' => $itemId] + $line],
        ]);
        $orderId = (int) $created->orderId;
        $made['orders'][] = $orderId;
        $choice = (object) ['id_order_item' => (int) $created->lineIds[0], 'id_order' => $orderId, 'id_item_field' => $fieldId, 'id_item_field_value' => $valueId];
        $db->insertObject('#__alfa_order_item_fields', $choice, 'id');

        return [$orderId, (int) $created->lineIds[0]];
    };

    /** The subscription an order activated, registered for the teardown. */
    $activatedBy = static function (int $orderId) use ($engine, $db, $p, $row, &$made): array {
        $created = $engine->activateForOrder(order: $row($orderId));
        $subscription = $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$orderId} ORDER BY id ASC", 0, 1)->loadObject() ?: null;

        if ($subscription !== null) {
            $made['subscriptions'][] = (int) $subscription->id;
        }

        return [$created, $subscription];
    };

    /** A subscription seeded from the charge path's own, with some columns of its own, due at $cycle. */
    $seedWith = static function (string $cycle, array $columns) use ($db, $seed, $plain, &$made): int {
        $subscriptionRow = clone $seed;
        unset($subscriptionRow->id);

        foreach ($columns as $column => $value) {
            $subscriptionRow->{$column} = $value;
        }

        $subscriptionRow->id_origin_order = $plain;
        $subscriptionRow->next_payment = $cycle;
        $subscriptionRow->status = Subscriptions::STATUS_ACTIVE;
        $subscriptionRow->failure_count = 0;
        $db->insertObject('#__plg_alfa_subscriptions', $subscriptionRow, 'id');
        $made['subscriptions'][] = (int) $subscriptionRow->id;

        return (int) $subscriptionRow->id;
    };

    /** A column of a loaded row: its value, NULL included, or 'absent' when the table has no such column. */
    $column = static fn (object $loaded, string $name) => property_exists($loaded, $name) ? $loaded->{$name} : 'absent';

    $renewalsOf = static fn (int $id): array => array_map('intval', $db->setQuery(
        "SELECT id_order FROM `{$p}plg_alfa_subscriptions_orders` WHERE id_subscription = {$id} AND relation = 'renewal' ORDER BY id_order",
    )->loadColumn() ?: []);

    arm('SUB-L1', static function () use ($db, $p): void {
        $installer = (string) file_get_contents(JPATH_PLUGINS . '/alfa/subscriptions/sql/install.mysql.utf8.sql');
        $columns = ['custom_unit_price_tax_incl', 'total_price_tax_incl'];
        $declared = [];

        foreach ($columns as $column) {
            $declared[$column] = (bool) preg_match('/`' . $column . '` decimal\(24,8\) DEFAULT NULL\b/', $installer);
        }

        $live = [];

        foreach ($db->setQuery("SHOW FULL COLUMNS FROM `{$p}plg_alfa_subscriptions`")->loadObjectList() as $column) {
            if (\in_array($column->Field, $columns, true)) {
                $live[$column->Field] = [(string) $column->Type, (string) $column->Null, $column->Default];
            }
        }

        ksort($live);
        check('SUB-L1. the installer declares the frozen whole-line gross and the agreed rate decimal(24,8) DEFAULT NULL, and the live table matches',
            [$declared, $live],
            [
                ['custom_unit_price_tax_incl' => true, 'total_price_tax_incl' => true],
                ['custom_unit_price_tax_incl' => ['decimal(24,8)', 'YES', null], 'total_price_tax_incl' => ['decimal(24,8)', 'YES', null]],
            ]);
    });

    arm('SUB-F1', static function () use ($engine, $c2, $frozen, $minor): void {
        $line = $engine->draft($frozen($c2, 1000, '0.07', '0.07', '70.00', null, '5.5'))['lines'][0];

        check('SUB-F1. a subscription at 0.07 / 0.07 x 1000 at 5.5% drafts 70.00 gross and 66.35 net: the gross split at the stored rate, never the net unit times the quantity',
            [$minor($line['total_price_tax_incl'], $c2), $minor($line['total_price_tax_excl'], $c2)], [7000, 6635]);
    });

    arm('SUB-F1b', static function () use ($engine, $stub, $db, $p, $seedWith, $loadOf, $renewalsOf, $currencyId, $scale, $tag): void {
        if ($scale !== 2) {
            skip('SUB-F1b. the end-to-end renewal at 0.07 x 1000 is written for a 2-place shop currency; this one has ' . $scale);

            return;
        }

        $id = $seedWith('2027-01-15 10:00:00', ['quantity' => 1000, 'unit_price_tax_excl' => '0.07', 'unit_price_tax_incl' => '0.07',
            'total_price_tax_incl' => '70.00', 'tax_rate' => '5.500', 'tax_name' => 'VAT 5.5%']);
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-SUBF1-' . $tag;

        $outcome = $engine->runCycle($loadOf($id));
        $orderId = $renewalsOf($id)[0] ?? 0;
        $line = $db->setQuery("SELECT total_price_tax_incl, total_price_tax_excl FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadObject();
        $currency = Currency::loadById($currencyId);
        $paid = array_map(static fn (string $amount): int => Money::of($amount, $currency)->getMinorUnits(), $db->setQuery(
            "SELECT amount FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND transaction_status = 'completed'",
        )->loadColumn() ?: []);

        check('SUB-F1b. renewed end to end, the order line stores 70.00 / 66.35, and the gateway and the ledger take the same 70.00',
            [$outcome, $line === null ? null : [(string) $line->total_price_tax_incl, (string) $line->total_price_tax_excl], $stub->charged[0]['minor'] ?? null, $paid],
            ['charged', ['70.00000000', '66.35000000'], 7000, [7000]]);
    });

    arm('SUB-F2', static function () use ($engine, $c0, $c3, $frozen, $minor, $code): void {
        $figures = static function (object $subscription, Currency $currency) use ($engine, $minor): array {
            $line = $engine->draft($subscription)['lines'][0];

            return [$engine->amount($subscription)->getMinorUnits(), $minor($line['total_price_tax_incl'], $currency), $minor($line['total_price_tax_excl'], $currency)];
        };

        check('SUB-F2a. the draft\'s gross IS renewalAmount() on a 0-place currency: 1000 for three renews at 1000, net 909 at 10%',
            $figures($frozen($c0, 3, '303', '333', '1000', null, '10'), $c0), [1000, 1000, 909]);
        check('SUB-F2b. and on a 3-place currency: 100.000 for three renews at 100.000, net 80.645 at 24%',
            $figures($frozen($c3, 3, '26.882', '33.333', '100.000', null, '24'), $c3), [100000, 100000, 80645]);

        $source = $code(JPATH_PLUGINS . '/alfa/subscriptions/src/Engine/SubscriptionEngine.php');
        $draftBody = preg_match('/function buildRenewalDraft\(.*?\n    \}\n/s', $source, $m) === 1 ? $m[0] : '';

        check('SUB-F2c. one statement: the draft takes its gross from renewalAmount() and its net from the stored-rate split, and forms no amount of its own',
            [$draftBody !== '', substr_count($draftBody, '$this->renewalAmount(subscription: $subscription)'), substr_count($draftBody, 'OrderLineMoney::netAtStoredRate('),
                str_contains($draftBody, 'Money::of('), (bool) preg_match('/unit_price_tax_(?:excl|incl)\s*\*/', $draftBody)],
            [true, 1, 1, false, false]);
    });

    arm('SUB-F3', static function () use ($engine, $c2, $frozen): void {
        $line = $engine->draft($frozen($c2, 1, '10.00', '12.40', '12.40', null, '24'))['lines'][0];

        check('SUB-F3. the draft hands every unit and total as exact decimal text, never a float',
            array_map(get_debug_type(...), [$line['unit_price_tax_excl'], $line['unit_price_tax_incl'], $line['total_price_tax_excl'], $line['total_price_tax_incl']]),
            ['string', 'string', 'string', 'string']);
    });

    arm('F-4', static function () use ($engine, $c2, $frozen, $minor): void {
        $subscription = $frozen($c2, 3, '26.88', '33.33', '100.00', null, '24');
        $line = $engine->draft($subscription)['lines'][0];

        check('F-4. 3 units bought at 100.00 renew at 100.00, never 33.33 x 3 = 99.99: the charge and the drafted line alike, net 80.65',
            [$engine->amount($subscription)->getMinorUnits(), $minor($line['total_price_tax_incl'], $c2), $minor($line['total_price_tax_excl'], $c2)],
            [10000, 10000, 8065]);
    });

    arm('F-4b', static function () use ($engine, $subscribedOrder, $activatedBy, $column, $scale): void {
        if ($scale !== 2) {
            skip('F-4b. activation of a 3 x 33.33 line is written for a 2-place shop currency; this one has ' . $scale);

            return;
        }

        [$orderId] = $subscribedOrder(['quantity' => 3, 'total_price_tax_excl' => '80.65', 'total_price_tax_incl' => '100.00',
            'tax_rate' => 24.0, 'tax_name' => 'VAT 24%']);
        [$created, $subscription] = $activatedBy($orderId);

        check('F-4b. activation freezes the whole line a line of 3 at 33.33 charged, 100.00, and its renewal charges 100.00',
            [$created, $subscription === null ? null : [$column($subscription, 'total_price_tax_incl'), $engine->amount($subscription)->getMinorUnits()]],
            [1, ['100.00000000', 10000]]);
    });

    arm('SUB-L2', static function () use ($engine, $db, $p, $subscribedOrder, $activatedBy, $column, $origin, $minor, $currencyId, $scale): void {
        if ($scale !== 2) {
            skip('SUB-L2. the agreed rate 0.125 x 1000 is written for a 2-place shop currency; this one has ' . $scale);

            return;
        }

        $currency = Currency::loadById($currencyId);
        [$orderId, $lineId] = $subscribedOrder(['quantity' => 1000, 'total_price_tax_excl' => '100.81', 'total_price_tax_incl' => '125.00',
            'custom_unit_price_tax_incl' => '0.125', 'tax_rate' => 24.0, 'tax_name' => 'VAT 24%']);
        [$created, $subscription] = $activatedBy($orderId);

        check('SUB-L2a. an origin line Set at 0.125 x 1000 activates a subscription holding the agreed rate 0.12500000 beside its whole line 125.00',
            [$created, $subscription === null ? null : [$column($subscription, 'custom_unit_price_tax_incl'), $column($subscription, 'total_price_tax_incl')]],
            [1, ['0.12500000', '125.00000000']]);

        // The origin order changes after activation: its custom price is cleared.
        $db->setQuery("UPDATE `{$p}alfa_order_items` SET custom_unit_price_tax_incl = NULL, custom_total_tax_excl = NULL, custom_total_tax_incl = NULL WHERE id = {$lineId}")->execute();
        $subscription = $subscription === null ? null : $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id = " . (int) $subscription->id)->loadObject();
        $line = $subscription === null ? null : $engine->draft($subscription)['lines'][0];

        check('SUB-L2b. its renewal carries the rate, the custom pair 125.00 / 100.81 and that total, from the subscription alone: the origin\'s cleared price is never read',
            $line === null ? null : [
                isset($line['custom_unit_price_tax_incl']) ? ExactAmount::ofNumber($line['custom_unit_price_tax_incl'])->text() : null,
                $minor($line['custom_total_tax_incl'] ?? null, $currency), $minor($line['custom_total_tax_excl'] ?? null, $currency),
                $minor($line['total_price_tax_incl'], $currency), $minor($line['total_price_tax_excl'], $currency),
                ExactAmount::ofNumber($line['unit_price_tax_incl'])->text(), ExactAmount::ofNumber($line['unit_price_tax_excl'])->text(),
            ],
            ['0.125', 12500, 10081, 12500, 10081, '0.125', '0.10081']);

        $ordinary = $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$origin} ORDER BY id ASC", 0, 1)->loadObject() ?: null;
        $ordinaryLine = $ordinary === null ? null : $engine->draft($ordinary)['lines'][0];

        check('SUB-L2c. an ordinary origin line carries no rate, and its renewal no rate and no pair',
            $ordinary === null ? null : [$column($ordinary, 'custom_unit_price_tax_incl'), $ordinaryLine['custom_unit_price_tax_incl'] ?? null,
                $ordinaryLine['custom_total_tax_excl'] ?? null, $ordinaryLine['custom_total_tax_incl'] ?? null],
            [null, null, null, null]);
    });

    arm('SUB-L3', static function () use ($engine, $c3, $frozen, $minor): void {
        $subscription = $frozen($c3, 2, '0.1235', '0.1235', '0.25', '0.1235', '0');

        check('SUB-L3. an agreed rate is extended at the scale the renewal is charged in, rounded once: 0.1235 x 2 is 0.247 at three places, never the 0.25 a two-place total held',
            [$engine->amount($subscription)->getMinorUnits(), $minor($engine->draft($subscription)['lines'][0]['total_price_tax_incl'], $c3)], [247, 247]);
    });

    arm('SUB-L4', static function () use ($engine, $db, $p, $subscribedOrder, $activatedBy, $column, $minor, $currencyId, $scale): void {
        if ($scale !== 2) {
            skip('SUB-L4. the cut agreed rate is written for a 2-place shop currency; this one has ' . $scale);

            return;
        }

        [$orderId, $lineId] = $subscribedOrder(['quantity' => 1000, 'base_total_tax_excl' => '100.81', 'base_total_tax_incl' => '125.00',
            'total_price_tax_excl' => '90.73', 'total_price_tax_incl' => '112.50', 'custom_unit_price_tax_incl' => '0.125',
            'tax_rate' => 24.0, 'tax_name' => 'VAT 24%']);
        // The cut is the order screen's: a stated line carries no manual discount, so its custom whole line is what it
        // charges. The line is stored as the screen stores a 10% cut on its custom price, beside the 125.00 / 100.81 it
        // is cut from.
        $db->setQuery("UPDATE `{$p}alfa_order_items` SET custom_total_tax_excl = 100.81, custom_total_tax_incl = 125.00,"
            . " manual_discount_percent = 10.00, manual_discount_scope = 'apply_to_custom_price' WHERE id = {$lineId}")->execute();
        [$created, $subscription] = $activatedBy($orderId);
        $line = $subscription === null ? null : $engine->draft($subscription)['lines'][0];

        check('SUB-L4. a line charging its agreed rate under a 10% cut (112.50 for 1000 at 0.125) carries no rate and renews at the 112.50 it charged, net 90.73',
            [$created, $subscription === null ? null : [$column($subscription, 'custom_unit_price_tax_incl'), $column($subscription, 'total_price_tax_incl')],
                $line === null ? null : [$minor($line['total_price_tax_incl'], Currency::loadById($currencyId)), $minor($line['total_price_tax_excl'], Currency::loadById($currencyId)), $line['custom_unit_price_tax_incl'] ?? null]],
            [1, [null, '112.50000000'], [11250, 9073, null]]);
    });

    $refusedCycle = static function (string $label, string $cycle, array $columns, string $why) use ($engine, $stub, $seedWith, $loadOf, $attemptOf, $renewalsOf, $tag): void {
        $id = $seedWith($cycle, $columns);
        $stub->charged = [];
        $stub->mode = 'succeed';
        $stub->transaction = 'RC-REFUSED-' . $tag;

        $outcome = $engine->runCycle($loadOf($id));
        $attempt = $attemptOf($id, $cycle);

        check($label, [$outcome, \count($stub->charged), $renewalsOf($id), (int) ($attempt->result ?? -1), str_contains((string) ($attempt->error ?? ''), $why)],
            ['failed', 0, [], SubscriptionEngine::ATTEMPT_FAILED, true]);
    };

    arm('SUB-LEG', static function () use ($refusedCycle): void {
        $refusedCycle('SUB-LEG. a subscription with no frozen cycle total (activated before it was kept) is refused: no order, no charge, a failed attempt that says why',
            '2027-03-15 10:00:00', ['total_price_tax_incl' => null], 'no frozen cycle total');
    });

    arm('SUB-Z1', static function () use ($refusedCycle, $engine, $c2, $frozen): void {
        $refusedCycle('SUB-Z1. a cycle that would charge 0.00 for goods priced above zero (an agreed 0.004 x 1) is refused: no order, no charge, a failed attempt that says why',
            '2027-04-15 10:00:00', ['unit_price_tax_excl' => '0.00322581', 'unit_price_tax_incl' => '0.004', 'total_price_tax_incl' => '0.00', 'custom_unit_price_tax_incl' => '0.004'],
            'for goods priced above zero');

        $free = $frozen($c2, 3, '0', '0', '0.00', '0', '24');
        check('SUB-Z1b. an agreed free price is not refused: it renews at 0.00', $engine->amount($free)->getMinorUnits(), 0);
    });

    arm('SUB-S1', static function () use ($code): void {
        $source = $code(JPATH_PLUGINS . '/alfa/subscriptions/src/Engine/SubscriptionEngine.php');
        $amountBody = preg_match('/function renewalAmount\(.*?\n    \}\n/s', $source, $m) === 1 ? $m[0] : '';

        check('SUB-S1. no frozen figure passes through a float, and the cycle charge reads no unit price',
            [$amountBody !== '', (bool) preg_match('/\(float\)\s*\$(?:line|subscription)->(?:unit_price_tax_(?:excl|incl)|total_price_tax_incl|custom_unit_price_tax_incl)/', $source),
                str_contains($amountBody, 'unit_price_tax')],
            [true, false, false]);
    });

    // ── SUB-P. the frozen unit prices keep the order line's precision ─────────
    echo "\n[SUB-P] a custom unit rate finer than the currency is frozen whole (w15-custom-price-finer-than-scale)\n";

    arm('SUB-P1', static function () use ($db, $p): void {
        $installer = (string) file_get_contents(JPATH_PLUGINS . '/alfa/subscriptions/sql/install.mysql.utf8.sql');
        $declared = [];

        foreach (['unit_price_tax_excl', 'unit_price_tax_incl'] as $column) {
            $declared[$column] = (bool) preg_match('/`' . $column . '` decimal\(24,8\) NOT NULL DEFAULT 0\.00000000\b/', $installer);
        }

        $live = [];

        foreach ($db->setQuery("SHOW FULL COLUMNS FROM `{$p}plg_alfa_subscriptions`")->loadObjectList() as $column) {
            if (\in_array($column->Field, ['unit_price_tax_excl', 'unit_price_tax_incl'], true)) {
                $live[$column->Field] = [(string) $column->Type, (string) $column->Null, (string) $column->Default];
            }
        }

        ksort($live);
        check('SUB-P1. the installer declares both unit prices decimal(24,8) NOT NULL DEFAULT 0.00000000, and the live table matches',
            [$declared, $live],
            [
                ['unit_price_tax_excl' => true, 'unit_price_tax_incl' => true],
                ['unit_price_tax_excl' => ['decimal(24,8)', 'NO', '0.00000000'], 'unit_price_tax_incl' => ['decimal(24,8)', 'NO', '0.00000000']],
            ]);
    });

    arm('SUB-P2', static function () use ($engine, $db, $p, $row, $subscriber, $quiet, $itemId, $fieldId, $valueId, $address, $methodId, &$made): void {
        $created = OrderCreator::create(draft: [
            'id_user' => $subscriber,
            'customer_name' => 'Renewal Chain',
            'customer_email' => (string) $address->email,
            'id_order_status' => $quiet,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice' => (int) $address->id,
            'id_payment_method' => $methodId,
            'source' => 'admin',
            'created_by' => 0,
            'actor_name' => 'Renewal chain suite',
            'deduct_stock' => false,
            'lines' => [['id_item' => $itemId, 'quantity' => 100000, 'total_price_tax_excl' => '9956.19', 'total_price_tax_incl' => '12345.68',
                'tax_rate' => 24.0, 'tax_name' => 'VAT 24%']],
        ]);
        $orderId = (int) $created->orderId;
        $made['orders'][] = $orderId;
        // The units a checkout line priced at 0.12345678 a piece stores. A stated line's units are its charge over its
        // quantity at the currency's scale (0.12 here), so the priced line's are written once it is placed.
        $db->setQuery("UPDATE `{$p}alfa_order_items` SET unit_price_tax_excl = 0.09956192, unit_price_tax_incl = 0.12345678 WHERE id = "
            . (int) $created->lineIds[0])->execute();
        $choice = (object) ['id_order_item' => (int) $created->lineIds[0], 'id_order' => $orderId, 'id_item_field' => $fieldId, 'id_item_field_value' => $valueId];
        $db->insertObject('#__alfa_order_item_fields', $choice, 'id');

        $activated = $engine->activateForOrder(order: $row($orderId));
        $subscription = $db->setQuery("SELECT * FROM `{$p}plg_alfa_subscriptions` WHERE id_origin_order = {$orderId}")->loadObject();

        if ($subscription !== null) {
            $made['subscriptions'][] = (int) $subscription->id;
        }

        $draft = $subscription === null ? null
            : (new \ReflectionMethod(SubscriptionEngine::class, 'buildRenewalDraft'))->invoke($engine, $subscription, $row($orderId));

        // Re-authored 2026-10-13: the draft states its totals as exact decimal text, so the total is read as Money.
        check('SUB-P2. a line at 0.12345678 a unit activates a subscription that freezes 0.12345678, and its renewal at quantity 100000 totals 12345.68, never 12345.70',
            [$activated, $subscription === null ? null : [(string) $subscription->unit_price_tax_incl, (int) $subscription->quantity],
                $draft === null ? null : Money::of($draft['lines'][0]['total_price_tax_incl'], Currency::loadById((int) $subscription->id_currency))->getMinorUnits()],
            [1, ['0.12345678', 100000], 1234568]);
    });
} catch (\Throwable $unexpected) {
    $fail++;
    echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
        "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
} finally {
    echo "\n";
    $teardown();
}

echo "\nrenewal chain: {$pass} passed, {$fail} failed, {$skip} skipped\n";

// Why the arms that charge through the stub are red, said again where the tally is read.
if ($fail > 0) {
    echo 'NOTE ', $stub::CHARGE_CONTRACT, "\n";
}

exit($fail === 0 ? 0 : 1);

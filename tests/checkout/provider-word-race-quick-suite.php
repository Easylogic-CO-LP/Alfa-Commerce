<?php

/**
 * Every pair of provider words, together, on every state a word meets (2.1.0, round 8d: REVIEW-c9 section 16's
 * R8C-1 .. R8C-4 and main's rule: every provider word runs entirely inside one transaction that holds the order's lock,
 * from its first read to its commit).
 *
 * A generic race harness. For each state (the 18 kept states of refund-kept-word-matrix-suite, and five a word meets
 * before anything is kept: a plain reservation, a reservation whose payment is not collected, a refund staff dismissed,
 * a reservation settled under an id, one booked with none) and each pair of ten provider words (settleRefund() with the
 * state's identity, another figure and a new id; holdRefund() with a new id and with the state's identity;
 * refundPayment() with gateway_moved by reference, by request key and bare; releaseRefund(); staff's Record), the state
 * is built on committed rows, a third process holds the order's lock, two worker processes deliver the two words so
 * that they queue behind it in a known order, and the lock is released. The outcome must equal the two words delivered
 * one after the other, in the order the lock served them, on a fresh build of the state (replayed in this process
 * inside a rolled-back transaction): every row, report and word, kept outcome, timeline mark, the books, the payment's
 * status, the block and both answers. Every round also keeps the invariants: the refund_id contract (an UNRECONCILED
 * answer names a row that is kept, listed and blocking), one live row per provider refund, the payment refunded exactly
 * when its settled refunds cover it, nothing booked over a staff resolution. Then the races of section 16, named, the
 * same way (two of them while a fourth connection holds a READ lock on the order activity log, so a row written before
 * its mark would be seen without it).
 *
 * Its committed fixtures are its orders, each marked by its customer e-mail ('invfx-rq-<run>-<tag>@invalid'), and
 * everything keyed to them: their rows, and the notifications the shop raises about them, each of which carries the
 * exact link to its order (harness/OrderNotifications.php), and the product of its own the orders name, which moves no
 * stock (harness/OwnProduct.php). The teardown removes them on exit and, where pcntl is
 * available, on SIGTERM and SIGINT (the workers stopped first, an open transaction rolled back), notifications first and
 * the orders last. A run stopped harder (SIGKILL, a host restart) leaves them: the next run of this suite removes every
 * order of its marker, with what hangs off it, before it counts anything. Never run two copies of this suite at once on
 * one site. The suite censuses itself, row by row (harness/ShopChanges.php): a row another person adds or removes while
 * it runs is printed as an ENV line naming the user and the time, a row of its own left behind is a failure. Its orders
 * are paid with a Standard method and placed in a quiet status of the run's own (harness/OwnMethods.php,
 * harness/OwnStatuses.php, in this process's copies of their tables, which the workers adopt), and the staff words act
 * as the run's own Super User (harness/OwnShop.php).
 *
 * The quick harness: 286 rounds, the one run-gates runs and the mutants use. The full one (provider-word-race-suite.php,
 * 2,311 rounds, about 25 minutes) is the dedicated proof, run alone (it is not on the gate roster).
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/provider-word-race-quick-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ShopChanges.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LockedCaller.php';

use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderMoneyLock;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\RefundMark;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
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

echo "Provider words together, the quick harness: five states, each pair once, the named races (round 8d, class A)\n\n";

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

    /**
     * The bank decided a dispute of one of this gateway's payments for the customer, told to core as a gateway tells
     * it: core books the disputed amount as a chargeback of the payment. A chargeback is booked by its dispute only.
     */
    public function disputeLost(int $paymentId, string $reference, Money $amount): DisputeVerdict
    {
        return $this->dispute(paymentId: $paymentId, reference: $reference)
            ->lost()
            ->amount(amount: PublishedDecimal::money(money: $amount), currency: $amount->getCurrency()->getCode())
            ->save();
    }

    /** The same case decided for the shop after all: core books the return of its chargeback. */
    public function disputeWon(int $paymentId, string $reference): DisputeVerdict
    {
        return $this->dispute(paymentId: $paymentId, reference: $reference)->won()->save();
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
$quietStatus = OwnStatuses::make($db, 'provider-word-race-quick quiet');
// The run's own Standard method that maps no order status, in this process's copies of the method tables (OwnMethods),
// before the first fixture; the shipping method engage() asks for is never used.
[$methodId] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'provider-word-race-quick payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'provider-word-race-quick carrier', 'params' => []],
);
// The staff words act as the run's own Super User, never as a person of the shop: OwnShop tells the row census so, and
// a change that names it is the run's, never another person's.
$superId = OwnShop::superUser($db, 'provider-word-race-quick');

$outcomeTable = $p . 'alfa_refund_report_outcomes';
$torn = false;
$orders = [];
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();

// The marker of every order this suite creates (its customer e-mail; LeakCensus marks the family invfx-%@invalid).
const RACE_MARKER = 'invfx-rq-';

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';

// Remove these orders and everything keyed to them: the notifications first (by the exact link to each order, and by
// the keys that name the order or its payments), then the order's rows, the orders last, so a teardown stopped midway
// never leaves a row that cannot be found again from a marked order. $ownAddress says which of their delivery and
// invoice addresses go with them. True when every statement ran.
$purge = static function (array $orderIds, \Closure $ownAddress) use (&$db, &$p, $outcomeTable): bool {
    $failed = false;
    $guarded = static function (callable $statement) use (&$failed): void {
        try {
            $statement();
        } catch (\Throwable $e) {
            $failed = true;
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };

    $owned = array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0)));

    if ($owned === []) {
        return true;
    }

    $list = implode(',', $owned);
    $present = array_flip(array_map('strtolower', $db->getTableList()));
    $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
        "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list})
         UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
    )->loadColumn() ?: []), static fn (int $id): bool => $id > 0 && $ownAddress($id)));
    // The payments of these orders, read before their rows go (their notifications are keyed by payment id).
    $payKeys = $db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order IN ({$list})")->loadColumn() ?: [];

    $guarded(static fn () => \OrderNotifications::forget(db: $db, orderIds: $owned));
    $keys = implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $owned));
    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$keys})")->execute());
    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE 'payments.refund.unreconciled.%' AND dedup_key IN ('" . implode("','", array_map(static fn ($id): string => 'payments.refund.unreconciled.' . (int) $id, $payKeys ?: [0])) . "')")->execute());

    foreach ($payKeys ?: [] as $payKey) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $db->quote('payments.refund.beyond.' . (int) $payKey . '.%'))->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $db->quote('payments.unbooked.' . (int) $payKey . '.%'))->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('payments.chargeback.' . (int) $payKey))->execute());
    }

    $guarded(static fn () => $db->setQuery("DELETE FROM `{$outcomeTable}` WHERE id_order IN ({$list})")->execute());

    // The order's own rows; the tables an older or newer schema lacks are skipped (the provenance of an order line
    // also goes with its line, by its foreign key).
    foreach (['alfa_order_shipment_items', 'alfa_order_item_fields', 'alfa_order_items', 'alfa_order_disputes', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule', 'alfa_order_contributions', 'alfa_order_downloads', 'alfa_payments_standard_logs'] as $t) {
        if (isset($present[strtolower($p . $t)])) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$t}` WHERE id_order IN ({$list})")->execute());
        }
    }

    if (isset($present[strtolower($p . 'alfa_inventory_line_provenance')])) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_line_provenance` WHERE order_id IN ({$list})")->execute());
    }

    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})")->execute());
    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id_order IN ({$list})")->execute());
    // The work the orders' writes owed after their commit, kept as tasks about each order.
    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->execute());

    if ($addresses !== []) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute());
    }

    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute());

    return !$failed;
};

// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

// This run's own: the orders it made, the addresses made since it started, then its product (after the orders that
// named it) and the delayed runs its writes owed.
$teardown = static function () use (&$db, &$orders, &$userInfoMark, &$torn, $purge, $since): void {
    if ($torn) {
        return;
    }

    $torn = $purge($orders, static fn (int $id): bool => $id > $userInfoMark);

    try {
        OwnProduct::cleanup(db: $db);
    } catch (\Throwable $e) {
        $torn = false;
        echo '  note the run\'s product could not be removed: ', $e->getMessage(), "\n";
    }

    DelayedRuns::withdraw(db: $db, since: $since);
};

register_shutdown_function($teardown);

// A run stopped by SIGTERM (run-gates' time limit) or SIGINT tears down too, where pcntl is available: its workers are
// stopped first (their connections close: their transactions roll back, the order and the activity log are free), its
// own open transaction is rolled back, then the teardown runs and the run ends with 128 + the signal. The workers are
// separate processes (proc_open()), never forks of this one.
$workers = null;

if (\function_exists('pcntl_async_signals') && \function_exists('pcntl_signal')) {
    pcntl_async_signals(true);

    foreach ([\SIGTERM, \SIGINT] as $signal) {
        pcntl_signal($signal, static function (int $signo) use (&$workers, &$db, $teardown): void {
            pcntl_signal(\SIGTERM, \SIG_IGN);
            pcntl_signal(\SIGINT, \SIG_IGN);
            echo "\n  note stopped by signal {$signo}: the workers are stopped and this run's fixtures removed\n";

            foreach (\is_array($workers) ? $workers : [] as $w) {
                if (\is_array($w)) {
                    @proc_terminate($w['proc']);
                    @fclose($w['pipes'][0]);
                    @fclose($w['pipes'][1]);
                    @proc_close($w['proc']);
                }
            }

            $workers = null;

            try {
                if (TransactionState::isOpen($db)) {
                    $db->transactionRollback();
                }
            } catch (\Throwable) {
                try {
                    $db->setQuery('ROLLBACK')->execute();
                } catch (\Throwable) {
                    // The connection ends with the process; the server rolls back.
                }
            }

            $teardown();

            exit(128 + $signo);
        });
    }
}

// What an earlier run of this suite left when it was stopped without its teardown (SIGKILL, a host restart): every
// order of this suite's marker and what hangs off it, removed before this run counts anything (an address only when
// no other order uses it).
$leftOrders = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_orders` WHERE customer_email LIKE " . $db->quote(RACE_MARKER . '%@invalid'))->loadColumn() ?: []);

if ($leftOrders !== []) {
    $usedElsewhere = array_flip(array_map('intval', $db->setQuery(
        "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id NOT IN (" . implode(',', $leftOrders) . ")
         UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id NOT IN (" . implode(',', $leftOrders) . ')',
    )->loadColumn() ?: []));
    $swept = $purge($leftOrders, static fn (int $id): bool => !isset($usedElsewhere[$id]));
    echo '  note  swept ', \count($leftOrders), ' orders of marker ', RACE_MARKER, '...@invalid an earlier stopped run left', $swept ? '' : ' (a statement failed)', "\n";
}

// The tables the run writes, read row by row (harness ShopChanges): a row another person adds or removes while the run
// runs is an ENV line, a row of the run's left behind a failure.
$changes = ShopChanges::start(['alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_activity_log', 'alfa_user_info', 'alfa_documents', 'alfa_notifications', 'alfa_refund_report_outcomes'], rows: true);

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'pwq' . $run) : 0;

$makeOrder = static function (string $tag, float $price, ?Currency $currency = null) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => 0,
        'customer_is_guest' => 1,
        'customer_name' => 'Refund Start ' . $tag,
        'customer_email' => RACE_MARKER . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) ($currency ?? $shopCurrency)->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'provider-word-race-quick-suite',
        'deduct_stock' => false,
        'lines' => [['id_item' => $itemId, 'quantity' => 1, 'total_price_tax_excl' => $price, 'total_price_tax_incl' => $price]],
    ]);
    $orders[] = (int) $made->orderId;
    // A provider word inside a caller's transaction is refused; the sequential replay runs the words inside a
    // transaction this process rolls back, so the run's own orders stand where core's locked staff verb stands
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
    echo "\nprovider-word-race-quick: {$pass} passed, {$fail} failed\n";

    exit(1);
}

// The stub gateway is installed and enabled for this process and its workers only: Alfa boots a payment plugin only
// when Joomla lists it as enabled, and names why from its #__extensions row. The row is in this process's copy of
// #__extensions (harness/ProcessSeam.php), which each worker adopts; the shop's table is never written. Joomla's
// plugin list and the payment policy's memo are read again from the copy.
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
    'K5 reservation keeping a word the books refused (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        // 95.00 charged back meanwhile (a dispute of the payment lost): 5.00 of room; the provider settles the 30.00.
        $stub->disputeLost($pay, 'cb-' . $t, $money('95.00'));
        $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false, 'holdApart' => true,
            'collect' => static fn () => $stub->disputeWon($pay, 'cb-' . $t)];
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
    'K6a books-refused gateway_moved row (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $stub->disputeLost($pay, 'cb-' . $t, $money('50.00'));
        $kept = $stub->moved($pay, $money('60.00'), ['gateway_moved' => true, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => 'p-' . $t, 'figure' => '60.00', 'kind' => 'settled', 'key' => null, 'keyed' => false, 'bare' => false, 'holdApart' => true,
            'collect' => static fn () => $stub->disputeWon($pay, 'cb-' . $t)];
    },
    'K6b books-refused gateway_moved row (bare)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $stub->disputeLost($pay, 'cb-' . $t, $money('50.00'));
        $kept = $stub->moved($pay, $money('60.00'), ['gateway_moved' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '60.00', 'kind' => 'settled', 'key' => null, 'keyed' => false, 'bare' => true, 'figureNamed' => true, 'holdApart' => true,
            'collect' => static fn () => $stub->disputeWon($pay, 'cb-' . $t)];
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
    'K9a beyondDecision row (no id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::releaseRefund(reservationId: (int) $r['reservation'], reason: 'p262: the provider declined it', options: ['plugin' => 'p262stub']);
        $stub->disputeLost($pay, 'cb-' . $t, $money('95.00'));
        $kept = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'request_key' => $key]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => null, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'keyedOne' => true, 'holdApart' => true,
            'collect' => static fn () => $stub->disputeWon($pay, 'cb-' . $t)];
    },
    'K9b beyondDecision row (id)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $key = (string) PaymentLedger::refundReservation((int) $r['reservation'])['key'];
        PaymentLedger::releaseRefund(reservationId: (int) $r['reservation'], reason: 'p262: the provider declined it', options: ['plugin' => 'p262stub']);
        $stub->disputeLost($pay, 'cb-' . $t, $money('95.00'));
        $kept = $stub->moved($pay, $money('30.00'), ['gateway_moved' => true, 'request_key' => $key, 'transaction_id' => 'p-' . $t]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $kept['refund_id'], 'id' => 'p-' . $t, 'figure' => '30.00', 'kind' => 'settled', 'key' => $key, 'keyed' => true, 'bare' => false,
            'holdApart' => true,
            'collect' => static fn () => $stub->disputeWon($pay, 'cb-' . $t)];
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
// Five states, each unordered pair once, and the named races (round 8d: the quick harness the mutants run).
const RACE_STATES = ['K1b', 'K5 ', 'P1 ', 'P2 ', 'P3 '];
const RACE_PAIRS = 'half';
const RACE_MIN_ROUNDS = 286;

// Round 8d: the states a provider word meets that are not kept yet, beside the matrix's kept ones.
$states += [
    'P0 plain reservation (payment collected)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => null, 'figure' => '30.00', 'key' => (string) $r['key']];
    },
    'P1 reservation, payment cancelled (a first word keeps it)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => null, 'figure' => '30.00', 'key' => (string) $r['key']];
    },
    'P2 kept 30 under P, collected, dismissed by staff' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'cancelled']);
        $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t, ['final' => true]);
        PaymentLedger::update($pay, ['id_order' => $order, 'transaction_status' => 'completed']);
        PaymentLedger::dismissReportedRefund($pay, PaymentLedger::REPORT_RESERVATION_PREFIX . (int) $r['reservation'], 'p262 race: the provider says it was not refunded');

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'key' => (string) $r['key']];
    },
    'P3 reservation settled under P (booked)' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $stub->settle((int) $r['reservation'], $money('30.00'), 'p-' . $t, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => 'p-' . $t, 'figure' => '30.00', 'key' => (string) $r['key']];
    },
    'P4 reservation booked with no id' => static function (string $t) use ($makeOrder, $payStub, $stub, $money): array {
        $order = $makeOrder($t, 100.0);
        $pay = $payStub($order, $t, 100.0);
        $r = $stub->reserve($pay, $money('30.00'));
        $stub->settle((int) $r['reservation'], $money('30.00'), null, ['final' => true]);

        return ['order' => $order, 'pay' => $pay, 'row' => (int) $r['reservation'], 'id' => null, 'figure' => '30.00', 'key' => (string) $r['key']];
    },
];

// The words every pair is drawn from: each public entry that processes a provider word, with the state's own identity, a
// new id at the kept figure, another figure, and staff's Record of the row's report.
$wordsOf = static function (array $s, string $t): array {
    $f = $s['figure'];
    $below = number_format((float) $f - 2.0, 2, '.', '');
    $own = $s['id'];
    $base = ['row' => $s['row'], 'payment' => $s['pay'], 'key' => null, 'final' => true, 'provider' => null, 'amount' => $f];

    return [
        'settle own' => ['entry' => 'settle', 'provider' => $own] + $base,
        'settle own below' => ['entry' => 'settle', 'provider' => $own, 'amount' => $below] + $base,
        'settle new id' => ['entry' => 'settle', 'provider' => 'q-' . $t] + $base,
        'hold other new id' => ['entry' => 'hold', 'provider' => 'r-' . $t] + $base,
        'hold own' => ['entry' => 'hold', 'provider' => $own] + $base,
        'moved reference' => ['entry' => 'moved', 'provider' => $own ?? 'q-' . $t] + $base,
        'moved request key below' => ['entry' => 'moved', 'key' => $s['key'] ?? 'fresh-' . $t, 'amount' => $below] + $base,
        'moved bare' => ['entry' => 'moved'] + $base,
        'release own' => ['entry' => 'release', 'provider' => $own, 'amount' => null] + $base,
        'record' => ['entry' => 'record', 'amount' => null] + $base,
    ];
};
// The word delivered in this process, exactly as the worker delivers it.
$apply = static function (array $w) use ($money): array {
    $plugin = ['plugin' => 'p262stub'];

    return match ($w['entry']) {
        'settle' => PaymentLedger::settleRefund(reservationId: $w['row'], amount: $money((string) $w['amount']), providerRefundId: $w['provider'], options: ['final' => (bool) $w['final']] + $plugin),
        'hold' => PaymentLedger::holdRefund(reservationId: $w['row'], providerRefundId: $w['provider'], amount: $w['amount'] === null ? null : $money((string) $w['amount']), options: $plugin),
        'release' => PaymentLedger::releaseRefund(reservationId: $w['row'], reason: 'p262 race: the provider reports it failed', options: $plugin + ($w['provider'] !== null ? ['provider_refund_id' => $w['provider']] : [])),
        'moved' => PaymentLedger::refundPayment($w['payment'], $money((string) $w['amount']), ['gateway_moved' => true] + $plugin + array_filter(['transaction_id' => $w['provider'], 'request_key' => $w['key']], static fn ($v): bool => $v !== null)),
        'record' => PaymentLedger::recordReportedRefund($w['payment'], PaymentLedger::REPORT_RESERVATION_PREFIX . $w['row']),
    };
};
// Everything a round can change, with the run's own names (the tag, the request key, the payment) written as symbols, so
// the race and its sequential replay on fresh fixtures compare byte for byte: the payment's refund rows (by position),
// the core's reports with every word, the kept outcomes, the timeline marks per row, the books, the payment's status, the
// block, and the answers (refund_id as the position of the row it names).
$snap = static function (array $s, array $answers, string $tag) use ($db, $p): array {
    $pay = (int) $s['pay'];
    $rows = $db->setQuery("SELECT id, amount, transaction_status, transaction_id FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay} AND payment_type = 'refund' ORDER BY id")->loadAssocList() ?: [];
    $at = [];

    foreach ($rows as $i => $row) {
        $at[(int) $row['id']] = $i + 1;
    }

    $key = (string) ($s['key'] ?? '');
    $norm = static function (?string $text) use ($tag, $key, $pay): ?string {
        if ($text === null) {
            return null;
        }

        $text = str_replace($tag, 'T', $text);
        $text = $key !== '' ? str_replace($key, 'K', $text) : $text;
        // A request key the state does not name (K11: the reservation another plugin holds) is the fixture's own
        // random key, different on every build: it is written as one symbol too.
        $text = (string) preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/', 'U', $text);

        return str_replace('bare-' . $pay . ':', 'bare-PAY:', $text);
    };
    $report = static function (string $reportId) use ($at, $norm): string {
        return str_starts_with($reportId, PaymentLedger::REPORT_RESERVATION_PREFIX) && isset($at[(int) substr($reportId, \strlen(PaymentLedger::REPORT_RESERVATION_PREFIX))])
            ? 'R' . $at[(int) substr($reportId, \strlen(PaymentLedger::REPORT_RESERVATION_PREFIX))]
            : (string) $norm($reportId);
    };
    $events = [];

    foreach ($db->setQuery("SELECT entity_id, event, COUNT(*) AS c FROM `{$p}alfa_order_activity_log` WHERE id_order = " . (int) $s['order'] . " AND event IN ('payment.refund_unreconciled', 'payment.refund_word_added', 'payment.refund_identified') GROUP BY entity_id, event ORDER BY entity_id, event")->loadAssocList() ?: [] as $e) {
        $events[] = [($at[(int) $e['entity_id']] ?? 'x'), (string) $e['event'], (int) $e['c']];
    }

    return [
        'rows' => array_map(static fn (array $r): array => [(string) $r['amount'], (string) $r['transaction_status'], $norm($r['transaction_id'])], $rows),
        'reports' => array_map(static fn (array $r): array => [
            $report((string) $r['reportId']), $norm($r['id']), $r['amount']?->getMinorUnits(), (string) $r['status'],
            array_map(static fn (array $w): array => [$w['kind'], $norm($w['id']), $w['amount']], (array) ($r['words'] ?? [])),
        ], PaymentLedger::unbookedProviderRefundsOfPayment($pay)['refunds']),
        'outcomes' => array_map(static fn (array $o): array => [$report((string) $o['report_id']), (string) $o['outcome'], $norm($o['provider_refund_id'])], $db->setQuery("SELECT report_id, outcome, provider_refund_id FROM `{$p}alfa_refund_report_outcomes` WHERE id_payment = {$pay} ORDER BY id")->loadAssocList() ?: []),
        'events' => $events,
        'books' => (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$pay} AND payment_type = 'refund' AND transaction_status IN ('refunded', 'completed')")->loadResult(),
        'payment' => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$pay}")->loadResult(),
        'block' => PaymentLedger::refundStartRefusal(orderId: (int) $s['order']) !== null,
        'answers' => array_map(static fn (array $a): array => [(string) $a['outcome'], (int) ($a['refund_id'] ?? 0) > 0 ? ($at[(int) $a['refund_id']] ?? 'x') : 0], $answers),
    ];
};
// The invariants a round must keep, read from its final state: the refund_id contract for the word processed last (an
// UNRECONCILED answer names a row that is kept, listed and blocking), every provider refund on at most one live row, the
// payment refunded exactly when its settled refunds cover it (the owner's invariant), and nothing booked over a staff
// resolution (a refund staff dismissed or reconciled is booked only by staff's own Record).
$invariants = static function (array $snap, array $last, bool $recordWord): array {
    $broken = [];

    if ($last[0] === PaymentLedger::OUTCOME_UNRECONCILED && $last[1] !== 0) {
        $row = $snap['rows'][$last[1] - 1] ?? null;
        $listed = array_filter($snap['reports'], static fn (array $r): bool => $r[0] === 'R' . $last[1]) !== [];

        if ($row === null || !\in_array($row[1], ['pending', 'authorized'], true) || !$listed || !$snap['block']) {
            $broken[] = 'refund_id contract: UNRECONCILED names row ' . $last[1] . ' that is not kept, listed and blocking';
        }
    }

    $live = [];

    foreach ($snap['rows'] as $row) {
        if (!\in_array($row[1], ['failed', 'cancelled'], true) && $row[2] !== null && !str_starts_with($row[2], 'request:') && !str_starts_with($row[2], 'beyond:')) {
            $live[$row[2]] = ($live[$row[2]] ?? 0) + 1;
        }
    }

    foreach ($live as $id => $count) {
        if ($count > 1) {
            $broken[] = 'provider refund ' . $id . ' on ' . $count . ' live rows';
        }
    }

    if ($snap['payment'] === 'refunded' && (float) $snap['books'] < 100.0 || $snap['payment'] === 'completed' && (float) $snap['books'] >= 100.0) {
        $broken[] = 'the payment is ' . $snap['payment'] . ' with ' . $snap['books'] . ' settled';
    }

    foreach ($snap['outcomes'] as $o) {
        if (\in_array($o[1], ['dismissed', 'reconciled'], true) && $o[2] !== null && !$recordWord) {
            foreach ($snap['rows'] as $row) {
                if ($row[2] === $o[2] && $row[1] === 'refunded') {
                    $broken[] = 'provider refund ' . $o[2] . ' booked over a staff resolution';
                }
            }
        }
    }

    return $broken;
};

$workerFile = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProviderWordWorker.php';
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
// The database's names in a worker's words are never printed.
$hidden = array_values(array_filter([(string) $app->get('user'), (string) $app->get('db'), (string) $app->get('host')], static fn (string $name): bool => $name !== ''));
// A worker that does not start is closed at once and answers why: its own words when it could say them (its ready line
// carries the error), else what the wait saw, with the binary and how the process ended.
$spawn = static function () use ($workerFile, $read, $hidden): array|string {
    $log = (string) ini_get('error_log');
    $proc = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . ($log !== '' ? $log : '/dev/null'), $workerFile],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']],
        $pipes,
        JPATH_BASE,
    );

    if (!\is_resource($proc)) {
        return 'proc_open did not start ' . PHP_BINARY;
    }

    $w = ['proc' => $proc, 'pipes' => $pipes];
    $said = $read($w);

    if (($said['ready'] ?? false) === true) {
        return $w;
    }

    $status = proc_get_status($proc);
    @fclose($pipes[0]);
    @fclose($pipes[1]);

    if ($status['running']) {
        proc_terminate($proc);
    }

    proc_close($proc);
    $why = str_replace($hidden, '[hidden]', (string) ($said['error'] ?? 'no ready line'));

    return $why . ' (' . PHP_BINARY . ', ' . ($status['running'] ? 'still running, stopped' : 'ended with ' . $status['exitcode']) . ')';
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
$started = [$spawn(), $spawn(), $spawn()];
$notStarted = array_values(array_filter($started, '\is_string'));
$check('[RW0] the lock holder and the two delivering workers start (three processes, three connections): why any did not', $notStarted, []);

if ($notStarted === []) {
    $workers = $started;
} else {
    array_map($stop, array_filter($started, '\is_array'));
}

// One round: the state built (committed), a third connection holds the order's lock, the two words queue behind it in
// a known order and are released together; then the same two words, in the order the lock served them, on a fresh
// build of the state inside a rolled-back transaction. The race must equal that replay, and keep the invariants.
$round = static function (string $stateName, callable $build, string $n1, string $n2, string $tag, ?callable $wordsFor = null, string $hold = 'holdorder') use (&$workers, $wordsOf, $apply, $snap, $invariants, $send, $read, $isolated): array {
    [$holder, $w1, $w2] = $workers;
    $wordsFor ??= $wordsOf;
    $s = $build($tag);
    $words = $wordsFor($s, $tag);
    $send($holder, ['op' => $hold, 'order' => $s['order'], 'seconds' => $hold === 'holdlog' ? 1.5 : 0.5]);
    $held = (string) ($read($holder)['phase'] ?? '');
    $at = microtime(true) + 0.05;
    $send($w1, ['op' => 'word'] + $words[$n1] + ['at' => $at]);
    $send($w2, ['op' => 'word'] + $words[$n2] + ['at' => $at + 0.15]);
    $a1 = $read($w1);
    $a2 = $read($w2);
    $read($holder);

    if ($held !== 'held' || ($a1['error'] ?? '') !== '' || ($a2['error'] ?? '') !== '') {
        return ['error' => [$held, $a1['error'] ?? '', $a2['error'] ?? '']];
    }

    // The order the lock served them is the order they queued in (the first starts 0.15 s before the second, both
    // behind the holder); finishing times say nothing (the first one's work after its commit, the payment's flip, may
    // end after the second has run). Serial means equal to the two one after the other in SOME order: the queue's order
    // is replayed first, the other one only when it differs (a slow start under load may swap the queue).
    $replayOf = static fn (array $order): array|string => $isolated(static function () use ($build, $tag, $wordsFor, $apply, $snap, $order): array {
        $tag2 = $tag . 'o';
        $s2 = $build($tag2);
        $words2 = $wordsFor($s2, $tag2);
        $answers = [];

        foreach ($order as $n) {
            $answers[] = $apply($words2[$n]);
        }

        return $snap($s2, $answers, $tag2);
    });
    $race = $snap($s, [$a1, $a2], $tag);
    $replay = $replayOf([$n1, $n2]);
    // The answer of the word processed last (the refund_id contract is read for it from the final state).
    $last = $race['answers'][1];

    if ($race !== $replay && $n1 !== $n2) {
        // The other order: its answers are put back in delivery order to compare.
        $other = $replayOf([$n2, $n1]);

        if (\is_array($other)) {
            $other['answers'] = array_reverse($other['answers']);

            if ($race === $other) {
                $replay = $other;
                $last = $race['answers'][0];
            }
        }
    }

    $broken = $invariants($race, $last, $n1 === 'record' || $n2 === 'record');

    return $race === $replay && $broken === [] ? [] : ['order' => [$n1, $n2], 'race' => $race, 'replay' => $replay, 'broken' => $broken];
};

echo "\n[RW] every pair of provider words, together, on every kept state and on the states a word meets before it is kept (round 8d)\n";

$rounds = 0;
$failedRounds = 0;
$names = array_keys($wordsOf(['figure' => '30.00', 'id' => null, 'row' => 0, 'pay' => 0, 'key' => null], 'x'));

if ($workers !== null) {
    foreach ($states as $stateName => $build) {
        if (RACE_STATES !== [] && !\in_array(substr($stateName, 0, 3), RACE_STATES, true)) {
            continue;
        }

        $bad = [];
        $here = 0;

        foreach ($names as $i => $n1) {
            foreach ($names as $j => $n2) {
                // 'both': every ordered pair (each distinct pair in both orders, the same word twice once); 'half': each
                // unordered pair once.
                if (RACE_PAIRS !== 'both' && $j < $i) {
                    continue;
                }

                $tag = 'rw' . substr(md5($stateName . $n1 . '|' . $n2), 0, 8);
                $result = $round($stateName, $build, $n1, $n2, $tag);
                $here++;
                $rounds++;

                if ($result !== []) {
                    $failedRounds++;
                    $bad[$n1 . ' || ' . $n2] = $result;
                }
            }
        }

        $check(sprintf('[RW] %s: %d rounds (%s pair of the ten words, the same word twice included): each equals the two words one after the other in the order the lock served them; the refund_id contract, one live row per provider refund, the payment refunded exactly when covered, nothing booked over a staff resolution', $stateName, $here, RACE_PAIRS === 'both' ? 'every ordered' : 'each unordered'), $bad === [] ? [] : array_slice($bad, 0, 2, true), []);
    }
}

echo "\n[RX] the section 16 races, named (REVIEW-c9 R8C-1 .. R8C-4), each against its sequential replay\n";

// A state built from a matrix state plus one more step (the payment collected again).
$collected = static fn (callable $build): callable => static function (string $t) use ($build): array {
    $s = $build($t);
    ($s['collect'])();

    return $s;
};
$word = static fn (string $entry, array $extra = []): callable => static fn (array $s, string $t): array => ['entry' => $entry, 'row' => $s['row'], 'payment' => $s['pay'], 'key' => null, 'final' => true, 'provider' => null, 'amount' => $s['figure']] + $extra;
$pairOf = static function (array $w1, array $w2): callable {
    return static function (array $s, string $t) use ($w1, $w2): array {
        $named = [];

        foreach (['a' => $w1, 'b' => $w2] as $n => [$entry, $extra]) {
            $resolved = [];

            foreach ($extra as $k => $v) {
                $resolved[$k] = \is_string($v) ? str_replace(['{T}', '{K}', '{P}'], [$t, (string) ($s['key'] ?? ''), (string) ($s['id'] ?? '')], $v) : $v;
            }

            $named[$n] = $resolved + ['entry' => $entry, 'row' => $s['row'], 'payment' => $s['pay'], 'key' => null, 'final' => true, 'provider' => null, 'amount' => $s['figure']];
        }

        return $named;
    };
};
$named = [
    'R8C-1 (race C) two ids at the kept figure through the request key, together, on the request\'s refund kept with no id' => ['K1b', null, ['moved', ['key' => '{K}', 'provider' => 'p-{T}']], ['moved', ['key' => '{K}', 'provider' => 'q-{T}']], 'holdorder'],
    'R8C-1 (race C2) settle(row, P) and hold(row, Q) at the kept figure, together' => ['K1b', null, ['settle', ['provider' => 'p-{T}']], ['hold', ['provider' => 'q-{T}']], 'holdorder'],
    'R8C-1 (race E) the same id through the request key twice at once' => ['K1b', null, ['moved', ['key' => '{K}', 'provider' => 'p-{T}']], ['moved', ['key' => '{K}', 'provider' => 'p-{T}']], 'holdorder'],
    'R8C-2 (race B) two ids on a reservation not kept yet (the payment cancelled): settle P 30 and settle Q 25' => ['P1 ', null, ['settle', ['provider' => 'p-{T}']], ['settle', ['provider' => 'q-{T}', 'amount' => '25.00']], 'holdorder'],
    'R8C-2 (race A) a settle and the provider\'s failure of the same id, the settle first' => ['P1 ', null, ['settle', ['provider' => 'p-{T}']], ['release', ['provider' => 'p-{T}', 'amount' => null]], 'holdorder'],
    'R8C-2 (race A) a settle and the provider\'s failure of the same id, the failure first' => ['P1 ', null, ['release', ['provider' => 'p-{T}', 'amount' => null]], ['settle', ['provider' => 'p-{T}']], 'holdorder'],
    'R8C-3 (race RecRel) staff Record and the provider\'s failure of the kept refund' => ['K1a', 'collected', ['record', ['amount' => null]], ['release', ['provider' => '{P}', 'amount' => null]], 'holdorder'],
    'R8C-3 (race D4) the retry of the kept word and the provider\'s failure of it' => ['K1a', 'collected', ['settle', ['provider' => '{P}']], ['release', ['provider' => '{P}', 'amount' => null]], 'holdorder'],
    'R8C-4 (race F) a refund staff dismissed, back twice at once by reference, while the activity log is held' => ['P2 ', null, ['moved', ['provider' => '{P}']], ['moved', ['provider' => '{P}']], 'holdlog'],
    'R8C-4 (race G) RB-8: hold Q and settle Q naming a settled reservation, while the activity log is held' => ['P3 ', null, ['hold', ['provider' => 'q-{T}', 'amount' => '20.00']], ['settle', ['provider' => 'q-{T}', 'amount' => '20.00']], 'holdlog'],
    'N8C-1 (round 8d) the id given late for a refund booked with no id: P at 30 by the settle and by the request key, together' => ['P4 ', null, ['settle', ['provider' => 'p-{T}']], ['moved', ['key' => '{K}', 'provider' => 'p-{T}']], 'holdorder'],
];
$byPrefix = static function (string $prefix) use ($states): array {
    foreach ($states as $name => $build) {
        if (str_starts_with($name, $prefix)) {
            return [$name, $build];
        }
    }

    throw new \RuntimeException('no state ' . $prefix);
};

if ($workers !== null) {
    foreach ($named as $label => [$prefix, $extra, $first, $second, $hold]) {
        [$stateName, $build] = $byPrefix($prefix);
        $build = $extra === 'collected' ? $collected($build) : $build;
        $tag = 'rx' . substr(md5($label), 0, 8);
        $result = $round($stateName, $build, 'a', 'b', $tag, $pairOf($first, $second), $hold);
        $rounds++;
        $failedRounds += $result === [] ? 0 : 1;
        $check('[RX] ' . $label . ' (' . $stateName . '): equals the two words one after the other in the order the lock served them, and keeps the invariants', $result, []);
    }
}

$check(sprintf('[RW1] non-vacuous: %d rounds ran, %d differ from the sequential replay or break an invariant', $rounds, $failedRounds), [$rounds >= RACE_MIN_ROUNDS, $failedRounds], [true, 0]);
echo '  note  rounds: ', $rounds, "\n";

if ($workers !== null) {
    array_map($stop, $workers);
    $workers = null;
}

// [X] the run left nothing.
P262StubGateway::$reported = [];
unset(ExtensionHelper::$extensions[PluginInterface::class]['p262stub:alfa-payments']);
$check('[X1] no transaction is left open', TransactionState::isOpen($db), false);
$teardown();
$check('[X2] the suite left every table it touched as it found it (no row of the run added or removed)', $changes->failures(), []);
$check('[X2] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X2] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X2] no delayed run of the shop\'s checks that the run owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[X3] no shop row changed: the stub gateway\'s #__extensions row, the run\'s method and its status were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nprovider-word-race-quick: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

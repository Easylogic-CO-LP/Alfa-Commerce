<?php

/**
 * Pending provider refunds reserve their amount in the order-wide refundable pool (2.1.0, P2-51e).
 *
 * THE RULE (owner, 14 October 2026). What may still be refunded on an order, for any new
 * refund start, is its refund ceiling less the refunds booked less the amounts its pending
 * provider refunds reserve. A refund the payment provider has accepted but not completed
 * (a pending report) whose exact amount in the order's currency is known reserves that
 * amount, once per reportId, whichever payment of the order it is on; it does not block the
 * order and it is never booked as settled. A pending report whose amount cannot be quantified
 * exactly, a settled report the books do not hold yet, and a malformed entry still hold the
 * whole-order refund block. When the provider settles a pending refund, its gateway books it
 * once under the money lock: from then on it is counted as booked and no longer as reserved,
 * never both and never neither. When the provider reports it failed or cancelled, the gateway
 * lists it no more and the amount is refundable again. The two resolutions (reconcile to an
 * existing refund, duplicate or invalid report) apply to a pending report and release its
 * reservation; a refund REQUEST this site sent ('request:' entry) is ended by its gateway only.
 *
 * Since c8 (FIXLIST 7): a pending refund's reservation also comes off what its own payment has
 * left (refundableRemainder()), so a start on that payment is held to the payment's remainder less
 * its reservations as well as to the order's pool ([RS15]); and a failed or cancelled refund
 * brought back into the books, through the payment form, the REST settle verb or the ledger's
 * update(), updateIfStatus() and builder, is decided under the order's lock exactly as create()
 * decides a new start ([RS16]). Since c9 (review B1): the bundled Standard method's Partial refund
 * books through the ledger's refund verb, so it is held to the reservations and decided again under
 * the lock as every new start ([RS17]).
 *
 * WHAT IT DRIVES. A stub gateway of this suite (never shipped, never written to disk: put into
 * Joomla's booted-extension cache under the element 'p251estub') reports refunds on its own
 * payments of fixture orders and reads the books as a real gateway does (a refund row of the
 * payment under the provider's id ends the report). Then the ledger's readers and verbs, the
 * gateway's own view (PaymentsPlugin::refundableNow() / refundStartRefusal()), the order
 * screen's offer and notice, the payment form, the REST settle verb and the credit note's
 * ceiling are asked. Two arms run a second process that holds the order's row while it books.
 *
 * Every arm that writes runs inside a transaction that is rolled back, except the two
 * concurrent arms, whose orders are this run's own. The fixture orders carry the leak census's
 * mark (invfx-...@invalid) and are removed on every exit path. They are paid with a Standard method and placed in a
 * quiet status of the run's own (harness/OwnMethods.php, harness/OwnStatuses.php, in this process's copies of their
 * tables; the children only lock an order and write its payment rows), the staff verbs act as the run's own Super User
 * (harness/OwnShop.php), and [X1] counts every table of the site on a connection of its own
 * (harness/BackgroundTables.php).
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/refund-reservation-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LockedCaller.php';

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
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
// layouts with as a storefront request, is pinned, so they render as before; a site with none stops the run.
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
$config = $app->getConfig();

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

echo "Pending provider refunds reserve their amount in the order-wide refundable pool (P2-51e)\n\n";

/**
 * A gateway of this suite's own. It reports what the suite tells it to and reads the books
 * as a real gateway does: a refund row of the payment carrying the reported id ends the
 * report. It also answers, as a gateway asks them, what may be refunded and why not.
 */
final class P251eStubGateway extends PaymentsPlugin
{
    /** @var array<int, list<array>> The provider's reports, per payment id. */
    public static array $reported = [];

    /** @var bool Report every entry, even one the books hold (a log the gateway has not updated yet). */
    public static bool $ignoreBooks = false;

    /**
     * @var array<int, string> Per payment, a reference whose row in the books (written by another
     *                         process) is the gateway's log saying the provider settled its refunds.
     */
    public static array $settleSignals = [];

    public function unbookedProviderRefunds(int $paymentId): array
    {
        $reported = self::$reported[$paymentId] ?? [];
        $signal = self::$settleSignals[$paymentId] ?? '';

        if ($signal !== '') {
            $db = \Joomla\CMS\Factory::getContainer()->get('DatabaseDriver');
            $settled = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_order_payments') . ' WHERE transaction_id = ' . $db->quote($signal))->loadResult() > 0;
            $reported = $settled ? array_map(static fn (array $r): array => ['status' => 'settled'] + $r, $reported) : $reported;
        }

        if (self::$ignoreBooks) {
            return array_values($reported);
        }

        return array_values(array_filter(
            $reported,
            static fn ($refund): bool => !\is_array($refund) || !\is_string($refund['id'] ?? null)
                || PaymentLedger::findLinkedRow(paymentId: $paymentId, type: PaymentLedger::TYPE_REFUND, reference: $refund['id']) === null,
        ));
    }

    /** What the gateway's refund handler is told is left on one payment. */
    public function gatewayRemainder(int $paymentId): Money
    {
        return $this->refundableRemainder($paymentId);
    }

    /** What the gateway's refund handler is told may still be refunded on the order. */
    public function gatewayPool(object $order): Money
    {
        return $this->refundableNow($order);
    }

    /** Why the gateway's refund handler may not start a refund on the order, or null. */
    public function gatewayRefusal(object $order): ?string
    {
        return $this->refundStartRefusal($order);
    }

    public function onGetActions($event): void
    {
        $event->add('refund', 'Refund')->mutating()->startsRefund();
        $event->add('refund_partial', 'Partial refund')->startsRefund();
    }

    public function onExecuteAction($event): void
    {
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

$attempt = static function (callable $arm) {
    try {
        return $arm();
    } catch (\Throwable $e) {
        return \get_class($e) . ': ' . $e->getMessage();
    }
};

$recordId = 'ledger_record_refund';
$typedId = 'ledger_record_refund_typed';
$reconcileId = 'ledger_reconcile_report';
$dismissId = 'ledger_dismiss_report';
$field = 'report';
$table = $p . 'alfa_refund_report_outcomes';
$hasTable = (string) $db->setQuery("SHOW TABLES LIKE '{$table}'")->loadResult() !== '';

// The refusal of the block, agreed with the payments session (P2-51c wording).
$agreed = 'the payment provider has reported refunds of payment #%1$d that the books do not hold, each listed with its amount and the time it was reported: %2$s. No new refund is sent until each one is recorded with Record this refund on this payment, or resolved there as reconciled to an existing refund or as a duplicate or invalid report';
$listOf = static fn (array $refunds): string => implode('; ', array_map(static fn (array $r): string => ($r['id'] ?? '[' . $r['reportId'] . ']') . ' (' . ($r['amount']?->format() ?? $r['providerAmount'] . ' ' . $r['providerCurrency']) . ', ' . $r['reportedOn'] . ')', $refunds));
$refOf = static fn (array $r): string => $r['id'] ?? Text::sprintf('COM_ALFA_REPORT_NO_ID', $r['reportId']);
$refusalOf = static fn (int $orderId): ?string => PaymentLedger::refundStartRefusal(orderId: $orderId);
$minor = static fn (Money $money): int => $money->getMinorUnits();
$poolOf = static fn (int $orderId): int => PaymentLedger::refundableNow(orderId: $orderId)->getMinorUnits();

// What the ledger says when a start is beyond what the reservations leave.
$itemOf = static fn (int $paymentId, array $r): string => Text::sprintf('COM_ALFA_REFUND_RESERVATION_ITEM', $paymentId, $refOf($r), $r['amount']->format(), $r['reportedOn']);
$overReserved = static fn (Money $requested, int $orderId, Money $left, Money $reserved, array $items): string => Text::sprintf(
    'COM_ALFA_REFUND_RESERVED_REFUSAL',
    $requested->format(),
    $orderId,
    $left->format(),
    $reserved->format(),
    implode('; ', $items),
);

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
$quietStatus = OwnStatuses::make($db, 'refund-reservation quiet');
// The run's own Standard method that maps no order status, in this process's copies of the method tables (OwnMethods),
// before the first fixture; the shipping method engage() asks for is never used.
[$methodId] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'refund-reservation payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'refund-reservation carrier', 'params' => []],
);
// The staff verbs (edit, resolve a refund) act as the run's own Super User, never as a person of the shop.
$superId = OwnShop::superUser($db, 'refund-reservation');

$standardLogTable = (string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult();

// Teardown, registered before the first fixture row.
$torn = false;
$orders = [];
$memberMade = 0;
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use (&$db, &$p, &$orders, &$memberMade, &$userInfoMark, &$standardLogTable, &$torn, $hasTable, $table, $since): void {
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

        // The work the orders' changes owed after their commit, in any state, goes with the orders.
        $guarded(static fn () => OrderTasks::remove(db: $db, orderIds: $owned));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute());
    }

    // The run's product, after the orders that named it: its rows, its stock ledger and its location, by their ids.
    $guarded(static fn () => OwnProduct::cleanup(db: $db));

    if ($addresses !== []) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute());
    }

    // The credit customer is this run's alone: its credit rows and addresses go by its id, then its group link and the
    // user.
    if ($memberMade > 0) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id_user = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}users` WHERE id = {$memberMade}")->execute());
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

// The credit customer: a registered user of this run alone, with no password.
$member = (object) [
    'name' => 'Refund Reservation Probe', 'username' => 'alfa.refundreserve.' . $run,
    'email' => 'invfx-rs-' . $run . '@invalid', 'password' => '', 'block' => 0, 'sendEmail' => 0,
    'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
];
$db->insertObject('#__users', $member, 'id');
$memberMade = (int) ($member->id ?? 0);
$db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$memberMade}, 2)")->execute();

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rres' . bin2hex(random_bytes(4))) : 0;

$makeOrder = static function (string $tag, float $price, int $userId = 0, ?Currency $currency = null) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => $userId,
        'customer_is_guest' => $userId > 0 ? 0 : 1,
        'customer_name' => 'Refund Reservation ' . $tag,
        'customer_email' => 'invfx-rs-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) ($currency ?? $shopCurrency)->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'refund-reservation-suite',
        'deduct_stock' => false,
        'lines' => [[
            'id_item' => $itemId,
            'quantity' => 1,
            'total_price_tax_excl' => $price,
            'total_price_tax_incl' => $price,
        ]],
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
    'payment_method' => 'Refund reservation ' . $tag,
    'transaction_id' => 'RS-' . $run . '-' . $tag,
]);

// A payment of the stub gateway: a completed payment whose recorded method element is the
// stub's, so the core boots the stub for it, as it boots any gateway.
$payStub = static function (int $orderId, string $tag, float $amount) use ($db, $p, $payStandard): int {
    $id = $payStandard($orderId, $tag, $amount);
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET payment_method_type = 'p251estub', payment_method = 'P2-51e stub gateway' WHERE id = {$id}")->execute();

    return $id;
};

$ready = $itemId > 0 && $quietStatus > 0 && $methodId > 0 && $superId > 0 && $memberMade > 0;

if (!$ready) {
    $check('[RS0] fixtures: this install can host the suite', ['item' => $itemId, 'quiet' => $quietStatus, 'standard' => $methodId, 'super' => $superId, 'member' => $memberMade], 'every value positive');
    $teardown();
    echo "\nrefund-reservation: {$pass} passed, {$fail} failed\n";

    exit(1);
}

$money = static fn (string $amount): Money => Money::of($amount, $shopCurrency);
$code = $shopCurrency->getCode();
$foreignCode = $code === 'USD' ? 'GBP' : 'USD';

// A refund booked earlier on a payment of the stub (the provider moved it; the gateway booked it).
$bookEarlier = static fn (int $paymentId, string $amount, string $tag): int => (int) (PaymentLedger::refundPayment(
    $paymentId,
    $money($amount),
    ['gateway_moved' => true, 'transaction_id' => 're_rs' . $run . '_' . $tag, 'reason' => 'refund-reservation-suite: booked earlier'],
)['refund_id'] ?? 0);

// O1, the owner's first example: a refund ceiling of 100.00, 30.00 settled.
$order1 = $makeOrder('O1', 100.0);
$pay1 = $payStub($order1, 'G1', 100.0);
$settled1 = $bookEarlier($pay1, '30.00', 'S1');

// O2, the owner's second example: payment A 60.00 (the stub's), payment B 40.00 (Standard).
$order2 = $makeOrder('O2', 100.0);
$payA = $payStub($order2, 'GA', 60.0);
$payB = $payStandard($order2, 'SB', 40.0);

// O3: 80.00 of 100.00 already refunded (what a pending refund then reserves is all that is left).
$order3 = $makeOrder('O3', 100.0);
$pay3 = $payStub($order3, 'G3', 100.0);
$settled3 = $bookEarlier($pay3, '80.00', 'S3');

// O4 and O5: the concurrent arms, each on an order of its own (100.00, 30.00 settled).
$order4 = $makeOrder('O4', 100.0);
$pay4 = $payStub($order4, 'G4', 100.0);
$settled4 = $bookEarlier($pay4, '30.00', 'S4');
$order5 = $makeOrder('O5', 100.0);
$pay5 = $payStub($order5, 'G5', 100.0);
$settled5 = $bookEarlier($pay5, '30.00', 'S5');

// O6 and O7: two more concurrent arms (the provider settles meanwhile; a refund typed by staff).
$order6 = $makeOrder('O6', 100.0);
$pay6 = $payStub($order6, 'G6', 100.0);
$settled6 = $bookEarlier($pay6, '30.00', 'S6');
$order7 = $makeOrder('O7', 100.0);
$pay7 = $payStub($order7, 'G7', 100.0);
$settled7 = $bookEarlier($pay7, '30.00', 'S7');

// OM: the credit customer's order (100.00 paid through the stub).
$orderM = $makeOrder('OM', 100.0, $memberMade);
$payM = $payStub($orderM, 'GM', 100.0);

// O8 and O9 (c8, C1): one payment of 100.00 through the stub, nothing refunded; payment A 60.00 (the
// stub's) and payment B 40.00 (Standard). OJ and OK: one payment through the stub in JPY (no decimals)
// and in KWD (three decimals).
$order8 = $makeOrder('O8', 100.0);
$pay8 = $payStub($order8, 'G8', 100.0);
$order9 = $makeOrder('O9', 100.0);
$pay9A = $payStub($order9, 'G9A', 60.0);
$pay9B = $payStandard($order9, 'S9B', 40.0);
$jpy = Currency::loadByCode('JPY');
$kwd = Currency::loadByCode('KWD');
$orderJ = $jpy !== null ? $makeOrder('OJ', 1000.0, 0, $jpy) : 0;
$payJ = $orderJ > 0 ? $payStub($orderJ, 'GJ', 1000.0) : 0;
$orderK = $kwd !== null ? $makeOrder('OK', 10.0, 0, $kwd) : 0;
$payK = $orderK > 0 ? $payStub($orderK, 'GK', 10.0) : 0;

// O10 (c8, C2): 100.00 through the stub, 30.00 refunded earlier; its failed refunds are made by the
// arms that roll back. O11 and O12: the same for the two concurrent revivals, each with a refund of
// 50.00 of the payment that failed (this run's own rows, committed).
$order10 = $makeOrder('O10', 100.0);
$pay10 = $payStub($order10, 'G10', 100.0);
$settled10 = $bookEarlier($pay10, '30.00', 'S10');
$failedLinked = static fn (int $orderId, int $paymentId, string $amount): int => (int) PaymentLedger::create([
    'id_order' => $orderId,
    'payment_type' => 'refund',
    'transaction_status' => 'failed',
    'amount' => $amount,
    'id_refunded_payment' => $paymentId,
    'id_payment_method' => $methodId,
    'refund_reason' => 'refund-reservation-suite: a refund of the payment that failed',
]);
$order11 = $makeOrder('O11', 100.0);
$pay11 = $payStub($order11, 'G11', 100.0);
$settled11 = $bookEarlier($pay11, '30.00', 'S11');
$failed11 = $failedLinked($order11, $pay11, '50.00');
$order12 = $makeOrder('O12', 100.0);
$pay12 = $payStub($order12, 'G12', 100.0);
$settled12 = $bookEarlier($pay12, '30.00', 'S12');
$failed12 = $failedLinked($order12, $pay12, '50.00');

// O17 (c9, review B1): payment A 60.00 (Standard), payment B 40.00 (the stub's).
$order17 = $makeOrder('O17', 100.0);
$pay17A = $payStandard($order17, 'S17A', 60.0);
$pay17B = $payStub($order17, 'G17B', 40.0);

// The stub gateway is installed and enabled for this process only: Alfa boots a payment plugin only when Joomla lists
// it as enabled, and names why from its #__extensions row. The row is in this process's copy of #__extensions
// (harness/ProcessSeam.php); the shop's table is never written. Joomla's plugin list and the payment policy's memo are
// read again from the copy.
ProcessSeam::engage($db, 'extensions');
ProcessSeam::insert('extensions', [
    'package_id' => 0, 'name' => 'p251estub', 'type' => 'plugin', 'element' => 'p251estub', 'folder' => 'alfa-payments',
    'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
    'manifest_cache' => json_encode(['name' => 'p251estub', 'type' => 'plugin', 'version' => '1.0.0']),
    'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
]);
(new \ReflectionProperty(\Joomla\CMS\Plugin\PluginHelper::class, 'plugins'))->setValue(null, null);
\Alfa\Component\Alfa\Administrator\Service\Cart\OperatorPaymentPolicy::forget();

$stub = new P251eStubGateway(['name' => 'p251estub', 'type' => 'alfa-payments', 'params' => '{}']);
$stub->setApplication($app);
ExtensionHelper::$extensions[PluginInterface::class]['p251estub:alfa-payments'] = $stub;

$status = static fn (int $id): string => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$orderRefunds = static fn (int $orderId): array => array_map(
    static fn (array $r): array => [$r['amount'], $r['transaction_status']],
    $db->setQuery("SELECT amount, transaction_status FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund' ORDER BY id")->loadAssocList() ?: [],
);
$outcomes = static fn (int $paymentId): array => $hasTable ? ($db->setQuery(
    "SELECT report_id, outcome, id_refund_row, reason, id_user FROM `{$table}` WHERE id_payment = {$paymentId} ORDER BY id",
)->loadAssocList() ?: []) : [];

$entry = static fn (string $reportId, ?string $id, ?Money $amount, string $providerAmount, string $providerCurrency, string $reportedOn, string $status = 'pending'): array => [
    'reportId' => $reportId, 'id' => $id, 'amount' => $amount, 'providerAmount' => $providerAmount, 'providerCurrency' => $providerCurrency, 'reportedOn' => $reportedOn, 'status' => $status,
];
$reported = static function (array $byPayment): void {
    P251eStubGateway::$reported = $byPayment;
};

$check(
    '[RS0] non-vacuous: the fixture orders hold what the examples need; with nothing reported, O1 may refund 70.00, O2 100.00, O3 20.00 (minor units), and the core boots the stub for its element, which Joomla lists as an installed, enabled plugin',
    [
        [$status($pay1), $status($payA), $status($payB), $status($pay3), $status($payM)],
        [$poolOf($order1), $poolOf($order2), $poolOf($order3), $poolOf($order4), $poolOf($orderM)],
        [$refusalOf($order1), $refusalOf($order2)],
        $app->bootPlugin('p251estub', 'alfa-payments') === $stub,
        \Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper::get()->isAvailable(\Alfa\Component\Alfa\Administrator\Plugin\PluginId::from('alfa-payments', 'p251estub')),
        [$settled1 > 0, $settled3 > 0, $settled4 > 0, $settled5 > 0, $settled6 > 0, $settled7 > 0],
    ],
    [['completed', 'completed', 'completed', 'completed', 'completed'], [7000, 10000, 2000, 7000, 10000], [null, null], true, true, [true, true, true, true, true, true]],
);

$isolated = static function (callable $arm) use ($db) {
    $db->transactionStart(false);

    try {
        return $arm();
    } finally {
        $db->transactionRollback(false);
    }
};

$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$offer = static function (int $paymentId) use ($model, $app, $superId): array {
    $app->loadIdentity(new User($superId));

    try {
        $m = $model();
        $payment = $m->getPaymentData($paymentId);

        return ActionRegistry::getPaymentActions(payment: $payment, order: $m->getItem((int) $payment->id_order));
    } finally {
        $app->loadIdentity(new User(0));
    }
};
$ids = static fn (array $actions): array => array_map(static fn ($action): string => (string) $action->id, $actions);
$refundIds = static fn (array $actions): array => array_values(array_intersect($ids($actions), ['refund', 'refund_partial']));
$reportActions = static fn (int $paymentId): array => array_values(array_map(
    static fn ($action): string => $action->id . ':' . ($action->data[$field] ?? ''),
    array_filter($offer($paymentId), static fn ($action): bool => \in_array($action->id, [$recordId, $typedId, $reconcileId, $dismissId], true)),
));
$hydrated = static fn (int $orderId) => $model()->getItem($orderId);
$notice = static fn (int $orderId): string => trim(LayoutHelper::render('order.unbooked_refunds', ['unbooked' => PaymentLedger::unbookedProviderRefunds(orderId: $orderId), 'currency' => Currency::getDefault()], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'));
$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$start = static fn (int $paymentId, string $amount): array => PaymentLedger::refundPayment($paymentId, $money($amount), ['reason' => 'refund-reservation-suite: a new refund']);
$outcomeOf = static fn ($result): string => \is_array($result) ? (string) ($result['outcome'] ?? '?') : (string) $result;

// The report of the pending refund every arm starts from, and others.
$P1 = $entry('refund:re_rs' . $run . '_P1', 're_rs' . $run . '_P1', $money('20.00'), '20.00', $code, '2026-10-14 10:00');

// [RS1] the owner's first example.
echo "[RS1] ceiling 100.00, settled 30.00, pending 20.00: 50.00 may still be refunded\n";

$reported([$pay1 => [$P1]]);
$check(
    '[RS1] a pending report with an exact amount reserves it and does not block: no refusal, 50.00 refundable for the ledger and for the gateway\'s refund handler, Refund offered',
    [$refusalOf($order1), $poolOf($order1), $minor($stub->gatewayPool($hydrated($order1))), $stub->gatewayRefusal($hydrated($order1)), $refundIds($offer($pay1))],
    [null, 5000, 5000, null, ['refund', 'refund_partial']],
);
$R = $isolated(static fn (): array => [$outcomeOf($attempt(static fn () => $start($pay1, '50.00'))), $poolOf($order1), $orderRefunds($order1)]);
$check(
    '[RS1] a new refund of 50.00 starts and is booked; nothing is left after it',
    $R,
    ['refunded', 0, [['30.00000000', 'refunded'], ['50.00000000', 'refunded']]],
);
$R = $isolated(static fn (): array => [$attempt(static fn () => $start($pay1, '50.01')), $orderRefunds($order1)]);
$check(
    '[RS1] a new refund of 50.01 is refused, the refusal naming the pending reservation; nothing written',
    [\is_array($R[0]) ? [$R[0]['outcome'], $R[0]['reason']] : $R[0], $R[1]],
    [[PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overReserved($money('50.01'), $order1, $money('50.00'), $money('20.00'), [$itemOf($pay1, $P1)])], [['30.00000000', 'refunded']]],
);

$activity = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}")->loadResult();
$R = $isolated(static function () use ($attempt, $pay1, $order1, $activity, $status, $orderRefunds, $money): array {
    $before = $activity($order1);
    $answer = $attempt(static fn () => PaymentLedger::refundPayment($pay1, $money('70.00'), ['reason' => 'refund-reservation-suite: the whole remainder of the books']));

    return [\is_array($answer) ? [$answer['outcome'], $answer['reason']] : $answer, $status($pay1), $activity($order1) - $before, $orderRefunds($order1)];
});
$check(
    '[RS1] a refund of the books\' whole remainder of the payment (70.00) is refused before anything moves: the payment never leaves completed, no timeline entry, nothing written',
    $R,
    [[PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overReserved($money('70.00'), $order1, $money('50.00'), $money('20.00'), [$itemOf($pay1, $P1)])], 'completed', 0, [['30.00000000', 'refunded']]],
);
$R = $isolated(static function () use ($attempt, $pay1, $order1, $status, $orderRefunds, $poolOf): array {
    $answer = $attempt(static fn () => PaymentLedger::refundPayment($pay1, null, ['reason' => 'refund-reservation-suite: the remainder']));

    return [\is_array($answer) ? $answer['outcome'] : $answer, $status($pay1), $orderRefunds($order1), $poolOf($order1)];
});
$check(
    '[RS1] (c8) a refund of "the remainder" (no amount) takes what the payment has left once its reservation is kept apart: 50.00, a partial refund, so the payment stays completed; nothing left',
    $R,
    [PaymentLedger::OUTCOME_OK, 'completed', [['30.00000000', 'refunded'], ['50.00000000', 'refunded']], 0],
);

// [RS2] the owner's second example.
echo "\n[RS2] A 60.00, B 40.00, pending 20.00 on A: 80.00 may still be refunded across the order\n";

$PA = $entry('refund:re_rs' . $run . '_PA', 're_rs' . $run . '_PA', $money('20.00'), '20.00', $code, '2026-10-14 10:05');
$reported([$payA => [$PA]]);
$check(
    '[RS2] order-wide: 80.00 refundable, no refusal, Refund offered on both payments',
    [$poolOf($order2), $refusalOf($order2), $refundIds($offer($payA)), $refundIds($offer($payB))],
    [8000, null, ['refund', 'refund_partial'], ['refund', 'refund_partial']],
);
$R = $isolated(static function () use ($attempt, $start, $payA, $payB, $poolOf, $order2, $outcomeOf): array {
    $fromB = $outcomeOf($attempt(static fn () => $start($payB, '40.00')));
    $afterB = $poolOf($order2);
    $overA = $attempt(static fn () => $start($payA, '40.01'));
    $fromA = $outcomeOf($attempt(static fn () => $start($payA, '40.00')));

    return [$fromB, $afterB, \is_array($overA) ? [$overA['outcome'], $overA['reason']] : $overA, $fromA, $poolOf($order2)];
});
$check(
    '[RS2] a refund may start from either payment, but the total across the order never passes 80.00: 40.00 from B, then 40.01 from A refused (naming the reservation on A), 40.00 from A booked, nothing left',
    $R,
    ['refunded', 4000, [PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overReserved($money('40.01'), $order2, $money('40.00'), $money('20.00'), [$itemOf($payA, $PA)])], 'refunded', 0],
);

// [RS3] counted once.
echo "\n[RS3] each pending refund is counted once\n";

$P1again = ['reportedOn' => '2026-10-14 11:30'] + $P1;
$reported([$pay1 => [$P1, $P1, $P1again]]);
$html = $notice($order1);
$check(
    '[RS3] the same report repeated (a webhook delivered again, a later check) reserves its amount once: 50.00 left; the notice lists it once',
    [$poolOf($order1), $refusalOf($order1), substr_count($html, $esc($refOf($P1)))],
    [5000, null, 1],
);
$Q1 = $entry('refund:re_rs' . $run . '_Q1', 're_rs' . $run . '_Q1', $money('10.55'), '10.55', $code, '2026-10-14 10:10');
$reported([$pay1 => [$P1, $Q1]]);
$check(
    '[RS3] two pending refunds reserve their exact amounts together: 70.00 - 20.00 - 10.55 = 39.45 exactly',
    [$poolOf($order1), $refusalOf($order1)],
    [3945, null],
);

// [RS4] a pending refund whose amount cannot be quantified exactly blocks the whole order.
echo "\n[RS4] an amount that cannot be quantified exactly in the order's currency blocks\n";

$P0 = $entry('refund:re_rs' . $run . '_P0', 're_rs' . $run . '_P0', null, '21.70', $foreignCode, '2026-10-14 10:20');
$reported([$pay1 => [$P0]]);
$R = $isolated(static fn (): array => [$outcomeOf($attempt(static fn () => $start($pay1, '1.00'))), $orderRefunds($order1)]);
$check(
    '[RS4] a pending report with no exact amount holds the block: listed in the agreed refusal, Refund withheld, a start of 1.00 blocked, nothing written',
    [$refusalOf($order1), $refundIds($offer($pay1)), $R],
    [sprintf($agreed, $pay1, $listOf([$P0])), [], [PaymentLedger::OUTCOME_BLOCKED, [['30.00000000', 'refunded']]]],
);
$Pz = $entry('refund:re_rs' . $run . '_Pz', 're_rs' . $run . '_Pz', $money('0.00'), '0.00', $code, '2026-10-14 10:21');
$reported([$pay1 => [$Pz]]);
$check('[RS4] a pending report whose amount is not above zero reserves nothing and holds the block', $refusalOf($order1), sprintf($agreed, $pay1, $listOf([$Pz])));
$reported([$pay1 => [$P1, $P0]]);
$check(
    '[RS4] beside a reserving report, only the unquantifiable one is named by the block; the reservation still counts (50.00)',
    [$refusalOf($order1), $poolOf($order1)],
    [sprintf($agreed, $pay1, $listOf([$P0])), 5000],
);
$Pc = $entry('refund:re_rs' . $run . '_Pc', 're_rs' . $run . '_Pc', Money::of('20.00', Currency::loadByCode($foreignCode)), '20.00', $foreignCode, '2026-10-14 10:22');
$reported([$pay1 => [$Pc]]);
$check(
    '[RS4] a pending amount in another currency is malformed: it reserves nothing and holds the block, said with what is wrong',
    $refusalOf($order1),
    Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $pay1, 'report ' . $Pc['reportId'] . ': amount is in ' . $foreignCode . ', not in the order\'s ' . $code),
);

// [RS5] a settled report the books do not hold yet blocks.
echo "\n[RS5] a settled report not booked yet blocks\n";

$S1 = $entry('refund:re_rs' . $run . '_S1x', 're_rs' . $run . '_S1x', $money('20.00'), '20.00', $code, '2026-10-14 10:30', 'settled');
$reported([$pay1 => [$P1, $S1]]);
$html = $notice($order1);
$check(
    '[RS5] beside a reserving pending report, the settled one alone is named by the block; a start is blocked',
    [$refusalOf($order1), $refundIds($offer($pay1)), $isolated(static fn (): string => $outcomeOf($attempt(static fn () => $start($pay1, '1.00'))))],
    [sprintf($agreed, $pay1, $listOf([$S1])), [], PaymentLedger::OUTCOME_BLOCKED],
);
$check(
    '[RS5] the settled report is offered Record this refund and the two resolutions; the pending one the two resolutions only',
    $reportActions($pay1),
    [$recordId . ':' . $S1['reportId'], $reconcileId . ':' . $S1['reportId'], $dismissId . ':' . $S1['reportId'], $reconcileId . ':' . $P1['reportId'], $dismissId . ':' . $P1['reportId']],
);
$check(
    '[RS5] the order screen shows the blocking report under the block\'s notice and the pending one apart, as a reservation with its amount and time',
    [
        str_contains($html, $esc(Text::_('COM_ALFA_UNBOOKED_REFUNDS_TITLE'))),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_ITEM', $pay1, $refOf($S1), $S1['amount']->format(), $S1['reportedOn']))),
        str_contains($html, $esc(Text::_('COM_ALFA_REFUND_RESERVATIONS_TITLE'))),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_REFUND_RESERVATIONS_ITEM', $pay1, $refOf($P1), $P1['amount']->format(), $P1['reportedOn']))),
        (int) strpos($html, $esc(Text::_('COM_ALFA_REFUND_RESERVATIONS_TITLE'))) > (int) strpos($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_ITEM', $pay1, $refOf($S1), $S1['amount']->format(), $S1['reportedOn']))),
    ],
    [true, true, true, true, true],
);
$reported([$pay1 => [$P1]]);
$html = $notice($order1);
$check(
    '[RS5] with only the reserving report, the order screen shows the reservation and no block notice',
    [str_contains($html, $esc(Text::_('COM_ALFA_UNBOOKED_REFUNDS_TITLE'))), str_contains($html, $esc(Text::_('COM_ALFA_REFUND_RESERVATIONS_TITLE'))), str_contains($html, $esc(Text::_('COM_ALFA_REFUND_RESERVATIONS_INTRO')))],
    [false, true, true],
);

// [RS6] pending to settled: counted once, never twice and never not at all.
echo "\n[RS6] pending to settled: no double count, no gap\n";

$P1settled = ['status' => 'settled'] + $P1;
$R = $isolated(static function () use ($reported, $pay1, $P1, $P1settled, $refusalOf, $poolOf, $order1, $attempt, $start, $outcomeOf, $money): array {
    $steps = [];
    $reported([$pay1 => [$P1]]);
    $steps['pending'] = [$refusalOf($order1) === null, $poolOf($order1)];

    // The provider settles it; the gateway has written that to its log but not booked it yet.
    $reported([$pay1 => [$P1settled]]);
    $steps['settled, not booked'] = [$refusalOf($order1) !== null, $outcomeOf($attempt(static fn () => $start($pay1, '0.01')))];

    // The gateway books it once, under the provider's id, as money the provider moved.
    $steps['booked'] = [$outcomeOf(PaymentLedger::refundPayment($pay1, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => $P1['id'], 'reason' => 'refund-reservation-suite: the provider settled it']))];
    $steps['after'] = [$refusalOf($order1) === null, $poolOf($order1)];

    // A log not updated yet that still says pending, beside the booking.
    P251eStubGateway::$ignoreBooks = true;
    $reported([$pay1 => [$P1]]);
    $steps['stale log'] = [$refusalOf($order1) === null, $poolOf($order1)];
    P251eStubGateway::$ignoreBooks = false;

    return $steps;
});
$check(
    '[RS6] pending: 50.00 left; settled but not booked: the block holds (no gap); booked once: 50.00 left, booked and no longer reserved (no double count), even while the gateway still lists it',
    $R,
    ['pending' => [true, 5000], 'settled, not booked' => [true, PaymentLedger::OUTCOME_BLOCKED], 'booked' => ['refunded'], 'after' => [true, 5000], 'stale log' => [true, 5000]],
);
$P3 = $entry('refund:re_rs' . $run . '_P3', 're_rs' . $run . '_P3', $money('20.00'), '20.00', $code, '2026-10-14 10:40');
$R = $isolated(static function () use ($reported, $pay3, $P3, $poolOf, $order3, $attempt, $start, $money, $orderRefunds, $refusalOf): array {
    $reported([$pay3 => [$P3]]);
    $before = $poolOf($order3);
    $over = $attempt(static fn () => $start($pay3, '0.01'));
    $booked = PaymentLedger::refundPayment($pay3, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => $P3['id'], 'reason' => 'refund-reservation-suite: the provider settled it']);

    return [$before, \is_array($over) ? $over['outcome'] : $over, $booked['outcome'], $poolOf($order3), $refusalOf($order3), $orderRefunds($order3)];
});
$check(
    '[RS6] when the reservation takes all that is left (80.00 booked, 20.00 pending), a new start is refused, and the gateway\'s booking of that very refund is still written: its reservation never refuses its own booking',
    $R,
    [0, PaymentLedger::OUTCOME_NOT_REFUNDABLE, 'refunded', 0, null, [['80.00000000', 'refunded'], ['20.00000000', 'refunded']]],
);

// [RS7] a concurrent start: the decision is made again under the order's lock.
echo "\n[RS7] a start that waited for the order's lock is decided again under it\n";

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

$whileAnotherBooks = static function (int $orderId, array $statements, \Closure $call) use ($childCode, $config, $p): array {
    $line = '';
    $rest = '';
    $result = null;
    $waited = 0.0;
    $child = proc_open([PHP_BINARY, '-r', $childCode], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

    if (!\is_resource($child)) {
        return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
    }

    fwrite($pipes[0], (string) json_encode([
        'host' => (string) $config->get('host'),
        'user' => (string) $config->get('user'),
        'password' => (string) $config->get('password'),
        'db' => (string) $config->get('db'),
        'statements' => array_merge(["SELECT id FROM `{$p}alfa_orders` WHERE id = {$orderId} FOR UPDATE"], $statements),
    ]));
    fclose($pipes[0]);
    stream_set_timeout($pipes[1], 15);
    $line = trim((string) fgets($pipes[1]));

    if (str_starts_with($line, 'LOCKED ')) {
        $started = microtime(true);
        $result = $call();
        $waited = microtime(true) - $started;
    }

    $rest = trim((string) stream_get_contents($pipes[1]) . ' ' . (string) stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($child);

    return ['line' => $line, 'rest' => $rest, 'result' => $result, 'waited' => $waited];
};

/** A refund row as another writer inserts it: raw SQL, no ledger. */
$refundInsert = static function (int $paymentId, string $amount, string $reference) use ($db, $p): string {
    $payment = $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id = " . $paymentId)->loadObject();
    $now = Factory::getDate('now', 'UTC')->toSql();

    return "INSERT INTO `{$p}alfa_order_payments`
        (id_order, id_currency, currency_scale, amount, id_payment_method, payment_method, payment_method_type,
         id_refunded_payment, payment_type, transaction_status, transaction_id, refund_type, note, added, processed_at)
        VALUES (" . implode(',', [
        (int) $payment->id_order,
        (int) $payment->id_currency,
        ($payment->currency_scale ?? null) === null ? 'NULL' : (int) $payment->currency_scale,
        $db->quote($amount),
        (int) $payment->id_payment_method,
        $db->quote((string) $payment->payment_method),
        $db->quote((string) $payment->payment_method_type),
        $paymentId,
        $db->quote('refund'),
        $db->quote('refunded'),
        $db->quote($reference),
        $db->quote('partial'),
        $db->quote('refund-reservation-suite concurrent writer'),
        $db->quote($now),
        $db->quote($now),
    ]) . ')';
};

// (a) The gateway books the pending refund under the lock while a start of 50.00 waits for it.
$P4 = $entry('refund:re_rs' . $run . '_P4', 're_rs' . $run . '_P4', $money('20.00'), '20.00', $code, '2026-10-14 10:50');
$reported([$pay4 => [$P4]]);
$preflight4 = [$refusalOf($order4), $poolOf($order4)];
$d7a = $whileAnotherBooks($order4, [$refundInsert($pay4, '20.00000000', $P4['id'])], static fn () => $attempt(static fn () => $start($pay4, '50.00')));
$check(
    '[RS7] (a) a start of 50.00 that passed its check while 20.00 was pending, then waited while the gateway booked that refund: decided again under the lock, the booked refund counted once, so it is written; nothing left',
    [$preflight4, str_starts_with($d7a['line'], 'LOCKED '), str_contains($d7a['rest'], 'COMMITTED'), $d7a['waited'] >= 2.0, $outcomeOf($d7a['result']), $orderRefunds($order4), $poolOf($order4), $refusalOf($order4)],
    [[null, 5000], true, true, true, 'refunded', [['30.00000000', 'refunded'], ['20.00000000', 'refunded'], ['50.00000000', 'refunded']], 0, null],
);

// (b) Another refund of 20.00 is written under the lock while a start of 50.00 waits for it.
$P5 = $entry('refund:re_rs' . $run . '_P5', 're_rs' . $run . '_P5', $money('20.00'), '20.00', $code, '2026-10-14 10:55');
$reported([$pay5 => [$P5]]);
$preflight5 = [$refusalOf($order5), $poolOf($order5)];
$d7b = $whileAnotherBooks($order5, [$refundInsert($pay5, '20.00000000', 're_rs' . $run . '_other5')], static fn () => $attempt(static fn () => $start($pay5, '50.00')));
$check(
    '[RS7] (b) a start of 50.00 that passed its check, then waited while another refund of 20.00 was written: under the lock only 30.00 is left once 20.00 stays reserved, so it is refused naming the reservation, and nothing is written',
    [
        $preflight5, str_starts_with($d7b['line'], 'LOCKED '), $d7b['waited'] >= 2.0,
        \is_array($d7b['result']) ? [$d7b['result']['outcome'], $d7b['result']['reason']] : $d7b['result'],
        $orderRefunds($order5), $poolOf($order5),
    ],
    [
        [null, 5000], true, true,
        [PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overReserved($money('50.00'), $order5, $money('30.00'), $money('20.00'), [$itemOf($pay5, $P5)])],
        [['30.00000000', 'refunded'], ['20.00000000', 'refunded']], 3000,
    ],
);

// (c) The provider settles the pending refund while a start of 10.00 waits: the gateway's log says so
// under the lock (its booking comes later), so under the lock the start meets the block.
$P6 = $entry('refund:re_rs' . $run . '_P6', 're_rs' . $run . '_P6', $money('20.00'), '20.00', $code, '2026-10-14 10:57');
$signal6 = 'rs-settled-' . $run . '-6';
$reported([$pay6 => [$P6]]);
P251eStubGateway::$settleSignals = [$pay6 => $signal6];
$preflight6 = [$refusalOf($order6), $poolOf($order6)];
$signalRow = static function (int $paymentId, string $reference) use ($db, $p): string {
    $payment = $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id = " . $paymentId)->loadObject();
    $now = Factory::getDate('now', 'UTC')->toSql();

    return "INSERT INTO `{$p}alfa_order_payments`
        (id_order, id_currency, currency_scale, amount, id_payment_method, payment_method, payment_method_type,
         payment_type, transaction_status, transaction_id, note, added)
        VALUES (" . implode(',', [
        (int) $payment->id_order,
        (int) $payment->id_currency,
        ($payment->currency_scale ?? null) === null ? 'NULL' : (int) $payment->currency_scale,
        $db->quote('0.00000000'),
        (int) $payment->id_payment_method,
        $db->quote((string) $payment->payment_method),
        // A row no gateway is asked about (the customer's credit), failed: it moves no money.
        $db->quote(PaymentLedger::METHOD_TYPE_CREDIT),
        $db->quote('payment'),
        $db->quote('failed'),
        $db->quote($reference),
        $db->quote('refund-reservation-suite: the gateway log says settled'),
        $db->quote($now),
    ]) . ')';
};
$d7c = $whileAnotherBooks($order6, [$signalRow($pay6, $signal6)], static fn () => $attempt(static fn () => $start($pay6, '10.00')));
$check(
    '[RS7] (c) a start of 10.00 that passed its check while 20.00 was pending, then waited while the provider\'s settlement of that refund was written to the gateway\'s log: under the lock the settled report holds the block, so it is refused as blocked and nothing is written',
    [
        $preflight6, str_starts_with($d7c['line'], 'LOCKED '), $d7c['waited'] >= 2.0,
        \is_array($d7c['result']) ? [$d7c['result']['outcome'], $d7c['result']['reason']] : $d7c['result'],
        $orderRefunds($order6),
    ],
    [
        [null, 5000], true, true,
        [PaymentLedger::OUTCOME_BLOCKED, sprintf($agreed, $pay6, $listOf([['status' => 'settled'] + $P6]))],
        [['30.00000000', 'refunded']],
    ],
);
P251eStubGateway::$settleSignals = [];

// (d) A refund typed by staff waits for the lock while another refund of 20.00 is written.
$P7 = $entry('refund:re_rs' . $run . '_P7', 're_rs' . $run . '_P7', $money('20.00'), '20.00', $code, '2026-10-14 10:58');
$reported([$pay7 => [$P7]]);
$typedRace = static function (string $amount) use ($app, $model, $superId, $order7, $methodId): array {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User($superId));

    try {
        $data = ['id' => 0, 'id_order' => $order7, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => $amount, 'id_payment_method' => $methodId, 'refund_reason' => 'refund-reservation-suite: typed while another refund was written'];
        $saved = $model()->saveOrderPayment($data);
    } catch (\Throwable $e) {
        $saved = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $app->loadIdentity(new User(0));
    }

    return ['saved' => $saved, 'messages' => array_values(array_map(static fn (array $m): string => (string) $m['message'], array_filter($app->getMessageQueue(true), static fn (array $m): bool => \in_array((string) ($m['type'] ?? ''), ['error', 'warning'], true)))) /* p262 r3: core sentences only */];
};
$d7d = $whileAnotherBooks($order7, [$refundInsert($pay7, '20.00000000', 're_rs' . $run . '_other7')], static fn () => $typedRace('50.00'));
$check(
    '[RS7] (d) a refund of 50.00 typed in the payment form, checked while 50.00 was left, then waiting while another refund of 20.00 was written: decided again under the lock, refused naming the reservation; nothing written',
    [
        str_starts_with($d7d['line'], 'LOCKED '), $d7d['waited'] >= 2.0,
        \is_array($d7d['result']) ? $d7d['result']['saved'] : $d7d['result'],
        \is_array($d7d['result']) ? $d7d['result']['messages'] : [],
        $orderRefunds($order7), $poolOf($order7),
    ],
    [
        true, true, false,
        [htmlspecialchars($overReserved($money('50.00'), $order7, $money('30.00'), $money('20.00'), [$itemOf($pay7, $P7)]), ENT_QUOTES, 'UTF-8')],
        [['30.00000000', 'refunded'], ['20.00000000', 'refunded']], 3000,
    ],
);

// [RS8] pending to failed or cancelled releases the reservation.
echo "\n[RS8] a pending refund that failed or was cancelled is released\n";

$reported([$pay1 => [$P1]]);
$before8 = $poolOf($order1);
$reported([]);
$R = $isolated(static fn (): array => [$poolOf($order1), $refusalOf($order1), $outcomeOf($attempt(static fn () => $start($pay1, '70.00')))]);
$check(
    '[RS8] the gateway lists it no more: its 20.00 is refundable again (70.00), nothing was booked for it, and a refund of 70.00 starts',
    [$before8, $R],
    [5000, [7000, null, 'refunded']],
);

// [RS9] the two resolutions apply to a pending report and release its reservation.
echo "\n[RS9] a pending report resolved by an authorised user releases its reservation\n";

$reported([$pay1 => [$P1]]);
$R = $isolated(static function () use ($poolOf, $order1, $pay1, $P1, $outcomes, $superId, $app, $orderRefunds): array {
    $before = $poolOf($order1);
    $app->loadIdentity(new User($superId));

    try {
        $answer = PaymentLedger::dismissReportedRefund($pay1, $P1['reportId'], 'the provider announced a refund it never made');
    } finally {
        $app->loadIdentity(new User(0));
    }

    return [$before, $answer['outcome'], array_map(static fn (array $o): array => [$o['report_id'], $o['outcome'], $o['reason'], (int) $o['id_user']], $outcomes($pay1)), $poolOf($order1), $orderRefunds($order1)];
});
$check(
    '[RS9] duplicate or invalid: kept with its reason and user (audited), no money booked, the 20.00 released (70.00 refundable)',
    $R,
    [5000, PaymentLedger::OUTCOME_RECORDED, [[$P1['reportId'], 'duplicate_or_invalid', 'the provider announced a refund it never made', $superId]], 7000, [['30.00000000', 'refunded']]],
);
$R = $isolated(static fn (): array => [PaymentLedger::reconcileReportedRefund($pay1, $P1['reportId'], $settled1, 'it is the refund of 30.00 already booked')['outcome'], array_column($outcomes($pay1), 'outcome'), $poolOf($order1)]);
$check('[RS9] reconciled to a refund already in the books: kept, the reservation released (70.00 refundable)', $R, [PaymentLedger::OUTCOME_RECORDED, ['reconciled'], 7000]);
$R = $isolated(static fn (): array => [$outcomeOf(PaymentLedger::recordReportedRefund($pay1, $P1['reportId'])), $orderRefunds($order1), $poolOf($order1)]);
$check('[RS9] Record this refund still refuses a pending report: nothing booked, the reservation stands', $R, [PaymentLedger::OUTCOME_REFUSED, [['30.00000000', 'refunded']], 5000]);

// [RS10] (p262, P2-63) rule 4 is retired: a refund request this site sends is a reservation in the books, made by the
// core before the provider is asked; a 'request:' entry in a gateway's answer is malformed and holds the block.
echo "\n[RS10] a 'request:' entry is no longer a report: it is malformed and holds the block\n";

$Rq = $entry('request:idem-rs' . $run, null, $money('15.00'), '15.00', $code, '2026-10-14 11:00');
$reported([$pay1 => [$Rq]]);
$html = $notice($order1);
$fault = 'report ' . $Rq['reportId'] . ': a refund request is not a provider report: the core holds it as a reservation (reserveRefund()), so a gateway lists provider reports only';
$check(
    '[RS10] (p262) a request entry, even with an exact amount, is malformed: it reserves nothing and holds the whole-order block, named as unread with what is wrong; no booking and no resolution is offered for it; the notice names it',
    [
        $poolOf($order1), $refusalOf($order1), $reportActions($pay1),
        str_contains($html, $esc(Text::sprintf('COM_ALFA_UNBOOKED_REFUNDS_UNREAD', $pay1, $fault))),
    ],
    [7000, Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $pay1, $fault), [], true],
);
$R = $isolated(static fn (): array => [
    $attempt(static fn () => PaymentLedger::dismissReportedRefund($pay1, $Rq['reportId'], 'never sent')),
    $attempt(static fn () => PaymentLedger::reconcileReportedRefund($pay1, $Rq['reportId'], $settled1, 'it is that refund')),
    $outcomes($pay1),
    $poolOf($order1),
]);
$unreadOf = Text::sprintf('COM_ALFA_RECORD_REFUND_UNREAD', $pay1, $fault);
$check(
    '[RS10] (p262) the core\'s two resolutions find no report to resolve: the gateway\'s answer is unread; nothing kept',
    [\is_array($R[0]) ? [$R[0]['outcome'], $R[0]['reason']] : $R[0], \is_array($R[1]) ? [$R[1]['outcome'], $R[1]['reason']] : $R[1], $R[2], $R[3]],
    [[PaymentLedger::OUTCOME_REFUSED, $unreadOf], [PaymentLedger::OUTCOME_REFUSED, $unreadOf], [], 7000],
);
$matched = $entry('refund:re_rs' . $run . '_Rq', 're_rs' . $run . '_Rq', $money('15.00'), '15.00', $code, '2026-10-14 11:05');
$reported([$pay1 => [$matched]]);
$check(
    '[RS10] the request handed over to the provider\'s report of that refund in one answer: still one reservation of 15.00 (55.00 left); the report may be resolved',
    [$poolOf($order1), $reportActions($pay1)],
    [5500, [$reconcileId . ':' . $matched['reportId'], $dismissId . ':' . $matched['reportId']]],
);
// p262: a pending report with no exact amount, under rule 1 (rule 4 is retired), holds the block as before.
$RqNull = $entry('refund:re_rs' . $run . '_N', 're_rs' . $run . '_N', null, '15.00', $foreignCode, '2026-10-14 11:10');
$reported([$pay1 => [$RqNull]]);
$check('[RS10] a pending report with no exact amount holds the block', $refusalOf($order1), sprintf($agreed, $pay1, $listOf([$RqNull])));

// [RS11] the texts.
echo "\n[RS11] the texts\n";

$newKeys = ['COM_ALFA_REFUND_RESERVED_REFUSAL', 'COM_ALFA_REFUND_RESERVATION_ITEM', 'COM_ALFA_RECORD_REFUND_PENDING', 'COM_ALFA_RECORD_REFUND_PENDING_UNKNOWN',
    'COM_ALFA_UNBOOKED_REFUNDS_ITEM_PENDING', 'COM_ALFA_REFUND_RESERVATIONS_TITLE', 'COM_ALFA_REFUND_RESERVATIONS_INTRO', 'COM_ALFA_REFUND_RESERVATIONS_ITEM',
    'COM_ALFA_PAYMENT_REFUND_TYPED_RESERVED', 'COM_ALFA_CREDIT_NOTE_RESERVED',
    // p262: the two request texts are gone with rule 4; the reservation rows' and the stale refusal's texts are new.
    'COM_ALFA_REFUND_RESERVED_PAYMENT_REFUSAL', 'COM_ALFA_REFUND_RESERVATION_ROW_ITEM', 'COM_ALFA_REFUND_RESERVATION_ROW_ITEM_ORDER', 'COM_ALFA_REFUND_STALE'];
$en = parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: [];
$elFile = JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini';
$el = is_file($elFile) ? (parse_ini_file($elFile) ?: []) : [];
$check(
    '[RS11] every new or reworded text is in en-GB (plain ASCII) and in the Greek file, translated, with the same placeholders',
    array_values(array_filter(array_map(static function (string $key) use ($en, $el): ?string {
        $placeholders = static fn (string $text): array => (preg_match_all('/%\d\$[sd]/', $text, $m) !== false) ? array_values(array_unique($m[0])) : [];

        return isset($en[$key]) && !preg_match('/[^\x20-\x7E]/', $en[$key]) && isset($el[$key]) && $el[$key] !== $en[$key]
            && $placeholders($en[$key]) === $placeholders($el[$key]) ? null : $key;
    }, $newKeys))),
    [],
);
$check(
    '[RS11] Record this refund refuses a pending report in words that say what happens to its amount: reserved when exact, blocking when not',
    [
        // p262: $RqNull is still listed (a rule-1 pending report with no exact amount).
        PaymentLedger::recordReportedRefund($pay1, $RqNull['reportId'])['reason'],
        (static function () use ($reported, $pay1, $P1): string {
            $reported([$pay1 => [$P1]]);

            return PaymentLedger::recordReportedRefund($pay1, $P1['reportId'])['reason'];
        })(),
    ],
    [
        Text::sprintf('COM_ALFA_RECORD_REFUND_PENDING_UNKNOWN', $refOf($RqNull), $RqNull['reportedOn']),
        Text::sprintf('COM_ALFA_RECORD_REFUND_PENDING', $refOf($P1), $P1['reportedOn']),
    ],
);

// [RS12] every other path that starts a refund counts the reservations.
echo "\n[RS12] the payment form, the REST settle verb and the credit note\n";

$reported([$pay1 => [$P1]]);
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
$handRefund = static fn (string $amount): array => [
    'id' => 0,
    'id_order' => $order1,
    'payment_type' => 'refund',
    'transaction_status' => 'refunded',
    'amount' => $amount,
    'id_payment_method' => $methodId,
    'refund_reason' => 'refund-reservation-suite: typed by hand',
];
$R = $isolated(static fn (): array => [$typed($handRefund('50.01')), $orderRefunds($order1)]);
$check(
    '[RS12] the payment form refuses a refund typed beyond what the reservation leaves, saying so; nothing written',
    [$R[0]['saved'], $R[0]['messages'], $R[1]],
    [false, [htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_TYPED_RESERVED', $overReserved($money('50.01'), $order1, $money('50.00'), $money('20.00'), [$itemOf($pay1, $P1)])), ENT_QUOTES, 'UTF-8')], [['30.00000000', 'refunded']]],
);
$R = $isolated(static fn (): array => [$typed($handRefund('50.00'))['saved'], $orderRefunds($order1), $poolOf($order1)]);
$check('[RS12] a refund typed within what is left (50.00) is saved', $R, [true, [['30.00000000', 'refunded'], ['50.00000000', 'refunded']], 0]);

final class P251eSettleProbeController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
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
    $controller = new P251eSettleProbeController([], $factory, $app, $input);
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
$failedRefund = static fn (string $amount): int => (int) PaymentLedger::create([
    'id_order' => $order1,
    'payment_type' => 'refund',
    'transaction_status' => 'failed',
    'amount' => $amount,
    'id_payment_method' => $methodId,
    'refund_reason' => 'refund-reservation-suite: a refund that failed',
]);
$R = $isolated(static function () use ($failedRefund, $settle, $order1, $status): array {
    $row = $failedRefund('60.00');
    $answer = $settle($order1, $row, ['to_status' => 'completed']);

    return [$row > 0, $answer, $status($row)];
});
$check(
    '[RS12] the REST settle verb does not bring back a failed refund of 60.00 while only 50.00 is left: 409 naming the reservation; the row stays failed',
    $R,
    [true, ['class' => \Joomla\CMS\MVC\Controller\Exception\Save::class, 'code' => 409, 'message' => $overReserved($money('60.00'), $order1, $money('50.00'), $money('20.00'), [$itemOf($pay1, $P1)])], 'failed'],
);
$R = $isolated(static function () use ($failedRefund, $settle, $order1, $status): array {
    $row = $failedRefund('50.00');

    return [$settle($order1, $row, ['to_status' => 'completed'])['code'], $status($row)];
});
$check('[RS12] one of 50.00 is brought back', $R, [0, 'completed']);

$PM = $entry('refund:re_rs' . $run . '_PM', 're_rs' . $run . '_PM', $money('20.00'), '20.00', $code, '2026-10-14 11:20');
$reported([$payM => [$PM]]);
$noteRefusal = static fn (float $amount): ?string => CustomerCreditLedger::creditNoteRefusal(
    userId: $memberMade,
    orderId: $orderM,
    currencyId: (int) $shopCurrency->getId(),
    currencyCode: $shopCurrency->getCode(),
    amount: $amount,
);
$reservedNote = Text::sprintf('COM_ALFA_CREDIT_NOTE_RESERVED', $money('20.00')->format(), $itemOf($payM, $PM));
$over = $noteRefusal(80.01);
$check(
    '[RS12] a credit note paid into the customer\'s credit counts the reservation: 80.00 may be paid in, 80.01 is refused, the refusal naming the reservation',
    [$noteRefusal(80.0), \is_string($over) && str_contains($over, $reservedNote), \is_string($over) && str_contains($over, $money('80.01')->format())],
    [null, true, true],
);

// [RS13] a booking of money the provider already moved is never held back by the reservations.
echo "\n[RS13] create(): a start is decided under the lock; a booking of moved money is not\n";

$reported([$pay1 => [$P1]]);
$R = $isolated(static fn (): array => [
    $attempt(static fn () => PaymentLedger::create(data: ['id_order' => $order1, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.01', 'id_payment_method' => $methodId], refundStart: true)),
    $orderRefunds($order1),
]);
$check('[RS13] a refund row written as a refund start beyond what the reservation leaves is refused under the lock; nothing written', $R, [false, [['30.00000000', 'refunded']]]);
$R = $isolated(static fn (): array => [
    \is_int($attempt(static fn () => PaymentLedger::create(data: ['id_order' => $order1, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '60.00', 'id_payment_method' => $methodId]))),
    $orderRefunds($order1),
]);
$check('[RS13] control: a refund row written as money already moved (no refund start) is held to the booked ceiling only (70.00), never to the reservations', $R, [true, [['30.00000000', 'refunded'], ['60.00000000', 'refunded']]]);

// [RS15] (c8, C1) a pending refund's reservation also comes off what its own payment has left.
echo "\n[RS15] a pending refund's reservation comes off its own payment's remainder as well as off the order's pool\n";

$remOf = static fn (int $paymentId): int => PaymentLedger::refundableRemainder($paymentId)->getMinorUnits();
$overPayment = static fn (Money $requested, int $paymentId, Money $left, Money $reserved, array $items): string => Text::sprintf(
    'COM_ALFA_REFUND_RESERVED_PAYMENT_REFUSAL',
    $requested->format(),
    $paymentId,
    $left->format(),
    $reserved->format(),
    implode('; ', $items),
);
$refusedWith = static fn ($answer): array => \is_array($answer) ? [$answer['outcome'] ?? '?', $answer['reason'] ?? '?'] : [(string) $answer, ''];

$reported([]);
$P8 = $entry('refund:re_rs' . $run . '_P8', 're_rs' . $run . '_P8', $money('40.00'), '40.00', $code, '2026-10-15 09:00');
$nothing8 = [$remOf($pay8), $poolOf($order8)];
$reported([$pay8 => [$P8]]);
$check(
    '[RS15] one payment of 100.00: nothing reported, 100.00 left on it; a pending refund of 40.00 reported, 60.00 left on the payment (for the ledger and for the gateway\'s refund handler) and on the order, and no block',
    [$nothing8, $remOf($pay8), $minor($stub->gatewayRemainder($pay8)), $poolOf($order8), $refusalOf($order8)],
    [[10000, 10000], 6000, 6000, 6000, null],
);
$R = $isolated(static fn (): array => [$refusedWith($attempt(static fn () => $start($pay8, '60.01'))), $orderRefunds($order8)]);
$check(
    '[RS15] a new start of 60.01 on it is refused, naming the reservation; nothing written',
    $R,
    [[PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overReserved($money('60.01'), $order8, $money('60.00'), $money('40.00'), [$itemOf($pay8, $P8)])], []],
);
$R = $isolated(static function () use ($attempt, $pay8, $order8, $status, $orderRefunds, $remOf, $poolOf, $db, $p): array {
    $answer = $attempt(static fn () => PaymentLedger::refundPayment($pay8, null, ['reason' => 'refund-reservation-suite: the remainder']));

    return [
        \is_array($answer) ? $answer['outcome'] : $answer,
        $orderRefunds($order8),
        (string) $db->setQuery("SELECT refund_type FROM `{$p}alfa_order_payments` WHERE id_order = {$order8} AND payment_type = 'refund'")->loadResult(),
        $status($pay8), $remOf($pay8), $poolOf($order8),
    ];
});
$check(
    '[RS15] a new start with no amount takes 60.00, not 100.00: a partial refund, the payment stays completed, nothing left on it or on the order while 40.00 stays reserved',
    $R,
    [PaymentLedger::OUTCOME_OK, [['60.00000000', 'refunded']], 'partial', 'completed', 0, 0],
);
$R = $isolated(static fn (): array => [$outcomeOf($attempt(static fn () => $start($pay8, '60.00'))), $remOf($pay8)]);
$check('[RS15] a new start of exactly 60.00 is booked', $R, [PaymentLedger::OUTCOME_OK, 0]);

// Two payments: the reservation is on A.
$P9 = $entry('refund:re_rs' . $run . '_P9', 're_rs' . $run . '_P9', $money('20.00'), '20.00', $code, '2026-10-15 09:05');
$reported([$pay9A => [$P9]]);
$check(
    '[RS15] payment A 60.00 with a pending refund of 20.00, payment B 40.00: A has 40.00 left, B still 40.00 (unchanged), the order 80.00 (the reservation off the pool once)',
    [$remOf($pay9A), $remOf($pay9B), $minor($stub->gatewayRemainder($pay9A)), $poolOf($order9), $refusalOf($order9)],
    [4000, 4000, 4000, 8000, null],
);
$R = $isolated(static function () use ($attempt, $start, $pay9A, $pay9B, $order9, $refusedWith, $orderRefunds, $remOf, $poolOf, $outcomeOf): array {
    $overA = $refusedWith($attempt(static fn () => $start($pay9A, '50.00')));
    $rows = $orderRefunds($order9);
    $fromA = $outcomeOf($attempt(static fn () => $start($pay9A, '40.00')));
    $afterA = [$remOf($pay9A), $remOf($pay9B), $poolOf($order9)];
    $fromB = $outcomeOf($attempt(static fn () => $start($pay9B, '40.00')));

    return [$overA, $rows, $fromA, $afterA, $fromB, [$remOf($pay9A), $remOf($pay9B), $poolOf($order9)]];
});
$check(
    '[RS15] a start of 50.00 on A fits the order (80.00) but not A: refused naming A\'s reservation, nothing written; 40.00 from A is booked (A 0.00, B 40.00, order 40.00), then 40.00 from B (nothing left)',
    $R,
    [
        [PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overPayment($money('50.00'), $pay9A, $money('40.00'), $money('20.00'), [$itemOf($pay9A, $P9)])],
        [], PaymentLedger::OUTCOME_OK, [0, 4000, 4000], PaymentLedger::OUTCOME_OK, [0, 0, 0],
    ],
);
$R = $isolated(static function () use ($attempt, $pay9A, $order9, $activity, $status, $orderRefunds, $money, $refusedWith): array {
    $before = $activity($order9);
    $answer = $refusedWith($attempt(static fn () => PaymentLedger::refundPayment($pay9A, $money('60.00'), ['reason' => 'refund-reservation-suite: all of A'])));

    return [$answer, $status($pay9A), $activity($order9) - $before, $orderRefunds($order9)];
});
$check(
    '[RS15] a full refund of A (60.00) fits the order but not A: refused before anything moves, naming A\'s reservation; A never leaves completed, no timeline entry, nothing written',
    $R,
    [[PaymentLedger::OUTCOME_NOT_REFUNDABLE, $overPayment($money('60.00'), $pay9A, $money('40.00'), $money('20.00'), [$itemOf($pay9A, $P9)])], 'completed', 0, []],
);
$R = $isolated(static function () use ($app, $order9, $pay9A, $methodId, $attempt, $orderRefunds): array {
    $app->getMessageQueue(true);
    $made = $attempt(static fn () => PaymentLedger::create(data: [
        'id_order' => $order9, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00',
        'id_refunded_payment' => $pay9A, 'id_payment_method' => $methodId,
    ], refundStart: true));

    return [$made, array_values(array_map(static fn (array $m): string => (string) $m['message'], array_filter($app->getMessageQueue(true), static fn (array $m): bool => \in_array((string) ($m['type'] ?? ''), ['error', 'warning'], true)))) /* p262 r3: core sentences only */, $orderRefunds($order9)];
});
$check(
    '[RS15] the same start written as a refund start of A decided under the order\'s lock (create() with refundStart): refused naming A\'s reservation, nothing written',
    $R,
    [false, [htmlspecialchars($overPayment($money('50.00'), $pay9A, $money('40.00'), $money('20.00'), [$itemOf($pay9A, $P9)]), ENT_QUOTES, 'UTF-8')], []],
);

// The reservation settles: booked once, counted once.
$reported([$pay8 => [$P8]]);
$R = $isolated(static function () use ($pay8, $order8, $P8, $money, $remOf, $poolOf): array {
    $booked = PaymentLedger::refundPayment($pay8, $money('40.00'), ['gateway_moved' => true, 'transaction_id' => $P8['id'], 'reason' => 'refund-reservation-suite: the provider settled it'])['outcome'];
    $after = [$remOf($pay8), $poolOf($order8)];
    P251eStubGateway::$ignoreBooks = true;
    $stale = [$remOf($pay8), $poolOf($order8)];
    P251eStubGateway::$ignoreBooks = false;

    return [$booked, $after, $stale];
});
$check(
    '[RS15] the pending 40.00 settles and its gateway books it: 60.00 left on the payment and on the order, counted once (booked, no longer reserved), even while the gateway still lists it as pending',
    $R,
    [PaymentLedger::OUTCOME_OK, [6000, 6000], [6000, 6000]],
);
$reported([$pay9A => [$P9]]);
$R = $isolated(static function () use ($attempt, $start, $pay9A, $P9, $money, $status, $remOf, $outcomeOf): array {
    $fromA = $outcomeOf($attempt(static fn () => $start($pay9A, '40.00')));
    $booked = PaymentLedger::refundPayment($pay9A, $money('20.00'), ['gateway_moved' => true, 'transaction_id' => $P9['id'], 'reason' => 'refund-reservation-suite: the provider settled it'])['outcome'];

    return [$fromA, $remOf($pay9A), $booked, $status($pay9A), $remOf($pay9A)];
});
$check(
    '[RS15] when A\'s reservation is all A has left (40.00 started), the gateway\'s booking of that very refund (20.00) is still written: its reservation never refuses its own booking; A is then fully refunded',
    $R,
    [PaymentLedger::OUTCOME_OK, 0, PaymentLedger::OUTCOME_OK, 'refunded', 0],
);

// The reservation fails or is cancelled: everything returns, exactly.
$reported([$pay8 => [$P8]]);
$withP8 = [$remOf($pay8), $poolOf($order8)];
$reported([]);
$check(
    '[RS15] the provider reports the pending 40.00 failed (the gateway lists it no more): the payment\'s remainder and the order\'s pool return exactly to 100.00',
    [$withP8, $remOf($pay8), $poolOf($order8)],
    [[6000, 6000], 10000, 10000],
);
$P8full = $entry('refund:re_rs' . $run . '_P8f', 're_rs' . $run . '_P8f', $money('100.00'), '100.00', $code, '2026-10-15 09:10');
$R = $isolated(static function () use ($reported, $pay8, $order8, $P8full, $money, $status, $remOf, $poolOf, $db, $p): array {
    $reported([$pay8 => [$P8full]]);
    $pending = [$remOf($pay8), $poolOf($order8)];
    $booked = PaymentLedger::refundPayment($pay8, $money('100.00'), ['gateway_moved' => true, 'transaction_id' => $P8full['id'], 'reason' => 'refund-reservation-suite: the provider settled it']);
    $afterBooked = [$status($pay8), $remOf($pay8), $poolOf($order8)];
    $reported([]);
    $ended = PaymentLedger::update((int) $booked['refund_id'], ['id_order' => $order8, 'transaction_status' => 'failed']);
    $events = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order8} AND event = " . $db->quote('payment.refund_reevaluated'))->loadResult();

    return [$pending, $booked['outcome'], $afterBooked, $ended, $status($pay8), $remOf($pay8), $poolOf($order8), $events];
});
$check(
    '[RS15] a pending 100.00 reserves all of the payment; settled and booked, the payment is refunded; that refund then marked failed through the ledger (the P2-55 path): the payment is completed again and its remainder and the order\'s pool return exactly to 100.00, the re-evaluation recorded once',
    $R,
    [[0, 0], PaymentLedger::OUTCOME_OK, ['refunded', 0, 0], true, 'completed', 10000, 10000, 1],
);

// No decimals, and three decimals: the figures are the currency's own minor units, exact.
if ($payJ > 0 && $payK > 0) {
    $yen = static fn (string $amount): Money => Money::of($amount, $jpy);
    $fils = static fn (string $amount): Money => Money::of($amount, $kwd);
    $PJ = $entry('refund:re_rs' . $run . '_PJ', 're_rs' . $run . '_PJ', $yen('333'), '333', 'JPY', '2026-10-15 09:20');
    $PK = $entry('refund:re_rs' . $run . '_PK', 're_rs' . $run . '_PK', $fils('3.333'), '3.333', 'KWD', '2026-10-15 09:21');
    $reported([$payJ => [$PJ], $payK => [$PK]]);
    $R = $isolated(static function () use ($attempt, $payJ, $payK, $yen, $fils, $refusedWith, $remOf, $poolOf, $orderJ, $orderK, $orderRefunds): array {
        $before = [$remOf($payJ), $poolOf($orderJ), $remOf($payK), $poolOf($orderK)];
        $overJ = $refusedWith($attempt(static fn () => PaymentLedger::refundPayment($payJ, $yen('668'), ['reason' => 'refund-reservation-suite: one yen too many'])))[0];
        $overK = $refusedWith($attempt(static fn () => PaymentLedger::refundPayment($payK, $fils('6.668'), ['reason' => 'refund-reservation-suite: one fils too many'])))[0];
        $wholeJ = PaymentLedger::refundPayment($payJ, null, ['reason' => 'refund-reservation-suite: the remainder'])['outcome'];
        $wholeK = PaymentLedger::refundPayment($payK, null, ['reason' => 'refund-reservation-suite: the remainder'])['outcome'];

        return [$before, $overJ, $overK, $wholeJ, $wholeK, $orderRefunds($orderJ), $orderRefunds($orderK), [$remOf($payJ), $remOf($payK)]];
    });
    $check(
        '[RS15] JPY 1000 with 333 pending: 667 left (minor units) on the payment and the order, 668 refused, the remainder books exactly 667; KWD 10.000 with 3.333 pending: 6.667 left (6667 fils), 6.668 refused, the remainder books exactly 6.667',
        $R,
        [
            [667, 667, 6667, 6667], PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_NOT_REFUNDABLE,
            PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_OK, [['667.00000000', 'refunded']], [['6.66700000', 'refunded']], [0, 0],
        ],
    );
} else {
    $check('[RS15] the shop has JPY and KWD (the no-decimal and the three-decimal arms)', [$jpy !== null, $kwd !== null], [true, true]);
}

// [RS16] (c8, C2) a failed refund brought back is decided under the order's lock as a new start.
echo "\n[RS16] a failed or cancelled refund brought back into the books is decided as a new refund start, under the order's lock\n";

$P10 = $entry('refund:re_rs' . $run . '_P10', 're_rs' . $run . '_P10', $money('20.00'), '20.00', $code, '2026-10-15 09:30');
$reported([$pay10 => [$P10]]);
$queue = static fn (): array => array_values(array_map(static fn (array $m): string => (string) $m['message'], array_filter($app->getMessageQueue(true), static fn (array $m): bool => \in_array((string) ($m['type'] ?? ''), ['error', 'warning'], true)))) /* p262 r3: core sentences only */;
// p262 r6 (R5-3): R5-3's sentence for a row, read as the token 'R5-3'.
$settles = static fn (array $messages, int $row): array => array_map(static fn (string $m): string => $m === htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', $row), ENT_QUOTES, 'UTF-8') ? 'R5-3' : $m, $messages);
$revive = [
    'update' => static fn (int $row, int $orderId): mixed => PaymentLedger::update($row, ['id_order' => $orderId, 'transaction_status' => 'refunded']),
    'updateIfStatus' => static fn (int $row, int $orderId): mixed => PaymentLedger::updateIfStatus($row, ['id_order' => $orderId, 'transaction_status' => 'refunded'], 'failed'),
    'builder' => static fn (int $row, int $orderId): mixed => PaymentLedger::load($row)->set('transaction_status', 'refunded')->saveVerdict(),
];
$R = [];

foreach ($revive as $path => $call) {
    $R[$path] = $isolated(static function () use ($failedLinked, $order10, $pay10, $call, $status, $poolOf, $remOf, $queue, $settles): array {
        $row = $failedLinked($order10, $pay10, '50.00');
        $queue();
        $answer = $call($row, $order10);

        return [$answer, $status($row), $poolOf($order10), $remOf($pay10), $settles($queue(), $row)];
    });
}

$check(
    '[RS16] a failed refund of 50.00 brought back while 50.00 is left (20.00 reserved): allowed through update(), updateIfStatus() and the builder; it is booked and the reservation still stands (nothing left); p262 r8 (class B): none of the three is a staff entry point\'s write, so the staff guard does not judge them (round 6 had refused update() and the builder with R5-3\'s sentence); the staff doors still do: the control below',
    $R,
    [
        'update' => [true, 'refunded', 0, 0, []],
        'updateIfStatus' => [PaymentLedger::WRITE_OK, 'refunded', 0, 0, []],
        'builder' => [PaymentLedger::WRITE_OK, 'refunded', 0, 0, []],
    ],
);
$R = [];

foreach ($revive as $path => $call) {
    $R[$path] = $isolated(static function () use ($failedLinked, $order10, $pay10, $call, $status, $orderRefunds, $queue, $start, $outcomeOf, $attempt, $settles): array {
        $row = $failedLinked($order10, $pay10, '50.00');
        $took = $outcomeOf($attempt(static fn () => $start($pay10, '20.00')));
        $queue();
        $answer = $call($row, $order10);

        return [$took, $answer, $status($row), $orderRefunds($order10), $settles($queue(), $row)];
    });
}

$tooLate = htmlspecialchars($overReserved($money('50.00'), $order10, $money('30.00'), $money('20.00'), [$itemOf($pay10, $P10)]), ENT_QUOTES, 'UTF-8');
$rows10 = [['30.00000000', 'refunded'], ['50.00000000', 'failed'], ['20.00000000', 'refunded']];
$check(
    '[RS16] after another refund of 20.00 took the room (30.00 left), bringing the failed 50.00 back through update(), updateIfStatus() or the builder is refused under the lock with the canonical sentence naming the reservation; the row stays failed, nothing written',
    $R,
    [
        // p262 r8 (class B): no staff mark on these three writes: each meets C2's decision under the lock, as before
        // round 6 (whose re-authoring had update() and the builder refused with R5-3's sentence).
        'update' => [PaymentLedger::OUTCOME_OK, false, 'failed', $rows10, [$tooLate]],
        'updateIfStatus' => [PaymentLedger::OUTCOME_OK, PaymentLedger::WRITE_FAILED, 'failed', $rows10, [$tooLate]],
        'builder' => [PaymentLedger::OUTCOME_OK, PaymentLedger::WRITE_FAILED, 'failed', $rows10, [$tooLate]],
    ],
);
$R = $isolated(static function () use ($failedLinked, $order10, $pay10, $settle, $typed, $status, $start, $outcomeOf, $attempt, $methodId): array {
    $row = $failedLinked($order10, $pay10, '50.00');
    $took = $outcomeOf($attempt(static fn () => $start($pay10, '20.00')));
    $form = $typed(['id' => $row, 'id_order' => $order10, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00', 'id_refunded_payment' => $pay10, 'id_payment_method' => $methodId]);

    return [$took, $form['saved'], $settle($order10, $row, ['to_status' => 'completed'])['code'], $status($row)];
});
$check(
    '[RS16] control: the payment form and the REST settle verb refuse it before anything is written (their check before the write), the row stays failed',
    $R,
    [PaymentLedger::OUTCOME_OK, false, 409, 'failed'],
);

// The same through the ledger while the refund block holds.
$S10 = $entry('refund:re_rs' . $run . '_S10x', 're_rs' . $run . '_S10x', $money('5.00'), '5.00', $code, '2026-10-15 09:35', 'settled');
$reported([$pay10 => [$P10, $S10]]);
$R = $isolated(static function () use ($failedLinked, $order10, $pay10, $status, $queue, $settles): array {
    $row = $failedLinked($order10, $pay10, '10.00');
    $queue();

    return [PaymentLedger::update($row, ['id_order' => $order10, 'transaction_status' => 'refunded']), $status($row), $settles($queue(), $row)];
});
$check(
    '[RS16] while a settled report the books do not hold blocks the order, update() does not bring back even a small failed refund: refused under the lock with the block\'s reason, the row stays failed',
    $R,
    // p262 r8 (class B): update() without the staff mark meets the block under the lock, as before round 6.
    [false, 'failed', [htmlspecialchars(sprintf($agreed, $pay10, $listOf([$S10])), ENT_QUOTES, 'UTF-8')]],
);

// The payment's own reservation (C1) holds a revival too.
$reported([$pay9A => [$P9]]);
$R = $isolated(static function () use ($failedLinked, $order9, $pay9A, $status, $queue, $typed, $methodId, $settles): array {
    $row = $failedLinked($order9, $pay9A, '50.00');
    $queue();
    $ledger = PaymentLedger::update($row, ['id_order' => $order9, 'transaction_status' => 'refunded']);
    $said = $queue();
    $form = $typed(['id' => $row, 'id_order' => $order9, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00', 'id_refunded_payment' => $pay9A, 'id_payment_method' => $methodId]);

    return [$ledger, $settles($said, $row), $form['saved'], $settles($form['messages'], $row), $status($row)];
});
$onA = $overPayment($money('50.00'), $pay9A, $money('40.00'), $money('20.00'), [$itemOf($pay9A, $P9)]);
$check(
    '[RS16] a failed refund of 50.00 of payment A brought back while the order has 80.00 left but A only 40.00 (20.00 reserved on A): refused by update() under the lock and by the payment form before it, naming A\'s reservation; the row stays failed',
    $R,
    // p262 r8 (class B): update() without the staff mark is refused under the lock naming A's reservation (as before
    // round 6); the payment form, a staff entry point, refuses the revival of a gateway payment's refund with R5-3's
    // sentence at its check.
    [false, [htmlspecialchars($onA, ENT_QUOTES, 'UTF-8')], false, ['R5-3'], 'failed'],
);

// p262 (P2-62, REVIEW-c8 R1): the raise of a pending refund in the books is decided under the lock as a start for its
// increase (it reserved 10.00; 60.00 does not fit the 50.00 the order has left once 20.00 stays reserved): refused.
$reported([$pay10 => [$P10]]);
$R = $isolated(static function () use ($order10, $pay10, $methodId, $status): array {
    $row = (int) PaymentLedger::create(['id_order' => $order10, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '10.00', 'id_refunded_payment' => $pay10, 'id_payment_method' => $methodId]);

    return [$row > 0, PaymentLedger::update($row, ['id_order' => $order10, 'amount' => '60.00']), $status($row)];
});
$check(
    '[RS16] (p262) a pending refund in the books (10.00, it reserves) raised to 60.00 while 50.00 is left once 20.00 stays reserved: decided as a start for the increase under the lock and refused; it stays pending at 10.00',
    $R,
    [true, false, 'pending'],
);

// Two connections: a revival and a new start on the same order, never both.
$P11 = $entry('refund:re_rs' . $run . '_P11', 're_rs' . $run . '_P11', $money('20.00'), '20.00', $code, '2026-10-15 09:40');
$P12 = $entry('refund:re_rs' . $run . '_P12', 're_rs' . $run . '_P12', $money('20.00'), '20.00', $code, '2026-10-15 09:41');
$reported([$pay11 => [$P11], $pay12 => [$P12]]);
$revivalRace = static function (int $orderId, int $paymentId, int $row) use ($typed, $methodId): array {
    return $typed(['id' => $row, 'id_order' => $orderId, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '50.00', 'id_refunded_payment' => $paymentId, 'id_payment_method' => $methodId]);
};
$pre11 = [$poolOf($order11), PaymentLedger::staffRefundReservedRefusal(stored: (object) ['id_order' => $order11, 'payment_type' => 'refund', 'transaction_status' => 'failed'], data: ['transaction_status' => 'refunded', 'amount' => '50.00', 'id_refunded_payment' => $pay11], orderId: $order11)];
$d16a = $whileAnotherBooks($order11, [$refundInsert($pay11, '20.00000000', 're_rs' . $run . '_other11')], static fn () => $revivalRace($order11, $pay11, $failed11));
$check(
    '[RS16] two connections (form): the revival of the failed 50.00 passed its check while 50.00 was left, then waited while another connection wrote a new refund of 20.00; decided again under the lock: refused naming the reservation, so never both and never an over-refund (30.00 left stays reserved)',
    [
        $pre11, str_starts_with($d16a['line'], 'LOCKED '), $d16a['waited'] >= 2.0,
        \is_array($d16a['result']) ? $d16a['result']['saved'] : $d16a['result'],
        \is_array($d16a['result']) ? $d16a['result']['messages'] : [],
        $status($failed11), $orderRefunds($order11), $poolOf($order11),
    ],
    [
        // p262 r6 (R5-3): the form refuses the revival of a gateway payment's refund at its check, before the lock.
        [5000, null], true, false, false,
        [htmlspecialchars(Text::sprintf('COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', $failed11), ENT_QUOTES, 'UTF-8')],
        'failed', [['30.00000000', 'refunded'], ['50.00000000', 'failed'], ['20.00000000', 'refunded']], 3000,
    ],
);
$d16b = $whileAnotherBooks($order12, [$refundInsert($pay12, '20.00000000', 're_rs' . $run . '_other12')], static fn () => $settle($order12, $failed12, ['to_status' => 'completed']));
$check(
    '[RS16] two connections (REST settle): the same race through the REST verb answers 422 with the canonical sentence; the row stays failed, never both',
    [
        str_starts_with($d16b['line'], 'LOCKED '), $d16b['waited'] >= 2.0, $d16b['result'],
        $status($failed12), $orderRefunds($order12), $poolOf($order12),
    ],
    [
        true, true,
        // p262 r6 (R5-3): the REST verb's write (update(), under the lock) answers R5-3's sentence.
        ['class' => \Joomla\CMS\MVC\Controller\Exception\Save::class, 'code' => 422, 'message' => Text::sprintf('COM_ALFA_PAYMENT_REFUND_GATEWAY_SETTLES', $failed12)],
        'failed', [['30.00000000', 'refunded'], ['50.00000000', 'failed'], ['20.00000000', 'refunded']], 3000,
    ],
);
$reported([]);

// [RS17] (c9, review B1) the bundled Standard method's Partial refund is a new refund start like every other.
echo "\n[RS17] the Standard method's Partial refund, through its own action, is decided as every new refund start\n";

// The action page as staff reach it: a POST with a one-time key, the Super User, the plugin's own
// refund_partial_do arm with the amount typed (the plugin reads it from the application's input, as
// refund-amount-suite's plugin arm sets it). Run inside a rolled-back arm, so the key's claim and every
// row written go with it ([RS17] checks the claim is gone).
$page = static function (int $paymentId, string $action, array $extra) use ($app, $superId): array {
    $once = bin2hex(random_bytes(8));
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $app->getInput()->set('amount', $extra['amount'] ?? null);
    $app->loadIdentity(new User($superId));

    try {
        $event = ActionRegistry::resolveActionPage(new Input(['group' => 'alfa-payments', 'payment_id' => $paymentId, 'action' => $action, 'once' => $once] + $extra))['event'];

        // setError() is setSuccess(false) + setMessage(): the message carries the refusal or the success sentence.
        return ['message' => (string) $event->getMessage(), 'success' => (bool) $event->isSuccess(), 'hash' => hash(algo: 'sha256', data: $once)];
    } catch (\Throwable $e) {
        return ['message' => \get_class($e) . ': ' . $e->getMessage(), 'success' => false, 'hash' => hash(algo: 'sha256', data: $once)];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $app->getInput()->set('amount', null);
        $app->loadIdentity(new User(0));
    }
};
$claimed = static fn (string $hash): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_action_once` WHERE key_hash = " . $db->quote($hash))->loadResult();
$P17 = $entry('refund:re_rs' . $run . '_P17', 're_rs' . $run . '_P17', $money('25.00'), '25.00', $code, '2026-10-15 10:00');
$reported([$pay17B => [$P17]]);
$hashes = [];
$R = $isolated(static function () use ($page, $order17, $pay17A, $methodId, $orderRefunds, $poolOf, $remOf, $status, &$hashes): array {
    // Staff record a goodwill refund of 30.00 on the order, linked to no payment.
    PaymentLedger::create([
        'id_order' => $order17, 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => '30.00',
        'id_payment_method' => $methodId, 'refund_reason' => 'refund-reservation-suite: [RS17] a goodwill refund',
    ]);
    $before = [$poolOf($order17), $remOf($pay17A), $orderRefunds($order17)];
    $over = $page($pay17A, 'refund_partial_do', ['amount' => '55.00']);
    $afterOver = $orderRefunds($order17);
    $fits = $page($pay17A, 'refund_partial_do', ['amount' => '45.00']);
    $hashes = [$over['hash'], $fits['hash']];

    return [$before, [$over['success'], $over['message']], $afterOver, $fits['success'], $orderRefunds($order17), $poolOf($order17), $status($pay17A)];
});
$check(
    '[RS17] A 60.00 (Standard), B 40.00 (the stub), a goodwill refund of 30.00 and a pending 25.00 reserved on B: 45.00 may still be refunded, A\'s remainder is 60.00. Standard\'s Partial refund of 55.00 on A is refused with the canonical sentence naming the reservation and writes nothing; 45.00 is booked as a partial refund, A stays completed, nothing is left',
    $R,
    [
        [4500, 6000, [['30.00000000', 'refunded']]],
        [false, Text::sprintf('COM_ALFA_ACTION_REFUSED_REFUND_BLOCKED', $overReserved($money('55.00'), $order17, $money('45.00'), $money('25.00'), [$itemOf($pay17B, $P17)]))],
        [['30.00000000', 'refunded']],
        true, [['30.00000000', 'refunded'], ['45.00000000', 'refunded']], 0, 'completed',
    ],
);
$check('[RS17] the arm\'s one-time keys went with its rollback', array_map($claimed, $hashes), [0, 0]);
$reported([]);

// [RS18] (c9, FIXLIST 19) PaymentLedger::bookedRefundable() is public: the books' figure, ignoring reservations.
echo "\n[RS18] bookedRefundable(): what the books still allow, ignoring the reservations\n";

$booked = new \ReflectionMethod(PaymentLedger::class, 'bookedRefundable');
$bookedOf = static fn (int $orderId) => $booked->isPublic() ? PaymentLedger::bookedRefundable(orderId: $orderId)->getMinorUnits() : 'not public';
$reported([]);
$none = [$bookedOf($order1), $poolOf($order1)];
$reported([$pay1 => [$P1]]);
$held = [$bookedOf($order1), $poolOf($order1)];
$reported([]);
$check(
    '[RS18] public and static; on O1 (100.00, 30.00 settled): with no reservation it equals refundableNow() (70.00); with the pending 20.00 reserved it stays 70.00, higher than refundableNow() (50.00) by exactly that reservation',
    [$booked->isPublic(), $booked->isStatic(), $none, $held, \is_int($held[0]) ? $held[0] - $held[1] : null],
    [true, true, [7000, 7000], [7000, 5000], 2000],
);

// [RS14] the contract the gateways code against.
echo "\n[RS14] the contract\n";

$contractFile = JPATH_ADMINISTRATOR . '/components/com_alfa/src/Plugin/PaymentsPlugin.php';
$contract = is_file($contractFile) ? (string) preg_replace('/\s*\n\s*\*\s*/', ' ', (string) file_get_contents($contractFile)) : '';
$check(
    '[RS14] PaymentsPlugin says: a pending report with an exact amount reserves it order-wide, once per reportId; the block holds for a settled report, an unquantifiable pending one and a malformed entry; one entry per refund at any moment; pending to settled keeps the reportId and is booked once with gateway_moved first, listed no more only after that booking (c9, review M3: the core\'s readers take no money lock); failed or cancelled releases it; a request entry is ended only by the plugin',
    [
        str_contains($contract, 'RESERVES that amount, once per reportId, whichever payment of the order it is on'),
        str_contains($contract, 'A settled report not booked yet, a pending report with no exact amount, and a malformed entry hold the refund block'),
        str_contains($contract, 'ONE entry per refund at any moment'),
        // p262: the contract as amended (P2-63: the reservation; rule 4 retired; no lock across the provider call).
        str_contains($contract, 'keeps its reportId from pending to settled and is booked once through refundPayment() with gateway_moved FIRST, sent outside any transaction of the plugin\'s, and listed no more only after that booking has committed'),
        str_contains($contract, 'releases its reservation when it has one (releaseRefund()): nothing is booked'),
        str_contains($contract, 'A refund REQUEST this site sends is never listed: the core holds it as a reservation in the books, made before the provider is asked (reserveRefund())'),
        str_contains($contract, 'No lock (OrderMoneyLock, a transaction, a row lock) is ever held across a call to the provider'),
    ],
    [true, true, true, true, true, true, true],
);

// [X] the run left nothing.
P251eStubGateway::$reported = [];
unset(ExtensionHelper::$extensions[PluginInterface::class]['p251estub:alfa-payments']);
$check('[X1] no transaction is left open', TransactionState::isOpen($db), false);
$teardown();
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
$check('[X1] every table holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'X1');
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X2] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X3] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[X4] no shop row changed: the stub gateway\'s #__extensions row, the run\'s method and its status were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nrefund-reservation: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

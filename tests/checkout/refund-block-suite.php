<?php

/**
 * The core refund block (2.1.0, P2-51): no new refund starts on an order while a
 * provider has reported a refund on one of its payments that the books do not hold.
 *
 * THE RULE (owner, 13 October 2026). The canonical check is core's, in the refund
 * eligibility path, one answer for every gateway and for the bundled Standard
 * method: PaymentLedger::refundStartRefusal(). Each gateway answers for its own
 * payments through PaymentsPlugin::unbookedProviderRefunds(int $paymentId): array
 * (the agreed contract; the base answers empty). Recording a refund the provider
 * already made is never refused: that is the way out.
 *
 * WHAT IT DRIVES. A stub gateway made by this suite (never shipped, never written
 * to disk: put into Joomla's booted-extension cache under the element 'p251stub',
 * and installed and enabled by a plugin row in this process's own copy of the
 * extensions table, which the shop and every other process never see) reports
 * refunds on its own payment of a fixture order, and reads the books the way a
 * real gateway does (a refund row of that payment under the provider's id ends
 * the report). Then every way a refund starts is asked: the order screen's
 * offer, the action page, the ledger verb, the REST verb, the wallet refund and
 * the credit note paid into the customer's credit; and every way a refund is
 * RECORDED is shown to stay open.
 *
 * [RB9] (re-authored 2026-10-15, 2.1.0 P3-71): a gateway whose answer throws is
 * refused with a fixed, translated sentence naming the plugin; the exception's
 * own text is written to the payments log with the payment id, never shown.
 *
 * Every arm that writes runs inside a transaction that is rolled back. The fixture
 * orders carry the leak census's mark (invfx-...@invalid) and are removed on every
 * exit path. They are paid with a Standard method and placed in a quiet status of
 * the run's own (harness/OwnMethods.php, harness/OwnStatuses.php, in this process's
 * copies of their tables), and the staff verbs act as the run's own Super User
 * (harness/OwnShop.php). [X1] counts every table of the site on a connection of its
 * own (harness/BackgroundTables.php).
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/refund-block-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Plugin\PluginAction;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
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
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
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

echo "The core refund block (P2-51)\n", str_repeat('=', 70), "\n\n";

/**
 * A gateway of this suite's own. It reports what the suite tells it to and reads
 * the books as a real gateway does: a refund row of the payment carrying the
 * reported id ends the report. Its actions declare that they start a refund
 * where the core knows the declaration.
 */
final class P251StubGateway extends PaymentsPlugin
{
    /** @var array<int, list<array>> The provider's reports, per payment id. */
    public static array $reported = [];

    /** @var \Throwable|null What the answer throws, when set. */
    public static ?\Throwable $throws = null;

    /** @var array|null An answer outside the contract, when set. */
    public static ?array $raw = null;

    /** @var list<string> Every action of this gateway that was run. */
    public static array $executed = [];

    public function unbookedProviderRefunds(int $paymentId): array
    {
        if (self::$throws !== null) {
            throw self::$throws;
        }

        if (self::$raw !== null) {
            return self::$raw;
        }

        return array_values(array_filter(
            self::$reported[$paymentId] ?? [],
            static fn (array $refund): bool => PaymentLedger::findLinkedRow(paymentId: $paymentId, type: PaymentLedger::TYPE_REFUND, reference: $refund['id']) === null,
        ));
    }

    public function onGetActions($event): void
    {
        $event->add('view_details', 'Details')->readOnly();
        $refund = $event->add('refund', 'Refund')->mutating();
        $partial = $event->add('refund_partial', 'Partial refund');

        foreach ([$refund, $partial] as $action) {
            if (method_exists($action, 'startsRefund')) {
                $action->startsRefund();
            }
        }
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

/**
 * The REST controller with its JSON:API answer stubbed (it runs after the money
 * is decided and needs an application this CLI has not got).
 */
final class P251RefundProbeOrderopsController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
{
    /** @var string */
    protected $name = 'orders';

    public function displayItem($id = null)
    {
        return $this;
    }
}

// The wording agreed with the payments session: the same sentence in every gateway
// apart from the key prefix (PLG_ALFA_PAYMENTS_<GW>_REFUSE_UNBOOKED_PROVIDER_REFUND).
// Reworded in 2.1.0 (P2-51c): the way out is Record this refund or a resolution, never a row typed by hand.
$agreed = 'the payment provider has reported refunds of payment #%1$d that the books do not hold, each listed with its amount and the time it was reported: %2$s. No new refund is sent until each one is recorded with Record this refund on this payment, or resolved there as reconciled to an existing refund or as a duplicate or invalid report';
// One entry of the list: the provider's refund id, or the report's own reference in brackets when the provider
// gave none; the exact amount, or the provider's figure and currency as stated when there is none.
$listOf = static fn (array $refunds): string => implode('; ', array_map(static fn (array $refund): string => ($refund['id'] ?? '[' . $refund['reportId'] . ']') . ' (' . ($refund['amount']?->format() ?? $refund['providerAmount'] . ' ' . $refund['providerCurrency']) . ', ' . $refund['reportedOn'] . ')', $refunds));

$hasRefusal = method_exists(PaymentLedger::class, 'refundStartRefusal');
$refusalOf = static fn (int $orderId): ?string => $hasRefusal ? PaymentLedger::refundStartRefusal(orderId: $orderId) : 'refundStartRefusal() does not exist';
$blockedOutcome = \defined(PaymentLedger::class . '::OUTCOME_BLOCKED') ? \constant(PaymentLedger::class . '::OUTCOME_BLOCKED') : 'OUTCOME_BLOCKED does not exist';

// ── fixtures ───────────────────────────────────────────────────────────────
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
$quietStatus = OwnStatuses::make($db, 'refund-block quiet');
// The run's own Standard method that maps no order status, in this process's copies of the method tables (OwnMethods),
// before the first fixture; the shipping method engage() asks for is never used.
[$methodId] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'refund-block payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'refund-block carrier', 'params' => []],
);
// The staff verbs act as the run's own Super User, never as a person of the shop.
$superId = OwnShop::superUser($db, 'refund-block');

$standardLogTable = (string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult();

// ── teardown, registered before the first fixture row ───────────────────────
$torn = false;
$orders = [];
$memberMade = 0;
$walletRows = [];
$onceClaims = [];
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
$walletMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_transactions`")->loadResult();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use (&$db, &$p, &$orders, &$memberMade, &$walletRows, &$onceClaims, &$superId, &$userInfoMark, &$walletMark, &$standardLogTable, &$torn, $since): void {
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

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})")->execute());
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

    if ($memberMade > 0) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberMade} AND id > {$walletMark}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$memberMade}")->execute());
        // Its addresses by its id: the account is this run's alone, so every address it holds is the run's.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id_user = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_users` WHERE id_user = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = {$memberMade}")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}users` WHERE id = {$memberMade}")->execute());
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

// The wallet customer: a registered user of this run alone, with no password.
$member = (object) [
    'name' => 'Refund Block Probe', 'username' => 'alfa.refundblock.' . $run,
    'email' => 'invfx-rb-' . $run . '@invalid', 'password' => '', 'block' => 0, 'sendEmail' => 0,
    'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
];
$db->insertObject('#__users', $member, 'id');
$memberMade = (int) ($member->id ?? 0);
$db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$memberMade}, 2)")->execute();

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rbl' . bin2hex(random_bytes(4))) : 0;

$makeOrder = static function (string $tag, int $userId) use ($run, $itemId, $quietStatus, $methodId, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => $userId,
        'customer_is_guest' => $userId > 0 ? 0 : 1,
        'customer_name' => 'Refund Block ' . $tag,
        'customer_email' => 'invfx-rb-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) $shopCurrency->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $quietStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'refund-block-suite',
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

$payStandard = static fn (int $orderId, string $tag): int => (int) PaymentLedger::create([
    'id_order' => $orderId,
    'payment_type' => 'payment',
    'transaction_status' => 'completed',
    'amount' => 20.0,
    'id_payment_method' => $methodId,
    'payment_method' => 'Refund block ' . $tag,
    'transaction_id' => 'RB-' . $run . '-' . $tag,
]);

// A payment of the stub gateway: a completed payment whose recorded method element
// is the stub's, so the core boots the stub for it, as it boots any gateway.
$payStub = static function (int $orderId, string $tag) use ($db, $p, $payStandard): int {
    $id = $payStandard($orderId, $tag);
    $db->setQuery("UPDATE `{$p}alfa_order_payments` SET payment_method_type = 'p251stub', payment_method = 'P2-51 stub gateway' WHERE id = {$id}")->execute();

    return $id;
};

$ready = $itemId > 0 && $quietStatus > 0 && $methodId > 0 && $superId > 0 && $memberMade > 0;

if (!$ready) {
    $check('[RB0] fixtures: this install can host the suite', ['item' => $itemId, 'quiet' => $quietStatus, 'standard' => $methodId, 'super' => $superId, 'member' => $memberMade], 'every value positive');
    $teardown();
    echo "\nrefund-block: {$pass} passed, {$fail} failed\n";

    exit(1);
}

$orderMixed = $makeOrder('mixed', 0);
$standardId = $payStandard($orderMixed, 'S1');
$stubId = $payStub($orderMixed, 'G1');

$orderWallet = $makeOrder('wallet', $memberMade);
$walletRows[] = (int) CustomerCreditLedger::credit($memberMade, 20.0, note: 'refund-block-suite: fixture top-up')->id;
$walletOrderRow = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderWallet}")->loadObject();
$walletRows[] = (int) CustomerCreditLedger::spendOnOrder($walletOrderRow, 20.0)->entry->id;
$walletId = (int) $db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderWallet} AND payment_method_type = 'credit' ORDER BY id DESC", 0, 1)->loadResult();
$stubWalletOrderId = $payStub($orderWallet, 'G2');

$orderOther = $makeOrder('other', 0);
$otherId = $payStandard($orderOther, 'S3');

$stub = new P251StubGateway(['name' => 'p251stub', 'type' => 'alfa-payments', 'params' => '{}']);
$stub->setApplication($app);
ExtensionHelper::$extensions[PluginInterface::class]['p251stub:alfa-payments'] = $stub;
// The core asks a payment plugin only when it is installed and Joomla lists it as enabled for the request: the stub is
// given its own row, enabled and public, named by its element, in this process's copy of the extensions table. The
// list of enabled plugins this process already read is dropped and read again now, under the run's guest identity.
ProcessSeam::insert('extensions', [
    'package_id' => 0, 'name' => 'p251stub', 'type' => 'plugin', 'element' => 'p251stub', 'folder' => 'alfa-payments',
    'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
    'manifest_cache' => '{}', 'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
]);
(new \ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
PluginHelper::getPlugin('alfa-payments');

$status = static fn (int $id): string => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$refunds = static fn (int $id): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$id} AND payment_type = 'refund'")->loadResult();
$orderRefunds = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'refund'")->loadResult();
$walletSum = static fn (): string => (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberMade}")->loadResult();

$check(
    '[RB0] non-vacuous: three fixture orders; the mixed one holds a completed Standard payment and a completed payment of the stub gateway, the wallet one a credit payment and a stub payment, the other a Standard payment; the core boots the stub for its element',
    [
        [$status($standardId), $status($stubId), $status($walletId), $status($stubWalletOrderId), $status($otherId)],
        (string) $db->setQuery("SELECT payment_method_type FROM `{$p}alfa_order_payments` WHERE id = {$stubId}")->loadResult(),
        $app->bootPlugin('p251stub', 'alfa-payments') === $stub,
        AlfaPluginHelper::get()->isAvailable(PluginId::from('alfa-payments', 'p251stub')),
        PaymentLedger::refundableRemainder($standardId)->isPositive() && PaymentLedger::refundableRemainder($walletId)->isPositive(),
    ],
    [['completed', 'completed', 'completed', 'completed', 'completed'], 'p251stub', true, true, true],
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
$offer = static function (int $paymentId) use ($model): array {
    $m = $model();
    $payment = $m->getPaymentData($paymentId);

    return array_map(static fn ($action): string => (string) $action->id, ActionRegistry::getPaymentActions(payment: $payment, order: $m->getItem((int) $payment->id_order)));
};
$refundIds = static fn (array $ids): array => array_values(array_intersect($ids, ['refund', 'refund_partial', 'credit_refund', 'credit_refund_partial']));

$page = static function (int $paymentId, string $action, array $extra = []) use ($app, $superId, $db, &$onceClaims): array {
    $once = bin2hex(random_bytes(8));
    $hash = hash(algo: 'sha256', data: $once);
    $onceClaims[] = $hash;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $app->loadIdentity(new User($superId));

    try {
        $result = ActionRegistry::resolveActionPage(new Input(['group' => 'alfa-payments', 'payment_id' => $paymentId, 'action' => $action, 'once' => $once] + $extra));
        $out = ['message' => (string) $result['event']->getMessage(), 'success' => (bool) $result['event']->isSuccess()];
    } catch (\Throwable $e) {
        $out = ['message' => \get_class($e) . ': ' . $e->getMessage(), 'success' => false];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $app->loadIdentity(new User(0));
    }

    $out['key used'] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$db->getPrefix()}alfa_action_once` WHERE key_hash = " . $db->quote($hash))->loadResult() > 0;

    return $out;
};

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$rest = static function (int $orderId, int $paymentId, array $body) use ($app, $factory, $superId): array {
    $input = new Input([]);
    $input->post->set('id', $orderId);
    $input->post->set('paymentId', $paymentId);
    $input->set('data', $body);
    $controller = new P251RefundProbeOrderopsController([], $factory, $app, $input);
    // The route's ids are read from the POST bag of a POST request, as the API router sets them.
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $app->loadIdentity(new User($superId));

    try {
        $controller->execute('refundPayment');

        return ['class' => '', 'code' => 0, 'message' => ''];
    } catch (\Throwable $e) {
        return ['class' => \get_class($e), 'code' => (int) $e->getCode(), 'message' => $e->getMessage()];
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $app->loadIdentity(new User(0));
    }
};

$noteRefusal = static fn (int $orderId): ?string => CustomerCreditLedger::creditNoteRefusal(
    userId: $memberMade,
    orderId: $orderId,
    currencyId: (int) $shopCurrency->getId(),
    currencyCode: $shopCurrency->getCode(),
    amount: 5.0,
);

// A credit note of the wallet order, issued and not yet paid in: a row of this
// suite's own, written inside the arm that pays it in, so it never outlives it.
$payNoteIn = static function () use ($db, $orderWallet, $shopCurrency, $memberMade, $run): array {
    $note = (object) [
        'doc_type' => 'credit_note', 'status' => 1, 'id_order' => $orderWallet,
        'number_formatted' => 'RB-' . $run, 'id_currency' => (int) $shopCurrency->getId(),
        'currency_scale' => $shopCurrency->getDecimalPlaces(), 'currency_code' => $shopCurrency->getCode(),
        'total_tax_excl' => '5.00000000', 'total_tax_incl' => '5.00000000', 'credit_destination' => 'customer_credit',
    ];
    $db->insertObject('#__alfa_documents', $note, 'id');

    try {
        $entry = CustomerCreditLedger::applyCreditNote(document: $note, userId: $memberMade);

        return ['paid in' => (string) $entry->amount, 'refused' => ''];
    } catch (CreditNoteRefusedException $e) {
        return ['paid in' => '', 'refused' => $e->reason()];
    }
};

// ═══ [RB1] the contract ══════════════════════════════════════════════════════
echo "[RB1] the agreed contract\n";

$answer = method_exists(PaymentsPlugin::class, 'unbookedProviderRefunds') ? new \ReflectionMethod(PaymentsPlugin::class, 'unbookedProviderRefunds') : null;
$check(
    '[RB1] PaymentsPlugin::unbookedProviderRefunds(int $paymentId): array exists in core: public, not static, one int parameter named paymentId with no default, answering an array',
    $answer === null ? null : [
        $answer->getDeclaringClass()->getName(), $answer->isPublic(), $answer->isStatic(), $answer->getNumberOfParameters(),
        $answer->getParameters()[0]->getName(), (string) $answer->getParameters()[0]->getType(), $answer->getParameters()[0]->isDefaultValueAvailable(),
        (string) $answer->getReturnType(),
    ],
    [PaymentsPlugin::class, true, false, 1, 'paymentId', 'int', false, 'array'],
);

$standard = $app->bootPlugin('standard', 'alfa-payments');
$check(
    '[RB1] the bundled Standard method keeps the core default (it has no provider channel) and answers empty for its own payment',
    method_exists($standard, 'unbookedProviderRefunds')
        ? [(new \ReflectionMethod($standard, 'unbookedProviderRefunds'))->getDeclaringClass()->getName(), $standard->unbookedProviderRefunds(paymentId: $standardId)]
        : null,
    [PaymentsPlugin::class, []],
);

$check(
    '[RB1] the refusal is core\'s: PaymentLedger::refundStartRefusal(int $orderId): ?string, PaymentsPlugin::refundStartRefusal() for gateways, and the outcome blocked on the ledger and the plugin base alike',
    [
        $hasRefusal,
        method_exists(PaymentsPlugin::class, 'refundStartRefusal'),
        $blockedOutcome,
        \defined(PaymentsPlugin::class . '::OUTCOME_BLOCKED') ? \constant(PaymentsPlugin::class . '::OUTCOME_BLOCKED') : null,
    ],
    [true, true, 'blocked', 'blocked'],
);

$check(
    '[RB1] the core sentence is the agreed one, word for word, in the shipped en-GB file',
    Text::_('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND'),
    $agreed,
);

$gatewayIni = JPATH_ADMINISTRATOR . '/language/en-GB/plg_alfa-payments_stripe.ini';
$gatewayKeys = is_file($gatewayIni) ? (parse_ini_file($gatewayIni) ?: []) : [];

if (isset($gatewayKeys['PLG_ALFA_PAYMENTS_STRIPE_REFUSE_UNBOOKED_PROVIDER_REFUND'])) {
    $check('[RB1] …and a gateway on this site carries the same sentence', $gatewayKeys['PLG_ALFA_PAYMENTS_STRIPE_REFUSE_UNBOOKED_PROVIDER_REFUND'], $agreed);
} else {
    echo "  note  no gateway on this site carries the agreed key yet; the sentence is compared with the agreed text only\n";
}

$check(
    '[RB1] the Greek file carries the three texts, translated',
    array_map(static fn (string $key): bool => isset(parse_ini_file(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini')[$key]), ['COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND', 'COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', 'COM_ALFA_ACTION_REFUSED_REFUND_BLOCKED']),
    [true, true, true],
);

// ═══ [RB2] the declaration on an action ══════════════════════════════════════
echo "\n[RB2] an action declares that it starts a refund\n";

$plain = new PluginAction(['id' => 'x', 'label' => 'x']);
$check(
    '[RB2] PluginAction::startsRefund(): false until declared, true after, from the constructor too, and carried by toArray()',
    method_exists(PluginAction::class, 'startsRefund')
        ? [$plain->starts_refund, (clone $plain)->startsRefund()->starts_refund, (new PluginAction(['id' => 'y', 'label' => 'y', 'starts_refund' => true]))->starts_refund, array_key_exists('starts_refund', $plain->toArray())]
        : null,
    [false, true, true, true],
);

// ═══ [RB3] nothing reported: everything as before ════════════════════════════
echo "\n[RB3] nothing reported: refunds start as before\n";

P251StubGateway::$reported = [];
$check(
    '[RB3] no refusal on any fixture order',
    [$refusalOf($orderMixed), $refusalOf($orderWallet), $refusalOf($orderOther)],
    [null, null, null],
);
$check(
    '[RB3] Refund and Partial refund offered on the Standard payment, the stub payment and the wallet payment',
    [$refundIds($offer($standardId)), $refundIds($offer($stubId)), $refundIds($offer($walletId))],
    [['refund', 'refund_partial'], ['refund', 'refund_partial'], ['credit_refund', 'credit_refund_partial']],
);
$check('[RB3] a credit note may be paid into the customer\'s credit', $noteRefusal($orderWallet), null);

$R = $isolated(static fn (): array => [
    'ledger' => PaymentLedger::refundPayment($standardId, null, ['reason' => 'refund-block-suite: [RB3]'])['outcome'],
    'rows' => $refunds($standardId),
]);
$check('[RB3] the ledger verb refunds the Standard payment', $R, ['ledger' => PaymentLedger::OUTCOME_OK, 'rows' => 1]);

$R = $isolated(static fn (): array => [$page($standardId, 'refund'), $refunds($standardId), $status($standardId)]);
$check(
    '[RB3] the action page runs the Standard method\'s Refund (non-vacuous for [RB5]: the same request is what the block refuses)',
    [$R[0]['success'], $R[0]['key used'], $R[1], $R[2]],
    [true, true, 1, 'refunded'],
);

$R = $isolated(static fn (): array => [$rest($orderMixed, $standardId, []), $refunds($standardId)]);
$check('[RB3] the REST refund verb refunds it too', [$R[0]['class'], $R[1]], ['', 1]);

$R = $isolated($payNoteIn);
$check('[RB3] a credit note is paid in', [$R['refused'], $R['paid in'] !== ''], ['', true]);

// ═══ [RB4] the provider reports a refund the books do not hold ══════════════
echo "\n[RB4] the provider reports a refund the books do not hold\n";

$reported = ['reportId' => 'rpt-rb' . $run . '-1', 'id' => 're_rb' . $run . '_1', 'amount' => Money::of(5.0, $shopCurrency), 'providerAmount' => '5.00', 'providerCurrency' => $shopCurrency->getCode(), 'reportedOn' => '2026-10-13 14:00', 'status' => 'settled'];
P251StubGateway::$reported = [$stubId => [$reported], $stubWalletOrderId => [$reported]];
$refusalMixed = sprintf($agreed, $stubId, $listOf([$reported]));
$refusalWallet = sprintf($agreed, $stubWalletOrderId, $listOf([$reported]));

$check(
    '[RB4] the refusal names the payment, the provider\'s refund id, its amount and when it was reported, in the agreed words; the order without a report has none',
    [$refusalOf($orderMixed), $refusalOf($orderWallet), $refusalOf($orderOther)],
    [$refusalMixed, $refusalWallet, null],
);
$check(
    '[RB4] the ORDER is the scope: Refund and Partial refund are withheld on the Standard payment of the same order, on the stub payment, and on the wallet payment beside a reporting one; the other order still offers them',
    [$refundIds($offer($standardId)), $refundIds($offer($stubId)), $refundIds($offer($walletId)), $refundIds($offer($otherId))],
    [[], [], [], ['refund', 'refund_partial']],
);
$check(
    '[RB4] actions that start no refund stay: details, logs, Record a dispute',
    array_values(array_intersect($offer($standardId), ['view_details', 'view_logs', ActionRegistry::DISPUTE_PREFIX . 'record'])),
    ['view_details', 'view_logs', ActionRegistry::DISPUTE_PREFIX . 'record'],
);
$check(
    '[RB4] the money rules are untouched: what the order and each payment may still refund reads the same with or without the report',
    [PaymentLedger::refundableNow($orderMixed)->getAmount(), PaymentLedger::refundableRemainder($standardId)->getAmount(), PaymentLedger::refundableRemainder($stubId)->getAmount()],
    (static function () use ($orderMixed, $standardId, $stubId): array {
        $saved = P251StubGateway::$reported;
        P251StubGateway::$reported = [];
        $figures = [PaymentLedger::refundableNow($orderMixed)->getAmount(), PaymentLedger::refundableRemainder($standardId)->getAmount(), PaymentLedger::refundableRemainder($stubId)->getAmount()];
        P251StubGateway::$reported = $saved;

        return $figures;
    })(),
);

// ═══ [RB5] the action page refuses before any plugin runs ════════════════════
echo "\n[RB5] the action page\n";

$pageRefusal = static fn (string $refusal): string => Text::sprintf('COM_ALFA_ACTION_REFUSED_REFUND_BLOCKED', $refusal);
$untouchedMixed = static fn (): array => ['refund rows' => $orderRefunds($orderMixed), 'standard' => $status($standardId), 'stub' => $status($stubId)];

foreach ([[$standardId, 'refund', []], [$standardId, 'refund_partial', []], [$standardId, 'refund_partial_do', ['amount' => '1.00']], [$stubId, 'refund', []], [$stubId, 'refund_partial_do', ['amount' => '1.00']]] as [$paymentId, $action, $extra]) {
    P251StubGateway::$executed = [];
    $R = $isolated(static fn (): array => [$page($paymentId, $action, $extra), $untouchedMixed(), P251StubGateway::$executed]);
    $check(
        "[RB5] {$action} on payment " . ($paymentId === $stubId ? 'of the stub gateway' : 'of the Standard method') . ': refused with the reason, the one-time key unused, no plugin run, nothing written',
        [$R[0]['message'], $R[0]['success'], $R[0]['key used'], $R[2], $R[1]],
        [$pageRefusal($refusalMixed), false, false, [], ['refund rows' => 0, 'standard' => 'completed', 'stub' => 'completed']],
    );
}

foreach ([['credit_refund', []], ['credit_refund_partial_do', ['amount' => '1.00']]] as [$action, $extra]) {
    $R = $isolated(static fn (): array => [$page($walletId, $action, $extra), $refunds($walletId), $walletSum()]);
    $check(
        "[RB5] {$action} on the wallet payment: refused with the reason, nothing returned to the customer's credit",
        [$R[0]['message'], $R[0]['key used'], $R[1], $R[2]],
        [$pageRefusal($refusalWallet), false, 0, $walletSum()],
    );
}

$R = $isolated(static fn (): array => [$page($otherId, 'refund'), $refunds($otherId)]);
$check('[RB5] the other order\'s Refund still runs', [$R[0]['success'], $R[1]], [true, 1]);

// ═══ [RB6] the ledger verb ═══════════════════════════════════════════════════
echo "\n[RB6] the ledger verb\n";

$R = $isolated(static fn (): array => [PaymentLedger::refundPayment($standardId, null, ['reason' => 'refund-block-suite: [RB6]']), $untouchedMixed()]);
$check(
    '[RB6] a refund no provider has moved is refused: outcome blocked, the agreed reason, nothing written',
    [$R[0]['outcome'], $R[0]['reason'], $R[0]['refund_id'], $R[1]],
    [$blockedOutcome, $refusalMixed, 0, ['refund rows' => 0, 'standard' => 'completed', 'stub' => 'completed']],
);

$R = $isolated(static fn (): array => [PaymentLedger::refundPayment($walletId, null, ['reason' => 'refund-block-suite: [RB6] wallet']), $refunds($walletId), $walletSum()]);
$check('[RB6] the wallet refund is refused the same way, and the customer\'s credit is unchanged', [$R[0]['outcome'], $R[0]['reason'], $R[1], $R[2]], [$blockedOutcome, $refusalWallet, 0, $walletSum()]);

$R = $isolated(static fn (): array => [PaymentLedger::refundPayment($stubId, Money::of(1.0, $shopCurrency), ['transaction_id' => 'cash-rb' . $run, 'reason' => 'refund-block-suite: [RB6] a refund by hand under another reference']), $refunds($stubId)]);
$check('[RB6] a refund by hand under another reference is a new refund: refused', [$R[0]['outcome'], $R[1]], [$blockedOutcome, 0]);

$R = $isolated(static fn (): array => [
    PaymentLedger::refundPayment($stubId, Money::of(2.0, $shopCurrency), ['gateway_moved' => true, 'transaction_id' => 're_rb' . $run . '_moved', 'reason' => 'refund-block-suite: [RB6] moved at the provider']),
    $refunds($stubId),
    $refusalOf($orderMixed),
]);
$check(
    '[RB6] RECORDING money a provider already moved is never refused (gateway_moved): written, and the reported refund still blocks',
    [$R[0]['outcome'], $R[1], $R[2]],
    [PaymentLedger::OUTCOME_OK, 1, $refusalMixed],
);

// 2.1.0 fix round (P2-51d, owner ruling O5): only money a provider already moved passes the block. A refund
// recorded by hand under the reported provider id, without gateway_moved, is a new refund and waits; the way out
// is Record this refund (record-refund-suite) or the gateway's own booking of what the provider did.
$R = $isolated(static fn (): array => [
    PaymentLedger::refundPayment($stubId, Money::of(5.0, $shopCurrency), ['transaction_id' => $reported['id'], 'reason' => 'refund-block-suite: [RB6] the reported refund recorded by hand']),
    $refunds($stubId),
    $refusalOf($orderMixed),
]);
$check(
    '[RB6] a refund recorded by hand under the reported provider id, without gateway_moved, is a new refund: refused with the agreed reason, nothing written, the block holds',
    [$R[0]['outcome'], $R[0]['reason'], $R[1], $R[2]],
    [$blockedOutcome, $refusalMixed, 0, $refusalMixed],
);

$R = $isolated(static function () use ($stubId, $standardId, $orderMixed, $shopCurrency, $reported, $refunds, $refusalOf, $offer, $refundIds): array {
    $recorded = PaymentLedger::refundPayment($stubId, Money::of(5.0, $shopCurrency), ['gateway_moved' => true, 'transaction_id' => $reported['id'], 'reason' => 'refund-block-suite: [RB6] the gateway booked the reported refund']);

    return [
        $recorded['outcome'],
        $refusalOf($orderMixed),
        $refundIds($offer($standardId)),
        PaymentLedger::refundPayment($standardId, null, ['reason' => 'refund-block-suite: [RB6] after the way out'])['outcome'],
        [$refunds($stubId), $refunds($standardId)],
    ];
});
$check(
    '[RB6] the way out: the reported refund booked as money the provider moved (gateway_moved) under the provider\'s id is written, the books then hold it, the block lifts, Refund is offered again and a refund starts',
    $R,
    [PaymentLedger::OUTCOME_OK, null, ['refund', 'refund_partial'], PaymentLedger::OUTCOME_OK, [1, 1]],
);

$R = $isolated(static fn (): array => [PaymentLedger::refundPayment($otherId, null, ['reason' => 'refund-block-suite: [RB6] other order']), $refunds($otherId)]);
$check('[RB6] the other order refunds as before', [$R[0]['outcome'], $R[1]], [PaymentLedger::OUTCOME_OK, 1]);

// ═══ [RB7] the REST verb ═════════════════════════════════════════════════════
echo "\n[RB7] the REST refund verb\n";

$R = $isolated(static fn (): array => [$rest($orderMixed, $standardId, []), $untouchedMixed()]);
$check(
    '[RB7] 409 with the agreed reason, nothing written',
    [$R[0]['class'], $R[0]['code'], $R[0]['message'], $R[1]],
    [Save::class, 409, $refusalMixed, ['refund rows' => 0, 'standard' => 'completed', 'stub' => 'completed']],
);

// ═══ [RB8] the credit note paid into the customer's credit ══════════════════
echo "\n[RB8] a credit note paid into the customer's credit\n";

$check('[RB8] before a number is drawn: refused with the reason', $noteRefusal($orderWallet), $refusalWallet);
$R = $isolated($payNoteIn);
$check('[RB8] when it is paid in: refused with the reason under the order lock, nothing paid in', [$R['refused'], $R['paid in'], $walletSum()], [$refusalWallet, '', $walletSum()]);

// ═══ [RB9] an answer that cannot be read refuses ═════════════════════════════
echo "\n[RB9] an answer that cannot be read\n";

// Re-authored 2026-10-15 (2.1.0, P3-71): the reason staff see is a fixed, translated
// sentence naming the plugin; the exception's own text goes to the payments log
// (com_alfa.payments) with the payment id, never onto the screen. The refusal itself
// is unchanged.
$thrown = 'the stub provider log cannot be read at /var/secret/provider.log';
$pluginFailed = Text::sprintf('COM_ALFA_REFUND_REPORTS_PLUGIN_FAILED', 'p251stub');
$paymentsLog = [];
Log::addLogger(
    ['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$paymentsLog): void {
        $paymentsLog[] = ['priority' => $entry->priority, 'message' => (string) $entry->message];
    }],
    Log::ALL,
    ['com_alfa.payments'],
);
P251StubGateway::$throws = new \RuntimeException($thrown);
$unread = Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $stubId, $pluginFailed);
$refusalThrown = $refusalOf($orderMixed);
$check(
    '[RB9] a gateway whose answer throws refuses, saying so in a fixed sentence that names the plugin (nothing shows the books hold every refund it reported)',
    [$refusalThrown, $refundIds($offer($standardId)), $isolated(static fn (): string => PaymentLedger::refundPayment($standardId, null, [])['outcome'])],
    [$unread, [], $blockedOutcome],
);
$check(
    '[RB9] the order screen\'s list of unread reports carries the same fixed sentence for that payment, and neither it nor the refusal shows the exception\'s own text',
    [PaymentLedger::unbookedProviderRefunds($orderMixed)['unread'], str_contains((string) $refusalThrown, $thrown), str_contains((string) $refusalThrown, 'RuntimeException')],
    [[$stubId => $pluginFailed], false, false],
);
$logged = array_values(array_filter($paymentsLog, static fn (array $entry): bool => str_contains($entry['message'], $thrown)));
$check(
    '[RB9] the exception is written to the payments log as an error, with the payment id, the plugin, its class and its own text',
    [$logged !== [], array_values(array_unique(array_map(static fn (array $entry): int => $entry['priority'], $logged))), $logged === [] ? '' : $logged[0]['message']],
    [true, [Log::ERROR], sprintf('Payment #%d: the p251stub payment plugin failed while reporting its provider refunds (RuntimeException): %s', $stubId, $thrown)],
);
$check(
    '[RB9] the fixed sentence is translated: en-GB and el-GR carry it, each with the plugin as its one placeholder',
    array_map(static function (string $tag): ?int {
        $text = parse_ini_file(JPATH_ADMINISTRATOR . '/language/' . $tag . '/com_alfa.ini')['COM_ALFA_REFUND_REPORTS_PLUGIN_FAILED'] ?? null;

        return $text === null ? null : preg_match_all('/%(?:\d+\$)?[sd]/', $text);
    }, ['en-GB', 'el-GR']),
    [1, 1],
);
P251StubGateway::$throws = null;
P251StubGateway::$raw = [['id' => 're_rb' . $run . '_x']];
$check(
    '[RB9] an answer outside the agreed shape refuses the same way',
    $refusalOf($orderMixed),
    Text::sprintf('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', $stubId, 'report ?: no reportId, no amount, no providerAmount, no providerCurrency, no reportedOn, no status'),
);
P251StubGateway::$raw = null;
$check(
    '[RB9] the unread text is translated, and an amount the order\'s currency cannot carry prints as the provider stated it',
    [Text::_('COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD') !== 'COM_ALFA_REFUSE_UNBOOKED_PROVIDER_REFUND_UNREAD', (static function () use ($stubId, $orderMixed, $refusalOf, $agreed, $listOf): bool {
        $unknown = ['reportId' => 'rpt-unknown', 'id' => 're_unknown', 'amount' => null, 'providerAmount' => '100.00', 'providerCurrency' => 'USD', 'reportedOn' => '2026-10-13 15:00', 'status' => 'settled'];
        $saved = P251StubGateway::$reported;
        P251StubGateway::$reported = [$stubId => [$unknown]];
        $said = $refusalOf($orderMixed);
        P251StubGateway::$reported = $saved;

        return $said === sprintf($agreed, $stubId, $listOf([$unknown])) && str_contains((string) $said, 're_unknown (100.00 USD, 2026-10-13 15:00)');
    })()],
    [true, true],
);

// ═══ [RB10] several reports, several payments ════════════════════════════════
echo "\n[RB10] several reports\n";

$second = ['reportId' => 'rpt-rb' . $run . '-2', 'id' => 're_rb' . $run . '_2', 'amount' => Money::of(1.5, $shopCurrency), 'providerAmount' => '1.50', 'providerCurrency' => $shopCurrency->getCode(), 'reportedOn' => '2026-10-13 14:30', 'status' => 'settled'];
P251StubGateway::$reported = [$stubId => [$reported, $second]];
$check(
    '[RB10] every reported refund is listed, oldest first, in the gateway\'s order',
    $refusalOf($orderMixed),
    sprintf($agreed, $stubId, $listOf([$reported, $second])),
);
P251StubGateway::$reported = [];

// ═══ [X] the run left nothing ═════════════════════════════════════════════════
unset(ExtensionHelper::$extensions[PluginInterface::class]['p251stub:alfa-payments']);
$teardown();
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
$check('[X1] every table holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'X1');
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X2] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X3] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[SH] no shop row was changed: the stub\'s plugin row, the run\'s method and its status lived in this process only', ProcessSeam::untouched(), []);

echo "\nrefund-block: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

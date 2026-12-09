<?php

/**
 * A payment's refunded state follows the refunds still standing (2.1.0, P2-51d).
 *
 * THE RULE (owner, 13 October 2026). A payment that a refund made refunded must not stay
 * refunded once that refund is failed or cancelled. When a refund row turns failed or
 * cancelled through the ledger's refund-status path (update() for staff: the order's
 * payment form and the REST settle verb; updateIfStatus() for a gateway), the payment it
 * returns money from is re-evaluated under the order's lock against the refunds still
 * standing, with the one definition the flip to refunded is decided by (the settled
 * refunds against the payment, net of their reversals): refunded -> completed only when
 * they no longer cover it; no new status. The change is audited on the order's timeline
 * (automatic, because a refund became failed or cancelled); what the refunded state set
 * off earlier (the order's status, stock, downloads, emails) is not reversed, and the
 * order screen warns staff to review it. The five regression cases of the ruling:
 *   [RE1] full refund -> refunded -> refund failed -> completed (the payment form);
 *   [RE2] full refund -> refunded -> refund cancelled -> completed (the REST settle verb);
 *   [RE4] several refunds: one fails while the rest still cover the payment -> stays
 *         refunded; one fails and the rest do not -> completed;
 *   [RE5] after the re-evaluation a valid new refund is booked normally;
 *   [RE6] a repeated failed or cancelled write is idempotent: no second change, no second
 *         audit entry.
 * And: [RE3] a gateway's compare-and-set path; [RE7] nothing the refunded state set off is
 * reversed (the payment method's status map does not run); [RE8] the warning on the order
 * screen; [RE9] a refund to the customer's credit, cancelled: the payment is collected
 * again and the credit returned for it comes back; [RE10] a recorded reversal reopens the
 * payment through the same re-evaluation (unchanged behaviour).
 *
 * A SETTLED REFUND NEVER GOES BACK (owner, 14 October 2026). A refund that has settled
 * (refunded or completed) cannot be set back to pending or authorized through any canonical
 * edit path; it is refused server-side with a clear message for the administrator, and the
 * payment form does not offer those statuses for it. Failed and cancelled stay allowed and
 * re-evaluate the payment. [RE12], the ruling's five cases: settled -> pending refused;
 * settled -> authorized refused; settled -> failed allowed and re-evaluated; settled ->
 * cancelled allowed and re-evaluated; no other door (the REST settle verb, the ledger's
 * update(), its bookkeeping write, the builder, a gateway's compare-and-set) lets it through.
 *
 * Every arm that writes runs inside a transaction that is rolled back. The fixture orders
 * carry the leak census's mark (invfx-...@invalid); the two payment methods, the three order
 * statuses and the customer are the run's own; all are removed on every exit path; the suite
 * censuses itself. The Greek texts are read from the file the package ships: from the
 * package itself when the run names it (ALFA_PACKAGE: the package zip, or the folder it was
 * unpacked into), otherwise from the copy Joomla installed from it (only where Greek is
 * installed).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/refund-reevaluation-suite.php
 *   cd <docroot> && ALFA_PACKAGE=<the package zip> php administrator/components/com_alfa/tests/checkout/refund-reevaluation-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LedgerSingles.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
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

echo "A payment's refunded state follows the refunds still standing (P2-51d)\n\n";

$event = 'payment.refund_reevaluated';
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

// Three quiet order statuses of the run's own, with the same stock claim (made below, once
// the teardown that removes them is registered; the site's own statuses are never relied
// on): the order starts in the first; the run's mapped method moves it to the second when a
// payment turns refunded and would move it to the third when one turns completed. None
// issues, grants, notifies or asks a payment.
$statuses = [];
$statusNameTables = array_values(array_filter(['alfa_orders_statuses_en_gb', 'alfa_orders_statuses_el_gr'], static fn (string $t): bool => (string) $db->setQuery("SHOW TABLES LIKE '{$p}{$t}'")->loadResult() !== ''));
$superId = 0;

foreach ($db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 ORDER BY id", 0, 50)->loadColumn() ?: [] as $candidate) {
    if (AlfaHelper::can(section: 'orders', action: 'edit', user: new User((int) $candidate))) {
        $superId = (int) $candidate;

        break;
    }
}

$standardLogTable = (string) $db->setQuery("SHOW TABLES LIKE '{$p}alfa_payments_standard_logs'")->loadResult();

// Teardown, registered before the first fixture row.
$torn = false;
$orders = [];
$methods = [];
$memberMade = 0;
$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
$walletMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_transactions`")->loadResult();
$nameTables = array_values(array_filter(['alfa_payments_en_gb', 'alfa_payments_el_gr'], static fn (string $t): bool => (string) $db->setQuery("SHOW TABLES LIKE '{$p}{$t}'")->loadResult() !== ''));
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$teardown = static function () use (&$db, &$p, &$orders, &$methods, &$statuses, &$memberMade, &$userInfoMark, &$walletMark, &$standardLogTable, &$torn, $nameTables, $statusNameTables, $since): void {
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

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $t) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$t}` WHERE id_order IN ({$list})")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id_order IN ({$list})")->execute());
        $keys = implode(',', array_map(static fn (int $id): string => $db->quote('order:' . $id), $owned));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN ({$keys})")->execute());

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

    foreach (array_values(array_unique(array_map('intval', $methods))) as $methodId) {
        foreach ($nameTables as $t) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$t}` WHERE id_payment = {$methodId}")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_payments` WHERE id = {$methodId}")->execute());
    }

    // The run's statuses, once no order of the run is in one.
    foreach (array_values(array_unique(array_map('intval', $statuses))) as $statusId) {
        foreach ($statusNameTables as $t) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$t}` WHERE id_orderstatus = {$statusId}")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders_statuses` WHERE id = {$statusId}")->execute());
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

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    $torn = !$failed;
};

register_shutdown_function($teardown);

$tables = ['alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_activity_log', 'alfa_user_info',
    'alfa_payments', 'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions', 'alfa_documents',
    'alfa_notifications', 'alfa_users', 'users', 'user_usergroup_map'];

foreach ($nameTables as $t) {
    $tables[] = $t;
}

$tables[] = 'alfa_orders_statuses';

foreach ($statusNameTables as $t) {
    $tables[] = $t;
}

if ($standardLogTable !== '') {
    $tables[] = 'alfa_payments_standard_logs';
}

$census = static function () use ($db, $p, $tables): array {
    $counts = [];

    foreach ($tables as $t) {
        $counts[$t] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$t}`")->loadResult();
    }

    return $counts;
};

$before = $census();

// The run's two payment methods (Standard, unpublished: no checkout offers them): one with
// no status map, one that moves the order when a payment turns refunded or completed.
$makeMethod = static function (string $tag, array $params) use ($db, $nameTables, $run, &$methods): int {
    $method = (object) ['type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => json_encode($params), 'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 0];
    $db->insertObject('#__alfa_payments', $method, 'id');
    $methods[] = (int) $method->id;

    foreach ($nameTables as $t) {
        $name = (object) ['id_payment' => (int) $method->id, 'name' => 'Refund re-evaluation ' . $tag . ' ' . $run, 'description' => ''];
        $db->insertObject('#__' . $t, $name);
    }

    return (int) $method->id;
};

// The run's three statuses (disposable; the teardown removes them and their names).
$makeStatus = static function (string $tag) use ($db, $run, $statusNameTables, &$statuses): int {
    $row = (object) [
        'color' => '#ffffff', 'bg_color' => '#6c757d', 'stock_operation' => 0, 'is_initial' => 0, 'is_cancelled' => 0,
        'is_completed' => 0, 'notify_customer' => 0, 'email_layout_customer' => 'emails.order.default',
        'email_layout_admin' => 'emails.order.default', 'issues_delivery_note' => 0, 'attach_document_pdf' => 0,
        'requires_paid' => 0, 'allow_unpaid_exception' => 0, 'grants_downloads' => 0, 'documents_require_paid' => 0,
        'state' => 1, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'), 'modified_by' => 0, 'ordering' => 0,
    ];
    $db->insertObject('#__alfa_orders_statuses', $row, 'id');
    $statuses[] = (int) $row->id;

    foreach ($statusNameTables as $t) {
        $name = (object) ['id_orderstatus' => (int) $row->id, 'name' => 'Refund re-evaluation ' . $tag . ' ' . $run, 'name_customer' => 'Refund re-evaluation ' . $tag];
        $db->insertObject('#__' . $t, $name);
    }

    return (int) $row->id;
};
$startStatus = $makeStatus('start');
$refundedStatus = $makeStatus('refunded');
$completedStatus = $makeStatus('completed');
$three = [$startStatus, $refundedStatus, $completedStatus];

// The product of the run's own that the fixture orders name: it sells and moves no stock (no stock of its own).
$itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'rre' . bin2hex(random_bytes(4))) : 0;

$ready = $itemId > 0 && $startStatus > 0 && $superId > 0;

if (!$ready) {
    $check('[RE0] fixtures: this install can host the suite', ['item' => $itemId, 'three quiet statuses of one stock claim' => $three, 'super' => $superId], 'every value positive');
    $teardown();
    echo "\nrefund-reevaluation: {$pass} passed, {$fail} failed\n";

    exit(1);
}

$plainMethod = $makeMethod('plain', []);
$mappedMethod = $makeMethod('mapped', ['status_on_refunded' => (string) $refundedStatus, 'status_on_completed' => (string) $completedStatus]);

// The wallet customer: a registered user of this run alone, with no password.
$member = (object) [
    'name' => 'Refund Reevaluation Probe', 'username' => 'alfa.refundreeval.' . $run,
    'email' => 'invfx-re-' . $run . '@invalid', 'password' => '', 'block' => 0, 'sendEmail' => 0,
    'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
];
$db->insertObject('#__users', $member, 'id');
$memberMade = (int) ($member->id ?? 0);
$db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$memberMade}, " . OwnShop::registeredGroup() . ")")->execute();

$makeOrder = static function (string $tag, int $methodId, int $userId = 0) use ($run, $itemId, $startStatus, $shopCurrency, &$orders): int {
    $made = OrderCreator::create(draft: [
        'id_user' => $userId,
        'customer_is_guest' => $userId > 0 ? 0 : 1,
        'customer_name' => 'Refund Reevaluation ' . $tag,
        'customer_email' => 'invfx-re-' . $run . '-' . strtolower($tag) . '@invalid',
        'id_currency' => (int) $shopCurrency->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $startStatus,
        'id_payment_method' => $methodId,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => 'refund-reevaluation-suite',
        'deduct_stock' => false,
        'lines' => [[
            'id_item' => $itemId,
            'quantity' => 1,
            'total_price_tax_excl' => 40.0,
            'total_price_tax_incl' => 40.0,
        ]],
    ]);
    $orders[] = (int) $made->orderId;

    return (int) $made->orderId;
};

$orderA = $makeOrder('a', $plainMethod);
$orderM = $makeOrder('m', $mappedMethod);
$orderW = $makeOrder('w', $plainMethod, $memberMade);

// The customer's credit pays 20.00 of the wallet order (outside every rolled-back arm:
// the credit ledger owns its transactions).
CustomerCreditLedger::credit($memberMade, 20.0, note: 'refund-reevaluation-suite: fixture top-up');
CustomerCreditLedger::spendOnOrder($db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderW}")->loadObject(), 20.0);
$walletPayment = (int) $db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = {$orderW} AND payment_method_type = 'credit' ORDER BY id DESC", 0, 1)->loadResult();
$walletSum = static fn (): string => (string) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberMade}")->loadResult();

$isolated = static function (callable $arm) use ($db) {
    $db->transactionStart(false);

    try {
        return $arm();
    } finally {
        $db->transactionRollback(false);
    }
};

$money = static fn (string $amount): Money => Money::of($amount, $shopCurrency);
$pay = static fn (int $orderId, string $amount, int $methodId, string $tag): int => (int) PaymentLedger::create([
    'id_order' => $orderId,
    'payment_type' => 'payment',
    'transaction_status' => 'completed',
    'amount' => $amount,
    'id_payment_method' => $methodId,
    'payment_method' => 'Refund re-evaluation ' . $tag,
    'transaction_id' => 'RE-' . $run . '-' . $tag,
]);
$status = static fn (int $id): string => (string) $db->setQuery("SELECT transaction_status FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$orderStatus = static fn (int $orderId): int => (int) $db->setQuery("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult();
$remainder = static fn (int $paymentId): string => PublishedDecimal::money(money: PaymentLedger::refundableRemainder($paymentId));
$entries = static fn (int $orderId): array => array_map(
    static function (object $row): array {
        $context = json_decode((string) $row->context, true) ?: [];

        return ['payment' => (int) $row->entity_id, 'refund' => $context['id_refund'] ?? null, 'status' => $context['refund_status'] ?? null,
            'standing' => $context['refunds_standing'] ?? null, 'amount' => $context['payment_amount'] ?? null, 'changes' => $context['changes'] ?? null,
            'summary' => (string) $row->summary];
    },
    $db->setQuery("SELECT entity_id, context, summary FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = " . $db->quote($event) . ' ORDER BY id')->loadObjectList() ?: [],
);
$statusMoves = static fn (int $orderId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event LIKE 'order.status%'")->loadResult();
$refundRow = static fn (int $paymentId): array => array_map(static fn (array $r): array => [$r['amount'], $r['transaction_status'], $r['refund_type']], $db->setQuery(
    "SELECT amount, transaction_status, refund_type FROM `{$p}alfa_order_payments` WHERE id_refunded_payment = {$paymentId} AND payment_type = 'refund' ORDER BY id",
)->loadAssocList() ?: []);

// The order's payment form, as the order screen's payment popup saves it (staff).
$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$form = static function (array $data) use ($app, $model, $superId): array {
    $app->getMessageQueue(true);
    $app->loadIdentity(new User($superId));

    try {
        $saved = $model()->saveOrderPayment($data);
    } catch (\Throwable $e) {
        $saved = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $app->loadIdentity(new User(0));
    }

    return ['saved' => $saved, 'messages' => array_map(static fn (array $m): string => (string) $m['message'], $app->getMessageQueue(true))];
};

// The REST settle verb, with its JSON:API answer stubbed (it runs after the books are decided).
final class P251dSettleProbeController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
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
    $controller = new P251dSettleProbeController([], $factory, $app, $input);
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

// A full refund of a fresh 20.00 payment of the order: the payment refunded, its refund row.
$refunded = static function (int $orderId, int $methodId, string $tag) use ($pay): array {
    $paymentId = $pay($orderId, '20.00', $methodId, $tag);
    $refund = PaymentLedger::refundPayment($paymentId, null, ['reason' => 'refund-reevaluation-suite: ' . $tag]);

    return [$paymentId, (int) $refund['refund_id'], $refund['outcome']];
};

$check(
    '[RE0] non-vacuous: three orders of the run, a 20.00 credit payment of the wallet one, the run\'s two methods (one moves the order on refunded and on completed), three quiet statuses of one stock claim',
    [$status($walletPayment), $walletPayment > 0, \count(array_unique([$startStatus, $refundedStatus, $completedStatus])), json_decode((string) $db->setQuery("SELECT params FROM `{$p}alfa_payments` WHERE id = {$mappedMethod}")->loadResult(), true)],
    ['completed', true, 3, ['status_on_refunded' => (string) $refundedStatus, 'status_on_completed' => (string) $completedStatus]],
);

// [RE1] full refund -> refunded -> refund failed (staff, the payment form) -> completed.
echo "\n[RE1] a full refund marked failed in the payment form\n";

$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $form, $remainder, $entries, $refundRow): array {
    [$payment, $refund, $outcome] = $refunded($orderA, $plainMethod, 're1');
    $before = $status($payment);
    $saved = $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'failed'])['saved'];

    return [[$outcome, $before], $saved, $status($payment), $refundRow($payment), $remainder($payment), $entries($orderA), $payment, $refund];
});
[, , , , , , $p1, $r1] = $R;
$check('[RE1] the full refund made the payment refunded', $R[0], [PaymentLedger::OUTCOME_OK, 'refunded']);
$check(
    '[RE1] marked failed: the refund row is kept as failed history, the payment is completed again and its whole amount refundable again',
    [$R[1], $R[2], $R[3], $R[4]],
    [true, 'completed', [['20.00000000', 'failed', 'full']], '20.00'],
);
$check(
    '[RE1] audited on the order\'s timeline once: the payment, the refund that became failed, the refunds still standing and the payment\'s amount, refunded -> completed, said to be automatic and not to reverse earlier effects',
    array_map(static fn (array $e): array => array_diff_key($e, ['summary' => 1]) + ['said' => str_contains($e['summary'], 'automatically') && str_contains($e['summary'], 'refund #' . $r1 . ' became failed') && str_contains($e['summary'], 'not reversed')], $R[5]),
    [['payment' => $p1, 'refund' => $r1, 'status' => 'failed', 'standing' => '0.00', 'amount' => '20.00', 'changes' => ['transaction_status' => ['from' => 'refunded', 'to' => 'completed']], 'said' => true]],
);

// [RE2] full refund -> refunded -> refund cancelled (the REST settle verb) -> completed.
echo "\n[RE2] a full refund cancelled through the REST settle verb\n";

$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $settle, $entries): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're2');
    $answer = $settle($orderA, $refund, ['to_status' => 'cancelled']);

    return [$answer['class'], $status($refund), $status($payment), array_map(static fn (array $e): array => [$e['payment'] === $payment, $e['refund'] === $refund, $e['status']], $entries($orderA))];
});
$check('[RE2] cancelled: the refund row cancelled, the payment completed again, audited once', $R, ['', 'cancelled', 'completed', [[true, true, 'cancelled']]]);

// [RE3] a gateway's compare-and-set path.
echo "\n[RE3] a gateway marks the settled refund failed (compare-and-set)\n";

$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $entries): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're3');
    $verdict = PaymentLedger::updateIfStatus($refund, ['id_order' => $orderA, 'transaction_status' => 'failed'], 'refunded');

    return [$verdict, $status($refund), $status($payment), \count($entries($orderA))];
});
$check('[RE3] updateIfStatus() refunded -> failed: written once, the payment completed again, audited once', $R, [PaymentLedger::WRITE_OK, 'failed', 'completed', 1]);

// [RE4] several refunds: the decision is on the refunds still standing.
echo "\n[RE4] several refunds: the refunds still standing decide\n";

$R = $isolated(static function () use ($pay, $orderA, $plainMethod, $status, $form, $entries, $run): array {
    $payment = $pay($orderA, '20.00', $plainMethod, 're4a');
    // A refund the provider has accepted but not settled. p262 (P2-62): it reserves its 5.00 on the payment.
    $pending = (int) PaymentLedger::create(['id_order' => $orderA, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '5.00', 'id_refunded_payment' => $payment, 'id_payment_method' => $plainMethod, 'payment_method' => 'Refund re-evaluation pending', 'transaction_id' => 'pend-' . $run]);
    $full = PaymentLedger::refundPayment($payment, null, ['reason' => 'refund-reevaluation-suite: re4a full'])['outcome'];
    $before = $status($payment);
    $saved = $form(['id' => $pending, 'id_order' => $orderA, 'transaction_status' => 'failed'])['saved'];

    return [$full, $before, $saved, $status($pending), $status($payment), \count($entries($orderA))];
});
$check(
    '[RE4] (p262) a pending refund of 5.00 reserves on its payment, so "the remainder" refunds 15.00 (partial): the payment stays completed; the pending refund then fails: the payment is not moved, nothing is recorded',
    $R,
    [PaymentLedger::OUTCOME_OK, 'completed', true, 'failed', 'completed', 0],
);
$R = $isolated(static function () use ($pay, $orderA, $plainMethod, $status, $form, $entries, $remainder, $money): array {
    $payment = $pay($orderA, '20.00', $plainMethod, 're4b');
    $first = (int) PaymentLedger::refundPayment($payment, $money('10.00'), ['reason' => 'refund-reevaluation-suite: re4b first half'])['refund_id'];
    $second = PaymentLedger::refundPayment($payment, $money('10.00'), ['reason' => 'refund-reevaluation-suite: re4b second half']);
    $before = $status($payment);
    $form(['id' => $first, 'id_order' => $orderA, 'transaction_status' => 'failed']);

    return [$second['outcome'], $before, $status($payment), $remainder($payment), array_map(static fn (array $e): array => [$e['refund'] === $first, $e['standing'], $e['amount']], $entries($orderA))];
});
$check(
    '[RE4] two refunds of 10.00 made it refunded; one fails and the other alone does not cover it: completed again, 10.00 refundable, audited with the 10.00 still standing',
    $R,
    [PaymentLedger::OUTCOME_OK, 'refunded', 'completed', '10.00', [[true, '10.00', '20.00']]],
);

// [RE5] after the re-evaluation a valid new refund is booked normally.
echo "\n[RE5] a valid refund after the re-evaluation\n";

$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $form, $refundRow): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're5');
    $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'failed']);
    $again = PaymentLedger::refundPayment($payment, null, ['reason' => 'refund-reevaluation-suite: re5 the real refund']);

    return [$again['outcome'], $status($payment), $refundRow($payment)];
});
$check(
    '[RE5] the new full refund is booked (not "already refunded"): the payment refunded again, the failed row beside the new one',
    $R,
    [PaymentLedger::OUTCOME_OK, 'refunded', [['20.00000000', 'failed', 'full'], ['20.00000000', 'refunded', 'full']]],
);

// [RE6] repeated failed or cancelled handling is idempotent.
echo "\n[RE6] a repeat changes nothing and records nothing\n";

$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $form, $settle, $entries): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're6');
    $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'failed']);
    $after = [$status($payment), \count($entries($orderA))];
    $sameAgain = $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'failed'])['saved'];
    $toCancelled = $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'cancelled'])['saved'];
    $gateway = PaymentLedger::updateIfStatus($refund, ['id_order' => $orderA, 'transaction_status' => 'failed'], 'refunded');
    $rest = $settle($orderA, $refund, ['to_status' => 'failed']);

    return [$after, [$sameAgain, $toCancelled, $gateway, $rest['class']], $status($refund), $status($payment), \count($entries($orderA))];
});
$check(
    '[RE6] the same failed again, failed -> cancelled, a gateway\'s late failed (raced) and the REST verb: no second change and no second audit entry',
    $R,
    [['completed', 1], [true, true, PaymentLedger::WRITE_RACED, ''], 'failed', 'completed', 1],
);
$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $form, $entries): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're6b');
    $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'failed']);
    // Staff then mark the payment refunded by hand (the form allows it): only a refund
    // turning failed or cancelled re-evaluates; a row already failed moving to cancelled
    // is not one, so it changes nothing.
    $form(['id' => $payment, 'id_order' => $orderA, 'transaction_status' => 'refunded']);
    $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'cancelled']);

    return [$status($refund), $status($payment), \count($entries($orderA))];
});
$check('[RE6] a refund already failed, moved to cancelled, re-evaluates nothing: the payment is left as staff set it, still one audit entry', $R, ['cancelled', 'refunded', 1]);

// [RE7] what the refunded state set off is not reversed.
echo "\n[RE7] the order's status is not moved back\n";

$R = $isolated(static function () use ($refunded, $orderM, $mappedMethod, $status, $form, $orderStatus, $statusMoves, $db): array {
    $start = $orderStatus($orderM);
    [$payment, $refund] = $refunded($orderM, $mappedMethod, 're7');
    // The flip and the order move a ledger write owes are singles run after the outermost commit; inside this
    // rolled-back arm they are run where their batch would run them (harness/LedgerSingles.php).
    LedgerSingles::run($db, $orderM);
    $afterRefund = [$status($payment), $orderStatus($orderM), $statusMoves($orderM)];
    $form(['id' => $refund, 'id_order' => $orderM, 'transaction_status' => 'failed']);
    LedgerSingles::run($db, $orderM);

    return [$start, $afterRefund, [$status($payment), $orderStatus($orderM), $statusMoves($orderM)]];
});
$check(
    '[RE7] the method moved the order to its refunded status when the refund made the payment refunded; the re-evaluation to completed runs no status map: the order stays where it is, no status change recorded',
    $R,
    [$startStatus, ['refunded', $refundedStatus, $R[1][2]], ['completed', $refundedStatus, $R[1][2]]],
);
$check('[RE7] control: the refund did move the order (the map is live)', $R[1][1] !== $R[0], true);

// [RE8] the warning on the order screen.
echo "\n[RE8] the order screen warns staff\n";

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$warning = static function (int $orderId): string {
    if (!method_exists(PaymentLedger::class, 'refundReevaluations')) {
        return 'PaymentLedger::refundReevaluations() does not exist';
    }

    return trim(LayoutHelper::render('order.refund_reevaluations', ['reevaluated' => PaymentLedger::refundReevaluations(orderId: $orderId)], JPATH_ADMINISTRATOR . '/components/com_alfa/layouts'));
};
$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $form, $warning, $db, $p, $event): array {
    $none = $warning($orderA);
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're8');
    $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'cancelled']);
    $created = (string) $db->setQuery("SELECT created FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderA} AND event = " . $db->quote($event) . ' ORDER BY id DESC', 0, 1)->loadResult();
    $shown = $warning($orderA);
    PaymentLedger::refundPayment($payment, null, ['reason' => 'refund-reevaluation-suite: re8 refunded again']);

    return [$none, $payment, $refund, $created, $shown, $warning($orderA)];
});
[$none, $p8, $r8, $created8, $shown, $gone] = $R;
$check(
    '[RE8] after the re-evaluation the order screen shows the warning: the payment set back to completed, when, the refund and its new status, and that what it set off was not undone and must be reviewed',
    [$none, str_contains($shown, $esc(Text::_('COM_ALFA_REFUND_REEVALUATED_TITLE'))), str_contains($shown, $esc(Text::sprintf('COM_ALFA_REFUND_REEVALUATED_ITEM', $p8, HTMLHelper::_('date', $created8, Text::_('DATE_FORMAT_LC5')), $r8, Text::_('COM_ALFA_REFUND_REEVALUATED_CANCELLED'))))],
    ['', true, true],
);
$check('[RE8] once a later refund covers the payment again, the warning is gone', $gone, '');
$template = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_payments.php');
$check(
    '[RE8] the order screen\'s payments section renders it (echoes the layout) from the ledger\'s answer',
    (bool) preg_match("/echo\\s+LayoutHelper::render\\(\\s*'order\\.refund_reevaluations',\\s*\\['reevaluated'\\s*=>\\s*PaymentLedger::refundReevaluations\\(/", $template),
    true,
);
$en = parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: [];

// The Greek file the package ships (its administrator/languages/el-GR/com_alfa.ini), not the
// site's installed languages: read from the package itself when the run names it (ALFA_PACKAGE,
// the package zip or the folder it was unpacked into), otherwise from the copy Joomla installed
// from it, which Joomla makes only where Greek is installed.
$shippedGreek = static function (): array {
    $inPackage = 'administrator/languages/el-GR/com_alfa.ini';
    $package = (string) getenv('ALFA_PACKAGE');

    if ($package === '') {
        $file = JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini';

        return ['the copy Joomla installed from the package, ' . $file, is_file($file) ? (parse_ini_file($file) ?: []) : []];
    }

    if (is_dir($package)) {
        $file = rtrim($package, '/') . '/' . $inPackage;

        return ['the package folder, ' . $file, is_file($file) ? (parse_ini_file($file) ?: []) : []];
    }

    $zip = new ZipArchive();

    if (!is_file($package) || $zip->open($package) !== true) {
        return ['ALFA_PACKAGE ' . $package . ', which cannot be opened', []];
    }

    $text = $zip->getFromName($inPackage);
    $zip->close();

    return ['the package ' . basename($package), $text === false ? [] : (parse_ini_string($text) ?: [])];
};
[$elFrom, $el] = $shippedGreek();
echo '  note  the Greek texts are read from ', $elFrom, "\n";
$untranslated = static fn (array $keys): array => array_values(array_filter(array_map(static fn (string $key): ?string => isset($en[$key]) && !preg_match('/[^\x20-\x7E]/', $en[$key]) && isset($el[$key]) && $el[$key] !== $en[$key] ? null : $key, $keys)));
$check(
    '[RE8] its texts are in en-GB (plain ASCII) and in the Greek file the package ships, translated',
    $untranslated(['COM_ALFA_REFUND_REEVALUATED_TITLE', 'COM_ALFA_REFUND_REEVALUATED_ITEM', 'COM_ALFA_REFUND_REEVALUATED_FAILED', 'COM_ALFA_REFUND_REEVALUATED_CANCELLED']),
    [],
);

// [RE9] a refund to the customer's credit, cancelled.
echo "\n[RE9] a refund to the customer's credit, cancelled\n";

$R = $isolated(static function () use ($walletPayment, $orderW, $status, $form, $walletSum, $entries): array {
    $spent = $walletSum();
    $refund = PaymentLedger::refundPayment($walletPayment, null, ['reason' => 'refund-reevaluation-suite: re9 to the wallet']);
    $returned = [$status($walletPayment), $walletSum()];
    $saved = $form(['id' => (int) $refund['refund_id'], 'id_order' => $orderW, 'transaction_status' => 'cancelled'])['saved'];

    return [$refund['outcome'], $spent, $returned, $saved, $status($walletPayment), $walletSum(), \count($entries($orderW))];
});
$check(
    '[RE9] the refund returned 20.00 to the credit and made the payment refunded; cancelled: the payment is collected again and the 20.00 comes back out of the credit, audited once',
    [$R[0], $R[2], $R[3], $R[4], $R[5] === $R[1], $R[6]],
    [PaymentLedger::OUTCOME_OK, ['refunded', $R[2][1]], true, 'completed', true, 1],
);
$check('[RE9] control: the refund did return the money to the credit', Money::of($R[2][1], $shopCurrency)->subtract(Money::of($R[1], $shopCurrency))->getMinorUnits(), 2000);

// [RE10] a recorded reversal reopens through the same re-evaluation.
echo "\n[RE10] a recorded reversal (unchanged)\n";

$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $entries, $run): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're10');
    $reversal = PaymentLedger::recordReversal($refund, null, ['transaction_id' => 'rv-' . $run, 'reason' => 'refund-reevaluation-suite: re10']);

    return [$reversal['outcome'], $reversal['reopened'], $status($payment), $status($refund), \count($entries($orderA))];
});
$check('[RE10] a reversal of the full refund reopens the payment (its own fact row, no re-evaluation entry)', $R, [PaymentLedger::OUTCOME_RECORDED, true, 'completed', 'refunded', 0]);

// [RE12] a settled refund is never set back to pending or authorized (owner, 14 October 2026).
echo "\n[RE12] a settled refund cannot be set back to pending or authorized\n";

$fixed = static fn (int $refund, string $from, string $to): string => Text::sprintf(
    'COM_ALFA_PAYMENT_REFUND_SETTLED_FIXED',
    $refund,
    Text::_('COM_ALFA_STATUS_' . strtoupper($from)),
    Text::_('COM_ALFA_STATUS_' . strtoupper($to)),
    Text::_('COM_ALFA_STATUS_FAILED'),
    Text::_('COM_ALFA_STATUS_CANCELLED'),
);

// 1 and 2: the payment form, from refunded (the refund verb's settled status).
$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $form, $entries): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're12a');

    return [$refund, $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'pending']), $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'authorized']),
        $status($refund), $status($payment), \count($entries($orderA))];
});
$check(
    '[RE12] 1. settled -> pending is refused: the payment form saves nothing and tells the administrator why; the refund and its payment unchanged, nothing recorded',
    [$R[1], $R[3], $R[4], $R[5]],
    [['saved' => false, 'messages' => [$esc($fixed($R[0], 'refunded', 'pending'))]], 'refunded', 'refunded', 0],
);
$check(
    '[RE12] 2. settled -> authorized is refused the same way',
    $R[2],
    ['saved' => false, 'messages' => [$esc($fixed($R[0], 'refunded', 'authorized'))]],
);

// The same from completed, the status a refund settled by staff takes.
$R = $isolated(static function () use ($pay, $orderA, $plainMethod, $status, $form, $run): array {
    $payment = $pay($orderA, '20.00', $plainMethod, 're12b');
    $refund = (int) PaymentLedger::create(['id_order' => $orderA, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '5.00', 'id_refunded_payment' => $payment, 'id_payment_method' => $plainMethod, 'payment_method' => 'Refund re-evaluation pending', 'transaction_id' => 're12b-' . $run]);
    $settled = $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'completed'])['saved'];

    return [$refund, $settled, $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'pending']), $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => 'authorized'])['saved'], $status($refund)];
});
$check(
    '[RE12] a refund settled by staff (pending -> completed, allowed) cannot go back either: completed -> pending and -> authorized refused',
    [$R[1], $R[2], $R[3], $R[4]],
    [true, ['saved' => false, 'messages' => [$esc($fixed($R[0], 'completed', 'pending'))]], false, 'completed'],
);

// 3 and 4: failed and cancelled stay allowed, and re-evaluate the payment.
foreach (['failed' => 're12c', 'cancelled' => 're12d'] as $ended => $tag) {
    $R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $form, $entries, $ended, $tag): array {
        [$payment, $refund] = $refunded($orderA, $plainMethod, $tag);
        $saved = $form(['id' => $refund, 'id_order' => $orderA, 'transaction_status' => $ended])['saved'];

        return [$saved, $status($refund), $status($payment), array_map(static fn (array $e): array => [$e['payment'] === $payment, $e['refund'] === $refund, $e['status']], $entries($orderA))];
    });
    $check(
        '[RE12] ' . ($ended === 'failed' ? '3' : '4') . '. settled -> ' . $ended . ' stays allowed and re-evaluates the payment: completed again, audited once',
        $R,
        [true, $ended, 'completed', [[true, true, $ended]]],
    );
}

// 5: no other door lets it through.
$R = $isolated(static function () use ($refunded, $orderA, $plainMethod, $status, $settle, $entries, $app): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're12e');
    $answer = static fn (array $a): array => [$a['class'], $a['code'], $a['message']];
    $doors = [
        'REST to pending' => $answer($settle($orderA, $refund, ['to_status' => 'pending'])),
        'REST to authorized' => $answer($settle($orderA, $refund, ['to_status' => 'authorized'])),
        'update()' => PaymentLedger::update($refund, ['id_order' => $orderA, 'transaction_status' => 'pending']),
        'update(), bookkeeping' => PaymentLedger::update($refund, ['id_order' => $orderA, 'transaction_status' => 'authorized'], true),
        'the builder' => PaymentLedger::load($refund)->set('transaction_status', 'pending')->saveVerdict(),
        'updateIfStatus() from refunded' => PaymentLedger::updateIfStatus($refund, ['id_order' => $orderA, 'transaction_status' => 'pending'], 'refunded'),
        'updateIfStatus() expecting pending (control: a lost race, as before)' => PaymentLedger::updateIfStatus($refund, ['id_order' => $orderA, 'transaction_status' => 'pending'], 'pending'),
    ];
    $app->getMessageQueue(true);

    return [$refund, $doors, $status($refund), $status($payment), \count($entries($orderA))];
});
$check(
    '[RE12] 5. no other door sets it back: the REST settle verb answers 422 with the same message, the ledger\'s update() (its bookkeeping write too), the builder and a gateway\'s compare-and-set are refused; the refund and its payment unchanged, nothing recorded',
    [$R[1], $R[2], $R[3], $R[4]],
    [
        [
            'REST to pending' => ['Joomla\\CMS\\MVC\\Controller\\Exception\\Save', 422, $fixed($R[0], 'refunded', 'pending')],
            'REST to authorized' => ['Joomla\\CMS\\MVC\\Controller\\Exception\\Save', 422, $fixed($R[0], 'refunded', 'authorized')],
            'update()' => false,
            'update(), bookkeeping' => false,
            'the builder' => PaymentLedger::WRITE_FAILED,
            'updateIfStatus() from refunded' => PaymentLedger::WRITE_FAILED,
            'updateIfStatus() expecting pending (control: a lost race, as before)' => PaymentLedger::WRITE_RACED,
        ],
        'refunded', 'refunded', 0,
    ],
);

// The payment form offers a settled refund only the statuses it may take.
$offered = static function (int $id) use ($app, $model, $superId): array {
    $app->loadIdentity(new User($superId));

    try {
        $m = $model();
        $field = $m->getPaymentForm($m->getPaymentData($id), false)->getField('transaction_status');

        return array_map(static fn ($option): string => (string) $option->value, (new \ReflectionMethod($field, 'getOptions'))->invoke($field));
    } finally {
        $app->loadIdentity(new User(0));
    }
};
$R = $isolated(static function () use ($refunded, $pay, $orderA, $plainMethod, $offered, $run): array {
    [$payment, $refund] = $refunded($orderA, $plainMethod, 're12f');
    $other = $pay($orderA, '20.00', $plainMethod, 're12g');
    $pending = (int) PaymentLedger::create(['id_order' => $orderA, 'payment_type' => 'refund', 'transaction_status' => 'pending', 'amount' => '5.00', 'id_refunded_payment' => $other, 'id_payment_method' => $plainMethod, 'payment_method' => 'Refund re-evaluation pending', 'transaction_id' => 're12g-' . $run]);

    return [$offered($refund), $offered($pending), $offered($payment)];
});
$every = PaymentLedger::allStatuses();
$check(
    '[RE12] the payment form does not offer pending or authorized for a settled refund; a pending refund and a payment are offered every status',
    $R,
    [array_values(array_diff($every, ['pending', 'authorized'])), $every, $every],
);
$check(
    '[RE12] the message is in en-GB (plain ASCII) and in the Greek file the package ships, translated',
    $untranslated(['COM_ALFA_PAYMENT_REFUND_SETTLED_FIXED']),
    [],
);

$check('[RE11] no transaction is left open', TransactionState::isOpen($db), false);

// [X] the run left nothing.
$teardown();
$after = $census();
$moved = [];

foreach ($after as $t => $count) {
    if ($count !== $before[$t]) {
        $moved[$t] = $count - $before[$t];
    }
}

$check('[X1] the suite left every table it touched as it found it (rows counted)', $moved, []);
$check('[X1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $orders), []);
$check('[X2] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[X3] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\nrefund-reevaluation: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

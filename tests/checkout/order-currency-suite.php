<?php

/**
 * Every order names its currency, and nothing answers for one that does not.
 *
 * An order states its currency when it is created and keeps it for life. Every
 * amount on the order, on its payments, its shipments and its documents is
 * money in that currency. Until 2026-10-01 an order whose currency was empty,
 * or named no currency row, was read in the shop's default currency by some
 * services and in a literal one by others, so one order could be priced at
 * 0,00, paid in the shop's currency and invoiced under the code "EUR" by three
 * services that never agreed. The shop's default currency is now read for an
 * order in one situation only, the currency a new order takes, and an order
 * that names none is refused clearly: a command before it writes anything, a
 * screen or a list by saying so where the money would be.
 *
 * What is pinned:
 *   [OC0]  the run can judge
 *   [OC1]  the one reader: the order's own currency at its frozen scale, or a
 *          refusal whose message is the sentence staff read and whose detail
 *          is logged once
 *   [OC2]  a new order always takes an explicit currency, on every path that
 *          creates one
 *   [OC3]  an existing order's currency cannot be changed or cleared
 *   [OC4]  an order in another currency than the shop's is priced, paid,
 *          shipped, listed and invoiced in its own
 *   [OC5]  an order that names no currency refuses every command family before
 *          anything is written: a line, a payment, a wallet spend, a shipment,
 *          a document, a void of one, a credit to the customer's credit
 *          account, a status change, an edit, a delete, and each REST verb
 *   [OC6]  and every read surface says so in place of money and never shows a
 *          default currency: the order screen, the orders list and what it
 *          marks for attention, the REST order and list, the dashboard (a
 *          payment is counted in its order's currency), a document, the batch
 *          readers
 *   [OC7]  no default remains in the code: a pin on each fixed site, and a
 *          classification of every read of the shop's default currency in the
 *          three core trees
 *   [OC8]  the column is required: an insert that names no currency is refused
 *   [OC9]  no order on this install is without a currency (the whole table,
 *          read before the first fixture and after the last)
 *   [OCZ]  nothing is left behind
 *
 * Every row is the run's own and is removed by id on every exit path: two
 * quiet order statuses, one disposable currency, one disposable customer with
 * wallet money, a sales and a credit document type with one numbering series
 * each, registered after every type the shop has, and orders with one line on
 * an item id no catalogue row holds. An order is made malformed by a raw
 * UPDATE of a fixture, never of a shop order, with the value the schema still
 * admits (0, or an id that names no currency row). No shop document series is
 * read or written, no email is sent, no stock moves. The orders carry the
 * fixture marker the gate's leak census reads.
 *
 * Run against a real install, as the site user, while no other suite writes:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/order-currency-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Document\CorrectionStrategies;
use Alfa\Component\Alfa\Administrator\Service\Document\CreditCalculator;
use Alfa\Component\Alfa\Administrator\Service\Document\CreditInput;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentMoney;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFigures;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Table\CurrencyTable;
use Alfa\Component\Alfa\Administrator\Table\OrderTable;
use Alfa\Component\Alfa\Site\Service\Order\Order as OrderValue;
use Alfa\Component\Alfa\Site\Service\Order\Payment as PaymentValue;
use Alfa\Component\Alfa\Site\Service\Order\Shipment as ShipmentValue;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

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

// Rendering a view needs a template, and a suite runs from the site docroot:
// JPATH_THEMES is the site templates folder, so the administrator's own
// template is out of reach and getTemplate() throws. An installed template is
// pinned instead; none overrides com_alfa's order layouts, so the component's
// own tmpl is what renders.
$installed = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installed !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installed[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

// The component's asset registry, as its dispatcher loads it on a real request.
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// A second connection: what another request can see is what is committed.
$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);

// How deep in a transaction the connection is: a run that dies inside a ledger
// write must not have its teardown rolled back with it.
$transactionDepth = (static function () use ($db): \Closure {
    $property = new \ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'transactionDepth');

    return static fn (): int => (int) $property->getValue($db);
})();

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
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n";
    echo '    got  ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), "\n";
    echo '    want ', json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), "\n";
};

/** An arm that could not run to its checks is a failure, said with what stopped it. */
$raised = static function (string $arm, \Throwable $e) use (&$fail): void {
    $fail++;
    echo "  FAIL {$arm} the arm stopped before its checks: ", \get_class($e), ': ', $e->getMessage(),
        ' @ ', basename($e->getFile()), ':', $e->getLine(), "\n";
};

/** The class of a throwable without its namespace. */
$short = static fn (object $o): string => substr((string) strrchr('\\' . \get_class($o), '\\'), 1);

/**
 * What a call did: what it returned, or what it threw and in which words.
 *
 * @param \Closure $f The call.
 *
 * @return array{returned: mixed}|array{threw: string, says: string}
 */
$outcome = static function (\Closure $f) use ($short): array {
    try {
        return ['returned' => $f()];
    } catch (\Throwable $e) {
        return ['threw' => $short($e), 'says' => $e->getMessage()];
    }
};

echo "Every order names its currency, and nothing answers for one that does not\n", str_repeat('=', 74), "\n\n";

// ── census: every table this run can write ──────────────────────────────────
$tables = [
    'alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_activity_log', 'alfa_order_downloads',
    'alfa_order_shipments', 'alfa_order_shipment_items', 'alfa_order_cart_rule', 'alfa_order_contributions',
    'alfa_notifications', 'alfa_orders_statuses', 'alfa_currencies', 'alfa_inventory_operations',
    'alfa_inventory_movements', 'alfa_inventory_effect_outbox', 'alfa_customer_credit_transactions',
    'alfa_customer_credit_accounts', 'alfa_documents', 'alfa_document_items', 'alfa_document_taxes',
    'alfa_document_series', 'alfa_document_types', 'alfa_items', 'alfa_items_prices', 'alfa_user_info', 'users',
    // An order created or moved is told to the shop's webhook receivers: a row of the outgoing queue for each.
    'alfa_outbound_deliveries',
];

foreach (['alfa_action_once'] as $optional) {
    if ((string) $db->setQuery("SHOW TABLES LIKE '{$p}{$optional}'")->loadResult() !== '') {
        $tables[] = $optional;
    }
}

$census = static function () use ($oracle, $p, $tables): array {
    $counts = [];

    foreach ($tables as $table) {
        // The run's own Super User is not counted (BackgroundTables::rows()): it is made after the first count and
        // taken away when the run ends.
        $counts[$table] = BackgroundTables::rows(db: $oracle, table: $p . $table, prefix: $p);
    }

    return $counts;
};

$before = $census();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$run = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
$tag = strtolower($run);

// ── teardown, registered before the first fixture row ───────────────────────
$owned = [
    'orders' => [], 'statuses' => [], 'currencies' => [], 'users' => [], 'series' => [], 'types' => [],
    'items' => [], 'prices' => [], 'documents' => [],
];
$seriesCodes = ['OCS' . $run, 'OCC' . $run];
$torn = false;

$teardown = static function () use ($since, &$db, &$p, &$owned, &$torn, $transactionDepth, $seriesCodes): void {
    if ($torn) {
        return;
    }

    try {
        for ($guard = 0; $guard < 8 && $transactionDepth() > 0; $guard++) {
            echo '  teardown: a transaction was left open at depth ', $transactionDepth(), " — rolling it back\n";
            $db->transactionRollback(true);
        }
    } catch (\Throwable $e) {
        echo '  teardown: rollback — ', $e->getMessage(), "\n";
    }

    $exec = static function (string $sql) use ($db): void {
        try {
            $db->setQuery($sql)->execute();
        } catch (\Throwable $e) {
            echo '  teardown: ', $e->getMessage(), "\n";
        }
    };

    try {
        $db->setMonitor(null);
    } catch (\Throwable $e) {
        echo '  teardown: monitor — ', $e->getMessage(), "\n";
    }

    $orders = array_values(array_unique(array_filter(array_map('intval', $owned['orders']))));

    // Every document of a fixture order, captured or not: an arm that failed
    // between issue() and recording the id must not leave its document behind.
    $documents = array_map('intval', $owned['documents']);

    if ($orders !== []) {
        try {
            foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order IN (" . implode(',', $orders) . ')')->loadColumn() ?: [] as $documentId) {
                $documents[] = (int) $documentId;
            }
        } catch (\Throwable $e) {
            echo '  teardown: documents — ', $e->getMessage(), "\n";
        }
    }

    foreach (array_unique($documents) as $documentId) {
        $exec("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id = " . (int) $documentId);
        $exec("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id = " . (int) $documentId);
        $exec("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document = " . (int) $documentId);
        $exec("DELETE FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $documentId);
        $exec("DELETE FROM `{$p}alfa_documents` WHERE id = " . (int) $documentId);
    }

    if ($orders !== []) {
        $list = implode(',', $orders);

        try {
            $keys = [];

            foreach ($db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order IN ({$list})")->loadColumn() ?: [] as $rowId) {
                foreach (['payments.refund.reversed.', 'payments.chargeback.', 'payments.chargeback.reversed.', 'payments.refund.unreconciled.'] as $prefix) {
                    $keys[] = $db->quote($prefix . (int) $rowId);
                }
            }

            foreach ($orders as $orderId) {
                $keys[] = $db->quote('order:' . $orderId);
                $keys[] = $db->quote('orders.activitylog.' . $orderId);
                $exec("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $db->quote('documents.autoissue.' . $orderId . '.%'));
            }

            $exec("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', $keys) . ')');
        } catch (\Throwable $e) {
            echo '  teardown: notifications — ', $e->getMessage(), "\n";
        }

        $exec("DELETE si FROM `{$p}alfa_order_shipment_items` si INNER JOIN `{$p}alfa_order_shipments` s ON s.id = si.id_order_shipment WHERE s.id_order IN ({$list})");

        foreach (['alfa_order_downloads', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_activity_log',
            'alfa_order_shipments', 'alfa_order_cart_rule', 'alfa_order_contributions'] as $table) {
            $exec("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})");
        }

        $exec("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})");
        $exec("DELETE FROM `{$p}alfa_inventory_movements` WHERE source_type = 'order' AND source_id IN ({$list})");
        $exec("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id IN ({$list})");
        // The work the orders' changes owed after their commit, with the orders; the order the dashboard arm removes
        // early is on this list too.
        $exec("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})");
        // What the outgoing queue holds to tell of these orders, so no receiver is told of an order that is gone.
        $exec("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id IN ({$list})");
        $exec("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})");
    }

    // The disposable customer: its wallet rows are this run's too.
    $users = array_values(array_unique(array_filter(array_map('intval', $owned['users']))));

    if ($users !== []) {
        $list = implode(',', $users);
        $exec("DELETE FROM `{$p}alfa_customer_credit_transactions` WHERE id_user IN ({$list})");
        $exec("DELETE FROM `{$p}alfa_customer_credit_accounts` WHERE id_user IN ({$list})");
        $exec("DELETE FROM `{$p}users` WHERE id IN ({$list})");
    }

    foreach ($owned['prices'] as $priceId) {
        $exec("DELETE FROM `{$p}alfa_items_prices` WHERE id = " . (int) $priceId);
    }

    foreach ($owned['items'] as $itemId) {
        $exec("DELETE FROM `{$p}alfa_items_prices` WHERE item_id = " . (int) $itemId);
        $exec("DELETE FROM `{$p}alfa_items` WHERE id = " . (int) $itemId);
    }

    foreach ($owned['series'] as $seriesId) {
        $exec("DELETE FROM `{$p}alfa_document_series` WHERE id = " . (int) $seriesId);
    }

    // The codes carry this run's random suffix: this reaches a series whose id was never captured.
    $exec("DELETE FROM `{$p}alfa_document_series` WHERE code IN (" . implode(',', array_map(static fn (string $code): string => $db->quote($code), $seriesCodes)) . ')');

    foreach ($owned['types'] as $alias) {
        $exec("DELETE FROM `{$p}alfa_document_types` WHERE alias = " . $db->quote($alias));
    }

    foreach ($owned['currencies'] as $currencyId) {
        $exec("DELETE FROM `{$p}alfa_currencies` WHERE id = " . (int) $currencyId);
    }

    foreach ($owned['statuses'] as $statusId) {
        $exec("DELETE FROM `{$p}alfa_orders_statuses` WHERE id = " . (int) $statusId);
    }

    // The run's own session row: a refused write queues its message, which
    // starts the command-line session and records it.
    try {
        $session = Factory::getApplication()->getSession();

        if ($session->isStarted()) {
            $exec("DELETE FROM `{$p}session` WHERE session_id = " . $db->quote((string) $session->getId()));
        }
    } catch (\Throwable $e) {
        echo '  teardown: session — ', $e->getMessage(), "\n";
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);

    $torn = true;
};

register_shutdown_function($teardown);

// ═══ [OC9] before the first fixture: the whole table ════════════════════════
// Read through the second connection, so only committed rows count, and before
// this run has made an order of its own malformed.
$missingCurrency = static fn (): int => (int) $oracle->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_orders` o
      WHERE o.id_currency IS NULL OR o.id_currency <= 0
         OR NOT EXISTS (SELECT 1 FROM `{$p}alfa_currencies` c WHERE c.id = o.id_currency)",
)->loadResult();
$missingAtStart = $missingCurrency();
$ordersAtStart  = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders`")->loadResult();

// ── the log, read where the reader and the ledgers write it ─────────────────
$orderLog = [];
Log::addLogger(
    ['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$orderLog): void {
        $orderLog[] = ['priority' => (int) $entry->priority, 'message' => (string) $entry->message];
    }],
    Log::ALL,
    ['com_alfa.orders'],
);

/** The log lines of the order category that name this text. */
$logged = static function (string $needle) use (&$orderLog): array {
    return array_values(array_filter($orderLog, static fn (array $line): bool => str_contains($line['message'], $needle)));
};

// ═══ FIXTURES ═══════════════════════════════════════════════════════════════
// The statuses go in first: the status helpers and the stock policy read a
// process-wide cache, and a status inserted after their first read would be
// invisible to them. Both are quiet: nothing notifies, issues, grants,
// requires payment or moves stock.
$now = gmdate('Y-m-d H:i:s');

$makeStatus = static function () use ($db, $now, &$owned): int {
    $status = (object) [
        'color'                  => '#000000',
        'bg_color'               => '#ffffff',
        'stock_operation'        => 0,
        'is_initial'             => 0,
        'is_cancelled'           => 0,
        'is_completed'           => 0,
        'notify_customer'        => 0,
        'issues_doc_rules'       => '',
        'issues_delivery_note'   => 0,
        'attach_document_pdf'    => 0,
        'requires_paid'          => 0,
        'allow_unpaid_exception' => 0,
        'grants_downloads'       => 0,
        'documents_require_paid' => 0,
        'state'                  => 1,
        'modified'               => $now,
    ];
    $db->insertObject('#__alfa_orders_statuses', $status, 'id');
    $owned['statuses'][] = FixtureIds::id('alfa_orders_statuses', (int) $status->id);

    return (int) $status->id;
};

$statusA = $makeStatus();
$statusB = $makeStatus();

// The document types next: DocumentHelper caches the registry on first read.
// Registered after every type the shop has, so the product never picks one of
// them for a shop document while the run is on.
$afterShopTypes = 1 + (int) $oracle->setQuery("SELECT COALESCE(MAX(ordering), 0) FROM `{$p}alfa_document_types`")->loadResult();
$fxSales  = 'ordercur.sales.' . $tag;
$fxCredit = $fxSales . '.credit';
$typesRegistered = [];

foreach ([
    $fxSales  => [DocumentHelper::FAMILY_SALES, DocumentHelper::POOL_SALES, 'optional', 'no', DocumentHelper::STOCK_EFFECT_NONE],
    $fxCredit => [DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_CREDIT, 'none', 'required', DocumentHelper::STOCK_EFFECT_NONE],
] as $alias => [$family, $pool, $movement, $original, $effect]) {
    try {
        (new DocumentTypeRegistry())->register(
            definition: [
                'alias'             => $alias,
                'family'            => $family,
                'quantity_pool'     => $pool,
                'shows_prices'      => 1,
                'movement_mode'     => $movement,
                'requires_original' => $original,
                'stock_effect'      => $effect,
                'ordering'          => $afterShopTypes,
            ],
            provider: 'alfa-tests.ordercurrency',
            providerVersion: '1.0.0',
        );
        $owned['types'][]  = FixtureIds::id('alfa_document_types', $alias);
        $typesRegistered[] = $alias;
    } catch (\Throwable $e) {
        echo '  fixture: document type ', $alias, ' was not registered — ', $e->getMessage(), "\n";
    }
}

$salesSeries = $creditSeries = 0;

foreach ([$fxSales => $seriesCodes[0], $fxCredit => $seriesCodes[1]] as $typeFx => $codeFx) {
    try {
        $rowFx = (object) [
            'doc_type' => $typeFx, 'code' => $codeFx, 'title' => 'order currency fixture ' . $run,
            'prefix' => $codeFx . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
            'current_year' => null, 'seller_name' => 'Order Currency Fixture Seller', 'is_default' => 1,
            'state' => 1, 'created' => $now, 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_document_series', $rowFx, 'id');
        $owned['series'][] = FixtureIds::id('alfa_document_series', (int) $rowFx->id);
        $typeFx === $fxSales ? $salesSeries = (int) $rowFx->id : $creditSeries = (int) $rowFx->id;
    } catch (\Throwable $e) {
        echo '  fixture: series ', $codeFx, ' was not made — ', $e->getMessage(), "\n";
    }
}

$nextNumberOf = static fn (int $seriesId): int => (int) $oracle->setQuery("SELECT next_number FROM `{$p}alfa_document_series` WHERE id = " . $seriesId)->loadResult();

// The shop's default currency, read as a new order takes it, and one currency
// of the run's own at another scale, so an amount in it cannot be mistaken for
// one in the shop's.
$default = Currency::getDefault();

$nextNumber = 1 + (int) $db->setQuery("SELECT COALESCE(MAX(`number`), 0) FROM `{$p}alfa_currencies`")->loadResult();
$foreignCode = '';

foreach (['QOC', 'QOD', 'QOE', 'QOF', 'QOG'] as $candidate) {
    if ((int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE code = " . $db->quote($candidate))->loadResult() === 0) {
        $foreignCode = $candidate;

        break;
    }
}

$foreignId = 0;

try {
    $currencyTable = new CurrencyTable($db);
    $currencyTable->bind([
        'name' => 'Order currency ' . $run, 'code' => $foreignCode, 'number' => $nextNumber,
        'symbol' => '¤', 'decimal_place' => 3, 'decimal_separator' => '.',
        'thousand_separator' => ',', 'format_pattern' => '{number} {symbol}',
        'ordering' => 0, 'state' => 1,
    ]);

    if ($currencyTable->check() && $currencyTable->store()) {
        $foreignId = (int) $currencyTable->id;
        $owned['currencies'][] = FixtureIds::id('alfa_currencies', $foreignId);
    } else {
        echo '  fixture: the currency was refused — ', (string) $currencyTable->getError(), "\n";
    }
} catch (\Throwable $e) {
    echo '  fixture: the currency was not made — ', $e->getMessage(), "\n";
}

$foreign = $foreignId > 0 ? Currency::loadById($foreignId) : null;

// An id that names no currency row.
$danglingId = 1000000 + (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_currencies`")->loadResult();

// An item id no catalogue row holds: a fixture line never names a real product.
$ghostItem = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 100000 FROM `{$p}alfa_items`")->loadResult() + random_int(1, 9999);

// A disposable customer with wallet money.
$member = 0;

try {
    $account = (object) [
        'name'         => 'Order Currency ' . $run,
        'username'     => 'alfa.ordercurrency.' . $tag,
        'email'        => 'invfx-oc' . $tag . '-member@invalid',
        'password'     => '',
        'block'        => 0,
        'sendEmail'    => 0,
        'registerDate' => $now,
        'activation'   => '',
        'params'       => '{}',
        'authProvider' => '',
    ];
    $db->insertObject('#__users', $account, 'id');
    $member = (int) $account->id;
    $owned['users'][] = FixtureIds::id('users', $member);
    CustomerCreditLedger::credit($member, 50.0, note: 'order-currency-suite ' . $run);
} catch (\Throwable $e) {
    echo '  fixture: the customer was not made — ', $e->getMessage(), "\n";
}

$superId = OwnShop::superUser($db, 'order-currency');
$super = $container->get(UserFactoryInterface::class)->loadUserById($superId);

$factory  = $app->bootComponent('com_alfa')->getMVCFactory();
$language = DocumentHelper::defaultLanguageTag();

/** A fresh admin order model: its errors are this call's only. */
$orderModel = static fn () => $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);

/**
 * A fixture order with one 100.00 line, naming its currency explicitly.
 *
 * @param string        $name    Which arm it serves; part of its marker.
 * @param Currency|null $in      Its currency; the shop's default when null.
 * @param array         $columns Columns to state differently.
 *
 * @return int The order id.
 */
$newOrder = static function (string $name, ?Currency $in = null, array $columns = []) use ($db, $run, $tag, $statusA, $default, $ghostItem, $now, &$owned): int {
    $in ??= $default;

    $order = (object) ($columns + [
        'id_user'             => 0,
        'customer_name'       => 'Order currency ' . $name . ' ' . $run,
        'customer_email'      => 'invfx-oc' . $tag . '-' . strtolower($name) . '@invalid',
        'customer_is_guest'   => 1,
        'id_currency'         => (int) $in->getId(),
        'currency_scale'      => $in->getDecimalPlaces(),
        'id_payment_currency' => (int) $in->getId(),
        'conversion_rate'     => 1.0,
        'id_order_status'     => $statusA,
        'secure_key'          => bin2hex(random_bytes(16)),
        'source'              => 'admin',
        'created'             => $now,
        'modified'            => $now,
        'created_by'          => 0,
    ]);
    $db->insertObject('#__alfa_orders', $order, 'id');
    $owned['orders'][] = FixtureIds::id('alfa_orders', (int) $order->id);

    $line = (object) [
        'id_order'             => (int) $order->id,
        'id_item'              => $ghostItem,
        'id_shipment_method'   => 0,
        'name'                 => json_encode(['en_gb' => 'Order currency line ' . $run], JSON_UNESCAPED_UNICODE),
        'sku'                  => 'OC-' . $run,
        'quantity'             => 1,
        'unit_price_tax_incl'  => 100.0,
        'unit_price_tax_excl'  => 100.0,
        'total_price_tax_incl' => 100.0,
        'total_price_tax_excl' => 100.0,
        'tax_rate'             => 0,
    ];
    $db->insertObject('#__alfa_order_items', $line, 'id');

    return (int) $order->id;
};

$lineOf = static fn (int $orderId): int => (int) $db->setQuery("SELECT MIN(id) FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId)->loadResult();

/** Forget what the ledger remembered about an order's currency: the next read is another request's. */
$forgetLedger = static function (): void {
    try {
        (new \ReflectionProperty(PaymentLedger::class, 'orderCurrencies'))->setValue(null, []);
    } catch (\Throwable $e) {
        echo '  the ledger memo could not be reset — ', $e->getMessage(), "\n";
    }
};

/**
 * Make a fixture order name no currency, by a raw UPDATE: the value the
 * schema still admits. 'zero' stores 0, 'dangling' an id with no currency row.
 */
$malform = static function (int $orderId, string $kind = 'zero') use ($db, $p, $danglingId, $forgetLedger): void {
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_currency = " . ($kind === 'dangling' ? $danglingId : 0) . ' WHERE id = ' . $orderId)->execute();
    $forgetLedger();
};

/** A fixture order that names no currency. */
$malformed = static function (string $name, string $kind = 'zero', array $columns = []) use ($newOrder, $malform): int {
    $orderId = $newOrder($name, null, $columns);
    $malform($orderId, $kind);

    return $orderId;
};

/** A payment row of a fixture order, through the ledger's own door, while the order names its currency. */
$pay = static function (int $orderId, float $amount, string $status = 'completed'): int {
    $id = PaymentLedger::create(data: [
        'id_order'           => $orderId,
        'payment_type'       => 'payment',
        'transaction_status' => $status,
        'amount'             => $amount,
        'id_payment_method'  => 0,
        'payment_method'     => 'Order currency suite',
    ]);

    return $id === false ? 0 : (int) $id;
};

/** A shipment row of a fixture order, through the ledger's own door. */
$ship = static function (int $orderId, float $cost): int {
    $id = ShipmentLedger::create(data: [
        'id_order'               => $orderId,
        'id_shipment_method'     => 0,
        'shipment_method_name'   => 'Order currency suite',
        'shipping_cost_tax_incl' => $cost,
        'shipping_cost_tax_excl' => $cost,
    ]);

    return $id === false ? 0 : (int) $id;
};

/**
 * Everything of an order another request can see, as one comparable value: a
 * refused command leaves it exactly as it was.
 */
$footprint = static function (int $orderId, array $skipEvents = []) use ($oracle, $p): array {
    $rows = static fn (string $sql): string => md5((string) json_encode($oracle->setQuery($sql)->loadAssocList() ?: []));
    $skip = $skipEvents === [] ? '' : ' AND event NOT IN (' . implode(',', array_map(static fn (string $e): string => $oracle->quote($e), $skipEvents)) . ')';

    return [
        'order'     => $rows("SELECT * FROM `{$p}alfa_orders` WHERE id = {$orderId}"),
        'lines'     => $rows("SELECT * FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id"),
        'payments'  => $rows("SELECT * FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} ORDER BY id"),
        'shipments' => $rows("SELECT * FROM `{$p}alfa_order_shipments` WHERE id_order = {$orderId} ORDER BY id"),
        'documents' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderId}")->loadResult(),
        'activity'  => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId}{$skip}")->loadResult(),
    ];
};

$statusOf = static fn (int $orderId): int => (int) $oracle->setQuery("SELECT id_order_status FROM `{$p}alfa_orders` WHERE id = " . $orderId)->loadResult();

// The two texts. The sentence a refused command shows and the words a screen
// or a list shows in place of money, in the reader's language; and their
// English, read from the language file itself.
$english  = (array) (@parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: []);
$sentence = Text::_('COM_ALFA_ORDER_CURRENCY_MISSING');
$notice   = Text::_('COM_ALFA_ORDER_CURRENCY_NONE');
$notFound = Text::_('COM_ALFA_ORDER_NOT_FOUND');

// What a refused command answers when it throws the reader's refusal.
$refusal = ['threw' => 'OrderCurrencyException', 'says' => $sentence];

// ═══ [OC0] ═════════════════════════════════════════════════════════════════
echo "The run can judge\n";

$oControl = $newOrder('control');
$oForeign = $foreign !== null ? $newOrder('foreign', $foreign) : 0;

$check('[OC0] the run can judge: the shop has a default currency, the run a currency of its own at another scale and an id that names none, two quiet statuses, a sales and a credit type with a series each, a customer with 50.00 in the wallet, a Super User, the issuer on',
    [
        'default'  => $default->getId() > 0,
        'foreign'  => [$foreignId > 0 && $foreignId !== $default->getId(), $foreign?->getDecimalPlaces(), $foreign?->getDecimalPlaces() !== $default->getDecimalPlaces()],
        'dangling' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE id = " . $danglingId)->loadResult(),
        'statuses' => $statusA > 0 && $statusB > 0 && $statusA !== $statusB,
        'types'    => [\count($typesRegistered), $salesSeries > 0, $creditSeries > 0],
        'member'   => [$member > 0, round(CustomerCreditLedger::balance($member), 2)],
        'super'    => $superId > 0,
        'issuer'   => DocumentHelper::isIssuerEnabled(),
        'orders'   => [$oControl > 0, $oForeign > 0],
    ],
    [
        'default'  => true,
        'foreign'  => [true, 3, true],
        'dangling' => 0,
        'statuses' => true,
        'types'    => [2, true, true],
        'member'   => [true, 50.0],
        'super'    => true,
        'issuer'   => true,
        'orders'   => [true, true],
    ]);

$check('[OC0] ★ the reader exists, and the two texts are the operator\'s: one sentence for a refused command, plain words for a screen, with no class name, column or code in either',
    [
        'reader'   => class_exists(OrderCurrency::class) && class_exists(OrderCurrencyException::class),
        'sentence' => $english['COM_ALFA_ORDER_CURRENCY_MISSING'] ?? null,
        'notice'   => $english['COM_ALFA_ORDER_CURRENCY_NONE'] ?? null,
        'loaded'   => [$sentence !== 'COM_ALFA_ORDER_CURRENCY_MISSING', $notice !== 'COM_ALFA_ORDER_CURRENCY_NONE'],
        'plain'    => preg_match('/::|\\\\|id_currency|Exception|#|_/', $sentence . $notice),
    ],
    [
        'reader'   => true,
        'sentence' => 'This order has no currency, so it cannot be priced, paid or invoiced. An administrator must repair the order.',
        'notice'   => 'No currency',
        'loaded'   => [true, true],
        'plain'    => 0,
    ]);

$check('[OC0] while the run is on, its two document types sort after every type the shop has',
    (static function () use ($typesRegistered, $oracle, $p): bool {
        $position = array_flip(array_keys(DocumentHelper::typeRows()));
        $shop     = $oracle->setQuery("SELECT alias FROM `{$p}alfa_document_types`")->loadColumn() ?: [];
        $shop     = array_values(array_diff($shop, $typesRegistered));

        return $typesRegistered !== []
            && min(array_map(static fn (string $alias): int => $position[$alias] ?? -1, $typesRegistered))
                > max([-1, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, $shop)]);
    })(),
    true);

// ═══ [OC1] the one reader ═══════════════════════════════════════════════════
echo "\nThe one reader\n";

/** A currency as [code, scale], or null. */
$named = static fn ($currency): ?array => $currency instanceof Currency ? [$currency->getCode(), $currency->getDecimalPlaces()] : null;

try {
    // The frozen scale is the order's, not the currency's as configured today.
    $oFrozen    = $newOrder('frozen', null, ['currency_scale' => 0]);
    $oNoScale   = $newOrder('noscale', null, ['currency_scale' => null]);
    $zReader    = $malformed('reader');
    $dReader    = $malformed('readerd', 'dangling');
    $noSuch     = 1000000 + (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_orders`")->loadResult();

    $check('[OC1] ★ an order that names its currency is read in it, at the scale the order froze: the shop\'s, another one, a frozen scale of 0 on a two-decimal currency, and the configured scale where the order froze none',
        [
            'control' => $outcome(static fn () => $named(OrderCurrency::of(orderId: $oControl))),
            'foreign' => $outcome(static fn () => $named(OrderCurrency::of(orderId: $oForeign))),
            'frozen'  => $outcome(static fn () => $named(OrderCurrency::of(orderId: $oFrozen))),
            'noscale' => $outcome(static fn () => $named(OrderCurrency::of(orderId: $oNoScale))),
            'find'    => $outcome(static fn () => $named(OrderCurrency::find(orderId: $oForeign))),
            'id'      => $outcome(static fn () => OrderCurrency::idOf(orderId: $oForeign)),
            'row'     => $outcome(static fn () => $named(OrderCurrency::ofRow(orderId: $oForeign, currencyId: (string) $foreignId, scale: '3'))),
        ],
        [
            'control' => ['returned' => [$default->getCode(), $default->getDecimalPlaces()]],
            'foreign' => ['returned' => [$foreignCode, 3]],
            'frozen'  => ['returned' => [$default->getCode(), 0]],
            'noscale' => ['returned' => [$default->getCode(), $default->getDecimalPlaces()]],
            'find'    => ['returned' => [$foreignCode, 3]],
            'id'      => ['returned' => $foreignId],
            'row'     => ['returned' => [$foreignCode, 3]],
        ]);

    $refusalOf = static function (\Closure $f): array {
        try {
            $f();

            return ['no refusal'];
        } catch (OrderCurrencyException $e) {
            return [$e->getMessage(), (int) $e->getCode(), $e->orderExists(), $e->orderId()];
        } catch (\Throwable $e) {
            return [\get_class($e) . ': ' . $e->getMessage()];
        }
    };

    $check('[OC1] ★ an order that names none is refused, never read in another currency: 0 and an id with no currency row each answer the sentence, as a conflict, and a list reader answers null',
        [
            'zero'       => $refusalOf(static fn () => OrderCurrency::of(orderId: $zReader)),
            'dangling'   => $refusalOf(static fn () => OrderCurrency::of(orderId: $dReader)),
            'id'         => $refusalOf(static fn () => OrderCurrency::idOf(orderId: $zReader)),
            'row empty'  => $refusalOf(static fn () => OrderCurrency::ofRow(orderId: $zReader, currencyId: '', scale: null)),
            'row null'   => $refusalOf(static fn () => OrderCurrency::ofRow(orderId: $zReader, currencyId: null, scale: null)),
            'find'       => $outcome(static fn () => [OrderCurrency::find(orderId: $zReader), OrderCurrency::find(orderId: $dReader), OrderCurrency::findRow(orderId: $zReader, currencyId: 0, scale: 2)]),
        ],
        [
            'zero'       => [$sentence, 409, true, $zReader],
            'dangling'   => [$sentence, 409, true, $dReader],
            'id'         => [$sentence, 409, true, $zReader],
            'row empty'  => [$sentence, 409, true, $zReader],
            'row null'   => [$sentence, 409, true, $zReader],
            'find'       => ['returned' => [null, null, null]],
        ]);

    $check('[OC1] an order id that has no row is refused as an order that was not found, not as one waiting for a repair; a list reader answers null',
        [
            'of'   => $refusalOf(static fn () => OrderCurrency::of(orderId: $noSuch)),
            'find' => $outcome(static fn () => OrderCurrency::find(orderId: $noSuch)),
            'said' => $notFound !== 'COM_ALFA_ORDER_NOT_FOUND',
        ],
        [
            'of'   => [$notFound, 404, false, $noSuch],
            'find' => ['returned' => null],
            'said' => true,
        ]);

    // "No order" has one meaning for every ledger figure: zero, in the
    // currency a new order takes. An id that names no row is another thing,
    // refused above. Added 2026-10-01 (review OC-RV-5: three sum readers
    // answered "Order not found" for no order, where the balance answered zero).
    $zeroOf = static fn (\Closure $figure): array => $outcome(static function () use ($figure): array {
        $money = $figure();

        return $money instanceof Money ? [(float) $money->getAmount(), $money->getCurrency()->getCode()] : ['not Money'];
    });
    $noOrder = ['returned' => [0.0, $default->getCode()]];

    $check('[OC1] ★ the figures of no order are zero in the currency a new order takes, from every ledger reader alike: what was paid, what was refunded, what can still be refunded, the balance and what is still held',
        [
            'paid'       => $zeroOf(static fn () => PaymentLedger::paidTotal(0)),
            'refunded'   => $zeroOf(static fn () => PaymentLedger::refundedTotal(0)),
            'refundable' => $zeroOf(static fn () => PaymentLedger::refundableNow(0)),
            'balance'    => $zeroOf(static fn () => PaymentLedger::balance(0)),
            'held'       => $zeroOf(static fn () => PaymentLedger::stillHeld(0)),
        ],
        ['paid' => $noOrder, 'refunded' => $noOrder, 'refundable' => $noOrder, 'balance' => $noOrder, 'held' => $noOrder]);

    // A currency the shop has since unpublished is still the currency of the
    // orders placed in it. Read as another request would: the per-request
    // currency cache is emptied around the change.
    $forgetCurrencies = static function (): void {
        (new \ReflectionProperty(Currency::class, 'cache'))->setValue(null, []);
    };
    $db->setQuery("UPDATE `{$p}alfa_currencies` SET state = 0 WHERE id = " . $foreignId)->execute();
    $forgetCurrencies();

    try {
        $unpublished = [
            'state' => (int) $db->setQuery("SELECT state FROM `{$p}alfa_currencies` WHERE id = " . $foreignId)->loadResult(),
            'of'    => $outcome(static fn () => $named(OrderCurrency::of(orderId: $oForeign))),
            'find'  => $outcome(static fn () => $named(OrderCurrency::find(orderId: $oForeign))),
        ];
    } finally {
        $db->setQuery("UPDATE `{$p}alfa_currencies` SET state = 1 WHERE id = " . $foreignId)->execute();
        $forgetCurrencies();
    }

    $check('[OC1] an order placed in a currency the shop has since unpublished is not refused: it is still read in that currency',
        $unpublished,
        ['state' => 0, 'of' => ['returned' => [$foreignCode, 3]], 'find' => ['returned' => [$foreignCode, 3]]]);

    // The technical detail is kept once: three refusals of one order, one line.
    foreach ([1, 2, 3] as $again) {
        $outcome(static fn () => OrderCurrency::of(orderId: $zReader));
    }

    $detail = $logged('order #' . $zReader . ' stores id_currency');

    $check('[OC1] ★ the log keeps the technical detail once per order, as an error, and a list reader writes none: three refusals of one order are one line, which carries the stored value and not the operator\'s sentence',
        [
            'lines'    => \count($detail),
            'priority' => $detail[0]['priority'] ?? null,
            'value'    => str_contains($detail[0]['message'] ?? '', 'stores id_currency 0'),
            'sentence' => str_contains($detail[0]['message'] ?? '', $sentence),
            'find'     => (static function () use ($newOrder, $malform, $logged): int {
                $quiet = $newOrder('quiet');
                $malform($quiet);
                OrderCurrency::find(orderId: $quiet);
                OrderCurrency::findRow(orderId: $quiet, currencyId: 0, scale: null);

                return \count($logged('order #' . $quiet . ' '));
            })(),
        ],
        ['lines' => 1, 'priority' => Log::ERROR, 'value' => true, 'sentence' => false, 'find' => 0]);
} catch (\Throwable $e) {
    $raised('[OC1]', $e);
}

// ═══ [OC2] a new order always takes an explicit currency ════════════════════
echo "\nA new order always takes an explicit currency\n";

/** The three currency columns of an order, as stored. */
$storedCurrency = static function (int $orderId) use ($oracle, $p): ?array {
    $row = $oracle->setQuery("SELECT id_currency, currency_scale, id_payment_currency FROM `{$p}alfa_orders` WHERE id = " . $orderId)->loadAssoc();

    return $row === null ? null : [
        $row['id_currency'] === null ? null : (int) $row['id_currency'],
        $row['currency_scale'] === null ? null : (int) $row['currency_scale'],
        $row['id_payment_currency'] === null ? null : (int) $row['id_payment_currency'],
    ];
};

try {
    $draft = static fn (string $name, array $more = []): array => $more + [
        'id_user'           => 0,
        'customer_name'     => 'Order currency ' . $name . ' ' . $run,
        'customer_email'    => 'invfx-oc' . $tag . '-' . $name . '@invalid',
        'customer_is_guest' => 1,
        'id_order_status'   => $statusA,
        'source'            => 'admin',
        'created_by'        => 0,
        'actor_name'        => 'order-currency-suite',
        'allow_empty'       => true,
        'lines'             => [],
    ];

    $created = static function (array $draft) use (&$owned): int {
        $made = OrderCreator::create(draft: $draft);
        $owned['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

        return (int) $made->orderId;
    };

    $nDefault  = $created($draft('ndefault'));
    $nExplicit = $created($draft('nexplicit', ['id_currency' => $foreignId]));
    $ordersNow = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders`")->loadResult();
    $nDangling = $outcome(static fn () => $created($draft('ndangling', ['id_currency' => $danglingId])));

    $check('[OC2] ★ the one writer of an order states its currency, its scale and its payment currency together: the shop\'s default when the draft names none, the draft\'s own when it names one, and a draft naming a currency that has no row is refused and leaves no order',
        [
            'default'  => $storedCurrency($nDefault),
            'explicit' => $storedCurrency($nExplicit),
            'dangling' => [isset($nDangling['threw']), (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders`")->loadResult() - $ordersNow],
        ],
        [
            'default'  => [(int) $default->getId(), $default->getDecimalPlaces(), (int) $default->getId()],
            'explicit' => [$foreignId, 3, $foreignId],
            'dangling' => [true, 0],
        ]);

    // Every tree that ships: one insert into the orders table, in OrderCreator,
    // and each path that creates an order goes through it.
    $root     = JPATH_ROOT;
    $trees    = ['administrator/components/com_alfa/src', 'components/com_alfa/src', 'api/components/com_alfa/src', 'plugins'];
    $inserts  = [];
    $callers  = [];

    foreach ($trees as $tree) {
        if (!is_dir($root . '/' . $tree)) {
            continue;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace($root . '/', '', (string) $file);

            if (!str_ends_with($path, '.php') || str_contains($path, '/tests/') || str_contains($path, '/libraries/')) {
                continue;
            }

            $code = SourceFile::code((string) $file);

            if (preg_match('/insert\w*\(\s*(?:table:\s*)?[\'"](?:#__)?alfa_orders[\'"]|INSERT\s+INTO\s+[`\'"{}$\w.]*alfa_orders[`\'"\s(]|->insert\(\s*\$\w+->(?:quoteName|qn)\(\s*[\'"]#__alfa_orders[\'"]/i', $code)) {
                $inserts[] = $path;
            }

            if (str_contains($code, 'OrderCreator::create(')) {
                $callers[] = $path;
            }
        }
    }

    sort($inserts);
    sort($callers);

    $creator = SourceFile::code($root . '/administrator/components/com_alfa/src/Service/Order/OrderCreator.php');

    // The renewal path is the subscriptions plugin's, which the component does not ship: it is a caller only where
    // that plugin is installed.
    $renewalEngine = 'plugins/alfa/subscriptions/src/Engine/SubscriptionEngine.php';
    $expectedCallers = [
        'administrator/components/com_alfa/src/Model/OrderModel.php',
        'components/com_alfa/src/Service/Checkout/OrderPlacement.php',
    ];

    if (is_file($root . '/' . $renewalEngine)) {
        $expectedCallers[] = $renewalEngine;
    }

    $check('[OC2] ★ one statement in the shipped code inserts an order, in OrderCreator, and the paths that create one (the back office and the API, the checkout, and a renewal where the subscriptions plugin is installed) all call it; it stamps the three currency columns unconditionally, the scale from the currency it resolved once for the order',
        [
            'inserts' => $inserts,
            'callers' => $callers,
            'stamps'  => [
                substr_count($creator, '$order->id_currency = $currencyId;'),
                substr_count($creator, '$order->currency_scale = $currency->getDecimalPlaces();'),
                substr_count($creator, '$order->id_payment_currency = $currencyId;'),
            ],
        ],
        [
            'inserts' => ['administrator/components/com_alfa/src/Service/Order/OrderCreator.php'],
            'callers' => $expectedCallers,
            'stamps'  => [1, 1, 1],
        ]);
} catch (\Throwable $e) {
    $raised('[OC2]', $e);
}

// ═══ [OC3] an existing order's currency is preserved ════════════════════════
echo "\nAn existing order's currency is preserved\n";

try {
    $guard = static function (int $orderId, $currency) use ($db): array {
        $table = new OrderTable($db);
        $table->load($orderId);
        $table->id_currency = $currency;

        try {
            $table->store();

            return ['stored'];
        } catch (\Throwable $e) {
            return ['refused', str_contains($e->getMessage(), 'write-once') || str_contains($e->getMessage(), 'cannot be cleared')];
        }
    };

    // The guard's own code, store() and guardMonetaryIdentity() from signature
    // to closing brace, comments and whitespace dropped: it stays as it was.
    $guardCode = (static function (): string {
        $flat = [];

        foreach (SourceFile::tokens(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Table/OrderTable.php') as $token) {
            if (\is_array($token) && \in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $flat[] = \is_array($token) ? [$token[0], $token[1]] : [null, $token];
        }

        $out = '';

        foreach (['store', 'guardMonetaryIdentity'] as $name) {
            for ($i = 0, $n = \count($flat) - 1; $i < $n; $i++) {
                if ($flat[$i][0] !== T_FUNCTION || $flat[$i + 1][1] !== $name) {
                    continue;
                }

                $depth = 0;

                for ($j = $i; $j <= $n; $j++) {
                    $out .= $flat[$j][1] . "\x1f";

                    if ($flat[$j][1] === '{' || $flat[$j][0] === T_CURLY_OPEN || $flat[$j][0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                        $depth++;
                    } elseif ($flat[$j][1] === '}' && --$depth === 0) {
                        break;
                    }
                }

                break;
            }
        }

        return md5($out);
    })();

    $check('[OC3] ★ the write-once guard is as it was: a store that names another currency is refused, one that clears it is refused, the stored currency does not move, a store that names the same one passes, and the code of the table\'s store() and guard is unchanged',
        [
            'repoint' => $guard($oControl, $foreignId),
            'null'    => $guard($oControl, null),
            'empty'   => $guard($oControl, ''),
            'stored'  => $storedCurrency($oControl),
            'same'    => $guard($oControl, (int) $default->getId()),
            'code'    => $guardCode,
        ],
        [
            'repoint' => ['refused', true],
            'null'    => ['refused', true],
            'empty'   => ['refused', true],
            'stored'  => [(int) $default->getId(), $default->getDecimalPlaces(), (int) $default->getId()],
            'same'    => ['stored'],
            // Re-authored 2026-10-09 (final gate, Lane DEMO): formatting pass 2026-10-09. Was
            // 8ac23931be50576e6b29ccd4f3ed68df; the fixer changed exactly six tokens of these two
            // methods and nothing else: \RuntimeException -> RuntimeException three times (the file
            // now imports use RuntimeException;) and three trailing commas after the last argument.
            // Re-authored (copy-clean 2026-10-12, owner ruling): was a09e770479b3d0c1b6373ab2f58a20f3;
            // exactly two string tokens of these methods changed, the arrow in two exception
            // messages (' → ' -> ' -> '), and nothing else.
            // store() calls the guard first; it takes the columns the database computes itself (customer_name_rest)
            // off the row around the parent's store and puts them back after it, so no value given to one is ever
            // written.
            'code'    => '2b2c21c153f65514a88615bda8beedc8',
        ]);
} catch (\Throwable $e) {
    $raised('[OC3]', $e);
}

// ═══ [OC4] an order in another currency lives in its own ════════════════════
echo "\nAn order in another currency than the shop's\n";

try {
    // A product of the run's own with one price in each currency: 7.000 in the
    // run's, 9.00 in the shop's. Unpublished and in no category.
    $item = (object) [
        'id_category_default' => 0,
        'sku' => 'OC-' . $run, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0, 'weight' => 0,
        'is_virtual' => 0, 'state' => 0, 'modified' => $now, 'meta_data' => '{}', 'layouts' => '{}',
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $owned['items'][] = FixtureIds::id('alfa_items', (int) $item->id);
    $pricedItem = (int) $item->id;

    foreach ([[$foreignId, 7.0], [(int) $default->getId(), 9.0]] as [$currencyOfRow, $value]) {
        $price = (object) [
            'value' => $value, 'item_id' => $pricedItem, 'combination_id' => null, 'mode' => 'price',
            'currency_id' => $currencyOfRow, 'usergroup_id' => 0, 'user_id' => 0, 'country_id' => 0,
            'state' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_items_prices', $price, 'id');
        $owned['prices'][] = FixtureIds::id('alfa_items_prices', (int) $price->id);
    }

    $priced = static function (int $orderId) use ($pricedItem): array {
        $context = OrderHelper::buildOrderPriceContext($orderId);
        $result  = (new PriceCalculator())->calculate($pricedItem, 1, $context);

        return [$context->getCurrencyId(), round($result->getBasePrice()->getAmount(), 3), $result->getBasePrice()->getCurrency()->getCode()];
    };

    $check('[OC4] ★ a line is priced in the order\'s own currency, never the shop\'s: the same product is 7.000 on the order in the run\'s currency and 9.00 on the order in the shop\'s',
        [
            'foreign' => $outcome(static fn () => $priced($oForeign)),
            'control' => $outcome(static fn () => $priced($oControl)),
        ],
        [
            'foreign' => ['returned' => [$foreignId, 7.0, $foreignCode]],
            'control' => ['returned' => [(int) $default->getId(), 9.0, $default->getCode()]],
        ]);

    $fPay  = $pay($oForeign, 40.0);
    $fShip = $ship($oForeign, 5.0);
    $fItem = $outcome(static fn () => $orderModel()->getItem($oForeign));
    $fItem = $fItem['returned'] ?? null;
    $fFacts = $outcome(static fn () => OrderFacts::forOrder($oForeign));
    $fFacts = $fFacts['returned'] ?? null;

    $check('[OC4] ★ its payment and its shipment are stamped with its currency, its facts are measured at its scale, the order screen\'s amounts are Money in it, and the ledger hands its rows back in it',
        [
            'payment'  => (int) $oracle->setQuery("SELECT id_currency FROM `{$p}alfa_order_payments` WHERE id = " . $fPay)->loadResult(),
            'shipment' => (int) $oracle->setQuery("SELECT id_currency FROM `{$p}alfa_order_shipments` WHERE id = " . $fShip)->loadResult(),
            'facts'    => [$fFacts->currency_scale ?? null, $fFacts->paid_real ?? null, $fFacts->balance ?? null],
            'screen'   => [
                $named($fItem->currency ?? null),
                ($fItem->items[0]->total_price_tax_incl ?? null) instanceof Money ? $fItem->items[0]->total_price_tax_incl->getCurrency()->getCode() : null,
                ($fItem->balance ?? null) instanceof Money ? $fItem->balance->format() : null,
            ],
            'ledger'   => (static function () use ($oForeign): ?string {
                $rows = PaymentLedger::getByOrder(orderId: $oForeign);

                return ($rows[0]->amount ?? null) instanceof Money ? $rows[0]->amount->getCurrency()->getCode() : null;
            })(),
        ],
        [
            'payment'  => $foreignId,
            'shipment' => $foreignId,
            'facts'    => [3, 40.0, 65.0],
            'screen'   => [[$foreignCode, 3], $foreignCode, $foreign->format(65.0)],
            'ledger'   => $foreignCode,
        ]);

    // A document of that order freezes the order's own currency in its header.
    $fDraft = [
        'doc_type'  => $fxSales,
        'id_order'  => $oForeign,
        'id_series' => $salesSeries,
        'language'  => $language,
        'lines'     => OrderItemLines::buildSalesLines(
            orderId: $oForeign, docType: $fxSales,
            picks: [$lineOf($oForeign) => ['selected' => 1, 'quantity' => 1]], language: $language,
        ),
    ];
    $app->loadIdentity($super);
    $fDocument = DocumentIssuer::issue($fDraft, true, false);
    $app->loadIdentity(new User(0));
    $owned['documents'][] = FixtureIds::id('alfa_documents', (int) $fDocument->id);
    $fHeader = $oracle->setQuery("SELECT id_currency, currency_code, currency_scale, total_tax_incl FROM `{$p}alfa_documents` WHERE id = " . (int) $fDocument->id)->loadAssoc();

    $check('[OC4] ★ a document of that order names the order\'s own currency in its header, by id, by code and by scale, and is read back in it',
        [
            'header' => [(int) ($fHeader['id_currency'] ?? 0), (string) ($fHeader['currency_code'] ?? ''), $fHeader['currency_scale'] === null ? null : (int) $fHeader['currency_scale'], round((float) ($fHeader['total_tax_incl'] ?? 0), 3)],
            'read'   => $named(DocumentMoney::currencyOf((object) (['id_order' => $oForeign] + $fHeader))),
        ],
        [
            'header' => [$foreignId, $foreignCode, 3, 100.0],
            'read'   => [$foreignCode, 3],
        ]);
} catch (\Throwable $e) {
    $app->loadIdentity(new User(0));
    $raised('[OC4]', $e);
}

// ═══ [OC5] an order that names no currency refuses every command ════════════
echo "\nAn order that names no currency refuses every command\n";

// ── a line: preview, add, edit, remove ──────────────────────────────────────
try {
    $zLine  = $malformed('line');
    $lineId = $lineOf($zLine);
    $was    = $footprint($zLine);
    $app->getMessageQueue(true);

    $plan = $outcome(static fn () => $orderModel()->planOrderItemLine(data: ['id' => $lineId, 'id_order' => $zLine, 'id_item' => $ghostItem, 'quantity' => 2]));

    $write = static function (\Closure $call) use ($orderModel, $app): array {
        $model = $orderModel();
        $app->getMessageQueue(true);

        try {
            $ok = $call($model);
        } catch (\Throwable $e) {
            return ['threw ' . \get_class($e) . ': ' . $e->getMessage()];
        }

        $queue = $app->getMessageQueue(true);

        return [$ok, (string) $model->getError(), (string) (end($queue)['message'] ?? '')];
    };

    $edit = $write(static function ($model) use ($lineId, $zLine, $ghostItem) {
        $data = ['id' => $lineId, 'id_order' => $zLine, 'id_item' => $ghostItem, 'quantity' => 3];

        return $model->saveOrderItem($data);
    });
    $add = $write(static function ($model) use ($zLine, $ghostItem) {
        $data = ['id' => 0, 'id_order' => $zLine, 'id_item' => $ghostItem, 'quantity' => 1];

        return $model->saveOrderItem($data);
    });
    $remove = $write(static fn ($model) => $model->deleteOrderItem($lineId, $zLine));
    $said   = [false, $sentence, htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8')];

    $check('[OC5] ★ a line: the preview of an edit is refused with the sentence, and saving an edit, adding a line and removing one each answer false with the sentence on the model and, escaped, in the message queue; the order and its line are as they were',
        ['preview' => $plan, 'edit' => $edit, 'add' => $add, 'remove' => $remove, 'unchanged' => $footprint($zLine) === $was],
        ['preview' => $refusal, 'edit' => $said, 'add' => $said, 'remove' => $said, 'unchanged' => true]);

    $check('[OC5] ★ the pricing context of such an order is refused: no line is priced in a context with no currency, where a product priced per currency reads as free',
        [
            'context' => $outcome(static fn () => OrderHelper::buildOrderPriceContext($zLine)->getCurrencyId()),
            'lines'   => $outcome(static fn () => \count(OrderHelper::getOrderItems($zLine))),
            'dangling' => $outcome(static fn () => OrderHelper::buildOrderPriceContext($dReader)->getCurrencyId()),
        ],
        ['context' => $refusal, 'lines' => $refusal, 'dangling' => $refusal]);
} catch (\Throwable $e) {
    $raised('[OC5] line', $e);
}

// ── a payment ───────────────────────────────────────────────────────────────
try {
    $zPay   = $newOrder('pay');
    $paidId = $pay($zPay, 40.0);
    $malform($zPay);
    $was    = $footprint($zPay);

    $post = ['id' => 0, 'id_order' => $zPay, 'amount' => 5.0, 'payment_type' => 'payment', 'transaction_status' => 'pending',
        'id_payment_method' => 0, 'payment_method' => 'Order currency suite'];

    $verdict = static fn (array $result): array => [$result['outcome'] ?? null, $result['reason'] ?? null];

    $check('[OC5] ★ a payment: booking one, changing one, settling one, removing one and the order popup\'s save are each refused with the sentence before the ledger writes; a refund, a reversal and a chargeback answer "refused" with it as their reason; the order and its payment row are as they were',
        [
            'create'     => $outcome(static fn () => PaymentLedger::create(data: ['id_order' => $zPay, 'amount' => 10.0, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'id_payment_method' => 0, 'payment_method' => 'Order currency suite'])),
            'update'     => $outcome(static fn () => PaymentLedger::update(id: $paidId, data: ['id_order' => $zPay, 'note' => 'changed ' . $run])),
            'settle'     => $outcome(static fn () => PaymentLedger::updateIfStatus(id: $paidId, data: ['id_order' => $zPay, 'transaction_status' => 'cancelled'], expectedStatus: 'completed')),
            'delete'     => $outcome(static fn () => PaymentLedger::delete($paidId, $zPay)),
            'popup'      => $outcome(static fn () => $orderModel()->saveOrderPayment($post)),
            'refund'     => $outcome(static fn () => $verdict(PaymentLedger::refundPayment(paymentId: $paidId, amount: null, options: ['reason' => 'OC' . $run]))),
            'reversal'   => $outcome(static fn () => $verdict(PaymentLedger::recordReversal(rowId: $paidId, amount: null, options: []))),
            'chargeback' => $outcome(static fn () => $verdict(PaymentLedger::recordChargeback(paymentId: $paidId, amount: Money::of(5.0, $default), options: []))),
            'unchanged'  => $footprint($zPay) === $was,
        ],
        [
            'create'     => $refusal,
            'update'     => $refusal,
            'settle'     => $refusal,
            'delete'     => $refusal,
            'popup'      => $refusal,
            'refund'     => ['returned' => [PaymentLedger::OUTCOME_NOT_REFUNDABLE, $sentence]],
            'reversal'   => ['returned' => [PaymentLedger::OUTCOME_REFUSED, $sentence]],
            'chargeback' => ['returned' => [PaymentLedger::OUTCOME_REFUSED, $sentence]],
            'unchanged'  => true,
        ]);

    $check('[OC5] ★ and what a command reads before it writes is refused the same way: the payment row as Money, the order\'s balance, what is still refundable; an order with an id that names no currency row is refused like one with none',
        [
            'row'        => $outcome(static fn () => PaymentLedger::get($paidId) !== null),
            'balance'    => $outcome(static fn () => PaymentLedger::balance($zPay)->format()),
            'refundable' => $outcome(static fn () => PaymentLedger::refundableRemainder($paidId)->format()),
            'facts'      => $outcome(static fn () => OrderFacts::forOrder($zPay)->balance),
            'dangling'   => $outcome(static fn () => PaymentLedger::create(data: ['id_order' => $dReader, 'amount' => 10.0, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'id_payment_method' => 0, 'payment_method' => 'Order currency suite'])),
        ],
        ['row' => $refusal, 'balance' => $refusal, 'refundable' => $refusal, 'facts' => $refusal, 'dangling' => $refusal]);
} catch (\Throwable $e) {
    $raised('[OC5] payment', $e);
}

// ── a wallet spend ──────────────────────────────────────────────────────────
// Re-authored 2026-10-01 (order-currency fix pass, part 2: the wallet ledger's
// spend reads the order's currency through the one reader). Until then the
// spend put the shop's currency in place of such an order's. A spend the order
// could take was debited and undone only because the payments ledger behind
// it refused its row; one above what the order owed was refused as an
// overpayment, measured and worded in the shop's currency; and an order whose
// currency names no row was refused as an order in another currency. What
// staff read carried the ledger's class name in front of it. The ledger's
// refusal has two texts: reason(), the plain sentence a screen shows, and the
// message, which adds the ledger's name for the log.
try {
    $ofMember = ['id_user' => $member, 'customer_is_guest' => 0];
    $zWallet  = $malformed('wallet', 'zero', $ofMember);
    $zWalletB = $malformed('walletb', 'zero', $ofMember);
    $dWallet  = $malformed('walletd', 'dangling', $ofMember);
    $fWallet  = $foreign !== null ? $newOrder('walletf', $foreign, $ofMember) : 0;
    $zTask    = $malformed('wallett', 'zero', $ofMember);
    $spendOrders = [$zWallet, $zWalletB, $dWallet, $fWallet];
    $was      = array_map($footprint, $spendOrders);
    $entries  = static fn (): int => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . $member)->loadResult();
    $rowsWas  = $entries();

    /** What a spend did: that it was made, or the class it threw, its message for the log and its plain reason for a screen. */
    $spendOf = static function (int $orderId, float $amount) use ($db, $p, $short): array {
        try {
            CustomerCreditLedger::spendOnOrder(
                order: $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . $orderId)->loadObject(),
                amount: $amount,
            );

            return ['spent' => true];
        } catch (\Throwable $e) {
            return ['threw' => $short($e), 'log' => $e->getMessage(), 'shown' => $e instanceof CreditNoteRefusedException ? $e->reason() : null];
        }
    };

    $plain = ['threw' => 'CreditNoteRefusedException', 'log' => 'CustomerCreditLedger: ' . $sentence, 'shown' => $sentence];

    $check('[OC5] ★ a wallet spend: paying such an order from the customer\'s credit is refused in the sentence itself, whatever is asked: an amount the order could take, one above it, and an order whose currency names no row. The refusal is the ledger\'s own: what a screen shows is the sentence with no class name in front, and the log keeps the ledger\'s name. An order in another currency is refused in the words it always was. Nothing of any spend stands: the wallet still holds 50.00, it has no new entry, and no order has a payment row',
        [
            'within'    => $spendOf($zWallet, 20.0),
            'beyond'    => $spendOf($zWalletB, 150.0),
            'dangling'  => $spendOf($dWallet, 20.0),
            'foreign'   => $spendOf($fWallet, 20.0)['log'] ?? null,
            'wallet'    => round(CustomerCreditLedger::balance($member), 2),
            'entries'   => $entries() - $rowsWas,
            'unchanged' => array_map($footprint, $spendOrders) === $was,
        ],
        [
            'within'    => $plain,
            'beyond'    => $plain,
            'dangling'  => $plain,
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...non-default currency; credit spending is not supported yet.'.
            'foreign'   => 'CustomerCreditLedger: the order is in a non-default currency; credit spending is not supported yet.',
            'wallet'    => 50.0,
            'entries'   => 0,
            'unchanged' => true,
        ]);

    /**
     * POST order.payFromCredit as the payments panel's "Pay from credit" button does.
     *
     * @return array{0: string, 1: string} The type and the text of the last message it queued.
     */
    $payTask = static function (int $orderId, string $amount) use ($app, $factory, $super): array {
        $input = $app->getInput();
        $app->getSession()->set('session.counter', 2);
        $token = Session::getFormToken();
        $input->post->set($token, '1');

        foreach (['id_order' => $orderId, 'credit_spend_amount' => $amount] as $key => $value) {
            $input->set($key, $value);
            $input->post->set($key, $value);
        }

        $app->loadIdentity($super);
        $app->getMessageQueue(true);

        try {
            if (!Session::checkToken()) {
                return ['the form token was not accepted', ''];
            }

            $factory->createController('Order', 'Administrator', [], $app, $input)->payFromCredit();
        } catch (\Throwable $e) {
            return ['threw ' . \get_class($e), $e->getMessage()];
        } finally {
            $input->post->set($token, null);

            foreach (['id_order', 'credit_spend_amount'] as $key) {
                $input->set($key, null);
                $input->post->set($key, null);
            }

            $app->loadIdentity(new User(0));
        }

        $queue = $app->getMessageQueue(true);
        $last  = end($queue) ?: [];

        return [(string) ($last['type'] ?? ''), (string) ($last['message'] ?? '')];
    };

    $wasTask = $footprint($zTask);
    $queued  = $payTask($zTask, '150');

    // What the screen prints is the ledger's message until the task reads the
    // refusal's reason(); this holds for both, and pins that the sentence is
    // what it ends in and that nothing was written.
    $check('[OC5] ★ and the order screen\'s "Pay from credit" answers the same refusal for an amount above what the order could take: an error that ends in the sentence, escaped, and nothing is written',
        [
            'task'      => [$queued[0], str_ends_with($queued[1], htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8'))],
            'wallet'    => round(CustomerCreditLedger::balance($member), 2),
            'entries'   => $entries() - $rowsWas,
            'unchanged' => $footprint($zTask) === $wasTask,
        ],
        ['task' => ['error', true], 'wallet' => 50.0, 'entries' => 0, 'unchanged' => true]);
} catch (\Throwable $e) {
    $raised('[OC5] wallet', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ── a shipment ──────────────────────────────────────────────────────────────
try {
    $zShip    = $newOrder('ship');
    $parcelId = $ship($zShip, 5.0);
    $malform($zShip);
    $was      = $footprint($zShip);
    $post     = ['id' => 0, 'id_order' => $zShip, 'id_shipment_method' => 0, 'shipment_method_name' => 'Order currency suite', 'shipping_cost_tax_incl' => 1.0, 'shipping_cost_tax_excl' => 1.0];

    $check('[OC5] ★ a shipment: creating a parcel, changing one, moving its status, removing one and the order popup\'s save are each refused with the sentence before the ledger writes; the order and its parcel are as they were',
        [
            'create'    => $outcome(static fn () => ShipmentLedger::create(data: ['id_order' => $zShip, 'id_shipment_method' => 0, 'shipment_method_name' => 'Order currency suite', 'shipping_cost_tax_incl' => 2.0, 'shipping_cost_tax_excl' => 2.0])),
            'update'    => $outcome(static fn () => ShipmentLedger::update(id: $parcelId, data: ['id_order' => $zShip, 'tracking_number' => 'OC' . $run])),
            'status'    => $outcome(static fn () => ShipmentLedger::updateIfStatus(id: $parcelId, data: ['id_order' => $zShip, 'status' => 'shipped'], expectedStatus: 'pending')),
            'delete'    => $outcome(static fn () => ShipmentLedger::delete($parcelId, $zShip)),
            'popup'     => $outcome(static fn () => $orderModel()->saveOrderShipment($post)),
            'unchanged' => $footprint($zShip) === $was,
        ],
        ['create' => $refusal, 'update' => $refusal, 'status' => $refusal, 'delete' => $refusal, 'popup' => $refusal, 'unchanged' => true]);
} catch (\Throwable $e) {
    $raised('[OC5] shipment', $e);
}

// ── a document ──────────────────────────────────────────────────────────────
try {
    $app->loadIdentity($super);

    // The draft is built while the order still names its currency: the issue
    // form of an order that names none cannot build one.
    $zDoc    = $newOrder('doc');
    $picks   = [$lineOf($zDoc) => ['selected' => 1, 'quantity' => 1]];
    $zDraft  = [
        'doc_type' => $fxSales, 'id_order' => $zDoc, 'id_series' => $salesSeries, 'language' => $language,
        'lines' => OrderItemLines::buildSalesLines(orderId: $zDoc, docType: $fxSales, picks: $picks, language: $language),
    ];
    $malform($zDoc);
    $was     = $footprint($zDoc);
    $numbers = [$nextNumberOf($salesSeries), $nextNumberOf($creditSeries)];

    $preview = $outcome(static fn () => DocumentIssuer::preview($zDraft));
    $preview = $preview['returned'] ?? null;
    $issued  = (static function () use ($zDraft): array {
        try {
            $document = DocumentIssuer::issue($zDraft, true, false);

            return ['issued', (int) $document->id];
        } catch (\Throwable $e) {
            $refused = DocumentRefusedException::in($e);

            return ['refused', $refused?->key(), $refused?->operatorText(), str_contains($e->getMessage(), 'names no currency')];
        }
    })();

    $check('[OC5] ★ a document: the issue form\'s lines cannot be built, the preview answers invalid with the sentence\'s key, and issuing is refused with it under the order lock, before a number is drawn: no document exists and the series still offers the same number',
        [
            'form'      => $outcome(static fn () => \count(OrderItemLines::buildSalesLines(orderId: $zDoc, docType: $fxSales, picks: $picks, language: $language))),
            'preview'   => [$preview->valid ?? null, $preview->refusal_key ?? null, $preview->currency_code ?? null],
            'issue'     => $issued,
            'words'     => Text::_('COM_ALFA_ORDER_CURRENCY_MISSING') === $sentence,
            'number'    => $nextNumberOf($salesSeries) - $numbers[0],
            'unchanged' => $footprint($zDoc) === $was,
        ],
        [
            'form'      => $refusal,
            'preview'   => [false, 'COM_ALFA_ORDER_CURRENCY_MISSING', ''],
            'issue'     => ['refused', 'COM_ALFA_ORDER_CURRENCY_MISSING', $sentence, true],
            'words'     => true,
            'number'    => 0,
            'unchanged' => true,
        ]);

    // A credit: the document it corrects names its own currency, and its order
    // names none. Nothing is issued against that order, whatever the type.
    $zCredit  = $newOrder('credit');
    $cLine    = $lineOf($zCredit);
    $cInvoice = DocumentIssuer::issue([
        'doc_type' => $fxSales, 'id_order' => $zCredit, 'id_series' => $salesSeries, 'language' => $language,
        'lines' => OrderItemLines::buildSalesLines(orderId: $zCredit, docType: $fxSales, picks: [$cLine => ['selected' => 1, 'quantity' => 1]], language: $language),
    ], true, false);
    $owned['documents'][] = FixtureIds::id('alfa_documents', (int) $cInvoice->id);
    $cLines = $oracle->setQuery("SELECT * FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $cInvoice->id)->loadAssocList() ?: [];
    $malform($zCredit);
    $was     = $footprint($zCredit);
    $numbers = [$nextNumberOf($salesSeries), $nextNumberOf($creditSeries)];
    $cDraft  = [
        'doc_type' => $fxCredit, 'id_order' => $zCredit, 'id_series' => $creditSeries, 'language' => $language,
        'id_corrects' => (int) $cInvoice->id,
        'lines' => array_map(static fn (array $line): array => array_diff_key($line, ['id' => 1, 'id_document' => 1]), $cLines),
    ];
    $cPreview = $outcome(static fn () => DocumentIssuer::preview($cDraft));
    $cPreview = $cPreview['returned'] ?? null;
    $cIssued  = (static function () use ($cDraft): array {
        try {
            $document = DocumentIssuer::issue($cDraft, true, false);

            return ['issued', (int) $document->id];
        } catch (\Throwable $e) {
            return ['refused', DocumentRefusedException::in($e)?->key()];
        }
    })();

    $check('[OC5] ★ a correction: a credit for a document of such an order is refused with the same key, in the preview and at the issue, though the corrected document names its own currency: the order keeps its one document and neither series moved',
        [
            'invoice'   => [(int) $cInvoice->id > 0, \count($cLines)],
            'preview'   => [$cPreview->valid ?? null, $cPreview->refusal_key ?? null],
            'issue'     => $cIssued,
            'numbers'   => [$nextNumberOf($salesSeries) - $numbers[0], $nextNumberOf($creditSeries) - $numbers[1]],
            'unchanged' => $footprint($zCredit) === $was,
        ],
        [
            'invoice'   => [true, 1],
            'preview'   => [false, 'COM_ALFA_ORDER_CURRENCY_MISSING'],
            'issue'     => ['refused', 'COM_ALFA_ORDER_CURRENCY_MISSING'],
            'numbers'   => [0, 0],
            'unchanged' => true,
        ]);
} catch (\Throwable $e) {
    $raised('[OC5] document', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ── a status change, an edit, a delete ──────────────────────────────────────
try {
    $zStatus = $malformed('status');
    $was     = $footprint($zStatus, ['order.transition_refused']);
    $moved   = $outcome(static fn () => Transition::for($zStatus)->to($statusB)->byUser(0)->save());
    $refused = $oracle->setQuery(
        "SELECT summary FROM `{$p}alfa_order_activity_log` WHERE id_order = {$zStatus} AND event = 'order.transition_refused' ORDER BY id",
    )->loadColumn() ?: [];

    $check('[OC5] ★ a status change: the transition answers false and writes nothing but its own refusal on the order\'s timeline, which states the reason in the sentence\'s words; the order stays in its status; an ordinary order still moves',
        [
            'reason'    => $outcome(static fn () => Transition::refusalReason($zStatus, $statusB)),
            'save'      => $moved,
            'status'    => $statusOf($zStatus) === $statusA,
            'timeline'  => [\count($refused), str_contains($refused[0] ?? '', rtrim($sentence, '.'))],
            'unchanged' => $footprint($zStatus, ['order.transition_refused']) === $was,
            'control'   => (static function () use ($newOrder, $statusB, $statusOf): array {
                $ordinary = $newOrder('moves');

                return [Transition::for($ordinary)->to($statusB)->byUser(0)->save(), $statusOf($ordinary) === $statusB];
            })(),
        ],
        [
            'reason'    => ['returned' => rtrim($sentence, '.')],
            'save'      => ['returned' => false],
            'status'    => true,
            'timeline'  => [1, true],
            'unchanged' => true,
            'control'   => [true, true],
        ]);

    $app->loadIdentity($super);
    $zEdit = $malformed('edit');
    $was   = $footprint($zEdit);
    $saved = $outcome(static function () use ($orderModel, $zEdit, $run) {
        $model = $orderModel();

        return $model->save($model->prefillData($zEdit, ['note' => 'changed ' . $run]));
    });

    $check('[OC5] ★ an edit: saving such an order is refused with the sentence before anything is written, through the screen\'s save and the API\'s alike',
        ['save' => $saved, 'unchanged' => $footprint($zEdit) === $was],
        ['save' => $refusal, 'unchanged' => true]);

    $zDelete = $malformed('delete');
    $keep    = $newOrder('kept');
    $was     = [$footprint($zDelete), $footprint($keep)];
    $deleted = (static function () use ($orderModel, $zDelete, $keep): array {
        $model = $orderModel();
        $pks   = [$keep, $zDelete];

        try {
            return [$model->delete($pks), (string) $model->getError()];
        } catch (\Throwable $e) {
            return ['threw ' . \get_class($e) . ': ' . $e->getMessage()];
        }
    })();

    $check('[OC5] ★ a delete: a selection that holds such an order is refused whole, with the sentence as the model\'s error; both orders stand as they were',
        ['delete' => $deleted, 'unchanged' => [$footprint($zDelete), $footprint($keep)] === $was],
        ['delete' => [false, $sentence], 'unchanged' => true]);
} catch (\Throwable $e) {
    $raised('[OC5] status, edit, delete', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ── the REST verbs ──────────────────────────────────────────────────────────
/**
 * The REST order operations as the route reaches them; the answer body is not
 * rendered here.
 */
final class OrderCurrencySuiteOrderopsController extends \Alfa\Component\Alfa\Api\Controller\OrderopsController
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

/**
 * The REST orders controller as the route reaches it, for DELETE.
 */
final class OrderCurrencySuiteOrdersController extends \Alfa\Component\Alfa\Api\Controller\OrdersController
{
    /**
     * @var string
     */
    protected $name = 'orders';
}

try {
    $rest = static function (string $task, int $orderId, array $route, array $body, string $controller = OrderCurrencySuiteOrderopsController::class) use ($app, $factory, $super): array {
        $input = new Input([]);
        $input->post->set('id', $orderId);
        $input->set('id', $orderId);

        foreach ($route as $name => $value) {
            $input->post->set($name, $value);
            $input->set($name, $value);
        }

        $input->set('data', $body);
        $app->loadIdentity($super);

        try {
            (new $controller([], $factory, $app, $input))->execute($task);

            return [0, 'no refusal', ''];
        } catch (\Throwable $e) {
            return [(int) $e->getCode(), $e instanceof Save ? 'Save' : ($e instanceof ResourceNotFound ? 'ResourceNotFound' : \get_class($e)), $e->getMessage()];
        } finally {
            $app->loadIdentity(new User(0));
        }
    };

    $zRest    = $newOrder('rest');
    $restPaid = $pay($zRest, 10.0, 'pending');
    $restShip = $ship($zRest, 2.0);
    $malform($zRest);
    $was      = $footprint($zRest, ['order.transition_refused']);
    $conflict = [409, 'Save', $sentence];
    // A new parcel names its shipping method, or the verb refuses its body (400) before it reads the order. The verb
    // reads the order's currency before it reads the method, so an id that names no method is enough to reach the
    // refusal under test, on any install, and the arm depends on no method of the shop's.
    $noMethod = 1 + (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_shipments`")->loadResult();

    $check('[OC5] ★ REST: every verb on such an order answers 409 with the sentence, where an unhandled refusal would read "Internal server error": add a payment, settle one, refund one, add a line, change one, remove one, add a shipment, change one, move the status, delete the order; the order is as it was',
        [
            'addPayment'     => $rest('addPayment', $zRest, [], ['amount' => 1.0]),
            'settlePayment'  => $rest('settlePayment', $zRest, ['paymentId' => $restPaid], ['to_status' => 'completed']),
            'refundPayment'  => $rest('refundPayment', $zRest, ['paymentId' => $restPaid], []),
            'addLine'        => $rest('addLine', $zRest, [], ['id_item' => $ghostItem, 'quantity' => 1]),
            'updateLine'     => $rest('updateLine', $zRest, ['lineId' => $lineOf($zRest)], ['quantity' => 2]),
            'removeLine'     => $rest('removeLine', $zRest, ['lineId' => $lineOf($zRest)], []),
            'addShipment'    => $rest('addShipment', $zRest, [], ['id_shipment_method' => $noMethod, 'shipping_cost_tax_incl' => 1.0]),
            'updateShipment' => $rest('updateShipment', $zRest, ['shipmentId' => $restShip], ['tracking_number' => 'OC' . $run]),
            'changeStatus'   => $rest('changeStatus', $zRest, [], ['id_order_status' => $statusB]),
            'delete'         => $rest('delete', $zRest, [], [], OrderCurrencySuiteOrdersController::class),
            'unchanged'      => $footprint($zRest, ['order.transition_refused']) === $was,
        ],
        [
            'addPayment'     => $conflict,
            'settlePayment'  => $conflict,
            'refundPayment'  => $conflict,
            'addLine'        => $conflict,
            'updateLine'     => $conflict,
            'removeLine'     => $conflict,
            'addShipment'    => $conflict,
            'updateShipment' => $conflict,
            'changeStatus'   => $conflict,
            'delete'         => $conflict,
            'unchanged'      => true,
        ]);

    $check('[OC5] REST: a verb on an ordinary order is not refused for its currency',
        (static function () use ($rest, $newOrder, $statusB, $sentence): array {
            $ordinary = $newOrder('restok');
            $answer   = $rest('changeStatus', $ordinary, [], ['id_order_status' => $statusB]);

            return [$answer[0], $answer[2] === $sentence];
        })(),
        [0, false]);
} catch (\Throwable $e) {
    $raised('[OC5] REST', $e);
}

// ── a void: the only correction of a document, and a command like the rest ──
// Added 2026-10-01 (review OC-RV-1: a document of an order that names no
// currency could still be voided, through the back office and through REST,
// and a void of a credit note paid into the customer's credit account took
// the money back).
/**
 * The REST documents controller as the route reaches it; the answer body is
 * not rendered here.
 */
final class OrderCurrencySuiteDocumentsController extends \Alfa\Component\Alfa\Api\Controller\DocumentsController
{
    /**
     * @var string
     */
    protected $name = 'documents';

    /**
     * @param   integer|null  $id  The document id the verb finished on.
     *
     * @return  static
     */
    public function displayItem($id = null)
    {
        return $this;
    }
}

try {
    $app->loadIdentity($super);

    /** An issued sales document of a fixture order, on the run's own type and series. */
    $issueSales = static function (int $orderId) use ($fxSales, $salesSeries, $language, $lineOf, &$owned): object {
        $document = DocumentIssuer::issue([
            'doc_type' => $fxSales, 'id_order' => $orderId, 'id_series' => $salesSeries, 'language' => $language,
            'lines' => OrderItemLines::buildSalesLines(orderId: $orderId, docType: $fxSales, picks: [$lineOf($orderId) => ['selected' => 1, 'quantity' => 1]], language: $language),
        ], true, false);
        $owned['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    /**
     * A member's paid order with its invoice and a credit note for it, frozen
     * for the customer's credit account and paid into it while the order
     * still names its currency.
     *
     * @return array{0: int, 1: object} The order id and the credit note.
     */
    $walletNote = static function (string $name) use ($newOrder, $pay, $issueSales, $lineOf, $member, $fxCredit, $creditSeries, &$owned): array {
        $orderId = $newOrder($name, null, ['id_user' => $member, 'customer_is_guest' => 0]);
        $pay($orderId, 100.0);
        $invoice = $issueSales($orderId);
        $result  = CreditCalculator::calculate(input: new CreditInput(
            orderId: $orderId, docType: $fxCredit, seriesId: $creditSeries, correctsId: (int) $invoice->id,
            itemPicks: [$lineOf($orderId) => ['selected' => 1, 'quantity' => 1]], postedCharges: [], actorId: 0, printNote: null,
        ));
        $note = DocumentIssuer::issue($result->draft + ['credit_destination' => CustomerCreditLedger::CREDIT_NOTE_DESTINATION], true, false);
        $owned['documents'][] = FixtureIds::id('alfa_documents', (int) $note->id);
        CustomerCreditLedger::applyCreditNote(document: $note, userId: $member);

        return [$orderId, $note];
    };

    $zVoidA = $newOrder('voida');
    $iVoidA = $issueSales($zVoidA);
    $zVoidB = $newOrder('voidb');
    $iVoidB = $issueSales($zVoidB);
    $cVoid  = $newOrder('voidc');
    $iVoidC = $issueSales($cVoid);
    [$zNoteA, $nNoteA] = $walletNote('notea');
    [$zNoteB, $nNoteB] = $walletNote('noteb');

    $walletEntries = static fn (): int => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = " . $member)->loadResult();
    $walletWas     = [round(CustomerCreditLedger::balance($member), 2), $walletEntries()];

    foreach ([$zVoidA, $zVoidB, $zNoteA, $zNoteB] as $orderId) {
        $malform($orderId);
    }

    /** A document as another request reads it: its status, and whether it carries a void stamp. */
    $documentState = static fn (int $documentId): array => array_map('intval', (array) $oracle->setQuery(
        "SELECT status, voided_at IS NOT NULL FROM `{$p}alfa_documents` WHERE id = " . $documentId,
    )->loadRow());
    $voidLines = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = 'document.voided'",
    )->loadResult();

    /**
     * POST documents.void as the back office's Void form does.
     *
     * @return array{0: string, 1: string} The type and the text of the last message it queued.
     */
    $voidTask = static function (int $documentId, string $reason) use ($app, $factory, $super): array {
        $input = $app->getInput();
        $app->getSession()->set('session.counter', 2);
        $token = Session::getFormToken();
        $input->post->set($token, '1');

        foreach (['id' => $documentId, 'reason' => $reason] as $key => $value) {
            $input->set($key, $value);
            $input->post->set($key, $value);
        }

        $app->loadIdentity($super);
        $app->getMessageQueue(true);

        try {
            if (!Session::checkToken()) {
                return ['the form token was not accepted', ''];
            }

            $factory->createController('Documents', 'Administrator', [], $app, $input)->void();
        } catch (\Throwable $e) {
            return ['threw ' . \get_class($e), $e->getMessage()];
        } finally {
            $input->post->set($token, null);

            foreach (['id', 'reason'] as $key) {
                $input->set($key, null);
                $input->post->set($key, null);
            }
        }

        $queue = $app->getMessageQueue(true);
        $last  = end($queue) ?: [];

        return [(string) ($last['type'] ?? ''), (string) ($last['message'] ?? '')];
    };

    // Asked before any void is tried: a read, of a document that is still issued.
    $strategies = $outcome(static fn (): array => array_map(
        static fn (object $verdict): array => [$verdict->available, (string) $verdict->reason, Text::_('COM_ALFA_CORRECTION_REASON_' . strtoupper((string) $verdict->reason))],
        CorrectionStrategies::forDocument((int) $iVoidA->id, $super),
    ));
    $ordinaryVoid = $outcome(static fn (): bool => CorrectionStrategies::forDocument((int) $iVoidC->id, $super)[CorrectionStrategies::VOID]->available);

    $said   = ['error', htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8')];
    $issued = [DocumentHelper::STATUS_ISSUED, 0];
    $why    = 'order-currency-suite ' . $run;

    $check('[OC5] ★ a void: a document of such an order is not voided. The back office\'s Void form answers the sentence, escaped, and the REST verb answers 409 with it; the document is still issued and the order\'s timeline has no line of a void; an ordinary order\'s document is still voided',
        [
            'back office' => [$voidTask((int) $iVoidA->id, $why), $documentState((int) $iVoidA->id), $voidLines($zVoidA)],
            'REST'        => [$rest('void', (int) $iVoidB->id, [], ['reason' => $why], OrderCurrencySuiteDocumentsController::class), $documentState((int) $iVoidB->id), $voidLines($zVoidB)],
            'ordinary'    => [$voidTask((int) $iVoidC->id, $why)[0], $documentState((int) $iVoidC->id), $voidLines($cVoid)],
        ],
        [
            'back office' => [$said, $issued, 0],
            'REST'        => [[409, 'Save', $sentence], $issued, 0],
            'ordinary'    => ['success', [DocumentHelper::STATUS_VOIDED, 1], 1],
        ]);

    $check('[OC5] ★ a void of a credit note that was paid into the customer\'s credit account takes nothing back from it: both routes refuse it the same way, the note is still issued, and the wallet holds what it held, with no new entry',
        [
            'paid in'     => $walletWas[0],
            'back office' => [$voidTask((int) $nNoteA->id, $why), $documentState((int) $nNoteA->id), $voidLines($zNoteA)],
            'REST'        => [$rest('void', (int) $nNoteB->id, [], ['reason' => $why], OrderCurrencySuiteDocumentsController::class), $documentState((int) $nNoteB->id), $voidLines($zNoteB)],
            'wallet'      => [round(CustomerCreditLedger::balance($member), 2) - $walletWas[0], $walletEntries() - $walletWas[1]],
        ],
        [
            'paid in'     => 250.0,
            'back office' => [$said, $issued, 0],
            'REST'        => [[409, 'Save', $sentence], $issued, 0],
            'wallet'      => [0.0, 0],
        ]);

    $unavailable = [false, 'order_currency_missing', $sentence];

    $check('[OC5] ★ and no correction of such a document is offered: correcting it, voiding and replacing it, and voiding it each answer unavailable, in the sentence; an ordinary order\'s document can still be voided',
        ['malformed' => $strategies, 'ordinary' => $ordinaryVoid],
        [
            'malformed' => ['returned' => ['incremental' => $unavailable, 'void_and_replace' => $unavailable, 'void' => $unavailable]],
            'ordinary'  => ['returned' => true],
        ]);
} catch (\Throwable $e) {
    $raised('[OC5] void', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ── a credit to the customer's credit account ───────────────────────────────
// Added 2026-10-01 (order-currency fix pass, part 2: the wallet ledger's
// currency test no longer takes an unset currency for the wallet's own). A
// credit note carries its order's currency. Before a number is drawn the
// wallet's contract is asked with the order's stored currency id, and an
// order that names none passed its currency test: the note was refused only
// further down, as an account that could not be checked. Once numbered, a
// note is read in what its own header froze, as the document reader reads it:
// a header that froze only a currency code (the shape of documents older than
// the header's currency id) is in that currency, whatever its order names, and
// one that froze neither is in its order's. Until now such a header was taken
// for the wallet's own currency whatever code it carried. The second header
// below is made to disagree with its order on purpose: only so can the arm
// tell the header's code from the order's currency.
try {
    $app->loadIdentity($super);

    /**
     * A member's paid order in a currency, with its invoice and a credit note
     * for it that has not been paid into the credit account.
     *
     * @return array{0: int, 1: int} The order id and the credit note's id.
     */
    $unpaidNote = static function (string $name, ?Currency $in) use ($newOrder, $pay, $issueSales, $lineOf, $ofMember, $fxCredit, $creditSeries, &$owned): array {
        $orderId = $newOrder($name, $in, $ofMember);
        $pay($orderId, 100.0);
        $invoice = $issueSales($orderId);
        $result  = CreditCalculator::calculate(input: new CreditInput(
            orderId: $orderId, docType: $fxCredit, seriesId: $creditSeries, correctsId: (int) $invoice->id,
            itemPicks: [$lineOf($orderId) => ['selected' => 1, 'quantity' => 1]], postedCharges: [], actorId: 0, printNote: null,
        ));
        $note = DocumentIssuer::issue($result->draft, true, false);
        $owned['documents'][] = FixtureIds::id('alfa_documents', (int) $note->id);

        return [$orderId, (int) $note->id];
    };

    /** Empty what a fixture note's header froze of its currency: its id, and its code too when asked. */
    $unfreeze = static function (int $noteId, bool $codeToo) use ($db, $p): void {
        $db->setQuery("UPDATE `{$p}alfa_documents` SET id_currency = 0" . ($codeToo ? ", currency_code = ''" : '') . ' WHERE id = ' . $noteId)->execute();
    };

    /** What paying a note into the member's account did: the amount that landed, or the class thrown and its plain reason. */
    $payIn = static function (int $noteId) use ($db, $p, $member, $short): array {
        try {
            $entry = CustomerCreditLedger::applyCreditNote(
                document: $db->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = " . $noteId)->loadObject(),
                userId: $member,
            );

            return ['paid in' => round((float) $entry->amount, 2)];
        } catch (\Throwable $e) {
            return ['threw' => $short($e), 'shown' => $e instanceof CreditNoteRefusedException ? $e->reason() : null];
        }
    };

    $zContract = $malformed('contract', 'zero', $ofMember);

    [$zNone, $nNone] = $unpaidNote('notenone', null);
    $unfreeze($nNone, true);
    $malform($zNone);

    [, $nOther] = $unpaidNote('noteother', null);
    $unfreeze($nOther, false);
    $db->setQuery("UPDATE `{$p}alfa_documents` SET currency_code = " . $db->quote($foreignCode) . ' WHERE id = ' . $nOther)->execute();

    [$oShop, $nShop] = $unpaidNote('noteshop', null);
    $unfreeze($nShop, false);

    // Re-authored 2026-10-02 (unit WALLET-WORDS, W7): "customer credit in a foreign currency", not "foreign-currency wallet credit".
    // Re-authored (copy-clean 2026-10-12, owner ruling): '...(XXX); customer credit in a foreign currency...'.
    $foreignWords = 'the credit note is in a non-default currency (' . $foreignCode . '); customer credit in a foreign currency is not supported yet.';

    /** What a note's header holds of its currency, as another request reads it: the id and the code. */
    $froze = static function (int $noteId) use ($oracle, $p): array {
        $row = (array) $oracle->setQuery("SELECT id_currency, currency_code FROM `{$p}alfa_documents` WHERE id = " . $noteId)->loadRow();

        return [(int) ($row[0] ?? -1), (string) ($row[1] ?? '?')];
    };
    $creditWas = [round(CustomerCreditLedger::balance($member), 2), $entries()];

    $check('[OC5] ★ a credit to the customer\'s credit account: before a number is drawn, the wallet\'s contract refuses a note of such an order in the sentence, while it still passes an ordinary order\'s note and still refuses one of an order in another currency in the words it always had. So does the pay-in of a note whose header froze no currency. A numbered note is in the currency its own header froze, whatever its order names: one that froze only the code of another currency is refused as a note in another currency, and one that froze only the shop\'s code is paid in as it always was, 100.00 in one entry',
        [
            'headers'    => [$froze($nNone), $froze($nOther), $froze($nShop)],
            'contract'   => [
                'no currency' => $outcome(static fn () => CustomerCreditLedger::creditNoteRefusal(userId: $member, orderId: $zContract, currencyId: 0, currencyCode: '', amount: 10.0)),
                'ordinary'    => $outcome(static fn () => CustomerCreditLedger::creditNoteRefusal(userId: $member, orderId: $oShop, currencyId: (int) $default->getId(), currencyCode: $default->getCode(), amount: 10.0)),
                'another'     => $outcome(static fn () => CustomerCreditLedger::creditNoteRefusal(userId: $member, orderId: $oForeign, currencyId: $foreignId, currencyCode: $foreignCode, amount: 10.0)),
            ],
            'froze none' => $payIn($nNone),
            'other code' => $payIn($nOther),
            'shop code'  => $payIn($nShop),
            'wallet'     => [round(round(CustomerCreditLedger::balance($member), 2) - $creditWas[0], 2), $entries() - $creditWas[1]],
        ],
        [
            'headers'    => [[0, ''], [0, $foreignCode], [0, $default->getCode()]],
            'contract'   => [
                'no currency' => ['returned' => $sentence],
                'ordinary'    => ['returned' => null],
                'another'     => ['returned' => $foreignWords],
            ],
            'froze none' => ['threw' => 'CreditNoteRefusedException', 'shown' => $sentence],
            'other code' => ['threw' => 'CreditNoteRefusedException', 'shown' => $foreignWords],
            'shop code'  => ['paid in' => 100.0],
            'wallet'     => [100.0, 1],
        ]);
} catch (\Throwable $e) {
    $raised('[OC5] wallet credit', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ── an email ────────────────────────────────────────────────────────────────
try {
    $zMail  = $malformed('mail');
    $loader = new \ReflectionMethod(EmailService::class, 'loadOrder');

    $check('[OC5] ★ an email: no order email is composed from such an order; the loader hands the refusal to its caller, where a missing order reads as null, so a test send says why and a preview falls back to the stand-in; an ordinary order loads with its currency',
        [
            'malformed' => $outcome(static fn () => $loader->invoke(null, $zMail) !== null),
            'missing'   => $outcome(static fn () => $loader->invoke(null, 0)),
            'ordinary'  => $outcome(static fn () => $named($loader->invoke(null, $oForeign)->currency ?? null)),
        ],
        [
            'malformed' => $refusal,
            'missing'   => ['returned' => null],
            'ordinary'  => ['returned' => [$foreignCode, 3]],
        ]);
} catch (\Throwable $e) {
    $raised('[OC5] email', $e);
}

// ═══ [OC6] and every read surface says so ═══════════════════════════════════
echo "\nEvery read surface says so, in place of money\n";

// Amounts in the shop's default currency that must appear on no surface of an
// order that names none: its line, its payment, its balance.
$inDefault = [$default->format(100.0), $default->format(40.0), $default->format(60.0), $default->format(0.0)];
$showsDefault = static fn (string $text): array => array_values(array_filter($inDefault, static fn (string $amount): bool => str_contains($text, $amount)));

// One order that names none, with a payment and a parcel of its own, and an
// ordinary one beside it with the same rows.
$zRead = $cRead = 0;

try {
    $zRead = $newOrder('read');
    $pay($zRead, 40.0);
    $ship($zRead, 0.0);
    $malform($zRead);

    $cRead = $newOrder('readc');
    $pay($cRead, 40.0);
    $ship($cRead, 0.0);
    $forgetLedger();
} catch (\Throwable $e) {
    $raised('[OC6] fixtures', $e);
}

// ── the order screen ────────────────────────────────────────────────────────
try {
    $input = $app->getInput();

    /** The order's edit page as the real view renders it for index.php?option=com_alfa&view=order&layout=edit&id=N. */
    $open = static function (int $orderId) use ($app, $input, $factory, $super): string {
        foreach (['option' => 'com_alfa', 'view' => 'order', 'layout' => 'edit', 'id' => $orderId, 'kept' => null] as $key => $value) {
            $input->set($key, $value);
        }

        $app->loadIdentity($super);
        $app->getMessageQueue(true);
        $app->getDocument()->setToolbar(
            'toolbar',
            Factory::getContainer()->get(\Joomla\CMS\Toolbar\ToolbarFactoryInterface::class)->createToolbar('toolbar'),
        );

        $view = $factory->createView('Order', 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
        $view->setModel($factory->createModel('Order', 'Administrator'), true);
        $view->setDocument($app->getDocument());
        $view->setLayout('edit');

        $html  = '';
        $level = ob_get_level();
        ob_start();

        try {
            $view->display();
            $html = (string) ob_get_contents();
        } catch (\Throwable $e) {
            $html = '!!RAISED ' . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . '!!';
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            foreach (['view', 'layout', 'id', 'kept'] as $key) {
                $input->set($key, null);
            }

            $app->loadIdentity(new User(0));
        }

        return $html;
    };

    $screen   = $open($zRead);
    $ordinary = $open($cRead);

    $check('[OC6] ★ the order screen still opens: it states the sentence, escaped once, names the order by its number and shows who it is for, prints no amount in the shop\'s currency and offers no form to price, pay, ship or invoice it; an ordinary order\'s screen shows its money as before',
        [
            'opened'   => !str_starts_with($screen, '!!RAISED') ? true : $screen,
            'sentence' => substr_count($screen, htmlspecialchars($sentence, ENT_COMPAT, 'UTF-8')),
            'number'   => str_contains($screen, '#' . $zRead),
            'customer' => str_contains($screen, 'Order currency read ' . $run),
            'money'    => $showsDefault($screen),
            'actions'  => [str_contains($screen, 'jform['), str_contains($screen, 'savePayment'), str_contains($screen, 'issueDocument')],
            'ordinary' => [!str_starts_with($ordinary, '!!RAISED'), str_contains($ordinary, $default->format(100.0)), str_contains($ordinary, htmlspecialchars($sentence, ENT_COMPAT, 'UTF-8')), str_contains($ordinary, 'jform[')],
        ],
        [
            'opened'   => true,
            'sentence' => 1,
            'number'   => true,
            'customer' => true,
            'money'    => [],
            'actions'  => [false, false, false],
            'ordinary' => [true, true, false, true],
        ]);

    $bare = $outcome(static fn () => $orderModel()->getItemWithoutMoney($zRead));
    $bare = $bare['returned'] ?? null;

    $check('[OC6] ★ behind it: the order\'s full read is refused with the sentence, and the read the screen uses instead carries the order, its customer and its stored rows with no currency and no Money in them',
        [
            'full'  => $outcome(static fn () => $orderModel()->getItem($zRead) !== null),
            'bare'  => [
                (int) ($bare->id ?? 0) === $zRead,
                \is_object($bare) && property_exists($bare, 'currency') ? $bare->currency : 'unset',
                \count($bare->items ?? []),
                \count($bare->payments ?? []),
                \count($bare->shipments ?? []),
                ($bare->items[0]->total_price_tax_incl ?? null) instanceof Money,
                ($bare->payments[0]->amount ?? null) instanceof Money,
            ],
            'none'  => $outcome(static fn () => $orderModel()->getItemWithoutMoney(1000000 + $zRead)),
            'popups' => [
                $outcome(static fn () => $orderModel()->getPaymentData((int) $bare->payments[0]->id) !== null),
                $outcome(static fn () => $orderModel()->getShipmentData((int) $bare->shipments[0]->id) !== null),
                $outcome(static fn () => $orderModel()->getOrderItemData((int) $bare->items[0]->id) !== null),
            ],
        ],
        [
            'full'  => $refusal,
            'bare'  => [true, null, 1, 1, 1, false, false],
            'none'  => ['returned' => null],
            'popups' => [$refusal, $refusal, $refusal],
        ]);
} catch (\Throwable $e) {
    $raised('[OC6] order screen', $e);
}

// ── the orders list ─────────────────────────────────────────────────────────
try {
    /** The orders list, narrowed to this run's "read" orders by their marker. */
    $listModel = static function () use ($factory, $tag) {
        $list = $factory->createModel('Orders', 'Administrator', ['ignore_request' => true]);
        $list->setState('filter.search', 'invfx-oc' . $tag . '-read');
        $list->setState('list.limit', 20);
        $list->setState('list.start', 0);
        $list->setState('list.ordering', 'a.id');
        $list->setState('list.direction', 'ASC');

        return $list;
    };

    $listed = [];

    foreach ($listModel()->getItems() ?: [] as $row) {
        $listed[(int) $row->id] = $row;
    }

    $rowOf = static fn (int $orderId): array => isset($listed[$orderId]) ? [
        'notice'   => $listed[$orderId]->currency_notice ?? 'unset',
        'facts'    => ($listed[$orderId]->payment_facts ?? null) === null ? null : 'facts',
        'status'   => $listed[$orderId]->payment_status ?? null,
        'total'    => isset($listed[$orderId]->order_total_money),
        'line'     => $listed[$orderId]->_items[0]->total_price_tax_incl_formatted ?? 'unset',
        'unit'     => $listed[$orderId]->_items[0]->unit_price_tax_incl_formatted ?? 'unset',
        'payment'  => $listed[$orderId]->_payments[0]->amount_formatted ?? 'unset',
        'shipment' => $listed[$orderId]->_shipments[0]->shipping_cost_formatted ?? 'unset',
    ] : ['not listed'];

    $check('[OC6] ★ the orders list keeps the row and says so: its money is the notice in every place a line, a unit, a payment or a parcel would show an amount, it carries no payment state and no total; the ordinary order beside it reads in its currency as before',
        ['malformed' => $rowOf($zRead), 'ordinary' => $rowOf($cRead)],
        [
            'malformed' => ['notice' => $notice, 'facts' => null, 'status' => null, 'total' => false, 'line' => $notice, 'unit' => $notice, 'payment' => $notice, 'shipment' => $notice],
            'ordinary'  => ['notice' => '', 'facts' => 'facts', 'status' => 'partial', 'total' => true, 'line' => $default->format(100.0), 'unit' => $default->formatRate(rate: 100.0), 'payment' => $default->format(40.0), 'shipment' => $default->format(0.0)],
        ]);

    // The list page itself, as the real view renders it for both rows.
    $page = (static function () use ($app, $factory, $listModel, $super): string {
        $input = $app->getInput();

        foreach (['option' => 'com_alfa', 'view' => 'orders', 'layout' => null, 'id' => null] as $key => $value) {
            $input->set($key, $value);
        }

        $app->loadIdentity($super);
        $app->getDocument()->setToolbar(
            'toolbar',
            Factory::getContainer()->get(\Joomla\CMS\Toolbar\ToolbarFactoryInterface::class)->createToolbar('toolbar'),
        );

        $view = $factory->createView('Orders', 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
        $view->setModel($listModel(), true);
        $view->setDocument($app->getDocument());

        $html  = '';
        $level = ob_get_level();
        ob_start();

        try {
            $view->display();
            $html = (string) ob_get_contents();
        } catch (\Throwable $e) {
            $html = '!!RAISED ' . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . '!!';
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            $input->set('view', null);
            $app->loadIdentity(new User(0));
        }

        return $html;
    })();

    // Everything the page prints for one order, its detail panel included:
    // from the row that carries its checkbox to the row of the next order's,
    // or to the end of the table.
    $rowHtml = static function (string $html, int $orderId, int $nextOrderId = 0): string {
        $at = strpos($html, 'value="' . $orderId . '"');

        if ($at === false) {
            return '';
        }

        $start = (int) strrpos(substr($html, 0, $at), '<tr');
        $next  = $nextOrderId > 0 ? strpos($html, 'value="' . $nextOrderId . '"', $at) : false;
        $end   = $next !== false ? strrpos(substr($html, 0, $next), '<tr') : strpos($html, '</tbody>', $at);

        return substr($html, $start, $end === false ? null : (int) $end - $start);
    };

    // The list is ordered by id, and the order that names no currency was made first.
    $zRow = $rowHtml($page, $zRead, $cRead);
    $cRow = $rowHtml($page, $cRead);

    // A bare number where an amount would be reads as money in the shop's currency.
    $bareAmounts = static fn (string $text): int => preg_match_all('/(?<![\d.,])(?:100|40|60)[.,]0{2,}(?!\d)/', $text);

    $check('[OC6] ★ and the page shows both rows: the one that names no currency prints the notice and no amount, in the shop\'s currency or as a bare number, in its row or its detail panel; the ordinary one prints its total and what was paid; one such order does not break the list',
        [
            'rendered'  => !str_starts_with($page, '!!RAISED') ? true : $page,
            'both'      => [$zRow !== '', $cRow !== ''],
            'malformed' => [str_contains($zRow, htmlspecialchars($notice, ENT_COMPAT, 'UTF-8')), $showsDefault($zRow), $bareAmounts($zRow)],
            'ordinary'  => [str_contains($cRow, htmlspecialchars($notice, ENT_COMPAT, 'UTF-8')), str_contains($cRow, $default->format(100.0)), str_contains($cRow, $default->format(40.0))],
        ],
        [
            'rendered'  => true,
            'both'      => [true, true],
            'malformed' => [true, [], 0],
            'ordinary'  => [false, true, true],
        ]);

    // The mark an operator sorts by, and the filter that lists what needs
    // repair. Added 2026-10-01 (review OC-RV-3: an order that names no
    // currency has no facts, so it carried no attention reason and the
    // fact-driven filter left it out).
    // The filter lists the orders the reconciliation check kept, never a reading of its own: the check's job is run
    // here to its end, as the runner runs it, and the filter read after it. Both in a transaction rolled back through
    // the component's own level, so the result the shop keeps, and the bell the run may ring, are as they were.
    $needsRepair = (static function () use ($db, $listModel): array {
        $job = new ReconciliationJob();
        $jobRun = new JobRun(id: 0, handler: ReconciliationJob::NAME, scopeKey: ReconciliationJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
        $db->transactionStart();

        try {
            for ($steps = 0; $steps < 100000; $steps++) {
                $chunk = $job->chunk($jobRun, 500);

                if ($chunk->finished) {
                    break;
                }

                $jobRun = $jobRun->at(checkpoint: $chunk->checkpoint, doneUnits: $jobRun->doneUnits + $chunk->units, totalUnits: $jobRun->totalUnits);
            }

            $list = $listModel();
            $list->setState('filter.reconciliation', '1');

            return array_map(static fn (object $row): int => (int) $row->id, $list->getItems() ?: []);
        } finally {
            TransactionState::rollBackLevel($db);
        }
    })();

    $check('[OC6] ★ and the list does not leave such an order out of what needs attention: its row carries a reason of its own, the page marks it in plain words, and the "needs reconciliation" filter lists it, whether its currency is empty or names no row; the ordinary order beside it has no mark and is not listed',
        [
            'reasons' => [$listed[$zRead]->attention_reasons ?? 'unset', $listed[$zRead]->needs_attention ?? null, $listed[$cRead]->attention_reasons ?? 'unset', $listed[$cRead]->needs_attention ?? null],
            'mark'    => [
                str_contains($zRow, 'data-attention="no_currency"'),
                str_contains($zRow, 'title="' . htmlspecialchars((string) ($english['COM_ALFA_ATTENTION_NO_CURRENCY'] ?? 'no such key'), ENT_QUOTES, 'UTF-8') . '"'),
                str_contains($cRow, 'data-attention='),
            ],
            'filter'  => [\in_array($zRead, $needsRepair, true), \in_array($dReader ?? 0, $needsRepair, true), \in_array($cRead, $needsRepair, true)],
            'words'   => $english['COM_ALFA_ATTENTION_NO_CURRENCY'] ?? null,
        ],
        [
            'reasons' => [['no_currency'], true, [], false],
            'mark'    => [true, true, false],
            'filter'  => [true, true, false],
            'words'   => 'No currency',
        ]);
} catch (\Throwable $e) {
    $raised('[OC6] orders list', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ── REST: one order, and the list ───────────────────────────────────────────
try {
    $apiFactory = new \Joomla\CMS\MVC\Factory\ApiMVCFactory('Alfa\\Component\\Alfa');
    $apiFactory->setFormFactory($container->get(\Joomla\CMS\Form\FormFactoryInterface::class));
    $apiFactory->setDispatcher($container->get(\Joomla\Event\DispatcherInterface::class));
    $apiFactory->setDatabase($db);

    /** GET v1/alfa/orders/:id as its controller drives it: the attributes of the JSON:API body. */
    $restOrder = static function (int $orderId) use ($apiFactory, $app): array {
        [$mimeType, $charSet] = [$app->mimeType, $app->charSet];

        try {
            $model = $apiFactory->createModel(name: 'Order', prefix: 'Api', config: ['ignore_request' => true]);
            $model->setState('order.id', $orderId);
            $view = $apiFactory->createView(name: 'Orders', prefix: 'Api', type: 'jsonapi', config: ['contentType' => 'orders']);
            $view->setModel($model, true);
            $view->document = new \Joomla\CMS\Document\JsonapiDocument();

            return (array) (json_decode((string) $view->displayItem(), true)['data']['attributes'] ?? ['no attributes']);
        } catch (\Throwable $e) {
            return ['raised' => \get_class($e) . ': ' . $e->getMessage()];
        } finally {
            [$app->mimeType, $app->charSet] = [$mimeType, $charSet];
        }
    };

    /** One projected amount as [number, formatted text, minor units], or null. */
    $amountOf = static fn ($value): ?array => \is_array($value)
        ? [is_numeric($value['amount'] ?? null) ? (float) $value['amount'] : null, $value['formatted'] ?? null, $value['minor_units'] ?? null]
        : null;

    $shape = static fn (array $body): array => isset($body['raised']) ? $body : [
        'currency' => \is_array($body['currency'] ?? null) ? ($body['currency']['code'] ?? null) : ($body['currency'] ?? null),
        'total'    => $amountOf($body['order_total'] ?? null),
        'line'     => $body['lines'][0]['total_price_tax_incl']['formatted'] ?? null,
        'unit'     => $body['lines'][0]['unit_price_tax_incl']['formatted'] ?? null,
        'payment'  => $body['payments'][0]['amount']['formatted'] ?? null,
        'state'    => [$body['payment_status'] ?? null, $amountOf($body['balance'] ?? null)],
        'who'      => $body['customer_name'] ?? null,
    ];

    $check('[OC6] ★ REST, one order: such an order is answered, not refused: its currency is null, every amount carries the stored number with the notice where its formatted text would be and no minor units, and it has no payment state; an ordinary order answers its money as before',
        ['malformed' => $shape($restOrder($zRead)), 'ordinary' => $shape($restOrder($cRead))],
        [
            'malformed' => [
                'currency' => null,
                'total'    => [100.0, $notice, null],
                'line'     => $notice,
                'unit'     => $notice,
                'payment'  => $notice,
                'state'    => [null, null],
                'who'      => 'Order currency read ' . $run,
            ],
            'ordinary'  => [
                'currency' => $default->getCode(),
                'total'    => [100.0, $default->format(100.0), (int) round(100 * 10 ** $default->getDecimalPlaces())],
                'line'     => $default->format(100.0),
                'unit'     => $default->formatRate(rate: 100.0),
                'payment'  => $default->format(40.0),
                'state'    => ['partial', [60.0, $default->format(60.0), (int) round(60 * 10 ** $default->getDecimalPlaces())]],
                'who'      => 'Order currency readc ' . $run,
            ],
        ]);

    $apiList = $apiFactory->createModel(name: 'Orders', prefix: 'Api', config: ['ignore_request' => true]);
    $apiList->setState('filter.search', 'invfx-oc' . $tag . '-read');
    $apiList->setState('list.limit', 20);
    $apiList->setState('list.start', 0);
    $apiList->setState('list.ordering', 'a.id');
    $apiList->setState('list.direction', 'ASC');
    $apiRows = [];

    foreach ($apiList->getItems() ?: [] as $row) {
        $apiRows[(int) $row->id] = [
            \is_array($row->currency ?? null) ? ($row->currency['code'] ?? null) : ($row->currency ?? null),
            $row->order_total['formatted'] ?? null,
            $row->order_total['minor_units'] ?? null,
            $row->total_paid_real['formatted'] ?? ($row->total_paid_real ?? null),
        ];
    }

    $check('[OC6] ★ REST, the list: the same two rows, the one with no currency with the notice in place of each formatted amount and nothing paid stated, the ordinary one as before',
        [$apiRows[$zRead] ?? 'not listed', $apiRows[$cRead] ?? 'not listed'],
        [
            [null, $notice, null, null],
            [$default->getCode(), $default->format(100.0), (int) round(100 * 10 ** $default->getDecimalPlaces()), $default->format(40.0)],
        ]);
} catch (\Throwable $e) {
    $raised('[OC6] REST reads', $e);
}

// ── the batch readers ───────────────────────────────────────────────────────
try {
    $forgetLedger();
    $batch = PaymentLedger::getByOrders(orderIds: [$zRead, $cRead]);
    $recon = ReconciliationFacts::forOrders([$zRead, $cRead]);

    $check('[OC6] ★ the batch readers do not refuse a page for one order and do not invent its money: the ledger hands such an order\'s rows back with the stored amount, not Money, and the reconciliation has no facts for it; the ordinary order\'s rows are Money and it has facts; asked for that one order alone, both refuse',
        [
            'ledger'   => [($batch[$zRead][0]->amount ?? null) instanceof Money, is_numeric($batch[$zRead][0]->amount ?? null), ($batch[$cRead][0]->amount ?? null) instanceof Money],
            'facts'    => [\array_key_exists($zRead, $recon), \array_key_exists($cRead, $recon)],
            'one'      => $outcome(static fn () => ReconciliationFacts::forOrder($zRead) !== null),
            'payments' => $outcome(static fn () => \count(PaymentLedger::getByOrder(orderId: $zRead))),
        ],
        [
            'ledger'   => [false, true, true],
            'facts'    => [false, true],
            'one'      => $refusal,
            'payments' => $refusal,
        ]);

    $bareOrder = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . $zRead)->loadObject();
    $barePay   = $db->setQuery("SELECT * FROM `{$p}alfa_order_payments` WHERE id_order = " . $zRead)->loadObject();
    $bareShip  = $db->setQuery("SELECT * FROM `{$p}alfa_order_shipments` WHERE id_order = " . $zRead)->loadObject();

    $check('[OC6] ★ what a plugin is handed: the order, a payment row and a parcel of such an order refuse to state their currency or their money, where each used to answer in the shop\'s',
        [
            'order'    => $outcome(static fn () => OrderValue::of($bareOrder)->currency()->getCode()),
            'payment'  => $outcome(static fn () => PaymentValue::of($barePay)->amount()->format()),
            'shipment' => $outcome(static fn () => ShipmentValue::of($bareShip)->cost()->format()),
            'ordinary' => $outcome(static fn () => OrderValue::of($db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . $oForeign)->loadObject())->currency()->getCode()),
        ],
        ['order' => $refusal, 'payment' => $refusal, 'shipment' => $refusal, 'ordinary' => ['returned' => $foreignCode]]);
} catch (\Throwable $e) {
    $raised('[OC6] batch readers', $e);
}

// ── a document ──────────────────────────────────────────────────────────────
try {
    // A header as a document stores it, with the scale it froze.
    $header = static fn (int $orderId, int $currencyId, string $code): object => (object) [
        'id' => 0, 'id_order' => $orderId, 'id_currency' => $currencyId, 'currency_code' => $code, 'currency_scale' => 3,
    ];

    $check('[OC6] ★ a document is read in what its own header froze, in order: the currency row it names, else the code beside it, else its order\'s; never the shop\'s in their place. One that froze neither, on an order that names none, has no currency',
        [
            'own id'      => $outcome(static fn () => $named(DocumentMoney::currencyOf($header($zRead, $foreignId, '')))),
            'own code'    => $outcome(static fn () => $named(DocumentMoney::currencyOf($header($zRead, 0, $foreignCode)))),
            'its order\'s' => $outcome(static fn () => $named(DocumentMoney::currencyOf($header($oForeign, 0, '')))),
            'neither'     => $outcome(static fn () => $named(DocumentMoney::currencyOf($header($zRead, 0, '')))),
            'gone code'   => $outcome(static fn () => $named(DocumentMoney::currencyOf($header($zRead, $danglingId, 'ZZZ')))),
        ],
        [
            'own id'      => ['returned' => [$foreignCode, 3]],
            'own code'    => ['returned' => [$foreignCode, 3]],
            'its order\'s' => ['returned' => [$foreignCode, 3]],
            'neither'     => $refusal,
            'gone code'   => $refusal,
        ]);

    // GET v1/alfa/documents/:id for the credit arm's invoice, its header made
    // to name no currency of its own: its order names none either.
    $cDocument = (int) $oracle->setQuery("SELECT MIN(id) FROM `{$p}alfa_documents` WHERE id_order = " . (int) ($zCredit ?? 0))->loadResult();
    $db->setQuery("UPDATE `{$p}alfa_documents` SET id_currency = 0, currency_code = '' WHERE id = " . $cDocument)->execute();

    $apiDocument = (static function () use ($apiFactory, $cDocument): array {
        try {
            $model = $apiFactory->createModel(name: 'Document', prefix: 'Api', config: ['ignore_request' => true]);
            $model->setState('document.id', $cDocument);
            $item = $model->getItem($cDocument);

            return [
                $item->currency ?? null,
                \is_array($item->total_tax_incl ?? null)
                    ? [is_numeric($item->total_tax_incl['amount'] ?? null) ? (float) $item->total_tax_incl['amount'] : null, $item->total_tax_incl['formatted'] ?? null, $item->total_tax_incl['minor_units'] ?? null]
                    : $item->total_tax_incl ?? null,
                \count((array) ($item->lines ?? [])),
            ];
        } catch (\Throwable $e) {
            return [\get_class($e) . ': ' . $e->getMessage()];
        }
    })();

    $check('[OC6] ★ REST, a document that froze no currency on an order that names none: it is still answered, with a null currency, its stored total and the notice where the formatted amount would be',
        [$cDocument > 0, $apiDocument],
        [true, [null, [100.0, $notice, null], 1]]);
} catch (\Throwable $e) {
    $raised('[OC6] document', $e);
}

// ── the dashboard ───────────────────────────────────────────────────────────
try {
    $app->loadIdentity($super);

    /**
     * Core's tile of a finding as the Dashboard's attention strip draws it: the tile core declares for it, read from
     * figures in the shape the Dashboard's job keeps them, holding the finding the service answers now (the job keeps
     * each signal() as it answers). The tile's row, or null when it is not drawn.
     */
    $tileOf = static function (string $id, ?array $finding): ?array {
        $tile    = AttentionStrip::find(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD), key: CoreCardProvider::ID . ':' . $id);
        $found   = $finding === null ? [] : [$finding];
        $figures = \in_array($id, DashboardStatsService::SIGNALS_ANY_PERIOD, true)
            ? ['any' => $found]
            : ['periods' => [(new DashboardStatsService(DashboardPeriod::days()))->days() => ['signals' => $found]]];

        return $tile?->resolve(['summary' => ['figures' => $figures]]);
    };

    $figures = static function () use ($tileOf): array {
        $stats  = new DashboardStatsService(30);
        $unpaid = $stats->signal('unpaid', DashboardStatsService::STALE_HOURS);
        $trend  = (new StatsCards($stats))->trend();
        $label  = Text::_('COM_ALFA_DASHCARD_TREND_NO_CURRENCY');
        $figure = array_values(array_filter((array) ($trend['figures'] ?? []), static fn (array $f): bool => ($f['label'] ?? '') === $label))[0] ?? null;
        $tile   = $tileOf('unpaid', $unpaid);

        return [
            'window'  => $stats->money()['noCurrency'] ?? null,
            'unpaid'  => [$unpaid['count'] ?? 0, $unpaid['extra']['noCurrency'] ?? null, round((float) ($unpaid['money'] ?? 0), 2), (int) ($unpaid['extra']['others'] ?? 0)],
            'figure'  => $figure === null ? null : (int) str_replace([',', '.', ' '], '', (string) $figure['value']),
            'tile'    => (string) ($tile['text'] ?? ''),
        ];
    };

    $wasFigures = $figures();

    // Three days old, so the "placed and never paid" tile counts them; one
    // names no currency, one is an ordinary order in the shop's.
    $old = gmdate('Y-m-d H:i:s', time() - 3 * 86400);
    $zDash = $malformed('dash', 'zero', ['created' => $old, 'modified' => $old]);
    $cDash = $newOrder('dashc', null, ['created' => $old, 'modified' => $old]);
    $nowFigures = $figures();

    $plural = static fn (int $n): string => $n > 0 ? Text::plural('COM_ALFA_DASHCARD_ATTENTION_NO_CURRENCY', $n) : '';

    $check('[OC6] ★ the dashboard counts such an order and says so, and never values it in the shop\'s currency or counts it as an order in another one: one more order with no currency in the window\'s figures and on the trend card, one more in the "never paid" tile\'s note and none more among its other currencies, and that tile\'s money grew by the ordinary order\'s 100.00 alone',
        [
            'window' => $nowFigures['window'] === null ? null : $nowFigures['window'] - (int) $wasFigures['window'],
            'unpaid' => [
                $nowFigures['unpaid'][0] - $wasFigures['unpaid'][0],
                $nowFigures['unpaid'][1] === null ? null : $nowFigures['unpaid'][1] - (int) $wasFigures['unpaid'][1],
                round($nowFigures['unpaid'][2] - $wasFigures['unpaid'][2], 2),
                $nowFigures['unpaid'][3] - $wasFigures['unpaid'][3],
            ],
            'figure' => $nowFigures['figure'] === null ? null : $nowFigures['figure'] - (int) $wasFigures['figure'],
            'tile'   => $nowFigures['unpaid'][1] === null ? null : str_contains($nowFigures['tile'], $plural((int) $nowFigures['unpaid'][1])),
            'words'  => [$plural(1), $plural(3), Text::_('COM_ALFA_DASHCARD_TREND_NO_CURRENCY')],
        ],
        [
            'window' => 1,
            'unpaid' => [2, 1, 100.0, 0],
            'figure' => 1,
            'tile'   => true,
            // Re-authored 2026-10-01 (review OC-RV-2): the card's "Orders"
            // figure is every order placed, whatever its currency, so "not
            // counted" was not true of it. The figure now says what is left
            // out: the money.
            'words'  => ['(one of them has no currency)', '(3 of them have no currency)', 'Orders with no currency, money not counted'],
        ]);

    // A payment is money in its ORDER's currency. Added 2026-10-01 (review
    // OC-RV-2: every takings figure read a payment by the stamp on its own
    // row, so the payments of an order that names no currency stayed in the
    // shop's figures). Three paid fixtures, three days untouched: an ordinary
    // one whose payment row carries another currency's stamp, one that names
    // no currency, one in the run's own currency whose payment row carries
    // the shop's stamp, and one whose order row is then removed, which leaves
    // a payment of no order. The stamp is set by a raw UPDATE of the
    // fixture's own payment rows; the ledger never writes one that differs.
    $paidFigures = static function () use ($tileOf): array {
        $stats = new DashboardStatsService(30);
        $money = $stats->money();
        $tile  = $stats->signal('unfulfilled', DashboardStatsService::STALE_HOURS);
        $row   = $tileOf('unfulfilled', $tile);

        return [
            'takings' => round((float) $money['total'], 2),
            'paid'    => (int) $money['paidOrders'],
            // Today's takings as the Dashboard's job keeps them for its tile: the shop currency's amount and the
            // other currencies that also took money today.
            'today'   => DashboardFigures::takingsToday(),
            'tile'    => [(int) ($tile['count'] ?? 0), round((float) ($tile['money'] ?? 0), 2), (int) ($tile['extra']['others'] ?? 0), $tile['extra']['noCurrency'] ?? null],
            'text'    => (string) ($row['text'] ?? ''),
            'none'    => (int) ($money['noCurrency'] ?? 0),
            'others'  => (int) ($money['others'] ?? 0),
        ];
    };

    /** A fixture order with a completed payment, placed and last touched three days ago. */
    $paidOrder = static function (string $name, float $amount, ?Currency $in = null) use ($newOrder, $pay, $db, $p, $old): int {
        $orderId = $newOrder($name, $in);
        $pay($orderId, $amount);
        $db->setQuery("UPDATE `{$p}alfa_orders` SET created = " . $db->quote($old) . ', modified = ' . $db->quote($old) . ' WHERE id = ' . $orderId)->execute();

        return $orderId;
    };

    /** Give a fixture order's payment rows another currency's stamp. */
    $restamp = static function (int $orderId, int $currencyId) use ($db, $p): void {
        $db->setQuery("UPDATE `{$p}alfa_order_payments` SET id_currency = {$currencyId} WHERE id_order = {$orderId}")->execute();
    };

    /** The other currencies that traded in the window, counted here by the currency each paid order names. */
    $othersTraded = static function () use ($oracle, $p, $default): int {
        $window = (new DashboardStatsService(30))->windowExpr('COALESCE(p.processed_at, p.added)');

        return (int) $oracle->setQuery(
            "SELECT COUNT(DISTINCT o.id_currency) FROM `{$p}alfa_order_payments` p
               JOIN `{$p}alfa_orders` o ON o.id = p.id_order
               JOIN `{$p}alfa_currencies` c ON c.id = o.id_currency
              WHERE p.payment_type = 'payment' AND p.transaction_status = 'completed'
                AND o.id_currency <> " . (int) $default->getId() . " AND {$window}",
        )->loadResult();
    };

    $f0    = $paidFigures();
    $cPaid = $paidOrder('paidc', 30.0);
    $restamp($cPaid, $foreignId);
    $f1    = $paidFigures();
    $zPaid = $paidOrder('paidz', 40.0);
    $malform($zPaid);
    $f2    = $paidFigures();
    $xPaid = $paidOrder('paidx', 20.0, $foreign);
    $restamp($xPaid, (int) $default->getId());
    $f3    = $paidFigures();

    // The fixture's own order row goes; its payment row stays for the
    // reading and is removed by the teardown, by its order id.
    $oPaid = $paidOrder('paido', 15.0);
    $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . $oPaid)->execute();
    $f4    = $paidFigures();

    /** How four of the tile's figures moved between two readings: count, money, other currencies, no currency. */
    $tileMoved = static fn (array $now, array $was): array => [
        $now['tile'][0] - $was['tile'][0],
        round($now['tile'][1] - $was['tile'][1], 2),
        $now['tile'][2] - $was['tile'][2],
        $now['tile'][3] === null ? null : (int) $now['tile'][3] - (int) $was['tile'][3],
    ];

    $check('[OC6] ★ a payment is counted in its order\'s currency, whatever stamp its own row carries, so the money of an order that names none is in no figure: an ordinary paid order adds its payment to the takings, to today\'s takings, to the paid orders and to the paid-but-not-shipped tile; a paid order that names no currency adds nothing to any of them, the tile counts it and says it has no currency, and the card\'s figure of orders with no currency counts it; a paid order in another currency adds nothing to the shop\'s money either, and its currency is counted among those that also traded; a payment whose order has no row is in no figure',
        [
            'ordinary'  => [round($f1['takings'] - $f0['takings'], 2), $f1['paid'] - $f0['paid'], $f1['today'] !== $f0['today'], $tileMoved($f1, $f0), $f1['none'] - $f0['none']],
            'malformed' => [
                round($f2['takings'] - $f1['takings'], 2), $f2['paid'] - $f1['paid'], $f2['today'] === $f1['today'], $tileMoved($f2, $f1), $f2['none'] - $f1['none'],
                str_contains($f2['text'], $plural(max(1, (int) $f2['tile'][3]))),
            ],
            'foreign'   => [round($f3['takings'] - $f2['takings'], 2), $f3['paid'] - $f2['paid'], $f3['today'] === $f2['today'], $tileMoved($f3, $f2), $f3['none'] - $f2['none']],
            'no order'  => [round($f4['takings'] - $f3['takings'], 2), $f4['paid'] - $f3['paid'], $f4['today'] === $f3['today'], $tileMoved($f4, $f3), $f4['none'] - $f3['none']],
            'others'    => [$f4['others'] - $othersTraded(), $f4['others'] >= 1, $f1['others'] - $f0['others'], $f2['others'] - $f1['others']],
        ],
        [
            'ordinary'  => [30.0, 1, true, [1, 30.0, 0, 0], 0],
            'malformed' => [0.0, 0, true, [1, 0.0, 0, 1], 1, true],
            'foreign'   => [0.0, 0, true, [1, 0.0, 1, 0], 0],
            'no order'  => [0.0, 0, true, [0, 0.0, 0, 0], 0],
            'others'    => [0, true, 0, 0],
        ]);
} catch (\Throwable $e) {
    $raised('[OC6] dashboard', $e);
} finally {
    $app->loadIdentity(new User(0));
}

// ═══ [OC7] no default remains in the code ═══════════════════════════════════
echo "\nNo default remains in the code\n";

try {
    $admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
    $site  = JPATH_SITE . '/components/com_alfa';
    $api   = JPATH_ROOT . '/api/components/com_alfa';
    $codeOf = static fn (string $path): string => is_file($path) ? SourceFile::code($path) : '';
    $flat   = static fn (string $code): string => (string) preg_replace('/\s+/', '', $code);

    // A read of the shop's default, however the class is named in the file.
    $defaults = static fn (string $code): int => preg_match_all('/Currency::getDefault\s*\(/', $code);

    $ledger  = $codeOf($admin . '/src/Service/Order/PaymentLedger.php');
    $support = $codeOf($admin . '/src/Service/Order/LedgerSupport.php');
    $lines   = $codeOf($admin . '/src/Service/Document/OrderItemLines.php');
    $helper  = $codeOf($admin . '/src/Helper/OrderHelper.php');
    $issuer  = $codeOf($admin . '/src/Service/Document/DocumentIssuer.php');
    $model   = $codeOf($admin . '/src/Model/OrderModel.php');
    $list    = $codeOf($admin . '/src/Model/OrdersModel.php');
    $facts   = $codeOf($admin . '/src/Service/Order/OrderFacts.php');
    $recon   = $codeOf($admin . '/src/Service/Order/ReconciliationFacts.php');
    $docMoney = $codeOf($admin . '/src/Service/Document/DocumentMoney.php');
    $mail    = $codeOf($admin . '/src/Service/Order/EmailService.php');
    $shipLedger = $codeOf($admin . '/src/Service/Order/ShipmentLedger.php');
    $projects = $codeOf($api . '/src/Model/ProjectsMoney.php');
    $apiDocumentModel = $codeOf($api . '/src/Model/DocumentModel.php');
    $value   = $codeOf($site . '/src/Service/Order/Order.php') . $codeOf($site . '/src/Service/Order/Payment.php') . $codeOf($site . '/src/Service/Order/Shipment.php');
    $reader  = $codeOf($admin . '/src/Service/Order/OrderCurrency.php');

    $check('[OC7] ★ the reader is the one place an order service reads the shop\'s default: it does so once, for the currency a new order takes, and loads a currency row once',
        [$defaults($reader), substr_count($reader, 'Currency::loadById('), substr_count($flat($reader), 'publicstaticfunctionforNewOrder():Currency{returnCurrency::getDefault();}')],
        [1, 1, 1]);

    $check('[OC7] ★ each fixed site: the document lines\' reader is the shared one; the ledgers stamp a row with the order\'s own currency id and the literal currency 1 is gone; the payment ledger no longer swallows a failed read or keeps a resolver of its own',
        [
            'lines'    => [$defaults($lines), substr_count($flat($lines), 'publicstaticfunctionorderCurrency(int$orderId):Currency{returnOrderCurrency::of(orderId:$orderId);}')],
            'support'  => [str_contains($support, 'getOrderCurrencyId'), substr_count($support, 'OrderCurrency::of(orderId: $orderId)'), preg_match('/loadResult\(\)\s*\?\?\s*1\b/', $support)],
            'payments' => [$defaults($ledger), str_contains($ledger, 'atOrderScale'), str_contains($ledger, 'getOrderCurrencyId'), substr_count($ledger, "\$data['id_currency'] = OrderCurrency::idOf(orderId: \$orderId);"), substr_count($flat($ledger), 'returnself::$orderCurrencies[$orderId]??=OrderCurrency::of(orderId:$orderId);')],
            'parcels'  => [$defaults($shipLedger), str_contains($shipLedger, 'getOrderCurrencyId'), substr_count($shipLedger, "\$data['id_currency'] = OrderCurrency::idOf(orderId: \$orderId);")],
        ],
        [
            'lines'    => [0, 1],
            'support'  => [false, 1, 0],
            'payments' => [0, false, false, 1, 1],
            'parcels'  => [0, false, 1],
        ]);

    $check('[OC7] ★ the pricing context is built from the order\'s own currency and never from the stored number, the helper\'s own resolver is gone; the issuer has no literal currency code and no default; the order model\'s two helpers that defaulted are gone',
        [
            'context' => [$defaults($helper), str_contains($helper, 'function getOrderCurrency('), substr_count($helper, 'forIndex(currencyId: $currency->getId(),'), str_contains($helper, 'forIndex(currencyId: (int) $order->id_currency')],
            // Re-counted 2026-10-01 (review OC-RV-1): the issuer reads the
            // order's currency in three commands now, issue, preview and void.
            'issuer'  => [$defaults($issuer), preg_match('/[\'"]EUR[\'"]/', $issuer), substr_count($issuer, 'return (string) $db->loadResult();'), substr_count($issuer, 'self::documentCurrency(')],
            'model'   => [$defaults($model), str_contains($model, 'function loadCurrency('), str_contains($model, 'function getOrderCurrencyId('), str_contains($model, '$this->loadCurrency(')],
        ],
        [
            'context' => [0, false, 1, false],
            'issuer'  => [0, 0, 1, 3],
            'model'   => [0, false, false, false],
        ]);

    $check('[OC7] ★ the read surfaces: the list resolves a row\'s currency through the reader and has no fallback chain; the facts, the reconciliation, the document reader, the emails, the REST projections and the values a plugin is handed read no default',
        [
            'list'     => [$defaults($list), preg_match('/[\'"](EUR|USD)[\'"]/', $list), substr_count($list, 'OrderCurrency::findRow(')],
            // Re-authored 2026-10-06 (MONEY-WRITE fix pass, review B1): the
            // total may be handed as the order's Money; the currency stays a
            // required argument, which is what this pins.
            'facts'    => [$defaults($facts), str_contains($flat($facts), 'fromRows(Money|float$grandTotal,array$rows,Currency$currency):stdClass')],
            'recon'    => [$defaults($recon), str_contains($recon, 'function currencyOf(')],
            'document' => [$defaults($docMoney), substr_count($docMoney, 'OrderCurrency::of(orderId: (int) ($document->id_order ?? 0))')],
            'emails'   => $defaults($mail),
            'rest'     => [$defaults($projects), substr_count($projects, "'formatted' => OrderCurrency::notice()"), $defaults($apiDocumentModel)],
            'plugins'  => $defaults($value),
        ],
        [
            'list'     => [0, 0, 1],
            'facts'    => [0, true],
            'recon'    => [0, false],
            'document' => [0, 1],
            'emails'   => 0,
            'rest'     => [0, 2, 0],
            'plugins'  => 0,
        ]);

    // Every read of the shop's default currency in the three core trees, by
    // file, against what each is: a new read in an unlisted file fails here
    // until it is classified, and an order service is never on the list.
    $classified = [
        // The catalogue: a price row's own currency, or the shop's for a new row.
        'administrator/components/com_alfa/src/Field/AlfapricesField.php'          => 'catalogue price rows',
        // 2026-10-06 API-DECIMAL (owner ruling: published amounts are exact decimal strings): a catalogue rule's amount and a price row
        // naming no currency are published at the scale of the shop's currency they are stated in.
        'api/components/com_alfa/src/View/PublishesStoredFigures.php'              => 'catalogue price rows',
        // What a visitor pays, as a guest at no place reads it in the shop's currency: the REST list of stock and
        // prices, the price told to an outgoing notice's receivers, the price check and its page, and the products
        // list's Price column.
        'administrator/components/com_alfa/src/Service/Catalog/StockPriceList.php'  => 'catalogue price rows',
        'administrator/components/com_alfa/src/Service/Outbound/OutboundValues.php' => 'catalogue price rows',
        'administrator/components/com_alfa/src/Service/Pricing/PriceAudit.php'      => 'catalogue price rows',
        'administrator/components/com_alfa/src/View/Priceaudit/HtmlView.php'        => 'catalogue price rows',
        'administrator/components/com_alfa/src/View/Items/HtmlView.php'             => 'catalogue price rows',
        // A discount rule's Try on a product has no order: it asks what a visitor pays now, as the price check does,
        // the storefront pricing a guest at no place in the shop's currency.
        'administrator/components/com_alfa/src/Service/Pricing/DiscountTrial.php'   => 'catalogue price rows',
        // The currency list: the default currency cannot be unpublished or removed.
        'administrator/components/com_alfa/src/Model/CurrencyModel.php'            => 'the shop default itself',
        // The wallet is held in the shop's currency.
        'administrator/components/com_alfa/src/Controller/UserController.php'      => 'wallet figures',
        'administrator/components/com_alfa/src/Controller/OrderController.php'     => 'wallet figures',
        'administrator/components/com_alfa/src/Service/Credit/CustomerCreditLedger.php' => 'wallet figures',
        'administrator/components/com_alfa/tmpl/order/edit_payments.php'           => 'wallet figures',
        'administrator/components/com_alfa/tmpl/user/edit_credit.php'              => 'wallet figures',
        'components/com_alfa/src/Service/Checkout/OrderPlacement.php'              => 'wallet figures',
        // The REST API's credit account: an entry's amount, the account's figures, and the amount an order is paid
        // from the account with, which is the account's money; the ledger refuses an order in another currency.
        'api/components/com_alfa/src/Controller/UsersController.php'               => 'wallet figures',
        'api/components/com_alfa/src/Controller/OrderopsController.php'            => 'wallet figures',
        // The dashboard reports the store's own currency and counts the rest.
        'administrator/components/com_alfa/src/Service/Stats/DashboardStatsService.php' => 'store figures',
        'administrator/components/com_alfa/src/Service/Card/CoreCardProvider.php'  => 'store figures',
        'administrator/components/com_alfa/src/Helper/ChartHelper.php'             => 'store figures',
        // The figures the Dashboard's job keeps for its tiles: today's takings in the store's own currency.
        'administrator/components/com_alfa/src/Service/Stats/DashboardFigures.php' => 'store figures',
        // A cart has no order yet: it is priced in the visitor's currency, or the shop's.
        'components/com_alfa/src/Service/Cart/CartRowWriter.php'                   => 'cart',
        'components/com_alfa/src/Service/Cart/HydratedCart.php'                    => 'cart',
        // The pricing context holds a price's currency: one it names, else the shop's (PriceContext::currency(), which
        // the price engine reads through, with no read of its own).
        'components/com_alfa/src/Service/Pricing/PriceContext.php'                 => 'cart',
        'components/com_alfa/tmpl/cart/default_cart_form.php'                      => 'cart',
        // The one read for an order: the currency a new order takes.
        'administrator/components/com_alfa/src/Service/Order/OrderCurrency.php'    => 'a new order',
        // 2026-10-15 P3-70: a catalogue rule's fixed amount (a cart rule, a discount) has no currency of its own; its
        // list shows it as money in the shop's currency, as the API publishes it (PublishesStoredFigures above).
        'administrator/components/com_alfa/src/View/Cartrules/HtmlView.php'        => 'catalogue rule amounts',
        'administrator/components/com_alfa/src/View/Discounts/HtmlView.php'        => 'catalogue rule amounts',
    ];
    $found = [];

    foreach (['administrator/components/com_alfa/src', 'administrator/components/com_alfa/tmpl', 'administrator/components/com_alfa/layouts',
        'components/com_alfa/src', 'components/com_alfa/tmpl', 'components/com_alfa/layouts', 'api/components/com_alfa/src'] as $tree) {
        if (!is_dir(JPATH_ROOT . '/' . $tree)) {
            continue;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(JPATH_ROOT . '/' . $tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(JPATH_ROOT . '/', '', (string) $file);

            if (str_ends_with($path, '.php') && $defaults(SourceFile::code((string) $file)) > 0) {
                $found[] = $path;
            }
        }
    }

    sort($found);
    $expected = array_keys($classified);
    sort($expected);

    $check('[OC7] ★ every read of the shop\'s default currency in the three core trees is one of twenty-eight classified files: catalogue price rows and rule amounts, the default currency\'s own protection, wallet figures, store figures on the dashboard, the cart, and the currency a new order takes; no order, payment, shipment, document or email service is among them',
        ['unclassified' => array_values(array_diff($found, $expected)), 'gone' => array_values(array_diff($expected, $found))],
        ['unclassified' => [], 'gone' => []]);

    // The currency a new order takes is asked for where there is no order: a
    // new-order form, the figures of no order, a missing row, a preview's
    // stand-in. Never where an order exists.
    $newOrderReads = [];

    foreach (['administrator/components/com_alfa/src', 'administrator/components/com_alfa/tmpl', 'components/com_alfa/src', 'api/components/com_alfa/src'] as $tree) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(JPATH_ROOT . '/' . $tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace(JPATH_ROOT . '/', '', (string) $file);

            if (str_ends_with($path, '.php') && ($n = substr_count(SourceFile::code((string) $file), 'OrderCurrency::forNewOrder(')) > 0) {
                $newOrderReads[basename($path, '.php')] = $n;
            }
        }
    }

    ksort($newOrderReads);

    // Re-counted 2026-10-01 (review OC-RV-5): the ledger's three sum readers
    // answer zero for no order as its balance does. It asks eight times: what
    // an open payment may still collect answers zero for a payment id with no
    // row, as its refundable remainder does.
    $check('[OC7] the currency a new order takes is asked for in six files, each where there is no order to ask: the new-order form and its line form, the facts and the reconciliation of no order, the ledger\'s zero for no order or a missing row, a missing document, and the email preview\'s stand-in',
        $newOrderReads,
        ['DocumentMoney' => 1, 'EmailService' => 1, 'OrderFacts' => 1, 'OrderModel' => 2, 'PaymentLedger' => 8, 'ReconciliationFacts' => 1]);

    // Added 2026-10-01 (review OC-RV-4 and OC-RV-2). The first three stood
    // unreached: a currency NUMBER as the default of a field that holds a row
    // id, and a currency sign in front of a figure that is not money.
    $paymentsForm = (string) @file_get_contents($admin . '/forms/order_payments.xml');
    $paymentsTmpl = $codeOf($admin . '/tmpl/order/edit_payments.php');
    $shipmentTmpl = $codeOf($admin . '/tmpl/order/edit_shipments.php');
    $dashboard    = $codeOf($admin . '/src/Service/Stats/DashboardStatsService.php');
    $cards        = $codeOf($admin . '/src/Service/Card/CoreCardProvider.php');

    $check('[OC7] ★ no literal stands in for an order\'s currency in the order popups, and the dashboard reads no payment by the stamp on its own row: the payment form\'s hidden currency field carries no default, the payments and shipments panels print the notice and never a currency sign for a figure that is not money, and every dashboard statement that values a payment names its order\'s currency',
        [
            'form'      => [preg_match_all('/<field\s+name="id_currency"[^>]*>/', $paymentsForm, $fields), str_contains($fields[0][0] ?? 'default', 'default'), str_contains($paymentsForm, '978')],
            'payments'  => [substr_count($paymentsTmpl, '€'), substr_count($paymentsTmpl, 'OrderCurrency::notice()') >= 1],
            'shipments' => [substr_count($shipmentTmpl, '€'), substr_count($shipmentTmpl, 'OrderCurrency::notice()') >= 1],
            'dashboard' => [
                substr_count($dashboard, 'p.id_currency'),
                substr_count($dashboard, "quoteName('id_currency')"),
                substr_count($cards, 'p.id_currency'),
                substr_count($dashboard, "quoteName('o.id_currency') . ' = :currency") >= 4,
            ],
        ],
        [
            'form'      => [1, false, false],
            'payments'  => [0, true],
            'shipments' => [0, true],
            'dashboard' => [0, 0, 0, true],
        ]);

    // Added 2026-10-01 (order-currency fix pass, part 2). Until then the wallet
    // ledger read the shop's default five times, two of them in the place of
    // an order's own currency: the spend's answer for an order whose currency
    // did not load, and the order's total it handed to the payment builder.
    // It also loaded an order's currency row itself, and took a currency that
    // is not set for the wallet's own.
    $walletLedger = $codeOf($admin . '/src/Service/Credit/CustomerCreditLedger.php');
    preg_match_all('/\bfunction\s+(\w+)\s*\(|Currency::getDefault\s*\(/', $walletLedger, $walk);
    $method     = '';
    $defaultsIn = [];

    foreach ($walk[0] as $index => $token) {
        if ($walk[1][$index] !== '') {
            $method = $walk[1][$index];

            continue;
        }

        $defaultsIn[] = $method;
    }

    // Re-counted 2026-10-06 (MONEY-WRITE): the sentence for a balance that is
    // too small formats the wallet's own Money, which names its currency, so
    // write() no longer reads the default itself.
    $check('[OC7] ★ the wallet ledger reads the shop\'s default twice, each for the wallet\'s own currency: the test of whether a currency is the wallet\'s, and the money a wallet figure is stated in (the sentence for a balance that is too small formats that money). None stands in for an order\'s: a spend reads the order it has locked through the reader, a note not yet numbered takes its order\'s through the reader, a numbered note is read as the document reader reads it, the ledger loads no currency row of its own, and a currency that is not set is never taken for the wallet\'s',
        [
            'defaults' => $defaultsIn,
            'loads'    => substr_count($walletLedger, 'Currency::loadById(') + substr_count($walletLedger, 'Currency::loadByCode('),
            'reader'   => [substr_count($walletLedger, 'OrderCurrency::ofRow('), substr_count($walletLedger, 'OrderCurrency::of('), substr_count($walletLedger, 'DocumentMoney::currencyOf(')],
            'unset'    => str_contains($flat($walletLedger), 'if($currencyId<=0){returnfalse;}'),
        ],
        [
            'defaults' => ['isForeignCurrency', 'walletMoney'],
            'loads'    => 0,
            'reader'   => [1, 2, 1],
            'unset'    => false,
        ]);

    $sql = SourceFile::read($admin . '/sql/install.mysql.utf8.sql');
    $ordersTable = preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_orders` \((.*?)\n\) ENGINE=/s', $sql, $m) ? $m[1] : '';

    $check('[OC7] ★ the install schema: the order\'s currency is required and has no default, and its type is as it was',
        [preg_match_all('/^\s*`id_currency`\s+(.*?),\s*$/m', $ordersTable, $columns), $columns[1][0] ?? null],
        [1, 'int(11) NOT NULL']);
} catch (\Throwable $e) {
    $raised('[OC7]', $e);
}

// ═══ [OC8] the column is required ═══════════════════════════════════════════
echo "\nThe column is required\n";

try {
    $column = $oracle->setQuery(
        "SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$p}alfa_orders' AND COLUMN_NAME = 'id_currency'",
    )->loadAssoc() ?: [];

    // Each attempt in a transaction that is rolled back: on a schema that
    // admitted it, nothing is left behind.
    // Re-authored 2026-10-08 (FROZEN-STACK): the refusal's number is the
    // server's, read through MysqlError::number(), the same on both drivers
    // (the PDO driver's exception code is the SQLSTATE: 0 for 1364, 23000 for
    // 1048). The refusals and their numbers are unchanged.
    $attemptWrite = static function (string $sql) use ($db): string {
        $db->transactionStart();

        try {
            $db->setQuery($sql)->execute();

            return 'written';
        } catch (\Throwable $e) {
            return 'refused ' . MysqlError::number($e);
        } finally {
            $db->transactionRollback();
        }
    };

    $insert = "INSERT INTO `{$p}alfa_orders` (id_user, customer_name, customer_email, customer_is_guest, %s conversion_rate, id_order_status, secure_key, source, created, modified, created_by)"
        . " VALUES (0, 'Order currency schema {$run}', 'invfx-oc{$tag}-schema@invalid', 1, %s 1.0, {$statusA}, '" . bin2hex(random_bytes(16)) . "', 'admin', '{$now}', '{$now}', 0)";

    $check('[OC8] ★ the orders table refuses an order that names no currency: the column is NOT NULL with no default, an insert that omits it or states NULL is refused under the strict mode the platform sets, and an existing order\'s cannot be set to NULL; 0 is a number the column still admits, and the reader is what refuses it',
        [
            'column' => [$column['COLUMN_TYPE'] ?? null, $column['IS_NULLABLE'] ?? null, $column['COLUMN_DEFAULT'] ?? null],
            'strict' => str_contains((string) $db->setQuery('SELECT @@SESSION.sql_mode')->loadResult(), 'STRICT_TRANS_TABLES'),
            'omit'   => $attemptWrite(sprintf($insert, '', '')),
            'null'   => $attemptWrite(sprintf($insert, 'id_currency,', 'NULL,')),
            'clear'  => $attemptWrite("UPDATE `{$p}alfa_orders` SET id_currency = NULL WHERE id = " . $oControl),
            'zero'   => $attemptWrite("UPDATE `{$p}alfa_orders` SET id_currency = 0 WHERE id = " . $oControl),
            'left'   => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE customer_email = 'invfx-oc{$tag}-schema@invalid'")->loadResult(),
            'kept'   => $storedCurrency($oControl)[0] ?? null,
        ],
        [
            'column' => ['int(11)', 'NO', null],
            'strict' => true,
            'omit'   => 'refused 1364',
            'null'   => 'refused 1048',
            'clear'  => 'refused 1048',
            'zero'   => 'written',
            'left'   => 0,
            'kept'   => (int) $default->getId(),
        ]);
} catch (\Throwable $e) {
    $raised('[OC8]', $e);
}

// ═══ [OCZ] nothing left behind, and [OC9] the whole table again ═════════════
echo "\nTeardown\n";

$orders = array_values(array_unique(array_map('intval', $owned['orders'])));
$sessionId = $app->getSession()->isStarted() ? (string) $app->getSession()->getId() : '';
$teardown();

$left = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();
$in   = implode(',', $orders !== [] ? $orders : [0]);

$check('[OCZ] the run\'s orders and everything under them, its documents, its customer and wallet rows, its product and prices, its currency, its statuses, its document types and series and its session row are gone',
    [
        'orders'    => $left("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id IN ({$in})"),
        'children'  => $left("SELECT (SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order IN ({$in}))
                                   + (SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order IN ({$in}))
                                   + (SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order IN ({$in}))
                                   + (SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order IN ({$in}))
                                   + (SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order IN ({$in}))"),
        'marker'    => $left("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE customer_email LIKE 'invfx-oc{$tag}-%'"),
        'customer'  => $left("SELECT (SELECT COUNT(*) FROM `{$p}users` WHERE id = {$member})
                                   + (SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$member})
                                   + (SELECT COUNT(*) FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$member})"),
        'catalogue' => $left("SELECT (SELECT COUNT(*) FROM `{$p}alfa_items` WHERE sku = 'OC-{$run}')
                                   + (SELECT COUNT(*) FROM `{$p}alfa_currencies` WHERE name = 'Order currency {$run}')"),
        'statuses'  => $left("SELECT COUNT(*) FROM `{$p}alfa_orders_statuses` WHERE id IN ({$statusA}, {$statusB})"),
        'documents' => $left("SELECT (SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE alias LIKE 'ordercur.sales.{$tag}%')
                                   + (SELECT COUNT(*) FROM `{$p}alfa_document_series` WHERE code IN ('OCS{$run}', 'OCC{$run}'))"),
        'session'   => $sessionId === '' ? 0 : $left("SELECT COUNT(*) FROM `{$p}session` WHERE session_id = " . $oracle->quote($sessionId)),
    ],
    ['orders' => 0, 'children' => 0, 'marker' => 0, 'customer' => 0, 'catalogue' => 0, 'statuses' => 0, 'documents' => 0, 'session' => 0]);

$after = $census();
$drift = [];

foreach ($before as $table => $count) {
    if (($after[$table] ?? -1) !== $count) {
        $drift[$table] = ['before' => $count, 'after' => $after[$table] ?? -1];
    }
}

$check('[OCZ] every table the run can write holds exactly the rows it did (' . \count($before) . ' tables)', $drift, []);
$check('[OCZ] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $oracle, orderIds: $orders), []);
$check('[OCZ] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

$check('[OC9] ★ no order on this install is without a currency: the whole table, read before the run\'s first fixture and again after its last, holds no order whose currency is empty or names no currency row',
    ['before' => $missingAtStart, 'after' => $missingCurrency(), 'orders' => $ordersAtStart > 0],
    ['before' => 0, 'after' => 0, 'orders' => true]);

echo "\norder-currency: {$pass} passed, {$fail} failed\n";

exit($fail > 0 ? 1 : 0);

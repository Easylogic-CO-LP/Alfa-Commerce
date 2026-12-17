<?php

/**
 * A SUITE PLACES, PAYS AND DOCUMENTS ORDERS IN ITS OWN COPIES OF THE ORDERS.
 * tests/harness/HeldOrders.php holds the tables an order, its lines, a cart and what follows an order write, with the
 * catalogue they reach, in this process's copies (ProcessSeam): suites made orders, carts, payments and documents
 * inside a transaction rolled back after, or as real rows removed after, and the shop's own tables held the run's rows
 * and their locks while it ran.
 *   [HO1] ★ from a site's listing it holds every table of a family (the orders with their statuses, every table of an
 *         order, the carts and the cart rules with theirs, the documents with their lines, taxes, types and series,
 *         the customers' credit), beside them the payment references, the refund reports' outcomes and the claims of
 *         actions done once, and every log a method's plugin keeps, of the site's prefix alone, and nothing else
 *   [HO2] ★ every table the order side's code names (the orders', documents', credit's, carts' and inventory's
 *         services, the order and cart models, the methods' plugin base, the outbound feed, the claims of actions done
 *         once) is held with the catalogue or by every process, or is one the kit leaves to the shop, with its reason;
 *         of those, the code writes the customers' addresses alone, which the seam cannot hold; every table the kit
 *         leaves is named by that code; the payment and shipping methods are held with the catalogue, and a table
 *         stands in LEFT or is held, never both; every log a method's plugin keeps is held
 *   [HO3] ★ on a site, sealed: a cart of the run's own with a line of a product of the run's own whose stock is
 *         tracked, an order of that product placed in a status of the run's own that takes stock, paid through the
 *         run's own method, and an invoice issued on it from a numbering series of the run's own, each runs, in the
 *         copies alone: the cart's line, the order and its line, the stock taken, the payment, the document's number
 *         and the series' next number read back from the copies, none of them in the shop's tables; untouched() counts
 *         nothing, and every table of the shop holds the rows it held
 *   [HO4] ★ on a run of its own tables (harness IsolatedRun) the run's tables are the process's own: engage() names
 *         the run's tables of the orders and the catalogue, an enabled plugin's of Alfa's groups and a method's log
 *         among them, holds none of them in a copy (OwnRows::hold()), and a write reaches the run's own table beside
 *         the row the run laid (build 88: a kit's copies on a run hid the run's rows and the run's drop took them in
 *         place of its tables)
 *
 * HO1 and HO2 read the code and a listing; HO4 a run's tables in SQLite in memory; HO3 runs only on a site (the
 * installed copy) and SKIPs in the repository.
 *
 *   php tests/setup/held-orders-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/held-orders-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$repository = \dirname(__DIR__, 2);
$installed = !is_dir($repository . '/administrator/src');

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $repository . '/administrator/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $repository . '/site/src');
}

require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/HeldOrders.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/OwnShop.php';
require_once \dirname(__DIR__) . '/harness/MailOff.php';
require_once \dirname(__DIR__) . '/harness/OwnMethods.php';
require_once \dirname(__DIR__) . '/harness/OwnStatuses.php';
require_once \dirname(__DIR__) . '/harness/OwnProduct.php';

// On a site, the default seal on Joomla's driver from its first statement: HO2 lists the site's tables before any class
// Joomla's own loaders do not know comes, so SuiteStart would attach it late (builds 92 and 93: "seal began late after 2
// statements", the driver's connecting and HO2's listing).
if ($installed) {
    \Joomla\CMS\Factory::getContainer();
    DefaultSeal::begin();
}

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentDraft;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Session\SessionInterface;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Orders of a suite's own, in its own copies of the orders\n" . str_repeat('=', 70) . "\n";

// ── HO1 ─────────────────────────────────────────────────────────────────────
echo "HO1 what a listing gives\n";
$listing = [
    'jos_alfa_orders', 'jos_alfa_orders_statuses', 'jos_alfa_orders_statuses_en_gb', 'jos_alfa_order_items', 'jos_alfa_order_item_fields',
    'jos_alfa_order_shipments', 'jos_alfa_order_payments', 'jos_alfa_order_activity_log', 'jos_alfa_cart', 'jos_alfa_cart_items',
    'jos_alfa_cart_coupons', 'jos_alfa_cart_rules', 'jos_alfa_cart_rules_users', 'jos_alfa_documents', 'jos_alfa_document_items',
    'jos_alfa_document_series', 'jos_alfa_document_types', 'jos_alfa_customer_credit_accounts', 'jos_alfa_customer_credit_transactions',
    'jos_alfa_payment_references', 'jos_alfa_refund_report_outcomes', 'jos_alfa_action_once', 'jos_alfa_payments_standard_logs',
    'jos_alfa_shipments_standard_logs', 'jos_alfa_payments_my_gateway_logs',
    // Not the orders': another record that begins alike, the order statuses' mail recipients, the methods with their names
    // and scopes (OwnMethods), the customers' addresses and profiles, the catalogue (HeldCatalogue), Joomla's.
    'jos_alfa_ordersx', 'jos_alfa_cartx', 'jos_alfa_documentsx', 'jos_alfa_orderstatus_recipients', 'jos_alfa_payments',
    'jos_alfa_payments_en_gb', 'jos_alfa_payment_categories', 'jos_alfa_shipments', 'jos_alfa_shipments_logs', 'jos_alfa_payments_standard_logsx',
    'jos_alfa_user_info', 'jos_alfa_users', 'jos_alfa_items', 'jos_alfa_inventory_stock', 'jos_users', 'jos_action_logs', 'jos_alfa_action_oncex',
    // Another site's tables in the same database.
    'abc_alfa_orders', 'abc_alfa_payments_standard_logs',
];
$check('[HO1] ★ every table of a family, the payment references, the refund reports\' outcomes, the claims of actions done once and the methods\' logs, of the site\'s prefix alone, sorted; nothing else', HeldOrders::tables(listed: $listing, prefix: 'jos_'), [
    'alfa_action_once', 'alfa_cart', 'alfa_cart_coupons', 'alfa_cart_items', 'alfa_cart_rules', 'alfa_cart_rules_users',
    'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions', 'alfa_document_items', 'alfa_document_series',
    'alfa_document_types', 'alfa_documents', 'alfa_order_activity_log', 'alfa_order_item_fields', 'alfa_order_items',
    'alfa_order_payments', 'alfa_order_shipments', 'alfa_orders', 'alfa_orders_statuses', 'alfa_orders_statuses_en_gb',
    'alfa_payment_references', 'alfa_payments_my_gateway_logs', 'alfa_payments_standard_logs', 'alfa_refund_report_outcomes',
    'alfa_shipments_standard_logs',
]);

// ── HO2 ─────────────────────────────────────────────────────────────────────
echo "HO2 every table the order side's code names\n";
$component = $installed ? \dirname(__DIR__, 2) : $repository;
$admin = $installed ? $component . '/src' : $repository . '/administrator/src';
$site = $installed ? JPATH_SITE . '/components/com_alfa/src' : $repository . '/site/src';
// The order side: what places, changes, pays, refunds, documents and credits an order, its cart and its stock, and
// what each of those calls to write beside them.
$sides = [
    $admin . '/Service/Order', $admin . '/Service/Document', $admin . '/Service/Credit', $admin . '/Service/Cart', $admin . '/Service/Inventory',
    $admin . '/Plugin', $admin . '/Model/OrderModel.php', $admin . '/Model/CartModel.php', $admin . '/Helper/ActionRegistry.php',
    $admin . '/Service/Outbound/OutboundFeed.php', $site . '/Service/Checkout', $site . '/Service/Order', $site . '/Service/Cart',
    $site . '/Service/CartRules', $site . '/Model/CartModel.php',
];
$files = [];
$missing = [];

foreach ($sides as $side) {
    if (is_file($side)) {
        $files[] = $side;
    } elseif (is_dir($side)) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($side, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    } else {
        $missing[] = substr($side, \strlen($installed ? \dirname($component) : $repository) + 1);
    }
}

// Each table named, and each named where a statement that writes or locks a row is written beside the name (from six
// lines before it to two after): an insert, an update, a delete, a replace, a locking read.
$writes = '/insert\(|->update\(|->delete\(|insertObject|updateObject|INSERT |UPDATE |DELETE |REPLACE |FOR UPDATE|LOCK IN SHARE MODE|forUpdate\(/';
$named = [];
$written = [];

foreach ($files as $path) {
    $lines = explode("\n", (string) file_get_contents($path));

    foreach ($lines as $at => $line) {
        $code = ltrim($line);

        if (str_starts_with($code, '*') || str_starts_with($code, '//') || str_starts_with($code, '/*')) {
            continue;
        }

        preg_match_all("/'#__([a-z0-9_]+)'/", $line, $found);

        foreach ($found[1] as $table) {
            // A stem a language suffix or a name is added to ('#__alfa_order_') is not a table.
            if (str_ends_with($table, '_')) {
                continue;
            }

            $named[$table] = true;

            if (preg_match($writes, implode("\n", \array_slice($lines, max(0, $at - 6), min($at, 6) + 3)))) {
                $written[$table] = true;
            }
        }
    }
}

ksort($named);
$named = array_keys($named);
$jos = static fn (array $tables): array => array_map(static fn (string $t): string => 'jos_' . $t, $tables);
$held = ProcessSeam::copies([...HeldCatalogue::tables(listed: $jos($named), prefix: 'jos_'), ...HeldOrders::tables(listed: $jos($named), prefix: 'jos_')]);
$check('[HO2] ★ every table the order side\'s code names (' . \count($named) . ' named in ' . \count($files) . ' files) is held with the catalogue or by every process, or left to the shop with its reason; no part of the order side is missing', [
    array_values(array_diff($named, $held, array_keys(HeldOrders::LEFT))),
    $missing,
], [[], []]);
$check('[HO2] ★ of the tables the kit leaves to the shop, the order side\'s code writes the customers\' addresses alone (real rows of the run\'s own, made before the seal: the seam refuses to hold them); every table it leaves is one that code names', [
    array_values(array_intersect(array_keys($written), array_keys(HeldOrders::LEFT))),
    array_values(array_diff(array_keys(HeldOrders::LEFT), $named)),
], [['alfa_user_info'], []]);
// A table the kit leaves to the shop is not held, with the catalogue or by every process of the seam: since the
// catalogue holds the payment methods (HeldCatalogue::BESIDE, build 98's HC2), LEFT no longer names them.
$left = array_keys(HeldOrders::LEFT);
$heldOfLeft = ProcessSeam::copies([...HeldCatalogue::tables(listed: $jos($left), prefix: 'jos_'), ...HeldOrders::tables(listed: $jos($left), prefix: 'jos_')]);
$check('[HO2] ★ the payment and shipping methods are held with the catalogue, and no table the kit leaves to the shop is held, with the catalogue or by every process: a table stands in LEFT or is held, never both', [
    HeldCatalogue::tables(listed: ['jos_alfa_payments', 'jos_alfa_shipments'], prefix: 'jos_'),
    array_values(array_intersect($left, $heldOfLeft)),
], [['alfa_payments', 'alfa_shipments'], []]);

// The logs a method's plugin keeps: a site's listing, or the install scripts of the component and its plugins.
if ($installed) {
    $db = Factory::getContainer()->get('DatabaseDriver');
    $prefix = $db->getPrefix();
    $sources = array_map(static fn (string $t): string => substr($t, \strlen($prefix)), $db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $prefix) . 'alfa%logs'))->loadColumn() ?: []);
} else {
    $sources = [];

    foreach ([$repository . '/administrator/sql/install.mysql.utf8.sql', ...(glob($repository . '/plugins/*/*/sql/install.mysql.utf8.sql') ?: [])] as $script) {
        preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`#__([a-z0-9_]+)`/', (string) file_get_contents($script), $found);
        $sources = [...$sources, ...$found[1]];
    }
}

$logs = array_values(array_filter($sources, static fn (string $t): bool => (bool) preg_match('/^alfa_(payments|shipments)_.+_logs$/', $t)));
sort($logs);
$check('[HO2] every log a method\'s plugin keeps is held (' . implode(', ', $logs) . ')', [$logs !== [], array_values(array_diff($logs, HeldOrders::tables(listed: $jos($logs), prefix: 'jos_')))], [true, []]);

// ── HO4 ─────────────────────────────────────────────────────────────────────
echo "HO4 on a run\n";
// The run this process is on, as IsolatedRun keeps a site's run, for this arm alone; its tables in SQLite in memory.
$onRun = (static function (): array {
    $state = new ReflectionProperty(IsolatedRun::class, 'run');
    $state->setValue(null, ['prefix' => 'zho_', 'site' => 'zhs_', 'log' => sys_get_temp_dir()]);
    $memory = new IsolatedSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'zho_']);

    try {
        foreach ([
            'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `type` TEXT, `folder` TEXT, `element` TEXT, `enabled` INTEGER)',
            "INSERT INTO `#__extensions` (`type`, `folder`, `element`, `enabled`) VALUES ('plugin', 'alfa-payments', 'ho', 1), ('plugin', 'alfa-payments', 'hooff', 0)",
            'CREATE TABLE `#__alfa_orders` (`id` INTEGER PRIMARY KEY, `state` INTEGER)',
            'INSERT INTO `#__alfa_orders` (`id`, `state`) VALUES (1, 1)',
            'CREATE TABLE `#__alfa_order_items` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__alfa_items` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__alfa_payments_ho_logs` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__plg_alfa_payments_ho` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__plg_alfa_payments_hooff` (`id` INTEGER PRIMARY KEY)',
            'CREATE TABLE `#__alfa_user_info` (`id` INTEGER PRIMARY KEY)',
        ] as $statement) {
            $memory->setQuery($statement)->execute();
        }

        $named = HeldOrders::engage($memory);
        $memory->setQuery('INSERT INTO `#__alfa_orders` (`id`, `state`) VALUES (2, 1)')->execute();

        return [
            'named' => $named,
            'held' => array_values(array_filter($named, static fn (string $table): bool => ProcessSeam::holds($table))),
            'rows' => array_map('intval', $memory->setQuery('SELECT `id` FROM `#__alfa_orders` ORDER BY `id`')->loadColumn() ?: []),
        ];
    } catch (\Throwable $e) {
        return ['error' => $e::class . ': ' . mb_substr($e->getMessage(), 0, 240)];
    } finally {
        $state->setValue(null, null);
    }
})();
$check('[HO4] ★ on a run: the run\'s tables of the orders and the catalogue named (an enabled plugin\'s and a method\'s log among them, a disabled plugin\'s and the addresses not), none held in a copy, and a write reaches the run\'s own table beside the row the run laid', $onRun, [
    'named' => ['alfa_items', 'alfa_order_items', 'alfa_orders', 'alfa_payments_ho_logs', 'plg_alfa_payments_ho'],
    'held' => [],
    'rows' => [1, 2],
]);

// ── HO3 ─────────────────────────────────────────────────────────────────────
if (!$installed) {
    echo "  SKIP [HO3] a sealed order needs a site: run the installed copy\n";
} else {
    echo "HO3 a sealed cart, order, payment and invoice\n";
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
    MailOff::engage();
    \defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
    \defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
    \defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

    $db = $container->get('DatabaseDriver');
    $p = $db->getPrefix();
    $oracle = BackgroundTables::second();
    $census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
    $before = $census();
    $held = HeldOrders::engage($db);
    // The run's Super User, in the copies the kit holds: OwnShop makes it there only under the seal (build 88, refused
    // unsealed), and the work below seals itself where it says.
    ProcessSeam::seal();

    try {
        $operatorId = OwnShop::superUser($db, 'held-orders');
    } finally {
        ProcessSeam::unseal();
    }

    $app->loadIdentity(new User($operatorId));
    $run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
    // A status of the run's own that takes stock (stock_operation 0: placement claims it, physically), and the run's
    // own payment method, in the copies.
    $status = OwnStatuses::make($db, 'HO placed ' . $run);
    [$method] = OwnMethods::engage(
        $db,
        payment: ['type' => 'standard', 'name' => 'HO payment ' . $run, 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
        shipment: ['type' => 'standard', 'name' => 'HO carrier ' . $run, 'params' => []],
    );
    $currency = (int) Currency::getDefault()->getId();
    $done = ['error' => 'not run'];
    ProcessSeam::seal();

    try {
        $now = gmdate('Y-m-d H:i:s');
        // A product of the run's own with 5 in stock, tracked.
        $itemId = OwnProduct::make(db: $db, tag: 'ho' . $run, stock: 5.0);
        $stock = static fn (): float => (float) $db->setQuery("SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$itemId}")->loadResult();
        $stockBefore = $stock();

        // A cart of the run's own, made as the order builder makes one, with a line of two.
        $cart = (object) [
            'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0, 'id_currency' => $currency,
            'id_customer' => 0, 'added' => $now, 'updated' => $now, 'recognize_key' => hash('sha256', 'held-orders-' . $run), 'source' => 'admin',
        ];
        $db->insertObject('#__alfa_cart', $cart, 'id');
        $cartId = (int) $cart->id;
        $carts = new CartRepository($db);
        $cartLine = $carts->insertLine($cartId, $itemId, null, 2, []);

        // The order of the same two, placed with no shipping method (no address: the seam cannot hold the addresses).
        $orderId = (int) OrderCreator::create(draft: [
            'id_user' => 0,
            'customer_is_guest' => 1,
            'customer_name' => 'Held Orders ' . $run,
            'customer_email' => 'invfx-ho-' . $run . '@invalid',
            'id_currency' => $currency,
            'conversion_rate' => 1.0,
            'id_order_status' => $status,
            'id_payment_method' => $method,
            'source' => 'backend',
            'created_by' => $operatorId,
            'actor_name' => 'held-orders-suite',
            'deduct_stock' => true,
            'lines' => [['id_item' => $itemId, 'quantity' => 2, 'total_price_tax_excl' => 20.0, 'total_price_tax_incl' => 20.0]],
        ])->orderId;
        $lineId = (int) $db->setQuery("SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id", 0, 1)->loadResult();

        // Paid in full through the run's own method.
        $paymentId = (int) PaymentLedger::create([
            'id_order' => $orderId,
            'payment_type' => 'payment',
            'transaction_status' => 'completed',
            'amount' => 20.0,
            'id_payment_method' => $method,
            'payment_method' => 'HO payment ' . $run,
            'transaction_id' => 'HO-' . $run,
        ]);

        // An invoice on it, numbered by a series of the run's own.
        $code = 'HO' . strtoupper($run);
        $series = (object) [
            'doc_type' => 'core.invoice', 'code' => $code, 'title' => 'held orders ' . $run, 'prefix' => $code . '-', 'padding' => 4,
            'next_number' => 1, 'year_scoped' => 0, 'current_year' => null, 'seller_name' => 'Held Orders Seller', 'is_default' => 0,
            'state' => 1, 'created' => $now, 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_document_series', $series, 'id');
        $seriesId = (int) $series->id;
        $language = DocumentHelper::defaultLanguageTag();
        $document = DocumentIssuer::issue([
            'doc_type' => 'core.invoice',
            'id_order' => $orderId,
            'id_series' => $seriesId,
            'language' => $language,
            'buyer_name' => 'Held Orders ' . $run,
            'lines' => DocumentDraft::lines(
                orderId: $orderId,
                docType: 'core.invoice',
                picks: [$lineId => ['selected' => 1, 'quantity' => 2]],
                chargePicks: ['shipping' => [], 'fees' => [], 'rules' => []],
                correctsId: 0,
                language: $language,
            ),
        ], true, false);
        $documentId = (int) ($document->id ?? 0);
        $count = static fn (DatabaseInterface $on, string $table, int $id): int => (int) $on->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE id = {$id}")->loadResult();
        $done = [
            'cart' => $carts->lineQuantity($cartId, $cartLine),
            'order' => [$count($db, 'alfa_orders', $orderId), (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult()],
            'stock' => [$stockBefore, $stock()],
            'payment' => $count($db, 'alfa_order_payments', $paymentId),
            'document' => [
                (int) $db->setQuery("SELECT number FROM `{$p}alfa_documents` WHERE id = {$documentId}")->loadResult(),
                (int) $db->setQuery("SELECT next_number FROM `{$p}alfa_document_series` WHERE id = {$seriesId}")->loadResult(),
            ],
            'shop' => [
                $count($oracle, 'alfa_cart', $cartId), $count($oracle, 'alfa_orders', $orderId), $count($oracle, 'alfa_order_payments', $paymentId),
                $count($oracle, 'alfa_documents', $documentId), $count($oracle, 'alfa_document_series', $seriesId),
            ],
        ];
    } catch (\Throwable $e) {
        $done = ['error' => $e::class . ': ' . $e->getMessage()];
    } finally {
        ProcessSeam::unseal();
    }

    echo 'held: ' . \count($held) . " tables of the orders and the catalogue\n";
    $check('[HO3] ★ sealed, a cart with a line of two of the run\'s tracked product, the order of the same two in a status that takes stock, its payment in full and an invoice from the run\'s own series: each runs, in the copies alone', $done, [
        'cart' => 2,
        'order' => [1, 1],
        // The order's status takes stock physically at placement: two of the five are gone, in the copies.
        'stock' => [5.0, 3.0],
        'payment' => 1,
        // The series numbers the invoice 1 and moves on to 2.
        'document' => [1, 2],
        'shop' => [0, 0, 0, 0, 0],
    ]);
    // A table the kit does not hold is refused under the seal and named here.
    $check('[HO3] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
    $counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
    BackgroundTables::say(judged: $counted, arm: 'HO3');
    $check('[HO3] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of the run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
}

echo "\nheld orders: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

<?php

/**
 * The identifiers an order line freezes are the catalogue's, in full.
 *
 * A sold line snapshots the product's sku, gtin and mpn so the order still
 * says what was sold after the catalogue moves on. The snapshot is written
 * unclamped, inside the placement transaction, from whatever the catalogue
 * holds — so the only thing that can shorten it is the column it lands in.
 * A narrower order-line column does not raise an error a shopper or a merchant
 * would ever see: MySQL truncates, the sale completes, and the order carries a
 * barcode that identifies nothing.
 *
 * This suite proves the pair. Behaviourally: a product carrying a full-length
 * GTIN-14, a 60-character MPN and a 100-character SKU is bought, the placement
 * commits, and the frozen row reads back byte-for-byte — while the money is
 * exactly what the cart said it would be. Structurally: the installer's
 * order-line columns are pinned at least as wide as the catalogue columns they
 * snapshot, so a schema that narrows one again is red here without anybody
 * having to sell a long identifier to find out.
 *
 * The line freezes one more piece of the catalogue the same way: the name of
 * the tax it was sold under. That label is not the shop's to keep short — a
 * combined rule joins every additive rate with ' + ' — and it lands in a column
 * under strict mode, where a name that does not fit is error 1406 inside the
 * placement transaction and the whole sale is lost. So the same pair is proved
 * for it: the order line's column is text, which holds the label whole however
 * many names it joins, and no core writer cuts it. The shared clamp stays for a
 * plugin that copies the name into a column of the catalogue's own width: it
 * cuts a label only when it genuinely cannot fit, saying so in the log when it
 * does.
 *
 * The suite's tax rules are rows of this process's copies of the tax tables
 * (harness ProcessSeam): no visitor is ever priced by them. Arm 13 stands the
 * shop's own taxes aside in those copies, so two combining rules of the run
 * are the only ones a cart meets, and the label the shop quotes for them, wider
 * than one catalogue name, is sold through real checkout. No shop tax row is
 * written, and the teardown proves it.
 *
 * Run from the site root as the site user.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCart;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCommand;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementOutcome;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

/** Every statement the connection is asked to run, so what a save really names can be read off the wire. */
final class Emitted implements QueryMonitorInterface
{
    /** @var string[] */
    public array $seen = [];

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        $this->seen[] = $sql;
    }

    public function stopQuery(): void
    {
    }
}

// 2026-10-02 (HYGIENE-2 H3): this suite reaches the mailer (an order placed or
// its status changed tells the customer). Mail is off for this process.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
MailOff::engage();

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

$pass = 0;
$fail = 0;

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

echo "Order lines freeze the catalogue's identifiers in full\n", str_repeat('=', 74), "\n\n";

// ── 1. the structural pin ───────────────────────────────────────────────────
// The installer is the authority on what a clean install can hold. An order
// line snapshots the catalogue, so its column must be at least as wide as the
// column it copies — on the item and on the combination, either of which can
// be the source of the identifier a line freezes.
$installSql = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');

/**
 * The declared varchar width of one column of one installer table.
 *
 * Throws rather than answering zero: a pin that silently reads nothing is a
 * pin that passes for the rest of the product's life while guarding nothing.
 */
$width = static function (string $table, string $column) use ($installSql): int {
    $start = strpos($installSql, 'CREATE TABLE IF NOT EXISTS `' . $table . '` (');

    if ($start === false) {
        throw new \RuntimeException('install.mysql.utf8.sql declares no ' . $table);
    }

    $end = strpos($installSql, "\n) ENGINE=", $start);
    $block = substr($installSql, $start, $end === false ? null : $end - $start);

    if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+varchar\((\d+)\)/mi', $block, $m)) {
        throw new \RuntimeException('install.mysql.utf8.sql declares no varchar ' . $table . '.' . $column);
    }

    return (int) $m[1];
};

/**
 * The declared type of one column of one installer table, in lower case: varchar(255), text.
 *
 * Throws rather than answering nothing, for the reason the width reader does.
 */
$columnType = static function (string $table, string $column) use ($installSql): string {
    $start = strpos($installSql, 'CREATE TABLE IF NOT EXISTS `' . $table . '` (');

    if ($start === false) {
        throw new \RuntimeException('install.mysql.utf8.sql declares no ' . $table);
    }

    $end = strpos($installSql, "\n) ENGINE=", $start);
    $block = substr($installSql, $start, $end === false ? null : $end - $start);

    if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+([a-z]+(?:\(\d+\))?)/mi', $block, $m)) {
        throw new \RuntimeException('install.mysql.utf8.sql declares no column ' . $table . '.' . $column);
    }

    return strtolower($m[1]);
};

foreach (['sku', 'gtin', 'mpn'] as $identifier) {
    $line = $width('#__alfa_order_items', $identifier);

    check("1. #__alfa_order_items.{$identifier} is at least as wide as the item column it snapshots",
        [$identifier, $line >= $width('#__alfa_items', $identifier)], [$identifier, true]);
    check("   and as wide as the combination column", $line >= $width('#__alfa_item_combinations', $identifier), true);
}

// NO STOCK SNAPSHOT ON THE LINE. `quantity_in_stock` had no reader and two writers that disagreed
// on what it meant (salable stock of the unit at checkout, physical stock of the parent in the back
// office), both cut to whole numbers. A historical stock snapshot is stored only when Alfa has a
// defined use for it and one explicit meaning — so the column is gone, and must not come back
// under that name. The live answer comes from MySQL on a connection of its own.
$lineBlock = (static function () use ($installSql): string {
    $start = strpos($installSql, 'CREATE TABLE IF NOT EXISTS `#__alfa_order_items` (');

    if ($start === false) {
        throw new \RuntimeException('install.mysql.utf8.sql declares no #__alfa_order_items');
    }

    return substr($installSql, $start, (int) strpos($installSql, "\n) ENGINE=", $start) - $start);
})();

$observer = (new DatabaseFactory())->getDriver($app->get('dbtype'), [
    'host' => $app->get('host'), 'user' => $app->get('user'), 'password' => $app->get('password'),
    'database' => $app->get('db'), 'prefix' => $app->get('dbprefix'),
]);
$liveColumns = array_map('strval', $observer->setQuery('SHOW COLUMNS FROM `' . $db->getPrefix() . 'alfa_order_items`')->loadColumn());

check('1c. the installer declares no stock snapshot on the order line', str_contains($lineBlock, '`quantity_in_stock`'), false);
check('    and the live table carries none either', \in_array('quantity_in_stock', $liveColumns, true), false);
check('    while the quantities that ARE read are all still there',
    array_values(array_intersect(['quantity', 'quantity_refunded'], $liveColumns)), ['quantity', 'quantity_refunded']);

$strays = [];

foreach ([JPATH_SITE . '/components/com_alfa', JPATH_ADMINISTRATOR . '/components/com_alfa', JPATH_SITE . '/api/components/com_alfa', JPATH_PLUGINS . '/webservices/alfa', JPATH_PLUGINS . '/alfa-payments/standard', JPATH_PLUGINS . '/alfa-shipments/standard', JPATH_PLUGINS . '/system/alfasync'] as $root) {
    if (!is_dir($root)) {
        continue;
    }

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = (string) $file;

        if (!\in_array($file->getExtension(), ['php', 'sql', 'xml', 'js'], true) || str_contains($path, '/com_alfa/tests/')) {
            continue;
        }

        if (str_contains((string) file_get_contents($path), 'quantity_in_stock')) {
            $strays[] = substr($path, \strlen(JPATH_SITE) + 1);
        }
    }
}

check('    and nothing shipped still names it', $strays, []);

// The behavioural half below sells identifiers of these lengths; the installer
// has to be able to hold them on a clean install, not only on this database.
check('1b. and wide enough for a 100-character SKU', $width('#__alfa_order_items', 'sku') >= 100, true);
check('    a 60-character MPN', $width('#__alfa_order_items', 'mpn') >= 60, true);
check('    and a GTIN-14', $width('#__alfa_order_items', 'gtin') >= 14, true);

// ── the fixture identifiers ─────────────────────────────────────────────────
// Lengths chosen to exceed the widths the order line used to carry: 64 for the
// SKU, 40 for the MPN, 13 for the GTIN. The barcode is a real GTIN-14 — a
// check digit computed over the payload, so the fixture is a value a merchant
// could actually enter rather than fourteen arbitrary digits.
$checkDigit = static function (string $payload): string {
    $sum = 0;

    foreach (array_reverse(str_split($payload)) as $i => $digit) {
        $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
    }

    return (string) ((10 - $sum % 10) % 10);
};

$gtinPayload = '0761234567890';
$gtin = $gtinPayload . $checkDigit($gtinPayload);
$mpn = substr('ALFA-IDSNAP-MPN-' . str_repeat('ABCDEFGHIJ', 6), 0, 60);
$sku = substr('ALFA-IDSNAP-SKU-' . str_repeat('0123456789', 10), 0, 100);

check('2. the fixture barcode is a GTIN-14', \strlen($gtin), 14);
check('   with a valid check digit', $checkDigit(substr($gtin, 0, 13)), substr($gtin, -1));
check('   the fixture MPN exceeds the old 40 characters', \strlen($mpn), 60);
check('   and the fixture SKU the old 64', \strlen($sku), 100);

// ── the fixture product ─────────────────────────────────────────────────────
// Built on the category the demo's item 2519 sells from, which a carrier
// serves: the point of the fixture is the identifiers, so everything else
// about it has to be ordinary.
$currency = Currency::getDefault();
$currencyId = (int) $currency->getId();
$category = (int) $db->setQuery("SELECT id_category_default FROM `{$p}alfa_items` WHERE id = 2519")->loadResult();
$deliveryPlace = 84;
$quantity = 3;
$details = ['name' => 'Identifier', 'epitheto' => 'Snapshot', 'email' => 'identifier-snapshot@example.test',
    'tilefono' => '+306900000002', 'country' => $deliveryPlace];

$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();
$carts = [];
$orders = [];
$createdItems = [];
$createdPrices = [];
$createdNameTables = [];
$createdTaxes = [];
$createdCategories = [];
$createdCategoryNameTables = [];
$createdAddresses = [];
$itemId = 0;

// ── the tax tables, this process's own ──────────────────────────────────────
// Every tax rule the suite makes is a row of this process's copy of the tax
// tables (harness ProcessSeam), engaged before the census and the first
// fixture: the rule, its name in each language and the category it is scoped
// to. The copies answer this process only, so no visitor is priced by them.
$taxNameTables = array_values(array_filter(
    array_map(static fn (string $table): string => substr($table, \strlen($p)), $db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_taxes\\_%'")->loadColumn()),
    static fn (string $table): bool => (bool) preg_match('/^alfa_taxes_[a-z]{2,3}_[a-z]{2,3}$/', $table)
        && array_diff(['id_tax', 'name'], $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName('#__' . $table))->loadColumn()) === [],
));
ProcessSeam::engage($db, 'alfa_taxes', 'alfa_tax_categories', ...$taxNameTables);

// ── the census this run is measured against ─────────────────────────────────
// The gate's own census covers the order, cart and catalogue tables. It does
// NOT cover the tax tables, the categories, or any per-language table — and
// this suite writes all three. Counted here, before the first fixture row, and
// compared in the teardown, so a row left behind is named rather than found
// weeks later.
$censusTables = array_values(array_unique(array_merge(
    ['alfa_taxes', 'alfa_tax_categories', 'alfa_categories', 'alfa_items', 'alfa_items_categories',
        'alfa_items_prices', 'alfa_items_price_index', 'alfa_orders', 'alfa_order_items',
        'alfa_order_item_fields', 'alfa_order_payments', 'alfa_order_shipments',
        'alfa_order_shipment_items', 'alfa_order_downloads', 'alfa_order_cart_rule',
        'alfa_order_contributions', 'alfa_order_activity_log', 'alfa_cart', 'alfa_cart_items',
        'alfa_cart_item_fields', 'alfa_cart_coupons', 'alfa_user_info', 'alfa_inventory_operations',
        'alfa_notifications', 'alfa_documents'],
    array_map(
        static fn (string $table): string => substr($table, \strlen($p)),
        array_filter(
            $db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_%'")->loadColumn(),
            static fn (string $table): bool => (bool) preg_match('/_(taxes|categories|items)_[a-z]{2,3}_[a-z]{2,3}$/', $table),
        ),
    ),
)));

$censusOf = static function () use ($db, $p, $censusTables): array {
    $out = [];

    foreach ($censusTables as $table) {
        $out[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($p . $table))->loadResult();
    }

    return $out;
};

$census = $censusOf();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

check('3. the fixture category is the one a served product sells from', $category > 0, true);

// ── teardown, registered before the first fixture row ───────────────────────
// Placement COMMITS, so a fatal between here and the end would leave real rows
// on a live shop. The cleanup is a shutdown function as well as a finally: it
// is idempotent, every row it removes is addressed by an id this run recorded,
// and it never touches a row that was here first.
$torn = false;

$teardown = static function () use (
    $since,
    $db,
    $p,
    $censusOf,
    $census,
    $userInfoMark,
    $taxNameTables,
    &$torn,
    &$orders,
    &$carts,
    &$createdItems,
    &$createdPrices,
    &$createdNameTables,
    &$createdTaxes,
    &$createdCategories,
    &$createdCategoryNameTables,
    &$createdAddresses,
    &$itemId
): void {
    if ($torn) {
        return;
    }

    // 2026-10-08 (TEST-CLEANUP): EVERY STATEMENT IS GUARDED. A statement that throws (a lost connection, a
    // lock wait, a driver error) is noted and the sweep goes on with the next one; the sweep is final
    // only after a pass in which every statement ran, so a shutdown pass retries what failed. Every
    // statement is keyed by recorded ids, so a second pass removes nothing the first one did not.
    $sweepFailed = false;
    $guarded = static function (callable $statement) use (&$sweepFailed): void {
        try {
            $statement();
        } catch (\Throwable $e) {
            $sweepFailed = true;
            echo '  note a teardown statement failed: ', $e->getMessage(), "\n";
        }
    };

    // The address ids live on the order rows, so they are read before those
    // rows go; an address is this run's only when it is BOTH named by one of
    // these orders AND newer than the mark taken at the start.
    $ownedOrders = array_values(array_filter(array_unique(array_map('intval', $orders))));
    $ownedAddresses = array_values(array_filter(array_map('intval', $createdAddresses)));

    if ($ownedOrders !== []) {
        $orderList = implode(',', $ownedOrders);
        $ownedAddresses = array_merge($ownedAddresses, array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$orderList})
             UNION
             SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$orderList})",
        )->loadColumn() ?: []))));
    }

    foreach ($ownedOrders as $orderId) {

        foreach (['alfa_order_downloads', 'alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments',
            'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule', 'alfa_order_item_fields',
            'alfa_order_contributions'] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = " . (int) $orderId)->execute());
        }

        // The work the order's changes owed after their commit, with the order.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . (int) $orderId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . (int) $orderId)->execute());
    }

    if ($ownedOrders !== []) {
        $guarded(static fn () => $db->setQuery(
            "DELETE FROM `{$p}alfa_inventory_operations`
              WHERE source_type = 'order' AND source_id IN (" . implode(',', $ownedOrders) . ")",
        )->execute());

        $ours = array_map(static fn ($id) => $db->quote('order:' . (int) $id), $ownedOrders);
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_notifications` WHERE dedup_key IN (' . implode(',', $ours) . ')')->execute());
    }

    $ownedAddresses = array_values(array_unique(array_filter(
        $ownedAddresses,
        static fn ($addressId): bool => (int) $addressId > $userInfoMark,
    )));

    if ($ownedAddresses !== []) {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_user_info` WHERE id IN (' . implode(',', $ownedAddresses) . ')')->execute());
    }

    foreach (array_unique($carts) as $cartId) {
        $guarded(static fn () => $db->setQuery("DELETE f FROM `{$p}alfa_cart_item_fields` f INNER JOIN `{$p}alfa_cart_items` ci ON ci.id = f.id_cart_item WHERE ci.id_cart = " . (int) $cartId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_cart_items` WHERE id_cart = " . (int) $cartId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_cart_coupons` WHERE id_cart = " . (int) $cartId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_cart` WHERE id = " . (int) $cartId)->execute());
    }

    // The tax rules, rows of this process's copies, go before the categories
    // they are scoped to, so no rule is ever left pointing at a category that
    // has gone.
    $ownedTaxes = array_values(array_unique(array_map('intval', $createdTaxes)));

    if ($ownedTaxes !== []) {
        foreach ($taxNameTables as $table) {
            $guarded(static fn () => ProcessSeam::delete($table, ['id_tax' => $ownedTaxes]));
        }

        $guarded(static fn () => ProcessSeam::delete('alfa_tax_categories', ['tax_id' => $ownedTaxes]));
        $guarded(static fn () => ProcessSeam::delete('alfa_taxes', ['id' => $ownedTaxes]));
    }

    // The catalogue fixture goes back out in the order it went in: the rows
    // that point at the product first, then the product itself. Each list is
    // guarded because the teardown also covers a death before anything was
    // written, and each row is addressed by an id this suite recorded.
    foreach (array_unique($createdNameTables) as $table) {
        $guarded(static fn () => $db->setQuery('DELETE FROM ' . $db->quoteName($table) . ' WHERE id_item = ' . (int) $itemId)->execute());
    }

    foreach (array_unique($createdPrices) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE id = " . (int) $id)->execute());
    }

    foreach (array_unique($createdItems) as $id) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE item_id = " . (int) $id)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_categories` WHERE item_id = " . (int) $id)->execute());

        foreach (array_unique($createdNameTables) as $table) {
            $guarded(static fn () => $db->setQuery('DELETE FROM ' . $db->quoteName($table) . ' WHERE id_item = ' . (int) $id)->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id = " . (int) $id)->execute());
    }

    $ownedCategories = array_values(array_unique(array_map('intval', $createdCategories)));

    if ($ownedCategories !== []) {
        $categoryList = implode(',', $ownedCategories);

        foreach (array_unique($createdCategoryNameTables) as $table) {
            $guarded(static fn () => $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_category IN ({$categoryList})")->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_categories` WHERE category_id IN ({$categoryList})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_categories` WHERE id IN ({$categoryList})")->execute());
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: the last
    // write of the sweep, before what it left is read.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    if ($carts !== []) {
        check('the suite left no cart behind',
            (int) $db->setQuery('SELECT COUNT(*) FROM `' . $p . 'alfa_cart` WHERE id IN (' . implode(',', array_map('intval', array_unique($carts))) . ')')->loadResult(), 0);
    }

    if ($ownedOrders !== []) {
        check('and no order behind',
            (int) $db->setQuery('SELECT COUNT(*) FROM `' . $p . 'alfa_orders` WHERE id IN (' . implode(',', $ownedOrders) . ')')->loadResult(), 0);
        check('nor an order line',
            (int) $db->setQuery('SELECT COUNT(*) FROM `' . $p . 'alfa_order_items` WHERE id_order IN (' . implode(',', $ownedOrders) . ')')->loadResult(), 0);
    }

    if ($createdItems !== []) {
        $itemList = implode(',', array_map('intval', array_unique($createdItems)));
        check('nor the fixture product',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE id IN ({$itemList})")->loadResult(), 0);
        check('nor its price row',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_prices` WHERE item_id IN ({$itemList})")->loadResult(), 0);
        check('nor its category link',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_categories` WHERE item_id IN ({$itemList})")->loadResult(), 0);
    }

    if ($ownedTaxes !== []) {
        check('nor a tax rule of its own',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_taxes` WHERE id IN (" . implode(',', $ownedTaxes) . ')')->loadResult(), 0);
        check('nor the scope row that bound it',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tax_categories` WHERE tax_id IN (" . implode(',', $ownedTaxes) . ')')->loadResult(), 0);
    }

    if ($ownedCategories !== []) {
        check('nor the category it scoped them to',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_categories` WHERE id IN (" . implode(',', $ownedCategories) . ')')->loadResult(), 0);
    }

    // The independent answer: every table this suite can write, counted the
    // same way before and after.
    check('and every table it wrote is back where it found it', $censusOf(), $census);
    check('no shop row changed: the tax rules and the shop\'s taxes set aside lived in this process only', ProcessSeam::untouched(), []);
    check('no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $ownedOrders), []);
    check('no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($teardown);

try {
    $item = (object) [
        'id_category_default' => $category,
        'sku' => $sku,
        'gtin' => $gtin,
        'mpn' => $mpn,
        'quantity_min' => 1,
        'quantity_step' => 1,
        'manage_stock' => 0,
        'weight' => 0.5,
        'is_virtual' => 0,
        'state' => 1,
        'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $itemId = (int) $item->id;
    $createdItems[] = $itemId;

    $link = (object) ['item_id' => $itemId, 'category_id' => $category];
    $db->insertObject('#__alfa_items_categories', $link);

    $price = (object) ['value' => 120, 'item_id' => $itemId, 'combination_id' => null, 'mode' => 'price',
        'currency_id' => $currencyId, 'usergroup_id' => 0, 'user_id' => 0, 'country_id' => 0,
        'state' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0];
    $db->insertObject('#__alfa_items_prices', $price, 'id');
    $createdPrices[] = (int) $price->id;

    // The name lives in the per-language tables, so the row goes into every one
    // of them and nothing here depends on which tag this request resolved to.
    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_items\\_%'")->loadColumn() as $table) {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            continue;
        }

        $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

        if (!\in_array('id_item', $columns, true) || !\in_array('name', $columns, true)) {
            continue;
        }

        // insertObject() takes its object by reference, so it needs a variable.
        $nameRow = (object) ['id_item' => $itemId, 'name' => 'Identifier Snapshot Fixture', 'alias' => 'identifier-snapshot-fixture'];
        $db->insertObject($table, $nameRow);
        $createdNameTables[] = $table;
    }

    check('3b. the fixture product is published', (int) $db->setQuery("SELECT state FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadResult(), 1);
    check('    carries the catalogue identifiers untouched',
        array_map('strlen', $db->setQuery("SELECT sku, gtin, mpn FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadRow() ?: []),
        [100, 14, 60]);
    check('    and a name a shopper could be shown', $createdNameTables !== [], true);

    // ── the cart ────────────────────────────────────────────────────────────
    $cartRow = (object) [
        'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
        'id_currency' => $currencyId, 'id_customer' => 0,
        'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
        'recognize_key' => bin2hex(random_bytes(32)),
    ];
    $db->insertObject('#__alfa_cart', $cartRow, 'id');
    $cartId = (int) $cartRow->id;
    $carts[] = $cartId;

    $line = (object) ['id_cart' => $cartId, 'id_item' => $itemId, 'id_combination' => null, 'quantity' => $quantity];
    $db->insertObject('#__alfa_cart_items', $line, 'id');

    $cart = CartInternals::open($cartId, CartSubject::ambient());
    $cart->computation->bindDeliveryPlace($deliveryPlace);
    $shipment = (int) (array_key_first($cart->computation->methods()->shipments()) ?? 0);
    $cart->rows->chooseShipment($shipment);
    $payment = (int) (array_key_first($cart->computation->methods()->payments()) ?? 0);

    check('4. the shop offers this cart a carrier', $shipment > 0, true);
    check('   and a payment method', $payment > 0, true);

    $lines = array_values((array) $cart->hydrator->current()->lines());
    check('   the cart holds exactly the fixture line', \count($lines), 1);
    check('   for the quantity the shopper put in it', (int) $lines[0]->quantity, $quantity);
    check('   and the catalogue identifiers reached it',
        [$lines[0]->data->sku ?? null, $lines[0]->data->gtin ?? null, $lines[0]->data->mpn ?? null], [$sku, $gtin, $mpn]);

    // What the cart says the sale comes to, before anything is written. The
    // reconciliation below is against these numbers, not against the fixture
    // price: a catalogue rule may price the line, and the cart is the authority
    // on what the shopper was quoted.
    $totals = $cart->computation->totals();
    $unit = $lines[0]->data->price->getPrice();
    $lineTotal = $lines[0]->data->price->getTotal();
    $shipping = $totals->shipmentTotal();
    $expected = $unit->multiply($quantity)->add($shipping);

    check('5. the line total is the unit price times the quantity',
        $lineTotal->getMinorUnits(), $unit->multiply($quantity)->getMinorUnits());
    check('   nothing discounts this sale at order level', $cart->computation->rules()->total()->isZero(), true);
    check('   and nothing contributes to it', $totals->contributionsTotal()->isZero(), true);
    check('   so the quote is the line plus the carriage',
        $totals->grandTotal()->getMinorUnits(), $expected->getMinorUnits());
    check('   and the carriage is money', $shipping->isPositive(), true);

    // ── the placement ───────────────────────────────────────────────────────
    $app->getMessageQueue(true);

    $placement = new OrderPlacement(PlacementCart::named($cartId, CartSubject::ambient()), new User(0));
    $emitted = new Emitted();
    $db->setMonitor($emitted);

    try {
        $placed = $placement->place(new PlacementCommand(
            delivery: $details,
            paymentMethodId: $payment,
            shipmentMethodId: $shipment,
        ));
    } finally {
        $db->setMonitor(null);
    }

    if ($placed !== true) {
        echo '  DIAG failures: ', json_encode(array_map(static fn (array $f): string => (string) $f['code'], $placement->getOutcome()->failures())), "\n";
    }

    check('6. the placement succeeded', $placed, true);
    check('   and committed', $placement->getOutcome()->isCommitted(), true);
    check('   reporting COMMITTED', $placement->getOutcome()->state(), PlacementOutcome::COMMITTED);

    $orderId = (int) $placement->getCommittedOrderId();
    $orders[] = $orderId;

    check('   with a real order id', $orderId > 0, true);
    check('   the placement wrote its order line', \count(array_filter($emitted->seen, static fn (string $sql): bool => str_contains($sql, 'alfa_order_items') && stripos(ltrim($sql), 'INSERT') === 0)) > 0, true);
    check('   and no statement it ran names a stock snapshot', array_values(array_filter($emitted->seen, static fn (string $sql): bool => str_contains($sql, 'quantity_in_stock'))), []);
    check('   and the cart consumed', (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_cart` WHERE id = {$cartId}")->loadResult(), 0);

    // ── 7. the frozen row, byte for byte ────────────────────────────────────
    $frozen = $db->setQuery("SELECT sku, gtin, mpn FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadAssoc() ?: [];

    check('7. the order line froze the SKU byte for byte', $frozen['sku'] ?? null, $sku);
    check('   at its full length', \strlen((string) ($frozen['sku'] ?? '')), 100);
    check('   the GTIN byte for byte', $frozen['gtin'] ?? null, $gtin);
    check('   at its full length', \strlen((string) ($frozen['gtin'] ?? '')), 14);
    check('   with the check digit still valid',
        $checkDigit(substr((string) ($frozen['gtin'] ?? ''), 0, 13)), substr((string) ($frozen['gtin'] ?? ''), -1));
    check('   the MPN byte for byte', $frozen['mpn'] ?? null, $mpn);
    check('   at its full length', \strlen((string) ($frozen['mpn'] ?? '')), 60);

    // ── 8. and the money is untouched by any of it ──────────────────────────
    $frozenLine = $db->setQuery(
        "SELECT unit_price_tax_incl, total_price_tax_incl, quantity FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}",
    )->loadAssoc() ?: [];

    check('8. the line was sold at the quoted unit price',
        Money::of((float) ($frozenLine['unit_price_tax_incl'] ?? 0), $currency)->getMinorUnits(), $unit->getMinorUnits());
    check('   for the quantity the cart carried', (int) ($frozenLine['quantity'] ?? 0), $quantity);
    check('   totalling the quoted line total',
        Money::of((float) ($frozenLine['total_price_tax_incl'] ?? 0), $currency)->getMinorUnits(), $lineTotal->getMinorUnits());
    check('   the order total is the line plus the carriage, to the cent',
        Money::of(OrderTotalHelper::getOrderTotal($orderId)->getAmount(), $currency)->getMinorUnits(), $expected->getMinorUnits());
    check('   and the payment row asks for exactly that',
        Money::of((float) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId}")->loadResult(), $currency)->getMinorUnits(),
        $expected->getMinorUnits());

    // ── 9. a line added from the back office writes no stock snapshot either ─
    // The admin writer is OrderModel::saveOrderItem(), behind the order popup and the REST
    // line endpoints alike. Driven on this run's own order, so its rows go with the order.
    $linesBefore = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult();
    $orderModel  = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
    $lineData    = ['id' => 0, 'id_order' => $orderId, 'id_item' => $itemId, 'quantity' => 1];
    $emitted     = new Emitted();
    $db->setMonitor($emitted);

    try {
        $added = $orderModel->saveOrderItem($lineData);
    } finally {
        $db->setMonitor(null);
    }

    check('9. a line added from the back office is saved', [$added, (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult()], [true, $linesBefore + 1]);
    check('   and no statement that save ran names a stock snapshot', array_values(array_filter($emitted->seen, static fn (string $sql): bool => str_contains($sql, 'quantity_in_stock'))), []);

    // ══ THE TAX LABEL THE LINE FREEZES ══════════════════════════════════════
    // Same contract, a different column. The label is produced by the pricing
    // layer, handed to the writer unchanged, and stored whole: the order line's
    // column is text. The only place it may be cut is a plugin's own column of
    // the catalogue width that it no longer fits, and a cut has to be findable
    // afterwards.

    // ── 10. what the schema says ────────────────────────────────────────────
    // The catalogue's own tax name is a per-language column built at runtime,
    // not declared in the installer, so the width one catalogue name can reach
    // is read from the helper that builds it, not asserted from memory. The
    // rule states the width as a number, or names a constant of the helper
    // that holds it.
    $multilingual = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/MultilingualHelper.php');
    $columnRule = substr($multilingual, (int) strpos($multilingual, 'function columnTypeForField'));
    $catalogueWidth = 0;

    if (preg_match('/VARCHAR\((?:(\d+)|\'\s*\.\s*self::([A-Z_]+)\s*\.\s*")\) NOT NULL DEFAULT/i', $columnRule, $rule)) {
        $catalogueWidth = ($rule[1] ?? '') !== ''
            ? (int) $rule[1]
            : (preg_match('/\bconst\s+' . $rule[2] . '\s*=\s*(\d+)\s*;/', $multilingual, $named) ? (int) $named[1] : 0);
    }

    $taxNameType = $columnType('#__alfa_order_items', 'tax_name');
    $liveTaxName = strtolower((string) ($observer->setQuery(
        "SHOW COLUMNS FROM `{$p}alfa_order_items` LIKE 'tax_name'",
    )->loadAssoc()['Type'] ?? ''));

    check('10. a catalogue tax name is 255 characters wide', $catalogueWidth, 255);
    check('    and the installer declares the order line as text, which holds any label whole', $taxNameType, 'text');
    check('10b. the live column is exactly what the installer declares', $liveTaxName, $taxNameType);
    check('     which is text, not a varchar a combined name can outgrow', $liveTaxName, 'text');
    check('10c. the shared clamp, kept for a plugin column of the catalogue width, clamps at exactly that width',
        \defined(OrderCreator::class . '::TAX_NAME_MAX') ? OrderCreator::TAX_NAME_MAX : null, $catalogueWidth);

    // ── the tax fixtures ────────────────────────────────────────────────────
    // Each behavioural arm gets its own product, its own category and its own
    // rule bound to that category, so the label under test reaches exactly one
    // line and nothing else on the shop is priced differently while the suite
    // runs. The rule is "only this tax" at an ordering ahead of the shop's own,
    // which is what puts ITS name — and nothing else — on the line. A separate
    // product per arm is not tidiness: PriceDataLoader::loadBatch() memoises
    // per product set for the whole request, so an arm that reused a product
    // would be priced with the previous arm's rules.
    $label = static function (int $length): string {
        $seed = 'ΦόροςΔοκιμήςΕτικέταςΜόνεϋΑλφαΠροστιθέμενηςΑξίας';

        return mb_substr(str_repeat($seed, (int) ceil($length / mb_strlen($seed)) + 1), 0, $length);
    };

    $makeTaxedItem = static function (string ...$taxNames) use (
        $db, $p, $category, $currencyId, $taxNameTables,
        &$createdItems, &$createdPrices, &$createdNameTables,
        &$createdCategories, &$createdCategoryNameTables, &$createdTaxes
    ): array {
        $stamp = gmdate('Y-m-d H:i:s');

        // Unpublished: the scope category exists to bind a rule to, and must
        // not appear anywhere a shopper looks while it does.
        $scopeRow = (object) ['parent_id' => 0, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}',
            'state' => 0, 'modified' => $stamp, 'ordering' => 0];
        $db->insertObject('#__alfa_categories', $scopeRow, 'id');
        $scope = (int) $scopeRow->id;
        $createdCategories[] = $scope;

        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_categories\\_%'")->loadColumn() as $table) {
            if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (!\in_array('id_category', $columns, true) || !\in_array('name', $columns, true)) {
                continue;
            }

            $scopeName = (object) ['id_category' => $scope, 'name' => 'Tax label fixture ' . $scope,
                'alias' => 'tax-label-fixture-' . $scope];
            $db->insertObject($table, $scopeName);
            $createdCategoryNameTables[] = $table;
        }

        $item = (object) ['id_category_default' => $category, 'sku' => 'ALFA-TAXLABEL-' . $scope,
            'quantity_min' => 1, 'quantity_step' => 1,
            'manage_stock' => 0, 'weight' => 0.5, 'is_virtual' => 0, 'state' => 1, 'modified' => $stamp];
        $db->insertObject('#__alfa_items', $item, 'id');
        $id = (int) $item->id;
        $createdItems[] = $id;

        // Two categories: the carrier-served one the shop already sells from,
        // and the suite's own, which is what the fixture rule is scoped to.
        // insertObject() takes its object by reference, so each one needs a variable.
        $servedLink = (object) ['item_id' => $id, 'category_id' => $category];
        $db->insertObject('#__alfa_items_categories', $servedLink);
        $scopeLink = (object) ['item_id' => $id, 'category_id' => $scope];
        $db->insertObject('#__alfa_items_categories', $scopeLink);

        $price = (object) ['value' => 120, 'item_id' => $id, 'combination_id' => null, 'mode' => 'price',
            'currency_id' => $currencyId, 'usergroup_id' => 0, 'user_id' => 0, 'country_id' => 0,
            'state' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0];
        $db->insertObject('#__alfa_items_prices', $price, 'id');
        $createdPrices[] = (int) $price->id;

        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_items\\_%'")->loadColumn() as $table) {
            if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (!\in_array('id_item', $columns, true) || !\in_array('name', $columns, true)) {
                continue;
            }

            $itemName = (object) ['id_item' => $id, 'name' => 'Tax label fixture ' . $scope,
                'alias' => 'tax-label-fixture-item-' . $scope];
            $db->insertObject($table, $itemName);
            $createdNameTables[] = $table;
        }

        // A non-zero rate: a rule worth nothing is skipped before its name is
        // ever read (PriceComputationEngine::processTaxes()). Ahead of every
        // rule the shop has: a shop's rule may carry any ordering, a negative
        // one too, and of two "only this tax" rules the first applies alone, so
        // the fixture takes the orderings below the lowest there is. One name
        // is one rule that says "only this tax"; several are rules that
        // combine, in the order given, which the shop quotes as one label of
        // their names joined. Each is a row of this process's copies.
        $count = \count($taxNames);
        $lowest = (int) $db->setQuery("SELECT COALESCE(MIN(ordering), 0) FROM `{$p}alfa_taxes`")->loadResult();
        $first = min($lowest - $count, -$count);
        $taxIds = [];

        foreach (array_values($taxNames) as $position => $taxName) {
            $taxId = ProcessSeam::insert('alfa_taxes', ['value' => 7, 'behavior' => $count === 1 ? 0 : 1, 'state' => 1,
                'created_by' => 0, 'modified' => $stamp, 'modified_by' => 0, 'ordering' => $first + $position]);
            $createdTaxes[] = $taxId;
            $taxIds[] = $taxId;

            foreach ($taxNameTables as $table) {
                ProcessSeam::link($table, ['id_tax' => $taxId, 'name' => $taxName]);
            }

            ProcessSeam::link('alfa_tax_categories', ['tax_id' => $taxId, 'category_id' => $scope]);
        }

        return ['item' => $id, 'taxes' => $taxIds, 'category' => $scope];
    };

    // One sale, driven the way a shopper drives it, reporting both what the
    // cart quoted and what the placement did with it.
    $sell = static function (int $sellable) use ($db, $p, $currencyId, $deliveryPlace, $details, $app, &$carts, &$orders): array {
        $cartRow = (object) [
            'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => $currencyId, 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $cartRow, 'id');
        $cartId = (int) $cartRow->id;
        $carts[] = $cartId;

        $cartLine = (object) ['id_cart' => $cartId, 'id_item' => $sellable, 'id_combination' => null, 'quantity' => 1];
        $db->insertObject('#__alfa_cart_items', $cartLine, 'id');

        $cart = CartInternals::open($cartId, CartSubject::ambient());
        $cart->computation->bindDeliveryPlace($deliveryPlace);
        $shipment = (int) (array_key_first($cart->computation->methods()->shipments()) ?? 0);
        $cart->rows->chooseShipment($shipment);
        $payment = (int) (array_key_first($cart->computation->methods()->payments()) ?? 0);

        // THE QUOTE IS THE ORACLE. What the row must contain is what the cart
        // said before anything was written — read off the PriceResult, which is
        // produced by the pricing layer and not by the column or the clamp.
        $lines = array_values((array) $cart->hydrator->current()->lines());
        $applied = $lines === [] ? [] : $lines[0]->data->price->getTaxes()->getApplied();
        $unit = $lines === [] ? null : $lines[0]->data->price->getPrice();
        $expected = $unit?->add($cart->computation->totals()->shipmentTotal());

        $app->getMessageQueue(true);

        $placement = new OrderPlacement(PlacementCart::named($cartId, CartSubject::ambient()), new User(0));
        $placed = $placement->place(new PlacementCommand(
            delivery: $details,
            paymentMethodId: $payment,
            shipmentMethodId: $shipment,
        ));
        $placedOrder = $placed === true ? (int) $placement->getCommittedOrderId() : 0;

        if ($placedOrder > 0) {
            $orders[] = $placedOrder;
        }

        if ($placed !== true) {
            echo '  DIAG failures: ', json_encode(array_map(static fn (array $f): string => (string) $f['code'], $placement->getOutcome()->failures())), "\n";
        }

        return [
            'quoted' => $applied === [] ? '' : (string) ($applied[0]->name ?? ''),
            'placed' => $placed,
            'committed' => $placement->getOutcome()->isCommitted(),
            'order' => $placedOrder,
            'unit' => $unit,
            'expected' => $expected,
        ];
    };

    // WHAT THE LOG WAS TOLD. A clamp that is not written down is a snapshot
    // silently rewritten, so the warning is read back rather than assumed.
    $logged = [];
    Log::addLogger(
        ['logger' => 'callback', 'callback' => static function ($entry) use (&$logged): void { $logged[] = $entry; }],
        Log::ALL,
        ['com_alfa.orders'],
    );

    $clampWarnings = static function () use (&$logged): array {
        return array_values(array_map(
            static fn ($entry): string => (string) $entry->message,
            array_filter(
                $logged,
                static fn ($entry): bool => (int) $entry->priority === Log::WARNING
                    && str_contains((string) $entry->message, 'order_items.tax_name'),
            ),
        ));
    };

    $frozenLabel = static fn (int $forOrder): ?string => $forOrder > 0
        ? (string) $db->setQuery("SELECT tax_name FROM `{$p}alfa_order_items` WHERE id_order = {$forOrder} ORDER BY id ASC", 0, 1)->loadResult()
        : null;

    // ── 11. a name the old column could not hold, through real checkout ──────
    // 24 characters, ending in a space on purpose: a snapshot is stored as the
    // shop produced it, and a writer that trims or normalises it is red here.
    $longLabel = $label(23) . ' ';

    check('11. the fixture names a tax longer than the old column held', mb_strlen($longLabel), 24);
    check('    ending in a space, which a snapshot keeps', str_ends_with($longLabel, ' '), true);

    $logged = [];
    $normal = $makeTaxedItem($longLabel);
    $soldNormal = $sell($normal['item']);

    check('11b. the shop quotes the fixture rule by name', $soldNormal['quoted'], $longLabel);
    check('11c. the checkout completed', $soldNormal['placed'], true);
    check('     and committed', $soldNormal['committed'], true);
    check('11d. the order line froze the label byte for byte', $frozenLabel($soldNormal['order']), $longLabel);
    check('     at its full length',
        $soldNormal['order'] > 0 ? mb_strlen((string) $frozenLabel($soldNormal['order'])) : null, 24);
    check('11e. and nothing was written to the log about clamping', $clampWarnings(), []);
    check('11f. the line was sold at the quoted unit price',
        $soldNormal['order'] > 0
            ? Money::of((float) $db->setQuery("SELECT unit_price_tax_incl FROM `{$p}alfa_order_items` WHERE id_order = {$soldNormal['order']} ORDER BY id ASC", 0, 1)->loadResult(), $currency)->getMinorUnits()
            : null,
        $soldNormal['unit']?->getMinorUnits());
    check('     and the order total is still the line plus the carriage',
        $soldNormal['order'] > 0 ? Money::of(OrderTotalHelper::getOrderTotal($soldNormal['order'])->getAmount(), $currency)->getMinorUnits() : null,
        $soldNormal['expected']?->getMinorUnits());

    // ── 12. the boundary: a label exactly as wide as the column ──────────────
    $boundaryLabel = $label($catalogueWidth);

    check('12. the fixture names a tax in exactly the catalogue width', mb_strlen($boundaryLabel), $catalogueWidth);

    $logged = [];
    $boundary = $makeTaxedItem($boundaryLabel);
    $soldBoundary = $sell($boundary['item']);

    check('12b. the shop quotes all of it', $soldBoundary['quoted'], $boundaryLabel);
    check('12c. the checkout completed', $soldBoundary['placed'], true);
    check('     and committed', $soldBoundary['committed'], true);
    check('12d. the order line stored the whole label', $frozenLabel($soldBoundary['order']), $boundaryLabel);
    check('     at exactly the column width',
        $soldBoundary['order'] > 0 ? mb_strlen((string) $frozenLabel($soldBoundary['order'])) : null, $catalogueWidth);
    check('12e. and the boundary is not a clamp', $clampWarnings(), []);

    // ── 13. past the boundary, through real checkout ─────────────────────────
    // The only producer of a label longer than one catalogue name is the
    // combined join in PriceComputationEngine::processTaxes(), and it never
    // runs while a rule that applies says "only this tax": that rule returns
    // on its own. So the shop's own taxes stand aside in this process's copy
    // of the tax table, and two combining rules of the run, 200 characters
    // each, are the only ones the cart meets.
    $shopTaxes = array_values(array_diff(
        array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_taxes` WHERE state = 1")->loadColumn() ?: []),
        array_map('intval', $createdTaxes),
    ));

    if ($shopTaxes !== []) {
        ProcessSeam::update('alfa_taxes', ['state' => 0], ['id' => $shopTaxes]);
    }

    // Measured rather than assumed: a rule that reaches every product and says
    // "only this tax" would still pre-empt the join. A rule only does so if it
    // really reaches every product, so the query carries ALL FIVE scope
    // dimensions PriceDataLoader::fetchTaxes() applies: category, manufacturer,
    // place, usergroup and user.
    $onlyThisTax = array_map('intval', $db->setQuery(
        "SELECT DISTINCT t.id FROM `{$p}alfa_taxes` t
           LEFT JOIN `{$p}alfa_tax_categories` tc ON tc.tax_id = t.id
           LEFT JOIN `{$p}alfa_tax_manufacturers` tm ON tm.tax_id = t.id
           LEFT JOIN `{$p}alfa_tax_places` tp ON tp.tax_id = t.id
           LEFT JOIN `{$p}alfa_tax_usergroups` tu ON tu.tax_id = t.id
           LEFT JOIN `{$p}alfa_tax_users` tgu ON tgu.tax_id = t.id
          WHERE t.state = 1 AND t.behavior = 0 AND t.value <> 0
            AND (tc.tax_id IS NULL OR tc.category_id = 0)
            AND (tm.tax_id IS NULL OR tm.manufacturer_id = 0)
            AND (tp.tax_id IS NULL OR tp.place_id = 0)
            AND (tu.tax_id IS NULL OR tu.usergroup_id = 0)
            AND (tgu.tax_id IS NULL OR tgu.user_id = 0)
            AND (t.publish_up IS NULL OR t.publish_up <= UTC_TIMESTAMP())
            AND (t.publish_down IS NULL OR t.publish_down >= UTC_TIMESTAMP())",
    )->loadColumn() ?: []);

    check('13. with the shop\'s taxes stood aside in this process, no rule says "only this tax" over every product', $onlyThisTax, []);

    $wideA = $label(200);
    $wideB = implode('', array_reverse(mb_str_split($label(200))));
    $wideLabel = $wideA . ' + ' . $wideB;

    $logged = [];
    $wide = $makeTaxedItem($wideA, $wideB);
    $soldWide = $sell($wide['item']);

    if ($shopTaxes !== []) {
        ProcessSeam::update('alfa_taxes', ['state' => 1], ['id' => $shopTaxes]);
    }

    check('13b. the shop quotes the two combining rules as one label, joined in their order', $soldWide['quoted'], $wideLabel);
    check('     wider than one catalogue name can be', mb_strlen($soldWide['quoted']) > $catalogueWidth, true);
    check('13c. the checkout completed', $soldWide['placed'], true);
    check('     and committed', $soldWide['committed'], true);
    check('13d. the order line froze the joined label byte for byte', $frozenLabel($soldWide['order']), $wideLabel);
    check('     all 403 characters of it',
        $soldWide['order'] > 0 ? mb_strlen((string) $frozenLabel($soldWide['order'])) : null, 403);
    check('13e. and nothing was written to the log about clamping', $clampWarnings(), []);
    check('13f. the line was sold at the quoted unit price',
        $soldWide['order'] > 0
            ? Money::of((float) $db->setQuery("SELECT unit_price_tax_incl FROM `{$p}alfa_order_items` WHERE id_order = {$soldWide['order']} ORDER BY id ASC", 0, 1)->loadResult(), $currency)->getMinorUnits()
            : null,
        $soldWide['unit']?->getMinorUnits());
    check('     and the order total is still the line plus the carriage',
        $soldWide['order'] > 0 ? Money::of(OrderTotalHelper::getOrderTotal($soldWide['order'])->getAmount(), $currency)->getMinorUnits() : null,
        $soldWide['expected']?->getMinorUnits());

    // ── 14. the writer checkout uses, driven directly ───────────────────────
    // OrderCreator::insertLine() is the line writer behind checkout, renewals
    // and the admin shell alike. Driven through the public create(), with a
    // label longer than any catalogue name, it is the proof that a label never
    // costs the sale and is stored whole.
    $quiet = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();

    check('14. a quiet status exists to write a direct order into', $quiet > 0, true);

    $overLabel = $label(403);
    $direct = static fn (string $taxName): array => ['order' => 0, 'error' => 'no quiet status'];

    if ($quiet > 0) {
        $address = (object) ['id_user' => 0, 'name' => 'Tax Label Snapshot', 'email' => 'tax-label-snapshot@example.test'];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $createdAddresses[] = (int) $address->id;

        $direct = static function (string $taxName) use ($quiet, $itemId, $address, &$orders): array {
            try {
                $created = OrderCreator::create(draft: [
                    'id_user' => 0,
                    'customer_name' => 'Tax Label Snapshot',
                    'customer_email' => (string) $address->email,
                    'id_order_status' => $quiet,
                    'id_address_delivery' => (int) $address->id,
                    'id_address_invoice' => (int) $address->id,
                    'source' => 'admin',
                    'created_by' => 0,
                    'actor_name' => 'Identifier snapshot suite',
                    'deduct_stock' => false,
                    'lines' => [[
                        'id_item' => $itemId,
                        'quantity' => 1,
                        'total_price_tax_excl' => 10.0,
                        'total_price_tax_incl' => 12.4,
                        'tax_rate' => 24.0,
                        'tax_name' => $taxName,
                    ]],
                ]);

                $orders[] = (int) $created->orderId;

                return ['order' => (int) $created->orderId, 'error' => ''];
            } catch (\Throwable $refused) {
                return ['order' => 0, 'error' => $refused->getMessage()];
            }
        };
    }

    $logged = [];
    $whole = $direct($boundaryLabel);

    check('14a. a label at the column width is written whole',
        $whole['order'] > 0 ? $frozenLabel($whole['order']) : $whole['error'], $boundaryLabel);
    check('     with nothing logged about clamping', $clampWarnings(), []);

    $logged = [];
    $over = $direct($overLabel);
    $overStored = $over['order'] > 0 ? (string) $frozenLabel($over['order']) : null;

    check('14b. a 403-character label still produces an order',
        $over['order'] > 0 ?: $over['error'], true);
    check('14c. stored whole, all 403 characters', $overStored === null ? null : mb_strlen($overStored), 403);
    check('     byte for byte', $overStored, $overLabel);
    check('     as valid UTF-8', $overStored === null ? null : mb_check_encoding($overStored, 'UTF-8'), true);
    check('14d. and nothing was cut, so nothing was logged about clamping', $clampWarnings(), []);

    // ── 15. the clamp itself, both directions ───────────────────────────────
    // The shared helper a plugin calls for its own copy of the name in a column
    // of the catalogue width (the Subscriptions plugin does); core's writers
    // store the name whole and no longer call it. Read directly, because "it
    // did not cut what fits" is as much of the contract as "it cut what does
    // not".
    $hasClamp = method_exists(OrderCreator::class, 'clampTaxName');

    check('15. the writers share one clamp', $hasClamp, true);

    $clamp = static fn (string $name): string => $hasClamp
        ? OrderCreator::clampTaxName(name: $name, context: 'identifier snapshot suite')
        : '';

    $logged = [];

    check('15a. a label that fits comes back untouched, trailing space and all', $clamp($longLabel), $longLabel);
    check('     and nothing is logged', $clampWarnings(), []);

    $logged = [];

    check('15b. the exact width is not a cut', $clamp($boundaryLabel), $boundaryLabel);
    check('     and is not logged either', $clampWarnings(), []);

    $logged = [];
    $cut = $clamp($overLabel);

    check('15c. a label that cannot fit comes back at exactly the column width', mb_strlen($cut), $catalogueWidth);
    check('     cut on characters, not on bytes', $cut, mb_substr($overLabel, 0, $catalogueWidth));
    check('     leaving valid UTF-8', $cut !== '' && mb_check_encoding($cut, 'UTF-8'), true);
    check('15d. and the cut was logged once, as a warning', \count($clampWarnings()), 1);
    check('     naming the length that did not fit',
        (bool) preg_match('/\b403\b/', implode(' ', $clampWarnings())), true);
    check('     naming where it happened',
        str_contains(implode(' ', $clampWarnings()), 'identifier snapshot suite'), true);

    // ── 16. the back-office and REST writer ─────────────────────────────────
    // OrderModel::saveOrderItem() prices the line itself, so the label it
    // freezes is the shop's own quote for the product — not a value this suite
    // handed it.
    $logged = [];
    $adminLine = ['id' => 0, 'id_order' => $orderId, 'id_item' => $boundary['item'], 'quantity' => 1];
    $adminSaved = $orderModel->saveOrderItem($adminLine);
    $adminStored = (int) ($adminLine['id'] ?? 0) > 0
        ? (string) $db->setQuery("SELECT tax_name FROM `{$p}alfa_order_items` WHERE id = " . (int) $adminLine['id'])->loadResult()
        : null;

    check('16. a line added from the back office freezes the whole label', [$adminSaved, $adminStored], [true, $boundaryLabel]);
    check('    with nothing clamped on the way', $clampWarnings(), []);
    // The back-office writer stores the quote whole into the text column, as
    // checkout does: nothing on its path may cut it.
    check('16b. the back-office writer stores the label whole, never through the clamp',
        str_contains(SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php'), 'clampTaxName('), false);
    check('16c. and the REST line endpoints are that same writer',
        substr_count(SourceFile::code(JPATH_SITE . '/api/components/com_alfa/src/Controller/OrderopsController.php'), "runOrderWrite('saveOrderItem'"), 2);

    // ── 17. the clamp stays at the column, not at the quote ─────────────────
    // Clamping where the label is produced would cut it for every consumer of
    // the PriceResult, not only for the column that cannot hold it.
    check('17. the quote is handed to the writers as the shop produced it', [
        str_contains(SourceFile::code(JPATH_SITE . '/components/com_alfa/src/Service/Checkout/OrderPlacement.php'), 'clampTaxName'),
        str_contains(SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Helper/OrderHelper.php'), 'clampTaxName'),
    ], [false, false]);
} catch (\Throwable $unexpected) {
    $fail++;
    echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
        "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
} finally {
    // Everything this run wrote goes back out here; the shutdown copy is the
    // safety net for a death that never reaches this point.
    $teardown();
}

echo "\nidentifier snapshot: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

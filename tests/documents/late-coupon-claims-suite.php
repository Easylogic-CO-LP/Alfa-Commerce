<?php

/**
 * A COUPON ADDED TO AN ORDER AFTER A PARTIAL INVOICE: WHAT THE INVOICES STILL CLAIM OF IT, AND WHAT NONE CAN.
 *
 * A coupon added to a placed order (OrderCoupons::add()) is frozen as its shares of the order lines, a line already
 * invoiced included. A sales document claims such a rule by its lines' shares for the quantities it invoices
 * (OrderChargeLines::shareClaims()), so the share of what was invoiced before the coupon is claimed by no sales
 * document: the correction flow gives it back with a credit note. The document screen names it from the moment the
 * coupon is added (OrderChargeLines::unclaimableDiscounts(), read by the document charges field and by the automatic
 * issue's notice), never only once the last invoice is out, and an invoice never claims it.
 *
 *   [LC1] the partial invoice of the book is issued and states no discount (no coupon yet).
 *   [LC2] the coupon is added after it: applied, frozen as two shares (the book's and the lamp's) that add up to the
 *         rule, held as shares.
 *   [LC3] ★ the book's share is named unclaimable at once, and nothing else of the rule.
 *   [LC4] ★ the lamp's invoice (the last goods) claims the lamp's share alone, at the lamp's rate.
 *   [LC5] ★ after it the book's share is still named, and it is all the rule has left.
 *   [LC6] ★ a coupon on the order before any invoice: nothing unclaimable at any point; the two invoices claim the two
 *         shares and the rule is claimed whole.
 *   [LC7] ★ a line invoiced in part before the coupon: the share of the quantity invoiced (the share times the
 *         quantity over the line's, rounded once) is named; the next invoice claims the rest of the line's share and the
 *         other line's share, and the part named stays named.
 *   [T1] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under
 *        the shop's prefix, no table was made there, and the media folders and the download store hold the files they
 *        held; no statement of the run named a table outside its prefix (IsolatedRun::refused()); the run's status,
 *        this process's copy of the status tables, changed no row outside it (ProcessSeam::untouched()).
 *
 * SEEDED, and why. Two products of the run's own (unpublished, no stock), orders placed by OrderCreator with their
 * prices given (a book 10.00 at 6%, a lamp 50.00 at 24%), invoice series of the run's own, and a coupon of the run's
 * own: 10% off the order, no conditions, open to everyone, taking lines whose price was given by hand. The coupon is
 * added through OrderCoupons::add(), as the order screen adds it; the expected figures are the frozen shares as read
 * from the order, and the suite's own arithmetic in minor units on them, never a figure the code under test hands
 * back. The orders stand in a quiet status of the run's own, in this process's copies of the status tables (harness
 * OwnStatuses), and the run acts as a Super User of its own (OwnShop).
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows, the accounts, the addresses and the orders empty; Joomla's other tables empty.
 * A statement that names a table outside the run's prefix is refused and counted. Every row the suite seeds is the
 * run's own, written to the run's tables; the run's drop takes them, the one end there is.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/documents/late-coupon-claims-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or define('_JEXEC', 1);
\defined('JPATH_BASE') or define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderChargeLines;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCoupons;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Site\Service\CartRules\CouponOutcome;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: every table an order reaches under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows, the rest empty;
// Joomla's other tables empty. The configuration names the run's prefix from here.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zlatecoupon', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;

/** One assertion, compared strictly; true when it held. */
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): bool {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return true;
    }

    $fail++;
    echo "  FAIL {$label}\n       got:  " . var_export($got, true) . "\n       want: " . var_export($want, true) . "\n";

    return false;
};

/** @param string $title The section about to run. */
function lcc_section(string $title): void
{
    echo "\n{$title}\n";
}

echo "A coupon added after a partial invoice: what the invoices still claim of it, and what none can\n", str_repeat('=', 78), "\n";

// A connection of its own, by the configuration's prefix, the run's: what another request can see is what is committed.
$oracle = BackgroundTables::second();
$op = $oracle->getPrefix();
$run = bin2hex(random_bytes(4));
$tag = 'LCC' . strtoupper($run);

$existing = array_map('strval', $oracle->setQuery('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->loadColumn() ?: []);

/** The language tables of a base table that hold its name, by the key column they name the record with. */
$nameTables = static function (string $base, string $key) use ($existing, $oracle, $op): array {
    return array_values(array_filter($existing, static function (string $table) use ($oracle, $op, $base, $key): bool {
        if (!preg_match('/^' . preg_quote($op . $base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            return false;
        }

        $columns = $oracle->setQuery('SHOW COLUMNS FROM `' . $table . '`')->loadColumn() ?: [];

        return \in_array($key, $columns, true) && \in_array('name', $columns, true);
    }));
};
$itemNameTables = $nameTables('alfa_items', 'id_item');
$ruleNameTables = $nameTables('alfa_cart_rules', 'id_cart_rule');

// The census: every table of the shop's and its files, on the oracle's connection, by the shop's own prefix
// (harness BackgroundTables).
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$openingCensus = $census();
$seriesCode = 'LCCI' . strtoupper($run);
$code = 'LATE' . strtoupper($run);

// The oracle's arithmetic: whole minor units, rounded half away from zero.
$half = static fn (int $numerator, int $denominator): int => intdiv(2 * $numerator + $denominator, 2 * $denominator);

// [0] preconditions
lcc_section('[0] preconditions');

// The run acts as a Super User of its own (harness OwnShop), and places its orders in a quiet status of its own
// (harness OwnStatuses, in this process's copies of the status tables), never the shop's.
$superUserId = OwnShop::superUser($db, 'late-coupon-claims');
$quietStatus = OwnStatuses::make($db, 'late-coupon-claims quiet');
$currency = Currency::getDefault();

$ready = $check('[0a] the run can judge: com_alfa issues, a Super User, a quiet status, a two-place currency, the rule shares table',
    [
        DocumentHelper::isIssuerEnabled(),
        $superUserId > 0,
        $quietStatus > 0,
        $currency->getDecimalPlaces(),
        \in_array($op . 'alfa_order_item_cart_rule', $existing, true),
    ],
    [true, true, true, 2, true]);

if (!$ready) {
    exit(1);
}

$app->loadIdentity(new User($superUserId));
$minor = static fn (mixed $amount): int => Money::of((string) $amount, $currency)->getMinorUnits();

$makeItem = static function (string $sku) use ($db, $itemNameTables): int {
    $item = (object) [
        'id_category_default' => 0, 'sku' => $sku, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0.5, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');

    foreach ($itemNameTables as $table) {
        $row = (object) ['id_item' => (int) $item->id, 'name' => 'Late coupon claims ' . $sku, 'alias' => 'late-coupon-claims-' . (int) $item->id];
        $db->insertObject($table, $row);
    }

    return (int) $item->id;
};

$bookItem = $makeItem($tag . '-BOOK');
$lampItem = $makeItem($tag . '-LAMP');

$series = (object) [
    'doc_type' => DocumentHelper::TYPE_INVOICE, 'code' => $seriesCode, 'title' => 'late coupon claims fixture ' . $run, 'prefix' => $seriesCode . '-',
    'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'current_year' => null, 'is_default' => 0, 'state' => 1,
    'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
];
$db->insertObject('#__alfa_document_series', $series, 'id');
$salesSeries = (int) $series->id;

// The run's coupon: 10% off the order, open to everyone, combining with every class, taking lines whose price was given.
$now = gmdate('Y-m-d H:i:s');
$rule = (object) [
    'code' => $code, 'discount_class' => 'order', 'action' => 'percent', 'action_value' => '10.00000000', 'overridden_lines' => 'allow',
    'combines_product' => 1, 'combines_order' => 1, 'combines_shipping' => 1, 'state' => 1, 'created' => $now, 'modified' => $now,
];
$db->insertObject('#__alfa_cart_rules', $rule, 'id');

foreach ($ruleNameTables as $table) {
    $named = (object) ['id_cart_rule' => (int) $rule->id, 'name' => 'Late coupon claims ' . $tag];
    $db->insertObject($table, $named);
}

$line = static fn (int $itemId, int $quantity, string $totalExcl, string $totalIncl, float $rate): array => [
    'id_item' => $itemId, 'quantity' => $quantity, 'name' => json_encode(['en_gb' => 'Late coupon claims line'], JSON_UNESCAPED_UNICODE),
    'sku' => 'LCC-' . $itemId,
    'total_price_tax_excl' => $totalExcl, 'total_price_tax_incl' => $totalIncl, 'tax_rate' => $rate, 'tax_name' => 'VAT ' . $rate . '% ' . 'LCC',
    'discount_amount_tax_excl' => '0', 'discount_amount_tax_incl' => '0',
];
$bookLine = $line($bookItem, 1, '10.00', '10.60', 6.0);
$lampLine = $line($lampItem, 1, '50.00', '62.00', 24.0);
$twoBooks = $line($bookItem, 2, '20.00', '21.20', 6.0);

$makeOrder = static function (string $who, array $lines) use ($db, $quietStatus, $tag): int {
    $address = (object) ['id_user' => 0, 'name' => 'Late Coupon Claims ' . $who . ' ' . $tag, 'email' => 'late.coupon.claims.' . strtolower($who) . '@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');

    $created = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => (string) $address->name, 'customer_email' => (string) $address->email, 'customer_is_guest' => 1,
        'id_order_status' => $quietStatus, 'id_address_delivery' => (int) $address->id, 'id_address_invoice' => (int) $address->id,
        'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Late coupon claims suite', 'id_currency' => 0, 'lines' => $lines,
    ]);

    return (int) $created->orderId;
};

/** The order's lines in their order: [book line id, lamp line id]. */
$lineIds = static fn (int $orderId): array => array_map('intval', $oracle->setQuery("SELECT id FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadColumn() ?: []);

/** The order screen's draft item lines (OrderItemLines::buildSalesLines()) of the order's lines, each for the quantity given. */
$itemLinesOf = static fn (int $orderId, array $quantities): array => OrderItemLines::buildSalesLines(
    orderId: $orderId,
    docType: DocumentHelper::TYPE_INVOICE,
    picks: array_map(static fn (int $quantity): array => ['selected' => 1, 'quantity' => $quantity], $quantities),
    language: DocumentHelper::defaultLanguageTag(),
);

/** A sales invoice of the given item lines with the charges the sales builder adds; its id, or why it was refused. */
$invoice = static function (int $orderId, array $items, bool $final) use ($salesSeries, $tag): array {
    try {
        $lines = array_merge($items, OrderChargeLines::buildLines(orderId: $orderId, docType: DocumentHelper::TYPE_INVOICE, itemLines: $items, picks: null, finalForItems: $final));
        $document = DocumentIssuer::issue(['doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderId, 'id_series' => $salesSeries, 'buyer_name' => 'Late Coupon ' . $tag, 'lines' => $lines]);
        $id = (int) ($document->id ?? 0);

        if ($id > 0) {
        }

        return ['doc' => $id, 'error' => ''];
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => $e->getMessage()];
    }
};

/** A document's discount lines of a rule: [rate, gross] in minor units, gross negative. */
$discountLinesOf = static fn (int $documentId, int $ruleId): array => array_map(
    static fn (object $row): array => [number_format((float) $row->tax_rate, 3, '.', ''), (int) round((float) $row->total_tax_incl * 100)],
    $oracle->setQuery(
        "SELECT tax_rate, total_tax_incl FROM `{$op}alfa_document_items` WHERE id_document = {$documentId} AND line_type = "
        . $oracle->quote(DocumentHelper::LINE_ADJUSTMENT) . " AND id_source = {$ruleId} ORDER BY id",
    )->loadObjectList() ?: [],
);

/** The order's coupon as it was frozen: its row and its shares by order line, in minor units. */
$frozen = static function (int $orderId) use ($oracle, $op, $minor): array {
    $row = $oracle->setQuery("SELECT id_order_cart_rule, line_shares, value_tax_incl FROM `{$op}alfa_order_cart_rule` WHERE id_order = {$orderId} AND deleted = 0 ORDER BY id_order_cart_rule DESC", 0, 1)->loadObject();
    $shares = [];

    if ($row !== null) {
        foreach ($oracle->setQuery("SELECT id_order_item, value_tax_incl FROM `{$op}alfa_order_item_cart_rule` WHERE id_order_cart_rule = " . (int) $row->id_order_cart_rule . ' ORDER BY id_order_item')->loadObjectList() ?: [] as $share) {
            $shares[(int) $share->id_order_item] = $minor($share->value_tax_incl);
        }
    }

    return ['id' => (int) ($row->id_order_cart_rule ?? 0), 'held' => (int) ($row->line_shares ?? 0), 'total' => $row === null ? 0 : $minor($row->value_tax_incl), 'shares' => $shares];
};

/** What the document screen names as unclaimable, in minor units by the order's rule. */
$unclaimable = static fn (int $orderId): array => array_map(static fn (Money $amount): int => $amount->getMinorUnits(), OrderChargeLines::unclaimableDiscounts(orderId: $orderId));

/** What the rule has left to claim, in minor units. */
$leftOf = static function (int $orderId, int $ruleId) use ($minor): ?int {
    foreach (OrderChargeLines::remaining(orderId: $orderId)->rules as $entry) {
        if ((int) $entry->id === $ruleId) {
            return $minor($entry->remaining_incl);
        }
    }

    return null;
};

// [LC1] to [LC5]: the coupon added after the book's invoice
lcc_section('[LC1] to [LC5] a coupon added after the book was invoiced');

$orderL = $makeOrder('L', [$bookLine, $lampLine]);
[$bookL, $lampL] = $lineIds($orderL);
$invL1 = $invoice($orderL, $itemLinesOf($orderL, [$bookL => 1]), false);

$check('[LC1] the partial invoice of the book is issued and states no discount', [$invL1['error'], $invL1['doc'] > 0 ? (int) $oracle->setQuery(
    "SELECT COUNT(*) FROM `{$op}alfa_document_items` WHERE id_document = " . (int) $invL1['doc'] . ' AND line_type = ' . $oracle->quote(DocumentHelper::LINE_ADJUSTMENT),
)->loadResult() : null], ['', 0]);

$addedL = OrderCoupons::add(orderId: $orderL, code: $code);
$couponL = $frozen($orderL);
$bookShare = $couponL['shares'][$bookL] ?? 0;
$lampShare = $couponL['shares'][$lampL] ?? 0;

$check('[LC2] the coupon is added after it: applied, held as its two shares of the lines, which add up to the rule', [
    $addedL->outcome, $couponL['held'], array_keys($couponL['shares']), $bookShare > 0 && $lampShare > 0, $bookShare + $lampShare === $couponL['total'],
], [CouponOutcome::APPLIED, 1, [$bookL, $lampL], true, true]);

$check('[LC3] ★ the book\'s share (invoiced before the coupon) is named unclaimable at once, and nothing else of the rule',
    $unclaimable($orderL), [$couponL['id'] => $bookShare]);

$invL2 = $invoice($orderL, $itemLinesOf($orderL, [$lampL => 1]), true);

$check('[LC4] ★ the lamp\'s invoice (the last goods) claims the lamp\'s share alone, at the lamp\'s rate', [
    $invL2['error'], $invL2['doc'] > 0 ? $discountLinesOf($invL2['doc'], $couponL['id']) : null,
], ['', [['24.000', -$lampShare]]]);

$check('[LC5] ★ after it the book\'s share is still named, and it is all the rule has left', [
    $unclaimable($orderL), $leftOf($orderL, $couponL['id']),
], [[$couponL['id'] => $bookShare], $bookShare]);

// [LC6]: the coupon on the order before any invoice
lcc_section('[LC6] a coupon on the order before any invoice');

$orderC = $makeOrder('C', [$bookLine, $lampLine]);
[$bookC, $lampC] = $lineIds($orderC);
$addedC = OrderCoupons::add(orderId: $orderC, code: $code);
$couponC = $frozen($orderC);
$unclaimedAtFirst = $unclaimable($orderC);
$invC1 = $invoice($orderC, $itemLinesOf($orderC, [$bookC => 1]), false);
$unclaimedBetween = $unclaimable($orderC);
$invC2 = $invoice($orderC, $itemLinesOf($orderC, [$lampC => 1]), true);

$check('[LC6] ★ nothing unclaimable at any point; the book\'s invoice claims the book\'s share, the lamp\'s the lamp\'s, and the rule is claimed whole', [
    $addedC->outcome, $unclaimedAtFirst, $invC1['error'], $unclaimedBetween, $invC2['error'],
    $invC1['doc'] > 0 ? $discountLinesOf($invC1['doc'], $couponC['id']) : null,
    $invC2['doc'] > 0 ? $discountLinesOf($invC2['doc'], $couponC['id']) : null,
    $unclaimable($orderC), $leftOf($orderC, $couponC['id']),
], [
    CouponOutcome::APPLIED, [], '', [], '',
    [['6.000', -($couponC['shares'][$bookC] ?? 0)]],
    [['24.000', -($couponC['shares'][$lampC] ?? 0)]],
    [], 0,
]);

// [LC7]: a line invoiced in part before the coupon
lcc_section('[LC7] a line invoiced in part before the coupon');

$orderQ = $makeOrder('Q', [$twoBooks, $lampLine]);
[$booksQ, $lampQ] = $lineIds($orderQ);
$invQ1 = $invoice($orderQ, $itemLinesOf($orderQ, [$booksQ => 1]), false);
$addedQ = OrderCoupons::add(orderId: $orderQ, code: $code);
$couponQ = $frozen($orderQ);
$booksShare = $couponQ['shares'][$booksQ] ?? 0;
// The share of the one book invoiced before the coupon: the share times 1 over 2, rounded once.
$invoicedPart = $half($booksShare * 1, 2);
$namedBefore = $unclaimable($orderQ);
$invQ2 = $invoice($orderQ, $itemLinesOf($orderQ, [$booksQ => 1, $lampQ => 1]), true);

$check('[LC7] ★ the share of the book invoiced before is named; the next invoice claims the rest of the books\' share and the lamp\'s; the part named stays named', [
    $invQ1['error'], $addedQ->outcome, $namedBefore, $invQ2['error'],
    $invQ2['doc'] > 0 ? $discountLinesOf($invQ2['doc'], $couponQ['id']) : null,
    $unclaimable($orderQ),
], [
    '', CouponOutcome::APPLIED, [$couponQ['id'] => $invoicedPart], '',
    [['6.000', -($booksShare - $invoicedPart)], ['24.000', -($couponQ['shares'][$lampQ] ?? 0)]],
    [$couponQ['id'] => $invoicedPart],
]);

// [T]
lcc_section('[T] the shop');
$counted = BackgroundTables::judge(before: $openingCensus, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($openingCensus) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);
$check('[T1] the run\'s status, this process\'s copy of the status tables, changed no row of the run\'s own tables outside it', ProcessSeam::untouched(), []);

echo "\nlate coupon claims: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

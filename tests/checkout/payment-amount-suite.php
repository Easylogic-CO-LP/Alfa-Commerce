<?php

/**
 * What the shopper is actually asked to pay.
 *
 * THE DEFECT THIS PINS. Placement deletes the cart inside its transaction, on
 * purpose, so that no state exists where both a cart and its order are real.
 * discard() therefore left the helper holding an EMPTY cart — and the four
 * totals copied onto the order AFTER the commit were then read from that empty
 * cart. The merchandise was simply not in them.
 *
 * Measured before the fix, across nine scenarios with goods ranging from 35.34
 * to 247.38, the payment row asked for 7.00 EVERY TIME — the shipping cost. An
 * order with free shipping produced no payment row at all. Those totals are what
 * the payment plugins read to decide what to collect, and what PaymentLedger
 * prefers over recomputing from the database.
 *
 * THE ASSERTION THAT MATTERS is not "the payment row is non-zero". It is that
 * the amount equals the AUTHORITATIVE order amount — goods, plus shipping, minus
 * the discounts actually frozen onto the order — and never the total of a cart
 * that has stopped existing.
 *
 * Every row it creates is removed before it returns, and it asserts that.
 *
 * Run against a real install, as the site user:
 *
 *   ssh … 'cd <docroot> && su -s /bin/bash <user> -c "<php>"' < payment-amount-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Document\CreditCalculator;
use Alfa\Component\Alfa\Administrator\Service\Document\CreditInput;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentDraft;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Component\ComponentHelper;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCart;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCommand;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H3): this suite reaches the mailer (an order placed or
// its status changed tells the customer). Mail is off for this process.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
MailOff::engage();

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

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// 2026-10-05 (SUITE-HAZARD-2): this run's two pricing groups are written to this process's own copy
// of the usergroups table, never to the shop's (tests/harness/ProcessSeam.php).
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
ProcessSeam::engage($db, 'usergroups');

// The run's checkout is offered methods of its own only, in this process's copies of the method tables
// (tests/harness/OwnMethods.php): the Standard payment, a carrier that charges 5.00 for any cart to any place, offered
// first, and one that charges nothing. Every shop method is unpublished there and only there, so no arm depends on how
// the shop's methods are set up. They are made before the first cart is priced, as the published methods are read
// once per process.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
$carrierZone = static fn (string $cost): array => ['cost-per-place' => ['cost-per-place0' => ['costs' => ['costs0' => [
    'zip-start' => '0', 'zip-end' => '999999', 'weight-max' => '100000', 'width-max' => '100000', 'height-max' => '100000',
    'depth-max' => '100000', 'amount-start' => '0', 'amount-end' => '0', 'cost' => $cost,
]]]]];
[$ownPayment, $chargingCarrier] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => 'payment-amount payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => 'payment-amount carrier', 'params' => $carrierZone('5.00')],
);
$freeCarrier = OwnMethods::shipment(['type' => 'standard', 'name' => 'payment-amount free carrier', 'params' => $carrierZone('0'), 'ordering' => 1]);

$pass = 0;
$fail = 0;
$skip = 0;

function check(string $label, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got) . "\n    want " . json_encode($want) . "\n";
}

/**
 * A precondition this install does not offer. On the record and counted — a
 * missing fixture is never a pass.
 *
 * @param string $label The check that could not run.
 * @param string $why   What was missing.
 *
 * @return void
 */
function skipped(string $label, string $why): void
{
    global $skip;

    $skip++;
    echo "  SKIP {$label} — {$why}\n";
}

/** Money compares at the cent, never with ==. */
function cents(float $value): int
{
    return (int) round($value * 100);
}

echo "What the shopper is asked to pay\n", str_repeat('=', 70), "\n\n";

$currency = (int) Currency::getDefault()->getId();
// 2026-10-06 (owner ruling): a suite never sells a shop product, so the
// product is this run's own: plain, managing no stock, published for half
// an hour, priced for every visitor as the shop product it replaces was. The
// fixture helper removes it by its recorded ids on every exit path.
// It is filed under no category unless one is named. The helper's own category
// is unpublished, and a product whose only categories are unpublished is hidden
// (Options: Products of an unpublished category, Hidden by default): its cart
// line is unavailable and the checkout refuses the order. A product under no
// category is not asked, and a method that serves every category serves it as
// it served the helper's category, which no method lists.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
$fx = new InventoryFixtures(db: $db, token: 'PA' . bin2hex(random_bytes(5)));
$fxProduct = static function (InventoryFixtures $fx, float $price, int $virtual = 0, int $category = 0): int {
    $columns = [
        'state' => 1, 'manage_stock' => 0, 'is_virtual' => $virtual, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
        'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
        'id_category_default' => $category,
    ];

    $itemId = $fx->item(columns: $columns);
    $fx->price(itemId: $itemId, combinationId: null, value: $price);

    return $itemId;
};
$fxFirst = $fxProduct($fx, 30.0);
$fxSecond = $fxProduct($fx, 10.355);
$items = [$fxFirst, $fxSecond];

// Their public price index rows exist before the census below, as a shop
// product's do: the group-price arms re-sync the first one, and the teardown
// syncs it back.
foreach ($items as $fxIndexed) {
    (new \Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService())->syncItem($fxIndexed);
}
// Arm 5's coupon is the run's own, never one of the shop's: 5.00 off the order, tax included, with no condition, no
// minimum and no limit, so it comes off a cart of the run's own products above on every install. Its code carries the
// run token, so only a cart holding it gets it. The fixture helper removes it, its names and every row that hangs off
// it, by its id, with the products.
$couponCode = InventoryFixtures::MARKER . '-' . $fx->token() . '-ARM5';
FixtureIds::id('alfa_cart_rules', $fx->coupon(code: $couponCode, name: 'Payment amount coupon', value: 5.0));
// 2026-10-09 (final gate, Lane DEMO; main's finding C): the wallet member was the site's first unblocked
// user, a real account (the owner's), and every run moved its credit account's modified time. It is now a
// disposable user of this run, made once the teardown is registered (below).
$memberId = 0;

$counts = static function () use ($db, $p): array {
    $out = [];

    foreach (['alfa_orders', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments',
        'alfa_order_cart_rule', 'alfa_user_info', 'alfa_cart', 'alfa_cart_items', 'alfa_cart_coupons',
        'alfa_order_shipment_items', 'alfa_order_activity_log',
        'alfa_inventory_operations', 'alfa_notifications',
        'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions',
        // The gate's own census lists neither of these, so a leaked fixture
        // currency or credit note would be invisible to it. This suite creates
        // both, so this suite counts them.
        'alfa_currencies', 'alfa_documents',
        // Added 2026-10-01 (unit P-W4): [6c.16] issues real documents in two
        // numbering series of its own, so their lines, their VAT rows and the
        // series are counted too, and the stock obligations none of them may leave.
        'alfa_document_items', 'alfa_document_taxes', 'alfa_document_series', 'alfa_inventory_effect_outbox',
        'alfa_items_prices', 'alfa_items_price_index', 'users', 'user_usergroup_map', 'usergroups'] as $t) {
        $out[$t] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}{$t}`")->loadResult();
    }

    return $out;
};

$userInfoMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_user_info`")->loadResult();

$before = $counts();
// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$details = [
    'name' => 'Amount', 'epitheto' => 'Probe', 'email' => 'amount@example.test',
    'tilefono' => '+306900000000',
];

$created = [];

// ── teardown, registered before the first fixture is written ────────────────
// REGISTERED, NOT LEFT INLINE. PHP runs neither the rest of the script nor a
// `finally` on exit() or a fatal, and this suite's fixtures are price rows on a
// SHARED catalogue item — a run that dies mid-way leaves them priced for every
// visitor. Shutdown functions run on both paths, so it is registered here and
// called explicitly at the normal end, where the census still has to see a
// clean table. The flag makes the second call a no-op.
$teardownDone = false;

$teardown = static function () use ($since, &$db, &$p, &$created, &$creditAccountCreated, &$creditCustomer, &$creditRowsCreated, &$currenciesCreated, &$documentsCreated, &$usersCreated, &$sessionCreated, &$seriesCreated, &$waitingOrders, &$customerId, &$group, &$groupId, &$groupPrice, &$items, &$operatorGroup, &$operatorGroupId, &$operatorId, &$operatorPrice, &$userInfoMark, &$teardownDone): void {
    if ($teardownDone) {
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

    $fixturePrices = array_values(array_filter([(int) ($groupPrice->id ?? 0), (int) ($operatorPrice->id ?? 0)]));

    if ($fixturePrices !== []) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_prices` WHERE id IN (" . implode(',', $fixturePrices) . ')')->execute());
    }
    (new \Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService())->syncItem((int) $items[0]);
    // NEVER usergroup 0 HERE. If group creation had failed these would both be 0,
    // and this would delete the PUBLIC price index for the whole catalogue.
    $fixtureGroups = array_values(array_filter([(int) $groupId, (int) $operatorGroupId]));

    // 2026-10-05: the price index keys a slot by the SET of pricing groups its customers hold (owner ruling w27-listing-price-two-pricing-groups A):
    // the rows of every set that names one of the fixture groups.
    // The index keeps its rows by context, and a context names its set, found by the SHA-1 of its list: the contexts
    // of every such set go with their rows and their rows' discounts, then the sets.
    if ($fixtureGroups !== []) {
        $namesOne = implode(' OR ', array_map(static fn (int $g): string => 'FIND_IN_SET(' . $g . ', group_list)', $fixtureGroups));
        $fixtureSets = "SELECT id FROM `{$p}alfa_price_group_sets` WHERE " . $namesOne;
        $fixtureContexts = "SELECT id FROM `{$p}alfa_price_contexts` WHERE group_set_id IN (" . $fixtureSets . ')';
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_price_index_discounts` WHERE context_id IN (" . $fixtureContexts . ')')->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_items_price_index` WHERE context_id IN (" . $fixtureContexts . ')')->execute());
        // Each context of a new set owes its price.set.prepare job, scoped to the context: the run's own jobs, removed
        // before the contexts they name, whatever state they reached.
        $prepareJob = \Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceSetPrepareJob::NAME;
        $guarded(static fn () => $db->setQuery(
            "DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND handler = " . $db->quote($prepareJob)
            . ' AND scope_key IN (SELECT CONCAT(' . $db->quote($prepareJob . ':') . ', id) FROM (' . $fixtureContexts . ') AS fixture_contexts)',
        )->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_price_contexts` WHERE group_set_id IN (" . $fixtureSets . ')')->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_price_group_sets` WHERE " . $namesOne)->execute());
    }
    $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'user_usergroup_map` WHERE user_id IN (' . (int) $customerId . ', ' . (int) $operatorId . ')')->execute());
    $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'users` WHERE id IN (' . (int) $customerId . ', ' . (int) $operatorId . ')')->execute());
    // The two groups exist only in this process's copy of the group tree.
    foreach ([(int) $groupId, (int) $operatorGroupId] as $fixtureGroupId) {
        if ($fixtureGroupId > 0) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}usergroups` WHERE id = " . $fixtureGroupId)->execute());
        }
    }

    // COLLECTED WHILE THE ORDERS STILL EXIST. The address ids are written ON the
    // order row, so reading them after the orders are deleted returns nothing —
    // which is how these rows leaked on the first attempt at scoping this teardown.
    $ownedOrders = array_values(array_unique(array_map('intval', $created['orders'] ?? [])));
    $ownedAddresses = [];

    if ($ownedOrders !== []) {
        $orderList = implode(',', $ownedOrders);
        $ownedAddresses = array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$orderList})
             UNION
             SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$orderList})",
        )->loadColumn() ?: [])));
    }

    foreach ($created['orders'] ?? [] as $orderId) {

        foreach (['alfa_order_shipment_items', 'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments',
            'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = " . (int) $orderId)->execute());
        }

        // The work the order's changes owed after their commit, with the order.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . (int) $orderId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . (int) $orderId)->execute());
    }

    // Notifications are deliberately NOT swept by the high-water mark. The mark
    // says "newer than when I started", which is not the same as "mine": this
    // component raises alert rows about itself, deduplicated by key and created
    // lazily, so a sweep by id deletes an alert the run never made — and the next
    // instrument to start recreates it and records a row it did not expect. That
    // is precisely how a golden master that is identical in isolation drifts in a
    // full run. Delete the notifications this run actually caused, by their key.
    if ($ownedOrders !== []) {
        // Stock audit rows carry the order that caused them.
        $guarded(static fn () => $db->setQuery(
            "DELETE FROM `{$p}alfa_inventory_operations`
              WHERE source_type = 'order' AND source_id IN (" . implode(',', $ownedOrders) . ")",
        )->execute());
    }

    // OWNERSHIP IS THE INTERSECTION OF TWO FACTS, not either one alone.
    //
    // "Named on an order I created" is not enough: for a member,
    // UserInfoHelper::insertOrComplete REUSES that customer's existing address row,
    // so the order points at a row that was there before the run — and deleting it
    // destroys real data (this showed up as alfa_user_info -1 across a gate run).
    // "Newer than when I started" is not enough either, for the reason every other
    // sweep in this file was rewritten. A row is this run's only when it is BOTH.
    $ownedAddresses = array_values(array_filter(
        $ownedAddresses,
        static fn ($addressId): bool => (int) $addressId > $userInfoMark,
    ));

    if ($ownedAddresses !== []) {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_user_info` WHERE id IN ('
            . implode(',', $ownedAddresses) . ')')->execute());
    }
    // The credit rows this run wrote, by the ids it recorded when it wrote them —
    // never every row above a mark, because the account being credited belongs to a
    // real demo shopper and its balance column is a cache of exactly these rows.
    if ($creditRowsCreated !== []) {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_customer_credit_transactions` WHERE id IN ('
            . implode(',', array_map('intval', $creditRowsCreated)) . ')')->execute());
    }

    if ($creditAccountCreated > 0) {
        // Only when this run opened the account. A pre-existing account is left
        // alone; its cached balance is restored below.
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_customer_credit_accounts` WHERE id = ' . (int) $creditAccountCreated)->execute());
    } elseif ($creditCustomer > 0) {
        // Deleting transactions leaves the cached balance stale, so put it back to
        // the arithmetic truth of the rows that remain.
        $guarded(static fn () => $db->setQuery(
            "UPDATE `{$p}alfa_customer_credit_accounts`
                SET balance = COALESCE((SELECT SUM(amount) FROM `{$p}alfa_customer_credit_transactions`
                                         WHERE id_user = " . (int) $creditCustomer . "), 0)
              WHERE id_user = " . (int) $creditCustomer,
        )->execute());
    }

    // Added 2026-10-01 (unit P-W4): [6c.16] numbers real notes on orders of its
    // own, two of them in forked workers that report their note's id only if
    // they live to write it. Every document of those orders is this run's,
    // reported or not.
    if (!empty($waitingOrders)) {
        $documentsCreated = array_values(array_unique(array_merge(
            array_map('intval', $documentsCreated),
            array_map('intval', $db->setQuery(
                "SELECT id FROM `{$p}alfa_documents` WHERE id_order IN (" . implode(',', array_map('intval', $waitingOrders)) . ')',
            )->loadColumn() ?: []),
        )));
    }

    // The credit-note header the double-credit arm hands applyCreditNote(), by
    // recorded id. Never a high-water mark: #__alfa_documents holds issued
    // business records.
    if (!empty($documentsCreated)) {
        // Added 2026-10-01 (unit P-W4): a note [6c.16] issued has lines and
        // VAT rows, which go before it, with any stock obligation it left.
        $issued = implode(',', array_map('intval', $documentsCreated));
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document IN ({$issued})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_items` WHERE id_document IN ({$issued})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id IN ({$issued})")->execute());

        // Added 2026-10-01 (unit P-W3): [6c.15] voids one of these headers,
        // and a void journals one stock operation under the document it
        // voided, even when it put nothing back on a shelf.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id IN ("
            . implode(',', array_map('intval', $documentsCreated)) . ')')->execute());
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_documents` WHERE id IN ('
            . implode(',', array_map('intval', $documentsCreated)) . ')')->execute());
    }

    // Added 2026-10-01 (unit P-W4): [6c.16]'s two numbering series, by recorded
    // id, once no document names them.
    if (!empty($seriesCreated)) {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_document_series` WHERE id IN ('
            . implode(',', array_map('intval', $seriesCreated)) . ')')->execute());
    }

    // The fixture currencies, by recorded id — #__alfa_currencies ships rows.
    if (!empty($currenciesCreated)) {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_currencies` WHERE id IN ('
            . implode(',', array_map('intval', $currenciesCreated)) . ')')->execute());
    }

    // [6c.15]'s deleted account, by recorded id. The arm deletes it at once;
    // this covers a run that dies between its insert and its delete.
    //
    // Added 2026-10-01 (unit P-W3): [6c.15] also records one disposable
    // account per account state here. They are customers of this run alone,
    // so every wallet row and every credit account row they hold is this
    // run's too, and goes before the accounts themselves.
    if (!empty($usersCreated)) {
        $ownAccounts = implode(',', array_map('intval', $usersCreated));
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_customer_credit_transactions` WHERE id_user IN (' . $ownAccounts . ')')->execute());
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_customer_credit_accounts` WHERE id_user IN (' . $ownAccounts . ')')->execute());
        // 2026-10-09 (final gate, Lane DEMO): the wallet member's group links and customer profile.
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'user_usergroup_map` WHERE user_id IN (' . $ownAccounts . ')')->execute());
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_users` WHERE id_user IN (' . $ownAccounts . ')')->execute());
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'users` WHERE id IN (' . $ownAccounts . ')')->execute());
    }

    // Added 2026-10-01 (unit P-W3 fix pass; review F2): the CLI session's
    // metadata row, which Joomla writes when the session starts. Its id is
    // this run's own and random, recorded where the form token is taken.
    if ($sessionCreated !== '') {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'session` WHERE session_id = ' . $db->quote($sessionCreated))->execute());
    }

    $ours = array_map(static fn ($id) => $db->quote('order:' . (int) $id), $created['orders'] ?? []);

    if ($ours !== []) {
        $guarded(static fn () => $db->setQuery('DELETE FROM `' . $p . 'alfa_notifications` WHERE dedup_key IN (' . implode(',', $ours) . ')')->execute());
    }

    foreach ($created['carts'] ?? [] as $cartId) {
        $guarded(static fn () => $db->setQuery("DELETE f FROM `{$p}alfa_cart_item_fields` f INNER JOIN `{$p}alfa_cart_items` ci ON ci.id = f.id_cart_item WHERE ci.id_cart = " . (int) $cartId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_cart_items` WHERE id_cart = " . (int) $cartId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_cart_coupons` WHERE id_cart = " . (int) $cartId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_cart` WHERE id = " . (int) $cartId)->execute());
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $teardownDone = !$sweepFailed;
};

// Declared before the handler is registered, so the by-reference binding above
// has something to bind and a fatal between here and the first fixture still
// finds an array rather than a null.
$currenciesCreated = [];
$documentsCreated  = [];
$usersCreated      = [];
// Added 2026-10-01 (unit P-W4): the numbering series and the orders of [6c.16].
$seriesCreated     = [];
$waitingOrders     = [];
// The id of the CLI session this run starts, kept for the teardown.
$sessionCreated    = '';

register_shutdown_function($teardown);

// The wallet member of [6]-[6c]: a disposable user of this run. A Super User, because the operator arms
// ask core.admin of it, with the customer profile the customer screen reads; no password, so it cannot
// sign in. Recorded in $usersCreated before anything else is written for it, so the teardown removes its
// wallet rows, credit account, group links, profile and the user itself, by its id.
$memberRow = (object) [
    'name' => 'Alfa Probe Member', 'username' => 'alfa.probe.member.' . bin2hex(random_bytes(4)),
    'email' => 'invfx-pa-' . bin2hex(random_bytes(5)) . '@example.invalid', 'password' => '',
    'block' => 0, 'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
];
$db->insertObject('#__users', $memberRow, 'id');
$memberId = (int) ($memberRow->id ?? 0);

if ($memberId <= 0) {
    throw new \RuntimeException('fixture not written, the run stops: the wallet member');
}

$usersCreated[] = $memberId;

foreach ([2, 8] as $memberGroup) {
    $db->setQuery('INSERT INTO `' . $p . 'user_usergroup_map` (user_id, group_id) VALUES (' . $memberId . ', ' . $memberGroup . ')')->execute();
}

$memberProfile = (object) ['id_user' => $memberId, 'note' => ''];
$db->insertObject('#__alfa_users', $memberProfile, 'id');


/**
 * Place one order and answer with what it came to and what was asked for.
 *
 * @param array    $lines   itemId => quantity.
 * @param int|null $place   The delivery place, or null for none.
 * @param string   $coupon  A code to hold on the cart.
 * @param int      $user    The member placing it, or 0 for a guest.
 * @param bool     $credit  Ask to spend the customer's credit.
 */
$place = static function (array $lines, ?int $place, string $coupon = '', int $user = 0, bool $credit = false, ?int $wantShipment = null, ?CartSubject $subject = null) use (
    $db, $p, $app, $currency, $details, &$created
): array {
    $row = (object) [
        'id_payment' => 0, 'id_shipment' => 0,
        'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
        'id_currency' => $currency, 'id_customer' => $user,
        'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
        'recognize_key' => bin2hex(random_bytes(32)),
    ];
    $db->insertObject('#__alfa_cart', $row, 'id');
    $cartId = (int) $row->id;
    $created['carts'][] = FixtureIds::id('alfa_cart', $cartId);

    foreach ($lines as $itemId => $quantity) {
        $line = (object) ['id_cart' => $cartId, 'id_item' => (int) $itemId, 'id_combination' => null, 'quantity' => (int) $quantity];
        $db->insertObject('#__alfa_cart_items', $line, 'id');
    }

    if ($coupon !== '') {
        $held = (object) ['id_cart' => $cartId, 'code' => $coupon];
        $db->insertObject('#__alfa_cart_coupons', $held);
    }

    $cart = CartInternals::open($cartId, $subject);

    if ($place !== null) {
        $cart->computation->bindDeliveryPlace($place);
    }

    $offered = $cart->computation->methods()->shipments();
    $shipment = $wantShipment !== null && isset($offered[$wantShipment])
        ? $wantShipment
        : (int) (array_key_first($offered) ?? 0);

    if ($shipment > 0) {
        $cart->rows->chooseShipment($shipment);
    }

    $payment = (int) (array_key_first($cart->computation->methods()->payments()) ?? 0);
    $app->getMessageQueue(true);

    $placement = new OrderPlacement(
        PlacementCart::named($cartId, $subject ?? CartSubject::ambient()),
        $subject === null ? new User($user) : null,
        $subject,
    );
    $ok = $placement->place(new PlacementCommand(
        delivery: $details + ($place !== null ? ['country' => $place] : []),
        paymentMethodId: $payment,
        shipmentMethodId: $shipment,
        useCredit: $credit,
    ));

    $orderId = (int) ($placement->getOrder()->id ?? 0);

    if ($orderId > 0) {
        $created['orders'][] = FixtureIds::id('alfa_orders', $orderId);
    }

    $goods = (float) $db->setQuery("SELECT COALESCE(SUM(total_price_tax_incl), 0) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult();
    $ship = (float) $db->setQuery("SELECT COALESCE(SUM(shipping_cost_tax_incl), 0) FROM `{$p}alfa_order_shipments` WHERE id_order = {$orderId}")->loadResult();
    $discount = (float) $db->setQuery("SELECT COALESCE(SUM(value_tax_incl), 0) FROM `{$p}alfa_order_cart_rule` WHERE id_order = {$orderId}")->loadResult();
    $paid = (float) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type = 'payment'")->loadResult();
    $creditRows = (float) $db->setQuery("SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_type <> 'payment'")->loadResult();

    $stamp = $db->setQuery("SELECT id_user, created_by FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadAssoc() ?: [];

    return [
        'ok' => $ok, 'orderId' => $orderId, 'cartId' => $cartId,
        'id_user' => (int) ($stamp['id_user'] ?? -1), 'created_by' => (int) ($stamp['created_by'] ?? -1),
        'goods' => $goods, 'shipping' => $ship, 'discount' => $discount,
        'paid' => $paid, 'credit' => $creditRows,
        'lines' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id_order = {$orderId}")->loadResult(),
    ];
};

// ── 1 + 7 + 8. goods + shipping, and the two rows that carry them ──────────
$r = $place([$items[0] => 1], 84);
check('1. an order is placed', $r['ok'], true);
check('   the shipment row records a carriage charge', $r['shipping'] > 0, true);
check('7. THE PAYMENT ASKS FOR GOODS + SHIPPING', cents($r['paid']), cents($r['goods'] + $r['shipping']));
check('   and NOT for the shipping alone (the defect)', cents($r['paid']) === cents($r['shipping']), false);
check('8. the shipment row is unchanged by the fix', $r['shipping'] > 0 && $r['shipping'] < $r['paid'], true);

// ── 4. quantity > 1 ────────────────────────────────────────────────────────
$r = $place([$items[0] => 5], 84);
check('4. quantity of five', $r['lines'], 1);
check('   still asks for goods + shipping', cents($r['paid']), cents($r['goods'] + $r['shipping']));
check('   and the goods scale with the quantity', $r['goods'] > 100, true);

// ── 3. multiple lines ──────────────────────────────────────────────────────
$r = $place([$items[0] => 2, $items[1] => 3], 84);
check('3. two lines', $r['lines'], 2);
check('   asks for the sum of both plus shipping', cents($r['paid']), cents($r['goods'] + $r['shipping']));

// ── 5. a discount comes off what is asked for ──────────────────────────────
// The run's own coupon (made with the products), so this arm runs on every install.
$r = $place([$items[0] => 2], 84, $couponCode);
check('5. a coupon is frozen onto the order', $r['discount'] > 0, true);
check('   and the payment is goods + shipping MINUS the discount', cents($r['paid']), cents($r['goods'] + $r['shipping'] - $r['discount']));
check('   which is less than the undiscounted total', $r['paid'] < $r['goods'] + $r['shipping'], true);

// ── 2. zero shipping still produces a payment for the goods ────────────────
// Before the fix a free-shipping order produced NO payment row at all, because
// the amount it computed was zero.
// A method that charges nothing. The scenario only means anything if such a
// method is actually offered.
$freeShipment = 0;

// The run's own carrier that charges nothing, at the place every other arm delivers to: offered there, and the
// placement records no carriage.
$trial = $place([$items[0] => 1], 84, '', 0, false, $freeCarrier);

if (cents($trial['shipping']) === 0 && $trial['ok']) {
    $freeShipment = $freeCarrier;
    $r = $trial;
}

check('2. a method that charges no carriage is available', $freeShipment > 0, true);

if ($freeShipment > 0) {
    check('   the shipment row records nothing', cents($r['shipping']), 0);
    check('   and the payment still asks for the goods', cents($r['paid']), cents($r['goods'] - $r['discount']));
    check('   which is not nothing — before the fix there was no payment row at all', $r['paid'] > 0, true);
}

// ── 6. customer credit is measured against the ORDER, not the postage ──────
// THE ACCOUNT CREDITED HERE is this run's disposable member (2026-10-09; it was
// a real demo shopper's until then); every row this scenario adds to the money
// ledger is still recorded as it is written. Teardown then deletes those rows and nothing else, and puts the
// cached balance back to the sum of what remains.
$creditCustomer = 0;
$creditRowsCreated = [];
$creditAccountCreated = 0;

if ($memberId > 0) {
    $creditCustomer = $memberId;
    $accountExisted = (int) $db->setQuery(
        "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$memberId}",
    )->loadResult();
    $txnBefore = (int) $db->setQuery(
        "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId}",
    )->loadResult();

    $grant = 20.0;
    CustomerCreditLedger::credit($memberId, $grant, note: 'payment-amount-suite');
    $balanceBefore = CustomerCreditLedger::balance($memberId);

    $r = $place([$items[0] => 1], 84, '', $memberId, true);

    // Everything this scenario wrote for THIS customer, collected after the
    // placement so the wallet spend is included too.
    $creditRowsCreated = array_map('intval', $db->setQuery(
        "SELECT id FROM `{$p}alfa_customer_credit_transactions`
          WHERE id_user = {$memberId} AND id > {$txnBefore}",
    )->loadColumn() ?: []);

    if ($accountExisted === 0) {
        $creditAccountCreated = (int) $db->setQuery(
            "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$memberId}",
        )->loadResult();
    }

    check('6. a member with credit places an order', $r['ok'], true);
    $due = $r['goods'] + $r['shipping'] - $r['discount'];
    $spent = round($balanceBefore - CustomerCreditLedger::balance($memberId), 2);

    check('   credit was spent', $spent > 0, true);
    check(
        '   and it was capped by the ORDER total, not by the shipping',
        $spent > $r['shipping'],
        true,
    );
    check('   and never more than the order came to', $spent <= $due + 0.005, true);
}

// ── 6b. WALLET MONEY IS MONEY IN THE WALLET'S CURRENCY ─────────────────────
// Every wallet entry, balance and spend was rounded to six decimals whatever the
// shop currency, while the caps a spend is checked against, the figure the order
// screen pre-fills and the checkout spend live at the currency's own scale — the
// checkout at a hard-coded two. A credit finer than one minor unit left a balance
// no offered spend could match, and on a three-decimal shop the checkout rounded
// the spend past the balance it came from. The oracle is the ledger's and the
// payments' own rows, read raw, and the figures the screens actually render.
//
// The three-decimal arms swap the shop default in THIS PROCESS only (the
// component params object): the wallet is the shop default's by contract, so a
// three-decimal wallet needs a three-decimal default. Their orders are created in
// that currency through OrderCreator with a status that mails nobody. Every row
// written here is recorded and removed by the teardown above.
if ($memberId > 0) {
    $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

    $walletMark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_transactions`")->loadResult();
    $eight = static fn ($value): string => sprintf('%.8f', (float) $value);
    $lastEntry = static fn (): string => $eight($db->setQuery(
        "SELECT amount FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId} ORDER BY id DESC",
        0,
        1,
    )->loadResult());
    $spentByCredit = static fn (int $orderId): string => $eight($db->setQuery(
        "SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_order_payments` WHERE id_order = {$orderId} AND payment_method_type = 'credit'",
    )->loadResult());
    $drain = static function () use ($memberId): void {
        $balance = CustomerCreditLedger::balance($memberId);

        if ($balance > 0) {
            CustomerCreditLedger::debit($memberId, $balance, note: 'payment-amount-suite: start from zero');
        }
    };

    // ── at the shop's own two decimals ──
    $drain();
    $entry = CustomerCreditLedger::credit($memberId, 1.005, note: 'payment-amount-suite: half a cent');

    check('6b. A CREDIT FINER THAN A CENT IS STORED AT THE CURRENCY\'S SCALE', $lastEntry(), '1.01000000');
    check('    the ledger balance reads that figure', $eight(CustomerCreditLedger::balance($memberId)), '1.01000000');
    check('    so does the cached balance', $eight($db->setQuery(
        "SELECT balance FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$memberId}",
    )->loadResult()), '1.01000000');
    check('    and the entry reports it', $eight($entry->balance_after), '1.01000000');

    $r = $place([$items[0] => 1], 84, '', $memberId, true);
    check('    non-vacuous: the member\'s order comes to more than that balance', $r['ok'] && ($r['goods'] + $r['shipping'] - $r['discount']) > 1.01, true);
    check('6b. THE CHECKOUT SPENDS THE WHOLE BALANCE', $spentByCredit($r['orderId']), '1.01000000');
    check('    and the wallet is empty afterwards', $eight(CustomerCreditLedger::balance($memberId)), '0.00000000');

    // ── at three decimals ──
    $params = ComponentHelper::getParams('com_alfa');
    $shopDefault = $params->get('default_currency', 978);
    $identityBefore = $app->getIdentity();
    $input = $app->getInput();
    $token = Session::getFormToken();
    // Added 2026-10-01 (unit P-W3 fix pass; review F2): the session this run
    // started has a metadata row of its own; its id is kept for the teardown.
    $sessionCreated = (string) $app->getSession()->getId();
    $three = $db->setQuery(
        "SELECT id, number FROM `{$p}alfa_currencies` WHERE decimal_place = 3 AND state = 1 ORDER BY id",
        0,
        1,
    )->loadObject();
    $quietStatus = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();
    $profileId = (int) $db->setQuery("SELECT id FROM `{$p}alfa_users` WHERE id_user = {$memberId}")->loadResult();
    $operator = new User($memberId);

    $params->set('default_currency', (int) ($three->number ?? 0));

    try {
        $wallet = Currency::getDefault();
        check('    non-vacuous: a three-decimal default, a quiet status, a profile, an operator', [
            $wallet->getDecimalPlaces(), $quietStatus > 0, $profileId > 0, $operator->authorise('core.admin'),
        ], [3, true, true, true]);

        $threeDecimalOrder = static function () use ($db, $p, $memberId, $three, $quietStatus, $items, &$created): object {
            $made = OrderCreator::create(draft: [
                'id_user' => $memberId,
                'customer_is_guest' => 0,
                'customer_name' => 'Wallet Scale',
                'customer_email' => 'wallet.scale@example.test',
                'id_currency' => (int) $three->id,
                'conversion_rate' => 1.0,
                'id_order_status' => $quietStatus,
                'source' => 'backend',
                'created_by' => 0,
                'actor_name' => 'payment-amount-suite',
                'deduct_stock' => false,
                'lines' => [[
                    'id_item' => (int) $items[0],
                    'quantity' => 1,
                    // A total with a third decimal, so the order's own figures
                    // are exercised at the order's scale too.
                    'total_price_tax_excl' => 50.005,
                    'total_price_tax_incl' => 50.005,
                ]],
            ]);
            $created['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

            return $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . (int) $made->orderId)->loadObject();
        };

        $view = new class ($operator) {
            public $item;
            public $order;
            public $form;

            public function __construct(private User $user)
            {
            }

            public function escape($value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            }

            public function getCurrentUser(): User
            {
                return $this->user;
            }
        };
        $render = static function (string $template) use ($view): string {
            ob_start();

            try {
                (\Closure::bind(function () use ($template): void {
                    include JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/' . $template;
                }, $view, \get_class($view)))();
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        };
        $post = static function (string $controller, string $task, array $fields) use ($app, $input, $token, $operator): array {
            $app->loadIdentity($operator);
            $input->post->set($token, '1');

            foreach ($fields as $key => $value) {
                $input->set($key, $value);
            }

            $app->getMessageQueue(true);

            try {
                $app->bootComponent('com_alfa')->getMVCFactory()
                    ->createController($controller, 'Administrator', [], $app, $input)
                    ->{$task}();
            } finally {
                $input->post->set($token, null);

                foreach (array_keys($fields) as $key) {
                    $input->set($key, null);
                }
            }

            return array_map('strval', array_column($app->getMessageQueue(true), 'message'));
        };
        $says = static fn (array $messages, string $pattern): bool => array_filter(
            $messages,
            static fn (string $message): bool => (bool) preg_match($pattern, $message),
        ) !== [];

        // A credit added from the customer screen, through its own controller.
        // Re-authored 2026-10-08 (MONEY-INPUT; the owner's rule w25: a typed
        // amount finer than its currency is refused, never rounded): 2.0005 was
        // booked as 2.001. It is refused in the screen's words, naming the
        // figure and the three places, and nothing is written; 2.005, a figure
        // to the fils, is booked and confirmed as it is.
        $drain();
        $entryBefore6b = $lastEntry();
        $finer = $post('User', 'addCredit', [
            'id' => $profileId,
            'credit_amount' => '2.0005',
            'credit_reason' => 'payment-amount-suite: controller',
        ]);
        check('6b. A CREDIT FINER THAN THE FILS IS REFUSED BY THE CUSTOMER SCREEN, AND NOTHING IS WRITTEN',
            [$says($finer, '/2\.0005\D.*\(3\)/su'), $lastEntry()], [true, $entryBefore6b]);
        $added = $post('User', 'addCredit', [
            'id' => $profileId,
            'credit_amount' => '2.005',
            'credit_reason' => 'payment-amount-suite: controller',
        ]);
        check('6b. A CREDIT ADDED FROM THE CUSTOMER SCREEN IS STORED TO THE FILS', $lastEntry(), '2.00500000');
        check('    and its confirmation names amount and balance to the fils', $says($added, '/2[.,]005\D.*2[.,]005\b/su'), true);

        // The customer screen shows wallet money at the wallet's scale.
        $drain();
        CustomerCreditLedger::credit($memberId, 10.005, note: 'payment-amount-suite: three decimals');
        $view->item = (object) ['id' => $profileId, 'id_user' => $memberId];
        $creditTab = $render('user/edit_credit.php');
        preg_match('/fs-3 fw-semibold">\s*([^<]+?)\s*</', $creditTab, $balanceCard);
        preg_match('/<input type="number" step="([^"]*)" min="([^"]*)" class="form-control" id="credit_amount"/', $creditTab, $amountInput);

        check('6b. THE CUSTOMER SCREEN SHOWS THE BALANCE TO THE FILS', (bool) preg_match('/^10[.,]005$/', $balanceCard[1] ?? ''), true);
        check('    and each movement to the fils', (bool) preg_match('/\+10[.,]005\s*</', $creditTab), true);
        check('    and its amount input steps by one fils', [$amountInput[1] ?? null, $amountInput[2] ?? null], ['0.001', '0.001']);

        // The order screen offers the balance, and submitting the offer is accepted.
        \Joomla\CMS\Form\Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');
        $cardOrder = $threeDecimalOrder();
        $orderModel = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()
            ->createModel('Order', 'Administrator', ['ignore_request' => true]);
        $view->order = $orderModel()->getItem((int) $cardOrder->id);
        $view->form = $orderModel()->getForm([], false);
        $paymentsTab = $render('order/edit_payments.php');
        preg_match('/<input type="number" step="([^"]*)" min="([^"]*)"\s+max="([^"]*)"[^>]*name="credit_spend_amount"[^>]*value="([^"]*)"/', $paymentsTab, $spendInput);

        check('    non-vacuous: the order screen offers the wallet', $spendInput !== [], true);
        check('6b. THE ORDER SCREEN OFFERS THE WHOLE BALANCE, TO THE FILS', $spendInput[4] ?? null, '10.005');
        check('    its input steps by one fils and is capped at that balance', [$spendInput[1] ?? null, $spendInput[2] ?? null, $spendInput[3] ?? null], ['0.001', '0.001', '10.005']);
        check('    and its hint names both figures to the fils', (bool) preg_match('/10[.,]005\D.*50[.,]005\b/su', $paymentsTab), true);

        $spent = $post('Order', 'payFromCredit', [
            'id_order' => (int) $cardOrder->id,
            'credit_spend_amount' => (string) ($spendInput[4] ?? '0'),
        ]);
        check('6b. SUBMITTING WHAT THE ORDER SCREEN OFFERED IS ACCEPTED', $spentByCredit((int) $cardOrder->id), '10.00500000');
        check('    the wallet is empty afterwards', $eight(CustomerCreditLedger::balance($memberId)), '0.00000000');
        check('    and the confirmation names the amount to the fils', $says($spent, '/10[.,]005\b/u'), true);

        $view->order = $orderModel()->getItem((int) $cardOrder->id);
        check('    the order screen lists that movement to the fils', (bool) preg_match('/-10[.,]005\s*</', $render('order/edit_payments.php')), true);

        // A partial refund of that wallet payment leaves the payment row
        // "completed". The card's outstanding figure is the model's balance,
        // the Totals card's Balance Due, so the refunded 2.000 is owed again.
        $spendRow = (int) $db->setQuery(
            "SELECT id FROM `{$p}alfa_order_payments` WHERE id_order = " . (int) $cardOrder->id
            . " AND payment_type = 'payment' AND payment_method_type = 'credit' ORDER BY id DESC",
            0,
            1,
        )->loadResult();
        \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::refundPayment(
            $spendRow,
            Money::of(2.000, Currency::loadById((int) $cardOrder->id_currency)),
            ['reason' => 'payment-amount-suite: partial refund of a wallet spend'],
        );
        $view->order = $orderModel()->getItem((int) $cardOrder->id);
        preg_match('/outstanding on this order ([0-9]+(?:[.,][0-9]+)*)/u', $render('order/edit_payments.php'), $owed);
        check(
            '6c. AFTER A PARTIAL REFUND THE WALLET CARD OFFERS WHAT IS STILL OWED, THE TOTALS CARD\'S BALANCE',
            [str_replace(',', '.', $owed[1] ?? ''), (float) $view->order->balance->getAmount()],
            ['42.000', 42.0],
        );

        // The checkout spend, at three decimals — OrderPlacement's own method,
        // driven with the state placement hands it by the time it runs.
        $drain();
        CustomerCreditLedger::credit($memberId, 10.005, note: 'payment-amount-suite: checkout at three decimals');
        $checkoutOrder = $threeDecimalOrder();
        $checkoutCart = (object) [
            'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => (int) $three->id, 'id_customer' => $memberId,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $checkoutCart, 'id');
        $created['carts'][] = FixtureIds::id('alfa_cart', (int) $checkoutCart->id);
        $cartLine = (object) ['id_cart' => (int) $checkoutCart->id, 'id_item' => (int) $items[0], 'id_combination' => null, 'quantity' => 1];
        $db->insertObject('#__alfa_cart_items', $cartLine, 'id');

        $applyCredit = static function (object $order) use ($memberId, $checkoutCart, $wallet): array {
            $placement = new OrderPlacement(PlacementCart::named((int) $checkoutCart->id, CartSubject::ambient()), new User($memberId));
            $class = new \ReflectionClass(OrderPlacement::class);
            $class->getProperty('command')->setValue($placement, new PlacementCommand(delivery: [], paymentMethodId: 0, shipmentMethodId: 0, useCredit: true));
            $class->getProperty('order')->setValue($placement, $order);
            $class->getProperty('completedTotals')->setValue($placement, ['paid_incl' => Money::of(50.005, $wallet)]);
            $class->getMethod('applyCustomerCredit')->invoke($placement);

            return array_column($placement->getWarnings(), 'code');
        };

        $warnings = $applyCredit($checkoutOrder);
        check('6b. AT THREE DECIMALS THE CHECKOUT SPENDS THE WHOLE BALANCE', $spentByCredit((int) $checkoutOrder->id), '10.00500000');
        check('    without telling the customer it could not', \in_array('COM_ALFA_CART_CREDIT_NOT_APPLIED', $warnings, true), false);
        check('    and the wallet is empty afterwards', $eight(CustomerCreditLedger::balance($memberId)), '0.00000000');

        CustomerCreditLedger::credit($memberId, 0.001, note: 'payment-amount-suite: one fils');
        $warnings = $applyCredit($checkoutOrder);
        check('6b. ONE FILS (scale 3) IS STILL MONEY: it is applied, not reported as unusable', [
            $spentByCredit((int) $checkoutOrder->id), \in_array('COM_ALFA_CART_CREDIT_NOT_APPLIED', $warnings, true),
        ], ['10.00600000', false]);
    } catch (\Throwable $e) {
        check('6b. the wallet-scale arms ran without raising', \get_class($e) . ': ' . $e->getMessage(), null);
    } finally {
        $params->set('default_currency', $shopDefault);
        $app->loadIdentity($identityBefore);
        $creditRowsCreated = array_values(array_unique(array_merge($creditRowsCreated, array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId} AND id > {$walletMark}",
        )->loadColumn() ?: []))));
    }
}

// ── 6c. ONE MINOR UNIT IS MONEY AT EVERY SCALE ─────────────────────────────
// THE RULE. There is nothing to apply only when the candidate spend ROUNDS TO
// ZERO at the authoritative currency scale. One minor unit is money — 0.01 EUR,
// 1 JPY, 0.001 KWD, 0.00000001 at scale 8 — and no guard on the way to the
// order may refuse it: not the checkout's decision, not the ledger's writer,
// not the outstanding check that decides how much of the order wallet money may
// cover. A cutoff at "a cent" means nothing at all for yen and ten fils for
// dinar, which is why the rule is stated in the currency and never in a
// constant.
//
// THE ORACLES ARE ALL OUTSIDE THE CODE UNDER TEST. What one minor unit IS comes
// from the currency row's own decimal_place; what was spent comes from
// #__alfa_order_payments and #__alfa_customer_credit_transactions read raw as
// decimal strings; what the shopper was told comes from getWarnings() AND the
// message queue; and WHY they were told comes from com_alfa.orders, which is
// the only thing that separates the checkout's deliberate refusal from a ledger
// exception — both raise the same code and enqueue the same sentence.
//
// THESE SECTIONS ARE OUTSIDE 6b's try/finally, so they carry their own: every
// wallet row is recorded as it is written, each section sweeps whatever it
// missed back into the teardown list, and each restores the shop default
// currency and the identity.
if ($memberId > 0) {
    $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

    $params         = ComponentHelper::getParams('com_alfa');
    $shopDefault    = $params->get('default_currency', 978);
    $identityBefore = $app->getIdentity();
    $scaleMark      = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_customer_credit_transactions`")->loadResult();
    $currencyMark   = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_currencies`")->loadResult();

    // The currency ROW is the oracle, and the arms select by CODE: the owner
    // named EUR, JPY and KWD, and a `decimal_place = 3 LIMIT 1` selector answers
    // BHD on the shipped seed.
    $currencyRow = static fn (string $code): ?object => $db->setQuery(
        "SELECT id, `number`, code, decimal_place, decimal_separator, thousand_separator
           FROM `{$p}alfa_currencies` WHERE code = " . $db->quote($code) . " AND state = 1 ORDER BY id",
        0,
        1,
    )->loadObject();

    // One minor unit, computed from the data rather than asked of Currency.
    $minorUnit = static fn (object $row): float => 10 ** -(int) $row->decimal_place;

    $eur = $currencyRow('EUR');
    $jpy = $currencyRow('JPY');
    $kwd = $currencyRow('KWD');

    // The shipped seed has no currency above scale 4, so the scale-8 arms bring
    // their own row — published for the seconds the run lasts, id-scoped, and
    // removed on every exit path including a fatal.
    $scale8    = null;
    $scale8Why = 'the fixture currency could not be created';

    try {
        $fixtureNumber = 1 + (int) $db->setQuery("SELECT COALESCE(MAX(`number`), 0) FROM `{$p}alfa_currencies`")->loadResult();
        $fixtureTable  = new \Alfa\Component\Alfa\Administrator\Table\CurrencyTable($db);
        $fixtureTable->bind([
            'name'               => 'payment-amount-suite scale 8',
            'code'               => 'QPA',
            'number'             => $fixtureNumber,
            'symbol'             => '¤',
            'decimal_place'      => 8,
            'decimal_separator'  => '.',
            'thousand_separator' => ',',
            'format_pattern'     => '{number} {symbol}',
            'ordering'           => 0,
            'state'              => 1,
        ]);

        if ($fixtureTable->check() && $fixtureTable->store()) {
            $currenciesCreated[] = (int) $fixtureTable->id;
            $scale8 = $db->setQuery(
                "SELECT id, `number`, code, decimal_place, decimal_separator, thousand_separator
                   FROM `{$p}alfa_currencies` WHERE id = " . (int) $fixtureTable->id,
            )->loadObject();
        } else {
            $scale8Why = 'the fixture currency was refused: ' . (string) $fixtureTable->getError();
        }
    } catch (\Throwable $e) {
        $scale8    = null;
        $scale8Why = 'the fixture currency raised: ' . $e->getMessage();
    }

    $quietStatusId = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();

    // ── the oracles ────────────────────────────────────────────────────────
    $rawWalletSum = static fn (): float => (float) $db->setQuery(
        "SELECT COALESCE(SUM(amount), 0) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId}",
    )->loadResult();
    $walletRows = static fn (): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId}",
    )->loadResult();

    // WHY the shopper was warned. warn() records the same code and enqueues the
    // same sentence whether the checkout refused the spend itself or the ledger
    // threw; only the catch writes "customer credit not applied — <reason>" to
    // com_alfa.orders first. Captured by byte offset and re-read, so the arm
    // asserts on what this call appended and nothing else.
    $logFile  = static fn (string $name): string => rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/') . '/' . $name;
    $ordersLog   = $logFile('com_alfa_orders.php');
    $paymentsLog = $logFile('alfa_payments.php');
    $logSize     = static function (string $file): int {
        clearstatcache(true, $file);

        return is_file($file) ? (int) filesize($file) : 0;
    };
    $logSince = static function (string $file, int $offset) use ($logSize): string {
        if ($logSize($file) <= $offset) {
            return '';
        }

        $handle = fopen($file, 'rb');

        if ($handle === false) {
            return '';
        }

        try {
            fseek($handle, $offset);

            return (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    };
    $ledgerReason = static function (string $log): string {
        // Re-authored (copy-clean 2026-10-12, owner ruling): the placement log reads '...customer credit not applied: <reason>'.
        return preg_match('/customer credit not applied: (.*)$/mu', $log, $m) === 1 ? rtrim(trim($m[1]), '.') : '';
    };

    // ── the fixtures ───────────────────────────────────────────────────────
    // A wallet row written RAW, for the arms whose subject is something else:
    // the writer's own guard is what [6c.4] and [6c.11] are about, and an arm
    // that needs money in place must not depend on it. Recorded the instant it
    // is written — 6b's sweep does not reach this far.
    $fundRaw = static function (float $amount, string $note) use ($db, $p, $memberId, &$creditRowsCreated): int {
        $row = (object) [
            'id_user'     => $memberId,
            'entry_type'  => $amount < 0 ? 'debit' : 'credit',
            'amount'      => $amount,
            'source_type' => 'manual',
            'source_id'   => null,
            'note'        => $note,
            'created'     => gmdate('Y-m-d H:i:s'),
            'created_by'  => 0,
        ];
        $db->insertObject('#__alfa_customer_credit_transactions', $row, 'id');
        $creditRowsCreated[] = (int) $row->id;

        return (int) $row->id;
    };

    // Funding THROUGH the production writer, reporting what it did — at scale 8
    // that report IS the assertion.
    $fund = static function (float $amount, string $note) use ($memberId, &$creditRowsCreated): string {
        try {
            $entry = CustomerCreditLedger::credit($memberId, $amount, note: $note);
            $creditRowsCreated[] = (int) $entry->id;

            return 'accepted';
        } catch (\Throwable $e) {
            return \get_class($e) . ': ' . $e->getMessage();
        }
    };

    // A counter-entry, never a delete: the ledger is append-only and the rows
    // being counter-entered may be a real shopper's. Raw, because a balance
    // finer than the writer's old tolerance cannot be moved through the writer.
    $drainWallet = static function (string $why) use ($rawWalletSum, $fundRaw): void {
        $balance = $rawWalletSum();

        if ($balance !== 0.0) {
            $fundRaw(-$balance, $why);
        }
    };

    $orderIn = static function (object $currency, float $unitPrice) use ($db, $p, $memberId, $quietStatusId, $items, &$created): object {
        $made = OrderCreator::create(draft: [
            'id_user'           => $memberId,
            'customer_is_guest' => 0,
            'customer_name'     => 'Wallet Minor Unit',
            'customer_email'    => 'wallet.minor@example.test',
            'id_currency'       => (int) $currency->id,
            'conversion_rate'   => 1.0,
            'id_order_status'   => $quietStatusId,
            'source'            => 'backend',
            'created_by'        => 0,
            'actor_name'        => 'payment-amount-suite',
            'deduct_stock'      => false,
            'lines'             => [[
                'id_item'              => (int) $items[0],
                'quantity'             => 1,
                'total_price_tax_excl' => $unitPrice,
                'total_price_tax_incl' => $unitPrice,
            ]],
        ]);
        $created['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

        return $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . (int) $made->orderId)->loadObject();
    };

    // The cart the reflection arms hang on. applyCustomerCredit() is reached
    // directly because placement deletes the cart inside its own transaction,
    // so place() cannot reach it twice; everything below the seam — the ledger,
    // the payments ledger, the database — is production.
    $creditCart = (object) [
        'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
        'id_currency' => $currency, 'id_customer' => $memberId,
        'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
        'recognize_key' => bin2hex(random_bytes(32)),
    ];
    $db->insertObject('#__alfa_cart', $creditCart, 'id');
    $created['carts'][] = FixtureIds::id('alfa_cart', (int) $creditCart->id);
    $creditCartLine = (object) [
        'id_cart' => (int) $creditCart->id, 'id_item' => (int) $items[0], 'id_combination' => null, 'quantity' => 1,
    ];
    $db->insertObject('#__alfa_cart_items', $creditCartLine, 'id');

    $applyCreditAt = static function (object $order, float $paidIncl) use ($app, $memberId, $creditCart, $ordersLog, $logSize, $logSince): array {
        $app->getMessageQueue(true);
        $mark      = $logSize($ordersLog);
        $placement = new OrderPlacement(PlacementCart::named((int) $creditCart->id, CartSubject::ambient()), new User($memberId));
        $class     = new \ReflectionClass(OrderPlacement::class);
        $class->getProperty('command')->setValue($placement, new PlacementCommand(delivery: [], paymentMethodId: 0, shipmentMethodId: 0, useCredit: true));
        $class->getProperty('order')->setValue($placement, $order);
        $class->getProperty('completedTotals')->setValue($placement, ['paid_incl' => Money::of($paidIncl, Currency::getDefault())]);
        $class->getMethod('applyCustomerCredit')->invoke($placement);

        return [
            'warned'   => \in_array('COM_ALFA_CART_CREDIT_NOT_APPLIED', array_column($placement->getWarnings(), 'code'), true),
            'messages' => array_map('strval', array_column($app->getMessageQueue(true), 'message')),
            'log'      => $logSince($ordersLog, $mark),
        ];
    };

    $creditSentence = \Joomla\CMS\Language\Text::_('COM_ALFA_CART_CREDIT_NOT_APPLIED');

    try {
        check('6c. non-vacuous: EUR, JPY and KWD are published, and a quiet status exists', [
            $eur !== null, $jpy !== null, $kwd !== null, $quietStatusId > 0,
        ], [true, true, true, true]);

        if ($eur === null || $jpy === null || $kwd === null || $quietStatusId <= 0) {
            throw new RuntimeException('the shop does not publish EUR, JPY and KWD, or has no quiet order status');
        }

        // ── [6c.1] EUR: one cent is money ──────────────────────────────────
        $params->set('default_currency', (int) $eur->number);
        $drainWallet('payment-amount-suite: 6c start from zero');
        $funded  = $fund($minorUnit($eur), 'payment-amount-suite: 6c one cent');
        $order   = $orderIn($eur, 50.0);
        $applied = $applyCreditAt($order, 50.0);

        check('6c. ONE CENT (scale 2) IS MONEY: the checkout spends it', [
            $funded, $spentByCredit((int) $order->id), $applied['warned'],
        ], ['accepted', '0.01000000', false]);
        check('    the shopper is told nothing, and the wallet is empty', [
            $applied['messages'], $eight(CustomerCreditLedger::balance($memberId)),
        ], [[], '0.00000000']);

        // ── [6c.2] JPY: one yen is money ───────────────────────────────────
        $params->set('default_currency', (int) $jpy->number);
        $drainWallet('payment-amount-suite: 6c yen');
        $funded  = $fund($minorUnit($jpy), 'payment-amount-suite: 6c one yen');
        $order   = $orderIn($jpy, 50.0);
        $applied = $applyCreditAt($order, 50.0);

        check('6c. ONE YEN (scale 0) IS MONEY: the checkout spends it', [
            $funded, $spentByCredit((int) $order->id), $applied['warned'],
        ], ['accepted', '1.00000000', false]);

        // ── [6c.3] KWD: one fils is money ──────────────────────────────────
        $params->set('default_currency', (int) $kwd->number);
        $drainWallet('payment-amount-suite: 6c dinar');
        $funded  = $fund($minorUnit($kwd), 'payment-amount-suite: 6c one fils');
        $order   = $orderIn($kwd, 50.0);
        $applied = $applyCreditAt($order, 50.0);

        check('6c. ONE FILS (scale 3) IS MONEY: the checkout spends it', [
            $funded, $spentByCredit((int) $order->id), $applied['warned'],
        ], ['accepted', '0.00100000', false]);

        // ── [6c.3b] both logs name wallet money at the wallet's own scale ──
        // Reporting, never a decision — and for exactly that reason the only
        // observable the two %.2f sites left behind. A log that prints a
        // one-fils movement as 0.00 is how a two-decimal assumption gets
        // re-derived by the next reader, so the figure is built from the
        // currency ROW and compared against what the two logs actually said.
        $creditLog  = $logFile('com_alfa.credit.log.php');
        $oneFils    = number_format(
            $minorUnit($kwd),
            (int) $kwd->decimal_place,
            (string) $kwd->decimal_separator,
            (string) $kwd->thousand_separator,
        );
        $drainWallet('payment-amount-suite: 6c.3b dinar');
        $creditMark = $logSize($creditLog);
        $funded     = $fund($minorUnit($kwd), 'payment-amount-suite: 6c.3b one fils');
        $ledgerLog  = $logSince($creditLog, $creditMark);
        $order      = $orderIn($kwd, 50.0);
        $applied    = $applyCreditAt($order, 50.0);
        $ledgerSaid = preg_match('/user \d+, (\S+) \(/u', $ledgerLog, $saidLedger) === 1 ? $saidLedger[1] : '';
        $placedSaid = preg_match('/: (\S+) paid from customer credit at placement/u', $applied['log'], $saidPlaced) === 1 ? $saidPlaced[1] : '';

        check('6c. BOTH LOGS NAME WALLET MONEY AT THE WALLET\'S OWN SCALE', [
            $funded, $ledgerSaid, $placedSaid,
        ], ['accepted', $oneFils, $oneFils]);

        // ── [6c.4] scale 8: the writer accepts it, the checkout spends it ──
        if ($scale8 === null) {
            skipped('6c. AT SCALE 8 THE LEDGER ACCEPTS ONE MINOR UNIT', $scale8Why);
            skipped('6c. AT SCALE 8 THE CHECKOUT SPENDS ONE MINOR UNIT', $scale8Why);
        } else {
            $params->set('default_currency', (int) $scale8->number);
            $drainWallet('payment-amount-suite: 6c scale 8');
            $funded = $fund($minorUnit($scale8), 'payment-amount-suite: 6c one minor unit at scale 8');

            check('6c. AT SCALE 8 THE LEDGER ACCEPTS ONE MINOR UNIT', $funded, 'accepted');

            $order   = $orderIn($scale8, 50.005);
            $applied = $applyCreditAt($order, 50.005);

            check('6c. AT SCALE 8 THE CHECKOUT SPENDS ONE MINOR UNIT', [
                $spentByCredit((int) $order->id), $applied['warned'],
            ], ['0.00000001', false]);
        }

        // ── [6c.5] a genuine zero is the one thing that cannot be applied ──
        $params->set('default_currency', (int) $eur->number);
        $drainWallet('payment-amount-suite: 6c zero balance');
        $order   = $orderIn($eur, 50.0);
        $applied = $applyCreditAt($order, 50.0);

        check('6c. A ZERO BALANCE IS REFUSED BY THE CHECKOUT, AND SAID SO ONCE', [
            $spentByCredit((int) $order->id), $applied['warned'], $applied['messages'],
        ], ['0.00000000', true, [$creditSentence]]);
        check('    and the ledger was never asked — the refusal is the rule, not an exception', [
            $ledgerReason($applied['log']),
        ], ['']);

        // ── [6c.6] a residue that rounds to zero is the same case ──────────
        // Written raw on purpose: no writer may create a figure finer than one
        // minor unit, so the only way to observe the rule is to plant one.
        $drainWallet('payment-amount-suite: 6c residue');
        $residueId = $fundRaw(0.004, 'payment-amount-suite: 6c sub-minor residue');
        $order     = $orderIn($eur, 50.0);
        $applied   = $applyCreditAt($order, 50.0);

        check('6c. A BALANCE THAT ROUNDS TO ZERO IS THE ONE UNUSABLE CASE', [
            $spentByCredit((int) $order->id), $applied['warned'], $ledgerReason($applied['log']),
        ], ['0.00000000', true, '']);
        check('    and the residue row itself is untouched', $eight($db->setQuery(
            "SELECT amount FROM `{$p}alfa_customer_credit_transactions` WHERE id = {$residueId}",
        )->loadResult()), '0.00400000');

        // ── [6c.7] one parameterised arm, so no scale can be forgotten ─────
        $spentAtScale  = [];
        $wantedAtScale = [];

        foreach ([$jpy, $eur, $kwd, $scale8] as $row) {
            if ($row === null) {
                continue;
            }

            $scale = (int) $row->decimal_place;
            $params->set('default_currency', (int) $row->number);
            $drainWallet('payment-amount-suite: 6c.7 scale ' . $scale);
            $fund($minorUnit($row), 'payment-amount-suite: 6c.7 one minor unit at scale ' . $scale);
            $order = $orderIn($row, 50.0);
            $applyCreditAt($order, 50.0);
            $spentAtScale[$scale]  = $spentByCredit((int) $order->id);
            $wantedAtScale[$scale] = $eight($minorUnit($row));
        }

        check('6c. ONE MINOR UNIT IS SPENT AT EVERY SCALE', $spentAtScale, $wantedAtScale);

        // ── [6c.8] a foreign-currency order: identity, never a threshold ───
        $params->set('default_currency', (int) $eur->number);
        $drainWallet('payment-amount-suite: 6c foreign');
        $fund(1.0, 'payment-amount-suite: 6c foreign order');
        $foreign = $orderIn($jpy, 50.0);
        $applied = $applyCreditAt($foreign, 50.0);

        check('6c. A FOREIGN-CURRENCY ORDER IS REFUSED BY IDENTITY, AND THE LOG SAYS WHY', [
            $spentByCredit((int) $foreign->id),
            $applied['warned'],
            str_contains($applied['log'], 'non-default currency'),
        ], ['0.00000000', true, true]);
        check('    and the wallet still holds every unit of it', $eight(CustomerCreditLedger::balance($memberId)), '1.00000000');

        // ── [6c.9] an outstanding of exactly one minor unit, at scale 8 ────
        // The arm the rest of this section cannot carry: every order above comes
        // to 50, so what the wallet may cover is never the binding constraint.
        if ($scale8 === null) {
            skipped('6c. A ONE-MINOR-UNIT OUTSTANDING IS COVERABLE AT SCALE 8', $scale8Why);
        } else {
            $params->set('default_currency', (int) $scale8->number);
            $drainWallet('payment-amount-suite: 6c.9');
            $unit = $minorUnit($scale8);
            $fundRaw($unit, 'payment-amount-suite: 6c.9 exactly the outstanding');
            $tiny    = $orderIn($scale8, $unit);
            $applied = $applyCreditAt($tiny, $unit);

            check('6c. A ONE-MINOR-UNIT OUTSTANDING IS COVERABLE AT SCALE 8', [
                $spentByCredit((int) $tiny->id), $applied['warned'], $ledgerReason($applied['log']),
            ], [$eight($unit), false, '']);
        }

        // ── [6c.10] the REST refund route's wallet leg ─────────────────────
        // plg_webservices_alfa routes v1/alfa/orders/:id/payments/:id/refund to
        // OrderopsController, which calls this same static. What is under test
        // is the wallet leg below that seam, at two scales.
        foreach ([[$eur, '1.00000000'], [$scale8, '1.00000000']] as $leg) {
            [$row, $wantReturn] = $leg;

            if ($row === null) {
                skipped('6c. A REST REFUND OF A WALLET PAYMENT RETURNS WALLET MONEY (scale 8)', $scale8Why);

                continue;
            }

            $params->set('default_currency', (int) $row->number);
            $drainWallet('payment-amount-suite: 6c.10 scale ' . (int) $row->decimal_place);
            $fund(5.0, 'payment-amount-suite: 6c.10 wallet funding');
            $spendOrder = $orderIn($row, 50.0);
            $applyCreditAt($spendOrder, 50.0);
            $paymentId = (int) $db->setQuery(
                "SELECT id FROM `{$p}alfa_order_payments`
                  WHERE id_order = " . (int) $spendOrder->id . " AND payment_method_type = 'credit' ORDER BY id DESC",
                0,
                1,
            )->loadResult();
            $refund = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::refundPayment(
                $paymentId,
                Money::of(1.0, Currency::getDefault()),
                ['reason' => 'payment-amount-suite: 6c.10'],
            );
            $creditRowsCreated = array_values(array_unique(array_merge($creditRowsCreated, array_map('intval', $db->setQuery(
                "SELECT id FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId} AND id > {$scaleMark}",
            )->loadColumn() ?: []))));

            check('6c. A REST REFUND OF A WALLET PAYMENT RETURNS WALLET MONEY (scale ' . (int) $row->decimal_place . ')', [
                $paymentId > 0,
                (string) ($refund['outcome'] ?? ''),
                $lastEntry(),
            ], [
                true,
                \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::OUTCOME_OK,
                $wantReturn,
            ]);
        }

        // ── [6c.11] write()'s zero guard, directly ─────────────────────────
        $params->set('default_currency', (int) $eur->number);
        $drainWallet('payment-amount-suite: 6c.11');
        $fund(1.0, 'payment-amount-suite: 6c.11 funding');
        $rowsBefore = $walletRows();
        $refusal    = $fund(0.0, 'payment-amount-suite: 6c.11 nothing at all');

        check('6c. THE WRITER REFUSES AN ENTRY OF NOTHING, AND WRITES NO ROW', [
            str_contains($refusal, 'a credit entry needs a non-zero amount'), $walletRows(),
        ], [true, $rowsBefore]);

        // ── [6c.12] write()'s insufficient-balance guard, directly ─────────
        foreach ([$eur, $scale8] as $row) {
            if ($row === null) {
                skipped('6c. THE WRITER REFUSES AN OVERDRAW BY ONE MINOR UNIT (scale 8)', $scale8Why);

                continue;
            }

            $params->set('default_currency', (int) $row->number);
            $drainWallet('payment-amount-suite: 6c.12 scale ' . (int) $row->decimal_place);
            $fund(1.0, 'payment-amount-suite: 6c.12 funding');
            $balance    = CustomerCreditLedger::balance($memberId);
            $rowsBefore = $walletRows();
            $overdraw   = 'accepted';

            try {
                $entry = CustomerCreditLedger::debit($memberId, $balance + $minorUnit($row), note: 'payment-amount-suite: 6c.12 overdraw');
                $creditRowsCreated[] = (int) $entry->id;
            } catch (\Throwable $e) {
                $overdraw = $e->getMessage();
            }

            check('6c. THE WRITER REFUSES AN OVERDRAW BY ONE MINOR UNIT (scale ' . (int) $row->decimal_place . ')', [
                str_contains($overdraw, 'insufficient credit'),
                $walletRows(),
                $eight(CustomerCreditLedger::balance($memberId)),
            ], [true, $rowsBefore, $eight($balance)]);
        }

        // ── [6c.13] applyCreditNote()'s one-document-one-credit guard ──────
        // The production caller is OrderController::issueDocument when the
        // credit destination is the wallet. The note header is planted rather
        // than issued: what is under test is the ledger's invariant, and it must
        // hold whoever wrote the document.
        $params->set('default_currency', (int) $eur->number);
        $drainWallet('payment-amount-suite: 6c.13');
        $noteOrder = $orderIn($eur, 50.0);
        $anyPaymentMethod = (int) $db->setQuery(
            "SELECT id FROM `{$p}alfa_payments` WHERE state = 1 ORDER BY id",
            0,
            1,
        )->loadResult();
        $paymentsMark = $logSize($paymentsLog);
        $collected = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::create([
            'id_order'           => (int) $noteOrder->id,
            'payment_type'       => 'payment',
            'transaction_status' => 'completed',
            'amount'             => 50.0,
            'id_payment_method'  => $anyPaymentMethod,
            'payment_method'     => 'payment-amount-suite',
            'transaction_id'     => 'PASCN' . (int) $noteOrder->id,
        ]);
        $collectedWhy = (int) $collected > 0 ? '' : trim($logSince($paymentsLog, $paymentsMark));
        $note = (object) [
            'doc_type'         => 'credit_note',
            'status'           => 1,
            'id_order'         => (int) $noteOrder->id,
            'number_formatted' => 'PAS-CN-' . (int) $noteOrder->id,
            'issue_date'       => gmdate('Y-m-d H:i:s'),
            'id_currency'      => (int) $eur->id,
            'currency_code'    => 'EUR',
            'conversion_rate'  => 1.0,
            'total_tax_excl'   => 10.0,
            'total_tax_incl'   => 10.0,
            'created'          => gmdate('Y-m-d H:i:s'),
        ];
        $db->insertObject('#__alfa_documents', $note, 'id');
        $documentsCreated[] = (int) $note->id;

        $collectedRow = $db->setQuery(
            "SELECT payment_type, transaction_status, amount FROM `{$p}alfa_order_payments` WHERE id = " . (int) $collected,
        )->loadAssoc() ?: [];

        check('6c. non-vacuous: the note\'s order has collected money it can give back', [
            (int) $collected > 0,
            $collectedWhy,
            (string) ($collectedRow['payment_type'] ?? ''),
            (string) ($collectedRow['transaction_status'] ?? ''),
            $eight(\Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::refundableNow((int) $noteOrder->id)->getAmount()),
            $eight(\Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper::getOrderTotal((int) $noteOrder->id)->getAmount()),
        ], [true, '', 'payment', 'completed', '50.00000000', '50.00000000']);

        $firstCredit  = 'accepted';
        $secondCredit = 'accepted';

        // Added 2026-09-25 (P-W2 fix pass, reviews F1 and RR-2): the second
        // refusal is also kept whole, so [6c.15] reads its plain reason at
        // runtime. This check is unchanged.
        $secondRefusal = null;

        try {
            $entry = CustomerCreditLedger::applyCreditNote($note, $memberId);
            $creditRowsCreated[] = (int) $entry->id;
        } catch (\Throwable $e) {
            $firstCredit = $e->getMessage();
        }

        try {
            $entry = CustomerCreditLedger::applyCreditNote($note, $memberId);
            $creditRowsCreated[] = (int) $entry->id;
        } catch (\Throwable $e) {
            $secondCredit  = $e->getMessage();
            $secondRefusal = $e;
        }

        // Re-authored 2026-10-02 (unit WALLET-WORDS, W7): the refusal names
        // the customer's credit account, as every sentence staff read does.
        check('6c. A CREDIT NOTE FUNDS A WALLET EXACTLY ONCE', [
            $firstCredit,
            str_contains($secondCredit, 'has already been paid into the customer\'s credit account'),
            (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions`
                  WHERE source_type = 'credit_note' AND source_id = " . (int) $note->id,
            )->loadResult(),
        ], ['accepted', true, 1]);

        // ── [6c.14] applyCreditNote()'s positive-amount guard, at scale 8 ──
        // The credit-note rail's first question is "is this money?". At scale 8
        // one minor unit is 0.00000001, a hundred times finer than the tolerance
        // that used to answer it, and the document column holds decimal(24,8) —
        // so a note the shop can issue was refused as having "no positive
        // amount" and the customer's refund never reached the wallet. [6c.13]
        // cannot carry this arm: its note is worth 10.00 under the EUR default,
        // which every tolerance in the file accepts.
        if ($scale8 === null) {
            skipped('6c. A ONE-MINOR-UNIT CREDIT NOTE REACHES THE WALLET (scale 8)', $scale8Why);
        } else {
            $params->set('default_currency', (int) $scale8->number);
            $drainWallet('payment-amount-suite: 6c.14');
            $tinyNoteOrder = $orderIn($scale8, 50.0);
            $paymentsMark  = $logSize($paymentsLog);
            $tinyCollected = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::create([
                'id_order'           => (int) $tinyNoteOrder->id,
                'payment_type'       => 'payment',
                'transaction_status' => 'completed',
                'amount'             => 50.0,
                'id_payment_method'  => $anyPaymentMethod,
                'payment_method'     => 'payment-amount-suite',
                'transaction_id'     => 'PASCN8' . (int) $tinyNoteOrder->id,
            ]);
            $tinyCollectedWhy = (int) $tinyCollected > 0 ? '' : trim($logSince($paymentsLog, $paymentsMark));
            $tinyUnit         = $minorUnit($scale8);
            $tinyNote         = (object) [
                'doc_type'         => 'credit_note',
                'status'           => 1,
                'id_order'         => (int) $tinyNoteOrder->id,
                'number_formatted' => 'PAS-CN8-' . (int) $tinyNoteOrder->id,
                'issue_date'       => gmdate('Y-m-d H:i:s'),
                'id_currency'      => (int) $scale8->id,
                'currency_code'    => (string) $scale8->code,
                'conversion_rate'  => 1.0,
                'total_tax_excl'   => $tinyUnit,
                'total_tax_incl'   => $tinyUnit,
                'created'          => gmdate('Y-m-d H:i:s'),
            ];
            $db->insertObject('#__alfa_documents', $tinyNote, 'id');
            $documentsCreated[] = (int) $tinyNote->id;

            $tinyCredit = 'accepted';

            try {
                $entry = CustomerCreditLedger::applyCreditNote($tinyNote, $memberId);
                $creditRowsCreated[] = (int) $entry->id;
            } catch (\Throwable $e) {
                $tinyCredit = $e->getMessage();
            }

            check('6c. A ONE-MINOR-UNIT CREDIT NOTE REACHES THE WALLET (scale 8)', [
                (int) $tinyCollected > 0,
                $tinyCollectedWhy,
                $tinyCredit,
                $lastEntry(),
                (int) $db->setQuery(
                    "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions`
                      WHERE source_type = 'credit_note' AND source_id = " . (int) $tinyNote->id,
                )->loadResult(),
            ], [true, '', 'accepted', $eight($tinyUnit), 1]);
        }

        // ── [6c.15] the ONE wallet contract, asked before a number is drawn ─
        // CustomerCreditLedger::creditNoteRefusal() is the one answer to "may
        // this credit note be paid into this account", shared by every manual
        // credit workflow and asked before the note is numbered
        // (w16-wallet-ceiling-at-issue B; w19-order-screen-wallet-prechecks A).
        // It answers in the ledger's own words, the ones applyCreditNote()
        // throws after the commit, so the expected sentences are written out
        // here and never read back from the code under test; the ceiling
        // sentence is built from Money::format() of its two figures.
        $params->set('default_currency', (int) $eur->number);
        $eurMoney     = static fn (float $amount): string => Money::of($amount, Currency::loadById((int) $eur->id))->format();
        $cent         = $minorUnit($eur);
        $ceilingOrder = $orderIn($eur, 50.0);
        $paymentsMark = $logSize($paymentsLog);
        $ceilingPaid  = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::create([
            'id_order'           => (int) $ceilingOrder->id,
            'payment_type'       => 'payment',
            'transaction_status' => 'completed',
            'amount'             => 50.0,
            'id_payment_method'  => $anyPaymentMethod,
            'payment_method'     => 'payment-amount-suite',
            'transaction_id'     => 'PASCN15' . (int) $ceilingOrder->id,
        ]);
        $ceilingPaidWhy = (int) $ceilingPaid > 0 ? '' : trim($logSince($paymentsLog, $paymentsMark));

        // An account that existed and was deleted: the order's id_user snapshot
        // outlives it. Recorded for the teardown before it is removed.
        $goneUser = (object) [
            'name'         => 'Alfa Wallet Gone',
            'username'     => 'alfa.wallet.gone.' . bin2hex(random_bytes(4)),
            'email'        => bin2hex(random_bytes(6)) . '@example.test',
            'password'     => '',
            'block'        => 0,
            'sendEmail'    => 0,
            'registerDate' => gmdate('Y-m-d H:i:s'),
            'params'       => '{}',
            'authProvider' => '',
        ];
        $db->insertObject('#__users', $goneUser, 'id');
        $goneUserId     = (int) $goneUser->id;
        $usersCreated[] = $goneUserId;
        $db->setQuery('DELETE FROM `' . $p . 'users` WHERE id = ' . $goneUserId)->execute();

        // Added 2026-10-01 (unit P-W3; w22-wallet-valid-account B, the owner's
        // words: "Before numbering, refuse an administrator-blocked account;
        // allow an account merely awaiting activation. Keep the underlying
        // wallet write/clawback capable of operating on an existing account so
        // void/unwind remains possible."). The platform keeps an account's
        // state in two columns that are read together. An account an
        // administrator blocked is block = 1 with no activation code. No code
        // is '' or '0': the platform's own screens read both as activated, and
        // the Super User its installer made on this install carries '0'. An
        // account awaiting activation is block = 1 WITH a code. An active
        // account with a password reset pending is block = 0 with the reset
        // token in the same column. One disposable account per state, each
        // recorded for the teardown before anything is done with it; the
        // teardown also removes the wallet rows they hold.
        //
        // Re-authored 2026-10-01 (unit P-W3 fix pass; review F1). A code in
        // the activation column does not by itself mean awaiting activation:
        // a password reset keeps its token there, and neither a block nor an
        // unblock clears the column. So an account an administrator blocked
        // can still carry one, and the contract tells it from an account
        // awaiting activation by two more columns of the same row: the
        // platform sets lastvisitDate at sign-in and lastResetTime when a
        // reset is asked for, and it refuses both to a blocked account, so
        // either date on a blocked account means it was active once. Each
        // account is now written as the platform writes that state (Joomla
        // 6.1.3, read from this install's copy): a registration code is
        // ApplicationHelper::getHash() of a random password, a reset request
        // stores UserHelper::hashPassword() of its token and sets
        // lastResetTime and resetCount, a sign-in sets lastvisitDate.
        $accountIn = static function (string $state, int $block, string $activation, ?string $signedIn = null, ?string $resetAsked = null) use ($db, &$usersCreated): int {
            $row = (object) [
                'name'          => 'Alfa Wallet ' . $state,
                'username'      => 'alfa.wallet.' . $state . '.' . bin2hex(random_bytes(4)),
                'email'         => bin2hex(random_bytes(6)) . '@example.test',
                'password'      => '',
                'block'         => $block,
                'sendEmail'     => 0,
                'registerDate'  => gmdate('Y-m-d H:i:s'),
                'lastvisitDate' => $signedIn,
                'activation'    => $activation,
                'params'        => '{}',
                'lastResetTime' => $resetAsked,
                'resetCount'    => $resetAsked === null ? 0 : 1,
                'authProvider'  => '',
            ];
            $db->insertObject('#__users', $row, 'id');
            $usersCreated[] = (int) $row->id;

            return (int) $row->id;
        };
        $registrationCode = static fn (): string => \Joomla\CMS\Application\ApplicationHelper::getHash(\Joomla\CMS\User\UserHelper::genRandomPassword());
        $resetToken       = static fn (): string => \Joomla\CMS\User\UserHelper::hashPassword(
            \Joomla\CMS\Application\ApplicationHelper::getHash(\Joomla\CMS\User\UserHelper::genRandomPassword()),
        );
        $accountsNow      = gmdate('Y-m-d H:i:s');

        // Neither date on the two blocked accounts without a code: the block
        // alone answers for them.
        $blockedUserId  = $accountIn('blocked', 1, '');
        $blockedZeroId  = $accountIn('blocked0', 1, '0');
        $awaitingUserId = $accountIn('awaiting', 1, $registrationCode());
        $resetUserId    = $accountIn('reset', 0, $resetToken(), $accountsNow, $accountsNow);
        // Active now. It is credited first and blocked afterwards.
        $heldUserId     = $accountIn('held', 0, '');

        // Blocked by an administrator after they were active, each still
        // carrying a code: a reset asked for and never finished; the same by a
        // customer who never signed in; and a registration code that an
        // Unblock (not an Activate) left on an account that then signed in.
        $blockedResetId  = $accountIn('blockedreset', 1, $resetToken(), $accountsNow, $accountsNow);
        $blockedUnseenId = $accountIn('blockedunseen', 1, $resetToken(), null, $accountsNow);
        $blockedCodeId   = $accountIn('blockedcode', 1, $registrationCode(), $accountsNow);

        // The one state no column separates from awaiting activation:
        // registered under activation, unblocked with Unblock, never signed
        // in, no reset asked for, then blocked again. It is walked there as
        // the platform's Users screen writes each step (block, and
        // resetCount = 0 on the unblock).
        $reblockedUserId = $accountIn('reblocked', 1, $registrationCode());
        $db->setQuery("UPDATE `{$p}users` SET block = 0, resetCount = 0 WHERE id = {$reblockedUserId}")->execute();
        $db->setQuery("UPDATE `{$p}users` SET block = 1 WHERE id = {$reblockedUserId}")->execute();

        // An account's two columns, read raw: [block, '' | '0' | 'code'].
        $stateOf = static function (int $userId) use ($db, $p): array {
            $row = $db->setQuery("SELECT block, activation FROM `{$p}users` WHERE id = {$userId}")->loadObject();

            if ($row === null) {
                return ['gone'];
            }

            return [(int) $row->block, \in_array((string) $row->activation, ['', '0'], true) ? (string) $row->activation : 'code'];
        };

        // What the platform recorded of an account's past, read raw:
        // [signed in, asked for a reset, resetCount, the code's shape].
        $pastOf = static function (int $userId) use ($db, $p): array {
            $row = $db->setQuery("SELECT activation, lastvisitDate, lastResetTime, resetCount FROM `{$p}users` WHERE id = {$userId}")->loadObject();

            if ($row === null) {
                return ['gone'];
            }

            $code = (string) $row->activation;

            return [
                $row->lastvisitDate !== null,
                $row->lastResetTime !== null,
                (int) $row->resetCount,
                preg_match('/^[0-9a-f]{32}$/', $code) === 1 ? 'registration code' : (str_starts_with($code, '$') ? 'reset token' : 'none'),
            ];
        };

        // The notes these accounts are paid carry their own order and their
        // own collected 50.00, so no leg here moves the ceiling order's pool.
        $accountOrder = $orderIn($eur, 50.0);
        $paymentsMark = $logSize($paymentsLog);
        $accountPaid  = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::create([
            'id_order'           => (int) $accountOrder->id,
            'payment_type'       => 'payment',
            'transaction_status' => 'completed',
            'amount'             => 50.0,
            'id_payment_method'  => $anyPaymentMethod,
            'payment_method'     => 'payment-amount-suite',
            'transaction_id'     => 'PASCN15A' . (int) $accountOrder->id,
        ]);
        $accountPaidWhy = (int) $accountPaid > 0 ? '' : trim($logSince($paymentsLog, $paymentsMark));

        $foreignId   = $scale8 !== null ? (int) $scale8->id : 0;
        $foreignCode = $scale8 !== null ? (string) $scale8->code : '';

        // Re-authored 2026-09-25 (P-W review R-4, settled under the owner's
        // standing rule that staff read plain wording): the contract's answer is
        // what both screens print inside their frame, so it names no class;
        // applyCreditNote() throws the same sentence under 'CustomerCreditLedger: ',
        // which the logs record, so its legs expect the prefix. It throws it as a
        // CreditNoteRefusedException whose reason() is the plain sentence, the
        // one definition both screens print when the wallet credit fails after
        // the note is committed (MAIN SESSION NOTE 2026-09-25 ~13:15).
        // The ledger's words, verbatim.
        //
        // Re-authored 2026-10-02 (unit WALLET-WORDS). A reason states a fact;
        // what to do next is said by the sentence it is printed in, which
        // knows whether a number has been drawn. W1: the reason of a deleted
        // account no longer tells staff to credit it by hand (after numbering
        // it stood beside "Do not also credit the amount by hand."); it keeps
        // the user number, so the record can be found. W7: the account is
        // "customer credit" and "the customer's credit account" in every
        // reason, never "wallet" or "gateway". W2: the ceiling's goodwill hint
        // is carried apart from its reason ($wordsCeilingAlone is the reason).
        $wordsGuest   = 'a guest order has no credit account.';
        $wordsGone    = "the customer's account (user #{$goneUserId}) no longer exists.";
        $wordsForeign = 'the credit note is in a non-default currency (' . $foreignCode
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...(XXX); customer credit in a foreign currency...'.
            . '); customer credit in a foreign currency is not supported yet.';
        $wordsZero    = 'the credit note has no positive amount.';
        // Added 2026-10-01 (unit P-W3; w22-wallet-valid-account B): the
        // sentence of the option the owner chose, written out here.
        // Re-authored (copy-clean 2026-10-12, owner ruling): '...is blocked; return the money another way...'.
        $wordsBlocked = 'the customer account is blocked; return the money another way, or unblock the account first.';
        $wordsCeilingAlone = sprintf(
            // Re-authored (copy-clean 2026-10-12, owner ruling): the ceiling sentence reads '...(%s); money already refunded...' / '...(%s); a further...'.
            '%s exceeds what this order can still give back (%s); '
            . 'money already refunded via payments cannot also become customer credit.',
            $eurMoney(50.0 + $cent),
            $eurMoney(50.0),
        );
        $wordsCeiling = $wordsCeilingAlone . ' For goodwill unrelated to a refund, add manual credit from the customer profile.';
        $wordsVoided = 'CustomerCreditLedger: credit note PAS-CN15-' . (int) $ceilingOrder->id
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...has been voided; its money cannot be paid...'.
            . '-voided has been voided; its money cannot be paid into the customer\'s credit account.';
        $reasonVoided = 'credit note PAS-CN15-' . (int) $ceilingOrder->id
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...has been voided; its money cannot be paid...'.
            . '-voided has been voided; its money cannot be paid into the customer\'s credit account.';
        $thrown = static fn (string $words): string => 'CustomerCreditLedger: ' . $words;

        // The contract's answer for the ceiling order; a throw is reported as
        // such, never taken for a refusal.
        $contract = static function (int $userId, int $currencyId, string $currencyCode, float $amount) use ($ceilingOrder): ?string {
            try {
                return CustomerCreditLedger::creditNoteRefusal(
                    userId:       $userId,
                    orderId:      (int) $ceilingOrder->id,
                    currencyId:   $currencyId,
                    currencyCode: $currencyCode,
                    amount:       $amount,
                );
            } catch (\Throwable $e) {
                return 'threw ' . \get_class($e) . ': ' . $e->getMessage();
            }
        };

        // applyCreditNote()'s answer for a note header planted on the same
        // order, as [6c.13] plants one; a credit it accepts is recorded, and
        // each refusal is kept by tag for the plain-reason check.
        $plantedNotes    = [];
        $plantedRefusals = [];
        $applyPlanted    = static function (
            int $userId,
            int $currencyId,
            string $currencyCode,
            float $total,
            string $tag,
            int $status = \Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::STATUS_ISSUED,
        ) use ($db, $ceilingOrder, &$documentsCreated, &$creditRowsCreated, &$plantedNotes, &$plantedRefusals): string {
            $note = (object) [
                'doc_type'         => 'credit_note',
                'status'           => $status,
                'id_order'         => (int) $ceilingOrder->id,
                'number_formatted' => 'PAS-CN15-' . (int) $ceilingOrder->id . '-' . $tag,
                'issue_date'       => gmdate('Y-m-d H:i:s'),
                'id_currency'      => $currencyId,
                'currency_code'    => $currencyCode,
                'conversion_rate'  => 1.0,
                'total_tax_excl'   => $total,
                'total_tax_incl'   => $total,
                'created'          => gmdate('Y-m-d H:i:s'),
            ];
            $db->insertObject('#__alfa_documents', $note, 'id');
            $documentsCreated[] = (int) $note->id;
            $plantedNotes[]     = (int) $note->id;

            try {
                $entry = CustomerCreditLedger::applyCreditNote($note, $userId);
                $creditRowsCreated[] = (int) $entry->id;

                return 'accepted';
            } catch (\Throwable $e) {
                $plantedRefusals[$tag] = $e;

                return $e->getMessage();
            }
        };

        check('6c.15 non-vacuous: the order has 50.00 to give back, the account is gone, the two ceiling figures print differently', [
            (int) $ceilingPaid > 0,
            $ceilingPaidWhy,
            $eight(\Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::refundableNow(orderId: (int) $ceilingOrder->id)->getAmount()),
            $goneUserId > 0,
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}users` WHERE id = {$goneUserId}")->loadResult(),
            $eurMoney(50.0 + $cent) !== $eurMoney(50.0),
        ], [true, '', '50.00000000', true, 0, true]);

        check('6c.15 THE WALLET CONTRACT REFUSES IN THE LEDGER\'S OWN WORDS', [
            'guest'        => $contract(0, (int) $eur->id, 'EUR', 10.0),
            'deleted'      => $contract($goneUserId, (int) $eur->id, 'EUR', 10.0),
            'below a cent' => $contract($memberId, (int) $eur->id, 'EUR', 0.4 * $cent),
            'zero'         => $contract($memberId, (int) $eur->id, 'EUR', 0.0),
        ], [
            'guest'        => $wordsGuest,
            'deleted'      => $wordsGone,
            'below a cent' => $wordsZero,
            'zero'         => $wordsZero,
        ]);

        check(
            '6c.15 THE CEILING IS PART OF THE CONTRACT, IN WORDS THAT NAME BOTH FIGURES',
            $contract($memberId, (int) $eur->id, 'EUR', 50.0 + $cent),
            $wordsCeiling,
        );

        check('6c.15 AND IT ANSWERS NULL WHEN THE ACCOUNT CAN TAKE THE NOTE', [
            'within the pool' => $contract($memberId, (int) $eur->id, 'EUR', 10.0),
            'the whole pool'  => $contract($memberId, (int) $eur->id, 'EUR', 50.0),
            'one cent'        => $contract($memberId, (int) $eur->id, 'EUR', $cent),
        ], [
            'within the pool' => null,
            'the whole pool'  => null,
            'one cent'        => null,
        ]);

        // Added 2026-10-01 (unit P-W3; w22-wallet-valid-account B). Before a
        // note is numbered the contract also refuses an account an
        // administrator blocked, and only that one: the block flag is read
        // with the activation column, so an account awaiting activation and an
        // active account with a password reset pending are answered as any
        // other account. The amount fits the pool in every leg, so nothing but
        // the account's state can refuse.
        check('6c.15 non-vacuous: one disposable account per state, the member is not blocked, and their own order has 50.00 to give back', [
            'blocked by an administrator' => $stateOf($blockedUserId),
            'blocked, activation 0'       => $stateOf($blockedZeroId),
            'awaiting activation'         => $stateOf($awaitingUserId),
            'password reset pending'      => $stateOf($resetUserId),
            'active, blocked later'       => $stateOf($heldUserId),
            'the member'                  => $stateOf($memberId)[0],
            'their order'                 => [
                (int) $accountPaid > 0,
                $accountPaidWhy,
                $eight(\Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::refundableNow(orderId: (int) $accountOrder->id)->getAmount()),
            ],
        ], [
            'blocked by an administrator' => [1, ''],
            'blocked, activation 0'       => [1, '0'],
            'awaiting activation'         => [1, 'code'],
            'password reset pending'      => [0, 'code'],
            'active, blocked later'       => [0, ''],
            'the member'                  => 0,
            'their order'                 => [true, '', '50.00000000'],
        ]);

        check('6c.15 THE WALLET CONTRACT REFUSES AN ACCOUNT AN ADMINISTRATOR BLOCKED', [
            'blocked'                     => $contract($blockedUserId, (int) $eur->id, 'EUR', 10.0),
            'blocked, activation 0'       => $contract($blockedZeroId, (int) $eur->id, 'EUR', 10.0),
        ], [
            'blocked'                     => $wordsBlocked,
            'blocked, activation 0'       => $wordsBlocked,
        ]);

        check('6c.15 AND IT TAKES AN ACCOUNT AWAITING ACTIVATION, AND ONE WITH A PASSWORD RESET PENDING', [
            'awaiting activation'    => $contract($awaitingUserId, (int) $eur->id, 'EUR', 10.0),
            'password reset pending' => $contract($resetUserId, (int) $eur->id, 'EUR', 10.0),
        ], [
            'awaiting activation'    => null,
            'password reset pending' => null,
        ]);

        // Added 2026-10-01 (unit P-W3 fix pass; review F1). An account an
        // administrator blocked is refused whatever its activation column
        // still holds. Three accounts were active once and were then blocked
        // while carrying a code: the token of a password reset that was never
        // finished, the same on an account that never signed in, and a
        // registration code that an Unblock left behind on an account that
        // then signed in. The check read the code alone and took all three
        // for accounts awaiting activation, so store credit was numbered and
        // paid into accounts their customers cannot reach.
        check('6c.15 non-vacuous: each account blocked after it was active carries a code and what the platform recorded of its past, and an account awaiting activation carries a code and no past', [
            'blocked after a reset'                  => [$stateOf($blockedResetId), $pastOf($blockedResetId)],
            'blocked after a reset, never signed in' => [$stateOf($blockedUnseenId), $pastOf($blockedUnseenId)],
            'blocked, registration code left'        => [$stateOf($blockedCodeId), $pastOf($blockedCodeId)],
            'awaiting activation'                    => [$stateOf($awaitingUserId), $pastOf($awaitingUserId)],
            'unblocked and blocked again'            => [$stateOf($reblockedUserId), $pastOf($reblockedUserId)],
            'password reset pending'                 => [$stateOf($resetUserId), $pastOf($resetUserId)],
            'blocked, no code'                       => [$pastOf($blockedUserId), $pastOf($blockedZeroId)],
        ], [
            'blocked after a reset'                  => [[1, 'code'], [true, true, 1, 'reset token']],
            'blocked after a reset, never signed in' => [[1, 'code'], [false, true, 1, 'reset token']],
            'blocked, registration code left'        => [[1, 'code'], [true, false, 0, 'registration code']],
            'awaiting activation'                    => [[1, 'code'], [false, false, 0, 'registration code']],
            'unblocked and blocked again'            => [[1, 'code'], [false, false, 0, 'registration code']],
            'password reset pending'                 => [[0, 'code'], [true, true, 1, 'reset token']],
            'blocked, no code'                       => [[false, false, 0, 'none'], [false, false, 0, 'none']],
        ]);

        check('6c.15 THE WALLET CONTRACT REFUSES AN ACCOUNT BLOCKED AFTER IT WAS ACTIVE, WHATEVER CODE IT STILL CARRIES', [
            'blocked after a reset'                  => $contract($blockedResetId, (int) $eur->id, 'EUR', 10.0),
            'blocked after a reset, never signed in' => $contract($blockedUnseenId, (int) $eur->id, 'EUR', 10.0),
            'blocked, registration code left'        => $contract($blockedCodeId, (int) $eur->id, 'EUR', 10.0),
        ], [
            'blocked after a reset'                  => $wordsBlocked,
            'blocked after a reset, never signed in' => $wordsBlocked,
            'blocked, registration code left'        => $wordsBlocked,
        ]);

        // Pinned as PASSING, on purpose. An account that was unblocked with
        // Unblock and blocked again without ever signing in or asking for a
        // reset carries exactly the columns of an account awaiting activation,
        // and the platform still activates it with the code its customer was
        // mailed, which lifts that block. No column tells the two apart, and
        // refusing it would refuse every account that is merely awaiting
        // activation.
        check('6c.15 AND IT STILL TAKES AN ACCOUNT THE PLATFORM WOULD ACTIVATE BY ITS CODE, EVEN ONE UNBLOCKED AND BLOCKED AGAIN', [
            'unblocked and blocked again' => $contract($reblockedUserId, (int) $eur->id, 'EUR', 10.0),
        ], [
            'unblocked and blocked again' => null,
        ]);

        // The block is judged right after the account is found and before the
        // currency: each input below would also fail a later check, and the
        // block is the one that answers. (An account that is gone has no row
        // to carry a block, so "exists" is before it by construction.)
        $blockFirstGot = [
            'before the amount'  => $contract($blockedUserId, (int) $eur->id, 'EUR', 0.0),
            'before the ceiling' => $contract($blockedUserId, (int) $eur->id, 'EUR', 50.0 + $cent),
        ];
        $blockFirstWant = [
            'before the amount'  => $wordsBlocked,
            'before the ceiling' => $wordsBlocked,
        ];

        if ($scale8 === null) {
            skipped('6c.15 THE BLOCK IS JUDGED BEFORE THE CURRENCY (the currency leg)', $scale8Why);
        } else {
            $blockFirstGot['before the currency']  = $contract($blockedUserId, $foreignId, $foreignCode, 10.0);
            $blockFirstWant['before the currency'] = $wordsBlocked;
        }

        check('6c.15 THE BLOCK IS JUDGED BEFORE THE CURRENCY, THE AMOUNT AND THE CEILING', $blockFirstGot, $blockFirstWant);

        $applyWords = [
            'guest'   => $applyPlanted(0, (int) $eur->id, 'EUR', 10.0, 'guest'),
            'deleted' => $applyPlanted($goneUserId, (int) $eur->id, 'EUR', 10.0, 'deleted'),
            'zero'    => $applyPlanted($memberId, (int) $eur->id, 'EUR', 0.4 * $cent, 'zero'),
            'ceiling' => $applyPlanted($memberId, (int) $eur->id, 'EUR', 50.0 + $cent, 'ceiling'),
        ];
        $applyWant = [
            'guest'   => $thrown($wordsGuest),
            'deleted' => $thrown($wordsGone),
            'zero'    => $thrown($wordsZero),
            'ceiling' => $thrown($wordsCeiling),
        ];
        $reasonWant = [
            'guest'   => [CreditNoteRefusedException::class, $wordsGuest],
            'deleted' => [CreditNoteRefusedException::class, $wordsGone],
            'zero'    => [CreditNoteRefusedException::class, $wordsZero],
            'ceiling' => [CreditNoteRefusedException::class, $wordsCeiling],
        ];

        if ($scale8 === null) {
            skipped('6c.15 THE WALLET CONTRACT REFUSES A FOREIGN CURRENCY IN THE LEDGER\'S WORDS', $scale8Why);
            skipped('6c.15 ITS CHECKS RUN IN THE LEDGER\'S ORDER', $scale8Why);
        } else {
            check(
                '6c.15 THE WALLET CONTRACT REFUSES A FOREIGN CURRENCY IN THE LEDGER\'S WORDS',
                $contract($memberId, $foreignId, $foreignCode, 10.0),
                $wordsForeign,
            );

            // Each input below would fail every later check too; the first
            // check in the ledger's order is the one that answers.
            check('6c.15 ITS CHECKS RUN IN THE LEDGER\'S ORDER', [
                'account before the rest'       => $contract(0, $foreignId, $foreignCode, 0.0),
                'deleted before the rest'       => $contract($goneUserId, $foreignId, $foreignCode, 0.0),
                'currency before amount'        => $contract($memberId, $foreignId, $foreignCode, 0.0),
                'currency before the ceiling'   => $contract($memberId, $foreignId, $foreignCode, 50.0 + $cent),
                'account before the ceiling'    => $contract($goneUserId, (int) $eur->id, 'EUR', 50.0 + $cent),
            ], [
                'account before the rest'       => $wordsGuest,
                'deleted before the rest'       => $wordsGone,
                'currency before amount'        => $wordsForeign,
                'currency before the ceiling'   => $wordsForeign,
                'account before the ceiling'    => $wordsGone,
            ]);

            $applyWords['foreign'] = $applyPlanted($memberId, $foreignId, $foreignCode, 10.0, 'foreign');
            $applyWant['foreign']  = $thrown($wordsForeign);
            $reasonWant['foreign'] = [CreditNoteRefusedException::class, $wordsForeign];
        }

        // Added 2026-09-25 (P-W2 fix pass, reviews F1 and RR-2): three more
        // refusals that can reach a screen after the note is committed are
        // driven at runtime, not only pinned in the source. A note already in a
        // wallet is [6c.13]'s second credit. The order gone and the note gone
        // need no row: the header names an id no row carries, the ledger refuses
        // it under its locks inside a transaction it rolls back, and nothing is
        // written. The id is far above any id this install will draw, so no
        // other session can create that row during the run.
        $absentId     = 2147483647;
        $absentHeader = static function (int $orderId, int $documentId, string $tag) use ($eur, $memberId, $ceilingOrder, &$creditRowsCreated, &$plantedRefusals): string {
            $header = (object) [
                'id'               => $documentId,
                'doc_type'         => 'credit_note',
                'status'           => \Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::STATUS_ISSUED,
                'id_order'         => $orderId,
                'number_formatted' => 'PAS-CN15-' . (int) $ceilingOrder->id . '-' . $tag,
                'id_currency'      => (int) $eur->id,
                'currency_code'    => 'EUR',
                'total_tax_excl'   => 10.0,
                'total_tax_incl'   => 10.0,
            ];

            try {
                $entry = CustomerCreditLedger::applyCreditNote($header, $memberId);
                $creditRowsCreated[] = (int) $entry->id;

                return 'accepted';
            } catch (\Throwable $e) {
                $plantedRefusals[$tag] = $e;

                return $e->getMessage();
            }
        };
        $wordsOrderGone = 'the credit note\'s order no longer exists.';
        $wordsNoteGone  = 'the credit note no longer exists.';
        $wordsCredited  = 'credit note PAS-CN-' . (int) $noteOrder->id
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...credit account; its money cannot be paid in twice.'.
            . ' has already been paid into the customer\'s credit account; its money cannot be paid in twice.';

        check('6c.15 non-vacuous: no order and no document carries the absent id, the ceiling order exists', [
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$absentId}")->loadResult(),
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id = {$absentId}")->loadResult(),
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = " . (int) $ceilingOrder->id)->loadResult(),
        ], [0, 0, 1]);

        $applyWords['order gone']       = $absentHeader($absentId, $absentId, 'order gone');
        $applyWords['note gone']        = $absentHeader((int) $ceilingOrder->id, $absentId, 'note gone');
        $applyWords['already credited'] = $secondCredit;
        $applyWant['order gone']        = $thrown($wordsOrderGone);
        $applyWant['note gone']         = $thrown($wordsNoteGone);
        $applyWant['already credited']  = $thrown($wordsCredited);
        $reasonWant['order gone']       = [CreditNoteRefusedException::class, $wordsOrderGone];
        $reasonWant['note gone']        = [CreditNoteRefusedException::class, $wordsNoteGone];

        // Added 2026-09-25 (P-W2 fix pass 2, review F4): a note already paid in
        // full is driven at runtime too. It can reach a screen after the note
        // is committed: the note refunded through the gateway, then its wallet
        // credit retried. A fresh note on the ceiling order is settled in full
        // by a gateway refund stamped with it; the order keeps headroom (50.00
        // collected, 10.00 refunded), so the order's ceiling passes and the
        // note's own ceiling answers. It runs after every leg that reads the
        // whole 50.00 pool; its rows go with the ceiling order in the teardown.
        $paidNote = (object) [
            'doc_type'         => 'credit_note',
            'status'           => \Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::STATUS_ISSUED,
            'id_order'         => (int) $ceilingOrder->id,
            'number_formatted' => 'PAS-CN15-' . (int) $ceilingOrder->id . '-paid in full',
            'issue_date'       => gmdate('Y-m-d H:i:s'),
            'id_currency'      => (int) $eur->id,
            'currency_code'    => 'EUR',
            'conversion_rate'  => 1.0,
            'total_tax_excl'   => 10.0,
            'total_tax_incl'   => 10.0,
            'created'          => gmdate('Y-m-d H:i:s'),
        ];
        $db->insertObject('#__alfa_documents', $paidNote, 'id');
        $documentsCreated[] = (int) $paidNote->id;
        $plantedNotes[]     = (int) $paidNote->id;

        $paymentsMark = $logSize($paymentsLog);
        $paidRefund   = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::create([
            'id_order'           => (int) $ceilingOrder->id,
            'id_document'        => (int) $paidNote->id,
            'payment_type'       => 'refund',
            'transaction_status' => 'completed',
            'amount'             => 10.0,
            'id_payment_method'  => $anyPaymentMethod,
            'payment_method'     => 'payment-amount-suite',
            'transaction_id'     => 'PASCN15R' . (int) $paidNote->id,
        ]);
        $paidRefundWhy = (int) $paidRefund > 0 ? '' : trim($logSince($paymentsLog, $paymentsMark));

        check('6c.15 non-vacuous: a gateway refund settles the note in full, the order keeps headroom for it, the wallet holds none of it', [
            (int) $paidRefund > 0,
            $paidRefundWhy,
            $eight(\Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::settledRefundForDocument((int) $paidNote->id)),
            $eight(\Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::refundableNow(orderId: (int) $ceilingOrder->id)->getAmount()),
            $eight(CustomerCreditLedger::creditNoteNet((int) $paidNote->id)),
        ], [true, '', '10.00000000', '40.00000000', '0.00000000']);

        // Added 2026-10-05 (unit SMALL-FIXES, item 1; the WALLET-WORDS unit's
        // open point 7). A refund past the note's ceiling is refused in a line
        // staff read on the screen as well as in the log, and it named the
        // customer's credit account "the wallet". It names it in the one term.
        // One more minor unit against the note this leg settled in full is
        // refused there, and nothing is written. The ledger's warnings go to
        // the orders log.
        // The ledger queues its sentence for staff screens only, the
        // administrator and the API, never on a storefront request: the write
        // runs as the administrator application here, which shares this run's
        // language, and the site application is put back after it. Staff read
        // the note's own sentence, what it has left to refund.
        $ceilingMark  = $logSize($ordersLog);
        $staffApp     = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
        $staffApp->loadLanguage($app->getLanguage());
        $staffApp->getMessageQueue(true);
        Factory::$application = $staffApp;

        try {
            $pastCeiling  = \Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::create([
                'id_order'           => (int) $ceilingOrder->id,
                'id_document'        => (int) $paidNote->id,
                'payment_type'       => 'refund',
                'transaction_status' => 'completed',
                'amount'             => 0.01,
                'id_payment_method'  => $anyPaymentMethod,
                'payment_method'     => 'payment-amount-suite',
                'transaction_id'     => 'PASCN15B' . (int) $paidNote->id,
            ]);
            $ceilingShown = implode("\n", array_map('strval', array_column($staffApp->getMessageQueue(true), 'message')));
        } finally {
            Factory::$application = $app;
        }

        $ceilingLine  = $logSince($ordersLog, $ceilingMark);

        check('6c.15b A REFUND PAST THE NOTE\'S CEILING IS REFUSED NAMING THE CUSTOMER\'S CREDIT ACCOUNT, NEVER THE WALLET, IN THE LOG AND ON THE SCREEN; NOTHING IS WRITTEN', [
            (int) $pastCeiling,
            str_contains($ceilingLine, "would pay credit note #" . (int) $paidNote->id . ' twice'),
            str_contains($ceilingLine, "already returned to the customer's credit account and through the gateway"),
            str_contains($ceilingShown, 'went back to the customer&#039;s credit account and through the gateway'),
            preg_match('/wallet/i', $ceilingLine . $ceilingShown),
            $eight(\Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger::settledRefundForDocument((int) $paidNote->id)),
        ], [0, true, true, true, 0, '10.00000000']);

        $wordsPaid = sprintf(
            'credit note PAS-CN15-%d-paid in full has already been paid %s of %s through the customer\'s credit account'
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...refunds recorded against it; paying in %s more...'.
            . ' and refunds recorded against it; paying in %s more would pay it twice.',
            (int) $ceilingOrder->id,
            $eurMoney(10.0),
            $eurMoney(10.0),
            $eurMoney(10.0),
        );

        try {
            $entry = CustomerCreditLedger::applyCreditNote($paidNote, $memberId);
            $creditRowsCreated[]        = (int) $entry->id;
            $applyWords['paid in full'] = 'accepted';
        } catch (\Throwable $e) {
            $plantedRefusals['paid in full'] = $e;
            $applyWords['paid in full']      = $e->getMessage();
        }

        $applyWant['paid in full']  = $thrown($wordsPaid);
        $reasonWant['paid in full'] = [CreditNoteRefusedException::class, $wordsPaid];

        // Added 2026-10-01 (unit P-W3; w22-wallet-valid-account B): the wallet
        // write of a note asks the same account check before its transaction,
        // so it refuses an account an administrator blocked in the same words,
        // as its refusal class. A note numbered while the account was active
        // is therefore not paid into it once it is blocked: the screen shows
        // the reason, and a retry lands once the account is unblocked. The leg
        // comes after every leg that reads the ceiling order's pool.
        $applyWords['blocked'] = $applyPlanted($blockedUserId, (int) $eur->id, 'EUR', 10.0, 'blocked');
        $applyWant['blocked']  = $thrown($wordsBlocked);
        $reasonWant['blocked'] = [CreditNoteRefusedException::class, $wordsBlocked];

        // Added 2026-10-01 (unit P-W3 fix pass; review F1): the wallet write
        // refuses the three accounts blocked after they were active in the
        // same words, whatever code they still carry.
        foreach ([
            'blocked after a reset'                  => $blockedResetId,
            'blocked after a reset, never signed in' => $blockedUnseenId,
            'blocked, registration code left'        => $blockedCodeId,
        ] as $blockedTag => $blockedId) {
            $applyWords[$blockedTag] = $applyPlanted($blockedId, (int) $eur->id, 'EUR', 10.0, $blockedTag);
            $applyWant[$blockedTag]  = $thrown($wordsBlocked);
            $reasonWant[$blockedTag] = [CreditNoteRefusedException::class, $wordsBlocked];
        }

        check('6c.15 applyCreditNote() REFUSES EACH WITH THE SAME WORDS UNDER THE LEDGER\'S PREFIX', $applyWords, $applyWant);

        // Added 2026-10-01 (unit P-W3; w22-wallet-valid-account B). The
        // accounts the contract takes are paid, and the wallet's own write
        // keeps working on an account an administrator blocked: the owner's
        // "Keep the underlying wallet write/clawback capable of operating on an
        // existing account so void/unwind remains possible." Each note is a
        // header planted on the accounts' own order, as [6c.13] plants one.
        $accountNote = static function (string $tag, string $docType = 'credit_note') use ($db, $eur, $accountOrder, &$documentsCreated): object {
            $note = (object) [
                'doc_type'         => $docType,
                'status'           => \Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::STATUS_ISSUED,
                'id_order'         => (int) $accountOrder->id,
                'number_formatted' => 'PAS-CN15A-' . (int) $accountOrder->id . '-' . $tag,
                'issue_date'       => gmdate('Y-m-d H:i:s'),
                'id_currency'      => (int) $eur->id,
                'currency_code'    => 'EUR',
                'conversion_rate'  => 1.0,
                'total_tax_excl'   => 10.0,
                'total_tax_incl'   => 10.0,
                'created'          => gmdate('Y-m-d H:i:s'),
            ];
            $db->insertObject('#__alfa_documents', $note, 'id');
            $documentsCreated[] = (int) $note->id;

            return $note;
        };
        // One call, answered 'accepted' or with the failure's own words.
        $attempt = static function (callable $call): string {
            try {
                $call();

                return 'accepted';
            } catch (\Throwable $e) {
                return \get_class($e) . ': ' . $e->getMessage();
            }
        };
        $noteRows = static fn (object $note): int => (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions`
              WHERE source_type = 'credit_note' AND source_id = " . (int) $note->id,
        )->loadResult();
        $walletOf = static fn (int $userId): string => $eight(CustomerCreditLedger::balance($userId));

        $awaitingNote = $accountNote('awaiting');
        $resetNote    = $accountNote('reset');
        $awaitingPaid = $attempt(static fn () => CustomerCreditLedger::applyCreditNote(document: $awaitingNote, userId: $awaitingUserId));
        $resetPaid    = $attempt(static fn () => CustomerCreditLedger::applyCreditNote(document: $resetNote, userId: $resetUserId));

        check('6c.15 applyCreditNote() PAYS A NOTE INTO AN ACCOUNT AWAITING ACTIVATION, AND INTO ONE WITH A PASSWORD RESET PENDING', [
            'awaiting activation'    => [$awaitingPaid, $noteRows($awaitingNote), $walletOf($awaitingUserId), $stateOf($awaitingUserId)],
            'password reset pending' => [$resetPaid, $noteRows($resetNote), $walletOf($resetUserId), $stateOf($resetUserId)],
        ], [
            'awaiting activation'    => ['accepted', 1, '10.00000000', [1, 'code']],
            'password reset pending' => ['accepted', 1, '10.00000000', [0, 'code']],
        ]);

        // An account credited while active, then blocked by an administrator.
        // Its note is voided below, and the issuer takes back the wallet money
        // of a credit document only, so this header carries a credit type the
        // install registers. It is planted, never issued: no number is drawn.
        $creditType = (string) (\Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::creditTypes()[0] ?? '');
        $heldNote   = $creditType === '' ? null : $accountNote('held', $creditType);
        $heldPaid   = $heldNote === null
            ? 'no note'
            : $attempt(static fn () => CustomerCreditLedger::applyCreditNote(document: $heldNote, userId: $heldUserId));
        $heldBefore = $contract($heldUserId, (int) $eur->id, 'EUR', 10.0);
        $db->setQuery("UPDATE `{$p}users` SET block = 1 WHERE id = {$heldUserId}")->execute();
        $heldBlocked = [$stateOf($heldUserId), $walletOf($heldUserId)];

        check('6c.15 THE CONTRACT REFUSES AN ACCOUNT FROM THE MOMENT IT IS BLOCKED', [
            'while active' => $heldBefore,
            'once blocked' => $contract($heldUserId, (int) $eur->id, 'EUR', 10.0),
        ], [
            'while active' => null,
            'once blocked' => $wordsBlocked,
        ]);

        if ($heldNote === null) {
            skipped(
                '6c.15 THE WALLET\'S OWN WRITE STILL WORKS ON A BLOCKED ACCOUNT: A VOID TAKES ITS CREDIT BACK, MONEY MOVES IN AND OUT, AND IT PAYS ITS ORDER',
                'this install registers no credit document type, so there is no note to void',
            );
        } else {
            // The clawback: the note is voided through the issuer, which takes
            // back what the wallet received for it inside its own transaction.
            // The issuer asks the actor for Sales Documents: Change State, so the
            // void is the run's Super User's; a guest is refused before anything moves.
            $heldVoided = $attempt(static fn () => \Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer::void(
                documentId: (int) $heldNote->id,
                reason:     'payment-amount-suite: 6c.15 the note of a blocked account is voided',
                actorId:    $memberId,
            ));
            $heldAfterVoid = [
                (int) $db->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = " . (int) $heldNote->id)->loadResult(),
                $eight(CustomerCreditLedger::creditNoteNet((int) $heldNote->id)),
                $noteRows($heldNote),
                $walletOf($heldUserId),
            ];

            // The write itself, in and out: what a manual entry makes, and
            // what the return of a payment that could not be completed makes.
            $heldIn  = $attempt(static fn () => CustomerCreditLedger::credit(userId: $heldUserId, amount: 5.0, note: 'payment-amount-suite: 6c.15 into a blocked account'));
            $heldOut = $attempt(static fn () => CustomerCreditLedger::debit(userId: $heldUserId, amount: 2.0, note: 'payment-amount-suite: 6c.15 out of a blocked account'));

            // The spend: an order of the blocked customer is paid from its wallet.
            $heldOrder = $orderIn($eur, 50.0);
            $db->setQuery("UPDATE `{$p}alfa_orders` SET id_user = {$heldUserId} WHERE id = " . (int) $heldOrder->id)->execute();
            $heldOrder = $db->setQuery("SELECT * FROM `{$p}alfa_orders` WHERE id = " . (int) $heldOrder->id)->loadObject();
            $heldSpent = $attempt(static fn () => CustomerCreditLedger::spendOnOrder(order: $heldOrder, amount: 3.0));

            check('6c.15 THE WALLET\'S OWN WRITE STILL WORKS ON A BLOCKED ACCOUNT: A VOID TAKES ITS CREDIT BACK, MONEY MOVES IN AND OUT, AND IT PAYS ITS ORDER', [
                'credited while active'        => $heldPaid,
                'then blocked'                 => $heldBlocked,
                'the void'                     => [$heldVoided, $heldAfterVoid],
                'a credit'                     => $heldIn,
                'a debit'                      => $heldOut,
                'a spend on its order'         => [(int) $heldOrder->id_user === $heldUserId, $heldSpent, $spentByCredit((int) $heldOrder->id)],
                'the wallet afterwards'        => $walletOf($heldUserId),
                'and it is blocked to the end' => $stateOf($heldUserId),
            ], [
                'credited while active'        => 'accepted',
                'then blocked'                 => [[1, ''], '10.00000000'],
                'the void'                     => ['accepted', [\Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::STATUS_VOIDED, '0.00000000', 2, '0.00000000']],
                'a credit'                     => 'accepted',
                'a debit'                      => 'accepted',
                'a spend on its order'         => [true, 'accepted', '3.00000000'],
                'the wallet afterwards'        => '0.00000000',
                'and it is blocked to the end' => [1, ''],
            ]);
        }

        // The note is voided AND over the ceiling: applyCreditNote() re-reads
        // the status under its document lock before the ceiling, so it still
        // names the void.
        check(
            '6c.15 applyCreditNote() STILL CALLS A VOIDED NOTE VOIDED WHEN ITS ORDER HAS NO HEADROOM',
            $applyPlanted($memberId, (int) $eur->id, 'EUR', 50.0 + $cent, 'voided', \Alfa\Component\Alfa\Administrator\Helper\DocumentHelper::STATUS_VOIDED),
            $wordsVoided,
        );

        // The warning a screen shows when the wallet credit fails after the note
        // is committed names the reason in plain words: each refusal above is a
        // CreditNoteRefusedException whose reason() is the sentence without the
        // class name, while its message keeps the prefix for the logs.
        $reasonWant['voided']           = [CreditNoteRefusedException::class, $reasonVoided];
        $reasonWant['already credited'] = [CreditNoteRefusedException::class, $wordsCredited];
        $reasonGot                      = [];

        foreach ($plantedRefusals as $tag => $refusal) {
            $reasonGot[$tag] = [
                \get_class($refusal),
                $refusal instanceof CreditNoteRefusedException ? $refusal->reason() : null,
            ];
        }

        $reasonGot['already credited'] = $secondRefusal === null ? ['no refusal', null] : [
            \get_class($secondRefusal),
            $secondRefusal instanceof CreditNoteRefusedException ? $secondRefusal->reason() : null,
        ];

        check('6c.15 applyCreditNote()\'S REFUSAL HANDS A SCREEN THE PLAIN REASON', $reasonGot, $reasonWant);

        // Added 2026-10-02 (unit WALLET-WORDS, W2). The ceiling's refusal ends
        // with a hint ("For goodwill unrelated to a refund, add manual credit
        // from the customer profile."). That is advice, true before a number is
        // drawn; inside the warning of a note that is already numbered it stood
        // beside "Do not also credit the amount by hand." The refusal carries
        // it apart from its reason: reason() and the message state both, as the
        // checks above pin; reasonWithoutHint() is the reason alone. A refusal
        // that has no hint reads the same through both.
        $hintGot  = [];
        $hintWant = [];

        foreach ($plantedRefusals as $tag => $refusal) {
            $hintGot[$tag] = $refusal instanceof CreditNoteRefusedException && method_exists($refusal, 'reasonWithoutHint')
                ? $refusal->reasonWithoutHint()
                : 'the refusal has no such reader';
            $hintWant[$tag] = $tag === 'ceiling' ? $wordsCeilingAlone : ($reasonWant[$tag][1] ?? 'no such refusal is expected');
        }

        check('6c.15 A REFUSAL IS ALSO READ WITHOUT ITS HINT: THE CEILING\'S LOSES THE GOODWILL SENTENCE, EVERY OTHER READS AS reason() READS IT', [
            'non-vacuous' => [isset($plantedRefusals['ceiling']), \count($plantedRefusals) >= 9, $wordsCeilingAlone !== $wordsCeiling],
            'the readers' => $hintGot,
        ], [
            'non-vacuous' => [true, true, true],
            'the readers' => $hintWant,
        ]);

        // Added 2026-10-02 (unit WALLET-WORDS, W7). Every refusal driven above,
        // read as a screen reads it: none says "wallet" or "gateway".
        check('6c.15 NO REFUSAL A SCREEN CAN SHOW SAYS "WALLET" OR "GATEWAY"', array_keys(array_filter(
            $reasonGot,
            static fn (array $shown): bool => preg_match('/wallet|gateway/i', (string) ($shown[1] ?? '')) === 1,
        )), []);

        // Re-authored 2026-09-25 (P-W2 fix pass, reviews F1 and RR-2; fix pass
        // 2, review F4): every refusal applyCreditNote() states is now driven
        // above at runtime, a note already paid in full included. This source
        // pin keeps a refusal added later from arriving as anything else: every
        // object applyCreditNote() constructs must be its refusal class, so a
        // plain RuntimeException, qualified with a backslash or not, or any
        // other class fails it. The label says what the pin proves; the plain
        // words themselves are proved by the runtime check above.
        $ledgerCode = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Credit/CustomerCreditLedger.php');
        $applyStart = strpos($ledgerCode, 'public static function applyCreditNote(');
        $applyEnd   = $applyStart === false ? false : strpos($ledgerCode, 'private static function write(', $applyStart);
        $applyCode  = $applyEnd === false ? '' : substr($ledgerCode, $applyStart, $applyEnd - $applyStart);

        $classesBuiltIn = static function (string $code): array {
            preg_match_all('/\bnew\s+\\\\?((?:[A-Za-z_]\w*\\\\)*[A-Za-z_]\w*)\s*\(/', $code, $constructed);

            return array_map(
                static fn (string $class): string => substr((string) strrchr('\\' . $class, '\\'), 1),
                $constructed[1],
            );
        };
        $constructedClasses = $classesBuiltIn($applyCode);

        // Re-authored 2026-10-02 (unit WALLET-WORDS, W2). The ceiling's refusal
        // carries its goodwill hint apart from its reason, so it is built where
        // its two sentences are written, in ceilingRefusal(), and
        // applyCreditNote() throws what that method hands it: six constructions
        // here where there were seven. The pin now covers ceilingRefusal() as
        // well, so the refusal it builds cannot arrive as another class either.
        $ceilingStart   = strpos($ledgerCode, 'private static function ceilingRefusal(');
        $ceilingEnd     = $ceilingStart === false ? false : strpos($ledgerCode, 'private static function waitingCreditNotes(', $ceilingStart);
        $ceilingCode    = $ceilingEnd === false ? '' : substr($ledgerCode, $ceilingStart, $ceilingEnd - $ceilingStart);
        $ceilingClasses = $classesBuiltIn($ceilingCode);

        check('6c.15 EVERY OBJECT applyCreditNote() CONSTRUCTS IS ITS REFUSAL CLASS', [
            'method found'    => $applyCode !== '',
            'refusals thrown' => \count(array_keys($constructedClasses, 'CreditNoteRefusedException', true)),
            'any other class' => array_values(array_diff($constructedClasses, ['CreditNoteRefusedException'])),
            'the ceiling\'s'  => [
                $ceilingCode !== '',
                \count(array_keys($ceilingClasses, 'CreditNoteRefusedException', true)),
                array_values(array_diff($ceilingClasses, ['CreditNoteRefusedException'])),
                substr_count($applyCode, 'self::ceilingRefusal('),
            ],
        ], [
            'method found'    => true,
            // Re-authored 2026-10-13 (2.1.0, P2-51): seven. The seventh is the refund block's
            // (a provider has reported a refund on the order that the books do not hold), the
            // same refusal class, driven at runtime in checkout/refund-block-suite.php [RB8].
            'refusals thrown' => 7,
            'any other class' => [],
            // Its two sentences, each built as the refusal class, asked once by applyCreditNote().
            'the ceiling\'s'  => [true, 2, [], 1],
        ]);

        check('6c.15 and no refusal wrote a wallet row', (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions`
              WHERE source_type = 'credit_note' AND source_id IN (" . implode(',', array_map('intval', array_merge($plantedNotes, [$absentId]))) . ')',
        )->loadResult(), 0);

        // ── [6c.16] a note waiting for its customer credit holds its amount ─
        // Added 2026-10-01 (unit P-W4; w20-wallet-pending-credit-ceiling A, the
        // owner's words: "A numbered wallet credit waiting for Retry reserves
        // its amount until it lands or is explicitly given up/voided/redirected.
        // Freeze the selected destination on the credit note; a later credit
        // cannot consume that same refundable ceiling.").
        //
        // A credit note is numbered first and paid into the account afterwards,
        // as a step of its own. Between the two the note WAITS, and the wait
        // can last: the write failed, or the account was blocked meanwhile.
        // Before this unit the contract counted only credit that had landed, so
        // a second note could take the first one's headroom and the first could
        // then never be paid in. Now the issuer freezes "sent to customer
        // credit" on the note with its number, and the contract leaves what
        // every such note of the order has not been paid yet.
        //
        // WHAT IS DRIVEN. Real notes, numbered through DocumentIssuer in two
        // series this run creates (never a shop series), on orders of a
        // disposable customer. Each is numbered as both credit screens number
        // one: the order row lock, the credit sized under it, the contract, the
        // issuer. The pay-in is applyCreditNote(), the screens' own second
        // step. The destination is written here as the literal the column
        // holds, and the sentences are written out, never read back from the
        // code under test.
        //
        // The releases that exist as actions are driven: the credit is paid in,
        // the note is voided, a refund recorded against the note settles it. A
        // refund recorded on the order's payments is judged by the payments
        // ledger alone, which the over-committed leg pins as it stands.
        //
        // Amended 2026-10-01 (unit P-W4 fix pass, after the unit's review:
        // PW4-R1, PW4-R2, PW4-R3, PW4-R5). Four things the first build did
        // not pin, each with its own dated note below: a note that cannot
        // take its credit for a reason of its own is told that reason, never
        // another note's number; the sentence states what the order really
        // keeps for its waiting notes; the notes that wait are read in three
        // statements however many they are; and what a note is still owed is
        // one figure the ledger answers, for a screen as for the hold.
        try {
            $params->set('default_currency', (int) $eur->number);

            $waitingUserId = $accountIn('waiting', 0, '');
            $seriesRun     = strtoupper(bin2hex(random_bytes(3)));
            $seriesIn      = static function (string $docType, string $code) use ($db, &$seriesCreated): int {
                $series = (object) [
                    'doc_type' => $docType, 'code' => $code, 'title' => 'payment-amount-suite 6c.16 fixture',
                    'prefix' => $code . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'current_year' => null,
                    'is_default' => 0, 'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
                ];
                $db->insertObject('#__alfa_document_series', $series, 'id');
                $seriesCreated[] = (int) $series->id;

                return (int) $series->id;
            };
            $invoiceSeries = $seriesIn(DocumentHelper::TYPE_INVOICE, 'PASI' . $seriesRun);
            $creditSeries  = $seriesIn(DocumentHelper::TYPE_CREDIT_INVOICE, 'PASC' . $seriesRun);
            $nextOf        = static fn (int $seriesId): int => (int) $db->setQuery(
                "SELECT next_number FROM `{$p}alfa_document_series` WHERE id = {$seriesId}",
            )->loadResult();

            // The invoice lines of some units of an order's one line, as the
            // order screen assembles a sales document.
            $invoiceLines = static fn (int $orderId, int $lineId, float $units): array => DocumentDraft::lines(
                orderId:     $orderId,
                docType:     DocumentHelper::TYPE_INVOICE,
                picks:       [$lineId => ['selected' => 1, 'quantity' => $units]],
                chargePicks: ['shipping' => [], 'fees' => []],
                correctsId:  0,
                language:    DocumentHelper::defaultLanguageTag(),
            );

            // An order of ten units at 10.00 with 50.00 collected, nine of its
            // units invoiced: the invoice can be credited 90.00, the order can
            // give back 50.00. So a second note is stopped by the money the
            // order holds and by nothing else.
            $waitingOrderIn = static function (string $tag) use (
                $db, $eur, $waitingUserId, $quietStatusId, $items, $anyPaymentMethod, $invoiceSeries, $invoiceLines,
                $paymentsLog, $logSize, $logSince, $memberId, &$created, &$waitingOrders, &$documentsCreated
            ): object {
                $made = OrderCreator::create(draft: [
                    'id_user'           => $waitingUserId,
                    'customer_is_guest' => 0,
                    'customer_name'     => 'Wallet Waiting Credit',
                    'customer_email'    => 'wallet.waiting@example.test',
                    'id_currency'       => (int) $eur->id,
                    'conversion_rate'   => 1.0,
                    'id_order_status'   => $quietStatusId,
                    'source'            => 'backend',
                    'created_by'        => 0,
                    'actor_name'        => 'payment-amount-suite',
                    'deduct_stock'      => false,
                    'lines'             => [[
                        'id_item'             => (int) $items[0],
                        'quantity'            => 10,
                        'total_price_tax_excl' => 100.0,
                        'total_price_tax_incl' => 100.0,
                    ]],
                ]);
                $orderId = (int) $made->orderId;
                $lineId  = (int) ($made->lineIds[0] ?? 0);
                $created['orders'][] = FixtureIds::id('alfa_orders', $orderId);
                $waitingOrders[]     = $orderId;

                $mark = $logSize($paymentsLog);
                $paid = (int) PaymentLedger::create([
                    'id_order'           => $orderId,
                    'payment_type'       => 'payment',
                    'transaction_status' => 'completed',
                    'amount'             => 50.0,
                    'id_payment_method'  => $anyPaymentMethod,
                    'payment_method'     => 'payment-amount-suite',
                    'transaction_id'     => 'PASCN16' . $tag . $orderId,
                ]);

                // No stock moves for any document of this arm: the order
                // claimed none, and its line names a catalogue product.
                // The issuer asks the actor for Sales Documents: Create: the
                // run's Super User issues it, as staff do from the order screen.
                $invoice = DocumentIssuer::issue(
                    draft: [
                        'doc_type'   => DocumentHelper::TYPE_INVOICE,
                        'id_order'   => $orderId,
                        'id_series'  => $invoiceSeries,
                        'language'   => DocumentHelper::defaultLanguageTag(),
                        'created_by' => 0,
                        'lines'      => $invoiceLines($orderId, $lineId, 9.0),
                    ],
                    manageTransaction: true,
                    applyStockEffect:  false,
                    actor:             new User($memberId),
                );
                $documentsCreated[] = (int) $invoice->id;

                return (object) [
                    'id'      => $orderId,
                    'line'    => $lineId,
                    'invoice' => (int) $invoice->id,
                    'paid'    => $paid > 0 ? '' : 'the payment was refused: ' . trim($logSince($paymentsLog, $mark)),
                ];
            };

            // Number one credit note as both credit screens do. $destination
            // is what the draft names: 'customer_credit' also asks the
            // contract first, as a screen does for that destination. The
            // credit is NOT paid in: the note waits, as after a failed write.
            // A refusal of the contract is answered in its own words, any
            // other failure with its class.
            //
            // Re-authored 2026-10-09 (release unit ATOMICITY, owner card w23 A):
            // a screen now sizes the credit and has onDocumentBeforeIssue answer
            // its draft before any transaction opens, sizes it again under the
            // order lock, and numbers the answered draft only if the two agree;
            // a draft never answered is refused inside a transaction. $at, when
            // given, is told when the lock is asked for ('asked') and when it is
            // held ('locked').
            $numberNote = static function (object $order, float $units, ?string $destination, ?callable $at = null) use ($db, $creditSeries, $memberId, &$documentsCreated): array {
                $answer = ['doc' => 0, 'number' => '', 'refused' => ''];

                try {
                    $input = new CreditInput(
                        orderId:       (int) $order->id,
                        docType:       DocumentHelper::TYPE_CREDIT_INVOICE,
                        seriesId:      $creditSeries,
                        correctsId:    (int) $order->invoice,
                        itemPicks:     [(int) $order->line => ['selected' => 1, 'quantity' => $units]],
                        postedCharges: [],
                        actorId:       0,
                        printNote:     null,
                    );
                    $named    = $destination === null ? [] : ['credit_destination' => $destination];
                    $unlocked = CreditCalculator::calculate(input: $input);

                    if (!$unlocked->outcome->issuable()) {
                        throw new \RuntimeException('the credit could not be sized: ' . ($unlocked->detail !== '' ? $unlocked->detail : $unlocked->operatorText()));
                    }

                    $base     = $unlocked->draft + $named;
                    $answered = DocumentIssuer::beforeIssue(draft: $base);

                    $document = DocumentIssuer::envelope(work: static function () use ($db, $order, $input, $destination, $named, $base, $answered, $at, $memberId): object {
                        if ($at !== null) {
                            $at('asked');
                        }

                        // The order row lock is the first read of the transaction.
                        $locked = $db->setQuery(
                            'SELECT ' . $db->quoteName('id_user') . ', ' . $db->quoteName('id_currency')
                            . ' FROM ' . $db->quoteName('#__alfa_orders')
                            . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $order->id . ' FOR UPDATE',
                        )->loadObject();

                        if ($at !== null) {
                            $at('locked');
                        }

                        $result = CreditCalculator::calculate(input: $input);

                        if (!$result->outcome->issuable()) {
                            throw new \RuntimeException('the credit could not be sized: ' . ($result->detail !== '' ? $result->detail : $result->operatorText()));
                        }

                        if ($destination === 'customer_credit') {
                            $refusal = CustomerCreditLedger::creditNoteRefusal(
                                userId:       (int) $locked->id_user,
                                orderId:      (int) $order->id,
                                currencyId:   (int) $locked->id_currency,
                                currencyCode: (string) $result->preview->currency_code,
                                amount:       (float) $result->preview->totals->incl,
                            );

                            if ($refusal !== null) {
                                throw new \DomainException($refusal);
                            }
                        }

                        if ($result->draft + $named !== $base) {
                            throw new \RuntimeException('the credit changed under the lock after onDocumentBeforeIssue answered it');
                        }

                        // Issued as the run's Super User, who holds Sales
                        // Documents: Create, as a credit screen's operator does.
                        return DocumentIssuer::issue(
                            draft:             $answered,
                            manageTransaction: false,
                            applyStockEffect:  false,
                            actor:             new User($memberId),
                        );
                    });

                    $answer['doc']      = (int) $document->id;
                    $answer['number']   = (string) $document->number_formatted;
                    $documentsCreated[] = (int) $document->id;
                } catch (\DomainException $e) {
                    $answer['refused'] = $e->getMessage();
                } catch (\Throwable $e) {
                    $answer['refused'] = \get_class($e) . ': ' . $e->getMessage();
                }

                return $answer;
            };

            // The contract's answer for one of these orders; a throw is
            // reported as such, never taken for a refusal.
            $contractFor = static function (object $order, float $amount) use ($waitingUserId, $eur): ?string {
                try {
                    return CustomerCreditLedger::creditNoteRefusal(
                        userId:       $waitingUserId,
                        orderId:      (int) $order->id,
                        currencyId:   (int) $eur->id,
                        currencyCode: 'EUR',
                        amount:       $amount,
                    );
                } catch (\Throwable $e) {
                    return 'threw ' . \get_class($e) . ': ' . $e->getMessage();
                }
            };

            // The screens' second step, on its own: [what it answered, the
            // class of a refusal, its plain reason].
            $payIn = static function (int $documentId) use ($db, $p, $waitingUserId): array {
                $document = $db->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = {$documentId}")->loadObject();

                try {
                    CustomerCreditLedger::applyCreditNote(document: $document, userId: $waitingUserId);

                    return ['accepted', null, null];
                } catch (\Throwable $e) {
                    return [$e->getMessage(), \get_class($e), $e instanceof CreditNoteRefusedException ? $e->reason() : null];
                }
            };

            // A settled refund on one of these orders, stamped with a note or
            // with none.
            $refundOn = static function (object $order, float $amount, int $documentId, string $tag) use ($anyPaymentMethod): int {
                return (int) PaymentLedger::create([
                    'id_order'           => (int) $order->id,
                    'payment_type'       => 'refund',
                    'transaction_status' => 'completed',
                    'amount'             => $amount,
                    'id_payment_method'  => $anyPaymentMethod,
                    'payment_method'     => 'payment-amount-suite',
                    'transaction_id'     => 'PASCN16R' . $tag . (int) $order->id,
                ] + ($documentId > 0 ? ['id_document' => $documentId] : []));
            };

            // A header read raw: [status, frozen destination, total].
            $headerOf = static function (int $documentId) use ($db, $p, $eight): array {
                $row = $db->setQuery(
                    "SELECT status, credit_destination, total_tax_incl FROM `{$p}alfa_documents` WHERE id = {$documentId}",
                )->loadObject();

                return $row === null ? ['gone'] : [(int) $row->status, $row->credit_destination, $eight($row->total_tax_incl)];
            };
            $notesOf = static fn (object $order): int => (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . (int) $order->id . ' AND id_corrects IS NOT NULL',
            )->loadResult();
            $poolOf    = static fn (object $order): string => $eight(PaymentLedger::refundableNow(orderId: (int) $order->id)->getAmount());
            $landedOf  = static fn (int $documentId): string => $eight(CustomerCreditLedger::creditNoteNet($documentId));
            $settledOf = static fn (int $documentId): string => $eight(PaymentLedger::settledRefundForDocument($documentId));
            // Voided by the run's Super User: the issuer asks the actor for Sales
            // Documents: Change State and refuses a guest.
            $voidNote  = static fn (int $documentId, string $why): string => $attempt(static fn () => DocumentIssuer::void(
                documentId: $documentId,
                reason:     'payment-amount-suite: 6c.16 ' . $why,
                actorId:    $memberId,
            ));

            // Added 2026-10-01 (P-W4 fix pass, review PW4-R2): what a note is
            // still owed, asked of the ledger's one reader of it: the figure
            // and the currency it is stated in. A ledger without the reader,
            // or a reader that throws, is said as such and never raised.
            $owedOf = static function (int $documentId) use ($eight): array {
                try {
                    $owed = CustomerCreditLedger::creditNoteOwed(documentId: $documentId);

                    return [$eight($owed->getAmount()), $owed->getCurrency()->getCode()];
                } catch (\Throwable $e) {
                    return [\get_class($e) . ': ' . $e->getMessage()];
                }
            };

            // Added 2026-10-01 (P-W4 fix pass, review PW4-R5): the statements
            // the shared connection runs while the contract is asked about one
            // order, sorted into the three reads of the notes that wait: the
            // notes themselves, what the account holds for them, and the
            // refunds settled against them. Every other statement of the
            // contract (the account, the pool) is left out: the pool's own
            // read of the account's entries joins the documents, and none of
            // its reads of the payments groups by document.
            $holdReads = static function (object $order) use ($db, $p, $contractFor): array {
                $log = new class () implements \Joomla\Database\QueryMonitorInterface {
                    /** @var string[] */
                    public array $sql = [];

                    public function startQuery(string $sql, ?array $boundParams = null): void
                    {
                        $this->sql[] = $sql;
                    }

                    public function stopQuery(): void
                    {
                    }
                };
                $installed = $db->getMonitor();
                $db->setMonitor($log);

                try {
                    $contractFor($order, 0.01);
                } finally {
                    $db->setMonitor($installed);
                }

                $reads = ['the notes' => 0, 'what the account holds for them' => 0, 'the refunds settled against them' => 0];

                foreach ($log->sql as $sql) {
                    if (str_contains($sql, 'credit_destination')) {
                        $reads['the notes']++;
                    } elseif (str_contains($sql, $p . 'alfa_customer_credit_transactions') && str_contains($sql, 'source_id')
                        && !str_contains($sql, $p . 'alfa_documents') && !str_contains($sql, $p . 'alfa_order_payments')) {
                        $reads['what the account holds for them']++;
                    } elseif (str_contains($sql, $p . 'alfa_order_payments') && str_contains($sql, 'id_document') && str_contains($sql, 'GROUP BY')) {
                        $reads['the refunds settled against them']++;
                    }
                }

                return $reads;
            };

            // The two sentences of the ceiling, written out. Nothing is kept
            // for another note: the note and what the order can still give
            // back. Something is: the note, what is left once the waiting
            // notes are set aside, what the order keeps for them, and their
            // numbers. The two figures add up to what the order can give back.
            //
            // Re-authored 2026-10-02 (unit WALLET-WORDS). W7: "customer credit",
            // not "wallet credit". W2: each sentence is its reason and, apart,
            // the goodwill hint; the contract's answer, reason() and the
            // message state both ($wordsFull, $wordsHeld), reasonWithoutHint()
            // the reason alone ($wordsFullAlone, $wordsHeldAlone).
            $wordsHint      = 'For goodwill unrelated to a refund, add manual credit from the customer profile.';
            $wordsFullAlone = static fn (float $wanted, float $left): string => sprintf(
                // Re-authored (copy-clean 2026-10-12, owner ruling): the ceiling sentence reads '...(%s); money already refunded...' / '...(%s); a further...'.
                '%s exceeds what this order can still give back (%s); '
                . 'money already refunded via payments cannot also become customer credit.',
                $eurMoney($wanted),
                $eurMoney($left),
            );
            $wordsHeldAlone = static fn (float $wanted, float $left, float $held, string ...$numbers): string => sprintf(
                // Re-authored (copy-clean 2026-10-12, owner ruling): the ceiling sentence reads '...(%s); money already refunded...' / '...(%s); a further...'.
                '%s exceeds what this order can still give back (%s); '
                . 'a further %s is held for credit notes issued to customer credit and not yet paid in (%s), '
                . 'and is freed only if such a note is voided.',
                $eurMoney($wanted),
                $eurMoney($left),
                $eurMoney($held),
                implode(', ', $numbers),
            );
            $wordsFull = static fn (float $wanted, float $left): string => $wordsFullAlone($wanted, $left) . ' ' . $wordsHint;
            $wordsHeld = static fn (float $wanted, float $left, float $held, string ...$numbers): string
                => $wordsHeldAlone($wanted, $left, $held, ...$numbers) . ' ' . $wordsHint;

            $orderS = $waitingOrderIn('S');
            $orderF = $waitingOrderIn('F');
            $orderO = $waitingOrderIn('O');
            $orderV = $waitingOrderIn('V');
            $orderR = $waitingOrderIn('R');
            $orderC = $waitingOrderIn('C');

            // Added 2026-10-01 (P-W4 fix pass): five more orders of the same
            // shape, one per arm the review asked for. The check below names
            // eleven where it named six; it proves the same of each.
            $orderU = $waitingOrderIn('U');
            $orderT = $waitingOrderIn('T');
            $orderW = $waitingOrderIn('W');
            $orderN = $waitingOrderIn('N');
            $orderQ = $waitingOrderIn('Q');

            // Added 2026-10-02 (unit WALLET-WORDS, W3): one more order of the
            // same shape, for the note that is alone for more than its order
            // can still give back. The check below names twelve.
            $orderX = $waitingOrderIn('X');

            check('6c.16 non-vacuous: a disposable active account, this run\'s own two series, and twelve orders that can each give back 50.00 against an invoice of 90.00 that names no destination', [
                'the account' => $stateOf($waitingUserId),
                'the series'  => [$invoiceSeries > 0, $creditSeries > 0, (int) $db->setQuery(
                    "SELECT COALESCE(SUM(is_default), -1) FROM `{$p}alfa_document_series` WHERE id IN ({$invoiceSeries}, {$creditSeries})",
                )->loadResult()],
                'the orders'  => array_map(
                    static fn (object $order): array => [$order->paid, $poolOf($order), $headerOf($order->invoice)],
                    [$orderS, $orderF, $orderO, $orderV, $orderR, $orderC, $orderU, $orderT, $orderW, $orderN, $orderQ, $orderX],
                ),
            ], [
                'the account' => [0, ''],
                'the series'  => [true, true, 0],
                'the orders'  => array_fill(0, 12, ['', '50.00000000', [1, null, '90.00000000']]),
            ]);

            // The column, as the installer declares it and as this database
            // holds it: type, nullability, default, the column before it and
            // the comment.
            $installBlock = (static function (): string {
                $sql   = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');
                $start = strpos($sql, 'CREATE TABLE IF NOT EXISTS `#__alfa_documents` (');
                $end   = $start === false ? false : strpos($sql, "\n) ENGINE=", $start);

                return $start === false || $end === false ? '' : substr($sql, $start, $end - $start);
            })();
            $declared = preg_match(
                '/^\s*`(\w+)`[^\n]*\n\s*`credit_destination`\s+(\S+)\s+DEFAULT NULL\s+COMMENT \'((?:[^\']|\'\')*)\',$/m',
                $installBlock,
                $m,
            ) === 1
                ? ['type' => $m[2], 'nullable' => 'YES', 'default is NULL' => true, 'after' => $m[1], 'comment' => str_replace("''", "'", $m[3])]
                : ['the installer declares no such column'];
            $liveColumn = $db->setQuery(
                'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, ORDINAL_POSITION FROM information_schema.COLUMNS'
                . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($p . 'alfa_documents')
                . ' AND COLUMN_NAME = ' . $db->quote('credit_destination'),
            )->loadObject();
            $live = $liveColumn === null ? ['this database has no such column'] : [
                'type'            => (string) $liveColumn->COLUMN_TYPE,
                'nullable'        => (string) $liveColumn->IS_NULLABLE,
                // A nullable column with no other default: NULL, which
                // MariaDB reports as the word.
                'default is NULL' => \in_array($liveColumn->COLUMN_DEFAULT, [null, 'NULL'], true),
                'after'           => (string) $db->setQuery(
                    'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '
                    . $db->quote($p . 'alfa_documents') . ' AND ORDINAL_POSITION = ' . ((int) $liveColumn->ORDINAL_POSITION - 1),
                )->loadResult(),
                'comment'         => (string) $liveColumn->COLUMN_COMMENT,
            ];

            check('6c.16 THE DOCUMENT HEADER CARRIES THE FROZEN DESTINATION COLUMN, AS THE INSTALL SQL DECLARES IT', [
                'declared'        => [$declared['type'] ?? null, $declared['nullable'] ?? null, $declared['default is NULL'] ?? null, $declared['after'] ?? null, ($declared['comment'] ?? '') !== ''],
                'live = declared' => $live,
            ], [
                'declared'        => ['varchar(20)', 'YES', true, 'id_replaces', true],
                'live = declared' => $declared,
            ]);

            // ── the issuer freezes the destination with the number ──────────
            $noteS = $numberNote($orderS, 3.0, 'customer_credit');
            $plain = $numberNote($orderF, 1.0, null);

            check('6c.16 THE ISSUER FREEZES THE DESTINATION WITH THE NUMBER, AND ONLY WHEN THE DRAFT NAMES IT', [
                'the ledger names the value' => \defined(CustomerCreditLedger::class . '::CREDIT_NOTE_DESTINATION')
                    ? \constant(CustomerCreditLedger::class . '::CREDIT_NOTE_DESTINATION')
                    : 'the ledger names none',
                'sent to customer credit'    => [$noteS['refused'], $noteS['doc'] > 0, $headerOf($noteS['doc'])],
                'sent elsewhere'             => [$plain['refused'], $plain['doc'] > 0, $headerOf($plain['doc'])],
            ], [
                'the ledger names the value' => 'customer_credit',
                'sent to customer credit'    => ['', true, [1, 'customer_credit', '30.00000000']],
                'sent elsewhere'             => ['', true, [1, null, '10.00000000']],
            ]);

            // A destination is a credit note's, and the one the ledger keeps
            // headroom for is the only one a note is frozen with. Each draft
            // below is refused inside the issuer's transaction, so no number is
            // drawn: the tenth unit as an invoice naming a destination, and
            // credits naming one the issuer does not know.
            $nextBefore      = [$nextOf($invoiceSeries), $nextOf($creditSeries)];
            $documentsBefore = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . (int) $orderF->id)->loadResult();
            $badInvoice      = $attempt(static fn () => DocumentIssuer::issue(
                draft: [
                    'doc_type'           => DocumentHelper::TYPE_INVOICE,
                    'id_order'           => (int) $orderF->id,
                    'id_series'          => $invoiceSeries,
                    'language'           => DocumentHelper::defaultLanguageTag(),
                    'created_by'         => 0,
                    'lines'              => $invoiceLines((int) $orderF->id, (int) $orderF->line, 1.0),
                    'credit_destination' => 'customer_credit',
                ],
                manageTransaction: true,
                applyStockEffect:  false,
                actor:             new User($memberId),
            ));
            $badCredit   = $numberNote($orderF, 1.0, 'bank_transfer');
            $emptyCredit = $numberNote($orderF, 1.0, '');

            check('6c.16 THE ISSUER REFUSES A DESTINATION ON A DOCUMENT THAT IS NOT A CREDIT, AND ONE IT DOES NOT KNOW, AND NUMBERS NOTHING', [
                'an invoice naming customer credit'   => str_contains($badInvoice, "credit_destination is set on 'core.invoice', which is not a credit document"),
                'a credit naming another destination' => [$badCredit['doc'], str_contains($badCredit['refused'], 'credit_destination "bank_transfer" is not a destination a credit note is frozen with')],
                'a credit naming an empty one'        => [$emptyCredit['doc'], str_contains($emptyCredit['refused'], 'credit_destination "" is not a destination a credit note is frozen with')],
                'no number was drawn'                 => [$nextOf($invoiceSeries) - $nextBefore[0], $nextOf($creditSeries) - $nextBefore[1]],
                'no document was written'             => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . (int) $orderF->id)->loadResult() - $documentsBefore,
            ], [
                'an invoice naming customer credit'   => true,
                'a credit naming another destination' => [0, true],
                'a credit naming an empty one'        => [0, true],
                'no number was drawn'                 => [0, 0],
                'no document was written'             => 0,
            ]);

            // ── the sequential form ──────────────────────────────────────────
            // Order S can give back 50.00 and its first note, 30.00, waits. The
            // pool itself is untouched by a note that waits: what it holds is
            // set aside on top of the pool, and nothing counts as refunded.
            check('6c.16 A NOTE WAITING FOR ITS CUSTOMER CREDIT HOLDS ITS AMOUNT: THE CONTRACT REFUSES WHAT NO LONGER FITS, IN THREE FIGURES AND BY THE NOTE\'S NUMBER', [
                'as much again'              => $contractFor($orderS, 30.0),
                'one cent too much'          => $contractFor($orderS, 20.0 + $cent),
                'what is left'               => $contractFor($orderS, 20.0),
                'the pool, paid in, settled' => [$poolOf($orderS), $landedOf($noteS['doc']), $settledOf($noteS['doc'])],
            ], [
                'as much again'              => $wordsHeld(30.0, 20.0, 30.0, $noteS['number']),
                'one cent too much'          => $wordsHeld(20.0 + $cent, 20.0, 30.0, $noteS['number']),
                'what is left'               => null,
                'the pool, paid in, settled' => ['50.00000000', '0.00000000', '0.00000000'],
            ]);

            // Asked while the note of order S waits: a note that names no
            // destination holds nothing though it is unpaid, and a note holds
            // nothing of another order.
            check('6c.16 ONLY A NOTE FROZEN FOR CUSTOMER CREDIT HOLDS ANYTHING, AND ONLY ON ITS OWN ORDER', [
                'a note sent elsewhere, unpaid'      => [$headerOf($plain['doc']), $landedOf($plain['doc'])],
                'its order gives back all it has'    => [$contractFor($orderF, 50.0), $contractFor($orderF, 50.0 + $cent)],
                'while another order\'s note waits'  => $contractFor($orderS, 30.0) !== null,
            ], [
                'a note sent elsewhere, unpaid'      => [[1, null, '10.00000000'], '0.00000000'],
                'its order gives back all it has'    => [null, $wordsFull(50.0 + $cent, 50.0)],
                'while another order\'s note waits'  => true,
            ]);

            $nextBefore  = $nextOf($creditSeries);
            $notesBefore = $notesOf($orderS);
            $tooMuch     = $numberNote($orderS, 3.0, 'customer_credit');
            $unnumbered  = [$nextOf($creditSeries) - $nextBefore, $notesOf($orderS) - $notesBefore];
            $fits        = $numberNote($orderS, 2.0, 'customer_credit');

            check('6c.16 AND THE NEXT NOTE IS REFUSED BEFORE IT IS NUMBERED, WHILE ONE THAT FITS IS NUMBERED AND WAITS TOO', [
                'refused in the contract\'s words' => [$tooMuch['doc'], $tooMuch['refused']],
                'no number, no document'           => $unnumbered,
                'one that fits'                    => [$fits['refused'], $fits['doc'] > 0, $headerOf($fits['doc'])],
                'and now nothing is left'          => $contractFor($orderS, $cent),
            ], [
                'refused in the contract\'s words' => [0, $wordsHeld(30.0, 20.0, 30.0, $noteS['number'])],
                'no number, no document'           => [0, 0],
                'one that fits'                    => ['', true, [1, 'customer_credit', '20.00000000']],
                'and now nothing is left'          => $wordsHeld($cent, 0.0, 50.0, $noteS['number'], $fits['number']),
            ]);

            // Each note is paid in while the other waits: what the other holds
            // is left for it, what the note itself waited for is its own. Once
            // paid in, a note holds nothing: the pool has taken its place.
            $paidFirst   = $payIn($noteS['doc']);
            $afterFirst  = [$poolOf($orderS), $contractFor($orderS, $cent)];
            $paidSecond  = $payIn($fits['doc']);

            check('6c.16 A NOTE NEVER WAITS ON ITSELF: ITS OWN CREDIT IS PAID IN, AND ONCE PAID IN IT HOLDS NOTHING', [
                'the first note is paid in'    => $paidFirst[0],
                'what the other still holds'   => $afterFirst,
                'the second note is paid in'   => $paidSecond[0],
                'both are in the account'      => [$landedOf($noteS['doc']), $landedOf($fits['doc']), $walletOf($waitingUserId)],
                'as they were numbered'        => [$headerOf($noteS['doc']), $headerOf($fits['doc'])],
                'and the order has given all'  => [$poolOf($orderS), $contractFor($orderS, $cent)],
            ], [
                'the first note is paid in'    => 'accepted',
                'what the other still holds'   => ['20.00000000', $wordsHeld($cent, 0.0, 20.0, $fits['number'])],
                'the second note is paid in'   => 'accepted',
                'both are in the account'      => ['30.00000000', '20.00000000', '50.00000000'],
                'as they were numbered'        => [[1, 'customer_credit', '30.00000000'], [1, 'customer_credit', '20.00000000']],
                'and the order has given all'  => ['0.00000000', $wordsFull($cent, 0.0)],
            ]);

            // ── an order that can no longer pay every waiting note ───────────
            // Two notes wait for all of order O's 50.00, then a refund of
            // 10.00 is recorded on its payments. That refund is the payments
            // ledger's to judge and it does not see a waiting note, so it
            // lands and 40.00 are left for 50.00 of waiting credit. Neither
            // note may then take what the other holds; a void decides it.
            $overFirst  = $numberNote($orderO, 3.0, 'customer_credit');
            $overSecond = $numberNote($orderO, 2.0, 'customer_credit');
            $overRefund = $refundOn($orderO, 10.0, 0, 'O');
            $overPool   = $poolOf($orderO);
            $overThird  = $contractFor($orderO, $cent);
            $firstTry   = $payIn($overFirst['doc']);
            $secondTry  = $payIn($overSecond['doc']);
            $overRows   = (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id IN ("
                . (int) $overFirst['doc'] . ', ' . (int) $overSecond['doc'] . ')',
            )->loadResult();
            $overVoid   = $voidNote($overSecond['doc'], 'the second waiting note of an over-committed order is voided');
            $firstAgain = $payIn($overFirst['doc']);

            check('6c.16 applyCreditNote() LEAVES WHAT THE OTHER WAITING NOTES HOLD, SAYS SO AS ITS REFUSAL CLASS IN PLAIN WORDS, AND A VOID GIVES IT BACK', [
                'two notes wait, then 10.00 is refunded' => [$overFirst['refused'], $overSecond['refused'], $overRefund > 0, $overPool],
                'a third note finds nothing left'        => $overThird,
                'the first is refused'                   => $firstTry,
                'the second is refused'                  => $secondTry,
                'and no refusal wrote a wallet row'      => $overRows,
                'the second is voided'                   => [$overVoid, $headerOf($overSecond['doc'])],
                'and the first is paid in'               => [$firstAgain[0], $landedOf($overFirst['doc']), $poolOf($orderO)],
            ], [
                'two notes wait, then 10.00 is refunded' => ['', '', true, '40.00000000'],
                // 40.00 against 50.00 of waiting credit: nothing is left, and
                // it is said as nothing, never as a figure below zero.
                //
                // Re-authored 2026-10-01 (P-W4 fix pass, review PW4-R3): the
                // third figure here was 50.00, what the two notes are owed,
                // on an order that has 40.00. The sentence states what the
                // order keeps for them, which is never more than it has:
                // 40.00. What is left and what is kept then add up to what
                // the order can give back, and a void frees no more than the
                // sentence said.
                'a third note finds nothing left'        => $wordsHeld($cent, 0.0, 40.0, $overFirst['number'], $overSecond['number']),
                'the first is refused'                   => [
                    $thrown($wordsHeld(30.0, 20.0, 20.0, $overSecond['number'])),
                    CreditNoteRefusedException::class,
                    $wordsHeld(30.0, 20.0, 20.0, $overSecond['number']),
                ],
                'the second is refused'                  => [
                    $thrown($wordsHeld(20.0, 10.0, 30.0, $overFirst['number'])),
                    CreditNoteRefusedException::class,
                    $wordsHeld(20.0, 10.0, 30.0, $overFirst['number']),
                ],
                'and no refusal wrote a wallet row'      => 0,
                'the second is voided'                   => ['accepted', [DocumentHelper::STATUS_VOIDED, 'customer_credit', '20.00000000']],
                'and the first is paid in'               => ['accepted', '30.00000000', '10.00000000'],
            ]);

            // ── a void releases ──────────────────────────────────────────────
            // What the note was frozen with is not rewritten by the void: the
            // voided note is simply no longer one that waits.
            $voided     = $numberNote($orderV, 3.0, 'customer_credit');
            $whileWaits = [$contractFor($orderV, 30.0), $contractFor($orderV, 20.0)];
            $theVoid    = $voidNote($voided['doc'], 'a waiting note is voided');

            check('6c.16 A VOID RELEASES WHAT THE NOTE HELD, AND THE DESTINATION STAYS FROZEN ON THE VOIDED NOTE', [
                'while it waits' => $whileWaits,
                'the void'       => [$theVoid, $headerOf($voided['doc'])],
                'afterwards'     => [$contractFor($orderV, 30.0), $contractFor($orderV, 50.0), $contractFor($orderV, 50.0 + $cent)],
            ], [
                'while it waits' => [$wordsHeld(30.0, 20.0, 30.0, $voided['number']), null],
                'the void'       => ['accepted', [DocumentHelper::STATUS_VOIDED, 'customer_credit', '30.00000000']],
                'afterwards'     => [null, null, $wordsFull(50.0 + $cent, 50.0)],
            ]);

            // ── a refund recorded against the note settles it ────────────────
            // The other way a waiting note's money goes back: a refund on the
            // order's payments that names the note. What it settles the note no
            // longer waits for, and the pool has already given it.
            $settled   = $numberNote($orderR, 3.0, 'customer_credit');
            $partPaid  = $refundOn($orderR, 10.0, (int) $settled['doc'], 'R1');
            $afterPart = [$poolOf($orderR), $settledOf($settled['doc']), $contractFor($orderR, 20.0), $contractFor($orderR, 20.0 + $cent)];
            $restPaid  = $refundOn($orderR, 20.0, (int) $settled['doc'], 'R2');
            $afterRest = [$poolOf($orderR), $settledOf($settled['doc']), $contractFor($orderR, 20.0), $contractFor($orderR, 20.0 + $cent)];

            check('6c.16 A REFUND THAT SETTLES THE NOTE RELEASES WHAT IT SETTLES, AND NO MORE', [
                'the note waits'             => [$settled['refused'], $headerOf($settled['doc'])],
                '10.00 of it is refunded'    => [$partPaid > 0, $afterPart],
                'the rest of it is refunded' => [$restPaid > 0, $afterRest],
                'nothing was paid in'        => $landedOf($settled['doc']),
            ], [
                'the note waits'             => ['', [1, 'customer_credit', '30.00000000']],
                '10.00 of it is refunded'    => [true, ['40.00000000', '10.00000000', null, $wordsHeld(20.0 + $cent, 20.0, 20.0, $settled['number'])]],
                'the rest of it is refunded' => [true, ['20.00000000', '30.00000000', null, $wordsFull(20.0 + $cent, 20.0)]],
                'nothing was paid in'        => '0.00000000',
            ]);

            // ── a note that cannot take its credit is told its own reason ────
            // Added 2026-10-01 (P-W4 fix pass, review PW4-R1). The wallet
            // write asked the order's ceiling before the note's own tests, so
            // a note that could not be paid in whatever the order held was
            // refused in the three-figure sentence: it named ANOTHER, healthy
            // waiting note and said a void of it frees the money. Under its
            // locks the write now asks the note's own tests first (voided;
            // already in the account; already paid in part or in full) and
            // the order's ceiling last. Every one still refuses; what changed
            // is which sentence answers.
            //
            // Order U: notes A (30.00) and B (20.00) wait for all of its
            // 50.00, and a refund of 10.00 names A. The order has 40.00, A is
            // owed 20.00 and B 20.00: nothing is over-committed. A note is
            // paid in whole or not at all, and 10.00 of A has gone back, so A
            // cannot take its credit whatever becomes of B. B can.
            $paidWords = static fn (string $number, float $paid, float $total): string => sprintf(
                // Re-authored (copy-clean 2026-10-12, owner ruling): '...refunds recorded against it; paying in %s more...'.
                'credit note %s has already been paid %s of %s through the customer\'s credit account and refunds recorded against it; paying in %s more would pay it twice.',
                $number,
                $eurMoney($paid),
                $eurMoney($total),
                $eurMoney($total),
            );

            $ownA      = $numberNote($orderU, 3.0, 'customer_credit');
            $ownB      = $numberNote($orderU, 2.0, 'customer_credit');
            $ownOwed   = [$owedOf($ownA['doc']), $owedOf($ownB['doc'])];
            $ownRefund = $refundOn($orderU, 10.0, (int) $ownA['doc'], 'U1');
            $ownState  = [$poolOf($orderU), $settledOf($ownA['doc']), $contractFor($orderU, $cent)];
            $ownTry    = $payIn($ownA['doc']);
            $ownOther  = $payIn($ownB['doc']);

            check('6c.16 A NOTE PARTLY PAID BACK BY A REFUND IS TOLD SO WHEN ITS CREDIT IS TRIED, NEVER THE NUMBER OF ANOTHER NOTE THAT WAITS, AND THAT NOTE IS PAID IN', [
                'two notes wait, 10.00 of the first is refunded' => [$ownA['refused'], $ownB['refused'], $ownRefund > 0, $ownState],
                'the first is told its own reason'               => $ownTry,
                'the second is paid in'                          => $ownOther,
                'what landed, and what the order has left'       => [$landedOf($ownA['doc']), $landedOf($ownB['doc']), $poolOf($orderU)],
            ], [
                'two notes wait, 10.00 of the first is refunded' => ['', '', true, ['40.00000000', '10.00000000', $wordsHeld($cent, 0.0, 40.0, $ownA['number'], $ownB['number'])]],
                'the first is told its own reason'               => [
                    $thrown($paidWords($ownA['number'], 10.0, 30.0)),
                    CreditNoteRefusedException::class,
                    $paidWords($ownA['number'], 10.0, 30.0),
                ],
                'the second is paid in'                          => ['accepted', null, null],
                'what landed, and what the order has left'       => ['0.00000000', '20.00000000', '20.00000000'],
            ]);

            // Order T, what the return screen's retry needs of the ledger. A
            // return's two notes wait, A (30.00) and B (20.00), and a refund
            // of 30.00 names A. A is settled and owed nothing; the order has
            // 20.00 and B is owed 20.00. Asked for A, the write says A is
            // paid, in A's own words; asked for B, it pays B in.
            $doneA      = $numberNote($orderT, 3.0, 'customer_credit');
            $doneB      = $numberNote($orderT, 2.0, 'customer_credit');
            $doneRefund = $refundOn($orderT, 30.0, (int) $doneA['doc'], 'T1');
            $doneState  = [$poolOf($orderT), $settledOf($doneA['doc']), $owedOf($doneA['doc']), $owedOf($doneB['doc'])];
            $doneTry    = $payIn($doneA['doc']);
            $doneOther  = $payIn($doneB['doc']);

            check('6c.16 A NOTE A REFUND HAS SETTLED IS OWED NOTHING AND SAYS SO WHEN ITS CREDIT IS TRIED, WHILE THE NOTE THAT STILL WAITS IS PAID IN', [
                'two notes wait, the first is refunded in full' => [$doneA['refused'], $doneB['refused'], $doneRefund > 0, $doneState],
                'the first is told it is paid'                  => $doneTry,
                'the second is paid in'                         => [$doneOther, $landedOf($doneB['doc']), $owedOf($doneB['doc']), $poolOf($orderT)],
            ], [
                'two notes wait, the first is refunded in full' => ['', '', true, ['20.00000000', '30.00000000', ['0.00000000', 'EUR'], ['20.00000000', 'EUR']]],
                'the first is told it is paid'                  => [
                    $thrown($paidWords($doneA['number'], 30.0, 30.0)),
                    CreditNoteRefusedException::class,
                    $paidWords($doneA['number'], 30.0, 30.0),
                ],
                'the second is paid in'                         => [['accepted', null, null], '20.00000000', ['0.00000000', 'EUR'], '0.00000000'],
            ]);

            // Order W: A (30.00) and B (20.00) wait; A is paid in, then tried
            // again while B still waits, as a second press of a retry does.
            // It is told it is already in the account. So it is when nothing
            // else waits: with B paid in too the order has nothing left, and
            // a note already in the account is still told that, not that the
            // order has nothing.
            $twiceA     = $numberNote($orderW, 3.0, 'customer_credit');
            $twiceB     = $numberNote($orderW, 2.0, 'customer_credit');
            $twiceFirst = $payIn($twiceA['doc']);
            $twiceAgain = $payIn($twiceA['doc']);
            $twiceOther = $payIn($twiceB['doc']);
            $twiceLast  = $payIn($twiceA['doc']);
            $entriesOf  = static fn (array $note): int => (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id = " . (int) $note['doc'],
            )->loadResult();
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...credit account; its money cannot be paid in twice.'.
            $wordsTwice = 'credit note ' . $twiceA['number'] . ' has already been paid into the customer\'s credit account; its money cannot be paid in twice.';

            check('6c.16 A NOTE ALREADY IN THE ACCOUNT IS TOLD SO WHEN ITS CREDIT IS TRIED AGAIN, WHILE ANOTHER NOTE WAITS AND WHEN THE ORDER HAS NOTHING LEFT', [
                'two notes wait, the first is paid in'     => [$twiceA['refused'], $twiceB['refused'], $twiceFirst],
                'tried again while the second waits'       => $twiceAgain,
                'the second is paid in'                    => $twiceOther,
                'tried again when the order has given all' => [$twiceLast, $poolOf($orderW)],
                'one entry in the account for each'        => [$entriesOf($twiceA), $entriesOf($twiceB), $landedOf($twiceA['doc']), $landedOf($twiceB['doc'])],
            ], [
                'two notes wait, the first is paid in'     => ['', '', ['accepted', null, null]],
                'tried again while the second waits'       => [$thrown($wordsTwice), CreditNoteRefusedException::class, $wordsTwice],
                'the second is paid in'                    => ['accepted', null, null],
                'tried again when the order has given all' => [[$thrown($wordsTwice), CreditNoteRefusedException::class, $wordsTwice], '0.00000000'],
                'one entry in the account for each'        => [1, 1, '30.00000000', '20.00000000'],
            ]);

            // ── what the order keeps is never more than it has ───────────────
            // Added 2026-10-01 (P-W4 fix pass, review PW4-R3). Order N: a note
            // of 30.00 waits, then refunds that name no note are recorded on
            // the order's payments: 30.00, leaving 20.00, then the other
            // 20.00, leaving nothing. The sentence said "a further 30,00 is
            // held" both times, money the order did not have, and that a void
            // frees it. It states what the order keeps: 20.00 while it has
            // 20.00. With nothing left nothing is kept for any note, so the
            // two-figure sentence answers, and a void of the note frees
            // nothing, as that sentence never said it would.
            $leftNote   = $numberNote($orderN, 3.0, 'customer_credit');
            $leftFirst  = $refundOn($orderN, 30.0, 0, 'N1');
            $leftLess   = [$poolOf($orderN), $contractFor($orderN, $cent), $owedOf($leftNote['doc'])];
            $leftSecond = $refundOn($orderN, 20.0, 0, 'N2');
            $leftNone   = [$poolOf($orderN), $contractFor($orderN, 10.0), $owedOf($leftNote['doc'])];
            $leftTry    = $payIn($leftNote['doc']);
            $leftVoid   = $voidNote($leftNote['doc'], 'the waiting note of an order with nothing left is voided');

            check('6c.16 THE SENTENCE STATES WHAT THE ORDER KEEPS FOR ITS WAITING NOTES, NEVER MORE THAN IT HAS, AND WITH NOTHING LEFT IT IS THE TWO-FIGURE SENTENCE', [
                'a note of 30.00 waits'      => [$leftNote['refused'], $headerOf($leftNote['doc'])[1] ?? null],
                'the order has 20.00 left'   => [$leftFirst > 0, $leftLess],
                'the order has nothing left' => [$leftSecond > 0, $leftNone],
                'the note cannot be paid in' => $leftTry,
                'and its void frees nothing' => [$leftVoid, $contractFor($orderN, 10.0), $owedOf($leftNote['doc'])],
            ], [
                'a note of 30.00 waits'      => ['', 'customer_credit'],
                'the order has 20.00 left'   => [true, ['20.00000000', $wordsHeld($cent, 0.0, 20.0, $leftNote['number']), ['30.00000000', 'EUR']]],
                'the order has nothing left' => [true, ['0.00000000', $wordsFull(10.0, 0.0), ['30.00000000', 'EUR']]],
                'the note cannot be paid in' => [$thrown($wordsFull(30.0, 0.0)), CreditNoteRefusedException::class, $wordsFull(30.0, 0.0)],
                'and its void frees nothing' => ['accepted', $wordsFull(10.0, 0.0), ['0.00000000', 'EUR']],
            ]);

            // ── a note that is, alone, for more than the order has ───────────
            // Added 2026-10-02 (unit WALLET-WORDS, W3; the returns review's
            // finding R1W-R6). Order X: notes A (30.00) and B (20.00) wait for
            // all of its 50.00, then a refund of 30.00 that names no note
            // leaves it 20.00. A is for more than the order can give back at
            // all, so no void of another note makes room for it. Its refusal
            // was the three-figure sentence, which named B as the note whose
            // void frees the money: a void that loses B and still pays
            // nothing. It is the two-figure sentence now, for A's pay-in and
            // for a new note of 20.01 alike. B, and a new note of 20.00 or of
            // a cent, which a void of the notes named does make room for, are
            // still told the three figures; B is paid in once A is voided.
            // What is refused and what is accepted is unchanged.
            //
            // W2 at the same time: [the message, reason(), reasonWithoutHint()].
            $refusalOf = static function (int $documentId) use ($db, $p, $waitingUserId): array {
                $document = $db->setQuery("SELECT * FROM `{$p}alfa_documents` WHERE id = {$documentId}")->loadObject();

                try {
                    CustomerCreditLedger::applyCreditNote(document: $document, userId: $waitingUserId);

                    return ['accepted'];
                } catch (CreditNoteRefusedException $e) {
                    return [$e->getMessage(), $e->reason(), method_exists($e, 'reasonWithoutHint') ? $e->reasonWithoutHint() : 'the refusal has no such reader'];
                }
            };
            $aloneA      = $numberNote($orderX, 3.0, 'customer_credit');
            $aloneB      = $numberNote($orderX, 2.0, 'customer_credit');
            $aloneRefund = $refundOn($orderX, 30.0, 0, 'X');
            $aloneState  = [$poolOf($orderX), $owedOf($aloneA['doc']), $owedOf($aloneB['doc'])];
            $aloneNew    = [$contractFor($orderX, $cent), $contractFor($orderX, 20.0), $contractFor($orderX, 20.0 + $cent)];
            $aloneTryA   = $refusalOf($aloneA['doc']);
            $aloneTryB   = $refusalOf($aloneB['doc']);
            $aloneRows   = (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_customer_credit_transactions` WHERE source_type = 'credit_note' AND source_id IN ("
                . (int) $aloneA['doc'] . ', ' . (int) $aloneB['doc'] . ')',
            )->loadResult();
            $aloneVoid   = $voidNote($aloneA['doc'], 'the note that is alone for more than its order has is voided');
            $aloneAfter  = [$payIn($aloneB['doc'])[0], $landedOf($aloneB['doc']), $poolOf($orderX)];

            check('6c.16 A NOTE THAT IS, ALONE, FOR MORE THAN THE ORDER CAN STILL GIVE BACK IS TOLD SO IN TWO FIGURES AND NAMES NO OTHER NOTE; ONE THAT A VOID MAKES ROOM FOR IS STILL TOLD THE THREE, AND IS PAID IN AFTER THAT VOID', [
                'two notes wait, then 30.00 is refunded' => [$aloneA['refused'], $aloneB['refused'], $aloneRefund > 0, $aloneState],
                'a new note: a cent, 20.00, 20.01'       => $aloneNew,
                'the first, 30.00 against 20.00'         => $aloneTryA,
                'the second, 20.00 against 20.00'        => $aloneTryB,
                'and no refusal wrote a wallet row'      => $aloneRows,
                'the first is voided'                    => [$aloneVoid, $headerOf($aloneA['doc'])],
                'and the second is paid in'              => $aloneAfter,
            ], [
                'two notes wait, then 30.00 is refunded' => ['', '', true, ['20.00000000', ['30.00000000', 'EUR'], ['20.00000000', 'EUR']]],
                'a new note: a cent, 20.00, 20.01'       => [
                    $wordsHeld($cent, 0.0, 20.0, $aloneA['number'], $aloneB['number']),
                    $wordsHeld(20.0, 0.0, 20.0, $aloneA['number'], $aloneB['number']),
                    $wordsFull(20.0 + $cent, 20.0),
                ],
                'the first, 30.00 against 20.00'         => [$thrown($wordsFull(30.0, 20.0)), $wordsFull(30.0, 20.0), $wordsFullAlone(30.0, 20.0)],
                'the second, 20.00 against 20.00'        => [
                    $thrown($wordsHeld(20.0, 0.0, 20.0, $aloneA['number'])),
                    $wordsHeld(20.0, 0.0, 20.0, $aloneA['number']),
                    $wordsHeldAlone(20.0, 0.0, 20.0, $aloneA['number']),
                ],
                'and no refusal wrote a wallet row'      => 0,
                'the first is voided'                    => ['accepted', [DocumentHelper::STATUS_VOIDED, 'customer_credit', '30.00000000']],
                'and the second is paid in'              => ['accepted', '20.00000000', '0.00000000'],
            ]);

            // ── the notes that wait are read in three statements ─────────────
            // Added 2026-10-01 (P-W4 fix pass, review PW4-R5). The hold read
            // what the account holds and what refunds settled once for EVERY
            // frozen note of the order, each time the ceiling was asked: two
            // statements a note. It reads the notes, then both figures for all
            // of them at once: three statements however many notes there are,
            // and one when no note of the order is frozen. Order Q carries
            // five frozen notes of 10.00, order R one, order F none.
            $five = [];

            foreach ([1, 2, 3, 4, 5] as $nth) {
                $five[$nth] = $numberNote($orderQ, 1.0, 'customer_credit');
            }

            $threeReads  = ['the notes' => 1, 'what the account holds for them' => 1, 'the refunds settled against them' => 1];
            $fiveWaiting = [$holdReads($orderQ), $contractFor($orderQ, $cent)];

            // One is paid in and one is settled by a refund that names it: all
            // five are still frozen and none is voided, three are still owed.
            $fivePaid   = $payIn($five[1]['doc']);
            $fiveRefund = $refundOn($orderQ, 10.0, (int) $five[2]['doc'], 'Q1');
            $fiveMixed  = [$holdReads($orderQ), $poolOf($orderQ), $contractFor($orderQ, $cent)];
            $fiveOwed   = array_values(array_map(static fn (array $note): array => $owedOf($note['doc']), $five));

            check('6c.16 THE NOTES THAT WAIT ARE READ IN THREE STATEMENTS HOWEVER MANY THEY ARE, AND NO FIGURE DEPENDS ON HOW THEY ARE READ', [
                'five notes are numbered'                    => array_values(array_map(static fn (array $note): array => [$note['refused'], $note['doc'] > 0], $five)),
                'five wait'                                  => $fiveWaiting,
                'one is paid in, one is settled by a refund' => [$fivePaid[0], $fiveRefund > 0],
                'five are frozen, three wait'                => $fiveMixed,
                'an order with one frozen note'              => $holdReads($orderR),
                'an order with none'                         => $holdReads($orderF),
            ], [
                'five notes are numbered'                    => array_fill(0, 5, ['', true]),
                'five wait'                                  => [
                    $threeReads,
                    $wordsHeld($cent, 0.0, 50.0, $five[1]['number'], $five[2]['number'], $five[3]['number'], $five[4]['number'], $five[5]['number']),
                ],
                'one is paid in, one is settled by a refund' => ['accepted', true],
                'five are frozen, three wait'                => [
                    $threeReads,
                    '30.00000000',
                    $wordsHeld($cent, 0.0, 30.0, $five[3]['number'], $five[4]['number'], $five[5]['number']),
                ],
                'an order with one frozen note'              => $threeReads,
                'an order with none'                         => ['the notes' => 1, 'what the account holds for them' => 0, 'the refunds settled against them' => 0],
            ]);

            // ── what a note is still owed, asked of the ledger ───────────────
            // Added 2026-10-01 (P-W4 fix pass, review PW4-R2). The return
            // screen's retry took the oldest note with nothing in the account,
            // so a note a refund had settled was retried for ever and a
            // younger note that still waited was never reached. Which note is
            // still owed its credit is the ledger's to say, in the figure the
            // hold itself is made of: the note's total, less what the account
            // holds for it, less the refunds settled against it. A voided note
            // is owed nothing, and so is a note that does not exist. A note
            // sent to another destination is owed its money all the same: it
            // only holds nothing on its order.
            $voidedFifth = $voidNote($five[5]['doc'], 'one of five frozen notes is voided while two still wait');
            $fifthTry    = $payIn($five[5]['doc']);
            // Re-authored (copy-clean 2026-10-12, owner ruling): '...has been voided; its money cannot be paid...'.
            $wordsFifth  = 'credit note ' . $five[5]['number'] . ' has been voided; its money cannot be paid into the customer\'s credit account.';

            check('6c.16 WHAT A NOTE IS STILL OWED IS ONE FIGURE THE LEDGER ANSWERS: ITS TOTAL LESS WHAT WAS PAID IN LESS WHAT REFUNDS SETTLED, NOTHING ONCE VOIDED, WHATEVER IT WAS FROZEN WITH', [
                'two notes while they wait'                   => $ownOwed,
                'part of one refunded, the other paid in'     => [$owedOf($ownA['doc']), $owedOf($ownB['doc'])],
                'paid in; settled by a refund; three waiting' => $fiveOwed,
                'the hold is what its notes are owed'         => $eight(array_sum(array_map(static fn (array $owed): float => (float) $owed[0], $fiveOwed))),
                'voided while two others wait'                => [$voidedFifth, $headerOf($five[5]['doc']), $owedOf($five[5]['doc'])],
                'and its credit, tried, is refused as voided' => $fifthTry,
                'what its void freed'                         => [$contractFor($orderQ, 10.0), $contractFor($orderQ, 10.0 + $cent)],
                'voided before it was paid in'                => $owedOf($voided['doc']),
                'sent elsewhere and unpaid'                   => [$headerOf($plain['doc']), $landedOf($plain['doc']), $owedOf($plain['doc'])],
                'a note that does not exist'                  => $owedOf($absentId),
            ], [
                'two notes while they wait'                   => [['30.00000000', 'EUR'], ['20.00000000', 'EUR']],
                'part of one refunded, the other paid in'     => [['20.00000000', 'EUR'], ['0.00000000', 'EUR']],
                'paid in; settled by a refund; three waiting' => [['0.00000000', 'EUR'], ['0.00000000', 'EUR'], ['10.00000000', 'EUR'], ['10.00000000', 'EUR'], ['10.00000000', 'EUR']],
                'the hold is what its notes are owed'         => '30.00000000',
                'voided while two others wait'                => ['accepted', [DocumentHelper::STATUS_VOIDED, 'customer_credit', '10.00000000'], ['0.00000000', 'EUR']],
                'and its credit, tried, is refused as voided' => [$thrown($wordsFifth), CreditNoteRefusedException::class, $wordsFifth],
                'what its void freed'                         => [null, $wordsHeld(10.0 + $cent, 10.0, 20.0, $five[3]['number'], $five[4]['number'])],
                'voided before it was paid in'                => ['0.00000000', 'EUR'],
                'sent elsewhere and unpaid'                   => [[1, null, '10.00000000'], '0.00000000', ['10.00000000', 'EUR']],
                'a note that does not exist'                  => ['0.00000000', 'EUR'],
            ]);

            // ── two notes numbered at once ───────────────────────────────────
            // Two workers, each on its own connection, number a 30.00 note to
            // customer credit on order C from one state. Whichever takes the
            // order lock first is kept inside it until the other says it is
            // asking for that lock, and a moment longer, so the other is queued
            // on it. The second is then judged with the first's note committed
            // and waiting.
            //
            // Re-authored 2026-10-09 (release unit ATOMICITY, owner card w23 A):
            // the first worker was kept inside the lock by its own
            // onDocumentBeforeIssue, which waited there for the other's draft.
            // That event is now answered before any transaction opens, so it
            // holds no lock: the run itself keeps the first worker inside the
            // lock, and each worker's answer is checked to come before it asked
            // for the lock.
            if (!\function_exists('pcntl_fork') || !\function_exists('pcntl_waitpid') || !\function_exists('posix_kill')) {
                skipped('6c.16 TWO NOTES NUMBERED AT ONCE FROM ONE STATE', 'this PHP cannot fork (pcntl), so the race cannot be run');
            } else {
                $raceDir = rtrim(sys_get_temp_dir(), '/') . '/alfa_pas16_' . bin2hex(random_bytes(6));

                if (!@mkdir($raceDir, 0700) && !is_dir($raceDir)) {
                    throw new RuntimeException('the race could not create its signal directory');
                }

                $signal = static function (string $name) use ($raceDir): void {
                    file_put_contents($raceDir . '/signal-' . $name, '1');
                };
                $await = static function (string $name, float $seconds) use ($raceDir): bool {
                    $until = microtime(true) + $seconds;

                    while (!is_file($raceDir . '/signal-' . $name)) {
                        if (microtime(true) > $until) {
                            return false;
                        }

                        usleep(2000);
                    }

                    return true;
                };

                $raceNext  = $nextOf($creditSeries);
                $workers   = [];
                $raceSaid  = [];

                try {
                    // A child would otherwise inherit this connection, and
                    // the first to end would close it under the others.
                    $db->disconnect();

                    foreach (['a' => 'b', 'b' => 'a'] as $self => $other) {
                        $pid = pcntl_fork();

                        if ($pid === -1) {
                            break;
                        }

                        if ($pid === 0) {
                            // The fixtures are the parent's to remove: this
                            // worker's copy of the teardown is switched off,
                            // and it ends without running shutdown functions.
                            $teardownDone = true;
                            $timing = ['go' => null, 'asked' => null, 'locked' => null, 'in' => null, 'out' => null, 'waited' => false];

                            try {
                                $db->connect();
                                $app->getDispatcher()->addListener('onDocumentBeforeIssue', static function () use (&$timing): void {
                                    $timing['in'] ??= microtime(true);
                                });

                                // Holding the lock, a worker stays inside it until the
                                // other is asking for it, then 0.3 s more, so the other's
                                // locking read is queued on the server.
                                $at = static function (string $point) use ($signal, $await, $self, $other, &$timing): void {
                                    $timing[$point] = microtime(true);

                                    if ($point === 'asked') {
                                        $signal('asking-' . $self);

                                        return;
                                    }

                                    $timing['waited'] = $await('asking-' . $other, 3.0);

                                    if ($timing['waited']) {
                                        usleep(300000);
                                    }

                                    $timing['out'] = microtime(true);
                                };

                                if ($await('go', 10.0)) {
                                    $timing['go'] = microtime(true);
                                    $said = $numberNote($orderC, 3.0, 'customer_credit', $at);
                                } else {
                                    $said = ['doc' => 0, 'number' => '', 'refused' => 'the start line never opened'];
                                }
                            } catch (\Throwable $e) {
                                $said = ['doc' => 0, 'number' => '', 'refused' => \get_class($e) . ': ' . $e->getMessage()];
                            }

                            $said['timing'] = $timing;
                            file_put_contents($raceDir . '/answer-' . $self, (string) json_encode($said, JSON_INVALID_UTF8_SUBSTITUTE));
                            posix_kill(getmypid(), \defined('SIGKILL') ? \SIGKILL : 9);

                            for (;;) {
                                sleep(60);
                            }
                        }

                        $workers[$self] = $pid;
                    }

                    $db->connect();
                    usleep(250000);
                    $signal('go');

                    $deadline = microtime(true) + 60.0;
                    $alive    = $workers;

                    while ($alive !== [] && microtime(true) < $deadline) {
                        foreach ($alive as $name => $worker) {
                            if (pcntl_waitpid($worker, $status, \WNOHANG) !== 0) {
                                unset($alive[$name]);
                            }
                        }

                        if ($alive !== []) {
                            usleep(20000);
                        }
                    }

                    foreach ($alive as $worker) {
                        posix_kill($worker, \defined('SIGKILL') ? \SIGKILL : 9);
                        pcntl_waitpid($worker, $status);
                    }
                } finally {
                    if (!$db->connected()) {
                        $db->connect();
                    }

                    foreach (['a', 'b'] as $name) {
                        $decoded         = json_decode((string) @file_get_contents($raceDir . '/answer-' . $name), true);
                        $raceSaid[$name] = \is_array($decoded) ? $decoded : ['doc' => 0, 'number' => '', 'refused' => 'no answer', 'timing' => []];

                        if ((int) ($raceSaid[$name]['doc'] ?? 0) > 0) {
                            $documentsCreated[] = (int) $raceSaid[$name]['doc'];
                        }
                    }

                    foreach (glob($raceDir . '/*') ?: [] as $file) {
                        @unlink($file);
                    }

                    @rmdir($raceDir);
                }

                $numbered = array_filter($raceSaid, static fn (array $said): bool => (int) ($said['doc'] ?? 0) > 0);
                $refused  = array_diff_key($raceSaid, $numbered);
                $winner   = (array) (reset($numbered) ?: []);
                $loser    = (array) (reset($refused) ?: []);

                check('6c.16 TWO NOTES NUMBERED AT ONCE FROM ONE STATE: ONE IS NUMBERED, THE OTHER IS REFUSED BEFORE NUMBERING AND NAMES IT', [
                    'workers'         => \count($workers),
                    'numbered'        => \count($numbered),
                    'the other said'  => (string) ($loser['refused'] ?? 'no worker was refused'),
                    'one number'      => $nextOf($creditSeries) - $raceNext,
                    'one note waits'  => [$notesOf($orderC), $contractFor($orderC, 20.0), $contractFor($orderC, 20.0 + $cent)],
                ], [
                    'workers'         => 2,
                    'numbered'        => 1,
                    'the other said'  => $wordsHeld(30.0, 20.0, 30.0, (string) ($winner['number'] ?? '?')),
                    'one number'      => 1,
                    'one note waits'  => [1, null, $wordsHeld(20.0 + $cent, 20.0, 30.0, (string) ($winner['number'] ?? '?'))],
                ]);

                // Correct answers alone would also follow from two notes
                // numbered one after the other, so the workers' own clocks
                // (one host) say whether they met at the lock. The first is
                // the worker that held the lock first.
                $byLock = $raceSaid;
                uasort($byLock, static fn (array $one, array $two): int => (float) ($one['timing']['locked'] ?? INF) <=> (float) ($two['timing']['locked'] ?? INF));
                $firstAt  = (array) (array_values($byLock)[0]['timing'] ?? []);
                $secondAt = (array) (array_values($byLock)[1]['timing'] ?? []);

                // Re-authored 2026-10-09 (release unit ATOMICITY, owner card w23 A):
                // the first stays inside its lock until the other is asking for
                // it, kept there by the run; each worker's onDocumentBeforeIssue
                // was answered before it asked for the lock.
                $answeredFirst = static fn (array $at): bool => \is_float($at['in'] ?? null) && \is_float($at['asked'] ?? null) && $at['in'] < $at['asked'];

                check('6c.16 the race was a race: each worker\'s onDocumentBeforeIssue was answered before it asked for the order lock, the first to hold that lock stayed inside it until the other was asking for it, and the other held it only afterwards', [
                    'each answered before it asked for the lock' => [$answeredFirst($firstAt), $answeredFirst($secondAt)],
                    'the first waited inside its lock'       => ($firstAt['waited'] ?? null) === true,
                    'the other asked for the lock meanwhile' => \is_float($secondAt['asked'] ?? null) && \is_float($firstAt['out'] ?? null) && $secondAt['asked'] < $firstAt['out'],
                    'and held it only afterwards'            => \is_float($secondAt['locked'] ?? null) && \is_float($firstAt['out'] ?? null) && $secondAt['locked'] > $firstAt['out'],
                    'the first is the note that was numbered' => (int) (array_values($byLock)[0]['doc'] ?? 0) > 0,
                ], [
                    'each answered before it asked for the lock' => [true, true],
                    'the first waited inside its lock'       => true,
                    'the other asked for the lock meanwhile' => true,
                    'and held it only afterwards'            => true,
                    'the first is the note that was numbered' => true,
                ]);
            }
        } catch (\Throwable $e) {
            check('6c.16 the waiting-credit arms ran without raising', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), null);
        }
    } catch (\Throwable $e) {
        check('6c. the minor-unit arms ran without raising', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), null);
    } finally {
        $params->set('default_currency', $shopDefault);
        $app->loadIdentity($identityBefore);
        $creditRowsCreated = array_values(array_unique(array_merge($creditRowsCreated, array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId} AND id > {$scaleMark}",
        )->loadColumn() ?: []))));
    }

    // ── 6d. THE CART OFFERS WHAT THE CHECKOUT WILL SPEND ───────────────────
    // The storefront opt-in is the shopper's only way in, so a balance the
    // checkout would spend and the cart never offers is credit stranded exactly
    // where the owner said it must not be. The gate was half a cent at two
    // decimals, and the figure beside it was formatted in the CART's currency —
    // the one place wallet money is shown to a shopper, labelled with a currency
    // that is not guaranteed to be the wallet's.
    //
    // The production template is rendered, through a site view stub that carries
    // the production snapshot: 6b's $render is administrator-only and its stub
    // has no snapshot.
    $optIn = static function (string $html): string {
        return preg_match('#<div class="cart-credit-optin">.*?<label>(.*?)</label>#s', $html, $m) === 1
            ? trim(preg_replace('/\s+/u', ' ', strip_tags($m[1])))
            : '';
    };
    $figureIn = static fn (string $label): string => preg_match('/[0-9][0-9.,]*/', $label, $m) === 1 ? $m[0] : '';
    // What the label must read, built from the currency ROW, never from format().
    $figureFor = static fn (object $row, float $amount): string => number_format(
        $amount,
        (int) $row->decimal_place,
        (string) $row->decimal_separator,
        (string) $row->thousand_separator,
    );

    try {
        if ($eur === null || $jpy === null || $kwd === null) {
            throw new RuntimeException('the shop does not publish EUR, JPY and KWD');
        }

        $params->set('default_currency', (int) $eur->number);

        // Headless, nothing has dispatched the component, so the asset registry
        // SiteApplication normally loads has to be asked for by name.
        $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
        \Joomla\CMS\Form\Form::addFormPath(JPATH_SITE . '/components/com_alfa/forms');

        $cartForm = null;

        try {
            $cartForm = $app->bootComponent('com_alfa')->getMVCFactory()
                ->createModel('Cart', 'Site', ['ignore_request' => true])->getForm([], false);
        } catch (\Throwable $e) {
            $cartForm = null;
        }

        $cartForm ??= new \Joomla\CMS\Form\Form('cart');

        $siteView = new class ($app->getDocument(), $cartForm) {
            public $snapshot;
            public $form;
            public $savedUserInfo = [];
            public $invoiceDiffers = false;
            public $pickerRole = null;
            public $selectUserInfoTpl = 'default_select_user_info';
            public $selectShipmentTpl = 'default_select_shipment';
            public $selectPaymentTpl = 'default_select_payment';

            public function __construct(private object $document, $form)
            {
                $this->form = $form;
            }

            public function getDocument(): object
            {
                return $this->document;
            }

            public function escape($value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            }

            public function loadTemplate($tpl = null): string
            {
                return '';
            }
        };

        $renderSite = static function (object $view): string {
            ob_start();

            try {
                // NOT a static closure: Closure::bind() answers null for one of
                // those, and calling null is a fatal rather than a failure.
                (\Closure::bind(function (): void {
                    include JPATH_SITE . '/components/com_alfa/tmpl/cart/default_cart_form.php';
                }, $view, \get_class($view)))();
            } finally {
                $html = (string) ob_get_clean();
            }

            return $html;
        };

        // The PRODUCTION snapshot, opened by id so a pre-existing cart of this
        // member's can never be picked instead.
        $viewCart = (object) [
            'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => (int) $eur->id, 'id_customer' => $memberId,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $viewCart, 'id');
        $created['carts'][] = FixtureIds::id('alfa_cart', (int) $viewCart->id);
        $viewCartLine = (object) [
            'id_cart' => (int) $viewCart->id, 'id_item' => (int) $items[0], 'id_combination' => null, 'quantity' => 1,
        ];
        $db->insertObject('#__alfa_cart_items', $viewCartLine, 'id');

        $siteView->snapshot = (new \Alfa\Component\Alfa\Site\Service\Cart\CheckoutCart(
            CartInternals::open((int) $viewCart->id, CartSubject::shopper(new User($memberId))),
            new \Alfa\Component\Alfa\Site\Service\Cart\CartSnapshotFactory(),
        ))->settle(84);

        check('6d. non-vacuous: the cart page renders, for the member whose wallet this is', [
            str_contains($renderSite($siteView), 'id="cart-form"'),
            (int) $siteView->snapshot->customer->id,
            (int) $siteView->snapshot->currency->getId(),
        ], [true, $memberId, (int) $eur->id]);

        // ── [6d.1] EUR, one cent ───────────────────────────────────────────
        $drainWallet('payment-amount-suite: 6d EUR');
        $fundRaw($minorUnit($eur), 'payment-amount-suite: 6d one cent');
        $label = $optIn($renderSite($siteView));

        check('6d. THE CART OFFERS A ONE-CENT BALANCE', [$label !== '', $figureIn($label)], [true, $figureFor($eur, 0.01)]);

        // ── [6d.2] KWD, one fils — the balance the checkout would spend ────
        $params->set('default_currency', (int) $kwd->number);
        $drainWallet('payment-amount-suite: 6d KWD');
        $fundRaw($minorUnit($kwd), 'payment-amount-suite: 6d one fils');
        $label = $optIn($renderSite($siteView));

        check('6d. THE CART OFFERS A ONE-MINOR-UNIT BALANCE AT THREE DECIMALS', [
            $label !== '', $figureIn($label),
        ], [true, $figureFor($kwd, 0.001)]);

        // ── [6d.3] JPY, one yen ────────────────────────────────────────────
        $params->set('default_currency', (int) $jpy->number);
        $drainWallet('payment-amount-suite: 6d JPY');
        $fundRaw($minorUnit($jpy), 'payment-amount-suite: 6d one yen');
        $label = $optIn($renderSite($siteView));

        check('6d. THE CART OFFERS A ONE-YEN BALANCE', $label !== '', true);

        // ── [6d.6] the wallet's currency, not the cart's ───────────────────
        // The same render: the cart is in euro and the wallet in yen, which is
        // the one place the two can differ, and the only honest label is the
        // wallet's — a yen figure carries no decimals at all, while the cart's
        // rendering of the same balance invents two.
        check('6d. THE OPT-IN NAMES THE WALLET\'S CURRENCY, NOT THE CART\'S', [
            $figureIn($label), preg_match('/[0-9][.,][0-9]/', $label) === 1,
        ], [$figureFor($jpy, 1.0), false]);

        // ── [6d.4] nothing to offer ────────────────────────────────────────
        $params->set('default_currency', (int) $eur->number);
        $drainWallet('payment-amount-suite: 6d empty wallet');
        $html = $renderSite($siteView);

        check('6d. A ZERO BALANCE IS NOT OFFERED', [
            str_contains($html, 'cart-credit-optin'), str_contains($html, 'name="use_credit"'), str_contains($html, 'id="cart-form"'),
        ], [false, false, true]);

        // ── [6d.5] a residue that rounds to zero is not an offer ───────────
        $residueId = $fundRaw(0.004, 'payment-amount-suite: 6d sub-minor residue');
        $html      = $renderSite($siteView);

        check('6d. A BALANCE THAT ROUNDS TO ZERO IS NOT OFFERED', [
            str_contains($html, 'cart-credit-optin'), str_contains($html, 'id="cart-form"'),
        ], [false, true]);
        check('    and that residue row is still there, untouched', $eight($db->setQuery(
            "SELECT amount FROM `{$p}alfa_customer_credit_transactions` WHERE id = {$residueId}",
        )->loadResult()), '0.00400000');

        // ── [6d.8] a guest is offered nothing at all ───────────────────────
        $guestCart = (object) [
            'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => (int) $eur->id, 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $guestCart, 'id');
        $created['carts'][] = FixtureIds::id('alfa_cart', (int) $guestCart->id);
        $guestCartLine = (object) [
            'id_cart' => (int) $guestCart->id, 'id_item' => (int) $items[0], 'id_combination' => null, 'quantity' => 1,
        ];
        $db->insertObject('#__alfa_cart_items', $guestCartLine, 'id');

        $guestView = clone $siteView;
        $guestView->snapshot = (new \Alfa\Component\Alfa\Site\Service\Cart\CheckoutCart(
            CartInternals::open((int) $guestCart->id, CartSubject::shopper(new User(0))),
            new \Alfa\Component\Alfa\Site\Service\Cart\CartSnapshotFactory(),
        ))->settle(84);
        $html = $renderSite($guestView);

        check('6d. A GUEST IS OFFERED NO WALLET AT ALL', [
            (int) $guestView->snapshot->customer->id, str_contains($html, 'cart-credit-optin'), str_contains($html, 'id="cart-form"'),
        ], [0, false, true]);

        // ── [6d.7] the source itself, read as code ─────────────────────────
        $optInSource = SourceFile::code(JPATH_SITE . '/components/com_alfa/tmpl/cart/default_cart_form.php');
        // A DECIMAL literal: the block legitimately asks whether the user id is
        // above zero, and that is not a money threshold.
        $numericGate = preg_match('/\$credit[A-Za-z]*\s*[<>]=?\s*[0-9]*\.[0-9]+/', $optInSource, $m) === 1 ? $m[0] : '';

        check('6d. the opt-in is gated on the wallet currency, not a decimal literal', [
            $numericGate,
            str_contains($optInSource, 'snapshot->currency'),
            str_contains($optInSource, 'Currency::getDefault()'),
        ], ['', false, true]);
    } catch (\Throwable $e) {
        check('6d. the storefront opt-in arms ran without raising', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), null);
    } finally {
        $params->set('default_currency', $shopDefault);
        $app->loadIdentity($identityBefore);
        $creditRowsCreated = array_values(array_unique(array_merge($creditRowsCreated, array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId} AND id > {$scaleMark}",
        )->loadColumn() ?: []))));
    }

    // ── what these two sections must have left behind: nothing unrecorded ──
    // 6b's sweep does not reach this far, so the proof is that every row above
    // the mark is one the teardown has been told about — anything else would be
    // deleted by nobody, counted by the census, and folded into a real
    // shopper's cached balance by the teardown's repair.
    check('6c/6d. every wallet row these sections wrote is recorded for teardown', array_values(array_diff(
        array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$memberId} AND id > {$scaleMark}",
        )->loadColumn() ?: []),
        array_map('intval', $creditRowsCreated),
    )), []);
    check('6c/6d. and every currency row', array_values(array_diff(
        array_map('intval', $db->setQuery(
            "SELECT id FROM `{$p}alfa_currencies` WHERE id > {$currencyMark}",
        )->loadColumn() ?: []),
        array_map('intval', $currenciesCreated),
    )), []);
    check('6c/6d. the shop is settling in its own currency again', (int) $params->get('default_currency', 0), (int) $shopDefault);
}

// ── 9. a refused placement leaves nothing ──────────────────────────────────
$badCart = (object) [
    'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
    'id_currency' => $currency, 'id_customer' => 0,
    'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
    'recognize_key' => bin2hex(random_bytes(32)),
];
$db->insertObject('#__alfa_cart', $badCart, 'id');
$created['carts'][] = FixtureIds::id('alfa_cart', (int) $badCart->id);
$line = (object) ['id_cart' => (int) $badCart->id, 'id_item' => (int) $items[0], 'id_combination' => null, 'quantity' => 1];
$db->insertObject('#__alfa_cart_items', $line, 'id');

$cart = CartInternals::open((int) $badCart->id);
$cart->computation->bindDeliveryPlace(84);
$cart->rows->chooseShipment((int) (array_key_first($cart->computation->methods()->shipments()) ?? 0));
$ordersBefore = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders`")->loadResult();

// No email: refused before anything durable is written.
$rejected = (new OrderPlacement(CartInternals::placement($cart), new User(0)))->place(new PlacementCommand(
    delivery: array_diff_key($details, array_flip(['email'])),
    paymentMethodId: (int) (array_key_first($cart->computation->methods()->payments()) ?? 0),
    shipmentMethodId: (int) $cart->hydrator->current()->shipmentId(),
));

check('9. a placement that cannot proceed is refused', $rejected, false);
check('   no order row was written', (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders`")->loadResult(), $ordersBefore);
check('   and the cart survives to be corrected', (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_cart` WHERE id = " . (int) $badCart->id)->loadResult(), 1);

// ── 10. WHOSE PRICES? ───────────────────────────────────────────────────────
// Every scenario above places an order for a customer while the harness itself
// is signed in as somebody else, and then asserts nothing whatsoever about
// which of those two people the goods were priced for. That gap is the point
// of this scenario, because the two answers are not the same answer.
//
// The setup isolates the one variable. The cart belongs to the customer and
// the placement is handed the customer, in BOTH runs. The only difference is
// who the application says is signed in. If the money moves, the money is
// following the signed-in actor rather than the customer whose cart it is.
//
// This is deliberately written to record what the code does TODAY. It is the
// baseline for the explicit-subject work, and when that work lands these
// assertions must be INVERTED, not deleted: the same cart must then come to
// the same total no matter who is holding the keyboard.
// A CHECKED ID: 0 is usergroup 0, the PUBLIC price. 2026-10-05 (SUITE-HAZARD-2): stored in this
// process's copy of the group tree, never the shop's (storing a group rebuilds the whole nested
// set); the seam throws rather than answer an id that is not positive.
$groupId = ProcessSeam::group('Alfa pricing subject probe ' . bin2hex(random_bytes(4)), 1);

$makeUser = static function (string $name, array $groups) use ($db, $p): int {
    $row = (object) [
        'name' => $name, 'username' => strtolower(str_replace(' ', '.', $name)) . '.' . bin2hex(random_bytes(4)),
        'email' => bin2hex(random_bytes(6)) . '@example.test', 'password' => '',
        'block' => 0, 'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'),
        'params' => '{}', 'authProvider' => '',
    ];
    $db->insertObject('#__users', $row, 'id');

    foreach ($groups as $gid) {
        $db->setQuery('INSERT INTO `' . $p . 'user_usergroup_map` (user_id, group_id) VALUES (' . (int) $row->id . ', ' . (int) $gid . ')')->execute();
    }

    return (int) $row->id;
};

// The same, for the operator's group.
$operatorGroupId = ProcessSeam::group('Alfa pricing operator probe ' . bin2hex(random_bytes(4)), 1);

$customerId = $makeUser('Alfa Probe Customer', [2, $groupId]);
$operatorId = $makeUser('Alfa Probe Operator', [2, $operatorGroupId]);

// A price only this group can see, far enough from the public one that no
// rounding could ever bring the two together.
// Two things about this table decide the shape of the fixture.
//
// Every "any" axis is the integer 0, never NULL — the loader filters with
// `user_id = 0 OR user_id = x` and `usergroup_id IN (...)`, and a NULL matches
// neither. So the fixture copies the public row and changes one column, which
// also makes the usergroup the only variable in the comparison.
//
// And the group price must be CHEAPER than the public one to have any effect at
// all. PriceComputationEngine::selectBaseRow() ranks candidate rows by quantity
// range, then publish window, then override, then lowest value — usergroup
// specificity is not a tie-break anywhere in that list. A group price set ABOVE
// the public price therefore loses to it silently. That is a real limitation of
// the pricing engine rather than a property of this test, it is recorded here
// because the fixture has to work around it, and it is nobody's business to fix
// while this suite is only being repaired.
$publicRow = $db->setQuery(
    "SELECT * FROM `{$p}alfa_items_prices`
      WHERE item_id = " . (int) $items[0] . " AND state = 1 AND usergroup_id = 0 AND user_id = 0
      ORDER BY id LIMIT 1",
)->loadObject();

$groupPrice = clone $publicRow;
unset($groupPrice->id);
$groupPrice->value        = (float) $publicRow->value / 2.0;
$groupPrice->usergroup_id = $groupId;
$db->insertObject('#__alfa_items_prices', $groupPrice, 'id');

// And one for the OPERATOR's group, cheaper still. Without it the test could
// only show that the operator fails to get their own price by never having one;
// with it, a price the operator really is entitled to is sitting in the same
// table, one row away, and the assertion that it does not reach the customer's
// order means something.
$operatorPrice = clone $publicRow;
unset($operatorPrice->id);
$operatorPrice->value        = (float) $publicRow->value / 3.0;
$operatorPrice->usergroup_id = $operatorGroupId;
$db->insertObject('#__alfa_items_prices', $operatorPrice, 'id');

// The index keeps its rows by context: a currency class, a place class and a set of pricing groups, the set found by
// the SHA-1 of its list. A sync only asks for the contexts of a new set and queues their price.set.prepare jobs; until a
// context is prepared readers do not read it. The contexts of the two new sets are prepared here, in this process,
// which holds the copy of the group tree the two groups live in, chunk by chunk as the job prepares them; the last
// chunk marks the context prepared and switches it live.
$indexSync = new \Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService();
$indexSync->syncItem((int) $items[0]);
$waitingContexts = array_map('intval', $db->setQuery(
    "SELECT c.id FROM `{$p}alfa_price_contexts` AS c
      INNER JOIN `{$p}alfa_price_group_sets` AS s ON s.id = c.group_set_id
      WHERE c.prepared_at IS NULL AND (FIND_IN_SET(" . (int) $groupId . ', s.group_list) OR FIND_IN_SET(' . (int) $operatorGroupId . ', s.group_list))
      ORDER BY c.id',
)->loadColumn() ?: []);

foreach ($waitingContexts as $waitingContext) {
    do {
        $preparation = $indexSync->prepareContextChunk(contextId: $waitingContext, limit: 200);
    } while ($preparation['state'] === 'chunk');

    if ($preparation['state'] === 'failed') {
        echo '  note the preparation of price context ', $waitingContext, ' failed: ', ($preparation['failure'] ?? null)?->getMessage() ?? 'no reason given', "\n";
    }
}

// 2026-10-05: the price index keys a slot by the SET of pricing groups its customers hold (owner ruling w27-listing-price-two-pricing-groups A):
// the customer and the operator each hold one, their own group; the public slot holds none.
// A slot is read where the storefront reads it: the context PriceIndexSyncService::readContext() answers for a
// visitor placed in that group alone, in the shop's currency. A group's slot counts only when that context is the
// group's own and live (ready), so another set's prices read in its place never pass for the group's. The public
// slot is whatever an anonymous visitor reads.
$slot = static function (int $usergroup) use ($db, $p, $items, $currency): float {
    $read = \Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService::readContext(
        context: \Alfa\Component\Alfa\Site\Service\Pricing\PriceContext::forIndex(currencyId: $currency, placeId: 0, usergroupId: $usergroup),
    );

    if ($read === null || ($usergroup > 0 && !$read['ready'])) {
        return 0.0;
    }

    return (float) $db->setQuery(
        "SELECT final_price FROM `{$p}alfa_items_price_index`
          WHERE context_id = " . (int) $read['context'] . ' AND item_id = ' . (int) $items[0] . ' AND combination_id = 0
          ORDER BY valid_from DESC LIMIT 1',
    )->loadResult();
};

// A vacuous fixture would let every assertion below pass without meaning
// anything, so prove the fixture bites before trusting what it measures.
check('10. the group price reaches the index', $slot($groupId) > 0, true);
check('    and it is not the public price', cents($slot($groupId)) !== cents($slot(0)), true);
check('    the operator has a different price of their own', cents($slot($operatorGroupId)) !== cents($slot($groupId)), true);

$identity = static function (int $userId) use ($app): void {
    $app->loadIdentity(new User($userId));
};

// THE SAME CUSTOMER, NAMED. Only the person at the keyboard changes between
// these two placements: same cart shape, same customer, same goods. The subject
// says who the order is FOR and who is DOING it, and the money must answer only
// to the first.
$buyer = new User($customerId);

$identity($customerId);
$asCustomer = $place([$items[0] => 1], 84, '', $customerId, subject: CartSubject::of($buyer, $buyer));

$identity($operatorId);
$asOperator = $place([$items[0] => 1], 84, '', $customerId, subject: CartSubject::of($buyer, new User($operatorId)));

$identity(0);

check('    both orders belong to the same customer',
    [$asCustomer['id_user'], $asOperator['id_user']], [$customerId, $customerId]);

// THE INVERSION. This assertion used to state the opposite and pass — the
// pre-E.1 behaviour is preserved as the contrast block below, so what changed
// is legible rather than merely gone.
check('    THE PRICE FOLLOWS THE CUSTOMER, NOT WHO IS SIGNED IN',
    cents($asCustomer['goods']), cents($asOperator['goods']));
check('    and it is the customer\'s own group price, both times',
    [cents($asCustomer['goods']), cents($asOperator['goods'])],
    [cents($slot($groupId)), cents($slot($groupId))]);
check('    the operator\'s own price never reaches the customer\'s order',
    cents($asOperator['goods']) !== cents($slot($operatorGroupId)), true);
check('    nor does the public price the customer had outgrown',
    cents($asOperator['goods']) !== cents($slot(0)), true);
check('    and the shopper is charged what was written',
    cents($asOperator['paid']), cents($asOperator['goods'] + $asOperator['shipping']));

// The two identities are recorded separately rather than collapsed: the order
// is the customer's, the action was the operator's. What created_by should MEAN
// for an administrative placement is not decided here.
check('    id_user is the customer in both', [$asCustomer['id_user'], $asOperator['id_user']], [$customerId, $customerId]);
check('    created_by is whoever placed it', [$asCustomer['created_by'], $asOperator['created_by']], [$customerId, $operatorId]);

// The order's own pricing context agrees with the money on its lines. It always
// named the right subject; now the lines do too.
// A placement that made no order has no context: the reader refuses its id, and that is a failure of these arms, not
// the end of the run, so the teardown and the census below still run.
try {
    $context = \Alfa\Component\Alfa\Administrator\Helper\OrderHelper::buildOrderPriceContext((int) $asOperator['orderId']);
    check('    the order price context names the same subject the lines were priced for',
        \in_array($groupId, $context->getUserGroups(), true), true);
    check('    and not the operator\'s',
        \in_array($operatorGroupId, $context->getUserGroups(), true), false);
} catch (\Throwable $e) {
    check('    the order price context of the operator\'s order can be read', \get_class($e) . ': ' . $e->getMessage(), null);
}

// ── the contrast: what an UNNAMED subject still means ──────────────────────
// Kept deliberately. A caller that names nobody gets "whoever is signed in",
// which is exactly what the storefront wants and exactly what every path did
// before the subject existed. This is the behaviour the assertions above used to
// record, preserved so that the change is a documented difference rather than a
// deleted test.
$identity($operatorId);
$ambientRun = $place([$items[0] => 1], 84, '', $customerId);
$identity(0);

check('    an unnamed subject still prices for whoever is signed in',
    cents($ambientRun['goods']), cents($slot($operatorGroupId)));
check('    which is NOT the customer whose cart it is',
    cents($ambientRun['goods']) !== cents($asCustomer['goods']), true);

// Also registered as a shutdown function, so exit()/fatal cleans up too;
// calling it here is what lets the census below assert a clean table.
$teardown();

$end = $counts();
// TWO DIFFERENT QUESTIONS, ASKED SEPARATELY.
//
// A NEGATIVE delta means this run deleted a row that was there before it — over
// deletion, the failure class this teardown was rewritten to make impossible.
// It is never ambiguous and never somebody else's doing, so it is asserted on
// its own and named for what it is.
//
// A POSITIVE delta is either a row this run leaked or a row a concurrently
// running suite created, and from a whole-table count the two are
// indistinguishable. It stays asserted — leak detection is worth more than the
// occasional investigation — but it is named so that a red gate is read
// correctly rather than chased as corruption.
$destroyed = [];
$leftBehind = [];

foreach ($end as $table => $count) {
    $delta = $count - $before[$table];

    if ($delta < 0) {
        $destroyed[$table] = $delta;
    } elseif ($delta > 0) {
        $leftBehind[$table] = $delta;
    }
}

check('the suite destroyed nothing that was there before it', $destroyed, []);
check('the suite left nothing behind', $leftBehind, []);
check('no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $created['orders'] ?? []), []);
check('no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

// Added 2026-10-01 (unit P-W3 fix pass; review F2): the census above counts
// no session row, since every visitor of the site adds one. This run's own is
// asked for by its id: -1 when no id was recorded, so a run that started no
// session, or lost its id, fails here.
check('the CLI session row this run started is gone', $sessionCreated === '' ? -1 : (int) $db->setQuery(
    'SELECT COUNT(*) FROM `' . $p . 'session` WHERE session_id = ' . $db->quote($sessionCreated),
)->loadResult(), 0);

// After the census: the products and their prices were there before it too.
$fx->teardown();
echo '  fixture ids: items=', implode(',', $fx->createdItemIds()), '; token=', $fx->token(), '; orders=', implode(',', array_unique(array_map('intval', (array) ($created['orders'] ?? [])))), '; carts=', implode(',', array_unique(array_map('intval', (array) ($created['carts'] ?? [])))), '; users=', implode(',', array_unique(array_map('intval', (array) (array_merge($usersCreated, [$customerId, $operatorId]))))), '; documents=', implode(',', array_unique(array_map('intval', (array) ($documentsCreated)))), '; currencies=', implode(',', array_unique(array_map('intval', (array) ($currenciesCreated)))), '; series=', implode(',', array_unique(array_map('intval', (array) ($seriesCreated)))), '; credit_rows=', implode(',', array_unique(array_map('intval', (array) ($creditRowsCreated)))), '; session=', $sessionCreated, "\n";

check('[SH] no shop row was changed: the groups and the methods lived in this process only', ProcessSeam::untouched(), []);

echo "\npayment amount: {$pass} passed, {$fail} failed" . ($skip > 0 ? ", {$skip} skipped" : '') . "\n";

exit($fail === 0 ? 0 : 1);

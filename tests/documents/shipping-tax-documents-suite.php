<?php

/**
 * A SHIPPING CHARGE SPLIT OVER SEVERAL TAX RATES IS DOCUMENTED ONE LINE PER RATE.
 *
 * A parcel whose charge was split by the order's items (Proportional, items at more than one rate) holds its parts
 * (shipping_tax_parts). Its documents print the shipping one line per part, at the part's rate with the name of the
 * rule the items at that rate carry, so each rate's VAT summary carries its part; a partial document claims what the
 * parcel has left, never twice; a credit note (the refund document) gives back from the invoice's lines rate by rate;
 * a shipping discount follows the shipping's rates. A charge at one rate (Fixed, Highest, Proportional over one rate)
 * is one line, as before. The order's own views read the same frozen parts.
 *
 *   [D1] the full invoice of a mixed order (10.00 at 6% and 50.00 at 24%, shipping 5.00 net): two shipping lines, 0.83
 *        + 0.05 at 6% and 4.17 + 1.00 at 24%, each naming its rule; VAT summary 6%: 10.83 / 0.65, 24%: 54.17 / 13.00.
 *   [D2] a partial invoice: the book with the shipping, then the lamp with none; the parcel has nothing left after the
 *        first.
 *   [D3] the refund: a credit note of 3.00 of the invoiced shipping, shared over its two rates by what each has left
 *        (0.44 and 2.56, nets 0.42 and 2.06), then one of the rest, which takes each rate's exact remainder.
 *   [D4] free shipping on a mixed order: the discount lines follow the shipping's rates and cancel each part exactly.
 *   [D5] Highest, Fixed and Proportional over one rate: one shipping line, at its one rate.
 *   [D6] a 0% item: its part is a 0% line, and the 0% summary carries it untaxed.
 *   [D7] a discounted item: the split follows the net after the discount.
 *   [D8] the order reconciliation takes each part's line at its own rate as consistent.
 *   [D9] the customer's order view and the order e-mail print the shipping's tax at each rate; free shipping prints
 *        none.
 *   [T1] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under
 *        the shop's prefix, no table was made there, and the media folders and the download store hold the files they
 *        held; no statement of the run named a table outside its prefix (IsolatedRun::refused()); the run's status,
 *        this process's copy of the status tables, changed no row outside it (ProcessSeam::untouched()).
 *
 * SEEDED, and why. The parcels are written as rows, with the figures the one calculation (ShippingTaxSplit) makes for
 * the order's items, as the placement freezes them: the demo's carrier does not price these orders. Every expected
 * figure is this suite's own integer arithmetic in minor units, never a figure the code under test hands back. The
 * run's products (unpublished, no stock), orders, parcels, rules, series, documents and addresses are its own. The
 * orders stand in a quiet status of the run's own, in this process's copies of the status tables (harness
 * OwnStatuses), and the run acts as a Super User of its own (OwnShop).
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows, the accounts, the addresses and the orders empty; Joomla's other tables empty.
 * A statement that names a table outside the run's prefix is refused and counted. Every row the suite seeds is
 * written to the run's tables; the run's drop takes them, the one end there is.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/documents/shipping-tax-documents-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or define('_JEXEC', 1);
\defined('JPATH_BASE') or define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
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
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedTax;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingCharge;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingPriceEntryMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxBreakdown;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxPart;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxSplit;
use Alfa\Component\Alfa\Site\Service\Summary\SummaryRow;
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
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zshiptaxdocs', settings: []);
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
function std_section(string $title): void
{
    echo "\n{$title}\n";
}

echo "A shipping charge split over several tax rates is documented one line per rate\n", str_repeat('=', 78), "\n";

// A connection of its own, by the configuration's prefix, the run's: what another request can see is what is committed.
$oracle = BackgroundTables::second();
$op = $oracle->getPrefix();
$run = bin2hex(random_bytes(4));
$tag = 'STD' . strtoupper($run);

$existing = array_map('strval', $oracle->setQuery('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->loadColumn() ?: []);
$itemNameTables = array_values(array_filter($existing, static function (string $table) use ($oracle, $op): bool {
    if (!preg_match('/^' . preg_quote($op . 'alfa_items', '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
        return false;
    }

    $columns = $oracle->setQuery('SHOW COLUMNS FROM `' . $table . '`')->loadColumn() ?: [];

    return \in_array('id_item', $columns, true) && \in_array('name', $columns, true);
}));

// The census: every table of the shop's and its files, on the oracle's connection, by the shop's own prefix
// (harness BackgroundTables).
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$openingCensus = $census();
$seriesCodes = ['STDI' . strtoupper($run), 'STDC' . strtoupper($run)];

// The oracle's arithmetic: whole minor units and thousandths of a percent, rounded half away from zero.
$half = static fn (int $numerator, int $denominator): int => intdiv(2 * $numerator + $denominator, 2 * $denominator);
$cumulative = static function (int $amount, array $weights) use ($half): array {
    $whole = array_sum($weights);
    $sofar = 0;
    $given = 0;
    $parts = [];

    foreach ($weights as $weight) {
        $sofar += $weight;
        $target = $half($amount * $sofar, $whole);
        $parts[] = $target - $given;
        $given = $target;
    }

    return $parts;
};
/** A net split by values, each part taxed on its net: [rate text, value, net, tax]. */
$splitNet = static function (int $net, array $groups) use ($cumulative, $half): array {
    $nets = $cumulative($net, array_column($groups, 1));
    $out = [];

    foreach ($groups as $i => [$rate, $value, $thousandths]) {
        $out[] = [$rate, $value, $nets[$i], $half($nets[$i] * $thousandths, 100000)];
    }

    return $out;
};

// [0] preconditions
std_section('[0] preconditions');

// The run acts as a Super User of its own (harness OwnShop), and places its orders in a quiet status of its own
// (harness OwnStatuses, in this process's copies of the status tables), never the shop's.
$superUserId = OwnShop::superUser($db, 'shipping-tax-documents');
$quietStatus = OwnStatuses::make($db, 'shipping-tax-documents quiet');
$currency = Currency::getDefault();

$ready = $check('[0a] the run can judge: com_alfa issues, the credit type draws on the credit pool, a Super User, a quiet status, a two-place currency, the parcel columns of the Shipping tax',
    [
        DocumentHelper::isIssuerEnabled(),
        DocumentHelper::poolOf(DocumentHelper::TYPE_CREDIT_INVOICE),
        $superUserId > 0,
        $quietStatus > 0,
        $currency->getDecimalPlaces(),
        array_values(array_intersect(['shipping_tax_mode', 'shipping_tax_parts'], array_map('strval', $oracle->setQuery("SHOW COLUMNS FROM `{$op}alfa_order_shipments`")->loadColumn() ?: []))),
    ],
    [true, DocumentHelper::POOL_CREDIT, true, true, 2, ['shipping_tax_mode', 'shipping_tax_parts']]);

if (!$ready) {
    exit(1);
}

$app->loadIdentity(new User($superUserId));
$m = static fn (string $amount): Money => Money::of($amount, $currency);

$makeItem = static function (string $sku) use ($db, $itemNameTables): int {
    $item = (object) [
        'id_category_default' => 0, 'sku' => $sku, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0.5, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');

    foreach ($itemNameTables as $table) {
        $row = (object) ['id_item' => (int) $item->id, 'name' => 'Shipping tax documents ' . $sku, 'alias' => 'shipping-tax-documents-' . (int) $item->id];
        $db->insertObject($table, $row);
    }

    return (int) $item->id;
};

$bookItem = $makeItem($tag . '-BOOK');
$lampItem = $makeItem($tag . '-LAMP');
$exemptItem = $makeItem($tag . '-EXEMPT');

$makeSeries = static function (string $docType, string $code) use ($db, $run): int {
    $series = (object) [
        'doc_type' => $docType, 'code' => $code, 'title' => 'shipping tax documents fixture ' . $run, 'prefix' => $code . '-',
        'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'current_year' => null, 'is_default' => 0, 'state' => 1,
        'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
    ];
    $db->insertObject('#__alfa_document_series', $series, 'id');

    return (int) $series->id;
};

$salesSeries = $makeSeries(DocumentHelper::TYPE_INVOICE, $seriesCodes[0]);
$creditSeries = $makeSeries(DocumentHelper::TYPE_CREDIT_INVOICE, $seriesCodes[1]);

$names = ['VAT 6% ' . $tag, 'VAT 24% ' . $tag];
$line = static fn (int $itemId, string $excl, string $incl, float $rate, string $taxName, string $discountExcl = '0', string $discountIncl = '0'): array => [
    'id_item' => $itemId, 'quantity' => 1, 'name' => json_encode(['en_gb' => 'Shipping tax documents line'], JSON_UNESCAPED_UNICODE),
    'sku' => 'STD-' . $itemId,
    'total_price_tax_excl' => $excl, 'total_price_tax_incl' => $incl, 'tax_rate' => $rate, 'tax_name' => $taxName,
    'discount_amount_tax_excl' => $discountExcl, 'discount_amount_tax_incl' => $discountIncl,
];
$bookLine = $line($bookItem, '10.00', '10.60', 6.0, $names[0]);
$lampLine = $line($lampItem, '50.00', '62.00', 24.0, $names[1]);

$makeOrder = static function (string $who, array $lines) use ($db, $quietStatus, $tag): int {
    $address = (object) ['id_user' => 0, 'name' => 'Shipping Tax Documents ' . $who . ' ' . $tag, 'email' => 'shipping.tax.documents.' . strtolower($who) . '@example.test'];
    $db->insertObject('#__alfa_user_info', $address, 'id');

    $created = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => (string) $address->name, 'customer_email' => (string) $address->email, 'customer_is_guest' => 1,
        'id_order_status' => $quietStatus, 'id_address_delivery' => (int) $address->id, 'id_address_invoice' => (int) $address->id,
        'source' => 'admin', 'created_by' => 0, 'actor_name' => 'Shipping tax documents suite', 'id_currency' => 0, 'lines' => $lines,
    ]);

    return (int) $created->orderId;
};

/** The order's goods as the calculation reads them, from its frozen lines. */
$goodsOf = static function (int $orderId) use ($oracle, $op, $m): array {
    return array_map(
        static fn (object $row): array => ['rate' => (string) $row->tax_rate, 'name' => (string) $row->tax_name, 'net' => $m((string) $row->total_price_tax_excl)],
        $oracle->setQuery("SELECT tax_rate, tax_name, total_price_tax_excl FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadObjectList() ?: [],
    );
};

/** A parcel written as the placement freezes one: the charge the one calculation makes, its mode, chain and parts. */
$parcel = static function (int $orderId, ShippingCharge $charge, string $name) use ($db, $currency): int {
    $row = (object) [
        'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => $name, 'shipment_method_type' => '',
        'id_currency' => (int) $currency->getId(),
        'shipping_cost_tax_excl' => $charge->taxExcl->getAmount(), 'shipping_cost_tax_incl' => $charge->taxIncl->getAmount(),
        'shipping_tax_rate' => $charge->parts !== [] ? ShippingTaxSplit::rateOf($charge->parts) : number_format($charge->taxRate, 3, '.', ''),
        'shipping_charge_basis' => $charge->basis->value,
        'shipping_tax_chain' => (string) json_encode($charge->chain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'shipping_tax_mode' => $charge->mode->value,
        'shipping_tax_parts' => ShippingTaxPart::listText($charge->parts),
        'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
    ];
    $db->insertObject('#__alfa_order_shipments', $row, 'id');

    return (int) $row->id;
};

$orderItemLines = static function (int $orderId, ?array $only = null) use ($oracle, $op): array {
    $lines = [];

    foreach ($oracle->setQuery(
        "SELECT id, sku, quantity, unit_price_tax_excl, unit_price_tax_incl, total_price_tax_excl, total_price_tax_incl, tax_rate
           FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id",
    )->loadObjectList() ?: [] as $row) {
        if ($only !== null && !\in_array((int) $row->id, $only, true)) {
            continue;
        }

        $lines[] = [
            'line_type' => DocumentHelper::LINE_ITEM, 'id_order_item' => (int) $row->id, 'sku' => (string) $row->sku,
            'name' => 'Shipping tax documents line', 'quantity' => (float) $row->quantity,
            'unit_price_tax_excl' => (float) $row->unit_price_tax_excl, 'unit_price_tax_incl' => (float) $row->unit_price_tax_incl,
            'tax_rate' => (float) $row->tax_rate, 'total_tax_excl' => (float) $row->total_price_tax_excl, 'total_tax_incl' => (float) $row->total_price_tax_incl,
        ];
    }

    return $lines;
};
$lineIds = static fn (int $orderId): array => array_map('intval', $oracle->setQuery("SELECT id FROM `{$op}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadColumn() ?: []);

/** A draft issued through the one write path; its id, or the error that refused it. */
$issue = static function (array $draft): array {
    try {
        $document = DocumentIssuer::issue($draft);
        $id = (int) ($document->id ?? 0);

        if ($id > 0) {
        }

        return ['doc' => $id, 'error' => ''];
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => $e->getMessage()];
    }
};

/** A sales invoice of the given item lines with the charges the sales builder adds. */
$invoice = static function (int $orderId, array $items, bool $final) use ($issue, $salesSeries, $tag): array {
    try {
        $lines = array_merge($items, OrderChargeLines::buildLines(orderId: $orderId, docType: DocumentHelper::TYPE_INVOICE, itemLines: $items, picks: null, finalForItems: $final));
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => 'sales builder: ' . $e->getMessage()];
    }

    return $issue(['doc_type' => DocumentHelper::TYPE_INVOICE, 'id_order' => $orderId, 'id_series' => $salesSeries, 'buyer_name' => 'Shipping Tax ' . $tag, 'lines' => $lines]);
};

/** A credit note of an amount of the invoice's shipping, as the order screen's credit posts it (a decimal comma). */
$credit = static function (int $orderId, int $invoiceId, int $parcelId, string $amount) use ($issue, $creditSeries): array {
    try {
        $picks = OrderChargeLines::manualCreditPicks(correctsId: $invoiceId, posted: ['shipping' => [(string) $parcelId], 'fees' => [], 'amounts' => ['shipping' => [$parcelId => $amount]]]);
        $lines = OrderChargeLines::buildLines(orderId: $orderId, docType: DocumentHelper::TYPE_CREDIT_INVOICE, itemLines: [], picks: $picks, finalForItems: false, correctsId: $invoiceId);
    } catch (\Throwable $e) {
        return ['doc' => 0, 'error' => 'credit builder: ' . $e->getMessage()];
    }

    return $issue(['doc_type' => DocumentHelper::TYPE_CREDIT_INVOICE, 'id_order' => $orderId, 'id_series' => $creditSeries, 'id_corrects' => $invoiceId, 'lines' => $lines]
        + DocumentIssuer::frozenBuyer(DocumentHelper::getById($invoiceId)));
};

/** A document's lines of one kind: [rate, net, tax, gross, source, tax name], amounts in minor units. */
$linesOf = static fn (int $documentId, string $type) => array_map(
    static fn (object $row) => [number_format((float) $row->tax_rate, 3, '.', ''), (int) round((float) $row->total_tax_excl * 100), (int) round((float) $row->tax_amount * 100), (int) round((float) $row->total_tax_incl * 100), $row->id_source === null ? null : (int) $row->id_source, (string) $row->tax_name],
    $oracle->setQuery("SELECT tax_rate, total_tax_excl, tax_amount, total_tax_incl, id_source, tax_name FROM `{$op}alfa_document_items` WHERE id_document = {$documentId} AND line_type = " . $oracle->quote($type) . ' ORDER BY id')->loadObjectList() ?: [],
);
/** A document's VAT summary: rate => [base, tax] in minor units. */
$summaryOf = static function (int $documentId) use ($oracle, $op): array {
    $out = [];

    foreach ($oracle->setQuery("SELECT tax_rate, base_tax_excl, tax_amount FROM `{$op}alfa_document_taxes` WHERE id_document = {$documentId} ORDER BY tax_rate")->loadObjectList() ?: [] as $row) {
        $out[number_format((float) $row->tax_rate, 3, '.', '')] = [(int) round((float) $row->base_tax_excl * 100), (int) round((float) $row->tax_amount * 100)];
    }

    return $out;
};
$totalOf = static fn (int $documentId): int => (int) round((float) $oracle->setQuery("SELECT total_tax_incl FROM `{$op}alfa_documents` WHERE id = {$documentId}")->loadResult() * 100);

$mixed = [['6', 1000, 6000], ['24', 5000, 24000]];
$mixedParts = $splitNet(500, $mixed);
$proportional = static fn (int $orderId, string $net): ShippingCharge => ShippingTaxSplit::charge(entered: $m($net), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Proportional, chain: [], goods: $goodsOf($orderId));

// [D1] the full invoice of a mixed order
std_section('[D1] a mixed order\'s invoice');

$orderM = $makeOrder('M', [$bookLine, $lampLine]);
$parcelM = $parcel($orderM, $proportional($orderM, '5.00'), 'Courier ' . $tag);
$invM = $invoice($orderM, $orderItemLines($orderM), true);
$shippingM = $invM['doc'] > 0 ? $linesOf($invM['doc'], DocumentHelper::LINE_SHIPPING) : [];

$check('[D1a] the invoice is issued', $invM['error'], '');
$check('[D1b] its shipping is two lines of the one parcel: 0.83 + 0.05 at 6% and 4.17 + 1.00 at 24%, each naming the rule the items at its rate carry',
    $shippingM,
    [
        ['6.000', $mixedParts[0][2], $mixedParts[0][3], $mixedParts[0][2] + $mixedParts[0][3], $parcelM, $names[0]],
        ['24.000', $mixedParts[1][2], $mixedParts[1][3], $mixedParts[1][2] + $mixedParts[1][3], $parcelM, $names[1]],
    ]);
$check('[D1c] each rate\'s VAT summary carries its part: 6% on 10.83 is 0.65, 24% on 54.17 is 13.00; the invoice totals 78.65',
    [$invM['doc'] > 0 ? $summaryOf($invM['doc']) : [], $invM['doc'] > 0 ? $totalOf($invM['doc']) : 0],
    [['6.000' => [1000 + $mixedParts[0][2], 60 + $mixedParts[0][3]], '24.000' => [5000 + $mixedParts[1][2], 1200 + $mixedParts[1][3]]], 7260 + 605]);

// [D2] a partial invoice
std_section('[D2] partial invoices');

$orderP = $makeOrder('P', [$bookLine, $lampLine]);
$parcelP = $parcel($orderP, $proportional($orderP, '5.00'), 'Courier ' . $tag);
[$bookId, $lampId] = $lineIds($orderP);
$invP1 = $invoice($orderP, $orderItemLines($orderP, [$bookId]), false);
$leftP = OrderChargeLines::remaining(orderId: $orderP)->shipping[0] ?? null;
$invP2 = $invoice($orderP, $orderItemLines($orderP, [$lampId]), true);

$check('[D2a] the first partial (the book) carries the whole shipping, a line per rate, and the parcel has nothing left at either rate',
    [
        $invP1['error'],
        $invP1['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[3]], $linesOf($invP1['doc'], DocumentHelper::LINE_SHIPPING)) : [],
        $leftP === null ? null : [ExactAmount::of((string) $leftP->remaining_incl)->text(), array_map(static fn (object $part): string => ExactAmount::of((string) $part->remaining_incl)->text(), $leftP->parts)],
    ],
    ['', [['6.000', 88], ['24.000', 517]], ['0', ['0', '0']]]);
$check('[D2b] the second partial (the lamp) claims no shipping again; its summary is the lamp\'s alone',
    [$invP2['error'], $invP2['doc'] > 0 ? $linesOf($invP2['doc'], DocumentHelper::LINE_SHIPPING) : null, $invP2['doc'] > 0 ? $summaryOf($invP2['doc']) : null],
    ['', [], ['24.000' => [5000, 1200]]]);

// [D3] the refund: credit notes of the invoiced shipping
std_section('[D3] the refund of the shipping');

$credit1 = $invM['doc'] > 0 ? $credit($orderM, $invM['doc'], $parcelM, '3,00') : ['doc' => 0, 'error' => 'no invoice'];
// 3.00 over what each rate has left (0.88 and 5.17), cumulatively; each part's net by its own net over its gross.
$share = $cumulative(300, [88, 517]);
$net1 = [$half(83 * $share[0], 88), $half(417 * $share[1], 517)];
$check('[D3a] a credit of 3.00 of the shipping gives it back rate by rate: 0.44 at 6% and 2.56 at 24%, each net at its own line\'s ratio',
    [$credit1['error'], $credit1['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[2], $l[3], $l[4]], $linesOf($credit1['doc'], DocumentHelper::LINE_SHIPPING)) : []],
    ['', [['6.000', $net1[0], $share[0] - $net1[0], $share[0], $parcelM], ['24.000', $net1[1], $share[1] - $net1[1], $share[1], $parcelM]]]);

$credit2 = $invM['doc'] > 0 ? $credit($orderM, $invM['doc'], $parcelM, '3,05') : ['doc' => 0, 'error' => 'no invoice'];
$check('[D3b] the credit of the rest takes each rate\'s exact remainder, so the two notes give back the invoice\'s shipping whole, net and tax',
    [$credit2['error'], $credit2['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[3]], $linesOf($credit2['doc'], DocumentHelper::LINE_SHIPPING)) : []],
    ['', [['6.000', 83 - $net1[0], 88 - $share[0]], ['24.000', 417 - $net1[1], 517 - $share[1]]]]);
$check('[D3c] and nothing of it is left to credit',
    $invM['doc'] > 0 ? ExactAmount::of((string) (OrderChargeLines::correctedCharges(correctsId: $invM['doc'])->shipping[0]->remaining_incl ?? '-1'))->text() : null,
    '0');

// [D4] free shipping on a mixed order
std_section('[D4] free shipping');

$orderF = $makeOrder('F', [$bookLine, $lampLine]);
$parcelF = $parcel($orderF, $proportional($orderF, '5.00'), 'Courier ' . $tag);
$freeRow = (object) [
    'id_order' => $orderF, 'id_cart_rule' => 0, 'name' => 'Free shipping ' . $tag, 'code' => 'STDF' . strtoupper($run),
    'value_tax_excl' => '5.00', 'value_tax' => '1.05', 'value_tax_incl' => '6.05', 'discount_class' => 'shipping', 'free_shipping' => 1, 'deleted' => 0,
];
$db->insertObject('#__alfa_order_cart_rule', $freeRow, 'id_order_cart_rule');
$invF = $invoice($orderF, $orderItemLines($orderF), true);

$check('[D4a] the free shipping discount follows the shipping\'s two rates and cancels each part, net and tax',
    [$invF['error'], $invF['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[3]], $linesOf($invF['doc'], DocumentHelper::LINE_ADJUSTMENT)) : []],
    ['', [['6.000', -83, -88], ['24.000', -417, -517]]]);
$check('[D4b] so the VAT summary is the goods\' alone and the invoice totals the goods',
    [$invF['doc'] > 0 ? $summaryOf($invF['doc']) : [], $invF['doc'] > 0 ? $totalOf($invF['doc']) : 0],
    [['6.000' => [1000, 60], '24.000' => [5000, 1200]], 7260]);

// [D5] one rate: Highest, Fixed, Proportional over one rate
std_section('[D5] a charge at one rate');

$orderH = $makeOrder('H', [$bookLine, $lampLine]);
$parcelH = $parcel($orderH, ShippingTaxSplit::charge(entered: $m('5.00'), entry: ShippingPriceEntryMode::TaxExcluded, mode: ShippingTaxMode::Highest, chain: [], goods: $goodsOf($orderH)), 'Courier ' . $tag);
$invH = $invoice($orderH, $orderItemLines($orderH), true);
$orderX = $makeOrder('X', [$bookLine, $lampLine]);
$methodVat = new AppliedTax(id: 0, name: 'Method VAT ' . $tag, rate: 24.0, jurisdiction: 'national');
$parcelX = $parcel($orderX, ShippingTaxSplit::charge(entered: $m('10.00'), entry: ShippingPriceEntryMode::TaxIncluded, mode: ShippingTaxMode::Fixed, chain: [$methodVat], goods: []), 'Courier ' . $tag);
$invX = $invoice($orderX, $orderItemLines($orderX), true);
$orderS = $makeOrder('S', [$lampLine]);
$parcelS = $parcel($orderS, $proportional($orderS, '5.00'), 'Courier ' . $tag);
$invS = $invoice($orderS, $orderItemLines($orderS), true);

$check('[D5a] Highest: one line at 24% naming the lamp\'s rule; Fixed: one line at the method\'s rule, 8.06 + 1.94; Proportional over the lamp alone: one line at 24%',
    [
        [$invH['error'], $invH['doc'] > 0 ? $linesOf($invH['doc'], DocumentHelper::LINE_SHIPPING) : []],
        [$invX['error'], $invX['doc'] > 0 ? $linesOf($invX['doc'], DocumentHelper::LINE_SHIPPING) : []],
        [$invS['error'], $invS['doc'] > 0 ? $linesOf($invS['doc'], DocumentHelper::LINE_SHIPPING) : []],
    ],
    [
        ['', [['24.000', 500, 120, 620, $parcelH, $names[1]]]],
        ['', [['24.000', 806, 194, 1000, $parcelX, 'Method VAT ' . $tag]]],
        ['', [['24.000', 500, 120, 620, $parcelS, $names[1]]]],
    ]);

// [D6] a 0% item
std_section('[D6] a 0% item');

$orderZ = $makeOrder('Z', [$line($exemptItem, '20.00', '20.00', 0.0, ''), $line($lampItem, '40.00', '49.60', 24.0, $names[1])]);
$parcelZ = $parcel($orderZ, $proportional($orderZ, '6.00'), 'Courier ' . $tag);
$invZ = $invoice($orderZ, $orderItemLines($orderZ), true);
$zeroParts = $splitNet(600, [['0', 2000, 0], ['24', 4000, 24000]]);

$check('[D6a] the 0% item\'s part is an untaxed line at 0%, and the 0% summary carries it untaxed',
    [
        $invZ['error'],
        $invZ['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[2]], $linesOf($invZ['doc'], DocumentHelper::LINE_SHIPPING)) : [],
        $invZ['doc'] > 0 ? $summaryOf($invZ['doc']) : [],
    ],
    [
        '',
        [['0.000', $zeroParts[0][2], 0], ['24.000', $zeroParts[1][2], $zeroParts[1][3]]],
        ['0.000' => [2000 + $zeroParts[0][2], 0], '24.000' => [4000 + $zeroParts[1][2], 960 + $zeroParts[1][3]]],
    ]);

// [D7] a discounted item
std_section('[D7] a discounted item');

$orderD = $makeOrder('D', [$bookLine, $line($lampItem, '40.00', '49.60', 24.0, $names[1], '10.00', '12.40')]);
$parcelD = $parcel($orderD, $proportional($orderD, '5.00'), 'Courier ' . $tag);
$invD = $invoice($orderD, $orderItemLines($orderD), true);
$discountParts = $splitNet(500, [['6', 1000, 6000], ['24', 4000, 24000]]);

$check('[D7a] the lamp sold at 40.00 after its discount weighs 40.00: 1.00 + 0.06 at 6% and 4.00 + 0.96 at 24%',
    [$invD['error'], $invD['doc'] > 0 ? array_map(static fn (array $l): array => [$l[0], $l[1], $l[2]], $linesOf($invD['doc'], DocumentHelper::LINE_SHIPPING)) : []],
    ['', [['6.000', $discountParts[0][2], $discountParts[0][3]], ['24.000', $discountParts[1][2], $discountParts[1][3]]]]);

// [D8] the order reconciliation
std_section('[D8] the order reconciliation');

$mismatches = array_values(array_filter(
    (array) (ReconciliationFacts::forOrder(orderId: $orderM)->mismatches ?? []),
    static fn (object $mismatch): bool => (string) ($mismatch->line_type ?? '') === DocumentHelper::LINE_SHIPPING,
));
$check('[D8a] a split parcel\'s lines at their parts\' rates are consistent: no shipping tax rate mismatch', $mismatches, []);

// [D9] the customer's order view and the order e-mail
std_section('[D9] the order view and the e-mail');

$parcelRows = static fn (int $orderId): array => $oracle->setQuery(
    "SELECT shipping_cost_tax_incl, shipping_cost_tax_excl, shipping_tax_rate, shipping_tax_parts FROM `{$op}alfa_order_shipments` WHERE id_order = {$orderId}",
)->loadObjectList() ?: [];
$byRate = static fn (array $rows): array => array_map(static fn (array $row): array => [$row['rate'], $row['net']->getMinorUnits(), $row['tax']->getMinorUnits()], $rows);

$check('[D9a] the shipping per rate the order charges: the parts as frozen; free shipping charges none',
    [$byRate(ShippingTaxBreakdown::charged(parcels: $parcelRows($orderM), charged: $m('6.05'))), $byRate(ShippingTaxBreakdown::charged(parcels: $parcelRows($orderF), charged: $m('0')))],
    [[['6', $mixedParts[0][2], $mixedParts[0][3]], ['24', $mixedParts[1][2], $mixedParts[1][3]]], []]);

$emailRows = (new \ReflectionMethod(EmailService::class, 'shippingTaxParts'))->invoke(null, $orderM, $m('6.05'));
$check('[D9b] the order e-mail prints one row a rate under the shipping, naming the rate, its amount the tax',
    array_map(static fn (object $row): array => [str_contains((string) $row->label, '%'), $row->amount->getMinorUnits()], $emailRows),
    [[true, $mixedParts[0][3]], [true, $mixedParts[1][3]]]);

try {
    $confirmation = OrderConfirmation::read(orderId: $orderM);
    $summaryRows = $confirmation === null ? null : array_values(array_map(
        static fn (SummaryRow $row): int => $row->amount->getMinorUnits(),
        array_filter($confirmation->summary, static fn (SummaryRow $row): bool => $row->type === SummaryRow::SHIPPING_TAX),
    ));
} catch (\Throwable $e) {
    $summaryRows = 'refused: ' . $e->getMessage();
}

$check('[D9c] the customer\'s order view shows the shipping\'s tax at each rate under the shipping row', $summaryRows, [$mixedParts[0][3], $mixedParts[1][3]]);

// [T]
std_section('[T] the shop');
$counted = BackgroundTables::judge(before: $openingCensus, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($openingCensus) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);
$check('[T1] the run\'s status, this process\'s copy of the status tables, changed no row of the run\'s own tables outside it', ProcessSeam::untouched(), []);

echo "\nshipping tax documents: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

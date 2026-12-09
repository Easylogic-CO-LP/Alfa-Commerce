<?php

/**
 * §4A — incremental correction: keep the source document, issue only the difference.
 *
 * The owner's canonical document reconciliation contract, §4A: "Keep the valid
 * source document and issue only the difference… This is the normal/default
 * recommended strategy." §16 for negative drift, §15 for positive, §17 for the
 * semantic drift that must NOT become a money delta, and §7/§19 for the rule
 * that holds all of it together: there is ONE calculator.
 *
 * THE TWELVE PROOFS the owner asked for, in order: [I1] negative quantity drift
 * credits the delta · [I2] positive drift issues an additional ORDINARY sales
 * document · [I3] money-only drift is exact · [I4] charges claim their own
 * independent pools · [I5] a prior corrective is respected · [I6] preview ==
 * issued · [I7] no save/edit auto-issues · [I8] an uncorrectable semantic
 * mismatch returns an explicit reason · [I9] manual and proposed go through the
 * same assembler and issuer · [I10] the order is unchanged after issuing ·
 * [I11] the derived reconciliation moves on its own · [I12] the permission
 * boundary is enforced at the service, not the screen.
 *
 * WHAT MAKES [I1] AND [I2] WORTH ANYTHING is that they assert the DELTA and not
 * merely "a document appeared": a correction that restated the whole order
 * would also produce a document, and would be wrong. The figures are compared
 * in exact minor units.
 *
 * CHARGE DRIFT, the owner's ruling of 2026-09-24: shipping and fee pools drift
 * on their own, with no item quantity changing, and are corrected by the same
 * engine. [I13] shipping-only reduction · [I14] partial charge credit · [I15]
 * a previous partial credit is respected and an over-claim refused · [I16] the
 * one-minor-unit remainder · [I17] fee-only reduction · [I18] charge-only
 * positive drift · [I19] item + charge drift in one draft, each direction ·
 * [I20] preview == issued per line · [I21] the order is untouched · [I22] the
 * derived state clears · [I23] a drift that nets to nothing is refused · [I24]
 * [I24b] drift the named document cannot absorb is named, whether it sits on
 * another document or beyond what this one has left · [I25] the source
 * contract. The review of 2026-09-24 added: [I26] [I26b] [I26c] [I27] a
 * shipping discount is given back only as far as the order no longer
 * applies it, stacked rules clamped rule by rule · [I28] a
 * drift that nets to nothing does not block a positive one · [I29] a
 * zero-priced unit is still credited · [I30] [I30b] a refusal names what it
 * could not absorb, on the screen too.
 *
 * The cross-lane review of 2026-09-24 added: [I31] a credited charge raised
 * again is not re-invoiced (the 4A rule) · [I32] the correction confirmed is
 * the one previewed, or nothing is issued · [I33] a charge whose tax rate
 * changed is semantic drift, refused rather than corrected with money (§17);
 * and it reads the facts after the offset ([I23], [I28]), after a fee credit
 * ([I17], [I19a]) and after a discount given back ([I26b]).
 *
 * FIXTURE TYPES (2026-09-28, 2026-09-29): the arms issue on a sales type and
 * its credit type of this run's own, never on the shop's series, and while
 * the run is on neither type is what the product picks for a shop document
 * [T0].
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
// 2026-10-06 (SUITE-HAZARD-3): every id this run records is printed as it is
// recorded, and its order lines name a product of the run's own
// (tests/harness/OwnProduct.php), never a shop product.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentDraft;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderChargeLines;
use Alfa\Component\Alfa\Administrator\Service\Document\IncrementalCorrection;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderIdentity;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();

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

define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// A SECOND CONNECTION: what another request can see is what is COMMITTED.
$oracle = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);

$pass = 0;
$fail = 0;
$skip = 0;

$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '       got:  ', var_export($got, true), "\n";
    echo '       want: ', var_export($want, true), "\n";
};

$skipped = static function (string $what, string $why) use (&$skip): void {
    $skip++;
    echo "  skip {$what}\n       {$why}\n";
};

$codeOf = static fn (string $path): string => SourceFile::code($path);

// Minor units of the order currency, at ITS scale: the fixture orders are
// placed in the default currency, and a scale-2 assumption would misread any
// other.
$unit  = 10 ** Currency::getDefault()->getDecimalPlaces();
$minor = static fn ($v): int => (int) round((float) $v * $unit);

echo "§4A incremental correction — issue only the difference\n", str_repeat('=', 74), "\n\n";

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$state = ['orders' => [], 'userinfo' => [], 'documents' => [], 'series' => [], 'types' => []];
// [CA-i3]'s own numbering series (unit B fix pass F7), then the default series
// of the two fixture types every other arm issues on (2026-09-28, HYGIENE).
$seriesCodes = ['ICI' . strtoupper($run), 'ICN' . strtoupper($run), 'ICS' . strtoupper($run), 'ICC' . strtoupper($run)];
$torn = false;
// When the run began: an issued document owes the shop's reconciliation check a delayed run that no id of the run
// names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$sweep = static function () use ($db, $p, &$state, &$torn, $seriesCodes, $since): void {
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

    // Every document of a fixture order, captured or not: an arm that failed
    // between issue() and recording the id must not leave its document behind.
    $documents = array_map('intval', $state['documents']);

    foreach ($state['orders'] as $orderId) {
        foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order = " . (int) $orderId)->loadColumn() ?: [] as $documentId) {
            $documents[] = (int) $documentId;
        }
    }

    foreach (array_unique($documents) as $documentId) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id = " . (int) $documentId)->execute());
        // The stock-effect obligation issue() writes beside the document.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id = " . (int) $documentId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document = " . (int) $documentId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $documentId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id = " . (int) $documentId)->execute());
    }

    foreach ($state['orders'] as $orderId) {
        // alfa_order_contributions is outside the gate's census: [T1] counts it.
        foreach ([
            'alfa_order_activity_log', 'alfa_order_items', 'alfa_order_downloads', 'alfa_order_item_fields',
            'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_contributions', 'alfa_order_cart_rule',
        ] as $table) {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = " . (int) $orderId)->execute());
        }

        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . (int) $orderId)->execute());
        // The work the order's changes owed after their commit goes with the order.
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . (int) $orderId)->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . (int) $orderId)->execute());
    }

    foreach ($state['userinfo'] as $infoId) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id = " . (int) $infoId)->execute());
    }

    foreach ($state['series'] as $seriesId) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id = " . (int) $seriesId)->execute());
    }

    // The codes carry this run's random suffix: this reaches a series whose id
    // was never captured. Asked first (2026-10-02, HYGIENE-2 H9): a sweep
    // entered before the run made anything issues no statement at all.
    $byCode = "FROM `{$p}alfa_document_series` WHERE code IN ("
        . implode(',', array_map(static fn (string $code): string => $db->quote($code), $seriesCodes)) . ')';

    if ((int) $db->setQuery('SELECT COUNT(*) ' . $byCode)->loadResult() > 0) {
        $guarded(static fn () => $db->setQuery('DELETE ' . $byCode)->execute());
    }

    foreach ($state['types'] as $alias) {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE alias = " . $db->quote($alias))->execute());
    }

    // Last, after every write above: the delayed runs of the shop's checks the run's writes owed and that have not
    // started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($sweep);

try {
    // ══ FIXTURE TYPES FIRST: DocumentHelper caches the registry on first read ══
    // 2026-09-28 (HYGIENE, recon/series-gap): a proposal issues on its type's
    // DEFAULT series, so on core.invoice/core.credit_invoice every issued
    // correction drew a number from the shop's own series and the sweep then
    // deleted the document. The arms now issue on a sales type and its credit
    // type of this run's own, each shaped as the core type it stands in for
    // and numbered by a default series of its own; every expected doc_type
    // names the fixture type where it named the core one. [CA-i3] keeps the
    // core types on its own non-default series: it only proposes.
    // 2026-09-29 (HYGIENE fix pass): the product walks the registry in order
    // and takes the first type that fits: the credit type of a correction,
    // the sales type of a positive delta. At ordering 0 these two types came
    // first, so a shop correction made while the run was on was issued on
    // this run's type and series, and the sweep then removed both. They are
    // registered after every type the shop has, and [T0] proves it while the
    // run is on.
    $shopTypes = [];

    foreach ($oracle->setQuery("SELECT alias, quantity_pool FROM `{$p}alfa_document_types` ORDER BY ordering ASC, id ASC")->loadAssocList() ?: [] as $shopType) {
        $shopTypes[(string) $shopType['alias']] = (string) $shopType['quantity_pool'];
    }

    $afterShopTypes = 1 + (int) $oracle->setQuery("SELECT MAX(ordering) FROM `{$p}alfa_document_types`")->loadResult();
    $fxSales = 'inccorr.sales.' . $run;
    $fxCredit = $fxSales . '.credit';

    foreach ([
        $fxSales  => [DocumentHelper::FAMILY_SALES, DocumentHelper::POOL_SALES, 'optional', 'no', DocumentHelper::STOCK_EFFECT_NONE],
        $fxCredit => [DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_CREDIT, 'none', 'required', DocumentHelper::STOCK_EFFECT_RESTORE],
    ] as $alias => [$family, $pool, $movement, $original, $effect]) {
        (new \Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry())->register(
            definition: [
                'alias'             => $alias,
                'family'            => $family,
                'quantity_pool'     => $pool,
                'shows_prices'      => 1,
                'movement_mode'     => $movement,
                'requires_original' => $original,
                // 2026-10-05 (DOC-CORRECTS): a credit type states the sales
                // types it corrects (owner ruling w27 A); the run's credit
                // type corrects the run's sales type, registered before it.
                'corrects'          => $family === DocumentHelper::FAMILY_CREDIT ? [$fxSales] : [],
                'stock_effect'      => $effect,
                'ordering'          => $afterShopTypes,
            ],
            provider: 'alfa-tests.incrementalcorrection',
            providerVersion: '1.0.0',
        );
        $state['types'][] = FixtureIds::id('alfa_document_types', $alias);
    }

    if (!DocumentHelper::isIssuerEnabled()) {
        $skipped('[I0] the whole suite', 'documents_issuer is not com_alfa on this site');
        echo "\nincremental correction: {$pass} passed, {$fail} failed, {$skip} skipped\n";

        exit(0);
    }

    $superId = OwnShop::superUser($db, 'incremental-correction');
    // 2026-10-06 (SUITE-HAZARD-3, the owner's rule on test stock): the order
    // lines name a product of this run's own, an unpublished copy of the shop's
    // first product that manages no stock (tests/harness/OwnProduct.php): no
    // storefront lists it and no line of the run reaches a shop product.
    $shopItem = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items` ORDER BY id ASC LIMIT 1")->loadResult();
    $itemId = $shopItem > 0 ? OwnProduct::copyOf($db, $shopItem, 'ICOR' . strtoupper($run), columns: ['state' => 0]) : 0;
    // The orders stand in a quiet status of the run's own (tests/harness/OwnStatuses.php), in this process's copies of
    // the status tables, never in one of the shop's.
    $quietStatus = OwnStatuses::make($db, 'incremental-correction quiet');
    // The fixture types' own default series, the only series of each.
    $salesSeries = $creditSeries = 0;

    foreach ([$fxSales => $seriesCodes[2], $fxCredit => $seriesCodes[3]] as $typeFx => $codeFx) {
        $rowFx = (object) [
            'doc_type' => $typeFx, 'code' => $codeFx, 'title' => 'incremental correction fixture ' . $run,
            'prefix' => $codeFx . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
            'current_year' => null, 'seller_name' => 'Incremental Correction Fixture Seller', 'is_default' => 1,
            'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_document_series', $rowFx, 'id');
        $state['series'][] = FixtureIds::id('alfa_document_series', (int) $rowFx->id);
        $typeFx === $fxSales ? $salesSeries = (int) $rowFx->id : $creditSeries = (int) $rowFx->id;
    }

    if ($superId <= 0 || $itemId <= 0 || $quietStatus <= 0 || $salesSeries <= 0 || $creditSeries <= 0) {
        $skipped('[I0] the whole suite', 'this install lacks a Super User, an item or a status, or this run\'s fixture series could not be made');
        echo "\nincremental correction: {$pass} passed, {$fail} failed, {$skip} skipped\n";

        exit(0);
    }

    $check('[I0b] the order lines name a product of this run\'s own: an unpublished copy that manages no stock, never a shop product',
        $itemId > 0 ? $db->setQuery("SELECT LEFT(sku, 5) AS mark, state, manage_stock FROM `{$p}alfa_items` WHERE id = {$itemId}")->loadAssoc() : null,
        ['mark' => 'OWNP-', 'state' => 0, 'manage_stock' => 0]);

    // 2026-09-29 (HYGIENE fix pass): while this run is on, neither of its
    // types may be what the product picks for a shop document. The walk that
    // takes the first type that fits meets every shop type before one of this
    // run's, and no alias of the run carries the name of a shop type.
    $position = array_flip(array_keys(DocumentHelper::typeRows()));
    $runTypes = $state['types'];

    $check('[T0] ★ while this run is on, the product still picks a shop type for a shop document: every type the run registers sorts after every type the shop has, the first credit and sales types are the shop\'s, and no alias of the run carries the name of a shop type',
        [
            'non_vacuous' => [\count($runTypes), \in_array(DocumentHelper::POOL_CREDIT, $shopTypes, true), \in_array(DocumentHelper::POOL_SALES, $shopTypes, true)],
            'after_shop'  => min(PHP_INT_MAX, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, $runTypes))
                > max(-1, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, array_keys($shopTypes))),
            'first'       => [\in_array(DocumentHelper::creditTypes()[0] ?? '', $runTypes, true), \in_array(DocumentHelper::salesTypes()[0] ?? '', $runTypes, true)],
            'named'       => array_values(array_filter($runTypes, static fn (string $alias): bool => array_filter(
                array_keys($shopTypes),
                static fn (string $shop): bool => str_contains($alias, str_replace('core.', '', $shop)),
            ) !== [])),
        ],
        ['non_vacuous' => [2, true, true], 'after_shop' => true, 'first' => [false, false], 'named' => []]);

    $super = $container->get(UserFactoryInterface::class)->loadUserById($superId);
    $app->loadIdentity($super);
    $language = DocumentHelper::defaultLanguageTag();

    /** A disposable order with one line at the given quantity. */
    $makeOrder = static function (string $arm, float $qty, float $excl, float $incl, float $rate)
    use ($db, $itemId, $quietStatus, $run, &$state): array {
        $address = (object) [
            'id_user' => 0,
            'name'    => "Incremental {$arm} {$run}",
            'email'   => 'incremental.' . strtolower($arm) . '.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);

        $created = OrderCreator::create(draft: [
            'id_user'             => 0,
            'customer_name'       => (string) $address->name,
            'customer_email'      => (string) $address->email,
            'customer_is_guest'   => 1,
            'id_order_status'     => $quietStatus,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice'  => (int) $address->id,
            'source'              => 'admin',
            'created_by'          => 0,
            'actor_name'          => 'Incremental correction suite',
            'deduct_stock'        => false,
            'lines'               => [[
                'id_item'              => $itemId,
                'quantity'             => $qty,
                'name'                 => json_encode(['en_gb' => "Incremental {$arm}"], JSON_UNESCAPED_UNICODE),
                'sku'                  => 'ICR-' . strtoupper($arm) . '-' . $run,
                'unit_price_tax_excl'  => $excl,
                'unit_price_tax_incl'  => $incl,
                'total_price_tax_excl' => $excl * $qty,
                'total_price_tax_incl' => $incl * $qty,
                'tax_rate'             => $rate,
            ]],
        ]);

        $state['orders'][] = FixtureIds::id('alfa_orders', (int) $created->orderId);

        return [(int) $created->orderId, (int) ($created->lineIds[0] ?? 0)];
    };

    /** Invoice the whole order. */
    $invoiceAll = static function (int $orderId, int $lineId, float $qty)
    use ($fxSales, $salesSeries, $language, &$state): object {
        $document = DocumentIssuer::issue([
            'doc_type'  => $fxSales,
            'id_order'  => $orderId,
            'id_series' => $salesSeries,
            'language'  => $language,
            'lines'     => OrderItemLines::buildSalesLines(
                orderId: $orderId, docType: $fxSales,
                picks: [$lineId => ['selected' => 1, 'quantity' => $qty]], language: $language,
            ),
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    /** Edit the order line's quantity, as an ordinary order save would. */
    $setQuantity = static function (int $lineId, float $qty, float $excl, float $incl) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items`
                SET quantity = {$qty},
                    total_price_tax_excl = " . ($excl * $qty) . ",
                    total_price_tax_incl = " . ($incl * $qty) . "
              WHERE id = " . (int) $lineId
        )->execute();
    };

    // ══ [I1] NEGATIVE QUANTITY DRIFT → the delta, not the invoice ═══════════
    [$orderN, $lineN] = $makeOrder('neg', 4, 10.00, 12.40, 24.0);
    $invoiceN = $invoiceAll($orderN, $lineN, 4);

    $check('[I0] non-vacuous: four units invoiced in full, nothing credited, no drift yet',
        [
            'invoice_incl' => $minor((float) $invoiceN->total_tax_incl),
            'drift'        => IncrementalCorrection::propose($orderN, (int) $invoiceN->id, $super)->reason,
        ],
        ['invoice_incl' => 4960, 'drift' => IncrementalCorrection::REASON_NO_DRIFT]);

    $setQuantity($lineN, 3, 10.00, 12.40);
    $factsBeforeN = ReconciliationFacts::forOrder($orderN);
    $negative = IncrementalCorrection::propose($orderN, (int) $invoiceN->id, $super);

    $check('[I1] negative quantity drift proposes a CREDIT for exactly the one-unit difference — not for the invoice',
        [
            'direction' => $negative->direction,
            'available' => $negative->available,
            'doc_type'  => $negative->draft['doc_type'] ?? '',
            'corrects'  => $negative->draft['id_corrects'] ?? 0,
            'incl'      => $minor((float) $negative->preview->totals->incl),
        ],
        [
            'direction' => IncrementalCorrection::DIRECTION_NEGATIVE,
            'available' => true,
            'doc_type'  => $fxCredit,
            'corrects'  => (int) $invoiceN->id,
            'incl'      => 1240,
        ]);

    // ══ [I6] PREVIEW == ISSUED ═════════════════════════════════════════════
    $previewIncl = $minor((float) $negative->preview->totals->incl);
    $previewLines = \count($negative->preview->lines);
    $creditDoc = DocumentIssuer::issue($negative->draft, true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $creditDoc->id);

    $check('[I6] the issued correction is, to the minor unit, the document that was previewed',
        [
            'incl'  => $minor((float) $creditDoc->total_tax_incl),
            'lines' => (int) $db->setQuery(
                "SELECT COUNT(*) FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $creditDoc->id
            )->loadResult(),
        ],
        ['incl' => $previewIncl, 'lines' => $previewLines]);

    // ══ [I10] THE ORDER IS UNCHANGED ═══════════════════════════════════════
    // Compared as numbers: the column types differ between drivers and this
    // arm is about the VALUES being untouched, not about their presentation.
    $orderLineNow = $db->setQuery(
        "SELECT quantity, total_price_tax_excl, total_price_tax_incl FROM `{$p}alfa_order_items` WHERE id = " . (int) $lineN
    )->loadAssoc();

    $check('[I10] issuing the correction changed no order state — §10: documents record document truth, orders record business truth',
        [
            'quantity' => (float) $orderLineNow['quantity'],
            'excl'     => $minor((float) $orderLineNow['total_price_tax_excl']),
            'incl'     => $minor((float) $orderLineNow['total_price_tax_incl']),
        ],
        ['quantity' => 3.0, 'excl' => 3000, 'incl' => 3720]);

    // ══ [I11] THE DERIVED RECONCILIATION MOVES ON ITS OWN ══════════════════
    $check('[I11] the drift is gone because the facts are DERIVED — no proposal had to be marked complete',
        IncrementalCorrection::propose($orderN, (int) $invoiceN->id, $super)->reason,
        IncrementalCorrection::REASON_NO_DRIFT);

    // The reconciliation facts are the other reader of the same drift: the
    // panel, the list's attention badge and its filter all ask them. §8 wants
    // them reconciled by the credit alone, for goods as for charges.
    $factsAfterN = ReconciliationFacts::forOrder($orderN);
    $itemsView = static fn (object $facts): array => [
        'needs'     => $facts->needs_reconciliation,
        'state'     => $facts->coverage->sales->pools->items->state,
        'remaining' => $minor((float) $facts->coverage->sales->pools->items->remaining),
    ];

    $check('[I11b] ★ the facts clear on their own too: the edit reads OVER by the one unit, and after the credit the items pool is FULL and the order no longer needs reconciliation',
        ['before' => $itemsView($factsBeforeN), 'after' => $itemsView($factsAfterN)],
        [
            'before' => ['needs' => true, 'state' => ReconciliationFacts::STATE_OVER, 'remaining' => -1240],
            'after'  => ['needs' => false, 'state' => ReconciliationFacts::STATE_FULL, 'remaining' => 0],
        ]);

    // ══ [I5] A PRIOR CORRECTIVE IS RESPECTED ═══════════════════════════════
    $setQuantity($lineN, 2, 10.00, 12.40);
    $second = IncrementalCorrection::propose($orderN, (int) $invoiceN->id, $super);

    $check('[I5] a further edit proposes only the NEW difference: the credit already issued is counted, not re-credited',
        [
            'available' => $second->available,
            'incl'      => $minor((float) $second->preview->totals->incl),
        ],
        ['available' => true, 'incl' => 1240]);

    // ══ [I2] POSITIVE DRIFT → an additional ORDINARY sales document ════════
    [$orderP, $lineP] = $makeOrder('pos', 2, 10.00, 12.40, 24.0);
    $invoiceP = $invoiceAll($orderP, $lineP, 2);
    $setQuantity($lineP, 5, 10.00, 12.40);
    $positive = IncrementalCorrection::propose($orderP, 0, $super);

    $check('[I2] positive drift proposes ANOTHER ORDINARY SALES DOCUMENT for the three undocumented units only — no new core type, and id_corrects untouched',
        [
            'direction'   => $positive->direction,
            'available'   => $positive->available,
            'doc_type'    => $positive->draft['doc_type'] ?? '',
            'is_sales'    => \in_array($positive->draft['doc_type'] ?? '', DocumentHelper::salesTypes(), true),
            'no_corrects' => !\array_key_exists('id_corrects', $positive->draft ?? []),
            'incl'        => $minor((float) $positive->preview->totals->incl),
        ],
        [
            'direction'   => IncrementalCorrection::DIRECTION_POSITIVE,
            'available'   => true,
            'doc_type'    => $fxSales,
            'is_sales'    => true,
            'no_corrects' => true,
            'incl'        => 3720,
        ]);

    // ══ [I3] MONEY-ONLY DRIFT, at a second VAT rate ════════════════════════
    [$orderM, $lineM] = $makeOrder('money', 3, 7.00, 7.91, 13.0);
    $invoiceM = $invoiceAll($orderM, $lineM, 3);
    $setQuantity($lineM, 1, 7.00, 7.91);
    $moneyDrift = IncrementalCorrection::propose($orderM, (int) $invoiceM->id, $super);

    $check('[I3] the money is exact at a different VAT rate too: two units of 7,91 credited, tax and net following the source',
        [
            'incl' => $minor((float) $moneyDrift->preview->totals->incl),
            'excl' => $minor((float) $moneyDrift->preview->totals->excl),
            'tax'  => $minor((float) $moneyDrift->preview->totals->tax),
        ],
        ['incl' => 1582, 'excl' => 1400, 'tax' => 182]);

    // ══ [I8] SEMANTIC MISMATCH IS NOT TURNED INTO MONEY ════════════════════
    // The ORDER's tax rate is moved underneath its issued document, which is
    // the defect ReconciliationFacts names and no signed amount expresses.
    [$orderS, $lineS] = $makeOrder('sem', 2, 10.00, 12.40, 24.0);
    $invoiceS = $invoiceAll($orderS, $lineS, 2);
    $db->setQuery("UPDATE `{$p}alfa_order_items` SET tax_rate = 13.000 WHERE id = " . (int) $lineS)->execute();
    $semantic = IncrementalCorrection::propose($orderS, (int) $invoiceS->id, $super);

    $check('[I8] a semantic mismatch returns an explicit reason and NO draft — §17 forbids manufacturing an arithmetic delta for it',
        [
            'available' => $semantic->available,
            'reason'    => $semantic->reason,
            'detail'    => $semantic->detail,
            'draft'     => $semantic->draft,
            'facts_say' => \count(ReconciliationFacts::forOrder($orderS)->mismatches) > 0,
        ],
        [
            'available' => false,
            'reason'    => IncrementalCorrection::REASON_SEMANTIC_MISMATCH,
            'detail'    => ReconciliationFacts::MISMATCH_TAX_RATE,
            'draft'     => null,
            'facts_say' => true,
        ]);

    // ══ [I12] THE PERMISSION BOUNDARY IS AT THE SERVICE ════════════════════
    $guest = IncrementalCorrection::propose($orderP, 0, new User(0));

    $check('[I12] an operator without the issuance pair is refused BY THE SERVICE, with the capability named — not merely denied a button',
        [
            'available' => $guest->available,
            'reason'    => $guest->reason,
            'detail'    => $guest->detail,
            'draft'     => $guest->draft,
        ],
        [
            'available' => false,
            'reason'    => \Alfa\Component\Alfa\Administrator\Service\Document\CorrectionStrategies::REASON_NO_PERMISSION,
            'detail'    => 'orders.edit + documents.create',
            'draft'     => null,
        ]);

    // ══ [I4] CHARGES CLAIM THEIR OWN INDEPENDENT POOLS ═════════════════════
    $check('[I4] the proposal claims charges through the shared assembler, which asks the charge pools — never a figure of its own',
        [
            'uses_assembler' => str_contains(
                $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/IncrementalCorrection.php'),
                'DocumentDraft::lines(',
            ),
            // The charge drift it proposes from is measured against the charge pools by
            // OrderChargeLines::chargeDrift(), which reads OrderChargeLines::remaining().
            'asks_pools'     => str_contains(
                $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/IncrementalCorrection.php'),
                'OrderChargeLines::chargeDrift(',
            ),
            'credit_pools'   => str_contains(
                $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/IncrementalCorrection.php'),
                'OrderChargeLines::correctedChargesFor(',
            ),
        ],
        ['uses_assembler' => true, 'asks_pools' => true, 'credit_pools' => true]);

    // ══ [I4b] AN UNCHANGED CHARGE IS NOT CREDITED ══════════════════════════
    // The defect this pins: a credit used to claim every corrected charge with
    // headroom left, so an item-only edit also credited the invoice's whole
    // shipping — shipping the order still carries, unchanged. Measured before
    // the fix at 18,60 for a one-unit edit (12,40 + 6,20).
    $withShipping = static function (string $arm) use ($makeOrder, $db, $p): array {
        [$orderId, $lineId] = $makeOrder($arm, 4, 10.00, 12.40, 24.0);
        $parcel = (object) [
            'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => 'Courier',
            'shipment_method_type' => '',
            'id_currency' => (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult(),
            'shipping_cost_tax_excl' => 5.00, 'shipping_cost_tax_incl' => 6.20,
            // 2026-10-09 (SHIPPING-VAT, owner ruling pass2::MONEY-11): a taxed parcel states the VAT rate it was taxed at;
            // the rate is the one this pair always meant (read back from it before rates were frozen), so every figure is unchanged.
            'shipping_tax_rate' => 24.0,
            'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
        ];
        $db->insertObject('#__alfa_order_shipments', $parcel, 'id');

        return [$orderId, $lineId, (int) $parcel->id];
    };

    /** Invoice the whole order, its shipping included. */
    $invoiceWithShipping = static function (int $orderId, int $lineId, int $shipmentId)
    use ($fxSales, $salesSeries, $language, &$state): object {
        $document = DocumentIssuer::issue([
            'doc_type'  => $fxSales,
            'id_order'  => $orderId,
            'id_series' => $salesSeries,
            'language'  => $language,
            'lines'     => DocumentDraft::lines(
                orderId:     $orderId,
                docType:     $fxSales,
                picks:       [$lineId => ['selected' => 1, 'quantity' => 4]],
                chargePicks: ['shipping' => [$shipmentId], 'fees' => [], 'rules' => []],
                correctsId:  0,
                language:    $language,
            ),
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    /** The proposal's lines, as {line_type => incl in minor units}. */
    $byType = static function (object $proposal) use ($minor): array {
        $out = [];

        foreach ($proposal->preview->lines ?? [] as $line) {
            $out[(string) $line->line_type] = ($out[(string) $line->line_type] ?? 0) + $minor((float) $line->total_tax_incl);
        }

        ksort($out);

        return $out;
    };

    [$orderK, $lineK, $shipK] = $withShipping('keep');
    $invoiceK = $invoiceWithShipping($orderK, $lineK, $shipK);
    $setQuantity($lineK, 3, 10.00, 12.40);
    $keep = IncrementalCorrection::propose($orderK, (int) $invoiceK->id, $super);

    $check('[I4b] ★ an item-only edit credits the one unit and NOT the shipping the order still carries unchanged',
        [
            'invoice_incl' => $minor((float) $invoiceK->total_tax_incl),
            'credit'       => $byType($keep),
            'total'        => $minor((float) $keep->preview->totals->incl),
        ],
        [
            'invoice_incl' => 5580,
            'credit'       => [DocumentHelper::LINE_ITEM => 1240],
            'total'        => 1240,
        ]);

    // ══ [I4c] A CHARGE THE ORDER NO LONGER CARRIES IS CREDITED IN FULL ═════
    [$orderG, $lineG, $shipG] = $withShipping('gone');
    $invoiceG = $invoiceWithShipping($orderG, $lineG, $shipG);
    $setQuantity($lineG, 3, 10.00, 12.40);
    $db->setQuery("DELETE FROM `{$p}alfa_order_shipments` WHERE id = " . (int) $shipG)->execute();
    $gone = IncrementalCorrection::propose($orderG, (int) $invoiceG->id, $super);

    $check('[I4c] the same edit with the shipping REMOVED from the order credits the unit AND the whole shipping — that is the drift',
        ['credit' => $byType($gone), 'total' => $minor((float) $gone->preview->totals->incl)],
        ['credit' => [DocumentHelper::LINE_ITEM => 1240, DocumentHelper::LINE_SHIPPING => 620], 'total' => 1860]);

    // ══ [I4d] A PARTIAL CHARGE CHANGE IS CREDITED EXACTLY ══════════════════
    [$orderH, $lineH, $shipH] = $withShipping('half');
    $invoiceH = $invoiceWithShipping($orderH, $lineH, $shipH);
    $setQuantity($lineH, 3, 10.00, 12.40);
    $db->setQuery(
        "UPDATE `{$p}alfa_order_shipments` SET shipping_cost_tax_excl = 2.50, shipping_cost_tax_incl = 3.10 WHERE id = " . (int) $shipH
    )->execute();
    $half = IncrementalCorrection::propose($orderH, (int) $invoiceH->id, $super);

    // Flipped 2026-09-24 by the owner's charge-drift ruling. This arm used to
    // pin an item-only credit with the shipping merely NAMED as unexpressed,
    // because a charge pick could only claim a whole balance. Charge picks now
    // carry an amount, so the reduction is credited exactly beside the unit.
    $check('[I4d] ★ a shipping REDUCED but still carried is credited by exactly the reduction beside the unit — and nothing is left unabsorbed',
        [
            'credit'     => $byType($half),
            'total'      => $minor($half->preview->totals->incl ?? 0),
            'unabsorbed' => $half->unabsorbed_charges ?? null,
        ],
        [
            'credit'     => [DocumentHelper::LINE_ITEM => 1240, DocumentHelper::LINE_SHIPPING => 310],
            'total'      => 1550,
            'unabsorbed' => [],
        ]);

    // ══ [I9] ONE CALCULATOR, TWO ENTRANCES ═════════════════════════════════
    $controller = $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/OrderController.php');
    $proposer   = $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/IncrementalCorrection.php');
    // The manual entrance: the order screen's Issue task hands the form's post to OrderDocumentIssue::issue(),
    // the service the REST API's document issue runs too, which assembles the sales draft and issues it.
    $manual     = $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/OrderDocumentIssue.php');

    $check('[I9] manual and proposed correction converge: both assemble through DocumentDraft and issue through DocumentIssuer, and the proposer owns no arithmetic',
        [
            'manual_entrance'    => str_contains($controller, 'OrderDocumentIssue::issue('),
            'manual_assembles'   => str_contains($manual, 'DocumentDraft::lines('),
            'proposed_assembles' => str_contains($proposer, 'DocumentDraft::lines('),
            'proposed_previews'  => str_contains($proposer, 'DocumentIssuer::preview('),
            'one_issuer'         => str_contains($manual, 'DocumentIssuer::issue('),
            // The proposer must not build a line or a total itself.
            'no_own_builder'     => !str_contains($proposer, 'OrderItemLines::build'),
            'no_own_money'       => !preg_match('/Money::of\(|->add\(|->subtract\(/', $proposer),
        ],
        [
            'manual_entrance' => true, 'manual_assembles' => true, 'proposed_assembles' => true, 'proposed_previews' => true,
            'one_issuer' => true, 'no_own_builder' => true, 'no_own_money' => true,
        ]);

    // ══ [I7] A SAVE NEVER ISSUES ═══════════════════════════════════════════
    // Measured, not read: the fixture orders above were edited three times by
    // the very statement an order save runs, and no document appeared.
    [$orderQ, $lineQ] = $makeOrder('quiet', 3, 10.00, 12.40, 24.0);
    $invoiceQ = $invoiceAll($orderQ, $lineQ, 3);
    $beforeSaves = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents`")->loadResult();
    $setQuantity($lineQ, 1, 10.00, 12.40);
    $setQuantity($lineQ, 2, 10.00, 12.40);
    $setQuantity($lineQ, 3, 10.00, 12.40);

    $check('[I7] three order edits issued nothing, and the drift they left collapsed to the FINAL state — §1 and §2',
        [
            'documents_after' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_documents`")->loadResult(),
            'final_drift'     => IncrementalCorrection::propose($orderQ, (int) $invoiceQ->id, $super)->reason,
        ],
        ['documents_after' => $beforeSaves, 'final_drift' => IncrementalCorrection::REASON_NO_DRIFT]);

    // Re-authored 2026-09-24 (review money#4): the task used to re-propose and
    // issue whatever the order held at click time. It now issues through
    // IncrementalCorrection::issue(), which re-derives the proposal and issues
    // it only when its fingerprint is the one the operator previewed ([I32]).
    // Green once the controller that calls it is deployed.
    $check('[I7b] and the controller task that DOES issue is an explicit operator action that re-derives the proposal and issues it only when it is the one previewed, rather than trusting a posted draft',
        [
            'task_exists'      => str_contains($controller, 'public function issueCorrection()'),
            'checks_token'     => (bool) preg_match('/public function issueCorrection\(\).{0,400}\$this->checkToken\(\);/s', $controller),
            'issues_previewed' => (bool) preg_match('/public function issueCorrection\(\).{0,3000}IncrementalCorrection::issue\(/s', $controller),
            'gated'            => (bool) preg_match('/public function issueCorrection\(\).{0,1200}assertCanIssueDocument\(\);/s', $controller),
        ],
        ['task_exists' => true, 'checks_token' => true, 'issues_previewed' => true, 'gated' => true]);

    // ══ CHARGE DRIFT — the owner's ruling of 2026-09-24 ════════════════════
    // Shipping and fee pools drift on their own, with no item quantity moving.
    // Every order below is four units of 10,00/12,40 at 24% unless an arm says
    // otherwise, and every charge edit is the raw statement an order save runs.

    /** A fee row on the order, as checkout freezes one. */
    $addFee = static function (int $orderId, array $fee) use ($db, $run): int {
        $row = (object) [
            'id_order' => $orderId, 'code' => 'icr_fee_' . $run, 'source' => 'tests.incremental_correction',
            'name' => json_encode(['en_gb' => 'Handling fee'], JSON_UNESCAPED_UNICODE),
            'amount_tax_excl' => $fee['excl'], 'tax_rate' => $fee['rate'], 'tax_amount' => $fee['tax'],
            'amount_tax_incl' => $fee['incl'], 'sort_order' => 0, 'created' => gmdate('Y-m-d H:i:s'),
        ];
        $db->insertObject('#__alfa_order_contributions', $row, 'id');

        return (int) $row->id;
    };

    /** A shipping-class discount row on the order. */
    $addShippingRule = static function (int $orderId, array $rule) use ($db, $run): int {
        $row = (object) [
            'id_order' => $orderId, 'id_cart_rule' => 0, 'name' => 'ICR-SHIP-' . $run, 'code' => 'ICR-SHIP-' . $run,
            'value_tax_excl' => $rule['excl'], 'value_tax' => $rule['tax'], 'value_tax_incl' => $rule['incl'],
            'discount_class' => 'shipping', 'free_shipping' => 0, 'deleted' => 0,
        ];
        $db->insertObject('#__alfa_order_cart_rule', $row, 'id_order_cart_rule');

        return (int) $row->id_order_cart_rule;
    };

    /** A disposable order with an optional parcel and an optional fee. */
    $withCharges = static function (string $arm, float $qty, ?array $ship, ?array $fee)
    use ($makeOrder, $addFee, $db, $p): array {
        [$orderId, $lineId] = $makeOrder($arm, $qty, 10.00, 12.40, 24.0);
        $shipId = 0;

        if ($ship !== null) {
            $parcel = (object) [
                'id_order' => $orderId, 'id_shipment_method' => 0, 'shipment_method_name' => 'Courier',
                'shipment_method_type' => '',
                'id_currency' => (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult(),
                'shipping_cost_tax_excl' => $ship['excl'], 'shipping_cost_tax_incl' => $ship['incl'],
                // 2026-10-09 (SHIPPING-VAT, owner ruling pass2::MONEY-11): a taxed parcel states the VAT rate it was taxed at;
                // the rate is the one this pair always meant (read back from it before rates were frozen), so every figure is unchanged.
                'shipping_tax_rate' => (float) $ship['excl'] > 0 && (float) $ship['incl'] > (float) $ship['excl'] ? round(((float) $ship['incl'] / (float) $ship['excl'] - 1) * 100, 3) : 0.0,
                'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
            ];
            $db->insertObject('#__alfa_order_shipments', $parcel, 'id');
            $shipId = (int) $parcel->id;
        }

        return [$orderId, $lineId, $shipId, $fee === null ? 0 : $addFee($orderId, $fee)];
    };

    /**
     * Invoice through the shared assembler, with the charges picked.
     *
     * $vat sets VAT-identity columns on every line of a type, as a
     * transmission plugin does before issue: [line_type => [column => value]].
     */
    $invoiceWith = static function (int $orderId, array $picks, array $chargePicks, array $vat = [])
    use ($fxSales, $salesSeries, $language, &$state): object {
        $lines = DocumentDraft::lines(
            orderId:     $orderId,
            docType:     $fxSales,
            picks:       $picks,
            chargePicks: $chargePicks + ['shipping' => [], 'fees' => [], 'rules' => []],
            correctsId:  0,
            language:    $language,
        );

        foreach ($lines as $i => $line) {
            $lines[$i] = ($vat[$line['line_type'] ?? ''] ?? []) + $line;
        }

        $document = DocumentIssuer::issue([
            'doc_type'  => $fxSales,
            'id_order'  => $orderId,
            'id_series' => $salesSeries,
            'language'  => $language,
            'lines'     => $lines,
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    /**
     * Edit a parcel's cost, as an order save would: at the rate it was charged at, unless the edit names another.
     *
     * Re-authored 2026-10-09 (SHIPPING-VAT fix pass, review F3(c)): reconciliation compares the parcel's frozen rate
     * with its invoice, so a reduction keeps the rate the parcel froze (it was read back from the new pair: 1.00/0.81
     * gave 23.457), and an arm that re-rates the parcel names the new rate.
     */
    $setShipping = static function (int $shipmentId, float $excl, float $incl, ?string $rate = null) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_shipments`
                SET shipping_cost_tax_excl = {$excl}, shipping_cost_tax_incl = {$incl}"
                . ($rate === null ? '' : ', shipping_tax_rate = ' . $db->quote($rate)) . "
              WHERE id = {$shipmentId}"
        )->execute();
    };

    /** Edit a fee, as an order save would. */
    $setFee = static function (int $feeId, float $excl, float $tax, float $incl) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_contributions`
                SET amount_tax_excl = {$excl}, tax_amount = {$tax}, amount_tax_incl = {$incl}
              WHERE id = {$feeId}"
        )->execute();
    };

    /** Issue a proposal's own draft, credits without a stock effect; null when there is none. */
    $issueProposal = static function (object $proposal) use (&$state): ?object {
        if (!$proposal->available || !\is_array($proposal->draft)) {
            return null;
        }

        $document = DocumentIssuer::issue($proposal->draft, true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };

    /** Lines as {'<line_type>:<source>' => [incl, excl, tax]} in minor units; an item's source is its order line. */
    $bySource = static function (array $lines) use ($minor): array {
        $out = [];

        foreach ($lines as $line) {
            $source = (string) $line->line_type === DocumentHelper::LINE_ITEM
                ? (int) ($line->id_order_item ?? 0)
                : (int) ($line->id_source ?? 0);
            $key = $line->line_type . ':' . $source;
            [$incl, $excl, $tax] = $out[$key] ?? [0, 0, 0];
            $out[$key] = [
                $incl + $minor($line->total_tax_incl),
                $excl + $minor($line->total_tax_excl),
                $tax + $minor($line->tax_amount),
            ];
        }

        ksort($out);

        return $out;
    };

    $proposed = static fn (object $proposal): array => $bySource($proposal->preview->lines ?? []);

    /** A document's committed lines, read through the second connection. */
    $committedLines = static fn (int $documentId): array => $oracle->setQuery(
        "SELECT line_type, id_source, id_order_item, quantity, total_tax_excl, tax_amount, total_tax_incl,
                tax_rate, vat_category, vat_exemption_code
           FROM `{$p}alfa_document_items` WHERE id_document = {$documentId} ORDER BY id"
    )->loadObjectList() ?: [];

    /** One line as the issuer freezes it: [type, source, quantity, excl, tax, incl]. */
    $lineRow = static fn (object $line): array => [
        (string) $line->line_type,
        ($line->id_source ?? null) === null ? null : (int) $line->id_source,
        (float) $line->quantity,
        $minor($line->total_tax_excl),
        $minor($line->tax_amount),
        $minor($line->total_tax_incl),
    ];

    /** What the preview said, in the committed shape. */
    $previewed = static fn (object $proposal): array => [
        'issued' => true,
        'lines'  => array_map($lineRow, $proposal->preview->lines ?? []),
        'totals' => [
            $minor($proposal->preview->totals->excl ?? 0),
            $minor($proposal->preview->totals->tax ?? 0),
            $minor($proposal->preview->totals->incl ?? 0),
        ],
    ];

    /** What was committed, read back through the second connection. */
    $committed = static function (?object $document) use ($oracle, $p, $minor, $lineRow, $committedLines): array {
        if ($document === null) {
            return ['issued' => false];
        }

        $totals = $oracle->setQuery(
            "SELECT total_tax_excl, total_tax, total_tax_incl FROM `{$p}alfa_documents` WHERE id = " . (int) $document->id
        )->loadObject();

        return [
            'issued' => true,
            'lines'  => array_map($lineRow, $committedLines((int) $document->id)),
            'totals' => [$minor($totals->total_tax_excl), $minor($totals->total_tax), $minor($totals->total_tax_incl)],
        ];
    };

    /** The order as committed: its row, lines, parcels, fees and discounts. */
    $orderPrint = static function (int $orderId) use ($oracle, $p): string {
        $rows = [];

        foreach ([
            'alfa_orders'              => "id = {$orderId}",
            'alfa_order_items'         => "id_order = {$orderId}",
            'alfa_order_shipments'     => "id_order = {$orderId}",
            'alfa_order_contributions' => "id_order = {$orderId}",
            'alfa_order_cart_rule'     => "id_order = {$orderId}",
        ] as $table => $where) {
            $rows[$table] = $oracle->setQuery("SELECT * FROM `{$p}{$table}` WHERE {$where} ORDER BY 1")->loadAssocList();
        }

        return md5(json_encode($rows));
    };

    /** The derived reconciliation facts for the named sales pools. */
    $settled = static function (int $orderId, array $pools): array {
        $facts = ReconciliationFacts::forOrder($orderId);
        $out = ['needs_reconciliation' => $facts->needs_reconciliation];

        foreach ($pools as $pool) {
            $out[$pool] = $facts->coverage->sales->pools->{$pool}->state ?? null;
        }

        return $out;
    };

    /**
     * Does the order screen's reconciliation panel offer "Review correction"?
     *
     * The real panel, rendered for the operator this suite acts as, over the
     * order's derived facts: the button shows exactly when the facts call the
     * sales coverage correctable.
     */
    $reviewOffered = static function (int $orderId) use ($super): string {
        $view = new class ($super) {
            public $item;

            public function __construct(private User $user)
            {
            }

            public function getCurrentUser(): User
            {
                return $this->user;
            }
        };
        $view->item = (object) ['id' => $orderId, 'reconciliation_facts' => ReconciliationFacts::forOrder($orderId)];
        $path = JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_reconciliation.php';

        ob_start();

        try {
            (\Closure::bind(function () use ($path): void {
                include $path;
            }, $view, \get_class($view)))();
        } catch (\Throwable $error) {
            echo '!!RAISED ' . $error::class . ': ' . $error->getMessage() . '!!';
        }

        $html = (string) ob_get_clean();

        // The button is drawn before its modal, and the modal needs the admin
        // template this CLI run does not load: the button decides the answer.
        if (str_contains($html, 'data-recon-correct=')) {
            return 'offered';
        }

        return preg_match('/!!RAISED [^!]*!!/', $html, $raised) === 1 ? $raised[0] : 'not offered';
    };

    $documentsOf = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderId}"
    )->loadResult();

    // ══ [I13] SHIPPING-ONLY REDUCTION ══════════════════════════════════════
    [$orderA, $lineA, $shipA] = $withCharges('shipcut', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $invoiceA = $invoiceWith($orderA, [$lineA => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipA]]);
    $setShipping($shipA, 2.50, 3.10);
    $shipCut = IncrementalCorrection::propose($orderA, (int) $invoiceA->id, $super);

    $check('[I13] ★ shipping-only reduction: no item moved, and the credit is exactly the 3,10 reduction against the parcel — no item line manufactured to carry it',
        [
            'invoice_incl' => $minor($invoiceA->total_tax_incl),
            'direction'    => $shipCut->direction,
            'available'    => $shipCut->available,
            'doc_type'     => $shipCut->draft['doc_type'] ?? '',
            'corrects'     => $shipCut->draft['id_corrects'] ?? 0,
            'lines'        => $proposed($shipCut),
            'unabsorbed'   => $shipCut->unabsorbed_charges ?? null,
        ],
        [
            'invoice_incl' => 5580,
            'direction'    => IncrementalCorrection::DIRECTION_NEGATIVE,
            'available'    => true,
            'doc_type'     => $fxCredit,
            'corrects'     => (int) $invoiceA->id,
            'lines'        => ["shipping:{$shipA}" => [310, 250, 60]],
            'unabsorbed'   => [],
        ]);

    // ══ [I14] PARTIAL CHARGE CREDIT ════════════════════════════════════════
    $printA = $orderPrint($orderA);
    $creditA = $issueProposal($shipCut);
    $leftA = OrderChargeLines::correctedChargesFor(correctsIds: [(int) $invoiceA->id])[(int) $invoiceA->id]->shipping[0] ?? null;

    $check('[I14] partial charge credit: the invoice\'s shipping pool drops by exactly what was credited — 3,10 of 6,20 left, 2,50 of 5,00 net — and the committed line names the parcel',
        [
            'issued'    => $creditA !== null,
            'committed' => $creditA === null ? [] : $bySource($committedLines((int) $creditA->id)),
            'left'      => $leftA === null ? null : [$minor($leftA->remaining_incl), $minor($leftA->remaining_excl)],
        ],
        [
            'issued'    => true,
            'committed' => ["shipping:{$shipA}" => [310, 250, 60]],
            'left'      => [310, 250],
        ]);

    // ══ [I21a] THE ORDER IS UNTOUCHED ══════════════════════════════════════
    $check('[I21a] the current order is byte-identical after the charge credit: its row, lines, parcels, fees and discounts',
        ['issued' => $creditA !== null, 'print' => $orderPrint($orderA)],
        ['issued' => true, 'print' => $printA]);

    // ══ [I22a] THE DERIVED STATE CLEARS ════════════════════════════════════
    // Reads ReconciliationFacts, which nets credits into the sales coverage
    // only once lane B's change is deployed; red until then.
    $check('[I22a] ★ the derived state clears on its own after the credit: no drift is proposed, and the facts read the shipping pool reconciled',
        [
            'issued'   => $creditA !== null,
            'proposal' => IncrementalCorrection::propose($orderA, (int) $invoiceA->id, $super)->reason,
        ] + $settled($orderA, ['items', 'shipping']),
        [
            'issued'               => true,
            'proposal'             => IncrementalCorrection::REASON_NO_DRIFT,
            'needs_reconciliation' => false,
            'items'                => ReconciliationFacts::STATE_FULL,
            'shipping'             => ReconciliationFacts::STATE_FULL,
        ]);

    // ══ [I15] A PREVIOUS PARTIAL CREDIT IS RESPECTED ═══════════════════════
    $setShipping($shipA, 0.81, 1.00);
    $further = IncrementalCorrection::propose($orderA, (int) $invoiceA->id, $super);

    // The proposal's own draft, its shipping line pushed one minor unit past
    // the 3,10 the invoice has left for the parcel.
    $forged = null;

    if (\is_array($further->draft)) {
        $forged = $further->draft;

        foreach ($forged['lines'] as $i => $line) {
            if (($line['line_type'] ?? '') === DocumentHelper::LINE_SHIPPING) {
                $forged['lines'][$i]['unit_price_tax_incl'] = 3.11;
                $forged['lines'][$i]['total_tax_incl'] = 3.11;
                $forged['lines'][$i]['unit_price_tax_excl'] = 2.50;
                $forged['lines'][$i]['total_tax_excl'] = 2.50;
                $forged['lines'][$i]['tax_amount'] = 0.61;
            }
        }
    }

    $namesCap = static fn (string $reason): bool => str_contains($reason, 'exceeds')
        && str_contains($reason, 'document #' . (int) $invoiceA->id . ' has left');
    $documentsBeforeForge = $documentsOf($orderA);
    $forgedPreview = $forged === null ? null : DocumentIssuer::preview($forged);
    $forgedIssue = null;

    if ($forged !== null) {
        try {
            $forgedDocument = DocumentIssuer::issue($forged, true, false);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $forgedDocument->id);
            $forgedIssue = 'issued #' . $forgedDocument->id;
        } catch (\Throwable $refusal) {
            $forgedIssue = $refusal->getMessage();
        }
    }

    $check('[I15] ★ a previous partial credit is respected: the next reduction credits only the new 2,10 (6,20 − 3,10 credited − 1,00 still charged), and a draft claiming one minor unit past what the invoice has left is refused by the issuer, at preview and at issue',
        [
            'lines'           => $proposed($further),
            'refused_preview' => $forgedPreview === null ? null : [$forgedPreview->valid, $namesCap($forgedPreview->reason)],
            'refused_issue'   => $forgedIssue === null ? null : $namesCap($forgedIssue),
            'nothing_written' => $documentsOf($orderA) === $documentsBeforeForge,
        ],
        [
            'lines'           => ["shipping:{$shipA}" => [210, 169, 41]],
            'refused_preview' => [false, true],
            'refused_issue'   => true,
            'nothing_written' => true,
        ]);

    $creditA2 = $issueProposal($further);
    $leftA2 = OrderChargeLines::correctedChargesFor(correctsIds: [(int) $invoiceA->id])[(int) $invoiceA->id]->shipping[0] ?? null;

    $check('[I15b] and the two credits together leave the invoice exactly what the order still charges: 1,00 gross and 0,81 net',
        [
            'issued' => $creditA2 !== null,
            'left'   => $leftA2 === null ? null : [$minor($leftA2->remaining_incl), $minor($leftA2->remaining_excl)],
        ],
        ['issued' => true, 'left' => [100, 81]]);

    // ══ [I16] THE ONE-MINOR-UNIT REMAINDER ═════════════════════════════════
    [$orderB, $lineB, $shipB] = $withCharges('minorunit', 4, ['excl' => 8.06, 'incl' => 10.00], null);
    $invoiceB = $invoiceWith($orderB, [$lineB => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipB]]);
    $stepsB = [];

    $setShipping($shipB, 5.38, 6.67);
    $stepsB[] = $issueProposal(IncrementalCorrection::propose($orderB, (int) $invoiceB->id, $super));
    $setShipping($shipB, 2.69, 3.34);
    $stepsB[] = $issueProposal(IncrementalCorrection::propose($orderB, (int) $invoiceB->id, $super));
    $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET status = 'cancelled' WHERE id = {$shipB}")->execute();
    $stepsB[] = $issueProposal(IncrementalCorrection::propose($orderB, (int) $invoiceB->id, $super));

    $creditsB = [];
    $sumB = [0, 0, 0];

    foreach ($stepsB as $document) {
        $lines = $document === null ? null : $bySource($committedLines((int) $document->id));
        $creditsB[] = $lines;

        foreach ($lines ?? [] as [$incl, $excl, $tax]) {
            $sumB = [$sumB[0] + $incl, $sumB[1] + $excl, $sumB[2] + $tax];
        }
    }

    $netOf = static fn (?array $lines): ?int => $lines["shipping:{$shipB}"][1] ?? null;
    $leftB = OrderChargeLines::correctedChargesFor(correctsIds: [(int) $invoiceB->id])[(int) $invoiceB->id]->shipping[0] ?? null;

    $check('[I16] ★ one-minor-unit remainder: 10,00 → 6,67 → 3,34 → parcel cancelled credits 3,33, 3,33 and a final 3,34 that takes the extra unit; gross, net and tax each sum to the invoice exactly, nothing is left on either axis, and nothing more is proposed',
        [
            'credits'   => $creditsB,
            'sum'       => $sumB,
            'final_net' => $netOf($creditsB[2]) !== null
                && $netOf($creditsB[2]) === 806 - (int) $netOf($creditsB[0]) - (int) $netOf($creditsB[1]),
            'left'      => $leftB === null ? null : [$minor($leftB->remaining_incl), $minor($leftB->remaining_excl)],
            'then'      => IncrementalCorrection::propose($orderB, (int) $invoiceB->id, $super)->reason,
        ],
        [
            'credits'   => [
                ["shipping:{$shipB}" => [333, 268, 65]],
                ["shipping:{$shipB}" => [333, 269, 64]],
                ["shipping:{$shipB}" => [334, 269, 65]],
            ],
            'sum'       => [1000, 806, 194],
            'final_net' => true,
            'left'      => [0, 0],
            'then'      => IncrementalCorrection::REASON_NO_DRIFT,
        ]);

    // ══ [I17] FEE-ONLY REDUCTION ═══════════════════════════════════════════
    // The invoice's fee line carries a VAT category and an exemption code of its
    // own, so a credit line that dropped either reads NULL and fails. Revised
    // 2026-09-24: the fixture used to leave both NULL, which only the rate
    // could fail on. A code beside a taxed rate is not a real filing; it is
    // here so that a lost code cannot pass unseen.
    [$orderC, $lineC, , $feeC] = $withCharges('feecut', 4, null, ['excl' => 2.00, 'rate' => 13.0, 'tax' => 0.26, 'incl' => 2.26]);
    $invoiceC = $invoiceWith($orderC, [$lineC => ['selected' => 1, 'quantity' => 4]], ['fees' => [$feeC]], [
        DocumentHelper::LINE_FEE => ['vat_category' => 2, 'vat_exemption_code' => '14'],
    ]);
    $setFee($feeC, 1.00, 0.13, 1.13);
    $feeCut = IncrementalCorrection::propose($orderC, (int) $invoiceC->id, $super);

    $vatOf = static fn (?object $line): ?array => $line === null ? null : [
        number_format((float) $line->tax_rate, 3, '.', ''),
        $line->vat_category === null ? null : (int) $line->vat_category,
        $line->vat_exemption_code === null ? null : (string) $line->vat_exemption_code,
    ];
    $feeLine = static fn (array $lines): ?object => array_values(array_filter(
        $lines,
        static fn (object $line): bool => (string) $line->line_type === DocumentHelper::LINE_FEE,
    ))[0] ?? null;

    $creditC = $issueProposal($feeCut);

    $check('[I17] ★ fee-only reduction: the credit is exactly the 1,13 fee reduction, carrying the invoice line\'s own 13% rate, VAT category 2 and exemption code 14, previewed and committed — with no item line; afterwards the facts read the fees reconciled',
        [
            'direction'     => $feeCut->direction,
            'available'     => $feeCut->available,
            'lines'         => $proposed($feeCut),
            'invoice_vat'   => $vatOf($feeLine($committedLines((int) $invoiceC->id))),
            'credit_vat'    => $vatOf($feeLine($feeCut->preview->lines ?? [])),
            'committed_vat' => $creditC === null ? null : $vatOf($feeLine($committedLines((int) $creditC->id))),
        ] + $settled($orderC, ['items', 'fees']),
        [
            'direction'            => IncrementalCorrection::DIRECTION_NEGATIVE,
            'available'            => true,
            'lines'                => ["fee:{$feeC}" => [113, 100, 13]],
            'invoice_vat'          => ['13.000', 2, '14'],
            'credit_vat'           => ['13.000', 2, '14'],
            'committed_vat'        => ['13.000', 2, '14'],
            'needs_reconciliation' => false,
            'items'                => ReconciliationFacts::STATE_FULL,
            'fees'                 => ReconciliationFacts::STATE_FULL,
        ]);

    // ══ [I18] CHARGE-ONLY POSITIVE DRIFT ═══════════════════════════════════
    [$orderD, $lineD, $shipD] = $withCharges('shipup', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $invoiceWith($orderD, [$lineD => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipD]]);
    $setShipping($shipD, 7.50, 9.30);
    $feeD = $addFee($orderD, ['excl' => 2.00, 'rate' => 24.0, 'tax' => 0.48, 'incl' => 2.48]);
    $up = IncrementalCorrection::propose($orderD, 0, $super);

    $check('[I18] ★ charge-only positive drift: another ORDINARY sales document of the existing type, carrying only the 3,10 shipping raise and the 2,48 fee added after the invoice — no item line, no new type, id_corrects untouched',
        [
            'direction'   => $up->direction,
            'available'   => $up->available,
            'doc_type'    => $up->draft['doc_type'] ?? '',
            'is_sales'    => \in_array($up->draft['doc_type'] ?? '', DocumentHelper::salesTypes(), true),
            'no_corrects' => \is_array($up->draft) && !\array_key_exists('id_corrects', $up->draft),
            'lines'       => $proposed($up),
        ],
        [
            'direction'   => IncrementalCorrection::DIRECTION_POSITIVE,
            'available'   => true,
            'doc_type'    => $fxSales,
            'is_sales'    => true,
            'no_corrects' => true,
            'lines'       => ["fee:{$feeD}" => [248, 200, 48], "shipping:{$shipD}" => [310, 250, 60]],
        ]);

    $printD = $orderPrint($orderD);
    $documentD = $issueProposal($up);

    $check('[I20b] preview == issued for the positive charge document: every line (type, source, quantity, net, tax, gross) and the totals, read back through a second connection',
        $committed($documentD),
        $previewed($up));

    $check('[I21b] the current order is byte-identical after the positive charge document',
        ['issued' => $documentD !== null, 'print' => $orderPrint($orderD)],
        ['issued' => true, 'print' => $printD]);

    $leftD = OrderChargeLines::remaining(orderId: $orderD);

    $check('[I22b] ★ after it the sales pools hold nothing more, no drift is proposed, and the facts read shipping and fees reconciled',
        [
            'issued'   => $documentD !== null,
            'left'     => [$minor($leftD->shipping[0]->remaining_incl ?? -1), $minor($leftD->fees[0]->remaining_incl ?? -1)],
            'proposal' => IncrementalCorrection::propose($orderD, 0, $super)->reason,
        ] + $settled($orderD, ['shipping', 'fees']),
        [
            'issued'               => true,
            'left'                 => [0, 0],
            'proposal'             => IncrementalCorrection::REASON_NO_DRIFT,
            'needs_reconciliation' => false,
            'shipping'             => ReconciliationFacts::STATE_FULL,
            'fees'                 => ReconciliationFacts::STATE_FULL,
        ]);

    // ══ [I19] ITEM + CHARGE DRIFT IN ONE DRAFT, EACH DIRECTION ═════════════
    [$orderE, $lineE, , $feeE] = $withCharges('mixneg', 4, null, ['excl' => 2.00, 'rate' => 13.0, 'tax' => 0.26, 'incl' => 2.26]);
    $invoiceE = $invoiceWith($orderE, [$lineE => ['selected' => 1, 'quantity' => 4]], ['fees' => [$feeE]]);
    $setQuantity($lineE, 3, 10.00, 12.40);
    $setFee($feeE, 1.00, 0.13, 1.13);
    $mixNeg = IncrementalCorrection::propose($orderE, (int) $invoiceE->id, $super);
    $documentE = $issueProposal($mixNeg);

    $check('[I19a] ★ item + charge drift, negative: the unit and the fee reduction in ONE credit draft, one preview; once issued, the facts read items and fees reconciled',
        [
            'direction' => $mixNeg->direction,
            'available' => $mixNeg->available,
            'doc_type'  => $mixNeg->draft['doc_type'] ?? '',
            'corrects'  => $mixNeg->draft['id_corrects'] ?? 0,
            'lines'     => $proposed($mixNeg),
            'total'     => $minor($mixNeg->preview->totals->incl ?? 0),
            'issued'    => $documentE !== null,
        ] + $settled($orderE, ['items', 'fees']),
        [
            'direction'            => IncrementalCorrection::DIRECTION_NEGATIVE,
            'available'            => true,
            'doc_type'             => $fxCredit,
            'corrects'             => (int) $invoiceE->id,
            'lines'                => ["fee:{$feeE}" => [113, 100, 13], "item:{$lineE}" => [1240, 1000, 240]],
            'total'                => 1353,
            'issued'               => true,
            'needs_reconciliation' => false,
            'items'                => ReconciliationFacts::STATE_FULL,
            'fees'                 => ReconciliationFacts::STATE_FULL,
        ]);

    $typesOf = static fn (array $lines): array => array_values(array_unique(array_map(
        static fn (object $line): string => (string) $line->line_type,
        $lines,
    )));

    $check('[I20a] preview == issued for the mixed credit: every line (type, source, quantity, net, tax, gross) and the totals, read back through a second connection',
        ['types' => $documentE === null ? [] : $typesOf($committedLines((int) $documentE->id))] + $committed($documentE),
        ['types' => [DocumentHelper::LINE_ITEM, DocumentHelper::LINE_FEE]] + $previewed($mixNeg));

    [$orderF, $lineF, $shipF] = $withCharges('mixpos', 2, ['excl' => 5.00, 'incl' => 6.20], null);
    $invoiceWith($orderF, [$lineF => ['selected' => 1, 'quantity' => 2]], ['shipping' => [$shipF]]);
    $setQuantity($lineF, 3, 10.00, 12.40);
    $setShipping($shipF, 7.50, 9.30);
    $mixPos = IncrementalCorrection::propose($orderF, 0, $super);

    $check('[I19b] item + charge drift, positive: the added unit and the shipping raise in ONE ordinary sales draft',
        [
            'direction'   => $mixPos->direction,
            'available'   => $mixPos->available,
            'doc_type'    => $mixPos->draft['doc_type'] ?? '',
            'no_corrects' => \is_array($mixPos->draft) && !\array_key_exists('id_corrects', $mixPos->draft),
            'lines'       => $proposed($mixPos),
            'total'       => $minor($mixPos->preview->totals->incl ?? 0),
        ],
        [
            'direction'   => IncrementalCorrection::DIRECTION_POSITIVE,
            'available'   => true,
            'doc_type'    => $fxSales,
            'no_corrects' => true,
            'lines'       => ["item:{$lineF}" => [1240, 1000, 240], "shipping:{$shipF}" => [310, 250, 60]],
            'total'       => 1550,
        ]);

    // ══ [I23] A DRIFT THAT NETS TO NOTHING IS REFUSED ══════════════════════
    [$orderG, $lineG, $shipG] = $withCharges('netzero', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $ruleG = $addShippingRule($orderG, ['excl' => 5.00, 'tax' => 1.20, 'incl' => 6.20]);
    $invoiceG = $invoiceWith($orderG, [$lineG => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipG]]);
    $setShipping($shipG, 2.50, 3.10);
    $documentsBeforeG = $documentsOf($orderG);
    $netZero = IncrementalCorrection::propose($orderG, (int) $invoiceG->id, $super);

    // The facts read shipping as the order charges it, net of the shipping
    // discount (review money#3, 2026-09-24): the order total did not move, so
    // the order does not need reconciliation, and the panel offers nothing the
    // proposer would refuse.
    $check('[I23] ★ a shipping reduction the invoice\'s shipping discount fully nets is refused with its own reason: a 0,00 credit would burn a gapless number and move no money — and the facts agree: nothing is over-claimed, the order does not need reconciliation, and the panel offers no correction',
        [
            'invoice'   => $bySource($committedLines((int) $invoiceG->id)),
            'available' => $netZero->available,
            'reason'    => $netZero->reason,
            'direction' => $netZero->direction,
            'draft'     => $netZero->draft,
            'written'   => $documentsOf($orderG) - $documentsBeforeG,
            'has_text'  => Text::_('COM_ALFA_CORRECTION_REASON_ZERO_TOTAL') !== 'COM_ALFA_CORRECTION_REASON_ZERO_TOTAL',
            'sales'     => ReconciliationFacts::forOrder($orderG)->coverage->sales->state,
            'review'    => $reviewOffered($orderG),
        ] + $settled($orderG, ['items', 'shipping', 'discounts']),
        [
            'invoice'   => [
                "adjustment:{$ruleG}" => [-620, -500, -120],
                "item:{$lineG}"       => [4960, 4000, 960],
                "shipping:{$shipG}"   => [620, 500, 120],
            ],
            'available'            => false,
            'reason'               => 'zero_total',
            'direction'            => IncrementalCorrection::DIRECTION_NEGATIVE,
            'draft'                => null,
            'written'              => 0,
            'has_text'             => true,
            'sales'                => ReconciliationFacts::STATE_FULL,
            'review'               => 'not offered',
            'needs_reconciliation' => false,
            'items'                => ReconciliationFacts::STATE_FULL,
            'shipping'             => ReconciliationFacts::STATE_NONE,
            'discounts'            => ReconciliationFacts::STATE_NONE,
        ]);

    // ══ [I24] DRIFT THE NAMED DOCUMENT CANNOT ABSORB IS NAMED ══════════════
    [$orderH, $lineH, $shipH] = $withCharges('elsewhere', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $goodsH = $invoiceWith($orderH, [$lineH => ['selected' => 1, 'quantity' => 4]], []);
    $invoiceWith($orderH, [], ['shipping' => [$shipH]]);
    $setQuantity($lineH, 3, 10.00, 12.40);
    $setShipping($shipH, 2.50, 3.10);
    $elsewhere = IncrementalCorrection::propose($orderH, (int) $goodsH->id, $super);

    $check('[I24] ★ charge drift the named document cannot absorb is NAMED, never guessed: the goods invoice credits the unit, and the 3,10 shipping reduction charged on the other invoice is reported with its amount',
        [
            'available'  => $elsewhere->available,
            'lines'      => $proposed($elsewhere),
            'unabsorbed' => array_map(
                static fn (object $charge): array => [(string) $charge->label, $minor($charge->incl)],
                (array) ($elsewhere->unabsorbed_charges ?? []),
            ),
        ],
        [
            'available'  => true,
            'lines'      => ["item:{$lineH}" => [1240, 1000, 240]],
            'unabsorbed' => [['Courier', 310]],
        ]);

    // ══ [I24b] … OR BEYOND WHAT IT HAS LEFT ════════════════════════════════
    // One parcel, charged across two invoices: 6,20 on the first, then a 3,10
    // raise on a positive document. Returned, all 9,30 is drift, and each
    // invoice may give back only what it charged.
    [$orderJ, $lineJ, $shipJ] = $withCharges('split', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $firstJ = $invoiceWith($orderJ, [$lineJ => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipJ]]);
    $setShipping($shipJ, 7.50, 9.30);
    $secondJ = $issueProposal(IncrementalCorrection::propose($orderJ, 0, $super));
    $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET status = 'returned' WHERE id = {$shipJ}")->execute();
    $fromFirst = IncrementalCorrection::propose($orderJ, (int) $firstJ->id, $super);
    $issueProposal($fromFirst);
    $fromSecond = $secondJ === null ? null : IncrementalCorrection::propose($orderJ, (int) $secondJ->id, $super);

    if ($fromSecond !== null) {
        $issueProposal($fromSecond);
    }

    $named = static fn (?object $proposal): ?array => $proposal === null ? null : array_map(
        static fn (object $charge): array => [(string) $charge->label, $minor($charge->incl)],
        (array) ($proposal->unabsorbed_charges ?? []),
    );

    $check('[I24b] ★ a parcel charged across two invoices and then returned: the first credits the 6,20 it charged and names the 3,10 beyond it, the second credits that 3,10 — and nothing more is proposed',
        [
            'second_invoice' => $secondJ === null ? null : $bySource($committedLines((int) $secondJ->id)),
            'from_first'     => $proposed($fromFirst),
            'first_names'    => $named($fromFirst),
            'from_second'    => $fromSecond === null ? null : $proposed($fromSecond),
            'second_names'   => $named($fromSecond),
            'then'           => IncrementalCorrection::propose($orderJ, (int) $firstJ->id, $super)->reason,
        ],
        [
            'second_invoice' => ["shipping:{$shipJ}" => [310, 250, 60]],
            'from_first'     => ["shipping:{$shipJ}" => [620, 500, 120]],
            'first_names'    => [['Courier', 310]],
            'from_second'    => ["shipping:{$shipJ}" => [310, 250, 60]],
            'second_names'   => [],
            'then'           => IncrementalCorrection::REASON_NO_DRIFT,
        ]);

    // ══ SHIPPING DISCOUNTS FOLLOW WHAT THE ORDER STILL APPLIES ═════════════
    // The order takes a shipping-class discount off at most the shipping it
    // carries, and never re-freezes the rule row (OrderTotalHelper). A credit
    // of reduced shipping therefore gives back only the discount the order no
    // longer applies — measured against the order's own total, below.

    /** Issued sales documents minus issued credits, gross, in minor units, read through the second connection. */
    $documentsNet = static function (int $orderId) use ($oracle, $p, $minor): int {
        $net = 0;

        foreach ($oracle->setQuery(
            "SELECT doc_type, total_tax_incl FROM `{$p}alfa_documents`
              WHERE id_order = {$orderId} AND status = " . DocumentHelper::STATUS_ISSUED
        )->loadObjectList() ?: [] as $document) {
            if (\in_array((string) $document->doc_type, DocumentHelper::salesTypes(), true)) {
                $net += $minor($document->total_tax_incl);
            } elseif (\in_array((string) $document->doc_type, DocumentHelper::creditTypes(), true)) {
                $net -= $minor($document->total_tax_incl);
            }
        }

        return $net;
    };

    // ══ [I26] A SHIPPING DISCOUNT SMALLER THAN THE SHIPPING STAYS APPLIED ═══
    [$orderK1, $lineK1, $shipK1] = $withCharges('discsmall', 4, ['excl' => 10.00, 'incl' => 12.40], null);
    $ruleK1 = $addShippingRule($orderK1, ['excl' => 3.00, 'tax' => 0.72, 'incl' => 3.72]);
    $invoiceK1 = $invoiceWith($orderK1, [$lineK1 => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipK1]]);
    $setShipping($shipK1, 5.00, 6.20);
    $smallDiscount = IncrementalCorrection::propose($orderK1, (int) $invoiceK1->id, $super);
    $issueProposal($smallDiscount);

    // Re-authored 2026-09-24 (review money#3): the facts read shipping net of
    // its shipping-class discount, and the discounts pool holds the other
    // rules only. Shipping here is the 2,48 the order charges (6,20 less the
    // 3,72 it still applies), FULL; this order has no other rule, so its
    // discounts pool is empty and silent (NONE), where it read FULL before.
    $check('[I26] ★ shipping 12,40 cut to 6,20 under a 3,72 shipping discount: the order still applies the whole 3,72, so the credit is the 6,20 shipping with NO discount line, and the documents then net exactly the order total',
        [
            'invoice'      => $bySource($committedLines((int) $invoiceK1->id)),
            'available'    => $smallDiscount->available,
            'lines'        => $proposed($smallDiscount),
            'net_is_order' => [$documentsNet($orderK1), $minor(OrderTotalHelper::getOrderTotal($orderK1)->getAmount())],
            'then'         => IncrementalCorrection::propose($orderK1, (int) $invoiceK1->id, $super)->reason,
        ] + $settled($orderK1, ['shipping', 'discounts']),
        [
            'invoice'              => [
                "adjustment:{$ruleK1}" => [-372, -300, -72],
                "item:{$lineK1}"       => [4960, 4000, 960],
                "shipping:{$shipK1}"   => [1240, 1000, 240],
            ],
            'available'            => true,
            'lines'                => ["shipping:{$shipK1}" => [620, 500, 120]],
            'net_is_order'         => [5208, 5208],
            'then'                 => IncrementalCorrection::REASON_NO_DRIFT,
            'needs_reconciliation' => false,
            'shipping'             => ReconciliationFacts::STATE_FULL,
            'discounts'            => ReconciliationFacts::STATE_NONE,
        ]);

    // ══ [I26b] … AND GIVEN BACK ONLY AS FAR AS THE ORDER DROPPED IT ════════
    [$orderK3, $lineK3, $shipK3] = $withCharges('discpart', 4, ['excl' => 10.00, 'incl' => 12.40], null);
    $ruleK3 = $addShippingRule($orderK3, ['excl' => 5.00, 'tax' => 1.20, 'incl' => 6.20]);
    $invoiceK3 = $invoiceWith($orderK3, [$lineK3 => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipK3]]);
    $setShipping($shipK3, 2.50, 3.10);
    $partDiscount = IncrementalCorrection::propose($orderK3, (int) $invoiceK3->id, $super);
    $issueProposal($partDiscount);

    // The facts after it: the order now charges no net shipping (3,10 less the
    // 3,10 of the discount it still applies), and the documents net none.
    $check('[I26b] ★ shipping 12,40 cut to 3,10 under a 6,20 shipping discount: the order now applies only 3,10 of it, so the credit is 9,30 of shipping with exactly 3,10 of the discount given back — 6,20 net, the documents then net the order total, and the facts read the order reconciled',
        [
            'lines'        => $proposed($partDiscount),
            'total'        => $minor($partDiscount->preview->totals->incl ?? 0),
            'net_is_order' => [$documentsNet($orderK3), $minor(OrderTotalHelper::getOrderTotal($orderK3)->getAmount())],
            'then'         => IncrementalCorrection::propose($orderK3, (int) $invoiceK3->id, $super)->reason,
        ] + $settled($orderK3, ['shipping', 'discounts']),
        [
            'lines'                => ["adjustment:{$ruleK3}" => [-310, -250, -60], "shipping:{$shipK3}" => [930, 750, 180]],
            'total'                => 620,
            'net_is_order'         => [4960, 4960],
            'then'                 => IncrementalCorrection::REASON_NO_DRIFT,
            'needs_reconciliation' => false,
            'shipping'             => ReconciliationFacts::STATE_NONE,
            'discounts'            => ReconciliationFacts::STATE_NONE,
        ]);

    // ══ [I26c] STACKED SHIPPING DISCOUNTS, CLAMPED RULE BY RULE ════════════
    // 3,72 then 4,96 on 12,40 of shipping, cut to 6,20: the order applies the
    // first whole and 2,48 of the second, in the order it applies them.
    [$orderK4, $lineK4, $shipK4] = $withCharges('discstack', 4, ['excl' => 10.00, 'incl' => 12.40], null);
    $addShippingRule($orderK4, ['excl' => 3.00, 'tax' => 0.72, 'incl' => 3.72]);
    $ruleK4 = $addShippingRule($orderK4, ['excl' => 4.00, 'tax' => 0.96, 'incl' => 4.96]);
    $invoiceK4 = $invoiceWith($orderK4, [$lineK4 => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipK4]]);
    $setShipping($shipK4, 5.00, 6.20);
    $stacked = IncrementalCorrection::propose($orderK4, (int) $invoiceK4->id, $super);
    $issueProposal($stacked);

    $check('[I26c] ★ stacked shipping discounts are clamped rule by rule as the order clamps them: the first stays whole, the second gives back the 2,48 the order no longer applies — 3,72 net, the documents then net the order total',
        [
            'lines'        => $proposed($stacked),
            'total'        => $minor($stacked->preview->totals->incl ?? 0),
            'net_is_order' => [$documentsNet($orderK4), $minor(OrderTotalHelper::getOrderTotal($orderK4)->getAmount())],
            'then'         => IncrementalCorrection::propose($orderK4, (int) $invoiceK4->id, $super)->reason,
        ],
        [
            'lines'        => ["adjustment:{$ruleK4}" => [-248, -200, -48], "shipping:{$shipK4}" => [620, 500, 120]],
            'total'        => 372,
            'net_is_order' => [4960, 4960],
            'then'         => IncrementalCorrection::REASON_NO_DRIFT,
        ]);

    // ══ [I26d] ONE ROW ORDER FOR STACKED SHIPPING DISCOUNTS ════════════════
    // 2026-09-24 (review completeness#11): the order total and the charge pools
    // both clamp stacked shipping-class rules one after another, and the split
    // between them follows row order, so both state the same order rather than
    // take whatever order the database returns.
    $readsRulesInOrder = static fn (string $file, string $pattern): bool => (bool) preg_match(
        $pattern,
        $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/' . $file),
    );

    $check('[I26d] the order total and the charge pools read the order\'s cart rules in one stated row order',
        [
            'charge_pools' => $readsRulesInOrder(
                'Service/Document/OrderChargeLines.php',
                '/->from\(\$db->quoteName\(\'#__alfa_order_cart_rule\'\)\).{0,300}->order\(\$db->quoteName\(\'id_order_cart_rule\'\) \. \' ASC\'\)/s',
            ),
            'order_total'  => $readsRulesInOrder(
                'Helper/OrderTotalHelper.php',
                '/->from\(\'#__alfa_order_cart_rule\'\)\s*->where\(\'id_order = \' \. \(int\) \$orderId\)\s*->where\(\'deleted = 0\'\)\s*->order\(\'id_order_cart_rule ASC\'\)/',
            ),
        ],
        ['charge_pools' => true, 'order_total' => true]);

    // ══ [I27] … AND ONE EQUAL TO THE REDUCED SHIPPING IS NOT "NOTHING" ═════
    [$orderK2, $lineK2, $shipK2] = $withCharges('discequal', 4, ['excl' => 10.00, 'incl' => 12.40], null);
    $addShippingRule($orderK2, ['excl' => 5.00, 'tax' => 1.20, 'incl' => 6.20]);
    $invoiceK2 = $invoiceWith($orderK2, [$lineK2 => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipK2]]);
    $setShipping($shipK2, 5.00, 6.20);
    $equalDiscount = IncrementalCorrection::propose($orderK2, (int) $invoiceK2->id, $super);
    $issueProposal($equalDiscount);

    // Re-authored 2026-09-24 (review money#3): shipping is read net of its
    // shipping-class discount. The order now charges 6,20 less the 6,20 it
    // applies, nothing, and the documents net nothing after the credit, so
    // the shipping pool is empty and silent (NONE) where it read the gross
    // 6,20 FULL before; the discounts pool, holding no other rule, likewise.
    $check('[I27] ★ shipping 12,40 cut to 6,20 under a 6,20 shipping discount: the order total fell by 6,20, so 6,20 is credited — not refused as a drift that nets to nothing',
        [
            'available'    => $equalDiscount->available,
            'reason'       => $equalDiscount->reason,
            'lines'        => $proposed($equalDiscount),
            'net_is_order' => [$documentsNet($orderK2), $minor(OrderTotalHelper::getOrderTotal($orderK2)->getAmount())],
            'then'         => IncrementalCorrection::propose($orderK2, (int) $invoiceK2->id, $super)->reason,
        ] + $settled($orderK2, ['shipping', 'discounts']),
        [
            'available'            => true,
            'reason'               => '',
            'lines'                => ["shipping:{$shipK2}" => [620, 500, 120]],
            'net_is_order'         => [4960, 4960],
            'then'                 => IncrementalCorrection::REASON_NO_DRIFT,
            'needs_reconciliation' => false,
            'shipping'             => ReconciliationFacts::STATE_NONE,
            'discounts'            => ReconciliationFacts::STATE_NONE,
        ]);

    // ══ [I28] A DRIFT THAT NETS TO NOTHING DOES NOT BLOCK A POSITIVE ONE ═══
    // [I23]'s order, whose shipping cut its discount absorbs whole, then given
    // a fifth unit: 62,00 against documents netting 49,60.
    $setQuantity($lineG, 5, 10.00, 12.40);
    $unitShape = static fn (object $proposal): array => [
        'direction'   => $proposal->direction,
        'available'   => $proposal->available,
        'no_corrects' => \is_array($proposal->draft) && !\array_key_exists('id_corrects', $proposal->draft),
        'lines'       => $proposed($proposal),
    ];
    $fromPanel = IncrementalCorrection::propose($orderG, 0, $super);
    $fromRow = IncrementalCorrection::propose($orderG, (int) $invoiceG->id, $super);
    $unitWanted = [
        'direction'   => IncrementalCorrection::DIRECTION_POSITIVE,
        'available'   => true,
        'no_corrects' => true,
        'lines'       => ["item:{$lineG}" => [1240, 1000, 240]],
    ];
    $issueProposal($fromRow);

    $check('[I28] ★ a shipping cut its discount absorbs whole does not stand in front of an added unit: the 12,40 sales document is proposed from the order panel AND from the invoice row, and afterwards only the zero-total refusal remains, with the facts reading the order reconciled',
        [
            'panel' => $unitShape($fromPanel),
            'row'   => $unitShape($fromRow),
            'then'  => IncrementalCorrection::propose($orderG, 0, $super)->reason,
        ] + $settled($orderG, ['items', 'shipping']),
        [
            'panel'                => $unitWanted,
            'row'                  => $unitWanted,
            'then'                 => IncrementalCorrection::REASON_ZERO_TOTAL,
            'needs_reconciliation' => false,
            'items'                => ReconciliationFacts::STATE_FULL,
            'shipping'             => ReconciliationFacts::STATE_NONE,
        ]);

    // ══ [I29] A ZERO-PRICED UNIT IS STILL CREDITED ═════════════════════════
    // One zero rule (CreditCalculator::zeroOutcome): a 0,00 credit is issued
    // only when every unit is quantity the order no longer holds.
    [$orderZ, $lineZ] = $makeOrder('free', 2, 0.00, 0.00, 24.0);
    $invoiceZ = $invoiceAll($orderZ, $lineZ, 2);
    $setQuantity($lineZ, 1, 0.00, 0.00);
    $freeUnit = IncrementalCorrection::propose($orderZ, (int) $invoiceZ->id, $super);
    $creditZ = $issueProposal($freeUnit);

    $check('[I29] ★ a zero-priced unit removed is credited as a 0,00 note carrying its quantity, and nothing more is proposed after it',
        [
            'available' => $freeUnit->available,
            'direction' => $freeUnit->direction,
            'lines'     => $creditZ === null ? null : $bySource($committedLines((int) $creditZ->id)),
            'quantity'  => $creditZ === null ? null : array_sum(array_map(
                static fn (object $line): float => (float) $line->quantity,
                $committedLines((int) $creditZ->id),
            )),
            'then'      => IncrementalCorrection::propose($orderZ, (int) $invoiceZ->id, $super)->reason,
        ],
        [
            'available' => true,
            'direction' => IncrementalCorrection::DIRECTION_NEGATIVE,
            'lines'     => ["item:{$lineZ}" => [0, 0, 0]],
            'quantity'  => 1.0,
            'then'      => IncrementalCorrection::REASON_NO_DRIFT,
        ]);

    // ══ [I30] A REFUSAL STILL NAMES WHAT IT COULD NOT ABSORB ═══════════════
    [$orderX, $lineX, $shipX] = $withCharges('nothere', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $goodsX = $invoiceWith($orderX, [$lineX => ['selected' => 1, 'quantity' => 4]], []);
    $invoiceWith($orderX, [], ['shipping' => [$shipX]]);
    $setShipping($shipX, 2.50, 3.10);
    $notHere = IncrementalCorrection::propose($orderX, (int) $goodsX->id, $super);
    // 2026-09-24 (review tests#10): the scale the order row froze, read through
    // the second connection, and not from OrderItemLines::orderCurrency(), the
    // very call the figure's own scale comes from.
    $scaleX = (int) $oracle->setQuery("SELECT currency_scale FROM `{$p}alfa_orders` WHERE id = {$orderX}")->loadResult();

    $check('[I30] ★ a document that carries none of the drifted charge is refused, and the refusal names the 3,10 shipping reduction with its amount and the order\'s frozen scale',
        [
            'available'  => $notHere->available,
            'reason'     => $notHere->reason,
            'unabsorbed' => array_map(
                static fn (object $charge): array => [(string) $charge->label, $minor($charge->incl), (int) $charge->scale],
                (array) ($notHere->unabsorbed_charges ?? []),
            ),
        ],
        [
            'available'  => false,
            'reason'     => IncrementalCorrection::REASON_POOL_EXHAUSTED,
            'unabsorbed' => [['Courier', 310, $scaleX]],
        ]);

    // ══ [I30b] … AND THE SCREEN SHOWS IT, REFUSED OR NOT ═══════════════════
    // The correction layout rendered for real, with a stand-in for the view:
    // the notice must show on a refused proposal, which has no preview, at the
    // scale its figure carries.
    $templatePath = JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_correction.php';
    $render = static function (object $proposal, int $orderId, int $sourceId) use ($templatePath): string {
        $chain = new class () {
            public function __call(string $name, array $arguments): object
            {
                return $this;
            }

            public function render(): string
            {
                return '';
            }
        };
        $view = new class ($chain, $proposal, $orderId, $sourceId) {
            public object $order;
            public array $strategies = [];

            public function __construct(public object $document, public object $proposal, int $orderId, public int $sourceDocumentId)
            {
                $this->order = (object) ['id' => $orderId];
            }

            public function getDocument(): object
            {
                return $this->document;
            }

            public function escape($output): string
            {
                return htmlspecialchars((string) $output, ENT_COMPAT, 'UTF-8');
            }
        };

        ob_start();

        try {
            (function (string $file): void {
                include $file;
            })->call($view, $templatePath);

            return (string) ob_get_clean();
        } catch (\Throwable $error) {
            ob_end_clean();

            return 'RENDER FAILED: ' . $error->getMessage();
        }
    };
    $notice = static fn (string $what): string => Text::sprintf('COM_ALFA_CORRECTION_UNABSORBED_CHARGES', $what);
    $atScale3 = (object) [
        'available' => false, 'reason' => IncrementalCorrection::REASON_ZERO_TOTAL, 'detail' => '',
        'direction' => IncrementalCorrection::DIRECTION_NEGATIVE, 'draft' => null, 'preview' => null, 'fingerprint' => '',
        'unabsorbed_charges' => [(object) ['kind' => 'shipping', 'id' => 1, 'label' => 'Courier <b>', 'incl' => 3.1, 'scale' => 3]],
    ];
    $refusedHtml = $render($notHere, $orderX, (int) $goodsX->id);
    $scaledHtml = $render($atScale3, $orderX, (int) $goodsX->id);
    $availableHtml = $render($elsewhere, $orderH, (int) $goodsH->id);

    $check('[I30b] the correction screen names unabsorbed drift on a refused proposal too, escaped, at the scale the figure carries, and once on an available one',
        [
            'refused'   => str_contains($refusedHtml, $notice('Courier 3,10')),
            'scaled'    => str_contains($scaledHtml, $notice('Courier &lt;b&gt; 3,100')),
            'available' => substr_count($availableHtml, $notice('Courier 3,10')),
        ],
        ['refused' => true, 'scaled' => true, 'available' => 1]);

    // ══ [I31] A CREDITED CHARGE IS NEVER RE-INVOICED ═══════════════════════
    // The 4A rule the item pool follows, on a charge: 6,20 invoiced, cut to
    // 3,10 and the 3,10 credited, then raised back. Credits never refill the
    // sales pool, so the raise back is nothing to invoice, and a raise past
    // the 6,20 invoiced is invoiced only above it. Green before the review
    // too; a positive side that nets credits turns it red.
    [$orderR, $lineR, $shipR] = $withCharges('refill', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $invoiceR = $invoiceWith($orderR, [$lineR => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipR]]);
    $setShipping($shipR, 2.50, 3.10);
    $creditR = $issueProposal(IncrementalCorrection::propose($orderR, (int) $invoiceR->id, $super));
    $setShipping($shipR, 5.00, 6.20);
    $backRow = IncrementalCorrection::propose($orderR, (int) $invoiceR->id, $super);
    $backPanel = IncrementalCorrection::propose($orderR, 0, $super);
    $backFacts = $settled($orderR, ['shipping']);
    $setShipping($shipR, 7.50, 9.30);
    $raisedR = IncrementalCorrection::propose($orderR, 0, $super);

    $check('[I31] ★ the 4A rule on charges: a shipping cut, credited and raised back to the 6,20 invoiced proposes nothing from the invoice row or the panel and reads reconciled; raised to 9,30 it proposes exactly the 3,10 above the invoice, not 6,20',
        [
            'credited'   => $creditR === null ? null : $bySource($committedLines((int) $creditR->id)),
            'back'       => ['row' => $backRow->reason, 'panel' => $backPanel->reason],
            'back_facts' => $backFacts,
            'raised'     => [$raisedR->direction, $raisedR->available, $proposed($raisedR)],
        ],
        [
            'credited'   => ["shipping:{$shipR}" => [310, 250, 60]],
            'back'       => ['row' => IncrementalCorrection::REASON_NO_DRIFT, 'panel' => IncrementalCorrection::REASON_NO_DRIFT],
            'back_facts' => ['needs_reconciliation' => false, 'shipping' => ReconciliationFacts::STATE_FULL],
            'raised'     => [IncrementalCorrection::DIRECTION_POSITIVE, true, ["shipping:{$shipR}" => [310, 250, 60]]],
        ]);

    // ══ [I32] WHAT IS CONFIRMED IS WHAT WAS PREVIEWED ══════════════════════
    // §6 across two requests (review money#4): a credit is previewed, the
    // parcel is re-priced before the operator confirms, and the confirmation
    // carries the fingerprint of the preview it saw. The stale one issues
    // nothing and uses no number; the fresh one issues exactly its preview.
    [$orderV, $lineV, $shipV] = $withCharges('stale', 4, ['excl' => 5.00, 'incl' => 6.20], null);
    $invoiceV = $invoiceWith($orderV, [$lineV => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipV]]);
    $setShipping($shipV, 2.50, 3.10);
    $staleV = IncrementalCorrection::propose($orderV, (int) $invoiceV->id, $super);
    $setShipping($shipV, 1.25, 1.55);
    $freshV = IncrementalCorrection::propose($orderV, (int) $invoiceV->id, $super);

    $fingerprintOf = static fn (object $proposal): string => (string) ($proposal->fingerprint ?? '');
    $creditCounter = static fn (): int => (int) $oracle->setQuery(
        "SELECT next_number FROM `{$p}alfa_document_series` WHERE id = {$creditSeries}"
    )->loadResult();
    $confirm = static function (string $fingerprint) use ($orderV, $invoiceV, $super, &$state): object {
        try {
            $outcome = IncrementalCorrection::issue($orderV, (int) $invoiceV->id, $fingerprint, $super);

            if ($outcome->issued !== null) {
                $state['documents'][] = FixtureIds::id('alfa_documents', (int) $outcome->issued->id);
            }

            return $outcome;
        } catch (\Throwable $error) {
            return (object) ['issued' => null, 'proposal' => (object) ['reason' => 'RAISED ' . $error::class . ': ' . $error->getMessage()]];
        }
    };

    $documentsBeforeStale = $documentsOf($orderV);
    $counterBeforeStale = $creditCounter();
    $staleOutcome = $confirm($fingerprintOf($staleV));
    $staleWrote = [$documentsOf($orderV) - $documentsBeforeStale, $creditCounter() - $counterBeforeStale];
    $freshOutcome = $confirm($fingerprintOf($freshV));
    $freshHtml = $render($freshV, $orderV, (int) $invoiceV->id);
    $isDigest = static fn (string $fingerprint): bool => preg_match('/^[0-9a-f]{64}$/', $fingerprint) === 1;

    $check('[I32] ★ a correction confirmed after the order changed is refused as changed since its preview, issuing nothing and using no number; confirmed with the current preview\'s fingerprint it issues exactly that preview, line by line',
        [
            'previews'     => [$proposed($staleV), $proposed($freshV)],
            'fingerprints' => $isDigest($fingerprintOf($staleV)) && $isDigest($fingerprintOf($freshV))
                && $fingerprintOf($staleV) !== $fingerprintOf($freshV),
            'rendered'     => $fingerprintOf($freshV) !== ''
                && str_contains($freshHtml, 'name="fingerprint" value="' . $fingerprintOf($freshV) . '"'),
            'stale'        => [$staleOutcome->issued === null, $staleOutcome->proposal->reason ?? null, $staleWrote],
            'fresh'        => $committed($freshOutcome->issued),
        ],
        [
            'previews'     => [["shipping:{$shipV}" => [310, 250, 60]], ["shipping:{$shipV}" => [465, 375, 90]]],
            'fingerprints' => true,
            'rendered'     => true,
            'stale'        => [true, 'preview_changed', [0, 0]],
            'fresh'        => $previewed($freshV),
        ]);

    // ══ [I33] A CHARGE WHOSE TAX RATE CHANGED IS NOT CORRECTED WITH MONEY ══
    // §17 (review money#1 and money#2). Invoiced at 6,20/5,00 (24%), the
    // parcel is then edited to a pair no longer consistent with 24%. The
    // proposer refuses it as semantic drift, and the facts name the charge.
    // The 1,00/0,81 reduction at the same rate still credits ([I15]).
    $chargeMismatches = static fn (int $orderId): array => array_values(array_map(
        static fn (object $m): array => [$m->kind, $m->line_type, $m->id_source, $m->order_states, $m->document_states],
        array_filter(
            ReconciliationFacts::forOrder($orderId)->mismatches,
            static fn (object $m): bool => ($m->line_type ?? DocumentHelper::LINE_ITEM) !== DocumentHelper::LINE_ITEM,
        ),
    ));
    $refusalOf = static fn (object $proposal): array => [
        'available' => $proposal->available, 'reason' => $proposal->reason,
        'detail' => $proposal->detail, 'draft' => $proposal->draft,
    ];
    $semanticRefusal = [
        'available' => false, 'reason' => IncrementalCorrection::REASON_SEMANTIC_MISMATCH,
        'detail' => ReconciliationFacts::MISMATCH_TAX_RATE, 'draft' => null,
    ];
    /** An invoiced 6,20/5,00 parcel edited to a new pair; the proposal from the row (or the panel). */
    $reRate = static function (string $arm, float $excl, float $incl, bool $fromPanel = false)
    use ($withCharges, $invoiceWith, $setShipping, $super): array {
        [$orderId, $lineId, $shipId] = $withCharges($arm, 4, ['excl' => 5.00, 'incl' => 6.20], null);
        $invoice = $invoiceWith($orderId, [$lineId => ['selected' => 1, 'quantity' => 4]], ['shipping' => [$shipId]]);
        $setShipping($shipId, $excl, $incl, '13.000');

        return [$orderId, $shipId, IncrementalCorrection::propose($orderId, $fromPanel ? 0 : (int) $invoice->id, $super)];
    };

    [$orderB1, $shipB1, $rateCut] = $reRate('ratecut', 2.74, 3.10);
    $check('[I33a] ★ a gross cut with a rate change (6,20/5,00 at 24% to 3,10/2,74 at 13%) is refused as semantic drift — no credit at the old ratio clears it — and the facts name the parcel',
        ['proposal' => $refusalOf($rateCut), 'mismatches' => $chargeMismatches($orderB1)],
        // Re-authored 2026-10-09 (SHIPPING-VAT fix pass, review F3(c)): the order states the parcel's frozen rate, not its pair.
        ['proposal' => $semanticRefusal, 'mismatches' => [['tax_rate', DocumentHelper::LINE_SHIPPING, $shipB1, '13.000', '24.000']]]);

    [$orderB2, $shipB2, $rateOnly] = $reRate('rateonly', 5.49, 6.20);
    $check('[I33b] ★ a rate change with the same gross (6,20/5,49) is no longer invisible: refused as semantic drift, with the parcel named',
        ['proposal' => $refusalOf($rateOnly), 'mismatches' => $chargeMismatches($orderB2)],
        ['proposal' => $semanticRefusal, 'mismatches' => [['tax_rate', DocumentHelper::LINE_SHIPPING, $shipB2, '13.000', '24.000']]]);

    [$orderB3, $shipB3, $rateUp] = $reRate('rateup', 8.23, 9.30, true);
    $check('[I33c] ★ a raise with a rate change (9,30/8,23) proposes no sales line with net above gross and a negative VAT: it is refused as semantic drift',
        ['proposal' => $refusalOf($rateUp), 'mismatches' => $chargeMismatches($orderB3)],
        ['proposal' => $semanticRefusal, 'mismatches' => [['tax_rate', DocumentHelper::LINE_SHIPPING, $shipB3, '13.000', '24.000']]]);

    [$orderB4, $lineB4, , $feeB4] = $withCharges('feerate', 4, null, ['excl' => 2.00, 'rate' => 13.0, 'tax' => 0.26, 'incl' => 2.26]);
    $invoiceB4 = $invoiceWith($orderB4, [$lineB4 => ['selected' => 1, 'quantity' => 4]], ['fees' => [$feeB4]]);
    $db->setQuery("UPDATE `{$p}alfa_order_contributions` SET tax_rate = 24.000 WHERE id = {$feeB4}")->execute();
    $feeRate = IncrementalCorrection::propose($orderB4, (int) $invoiceB4->id, $super);
    $check('[I33d] ★ a fee whose stored rate changed (13% to 24%) is refused as semantic drift, with the fee named',
        ['proposal' => $refusalOf($feeRate), 'mismatches' => $chargeMismatches($orderB4)],
        ['proposal' => $semanticRefusal, 'mismatches' => [['tax_rate', DocumentHelper::LINE_FEE, $feeB4, '24.000', '13.000']]]);

    // ══ [I25] THE SOURCE CONTRACT ══════════════════════════════════════════
    $template = $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/edit_correction.php');
    $proposer = $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/IncrementalCorrection.php');
    $reasons = array_filter(
        (new \ReflectionClass(IncrementalCorrection::class))->getConstants(),
        static fn (string $name): bool => str_starts_with($name, 'REASON_'),
        ARRAY_FILTER_USE_KEY,
    );
    $untexted = array_values(array_filter(
        $reasons,
        static fn (string $reason): bool => Text::_('COM_ALFA_CORRECTION_REASON_' . strtoupper($reason))
            === 'COM_ALFA_CORRECTION_REASON_' . strtoupper($reason),
    ));

    $check('[I25] the whole-charge disclosure is retired for the unabsorbed notice, the preview prints at its own frozen scale, the proposer asks no float tolerance, and every refusal it can give has its text',
        [
            'no_unexpressed_reader' => !str_contains($proposer, 'unexpressedChargeDrift'),
            'no_unexpressed_notice' => !str_contains($template, 'UNEXPRESSED_CHARGES'),
            'names_unabsorbed'      => str_contains($template, 'COM_ALFA_CORRECTION_UNABSORBED_CHARGES'),
            'frozen_scale'          => str_contains($template, '(int) $preview->currency_scale'),
            'no_fixed_decimals'     => !preg_match('/number_format\([^;]*?,\s*2\s*,/', $template),
            'no_float_tolerance'    => !preg_match('/0\.0{4,}\d/', $proposer),
            'untexted_reasons'      => $untexted,
        ],
        [
            'no_unexpressed_reader' => true,
            'no_unexpressed_notice' => true,
            'names_unabsorbed'      => true,
            'frozen_scale'          => true,
            'no_fixed_decimals'     => true,
            'no_float_tolerance'    => true,
            'untexted_reasons'      => [],
        ]);

    // ══ [I35] OPPOSITE DRIFT ON TWO LINES OF ONE POOL ═════════════════════
    // Owner ruling 2026-09-24: a document claims a line, never a pool. Line A
    // is cut from 3 units to 2 and line B raised from 2 to 3 after both were
    // invoiced in full, at the same price, so the items pool still balances.
    // The facts must say A over-claims; the proposer must offer A's credit
    // and B's additional invoice, each for its own line and nothing else.
    $addressOpp = (object) [
        'id_user' => 0,
        'name'    => "Incremental opposite {$run}",
        'email'   => 'incremental.opposite.' . $run . '@example.test',
    ];
    $db->insertObject('#__alfa_user_info', $addressOpp, 'id');
    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $addressOpp->id);

    $oppositeLine = static fn (string $name, int $qty): array => [
        'id_item'              => $itemId,
        'quantity'             => $qty,
        'name'                 => json_encode(['en_gb' => $name], JSON_UNESCAPED_UNICODE),
        'sku'                  => 'ICR-OPP-' . $run,
        'unit_price_tax_excl'  => 10.00,
        'unit_price_tax_incl'  => 12.40,
        'total_price_tax_excl' => 10.00 * $qty,
        'total_price_tax_incl' => 12.40 * $qty,
        'tax_rate'             => 24.0,
    ];
    $createdOpp = OrderCreator::create(draft: [
        'id_user'             => 0,
        'customer_name'       => (string) $addressOpp->name,
        'customer_email'      => (string) $addressOpp->email,
        'customer_is_guest'   => 1,
        'id_order_status'     => $quietStatus,
        'id_address_delivery' => (int) $addressOpp->id,
        'id_address_invoice'  => (int) $addressOpp->id,
        'source'              => 'admin',
        'created_by'          => 0,
        'actor_name'          => 'Incremental correction suite',
        'deduct_stock'        => false,
        'lines'               => [$oppositeLine('Opposite A', 3), $oppositeLine('Opposite B', 2)],
    ]);
    $orderO = (int) $createdOpp->orderId;
    $state['orders'][] = FixtureIds::id('alfa_orders', $orderO);
    [$lineA, $lineB] = array_map('intval', $createdOpp->lineIds);

    $invoiceO = DocumentIssuer::issue([
        'doc_type'  => $fxSales,
        'id_order'  => $orderO,
        'id_series' => $salesSeries,
        'language'  => $language,
        'lines'     => OrderItemLines::buildSalesLines(
            orderId: $orderO, docType: $fxSales,
            picks: [$lineA => ['selected' => 1, 'quantity' => 3], $lineB => ['selected' => 1, 'quantity' => 2]], language: $language,
        ),
    ], true, false);
    $state['documents'][] = FixtureIds::id('alfa_documents', (int) $invoiceO->id);

    $setQuantity($lineA, 2, 10.00, 12.40);
    $setQuantity($lineB, 3, 10.00, 12.40);

    $factsO = ReconciliationFacts::forOrder($orderO);
    $itemPoolO = $factsO->coverage->sales->pools->items;

    $check('[I35a] ★ A cut by one unit and B raised by one: the items pool balances (FULL, 0,00 left) and the order STILL needs reconciliation, naming line A — and the panel offers the correction',
        [
            'pool'      => [$itemPoolO->state, $minor((float) $itemPoolO->remaining)],
            'needs'     => $factsO->needs_reconciliation,
            'reasons'   => $factsO->reconciliation_reasons,
            'anomalies' => array_map(static fn (object $m): array => [$m->source, $m->label], $itemPoolO->anomalies ?? []),
            'panel'     => $reviewOffered($orderO),
        ],
        [
            'pool'      => [ReconciliationFacts::STATE_FULL, 0],
            'needs'     => true,
            'reasons'   => ['member_over_claimed:sales.items'],
            'anomalies' => [[$lineA, 'Opposite A']],
            'panel'     => 'offered',
        ]);

    // From the invoice: A's extra unit is credited, and only A's.
    $creditO = IncrementalCorrection::propose($orderO, (int) $invoiceO->id, $super);
    $fromPanelO = IncrementalCorrection::propose($orderO, 0, $super);

    $check('[I35b] ★ from the invoice the proposer credits EXACTLY A\'s one unit (12,40) and nothing of B; from the panel it asks for the document to correct, as any negative drift does',
        [
            'direction' => $creditO->direction,
            'lines'     => $proposed($creditO),
            'panel'     => [$fromPanelO->reason, $fromPanelO->direction],
        ],
        [
            'direction' => IncrementalCorrection::DIRECTION_NEGATIVE,
            'lines'     => ["item:{$lineA}" => [1240, 1000, 240]],
            'panel'     => [IncrementalCorrection::REASON_NO_SOURCE, IncrementalCorrection::DIRECTION_NEGATIVE],
        ]);

    $creditIssuedO = IncrementalCorrection::issue($orderO, (int) $invoiceO->id, $creditO->fingerprint, $super);

    if ($creditIssuedO->issued !== null) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $creditIssuedO->issued->id);
    }

    $factsO2 = ReconciliationFacts::forOrder($orderO);
    $positiveO = IncrementalCorrection::propose($orderO, 0, $super);

    $check('[I35c] ★ once A is credited the defect is gone (A FULL, B an ordinary gap), and the proposer now offers an additional invoice for EXACTLY B\'s one unit (12,40)',
        [
            'issued'    => $creditIssuedO->issued !== null,
            'needs'     => $factsO2->needs_reconciliation,
            'members'   => array_map(static fn (object $m): array => [$m->source, $m->state], $factsO2->coverage->sales->pools->items->members ?? []),
            'direction' => $positiveO->direction,
            'doc_type'  => $positiveO->draft['doc_type'] ?? null,
            'lines'     => $proposed($positiveO),
        ],
        [
            'issued'    => true,
            'needs'     => false,
            'members'   => [[$lineA, ReconciliationFacts::STATE_FULL], [$lineB, ReconciliationFacts::STATE_PARTIAL]],
            'direction' => IncrementalCorrection::DIRECTION_POSITIVE,
            'doc_type'  => $fxSales,
            'lines'     => ["item:{$lineB}" => [1240, 1000, 240]],
        ]);

    $positiveIssuedO = IncrementalCorrection::issue($orderO, 0, $positiveO->fingerprint, $super);

    if ($positiveIssuedO->issued !== null) {
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $positiveIssuedO->issued->id);
    }

    $check('[I35d] and after B\'s invoice everything is reconciled: every member FULL, no reason, no drift',
        [
            'issued'   => $positiveIssuedO->issued !== null,
            'proposal' => IncrementalCorrection::propose($orderO, (int) $invoiceO->id, $super)->reason,
        ] + $settled($orderO, ['items']),
        [
            'issued'               => true,
            'proposal'             => IncrementalCorrection::REASON_NO_DRIFT,
            'needs_reconciliation' => false,
            'items'                => ReconciliationFacts::STATE_FULL,
        ]);

    // ══ [I40]–[I50] DISCOUNT DRIFT ═════════════════════════════════════════
    // Owner ruling 2026-09-24: a coupon added or raised after invoicing is money
    // the documents over-charge (a credit GRANTS it), one cut or removed is
    // money they under-charge (another sales document REVERSES it). Sized from
    // the rule's STORED value and the documents' stored discount lines; split
    // by VAT on the stored allocation; tax or non-additive changes refused.
    $addOrderRule = static function (int $orderId, float $incl, float $excl) use ($db, $run): int {
        $row = (object) [
            'id_order' => $orderId, 'id_cart_rule' => 0, 'name' => 'ICR-COUPON-' . $run, 'code' => 'ICR-COUPON-' . $run,
            'value_tax_excl' => $excl, 'value_tax' => round($incl - $excl, 2), 'value_tax_incl' => $incl,
            'discount_class' => 'order', 'free_shipping' => 0, 'deleted' => 0,
        ];
        $db->insertObject('#__alfa_order_cart_rule', $row, 'id_order_cart_rule');

        return (int) $row->id_order_cart_rule;
    };
    $setRule = static function (int $ruleId, float $incl, float $excl, int $deleted = 0) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_cart_rule` SET value_tax_incl = {$incl}, value_tax_excl = {$excl}, value_tax = "
            . round($incl - $excl, 2) . ", deleted = {$deleted} WHERE id_order_cart_rule = {$ruleId}"
        )->execute();
    };
    $discountFacts = static function (int $orderId): array {
        $facts = ReconciliationFacts::forOrder($orderId);

        return ['state' => $facts->coverage->sales->pools->discounts->state, 'needs' => $facts->needs_reconciliation];
    };
    $netIsOrder = static fn (int $orderId): array => [$documentsNet($orderId), $minor(OrderTotalHelper::getOrderTotal($orderId)->getAmount())];
    $issueCorrection = static function (int $orderId, int $sourceId, object $proposal) use ($super, &$state): ?object {
        $result = IncrementalCorrection::issue($orderId, $sourceId, $proposal->fingerprint, $super);

        if ($result->issued !== null) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $result->issued->id);
        }

        return $result->issued;
    };
    $withRule = static fn (int $ruleId): array => ['shipping' => [], 'fees' => [], 'rules' => [$ruleId]];

    // ── [I40] a coupon ADDED after the goods were invoiced in full ──────────
    [$orderCA, $lineCA] = $makeOrder('couponadded', 4, 10.00, 12.40, 24.0);
    $invoiceCA = $invoiceAll($orderCA, $lineCA, 4);
    $ruleCA = $addOrderRule($orderCA, 6.20, 5.00);
    $factsCA = $discountFacts($orderCA);
    $grantCA = IncrementalCorrection::propose($orderCA, (int) $invoiceCA->id, $super);

    $check('[I40] ★ a coupon ADDED after the goods were invoiced in full: the facts read the discounts OVER, and the proposer credits exactly the 6,20 coupon as a discount GRANT on the invoice\'s goods (5,00 net at 24%) — no item line manufactured',
        [
            'facts'     => $factsCA,
            'direction' => $grantCA->direction,
            'doc_type'  => $grantCA->draft['doc_type'] ?? null,
            'corrects'  => (int) ($grantCA->draft['id_corrects'] ?? 0),
            'lines'     => $proposed($grantCA),
        ],
        [
            'facts'     => ['state' => ReconciliationFacts::STATE_OVER, 'needs' => true],
            'direction' => IncrementalCorrection::DIRECTION_NEGATIVE,
            'doc_type'  => $fxCredit,
            'corrects'  => (int) $invoiceCA->id,
            'lines'     => ["adjustment:{$ruleCA}" => [620, 500, 120]],
        ]);

    $grantDocCA = $issueCorrection($orderCA, (int) $invoiceCA->id, $grantCA);

    $check('[I40b] ★ issued, the grant is the previewed document line for line (read through the second connection), the documents net what the order totals, the facts read reconciled and no drift is left',
        [
            'same'     => $committed($grantDocCA) === $previewed($grantCA),
            'net'      => $netIsOrder($orderCA),
            'facts'    => $discountFacts($orderCA),
            'proposal' => IncrementalCorrection::propose($orderCA, (int) $invoiceCA->id, $super)->reason,
        ],
        [
            'same'     => true,
            'net'      => [4340, 4340],
            'facts'    => ['state' => ReconciliationFacts::STATE_FULL, 'needs' => false],
            'proposal' => IncrementalCorrection::REASON_NO_DRIFT,
        ]);

    // ── [I41]/[I42] a coupon RAISED, then raised again ───────────────────────
    [$orderCI, $lineCI] = $makeOrder('couponraised', 4, 10.00, 12.40, 24.0);
    $ruleCI = $addOrderRule($orderCI, 3.72, 3.00);
    $invoiceCI = $invoiceWith($orderCI, [$lineCI => ['selected' => 1, 'quantity' => 4]], $withRule($ruleCI));
    $setRule($ruleCI, 6.20, 5.00);
    $raiseCI = IncrementalCorrection::propose($orderCI, (int) $invoiceCI->id, $super);

    $check('[I41] ★ a coupon RAISED from 3,72 to 6,20 after invoicing: exactly the 2,48 difference is granted, on the invoice\'s own discount line (2,00 net)',
        ['invoiced' => $minor((float) $invoiceCI->total_tax_incl), 'direction' => $raiseCI->direction, 'lines' => $proposed($raiseCI)],
        ['invoiced' => 4588, 'direction' => IncrementalCorrection::DIRECTION_NEGATIVE, 'lines' => ["adjustment:{$ruleCI}" => [248, 200, 48]]]);

    $raiseDocCI = $issueCorrection($orderCI, (int) $invoiceCI->id, $raiseCI);
    $setRule($ruleCI, 7.44, 6.00);
    $againCI = IncrementalCorrection::propose($orderCI, (int) $invoiceCI->id, $super);

    $check('[I42] ★ the prior grant is respected: raised again to 7,44, only the new 1,24 is granted — not 3,72 — and once issued the documents net what the order totals',
        [
            'first'  => $raiseDocCI !== null,
            'lines'  => $proposed($againCI),
            'second' => $issueCorrection($orderCI, (int) $invoiceCI->id, $againCI) !== null,
            'net'    => $netIsOrder($orderCI),
            'facts'  => $discountFacts($orderCI),
        ],
        [
            'first'  => true,
            'lines'  => ["adjustment:{$ruleCI}" => [124, 100, 24]],
            'second' => true,
            'net'    => [4216, 4216],
            'facts'  => ['state' => ReconciliationFacts::STATE_FULL, 'needs' => false],
        ]);

    // ── [I43] a coupon CUT, and [I43b] REMOVED: positive drift ─────────────
    [$orderCR, $lineCR] = $makeOrder('couponcut', 4, 10.00, 12.40, 24.0);
    $ruleCR = $addOrderRule($orderCR, 6.20, 5.00);
    $invoiceCR = $invoiceWith($orderCR, [$lineCR => ['selected' => 1, 'quantity' => 4]], $withRule($ruleCR));
    $setRule($ruleCR, 3.72, 3.00);
    $factsCR = $discountFacts($orderCR);
    $cutCR = IncrementalCorrection::propose($orderCR, 0, $super);

    $check('[I43] ★ a coupon CUT from 6,20 to 3,72 after invoicing is POSITIVE drift: the facts read a gap (PARTIAL, nothing to reconcile), and the proposer offers another ORDINARY sales document reversing exactly 2,48 of the discount (2,00 net)',
        [
            'facts'     => $factsCR,
            'direction' => $cutCR->direction,
            'doc_type'  => $cutCR->draft['doc_type'] ?? null,
            'corrects'  => \array_key_exists('id_corrects', (array) $cutCR->draft),
            'lines'     => $proposed($cutCR),
        ],
        [
            'facts'     => ['state' => ReconciliationFacts::STATE_PARTIAL, 'needs' => false],
            'direction' => IncrementalCorrection::DIRECTION_POSITIVE,
            'doc_type'  => $fxSales,
            'corrects'  => false,
            'lines'     => ["adjustment:{$ruleCR}" => [248, 200, 48]],
        ]);

    $cutDocCR = $issueCorrection($orderCR, 0, $cutCR);

    $check('[I43a] issued, the reversal is the previewed document, the documents net what the order totals and nothing is left',
        [
            'same'     => $committed($cutDocCR) === $previewed($cutCR),
            'net'      => $netIsOrder($orderCR),
            'facts'    => $discountFacts($orderCR),
            'proposal' => IncrementalCorrection::propose($orderCR, 0, $super)->reason,
        ],
        [
            'same'     => true,
            'net'      => [4588, 4588],
            'facts'    => ['state' => ReconciliationFacts::STATE_FULL, 'needs' => false],
            'proposal' => IncrementalCorrection::REASON_NO_DRIFT,
        ]);

    [$orderCD, $lineCD] = $makeOrder('couponremoved', 4, 10.00, 12.40, 24.0);
    $ruleCD = $addOrderRule($orderCD, 3.72, 3.00);
    $invoiceCD = $invoiceWith($orderCD, [$lineCD => ['selected' => 1, 'quantity' => 4]], $withRule($ruleCD));
    $setRule($ruleCD, 3.72, 3.00, 1);
    $removedCD = IncrementalCorrection::propose($orderCD, 0, $super);
    $removedDocCD = $issueCorrection($orderCD, 0, $removedCD);

    $check('[I43b] a coupon REMOVED from the order after invoicing: the whole 3,72 is reversed on another sales document, and the documents then net the full 49,60 the order totals',
        ['lines' => $proposed($removedCD), 'issued' => $removedDocCD !== null, 'net' => $netIsOrder($orderCD)],
        ['lines' => ["adjustment:{$ruleCD}" => [372, 300, 72]], 'issued' => true, 'net' => [4960, 4960]]);

    // ── [I44]/[I45] a multi-line, multi-rate coupon, and one minor unit ─────
    $addressML = (object) ['id_user' => 0, 'name' => "Incremental multirate {$run}", 'email' => 'incremental.multirate.' . $run . '@example.test'];
    $db->insertObject('#__alfa_user_info', $addressML, 'id');
    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $addressML->id);
    $rateLine = static fn (string $name, float $incl, float $rate): array => [
        'id_item' => $itemId, 'quantity' => 2, 'name' => json_encode(['en_gb' => $name], JSON_UNESCAPED_UNICODE),
        'sku' => 'ICR-ML-' . $run, 'unit_price_tax_excl' => 10.00, 'unit_price_tax_incl' => $incl,
        'total_price_tax_excl' => 20.00, 'total_price_tax_incl' => $incl * 2, 'tax_rate' => $rate,
    ];
    $createdML = OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => (string) $addressML->name, 'customer_email' => (string) $addressML->email,
        'customer_is_guest' => 1, 'id_order_status' => $quietStatus, 'id_address_delivery' => (int) $addressML->id,
        'id_address_invoice' => (int) $addressML->id, 'source' => 'admin', 'created_by' => 0,
        'actor_name' => 'Incremental correction suite', 'deduct_stock' => false,
        'lines' => [$rateLine('At 24', 12.40, 24.0), $rateLine('At 13', 11.30, 13.0), $rateLine('At 6', 10.60, 6.0)],
    ]);
    $orderML = (int) $createdML->orderId;
    $state['orders'][] = FixtureIds::id('alfa_orders', $orderML);
    $linesML = array_map('intval', $createdML->lineIds);
    $ruleML = $addOrderRule($orderML, 6.86, 6.00);
    $invoiceML = $invoiceWith(
        $orderML,
        array_fill_keys($linesML, ['selected' => 1, 'quantity' => 2]),
        $withRule($ruleML),
    );
    // Raised to 10,00: the net at the rule's documented ratio (6,00 / 6,86) is 8,75.
    $setRule($ruleML, 10.00, 8.75);
    $grantML = IncrementalCorrection::propose($orderML, (int) $invoiceML->id, $super);
    $partsML = array_map(
        static fn (object $line): array => [number_format((float) $line->tax_rate, 3, '.', ''), $minor($line->total_tax_incl), $minor($line->total_tax_excl)],
        $grantML->preview->lines ?? [],
    );
    usort($partsML, static fn (array $a, array $b): int => (float) $b[0] <=> (float) $a[0]);
    $grantDocML = $issueCorrection($orderML, (int) $invoiceML->id, $grantML);

    // Re-worded 2026-10-06 (FLOAT-TOTALS fix pass, review R1): a grant is
    // spread over the invoice's own buckets by the one allocation rule
    // (Money::allocateByRatios(), cumulative targets); the figures stand.
    $check('[I44] ★ a coupon spread over three VAT rates (6,86 invoiced as 2,48 / 2,26 / 2,12) raised to 10,00: the 3,14 grant follows the invoice\'s own split by the one allocation rule — 1,14 / 1,03 / 0,97 — sums EXACTLY, and closes the order to the cent',
        [
            'parts' => $partsML,
            'sum'   => array_sum(array_column($partsML, 1)),
            'net'   => $netIsOrder($orderML),
            'facts' => $discountFacts($orderML),
        ],
        [
            'parts' => [['24.000', 114, 92], ['13.000', 103, 91], ['6.000', 97, 92]],
            'sum'   => 314,
            'net'   => [5860, 5860],
            'facts' => ['state' => ReconciliationFacts::STATE_FULL, 'needs' => false],
        ]);

    // One minor unit more, on 10,01 (net 8,76 at the same ratio).
    $setRule($ruleML, 10.01, 8.76);
    $unitML = IncrementalCorrection::propose($orderML, (int) $invoiceML->id, $super);
    $unitDocML = $issueCorrection($orderML, (int) $invoiceML->id, $unitML);

    // Re-authored 2026-10-06 (FLOAT-TOTALS fix pass, review R1): the unit
    // lands where the one rule's cumulative target first reaches it, over the
    // invoice's 2,48 / 2,26 / 2,12: round(0,01 x 2,48 / 6,86) is nothing,
    // round(0,01 x 4,74 / 6,86) is 0,01, so the 13% bucket. The largest
    // remainder gave it to 24%.
    $check('[I45] ★ one minor unit: a 0,01 raise is granted as ONE line of 0,01 on the bucket where the one allocation rule\'s cumulative target first reaches it (13%), never spread into nothing — and the order closes exactly',
        [
            'lines'  => array_map(static fn (object $l): array => [number_format((float) $l->tax_rate, 3, '.', ''), $minor($l->total_tax_incl)], $unitML->preview->lines ?? []),
            'issued' => $unitDocML !== null,
            'net'    => $netIsOrder($orderML),
        ],
        ['lines' => [['13.000', 1]], 'issued' => true, 'net' => [5859, 5859]]);

    // ── [I46] an incompatible tax semantic, and [I46b] goods already credited ─
    [$orderTX, $lineTX] = $makeOrder('coupontax', 4, 10.00, 12.40, 24.0);
    $ruleTX = $addOrderRule($orderTX, 3.72, 3.00);
    $invoiceTX = $invoiceWith($orderTX, [$lineTX => ['selected' => 1, 'quantity' => 4]], $withRule($ruleTX));
    $documentsBeforeTX = $documentsOf($orderTX);
    // Raised to 6,20 with a net (5,49) its documented 24% cannot produce.
    $setRule($ruleTX, 6.20, 5.49);
    $taxTX = IncrementalCorrection::propose($orderTX, (int) $invoiceTX->id, $super);

    $check('[I46] ★ a coupon raised with a net its documented tax cannot produce (6,20 / 5,49 at 24%) is NOT corrected with money: refused as not additive, named with its cause, and nothing is issued — while the facts still show the drift',
        [
            'reason'   => $taxTX->reason,
            'blocked'  => array_map(static fn (object $b): array => [$b->id, $b->reason], $taxTX->blocked_discounts ?? []),
            'facts'    => $discountFacts($orderTX),
            'issued'   => $documentsOf($orderTX) - $documentsBeforeTX,
        ],
        [
            'reason'   => 'discount_not_additive', // the stored reason code
            'blocked'  => [[$ruleTX, 'tax_changed']],
            'facts'    => ['state' => ReconciliationFacts::STATE_OVER, 'needs' => true],
            'issued'   => 0,
        ]);

    [$orderGC, $lineGC] = $makeOrder('coupongoods', 4, 10.00, 12.40, 24.0);
    $ruleGC = $addOrderRule($orderGC, 4.96, 4.00);
    $invoiceGC = $invoiceWith($orderGC, [$lineGC => ['selected' => 1, 'quantity' => 4]], $withRule($ruleGC));
    $setQuantity($lineGC, 3, 10.00, 12.40);
    $unitGC = IncrementalCorrection::propose($orderGC, (int) $invoiceGC->id, $super);
    $unitDocGC = $issueCorrection($orderGC, (int) $invoiceGC->id, $unitGC);
    $factsAfterUnitGC = $discountFacts($orderGC);
    $setRule($ruleGC, 7.44, 6.00);
    $blockedGC = IncrementalCorrection::propose($orderGC, (int) $invoiceGC->id, $super);

    $check('[I46b] ★ once goods were credited (one unit, with its share of the coupon) the discount\'s share of the goods kept is stored nowhere: the credit left the discount reconciled, and a later raise is refused as not additive rather than guessed',
        [
            'unit_credit' => $unitDocGC !== null,
            'after_unit'  => $factsAfterUnitGC,
            'reason'      => $blockedGC->reason,
            'blocked'     => array_map(static fn (object $b): array => [$b->id, $b->reason], $blockedGC->blocked_discounts ?? []),
        ],
        [
            'unit_credit' => true,
            'after_unit'  => ['state' => ReconciliationFacts::STATE_FULL, 'needs' => false],
            'reason'      => 'discount_not_additive',
            'blocked'     => [[$ruleGC, 'goods_credited']],
        ]);

    // ── [I47] half the goods invoiced: a coupon is not yet drift ───────────
    [$orderHP, $lineHP] = $makeOrder('couponhalf', 4, 10.00, 12.40, 24.0);
    $ruleHP = $addOrderRule($orderHP, 4.96, 4.00);
    $invoiceWith($orderHP, [$lineHP => ['selected' => 1, 'quantity' => 2]], $withRule($ruleHP));
    $setRule($ruleHP, 7.44, 6.00);
    $halfHP = IncrementalCorrection::propose($orderHP, 0, $super);

    $check('[I47] with half the goods still to invoice, a raised coupon is not drift to credit: the rest of it lands on the invoice of the rest of the goods — the proposer offers that invoice, carrying the raised discount',
        [
            'facts'     => $discountFacts($orderHP),
            'direction' => $halfHP->direction,
            'lines'     => $proposed($halfHP),
        ],
        [
            'facts'     => ['state' => ReconciliationFacts::STATE_PARTIAL, 'needs' => false],
            'direction' => IncrementalCorrection::DIRECTION_POSITIVE,
            'lines'     => ["adjustment:{$ruleHP}" => [-496, -400, -96], "item:{$lineHP}" => [2480, 2000, 480]],
        ]);

    // ── [I48] preview == issue, for a grant and a reversal ─────────────────
    $check('[I48] preview == issue for both directions: the grant and the reversal committed are, line for line and in their totals, the documents previewed',
        ['grant' => $committed($raiseDocCI) === $previewed($raiseCI), 'reversal' => $committed($removedDocCD) === $previewed($removedCD)],
        ['grant' => true, 'reversal' => true]);

    // ── [I49] the issuer's ceilings, fed forged drafts ─────────────────────
    $forgedDiscount = static function (string $docType, int $orderId, int $correctsId, int $ruleId, float $incl, float $excl) use ($language): string {
        $draft = [
            'doc_type' => $docType, 'id_order' => $orderId, 'id_series' => DocumentHelper::defaultSeriesId($docType), 'language' => $language,
            'lines' => [[
                'line_type' => DocumentHelper::LINE_ADJUSTMENT, 'id_order_item' => null, 'id_source' => $ruleId,
                'name' => 'Forged discount', 'quantity' => 1, 'unit_price_tax_excl' => $excl, 'unit_price_tax_incl' => $incl,
                'tax_rate' => 24.0, 'total_tax_excl' => $excl, 'total_tax_incl' => $incl,
            ]],
        ];

        if ($correctsId > 0) {
            $draft['id_corrects'] = $correctsId;
        }

        return (string) DocumentIssuer::preview($draft)->reason;
    };

    $check('[I49] ★ the issuer caps every grant and reversal itself: one minor unit more discount than the order gives is refused, one minor unit more reversal than documents gave beyond it is refused, and a grant on a discount the order does not give is refused',
        [
            'grant_over'    => str_contains($forgedDiscount($fxCredit, $orderCA, (int) $invoiceCA->id, $ruleCA, 0.01, 0.01), 'a credit grants only discount no document gives yet'),
            'reversal_over' => str_contains($forgedDiscount($fxSales, $orderCR, 0, $ruleCR, 0.01, 0.01), 'charges back only discount the order no longer gives'),
            'foreign_rule'  => str_contains($forgedDiscount($fxCredit, $orderCA, (int) $invoiceCA->id, $ruleCI, 1.00, 0.81), 'names no discount order'),
        ],
        ['grant_over' => true, 'reversal_over' => true, 'foreign_rule' => true]);

    // ── [I50] a later return takes back its share of a GRANTED coupon ──────
    $returnLinesCA = DocumentDraft::lines(
        orderId:     $orderCA,
        docType:     $fxCredit,
        picks:       [$lineCA => ['selected' => 1, 'quantity' => 1]],
        chargePicks: ['shipping' => [], 'fees' => [], 'rules' => []],
        correctsId:  (int) $invoiceCA->id,
        language:    $language,
    );

    $check('[I50] ★ the granted coupon is discount the invoice now carries: a later credit of one unit of four takes back its share with it — 1,55 of the 6,20 — as it would had the coupon been invoiced',
        $bySource(array_map(static fn (array $line): object => (object) ($line + ['tax_amount' => $line['total_tax_incl'] - $line['total_tax_excl']]), $returnLinesCA)),
        ["adjustment:{$ruleCA}" => [-155, -125, -30], "item:{$lineCA}" => [1240, 1000, 240]]);

    // ── [I51] a granted coupon is never claimed again by a later invoice ────
    // Order CA's 6,20 coupon was granted by a credit note ([I40]). A fifth unit
    // added afterwards is invoiced on its own: the discount is documented
    // already, so the new invoice carries the unit and no discount at all.
    $setQuantity($lineCA, 5, 10.00, 12.40);
    $fifthCA = IncrementalCorrection::propose($orderCA, 0, $super);

    $check('[I51] ★ a unit added after the coupon was GRANTED is invoiced without the coupon: the grant is discount the documents already give, and no later sales document claims it again',
        ['direction' => $fifthCA->direction, 'lines' => $proposed($fifthCA)],
        ['direction' => IncrementalCorrection::DIRECTION_POSITIVE, 'lines' => ["item:{$lineCA}" => [1240, 1000, 240]]]);

    // ══ [I52]–[I57] THE BUYER ON A PROPOSED CORRECTION ═════════════════════
    // Owner ruling 2026-09-24: a credit is made out to the corrected document's
    // FROZEN buyer and is not edited on this path; an additional sales document
    // to the order's buyer as it stands at preview, resolved as a hand-issued
    // one is (OrderIdentity::buyer()) — never an earlier document's. The buyer
    // previewed is the buyer frozen; one the type's requirements are not met
    // by is named, and nothing is issued.
    $frozenBuyer = [
        'buyer_name'       => "ICR Frozen Buyer {$run}",
        'buyer_vat_number' => 'EL123456789',
        'buyer_tax_office' => 'ΔΟΥ Α Αθηνών',
        'buyer_activity'   => 'Retail',
        'buyer_country'    => 'GR',
        'buyer_email'      => "icr.frozen.{$run}@example.test",
        'buyer_address'    => ['street' => 'Frozen', 'number' => '7', 'city' => 'Αθήνα', 'zip' => '10431'],
    ];
    /** Invoice the whole order, made out to the given buyer. */
    $invoiceTo = static function (int $orderId, int $lineId, float $qty, array $buyer)
    use ($fxSales, $salesSeries, $language, &$state): object {
        $document = DocumentIssuer::issue($buyer + [
            'doc_type'  => $fxSales,
            'id_order'  => $orderId,
            'id_series' => $salesSeries,
            'language'  => $language,
            'lines'     => OrderItemLines::buildSalesLines(
                orderId: $orderId, docType: $fxSales,
                picks: [$lineId => ['selected' => 1, 'quantity' => $qty]], language: $language,
            ),
        ], true, false);
        $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

        return $document;
    };
    /** A header's buyer, every column, as committed — read through the second connection. */
    $headerBuyer = static fn (?object $document): array => $document === null ? [] : $oracle->setQuery(
        "SELECT buyer_name, buyer_vat_number, buyer_tax_office, buyer_activity, buyer_country, buyer_email, buyer_address
           FROM `{$p}alfa_documents` WHERE id = " . (int) $document->id
    )->loadAssoc();
    $documentCount = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = {$orderId}"
    )->loadResult();

    // ── [I52] a credit takes the corrected document's frozen buyer ──────────
    [$orderBN, $lineBN] = $makeOrder('buyerneg', 4, 10.00, 12.40, 24.0);
    $invoiceBN = $invoiceTo($orderBN, $lineBN, 4, $frozenBuyer);
    $setQuantity($lineBN, 3, 10.00, 12.40);
    $creditBN = IncrementalCorrection::propose($orderBN, (int) $invoiceBN->id, $super);

    $check('[I52] ★ a proposed CREDIT is made out to the corrected invoice\'s frozen buyer — all seven columns, the tax ID, country and address with them — and not to the order\'s customer',
        [
            'direction' => $creditBN->direction,
            'preview'   => $creditBN->preview->buyer ?? null,
            'not_order' => ($creditBN->preview->buyer['buyer_name'] ?? '') !== "Incremental buyerneg {$run}",
        ],
        [
            'direction' => IncrementalCorrection::DIRECTION_NEGATIVE,
            'preview'   => $headerBuyer($invoiceBN),
            'not_order' => true,
        ]);

    $creditDocBN = $issueCorrection($orderBN, (int) $invoiceBN->id, $creditBN);

    $check('[I52b] ★ issued, the credit note\'s header carries the source\'s buyer column for column, as committed',
        $headerBuyer($creditDocBN),
        $headerBuyer($invoiceBN));

    // ── [I53] an additional invoice takes the order's buyer, now ────────────
    [$orderBP, $lineBP] = $makeOrder('buyerpos', 2, 10.00, 12.40, 24.0);
    $invoiceBP = $invoiceTo($orderBP, $lineBP, 2, $frozenBuyer);
    $setQuantity($lineBP, 3, 10.00, 12.40);
    $extraBP = IncrementalCorrection::propose($orderBP, 0, $super);
    $orderBuyerBP = OrderIdentity::buyer(OrderIdentity::loadOrder($orderBP));

    $check('[I53] ★ a proposed ADDITIONAL INVOICE is made out to the order\'s buyer as OrderIdentity resolves it for a hand-issued document — never the earlier invoice\'s, whose tax ID, country and address it does not borrow',
        [
            'direction' => $extraBP->direction,
            'preview'   => $extraBP->preview->buyer ?? null,
        ],
        [
            'direction' => IncrementalCorrection::DIRECTION_POSITIVE,
            'preview'   => [
                'buyer_name'       => $orderBuyerBP['buyer_name'],
                'buyer_vat_number' => '',
                'buyer_tax_office' => '',
                'buyer_activity'   => '',
                'buyer_country'    => '',
                'buyer_email'      => $orderBuyerBP['buyer_email'],
                'buyer_address'    => null,
            ],
        ]);

    $extraDocBP = $issueCorrection($orderBP, 0, $extraBP);

    $check('[I53b] ★ issued, the additional invoice\'s header is the previewed buyer, and it is the order\'s customer — "Incremental buyerpos"',
        ['header' => $headerBuyer($extraDocBP), 'name' => $headerBuyer($extraDocBP)['buyer_name'] ?? null],
        ['header' => $extraBP->preview->buyer, 'name' => "Incremental buyerpos {$run}"]);

    // ── [I54] the buyer previewed is the buyer frozen ───────────────────────
    // The order comes to invoice to details of its own after the preview: the
    // confirmation no longer matches, nothing is issued, and the preview taken
    // again names the invoicee — which is what is then frozen.
    [$orderBC, $lineBC] = $makeOrder('buyerchange', 2, 10.00, 12.40, 24.0);
    $invoiceBC = $invoiceTo($orderBC, $lineBC, 2, $frozenBuyer);
    $setQuantity($lineBC, 3, 10.00, 12.40);
    $staleBC = IncrementalCorrection::propose($orderBC, 0, $super);
    $invoicee = (object) ['id_user' => 0, 'name' => "ICR Invoicee {$run}", 'email' => "icr.invoicee.{$run}@example.test"];
    $db->insertObject('#__alfa_user_info', $invoicee, 'id');
    $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $invoicee->id);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET id_address_invoice = " . (int) $invoicee->id . " WHERE id = {$orderBC}")->execute();
    $refusedBC = IncrementalCorrection::issue($orderBC, 0, $staleBC->fingerprint, $super);
    $freshBC = IncrementalCorrection::propose($orderBC, 0, $super);
    $freshDocBC = $issueCorrection($orderBC, 0, $freshBC);

    $check('[I54] ★ the buyer is part of what was previewed: a buyer changed on the order after the preview refuses the confirmation (preview_changed, nothing issued); previewed again it names the invoicee, and that is the buyer frozen',
        [
            'stale'     => $staleBC->preview->buyer['buyer_name'] ?? null,
            'refused'   => [$refusedBC->issued === null, $refusedBC->proposal->reason],
            'fresh'     => [$freshBC->preview->buyer['buyer_name'] ?? null, $freshBC->preview->buyer['buyer_email'] ?? null],
            'frozen'    => $headerBuyer($freshDocBC),
            'documents' => $documentCount($orderBC),
        ],
        [
            'stale'     => "Incremental buyerchange {$run}",
            'refused'   => [true, IncrementalCorrection::REASON_PREVIEW_CHANGED],
            'fresh'     => ["ICR Invoicee {$run}", "icr.invoicee.{$run}@example.test"],
            'frozen'    => $freshBC->preview->buyer,
            'documents' => 2,
        ]);

    // ── [I55] a buyer the type's requirements are not met by is named ───────
    // requires_buyer_tax_id is flipped on the registry row IN MEMORY only —
    // the row this process already read — so no shop configuration is written.
    // The order holds no tax ID: its additional invoice cannot be made out.
    [$orderBV, $lineBV] = $makeOrder('buyervat', 2, 10.00, 12.40, 24.0);
    $invoiceBV = $invoiceTo($orderBV, $lineBV, 2, $frozenBuyer);
    $setQuantity($lineBV, 3, 10.00, 12.40);
    $invoiceType = DocumentHelper::typeRow($fxSales);
    $creditType = DocumentHelper::typeRow($fxCredit);
    $flagsBefore = [(int) $invoiceType->requires_buyer_tax_id, (int) $creditType->requires_buyer_tax_id];

    try {
        $invoiceType->requires_buyer_tax_id = 1;
        $vatBV = IncrementalCorrection::propose($orderBV, 0, $super);
        $vatIssueBV = IncrementalCorrection::issue($orderBV, 0, '', $super);

        // A credit type that requires one, against a source frozen without it.
        [$orderBW, $lineBW] = $makeOrder('buyervatcredit', 2, 10.00, 12.40, 24.0);
        $invoiceType->requires_buyer_tax_id = 0;
        $invoiceBW = $invoiceAll($orderBW, $lineBW, 2);
        $setQuantity($lineBW, 1, 10.00, 12.40);
        $creditType->requires_buyer_tax_id = 1;
        $vatBW = IncrementalCorrection::propose($orderBW, (int) $invoiceBW->id, $super);
    } finally {
        [$invoiceType->requires_buyer_tax_id, $creditType->requires_buyer_tax_id] = $flagsBefore;
    }

    $check('[I55] ★ an additional invoice of a type that requires a buyer tax ID, on an order that holds none, is REFUSED as buyer_insufficient naming the tax ID — the earlier invoice\'s is not borrowed — and nothing is issued',
        [
            'reason'    => [$vatBV->available, $vatBV->reason, $vatBV->detail, $vatBV->direction],
            'issued'    => [$vatIssueBV->issued === null, $vatIssueBV->proposal->reason],
            'documents' => $documentCount($orderBV),
        ],
        [
            'reason'    => [false, 'buyer_insufficient', 'buyer_vat_number', IncrementalCorrection::DIRECTION_POSITIVE],
            'issued'    => [true, 'buyer_insufficient'],
            'documents' => 1,
        ]);

    $check('[I55b] ★ a credit keeps its source\'s frozen buyer even when that buyer cannot meet the credit type: it is named (name and tax ID missing), never filled in from the order',
        [$vatBW->available, $vatBW->reason, $vatBW->detail, $vatBW->direction],
        [false, 'buyer_insufficient', 'buyer_name, buyer_vat_number', IncrementalCorrection::DIRECTION_NEGATIVE]);

    $check('[I55c] the rule is the type\'s: with the flag as the shop has it, the same additional invoice is proposed, made out to the order\'s buyer',
        [
            'available' => IncrementalCorrection::propose($orderBV, 0, $super)->available,
            'flags'     => [(int) $invoiceType->requires_buyer_tax_id, (int) $creditType->requires_buyer_tax_id],
        ],
        ['available' => true, 'flags' => $flagsBefore]);

    // ── [I56] the buyer is not editable on the correction path ──────────────
    // The confirmation posts the order, the source and the fingerprint — no
    // buyer field is read, so none can be edited in; the draft's buyer is
    // derived server side on every request.
    $controllerCode = $codeOf(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/OrderController.php');
    preg_match('/function issueCorrection\(\).*?\n    }\n/s', $controllerCode, $issueBody);
    // A single request value is read through RequestScalar (RequestScalar::int($input, 'id_order')), or
    // straight off the input.
    preg_match_all('/(?:\$input->get\w*\(|RequestScalar::\w+\(\s*\$input\s*,)\s*\'([a-z_]+)\'/', $issueBody[0] ?? '', $posted);

    $check('[I56] the correction confirmation reads id_order, id_source and the fingerprint — and no buyer field',
        ['posted' => $posted[1] ?? [], 'buyer' => str_contains($issueBody[0] ?? '', 'buyer')],
        ['posted' => ['id_order', 'id_source', 'fingerprint'], 'buyer' => false]);

    // ══ [CA-f4] [I58] A PROPOSED CREDIT READS ONLY THE INVOICE IT CORRECTS ══
    // w14-credit-current-order-fallback A: a drift proposal sizes its picks from
    // the named invoice's own lines, never the order-wide credit pool, and
    // w16-credit-more-than-document-left A asks for a proposal arm on a split
    // line. Both orders have two lines, so this block builds its own.
    /** A disposable order of several lines: [key => [qty, excl, incl, rate]]. */
    $makeOrderLines = static function (string $arm, array $lines) use ($db, $itemId, $quietStatus, $run, &$state): array {
        $address = (object) [
            'id_user' => 0,
            'name'    => "Incremental {$arm} {$run}",
            'email'   => 'incremental.' . strtolower($arm) . '.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $state['userinfo'][] = FixtureIds::id('alfa_user_info', (int) $address->id);

        $rows = [];

        foreach ($lines as $key => [$qty, $excl, $incl, $rate]) {
            $rows[] = [
                'id_item'              => $itemId,
                'quantity'             => $qty,
                'name'                 => json_encode(['en_gb' => "Incremental {$arm} {$key}"], JSON_UNESCAPED_UNICODE),
                'sku'                  => 'ICR-' . strtoupper($arm) . '-' . strtoupper($key) . '-' . $run,
                'unit_price_tax_excl'  => $excl,
                'unit_price_tax_incl'  => $incl,
                'total_price_tax_excl' => round($excl * $qty, 2),
                'total_price_tax_incl' => round($incl * $qty, 2),
                'tax_rate'             => $rate,
            ];
        }

        $created = OrderCreator::create(draft: [
            'id_user'             => 0,
            'customer_name'       => (string) $address->name,
            'customer_email'      => (string) $address->email,
            'customer_is_guest'   => 1,
            'id_order_status'     => $quietStatus,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice'  => (int) $address->id,
            'source'              => 'admin',
            'created_by'          => 0,
            'actor_name'          => 'Incremental correction suite',
            'deduct_stock'        => false,
            'lines'               => $rows,
        ]);

        $state['orders'][] = FixtureIds::id('alfa_orders', (int) $created->orderId);

        return [(int) $created->orderId, array_combine(array_keys($lines), array_map('intval', $created->lineIds))];
    };

    // ── [CA-f4] a proposal on a split line (FX-C12) ─────────────────────────
    // K at 3,33 on one order line of two units, beside M at 10,00. INV-A
    // carries one K and M; INV-B carries the other K. K's line is then cut to
    // nothing: each invoice gives back the one K it charged, never two.
    try {
        [$orderK12, $linesK12] = $makeOrderLines('splitk', ['k' => [2, 3.33, 3.33, 0.0], 'm' => [1, 10.00, 10.00, 0.0]]);
        $invoiceKA = $invoiceWith($orderK12, [$linesK12['k'] => ['selected' => 1, 'quantity' => 1], $linesK12['m'] => ['selected' => 1, 'quantity' => 1]], []);
        $invoiceKB = $invoiceWith($orderK12, [$linesK12['k'] => ['selected' => 1, 'quantity' => 1]], []);
        $setQuantity($linesK12['k'], 0, 3.33, 3.33);
        $splitA = IncrementalCorrection::propose($orderK12, (int) $invoiceKA->id, $super);
        $splitAIssued = $splitA->available
            ? IncrementalCorrection::issue($orderK12, (int) $invoiceKA->id, (string) $splitA->fingerprint, $super)->issued
            : null;

        if ($splitAIssued !== null) {
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $splitAIssued->id);
        }

        $splitB = IncrementalCorrection::propose($orderK12, (int) $invoiceKB->id, $super);

        $check('[CA-f4] ★ a proposal on a split line credits against each invoice the one K it charged: INV-A is offered K × 1 at 3,33 and it lands, then INV-B is offered its K × 1 at 3,33 — never K × 2 against one invoice',
            [
                'against_a' => [$splitA->available, $splitA->reason, $proposed($splitA)],
                'landed'    => $splitAIssued === null ? null : $bySource($committedLines((int) $splitAIssued->id)),
                'against_b' => [$splitB->available, $splitB->reason, $proposed($splitB)],
            ],
            [
                'against_a' => [true, '', ["item:{$linesK12['k']}" => [333, 333, 0]]],
                'landed'    => ["item:{$linesK12['k']}" => [333, 333, 0]],
                'against_b' => [true, '', ["item:{$linesK12['k']}" => [333, 333, 0]]],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-f4] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ── [I58] drift on a line the named invoice never carried (FX-K2) ───────
    // L1 and a parcel on INV-A; L2 on INV-B only. L2 is cut by one unit. A
    // proposal against INV-A has nothing of L2 to give back.
    try {
        [$orderK2, $linesK2] = $makeOrderLines('k2', ['l1' => [1, 10.00, 12.40, 24.0], 'l2' => [2, 10.00, 12.40, 24.0]]);
        $parcelK2 = (object) [
            'id_order' => $orderK2, 'id_shipment_method' => 0, 'shipment_method_name' => 'Courier',
            'shipment_method_type' => '',
            'id_currency' => (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$orderK2}")->loadResult(),
            'shipping_cost_tax_excl' => 5.00, 'shipping_cost_tax_incl' => 6.20,
            // 2026-10-09 (SHIPPING-VAT, owner ruling pass2::MONEY-11): a taxed parcel states the VAT rate it was taxed at;
            // the rate is the one this pair always meant (read back from it before rates were frozen), so every figure is unchanged.
            'shipping_tax_rate' => 24.0,
            'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
        ];
        $db->insertObject('#__alfa_order_shipments', $parcelK2, 'id');
        $invoiceK2A = $invoiceWith($orderK2, [$linesK2['l1'] => ['selected' => 1, 'quantity' => 1]], ['shipping' => [(int) $parcelK2->id]]);
        $invoiceK2B = $invoiceWith($orderK2, [$linesK2['l2'] => ['selected' => 1, 'quantity' => 2]], []);
        $setQuantity($linesK2['l2'], 1, 10.00, 12.40);
        $againstA = IncrementalCorrection::propose($orderK2, (int) $invoiceK2A->id, $super);
        $againstB = IncrementalCorrection::propose($orderK2, (int) $invoiceK2B->id, $super);

        $check('[I58] ★ drift on L2, which only INV-B carries, gives INV-A no pick: the proposal against INV-A is refused pool_exhausted with no L2 line, and the proposal against INV-B credits L2\'s unit',
            [
                'against_a' => [$againstA->available, $againstA->reason, isset($proposed($againstA)["item:{$linesK2['l2']}"])],
                'against_b' => [$againstB->available, $againstB->reason, $proposed($againstB)],
            ],
            [
                'against_a' => [false, IncrementalCorrection::REASON_POOL_EXHAUSTED, false],
                'against_b' => [true, '', ["item:{$linesK2['l2']}" => [1240, 1000, 240]]],
            ]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [I58] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ══ [CA-i3] AN UNRECORDED CREDIT NOTE MAKES A PROPOSED CREDIT UNAVAILABLE ═
    // w16-unavailable-charge-scope A (FX-C8): GX and parcel PX on INV-X, GY
    // and parcel PY on INV-Y. A clean credit of PX is issued, and its line then
    // loses its source by statement, on this run's own row. GY is cut: the
    // proposal against the CLEAN INV-Y is refused, naming the note.
    try {
        [$orderI3, $linesI3] = $makeOrderLines('i3', ['gx' => [1, 10.00, 10.00, 0.0], 'gy' => [2, 10.00, 10.00, 0.0]]);
        // 2026-09-25 (returns item 7, unit B fix pass F7): numbering series of
        // this run's own, never default, so no real counter moves; the arm's
        // assertion is unchanged.
        $seriesI3 = [];

        foreach ([DocumentHelper::TYPE_INVOICE => $seriesCodes[0], DocumentHelper::TYPE_CREDIT_INVOICE => $seriesCodes[1]] as $typeI3 => $codeI3) {
            $rowI3 = (object) [
                'doc_type' => $typeI3, 'code' => $codeI3, 'title' => 'incremental correction fixture ' . $run,
                'prefix' => $codeI3 . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
                'current_year' => null, 'seller_name' => 'Incremental Correction Fixture Seller', 'is_default' => 0,
                'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
            ];
            $db->insertObject('#__alfa_document_series', $rowI3, 'id');
            $state['series'][] = FixtureIds::id('alfa_document_series', (int) $rowI3->id);
            $seriesI3[$typeI3] = (int) $rowI3->id;
        }

        $parcelsI3 = [];

        foreach (['X', 'Y'] as $name) {
            $parcelI3 = (object) [
                'id_order' => $orderI3, 'id_shipment_method' => 0, 'shipment_method_name' => 'Courier ' . $name,
                'shipment_method_type' => '',
                'id_currency' => (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$orderI3}")->loadResult(),
                'shipping_cost_tax_excl' => 6.20, 'shipping_cost_tax_incl' => 6.20,
                'added' => gmdate('Y-m-d H:i:s'), 'status' => 'pending',
            ];
            $db->insertObject('#__alfa_order_shipments', $parcelI3, 'id');
            $parcelsI3[$name] = (int) $parcelI3->id;
        }

        $issueI3 = static function (array $draft) use (&$state): object {
            $document = DocumentIssuer::issue($draft, true, false);
            $state['documents'][] = FixtureIds::id('alfa_documents', (int) $document->id);

            return $document;
        };
        $invoiceI3 = static fn (int $lineId, float $qty, int $parcelId): object => $issueI3([
            'doc_type'  => DocumentHelper::TYPE_INVOICE,
            'id_order'  => $orderI3,
            'id_series' => $seriesI3[DocumentHelper::TYPE_INVOICE],
            'language'  => $language,
            'lines'     => DocumentDraft::lines(
                orderId:     $orderI3,
                docType:     DocumentHelper::TYPE_INVOICE,
                picks:       [$lineId => ['selected' => 1, 'quantity' => $qty]],
                chargePicks: ['shipping' => [$parcelId], 'fees' => [], 'rules' => []],
                correctsId:  0,
                language:    $language,
            ),
        ]);
        $invoiceXI3 = $invoiceI3($linesI3['gx'], 1, $parcelsI3['X']);
        $invoiceYI3 = $invoiceI3($linesI3['gy'], 2, $parcelsI3['Y']);
        $noteXI3 = $issueI3(DocumentIssuer::frozenBuyer(DocumentHelper::getById((int) $invoiceXI3->id)) + [
            'doc_type'    => DocumentHelper::TYPE_CREDIT_INVOICE,
            'id_order'    => $orderI3,
            'id_series'   => $seriesI3[DocumentHelper::TYPE_CREDIT_INVOICE],
            'id_corrects' => (int) $invoiceXI3->id,
            'lines'       => DocumentDraft::lines(
                orderId:     $orderI3,
                docType:     DocumentHelper::TYPE_CREDIT_INVOICE,
                picks:       [],
                chargePicks: ['shipping' => [$parcelsI3['X']], 'fees' => [], 'rules' => []],
                correctsId:  (int) $invoiceXI3->id,
                language:    $language,
            ),
        ]);
        $db->setQuery(
            "UPDATE `{$p}alfa_document_items` SET id_source = NULL WHERE id_document = " . (int) $noteXI3->id . " AND line_type = 'shipping'"
        )->execute();
        $setQuantity($linesI3['gy'], 1, 10.00, 10.00);
        $proposalI3 = IncrementalCorrection::propose($orderI3, (int) $invoiceYI3->id, $super);

        $check('[CA-i3] ★ with a credit note on the order whose shipping line records no source, the proposed credit of the CLEAN invoice is unavailable, naming that note',
            [$proposalI3->available, $proposalI3->reason, $proposalI3->detail],
            [false, 'credit_unavailable', (string) $noteXI3->number_formatted]);
    } catch (\Throwable $e) {
        $fail++;
        echo '  FAIL [CA-i3] raised ', $e::class, ': ', $e->getMessage(), "\n";
    }

    // ══ CENSUS ═════════════════════════════════════════════════════════════
    $documentIds = $state['documents'];
    $orderIds = $state['orders'];

    $sweep();

    // The run's own product goes once its orders and documents are gone.
    $check('[T2] the run\'s own product is gone, and the inventory is exactly as found', [OwnProduct::cleanup($db), OwnProduct::asFound()], [[], []]);

    // 2026-09-24 (review tests#9): read through the SECOND connection, so a
    // delete still inside an open transaction cannot pass for a committed one,
    // and counting the order-item, activity-log, document-item and
    // document-tax rows the run wrote as well.
    $orderList = implode(',', array_map('intval', $orderIds)) ?: '0';
    $documentList = implode(',', array_map('intval', $documentIds)) ?: '0';
    $left = static fn (string $table, string $where): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$where}"
    )->loadResult();

    $check('[T1] every table this run wrote is empty of it again, read through the second connection',
        [
            'documents'      => $left('alfa_documents', "id_order IN ({$orderList})"),
            'document_items' => $left('alfa_document_items', "id_document IN ({$documentList})"),
            'document_taxes' => $left('alfa_document_taxes', "id_document IN ({$documentList})"),
            'orders'         => $left('alfa_orders', "id IN ({$orderList})"),
            'order_items'    => $left('alfa_order_items', "id_order IN ({$orderList})"),
            'activity_log'   => $left('alfa_order_activity_log', "id_order IN ({$orderList})"),
            'userinfo'       => $left('alfa_user_info', "email LIKE '%.{$run}@example.test'"),
            'inventory'      => $left('alfa_inventory_operations', "source_type = 'document' AND source_id IN ({$documentList})"),
            // 2026-09-25 (review): the stock-effect obligation every issue()
            // with the effect on writes beside its document, by document and
            // by order, so one of an uncaptured document is counted too.
            'effect_outbox'  => $left(
                'alfa_inventory_effect_outbox',
                "order_id IN ({$orderList}) OR (source_type = 'document' AND source_id IN ({$documentList}))",
            ),
            // The charge rows: alfa_order_contributions is outside the gate's
            // census, so this count is its only proof.
            'parcels'        => $left('alfa_order_shipments', "id_order IN ({$orderList})"),
            'fees'           => $left('alfa_order_contributions', "id_order IN ({$orderList})"),
            'rules'          => $left('alfa_order_cart_rule', "id_order IN ({$orderList})"),
            // 2026-10-02 (HYGIENE-2 H9): the three order tables the sweep
            // names that no key here counted, so every table it names is read.
            'downloads'      => $left('alfa_order_downloads', "id_order IN ({$orderList})"),
            'line_fields'    => $left('alfa_order_item_fields', "id_order IN ({$orderList})"),
            'payments'       => $left('alfa_order_payments', "id_order IN ({$orderList})"),
            'series'         => $left('alfa_document_series', "code IN ('" . implode("','", $seriesCodes) . "')"),
            'types'          => $left('alfa_document_types', 'alias IN (' . $oracle->quote($fxSales) . ', ' . $oracle->quote($fxCredit) . ')'),
        ],
        [
            'documents' => 0, 'document_items' => 0, 'document_taxes' => 0, 'orders' => 0, 'order_items' => 0,
            'activity_log' => 0, 'userinfo' => 0, 'inventory' => 0, 'effect_outbox' => 0, 'parcels' => 0, 'fees' => 0,
            'rules' => 0, 'downloads' => 0, 'line_fields' => 0, 'payments' => 0, 'series' => 0, 'types' => 0,
        ]);
    $check('[T1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $oracle, orderIds: $orderIds), []);
    $check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
    $check('[T1] no shop row changed: the run\'s status was this process\'s copies alone', ProcessSeam::untouched(), []);
} catch (\Throwable $unexpected) {
    $fail++;
    echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
        "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
} finally {
    $sweep();
}

echo "\nincremental correction: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * A credit-family document type is always in the credit pool.
 *
 * THE DEFECT. The registry's Layer-1 combination matrix allowed a credit-family
 * type to declare the `none` quantity pool. That one accepted combination is
 * the one that switches every money guard off, because the two axes are read by
 * different halves of the product: the issue screen renders the "Corrects"
 * picker and the wallet destination off the FAMILY, while the cumulative credit
 * cap, the wallet clawback on void, the credited-units figure on the orders list
 * and the refund picker all key on the POOL. The id_corrects requirement keyed
 * on the POOL too; it now asks the FAMILY, through the one statement of that
 * rule, DocumentHelper::requiresOriginal(). A `credit/none` type therefore
 * rendered the full credit UI with no ceiling on what could be credited. The owner made the pairing a hard
 * invariant: FAMILY_CREDIT => POOL_CREDIT, with no family-based aliases and no
 * duplicate family-keyed guards to preserve the old combination.
 *
 * WHAT THIS PINS, on oracles that can drift apart independently:
 *
 *   Oracle A — the matrix constant itself, by reflection. A validator that is
 *   special-cased while the constant stays permissive, and a constant that is
 *   right while the validator is bypassed, are different failures and each has
 *   its own arm here.
 *   Oracle B — the live registry table on a second connection, compared with
 *   DocumentHelper::creditTypes(). The invariant IS "these two sets are equal",
 *   over the whole registry and with no state filter, because aliasesByPool()
 *   deliberately counts disabled types too.
 *   Oracle C — the refusal, by exception class AND message prefix. The driver
 *   error a missing guard eventually produces extends RuntimeException, so
 *   `instanceof` alone is satisfied by the very failure the guard prevents.
 *   Oracle D — arithmetic this suite performs itself: the corrected invoice is
 *   2 x 10.00 = 20.00 by construction, never a figure read back from the issuer.
 *   Oracle E — provider-scoped row counts, never MAX(id). A registry that
 *   CLAMPED a bad pool to a legal one instead of refusing it inserts a row; and
 *   a second attempt at an alias the suite already owns takes register()'s
 *   UPDATE branch, where MAX(id) does not move. Each refused combination
 *   therefore gets its own alias per authoring surface.
 *
 * Plus the corridor itself, driven for a PACKAGE credit type and not only for
 * the core ones: a real order, a real invoice, the id_corrects requirement, the
 * cumulative cap, the quantity guard, a real credit note, and the remaining
 * quantity before and after it.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun),
 * started before anything reads the database: every table an order reaches
 * under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the shop's document types among them),
 * the accounts, the addresses and the orders empty; Joomla's other tables
 * empty. A statement that names a table outside the run's prefix is refused
 * and counted. The document types, the two series, the order, its address,
 * the product (OwnProduct, managing no stock) and the documents are all the
 * run's own, written to the run's tables; the order lands in a status of the
 * run's own that notifies nobody and issues nothing by itself (OwnStatuses, in
 * this process's copies of the run's status tables). The run's drop takes
 * every row, the one end there is. Every table of the shop's is counted on a
 * connection of the census's own, by the shop's prefix (BackgroundTables).
 *
 * [C8*]/[C9*] drive DocumentIssuer::issue() directly, the one service the
 * order screen, auto-issue and the RMA workflow all call. issue() asks the one
 * who issues for the Sales Documents: Create permission; this suite's subject is
 * the credit corridor, not who may issue, so it names the shop's own policy as
 * the issuer (SystemActor), as the automatic issue on a status change does, and
 * never has to run as a Super User.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\SystemActor;
use Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: every table an order reaches under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows, the rest empty;
// Joomla's other tables empty. The configuration names the run's prefix from here.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zcreditpool', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

// The request runs as the guest identity. Every issue below names the shop's
// own policy as the issuer, which asks no staff permission.
$app->loadIdentity(new User(0));
$issuer = new SystemActor(policy: 'credit pool matrix suite fixture');

// JPATH_COMPONENT is the SITE path, so the admin forms are not on the form path
// unless they are put there.
Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// THE OBSERVER RUNS ON ITS OWN CONNECTION. What a row actually holds, and what
// is committed, are read independently of the connection the writes went
// through, never from the objects the services handed back
// (BackgroundTables::second(): by the configuration's prefix, the run's).
$observer = BackgroundTables::second();

$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted.
 * @param mixed  $got  What happened.
 * @param mixed  $want What had to happen.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '    got  ', var_export($got, true), "\n";
    echo '    want ', var_export($want, true), "\n";
};

echo "A credit-family document type is always in the credit pool\n", str_repeat('=', 58), "\n\n";

$run = bin2hex(random_bytes(4));

// A provider element nothing else can own, so every provider-scoped sweep below
// reaches this suite's rows and only this suite's rows.
$provider = 'alfa-tests.creditpool';

// 2026-10-02 (HYGIENE-2 H1): was 'creditmatrix.invoice'. No alias of this run
// carries the name of a shop type: the product matches a credit type to the
// document it corrects by that name.
$aliasInvoice  = 'creditmatrix.sales';
$aliasCredit   = 'creditmatrix.credit';
$aliasProforma = 'creditmatrix.proforma';
$aliasDelivery = 'creditmatrix.delivery';
$aliasNote     = 'creditmatrix.note';
$aliasInfo     = 'creditmatrix.info';

// ONE REFUSED ALIAS PER AUTHORING SURFACE, and that is load-bearing. Driving
// both surfaces at the SAME alias would make the second attempt find the row the
// first one wrote — same provider, is_core 0, no semantics change — and take
// register()'s UPDATE branch, so the persistence oracle would count one row
// where the contract expects two independent persistence events.
$badNone            = 'creditmatrix.bad_none';
$badNoneFluent      = 'creditmatrix.bad_none_fluent';
$badSales           = 'creditmatrix.bad_sales';
$badSalesFluent     = 'creditmatrix.bad_sales_fluent';
$badIndependent     = 'creditmatrix.bad_independent';
$badIndependentFl   = 'creditmatrix.bad_independent_fluent';
$badFamily          = 'creditmatrix.bad_family';

// ── the census, taken before a single fixture row exists ─────────────────────
// Every table of the shop's and its files, on the other connection, by the
// shop's own prefix: the run writes none of them.
$census = static fn (): array => BackgroundTables::census(db: $observer, prefix: $sitePrefix);

$before = $census();

// The series codes carry this run's random suffix.
$seriesCodes = ['CPM' . strtoupper($run), 'CPC' . strtoupper($run)];

try {
    // ══ 1. EVERY REGISTRATION FIRST, BEFORE ANY DocumentHelper CALL ════════
    // DocumentHelper::typeRows() is a request-static cache with no reset, and
    // DocumentIssuer::issue() validates against it. A fixture type registered
    // after anything has warmed that cache is invisible for the rest of the
    // process. The REFUSED registrations belong here too: before the fix two of
    // them succeed, and [C7-invariant] has to see what they left behind.
    // 2026-10-02 (HYGIENE-2 H1): the product walks the registry in order and takes
    // the FIRST type that fits: the credit type of a correction, the sales type
    // of a positive delta. Registered at ordering 0, a type of this run came
    // before every type the shop has, so a shop correction made while the run
    // was on was issued on this run's type and series (and orphaned by its
    // sweep), or refused where the type has no default series. The shop's
    // registry is read here, before the first registration; every type of the
    // run is registered after it, and [T0] proves it while the run is on.
    $shopTypes = [];

    foreach ($db->setQuery("SELECT alias, quantity_pool FROM `{$p}alfa_document_types` ORDER BY ordering ASC, id ASC")->loadAssocList() ?: [] as $shopType) {
        $shopTypes[(string) $shopType['alias']] = (string) $shopType['quantity_pool'];
    }

    $afterShopTypes = 1 + (int) $db->setQuery("SELECT MAX(ordering) FROM `{$p}alfa_document_types`")->loadResult();

    $registry = new DocumentTypeRegistry();

    /** What each attempt did: '' class means it was accepted. */
    $outcome = [];

    /**
     * One authoring attempt, recorded rather than thrown. A refused registration
     * is a RESULT here: letting it propagate would abandon the run and report one
     * generic failure where the contract wants a named one.
     *
     * @param string   $alias   The alias being authored.
     * @param callable $attempt The registration call.
     */
    $author = static function (string $alias, callable $attempt) use (&$outcome): void {
        try {
            $attempt();
            $outcome[$alias] = ['class' => '', 'message' => ''];

        } catch (\Throwable $e) {
            $outcome[$alias] = ['class' => $e::class, 'message' => $e->getMessage()];
        }
    };

    /**
     * The array authoring surface — the one every generated or config-driven
     * pack uses.
     *
     * @param string $alias  The alias.
     * @param string $family The declared family.
     * @param string $pool   The declared quantity pool.
     */
    $viaArray = static function (string $alias, string $family, string $pool) use ($registry, $provider, $author, $afterShopTypes): void {
        $author($alias, static fn (): object => $registry->register(
            definition: [
                'alias'         => $alias,
                'family'        => $family,
                'quantity_pool' => $pool,
                'shows_prices'  => $family === DocumentHelper::FAMILY_LOGISTICS ? 0 : 1,
                'movement_mode' => 'none',
                // Deliberately none: 'restore' would put rows into the inventory
                // ledger and pull InventoryService into a suite about the type
                // registry. The credit-note-with-restock fixture is owned elsewhere.
                'stock_effect'  => DocumentHelper::STOCK_EFFECT_NONE,
                'ordering'      => $afterShopTypes,
            ],
            provider: $provider,
            providerVersion: '1.0.0',
        ));
    };

    /**
     * The fluent authoring surface — the docblock calls it the recommended one.
     * It only shapes the definition, so this proves the delegation to the single
     * validator rather than a second rule.
     *
     * @param string $alias  The alias.
     * @param string $family The declared family.
     * @param string $pool   The declared quantity pool.
     */
    $viaFluent = static function (string $alias, string $family, string $pool) use ($registry, $provider, $author, $afterShopTypes): void {
        $author($alias, static fn (): object => $registry->type($alias)
            ->family($family)
            ->pool($pool)
            ->movement('none')
            ->stockEffect(DocumentHelper::STOCK_EFFECT_NONE)
            ->ordering($afterShopTypes)
            ->register(provider: $provider, providerVersion: '1.0.0'));
    };

    // The legal fixtures — the credit corridor's own pair, plus the three
    // family/none combinations the owner explicitly keeps.
    $viaArray($aliasInvoice, DocumentHelper::FAMILY_SALES, DocumentHelper::POOL_SALES);
    $viaArray($aliasCredit, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_CREDIT);
    $viaArray($aliasProforma, DocumentHelper::FAMILY_SALES, DocumentHelper::POOL_NONE);
    $viaArray($aliasDelivery, DocumentHelper::FAMILY_LOGISTICS, DocumentHelper::POOL_INDEPENDENT);
    $viaArray($aliasNote, DocumentHelper::FAMILY_LOGISTICS, DocumentHelper::POOL_NONE);
    $viaArray($aliasInfo, DocumentHelper::FAMILY_INFORMATIONAL, DocumentHelper::POOL_NONE);

    // The three non-credit pools, on both authoring surfaces.
    $viaArray($badNone, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_NONE);
    $viaFluent($badNoneFluent, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_NONE);
    $viaArray($badSales, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_SALES);
    $viaFluent($badSalesFluent, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_SALES);
    $viaArray($badIndependent, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_INDEPENDENT);
    $viaFluent($badIndependentFl, DocumentHelper::FAMILY_CREDIT, DocumentHelper::POOL_INDEPENDENT);

    // The unknown-family control: the guard above the matrix, untouched by this
    // decision, so a red here means the wrong guard fired.
    $viaArray($badFamily, 'rebate', DocumentHelper::POOL_NONE);

    // 2026-10-02 (HYGIENE-2 H1): while this run is on, none of its types may be
    // what the product picks for a shop document. The walk that takes the first
    // type that fits meets every shop type before one of this run's, and no alias
    // of the run carries the name of a shop type.
    // The six are the legal fixtures; a refused one registers nothing.
    $position = array_flip(array_keys(DocumentHelper::typeRows()));
    $runTypes = [$aliasInvoice, $aliasCredit, $aliasProforma, $aliasDelivery, $aliasNote, $aliasInfo];

    $check('[T0] ★ while this run is on, the product still picks a shop type for a shop document: every type the run registers sorts after every type the shop has, the first credit and sales types are the shop\'s, and no alias of the run carries the name of a shop type',
        [
            'non_vacuous' => [\count($runTypes), \in_array(DocumentHelper::POOL_CREDIT, $shopTypes, true), \in_array(DocumentHelper::POOL_SALES, $shopTypes, true)],
            'after_shop'  => min([PHP_INT_MAX, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, $runTypes)])
                > max([-1, ...array_map(static fn (string $alias): int => $position[$alias] ?? -1, array_keys($shopTypes))]),
            'first'       => [\in_array(DocumentHelper::creditTypes()[0] ?? '', $runTypes, true), \in_array(DocumentHelper::salesTypes()[0] ?? '', $runTypes, true)],
            'named'       => array_values(array_filter($runTypes, static fn (string $alias): bool => array_filter(
                array_keys($shopTypes),
                static fn (string $shop): bool => str_contains($alias, str_replace('core.', '', $shop)),
            ) !== [])),
        ],
        ['non_vacuous' => [6, true, true], 'after_shop' => true, 'first' => [false, false], 'named' => []]);

    /**
     * What a refusal has to look like. The exact class matters: the driver error
     * a missing guard would eventually produce is an ExecutionFailureException,
     * which EXTENDS RuntimeException — so `instanceof` alone is satisfied by the
     * very failure the guard exists to prevent. The prefix pins the author, and
     * the two quoted values pin that the message names what was refused.
     *
     * @param string $alias The alias that had to be refused.
     * @param string $pool  The offending pool the message must name.
     *
     * @return array{0: string, 1: bool, 2: bool}
     */
    $refusal = static function (string $alias, string $pool) use (&$outcome): array {
        $seen = $outcome[$alias] ?? ['class' => 'never attempted', 'message' => ''];
        $message = (string) $seen['message'];

        return [
            $seen['class'] === '' ? 'no exception' : (string) $seen['class'],
            str_starts_with($message, 'DocumentTypeRegistry: '),
            str_contains($message, "'{$alias}'") && str_contains($message, "'{$pool}'"),
        ];
    };

    $refused = [RuntimeException::class, true, true];

    /** The family/pool pair a row actually holds, on the observer connection. */
    $storedPair = static fn (string $alias): array => (array) ($observer->setQuery(
        $observer->getQuery(true)
            ->select([$observer->quoteName('family'), $observer->quoteName('quantity_pool')])
            ->from($observer->quoteName('#__alfa_document_types'))
            ->where($observer->quoteName('alias') . ' = ' . $observer->quote($alias)),
    )->loadAssoc() ?: []);

    // ══ 2. THE ORDER THE DOCUMENTS HANG OFF ════════════════════════════════
    // A status of the run's own that notifies nobody, issues nothing of its own
    // and grants nothing (OwnStatuses): an issues_doc_rules status would
    // auto-issue a SECOND document this suite does not account for.
    $plain = OwnStatuses::make($db, 'doctype-credit-pool-matrix quiet');

    // The order names a product of the run's own, made from nothing the shop
    // holds, that manages no stock.
    $sellable = OwnProduct::make(db: $db, tag: 'cpm' . $run);

    $orderId = 0;
    $orderItemId = 0;

    if ($plain > 0 && $sellable > 0) {
        $address = (object) [
            'id_user' => 0,
            'name'    => 'Credit Pool Buyer ' . $run,
            'email'   => 'creditpool.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');

        $order = OrderCreator::create(draft: [
            'id_user'             => 0,
            'customer_name'       => (string) $address->name,
            'customer_email'      => (string) $address->email,
            'customer_is_guest'   => 1,
            'id_order_status'     => $plain,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice'  => (int) $address->id,
            'source'              => 'backend',
            'created_by'          => 0,
            'actor_name'          => 'Doc type credit pool matrix suite',
            // A quiet status is not by itself enough to keep the stock ledger
            // empty: StockPolicy claims a reservation for any non-cancelled
            // status whose stock_operation is not 0.
            'deduct_stock'        => false,
            // 2 @ 10.00: the cumulative cap is 20.00 by construction, and there
            // is room for a partial credit above it to be refused.
            'lines'               => [[
                'id_item'             => $sellable,
                'quantity'            => 2,
                'total_price_tax_excl' => 20.0,
                'total_price_tax_incl' => 20.0,
            ]],
        ]);

        $orderId = (int) $order->orderId;
        $orderItemId = (int) $db->setQuery(
            "SELECT id FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId . ' ORDER BY id ASC',
            0,
            1,
        )->loadResult();
    }

    $check('[C-fixture] a quiet status, a sellable item of the run\'s own, an order and its line exist',
        [$plain > 0, $sellable > 0, $orderId > 0, $orderItemId > 0], [true, true, true, true]);

    // Two series of this suite's own, inserted directly. is_default is NEVER 1:
    // it demotes every sibling row of the same type, which is merchant
    // configuration. The code is 11 characters and the column is varchar(20).
    $makeSeries = static function (string $docType, string $code) use ($db, $run): int {
        $series = (object) [
            'doc_type'     => $docType,
            'code'         => $code,
            'title'        => 'credit pool matrix fixture ' . $run,
            'prefix'       => $code . '-',
            'padding'      => 4,
            'next_number'  => 1,
            'year_scoped'  => 0,
            'current_year' => null,
            'seller_name'  => 'Credit Pool Fixture Seller',
            'is_default'   => 0,
            'state'        => 1,
            'created'      => gmdate('Y-m-d H:i:s'),
            'created_by'   => 0,
            'modified_by'  => 0,
        ];
        $db->insertObject('#__alfa_document_series', $series, 'id');

        return (int) $series->id;
    };

    $salesSeries = $makeSeries($aliasInvoice, $seriesCodes[0]);
    $creditSeries = $makeSeries($aliasCredit, $seriesCodes[1]);

    // ══ 3. THE CORE CONTROL ════════════════════════════════════════════════
    $coreCredit = [];

    foreach ([DocumentHelper::TYPE_CREDIT_INVOICE, DocumentHelper::TYPE_CREDIT_RECEIPT] as $alias) {
        $coreCredit[$alias] = [DocumentHelper::typeRow($alias) !== null, $storedPair($alias)];
    }

    $check('[C-core] both core credit types resolve and are credit/credit',
        $coreCredit,
        [
            DocumentHelper::TYPE_CREDIT_INVOICE => [true, ['family' => 'credit', 'quantity_pool' => 'credit']],
            DocumentHelper::TYPE_CREDIT_RECEIPT => [true, ['family' => 'credit', 'quantity_pool' => 'credit']],
        ]);

    // ══ 4. THE REFUSALS — THE DECISION ITSELF ══════════════════════════════
    $check('[C1] the registry refuses a credit type with the \'none\' pool',
        $refusal($badNone, DocumentHelper::POOL_NONE), $refused);

    // The refusal is surfaced verbatim to an operator in the Document Types
    // screen, so it has to say what to do instead. An accepted registration
    // leaves no message at all, which is why the empty case is distinguished
    // from a message that simply lacks the hint.
    $hintMessage = (string) ($outcome[$badNone]['message'] ?? '');

    $check('[C1-hint] …and says a credit must draw on issued sales quantity',
        $hintMessage === ''
            ? ''
            : str_contains($hintMessage, 'draw on issued sales quantity')
              && str_contains($hintMessage, 'declare another family'),
        true);

    $check('[C2] the registry refuses a credit type with the \'sales\' pool',
        $refusal($badSales, DocumentHelper::POOL_SALES), $refused);

    $check('[C3] the registry refuses a credit type with the \'independent\' pool',
        $refusal($badIndependent, DocumentHelper::POOL_INDEPENDENT), $refused);

    $check('[C4] a credit type in the credit pool is accepted and reads back credit/credit',
        [(string) ($outcome[$aliasCredit]['message'] ?? 'never attempted'), $storedPair($aliasCredit)],
        ['', ['family' => 'credit', 'quantity_pool' => 'credit']]);

    $check('[C5-none] …and the fluent surface refuses the \'none\' pool too',
        $refusal($badNoneFluent, DocumentHelper::POOL_NONE), $refused);

    $check('[C5-sales] …and the \'sales\' pool',
        $refusal($badSalesFluent, DocumentHelper::POOL_SALES), $refused);

    $check('[C5-independent] …and the \'independent\' pool',
        $refusal($badIndependentFl, DocumentHelper::POOL_INDEPENDENT), $refused);

    $familyRefusal = $outcome[$badFamily] ?? ['class' => 'never attempted', 'message' => ''];

    $check('[C-family] an unknown family is still refused by the guard above the matrix',
        [
            $familyRefusal['class'] === '' ? 'no exception' : (string) $familyRefusal['class'],
            str_contains((string) $familyRefusal['message'], "unknown family 'rebate'"),
        ],
        [RuntimeException::class, true]);

    // ORACLE E. Counted by PROVIDER and by the refused-alias prefix, never by
    // MAX(id): a re-registration of an alias this suite already owns takes
    // register()'s UPDATE branch and MAX(id) does not move, and a clamp to a
    // legal pool inserts a row under the alias that was asked for.
    $check('[C6] the refused registrations wrote nothing at all', [
        'provider_rows' => (int) $observer->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE provider = " . $observer->quote($provider),
        )->loadResult(),
        'bad_rows' => (int) $observer->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE alias LIKE " . $observer->quote('creditmatrix.bad%'),
        )->loadResult(),
    ], ['provider_rows' => 6, 'bad_rows' => 0]);

    // ORACLE B. The invariant IS "these two sets are equal", over the WHOLE live
    // registry with no state filter — aliasesByPool() deliberately counts
    // disabled types, so a hidden offender is still an offender. Read from the
    // database on the observer connection, never from the component's constant.
    $familySet = array_map('strval', $observer->setQuery(
        "SELECT alias FROM `{$p}alfa_document_types` WHERE family = " . $observer->quote(DocumentHelper::FAMILY_CREDIT),
    )->loadColumn() ?: []);
    sort($familySet);

    $poolSet = DocumentHelper::creditTypes();
    sort($poolSet);

    $offenders = [];

    foreach ($observer->setQuery(
        "SELECT alias, quantity_pool FROM `{$p}alfa_document_types`
          WHERE family = " . $observer->quote(DocumentHelper::FAMILY_CREDIT)
        . ' AND quantity_pool <> ' . $observer->quote(DocumentHelper::POOL_CREDIT) . ' ORDER BY alias',
    )->loadObjectList() ?: [] as $row) {
        $offenders[(string) $row->alias] = (string) $row->quantity_pool;
    }

    // The family set is one SIDE of the equality below, so asserting it against
    // itself could never fail and would read, in a failure, as if the offenders
    // were wanted in it. It is printed instead — always, and without a verdict —
    // so a red still shows both sides of the comparison.
    echo '  info  [C7-invariant] family set: ', $familySet === [] ? '(none)' : implode(', ', $familySet), "\n";

    $check('[C7-invariant] every credit-family type in the registry is in the credit pool',
        ['offenders' => $offenders, 'pool_set' => $poolSet],
        ['offenders' => [], 'pool_set' => $familySet]);

    // ══ 5. THE COMBINATIONS THE OWNER KEEPS ════════════════════════════════
    // A document that neither consumes nor reverses credited quantities belongs
    // to another family — and those families are untouched.
    $accepted = static fn (string $alias): string => (string) ($outcome[$alias]['message'] ?? 'never attempted');

    $check('[C10-sales-none] a sales type in no pool still registers (the proforma shape)',
        [$accepted($aliasProforma), $storedPair($aliasProforma)],
        ['', ['family' => 'sales', 'quantity_pool' => 'none']]);

    $check('[C10-logistics-independent] a logistics type in the independent pool still registers',
        [$accepted($aliasDelivery), $storedPair($aliasDelivery)],
        ['', ['family' => 'logistics', 'quantity_pool' => 'independent']]);

    $check('[C10-logistics-none] a logistics type in no pool still registers',
        [$accepted($aliasNote), $storedPair($aliasNote)],
        ['', ['family' => 'logistics', 'quantity_pool' => 'none']]);

    $check('[C10-informational-none] an informational type in no pool still registers',
        [$accepted($aliasInfo), $storedPair($aliasInfo)],
        ['', ['family' => 'informational', 'quantity_pool' => 'none']]);

    // ══ 6. ORACLE A — THE MATRIX, BY REFLECTION ════════════════════════════
    // Independent of the validator in both directions: a constant kept right
    // while register() is bypassed is caught by the behavioural arms above, and
    // a special-cased register() over a permissive constant is caught here.
    $matrix = (new ReflectionClass(DocumentTypeRegistry::class))->getConstant('FAMILY_POOLS');

    $check('[C11-matrix] the matrix allows exactly one pool for the credit family',
        $matrix === false ? 'no such constant' : $matrix,
        [
            DocumentHelper::FAMILY_SALES => [DocumentHelper::POOL_SALES, DocumentHelper::POOL_NONE],
            DocumentHelper::FAMILY_CREDIT => [DocumentHelper::POOL_CREDIT],
            DocumentHelper::FAMILY_LOGISTICS => [DocumentHelper::POOL_INDEPENDENT, DocumentHelper::POOL_NONE],
            DocumentHelper::FAMILY_INFORMATIONAL => [DocumentHelper::POOL_NONE],
        ]);

    // The owner rejected the family-keyed design outright: "do not add
    // family-based aliases or duplicate guards".
    $familyHelpers = ['aliasesByFamily', 'creditFamilyTypes', 'familyTypes', 'typesOfFamily'];

    $check('[C11-nofamilylist] DocumentHelper exposes no family-keyed alias helper',
        array_map(
            static fn (string $method): bool => method_exists(DocumentHelper::class, $method),
            array_combine($familyHelpers, $familyHelpers),
        ),
        array_fill_keys($familyHelpers, false));

    // A NAME LIST ALONE IS NOT A GUARD. Option B built under a fifth name, or
    // inlined as a familyOf($t) === 'credit' test owning no method at all, would
    // leave the check above green. So the source itself is asserted, read through
    // the harness so a moved or emptied file is red rather than silent:
    // positively, every corridor reader still names creditTypes(); negatively,
    // FAMILY_CREDIT appears in DocumentHelper only as its own declaration, in
    // isFiscal() and in requiresOriginal(), the one statement of the rule that a
    // credit names the document it corrects, which the issuer asks, and in no
    // corridor reader at all. The negative arm covers every
    // one of them, not only the issuer: a family-keyed guard ADDED BESIDE
    // creditTypes() — in the wallet destination, the credited-units figure or the
    // refund picker — leaves the positive arm green, and it is money territory.
    //
    // The positive arm is a FLOOR, not an equality: a later decision may add a
    // credit-pool-keyed guard, and that is the design this pins, not a drift.
    $sourceOf = static fn (string $relative): string => SourceFile::code(
        JPATH_ADMINISTRATOR . '/components/com_alfa/' . $relative,
    );

    // The corridor gained two members and the controller lost one use when the
    // draft ASSEMBLY moved into DocumentDraft, so that the manual path and the
    // proposed correction could not drift into two financial models. The
    // classification is unchanged — every one of these decides credit
    // behaviour by asking creditTypes(), and none of them keys on the FAMILY.
    // OrderChargeLines joined the corridor on 2026-09-24: chargeDrift() reads
    // what credit documents gave back per charge source, keyed on
    // creditTypes() like every other reader here.
    $corridorReaders = [
        'src/Service/Document/DocumentIssuer.php'          => 2,
        'src/Service/Document/OrderChargeLines.php'        => 2,
        'src/Service/Document/DocumentDraft.php'           => 1,
        'src/Service/Document/IncrementalCorrection.php'   => 1,
        'src/Controller/OrderController.php'               => 1,
        'src/Model/OrdersModel.php'                        => 1,
        'src/Field/CreditDocumentField.php'                => 1,
        'src/Helper/DocumentHelper.php'                    => 2,
    ];

    $namesCreditTypes = [];

    foreach ($corridorReaders as $file => $atLeast) {
        $namesCreditTypes[$file] = substr_count($sourceOf($file), 'creditTypes()') >= $atLeast;
    }

    // Where in DocumentHelper the family is named: its declaration and the two
    // methods that may name it, each counted from its signature to the next
    // function, so a use moved elsewhere in the file is seen.
    $helperCode = $sourceOf('src/Helper/DocumentHelper.php');
    $familyInMethod = static function (string $method) use ($helperCode): int {
        $start = strpos($helperCode, 'function ' . $method . '(');

        if ($start === false) {
            return -1;
        }

        $end = strpos($helperCode, 'function ', $start + 1);

        return substr_count($end === false ? substr($helperCode, $start) : substr($helperCode, $start, $end - $start), 'FAMILY_CREDIT');
    };
    // The issuer's id_corrects requirement asks the rule's one statement.
    $issuerCode = $sourceOf('src/Service/Document/DocumentIssuer.php');

    $check('[C11-nofamilysource] the corridor keys on creditTypes(), and no family twin was added: DocumentHelper names the family only in its declaration, isFiscal() and requiresOriginal(), which the issuer asks for the id_corrects requirement',
        [
            'reads_credittypes' => $namesCreditTypes,
            'helper_family_at'  => [
                'declaration'      => substr_count($helperCode, 'const FAMILY_CREDIT'),
                'isFiscal'         => $familyInMethod('isFiscal'),
                'requiresOriginal' => $familyInMethod('requiresOriginal'),
            ],
            'issuer_asks_rule'  => substr_count($issuerCode, 'DocumentHelper::requiresOriginal('),
            'family_credit_in'  => [
                'src/Helper/DocumentHelper.php'                  => substr_count($helperCode, 'FAMILY_CREDIT'),
                'src/Service/Document/DocumentIssuer.php'        => substr_count($issuerCode, 'FAMILY_CREDIT'),
                'src/Service/Document/DocumentDraft.php'         => substr_count($sourceOf('src/Service/Document/DocumentDraft.php'), 'FAMILY_CREDIT'),
                'src/Service/Document/IncrementalCorrection.php' => substr_count($sourceOf('src/Service/Document/IncrementalCorrection.php'), 'FAMILY_CREDIT'),
                'src/Controller/OrderController.php'             => substr_count($sourceOf('src/Controller/OrderController.php'), 'FAMILY_CREDIT'),
                'src/Model/OrdersModel.php'                      => substr_count($sourceOf('src/Model/OrdersModel.php'), 'FAMILY_CREDIT'),
                'src/Field/CreditDocumentField.php'              => substr_count($sourceOf('src/Field/CreditDocumentField.php'), 'FAMILY_CREDIT'),
                'src/Service/Document/OrderChargeLines.php'      => substr_count($sourceOf('src/Service/Document/OrderChargeLines.php'), 'FAMILY_CREDIT'),
            ],
        ],
        [
            'reads_credittypes' => array_map(static fn (int $n): bool => true, $corridorReaders),
            'helper_family_at'  => ['declaration' => 1, 'isFiscal' => 1, 'requiresOriginal' => 1],
            'issuer_asks_rule'  => 1,
            'family_credit_in'  => [
                'src/Helper/DocumentHelper.php'                  => 3,
                'src/Service/Document/DocumentIssuer.php'        => 0,
                'src/Service/Document/DocumentDraft.php'         => 0,
                'src/Service/Document/IncrementalCorrection.php' => 0,
                'src/Controller/OrderController.php'             => 0,
                'src/Model/OrdersModel.php'                      => 0,
                'src/Field/CreditDocumentField.php'              => 0,
                'src/Service/Document/OrderChargeLines.php'      => 0,
            ],
        ]);

    // ══ 7. THE CORRIDOR, FOR A PACKAGE CREDIT TYPE ═════════════════════════
    // The order of these arms is part of the contract. remainingQuantities()'s
    // credit branch is issued sales-pool quantity MINUS credit-pool consumption,
    // so the figure for the fixture credit type is 0.0 before the invoice is
    // issued and 0.0 again once the credit has been issued. There is exactly one
    // window in which it is 2.0 and [C9a] runs inside it.
    $invoice = null;
    $invoiceError = '';

    $itemLine = static fn (float $qty): array => [
        'line_type'           => DocumentHelper::LINE_ITEM,
        'id_order_item'       => $orderItemId,
        'name'                => 'Credit pool matrix fixture line',
        'quantity'            => $qty,
        'unit_price_tax_excl' => 10.0,
        'unit_price_tax_incl' => 10.0,
        // Stated 2026-10-08 (FROZEN-STACK): a document line states its own
        // totals; the issuer refuses one that states none.
        'total_tax_excl'      => 10.0 * $qty,
        'total_tax_incl'      => 10.0 * $qty,
        'tax_rate'            => 0.0,
    ];

    if ($orderId > 0 && $orderItemId > 0) {
        try {
            $invoice = DocumentIssuer::issue([
                'doc_type'   => $aliasInvoice,
                'id_order'   => $orderId,
                'id_series'  => $salesSeries,
                'buyer_name' => 'Credit Pool Buyer ' . $run,
                'created_by' => 0,
                'lines'      => [$itemLine(2.0)],
            ], actor: $issuer);
        } catch (\Throwable $e) {
            $invoiceError = $e->getMessage();
        }
    }

    $invoiceId = (int) ($invoice->id ?? 0);

    if ($invoiceError !== '') {
        echo "  note [C-invoice-issued] issuance was refused: {$invoiceError}\n";
    }

    // ORACLE D: 20.00 is this suite's own arithmetic — 2 x 10.00, written by the
    // fixture — never a figure read back from the issuer.
    $invoiceRow = $invoiceId > 0
        ? $observer->setQuery("SELECT status, total_tax_incl FROM `{$p}alfa_documents` WHERE id = " . $invoiceId)->loadObject()
        : null;

    $check('[C-invoice-issued] the fixture invoice issued for 2 x 10.00', [
        'error'  => $invoiceError,
        'status' => $invoiceRow === null ? -1 : (int) $invoiceRow->status,
        'total'  => $invoiceRow === null ? -1.0 : round((float) $invoiceRow->total_tax_incl, 2),
    ], ['error' => '', 'status' => DocumentHelper::STATUS_ISSUED, 'total' => 20.0]);

    /** The remaining issuable quantity of the fixture order line for a type. */
    $remainingFor = static fn (string $docType): float => $orderId > 0 && $orderItemId > 0
        ? round((float) (DocumentHelper::remainingQuantities(orderId: $orderId, docType: $docType)[$orderItemId]['remaining'] ?? -1.0), 6)
        : -1.0;

    $check('[C9a] with the invoice issued and nothing credited, the credit pool has 2 units to draw on',
        $remainingFor($aliasCredit), 2.0);

    /**
     * What an issuance refusal has to look like: refused, and refused for the
     * reason named. The three corridor guards throw inside the order lock but
     * BEFORE the series lock, so a refusal costs no number and persists nothing.
     *
     * @param array  $draft    The draft to submit.
     * @param string $contains The phrase the refusal must carry.
     *
     * @return array{0: string, 1: bool}
     */
    $issueRefusal = static function (array $draft, string $contains) use ($issuer): array {
        try {
            DocumentIssuer::issue($draft, actor: $issuer);

        } catch (\Throwable $e) {
            return [$e::class, str_contains($e->getMessage(), $contains)];
        }

        return ['no exception', false];
    };

    /**
     * A credit draft. id_corrects is OMITTED rather than zeroed when there is
     * none, because that is the draft the order screen's "- None -" produced.
     *
     * @param array $lines    The draft lines.
     * @param int   $corrects The document this credit corrects, 0 for none.
     *
     * @return array
     */
    $creditDraft = static function (array $lines, int $corrects) use ($aliasCredit, $orderId, $creditSeries, $run): array {
        $draft = [
            'doc_type'   => $aliasCredit,
            'id_order'   => $orderId,
            'id_series'  => $creditSeries,
            'buyer_name' => 'Credit Pool Buyer ' . $run,
            'created_by' => 0,
            'lines'      => $lines,
        ];

        if ($corrects > 0) {
            $draft['id_corrects'] = $corrects;
        }

        return $draft;
    };

    $check('[C8a] a credit draft with no id_corrects is refused',
        $issueRefusal($creditDraft([$itemLine(2.0)], 0), 'must name the document it corrects'),
        [RuntimeException::class, true]);

    // The cap is the corrected document's own total, and 20.01 is one minor unit
    // over the 20.00 this suite wrote. The vehicle is an ITEM line: since
    // pass3::P3-DOC-02 a credit CHARGE line naming no id_source is refused
    // earlier by guardCreditCharges() (owned by credit-charge-lines [6b]), so a
    // sourceless adjustment line no longer reaches the cap. One unit is inside
    // the two [C9a] just measured, so the quantity guard passes and only the
    // VALUE is over, which is the one thing this arm is about.
    $check('[C8b] a credit above the corrected document\'s total is refused by the cumulative cap',
        $issueRefusal($creditDraft([[
            'line_type'           => DocumentHelper::LINE_ITEM,
            'id_order_item'       => $orderItemId,
            'name'                => 'Credit pool matrix over-cap line',
            'quantity'            => 1,
            'unit_price_tax_excl' => 20.01,
            'unit_price_tax_incl' => 20.01,
            'total_tax_excl'      => 20.01,
            'total_tax_incl'      => 20.01,
            'tax_rate'            => 0.0,
        ]], $invoiceId), 'cumulative credits'),
        [RuntimeException::class, true]);

    // The quantity guard lives OUTSIDE the credit-corridor block, which is why
    // this arm survives a mutation that detaches the corridor.
    $check('[C8c] a credit claiming more units than the invoice issued is refused',
        $issueRefusal($creditDraft([$itemLine(3.0)], $invoiceId), 'exceeds the remaining'),
        [RuntimeException::class, true]);

    $credit = null;
    $creditError = '';

    if ($orderId > 0 && $orderItemId > 0) {
        try {
            $credit = DocumentIssuer::issue($creditDraft([$itemLine(2.0)], $invoiceId), actor: $issuer);
        } catch (\Throwable $e) {
            $creditError = $e->getMessage();
        }
    }

    $creditId = (int) ($credit->id ?? 0);

    if ($creditError !== '') {
        echo "  note [C8d] the credit note was refused: {$creditError}\n";
    }

    $creditRow = $creditId > 0
        ? $observer->setQuery("SELECT status, id_corrects FROM `{$p}alfa_documents` WHERE id = " . $creditId)->loadObject()
        : null;

    $check('[C8d] a credit at exactly the cap issues and names what it corrects', [
        'error'    => $creditError,
        'status'   => $creditRow === null ? -1 : (int) $creditRow->status,
        'corrects' => $creditRow === null ? -1 : (int) $creditRow->id_corrects,
    ], ['error' => '', 'status' => DocumentHelper::STATUS_ISSUED, 'corrects' => $invoiceId]);

    $check('[C9b] once the credit is issued the credit pool has nothing left to draw on',
        $remainingFor($aliasCredit), 0.0);

    // The one list DocumentIssuer, OrderController, OrdersModel and
    // CreditDocumentField all key on — refund attribution and the wallet
    // destination reach the fixture type by construction once it is in here.
    $check('[C9c] the package credit type is in the one list every money guard reads',
        \in_array($aliasCredit, DocumentHelper::creditTypes(), true), true);
} catch (\Throwable $e) {
    // A throw that reaches here is a red result, not a crash: the tally still
    // prints, the census below still runs, and the exit code is still 1.
    $fail++;
    echo "  FAIL the suite threw before it finished\n";
    echo '    got  ', $e::class, ': ', $e->getMessage(), "\n";
    echo "    want no exception\n";
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
$check('[T-clean] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'T-clean');
$check('[T-clean] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);
$check('[T-clean] the run\'s status, this process\'s copy of the status tables, changed no row of the run\'s own tables outside it', ProcessSeam::untouched(), []);

echo "\ndoctype credit pool matrix: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

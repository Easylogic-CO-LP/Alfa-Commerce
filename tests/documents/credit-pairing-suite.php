<?php

/**
 * Which credit document corrects which sales document is stated on the credit type.
 *
 * WHY THIS EXISTS. When an order changes after a document was issued, Alfa
 * issues the correcting document by itself and has to choose its TYPE. It
 * used to look for a credit type whose alias contained the corrected type's
 * alias and otherwise took the first credit type in the list, so a retail
 * receipt was corrected by a credit INVOICE; an order with no sales document
 * got the first sales type, whoever the buyer was. The owner's ruling
 * (w27-correction-document-type, option A, 2026-10-05): a credit type
 * declares the sales types it corrects (credit receipt: retail receipt;
 * credit invoice: invoice); the automatic correction takes the credit type
 * paired with the corrected document's type, and none paired is refused with
 * the reason and nothing numbered; an added amount on an order with no sales
 * document takes the type the shop's own automatic-issue rules choose for it
 * (by buyer), and is refused when they choose none. Nothing falls back to the
 * first type in the list. A merchant sets the pairing on the type's form, a
 * plugin that provides types declares it, and the correction screen names the
 * type it will issue before the operator confirms.
 *
 * THE ARMS. [DP1] a declared pairing is stored, by both provider routes, and
 * read back · [DP2] the registry refuses a pairing that breaks its rule ·
 * [DP3] the built-in pairing, in the install data and the live registry ·
 * [DP4] ★ a retail receipt is corrected by the credit receipt · [DP5] an
 * invoice by the credit invoice · [DP6] ★ a fixture pairing is followed, and
 * the correction issues on that type's own series · [DP7] ★ a sales type no
 * credit type corrects is refused by name, nothing numbered · [DP8] ★ two
 * credit types paired with one sales type: refused by name · [DP9] a disabled
 * credit type corrects nothing · [DP10] w15's refusal of a credit type that
 * needs a tax number the corrected document did not freeze (a pin) · [DP11] ★
 * an added amount on an order with no sales document takes the type the
 * rules of the shop's statuses choose for its buyer · [DP12] ★ and is refused
 * when they choose none or disagree · [DP13] ★ an order whose sales documents
 * are of two types is refused · [DP14] an order with one sales type keeps it
 * · [DP15] ★ the correction screen names the type and its series, and shows a
 * refusal in words · [DP16] ★ the form shows and saves the pairing of a type
 * of the merchant's own · [DP18] no product code of core decides a type from
 * the first of a list · [T0] the fixture types sort after every shop type ·
 * [T1] the teardown leaves nothing. 2026-10-05 (DOC-CORRECTS, after the
 * build): a core test may not name the optional Returns plugin, so its half
 * is the plugin's own rma-credit-pairing suite.
 *
 * FIX PASS, 2026-10-05 (verification of DOC-CORRECTS; owner decisions R2 and
 * provider-declared pairings): [DP19] a credit type set to correct the type
 * but disabled is named · [DP20] a missing default series names the type by
 * its label · [DP21] the modal's strategy row says the refusal, never
 * "available" · [DP22] an added amount on a disabled sales type is refused by
 * name · [DP23] a provider's type corrects what its provider declares: shown
 * read-only, kept against a post, restored by a re-registration; a type of
 * the merchant's own is the merchant's · [DP24] a sales type is not deleted
 * while a credit type is set to correct it · [DP11]/[DP12] re-authored for
 * R2: the rules of every published status, by buyer, and a voided sales
 * document does not decide the type.
 *
 * FIXTURES. Every type this run registers sorts after the shop's types and
 * is paired only with this run's own types; the documents of a core type are
 * issued on series of this run's own that are never the default, and a
 * proposal on a shop series is previewed only, never issued. The status
 * rules the R2 arms read exist only inside one transaction that is rolled
 * back: the shop's published statuses are blanked there and statuses of this
 * run published there, and after the rollback every shop status is read
 * again and must hold the rules it held before. A fixture whose create fails
 * stops the run; only positive ids are recorded, and every teardown statement
 * keyed by ids skips a list with none. Everything is removed by the ids this
 * run recorded.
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
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentDraft;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\IncrementalCorrection;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

// The session this run starts leaves a row in the session table; it is
// removed when the run ends.
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// A status change or an order can hand a message to the mailer: none leaves.
MailOff::engage();

// The site application, as the suites that render the admin screens run:
// its template is found from this working directory.
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');
Form::addFieldPath(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Field');

foreach (['media/com_alfa/joomla.asset.json', 'media/system/joomla.asset.json', 'media/vendor/joomla.asset.json'] as $assetRegistry) {
    $app->getDocument()->getWebAssetManager()->getRegistry()->addRegistryFile($assetRegistry);
}

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// 2026-10-05 (SUITE-HAZARD-2): the shop's statuses are silenced for [DP11]-[DP12] in this
// process's own copy of the statuses table, never in the shop's, not even inside a
// transaction that is rolled back (tests/harness/ProcessSeam.php).
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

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

/** What a call answers, or what it threw: an arm reads either, never dies of it. */
$try = static function (callable $call) {
    try {
        return $call();
    } catch (\Throwable $e) {
        return 'THROWN ' . $e::class . ': ' . $e->getMessage();
    }
};

$unit  = 10 ** Currency::getDefault()->getDecimalPlaces();
$minor = static fn ($v): int => (int) round((float) $v * $unit);

echo "Credit pairing — each credit type states which sales types it corrects\n", str_repeat('=', 74), "\n\n";

$run = substr(bin2hex(random_bytes(4)), 0, 8);
$provider = 'alfa-tests.creditpairing';
$state = [
    'orders' => [], 'userinfo' => [], 'documents' => [], 'series' => [], 'types' => [], 'typeIds' => [],
    'statuses' => [], 'users' => [], 'merchantTypes' => [],
];
$seriesCodes = [];
$torn = false;

/** Record an id the run created: only a positive one, or the run stops before anything else. */
$record = static function (string $bucket, $id, string $what) use (&$state): int {
    $id = (int) $id;

    if ($id <= 0) {
        throw new \RuntimeException("fixture {$what} was not created (id {$id}): the run stops here.");
    }

    $state[$bucket][] = FixtureIds::id([
        'orders' => 'alfa_orders', 'statuses' => 'alfa_orders_statuses', 'series' => 'alfa_document_series', 'users' => 'users',
        'userinfo' => 'alfa_user_info', 'documents' => 'alfa_documents', 'types' => 'alfa_document_types',
    ][$bucket] ?? $bucket, $id);

    return $id;
};

// The aux translation tables of the registry, discovered: a form save may
// write a name row for a fixture type.
$typeAux = array_map('strval', $oracle->setQuery(
    'SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
    . ' AND TABLE_NAME LIKE ' . $oracle->quote($p . 'alfa_document_types%')
    . ' AND COLUMN_NAME = ' . $oracle->quote('id_document_type'),
)->loadColumn() ?: []);

// When the run began: an issued document owes the shop's reconciliation check a delayed run that no id of the run
// names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$sweep = static function () use ($db, $p, &$state, &$torn, &$seriesCodes, $typeAux, $provider, $since): void {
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
    // Only positive ids, and a statement keyed by a list with none is skipped.
    $in = static fn (array $ids): string => implode(',', array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    $delete = static function (string $table, string $column, array $ids) use ($db, $p, $in): void {
        $list = $in($ids);

        if ($list !== '') {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE `{$column}` IN ({$list})")->execute();
        }
    };

    // Every document of a fixture order, captured or not.
    $documents = $state['documents'];
    $orders = $in($state['orders']);

    if ($orders !== '') {
        foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order IN ({$orders})")->loadColumn() ?: [] as $documentId) {
            $documents[] = (int) $documentId;
        }
    }

    $documentList = $in($documents);

    if ($documentList !== '') {
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id IN ({$documentList})")->execute());
        $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id IN ({$documentList})")->execute());
    }

    $guarded(static fn () => $delete('alfa_document_taxes', 'id_document', $documents));
    $guarded(static fn () => $delete('alfa_document_items', 'id_document', $documents));
    $guarded(static fn () => $delete('alfa_documents', 'id', $documents));

    foreach ([
        'alfa_order_activity_log', 'alfa_order_items', 'alfa_order_downloads', 'alfa_order_item_fields',
        'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_contributions', 'alfa_order_cart_rule',
    ] as $table) {
        $guarded(static fn () => $delete($table, 'id_order', $state['orders']));
    }

    $guarded(static fn () => $delete('alfa_inventory_effect_outbox', 'order_id', $state['orders']));
    // The work the orders' changes owed after their commit goes with the orders.
    $guarded(static function () use ($db, $p, $in, $state): void {
        $list = $in($state['orders']);

        if ($list !== '') {
            $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->execute();
        }
    });
    $guarded(static fn () => $delete('alfa_orders', 'id', $state['orders']));
    // The run's product, after the orders and documents that named it: its rows, its stock ledger and its location,
    // by their ids.
    $guarded(static fn () => OwnProduct::cleanup(db: $db));
    $guarded(static fn () => $delete('alfa_user_info', 'id', $state['userinfo']));
    $guarded(static fn () => $delete('user_usergroup_map', 'user_id', $state['users']));
    $guarded(static fn () => $delete('users', 'id', $state['users']));
    $guarded(static fn () => $delete('alfa_orders_statuses', 'id', $state['statuses']));
    $guarded(static fn () => $delete('alfa_document_series', 'id', $state['series']));

    // The codes carry this run's suffix: a series whose id was never captured.
    if ($seriesCodes !== []) {
        $byCode = "FROM `{$p}alfa_document_series` WHERE code IN ("
            . implode(',', array_map(static fn (string $code): string => $db->quote($code), $seriesCodes)) . ')';

        if ((int) $db->setQuery('SELECT COUNT(*) ' . $byCode)->loadResult() > 0) {
            $guarded(static fn () => $db->setQuery('DELETE ' . $byCode)->execute());
        }
    }

    foreach ($typeAux as $auxTable) {
        $list = $in(array_merge($state['typeIds'], $state['merchantTypes']));

        if ($list !== '') {
            $guarded(static fn () => $db->setQuery("DELETE FROM `{$auxTable}` WHERE id_document_type IN ({$list})")->execute());
        }
    }

    // The merchant's own types of this run, by their ids; the provider's by the
    // provider this run invented, which no row anybody else owns carries.
    $guarded(static fn () => $delete('alfa_document_types', 'id', $state['merchantTypes']));
    $guarded(static fn () => $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE provider = " . $db->quote($provider))->execute());

    // Last, after every write above: the delayed runs of the shop's checks the run's writes owed and that have not
    // started.
    $guarded(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a pass in which every statement ran is final: a failed one is retried by the next pass.
    $torn = !$sweepFailed;
};

register_shutdown_function($sweep);

try {
    // ══ FIXTURE TYPES FIRST: DocumentHelper caches the registry on first read ══
    $shopTypes = [];

    foreach ($oracle->setQuery("SELECT alias, quantity_pool FROM `{$p}alfa_document_types` ORDER BY ordering ASC, id ASC")->loadAssocList() ?: [] as $shopType) {
        $shopTypes[(string) $shopType['alias']] = (string) $shopType['quantity_pool'];
    }

    $afterShopTypes = 1 + (int) $oracle->setQuery("SELECT MAX(ordering) FROM `{$p}alfa_document_types`")->loadResult();
    $ns = 'dcpair' . $run;
    $sA = $ns . '.sales_a';           // paired with cA (array route)
    $sN = $ns . '.sales_n';           // paired with nothing
    $sD = $ns . '.sales_d';           // paired with cD1 and cD2
    $sT = $ns . '.sales_t';           // paired with cT, which needs a buyer tax number
    $sX = $ns . '.sales_x';           // paired with cX1 and the disabled cX2
    $sF = $ns . '.sales_f';           // the form arms' sales type
    $sM1 = $ns . '.sales_m1';
    $sM2 = $ns . '.sales_m2';
    $sS = $ns . '.sales_s';           // paired with cS, which has no series
    $sW = $ns . '.sales_w';           // paired only with the disabled cW
    $sY = $ns . '.sales_y';           // disabled after its document was issued
    $sZ = $ns . '.sales_z';           // disabled, and chosen by a rule
    $sV = $ns . '.sales_v';           // paired with cV, a provider's type
    $sU = $ns . '.sales_u';           // paired with nothing and referenced by nothing
    $cA = $ns . '.credit_a';
    $cD1 = $ns . '.credit_d1';
    $cD2 = $ns . '.credit_d2';        // declared through the fluent builder
    $cT = $ns . '.sales_t_credit';    // its alias holds sT's: the alias rule found it too
    $cX1 = $ns . '.credit_x1';
    $cX2 = $ns . '.credit_x2';
    $cF = $ns . '.credit_f';          // declares no pairing
    $cM = $ns . '.credit_m';          // corrects sM2, sM1, sM1: stored once, sorted
    $cS = $ns . '.credit_s';
    $cW = $ns . '.credit_w';
    $cV = $ns . '.credit_v';
    $mC = $ns . '.merchant_credit';   // a type of the merchant's own: no provider
    $mS = $ns . '.merchant_sales';
    $registry = new DocumentTypeRegistry();
    $declared = [];

    $definition = static fn (string $alias, string $family, bool $taxId = false): array => [
        'alias'                 => $alias,
        'family'                => $family,
        'quantity_pool'         => $family,
        'shows_prices'          => 1,
        'movement_mode'         => $family === DocumentHelper::FAMILY_SALES ? 'optional' : 'none',
        'requires_original'     => $family === DocumentHelper::FAMILY_SALES ? 'no' : 'required',
        'requires_buyer_tax_id' => $taxId ? 1 : 0,
        'stock_effect'          => DocumentHelper::STOCK_EFFECT_NONE,
        'ordering'              => $afterShopTypes,
    ];

    /** Register one type; a pairing the registry does not take is recorded, and the type registered without it. */
    $register = static function (array $definition, ?array $corrects) use ($registry, $provider, &$state, &$declared, $record): void {
        $alias = (string) $definition['alias'];
        $declared[$alias] = '';

        try {
            $row = $registry->register(
                definition: $corrects === null ? $definition : $definition + ['corrects' => $corrects],
                provider: $provider,
                providerVersion: '1.0.0',
            );
        } catch (\Throwable $e) {
            $declared[$alias] = $e->getMessage();
            $row = $registry->register(definition: $definition, provider: $provider, providerVersion: '1.0.0');
        }

        $record('typeIds', $row->id ?? 0, 'type ' . $alias);
        $state['types'][] = FixtureIds::id('alfa_document_types', $alias);
    };

    foreach ([$sA, $sN, $sD, $sT, $sX, $sF, $sM1, $sM2, $sS, $sW, $sY, $sZ, $sV, $sU] as $alias) {
        $register($definition($alias, DocumentHelper::FAMILY_SALES), null);
    }

    $register($definition($cA, DocumentHelper::FAMILY_CREDIT), [$sA]);
    $register($definition($cD1, DocumentHelper::FAMILY_CREDIT), [$sD]);
    $register($definition($cT, DocumentHelper::FAMILY_CREDIT, true), [$sT]);
    $register($definition($cX1, DocumentHelper::FAMILY_CREDIT), [$sX]);
    $register($definition($cX2, DocumentHelper::FAMILY_CREDIT), [$sX]);
    $register($definition($cF, DocumentHelper::FAMILY_CREDIT), null);
    $register($definition($cM, DocumentHelper::FAMILY_CREDIT), [$sM2, $sM1, $sM1, ' ']);
    $register($definition($cS, DocumentHelper::FAMILY_CREDIT), [$sS]);
    $register($definition($cW, DocumentHelper::FAMILY_CREDIT), [$sW]);
    $register($definition($cV, DocumentHelper::FAMILY_CREDIT), [$sV]);

    // The fluent route a provider is told to use.
    $declared[$cD2] = '';

    try {
        $fluent = $registry->type($cD2)
            ->family(DocumentHelper::FAMILY_CREDIT)
            ->pool(DocumentHelper::POOL_CREDIT)
            ->movement('none')
            ->requiresOriginal('required')
            ->stockEffect(DocumentHelper::STOCK_EFFECT_NONE)
            ->ordering($afterShopTypes)
            ->corrects($sD)
            ->register($provider, '1.0.0');
    } catch (\Throwable $e) {
        $declared[$cD2] = $e->getMessage();
        $fluent = $registry->register(definition: $definition($cD2, DocumentHelper::FAMILY_CREDIT), provider: $provider, providerVersion: '1.0.0');
    }

    $record('typeIds', $fluent->id ?? 0, 'type ' . $cD2);
    $state['types'][] = FixtureIds::id('alfa_document_types', $cD2);

    // Two types of the merchant's own: no provider registered them, so no
    // provider's sync reaches them. The credit one corrects sF.
    foreach ([[$mS, DocumentHelper::FAMILY_SALES, ''], [$mC, DocumentHelper::FAMILY_CREDIT, $sF]] as [$alias, $family, $corrects]) {
        $row = (object) [
            'alias' => $alias, 'family' => $family, 'quantity_pool' => $family, 'shows_prices' => 1,
            'movement_mode' => 'none', 'corrects' => $corrects, 'requires_buyer_tax_id' => 0, 'stock_effect' => DocumentHelper::STOCK_EFFECT_NONE,
            'default_layout' => '', 'icon' => '', 'color' => '', 'ordering' => $afterShopTypes, 'state' => 1, 'is_core' => 0,
            'provider' => '', 'provider_version' => '', 'created' => gmdate('Y-m-d H:i:s'),
        ];

        try {
            $db->insertObject('#__alfa_document_types', $row, 'id');
        } catch (\Throwable $e) {
            // Before this unit's column existed: the row without it.
            unset($row->corrects);
            $db->insertObject('#__alfa_document_types', $row, 'id');
        }

        $record('merchantTypes', $row->id ?? 0, 'merchant type ' . $alias);
        $state['types'][] = FixtureIds::id('alfa_document_types', $alias);
    }

    // Disabled by the merchant before the registry is read: two credit types
    // and a sales type a rule names. And a SALES type row that carries a
    // pairing written past the registry, which refuses one: only a credit
    // type corrects.
    foreach ([$cX2, $cW, $sZ] as $alias) {
        $db->setQuery("UPDATE `{$p}alfa_document_types` SET state = 0 WHERE alias = " . $db->quote($alias))->execute();
    }

    $strayPairing = $try(static fn () => $db->setQuery(
        "UPDATE `{$p}alfa_document_types` SET corrects = " . $db->quote($sN) . ' WHERE alias = ' . $db->quote($sM1)
    )->execute());

    // ══ [DP2] the registry refuses a pairing that breaks its rule ══════════
    $refusal = static function (array $definition) use ($registry, $provider, $oracle, $p): array {
        $message = '';

        try {
            $registry->register(definition: $definition, provider: $provider, providerVersion: '1.0.0');
        } catch (\Throwable $e) {
            $message = $e->getMessage();
        }

        return [
            'row'     => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE alias = " . $oracle->quote((string) $definition['alias']))->loadResult(),
            'message' => $message,
        ];
    };

    $badSales = $refusal($definition($ns . '.bad_sales', DocumentHelper::FAMILY_SALES) + ['corrects' => [$sA]]);
    $badTarget = $refusal($definition($ns . '.bad_target', DocumentHelper::FAMILY_CREDIT) + ['corrects' => [DocumentHelper::TYPE_DELIVERY_NOTE]]);
    $badUnknown = $refusal($definition($ns . '.bad_unknown', DocumentHelper::FAMILY_CREDIT) + ['corrects' => [$ns . '.nowhere']]);
    $badParams = $refusal($definition($ns . '.bad_params', DocumentHelper::FAMILY_CREDIT) + ['params' => ['corrects' => [$sA]]]);

    $check('[DP2] the registry refuses, and writes nothing for: a sales type that declares what it corrects, a credit type naming a type that is not a sales type or that does not exist, and a pairing hidden in params',
        [
            'sales_type'  => [$badSales['row'], str_contains($badSales['message'], 'only a credit type corrects')],
            'not_sales'   => [$badTarget['row'], str_contains($badTarget['message'], "'core.delivery_note' is not one")],
            'unknown'     => [$badUnknown['row'], str_contains($badUnknown['message'], "'{$ns}.nowhere' is not one")],
            'in_params'   => [$badParams['row'], str_contains($badParams['message'], "semantics never live in params ('corrects'")],
        ],
        ['sales_type' => [0, true], 'not_sales' => [0, true], 'unknown' => [0, true], 'in_params' => [0, true]]);

    // ══ [DP1] a declared pairing is stored and read back ═══════════════════
    $stored = static fn (string $alias) => $oracle->setQuery("SELECT corrects FROM `{$p}alfa_document_types` WHERE alias = " . $oracle->quote($alias))->loadResult();
    $storedNow = static fn (string $alias) => $try(static fn () => $stored($alias));

    $check('[DP1] ★ a provider\'s declared pairing is stored on the credit type, by the array route and by the fluent ->corrects(), once and sorted, and DocumentHelper reads it back',
        [
            'taken'    => array_filter($declared, static fn (string $error): bool => $error !== ''),
            'stored'   => $try(static fn (): array => [$stored($cA), $stored($cD1), $stored($cD2), $stored($cM), $stored($cF), $stored($sA)]),
            'read'     => $try(static fn (): array => [DocumentHelper::correctedTypes($cA), DocumentHelper::correctedTypes($cM), DocumentHelper::correctedTypes($sA)]),
        ],
        [
            'taken'    => [],
            'stored'   => [$sA, $sD, $sD, $sM1 . ',' . $sM2, '', ''],
            'read'     => [[$sA], [$sM1, $sM2], []],
        ]);

    // ══ [T0] the fixture types sort after every shop type ══════════════════
    $position = array_flip(array_keys(DocumentHelper::typeRows()));
    $runTypes = $state['types'];

    $check('[T0] while this run is on, every type it registers sorts after every type the shop has, the first credit and sales types are the shop\'s, and no alias of the run carries the name of a shop type',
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
        ['non_vacuous' => [27, true, true], 'after_shop' => true, 'first' => [false, false], 'named' => []]);

    if (!DocumentHelper::isIssuerEnabled()) {
        $skipped('[DP3]-[DP24]', 'documents_issuer is not com_alfa on this site');

        throw new \RuntimeException('skip');
    }

    // ══ [DP3] the built-in pairing ══════════════════════════════════════════
    $install = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');

    $check('[DP3] ★ the built-in pairing: the install data gives the credit invoice the invoice and the credit receipt the retail receipt, the live registry holds the same, and the pairing answers each built-in sales type with its own credit type',
        [
            'install' => [
                (bool) preg_match('/`movement_mode`[^\n]*\n\s*`corrects` varchar\(1000\) NOT NULL DEFAULT \'\'/', $install),
                // Re-authored 2026-10-09 (UNINSTALL-KEEP): the seed rows are SELECTs of a
                // guarded INSERT ... SELECT now, each with its id, no longer VALUES tuples.
                (bool) preg_match("/SELECT \d+, 'core\.credit_invoice',[^\n]*'core\.invoice',/", $install),
                (bool) preg_match("/SELECT \d+, 'core\.credit_receipt',[^\n]*'core\.retail_receipt',/", $install),
            ],
            'live'    => $try(static fn (): array => [
                $stored(DocumentHelper::TYPE_CREDIT_INVOICE),
                $stored(DocumentHelper::TYPE_CREDIT_RECEIPT),
                $stored(DocumentHelper::TYPE_INVOICE),
                $stored(DocumentHelper::TYPE_RETAIL_RECEIPT),
            ]),
            'paired'  => $try(static fn (): array => [
                DocumentHelper::pairedCreditType(DocumentHelper::TYPE_INVOICE)->alias,
                DocumentHelper::pairedCreditType(DocumentHelper::TYPE_RETAIL_RECEIPT)->alias,
                DocumentHelper::pairedCreditType(DocumentHelper::TYPE_DELIVERY_NOTE)->paired,
            ]),
        ],
        [
            'install' => [true, true, true],
            'live'    => [DocumentHelper::TYPE_INVOICE, DocumentHelper::TYPE_RETAIL_RECEIPT, '', ''],
            'paired'  => [DocumentHelper::TYPE_CREDIT_INVOICE, DocumentHelper::TYPE_CREDIT_RECEIPT, []],
        ]);

    // ══ the fixture shop: an identity, series, orders ═══════════════════════
    $superId = (int) $db->setQuery(
        "SELECT u.id FROM `{$p}users` u JOIN `{$p}user_usergroup_map` m ON m.user_id = u.id
          WHERE m.group_id = 8 ORDER BY u.id ASC LIMIT 1"
    )->loadResult();
    // The orders' line is a product of the run's own: an unpublished copy of the shop's first product that tracks no
    // stock, so no storefront lists it and no line of the run reaches a shop product. The shop's product is only read.
    $shopItemId = (int) $db->setQuery("SELECT id FROM `{$p}alfa_items` ORDER BY id ASC LIMIT 1")->loadResult();
    $itemId = $shopItemId > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItemId, tag: 'cpr' . bin2hex(random_bytes(4)), columns: ['state' => 0]) : 0;
    $quietStatus = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses` WHERE state = 1 AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = '' ORDER BY id ASC LIMIT 1"
    )->loadResult();

    if ($superId <= 0 || $itemId <= 0 || $quietStatus <= 0) {
        $skipped('[DP4]-[DP24]', 'this install lacks a Super User, an item or a status that issues nothing');

        throw new \RuntimeException('skip');
    }

    $super = $container->get(UserFactoryInterface::class)->loadUserById($superId);
    $app->loadIdentity($super);
    $language = DocumentHelper::defaultLanguageTag();

    /** A series of this run: the default of a fixture type, or a non-default one of a core type. */
    $makeSeries = static function (string $docType, string $tag, bool $default) use ($db, $run, &$seriesCodes, $record): int {
        $code = 'DP' . $tag . strtoupper($run);
        $seriesCodes[] = $code;
        $row = (object) [
            'doc_type' => $docType, 'code' => $code, 'title' => 'credit pairing fixture ' . $run,
            'prefix' => $code . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0,
            'current_year' => null, 'seller_name' => 'Credit Pairing Fixture Seller', 'is_default' => $default ? 1 : 0,
            'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0,
        ];
        $db->insertObject('#__alfa_document_series', $row, 'id');

        return $record('series', $row->id ?? 0, 'series ' . $code);
    };

    $series = [];

    // cS and cW have no series: cS's correction finds none, cW's is refused first.
    foreach ([
        $sA => 'SA', $sN => 'SN', $sD => 'SD', $sT => 'ST', $sS => 'SS', $sW => 'SW', $sY => 'SY',
        $cA => 'CA', $cD1 => 'CD', $cD2 => 'CE', $cT => 'CT',
    ] as $alias => $tag) {
        $series[$alias] = $makeSeries($alias, $tag, true);
    }

    $series[DocumentHelper::TYPE_INVOICE] = $makeSeries(DocumentHelper::TYPE_INVOICE, 'IN', false);
    $series[DocumentHelper::TYPE_RETAIL_RECEIPT] = $makeSeries(DocumentHelper::TYPE_RETAIL_RECEIPT, 'RR', false);

    /** A disposable order with one line; a customer account makes it a known buyer's. */
    $makeOrder = static function (string $arm, float $qty, int $userId = 0)
    use ($db, $itemId, $quietStatus, $run, $record): array {
        $address = (object) [
            'id_user' => 0,
            'name'    => "Credit Pairing {$arm} {$run}",
            'email'   => 'creditpairing.' . strtolower($arm) . '.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $addressId = $record('userinfo', $address->id ?? 0, 'address ' . $arm);

        $created = OrderCreator::create(draft: [
            'id_user'             => $userId,
            'customer_name'       => (string) $address->name,
            'customer_email'      => (string) $address->email,
            'customer_is_guest'   => $userId > 0 ? 0 : 1,
            'id_order_status'     => $quietStatus,
            'id_address_delivery' => $addressId,
            'id_address_invoice'  => $addressId,
            'source'              => 'admin',
            'created_by'          => 0,
            'actor_name'          => 'Credit pairing suite',
            'deduct_stock'        => false,
            'lines'               => [[
                'id_item'              => $itemId,
                'quantity'             => $qty,
                'name'                 => json_encode(['en_gb' => "Credit Pairing {$arm}"], JSON_UNESCAPED_UNICODE),
                'sku'                  => 'DCP-' . strtoupper($arm) . '-' . $run,
                'unit_price_tax_excl'  => 10.00,
                'unit_price_tax_incl'  => 12.40,
                'total_price_tax_excl' => 10.00 * $qty,
                'total_price_tax_incl' => 12.40 * $qty,
                'tax_rate'             => 24.0,
            ]],
        ]);

        $orderId = $record('orders', $created->orderId ?? 0, 'order ' . $arm);
        $lineId = (int) ($created->lineIds[0] ?? 0);

        if ($lineId <= 0) {
            throw new \RuntimeException("fixture order {$arm} has no line: the run stops here.");
        }

        return [$orderId, $lineId];
    };

    /** Issue a sales document of a type on a series of this run, for some units. */
    $issueSales = static function (int $orderId, int $lineId, float $qty, string $docType, int $seriesId)
    use ($language, $record): object {
        $document = DocumentIssuer::issue([
            'doc_type'   => $docType,
            'id_order'   => $orderId,
            'id_series'  => $seriesId,
            'language'   => $language,
            'buyer_name' => 'Credit Pairing Buyer',
            'lines'      => DocumentDraft::lines(
                orderId:     $orderId,
                docType:     $docType,
                picks:       [$lineId => ['selected' => 1, 'quantity' => $qty]],
                chargePicks: ['shipping' => [], 'fees' => [], 'rules' => []],
                correctsId:  0,
                language:    $language,
            ),
        ], true, false);
        $record('documents', $document->id ?? 0, 'document of ' . $docType);

        return $document;
    };

    /** Edit the order line's quantity, as an ordinary order save would; one line of this run only. */
    $setQuantity = static function (int $lineId, float $qty) use ($db, $p): void {
        if ($lineId <= 0) {
            throw new \RuntimeException('no order line to edit: the run stops here.');
        }

        $db->setQuery(
            "UPDATE `{$p}alfa_order_items` SET quantity = {$qty}, total_price_tax_excl = " . (10.00 * $qty)
            . ', total_price_tax_incl = ' . (12.40 * $qty) . ' WHERE id = ' . $lineId
        )->execute();
    };

    /**
     * The counters a misdirected correction could move, committed: the
     * default series of every shop type, and every series of this run.
     */
    $watched = array_values(array_unique(array_merge($state['series'], array_filter(array_map(
        static fn (string $alias): int => (int) DocumentHelper::defaultSeriesId($alias),
        array_keys($shopTypes),
    )))));
    $counters = static fn (): array => array_map('intval', $oracle->setQuery(
        "SELECT id, next_number FROM `{$p}alfa_document_series` WHERE id IN (" . implode(',', $watched) . ') ORDER BY id'
    )->loadAssocList('id', 'next_number') ?: []);

    $docCount = static fn (int $orderId): int => (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $orderId
    )->loadResult();

    /** The type a proposal would issue: its draft's, or the one a missing series names. */
    $typeOf = static fn (object $proposal): string => (string) ($proposal->draft['doc_type'] ?? ($proposal->doc_type ?? ''));

    /** A credit for one unit of a document of the order, proposed after the line went from 2 to 1. */
    $creditCase = static function (string $arm, string $docType, int $seriesId) use ($makeOrder, $issueSales, $setQuantity): array {
        [$orderId, $lineId] = $makeOrder($arm, 2);
        $document = $issueSales($orderId, $lineId, 2, $docType, $seriesId);
        $setQuantity($lineId, 1);

        return [$orderId, $lineId, $document];
    };

    // ══ [DP4] a retail receipt is corrected by the credit receipt ══════════
    [$orderR, , $receiptR] = $creditCase('rr', DocumentHelper::TYPE_RETAIL_RECEIPT, $series[DocumentHelper::TYPE_RETAIL_RECEIPT]);
    $proposalR = IncrementalCorrection::propose($orderR, (int) $receiptR->id, $super);
    $receiptSeries = DocumentHelper::defaultSeriesId(DocumentHelper::TYPE_CREDIT_RECEIPT);

    $check('[DP4] ★ a retail receipt is corrected by the CREDIT RECEIPT — previewed on its own series where the shop has one, refused for want of one where it has none — never by the credit invoice',
        ['type' => $typeOf($proposalR), 'answer' => [$proposalR->available, $proposalR->reason]],
        [
            'type'   => DocumentHelper::TYPE_CREDIT_RECEIPT,
            'answer' => $receiptSeries === null ? [false, 'no_series'] : [true, ''],
        ]);

    // ══ [DP5] an invoice is corrected by the credit invoice ═════════════════
    [$orderI, , $invoiceI] = $creditCase('in', DocumentHelper::TYPE_INVOICE, $series[DocumentHelper::TYPE_INVOICE]);
    $proposalI = IncrementalCorrection::propose($orderI, (int) $invoiceI->id, $super);
    $invoiceSeries = DocumentHelper::defaultSeriesId(DocumentHelper::TYPE_CREDIT_INVOICE);

    $check('[DP5] an invoice is corrected by the CREDIT INVOICE, on its own series',
        ['type' => $typeOf($proposalI), 'answer' => [$proposalI->available, $proposalI->reason]],
        [
            'type'   => DocumentHelper::TYPE_CREDIT_INVOICE,
            'answer' => $invoiceSeries === null ? [false, 'no_series'] : [true, ''],
        ]);

    // ══ [DP6] a fixture pairing is followed, and issued on its own series ══
    [$orderA, , $saleA] = $creditCase('a', $sA, $series[$sA]);
    $proposalA = IncrementalCorrection::propose($orderA, (int) $saleA->id, $super);

    // [DP15]'s screen is read while this proposal is still to be issued.
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $app->getSession()->set('session.counter', 2);

    $render = static function (string $viewName, string $layout, array $query, ?object $model = null) use ($app, $factory): string {
        foreach ($query as $key => $value) {
            $app->getInput()->set($key, $value);
        }

        $app->getMessageQueue(true);
        $app->getDocument()->setToolbar(
            'toolbar',
            Factory::getContainer()->get(\Joomla\CMS\Toolbar\ToolbarFactoryInterface::class)->createToolbar('toolbar'),
        );

        $view = $factory->createView($viewName, 'Administrator', 'Html', ['base_path' => JPATH_COMPONENT_ADMINISTRATOR]);
        $view->setModel($model ?? $factory->createModel($viewName, 'Administrator', ['ignore_request' => true]), true);
        $view->setDocument($app->getDocument());
        $view->setLayout($layout);

        $html = '';
        $level = ob_get_level();
        ob_start();

        try {
            $view->display();
            $html = (string) ob_get_contents();
        } catch (\Throwable $e) {
            $html = '!!RAISED ' . $e::class . ': ' . $e->getMessage() . '!!';
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            foreach (array_keys($query) as $key) {
                $app->getInput()->set($key, null);
            }
        }

        return $html;
    };

    $xpathOf = static function (string $html): \DOMXPath {
        $page = new \DOMDocument();
        $page->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($page);
    };

    $screenA = $render('Order', 'edit_correction', ['id_order' => $orderA, 'id_source' => (int) $saleA->id]);

    $countersA = $counters();
    $issuedA = null;

    // Issued only on this run's own type and series: a proposal on any other
    // type would draw a number from a shop series.
    if (($proposalA->draft['doc_type'] ?? '') === $cA && (int) ($proposalA->draft['id_series'] ?? 0) === $series[$cA]) {
        $issuedA = IncrementalCorrection::issue($orderA, (int) $saleA->id, (string) $proposalA->fingerprint, $super)->issued;

        if ((int) ($issuedA->id ?? 0) > 0) {
            $record('documents', $issuedA->id, 'credit of ' . $cA);
        }
    }

    $movedA = [];

    foreach ($counters() as $seriesId => $next) {
        if ($next !== ($countersA[$seriesId] ?? $next)) {
            $movedA[] = (int) $seriesId;
        }
    }

    $check('[DP6] ★ a document of a sales type paired with one credit type is corrected by THAT type, on that type\'s own series, and issuing it moves that series\' counter alone',
        [
            'proposed' => [$typeOf($proposalA), $proposalA->available, (int) ($proposalA->draft['id_series'] ?? 0)],
            'issued'   => $issuedA === null ? null : [(string) $issuedA->doc_type, (int) $issuedA->id_series, (int) $issuedA->id_corrects, $minor($issuedA->total_tax_incl)],
            'counters' => $issuedA === null ? null : $movedA,
        ],
        [
            'proposed' => [$cA, true, $series[$cA]],
            'issued'   => [$cA, $series[$cA], (int) $saleA->id, 1240],
            'counters' => [$series[$cA]],
        ]);

    // ══ [DP7] a sales type no credit type corrects: refused by name ════════
    [$orderN, , $saleN] = $creditCase('n', $sN, $series[$sN]);
    $countersN = $counters();
    $docsN = $docCount($orderN);
    $proposalN = IncrementalCorrection::propose($orderN, (int) $saleN->id, $super);
    // The confirmation path too. It is confirmed with no fingerprint: it
    // re-derives the proposal and must refuse for the pairing before any
    // number is drawn, while a proposal that were available could only be
    // refused as changed, never issued onto a shop series.
    $issueN = IncrementalCorrection::issue($orderN, (int) $saleN->id, '', $super);
    $nameN = "Order #{$orderN}, document {$saleN->number_formatted} (Sales N)";

    $check('[DP7] ★ a document of a sales type that no credit type corrects is REFUSED by name — the order, the document and its type — before anything is drafted: the confirmation issues nothing and no series counter moves',
        [
            'proposal' => [$proposalN->available, $proposalN->reason, $proposalN->detail, $proposalN->draft, $proposalN->fingerprint],
            'issue'    => [$issueN->issued, $issueN->proposal->reason],
            'numbered' => [$counters() === $countersN, $docCount($orderN) - $docsN],
            'sentence' => Text::_('COM_ALFA_CORRECTION_REASON_NO_CREDIT_TYPE') !== 'COM_ALFA_CORRECTION_REASON_NO_CREDIT_TYPE',
        ],
        [
            'proposal' => [false, 'no_credit_type', $nameN, null, ''],
            'issue'    => [null, 'no_credit_type'],
            'numbered' => [true, 0],
            'sentence' => true,
        ]);

    // ══ [DP8] two credit types paired with one sales type: refused ═════════
    [$orderD, , $saleD] = $creditCase('d', $sD, $series[$sD]);
    $countersD = $counters();
    $proposalD = IncrementalCorrection::propose($orderD, (int) $saleD->id, $super);
    $issueD = IncrementalCorrection::issue($orderD, (int) $saleD->id, '', $super);

    $check('[DP8] ★ a document of a sales type that TWO credit types correct is refused by name, naming both, and nothing is numbered — neither is taken because it comes first',
        [
            'proposal' => [$proposalD->available, $proposalD->reason, $proposalD->detail],
            'issue'    => [$issueD->issued, $issueD->proposal->reason],
            'numbered' => $counters() === $countersD,
            'paired'   => $try(static fn (): array => (array) DocumentHelper::pairedCreditType($sD)),
        ],
        [
            'proposal' => [false, 'credit_type_ambiguous', "Order #{$orderD}, document {$saleD->number_formatted} (Sales D). Credit types set to correct it: Credit D1, Credit D2"],
            'issue'    => [null, 'credit_type_ambiguous'],
            'numbered' => true,
            'paired'   => ['alias' => '', 'paired' => [$cD1, $cD2], 'disabled' => []],
        ]);

    // ══ [DP9] a disabled credit type corrects nothing ══════════════════════
    $check('[DP9] a credit type the merchant disabled corrects nothing: the one enabled type paired with the sales type answers alone; and a sales type row carrying a pairing corrects nothing either',
        [
            'disabled' => $try(static fn (): array => (array) DocumentHelper::pairedCreditType($sX)),
            'stray'    => [$strayPairing === true, $try(static fn (): array => (array) DocumentHelper::pairedCreditType($sN))],
        ],
        [
            'disabled' => ['alias' => $cX1, 'paired' => [$cX1], 'disabled' => [$cX2]],
            'stray'    => [true, ['alias' => '', 'paired' => [], 'disabled' => []]],
        ]);

    // ══ [DP10] w15: the frozen buyer lacks the tax number the type needs ═══
    [$orderT, , $saleT] = $creditCase('t', $sT, $series[$sT]);
    $proposalT = IncrementalCorrection::propose($orderT, (int) $saleT->id, $super);

    $check('[DP10] (pin) a credit type that needs a buyer tax number the corrected document did not freeze is refused as before: the buyer is corrected by Void & Replace first',
        [$proposalT->available, $proposalT->reason, $proposalT->detail],
        [false, IncrementalCorrection::REASON_BUYER_INSUFFICIENT, 'buyer_vat_number']);

    // ══ [DP19] the only paired credit type is disabled: named ═════════════
    [$orderW, , $saleW] = $creditCase('w', $sW, $series[$sW]);
    $countersW = $counters();
    $proposalW = IncrementalCorrection::propose($orderW, (int) $saleW->id, $super);
    $issueW = IncrementalCorrection::issue($orderW, (int) $saleW->id, '', $super);

    $check('[DP19] ★ a document whose type is corrected only by a credit type the merchant disabled is refused with that cause: the sentence says the type is disabled and the detail names it — not "none is set" — and nothing is numbered',
        [
            'proposal' => [$proposalW->available, $proposalW->reason, $proposalW->detail],
            'issue'    => [$issueW->issued, $issueW->proposal->reason],
            'numbered' => $counters() === $countersW,
            'sentence' => str_contains(Text::_('COM_ALFA_CORRECTION_REASON_CREDIT_TYPE_DISABLED'), 'is disabled'),
        ],
        [
            'proposal' => [false, 'credit_type_disabled', "Order #{$orderW}, document {$saleW->number_formatted} (Sales W). Set to correct it, but disabled: Credit W"],
            'issue'    => [null, 'credit_type_disabled'],
            'numbered' => true,
            'sentence' => true,
        ]);

    // ══ [DP20] no default series: the type named by its label ═════════════
    [$orderS, , $saleS] = $creditCase('s', $sS, $series[$sS]);
    $countersS = $counters();
    $proposalS = IncrementalCorrection::propose($orderS, (int) $saleS->id, $super);

    $check('[DP20] ★ a correction whose type has no published default series is refused naming the type by its label, never its alias, and the sentence says to create or publish a series for it; nothing is numbered',
        [
            'proposal' => [$proposalS->available, $proposalS->reason, $proposalS->detail, $proposalS->doc_type ?? null],
            'numbered' => $counters() === $countersS,
            'sentence' => [
                str_contains(Text::_('COM_ALFA_CORRECTION_REASON_NO_SERIES'), 'Create a numbering series for it'),
                str_contains(Text::_('COM_ALFA_CORRECTION_REASON_NO_SERIES'), 'Document Series'),
            ],
        ],
        [
            'proposal' => [false, 'no_series', 'Credit S', $cS],
            'numbered' => true,
            'sentence' => [true, true],
        ]);

    // ══ [DP21] the modal's strategy row says the refusal ══════════════════
    $strategyRow = static function (int $orderId, int $sourceId) use ($render, $xpathOf): ?string {
        $row = $xpathOf($render('Order', 'edit_correction', ['id_order' => $orderId, 'id_source' => $sourceId]))
            ->query('//tr[@data-strategy="incremental"]')->item(0);

        return $row === null ? null : trim((string) preg_replace('/\s+/', ' ', $row->textContent));
    };
    $available = Text::_('COM_ALFA_STRATEGY_AVAILABLE');
    $rows = [
        'no_credit_type'        => $strategyRow($orderN, (int) $saleN->id),
        'credit_type_ambiguous' => $strategyRow($orderD, (int) $saleD->id),
        'credit_type_disabled'  => $strategyRow($orderW, (int) $saleW->id),
        'no_series'             => $strategyRow($orderS, (int) $saleS->id),
    ];

    $check('[DP21] ★ under a refusal of the type or its series, the correction modal\'s "Correct the difference" row says why, in the refusal\'s own sentence, and never "available"',
        array_map(
            static fn (?string $row): ?array => $row === null ? null : [str_contains($row, $available)],
            $rows,
        ) + ['sentences' => array_map(
            static fn (string $reason, ?string $row): bool => $row !== null
                && str_contains($row, trim((string) preg_replace('/\s+/', ' ', Text::_('COM_ALFA_CORRECTION_REASON_' . strtoupper($reason))))),
            array_keys($rows),
            $rows,
        )],
        [
            'no_credit_type' => [false], 'credit_type_ambiguous' => [false], 'credit_type_disabled' => [false], 'no_series' => [false],
            'sentences' => [true, true, true, true],
        ]);

    // ══ [DP22] an added amount on a sales type the merchant disabled ═══════
    [$orderY, $lineY] = $makeOrder('y', 1);
    $saleY = $issueSales($orderY, $lineY, 1, $sY, $series[$sY]);
    $setQuantity($lineY, 2);
    // Disabled after its document was issued; this request reads the row as
    // the next request will (the registry is read once per request).
    $db->setQuery("UPDATE `{$p}alfa_document_types` SET state = 0 WHERE alias = " . $db->quote($sY))->execute();
    DocumentHelper::typeRow($sY)->state = 0;
    $countersY = $counters();
    $proposalY = IncrementalCorrection::propose($orderY, 0, $super);

    $check('[DP22] ★ an added amount on an order whose sales type was disabled after its document was issued is refused by name — the order and the type — not in the issuer\'s words, and nothing is numbered',
        [
            'proposal' => [$proposalY->available, $proposalY->direction, $proposalY->reason, $proposalY->detail],
            'jargon'   => str_contains((string) $proposalY->detail, 'DocumentIssuer'),
            'numbered' => [$counters() === $countersY, $docCount($orderY)],
        ],
        [
            'proposal' => [false, IncrementalCorrection::DIRECTION_POSITIVE, 'sales_type_disabled', "Order #{$orderY}: Sales Y"],
            'jargon'   => false,
            'numbered' => [true, 1],
        ]);

    // ══ [DP11]/[DP12] an order with no sales document, by buyer ════════════
    // 2026-10-05 (DOC-CORRECTS fix pass, owner decision R2): "the type the
    // shop's own automatic-issue rules choose for that order (receipt or
    // invoice, by buyer)" is the rules of EVERY published status applied to
    // the order's buyer: one type is taken; none, or two that disagree, is
    // refused by name. The build's arms read the rules of the order's current
    // status on unpublished statuses; they are re-authored here. A buyer is a
    // guest, a consumer (an account in Registered) or a business buyer (an
    // account in Registered and Author, Author being the business group of
    // these rules). The rules exist only inside a transaction rolled back.
    $makeUser = static function (string $who, array $groups) use ($db, $p, $run, $record): int {
        $user = (object) [
            'name' => "Credit Pairing {$who} {$run}", 'username' => 'dcpair_' . $who . '_' . $run,
            'email' => 'dcpair.' . $who . '.' . $run . '@example.test', 'password' => '', 'block' => 1,
            'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'activation' => '', 'params' => '{}',
        ];
        $db->insertObject('#__users', $user, 'id');
        $userId = $record('users', $user->id ?? 0, 'user ' . $who);

        foreach ($groups as $groupId) {
            $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$userId}, " . (int) $groupId . ')')->execute();
        }

        return $userId;
    };

    $registered = 2;
    $business = 3;
    $groupsExist = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}usergroups` WHERE id IN ({$registered}, {$business})")->loadResult() === 2;

    if (!$groupsExist) {
        throw new \RuntimeException('the usergroups Registered (2) and Author (3) these rules name do not exist here: the run stops.');
    }

    $consumerId = $makeUser('consumer', [$registered]);
    $businessId = $makeUser('business', [$registered, $business]);
    [$orderGuest, ] = $makeOrder('guest', 1);
    [$orderConsumer, ] = $makeOrder('consumer', 1, $consumerId);
    [$orderBusiness, ] = $makeOrder('business', 1, $businessId);
    // The order's only sales document is voided: it does not set the type.
    [$orderVoided, $lineVoided] = $makeOrder('voided', 1);
    $voided = $issueSales($orderVoided, $lineVoided, 1, $sA, $series[$sA]);
    DocumentIssuer::void(documentId: (int) $voided->id, reason: 'credit pairing suite ' . $run . ': the only sales document is voided', actorId: $superId);

    $receipt = DocumentHelper::TYPE_RETAIL_RECEIPT;
    $invoice = DocumentHelper::TYPE_INVOICE;
    $byBuyer = [
        ['usergroups' => [(string) $business], 'series' => $invoice],
        ['usergroups' => [], 'series' => $receipt],
    ];
    $shopRules = static fn (): array => array_map(
        static fn (array $row): string => (string) $row['rules'],
        $oracle->setQuery(
            "SELECT id, COALESCE(issues_doc_rules, '') AS rules FROM `{$p}alfa_orders_statuses` WHERE state = 1 ORDER BY id"
        )->loadAssocList('id') ?: [],
    );
    /** What a proposal answers: the type it would issue when it is not refused for its type, else the refusal. */
    $answer = static function (int $orderId) use ($super, $typeOf): array {
        $proposal = IncrementalCorrection::propose($orderId, 0, $super);

        return \in_array($proposal->reason, ['', 'no_series'], true)
            ? [$proposal->direction, $typeOf($proposal)]
            : [$proposal->direction, $proposal->reason, $proposal->detail];
    };
    $rulesBefore = $shopRules();
    $answers = [];
    ProcessSeam::engage($db, 'alfa_orders_statuses');
    $db->transactionStart();

    try {
        // Every published status of the shop issues nothing, inside this
        // transaction only; the statuses of this run carry the rules.
        ProcessSeam::update('alfa_orders_statuses', ['issues_doc_rules' => null], ['state' => 1]);
        $check('[SH1] the shop\'s statuses are silenced in this process only: no shop row changed', ProcessSeam::untouched(), []);
        $publish = static function (?array $rules, int $published = 1) use ($db, $record): int {
            $row = (object) [
                'color' => '#333333', 'bg_color' => '#eeeeee', 'stock_operation' => 1, 'is_initial' => 0, 'is_cancelled' => 0,
                'is_completed' => 0, 'notify_customer' => 0, 'email_layout_customer' => '', 'email_layout_admin' => '',
                'issues_doc_rules' => $rules === null ? null : json_encode($rules), 'issues_delivery_note' => 0,
                'attach_document_pdf' => 0, 'requires_paid' => 0, 'allow_unpaid_exception' => 0, 'grants_downloads' => 0,
                'documents_require_paid' => 0, 'state' => $published, 'created_by' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
                'modified_by' => 0, 'ordering' => 0,
            ];
            $db->insertObject('#__alfa_orders_statuses', $row, 'id');

            return $record('statuses', $row->id ?? 0, 'status');
        };
        $setRules = static function (int $statusId, ?array $rules) use ($db, $p): void {
            if ($statusId <= 0) {
                throw new \RuntimeException('no status of this run to set rules on: the run stops here.');
            }

            $db->setQuery(
                "UPDATE `{$p}alfa_orders_statuses` SET issues_doc_rules = "
                . ($rules === null ? 'NULL' : $db->quote(json_encode($rules))) . ' WHERE id = ' . $statusId
            )->execute();
        };

        $first = $publish($byBuyer);
        $second = $publish(null);
        // An unpublished status is never entered: its rules choose nothing.
        $publish([['usergroups' => [], 'series' => $invoice]], 0);
        $answers['A'] = [
            'guest'    => $answer($orderGuest),
            'consumer' => $answer($orderConsumer),
            'business' => $answer($orderBusiness),
            'voided'   => $answer($orderVoided),
        ];

        // A second status issues an invoice to every account in Registered.
        $setRules($second, [['usergroups' => [(string) $registered], 'series' => $invoice]]);
        $answers['B'] = [
            'guest'    => $answer($orderGuest),
            'consumer' => $answer($orderConsumer),
            'business' => $answer($orderBusiness),
        ];

        $setRules($first, null);
        $setRules($second, null);
        $answers['none'] = ['guest' => $answer($orderGuest)];

        $setRules($first, [['usergroups' => [], 'series' => $sZ]]);
        $answers['disabled'] = ['guest' => $answer($orderGuest)];
    } finally {
        $db->transactionRollback();
    }

    // The shop's statuses hold, committed, the rules they held before. Were
    // a statement inside to have committed, they are put back at once.
    $rulesAfter = $shopRules();
    $moved = array_keys(array_filter(
        $rulesBefore,
        static fn (string $rules, int $id): bool => ($rulesAfter[$id] ?? null) !== $rules,
        ARRAY_FILTER_USE_BOTH,
    ));

    foreach ($moved as $statusId) {
        ProcessSeam::update('alfa_orders_statuses', ['issues_doc_rules' => $rulesBefore[$statusId] === '' ? null : $rulesBefore[$statusId]], ['id' => (int) $statusId]);
    }

    $positive = IncrementalCorrection::DIRECTION_POSITIVE;
    $label = static fn (string $alias): string => DocumentHelper::typeLabel($alias);
    $receiptLabel = $label($receipt);
    $invoiceLabel = $label($invoice);

    $check('[DP11] ★ an added amount on an order with NO sales document takes the type the rules of the shop\'s published statuses choose for its buyer — a guest and a consumer a retail receipt, a business buyer an invoice — and neither a voided sales document nor an unpublished status decides it; the shop\'s rules are untouched after',
        ['answers' => $answers['A'] ?? null, 'shop_rules_untouched' => $moved],
        [
            'answers' => [
                'guest'    => [$positive, $receipt],
                'consumer' => [$positive, $receipt],
                'business' => [$positive, $invoice],
                'voided'   => [$positive, $receipt],
            ],
            'shop_rules_untouched' => [],
        ]);

    $check('[DP12] ★ and is REFUSED by name when two statuses disagree for the buyer (a consumer: a receipt by one, an invoice by the other), when no status\'s rules choose a type, and when they choose a disabled type; a buyer they agree for keeps the type',
        ['B' => $answers['B'] ?? null, 'none' => $answers['none'] ?? null, 'disabled' => $answers['disabled'] ?? null],
        [
            'B'        => [
                'guest'    => [$positive, $receipt],
                'consumer' => [$positive, 'sales_rules_disagree', "Order #{$orderConsumer}: {$receiptLabel}, {$invoiceLabel}"],
                'business' => [$positive, $invoice],
            ],
            'none'     => ['guest' => [$positive, 'no_sales_type', "Order #{$orderGuest}"]],
            'disabled' => ['guest' => [$positive, 'sales_type_disabled', "Order #{$orderGuest}: Sales Z"]],
        ]);

    // ══ [DP13] two sales types on one order: refused ═══════════════════════
    [$orderM, $lineM] = $makeOrder('mixed', 2);
    $mixedA = $issueSales($orderM, $lineM, 1, $sA, $series[$sA]);
    $mixedN = $issueSales($orderM, $lineM, 1, $sN, $series[$sN]);
    $setQuantity($lineM, 3);
    $proposalM = IncrementalCorrection::propose($orderM, 0, $super);

    $check('[DP13] ★ an order whose sales documents are of TWO types is refused by name, both documents named — the first one found is not taken',
        [$proposalM->available, $proposalM->direction, $proposalM->reason, $proposalM->detail],
        [false, IncrementalCorrection::DIRECTION_POSITIVE, 'sales_type_ambiguous',
            "Order #{$orderM}: {$mixedN->number_formatted} (Sales N); {$mixedA->number_formatted} (Sales A)"]);

    // ══ [DP14] one sales type on the order: kept ═══════════════════════════
    [$orderK, $lineK] = $makeOrder('kept', 1);
    $issueSales($orderK, $lineK, 1, $sA, $series[$sA]);
    $setQuantity($lineK, 2);
    $proposalK = IncrementalCorrection::propose($orderK, 0, $super);

    $check('[DP14] an order with sales documents of ONE type keeps it for the added amount, whatever the statuses\' rules would choose',
        [$proposalK->direction, $typeOf($proposalK), $proposalK->available, $minor($proposalK->preview->totals->incl ?? 0)],
        [IncrementalCorrection::DIRECTION_POSITIVE, $sA, true, 1240]);

    // ══ [DP15] the correction screen names the type and its series ════════
    $pathA = $xpathOf($screenA);
    $line = $pathA->query('//p[@data-correction-type]')->item(0);
    $screenN = $render('Order', 'edit_correction', ['id_order' => $orderN, 'id_source' => (int) $saleN->id]);
    $pathN = $xpathOf($screenN);
    $alert = $pathN->query('//div[contains(@class,"alert")]')->item(0);

    $check('[DP15] ★ before the operator confirms, the correction screen names the type it will issue and its series; a refused correction shows the reason in words, with the order, the document and its type, and no such line',
        [
            'named'   => $line === null ? null : [
                $line->getAttribute('data-correction-type'),
                $line->getElementsByTagName('strong')->item(0)?->textContent,
                str_contains($line->textContent, 'DPCA' . strtoupper($run) . ' (credit pairing fixture ' . $run . ')'),
            ],
            'refused' => $alert === null ? null : [
                str_contains(preg_replace('/\s+/', ' ', $alert->textContent), Text::_('COM_ALFA_CORRECTION_REASON_NO_CREDIT_TYPE')),
                str_contains($alert->textContent, $nameN),
            ],
            'no_line' => $pathN->query('//p[@data-correction-type]')->length,
        ],
        [
            'named'   => [$cA, 'Credit A', true],
            'refused' => [true, true],
            'no_line' => 0,
        ]);

    // ══ [DP16] the form of a type of the merchant's own ════════════════════
    // 2026-10-05 (DOC-CORRECTS fix pass, owner decision on open point 5): a
    // type a provider registered corrects what its provider declares; only a
    // type of the merchant's own is edited on the form. The build's arms
    // edited a provider's type; they edit the merchant's here, and [DP23]
    // holds the provider's.
    $typeId = static fn (string $alias): int => (int) $oracle->setQuery(
        "SELECT id FROM `{$p}alfa_document_types` WHERE alias = " . $oracle->quote($alias)
    )->loadResult();
    $formOf = static function (string $alias) use ($factory, $typeId, $render): string {
        $model = $factory->createModel('Documenttype', 'Administrator', ['ignore_request' => true]);
        $model->setState('documenttype.id', $typeId($alias));

        return $render('Documenttype', 'edit', [], $model);
    };
    $save = static function (array $data) use ($app, $factory): array {
        $app->getInput()->post->set('jform', $data);
        $model = $factory->createModel('Documenttype', 'Administrator', ['ignore_request' => true]);
        $saved = false;

        try {
            $saved = (bool) $model->save($data);
            $error = (string) $model->getError();
        } catch (\Throwable $e) {
            $error = 'THROWN ' . $e->getMessage();
        } finally {
            $app->getInput()->post->set('jform', []);
        }

        return [$saved, $error];
    };

    $formM = $xpathOf($formOf($mC));
    $select = $formM->query('//select[@name="jform[corrects][]"]')->item(0);
    $emptyFirst = $formM->query('//input[@type="hidden" and @name="jform[corrects][]" and @value=""]/following::select[@name="jform[corrects][]"]')->length;
    $options = [];

    if ($select !== null) {
        foreach ($select->getElementsByTagName('option') as $option) {
            $options[$option->getAttribute('value')] = $option->hasAttribute('selected');
        }
    }

    $salesOptions = array_fill_keys(DocumentHelper::salesTypes(), false);
    $salesOptions[$sF] = true;
    $formS = $xpathOf($formOf($sA));

    $check('[DP16a] ★ the form of a credit type of the merchant\'s own shows what it corrects: every sales type is offered, the paired one chosen, an empty value of the same name comes first; the form of a sales type has no such field',
        [
            'merchant' => [
                $try(static fn () => $factory->createModel('Documenttype', 'Administrator', ['ignore_request' => true])->getItem($typeId($mC))->corrects),
                $options,
                $emptyFirst,
            ],
            'sales'    => $formS->query('//*[@name="jform[corrects][]"]')->length,
        ],
        [
            'merchant' => [[$sF], $salesOptions, 1],
            'sales'    => 0,
        ]);

    $idM = $typeId($mC);
    $saveSet = $save(['id' => $idM, 'corrects' => ['', $sM2, $sF]]);
    $afterSet = $storedNow($mC);
    $saveOther = $save(['id' => $idM, 'icon' => 'icon-file']);
    $afterOther = $storedNow($mC);
    $saveEmpty = $save(['id' => $idM, 'corrects' => ['']]);
    $afterEmpty = $storedNow($mC);
    $saveOnSales = $save(['id' => $typeId($mS), 'corrects' => ['', $sA]]);
    $saveBadTarget = $save(['id' => $idM, 'corrects' => ['', DocumentHelper::TYPE_DELIVERY_NOTE]]);
    $unknown = $ns . '.nowhere<b>';
    $saveUnknown = $save(['id' => $idM, 'corrects' => ['', $unknown]]);

    $check('[DP16b] ★ the form saves the merchant\'s pairing — chosen it is stored once and sorted, a save that does not carry it keeps it, emptied it is stored as none — and refuses, in plain words naming the types and with nothing written, a pairing on a sales type and one that names a type that is not a sales type',
        [
            'set'        => [$saveSet, $afterSet],
            'kept'       => [$saveOther, $afterOther],
            'emptied'    => [$saveEmpty, $afterEmpty],
            'on_sales'   => [$saveOnSales, $storedNow($mS)],
            'bad_target' => [$saveBadTarget, $storedNow($mC)],
            'unknown'    => [$saveUnknown, $storedNow($mC)],
        ],
        [
            'set'        => [[true, ''], $sF . ',' . $sM2],
            'kept'       => [[true, ''], $sF . ',' . $sM2],
            'emptied'    => [[true, ''], ''],
            'on_sales'   => [[false, Text::_('COM_ALFA_DOCUMENTTYPE_CORRECTS_ERROR_NOT_CREDIT')], ''],
            'bad_target' => [[false, Text::sprintf('COM_ALFA_DOCUMENTTYPE_CORRECTS_ERROR_NOT_SALES', $label(DocumentHelper::TYPE_DELIVERY_NOTE))], ''],
            'unknown'    => [[false, Text::sprintf('COM_ALFA_DOCUMENTTYPE_CORRECTS_ERROR_NOT_SALES', htmlspecialchars($unknown, ENT_QUOTES, 'UTF-8'))], ''],
        ]);

    // ══ [DP23] a provider's type corrects what its provider declares ═══════
    $formV = $xpathOf($formOf($cV));
    $declaredBlock = $formV->query('//*[@data-corrects-declared]')->item(0);
    $savePosted = $save(['id' => $typeId($cV), 'corrects' => ['', $sU]]);
    $afterPosted = $storedNow($cV);
    // Changed past the provider (as an earlier package version would have
    // left it): the next registration sets the declaration again.
    $db->setQuery("UPDATE `{$p}alfa_document_types` SET corrects = '' WHERE alias = " . $db->quote($cV))->execute();
    $resynced = $try(static fn () => $registry->register(
        definition: $definition($cV, DocumentHelper::FAMILY_CREDIT) + ['corrects' => [$sV]],
        provider: $provider,
        providerVersion: '1.0.1',
    )->corrects);
    $takeover = '';

    try {
        $registry->register(definition: $definition($mC, DocumentHelper::FAMILY_CREDIT) + ['corrects' => [$sV]], provider: $provider, providerVersion: '1.0.1');
    } catch (\Throwable $e) {
        $takeover = $e->getMessage();
    }

    $check('[DP23] ★ a provider\'s credit type shows its pairing read-only, saying it comes from the provider; a post does not change it; a registration of the provider sets its declaration again; and no provider reaches a type of the merchant\'s own',
        [
            'shown'    => $declaredBlock === null ? null : [
                str_contains($declaredBlock->textContent, 'Sales V'),
                str_contains(preg_replace('/\s+/', ' ', $declaredBlock->textContent), Text::sprintf('COM_ALFA_DOCUMENTTYPE_CORRECTS_DECLARED', $provider)),
            ],
            'no_field' => $formV->query('//*[@name="jform[corrects][]"]')->length,
            'posted'   => [$savePosted, $afterPosted],
            'resync'   => [$resynced, $storedNow($cV)],
            'merchant' => [str_contains($takeover, 'belongs to another owner'), $storedNow($mC)],
        ],
        [
            'shown'    => [true, true],
            'no_field' => 0,
            'posted'   => [[true, ''], $sV],
            'resync'   => [$sV, $sV],
            'merchant' => [true, ''],
        ]);

    // ══ [DP24] no type is deleted while a credit type corrects it ══════════
    $delete = static function (string $alias) use ($factory, $typeId): array {
        $model = $factory->createModel('Documenttype', 'Administrator', ['ignore_request' => true]);
        $pks = [$typeId($alias)];

        if ($pks[0] <= 0) {
            return [false, 'no such type'];
        }

        try {
            return [(bool) $model->delete($pks), (string) $model->getError()];
        } catch (\Throwable $e) {
            return [false, 'THROWN ' . $e->getMessage()];
        }
    };
    $deletePaired = $delete($sV);
    $deleteFree = $delete($sU);

    $check('[DP24] ★ a sales type a credit type is set to correct is not deleted: the refusal names that credit type, and the row stays; a type nothing corrects or references is deleted',
        [
            'paired' => [$deletePaired, $typeId($sV) > 0],
            'free'   => [$deleteFree[0], $typeId($sU)],
        ],
        [
            'paired' => [[false, Text::sprintf('COM_ALFA_DOCUMENTTYPE_ERROR_DELETE_PAIRED', 'Credit V')], true],
            'free'   => [true, 0],
        ]);

    // ══ [DP18] no product code decides a type from the first of a list ════
    $productFiles = [];

    foreach ([
        JPATH_ADMINISTRATOR . '/components/com_alfa/src', JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl',
        JPATH_SITE . '/components/com_alfa/src',
    ] as $root) {
        if (!is_dir($root)) {
            continue;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $productFiles[] = $file->getPathname();
            }
        }
    }

    $firstOfList = [];

    foreach ($productFiles as $file) {
        if (preg_match('/(?:creditTypes|salesTypes)\(\)\s*\[\s*0\s*\]|\$(?:credit|sales)Types\s*\[\s*0\s*\]|->paired\s*\[\s*0\s*\]/', SourceFile::code($file))) {
            $firstOfList[] = str_replace(JPATH_ROOT . '/', '', $file);
        }
    }

    $incremental = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/IncrementalCorrection.php');

    $check('[DP18] no product file of core takes the first credit or sales type of a list, or the first of several paired types; the correction matches no alias and asks the one pairing helper',
        [
            'scanned'       => \count($productFiles) > 100,
            'first_of_list' => $firstOfList,
            'alias_match'   => (bool) preg_match('/str_contains\(\s*\$alias/', $incremental),
            'helper'        => str_contains($incremental, 'DocumentHelper::pairedCreditType('),
        ],
        [
            'scanned'       => true,
            'first_of_list' => [],
            'alias_match'   => false,
            'helper'        => true,
        ]);
} catch (\RuntimeException $skipping) {
    if ($skipping->getMessage() !== 'skip') {
        $fail++;
        echo '  FAIL the suite itself raised ', $skipping::class, ': ', $skipping->getMessage(),
            "\n       at ", $skipping->getFile(), ':', $skipping->getLine(), "\n";
    }
} catch (\Throwable $unexpected) {
    $fail++;
    echo '  FAIL the suite itself raised ', $unexpected::class, ': ', $unexpected->getMessage(),
        "\n       at ", $unexpected->getFile(), ':', $unexpected->getLine(), "\n";
}

// ══ [T1] the teardown leaves nothing, read through the second connection ══
$documentIds = $state['documents'];
$orderIds = $state['orders'];
$sweep();

$in = static fn (array $ids): string => implode(',', array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
$left = static function (string $table, string $column, array $ids) use ($oracle, $p, $in): int {
    $list = $in($ids);

    return $list === '' ? 0 : (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$p}{$table}` WHERE `{$column}` IN ({$list})"
    )->loadResult();
};
$leftAux = 0;

foreach ($typeAux as $auxTable) {
    $list = $in(array_merge($state['typeIds'], $state['merchantTypes']));
    $leftAux += $list === '' ? 0 : (int) $oracle->setQuery(
        "SELECT COUNT(*) FROM `{$auxTable}` WHERE id_document_type IN ({$list})"
    )->loadResult();
}

$documentList = $in($documentIds);

$check('[T1] every table the teardown names holds nothing of this run, read through the second connection after it',
    [
        'documents'      => $left('alfa_documents', 'id_order', $orderIds) + $left('alfa_documents', 'id', $documentIds),
        'document_items' => $left('alfa_document_items', 'id_document', $documentIds),
        'document_taxes' => $left('alfa_document_taxes', 'id_document', $documentIds),
        'inventory'      => $documentList === '' ? 0 : (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id IN ({$documentList})"
        )->loadResult(),
        'effect_outbox'  => $left('alfa_inventory_effect_outbox', 'order_id', $orderIds) + ($documentList === '' ? 0 : (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id IN ({$documentList})"
        )->loadResult()),
        'orders'         => $left('alfa_orders', 'id', $orderIds),
        'order_tables'   => array_sum(array_map(
            static fn (string $table): int => $left($table, 'id_order', $orderIds),
            ['alfa_order_activity_log', 'alfa_order_items', 'alfa_order_downloads', 'alfa_order_item_fields',
                'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_contributions', 'alfa_order_cart_rule'],
        )),
        'userinfo'       => $left('alfa_user_info', 'id', $state['userinfo']),
        'users'          => $left('users', 'id', $state['users']) + $left('user_usergroup_map', 'user_id', $state['users']),
        'statuses'       => $left('alfa_orders_statuses', 'id', $state['statuses']),
        'series'         => $left('alfa_document_series', 'id', $state['series']) + ($seriesCodes === [] ? 0 : (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_document_series` WHERE code IN (" . implode(',', array_map([$oracle, 'quote'], $seriesCodes)) . ')'
        )->loadResult()),
        'types'          => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE provider = " . $oracle->quote($provider))->loadResult()
            + $left('alfa_document_types', 'id', $state['merchantTypes']),
        'type_names'     => $leftAux,
    ],
    [
        'documents' => 0, 'document_items' => 0, 'document_taxes' => 0, 'inventory' => 0, 'effect_outbox' => 0,
        'orders' => 0, 'order_tables' => 0, 'userinfo' => 0, 'users' => 0, 'statuses' => 0, 'series' => 0,
        'types' => 0, 'type_names' => 0,
    ]);

$check('[T1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $oracle, orderIds: $orderIds), []);
$check('[T1] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
$check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('[SH2] no shop row was changed: what this run needed otherwise lived in this process only', ProcessSeam::untouched(), []);

echo "\ncredit pairing: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

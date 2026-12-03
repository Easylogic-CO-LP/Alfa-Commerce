<?php

/**
 * AN ORDINARY ORDER EDIT DOES NOT ABSORB, REVERSE OR REMAP AN ISSUED
 * DOCUMENT'S STOCK MOVEMENT — AND DOES NOT DEDUCT THE SAME UNIT TWICE.
 *
 * THE DEFECT. The inventory ledger anchors every movement on the ORDER LINE,
 * so a delivery note's deduction and the order's own deduction sit on the same
 * `source_line_id`. `InventoryService::sourceLineState()` matched movements by
 * that line as well as by the reading source, and
 * `InventoryBridge::syncOrderLines()` — the single entry every line edit
 * reaches — read the sum as the ORDER's own claim. Lowering a delivery-noted
 * line from 2 to 1 therefore looked like an over-claim of one, and one unit
 * went back on the shelf under the ORDER's identity: a parcel that had left the
 * building, un-shipped by an edit nobody thinks of as a stock movement. That is
 * the measurement `document-identity-suite.php` recorded as `[C]`, whose
 * literal was `[['order', …, 'restore', 1.0, …]]`.
 *
 * THE FIX IS AN INTENT, NOT A CALLER CHECK. `ReconciliationIntent` says why a
 * caller is reading a source's line state, and therefore whose movements are
 * that caller's to compensate: `OrderEdit` owns only what the order itself
 * wrote, `LifecycleRestore` owns everything anchored on the line because it IS
 * the sanctioned path that brings those units back. The policy lives on the
 * enum, the parameter is REQUIRED, and the line-anchored arm of the query is
 * NARROWED by intent, never severed — severing it would leave a cancelled
 * order unable to return a delivery note's goods at all.
 *
 * AND TWO RULES, NOT ONE. "Do not compensate a document's movement" and "do not
 * deduct the same unit twice" are different rules and both have to hold. With
 * only the intent in place the defect FLIPPED rather than healing: the order
 * could no longer see the note's deduction, topped its own claim up to the full
 * line quantity, and took a SECOND unit off the shelf. So `sourceLineState()`
 * also reports `foreign_deducted_net` — what another source has out on the line,
 * never folded into `deducted_net` — and the deduct branch converges on
 * `max(0, line quantity − foreign_deducted_net)` instead of on the line
 * quantity. `[N]` below is that flip, pinned so it cannot come back quietly.
 *
 * WHAT THIS SUITE PROVES, on the LEDGER ROWS and never on a return value, and
 * through the production services only — OrderCreator::create(),
 * OrderItemLines::buildSalesLines(), DocumentIssuer::issue(),
 * DocumentIssuer::void(), InventoryEffectOutbox::drain(),
 * InventoryBridge::syncOrderLines(), InventoryBridge::restoreOrder():
 *
 *   [I] the intent itself — the enum's policy, the REQUIRED parameter, and
 *       that every shipped call site states it by name.
 *   [R] what each intent reads of the same line: narrowed, not severed.
 *   [N] a delivery-noted line lowered 2 → 1 deducts nothing and restores
 *       nothing.
 *   [M] a delivery-noted line edited 4 → 1 → 2 → 3 moves nothing AT ANY STEP,
 *       asserted step by step so a regression names the step that broke.
 *   [K] a combination edit after an issued document does not remap, reverse or
 *       give back the document's movement — including a direct check that the
 *       stale-unit healing step CANNOT see a document movement.
 *   [G] a deferred obligation still lands on the combination the document
 *       froze, even when an ordinary edit and a reconcile ran in between.
 *   [O] the order still reconciles its OWN claim — it covers the remainder a
 *       document has not shipped, and it gives its own units back on an edit.
 *       Without this pair every other arm would be satisfied by a
 *       reconciliation that had simply stopped working.
 *   [L] cancellation still restores exactly as before, by both routes.
 *   [V] voiding a delivery note alone restores nothing.
 *   [X] CHARACTERISATION, not endorsement: a deleted delivery-noted line is
 *       reachable by NEITHER intent afterwards, so the units are stranded.
 *       Pre-existing, measured here so the owner can rule on it.
 *   [Z] nothing moved on the inventory axes that had no business moving.
 *   [P] THE ITEM 2 FOLLOW-UP, on the OTHER axis: an order reservation covers
 *       only the portion of the current line quantity that no authoritative
 *       document-origin deduction already represents — target
 *       `max(0, quantity − foreign out)` for THAT inventory identity,
 *       reconciled against the order's own hold with a SIGNED delta, so an
 *       excess hold is released rather than stranded. Nine arms, [P1]–[P9].
 *
 * WHY [P] EXISTS. The deduct branch learned the remainder rule in item 2; the
 * reservation branch did not, and the two axes drifted apart. Measured on
 * 2026-09-22 through these same services: a 2-unit line whose delivery note
 * had already deducted 2 moved into a reserving status and gained a 2.0 hold
 * ON TOP — shelf 38 AND reserved 2, four units committed to a two-unit line.
 * The fix sizes both branches from the PER-UNIT foreign figure
 * (`InventoryService::lineUnitNets()`), never the per-line one, so a
 * document's units on the variant a line USED to sell cannot satisfy the claim
 * for the variant it sells now: [P7] is that arm.
 *
 * NOTHING HERE TOUCHES THE SHOP. The product, its three variants, their stock,
 * the three order statuses, the orders, the series and the documents are all this
 * suite's own; the item is unpublished and in no category, so nothing lists it
 * and nothing can buy it. Every row is removed on every exit path — including a
 * fatal, through register_shutdown_function — and the closing census proves it.
 *
 * MEASURED TEARDOWN TRAP. recordOperation() runs unconditionally at the end of
 * commitReservation(), so a reconcile that moves NOTHING still journals an
 * operation row with no movement to find it by. Operations are therefore swept
 * by (source_type, source_id) as well as by ids harvested from the ledger.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Document\SystemActor;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\ReconciliationIntent;
use Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\StockPolicy;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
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

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();

define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

// The suite runs as the guest identity. DocumentIssuer judges who issues and
// who voids itself, so a document is issued as the shop's own policy, the way
// the automatic issue on a status change issues it (SystemActor), and voided
// by a Super User of the site, the actor a void asks for (see [fixtures]).
$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// EVERY LEDGER READ RUNS ON ITS OWN CONNECTION. What the kernel answered and
// what it WROTE are two facts, and this suite only ever asserts the second.
$observer = (new DatabaseFactory())->getDriver((string) $app->get('dbtype'), [
    'host'     => (string) $app->get('host'),
    'user'     => (string) $app->get('user'),
    'password' => (string) $app->get('password'),
    'database' => (string) $app->get('db'),
    'prefix'   => (string) $app->get('dbprefix'),
]);

$pass = 0;
$fail = 0;
$skip = 0;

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

echo "An ordinary order edit neither absorbs nor duplicates a document's stock movement\n",
    str_repeat('=', 80), "\n\n";

$run = bin2hex(random_bytes(4));
$tag = 'ALFA-EI-' . strtoupper($run);

// ── the census, taken before a single fixture row exists ─────────────────────
// Every table this suite can write, including the ones the gate's own census
// cannot see (the document tables, the inventory ledger and the effect outbox),
// so "cleanup proven" is proven here rather than assumed.
$touched = [
    'alfa_documents', 'alfa_document_items', 'alfa_document_taxes', 'alfa_document_series',
    'alfa_orders', 'alfa_order_items', 'alfa_order_activity_log', 'alfa_user_info',
    'alfa_orders_statuses', 'alfa_items', 'alfa_item_combinations',
    'alfa_inventory_stock', 'alfa_inventory_movements', 'alfa_inventory_reservations',
    'alfa_inventory_operations', 'alfa_inventory_effect_outbox', 'alfa_notifications',
];

$census = static function () use ($db, $p, $touched): array {
    $counts = [];

    foreach ($touched as $table) {
        $counts[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM `' . $p . $table . '`')->loadResult();
    }

    return $counts;
};

$before = $census();
// When the run began: a committed write of an order's facts (here a document issued or voided) owes the shop's
// reconciliation check a delayed run that no id of the run names, and the teardown withdraws those owed since then
// (DelayedRuns).
$since = DelayedRuns::since(db: $db);

// ── teardown, registered BEFORE the first fixture row ───────────────────────
// Issuance, the outbox drain and every kernel command COMMIT, so there is no
// transaction to roll back: the rows have to be removed by id. Registered as a
// shutdown function so a fatal anywhere below still cleans up, and called
// explicitly at the end so the closing census sees a clean table.
$created = [
    'items' => [], 'combinations' => [], 'series' => [], 'statuses' => [],
    'orders' => [], 'documents' => [], 'userinfo' => [],
];
$seriesCode = 'DN' . strtoupper($run);
$torn = false;

$teardown = static function () use (&$db, &$p, &$created, &$seriesCode, &$torn, $since): void {
    if ($torn) {
        return;
    }

    // $torn is raised at the very END of this closure, never at the top. Every
    // statement below is id-scoped and idempotent, so a sweep that dies half-way
    // — a lock timeout on a database other builders are writing to, a dropped
    // connection — has to be RETRIED in full by the shutdown re-entry, not
    // skipped by a flag that was set before the first DELETE ran. That is the one
    // exit path a residue census cannot cover, because the census never prints.
    $failed = false;

    /**
     * One id-scoped, idempotent group. A group that dies is reported and the rest
     * still run, so an unreachable table cannot strand every other fixture row.
     *
     * @param callable $group The DELETEs to attempt.
     */
    $sweep = static function (callable $group) use (&$failed): void {
        try {
            $group();
        } catch (\Throwable $e) {
            $failed = true;
            echo '  note [T-sweep] a teardown group did not complete: ', $e->getMessage(), "\n";
        }
    };

    $ids = static fn (array $list): string => implode(',', array_filter(array_map('intval', array_unique($list))));

    // A document this suite issued but never captured the id of — a crash between
    // the commit and the assignment — is still reachable through its order.
    $sweep(static function () use ($db, $p, &$created, $ids): void {
        if ($ids($created['orders']) === '') {
            return;
        }

        foreach ($db->setQuery(
            "SELECT id FROM `{$p}alfa_documents` WHERE id_order IN (" . $ids($created['orders']) . ')',
        )->loadColumn() ?: [] as $docId) {
            $created['documents'][] = (int) $docId;
        }
    });

    // The kernel's own operation rows are keyed by operation_id, not by the
    // fixture, so the ids are harvested from the ledger rows this suite's item
    // owns BEFORE those rows go. Harvesting them any other way would mean
    // guessing which (source_type, source_id) pairs are this suite's.
    $operations = [];

    $sweep(static function () use ($db, $p, &$created, &$operations, $ids): void {
        if ($ids($created['items']) === '') {
            return;
        }

        foreach ([$p . 'alfa_inventory_movements', $p . 'alfa_inventory_reservations'] as $table) {
            foreach ($db->setQuery(
                "SELECT DISTINCT operation_id FROM `{$table}` WHERE item_id IN (" . $ids($created['items']) . ')',
            )->loadColumn() ?: [] as $operationId) {
                if ((string) $operationId !== '') {
                    $operations[] = (string) $operationId;
                }
            }
        }
    });

    foreach (array_unique(array_map('intval', $created['documents'])) as $docId) {
        if ($docId <= 0) {
            continue;
        }

        $sweep(static function () use ($db, $p, $docId): void {
            $db->setQuery("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document = " . $docId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_document_items` WHERE id_document = " . $docId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id = " . $docId)->execute();
            $db->setQuery(
                "DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'document' AND source_id = " . $docId,
            )->execute();
            // A void whose reverseRestores() found nothing to reverse still
            // journals its command, with no movement to harvest the id from.
            $db->setQuery(
                "DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id = " . $docId,
            )->execute();
            $db->setQuery(
                'DELETE FROM `' . $p . 'alfa_notifications` WHERE ' . $db->quoteName('dedup_key') . ' = '
                . $db->quote(InventoryEffectOutbox::DOCUMENT_NOTICE_PREFIX . $docId),
            )->execute();
        });
    }

    // The ledger, by the unit that owns it: this suite's product and its three
    // variants, which nothing else can have written to.
    $sweep(static function () use ($db, $p, &$created, $ids): void {
        if ($ids($created['items']) === '') {
            return;
        }

        foreach (['alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_stock'] as $table) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE item_id IN (" . $ids($created['items']) . ')')->execute();
        }
    });

    $sweep(static function () use ($db, $p, &$operations): void {
        if ($operations === []) {
            return;
        }

        $db->setQuery(
            "DELETE FROM `{$p}alfa_inventory_operations` WHERE operation_id IN ("
            . implode(',', array_map(static fn (string $id): string => $db->quote($id), array_unique($operations))) . ')',
        )->execute();
    });

    foreach ($created['orders'] as $orderId) {
        $sweep(static function () use ($db, $p, $orderId): void {
            $orderId = (int) $orderId;
            // Operations by SOURCE as well as by harvested id: a reconcile that
            // moves nothing still journals its command (recordOperation() runs
            // unconditionally at the end of commitReservation), and since item 2
            // the ordinary-edit path leaves exactly that — an operation row with
            // no movement to find it by. A teardown that only harvested ids from
            // the ledger would leak one per edit.
            $db->setQuery(
                "DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = " . $orderId,
            )->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $orderId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . $orderId)->execute();
            // Order-scoped key grammars only — this suite's notices and nobody else's.
            $db->setQuery(
                "DELETE FROM `{$p}alfa_notifications` WHERE "
                . $db->quoteName('dedup_key') . ' LIKE ' . $db->quote('documents.autoissue.' . $orderId . '.%')
                . ' OR ' . $db->quoteName('dedup_key') . ' = ' . $db->quote('orders.activitylog.' . $orderId)
                . ' OR ' . $db->quoteName('dedup_key') . ' = ' . $db->quote('order:' . $orderId)
                . ' OR ' . $db->quoteName('dedup_key') . ' = '
                . $db->quote(InventoryEffectOutbox::ORDER_NOTICE_PREFIX . $orderId),
            )->execute();
            // The work the order's changes owed after their commit goes with the order.
            $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . $orderId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . $orderId)->execute();
        });
    }

    foreach ($created['userinfo'] as $addressId) {
        $sweep(static function () use ($db, $p, $addressId): void {
            $addressId = (int) $addressId;
            $db->setQuery(
                "DELETE FROM `{$p}alfa_user_info` WHERE id = " . $addressId
                . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orders` o
                     WHERE o.id_address_delivery = " . $addressId . ' OR o.id_address_invoice = ' . $addressId . ')',
            )->execute();
        });
    }

    // The statuses go AFTER the orders: a status row still referenced by an
    // order that failed to delete is a row this suite must leave alone rather
    // than orphan.
    foreach ($created['statuses'] as $statusId) {
        $sweep(static function () use ($db, $p, $statusId): void {
            $statusId = (int) $statusId;
            $db->setQuery(
                "DELETE FROM `{$p}alfa_orders_statuses` WHERE id = " . $statusId
                . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orders` o WHERE o.id_order_status = " . $statusId . ')',
            )->execute();
        });
    }

    foreach ($created['series'] as $seriesId) {
        $sweep(static function () use ($db, $p, $seriesId): void {
            $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id = " . (int) $seriesId)->execute();
        });
    }

    // The code carries this run's random suffix, so it cannot name a merchant's
    // series — this covers a crash between the insert and the id being captured.
    $sweep(static function () use ($db, $p, $seriesCode): void {
        $db->setQuery(
            "DELETE FROM `{$p}alfa_document_series` WHERE code = " . $db->quote($seriesCode),
        )->execute();
    });

    $sweep(static function () use ($db, $p, &$created, $ids): void {
        if ($ids($created['combinations']) !== '') {
            $db->setQuery("DELETE FROM `{$p}alfa_item_combinations` WHERE id IN (" . $ids($created['combinations']) . ')')->execute();
        }

        if ($ids($created['items']) !== '') {
            $db->setQuery("DELETE FROM `{$p}alfa_item_combinations` WHERE item_id IN (" . $ids($created['items']) . ')')->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id IN (" . $ids($created['items']) . ')')->execute();
        }
    });

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: last, after
    // every DELETE above.
    $sweep(static function () use ($db, $since): void {
        DelayedRuns::withdraw(db: $db, since: $since);
    });

    // Only a sweep that ran to the end may stop the shutdown re-entry from
    // trying again; every DELETE above is idempotent, so a repeat costs nothing.
    $torn = !$failed;
};

register_shutdown_function($teardown);

try {
    // ══ [I] THE INTENT ITSELF ══════════════════════════════════════════════
    // These are the rules a future reader is most likely to "simplify" away,
    // and none of them needs a fixture to state.
    echo "[I] The intent, its policy and the parameter no caller can forget\n";

    $check('[I-cases] the enum publishes exactly the two reconciliation intents, with stable stored values',
        array_map(static fn (ReconciliationIntent $case): array => [$case->name, $case->value], ReconciliationIntent::cases()),
        [['OrderEdit', 'order_edit'], ['LifecycleRestore', 'lifecycle_restore']]);

    // THE WHOLE POLICY, IN ONE PLACE. An ordinary edit owns only what the order
    // wrote; a cancellation owns every movement on the line because it is the
    // sanctioned path that brings those units back.
    $check('[I-policy] only a lifecycle restore owns movements another source wrote against the same line', [
        ReconciliationIntent::OrderEdit->ownsForeignLineMovements(),
        ReconciliationIntent::LifecycleRestore->ownsForeignLineMovements(),
    ], [false, true]);

    // A DEFAULT WOULD BE A SILENT DRIFT BACK. Give this parameter one and a new
    // reconciliation path inherits whichever answer the default happens to be,
    // without its author ever deciding which it wanted.
    $signature = new ReflectionMethod(InventoryService::class, 'sourceLineState');
    $parameters = $signature->getParameters();
    $intentParameter = $parameters[2] ?? null;

    $check('[I-required] sourceLineState() takes the intent third, typed, and with NO default', [
        $intentParameter?->getName(),
        $intentParameter === null ? null : (string) $intentParameter->getType(),
        $intentParameter?->isOptional(),
        $intentParameter?->isDefaultValueAvailable(),
        $signature->getNumberOfRequiredParameters(),
    ], ['intent', ReconciliationIntent::class, false, false, 3]);

    // THE SCAN IS NON-VACUOUS BY CONSTRUCTION. "No call site is silent" is true
    // of a scan that found no call sites, so the count is asserted beside it.
    $sources = [];

    foreach ([JPATH_ADMINISTRATOR . '/components/com_alfa/src', JPATH_SITE . '/components/com_alfa/src'] as $root) {
        if (!is_dir($root)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                $sources[] = $file->getPathname();
            }
        }
    }

    $callSites = 0;
    $silent = [];

    foreach ($sources as $path) {
        if (!str_contains(SourceFile::read($path), 'sourceLineState')) {
            continue;
        }

        // Comments stripped and whitespace collapsed: a docblock naming the
        // method is not a call, and a call broken over five lines is.
        $code = (string) preg_replace('/\s+/', ' ', SourceFile::code($path));

        if (!preg_match_all('/(?<!function )sourceLineState\s*\(/', $code, $hits, PREG_OFFSET_CAPTURE)) {
            continue;
        }

        foreach ($hits[0] as $hit) {
            $callSites++;

            if (!str_contains(substr($code, (int) $hit[1], 400), 'intent:')) {
                $silent[] = substr($path, \strlen(JPATH_BASE) + 1);
            }
        }
    }

    $check('[I-stated] every shipped call site names its intent, on a scan that found more than one',
        [$silent, $callSites >= 2], [[], true]);

    // ══ 1. THE FIXTURES ════════════════════════════════════════════════════
    // A product of this suite's own with three variants. Unpublished and in no
    // category, so the storefront cannot reach it; stock-managed, so the kernel
    // tracks every variant as a unit of its own.
    echo "\n[fixtures] a product of this suite's own, and two statuses of its own\n";

    $now = Factory::getDate()->toSql();

    // THE STATUSES GO IN FIRST, BEFORE ANYTHING READS THEM.
    // AlfaHelper::getOrderStatuses() caches statically for the life of the
    // process, and StockPolicy reads it, so a status inserted after the first
    // read would be invisible to claimFor() for the rest of the run. Inserting
    // here means the first read includes them — and the two assertions below
    // are what turn a warm cache into a loud red instead of a mystery.
    $statuses = [];

    foreach ([
        'deducting' => ['stock_operation' => 0, 'is_cancelled' => 0],
        // THE THIRD ROLE, ADDED WITH THE ITEM 2 FOLLOW-UP. stock_operation 1
        // with is_cancelled 0 is the one combination this suite never had: the
        // order claims the goods and leaves them on the shelf. StockPolicy
        // calls it CLAIM_RESERVATION, and it is the only status that reaches
        // the reservation branch of syncOrderLines() — the branch [P] measures.
        'reserving' => ['stock_operation' => 1, 'is_cancelled' => 0],
        'cancelled' => ['stock_operation' => 1, 'is_cancelled' => 1],
    ] as $role => $semantics) {
        // insertObject() takes its object by reference, so it needs a variable.
        $status = (object) [
            'color'                  => '#ffffff',
            'bg_color'               => '#333333',
            'stock_operation'        => $semantics['stock_operation'],
            'is_initial'             => 0,
            'is_cancelled'           => $semantics['is_cancelled'],
            'is_completed'           => 0,
            'notify_customer'        => 0,
            'issues_doc_rules'       => null,
            'issues_delivery_note'   => 0,
            'attach_document_pdf'    => 0,
            'requires_paid'          => 0,
            'allow_unpaid_exception' => 0,
            'grants_downloads'       => 0,
            'documents_require_paid' => 0,
            'state'                  => 1,
            'created_by'             => 0,
            'modified'               => $now,
            'modified_by'            => 0,
            'ordering'               => 9000,
        ];
        $db->insertObject('#__alfa_orders_statuses', $status, 'id');
        $statuses[$role] = (int) $status->id;
        $created['statuses'][] = (int) $status->id;
    }

    $deducting = $statuses['deducting'];
    $reserving = $statuses['reserving'];
    $cancelled = $statuses['cancelled'];

    // Read back through the POLICY, not from the columns: claimFor() is what
    // syncOrderLines() branches on, and a stale status cache would answer
    // "unknown status, default to a physical claim" for both of these.
    $check('fixture: the policy sees both statuses — one that deducts, one that cancels', [
        $deducting > 0 && $cancelled > 0,
        StockPolicy::shouldDeductStock($deducting),
        StockPolicy::claimFor($deducting),
        StockPolicy::claimFor($cancelled),
    ], [true, true, StockPolicy::CLAIM_PHYSICAL, StockPolicy::CLAIM_NONE]);

    if (StockPolicy::claimFor($cancelled) !== StockPolicy::CLAIM_NONE) {
        throw new RuntimeException(
            'the order status cache did not pick up this suite\'s statuses: the fixture cannot be built.',
        );
    }

    // THE SAME READ FOR THE THIRD STATUS, STATED BESIDE THE OTHER TWO rather
    // than folded into their arm: that arm's literal is the measurement item 2
    // was signed off against, and rewriting it to carry a new element would
    // change what a future reader thinks was signed off. Every [P] arm below
    // rests on this answer being CLAIM_RESERVATION — a stale status cache
    // would report CLAIM_PHYSICAL and quietly measure the deduct branch
    // instead, which is why the throw follows immediately.
    $check('fixture: the policy also sees a status that RESERVES — the goods are claimed, not taken', [
        $reserving > 0,
        StockPolicy::shouldDeductStock($reserving),
        StockPolicy::claimFor($reserving),
    ], [true, false, StockPolicy::CLAIM_RESERVATION]);

    if (StockPolicy::claimFor($reserving) !== StockPolicy::CLAIM_RESERVATION) {
        throw new RuntimeException(
            'the order status cache did not pick up this suite\'s reserving status: the fixture cannot be built.',
        );
    }

    // insertObject() takes its object by reference, so it needs a variable.
    $item = (object) [
        'id_category_default' => 0,
        'sku'                 => $tag,
        'stock'               => 0,
        'available_quantity'  => 0,
        'quantity_min'        => 1,
        'quantity_step'       => 1,
        'manage_stock'        => 1,
        'weight'              => 0,
        'is_virtual'          => 0,
        'state'               => 0,
        'modified'            => $now,
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $itemId = (int) $item->id;
    $created['items'][] = $itemId;

    $combinationIds = [];

    foreach (['A', 'B', 'C'] as $letter) {
        $combination = (object) [
            'item_id'            => $itemId,
            'signature'          => strtolower($tag) . '-' . strtolower($letter),
            'sku'                => $tag . '-' . $letter,
            'stock'              => 0,
            'available_quantity' => 0,
            'default_on'         => $letter === 'A' ? 1 : 0,
            // NULL inherits the item's manage_stock, which is how the kernel
            // decides a combination is a tracked unit.
            'manage_stock'       => null,
            'state'              => 1,
            'ordering'           => 0,
        ];
        $db->insertObject('#__alfa_item_combinations', $combination, 'id');
        $combinationIds[$letter] = (int) $combination->id;
        $created['combinations'][] = (int) $combination->id;
    }

    $comboA = $combinationIds['A'];
    $comboB = $combinationIds['B'];
    $comboC = $combinationIds['C'];

    $check('fixture: the product and its three distinct variants exist',
        [$itemId > 0, \count(array_unique($combinationIds))], [true, 3]);

    $service = new InventoryService();
    $received = [];

    foreach ([$comboA, $comboB, $comboC] as $combinationId) {
        $received[$combinationId] = $service->adjust(
            itemId:        $itemId,
            combinationId: $combinationId,
            quantityDelta: 40.0,
            sourceType:    'manual',
            sourceId:      0,
        ) !== null;
    }

    /** The physical shelf for one variant, summed over every location. */
    $shelf = static fn (int $combinationId): float => round((float) $db->setQuery(
        "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock`"
        . " WHERE item_id = {$itemId} AND combination_id = " . $combinationId,
    )->loadResult(), 6);

    $check('fixture: all three variants are tracked units and all three shelves hold the receipt',
        [$received, $shelf($comboA), $shelf($comboB), $shelf($comboC)],
        [[$comboA => true, $comboB => true, $comboC => true], 40.0, 40.0, 40.0]);

    // One series of this suite's own, never default: is_default = 1 would demote
    // the merchant's own default series for the same type.
    $series = (object) [
        'doc_type'    => DocumentHelper::TYPE_DELIVERY_NOTE,
        'code'        => $seriesCode,
        'title'       => 'edit intent fixture ' . $run,
        'prefix'      => $seriesCode . '-',
        'padding'     => 4,
        'next_number' => 1,
        'year_scoped' => 0,
        'branch_code' => '',
        'seller_name' => 'Edit Intent Fixture Seller',
        'is_default'  => 0,
        'state'       => 1,
        'created'     => $now,
    ];
    $db->insertObject('#__alfa_document_series', $series, 'id');
    $seriesId = (int) $series->id;
    $created['series'][] = $seriesId;

    // The document type registry is the authority on what issuing a delivery
    // note means for stock. Read from it, never assumed from the alias: every
    // arm below rests on this answer being DEDUCT.
    $check('fixture: a numbering series exists, and the registry says a delivery note deducts',
        [$seriesId > 0, DocumentHelper::stockEffectForDocument(DocumentHelper::TYPE_DELIVERY_NOTE, false)],
        [true, DocumentHelper::STOCK_EFFECT_DEDUCT]);

    $language = DocumentHelper::defaultLanguageTag();

    // WHO VOIDS. DocumentIssuer::void() asks the actor for Sales Documents:
    // Change State, and a guest holds no permission, so [V] and [P9] void as
    // the first active Super User of the site. Only the user's id is read; the
    // user is never changed, and the void records it on this suite's own
    // document, which the teardown removes.
    $voidActor = 0;

    foreach ($db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 ORDER BY id ASC")->loadColumn() ?: [] as $candidate) {
        if (Access::check((int) $candidate, 'core.admin')) {
            $voidActor = (int) $candidate;

            break;
        }
    }

    if ($voidActor <= 0) {
        throw new RuntimeException(
            'no active Super User on this site to void a document as: the fixture cannot be built.',
        );
    }

    /**
     * One order of this suite's own, carrying one line of the fixture product.
     *
     * deduct_stock: false — the PLACEMENT claims nothing. Every arm here is
     * about what a DOCUMENT moved and what an EDIT does with it, and a
     * placement claim on the same line would put a second author on the ledger
     * rows being read. [O] is the one arm that wants an order-owned claim, and
     * it gets one the honest way: by reconciling a line the document did not
     * cover in full.
     *
     * @param string $label       What the order is for, in its customer name.
     * @param float  $quantity    The order line's quantity.
     * @param int    $combination The variant the line sells.
     *
     * @return array{order: int, line: int}
     */
    $makeOrder = static function (string $label, float $quantity, int $combination) use (
        $db, $p, $itemId, $deducting, $run, $tag, &$created
    ): array {
        $address = (object) [
            'id_user' => 0,
            'name'    => 'Edit Intent ' . $label . ' ' . $run,
            'email'   => 'editintent.' . strtolower($label) . '.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $created['userinfo'][] = (int) $address->id;

        $order = OrderCreator::create(draft: [
            'id_user'             => 0,
            'customer_name'       => (string) $address->name,
            'customer_email'      => (string) $address->email,
            'customer_is_guest'   => 1,
            'id_order_status'     => $deducting,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice'  => (int) $address->id,
            'source'              => 'backend',
            'created_by'          => 0,
            'actor_name'          => 'Edit intent suite',
            'deduct_stock'        => false,
            'lines'               => [[
                'id_item'             => $itemId,
                'id_combination'      => $combination,
                'quantity'            => $quantity,
                'name'                => 'Edit intent fixture ' . $tag,
                'sku'                 => $tag,
                'total_price_tax_excl' => 10.0 * $quantity,
                'total_price_tax_incl' => 10.0 * $quantity,
            ]],
        ]);

        $orderId = (int) $order->orderId;
        $created['orders'][] = $orderId;

        return [
            'order' => $orderId,
            'line'  => (int) $db->setQuery(
                "SELECT id FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId . ' ORDER BY id ASC',
                0,
                1,
            )->loadResult(),
        ];
    };

    /**
     * A delivery note for one order line, built by the production builder.
     *
     * Lines are never hand-built: OrderItemLines::buildSalesLines() is the ONE
     * place an order line becomes a document line, and therefore the only place
     * the identity freeze item 1 landed can happen. A hand-built draft would
     * prove only that the issuer stores what it is given.
     *
     * @param string $label    What the document is for, in its buyer name.
     * @param array  $order    The order and line, as $makeOrder answered.
     * @param float  $quantity How many units the note ships.
     * @param bool   $apply    false leaves the stock effect outstanding.
     *
     * @return object The issued document.
     */
    $deliveryNote = static function (string $label, array $order, float $quantity, bool $apply = true) use (
        $seriesId, $language, $run, &$created
    ): object {
        $document = DocumentIssuer::issue(
            draft: [
                'doc_type'         => DocumentHelper::TYPE_DELIVERY_NOTE,
                'id_order'         => $order['order'],
                'id_series'        => $seriesId,
                'buyer_name'       => 'Edit Intent ' . $label . ' ' . $run,
                'created_by'       => 0,
                'movement_purpose' => 'Edit intent fixture',
                'lines'            => OrderItemLines::buildSalesLines(
                    orderId:  $order['order'],
                    docType:  DocumentHelper::TYPE_DELIVERY_NOTE,
                    picks:    [$order['line'] => ['selected' => 1, 'quantity' => $quantity]],
                    language: $language,
                ),
            ],
            applyStockEffect: $apply,
            actor:            new SystemActor(policy: 'edit intent suite fixture'),
        );

        $created['documents'][] = (int) $document->id;

        return $document;
    };

    /** The ledger rows one source wrote, read back as plain data, never from a return value. */
    $ledger = static fn (string $sourceType, int $sourceId): array => array_map(
        static fn (object $row): array => [
            (string) $row->movement_type, round((float) $row->qty_change, 6),
            (int) $row->item_id, (int) $row->combination_id, (int) $row->source_line_id,
        ],
        $observer->setQuery(
            'SELECT movement_type, qty_change, item_id, combination_id, source_line_id'
            . " FROM `{$p}alfa_inventory_movements` WHERE source_type = " . $observer->quote($sourceType)
            . ' AND source_id = ' . $sourceId . ' ORDER BY id',
        )->loadObjectList() ?: [],
    );

    /** The highest movement id right now — the watermark an arm measures from. */
    $watermark = static fn (): int => (int) $db->setQuery(
        "SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_inventory_movements`",
    )->loadResult();

    /** Everything that moved on this suite's product since a watermark, whoever wrote it. */
    $movedSince = static fn (int $mark): array => array_map(
        static fn (object $row): array => [
            (string) $row->source_type, (int) $row->source_id, (string) $row->movement_type,
            round((float) $row->qty_change, 6), (int) $row->item_id, (int) $row->combination_id,
            (int) $row->source_line_id,
        ],
        $observer->setQuery(
            'SELECT source_type, source_id, movement_type, qty_change, item_id, combination_id, source_line_id'
            . " FROM `{$p}alfa_inventory_movements` WHERE id > " . $mark . ' AND item_id = ' . $itemId
            . ' ORDER BY id',
        )->loadObjectList() ?: [],
    );

    /** How many movement rows of any kind are anchored on one order line. */
    $rowsOnLine = static fn (int $lineId): int => (int) $observer->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE source_line_id = " . $lineId,
    )->loadResult();

    /**
     * Retype an order line, exactly as the order save does before it reconciles.
     *
     * The EDIT is the row change; the production service under test is
     * InventoryBridge::syncOrderLines(), which that class's own docblock calls
     * "the single entry for every line edit (quantity change, added line,
     * deleted line, full-set save)". Driving the admin controller instead would
     * measure the order model, which is another lane's subject.
     *
     * @param int   $lineId   The order line.
     * @param float $quantity Its new quantity.
     */
    $retype = static function (int $lineId, float $quantity) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_order_items` SET quantity = " . $quantity . ' WHERE id = ' . $lineId,
        )->execute();
    };

    // ══ [R] WHAT EACH INTENT READS OF THE SAME LINE ════════════════════════
    // The arm that fails if someone "simplifies" the query by deleting the OR,
    // and the arm that fails if someone folds foreign_deducted_net into
    // deducted_net. Both read the SAME line in the SAME state; only the intent
    // differs, which is the whole design.
    echo "\n[R] The line-anchored arm is narrowed by intent, never severed\n";

    $orderR = $makeOrder('Read', 2.0, $comboA);
    $noteR = $deliveryNote('Read', $orderR, 2.0);
    $shelfAfterNoteR = $shelf($comboA);

    $check('[R-shipped] the note shipped both units before a single state is read', [
        $ledger('document', (int) $noteR->id),
        $rowsOnLine($orderR['line']),
    ], [[['deduct', -2.0, $itemId, $comboA, $orderR['line']]], 1]);

    /** One line's state under one intent, as the three numbers a converger reads. */
    $stateOf = static function (array $order, ReconciliationIntent $intent) use ($service): array {
        $state = $service->sourceLineState(
            sourceType: 'order',
            sourceId:   $order['order'],
            intent:     $intent,
            lineIds:    [$order['line']],
        )[$order['line']] ?? null;

        return $state === null ? [] : [
            'deducted_net'         => round((float) $state['deducted_net'], 6),
            'foreign_deducted_net' => round((float) $state['foreign_deducted_net'], 6),
            'reserved_remainder'   => round((float) $state['reserved_remainder'], 6),
        ];
    };

    // THE EDIT SEES NOTHING TO COMPENSATE. The order wrote no movement of its
    // own, so its own net is zero — and the note's two units are reported
    // separately, because a converger still has to know they are physically out.
    $check('[R-edit] an ordinary edit owns none of the delivery note\'s units, and is told they exist',
        $stateOf($orderR, ReconciliationIntent::OrderEdit),
        ['deducted_net' => 0.0, 'foreign_deducted_net' => 2.0, 'reserved_remainder' => 0.0]);

    // THE ARM IS NARROWED, NOT SEVERED. Delete the OR from the query and this
    // goes to 0.0 — and a cancelled order can no longer return a delivery
    // note's goods at all, which is the regression [L] would then report.
    $check('[R-lifecycle] a lifecycle restore owns the same units, because it is the path that returns them',
        $stateOf($orderR, ReconciliationIntent::LifecycleRestore),
        ['deducted_net' => 2.0, 'foreign_deducted_net' => 2.0, 'reserved_remainder' => 0.0]);

    // NEVER FOLDED, IN EITHER DIRECTION. Under a lifecycle restore the same two
    // units appear in both numbers; a caller that ADDED them would claim four.
    // That is why foreign_deducted_net is reported beside deducted_net and
    // never inside it.
    $check('[R-notfolded] the foreign report is the same two units, told separately and never summed in', [
        $stateOf($orderR, ReconciliationIntent::OrderEdit)['deducted_net']
            + $stateOf($orderR, ReconciliationIntent::OrderEdit)['foreign_deducted_net'],
        $stateOf($orderR, ReconciliationIntent::LifecycleRestore)['deducted_net'],
    ], [2.0, 2.0]);

    // ══ [N] THE FLIP: LOWERING A LINE MUST NOT DEDUCT A SECOND UNIT ════════
    // Caught during the build of item 2. With the edit intent in place but the
    // convergence target left at the full line quantity, the order could no
    // longer see the note's deduction, topped its own claim up to the line, and
    // took ANOTHER unit off the shelf — the original defect with its sign
    // reversed. This arm is the one that would go red again.
    echo "\n[N] Lowering a delivery-noted line neither restores nor deducts\n";

    $markN = $watermark();
    $retype($orderR['line'], 1.0);
    InventoryBridge::syncOrderLines($orderR['order']);

    $writtenN = $movedSince($markN);

    // On the record on every run, red or green: a reader should not have to
    // make a check fail to see what the edit did.
    echo '  note [N] the 2 -> 1 edit wrote ', \count($writtenN), ' movement(s): ', var_export($writtenN, true), "\n";

    $check('[N-nothing] a delivery-noted line lowered 2 -> 1 writes no movement at all, in either direction',
        $writtenN, []);

    $check('[N-shelf] …and the shelf is exactly where the parcel left it',
        $shelf($comboA), $shelfAfterNoteR);

    $check('[N-immutable] …and the document\'s own ledger rows are untouched',
        $ledger('document', (int) $noteR->id), [['deduct', -2.0, $itemId, $comboA, $orderR['line']]]);

    // ══ [M] MANY EDITS, STILL NOTHING ══════════════════════════════════════
    // The collapse case: a line that is retyped again and again must not walk
    // the shelf. Asserted AT EVERY STEP rather than only at the end, so a future
    // regression names the step that broke instead of the sequence.
    echo "\n[M] A delivery-noted line edited 4 -> 1 -> 2 -> 3 moves nothing at any step\n";

    $orderM = $makeOrder('Multi', 4.0, $comboA);
    $noteM = $deliveryNote('Multi', $orderM, 4.0);
    $ledgerM = $ledger('document', (int) $noteM->id);
    $shelfAfterNoteM = $shelf($comboA);

    $check('[M-shipped] the note shipped all four units before the first edit',
        $ledgerM, [['deduct', -4.0, $itemId, $comboA, $orderM['line']]]);

    foreach ([1.0, 2.0, 3.0] as $step => $quantity) {
        $markM = $watermark();
        $retype($orderM['line'], $quantity);
        InventoryBridge::syncOrderLines($orderM['order']);

        $check(\sprintf('[M-step%d] step %d (quantity -> %.1f) wrote no movement and left the shelf alone',
            $step + 1, $step + 1, $quantity), [
            $movedSince($markM),
            $shelf($comboA),
        ], [[], $shelfAfterNoteM]);
    }

    $check('[M-immutable] after three edits the document\'s ledger rows are byte-identical',
        $ledger('document', (int) $noteM->id), $ledgerM);

    // ══ [K] A COMBINATION EDIT DOES NOT REMAP A DOCUMENT'S MOVEMENT ════════
    // The order line is re-configured to a different variant — a supported
    // admin action. The document shipped variant A; nothing about a later edit
    // may re-point that, give A's shelf position back, or claim B instead.
    echo "\n[K] Re-configuring the line to another variant remaps nothing\n";

    $orderK = $makeOrder('Remap', 2.0, $comboA);
    $noteK = $deliveryNote('Remap', $orderK, 2.0);
    $ledgerK = $ledger('document', (int) $noteK->id);
    $shelfAfterNoteK = [$shelf($comboA), $shelf($comboB)];

    $check('[K-shipped] the note shipped two of variant A',
        $ledgerK, [['deduct', -2.0, $itemId, $comboA, $orderK['line']]]);

    // ── THE STALE-UNIT HEALING STEP, VERIFIED RATHER THAN TRUSTED ──────────
    // syncOrderLines() has a legitimate step that restores what the ORDER has
    // out on a unit its line no longer sells; it reads lineUnitNets(), which is
    // scoped to (source_type, source_id). The claim is that it therefore CANNOT
    // see a document's movement. That claim is load-bearing — if it ever became
    // line-scoped, a variant edit would hand a shipped parcel back — so it is
    // measured here, beside proof that the line DOES carry a movement the
    // reader could have found.
    $unitNets = $service->lineUnitNets(
        sourceType: 'order',
        sourceId:   $orderK['order'],
        lineIds:    [$orderK['line']],
    );

    $check('[K-blind] the healing step sees nothing on a line that a document HAS moved', [
        $unitNets,
        $rowsOnLine($orderK['line']),
    ], [[], 1]);

    $db->setQuery(
        "UPDATE `{$p}alfa_order_items` SET id_combination = " . $comboB . ' WHERE id = ' . $orderK['line'],
    )->execute();

    $markK = $watermark();
    InventoryBridge::syncOrderLines($orderK['order']);

    $writtenK = $movedSince($markK);

    echo '  note [K] the A -> B edit wrote ', \count($writtenK), ' movement(s): ', var_export($writtenK, true), "\n";

    $check('[K-nothing] moving the line to another variant writes no movement on either variant',
        $writtenK, []);

    // Both shelves, together: "A was not given back" and "B was not claimed
    // instead" are the two halves of not remapping, and a regression can hit
    // either one.
    $check('[K-shelves] variant A keeps its shipped position and variant B is not claimed in its place',
        [$shelf($comboA), $shelf($comboB)], $shelfAfterNoteK);

    $check('[K-immutable] the document still says what it said: two of variant A',
        $ledger('document', (int) $noteK->id), $ledgerK);

    // ══ [G] A DEFERRED OBLIGATION STILL LANDS WHERE IT WAS FROZEN ══════════
    // The stock effect of an issued document is a durable obligation, and it
    // outlives the request that issued it. Between the issue and the drain the
    // order line can be re-configured AND reconciled — item 2 put a new
    // reconciliation in that window, so the freeze is re-proven with one in it.
    echo "\n[G] An ordinary edit inside the deferred window does not re-point the obligation\n";

    $orderG = $makeOrder('Deferred', 2.0, $comboA);
    $noteG = $deliveryNote('Deferred', $orderG, 2.0, false);
    $documentG = (int) $noteG->id;

    $check('[G-pending] nothing has moved yet: the obligation is outstanding',
        $ledger('document', $documentG), []);

    InventoryEffectOutbox::enqueue(
        sourceType: 'document',
        sourceId:   $documentG,
        orderId:    $orderG['order'],
        payload:    DocumentHelper::TYPE_DELIVERY_NOTE,
    );

    $check('[G-enqueued] the obligation is the one the issuer would have written',
        (string) ($observer->setQuery(
            "SELECT status FROM `{$p}alfa_inventory_effect_outbox`"
            . " WHERE source_type = 'document' AND source_id = " . $documentG,
        )->loadResult() ?? ''), InventoryEffectOutbox::STATUS_PENDING);

    // The line moves to a THIRD variant, and the order is reconciled while the
    // obligation still stands.
    $db->setQuery(
        "UPDATE `{$p}alfa_order_items` SET id_combination = " . $comboC . ' WHERE id = ' . $orderG['line'],
    )->execute();
    InventoryBridge::recordPlacement(orderId: $orderG['order'], lineIds: [$orderG['line']]);

    $markG = $watermark();
    InventoryBridge::syncOrderLines($orderG['order']);

    // MEASURED, NOT PINNED. Nothing has moved on this line yet, so the order is
    // a live deducting order whose line sells two of C and holds nothing — it
    // covers itself, which is [O]'s rule, not a document being compensated.
    // What that costs while an obligation is outstanding is a question for the
    // owner, so the measurement is printed rather than frozen into a literal.
    echo '  note [G] reconciling inside the deferred window wrote: ',
        var_export($movedSince($markG), true), "\n";

    $shelfBeforeDrain = $shelf($comboA);

    $drained = InventoryEffectOutbox::drain(
        limit:          1,
        onlySourceId:   $documentG,
        onlySourceType: 'document',
    );

    // NON-VACUITY FIRST. "It landed on A" is true of a drain that did nothing,
    // so the drain is proven to have run before the ledger is read for it.
    $check('[G-drained] the obligation was claimed and applied, with no failure', [
        (int) ($drained['claimed'] ?? -1), (int) ($drained['applied'] ?? -1), (int) ($drained['failed'] ?? -1),
        (string) ($drained['errors'][$documentG] ?? ''),
    ], [1, 1, 0, '']);

    $check('[G-frozen] the movement applied to the variant the document froze, not the one the order now names', [
        $ledger('document', $documentG),
        round($shelfBeforeDrain - $shelf($comboA), 6),
    ], [[['deduct', -2.0, $itemId, $comboA, $orderG['line']]], 2.0]);

    // ══ [O] THE ORDER STILL RECONCILES ITS OWN CLAIM ═══════════════════════
    // WITHOUT THIS PAIR THE WHOLE SUITE IS VACUOUS. Every arm above is
    // satisfied by a reconciliation that has simply stopped working, and a
    // future reader who clamped the convergence target to zero would see a
    // green gate. So: an order whose line the document did not cover in full
    // still deducts the remainder itself, and still gives its OWN units back
    // when the line is lowered — while the document's unit never moves.
    echo "\n[O] The order still covers its own remainder, and still gives its own units back\n";

    $orderO = $makeOrder('Own', 3.0, $comboA);
    $shelfBeforeO = $shelf($comboA);
    $noteO = $deliveryNote('Own', $orderO, 1.0);
    $ledgerO = $ledger('document', (int) $noteO->id);

    $check('[O-shipped] the note shipped ONE of the three the line sells',
        [$ledgerO, round($shelfBeforeO - $shelf($comboA), 6)],
        [[['deduct', -1.0, $itemId, $comboA, $orderO['line']]], 1.0]);

    // max(0, 3 − 1): the order owes the two the note did not ship, and takes
    // exactly those. Clamp the target to zero and this goes empty.
    $markO = $watermark();
    InventoryBridge::syncOrderLines($orderO['order']);

    $check('[O-remainder] reconciling deducts the two units the document did not ship, and only those', [
        $movedSince($markO),
        round($shelfBeforeO - $shelf($comboA), 6),
    ], [[['order', $orderO['order'], 'deduct', -2.0, $itemId, $comboA, $orderO['line']]], 3.0]);

    // Lowered to one, which the note alone already covers: the ORDER's two
    // units come back, the document's one does not.
    $markO2 = $watermark();
    $retype($orderO['line'], 1.0);
    InventoryBridge::syncOrderLines($orderO['order']);

    $check('[O-edit] lowering the line returns the order\'s OWN two units and leaves the shipped one out', [
        $movedSince($markO2),
        round($shelfBeforeO - $shelf($comboA), 6),
    ], [[['order', $orderO['order'], 'restore', 2.0, $itemId, $comboA, $orderO['line']]], 1.0]);

    $check('[O-immutable] and the document\'s ledger rows never moved through any of it',
        $ledger('document', (int) $noteO->id), $ledgerO);

    // ══ [L] CANCELLATION STILL RESTORES EXACTLY AS BEFORE ══════════════════
    // This is the behaviour item 2 must NOT have broken, and the reason the
    // line-anchored arm was narrowed rather than deleted. Both routes are
    // proven: the lifecycle entry a status change takes, and the service call
    // every other cancellation path reaches.
    echo "\n[L] Cancelling an order still gives a delivery note's units back\n";

    $orderL = $makeOrder('Cancelled', 2.0, $comboA);
    $shelfBeforeL = $shelf($comboA);
    $noteL = $deliveryNote('Cancelled', $orderL, 2.0);
    $ledgerL = $ledger('document', (int) $noteL->id);

    $check('[L-shipped] the note shipped both units and the shelf fell by two',
        [$ledgerL, round($shelfBeforeL - $shelf($comboA), 6)],
        [[['deduct', -2.0, $itemId, $comboA, $orderL['line']]], 2.0]);

    $markL = $watermark();
    $restoredL = InventoryBridge::restoreOrder($orderL['order']);

    $check('[L-restored] restoreOrder() returns the two units, under the ORDER\'s identity, to the shelf they left', [
        round((float) $restoredL['restored_quantity'], 6),
        round((float) $restoredL['released_quantity'], 6),
        $movedSince($markL),
        $shelf($comboA),
    ], [
        2.0,
        0.0,
        [['order', $orderL['order'], 'restore', 2.0, $itemId, $comboA, $orderL['line']]],
        $shelfBeforeL,
    ]);

    $check('[L-immutable] the restore is the ORDER\'s act; the document\'s own rows are not rewritten',
        $ledger('document', (int) $noteL->id), $ledgerL);

    // The route a merchant actually takes: the status changes, and
    // syncOrderLines() reads claimFor() = none and hands over to restoreOrder().
    $orderC = $makeOrder('Lifecycle', 2.0, $comboA);
    $shelfBeforeC = $shelf($comboA);
    $noteC = $deliveryNote('Lifecycle', $orderC, 2.0);
    $ledgerC = $ledger('document', (int) $noteC->id);

    $check('[L-status-shipped] the second note shipped both of its units too',
        [$ledgerC, round($shelfBeforeC - $shelf($comboA), 6)],
        [[['deduct', -2.0, $itemId, $comboA, $orderC['line']]], 2.0]);

    $db->setQuery(
        "UPDATE `{$p}alfa_orders` SET id_order_status = " . $cancelled . ' WHERE id = ' . $orderC['order'],
    )->execute();

    $markC = $watermark();
    InventoryBridge::syncOrderLines($orderC['order']);

    $check('[L-status] a cancelled status reconciles to nothing and returns the shipped units the same way', [
        $movedSince($markC),
        $shelf($comboA),
        $ledger('document', (int) $noteC->id),
    ], [
        [['order', $orderC['order'], 'restore', 2.0, $itemId, $comboA, $orderC['line']]],
        $shelfBeforeC,
        $ledgerC,
    ]);

    // ══ [V] VOIDING A DOCUMENT ALONE RESTORES NOTHING ══════════════════════
    // A void withdraws every CLAIM a document made and no FACT it merely
    // recorded. A delivery note records that goods went out; correcting the
    // paperwork does not bring them back, and DocumentIssuer::void() reverses
    // restores only — deduct rows are deliberately left alone.
    echo "\n[V] Voiding a delivery note is paperwork, not a physical return\n";

    $orderV = $makeOrder('Voided', 2.0, $comboA);
    $shelfBeforeV = $shelf($comboA);
    $noteV = $deliveryNote('Voided', $orderV, 2.0);
    $ledgerV = $ledger('document', (int) $noteV->id);
    $shelfShippedV = $shelf($comboA);

    $check('[V-shipped] the note shipped both units before it is voided',
        [$ledgerV, round($shelfBeforeV - $shelfShippedV, 6)],
        [[['deduct', -2.0, $itemId, $comboA, $orderV['line']]], 2.0]);

    $markV = $watermark();
    $voided = DocumentIssuer::void(
        documentId: (int) $noteV->id,
        reason:     'edit intent suite: voided to prove a delivery note returns nothing',
        actorId:    $voidActor,
    );

    // NON-VACUITY FIRST. "Nothing was restored" is true of a void that never
    // happened, so the lifecycle state is read back from the row before the
    // shelf is asked anything.
    $check('[V-voided] the void went through and the document is VOIDED', [
        (int) $voided->status,
        (int) $observer->setQuery(
            "SELECT status FROM `{$p}alfa_documents` WHERE id = " . (int) $noteV->id,
        )->loadResult(),
    ], [DocumentHelper::STATUS_VOIDED, DocumentHelper::STATUS_VOIDED]);

    $check('[V-nothing] voiding it wrote no movement and left the shelf where the parcel left it',
        [$movedSince($markV), $shelf($comboA)], [[], $shelfShippedV]);

    $check('[V-immutable] and the deduction it recorded still stands, unreversed',
        $ledger('document', (int) $noteV->id), $ledgerV);

    // ══ [X] CHARACTERISATION: A DELETED DELIVERY-NOTED LINE ════════════════
    // NOT ENDORSED — MEASURED, so the owner can rule on it.
    //
    // Deleting a line is an ordinary edit, so under the item 2 contract it must
    // not un-ship the parcel, and it does not. The second half is the one to
    // look at: a LATER cancellation does not bring those units back either.
    //
    // Both halves rest on the same fact, and NEITHER is an item 2 change on
    // this fixture. Every reader of the line-anchored arm seeds the lines it
    // will look at from the source's CURRENT state — restoreOrder() from
    // InventoryBridge::orderLines(), syncOrderLines() from $currentIds, and
    // sourceLineState() itself from the source's ACTIVE reservations. A deleted
    // line with no reservation row appears in none of them, so $known is empty,
    // the arm has nothing to widen to, and the movement is invisible under
    // EITHER intent. That was equally true before the intent existed.
    //
    // What item 2 DID change is the neighbouring case, which this fixture
    // deliberately does not build: a deleted line that still held an ACTIVE
    // reservation IS in $known, so before item 2 the delete itself restored the
    // document's units. It no longer does — correctly, by the contract — and
    // the release in the same pass then takes that line out of $known for good.
    echo "\n[X] Characterisation: where a deleted delivery-noted line leaves the units\n";

    $orderX = $makeOrder('Deleted', 2.0, $comboA);
    $noteX = $deliveryNote('Deleted', $orderX, 2.0);
    $ledgerX = $ledger('document', (int) $noteX->id);
    $shelfShippedX = $shelf($comboA);

    $check('[X-shipped] the note shipped both units',
        $ledgerX, [['deduct', -2.0, $itemId, $comboA, $orderX['line']]]);

    $markX = $watermark();
    $db->setQuery("DELETE FROM `{$p}alfa_order_items` WHERE id = " . $orderX['line'])->execute();
    InventoryBridge::syncOrderLines($orderX['order']);

    $check('[X-delete] deleting the line un-ships nothing, which is the contract',
        [$movedSince($markX), $shelf($comboA)], [[], $shelfShippedX]);

    $markX2 = $watermark();
    $restoredX = InventoryBridge::restoreOrder($orderX['order']);

    echo '  note [X] cancelling AFTER the delete restored ',
        var_export(round((float) $restoredX['restored_quantity'], 6), true),
        ' unit(s); the shelf is ', var_export($shelf($comboA), true),
        ' and the document still reads ', var_export($ledger('document', (int) $noteX->id), true), "\n";

    $check('[X-orphaned] cancelling an order whose noted line was deleted first restores nothing', [
        round((float) $restoredX['restored_quantity'], 6),
        $movedSince($markX2),
        $shelf($comboA),
    ], [0.0, [], $shelfShippedX]);

    // ══ [Z] THE AXES THAT HAD NO BUSINESS MOVING ═══════════════════════════
    // Variant B is touched by exactly one thing in this suite: [K] re-configured
    // an order line onto it after a document had shipped variant A. If any edit
    // had remapped, absorbed or re-claimed that movement, B is where it would
    // show — so B is the axis that must read zero, and A is the control that
    // proves the counter can see a movement at all.
    echo "\n[Z] Nothing moved on the axes that had no business moving\n";

    $physicalOn = static fn (int $combinationId): int => (int) $observer->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE item_id = {$itemId}"
        . ' AND combination_id = ' . $combinationId
        . " AND movement_type IN ('deduct', 'restore')",
    )->loadResult();

    $check('[Z-untouched] no deduction or restore ever reached the variant an edit moved a line onto',
        [$physicalOn($comboB), $shelf($comboB)], [0, 40.0]);

    $check('[Z-live] …on a census that is not simply blind: the variant the documents shipped did move',
        $physicalOn($comboA) > 0, true);

    // Reservations are the other axis a reconciliation can walk. Nothing here
    // reserved anything — every order placed without a claim and every status
    // deducts — so an edit that quietly opened a hold would show up here.
    $check('[Z-noholds] no reconciliation left a reservation behind on this suite\'s product',
        (int) $observer->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE item_id = " . $itemId,
        )->loadResult(), 0);

    // ══ [P] A RESERVATION COVERS ONLY WHAT NO DOCUMENT HAS SHIPPED ═════════
    //
    // THE ITEM 2 FOLLOW-UP. [O] proves the rule on the PHYSICAL axis: the
    // order deducts the remainder a document did not ship. This section is the
    // same rule on the RESERVATION axis, and it exists because the two axes had
    // drifted apart. Measured 2026-09-22 through these same production
    // services: a 2-unit line whose delivery note had already deducted 2 moved
    // into a reserving status and gained a 2.0 hold ON TOP — shelf 38 AND
    // reserved 2, four units committed to a two-unit line, the availability
    // axis wrong by exactly what the document had moved.
    //
    // THE RULE, in the owner's words: an order reservation covers only the
    // portion of the current order quantity that is not already represented by
    // authoritative physical document-origin deductions for that line /
    // inventory identity. Therefore:
    //
    //     target = max(0, line quantity − foreign physical deducted quantity)
    //     delta  = target − the order's own active remainder
    //
    // THE DELTA STAYS SIGNED. A negative delta is how a hold that now exceeds
    // the target is RELEASED; clamping it at zero would strand the excess for
    // the life of the order. [P4] is the arm that goes red if it is clamped.
    //
    // THE OPERAND IS PER UNIT, NEVER PER LINE. sourceLineState() reports
    // foreign movements summed across every unit a line has ever touched —
    // the honest answer to "what else is out on this line" and the wrong
    // operand for sizing a claim, because a document's deduction on the
    // variant a line USED to sell would then satisfy the claim for the variant
    // it sells now. [P7] is the arm that goes red if the per-line figure is
    // used, and it is the reason lineUnitNets() grew a foreign leg.
    //
    // AND NOTHING IS REVERSED TO GET THERE. OrderEdit remains the intent: a
    // transition into a reserving status must not pull physically shipped
    // document units back. Every arm therefore re-reads the document's own
    // ledger rows afterwards, and [P5] and [P9] are the two that would catch a
    // reinterpretation of a document-origin movement.
    //
    // EVERY ARM READS THE LEDGER AND THE RESERVATION ROWS, through the
    // observer connection, and never a return value. Every arm states its
    // three numbers — quantity, foreign out, resulting hold — in its own
    // label, so a red reads as arithmetic rather than as a mystery.
    //
    // WHY THIS SECTION RUNS AFTER [Z]: [Z-noholds] proves that nothing above
    // left a reservation behind on this product, and these arms open holds on
    // purpose. Running them first would fail that census for the wrong reason;
    // running here gives every arm below a proven-empty baseline.
    echo "\n[P] A reservation covers only the portion no document has already shipped\n";

    // ── THE FIXTURE THESE ARMS ADD: HEADROOM ──────────────────────────────
    // A reservation is a claim on SALABLE quantity, and guardUnitBackorder()
    // measures it against (physical − reserved − the unit's safety floor),
    // refusing outright when the shop denies backorders. The sections above
    // have already shipped most of the opening receipt off these two shelves,
    // and these arms hold several lines open at once — so a shelf that merely
    // happens to be deep enough today would turn an ordinary edit upstairs
    // into a red down here, with a message about backorders and nothing to do
    // with the arithmetic under test. The top-up is added with adjust() through the
    // same production service the fixture uses, BEFORE the first watermark, so
    // no arm's movement census can see it.
    $toppedUp = [];

    foreach ([$comboA, $comboB] as $combinationId) {
        $toppedUp[$combinationId] = $service->adjust(
            itemId:        $itemId,
            combinationId: $combinationId,
            quantityDelta: 60.0,
            sourceType:    'manual',
            sourceId:      0,
        ) !== null;
    }

    $shelfToppedA = $shelf($comboA);
    $shelfToppedB = $shelf($comboB);

    $check('[P-headroom] both shelves took the top-up, so no arm below can fail for want of salable stock', [
        $toppedUp,
        $shelfToppedA >= 60.0,
        $shelfToppedB >= 60.0,
    ], [[$comboA => true, $comboB => true], true, true]);

    if ($shelfToppedA < 60.0 || $shelfToppedB < 60.0) {
        throw new RuntimeException(
            'the [P] arms could not be given salable headroom: the fixture cannot be built.',
        );
    }

    /** What the ORDER still actively holds on one unit of its line. */
    $holdOn = static fn (array $order, int $combinationId): float => round((float) $observer->setQuery(
        'SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0)'
        . " FROM `{$p}alfa_inventory_reservations`"
        . " WHERE source_type = 'order' AND source_id = " . (int) $order['order']
        . ' AND source_line_id = ' . (int) $order['line']
        . ' AND item_id = ' . $itemId . ' AND combination_id = ' . $combinationId
        . ' AND state = ' . $observer->quote(InventoryService::STATE_ACTIVE),
    )->loadResult(), 6);

    /** What it holds on the line whatever unit the hold sits on. */
    $holdOnLine = static fn (array $order): float => round((float) $observer->setQuery(
        'SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0)'
        . " FROM `{$p}alfa_inventory_reservations`"
        . " WHERE source_type = 'order' AND source_id = " . (int) $order['order']
        . ' AND source_line_id = ' . (int) $order['line']
        . ' AND state = ' . $observer->quote(InventoryService::STATE_ACTIVE),
    )->loadResult(), 6);

    /**
     * Reservation rows of ANY state this order ever opened.
     *
     * "It holds nothing" and "it never reserved anything" are different
     * facts: the first is also true of a hold that was opened and released,
     * which on the measured case would mean the shelf had been walked.
     */
    $holdRows = static fn (array $order): int => (int) $observer->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE source_type = 'order'"
        . ' AND source_id = ' . (int) $order['order'],
    )->loadResult();

    /**
     * The OPERAND, restated by the observer instead of trusted from the
     * service: net physical quantity a source OTHER than this order has out
     * on this line, for one inventory identity.
     */
    $foreignOutOn = static fn (array $order, int $combinationId): float => round((float) $observer->setQuery(
        'SELECT COALESCE(-SUM(qty_change), 0)'
        . " FROM `{$p}alfa_inventory_movements`"
        . ' WHERE source_line_id = ' . (int) $order['line']
        . ' AND item_id = ' . $itemId . ' AND combination_id = ' . $combinationId
        . " AND movement_type IN ('deduct', 'restore')"
        . " AND NOT (source_type = 'order' AND source_id = " . (int) $order['order'] . ')',
    )->loadResult(), 6);

    /**
     * Move an order to another status, exactly as [L-status] does.
     *
     * Written to the row rather than driven through StockPolicy::
     * handleStatusTransition(): the production service under test here is
     * InventoryBridge::syncOrderLines(), and the transition helper is a
     * caller of it, not the subject.
     *
     * @param array $order    The order, as $makeOrder answered.
     * @param int   $statusId The status to land in.
     */
    $setStatus = static function (array $order, int $statusId) use ($db, $p): void {
        $db->setQuery(
            "UPDATE `{$p}alfa_orders` SET id_order_status = " . $statusId . ' WHERE id = ' . (int) $order['order'],
        )->execute();
    };

    // ── [P1] FULLY DEDUCTED: quantity 2, foreign out 2, target 0 ───────────
    // THE MEASURED CASE, and the whole reason for the follow-up.
    $orderP1 = $makeOrder('Covered', 2.0, $comboA);
    $shelfBeforeP1 = $shelf($comboA);
    $noteP1 = $deliveryNote('Covered', $orderP1, 2.0);
    $ledgerP1 = $ledger('document', (int) $noteP1->id);
    $shelfShippedP1 = $shelf($comboA);

    $check('[P1-shipped] the note shipped both units; the order itself holds and has deducted nothing', [
        $ledgerP1,
        round($shelfBeforeP1 - $shelfShippedP1, 6),
        $holdRows($orderP1),
        $foreignOutOn($orderP1, $comboA),
    ], [[['deduct', -2.0, $itemId, $comboA, $orderP1['line']]], 2.0, 0, 2.0]);

    $setStatus($orderP1, $reserving);
    $markP1 = $watermark();
    InventoryBridge::syncOrderLines($orderP1['order']);

    echo '  note [P1] quantity 2.0, foreign out 2.0, target 0.0 -> held ',
        var_export($holdOnLine($orderP1), true), ', wrote ',
        var_export($movedSince($markP1), true), "\n";

    $check('[P1] quantity 2, foreign out 2 -> reservation 0: the transition holds nothing on top of the parcel', [
        $holdOnLine($orderP1),
        $holdRows($orderP1),
        $movedSince($markP1),
        $shelf($comboA),
        $ledger('document', (int) $noteP1->id),
    ], [0.0, 0, [], $shelfShippedP1, $ledgerP1]);

    // ── [P2] PARTIALLY DEDUCTED: quantity 4, foreign out 2, target 2 ───────
    // THE ARM THAT FAILS IF THE TARGET IS CLAMPED TO ZERO or the subtraction
    // is dropped altogether. Without it the whole section would be satisfied
    // by a build with reservations switched off.
    $orderP2 = $makeOrder('Partly', 4.0, $comboA);
    $noteP2 = $deliveryNote('Partly', $orderP2, 2.0);
    $ledgerP2 = $ledger('document', (int) $noteP2->id);
    $shelfShippedP2 = $shelf($comboA);

    $check('[P2-shipped] the note shipped two of the four the line sells', [
        $ledgerP2,
        $foreignOutOn($orderP2, $comboA),
        $holdRows($orderP2),
    ], [[['deduct', -2.0, $itemId, $comboA, $orderP2['line']]], 2.0, 0]);

    $setStatus($orderP2, $reserving);
    $markP2 = $watermark();
    InventoryBridge::syncOrderLines($orderP2['order']);

    echo '  note [P2] quantity 4.0, foreign out 2.0, target 2.0 -> held ',
        var_export($holdOnLine($orderP2), true), ', wrote ',
        var_export($movedSince($markP2), true), "\n";

    $check('[P2] quantity 4, foreign out 2 -> reservation 2: the hold is the remainder, not the line', [
        $holdOn($orderP2, $comboA),
        $holdOnLine($orderP2),
        $movedSince($markP2),
        $shelf($comboA),
        $ledger('document', (int) $noteP2->id),
    ], [2.0, 2.0, [], $shelfShippedP2, $ledgerP2]);

    // ── [P3] NOTHING DEDUCTED: quantity 4, foreign out 0, target 4 ─────────
    // ORDINARY BEHAVIOUR, UNTOUCHED. A reservation is a claim on salable
    // quantity and never a movement, so the shelf must not move either.
    $orderP3 = $makeOrder('Plain', 4.0, $comboA);
    $shelfBeforeP3 = $shelf($comboA);

    $check('[P3-clean] no document has touched this line: foreign out is zero and nothing is held', [
        $foreignOutOn($orderP3, $comboA),
        $holdRows($orderP3),
    ], [0.0, 0]);

    $setStatus($orderP3, $reserving);
    $markP3 = $watermark();
    InventoryBridge::syncOrderLines($orderP3['order']);

    echo '  note [P3] quantity 4.0, foreign out 0.0, target 4.0 -> held ',
        var_export($holdOnLine($orderP3), true), ', wrote ',
        var_export($movedSince($markP3), true), "\n";

    $check('[P3] quantity 4, foreign out 0 -> reservation 4: the whole line is held, and nothing moves', [
        $holdOn($orderP3, $comboA),
        $movedSince($markP3),
        $shelf($comboA),
    ], [4.0, [], $shelfBeforeP3]);

    // ── [P4] AN EXISTING HOLD THAT NOW EXCEEDS THE TARGET ─────────────────
    // THE SIGNED DELTA, IN BOTH OF ITS SHAPES.
    //
    // The owner's suggested recipe — reserve 4, then issue a note for 2, then
    // reconcile — does NOT by itself reach the negative branch, and the reason
    // is worth recording: commitReservation() consumes the line's ACTIVE
    // allocation through lockActiveReservationsForLine(), which is scoped to
    // (line, unit) and NOT to the source. The note therefore eats 2 of the
    // ORDER's hold as it ships, leaving remainder 2 against a target of 2 —
    // already the equilibrium the rule asks for. That is measured below as the
    // middle step, and the excess is then created honestly, by lowering the
    // line to a quantity the note alone already covers.
    $orderP4 = $makeOrder('Excess', 4.0, $comboA);
    $setStatus($orderP4, $reserving);
    $shelfBeforeP4 = $shelf($comboA);
    InventoryBridge::syncOrderLines($orderP4['order']);

    // NON-VACUITY FIRST: "the excess was released" is true of an order that
    // never held anything.
    $check('[P4-held] quantity 4, foreign out 0 -> the order holds all four before any document exists', [
        $holdOn($orderP4, $comboA),
        $shelf($comboA),
    ], [4.0, $shelfBeforeP4]);

    $noteP4 = $deliveryNote('Excess', $orderP4, 2.0);
    $ledgerP4 = $ledger('document', (int) $noteP4->id);
    $shelfShippedP4 = $shelf($comboA);

    $check('[P4-shipped] the note ships two, taking them from the hold it found: shelf 2 down, hold 2 left', [
        $ledgerP4,
        round($shelfBeforeP4 - $shelfShippedP4, 6),
        $holdOn($orderP4, $comboA),
        $foreignOutOn($orderP4, $comboA),
    ], [[['deduct', -2.0, $itemId, $comboA, $orderP4['line']]], 2.0, 2.0, 2.0]);

    $markP4 = $watermark();
    InventoryBridge::syncOrderLines($orderP4['order']);

    $check('[P4-equilibrium] quantity 4, foreign out 2 -> target 2 = the hold: reconciling moves nothing', [
        $holdOn($orderP4, $comboA),
        $movedSince($markP4),
        $shelf($comboA),
    ], [2.0, [], $shelfShippedP4]);

    // THE EXCESS. The line drops to two, which the note alone already covers:
    // target 0 against a hold of 2, so the delta is −2 and the release is the
    // only correct answer. Clamp the delta at zero and the hold stays.
    $markP4b = $watermark();
    $retype($orderP4['line'], 2.0);
    InventoryBridge::syncOrderLines($orderP4['order']);

    echo '  note [P4] quantity 2.0, foreign out 2.0, target 0.0 -> held ',
        var_export($holdOnLine($orderP4), true), ', wrote ',
        var_export($movedSince($markP4b), true), "\n";

    $check('[P4] quantity 2, foreign out 2 -> reservation 0: the excess hold is RELEASED, and moves no stock', [
        $holdOnLine($orderP4),
        $movedSince($markP4b),
        $shelf($comboA),
        $ledger('document', (int) $noteP4->id),
    ], [0.0, [], $shelfShippedP4, $ledgerP4]);

    // THE SAME SIGNED DELTA WITH NO DOCUMENT IN SIGHT, so a regression cannot
    // be explained away as something about documents: an order holding four
    // whose line drops to one converges DOWN to one, exactly.
    $orderP4c = $makeOrder('Shrinking', 4.0, $comboA);
    $setStatus($orderP4c, $reserving);
    InventoryBridge::syncOrderLines($orderP4c['order']);
    $shelfHeldP4c = $shelf($comboA);
    $markP4c = $watermark();
    $retype($orderP4c['line'], 1.0);
    InventoryBridge::syncOrderLines($orderP4c['order']);

    $check('[P4-shrink] quantity 4 -> 1, foreign out 0 -> reservation 1: three are released, none are moved', [
        $holdOn($orderP4c, $comboA),
        $movedSince($markP4c),
        $shelf($comboA),
    ], [1.0, [], $shelfHeldP4c]);

    // ── [P5] FOREIGN OUT GREATER THAN THE CURRENT QUANTITY ────────────────
    // The clamp, and the rule it protects: max(0, …) keeps the target at zero,
    // and the document's two units are NOT pulled back to make the arithmetic
    // tidy. A negative target reversed into a restore is the one thing this
    // whole item exists to prevent.
    $orderP5 = $makeOrder('Shrunk', 2.0, $comboA);
    $noteP5 = $deliveryNote('Shrunk', $orderP5, 2.0);
    $ledgerP5 = $ledger('document', (int) $noteP5->id);
    $shelfShippedP5 = $shelf($comboA);

    $check('[P5-shipped] the note shipped both units before the line was cut',
        [$ledgerP5, $foreignOutOn($orderP5, $comboA)],
        [[['deduct', -2.0, $itemId, $comboA, $orderP5['line']]], 2.0]);

    $retype($orderP5['line'], 1.0);
    $setStatus($orderP5, $reserving);
    $markP5 = $watermark();
    InventoryBridge::syncOrderLines($orderP5['order']);

    echo '  note [P5] quantity 1.0, foreign out 2.0, target 0.0 -> held ',
        var_export($holdOnLine($orderP5), true), ', wrote ',
        var_export($movedSince($markP5), true), "\n";

    $check('[P5] quantity 1, foreign out 2 -> reservation 0: nothing is held and nothing is un-shipped', [
        $holdOnLine($orderP5),
        $holdRows($orderP5),
        $movedSince($markP5),
        $shelf($comboA),
        $ledger('document', (int) $noteP5->id),
        $foreignOutOn($orderP5, $comboA),
    ], [0.0, 0, [], $shelfShippedP5, $ledgerP5, 2.0]);

    // ── [P6] REPEATED EDITS DO NOT ACCUMULATE ─────────────────────────────
    // reserve(additive: true) is an unconditional ADD, so this is the arm that
    // catches a convergence which has stopped converging: every step asserts
    // the hold equals THAT step's target, never the running sum. The watermark
    // is taken once, so "no movement" is cumulative over the whole sequence.
    $orderP6 = $makeOrder('Repeat', 4.0, $comboA);
    $noteP6 = $deliveryNote('Repeat', $orderP6, 2.0);
    $ledgerP6 = $ledger('document', (int) $noteP6->id);
    $shelfShippedP6 = $shelf($comboA);

    $check('[P6-shipped] the note shipped two, so every step below has a foreign out of exactly two',
        [$ledgerP6, $foreignOutOn($orderP6, $comboA), $holdRows($orderP6)],
        [[['deduct', -2.0, $itemId, $comboA, $orderP6['line']]], 2.0, 0]);

    $setStatus($orderP6, $reserving);
    $markP6 = $watermark();

    // 4 twice on purpose: the second is an edit that changes nothing, which is
    // precisely what an unconditional ADD turns into a doubled hold.
    foreach ([4.0, 4.0, 3.0, 5.0, 2.0, 4.0] as $step => $quantity) {
        $retype($orderP6['line'], $quantity);
        InventoryBridge::syncOrderLines($orderP6['order']);

        $check(\sprintf(
            '[P6-step%d] quantity %.1f, foreign out 2.0 -> reservation %.1f, never the running sum',
            $step + 1,
            $quantity,
            max(0.0, $quantity - 2.0),
        ), [
            $holdOn($orderP6, $comboA),
            $movedSince($markP6),
            $shelf($comboA),
        ], [max(0.0, $quantity - 2.0), [], $shelfShippedP6]);
    }

    // A STATUS EDIT IS AN EDIT TOO. Re-entering the status the order is
    // already in reconciles to the same target rather than adding to it.
    $setStatus($orderP6, $reserving);
    InventoryBridge::syncOrderLines($orderP6['order']);

    $check('[P6-restated] re-entering the same reserving status converges to 2, it does not add a second hold',
        [$holdOn($orderP6, $comboA), $movedSince($markP6)], [2.0, []]);

    // THE ROUND TRIP, which DOES move stock and must move it back. Reserving →
    // deducting fulfils the hold into a deduction of the target; deducting →
    // reserving returns the order's OWN units and re-opens a hold of the same
    // size. What must NOT happen is a hold of 4 at the end, or the document's
    // two units coming back with the order's two.
    $markP6b = $watermark();
    $setStatus($orderP6, $deducting);
    InventoryBridge::syncOrderLines($orderP6['order']);

    $check('[P6-fulfilled] quantity 4, foreign out 2 -> the hold of 2 becomes a deduction of 2, and no more', [
        $holdOnLine($orderP6),
        $movedSince($markP6b),
        round($shelfShippedP6 - $shelf($comboA), 6),
    ], [
        0.0,
        [['order', $orderP6['order'], 'deduct', -2.0, $itemId, $comboA, $orderP6['line']]],
        2.0,
    ]);

    $markP6c = $watermark();
    $setStatus($orderP6, $reserving);
    InventoryBridge::syncOrderLines($orderP6['order']);

    $check('[P6-roundtrip] back to reserving: the order\'s own two return and are held again, the note\'s stay out', [
        $holdOn($orderP6, $comboA),
        $movedSince($markP6c),
        $shelf($comboA),
        $ledger('document', (int) $noteP6->id),
    ], [
        2.0,
        [['order', $orderP6['order'], 'restore', 2.0, $itemId, $comboA, $orderP6['line']]],
        $shelfShippedP6,
        $ledgerP6,
    ]);

    // ── [P7] THE IDENTITY IS FROZEN AND FOREIGN UNITS DO NOT CROSS IT ─────
    // THE ARM THE OPERAND NARROWING EXISTS FOR. The note shipped variant A;
    // the line is then re-configured to variant B, which is a supported admin
    // action. B's claim is B's: A's shipped units do not satisfy it, and A's
    // movement is not re-pointed, reversed or given back to make room.
    //
    // Read the per-LINE foreign figure here — sourceLineState()'s — and this
    // is the arm that goes red: it would report 2 for a line that sells B,
    // the target would fall to 0, and a line selling two of B would hold
    // nothing at all.
    $orderP7 = $makeOrder('Crossed', 2.0, $comboA);
    $noteP7 = $deliveryNote('Crossed', $orderP7, 2.0);
    $ledgerP7 = $ledger('document', (int) $noteP7->id);
    $shelvesP7 = [$shelf($comboA), $shelf($comboB)];

    $check('[P7-shipped] the note shipped two of variant A, and variant B has nothing out on this line', [
        $ledgerP7,
        $foreignOutOn($orderP7, $comboA),
        $foreignOutOn($orderP7, $comboB),
    ], [[['deduct', -2.0, $itemId, $comboA, $orderP7['line']]], 2.0, 0.0]);

    $db->setQuery(
        "UPDATE `{$p}alfa_order_items` SET id_combination = " . $comboB . ' WHERE id = ' . $orderP7['line'],
    )->execute();

    $setStatus($orderP7, $reserving);
    $markP7 = $watermark();
    InventoryBridge::syncOrderLines($orderP7['order']);

    echo '  note [P7] quantity 2.0, foreign out on the unit the line NOW sells ',
        var_export($foreignOutOn($orderP7, $comboB), true), ', target 2.0 -> held ',
        var_export($holdOn($orderP7, $comboB), true), ' on B and ',
        var_export($holdOn($orderP7, $comboA), true), ' on A; wrote ',
        var_export($movedSince($markP7), true), "\n";

    $check('[P7] quantity 2, foreign out on B 0 -> B holds all 2; A\'s shipped units satisfy nothing', [
        $holdOn($orderP7, $comboB),
        $holdOn($orderP7, $comboA),
        $movedSince($markP7),
        [$shelf($comboA), $shelf($comboB)],
        $ledger('document', (int) $noteP7->id),
    ], [2.0, 0.0, [], $shelvesP7, $ledgerP7]);

    // ── [P8] CANCELLATION IS UNCHANGED ────────────────────────────────────
    // The item 2 behaviour, re-proven in the neighbourhood this follow-up
    // touches: an order that holds a reservation AND sits behind a delivery
    // note. Both routes, as [L] proves them for a deducting order — the
    // service call every cancellation path reaches, and the status change a
    // merchant actually makes.
    $orderP8 = $makeOrder('Cancelhold', 4.0, $comboA);
    $shelfBeforeP8 = $shelf($comboA);
    $noteP8 = $deliveryNote('Cancelhold', $orderP8, 2.0);
    $ledgerP8 = $ledger('document', (int) $noteP8->id);
    $setStatus($orderP8, $reserving);
    InventoryBridge::syncOrderLines($orderP8['order']);

    $check('[P8-staged] quantity 4, foreign out 2 -> the order holds 2 while the note has 2 out', [
        $holdOn($orderP8, $comboA),
        round($shelfBeforeP8 - $shelf($comboA), 6),
        $ledgerP8,
    ], [2.0, 2.0, [['deduct', -2.0, $itemId, $comboA, $orderP8['line']]]]);

    $markP8 = $watermark();
    $restoredP8 = InventoryBridge::restoreOrder($orderP8['order']);

    $check('[P8-direct] cancelling returns the note\'s two units under the ORDER\'s identity and lets the hold go', [
        round((float) $restoredP8['restored_quantity'], 6),
        round((float) $restoredP8['released_quantity'], 6),
        $movedSince($markP8),
        $holdOnLine($orderP8),
        $shelf($comboA),
        $ledger('document', (int) $noteP8->id),
    ], [
        2.0,
        2.0,
        [['order', $orderP8['order'], 'restore', 2.0, $itemId, $comboA, $orderP8['line']]],
        0.0,
        $shelfBeforeP8,
        $ledgerP8,
    ]);

    $orderP8b = $makeOrder('Cancelstatus', 4.0, $comboA);
    $shelfBeforeP8b = $shelf($comboA);
    $noteP8b = $deliveryNote('Cancelstatus', $orderP8b, 2.0);
    $ledgerP8b = $ledger('document', (int) $noteP8b->id);
    $setStatus($orderP8b, $reserving);
    InventoryBridge::syncOrderLines($orderP8b['order']);

    $check('[P8-staged2] the second order holds 2 behind a note that has 2 out',
        [$holdOn($orderP8b, $comboA), round($shelfBeforeP8b - $shelf($comboA), 6)], [2.0, 2.0]);

    $setStatus($orderP8b, $cancelled);
    $markP8b = $watermark();
    InventoryBridge::syncOrderLines($orderP8b['order']);

    $check('[P8] a cancelled status reconciles a holding order the same way: units back, hold gone', [
        $movedSince($markP8b),
        $holdOnLine($orderP8b),
        $shelf($comboA),
        $ledger('document', (int) $noteP8b->id),
    ], [
        [['order', $orderP8b['order'], 'restore', 2.0, $itemId, $comboA, $orderP8b['line']]],
        0.0,
        $shelfBeforeP8b,
        $ledgerP8b,
    ]);

    // ── [P9] A VOID ALONE RETURNS NO STOCK AND MANUFACTURES NO CAPACITY ───
    // [V] proves the first half for a deducting order. The half this follow-up
    // adds is the second: because the void deliberately leaves the deduct row
    // standing, the units are STILL out — so a later reconcile in a reserving
    // status must still see a foreign out of 2 and hold nothing extra. A void
    // that quietly erased the deduction would show up here as a hold of 2 on a
    // line whose goods have already left the building.
    $orderP9 = $makeOrder('Voidedhold', 2.0, $comboA);
    $shelfBeforeP9 = $shelf($comboA);
    $noteP9 = $deliveryNote('Voidedhold', $orderP9, 2.0);
    $ledgerP9 = $ledger('document', (int) $noteP9->id);
    $shelfShippedP9 = $shelf($comboA);

    $check('[P9-shipped] the note shipped both units before it is voided',
        [$ledgerP9, round($shelfBeforeP9 - $shelfShippedP9, 6)],
        [[['deduct', -2.0, $itemId, $comboA, $orderP9['line']]], 2.0]);

    $markP9 = $watermark();
    $voidedP9 = DocumentIssuer::void(
        documentId: (int) $noteP9->id,
        reason:     'edit intent suite: voided to prove no reservation capacity is manufactured',
        actorId:    $voidActor,
    );

    // NON-VACUITY FIRST: "the reconcile held nothing" is true of a void that
    // never happened, so the lifecycle state is read from the row first.
    $check('[P9-voided] the void went through, moved nothing, and left the deduction standing', [
        (int) $voidedP9->status,
        (int) $observer->setQuery(
            "SELECT status FROM `{$p}alfa_documents` WHERE id = " . (int) $noteP9->id,
        )->loadResult(),
        $movedSince($markP9),
        $shelf($comboA),
        $foreignOutOn($orderP9, $comboA),
    ], [DocumentHelper::STATUS_VOIDED, DocumentHelper::STATUS_VOIDED, [], $shelfShippedP9, 2.0]);

    $setStatus($orderP9, $reserving);
    $markP9b = $watermark();
    InventoryBridge::syncOrderLines($orderP9['order']);

    echo '  note [P9] after the void: quantity 2.0, foreign out ',
        var_export($foreignOutOn($orderP9, $comboA), true), ', target 0.0 -> held ',
        var_export($holdOnLine($orderP9), true), ', wrote ',
        var_export($movedSince($markP9b), true), "\n";

    $check('[P9] quantity 2, foreign out 2 after a void -> reservation 0: voiding manufactures no capacity', [
        $holdOnLine($orderP9),
        $holdRows($orderP9),
        $movedSince($markP9b),
        $shelf($comboA),
        $ledger('document', (int) $noteP9->id),
    ], [0.0, 0, [], $shelfShippedP9, $ledgerP9]);

    // ── [P-census] EVERY HOLD LEFT ON THIS PRODUCT BELONGS TO AN ARM ──────
    // The counterpart of [Z-noholds] for a section that opens holds on
    // purpose: the total still outstanding on the product must be exactly the
    // sum of the holds the arms above asserted, so a stray reservation opened
    // by a path nobody measured cannot hide behind them. Summed from the same
    // helpers rather than from a literal — a literal would go red twice for
    // one regression and tell a reader nothing the arm above had not.
    $openHolds = $holdOnLine($orderP2) + $holdOnLine($orderP3) + $holdOnLine($orderP4c)
        + $holdOnLine($orderP6) + $holdOnLine($orderP7);

    $check('[P-census] every reservation still open on this product is one an arm above accounted for', [
        round((float) $observer->setQuery(
            'SELECT COALESCE(SUM(quantity - fulfilled_quantity - released_quantity), 0)'
            . " FROM `{$p}alfa_inventory_reservations` WHERE item_id = " . $itemId
            . ' AND state = ' . $observer->quote(InventoryService::STATE_ACTIVE),
        )->loadResult(), 6),
        $openHolds > 0,
    ], [round($openHolds, 6), true]);
} catch (\Throwable $e) {
    // A throw that reaches here is a red result, not a crash: the tally still
    // prints, the teardown below still runs, and the exit code is still 1.
    $fail++;
    echo "  FAIL the suite threw before it finished\n";
    echo '    got  ', $e::class, ': ', $e->getMessage(), "\n";
    echo "    want no exception\n";
} finally {
    $teardown();

    $after = $census();
    $destroyed = [];
    $leftBehind = [];

    foreach ($after as $table => $count) {
        $delta = $count - $before[$table];

        if ($delta < 0) {
            $destroyed[$table] = $delta;
        } elseif ($delta > 0) {
            $leftBehind[$table] = $delta;
        }
    }

    $check('[T-destroyed] the suite destroyed nothing that was there before it', $destroyed, []);
    $check('[T-clean] the suite left nothing of its own behind', $leftBehind, []);
    $check('[T-clean] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $created['orders']), []);
    $check('[T-clean] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
}

echo "\nedit intent: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

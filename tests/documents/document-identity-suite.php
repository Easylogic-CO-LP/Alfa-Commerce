<?php

/**
 * A document FREEZES the inventory identity of the goods its lines move.
 *
 * THE DEFECT. `StockBridge::requestLines()` built every kernel request line by
 * reading `InventoryBridge::orderLines()` — the LIVE `#__alfa_order_items` row —
 * for the unit (`id_item`, `id_combination`) and for the cumulative ceiling
 * (`ordered`). Only the quantity was the document's own. The stock effect of an
 * issued document is not always applied in the request that issued it: it is a
 * durable obligation in `#__alfa_inventory_effect_outbox`, and a worker that
 * died, a movement that failed, or a merchant finishing it from the Background
 * screen drains it later. Between the issue and the drain the order line can be re-configured to
 * a different variant — a supported admin action — and the document then moved
 * goods it never named. A fiscal document that has taken a number is a frozen
 * statement of what left the shelf; it cannot be re-pointed by a later edit.
 *
 * SO THREE COLUMNS ON `#__alfa_document_items` CARRY THE ANSWER AT ISSUE:
 * `id_item`, `id_combination` and `movement_bound` — the authorised cumulative
 * ceiling as at issue, which is the ORDER LINE's quantity, not the document
 * line's. All three are NULLABLE and NULL is a statement: "this line carries no
 * inventory identity or movement authority". A NOT NULL zero default would read
 * as "authorised to move nothing" on a line where the question does not arise,
 * and would make a forgotten write indistinguishable from a deliberate zero.
 *
 * AND TWO LIFECYCLE FACTS ON `#__alfa_documents`: `status` is NOT NULL with NO
 * DEFAULT, so a writer that forgets the lifecycle state fails loudly instead of
 * minting a document (STATUS_DRAFT is gone — a document either exists as an
 * issued fiscal fact or does not exist); and `id_replaces` is the ONE canonical
 * replacement reference, written only by the explicit Void & Replace workflow,
 * with `replaced_by` DERIVED from it and never persisted.
 *
 * WHAT THIS PINS, on artefacts that can drift apart independently:
 *
 *   Oracle A — the committed installer text, which is what a FRESH install
 *   produces. Read through SourceFile so a missing file is red, never silence.
 *   Oracle B — the live schema, from information_schema on a connection of its
 *   own. MEASURED TRAP: MariaDB 10.2+ answers COLUMN_DEFAULT with the SQL TEXT
 *   of the default, so a string default comes back QUOTED and an explicit
 *   DEFAULT NULL comes back as the four characters NULL. Only a column with no
 *   default at all reads back as SQL NULL, which is what [D-nodefault] asserts.
 *   Oracle C — the behaviour, through the production services and no others:
 *   OrderItemLines::buildSalesLines() (the ONE place an order line becomes a
 *   document line, and therefore the one place the freeze can happen) into
 *   DocumentIssuer::issue(), then InventoryEffectOutbox::drain() →
 *   StockBridge::applyForDocument(), and InventoryBridge::syncOrderLines().
 *   Item lines are never hand-built here: a draft that stated the identity
 *   itself would prove only that the issuer stores what it is given. Asserted
 *   on the LEDGER ROWS, never on a return value — what the kernel answered and
 *   what it wrote are two facts.
 *
 * NOTHING HERE TOUCHES THE SHOP. The product, its two variants, their stock,
 * the orders, the series and the documents are all this suite's own; the item
 * is unpublished and in no category, so nothing lists it and nothing can buy
 * it. Every row is removed on every exit path — including a fatal, through
 * register_shutdown_function — and the closing census proves it.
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
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Document\SystemActor;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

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

// DocumentIssuer asks the one who issues for the Sales Documents: Create
// permission, and refuses a request with no identity. The automatic issue on a
// status change names the shop's own policy instead (SystemActor), and so does
// every issue below: this suite's subject is what a document freezes, not who
// may issue it. The request itself runs as the guest identity.
$app->loadIdentity(new User(0));
$issuer = new SystemActor(policy: 'document identity suite fixture');

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// ORACLE B RUNS ON ITS OWN CONNECTION. What the schema is, and what a row
// holds, are read independently of the connection the writes went through.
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

echo "A document freezes the inventory identity of the goods its lines move\n", str_repeat('=', 74), "\n\n";

$run  = bin2hex(random_bytes(4));
$mark = 'ALFA-DI-' . strtoupper($run);

// ── the census, taken before a single fixture row exists ─────────────────────
// Every table this suite can write, including the ones the gate's own census
// cannot see (the document tables, the inventory ledger and the effect outbox),
// so "cleanup proven" is proven here rather than assumed.
$touched = [
    'alfa_documents', 'alfa_document_items', 'alfa_document_taxes', 'alfa_document_series',
    'alfa_orders', 'alfa_order_items', 'alfa_order_activity_log', 'alfa_user_info',
    'alfa_items', 'alfa_item_combinations',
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

// When the run began: an issued document owes the shop's reconciliation check a delayed run that no id of the run
// names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

// ── teardown, registered BEFORE the first fixture row ───────────────────────
// Issuance, the outbox drain and every kernel command COMMIT, so there is no
// transaction to roll back: the rows have to be removed by id. Registered as a
// shutdown function so a fatal anywhere below still cleans up, and called
// explicitly at the end so the closing census sees a clean table.
$created = [
    'items' => [], 'combinations' => [], 'series' => [],
    'orders' => [], 'documents' => [], 'userinfo' => [],
];
$seriesCodes = ['DN' . strtoupper($run), 'IV' . strtoupper($run), 'CN' . strtoupper($run)];
$torn = false;

$teardown = static function () use (&$db, &$p, &$created, &$seriesCodes, &$torn, $since): void {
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
            $db->setQuery(
                'DELETE FROM `' . $p . 'alfa_notifications` WHERE ' . $db->quoteName('dedup_key') . ' = '
                . $db->quote(InventoryEffectOutbox::DOCUMENT_NOTICE_PREFIX . $docId),
            )->execute();
        });
    }

    // The ledger, by the unit that owns it: this suite's product and its two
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
            // Operations by SOURCE as well as by harvested id: a reconcile
            // that moves nothing still journals its command (recordOperation()
            // runs unconditionally at the end of commitReservation), so since
            // item 2 the ordinary-edit path leaves an operation with no
            // movement to find it by.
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

    foreach ($created['series'] as $seriesId) {
        $sweep(static function () use ($db, $p, $seriesId): void {
            $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id = " . (int) $seriesId)->execute();
        });
    }

    // The codes carry this run's random suffix, so they cannot name a merchant's
    // series — this covers a crash between the insert and the id being captured.
    $sweep(static function () use ($db, $p, $seriesCodes): void {
        $db->setQuery(
            "DELETE FROM `{$p}alfa_document_series` WHERE code IN ("
            . implode(',', array_map(static fn (string $code): string => $db->quote($code), $seriesCodes)) . ')',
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

    // Last, after every write above: the delayed runs of the shop's checks the
    // run's writes owed and that have not started.
    $sweep(static fn () => DelayedRuns::withdraw(db: $db, since: $since));

    // Only a sweep that ran to the end may stop the shutdown re-entry from
    // trying again; every DELETE above is idempotent, so a repeat costs nothing.
    $torn = !$failed;
};

register_shutdown_function($teardown);

try {
    // ══ 0. THE SCHEMA — ORACLE A, the committed installer text ═════════════
    $installSql = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql');

    /** The CREATE TABLE block of one installer table, throwing when it is not there. */
    $block = static function (string $table) use ($installSql): string {
        $start = strpos($installSql, 'CREATE TABLE IF NOT EXISTS `' . $table . '` (');

        if ($start === false) {
            throw new RuntimeException('install.mysql.utf8.sql declares no ' . $table);
        }

        $end = strpos($installSql, "\n) ENGINE=", $start);

        return substr($installSql, $start, $end === false ? null : $end - $start);
    };

    /**
     * The whole declaration line of one column, comment included. Throws rather
     * than answering an empty string: a pin that silently reads nothing passes
     * for ever while guarding nothing.
     */
    $declared = static function (string $table, string $column) use ($block): string {
        if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+.*$/mi', $block($table), $m)) {
            throw new RuntimeException('install.mysql.utf8.sql declares no ' . $table . '.' . $column);
        }

        return trim($m[0]);
    };

    /** Whether a table block declares a column at all — for the negative pins. */
    $declares = static fn (string $table, string $column): bool
        => (bool) preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+/mi', $block($table));

    /**
     * A declared column's type, nullability and default — the declaration with
     * the name, the COMMENT and the trailing comma taken off. The default is
     * kept deliberately: "NOT NULL" and "NOT NULL DEFAULT 0" are the two
     * answers this item exists to tell apart.
     */
    $declaredType = static function (string $table, string $column) use ($declared): string {
        $line = preg_replace('/^`[^`]+`\s+/', '', $declared($table, $column));

        return rtrim(trim((string) preg_split('/\s+COMMENT\s+/i', (string) $line)[0]), ',');
    };

    $check('[S-SQL-identity] the installer declares the three frozen identity columns, all nullable', [
        $declaredType('#__alfa_document_items', 'id_item'),
        $declaredType('#__alfa_document_items', 'id_combination'),
        $declaredType('#__alfa_document_items', 'movement_bound'),
    ], ['int(11) DEFAULT NULL', 'int(10) UNSIGNED DEFAULT NULL', 'decimal(24,8) DEFAULT NULL']);

    $check('[S-SQL-status] the installer declares documents.status NOT NULL with NO DEFAULT',
        $declaredType('#__alfa_documents', 'status'), 'tinyint(1) NOT NULL');

    // The comment is the contract a merchant and a future reader see. A status
    // column whose comment still describes a draft state has not been finished,
    // whatever the type says. The DEFAULT is not tested here — the type above
    // already carries it, and this comment says the words "NO DEFAULT".
    $statusLine = $declared('#__alfa_documents', 'status');

    $check('[S-SQL-status-comment] …and its comment describes only issued and voided', [
        (bool) preg_match('/\bdraft\b/i', $statusLine),
        str_contains($statusLine, '1 issued'),
        str_contains($statusLine, '2 voided'),
    ], [false, true, true]);

    $replacesLine = $declared('#__alfa_documents', 'id_replaces');

    $check('[S-SQL-replaces] the installer declares one nullable replacement reference, with its index and NO foreign key', [
        $declaredType('#__alfa_documents', 'id_replaces'),
        str_contains($block('#__alfa_documents'), 'KEY `idx_replaces` (`id_replaces`)'),
        (bool) preg_match('/FOREIGN KEY[^\n]*`id_replaces`/i', $block('#__alfa_documents')),
    ], ['int(11) UNSIGNED DEFAULT NULL', true, false]);

    $check('[S-SQL-replaces-comment] …and its comment records that replaced_by derives from it', [
        str_contains($replacesLine, 'replaced_by'),
        str_contains(strtolower($replacesLine), 'derived'),
    ], [true, true]);

    // replaced_by is DERIVED (WHERE id_replaces = :id). The negative is matched
    // on a BACKTICKED DECLARATION, never on the bare word: the id_replaces
    // comment names replaced_by to say it is derived, and a substring test would
    // read that sentence as the column it forbids.
    $check('[S-SQL-derived] no table in the installer declares a replaced_by column',
        (bool) preg_match('/^\s*`replaced_by`\s+/mi', $installSql), false);

    $check('[S-SQL-no-rma] the document tables carry no Returns-shaped column', [
        $declares('#__alfa_document_items', 'is_return'),
        $declares('#__alfa_document_items', 'returned_quantity'),
        $declares('#__alfa_document_items', 'movement_mode'),
        $declares('#__alfa_documents', 'is_return'),
    ], [false, false, false, false]);

    // ══ 0b. THE SCHEMA — ORACLE B, the live database ═══════════════════════
    $wanted = [
        [$p . 'alfa_document_items', 'id_item'],
        [$p . 'alfa_document_items', 'id_combination'],
        [$p . 'alfa_document_items', 'movement_bound'],
        [$p . 'alfa_document_items', 'id_order_item'],
        [$p . 'alfa_document_items', 'quantity'],
        [$p . 'alfa_documents', 'status'],
        [$p . 'alfa_documents', 'id_replaces'],
        [$p . 'alfa_documents', 'id_corrects'],
    ];

    $pairs = implode(' OR ', array_map(
        static fn (array $pair): string => '(TABLE_NAME = ' . $observer->quote($pair[0])
            . ' AND COLUMN_NAME = ' . $observer->quote($pair[1]) . ')',
        $wanted,
    ));

    $columns = [];

    foreach ($observer->setQuery(
        'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, NUMERIC_PRECISION, NUMERIC_SCALE,'
        . ' IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT'
        . ' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND (' . $pairs . ')',
    )->loadObjectList() ?: [] as $column) {
        $columns[$column->TABLE_NAME . '.' . $column->COLUMN_NAME] = $column;
    }

    /** One live column, throwing when the database does not have it at all. */
    $live = static function (string $table, string $column) use ($columns): object {
        if (!isset($columns[$table . '.' . $column])) {
            throw new RuntimeException('information_schema knows no ' . $table . '.' . $column);
        }

        return $columns[$table . '.' . $column];
    };

    /**
     * MEASURED TRAP. MariaDB 10.2+ answers COLUMN_DEFAULT with the SQL TEXT of
     * the default: a string default comes back QUOTED ("'x'") and an explicit
     * DEFAULT NULL comes back as the four characters NULL. Only a column that
     * declares no default at all reads back as SQL NULL — which is the case
     * asserted, and the reason this is a named predicate rather than a
     * comparison written out four times.
     */
    $noDefaultAtAll = static fn (object $column): bool => $column->COLUMN_DEFAULT === null;

    /** Nullable columns: no default, or the NULL literal MariaDB reports for DEFAULT NULL. */
    $defaultsToNull = static fn (object $column): bool => $column->COLUMN_DEFAULT === null
        || strtoupper(trim((string) $column->COLUMN_DEFAULT)) === 'NULL';

    /**
     * A live column as [type, unsigned, nullable]. The display width is NOT
     * part of it: MySQL 8.0.19 dropped it from COLUMN_TYPE while MariaDB still
     * reports it, and an int(11)/int mismatch between two servers is not the
     * drift this suite is looking for. Signedness is, because it is what keeps
     * id_combination the same domain as the column it mirrors.
     */
    $shape = static fn (object $column): array => [
        strtolower((string) $column->DATA_TYPE),
        str_contains(strtolower((string) $column->COLUMN_TYPE), 'unsigned'),
        (string) $column->IS_NULLABLE,
    ];

    $check('[S-DB-identity] the live identity columns are the declared types and every one is nullable', [
        $shape($live($p . 'alfa_document_items', 'id_item')),
        $shape($live($p . 'alfa_document_items', 'id_combination')),
        $shape($live($p . 'alfa_document_items', 'movement_bound')),
    ], [['int', false, 'YES'], ['int', true, 'YES'], ['decimal', false, 'YES']]);

    // The bound is a quantity, so it is the same decimal the document's own
    // quantity is: a narrower scale would round a movement ceiling.
    $check('[S-DB-bound-scale] movement_bound carries the same precision and scale as the line quantity', [
        [
            (int) $live($p . 'alfa_document_items', 'movement_bound')->NUMERIC_PRECISION,
            (int) $live($p . 'alfa_document_items', 'movement_bound')->NUMERIC_SCALE,
        ],
        [
            (int) $live($p . 'alfa_document_items', 'quantity')->NUMERIC_PRECISION,
            (int) $live($p . 'alfa_document_items', 'quantity')->NUMERIC_SCALE,
        ],
    ], [[24, 8], [24, 8]]);

    $check('[S-DB-identity-default] …and none of them defaults to a zero that would pass for an answer', [
        $defaultsToNull($live($p . 'alfa_document_items', 'id_item')),
        $defaultsToNull($live($p . 'alfa_document_items', 'id_combination')),
        $defaultsToNull($live($p . 'alfa_document_items', 'movement_bound')),
    ], [true, true, true]);

    // The comment is what tells the next reader that NULL is an answer and not
    // an omission, on the one column whose type cannot say it.
    $check('[S-DB-bound-comment] the live movement_bound comment says NULL means no movement authority', [
        str_contains((string) $live($p . 'alfa_document_items', 'movement_bound')->COLUMN_COMMENT, 'NULL'),
        str_contains(strtolower((string) $live($p . 'alfa_document_items', 'movement_bound')->COLUMN_COMMENT), 'authority'),
    ], [true, true]);

    // ── D (schema half): the lifecycle state is never implicit ──────────────
    $statusColumn = $live($p . 'alfa_documents', 'status');

    $check('[D-nodefault] documents.status is NOT NULL and declares NO DEFAULT AT ALL',
        [(string) $statusColumn->IS_NULLABLE, $noDefaultAtAll($statusColumn)], ['NO', true]);

    $check('[D-status-comment] the live status comment describes only issued and voided', [
        (bool) preg_match('/\bdraft\b/i', (string) $statusColumn->COLUMN_COMMENT),
        str_contains((string) $statusColumn->COLUMN_COMMENT, '1 issued'),
    ], [false, true]);

    // ── E (schema half): the one canonical replacement reference ────────────
    $replacesColumn = $live($p . 'alfa_documents', 'id_replaces');

    $check('[E-column] documents.id_replaces is nullable and declared exactly like id_corrects, which it sits beside', [
        $shape($replacesColumn),
        $defaultsToNull($replacesColumn),
        $shape($live($p . 'alfa_documents', 'id_corrects')) === $shape($replacesColumn),
    ], [['int', true, 'YES'], true, true]);

    // The index is not symmetry: replaced_by is DERIVED by WHERE id_replaces =
    // :id, so this index is what makes the derivation a key lookup rather than a
    // scan of every document the shop has ever issued.
    $replacesIndex = $observer->setQuery(
        'SELECT INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME FROM information_schema.STATISTICS'
        . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $observer->quote($p . 'alfa_documents')
        . ' AND INDEX_NAME = ' . $observer->quote('idx_replaces'),
    )->loadObjectList() ?: [];

    $check('[E-index] idx_replaces exists and is the single-column key the derivation reads',
        array_map(static fn (object $row): array => [(int) $row->SEQ_IN_INDEX, (string) $row->COLUMN_NAME], $replacesIndex),
        [[1, 'id_replaces']]);

    $check('[E-derived] no alfa table in the live schema carries a replaced_by column',
        (int) $observer->setQuery(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND COLUMN_NAME = ' . $observer->quote('replaced_by')
            . ' AND TABLE_NAME LIKE ' . $observer->quote($p . 'alfa%'),
        )->loadResult(), 0);

    // No foreign key may point out of id_replaces: ON DELETE CASCADE would
    // destroy a replacement together with the document it supersedes, and SET
    // NULL would erase the provenance the column exists to record.
    $check('[E-no-fk] no foreign key constrains id_replaces',
        (int) $observer->setQuery(
            'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = ' . $observer->quote($p . 'alfa_documents')
            . ' AND COLUMN_NAME = ' . $observer->quote('id_replaces')
            . ' AND REFERENCED_TABLE_NAME IS NOT NULL',
        )->loadResult(), 0);

    // ══ 0c. THE LIFECYCLE CONSTANTS AND THE ONE WRITER ═════════════════════
    // A document is an issued fiscal fact or it does not exist. STATUS_DRAFT is
    // the state that made "forgot to set it" indistinguishable from "meant it",
    // which is the same reasoning the NO DEFAULT above rests on.
    $statusConstants = array_filter(
        (new ReflectionClass(DocumentHelper::class))->getConstants(),
        static fn (string $name): bool => str_starts_with($name, 'STATUS_'),
        ARRAY_FILTER_USE_KEY,
    );

    $check('[D-nodraft] DocumentHelper publishes exactly two lifecycle states, and STATUS_DRAFT is not one of them', [
        \defined(DocumentHelper::class . '::STATUS_DRAFT'),
        $statusConstants,
    ], [false, ['STATUS_ISSUED' => 1, 'STATUS_VOIDED' => 2]]);

    // Comments stripped: a docblock that still explains the old draft state is
    // documentation to correct, not a writer that mints one.
    $issuerCode = preg_replace(
        '/\s+/', ' ',
        SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/DocumentIssuer.php'),
    );

    $check('[D-explicit] the issuer writes the lifecycle state explicitly, from the named constant', [
        str_contains($issuerCode, '$doc->status = DocumentHelper::STATUS_ISSUED;'),
        str_contains($issuerCode, 'STATUS_DRAFT'),
    ], [true, false]);

    // THE SCAN IS NON-VACUOUS BY CONSTRUCTION. A walk that finds nothing, or a
    // filter that reads nothing, would make "no shipped source names it" true of
    // an empty string; the positive control is the same scan finding the
    // constant that DID survive.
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

    $namesDraft  = [];
    $namesIssued = 0;

    foreach ($sources as $path) {
        $raw = SourceFile::read($path);

        if (!str_contains($raw, 'STATUS_DRAFT') && !str_contains($raw, 'STATUS_ISSUED')) {
            continue;
        }

        // Only the hits are tokenised — a comment naming a retired constant is
        // not a writer, and tokenising every file to learn that would cost the
        // gate seconds for nothing.
        $code = SourceFile::code($path);

        if (str_contains($code, 'STATUS_ISSUED')) {
            $namesIssued++;
        }

        if (str_contains($code, 'STATUS_DRAFT')) {
            $namesDraft[] = substr($path, \strlen(JPATH_BASE) + 1);
        }
    }

    $check('[D-nodraft-shipped] no shipped source names the retired constant, on a scan that can see the surviving one',
        [$namesDraft, $sources !== [], $namesIssued > 0], [[], true, true]);

    // ══ 1. THE FIXTURES ════════════════════════════════════════════════════
    // A product of this suite's own with two variants. Unpublished and in no
    // category, so the storefront cannot reach it; stock-managed, so the kernel
    // tracks both variants as units of their own.
    $now = Factory::getDate()->toSql();

    $item = (object) [
        'id_category_default' => 0,
        'sku'                 => $mark,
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

    foreach (['A', 'B'] as $letter) {
        // insertObject() takes its object by reference, so it needs a variable.
        $combination = (object) [
            'item_id'            => $itemId,
            'signature'          => strtolower($mark) . '-' . strtolower($letter),
            'sku'                => $mark . '-' . $letter,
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

    $check('fixture: the product and its two distinct variants exist',
        [$itemId > 0, $comboA > 0, $comboB > 0, $comboA !== $comboB], [true, true, true, true]);

    $service = new InventoryService();

    // Both variants are stocked, and deliberately stocked EQUALLY. The deferred
    // arm asks which unit a document moved, not whether it could: a variant the
    // shelf could not cover would answer that question with a refusal.
    $received = [];

    foreach ([$comboA, $comboB] as $combinationId) {
        $result = $service->adjust(
            itemId:        $itemId,
            combinationId: $combinationId,
            quantityDelta: 20.0,
            sourceType:    'manual',
            sourceId:      0,
        );

        $received[$combinationId] = $result !== null;
    }

    /** The physical shelf for one variant, summed over every location. */
    $shelf = static fn (int $combinationId): float => round((float) $db->setQuery(
        "SELECT COALESCE(SUM(quantity), 0) FROM `{$p}alfa_inventory_stock`"
        . " WHERE item_id = {$itemId} AND combination_id = " . $combinationId,
    )->loadResult(), 6);

    $check('fixture: both variants are tracked units and both shelves hold the received quantity',
        [$received, $shelf($comboA), $shelf($comboB)],
        [[$comboA => true, $comboB => true], 20.0, 20.0]);

    // A status that notifies nobody, issues nothing of its own and grants
    // nothing — and one that DEDUCTS (stock_operation = 0), which is the branch
    // [C] characterises. Pinned rather than assumed: on a reservation status
    // syncOrderLines takes an entirely different arm.
    $quiet = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0 AND stock_operation = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();

    $check('fixture: a quiet, stock-deducting order status exists to place into', $quiet > 0, true);

    if ($quiet <= 0) {
        throw new RuntimeException('no quiet deducting order status exists: this suite cannot build its fixture.');
    }

    // Three series of this suite's own, never default: is_default = 1 would
    // demote the merchant's own default series for the same type. The credit
    // series serves section [G].
    $seriesIds = [];

    foreach ([
        DocumentHelper::TYPE_DELIVERY_NOTE  => $seriesCodes[0],
        DocumentHelper::TYPE_INVOICE        => $seriesCodes[1],
        DocumentHelper::TYPE_CREDIT_INVOICE => $seriesCodes[2],
    ] as $docType => $code) {
        $series = (object) [
            'doc_type'    => $docType,
            'code'        => $code,
            'title'       => 'document identity fixture ' . $run,
            'prefix'      => $code . '-',
            'padding'     => 4,
            'next_number' => 1,
            'year_scoped' => 0,
            'branch_code' => '',
            'seller_name' => 'Document Identity Fixture Seller',
            'is_default'  => 0,
            'state'       => 1,
            'created'     => $now,
        ];
        $db->insertObject('#__alfa_document_series', $series, 'id');
        $seriesIds[$docType] = (int) $series->id;
        $created['series'][] = (int) $series->id;
    }

    $check('fixture: a numbering series exists for the moving type and for the fiscal one',
        [$seriesIds[DocumentHelper::TYPE_DELIVERY_NOTE] > 0, $seriesIds[DocumentHelper::TYPE_INVOICE] > 0], [true, true]);

    // The document type registry is the authority on what issuing a type means
    // for stock, and the two arms below depend on those two answers being
    // different. Read from the registry, never assumed from the alias.
    $check('fixture: the registry says the delivery note deducts and the invoice moves nothing', [
        DocumentHelper::stockEffectForDocument(DocumentHelper::TYPE_DELIVERY_NOTE, false),
        DocumentHelper::stockEffectForDocument(DocumentHelper::TYPE_INVOICE, false),
    ], [DocumentHelper::STOCK_EFFECT_DEDUCT, DocumentHelper::STOCK_EFFECT_NONE]);

    $language = DocumentHelper::defaultLanguageTag();

    /**
     * One order of this suite's own, carrying one line of the fixture product.
     *
     * @param string $label       What the order is for, in its customer name.
     * @param int    $quantity    The order line's quantity.
     * @param int    $combination The variant the line sells.
     *
     * @return array{order: int, line: int}
     */
    $makeOrder = static function (string $label, int $quantity, int $combination) use (
        $db, $p, $itemId, $quiet, $run, $mark, &$created
    ): array {
        // insertObject() takes its object by reference, so it needs a variable.
        $address = (object) [
            'id_user' => 0,
            'name'    => 'Document Identity ' . $label . ' ' . $run,
            'email'   => 'docidentity.' . strtolower($label) . '.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $created['userinfo'][] = (int) $address->id;

        $order = OrderCreator::create(draft: [
            'id_user'             => 0,
            'customer_name'       => (string) $address->name,
            'customer_email'      => (string) $address->email,
            'customer_is_guest'   => 1,
            'id_order_status'     => $quiet,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice'  => (int) $address->id,
            'source'              => 'backend',
            'created_by'          => 0,
            'actor_name'          => 'Document identity suite',
            // The placement claims nothing: this suite's subject is what a
            // DOCUMENT moves, and a placement claim on the same line would put a
            // second author on the ledger rows the arms below read.
            'deduct_stock'        => false,
            'lines'               => [[
                'id_item'             => $itemId,
                'id_combination'      => $combination,
                'quantity'            => $quantity,
                'name'                => 'Document identity fixture ' . $mark,
                'sku'                 => $mark,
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

    /** The frozen identity of one document's lines, in sort order, from the row itself. */
    $documentLines = static fn (int $documentId): array => array_map(
        static fn (object $row): array => [
            (string) $row->line_type,
            $row->id_order_item === null ? null : (int) $row->id_order_item,
            $row->id_item === null ? null : (int) $row->id_item,
            $row->id_combination === null ? null : (int) $row->id_combination,
            $row->movement_bound === null ? null : round((float) $row->movement_bound, 6),
            round((float) $row->quantity, 6),
        ],
        $observer->setQuery(
            'SELECT line_type, id_order_item, id_item, id_combination, movement_bound, quantity'
            . " FROM `{$p}alfa_document_items` WHERE id_document = " . $documentId . ' ORDER BY sort_order, id',
        )->loadObjectList() ?: [],
    );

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

    // ══ 2. [A] IDENTITY IS FROZEN AT ISSUE ═════════════════════════════════
    // The order line sells THREE; the document ships ONE. The two numbers are
    // deliberately different, because movement_bound is the ORDER LINE's
    // quantity and `quantity` is the document's own — a freeze that copied the
    // wrong one would be invisible if they matched.
    echo "[A] What a document line freezes at issue\n";

    $orderA = $makeOrder('Frozen', 3, $comboA);

    $check('fixture: the order and its line exist to document',
        [$orderA['order'] > 0, $orderA['line'] > 0], [true, true]);

    // THE FREEZE HAPPENS HERE, not in the issuer: buildSalesLines() is the one
    // place an order line becomes a document line, for the order screen and for
    // auto-issue alike. Asserting the draft and the persisted row separately is
    // what makes a red result readable — a builder that froze nothing and an
    // issuer that dropped it look identical from the row alone.
    $draftA = OrderItemLines::buildSalesLines(
        orderId:  $orderA['order'],
        docType:  DocumentHelper::TYPE_DELIVERY_NOTE,
        picks:    [$orderA['line'] => ['selected' => 1, 'quantity' => 1]],
        language: $language,
    );

    $check('[A-built] the builder drafted the picked line and froze the order line\'s unit and ordered quantity onto it', [
        \count($draftA),
        $draftA[0]['id_order_item'] ?? null,
        $draftA[0]['id_item'] ?? null,
        $draftA[0]['id_combination'] ?? null,
        $draftA[0]['movement_bound'] ?? null,
        $draftA[0]['quantity'] ?? null,
    ], [1, $orderA['line'], $itemId, $comboA, 3.0, 1.0]);

    $noteA = DocumentIssuer::issue([
        'doc_type'         => DocumentHelper::TYPE_DELIVERY_NOTE,
        'id_order'         => $orderA['order'],
        'id_series'        => $seriesIds[DocumentHelper::TYPE_DELIVERY_NOTE],
        'buyer_name'       => 'Document Identity Frozen ' . $run,
        'created_by'       => 0,
        'movement_purpose' => 'Document identity fixture',
        // A charge line and a free-text line on the SAME document as the built
        // one: the contrast is what [F] reads, and putting them on a
        // stock-moving document keeps that contrast from being vacuous. These
        // two are hand-built on purpose — no builder produces them, and a line
        // that states no identity is exactly the case NULL exists for.
        'lines'            => array_merge($draftA, [
            [
                'line_type' => DocumentHelper::LINE_SHIPPING,
                'name'      => 'Carriage',
                'quantity'  => 1,
            ],
            [
                'line_type' => DocumentHelper::LINE_ITEM,
                'name'      => 'Free-text line, no order anchor',
                'quantity'  => 1,
            ],
        ]),
    ], actor: $issuer);

    $documentA = (int) $noteA->id;
    $created['documents'][] = $documentA;

    $check('[A-issued] the delivery note issued, numbered and ISSUED',
        [$documentA > 0, (string) $noteA->number_formatted !== '', (int) $noteA->status],
        [true, true, DocumentHelper::STATUS_ISSUED]);

    $linesA = $documentLines($documentA);

    $check('[A-frozen] the item line froze the order line\'s unit and the ORDER quantity as its movement bound',
        $linesA[0] ?? null,
        [DocumentHelper::LINE_ITEM, $orderA['line'], $itemId, $comboA, 3.0, 1.0]);

    // THE FREEZE, PROVEN BY MOVING WHAT IT WAS READ FROM. The order line is
    // re-configured after the issue; the document line must not follow it.
    $db->setQuery(
        "UPDATE `{$p}alfa_order_items` SET quantity = 7, id_combination = " . $comboB
        . ' WHERE id = ' . $orderA['line'],
    )->execute();

    $check('[A-stays] the frozen line does not follow the order line that was edited after it',
        $documentLines($documentA)[0] ?? null,
        [DocumentHelper::LINE_ITEM, $orderA['line'], $itemId, $comboA, 3.0, 1.0]);

    // ── [F] NULL MEANS NO INVENTORY IDENTITY AND NO MOVEMENT AUTHORITY ─────
    $check('[F-charge] a charge line carries no identity and no movement bound',
        $linesA[1] ?? null,
        [DocumentHelper::LINE_SHIPPING, null, null, null, null, 1.0]);

    $check('[F-freetext] a free-text line with no order anchor carries none either',
        $linesA[2] ?? null,
        [DocumentHelper::LINE_ITEM, null, null, null, null, 1.0]);

    // ══ 3. [B] THE DEFERRED OUTBOX — the reason this item exists ═══════════
    // The obligation is the document's, and it outlives the request that issued
    // it. What is reproduced here is a drain that happens LATER: a worker that
    // died mid-claim, a movement that failed and is retried, a merchant
    // finishing it with Apply outstanding stock movements on the Background
    // screen. In every one of those the order line can have moved in between.
    echo "\n[B] A deferred obligation moves what the document froze\n";

    $orderB = $makeOrder('Deferred', 2, $comboA);

    // applyStockEffect: false issues the document WITHOUT enqueuing or draining,
    // and the obligation is then written by hand — the same call DocumentIssuer
    // makes inside its own transaction (DocumentIssuer::issue(), the
    // InventoryEffectOutbox::enqueue() beside the commit). Nothing about the
    // effect is simulated: it is applied below by drain() → StockBridge, exactly
    // as a worker applies it. Only the REASON the obligation is still
    // outstanding is staged, and that is not what is under test.
    $noteB = DocumentIssuer::issue(
        draft: [
            'doc_type'         => DocumentHelper::TYPE_DELIVERY_NOTE,
            'id_order'         => $orderB['order'],
            'id_series'        => $seriesIds[DocumentHelper::TYPE_DELIVERY_NOTE],
            'buyer_name'       => 'Document Identity Deferred ' . $run,
            'created_by'       => 0,
            'movement_purpose' => 'Document identity fixture',
            'lines'            => OrderItemLines::buildSalesLines(
                orderId:  $orderB['order'],
                docType:  DocumentHelper::TYPE_DELIVERY_NOTE,
                picks:    [$orderB['line'] => ['selected' => 1, 'quantity' => 2]],
                language: $language,
            ),
        ],
        applyStockEffect: false,
        actor:            $issuer,
    );

    $documentB = (int) $noteB->id;
    $created['documents'][] = $documentB;

    $check('[B-frozen] the deferred document froze variant A and the order quantity',
        $documentLines($documentB)[0] ?? null,
        [DocumentHelper::LINE_ITEM, $orderB['line'], $itemId, $comboA, 2.0, 2.0]);

    $check('[B-pending] nothing has moved yet: no obligation was drained and no ledger row exists',
        $ledger('document', $documentB), []);

    InventoryEffectOutbox::enqueue(
        sourceType: 'document',
        sourceId:   $documentB,
        orderId:    $orderB['order'],
        payload:    DocumentHelper::TYPE_DELIVERY_NOTE,
    );

    $obligation = $observer->setQuery(
        "SELECT status, order_id, payload FROM `{$p}alfa_inventory_effect_outbox`"
        . " WHERE source_type = 'document' AND source_id = " . $documentB,
    )->loadObject();

    $check('[B-enqueued] the obligation is outstanding, and is the one the issuer would have written', [
        $obligation === null ? null : (string) $obligation->status,
        $obligation === null ? null : (int) $obligation->order_id,
        $obligation === null ? null : (string) $obligation->payload,
    ], [InventoryEffectOutbox::STATUS_PENDING, $orderB['order'], DocumentHelper::TYPE_DELIVERY_NOTE]);

    // THE ORDER LINE MOVES TO THE OTHER VARIANT. A supported admin action, and
    // the whole point: a shipped parcel cannot be re-pointed by it.
    $db->setQuery(
        "UPDATE `{$p}alfa_order_items` SET id_combination = " . $comboB . ' WHERE id = ' . $orderB['line'],
    )->execute();
    InventoryBridge::recordPlacement(orderId: $orderB['order'], lineIds: [$orderB['line']]);

    $check('[B-diverged] the live order line now sells B while the document still says A', [
        (int) $observer->setQuery(
            "SELECT id_combination FROM `{$p}alfa_order_items` WHERE id = " . $orderB['line'],
        )->loadResult(),
        $documentLines($documentB)[0][3] ?? null,
    ], [$comboB, $comboA]);

    $drained = InventoryEffectOutbox::drain(
        limit:          1,
        onlySourceId:   $documentB,
        onlySourceType: 'document',
    );

    // NON-VACUITY FIRST. "No movement landed on B" is true of a drain that did
    // nothing at all, so the drain is proven to have run before the ledger is
    // read for which unit it touched.
    $check('[B-drained] the obligation was claimed and applied, with no failure', [
        (int) ($drained['claimed'] ?? -1), (int) ($drained['applied'] ?? -1), (int) ($drained['failed'] ?? -1),
        (string) ($drained['errors'][$documentB] ?? ''),
    ], [1, 1, 0, '']);

    $check('[B-moved-frozen] the movement applied to the variant the document froze, not the one the order now names',
        $ledger('document', $documentB),
        [['deduct', -2.0, $itemId, $comboA, $orderB['line']]]);

    // ══ 4. [C] AN ORDINARY QUANTITY EDIT ═══════════════════════════════════
    // THE BOUNDARY, NOT THE RULE. Item 2 owns the rule that an ordinary
    // quantity or variant edit must not absorb or reinterpret an issued
    // document's movements. What is recorded here is where that boundary sits
    // TODAY, so item 2 has a fail-first anchor and a measured starting point.
    //
    // Today, InventoryService::sourceLineState() matches ledger rows by the
    // ORDER LINE as well as by the source, so a delivery note's deduction on
    // that line reads to InventoryBridge::syncOrderLines() as the order's own
    // claim — and an edit that lowers the quantity hands the difference back.
    // That arm is deliberately NOT severed here: it is also what lets
    // InventoryBridge::restoreOrder() see a document's deduction and return the
    // goods when an order is cancelled.
    echo "\n[C] Where an ordinary quantity edit stands today\n";

    $orderC = $makeOrder('Edited', 2, $comboA);

    $noteC = DocumentIssuer::issue([
        'doc_type'         => DocumentHelper::TYPE_DELIVERY_NOTE,
        'id_order'         => $orderC['order'],
        'id_series'        => $seriesIds[DocumentHelper::TYPE_DELIVERY_NOTE],
        'buyer_name'       => 'Document Identity Edited ' . $run,
        'created_by'       => 0,
        'movement_purpose' => 'Document identity fixture',
        'lines'            => OrderItemLines::buildSalesLines(
            orderId:  $orderC['order'],
            docType:  DocumentHelper::TYPE_DELIVERY_NOTE,
            picks:    [$orderC['line'] => ['selected' => 1, 'quantity' => 2]],
            language: $language,
        ),
    ], actor: $issuer);

    $documentC = (int) $noteC->id;
    $created['documents'][] = $documentC;

    $ledgerBefore = $ledger('document', $documentC);

    $check('[C-shipped] the note shipped both units before anything is edited',
        $ledgerBefore, [['deduct', -2.0, $itemId, $comboA, $orderC['line']]]);

    $watermark = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_inventory_movements`")->loadResult();

    // The edit, through the ONE entry every line edit reaches: syncOrderLines()
    // is what the order save, the line delete and the full-set write all call.
    $db->setQuery("UPDATE `{$p}alfa_order_items` SET quantity = 1 WHERE id = " . $orderC['line'])->execute();
    InventoryBridge::syncOrderLines($orderC['order']);

    /** Everything the edit wrote, scoped to this suite's own product. */
    $written = array_map(
        static fn (object $row): array => [
            (string) $row->source_type, (int) $row->source_id, (string) $row->movement_type,
            round((float) $row->qty_change, 6), (int) $row->item_id, (int) $row->combination_id,
            (int) $row->source_line_id,
        ],
        $observer->setQuery(
            'SELECT source_type, source_id, movement_type, qty_change, item_id, combination_id, source_line_id'
            . " FROM `{$p}alfa_inventory_movements` WHERE id > " . $watermark . ' AND item_id = ' . $itemId
            . ' ORDER BY id',
        )->loadObjectList() ?: [],
    );

    // On the record on every run, red or green: this is the measurement item 2
    // moves, and a reader should not have to make a check fail to see it.
    echo '  note [C] the edit wrote ', \count($written), ' movement(s): ', var_export($written, true), "\n";

    // THE INVARIANT, true today and after item 2: the issued document's own
    // ledger rows are a frozen fiscal record. An order edit may not rewrite,
    // extend or reverse them under the document's identity.
    $check('[C-immutable] the edit left the document\'s own ledger rows exactly as they were',
        $ledger('document', $documentC), $ledgerBefore);

    $check('[C-order-anchored] everything the edit wrote is anchored on the ORDER, never on a document',
        array_values(array_unique(array_column($written, 0))), $written === [] ? [] : ['order']);

    // THE CONTRACT, LANDED BY ITEM 2 ON 2026-09-22.
    //
    // The order holds no claim of its own — the placement claimed nothing — so
    // every unit the line reads as having out is the delivery note's. Before
    // item 2, lowering the line from 2 to 1 looked to the convergence like an
    // over-claim of one, and one unit went back on the shelf under the ORDER's
    // identity: a parcel that had left the building, un-shipped by an edit
    // nobody thought of as a stock movement. This arm measured exactly that,
    // and its literal was `[['order', …, 'restore', 1.0, …]]`.
    //
    // It is now EMPTY, and the arm is kept rather than deleted because "the
    // edit moves nothing" is the contract, not an absence of one. What changed
    // is the READ: InventoryBridge::syncOrderLines() states
    // ReconciliationIntent::OrderEdit, so sourceLineState() no longer counts a
    // movement another source wrote against the same line. The write side
    // already agreed — commitReservation()'s 'target' branch converges on the
    // order's own net.
    $check('[C-boundary] an ordinary quantity edit moves no stock, whatever documents moved before it',
        $written, []);

    // ══ 5. [F] THE EFFECT IS THE DOCUMENT'S, NEVER THE LINE'S ══════════════
    // Decision 2: the generic inventory effect lives on the type registry and
    // is resolved PER DOCUMENT — there is no per-line effect column and none is
    // added. So an invoice's item line freezes its identity exactly as a
    // delivery note's does, and it is the document's stock_effect of 'none'
    // that consumes it not at all. This pair is what keeps a future reader from
    // "fixing" the freeze into a per-line effect flag.
    echo "\n[F] A stock_effect: none document freezes the same facts and consumes none of them\n";

    $orderF = $makeOrder('Fiscal', 2, $comboA);
    $shelfBeforeF = $shelf($comboA);

    $invoiceF = DocumentIssuer::issue([
        'doc_type'   => DocumentHelper::TYPE_INVOICE,
        'id_order'   => $orderF['order'],
        'id_series'  => $seriesIds[DocumentHelper::TYPE_INVOICE],
        'buyer_name' => 'Document Identity Fiscal ' . $run,
        'created_by' => 0,
        'lines'      => OrderItemLines::buildSalesLines(
            orderId:  $orderF['order'],
            docType:  DocumentHelper::TYPE_INVOICE,
            picks:    [$orderF['line'] => ['selected' => 1, 'quantity' => 2]],
            language: $language,
        ),
    ], actor: $issuer);

    $documentF = (int) $invoiceF->id;
    $created['documents'][] = $documentF;

    $check('[F-none-frozen] a fiscal line freezes the same identity a moving line does',
        $documentLines($documentF)[0] ?? null,
        [DocumentHelper::LINE_ITEM, $orderF['line'], $itemId, $comboA, 2.0, 2.0]);

    $check('[F-none-ledger] …and the DOCUMENT\'s effect, not the line, is what moves nothing at all',
        [$ledger('document', $documentF), $shelf($comboA) === $shelfBeforeF], [[], true]);

    // ══ 6. [D] + [E] ON THE ROWS THIS SUITE ISSUED ═════════════════════════
    echo "\n[D][E] What the ordinary issue path writes into the lifecycle columns\n";

    $issued = $observer->setQuery(
        "SELECT id, status, id_replaces FROM `{$p}alfa_documents` WHERE id IN ("
        . implode(',', array_map('intval', $created['documents'])) . ') ORDER BY id',
    )->loadObjectList() ?: [];

    $check('[D-issued] every document the ordinary path produced carries ISSUED explicitly', [
        \count($issued),
        array_values(array_unique(array_map(static fn (object $row): int => (int) $row->status, $issued))),
    ], [4, [DocumentHelper::STATUS_ISSUED]]);

    // N5: no replacement provenance is invented unless the replacement workflow
    // was explicitly selected. Nothing here selected it.
    $check('[E-null] …and none of them claims to replace anything',
        array_values(array_unique(array_map(
            static fn (object $row): ?int => $row->id_replaces === null ? null : (int) $row->id_replaces,
            $issued,
        ))), [null]);

    // The derivation itself, on the index asserted above: the inverse of
    // id_replaces is a key lookup, and it answers "nothing" rather than failing.
    $check('[E-derivation] replaced_by derives from the column and answers empty for an unreplaced document',
        $observer->setQuery(
            "SELECT id FROM `{$p}alfa_documents` WHERE id_replaces = " . $documentA,
        )->loadColumn() ?: [], []);

    // ══ 7. [G] A CREDIT TAKES ITS IDENTITY ONLY FROM THE DOCUMENT IT CORRECTS ══
    // w14-credit-current-order-fallback A and w13-q7 verification 12: no credit
    // falls back to the order line's identity. INV-G's own item row is set to
    // the shape of a line frozen before identity existed (all three NULL); its
    // twin INV-G2 keeps the identity it froze. The credit draft is hand-built
    // but states NO identity, so what the committed line carries is what the
    // issuer resolved for it. Issued without a stock effect: this section is
    // about what is frozen, not what moves.
    echo "\n[G] A credit takes its inventory identity only from the document it corrects\n";

    $invoiceFor = static function (array $order) use ($seriesIds, $language, $run, &$created, $issuer): int {
        $invoice = DocumentIssuer::issue([
            'doc_type'   => DocumentHelper::TYPE_INVOICE,
            'id_order'   => $order['order'],
            'id_series'  => $seriesIds[DocumentHelper::TYPE_INVOICE],
            'buyer_name' => 'Document Identity Credit ' . $run,
            'created_by' => 0,
            'lines'      => OrderItemLines::buildSalesLines(
                orderId:  $order['order'],
                docType:  DocumentHelper::TYPE_INVOICE,
                picks:    [$order['line'] => ['selected' => 1, 'quantity' => 2]],
                language: $language,
            ),
        ], actor: $issuer);
        $created['documents'][] = (int) $invoice->id;

        return (int) $invoice->id;
    };

    $creditOf = static function (array $order, int $invoiceId) use ($observer, $p, $seriesIds, &$created, $issuer): array {
        $row = $observer->setQuery(
            'SELECT name, sku, unit_price_tax_excl, unit_price_tax_incl, tax_rate'
            . " FROM `{$p}alfa_document_items` WHERE id_document = {$invoiceId} AND line_type = 'item'",
        )->loadObject();

        $credit = DocumentIssuer::issue(draft: [
            'doc_type'    => DocumentHelper::TYPE_CREDIT_INVOICE,
            'id_order'    => $order['order'],
            'id_series'   => $seriesIds[DocumentHelper::TYPE_CREDIT_INVOICE],
            'id_corrects' => $invoiceId,
            'created_by'  => 0,
            'lines'       => [[
                'line_type'           => DocumentHelper::LINE_ITEM,
                'id_order_item'       => $order['line'],
                'name'                => (string) $row->name,
                'sku'                 => (string) $row->sku,
                'quantity'            => 1,
                'unit_price_tax_excl' => (float) $row->unit_price_tax_excl,
                'unit_price_tax_incl' => (float) $row->unit_price_tax_incl,
                // Stated 2026-10-08 (FROZEN-STACK): a document line states its
                // own totals (one unit); the issuer refuses one that states none.
                'total_tax_excl'      => (float) $row->unit_price_tax_excl,
                'total_tax_incl'      => (float) $row->unit_price_tax_incl,
                'tax_rate'            => (float) $row->tax_rate,
            ]],
        ] + DocumentIssuer::frozenBuyer(DocumentHelper::getById($invoiceId)), applyStockEffect: false, actor: $issuer);
        $created['documents'][] = (int) $credit->id;

        $line = array_values(array_filter(
            $observer->setQuery(
                'SELECT line_type, id_item, id_combination, movement_bound'
                . " FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $credit->id,
            )->loadObjectList() ?: [],
            static fn (object $l): bool => (string) $l->line_type === DocumentHelper::LINE_ITEM,
        ))[0] ?? null;

        return $line === null ? [] : [
            $line->id_item === null ? null : (int) $line->id_item,
            $line->id_combination === null ? null : (int) $line->id_combination,
            $line->movement_bound === null ? null : round((float) $line->movement_bound, 6),
        ];
    };

    $orderG = $makeOrder('CreditNull', 2, $comboA);
    $invoiceG = $invoiceFor($orderG);
    $db->setQuery(
        "UPDATE `{$p}alfa_document_items` SET id_item = NULL, id_combination = NULL, movement_bound = NULL"
        . " WHERE id_document = {$invoiceG} AND line_type = 'item'",
    )->execute();

    $orderG2 = $makeOrder('CreditFrozen', 2, $comboA);
    $invoiceG2 = $invoiceFor($orderG2);

    $check('[G-null] a credit of a line its invoice froze without identity carries none',
        $creditOf($orderG, $invoiceG), [null, null, null]);

    $check('[G-control] a credit of a line its invoice froze carries that frozen identity',
        $creditOf($orderG2, $invoiceG2), [$itemId, $comboA, 2.0]);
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

echo "\ndocument identity: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * A document-type alias is one width everywhere it is persisted.
 *
 * THE DEFECT. `#__alfa_document_types.alias` is varchar(60) and the registry
 * puts no length rule on what a package may register, but the two columns that
 * FREEZE that alias downstream — `#__alfa_document_series.doc_type` and
 * `#__alfa_documents.doc_type` — were varchar(20). So a package could register
 * a perfectly legal 30-character alias, see it stored in full, and only find
 * out at the first series save or the first issuance, as a raw driver error
 * naming no package at all ("Data too long for column 'doc_type'"). The alias
 * is a published identity contract, so every column that persists it must be
 * able to hold the whole canonical value.
 *
 * WHAT THIS PINS, on two artefacts that can drift apart independently:
 *
 *   Oracle A — the committed installer text, which is what a FRESH install
 *   produces. Read through SourceFile so a missing file is red, never silence.
 *   Oracle B — the live schema, read from information_schema on a connection
 *   of its own, never from the component's own constant. Width, collation and
 *   comment: a MODIFY COLUMN re-run without its COMMENT clause drops the
 *   comment, and a restated collation that differs from the table default
 *   quietly changes what `uq_series` considers unique.
 *
 * Plus the behaviour: a 20-, a 30- and a 60-character alias registered,
 * carried through a numbering series and an issued document, and read back
 * byte-for-byte from the rows themselves; a 61-character alias refused BY THE
 * REGISTRY, with the package-naming exception, before anything is persisted.
 *
 * The parity and the absolute widths are separate checks on purpose: parity
 * alone stays green through a coordinated mistake in either direction, and an
 * absolute width alone cannot see the tree and the database drifting apart.
 *
 * NOTHING HERE TOUCHES THE SHOP. The document type, the series, the order,
 * the product the order names and the document are all this suite's own, the
 * order lands in a status that notifies nobody and issues nothing by itself, and
 * every row is removed on every exit path, including a fatal, through
 * register_shutdown_function. The product is a copy of a shop product made by
 * the harness (OwnProduct) that manages no stock; the shop's product is only
 * read.
 *
 * [V4-issue] drives DocumentIssuer::issue() directly, the one service the
 * order screen and auto-issue both call. issue() asks the one who issues for
 * the Sales Documents: Create permission, so the suite issues as the Super User
 * it saves the series as.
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
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentRenderer;
use Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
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

$app->loadIdentity(new User(0));

// JPATH_COMPONENT is the SITE path, so the admin series form is not on the
// form path unless it is put there.
Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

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

echo "A document-type alias is one width everywhere it is persisted\n", str_repeat('=', 74), "\n\n";

// ── the fixture aliases ─────────────────────────────────────────────────────
// LITERALS, NEVER DERIVED FROM THE SCHEMA. Deriving them from the alias column
// would make the suite follow that column wherever it goes: widen it to 80 and
// the suite would build an 80-character alias, the guard would correctly refuse
// it, and the checks that exist to isolate the width would all go red for a
// reason that has nothing to do with them. These come from the owner's contract.
//
// $alias61 is NOT $alias60 plus a character, and that is load-bearing. With a
// shared prefix, a clamp to 60 produces exactly $alias60 — already registered to
// the same provider — so register() would take the UPDATE branch, write no new
// row, and [V5-nothing-persisted] would pass while a clamp was in place. A
// distinct prefix makes a clamp insert a visible row.
$run     = bin2hex(random_bytes(4));
$alias20 = 'pack20.abcdefghijklm';
$alias30 = 'alfawidth30.' . str_repeat('a', 18);
$alias60 = 'alfawidth.' . str_repeat('a', 50);
$alias61 = 'alfawidth61.' . str_repeat('b', 49);

// A provider element nothing else can own, so every provider-scoped sweep below
// is this suite's rows and only this suite's rows.
$provider = 'alfa-tests.aliaswidth';

$check('fixture: the alias literals are the lengths the contract names',
    [\strlen($alias20), \strlen($alias30), \strlen($alias60), \strlen($alias61)], [20, 30, 60, 61]);

// ── the census, taken before a single fixture row exists ─────────────────────
// Every table this suite can write, including the three the gate's own census
// cannot see (alfa_inventory_effect_outbox and every document table), so
// "cleanup proven" is proven here rather than assumed.
$touched = [
    'alfa_document_types', 'alfa_document_series', 'alfa_documents',
    'alfa_document_items', 'alfa_document_taxes',
    'alfa_orders', 'alfa_order_items', 'alfa_order_activity_log', 'alfa_user_info',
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
// Registration, the admin series save and issuance all COMMIT, so there is no
// transaction to roll back: the rows have to be removed by id. Registered as a
// shutdown function so a fatal anywhere below still cleans up, and called
// explicitly at the end so the closing census sees a clean table.
$created = ['types' => [], 'series' => [], 'documents' => [], 'orders' => [], 'userinfo' => []];
$seriesCodes = ['AW' . strtoupper($run), 'AC' . strtoupper($run)];
$torn = false;

$teardown = static function () use (&$db, &$p, &$created, &$provider, &$seriesCodes, &$torn, $since): void {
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

    $sweep(static function () use ($db, $p, &$created): void {
        foreach ($created['orders'] as $orderId) {
            foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order = " . (int) $orderId)->loadColumn() ?: [] as $docId) {
                $created['documents'][] = (int) $docId;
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
        });
    }

    foreach ($created['orders'] as $orderId) {
        $sweep(static function () use ($db, $p, $orderId): void {
            $orderId = (int) $orderId;
            $db->setQuery("DELETE FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $orderId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId)->execute();
            // Belt and braces: the draft asks for no stock claim and the fixture type
            // owes no stock effect, so neither of these should ever hold a row. A leak
            // in the first fails the whole gate run; a leak in the second is invisible
            // to it, which is the better reason to sweep it here.
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = " . $orderId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . $orderId)->execute();
            // Order-scoped key grammars only — this suite's notices and nobody else's.
            $db->setQuery(
                "DELETE FROM `{$p}alfa_notifications` WHERE "
                . $db->quoteName('dedup_key') . ' LIKE ' . $db->quote('documents.autoissue.' . $orderId . '.%')
                . ' OR ' . $db->quoteName('dedup_key') . ' = ' . $db->quote('orders.activitylog.' . $orderId)
                . ' OR ' . $db->quoteName('dedup_key') . ' = ' . $db->quote('order:' . $orderId),
            )->execute();
            // The work the order's changes owed after their commit goes with the order.
            $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . $orderId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . $orderId)->execute();
        });
    }

    // The run's product, once the order that named it is gone.
    $sweep(static function () use ($db): void {
        $left = OwnProduct::cleanup(db: $db);

        if ($left !== []) {
            throw new RuntimeException('the run\'s product left rows behind: ' . json_encode($left));
        }
    });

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
    // series — this covers a crash between the save and the id being captured.
    $sweep(static function () use ($db, $p, $seriesCodes): void {
        $db->setQuery(
            "DELETE FROM `{$p}alfa_document_series` WHERE code IN ("
            . implode(',', array_map(static fn (string $code): string => $db->quote($code), $seriesCodes)) . ')',
        )->execute();
    });

    foreach ($created['types'] as $typeId) {
        $sweep(static function () use ($db, $p, $typeId): void {
            $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE id = " . (int) $typeId)->execute();
        });
    }

    // Provider-scoped, not id-scoped, and deliberately so: a registry that
    // CLAMPED an over-long alias instead of refusing it inserts a row this suite
    // never saw the id of. Sweeping by the provider element this suite invented
    // removes it without ever being able to reach a row anybody else owns.
    $sweep(static function () use ($db, $p, $provider): void {
        $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE provider = " . $db->quote($provider))->execute();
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
    // ══ 1. REGISTRATION — FIRST, BEFORE ANY DocumentHelper CALL ════════════
    // DocumentHelper::typeRows() is a request-static cache with no reset, and
    // DocumentIssuer::issue() validates against it. A fixture type registered
    // after anything has warmed that cache is invisible for the rest of the
    // process, and [V4-issue] would fail for the wrong reason. So the registry
    // writes happen before the first read of any helper.
    $registry = new DocumentTypeRegistry();

    /** The shape of the shipped demopack provider type: fiscal, but in no pool. */
    $definition = static fn (string $alias): array => [
        'alias'         => $alias,
        'family'        => DocumentHelper::FAMILY_SALES,
        'quantity_pool' => DocumentHelper::POOL_NONE,
        'shows_prices'  => 1,
        'movement_mode' => 'none',
        'stock_effect'  => DocumentHelper::STOCK_EFFECT_NONE,
    ];

    // A REFUSED REGISTRATION IS A RESULT, NOT A CRASH. Letting it propagate would
    // abandon the run and report one generic failure where the contract wants a
    // named one — and a limit set too low would look like a broken suite.
    $registerError = [];

    foreach ([$alias20, $alias30, $alias60] as $alias) {
        try {
            $row = $registry->register(
                definition:      $definition($alias),
                provider:        $provider,
                providerVersion: '1.0.0',
            );
            $created['types'][] = (int) $row->id;
        } catch (\Throwable $e) {
            $registerError[$alias] = $e->getMessage();
        }
    }

    /** What the alias column actually holds, read back on the other connection. */
    $storedAlias = static fn (string $alias): ?string => $observer->setQuery(
        $observer->getQuery(true)
            ->select($observer->quoteName('alias'))
            ->from($observer->quoteName('#__alfa_document_types'))
            ->where($observer->quoteName('alias') . ' = ' . $observer->quote($alias)),
    )->loadResult();

    /** Byte-for-byte, as a pair a failure can be read off: [identical, length]. */
    $byteFor = static fn (?string $got, string $want): array => [
        $got === null ? null : strcmp($got, $want) === 0,
        $got === null ? null : \strlen($got),
    ];

    // ── 2. ORACLE A — the committed installer, which is what a fresh install
    //      produces. Nothing in the gate could see this file before.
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
     * The declared varchar width of one column. Throws rather than answering
     * zero: a pin that silently reads nothing passes for ever while guarding
     * nothing.
     */
    $declaredWidth = static function (string $table, string $column) use ($block): int {
        if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+varchar\((\d+)\)/mi', $block($table), $m)) {
            throw new RuntimeException('install.mysql.utf8.sql declares no varchar ' . $table . '.' . $column);
        }

        return (int) $m[1];
    };

    /** The whole declaration line of one column, comment included. */
    $declaredLine = static function (string $table, string $column) use ($block): string {
        if (!preg_match('/^\s*`' . preg_quote($column, '/') . '`\s+.*$/mi', $block($table), $m)) {
            throw new RuntimeException('install.mysql.utf8.sql declares no ' . $table . '.' . $column);
        }

        return $m[0];
    };

    $fileTypes  = $declaredWidth('#__alfa_document_types', 'alias');
    $fileSeries = $declaredWidth('#__alfa_document_series', 'doc_type');
    $fileDocs   = $declaredWidth('#__alfa_documents', 'doc_type');

    $check('[V-SQL-1] install.mysql.utf8.sql declares document_types.alias at the canonical 60', $fileTypes, 60);
    $check('[V-SQL-2] install.mysql.utf8.sql declares document_series.doc_type at the canonical 60', $fileSeries, 60);
    $check('[V-SQL-3] install.mysql.utf8.sql declares documents.doc_type at the canonical 60', $fileDocs, 60);

    $seriesLine = $declaredLine('#__alfa_document_series', 'doc_type');

    $check('[V-SQL-COMMENT] the series doc_type comment names the registry alias, not the old slug list', [
        str_contains($seriesLine, 'invoice | retail_receipt'),
        str_contains($seriesLine, '#__alfa_document_types.alias'),
    ], [false, true]);

    // ── 3. ORACLE B — the live schema, from information_schema, on the other
    //      connection. Never the component's own constant.
    $wanted = [
        [$p . 'alfa_document_types', 'alias'],
        [$p . 'alfa_document_types', 'default_layout'],
        [$p . 'alfa_document_series', 'doc_type'],
        [$p . 'alfa_documents', 'doc_type'],
        [$p . 'alfa_inventory_effect_outbox', 'payload'],
        [$p . 'alfa_notifications', 'dedup_key'],
        [$p . 'alfa_orders_statuses', 'issues_doc_rules'],
    ];

    $pairs = implode(' OR ', array_map(
        static fn (array $pair): string => '(TABLE_NAME = ' . $observer->quote($pair[0])
            . ' AND COLUMN_NAME = ' . $observer->quote($pair[1]) . ')',
        $wanted,
    ));

    $columns = [];

    foreach ($observer->setQuery(
        'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, COLLATION_NAME, COLUMN_COMMENT'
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

    // THE CANONICAL WIDTH IS WHAT THE DATABASE SAYS THE ALIAS COLUMN IS, and it
    // is used for exactly three things: the two downstream equalities and the
    // owner's literal below. It is never used to build a fixture alias.
    $canonical   = (int) $live($p . 'alfa_document_types', 'alias')->CHARACTER_MAXIMUM_LENGTH;
    $liveSeries  = (int) $live($p . 'alfa_document_series', 'doc_type')->CHARACTER_MAXIMUM_LENGTH;
    $liveDocs    = (int) $live($p . 'alfa_documents', 'doc_type')->CHARACTER_MAXIMUM_LENGTH;

    $check('[V-SCHEMA-3] the registry alias column is the owner\'s 60', $canonical, 60);
    $check('[V-SCHEMA-1] series.doc_type is as wide as the registry alias', $liveSeries, $canonical);
    $check('[V-SCHEMA-2] documents.doc_type is as wide as the registry alias', $liveDocs, $canonical);

    $check('[V-SCHEMA-COMMENT] the demo\'s series doc_type comment is not the stale slug list', [
        str_contains((string) $live($p . 'alfa_document_series', 'doc_type')->COLUMN_COMMENT, 'invoice | retail_receipt'),
        str_contains((string) $live($p . 'alfa_document_series', 'doc_type')->COLUMN_COMMENT, '#__alfa_document_types.alias'),
    ], [false, true]);

    // doc_type is a member of uq_series, so its collation is what "unique" means.
    // A MODIFY COLUMN that restates a collation the table does not use changes
    // that silently, which is why this is asserted and not assumed.
    $check('[V-SCHEMA-COLLATION] all three alias columns collate utf8mb4_unicode_ci', [
        (string) $live($p . 'alfa_document_types', 'alias')->COLLATION_NAME,
        (string) $live($p . 'alfa_document_series', 'doc_type')->COLLATION_NAME,
        (string) $live($p . 'alfa_documents', 'doc_type')->COLLATION_NAME,
    ], ['utf8mb4_unicode_ci', 'utf8mb4_unicode_ci', 'utf8mb4_unicode_ci']);

    // PARITY IS ITS OWN CHECK. The absolute widths above cannot see the tree and
    // the database drifting apart, and parity alone stays green through a
    // coordinated mistake in either direction.
    $check('[V-PARITY-1] the installer and the demo agree on document_types.alias', $fileTypes, $canonical);
    $check('[V-PARITY-2] the installer and the demo agree on document_series.doc_type', $fileSeries, $liveSeries);
    $check('[V-PARITY-3] the installer and the demo agree on documents.doc_type', $fileDocs, $liveDocs);

    // THE CORRECTED COMMENT IS AN ARTEFACT THAT CAN DRIFT TOO, and the two checks
    // above it each look at one side only. A hand-run ALTER through a connection
    // that is not utf8mb4 mangles the em dash, and a reworded COMMENT clause says
    // something else entirely — both satisfy [V-SQL-COMMENT] and
    // [V-SCHEMA-COMMENT] while leaving the demo carrying a comment no fresh
    // install would ever produce. This is the one column whose comment the owner
    // asked to be corrected, so the two texts are compared byte for byte.
    // SQL escapes a quote by doubling it; the stored comment holds one.
    $fileComment = preg_match("/COMMENT '((?:[^']|'')*)'/", $seriesLine, $m)
        ? str_replace("''", "'", $m[1])
        : null;
    $liveComment = (string) $live($p . 'alfa_document_series', 'doc_type')->COLUMN_COMMENT;

    // The first element is why an installer line with no COMMENT clause at all
    // cannot read as a match against an empty COLUMN_COMMENT.
    $check('[V-PARITY-COMMENT] the installer and the demo carry the same series doc_type comment',
        [$fileComment !== null, $liveComment], [true, (string) $fileComment]);

    // ── 4. R8 — every other column that carries an alias, none narrower ──────
    $check('[R8-outbox] the stock-effect outbox payload holds a whole alias',
        (int) $live($p . 'alfa_inventory_effect_outbox', 'payload')->CHARACTER_MAXIMUM_LENGTH >= $canonical, true);

    // documents.autoissue.<orderId up to 11 digits>.noseries.<alias> — the longest
    // of the three auto-issue key grammars.
    $longestKey = \strlen('documents.autoissue.') + 11 + \strlen('.noseries.') + $canonical;

    $check('[R8-dedupkey] the notification dedup key holds the longest auto-issue key',
        (int) $live($p . 'alfa_notifications', 'dedup_key')->CHARACTER_MAXIMUM_LENGTH >= $longestKey, true);

    $check('[R8-rules] the auto-issue rule column, which may name a sales-type alias, is a text type',
        \in_array(strtolower((string) $live($p . 'alfa_orders_statuses', 'issues_doc_rules')->DATA_TYPE),
            ['tinytext', 'text', 'mediumtext', 'longtext'], true), true);

    // ── 5. THE REGISTRY ACCEPTS WHAT THE CONTRACT ALLOWS ────────────────────
    $coreAliases = [
        DocumentHelper::TYPE_INVOICE, DocumentHelper::TYPE_RETAIL_RECEIPT,
        DocumentHelper::TYPE_CREDIT_INVOICE, DocumentHelper::TYPE_CREDIT_RECEIPT,
        DocumentHelper::TYPE_DELIVERY_NOTE,
    ];

    $coreRoundTrip = [];

    foreach ($coreAliases as $alias) {
        $coreRoundTrip[$alias] = [
            DocumentHelper::typeRow($alias) !== null,
            $byteFor($storedAlias($alias), $alias),
        ];
    }

    $check('[V1-core] every core type resolves and round-trips byte-identically',
        $coreRoundTrip,
        array_combine($coreAliases, array_map(
            static fn (string $alias): array => [true, [true, \strlen($alias)]],
            $coreAliases,
        )));

    $check('[V2-exactly-20] a namespaced add-on alias of exactly 20 characters is stored in full',
        [$registerError[$alias20] ?? '', $byteFor($storedAlias($alias20), $alias20)], ['', [true, 20]]);

    // THE ASYMMETRY THAT IS THE DEFECT, IN ONE CHECK PAIR. This one passes even
    // before the fix — register() only ever writes the 60-wide alias column. It
    // is [V4-series] below, the first column that FREEZES the alias, that goes
    // red on a 20-wide downstream column.
    $check('[V3-over-20] a valid alias longer than 20 characters is stored in full',
        [$registerError[$alias30] ?? '', $byteFor($storedAlias($alias30), $alias30)], ['', [true, 30]]);

    $check('[V4-register] a 60-character alias is accepted and stored byte-identically',
        [$registerError[$alias60] ?? '', $byteFor($storedAlias($alias60), $alias60)], ['', [true, 60]]);

    // The fluent surface delegates to the same validator, so this proves the
    // delegation rather than a second rule.
    $builderError = '';

    try {
        $registry->type($alias60)
            ->family(DocumentHelper::FAMILY_SALES)
            ->pool(DocumentHelper::POOL_NONE)
            ->stockEffect(DocumentHelper::STOCK_EFFECT_NONE)
            ->register(provider: $provider, providerVersion: '1.0.0');
    } catch (\Throwable $e) {
        $builderError = $e->getMessage();
    }

    $check('[V4-builder] …and through the fluent surface too', [$builderError, $byteFor($storedAlias($alias60), $alias60)],
        ['', [true, 60]]);

    // ── 6. THE REGISTRY REFUSES 61, BEFORE ANYTHING IS PERSISTED ────────────
    // Counted by PROVIDER, never by MAX(id): a clamp makes register() take the
    // update branch on an existing row, and MAX(id) does not move when it does.
    $providerRows = static fn (): int => (int) $observer->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE provider = " . $observer->quote($provider),
    )->loadResult();

    $rowsBeforeRefusal = $providerRows();

    /**
     * What a refusal has to look like. The exact class matters: the driver error
     * this guard exists to replace is an ExecutionFailureException, which EXTENDS
     * RuntimeException and embeds the failing SQL — so `instanceof` plus "names
     * the alias" is satisfied by the very failure the owner asked to eliminate.
     * The message prefix pins the author; '60' pins the owner's literal.
     */
    $refusal = static function (callable $attempt): array {
        try {
            $attempt();
        } catch (\Throwable $e) {
            return [
                $e::class,
                str_starts_with($e->getMessage(), "DocumentTypeRegistry: alias '"),
                str_contains($e->getMessage(), '60'),
            ];
        }

        return ['no exception', false, false];
    };

    $check('[V5-refused] a 61-character alias is refused by the registry, by name',
        $refusal(static fn () => $registry->register(
            definition:      $definition($alias61),
            provider:        $provider,
            providerVersion: '1.0.0',
        )),
        [RuntimeException::class, true, true]);

    $check('[V5-refused-builder] …and refused through the fluent surface too',
        $refusal(static fn () => $registry->type($alias61)
            ->family(DocumentHelper::FAMILY_SALES)
            ->pool(DocumentHelper::POOL_NONE)
            ->register(provider: $provider, providerVersion: '1.0.0')),
        [RuntimeException::class, true, true]);

    $check('[V5-nothing-persisted] the two refusals wrote nothing at all', [
        $providerRows(),
        (int) $observer->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE alias LIKE " . $observer->quote('alfawidth61.%'),
        )->loadResult(),
    ], [$rowsBeforeRefusal, 0]);

    // The published limit is the owner's number, asserted against the owner's
    // number and not against itself.
    $check('[V-LIMIT-CONST] the registry publishes the canonical alias width as 60',
        \defined(DocumentTypeRegistry::class . '::ALIAS_MAX_LENGTH')
            ? \constant(DocumentTypeRegistry::class . '::ALIAS_MAX_LENGTH')
            : 'no such constant',
        60);

    // ══ 7. THE ORDER THE DOCUMENTS ARE ISSUED AGAINST ══════════════════════
    // The admin model write path below is Table bind/check/store under strict
    // mode, with the raw POST bucket seeded — the bucket SeriesModel::save()
    // merges from. Without it the suite drives a path the merchant never takes.
    $superGroups = array_values(array_filter(
        array_map('intval', $db->setQuery("SELECT id FROM `{$p}usergroups`")->loadColumn() ?: []),
        static fn (int $groupId): bool => (bool) Access::checkGroup($groupId, 'core.admin'),
    ));
    $superId = $superGroups === [] ? 0 : (int) $db->setQuery(
        "SELECT m.user_id FROM `{$p}user_usergroup_map` m JOIN `{$p}users` u ON u.id = m.user_id
          WHERE u.block = 0 AND m.group_id IN (" . implode(',', $superGroups) . ') ORDER BY m.user_id',
        0,
        1,
    )->loadResult();

    $check('fixture: an unblocked Super User exists to save the series as', $superId > 0, true);

    $app->loadIdentity(new User($superId));

    $mvc = $app->bootComponent('com_alfa')->getMVCFactory();

    // A status that notifies nobody, issues nothing of its own and grants
    // nothing: an issues_doc_rules status would auto-issue a SECOND document
    // this suite does not account for.
    $plain = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();

    $check('fixture: a quiet order status exists to place into', $plain > 0, true);

    // The order names a product of the run's own: a copy of the shop's first
    // published, priced product that manages no stock. The shop's product is
    // only read.
    $shopItem = (int) $db->setQuery(
        "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1
           AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id AND pr.usergroup_id = 0)
         ORDER BY i.id ASC",
        0,
        1,
    )->loadResult();
    $sellable = $shopItem > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopItem, tag: 'aw' . $run) : 0;

    $check('fixture: a sellable item of the run\'s own exists to put on the order', $sellable > 0, true);

    $orderId = 0;
    $orderItemId = 0;

    if ($plain > 0 && $sellable > 0) {
        $address = (object) [
            'id_user' => 0,
            'name'    => 'Alias Width Buyer ' . $run,
            'email'   => 'aliaswidth.' . $run . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $created['userinfo'][] = (int) $address->id;

        $order = OrderCreator::create(draft: [
            'id_user'              => 0,
            'customer_name'        => (string) $address->name,
            'customer_email'       => (string) $address->email,
            'customer_is_guest'    => 1,
            'id_order_status'      => $plain,
            'id_address_delivery'  => (int) $address->id,
            'id_address_invoice'   => (int) $address->id,
            'source'               => 'backend',
            'created_by'           => 0,
            'actor_name'           => 'Doc type alias width suite',
            // A quiet status is not by itself enough to keep the stock ledger
            // empty: StockPolicy claims a reservation for any non-cancelled
            // status whose stock_operation is not 0.
            'deduct_stock'         => false,
            'lines'                => [[
                'id_item'              => $sellable,
                'quantity'             => 1,
                'total_price_tax_excl' => 10.0,
                'total_price_tax_incl' => 10.0,
            ]],
        ]);

        $orderId = (int) $order->orderId;
        $created['orders'][] = $orderId;
        $orderItemId = (int) $db->setQuery(
            "SELECT id FROM `{$p}alfa_order_items` WHERE id_order = " . $orderId . ' ORDER BY id ASC',
            0,
            1,
        )->loadResult();
    }

    $check('fixture: the order and its line exist to document', [$orderId > 0, $orderItemId > 0], [true, true]);

    /**
     * The whole production chain for one alias: the admin series save, then the
     * one issuance service the order screen and auto-issue both call, then what
     * the two rows actually hold, read back on the other connection.
     *
     * Driven twice — once on a 20-character alias and once on the 60-character
     * one — so a red [V4-*] can only mean the width.
     *
     * @param string $alias The registered type alias to build the chain on.
     * @param string $code  The series code (this run's random suffix).
     *
     * @return array{saved: bool, saveError: string, seriesId: int, seriesType: ?string,
     *               documentId: int, number: string, docType: ?string, status: int, issueError: string}
     */
    $chain = static function (string $alias, string $code) use (
        $db, $p, $observer, $mvc, $app, $run, $orderId, $orderItemId, &$created
    ): array {
        $data = [
            'id'          => 0,
            'doc_type'    => $alias,
            'code'        => $code,
            'title'       => 'doc-type alias width fixture ' . $run,
            'prefix'      => $code . '-',
            'padding'     => 4,
            'next_number' => 1,
            'year_scoped' => 0,
            'branch_code' => '',
            'seller_name' => 'Alias Width Fixture Seller',
            // NEVER 1: is_default demotes every sibling row of the same type.
            'is_default'  => 0,
            'state'       => 1,
        ];

        $app->getInput()->post->set('jform', $data);
        $model = $mvc->createModel('Series', 'Administrator', ['ignore_request' => true]);
        $saved = (bool) $model->save($data);
        $saveError = (string) $model->getError();
        $app->getInput()->post->set('jform', []);

        $seriesId = (int) $db->setQuery(
            "SELECT id FROM `{$p}alfa_document_series` WHERE code = " . $db->quote($code),
        )->loadResult();

        if ($seriesId > 0) {
            $created['series'][] = $seriesId;
        }

        $result = [
            'saved'      => $saved,
            'saveError'  => $saveError,
            'seriesId'   => $seriesId,
            'seriesType' => $seriesId > 0
                ? $observer->setQuery("SELECT doc_type FROM `{$p}alfa_document_series` WHERE id = " . $seriesId)->loadResult()
                : null,
            'documentId' => 0,
            'number'     => '',
            'docType'    => null,
            'status'     => -1,
            'issueError' => '',
        ];

        if ($orderId <= 0 || $orderItemId <= 0 || $seriesId <= 0) {
            $result['issueError'] = 'no series to issue on';

            return $result;
        }

        try {
            $issued = DocumentIssuer::issue([
                'doc_type'   => $alias,
                'id_order'   => $orderId,
                'id_series'  => $seriesId,
                'buyer_name' => 'Alias Width Buyer ' . $run,
                'created_by' => 0,
                'lines'      => [[
                    'line_type'           => DocumentHelper::LINE_ITEM,
                    'id_order_item'       => $orderItemId,
                    'name'                => 'Alias width fixture line',
                    'quantity'            => 1,
                    'unit_price_tax_excl' => 10.0,
                    'unit_price_tax_incl' => 10.0,
                    // Stated 2026-10-08 (FROZEN-STACK): a document line states its
                    // own totals; the issuer refuses one that states none.
                    'total_tax_excl'      => 10.0,
                    'total_tax_incl'      => 10.0,
                    'tax_rate'            => 0.0,
                ]],
            ]);

            $result['documentId'] = (int) $issued->id;
            $created['documents'][] = (int) $issued->id;
            $result['number'] = (string) $issued->number_formatted;
            // From the row, never from the object the issuer handed back.
            $row = $observer->setQuery(
                "SELECT doc_type, status FROM `{$p}alfa_documents` WHERE id = " . (int) $issued->id,
            )->loadObject();
            $result['docType'] = $row === null ? null : (string) $row->doc_type;
            $result['status'] = $row === null ? -1 : (int) $row->status;
        } catch (\Throwable $e) {
            $result['issueError'] = $e->getMessage();
        }

        return $result;
    };

    // ── 8. THE CONTROL: the identical chain on an alias that already fits ───
    // Without it, a red [V4-series]/[V4-issue] would be ambiguous — a narrow
    // column and a malformed fixture look exactly the same from the outside.
    // This arm is green before the fix and after it.
    $control = $chain($alias20, $seriesCodes[1]);

    if ($control['saveError'] !== '' || $control['issueError'] !== '') {
        echo "  note [C-control] {$control['saveError']}{$control['issueError']}\n";
    }

    $check('[C-control] the same admin save and the same issuance succeed on a 20-character alias', [
        $control['saved'],
        $byteFor($control['seriesType'], $alias20),
        $control['documentId'] > 0,
        $control['number'] !== '',
        $control['status'],
        $byteFor($control['docType'], $alias20),
    ], [true, [true, 20], true, true, DocumentHelper::STATUS_ISSUED, [true, 20]]);

    // ── 9. THE CONTRACT: the same chain on the 60-character alias ───────────
    $wide = $chain($alias60, $seriesCodes[0]);

    if ($wide['saveError'] !== '') {
        echo "  note [V4-series] the model refused the save: {$wide['saveError']}\n";
    }

    $check('[V4-series] a 60-character alias can carry a numbering series',
        [$wide['saved'], $byteFor($wide['seriesType'], $alias60)], [true, [true, 60]]);

    if ($wide['issueError'] !== '') {
        echo "  note [V4-issue] issuance was refused: {$wide['issueError']}\n";
    }

    $check('[V4-issue] a 60-character alias can issue a document on that series',
        [$wide['documentId'] > 0, $wide['number'] !== '', $wide['status']],
        [true, true, DocumentHelper::STATUS_ISSUED]);

    $documentId = $wide['documentId'];

    $check('[V6-byte-for-byte] the issued document and its series carry the alias byte for byte',
        array_merge($byteFor($wide['docType'], $alias60), $byteFor($wide['seriesType'], $alias60)),
        [true, 60, true, 60]);

    $documentsModel = $mvc->createModel('Documents', 'Administrator', ['ignore_request' => true]);
    // Let populateState run first, so the filter set below is not overwritten.
    $documentsModel->getState();
    $documentsModel->setState('filter.doc_type', $alias60);
    $documentsModel->setState('list.limit', 0);
    $documentsModel->setState('list.start', 0);

    $listed = array_map(
        static fn (object $row): int => (int) $row->id,
        $documentsModel->getItems() ?: [],
    );

    $check('[V6-readers] the documents list filtered by the 60-character alias finds exactly that document',
        [$listed, (string) (DocumentHelper::typeRow($alias60)->alias ?? '')], [[$documentId], $alias60]);

    // The layout id is DERIVED from the alias, not an alias field — but it lands
    // in a varchar column of its own, so the headroom a 60-character alias leaves
    // is pinned against the real column rather than assumed.
    $layoutColumn = (int) $live($p . 'alfa_document_types', 'default_layout')->CHARACTER_MAXIMUM_LENGTH;

    $check('[V6-layout] a 60-character alias still renders, and its default layout id fits the column',
        [DocumentRenderer::defaultLayoutId($alias60), \strlen('documents.' . $alias60 . '.default') <= $layoutColumn],
        ['documents.generic.default', true]);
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

echo "\ndoc type alias width: {$pass} passed, {$fail} failed", $skip > 0 ? ", {$skip} skipped" : '', "\n";

exit($fail === 0 ? 0 : 1);

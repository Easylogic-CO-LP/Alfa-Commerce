<?php

/**
 * One admin save is one coherent act, and the buyer is settled before the
 * status moves.
 *
 * THE TWO DEFECTS THIS PINS. The existing-order branch of OrderModel::save()
 * used to write the status FIRST and the buyer's own details afterwards, with
 * no transaction anywhere. Two things followed from that order of statements:
 *
 *   - a status that auto-issues a fiscal document froze the buyer identity the
 *     operator had just corrected OUT of the document. The buyer block is
 *     copied into #__alfa_documents and an issued document is never edited, so
 *     the correction could never reach it;
 *   - a failure in any of the later writes left the consequences standing —
 *     stock moved, a gapless document number consumed, the customer emailed —
 *     against an order whose details had not been saved at all.
 *
 * The order is now: persist everything reversible together, commit, and only
 * then ask Transition to move the status. Transition is the sole writer of
 * id_order_status for an existing order; ordinary persistence does not touch
 * the column, so a save can no longer blindly write back a status another
 * process changed while the form was open.
 *
 * NOTHING HERE CAN SEND MAIL OR BURN A REAL NUMBER. The auto-issuing status and
 * the document series are both fixtures created by this suite, the status has
 * notify_customer = 0, and both are removed in the teardown along with every
 * document they produced.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentIssuer;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\QueryMonitorInterface;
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

$app->loadIdentity(new User(0));

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// 2026-10-05 (SUITE-HAZARD-2): this run's groups and their grants on the com_alfa asset are written to this
// process's own copy of the assets and usergroups tables, never to the shop's
// (tests/harness/ProcessSeam.php).
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
ProcessSeam::engage($db, 'assets', 'usergroups');

// A CONCURRENT WRITER NEEDS ITS OWN CONNECTION. Writing through $db while
// Transition holds a transaction on it does not simulate another process — the
// write joins that transaction and disappears with it. These two tests are
// about what a webhook on a different connection does, so they get one.
$other = (new \Joomla\Database\DatabaseFactory())->getDriver(
    (string) $app->get('dbtype'),
    [
        'host' => (string) $app->get('host'),
        'user' => (string) $app->get('user'),
        'password' => (string) $app->get('password'),
        'database' => (string) $app->get('db'),
        'prefix' => (string) $app->get('dbprefix'),
    ],
);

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

/**
 * Fails one statement, once, the first time it matches.
 *
 * The monitor sees the SQL with the prefix ALREADY replaced, so matching on the
 * `#__` placeholder form fires on nothing at all — silently, which is the worst
 * way for a fault injector to fail.
 */
final class FailAt implements QueryMonitorInterface
{
    public bool $fired = false;

    /** How many statements it has failed so far. */
    public int $failed = 0;

    /**
     * @param string   $needle A prefix-replaced fragment the statement must contain.
     * @param string   $verb   The statement verb it must also be.
     * @param string[] $unless Fragments that disqualify a statement. The order row
     *                         is written whole by Table::store(), so its UPDATE
     *                         mentions every column — including the ones the
     *                         targeted single-column writes are recognised by.
     *                         Naming what the wide statement also contains is what
     *                         separates them.
     * @param bool     $asError Throw an Error rather than a database exception.
     *                          Some nets in this codebase catch Exception and not
     *                          Throwable, and an Error is the only thing that gets
     *                          past them.
     * @param int      $code    The server error number the failure carries.
     *                          Added 2026-10-09 (release unit ATOMICITY): a
     *                          deadlock (1213) stays the default, and Transition
     *                          answers one in a transaction it opened by running
     *                          its window once more, so an arm about a failure it
     *                          cannot answer names another number.
     * @param int      $times   How many matching statements fail, one after another.
     */
    public function __construct(
        private string $needle,
        private string $verb,
        private array $unless = [],
        private bool $asError = false,
        private int $code = 1213,
        private int $times = 1,
    ) {
        $this->needle = str_replace('#__', '', $needle);
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if ($this->failed >= $this->times || !str_contains($sql, $this->needle) || !str_starts_with(ltrim(strtoupper($sql)), $this->verb)) {
            return;
        }

        foreach ($this->unless as $excluded) {
            if (str_contains($sql, $excluded)) {
                return;
            }
        }

        $this->fired = true;
        $this->failed++;

        if ($this->asError) {
            throw new \Error('Injected fault for this test');
        }

        throw new ExecutionFailureException($sql, 'Injected failure for this test', $this->code);
    }

    public function stopQuery(): void
    {
    }
}

/**
 * Fails one statement, once, the way InnoDB answers a deadlock: the server has
 * already rolled the whole transaction back when the error arrives, while the
 * driver still counts it open.
 *
 * Added 2026-10-09 (release unit ATOMICITY, review F2 and F5).
 */
final class DeadlockAt implements QueryMonitorInterface
{
    public bool $fired = false;

    /**
     * @param string                            $needle A prefix-replaced fragment the statement must contain.
     * @param string                            $verb   The statement verb it must also be.
     * @param \Joomla\Database\DatabaseDriver   $db     The connection whose transaction the server ends.
     */
    public function __construct(
        private string $needle,
        private string $verb,
        private \Joomla\Database\DatabaseDriver $db,
    ) {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if ($this->fired || !str_contains($sql, $this->needle) || !str_starts_with(ltrim(strtoupper($sql)), $this->verb)) {
            return;
        }

        $this->fired = true;

        // Straight to the server, past the driver and this monitor.
        $connection = $this->db->getConnection();

        if ($connection instanceof \mysqli) {
            $connection->query('ROLLBACK');
        } else {
            $connection->exec('ROLLBACK');
        }

        throw new ExecutionFailureException($sql, 'Deadlock found when trying to get lock; try restarting transaction', 1213);
    }

    public function stopQuery(): void
    {
    }
}

/** Records the statements a save emits, so what was written can be asserted. */
final class Recorder implements QueryMonitorInterface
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

echo "One admin save is one act, and the buyer settles first\n", str_repeat('=', 70), "\n\n";

$created = ['orders' => [], 'statuses' => [], 'series' => [], 'userinfo' => [], 'users' => [], 'groups' => []];
$run = bin2hex(random_bytes(4));

// ── an actor allowed to move orders ─────────────────────────────────────────
// H.4.1 made a status change its own permission, now alfa.orders.edit.state, and
// every save needs alfa.orders.edit, so a suite about status changes needs someone
// who holds both. They are written for real, for this suite's own group only, and
// only that group is removed again.
// 2026-10-05 (SUITE-HAZARD-2): the group is stored in this process's copy of the group
// tree, never the shop's (storing one rebuilds the whole nested set); the seam throws
// rather than answer an id that is not positive.
// The same actor voids a document the suite issued (section 8d), and a void asks the
// actor for Sales Documents: Change State, alfa.documents.edit.state, so the group
// holds that too.
$group = (object) ['id' => ProcessSeam::group('Alfa atomicity actor ' . $run, 1)];
$created['groups'][] = (int) $group->id;

$actorRow = (object) [
    'name' => 'Alfa Atomicity Actor',
    'username' => 'alfa.atomicity.' . $run,
    'email' => $run . '@example.test',
    'password' => '', 'block' => 0, 'sendEmail' => 0,
    'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
];
$db->insertObject('#__users', $actorRow, 'id');
$created['users'][] = (int) $actorRow->id;
$db->setQuery(
    'INSERT INTO `' . $p . 'user_usergroup_map` (user_id, group_id) VALUES ('
    . (int) $actorRow->id . ', ' . (int) $group->id . ')',
)->execute();

$asset = $db->setQuery("SELECT id, rules FROM `{$p}assets` WHERE name = 'com_alfa'")->loadAssoc();
$rulesBefore = (string) ($asset['rules'] ?? '{}');
$rules = json_decode($rulesBefore, true) ?: [];

foreach (['alfa.orders.edit', 'alfa.orders.edit.state', 'alfa.documents.edit.state'] as $action) {
    $rules[$action][(string) $group->id] = 1;
}

ProcessSeam::update('assets', ['rules' => json_encode($rules)], ['id' => (int) $asset['id']]);
\Joomla\CMS\Access\Access::clearStatics();
$check('[SH1] the grants are in force in this process only: no shop row changed', ProcessSeam::untouched(), []);

$actorId = (int) $actorRow->id;
$app->loadIdentity(new User($actorId));

// ── high-water marks: ownership without whole-table counting ────────────────
$mark = static fn (string $table): int => (int) $db->setQuery(
    "SELECT COALESCE(MAX(id), 0) FROM `{$p}{$table}`",
)->loadResult();

$marks = [];

foreach (['alfa_documents', 'alfa_order_activity_log', 'alfa_user_info', 'alfa_inventory_operations',
          'alfa_notifications'] as $table) {
    $marks[$table] = $mark($table);
}

// When the run began: a committed write of an order's facts owes the shop's reconciliation check a delayed run that no
// id of the run names, and the teardown withdraws those owed since then (DelayedRuns).
$delayedSince = DelayedRuns::since(db: $db);

$since = static fn (string $table): int => (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}{$table}` WHERE id > " . (int) $marks[$table],
)->loadResult();

// 2026-10-06 (owner ruling): a suite never sells a shop product, so the
// product is this run's own: plain, managing no stock, published for half
// an hour in an unpublished category of this run's, priced for every visitor
// as the shop product it replaces was. The fixture helper removes it by its
// recorded ids on every exit path.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
$fx = new InventoryFixtures(db: $db, token: 'OE' . bin2hex(random_bytes(5)));
$fxProduct = static function (InventoryFixtures $fx, float $price, int $virtual = 0, int $category = 0): int {
    $columns = [
        'state' => 1, 'manage_stock' => 0, 'is_virtual' => $virtual, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
        'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
    ];

    if ($category > 0) {
        $columns['id_category_default'] = $category;
    }

    $itemId = $fx->item(columns: $columns);
    $fx->price(itemId: $itemId, combinationId: null, value: $price);

    return $itemId;
};

try {
    // ── fixtures ────────────────────────────────────────────────────────────
    $plain = (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders_statuses`
          WHERE state = 1 AND is_cancelled = 0 AND notify_customer = 0
            AND issues_delivery_note = 0 AND COALESCE(issues_doc_rules, '') = ''
            AND grants_downloads = 0 AND requires_paid = 0
          ORDER BY id ASC",
        0,
        1,
    )->loadResult();

    $check('fixture: a quiet status exists to start from', $plain > 0, true);

    // A series of this suite's own, so the numbers it consumes are its own.
    $series = (object) [
        'doc_type' => 'core.retail_receipt',
        'code' => 'H42-' . strtoupper($run),
        'title' => 'H.4.2 atomicity fixture',
        'prefix' => 'H42' . strtoupper($run) . '-',
        'padding' => 4,
        'next_number' => 1,
        'year_scoped' => 0,
        'current_year' => (int) gmdate('Y'),
        'seller_name' => 'Atomicity Fixture Seller',
        'is_default' => 0,
        'state' => 1,
        'created' => gmdate('Y-m-d H:i:s'),
        'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_document_series', $series, 'id');
    $created['series'][] = (int) $series->id;

    // A status of this suite's own that auto-issues into that series and
    // notifies nobody.
    $status = (object) [
        'color' => '#000', 'bg_color' => '#eee',
        'stock_operation' => 1, 'is_initial' => 0, 'is_cancelled' => 0, 'is_completed' => 0,
        'notify_customer' => 0,
        'issues_doc_rules' => json_encode([['usergroups' => [], 'series' => (int) $series->id]]),
        'issues_delivery_note' => 0, 'attach_document_pdf' => 0,
        'requires_paid' => 0, 'allow_unpaid_exception' => 0,
        'grants_downloads' => 0, 'documents_require_paid' => 0,
        'state' => 1, 'modified' => gmdate('Y-m-d H:i:s'), 'ordering' => 999,
    ];
    $db->insertObject('#__alfa_orders_statuses', $status, 'id');
    $created['statuses'][] = (int) $status->id;

    $issuing = (int) $status->id;

    $check('fixture: an auto-issuing status that notifies nobody', $issuing > 0, true);

    // ── the order, with a real delivery record ──────────────────────────────
    $sellable = $fxProduct($fx, 30.0);

    $check('fixture: a sellable item exists to put on the order', $sellable > 0, true);

    $item = $sellable;

    $makeOrder = static function (string $name) use ($db, $p, $plain, $item, &$created): array {
        $address = (object) [
            'id_user' => 0,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $address, 'id');
        $created['userinfo'][] = (int) $address->id;

        $order = OrderCreator::create(draft: [
            'id_user' => 0,
            'customer_name' => $name,
            'customer_email' => (string) $address->email,
            'customer_is_guest' => 1,
            'id_order_status' => $plain,
            'id_address_delivery' => (int) $address->id,
            'id_address_invoice' => (int) $address->id,
            'source' => 'backend',
            'created_by' => 0,
            'actor_name' => 'Atomicity suite',
            'allow_empty' => true,
            // OrderCreator never re-prices: a line arrives with its money
            // already decided, which is what makes an order's totals a record
            // rather than a calculation.
            'lines' => [[
                'id_item' => $item,
                'quantity' => 1,
                'total_price_tax_excl' => 10.0,
                'total_price_tax_incl' => 10.0,
            ]],
        ]);

        $created['orders'][] = (int) $order->orderId;

        return ['order' => (int) $order->orderId, 'address' => (int) $address->id];
    };

    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $model = static fn (): OrderModel => $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);

    /** Save the way the admin form does: prefilled, with the fields bucket. */
    $save = static function (int $orderId, array $changes, array $fields = []) use ($app, $model): array {
        $app->getMessageQueue(true);
        $subject = $model();
        $data = $subject->prefillData($orderId, $changes);

        if ($fields !== []) {
            $data[FieldsHelper::FIELDS_KEY] = $fields;
        }

        $ok = (bool) $subject->save($data);

        return [
            'ok' => $ok,
            'error' => (string) $subject->getError(),
            'messages' => array_column($app->getMessageQueue(true), 'message'),
        ];
    };

    $says = static fn (array $messages, string $needle): bool => array_filter(
        $messages,
        static fn (string $m): bool => str_contains($m, $needle),
    ) !== [];

    // ══ 1. THE HEADLINE ════════════════════════════════════════════════════
    // One save changes the buyer AND moves the order into a status that issues
    // a document. The document must carry the name that was submitted.
    $one = $makeOrder('Atomicity Before ' . $run);
    $newName = 'Atomicity After ' . $run;

    $headline = $save($one['order'], ['id_order_status' => $issuing], ['name' => $newName, 'email' => 'after.' . $run . '@example.test']);

    $check('the save succeeds', $headline['ok'], true);
    $check('the order reached the issuing status', OrderModel::persistedStatus($one['order']), $issuing);

    $doc = $db->setQuery(
        "SELECT buyer_name, buyer_email FROM `{$p}alfa_documents` WHERE id_order = " . $one['order'],
    )->loadAssoc();

    $check('a document was issued', \is_array($doc), true);
    $check('THE DOCUMENT CARRIES THE NEWLY SUBMITTED BUYER NAME', $doc['buyer_name'] ?? null, $newName);
    $check('…and the newly submitted email', $doc['buyer_email'] ?? null, 'after.' . $run . '@example.test');
    $check('the order row agrees with it', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $one['order'],
    )->loadResult(), $newName);

    // ── 2. no replay: saving the same target again issues nothing more ──────
    $docsAfterFirst = (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $one['order'],
    )->loadResult();

    $again = $save($one['order'], ['id_order_status' => $issuing]);

    $check('a repeated save of the same status is accepted', $again['ok'], true);
    $check('and issues no second document', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $one['order'],
    )->loadResult(), $docsAfterFirst);

    // ══ 3. PHASE B IS ALL OR NOTHING ═══════════════════════════════════════
    // One entry per FATAL seam in phase B. Two logical operations that fail
    // through the same statement are not injected twice; the justification is
    // in the report rather than a duplicate case:
    //
    //   - UserInfoHelper::insertData() writes a NEW row or edits an unfrozen
    //     one. Both are the same seam — an uncaught database exception out of
    //     insertData — and the fixtures here always fork, because a row an
    //     order references is frozen. The INSERT is the reachable half.
    //   - saveInvoiceInfo() reaches the database twice: through insertData
    //     (above) and through its own pointer UPDATE (below). Both are injected.
    //   - logOrderChanges() is NOT here. It is deliberately non-fatal and has
    //     its own proof underneath this block.
    $snapshot = static fn (int $orderId): array => (array) $db->setQuery(
        "SELECT id_order_status, customer_name, customer_email, id_address_delivery, id_address_invoice, note
           FROM `{$p}alfa_orders` WHERE id = " . $orderId,
    )->loadAssoc();

    // Table names carry the prefix; column fragments must not.
    foreach ([
        'parent::save() writing the order row' => [$p . 'alfa_orders', 'UPDATE', []],
        'the delivery address row' => [$p . 'alfa_user_info', 'INSERT', []],
        'the delivery pointer' => ['id_address_delivery', 'UPDATE', ['customer_name']],
        'the invoice pointer' => ['id_address_invoice', 'UPDATE', ['customer_name']],
        'the guest snapshot' => ['customer_name', 'UPDATE', ['id_address_delivery']],
    ] as $label => [$needle, $verb, $unless]) {
        $victim = $makeOrder('Rollback ' . $run);
        $before = $snapshot($victim['order']);
        $addressesBefore = (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id > " . (int) $marks['alfa_user_info'],
        )->loadResult();
        $stockBefore = (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = " . $victim['order'],
        )->loadResult();
        $timelineBefore = (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $victim['order'],
        )->loadResult();

        $monitor = new FailAt($needle, $verb, $unless);
        $db->setMonitor($monitor);

        try {
            $result = $save($victim['order'], ['id_order_status' => $issuing, 'note' => 'never persisted'], [
                'name' => 'Never Persisted ' . $run,
                'email' => 'never.' . $run . '@example.test',
            ]);
        } finally {
            $db->setMonitor(null);
        }

        $after = $snapshot($victim['order']);

        $check("[{$label}] the injection fired", $monitor->fired, true);
        $check("[{$label}] the save is refused", $result['ok'], false);
        $check("[{$label}] no driver text reaches the operator",
            str_contains($result['error'], 'Injected failure') || str_contains($result['error'], 'SQL'), false);
        $check("[{$label}] every order field is back where it was", $after, $before);
        $check("[{$label}] no address row survives", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id > " . (int) $marks['alfa_user_info'],
        )->loadResult(), $addressesBefore);
        $check("[{$label}] the status is unchanged", (int) $after['id_order_status'], (int) $before['id_order_status']);
        $check("[{$label}] no document was issued", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $victim['order'],
        )->loadResult(), 0);
        $check("[{$label}] no entitlement was granted", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_order_downloads` WHERE id_order = " . $victim['order'],
        )->loadResult(), 0);
        $check("[{$label}] no stock consequence", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = " . $victim['order'],
        )->loadResult(), $stockBefore);
        $check("[{$label}] no stock obligation was recorded", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . $victim['order'],
        )->loadResult(), 0);
        $check("[{$label}] no transition ran", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
              WHERE id_order = " . $victim['order'] . " AND event = 'order.status_changed'",
        )->loadResult(), 0);
        $check("[{$label}] no activity entry survives the rollback", (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = " . $victim['order'],
        )->loadResult(), $timelineBefore);
    }

    // Re-authored 2026-10-09 (release unit ATOMICITY, review F2): the edit's
    // history is written inside phase B through logOrderActivityStrict(), as
    // logOrderActivity()'s own contract asks of a caller whose mutation is
    // still open. The best-effort write this block pinned swallowed every
    // failure, a deadlock included: the server had already rolled the edit
    // back, and save() still answered that it was made. Now a history that
    // cannot be written rolls the edit back with it and the save is refused,
    // whether its write fails on its own ([history], the edit's record) or as
    // a deadlock that ended the transaction ([history-deadlock], the customer
    // correction's record).
    $noteOf = static fn (int $orderId): string => (string) $db->setQuery(
        "SELECT COALESCE(note, '') FROM `{$p}alfa_orders` WHERE id = " . $orderId,
    )->loadResult();
    $historyOf = static fn (int $orderId): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $orderId . " AND event IN ('order.edited', 'order.customer_changed')",
    )->loadResult();

    $logged = $makeOrder('Log strict ' . $run);
    $loggedNote = $noteOf($logged['order']);
    $logMonitor = new FailAt(needle: "'order.edited'", verb: 'INSERT', code: 1146);
    $db->setMonitor($logMonitor);

    try {
        $refusedLog = $save($logged['order'], ['note' => 'log failed ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $check('[history] a failing history write fired', $logMonitor->fired, true);
    $check('[history] the save is refused, in the operator\'s sentence', [$refusedLog['ok'], $refusedLog['error']],
        [false, Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED')]);
    $check('[history] the edit is not persisted, no history row stands, no transaction is left',
        [$noteOf($logged['order']), $historyOf($logged['order']), TransactionState::level($db)], [$loggedNote, 0, 0]);

    $deadlocked = $makeOrder('Log deadlock ' . $run);
    $deadlockedNote = $noteOf($deadlocked['order']);
    $deadlockedName = (string) $db->setQuery("SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $deadlocked['order'])->loadResult();
    $deadMonitor = new DeadlockAt("'order.customer_changed'", 'INSERT', $db);
    $db->setMonitor($deadMonitor);

    try {
        $refusedDead = $save($deadlocked['order'], ['note' => 'deadlocked ' . $run], ['name' => 'Deadlocked Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $check('[history-deadlock] a deadlock on the history write fired', $deadMonitor->fired, true);
    $check('[history-deadlock] the save is refused, in the operator\'s sentence', [$refusedDead['ok'], $refusedDead['error']],
        [false, Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED')]);
    $check('[history-deadlock] neither the edit nor the buyer correction is persisted, no history row stands, no transaction is left',
        [$noteOf($deadlocked['order']), (string) $db->setQuery("SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $deadlocked['order'])->loadResult(), $historyOf($deadlocked['order']), TransactionState::level($db)],
        [$deadlockedNote, $deadlockedName, 0, 0]);

    // ══ 3c. INSIDE A CALLER'S TRANSACTION ══════════════════════════════════
    // Added 2026-10-09 (release unit ATOMICITY, review F5). A save inside a
    // caller's own transaction nests as a savepoint. A failure that leaves the
    // caller's transaction open is answered with a refusal, and the caller's
    // own work stands; a deadlock has ended the caller's transaction, and the
    // caller hears it instead of committing work the server discarded.
    $inner = $makeOrder('Nested failure ' . $run);
    $db->transactionStart();
    $db->setQuery("UPDATE `{$p}alfa_orders` SET note = 'caller wrote' WHERE id = " . $inner['order'])->execute();
    $innerMonitor = new FailAt(needle: "'order.edited'", verb: 'INSERT', code: 1146);
    $db->setMonitor($innerMonitor);

    try {
        $innerSaid = $save($inner['order'], ['note' => 'nested edit ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $innerState = [$innerSaid['ok'], TransactionState::level($db), $noteOf($inner['order'])];
    TransactionState::rollBackLevel($db);

    $check('[nested-failure] a failure that leaves the caller\'s transaction open is a refusal: false, the caller\'s level open, its write standing',
        [$innerMonitor->fired, $innerState], [true, [false, 1, 'caller wrote']]);

    $outer = $makeOrder('Nested deadlock ' . $run);
    $outerNote = $noteOf($outer['order']);
    $db->transactionStart();
    $db->setQuery("UPDATE `{$p}alfa_orders` SET note = 'caller wrote' WHERE id = " . $outer['order'])->execute();
    $outerMonitor = new DeadlockAt("'order.edited'", 'INSERT', $db);
    $db->setMonitor($outerMonitor);
    $heard = 'nothing';

    try {
        $outerSaid = $save($outer['order'], ['note' => 'nested edit ' . $run]);
        $heard = 'answered ' . var_export($outerSaid['ok'], true);
    } catch (\Throwable $e) {
        $heard = 'heard ' . MysqlError::number($e);
    } finally {
        $db->setMonitor(null);
    }

    $outerLevel = TransactionState::level($db);

    if ($outerLevel > 0) {
        TransactionState::rollBackLevel($db);
    }

    $check('[nested-deadlock] a deadlock that ended the caller\'s transaction reaches the caller: no level is left, and neither the caller\'s write nor the edit stands',
        [$outerMonitor->fired, $heard, $outerLevel, $noteOf($outer['order'])], [true, 'heard 1213', 0, $outerNote]);

    // The other three levels of the model (a line saved, a line deleted, the
    // orders deleted) answer the same way, read from the source: each reads
    // whether it runs nested before it opens its level, and its catch rethrows
    // only when the failure ended the caller's transaction.
    $modelSource = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php');

    $check('[nested-guard] the four catches of the model\'s own levels (line save, line delete, the order save, the delete) rethrow only what ended a caller\'s transaction',
        [
            substr_count($modelSource, '$nested = TransactionState::isOpen($db);'),
            substr_count($modelSource, 'if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {'),
        ],
        [4, 4]);

    // ══ 4. ORDINARY PERSISTENCE DOES NOT WRITE THE STATUS ══════════════════
    $watched = $makeOrder('Recorded ' . $run);
    $recorder = new Recorder();
    $db->setMonitor($recorder);

    try {
        $noteOnly = $save($watched['order'], ['note' => 'recorded save ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $orderUpdates = array_values(array_filter(
        $recorder->seen,
        static fn (string $sql): bool => str_starts_with(ltrim(strtoupper($sql)), 'UPDATE')
            && str_contains($sql, $p . 'alfa_orders')
            && !str_contains($sql, $p . 'alfa_orders_statuses'),
    ));

    $check('an ordinary save succeeds', $noteOnly['ok'], true);
    $check('an ordinary save updates the order row', $orderUpdates !== [], true);
    $check('…and never names id_order_status in it', array_filter(
        $orderUpdates,
        static fn (string $sql): bool => str_contains($sql, 'id_order_status'),
    ), []);

    // ══ 5. A STATUS CHANGED UNDERNEATH IS NOT WRITTEN BACK ═════════════════
    $racer = $makeOrder('Racer ' . $run);
    $stale = $model()->prefillData($racer['order'], []);

    $check('the stale snapshot carries the old status', (int) $stale['id_order_status'], $plain);

    // Another writer moves it while the form is open.
    $db->setQuery(
        "UPDATE `{$p}alfa_orders` SET id_order_status = " . $issuing . ' WHERE id = ' . $racer['order'],
    )->execute();

    // The operator saves an edit that does not concern the status.
    unset($stale['id_order_status']);
    $stale['note'] = 'saved from a stale form ' . $run;
    $subject = $model();
    $raced = (bool) $subject->save($stale);
    $app->getMessageQueue(true);

    $check('the stale save succeeds', $raced, true);
    $check('the concurrent status survives it', OrderModel::persistedStatus($racer['order']), $issuing);
    $check('the stale edit was saved', (string) $db->setQuery(
        "SELECT note FROM `{$p}alfa_orders` WHERE id = " . $racer['order'],
    )->loadResult(), 'saved from a stale form ' . $run);

    // ══ 6. TRANSITION REFUSES, current != target ═══════════════════════════
    // The target is withdrawn between the validation and the transition, which
    // is exactly what a second administrator unpublishing a status looks like.
    $refused = $makeOrder('Refused ' . $run);
    $withdrawn = (object) ['id' => $issuing, 'state' => 0];

    $unpublishOnLock = new class ($p, $issuing, $other) implements QueryMonitorInterface {
        public bool $fired = false;

        public function __construct(private string $prefix, private int $statusId, private $other)
        {
        }

        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if ($this->fired || !str_contains($sql, 'FOR UPDATE')) {
                return;
            }

            $this->fired = true;
            $this->other->setQuery('UPDATE `' . $this->prefix . 'alfa_orders_statuses` SET state = 0 WHERE id = ' . $this->statusId)->execute();
        }

        public function stopQuery(): void
        {
        }
    };

    $db->setMonitor($unpublishOnLock);

    try {
        $outcome = $save($refused['order'], ['id_order_status' => $issuing], ['name' => 'Refused Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
        $other->setQuery("UPDATE `{$p}alfa_orders_statuses` SET state = 1 WHERE id = " . $issuing)->execute();
    }

    $check('the withdrawal fired', $unpublishOnLock->fired, true);
    $check('the save still reports success — the edit was saved', $outcome['ok'], true);
    $check('the buyer edit survived', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $refused['order'],
    )->loadResult(), 'Refused Buyer ' . $run);
    $check('the status did NOT move', OrderModel::persistedStatus($refused['order']), $plain);
    $check('the operator is told the status was not changed', $says($outcome['messages'], 'was NOT changed'), true);
    $check('the old untrue "applied automatically" line is gone',
        $says($outcome['messages'], 'will be applied automatically'), false);
    $check('no document was issued', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $refused['order'],
    )->loadResult(), 0);
    $check('the refusal is on the timeline exactly once', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $refused['order'] . " AND event = 'order.transition_refused'",
    )->loadResult(), 1);

    // ══ 7. TRANSITION REFUSES, current == target ═══════════════════════════
    // Another writer reaches the target first; this request has nothing to do.
    $overtaken = $makeOrder('Overtaken ' . $run);
    $target = $issuing;

    $moveFirst = new class ($p, $overtaken['order'], $target, $other) implements QueryMonitorInterface {
        public bool $fired = false;

        public function __construct(private string $prefix, private int $orderId, private int $target, private $other)
        {
        }

        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if ($this->fired || !str_contains($sql, 'FOR UPDATE')) {
                return;
            }

            $this->fired = true;
            $this->other->setQuery('UPDATE `' . $this->prefix . 'alfa_orders` SET id_order_status = ' . $this->target
                . ' WHERE id = ' . $this->orderId)->execute();
        }

        public function stopQuery(): void
        {
        }
    };

    $db->setMonitor($moveFirst);

    try {
        $second = $save($overtaken['order'], ['id_order_status' => $target], ['name' => 'Overtaken Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $check('the overtaking write fired', $moveFirst->fired, true);
    $check('the save reports success', $second['ok'], true);
    $check('the buyer edit survived', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $overtaken['order'],
    )->loadResult(), 'Overtaken Buyer ' . $run);
    $check('the order IS in the requested status', OrderModel::persistedStatus($overtaken['order']), $target);
    $check('the operator is NOT told it failed', $says($second['messages'], 'was NOT changed'), false);
    $check('the operator is told it was already there', $says($second['messages'], 'already in the status'), true);
    $check('no duplicate document from the overtaken request', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $overtaken['order'],
    )->loadResult() <= 1, true);
    $check('nothing was refused, so nothing says so on the timeline', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $overtaken['order'] . " AND event = 'order.transition_refused'",
    )->loadResult(), 0);

    // ══ 7b. A THROWABLE BEFORE TRANSITION COMMITS ══════════════════════════
    // The status write at Transition.php:589 is the last statement inside its
    // transaction before the commit at :633. Since H.4.2 ordinary persistence
    // never names id_order_status in an UPDATE, that fragment identifies
    // Transition's own write and nothing else.
    //
    // Re-authored 2026-10-09 (release unit ATOMICITY, brief item B13): the
    // injected failure carried 1213, a deadlock. Transition now runs its window
    // once more after a deadlock in a transaction it opened, so one injected
    // deadlock is no longer a failure before the commit: the second run moves
    // the order. The arm keeps its subject, a failure Transition cannot answer,
    // with a number that is not a busy database (1146, a missing table). The
    // deadlock answers are pinned in 7b-i and 7b-ii below.
    $preCommit = $makeOrder('Pre-commit throw ' . $run);
    $preMonitor = new FailAt(needle: 'id_order_status', verb: 'UPDATE', code: 1146);
    $db->setMonitor($preMonitor);

    try {
        $preOutcome = $save($preCommit['order'], ['id_order_status' => $issuing], ['name' => 'Pre Commit Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $check('[pre-commit] the injection fired', $preMonitor->fired, true);
    $check('[pre-commit] the edit is still saved', $preOutcome['ok'], true);
    $check('[pre-commit] the buyer edit is persisted', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $preCommit['order'],
    )->loadResult(), 'Pre Commit Buyer ' . $run);
    $check('[pre-commit] the requested status is NOT persisted',
        OrderModel::persistedStatus($preCommit['order']), $plain);
    $check('[pre-commit] Transition rolled its own transaction back — no status event', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $preCommit['order'] . " AND event = 'order.status_changed'",
    )->loadResult(), 0);
    $check('[pre-commit] no document', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $preCommit['order'],
    )->loadResult(), 0);
    $check('[pre-commit] no stock obligation', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . $preCommit['order'],
    )->loadResult(), 0);
    $check('[pre-commit] the operator is told the status was not applied',
        $says($preOutcome['messages'], 'status change failed'), true);
    $check('[pre-commit] the old "applied automatically" line is absent',
        $says($preOutcome['messages'], 'will be applied automatically'), false);
    $check('[pre-commit] no driver text reaches the operator',
        $says($preOutcome['messages'], 'Injected failure'), false);
    $check('[pre-commit] the outcome is on the timeline exactly once', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $preCommit['order'] . " AND event = 'order.transition_refused'",
    )->loadResult(), 1);

    // ══ 7b-i. ONE DEADLOCK IN TRANSITION'S WINDOW IS RUN AGAIN ═════════════
    // Added 2026-10-09 (release unit ATOMICITY, brief item B13). A deadlock
    // ends the whole transaction. Transition opened this one after the edit
    // was committed, so nothing of the caller's went with it: the window runs
    // once more, and the order moves exactly once.
    $onceDeadlocked = $makeOrder('Deadlock once ' . $run);
    $onceMonitor = new FailAt(needle: 'id_order_status', verb: 'UPDATE', code: 1213, times: 1);
    $db->setMonitor($onceMonitor);

    try {
        $onceOutcome = $save($onceDeadlocked['order'], ['id_order_status' => $issuing], ['name' => 'Deadlock Once Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $check('[deadlock-once] one run of the window was failed with a deadlock', $onceMonitor->failed, 1);
    $check('[deadlock-once] the edit is saved', $onceOutcome['ok'], true);
    $check('[deadlock-once] the buyer edit is persisted', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $onceDeadlocked['order'],
    )->loadResult(), 'Deadlock Once Buyer ' . $run);
    $check('[deadlock-once] the requested status IS persisted',
        OrderModel::persistedStatus($onceDeadlocked['order']), $issuing);
    $check('[deadlock-once] the status event is written exactly once', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $onceDeadlocked['order'] . " AND event = 'order.status_changed'",
    )->loadResult(), 1);
    $check('[deadlock-once] the status issues its document exactly once', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $onceDeadlocked['order'],
    )->loadResult(), 1);
    $check('[deadlock-once] nothing is refused on the timeline', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $onceDeadlocked['order'] . " AND event = 'order.transition_refused'",
    )->loadResult(), 0);
    $check('[deadlock-once] the operator is not told the status failed',
        $says($onceOutcome['messages'], 'status change failed') || $says($onceOutcome['messages'], 'was NOT changed'), false);

    // ══ 7b-ii. A SECOND DEADLOCK IS REFUSED, AND SAYS SO ═══════════════════
    // Added 2026-10-09 (release unit ATOMICITY, brief item B13). The window
    // runs once more and no further: a second deadlock is refused cleanly and
    // written to the order's timeline once, in words, with nothing of the move
    // left standing.
    $twiceDeadlocked = $makeOrder('Deadlock twice ' . $run);
    $twiceMonitor = new FailAt(needle: 'id_order_status', verb: 'UPDATE', code: 1213, times: 2);
    $db->setMonitor($twiceMonitor);

    try {
        $twiceOutcome = $save($twiceDeadlocked['order'], ['id_order_status' => $issuing], ['name' => 'Deadlock Twice Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $check('[deadlock-twice] both runs of the window were failed with a deadlock', $twiceMonitor->failed, 2);
    $check('[deadlock-twice] the edit is still saved', $twiceOutcome['ok'], true);
    $check('[deadlock-twice] the buyer edit is persisted', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $twiceDeadlocked['order'],
    )->loadResult(), 'Deadlock Twice Buyer ' . $run);
    $check('[deadlock-twice] the requested status is NOT persisted',
        OrderModel::persistedStatus($twiceDeadlocked['order']), $plain);
    $check('[deadlock-twice] no status event', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $twiceDeadlocked['order'] . " AND event = 'order.status_changed'",
    )->loadResult(), 0);
    $check('[deadlock-twice] no document', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $twiceDeadlocked['order'],
    )->loadResult(), 0);
    $check('[deadlock-twice] no stock obligation', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = " . $twiceDeadlocked['order'],
    )->loadResult(), 0);
    $check('[deadlock-twice] the operator is told the status was NOT changed',
        $says($twiceOutcome['messages'], 'was NOT changed'), true);
    $check('[deadlock-twice] no driver text reaches the operator',
        $says($twiceOutcome['messages'], 'Injected failure'), false);
    $check('[deadlock-twice] the refusal is on the timeline exactly once, naming the deadlock', $db->setQuery(
        "SELECT summary FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $twiceDeadlocked['order'] . " AND event = 'order.transition_refused'",
    // Re-authored (copy-clean 2026-10-12, owner ruling): the product writes the ASCII ' -> ' in place of the arrow.
    )->loadColumn(), ['Refused ' . $plain . ' -> ' . $issuing . ': the database ended the change twice to resolve a deadlock']);

    // ══ 7c. A POST-COMMIT FOLLOW-UP CONTAINS ITS OWN THROWABLE ═════════════
    //
    // RE-AUTHORED BY THE ENTITLEMENTS ITEM. The reason matters more than the
    // new expectations, so it is written down rather than left to the diff.
    //
    // THIS BLOCK USED TO DEPEND ON A DEFECT. Entitlements::handleStatusTransition()
    // runs at Transition.php:708 — after the commit at :633 — and its net was
    // `catch (Exception)`, not Throwable. An Error therefore passed straight
    // through it and out of Transition with the status already committed and
    // the status event at :719 never written, which is the incompleteness the
    // old arms asserted and the operator warning announced. An *Exception*
    // thrown at the very same statement was swallowed in silence instead.
    // Which of the two the operator saw depended on the CLASS of the failure.
    // That is an accident, not a contract, and it is not something a gate
    // should have been pinning.
    //
    // The catch is now `\Throwable`, per the standing rule, so both classes
    // behave identically: the step that owns the work contains its own
    // failure, records it, and Transition carries on to :719. The status event
    // IS written. No follow-up warning is raised, because no follow-up escaped
    // unfinished. The seam being tested is now an honest one — containment —
    // rather than the blast radius of an uncaught Error.
    //
    // WHAT THIS TRADES, said plainly rather than buried in a passing suite:
    // the operator is no longer TOLD that an entitlement grant failed. It is
    // logged, not surfaced. Whether a failed grant deserves an operator-facing
    // warning is a live question about entitlement reporting — but it is not
    // answered by leaving a Throwable hole open so that some failure classes
    // happen to be loud and the rest stay quiet.
    //
    // So the last arm below is the one that carries the weight: contained is
    // only acceptable if contained is RECORDED. A catch that logs to a
    // category nobody registered is a silent swallow wearing a Log::add, and
    // this suite refuses to accept one.
    //
    // Download access is a single the change writes (order.entitlements), not
    // a call Transition makes after its commit, and the change first asks the single's guard whether it is owed: a cancelled status, or
    // one that grants downloads. That guard is now the first reader of the
    // grants_downloads column on this path, so the injection fails it. The
    // change contains the failure there: it writes the single all the same,
    // for its handler to decide when it runs, and writes a WARNING naming the
    // handler and the order to the orders log. Recorded means that line, in
    // the log the site is configured to write, and the single still written.
    // Neither status of this suite grants downloads, so no other path writes
    // that single for this order.
    $postCommit = $makeOrder('Post-commit throw ' . $run);
    $postMonitor = new FailAt('grants_downloads', 'SELECT', [], true);

    $ordersLog = rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/') . '/com_alfa_orders.php';
    $logMark   = is_file($ordersLog) ? filesize($ordersLog) : 0;

    $db->setMonitor($postMonitor);

    try {
        $postOutcome = $save($postCommit['order'], ['id_order_status' => $issuing], ['name' => 'Post Commit Buyer ' . $run]);
    } finally {
        $db->setMonitor(null);
    }

    $appended = '';

    clearstatcache(true, $ordersLog);

    if (is_file($ordersLog) && filesize($ordersLog) > $logMark) {
        $handle = fopen($ordersLog, 'rb');
        fseek($handle, $logMark);
        $appended = (string) stream_get_contents($handle);
        fclose($handle);
    }

    $check('[post-commit] the injection fired', $postMonitor->fired, true);
    $check('[post-commit] the edit is still saved', $postOutcome['ok'], true);
    $check('[post-commit] the buyer edit is persisted', (string) $db->setQuery(
        "SELECT customer_name FROM `{$p}alfa_orders` WHERE id = " . $postCommit['order'],
    )->loadResult(), 'Post Commit Buyer ' . $run);
    $check('[post-commit] the status IS persisted, read back from the row',
        OrderModel::persistedStatus($postCommit['order']), $issuing);
    // The fault is contained where it is met, at the single's guard, so the
    // status event is still written and the row carries its own explanation.
    // A status that moved with no record of why was the whole complaint behind
    // the old operator warning; the fix removes the incompleteness rather than
    // narrating it.
    $check('[post-commit→] the status event IS written — the transition finished, because '
        . 'the follow-up contained its failure instead of escaping through it', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $postCommit['order'] . " AND event = 'order.status_changed'",
    )->loadResult(), 1);
    $check('[post-commit] the timeline does NOT call a status that moved "refused"', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $postCommit['order'] . " AND event = 'order.transition_refused'",
    )->loadResult(), 0);
    $check('[post-commit→] NOT recorded as failed follow-up — no follow-up failed to finish', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_activity_log`
          WHERE id_order = " . $postCommit['order'] . " AND event = 'order.status_followup_failed'",
    )->loadResult(), 0);
    $check('[post-commit] the operator is NOT told the order failed to save',
        $says($postOutcome['messages'], 'could not be saved'), false);
    $check('[post-commit] …nor that the status was not changed',
        $says($postOutcome['messages'], 'was NOT changed'), false);
    $check('[post-commit→] no incomplete-follow-up warning, because nothing is incomplete',
        $says($postOutcome['messages'], 'follow-up effects may be incomplete')
        || $says($postOutcome['messages'], 'status processing reported an error'), false);
    $check('[post-commit] no driver or fault text reaches the operator',
        $says($postOutcome['messages'], 'Injected fault'), false);
    $check('[post-commit] no compensation was attempted — the status still stands',
        OrderModel::persistedStatus($postCommit['order']), $issuing);
    $check('[post-commit] the reporting path caused no second document', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_documents` WHERE id_order = " . $postCommit['order'],
    )->loadResult() <= 1, true);
    // Contained is only acceptable if contained is recorded: the orders log has
    // the guard's WARNING for this order, naming the single and the fault, and
    // the single is written once for this order, so the work is still owed. The
    // orders category lands because the suite booted the component, whose boot
    // registers every category; a line dropped for want of a registration, or
    // a guard that refused the single, turns this arm red.
    $entitlements = \Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderEntitlements::NAME;
    $check('[post-commit→] the contained failure IS recorded, contained, not swallowed', [
        str_contains($appended, 'Transition for order ' . $postCommit['order'] . ': the ' . $entitlements
            . ' guard could not be read; the single is written and its handler decides when it runs: Error: Injected fault for this test'),
        (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_tasks`
              WHERE handler = " . $db->quote($entitlements) . " AND subject_type = 'order' AND subject_id = " . $postCommit['order'],
        )->loadResult(),
    ], [true, 1]);

    // ══ 8. ORDINARY EDITS AND CREATION ═════════════════════════════════════
    $plainOrder = $makeOrder('Plain ' . $run);

    $noteEdit = $save($plainOrder['order'], ['note' => 'note ' . $run]);
    $check('a note edit works', $noteEdit['ok'], true);

    $customerNote = $save($plainOrder['order'], ['customer_note' => 'customer note ' . $run]);
    $check('a customer note edit works', $customerNote['ok'], true);

    $addressOnly = $save($plainOrder['order'], [], ['name' => 'Address Only ' . $run]);
    $check('a buyer edit with no status change works', $addressOnly['ok'], true);
    $check('…and does not move the status', OrderModel::persistedStatus($plainOrder['order']), $plain);

    $fresh = $makeOrder('Creation ' . $run);
    $check('creation still persists its initial status', OrderModel::persistedStatus($fresh['order']), $plain);

    // ══ 8b. AN EDIT WITH NO ADDRESS SECTION LEAVES THE ADDRESSES ALONE ═════
    // The orders list's status dropdown, its inline note and its bulk actions
    // all reach save() through OrderController::updateOrder(), which prefills
    // the table row and posts NO address section at all. save() decided the
    // invoice pointer on every save, reading an absent billing bucket as
    // "invoice to the delivery address" — a choice only the edit form can make
    // (its "different details" box posts nothing when unticked). So a one-word
    // note re-pointed the invoice at the delivery record and, for a guest,
    // deleted the separate invoice record for good. The API controller already
    // documents the same collapse as a defect and works around it
    // (api/.../OrdersController::edit).
    $withInvoice = static function (string $name, int $userId = 0) use ($db, $p, $makeOrder, &$created): array {
        $made = $makeOrder($name);
        $invoice = (object) [
            'id_user' => $userId,
            'name' => $name . ' Invoice',
            'email' => 'invoice.' . strtolower(str_replace(' ', '.', $name)) . '@example.test',
        ];
        $db->insertObject('#__alfa_user_info', $invoice, 'id');
        $created['userinfo'][] = (int) $invoice->id;
        $db->setQuery(
            "UPDATE `{$p}alfa_orders` SET id_address_invoice = " . (int) $invoice->id
            . ($userId > 0 ? ', id_user = ' . $userId : '')
            . ' WHERE id = ' . $made['order'],
        )->execute();

        return $made + ['invoice' => (int) $invoice->id];
    };

    $pointers = static fn (int $orderId): array => array_map('intval', array_values((array) $db->setQuery(
        "SELECT id_address_delivery, id_address_invoice FROM `{$p}alfa_orders` WHERE id = " . $orderId,
    )->loadRow()));
    $recordExists = static fn (int $id): bool => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id = " . $id,
    )->loadResult() === 1;

    // 1. A guest order's inline note.
    $guest = $withInvoice('Inline Note ' . $run);
    $guestNote = $save($guest['order'], OrderModel::filterInlineOrderData(['note' => 'inline ' . $run]));
    $check('[no address section] a guest inline note saves', $guestNote['ok'], true);
    $check('[no address section] the note is stored', (string) $db->setQuery(
        "SELECT note FROM `{$p}alfa_orders` WHERE id = " . $guest['order'],
    )->loadResult(), 'inline ' . $run);
    $check('[no address section] BOTH POINTERS ARE UNCHANGED', $pointers($guest['order']), [$guest['address'], $guest['invoice']]);
    $check('[no address section] THE GUEST\'S INVOICE RECORD STILL EXISTS', $recordExists($guest['invoice']), true);

    // 2. The status dropdown — the same route, a different column.
    $moved = $withInvoice('Inline Status ' . $run);
    $statusMove = $save($moved['order'], OrderModel::filterInlineOrderData(['id_order_status' => $issuing]));
    $check('[no address section] a list status change saves', $statusMove['ok'], true);
    $check('[no address section] the status moved', OrderModel::persistedStatus($moved['order']), $issuing);
    $check('[no address section] a status change leaves both pointers alone', $pointers($moved['order']), [$moved['address'], $moved['invoice']]);
    $check('[no address section] and the invoice record survives it', $recordExists($moved['invoice']), true);

    // 3. A member's order, whose separate invoice record belongs to the account.
    $member = $withInvoice('Inline Member ' . $run, $actorId);
    $memberNote = $save($member['order'], OrderModel::filterInlineOrderData(['note' => 'member ' . $run]));
    $check('[no address section] a member inline note saves', $memberNote['ok'], true);
    $check('[no address section] a member\'s pointers are unchanged', $pointers($member['order']), [$member['address'], $member['invoice']]);

    // 4. CONTROL — the edit form with "different details" UNTICKED still means
    //    "invoice to the delivery address". The fix must not reach this.
    $unticked = $withInvoice('Form Unticked ' . $run);
    $untickedSave = $save($unticked['order'], [], ['name' => 'Form Unticked ' . $run, 'email' => 'unticked.' . $run . '@example.test']);
    [$untickedDelivery, $untickedInvoice] = $pointers($unticked['order']);
    $check('[control: unticked form] the save succeeds', $untickedSave['ok'], true);
    $check('[control: unticked form] the invoice pointer follows the delivery record', $untickedInvoice, $untickedDelivery);
    $check('[control: unticked form] the superseded guest invoice record is discarded', $recordExists($unticked['invoice']), false);

    // 5. CONTROL — the edit form WITH a billing section keeps a distinct invoice.
    $billed = $withInvoice('Form Billing ' . $run);
    $app->getMessageQueue(true);
    $billedSubject = $model();
    $billedData = $billedSubject->prefillData($billed['order'], []);
    $billedData[FieldsHelper::FIELDS_KEY] = ['name' => 'Form Billing ' . $run, 'email' => 'billed.' . $run . '@example.test'];
    $billedData[FieldsHelper::BILLING_FIELDS_KEY] = ['name' => 'Billing Name ' . $run, 'email' => 'billing.' . $run . '@example.test'];
    $billedOk = (bool) $billedSubject->save($billedData);
    [$billedDelivery, $billedInvoice] = $pointers($billed['order']);
    $check('[control: billing section] the save succeeds', $billedOk, true);
    $check('[control: billing section] the invoice stays a record of its own', $billedInvoice !== $billedDelivery && $billedInvoice > 0, true);
    $check('[control: billing section] and it carries the submitted billing name', (string) $db->setQuery(
        "SELECT name FROM `{$p}alfa_user_info` WHERE id = " . $billedInvoice,
    )->loadResult(), 'Billing Name ' . $run);

    // ══ 8c. A NEW PAYMENT DOES NOT INHERIT THE ORDER'S INTERNAL NOTE ═══════
    // The payment form loads the ORDER row for its defaults — the currency, rate
    // and method a payment is taken in — and every column the two tables share by
    // name came with it: the order's internal note arrived as the new movement's
    // own "internal label". Nothing is persisted here; only the form is built, the
    // way the edit_payment view builds it.
    //
    // This suite points JPATH_COMPONENT at the site component (its other sections
    // need that), so the admin forms folder the back office resolves is registered
    // explicitly — the form itself is the production one.
    \Joomla\CMS\Form\Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

    $noted = $makeOrder('Payment Note ' . $run);
    $orderNote = 'order-internal ' . $run;
    $db->setQuery("UPDATE `{$p}alfa_orders` SET note = " . $db->quote($orderNote) . ' WHERE id = ' . $noted['order'])->execute();
    $orderCurrency = (int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = " . $noted['order'])->loadResult();

    $paymentForm = static function (int $orderId, int $paymentId = 0, array $data = []) use ($app, $model) {
        $app->getInput()->set('id', $paymentId);
        $app->getInput()->set('id_order', $orderId);
        $subject = $model();
        $subject->setState('order.id', $orderId);

        return $subject->getPaymentForm($data);
    };

    $check('[new payment] non-vacuous: the order carries an internal note and a currency', $orderCurrency > 0 && (string) $db->setQuery(
        "SELECT note FROM `{$p}alfa_orders` WHERE id = " . $noted['order'],
    )->loadResult() === $orderNote, true);

    $newPayment = $paymentForm($noted['order']);
    $check('[new payment] THE FORM DOES NOT INHERIT THE ORDER\'S INTERNAL NOTE', (string) $newPayment->getValue('note'), '');
    $check('[new payment] …but still defaults to the order\'s currency', (int) $newPayment->getValue('id_currency'), $orderCurrency);

    // An existing payment: the view hands the form that payment's own row.
    $existingPayment = $paymentForm($noted['order'], 987654321, [
        'id' => 987654321,
        'id_order' => $noted['order'],
        'note' => 'deposit ' . $run,
    ]);
    $check('[existing payment] the form shows the payment\'s own note', (string) $existingPayment->getValue('note'), 'deposit ' . $run);

    $app->getInput()->set('id', 0);
    $app->getInput()->set('id_order', 0);

    // ══ 8d. A LINE ON A SALES DOCUMENT CANNOT BE DELETED ═══════════════════
    // Deleting a whole order that has documents is refused; deleting ONE of its
    // lines was not. The document's line kept pointing at a row that no longer
    // existed, and every later credit naming it was refused for good ("order line
    // #X does not belong to order #Y"). The guard filters on NO status, so a
    // voided document blocks the delete too — its line is a permanent record.
    // OrderController::deleteOrderItem and the API's removeLine both call the
    // model method driven here; the API reads the refusal from the model error.
    $lineExists = static fn (int $lineId): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id = {$lineId}",
    )->loadResult();
    $firstLine = static fn (int $orderId): int => (int) $db->setQuery(
        "SELECT id FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id ASC",
        0,
        1,
    )->loadResult();
    $deleteLine = static function (int $lineId, int $orderId) use ($app, $model): array {
        $app->getMessageQueue(true);
        $subject = $model();
        $ok = (bool) $subject->deleteOrderItem($lineId, $orderId);

        return [
            'ok' => $ok,
            'messages' => array_map('strval', array_column($app->getMessageQueue(true), 'message')),
            'error' => (string) $subject->getError(),
        ];
    };

    // An issued document, through the real issuing status.
    $documented = $makeOrder('Line On Document ' . $run);
    $issued = $save($documented['order'], ['id_order_status' => $issuing]);
    $documentedLine = $firstLine($documented['order']);
    $holder = $db->setQuery(
        "SELECT d.id, d.doc_type, d.status, d.id_currency, d.number_formatted
           FROM `{$p}alfa_document_items` di
           INNER JOIN `{$p}alfa_documents` d ON d.id = di.id_document
          WHERE di.id_order_item = {$documentedLine}
          ORDER BY d.id ASC",
        0,
        1,
    )->loadObject();
    $holderName = $holder !== null ? ((string) $holder->number_formatted !== '' ? (string) $holder->number_formatted : '#' . (int) $holder->id) : '';
    $creditType = DocumentHelper::creditTypes()[0] ?? '';

    $check('[line on an issued document] non-vacuous: an issued document names the line, and a credit type exists', [
        $issued['ok'], $documentedLine > 0, $holder !== null && (int) $holder->status === DocumentHelper::STATUS_ISSUED, $creditType !== '',
    ], [true, true, true, true]);

    // The control's line is made NOW, while the documented line certainly exists
    // to copy — it must not depend on what the refused delete below does.
    $lineColumns = '`' . implode('`, `', array_diff(array_keys($db->getTableColumns('#__alfa_order_items', false)), ['id'])) . '`';
    $db->setQuery(
        "INSERT INTO `{$p}alfa_order_items` ({$lineColumns}) SELECT {$lineColumns} FROM `{$p}alfa_order_items` WHERE id = {$documentedLine}",
    )->execute();
    $looseLine = (int) $db->insertid();

    $refused = $deleteLine($documentedLine, $documented['order']);
    $check('[line on an issued document] THE DELETE IS REFUSED', $refused['ok'], false);
    $check('[line on an issued document] the line is still there', $lineExists($documentedLine), 1);
    $check('[line on an issued document] the document still points at a real line', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_document_items` di
          INNER JOIN `{$p}alfa_order_items` oi ON oi.id = di.id_order_item
          WHERE di.id_order_item = {$documentedLine}",
    )->loadResult() > 0, true);
    $check('[line on an issued document] a credit can still name the line', \array_key_exists(
        $documentedLine,
        DocumentHelper::remainingQuantities($documented['order'], $creditType),
    ), true);
    $check('[line on an issued document] the operator is told which document holds it', array_filter(
        $refused['messages'],
        static fn (string $message): bool => $holderName !== '' && str_contains($message, $holderName),
    ) !== [], true);
    $check('[line on an issued document] …and so is an API caller, through the model error', $holderName !== '' && str_contains($refused['error'], $holderName), true);

    // A VOIDED document holds its line just as firmly, and it is the status the
    // guard actually meets in production: voiding keeps the number and every
    // line, so the document names that order line for good. Issued and voided
    // through the real writers — nothing here hand-builds a document row.
    $voided = $makeOrder('Line On Voided ' . $run);
    $voidedLine = $firstLine($voided['order']);
    $save($voided['order'], ['id_order_status' => $issuing]);
    $voidedDoc = (int) $db->setQuery(
        "SELECT d.id
           FROM `{$p}alfa_document_items` di
           INNER JOIN `{$p}alfa_documents` d ON d.id = di.id_document
          WHERE di.id_order_item = {$voidedLine}
          ORDER BY d.id ASC",
        0,
        1,
    )->loadResult();

    // Guarded so a document that never issued reads as a red check below
    // rather than a fatal inside the void.
    if ($voidedDoc > 0) {
        DocumentIssuer::void(
            documentId: $voidedDoc,
            reason: 'order edit atomicity suite: the voided holder of a line',
            actorId: $actorId,
        );
    }

    $check('[line on a voided document] non-vacuous: a real issued document over the line was voided', [
        $voidedDoc > 0,
        (int) $db->setQuery("SELECT status FROM `{$p}alfa_documents` WHERE id = " . $voidedDoc)->loadResult(),
    ], [true, DocumentHelper::STATUS_VOIDED]);

    $refusedVoided = $deleteLine($voidedLine, $voided['order']);
    $check('[line on a voided document] THE DELETE IS REFUSED — a void preserves history, so the line it names stays', [$refusedVoided['ok'], $lineExists($voidedLine)], [false, 1]);

    // Control: on the same documented order, a line no document carries.
    $check('[control: a line on no document, same order] non-vacuous: the line exists', $looseLine > 0 && $lineExists($looseLine) === 1, true);
    $allowed = $deleteLine($looseLine, $documented['order']);
    $check('[control: a line on no document, same order] the delete goes through', [$allowed['ok'], $lineExists($looseLine)], [true, 0]);

    // ══ 8e. THE ORDER SCREENS SPEAK THE ADMIN LANGUAGE ═════════════════════
    // Several order-edit labels were English literals handed to Text::_(): a string
    // that is no language key translates to itself, so every language saw "Items",
    // "Add item", "Actions", "History", "All", "Details" and the history filter
    // names, and the modal return pages showed a bare "SUCCESS". The oracle is
    // Joomla's own language debug: a key it knows renders as **text**, a miss as
    // ??text??. The templates are the production ones, rendered headless.
    $debugLanguage = Factory::getContainer()->get(\Joomla\CMS\Language\LanguageFactoryInterface::class)->createLanguage('en-GB', true);

    foreach (['joomla', 'com_alfa'] as $extension) {
        $debugLanguage->load($extension, JPATH_ADMINISTRATOR);
    }

    $screen = $makeOrder('Screen Labels ' . $run);
    $screenModel = $model();
    $screenView = new class ($app) {
        public $order;
        public $form;
        public $activityLog = [];
        public $payment;
        public $shipment;
        public $orderItem;
        public $document;

        public function __construct(private $app)
        {
            $this->document = $app->getDocument();
        }

        public function escape($value): string
        {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        }

        public function getCurrentUser()
        {
            return $this->app->getIdentity();
        }

        public function getDocument()
        {
            return $this->document;
        }
    };
    $screenView->order = $screenModel->getItem($screen['order']);
    $screenView->form = $screenModel->getForm([], false);
    // One timeline entry with context, so the history tab renders its Details toggle.
    $screenView->activityLog = [(object) [
        'id' => 1, 'event' => 'order.edited', 'summary' => 'Screen labels ' . $run,
        'context' => json_encode(['note' => ['from' => 'a', 'to' => 'b']]),
        'created' => '2026-01-01 00:00:00', 'employee_name' => '', 'status_name' => '',
    ]];

    $renderInDebug = static function (string $template) use ($app, $screenView, $debugLanguage): string {
        $appLanguage = $app->getLanguage();
        $factoryLanguage = Factory::$language;
        $app->loadLanguage($debugLanguage);
        Factory::$language = $debugLanguage;
        ob_start();

        try {
            (\Closure::bind(function () use ($template): void {
                include JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/' . $template;
            }, $screenView, \get_class($screenView)))();
        } catch (\Throwable $e) {
            echo "\n!!RAISED " . \get_class($e) . ': ' . $e->getMessage() . '!!';
        } finally {
            $html = (string) ob_get_clean();
            $app->loadLanguage($appLanguage);
            Factory::$language = $factoryLanguage;
        }

        return $html;
    };
    // Both halves of a miss: an English literal handed to Text::_(), and a key the
    // screens use that the language file does not define.
    $screenKeys = [
        'COM_ALFA_ITEMS', 'COM_ALFA_ADD_ORDER_ITEM', 'COM_ALFA_ACTIONS', 'COM_ALFA_ORDER_HISTORY', 'JALL',
        'COM_ALFA_VIEW_DETAILS', 'COM_ALFA_ORDER_HISTORY_ENTITY_ORDER', 'COM_ALFA_PAYMENTS', 'COM_ALFA_SHIPMENTS',
    ];
    $missed = static function (string $html, array $labels) use ($screenKeys): array {
        preg_match_all('/\?\?([^?<>]{1,60})\?\?/u', $html, $found);

        return array_values(array_intersect(array_merge($labels, $screenKeys), array_unique($found[1])));
    };

    $itemsTab = $renderInDebug('edit_order_items.php');
    $check('[order screens] non-vacuous: the items tab rendered its table and add button', [
        str_contains($itemsTab, 'order-item-rows'), str_contains($itemsTab, 'addOrderItemModal'), str_contains($itemsTab, '!!RAISED'),
    ], [true, true, false]);
    $check('[order screens] THE ITEMS TAB HAS NO UNTRANSLATED LABEL', $missed($itemsTab, ['Items', 'Add item', 'Actions']), []);

    $historyTab = $renderInDebug('edit_history.php');
    $check('[order screens] non-vacuous: the history tab rendered its filters and a Details toggle', [
        // The toggle is an element carrying the tl-toggle class; the tab's script names the class too, so the attribute is read.
        str_contains($historyTab, 'tl-filter'), (bool) preg_match('/class="[^"]*\btl-toggle\b[^"]*"/', $historyTab), str_contains($historyTab, '!!RAISED'),
    ], [true, true, false]);
    $check('[order screens] THE HISTORY TAB HAS NO UNTRANSLATED LABEL', $missed($historyTab, ['History', 'All', 'Details', 'Order', 'Items', 'Payments', 'Shipments']), []);

    // ══ [CA-k1] A CREDIT'S SHIPPING AND FEE CHOICES READ AS A TABLE ═════════
    // w16-internal-audit-log A: the document.credit_charges event gets a
    // readable rendering. One synthetic entry: a fee whose label carries
    // markup, and an excluded parcel with its share of a shipping discount.
    $timeline = $screenView->activityLog;
    $screenView->activityLog = [(object) [
        'id' => 2, 'event' => 'document.credit_charges', 'summary' => 'Stored summary ' . $run,
        'context' => json_encode([
            'id_document' => 91, 'number' => 'CN-0091', 'id_corrects' => 90, 'corrected' => 'INV-0090',
            'currency' => 'EUR', 'scale' => 2,
            'entries' => [
                [
                    'line_type' => 'fee', 'id_source' => 7, 'label' => '<b>Fee</b>', 'decision' => 'selected',
                    'original' => '2.00', 'credited_before' => '0.00', 'remaining_before' => '2.00',
                    'credited_now' => '2.00', 'remaining_after' => '0.00', 'money_left' => '2.00', 'discount_shares' => [],
                ],
                [
                    'line_type' => 'shipping', 'id_source' => 8, 'label' => 'Parcel K1', 'decision' => 'excluded',
                    'original' => '12.40', 'credited_before' => '0.00', 'remaining_before' => '12.40',
                    'credited_now' => '0.00', 'remaining_after' => '12.40', 'money_left' => '8.68',
                    'discount_shares' => [['id_source' => 9, 'label' => 'FREESHIP', 'share' => '3.72']],
                ],
            ],
            'shipping_discounts' => [
                ['id_source' => 9, 'label' => 'FREESHIP', 'remaining_before' => '3.72', 'credited_now' => '0.00', 'remaining_after' => '3.72'],
            ],
        ]),
        'created' => '2026-01-01 00:00:00', 'employee_name' => '', 'status_name' => '',
    ]];

    try {
        $chargesTab = $renderInDebug('edit_history.php');
    } finally {
        $screenView->activityLog = $timeline;
    }

    preg_match_all('/\?\?([^?<>]{1,80})\?\?/u', $chargesTab, $unknown);
    $check('[CA-k1] ★ the credit\'s shipping and fee choices render as a table: every label translated, the fee\'s markup escaped, the parcel\'s discount share and the shipping discount stated in words, no raw JSON',
        [
            // The generic list prints the entries as JSON, escaped.
            'raw_json'   => preg_match('/\{(?:"|&quot;)line_type/', $chargesTab) === 1,
            'table'      => str_contains($chargesTab, 'credit-charges'),
            'raised'     => str_contains($chargesTab, '!!RAISED'),
            'summary'    => str_contains($chargesTab, '**Shipping and fee choices on CN-0091 (corrects INV-0090)**'),
            'labels'     => array_values(array_filter(
                ['Charge', 'Charged', 'Credited before', 'Available before', 'Choice', 'Credited now', 'Remaining after', 'Credited on this note', 'Not credited on this note'],
                static fn (string $label): bool => !str_contains($chargesTab, '**' . $label . '**'),
            )),
            'currency'   => str_contains($chargesTab, '**Amounts in EUR, tax included.**'),
            'untranslated' => array_values(array_unique($unknown[1])),
            'escaped'    => [str_contains($chargesTab, '&lt;b&gt;Fee&lt;/b&gt;'), str_contains($chargesTab, '<b>Fee</b>')],
            'share'      => str_contains($chargesTab, '**Its share of shipping discount FREESHIP: 3,72**'),
            'discount'   => str_contains($chargesTab, '**Shipping discount FREESHIP: 0,00 credited on this note, 3,72 remaining.**'),
        ],
        [
            'raw_json'   => false,
            'table'      => true,
            'raised'     => false,
            'summary'    => true,
            'labels'     => [],
            'currency'   => true,
            'untranslated' => [],
            'escaped'    => [true, false],
            'share'      => true,
            'discount'   => true,
        ]);

    foreach (['edit_payment_return.php', 'edit_order_item_return.php', 'edit_shipment_return.php'] as $returnPage) {
        $returned = $renderInDebug($returnPage);
        $check("[order screens] the {$returnPage} heading is a translated string, not a literal", (bool) preg_match('/<h3 class="mb-3">\*\*[^*<]+\*\*<\/h3>/u', $returned), true);
    }

    // The main tab strip and the two single-record modals need a full view to
    // render; their labels are held to the same rule in the source.
    foreach (['edit.php', 'edit_payment.php', 'edit_shipment.php'] as $template) {
        $check("[order screens] {$template} hands Text::_() no English literal", (bool) preg_match(
            "/Text::_\\('(History|Actions|Items|All|Details)'/",
            (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/order/' . $template),
        ), false);
    }

    // ══ 8e. A POST KEPT FOR ONE ORDER NEVER FILLS ANOTHER ORDER'S FORM ═════
    // Joomla keeps the order form's last post in com_alfa.edit.order.data after
    // a failed save and after every reload — and the order page reloads that
    // way after each modal action (issue, void, correction, payment). Orders are
    // also opened by direct link (the notification bell, the dashboard), which
    // runs no task that clears it. Found in the browser 2026-09-24: order B's
    // form then carried order A's id, address record and customer, and a Save
    // would have written them into A. The post refills only its own order.
    $postedA = $makeOrder('Posted A ' . $run);
    $shownB = $makeOrder('Shown B ' . $run);
    $nameColumn = \Alfa\Component\Alfa\Administrator\Helper\RoleRegistry::column(\Alfa\Component\Alfa\Administrator\Helper\RoleRegistry::NAME);
    $formFor = static function (int $orderId) use ($model, $app, $nameColumn): array {
        $app->getInput()->set('id', $orderId);
        $subject = $model();
        $subject->setState('order.id', $orderId);
        $form = $subject->getForm();

        return [
            'id'       => (int) $form->getValue('id'),
            'delivery' => (int) $form->getValue('id_address_delivery'),
            'name'     => (string) $form->getValue((string) $nameColumn, FieldsHelper::FIELDS_KEY),
        ];
    };
    // What order A's page posted to order.reload, as Joomla keeps it.
    $app->setUserState('com_alfa.edit.order.data', [
        'id'                     => $postedA['order'],
        'id_address_delivery'    => $postedA['address'],
        FieldsHelper::FIELDS_KEY => [(string) $nameColumn => 'Typed for A ' . $run],
    ]);

    $check('[kept post] ★ order B\'s form is order B\'s — its own id, address record and customer — never order A\'s kept post',
        $formFor($shownB['order']),
        ['id' => $shownB['order'], 'delivery' => $shownB['address'], 'name' => 'Shown B ' . $run]);

    $check('[kept post] the post still refills its OWN order: what the operator typed on A comes back on A',
        $formFor($postedA['order']),
        ['id' => $postedA['order'], 'delivery' => $postedA['address'], 'name' => 'Typed for A ' . $run]);

    $app->setUserState('com_alfa.edit.order.data', null);

    // ══ 9. H.4.1 IS STILL THE GATE ═════════════════════════════════════════
    $app->loadIdentity(new User(0));
    $denied = $save($fresh['order'], ['id_order_status' => $issuing]);
    $app->loadIdentity(new User($actorId));

    $check('an actor without the orders change-state permission still cannot move an order', $denied['ok'], false);
    $check('…and the order did not move', OrderModel::persistedStatus($fresh['order']), $plain);
} finally {
    // ── teardown, fixture-owned only ────────────────────────────────────────
    $db->setMonitor(null);

    foreach ($created['orders'] as $id) {
        foreach (['alfa_order_activity_log' => 'id_order', 'alfa_order_items' => 'id_order',
                  'alfa_order_downloads' => 'id_order', 'alfa_document_items' => 'id_document',
                  'alfa_order_payments' => 'id_order', 'alfa_order_shipments' => 'id_order',
                  'alfa_inventory_effect_outbox' => 'order_id'] as $table => $column) {
            if ($column === 'id_document') {
                continue;
            }

            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE `{$column}` = " . (int) $id)->execute();
        }

        foreach ($db->setQuery("SELECT id FROM `{$p}alfa_documents` WHERE id_order = " . (int) $id)->loadColumn() as $docId) {
            $db->setQuery("DELETE FROM `{$p}alfa_document_items` WHERE id_document = " . (int) $docId)->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_document_taxes` WHERE id_document = " . (int) $docId)->execute();

            // A void journals its reverse_restore operation even when there is
            // nothing to reverse, and that row is sourced on the DOCUMENT — the
            // order-sourced sweep below would never see it.
            $db->setQuery(
                "DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'document' AND source_id = " . (int) $docId,
            )->execute();
            $db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id = " . (int) $docId)->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = " . (int) $id)->execute();

        // Two surfaces raise a backend notice that names the order: a transition
        // that could not issue, and an activity record that could not be
        // written — this suite provokes both on purpose. Both key grammars are
        // order-first, so this removes its own notices and nobody else's.
        $db->setQuery(
            "DELETE FROM `{$p}alfa_notifications` WHERE "
            . $db->quoteName('dedup_key') . ' LIKE ' . $db->quote('documents.autoissue.' . (int) $id . '.%')
            . ' OR ' . $db->quoteName('dedup_key') . ' = ' . $db->quote('orders.activitylog.' . (int) $id),
        )->execute();

        // The work the order's changes owed after their commit, with the order.
        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . (int) $id)->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . (int) $id)->execute();
    }

    // Address rows: only those this suite created, and only while nothing
    // points at them.
    foreach ($created['userinfo'] as $id) {
        $db->setQuery(
            "DELETE FROM `{$p}alfa_user_info` WHERE id = " . (int) $id
            . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orders` o
                 WHERE o.id_address_delivery = " . (int) $id . " OR o.id_address_invoice = " . (int) $id . ')',
        )->execute();
    }

    // Rows the forks minted are this suite's too. 2026-10-05: they are read off by
    // this run's tag, which every name and email the run writes carries (and only
    // above the mark taken before it started, and only while nothing references
    // them), and deleted by their ids: never every new row above the mark, which
    // takes rows other sessions write meanwhile.
    $forked = array_values(array_filter(array_map('intval', $db->setQuery(
        "SELECT id FROM `{$p}alfa_user_info` WHERE id > " . (int) $marks['alfa_user_info']
        . ' AND (name LIKE ' . $db->quote('%' . $run . '%') . ' OR email LIKE ' . $db->quote('%' . $run . '%') . ')'
        . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_orders` o
             WHERE o.id_address_delivery = `{$p}alfa_user_info`.id OR o.id_address_invoice = `{$p}alfa_user_info`.id)
           AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_cart` c
             WHERE c.id_user_info_delivery = `{$p}alfa_user_info`.id OR c.id_user_info_invoice = `{$p}alfa_user_info`.id)",
    )->loadColumn() ?: []), static fn (int $id): bool => $id > 0));

    if ($forked !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $forked) . ')')->execute();
    }

    foreach ($created['statuses'] as $id) {
        $db->setQuery("DELETE FROM `{$p}alfa_orders_statuses` WHERE id = " . (int) $id)->execute();
    }

    $app->loadIdentity(new User(0));

    foreach ($created['users'] as $id) {
        $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = " . (int) $id)->execute();
        $db->setQuery("DELETE FROM `{$p}users` WHERE id = " . (int) $id)->execute();
    }

    $restore = json_decode((string) $db->setQuery(
        "SELECT rules FROM `{$p}assets` WHERE id = " . (int) $asset['id'],
    )->loadResult(), true) ?: [];

    foreach (['alfa.orders.edit', 'alfa.orders.edit.state', 'alfa.documents.edit.state'] as $action) {
        foreach ($created['groups'] as $groupId) {
            unset($restore[$action][(string) $groupId]);
        }

        if (($restore[$action] ?? null) === []) {
            unset($restore[$action]);
        }
    }

    // Byte for byte when nothing else changed meanwhile: json_encode() would turn an
    // empty '{}' into '[]'. Otherwise objects, the shape Joomla's Rules writes.
    $restoredJson = $restore == (json_decode($rulesBefore, true) ?: []) ? $rulesBefore : json_encode($restore, JSON_FORCE_OBJECT);

    ProcessSeam::update('assets', ['rules' => $restoredJson], ['id' => (int) $asset['id']]);

    foreach ($created['groups'] as $id) {
        $db->setQuery("DELETE FROM `{$p}usergroups` WHERE id = " . (int) $id)->execute();
    }

    \Joomla\CMS\Access\Access::clearStatics();

    $check('the component asset rules are exactly as they were',
        json_decode((string) $db->setQuery(
            "SELECT rules FROM `{$p}assets` WHERE id = " . (int) $asset['id'],
        )->loadResult(), true) ?: [], json_decode($rulesBefore, true) ?: []);

    foreach ($created['series'] as $id) {
        $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id = " . (int) $id)->execute();
    }

    $fx->teardown();

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $delayedSince);

    echo '  fixture ids: items=', implode(',', $fx->createdItemIds()), '; token=', $fx->token(), '; orders=', implode(',', array_unique(array_map('intval', (array) ($created['orders'])))), '; user_info=', implode(',', array_unique(array_map('intval', (array) ($created['userinfo'])))), '; users=', implode(',', array_unique(array_map('intval', (array) ($created['users'])))), '; statuses=', implode(',', array_unique(array_map('intval', (array) ($created['statuses'])))), '; series=', implode(',', array_unique(array_map('intval', (array) ($created['series'])))), '; seam_groups=', implode(',', array_unique(array_map('intval', (array) ($created['groups'])))), "\n";

    $residue = [];

    foreach (['alfa_documents', 'alfa_order_activity_log', 'alfa_user_info', 'alfa_inventory_operations',
              'alfa_notifications'] as $table) {
        $left = $since($table);

        if ($left !== 0) {
            $residue[$table] = $left;
        }
    }

    $check('the suite left nothing of its own behind', $residue, []);
    $check('no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $created['orders']), []);
    $check('no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $delayedSince), []);
}

$check('[SH2] no shop row was changed: what this run needed otherwise lived in this process only', ProcessSeam::untouched(), []);

echo "\n", "order edit atomicity: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

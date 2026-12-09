<?php

/**
 * STOCK MOVEMENTS THAT NEVER HAPPENED — FOUND BY THE BELL, FIXED FROM TOOLS.
 *
 * An order status change or an issued document records the stock movement it owes in
 * #__alfa_inventory_effect_outbox and applies it in the same request. If that fails, or
 * the request is cut off, the movement stays owed. A scheduled task used to be the only
 * thing that finished it — one no merchant would ever set up. It is replaced by:
 *
 *   - a notice, raised where the failure happens (order / document) or, for a request
 *     that died and could not warn about itself, by the notification bell's fetch;
 *   - a Tools action, "Apply outstanding stock movements", that applies what is owed
 *     and retires the warnings once nothing is.
 *
 * Driven for real: fixture obligations are inserted, the notice check and the tool run
 * through the paths the bell and a tool caller use (its plan, then its steps), and the outcome is read back.
 * The outbox and the notifications are this process's own copies
 * (tests/harness/ProcessSeam.php), and every obligation the shop owes is taken out of
 * the copy before the first fixture: the tool can drain only what this run made, and
 * the movement it applies is owed by an order of the run's own on a product of its
 * own, with stock of its own at a location of its own (tests/harness/OwnProduct.php).
 * No obligation or notice of the shop's is ever read as owed, applied or rewritten.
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
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\ToolRegistry;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockEffectsDrainJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

// 2026-10-02 (HYGIENE-2 H8): the session this run starts leaves a row in the
// session table, which no census counts. It is removed when the run ends.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));

$pass = 0;
$fail = 0;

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

echo "Stock movements that never happened\n", str_repeat('=', 70), "\n\n";

$db = $container->get('DatabaseDriver');
$p  = $db->getPrefix();

// 2026-10-06 (SUITE-HAZARD-3): the tool drains every obligation it finds, and the
// suite used to run it on the shop's own outbox, guarded only by a count taken
// before. Now the outbox and the notifications are this process's copies, emptied of
// every obligation the shop owes; the run's own order, product, stock and location
// are recorded and removed by id, and its mail stays in this process.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
MailOff::engage();
ProcessSeam::engage($db, 'alfa_inventory_effect_outbox', 'alfa_notifications');
$shopOwes = array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_inventory_effect_outbox` WHERE status <> " . $db->quote(InventoryEffectOutbox::STATUS_APPLIED),
)->loadColumn() ?: []);

if ($shopOwes !== []) {
    ProcessSeam::delete('alfa_inventory_effect_outbox', ['id' => $shopOwes]);
}

$outboxIds = [];
$run = bin2hex(random_bytes(3));
$ownOrder = 0;
$ownAddress = 0;
$ownLocation = 0;
// The stock drain job the tool's plan made, when it joined none that waited, and the runner's record of its last tick
// as it was before the tool's steps ticked and as those steps left it: the run's own, put back by the teardown.
$ownDrainJob = 0;
$lastTick = static fn (): ?string => ($value = $db->setQuery(
    "SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote(Runner::META_LAST_TICK),
)->loadResult()) === null ? null : (string) $value;
$lastTickFound = $lastTick();
$lastTickRun = $lastTickFound;
// When the run began, before its first fixture: a committed write (the run's order, its product) can owe one of the
// shop's checks a delayed run that no id of the run names, and the teardown below withdraws those owed since then.
$since = DelayedRuns::since(db: $db);

// Every notice this suite can create, retire or sweep — restored exactly afterwards.
$noticeScope = '(' . $db->quoteName('dedup_key') . ' LIKE ' . $db->quote(InventoryEffectOutbox::ORDER_NOTICE_PREFIX . '%')
    . ' OR ' . $db->quoteName('dedup_key') . ' LIKE ' . $db->quote(InventoryEffectOutbox::DOCUMENT_NOTICE_PREFIX . '%')
    . ' OR ' . $db->quoteName('dedup_key') . ' = ' . $db->quote(InventoryEffectOutbox::NOTICE_STRANDED) . ')';
$noticeSnapshot = null;

$row = static function (int $id) use ($db, $p): ?object {
    return $db->setQuery("SELECT * FROM `{$p}alfa_inventory_effect_outbox` WHERE id = {$id}")->loadObject() ?: null;
};
$notice = static function (string $key) use ($db, $p): ?object {
    return $db->setQuery("SELECT * FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key))->loadObject() ?: null;
};

try {
    // ── A. NEVER DRAIN WHAT THIS SUITE DOES NOT OWN ─────────────────────────
    // Re-authored 2026-10-06 (SUITE-HAZARD-3): the suite refused to run while the
    // shop owed a movement, and a movement the shop recorded after that check
    // would still have been drained with the run's own. The shop's obligations
    // are out of this process's copy (above), so the run goes ahead whatever the
    // shop owes and the tool cannot reach one of them; [SH] proves them untouched.
    $baseline = InventoryEffectOutbox::outstandingCount();
    check('A0. nothing the shop owes is owed in this process: the tool can reach only what this run makes', $baseline, 0);

    if ($baseline !== 0) {
        throw new RuntimeException('real outstanding stock movements exist; refusing to run a global drain over them');
    }

    $noticeSnapshot = $db->setQuery("SELECT * FROM `{$p}alfa_notifications` WHERE {$noticeScope}")->loadAssocList();

    // The movement the tool can apply: owed by an order of this run's own, whose one
    // line is a product of its own with stock at a location of its own. The order is
    // placed without its stock claim; the obligation below is what applies it.
    $shopItem = (int) $db->setQuery(
        "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1"
        . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_item_combinations` c WHERE c.item_id = i.id)"
        . " AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id AND pr.usergroup_id = 0)"
        . ' ORDER BY i.id LIMIT 1',
    )->loadResult();
    // The order stands in a quiet status of the run's own that claims its goods from stock as the shop's working
    // statuses do (tests/harness/OwnStatuses.php), in this process's copies of the status tables.
    $quietStatus = OwnStatuses::make($db, 'stock-effects-tool quiet');

    if ($shopItem <= 0 || $quietStatus <= 0) {
        throw new RuntimeException("precondition: a variant-free priced product #{$shopItem} and a quiet physical-claim status #{$quietStatus}");
    }

    $ownItem = OwnProduct::copyOf($db, $shopItem, 'SEFX' . strtoupper($run), stock: 5.0);
    $ownLocation = (int) (OwnProduct::locations()[0] ?? 0);
    $address = (object) [
        'id_user' => 0,
        'name'    => 'Stock effects ' . $run,
        'email'   => 'stock.effects.' . $run . '@example.test',
    ];
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $ownAddress = FixtureIds::id('alfa_user_info', (int) ($address->id ?? 0));

    if ($ownAddress <= 0) {
        throw new RuntimeException('the run\'s own address was not written');
    }

    $ownOrder = FixtureIds::id('alfa_orders', (int) \Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator::create(draft: [
        'id_user'             => 0,
        'customer_name'       => (string) $address->name,
        'customer_email'      => (string) $address->email,
        'customer_is_guest'   => 1,
        'id_order_status'     => $quietStatus,
        'id_address_delivery' => $ownAddress,
        'id_address_invoice'  => $ownAddress,
        'source'              => 'admin',
        'created_by'          => 0,
        'actor_name'          => 'Stock effects tool suite',
        'deduct_stock'        => false,
        'lines'               => [[
            'id_item'             => $ownItem,
            'quantity'            => 1,
            'name'                => json_encode(['en_gb' => 'Stock effects line'], JSON_UNESCAPED_UNICODE),
            'sku'                 => 'SEFX-' . $ownItem,
            'total_price_tax_excl' => 10.0,
            'total_price_tax_incl' => 10.0,
            'tax_rate'            => 0.0,
        ]],
    ])->orderId);

    if ($ownOrder <= 0) {
        throw new RuntimeException('the run\'s own order was not placed');
    }

    $ownLedger = static fn (): array => [
        'taken' => array_map('floatval', $db->setQuery(
            "SELECT location_id, SUM(qty_change) AS taken FROM `{$p}alfa_inventory_movements`"
            . " WHERE source_type = 'order' AND source_id = {$ownOrder} GROUP BY location_id",
        )->loadAssocList('location_id', 'taken') ?: []),
        'shelf' => (float) $db->setQuery(
            "SELECT quantity FROM `{$p}alfa_inventory_stock` WHERE item_id = {$ownItem} AND location_id = {$ownLocation}",
        )->loadResult(),
        'elsewhere' => (int) $db->setQuery(
            "SELECT (SELECT COUNT(*) FROM `{$p}alfa_inventory_stock` WHERE item_id = {$ownItem} AND location_id <> {$ownLocation})"
            . " + (SELECT COUNT(*) FROM `{$p}alfa_inventory_movements` WHERE item_id = {$ownItem} AND location_id <> {$ownLocation})"
            . " + (SELECT COUNT(*) FROM `{$p}alfa_inventory_reservations` WHERE item_id = {$ownItem} AND location_id <> {$ownLocation})",
        )->loadResult(),
    ];
    check('A1. the run\'s own order is placed without its stock: its product holds 5 at the run\'s own location, nothing taken',
        $ownLedger(), ['taken' => [], 'shelf' => 5.0, 'elsewhere' => 0]);

    $now   = gmdate('Y-m-d H:i:s');
    $old   = gmdate('Y-m-d H:i:s', time() - 3600);
    $ghost = 900000 + (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_orders`")->loadResult();

    $insert = static function (array $fields) use ($db, &$outboxIds, $old): int {
        $object = (object) ($fields + [
            'order_id' => 0, 'payload' => '', 'status' => 'pending', 'attempts' => 0,
            'last_error' => '', 'created' => $old, 'modified' => $old,
        ]);
        $db->insertObject('#__alfa_inventory_effect_outbox', $object, 'id');
        $outboxIds[] = (int) $object->id;

        return (int) $object->id;
    };
    $drop = static function (int $id) use ($db, $p): void {
        $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE id = {$id}")->execute();
    };

    // ── B. WHAT COUNTS AS OWED ───────────────────────────────────────────────
    $applied = $insert(['source_type' => 'suite_probe', 'source_id' => 910001, 'status' => 'applied', 'attempts' => 1]);
    $claimed = $insert(['source_type' => 'suite_probe', 'source_id' => 910002, 'status' => 'claimed',
        'claim_token' => 'suite', 'claimed_at' => $now, 'attempts' => 1]);

    check('B1. an applied movement, and one a live request is applying, are not owed',
        InventoryEffectOutbox::outstandingCount(), 0);

    $db->setQuery("UPDATE `{$p}alfa_inventory_effect_outbox` SET claimed_at = " . $db->quote($old) . " WHERE id = {$claimed}")->execute();
    check('B2. a claim left behind by a request that died is owed again', InventoryEffectOutbox::outstandingCount(), 1);
    check('B3. and it is stranded — nobody is working on it', \count(InventoryEffectOutbox::strandedRows()), 1);

    $drop($applied);
    $drop($claimed);

    $fresh = $insert(['source_type' => 'suite_probe', 'source_id' => 910005, 'created' => $now, 'modified' => $now]);
    check('B4. a movement recorded a moment ago is owed', InventoryEffectOutbox::outstandingCount(), 1);
    check('B5. but not stranded — its request is still running', InventoryEffectOutbox::strandedRows(), []);
    $drop($fresh);

    // ── C/D. A CUT-OFF REQUEST CANNOT WARN; THE BELL'S CHECK DOES ───────────
    $poison = $insert(['source_type' => 'suite_probe', 'source_id' => 910003, 'order_id' => $ghost]);
    $good   = $insert(['source_type' => 'order_claim', 'source_id' => $ownOrder, 'order_id' => $ownOrder, 'payload' => '1']);

    check('C0. two movements are owed', InventoryEffectOutbox::outstandingCount(), 2);
    check('C0b. and both are rows of this process\'s copy: numbered from the run\'s own range, so the shop\'s outbox never holds them',
        [$poison > ProcessSeam::base(), $good > ProcessSeam::base()], [true, true]);

    InventoryEffectOutbox::doSyncNotice();
    $stranded = $notice(InventoryEffectOutbox::NOTICE_STRANDED);

    check('D1. the check raises one notice for movements nothing announced',
        $stranded !== null && $stranded->dismissed === null, true);
    // A notice keeps its words in the shop's default administrator language, with its key
    // and count, and each reader reads it in his own language.
    check('D2. saying how many',
        [(string) ($stranded->message ?? ''), $stranded !== null ? NotificationText::message(row: $stranded) : ''],
        [NotificationText::snapshot(text: NotificationText::of('COM_ALFA_NOTIFY_STOCK_STRANDED_MSG', 2)), Text::sprintf('COM_ALFA_NOTIFY_STOCK_STRANDED_MSG', 2)]);
    check('D3. only users who may open Tools see it', (string) ($stranded->view_access ?? ''), 'alfa.tools');
    check('D4. or use its link', (string) ($stranded->url_access ?? ''), 'alfa.tools');
    check('D5. which opens the Background screen', (string) ($stranded->url ?? ''), 'index.php?option=com_alfa&view=tasks');

    // ── E. THE TOOL, RUN THROUGH ITS PLAN AND ITS STEPS ──────────────────────
    // The plan queues the stock drain job (or joins the one waiting); each step works that job.
    $drainBefore = Runner::latestJob(scopeKey: StockEffectsDrainJob::NAME);
    $plan = ToolRegistry::execute(actionId: 'inventory.effects', planning: true);
    $drainPlanned = Runner::latestJob(scopeKey: StockEffectsDrainJob::NAME);

    if ($drainPlanned !== null && $drainPlanned['id'] !== ($drainBefore['id'] ?? 0)) {
        $ownDrainJob = $drainPlanned['id'];
    }
    check('E1. the plan counts what is owed', [$plan->getError(), $plan->getTotal()], ['', 2]);

    $offset = 0;
    $rounds = 0;

    do {
        $chunk = ToolRegistry::execute(actionId: 'inventory.effects', offset: $offset);
        $lastTickRun = $lastTick();
        $rounds++;
        $next = $chunk->getNextOffset();

        if ($next === null || $chunk->getError() !== '') {
            break;
        }

        $offset = $next;
    } while ($rounds < 20);

    check('E2. the run ends by itself — a movement that keeps failing does not loop', $rounds < 20, true);
    check('E3. without an error', $chunk->getError(), '');
    check('E4. the movement that could be applied is applied', (string) ($row($good)->status ?? ''), 'applied');
    check('E4b. it moved the run\'s own stock and nothing else: one unit of its own product taken at its own location',
        $ownLedger(), ['taken' => [$ownLocation => -1.0], 'shelf' => 4.0, 'elsewhere' => 0]);
    check('E5. the one that cannot stays owed, marked failed', (string) ($row($poison)->status ?? ''), 'failed');
    // Refused obligations are never drained and are not the suite's to clear:
    // the tool reports every one on record after what is still owed.
    $refused = InventoryEffectOutbox::refusedCount();
    check('E6. and the tool says what is still owed', $chunk->getMessage(),
        Text::sprintf('COM_ALFA_TOOLS_STOCK_EFFECTS_REMAINING', 1)
        . ($refused > 0 ? ' ' . Text::sprintf('COM_ALFA_TOOLS_STOCK_EFFECTS_REFUSED', $refused) : ''));
    // The movement that just failed waits for its next try, so a drain would not take it now
    // (outstandingCount()); it is still owed, and owedCount() is what staff are told.
    check('E7. owed is now exactly that one', InventoryEffectOutbox::owedCount(), 1);

    // ── F. THE NOTICE FOLLOWS THE CONDITION ─────────────────────────────────
    $stranded = $notice(InventoryEffectOutbox::NOTICE_STRANDED);
    // `?? 'gone'` would read a standing notice's NULL `dismissed` as missing — test the row.
    check('F1. while something is still owed the notice stands, with the new count',
        [
            $stranded !== null && $stranded->dismissed === null,
            (string) ($stranded->message ?? ''),
            $stranded !== null ? NotificationText::message(row: $stranded) : '',
        ],
        [
            true,
            NotificationText::snapshot(text: NotificationText::of('COM_ALFA_NOTIFY_STOCK_STRANDED_MSG', 1)),
            Text::sprintf('COM_ALFA_NOTIFY_STOCK_STRANDED_MSG', 1),
        ]);

    $drop($poison);
    InventoryEffectOutbox::doSyncNotice();
    check('F2. and retracts itself once nothing is owed',
        NotificationHelper::isOpen(dedupKey: InventoryEffectOutbox::NOTICE_STRANDED), false);

    // A RETIRED WARNING MUST SPEAK AGAIN. push() on an archived row only updates it unless
    // told to re-open it — without that, the second outage in a shop's life is silent.
    $again = $insert(['source_type' => 'suite_probe', 'source_id' => 910006]);
    InventoryEffectOutbox::doSyncNotice();
    check('F3. when owed movements come back, the retired notice opens again',
        NotificationHelper::isOpen(dedupKey: InventoryEffectOutbox::NOTICE_STRANDED), true);

    $drop($again);
    InventoryEffectOutbox::doSyncNotice();
    check('F4. and retires again once they are gone',
        NotificationHelper::isOpen(dedupKey: InventoryEffectOutbox::NOTICE_STRANDED), false);

    // ── G. A WARNING WHOSE MOVEMENT IS NO LONGER OWED IS RETIRED ─────────────
    $documentId = 910004;
    $owedDoc    = $insert(['source_type' => 'document', 'source_id' => $documentId, 'order_id' => $ghost + 1, 'status' => 'failed']);

    $orderKey    = InventoryEffectOutbox::orderNoticeKey($ownOrder);
    $documentKey = InventoryEffectOutbox::documentNoticeKey($documentId);
    NotificationHelper::push($orderKey, 'suite', ['message' => 'suite']);
    NotificationHelper::push($documentKey, 'suite', ['message' => 'suite']);

    InventoryEffectOutbox::retireSettledNotices();
    check('G1. an order warning whose movement was applied is retired', NotificationHelper::isOpen(dedupKey: $orderKey), false);
    check('G2. a document warning whose movement is still owed stays', NotificationHelper::isOpen(dedupKey: $documentKey), true);

    // ── H. NOTHING IS ANNOUNCED TWICE ───────────────────────────────────────
    InventoryEffectOutbox::doSyncNotice();
    check('H1. a failed movement that already has its own warning adds no second notice',
        NotificationHelper::isOpen(dedupKey: InventoryEffectOutbox::NOTICE_STRANDED), false);

    $drop($owedDoc);
    InventoryEffectOutbox::retireSettledNotices();
    check('H2. and that warning retires once the movement is no longer owed',
        NotificationHelper::isOpen(dedupKey: $documentKey), false);

    // ── I. WHERE THE MERCHANT FINDS IT, AND WHERE THE CHECK RUNS ─────────────
    $options = InventoryEffectOutbox::noticeOptions('m');
    check('I1. every stock notice is gated on Tools, links to the Background screen, and re-opens on a new failure',
        [$options['view']['action'], $options['link']['action'], $options['url'], $options['severity'], $options['constant'] ?? false],
        ['alfa.tools', 'alfa.tools', 'index.php?option=com_alfa&view=tasks', 'warning', true]);

    $provider = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Tools/CoreToolProvider.php');
    check('I2. the tool sits on the Background screen, writes, and runs in chunks',
        (bool) preg_match("/add\\(self::ID, 'inventory\\.effects'[\\s\\S]{0,300}?->mutating\\(\\)[\\s\\S]{0,200}?meta\\('surface', 'background'\\)[\\s\\S]{0,80}?meta\\('chunked', true\\)/", $provider), true);

    check('I3. the bell fetch is what checks — no scheduler',
        str_contains(SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Controller/NotificationsController.php'),
            'InventoryEffectOutbox::syncNotice()'), true);

    // ── J. NOTHING STILL PROMISES A RETRY THAT DOES NOT EXIST ───────────────
    $transition = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/Transition.php');
    $issuer     = SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Document/DocumentIssuer.php');

    check('J1. the order notice no longer says it retries automatically',
        [str_contains($transition, 'retried automatically'), str_contains($transition, 'the worker finishes it')], [false, false]);
    check('J2. the order notice is the shared, gated one', str_contains($transition, 'InventoryEffectOutbox::noticeOptions('), true);
    check('J3. a document reads the drain summary — drain() does not throw on a failed movement',
        str_contains($issuer, "\$drained['failed']"), true);
    check('J4. and raises the shared notice, promising no worker',
        [str_contains($issuer, 'InventoryEffectOutbox::noticeOptions('), str_contains($issuer, 'the worker will finish it')], [true, false]);

    // ── K. THE SCHEDULED TASK IS GONE, NOT MERELY DISABLED ──────────────────
    check('K1. no task plugin for stock effects is on disk',
        [is_dir(JPATH_PLUGINS . '/task/alfainventoryeffects'),
         is_file(JPATH_ADMINISTRATOR . '/language/en-GB/plg_task_alfainventoryeffects.ini'),
         is_file(JPATH_ADMINISTRATOR . '/language/en-GB/plg_task_alfainventoryeffects.sys.ini')],
        [false, false, false]);
    check('K2. nor installed', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}extensions` WHERE type = 'plugin' AND folder = 'task' AND element = 'alfainventoryeffects'",
    )->loadResult(), 0);
    check('K3. nor scheduled', (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}scheduler_tasks` WHERE type LIKE 'alfainventoryeffects.%'",
    )->loadResult(), 0);
} catch (\Throwable $e) {
    $fail++;
    echo '  FAIL the suite itself raised ', $e::class, ': ', $e->getMessage(), ' @ ', $e->getFile(), ':', $e->getLine(), "\n";
} finally {
    try {
        foreach (array_unique($outboxIds) as $id) {
            $db->setQuery("DELETE FROM `{$p}alfa_inventory_effect_outbox` WHERE id = " . (int) $id)->execute();
        }

        if ($noticeSnapshot !== null) {
            $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE {$noticeScope}")->execute();

            foreach ($noticeSnapshot as $saved) {
                $object = (object) $saved;
                $db->insertObject('#__alfa_notifications', $object);
            }

            $after = $db->setQuery("SELECT * FROM `{$p}alfa_notifications` WHERE {$noticeScope} ORDER BY id")->loadAssocList();
            usort($noticeSnapshot, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
            check('restored: the stock notices are exactly as they were', $after, $noticeSnapshot);
        }

        check('restored: no fixture movement is left in the outbox',
            (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE source_type = 'suite_probe'"
                . " OR (source_type = 'document' AND source_id = 910004)")->loadResult(), 0);

        // The run's own order and address by their recorded ids, then its own product,
        // stock and location; a non-positive id addresses nothing and is skipped.
        if ($ownOrder > 0) {
            foreach (['alfa_order_downloads', 'alfa_order_shipment_items', 'alfa_order_item_fields', 'alfa_order_items',
                'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule',
                'alfa_order_contributions'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order = {$ownOrder}")->execute();
            }

            foreach (['alfa_inventory_movements', 'alfa_inventory_reservations', 'alfa_inventory_operations'] as $table) {
                $db->setQuery("DELETE FROM `{$p}{$table}` WHERE source_type = 'order' AND source_id = {$ownOrder}")->execute();
            }

            // The work the order's placement and changes owed after their commit, in any state, goes with the order.
            OrderTasks::remove(db: $db, orderIds: [$ownOrder]);
            $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = {$ownOrder}")->execute();
        }

        if ($ownAddress > 0) {
            $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id = {$ownAddress}")->execute();
        }

        // The drain job the plan made, by its id, whatever state its steps left it in; a job the plan joined is the
        // shop's and stays.
        if ($ownDrainJob > 0) {
            $db->setQuery(
                "DELETE FROM `{$p}alfa_tasks` WHERE id = {$ownDrainJob} AND type = 'job' AND handler = " . $db->quote(StockEffectsDrainJob::NAME),
            )->execute();
        }

        // The runner's last tick as found, while the record is still the one the tool's steps wrote: a tick of the
        // shop's own since then is left as it is.
        if ($lastTickRun !== $lastTickFound && $lastTick() === $lastTickRun) {
            $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(Runner::META_LAST_TICK))->execute();

            if ($lastTickFound !== null) {
                $db->setQuery(
                    "INSERT INTO `{$p}alfa_meta` (name, value) VALUES (" . $db->quote(Runner::META_LAST_TICK) . ', ' . $db->quote($lastTickFound) . ')',
                )->execute();
            }
        }

        check('restored: the run\'s own order, its tasks, product, stock and location are gone, and the inventory is exactly as found',
            [
                $ownOrder > 0 ? (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$ownOrder}")->loadResult() : 0,
                OrderTasks::left(db: $db, orderIds: [$ownOrder]),
                OwnProduct::cleanup($db),
                OwnProduct::asFound(),
            ],
            [0, [], [], []]);
        check('[SH] no shop row changed: the shop\'s obligations and notices were never drained, read as owed or rewritten, and the run\'s status lived in this process only',
            ProcessSeam::untouched(), []);
    } finally {
        // The delayed runs of the shop's checks that the run's committed writes owed and that have not started: last,
        // after every write above, and even when one of them failed.
        DelayedRuns::withdraw(db: $db, since: $since);
    }

    check('restored: no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
}

echo "\nstock effects tool: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

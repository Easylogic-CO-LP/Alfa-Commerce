<?php

/**
 * THE ORDERS' RECONCILIATION FILTERS READ A STORED RESULT: ITS JOB JUDGES EVERY ORDER IN BATCHES WITH THE CLASS THE
 * ORDER SCREEN ASKS, THE LIST, THE TILE AND THE BELL READ WHAT IT KEPT, AND A WRITE OF AN ORDER'S FACTS MARKS IT.
 *
 *   RC1  ★ the job is core's, under its name, light, once a day, labelled for staff, and an ask that comes once its
 *        run has started (a change of an order's facts, Check again) runs it once more from the start when that run
 *        ends;
 *   RC2  ★ never run: no result, nothing to act on, the filters list nothing and the list says the orders have not
 *        been checked;
 *   RC3  ★ the job, run chunk by chunk in this process (seven orders a chunk), keeps exactly the orders the facts call
 *        broken (and those that name no currency) and the overpaid ones, as ReconciliationFacts judges every order
 *        that can carry a verdict when asked in one go; its own result is the counts and a sentence;
 *   RC4  ★ the orders list's two filters list the kept orders (the trashed ones only under show trashed), and say
 *        where the check stands; with neither filter on the list says nothing of it;
 *   RC5  ★ out of date after a change marked; every write of an order's facts marks it after its commit (a payment
 *        or shipment row, a payment's status, a document issued, voided or replaced, an order's lines and coupons);
 *   RC6  ★ running while a job waits; "Check again" twice queues one job;
 *   RC7  ★ failed after the kept result: failed with its reason; the bell raised with the failure;
 *   RC8  ★ the bell follows the kept result: its facts are the kinds found; a clean result withdraws them;
 *   RC9  ★ the Dashboard's Reconciliation tile is there only with orders listed (danger when an order needs
 *        reconciliation), none for a clean result;
 *   RC10 ★ the REST orders list reads the same model, so its two filters answer from the kept result too, and its
 *        meta.reconciliation says where the check stands and when it finished; without either filter it says nothing.
 *
 * The runner's tables are this process's own copies (harness ProcessSeam): the queue and the bells start empty, its
 * slots and its own rows (the kept result and marks) are held whole. The shop's kept result of the check is taken away
 * in the copy alone, and every job, kept row and bell the arms write is the copies'. The process is sealed while the
 * arms run, so a statement that would write a table it holds no copy of is refused and counted. Everything runs inside
 * one transaction that is rolled back, over the copies; a census of the rows the run reaches is taken before and after
 * on a second connection: the check's kept rows and marks, its jobs and its bell, counted by their names, since the
 * runner writes the rest of those tables meanwhile (harness BackgroundTables); and no row of the shop's changed
 * (ProcessSeam::untouched()).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/reconciliation-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationNotice;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationStore;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettlement;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Document\JsonapiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$mvc = $app->bootComponent('com_alfa')->getMVCFactory();

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

// A second connection: the census reads what is committed, never the run's own rows.
$oracle = BackgroundTables::second();
// The rows the run reaches, by their names: the tables hold the runner's other work too.
$reached = [
    'the check\'s kept rows and marks' => "SELECT COUNT(*) FROM `#__alfa_meta` WHERE name LIKE 'order\\_reconciliation.%'",
    'its jobs' => 'SELECT COUNT(*) FROM `#__alfa_tasks` WHERE handler = ' . $oracle->quote(ReconciliationJob::NAME),
    'its bell' => 'SELECT COUNT(*) FROM `#__alfa_notifications` WHERE dedup_key = ' . $oracle->quote(ReconciliationNotice::KEY),
];
$census = static function () use ($oracle, $reached): array {
    $counts = [];

    foreach ($reached as $what => $sql) {
        $counts[$what] = (int) $oracle->setQuery($sql)->loadResult();
    }

    return $counts;
};
$before = $census();
// When the run began: a delayed run of the shop's checks that a write of the run committed would owe is withdrawn from
// then (DelayedRuns). The run's writes are all rolled back, so none is expected.
$since = DelayedRuns::since(db: $db);

/** The orders list, as the screen asks it, with these filters on: its order ids. */
$listed = static function (array $filters) use ($mvc): array {
    $model = $mvc->createModel('Orders', 'Administrator', ['ignore_request' => true]);
    $model->setState('list.limit', 0);
    $model->setState('list.start', 0);
    $model->setState('list.ordering', 'a.id');
    $model->setState('list.direction', 'ASC');

    foreach ($filters as $name => $value) {
        $model->setState('filter.' . $name, $value);
    }

    $ids = array_map(static fn (object $row): int => (int) $row->id, $model->getItems() ?: []);
    sort($ids);

    return ['ids' => $ids, 'status' => $model->getReconciliationStatus()];
};

// The runner's tables, this process's copies: the queue and the bells empty, its slots and kept rows whole.
ProcessSeam::engage($db);
ProcessSeam::seal();

// A Super User, the run's own (OwnShop), never a person of the shop: made after the seal, in this process's copies.
$superId = OwnShop::superUser($db, 'reconciliation');
$app->loadIdentity(new User($superId));
$db->transactionStart();

try {
    $store = new ReconciliationStore(db: $db);
    // The shop's kept result of the check, taken away in the copy (its queue's copy holds no job of the shop's).
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'order\\_reconciliation.%'")->execute();

    // ── RC1 ───────────────────────────────────────────────────────────────────
    echo "RC1 the job\n";
    $policy = Runner::handler(name: ReconciliationJob::NAME)?->policy();
    $check('RC1 ★ the handler is core\'s, under its name, declared', [Runner::handler(name: ReconciliationJob::NAME) instanceof ReconciliationJob, \in_array(ReconciliationJob::NAME, Runner::coreHandlerNames(), true)], [true, true]);
    $check('RC1 ★ light, once a day, labelled, one more run from the start for an ask that comes while it runs', [$policy?->weight, $policy?->everyMinutes, $policy?->label, $policy?->rerunOnMerge], [JobPolicy::LIGHT, 1440, 'COM_ALFA_TASKS_HANDLER_ORDER_RECONCILIATION', true]);

    // ── RC2 ───────────────────────────────────────────────────────────────────
    echo "RC2 never run\n";
    $never = $store->status();
    $neverList = $listed(['reconciliation' => '1']);
    $check('RC2 ★ never: nothing kept, nothing to act on', [$never['state'], ReconciliationStore::attention(status: $never)], [StoredResult::STATE_NEVER, ['counts' => [], 'failure' => '']]);
    $check('RC2 ★ the filter lists nothing and says the orders were not checked', [$neverList['ids'], $neverList['status']['state'] ?? null], [[], StoredResult::STATE_NEVER]);

    // ── RC3 ───────────────────────────────────────────────────────────────────
    echo "RC3 the job keeps what the facts say\n";
    // What the facts say of every order, asked in one go here (a suite may; a request no longer does).
    $candidates = array_map('intval', $db->setQuery(
        "SELECT o.id FROM `{$p}alfa_orders` o WHERE EXISTS (SELECT 1 FROM `{$p}alfa_documents` d WHERE d.id_order = o.id AND d.status = " . DocumentHelper::STATUS_ISSUED . ')'
        . " OR EXISTS (SELECT 1 FROM `{$p}alfa_order_payments` p WHERE p.id_order = o.id AND p.payment_type = 'payment' AND p.transaction_status = 'completed') ORDER BY o.id",
    )->loadColumn() ?: []);
    $wantNeeds = array_map('intval', $db->setQuery(
        "SELECT o.id FROM `{$p}alfa_orders` o WHERE NOT EXISTS (SELECT 1 FROM `{$p}alfa_currencies` c WHERE c.id = o.id_currency)",
    )->loadColumn() ?: []);
    $wantOverpaid = [];

    foreach (array_chunk($candidates, 500) as $chunk) {
        foreach (ReconciliationFacts::forOrders($chunk) as $orderId => $facts) {
            if ($facts->needs_reconciliation) {
                $wantNeeds[] = (int) $orderId;
            }

            if ($facts->overpaid) {
                $wantOverpaid[] = (int) $orderId;
            }
        }
    }

    $wantNeeds = array_values(array_unique($wantNeeds));
    sort($wantNeeds);
    sort($wantOverpaid);

    $job = new ReconciliationJob();
    $run = new JobRun(id: 0, handler: ReconciliationJob::NAME, scopeKey: ReconciliationJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
    $chunks = 0;

    do {
        $chunk = $job->chunk($run, 7);
        $chunks++;
        $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
    } while (!$chunk->finished && $chunks < 1000000);

    $keptNeeds = $store->orderIds(section: ReconciliationStore::SECTION_NEEDS);
    $keptOverpaid = $store->orderIds(section: ReconciliationStore::SECTION_OVERPAID);
    $result = json_decode((string) $chunk->result, true);
    $check('RC3 ★ the orders that need reconciliation, as the facts say', $keptNeeds, $wantNeeds);
    $check('RC3 ★ the overpaid orders, as the facts say', $keptOverpaid, $wantOverpaid);
    $check('RC3 ★ complete; the result the counts and a sentence', [$store->status()['state'], array_keys((array) $result)], [StoredResult::STATE_COMPLETE, ['counts', 'sentence']]);

    // ── RC4 ───────────────────────────────────────────────────────────────────
    echo "RC4 the list's filters\n";
    $notTrashed = static fn (array $ids): array => $ids === [] ? [] : array_map('intval', $db->setQuery(
        "SELECT id FROM `{$p}alfa_orders` WHERE state != -2 AND id IN (" . implode(',', $ids) . ') ORDER BY id',
    )->loadColumn() ?: []);
    $needsList = $listed(['reconciliation' => '1']);
    $overpaidList = $listed(['overpaid' => '1']);
    $both = array_values(array_unique([...$keptNeeds, ...$keptOverpaid]));
    sort($both);
    $check('RC4 ★ Needs reconciliation lists the kept orders, and says where the check stands', [$needsList['ids'], $needsList['status']['state'] ?? null], [$notTrashed($keptNeeds), StoredResult::STATE_COMPLETE]);
    $check('RC4 ★ Overpaid lists the kept overpaid orders', $overpaidList['ids'], $notTrashed($keptOverpaid));
    $check('RC4 ★ both filters list either', $listed(['reconciliation' => '1', 'overpaid' => '1'])['ids'], $notTrashed($both));
    $check('RC4 ★ with neither filter on the list says nothing of the check', $listed([])['status'], null);

    // ── RC5 ───────────────────────────────────────────────────────────────────
    echo "RC5 out of date\n";
    sleep(1);
    ReconciliationStore::markStale(db: $db);
    $check('RC5 ★ a change marked after the check leaves it out of date', $store->status()['state'], StoredResult::STATE_STALE);
    $sources = [
        'LedgerSupport (a payment or shipment row written or deleted)' => ['src/Service/Order/LedgerSupport.php', 2],
        'PaymentLedger (a payment\'s status moved, a refunded payment reopened)' => ['src/Service/Order/PaymentLedger.php', 2],
        'DocumentIssuer (issued, voided, replaced)' => ['src/Service/Document/DocumentIssuer.php', 3],
        'OrderModel (a line saved or deleted)' => ['src/Model/OrderModel.php', 2],
        'OrderCoupons (a coupon added or removed)' => ['src/Service/Order/OrderCoupons.php', 2],
    ];

    foreach ($sources as $what => [$file, $at]) {
        $check('RC5 ★ marked by ' . $what, substr_count((string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/' . $file), 'ReconciliationStore::changed(db: $db)'), $at);
    }

    // ── RC6 ───────────────────────────────────────────────────────────────────
    echo "RC6 running, one job\n";
    $first = ReconciliationJob::enqueue();
    $second = ReconciliationJob::enqueue();
    $check('RC6 ★ running while a job waits; a second ask joins it', [$store->status()['state'], $second->id, $second->joined], [StoredResult::STATE_RUNNING, $first->id, true]);

    // ── RC7 ───────────────────────────────────────────────────────────────────
    echo "RC7 failed\n";
    $reason = "The suite's own failure, its first line\nand its second line";
    $db->setQuery(
        "UPDATE `{$p}alfa_tasks` SET state = 'failed', last_error = " . $db->quote($reason) . ', finished_at = UTC_TIMESTAMP(3), lease_owner = NULL, lease_until = NULL WHERE id = ' . (int) $first->id,
    )->execute();
    $failedRow = $db->setQuery("SELECT id, type, handler, owner, state, subject_type, subject_id, payload, history FROM `{$p}alfa_tasks` WHERE id = " . (int) $first->id)->loadAssoc();
    $failed = $store->status();
    $check('RC7 ★ failed after the kept result, with its reason in short', [$failed['state'], ReconciliationStore::attention(status: $failed)['failure']], [StoredResult::STATE_FAILED, "The suite's own failure, its first line"]);
    Tasks::notifySettled(row: $failedRow, event: TaskSettlement::RUN, state: Tasks::STATE_FAILED, history: [], error: $reason);
    $check('RC7 ★ the bell is raised with the failure', \in_array(ReconciliationNotice::FACT_FAILED, (array) (ConditionNotice::told(key: ReconciliationNotice::KEY) ?? []), true), true);
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id = " . (int) $first->id)->execute();

    // ── RC8, RC9 ──────────────────────────────────────────────────────────────
    echo "RC8 the bell, RC9 the tile\n";
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(ReconciliationStore::key() . '.stale'))->execute();
    $kind = Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_RECONCILIATION');
    $tile = static function () use ($kind): ?array {
        $card = AttentionStrip::rows(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD));

        foreach ((array) ($card['rows'] ?? []) as $row) {
            if (($row['kind'] ?? '') === $kind) {
                return $row;
            }
        }

        return null;
    };
    $summary = (array) $store->summary();
    $store->store(
        summary: ['sections' => [ReconciliationStore::SECTION_NEEDS => ['count' => 2], ReconciliationStore::SECTION_OVERPAID => ['count' => 1]]] + $summary,
        rowsBySection: [ReconciliationStore::SECTION_NEEDS => [['id' => 1], ['id' => 2]], ReconciliationStore::SECTION_OVERPAID => [['id' => 3]]],
    );
    $withOrders = $store->status();
    ReconciliationNotice::follow(status: $withOrders);
    $row = $tile();
    $check('RC8 ★ the bell names the kinds found', ConditionNotice::told(key: ReconciliationNotice::KEY), [ReconciliationStore::SECTION_NEEDS, ReconciliationStore::SECTION_OVERPAID]);
    $check('RC9 ★ the tile: the orders listed its figure, danger, where the check stands its when line, a line a kind, Check again its secondary action', [$row !== null, $row['value'] ?? null, $row['severity'] ?? null, (string) ($row['when'] ?? '') !== '', \count((array) ($row['lines'] ?? [])), (string) ($row['action']['url'] ?? '') !== ''], [true, '3', 'danger', true, 2, true]);
    $store->store(summary: ['sections' => [ReconciliationStore::SECTION_NEEDS => ['count' => 0], ReconciliationStore::SECTION_OVERPAID => ['count' => 0]]] + $summary, rowsBySection: []);
    ReconciliationNotice::follow(status: $store->status());
    $check('RC8 ★ a clean result withdraws the bell', ConditionNotice::told(key: ReconciliationNotice::KEY), null);
    $check('RC9 ★ a clean result is no tile', $tile(), null);

    // ── RC10 ──────────────────────────────────────────────────────────────────
    echo "RC10 the REST list\n";
    $apiModel = (string) file_get_contents(JPATH_ROOT . '/api/components/com_alfa/src/Model/OrdersModel.php');
    $check('RC10 the REST orders list is the same model, its filters answered from the kept result', [str_contains($apiModel, 'extends AdminOrdersModel'), str_contains($apiModel, 'factFilteredIds')], [true, false]);

    // The meta of a REST page of orders under these filters, as the view answers it (no rows asked: only the meta). The
    // view by the name its file has, which the autoloader finds it by (the class is declared JsonApiView).
    $ordersApiView = 'Alfa\\Component\\Alfa\\Api\\View\\Orders\\JsonapiView';
    $restMeta = static function (array $filters) use ($mvc, $ordersApiView): array {
        $model = $mvc->createModel('Orders', 'Api', ['ignore_request' => true]);
        $model->setState('list.limit', 1);
        $model->setState('list.start', 0);

        foreach ($filters as $name => $value) {
            $model->setState('filter.' . $name, $value);
        }

        $view = new $ordersApiView(['contentType' => 'orders', 'base_path' => JPATH_API . '/components/com_alfa']);
        $view->setModel($model, true);
        $document = new JsonapiDocument();
        $view->setDocument($document);
        $view->displayList([]);

        return (array) ($document->toArray()['meta'] ?? []);
    };
    $kept = (array) $store->summary();
    $check('RC10 ★ filter[reconciliation]: meta.reconciliation says the check is complete and when it finished', $restMeta(['reconciliation' => '1'])['reconciliation'] ?? null, ['state' => StoredResult::STATE_COMPLETE, 'checked_at' => (string) $kept['finished_at'], 'stale_since' => null]);
    sleep(1);
    ReconciliationStore::markStale(db: $db);
    $staleMeta = (array) ($restMeta(['overpaid' => '1'])['reconciliation'] ?? []);
    $check('RC10 ★ filter[overpaid]: out of date after a change, since when, still naming the check it answers from', [$staleMeta['state'] ?? null, $staleMeta['checked_at'] ?? null, \is_string($staleMeta['stale_since'] ?? null)], [StoredResult::STATE_STALE, (string) $kept['finished_at'], true]);
    $check('RC10 ★ with neither filter the answer says nothing of the check', \array_key_exists('reconciliation', $restMeta([])), false);
} finally {
    $db->transactionRollback();
    // After the rollback, never inside the transaction: the jobs the arms ask for and judge (RC6, RC7) live only in it
    // and are gone with it. What is left to withdraw is only a delayed run owed by a committed write since the run
    // began, in the copy of the queue.
    DelayedRuns::withdraw(db: $db, since: $since, seam: true);
    ProcessSeam::unseal();
}

echo "census\n";
$check('every row the run reaches is as it was (second connection)', $census(), $before);
$check('no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);
$check('no shop row was changed, and nothing written outside this process\'s copies: the runner\'s tables were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nreconciliation: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

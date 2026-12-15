<?php

/**
 * THE INVENTORY AUDIT IS A STORED RESULT: ITS JOB AUDITS THE CATALOGUE IN BATCHES, THE PAGE, THE TILE AND THE BELL READ
 * WHAT IT KEPT, AND A STOCK COMMAND AFTER IT LEAVES IT OUT OF DATE.
 *
 * What this pins, on the rows the store keeps and on the handler:
 *
 *   IA1  ★ the job is core's, under its name, light, once a day, labelled for staff, and an ask that comes once its
 *        run has started runs it once more from the start when that run ends; the stores of every check share the
 *        states never, running, complete, failed and out of date;
 *   IA2  ★ never run: no result kept, the state is never, nothing to act on;
 *   IA3  ★ the job, run chunk by chunk in this process (three items a chunk, so every batch boundary is crossed), keeps
 *        the same findings, category by category and row by row in the reader's order, as the reader's audit of the
 *        whole catalogue in one read (their figures compared as numbers: the kept rows are JSON, where a whole float
 *        reads back as a whole number); the units and records read add up to the whole audit's; the checkpoint never
 *        holds a finding; the job's own result holds the counts and a sentence, never a list;
 *   IA4  ★ the kept rows page: a page of one row, the next page, the total unchanged, every page from the pieces;
 *   IA5  ★ out of date: a stock command journaled after the check (an operation row), or a change marked, makes the
 *        state out of date from that moment; a result kept after it is complete again;
 *   IA6  ★ running while a job waits; "Check again" twice queues one job: the second ask joins the first;
 *   IA7  ★ failed: a run that failed after the kept result is the state failed with its reason; the bell is raised
 *        with the failure; attention() says the failure in short;
 *   IA8  ★ the bell follows the kept result: its facts are the categories found; a clean result withdraws them;
 *   IA9  ★ the dashboard's Stock tile is there only with something to act on: inconsistencies (their total its figure,
 *        a line a category, the state's line), none for a clean result;
 *   IA10 the page reads the store only: the model has no audit of its own, the view pages the kept rows, the
 *        controller queues the job on "Check again" and after a repair.
 *
 * The runner's tables are this process's own copies (harness ProcessSeam): the queue and the bells start empty, its
 * slots and its own rows (the kept result and marks) are held whole. The shop's kept result of the check is taken
 * away in the copy alone, and the store's rows, the job rows and the bell the run writes are the copies'. The catalogue
 * and the inventory's tables are copies too (harness HeldCatalogue), so the stock commands the suite journals, the
 * run's own rows, and whatever the check writes are the copies'; the work is sealed (ProcessSeam::seal()), so a
 * statement that would reach a table no copy holds is refused and named. Nothing is rolled back. A census is taken
 * before and after on a second connection: the stock commands the suite journals, and every table's row count, but
 * those the shop writes on its own (harness BackgroundTables). In the queue, the bells and the facts among those, the
 * shop runs the same check meanwhile, so the run's jobs, bell, kept rows and marks are told from the shop's by what names
 * them (harness RunnerRows): none is there. And no row of the shop's changed (ProcessSeam::untouched()).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/stock-audit-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RunnerRows.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditNotice;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettlement;
use Joomla\CMS\Application\AdministratorApplication;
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
// The stock commands the suite journals, by their name: no one else writes one.
$commands = static fn (): int => (int) $oracle->setQuery("SELECT COUNT(*) FROM `#__alfa_inventory_operations` WHERE operation_id LIKE 'suite-%' AND command = 'suite'")->loadResult();
$commandsBefore = $commands();
// And every table's row count but those the shop writes on its own (BackgroundTables), without the rows of the run's own
// users: the stock commands among them.
$shopCensus = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$shopBefore = $shopCensus();

// Figures compared as numbers: a kept row is JSON, where a whole float reads back as a whole number.
$numbers = static function (mixed $value) use (&$numbers): mixed {
    if (\is_array($value)) {
        return array_map($numbers, $value);
    }

    return \is_float($value) || \is_int($value) ? round((float) $value, 6) : $value;
};

/**
 * The job run to its end in this process, a chunk at a time, as the runner would run it.
 *
 * @return array{chunks: int, result: array|null, checkpoints: list<string>}
 */
$runJob = static function (int $units, ?callable $betweenChunks = null): array {
    $job = new StockAuditJob();
    $run = new JobRun(id: 0, handler: StockAuditJob::NAME, scopeKey: StockAuditJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
    $chunks = 0;
    $checkpoints = [];

    do {
        $chunk = $job->chunk($run, $units);
        $chunks++;
        $checkpoints[] = (string) json_encode($chunk->checkpoint);
        $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);

        if ($chunks === 1 && $betweenChunks !== null) {
            $betweenChunks();
        }
    } while (!$chunk->finished && $chunks < 100000);

    return ['chunks' => $chunks, 'result' => json_decode((string) $chunk->result, true), 'checkpoints' => $checkpoints];
};

// The runner's tables, this process's copies: the queue and the bells empty, its slots and kept rows whole; the
// catalogue and the inventory's tables whole beside them. Then the seal.
HeldCatalogue::engage($db);
ProcessSeam::seal();
// The queue, the bells and the facts, which the shop writes too: the run's rows told from the shop's (RunnerRows).
$runner = RunnerRows::open(shop: $oracle, copies: $db);

// The tile and the bell are a Super User's: the run's own (OwnShop), never a person of the shop, made after the seal,
// in this process's copies.
$superId = OwnShop::superUser($db, 'stock-audit');
$app->loadIdentity(new User($superId));

try {
    $store = new StockAuditStore(db: $db);
    $sections = StockAuditStore::sections();

    // The shop's own kept result of the check, taken away in the copy (its queue's copy holds no job of the shop's).
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'stock\\_audit.%'")->execute();

    // ── IA1 ───────────────────────────────────────────────────────────────────
    echo "IA1 the job and the states\n";
    $policy = Runner::handler(name: StockAuditJob::NAME)?->policy();
    $check('IA1 ★ the handler is core\'s, under its name, declared', [Runner::handler(name: StockAuditJob::NAME) instanceof StockAuditJob, \in_array(StockAuditJob::NAME, Runner::coreHandlerNames(), true)], [true, true]);
    $check('IA1 ★ light, once a day, labelled, one more run from the start for an ask that comes while it runs', [$policy?->weight, $policy?->everyMinutes, $policy?->label, $policy?->rerunOnMerge], [JobPolicy::LIGHT, 1440, 'COM_ALFA_TASKS_HANDLER_STOCK_AUDIT', true]);
    $check('IA1 the states every stored result shares', [StockAuditStore::STATE_NEVER, StockAuditStore::STATE_RUNNING, StockAuditStore::STATE_COMPLETE, StockAuditStore::STATE_FAILED, StockAuditStore::STATE_STALE], ['never', 'running', 'complete', 'failed', 'stale']);
    $check('IA1 the store is a stored result of its own key', [(new \ReflectionClass(StockAuditStore::class))->isSubclassOf(StoredResult::class), StockAuditStore::key(), StockAuditStore::handler()], [true, 'stock_audit', StockAuditJob::NAME]);

    // ── IA2 ───────────────────────────────────────────────────────────────────
    echo "IA2 never run\n";
    $never = $store->status();
    $check('IA2 ★ no result kept: never, nothing to act on', [$never['state'], $never['summary'], StockAuditStore::attention(status: $never)], [StoredResult::STATE_NEVER, null, ['counts' => [], 'failure' => '']]);

    // ── IA3 ───────────────────────────────────────────────────────────────────
    echo "IA3 the job keeps the whole audit\n";
    $whole = (new InventoryIntegrityReader(db: $db))->audit(itemIds: null);
    $wholeRows = $whole['findings'] + $whole['classifications'];
    $ran = $runJob(3);
    $summary = $store->summary();
    $kept = [];
    $same = [];

    foreach ($sections as $section) {
        $kept[$section] = $store->rows(section: $section)['rows'];
        $same[$section] = [(int) ($summary['sections'][$section]['count'] ?? -1) === \count($wholeRows[$section] ?? []), $numbers($kept[$section]) === $numbers(array_values($wholeRows[$section] ?? []))];
    }

    $check('IA3 ★ a result is kept, complete', [\is_array($summary), $store->status()['state']], [true, StoredResult::STATE_COMPLETE]);
    $check('IA3 ★ every section counts and lists what the whole audit finds, in its order', array_filter($same, static fn (array $pair): bool => $pair !== [true, true]), []);
    $check('IA3 ★ the units and records read add up to the whole audit\'s', [(int) $summary['scanned']['units'], (int) $summary['scanned']['rows']], [(int) $whole['scanned']['units'], (int) $whole['scanned']['rows']]);
    $check('IA3 ★ no checkpoint holds a finding', array_values(array_filter($ran['checkpoints'], static fn (string $json): bool => str_contains($json, '"category"'))), []);
    $check('IA3 ★ the job\'s result is the counts and a sentence, no list', [array_keys((array) $ran['result']), (array) ($ran['result']['counts'] ?? []) === StockAuditStore::counts(summary: $summary)], [['counts', 'sentence'], true]);
    $check('IA3 the run crossed its batches', $ran['chunks'] > 1 || (int) $summary['scanned']['units'] <= 3, true);
    $check('IA3 the inventory version the run began at is kept', \is_int($summary['version'] ?? null), true);

    // ── IA4 ───────────────────────────────────────────────────────────────────
    echo "IA4 the kept rows page\n";
    $longest = '';

    foreach ($sections as $section) {
        if ($longest === '' || \count($kept[$section]) > \count($kept[$longest])) {
            $longest = $section;
        }
    }

    // A section of more rows than a piece holds is laid in pieces; any section pages the same way.
    $pageOne = $store->rows(section: $longest, offset: 0, limit: 1);
    $pageTwo = $store->rows(section: $longest, offset: 1, limit: 1);
    $check('IA4 ★ a page of one row, the next, the total unchanged', [$pageOne['rows'], $pageTwo['rows'], $pageOne['total'], $pageTwo['total']], [\array_slice($kept[$longest], 0, 1), \array_slice($kept[$longest], 1, 1), \count($kept[$longest]), \count($kept[$longest])]);
    $synthetic = array_map(static fn (int $n): array => ['category' => 'ledger_missing', 'key' => 'k' . $n, 'item_id' => $n, 'combination_id' => 0, 'location_id' => null, 'unit' => 'item', 'projection' => 1.0, 'canonical' => 0.0, 'drift' => 1.0, 'detail' => []], range(1, StoredResult::PIECE_ROWS + 7));
    $store->store(summary: $summary, rowsBySection: ['ledger_missing' => $synthetic]);
    $across = $store->rows(section: 'ledger_missing', offset: StoredResult::PIECE_ROWS - 2, limit: 5);
    $check('IA4 ★ a page across two pieces reads both, in order', [array_column($across['rows'], 'item_id'), $across['total'], \count($store->summary()['pieces']['ledger_missing'] ?? [])], [range(StoredResult::PIECE_ROWS - 1, StoredResult::PIECE_ROWS + 3), StoredResult::PIECE_ROWS + 7, 2]);

    // ── IA5 ───────────────────────────────────────────────────────────────────
    echo "IA5 out of date\n";
    $runJob(50);
    $fresh = $store->status();
    sleep(1);
    $moment = gmdate('Y-m-d H:i:s');
    ProcessSeam::insert('alfa_inventory_operations', [
        'operation_id' => 'suite-' . bin2hex(random_bytes(8)), 'command' => 'suite', 'source_type' => 'suite', 'source_id' => 0,
        'status' => 'completed', 'created' => $moment, 'created_by' => 0,
    ]);
    $journaled = $store->status();
    $check('IA5 ★ a stock command journaled after the check makes it out of date, from its moment', [$fresh['state'], $journaled['state'], $journaled['stale_since']], [StoredResult::STATE_COMPLETE, StoredResult::STATE_STALE, $moment]);
    $runJob(50);
    $again = $store->status()['state'];
    sleep(1);
    StockAuditStore::markStale(db: $db);
    $marked = $store->status();
    $check('IA5 ★ a result kept after it is complete; a change marked after that is out of date again', [$again, $marked['state'], $marked['stale_since'] >= (string) $store->summary()['now']], [StoredResult::STATE_COMPLETE, StoredResult::STATE_STALE, true]);

    // ── IA6 ───────────────────────────────────────────────────────────────────
    echo "IA6 running, and one job\n";
    $first = StockAuditJob::enqueue();
    $second = StockAuditJob::enqueue();
    $runner->note();
    $running = $store->status();
    $check('IA6 ★ running while a job waits, the job followed', [$running['state'], (int) ($running['job']['id'] ?? 0)], [StoredResult::STATE_RUNNING, $first->id]);
    $check('IA6 ★ a second ask joins the first', [$second->id, $second->joined], [$first->id, true]);
    $controller = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Controller/InventoryauditController.php');
    $actions = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/Inventory/InventoryAuditActions.php');
    $check('IA10 the same job is queued on Check again and after every change of the audit\'s actions (the page\'s and the REST API\'s)', [
        str_contains($controller, 'public function recheck()') && str_contains($controller, 'InventoryAuditActions::checkAgain()'),
        substr_count($actions, 'self::checkAgain()') >= 6 && str_contains($actions, 'StockAuditStore::checkNow()'),
    ], [true, true]);

    // ── IA7 ───────────────────────────────────────────────────────────────────
    echo "IA7 failed\n";
    sleep(1);
    $reason = "The suite's own failure, its first line\nand its second line";
    $db->setQuery(
        "UPDATE `{$p}alfa_tasks` SET state = 'failed', last_error = " . $db->quote($reason) . ', finished_at = UTC_TIMESTAMP(3), lease_owner = NULL, lease_until = NULL WHERE id = ' . (int) $first->id,
    )->execute();
    $failedRow = $db->setQuery("SELECT id, type, handler, owner, state, subject_type, subject_id, payload, history FROM `{$p}alfa_tasks` WHERE id = " . (int) $first->id)->loadAssoc();
    $failed = $store->status();
    $check('IA7 ★ a run that failed after the kept result: failed, with its reason', [$failed['state'], StockAuditStore::attention(status: $failed)['failure']], [StoredResult::STATE_FAILED, "The suite's own failure, its first line"]);
    Tasks::notifySettled(row: $failedRow, event: TaskSettlement::RUN, state: Tasks::STATE_FAILED, history: [], error: $reason);
    $check('IA7 ★ the bell is raised with the failure, as the runner tells the handler', \in_array(StockAuditNotice::FACT_FAILED, (array) (ConditionNotice::told(key: StockAuditNotice::KEY) ?? []), true), true);
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id = " . (int) $first->id)->execute();

    // ── IA8, IA9 ──────────────────────────────────────────────────────────────
    echo "IA8 the bell, IA9 the tile\n";
    $kind = Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_STOCK');
    $tile = static function () use ($kind): ?array {
        $card = AttentionStrip::rows(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD));

        foreach ((array) ($card['rows'] ?? []) as $row) {
            if (($row['kind'] ?? '') === $kind) {
                return $row;
            }
        }

        return null;
    };
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(StockAuditStore::key() . '.stale'))->execute();
    // One count is a number of the run's range, its Super User's, so the bell that says it names the run.
    $withFindings = ['sections' => ['ledger_missing' => ['count' => $superId, 'products' => 2], 'physical_mismatch' => ['count' => 1, 'products' => 1]]] + (array) $store->summary();
    $twoRows = \array_slice($synthetic, 0, 2);
    $store->store(summary: ['now' => gmdate('Y-m-d H:i:s'), 'finished_at' => gmdate('Y-m-d H:i:s'), 'run' => 'suite'] + $withFindings, rowsBySection: ['ledger_missing' => $twoRows, 'physical_mismatch' => \array_slice($synthetic, 2, 1)]);
    $findingsStatus = $store->status();
    StockAuditNotice::follow(status: $findingsStatus);
    $runner->note();
    $told = ConditionNotice::told(key: StockAuditNotice::KEY);
    $row = $tile();
    $check('IA8 ★ the bell names the categories found', $told, ['ledger_missing', 'physical_mismatch']);
    $check('IA9 ★ the Stock tile: the total its figure, a line a category, where the check stands its when line, Check again its secondary action', [$row !== null, $row['value'] ?? null, \count((array) ($row['lines'] ?? [])), (string) ($row['when'] ?? '') !== '', (string) ($row['action']['url'] ?? '') !== ''], [true, StatsCards::count($superId + 1), 2, true, true]);

    $clean = ['sections' => array_fill_keys($sections, ['count' => 0])] + (array) $store->summary();
    $store->store(summary: $clean, rowsBySection: []);
    $cleanStatus = $store->status();
    StockAuditNotice::follow(status: $cleanStatus);
    $check('IA8 ★ a clean result withdraws the bell', ConditionNotice::told(key: StockAuditNotice::KEY), null);
    $check('IA9 ★ a clean result is no tile', [$cleanStatus['state'], StockAuditStore::attention(status: $cleanStatus), $tile()], [StoredResult::STATE_COMPLETE, ['counts' => [], 'failure' => ''], null]);

    // ── IA10 ──────────────────────────────────────────────────────────────────
    echo "IA10 the page reads the store\n";
    $model = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Model/InventoryauditModel.php');
    $view = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/View/Inventoryaudit/HtmlView.php');
    $report = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/View/Inventoryaudit/_report.php');
    $check('IA10 the model reads the store and audits nothing itself', [str_contains($model, 'StockAuditStore'), str_contains($model, '->audit(')], [true, false]);
    $check('IA10 the view pages the kept rows and shows where the check stands', [str_contains($view, 'getPage('), str_contains($report, "'stored.state'"), str_contains($report, 'getPagesLinks()')], [true, true, true]);
} finally {
    ProcessSeam::unseal();
}

echo "census\n";
$check('no stock command of the suite\'s is in the shop (second connection)', $commands(), $commandsBefore);
$counted = BackgroundTables::judge(before: $shopBefore, after: $shopCensus(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'census');
$check('every table holds exactly the rows it held (' . \count($shopBefore) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('the run\'s rows are found where they are, in its copies of these tables, by the read of the shop\'s below', $runner->found(), ['alfa_meta', 'alfa_notifications', 'alfa_tasks']);
$check('★ no row of the run\'s is in the shop\'s queue, its bells or its facts, which the shop writes too', $runner->left(arm: 'census'), []);
$check('no shop row was changed and nothing was written outside this process\'s copies: the runner\'s, the catalogue\'s and the inventory\'s', ProcessSeam::untouched(), []);

echo "\nstock audit: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

<?php

/**
 * THE STORE-SETUP CHECKLIST IS A STORED RESULT: ITS JOB JUDGES THE STEPS, EVERY PAGE READS WHAT IT KEPT, AND A PRODUCT
 * SAVE MARKS IT OUT OF DATE INSTEAD OF JUDGING IT AGAIN.
 *
 *   SU1  ★ the job is core's, under its name, light, every six hours, labelled for staff, and an ask that comes once
 *        its run has started (a save it reads, Check again) runs it once more from the start when that run ends;
 *   SU2  ★ a product save marks the kept checklist out of date and owes a run five minutes later, unless a run is
 *        already waiting, which it joins, keeping the earlier moment (a burst of saves is judged once); a save of an
 *        entity no step reads writes nothing; a finished run is no run waiting (the run's own runs, in the copy of the
 *        queue: one the save owed, finished, and one owed as the shop owes it, which the next save joins);
 *   SU3  ★ never kept: the checklist read has no step and no moment, and its first run is owed;
 *   SU4  ★ the job, run step by step in this process (one step of the checklist a chunk), keeps one row a step, in
 *        the order the steps are listed, each with the answer the step gives when run on its own; the summary counts
 *        the required steps not done; the job's own result is the counts and a sentence;
 *   SU5  ★ the checklist read is the kept rows: counted, ordered by priority, dated by the run that kept them;
 *   SU6  ★ ignoring a step and showing it again change the checklist read at once and keep nothing new: the kept run
 *        is the same (the step a recommended one of the run's own, not done, listed while SU6 runs);
 *   SU7  ★ out of date after a change marked; the card says where the kept checklist stands, and says it is checking
 *        (data-checking) while a run is owed: waiting for its start, its line beside Alfa's loader; checked now,
 *        Alfa's loader over the steps; the loader stands nowhere else; the card's script runs the check it follows
 *        with the runner's staff tick, the first time at once, and follows it quietly: a follow-up never dims the
 *        card, an answer that says the same as the last one leaves it on the page as it is, and a card swapped in
 *        keeps open or folded as the card before it was;
 *   SU8  ★ the notification follows the kept checklist: raised with required steps missing, cleared without (the
 *        copy of the bells holds it, raised before the transaction);
 *   SU9  no page judges a step: the helper runs a step only to keep it, the dispatcher reads the kept summary only;
 *   SU10 ★ a step that throws fails alone: a plugin step whose probe throws and one whose choices throw are kept as not
 *        checked, with why, offering no fix, a required one counted as not done; every other step is kept as usual
 *        and the run finishes;
 *   SU11 ★ no core step needs the administrator application: the HTTPS step reads Joomla's configuration, never the
 *        request (open on this https request while Force HTTPS is off, done with it on or an https site address);
 *        nothing of core reads the request, the user, the session or the administrator's router; a run under an
 *        application language without the component's administrator file keeps its sentence as keys and parameters
 *        (said for the reader of the Background screen, in words, never keys) and loads the file for the plugins'
 *        steps, which write their values when they run.
 *
 * Every arm runs in this process's copies of the runner's tables (harness ProcessSeam): the kept rows and marks whole,
 * the queue and the bells empty. A save, a run of the job, an ignored step and a notification reach the copies alone,
 * never the shop's rows, not even for a moment. The work is sealed (ProcessSeam::seal()): a statement that would reach a
 * table no copy holds is refused before it runs, and untouched() names it. SU3 to SU11 run inside one transaction over
 * the copies alone, so a notification written there waits in the connection's notice journal, which SU8 reads; its
 * rollback takes nothing back from the shop. The shop keeps its own checklist meanwhile, so in its queue, its bells
 * and its facts, read on a second connection, the run's jobs, notification, kept rows, marks and list of ignored steps
 * are told from the shop's by what names them (harness RunnerRows): none is there. And
 * untouched() reads every real row of the tables held. An arm that throws is a failure, and the census still runs.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/setup-checklist-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Controller\RunnerController;
use Alfa\Component\Alfa\Administrator\Event\Setup\CollectSetupChecksEvent;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Service\Setup\CoreSetupProvider;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SetupChecklistJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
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

// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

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

// A second connection: it reads the shop's tables as committed, never the run's copies.
$oracle = BackgroundTables::second();
// The runner's tables, this process's own from here: what the arms write never reaches the shop's.
ProcessSeam::engage($db);
ProcessSeam::seal();
// The queue, the bells and the facts, which the shop writes too: the run's rows told from the shop's (RunnerRows).
$runner = RunnerRows::open(shop: $oracle, copies: $db);

// A Super User, the run's own (OwnShop), never a person of the shop: made after the seal, in this process's copies.
$superId = OwnShop::superUser($db, 'setup-checklist');
$app->loadIdentity(new User($superId));
$staleName = SetupChecklistStore::key() . '.stale';
$jobIds = static fn (): array => array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND handler = " . $db->quote(SetupChecklistJob::NAME),
)->loadColumn() ?: []);
// A run waiting or running, which a new ask joins: the finished runs the shop keeps are not.
$waitingIds = static fn (): array => array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND state IN ('pending', 'running') AND handler = " . $db->quote(SetupChecklistJob::NAME),
)->loadColumn() ?: []);

// ── SU1 ──────────────────────────────────────────────────────────────────────
echo "SU1 the job\n";
$policy = Runner::handler(name: SetupChecklistJob::NAME)?->policy();
$check('SU1 ★ the handler is core\'s, under its name, declared', [Runner::handler(name: SetupChecklistJob::NAME) instanceof SetupChecklistJob, \in_array(SetupChecklistJob::NAME, Runner::coreHandlerNames(), true)], [true, true]);
$check('SU1 ★ light, every six hours, labelled, one more run from the start for an ask that comes while it runs', [$policy?->weight, $policy?->everyMinutes, $policy?->label, $policy?->rerunOnMerge], [JobPolicy::LIGHT, 360, 'COM_ALFA_TASKS_HANDLER_SETUP_CHECKLIST', true]);

// ── SU2: a product save, outside any transaction, in the copies ──────────────
echo "SU2 a product save marks it and owes a run later, or joins the run waiting\n";
$stale = static fn (): string => (string) $db->setQuery("SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote($staleName))->loadResult();
$runAfter = static fn (int $id): string => (string) $db->setQuery("SELECT run_after FROM `{$p}alfa_tasks` WHERE id = {$id}")->loadResult();

try {
    // The copy of the queue starts empty: no run of the checklist waits.
    $jobsBefore = $jobIds();
    $waitingBefore = $waitingIds();
    $moment = gmdate('Y-m-d H:i:s');
    SetupHelper::invalidateFor('item');
    $staleAfter = $stale();
    $owed = array_values(array_diff($jobIds(), $jobsBefore));
    // The product save's run waits the minutes a burst of saves is gathered in.
    $owedRow = $owed === [] ? null : $db->setQuery(
        "SELECT state, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(3), run_after) AS wait FROM `{$p}alfa_tasks` WHERE id = " . (int) $owed[0],
    )->loadAssoc();
    $check('SU2 ★ the product save marks the kept checklist out of date at its moment', $staleAfter >= $moment, true);
    $check('SU2 ★ and, no run waiting, owes one run, a few minutes later', [$waitingBefore, \count($owed), $owedRow['state'] ?? null, (int) ($owedRow['wait'] ?? 0) > (SetupChecklistStore::PRODUCT_SAVE_MINUTES - 1) * 60], [[], 1, 'pending', true]);
    $markBefore = $staleAfter;
    $jobsNow = $jobIds();
    sleep(1);
    SetupHelper::invalidateFor('order');
    $check('SU2 a save no step reads marks nothing and owes nothing', [$stale(), $jobIds()], [$markBefore, $jobsNow]);

    // That run finished, as the runner leaves one: kept in the queue, no run waiting. Then a run owed as the shop owes
    // one (the first run the dispatcher owes, Check again), due now: a run of the run's own, waiting in the copy.
    ProcessSeam::update('alfa_tasks', ['state' => 'done'], ['id' => (int) ($owed[0] ?? 0)]);
    $finished = $waitingIds();
    $waiting = SetupChecklistStore::owe();
    $check('SU2 ★ a finished run is no run waiting: the next ask writes a run of its own, due now', [$finished, $waiting->joined, $waiting->id > 0 && $waiting->id !== (int) ($owed[0] ?? 0), $waitingIds()], [[], false, true, [$waiting->id]]);
    $dueBefore = $runAfter($waiting->id);
    $jobsWaiting = $jobIds();
    $markWaiting = $stale();
    sleep(1);
    SetupHelper::invalidateFor('item');
    $check('SU2 ★ a product save while a run waits joins it: no second run, the run still due when it was (the earlier moment kept, not the save\'s minutes later), the checklist marked out of date again',
        [$jobIds(), $waitingIds(), $runAfter($waiting->id), $stale() > $markWaiting], [$jobsWaiting, [$waiting->id], $dueBefore, true]);
} catch (\Throwable $e) {
    $check('SU2 ran to its end', \get_class($e) . ': ' . $e->getMessage(), 'no error');
}

// The notification standing in the copy of the bells, as a kept checklist with a required step missing raises it, so
// SU8 proves its clear on every site. Its count is a number of the run's range, its Super User's, which names it the
// run's.
NotificationHelper::push(dedupKey: SetupHelper::NOTIFICATION_KEY, title: NotificationText::of('COM_ALFA_NOTIFY_SETUP_TITLE', $superId), options: ['group' => NotificationHelper::GROUP_SETUP, 'severity' => 'warning']);
$runner->note();

$db->transactionStart();

try {
    $store = new SetupChecklistStore(db: $db);
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'setup\\_checklist.%'")->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND handler = " . $db->quote(SetupChecklistJob::NAME))->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(SetupHelper::IGNORED_META))->execute();

    // ── SU3 ───────────────────────────────────────────────────────────────────
    echo "SU3 never kept\n";
    $never = SetupHelper::status();
    $check('SU3 ★ no step and no moment', [$never['checks'], $never['generated'], $never['counts']['total']], [[], null, 0]);
    $check('SU3 ★ its first run is owed', [$store->status()['state'], \count($jobIds())], [StoredResult::STATE_RUNNING, 1]);
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND handler = " . $db->quote(SetupChecklistJob::NAME))->execute();

    // ── SU4 ───────────────────────────────────────────────────────────────────
    echo "SU4 the job keeps every step\n";
    $listed = SetupHelper::checks();
    $job = new SetupChecklistJob();
    $run = new JobRun(id: 0, handler: SetupChecklistJob::NAME, scopeKey: SetupChecklistJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
    $chunks = 0;

    do {
        $chunk = $job->chunk($run, 1);
        $chunks++;
        $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
    } while (!$chunk->finished && $chunks < 1000);

    $summary = $store->summary();
    $kept = $store->rows(section: SetupChecklistStore::SECTION)['rows'];
    $keptIds = array_map(static fn (array $row): string => $row['owner_group'] . '/' . $row['owner_name'] . ':' . $row['id'], $kept);
    $answers = [];

    foreach ($kept as $row) {
        $identity = $row['owner_group'] . '/' . $row['owner_name'] . ':' . $row['id'];

        if (isset($listed[$identity]) && $listed[$identity]->run() !== $row['state']) {
            $answers[] = $identity;
        }
    }

    $missing = \count(array_filter($kept, static fn (array $row): bool => $row['tier'] === SetupCheck::TIER_REQUIRED && $row['state'] !== SetupCheck::STATE_PASS));
    $result = json_decode((string) $chunk->result, true);
    $check('SU4 ★ one row a step, in the order the steps are listed, one step a chunk', [$keptIds, $chunks >= \count($listed)], [array_keys($listed), true]);
    $check('SU4 ★ each row says what the step answers when run on its own', $answers, []);
    $check('SU4 ★ no row carries whether it is ignored: that is read with the checklist', array_values(array_filter($kept, static fn (array $row): bool => \array_key_exists('ignored', $row))), []);
    $check('SU4 ★ the summary counts the required steps not done, the result the counts and a sentence', [(int) ($summary['required_missing'] ?? -1), array_keys((array) $result), (array) ($result['counts'] ?? []) === SetupChecklistStore::counts(summary: $summary)], [$missing, ['counts', 'sentence'], true]);

    // ── SU5 ───────────────────────────────────────────────────────────────────
    echo "SU5 the checklist read\n";
    $read = SetupHelper::status();
    $priorities = array_map(static fn (array $row): int => (int) $row['priority'], $read['checks']);
    $sorted = $priorities;
    rsort($sorted);
    $check('SU5 ★ the kept rows, counted, by priority, dated by the run', [\count($read['checks']), $read['counts']['total'] + $read['counts']['ignored'], $priorities === $sorted, $read['generated'], $read['counts']['required_missing']], [\count($kept), \count($kept), true, (string) $summary['finished_at'], $missing]);

    // ── SU6 ───────────────────────────────────────────────────────────────────
    echo "SU6 ignore and show again\n";
    // A step of the run's own, listed while SU6 runs: recommended, so it can be ignored, and not done. The job keeps it
    // with the shop's steps (a run in this process, inside the transaction); then it is ignored and shown again.
    $ignorable = static function (CollectSetupChecksEvent $event): void {
        $event->add('alfa.suite', 'suite.ignorable', 'COM_ALFA_SETUP_CHECK_MENU_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_MENU_REASON')
            ->probe(static fn (): bool => false);
    };
    $app->getDispatcher()->addListener(CollectSetupChecksEvent::NAME, $ignorable);

    try {
        $run = new JobRun(id: 0, handler: SetupChecklistJob::NAME, scopeKey: SetupChecklistJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
        $chunks = 0;

        do {
            $chunk = $job->chunk($run, 3);
            $chunks++;
            $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
        } while (!$chunk->finished && $chunks < 1000);

        $summary = $store->summary();
        $read = SetupHelper::status();
        $candidate = null;

        foreach ($read['checks'] as $row) {
            if ($row['owner_group'] === 'alfa' && $row['owner_name'] === 'suite' && $row['id'] === 'suite.ignorable') {
                $candidate = $row;
            }
        }

        $check('SU6 the run\'s own step is kept, can be ignored and is not done', [$candidate !== null, !empty($candidate['ignorable']), ($candidate['state'] ?? null) !== SetupCheck::STATE_PASS, !empty($candidate['ignored'])], [true, true, true, false]);
        $ignored = SetupHelper::ignore(owner: 'alfa.suite', checkId: 'suite.ignorable');
        $runner->note();
        $after = SetupHelper::status();
        $flag = null;

        foreach ($after['checks'] as $row) {
            if ($row['owner_name'] === 'suite' && $row['id'] === 'suite.ignorable') {
                $flag = $row['ignored'];
            }
        }

        $check('SU6 ★ an ignored step is read ignored at once, counted apart, nothing judged again', [$ignored['ok'], $flag, $after['counts']['ignored'], (string) ($store->summary()['run'] ?? '')], [true, true, $read['counts']['ignored'] + 1, (string) $summary['run']]);
        SetupHelper::showAgain(owner: 'alfa.suite', checkId: 'suite.ignorable');
        $check('SU6 ★ shown again, back in its tier', SetupHelper::status()['counts'], $read['counts']);
    } finally {
        $app->getDispatcher()->removeListener(CollectSetupChecksEvent::NAME, $ignorable);
    }

    // ── SU7 ───────────────────────────────────────────────────────────────────
    echo "SU7 out of date, and the card\n";
    sleep(1);
    SetupChecklistStore::markStale(db: $db);
    $check('SU7 ★ a change marked after the kept checklist leaves it out of date', $store->status()['state'], StoredResult::STATE_STALE);
    $card = SetupHelper::renderCard();
    $check('SU7 ★ the card says so, and is not checking', [str_contains($card, 'data-stored-state="stale"'), str_contains($card, 'data-checking="0"')], [true, true]);
    // A burst of changes owes a run some minutes ahead: the card says when it starts and follows it from then.
    SetupChecklistStore::owe(minutes: 5);
    $waiting = SetupHelper::renderCard();
    preg_match('~data-starts-in="(\d+)"~', $waiting, $startsIn);
    $check('SU7 ★ a run owed for later: the card follows it from its start', [$store->status()['state'], str_contains($waiting, 'data-checking="1"'), (int) ($startsIn[1] ?? 0) > 0], [StoredResult::STATE_RUNNING, true, true]);
    $checking = SetupHelper::renderCard(fresh: true);
    $check('SU7 ★ Check again joins it and makes it due now, and the card follows it at once', [$store->status()['state'], str_contains($checking, 'data-checking="1"'), str_contains($checking, 'data-starts-in="0"'), \count($jobIds())], [StoredResult::STATE_RUNNING, true, true, 1]);
    // Where the loader stands: beside the line while the run waits for its start, over the steps while they are checked,
    // and nowhere else.
    $loaders = static function (string $html): array {
        preg_match('~<span class="setup-checked-text"[^>]*>(.*?)</span>~s', $html, $line);
        preg_match('~<div class="setup-checking"[^>]*>(.*?)</div>~s', $html, $over);

        return [substr_count($html, '<alfa-core-loader'), substr_count($line[1] ?? '', '<alfa-core-loader inline size="18"'), substr_count($over[1] ?? '', '<alfa-core-loader inline size="120"')];
    };
    $check(
        'SU7 ★ Alfa\'s loader stands beside the line of a run that waits, over the steps of one checked now, and on no card that is not checking',
        [$loaders($waiting), $loaders($checking), $loaders($card)],
        [[1, 1, 0], [1, 0, 1], [0, 0, 0]],
    );
    $script = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/admin/setup-dashboard.js');
    $check(
        'SU7 ★ the script runs the check it follows with the staff tick, the first time at once, and follows quietly: a follow-up is asked as one, never dims the card, and an answer that says the same as the last one leaves the card as it is',
        [
            str_contains($script, "fetch(opts.tickUrl, { method: 'POST', body: body, credentials: 'same-origin' })"),
            str_contains($script, "requestCard(opts.cardUrl + '&follow=1', null, null, true);"),
            str_contains($script, '(followed === 0 ? 0 : FOLLOW_MS)'),
            preg_match('~if \(!quiet\) \{[^}]*followed = 0;[^}]*node\.classList\.add\(\'is-busy\'\);\s*\}~', $script) === 1,
            substr_count($script, "classList.add('is-busy')"),
            str_contains($script, 'if (quiet && inside === lastInside) {'),
        ],
        [true, true, true, true, 1, true],
    );
    $check(
        'SU7 ★ a card swapped in keeps open or folded as the card before it was, a finished checklist included',
        [str_contains($script, "if (shown === 'open' || shown === 'collapsed') {"), str_contains($script, 'fresh.setAttribute(SEL.stateAttr, shown);')],
        [true, true],
    );
    $dashboard = (string) file_get_contents(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/dashboard/default.php');
    $check(
        'SU7 ★ the Dashboard hands the card the runner\'s staff tick, which a manager may ask for',
        [str_contains($dashboard, "'tickUrl'      => Route::_('index.php?option=com_alfa&task=runner.tick&format=raw', false),"), method_exists(RunnerController::class, 'tick')],
        [true, true],
    );

    // ── SU8 ───────────────────────────────────────────────────────────────────
    // A notification written inside a transaction waits in the connection's notice journal until the commit: what the
    // kept checklist raises or clears is read there.
    echo "SU8 the notification\n";
    $ops = static fn (): array => array_values(array_map(
        static fn (array $entry): string => (string) ($entry['op']['op'] ?? ''),
        array_filter(PostCommit::journaled($db), static fn (array $entry): bool => ($entry['op']['key'] ?? '') === SetupHelper::NOTIFICATION_KEY),
    ));
    $store->store(summary: ['required_missing' => 1] + (array) $store->summary(), rowsBySection: [SetupChecklistStore::SECTION => $kept]);
    $opsBefore = $ops();
    SetupHelper::follow();
    $check('SU8 ★ raised with a required step missing', \array_slice($ops(), \count($opsBefore)), ['push']);
    $standing = NotificationHelper::exists(SetupHelper::NOTIFICATION_KEY);
    $store->store(summary: ['required_missing' => 0] + (array) $store->summary(), rowsBySection: [SetupChecklistStore::SECTION => $kept]);
    $opsBefore = $ops();
    SetupHelper::follow();
    $check('SU8 ★ cleared with none missing, the notification standing in the copy', [$standing, \array_slice($ops(), \count($opsBefore))], [true, ['clear']]);

    // ── SU9 ───────────────────────────────────────────────────────────────────
    echo "SU9 no page judges a step\n";
    $helper = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Helper/SetupHelper.php');
    $dispatcher = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Dispatcher/Dispatcher.php');
    $check('SU9 the helper runs a step only where the job keeps it', substr_count($helper, '->run()'), 1);
    $check('SU9 the dispatcher calls the one read of the kept summary', str_contains($dispatcher, 'SetupHelper::sync()') && str_contains($helper, '$summary = (new SetupChecklistStore())->summary();'), true);

    // ── SU10, SU11: one run with two broken plugin steps, under a language without the component's file ───────────
    echo "SU10 a step that throws fails alone, SU11 no core step needs the administrator application
";
    $broken = static function (CollectSetupChecksEvent $event): void {
        $event->add('alfa.suite', 'suite.probe_throws', 'COM_ALFA_SETUP_CHECK_ITEM_LABEL')
            ->tier(SetupCheck::TIER_REQUIRED)
            ->reason('COM_ALFA_SETUP_CHECK_ITEM_REASON')
            ->probe(static function (): bool {
                throw new \RuntimeException('the suite probe failed');
            });
        $event->add('alfa.suite', 'suite.choices_throw', 'COM_ALFA_SETUP_CHECK_MENU_LABEL')
            ->tier(SetupCheck::TIER_RECOMMENDED)
            ->reason('COM_ALFA_SETUP_CHECK_MENU_REASON')
            ->probe(static fn (): bool => false)
            ->choice('menutype', 'COM_ALFA_SETUP_MENU_TARGET_LABEL', static function (): array {
                throw new \RuntimeException('the suite choices failed');
            })
            ->provision(static fn (array $answers = []): array => []);
    };
    $appLanguage = $app->getLanguage();
    $bare = new Language($appLanguage->getTag(), false);
    $hadKeyBefore = $bare->hasKey('COM_ALFA_SETUP_CHECK_FAILED');
    $app->getDispatcher()->addListener(CollectSetupChecksEvent::NAME, $broken);
    $app->loadLanguage($bare);
    Factory::$language = $bare;

    try {
        $listed = SetupHelper::checks();
        $run = new JobRun(id: 0, handler: SetupChecklistJob::NAME, scopeKey: SetupChecklistJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
        $chunks = 0;

        do {
            $chunk = $job->chunk($run, 3);
            $chunks++;
            $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
        } while (!$chunk->finished && $chunks < 1000);
    } finally {
        $app->getDispatcher()->removeListener(CollectSetupChecksEvent::NAME, $broken);
        $app->loadLanguage($appLanguage);
        Factory::$language = $appLanguage;
    }

    $kept = $store->rows(section: SetupChecklistStore::SECTION)['rows'];
    $byIdentity = [];

    foreach ($kept as $row) {
        $byIdentity[$row['owner_group'] . '/' . $row['owner_name'] . ':' . $row['id']] = $row;
    }

    $failedRow = static fn (?array $row): array => [
        $row['state'] ?? null,
        $row['reason'] ?? null,
        $row['provisionable'] ?? null,
        $row['choices'] ?? null,
    ];
    $probeRow = $byIdentity['alfa/suite:suite.probe_throws'] ?? null;
    $choicesRow = $byIdentity['alfa/suite:suite.choices_throw'] ?? null;
    $result = json_decode((string) $chunk->result, true);
    $check('SU10 ★ the run finished with every listed step kept, the two broken ones among them', [$chunk->finished, array_keys($byIdentity) === array_keys($listed), isset($probeRow, $choicesRow)], [true, true, true]);
    $check('SU10 ★ the step whose probe threw: not checked, with why, no fix', [...$failedRow($probeRow), str_contains((string) ($probeRow['reason_args'][0] ?? ''), 'the suite probe failed')], [SetupCheck::STATE_WARN, 'COM_ALFA_SETUP_CHECK_FAILED', false, [], true]);
    $check('SU10 ★ the step whose choices threw: not checked, with why, no fix', [...$failedRow($choicesRow), str_contains((string) ($choicesRow['reason_args'][0] ?? ''), 'the suite choices failed')], [SetupCheck::STATE_WARN, 'COM_ALFA_SETUP_CHECK_FAILED', false, [], true]);
    $requiredOpen = \count(array_filter($kept, static fn (array $row): bool => $row['tier'] === SetupCheck::TIER_REQUIRED && $row['state'] !== SetupCheck::STATE_PASS));
    $check('SU10 ★ the required one is counted as not done', [(int) ($store->summary()['required_missing'] ?? -1), $requiredOpen >= 1], [$requiredOpen, true]);

    $kept = NotificationText::unpack($result['sentence'] ?? '');
    $said = $kept instanceof NotificationText ? NotificationText::read(text: $kept) : '';
    $check('SU11 ★ a run under a language without the component\'s file keeps its sentence as keys and loads the file for the plugins\' steps', [$hadKeyBefore, $bare->hasKey('COM_ALFA_SETUP_CHECK_FAILED'), $kept instanceof NotificationText], [false, true, true]);
    $check('SU11 ★ the sentence is said for its reader, in words', $said !== '' && !str_contains($said, 'COM_ALFA_'), true);

    // The HTTPS step under each setting, on this request, which is https.
    $https = null;

    foreach ((new CoreSetupProvider())->checks() as $coreCheck) {
        if ($coreCheck->id === 'https.enforced') {
            $https = $coreCheck;
        }
    }

    $forceSsl = $app->get('force_ssl');
    $liveSite = $app->get('live_site');
    $httpsUnder = static function (int $force, string $site) use ($app, $https): ?string {
        $app->set('force_ssl', $force);
        $app->set('live_site', $site);

        return $https?->run();
    };

    try {
        $answers = [$httpsUnder(0, ''), $httpsUnder(2, ''), $httpsUnder(0, 'https://shop.example')];
    } finally {
        $app->set('force_ssl', $forceSsl);
        $app->set('live_site', $liveSite);
    }

    $check('SU11 ★ the HTTPS step reads the configuration, never the request: open on this https request with Force HTTPS off, done with it on, done with an https site address', $answers, [SetupCheck::STATE_FAIL, SetupCheck::STATE_PASS, SetupCheck::STATE_PASS]);
    $provider = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/Setup/CoreSetupProvider.php');
    $read = [];

    foreach (['Uri::', 'Route::', 'isClient(', 'getIdentity(', 'getSession(', 'getInput(', 'getMenu(', 'getUser('] as $call) {
        if (str_contains($provider, $call)) {
            $read[] = $call;
        }
    }

    $check('SU11 ★ no core step reads the request, the user, the session or the router', $read, []);
    $check('SU11 ★ the notification gives the administrator\'s address as it is, never routed', [str_contains($helper, 'Route::'), str_contains($helper, "'url' => 'index.php?option=com_alfa&view=dashboard'")], [false, true]);
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    $db->transactionRollback();
    ProcessSeam::unseal();
}

echo "census\n";
$check('the run\'s rows are found where they are, in its copies of these tables, by the read of the shop\'s below', $runner->found(), ['alfa_meta', 'alfa_notifications', 'alfa_tasks']);
$check('★ no row of the run\'s is in the shop\'s queue, its bells or its facts, which the shop writes too', $runner->left(arm: 'census'), []);
$check('no shop row was changed and nothing was written outside this process\'s copies: the runner\'s tables were the copies alone', ProcessSeam::untouched(), []);

echo "\nsetup checklist: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

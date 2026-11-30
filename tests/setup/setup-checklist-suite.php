<?php

/**
 * THE STORE-SETUP CHECKLIST IS A STORED RESULT: ITS JOB JUDGES THE STEPS, EVERY PAGE READS WHAT IT KEPT, AND A PRODUCT
 * SAVE MARKS IT OUT OF DATE INSTEAD OF JUDGING IT AGAIN.
 *
 *   SU1  ★ the job is core's, under its name, light, every six hours, labelled for staff;
 *   SU2  ★ a product save marks the kept checklist out of date and owes a run five minutes later (a burst of saves is
 *        judged once); a save of an entity no step reads writes nothing (run outside the transaction, the shop's own
 *        mark and jobs put back after);
 *   SU3  ★ never kept: the checklist read has no step and no moment, and its first run is owed;
 *   SU4  ★ the job, run step by step in this process (one step of the checklist a chunk), keeps one row a step, in
 *        the order the steps are listed, each with the answer the step gives when run on its own; the summary counts
 *        the required steps not done; the job's own result is the counts and a sentence;
 *   SU5  ★ the checklist read is the kept rows: counted, ordered by priority, dated by the run that kept them;
 *   SU6  ★ ignoring a step and showing it again change the checklist read at once and keep nothing new: the kept run
 *        is the same;
 *   SU7  ★ out of date after a change marked; the card says where the kept checklist stands, and says it is checking
 *        (data-checking) while a run is owed;
 *   SU8  ★ the notification follows the kept checklist: raised with required steps missing, cleared without;
 *   SU9  no page judges a step: the helper runs a step only to keep it, the dispatcher reads the kept summary only.
 *
 * SU3 to SU9 run inside one transaction that is rolled back; a census of the touched tables is taken before and after
 * on a second connection.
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

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SetupChecklistJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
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
$app->loadIdentity(new User($superId));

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

$config = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($config->get('dbtype'), [
    'host' => $config->get('host'), 'user' => $config->get('user'), 'password' => $config->get('password'),
    'database' => $config->get('db'), 'prefix' => $p,
]);
$tables = ['#__alfa_meta', '#__alfa_tasks', '#__alfa_notifications'];
$census = static function () use ($oracle, $tables): array {
    $counts = [];

    foreach ($tables as $table) {
        $counts[$table] = (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($table))->loadResult();
    }

    return $counts;
};
$before = $census();
$staleName = SetupChecklistStore::key() . '.stale';
$jobIds = static fn (): array => array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND handler = " . $db->quote(SetupChecklistJob::NAME),
)->loadColumn() ?: []);

// ── SU1 ──────────────────────────────────────────────────────────────────────
echo "SU1 the job\n";
$policy = Runner::handler(name: SetupChecklistJob::NAME)?->policy();
$check('SU1 ★ the handler is core\'s, under its name, declared', [Runner::handler(name: SetupChecklistJob::NAME) instanceof SetupChecklistJob, \in_array(SetupChecklistJob::NAME, Runner::coreHandlerNames(), true)], [true, true]);
$check('SU1 ★ light, every six hours, labelled, one run for asks that come while it runs', [$policy?->weight, $policy?->everyMinutes, $policy?->label, $policy?->rerunOnMerge], [JobPolicy::LIGHT, 360, 'COM_ALFA_TASKS_HANDLER_SETUP_CHECKLIST', false]);

// ── SU2: a product save, outside any transaction, put back after ─────────────
echo "SU2 a product save marks it and owes a run later\n";
$staleBefore = $db->setQuery("SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote($staleName))->loadResult();
$jobsBefore = $jobIds();

try {
    $moment = gmdate('Y-m-d H:i:s');
    SetupHelper::invalidateFor('item');
    $staleAfter = (string) $db->setQuery("SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote($staleName))->loadResult();
    $owed = array_values(array_diff($jobIds(), $jobsBefore));
    // The product save's run waits the minutes a burst of saves is gathered in, unless a run was waiting already.
    $owedRow = $owed === [] ? null : $db->setQuery(
        "SELECT state, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(3), run_after) AS wait FROM `{$p}alfa_tasks` WHERE id = " . (int) $owed[0],
    )->loadAssoc();
    $check('SU2 ★ the product save marks the kept checklist out of date at its moment', $staleAfter >= $moment, true);
    $check('SU2 ★ and owes one run, a few minutes later', [$owedRow['state'] ?? null, (int) ($owedRow['wait'] ?? 0) > (SetupChecklistStore::PRODUCT_SAVE_MINUTES - 1) * 60], [$jobsBefore === [] ? 'pending' : null, $jobsBefore === []]);
    $markBefore = $staleAfter;
    $jobsNow = $jobIds();
    sleep(1);
    SetupHelper::invalidateFor('order');
    $check('SU2 a save no step reads marks nothing and owes nothing', [(string) $db->setQuery("SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote($staleName))->loadResult(), $jobIds()], [$markBefore, $jobsNow]);
} finally {
    $added = array_values(array_diff($jobIds(), $jobsBefore));

    if ($added !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id IN (" . implode(',', $added) . ')')->execute();
    }

    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote($staleName))->execute();

    if ($staleBefore !== null) {
        $db->setQuery("INSERT INTO `{$p}alfa_meta` (name, value) VALUES (" . $db->quote($staleName) . ', ' . $db->quote((string) $staleBefore) . ')')->execute();
    }
}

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
    $candidate = null;

    foreach ($read['checks'] as $row) {
        if (!empty($row['ignorable']) && $row['state'] !== SetupCheck::STATE_PASS) {
            $candidate = $row;

            break;
        }
    }

    if ($candidate === null) {
        echo "  skip  SU6: the shop has no step to ignore (every optional and recommended step is done)\n";
    } else {
        $owner = $candidate['owner_group'] . '.' . $candidate['owner_name'];
        $ignored = SetupHelper::ignore(owner: $owner, checkId: (string) $candidate['id']);
        $after = SetupHelper::status();
        $flag = null;

        foreach ($after['checks'] as $row) {
            if ($row['id'] === $candidate['id'] && $row['owner_name'] === $candidate['owner_name']) {
                $flag = $row['ignored'];
            }
        }

        $check('SU6 ★ an ignored step is read ignored at once, counted apart, nothing judged again', [$ignored['ok'], $flag, $after['counts']['ignored'], (string) ($store->summary()['run'] ?? '')], [true, true, $read['counts']['ignored'] + 1, (string) $summary['run']]);
        SetupHelper::showAgain(owner: $owner, checkId: (string) $candidate['id']);
        $check('SU6 ★ shown again, back in its tier', SetupHelper::status()['counts'], $read['counts']);
    }

    // ── SU7 ───────────────────────────────────────────────────────────────────
    echo "SU7 out of date, and the card\n";
    sleep(1);
    SetupChecklistStore::markStale(db: $db);
    $check('SU7 ★ a change marked after the kept checklist leaves it out of date', $store->status()['state'], StoredResult::STATE_STALE);
    $card = SetupHelper::renderCard();
    $check('SU7 ★ the card says so, and is not checking', [str_contains($card, 'data-stored-state="stale"'), str_contains($card, 'data-checking="0"')], [true, true]);
    $checking = SetupHelper::renderCard(fresh: true);
    $check('SU7 ★ Check again owes a run due now, and the card follows it', [$store->status()['state'], str_contains($checking, 'data-checking="1"'), \count($jobIds())], [StoredResult::STATE_RUNNING, true, 1]);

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

    if (NotificationHelper::exists(SetupHelper::NOTIFICATION_KEY)) {
        $store->store(summary: ['required_missing' => 0] + (array) $store->summary(), rowsBySection: [SetupChecklistStore::SECTION => $kept]);
        $opsBefore = $ops();
        SetupHelper::follow();
        $check('SU8 ★ cleared with none missing', \array_slice($ops(), \count($opsBefore)), ['clear']);
    } else {
        echo "  skip  SU8 cleared: the shop holds no setup notification to clear\n";
    }

    // ── SU9 ───────────────────────────────────────────────────────────────────
    echo "SU9 no page judges a step\n";
    $helper = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Helper/SetupHelper.php');
    $dispatcher = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Dispatcher/Dispatcher.php');
    $check('SU9 the helper runs a step only where the job keeps it', substr_count($helper, '->run()'), 1);
    $check('SU9 the dispatcher calls the one read of the kept summary', str_contains($dispatcher, 'SetupHelper::sync()') && str_contains($helper, '$summary = (new SetupChecklistStore())->summary();'), true);
} finally {
    $db->transactionRollback();
}

echo "census\n";
$check('every table counted is as it was (second connection)', $census(), $before);

echo "\nsetup checklist: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

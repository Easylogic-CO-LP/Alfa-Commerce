<?php

/**
 * A PLUGIN'S JOB ASKED AGAIN: WHILE IT WAITS THE REQUEST JOINS IT, ONCE IT HAS STARTED IT RUNS ONCE MORE. SO DOES THE JOB
 * OF EVERY STORED RESULT.
 *
 * What the Example plugin's stock check says of itself, and every plugin's job is: one waiting or running job per
 * owner, name and scope (BackgroundWork::of($this)->job()->scope()->enqueue(), written by Runner::enqueue()). A request
 * while the job waits joins it, its data kept; a request once it has started marks it to run once more from the start
 * when it finishes, so it always ends having walked what was asked last. Every job a plugin declares reruns so,
 * whatever its weight and whether it calls other systems (PluginJob::policy()).
 *
 *   [PR1] ★ a plugin's declared job reruns on a request after its start: light, heavy, and one that calls out.
 *   [PR2] ★ a second request while the job waits joins it: the same job, its data kept, nothing to run again.
 *   [PR3] ★ a request once the job has started joins it and marks it to run once more from the start.
 *   [PR4] a request for another scope is a job of its own.
 *   [PR5] ★ the job of every stored result of core (the price check, the inventory audit, the orders' reconciliation,
 *         the setup checklist, the Dashboard's figures) reruns on a request after its start, as a plugin's does: a run
 *         judges the data as of its start, so a Check again or a change asked during it is checked by one more run.
 *   [PR6] ★ asked again while it waits, a stored result's job is joined and nothing runs again; asked once it has
 *         started, it is marked to run once more from the start (a probe job of the price check's handler, on a scope
 *         of its own, never the shop's own job).
 *   [T1]  every table of the shop's holds exactly the rows it held, read on a second connection by the shop's prefix,
 *         but those the shop writes on its own (harness BackgroundTables), and no table of the run is left; no
 *         statement of the run named a table outside its prefix (IsolatedRun::refused()); no job of the run's plugin
 *         and no probe of the price check's handler on the run's scope is in the shop's queue, which the count leaves
 *         out, the same read finding each in the run's queue, where they are.
 *
 * Fixtures: the declarations of a plugin of this run's own (an owner no installed plugin has) and its jobs, on a run of
 * the suite's own tables (harness IsolatedRun): the declarations laid with the shop's rows, the runner's queue empty,
 * its gates shut, so nothing runs; the run's drop takes every row.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/background/plugin-job-rerun-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResultJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\PluginJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\WorkDeclarations;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnRows.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
// The run, before anything reads the database: every table of the component under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows (the work
// declarations, the runner's slots with its gates shut), the queue empty; Joomla's other tables empty. The
// configuration names the run's prefix from here.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zpjrerun', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
};

echo "A plugin's job asked again: joined while it waits, run once more once it has started\n", str_repeat('=', 70), "\n";

/** Every table of the shop's, counted on the second connection by the shop's prefix (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);

$before = $census();
$run = strtolower(bin2hex(random_bytes(3)));
$owner = 'alfa.rerunprobe' . $run;

// The declarations and the runner's tables are the run's, the queue empty (on a run nothing is held in a copy).
try {
    // The plugin's declarations, as core reads them from it: the stock check, a heavy job and one that calls out.
    foreach ([['stock.check', 0, 0], ['heavy.walk', 1, 0], ['remote.call', 0, 1]] as [$name, $heavy, $callsOut]) {
        $declaration = (object) [
            'owner' => $owner, 'name' => $name, 'kind' => Tasks::TYPE_JOB, 'label' => 'PLG_ALFA_RERUNPROBE_JOB', 'covers' => '',
            'heavy' => $heavy, 'calls_out' => $callsOut, 'repeatable' => 0, 'urgent' => 0, 'every_minutes' => 0, 'tells_settled' => 0,
            'enabled' => 1, 'declared_at' => gmdate('Y-m-d H:i:s'),
        ];
        $db->insertObject(WorkDeclarations::TABLE, $declaration);
    }

    // [PR1]
    $reruns = [];

    foreach (['stock.check', 'heavy.walk', 'remote.call'] as $name) {
        $handler = Runner::handler(name: $name, owner: $owner);
        $reruns[$name] = $handler instanceof PluginJob ? $handler->policy()->rerunOnMerge : null;
    }

    $check('[PR1] ★ every job the plugin declares reruns on a request after its start: light, heavy, and one that calls out', $reruns,
        ['stock.check' => true, 'heavy.walk' => true, 'remote.call' => true]);

    /** A request for the product's check, as BackgroundWork writes it for the plugin: 15 minutes ahead. */
    $ask = static fn (int $itemId, string $note) => Runner::enqueue(
        handler: 'stock.check',
        scopeKey: 'stock.check:' . $itemId,
        payload: ['data' => ['item' => $itemId, 'note' => $note]],
        owner: $owner,
        notBefore: new \DateTimeImmutable('+15 minutes'),
    );
    $row = static fn (int $id): array => (array) $db->setQuery(
        'SELECT state, rerun, payload FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE id = ' . $id,
    )->loadAssoc();
    $dataOf = static fn (int $id): array => (array) (json_decode((string) ($row($id)['payload'] ?? ''), true)['data'] ?? []);

    // [PR2]
    $first = $ask(42, 'first');
    $second = $ask(42, 'second');
    $check('[PR2] ★ a second request while the job waits joins it: the same job, its data kept, nothing to run again', [
        $second->id === $first->id, $first->merged, $second->merged, $dataOf($first->id), (int) ($row($first->id)['rerun'] ?? -1),
    ], [true, false, true, ['item' => 42, 'note' => 'first'], 0]);

    // [PR3]
    OwnRows::update($db, substr(Tasks::TABLE, 3), ['state' => Tasks::STATE_RUNNING], ['id' => $first->id]);
    $third = $ask(42, 'third');
    $check('[PR3] ★ a request once the job has started joins it and marks it to run once more from the start', [
        $third->id === $first->id, $third->merged, (int) ($row($first->id)['rerun'] ?? -1), $dataOf($first->id), $row($first->id)['state'] ?? null,
    ], [true, true, 1, ['item' => 42, 'note' => 'first'], Tasks::STATE_RUNNING]);

    // [PR4]
    $otherProduct = $ask(43, 'other');
    $check('[PR4] a request for another product is a job of its own', [$otherProduct->id !== $first->id, $otherProduct->merged], [true, false]);

    // [PR5] core's stored results.
    $stored = [];

    foreach (Runner::coreHandlerNames() as $name) {
        $handler = Runner::handler(name: $name);

        if ($handler instanceof StoredResultJob) {
            $stored[$name] = $handler->policy()->rerunOnMerge;
        }
    }

    ksort($stored);
    $check('[PR5] the stored results\' jobs were found among core\'s handlers', \count($stored) >= 5, true);
    $check('[PR5] ★ the job of every stored result reruns on a request after its start', array_keys(array_filter($stored, static fn (bool $reruns): bool => !$reruns)), []);

    // [PR6] a probe of the price check's handler on a scope of its own, as an ask writes it.
    $probe = static fn () => Runner::enqueue(handler: PriceAuditJob::NAME, scopeKey: PriceAuditJob::NAME . ':rerunprobe' . $run, payload: []);
    $waiting = $probe();
    $again = $probe();
    $check('[PR6] ★ asked again while it waits, the stored result\'s job is joined and nothing is marked to run again',
        [$again->id === $waiting->id, $again->merged, (int) ($row($waiting->id)['rerun'] ?? -1)], [true, true, 0]);
    OwnRows::update($db, substr(Tasks::TABLE, 3), ['state' => Tasks::STATE_RUNNING], ['id' => $waiting->id]);
    $during = $probe();
    $check('[PR6] ★ asked once it has started, it is joined and marked to run once more from the start',
        [$during->id === $waiting->id, $during->merged, (int) ($row($waiting->id)['rerun'] ?? -1), $row($waiting->id)['state'] ?? null],
        [true, true, 1, Tasks::STATE_RUNNING]);
} catch (\Throwable $e) {
    $check('the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
}

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
// A queue, which the count leaves out, by its prefix: the run's plugin's jobs by their owner, and the probe of the
// price check's handler by its scope of the run's own, each counted.
$queuedIn = static fn (string $prefix): array => [
    'plugin' => (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($prefix . 'alfa_tasks') . ' WHERE owner = ' . $oracle->quote($owner))->loadResult(),
    'probe' => (int) $oracle->setQuery('SELECT COUNT(*) FROM ' . $oracle->quoteName($prefix . 'alfa_tasks') . ' WHERE scope_key = ' . $oracle->quote(PriceAuditJob::NAME . ':rerunprobe' . $run))->loadResult(),
];
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a second connection by the shop\'s prefix), no table of this run is left' . $counted['which'],
    [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] ★ no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);
$check('[T1] ★ no job of the run\'s plugin and no probe is in the shop\'s queue; the same read finds them in the run\'s queue, where they are (two jobs of the plugin, one probe)',
    [$queuedIn($sitePrefix), $queuedIn($p)], [['plugin' => 0, 'probe' => 0], ['plugin' => 2, 'probe' => 1]]);

echo "\nplugin job rerun: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * BACKGROUND OFFERS CANCEL ONLY WHERE CANCEL CAN WORK, AND CANCEL REFUSES IN WORDS OF ITS OWN.
 *
 * The Background screen shows Cancel on a row when TaskStaff::describe() marks it cancellable, and its Cancel (the
 * button and POST v1/alfa/tasks/{id}/cancel, both TaskStaff::act('cancel')) refuses with what WorkCancel::refusal()
 * says of the row: the one rule decides both. Before, a running task of an extension showed Cancel and pressing it
 * was refused, and the refusals were Mark resolved's sentences ("before you mark it resolved", "no longer failed or
 * held").
 *
 *   [C1] ★ on each kind of row, Cancel is offered exactly where it works: a waiting task and a waiting job of an
 *        extension are cancelled, a running job of an extension is asked to stop; a running task of an extension,
 *        finished work and core's correctness work are not offered Cancel, and Cancel refuses each with its reason
 *   [C2] a running job whose cancel was already asked is not offered Cancel again (the row says it was asked); asked
 *        again, Cancel refuses nothing and changes nothing; a task that does not exist is refused as finished
 *   [C3] ★ Cancel's refusals are its own: no reason refused with Cancel's sentence; no refusal of Cancel uses a key or
 *        a sentence of Mark resolved; each has its sentence in the language
 *   [T1] every table holds exactly the rows it held, read on a second connection; no row of the shop's changed and
 *        nothing was written outside this process's copies (ProcessSeam::untouched())
 *
 * Fixtures: rows of the run's own in this process's copy of the tasks table (harness ProcessSeam, which holds the
 * runner's tables, the queue empty): an extension's owner no installed plugin has, and one of core's jobs that is never
 * cancelled. Cancel writes there too, sealed (ProcessSeam::seal()); nothing runs, and the copies go with the
 * connection.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/background/cancel-offered-suite.php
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

use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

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
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

echo "Background offers Cancel only where Cancel can work, and Cancel refuses in words of its own\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$before = $census();
$run = strtolower(bin2hex(random_bytes(3)));
$owner = 'alfa-suite.cancel' . $run;

/** Cancel as staff ask it: '' when it went through, else the refusal's key and code. */
$cancel = static function (int $id, string $reason = 'suite: started by mistake'): array|string {
    try {
        TaskStaff::act(action: 'cancel', id: $id, userId: 0, reason: $reason);

        return '';
    } catch (\DomainException $e) {
        return [$e->getMessage(), $e->getCode(), TaskStaff::isRefusal(e: $e)];
    }
};

// The runner's tables in this process's copies, the queue empty, then the seal.
ProcessSeam::engage($db);
ProcessSeam::seal();

try {
    /** A row of the run's own, as the work writes one; never due. */
    $task = static function (array $row) use ($db, $owner): int {
        $object = (object) ($row + ['batch' => null, 'subject_type' => '', 'subject_id' => 0, 'scope_key' => null, 'weight' => 'light', 'priority' => 0,
            'rerun' => 0, 'payload' => '{}', 'history' => null, 'done_units' => 0, 'total_units' => 0, 'run_after' => '2999-01-01 00:00:00', 'claims' => 0,
            'failures' => 0, 'max_failures' => 6, 'last_error' => '', 'last_trigger' => '', 'origin' => 'cli', 'created_by' => 0, 'owner' => $owner,
            'handler' => 'suite', 'cancel_requested' => 0, 'background' => 0, 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $db->insertObject(Tasks::TABLE, $object, 'id');

        return (int) $object->id;
    };

    $rows = [
        'a waiting task of an extension' => $task(['type' => Tasks::TYPE_SINGLE, 'state' => Tasks::STATE_PENDING]),
        'a running task of an extension' => $task(['type' => Tasks::TYPE_SINGLE, 'state' => Tasks::STATE_RUNNING, 'started_at' => gmdate('Y-m-d H:i:s')]),
        'a waiting job of an extension' => $task(['type' => Tasks::TYPE_JOB, 'state' => Tasks::STATE_PENDING]),
        'a running job of an extension' => $task(['type' => Tasks::TYPE_JOB, 'state' => Tasks::STATE_RUNNING, 'started_at' => gmdate('Y-m-d H:i:s')]),
        'a finished task of an extension' => $task(['type' => Tasks::TYPE_SINGLE, 'state' => Tasks::STATE_FAILED, 'failures' => 1]),
        'core\'s waiting reconciliation' => $task(['type' => Tasks::TYPE_JOB, 'state' => Tasks::STATE_PENDING, 'owner' => 'com_alfa', 'handler' => ReconciliationJob::NAME]),
    ];
    $asked = $task(['type' => Tasks::TYPE_JOB, 'state' => Tasks::STATE_RUNNING, 'started_at' => gmdate('Y-m-d H:i:s'), 'cancel_requested' => 1]);

    check('core\'s reconciliation is work that is never cancelled (its policy)', Runner::handler(name: ReconciliationJob::NAME)?->policy()->cancellable, false);

    /** The rows as Background reads and describes them. */
    $described = static function (array $ids) use ($db): array {
        $read = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(TaskStaff::COLUMNS))
                ->select(TaskStaff::workSql(db: $db) . ' AS ' . $db->quoteName('work'))
                ->select(TaskStaff::drivenSql(db: $db) . ' AS ' . $db->quoteName('driven'))
                ->select(TaskStaff::checkpointSql(db: $db) . ' AS ' . $db->quoteName('checkpoint'))
                ->from($db->quoteName(Tasks::TABLE))
                ->whereIn($db->quoteName('id'), array_values($ids)),
        )->loadAssocList('id') ?: [];
        $out = [];

        foreach (TaskStaff::describe(rows: array_values($read))['rows'] as $row) {
            $out[(int) $row['id']] = $row;
        }

        return $out;
    };
    // A row's state and whether its cancel was asked, as text and a number whatever types the driver answers in.
    $state = static function (int $id) use ($db): array {
        $row = (array) $db->setQuery('SELECT state, cancel_requested FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE id = ' . $id)->loadRow();

        return [(string) ($row[0] ?? ''), (int) ($row[1] ?? -1)];
    };

    // [C1] Offered as Background draws the rows, then Cancel asked on each.
    $offered = $described([...array_values($rows), $asked]);
    $outcomes = [];

    foreach ($rows as $label => $id) {
        $outcome = $cancel($id);
        $outcomes[$label] = [(bool) ($offered[$id]['cancellable'] ?? false), $outcome, $state($id)];
    }

    $notCancellable = static fn (string $key): array => [$key, TaskStaff::REFUSED_NOT_CANCELLABLE, true];
    check('[C1] ★ each row: offered Cancel, what Cancel answers, its state after', $outcomes, [
        'a waiting task of an extension' => [true, '', [Tasks::STATE_CANCELLED, 0]],
        'a running task of an extension' => [false, $notCancellable('COM_ALFA_TASKS_CANCEL_RUNNING_TASK'), [Tasks::STATE_RUNNING, 0]],
        'a waiting job of an extension' => [true, '', [Tasks::STATE_CANCELLED, 0]],
        'a running job of an extension' => [true, '', [Tasks::STATE_RUNNING, 1]],
        'a finished task of an extension' => [false, $notCancellable('COM_ALFA_TASKS_CANCEL_FINISHED'), [Tasks::STATE_FAILED, 0]],
        'core\'s waiting reconciliation' => [false, $notCancellable('COM_ALFA_TASKS_CANCEL_NEVER'), [Tasks::STATE_PENDING, 0]],
    ]);
    check('[C1] ★ the one rule: Cancel is offered on a row exactly where it goes through', array_map(
        static fn (array $outcome): bool => $outcome[0] === ($outcome[1] === ''),
        $outcomes,
    ), array_fill_keys(array_keys($rows), true));

    // [C2]
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) + 1000 FROM ' . $db->quoteName(Tasks::TABLE))->loadResult();
    check('[C2] a running job whose cancel was asked: not offered again; asked again, nothing refused and nothing changed; a task that does not exist refused as finished', [
        (bool) ($offered[$asked]['cancellable'] ?? true), $cancel($asked), $state($asked), $cancel($missing),
    ], [false, '', [Tasks::STATE_RUNNING, 1], $notCancellable('COM_ALFA_TASKS_CANCEL_FINISHED')]);

    // [C3]
    $unreasoned = $task(['type' => Tasks::TYPE_JOB, 'state' => Tasks::STATE_PENDING]);
    $noReason = $cancel($unreasoned, '   ');
    $cancelKeys = ['COM_ALFA_TASKS_CANCEL_REASON_REQUIRED', 'COM_ALFA_TASKS_CANCEL_FINISHED', 'COM_ALFA_TASKS_CANCEL_NEVER', 'COM_ALFA_TASKS_CANCEL_RUNNING_TASK', 'COM_ALFA_TASKS_CANCEL_STARTING'];
    $resolveKeys = ['COM_ALFA_TASKS_REASON_REQUIRED', 'COM_ALFA_TASKS_ACTION_GONE'];
    $refusedWith = array_values(array_unique(array_filter(array_map(
        static fn (array|string $outcome): string => \is_array($outcome) ? (string) $outcome[0] : '',
        [...array_column($outcomes, 1), $noReason],
    ))));
    check('[C3] ★ no reason: refused with Cancel\'s own sentence (the reason refusal), the job kept waiting', [$noReason, $state($unreasoned)], [
        ['COM_ALFA_TASKS_CANCEL_REASON_REQUIRED', TaskStaff::REFUSED_NO_REASON, true], [Tasks::STATE_PENDING, 0],
    ]);
    check('[C3] ★ no refusal of Cancel uses a key or a sentence of Mark resolved; each has its sentence', [
        array_values(array_intersect($refusedWith, $resolveKeys)),
        array_values(array_intersect(array_map([Text::class, '_'], $cancelKeys), array_map([Text::class, '_'], $resolveKeys))),
        array_values(array_filter($cancelKeys, static fn (string $key): bool => Text::_($key) === $key)),
    ], [[], [], []]);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'no Throwable');
} finally {
    ProcessSeam::unseal();
}

// [T1]
$after = $census();
$moved = [];

foreach ($before as $table => $count) {
    if (($after[$table] ?? null) !== $count) {
        $moved[$table] = [$count, $after[$table] ?? null];
    }
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[T1] no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo str_repeat('=', 70), "\ncancel offered: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

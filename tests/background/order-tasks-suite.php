<?php

/**
 * ON A RUN, THE RUN'S WORK FINISHED: NO TASK OF ITS ORDERS IS LEFT PENDING, RUNNING OR FAILED.
 *
 * tests/background/OrderTasks.php reads the tasks of a suite's own orders. On a run of its own tables (harness
 * IsolatedRun) the queue is the run's and keeps every task as history, so a suite proves its work finished by
 * unfinished(): no task of its orders is left pending, running or failed, by its state, read from the run's queue. The
 * queue here is a stand-in: SQLite in memory, holding the run's tasks.
 *
 *   [OT1] ★ unfinished() names no task of the orders that ran (done, resolved, cancelled) and names one left pending,
 *         one running and one failed, each as "#id handler state, order #n" and its last error where it has one; a
 *         task of another order, and one about a record of another kind with the order's id, are never named; no
 *         order asked, no line
 *   [OT2] left() still names every task of the orders, whatever its state
 *
 *   php tests/background/order-tasks-suite.php joomla=<docroot>     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/administrator/includes/defines.php') || !\extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Run with joomla=<docroot> and PHP's pdo_sqlite: the suite's queue is SQLite in memory.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once __DIR__ . '/OrderTasks.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');

use Joomla\Database\Sqlite\SqliteDriver;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The run's work finished\n" . str_repeat('=', 70) . "\n";

/** The run's queue in memory: its order 41's tasks in the states given, beside another order's and a document's. */
$queue = static function (array $states): SqliteDriver {
    $db = new SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'ot_']);
    $db->connect();
    $db->setQuery('CREATE TABLE `#__alfa_tasks` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `handler` TEXT NOT NULL, `state` TEXT NOT NULL,'
        . ' `subject_type` TEXT NOT NULL DEFAULT \'\', `subject_id` INTEGER NOT NULL DEFAULT 0, `last_error` TEXT)')->execute();

    foreach ([...array_map(static fn (string $state): array => ['order.status_email', $state, 'order', 41], $states),
        ['order.status_email', 'pending', 'order', 43], ['notice', 'pending', 'document', 41]] as [$handler, $state, $kind, $id]) {
        $error = $state === 'failed' ? 'Sending mail is switched off, so nothing was sent.' : '';
        $db->setQuery('INSERT INTO `#__alfa_tasks` (`handler`, `state`, `subject_type`, `subject_id`, `last_error`) VALUES ('
            . $db->quote($handler) . ', ' . $db->quote($state) . ', ' . $db->quote($kind) . ', ' . (int) $id . ', ' . $db->quote($error) . ')')->execute();
    }

    return $db;
};

// ── OT1 ─────────────────────────────────────────────────────────────────────
echo "OT1 unfinished()\n";
$check('[OT1] ★ the tasks that ran are no failure; one left pending, one running and one failed are each named, with its last error; another order\'s and a document\'s never; no order asked, no line', [
    OrderTasks::unfinished(db: $queue(['done', 'resolved', 'cancelled']), orderIds: [41]),
    OrderTasks::unfinished(db: $queue(['done', 'pending']), orderIds: [41]),
    OrderTasks::unfinished(db: $queue(['running', 'failed', 'done']), orderIds: [41]),
    OrderTasks::unfinished(db: $queue(['pending']), orderIds: []),
], [
    [],
    ['#2 order.status_email pending, order #41'],
    ['#1 order.status_email running, order #41', '#2 order.status_email failed, order #41: Sending mail is switched off, so nothing was sent.'],
    [],
]);

// ── OT2 ─────────────────────────────────────────────────────────────────────
echo "OT2 left()\n";
$check('[OT2] left() still names every task of the order, whatever its state', OrderTasks::left(db: $queue(['done', 'pending']), orderIds: [41]), [
    '#1 order.status_email done, order #41', '#2 order.status_email pending, order #41',
]);

echo "\norder tasks: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

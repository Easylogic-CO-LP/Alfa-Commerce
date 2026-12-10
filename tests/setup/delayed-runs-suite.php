<?php

/**
 * A SUITE WITHDRAWS ONLY THE DELAYED RUNS OF ITS OWN.
 * tests/background/DelayedRuns.php withdraws, at a suite's teardown, the delayed runs of the shop's checks that the
 * suite's writes owed. Those jobs are the shop's whole scope (the scope is the job's name), so a run took every one owed
 * while it ran, whoever caused it: a person's save in the admin owed one too.
 *   [DR1] ★ withdraw() takes only the delayed runs whose row names the run, as ShopChanges::namesRun() reads a row:
 *         one a user the run made queued, one about the run's order with no user; a person's and the shop's own (no
 *         user, no record) stay, each printed as an ENV line; left() names the run's before and none after
 *   [DR2] ★ in a suite of the seam (seam: true) nothing is withdrawn while this process holds no copy of the queue,
 *         and it says so; holding one, the run's own go as in DR1
 *
 * A database of its own in memory: nothing connects, nothing is written.
 *
 *   php tests/setup/delayed-runs-suite.php joomla=<docroot>     (from the repository)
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

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');

require_once \dirname(__DIR__) . '/harness/FixtureIds.php';
require_once \dirname(__DIR__) . '/background/DelayedRuns.php';

use Joomla\Database\Mysqli\MysqliDriver;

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

echo "The delayed runs of the run's own\n" . str_repeat('=', 70) . "\n";

/**
 * The shop's queue in memory, holding only delayed runs owed since the run began and not started (what the condition of
 * DelayedRuns names): a read of the queue answers its rows, a DELETE takes away the rows of the ids it names.
 */
final class OwedQueue extends MysqliDriver
{
    /** How many rows the last DELETE took. */
    private int $affected = 0;

    /** @param list<array<string, int|string|null>> $rows */
    public function __construct(public array $rows)
    {
        parent::__construct(['prefix' => 'dr_']);
    }

    public function connect()
    {
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        $this->sql = $this->replacePrefix((string) $query);

        return $this;
    }

    /** The queue's rows, the columns the read names. */
    public function loadAssocList($key = '', $column = '')
    {
        if (preg_match('/^SELECT (.+) FROM `dr_alfa_tasks` WHERE /', (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a read of the queue: ' . $this->sql);
        }

        $named = array_map(static fn (string $one): string => trim($one, ' `'), explode(',', $m[1]));

        return array_map(static fn (array $row): array => array_intersect_key($row, array_flip($named)), $this->rows);
    }

    public function execute()
    {
        if (preg_match('/^DELETE FROM `dr_alfa_tasks` WHERE `id` IN \(([0-9,]+)\) AND /', (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a withdrawal by ids: ' . $this->sql);
        }

        $ids = array_map('intval', explode(',', $m[1]));
        $before = \count($this->rows);
        $this->rows = array_values(array_filter($this->rows, static fn (array $row): bool => !\in_array((int) $row['id'], $ids, true)));
        $this->affected = $before - \count($this->rows);

        return true;
    }

    public function getAffectedRows()
    {
        return $this->affected;
    }
}

// The run made user 501 and order 41. Owed while it ran: a run its user queued (2), one about its order with no user
// (3), one a person queued (4, user 7) and one the shop's own work queued (5, no user, no record).
FixtureIds::record('users', 501);
FixtureIds::record('alfa_orders', 41);
$owed = static fn (): OwedQueue => new OwedQueue([
    ['id' => 2, 'handler' => 'orders.reconciliation', 'created_by' => 501, 'subject_type' => null, 'subject_id' => null],
    ['id' => 3, 'handler' => 'setup.checklist', 'created_by' => 0, 'subject_type' => 'order', 'subject_id' => 41],
    ['id' => 4, 'handler' => 'setup.checklist', 'created_by' => 7, 'subject_type' => null, 'subject_id' => null],
    ['id' => 5, 'handler' => 'orders.reconciliation', 'created_by' => 0, 'subject_type' => null, 'subject_id' => null],
]);
$line = static fn (int $id, string $handler, int $user): string => "  ENV   [delayed] #__alfa_tasks row {$id}: job {$handler}, created_by {$user}, a delayed run of the shop's checks owed while the run ran that names nothing of the run's: not withdrawn\n";
$ids = static fn (OwedQueue $db): array => array_map(static fn (array $row): int => (int) $row['id'], $db->rows);

// ── DR1 ─────────────────────────────────────────────────────────────────────
echo "DR1 the run's own only\n";
$db = $owed();
$leftBefore = DelayedRuns::left(db: $db, since: '2026-12-10 09:00:00.000000');
ob_start();
$withdrawn = DelayedRuns::withdraw(db: $db, since: '2026-12-10 09:00:00.000000');
$said = (string) ob_get_clean();
$check('[DR1] ★ the run\'s own go, the one its user queued and the one about its order with no user; a person\'s and the shop\'s own stay, each an ENV line; left() names the run\'s two before and none after', [
    $leftBefore, $withdrawn, $ids($db), $said, DelayedRuns::left(db: $db, since: '2026-12-10 09:00:00.000000'),
], [
    [2, 3], 2, [4, 5], $line(4, 'setup.checklist', 7) . $line(5, 'orders.reconciliation', 0), [],
]);

// ── DR2 ─────────────────────────────────────────────────────────────────────
echo "DR2 a suite of the seam\n";
$seamTables = new ReflectionProperty(ProcessSeam::class, 'tables');
$held = $seamTables->getValue();
$refused = $owed();
ob_start();
$none = DelayedRuns::withdraw(db: $refused, since: '2026-12-10 09:00:00.000000', seam: true);
$refusal = (string) ob_get_clean();
$seamTables->setValue(null, ['alfa_tasks' => true]);

try {
    $copy = $owed();
    ob_start();
    $taken = DelayedRuns::withdraw(db: $copy, since: '2026-12-10 09:00:00.000000', seam: true);
    ob_end_clean();
} finally {
    $seamTables->setValue(null, $held);
}

$check('[DR2] ★ seam: true, while this process holds no copy of the queue: nothing withdrawn, said; holding one: the run\'s own go', [
    $none, $ids($refused), $refusal, $taken, $ids($copy),
], [
    0, [2, 3, 4, 5], "  teardown: the delayed runs are not withdrawn: this suite's queue is the seam's copy, which this process does not hold, and the shop's queue is never touched\n", 2, [4, 5],
]);

echo "\ndelayed runs: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

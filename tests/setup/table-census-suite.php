<?php

/**
 * A SUITE'S CENSUS OF THE SITE'S TABLES COUNTS ITS OWN LEAKS, AND NOT JOOMLA'S FIRST-USE REGISTRIES.
 *
 * A suite counts the rows of every table of the site before and after its run (tests/harness/BackgroundTables.php,
 * census() and judge()). Build 73's comparison: on the clean site, laid fresh for the run, checkout-field-delete's T1
 * found #__finder_types from 0 to 5. A checkout field's delete fires Joomla's onContentAfterDelete, as every Joomla
 * model's delete does; Content - Smart Search loads the finder plugins for the first time on that site, and each
 * registers its content type when it is made. Nothing was indexed (#__finder_links 0). That is Joomla's own registry
 * filled on first use: the environment, judged by what was added, never by leaving the table out by its name.
 *
 *   [TC1] ★ a registry of Joomla's that only gained rows while its feature's table did not move is a first-use
 *         registration, named with both counts; it counts nothing
 *   [TC2] ★ the same registry is counted when its feature's table moved too (something was indexed), when it lost
 *         rows, or when its feature's table is not there
 *   [TC3] another table that moved or was removed counts, with its counts; a table only the second census has is left;
 *         a table the shop writes on its own is a note, not counted; the names with #__ or with the site's prefix; the
 *         moved and left tables named for the arm's label; say() prints the first-use lines as ENV and the note
 *   [TC4] ★ the census reads every table of the site's prefix but its sessions, each by its rows, the prefix's
 *         underscore matched as itself
 *   [TC5] ★ the census counts every row of every table, the users' tables too, whatever users the run made: they are
 *         the run's tables' or its copies' (OwnShop), never a row a census reads, so none is left out of a count
 *   [TC6] ★ rowsOf() counts a run's rows in the tables a census leaves out by the ids that name them, a table each; an
 *         action log line is the run's by its user, never by an item_id of the run's, which may be another extension's
 *         row; a table the census judges by its count is not read
 *   [TC8] ★ the queue's rows made while the run ran (after its highest id as the window opened, opens()) that none
 *         of the run's ids names are each one ENV line (others(), say()): id, kind, scope_key, created_by; a row the
 *         ids name, and a row made before the window, are not; an id 0 names nothing; an id column the queue does not
 *         have is not read; with no ids every row made meanwhile is a line
 *   [TC10] ★ a task about a record the run made is the run's whoever queued it, the shop's work with no user
 *          (created_by 0) too, as ShopChanges::namesRun() reads a task (SUBJECTS, the records FixtureIds holds):
 *          rowsOf() counts it, with no ids too, and others() prints no line of it; a task about another order, or
 *          about a record of another kind with the run's order's id, is not the run's; the suite's in-memory double
 *          proves the read with such a task of no user about the run's order, named while there and not once gone
 *   [TC11] ★ the census lists the site's media folders (FILES): a file and a folder another process leaves behind are
 *          left, each named by its path in the arm's label; a name with a backslash, a tab or a new line is named
 *          whole, and names that sort apart in another language's order (a capital letter, a lowercase one) are
 *          compared in the order of their bytes
 *   [TC12] ★ a file of the shop's whose size or time changed, and one that is gone, are moved, named with their size
 *          and time
 *   [TC13] ★ the run's own files and folders, made and removed between the two counts, leave the census as it was,
 *          though the folder they were in has a new time
 *   [TC14] the folders are the ones the site's settings name, as the shop's media code takes them: a setting that
 *          names the site's root, or a folder that holds it, is not walked, and a change outside the media folders is
 *          not read
 *   [TC16] ★ the census lists the shop's download store too: the Options' path when it names one, else the root the
 *          install recorded (alfa_meta), an absolute path outside the site's root; a file left there is left, named by
 *          its path; a suite reads the store the same way (downloadStore())
 *   [TC17] ★ a census a suite takes in its own end, a shutdown function queued after its first census, still lists:
 *          the census folder is removed after every shutdown function (ProcessEnd)
 *   [TC18] ★ another writer's rows are the environment, by the one rule of whose change a row is (ProcessSeam::
 *          attribution()): the owner adds a value to a field in the admin while the run runs (build 86, the demo), and
 *          the values' table and its name table each gain a row that names nothing of the run: nothing is counted, each
 *          table is an ENV line with its counts and the rows' keys. A row that names the run (an id of its range)
 *          counts, named with why in the arm's label. Counted by their count, as before: rows
 *          gone with rows added, a row added below the highest key, more rows than are read one by one, rows gone, and
 *          any move where the process's own writes reach the shop's tables (no copies held, no run)
 *   [TC19] ★ a suite that runs one of the runner's own jobs writes the rows the shop writes by itself. What the shop
 *          wrote meanwhile is printed as the environment and not counted (RunnerRows): a Dashboard figures job it
 *          queued (build 107, the demo), a bell, a fact, and a check of its own that found, told and marked the same as
 *          the run's. Planted in the shop's tables, each row the run wrote counts, a line each with why, whether
 *          something on it names the run or only the copies held it; the same read finds them in the run's copies; with
 *          no copies held it refuses
 *   [TC15] ★ the census holds one folder's names at a time, never the listing: a census of 20,000 files in 100
 *          folders, and a judge that names one of them, raise the process's peak memory by less than 1 MB; of 20,000
 *          files in one folder, by less than 6 MB, what that folder's names take sorted
 *
 * A database of its own in memory: nothing connects, nothing is written. The media folders are a site of the suite's
 * own in the system's temporary folder, removed at its end.
 *
 *   php tests/setup/table-census-suite.php joomla=<docroot>     (from the repository)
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
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
// The component's classes, from the repository or from an installed component: the census reads the download store's
// recorded root by the name the store keeps it under.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');
require_once \dirname(__DIR__) . '/harness/OwnShop.php';
require_once \dirname(__DIR__) . '/harness/RunnerRows.php';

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

echo "The census of the site's tables\n" . str_repeat('=', 70) . "\n";

$p = 'ab1_';
$base = ['ab1_finder_types' => 0, 'ab1_finder_links' => 0, 'ab1_alfa_items' => 4, 'ab1_alfa_tasks' => 2, 'ab1_users' => 1];
$judge = static fn (array $after, array $before = []): array => BackgroundTables::judge(before: ($before ?: $base), after: $after, prefix: $p);

// ── TC1 ─────────────────────────────────────────────────────────────────────
echo "TC1 Joomla's registry filled on first use\n";
$check('[TC1] ★ the content types registered, nothing indexed: a first-use registration, named, and nothing counted', $judge(['ab1_finder_types' => 5] + $base), [
    'moved' => [],
    'left' => [],
    'firstUse' => ['#__finder_types from 0 to 5: Joomla\'s own registry, filled on the first use of its feature (#__finder_links held 0 rows before and after)'],
    'environment' => [],
    'busy' => '',
    'which' => '',
]);

// ── TC2 ─────────────────────────────────────────────────────────────────────
echo "TC2 the same registry, counted\n";
$check('[TC2] ★ counted when something was indexed too, when it lost rows, or when its feature\'s table is not there', [
    $judge(['ab1_finder_types' => 5, 'ab1_finder_links' => 1] + $base)['moved'],
    $judge(['ab1_finder_types' => 2] + $base, ['ab1_finder_types' => 5] + $base)['moved'],
    $judge(['ab1_finder_types' => 5, 'ab1_alfa_items' => 4], ['ab1_finder_types' => 0, 'ab1_alfa_items' => 4])['moved'],
    $judge(['ab1_finder_types' => 5, 'ab1_finder_links' => 1] + $base)['firstUse'],
], [
    ['ab1_finder_types' => [0, 5], 'ab1_finder_links' => [0, 1]],
    ['ab1_finder_types' => [5, 2]],
    ['ab1_finder_types' => [0, 5]],
    [],
]);

// ── TC3 ─────────────────────────────────────────────────────────────────────
echo "TC3 every other table\n";
$after = ['ab1_alfa_items' => 5, 'ab1_alfa_tasks' => 9, 'ab1_alfa_items_fd1' => 0, 'ab1_finder_types' => 0, 'ab1_finder_links' => 0];
$check('[TC3] a table that moved or was removed counts, one only the second census has is left, the shop\'s own writing is a note', $judge($after), [
    'moved' => ['ab1_alfa_items' => [4, 5], 'ab1_users' => [1, null]],
    'left' => ['ab1_alfa_items_fd1'],
    'firstUse' => [],
    'environment' => [],
    'busy' => 'written by the shop meanwhile, not judged by their count: alfa_tasks 2 to 9',
    'which' => ': #__alfa_items from 4 to 5; #__users from 1 to gone; #__alfa_items_fd1 left',
]);
ob_start();
BackgroundTables::say(judged: $judge($after), arm: 'T1');
BackgroundTables::say(judged: $judge(['ab1_finder_types' => 5] + $base), arm: 'X1');
$said = (string) ob_get_clean();
$check('[TC3] say(): a first-use registration as ENV and the shop\'s writing as a note, under the arm', $said,
    "  note [T1] written by the shop meanwhile, not judged by their count: alfa_tasks 2 to 9\n"
    . "  ENV   [X1] #__finder_types from 0 to 5: Joomla's own registry, filled on the first use of its feature (#__finder_links held 0 rows before and after)\n");
$check('[TC3] names with #__ are judged alike', BackgroundTables::judge(
    before: ['#__finder_types' => 0, '#__finder_links' => 3],
    after: ['#__finder_types' => 5, '#__finder_links' => 3],
    prefix: $p,
)['firstUse'], ['#__finder_types from 0 to 5: Joomla\'s own registry, filled on the first use of its feature (#__finder_links held 3 rows before and after)']);

// ── TC4 ─────────────────────────────────────────────────────────────────────
echo "TC4 the census\n";

/**
 * Tables in memory: SHOW TABLES answers by the LIKE pattern as MySQL reads it, COUNT(*) by the rows. A table given as a
 * list holds one row a user id, and answers a count of the rows whose user is not among those named too.
 */
final class CensusTables extends MysqliDriver
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param array<string, int> $tables Table => its rows.
     * @param array<string, string> $components Component => its settings, as the extensions table holds them.
     * @param string|null $downloadsRoot The download store's root alfa_meta records, when it holds one.
     */
    public function __construct(private array $tables, private array $components = [], private ?string $downloadsRoot = null)
    {
        parent::__construct(['prefix' => 'ab1_']);
    }

    public function loadAssocList($key = '', $column = null)
    {
        // The tables whose key is one integer column: none here, so the census keeps counts alone.
        if (str_contains((string) $this->sql, 'information_schema.STATISTICS')) {
            return [];
        }

        if (preg_match("/^SELECT `element`, `params` FROM `ab1_extensions` WHERE `type` = 'component' AND `element` IN \\('com_media', 'com_alfa'\\)$/", (string) $this->sql) !== 1) {
            return [['element' => 'not a read of the components', 'params' => '']];
        }

        return array_map(static fn (string $element, string $params): array => ['element' => $element, 'params' => $params], array_keys($this->components), $this->components);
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
        $this->sql = $query;
        $this->asked[] = (string) $query;

        return $this;
    }

    public function loadColumn($offset = 0)
    {
        preg_match("/^SHOW TABLES LIKE '(.*)'$/", (string) $this->sql, $m);
        // The literal as MySQL reads it, then the pattern: \_ is an underscore, _ any one character, % any run.
        $pattern = stripslashes($m[1] ?? '');
        $regex = '';

        for ($i = 0; $i < \strlen($pattern); $i++) {
            $c = $pattern[$i];
            $regex .= match (true) {
                $c === '\\' => preg_quote($pattern[++$i], '/'),
                $c === '_' => '.',
                $c === '%' => '.*',
                default => preg_quote($c, '/'),
            };
        }

        return array_values(array_filter(array_keys($this->tables), static fn (string $table): bool => preg_match('/^' . $regex . '$/', $table) === 1));
    }

    public function loadResult()
    {
        if (preg_match("/^SELECT `value` FROM `ab1_alfa_meta` WHERE `name` = 'downloads_root'$/", (string) $this->sql) === 1) {
            return $this->downloadsRoot;
        }

        if (preg_match('/^SELECT COUNT\(\*\) FROM `(\w+)`$/', (string) $this->sql, $m) !== 1 || !isset($this->tables[$m[1]])) {
            return 'not a count of a whole table';
        }

        return (string) $this->tables[$m[1]];
    }
}

$db = new CensusTables(['ab1_alfa_items' => 4, 'ab1_session' => 30, 'ab1_finder_types' => 5, 'abx_users' => 9, 'ab12_alfa_items' => 7, 'zz_alfa_items' => 1]);
$check('[TC4] ★ every table of the prefix but its sessions, each by its rows; a prefix\'s underscore matches only itself', BackgroundTables::census(db: $db, prefix: 'ab1_'), ['ab1_alfa_items' => 4, 'ab1_finder_types' => 5]);

// ── TC5 ─────────────────────────────────────────────────────────────────────
echo "TC5 every row of the users' tables\n";
$runUsers = new ReflectionProperty(OwnShop::class, 'users');
$db = new CensusTables(['ab1_alfa_items' => 4, 'ab1_users' => 2, 'ab1_user_usergroup_map' => 3, 'ab1_user_profiles' => 1, 'ab1_session' => 3]);
$runUsers->setValue(null, [501 => 'super']);
$with = BackgroundTables::census(db: $db, prefix: 'ab1_');
$runUsers->setValue(null, []);
$check('[TC5] ★ every row of every table is counted, the users\' tables too, though the run made a user: a whole table each, no condition', $with, [
    'ab1_alfa_items' => 4, 'ab1_users' => 2, 'ab1_user_usergroup_map' => 3, 'ab1_user_profiles' => 1,
]);

// ── TC6 ─────────────────────────────────────────────────────────────────────
echo "TC6 a run's rows in the tables the census leaves out\n";

/**
 * Tables in memory with their columns and rows: information_schema answers which of the tables named have the columns
 * named, COUNT(*) counts by a WHERE of column IN lists and of a task's subject (its kind and its ids) joined by OR.
 */
final class LeftRows extends MysqliDriver
{
    /** @param array<string, array{columns: list<string>, rows: list<array<string, int|string|null>>}> $tables */
    public function __construct(public array $tables)
    {
        parent::__construct(['prefix' => 'ab1_']);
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

    public function loadRowList($key = null)
    {
        preg_match('/TABLE_NAME IN \(([^)]*)\)/', (string) $this->sql, $named);
        preg_match('/COLUMN_NAME IN \(([^)]*)\)/', (string) $this->sql, $asked);
        $list = static fn (string $in): array => array_map(static fn (string $one): string => trim($one, " '"), explode(',', $in));
        $out = [];

        foreach ($list($named[1] ?? '') as $table) {
            foreach (array_intersect($this->tables[$table]['columns'] ?? [], $list($asked[1] ?? '')) as $column) {
                $out[] = [$table, $column];
            }
        }

        return $out;
    }

    public function loadResult()
    {
        if (preg_match('/^SELECT COALESCE\(MAX\(`id`\), 0\) FROM `(\w+)`$/', (string) $this->sql, $max) === 1) {
            return (string) max([0, ...array_map(static fn (array $row): int => (int) $row['id'], $this->tables[$max[1]]['rows'] ?? [])]);
        }

        if (preg_match('/^SELECT COUNT\(\*\) FROM `(\w+)` WHERE (.+)$/', (string) $this->sql, $m) !== 1) {
            return 'not a count by ids';
        }

        preg_match_all("/\\(`subject_type` = '(\\w+)' AND `subject_id` IN \\(([0-9,]+)\\)\\)/", $m[2], $subjects, PREG_SET_ORDER);
        preg_match_all('/`(\w+)` IN \(([0-9,]+)\)/', (string) preg_replace("/\\(`subject_type` = '\\w+' AND `subject_id` IN \\([0-9,]+\\)\\)/", '', $m[2]), $terms, PREG_SET_ORDER);

        return (string) \count(array_filter($this->tables[$m[1]]['rows'] ?? [], static function (array $row) use ($terms, $subjects): bool {
            foreach ($subjects as [, $kind, $ids]) {
                if ((string) ($row['subject_type'] ?? '') === $kind && \in_array((int) ($row['subject_id'] ?? 0), array_map('intval', explode(',', $ids)), true)) {
                    return true;
                }
            }

            foreach ($terms as [, $column, $ids]) {
                if (\in_array((int) ($row[$column] ?? 0), array_map('intval', explode(',', $ids)), true)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** The columns named of the rows after an id, by id; a column the table does not have is MySQL's error. */
    public function loadAssocList($key = '', $column = '')
    {
        if (preg_match('/^SELECT (.+) FROM `(\w+)` WHERE `id` > (\d+) ORDER BY `id`$/', (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a read of the rows after an id: ' . $this->sql);
        }

        $named = array_map(static fn (string $one): string => trim($one, ' `'), explode(',', $m[1]));
        $unknown = array_diff($named, $this->tables[$m[2]]['columns'] ?? []);

        if ($unknown !== []) {
            throw new \RuntimeException('Unknown column ' . implode(', ', $unknown));
        }

        $rows = array_values(array_filter($this->tables[$m[2]]['rows'] ?? [], static fn (array $row): bool => (int) $row['id'] > (int) $m[3]));
        usort($rows, static fn (array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);

        return array_map(static fn (array $row): array => array_intersect_key($row + array_fill_keys($named, null), array_flip($named)), $rows);
    }

}

// The run's user is 501 and its product 900; 900 is also an article of com_content that user 7 edited.
$shop = static fn (): LeftRows => new LeftRows([
    'ab1_action_logs' => ['columns' => ['id', 'extension', 'user_id', 'item_id'], 'rows' => [
        ['id' => 1, 'extension' => 'com_alfa', 'user_id' => 501, 'item_id' => 900],
        ['id' => 2, 'extension' => 'com_content', 'user_id' => 7, 'item_id' => 900],
    ]],
    'ab1_alfa_items_price_index' => ['columns' => ['context_id', 'item_id', 'combination_id'], 'rows' => [
        ['context_id' => 1, 'item_id' => 900, 'combination_id' => 0],
        ['context_id' => 1, 'item_id' => 12, 'combination_id' => 0],
    ]],
    'ab1_alfa_price_contexts' => ['columns' => ['id', 'user_id'], 'rows' => [['id' => 1, 'user_id' => 0]]],
    'ab1_alfa_search_words' => ['columns' => ['lang', 'word', 'item_id'], 'rows' => [['lang' => 'en_gb', 'word' => 'ab', 'item_id' => 900]]],
]);
$check('[TC6] ★ the run\'s rows by table: its user\'s line in the action log, its product\'s price index row; the line of another user about another extension\'s row 900 is not the run\'s; the search words are left to the census\'s count; no ids, no rows', [
    BackgroundTables::rowsOf(db: $shop(), prefix: 'ab1_', ids: ['user_id' => [501], 'item_id' => [900]]),
    BackgroundTables::rowsOf(db: $shop(), prefix: 'ab1_', ids: ['item_id' => [900]]),
    BackgroundTables::rowsOf(db: $shop(), prefix: 'ab1_', ids: ['user_id' => [], 'item_id' => [0]]),
], [
    ['ab1_action_logs' => 1, 'ab1_alfa_items_price_index' => 1],
    ['ab1_alfa_items_price_index' => 1],
    [],
]);

// ── TC8 ─────────────────────────────────────────────────────────────────────
echo "TC8 the queue's rows made while the run ran that nothing of the run's names\n";
// The run's user is 501. Rows 1 and 2 were there before the run; 3 to 6 were made while it ran: a job of the runner's
// (no user), a single of the run's user, a single of a person (7) and a job of the run's user.
$queue = static fn (): LeftRows => new LeftRows([
    'ab1_alfa_tasks' => ['columns' => ['id', 'type', 'handler', 'subject_type', 'subject_id', 'scope_key', 'created_by', 'created_at'], 'rows' => [
        ['id' => 2, 'type' => 'single', 'handler' => 'notice', 'subject_type' => 'order', 'subject_id' => 40, 'scope_key' => null, 'created_by' => 7, 'created_at' => '2026-12-10 08:00:00'],
        ['id' => 1, 'type' => 'job', 'handler' => 'catalog.rebuild', 'subject_type' => '', 'subject_id' => 0, 'scope_key' => 'catalog.rebuild:all', 'created_by' => 0, 'created_at' => '2026-12-10 07:00:00'],
        ['id' => 6, 'type' => 'job', 'handler' => 'price.set.prepare', 'subject_type' => '', 'subject_id' => 0, 'scope_key' => 'price.set.prepare:ab', 'created_by' => 501, 'created_at' => '2026-12-10 09:00:03'],
        ['id' => 5, 'type' => 'single', 'handler' => 'notice', 'subject_type' => 'order', 'subject_id' => 41, 'scope_key' => null, 'created_by' => 7, 'created_at' => '2026-12-10 09:00:02'],
        ['id' => 4, 'type' => 'single', 'handler' => 'order.status_email', 'subject_type' => 'order', 'subject_id' => 42, 'scope_key' => null, 'created_by' => 501, 'created_at' => '2026-12-10 09:00:01'],
        ['id' => 3, 'type' => 'job', 'handler' => 'stock.effects.drain', 'subject_type' => '', 'subject_id' => 0, 'scope_key' => 'stock.effects.drain:all', 'created_by' => 0, 'created_at' => '2026-12-10 09:00:00'],
    ]],
]);
$window = $queue();
$window->tables['ab1_alfa_tasks']['rows'] = array_values(array_filter($window->tables['ab1_alfa_tasks']['rows'], static fn (array $row): bool => (int) $row['id'] <= 2));
$opened = BackgroundTables::opens(db: $window);
$queued = static fn (int $id, string $kind, string $scope, int $user): string => "#__alfa_tasks row {$id}: {$kind}, scope_key {$scope}, created_by {$user}, made while the run ran, named by none of its ids and about no record it made: not counted, not removed";
$runner = $queued(3, 'job stock.effects.drain', 'stock.effects.drain:all', 0);
$person = $queued(5, 'single notice', 'none', 7);
ob_start();
BackgroundTables::say(judged: ['firstUse' => [], 'busy' => ''], arm: 'T9', others: BackgroundTables::others(db: $queue(), prefix: 'ab1_', after: $opened, ids: ['user_id' => [501], 'created_by' => [501]]));
BackgroundTables::say(judged: [], arm: 'T9', others: []);
$said = (string) ob_get_clean();
$check('[TC8] ★ the window opens after the queue\'s highest id (2); made after it, the runner\'s job and a person\'s single are each an ENV line, the run\'s single and job are its own, the rows from before are not read; an id 0 (no user) never names a row; user_id, which the queue does not have, is not read; with no ids, every row made meanwhile; any column of the queue the ids name is read on each row (subject_id here only to prove the reading); say() prints each as ENV and nothing for none', [
    $opened,
    BackgroundTables::others(db: $queue(), prefix: 'ab1_', after: $opened, ids: ['user_id' => [501], 'created_by' => [0, 501]]),
    BackgroundTables::others(db: $queue(), prefix: 'ab1_', after: $opened, ids: ['created_by' => [], 'user_id' => [501]]),
    BackgroundTables::others(db: $queue(), prefix: 'ab1_', after: $opened, ids: ['subject_id' => [41]]),
    $said,
], [
    2,
    [$runner, $person],
    [$runner, $queued(4, 'single order.status_email', 'none', 501), $person, $queued(6, 'job price.set.prepare', 'price.set.prepare:ab', 501)],
    [$runner, $queued(4, 'single order.status_email', 'none', 501), $queued(6, 'job price.set.prepare', 'price.set.prepare:ab', 501)],
    "  ENV   [T9] {$runner}\n  ENV   [T9] {$person}\n",
]);

// ── TC10 ────────────────────────────────────────────────────────────────────
echo "TC10 a task about a record the run made\n";
// The run made order 41 (FixtureIds). Made while it ran, beside the rows of TC8: a single the shop's work queued about
// order 41 with no user (7), one about another order, 43 (8), and one about a document whose id is 41 (9).
FixtureIds::record('alfa_orders', 41);
$about = static function () use ($queue): LeftRows {
    $db = $queue();
    $db->tables['ab1_alfa_tasks']['rows'] = [...$db->tables['ab1_alfa_tasks']['rows'],
        ['id' => 7, 'type' => 'single', 'handler' => 'order.status_email', 'subject_type' => 'order', 'subject_id' => 41, 'scope_key' => null, 'created_by' => 0, 'created_at' => '2026-12-10 09:00:04'],
        ['id' => 8, 'type' => 'single', 'handler' => 'order.status_email', 'subject_type' => 'order', 'subject_id' => 43, 'scope_key' => null, 'created_by' => 0, 'created_at' => '2026-12-10 09:00:05'],
        ['id' => 9, 'type' => 'single', 'handler' => 'notice', 'subject_type' => 'document', 'subject_id' => 41, 'scope_key' => null, 'created_by' => 0, 'created_at' => '2026-12-10 09:00:06'],
    ];

    return $db;
};
/**
 * The suite's in-memory double of a proof that a check names what the run left: the row is added to the double's table,
 * the check is read with it there, then the row is taken away and the check read again. Never a shop's real table.
 *
 * @return array{0: bool, 1: bool} Whether the check named the table with the row there, and once it was gone.
 */
$provenHere = static function (LeftRows $db, string $table, array $row, callable $left): array {
    $kept = $db->tables[$table]['rows'];
    $db->tables[$table]['rows'][] = $row;

    try {
        $with = \array_key_exists($table, $left());
    } finally {
        $db->tables[$table]['rows'] = $kept;
    }

    return [$with, \array_key_exists($table, $left())];
};
// A queue with nothing of the run's: the rows from before the window, the runner's job, and the tasks about order 43
// and about document 41.
$quiet = $about();
$quiet->tables['ab1_alfa_tasks']['rows'] = array_values(array_filter($quiet->tables['ab1_alfa_tasks']['rows'], static fn (array $row): bool => \in_array((int) $row['id'], [1, 2, 3, 8, 9], true)));
$check('[TC10] ★ a task about the run\'s order 41 is the run\'s whoever queued it, a person (5) or the shop\'s work with no user (7): rowsOf() counts them beside the run\'s user\'s (4, 6), and with no ids too; others() prints the runner\'s job and the tasks about order 43 and about document 41 alone; the condition reads the kind and the id together; the suite\'s in-memory double proves the read with a task of no user about order 41, named while there and not once gone', [
    BackgroundTables::rowsOf(db: $about(), prefix: 'ab1_', ids: ['user_id' => [501], 'created_by' => [501]]),
    BackgroundTables::rowsOf(db: $about(), prefix: 'ab1_', ids: []),
    BackgroundTables::others(db: $about(), prefix: 'ab1_', after: $opened, ids: ['user_id' => [501], 'created_by' => [501]]),
    BackgroundTables::aboutRun(db: $about()),
    $provenHere($quiet, 'ab1_alfa_tasks', ['id' => 10, 'type' => 'single', 'handler' => 'notice', 'subject_type' => 'order', 'subject_id' => 41, 'scope_key' => null, 'created_by' => 0, 'created_at' => '2026-12-10 09:00:07'],
        static fn (): array => BackgroundTables::rowsOf(db: $quiet, prefix: 'ab1_', ids: ['created_by' => [501]])),
], [
    ['ab1_alfa_tasks' => 4],
    ['ab1_alfa_tasks' => 2],
    [$runner, $queued(8, 'single order.status_email', 'none', 0), $queued(9, 'single notice', 'none', 0)],
    "(`subject_type` = 'order' AND `subject_id` IN (41))",
    [true, false],
]);
// ── TC11 to TC14 ────────────────────────────────────────────────────────────
echo "TC11 to TC14 the media files\n";
$siteRoot = sys_get_temp_dir() . '/table-census-site-' . bin2hex(random_bytes(3));
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
$remove = ProcessEnd::removeTree(...);
ProcessEnd::folder($siteRoot);
// images/commerce.jpg beside the folder images/commerce: a folder's paths come before the file, though a whole path's
// bytes would put the file first ('.' before '/').
$shopFiles = ['images/a.jpg' => 'a', 'images/B.jpg' => 'B', 'images/commerce.jpg' => 'cj', 'images/commerce/b.jpg' => 'bbb', 'images/commerce/sub/c.jpg' => 'ccccc', 'templates/t.php' => 'ttt'];
$layShop = static function () use ($siteRoot, $shopFiles): void {
    foreach ($shopFiles as $path => $content) {
        is_dir(\dirname($siteRoot . '/' . $path)) || mkdir(\dirname($siteRoot . '/' . $path), 0700, true);
        file_put_contents($siteRoot . '/' . $path, $content);
        touch($siteRoot . '/' . $path, 1700000000);
    }

    // The folders too, so that a file made or removed in one gives it a new time.
    foreach (['images', 'images/commerce', 'images/commerce/sub', 'templates'] as $folder) {
        touch($siteRoot . '/' . $folder, 1700000000);
    }
};
$layShop();
$settings = ['com_media' => '{"file_path":"images","image_path":"images"}', 'com_alfa' => '{"media_save_location":"/images/commerce"}'];
$filesOf = static fn (array $components): Closure => static fn (): array => BackgroundTables::census(db: new CensusTables(['ab1_alfa_items' => 4, 'ab1_extensions' => 2], $components), prefix: 'ab1_', site: $siteRoot);
$fileCensus = $filesOf($settings);
$first = $fileCensus();
$judgeFiles = static fn (array $after): array => array_intersect_key(BackgroundTables::judge(before: $first, after: $after, prefix: 'ab1_'), ['moved' => 0, 'left' => 0, 'which' => 0]);
$check('[TC11] the census of a site with an extensions table: its tables, and the media files under one entry', array_keys($first), ['ab1_alfa_items', 'ab1_extensions', BackgroundTables::FILES]);

// A file and a folder another process leaves in the upload folder.
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('file_put_contents(' . var_export($siteRoot . '/images/commerce/run-left.png', true) . ', "left"); mkdir(' . var_export($siteRoot . '/images/commerce/run-folder', true) . ');'), $out, $code);
$check('[TC11] ★ a file and a folder another process left behind are left, named by their paths', [$code, $judgeFiles($fileCensus())], [0, [
    'moved' => [],
    'left' => ['images/commerce/run-folder/', 'images/commerce/run-left.png'],
    'which' => ': images/commerce/run-folder/ left; images/commerce/run-left.png left',
]]);
$remove($siteRoot . '/images/commerce/run-left.png');
$remove($siteRoot . '/images/commerce/run-folder');

// Names a listing's line must keep whole, and a name another language's order puts before the shop's B.jpg, and the
// order of their bytes after it.
$odd = "run\\back\ttab\nline.png";
file_put_contents($siteRoot . '/images/commerce/' . $odd, 'odd');
file_put_contents($siteRoot . '/images/A2.jpg', 'A');
file_put_contents($siteRoot . '/images/a3.jpg', 'b');
$check('[TC11] ★ a name with a backslash, a tab and a new line is named whole; a capital and a lowercase name are left, and no shop file is taken for gone', $judgeFiles($fileCensus()), [
    'moved' => [],
    'left' => ['images/A2.jpg', 'images/a3.jpg', 'images/commerce/' . $odd],
    'which' => ': images/A2.jpg left; images/a3.jpg left; images/commerce/' . $odd . ' left',
]);
array_map($remove, [$siteRoot . '/images/commerce/' . $odd, $siteRoot . '/images/A2.jpg', $siteRoot . '/images/a3.jpg']);

// The shop's files: one changed in time alone, one in size and time, one removed.
touch($siteRoot . '/images/a.jpg', 1700000600);
file_put_contents($siteRoot . '/images/commerce/b.jpg', 'bbbbbbb');
touch($siteRoot . '/images/commerce/b.jpg', 1700000600);
unlink($siteRoot . '/images/commerce/sub/c.jpg');
$check('[TC12] ★ a shop file whose time changed, one whose size and time changed, and one gone are moved, each named with its size and time', $judgeFiles($fileCensus()), [
    'moved' => ['images/a.jpg' => [1, 1], 'images/commerce/b.jpg' => [3, 7], 'images/commerce/sub/c.jpg' => [5, null]],
    'left' => [],
    'which' => ': images/a.jpg changed from 1 bytes at 2023-11-14 22:13:20 to 1 bytes at 2023-11-14 22:23:20; images/commerce/b.jpg changed from 3 bytes at 2023-11-14 22:13:20 to 7 bytes at 2023-11-14 22:23:20; images/commerce/sub/c.jpg gone',
]);
$layShop();

// The run's own: a picture, its thumbnail, a folder with a file, made and removed.
foreach (['images/commerce/run-x.png', 'images/commerce/run-x-thumb.png'] as $path) {
    file_put_contents($siteRoot . '/' . $path, 'run');
}

mkdir($siteRoot . '/images/commerce/suite-run');
file_put_contents($siteRoot . '/images/commerce/suite-run/stray.txt', 'suite');
$whileThere = $fileCensus();
array_map($remove, [$siteRoot . '/images/commerce/run-x.png', $siteRoot . '/images/commerce/run-x-thumb.png', $siteRoot . '/images/commerce/suite-run']);
clearstatcache();
$check('[TC13] ★ the run\'s own files and folder, made and removed, leave the census as it was, though their folder has a new time', [
    $whileThere[BackgroundTables::FILES] !== $first[BackgroundTables::FILES], filemtime($siteRoot . '/images/commerce') !== 1700000000, $fileCensus() === $first, $judgeFiles($fileCensus()),
], [true, true, true, ['moved' => [], 'left' => [], 'which' => '']]);

// Settings that name the site's root, or a folder that holds it: only the upload folder is walked.
$rootless = $filesOf(['com_media' => '{"file_path":"..","image_path":"templates/.."}', 'com_alfa' => '{"media_save_location":"/images/commerce"}']);
$before = $rootless();
file_put_contents($siteRoot . '/templates/t.php', 'changed');
touch($siteRoot . '/images/a.jpg', 1700000900);
$outside = BackgroundTables::judge(before: $before, after: $rootless(), prefix: 'ab1_');
file_put_contents($siteRoot . '/images/commerce/b.jpg', 'changed');
$inside = BackgroundTables::judge(before: $before, after: $rootless(), prefix: 'ab1_');
$check('[TC14] the site\'s root and a folder holding it are not walked, nor a folder outside the media folders; the upload folder is', [$outside['moved'], $outside['left'], array_keys($inside['moved'])], [[], [], ['images/commerce/b.jpg']]);
$layShop();

// ── TC16 ────────────────────────────────────────────────────────────────────
echo "TC16 the download store\n";
// A store of the suite's own outside its site, as the Options name one: its guard file and an object of the shop's.
$store = sys_get_temp_dir() . '/table-census-store-' . bin2hex(random_bytes(3));
mkdir($store . '/aa/bb', 0700, true);
file_put_contents($store . '/.htaccess', 'Require all denied');
file_put_contents($store . '/aa/bb/kept', 'k');
ProcessEnd::folder($store);
$realStore = (string) realpath($store);
/** What a file left in the store makes of a census whose store is named by the Options' path or by the recorded root. */
$leftInStore = static function (string $options, ?string $recorded) use ($settings, $siteRoot, $store, $remove): array {
    $alfa = (string) json_encode(['media_save_location' => '/images/commerce'] + ($options === '' ? [] : ['downloads_storage_path' => $options]));
    $census = static fn (): array => BackgroundTables::census(db: new CensusTables(['ab1_alfa_items' => 4, 'ab1_extensions' => 2, 'ab1_alfa_meta' => 1],
        ['com_media' => $settings['com_media'], 'com_alfa' => $alfa], $recorded), prefix: 'ab1_', site: $siteRoot);
    $first = $census();
    file_put_contents($store . '/aa/bb/run-left.bin', 'run');
    $judged = BackgroundTables::judge(before: $first, after: $census(), prefix: 'ab1_');
    $remove($store . '/aa/bb/run-left.bin');

    return [$judged['moved'], $judged['left']];
};
$check('[TC16] ★ the download store is listed, named by the Options\' path or, with none there, by the root the install recorded: a file left in it is left, named by its path', [
    $leftInStore($store, null), $leftInStore('', $store),
], [
    [[], [$realStore . '/aa/bb/run-left.bin']], [[], [$realStore . '/aa/bb/run-left.bin']],
]);
/** The store as a suite reads it, by the Options' path, the recorded root, or neither. */
$storeOf = static fn (string $options, ?string $recorded): string => BackgroundTables::downloadStore(db: new CensusTables(['ab1_extensions' => 2, 'ab1_alfa_meta' => 1], [
    'com_media' => $settings['com_media'], 'com_alfa' => (string) json_encode($options === '' ? [] : ['downloads_storage_path' => $options]),
], $recorded), prefix: 'ab1_');
$check('[TC16] ★ a suite reads the shop\'s download store the same way: the Options\' path, else the recorded root, else none', [
    $storeOf($store . '/', '/elsewhere'), $storeOf('', $store), $storeOf('', null),
], [$store, $store, '']);

// ── TC17 ────────────────────────────────────────────────────────────────────
echo "TC17 a census in a suite's own end\n";
// A process of its own lists a folder, then queues a shutdown function that lists it again: a suite's end that takes
// its census after the first one (build 86: late-coupon-claims, shipping-tax-documents, shipping-tax-split).
$endSite = sys_get_temp_dir() . '/table-census-end-' . bin2hex(random_bytes(3));
mkdir($endSite . '/images', 0700, true);
ProcessEnd::folder($endSite);
$endScript = '\\define("_JEXEC", 1); \\define("JPATH_BASE", ' . var_export($docroot . '/administrator', true) . ');'
    . ' require ' . var_export($docroot . '/administrator/includes/defines.php', true) . '; require JPATH_LIBRARIES . "/bootstrap.php";'
    . ' require ' . var_export(\dirname(__DIR__) . '/harness/BackgroundTables.php', true) . ';'
    . ' $list = new ReflectionMethod(BackgroundTables::class, "listing");'
    . ' $list->invoke(null, [' . var_export($endSite . '/images', true) . '], ' . var_export($endSite, true) . ');'
    . ' register_shutdown_function(static function () use ($list): void {'
    . ' try { $list->invoke(null, [' . var_export($endSite . '/images', true) . '], ' . var_export($endSite, true) . '); echo "listed"; }'
    . ' catch (Throwable $e) { echo "refused: ", $e->getMessage(); } });';
$endOut = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($endScript) . ' 2>&1', $endOut);
$check('[TC17] ★ a census a suite takes in a shutdown function queued after its first one still lists: the census folder goes last (ProcessEnd)', implode("\n", $endOut), 'listed');

// ── TC18 ────────────────────────────────────────────────────────────────────
echo "TC18 another writer's rows\n";

/**
 * Tables in memory, each keyed by one integer column (id): information_schema names that key, a count is read with the
 * highest key, and the rows above a key up to another are read in its order (at most the rows its LIMIT asks), as the
 * census and the judge ask them.
 */
final class KeyedTables extends MysqliDriver
{
    /** @param array<string, list<array<string, int|string|null>>> $tables Table => its rows. */
    public function __construct(public array $tables)
    {
        parent::__construct(['prefix' => 'ab1_']);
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

    public function loadColumn($offset = 0)
    {
        if (!str_starts_with((string) $this->sql, 'SHOW TABLES LIKE ')) {
            throw new \RuntimeException('not a listing of the tables: ' . $this->sql);
        }

        return array_keys($this->tables);
    }

    public function loadAssocList($key = '', $column = null)
    {
        if (str_contains((string) $this->sql, 'information_schema.STATISTICS')) {
            return array_map(static fn (string $table): array => ['name' => $table, 'keyColumn' => 'id'], array_keys($this->tables));
        }

        if (preg_match('/^SELECT \* FROM `(\w+)` WHERE (?:`id` > (\d+) AND )?`id` <= (\d+) ORDER BY `id` LIMIT (\d+)$/', (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a read of the rows above a key: ' . $this->sql);
        }

        $rows = array_values(array_filter($this->tables[$m[1]] ?? [], static fn (array $row): bool => ($m[2] === '' || (int) $row['id'] > (int) $m[2]) && (int) $row['id'] <= (int) $m[3]));
        usort($rows, static fn (array $one, array $other): int => (int) $one['id'] <=> (int) $other['id']);

        return \array_slice($rows, 0, (int) $m[4]);
    }

    public function loadRow()
    {
        if (preg_match('/^SELECT COUNT\(\*\), MAX\(`id`\) FROM `(\w+)`$/', (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a count with the highest key: ' . $this->sql);
        }

        $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->tables[$m[1]] ?? []);

        return [(string) \count($ids), $ids === [] ? null : (string) max($ids)];
    }
}

// The run holds the seam's copies (its range from 1900010000), so its own writes do not reach the shop's tables.
$seamBase = new ReflectionProperty(ProcessSeam::class, 'base');
$seamBase->setValue(null, 1_900_010_000);
/** A census, what happens meanwhile, a census, judged: the shop's field values, their Greek names, its products. */
$judged = static function (callable $meanwhile): array {
    $db = new KeyedTables([
        'ab1_alfa_item_field_values' => [['id' => 50, 'item_field_id' => 8, 'code' => 's', 'created_by' => 0], ['id' => 51, 'item_field_id' => 8, 'code' => 'm', 'created_by' => 0]],
        'ab1_alfa_item_field_values_el_gr' => [['id' => 50, 'name' => 'S'], ['id' => 51, 'name' => 'M']],
        'ab1_alfa_items' => [['id' => 12, 'sku' => 'A12']],
    ]);
    $before = BackgroundTables::census(db: $db, prefix: 'ab1_');
    $meanwhile($db);

    return BackgroundTables::judge(before: $before, after: BackgroundTables::census(db: $db, prefix: 'ab1_'), prefix: 'ab1_');
};
$valueAdded = static function (KeyedTables $db, int $field = 8): void {
    $db->tables['ab1_alfa_item_field_values'][] = ['id' => 52, 'item_field_id' => $field, 'code' => 'xl', 'created_by' => 0];
};

// The owner adds the value XL to field 8 in the admin while the run runs: its row and its Greek name.
$byOwner = $judged(static function (KeyedTables $db) use ($valueAdded): void {
    $valueAdded($db);
    $db->tables['ab1_alfa_item_field_values_el_gr'][] = ['id' => 52, 'name' => 'XL'];
});
ob_start();
BackgroundTables::say(judged: $byOwner, arm: 'T1');
$saidOwner = (string) ob_get_clean();
$ownerLine = static fn (string $table): string => '#__' . $table . ' from 2 to 3: id 52 added while the run ran, by another writer: nothing on it names the run';
$check('[TC18] ★ another writer\'s value and its name, which name nothing of the run: nothing counted, each table an ENV line under the arm', [
    $byOwner['moved'], $byOwner['which'], $byOwner['environment'], $saidOwner,
], [[], '', [$ownerLine('alfa_item_field_values'), $ownerLine('alfa_item_field_values_el_gr')],
    '  ENV   [T1] ' . $ownerLine('alfa_item_field_values') . "\n" . '  ENV   [T1] ' . $ownerLine('alfa_item_field_values_el_gr') . "\n"]);

// A value of a field of the run's (an id of its range) reached the shop's table.
$ofRun = $judged(static function (KeyedTables $db) use ($valueAdded): void {
    $valueAdded($db, 1_900_010_007);
});
$check('[TC18] ★ a row that names the run counts, named with why in the arm\'s label', [$ofRun['moved'], $ofRun['environment'], $ofRun['which']], [
    ['ab1_alfa_item_field_values' => [2, 3]],
    [],
    ': #__alfa_item_field_values from 2 to 3 (id 52: item_field_id names 1900010007, of this run\'s id range)',
]);

// What the census cannot read row by row counts by its count, as before.
$goneToo = $judged(static function (KeyedTables $db) use ($valueAdded): void {
    array_shift($db->tables['ab1_alfa_item_field_values']);
    $valueAdded($db);
    $db->tables['ab1_alfa_item_field_values'][] = ['id' => 53, 'item_field_id' => 8, 'code' => 'xxl', 'created_by' => 0];
});
$below = $judged(static function (KeyedTables $db): void {
    $db->tables['ab1_alfa_item_field_values_el_gr'][] = ['id' => 49, 'name' => 'XS'];
});
$many = $judged(static function (KeyedTables $db): void {
    foreach (range(13, 213) as $id) {
        $db->tables['ab1_alfa_items'][] = ['id' => $id, 'sku' => 'B' . $id];
    }
});
$gone = $judged(static function (KeyedTables $db): void {
    array_shift($db->tables['ab1_alfa_item_field_values']);
});
$seamBase->setValue(null, 0);
$reached = $judged($valueAdded);
$seamBase->setValue(null, 1_900_010_000);
$check('[TC18] ★ counted by the count: rows gone with rows added, a row added below the highest key, more rows than are read one by one, a row gone, and a process whose writes reach the shop\'s tables', [
    $goneToo['which'], $below['which'], $many['which'], [$gone['moved'], $gone['environment']], [$reached['moved'], $reached['environment'], $reached['which']],
], [
    ': #__alfa_item_field_values from 2 to 3 (rows gone too, or added below its highest key: not read one by one)',
    ': #__alfa_item_field_values_el_gr from 2 to 3 (rows gone too, or added below its highest key: not read one by one)',
    ': #__alfa_items from 1 to 202 (more rows than are read one by one)',
    [['ab1_alfa_item_field_values' => [2, 1]], []],
    [['ab1_alfa_item_field_values' => [2, 3]], [], ': #__alfa_item_field_values from 2 to 3'],
]);

// ── TC19 ────────────────────────────────────────────────────────────────────
echo "TC19 the run's rows among the runner's\n";

/** The queue, the bells and the facts in memory, answering the reads RunnerRows makes of them. */
final class RunnerTables extends MysqliDriver
{
    /** @param array<string, list<array<string, int|string|null>>> $tables The rows, by table. */
    public function __construct(public array $tables)
    {
        parent::__construct(['prefix' => 'ab1_']);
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
        $this->sql = $query;

        return $this;
    }

    public function loadAssocList($key = '', $column = null)
    {
        if (preg_match("/^SELECT `(\w+)`, MD5\(CONCAT_WS\(' ', (.+)\)\) AS `digest` FROM `#__(\w+)` ORDER BY `\\1`$/", (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a read of the digests: ' . $this->sql);
        }

        $columns = array_flip(explode('`, `', trim($m[2], '`')));
        $digests = array_map(static fn (array $row): string => md5(implode(' ', array_intersect_key($row, $columns))), $this->tables[$m[3]]);

        return array_combine(array_column($this->tables[$m[3]], $m[1]), $digests);
    }

    public function loadAssoc()
    {
        if (preg_match("/^SELECT \* FROM `#__(\w+)` WHERE `(\w+)` = '([^']+)'$/", (string) $this->sql, $m) !== 1) {
            throw new \RuntimeException('not a read of one row: ' . $this->sql);
        }

        return array_column($this->tables[$m[1]], null, $m[2])[$m[3]] ?? null;
    }
}

$job = static fn (int $id, string $handler, int $by, string $at): array => ['id' => $id, 'type' => 'job', 'handler' => $handler, 'scope_key' => $handler, 'created_by' => $by, 'created_at' => '2000-01-01 13:28:' . $at];
$bell = static fn (int $id, string $key, int $count, string $at): array => ['id' => $id, 'dedup_key' => $key, 'modified' => '2000-01-01 13:28:' . $at, 'message' => '', 'text_args' => '{"title":[' . $count . ']}'];
$facts = static fn (array $values): array => array_map(static fn (string $name, string $value): array => ['name' => $name, 'value' => $value], array_keys($values), $values);
$shopFacts = ['catalogue.revision' => '277', 'dashboard.result' => '{"run":"a1"}', 'stock.result' => '{"run":"a2"}'];
$shopTables = new RunnerTables(['alfa_tasks' => [$job(2296, 'catalogue.index', 0, '00.000001')], 'alfa_notifications' => [$bell(40, 'prices', 3, '00.000002')], 'alfa_meta' => $facts($shopFacts)]);
// The run's copies: the queue and the bells empty, the facts whole, every id of its range.
$copies = new RunnerTables(['alfa_tasks' => [], 'alfa_notifications' => [], 'alfa_meta' => $facts($shopFacts)]);
$runner = RunnerRows::open(shop: $shopTables, copies: $copies);
$runner->note();
$foundBefore = $runner->found();
// The run's Super User, 1900010007, asks for the figures; a job and a bell of the run's that name nothing of it; a bell
// that counts a number of its range; and a check, its findings, what was told of them and a catalogue's change.
$runFacts = ['catalogue.revision' => '278', 'dashboard.result' => '{"run":"b1"}', 'notice.stock' => '["unbalanced"]', 'stock.result' => '{"run":"b2"}', 'stock.rows.unbalanced.0' => '[{"id":7}]', 'stock.stale' => '2000-01-01 13:28:48'];
$runJobs = [$job(1_900_015_000, 'dashboard.figures', 1_900_010_007, '45.000001'), $job(1_900_015_001, 'stock.audit', 0, '45.000002')];
$runBells = [$bell(1_900_015_000, 'orders', 1_900_010_007, '45.000003'), $bell(1_900_015_001, 'stock', 1, '45.000004')];
$copies->tables = ['alfa_tasks' => $runJobs, 'alfa_notifications' => $runBells, 'alfa_meta' => $facts($runFacts)];
$runner->note();
// Meanwhile the shop: the owner signs in and the Dashboard owes its figures, which a tick keeps; its own check of the
// stock finds the same, tells the same and marks the same second; it counts the same change of the catalogue.
$shopTables->tables['alfa_tasks'][] = $job(2297, 'dashboard.figures', 0, '48.000001');
$shopTables->tables['alfa_notifications'][] = $bell(41, 'stock', 1, '48.000002');
$shopTables->tables['alfa_meta'] = $facts(['dashboard.result' => '{"run":"c1"}', 'stock.result' => '{"run":"c2"}'] + $runFacts);
ob_start();
$leftByShop = $runner->left(arm: 'T1');
$saidShop = (string) ob_get_clean();
$shopLine = static fn (string $what): string => '  ENV   [T1] #__' . $what . ', made while the run ran, nothing on it names the run: not counted, not removed' . "\n";
$check('[TC19] ★ what the shop\'s own work wrote meanwhile is not counted, each new row an ENV line; one of its facts that is only not as it was is not printed', [$leftByShop, $saidShop], [
    [],
    $shopLine('alfa_tasks row 2297: job dashboard.figures, scope_key dashboard.figures, created_by 0') . $shopLine('alfa_notifications row 41: dedup_key stock')
        . $shopLine('alfa_meta notice.stock') . $shopLine('alfa_meta stock.rows.unbalanced.0') . $shopLine('alfa_meta stock.stale'),
]);
$check('[TC19] ★ the run\'s rows are found in its copies once it wrote them there, none before', [$foundBefore, $runner->found()], [[], ['alfa_meta', 'alfa_notifications', 'alfa_tasks']]);
// Planted: what the run wrote in its copies stands in the shop's tables too, under the shop's ids.
$shopTables->tables = [
    'alfa_tasks' => [['id' => 2298] + $runJobs[0], ['id' => 2299] + $runJobs[1]],
    'alfa_notifications' => [['id' => 42] + $runBells[0], ['id' => 43] + $runBells[1]],
    'alfa_meta' => $facts($runFacts),
];
ob_start();
$leftByRun = $runner->left(arm: 'T1');
ob_end_clean();
$check('[TC19] ★ each row of the run\'s planted in the shop\'s tables counts, a line each with why; a moment or a count alone names no one', $leftByRun, [
    '#__alfa_tasks row 2298: job dashboard.figures, scope_key dashboard.figures, created_by 1900010007 (created_by names 1900010007, of this run\'s id range)',
    '#__alfa_tasks row 2299: job stock.audit, scope_key stock.audit, created_by 0 (the row the run\'s copies held)',
    '#__alfa_notifications row 42: dedup_key orders (text_args names 1900010007, of this run\'s id range)',
    '#__alfa_notifications row 43: dedup_key stock (the row the run\'s copies held)',
    '#__alfa_meta dashboard.result (the row the run\'s copies held)',
    '#__alfa_meta notice.stock (the row the run\'s copies held)',
    '#__alfa_meta stock.result (the row the run\'s copies held)',
    '#__alfa_meta stock.rows.unbalanced.0 (the row the run\'s copies held)',
]);
$seamBase->setValue(null, 0);

try {
    RunnerRows::open(shop: $shopTables, copies: $copies);
    $opened = 'opened';
} catch (\LogicException) {
    $opened = 'refused';
}

$check('[TC19] with no copies held it refuses: the run\'s rows would be the shop\'s', $opened, 'refused');

// ── TC15 ────────────────────────────────────────────────────────────────────
echo "TC15 the census's memory\n";
/** What a census and a judge of one change raise the peak memory by, with the shop's files given, per folder. */
$peakOf = static function (int $folders, int $each) use ($siteRoot, $fileCensus, $remove): int {
    mkdir($siteRoot . '/images/commerce/many');

    for ($f = 0; $f < $folders; $f++) {
        mkdir(sprintf('%s/images/commerce/many/%03d', $siteRoot, $f));

        for ($i = 0; $i < $each; $i++) {
            file_put_contents(sprintf('%s/images/commerce/many/%03d/picture-%05d.jpg', $siteRoot, $f, $i), 'p');
        }
    }

    gc_collect_cycles();
    memory_reset_peak_usage();
    $start = memory_get_usage();
    $before = $fileCensus();
    unlink($siteRoot . '/images/commerce/many/000/picture-00000.jpg');
    $named = BackgroundTables::judge(before: $before, after: $fileCensus(), prefix: 'ab1_')['moved'] === ['images/commerce/many/000/picture-00000.jpg' => [1, null]];
    $raised = memory_get_peak_usage() - $start;
    $remove($siteRoot . '/images/commerce/many');

    return $named ? $raised : -1;
};
$spread = $peakOf(100, 200);
$one = $peakOf(1, 20000);
$check('[TC15] ★ a census of 20,000 files in 100 folders and a judge naming one raise the peak memory by less than 1 MB; of 20,000 files in one folder, by less than 6 MB (that folder\'s names, sorted)', [
    $spread >= 0 && $spread < 1048576, $one >= 0 && $one < 6291456,
], [true, true]);
echo "    peak raised by {$spread} bytes for 20,000 files in 100 folders, {$one} bytes for 20,000 in one folder\n";

echo "\ntable census: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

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
 *   [TC5] ★ the census does not count the rows of the users the run made itself (OwnShop), in the tables those users
 *         have rows in; every other row of those tables is counted (build 74: checkout-field-delete made its user
 *         after its first count, and #__users and #__user_usergroup_map were one row up)
 *
 * A database of its own in memory: nothing connects, nothing is written.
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
require_once \dirname(__DIR__) . '/harness/OwnShop.php';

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

    /** @param array<string, int|list<int>> $tables Table => rows, or the user id of each row. */
    public function __construct(private array $tables)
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
        if (preg_match('/^SELECT COUNT\(\*\) FROM `(\w+)`(?: WHERE `\w+` NOT IN \(([0-9,]+)\))?$/', (string) $this->sql, $m) !== 1 || !isset($this->tables[$m[1]])) {
            return 'not a count of a table';
        }

        $rows = $this->tables[$m[1]];
        $not = isset($m[2]) ? array_map('intval', explode(',', $m[2])) : [];

        if (\is_int($rows)) {
            return $not === [] ? (string) $rows : 'a count of a table of no users';
        }

        return (string) \count(array_diff($rows, $not));
    }
}

$db = new CensusTables(['ab1_alfa_items' => 4, 'ab1_session' => 30, 'ab1_finder_types' => 5, 'abx_users' => 9, 'ab12_alfa_items' => 7, 'zz_alfa_items' => 1]);
$check('[TC4] ★ every table of the prefix but its sessions, each by its rows; a prefix\'s underscore matches only itself', BackgroundTables::census(db: $db, prefix: 'ab1_'), ['ab1_alfa_items' => 4, 'ab1_finder_types' => 5]);

// ── TC5 ─────────────────────────────────────────────────────────────────────
echo "TC5 the run's own users\n";
$runUsers = new ReflectionProperty(OwnShop::class, 'users');
$db = new CensusTables(['ab1_alfa_items' => 4, 'ab1_users' => [7, 501], 'ab1_user_usergroup_map' => [7, 7, 501], 'ab1_user_profiles' => [501], 'ab1_session' => 3]);
$without = BackgroundTables::census(db: $db, prefix: 'ab1_');
$runUsers->setValue(null, [501 => true]);
$with = BackgroundTables::census(db: $db, prefix: 'ab1_');
$runUsers->setValue(null, []);
$check('[TC5] ★ the run\'s own user 501 is not counted in the users\' tables, a person\'s rows are; with no user of the run every row is', [$with, $without], [
    ['ab1_alfa_items' => 4, 'ab1_users' => 1, 'ab1_user_usergroup_map' => 2, 'ab1_user_profiles' => 0],
    ['ab1_alfa_items' => 4, 'ab1_users' => 2, 'ab1_user_usergroup_map' => 3, 'ab1_user_profiles' => 1],
]);

echo "\ntable census: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

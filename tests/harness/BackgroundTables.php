<?php

/**
 * The tables the shop writes on its own while a suite runs, which a suite's census of row counts does not judge.
 *
 * WHY THIS EXISTS. A suite counts the rows of the tables it can reach before and after its run, on a second
 * connection, so a row it leaves behind turns it red. On a shop in use other writers share those tables meanwhile: the
 * background runner (its queue and its gates, the rows it keeps of its own, the bells its jobs raise or withdraw, the
 * price index its catalogue job rewrites with the rules beside each price, the price contexts it prepares), Joomla's
 * scheduler and the staff working on the site (its action log). Their rows come and go whatever the suite does, so a
 * count of those tables says nothing about the suite and turns a clean run red.
 *
 * WHAT A SUITE DOES WITH IT. Its census still reads these tables, but the comparison leaves them out (owns()) and says
 * in one line which of them moved meanwhile (movedLine()). A suite that writes in one of them itself judges its own rows
 * there by what names them: its products, rules or orders, through rowsOf() or its own reads, after its teardown or its
 * rollback. Every other table of the census is still judged by its count. planted() proves such a check on the shop's
 * own tables: a row of each kind the run's rows give rise to, written there for a moment, turns it red.
 *
 * A row the run writes in a shop's real table of its own accord, to prove a check (planted(), or a suite's arm by
 * hand), is written with plant() and taken away with uproot(): plant() records it, the one place that knows it, so
 * the judges of what the run changed know it as the run's (wasPlanted(); ProcessSeam::untouched() takes its removal
 * as the run's own, neither counted nor shown as another writer's).
 *
 * Joomla also fills registries of its own the first time a feature of it is used on a site (FIRST_USE): on a site
 * laid fresh for the run they move under any suite, on a site in use they never move again. Such a table is not left
 * out by its name: a move of it is Joomla's own first-use registration, the environment, only when it only gained rows
 * and the table that would hold the feature's own work did not move; anything else of it is judged by its count.
 *
 * census() reads every table of the site but its sessions, row counts only, on the connection given (a second one, so
 * it reads what is committed); judge() compares two censuses this way. A table is counted by rows(), which leaves out
 * the rows of the users and the groups the run made itself (OwnShop): its own by construction, taken away when the run
 * ends, so a census taken before the user was made and one taken after it agree. A suite that counts a list of its own tables
 * counts each by rows() too.
 *
 * The census reads on a connection of its own (second()): a copy a suite holds in its own connection (ProcessSeam) is
 * never counted in place of the shop's table, and what the suite's open transaction holds is not yet the shop's.
 *
 * ANOTHER WRITER'S ROWS. People work on a shop while a suite runs: the owner adds a value to a field in the admin, and
 * the values' table and its name tables gain a row each. A move is judged by the one rule of whose change a row is
 * (ProcessSeam::attribution(), by which untouched() and ShopChanges judge a row), not by its count alone. With each
 * table's count the census keeps its highest key, read in the same statement (KEYS: a key of one integer column).
 * Where this process's own writes do not reach the shop's tables (it holds the seam's copies, ProcessSeam::base(), or
 * it is on a run of its own tables, IsolatedRun::site()), a table that only gained rows, all of them above the highest
 * key it held, has them read on the census's connection: a row the run planted (wasPlanted()) or one that names the
 * run (an id of its range, a record it made, a user it acted as) counts, named with why in the arm's label; when no
 * row does, the move is another writer's, an ENV line (say()), and is not counted. Every other move counts by its
 * count: rows gone (nothing is left on them to name anyone), rows added below that key, a table without such a key,
 * more rows than READ, or a process whose own writes reach the shop's tables.
 *
 * THE MEDIA FILES. The census also lists the files of the site's media folders, the ones the shop's media code works in
 * (MediaHelper::mediaRoots(): the Media component's file and image folders, Alfa Commerce's upload folder), and of its
 * download store (Storage::root(): the Options' path, else the root the install recorded), as the site's settings name
 * them, read on the census's connection: every file with its size and time, every folder by its path (from the site's
 * root; one outside it, as the download store is as a rule, by its full path). It is one entry of the census (FILES),
 * whose value stands for the listing it took. The listing is never held in memory: the folders are walked depth first,
 * each folder's entries in the byte order of their names (strcmp), and written as they are found to a file of the
 * census's own; judge() reads two of them line by line, comparing paths one part at a time in the same order. What the
 * census holds is one folder's names at each level of the walk: it grows with the largest folder, never with the shop's
 * files. A file or folder only the second listing has is left, a file of the shop's that is gone or whose size or time
 * changed is moved, each named in the arm's label. The files of every process are on the disk, so a request's or a
 * worker's files are counted as the suite's own. The run's own files, made and removed between the two counts, leave it
 * as it was: a folder's own time is not read. A site whose database has no extensions table (no Joomla) has no such
 * entry.
 *
 * The shop's queue keeps the singles and jobs of everyone. A run's own there are those its ids name, and those about a
 * record the run made, whoever queued them: a task names the record it is about by its subject_type and subject_id,
 * read as ShopChanges::namesRun() reads them (ShopChanges::SUBJECTS, the records FixtureIds holds; aboutRun()). A
 * suite judges them (rowsOf()); every other row made while the run ran is printed as the environment (others()),
 * never counted and never removed, so a follow-up job of the run's that nothing of it names is seen and not hidden.
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
 *   $oracle = BackgroundTables::second();
 *   $queueOpened = BackgroundTables::opens(db: $oracle);   // the queue's highest id, before the run's first write
 *   $before = BackgroundTables::census(db: $oracle, prefix: $p);
 *   ...
 *   $runIds = ['user_id' => [$userId], 'created_by' => [$userId]];
 *   $census = BackgroundTables::judge(before: $before, after: BackgroundTables::census(db: $oracle, prefix: $p), prefix: $p);
 *   $check('[T1] every table holds exactly the rows it held, and no table of this run is left' . $census['which'], [$census['moved'], $census['left']], [[], []]);
 *   BackgroundTables::say(judged: $census, arm: 'T1', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
 *   $check('[T1] nor in the tables the count leaves out', BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/FixtureIds.php';
require_once __DIR__ . '/ShopChanges.php';
require_once __DIR__ . '/ProcessEnd.php';

use Alfa\Component\Alfa\Administrator\Service\Download\Storage;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;

final class BackgroundTables
{
    /**
     * The tables, without the site's prefix.
     *
     * @var list<string>
     */
    public const NAMES = [
        // The runner: its queue, its gates, and the rows it keeps of its own (its last tick, a pause, the stored
        // results of its checks, the stamps of the catalogue).
        'alfa_tasks',
        'alfa_task_slots',
        'alfa_meta',
        // The bells the jobs raise and withdraw.
        'alfa_notifications',
        // The price index the catalogue job rewrites, the rules recorded beside each price, the generation it keeps
        // while it rewrites, and the price contexts and their group sets the preparation job makes.
        'alfa_items_price_index',
        'alfa_items_price_index_discounts',
        'alfa_items_price_index_prev',
        'alfa_price_contexts',
        'alfa_price_group_sets',
        // Joomla's scheduler and the staff's own actions on the site.
        'scheduler_logs',
        'action_logs',
    ];

    /**
     * Joomla's registries filled on the first use of a feature, without the site's prefix: each with the table that
     * holds the feature's own work, which a first-use registration leaves as it was.
     *
     * Smart Search: the Content - Smart Search plugin loads the finder plugins on a content event of any component
     * (onContentAfterSave, onContentAfterDelete, a change of state), and each finder plugin registers its content type
     * when it is made (Joomla\Component\Finder\Administrator\Indexer\Adapter::__construct(), through
     * Helper::addContentType() when the type is missing). On a site where nothing loaded them before, the first such
     * event of a run adds one row per finder plugin; an indexed record would be a link.
     *
     * @var array<string, string>
     */
    public const FIRST_USE = [
        'finder_types' => 'finder_links',
    ];

    /**
     * Columns of these tables whose id does not name what the column's name says, by table without the prefix:
     * Joomla's action log names by item_id the row of whatever its line speaks of (an article, a product, a category, a
     * user), so an id of the run's there may be another extension's row. A run's lines there are read by their user.
     *
     * @var array<string, list<string>>
     */
    private const ANY_KIND = [
        'action_logs' => ['item_id'],
    ];

    /** The shop's queue, without the site's prefix: its rows made while a run ran are each the run's or printed (others()). */
    private const QUEUE = 'alfa_tasks';

    /**
     * The census's entry for the files of the media folders: no table's name has a space. Its value stands for their
     * listing, which a file of this process's census folder keeps (judge() reads it).
     */
    public const FILES = 'media files';

    /**
     * @var array<int, string> The listings of the media folders the censuses of this process took, by the value their
     *      census entry holds: a file of the census folder, one line a file or folder in the walk's order (order()),
     *      the path from the site's root (a backslash, a tab and a new line written \\, \t and \n), a tab, its size, a
     *      tab, its time; a folder's path ends in / with 0 and 0.
     */
    private static array $listings = [];

    /**
     * The census's entry for the tables' highest keys: no table's name has a space. Its value stands for what this
     * process keeps of that census ($keys): the connection it read on and, for each table whose key is one integer
     * column, the column and its highest value then (null when the table held no row).
     */
    public const KEYS = 'row keys';

    /** The most rows a table may gain for judge() to read them one by one (the header, ANOTHER WRITER'S ROWS). */
    private const READ = 200;

    /** @var list<array{db: DatabaseInterface, keys: array<string, array{0: string, 1: int|null}>}> By the census entry KEYS holds. */
    private static array $keys = [];

    /** The census folder of this process: the listings' files, removed at its end (folder()). */
    private static ?string $folder = null;

    /**
     * @var array<string, list<array{0: array<string, int|string|null>, 1: int}>> Per table, without a prefix: each row
     *      the run planted in it (plant()), as written, with the number the table gave it (0 when it gives none).
     */
    private static array $planted = [];

    /**
     * Whether a census leaves a table out: one the shop writes on its own while a suite runs.
     *
     * @param string $table The table's name: in full, with Joomla's #__ placeholder, or without a prefix.
     * @param string $prefix The site's table prefix.
     */
    public static function owns(string $table, string $prefix): bool
    {
        return \in_array(self::bare(table: $table, prefix: $prefix), self::NAMES, true);
    }

    /**
     * A table's name without the site's prefix or Joomla's #__ placeholder.
     *
     * @param string $table The table's name.
     * @param string $prefix The site's table prefix.
     */
    private static function bare(string $table, string $prefix): string
    {
        foreach (['#__', $prefix] as $lead) {
            if ($lead !== '' && str_starts_with($table, $lead)) {
                return substr($table, \strlen($lead));
            }
        }

        return $table;
    }

    /**
     * The rows of a run still in these tables, counted by the ids that name them: for each table that has one of the
     * columns given, how many rows hold one of the run's ids there; in the shop's queue also every task about a record
     * the run made, whoever queued it (aboutRun()). A table with none of the run's rows is left out, so an empty answer
     * is a clean run. A column that names a row of any kind (ANY_KIND) is not read.
     *
     * @param DatabaseInterface $db A connection that reads what is committed (the census's second connection).
     * @param string $prefix The site's table prefix.
     * @param array<string, list<int>> $ids The run's ids by the column that holds them, e.g. ['item_id' => [12, 13]].
     *
     * @return array<string, int> By table name.
     */
    public static function rowsOf(DatabaseInterface $db, string $prefix, array $ids): array
    {
        [$ids, $columns] = self::named(db: $db, prefix: $prefix, ids: $ids, tables: self::NAMES);
        $about = self::aboutRun(db: $db);
        $left = [];

        if ($about !== '') {
            $columns[$prefix . self::QUEUE] ??= [];
        }

        foreach ($columns as $table => $named) {
            $where = array_map(static fn (string $column): string => $db->quoteName($column) . ' IN (' . implode(',', $ids[$column]) . ')', $named);

            if ($table === $prefix . self::QUEUE && $about !== '') {
                $where[] = $about;
            }

            $count = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table) . ' WHERE ' . implode(' OR ', $where))->loadResult();

            if ($count > 0) {
                $left[$table] = $count;
            }
        }

        ksort($left);

        return $left;
    }

    /**
     * The run's rows still in the shop's facts (alfa_meta), a table the census leaves out, by the names they are kept
     * under: a fact of the run's is named for a record of the run (a discount's reach, DiscountReach::META_PREFIX and
     * the discount's id), so its name is the id that names it there. Empty when none is left; a suite proves the read
     * with planted().
     *
     * @param DatabaseInterface $db     A connection that reads what is committed (the census's second connection).
     * @param string            $prefix The site's table prefix.
     * @param list<string>      $names  The names of the run's facts.
     *
     * @return array<string, int> The table, by name with the prefix, with the run's facts left in it.
     */
    public static function metaOf(DatabaseInterface $db, string $prefix, array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map('strval', $names), static fn (string $name): bool => $name !== '')));

        if ($names === []) {
            return [];
        }

        $count = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($prefix . 'alfa_meta') . ' WHERE ' . $db->quoteName('name')
            . ' IN (' . implode(',', array_map([$db, 'quote'], $names)) . ')')->loadResult();

        return $count > 0 ? [$prefix . 'alfa_meta' => $count] : [];
    }

    /**
     * The run's ids as rowsOf() and others() read them, and the columns that hold them in each of the tables named: each
     * list of ids made of positive ids without repeats, a column with no id left out, and a column of a table that
     * names a row of any kind (ANY_KIND) not read there.
     *
     * @param DatabaseInterface $db The connection to read the tables' columns on.
     * @param string $prefix The site's table prefix.
     * @param array<string, list<int>> $ids The run's ids by the column that holds them.
     * @param list<string> $tables The tables to read, without the prefix.
     *
     * @return array{0: array<string, list<int>>, 1: array<string, list<string>>} The ids by column, and the columns
     *         each table has among them, by table name with the prefix.
     */
    private static function named(DatabaseInterface $db, string $prefix, array $ids, array $tables): array
    {
        $ids = array_filter(array_map(
            static fn (array $list): array => array_values(array_unique(array_filter(array_map('intval', $list), static fn (int $id): bool => $id > 0))),
            $ids,
        ));

        if ($ids === []) {
            return [[], []];
        }

        $columns = [];
        $names = array_map(static fn (string $name): string => $db->quote($prefix . $name), $tables);

        foreach ($db->setQuery(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME IN (' . implode(',', $names) . ')'
            . ' AND COLUMN_NAME IN (' . implode(',', array_map(static fn (string $column): string => $db->quote($column), array_keys($ids))) . ')',
        )->loadRowList() ?: [] as [$table, $column]) {
            if (!\in_array((string) $column, self::ANY_KIND[self::bare(table: (string) $table, prefix: $prefix)] ?? [], true)) {
                $columns[(string) $table][] = (string) $column;
            }
        }

        return [$ids, $columns];
    }

    /**
     * The condition that names the rows of the shop's queue about a record the run made, whoever queued them: a task
     * names the record it is about by its kind (subject_type) and its id (subject_id), read as ShopChanges::namesRun()
     * reads them, by the kinds ShopChanges::SUBJECTS holds and the records FixtureIds holds of each. A task about the
     * run's order is the run's even when no user queued it (created_by 0). Empty when the run recorded no such record.
     *
     * @param DatabaseInterface $db The connection the condition is read on, for its quoting.
     */
    public static function aboutRun(DatabaseInterface $db): string
    {
        $terms = [];

        foreach (self::subjects() as $kind => $records) {
            $terms[] = '(' . $db->quoteName('subject_type') . ' = ' . $db->quote($kind) . ' AND ' . $db->quoteName('subject_id') . ' IN (' . implode(',', $records) . '))';
        }

        return implode(' OR ', $terms);
    }

    /**
     * The records the run made that a task can be about, by the kind a task names them by: ShopChanges::SUBJECTS read
     * against FixtureIds, positive ids without repeats, a kind with none left out.
     *
     * @return array<string, list<int>>
     */
    private static function subjects(): array
    {
        $subjects = [];

        foreach (ShopChanges::SUBJECTS as $kind => $table) {
            $records = array_values(array_unique(array_filter(
                array_map('intval', array_filter(FixtureIds::of($table), 'ctype_digit')),
                static fn (int $id): bool => $id > 0,
            )));

            if ($records !== []) {
                $subjects[$kind] = $records;
            }
        }

        return $subjects;
    }

    /**
     * Where the shop's queue stands as a run's window opens: its highest id, read on the connection given. Every row
     * after it was made while the run ran (ids only grow). A suite reads it before its first write and gives it to
     * others() at its end.
     *
     * @param DatabaseInterface $db A connection to the site's database.
     */
    public static function opens(DatabaseInterface $db): int
    {
        return (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) FROM ' . $db->quoteName('#__' . self::QUEUE))->loadResult();
    }

    /**
     * The rows of the shop's queue made since the run's window opened that none of the run's ids names and that are
     * about no record the run made (aboutRun()), one line each: the row's id, its kind (single or job, and its
     * handler), its scope and the user that queued it. Nothing proves such a row the run's, so it is never counted and
     * never removed: say() prints it as the environment, so a single or a job the run gave rise to, if one ever appears
     * there, is seen and not hidden. The ids and the records are read as rowsOf() reads them, so each row made
     * meanwhile goes either to the run's check or to these lines.
     *
     * @param DatabaseInterface $db A connection that reads what is committed (the census's second connection).
     * @param string $prefix The site's table prefix.
     * @param int $after The queue's highest id as the run's window opened (opens()).
     * @param array<string, list<int>> $ids The run's ids by the column that holds them, as its check gives them to rowsOf().
     *
     * @return list<string>
     */
    public static function others(DatabaseInterface $db, string $prefix, int $after, array $ids): array
    {
        $queue = $prefix . self::QUEUE;
        [$ids, $columns] = self::named(db: $db, prefix: $prefix, ids: $ids, tables: [self::QUEUE]);
        $named = $columns[$queue] ?? [];
        $subjects = self::subjects();
        $lines = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(array_values(array_unique(['id', 'type', 'handler', 'subject_type', 'subject_id', 'scope_key', 'created_by', ...$named]))))
            . ' FROM ' . $db->quoteName($queue) . ' WHERE ' . $db->quoteName('id') . ' > ' . $after . ' ORDER BY ' . $db->quoteName('id'),
        )->loadAssocList() ?: [] as $row) {
            foreach ($named as $column) {
                if (\in_array((int) $row[$column], $ids[$column], true)) {
                    continue 2;
                }
            }

            if (\in_array((int) $row['subject_id'], $subjects[(string) $row['subject_type']] ?? [], true)) {
                continue;
            }

            $lines[] = '#__' . self::QUEUE . ' row ' . (int) $row['id'] . ': ' . $row['type'] . ' ' . $row['handler'] . ', scope_key ' . ($row['scope_key'] ?? 'none')
                . ', created_by ' . (int) $row['created_by'] . ', made while the run ran, named by none of its ids and about no record it made: not counted, not removed';
        }

        return $lines;
    }

    /**
     * A table's rows as a census counts them: all of them but those of the users and the groups this run made and has
     * not removed, in the tables they have rows in ({@see OwnShop::TABLES}, {@see OwnShop::GROUP_TABLES},
     * OwnShop::notOwn()). Without OwnShop loaded, or with no such user or group, every row.
     *
     * @param DatabaseInterface $db The connection to read on.
     * @param string $table The table's name, with the site's prefix or #__.
     * @param string $prefix The site's table prefix.
     */
    public static function rows(DatabaseInterface $db, string $table, string $prefix): int
    {
        return self::counted(db: $db, table: $table, prefix: $prefix)[0];
    }

    /**
     * A table's rows as rows() counts them and, given its key column, the highest key among them, in one statement.
     *
     * @param DatabaseInterface $db The connection to read on.
     * @param string $table The table's name, with the site's prefix or #__.
     * @param string $prefix The site's table prefix.
     * @param string|null $key Its key column, when it is one integer column.
     *
     * @return array{0: int, 1: int|null} The count, and the highest key (null without a key, or when no row is there).
     */
    private static function counted(DatabaseInterface $db, string $table, string $prefix, ?string $key = null): array
    {
        $notOwn = class_exists('OwnShop', false) ? OwnShop::notOwn(db: $db, table: self::bare(table: $table, prefix: $prefix)) : '';
        $from = ' FROM ' . $db->quoteName($table) . ($notOwn === '' ? '' : ' WHERE ' . $notOwn);

        if ($key === null) {
            return [(int) $db->setQuery('SELECT COUNT(*)' . $from)->loadResult(), null];
        }

        $row = $db->setQuery('SELECT COUNT(*), MAX(' . $db->quoteName($key) . ')' . $from)->loadRow() ?: [0, null];

        return [(int) $row[0], $row[1] === null ? null : (int) $row[1]];
    }

    /**
     * The tables of the prefix whose key is one integer column, with that column: those whose added rows a judge can
     * read (KEYS).
     *
     * @param DatabaseInterface $db The connection.
     * @param string $prefix The prefix.
     *
     * @return array<string, string> Table, with the prefix => its key column.
     */
    private static function keyed(DatabaseInterface $db, string $prefix): array
    {
        $keyed = [];
        $rows = $db->setQuery(
            'SELECT s.TABLE_NAME AS name, MIN(s.COLUMN_NAME) AS keyColumn FROM information_schema.STATISTICS s'
            . ' JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = s.TABLE_SCHEMA AND c.TABLE_NAME = s.TABLE_NAME AND c.COLUMN_NAME = s.COLUMN_NAME'
            . ' WHERE s.TABLE_SCHEMA = DATABASE() AND s.INDEX_NAME = ' . $db->quote('PRIMARY') . ' AND s.TABLE_NAME LIKE ' . $db->quote(self::like(prefix: $prefix))
            . " GROUP BY s.TABLE_NAME HAVING COUNT(*) = 1 AND MAX(c.DATA_TYPE IN ('tinyint', 'smallint', 'mediumint', 'int', 'bigint')) = 1",
        )->loadAssocList() ?: [];

        foreach ($rows as $row) {
            if (isset($row['name'], $row['keyColumn'])) {
                $keyed[(string) $row['name']] = (string) $row['keyColumn'];
            }
        }

        return $keyed;
    }

    /**
     * Whether this process's own writes do not reach the shop's tables: it holds the seam's copies
     * (ProcessSeam::base()) or it is on a run of its own tables (IsolatedRun::site()). Only there are the rows a table
     * gained read as another writer's when none of them names the run.
     */
    private static function outOfReach(): bool
    {
        return ProcessSeam::base() > 0 || (class_exists('IsolatedRun', false) && IsolatedRun::site() !== null);
    }

    /**
     * The rows a table gained while the run ran, judged by the one rule of whose change a row is (the header, ANOTHER
     * WRITER'S ROWS).
     *
     * @param DatabaseInterface $db The connection the second census read on.
     * @param string $table The table, with the prefix.
     * @param string $prefix The site's table prefix.
     * @param int $gained How many rows it gained.
     * @param string $key Its key column.
     * @param int|null $above Its highest key in the first census; null when it held no row.
     * @param int $upTo Its highest key in the second census.
     *
     * @return array{0: bool, 1: string} True with what the ENV line says when every row is another writer's; false with
     *         why the move counts otherwise ('' when its rows were not read).
     */
    private static function added(DatabaseInterface $db, string $table, string $prefix, int $gained, string $key, ?int $above, int $upTo): array
    {
        if (!self::outOfReach()) {
            return [false, ''];
        }

        if ($gained > self::READ) {
            return [false, 'more rows than are read one by one'];
        }

        $bare = self::bare(table: $table, prefix: $prefix);
        $notOwn = class_exists('OwnShop', false) ? OwnShop::notOwn(db: $db, table: $bare) : '';
        $column = $db->quoteName($key);
        $where = [...($above === null ? [] : [$column . ' > ' . $above]), $column . ' <= ' . $upTo, ...($notOwn === '' ? [] : ['(' . $notOwn . ')'])];
        $rows = $db->setQuery(
            'SELECT * FROM ' . $db->quoteName($table) . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $column . ' LIMIT ' . ($gained + 1),
        )->loadAssocList() ?: [];

        if (\count($rows) !== $gained) {
            return [false, 'rows gone too, or added below its highest key: not read one by one'];
        }

        $keys = [];

        foreach ($rows as $row) {
            $id = (string) ($row[$key] ?? '');
            $why = self::wasPlanted(table: $bare, keys: [$key], key: $id) ? 'planted by the run' : ProcessSeam::attribution($row);

            if ($why !== null) {
                return [false, $key . ' ' . $id . ': ' . $why];
            }

            $keys[] = $id;
        }

        return [true, $key . ' ' . implode(', ', $keys) . ' added while the run ran, by another writer: nothing on '
            . (\count($keys) === 1 ? 'it' : 'them') . ' names the run'];
    }

    /**
     * Every table of the site but its sessions, with its rows (rows()), and the files of its media folders (FILES): the
     * census a suite takes before and after its run.
     *
     * @param DatabaseInterface $db The connection to read on: a second one, which reads what is committed.
     * @param string $prefix The site's table prefix.
     * @param string|null $site The site's root folder; JPATH_ROOT when not given.
     *
     * @return array<string, int> By table name, with the prefix; the media files under FILES.
     */
    public static function census(DatabaseInterface $db, string $prefix, ?string $site = null): array
    {
        $out = [];
        $tables = self::tables(db: $db, prefix: $prefix);
        $keyed = self::keyed(db: $db, prefix: $prefix);
        $keys = [];

        foreach ($tables as $table) {
            if (str_contains($table, 'session')) {
                continue;
            }

            [$out[$table], $highest] = self::counted(db: $db, table: $table, prefix: $prefix, key: $keyed[$table] ?? null);

            if (isset($keyed[$table])) {
                $keys[$table] = [$keyed[$table], $highest];
            }
        }

        if ($keys !== []) {
            self::$keys[] = ['db' => $db, 'keys' => $keys];
            $out[self::KEYS] = array_key_last(self::$keys);
        }

        if (\in_array($prefix . 'extensions', $tables, true)) {
            $site = (string) realpath($site ?? JPATH_ROOT);
            $out[self::FILES] = self::listing(roots: self::roots(db: $db, prefix: $prefix, site: $site, tables: $tables), site: $site);
        }

        return $out;
    }

    /**
     * The folders the census lists, from the shop's settings: its media folders as the shop's media code takes them
     * (MediaHelper::mediaRoots(): the Media component's file and image folders, Alfa Commerce's upload folder), and its
     * download store as Storage::root() takes it (the Options' path, else the root the install recorded in alfa_meta;
     * an absolute path, outside the site's root as a rule). Each that is there and is neither the site's root nor holds
     * it; one inside another is walked with it.
     *
     * @param DatabaseInterface $db The census's connection.
     * @param string $prefix The site's table prefix.
     * @param string $site The site's root folder, resolved.
     * @param list<string> $tables The site's tables, as the census listed them.
     *
     * @return list<string> Their real paths.
     */
    private static function roots(DatabaseInterface $db, string $prefix, string $site, array $tables): array
    {
        $params = self::settings(db: $db, prefix: $prefix);
        $setting = static fn (string $component, string $name, string $default): string => trim((string) (($params[$component][$name] ?? '') ?: $default), '/');
        $roots = [];
        $store = self::store(db: $db, prefix: $prefix, params: $params, tables: $tables);
        $folders = [$setting('com_media', 'file_path', 'images'), $setting('com_media', 'image_path', 'images'), $setting('com_alfa', 'media_save_location', 'images/commerce')];
        $absolute = $store === '' ? [] : [$store];

        foreach ([...array_map(static fn (string $folder): string => $folder === '' ? '' : $site . '/' . $folder, $folders), ...$absolute] as $path) {
            $real = $path === '' || $site === '' ? false : realpath($path);

            if ($real !== false && is_dir($real) && $real !== $site && !str_starts_with($site, rtrim($real, \DIRECTORY_SEPARATOR) . \DIRECTORY_SEPARATOR)) {
                $roots[$real] = $real;
            }
        }

        $inside = static fn (string $root): bool => array_filter($roots, static fn (string $other): bool => $other !== $root && str_starts_with($root, $other . \DIRECTORY_SEPARATOR)) !== [];
        return array_values(array_filter($roots, static fn (string $root): bool => !$inside($root)));
    }

    /**
     * The shop's download store as Storage::root() takes it, read from the settings under the prefix given: the
     * Options' path (downloads_storage_path) when it names one, else the root the install recorded in alfa_meta
     * (Storage::META_ROOT). The census walks it (roots()); a suite reads by it that a file of its run is not there.
     *
     * @param DatabaseInterface $db A connection that reads the tables under the prefix.
     * @param string $prefix The site's table prefix.
     *
     * @return string Its path as recorded, '' when neither names one.
     */
    public static function downloadStore(DatabaseInterface $db, string $prefix): string
    {
        return self::store(db: $db, prefix: $prefix, params: self::settings(db: $db, prefix: $prefix), tables: self::tables(db: $db, prefix: $prefix));
    }

    /**
     * The tables under the prefix given, by their full names.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $prefix The prefix.
     *
     * @return list<string>
     */
    private static function tables(DatabaseInterface $db, string $prefix): array
    {
        return array_map('strval', $db->setQuery('SHOW TABLES LIKE ' . $db->quote(self::like(prefix: $prefix)))->loadColumn() ?: []);
    }

    /**
     * A LIKE pattern of every name that starts with the prefix, the prefix's own underscores and percent signs matched
     * as themselves.
     *
     * @param string $prefix The prefix.
     */
    private static function like(string $prefix): string
    {
        return str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefix) . '%';
    }

    /**
     * The settings of the Media component and of Alfa Commerce in the extensions table under the prefix given.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $prefix The prefix.
     *
     * @return array<string, array<mixed>> By the component's element.
     */
    private static function settings(DatabaseInterface $db, string $prefix): array
    {
        $params = [];

        foreach ($db->setQuery('SELECT ' . $db->quoteName('element') . ', ' . $db->quoteName('params') . ' FROM ' . $db->quoteName($prefix . 'extensions')
            . ' WHERE ' . $db->quoteName('type') . " = 'component' AND " . $db->quoteName('element') . " IN ('com_media', 'com_alfa')")->loadAssocList() ?: [] as $row) {
            $params[(string) $row['element']] = (array) (json_decode((string) $row['params'], true) ?: []);
        }

        return $params;
    }

    /**
     * The download store by the settings and tables already read (downloadStore()).
     *
     * @param DatabaseInterface $db The connection.
     * @param string $prefix The prefix.
     * @param array<string, array<mixed>> $params The components' settings (settings()).
     * @param list<string> $tables The tables under the prefix (tables()).
     */
    private static function store(DatabaseInterface $db, string $prefix, array $params, array $tables): string
    {
        $store = trim((string) ($params['com_alfa']['downloads_storage_path'] ?? ''));

        if ($store === '' && \in_array($prefix . 'alfa_meta', $tables, true)) {
            $store = trim((string) $db->setQuery(
                'SELECT ' . $db->quoteName('value') . ' FROM ' . $db->quoteName($prefix . 'alfa_meta') . ' WHERE ' . $db->quoteName('name') . ' = ' . $db->quote(Storage::META_ROOT),
            )->loadResult());
        }

        return rtrim($store, '/\\');
    }

    /**
     * Every file under the folders given, with its size and time, and every folder by its path (ending in /, with 0
     * and 0: a folder's time moves with what is made and removed in it), by its path from the site's root, written
     * to a file of the census folder as the walk finds them (walk()), in the order judge() reads them (order()):
     * never held in memory. The folders are walked in that order too.
     *
     * @param list<string> $roots The folders, resolved.
     * @param string $site The site's root folder, resolved.
     *
     * @return int The census entry: a number its listing's sha1 gives, by which this process keeps the file.
     *
     * @throws \RuntimeException When the listing cannot be written.
     */
    private static function listing(array $roots, string $site): int
    {
        $file = self::folder() . '/' . bin2hex(random_bytes(6));
        $out = fopen($file, 'wb');

        if ($out === false) {
            throw new \RuntimeException('BackgroundTables: the media files\' listing cannot be written to ' . $file);
        }

        $from = static fn (string $path): string => str_starts_with($path, $site . \DIRECTORY_SEPARATOR) ? substr($path, \strlen($site) + 1) : $path;
        $hash = hash_init('sha1');
        $write = static function (string $line) use ($out, $hash): void {
            fwrite($out, $line);
            hash_update($hash, $line);
        };
        usort($roots, static fn (string $one, string $other): int => self::order(one: $from($one), other: $from($other)));
        clearstatcache();

        foreach ($roots as $root) {
            self::walk(folder: $root, path: $from($root), write: $write);
        }

        fclose($out);
        $entry = (int) hexdec(substr(hash_final($hash), 0, 15));

        if (isset(self::$listings[$entry])) {
            unlink($file);
        } else {
            self::$listings[$entry] = $file;
        }

        return $entry;
    }

    /**
     * One folder of the walk, depth first: its entries in the byte order of their names (strcmp), each written as a
     * line (listing()), a folder before what it holds. A link to a folder is listed and not followed; a folder that
     * cannot be read is left out; a file gone between the listing and its reading is not there.
     *
     * @param string $folder The folder on the disk.
     * @param string $path Its path from the site's root.
     * @param callable(string): void $write Writes one line of the listing.
     */
    private static function walk(string $folder, string $path, callable $write): void
    {
        $names = @scandir($folder, \SCANDIR_SORT_NONE);

        if ($names === false) {
            return;
        }

        $names = array_values(array_diff($names, ['.', '..']));
        usort($names, 'strcmp');

        foreach ($names as $name) {
            $onDisk = $folder . \DIRECTORY_SEPARATOR . $name;
            $here = $path . '/' . $name;

            if (is_dir($onDisk)) {
                $write(self::encoded(path: $here) . "/\t0\t0\n");

                if (!is_link($onDisk)) {
                    self::walk(folder: $onDisk, path: $here, write: $write);
                }

                continue;
            }

            $stat = @stat($onDisk);

            if ($stat !== false) {
                $write(self::encoded(path: $here) . "\t" . $stat['size'] . "\t" . $stat['mtime'] . "\n");
            }
        }
    }

    /**
     * The order of two paths of a listing as the walk writes them: part by part, each part by the byte order of its
     * name (strcmp), a path before the paths under it; a folder's / and the line's encoding (encoded()) are not read.
     *
     * @param string $one A path as a listing holds it.
     * @param string $other Another.
     *
     * @return int Less than 0, 0 or more than 0, as strcmp() answers.
     */
    private static function order(string $one, string $other): int
    {
        $ones = explode('/', rtrim(self::decoded(path: $one), '/'));
        $others = explode('/', rtrim(self::decoded(path: $other), '/'));

        foreach ($ones as $i => $part) {
            if (!isset($others[$i])) {
                return 1;
            }

            $by = strcmp($part, $others[$i]);

            if ($by !== 0) {
                return $by;
            }
        }

        return \count($ones) <=> \count($others);
    }

    /**
     * The census folder of this process, made on its first listing in the system's temporary folder and removed with
     * its files when the process that made it ends, after every shutdown function the suite and the helpers queue
     * (ProcessEnd::last()), so a census a suite takes in its own end still has its folder (a process forked from it
     * leaves it). A census folder older than a day is one a killed process left (no suite runs a day): it is removed
     * first.
     */
    private static function folder(): string
    {
        if (self::$folder !== null) {
            return self::$folder;
        }

        $removeFolder = static function (string $folder): void {
            foreach (glob($folder . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($folder);
        };

        foreach (glob(sys_get_temp_dir() . '/alfa-census-*', \GLOB_ONLYDIR) ?: [] as $left) {
            if ((int) @filemtime($left) < time() - 86400) {
                $removeFolder($left);
            }
        }

        $folder = sys_get_temp_dir() . '/alfa-census-' . getmypid() . '-' . bin2hex(random_bytes(3));

        if (!mkdir($folder, 0700)) {
            throw new \RuntimeException('BackgroundTables: the census folder ' . $folder . ' cannot be made');
        }

        ProcessEnd::last('the census folder (' . $folder . ')', static fn () => $removeFolder($folder));

        return self::$folder = $folder;
    }

    /**
     * A path as a listing's line holds it: a backslash, a tab and a new line written \\, \t and \n, so a line is one
     * file and its first field the whole path (decoded()).
     */
    private static function encoded(string $path): string
    {
        return strtr($path, ['\\' => '\\\\', "\t" => '\\t', "\n" => '\\n']);
    }

    /** A listing's path as the disk holds it (encoded()). */
    private static function decoded(string $path): string
    {
        return strtr($path, ['\\\\' => '\\', '\\t' => "\t", '\\n' => "\n"]);
    }

    /**
     * Two listings of the media folders compared (census(), FILES), read line by line in the walk's order (order()):
     * the files and folders only the second has, and the shop's that are gone or whose file changed in size or time,
     * each with the words of the arm's label. What it holds grows with what changed, never with the listings. A
     * listing this process did not take is named as changed, whole.
     *
     * @param int $before The census entry before the run.
     * @param int $after The census entry after it.
     *
     * @return array{0: array<string, array{0: int, 1: int|null}>, 1: list<string>, 2: list<string>} The moved (path =>
     *         [size before, size after or null when gone]), the left, and their words.
     */
    private static function files(int $before, int $after): array
    {
        $was = isset(self::$listings[$before]) ? fopen(self::$listings[$before], 'rb') : false;
        $is = isset(self::$listings[$after]) ? fopen(self::$listings[$after], 'rb') : false;

        if ($was === false || $is === false) {
            return [[self::FILES => [$before, $after]], [], [self::FILES . ' changed: a listing this process did not take']];
        }

        /** The next line of a listing: [path as written, size, time], or null at its end. */
        $next = static function ($handle): ?array {
            $line = fgets($handle);

            if ($line === false) {
                return null;
            }

            $fields = explode("\t", rtrim($line, "\n"));

            return [$fields[0], (int) ($fields[1] ?? 0), (int) ($fields[2] ?? 0)];
        };
        $at = static fn (array $file): string => $file[1] . ' bytes at ' . gmdate('Y-m-d H:i:s', $file[2]);
        $moved = [];
        $left = [];
        $movedSaid = [];
        $old = $next($was);
        $new = $next($is);

        while ($old !== null || $new !== null) {
            $order = $old === null ? 1 : ($new === null ? -1 : self::order(one: $old[0], other: $new[0]));

            if ($order < 0) {
                $path = self::decoded(path: $old[0]);
                $moved[$path] = [$old[1], null];
                $movedSaid[] = $path . ' gone';
                $old = $next($was);
            } elseif ($order > 0) {
                $left[] = self::decoded(path: $new[0]);
                $new = $next($is);
            } else {
                if ($old[1] !== $new[1] || $old[2] !== $new[2]) {
                    $path = self::decoded(path: $old[0]);
                    $moved[$path] = [$old[1], $new[1]];
                    $movedSaid[] = $path . ' changed from ' . $at($old) . ' to ' . $at($new);
                }

                $old = $next($was);
                $new = $next($is);
            }
        }

        fclose($was);
        fclose($is);

        return [$moved, $left, [...$movedSaid, ...array_map(static fn (string $path): string => $path . ' left', $left)]];
    }

    /**
     * A connection of the census's own to the site's database, as the site's configuration names it: it reads what is
     * committed, and the real tables, never a copy another connection holds.
     */
    public static function second(): DatabaseInterface
    {
        $config = Factory::getContainer()->get('config');

        return (new DatabaseFactory())->getDriver((string) $config->get('dbtype'), [
            'host' => $config->get('host'), 'user' => $config->get('user'), 'password' => $config->get('password'),
            'database' => $config->get('db'), 'prefix' => $config->get('dbprefix'),
        ]);
    }

    /**
     * Two censuses compared: the tables whose rows moved, the tables of the run left, Joomla's own first-use
     * registrations ({@see self::FIRST_USE}) and the tables the shop writes on its own that moved.
     *
     * A first-use registration is a table of FIRST_USE that only gained rows while its feature's table was there before
     * and after with the same rows: its line names both, by #__ and their counts, never a row. Any other move of it is
     * in 'moved'.
     *
     * The media files (FILES) are judged by their listings (files()): a file of the shop's gone or changed is in
     * 'moved' by its path from the site's root, with its size before and after (null when gone); a file or folder
     * only the second listing has is in 'left' by its path, a folder's ending in /; each is named in 'which'.
     *
     * A table that only gained rows is read row by row where the header says (ANOTHER WRITER'S ROWS, KEYS): when no
     * row names the run its move is in 'environment', not in 'moved'; when one does, 'which' says which and why.
     *
     * @param array<string, int> $before The census before the run, by table.
     * @param array<string, int> $after The census after it.
     * @param string $prefix The site's table prefix.
     *
     * @return array{moved: array<string, array{0: int, 1: int|null}>, left: list<string>, firstUse: list<string>,
     *     environment: list<string>, busy: string, which: string}
     *         moved: table => [rows before, rows after or null when gone], and the media files' path => [size before,
     *         size after or null when gone]; left: the tables only the second census has, and the files' and folders'
     *         paths only the second listing has; environment: each table another writer added rows to, a line;
     *         which: the moved and left tables named by #__ with their counts, never a row, after ': ', for the end of
     *         the arm's label, so a run that keeps only the labels of its failures still says which ('' when none).
     */
    public static function judge(array $before, array $after, string $prefix): array
    {
        $moved = [];
        $firstUse = [];
        $environment = [];
        $why = [];
        $named = static fn (string $table): string => '#__' . self::bare(table: $table, prefix: $prefix);
        [$filesMoved, $filesLeft, $filesSaid] = isset($before[self::FILES], $after[self::FILES]) && $before[self::FILES] !== $after[self::FILES]
            ? self::files(before: $before[self::FILES], after: $after[self::FILES])
            : [[], [], []];
        $keysBefore = self::$keys[$before[self::KEYS] ?? -1]['keys'] ?? [];
        $read = self::$keys[$after[self::KEYS] ?? -1] ?? null;
        unset($before[self::FILES], $after[self::FILES], $before[self::KEYS], $after[self::KEYS]);

        foreach ($before as $table => $count) {
            $table = (string) $table;
            $now = $after[$table] ?? null;

            if ($now === $count || self::owns(table: $table, prefix: $prefix)) {
                continue;
            }

            $work = self::FIRST_USE[self::bare(table: $table, prefix: $prefix)] ?? null;
            $workTable = $work === null ? '' : (str_starts_with($table, '#__') ? '#__' : $prefix) . $work;

            if ($work !== null && $now !== null && $now > $count && isset($before[$workTable], $after[$workTable]) && $before[$workTable] === $after[$workTable]) {
                $firstUse[] = $named($table) . ' from ' . $count . ' to ' . $now . ': Joomla\'s own registry, filled on the first use of its feature ('
                    . $named($workTable) . ' held ' . $after[$workTable] . ' rows before and after)';

                continue;
            }

            [$column, $highest] = $keysBefore[$table] ?? ['', null];
            [$columnNow, $highestNow] = $read['keys'][$table] ?? ['', null];

            if ($read !== null && $now !== null && $now > $count && $column !== '' && $column === $columnNow && $highestNow !== null) {
                [$others, $said] = self::added(db: $read['db'], table: $table, prefix: $prefix, gained: $now - $count, key: $column, above: $highest, upTo: $highestNow);

                if ($others) {
                    $environment[] = $named($table) . ' from ' . $count . ' to ' . $now . ': ' . $said;

                    continue;
                }

                $why[$table] = $said === '' ? '' : ' (' . $said . ')';
            }

            $moved[$table] = [$count, $now];
        }

        $left = array_values(array_diff(array_keys($after), array_keys($before)));
        $which = implode('; ', [
            ...array_map(static fn (string $table, array $counts): string => $named($table) . ' from ' . $counts[0] . ' to ' . ($counts[1] ?? 'gone') . ($why[$table] ?? ''), array_keys($moved), $moved),
            ...array_map(static fn (string $table): string => $named($table) . ' left', $left),
            ...$filesSaid,
        ]);

        return [
            'moved' => $moved + $filesMoved,
            'left' => [...$left, ...$filesLeft],
            'firstUse' => $firstUse,
            'environment' => $environment,
            'busy' => self::movedLine(before: $before, after: $after, prefix: $prefix),
            'which' => $which === '' ? '' : ': ' . $which,
        ];
    }

    /**
     * What a judged census says besides its count, under the arm that judged it: each first-use registration of
     * Joomla's, each table another writer added rows to and each row of the queue no id of the run's names (others())
     * as an environment line (ENV, which a run reads as the site's, not the suite's), and the tables the shop wrote
     * meanwhile as a note.
     *
     * @param array{firstUse?: list<string>, environment?: list<string>, busy?: string} $judged What judge() answered;
     *        [] for a suite that judges no census of its own.
     * @param string $arm The arm's tag, without brackets ('T1').
     * @param list<string> $others What others() answered.
     */
    public static function say(array $judged, string $arm, array $others = []): void
    {
        foreach ([...$judged['firstUse'] ?? [], ...$judged['environment'] ?? [], ...$others] as $line) {
            echo "  ENV   [{$arm}] {$line}\n";
        }

        if (($judged['busy'] ?? '') !== '') {
            echo "  note [{$arm}] {$judged['busy']}\n";
        }
    }

    /**
     * These tables as they moved while the suite ran, in one line a reader can use to tell a busy shop from a leak
     * ('' when none moved). Keys of the counts without the prefix are read as they are.
     *
     * @param array<string, int> $before The census before the run, by table.
     * @param array<string, int> $after The census after it.
     * @param string $prefix The site's table prefix.
     */
    public static function movedLine(array $before, array $after, string $prefix): string
    {
        $moved = [];

        foreach ($before as $table => $count) {
            if (self::owns(table: (string) $table, prefix: $prefix) && ($after[$table] ?? null) !== $count) {
                $moved[] = self::bare(table: (string) $table, prefix: $prefix) . ' ' . $count . ' to ' . ($after[$table] ?? 'none');
            }
        }

        return $moved === [] ? '' : 'written by the shop meanwhile, not judged by their count: ' . implode(', ', $moved);
    }

    /**
     * A suite's check of what its run left, proven on the shop's own tables: for each kind of row the run's rows give
     * rise to, one row naming the run is written in its table, the check is read with it there and again once it is
     * taken away. The check must name the table with the row and must not name it without.
     *
     * Each row goes at once, by every value it was written with, whatever the check does. The connection must commit
     * at once: no transaction open on it, no copy of these tables held on it (ProcessSeam).
     *
     * @param DatabaseInterface $db The connection the rows are written on.
     * @param callable(): array<string, mixed> $left The suite's check: what of the run it finds left, by table name
     *                                                with the site's prefix; empty when nothing.
     * @param array<string, array<string, int|string>> $rows By table, with Joomla's #__ placeholder: the row to write.
     *
     * @return array<string, string> The tables the check did not prove, by #__ name: 'not found' (the row was there and
     *                               the check did not name the table) or 'still named' (the row was gone and the check
     *                               named the table). Empty when the check found every row and let it go.
     */
    public static function planted(DatabaseInterface $db, callable $left, array $rows): array
    {
        $missed = [];

        foreach ($rows as $table => $row) {
            $name = $db->replacePrefix((string) $table);
            self::plant(db: $db, table: (string) $table, row: $row);

            try {
                $found = \array_key_exists($name, $left());
            } finally {
                self::uproot(db: $db, table: (string) $table, row: $row);
            }

            if (!$found) {
                $missed[(string) $table] = 'not found';
            } elseif (\array_key_exists($name, $left())) {
                $missed[(string) $table] = 'still named';
            }
        }

        return $missed;
    }

    /**
     * planted() of a single of no user (created_by 0) in the shop's queue about the first record of the kind given that
     * the run made (aboutRun()): the proof that a task about a record of the run's is the run's, whoever queued it. The
     * suite makes that record itself (an order of its own, OwnProduct::make() for a product to place it with), so the
     * row is always planted; a run that made none has nothing to prove it with, and the answer says so, failing the
     * check.
     *
     * @param DatabaseInterface $db The connection the row is written on, as planted() asks.
     * @param callable(): array<string, mixed> $left The suite's check, as planted() asks.
     * @param string $kind A kind a task names a record by (ShopChanges::SUBJECTS).
     *
     * @return array<string, string> As planted(); for a run that made no record of the kind, its table with why.
     *
     * @throws \InvalidArgumentException When no task names a record by that kind.
     */
    public static function plantedAbout(DatabaseInterface $db, callable $left, string $kind): array
    {
        if (!isset(ShopChanges::SUBJECTS[$kind])) {
            throw new \InvalidArgumentException('a task names a record by ' . implode(', ', array_keys(ShopChanges::SUBJECTS)) . ', not by ' . $kind);
        }

        $record = self::subjects()[$kind][0] ?? 0;

        if ($record === 0) {
            return ['#__' . self::QUEUE => 'not planted: the run made no ' . $kind . ' for a task to be about'];
        }

        $now = gmdate('Y-m-d H:i:s');

        return self::planted(db: $db, left: $left, rows: ['#__' . self::QUEUE => [
            'type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => $now,
            'created_at' => $now, 'updated_at' => $now, 'created_by' => 0, 'subject_type' => $kind, 'subject_id' => $record,
        ]]);
    }

    /**
     * Write a row of the run's own in a shop's real table, on a connection that commits at once, and record it (the
     * header): the run's judges know it as the run's (wasPlanted()). Taken away with uproot().
     *
     * @param DatabaseInterface $db    The connection: no transaction open on it, no copy of the table held on it.
     * @param string            $table The table, with Joomla's #__ placeholder.
     * @param array<string, int|string|null> $row The row, by column.
     *
     * @since  2.3.0
     */
    public static function plant(DatabaseInterface $db, string $table, array $row): void
    {
        $written = (object) $row;
        $db->insertObject($table, $written);
        self::$planted[self::bare(table: $table, prefix: $db->getPrefix())][] = [$row, (int) $db->insertid()];
    }

    /**
     * Take away a row the run planted, by the values given: every value it was written with, or its key when the arm
     * changed it since. It stays recorded, so its removal is known as the run's.
     *
     * @param DatabaseInterface $db    The connection it was planted on.
     * @param string            $table The table, with Joomla's #__ placeholder.
     * @param array<string, int|string> $row The values that name it, by column.
     *
     * @since  2.3.0
     */
    public static function uproot(DatabaseInterface $db, string $table, array $row): void
    {
        $db->setQuery('DELETE FROM ' . $db->quoteName($table) . ' WHERE ' . implode(' AND ', array_map(
            static fn (string $column, int|string $value): string => $db->quoteName($column) . ' = ' . $db->quote((string) $value),
            array_keys($row),
            $row,
        )))->execute();
    }

    /**
     * Whether a row of a table is one the run planted (plant()), by its key as ProcessSeam names a row: its key
     * columns' values joined with '/' ('12', or '3/7'). A table's own number stands for a key of one column the row
     * did not name.
     *
     * @param string       $table The table, without a prefix.
     * @param list<string> $keys  Its key columns.
     * @param string       $key   The row's key.
     *
     * @since  2.3.0
     */
    public static function wasPlanted(string $table, array $keys, string $key): bool
    {
        foreach (self::$planted[$table] ?? [] as [$row, $number]) {
            $values = [];

            foreach ($keys as $column) {
                if (\array_key_exists($column, $row)) {
                    $values[] = (string) $row[$column];
                } elseif (\count($keys) === 1 && $number > 0) {
                    $values[] = (string) $number;
                } else {
                    continue 2;
                }
            }

            if (implode('/', $values) === $key) {
                return true;
            }
        }

        return false;
    }
}

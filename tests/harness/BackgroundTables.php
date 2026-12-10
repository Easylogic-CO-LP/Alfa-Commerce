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
 * the rows of the users the run made itself (OwnShop): its own by construction, taken away when the run ends, so a
 * census taken before the user was made and one taken after it agree. A suite that counts a list of its own tables
 * counts each by rows() too.
 *
 * The census reads on a connection of its own (second()): a copy a suite holds in its own connection (ProcessSeam) is
 * never counted in place of the shop's table, and what the suite's open transaction holds is not yet the shop's.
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
     * A table's rows as a census counts them: all of them but those of the users this run made and has not removed,
     * in the tables those users have rows in ({@see OwnShop::TABLES}). Without OwnShop loaded, or with no such user,
     * every row.
     *
     * @param DatabaseInterface $db The connection to read on.
     * @param string $table The table's name, with the site's prefix or #__.
     * @param string $prefix The site's table prefix.
     */
    public static function rows(DatabaseInterface $db, string $table, string $prefix): int
    {
        $own = class_exists('OwnShop', false) ? OwnShop::users() : [];
        $column = $own === [] ? null : (OwnShop::TABLES[self::bare(table: $table, prefix: $prefix)] ?? null);

        return (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table)
            . ($column === null ? '' : ' WHERE ' . $db->quoteName($column) . ' NOT IN (' . implode(',', $own) . ')'))->loadResult();
    }

    /**
     * Every table of the site but its sessions, with its rows (rows()): the census a suite takes before and after its run.
     *
     * @param DatabaseInterface $db The connection to read on: a second one, which reads what is committed.
     * @param string $prefix The site's table prefix.
     *
     * @return array<string, int> By table name, with the prefix.
     */
    public static function census(DatabaseInterface $db, string $prefix): array
    {
        $out = [];

        foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefix) . '%'))->loadColumn() ?: [] as $table) {
            if (!str_contains((string) $table, 'session')) {
                $out[(string) $table] = self::rows(db: $db, table: (string) $table, prefix: $prefix);
            }
        }

        return $out;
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
     * @param array<string, int> $before The census before the run, by table.
     * @param array<string, int> $after The census after it.
     * @param string $prefix The site's table prefix.
     *
     * @return array{moved: array<string, array{0: int, 1: int|null}>, left: list<string>, firstUse: list<string>, busy: string, which: string}
     *         moved: table => [rows before, rows after or null when gone]; left: the tables only the second census has;
     *         which: the moved and left tables named by #__ with their counts, never a row, after ': ', for the end of
     *         the arm's label, so a run that keeps only the labels of its failures still says which ('' when none).
     */
    public static function judge(array $before, array $after, string $prefix): array
    {
        $moved = [];
        $firstUse = [];
        $named = static fn (string $table): string => '#__' . self::bare(table: $table, prefix: $prefix);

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

            $moved[$table] = [$count, $now];
        }

        $left = array_values(array_diff(array_keys($after), array_keys($before)));
        $which = implode('; ', [
            ...array_map(static fn (string $table, array $counts): string => $named($table) . ' from ' . $counts[0] . ' to ' . ($counts[1] ?? 'gone'), array_keys($moved), $moved),
            ...array_map(static fn (string $table): string => $named($table) . ' left', $left),
        ]);

        return [
            'moved' => $moved,
            'left' => $left,
            'firstUse' => $firstUse,
            'busy' => self::movedLine(before: $before, after: $after, prefix: $prefix),
            'which' => $which === '' ? '' : ': ' . $which,
        ];
    }

    /**
     * What a judged census says besides its count, under the arm that judged it: each first-use registration of
     * Joomla's and each row of the queue no id of the run's names (others()) as an environment line (ENV, which a run
     * reads as the site's, not the suite's), and the tables the shop wrote meanwhile as a note.
     *
     * @param array{firstUse?: list<string>, busy?: string} $judged What judge() answered; [] for a suite that judges
     *                                                      no census of its own.
     * @param string $arm The arm's tag, without brackets ('T1').
     * @param list<string> $others What others() answered.
     */
    public static function say(array $judged, string $arm, array $others = []): void
    {
        foreach ([...$judged['firstUse'] ?? [], ...$others] as $line) {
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
     * the run made (aboutRun()): the proof that a task about a record of the run's is the run's, whoever queued it.
     * When the run made no record of the kind (a shop with nothing to make it from), no task can be about one: nothing
     * is planted, a note under the arm says so, and the answer is empty. An id 0 names nothing, so a row about one
     * would prove nothing and fail the check.
     *
     * @param DatabaseInterface $db The connection the row is written on, as planted() asks.
     * @param callable(): array<string, mixed> $left The suite's check, as planted() asks.
     * @param string $kind A kind a task names a record by (ShopChanges::SUBJECTS).
     * @param string $arm The suite's arm, for the note.
     *
     * @return array<string, string> As planted().
     *
     * @throws \InvalidArgumentException When no task names a record by that kind.
     */
    public static function plantedAbout(DatabaseInterface $db, callable $left, string $kind, string $arm): array
    {
        if (!isset(ShopChanges::SUBJECTS[$kind])) {
            throw new \InvalidArgumentException('a task names a record by ' . implode(', ', array_keys(ShopChanges::SUBJECTS)) . ', not by ' . $kind);
        }

        $record = self::subjects()[$kind][0] ?? 0;

        if ($record === 0) {
            echo '  note [', $arm, '] the run made no ', $kind, ', so no task can be about one: no single about the run\'s ', $kind, ' is planted', "\n";

            return [];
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

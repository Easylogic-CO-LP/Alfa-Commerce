<?php

/**
 * The run's rows in the runner's queue, its bells and its facts, told apart from the shop's own.
 *
 * WHY THIS EXISTS. A suite that runs one of the runner's own jobs writes, in this process's copies (ProcessSeam), the
 * very rows the shop writes by itself: the job by its handler (alfa_tasks), its bell by its key (alfa_notifications),
 * its kept result and marks by their names (alfa_meta). BackgroundTables leaves those tables out of a census, since the
 * shop writes them whatever the suite does. A count of them kept beside it, whole or of the job's own rows by those
 * names, turns a clean run red whenever the shop does that work meanwhile (build 107, the demo: the owner signed in to
 * the administrator, the Dashboard owed its figures, and the queue held one row more).
 *
 * WHAT IT READS. Opened once the copies are held and sealed, it keeps how the shop's three tables stand on the census's
 * connection: each job by its id, each bell by its key, each fact by its name, with a digest. At the end left() reads
 * what is new there or not as it was. A row counts in two cases:
 *   - it names the run, by the one rule of whose change a row is (ProcessSeam::attribution()): the run's Super User who
 *     queued it, a record the run made, a number of its range, which a suite gives as a figure of its own to a row that
 *     would name nothing (a notice's count);
 *   - it is the very row the run wrote in its copies (note()): a job or a bell by its moment, to the microsecond; a
 *     fact by its value, where that tells the run's from the shop's (copied()).
 * Any other row made meanwhile is the shop's: printed as the environment, never counted and never removed. A bell or a
 * fact of the shop's that is only not as it was is the runner's daily work and is not printed.
 *
 * THE PROOF THAT IT SEES. note() reads the run's copies by the same rule, while its rows stand there, and found()
 * names the tables where it told some as the run's: a row like it would count in the shop's table. A row is judged
 * without its id, since every id a copy gives is of the run's range. A fact that holds a moment or a count alone (an
 * out of date mark) names no one: that the run wrote none in the shop is the seal's to prove and
 * ProcessSeam::untouched()'s, as is a change or a removal of a row of the shop's.
 *
 *   HeldCatalogue::engage($db);
 *   ProcessSeam::seal();
 *   $runner = RunnerRows::open(shop: $oracle, copies: $db);
 *   ...
 *   $runner->note();      // while the run's jobs, bells and facts stand in its copies; as often as they change
 *   ...
 *   $check('the run\'s rows are found where they are, in its copies of these tables', $runner->found(), ['alfa_meta', 'alfa_tasks']);
 *   $check('★ no row of the run\'s is in the shop\'s queue, its bells or its facts', $runner->left(arm: 'census'), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/BackgroundTables.php';
require_once __DIR__ . '/ProcessSeam.php';

use Joomla\Database\DatabaseInterface;

final class RunnerRows
{
    private const QUEUE = 'alfa_tasks';

    private const BELLS = 'alfa_notifications';

    private const FACTS = 'alfa_meta';

    /**
     * What names a row of each table, and what a digest of it is taken from: a job's and a bell's moment has
     * microseconds, so no two processes write the same; a job's later states leave its digest as it was.
     */
    private const TABLES = [
        self::QUEUE => ['id', ['handler', 'created_at']],
        self::BELLS => ['dedup_key', ['dedup_key', 'modified', 'message', 'text_args']],
        self::FACTS => ['name', ['name', 'value']],
    ];

    /** @var array<string, true> The tables where note() found rows of the run's, in its copies. */
    private array $found = [];

    /** @var array<string, array<string, true>> The digests of the rows the run wrote in its copies, by table. */
    private array $wrote = [];

    /**
     * @param DatabaseInterface $shop The census's connection (BackgroundTables::second()).
     * @param DatabaseInterface $copies The suite's own connection, which holds the copies.
     * @param array<string, array<int|string, string>> $opened The shop's rows as this was opened (rows()).
     * @param array<string, array<int|string, string>> $held The rows the copies were taken with, likewise.
     */
    private function __construct(
        private readonly DatabaseInterface $shop,
        private readonly DatabaseInterface $copies,
        private readonly array $opened,
        private readonly array $held,
    ) {
    }

    /**
     * Keeps how the shop's queue, bells and facts stand, and the rows the copies were taken with: one the shop wrote
     * while its copy was taken is not the run's. Called once the copies are held, before the run's first write in them.
     *
     * @param DatabaseInterface $shop The census's connection (BackgroundTables::second()).
     * @param DatabaseInterface $copies The suite's own connection, which holds the copies.
     *
     * @throws \LogicException When this process holds no copies: its own rows would be the shop's.
     */
    public static function open(DatabaseInterface $shop, DatabaseInterface $copies): self
    {
        if (ProcessSeam::base() === 0) {
            throw new \LogicException('RunnerRows::open() tells the run\'s rows from the shop\'s by the copies this process holds; it holds none');
        }

        return new self(shop: $shop, copies: $copies, opened: self::rows(db: $shop), held: self::rows(db: $copies));
    }

    /** Keeps the rows the run wrote in its copies as they stand, and the tables where they are told as its own (found()). */
    public function note(): void
    {
        $now = self::rows(db: $this->copies);

        foreach ($now as $table => $rows) {
            $this->wrote[$table] = ($this->wrote[$table] ?? []) + array_fill_keys(array_diff_assoc($rows, $this->held[$table]), true);
        }

        $this->found += array_map(static fn (array $rows): bool => true, $this->gained(db: $this->copies, before: $this->held, now: $now)['run']);
    }

    /**
     * The tables where note() found rows of the run's in its copies, sorted: where a row of the run's is seen.
     *
     * @return list<string> Without the prefix.
     */
    public function found(): array
    {
        $tables = array_keys($this->found);
        sort($tables);

        return $tables;
    }

    /**
     * The run's rows in the shop's queue, bells and facts, a line each with why it is the run's; empty when none is
     * there. Each row the shop made meanwhile is printed as the environment under the arm given (BackgroundTables::
     * say()).
     *
     * @param string $arm The arm's tag, without brackets.
     *
     * @return list<string>
     */
    public function left(string $arm): array
    {
        $gained = $this->gained(db: $this->shop, before: $this->opened, now: self::rows(db: $this->shop));
        BackgroundTables::say(judged: [], arm: $arm, others: $gained['shop']);

        return array_merge([], ...array_values($gained['run']));
    }

    /**
     * The rows of the three tables as a connection reads them: a digest of each, by what names it (TABLES).
     *
     * @param DatabaseInterface $db The connection.
     *
     * @return array<string, array<int|string, string>> By table, without the prefix.
     */
    private static function rows(DatabaseInterface $db): array
    {
        $rows = [];

        foreach (self::TABLES as $table => [$key, $columns]) {
            $rows[$table] = $db->setQuery(
                'SELECT ' . $db->quoteName($key) . ', MD5(CONCAT_WS(\' \', ' . implode(', ', array_map(static fn (string $column): string => (string) $db->quoteName($column), $columns)) . ')) AS '
                . $db->quoteName('digest') . ' FROM ' . $db->quoteName('#__' . $table) . ' ORDER BY ' . $db->quoteName($key),
            )->loadAssocList($key, 'digest') ?: [];
        }

        return $rows;
    }

    /**
     * The rows that are new in a table or not as they were, each the run's or the shop's.
     *
     * @param DatabaseInterface $db The connection: the shop's, or the one that holds the copies.
     * @param array<string, array<int|string, string>> $before The rows there before (rows()).
     * @param array<string, array<int|string, string>> $now The rows there now.
     *
     * @return array{run: array<string, list<string>>, shop: list<string>} The run's by table, a line each; the shop's
     *         new rows, a line each.
     */
    private function gained(DatabaseInterface $db, array $before, array $now): array
    {
        $gained = ['run' => [], 'shop' => []];

        foreach (self::TABLES as $table => [$key]) {
            foreach (array_diff_assoc($now[$table], $before[$table]) as $name => $digest) {
                $row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName($key) . ' = ' . $db->quote((string) $name))->loadAssoc();

                if ($row === null) {
                    continue;
                }

                $what = '#__' . $table . ' ' . match ($table) {
                    self::QUEUE => 'row ' . $name . ': ' . $row['type'] . ' ' . $row['handler'] . ', scope_key ' . ($row['scope_key'] ?? 'none') . ', created_by ' . $row['created_by'],
                    self::BELLS => 'row ' . $row['id'] . ': dedup_key ' . $name,
                    self::FACTS => $name,
                };
                unset($row['id']);
                $why = ProcessSeam::attribution($row);

                // In the copies a job or a bell is found by what names it alone: that is how one written elsewhere
                // than there is told.
                if ($why === null && ($db === $this->shop || $table === self::FACTS) && $this->copied(table: $table, name: (string) $name, digest: $digest, row: $row, now: $now)) {
                    $why = 'the row the run\'s copies held';
                }

                if ($why !== null) {
                    $gained['run'][$table][] = $what . ' (' . $why . ')';
                } elseif (!isset($before[$table][$name])) {
                    $gained['shop'][] = $what . ', made while the run ran, nothing on it names the run: not counted, not removed';
                }
            }
        }

        return $gained;
    }

    /**
     * Whether a row is the one the run wrote in its copies. A fact carries no moment of its own, so the shop may write
     * the same by the same work: one that holds a moment or a count alone is no one's by it, and the findings of a
     * check or what was told of it are the shop's where its own result, or its own bell, was written meanwhile too.
     *
     * @param string $table The table, without the prefix.
     * @param string $name What names the row.
     * @param string $digest Its digest.
     * @param array<string, mixed> $row The row.
     * @param array<string, array<int|string, string>> $now The rows read with it.
     */
    private function copied(string $table, string $name, string $digest, array $row, array $now): bool
    {
        if (!isset($this->wrote[$table][$digest])) {
            return false;
        }

        if ($table !== self::FACTS) {
            return true;
        }

        [$with, $its] = match (true) {
            preg_match('/^(.+)\.rows\./', $name, $key) === 1 => [self::FACTS, $key[1] . '.result'],
            str_starts_with($name, 'notice.') => [self::BELLS, substr($name, \strlen('notice.'))],
            default => [self::FACTS, $name],
        };
        $other = $now[$with][$its] ?? null;
        $shops = $other !== null && $other !== ($this->opened[$with][$its] ?? null) && !isset($this->wrote[$with][$other]);

        return !$shops && preg_match('/^[\d\s:.-]*$/', (string) $row['value']) !== 1;
    }
}

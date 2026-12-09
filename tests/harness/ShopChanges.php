<?php

/**
 * What changed in shop tables while a run ran, and whose change it was.
 *
 * WHY THIS EXISTS. A suite proves it left the shop as it found it by reading tables before and after. On a shop that
 * people use while the suite runs, a person's change in the admin (a product's stock edited at 15:39) moved those
 * tables too, and the suite went red for a change it did not make. Taking every change as the run's makes the result
 * depend on who else was working; taking any change as somebody else's would let the run's own leak hide.
 *
 * WHAT IT DOES. start() reads each named table on a connection of its own (the real tables, never a copy of
 * ProcessSeam's): per row its id and a checksum of the columns named, or of every column. changes() reads them again
 * and judges every row that was added, removed or changed. A change is ANOTHER PERSON'S, printed as an ENV line that
 * names the product, the user and the time and never counted as a failure, only when all of these hold:
 *
 *   - no row of it names a record of the run (a product, variant, location, order or user the run made, as
 *     FixtureIds and OwnProduct recorded them; a task names the record it is about by its subject_type and
 *     subject_id);
 *   - it carries the name of the user who made it (created_by or modified_by, or checked_out for one who opened it
 *     to edit), dated inside the run's window (created, modified, checked_out_time);
 *   - every such user is a real user, one that existed before the run, and none is a user the run acted as
 *     (actedAs(), the identity the application holds, or a user the run made);
 *   - no row of it was removed (a removed row carries no name).
 *
 * Rows of one product (by item_id, or the product's own row) are judged together: a stock row carries no name, the
 * movement beside it does. Anything else stays a failure the suite counts: a change with no user's name, a change by
 * user 0 (the command line), a change by a user the run acted as, a change on the run's own records. A run that acts
 * only as users of its own (OwnShop) therefore never has a real user's change taken for its own, and its own leak
 * never passes for a person's.
 *
 * WHO CALLS IT. A suite, once its fixtures' tables are known and before its first fixture:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ShopChanges.php';
 *   $changes = ShopChanges::start(['alfa_orders', 'alfa_order_items'], rows: true);
 *   ...
 *   $check('[X2] the run left every table it touched as it found it', $changes->failures(), []);
 *
 * rows: true compares which rows are there (added or removed), as a count would, without their content; the default
 * compares content too. A table is named 'alfa_items' or with the columns compared: 'alfa_items' => ['stock'].
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/FixtureIds.php';

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;

final class ShopChanges
{
    /** The columns that name who made a row or its change, or who opened it to edit. */
    private const AUTHORS = ['created_by', 'modified_by', 'checked_out'];

    /** The columns that date them, in the same order. */
    private const TIMES = ['created', 'modified', 'checked_out_time'];

    /** Per column that names a record, the table FixtureIds records that record under. */
    private const RECORDS = [
        'item_id' => 'alfa_items', 'id_item' => 'alfa_items', 'combination_id' => 'alfa_item_combinations',
        'location_id' => 'alfa_inventory_locations', 'order_id' => 'alfa_orders', 'id_order' => 'alfa_orders',
        'created_by' => 'users', 'modified_by' => 'users', 'id_user' => 'users', 'user_id' => 'users',
    ];

    /**
     * Per kind of record a task is about (alfa_tasks: subject_type, with the record's id in subject_id), the table
     * FixtureIds records that record under: the kinds the core names a task's subject by (TaskRequest::about()).
     * tests/setup/shop-changes-suite.php [SC9] reads the core's code and fails when it names another.
     */
    public const SUBJECTS = ['order' => 'alfa_orders'];

    /** @var array<int, true> Users the run acted as, said by the base (OwnShop, ApiCall) or by a suite. */
    private static array $actors = [];

    /** @var array<string, array<int|string, int>> Per table: id => checksum, before the run. */
    private array $before;

    /** @var array<string, list<string>|null> Per table: the columns compared, null for all. */
    private array $columns = [];

    /** @var array{failures: list<string>, environment: list<string>}|null The verdict, read once. */
    private ?array $verdict = null;

    /**
     * @param string $since The run's window opened at this UTC time ('Y-m-d H:i:s', the server's clock).
     * @param bool $rows Compare which rows are there only, not their content.
     * @param array<int, true> $known Every user id there was when the window opened.
     */
    private function __construct(private readonly string $since, private readonly bool $rows, private readonly array $known)
    {
    }

    /**
     * Read the tables as they are now, on a connection of this helper's own.
     *
     * @param array<int|string, string|list<string>> $tables 'alfa_orders', or 'alfa_items' => ['stock', 'available_quantity'].
     * @param bool $rows Compare which rows are there (added, removed) without their content.
     */
    public static function start(array $tables, bool $rows = false): self
    {
        $db = self::connection();

        try {
            [$since, $known] = self::window($db);
            $changes = new self($since, $rows, $known);

            foreach ($tables as $key => $value) {
                [$table, $columns] = \is_string($key) ? [$key, array_values((array) $value)] : [(string) $value, null];
                $changes->columns[$table] = $columns;
            }

            $changes->before = $changes->read($db);
        } finally {
            $db->disconnect();
        }

        return $changes;
    }

    /**
     * The run's window as it opens now, read on the connection given (one that reads the real tables): the server's UTC
     * time, and every user id there is, so a user made while the run ran is never taken for a person.
     *
     * @return array{0: string, 1: array<int, true>}
     */
    public static function window(DatabaseInterface $db): array
    {
        return [
            (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult(),
            array_fill_keys(array_map('intval', $db->setQuery('SELECT id FROM ' . $db->quoteName('#__users'))->loadColumn() ?: []), true),
        ];
    }

    /**
     * Say that the run acts as this user: a change that names the user is never taken for another person's.
     */
    public static function actedAs(int $userId): void
    {
        if ($userId > 0) {
            self::$actors[$userId] = true;
        }
    }

    /**
     * The changes that count against the run, one line each; every change another person made is printed here as an ENV
     * line, once, and left out.
     *
     * @return list<string>
     */
    public function failures(): array
    {
        if ($this->verdict === null) {
            $this->verdict = $this->judge();

            foreach ($this->verdict['environment'] as $line) {
                echo '  ENV   ', $line, "\n";
            }
        }

        return $this->verdict['failures'];
    }

    /**
     * The changes another person made, one line each (after failures() has judged them).
     *
     * @return list<string>
     */
    public function environment(): array
    {
        $this->failures();

        return $this->verdict['environment'] ?? [];
    }

    /**
     * Judge the tables against what they held at start().
     *
     * @return array{failures: list<string>, environment: list<string>}
     */
    private function judge(): array
    {
        $db = self::connection();

        try {
            $now = $this->read($db);
            // Per group (a product, or one row): its rows, each [table, id, kind, row or null].
            $groups = [];

            foreach ($this->columns as $table => $columns) {
                $was = $this->before[$table] ?? [];
                $is = $now[$table] ?? [];
                $added = array_keys(array_diff_key($is, $was));
                $removed = array_keys(array_diff_key($was, $is));
                $changed = $this->rows ? [] : array_keys(array_diff_assoc(array_intersect_key($is, $was), $was));
                $read = $this->load($db, $table, array_merge($added, $changed));

                foreach ([['added', $added], ['changed', $changed], ['removed', $removed]] as [$kind, $ids]) {
                    foreach ($ids as $id) {
                        $row = $read[(string) $id] ?? null;
                        $item = $table === 'alfa_items' ? (int) $id : (int) ($row['item_id'] ?? $row['id_item'] ?? 0);
                        $groups[$item > 0 ? 'product ' . $item : $table . ' row ' . $id][] = [$table, $id, $kind, $row];
                    }
                }
            }

            $verdict = ['failures' => [], 'environment' => []];

            foreach ($groups as $name => $rows) {
                $person = $this->person($rows);
                $what = implode(', ', array_map(static fn (array $r): string => $r[0] . ' ' . $r[1] . ' ' . $r[2], $rows));

                if ($person === null) {
                    $verdict['failures'][] = $name . ': ' . $what;

                    continue;
                }

                $verdict['environment'][] = $name . $this->productName($db, $name) . ' was changed by ' . self::userName($db, $person[0])
                    . ' at ' . $person[1] . ' UTC while the run ran, not by the run: ' . $what;
            }

            return $verdict;
        } finally {
            $db->disconnect();
        }
    }

    /**
     * The user and the time of a group's change when another person made it, null when the run may have.
     *
     * @param list<array{0: string, 1: int|string, 2: string, 3: array<string, mixed>|null}> $rows
     *
     * @return array{0: int, 1: string}|null
     */
    private function person(array $rows): ?array
    {
        $found = null;

        foreach ($rows as [, , $kind, $row]) {
            if ($kind === 'removed' || $row === null) {
                return null;
            }

            $author = self::authorOf(row: $row, since: $this->since, known: $this->known);

            if ($author === false) {
                return null;
            }

            $found = $author === null || ($found !== null && $found[1] >= $author[1]) ? $found : $author;
        }

        return $found;
    }

    /**
     * Who changed one row while the run ran, by the rule above: false when the row is the run's (it names a record of
     * the run, or an author the run may be: the command line, a user the run acted as or made, one made while it ran),
     * null when it names no author dated inside the window, and the user and the time of the latest one otherwise. Also
     * asked by ProcessSeam::untouched() for a real row of a table the run holds a copy of.
     *
     * @param array<string, mixed> $row The row as it is now.
     * @param string $since The run's window opened at this UTC time (window()).
     * @param array<int, true> $known Every user id there was when the window opened (window()).
     *
     * @return array{0: int, 1: string}|false|null
     */
    public static function authorOf(array $row, string $since, array $known): array|false|null
    {
        $actors = self::actors();

        // A row that names a record of the run is the run's, whoever is named on it.
        if (self::namedRecord($row) !== null) {
            return false;
        }

        $found = null;

        foreach (self::AUTHORS as $index => $column) {
            $time = (string) ($row[self::TIMES[$index]] ?? '');

            if (!\array_key_exists($column, $row) || $time === '' || $time < $since) {
                continue;
            }

            $user = (int) $row[$column];

            // The command line (0), a user the run acted as or made, or one made while the run ran.
            if ($user <= 0 || isset($actors[$user]) || !isset($known[$user])) {
                return false;
            }

            $found = $found === null || $time > $found[1] ? [$user, $time] : $found;
        }

        return $found;
    }

    /**
     * What on a row names this run, whenever it was written: a column that names a record the run made (FixtureIds,
     * OwnProduct), or a user the run acted as or made named as the row's author. The one reading of it that
     * ProcessSeam::untouched() counts a change of a real row by.
     *
     * @param array<string, mixed> $row The row as it is now.
     *
     * @return string|null The column and what it names; null when nothing on the row names the run.
     */
    public static function namesRun(array $row): ?string
    {
        $record = self::namedRecord($row);

        if ($record !== null) {
            return $record;
        }

        $actors = self::actors();

        foreach (self::AUTHORS as $column) {
            if (isset($row[$column]) && isset($actors[(int) $row[$column]])) {
                return $column . ' names user ' . (int) $row[$column] . ', a user the run acted as';
            }
        }

        return null;
    }

    /**
     * The column of a row that names a record the run made, and the record; null when none does. A task names the
     * record it is about by two columns, its kind and its id (SUBJECTS).
     *
     * @param array<string, mixed> $row The row.
     */
    private static function namedRecord(array $row): ?string
    {
        foreach (self::RECORDS as $column => $records) {
            if (isset($row[$column]) && \in_array((string) $row[$column], self::recorded($records), true)) {
                return $column . ' names ' . $records . ' ' . $row[$column] . ', a record the run made';
            }
        }

        $records = self::SUBJECTS[(string) ($row['subject_type'] ?? '')] ?? null;

        if ($records !== null && isset($row['subject_id']) && \in_array((string) $row['subject_id'], self::recorded($records), true)) {
            return 'subject_type and subject_id name ' . $records . ' ' . $row['subject_id'] . ', a record the run made';
        }

        return null;
    }

    /**
     * The users the run acts as: those said by the base or a suite (actedAs()), and the identity the application holds.
     *
     * @return array<int, true>
     */
    private static function actors(): array
    {
        $actors = self::$actors;
        $identity = Factory::$application?->getIdentity();

        if ($identity !== null && (int) $identity->id > 0) {
            $actors[(int) $identity->id] = true;
        }

        return $actors;
    }

    /**
     * Per table, per row: its id and the checksum of the columns compared.
     *
     * @return array<string, array<int|string, int>>
     */
    private function read(DatabaseInterface $db): array
    {
        $out = [];

        foreach ($this->columns as $table => $columns) {
            $name = $db->replacePrefix('#__' . $table);

            if ($db->setQuery('SHOW TABLES LIKE ' . $db->quote($name))->loadResult() === null) {
                $out[$table] = [];

                continue;
            }

            $sum = '0';

            if (!$this->rows) {
                $columns ??= array_column($db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($name))->loadAssocList() ?: [], 'Field');
                $sum = 'CRC32(JSON_ARRAY(' . implode(', ', array_map([$db, 'quoteName'], $columns)) . '))';
            }

            $out[$table] = array_map('intval', array_column(
                $db->setQuery('SELECT ' . $db->quoteName('id') . ' AS row_id, ' . $sum . ' AS row_sum FROM ' . $db->quoteName($name))->loadAssocList() ?: [],
                'row_sum',
                'row_id',
            ));
        }

        return $out;
    }

    /**
     * The rows of a table by their ids, keyed by id.
     *
     * @param list<int|string> $ids
     *
     * @return array<string, array<string, mixed>>
     */
    private function load(DatabaseInterface $db, string $table, array $ids): array
    {
        $out = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_map(static fn ($id): string => $db->quote((string) $id), $chunk));

            foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table) . ' WHERE ' . $db->quoteName('id') . ' IN (' . $in . ')')->loadAssocList() ?: [] as $row) {
                $out[(string) $row['id']] = $row;
            }
        }

        return $out;
    }

    /** ' (sku ...)' for a group that is a product, read now; '' otherwise or when it is gone. */
    private function productName(DatabaseInterface $db, string $group): string
    {
        if (!str_starts_with($group, 'product ')) {
            return '';
        }

        $sku = $db->setQuery('SELECT ' . $db->quoteName('sku') . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE id = ' . (int) substr($group, 8))->loadResult();

        return $sku === null ? '' : ' (sku ' . $sku . ')';
    }

    /** 'user 812 (name)', the name read now on the connection given. */
    public static function userName(DatabaseInterface $db, int $userId): string
    {
        $name = $db->setQuery('SELECT ' . $db->quoteName('username') . ' FROM ' . $db->quoteName('#__users') . ' WHERE id = ' . $userId)->loadResult();

        return 'user ' . $userId . ($name === null ? '' : ' (' . $name . ')');
    }

    /**
     * The ids the run recorded for a table: FixtureIds' list, and the products, variants and locations OwnProduct made.
     *
     * @return list<string>
     */
    private static function recorded(string $table): array
    {
        $ids = FixtureIds::of($table);

        if (class_exists('OwnProduct', false)) {
            $ids = array_merge($ids, array_map('strval', OwnProduct::made($table)));
        }

        return $ids;
    }

    /**
     * A connection of the helper's own, as Joomla connects the site: the real tables, whatever this process holds.
     */
    private static function connection(): DatabaseInterface
    {
        $config = Factory::getContainer()->get('config');

        return (new DatabaseFactory())->getDriver((string) $config->get('dbtype', 'mysqli'), [
            'host'     => (string) $config->get('host'),
            'user'     => (string) $config->get('user'),
            'password' => (string) $config->get('password'),
            'database' => (string) $config->get('db'),
            'prefix'   => (string) $config->get('dbprefix'),
        ]);
    }
}

<?php

/**
 * TEST ONLY: a table's rows as they were, kept in the database, and compared with the table as it is now in SQL.
 *
 * WHY THIS EXISTS. ProcessSeam::untouched() and ShopChanges judge every real row that changed while a run ran, so they
 * read each table they watch before the run and again after it. They read every row into PHP: on a shop with much
 * data (the demo of build 85) a run's memory grew with the shop's rows until PHP stopped at its limit, in 32 suites. A
 * run's memory must not depend on how many rows the shop holds.
 *
 * WHAT IT DOES. take() keeps, in a table of its own in the site's database, each row's key and a checksum of each
 * column compared (the first eight hex digits of the MD5 of the column's value), written by one statement from the
 * table read: no row passes through PHP. differences() compares that table with the table as it is now, in SQL, and
 * reads back only the rows that differ: each row gone, each row changed (with the columns that changed and the row as
 * it is now) and, when asked, each row added. Its tables are named PREFIX, eight hex digits of the process's own, an
 * underscore and a number: never with the site's prefix, so no census of the site's tables counts them. The process
 * that made them drops them when it ends, after every other shutdown function; one left by a process that was killed
 * is dropped by the next process that takes one, once it is older than KEPT.
 *
 *   $sums = RowSums::take(db: $real, from: '#__alfa_items', keys: ['id'], columns: ['stock', 'available_quantity']);
 *   ...
 *   foreach ($sums->differences(db: $real, table: '#__alfa_items', added: true) as $difference) { ... }
 *
 * tests/setup/row-sums-suite.php proves what it finds and that the memory a comparison takes does not grow with the
 * table's rows.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/DefaultSeal.php';
require_once __DIR__ . '/ProcessEnd.php';

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;

final class RowSums
{
    /** What the name of every table of kept rows begins with. */
    public const PREFIX = 'zrowsums';

    /** Seconds after which a table of kept rows is a killed process's: well past the longest a suite may run. */
    public const KEPT = 7200;

    /** The hex digits each column's checksum keeps. */
    private const DIGITS = 8;

    /** @var string|null This process's beginning of its tables' names, once it took one. */
    private static ?string $mine = null;

    /** @var int The tables this process has taken. */
    private static int $taken = 0;

    /**
     * @param string       $name    The table the rows are kept in.
     * @param list<string> $keys    The key columns.
     * @param list<string> $columns The columns compared, in the order of the checksums.
     */
    private function __construct(public readonly string $name, public readonly array $keys, public readonly array $columns)
    {
    }

    /**
     * Keep a table's rows as they are now: each row's key and a checksum of each column compared, in a table of this
     * process's own, by one statement.
     *
     * @param DatabaseInterface $db      A connection that reads the table, outside a transaction.
     * @param string            $from    The table, '#__' first or its full name.
     * @param list<string>      $keys    Its key columns: its primary key.
     * @param list<string>      $columns The columns compared; none compares which rows are there only.
     *
     * @throws \RuntimeException When the table has none of the key columns.
     */
    public static function take(DatabaseInterface $db, string $from, array $keys, array $columns): self
    {
        $definitions = [];

        foreach ($db->setQuery('SHOW FULL COLUMNS FROM ' . $db->quoteName($from))->loadAssocList() ?: [] as $column) {
            if (\in_array((string) $column['Field'], $keys, true)) {
                $definitions[(string) $column['Field']] = $db->quoteName((string) $column['Field']) . ' ' . $column['Type']
                    . ($column['Collation'] !== null ? ' COLLATE ' . $column['Collation'] : '') . ' NULL';
            }
        }

        if (\count($definitions) !== \count($keys)) {
            throw new \RuntimeException('RowSums: ' . $from . ' has not the key columns ' . implode(', ', $keys));
        }

        $name = self::mine($db) . ++self::$taken;
        $width = max(1, self::DIGITS * \count($columns));
        $db->setQuery(
            'CREATE TABLE ' . $db->quoteName($name) . ' (' . implode(', ', array_map(static fn (string $key): string => $definitions[$key], $keys))
            . ', ' . $db->quoteName('rowsums_key') . ' BINARY(16) NOT NULL, ' . $db->quoteName('rowsums_sums') . ' VARBINARY(' . $width . ') NOT NULL'
            . ', KEY ' . $db->quoteName('rowsums_key') . ' (' . $db->quoteName('rowsums_key') . ')) ENGINE=InnoDB',
        )->execute();
        $sums = new self($name, $keys, $columns);
        // Read as a consistent read, locking no row of the table read: READ COMMITTED for the next statement alone
        // (SET TRANSACTION, outside a transaction), so InnoDB reads the rows of an INSERT ... SELECT without its shared
        // locks. The default seal reads it so (DefaultSeal::statement()).
        $db->setQuery('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')->execute();
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName($name) . ' (' . implode(', ', $db->quoteName([...$keys, 'rowsums_key', 'rowsums_sums'])) . ')'
            . ' SELECT ' . implode(', ', array_map(static fn (string $key): string => 'r.' . $db->quoteName($key), $keys))
            . ', ' . $sums->keyOf($db, 'r') . ', ' . $sums->sumsOf($db, 'r') . ' FROM ' . $db->quoteName($from) . ' AS r',
        )->execute();

        return $sums;
    }

    /**
     * The rows of the table that differ from the rows kept: gone, changed and, when asked, added. Read in SQL: only the
     * rows that differ reach PHP.
     *
     * @param DatabaseInterface $db    A connection that reads the table and the rows kept.
     * @param string            $table The table, '#__' first or its full name.
     * @param bool              $added Whether rows added since are read too.
     *
     * @return list<array{kind: string, key: string, row: array<string, mixed>|null, columns: list<string>}> kind is
     *         gone, changed or added; key the key's values joined by '/'; row the row as it is now (null when gone);
     *         columns the columns compared that changed (a changed row's).
     */
    public function differences(DatabaseInterface $db, string $table, bool $added = false): array
    {
        $kept = $db->quoteName($this->name);
        $real = $db->quoteName($table);
        $same = implode(' AND ', array_map(static fn (string $key): string => 'r.' . $db->quoteName($key) . ' <=> s.' . $db->quoteName($key), $this->keys));
        $keys = $this->keys;
        $order = static fn (string $alias): string => ' ORDER BY ' . implode(', ', array_map(static fn (string $key): string => $alias . '.' . $db->quoteName($key), $keys));
        $out = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', array_map(static fn (string $key): string => 's.' . $db->quoteName($key), $this->keys))
            . ' FROM ' . $kept . ' AS s WHERE NOT EXISTS (SELECT 1 FROM ' . $real . ' AS r WHERE ' . $same . ')' . $order('s'),
        )->loadAssocList() ?: [] as $row) {
            $out[] = ['kind' => 'gone', 'key' => $this->key($row), 'row' => null, 'columns' => []];
        }

        if ($this->columns !== []) {
            foreach ($db->setQuery(
                'SELECT r.*, s.' . $db->quoteName('rowsums_sums') . ' AS ' . $db->quoteName('rowsums_was') . ', ' . $this->sumsOf($db, 'r') . ' AS ' . $db->quoteName('rowsums_now')
                . ' FROM ' . $kept . ' AS s INNER JOIN ' . $real . ' AS r ON ' . $same . ' WHERE ' . $this->sumsOf($db, 'r') . ' <> s.' . $db->quoteName('rowsums_sums') . $order('r'),
            )->loadAssocList() ?: [] as $row) {
                $was = (string) $row['rowsums_was'];
                $now = (string) $row['rowsums_now'];
                unset($row['rowsums_was'], $row['rowsums_now']);
                $changed = [];

                foreach ($this->columns as $index => $column) {
                    if (substr($was, $index * self::DIGITS, self::DIGITS) !== substr($now, $index * self::DIGITS, self::DIGITS)) {
                        $changed[] = $column;
                    }
                }

                $out[] = ['kind' => 'changed', 'key' => $this->key($row), 'row' => $row, 'columns' => $changed];
            }
        }

        if ($added) {
            foreach ($db->setQuery(
                'SELECT r.* FROM ' . $real . ' AS r WHERE NOT EXISTS (SELECT 1 FROM ' . $kept . ' AS s WHERE s.' . $db->quoteName('rowsums_key') . ' = ' . $this->keyOf($db, 'r') . ')' . $order('r'),
            )->loadAssocList() ?: [] as $row) {
                $out[] = ['kind' => 'added', 'key' => $this->key($row), 'row' => $row, 'columns' => []];
            }
        }

        return $out;
    }

    /** A row's key as untouched() and ShopChanges name it: its values joined by '/'. */
    private function key(array $row): string
    {
        return implode('/', array_map(static fn (string $key): string => (string) $row[$key], $this->keys));
    }

    /** The SQL of a row's key as kept, the 16 bytes of its MD5. */
    private function keyOf(DatabaseInterface $db, string $alias): string
    {
        return 'UNHEX(MD5(JSON_ARRAY(' . implode(', ', array_map(static fn (string $key): string => $alias . '.' . $db->quoteName($key), $this->keys)) . ')))';
    }

    /** The SQL of a row's checksums: DIGITS hex digits a column compared, in their order; '' when none is. */
    private function sumsOf(DatabaseInterface $db, string $alias): string
    {
        if ($this->columns === []) {
            return "''";
        }

        return 'CONCAT(' . implode(', ', array_map(
            static fn (string $column): string => 'LEFT(MD5(JSON_ARRAY(' . $alias . '.' . $db->quoteName($column) . ')), ' . self::DIGITS . ')',
            $this->columns,
        )) . ')';
    }

    /**
     * This process's beginning of its tables' names, the first time: the tables of a killed process dropped, and this
     * process's own queued to be dropped when it ends.
     */
    private static function mine(DatabaseInterface $db): string
    {
        if (self::$mine !== null) {
            return self::$mine;
        }

        foreach ($db->setQuery(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ' . $db->quote(self::PREFIX . '%')
            . ' AND CREATE_TIME < NOW() - INTERVAL ' . self::KEPT . ' SECOND',
        )->loadColumn() ?: [] as $table) {
            $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName((string) $table))->execute();
        }

        self::$mine = self::PREFIX . bin2hex(random_bytes(4)) . '_';
        $mine = self::$mine;

        // Dropped at the end of the process that made them, after every other end and however it ends but by SIGKILL
        // (harness ProcessEnd); what SIGKILL leaves, the next process sweeps once it is older than KEPT.
        ProcessEnd::last(what: 'the tables of kept rows ' . $mine . '*', work: static fn () => self::dropAll(prefix: $mine));

        return $mine;
    }

    /**
     * Drop every table of kept rows whose name begins with the prefix given, on a connection of its own.
     *
     * @param string $prefix A process's beginning of its tables' names.
     */
    public static function dropAll(string $prefix): void
    {
        $config = Factory::getContainer()->get('config');
        // Watched as every connection of the process's own (DefaultSeal::watched()).
        $db = DefaultSeal::watched((new DatabaseFactory())->getDriver((string) $config->get('dbtype', 'mysqli'), [
            'host' => (string) $config->get('host'), 'user' => (string) $config->get('user'), 'password' => (string) $config->get('password'),
            'database' => (string) $config->get('db'), 'prefix' => (string) $config->get('dbprefix'),
        ]));

        try {
            foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $prefix) . '%'))->loadColumn() ?: [] as $table) {
                $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName((string) $table))->execute();
            }
        } finally {
            $db->disconnect();
        }
    }
}

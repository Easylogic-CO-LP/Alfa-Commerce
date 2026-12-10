<?php

/**
 * Where a kit of the run's own writes its rows: a run's own tables, or this process's copies.
 *
 * WHY THIS EXISTS. On a run of its own tables (harness IsolatedRun) the run's tables are already the process's own:
 * the run's guard keeps the shop's out and the run's drop takes them all. A kit that held the seam's copies there made
 * temporary tables under the run's own names (build 88): they hid the run's rows from its workers, and the run's drop
 * took the copy in place of the table, so the run's tables stayed behind it. The seam (harness ProcessSeam) is for a
 * process on no run. Every kit asks here, one rule for all: OwnShop, OwnStatuses, OwnMethods, OwnCatalogue,
 * OwnCurrencies, OwnTaxes, HeldRules, HeldPlaces, InventoryFixtures, OwnProduct, and the run suites that hold tables of
 * their own.
 *
 * WHAT IT DOES. onRun() says whether this process is on a run of its own tables. hold() makes this process's copies of
 * the tables off a run (ProcessSeam::engage()) and nothing on a run. A write goes where the table is: to the seam when
 * it holds a copy of the table (ProcessSeam::insert(), link(), update(), delete(), group(), which number a row from the run's
 * range and hand it down to the processes that adopt the seam), else, on a run, to the run's own table, as it is. Off a
 * run, a table the seam does not hold is never written: that would be the shop's own table, and the write is refused
 * before any statement.
 *
 * WHO CALLS IT. A kit, or a run suite for tables of its own:
 *
 *   require_once __DIR__ . '/OwnRows.php';
 *   OwnRows::hold($db, 'alfa_orders_statuses', ...);
 *   $id = OwnRows::insert($db, 'alfa_orders_statuses', ['state' => 1, ...]);
 *   OwnRows::link($db, 'alfa_orders_statuses_en_gb', ['id_orderstatus' => $id, 'name' => '...']);
 *   OwnRows::update($db, 'alfa_orders_statuses', ['state' => 0], []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ProcessSeam.php';

use Joomla\Database\DatabaseInterface;

final class OwnRows
{
    /**
     * Whether this process is on a run of its own tables (harness IsolatedRun, on a site): the run's tables are the
     * process's own, and the run's drop takes them whole.
     *
     * @return bool True on a run.
     *
     * @since  2.3.0
     */
    public static function onRun(): bool
    {
        return class_exists('IsolatedRun', false) && IsolatedRun::site() !== null;
    }

    /**
     * Hold the tables in this process's copies off a run; on a run nothing, the run's tables being the process's own.
     *
     * @param DatabaseInterface $db     The process's driver, outside a transaction.
     * @param string            ...$tables The tables, without the prefix.
     *
     * @return void
     *
     * @since  2.3.0
     */
    public static function hold(DatabaseInterface $db, string ...$tables): void
    {
        if (!self::onRun()) {
            ProcessSeam::engage($db, ...$tables);
        }
    }

    /**
     * A row the table numbers itself: in the seam's copy when it holds one, else in the run's own table.
     *
     * @param DatabaseInterface              $db    The process's driver.
     * @param string                         $table The table, without the prefix.
     * @param array<string, int|string|null> $row   Its columns, its id not among them.
     *
     * @return int The row's id.
     *
     * @throws \LogicException When the process is on no run and the seam holds no copy of the table.
     *
     * @since  2.3.0
     */
    public static function insert(DatabaseInterface $db, string $table, array $row): int
    {
        if (ProcessSeam::holds($table)) {
            return ProcessSeam::insert($table, $row);
        }

        self::onRunOnly($table);
        self::insertRow($db, $table, $row);
        $id = (int) $db->insertid();

        if ($id <= 0) {
            throw new \RuntimeException('the row written to the run\'s ' . $table . ' was given no id');
        }

        return $id;
    }

    /**
     * A row that names another and takes no id of its own (a name, a scope): in the seam's copy when it holds one, else
     * in the run's own table.
     *
     * @param DatabaseInterface              $db    The process's driver.
     * @param string                         $table The table, without the prefix.
     * @param array<string, int|string|null> $row   Its columns.
     *
     * @return void
     *
     * @throws \LogicException When the process is on no run and the seam holds no copy of the table.
     *
     * @since  2.3.0
     */
    public static function link(DatabaseInterface $db, string $table, array $row): void
    {
        if (ProcessSeam::holds($table)) {
            ProcessSeam::link($table, $row);

            return;
        }

        self::onRunOnly($table);
        self::insertRow($db, $table, $row);
    }

    /**
     * Columns set on the rows that match (every row when $where is empty): in the seam's copy when it holds one, else
     * in the run's own table.
     *
     * @param DatabaseInterface                          $db    The process's driver.
     * @param string                                     $table The table, without the prefix.
     * @param array<string, int|string|null>             $set   The columns and their values.
     * @param array<string, int|string|list<int|string>> $where Column => value, or column => list of values, all of
     *                                                          them to match.
     *
     * @return int The rows changed.
     *
     * @throws \LogicException When the process is on no run and the seam holds no copy of the table.
     *
     * @since  2.3.0
     */
    public static function update(DatabaseInterface $db, string $table, array $set, array $where): int
    {
        if (ProcessSeam::holds($table)) {
            return ProcessSeam::update($table, $set, $where);
        }

        self::onRunOnly($table);
        $assigned = implode(', ', array_map(
            static fn (string $column, int|string|null $value): string => $db->quoteName($column) . ' = ' . self::value($db, $value),
            array_keys($set),
            $set,
        ));
        $db->setQuery('UPDATE ' . $db->quoteName('#__' . $table) . ' SET ' . $assigned . self::matching($db, $where))->execute();

        return $db->getAffectedRows();
    }

    /**
     * The rows that match removed: in the seam's copy when it holds one, else in the run's own table. A removal names
     * the rows it removes.
     *
     * @param DatabaseInterface                          $db    The process's driver.
     * @param string                                     $table The table, without the prefix.
     * @param array<string, int|string|list<int|string>> $where Column => value, or column => list of values, all of
     *                                                          them to match; never empty.
     *
     * @return int The rows removed.
     *
     * @throws \InvalidArgumentException When the removal names no row.
     * @throws \LogicException           When the process is on no run and the seam holds no copy of the table.
     *
     * @since  2.3.0
     */
    public static function delete(DatabaseInterface $db, string $table, array $where): int
    {
        if ($where === []) {
            throw new \InvalidArgumentException('a removal names the rows it removes');
        }

        if (ProcessSeam::holds($table)) {
            return ProcessSeam::delete($table, $where);
        }

        self::onRunOnly($table);
        $db->setQuery('DELETE FROM ' . $db->quoteName('#__' . $table) . self::matching($db, $where))->execute();

        return $db->getAffectedRows();
    }

    /**
     * A group of users: in the seam's copy of the tree when it holds the groups (ProcessSeam::group(), the tree
     * rebuilt there), else in the run's own group table, a child of the parent numbered after the last rgt of the tree,
     * the tree not rebuilt (no other group's lft or rgt moves).
     *
     * @param DatabaseInterface $db     The process's driver.
     * @param string            $title  Its title.
     * @param int               $parent The group it sits in.
     *
     * @return int The group's id.
     *
     * @throws \LogicException When the process is on no run and the seam holds no copy of the groups.
     *
     * @since  2.3.0
     */
    public static function group(DatabaseInterface $db, string $title, int $parent): int
    {
        if (ProcessSeam::holds('usergroups')) {
            return ProcessSeam::group($title, $parent);
        }

        self::onRunOnly('usergroups');
        $last = (int) $db->setQuery('SELECT MAX(' . $db->quoteName('rgt') . ') FROM ' . $db->quoteName('#__usergroups'))->loadResult();

        return self::insert($db, 'usergroups', ['parent_id' => $parent, 'lft' => $last + 1, 'rgt' => $last + 2, 'title' => $title]);
    }

    /**
     * Refuse, before any statement, a write to a table the seam holds no copy of in a process on no run: it would be
     * the shop's own table.
     *
     * @param string $table The table, without the prefix.
     *
     * @throws \LogicException When the process is on no run.
     */
    private static function onRunOnly(string $table): void
    {
        if (!self::onRun()) {
            throw new \LogicException('OwnRows: ' . $table . ' is held in no copy of this process\'s and the process is on no run: hold() it first, the shop\'s own table is never written');
        }
    }

    /**
     * The WHERE of the rows that match: every column equal to its value, or in its list; '' for every row.
     *
     * @param DatabaseInterface                          $db    The process's driver.
     * @param array<string, int|string|list<int|string>> $where Column => value, or column => list of values.
     *
     * @throws \InvalidArgumentException When a list is empty: it addresses no row.
     */
    private static function matching(DatabaseInterface $db, array $where): string
    {
        if ($where === []) {
            return '';
        }

        return ' WHERE ' . implode(' AND ', array_map(
            static function (string $column, int|string|array $value) use ($db): string {
                if (!\is_array($value)) {
                    return $db->quoteName($column) . ' = ' . self::value($db, $value);
                }

                if ($value === []) {
                    throw new \InvalidArgumentException('an empty list addresses no row: ' . $column);
                }

                return $db->quoteName($column) . ' IN (' . implode(', ', array_map(static fn (int|string $one): string => self::value($db, $one), $value)) . ')';
            },
            array_keys($where),
            $where,
        ));
    }

    /**
     * Insert one row as it is, a null as NULL.
     *
     * @param DatabaseInterface              $db    The process's driver.
     * @param string                         $table The table, without the prefix.
     * @param array<string, int|string|null> $row   Its columns.
     */
    private static function insertRow(DatabaseInterface $db, string $table, array $row): void
    {
        if ($row === []) {
            throw new \InvalidArgumentException('a row names its columns');
        }

        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__' . $table) . ' (' . implode(', ', $db->quoteName(array_keys($row))) . ')'
            . ' VALUES (' . implode(', ', array_map(static fn (int|string|null $value): string => self::value($db, $value), $row)) . ')',
        )->execute();
    }

    /**
     * A value as SQL: NULL, a number as it is, a string quoted.
     *
     * @param DatabaseInterface $db    The process's driver.
     * @param int|string|null   $value The value.
     */
    private static function value(DatabaseInterface $db, int|string|null $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            \is_int($value) => (string) $value,
            default => $db->quote($value),
        };
    }
}

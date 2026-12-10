<?php

/**
 * Where a kit of the run's own writes its rows: a run's own tables, or this process's copies.
 *
 * WHY THIS EXISTS. On a run of its own tables (harness IsolatedRun) the run's tables are already the process's own:
 * the run's guard keeps the shop's out and the run's drop takes them all. A kit that held the seam's copies there made
 * temporary tables under the run's own names (build 88): they hid the run's rows from its workers, and the run's drop
 * took the copy in place of the table, so the run's tables stayed behind it. The seam (harness ProcessSeam) is for a
 * process on no run. The kits that make rows of the run's own (OwnStatuses, OwnMethods) ask here, one rule for both.
 *
 * WHAT IT DOES. hold() makes this process's copies of the tables off a run (ProcessSeam::engage()) and nothing on a
 * run. A write goes where the table is: to the seam when it holds a copy of the table (ProcessSeam::insert(), link(),
 * update(), which number a row from the run's range and hand it down to the processes that adopt the seam), else, on
 * a run, to the run's own table, as it is. Off a run, a table the seam does not hold is never written: that would be
 * the shop's own table, and the write is refused before any statement.
 *
 * WHO CALLS IT. A kit, never a suite:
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
require_once __DIR__ . '/OwnShop.php';

use Joomla\Database\DatabaseInterface;

final class OwnRows
{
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
        if (!OwnShop::onRun()) {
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
     * @param DatabaseInterface              $db    The process's driver.
     * @param string                         $table The table, without the prefix.
     * @param array<string, int|string|null> $set   The columns and their values.
     * @param array<string, int|string>      $where Column => value, all of them to match.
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
        $pairs = static fn (array $columns, string $glue): string => implode($glue, array_map(
            static fn (string $column, int|string|null $value): string => $db->quoteName($column) . ' = ' . self::value($db, $value),
            array_keys($columns),
            $columns,
        ));
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__' . $table) . ' SET ' . $pairs($set, ', ') . ($where === [] ? '' : ' WHERE ' . $pairs($where, ' AND ')),
        )->execute();

        return $db->getAffectedRows();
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
        if (!OwnShop::onRun()) {
            throw new \LogicException('OwnRows: ' . $table . ' is held in no copy of this process\'s and the process is on no run: hold() it first, the shop\'s own table is never written');
        }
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

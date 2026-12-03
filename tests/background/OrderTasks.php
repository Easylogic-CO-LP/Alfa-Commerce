<?php

/**
 * TEST ONLY: the tasks of a suite's own orders. Every change of an order writes the work it owes after its commit (an
 * e-mail, the stock drain, a refund's flip, the documents, the downloads, a plugin's event); each task stays in the
 * queue as history once it has run, and one of an order the run deletes is still the run's. A suite removes them all
 * with its orders, whatever their state (remove()), and its census expects none left (left()), so a task the teardown
 * missed fails the run instead of staying in the shop's Background list.
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
 *   OrderTasks::remove(db: $db, orderIds: $orders);           // in the teardown, with the orders
 *   $check('[census] no task of the run\'s orders is left', OrderTasks::left(db: $db, orderIds: $orders), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class OrderTasks
{
    /**
     * Remove every task of the orders, in any state.
     *
     * @param DatabaseInterface $db The connection.
     * @param list<int> $orderIds The run's orders.
     *
     * @return int How many were removed.
     */
    public static function remove(DatabaseInterface $db, array $orderIds): int
    {
        $list = self::list(orderIds: $orderIds);

        if ($list === '') {
            return 0;
        }

        $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_tasks') . " WHERE subject_type = 'order' AND subject_id IN (" . $list . ')')->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * The tasks of the orders still in the queue, one line each: "#id handler state, order #n".
     *
     * @param DatabaseInterface $db The connection.
     * @param list<int> $orderIds The run's orders.
     *
     * @return list<string> Empty when none is left.
     */
    public static function left(DatabaseInterface $db, array $orderIds): array
    {
        $list = self::list(orderIds: $orderIds);

        if ($list === '') {
            return [];
        }

        $rows = $db->setQuery(
            'SELECT id, handler, state, subject_id FROM ' . $db->quoteName('#__alfa_tasks') . " WHERE subject_type = 'order' AND subject_id IN (" . $list . ') ORDER BY id',
        )->loadAssocList() ?: [];

        return array_map(
            static fn (array $row): string => '#' . $row['id'] . ' ' . $row['handler'] . ' ' . $row['state'] . ', order #' . $row['subject_id'],
            $rows,
        );
    }

    /**
     * The orders as an SQL list of ids; '' for none.
     *
     * @param list<int> $orderIds The orders.
     */
    private static function list(array $orderIds): string
    {
        return implode(',', array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0))));
    }
}

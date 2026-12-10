<?php

/**
 * TEST ONLY: the tasks of a suite's own orders. Every change of an order writes the work it owes after its commit (an
 * e-mail, the stock drain, a refund's flip, the documents, the downloads, a plugin's event); each task stays in the
 * queue as history once it has run, and one of an order the run deletes is still the run's. A suite removes them all
 * with its orders, whatever their state (remove()), and its census expects none left (left()), so a task the teardown
 * missed fails the run instead of staying in the shop's Background list.
 *
 * On a run of its own tables (harness IsolatedRun) the queue is the run's and keeps every task as history, dropped with
 * the run: what proves the run's work finished is that no task of its orders is left unfinished, pending, running or
 * failed, by its state, read from the run's queue (unfinished()).
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
 *   OrderTasks::remove(db: $db, orderIds: $orders);           // in the teardown, with the orders
 *   $check('[census] no task of the run\'s orders is left', OrderTasks::left(db: $db, orderIds: $orders), []);
 *   // on a run:
 *   $check('[census] no task of the run\'s orders is left unfinished',
 *       OrderTasks::unfinished(db: $db, orderIds: $orders), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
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

        return self::lines(db: $db, list: $list, states: []);
    }

    /**
     * The tasks of the orders whose work did not finish, one line each as left() says them, with the task's last error
     * after a colon where it has one: pending, running or failed, by their state. On a run the queue keeps every task
     * as history (the header), so a task that ran is none of them.
     *
     * @param DatabaseInterface $db The connection.
     * @param list<int> $orderIds The run's orders.
     *
     * @return list<string> Empty when every task of the orders finished.
     */
    public static function unfinished(DatabaseInterface $db, array $orderIds): array
    {
        $list = self::list(orderIds: $orderIds);

        if ($list === '') {
            return [];
        }

        return self::lines(db: $db, list: $list, states: [Tasks::STATE_PENDING, Tasks::STATE_RUNNING, Tasks::STATE_FAILED], errors: true);
    }

    /**
     * The orders' tasks, in the states given (every state when none), one line each: "#id handler state, order #n",
     * and ": " with the task's last error (its first 200 characters) when asked and it has one.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $list The orders, as list() makes them, not empty.
     * @param list<string> $states The states asked; none for every one.
     * @param bool $errors Whether a line says the task's last error.
     *
     * @return list<string>
     */
    private static function lines(DatabaseInterface $db, string $list, array $states, bool $errors = false): array
    {
        $inStates = $states === [] ? '' : ' AND state IN (' . implode(', ', array_map(static fn (string $state): string => $db->quote($state), $states)) . ')';
        $rows = $db->setQuery(
            'SELECT id, handler, state, subject_id' . ($errors ? ', last_error' : '') . ' FROM ' . $db->quoteName('#__alfa_tasks')
            . " WHERE subject_type = 'order' AND subject_id IN (" . $list . ')' . $inStates . ' ORDER BY id',
        )->loadAssocList() ?: [];

        return array_values(array_map(
            static fn (array $row): string => '#' . $row['id'] . ' ' . $row['handler'] . ' ' . $row['state'] . ', order #' . $row['subject_id']
                . (trim((string) ($row['last_error'] ?? '')) !== '' ? ': ' . mb_substr(trim((string) $row['last_error']), 0, 200) : ''),
            $rows,
        ));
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

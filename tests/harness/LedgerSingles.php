<?php

/**
 * The ledgers' own singles run inside a suite's rolled-back transaction, where their batch would run them once that
 * transaction committed.
 *
 * WHY THIS EXISTS. What a ledger write owes afterwards is a single written in the write's own transaction and run only
 * after the outermost commit and the release of Alfa's named locks: a linked refund's settle flipping its covered
 * payment to refunded (payment.refund_flip), a payment's status moving the order by its method's status map
 * (payment.automation), a shipment's status moving the order (shipment.automation). A suite that rolls its arm back
 * never commits, so the flip or the order move would never run before its checks.
 *
 * WHAT IT DOES. Each pending single of these handlers about the orders given, as this connection reads them (its own
 * uncommitted rows included), is run in id order by its own handler, guards included, and marked done; a single a run
 * writes (the flip's automation) is run in the same call. Every other single (an e-mail, a stock move) stays pending.
 * Nothing is committed: the arm's rollback takes it all back.
 *
 * WHO CALLS IT. An arm inside its rolled-back transaction, right after the write whose consequences it reads:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LedgerSingles.php';
 *   LedgerSingles::run($db, $orderId);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Task\TaskRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\Database\DatabaseDriver;

final class LedgerSingles
{
    /** The handlers run here. */
    public const HANDLERS = ['payment.refund_flip', 'payment.automation', 'shipment.automation'];

    /**
     * Run the pending ledger singles of some orders, in id order, until none is left.
     *
     * @param DatabaseDriver $db The connection, with the arm's transaction open.
     * @param int ...$orderIds The orders.
     *
     * @return int How many ran.
     */
    public static function run(DatabaseDriver $db, int ...$orderIds): int
    {
        $orders = implode(',', array_map('intval', $orderIds ?: [0]));
        $handlers = implode(',', array_map([$db, 'quote'], self::HANDLERS));
        $ran = 0;

        for ($guard = 0; $guard < 20; $guard++) {
            $rows = $db->setQuery(
                'SELECT * FROM ' . $db->quoteName('#__alfa_tasks') . " WHERE type = 'single' AND state = 'pending' AND subject_type = 'order'"
                . " AND subject_id IN ({$orders}) AND handler IN ({$handlers}) ORDER BY id",
            )->loadAssocList() ?: [];

            if ($rows === []) {
                return $ran;
            }

            foreach ($rows as $row) {
                $handler = Tasks::handler(name: (string) $row['handler']);

                if ($handler === null) {
                    throw new RuntimeException('LedgerSingles: no task handler is named ' . $row['handler'] . '.');
                }

                $handler->run(new TaskRun(db: $db, row: $row, lease: '', trigger: 'request', userId: 0, history: []));
                $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_tasks') . " SET state = 'done', claims = claims + 1, finished_at = UTC_TIMESTAMP(3) WHERE id = " . (int) $row['id'])->execute();
                $ran++;
            }
        }

        throw new RuntimeException('LedgerSingles: the ledger singles of orders ' . $orders . ' kept writing more.');
    }
}

<?php

/**
 * The notifications about a suite's own disposable orders, found by the order each one links to.
 *
 * Every notice the shop raises about an order links to that order's screen with one exact URL
 * (index.php?option=com_alfa&task=order.edit&id=<id>): the payment ledger's refund reversal,
 * chargeback and chargeback reversal, the new-order bell, the document auto-issue notice. A suite
 * that holds the seam raises them in its own copy of the bells (ProcessSeam), which goes with it;
 * left() counts, on the connection it is given, those that link to the suite's orders, so a suite
 * proves on a connection of the census's own that none of them reached the shop's.
 *
 * Exact URLs only, never a pattern: a notice about any other order is never counted.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

final class OrderNotifications
{
    /** The link every notice about an order carries, before the order id. */
    public const LINK = 'index.php?option=com_alfa&task=order.edit&id=';

    /**
     * How many notifications still link to these orders.
     *
     * @param DatabaseInterface $db       The connection.
     * @param array<int, int>   $orderIds The suite's own orders.
     *
     * @return int The rows left.
     */
    public static function left(DatabaseInterface $db, array $orderIds): int
    {
        $links = self::links(db: $db, orderIds: $orderIds);

        if ($links === '') {
            return 0;
        }

        return (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_notifications') . ' WHERE ' . $db->quoteName('url') . ' IN (' . $links . ')',
        )->loadResult();
    }

    /** The quoted exact links of the positive order ids, comma separated; '' for none. */
    private static function links(DatabaseInterface $db, array $orderIds): string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0)));

        return implode(',', array_map(static fn (int $id): string => $db->quote(self::LINK . $id), $ids));
    }
}

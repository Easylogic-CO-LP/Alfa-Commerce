<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * An order is deleted from the trash only: one rule, in one place.
 *
 * The orders list offers its delete in the trash alone, but an order can be restored by somebody else between the tick
 * and the delete, and is then a live order again. Asked by the one delete of orders (OrderModel::delete(): the list, the
 * REST API) before any plugin is asked and again under the orders' lock, and by the list's delete popup before it opens
 * ({@see OrderDeleteCheck}).
 * Read only.
 *
 * @since  3.0.0
 */
final class OrderTrash
{
    /**
     * Which of these orders are there and not in the trash.
     *
     * @param list<int> $orderIds The orders.
     * @param bool $locked The caller's transaction holds the orders' lock: what is committed by now is read, whenever
     *                     that transaction began.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    public static function outside(array $orderIds, bool $locked = false): array
    {
        $orderIds = array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0);

        if ($orderIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        return array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_orders')
            . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $orderIds) . ')'
            . ' AND ' . $db->quoteName('state') . ' <> ' . AlfaComponent::CONDITION_TRASHED
            . ' ORDER BY ' . $db->quoteName('id')
            . ($locked ? ' LOCK IN SHARE MODE' : ''),
        )->loadColumn() ?: []);
    }

    /**
     * What is said of orders that are not in the trash: the first few by number, then how many more.
     *
     * @param non-empty-list<int> $orderIds The orders.
     *
     * @since  3.0.0
     */
    public static function sentence(array $orderIds): string
    {
        return Text::plural(
            'COM_ALFA_ORDERS_NOT_IN_TRASH',
            \count($orderIds),
            StaffWords::few(array_map(static fn (int $id): string => '#' . $id, $orderIds)),
        );
    }

    /**
     * Why these orders may not be deleted, or null when each is in the trash. A selection is refused whole, so that
     * what is deleted is never less than what was asked without a word.
     *
     * @param list<int> $orderIds The orders to delete.
     * @param int $selected How many orders were chosen: the sentence for several says that none was deleted.
     * @param bool $locked As {@see self::outside()} takes it.
     *
     * @since  3.0.0
     */
    public static function refusal(array $orderIds, int $selected = 1, bool $locked = false): ?DeleteRefusedException
    {
        $outside = self::outside(orderIds: $orderIds, locked: $locked);

        if ($outside === []) {
            return null;
        }

        $sentence = self::sentence(orderIds: $outside);

        return new DeleteRefusedException($selected > 1 ? Text::sprintf('COM_ALFA_ORDER_ERROR_DELETE_NOT_IN_TRASH_SELECTION', $sentence) : $sentence);
    }
}

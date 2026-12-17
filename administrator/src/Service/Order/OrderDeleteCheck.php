<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

/**
 * WHAT THE DELETE OF THE TICKED ORDERS WOULD DO, said before it is done: the popup of the orders list's Delete
 * Permanently.
 *
 *   deleted    the orders that can be deleted, each with its number, date, customer, total and status
 *   kept       the orders that cannot, each with the records that keep it ({@see OrderEvidence::records()}) or, when it
 *              names no currency, that ({@see OrderCurrency::refusal()}) or, when somebody restored it meanwhile, that
 *              it is no longer in the trash ({@see OrderTrash})
 *
 * The rules are the delete's own (OrderModel::delete()), read from where it reads them, so the popup and the delete
 * say the same of an order. The delete refuses a selection whole for one order that is kept, so the popup's red button
 * sends the others alone. The delete judges again, under the orders' lock, and asks the payment and shipping plugins:
 * they are not asked here.
 *
 * Bounded: each group names its first {@see OrderEvidence::ORDERS_NAMED} orders and says how many more there are, and
 * the number of queries does not grow with the orders. Read only.
 *
 * @since  3.0.0
 */
final class OrderDeleteCheck
{
    /**
     * The popup for these orders. An order that is no longer there is left out.
     *
     * @param list<int> $orderIds The ticked orders, in the list's order.
     *
     * @return array{deletable: list<int>, title: string, confirm: string, html: string} The orders that can be deleted,
     *                                                                                   the popup's header, its red button's word ('' when no order can be deleted: there is no button then)
     *                                                                                   and its body.
     *
     * @since  3.0.0
     */
    public static function answer(array $orderIds): array
    {
        $orders = self::orders(orderIds: $orderIds);

        if ($orders === []) {
            return ['deletable' => [], 'title' => Text::_('COM_ALFA_DELETE_NOTHING'), 'confirm' => '', 'html' => Text::_('COM_ALFA_ORDERS_DELETE_GONE')];
        }

        $evidence = iterator_to_array(OrderEvidence::records(orderIds: array_keys($orders)));
        $currencies = self::currencies(orders: $orders);
        $restored = array_flip(OrderTrash::outside(orderIds: array_keys($orders)));
        $kept = array_filter(
            $orders,
            static fn (int $id): bool => isset($evidence[$id]) || $currencies[$id] === null || isset($restored[$id]),
            ARRAY_FILTER_USE_KEY,
        );
        $deleted = array_diff_key($orders, $kept);

        $named = \array_slice($deleted, 0, OrderEvidence::ORDERS_NAMED, true) + \array_slice($kept, 0, OrderEvidence::ORDERS_NAMED, true);
        $totals = OrderTotalHelper::getExactTotals(orderIds: array_keys($named));
        $statuses = AlfaHelper::getOrderStatuses();
        $shown = [];

        foreach ($named as $id => $order) {
            $currency = $currencies[$id];
            $customer = OrderIdentity::forOrder($order);
            $shown[$id] = [
                'number' => '#' . $id,
                'reference' => (string) ($order->reference ?? ''),
                'date' => HTMLHelper::_('date', $order->created, Text::_('DATE_FORMAT_LC2')),
                'customer' => $customer['name'] ?: $customer['email'] ?: Text::_('COM_ALFA_GUEST'),
                'total' => $currency === null ? OrderCurrency::notice() : Money::of($totals[$id], $currency)->format(),
                'status' => $statuses[(int) $order->id_order_status] ?? null,
                'kept' => match (true) {
                    isset($evidence[$id]) => StaffWords::alone(StaffWords::few($evidence[$id])),
                    $currency === null => OrderCurrency::refusal(),
                    isset($restored[$id]) => OrderTrash::sentence(orderIds: [$id]),
                    default => '',
                },
            ];
        }

        $body = LayoutHelper::render('order.delete_check', [
            'deleted' => ['count' => \count($deleted), 'orders' => array_intersect_key($shown, $deleted)],
            'kept' => ['count' => \count($kept), 'orders' => array_intersect_key($shown, $kept)],
            'evidence' => $evidence !== [],
            'guests' => array_filter($deleted, static fn (object $order): bool => (int) $order->customer_is_guest === 1) !== [],
            'accounts' => array_filter($deleted, static fn (object $order): bool => (int) $order->id_user > 0) !== [],
        ], null, ['component' => 'com_alfa', 'client' => 1]);

        return [
            'deletable' => array_keys($deleted),
            'title' => $deleted === []
                ? Text::plural('COM_ALFA_ORDERS_DELETE_NONE', \count($kept))
                : Text::plural('COM_ALFA_ORDERS_DELETE_ASKS', \count($deleted)),
            'confirm' => $deleted === [] ? '' : Text::plural('COM_ALFA_ORDERS_DELETE_GO', \count($deleted)),
            'html' => $body,
        ];
    }

    /**
     * The orders as they stand, what the popup says of one.
     *
     * @param list<int> $orderIds The orders.
     *
     * @return array<int, object> Keyed by order, in the order given.
     *
     * @since  3.0.0
     */
    private static function orders(array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0)));

        if ($orderIds === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'reference', 'created', 'id_user', 'customer_name', 'customer_email', 'customer_is_guest',
                    'id_currency', 'currency_scale', 'id_order_status']))
                ->from($db->quoteName('#__alfa_orders'))
                ->whereIn($db->quoteName('id'), $orderIds),
        )->loadObjectList('id') ?: [];

        return array_replace(array_intersect_key(array_flip($orderIds), $rows), $rows);
    }

    /**
     * The currency each order names, null for one that names none: such an order is not deleted.
     *
     * @param array<int, object> $orders The orders, keyed by id.
     *
     * @return array<int, Currency|null>
     *
     * @since  3.0.0
     */
    private static function currencies(array $orders): array
    {
        $read = [];

        // One answer for all the orders of one currency at one scale.
        return array_map(static function (object $order) use (&$read): ?Currency {
            $of = (int) $order->id_currency . ':' . ($order->currency_scale ?? '');

            if (!\array_key_exists($of, $read)) {
                $read[$of] = OrderCurrency::findRow(orderId: (int) $order->id, currencyId: $order->id_currency, scale: $order->currency_scale);
            }

            return $read[$of];
        }, $orders);
    }
}

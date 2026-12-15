<?php

/**
 * The order's History as staff read it: which entries of a run's orders have no line of their own.
 *
 * Core writes an entry with an English summary, the record, and with the facts its line is said from
 * (OrderHistoryHelper::line()). An entry whose facts the line cannot be said from is shown in the words it was stored
 * with, English for every reader. {@see self::unsaid()} reads the entries a suite's own orders were given by the real
 * writers and names those. tests/orders/history-lines-suite.php holds the line of every event; a suite whose run gives
 * its orders entries asks here at its end, before the run's tables go:
 *
 *   $check('[HL] ...', HistoryLines::unsaid(db: $db), []);
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

final class HistoryLines
{
    /** What stands for an entry's stored words: no sentence says this. */
    public const STORED = '(the stored words)';

    /**
     * The entries shown in their stored words, oldest first. A run whose orders have no entry at all proves nothing, and
     * is answered as a failure.
     *
     * @param DatabaseInterface $db The run's connection.
     * @param list<string> $kept Events read in their stored words on purpose.
     *
     * @return list<string> Each event with its context.
     */
    public static function unsaid(DatabaseInterface $db, array $kept = []): array
    {
        $lines = self::lines(db: $db);
        $unsaid = $lines === [] ? ['no entry of an order was there to read'] : [];

        foreach ($lines as [$event, $line, $context]) {
            if ($line === self::STORED && !\in_array($event, $kept, true)) {
                $unsaid[] = $event . ' ' . $context;
            }
        }

        return $unsaid;
    }

    /**
     * Every entry of the orders that still exist, oldest first, as the History tab says it; the stored words are
     * {@see self::STORED}.
     *
     * @param DatabaseInterface $db The run's connection.
     *
     * @return list<array{0: string, 1: string, 2: string}> Each entry's event, its line and its context.
     */
    public static function lines(DatabaseInterface $db): array
    {
        $entries = $db->setQuery(
            $db->getQuery(true)
                ->select('h.*')
                ->from($db->quoteName('#__alfa_order_activity_log', 'h'))
                ->innerJoin($db->quoteName('#__alfa_orders', 'o') . ' ON o.id = h.id_order')
                ->order('h.id ASC'),
        )->loadObjectList() ?: [];
        // Read for the reader of this process, whose language file a suite of a service may not have loaded.
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
        $orders = [];
        $lines = [];

        foreach ($entries as $entry) {
            $orderId = (int) $entry->id_order;
            $orders[$orderId] ??= self::order(db: $db, orderId: $orderId);
            $entry->summary = self::STORED;
            $lines[] = [(string) $entry->event, OrderHistoryHelper::line(entry: $entry, order: $orders[$orderId]), (string) $entry->context];
        }

        return $lines;
    }

    /**
     * What the History tab knows of the order on screen: its currency and its products by name.
     *
     * @param DatabaseInterface $db The run's connection.
     * @param int $orderId The order.
     */
    private static function order(DatabaseInterface $db, int $orderId): object
    {
        $items = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'name']))
                ->from($db->quoteName('#__alfa_order_items'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId),
        )->loadObjectList() ?: [];

        foreach ($items as $item) {
            $item->name = MultilingualHelper::resolveLangMap($item->name);
        }

        return (object) ['currency' => OrderCurrency::of(orderId: $orderId), 'items' => $items];
    }
}

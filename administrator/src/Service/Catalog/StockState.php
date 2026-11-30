<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * The state of a product's stock as one digest: every stock record of the product and of its variants (location, on
 * hand, reserved), its variants' tracking and status, and its own tracking. A screen that changes the stock reads the
 * state with the figures it shows and sends it back with its save: a save whose state no longer matches was made on
 * stock that moved meanwhile (a sale, a return, another screen's change), and is refused whole
 * ({@see self::assertUnchanged()}), so a figure typed over stale ones never undoes that move unseen.
 *
 * @since  2.3.0
 */
final class StockState
{
    /**
     * The shape of a state as it is published and taken back: the digest's 32 lower-case hex digits.
     *
     * @since  2.3.0
     */
    public const PATTERN = '/^[0-9a-f]{32}$/D';

    /**
     * The state of a product's stock as stored now.
     *
     * @param int $itemId The product.
     *
     * @since  2.3.0
     */
    public static function of(int $itemId): string
    {
        return self::read(db: Factory::getContainer()->get(DatabaseInterface::class), itemId: $itemId, lock: false);
    }

    /**
     * Refuse a save made on stock that moved since it was read: the stock records and the variants are read under a
     * lock that holds until the caller's transaction commits (the stock records first, then the variants: the
     * inventory kernel's order), so nothing moves between this check and the save's writes.
     *
     * @param DatabaseInterface $db The connection, inside the save's transaction.
     * @param int $itemId The product.
     * @param string $expected The state the save was made on.
     *
     * @throws StockStateChanged When the stock moved.
     *
     * @since  2.3.0
     */
    public static function assertUnchanged(DatabaseInterface $db, int $itemId, string $expected): void
    {
        if (!hash_equals(self::read(db: $db, itemId: $itemId, lock: true), $expected)) {
            throw new StockStateChanged(itemId: $itemId);
        }
    }

    /**
     * The digest.
     *
     * @param DatabaseInterface $db The connection.
     * @param int $itemId The product.
     * @param bool $lock Read the current rows under a lock (inside a transaction).
     *
     * @since  2.3.0
     */
    private static function read(DatabaseInterface $db, int $itemId, bool $lock): string
    {
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        $records = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['combination_id', 'location_id', 'quantity', 'reserved_quantity']))
                ->from($db->quoteName('#__alfa_inventory_stock'))
                ->where($db->quoteName('item_id') . ' = ' . $itemId)
                ->order($db->quoteName('id') . ' ASC') . $forUpdate,
        )->loadRowList() ?: [];
        $variants = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'manage_stock', 'state']))
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->where($db->quoteName('item_id') . ' = ' . $itemId)
                ->order($db->quoteName('id') . ' ASC') . $forUpdate,
        )->loadRowList() ?: [];
        $tracking = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('manage_stock'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $itemId),
        )->loadResult();

        return md5((string) json_encode([$tracking, $variants, $records]));
    }
}

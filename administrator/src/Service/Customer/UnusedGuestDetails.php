<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Customer;

use Joomla\Database\DatabaseDriver;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The details a customer without an account typed (a name, a telephone, an address), once nothing uses them.
 *
 * A record of #__alfa_user_info with no account lives as long as an order or a cart names it: nobody can open it, pick
 * it or delete it otherwise. This is the one rule of what uses it, and the one place such a record is deleted: with its
 * cart, with its order, when an order is given another address, when the person is to be forgotten
 * ({@see AccountDeletion}), and by the shop's own cleanup for the records left behind before it looked for them.
 *
 * An account's own addresses are never among these. The test is made in the statement that deletes, so a record an
 * order or a cart takes meanwhile stays.
 *
 * @since  2.3.0
 */
final class UnusedGuestDetails
{
    /**
     * The table of the details.
     *
     * @since  2.3.0
     */
    private const TABLE = '#__alfa_user_info';

    /**
     * @param DatabaseDriver $db The shop's connection.
     *
     * @since  2.3.0
     */
    public function __construct(private readonly DatabaseDriver $db)
    {
    }

    /**
     * Delete those of these records that nothing uses, in the caller's transaction.
     *
     * @param array $ids The records, 0 and repeats left out.
     * @param int[] $besideOrders Orders that do not count as using one: those being deleted with it.
     * @param bool $besideCarts No cart counts as using one: the person they are of is to be forgotten.
     *
     * @return int How many were deleted.
     *
     * @since  2.3.0
     */
    public function delete(array $ids, array $besideOrders = [], bool $besideCarts = false): int
    {
        $ids = self::ids(ids: $ids);

        if ($ids === []) {
            return 0;
        }

        // Read first: most carts and orders name an account's address or one still used, and lock nothing here.
        $what = ' FROM ' . $this->db->quoteName(self::TABLE) . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'
            . ' AND ' . $this->unused(besideOrders: self::ids(ids: $besideOrders), besideCarts: $besideCarts);

        if ((int) $this->db->setQuery('SELECT COUNT(*)' . $what)->loadResult() === 0) {
            return 0;
        }

        $this->db->setQuery('DELETE' . $what)->execute();

        return (int) $this->db->getAffectedRows();
    }

    /**
     * The records nothing uses, oldest first: what carts deleted before this rule, and orders not completed, left.
     *
     * @param int $upTo The newest record to look at: one known to be old enough.
     * @param int $limit The most to give.
     * @param int $after Only records after this one.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public function leftBehind(int $upTo, int $limit, int $after = 0): array
    {
        return array_map('intval', $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . $this->fromLeftBehind(upTo: $upTo, after: $after) . ' ORDER BY ' . $this->db->quoteName('id') . ' ASC',
            0,
            $limit,
        )->loadColumn() ?: []);
    }

    /**
     * How many records {@see self::leftBehind()} gives in all.
     *
     * @param int $upTo The newest record to look at.
     * @param int $after Only records after this one.
     *
     * @since  2.3.0
     */
    public function countLeftBehind(int $upTo, int $after = 0): int
    {
        return (int) $this->db->setQuery('SELECT COUNT(*)' . $this->fromLeftBehind(upTo: $upTo, after: $after))->loadResult();
    }

    /**
     * The newest record there is, 0 for none. The records carry no date, so what is as old as this one is known later
     * by its number alone.
     *
     * @since  2.3.0
     */
    public function newest(): int
    {
        return (int) $this->db->setQuery('SELECT MAX(' . $this->db->quoteName('id') . ') FROM ' . $this->db->quoteName(self::TABLE))->loadResult();
    }

    /**
     * The statement's part that finds the records left behind.
     *
     * @since  2.3.0
     */
    private function fromLeftBehind(int $upTo, int $after): string
    {
        $id = $this->db->quoteName('id');

        return ' FROM ' . $this->db->quoteName(self::TABLE) . ' WHERE ' . $id . ' > ' . $after . ' AND ' . $id . ' <= ' . $upTo . ' AND ' . $this->unused();
    }

    /**
     * What "nothing uses it" is: no account's, and no order and no cart names it for delivery or for the invoice. One
     * lookup a column, each by its own key.
     *
     * @param list<int> $besideOrders Orders that do not count.
     * @param bool $besideCarts No cart counts.
     *
     * @since  2.3.0
     */
    private function unused(array $besideOrders = [], bool $besideCarts = false): string
    {
        $own = $this->db->quoteName(self::TABLE . '.id');
        $parts = [$this->db->quoteName(self::TABLE . '.id_user') . ' = 0'];
        $uses = [['#__alfa_orders', 'id_address_delivery'], ['#__alfa_orders', 'id_address_invoice']];

        if (!$besideCarts) {
            array_push($uses, ['#__alfa_cart', 'id_user_info_delivery'], ['#__alfa_cart', 'id_user_info_invoice']);
        }

        foreach ($uses as [$table, $column]) {
            $parts[] = 'NOT EXISTS (SELECT 1 FROM ' . $this->db->quoteName($table, 'u') . ' WHERE ' . $this->db->quoteName('u.' . $column) . ' = ' . $own
                . ($table === '#__alfa_orders' && $besideOrders !== [] ? ' AND ' . $this->db->quoteName('u.id') . ' NOT IN (' . implode(',', $besideOrders) . ')' : '') . ')';
        }

        return implode(' AND ', $parts);
    }

    /**
     * Ids as whole numbers above 0, each once.
     *
     * @param array $ids The ids.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }
}

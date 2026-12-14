<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Customer;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * What a person left in the shop without an account and without an order: the details typed at the checkout of a cart
 * that was never bought, found by the e-mail address among them. The one place they are found, for what is given to the
 * person ({@see CustomerData}) and for what is deleted ({@see AccountDeletion}).
 *
 * The address is the same letter by letter: the database's own comparison takes an accented letter for its plain one,
 * which is another person's address. Details an order names are that order's record, and are never among these.
 *
 * @since  2.3.0
 */
final class GuestDetails
{
    /**
     * The details, their records as the table has them: those that carry the address, and the invoice details of the
     * carts delivered to them.
     *
     * @var list<array<string, mixed>>
     *
     * @since  2.3.0
     */
    public readonly array $records;

    /**
     * The carts of nobody's account delivered to the details.
     *
     * @var list<int>
     *
     * @since  2.3.0
     */
    public readonly array $cartIds;

    /**
     * Find what an address left.
     *
     * @param DatabaseInterface $db The shop's connection.
     * @param string $email The address, proven to be the person's; '' finds nothing.
     *
     * @since  2.3.0
     */
    public function __construct(DatabaseInterface $db, string $email)
    {
        $address = self::plain(email: $email);
        $column = RoleRegistry::column(RoleRegistry::EMAIL) ?? '';

        if ($address === '' || $column === '') {
            $this->records = [];
            $this->cartIds = [];

            return;
        }

        $mine = array_values(array_filter(
            $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName(AddressPlaces::TABLE))
                    ->where($db->quoteName($column) . ' = :address')
                    ->where($db->quoteName('id_user') . ' = 0')
                    ->order($db->quoteName('id') . ' ASC')
                    ->bind(':address', $address),
            )->loadAssocList() ?: [],
            static fn (array $row): bool => self::plain(email: (string) $row[$column]) === $address && !UserInfoHelper::isUsedInOrders(id: (int) $row['id']),
        ));
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $mine);
        $carts = $ids === [] ? [] : ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'id_user_info_invoice']))
                ->from($db->quoteName('#__alfa_cart'))
                ->where($db->quoteName('id_customer') . ' = 0')
                ->whereIn($db->quoteName('id_user_info_delivery'), $ids)
                ->order($db->quoteName('id') . ' ASC'),
        )->loadAssocList() ?: []);
        $invoiced = [];

        foreach (array_unique(array_map(static fn (array $cart): int => (int) $cart['id_user_info_invoice'], $carts)) as $id) {
            if ($id <= 0 || \in_array($id, $ids, true) || UserInfoHelper::isUsedInOrders(id: $id)) {
                continue;
            }

            $row = $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName(AddressPlaces::TABLE))
                    ->where($db->quoteName('id') . ' = :id')
                    ->where($db->quoteName('id_user') . ' = 0')
                    ->bind(':id', $id, ParameterType::INTEGER),
            )->loadAssoc();

            if (\is_array($row)) {
                $invoiced[] = $row;
            }
        }

        $this->records = [...$mine, ...$invoiced];
        $this->cartIds = array_map(static fn (array $cart): int => (int) $cart['id'], $carts);
    }

    /**
     * An e-mail address as two are compared: in lower case, without the spaces around it.
     *
     * @param string $email The address.
     *
     * @since  2.3.0
     */
    public static function plain(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }
}

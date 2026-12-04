<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use LogicException;
use Throwable;

/**
 * The places customers' addresses hold, and the orders that hold them through those addresses.
 *
 * An address is a row of #__alfa_user_info. It holds a place in the column of each checkout field of the place type
 * (FieldsHelper::PLACE_FIELD_TYPE): the country field a new shop gets, and any such field the shop adds. An order holds
 * a place only through its delivery and invoice addresses, and a cart only through its own, so the addresses answer for
 * both. A sales document keeps its buyer's country code and address as text and holds no place.
 *
 * Every read is bounded by a key: each place column carries one that starts with it (ensureKeys()), and the orders are
 * reached from those addresses through their delivery and invoice address keys.
 *
 * @since  2.3.0
 */
final class AddressPlaces
{
    /**
     * The longest key name MySQL and MariaDB accept.
     *
     * @since  2.3.0
     */
    private const KEY_NAME_MAX = 64;

    /**
     * The addresses' table: the customers' details.
     *
     * @since  2.3.0
     */
    public const TABLE = '#__alfa_user_info';

    /**
     * The columns of the customers' details that hold a place: those of the checkout fields of the place type that the
     * table has.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $table The customers' details, with the #__ prefix: the shop's, or the table a checkout field's
     *                      model works on ({@see \Alfa\Component\Alfa\Administrator\Model\FormfieldModel}).
     *
     * @return list<string> The column names, as the table has them.
     *
     * @since  2.3.0
     */
    public static function columns(DatabaseInterface $db, string $table = self::TABLE): array
    {
        $fields = array_map(static fn ($name): string => strtolower((string) $name), $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('field_name'))
                ->from($db->quoteName('#__alfa_form_fields'))
                ->where($db->quoteName('type') . ' = ' . $db->quote(FieldsHelper::PLACE_FIELD_TYPE)),
        )->loadColumn() ?: []);

        return array_values(array_filter(
            array_map('strval', array_keys($db->getTableColumns($table))),
            static fn (string $column): bool => \in_array(strtolower($column), $fields, true),
        ));
    }

    /**
     * Give each place column a key that starts with it where it has none, named idx_ and the column when that name is
     * free and fits, otherwise as the database names it. A change of the table, which ends any open transaction, so it
     * is never called inside one. A column it could not key is answered with the reason; it is still read, without the
     * key.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $table The customers' details, with the #__ prefix: the shop's, or the table a checkout field's
     *                      model works on, whose columns alone it keys.
     *
     * @return array<string, string> Column => why it has no key; empty when every place column has one.
     *
     * @since  2.3.0
     */
    public static function ensureKeys(DatabaseInterface $db, string $table = self::TABLE): array
    {
        $columns = self::columns(db: $db, table: $table);
        $table = $db->quoteName($table);
        $keyNames = [];
        $keyed = [];

        foreach ($db->setQuery('SHOW KEYS FROM ' . $table)->loadAssocList() ?: [] as $key) {
            $keyNames[strtolower((string) $key['Key_name'])] = true;

            if ((int) $key['Seq_in_index'] === 1) {
                $keyed[strtolower((string) $key['Column_name'])] = true;
            }
        }

        $failed = [];

        foreach ($columns as $column) {
            if (isset($keyed[strtolower($column)])) {
                continue;
            }

            $name = 'idx_' . $column;
            $named = mb_strlen($name) <= self::KEY_NAME_MAX && !isset($keyNames[strtolower($name)]);

            try {
                $db->setQuery('ALTER TABLE ' . $table . ' ADD KEY ' . ($named ? $db->quoteName($name) . ' ' : '') . '(' . $db->quoteName($column) . ')')
                    ->execute();
                $keyNames[strtolower($name)] = true;
            } catch (Throwable $e) {
                $failed[$column] = $e->getMessage();
            }
        }

        return $failed;
    }

    /**
     * How many customers' addresses and how many orders hold each of these places, for the places an address holds;
     * empty when none does.
     *
     * Read inside the transaction that deletes the places. One probe a place column decides, locked: an address written
     * with one of these places meanwhile waits for that transaction to end. The counts are read only when a place is
     * held. An address counts once for each place it holds, in whichever of its columns; an order once for each place
     * its delivery or invoice address holds.
     *
     * @param DatabaseDriver $db The connection the delete runs on.
     * @param int[] $placeIds The places.
     *
     * @return array<int, array{addresses: int, orders: int}> By place id, ascending.
     *
     * @throws LogicException When no transaction is open.
     *
     * @since  2.3.0
     */
    public static function holdersOf(DatabaseDriver $db, array $placeIds): array
    {
        if (!TransactionState::isOpen(db: $db)) {
            throw new LogicException('The addresses of the places to delete must be read inside the transaction that deletes them.');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $placeIds), static fn (int $id): bool => $id > 0)));
        $columns = $ids === [] ? [] : self::columns(db: $db);

        if ($columns === []) {
            return [];
        }

        $list = implode(',', $ids);
        $addresses = $db->quoteName('#__alfa_user_info');
        $held = false;

        foreach ($columns as $column) {
            $probe = 'SELECT 1 FROM ' . $addresses . ' WHERE ' . $db->quoteName($column) . ' IN (' . $list . ') LIMIT 1 FOR UPDATE';

            if ($db->setQuery($probe)->loadResult() !== null) {
                $held = true;

                break;
            }
        }

        if (!$held) {
            return [];
        }

        // Pairs of an address or an order and the place it holds, one select a place column and address key, each read
        // on the place column's key; the union keeps each pair once.
        $addressPairs = [];
        $orderPairs = [];

        foreach ($columns as $column) {
            $place = 'a.' . $db->quoteName($column);
            $pair = ' AS ' . $db->quoteName('holder') . ', ' . $place . ' AS ' . $db->quoteName('place');
            $where = ' WHERE ' . $place . ' IN (' . $list . ')';
            $addressPairs[] = 'SELECT a.' . $db->quoteName('id') . $pair . ' FROM ' . $addresses . ' AS a' . $where;

            foreach (['id_address_delivery', 'id_address_invoice'] as $addressKey) {
                $orderPairs[] = 'SELECT o.' . $db->quoteName('id') . $pair . ' FROM ' . $addresses . ' AS a'
                    . ' INNER JOIN ' . $db->quoteName('#__alfa_orders') . ' AS o ON o.' . $db->quoteName($addressKey) . ' = a.' . $db->quoteName('id')
                    . $where;
            }
        }

        $count = static fn (array $pairs): array => KeyedColumn::read(
            db: $db,
            query: 'SELECT ' . $db->quoteName('place') . ', COUNT(*) AS ' . $db->quoteName('holders')
            . ' FROM (' . implode(' UNION ', $pairs) . ') AS ' . $db->quoteName('held')
            . ' GROUP BY ' . $db->quoteName('place'),
            key: 'place',
            column: 'holders',
        );

        $orders = $count($orderPairs);
        $holders = [];

        foreach ($count($addressPairs) as $placeId => $addressCount) {
            $holders[(int) $placeId] = ['addresses' => (int) $addressCount, 'orders' => (int) ($orders[$placeId] ?? 0)];
        }

        ksort($holders);

        return $holders;
    }
}

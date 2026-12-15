<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Customer;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ItemFieldsSnapshot;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderSource;
use Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * What the shop keeps about one customer, to be given to that customer: the answer to an export request of Joomla's
 * privacy tools (plg_privacy_alfa), and the one place it is read. Its counterpart, what goes and what stays when the
 * account is deleted, is {@see AccountDeletion}.
 *
 * The customer is an account, and an e-mail address the caller has proven to be theirs: the account's own records by
 * the account, and the orders and back-in-stock requests made as a guest, or by an account since deleted, and the cart
 * left at a guest's checkout ({@see GuestDetails}) by the address, compared letter by letter (the database's own
 * comparison takes an accented letter for its plain one, which is another person's address). An order or a request of
 * another account is never read by the address.
 *
 * Every column is named here, so nothing reaches the export by being added to a table. Left out: the staff's notes and
 * reasons, who of the staff did what, secrets, tokens and hashes, and what a payment or shipping plugin keeps for
 * itself (the provider's references and answers). Of a stored payment credential the customer is given the name it
 * shows (the plugin's) and its dates, never what charges it. What an extension keeps on an order line in its own form
 * is named by its field, as the customer's order page names it, its content left for the extension to give. Dates are
 * in UTC. Amounts are in the currency beside them.
 *
 * @since  3.0.0
 */
final class CustomerData
{
    /**
     * @param DatabaseInterface $db The shop's connection.
     *
     * @since  3.0.0
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * Everything kept about a customer, by kind of record, each record a list of named values and its id where it has
     * one; a kind with no record is an empty list.
     *
     * @param int $userId The customer's account, 0 for none.
     * @param string $email The customer's proven e-mail address, '' for none.
     *
     * @return array<string, list<array<string, int|string|null>>>
     *
     * @since  3.0.0
     */
    public function of(int $userId, string $email): array
    {
        $guest = new GuestDetails(db: $this->db, email: $email);
        $orders = $this->orders(userId: $userId, email: $email);
        $orderIds = array_map('intval', array_column($orders, 'id'));
        $cart = ['id', 'added', 'updated', 'source'];
        $carts = array_merge(
            $this->rowsOf(table: '#__alfa_cart', columns: $cart, column: 'id_customer', userId: $userId),
            $this->in(table: '#__alfa_cart', columns: $cart, column: 'id', ids: $guest->cartIds),
        );

        return [
            'customer' => $this->customer(userId: $userId),
            'addresses' => $this->addresses(rows: [...$this->rowsOf(table: AddressPlaces::TABLE, columns: ['*'], column: 'id_user', userId: $userId), ...$guest->records]),
            'orders' => $orders,
            'order_lines' => $this->orderLines(orderIds: $orderIds),
            'order_payments' => $this->ofOrders(
                table: '#__alfa_order_payments',
                columns: ['id', 'id_order', 'payment_type', 'transaction_status', 'payment_method', 'amount', 'added', 'processed_at'],
                orderIds: $orderIds,
                money: ['amount'],
            ),
            'order_shipments' => $this->ofOrders(
                table: '#__alfa_order_shipments',
                columns: ['id', 'id_order', 'shipment_method_name', 'status', 'carrier_name', 'tracking_number', 'shipping_cost_tax_excl', 'shipping_cost_tax_incl', 'added', 'shipped', 'delivered'],
                orderIds: $orderIds,
                money: ['shipping_cost_tax_excl', 'shipping_cost_tax_incl'],
            ),
            'order_documents' => $this->ofOrders(
                table: '#__alfa_documents',
                columns: ['id', 'id_order', 'doc_type', 'number_formatted', 'issue_date', 'voided_at', 'total_tax_excl', 'total_tax', 'total_tax_incl'],
                orderIds: $orderIds,
                money: ['total_tax_excl', 'total_tax', 'total_tax_incl'],
            ),
            'order_downloads' => $this->ofOrders(
                table: '#__alfa_order_downloads',
                columns: ['id', 'id_order', 'display_filename', 'granted_at', 'expires_at', 'downloads_used', 'last_download_at', 'last_ip', 'last_user_agent'],
                orderIds: $orderIds,
            ),
            'stored_payments' => $this->storedPayments(userId: $userId, orderIds: $orderIds),
            'store_credit' => $this->storeCredit(userId: $userId),
            'carts' => $carts,
            'cart_lines' => $this->cartLines(cartIds: array_map('intval', array_column($carts, 'id'))),
            'stock_alerts' => $this->stockAlerts(userId: $userId, email: $email),
        ];
    }

    /**
     * The customer's record in the shop and the balance of their store credit. The staff's note on the customer stays
     * out.
     *
     * @param int $userId The account.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function customer(int $userId): array
    {
        $records = $this->rowsOf(table: '#__alfa_users', columns: ['id'], column: 'id_user', userId: $userId);

        if ($records === []) {
            return [];
        }

        $balance = CustomerCreditLedger::balanceMoney(userId: $userId);

        return array_map(static fn (array $record): array => $record + [
            'store_credit' => PublishedDecimal::money($balance),
            'currency' => $balance->getCurrency()->getCode(),
        ], $records);
    }

    /**
     * The customer's addresses, with every checkout field the shop asks for: the saved ones, and those typed at the
     * checkout of a cart without an account.
     *
     * @param list<array<string, mixed>> $rows The records of the customers' details.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function addresses(array $rows): array
    {
        return array_map(fn (array $row): array => ['id' => (int) $row['id']] + $this->details(row: $row), $rows);
    }

    /**
     * The customer's orders, with the delivery and invoice details each was placed with.
     *
     * @param int $userId The account, 0 for none.
     * @param string $email The proven address, '' for none.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function orders(int $userId, string $email): array
    {
        $columns = ['id', 'reference', 'created', 'id_order_status', 'id_currency', 'customer_name', 'customer_email', 'payment_method_name',
            'shipment_method_name', 'customer_note', 'ip_address', 'source', 'id_address_delivery', 'id_address_invoice'];
        $rows = array_merge(
            $this->rowsOf(table: '#__alfa_orders', columns: $columns, column: 'id_user', userId: $userId),
            $this->byAddress(table: '#__alfa_orders', columns: $columns, column: 'customer_email', email: $email),
        );
        $orders = [];
        $codes = $this->currencyCodes();

        foreach ($rows as $row) {
            $delivery = (int) $row['id_address_delivery'];
            $invoice = (int) $row['id_address_invoice'];

            try {
                $total = PublishedDecimal::money(OrderTotalHelper::getOrderTotal((int) $row['id']));
            } catch (OrderCurrencyException) {
                // An order that names no currency has no total to state.
                $total = null;
            }

            $orders[] = [
                'id' => (int) $row['id'],
                'reference' => $row['reference'],
                'created' => $row['created'],
                'status' => MultilingualHelper::getTranslatedValue(id: (int) $row['id_order_status'], tableName: '#__alfa_orders_statuses', primaryColumnName: 'id_orderstatus', field: 'name'),
                'total_tax_incl' => $total,
                'currency' => $codes[(int) $row['id_currency']] ?? null,
                'customer_name' => $row['customer_name'],
                'customer_email' => $row['customer_email'],
                'payment_method' => $row['payment_method_name'],
                'shipping_method' => $row['shipment_method_name'],
                'customer_note' => $row['customer_note'],
                // Only where the customer placed the order: on any other it is the address of who placed it for them.
                'ip_address' => OrderSource::placedByCustomer(source: (string) $row['source']) ? $row['ip_address'] : null,
                'source' => $row['source'],
            ] + $this->details(row: $this->address(id: $delivery), prefix: 'delivery_')
              + ($invoice === $delivery ? [] : $this->details(row: $this->address(id: $invoice), prefix: 'invoice_'));
        }

        return $orders;
    }

    /**
     * The lines of orders: what was bought, as each order recorded it, with the choices made on it.
     *
     * @param list<int> $orderIds The orders.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function orderLines(array $orderIds): array
    {
        $lines = $this->ofOrders(
            table: '#__alfa_order_items',
            columns: ['id', 'id_order', 'name', 'sku', 'quantity', 'quantity_refunded', 'unit_price_tax_incl', 'total_price_tax_excl', 'total_price_tax_incl', 'tax_name', 'tax_rate'],
            orderIds: $orderIds,
            money: ['unit_price_tax_incl', 'total_price_tax_excl', 'total_price_tax_incl'],
        );
        // The choices as the customer's own order page reads them, and what each part of one added to the price is for.
        $read = array_map(static fn (array $line): object => (object) ['id' => (int) $line['id'], 'fields' => []], $lines);
        OrderHelper::attachOrderItemFields($read);

        foreach ($lines as $at => &$line) {
            $line['name'] = MultilingualHelper::resolveLangMap($line['name']);
            $line['tax_rate'] = PublishedDecimal::decimal((string) $line['tax_rate']);
            $line['choices'] = implode(', ', array_map(static function (object $field): string {
                $words = $field->value !== '' ? [$field->value] : array_filter(array_map(static fn (object $part): string => $part->label, $field->breakdown));

                return $words === [] ? $field->label : $field->label . ': ' . implode(', ', $words);
            }, $read[$at]->fields));
        }

        return $lines;
    }

    /**
     * The payment credentials stored for the customer, the revoked ones too: the account's, and those stored with one
     * of the orders without an account. What charges one, the provider's payload, stays out.
     *
     * @param int $userId The account, 0 for none.
     * @param list<int> $orderIds The customer's orders.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function storedPayments(int $userId, array $orderIds): array
    {
        $columns = ['id', 'id_user', 'label', 'state', 'created', 'expires_at', 'last_used_at'];
        $rows = array_merge(
            $this->rowsOf(table: '#__alfa_payment_references', columns: $columns, column: 'id_user', userId: $userId),
            array_filter(
                $this->in(table: '#__alfa_payment_references', columns: $columns, column: 'id_origin_order', ids: $orderIds),
                static fn (array $row): bool => (int) $row['id_user'] === 0,
            ),
        );

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'label' => $row['label'],
            'state' => (int) $row['state'] === 1 ? 'active' : 'revoked',
            'created' => $row['created'],
            'expires_at' => $row['expires_at'],
            'last_used_at' => $row['last_used_at'],
        ], $rows);
    }

    /**
     * The entries of the customer's store credit: what was added or taken, when and from what. The staff's reason stays
     * out.
     *
     * @param int $userId The account.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function storeCredit(int $userId): array
    {
        $rows = $this->rowsOf(table: '#__alfa_customer_credit_transactions', columns: ['id', 'entry_type', 'amount', 'source_type', 'expires_at', 'created'], column: 'id_user', userId: $userId);

        if ($rows === []) {
            return [];
        }

        $currency = CustomerCreditLedger::balanceMoney(userId: $userId)->getCurrency();

        return array_map(static fn (array $row): array => [
            ...$row,
            'amount' => PublishedDecimal::unit((string) $row['amount'], $currency->getDecimalPlaces()),
            'currency' => $currency->getCode(),
        ], $rows);
    }

    /**
     * The lines of carts: what waits in them.
     *
     * @param list<int> $cartIds The carts.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function cartLines(array $cartIds): array
    {
        return array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'id_cart' => (int) $row['id_cart'],
            'product' => $this->productName(itemId: (int) $row['id_item'], combinationId: (int) $row['id_combination']),
            'quantity' => (int) $row['quantity'],
        ], $this->in(table: '#__alfa_cart_items', columns: ['id', 'id_cart', 'id_item', 'id_combination', 'quantity'], column: 'id_cart', ids: $cartIds));
    }

    /**
     * The customer's back-in-stock requests, those that wait and those sent and still kept, with the place the product
     * page was priced for when one was known.
     *
     * @param int $userId The account, 0 for none.
     * @param string $email The proven address, '' for none.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function stockAlerts(int $userId, string $email): array
    {
        $columns = ['id', 'id_item', 'id_combination', 'email', 'id_place', 'language', 'created', 'notified'];

        return array_map(fn (array $row): array => [
            'id' => (int) $row['id'],
            'product' => $this->productName(itemId: (int) $row['id_item'], combinationId: (int) $row['id_combination']),
            'email' => $row['email'],
            'place' => $this->placeName(id: (int) $row['id_place']),
            'language' => $row['language'],
            'created' => $row['created'],
            'sent' => $row['notified'],
        ], array_merge(
            $this->rowsOf(table: StockAlerts::TABLE, columns: $columns, column: 'id_user', userId: $userId),
            $this->byAddress(table: StockAlerts::TABLE, columns: $columns, column: 'email', email: $email),
        ));
    }

    /**
     * A customer's details in words: every checkout field the record holds, a place by its name.
     *
     * @param array<string, mixed>|null $row The record of the customers' details, null for none.
     * @param string $prefix What goes before each field's name.
     *
     * @return array<string, int|string|null>
     *
     * @since  3.0.0
     */
    private function details(?array $row, string $prefix = ''): array
    {
        $places = $row === null ? [] : AddressPlaces::columns(db: $this->db);
        $details = [];

        foreach ($row ?? [] as $column => $value) {
            if (\in_array($column, ['id', 'id_user'], true)) {
                continue;
            }

            $details[$prefix . $column] = \in_array($column, $places, true) ? $this->placeName(id: (int) $value) : ($value === null ? null : (string) $value);
        }

        return $details;
    }

    /**
     * A record of the customers' details.
     *
     * @param int $id The record.
     *
     * @return array<string, mixed>|null
     *
     * @since  3.0.0
     */
    private function address(int $id): ?array
    {
        return $id > 0 ? ($this->in(table: AddressPlaces::TABLE, columns: ['*'], column: 'id', ids: [$id])[0] ?? null) : null;
    }

    /**
     * A place's name, '' for none.
     *
     * @param int $id The place.
     *
     * @since  3.0.0
     */
    private function placeName(int $id): string
    {
        return MultilingualHelper::getTranslatedValue(id: $id, tableName: '#__alfa_places', primaryColumnName: 'id_place', field: 'name');
    }

    /**
     * A product's name, its variant's where it has one of its own.
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant, 0 for none.
     *
     * @since  3.0.0
     */
    private function productName(int $itemId, int $combinationId): string
    {
        return MultilingualHelper::resolveLangMap(ItemFieldsSnapshot::freezeItemName(itemId: $itemId, combinationId: $combinationId));
    }

    /**
     * Records that belong to orders, with their amounts at the scale each order froze and its currency's code.
     *
     * @param string $table The table.
     * @param list<string> $columns The columns, id_order among them.
     * @param list<int> $orderIds The orders.
     * @param list<string> $money The columns that are amounts.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function ofOrders(string $table, array $columns, array $orderIds, array $money = []): array
    {
        $rows = $this->in(table: $table, columns: $columns, column: 'id_order', ids: $orderIds);

        if ($rows === [] || $money === []) {
            return $rows;
        }

        $codes = $this->currencyCodes();
        $currencies = [];

        foreach ($this->in(table: '#__alfa_orders', columns: ['id', 'id_currency', 'currency_scale'], column: 'id', ids: $orderIds) as $order) {
            $currencies[(int) $order['id']] = ['code' => $codes[(int) $order['id_currency']] ?? null, 'scale' => (int) ($order['currency_scale'] ?? 2)];
        }

        foreach ($rows as &$row) {
            $currency = $currencies[(int) $row['id_order']];

            foreach ($money as $column) {
                $row[$column] = $row[$column] === null ? null : PublishedDecimal::unit((string) $row[$column], $currency['scale']);
            }

            $row['currency'] = $currency['code'];
        }

        return $rows;
    }

    /**
     * An account's own records in a table.
     *
     * @param string $table The table.
     * @param list<string> $columns The columns.
     * @param string $column The column that names the account.
     * @param int $userId The account; nothing is read for 0, which a guest's record holds.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function rowsOf(string $table, array $columns, string $column, int $userId): array
    {
        return $userId > 0 ? $this->in(table: $table, columns: $columns, column: $column, ids: [$userId]) : [];
    }

    /**
     * The records of nobody's account in a table that carry an address, the address the same letter by letter.
     *
     * @param string $table The table, with its account in id_user.
     * @param list<string> $columns The columns, the address among them.
     * @param string $column The column of the address.
     * @param string $email The address, '' for none.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function byAddress(string $table, array $columns, string $column, string $email): array
    {
        $address = GuestDetails::plain(email: $email);

        if ($address === '') {
            return [];
        }

        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName($columns))
            ->from($this->db->quoteName($table))
            ->where($this->db->quoteName($column) . ' = :address')
            ->where('(' . $this->db->quoteName('id_user') . ' IS NULL OR ' . $this->db->quoteName('id_user') . ' = 0)')
            ->order($this->db->quoteName('id') . ' ASC')
            ->bind(':address', $address);

        return array_values(array_filter(
            $this->db->setQuery($query)->loadAssocList() ?: [],
            static fn (array $row): bool => GuestDetails::plain(email: (string) $row[$column]) === $address,
        ));
    }

    /**
     * The rows of a table whose column is among ids, oldest first.
     *
     * @param string $table The table.
     * @param list<string> $columns The columns; '*' for every one.
     * @param string $column The column.
     * @param list<int> $ids The ids.
     *
     * @return list<array<string, int|string|null>>
     *
     * @since  3.0.0
     */
    private function in(string $table, array $columns, string $column, array $ids): array
    {
        $rows = [];

        foreach (array_chunk($ids, 500) as $some) {
            $query = $this->db->getQuery(true)
                ->select($columns === ['*'] ? '*' : $this->db->quoteName($columns))
                ->from($this->db->quoteName($table))
                ->whereIn($this->db->quoteName($column), $some, ParameterType::INTEGER)
                ->order($this->db->quoteName('id') . ' ASC');
            $rows = [...$rows, ...($this->db->setQuery($query)->loadAssocList() ?: [])];
        }

        return $rows;
    }

    /**
     * The code of every currency of the shop, by its id.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    private function currencyCodes(): array
    {
        return array_map('strval', KeyedColumn::read(
            db: $this->db,
            query: $this->db->getQuery(true)
                ->select($this->db->quoteName(['id', 'code']))
                ->from($this->db->quoteName('#__alfa_currencies')),
            key: 'id',
            column: 'code',
        ));
    }
}

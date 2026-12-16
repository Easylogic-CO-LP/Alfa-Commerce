<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;

/**
 * An order that is evidence is never deleted, it can only be cancelled: one rule, in one place.
 *
 * An order is evidence when it has any of these:
 *
 *   a document         of any type, issued or voided: it holds its number in the series either way;
 *   a payment          that came in (completed, or refunded since; the customer's credit and manual payments too), or
 *                      that is authorized;
 *   a refund           that moved money or may still move it: every one not failed or cancelled;
 *   a provider fact    a reversal or a chargeback, whatever its status;
 *   a dispute          decided or not;
 *   a parcel           that left: shipped, delivered or returned.
 *
 * A payment, refund or parcel whose status is none of those the ledgers write counts too: what it did is not known.
 *
 * A status changed by hand does not undo what happened. The order's history keeps the status each change left, so a
 * parcel that left, and a payment or refund that was once completed, whoever recorded it, count whatever status they
 * have now.
 *
 * The refusal names the first ten of the orders, each with its first five records, and says how many more there are:
 * money first, then a dispute and a parcel, and the documents last.
 *
 * Asked by the one delete of orders (OrderModel::delete(): the list, the edit screen, the REST API) before any plugin
 * is asked and again under the orders' lock, by the REST API before it looks for the order in the trash, and by the
 * list's delete popup before it opens ({@see OrderDeleteCheck}). The ledgers ask it for their own rows by the same
 * rule, so a record that makes an order evidence is not taken out of the order first.
 * Read only.
 *
 * @since  3.0.0
 */
final class OrderEvidence
{
    /** A payment or an authorization that brought no money in and holds none. */
    private const PAYMENT_WITHOUT_MONEY = [PaymentLedger::STATUS_PENDING, PaymentLedger::STATUS_FAILED, PaymentLedger::STATUS_CANCELLED];

    /** A refund that moved no money and will move none. */
    private const REFUND_WITHOUT_MONEY = [PaymentLedger::STATUS_FAILED, PaymentLedger::STATUS_CANCELLED];

    /** The statuses of money that came in, or went back. */
    private const MONEY_MOVED = [PaymentLedger::STATUS_COMPLETED, PaymentLedger::STATUS_REFUNDED];

    /** A parcel that is still in the shop. */
    private const PARCEL_IN_THE_SHOP = [ShipmentLedger::STATUS_PENDING, ShipmentLedger::STATUS_ON_HOLD, ShipmentLedger::STATUS_CANCELLED];

    /** A parcel that left. */
    private const PARCEL_LEFT = [ShipmentLedger::STATUS_SHIPPED, ShipmentLedger::STATUS_DELIVERED, ShipmentLedger::STATUS_RETURNED];

    /** The history entries of a changed row, each with the field that holds its status. */
    private const CHANGES = ['payment.edited' => 'transaction_status', 'shipment.edited' => 'status'];

    /**
     * How many orders a refusal names, each with {@see StaffWords::FEW} records, before it says how many more; the
     * popup that asks before the delete ({@see OrderDeleteCheck}) the same.
     */
    public const ORDERS_NAMED = 10;

    /** How many orders are read at once: a trash of thousands takes no more memory than these. */
    private const ORDERS_READ = 500;

    /**
     * Why these orders may not be deleted, or null. A selection is refused whole, so one such order holds back the
     * others, and the sentence says how many do.
     *
     * @param list<int> $orderIds The orders to delete.
     * @param int $selected How many orders were chosen: the sentence for several says that none was deleted.
     * @param bool $locked The caller's transaction holds the orders' lock: what is committed by now is read, whenever
     *                     that transaction began.
     *
     * @since  3.0.0
     */
    public static function refusal(array $orderIds, int $selected = 1, bool $locked = false): ?DeleteRefusedException
    {
        $kept = 0;
        $sentences = [];

        foreach (self::records(orderIds: $orderIds, locked: $locked) as $orderId => $records) {
            if (++$kept <= self::ORDERS_NAMED) {
                $sentences[] = Text::sprintf('COM_ALFA_ORDER_KEPT_HAS', $orderId, StaffWords::few($records));
            }
        }

        if ($kept === 0) {
            return null;
        }

        if ($kept > self::ORDERS_NAMED) {
            $sentences[] = Text::plural('COM_ALFA_ORDER_KEPT_MORE', $kept - self::ORDERS_NAMED, $kept);
        }

        $refusal = Text::sprintf(
            $selected > 1 ? 'COM_ALFA_ORDER_ERROR_DELETE_KEPT_SELECTION' : 'COM_ALFA_ORDER_ERROR_DELETE_KEPT',
            implode(' ', $sentences),
        );

        // The back office prints a model's error as HTML, and a document's number is the shop's own text.
        return new DeleteRefusedException(htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'), $refusal);
    }

    /**
     * Which of these orders are evidence, each with its records in words: the one reader of the rule, for the refusal
     * and for the popup that asks before the delete ({@see OrderDeleteCheck}). Read some hundreds of orders at a time.
     *
     * @param list<int> $orderIds The orders.
     * @param bool $locked As {@see self::refusal()} takes it.
     *
     * @return iterable<int, list<string>> Keyed by order; an order that is no evidence is not in it.
     *
     * @since  3.0.0
     */
    public static function records(array $orderIds, bool $locked = false): iterable
    {
        $orderIds = array_unique(array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0));

        foreach (array_chunk($orderIds, self::ORDERS_READ) as $some) {
            yield from self::ofOrders(orderIds: $some, locked: $locked);
        }
    }

    /**
     * The records that make each order evidence, in words, the ones that say most first: its money, its disputes, its
     * parcels, its documents.
     *
     * @param non-empty-list<int> $orderIds The orders, each once.
     * @param bool $locked As {@see self::refusal()} takes it.
     *
     * @return array<int, list<string>> Keyed by order; an order with none is not in it.
     *
     * @since  3.0.0
     */
    private static function ofOrders(array $orderIds, bool $locked): array
    {
        $records = array_fill_keys($orderIds, []);
        $left = self::statusesLeft(orderIds: $orderIds, locked: $locked);

        foreach (self::rows('#__alfa_order_payments', ['payment_type', 'transaction_status'], $orderIds, $locked) as $payment) {
            $record = self::ofPayment(payment: $payment, left: $left['payment.edited'][(int) $payment->id] ?? []);

            if ($record !== null) {
                $records[(int) $payment->id_order][] = $record;
            }
        }

        // The customer's credit an order still holds, when no payment of it says so: the wallet's ledger is the truth.
        foreach (CustomerCreditLedger::heldByOrders($orderIds) as $orderId => $held) {
            if ($records[$orderId] === []) {
                $records[$orderId][] = Text::_('COM_ALFA_ORDER_KEPT_CREDIT');
            }
        }

        foreach (self::rows('#__alfa_order_disputes', ['state'], $orderIds, $locked) as $dispute) {
            $records[(int) $dispute->id_order][] = Text::sprintf(
                'COM_ALFA_ORDER_KEPT_DISPUTE',
                (int) $dispute->id,
                Text::_('COM_ALFA_DISPUTE_STATE_' . strtoupper((string) $dispute->state)),
            );
        }

        foreach (self::rows('#__alfa_order_shipments', ['status'], $orderIds, $locked) as $parcel) {
            $record = self::ofParcel(parcel: $parcel, left: $left['shipment.edited'][(int) $parcel->id] ?? []);

            if ($record !== null) {
                $records[(int) $parcel->id_order][] = $record;
            }
        }

        foreach (self::rows('#__alfa_documents', ['number_formatted'], $orderIds, $locked) as $document) {
            $number = (string) ($document->number_formatted ?? '');
            $records[(int) $document->id_order][] = Text::sprintf('COM_ALFA_ORDER_KEPT_DOCUMENT', $number !== '' ? $number : '#' . (int) $document->id);
        }

        return array_filter($records);
    }

    /**
     * What a payment row says in evidence, or null when it is none.
     *
     * @param object $payment The row: id, payment_type, transaction_status.
     * @param list<string> $left The statuses the row was changed from.
     *
     * @since  3.0.0
     */
    private static function ofPayment(object $payment, array $left): ?string
    {
        $id = (int) $payment->id;
        $type = (string) ($payment->payment_type ?? '');
        $status = (string) ($payment->transaction_status ?? '');

        [$name, $without] = match ($type) {
            PaymentLedger::TYPE_PAYMENT, PaymentLedger::TYPE_AUTHORIZATION => ['COM_ALFA_ORDER_KEPT_PAYMENT', self::PAYMENT_WITHOUT_MONEY],
            PaymentLedger::TYPE_REFUND => ['COM_ALFA_ORDER_KEPT_REFUND', self::REFUND_WITHOUT_MONEY],
            PaymentLedger::TYPE_REVERSAL => ['COM_ALFA_ORDER_KEPT_REVERSAL', []],
            PaymentLedger::TYPE_CHARGEBACK => ['COM_ALFA_ORDER_KEPT_CHARGEBACK', []],
            default => ['COM_ALFA_ORDER_KEPT_PAYMENT', []],
        };

        if (!\in_array($status, $without, true)) {
            return Text::sprintf($name, $id, self::statusName(status: $status));
        }

        return array_intersect($left, self::MONEY_MOVED) !== []
            ? Text::sprintf($name . '_ONCE', $id, self::statusName(status: $status))
            : null;
    }

    /**
     * What a parcel says in evidence, or null when it is none.
     *
     * @param object $parcel The row: id, status.
     * @param list<string> $left The statuses the row was changed from.
     *
     * @since  3.0.0
     */
    private static function ofParcel(object $parcel, array $left): ?string
    {
        $status = (string) ($parcel->status ?? '');

        if (!\in_array($status, self::PARCEL_IN_THE_SHOP, true)) {
            return Text::sprintf('COM_ALFA_ORDER_KEPT_SHIPMENT', (int) $parcel->id, self::statusName(status: $status));
        }

        return array_intersect($left, self::PARCEL_LEFT) !== []
            ? Text::sprintf('COM_ALFA_ORDER_KEPT_SHIPMENT_ONCE', (int) $parcel->id, self::statusName(status: $status))
            : null;
    }

    /**
     * Whether a payment row stays on its order, for its own delete (PaymentLedger::delete()).
     *
     * @param object $payment The row: id, id_order, payment_type, transaction_status.
     *
     * @since  3.0.0
     */
    public static function paymentStays(object $payment): bool
    {
        return self::ofPayment(payment: $payment, left: self::leftBy(event: 'payment.edited', row: $payment)) !== null;
    }

    /**
     * Whether a payment or refund was once completed, as its order's history keeps it: what its status was changed from.
     *
     * @param object $payment The row: id, id_order.
     *
     * @since  3.0.0
     */
    public static function moneyOnceMoved(object $payment): bool
    {
        return array_intersect(self::leftBy(event: 'payment.edited', row: $payment), self::MONEY_MOVED) !== [];
    }

    /**
     * Whether a parcel stays on its order, for its own delete (ShipmentLedger::delete()): it left, whatever its status
     * was changed to since.
     *
     * @param object $parcel The row: id, id_order, status.
     *
     * @since  3.0.0
     */
    public static function parcelStays(object $parcel): bool
    {
        return self::ofParcel(parcel: $parcel, left: self::leftBy(event: 'shipment.edited', row: $parcel)) !== null;
    }

    /**
     * The statuses one row was changed from, read under the order's lock its ledger holds.
     *
     * @param string $event The history entry of such a change.
     * @param object $row The payment or parcel: id, id_order.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function leftBy(string $event, object $row): array
    {
        return self::statusesLeft(orderIds: [(int) ($row->id_order ?? 0)], locked: true)[$event][(int) $row->id] ?? [];
    }

    /**
     * The statuses the orders' payments and parcels were changed from, as their history keeps them.
     *
     * @param list<int> $orderIds The orders.
     * @param bool $locked As {@see self::refusal()} takes it.
     *
     * @return array<string, array<int, list<string>>> Per history event, then per payment or parcel.
     *
     * @since  3.0.0
     */
    private static function statusesLeft(array $orderIds, bool $locked): array
    {
        $db = self::db();
        $found = [];
        $changes = self::rows(
            table: '#__alfa_order_activity_log',
            columns: ['event', 'entity_id', 'context'],
            orderIds: $orderIds,
            locked: $locked,
            where: $db->quoteName('event') . ' IN (' . implode(', ', array_map($db->quote(...), array_keys(self::CHANGES))) . ')',
        );

        foreach ($changes as $change) {
            $context = json_decode((string) ($change->context ?? ''), true);
            $status = \is_array($context) ? ($context[self::CHANGES[(string) $change->event]]['from'] ?? null) : null;

            if (\is_string($status)) {
                $found[(string) $change->event][(int) $change->entity_id][] = $status;
            }
        }

        return $found;
    }

    /**
     * The rows of one table that belong to the orders, oldest first, each with its id and its order.
     *
     * @param string $table The table, with its id_order.
     * @param list<string> $columns The other columns read.
     * @param list<int> $orderIds The orders.
     * @param bool $locked As {@see self::refusal()} takes it.
     * @param string $where A further condition.
     *
     * @return list<object>
     *
     * @since  3.0.0
     */
    private static function rows(string $table, array $columns, array $orderIds, bool $locked, string $where = ''): array
    {
        $db = self::db();

        return $db->setQuery(
            'SELECT ' . implode(', ', array_map(static fn (string $column): string => (string) $db->quoteName($column), ['id', 'id_order', ...$columns]))
            . ' FROM ' . $db->quoteName($table)
            . ' WHERE ' . $db->quoteName('id_order') . ' IN (' . implode(', ', $orderIds) . ')'
            . ($where !== '' ? ' AND ' . $where : '')
            . ' ORDER BY ' . $db->quoteName('id')
            // LOCK IN SHARE MODE, not FOR SHARE: the latter is MySQL 8 only and a syntax error on MariaDB.
            . ($locked ? ' LOCK IN SHARE MODE' : ''),
        )->loadObjectList() ?: [];
    }

    /**
     * A status in the reader's language; one the ledgers do not write is named as stored, and an empty one as none.
     *
     * @param string $status The stored status.
     *
     * @since  3.0.0
     */
    public static function statusName(string $status): string
    {
        return StaffWords::read(self::statusText(status: $status));
    }

    /**
     * A status as {@see self::statusName()} says it, as a text a notice or another text keeps.
     *
     * @param string $status The stored status.
     *
     * @since  3.0.0
     */
    public static function statusText(string $status): NotificationText
    {
        $known = [PaymentLedger::STATUS_AUTHORIZED, ...self::PAYMENT_WITHOUT_MONEY, ...self::MONEY_MOVED, ...self::PARCEL_IN_THE_SHOP, ...self::PARCEL_LEFT];

        return match (true) {
            \in_array($status, $known, true) => NotificationText::of('COM_ALFA_STATUS_' . strtoupper($status)),
            $status === '' => NotificationText::of('COM_ALFA_ORDER_KEPT_STATUS_NONE'),
            default => NotificationText::of('COM_ALFA_ORDER_KEPT_STATUS_UNKNOWN', $status),
        };
    }

    /**
     * The shop's database.
     *
     * @since  3.0.0
     */
    private static function db(): DatabaseDriver
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }
}

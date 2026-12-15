<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderEvidence;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Throwable;

\defined('_JEXEC') or die;

/**
 * The order History tab's line for one stored activity entry.
 *
 * PRESENTATION ONLY. The stored row (#__alfa_order_activity_log) and the code
 * that writes it are not changed: an entry is read from its event and the
 * facts its context holds, in the administrator's language. An amount is
 * shown in the order's currency as every other admin amount is
 * (Money::format()), a document by its type's label and its number, a product
 * by the name the order holds, a status by its name (by its number once the shop
 * no longer has it), a status change with who made it, an edit by what changed
 * from what to what, the record of an order's task (an e-mail, a plugin reaction,
 * a task resolved) by the sentence its context keeps as a language key with its
 * parameters. Where the context lacks a fact the line needs (an old row, a user
 * or a document that no longer exists, a key the loaded languages do not have),
 * the stored summary is shown as it was written.
 *
 * Every event core writes has its line here (tests/orders/history-lines-suite.php). An event of a plugin keeps the
 * words it was stored with: a plugin has no way to give the line a text of its own. A value of its context that it
 * keeps with {@see NotificationText::pack()} is read in the reader's language in the Details box.
 *
 * @since  2.1.0
 */
final class OrderHistoryHelper
{
    /**
     * The pieces of a task's sentence that name a status. An entry kept before 3.0.0 holds that status as a bare number.
     *
     * @var list<string>
     *
     * @since  3.0.0
     */
    private const STATUS_PIECES = ['COM_ALFA_ORDER_TASK_STOCK', 'COM_ALFA_ORDER_TASK_DOCUMENTS', 'COM_ALFA_ORDER_TASK_STATUS_EVENT'];

    /**
     * The changes an edit's line leaves to another field of the same edit: the stored number of a method beside its
     * name, the parts of a shipping cost or of a product's total beside the amount with tax.
     *
     * @var array<string, string>
     *
     * @since  3.0.0
     */
    private const FOLLOWS = [
        'id_payment_method' => 'payment_method',
        'id_shipment_method' => 'shipment_method_name',
        'shipping_cost_tax_excl' => 'shipping_cost_tax_incl',
        'shipping_tax_rate' => 'shipping_cost_tax_incl',
        'shipping_charge_basis' => 'shipping_cost_tax_incl',
        'shipping_tax_chain' => 'shipping_cost_tax_incl',
        'shipping_tax_mode' => 'shipping_cost_tax_incl',
        'shipping_tax_parts' => 'shipping_cost_tax_incl',
        'unit_price_tax_incl' => 'total_price_tax_incl',
        'unit_price_tax_excl' => 'total_price_tax_incl',
    ];

    /**
     * The fields stored as a number that an edit's line says by name, with the label that goes with the name.
     *
     * @var array<string, string>
     *
     * @since  3.0.0
     */
    private const CHANGE_LABELS = [
        'id_payment_method' => 'COM_ALFA_ORDER_HISTORY_FIELD_PAYMENT_METHOD',
        'id_shipment_method' => 'COM_ALFA_ORDER_HISTORY_FIELD_SHIPMENT_METHOD_NAME',
        'id_document' => 'COM_ALFA_ORDER_HISTORY_ENTITY_DOCUMENT',
    ];

    /**
     * The events core writes, by what each is about (tests/orders/history-lines-suite.php holds the list to the code).
     * Any other is an extension's.
     *
     * @var array<string, list<string>>
     *
     * @since  3.0.0
     */
    public const EVENTS = [
        'order' => [
            'automation_superseded', 'created', 'customer_changed', 'edited', 'email_failed', 'email_held', 'email_resent',
            'email_sent', 'email_skipped', 'hook_failed', 'hook_held', 'hook_rerun', 'status_changed', 'status_followup_failed',
            'stock_failed', 'task_resolved', 'transition_refused', 'unpaid_exception',
        ],
        'item' => ['added', 'deleted', 'edited'],
        'coupon' => ['added', 'deleted', 'edited'],
        'document' => ['credit_charges', 'issued', 'replaced', 'voided'],
        'downloads' => ['granted', 'reconciled', 'revoked'],
        'stock' => ['deducted', 'reconciled', 'reserved', 'restored'],
        'payment' => [
            'added', 'callback_rejected', 'chargeback_reversed', 'charged_back', 'deleted', 'edited', 'refund_attempt_failed',
            'refund_beyond_decision', 'refund_identified', 'refund_reevaluated', 'refund_report_dismissed',
            'refund_report_reconciled', 'refund_reserved', 'refund_reversed', 'refund_unbooked_reported', 'refund_unreconciled',
            'refund_word_added', 'refunded',
        ],
        'shipment' => ['added', 'deleted', 'edited'],
        'dispute' => [
            'changed', 'closed', 'evidence_sent', 'joined', 'lost', 'noted', 'recorded', 'reopened', 'reported', 'separate',
            'waits', 'won',
        ],
    ];

    /**
     * The facts stored as 1 or 0.
     *
     * @var list<string>
     *
     * @since  3.0.0
     */
    private const FLAGS = ['again', 'amount_known', 'booked', 'held', 'identified', 'staff_decides'];

    /**
     * The facts of an entry about the order itself (order.*) that name one of the shop's order statuses by its number.
     *
     * @var list<string>
     *
     * @since  3.0.0
     */
    private const STATUS_NUMBERS = ['from', 'initial_status', 'new_status', 'old_status', 'persisted', 'status', 'to'];

    /**
     * The field names core writes into an order's history record (its own fields and the activity
     * writer's own record of details it could not keep whole: unencodable, truncated, original_bytes, keys), each said
     * in the reader's language by its key COM_ALFA_ORDER_HISTORY_FIELD_<NAME> wherever the record's fields are listed:
     * an edit's line, the Details box and the table of an edit's changes. A name core does not write is said by
     * {@see self::fieldLabel()}.
     *
     * @var list<string>
     *
     * @since  2.2.1
     */
    public const FIELDS = [
        'actor', 'actor_name', 'after', 'again', 'amount', 'amount_known', 'assigned_items', 'attempt', 'balance',
        'before', 'booked', 'carrier_name', 'changes', 'chargeback', 'claim', 'code', 'count', 'custom_unit_price_tax_incl',
        'customer_emailed', 'customer_note', 'deducted_quantity', 'delivered', 'delivery_date', 'discount_class', 'dispute',
        'doc_type', 'error', 'free_shipping', 'from',
        'gateway', 'grand_total_tax_excl', 'grand_total_tax_incl', 'held', 'id', 'id_address_delivery',
        'id_address_invoice', 'id_combination', 'id_dispute', 'id_document', 'id_item', 'id_payment',
        'id_payment_method', 'id_refund', 'id_refunded_payment', 'id_reversed_payment', 'id_shipment_method',
        'identified', 'initial_status', 'invoice_date', 'invoice_number', 'keys', 'kind', 'line', 'lines',
        'manual_discount_percent', 'manual_discount_scope', 'name', 'new_status', 'new_task', 'note', 'note_to_customer',
        'number',
        'old_status', 'original_bytes', 'outcome', 'payment', 'payment_amount', 'payment_method', 'payment_type',
        'persisted', 'previewed', 'price_command', 'processed_at', 'product', 'provider_amount', 'provider_currency',
        'provider_refund_id', 'quantity', 'reason', 'reconfigured', 'reference', 'refund_reason', 'refund_status',
        'refund_type', 'refunds_standing', 'refused', 'released_quantity', 'replaces', 'report_id', 'request_key',
        'resolution', 'resolved_report', 'restored_quantity', 'reversed', 'secure_key', 'sent', 'shipment_method_name',
        'shipped', 'shipping_charge_basis', 'shipping_cost_tax_excl', 'shipping_cost_tax_incl', 'shipping_tax_chain',
        'shipping_tax_mode', 'shipping_tax_parts', 'shipping_tax_rate', 'skipped', 'source', 'staff_decides', 'stands', 'state_after',
        'state_before', 'stated_amount',
        'stated_currency', 'status', 'stock_restored', 'strategy', 'taken_over', 'task', 'tax_rate', 'to', 'total_price_tax_incl',
        'totals_after', 'totals_before', 'tracking_number', 'transaction_id', 'transaction_status', 'truncated',
        'unencodable', 'unit', 'unit_price_tax_excl', 'unit_price_tax_incl', 'value_tax_excl', 'value_tax_incl', 'weight',
        'writer',
    ];

    /**
     * The line the History tab shows for one entry.
     *
     * @param object $entry A #__alfa_order_activity_log row: event, summary,
     *                      context (JSON), id_employee, employee_name.
     * @param object $order The order on screen: ->currency, its Currency at the
     *                      order's frozen scale, and ->items, its lines (->id,
     *                      ->name in the admin language).
     *
     * @return string Plain text; the caller escapes it.
     *
     * @since  2.1.0
     */
    public static function line(object $entry, object $order): string
    {
        $stored = (string) ($entry->summary ?? '');
        $raw = $entry->context ?? null;
        $context = \is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        if (!\is_array($context)) {
            return $stored;
        }

        try {
            $line = match ((string) ($entry->event ?? '')) {
                'document.issued' => self::document(context: $context),
                'payment.added' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_ADDED', context: $context, order: $order),
                'payment.refunded' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_REFUNDED', context: $context, order: $order),
                'payment.refund_reserved' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_REFUND_RESERVED', context: $context, order: $order),
                'payment.deleted' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_DELETED', context: $context, order: $order),
                'payment.charged_back' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_CHARGED_BACK', context: $context, order: $order, reference: 'id_refunded_payment'),
                'payment.refund_reversed' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_REFUND_REVERSED', context: $context, order: $order, reference: 'id_reversed_payment'),
                'payment.chargeback_reversed' => self::payment(key: 'COM_ALFA_ORDER_HISTORY_PAYMENT_CHARGEBACK_REVERSED', context: $context, order: $order, reference: 'id_reversed_payment'),
                'payment.refund_report_reconciled', 'payment.refund_report_dismissed' => self::reportResolved(context: $context, order: $order),
                'shipment.added' => self::shipmentAdded(context: $context, order: $order),
                'shipment.deleted' => self::shipmentDeleted(context: $context, order: $order),
                'shipment.edited' => self::said('COM_ALFA_ORDER_HISTORY_SHIPMENT_EDITED', self::id(value: $entry->entity_id ?? null), self::listed(self::changes(context: $context, order: $order))),
                'payment.edited' => self::said('COM_ALFA_ORDER_HISTORY_PAYMENT_EDITED', self::id(value: $entry->entity_id ?? null), self::listed(self::changes(context: $context, order: $order))),
                PaymentLedger::EVENT_REFUND_REEVALUATED => self::paymentReopened(context: $context, order: $order),
                PaymentLedger::EVENT_REFUND_UNRECONCILED => self::refundNotBooked(context: $context, order: $order),
                PaymentLedger::EVENT_REFUND_WORD_ADDED => self::refundWord(context: $context, order: $order),
                PaymentLedger::EVENT_REFUND_IDENTIFIED => self::said('COM_ALFA_ORDER_HISTORY_REFUND_IDENTIFIED', self::id(value: $context['id_refund'] ?? null), self::fact(context: $context, key: 'provider_refund_id'), self::fact(context: $context, key: 'request_key')),
                PaymentLedger::EVENT_REFUND_BEYOND_DECISION => self::refundBeyond(context: $context, order: $order),
                PaymentLedger::EVENT_REFUND_UNBOOKED_REPORTED => self::refundReported(context: $context, order: $order),
                PaymentLedger::EVENT_REFUND_ATTEMPT_FAILED => self::refundAttemptFailed(context: $context),
                'item.added' => self::product(key: 'COM_ALFA_ORDER_HISTORY_ITEM_ADDED', context: $context, entry: $entry, order: $order),
                'item.deleted' => ($context['stock_restored'] ?? false) === true ? self::product(key: 'COM_ALFA_ORDER_HISTORY_ITEM_DELETED', context: $context, entry: $entry, order: $order) : null,
                'item.edited' => self::productEdited(context: $context, entry: $entry, order: $order),
                'coupon.added' => self::said('COM_ALFA_ORDER_HISTORY_COUPON_ADDED', self::fact(context: $context, key: 'code'), self::couponGave(context: $context, order: $order)),
                'coupon.edited' => self::said('COM_ALFA_ORDER_HISTORY_COUPON_REPLACED', self::fact(context: $context, key: 'code'), self::fact(context: $context, key: 'replaces'), self::couponGave(context: $context, order: $order)),
                'coupon.deleted' => self::said('COM_ALFA_ORDER_HISTORY_COUPON_DELETED', self::fact(context: $context, key: 'code'), self::couponGave(context: $context, order: $order)),
                'document.voided' => self::said('COM_ALFA_ORDER_HISTORY_DOCUMENT_VOIDED', ...[...self::documentOf(id: $context['id_document'] ?? null), self::fact(context: $context, key: 'reason')]),
                'document.replaced' => self::said('COM_ALFA_ORDER_HISTORY_DOCUMENT_REPLACED', ...[...self::documentOf(id: $context['replaces'] ?? null), self::documentOf(id: $context['id_document'] ?? null)[1], self::fact(context: $context, key: 'reason')]),
                'document.credit_charges' => self::said('COM_ALFA_ORDER_HISTORY_CREDIT_CHARGES_SUMMARY', self::fact(context: $context, key: 'number'), self::fact(context: $context, key: 'corrected')),
                'downloads.granted' => self::said('COM_ALFA_ORDER_HISTORY_DOWNLOADS_GRANTED', self::id(value: $context['count'] ?? null)),
                'downloads.revoked' => self::said('COM_ALFA_ORDER_HISTORY_DOWNLOADS_REVOKED', self::id(value: $context['count'] ?? null)),
                'downloads.reconciled' => self::said('COM_ALFA_ORDER_HISTORY_DOWNLOADS_REDUCED', self::productName(lineId: $context['line'] ?? null, order: $order) ?? Text::_('COM_ALFA_ORDER_HISTORY_PRODUCT_GONE'), self::id(value: $context['count'] ?? null)),
                'stock.deducted', 'stock.reserved', 'stock.restored', 'stock.reconciled' => self::stockMoved(context: $context),
                'order.created' => self::said(($context['taken_over'] ?? false) === true ? 'COM_ALFA_ORDER_HISTORY_CREATED_TAKEN_OVER' : 'COM_ALFA_ORDER_HISTORY_CREATED', self::statusName(id: $context['initial_status'] ?? null)),
                'order.unpaid_exception' => \array_key_exists('balance', $context)
                    ? self::said('COM_ALFA_ORDER_HISTORY_UNPAID_ENTERED', self::statusName(id: $context['status'] ?? null), self::money(context: $context, key: 'balance', order: $order))
                    : self::said('COM_ALFA_ORDER_HISTORY_UNPAID_CREATED', self::statusName(id: $context['status'] ?? null)),
                'order.customer_changed' => self::customerCorrected(context: $context, order: $order),
                'order.status_changed' => self::statusChanged(context: $context, entry: $entry),
                'order.edited' => self::edited(context: $context, order: $order),
                'order.transition_refused' => self::statusRefused(context: $context, entry: $entry),
                'order.stock_failed' => self::stockNotMoved(context: $context),
                'order.email_sent', 'order.email_failed', 'order.email_held', 'order.email_resent', 'order.email_skipped', 'order.hook_failed',
                'order.hook_held', 'order.hook_rerun', 'order.task_resolved', 'order.automation_superseded', 'order.status_followup_failed',
                'dispute.recorded', 'dispute.reported', 'dispute.changed', 'dispute.evidence_sent', 'dispute.won', 'dispute.lost',
                'dispute.closed', 'dispute.reopened', 'dispute.waits', 'dispute.joined', 'dispute.separate', 'dispute.noted' => self::text(text: $context['text'] ?? null),
                'payment.callback_rejected' => self::callbackRejected(context: $context),
                default => null,
            };
        } catch (Throwable) {
            // A context this reader cannot use is a context without the facts.
            $line = null;
        }

        return $line ?? $stored;
    }

    /**
     * A sentence with its facts in their places.
     *
     * @param string $key The language key.
     * @param string|int|null ...$facts The facts, in words.
     *
     * @return string|null Null when one of them is not there.
     *
     * @since  3.0.0
     */
    private static function said(string $key, string|int|null ...$facts): ?string
    {
        return \in_array(null, $facts, true) ? null : Text::sprintf($key, ...$facts);
    }

    /**
     * What changed, as one list in the reader's language.
     *
     * @param list<string> $said Each change, in words.
     *
     * @return string|null Null when there is none.
     *
     * @since  3.0.0
     */
    private static function listed(array $said): ?string
    {
        return $said === [] ? null : StaffWords::items($said);
    }

    /**
     * The changes an edit's context keeps ({field: {from, to}}), each by its field's label and, where the value can be
     * said, from what to what. A field that follows from another one the edit changed is left to that one
     * ({@see self::FOLLOWS}); the Details box lists every field.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     * @param list<string>|null $byValue The fields said with their values; null = every field whose value can be said.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function changes(array $context, object $order, ?array $byValue = null): array
    {
        $said = [];

        foreach ($context as $field => $change) {
            $field = (string) $field;

            if (!\is_array($change) || !\array_key_exists('from', $change) || !\array_key_exists('to', $change) || \is_array($context[self::FOLLOWS[$field] ?? ''] ?? null)) {
                continue;
            }

            $label = isset(self::CHANGE_LABELS[$field]) ? Text::_(self::CHANGE_LABELS[$field]) : self::fieldLabel(name: $field);
            $valued = $byValue === null || \in_array($field, $byValue, true);
            $from = $valued ? self::value(field: $field, value: $change['from'], order: $order) : null;
            $to = $valued ? self::value(field: $field, value: $change['to'], order: $order) : null;
            // Two values that read alike (a change below the currency's decimals) say nothing: the label alone.
            $said[] = ($from === $to ? null : self::said('COM_ALFA_ORDER_HISTORY_CHANGE', $label, $from, $to)) ?? $label;
        }

        return $said;
    }

    /**
     * A field's value as an edit's line says it: money in the order's currency, a status, a method, a document and a
     * type by name, a date in the reader's time zone, "None" for an empty one.
     *
     * @param string $field The field's name in the stored context.
     * @param mixed $value The stored value.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the field's value is not for a line (a stored rule, a plugin's own field).
     *
     * @since  3.0.0
     */
    private static function value(string $field, mixed $value, object $order): ?string
    {
        if ($value === null || $value === '' || $value === [] || (str_starts_with($field, 'id_') && (int) $value === 0)) {
            return Text::_('COM_ALFA_ORDER_HISTORY_NAME_NONE');
        }

        if ($field === 'assigned_items') {
            return self::products(quantities: $value, order: $order);
        }

        if (!\is_scalar($value)) {
            return null;
        }

        $value = (string) $value;

        return match ($field) {
            'amount', 'shipping_cost_tax_incl', 'shipping_cost_tax_excl', 'total_price_tax_incl' => self::money(context: [$field => $value], key: $field, order: $order),
            'custom_unit_price_tax_incl' => self::unit(price: $value, order: $order, exact: true),
            'unit_price_tax_incl', 'unit_price_tax_excl' => self::unit(price: $value, order: $order),
            'tax_rate', 'shipping_tax_rate', 'manual_discount_percent' => is_numeric($value) ? AlfaHelper::percentDisplay(value: $value) : $value,
            'manual_discount_scope', 'payment_type', 'refund_type' => OrderLabels::historyFact(fact: $field, value: $value),
            'transaction_status', 'status' => OrderEvidence::statusName(status: $value),
            'id_payment_method' => (string) (AlfaHelper::getPaymentMethods()[(int) $value]->name ?? '#' . $value),
            'id_shipment_method' => (string) (AlfaHelper::getShipmentMethods()[(int) $value]->name ?? '#' . $value),
            'id_document' => trim(implode(' ', self::documentOf(id: $value))) ?: '#' . $value,
            'processed_at', 'shipped', 'delivered' => HTMLHelper::_('date', $value, Text::_('DATE_FORMAT_LC5')),
            'quantity', 'weight' => is_numeric($value) ? InventoryAvailabilityService::formatQuantity((float) $value) : $value,
            'name', 'email', 'payment_method', 'shipment_method_name', 'carrier_name', 'tracking_number', 'transaction_id', 'refund_reason', 'note' => $value,
            default => null,
        };
    }

    /**
     * A product added to the order or removed from it: its name, how many and the price of one.
     *
     * @param string $key The language key.
     * @param array $context The entry's context.
     * @param object $entry The stored entry: the order product it is about.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function product(string $key, array $context, object $entry, object $order): ?string
    {
        return self::said(
            $key,
            self::productName(lineId: $entry->entity_id ?? null, order: $order) ?? self::fact(context: $context, key: 'name'),
            self::id(value: $context['quantity'] ?? null),
            self::unit(price: $context['unit'] ?? $context['unit_price_tax_incl'] ?? null, order: $order, exact: isset($context['unit'])),
        );
    }

    /**
     * A product of the order that was edited: its name and what changed.
     *
     * @param array $context The entry's context.
     * @param object $entry The stored entry: the order product it is about.
     * @param object $order The order on screen.
     *
     * @return string|null Null when no name is at hand (an old entry whose product left the order) or nothing can be
     *                     said.
     *
     * @since  3.0.0
     */
    private static function productEdited(array $context, object $entry, object $order): ?string
    {
        $said = [];

        // New options are a new variant: said once.
        if (($context['reconfigured'] ?? false) === true) {
            unset($context['id_combination']);
            $said[] = self::fieldLabel(name: 'reconfigured');
        }

        if (!\in_array($context['price_command'] ?? 'leave', ['leave', 'set'], true)) {
            $said[] = Text::_('COM_ALFA_ORDER_HISTORY_ITEM_REPRICED');
        }

        return self::said(
            'COM_ALFA_ORDER_HISTORY_ITEM_EDITED',
            self::productName(lineId: $entry->entity_id ?? null, order: $order) ?? self::fact(context: $context, key: 'product'),
            self::listed([...self::changes(context: $context, order: $order), ...$said]),
        );
    }

    /**
     * The name the order holds for one of its products, in the administrator's language.
     *
     * @param mixed $lineId The order product.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the order no longer has it.
     *
     * @since  3.0.0
     */
    private static function productName(mixed $lineId, object $order): ?string
    {
        $lineId = self::id(value: $lineId);

        foreach ($lineId === null ? [] : (array) ($order->items ?? []) as $item) {
            if ((int) ($item->id ?? 0) === $lineId && (string) ($item->name ?? '') !== '') {
                return (string) $item->name;
            }
        }

        return null;
    }

    /**
     * What a parcel carries, each product by the name the order holds with how many of it.
     *
     * @param mixed $quantities The writer's own map, [order product => quantity in this parcel].
     * @param object $order The order on screen.
     *
     * @return string|null Null when it is not such a map, or names a product the order no longer has.
     *
     * @since  3.0.0
     */
    private static function products(mixed $quantities, object $order): ?string
    {
        $parts = [];

        foreach (\is_array($quantities) ? $quantities : [] as $lineId => $quantity) {
            $name = self::productName(lineId: $lineId, order: $order);
            $quantity = self::id(value: $quantity);

            if ($name === null || $quantity === null) {
                return null;
            }

            $parts[] = $name . ' x' . $quantity;
        }

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * The price of one, in the order's currency.
     *
     * @param mixed $price The stored price.
     * @param object $order The order on screen.
     * @param bool $exact Whether every decimal of it is said: a price staff set, the figure an entry was written with.
     *                    Any other stored price is said at the currency's decimals.
     *
     * @return string|null Null when there is no number or no currency.
     *
     * @since  3.0.0
     */
    private static function unit(mixed $price, object $order, bool $exact = false): ?string
    {
        $currency = $order->currency ?? null;

        return $currency instanceof Currency && is_numeric($price) ? $currency->formatStored(value: $price, auto: $exact) : null;
    }

    /**
     * What a coupon gives the order: an amount off, free shipping, or both.
     *
     * @param array $context The entry's context: value_tax_incl and free_shipping.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context states no amount, or an old entry's amount is zero without saying why.
     *
     * @since  3.0.0
     */
    private static function couponGave(array $context, object $order): ?string
    {
        $off = self::money(context: $context, key: 'value_tax_incl', order: $order);

        if ($off === null) {
            return null;
        }

        return self::listed(array_filter([
            (float) $context['value_tax_incl'] > 0 ? Text::sprintf('COM_ALFA_ORDER_HISTORY_COUPON_OFF', $off) : null,
            empty($context['free_shipping']) ? null : Text::_('COM_ALFA_ORDER_HISTORY_COUPON_FREE_SHIPPING'),
        ]));
    }

    /**
     * A document by its type's label and its number: an issued document keeps both for good.
     *
     * @param mixed $id The document.
     *
     * @return array{0: string|null, 1: string|null} Nulls when there is no such document, or it has no number.
     *
     * @since  3.0.0
     */
    private static function documentOf(mixed $id): array
    {
        static $documents = [];

        $id = self::id(value: $id);

        if ($id === null) {
            return [null, null];
        }

        if (!\array_key_exists($id, $documents)) {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $documents[$id] = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['doc_type', 'number_formatted']))
                    ->from($db->quoteName('#__alfa_documents'))
                    ->where($db->quoteName('id') . ' = ' . $id),
            )->loadObject();
        }

        $number = (string) ($documents[$id]->number_formatted ?? '');

        return $number === '' ? [null, null] : [DocumentHelper::typeLabel((string) $documents[$id]->doc_type), $number];
    }

    /**
     * A stock movement: for which status change, or to which status the stock was matched, and what moved.
     *
     * @param array $context The entry's context.
     *
     * @return string|null Null when the context names no status.
     *
     * @since  3.0.0
     */
    private static function stockMoved(array $context): ?string
    {
        $quantity = static fn (string $key): string => InventoryAvailabilityService::formatQuantity((float) $context[$key]);
        $status = static fn (mixed $one): ?string => \is_array($one) ? self::statusName(id: $one['id'] ?? null, recorded: (string) ($one['name'] ?? '')) : null;
        $moved = match (true) {
            isset($context['deducted_quantity']) => Text::sprintf('COM_ALFA_ORDER_HISTORY_STOCK_DEDUCTED', $quantity('deducted_quantity')),
            isset($context['restored_quantity'], $context['released_quantity']) => Text::sprintf('COM_ALFA_ORDER_HISTORY_STOCK_PUT_BACK', $quantity('restored_quantity'), $quantity('released_quantity')),
            default => Text::_('COM_ALFA_ORDER_HISTORY_STOCK_HELD'),
        };

        return isset($context['status'])
            ? self::said('COM_ALFA_ORDER_HISTORY_STOCK_MATCHED', $status($context['status']), $moved)
            : self::said('COM_ALFA_ORDER_HISTORY_STOCK_MOVED', $status($context['old_status'] ?? null), $status($context['new_status'] ?? null), $moved);
    }

    /**
     * A guest's name or e-mail address corrected on the order: what it was and what it is.
     *
     * @param array $context The entry's context: before and after, each with the name and the e-mail address.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks one.
     *
     * @since  3.0.0
     */
    private static function customerCorrected(array $context, object $order): ?string
    {
        $changes = [];

        foreach (['name', 'email'] as $field) {
            $from = $context['before'][$field] ?? null;
            $to = $context['after'][$field] ?? null;

            if ($from !== $to) {
                $changes[$field] = ['from' => $from, 'to' => $to];
            }
        }

        return self::said('COM_ALFA_ORDER_HISTORY_CUSTOMER_CHANGED', self::listed(self::changes(context: $changes, order: $order)));
    }

    /**
     * A payment set back to completed because a refund of it ended without returning money.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function paymentReopened(array $context, object $order): ?string
    {
        return self::said(
            'COM_ALFA_ORDER_HISTORY_REFUND_REEVALUATED',
            self::id(value: $context['id_payment'] ?? null),
            self::id(value: $context['id_refund'] ?? null),
            \is_string($context['refund_status'] ?? null) ? OrderEvidence::statusName(status: $context['refund_status']) : null,
            self::money(context: $context, key: 'refunds_standing', order: $order),
            self::money(context: $context, key: 'payment_amount', order: $order),
        );
    }

    /**
     * A refund of the payment provider that is not in the books: how much, why, and what ends it.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function refundNotBooked(array $context, object $order): ?string
    {
        $refundId = self::id(value: $context['id_refund'] ?? null);
        $facts = [$refundId, self::providerSaid(context: $context, order: $order, held: !empty($context['held'])), self::providerReference(context: $context)];
        // An entry an earlier version wrote keeps the reason in English alone: the Details box shows it.
        $why = NotificationText::unpack($context['refused'] ?? null);

        return self::beforeReport(
            line: $why instanceof NotificationText
                ? self::said('COM_ALFA_ORDER_HISTORY_REFUND_NOT_BOOKED_WHY', ...[...$facts, StaffWords::reason(NotificationText::read($why))])
                : self::said('COM_ALFA_ORDER_HISTORY_REFUND_NOT_BOOKED', ...$facts),
            report: PaymentLedger::REPORT_RESERVATION_PREFIX . $refundId,
        );
    }

    /**
     * A later word of the payment provider about a refund that waits for staff.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function refundWord(array $context, object $order): ?string
    {
        $refundId = self::id(value: $context['id_refund'] ?? null);

        return self::beforeReport(
            line: self::said(
                empty($context['again']) ? 'COM_ALFA_ORDER_HISTORY_REFUND_WORD' : 'COM_ALFA_ORDER_HISTORY_REFUND_WORD_AGAIN',
                $refundId,
                match ((string) ($context['kind'] ?? '')) {
                    PaymentLedger::STATUS_FAILED => Text::_('COM_ALFA_NOTIFY_KEPT_WORD_FAILED'),
                    PaymentLedger::STATUS_CANCELLED => Text::_('COM_ALFA_NOTIFY_KEPT_WORD_NOT_MADE'),
                    PaymentLedger::REPORT_STATUS_PENDING => self::providerSaid(context: $context, order: $order, held: true),
                    PaymentLedger::REPORT_STATUS_SETTLED => self::providerSaid(context: $context, order: $order, held: false),
                    default => null,
                },
                self::providerReference(context: $context),
            ),
            report: PaymentLedger::REPORT_RESERVATION_PREFIX . $refundId,
        );
    }

    /**
     * Money the payment provider returned beyond what staff had decided, as the notice of it says it.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function refundBeyond(array $context, object $order): ?string
    {
        $refundId = self::id(value: $context['id_refund'] ?? null);
        $reference = (string) ($context['provider_refund_id'] ?? '');

        return self::said(
            $reference === '' ? 'COM_ALFA_NOTIFY_REFUND_BEYOND_MSG' : 'COM_ALFA_NOTIFY_REFUND_BEYOND_MSG_REFERENCE',
            self::id(value: $context['id_payment'] ?? null),
            self::providerMoney(context: $context, order: $order),
            self::fact(context: $context, key: 'request_key'),
            ...($reference === '' ? [] : [$reference]),
            ...[empty($context['booked'])
                ? self::said('COM_ALFA_NOTIFY_REFUND_BEYOND_REFUSED', $refundId, PaymentLedger::REPORT_RESERVATION_PREFIX . $refundId)
                : self::said('COM_ALFA_NOTIFY_REFUND_BEYOND_BOOKED', $refundId)],
        );
    }

    /**
     * A refund the payment provider lists that the books do not hold.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function refundReported(array $context, object $order): ?string
    {
        $report = self::fact(context: $context, key: 'report_id');

        return $report === null ? null : self::beforeReport(
            line: self::said(
                'COM_ALFA_ORDER_HISTORY_REFUND_UNBOOKED_REPORTED',
                self::id(value: $context['id_payment'] ?? null),
                self::providerMoney(context: $context, order: $order),
                self::providerReference(context: $context),
            ),
            report: $report,
        );
    }

    /**
     * A refund the payment provider could not make: its amount stays reserved for the next try.
     *
     * @param array $context The entry's context.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  3.0.0
     */
    private static function refundAttemptFailed(array $context): ?string
    {
        $facts = [self::id(value: $context['id_refund'] ?? null), self::fact(context: $context, key: 'provider_refund_id'), self::fact(context: $context, key: 'request_key')];
        $reason = StaffWords::reason((string) ($context['reason'] ?? ''));

        return $reason === ''
            ? self::said('COM_ALFA_ORDER_HISTORY_REFUND_ATTEMPT_FAILED', ...$facts)
            : self::said('COM_ALFA_ORDER_HISTORY_REFUND_ATTEMPT_FAILED_WHY', ...[...$facts, $reason]);
    }

    /**
     * A line about a refund that waits for staff, with what it stops and what ends it.
     *
     * @param string|null $line The line.
     * @param string $report The report that lists the refund.
     *
     * @since  3.0.0
     */
    private static function beforeReport(?string $line, string $report): ?string
    {
        return $line === null ? null : $line . ' ' . Text::sprintf('COM_ALFA_ORDER_HISTORY_REFUND_BLOCKED', $report);
    }

    /**
     * What the payment provider says it did with an amount: it holds it, or it returned it.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     * @param bool $held Whether it holds it.
     *
     * @since  3.0.0
     */
    private static function providerSaid(array $context, object $order, bool $held): ?string
    {
        return self::said($held ? 'COM_ALFA_NOTIFY_KEPT_WORD_HOLDS' : 'COM_ALFA_NOTIFY_KEPT_WORD_SETTLED', self::providerMoney(context: $context, order: $order));
    }

    /**
     * The payment provider's own number of a refund, or that it gave none.
     *
     * @param array $context The entry's context.
     *
     * @since  3.0.0
     */
    private static function providerReference(array $context): string
    {
        return (string) ($context['provider_refund_id'] ?? '') !== '' ? (string) $context['provider_refund_id'] : Text::_('COM_ALFA_NOTIFY_NO_PROVIDER_ID');
    }

    /**
     * An amount as the payment provider states it: as admin money when it is in the order's currency, else with the
     * currency's code.
     *
     * @param array $context The entry's context: provider_amount and provider_currency.
     * @param object $order The order on screen.
     *
     * @return string|null Null when it states none.
     *
     * @since  3.0.0
     */
    private static function providerMoney(array $context, object $order): ?string
    {
        $currency = $order->currency ?? null;
        $code = (string) ($context['provider_currency'] ?? '');
        $money = $currency instanceof Currency && $currency->getCode() === $code ? self::money(context: $context, key: 'provider_amount', order: $order) : null;

        return $money ?? (trim((string) ($context['provider_amount'] ?? '') . ' ' . $code) ?: null);
    }

    /**
     * A document issued: its type's label and its number.
     *
     * @param array $context The entry's context.
     *
     * @return string|null Null when the context lacks either.
     *
     * @since  2.1.0
     */
    private static function document(array $context): ?string
    {
        $type = $context['doc_type'] ?? null;
        $number = $context['number'] ?? null;

        if (!\is_string($type) || $type === '' || !(\is_string($number) || \is_int($number)) || (string) $number === '') {
            return null;
        }

        return Text::sprintf('COM_ALFA_ORDER_HISTORY_DOCUMENT_ISSUED', DocumentHelper::typeLabel($type), (string) $number);
    }

    /**
     * A payment row's entry: its amount and its method, and the row it names.
     *
     * @param string $key The language key.
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     * @param string|null $reference The context key of the payment row the entry names, if any.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  2.1.0
     */
    private static function payment(string $key, array $context, object $order, ?string $reference = null): ?string
    {
        $amount = self::money(context: $context, key: 'amount', order: $order);
        $method = self::name(context: $context, key: 'payment_method');

        if ($amount === null || $method === null) {
            return null;
        }

        if ($reference === null) {
            return Text::sprintf($key, $amount, $method);
        }

        $id = self::id(value: $context[$reference] ?? null);

        return $id === null ? null : Text::sprintf($key, $amount, $method, $id);
    }

    /**
     * A refund the payment provider reports that staff resolved without booking one: which, how, and why.
     *
     * @param array $context The entry's context; with id_refund, the refund in the books it was found to be.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context names no report.
     *
     * @since  3.0.0
     */
    private static function reportResolved(array $context, object $order): ?string
    {
        $reference = self::name(context: $context, key: 'reference');

        if ($reference === null) {
            return null;
        }

        $amount = (string) self::providerMoney(context: $context, order: $order);
        $refundId = self::id(value: $context['id_refund'] ?? null);
        $reason = (string) ($context['reason'] ?? '');

        return $refundId !== null
            ? Text::sprintf('COM_ALFA_ORDER_HISTORY_PAYMENT_REPORT_RECONCILED', $reference, $amount, $refundId, $reason)
            : Text::sprintf('COM_ALFA_ORDER_HISTORY_PAYMENT_REPORT_DISMISSED', $reference, $amount, $reason);
    }

    /**
     * A shipment added: its charge, its method and what it carries.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact, or names a line the order no longer has.
     *
     * @since  2.1.0
     */
    private static function shipmentAdded(array $context, object $order): ?string
    {
        $cost = self::money(context: $context, key: 'shipping_cost_tax_incl', order: $order);
        $method = self::name(context: $context, key: 'shipment_method_name');
        $assigned = $context['assigned_items'] ?? [];

        if ($cost === null || $method === null || !\is_array($assigned)) {
            return null;
        }

        if ($assigned === []) {
            return Text::sprintf('COM_ALFA_ORDER_HISTORY_SHIPMENT_ADDED', $cost, $method);
        }

        return self::said('COM_ALFA_ORDER_HISTORY_SHIPMENT_ADDED_ITEMS', $cost, $method, self::products(quantities: $assigned, order: $order));
    }

    /**
     * A shipment deleted: its charge and its method.
     *
     * @param array $context The entry's context.
     * @param object $order The order on screen.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  2.1.0
     */
    private static function shipmentDeleted(array $context, object $order): ?string
    {
        $cost = self::money(context: $context, key: 'shipping_cost_tax_incl', order: $order);
        $method = self::name(context: $context, key: 'shipment_method_name');

        return $cost === null || $method === null ? null : Text::sprintf('COM_ALFA_ORDER_HISTORY_SHIPMENT_DELETED', $cost, $method);
    }

    /**
     * A status change: the two status names, who made it and its note; then the note to the customer, and whether
     * the customer was e-mailed about it when the record says so.
     *
     * @param array $context The entry's context.
     * @param object $entry The stored entry.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  2.1.0
     */
    private static function statusChanged(array $context, object $entry): ?string
    {
        $from = self::statusName(id: $context['old_status'] ?? null);
        $to = self::statusName(id: $context['new_status'] ?? null);
        $actor = self::actor(actor: $context['actor'] ?? null, entry: $entry);
        $note = $context['note'] ?? '';
        $customerNote = $context['note_to_customer'] ?? '';

        if ($from === null || $to === null || $actor === null || !\is_string($note) || !\is_string($customerNote)) {
            return null;
        }

        $line = $note === ''
            ? Text::sprintf('COM_ALFA_ORDER_HISTORY_STATUS_CHANGED', $from, $to, $actor)
            : Text::sprintf('COM_ALFA_ORDER_HISTORY_STATUS_CHANGED_NOTE', $from, $to, $actor, $note);

        if ($customerNote !== '') {
            $line .= ' ' . Text::sprintf('COM_ALFA_ORDER_HISTORY_STATUS_NOTE_TO_CUSTOMER', $customerNote);
        }

        if (\is_bool($context['customer_emailed'] ?? null)) {
            $line .= ' ' . Text::_($context['customer_emailed'] ? 'COM_ALFA_ORDER_HISTORY_CUSTOMER_EMAILED' : 'COM_ALFA_ORDER_HISTORY_CUSTOMER_NOT_EMAILED');
        }

        return $line;
    }

    /**
     * An edit of the order. One whose one change is the internal note says the note as saved, or that it was cleared;
     * any other names what changed, a method with its names (the notes, the addresses and the customer's fields are
     * read in the Details box).
     *
     * @param array $context The entry's context: each changed field with its from and to.
     * @param object $order The order on screen.
     *
     * @return string|null Null when no change is readable.
     *
     * @since  3.0.0
     */
    private static function edited(array $context, object $order): ?string
    {
        if (array_keys($context) !== ['note'] || !\is_array($context['note']) || !\is_string($context['note']['to'] ?? null)) {
            return self::said('COM_ALFA_ORDER_HISTORY_EDITED', self::listed(self::changes(context: $context, order: $order, byValue: ['id_payment_method', 'id_shipment_method'])));
        }

        $to = trim($context['note']['to']);

        return $to === ''
            ? Text::_('COM_ALFA_ORDER_HISTORY_INTERNAL_NOTE_CLEARED')
            : Text::sprintf('COM_ALFA_ORDER_HISTORY_INTERNAL_NOTE_SAVED', $to);
    }

    /**
     * A sentence an entry keeps as a language key with its parameters: each parameter a literal or a sentence of its
     * own (the task a record names), translated in the administrator's language.
     *
     * @param mixed $text The context's text: {key, args}.
     * @param int $depth How deep in a sentence this one is.
     *
     * @return string|null Null when it is not a sentence the loaded languages can say.
     *
     * @since  2.1.4
     */
    private static function text(mixed $text, int $depth = 0): ?string
    {
        $key = \is_array($text) ? ($text['key'] ?? null) : null;

        if ($depth > 2 || !\is_string($key) || preg_match('/^COM_ALFA_[A-Z0-9_]+$/', $key) !== 1
            || !Factory::getApplication()->getLanguage()->hasKey($key) || !\is_array($text['args'] ?? null)) {
            return null;
        }

        $args = [];

        foreach ($text['args'] as $arg) {
            // A status is stored by its id and said by its name; recipients by their units and times, said in the
            // reader's time zone. Any other array is a text of its own.
            if (\is_int($arg) && \in_array($key, self::STATUS_PIECES, true)) {
                $arg = ['status' => $arg];
            }

            if (\is_array($arg) && \array_key_exists('status', $arg)) {
                $arg = self::statusName(id: $arg['status']) ?? '#' . (int) $arg['status'];
            } elseif (\is_array($arg) && \is_array($arg['recipients'] ?? null)) {
                $arg = self::recipients(sent: $arg['recipients']);
            } elseif (\is_array($arg)) {
                $arg = self::text(text: $arg, depth: $depth + 1);
            }

            if (!\is_string($arg) && !\is_int($arg) && !\is_float($arg)) {
                return null;
            }

            $args[] = $arg;
        }

        return Text::sprintf($key, ...$args);
    }

    /**
     * The recipients an e-mail reached, for a History line: the customer and the shop by their addresses, each with the
     * time it was handed over in the reader's time zone; a unit of another kind as it was recorded.
     *
     * @param array $sent The units sent: [['unit' => 'customer:address', 'at' => UTC time], ...].
     *
     * @since  2.2.0
     */
    private static function recipients(array $sent): string
    {
        $said = array_map(static function (mixed $one): string {
            $unit = \is_array($one) ? (string) ($one['unit'] ?? '') : '';
            $at = \is_array($one) && (string) ($one['at'] ?? '') !== '' ? HTMLHelper::_('date', substr((string) $one['at'], 0, 19), 'H:i') : '';
            [$kind, $address] = str_contains($unit, ':') ? explode(':', $unit, 2) : ['', $unit];

            return match ($kind) {
                'customer' => Text::sprintf('COM_ALFA_ORDER_TASK_RECIPIENT_CUSTOMER', $address, $at),
                'admin' => Text::sprintf('COM_ALFA_ORDER_TASK_RECIPIENT_ADMIN', $address, $at),
                default => $unit,
            };
        }, array_values($sent));

        // The last two joined by the language's "and", any before them by commas.
        $last = array_pop($said);

        return $said === [] ? (string) $last : Text::sprintf('COM_ALFA_ORDER_TASK_RECIPIENTS_AND', implode(', ', $said), (string) $last);
    }

    /**
     * The fields of an entry's stored context as its Details box lists them, in its order: the record of the line's
     * sentence and the handler's name left out (the line above is their reading). Each field is named by its label
     * ({@see self::fieldLabel()}) and says its value ({@see self::fieldValue()}).
     *
     * @param array $context The entry's context.
     * @param string $event The entry's event.
     *
     * @return list<array{0: string, 1: string}> Each field's label and what it says.
     *
     * @since  2.2.0
     */
    public static function details(array $context, string $event = ''): array
    {
        $fields = [];

        foreach ($context as $name => $value) {
            $name = (string) $name;

            if ($name === 'text' || $name === 'handler') {
                continue;
            }

            $fields[] = [self::fieldLabel(name: $name), self::fieldValue(name: $name, value: $value, event: $event)];
        }

        return $fields;
    }

    /**
     * What a field of an entry's stored context says in the Details box and in the table of an edit's changes: a code
     * of core by its label ({@see OrderLabels::historyFact()}), an order status, a document's type, a payment plugin
     * and who wrote it by name, the task by its number, the recipients through the line's own phrases, a text kept for
     * its readers ({@see NotificationText::pack()}) in the reader's language. The facts an entry of core stores as a
     * group are said part by part ({@see self::group()}). Any other value as stored.
     *
     * @param string $name The field's name in the stored context.
     * @param mixed $value The stored value.
     * @param string $event The entry's event: an order's own names a status by its number, and a product is added at
     *                      today's price where an edit leaves its price.
     *
     * @since  3.0.0
     */
    public static function fieldValue(string $name, mixed $value, string $event = ''): string
    {
        [$about, $what] = explode('.', $event, 2) + [1 => ''];
        $core = \in_array($what, self::EVENTS[$about] ?? [], true);

        if (\is_array($value)) {
            return match (true) {
                $name === 'sent' => self::recipients(sent: $value),
                $name === 'keys' && array_filter($value, \is_string(...)) === $value => StaffWords::items(items: array_map(self::fieldLabel(...), $value)),
                isset($value['nt']) => NotificationText::read(NotificationText::unpack($value)),
                default => ($core ? self::group(name: $name, value: $value, event: $event) : null) ?? (string) json_encode($value),
            };
        }

        $stored = (string) $value;

        return match (true) {
            \is_bool($value), \in_array($name, self::FLAGS, true) && \in_array($stored, ['0', '1'], true) => Text::_((bool) $value ? 'JYES' : 'JNO'),
            $name === 'task' && is_numeric($value) => Text::sprintf('COM_ALFA_ORDER_HISTORY_DETAIL_TASK', (int) $value),
            $name === 'actor', $name === 'writer' => self::actor(actor: $value, entry: (object) []) ?? $stored,
            $name === 'doc_type' && $stored !== '' => DocumentHelper::typeLabel($stored),
            $name === 'gateway' && preg_match('/^[a-z0-9_-]+$/', $stored) === 1 => AlfaPluginHelper::get()->name(PluginId::from('alfa-payments', $stored)),
            str_starts_with($event, 'order.') && \in_array($name, self::STATUS_NUMBERS, true) => self::statusName(id: $value) ?? $stored,
            // A product is added at today's price where an edit leaves the price as it is.
            $event === 'item.added' && $name === 'price_command' && $stored === 'leave' => Text::_('COM_ALFA_ORDER_ITEM_PRICE_LEAVE_NEW'),
            default => OrderLabels::historyFact(fact: $name, value: $stored, core: $core),
        };
    }

    /**
     * Facts that an entry of core stores as a group: each part by its label and what it says, a change from what to
     * what, an order status by its name with the claim it makes on the stock, a list of plain values joined. A group in
     * it is said the same way, one in that one as stored.
     *
     * @param string $name The group's name in the stored context.
     * @param array $value The stored group.
     * @param string $event The entry's event.
     * @param bool $inner Whether the group is in another one.
     *
     * @return string|null Null when no part of it has a label (a stored rule, quantities by a product's number).
     *
     * @since  3.0.0
     */
    private static function group(string $name, array $value, string $event, bool $inner = false): ?string
    {
        $said = static fn (string $part, mixed $one): string => match (true) {
            $one === null || $one === '' => Text::_('COM_ALFA_ORDER_HISTORY_NAME_NONE'),
            !\is_array($one) => self::fieldValue(name: $part, value: $one, event: $event),
            default => ($inner ? null : self::group(name: $part, value: $one, event: $event, inner: true)) ?? (string) json_encode($one),
        };

        if ($value !== [] && array_is_list($value)) {
            return array_filter($value, \is_array(...)) === [] ? StaffWords::items(items: array_map(static fn (mixed $one): string => $said($name, $one), $value)) : null;
        }

        $status = isset($value['id'], $value['claim']) ? self::statusName(id: $value['id'], recorded: (string) ($value['name'] ?? '')) : null;
        $parts = $status === null ? [] : [$status];
        $labelled = false;

        foreach ($status === null ? $value : ['claim' => $value['claim']] as $part => $one) {
            $part = (string) $part;
            $label = self::fieldLabel(name: $part);
            $labelled = $labelled || $label !== $part;
            $parts[] = \is_array($one) && \array_key_exists('from', $one) && \array_key_exists('to', $one)
                ? Text::sprintf('COM_ALFA_ORDER_HISTORY_CHANGE', $label, $said($part, $one['from']), $said($part, $one['to']))
                : Text::sprintf('COM_ALFA_CART_DETAIL_SELECTION', $label, $said($part, $one));
        }

        return $labelled ? StaffWords::items(items: $parts) : null;
    }

    /**
     * A field of an entry's stored context by its label in the reader's language ({@see self::FIELDS}); one of the
     * shop's customer fields by the label the shop gave it; any other, a plugin's own, as stored.
     *
     * @param string $name The field's name in the stored context.
     *
     * @since  2.2.1
     */
    public static function fieldLabel(string $name): string
    {
        return \in_array($name, self::FIELDS, true) ? Text::_('COM_ALFA_ORDER_HISTORY_FIELD_' . strtoupper($name)) : (self::customerFieldLabels()[$name] ?? $name);
    }

    /**
     * The shop's customer fields by the labels it gave them, in the reader's language, read once per request.
     *
     * @return array<string, string> Field name => label.
     *
     * @since  3.0.0
     */
    private static function customerFieldLabels(): array
    {
        static $labels = null;

        if ($labels === null) {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $query = $db->getQuery(true)
                ->select($db->quoteName('a.field_name'))
                ->from($db->quoteName('#__alfa_form_fields', 'a'));
            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $query,
                mainAlias:         'a',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_form_fields',
                langPrimaryColumn: 'id_formfield',
                fields:            ['name', 'field_label'],
            );
            $labels = [];

            foreach ($db->setQuery($query)->loadObjectList() ?: [] as $field) {
                $labels[(string) $field->field_name] = trim((string) ($field->field_label ?? '')) ?: trim((string) ($field->name ?? '')) ?: (string) $field->field_name;
            }
        }

        return $labels;
    }

    /**
     * A provider's late update rejected because staff had moved its payment attempt to Standard: the plugin by
     * the name Extensions: Plugins shows, the attempt and the provider's reference. The stored English summary stays the
     * record.
     *
     * @param array $context The entry's context: attempt, gateway (the plugin's element), reference.
     *
     * @since  2.2.0
     */
    private static function callbackRejected(array $context): ?string
    {
        $gateway = (string) ($context['gateway'] ?? '');

        if ($gateway === '') {
            return null;
        }

        $reference = (string) ($context['reference'] ?? '');

        return Text::sprintf(
            'COM_ALFA_ORDER_HISTORY_CALLBACK_REJECTED',
            AlfaPluginHelper::get()->storedName('alfa-payments', $gateway),
            (int) ($context['attempt'] ?? 0),
            $reference !== '' ? $reference : '-',
        );
    }

    /**
     * A status change that was refused: the two status names, who asked and why (a text kept for its readers,
     * {@see NotificationText::pack()}, or the words an earlier version kept).
     *
     * @param array $context The entry's context.
     * @param object $entry The stored entry.
     *
     * @return string|null Null when the context lacks a fact.
     *
     * @since  2.1.0
     */
    private static function statusRefused(array $context, object $entry): ?string
    {
        $from = self::statusName(id: $context['from'] ?? null);
        $to = self::statusName(id: $context['to'] ?? null);
        $actor = self::actor(actor: $context['actor'] ?? null, entry: $entry);
        $reason = NotificationText::read(NotificationText::unpack($context['reason'] ?? null));

        if ($from === null || $to === null || $actor === null || $reason === '') {
            return null;
        }

        return Text::sprintf('COM_ALFA_ORDER_HISTORY_STATUS_REFUSED', $from, $to, $actor, StaffWords::reason($reason));
    }

    /**
     * A status change whose stock movement was not made: the two status names, why, and what brings the movement.
     *
     * @param array $context The entry's context.
     *
     * @return string|null Null when the context lacks a fact, or keeps the reason as an earlier version wrote it.
     *
     * @since  3.0.0
     */
    private static function stockNotMoved(array $context): ?string
    {
        $from = self::statusName(id: $context['from'] ?? null);
        $to = self::statusName(id: $context['to'] ?? null);
        $why = NotificationText::unpack($context['error'] ?? null);

        if ($from === null || $to === null || !$why instanceof NotificationText) {
            return null;
        }

        return Text::sprintf(match (true) {
            ($context['staff_decides'] ?? false) === true => 'COM_ALFA_ORDER_HISTORY_STOCK_PLUGIN_REFUSED',
            ($context['refused'] ?? false) === true => 'COM_ALFA_ORDER_HISTORY_STOCK_REFUSED',
            default => 'COM_ALFA_ORDER_HISTORY_STOCK_OWED',
        }, $from, $to, NotificationText::read($why));
    }

    /**
     * An amount of the context in the order's currency, as admin money is shown.
     *
     * @param array $context The entry's context.
     * @param string $key The amount's key.
     * @param object $order The order on screen.
     *
     * @return string|null Null when there is no number or no currency.
     *
     * @since  2.1.0
     */
    private static function money(array $context, string $key, object $order): ?string
    {
        $currency = $order->currency ?? null;
        $amount = $context[$key] ?? null;

        if (!$currency instanceof Currency || !(\is_int($amount) || \is_float($amount) || (\is_string($amount) && is_numeric($amount)))) {
            return null;
        }

        return Money::of($amount, $currency)->format();
    }

    /**
     * A name the context states; "None" when it states an empty one.
     *
     * @param array $context The entry's context.
     * @param string $key The name's key.
     *
     * @return string|null Null when the context states none.
     *
     * @since  2.1.0
     */
    private static function name(array $context, string $key): ?string
    {
        $name = $context[$key] ?? null;

        if (!\is_string($name)) {
            return null;
        }

        return $name !== '' ? $name : Text::_('COM_ALFA_ORDER_HISTORY_NAME_NONE');
    }

    /**
     * A fact the context states in words or digits (a code, a document's number, a reason).
     *
     * @param array $context The entry's context.
     * @param string $key The fact's key.
     *
     * @return string|null Null when the context states none.
     *
     * @since  3.0.0
     */
    private static function fact(array $context, string $key): ?string
    {
        $fact = $context[$key] ?? null;

        return (\is_string($fact) || \is_int($fact)) && trim((string) $fact) !== '' ? trim((string) $fact) : null;
    }

    /**
     * A positive whole number the context states (a row id, a quantity).
     *
     * @param mixed $value The stated value.
     *
     * @return int|null Null when it is not one.
     *
     * @since  2.1.0
     */
    private static function id(mixed $value): ?int
    {
        if (\is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return \is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * An order status by its name in the admin language; once the shop no longer has it, by the name the entry was
     * written with, or by its number.
     *
     * @param mixed $id The stated status id.
     * @param string $recorded The name the entry keeps; '' = none.
     *
     * @return string|null Null when the context states none.
     *
     * @since  2.1.0
     */
    private static function statusName(mixed $id, string $recorded = ''): ?string
    {
        $id = self::id(value: $id);

        if ($id === null) {
            return null;
        }

        return $recorded !== '' && !isset(AlfaHelper::getOrderStatuses()[$id]) ? $recorded : OrderStatusHelper::name($id);
    }

    /**
     * Who made a change, as the writer named it: "plugin:<element>" or "user:<id>".
     *
     * @param mixed $actor The stated actor.
     * @param object $entry The stored entry: its user snapshot names the user when it is the same one.
     *
     * @return string|null Null for another form, or a user who no longer exists.
     *
     * @since  2.1.0
     */
    private static function actor(mixed $actor, object $entry): ?string
    {
        if (!\is_string($actor) || preg_match('/^(plugin|user):(.+)$/', $actor, $m) !== 1) {
            return null;
        }

        if ($m[1] === 'plugin') {
            return Text::sprintf('COM_ALFA_ORDER_HISTORY_ACTOR_PLUGIN', $m[2]);
        }

        if (!ctype_digit($m[2])) {
            return null;
        }

        $userId = (int) $m[2];

        if ($userId === 0) {
            return Text::_('COM_ALFA_ORDER_HISTORY_ACTOR_SYSTEM');
        }

        // The entry's own snapshot when it names the same user, as recorded.
        if ((int) ($entry->id_employee ?? 0) === $userId && (string) ($entry->employee_name ?? '') !== '') {
            return (string) $entry->employee_name;
        }

        return self::userName(userId: $userId);
    }

    /**
     * A user's name, read once per request; null when there is no such user.
     *
     * Read from the users table rather than loaded as a User: loading a user
     * who no longer exists raises a message on the page.
     *
     * @param int $userId The user id.
     *
     * @return string|null The name, or null.
     *
     * @since  2.1.0
     */
    private static function userName(int $userId): ?string
    {
        static $names = [];

        if (!\array_key_exists($userId, $names)) {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $name = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('name'))
                    ->from($db->quoteName('#__users'))
                    ->where($db->quoteName('id') . ' = ' . $userId),
            )->loadResult();

            $names[$userId] = \is_string($name) && $name !== '' ? $name : null;
        }

        return $names[$userId];
    }
}

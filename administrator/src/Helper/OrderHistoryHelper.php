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
 * (Money::format()), a document by its type's label and its number, a status
 * change by the status names and who made it, the record of an order's task
 * (an e-mail, a plugin reaction, a task resolved) by the sentence its context
 * keeps as a language key with its parameters. Where the context lacks
 * a fact the line needs (an old row, another writer's row, a status or a user
 * that no longer exists, a key the loaded languages do not have), the stored
 * summary is shown as it was written.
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
     * The field names core writes into an order's history record (its own fields and the activity
     * writer's own record of details it could not keep whole: unencodable, truncated, original_bytes, keys), each said
     * in the reader's language by its key COM_ALFA_ORDER_HISTORY_FIELD_<NAME> wherever the record's fields are listed:
     * the Details box and the table of an edit's changes. A name core does not write, a plugin's own, is shown
     * as stored.
     *
     * @var list<string>
     *
     * @since  2.2.1
     */
    public const FIELDS = [
        'actor', 'actor_name', 'after', 'again', 'amount', 'amount_known', 'assigned_items', 'attempt', 'balance',
        'before', 'booked', 'carrier_name', 'changes', 'chargeback', 'claim', 'count', 'custom_unit_price_tax_incl',
        'customer_emailed', 'customer_note', 'deducted_quantity', 'delivered', 'delivery_date', 'dispute', 'doc_type',
        'error', 'from',
        'gateway', 'grand_total_tax_excl', 'grand_total_tax_incl', 'held', 'id', 'id_address_delivery',
        'id_address_invoice', 'id_combination', 'id_dispute', 'id_document', 'id_item', 'id_payment',
        'id_payment_method', 'id_refund', 'id_refunded_payment', 'id_reversed_payment', 'id_shipment_method',
        'identified', 'initial_status', 'invoice_date', 'invoice_number', 'keys', 'kind', 'line', 'lines',
        'manual_discount_percent', 'manual_discount_scope', 'name', 'new_status', 'new_task', 'note', 'note_to_customer',
        'number',
        'old_status', 'original_bytes', 'outcome', 'payment', 'payment_amount', 'payment_method', 'payment_type',
        'persisted', 'previewed', 'price_command', 'processed_at', 'provider_amount', 'provider_currency',
        'provider_refund_id', 'quantity', 'reason', 'reconfigured', 'reference', 'refund_reason', 'refund_status',
        'refund_type', 'refunds_standing', 'refused', 'released_quantity', 'replaces', 'report_id', 'request_key',
        'resolution', 'resolved_report', 'restored_quantity', 'reversed', 'secure_key', 'sent', 'shipment_method_name',
        'shipped', 'shipping_charge_basis', 'shipping_cost_tax_excl', 'shipping_cost_tax_incl', 'shipping_tax_chain',
        'shipping_tax_mode', 'shipping_tax_parts', 'shipping_tax_rate', 'source', 'staff_decides', 'stands', 'state_after',
        'state_before', 'stated_amount',
        'stated_currency', 'status', 'stock_restored', 'strategy', 'task', 'tax_rate', 'to', 'total_price_tax_incl',
        'totals_after', 'totals_before', 'tracking_number', 'transaction_id', 'transaction_status', 'truncated',
        'unencodable', 'unit_price_tax_excl', 'unit_price_tax_incl', 'weight', 'writer',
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
                'payment.refund_report_reconciled', 'payment.refund_report_dismissed' => self::reportResolved(context: $context),
                'shipment.added' => self::shipmentAdded(context: $context, order: $order),
                'shipment.deleted' => self::shipmentDeleted(context: $context, order: $order),
                'order.status_changed' => self::statusChanged(context: $context, entry: $entry),
                'order.edited' => self::edited(context: $context),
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
     *
     * @return string|null Null when the context names no report.
     *
     * @since  3.0.0
     */
    private static function reportResolved(array $context): ?string
    {
        $reference = self::name(context: $context, key: 'reference');

        if ($reference === null) {
            return null;
        }

        $amount = trim((string) ($context['provider_amount'] ?? '') . ' ' . (string) ($context['provider_currency'] ?? ''));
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

        // The writer's own map, [line id => quantity in this parcel]; the
        // names are the lines' frozen names in the admin language.
        $names = [];

        foreach ((array) ($order->items ?? []) as $item) {
            $names[(int) ($item->id ?? 0)] = (string) ($item->name ?? '');
        }

        $parts = [];

        foreach ($assigned as $lineId => $quantity) {
            $quantity = self::id(value: $quantity);

            if (!\is_int($lineId) || ($names[$lineId] ?? '') === '' || $quantity === null) {
                return null;
            }

            $parts[] = $names[$lineId] . ' x' . $quantity;
        }

        return Text::sprintf('COM_ALFA_ORDER_HISTORY_SHIPMENT_ADDED_ITEMS', $cost, $method, implode(', ', $parts));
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
     * An edit of the order whose one change is the internal note: the note as saved, or that it was cleared. Any
     * other edit keeps its stored summary (the Details box lists each change).
     *
     * @param array $context The entry's context: each changed field with its from and to.
     *
     * @return string|null Null when the edit changed anything else, or the note's change is not readable.
     *
     * @since  3.0.0
     */
    private static function edited(array $context): ?string
    {
        if (array_keys($context) !== ['note'] || !\is_array($context['note']) || !\is_string($context['note']['to'] ?? null)) {
            return null;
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
     * sentence and the handler's name left out (the line above is their reading), the task by its number, the
     * recipients through the line's own phrases, a gateway by the name Extensions: Plugins shows, a text kept for its
     * readers ({@see NotificationText::pack()}) in the reader's language; any other field as stored. Each field is
     * named by its label ({@see self::fieldLabel()}).
     *
     * @param array $context The entry's context.
     *
     * @return list<array{0: string, 1: string}> Each field's label and what it says.
     *
     * @since  2.2.0
     */
    public static function details(array $context): array
    {
        $fields = [];

        foreach ($context as $name => $value) {
            $name = (string) $name;

            if ($name === 'text' || $name === 'handler') {
                continue;
            }

            $fields[] = [self::fieldLabel(name: $name), match (true) {
                \is_bool($value) => Text::_($value ? 'JYES' : 'JNO'),
                $name === 'task' && is_numeric($value) => Text::sprintf('COM_ALFA_ORDER_HISTORY_DETAIL_TASK', (int) $value),
                $name === 'sent' && \is_array($value) => self::recipients(sent: $value),
                \is_array($value) && isset($value['nt']) => NotificationText::read(NotificationText::unpack($value)),
                $name === 'gateway' && \is_string($value) && preg_match('/^[a-z0-9_-]+$/', $value) === 1 => AlfaPluginHelper::get()->name(PluginId::from('alfa-payments', $value)),
                \is_array($value) => (string) json_encode($value),
                default => (string) $value,
            }];
        }

        return $fields;
    }

    /**
     * A field of an entry's stored context by its label in the reader's language ({@see self::FIELDS}); a field core
     * does not write, a plugin's own, as stored.
     *
     * @param string $name The field's name in the stored context.
     *
     * @since  2.2.1
     */
    public static function fieldLabel(string $name): string
    {
        return \in_array($name, self::FIELDS, true) ? Text::_('COM_ALFA_ORDER_HISTORY_FIELD_' . strtoupper($name)) : $name;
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
     * An order status by its name in the admin language.
     *
     * @param mixed $id The stated status id.
     *
     * @return string|null Null when the shop no longer has it.
     *
     * @since  2.1.0
     */
    private static function statusName(mixed $id): ?string
    {
        $id = self::id(value: $id);
        $name = $id === null ? '' : (string) (AlfaHelper::getOrderStatuses()[$id]->name ?? '');

        return $name !== '' ? $name : null;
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

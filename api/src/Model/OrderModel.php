<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Model\OrderModel as AdminOrderModel;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\LineChoices;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCoupons;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFulfillment;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderPartRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderSource;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxPart;

/**
 * API Order model: the admin model with the edit-view enrichment mapped to
 * the same scalar attribute names the orders LIST route exposes.
 *
 * Admin getItem() wraps every total in Money objects under edit-view names
 * (total_products_tax_incl, total_paid_tax_incl = the grand total, ...) which
 * the JSON:API serializer cannot render; this model's REST answer,
 * getApiItem(), flattens them so a single order reads exactly like a list row,
 * plus item-only detail. getItem() stays the administrator's: the save, its
 * change history and every other method of the order model read the order as
 * the order screen loads it.
 *
 * @since  2.0.0
 */
class OrderModel extends AdminOrderModel implements AnswersItem
{
    use ProjectsMoney;

    /**
     * An order created through the API takes the source its client names (its channel, for example base), checked by
     * {@see OrderSource::ofClient()}, and is api when the client names none.
     *
     * The parent writes 'admin' for its own form controller; this class IS the
     * API client, so overriding here needs no application probe and no change
     * to forms/order.xml.
     *
     * @param array $data The creation's validated data.
     *
     * @throws OrderPartRefusedException When the source sent is not in its shape, or is one core writes for its own
     *                                   orders.
     *
     * @since  2.0.0
     */
    protected function newOrderSource(array $data): string
    {
        return OrderSource::ofClient(value: $data['source'] ?? null);
    }

    /**
     * A PATCH changes what it sends: a detail field it leaves out keeps its value. Without this the details a
     * PATCH sent replaced the order's delivery record whole, so a city sent alone left a record with only the city, and
     * a guest order whose name was sent without the e-mail lost its customer e-mail.
     *
     * @since  3.0.0
     */
    protected function keepsOmittedDetails(): bool
    {
        return true;
    }

    /**
     * The order as the REST API answers it: API-consumable scalar totals and status names.
     *
     * @param int|null $pk The record id.
     *
     * @return mixed Object on success, false on failure.
     *
     * @throws OrderCurrencyException When the order names no currency. The
     *                                route that reads one order answers it
     *                                with {@see self::getItemWithoutCurrency()};
     *                                every write is refused.
     *
     * @since  2.0.0
     */
    public function getApiItem($pk = null)
    {
        $item = $this->getItem($pk);

        if (!$item || empty($item->id)) {
            return $item;
        }

        $currency = $item->currency_data ?? null;
        $currency = $currency instanceof Currency ? $currency : null;

        // The order's totals as the exact sums of its stored rows, the same
        // figures the edit view shows, read without a float: an order at eight
        // places can state more digits than a float holds.
        $totals = OrderTotalHelper::getExactBreakdown(orderId: (int) $item->id);

        // The same facts the admin list, the edit view and the totals card
        // read, derived from that grand total. This route used to run its own
        // ladder, comparing refunds against the order total instead of what is
        // still held, so an order overpaid and then partly refunded reported
        // 'refunded' here while the back office said 'partially_refunded'.
        $facts = $currency === null
            ? null
            : OrderFacts::forOrder((int) $item->id, Money::of($totals->grand_total_tax_incl, $currency));

        return $this->project(
            item:     $item,
            currency: $currency,
            // The list route's names. The grand total is items + shipping +
            // contributions - discounts.
            figures:  [
                'order_total' => $totals->grand_total_tax_incl,
                'order_total_tax_excl' => $totals->grand_total_tax_excl,
                'items_total' => $totals->items_tax_incl,
                'shipping_total' => $totals->shipping_tax_incl,
                'discount_total' => $totals->discount_tax_incl,
                'contributions_total' => $totals->contributions_tax_incl,
                'total_paid_real' => $facts?->money->paid_real,
                'total_refunded_real' => $facts?->money->refunded_real,
            ],
            facts:    $facts,
        );
    }

    /**
     * An order that names no currency, as the route that reads one order
     * answers it.
     *
     * The back-office screen still opens such an order, and a client reading
     * it is told what is stored rather than refused: `currency` is null, every
     * money value carries the stored number and the notice where its
     * formatted amount would be, and there is no payment state, which cannot
     * be derived without a currency. Nothing is formatted in another
     * currency.
     *
     * @param int $orderId The order.
     *
     * @return object|false The order, or false when there is no such order.
     *
     * @since  2.0.0
     */
    public function getItemWithoutCurrency(int $orderId): object|false
    {
        $item = $this->getItemWithoutMoney($orderId);

        if ($item === null) {
            return false;
        }

        $totals = OrderTotalHelper::getExactBreakdown(orderId: $orderId);

        return $this->project(
            item:     $item,
            currency: null,
            figures:  [
                'order_total' => $totals->grand_total_tax_incl,
                'order_total_tax_excl' => $totals->grand_total_tax_excl,
                'items_total' => $totals->items_tax_incl,
                'shipping_total' => $totals->shipping_tax_incl,
                'discount_total' => $totals->discount_tax_incl,
                'contributions_total' => $totals->contributions_tax_incl,
                'total_paid_real' => null,
                'total_refunded_real' => null,
            ],
            facts:    null,
        );
    }

    /**
     * The loaded order, as the route answers it.
     *
     * @param object $item The order: the admin model's item, or the order without money.
     * @param Currency|null $currency The order's currency; null when it names none.
     * @param array $figures The order's totals by route name: Money, an exact decimal text, or null.
     * @param object|null $facts The order's payment facts; null when it names no currency.
     *
     *
     * @since  2.0.0
     */
    private function project(object $item, ?Currency $currency, array $figures, ?object $facts): object
    {
        // Money is rendered as {amount, formatted, minor_units} everywhere;
        // see ProjectsMoney for why a bare float is not enough for an order.
        $amount = fn ($value): ?array => $this->money($value, $currency);

        $item->currency = $this->currencyBlock($currency);

        foreach ($figures as $name => $figure) {
            $item->$name = $amount($figure);
        }

        $statuses = AlfaHelper::getOrderStatuses();
        $item->status_name = $statuses[(int) ($item->id_order_status ?? 0)]->name ?? '';

        $this->projectOrderDetail($item, $amount, $currency);

        $item->payment_status = $facts?->payment_status;
        $item->payment_percentage = $facts === null ? null : PublishedDecimal::percent($facts->payment_percentage);
        $item->still_held = $facts === null ? null : $amount($facts->money->still_held);
        // Signed: negative = overpaid.
        $item->balance = $facts === null ? null : $amount($facts->money->balance);
        $item->overpaid = $facts?->overpaid;
        // The excess as its own amount, so an API consumer never negates a
        // signed figure to learn what it is owed back.
        $item->excess = $facts === null ? null : $amount($facts->money->excess);
        $item->conversion_rate = self::decimal(value: $item->conversion_rate ?? null);

        // How far the order has gone out, by the derivation the orders list reads, so one order and the list answer
        // it alike.
        $fulfillment = OrderFulfillment::forOrder(orderId: (int) $item->id);
        $item->fulfillment_status = $fulfillment->status;
        $item->fulfillment_percentage = PublishedDecimal::percent((float) $fulfillment->percentage);

        // Customer identity: the order's own snapshot, falling back to the
        // account for orders placed before the snapshot existed, the same
        // answer the grid, the emails and the documents give (OrderIdentity,
        // resolved by the parent model into user_name / user_email).
        $item->customer_name = (string) ($item->customer_name ?: ($item->user_name ?? ''));
        $item->customer_email = (string) ($item->customer_email ?: ($item->user_email ?? ''));

        return $item;
    }

    /**
     * Project the order's child collections, the same detail the back-office
     * order screen shows: lines, payments, disputes, coupons, shipments,
     * contributions, history and the buyer's addresses.
     *
     * Everything is flattened to scalars. The raw rows are unusable on the
     * wire for two separate reasons:
     *
     *   MONEY: unit/total prices, shipping costs and contribution amounts are
     *   Money objects (private properties, no JsonSerializable), so they would
     *   serialise to {} with a 200 and no error.
     *
     *   SECRETS: the administrator's getItem() hangs the whole payment/shipment METHOD
     *   record off each row as ->params (and on ->selected_payment /
     *   ->selected_shipment), which carries the gateway merchant id, API key
     *   and client secret. Those are dropped here and never rendered.
     *
     * @param object $item The order, modified in place.
     * @param callable $amount Money|numeric -> float|null.
     * @param Currency|null $currency The order's currency; null when it names none.
     *
     *
     * @since  2.0.0
     */
    private function projectOrderDetail(object $item, callable $amount, ?Currency $currency): void
    {
        // The line's units arrive as the stored decimals and are rendered by the
        // one unit rule's fixed Auto form from the line's own quantity and
        // totals; the agreed custom rate is the rate itself, as data.
        $rate = fn ($value): ?array => $this->rate(value: $value, currency: $currency);
        $unit = fn ($value, $stored, $lineTotal, $quantity, $customRate = null): ?array => $this->unit(
            value: $value,
            lineTotal: $lineTotal,
            quantity: $quantity,
            rate: $customRate,
            currency: $currency,
            stored: $stored,
        );

        $rows = static fn ($v): array => \is_array($v) ? array_values($v) : [];

        $item->lines = array_map(
            static fn ($l): array => [
                'id' => (int) ($l->id ?? 0),
                'id_item' => isset($l->id_item) ? (int) $l->id_item : null,
                'id_combination' => isset($l->id_combination) ? (int) $l->id_combination : null,
                'name' => \is_string($l->name ?? null) ? $l->name : '',
                'sku' => $l->sku ?? '',
                'quantity' => isset($l->quantity) ? (float) $l->quantity : null,
                'unit_price_tax_incl' => $unit($l->unit_price_tax_incl ?? null, $l->stated_unit_tax_incl ?? null, $l->total_price_tax_incl ?? null, $l->quantity ?? 0, $l->custom_unit_price_tax_incl ?? null),
                'unit_price_tax_excl' => $unit($l->unit_price_tax_excl ?? null, $l->stated_unit_tax_excl ?? null, $l->total_price_tax_excl ?? null, $l->quantity ?? 0),
                'total_price_tax_incl' => $amount($l->total_price_tax_incl ?? null),
                'total_price_tax_excl' => $amount($l->total_price_tax_excl ?? null),
                // The line's stated pricing instructions, as the order-line
                // popup shows them ("The API must expose the same
                // explicit state as the administrator UI"). A PATCH that omits
                // one keeps it, so a client can read what it keeps. Both
                // manual columns are NOT NULL; a null custom price is no override.
                'custom_unit_price_tax_incl' => $rate($l->custom_unit_price_tax_incl ?? null),
                'manual_discount_percent' => self::decimal(value: $l->manual_discount_percent),
                'manual_discount_scope' => (string) $l->manual_discount_scope,
                'tax_rate' => self::decimal(value: $l->tax_rate ?? null),
                // What the customer chose on the line, every choice: value is empty for a field whose plugin says
                // nothing of it, in_name is true where the line's name says the choice already.
                'choices' => array_map(static fn (object $choice): array => [
                    'id_item_field' => $choice->id_item_field,
                    'id_item_field_value' => $choice->id_item_field_value,
                    'label' => $choice->label,
                    'value' => $choice->value,
                    'price_impact_tax_incl' => self::decimal(value: $choice->impact_amount),
                    'in_name' => $choice->in_name,
                ], LineChoices::of(line: $l)),
            ],
            $rows($item->items ?? null),
        );

        $item->payments = array_map(
            static fn ($p): array => [
                'id' => (int) ($p->id ?? 0),
                'id_payment_method' => isset($p->id_payment_method) ? (int) $p->id_payment_method : null,
                'payment_type' => $p->payment_type ?? null,
                'transaction_status' => $p->transaction_status ?? null,
                'transaction_id' => $p->transaction_id ?? null,
                'amount' => $amount($p->amount ?? null),
                'conversion_rate' => self::decimal(value: $p->conversion_rate ?? null),
                'refund_type' => $p->refund_type ?? null,
                // The reason staff gave for a refund, as the order screen shows it.
                'refund_reason' => $p->refund_reason ?? null,
                'note' => $p->note ?? null,
                'id_document' => isset($p->id_document) ? (int) $p->id_document : null,
                // When the payment was recorded: the row's own time column (the table has no
                // `created`).
                'added' => $p->added ?? null,
            ],
            $rows($item->payments ?? null),
        );

        // The order's card disputes, each with what its rows book: amounts as decimal text, dates UTC.
        $decimal = static fn ($value): ?string => $value === null ? null : PublishedDecimal::decimal((string) $value);
        $item->disputes = array_map(
            static fn (object $d): array => [
                'id' => (int) $d->id,
                'id_payment' => (int) $d->id_payment,
                'state' => (string) $d->state,
                'outcome' => $d->outcome,
                'stage' => (int) $d->stage,
                'source' => (string) $d->source,
                'amount' => $d->amount === null || $currency === null ? null : PublishedDecimal::money(money: Money::of((string) $d->amount, $currency)),
                'currency' => $currency?->getCode(),
                'stated_amount' => $decimal($d->stated_amount),
                'stated_currency' => (string) $d->stated_currency,
                'reason' => (string) $d->reason_code,
                'reason_text' => (string) $d->reason_text,
                'reference' => $d->reference,
                'provider_link' => (string) $d->provider_link,
                'evidence_due_by' => $d->evidence_due_by,
                'evidence_sent_at' => $d->evidence_sent_at,
                'fee' => $decimal($d->fee_amount),
                'fee_currency' => $d->fee_currency,
                'fee_returned' => $decimal($d->fee_returned),
                'waits_for' => $d->waits_for,
                'booked' => $d->booked,
                'created' => $d->created,
                'modified' => $d->modified,
                'decided_at' => $d->decided_at,
            ],
            DisputeLedger::forOrder(orderId: (int) ($item->id ?? 0)),
        );

        // The coupons on the order, each by the id its removal takes (DELETE .../coupons/:couponId): the code, the
        // rule's name and class, whether it ships free, and what it takes off with and without tax.
        $item->coupons = array_map(
            static fn (object $c): array => [
                'id' => (int) $c->id_order_cart_rule,
                'id_cart_rule' => (int) $c->id_cart_rule,
                'code' => (string) $c->code,
                'name' => (string) $c->name,
                'discount_class' => (string) $c->discount_class,
                'free_shipping' => (int) $c->free_shipping === 1,
                'value_tax_incl' => $amount($c->value_tax_incl),
                'value_tax_excl' => $amount($c->value_tax_excl),
            ],
            OrderCoupons::onOrder(orderId: (int) ($item->id ?? 0))->coupons,
        );

        // Each parcel's lines, read for the order's parcels in one statement.
        $parcelLines = ShipmentLedger::itemQuantitiesOfOrder(orderId: (int) ($item->id ?? 0));

        $item->shipments = array_map(
            static fn ($s): array => [
                'id' => (int) ($s->id ?? 0),
                'id_shipment_method' => isset($s->id_shipment_method) ? (int) $s->id_shipment_method : null,
                // Where the parcel stands (pending, shipped, delivered, cancelled, on_hold, returned), the method's name
                // as the parcel froze it, the carrier, when it went out and arrived, and the order lines it carries with
                // the units of each, under the names the parcel's write takes: a cancelled parcel is told
                // from an open one without a second read.
                'status' => $s->status ?? null,
                'shipment_method_name' => $s->shipment_method_name ?? null,
                'carrier_name' => $s->carrier_name ?? null,
                'shipped' => $s->shipped ?? null,
                'delivered' => $s->delivered ?? null,
                'items' => array_map(
                    static fn (int $lineId, int $quantity): array => ['id_order_item' => $lineId, 'quantity' => $quantity],
                    array_keys($parcelLines[(int) ($s->id ?? 0)] ?? []),
                    array_values($parcelLines[(int) ($s->id ?? 0)] ?? []),
                ),
                'tracking_number' => $s->tracking_number ?? null,
                'shipping_cost_tax_incl' => $amount($s->shipping_cost_tax_incl ?? null),
                'shipping_cost_tax_excl' => $amount($s->shipping_cost_tax_excl ?? null),
                // The VAT rate the charge was taxed at, as its exact decimal text.
                'shipping_tax_rate' => self::decimal(value: $s->shipping_tax_rate ?? null),
                // What the costs were derived from (tax_included, tax_excluded or carrier_stated), and the tax rates the
                // charge was calculated with, in the order they apply, each with the name of its rule.
                'shipping_charge_basis' => $s->shipping_charge_basis ?? null,
                'shipping_tax_chain' => isset($s->shipping_tax_chain) ? ShipmentLedger::chainEntries(stored: (string) $s->shipping_tax_chain) : null,
                // How the charge's tax was decided (fixed, proportional or highest), and, for a charge split over several
                // rates, each part: its rate, the name of its rule, the items' net it was split by, its net and its tax,
                // as exact decimal texts. [] when the charge is at one rate (its chain says it).
                'shipping_tax_mode' => $s->shipping_tax_mode ?? null,
                'shipping_tax_parts' => $currency === null || !isset($s->shipping_tax_parts)
                    ? null
                    : array_map(
                        static fn (ShippingTaxPart $part): array => $part->toArray(),
                        ShippingTaxPart::listOf(value: (string) $s->shipping_tax_parts, currency: $currency) ?? [],
                    ),
                'weight' => isset($s->weight) ? (float) $s->weight : null,
                // When the parcel was recorded: the row's own time column (the table has no `note` and no
                // `created`).
                'added' => $s->added ?? null,
            ],
            $rows($item->shipments ?? null),
        );

        $item->contributions = array_map(
            static fn ($c): array => [
                'id' => (int) ($c->id ?? 0),
                // What the charge is: a plugin's own code, or payment_fee for the payment method's fee.
                'code' => (string) ($c->code ?? ''),
                'name' => $c->name ?? '',
                'amount_tax_incl' => $amount($c->amount_tax_incl ?? null),
                'amount_tax_excl' => $amount($c->amount_tax_excl ?? null),
                'tax_amount' => $amount($c->tax_amount ?? null),
                'tax_rate' => self::decimal(value: $c->tax_rate ?? null),
            ],
            $rows($item->contributions ?? null),
        );

        $statuses = AlfaHelper::getOrderStatuses();

        // The history the customer may see, newest first: each status change with the note to the customer it
        // carried and whether the customer was e-mailed about it, and each status e-mail staff sent again, with its
        // note. Nothing else of the timeline: not the internal note or its saves, not a change's internal note, not
        // who on staff did it, not a plugin's or a task's record.
        $item->history = array_values(array_filter(array_map(
            static function ($h) use ($statuses): ?array {
                $context = \is_string($h->context ?? null) && $h->context !== '' ? json_decode($h->context, true) : null;
                $context = \is_array($context) ? $context : [];
                $event = (string) ($h->event ?? '');
                $status = static fn (mixed $id): ?array => $id === null ? null : [
                    'id' => (int) $id,
                    'name' => (string) ($statuses[(int) $id]->name ?? ''),
                ];
                $note = \is_string($context['note_to_customer'] ?? null) && $context['note_to_customer'] !== '' ? $context['note_to_customer'] : null;

                if ($event === 'order.status_changed') {
                    return [
                        'id' => (int) ($h->id ?? 0),
                        'kind' => 'status_change',
                        'created' => $h->created ?? null,
                        'from_status' => $status($context['old_status'] ?? null),
                        'to_status' => $status($context['new_status'] ?? ($h->id_order_status ?? null)),
                        'note' => $note,
                        'customer_emailed' => \is_bool($context['customer_emailed'] ?? null) ? $context['customer_emailed'] : null,
                    ];
                }

                if ($event === 'order.email_resent' && str_starts_with((string) ($context['text']['key'] ?? ''), 'COM_ALFA_ORDER_TASK_EMAIL_AGAIN')) {
                    return [
                        'id' => (int) ($h->id ?? 0),
                        'kind' => 'status_email_again',
                        'created' => $h->created ?? null,
                        'status' => $status($h->id_order_status ?? null),
                        'note' => $note,
                    ];
                }

                return null;
            },
            $this->getOrderActivityByEvents((int) $item->id, ['order.status_changed', 'order.email_resent']),
        )));

        // Buyer identity: this is a back-office endpoint, so the delivery and
        // invoice addresses belong here, but only as flat scalars.
        foreach (['user_info' => 'delivery_address', 'invoice_info' => 'invoice_address'] as $src => $dest) {
            $item->$dest = isset($item->$src) && \is_object($item->$src)
                ? array_filter(
                    (array) $item->$src,
                    static fn ($k): bool => !\in_array($k, ['id', 'user_id', 'password', 'otpKey', 'otep'], true),
                    \ARRAY_FILTER_USE_KEY,
                )
                : null;
        }

        // Never on the wire: the method records carry gateway credentials, and
        // `items` is superseded by the projected `lines`.
        unset($item->items, $item->selected_payment, $item->selected_shipment, $item->currency_data, $item->user_info, $item->invoice_info);
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Site\Service\Data\PluginPayload;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxPart;

/**
 * One shipment on an order, read.
 *
 * The parcel-side counterpart of {@see Order}: a carrier asks it what it is
 * carrying, where the parcel is, and what the carrier itself recorded about it.
 *
 *     $shipment->pluginData()->getString(key: 'locker_id', default: '')
 *
 * READ-ONLY. Writing goes through ShipmentLedger (`$this->shipmentUpdate($id)`
 * in a plugin), which is what keeps merging, validation and locking in the
 * persistence layer instead of in every caller.
 *
 * @since  2.0.0
 */
final class Shipment
{
    /**
     * @param object $row The `#__alfa_order_shipments` record.
     *
     * @since  2.0.0
     */
    private function __construct(private readonly object $row)
    {
    }

    /**
     * Read a shipment.
     *
     * Idempotent, for the same reason {@see Order::of()} is: services are handed
     * a row from the models and this reader from the events, and one canonical
     * type at those boundaries beats a type check at every entry.
     *
     * @api READ ONLY: the shipment's reader.
     *
     * @param object $row The row, or a reader already made of one.
     *
     *
     * @since  2.0.0
     */
    public static function of(object $row): self
    {
        return $row instanceof self ? $row : new self($row);
    }

    /** @return int The shipment's own id. @since 2.0.0 */
    public function id(): int
    {
        return (int) ($this->row->id ?? 0);
    }

    /** @return int The order it belongs to. @since 2.0.0 */
    public function orderId(): int
    {
        return (int) ($this->row->id_order ?? 0);
    }

    /** @return int The shipment method it was placed with, 0 when none. @since 2.0.0 */
    public function methodId(): int
    {
        return (int) ($this->row->id_shipment_method ?? 0);
    }

    /**
     * The plugin behind the method, as the order recorded it.
     *
     * Snapshotted so a shipment still says which carrier carried it after the
     * method row is deleted.
     *
     *
     * @since  2.0.0
     */
    public function methodType(): string
    {
        return trim((string) ($this->row->shipment_method_type ?? ''));
    }

    /** @return string pending, shipped, delivered, cancelled, on_hold or returned. @since 2.0.0 */
    public function status(): string
    {
        return trim((string) ($this->row->status ?? ''));
    }

    /**
     * The carrier's own handle for the parcel.
     *
     * Indexed, which is why a webhook resolves a shipment through it.
     *
     *
     * @since  2.0.0
     */
    public function trackingNumber(): string
    {
        return trim((string) ($this->row->tracking_number ?? ''));
    }

    /** @return float Total weight as the ledger computed it. @since 2.0.0 */
    public function weight(): float
    {
        return (float) ($this->row->weight ?? 0);
    }

    /** @return Money Carriage charged for this shipment, tax included, before any shipping discount of the order. @since 2.0.0 */
    public function cost(): Money
    {
        return $this->money($this->row->shipping_cost_tax_incl ?? null);
    }

    /** @return Money Carriage charged for this shipment, tax excluded, before any shipping discount of the order. @since 2.0.0 */
    public function costExcl(): Money
    {
        return $this->money($this->row->shipping_cost_tax_excl ?? null);
    }

    /**
     * The rate the parcel's carriage was taxed at, frozen with its amounts, in percent as exact decimal text: '24.000'
     * for 24 percent, '0.000' untaxed. When several taxes applied it is their combined rate.
     *
     * Read it instead of working a rate out from the rounded amounts: a rate cannot be recovered from them (a reduced
     * rate comes out wrong).
     *
     *
     * @since  3.0.0
     */
    public function taxRate(): string
    {
        return (string) ($this->row->shipping_tax_rate ?? '0.000');
    }

    /**
     * How the parcel's charge was taxed, frozen with it: 'fixed' (one chain: its method's own tax rules, or the rate
     * its carrier stated), 'proportional' (split by the order's goods at each tax rate) or 'highest' (the highest rate
     * of the goods).
     *
     *
     * @since  3.0.0
     */
    public function taxMode(): string
    {
        return (string) ($this->row->shipping_tax_mode ?? 'fixed');
    }

    /**
     * The parcel's charge at each tax rate when it was split over several, frozen with it: each part's rate, the name
     * of its tax rule, the goods' net it was split by, and its net and tax, as exact decimal texts
     * (['rate' => '6', 'name' => 'VAT 6%', 'items_net' => '10.00', 'net' => '0.83', 'tax' => '0.05']). The nets add up
     * to costExcl() and the taxes to its tax. Empty when the charge is at one rate: taxRate() is then that rate. A
     * carrier that reports the tax per rate reads these, never taxRate(), which is their weighted rate.
     *
     * @return array<int, array{rate: string, name: string, items_net: string, net: string, tax: string}>
     *
     * @throws OrderCurrencyException When the order names no currency.
     *
     * @since  3.0.0
     */
    public function taxParts(): array
    {
        $parts = ShippingTaxPart::listOf(
            value: (string) ($this->row->shipping_tax_parts ?? '[]'),
            currency: OrderCurrency::of(orderId: $this->orderId()),
        ) ?? [];

        return array_map(static fn (ShippingTaxPart $part): array => $part->toArray(), $parts);
    }

    /**
     * What the carrier plugin recorded about this parcel.
     *
     *     $shipment->pluginData()->getString(key: 'locker_id', default: '')
     *     $shipment->pluginData()->has('parcel_id')
     *
     * The core never looks inside it. Write it back through the ledger, which
     * merges: `$this->shipmentUpdate($id)->pluginData([...])->save()`.
     *
     * @return PluginPayload Empty when the carrier has written nothing yet.
     *
     * @throws \Alfa\Component\Alfa\Site\Service\Data\ValueException
     *                                                               When what is stored is not readable JSON; never silently empty.
     *
     * @since  2.0.0
     */
    public function pluginData(): PluginPayload
    {
        return PluginPayload::of(
            $this->row->plugin_data ?? null,
            'shipment #' . $this->id() . ' plugin_data',
        );
    }

    /**
     * The row as the model loaded it.
     *
     * For the writers that still take one, and for a carrier reading a column
     * this reader has no accessor for yet.
     *
     *
     * @since  2.0.0
     */
    public function row(): object
    {
        return $this->row;
    }

    /**
     * A money value the model may have attached as Money or as a bare number.
     *
     * A bare number is money in the shipment's order's currency, and in no
     * other.
     *
     * @param mixed $value The stored figure.
     *
     *
     * @throws OrderCurrencyException When the figure is bare and the order names no currency.
     *
     * @since  2.0.0
     */
    private function money(mixed $value): Money
    {
        return $value instanceof Money ? $value : Money::of((float) $value, OrderCurrency::of(orderId: $this->orderId()));
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Shipping;

defined('_JEXEC') or die;

/**
 * How a shipping method's charge is taxed: the method's Shipping tax setting
 * (#__alfa_shipments.shipping_tax_mode), and the way a parcel's charge was taxed,
 * frozen with it (#__alfa_order_shipments.shipping_tax_mode).
 *
 * Fixed: the method's own tax rules (its Shipping taxes) for the destination, the
 * same chain whatever the goods are. A parcel whose charge a carrier stated with its
 * one rate is fixed too.
 *
 * Proportional: the charge follows the goods it carries. It is split by the taxable
 * value of the order's goods at each tax rate (each line's net after its own
 * discounts), and each part is taxed at its rate. Goods at 0% take their part
 * untaxed. Goods that are not shipped (virtual products) take no part.
 *
 * Highest: the charge is taxed at the highest rate of the goods it carries.
 *
 * Under Proportional and Highest the method's own tax rules are not read, and a
 * charge carrying only untaxed goods is untaxed.
 *
 * @since  2.3.0
 */
enum ShippingTaxMode: string
{
    /** The method's own tax rules, whatever the goods. */
    case Fixed = 'fixed';

    /** Split by the goods' value at each tax rate, each part at its rate. */
    case Proportional = 'proportional';

    /** The highest tax rate of the goods. */
    case Highest = 'highest';

    /**
     * Whether the goods decide the tax: Proportional and Highest.
     *
     * @since  2.3.0
     */
    public function followsItems(): bool
    {
        return $this !== self::Fixed;
    }

    /**
     * The language key of the mode's name, as the method form names it.
     *
     * @since  2.3.0
     */
    public function label(): string
    {
        return 'COM_ALFA_SHIPMENT_TAX_MODE_' . strtoupper($this->value);
    }
}

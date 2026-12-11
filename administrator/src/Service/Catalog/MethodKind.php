<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The two kinds of a shop's methods, shipping and payment, as a product's and a variant's own list of them reads them
 * ({@see ItemMethods}): one base for both, each kind its tables, its names and its words. Its value is the word the
 * method lists already use for the kind ('shipment', 'payment').
 *
 * @since  2.3.0
 */
enum MethodKind: string
{
    case Shipment = 'shipment';
    case Payment = 'payment';

    /**
     * The table of the methods of this kind: #__alfa_shipments, #__alfa_payments. Their names per language are in the
     * tables named after it.
     *
     * @since  2.3.0
     */
    public function methodTable(): string
    {
        return '#__alfa_' . $this->value . 's';
    }

    /**
     * The column that names a method in its language tables: id_shipment, id_payment.
     *
     * @since  2.3.0
     */
    public function languageKey(): string
    {
        return 'id_' . $this->value;
    }

    /**
     * The table of the products' and variants' own lists of this kind: #__alfa_items_shipments,
     * #__alfa_items_payments.
     *
     * @since  2.3.0
     */
    public function listTable(): string
    {
        return '#__alfa_items_' . $this->value . 's';
    }

    /**
     * The list table's column of a method: shipment_id, payment_id.
     *
     * @since  2.3.0
     */
    public function listColumn(): string
    {
        return $this->value . '_id';
    }

    /**
     * The name a unit's list goes by on its forms, in the REST API and on a cart line's scope: shipments, payments.
     *
     * @since  2.3.0
     */
    public function listName(): string
    {
        return $this->value . 's';
    }

    /**
     * The name of a unit's choice beside its list: shipments_scope, payments_scope.
     *
     * @since  2.3.0
     */
    public function scopeName(): string
    {
        return $this->listName() . '_scope';
    }

    /**
     * The property a product read for the storefront carries its lists of this kind on
     * ({@see ItemMethods::forItems()}): shipment_scope, payment_scope.
     *
     * @since  2.3.0
     */
    public function scopeProperty(): string
    {
        return $this->value . '_scope';
    }

    /**
     * A language key of this kind: {KIND} is SHIPMENT or PAYMENT, {KINDS} SHIPMENTS or PAYMENTS.
     *
     * @param string $pattern The key with its kind left as {KIND} or {KINDS}.
     *
     * @since  2.3.0
     */
    public function textKey(string $pattern): string
    {
        return strtr($pattern, ['{KINDS}' => strtoupper($this->listName()), '{KIND}' => strtoupper($this->value)]);
    }
}

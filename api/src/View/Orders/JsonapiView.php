<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Orders;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Order\WriteWarnings;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Alfa\Component\Alfa\Api\View\ListsRequestTasks;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The Orders view
 *
 * Never render: secure_key (guest-tracking token), ip_address (PII), the
 * _items/_shipments/_payments/_discounts/_contributions raw arrays or any
 * Money/Currency object properties. One order's read carries its internal note
 * (note), staff's own, as the order screen shows it to staff with Orders: View;
 * the list does not. history is the customer's view of the timeline (status
 * changes with their notes to the customer, and the status e-mails sent again),
 * never the internal note's saves or staff's records.
 *
 * @since  1.0.0
 */
class JsonApiView extends BaseApiView
{
    use ListsRequestTasks;

    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  1.0.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'reference',
        'id_user',
        'customer_name',
        'customer_email',
        'id_currency',
        'currency',
        'conversion_rate',
        'delivery_date',
        'id_address_delivery',
        'id_address_invoice',
        'id_payment_method',
        'payment_method_name',
        'id_shipment_method',
        'shipment_method_name',
        'id_order_status',
        'status_name',
        'payment_status',
        // How far the order has gone out, as the list route says it.
        'fulfillment_status',
        'fulfillment_percentage',
        // The payment facts the item MODEL already computes. They were derived
        // on every single-order read and then dropped by this list, so a REST
        // client could see that one order of a hundred was overpaid but never
        // ask about that one order. The list route has carried them all along;
        // the two routes now answer the same question the same way.
        'payment_percentage',
        'balance',
        'overpaid',
        'excess',
        'still_held',
        'order_total',
        'order_total_tax_excl',
        'items_total',
        'shipping_total',
        'discount_total',
        'contributions_total',
        'total_paid_real',
        'total_refunded_real',
        'customer_note',
        // The internal note, staff's own: read and written as the order screen does.
        'note',
        'source',
        // The other system's name and its id of the order, both or neither.
        'external_source',
        'external_reference',
        'state',
        'created',
        'modified',
        'lines',
        'payments',
        'disputes',
        'coupons',
        'shipments',
        'contributions',
        'history',
        'delivery_address',
        'invoice_address',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  1.0.0
     */
    protected $fieldsToRenderList = [
        'id',
        'reference',
        'customer_name',
        'customer_email',
        'id_order_status',
        'status_name',
        'id_payment_method',
        'payment_method_name',
        'id_shipment_method',
        'shipment_method_name',
        'payment_status',
        'payment_percentage',
        // Signed due + the overpaid fact and its amount: derived, never stored.
        'balance',
        'overpaid',
        'excess',
        'still_held',
        'fulfillment_status',
        'fulfillment_percentage',
        'order_total',
        'order_total_tax_excl',
        'items_total',
        'shipping_total',
        'discount_total',
        'total_paid_real',
        'total_refunded_real',
        'id_currency',
        'currency',
        'source',
        'external_source',
        'external_reference',
        'state',
        'created',
        'modified',
    ];

    /**
     * Answer one order.
     *
     * An order that names no currency is still answered, with what is stored
     * and no money made of it; every write on it is refused elsewhere.
     *
     * @param object|null $item The item to render; null reads the model's.
     *
     * @return string
     *
     * @since  2.0.0
     */
    public function displayItem($item = null)
    {
        if ($item === null) {
            /** @var \Alfa\Component\Alfa\Api\Model\OrderModel $model */
            $model = $this->getModel();

            try {
                $item = $this->prepareItem($model->getApiItem());
            } catch (OrderCurrencyException $e) {
                $item = $this->prepareItem($model->getItemWithoutCurrency(orderId: $e->orderId()));
            }
        }

        // The request's singles about this order too: an integration sees an e-mail held without asking again.
        $this->addRequestTasks(subjectType: 'order', subjectId: (int) ($item->id ?? 0));

        // What the write that answers with this order changed or left out on its own: each {code, detail,
        // pointer}, for example a second parcel's charge set to 0 (shipping_charged_once) or a detail field the shop's
        // display rule hides (hidden_by_rule).
        $warnings = WriteWarnings::take();

        if ($warnings !== []) {
            ApiDocument::of($this->getDocument())->addMeta('warnings', $warnings);
        }

        return parent::displayItem($item);
    }

    /**
     * Answer a page of orders, with meta.reconciliation when filter[reconciliation] or filter[overpaid] narrowed it.
     *
     * Those two filters answer from the reconciliation check the shop keeps, a background job that runs daily and a
     * few minutes after an order's payments, documents, lines or coupons change, so the answer says where that check
     * stands: {state, checked_at, stale_since}. state is never (not checked yet, so the filters list no order), running
     * (a check is on, and the orders listed are those of the check before it), complete, stale (an order changed after
     * the check, since stale_since) or failed (the last check failed, and the orders listed are those of the check
     * before it). checked_at is when the check the list answers from finished, null when none has. Times are UTC, as
     * every time the API publishes.
     *
     * @param array|null $items The items, prepared; read from the model when null.
     *
     * @return string The document.
     *
     * @since  2.3.0
     */
    public function displayList(?array $items = null)
    {
        /** @var \Alfa\Component\Alfa\Api\Model\OrdersModel $model */
        $model = $this->getModel();
        $status = $model->getReconciliationStatus();

        if ($status !== null) {
            ApiDocument::of($this->getDocument())->addMeta('reconciliation', [
                'state' => (string) $status['state'],
                'checked_at' => isset($status['summary']['finished_at']) ? (string) $status['summary']['finished_at'] : null,
                'stale_since' => $status['stale_since'] === null ? null : (string) $status['stale_since'],
            ]);
        }

        return parent::displayList($items);
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Model\DisputeModel;
use Alfa\Component\Alfa\Administrator\Model\OrderModel as AdminOrderModel;
use Alfa\Component\Alfa\Administrator\Rule\DecimalRule;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Administrator\Service\Document\IncrementalCorrection;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderDocumentIssue;
use Alfa\Component\Alfa\Administrator\Service\Document\VoidAndReplace;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\LedgerFailures;
use Alfa\Component\Alfa\Administrator\Service\Order\LinePricing;
use Alfa\Component\Alfa\Administrator\Service\Order\ManualDiscountScope;
use Alfa\Component\Alfa\Administrator\Service\Order\MethodState;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCoupons;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreateParts;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\StaffSettleResult;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Administrator\Service\Order\WriteWarnings;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\CartRules\CouponOutcome;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\CustomPriceCommand;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactMoney;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactMoneyRefusal;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\ParameterType;
use RuntimeException;
use Throwable;

/**
 * Operations on a placed order: lines, payments, shipments, card disputes and coupons.
 *
 * These are VERBS on sub-resources, deliberately not a fat PATCH of the order.
 * Everything an order owns is guarded by an invariant that a column write would
 * walk straight past:
 *
 *   - lines      -> OrderModel::saveOrderItem() prices the product in the
 *                  ORDER's context and reconciles stock; a raw insert would
 *                  leave inventory wrong and the totals stale.
 *   - payments   -> PaymentLedger locks the order FOR UPDATE and enforces the
 *                  overpayment and over-refund caps. The lock is the only
 *                  thing stopping two concurrent writers both spending the
 *                  same free pool.
 *   - shipments  -> ShipmentLedger owns the per-parcel quantities in
 *                  #__alfa_order_shipment_items.
 *   - coupons    -> OrderCoupons asks the rules engine as the storefront
 *                  asks a cart's code and freezes the rule's shares of the
 *                  lines under the order's row lock (and the rule's, so two
 *                  redemptions of its last use queue).
 *
 * Every verb answers with the FULL updated order, so a client sees the
 * recomputed totals and payment/fulfilment status without a second request.
 *
 * @since  2.0.0
 */
class OrderopsController extends OrdersController
{
    /**
     * The one task on this controller that moves the order between statuses.
     *
     * @since  2.0.0
     */
    private const STATUS_TASK = 'changeStatus';

    /**
     * The tasks that issue a document or propose one, each asking Sales Documents create beside Orders edit.
     *
     * @since 3.0.0
     */
    private const DOCUMENT_TASKS = ['issueDocument', 'correction', 'issueCorrection'];

    /**
     * What a payment's change takes: its method, the provider's reference and the note, as the payment window changes
     * them; its amount and status move only through the settle and the refund.
     *
     * @since  3.0.0
     */
    private const PAYMENT_CHANGES = ['id_payment_method', 'transaction_id', 'note'];

    /**
     * The field a verb refused, answered with its JSON pointer.
     *
     * @since  3.0.0
     */
    private ?string $refusedField = null;

    /**
     * Every operation here mutates an existing order, so they gate on the order
     * EDIT permission rather than create/delete, except moving the order between
     * statuses, which asks Change State instead of edit, plus view (declared
     * here, enforced by HasApiGuards::assertAuthorisedForTask() before the task
     * runs, listed by the API routes page).
     *
     * WHY THE STATUS TASK IS NOT ORDINARY EDITING. Entering a status runs stock
     * movements, issues a sales document against a GAPLESS series, emails the
     * customer, grants or revokes download entitlements and dispatches
     * onOrderStatusChange to every listening plugin. The component already
     * treats that as a separate permission everywhere a human does it: the
     * orders list renders a read-only badge without alfa.orders.edit.state, and
     * OrderModel refuses the change without it. This endpoint is the same act
     * through a different door, and it was reachable with ordinary edit rights.
     * The state permission is the one the administrator path enforces
     * (OrderModel::STATUS_CHANGE_ACTION names it), so one operator is never told
     * yes on one door and no on the other.
     *
     * WHY IT ALSO ASKS VIEW. The status task answers with the full order body
     * (customer, addresses, payments). In the admin the status select lives on
     * the orders list, which opens only with orders view, so edit.state alone
     * must not become a way to read orders.
     *
     * HasApiGuards::execute() enforces it BEFORE dispatching the task, so an
     * unauthorised caller is refused before the target status is read, before
     * force is considered, and before any Transition exists to have a side
     * effect. A Joomla Super User still passes, because the one Alfa check lets
     * a Super User through every action.
     *
     * @param string $task The task.
     *
     * @since  2.0.0
     */
    public function taskAccess(string $task): ApiTaskAccess
    {
        // The same split as the admin's orders list: view to see the order, edit.state to move it.
        if ($task === self::STATUS_TASK) {
            return ApiTaskAccess::asks($this->actionPermission(action: 'view'), AdminOrderModel::STATUS_CHANGE_ACTION);
        }

        // Issuing a document asks what the Documents panel's Issue asks: Orders edit and Sales Documents create.
        if (\in_array($task, self::DOCUMENT_TASKS, true)) {
            return ApiTaskAccess::asks($this->actionPermission(action: 'edit'), AlfaHelper::permissionName(section: 'documents', action: 'create'));
        }

        return ApiTaskAccess::asks($this->actionPermission(action: 'edit'));
    }

    /**
     * Add a product line to an order.
     *
     * POST v1/alfa/orders/:id/lines
     * {id_item, quantity, id_combination?, selection?, options?, payloads?, custom_unit_price_tax_incl?,
     *  manual_discount_percent?, manual_discount_scope?}
     *
     * A new line is priced by today's canonical pipeline for its combination,
     * exactly as the order popup prices one. custom_unit_price_tax_incl is the
     * tri-state: omitted or null =
     * no override, a number (0 included) = that custom unit price. A variant
     * product needs its id_combination, and the quantity is required: neither
     * is guessed.
     *
     * The product's configuration is chosen as the order popup chooses it
     * ({@see self::lineConfiguration()}): selection (the variant's values),
     * options and payloads, each by field id; a line missing a required option
     * is refused (409) as add-to-cart refuses it. A variant named by
     * id_combination alone needs no selection.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function addLine()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $body = $this->body();
            $this->loadLineLanguage();

            $this->runOrderWrite('saveOrderItem', $this->newLineData(orderId: $orderId, body: $body), $this->lineInstructions(body: $body));

            return $this->displayItem($orderId);
        });
    }

    /**
     * Change a line's quantity, price or discount.
     *
     * PATCH v1/alfa/orders/:id/lines/:lineId
     * {quantity?, custom_unit_price_tax_incl?, manual_discount_percent?, manual_discount_scope?, selection?, options?,
     *  payloads?}
     *
     * selection, options and payloads reconfigure the line as the popup does ({@see self::lineConfiguration()}): each
     * one sent is the whole of that part (an option left out of options is no option chosen), and a part not sent keeps
     * the line's own, as the popup opens on it; a configuration that differs from the one sold asks a
     * custom_unit_price_tax_incl (a price, or null to reprice), as the popup's Leave unchanged refuses it (409).
     *
     * The SAME contract as the admin popup (API parity), so the
     * stored row is identical whichever door the operation came through:
     *
     *   custom_unit_price_tax_incl omitted  Leave unchanged: the line keeps its
     *                                       commercial terms, and a quantity
     *                                       change rescales its own whole-line
     *                                       money
     *   custom_unit_price_tax_incl null     Clear: the override goes and the
     *                                       line is repriced canonically
     *   custom_unit_price_tax_incl number   Set: that custom unit price
     *
     *   manual_discount_percent omitted     the line's manual discount stands
     *   manual_discount_percent 0-100       the line's manual discount becomes
     *                                       that (0 clears it); the same value
     *                                       sent again changes nothing
     *   manual_discount_scope omitted       the line's choice stands
     *   manual_discount_scope value         exclude_custom_price or
     *                                       apply_to_custom_price: whether the
     *                                       manual discount reduces the line's
     *                                       custom price (the popup's tick)
     *
     * The product itself cannot be swapped (422 at /id_item); the admin
     * refuses it too, because the line carries a frozen snapshot of what was
     * actually sold.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function updateLine()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $line = $this->requireOwnedLine($orderId);
            $body = $this->body();
            $data = $this->changedLineData(orderId: $orderId, line: $line, body: $body);

            $this->loadLineLanguage();
            $this->runOrderWrite('saveOrderItem', $data, $this->lineInstructions(body: $body));

            return $this->displayItem($orderId);
        });
    }

    /**
     * The configuration a line body chooses, as the order popup posts it: selection, the variant's values
     * ({"field id": value id}), options, the option values ({"field id": value id}), and payloads, a field plugin's
     * payload ({"field id": payload}), read the one way a product's controls are read (VariantHelper::selectionOf()),
     * every field and value by its id; null when the body chooses none. Only the parts the body sends are returned: on a
     * line's change the order model keeps the line's own for a part left out (OrderModel::saveOrderItem()). A line whose
     * variant id_combination names sends no configuration; a line's configuration changed asks a price command, as the
     * popup's does (the model's 409). A field that takes a file is not chosen here.
     *
     * @param array $body The decoded request body.
     *
     * @return array|null The configuration, in the shape the order model reads (OrderModel::saveOrderItem()).
     *
     * @throws Save 422 at the part or the field that is not one.
     *
     * @since   3.0.0
     */
    private function lineConfiguration(array $body): ?array
    {
        $parts = ['selection' => 'selection', 'options' => 'optionValueIds', 'payloads' => 'payloads'];
        $sent = array_intersect_key($body, $parts);

        if ($sent === []) {
            return null;
        }

        if (\array_key_exists('id_combination', $body)) {
            $this->refuseField(field: 'id_combination', sentence: 'send the variant either as id_combination or by its values in selection, not both');
        }

        foreach ($sent as $key => $map) {
            if (!\is_array($map) || ($map !== [] && array_is_list($map))) {
                $this->refuseField(field: $key, sentence: 'an object by field id, {"12": 34}');
            }

            foreach ($map as $fieldId => $value) {
                if (!ctype_digit((string) $fieldId) || (int) $fieldId < 1) {
                    $this->refuseField(field: $key . '/' . $fieldId, sentence: 'a field\'s id');
                }

                if ($key !== 'payloads' && (!\is_int($value) || $value < 1)) {
                    $this->refuseField(field: $key . '/' . $fieldId, sentence: 'a value\'s id, a whole number above 0');
                }
            }
        }

        $configuration = VariantHelper::selectionOf(selected: $sent['selection'] ?? [], options: $sent['options'] ?? [], payloads: $sent['payloads'] ?? []);

        return array_intersect_key($configuration, array_flip(array_intersect_key($parts, $sent)))
            + ['fullPayloads' => [], 'files' => [], 'payloadBaselines' => [], 'filesChosen' => []];
    }

    /**
     * The wording of a line's configuration refusals: the storefront catalogue's (COM_ALFA_CART_INVALID_SELECTION has
     * no admin twin), the admin wording re-applied over it, as the order popup does.
     *
     * @since   3.0.0
     */
    private function loadLineLanguage(): void
    {
        $language = $this->app->getLanguage();
        $language->load('com_alfa', JPATH_SITE);
        $language->load('com_alfa', JPATH_ADMINISTRATOR, null, true);
    }

    /**
     * A line quantity from the body, or a refusal at it (422).
     *
     * The writer's own rule ({@see AdminOrderModel::positiveQuantity()}): a
     * whole number of 1 or more. 0, -5, "abc", true, 2.9 and "2.9" are
     * refused, never coerced: (int) "abc" is 0, and max(1, 0) used to be a
     * one-unit line nobody asked for.
     *
     * @param mixed $value The body's quantity.
     *
     *
     * @throws RefusedException 422 at /quantity when the value is not a quantity.
     *
     * @since   2.0.0
     */
    private function lineQuantity(mixed $value): int
    {
        $quantity = AdminOrderModel::positiveQuantity($value);

        if ($quantity === null) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'quantity must be a whole number of 1 or more', pointer: '/quantity');
        }

        return $quantity;
    }

    /**
     * The pricing instructions of a line body, validated before anything is written: the line's own reader
     * ({@see LinePricing::fromPayload()}), its refusal answered 422 at the field it names.
     *
     * @param array $body The decoded request body.
     *
     * @return array{price: CustomPriceCommand, manualDiscountPercent: ?float, manualDiscountScope: ?ManualDiscountScope}
     *
     * @throws RefusedException 422 on an input that is not a usable instruction.
     *
     * @since   2.0.0
     */
    private function linePricing(array $body): array
    {
        return LinePricing::fromPayload(payload: $body);
    }

    /**
     * Remove a line from an order.
     *
     * DELETE v1/alfa/orders/:id/lines/:lineId
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function removeLine()
    {
        $orderId = $this->requireOrderId();
        $lineId = (int) $this->requireOwnedLine($orderId)->id;
        $model = $this->orderModel();

        if (!$model->deleteOrderItem($lineId, $orderId)) {
            throw $this->writeStopped(model: $model, orderId: $orderId);
        }

        return $this->displayItem($orderId);
    }

    /**
     * Record a payment against an order.
     *
     * POST v1/alfa/orders/:id/payments
     * {amount, id_payment_method, transaction_status?, payment_type?, transaction_id?, note?}
     *
     * id_payment_method names a payment method of the shop: left out, or an id
     * that is none, is refused (422 at the key), and so is an archived method or
     * one in the trash that the order itself is not on. payment_type is payment or
     * authorization and transaction_status one of the payment's statuses,
     * letter for letter: another value is refused (422 at the key).
     *
     * Goes through PaymentLedger, which caps the amount at the order's
     * outstanding balance under a row lock. A refund is NOT created here; use
     * the refund verb, which links it to the payment it reverses.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function addPayment()
    {
        $orderId = $this->requireOrderId();
        $body = $this->body();

        if (!isset($body['amount'])) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'amount is required and must be greater than zero', pointer: '/amount');
        }

        // The order's Money on the text's own digits: the ledger writes them.
        $amount = $this->exactAmount(value: $body['amount'], field: 'amount', currency: OrderCurrency::of(orderId: $orderId));

        if (!$amount->isPositive()) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'amount is required and must be greater than zero', pointer: '/amount');
        }

        $data = [
            'id_order' => $orderId,
            'amount' => $amount,
            'payment_type' => (string) ($body['payment_type'] ?? 'payment'),
            'transaction_status' => (string) ($body['transaction_status'] ?? 'pending'),
            'transaction_id' => $body['transaction_id'] ?? null,
            'note' => $body['note'] ?? '',
        ];

        if ($data['payment_type'] === 'refund') {
            throw new Save('Use POST /orders/:id/payments/:paymentId/refund to return money', 409);
        }

        if (\in_array($data['payment_type'], PaymentLedger::FACT_TYPES, true)) {
            throw new Save('A reversal or chargeback is recorded from the provider\'s report, never added as a payment', 409);
        }

        // The type and the status are the ledger's own words, exactly.
        $this->requireWord(field: 'payment_type', value: $data['payment_type'], words: [PaymentLedger::TYPE_PAYMENT, PaymentLedger::TYPE_AUTHORIZATION]);
        $this->requireWord(field: 'transaction_status', value: $data['transaction_status'], words: PaymentLedger::allStatuses());

        // A payment is on a payment method of the shop that a new payment may take, as the order screen's payment form
        // requires and offers.
        if (!isset($body['id_payment_method'])) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'id_payment_method is required', pointer: '/id_payment_method');
        }

        $data['id_payment_method'] = $this->methodId(kind: MethodKind::Payment, value: $body['id_payment_method'], orderId: $orderId);

        $this->runOrderWrite('saveOrderPayment', $data);

        return $this->displayItem($orderId);
    }

    /**
     * Create a shipment / fulfil lines.
     *
     * POST v1/alfa/orders/:id/shipments
     * {id_shipment_method, tracking_number?, carrier?, status?, shipping_cost_tax_incl?, shipping_cost_tax_excl?,
     *  shipping_tax_rate?, items?: [{id_order_item, quantity}]}
     *
     * `carrier` is the carrier company's name (the parcel's carrier_name). A parcel keeps no note: a `note` is refused
     * (422).
     *
     * id_shipment_method names a shipping method of the shop: left out, or an id that is none, is refused (422 at the
     * key), and so is an archived method or one in the trash that the order itself is not on.
     *
     * A parcel with no charge (no figures, or both at 0.00) states no rate: it takes the shipping tax that applies.
     * The order is charged shipping once: a second open parcel's charge is set to 0 and meta.warnings says
     * so (shipping_charged_once), and a quantity beyond what the line still has to send is cut to it and said
     * (quantity_cut).
     *
     * The charge: shipping_cost_tax_incl alone is an untaxed charge (the net is
     * the gross, the rate 0). A taxed charge sends all three; the VAT rate is a
     * percentage of at most three decimal places, best sent as a string ("24").
     * A rate without the net, or a taxed charge without a rate, is refused. The
     * tax is the shipping tax that applies to the order (resolved as checkout
     * resolves it): the rate sent must be exactly its combined rate, and a
     * charge sent untaxed stands only where none applies. The charge is read
     * under its method's entry mode, which the parcel keeps with its ordered
     * rates, and must be exactly what its input makes through them: with tax
     * included the gross is the input (10.00 at 24% is 8.06 + 1.94, so a net
     * of 8.07 is refused), with tax excluded the net is. How a charge was
     * formed is never an input: a shipping_charge_basis in the body is not read.
     *
     * A method whose Shipping tax follows the order's items (proportional or
     * highest) taxes the charge by the order's shipped lines instead of its own
     * tax rules: send the figure its prices are entered as, and the other cost
     * and the rate may be left out (they are worked out); a figure sent must be
     * exactly the one worked out. Under proportional, lines at several rates
     * split the charge, and the parcel answers its shipping_tax_parts.
     * shipping_tax_mode and shipping_tax_parts in the body are not read.
     *
     * status is one of the parcel's statuses, letter for letter (pending when
     * left out): another value is refused (422 at the key).
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function addShipment()
    {
        $orderId = $this->requireOrderId();
        $body = $this->body();
        $this->refuseParcelNote(body: $body);

        // A parcel is on a shipping method, as the order screen's parcel form requires.
        if (!isset($body['id_shipment_method'])) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'id_shipment_method is required', pointer: '/id_shipment_method');
        }

        $data = [
            'id_order' => $orderId,
            'tracking_number' => $body['tracking_number'] ?? '',
            'status' => (string) ($body['status'] ?? 'pending'),
        ];

        $this->requireWord(field: 'status', value: $data['status'], words: ShipmentLedger::allStatuses());

        // The carrier company's name is the parcel's carrier_name.
        if (isset($body['carrier'])) {
            $data['carrier_name'] = (string) $body['carrier'];
        }

        foreach (['shipping_cost_tax_incl', 'shipping_cost_tax_excl'] as $key) {
            if (isset($body[$key])) {
                $data[$key] = $this->parcelCost(value: $body[$key], field: $key, currency: OrderCurrency::of(orderId: $orderId));
            }
        }

        if (isset($body['shipping_tax_rate'])) {
            $data['shipping_tax_rate'] = $this->parcelRate(value: $body['shipping_tax_rate']);
        }

        if (isset($body['weight'])) {
            $data['weight'] = $this->parcelWeight(value: $body['weight']);
        }

        if (isset($body['items']) && \is_array($body['items'])) {
            $data['items'] = $body['items'];
        }

        // One of the shop's shipping methods: looked up once the body's own figures are read, as addPayment() does.
        $data['id_shipment_method'] = $this->methodId(kind: MethodKind::Shipment, value: $body['id_shipment_method'], orderId: $orderId);

        $this->runOrderWrite('saveOrderShipment', $data);

        return $this->displayItem($orderId);
    }

    /**
     * Update a shipment: status, tracking, carrier, cost or composition.
     *
     * PATCH v1/alfa/orders/:id/shipments/:shipmentId
     * {status?, tracking_number?, carrier?, id_shipment_method?, weight?, shipping_cost_tax_incl?, shipping_cost_tax_excl?,
     *  shipping_tax_rate?, items?}
     *
     * `carrier` writes the parcel's carrier_name; a `note` is refused (422), a parcel keeps none. Another
     * id_shipment_method is a shipping method of the shop, published or unpublished: an id that is none, an archived
     * method and one in the trash are refused (422 at the key); the method the parcel is on is kept whatever its
     * state.
     *
     * The charge follows the rules of addShipment(), on the entry mode the
     * parcel kept: a figure the body does not carry is the parcel's own, and the
     * whole charge the parcel will hold is judged through the ordered rates it
     * froze; a figure sent as 0 is 0, and its rate cannot change. A change of a
     * carrier's stated charge is judged on its method's entry mode, which the
     * parcel then keeps; a PATCH that changes nothing in the charge leaves it
     * as it stands. A parcel whose charge was split over several rates is split
     * again as it was (by the items' value each part froze): the cost or rate the
     * body leaves out is worked out, not kept, and the parcel keeps its rate.
     *
     * Setting status to "cancelled" is how a parcel is cancelled: it fires the
     * shipment method's status_on_cancelled map, which can move the ORDER's
     * status, release stock and mail the customer. Cancelling also drops the
     * parcel's shipping cost out of the order total, which shrinks the
     * overpayment cap: a payment that fitted before may not fit after.
     *
     * That change, and another id_shipment_method, ask the plugin the parcel
     * records first (onAdminShipmentCancel), which may refuse while the parcel
     * is booked with its carrier: 409 with its reason, nothing written. When the
     * plugin is disabled or not installed the change goes on, and meta.warnings
     * says that the carrier was not asked (carrier_not_asked). A status that is
     * none of the parcel's statuses, letter for letter, is refused (422 at the
     * key) and no plugin is asked.
     *
     * `items` is deliberately three-valued: absent leaves the parcel
     * composition untouched, [] empties it, and a list replaces it. The admin
     * form posts [] whenever its multi-select is empty, which is an HTML
     * workaround, not the contract; copying it here would erase a parcel's
     * contents on a tracking-number edit.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function updateShipment()
    {
        $orderId = $this->requireOrderId();
        $shipment = $this->requireOwnedShipment($orderId);
        $body = $this->body();
        $this->refuseParcelNote(body: $body);

        $data = [
            'id' => (int) $shipment->id,
            'id_order' => $orderId,
        ];

        foreach (['status', 'tracking_number'] as $key) {
            if (isset($body[$key])) {
                $data[$key] = (string) $body[$key];
            }
        }

        if (isset($data['status'])) {
            $this->requireWord(field: 'status', value: $data['status'], words: ShipmentLedger::allStatuses());
        }

        // The carrier company's name is the parcel's carrier_name.
        if (isset($body['carrier'])) {
            $data['carrier_name'] = (string) $body['carrier'];
        }

        foreach (['shipping_cost_tax_incl', 'shipping_cost_tax_excl'] as $key) {
            if (isset($body[$key])) {
                $data[$key] = $this->parcelCost(value: $body[$key], field: $key, currency: OrderCurrency::of(orderId: $orderId));
            }
        }

        if (isset($body['shipping_tax_rate'])) {
            $data['shipping_tax_rate'] = $this->parcelRate(value: $body['shipping_tax_rate']);
        }

        if (isset($body['weight'])) {
            $data['weight'] = $this->parcelWeight(value: $body['weight']);
        }

        if (isset($body['id_shipment_method'])) {
            $data['id_shipment_method'] = $this->methodId(kind: MethodKind::Shipment, value: $body['id_shipment_method'], orderId: $orderId, rowId: (int) $shipment->id);
        }

        // Only forwarded when the caller actually said something about it.
        if (\array_key_exists('items', $body) && \is_array($body['items'])) {
            $data['items'] = $body['items'];
        }

        $this->runOrderWrite('saveOrderShipment', $data);

        return $this->displayItem($orderId);
    }

    /**
     * Answer 422 naming note when a parcel's write carries one: a parcel keeps no note (#__alfa_order_shipments
     * has no column for one, and its plugin data is the carrier plugin's), so a note sent was dropped with a 200. An
     * empty note asks nothing and is let through.
     *
     * @param array $body The request body.
     *
     * @throws Save When the body carries a note (422).
     *
     * @since  3.0.0
     */
    private function refuseParcelNote(array $body): void
    {
        if (($body['note'] ?? null) !== null && $body['note'] !== '') {
            throw new Save('note cannot be written through the API: a parcel keeps no note. Write the order\'s note to the'
                . ' customer through PATCH v1/alfa/orders/:id (customer_note), or a status change\'s note through POST'
                . ' v1/alfa/orders/:id/status. Nothing was saved.', 422);
        }
    }

    /**
     * Change a payment, as the payment window of the order screen changes one.
     *
     * PATCH v1/alfa/orders/:id/payments/:paymentId
     * {id_payment_method?, transaction_id?, note?}
     *
     * Written by the order model's saveOrderPayment(), the screen's own save, with its rules: the staff guard keeps the
     * method and the provider's transaction id of a payment its gateway collected, a payment that live refunds or
     * provider facts name keeps its method, and the order's payment method follows its latest live payment. The amount
     * and the status are not changed here: a payment is settled with POST .../settle and money is returned with POST
     * .../refund; any other key is refused with 422. A refusal answers 409 with the ledger's sentence. Another
     * id_payment_method is a payment method of the shop, published or unpublished: an id that is none, an archived
     * method and one in the trash are refused (422 at the key); the method the payment is on is kept whatever its
     * state.
     *
     * A payment or an authorization moved to another payment method is asked of its plugin first
     * (onAdminPaymentCancel, whose getNewMethodId() names the method): a refusal answers 409 with the plugin's reason,
     * and what the plugin says when it allows is in meta.warnings (gateway_notice). While that plugin is disabled or
     * not installed the move is written, and meta.warnings says that it was not asked (gateway_not_asked).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function updatePayment()
    {
        $orderId = $this->requireOrderId();
        $payment = $this->requireOwnedPayment($orderId);
        $body = $this->body();
        $other = array_values(array_diff(array_map('strval', array_keys($body)), self::PAYMENT_CHANGES));

        if ($other !== []) {
            throw new Save(implode(', ', array_map(fn (string $key): string => $this->shownKey(key: $key), $other))
                . ' cannot be changed on a payment: send id_payment_method, transaction_id or note. A payment is settled with'
                . ' POST v1/alfa/orders/:id/payments/:paymentId/settle and money is returned with .../refund. Nothing was saved.', 422);
        }

        $data = ['id' => (int) $payment->id, 'id_order' => $orderId];

        if (\array_key_exists('id_payment_method', $body)) {
            $data['id_payment_method'] = $this->methodId(kind: MethodKind::Payment, value: $body['id_payment_method'], orderId: $orderId, rowId: (int) $payment->id);
        }

        foreach (['transaction_id', 'note'] as $key) {
            if (\array_key_exists($key, $body)) {
                if ($body[$key] !== null && !\is_string($body[$key])) {
                    throw RefusedException::invalid(code: 'invalid', sentence: $key . ' must be text. Nothing was saved.', pointer: '/' . $key);
                }

                $data[$key] = (string) $body[$key];
            }
        }

        $this->runOrderWrite('saveOrderPayment', $data);

        return $this->displayItem($orderId);
    }

    /**
     * Remove a payment, as the order screen removes one.
     *
     * DELETE v1/alfa/orders/:id/payments/:paymentId
     *
     * Through the order model's deleteOrderPayment(), the screen's own delete: only a payment or refund that never
     * moved money goes (pending, failed or cancelled, and never completed before); an authorized payment, an open
     * refund, a provider's report and a payment one of them names are refused with 409 and the ledger's sentence.
     * The plugin of a payment or an authorization is asked first (onAdminPaymentCancel) and may refuse, 409 with its
     * reason; what it says when it allows is in meta.warnings (gateway_notice). The order's history records the
     * removal, and the answer is the order as it now stands.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function removePayment()
    {
        $orderId = $this->requireOrderId();
        $payment = $this->requireOwnedPayment($orderId);
        $this->runOrderRemoval('deleteOrderPayment', (int) $payment->id, $orderId);

        return $this->displayItem($orderId);
    }

    /**
     * Remove a parcel, as the order screen removes one.
     *
     * DELETE v1/alfa/orders/:id/shipments/:shipmentId
     *
     * Through the order model's deleteOrderShipment(), the screen's own delete: the parcel's lines are released, so
     * they may go in another parcel, and the order's history records the removal; the order's shipping method follows
     * its latest live parcel. A parcel that left (shipped, delivered or returned) is refused with 409 and the ledger's
     * sentence. The parcel's shipping plugin is asked first (onAdminShipmentCancel) and may refuse, 409 with its reason.
     * The answer is the order as it now stands.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function removeShipment()
    {
        $orderId = $this->requireOrderId();
        $shipment = $this->requireOwnedShipment($orderId);
        $this->runOrderRemoval('deleteOrderShipment', (int) $shipment->id, $orderId);

        return $this->displayItem($orderId);
    }

    /**
     * Refuse a field that is none of its own words, letter for letter. The database is not as exact: a payment's
     * columns take a word in another letter case, or its number in the list, as the word itself, and a parcel's
     * status column keeps any text.
     *
     * @param string $field The body's key.
     * @param string $value What the body sent for it.
     * @param list<string> $words The words the field takes.
     *
     * @throws RefusedException When it is none of them (422, at the key).
     *
     * @since  3.0.1
     */
    private function requireWord(string $field, string $value, array $words): void
    {
        if (!\in_array($value, $words, true)) {
            throw RefusedException::invalid(code: 'invalid', sentence: $field . ' must be one of: ' . implode(', ', $words), pointer: '/' . $field);
        }
    }

    /**
     * A method's id from the body: a whole number that names a payment method, or a shipping method, of the shop that
     * the payment or the shipment may name ({@see MethodState::refusing()}, the reader the order model asks): a
     * published or an unpublished one, an archived one or one in the trash only where it is in use already (the row is
     * on it, or a new row's order is).
     *
     * @param MethodKind $kind The kind of method the key names.
     * @param mixed $value The body's id_payment_method or id_shipment_method.
     * @param int $orderId The order of the route.
     * @param int $rowId The payment's or the shipment's id, 0 for a new one.
     *
     * @throws RefusedException When it names no method of the kind, or one the row may not take (422, at the key).
     *
     * @since  3.0.1
     */
    private function methodId(MethodKind $kind, mixed $value, int $orderId, int $rowId = 0): int
    {
        $id = \is_int($value) ? $value : (\is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/D', $value) === 1 ? (int) $value : 0);
        $stops = $id <= 0 || $id > 2147483647
            ? MethodState::MISSING
            : MethodState::refusing(kind: $kind->value, methodId: $id, rowId: $rowId, orderId: $orderId);

        if ($stops !== null) {
            $key = 'id_' . $kind->value . '_method';
            [$method, $row] = match ($kind) {
                MethodKind::Payment => ['payment method', 'payment'],
                MethodKind::Shipment => ['shipping method', 'shipment'],
            };

            throw RefusedException::invalid(code: 'invalid', sentence: match ($stops) {
                MethodState::MISSING => $key . ' must be the id of a ' . $method . ' of the shop. Nothing was saved.',
                MethodState::ARCHIVED => $key . ' names an archived ' . $method . ': only a ' . $row . ' that is on it already keeps it. Nothing was saved.',
                default => $key . ' names a ' . $method . ' in the trash: only a ' . $row . ' that is on it already keeps it. Nothing was saved.',
            }, pointer: '/' . $key);
        }

        return $id;
    }

    /**
     * Run a removal on the order model, what stopped it answered as runOrderWrite() answers it
     * ({@see self::writeStopped()}).
     *
     * @param string $method deleteOrderPayment or deleteOrderShipment.
     * @param int $rowId The payment or the parcel.
     * @param int $orderId The order it belongs to.
     *
     * @throws Save When the model refuses the removal (409) or it failed (500).
     *
     * @since  3.0.0
     */
    private function runOrderRemoval(string $method, int $rowId, int $orderId): void
    {
        $model = $this->orderModel();
        $told = \count($this->app->getMessageQueue());

        if (!$model->$method($rowId, $orderId)) {
            throw $this->writeStopped(model: $model, orderId: $orderId, queued: PaymentLedger::queuedRefusal(app: $this->app, told: $told));
        }
    }

    /**
     * Return money against a payment.
     *
     * POST v1/alfa/orders/:id/payments/:paymentId/refund
     * {amount?, reason?, id_document?}
     *
     * Omitting the amount (or sending null) refunds the whole remaining
     * refundable amount of that payment. Sending 0 is a 422 at the amount: a
     * zero refund does not exist, and a zero never means "everything".
     *
     * RECORDS money only; it calls no gateway. Move the money at the provider
     * first, then post it here. While a provider has reported a refund on this
     * order that the books do not hold, no refund is recorded here: 409 with the
     * reason (PaymentLedger::refundStartRefusal()). Nor is one beyond what the
     * order may still refund once its pending provider refunds are reserved: the
     * refusal names them (PaymentLedger::refundableNow()).
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function refundPayment()
    {
        $orderId = $this->requireOrderId();
        $payment = $this->requireOwnedPayment($orderId);

        $body = $this->body();

        // The audit row inherits the original's method, and create() only
        // snapshots the name when that id is non-zero. payment_method is NOT
        // NULL with no default, so a method-less original fails the INSERT
        // AFTER the parent has been flipped, bouncing the order's status.
        if ((int) $payment->id_payment_method <= 0) {
            throw new Save(StaffWords::alone(StaffWords::of('COM_ALFA_REFUSE_REFUND_NO_METHOD', (int) $payment->id)), 409);
        }

        $remainder = PaymentLedger::refundableRemainder((int) $payment->id);
        $amount = null;

        // ONLY an absent (or explicitly null) amount means "everything left".
        // A zero is a validation error, not a full refund: a monetary zero must
        // never stand for "no amount was supplied".
        if (\array_key_exists('amount', $body) && $body['amount'] !== null) {
            $amount = $this->refundAmount($body['amount'], $remainder);
        }

        // refund_type is DERIVED from the amount, and "full" is what flips the
        // original to refunded, which cascades into the order status, the
        // customer email, stock release and download revocation. Accepting a
        // contradicting label silently would be the worst bug this endpoint
        // could have, so it is an assertion the caller has to get right.
        if (isset($body['refund_type'])) {
            // The ledger's own rule: full only when refunds alone cover the
            // payment, so a chargeback never makes one full.
            $implied = PaymentLedger::refundTypeFor(paymentId: (int) $payment->id, amount: $amount);

            if ((string) $body['refund_type'] !== $implied) {
                throw new Save(
                    sprintf('refund_type is derived from the amount; this refund is "%s"', $implied),
                    409,
                );
            }
        }

        $failures = LedgerFailures::count();

        // What is thrown past the ledger's answer comes after the refund's row: its payment was not marked refunded.
        $result = $this->attempt(
            work: static fn (): array => PaymentLedger::refundPayment(
                (int) $payment->id,
                $amount,
                [
                    // varchar(255); a longer reason is a strict-mode INSERT failure
                    // that unwinds the parent flip with it.
                    'reason' => mb_substr(trim((string) ($body['reason'] ?? '')), 0, 255),
                    'document' => (int) ($body['id_document'] ?? 0),

                    // False: this verb books, it never moves money. True would
                    // suppress the compensating rollback.
                    'gateway_moved' => false,
                ],
            ),
            what: 'Order #' . $orderId . ': the refund of payment #' . (int) $payment->id . ' did not finish over REST',
            category: 'com_alfa.payments',
        );

        $this->assertRefundOutcome(result: $result, failed: LedgerFailures::count() > $failures);

        return $this->displayItem($orderId);
    }

    /**
     * Move a payment to another transaction_status, exactly once.
     *
     * POST v1/alfa/orders/:id/payments/:paymentId/settle
     * {to_status, from_status?, transaction_id?, note?}
     *
     * Compare-and-set, because a gateway webhook and this verb reach the same
     * row concurrently; a plain update lets both through and fires the status
     * automation, the customer email and the entitlement grant twice.
     *
     * A REFUND row is the exception. This verb is staff's act (or an
     * integration's), never a provider confirming money that has already
     * moved, and the ledger's compare-and-set is the door of a payment
     * plugin's confirmation: a refund settled through it would be written
     * even against a voided credit note. So a refund is written through the
     * ledger's update(), the order screen's door, and judged as a settle
     * there is; a refusal answers 422 with the ledger's own sentence. A
     * refund row drives no status automation, mail or entitlement, which is
     * what the compare-and-set exists to keep from happening twice.
     *
     * The verb is a staff entry point: its write, by either door, is held to
     * the ledger's staff guard (PaymentLedger::staffWriteRefusal()).
     * A gateway payment's provider transaction id is not cleared or
     * changed here, and a gateway payment's refund is not moved into a
     * settled status: 422 with the ledger's sentence.
     *
     * While a provider has reported a refund on the order that the books do not
     * hold, a failed or cancelled refund is not brought back: 409 with the
     * block's reason (PaymentLedger::staffRefundRefusal()); nor beyond what the
     * order may still refund once its pending provider refunds are reserved:
     * 409 naming them (PaymentLedger::staffRefundReservedRefusal()).
     *
     * A payment or an authorization set to cancelled or failed is asked of its plugin first (onAdminPaymentCancel): a
     * refusal answers 409 with the plugin's reason, and what the plugin says when it allows is in meta.warnings
     * (gateway_notice). While that plugin is disabled or not installed the change is written, and meta.warnings says
     * that it was not asked (gateway_not_asked).
     *
     * A to_status that is no payment status answers 422 at its pointer. A write that failed answers 500, its reason in
     * the log.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function settlePayment()
    {
        $orderId = $this->requireOrderId();
        $payment = $this->requireOwnedPayment($orderId);
        $body = $this->body();

        // The settle's rules are the ledger's: this verb words its outcome in HTTP.
        $result = PaymentLedger::staffSettle(
            payment: $payment,
            orderId: $orderId,
            toStatus: (string) ($body['to_status'] ?? ''),
            fromStatus: (string) ($body['from_status'] ?? ''),
            transactionId: isset($body['transaction_id']) ? (string) $body['transaction_id'] : null,
            note: isset($body['note']) ? (string) $body['note'] : null,
        );

        if (!$result->settled()) {
            throw match ($result->outcome) {
                StaffSettleResult::UNKNOWN_STATUS => RefusedException::invalid(code: 'invalid', sentence: $result->sentence, pointer: '/to_status'),
                StaffSettleResult::REFUSED => new Save($result->sentence, 422),
                StaffSettleResult::FAILED => new Save(Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED'), 500),
                default => new Save($result->sentence, 409),
            };
        }

        return $this->displayItem($orderId);
    }

    /**
     * Change the order's status through the transition funnel.
     *
     * POST v1/alfa/orders/:id/status
     * {id_order_status, note?, note_to_customer?, notify_customer?, force?, silent?}
     *
     * note is the change's internal line on the history; note_to_customer is printed in the customer's status e-mail
     * (its note position) and kept on the history as the customer's. notify_customer true e-mails the customer
     * about the change whatever the status says, false leaves the customer out (as silent does); absent, the status
     * decides.
     *
     * Deliberately not a PATCH of the column: the fat save path always
     * force()s, so it reinstates cancelled orders with no client opt-in, and
     * it re-derives the invoice address on every write.
     *
     * A 200 here means the status changed, and everything the change owes
     * was written with it, in the same transaction, as tasks: the stock
     * step, the e-mails, document issuance and the plugin reactions. They
     * run once that transaction has committed, before this answer, and
     * meta.tasks lists each with the state it ended in. One that failed or
     * whose outcome is unknown waits for staff in Background; none is
     * lost when the request ends early, because a later tick recovers it.
     *
     * @return static
     *
     * @since  2.0.0
     */
    public function changeStatus()
    {
        $orderId = $this->requireOrderId();
        $body = $this->body();

        $toStatusId = (int) ($body['id_order_status'] ?? 0);

        if ($toStatusId <= 0) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'id_order_status is required', pointer: '/id_order_status');
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $current = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id_order_status', 'state']))
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadObject();

        if ($current === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        // An order that names no currency is not moved, nor answered as it
        // stands: asked before anything else is weighed. The transition
        // refuses it too.
        OrderCurrency::of(orderId: $orderId);

        // Transition never validates the target. An unknown id writes a
        // dangling FK, reads as stock_operation 0, emails nothing and issues
        // nothing: a silent half-transition that looks like a success.
        if (OrderStatusHelper::getById($toStatusId) === null) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'id_order_status names no order status: ' . $toStatusId, pointer: '/id_order_status');
        }

        $fromStatusId = (int) $current->id_order_status;

        if ($fromStatusId === $toStatusId) {
            return $this->displayItem($orderId);
        }

        $forced = (bool) ($body['force'] ?? false);

        // The transition's own rule: leaving the cancelled family needs force().
        if (!$forced && Transition::leavesCancelledFamily(fromStatusId: $fromStatusId, toStatusId: $toStatusId)) {
            throw new Save('Order is in the cancelled family; send "force": true to reinstate it', 409);
        }

        $transition = Transition::for($orderId)
            ->to($toStatusId)
            ->byUser((int) $this->app->getIdentity()->id);

        if (isset($body['note'])) {
            $transition->note((string) $body['note']);
        }

        // The note the customer reads, in the status e-mail and on the history.
        if (\is_string($body['note_to_customer'] ?? null) && trim($body['note_to_customer']) !== '') {
            $transition->customerNote($body['note_to_customer']);
        }

        // Suppresses the customer status email ONLY: the staff the status
        // tells are still sent theirs. Stock, entitlements, document issuance, both activity
        // rows and the plugin event all still fire. notify_customer true tells the customer
        // even on a status that does not by itself.
        if (!empty($body['silent']) || (\array_key_exists('notify_customer', $body) && !$body['notify_customer'])) {
            $transition->silentCustomer();
        } elseif (!empty($body['notify_customer'])) {
            $transition->tellCustomer();
        }

        if ($forced) {
            $transition->force();
        }

        $moved = $this->attempt(
            work: static fn (): bool => $transition->save(),
            what: 'Order #' . $orderId . ' was not moved to status ' . $toStatusId . ' over REST',
            failed: 'COM_ALFA_ERROR_ORDER_SAVE_FAILED',
            category: 'com_alfa.orders',
        );

        if (!$moved) {
            $refusal = $transition->refusal();

            // Moved there by someone else between the read above and the transition's lock: as asked.
            if ($refusal === null && AdminOrderModel::persistedStatus($orderId) === $toStatusId) {
                return $this->displayItem($orderId);
            }

            throw new Save(StaffWords::of(
                'COM_ALFA_ORDER_STATUS_NOT_MOVED',
                $orderId,
                OrderStatusHelper::name($fromStatusId),
                OrderStatusHelper::name($toStatusId),
                StaffWords::reason(StaffWords::read($refusal ?? NotificationText::of('COM_ALFA_REFUSE_STATUS_LOG'))),
            ), 409);
        }

        // An order moved to a cancelled status keeps its shipments as they are, and no carrier is asked: the ones a
        // carrier may still hold are named in meta.warnings.
        $leftOpen = $transition->shipmentsLeftOpen();

        if ($leftOpen !== null) {
            WriteWarnings::note(code: WriteWarnings::SHIPMENTS_LEFT_OPEN, detail: StaffWords::read($leftOpen), pointer: '/id_order_status');
        }

        return $this->displayItem($orderId);
    }

    //  Helpers

    /**
     * Record a card dispute by hand on a payment of the order.
     *
     * POST v1/alfa/orders/:id/payments/:paymentId/disputes
     * {state: inquiry|open, amount, currency?, reason?, reason_text?, reference?, evidence_due_by?, fee?, fee_currency?, note?}
     *
     * The amount is the disputed amount as the bank's letter or the provider states it, in the currency named (the
     * order's when none); the deadline is UTC Y-m-d H:i:s. The payment stays paid while the bank decides: the money
     * moves only when the dispute is closed as lost. 200 with the whole order; 422 led by the field; 409 with the
     * refusal's code in meta.code; 503 with Retry-After when the order was busy.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function recordDispute()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $payment = $this->requireOwnedPayment($orderId);
            $body = $this->disputeBody(fields: ['state', 'amount', 'currency', 'reason', 'reason_text', 'reference', 'evidence_due_by', 'fee', 'fee_currency', 'note'], required: ['state', 'amount']);

            if (!\in_array($body['state'], ['inquiry', 'open'], true)) {
                $this->refuseField(field: 'state', sentence: 'a dispute recorded by hand is an inquiry or open (a chargeback)');
            }

            return $this->disputeAct(orderId: $orderId, act: 'record', payment: $payment, dispute: null, values: $this->disputeValues(body: $body) + ['kind' => $body['state']]);
        });
    }

    /**
     * Change a dispute recorded by hand, or give a lost dispute its amount in the order's currency.
     *
     * PATCH v1/alfa/orders/:id/disputes/:disputeId
     * {amount?, currency?, reason?, reason_text?, reference?, evidence_due_by?, fee?, fee_currency?, note?} or
     * {amount_in_order_currency}
     *
     * A dispute that follows its provider takes its facts from the provider: 409 dispute_follows_provider, except its
     * amount in the order's currency while it waits for it.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function changeDispute()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $dispute = $this->requireOwnedDispute(orderId: $orderId);
            $payment = $this->requireDisputedPayment(dispute: $dispute);
            $body = $this->disputeBody(fields: ['amount', 'currency', 'reason', 'reason_text', 'reference', 'evidence_due_by', 'fee', 'fee_currency', 'note', 'amount_in_order_currency'], required: []);

            if (\array_key_exists('amount_in_order_currency', $body)) {
                if (\count($body) > 1) {
                    $this->refuseField(field: 'amount_in_order_currency', sentence: 'the amount in the order\'s currency is sent alone');
                }

                $amount = $this->decimalField(body: $body, field: 'amount_in_order_currency');

                if ($amount === '') {
                    $this->refuseField(field: 'amount_in_order_currency', sentence: 'a decimal text such as "49.90"');
                }

                return $this->disputeAct(orderId: $orderId, act: 'amount', payment: $payment, dispute: $dispute, values: ['amount' => $amount], amountField: 'amount_in_order_currency');
            }

            // A field left out keeps its value: the amount as stated, in the currency it was stated in (the amount in the
            // order's currency is the ledger's, never sent back as the stated one).
            $values = $this->disputeValues(body: $body) + [
                'amount' => PublishedDecimal::decimal((string) $dispute->stated_amount),
                'currency' => (string) $dispute->stated_currency,
                'reason_code' => (string) $dispute->reason_code,
                'reason_text' => (string) $dispute->reason_text,
                'reference' => (string) ($dispute->reference ?? ''),
                'evidence_due_by' => (string) ($dispute->evidence_due_by ?? ''),
                'fee_amount' => $dispute->fee_amount !== null ? PublishedDecimal::decimal((string) $dispute->fee_amount) : '',
                'fee_currency' => (string) ($dispute->fee_currency ?? ''),
            ];

            return $this->disputeAct(orderId: $orderId, act: 'change', payment: $payment, dispute: $dispute, values: $values);
        });
    }

    /**
     * Mark the evidence of a dispute sent.
     *
     * POST v1/alfa/orders/:id/disputes/:disputeId/evidence
     * {sent_at?, note?, reopen?}: sent_at UTC Y-m-d H:i:s, now when left out.
     *
     * Evidence on a decided case (won or lost) opens a new round, as Reopen does on the order screen, which offers only
     * Reopen for it: it is refused (422, /reopen) unless the body asks it with "reopen": true; "reopen" on a case not
     * decided is refused too.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function disputeEvidence()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $dispute = $this->requireOwnedDispute(orderId: $orderId);
            $body = $this->disputeBody(fields: ['sent_at', 'note', 'reopen'], required: []);
            $decided = \in_array((string) $dispute->state, [DisputeLedger::STATE_WON, DisputeLedger::STATE_LOST], true);

            if (\array_key_exists('reopen', $body) && !\is_bool($body['reopen'])) {
                $this->refuseField(field: 'reopen', sentence: 'true or false');
            }

            $reopen = ($body['reopen'] ?? false) === true;

            if ($decided && !$reopen) {
                $this->refuseField(field: 'reopen', sentence: sprintf('dispute #%d is %s: evidence on a decided case opens a new round; send "reopen": true, or reopen it first', (int) $dispute->id, (string) $dispute->state));
            }

            if ($reopen && !$decided) {
                $this->refuseField(field: 'reopen', sentence: DisputeLedger::notDecided(dispute: $dispute));
            }

            return $this->disputeAct(orderId: $orderId, act: 'evidence', payment: $this->requireDisputedPayment(dispute: $dispute), dispute: $dispute, values: [
                'evidence_sent_at' => $this->utcField(body: $body, field: 'sent_at'),
                'note' => (string) ($body['note'] ?? ''),
            ]);
        });
    }

    /**
     * Close a dispute with the outcome.
     *
     * POST v1/alfa/orders/:id/disputes/:disputeId/close
     * {outcome: won|lost|inquiry_ended|in_error, amount?, fee_returned?, note?}
     *
     * The amount, on a lost dispute recorded by hand only (a provider's dispute books the provider's amount: 409
     * dispute_follows_provider). A repeat of the same close answers 200 and books nothing.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function closeDispute()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $dispute = $this->requireOwnedDispute(orderId: $orderId);
            $body = $this->disputeBody(fields: ['outcome', 'amount', 'fee_returned', 'note'], required: ['outcome']);

            if (!\in_array($body['outcome'], ['won', 'lost', DisputeLedger::CLOSED_INQUIRY_ENDED, DisputeLedger::CLOSED_IN_ERROR], true)) {
                $this->refuseField(field: 'outcome', sentence: 'the outcome is won, lost, inquiry_ended or in_error');
            }

            if (\array_key_exists('amount', $body)) {
                if ($body['outcome'] !== 'lost') {
                    $this->refuseField(field: 'amount', sentence: 'an amount is given only with the outcome lost');
                }

                if (DisputeLedger::followsProvider(record: $dispute)) {
                    $this->answerCodedRefusal(code: DisputeVerdict::CODE_FOLLOWS_PROVIDER, sentence: StaffWords::of('COM_ALFA_REFUSE_DISPUTE_PROVIDER_AMOUNT', (int) $dispute->id));

                    return $this;
                }
            }

            return $this->disputeAct(orderId: $orderId, act: 'close', payment: $this->requireDisputedPayment(dispute: $dispute), dispute: $dispute, values: [
                'outcome' => $body['outcome'],
                'amount' => $this->decimalField(body: $body, field: 'amount'),
                'fee_returned' => $this->decimalField(body: $body, field: 'fee_returned'),
                'note' => (string) ($body['note'] ?? ''),
            ]);
        });
    }

    /**
     * Open a won or lost dispute again for a new round; the case keeps its last decision until the bank decides again.
     *
     * POST v1/alfa/orders/:id/disputes/:disputeId/reopen
     * {evidence_due_by?, note?}
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function reopenDispute()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $dispute = $this->requireOwnedDispute(orderId: $orderId);
            $body = $this->disputeBody(fields: ['evidence_due_by', 'note'], required: []);

            return $this->disputeAct(orderId: $orderId, act: 'reopen', payment: $this->requireDisputedPayment(dispute: $dispute), dispute: $dispute, values: [
                'evidence_due_by' => $this->utcField(body: $body, field: 'evidence_due_by'),
                'note' => (string) ($body['note'] ?? ''),
            ]);
        });
    }

    /**
     * Answer whether a provider's dispute that waits for it is the same case as a dispute recorded by hand.
     *
     * POST v1/alfa/orders/:id/disputes/:disputeId/reconcile
     * {same_as: <id of the dispute recorded by hand>} or {different: true}
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function reconcileDispute()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $dispute = $this->requireOwnedDispute(orderId: $orderId);
            $body = $this->disputeBody(fields: ['same_as', 'different'], required: []);
            $same = \array_key_exists('same_as', $body);
            $different = \array_key_exists('different', $body);

            if ($same === $different) {
                $this->refuseField(field: $same ? 'different' : 'same_as', sentence: 'send either same_as with the dispute recorded by hand, or different: true');
            }

            if ($same && (!\is_int($body['same_as']) || $body['same_as'] <= 0)) {
                $this->refuseField(field: 'same_as', sentence: 'the id of a dispute recorded by hand, a positive integer');
            }

            if ($different && $body['different'] !== true) {
                $this->refuseField(field: 'different', sentence: 'true');
            }

            return $this->disputeAct(orderId: $orderId, act: $same ? 'same' : 'different', payment: $this->requireDisputedPayment(dispute: $dispute), dispute: $dispute, values: ['same_as' => $same ? $body['same_as'] : 0]);
        });
    }

    /**
     * Add a coupon to a placed order, or put it in place of one the order holds.
     *
     * POST v1/alfa/orders/:id/coupons
     * {code, replaces?}: replaces, the id of a coupon in the order's coupons block that the code takes the place of.
     *
     * The order screen's Coupons card, with its rules ({@see OrderCoupons::add()}): the code is asked of the rules
     * engine as the storefront asks a cart's code (the order's customer and customer groups, the rule's window,
     * targeting, usage limits and conditions on the order's lines). A code the order does not take answers 409, the
     * order screen's sentence as the title and the reason's stable code in meta.code (not_found, expired,
     * usage_limit_reached, not_combinable, nothing_off, on_order, shares_not_kept and the others), which a client
     * branches on. A code put in place of another that is refused leaves the other on the order.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function addCoupon()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $body = $this->body();

            foreach (array_keys($body) as $key) {
                if (!\in_array((string) $key, ['code', 'replaces'], true)) {
                    $this->refuseField(field: (string) $key, sentence: 'not a field of this request; it takes code, replaces');
                }
            }

            if (!\is_string($body['code'] ?? null) || trim($body['code']) === '') {
                $this->refuseField(field: 'code', sentence: \array_key_exists('code', $body) ? 'a code as text' : 'required');
            }

            if (\array_key_exists('replaces', $body) && (!\is_int($body['replaces']) || $body['replaces'] <= 0)) {
                $this->refuseField(field: 'replaces', sentence: 'the id of a coupon on the order, a positive integer');
            }

            $this->couponLanguage();
            $result = $this->attempt(
                work: static fn (): object => OrderCoupons::add(orderId: $orderId, code: $body['code'], replaces: (int) ($body['replaces'] ?? 0)),
                what: 'Order #' . $orderId . ': a coupon was not added over REST',
                failed: 'COM_ALFA_ERROR_ORDER_SAVE_FAILED',
                category: 'com_alfa.orders',
            );

            if ($result->outcome !== CouponOutcome::APPLIED) {
                $this->answerCodedRefusal(code: $result->outcome, sentence: Text::_(OrderCoupons::refusalKey($result->outcome)));

                return $this;
            }

            return $this->displayItem($orderId);
        });
    }

    /**
     * Remove a coupon from a placed order.
     *
     * DELETE v1/alfa/orders/:id/coupons/:couponId, the id of the coupon in the order's coupons block.
     *
     * The order screen's removal ({@see OrderCoupons::remove()}): the coupon's row stays, marked removed, with its
     * shares, and the rule's usage no longer counts it. A coupon the order does not hold (removed already, or never
     * there) is not found; one on an order whose coupons may not change answers 409 with meta.code shares_not_kept.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function removeCoupon()
    {
        $orderId = $this->requireOrderId();
        $couponId = $this->requireSubId('couponId');
        $this->couponLanguage();
        $outcome = $this->attempt(
            work: static fn (): string => OrderCoupons::remove(orderId: $orderId, orderRuleId: $couponId),
            what: 'Order #' . $orderId . ': coupon #' . $couponId . ' was not removed over REST',
            failed: 'COM_ALFA_ERROR_ORDER_SAVE_FAILED',
            category: 'com_alfa.orders',
        );

        if ($outcome === OrderCoupons::GONE) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        if ($outcome !== OrderCoupons::REMOVED) {
            $this->answerCodedRefusal(code: $outcome, sentence: Text::_(OrderCoupons::refusalKey($outcome)));

            return $this;
        }

        return $this->displayItem($orderId);
    }

    /**
     * Pay the order from its customer's credit account: the payments panel's Pay from credit.
     *
     * POST v1/alfa/orders/:id/credit-payments {amount}
     *
     * The amount is in the credit account's money (the shop's currency), a number or a decimal string at most that
     * money's scale, never rounded; one that is not is refused at /amount (422). The spend is the ledger's (CustomerCreditLedger::payOrder(), the one the button
     * runs): refused 409 with its plain reason (a guest order, more than the order owes or the account holds, an order in
     * another currency). Answers the order, with meta.credit_payment: the payment row's id, the amount and the account's
     * balance after it.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function payFromCredit()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $body = $this->body();

            foreach (array_keys($body) as $key) {
                if ((string) $key !== 'amount') {
                    $this->refuseField(field: (string) $key, sentence: 'not a field of this request; it takes amount');
                }
            }

            if (!\array_key_exists('amount', $body)) {
                $this->refuseField(field: 'amount', sentence: 'required');
            }

            $wallet = Currency::getDefault();

            try {
                $amount = OrderCreateParts::amount(value: $body['amount'], field: 'amount', currency: $wallet);
            } catch (InvalidArgumentException $e) {
                $this->refuseField(field: 'amount', sentence: ErrorText::of($e));
            }

            if (!$amount->isPositive()) {
                $this->refuseField(field: 'amount', sentence: 'an amount greater than zero');
            }

            $result = $this->attempt(
                work: static fn (): object => CustomerCreditLedger::payOrder(orderId: $orderId, amount: $amount),
                what: 'Order #' . $orderId . ' was not paid from customer credit over REST',
                failed: 'COM_ALFA_ORDER_CREDIT_NOT_SPENT',
                refusal: static fn (Throwable $e): ?Save => $e instanceof CreditNoteRefusedException
                    ? new Save(StaffWords::alone($e->reason()), Refusal::CONFLICT, $e) : null,
                category: 'com_alfa.credit',
            );

            $this->displayItem($orderId);
            ApiDocument::of($this->app->getDocument())->addMeta('credit_payment', [
                'payment_id' => (int) $result->payment_id,
                'amount' => PublishedDecimal::money(Money::of((string) $result->entry->amount, $wallet)->abs()),
                'balance_after' => PublishedDecimal::money(Money::of((string) $result->entry->balance_after, $wallet)),
            ]);

            return $this;
        });
    }

    /**
     * Issue a document on the order: the Documents panel's Issue Document form, run by its code
     * (OrderDocumentIssue::issue()).
     *
     * POST v1/alfa/orders/:id/documents
     * {doc_type, id_series?, lines: {"<line id>": quantity}, charges?: {"shipping": [ids], "fees": [ids]}, print_note?,
     *  ...a sales document's: is_combined?, buyer_name?, buyer_vat_number?, buyer_tax_office?, buyer_activity?,
     *  buyer_email?,
     *  ...a credit's: id_corrects, credit_destination? ("credit_account", or "" to refund by hand), charges.amounts?,
     *  ...where the type shows the movement block: movement_purpose?, carrier_name?, vehicle_number?}
     *
     * lines are the order's lines by their id, each with its quantity: on a credit, lines the corrected document
     * charged (the credit form's picks; a line it did not charge is refused). A buyer name or e-mail not sent is the one
     * the form opens on (OrderModel::documentBuyer()). A field the type does not take is refused at its pointer (422), as
     * the form does not show it. The issuer's refusals answer 409 in the operator's words, nothing issued; an external
     * issuer (documents_issuer) answers 409 too. Answers the order, with meta.document (the issued document's id,
     * number, type and total) and, for a credit note sent to the customer's account, meta.credit_pay_in: paid_in with
     * the balance after it, already_paid_in, waits (the note's row offers the pay-in again) or refused, with the reason.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function issueDocument()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $this->requireIssuer();
            $body = $this->body();
            $docType = $body['doc_type'] ?? null;

            if (!\is_string($docType) || !\in_array($docType, DocumentHelper::types(), true)) {
                $this->refuseField(field: 'doc_type', sentence: 'a document type\'s alias: ' . implode(', ', DocumentHelper::types()));
            }

            $isCredit = \in_array($docType, DocumentHelper::creditTypes(), true);
            $isCombined = ($body['is_combined'] ?? false) === true || ($body['is_combined'] ?? 0) === 1;
            $fields = ['doc_type', 'id_series', 'lines', 'charges', 'print_note'];
            $fields = array_merge($fields, $isCredit ? ['id_corrects', 'credit_destination'] : array_merge(['is_combined'], VoidAndReplace::EDITABLE_BUYER));

            if (AdminOrderModel::issueFormShowsMovement(docType: $docType, isCombined: $isCombined)) {
                array_push($fields, 'movement_purpose', 'carrier_name', 'vehicle_number');
            }

            foreach (array_keys($body) as $key) {
                if (!\in_array((string) $key, $fields, true)) {
                    $this->refuseField(field: (string) $key, sentence: 'not a field of a ' . $docType . '; it takes ' . implode(', ', $fields));
                }
            }

            foreach (['id_series', 'id_corrects'] as $key) {
                if (\array_key_exists($key, $body) && (!\is_int($body[$key]) || $body[$key] < 0)) {
                    $this->refuseField(field: $key, sentence: 'an id, a whole number');
                }
            }

            // The type's rule, the one the issue enforces: a type that requires its original names it.
            if (DocumentHelper::requiresOriginal(docType: $docType) && (int) ($body['id_corrects'] ?? 0) <= 0) {
                $this->refuseField(field: 'id_corrects', sentence: 'required: the id of the document the credit corrects');
            }

            if (\array_key_exists('credit_destination', $body) && !\in_array($body['credit_destination'], ['', 'credit_account'], true)) {
                $this->refuseField(field: 'credit_destination', sentence: 'credit_account, or "" to refund by hand');
            }

            foreach (array_merge(['print_note', 'movement_purpose', 'carrier_name', 'vehicle_number'], VoidAndReplace::EDITABLE_BUYER) as $key) {
                if (\array_key_exists($key, $body) && !\is_string($body[$key])) {
                    $this->refuseField(field: $key, sentence: 'text');
                }
            }

            $buyer = [];

            if (!$isCredit) {
                // A buyer not sent is the one the form opens on.
                $buyer = array_intersect_key($body, array_flip(VoidAndReplace::EDITABLE_BUYER)) + $this->orderModel()->documentBuyer(orderId: $orderId);
            }

            $issued = $this->attemptDocument(
                work: fn (): object => OrderDocumentIssue::issue(
                    orderId:    $orderId,
                    docType:    $docType,
                    seriesId:   (int) ($body['id_series'] ?? 0),
                    lines:      $this->documentLines(value: $body['lines'] ?? null),
                    charges:    $this->documentCharges(value: $body['charges'] ?? [], isCredit: $isCredit),
                    isCombined: $isCombined,
                    movement:   array_intersect_key($body, array_flip(['movement_purpose', 'carrier_name', 'vehicle_number'])),
                    printNote:  (string) ($body['print_note'] ?? '') ?: null,
                    correctsId: (int) ($body['id_corrects'] ?? 0),
                    toCredit:   ($body['credit_destination'] ?? '') === 'credit_account',
                    buyer:      $buyer,
                    actorId:    (int) $this->app->getIdentity()->id,
                ),
                what: 'A ' . $docType . ' of order #' . $orderId . ' was not issued over REST',
            );

            $this->answerIssued(orderId: $orderId, document: $issued->document, payIn: $issued->toCredit);

            return $this;
        });
    }

    /**
     * The correction the order's documents call for, previewed, nothing issued: the correction modal.
     *
     * GET v1/alfa/orders/:id/correction?filter[source]=<document id>
     *
     * IncrementalCorrection::propose(), the modal's own proposal, for the order and, with filter[source], the document a
     * negative correction credits. Answers available; when it is, direction, the preview and the fingerprint the
     * issue confirms; when not, the reason and its sentence.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function correction()
    {
        $orderId = $this->requireOrderId();
        $filter = $this->input->get('filter', [], 'array');
        $sourceId = isset($filter['source']) ? (int) $filter['source'] : 0;
        $proposal = IncrementalCorrection::propose($orderId, $sourceId, $this->app->getIdentity());

        return $this->answer(data: [
            'id' => $orderId,
            'id_source' => $sourceId,
            'available' => (bool) $proposal->available,
            'reason' => $proposal->available ? null : (string) $proposal->reason,
            'sentence' => $proposal->available ? null : IncrementalCorrection::refusalSentence(proposal: $proposal),
            'direction' => $proposal->direction ?? null,
            'preview' => $proposal->preview ?? null,
            'fingerprint' => $proposal->available ? (string) $proposal->fingerprint : null,
        ]);
    }

    /**
     * Issue the correction previewed: the correction modal's Issue.
     *
     * POST v1/alfa/orders/:id/correction {fingerprint, id_source?}
     *
     * IncrementalCorrection::issue(): the proposal is derived again and issued only when its fingerprint is the one the
     * preview carried; otherwise nothing is issued and the answer is 409 with the sentence the modal shows and
     * meta.code, the reason. Answers the order, with meta.document.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function issueCorrection()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $this->requireIssuer();
            $body = $this->body();

            foreach (array_keys($body) as $key) {
                if (!\in_array((string) $key, ['fingerprint', 'id_source'], true)) {
                    $this->refuseField(field: (string) $key, sentence: 'not a field of this request; it takes fingerprint, id_source');
                }
            }

            if (!\is_string($body['fingerprint'] ?? null) || $body['fingerprint'] === '') {
                $this->refuseField(field: 'fingerprint', sentence: 'required: the fingerprint of the preview read at GET .../correction');
            }

            if (\array_key_exists('id_source', $body) && (!\is_int($body['id_source']) || $body['id_source'] < 0)) {
                $this->refuseField(field: 'id_source', sentence: 'an id, a whole number');
            }

            $result = $this->attemptDocument(
                work: fn (): object => IncrementalCorrection::issue($orderId, (int) ($body['id_source'] ?? 0), $body['fingerprint'], $this->app->getIdentity()),
                what: 'The correction of order #' . $orderId . ' was not issued over REST',
            );

            if ($result->issued === null) {
                $this->answerCodedRefusal(code: (string) $result->proposal->reason, sentence: IncrementalCorrection::refusalSentence(proposal: $result->proposal));

                return $this;
            }

            $this->answerIssued(orderId: $orderId, document: $result->issued, payIn: false);

            return $this;
        });
    }

    /**
     * The actions the payment and shipment plugins offer now on the order's rows, as the order screen's buttons show
     * them (ActionRegistry::orderActions()).
     *
     * GET v1/alfa/orders/:id/actions
     *
     * Answers {payments: {"<payment id>": [actions]}, shipments: {"<shipment id>": [actions]}}, each action with its
     * id, label, whether it is enabled, and the confirmation it asks. An action runs at POST
     * v1/alfa/orders/:id/payments/:paymentId/actions/:actionId or .../shipments/:shipmentId/actions/:actionId.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function actions()
    {
        $orderId = $this->requireOrderId();
        $order = $this->orderModel()->getItem($orderId);

        if (!$order || empty($order->id)) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $actions = ActionRegistry::orderActions(order: $order);

        return $this->answer(data: [
            'id' => $orderId,
            'payments' => (object) $actions['payments'],
            'shipments' => (object) $actions['shipments'],
        ]);
    }

    /**
     * Run a payment plugin's action on one of the order's payments, as its button runs it on the action page.
     *
     * POST v1/alfa/orders/:id/payments/:paymentId/actions/:actionId {once, fields?}
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function runPaymentAction()
    {
        return $this->runRowAction(group: 'alfa-payments', rowKey: 'payment_id', routeKey: 'paymentId');
    }

    /**
     * Run a shipment plugin's action on one of the order's shipments, as its button runs it on the action page.
     *
     * POST v1/alfa/orders/:id/shipments/:shipmentId/actions/:actionId {once, fields?}
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function runShipmentAction()
    {
        return $this->runRowAction(group: 'alfa-shipments', rowKey: 'shipment_id', routeKey: 'shipmentId');
    }

    /**
     * The order screen's words for a coupon's refusal: the administrator's language of the component.
     *
     * @since  3.0.0
     */
    private function couponLanguage(): void
    {
        $this->app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR, null, true);
    }

    /**
     * Run a verb that reads its body's fields (the dispute and coupon verbs): a field refusal is answered 422 with the
     * sentence led by the field's name and the field's JSON pointer.
     *
     * @param Closure $verb The verb's body.
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function fieldVerb(Closure $verb)
    {
        try {
            return $verb();
        } catch (Save $e) {
            $field = $this->takeRefusedField();

            if ($field === null) {
                throw $e;
            }

            $document = ApiDocument::of($this->app->getDocument());
            $document->setErrors([['title' => ErrorText::of($e), 'code' => 422, 'source' => ['pointer' => '/' . $field]]]);
            $this->app->setHeader('status', '422', true);

            return $this;
        }
    }

    /**
     * The field the last refusal named, cleared as it is read; null when a refusal named none.
     *
     * @since  3.0.0
     */
    private function takeRefusedField(): ?string
    {
        $field = $this->refusedField;
        $this->refusedField = null;

        return $field;
    }

    /**
     * Run a dispute act through the dispute model as the API user, and answer: the whole order when written, the
     * refusal otherwise.
     *
     * @param int $orderId The order.
     * @param string $act The act.
     * @param object $payment The disputed payment.
     * @param object|null $dispute The record; null for record.
     * @param array<string, mixed> $values The act's values.
     * @param string $amountField The body's field the amount came from, which a refusal of it names.
     *
     * @return static
     *
     * @since  3.0.0
     */
    private function disputeAct(int $orderId, string $act, object $payment, ?object $dispute, array $values, string $amountField = 'amount')
    {
        $orderCurrency = OrderCurrency::of(orderId: $orderId);

        // A body states a point: an amount in the order's currency is read exactly, without the screen's comma, and handed
        // on in the order's money.
        if (($values['amount'] ?? '') !== '' && \in_array((string) ($values['currency'] ?? ''), ['', $orderCurrency->getCode()], true)) {
            try {
                $values['amount'] = PublishedDecimal::money(money: ExactMoney::of(value: (string) $values['amount'], currency: $orderCurrency));
            } catch (ExactMoneyRefusal $e) {
                // The reader's words already lead with the field.
                $this->refusedField = $amountField;

                throw new Save($e->words(field: $amountField), 422, $e);
            }
        }

        $model = $this->getModel('dispute', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof DisputeModel) {
            $model = Models::create(DisputeModel::class, ['ignore_request' => true]);
        }

        $verdict = $model->act(act: $act, payment: $payment, dispute: $dispute, values: $values, user: $this->app->getIdentity());

        if ($verdict->isWritten()) {
            return $this->displayItem($orderId);
        }

        if (\in_array($verdict->kind, [DisputeVerdict::LOCK_NOT_TAKEN, DisputeVerdict::WRITE_FAILED], true)) {
            $this->app->setHeader('Retry-After', '5', true);

            throw new Save(StaffWords::alone($verdict->message), 503);
        }

        $this->answerCodedRefusal(code: $verdict->code, sentence: $verdict->message);

        return $this;
    }

    /**
     * Answer a refused dispute or coupon act: 409, the sentence as the error's title and the refusal's stable code in
     * meta.code, which a client branches on, never on the sentence.
     *
     * @param string $code The code.
     * @param string $sentence The sentence, or a reason written to follow another sentence.
     *
     * @since  3.0.0
     */
    private function answerCodedRefusal(string $code, string $sentence): void
    {
        $document = ApiDocument::of($this->app->getDocument());
        $document->setErrors([['title' => StaffWords::alone($sentence), 'code' => 409]]);
        $document->addMeta('code', $code);
        $this->app->setHeader('status', '409', true);
    }

    /**
     * The JSON body of a dispute verb: only the fields it takes (a key the verb does not take, a key with a language
     * suffix included, answers 422), the required ones present.
     *
     * @param list<string> $fields The fields the verb takes.
     * @param list<string> $required The fields it needs.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function disputeBody(array $fields, array $required): array
    {
        $body = $this->body();

        foreach (array_keys($body) as $key) {
            if (!\in_array((string) $key, $fields, true)) {
                $this->refuseField(field: (string) $key, sentence: 'not a field of this request; it takes ' . implode(', ', $fields));
            }
        }

        foreach ($required as $field) {
            if (!\array_key_exists($field, $body) || $body[$field] === null || $body[$field] === '') {
                $this->refuseField(field: $field, sentence: 'required');
            }
        }

        foreach (['state', 'currency', 'reason', 'reason_text', 'reference', 'fee_currency', 'note', 'outcome'] as $text) {
            if (\array_key_exists($text, $body) && !\is_string($body[$text])) {
                $this->refuseField(field: $text, sentence: 'a string');
            }
        }

        return $body;
    }

    /**
     * The dispute model's values from a body's facts, by the form's names.
     *
     * @param array<string, mixed> $body The body.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function disputeValues(array $body): array
    {
        $values = [];

        if (\array_key_exists('amount', $body)) {
            $values['amount'] = $this->decimalField(body: $body, field: 'amount');
        }

        if (\array_key_exists('currency', $body)) {
            if (preg_match('/^[A-Z]{3}$/', (string) $body['currency']) !== 1) {
                $this->refuseField(field: 'currency', sentence: 'an ISO 4217 code, as EUR');
            }

            $values['currency'] = $body['currency'];
        }

        if (\array_key_exists('reason', $body)) {
            if (!\in_array($body['reason'], DisputeLedger::REASONS, true)) {
                $this->refuseField(field: 'reason', sentence: 'one of ' . implode(', ', DisputeLedger::REASONS));
            }

            $values['reason_code'] = $body['reason'];
        }

        foreach (['reason_text' => 'reason_text', 'reference' => 'reference', 'note' => 'note'] as $field => $name) {
            if (\array_key_exists($field, $body)) {
                $values[$name] = (string) $body[$field];
            }
        }

        if (\array_key_exists('evidence_due_by', $body)) {
            $values['evidence_due_by'] = $this->utcField(body: $body, field: 'evidence_due_by');
        }

        if (\array_key_exists('fee', $body)) {
            $values['fee_amount'] = $this->decimalField(body: $body, field: 'fee');
            $values['fee_currency'] = (string) ($body['fee_currency'] ?? '');
        }

        return $values;
    }

    /**
     * A decimal field of a body as text: a JSON string of digits, or a JSON number; '' when absent or null.
     *
     * @param array<string, mixed> $body The body.
     * @param string $field The field.
     *
     * @since  3.0.0
     */
    private function decimalField(array $body, string $field): string
    {
        $value = $body[$field] ?? null;

        if ($value === null) {
            return '';
        }

        $text = \is_int($value) ? (string) $value : (\is_string($value) ? $value : '');

        if (preg_match('/^\d{1,16}(\.\d{1,8})?$/', $text) !== 1) {
            $this->refuseField(field: $field, sentence: 'a decimal text such as "49.90"');
        }

        return $text;
    }

    /**
     * A UTC time field of a body, Y-m-d H:i:s; '' when absent or null.
     *
     * @param array<string, mixed> $body The body.
     * @param string $field The field.
     *
     * @since  3.0.0
     */
    private function utcField(array $body, string $field): string
    {
        $value = $body[$field] ?? null;

        if ($value === null) {
            return '';
        }

        $parsed = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC')) : false;

        if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $value) {
            $this->refuseField(field: $field, sentence: 'a UTC time as Y-m-d H:i:s');
        }

        return (string) $value;
    }

    /**
     * Refuse a field: 422, the sentence led by the field's name, with its JSON pointer ({@see self::fieldVerb()}).
     *
     * @param string $field The field.
     * @param string $sentence What is wrong.
     *
     * @throws Save Always.
     *
     * @since  3.0.0
     */
    private function refuseField(string $field, string $sentence): never
    {
        $this->refusedField = $field;

        throw new Save($field . ': ' . $sentence, 422);
    }

    /**
     * Resolve the :disputeId route variable against the :id order: a dispute of another order is not found.
     *
     * @param int $orderId The order the dispute must belong to.
     *
     * @since  3.0.0
     */
    private function requireOwnedDispute(int $orderId): object
    {
        $dispute = DisputeLedger::get(disputeId: $this->requireSubId('disputeId'));

        if ($dispute === null || (int) $dispute->id_order !== $orderId) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $dispute;
    }

    /**
     * The payment a dispute names.
     *
     * @param object $dispute The record.
     *
     * @since  3.0.0
     */
    private function requireDisputedPayment(object $dispute): object
    {
        $payment = PaymentLedger::get((int) $dispute->id_payment);

        if (!$payment) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $payment;
    }

    /**
     * Resolve the :paymentId route variable against the :id order.
     *
     * Neither the ledger's load() nor updateIfStatus() nor refundPayment()
     * scopes anything to a caller-supplied order; they all read id_order off
     * the row. Without this check /orders/999/payments/5/refund refunds order
     * 1's payment and answers with order 999.
     *
     * @param int $orderId The order the payment must belong to.
     *
     * @return object The payment row, with amount hydrated to Money.
     *
     * @since  2.0.0
     */
    private function requireOwnedPayment(int $orderId): object
    {
        $payment = PaymentLedger::get($this->requireSubId('paymentId'));

        if (!$payment || (int) $payment->id_order !== $orderId) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $payment;
    }

    /**
     * Resolve the :lineId route variable against the :id order.
     *
     * saveOrderItem() loads an existing line by PK alone and writes the
     * id_order it is handed, so an unscoped call could re-point another
     * order's line into this one.
     *
     * @param int $orderId The order the line must belong to.
     *
     * @return object The order-item row.
     *
     * @since  2.0.0
     */
    private function requireOwnedLine(int $orderId): object
    {
        $lineId = $this->requireSubId('lineId');
        $db = Factory::getContainer()->get('DatabaseDriver');

        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'id_order', 'id_item', 'id_combination', 'quantity', 'unit_price_tax_incl']))
                ->from($db->quoteName('#__alfa_order_items'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $lineId, ParameterType::INTEGER),
        )->loadObject();

        if (!$row || (int) $row->id_order !== $orderId) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $row;
    }

    /**
     * Resolve the :shipmentId route variable against the :id order.
     *
     * ShipmentLedger::update() writes by PK and accepts an id_order, so an
     * unscoped call would move another order's parcel into this one.
     *
     * @param int $orderId The order the shipment must belong to.
     *
     * @return object The shipment row.
     *
     * @since  2.0.0
     */
    private function requireOwnedShipment(int $orderId): object
    {
        $shipmentId = $this->requireSubId('shipmentId');
        $db = Factory::getContainer()->get('DatabaseDriver');

        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'id_order', 'status']))
                ->from($db->quoteName('#__alfa_order_shipments'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $shipmentId, ParameterType::INTEGER),
        )->loadObject();

        if (!$row || (int) $row->id_order !== $orderId) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $row;
    }

    /**
     * Translate a refund verdict into an HTTP outcome.
     *
     * Collapsing these loses the distinction that matters most: an idempotent
     * replay is a success, while "the money moved but the books refused" must
     * never be presented as retryable.
     *
     * @param array $result The verdict from PaymentLedger::refundPayment().
     * @param bool $failed Whether a write of the ledger failed while it ran ({@see LedgerFailures}).
     *
     * @since  2.0.0
     */
    private function assertRefundOutcome(array $result, bool $failed): void
    {
        $outcome = (string) $result['outcome'];

        if (\in_array($outcome, [PaymentLedger::OUTCOME_OK, PaymentLedger::OUTCOME_ALREADY_REFUNDED], true)) {
            return;
        }

        if ($outcome === PaymentLedger::OUTCOME_FAILED && $failed) {
            throw new Save(Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED'), 500);
        }

        throw new Save(StaffWords::alone((string) $result['reason']), match ($outcome) {
            PaymentLedger::OUTCOME_NOT_REFUNDABLE, PaymentLedger::OUTCOME_NOTHING_LEFT => 422,
            // The gateway moved the money and the ledger refused the record.
            // 5xx on purpose: a retry would refund a second time at the bank.
            PaymentLedger::OUTCOME_UNRECONCILED => 500,
            // Changed by another writer, held by the refund block (the refunds the
            // provider reported are recorded first), or refused by the ledger.
            default => 409,
        });
    }

    /**
     * Run a write on the order model and translate failure into an HTTP error.
     *
     * The refusal's sentence is the model's error when it set one (a line), else the sentence the payments or the
     * shipments ledger told staff about the write it refused (a second pending payment while one covers the
     * balance, a parcel's charge the tax rule refuses), read by PaymentLedger::queuedRefusal() as the settle reads
     * it; the generic sentence only when neither said why.
     *
     * @param string $method The model method to call.
     * @param array $data Data passed by reference to the model.
     * @param array $arguments Further arguments, by name (the line writer's pricing instructions).
     *
     *
     * @since  2.0.0
     */
    private function runOrderWrite(string $method, array $data, array $arguments = []): void
    {
        $model = $this->orderModel();
        $told = \count($this->app->getMessageQueue());

        if (!$model->$method($data, ...$arguments)) {
            throw $this->writeStopped(
                model: $model,
                orderId: (int) ($data['id_order'] ?? 0),
                queued: PaymentLedger::queuedRefusal(app: $this->app, told: $told),
            );
        }
    }

    /**
     * The administrator's order model, the one the order screen runs: every operation here runs the screen's code,
     * which reads the order as that model loads it (its payments and shipments as rows, for the plugins' actions; the
     * buyer a document opens on). The API's order model is the REST representation of an order, for the answers alone:
     * its getItem() reshapes the order for the wire, which the screen's code cannot read.
     *
     * @since  2.0.0
     */
    private function orderModel(): AdminOrderModel
    {
        $model = $this->getModel('order', 'Administrator');

        if (!$model instanceof AdminOrderModel) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'));
        }

        return $model;
    }

    /**
     * The order id from the route, verified to exist: an order with no row answers 404 for every operation, before
     * anything is read or written for it (adding a line too, whose model would otherwise refuse it as a failed save).
     *
     *
     * @since  2.0.0
     */
    private function requireOrderId(): int
    {
        $orderId = $this->routeInt('id');
        $db = Factory::getContainer()->get('DatabaseDriver');

        if ($orderId <= 0 || !$db->setQuery(
            $db->getQuery(true)
                ->select('1')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadResult()) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $orderId;
    }

    /**
     * Refuse a document while the shop's documents are issued elsewhere (documents_issuer = external): 409, the
     * sentence the panel shows.
     *
     * @throws Save 409 when the issuer is external.
     *
     * @since   3.0.0
     */
    private function requireIssuer(): void
    {
        if (!DocumentHelper::isIssuerEnabled()) {
            throw new Save(Text::_('COM_ALFA_DOCUMENTS_ISSUER_EXTERNAL_MSG'), 409);
        }
    }

    /**
     * The lines a document body picks, {"<line id>": quantity}, in the shape the issue form posts them
     * ([line id => ['selected' => 1, 'quantity' => n]]); refused at its pointer when they are not.
     *
     * @param mixed $value The body's lines.
     *
     * @return array<int, array{selected: int, quantity: int|float}>
     *
     * @since   3.0.0
     */
    private function documentLines(mixed $value): array
    {
        if (!\is_array($value) || $value === [] || array_is_list($value)) {
            $this->refuseField(field: 'lines', sentence: 'required: the lines by their id, each with its quantity, {"12": 1}');
        }

        $picks = [];

        foreach ($value as $lineId => $quantity) {
            if (!ctype_digit((string) $lineId) || (int) $lineId < 1) {
                $this->refuseField(field: 'lines/' . $lineId, sentence: 'a line\'s id');
            }

            if ((!\is_int($quantity) && !\is_float($quantity)) || $quantity <= 0) {
                $this->refuseField(field: 'lines/' . $lineId, sentence: 'a quantity greater than zero');
            }

            $picks[(int) $lineId] = ['selected' => 1, 'quantity' => $quantity];
        }

        return $picks;
    }

    /**
     * The charges a document body picks, {"shipping": [ids], "fees": [ids]} and, on a credit, their amounts as the
     * issue form posts them; refused at its pointer when they are not.
     *
     * @param mixed $value The body's charges.
     * @param bool $isCredit Whether the document is a credit, which alone states amounts.
     *
     * @since   3.0.0
     */
    private function documentCharges(mixed $value, bool $isCredit): array
    {
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            $this->refuseField(field: 'charges', sentence: 'an object, {"shipping": [ids], "fees": [ids]}');
        }

        foreach (array_keys($value) as $key) {
            if (!\in_array((string) $key, $isCredit ? ['shipping', 'fees', 'amounts'] : ['shipping', 'fees'], true)) {
                $this->refuseField(field: 'charges/' . $key, sentence: $isCredit ? 'it takes shipping, fees, amounts' : 'it takes shipping, fees; amounts are a credit\'s');
            }
        }

        foreach (['shipping', 'fees'] as $kind) {
            $ids = $value[$kind] ?? [];

            if (!\is_array($ids) || !array_is_list($ids)) {
                $this->refuseField(field: 'charges/' . $kind, sentence: 'a list of ids');
            }

            foreach ($ids as $index => $id) {
                if (!\is_int($id) || $id < 1) {
                    $this->refuseField(field: 'charges/' . $kind . '/' . $index, sentence: 'an id, a whole number above 0');
                }
            }
        }

        if (\array_key_exists('amounts', $value) && !\is_array($value['amounts'])) {
            $this->refuseField(field: 'charges/amounts', sentence: 'an object, {"shipping": {"<id>": amount}, "fees": {...}, "rules": {...}}');
        }

        return $value;
    }

    /**
     * The answer of an issued document: the order, meta.document and, for a credit note sent to the customer's
     * account, meta.credit_pay_in, the note paid in as a step of its own (OrderDocumentIssue::payIn()).
     *
     * @param int $orderId The order.
     * @param object $document The issued document's row.
     * @param bool $payIn Whether the note is paid into the customer's account now.
     *
     * @since   3.0.0
     */
    private function answerIssued(int $orderId, object $document, bool $payIn): void
    {
        $paidIn = $payIn ? OrderDocumentIssue::payIn(document: $document) : null;

        $this->displayItem($orderId);
        $meta = ApiDocument::of($this->app->getDocument());
        $meta->addMeta('document', [
            'id' => (int) $document->id,
            'doc_type' => (string) $document->doc_type,
            'number' => (string) $document->number_formatted,
            'total_tax_incl' => PublishedDecimal::decimal((string) $document->total_tax_incl),
        ]);

        if ($paidIn !== null) {
            $meta->addMeta('credit_pay_in', [
                'state' => $paidIn->state,
                'balance_after' => $paidIn->entry !== null ? PublishedDecimal::decimal((string) $paidIn->entry->balance_after) : null,
                'reason' => $paidIn->reason !== '' ? $paidIn->reason : null,
            ]);
        }
    }

    /**
     * Run a plugin's action on one of the order's payments or shipments: the action page's own code
     * (ActionRegistry::resolveActionPage()), with the request it reads.
     *
     * The body is {"once": "<a key of the caller's own>", "fields": {...the action's form fields}}. An action that
     * changes something runs once per key, as the page's form runs once per click: a request repeated with the same
     * key is refused, so a retry after a lost answer cannot run it twice. Its form fields are put on the request the
     * plugin reads, as its form posts them. The permissions are the page's (ActionRegistry::actionPagePermissions()):
     * Orders edit, and for a report form Refund resolve as well. A row that is not the order's is not found. Answers
     * 200 with the outcome in data: id (the order), payment_id or shipment_id (the row), action, success, message (in
     * plain words), refresh, redirect_url and layout (a plugin that answers with a page of its own names its layout,
     * whose form runs the action's _do; null otherwise). A refusal, the plugin's or the registry's (an action not
     * offered, a key used before, a refund held back), answers 422 with its sentence; a row no plugin can act on is
     * answered 409 with the registry's. What a plugin throws is a failure ({@see self::attempt()}), and so is an action
     * not done because its payment or parcel could not be written: 500, saying that part of the work may have been
     * done, for money may have moved at the provider.
     *
     * @param string $group The plugin group: alfa-payments or alfa-shipments.
     * @param string $rowKey The request key the page reads the row by: payment_id or shipment_id.
     * @param string $routeKey The route's variable for the row.
     *
     * @return static
     *
     * @throws NotAllowed When the identity lacks a permission the action asks (403).
     *
     * @since   3.0.0
     */
    private function runRowAction(string $group, string $rowKey, string $routeKey)
    {
        $orderId = $this->requireOrderId();
        $rowId = $this->requireSubId($routeKey);
        $model = $this->orderModel();
        $row = $group === 'alfa-payments' ? $model->getPaymentData($rowId) : $model->getShipmentData($rowId);

        if (!$row || (int) $row->id_order !== $orderId) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        $body = $this->bodyObject(example: '{"once": "a key of your own", "fields": {}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['once', 'fields'], what: 'an action');
        $once = $body['once'] ?? null;
        $fields = $body['fields'] ?? [];
        $refusals = [];

        if (!\is_string($once) || trim($once) === '' || \strlen($once) > 200) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send once, a key of your own for this action (up to 200 characters): a request repeated with the same key is not run again.', pointer: '/once');
        }

        if (!\is_array($fields) || ($fields !== [] && array_is_list($fields))) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send fields, an object of the action\'s form fields, or leave it out.', pointer: '/fields');
            $fields = [];
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        // The request as the action page reads it: the action's form fields as
        // its form posts them, then the group, the row, the action and the key.
        $input = $this->app->getInput();
        $actionId = (string) $this->input->post->get('actionId', '', 'cmd');

        foreach ($fields + ['group' => $group, $rowKey => $rowId, 'action' => $actionId, 'once' => $once] as $key => $value) {
            $input->set((string) $key, $value);
            $input->post->set((string) $key, $value);
        }

        foreach (ActionRegistry::actionPagePermissions($input) ?? [] as $permission) {
            if (!AlfaHelper::can(section: $permission['section'], action: $permission['action'], user: $this->app->getIdentity())) {
                throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
        }

        $failures = LedgerFailures::count();
        $event = $this->attempt(
            work: static fn (): object => ActionRegistry::resolveActionPage($input)['event'],
            what: 'Order #' . $orderId . ': the action ' . $actionId . ' of ' . $rowKey . ' ' . $rowId . ' failed over REST',
            category: $group === 'alfa-payments' ? 'com_alfa.payments' : 'com_alfa.orders',
        );

        if (!$event->isSuccess()) {
            // The plugin was told that its write was not made; a write that failed is no refusal of the plugin's.
            if (LedgerFailures::count() > $failures) {
                throw new Save(StaffWords::of('COM_ALFA_API_NOT_FINISHED'), 500);
            }

            $sentence = self::plain(text: $event->getMessage());

            return $this->refuse(refusals: [new Refusal(code: 'refused', sentence: $sentence !== '' ? $sentence : StaffWords::of('COM_ALFA_ACTION_REFUSED_NO_REASON'))]);
        }

        return $this->answer(data: [
            'id' => $orderId,
            $rowKey => $rowId,
            'action' => $actionId,
            'success' => true,
            'message' => self::plain(text: $event->getMessage()),
            'refresh' => $event->getRefresh(),
            'redirect_url' => $event->getRedirectUrl(),
            'layout' => $event->getLayout() !== '' ? $event->getLayout() : null,
        ], warnings: $warnings);
    }

    /**
     * A sub-resource id from the route.
     *
     * @param string $name Route variable name.
     *
     *
     * @since  2.0.0
     */
    private function requireSubId(string $name): int
    {
        $id = $this->routeInt($name);

        if ($id <= 0) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $id;
    }

    /**
     * The JSON request body.
     *
     * The decoded raw body wins outright. Reading through
     * $input->get('data', ...) instead would let ?data[amount]=1 in the query
     * string shadow the body, and every verb here either moves money or
     * changes fulfilment state.
     *
     *
     * @since  2.0.0
     */
    private function body(): array
    {
        $decoded = json_decode((string) $this->input->json->getRaw(), true);

        if (\is_array($decoded)) {
            return $decoded;
        }

        return (array) $this->input->get('data', [], 'array');
    }

    /**
     * The refund amount from the body, as Money, never a silent zero.
     *
     * (float) on raw body input is what erased the difference between "no
     * amount" and "not an amount": '', 'abc', true and 0 all became 0.0, and a
     * zero used to mean "refund everything remaining". Everything that is
     * PRESENT must therefore be a real, positive figure the order's currency can
     * express, or a 422 at the amount; the ledger's own 422s are about
     * refundability, not about the caller's syntax. It is read by
     * {@see self::exactAmount()}.
     *
     * @param mixed $value The body's 'amount', already known to be non-null.
     * @param Money $remainder The refundable remainder; its currency decides the scale.
     *
     *
     * @throws RefusedException 422 at /amount when the value is not an amount this order can return.
     *
     * @since  2.0.0
     */
    private function refundAmount($value, Money $remainder): Money
    {
        $amount = $this->exactAmount(value: $value, field: 'amount', currency: $remainder->getCurrency());

        if (!$amount->isPositive()) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'amount must be greater than zero; omit it to refund the remainder', pointer: '/amount');
        }

        return $amount;
    }

    /**
     * A parcel's VAT rate from the body: a percentage of zero or more with at
     * most three decimal places, as the column holds it. A JSON number is read
     * at the digits it carries; text as written, never rounded. The rule is
     * {@see OrderCreateParts::rate()}, which the one-call create reads too.
     *
     * @param mixed $value The body's value, already known to be present.
     *
     * @return string The rate's decimal text.
     *
     * @throws RefusedException 422 at /shipping_tax_rate when the value is not such a percentage.
     *
     * @since  2.0.0
     */
    private function parcelRate(mixed $value): string
    {
        try {
            return OrderCreateParts::rate(value: $value, field: 'shipping_tax_rate');
        } catch (InvalidArgumentException $e) {
            throw RefusedException::invalid(code: 'invalid', sentence: ErrorText::of($e), pointer: '/shipping_tax_rate');
        }
    }

    /**
     * A parcel's weight from the body: a number of zero or more, by the rule the order screen's parcel form reads it by
     * ({@see DecimalRule}).
     *
     * @param mixed $value The body's value, already known to be present.
     *
     * @throws RefusedException 422 at /weight when the value is not such a number.
     *
     * @since  3.0.0
     */
    private function parcelWeight(mixed $value): float
    {
        $refusal = DecimalRule::refusal(value: $value, least: '0');

        if ($refusal !== null) {
            throw RefusedException::invalid(code: 'invalid', sentence: $refusal, pointer: '/weight');
        }

        return (float) $value;
    }

    /**
     * A parcel's cost from the body: an amount of the order's money, zero or more.
     *
     * @param mixed $value The body's value, already known to be present.
     * @param string $field The body key, for the refusal.
     * @param Currency $currency The order's currency at its frozen scale.
     *
     *
     * @throws RefusedException 422 at the field when the value is not an amount of this order's money, or is below
     *                          zero.
     *
     * @since   2.0.0
     */
    private function parcelCost(mixed $value, string $field, Currency $currency): Money
    {
        $cost = $this->exactAmount(value: $value, field: $field, currency: $currency);

        if ($cost->isNegative()) {
            throw RefusedException::invalid(code: 'invalid', sentence: $field . ' must be zero or more', pointer: '/' . $field);
        }

        return $cost;
    }

    /**
     * A money figure from the body, as the order's Money on its own digits.
     *
     * Every amount these verbs write is read by the one reader of a typed
     * amount, {@see ExactMoney}: a text as written, never through a float, an
     * integer as itself, and a JSON number, which arrives as a float, at the
     * digits Money reads one at. A figure finer than the order's currency, or
     * larger than its column or Money holds, is refused by name: it is never
     * rounded or cut.
     *
     * Canonical ungrouped decimals only, and NOT trimmed: presentation formats
     * ("1.234,56", " 5") belong to a parser with a format contract, not to a
     * money verb. The rule is {@see OrderCreateParts::amount()}, which the
     * one-call create reads too.
     *
     * @param mixed $value The body's value, already known to be present.
     * @param string $field The body key, for the refusal.
     * @param Currency $currency The order's currency at its frozen scale.
     *
     *
     * @throws RefusedException 422 at the field when the value is not an amount of this order's money.
     *
     * @since   2.0.0
     */
    private function exactAmount(mixed $value, string $field, Currency $currency): Money
    {
        try {
            return OrderCreateParts::amount(value: $value, field: $field, currency: $currency);
        } catch (InvalidArgumentException $e) {
            throw RefusedException::invalid(code: 'invalid', sentence: ErrorText::of($e), pointer: '/' . $field);
        }
    }

    /**
     * What stopped a write of the order's model, as its answer: the model's own error, so the domain's message reaches
     * the client rather than a generic one (the ledgers explain exactly which cap was hit), else the sentence a ledger
     * told staff, 409; a write that failed ({@see FailedException}) its plain sentence, 500.
     *
     * @param AdminOrderModel $model The model just called.
     * @param int $orderId The order.
     * @param string $queued What a ledger told staff; '' when it told nothing.
     *
     * @since  3.0.0
     */
    private function writeStopped(AdminOrderModel $model, int $orderId, string $queued = ''): Save
    {
        $error = $model->getErrors()[0] ?? $model->getError(null, false);

        if ($error instanceof FailedException) {
            return $this->failed(failure: $error, what: 'A write of order #' . $orderId . ' over REST', sentence: $error->sentence);
        }

        return new Save(RefusedException::textOf($error) ?: ($queued ?: Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED')), 409);
    }

    /**
     * Read a route variable from the bag the router actually wrote it to.
     *
     * ApiApplication::route() puts route variables into $input->post for a
     * POST and into the main input for every other method, so the bag is
     * chosen by method rather than by falling back between the two: the main
     * input is $_REQUEST-backed, so a fallback let a query string shadow the
     * path on exactly the POST verbs that move money:
     * POST /orders/5/payments?id=9 booked against order 9.
     *
     * @param string $name Route variable name.
     *
     *
     * @since  2.0.0
     */
    private function routeInt(string $name): int
    {
        $bag = strtoupper((string) $this->input->getMethod()) === 'POST'
            ? $this->input->post
            : $this->input;

        return RequestScalar::int($bag, $name, 0);
    }

    // The order line popup's Preview (API parity, area 4): a dry run of the line's add or change, by the code the popup's
    // Preview runs, with the body the add or the change takes.

    /**
     * POST v1/alfa/orders/:id/lines/preview: what adding the line the body describes would write, as the order line
     * popup's Preview shows it before Save (OrderModel::previewOrderItemLine()). The body is the add's
     * ({@see self::addLine()}); nothing is written. Answers the order's id, columns (the columns the save would write:
     * money and units as their exact texts, a rate or a percentage as its decimal text) and display (the figures the
     * line would show, formatted in the order's currency). Refused as the add refuses: a field that is not one 422 at
     * its pointer, a line the order model refuses 409 with its sentence.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function previewNewLine()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $body = $this->body();
            $this->loadLineLanguage();

            return $this->answerLinePreview(data: $this->newLineData(orderId: $orderId, body: $body), body: $body);
        });
    }

    /**
     * POST v1/alfa/orders/:id/lines/:lineId/preview: what the change the body describes would write on the line, as the
     * popup's Preview shows it (OrderModel::previewOrderItemLine()). The body is the change's
     * ({@see self::updateLine()}): a part left out keeps the line's own; nothing is written. Answers as
     * {@see self::previewNewLine()}, with line_id; a line that is not the order's 404.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function previewLine()
    {
        return $this->fieldVerb(function () {
            $orderId = $this->requireOrderId();
            $line = $this->requireOwnedLine($orderId);
            $body = $this->body();
            $data = $this->changedLineData(orderId: $orderId, line: $line, body: $body);
            $this->loadLineLanguage();

            return $this->answerLinePreview(data: $data, body: $body);
        });
    }

    /**
     * The line data of an add's body, as the add writes it: id_item and quantity required, id_combination when sent.
     *
     * @param int $orderId The order.
     * @param array $body The decoded request body.
     *
     * @return array{id: int, id_order: int, id_item: int, quantity: int, id_combination: int}
     *
     * @throws RefusedException 422 at /id_item or /quantity when either is missing, or the quantity is not one.
     *
     * @since  3.0.0
     */
    private function newLineData(int $orderId, array $body): array
    {
        if ((int) ($body['id_item'] ?? 0) <= 0) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'id_item is required', pointer: '/id_item');
        }

        if (!\array_key_exists('quantity', $body)) {
            throw RefusedException::invalid(code: 'invalid', sentence: 'quantity is required: a whole number of 1 or more', pointer: '/quantity');
        }

        return [
            'id' => 0,
            'id_order' => $orderId,
            'id_item' => (int) $body['id_item'],
            'quantity' => $this->lineQuantity($body['quantity']),
            'id_combination' => (int) ($body['id_combination'] ?? 0),
        ];
    }

    /**
     * The line data of a change's body, as the change writes it: the line's product, which cannot be changed, and the
     * quantity sent or the line's own (a sent one must be a quantity, never coerced into one).
     *
     * @param int $orderId The order.
     * @param object $line The order's line.
     * @param array $body The decoded request body.
     *
     * @return array{id: int, id_order: int, id_item: int, quantity: int}
     *
     * @throws RefusedException 422 at /id_item (locked) for another product, at /quantity for a quantity that is not
     *                          one.
     *
     * @since  3.0.0
     */
    private function changedLineData(int $orderId, object $line, array $body): array
    {
        if (isset($body['id_item']) && (int) $body['id_item'] !== (int) $line->id_item) {
            throw RefusedException::invalid(code: 'locked', sentence: 'A line\'s product cannot be changed; remove the line and add the new product', pointer: '/id_item');
        }

        return [
            'id' => (int) $line->id,
            'id_order' => $orderId,
            'id_item' => (int) $line->id_item,
            'quantity' => \array_key_exists('quantity', $body) ? $this->lineQuantity($body['quantity']) : (int) $line->quantity,
        ];
    }

    /**
     * A line body's instructions to the order model's line writer: the pricing ({@see self::linePricing()}) and the
     * configuration ({@see self::lineConfiguration()}), by the writer's argument names.
     *
     * @param array $body The decoded request body.
     *
     * @return array{price: CustomPriceCommand, manualDiscountPercent: ?float, manualDiscountScope: ?ManualDiscountScope, configuration: ?array}
     *
     * @since  3.0.0
     */
    private function lineInstructions(array $body): array
    {
        return $this->linePricing(body: $body) + ['configuration' => $this->lineConfiguration(body: $body)];
    }

    /**
     * Answer the dry run of a line's add or change: the order model's preview, a refusal of the model 409 with its
     * sentence, a preview that could not be calculated 500.
     *
     * @param array $data The line data.
     * @param array $body The decoded request body.
     *
     * @return static
     *
     * @throws Save 409 when the order model refuses the line, 500 when the preview could not be calculated.
     *
     * @since  3.0.0
     */
    private function answerLinePreview(array $data, array $body)
    {
        $instructions = $this->lineInstructions(body: $body);
        $preview = $this->attempt(
            work: fn (): array => $this->orderModel()->previewOrderItemLine(...['data' => $data] + $instructions),
            what: 'Order #' . (int) $data['id_order'] . ': a line was not previewed over REST',
            failed: 'COM_ALFA_ORDER_ITEM_PREVIEW_FAILED',
            // The sentence alone, as the add and the change answer it: a preview saves nothing.
            refusal: static fn (Throwable $e): ?Save => $e instanceof RefusedException
                ? new Save($e->refusal->sentence, Refusal::CONFLICT, $e) : null,
            category: 'com_alfa.orders',
        );

        return $this->answer(data: [
            'id' => (int) $data['id_order'],
            'line_id' => (int) $data['id'] > 0 ? (int) $data['id'] : null,
            'columns' => $preview['columns'],
            'display' => $preview['display'],
        ]);
    }
}

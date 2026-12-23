<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemViewEvent;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
use Alfa\Component\Alfa\Administrator\Event\Orders\OrderActivityEvent;
use Alfa\Component\Alfa\Administrator\Event\Payments\AdminOrderDeleteEvent as PaymentBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\AdminOrderDeleteEvent as ShipmentBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\AdminShipmentCancelEvent;
use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemConfigurationHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Customer\UnusedGuestDetails;
use Alfa\Component\Alfa\Administrator\Service\Document\DocumentWords;
use Alfa\Component\Alfa\Administrator\Service\Document\OrderItemLines;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge;
use Alfa\Component\Alfa\Administrator\Service\Order\ItemFieldsSnapshot;
use Alfa\Component\Alfa\Administrator\Service\Order\LedgerFailures;
use Alfa\Component\Alfa\Administrator\Service\Order\ManualDiscountScope;
use Alfa\Component\Alfa\Administrator\Service\Order\MethodRecord;
use Alfa\Component\Alfa\Administrator\Service\Order\MethodState;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCoupons;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreateParts;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrencyException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderEvidence;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderExternalReference;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderExternalReferenceTakenException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderIdentity;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderLineMoney;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderPartRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderPlacedFollowUp;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderRuleShares;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderSource;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderTrash;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\PluginOfRecord;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationStore;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentBookingLock;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\StockPolicy;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Administrator\Service\Order\WriteWarnings;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\FieldState\StateBagBuilder;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\CustomPriceAction;
use Alfa\Component\Alfa\Site\Service\Pricing\CustomPriceCommand;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\ExplicitPriceInstruction;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Alfa\Component\Alfa\Site\Service\Pricing\VariantSelection;
use Alfa\Component\Alfa\Site\Service\ShowOn\InitialState;
use Alfa\Component\Alfa\Site\Service\ShowOn\SubmitAuthority;
use Closure;
use DomainException;
use Exception;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\Database\ParameterType;
use LogicException;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Order Model: Admin CRUD for orders and related entities
 *
 * Handles orders, payments, shipments, and order items through
 * a unified architecture with shared helpers.
 *
 * Architecture:
 *   Reusable helpers   -> toMoney(), saveDataOnTable(), deleteTableEntry()
 *   Data loading       -> getItem(), getPaymentData(), getShipmentData(), getOrderItemData()
 *   Save / Delete      -> save(), saveOrderPayment(), saveOrderShipment(), saveOrderItem()
 *   Activity log       -> logOrderActivity(), getOrderActivityLog()
 *
 * Totals:
 *   grand_total = items + shipping - discounts
 *   Computed by getItem() via OrderTotalHelper::computeFromArrays().
 *   Single source of truth: same method used by OrdersModel list view.
 *   No total columns stored on #__alfa_orders; always computed.
 */
class OrderModel extends AlfaAdminModel
{
    /** What staff read when a plugin keeps an order from its delete. @since 3.0.1 */
    private const ORDER_DELETE_WORDS = [
        'unavailable' => 'COM_ALFA_ORDER_DELETE_PLUGIN_UNAVAILABLE',
        'notLoaded' => 'COM_ALFA_ORDER_DELETE_PLUGIN_NOT_LOADED',
        'refused' => 'COM_ALFA_ORDER_DELETE_PLUGIN_REFUSED',
        'noReason' => 'COM_ALFA_ORDER_DELETE_PLUGIN_REFUSED_NO_REASON',
    ];

    /** What staff read when a plugin keeps a shipment from its delete. @since 3.0.1 */
    private const SHIPMENT_DELETE_WORDS = [
        'unavailable' => 'COM_ALFA_SHIPMENT_DELETE_PLUGIN_UNAVAILABLE',
        'notLoaded' => 'COM_ALFA_SHIPMENT_CANCEL_PLUGIN_NOT_LOADED',
        'refused' => 'COM_ALFA_SHIPMENT_CANCEL_PLUGIN_REFUSED',
        'noReason' => 'COM_ALFA_SHIPMENT_CANCEL_PLUGIN_REFUSED_NO_REASON',
    ];

    /** The same for a change to cancelled, which goes on when the plugin is gone and says so. @since 3.0.1 */
    private const SHIPMENT_CANCEL_WORDS = ['unavailable' => 'COM_ALFA_SHIPMENT_CANCELLED_UNASKED'] + self::SHIPMENT_DELETE_WORDS;

    /** The same for a move to another shipping method, which goes on as a change to cancelled does. @since 3.0.1 */
    private const SHIPMENT_MOVE_WORDS = ['unavailable' => 'COM_ALFA_SHIPMENT_MOVED_UNASKED'] + self::SHIPMENT_DELETE_WORDS;

    /**
     * The records carry an edit lock: their form takes it and the list's Check-in releases it.
     *
     * @var bool
     * @since  3.0.0
     */
    protected $checks_out = true;

    protected $text_prefix = 'COM_ALFA';
    public $typeAlias = 'com_alfa.order';
    protected $formName = 'order';
    protected $item = null;

    /**
     * The admin-contract entity of this screen.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'order';

    /**
     * The states its list's Change status sets: Trash and, in the trash, Restore (published).
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [1, -2];

    /**
     * Whether the form being preprocessed is the MAIN order form. This model loads three
     * popup forms (shipment, payment, order item) under the SAME name 'com_alfa.order',
     * so the contract's name guard cannot tell them apart: only the main form may take
     * the onAlfaAdminForm / onAlfaAdminPrepareData events.
     *
     *
     * @since  2.0.0
     */
    private bool $alfaMainForm = false;

    /**
     * Route only the MAIN order form through the admin contract's form seam; the popup
     * forms take Joomla's plain preprocessing (the grandparent's), exactly as before.
     *
     * @param \Joomla\CMS\Form\Form $form The form.
     * @param mixed $data The bind data.
     * @param string $group The plugin group for Joomla's own dispatch.
     *
     * @return void
     *
     * @since  2.0.0
     */
    protected function preprocessForm(\Joomla\CMS\Form\Form $form, $data, $group = 'content')
    {
        if ($this->alfaMainForm) {
            parent::preprocessForm($form, $data, $group);

            return;
        }

        AdminModel::preprocessForm($form, $data, $group);
    }

    /**
     * CONTRACT COVERAGE NOTES:
     * - CREATE goes through OrderCreator (the domain pipeline) and returns before
     *   parent::save(), so the onAlfaAdminValidate/BeforeSave/AfterSave bracket fires on
     *   EDIT saves only. Admin order creation is a domain flow with its own events.
     * - A delete batch fully vetoed by the payment/shipment gateways returns before
     *   parent::delete(), so the contract's delete bracket fires only when something
     *   actually reaches the table: nothing was deleted, nothing to observe.
     * - The delete vetoes (onAlfaAdminBeforeDelete, onContentBeforeDelete)
     *   are asked before the delete's transaction and lock, with the gateways', and
     *   the after-events of a save and a delete are heard once it has committed.
     */

    // Form methods

    public function getShipmentForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_alfa.order', 'order_shipments', [
            'control' => 'jform',
            'load_data' => false,
        ]);

        if (empty($form)) {
            return false;
        }

        $app = Factory::getApplication();
        $idFromInput = RequestScalar::int($app->getInput(), 'id');
        $orderIdFromInput = RequestScalar::int($app->getInput(), 'id_order');

        $id = (int) $this->getState('order_shipments.id', $idFromInput);
        $orderId = (int) $this->getState('order.id', $orderIdFromInput);

        // The row and the order are the caller's to load: the view already
        // has both, and the Save task builds this form only to filter and
        // validate its post, so loading them here cost every Save a whole order.

        // Convert object -> array with Money->float for form binding
        if (is_object($data)) {
            $data = $this->objectToFormData($data);
        }

        if (is_array($data)) {
            if (!isset($data['id'])) {
                $data['id'] = $id;
            }
            if (!isset($data['id_order'])) {
                $data['id_order'] = $orderId;
            }
        }

        // Inject shipment status options
        // The XML declares <field name="status" type="list"> with NO static
        // options. We inject them here from ShipmentLedger constants
        // so there's a single source of truth for all valid statuses.
        $shipStatusField = $form->getField('status');
        if ($shipStatusField instanceof ListField) {
            foreach (ShipmentLedger::allStatuses() as $status) {
                $shipStatusField->addOption(
                    Text::_('COM_ALFA_STATUS_' . strtoupper($status)),
                    ['value' => $status],
                );
            }
        }

        $form->bind($data);

        // Pre-select items assigned to this shipment (edit only)
        // The 'items' field is a multi-select: needs an array of item IDs
        if ($id > 0) {
            $assignedItemIds = $this->getShipmentItemIds($id);
            $form->setValue('items', null, $assignedItemIds);
        }

        return $form;
    }

    /**
     * Build the order-payment edit form (order_payments), injecting the
     * payment_type, transaction_status and refund_type list options from
     * PaymentLedger, then binding the supplied data (with the order/payment ids).
     *
     * @param array|object $data Data for the form (objects are normalised via objectToFormData).
     * @param bool $loadData True to load form data from the model state.
     *
     * @return \Joomla\CMS\Form\Form|false The Form object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getPaymentForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_alfa.order', 'order_payments', [
            'control' => 'jform',
            'load_data' => $loadData,
        ]);

        if (empty($form)) {
            return false;
        }

        $app = Factory::getApplication();
        $idFromInput = RequestScalar::int($app->getInput(), 'id');
        $orderIdFromInput = RequestScalar::int($app->getInput(), 'id_order');

        $id = (int) $this->getState('order_payments.id', $idFromInput);
        $orderId = (int) $this->getState('order.id', $orderIdFromInput);

        // The row is the caller's to load (see getShipmentForm()).

        // Convert object -> array with Money->float for form binding
        if (is_object($data)) {
            $data = $this->objectToFormData($data);
        }

        // The row the caller hands in (the modal shows it); the save path builds the form with none, only to filter
        // and validate the post, and reads nothing for it.
        $shown = \is_array($data) && $data !== [];

        if (is_array($data)) {
            if (!isset($data['id'])) {
                $data['id'] = $id;
            }
            if (!isset($data['id_order'])) {
                $data['id_order'] = $orderId;
            }

            // A new payment arrives with no row of its own, so the form's loaded
            // defaults are the ORDER's: right for the currency, rate and method the
            // payment is taken in, wrong for the note: the order's internal note is
            // not this movement's label (order_payments.xml, "Internal label for
            // this movement").
            if (!\array_key_exists('note', $data)) {
                $data['note'] = '';
            }
        }

        // Inject payment_type options
        // XML declares <field name="payment_type" type="list"> with NO static
        // options. Injected from PaymentLedger::recordableTypes(): a reversal or
        // a chargeback is recorded from the payment's actions, never by hand.
        $paymentTypeField = $form->getField('payment_type');
        if ($paymentTypeField instanceof ListField) {
            foreach (PaymentLedger::recordableTypes() as $type) {
                $paymentTypeField->addOption(
                    Text::_('COM_ALFA_PAYMENT_TYPE_' . strtoupper($type)),
                    ['value' => $type],
                );
            }
        }

        // Inject transaction_status options
        // Same pattern: injected from PaymentLedger::allStatuses(). A stored row is offered the
        // statuses it may be written with (PaymentLedger::statusesFrom()): a settled refund is
        // never offered pending or authorized; the ledger refuses them in any case.
        $txnStatusField = $form->getField('transaction_status');
        if ($txnStatusField instanceof ListField) {
            $statuses = \is_array($data) && (int) ($data['id'] ?? 0) > 0
                ? PaymentLedger::statusesFrom(paymentType: (string) ($data['payment_type'] ?? ''), status: (string) ($data['transaction_status'] ?? ''))
                : PaymentLedger::allStatuses();

            foreach ($statuses as $status) {
                $txnStatusField->addOption(
                    Text::_('COM_ALFA_STATUS_' . strtoupper($status)),
                    ['value' => $status],
                );
            }
        }

        // A refund pending at a gateway's provider keeps its amount and its reference while the provider may still
        // complete it (PaymentLedger::refundIdentityFixed()): both are shown read-only; the ledger refuses the change
        // in any case (the staff guard, PaymentLedger::staffWriteRefusal()). Its status may still be set failed or
        // cancelled.
        if ($shown
            && (int) ($data['id'] ?? 0) > 0
            && (string) ($data['payment_type'] ?? '') === PaymentLedger::TYPE_REFUND
            && \in_array((string) ($data['transaction_status'] ?? ''), PaymentLedger::REFUND_RESERVING_STATUSES, true)
            && PaymentLedger::refundIdentityFixed(refundId: (int) $data['id'])) {
            foreach (['amount', 'transaction_id'] as $fixed) {
                $form->setFieldAttribute($fixed, 'readonly', 'true');
            }
        }

        // Inject refund_type options
        // Empty first option ("-") for non-refund payments, then full/partial.
        $refundTypeField = $form->getField('refund_type');
        if ($refundTypeField instanceof ListField) {
            $refundTypeField->addOption('-', ['value' => '']);
            foreach (PaymentLedger::allRefundTypes() as $type) {
                $refundTypeField->addOption(
                    Text::_('COM_ALFA_REFUND_TYPE_' . strtoupper($type)),
                    ['value' => $type],
                );
            }
        }

        $form->bind($data);

        return $form;
    }

    /**
     * Who a document issued by hand on the order is made out to until staff
     * say otherwise: the separate invoice record when the order has one, else
     * the customer; the same rule auto-issue follows, so a hand-issued
     * document names the same buyer. The Issue Document form opens on it, and
     * the REST API's issue takes it for a buyer name or e-mail it is not sent.
     *
     * @param int $orderId The order.
     *
     * @return array{buyer_name?: string, buyer_email?: string} Empty when the order cannot be read.
     *
     * @since  3.0.0
     */
    public function documentBuyer(int $orderId): array
    {
        $order = $orderId > 0 ? $this->getItem($orderId) : null;

        if (!$order) {
            return [];
        }

        $buyer = OrderIdentity::buyer($order);

        return [
            'buyer_name' => (string) ($buyer['buyer_name'] ?? ''),
            'buyer_email' => (string) ($buyer['buyer_email'] ?? ''),
        ];
    }

    /**
     * Build the sales-document ISSUE form (document.xml), the body of the
     * order screen's Issue modal.
     *
     * Two things are injected here rather than declared in the XML, because
     * neither is knowable at authoring time:
     *
     *  1. OPTION SETS: the series under each type and the already-issued
     *     documents a credit may correct, both of which are rows, not
     *     constants. (The type picker needs none: DocumentTypeField reads the
     *     registry itself.)
     *
     *  2. showon CONDITIONS: which fields a type shows is a PROPERTY of that
     *     type (its family, whether it is fiscal, whether it needs a tax id,
     *     its movement mode), never its alias. The XML therefore carries no
     *     alias literals; the alias lists below are read from the registry and
     *     written onto the fields, so a pack that adds a credit type gets the
     *     credit behaviour with no template or form edit.
     *
     * The control is deliberately EMPTY, not 'jform'. A shipment posts through
     * the model into its own table, so it wears the jform prefix every Joomla
     * edit form wears. This form posts to order.issueDocument, a task that
     * binds nothing: it hands a payload to DocumentIssuer, which owns every
     * guard. Flat names are that task's contract and four suites drive it
     * through the real controller with flat input.
     *
     * A refused issue's kept draft reaches this as ordinary $data (the view
     * reads it, never this builder) and binds like any other: lines and
     * charges whole, for their fields to render.
     *
     * @param array|object $data Data to bind (objects are normalised via objectToFormData).
     *
     * @return \Joomla\CMS\Form\Form|false The Form object on success, false on failure.
     *
     * @since  2.0.0
     */
    public function getDocumentForm($data = [])
    {
        $form = $this->loadForm('com_alfa.order.document', 'document', [
            'control' => '',
            'load_data' => false,
        ]);

        if (empty($form)) {
            return false;
        }

        $orderId = (int) ($this->getState('order.id', 0)
            ?: RequestScalar::int(Factory::getApplication()->getInput(), 'id_order'));

        // Type picker, and the alias lists every showon below is built from
        $types = DocumentHelper::types();

        $creditAliases = [];
        $fiscalAliases = [];
        $vatAliases = [];
        $combinedAliases = [];
        $movementAliases = [];

        // doc_type needs no injection: DocumentTypeField already lists the
        // registry's visible types. This loop only reads their properties.
        foreach ($types as $type) {
            if (DocumentHelper::familyOf($type) === 'credit') {
                $creditAliases[] = $type;
            }

            if (DocumentHelper::isFiscal($type)) {
                $fiscalAliases[] = $type;
            }

            if (DocumentHelper::requiresBuyerVat($type)) {
                $vatAliases[] = $type;
            }

            // "Also serves as delivery note": a SALES document that its type
            // allows to carry goods. Never offered on a credit or a pure note.
            if (DocumentHelper::familyOf($type) === 'sales' && DocumentHelper::supportsMovement($type)) {
                $combinedAliases[] = $type;
            }

            // A logistics document's whole content IS the movement, so the
            // block belongs to the type itself and not to a tick. Read as the
            // family, never as movement_mode: no shipped type sets that to
            // 'required', and keying on it would hide the block on the one
            // document that cannot be issued without it. The rule is one
            // method, which the issue task keeps the block by as well.
            if (self::issueFormShowsMovement(docType: $type, isCombined: false)) {
                $movementAliases[] = $type;
            }
        }

        // Series. Every type's series are options of the one field and the
        //    modal's script narrows the list to the picked type.
        //
        //    The map is published on the FIELD, not as a data attribute per
        //    option: Joomla's list field copies only the attributes it knows
        //    onto a rendered <option> and silently drops a data-* one, so an
        //    option cannot carry its own type. A field can: FormField keeps
        //    data-* attributes and the layout renders them.
        $seriesField = $form->getField('id_series');
        $seriesByType = [];

        foreach ($types as $type) {
            foreach (DocumentHelper::seriesForType($type) as $series) {
                $label = $series->code . ($series->title !== '' ? ' - ' . $series->title : '');

                $seriesByType[$type][] = ['id' => (int) $series->id, 'label' => $label];

                if ($seriesField instanceof ListField) {
                    $seriesField->addOption($label, ['value' => (string) (int) $series->id]);
                }
            }
        }

        $form->setFieldAttribute('id_series', 'data-series-by-type', json_encode($seriesByType, JSON_THROW_ON_ERROR));

        // Credit destination. The wallet option exists only for an order
        //    that HAS a customer to credit; a guest order can only be
        //    refunded by hand.
        $destinationField = $form->getField('credit_destination');

        if ($destinationField instanceof ListField) {
            $destinationField->addOption(Text::_('COM_ALFA_DOCUMENTS_CREDIT_DEST_MANUAL'), ['value' => '']);

            $db = $this->getDatabase();
            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('id_user'))
                    ->from($db->quoteName('#__alfa_orders'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $orderId, ParameterType::INTEGER),
            );

            if ((int) $db->loadResult() > 0) {
                $destinationField->addOption(
                    Text::_('COM_ALFA_DOCUMENTS_CREDIT_DEST_ACCOUNT'),
                    ['value' => 'credit_account'],
                );
            }
        }

        // The visibility rules, as showon. Nothing below names an alias
        //    literal: every list came from the registry loop above.
        $showon = static fn (array $aliases): string => 'doc_type:' . implode(',', $aliases);

        $form->setFieldAttribute('id_corrects', 'showon', $showon($creditAliases));
        $form->setFieldAttribute('credit_destination', 'showon', $showon($creditAliases));
        $form->setFieldAttribute('is_combined', 'showon', $showon($combinedAliases));

        // A credit is made out to the buyer its corrected document froze
        // so it SHOWS that buyer read-only, per
        // correctable document, and asks for none, so the editable buyer
        // fields belong to the fiscal types that are not credits.
        $editableBuyerAliases = array_values(array_diff($fiscalAliases, $creditAliases));

        // The heading carries the same condition as the fields under it, so a
        // group that does not apply leaves nothing behind, not an empty box.
        // It leads both the editable block and the credit's read-only one.
        $form->setFieldAttribute('buyer_heading', 'showon', $showon(array_values(array_unique(array_merge($fiscalAliases, $creditAliases)))));
        $form->setFieldAttribute('credit_buyer', 'showon', $showon($creditAliases));

        foreach (['buyer_name', 'buyer_tax_office', 'buyer_activity', 'buyer_email'] as $field) {
            $form->setFieldAttribute($field, 'showon', $showon($editableBuyerAliases));
        }

        // The tax id is part of the buyer block, shown with the rest of it.
        // requires_buyer_tax_id does not decide whether it is ASKED FOR; it
        // decides whether it is MANDATORY, and the issuer enforces that. The
        // modal's script marks the field required on the types that need it,
        // from the list published below, never a credit's, which asks for no
        // buyer: a required field showon hides would still block the submit.
        $form->setFieldAttribute('buyer_vat_number', 'showon', $showon($editableBuyerAliases));
        $form->setFieldAttribute('buyer_vat_number', 'data-vat-types', implode(',', array_diff($vatAliases, $creditAliases)));

        // Required by the type, OR asked for by ticking combined.
        $movementShowon = $movementAliases === []
            ? 'is_combined:1'
            : $showon($movementAliases) . '[OR]is_combined:1';

        foreach (['movement_heading', 'movement_purpose', 'carrier_name', 'vehicle_number'] as $field) {
            $form->setFieldAttribute($field, 'showon', $movementShowon);
        }

        if (is_object($data)) {
            $data = $this->objectToFormData($data);
        }

        if (is_array($data)) {
            if (!isset($data['id_order'])) {
                $data['id_order'] = $orderId;
            }

            // A kept draft that chose no movement purpose keeps that choice: a
            // form reads an empty value as "use the default", which here is Sale.
            if (\array_key_exists('movement_purpose', $data) && $data['movement_purpose'] === '') {
                $form->setFieldAttribute('movement_purpose', 'default', '');
            }

            foreach ($this->documentBuyer(orderId: $orderId) as $key => $value) {
                $data[$key] ??= $value;
            }
        }

        $form->bind($data);

        return $form;
    }

    /**
     * Does the issue form show the movement block for this draft?
     *
     * The ONE rule for that block: getDocumentForm() writes it as the block's
     * showon, and OrderController::issueDocument() keeps what the block posted
     * only where it holds: a hidden control still posts, and the hidden
     * purpose list's default (Sale) printed a Movement block on invoices and
     * credit notes. It holds for a logistics type, whose content IS the
     * movement; for a type the registry says requires one, which the issuer
     * refuses without it; and for a document ticked to serve also as a
     * delivery note.
     *
     * @param string $docType The document type alias.
     * @param bool $isCombined Whether "also serves as delivery note" is ticked.
     *
     *
     * @since   2.0.0
     */
    public static function issueFormShowsMovement(string $docType, bool $isCombined): bool
    {
        return $isCombined
            || DocumentHelper::familyOf($docType) === DocumentHelper::FAMILY_LOGISTICS
            || DocumentHelper::requiresMovement($docType);
    }

    /**
     * Build the sales-document LIST form (order_documents.xml).
     *
     * Columns only. The order screen's Documents panel generates its table
     * head and its cells from this form's fields, the same way the shipments
     * and payments panels generate theirs from their subforms. It is never
     * posted and never bound to a document: an issued document is immutable.
     *
     * @return \Joomla\CMS\Form\Form|false The Form object on success, false on failure.
     *
     * @since  2.0.0
     */
    public function getDocumentListForm()
    {
        return $this->loadForm('com_alfa.order.documentlist', 'order_documents', [
            'control' => '',
            'load_data' => false,
        ]);
    }

    /**
     * Build the order edit form. On a new order the user_email/user_name fields
     * are made editable; the custom cart fields (user_details) are prepared and
     * prefilled from user state (preserving resubmitted input) or the order's
     * stored user_info row.
     *
     * @param array $data Data for the form.
     * @param bool $loadData True to load form data from the model state.
     *
     * @return \Joomla\CMS\Form\Form|false The Form object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $app = Factory::getApplication();

        $this->alfaMainForm = true;

        try {
            $form = $this->loadForm('com_alfa.order', 'order', [
                'control' => 'jform',
                'load_data' => $loadData,
            ]);
        } finally {
            $this->alfaMainForm = false;
        }

        if (empty($form)) {
            return false;
        }

        $idFromInput = RequestScalar::int($app->getInput(), 'id');
        $id = (int) $this->getState($this->formName . '.id', $idFromInput);
        $this->item = $this->getItem($id);

        if ($id == 0) {
            // Manual creation: identity comes from the Customer picker
            // (registered) or the dynamic checkout fields (guest); the
            // snapshot-display fields would only duplicate/confuse here.
            $form->removeField('customer_kind');
            $form->removeField('user_email');
            $form->removeField('user_name');

            // Preselect the nominated is_initial status; without a default the
            // list renders its first option (alphabetically "Cancelled").
            $initialStatusId = OrderStatusHelper::getInitialId();

            if ($initialStatusId !== null) {
                $form->setFieldAttribute('id_order_status', 'default', (string) $initialStatusId);
            }

            // A new order opens in its status; there is no change to note or to tell the customer about.
            $form->removeField('status_note');
            $form->removeField('status_notify');
        }

        // created_by is an audit fact set by the writer (0 = guest checkout,
        // the admin identity on manual creation). Display-only and excluded
        // from the save: its UserId validation would otherwise reject a
        // guest's 0 (and an empty value on the creation form).
        $form->setFieldAttribute('created_by', 'readonly', 'true');
        $form->setFieldAttribute('created_by', 'class', 'readonly');
        $form->setFieldAttribute('created_by', 'filter', 'unset');
        $form->setFieldAttribute('created_by', 'validate', '');

        if ($id > 0) {
            // The customer is placement state; frozen lines never follow an
            // owner change silently (reassignment ships with the explicit
            // "Recalculate lines" action).
            $form->setFieldAttribute('id_user', 'readonly', 'true');
            $form->setFieldAttribute('id_user', 'filter', 'unset');

            // THE SAME TREATMENT THE TWO OTHER FROZEN FIELDS ALREADY GET, and
            // the one id_currency was missing. `readonly` alone is
            // presentation: Joomla's Form class never consults it, and a
            // readonly input is still submitted, so the field is dropped from
            // the save outright. This is CONVENIENCE, not enforcement: the
            // authority is OrderTable::store(), which refuses a change or a
            // clear whatever route it arrives by, including REST.
            $form->setFieldAttribute('id_currency', 'filter', 'unset');

            // The delivery record is the order's own, read from the stored order by save(): the hidden field is
            // dropped from the save like id_user, so an id posted in its place is never read.
            $form->setFieldAttribute('id_address_delivery', 'filter', 'unset');

            // The note to the customer and the e-mail choice belong to a status CHANGE: shown while the chosen
            // status differs from the stored one, and read by save() only then.
            $storedStatus = 'id_order_status!:' . (int) ($this->item->id_order_status ?? 0);
            $form->setFieldAttribute('status_note', 'showon', $storedStatus);
            $form->setFieldAttribute('status_notify', 'showon', $storedStatus);
        }

        // Two buckets, same field names, identical to the storefront checkout:
        // the delivery section posts under FIELDS_KEY, the invoice copy under
        // BILLING_FIELDS_KEY. The bucket carries the ROLE, the field name carries
        // the #__alfa_user_info column, so both rows stay type-neutral.
        // Built for the ORDER's customer (a member's email is the account's and
        // is not rendered; a guest's is), not for the administrator editing it.
        // On CREATION there is no customer yet: the restricted fields follow the
        // operator (userId null -> the current identity, so nothing the merchant
        // scoped to a usergroup goes missing), while the identity fields are
        // rendered as for a guest (customerId 0); validate() then decides,
        // once the picker's value is known, whether the email was needed.
        $customerId = $id > 0 ? (int) ($this->item->id_user ?? 0) : 0;
        $visibilityId = $id > 0 ? $customerId : null;

        FieldsHelper::prepareForm('cart.shipping', $form, $data, 'user_details', userId: $visibilityId, customerId: $customerId);
        FieldsHelper::prepareForm(
            'cart.billing',
            $form,
            $data,
            'user_details_billing',
            group: FieldsHelper::BILLING_FIELDS_KEY,
            userId: $visibilityId,
            customerId: $customerId,
        );

        // The identity floors are a CAPTURE contract for new orders, not a
        // correction contract: an order placed before a field existed must
        // stay savable (status, notes, lines) without the operator inventing
        // a value the customer never gave.
        if ($id > 0) {
            foreach (RoleRegistry::roles() as $role) {
                $column = RoleRegistry::column($role);

                if ($column === null) {
                    continue;
                }

                $form->setFieldAttribute($column, 'required', 'false', FieldsHelper::FIELDS_KEY);
                $form->setFieldAttribute($column, 'required', 'false', FieldsHelper::BILLING_FIELDS_KEY);
            }
        } else {
            // On creation the customer is picked on this same screen, so the
            // form cannot know yet whether the account will own the email.
            // The browser therefore does not demand it; validate() does,
            // and only when the order turns out to be a guest's.
            $emailColumn = RoleRegistry::column(RoleRegistry::EMAIL);

            if ($emailColumn !== null) {
                $form->setFieldAttribute($emailColumn, 'required', 'false', FieldsHelper::FIELDS_KEY);
                $form->setFieldAttribute($emailColumn, 'required', 'false', FieldsHelper::BILLING_FIELDS_KEY);
            }
        }

        // Prefill dynamic fields. Joomla's bind runs inside loadForm() before the
        // dynamic fields exist, so they never get populated automatically. Resolve
        // values from user state (resubmit after validation failure must keep the
        // user's typed-in input) falling back to the order's user_info row from DB.
        $userState = $this->keptPostFor($id);

        // The box is decided from the same read that refills its fields: the
        // edit screen forgets the kept post once this form is built.
        $this->formInvoiceDiffers = $userState === []
            ? $this->hasSeparateInvoice()
            : !empty($userState['invoice_differs']) || isset($userState[FieldsHelper::BILLING_FIELDS_KEY]);

        $this->prefillBucket(
            form: $form,
            bucket: FieldsHelper::FIELDS_KEY,
            state: $userState,
            row: $this->item->user_info ?? null,
        );

        // The invoice bucket only pre-fills from a row that is genuinely a
        // SEPARATE record; when the order invoices to its delivery address the
        // section stays empty and its toggle stays off.
        $this->prefillBucket(
            form: $form,
            bucket: FieldsHelper::BILLING_FIELDS_KEY,
            state: $userState,
            row: $this->hasSeparateInvoice() ? ($this->item->invoice_info ?? null) : null,
        );

        return $form;
    }

    /**
     * The order form's last post that Joomla kept, only when it is this order's.
     *
     * Joomla keeps the post in com_alfa.edit.order.data after a failed save and
     * after every reload, and the order page reloads that way after each modal
     * action (issue, void, correction, payment). Only the edit, save and cancel
     * tasks clear it, and orders are also opened by direct link (the
     * notification bell, the dashboard), which runs none of them. The post
     * then filled ANOTHER order's form with the first order's id, address
     * record and customer, and a Save wrote them back.
     * A post refills only the order it was posted for, and on the
     * edit screen only the redisplay a reload or a refused save redirects to
     * (kept=1) finds one, once: any other open, and that address requested
     * again, forgets it (View\Order\HtmlView).
     *
     * @param int $orderId The order on screen; 0 for a new one.
     *
     * @return array The kept post, or [] when there is none for this order.
     *
     * @since  2.0.0
     */
    private function keptPostFor(int $orderId): array
    {
        $app = Factory::getApplication();

        // A post is kept in the user state of a web request; the form built anywhere else has none to refill.
        if (!$app instanceof CMSWebApplicationInterface) {
            return [];
        }

        $post = $app->getUserState('com_alfa.edit.order.data', []);
        $post = \is_array($post) ? $post : (array) $post;

        return $post !== [] && (int) ($post['id'] ?? 0) === $orderId ? $post : [];
    }

    /**
     * Whether this order invoices to a record of its own rather than reusing the
     * delivery address: the backend twin of the checkout's "different details"
     * choice, read from the stored ids instead of a posted checkbox.
     *
     *
     * @since  2.0.0
     */
    public function hasSeparateInvoice(): bool
    {
        // Callers include the edit template, which runs after getForm() has
        // populated $this->item, but never assume that ordering.
        $item = \is_object($this->item ?? null) ? $this->item : null;

        if ($item === null) {
            return false;
        }

        $delivery = (int) ($item->id_address_delivery ?? 0);
        $invoice = (int) ($item->id_address_invoice ?? 0);

        return $invoice > 0 && $invoice !== $delivery;
    }

    /**
     * The name, under jform, of the status the order page was built with:
     * the STORED status, whatever the select shows. The reload a modal's
     * return runs posts it back, so the redisplay can tell a status the
     * operator changed from one the modal itself moved (loadFormData).
     *
     * @var string
     * @since 2.0.0
     */
    public const LOADED_STATUS_KEY = 'loaded_status';

    /**
     * The most history entries the order screen shows, the newest: a display limit. The screen says how many the order
     * has when it has more ({@see self::countOrderActivity()}).
     *
     * @since 3.0.0
     */
    public const HISTORY_SHOWN = 100;

    /**
     * "Different invoice details" as the form getForm() last built shows it.
     *
     * @var bool|null Null until a form is built.
     * @since 2.0.0
     */
    private ?bool $formInvoiceDiffers = null;

    /**
     * Whether the order form shows "Different invoice details" ticked.
     *
     * On the redisplay after a reload or a refused save the invoice fields are
     * refilled from the kept post, so the box must follow that post too: read
     * from the stored ids it came back unticked over typed details, and the
     * next Save (an unticked box posts nothing) dropped them. A raw
     * post (a reload, a validation refusal) carries the box itself; the
     * validated data an order refusal keeps has no box, being no form field,
     * but keeps the invoice section only when the box was ticked (validate()
     * removes it otherwise). With nothing kept, the stored choice.
     *
     * Decided by getForm() from the same read of the kept post that refills
     * the fields: the edit screen forgets the post once the form is built,
     * before the template asks.
     *
     *
     * @throws LogicException When no order form has been built yet.
     *
     * @since  2.0.0
     */
    public function invoiceDiffersOnForm(): bool
    {
        if ($this->formInvoiceDiffers === null) {
            throw new LogicException('The order form must be built before its invoice box is read.');
        }

        return $this->formInvoiceDiffers;
    }

    /**
     * Seed one bucket's dynamic fields: the resubmitted values win (a failed
     * validation must never lose what the admin typed), otherwise the stored
     * user-info row fills in.
     *
     * @param Form $form The order form.
     * @param string $bucket The field bucket (FIELDS_KEY / BILLING_FIELDS_KEY).
     * @param array $state The whole com_alfa.edit.order.data user state.
     * @param object|null $row The #__alfa_user_info row backing this bucket.
     *
     *
     * @since  2.0.0
     */
    private function prefillBucket(Form $form, string $bucket, array $state, ?object $row): void
    {
        // A repopulated POST wins: it is what the operator last typed.
        if (isset($state[$bucket]) && \is_array($state[$bucket])) {
            foreach ($state[$bucket] as $key => $value) {
                $form->setValue($key, $bucket, $value);
            }

            return;
        }

        // Otherwise the stored row, seeded through the one bucket seeder the
        // cart builder also uses.
        FieldsHelper::prefillBucket($form, $bucket, $row);
    }

    /**
     * Validate the order submission after taking off the form everything the
     * admin was never shown: the same authority the storefront applies, so a
     * rule that hides a field hides it on both sides of the app:
     *
     *   - the whole INVOICE bucket unless "different details" is ticked;
     *   - each field a ShowOn rule hides, per section.
     *
     * Removed fields also drop out of `Form::filter()`, so a value posted for a
     * hidden field can never reach a `#__alfa_user_info` row.
     *
     * @param Form $form The order form.
     * @param array $data The posted data.
     * @param string|null $group The form group.
     *
     * @return array|bool The filtered data, or false on validation failure.
     *
     * @since  2.0.0
     */
    public function validate($form, $data, $group = null)
    {
        $data = (array) $data;

        $isNew = (int) ($data['id'] ?? 0) === 0;

        // A new order's currency, when the submission names one, is a currency the shop publishes; the refusal names
        // the field. Nothing is put in its place.
        if ($isNew) {
            try {
                $this->sentCurrencyId(data: $data);
            } catch (RefusedException $e) {
                $this->setError(RefusedException::ofModel(refusal: $e->refusal));

                return false;
            }
        }

        // WHOSE FORM THIS IS. The buckets were built for the order's customer
        // (getForm), so visibility must be judged for that same customer here
        // - a field the customer has and the administrator does not would
        // otherwise escape the ShowOn prune entirely.
        $customerId = $isNew
            ? (int) ($data['id_user'] ?? 0)
            : (int) ($this->item->id_user ?? 0);

        // On creation the form was built with the OPERATOR's visibility (the
        // customer was not known yet), so the prune must judge by the same
        // rule; otherwise a field the operator can see but the picked
        // customer cannot would be pruned off a form that still demands it.
        $visibilityId = $isNew ? null : $customerId;

        // The email is demanded only where it is kept: a manual order for a
        // MEMBER takes the account's address (the form is built before the
        // customer is picked, so the field is on it and is relaxed on both
        // sides; see getForm); a GUEST order still has to give one. The order's
        // mails go to a guest's address, so an update that sends the delivery
        // details of a guest order that has one asks it too, so an update
        // never empties it. A guest order
        // placed with no e-mail stays savable without one.
        $emailColumn = RoleRegistry::column(RoleRegistry::EMAIL);
        $keepsEmail = !$isNew && \array_key_exists(FieldsHelper::FIELDS_KEY, $data) && (string) ($this->item->customer_email ?? '') !== '';

        if ($emailColumn !== null) {
            if ($isNew && $customerId > 0) {
                unset($data[FieldsHelper::FIELDS_KEY][$emailColumn], $data[FieldsHelper::BILLING_FIELDS_KEY][$emailColumn]);
            } elseif ($customerId <= 0 && ($isNew || $keepsEmail)) {
                $form->setFieldAttribute($emailColumn, 'required', 'true', FieldsHelper::FIELDS_KEY);
            }
        }

        // What the submission itself sends of each section, before a stored value is laid over it: the fields it is
        // told were not kept are among these.
        $sent = [
            FieldsHelper::FIELDS_KEY => array_map('strval', array_keys((array) ($data[FieldsHelper::FIELDS_KEY] ?? []))),
            FieldsHelper::BILLING_FIELDS_KEY => array_map('strval', array_keys((array) ($data[FieldsHelper::BILLING_FIELDS_KEY] ?? []))),
        ];

        // A WRITER WHOSE OMITTED KEYS MEAN "UNCHANGED" (the REST API): on an update, the details a submission sends are
        // laid over the order's stored records, so a field it leaves out keeps its value and the record is not replaced
        // by the part sent. The prune and the validation below then read the details whole. The order screen posts its
        // sections whole (an emptied field, an unticked box and a field its rule hides each mean empty), so it is not.
        if (!$isNew && $this->keepsOmittedDetails()) {
            $data = $this->withStoredDetails(data: $data, orderId: (int) ($data['id'] ?? 0), visibilityId: $visibilityId);

            $laidOver = [];

            // A choice laid over from the stored record is not judged again: the rule asks what the submission
            // sends, so a value stored before its option was renamed or removed does not refuse a write that never
            // named the field.
            foreach ($sent as $section => $names) {
                foreach (array_diff(array_map('strval', array_keys((array) ($data[$section] ?? []))), $names) as $name) {
                    $laidOver[] = $section . '.' . $name;

                    if ($form->getFieldAttribute($name, 'validate', '', $section) === 'choice') {
                        $form->setFieldAttribute($name, 'validate', '', $section);
                    }
                }
            }

            $this->takesStoredValues(laidBack: $laidOver);
        }

        // The invoice choice as the delivery details' display rules read it: as sent, or, on an API update that does not
        // state it, whether the order has invoice details of its own.
        $invoiceDiffers = \array_key_exists('invoice_differs', $data)
            ? !empty($data['invoice_differs'])
            : !$isNew && $this->keepsOmittedDetails() && $this->hasOwnInvoice(orderId: (int) ($data['id'] ?? 0));

        // An update that leaves the delivery details out (a REST PATCH of the note alone) leaves them as they are, so
        // they are not validated: a field the shop requires there is asked of a creation and of an update that sends
        // the details, never of one that does not. The order screen always sends them.
        if ($isNew || \array_key_exists(FieldsHelper::FIELDS_KEY, $data)) {
            $deliveryFields = FieldsHelper::getFields('cart.shipping', null, $visibilityId);
            $deliveryExtra = ['invoice_differs' => $invoiceDiffers ? '1' : null];
            $this->noteNotKept(
                section: FieldsHelper::FIELDS_KEY,
                fields: $deliveryFields,
                values: (array) ($data[FieldsHelper::FIELDS_KEY] ?? []),
                extra: $deliveryExtra,
                sent: $sent[FieldsHelper::FIELDS_KEY],
            );
            $data[FieldsHelper::FIELDS_KEY] = SubmitAuthority::prune(
                form: $form,
                fields: $deliveryFields,
                values: (array) ($data[FieldsHelper::FIELDS_KEY] ?? []),
                group: FieldsHelper::FIELDS_KEY,
                extra: $deliveryExtra,
            );
        } else {
            $form->removeGroup(FieldsHelper::FIELDS_KEY);
        }

        if (empty($data['invoice_differs'])) {
            $form->removeGroup(FieldsHelper::BILLING_FIELDS_KEY);
            unset($data[FieldsHelper::BILLING_FIELDS_KEY]);
        } elseif ($this->keepsStoredInvoice(data: $data, isNew: $isNew)) {
            // invoice_differs 1 with no invoice details, on an update through the API: a section not sent keeps its
            // stored value, so the order's own invoice details stay as they are and are not validated.
            $form->removeGroup(FieldsHelper::BILLING_FIELDS_KEY);
        } else {
            $billingFields = FieldsHelper::getFields('cart.billing', null, $visibilityId);
            $this->noteNotKept(
                section: FieldsHelper::BILLING_FIELDS_KEY,
                fields: $billingFields,
                values: (array) ($data[FieldsHelper::BILLING_FIELDS_KEY] ?? []),
                extra: [],
                sent: $sent[FieldsHelper::BILLING_FIELDS_KEY],
            );
            $data[FieldsHelper::BILLING_FIELDS_KEY] = SubmitAuthority::prune(
                form: $form,
                fields: $billingFields,
                values: (array) ($data[FieldsHelper::BILLING_FIELDS_KEY] ?? []),
                group: FieldsHelper::BILLING_FIELDS_KEY,
            );
        }

        $valid = parent::validate($form, $data, $group);

        // invoice_differs is not a field of the form, so the filter drops it; a submission that states it (the edit
        // form's ticked box, or a REST PATCH) keeps it, as 1 or 0, for save() to read as its choice about the invoice.
        if (\is_array($valid) && \array_key_exists('invoice_differs', $data)) {
            $valid['invoice_differs'] = empty($data['invoice_differs']) ? 0 : 1;
        }

        // The e-mail box of a status change is a tick box, and an unticked box posts nothing. The order screen posts
        // its status block whole, so on a form that carries the box its absence is the operator's "no e-mail for
        // this change", handed to save() as 0. A writer whose omitted keys mean "unchanged" (the REST API) says
        // nothing by leaving it out, and the status decides.
        if (
            \is_array($valid)
            && !$this->keepsOmittedDetails()
            && !\array_key_exists('status_notify', $valid)
            && $form->getField('status_notify') !== false
        ) {
            $valid['status_notify'] = 0;
        }

        // silent is not a field of the form either: a creation that states it (a REST POST) keeps it for save(), which
        // then leaves the customer out of the e-mail the new order's status owes, as a status change made silent does.
        if (\is_array($valid) && $isNew && !empty($data['silent'])) {
            $valid['silent'] = 1;
        }

        // The parts of an order created in one call, its lines, its parcel and its payment, are not fields of
        // the form either: a creation keeps them for save(), which reads them through OrderCreateParts and writes each
        // through its own writer in the creation's transaction. So is the source a REST client names its channel by,
        // which only the API model reads (newOrderSource()).
        if (\is_array($valid) && $isNew) {
            foreach (['lines', 'shipment', 'payment', 'source'] as $part) {
                if (\array_key_exists($part, $data)) {
                    $valid[$part] = $data[$part];
                }
            }
        }

        // The other system's id of the order (external_source with external_reference) is not a field of the form
        // either: a write that states it keeps it for save(), which checks its shape and that no other order holds it.
        if (\is_array($valid)) {
            foreach (['external_source', 'external_reference'] as $key) {
                if (\array_key_exists($key, $data)) {
                    $valid[$key] = $data[$key];
                }
            }
        }

        return $valid;
    }

    /**
     * Say which detail fields a submission sent that the order will not keep, for the REST answer's
     * meta.warnings (WriteWarnings): a field the shop's display rules hide for the details sent (hidden_by_rule),
     * removed as the checkout removes it, and a key that is no field of the section on this shop (not_a_field), which
     * the form leaves out. Only what the submission itself sent is named; a value laid over it from the stored record
     * is not.
     *
     * @param string $section FieldsHelper::FIELDS_KEY or FieldsHelper::BILLING_FIELDS_KEY.
     * @param object[] $fields The section's active field definitions.
     * @param array $values The section's values as they will be judged.
     * @param array $extra The non-field surfaces a rule may read (invoice_differs).
     * @param string[] $sent The keys the submission sent in the section.
     *
     * @since  3.0.0
     */
    private function noteNotKept(string $section, array $fields, array $values, array $extra, array $sent): void
    {
        if ($sent === []) {
            return;
        }

        $known = array_map(static fn (object $field): string => (string) ($field->field_name ?? ''), $fields);
        $hidden = SubmitAuthority::hiddenFields(fields: $fields, values: $values, extra: $extra);
        $invoice = $section === FieldsHelper::BILLING_FIELDS_KEY;

        foreach ($sent as $name) {
            // The key as the client sent it, its first 64 characters, and as a JSON pointer's segment (RFC 6901: ~ as ~0,
            // / as ~1), so a key with a slash points at itself.
            $shown = mb_substr((string) $name, 0, 64, 'UTF-8');
            $pointer = '/' . $section . '/' . str_replace(['~', '/'], ['~0', '~1'], $shown);

            if (!\in_array($name, $known, true)) {
                WriteWarnings::note(
                    code: WriteWarnings::NOT_A_FIELD,
                    detail: Text::sprintf($invoice ? 'COM_ALFA_ORDER_FIELD_NOT_IN_INVOICE' : 'COM_ALFA_ORDER_FIELD_NOT_IN_DELIVERY', $shown),
                    pointer: $pointer,
                );
            } elseif (\in_array($name, $hidden, true)) {
                WriteWarnings::note(
                    code: WriteWarnings::HIDDEN_BY_RULE,
                    detail: Text::sprintf('COM_ALFA_ORDER_FIELD_HIDDEN_BY_RULE', $shown),
                    pointer: $pointer,
                );
            }
        }
    }

    /**
     * Whether a submission keeps the order's stored invoice details whole: an update through the API (whose omitted
     * sections mean "unchanged") that sends no invoice details and states invoice_differs 1, or does not state it on an
     * order with invoice details of its own. invoice_differs 0 sent asks the order to invoice to its delivery details. The API refuses invoice_differs 1
     * without the details when the order has no invoice details of its own (OrdersController), so the details kept are
     * the order's own. The order screen posts its sections whole and keeps nothing this way.
     *
     * Kept by the model, so the save never collapses the invoice and the answer of a PATCH reads the order as
     * stored: before, an update of the delivery details alone pointed the invoice at the delivery record and the API
     * controller put the old pointer back after the answer had been made.
     *
     * @param array $data The submission (raw or validated).
     * @param bool $isNew Whether the order is being created.
     *
     * @since  3.0.0
     */
    private function keepsStoredInvoice(array $data, bool $isNew): bool
    {
        if ($isNew || !$this->keepsOmittedDetails() || \is_array($data[FieldsHelper::BILLING_FIELDS_KEY] ?? null)) {
            return false;
        }

        if (\array_key_exists('invoice_differs', $data)) {
            return !empty($data['invoice_differs']);
        }

        // Not stated: an order with invoice details of its own keeps them; one that invoices to its delivery details
        // goes on doing so, its invoice following the delivery record a change of the details writes.
        return $this->hasOwnInvoice(orderId: (int) ($data['id'] ?? $this->getState($this->getName() . '.id')));
    }

    /**
     * Whether an order has invoice details of its own: an invoice record that is not its delivery record.
     *
     * @param int $orderId The order.
     *
     * @since  3.0.0
     */
    private function hasOwnInvoice(int $orderId): bool
    {
        if ($orderId <= 0) {
            return false;
        }

        $db = $this->getDatabase();
        $pointers = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id_address_delivery', 'id_address_invoice']))
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadAssoc() ?: [];
        $invoice = (int) ($pointers['id_address_invoice'] ?? 0);

        return $invoice > 0 && $invoice !== (int) ($pointers['id_address_delivery'] ?? 0);
    }

    /**
     * Whether a submission's omitted detail fields mean "unchanged" (the REST API's PATCH) rather than "empty" (the order
     * screen, which posts its sections whole).
     *
     * @return bool False here; the API's order model answers true.
     *
     * @since  3.0.0
     */
    protected function keepsOmittedDetails(): bool
    {
        return false;
    }

    /**
     * The submission's detail sections laid over the order's stored records: for each section it sends (the delivery
     * details, and the invoice details), every field of that section it leaves out takes the stored record's value.
     * A section it does not send is left alone, and so is a field the stored record holds no value for.
     *
     * A choice field with several values is stored as a JSON list (UserInfoHelper::normalizeFieldValues()) and is
     * handed back as the list a submission sends; every other stored value is handed back as stored.
     *
     * @param array $data The submission.
     * @param int $orderId The order.
     * @param int|null $visibilityId Whose fields the sections show.
     *
     * @return array The submission with its sections completed.
     *
     * @since  3.0.0
     */
    private function withStoredDetails(array $data, int $orderId, ?int $visibilityId): array
    {
        if ($orderId <= 0) {
            return $data;
        }

        $db = $this->getDatabase();
        $pointers = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id_address_delivery', 'id_address_invoice']))
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadAssoc() ?: [];

        $sections = [
            FieldsHelper::FIELDS_KEY => ['cart.shipping', (int) ($pointers['id_address_delivery'] ?? 0)],
            FieldsHelper::BILLING_FIELDS_KEY => ['cart.billing', (int) ($pointers['id_address_invoice'] ?? 0)],
        ];

        foreach ($sections as $key => [$context, $recordId]) {
            if ($recordId <= 0 || !\is_array($data[$key] ?? null)) {
                continue;
            }

            $stored = $db->setQuery(
                $db->getQuery(true)
                    ->select('*')
                    ->from($db->quoteName('#__alfa_user_info'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $recordId, ParameterType::INTEGER),
            )->loadAssoc() ?: [];

            foreach (FieldsHelper::getFields($context, null, $visibilityId) as $field) {
                $column = (string) ($field->field_name ?? '');

                if ($column === '' || \array_key_exists($column, $data[$key]) || !isset($stored[$column]) || $stored[$column] === '') {
                    continue;
                }

                $value = $stored[$column];

                if ((string) ($field->type ?? '') === 'choice' && \is_string($value) && str_starts_with($value, '[')) {
                    $list = json_decode($value, true);
                    $value = \is_array($list) && array_is_list($list) ? $list : $value;
                }

                $data[$key][$column] = $value;
            }
        }

        return $data;
    }

    /**
     * The currency a new order is placed in, as the submission names it.
     *
     * Null when it names none: the order is placed in the shop's default currency, as the checkout and the order
     * screen place it. Otherwise the id of a currency the shop publishes, which the order is placed in.
     *
     * @param array $data The submission.
     *
     * @return int|null The currency id, or null when the submission names none.
     *
     * @throws RefusedException When it names anything else: a currency the shop does not publish, one that does not
     *                          exist, or a value that is not an id.
     *
     * @since  3.0.0
     */
    private function sentCurrencyId(array $data): ?int
    {
        $sent = $data['id_currency'] ?? null;

        if ($sent === null || $sent === '') {
            return null;
        }

        $id = \is_int($sent) || (\is_string($sent) && preg_match('/^[1-9][0-9]{0,9}$/', $sent) === 1) ? (int) $sent : 0;

        if ($id > 0) {
            $db = $this->getDatabase();
            $published = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__alfa_currencies'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->where($db->quoteName('state') . ' = 1')
                    ->bind(':id', $id, ParameterType::INTEGER),
            )->loadResult();

            if ($published === 1) {
                return $id;
            }
        }

        // Shown as sent when it is a plain value; anything else is not repeated back.
        $shown = \is_scalar($sent) && preg_match('/^[A-Za-z0-9_.+-]{1,40}$/', (string) $sent) === 1 ? (string) $sent : '?';

        throw RefusedException::invalid(code: 'invalid', sentence: Text::sprintf('COM_ALFA_ORDER_ERROR_CURRENCY_NOT_PUBLISHED', $shown), pointer: '/id_currency');
    }

    /**
     * Re-derive a GUEST order's customer snapshot from its delivery record
     * after a save, and log the correction with before/after values.
     *
     * @param int $orderId The order being saved.
     * @param object|null $prevOrder The order before the save (getItem()).
     * @param int $deliveryId The delivery record the order now points at.
     *
     *
     * @since  2.0.0
     */
    protected function refreshGuestSnapshot(int $orderId, ?object $prevOrder, int $deliveryId): void
    {
        if ($prevOrder === null || (int) ($prevOrder->customer_is_guest ?? 0) !== 1 || $deliveryId <= 0) {
            return;
        }

        $db = $this->getDatabase();
        $record = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_user_info'))
                ->where($db->quoteName('id') . ' = ' . $deliveryId),
        )->loadObject() ?: null;

        $snapshot = OrderIdentity::snapshotFromDetails($record);
        $before = [
            'name' => (string) ($prevOrder->customer_name ?? ''),
            'email' => (string) ($prevOrder->customer_email ?? ''),
        ];
        $after = ['name' => $snapshot['customer_name'], 'email' => $snapshot['customer_email']];

        // Nothing typed (a legacy record with no identity columns yet) keeps
        // whatever the snapshot already holds.
        if ($after === $before || ($after['name'] === '' && $after['email'] === '')) {
            return;
        }

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__alfa_orders'))
                ->set($db->quoteName('customer_name') . ' = ' . $db->quote(mb_substr($after['name'], 0, 400)))
                ->set($db->quoteName('customer_email') . ' = ' . $db->quote(mb_substr($after['email'], 0, 254)))
                ->where($db->quoteName('id') . ' = ' . $orderId),
        )->execute();

        // Inside the edit's transaction: the correction rolls back with its record.
        self::logOrderActivityStrict($orderId, 'order.customer_changed', 'Customer details corrected', [
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * Point the order at its invoice record, mirroring the checkout: the values
     * submitted under the invoice bucket become a record of their own, and an
     * absent bucket ("different details" unticked) means the delivery address
     * doubles as the invoice address.
     *
     * The write goes straight to the order row because `id_address_invoice` is
     * not a form field; it is resolved state, never something the admin types.
     *
     * @param int $orderId The order being saved.
     * @param array $data The validated submission (mutated: the resolved id).
     * @param int $customerId The order's customer (0 = guest: the order's own invoice record is kept when the details
     *                        say exactly what it holds, else a fresh row).
     * @param int $previousInvoiceId The invoice id before this save.
     *
     * @return bool True when the order points at its invoice record; false when billing details were submitted and no
     *              record came back to hold them, so the caller rolls the save back.
     *
     * @since  2.0.0
     */
    protected function saveInvoiceInfo(int $orderId, array &$data, int $customerId, int $previousInvoiceId): bool
    {
        $deliveryId = (int) ($data['id_address_delivery'] ?? 0);
        $billing = array_filter(
            (array) ($data[FieldsHelper::BILLING_FIELDS_KEY] ?? []),
            static fn ($value) => \is_array($value) ? $value !== [] : trim((string) $value) !== '',
        );

        if ($billing === []) {
            $invoiceId = $deliveryId;
        } else {
            // Reuse the order's own invoice record as the edit target so a
            // correction updates it instead of piling up rows; insertData still
            // snapshots it to a new row when an order has frozen it, and keeps
            // a guest's record that says exactly these details already.
            $invoiceId = UserInfoHelper::insertData(
                userId: $customerId,
                data: $billing,
                existingId: ($previousInvoiceId > 0 && $previousInvoiceId !== $deliveryId) ? $previousInvoiceId : null,
            );

            // Billing details were submitted and no row came back to hold them.
            // Answered rather than thrown, so the caller can roll the whole
            // save back instead of committing an order that points at nothing.
            if ($invoiceId <= 0) {
                return false;
            }
        }

        // Carry the resolved id into $data either way: the activity-log diff
        // reads it from there, so a silent skip would hide a real change.
        $data['id_address_invoice'] = $invoiceId;

        if ($invoiceId === $previousInvoiceId) {
            return true;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__alfa_orders'))
            ->set($db->quoteName('id_address_invoice') . ' = ' . ($invoiceId ?: 'NULL'))
            ->where($db->quoteName('id') . ' = ' . $orderId);
        $db->setQuery($query);
        $db->execute();

        return true;
    }

    /**
     * Create a `#__alfa_user_info` row from the dynamic checkout field values
     * of a manual order: the delivery-address record the order points at.
     *
     * WHOSE ROW IT IS has to be said, because `id_user` is NOT NULL DEFAULT 0
     * and 0 is not "unset"; it is the value UserInfoHelper reads as GUEST.
     * It stamps `$row->id_user = $userId` when it writes, keeps a guest's row
     * (id_user = 0) apart from every account, and EXCLUDES guest rows from a
     * customer's address book. So a registered customer whose address was typed
     * in by an admin used to end up with an address that customer could never see.
     *
     * @param array $fields Dynamic field values (field name => value).
     * @param int $userId The customer the row belongs to; 0 for a guest.
     *
     * @return int The new user_info id, 0 when nothing was submitted.
     *
     * @since  2.0.0
     */
    protected function createUserInfo(array $fields, int $userId = 0): int
    {
        $fields = array_filter($fields, static fn ($value) => $value !== '' && $value !== null);

        if ($fields === []) {
            return 0;
        }

        // The single write funnel's rules: only real columns, arrays encoded,
        // and a member's account-owned values (email) never on a record.
        $row = (object) UserInfoHelper::normalizeFieldValues($fields, $userId);
        unset($row->id);

        // Set AFTER the posted values are folded in, so a stray posted
        // `id_user` cannot decide who an address belongs to.
        $row->id_user = $userId;

        $this->getDatabase()->insertObject('#__alfa_user_info', $row, 'id');

        return (int) $row->id;
    }

    /**
     * The order form's data: the post Joomla kept for this order over the
     * stored order, or the stored order alone.
     *
     * The post is laid over the order, not shown alone. After an order refusal
     * core keeps the VALIDATED data, in which every field the save never takes
     * (filter="unset": the currency, the customer, the audit fields) is null.
     * Shown alone they rendered empty, the next Save posted '' for them (an
     * empty value is returned before any filter runs, so "unset" never removes
     * it) and the order refused every later Save as a cleared currency
     * field. What the operator typed still wins, and the status only
     * when the operator changed it.
     *
     * @return array|object The form data.
     *
     * @since  1.0.0
     */
    protected function loadFormData()
    {
        $data = $this->keptPostFor((int) $this->getState($this->formName . '.id'));

        if ($this->item === null) {
            $this->item = $this->getItem();
            if (empty($this->item)) {
                $this->item = [];
            }
        }

        if (empty($data)) {
            return $this->item;
        }

        // A modal's save can move the order's status (a payment or shipment
        // method's status map), and its return reloads with the page as it
        // was: the kept status was then the stale one, and Save wrote it back
        // over the automation. A kept status equal to the one
        // the page was loaded with was not changed there, so the stored one
        // is shown. When the operator did change it, theirs is kept.
        $loaded = $data[self::LOADED_STATUS_KEY] ?? null;
        unset($data[self::LOADED_STATUS_KEY]);

        if ($loaded !== null && (string) ($data['id_order_status'] ?? '') === (string) $loaded) {
            unset($data['id_order_status']);
        }

        foreach (\is_object($this->item) ? get_object_vars($this->item) : $this->item as $key => $value) {
            if (!\array_key_exists($key, $data) || $data[$key] === null) {
                $data[$key] = $value;
            }
        }

        return $data;
    }

    // Get order data (with money objects)
    //
    // Loading sequence:
    //   1. Order base row (parent::getItem) + Currency
    //   2. Items (with Money objects)
    //   3. User info
    //   4. Payments -> total_paid_real (Money objects)
    //   5. Shipments -> per-shipment costs (Money objects)
    //   6. Order totals via OrderTotalHelper::computeFromArrays()
    //      Uses already-loaded items + shipments + discounts from DB.
    //      Single source of truth: same formula as OrdersModel.
    //   7. History

    /**
     * The order with everything the order screen shows, every amount as Money
     * in the order's own currency at the scale the order froze.
     *
     * @param int|null $pk Order PK; null reads the model's state.
     *
     * @return object|null
     *
     * @throws OrderCurrencyException When the order exists and names no
     *                                currency: there is nothing to make Money
     *                                in. {@see self::getItemWithoutMoney()} is
     *                                what a screen shows in that case.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        $pk = (int) ($pk ?: $this->getState($this->getName() . '.id'));

        // THE CLEAR IS NOT HERE ANY MORE, and the comment that used to sit here
        // is why: it said "opening an order clears its notification", but
        // getItem() is not opening an order. It is every load of one: the
        // storefront's process page, EmailService composing the confirmation,
        // and placement's own reload of the order it has just created. That last
        // one runs in the same request as the push, so the new-order bell was
        // destroyed by the very placement that raised it and no operator ever
        // saw one. Clearing now happens where an operator genuinely opens the
        // record: administrator/src/View/Order/HtmlView.php's edit branch.

        if ($order = parent::getItem($pk)) {
            $db = $this->getDatabase();

            // A NEW order (manual creation form) has no id yet: typed loaders
            // below get a hard 0 and return their empty shapes, and the form's
            // money is read in the currency a new order takes. An order that
            // exists is read in the currency it names, or not at all.
            $orderId = (int) ($order->id ?? 0);
            $currency = $orderId > 0
                ? OrderCurrency::ofRow(orderId: $orderId, currencyId: $order->id_currency ?? null, scale: $order->currency_scale ?? null)
                : OrderCurrency::forNewOrder();

            // 1. Get order items (with money objects)
            $order->items = OrderHelper::getOrderItems($orderId, $currency);

            // Store currency object
            $order->currency = $currency;

            // Get user info
            $this->attachCustomer(order: $order);

            // Get payments (with money objects). A method's record is the record or null; one reader for the whole
            // order, so a method that several of its rows name one after the other is read once.
            $methods = new MethodRecord();
            $paymentMethods = $this->getOrderPayments($orderId);

            $order->payments = [];

            foreach ($paymentMethods as $paymentMethod) {
                $payment = $paymentMethod;
                $payment->params = $methods->read(kind: MethodState::PAYMENT, methodId: (int) $payment->id_payment_method, for: 'Payment #' . (int) $payment->id);

                // Convert to Money objects
                $paymentAmount = $this->toMoney($payment->amount, $currency);
                $payment->amount = $paymentAmount;
                $payment->conversion_rate = (float) ($payment->conversion_rate ?? 1.0);

                // No plugin is asked for a row's staff buttons here: a load serves the storefront, the e-mails and a
                // plugin's own read of its order as well. The order page and its JSON and REST answers ask where
                // they draw them (ActionRegistry::getPaymentActions(), getShipmentActions(), orderActions()).
                $order->payments[] = $payment;
            }

            // The edit view used to accumulate its own paid/refunded totals,
            // and the totals card computed its own clamped balance on top:
            // two more answers to a question that has one. Both read the same
            // facts as the list and the API now.
            $facts = OrderFacts::forOrder($orderId);

            $order->payment_facts = $facts;
            $order->total_paid_real = Money::of($facts->paid_real, $currency);
            $order->total_refunded_real = Money::of($facts->refunded_real, $currency);
            $order->still_held = Money::of($facts->still_held, $currency);
            // Taken back by the customer's bank: an orthogonal fact, never a refund.
            $order->charged_back = Money::of($facts->charged_back, $currency);
            // Signed: negative = overpaid.
            $order->balance = Money::of($facts->balance, $currency);
            // The reconciliation projection, for the order screen's own panel.
            // The SAME class the list asks, so the two cannot disagree about
            // one order.
            $order->reconciliation_facts = ReconciliationFacts::forOrder($orderId);
            // The same subtraction read from the other end, so the totals card
            // no longer computes an abs() of its own.
            $order->excess = Money::of($facts->excess, $currency);

            $order->selected_payment = $methods->read(kind: MethodState::PAYMENT, methodId: (int) ($order->id_payment_method ?? 0), for: 'Order #' . $orderId);

            // Get shipments (with money objects)
            $shipmentMethods = $this->getOrderShipments($orderId);

            $order->shipments = [];
            foreach ($shipmentMethods as $shipmentMethod) {
                $shipment = $shipmentMethod;
                $shipment->params = $methods->read(kind: MethodState::SHIPMENT, methodId: (int) $shipment->id_shipment_method, for: 'Shipment #' . (int) $shipment->id);

                // Convert to Money objects
                $shipment->shipping_cost_tax_incl = $this->toMoney($shipment->shipping_cost_tax_incl, $currency);
                $shipment->shipping_cost_tax_excl = $this->toMoney($shipment->shipping_cost_tax_excl, $currency);
                $shipment->weight = (float) ($shipment->weight ?? 0);

                // Items assigned to this shipment (for list display)
                $shipment->items = $this->getShipmentItemNames((int) $shipment->id);

                $order->shipments[] = $shipment;
            }

            $order->selected_shipment = $methods->read(kind: MethodState::SHIPMENT, methodId: (int) ($order->id_shipment_method ?? 0), for: 'Order #' . $orderId);

            // 5. CALCULATE ORDER TOTALS: Single Source of Truth
            //
            // Delegates to OrderTotalHelper::computeFromArrays() which
            // contains THE formula: grand_total = items + shipping - discounts
            //
            // Uses already-loaded entities from steps 1 and 4.
            // Only discounts need a DB query (not loaded elsewhere).
            //
            // The helper handles:
            //   - Money object extraction (via extractFloat)
            //   - Discount tax-inclusive approximation (excl x avg tax multiplier)
            //   - Both incl and excl totals in one call

            // Load discount cart rules (only entity not loaded in earlier steps)
            $discountQuery = $db->getQuery(true)
                ->select(['value_tax_excl', 'value_tax_incl', 'discount_class', 'free_shipping'])
                ->from('#__alfa_order_cart_rule')
                ->where('id_order = ' . (int) $order->id)
                ->where('deleted = 0');
            $db->setQuery($discountQuery);
            $discountRows = $db->loadObjectList() ?: [];

            // The coupons on the order, and whether staff may change them here.
            $order->coupons = OrderCoupons::onOrder(orderId: (int) $order->id);

            // Load frozen cart contributions (labeled charge rows, for the
            // totals card and the formula alike)
            $contributionQuery = $db->getQuery(true)
                ->select('*')
                ->from('#__alfa_order_contributions')
                ->where('id_order = ' . (int) $order->id)
                ->order('sort_order ASC');
            $db->setQuery($contributionQuery);
            $order->contributions = $db->loadObjectList() ?: [];

            foreach ($order->contributions as $contribution) {
                $contribution->amount_tax_incl_money = Money::of((float) $contribution->amount_tax_incl, $currency);
            }

            // Compute all totals through the single source of truth: the
            // same loader-backed path every other reader uses. Passing the
            // Money-hydrated in-memory arrays here re-rounded every line to
            // the display scale before summing, so the edit view could differ
            // from the helper/list by sub-cent legacy amounts; and the local
            // shipment array included cancelled/returned parcels the formula
            // must ignore. getBreakdown() loads raw rows with the ONE
            // population definition, so all readers agree by construction.
            $totals = OrderTotalHelper::getBreakdown((int) $order->id);

            // Wrap results as Money objects for the view templates
            OrderTotalHelper::attach(order: $order, totals: $totals, currency: $currency);

            // 6. Get order history
            $order->history = $this->getOrderHistory($orderId);

            // Get currency data
            $order->currency_data = $currency;

            $this->item = $order;
            return $order;
        }

        return null;
    }

    /**
     * An order that names no currency, as a screen may still show it: who and
     * what it is, and its stored rows, with no money built from them.
     *
     * {@see self::getItem()} refuses such an order, because every amount it
     * hands over is Money and there is no currency to make Money in. An
     * administrator must still be able to open the order and read its id, and
     * a client reading it is told what is stored rather than refused, so the
     * order screen and the REST order ask here instead. Nothing returned is
     * formatted, and no fact that needs a currency (the balance, the paid
     * state) is derived.
     *
     * @param int $pk Order PK.
     *
     * @return object|null The order row with its customer (user_name,
     *                     user_email, customer_kind, user_info, invoice_info),
     *                     the stored items, payments, shipments and
     *                     contributions rows, its history, and
     *                     currency = null; null when there is no such order.
     *
     * @since  2.0.0
     */
    public function getItemWithoutMoney(int $pk): ?object
    {
        $order = $pk > 0 ? parent::getItem($pk) : null;

        if (!\is_object($order) || (int) ($order->id ?? 0) !== $pk) {
            return null;
        }

        $db = $this->getDatabase();

        $this->attachCustomer(order: $order);

        $order->currency = null;
        $order->currency_data = null;

        $order->items = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_order_items'))
                ->where($db->quoteName('id_order') . ' = ' . $pk)
                ->order($db->quoteName('added') . ' ASC'),
        )->loadObjectList() ?: [];

        foreach ($order->items as $line) {
            // Frozen {lang: text} name, in the reader's language.
            $line->name = MultilingualHelper::resolveLangMap($line->name);
        }

        $order->payments = $this->getOrderPayments($pk) ?: [];
        $order->shipments = $this->getOrderShipments($pk) ?: [];

        $order->contributions = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_order_contributions'))
                ->where($db->quoteName('id_order') . ' = ' . $pk)
                ->order($db->quoteName('sort_order') . ' ASC'),
        )->loadObjectList() ?: [];

        $order->history = $this->getOrderHistory($pk);

        return $order;
    }

    /**
     * The customer of an order, and the delivery and invoice records it
     * points at.
     *
     * The customer is the order's own snapshot (OrderIdentity): a guest, an
     * account, or an account since deleted. Shown for every order; the
     * delivery and invoice details are the dynamic fields.
     *
     * @param object $order The order row; user_name, user_email,
     *                      customer_kind, user_info and invoice_info are set
     *                      on it.
     *
     *
     * @since  2.0.0
     */
    private function attachCustomer(object $order): void
    {
        $db = $this->getDatabase();

        $customer = OrderIdentity::forOrder($order);
        $order->user_name = $customer['name'];
        $order->user_email = $customer['email'];
        $order->customer_kind = Text::_('COM_ALFA_CUSTOMER_KIND_' . strtoupper($customer['kind']));

        if ($order->id_address_delivery) {
            $query = $db->getQuery(true);
            $query->select('*')
                ->from('#__alfa_user_info')
                ->where('id = ' . $db->quote($order->id_address_delivery));
            $db->setQuery($query);
            $order->user_info = $db->loadObject();
        }

        // The invoice record, when the order bills to one of its own. Same
        // id as delivery = "invoice to the delivery address", so the row is
        // already loaded above and is deliberately not fetched twice.
        if ($order->id_address_invoice && (int) $order->id_address_invoice !== (int) $order->id_address_delivery) {
            $query = $db->getQuery(true);
            $query->select('*')
                ->from($db->quoteName('#__alfa_user_info'))
                ->where($db->quoteName('id') . ' = ' . (int) $order->id_address_invoice);
            $db->setQuery($query);
            $order->invoice_info = $db->loadObject();
        }
    }

    // Payments

    public function getPaymentData($pk = null)
    {
        if ($pk == null) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('a.*')
            ->from($db->quoteName('#__alfa_order_payments', 'a'))
            ->where($db->quoteName('a.id') . ' = ' . $db->quote($pk));

        $db->setQuery($query);
        $payment = $db->loadObject();

        if ($payment) {
            $payment->params = MethodRecord::of(kind: MethodState::PAYMENT, methodId: (int) $payment->id_payment_method, for: 'Payment #' . (int) $payment->id);

            // A payment is money in its order's currency, and in no other. Its
            // popup shows the figure as stored, at the currency's decimal places
            // (19.40), so a row finer than its order's money is refused on Save
            // rather than rounded by the display.
            $currency = OrderCurrency::of(orderId: (int) $payment->id_order);
            $payment->stored_figures = $this->storedFigures(row: $payment, columns: ['amount'], currency: $currency);
            $payment->amount = $this->toMoney($payment->amount, $currency);
        }

        return $payment;
    }

    /**
     * Load all payment rows for an order from #__alfa_order_payments.
     *
     * @param int $orderId The order id.
     *
     * @return array An array of payment row objects.
     *
     * @since  1.0.0
     */
    public function getOrderPayments($orderId)
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('*')
            ->from($db->quoteName('#__alfa_order_payments'))
            ->where($db->quoteName('id_order') . ' = ' . (int) $orderId);

        $db->setQuery($query);
        return $db->loadObjectList();
    }

    /**
     * Save or update an order payment record.
     *
     * Delegates to PaymentLedger for all database operations,
     * activity logging, and server-side defaults.
     *
     * The helper handles:
     *   - the amount as the exact decimal text of the order's Money
     *   - Method name snapshotting
     *   - Auto-fill: added, id_employee, id_currency
     *   - Change detection and activity logging
     *
     * @param array &$data Form data (by reference, PK set on insert)
     *
     * @return bool False when the ledger refused the write, or it failed ({@see self::ledgerWrite()}).
     *
     * @since  1.0.0
     */
    public function saveOrderPayment(&$data): bool
    {
        return $this->ledgerWrite(function () use (&$data): bool {
            return $this->writeOrderPayment($data);
        }, what: 'payment', orderId: (int) ($data['id_order'] ?? 0));
    }

    /**
     * The write of {@see self::saveOrderPayment()}.
     *
     * @param array $data The form's data (by reference, its id set on insert).
     *
     * @since  3.0.0
     */
    private function writeOrderPayment(array &$data): bool
    {
        // Strip nested 'payment' key if present (from form binding)
        $saveData = $data;
        if (isset($saveData['payment'])) {
            unset($saveData['payment']);
        }

        if ($this->refusesMethod(kind: MethodKind::Payment, data: $saveData)) {
            return false;
        }

        $isNew = empty($saveData['id']) || (int) $saveData['id'] === 0;

        if ($isNew) {
            // Create
            // A linked refund is recorded only by the payment's Refund action,
            // which writes the link.
            if ((int) ($saveData['id_refunded_payment'] ?? 0) > 0) {
                Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_PAYMENT_REFUND_LINK_ON_NEW_REFUSED'), 'error');

                return false;
            }

            // A reversal or a chargeback is recorded from the payment's actions.
            if (\in_array((string) ($saveData['payment_type'] ?? ''), PaymentLedger::FACT_TYPES, true)) {
                Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_PAYMENT_FACT_TYPE_REFUSED'), 'error');

                return false;
            }

            if ($this->refuseTypedRefund(data: $saveData, stored: null)) {
                return false;
            }

            // A refund typed by staff is a refund start: create() decides it again under the order's lock.
            $newId = PaymentLedger::create(data: $saveData, refundStart: true, byHand: true);

            if ($newId === false) {
                return false;
            }

            $data['id'] = $newId;

            return true;
        }

        // Update
        $id = (int) $saveData['id'];

        $db = $this->getDatabase();
        $stored = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'id_order', 'payment_type', 'transaction_status', 'amount', 'id_refunded_payment', 'transaction_id', 'id_payment_method', 'payment_method_type', 'id_credit_transaction']))
                ->from($db->quoteName('#__alfa_order_payments'))
                ->where($db->quoteName('id') . ' = ' . $id),
        )->loadObject();

        if ($stored !== null && $this->refuseTypedRefund(data: $saveData, stored: $stored)) {
            return false;
        }

        // The payment form is a staff entry point: its write is held to the staff guard, and the payment's plugin is
        // asked before the payment is set to cancelled or failed, or moved to another payment method.
        $success = PaymentLedger::update($id, $saveData, staff: true);

        if ($success) {
            $data['id'] = $id;
        }

        return $success;
    }

    /**
     * Refuse a payment or a parcel that names a method it may not name ({@see self::methodRefusal()}), and tell the
     * operator.
     *
     * @param MethodKind $kind The kind of method the write names.
     * @param array $data The write's data.
     *
     * @return bool True when the write is refused; the reason is told as {@see self::refuseOrderItem()} tells it.
     *
     * @since  3.0.1
     */
    private function refusesMethod(MethodKind $kind, array $data): bool
    {
        $refusal = $this->methodRefusal(kind: $kind, data: $data);

        if ($refusal === null) {
            return false;
        }

        $this->refuseOrderItem($refusal);

        return true;
    }

    /**
     * Why a payment or a parcel may not name the method it names, for the operator, or null when it may or names none.
     *
     * The two forms list the shop's methods by the one rule of the record pickers: the published and the unpublished
     * ones, an archived one or one in the trash only where it is in use already (on the row that is on it, and on a
     * new payment of an order that is on it, whose method is the form's default). A write that names an id itself
     * (the REST API's, a form sent after its method was deleted or put in the trash, a post made by hand) is held to
     * the same choice ({@see MethodState::refusing()}): the id is a whole number above zero of a method the shop has,
     * since a row on an id that is no method would record no plugin, and of an archived method or one in the trash
     * only when the row, or a new row's order, is on it already. A write that names no method (the key left out, null
     * or empty) is judged by its own rules.
     *
     * @param MethodKind $kind The kind of method the write names.
     * @param array $data The write's data: the row's id for a row that exists, the order's for a new one.
     *
     * @since  3.0.1
     */
    private function methodRefusal(MethodKind $kind, array $data): ?string
    {
        $value = $data['id_' . $kind->value . '_method'] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        $named = match (true) {
            \is_int($value) => $value,
            \is_string($value) && preg_match('/^-?[0-9]{1,10}$/D', $value) === 1 => (int) $value,
            default => 0,
        };
        $stops = MethodState::refusing(
            kind:     $kind->value,
            methodId: $named,
            rowId:    (int) ($data['id'] ?? 0),
            orderId:  (int) ($data['id_order'] ?? 0),
        );

        return match ($stops) {
            null => null,
            MethodState::MISSING => Text::sprintf($kind->textKey('COM_ALFA_ORDER_{KIND}_METHOD_UNKNOWN'), $named),
            default => RecordPickerPolicy::refusalOf(
                field:   Text::_($kind->textKey('COM_ALFA_{KIND}_METHOD')),
                refused: [$named => (string) $stops->pickerReason()],
                names:   array_filter([$named => $this->methodName(kind: $kind, methodId: $named)]),
            ),
        };
    }

    /**
     * A method's name in the operator's language, for a sentence that names it; '' when it has none or it cannot be
     * read, and the sentence then names the method by its number.
     *
     * @param MethodKind $kind The kind of method.
     * @param int $methodId The method.
     *
     * @since  3.0.1
     */
    private function methodName(MethodKind $kind, int $methodId): string
    {
        try {
            return (string) MultilingualHelper::getTranslatedValue(
                id:                $methodId,
                tableName:         $kind->methodTable(),
                primaryColumnName: $kind->languageKey(),
                field:             'name',
            );
        } catch (RuntimeException) {
            return '';
        }
    }

    /**
     * Refuse a refund typed into the payment form while the refund block holds,
     * or beyond what the order may still refund once its pending provider
     * refunds are reserved: the ledger decides
     * ({@see PaymentLedger::staffRefundRefusal()},
     * {@see PaymentLedger::staffRefundReservedRefusal()}), this tells the
     * operator, pointing to Record this refund and the resolutions for the block.
     * A refund already in the books may still be edited or settled; raising a
     * pending or authorized one is decided as a start for its increase.
     *
     * @param array $data The form's save data.
     * @param object|null $stored The row as stored (id, id_order, payment_type,
     *                            transaction_status, amount, id_refunded_payment,
     *                            transaction_id, id_payment_method,
     *                            payment_method_type, id_credit_transaction);
     *                            null for a new row.
     *
     * @return bool True when the save is refused; the reason is enqueued for the operator.
     *
     * @since  2.1.0
     */
    private function refuseTypedRefund(array $data, ?object $stored): bool
    {
        $orderId = (int) ($data['id_order'] ?? $stored->id_order ?? 0);

        // The staff guard, asked first so the operator is told before anything is written: a reservation whose money
        // the provider moved goes through the way out, never through this form; a gateway payment's pending refund
        // keeps its amount and reference and is settled by its provider only; a gateway payment keeps its method and
        // its provider transaction id.
        $moved = $stored !== null ? PaymentLedger::staffWriteRefusal(stored: $stored, data: $data) : null;

        if ($moved !== null) {
            Factory::getApplication()->enqueueMessage(htmlspecialchars($moved, ENT_QUOTES, 'UTF-8'), 'error');

            return true;
        }

        $refusal = PaymentLedger::staffRefundRefusal(stored: $stored, data: $data, orderId: $orderId);
        $key = 'COM_ALFA_PAYMENT_REFUND_TYPED_BLOCKED';

        if ($refusal === null) {
            $refusal = PaymentLedger::staffRefundReservedRefusal(stored: $stored, data: $data, orderId: $orderId);
            $key = 'COM_ALFA_PAYMENT_REFUND_TYPED_RESERVED';
        }

        if ($refusal === null) {
            return false;
        }

        // Escaped: the reason quotes the provider's refund ids.
        Factory::getApplication()->enqueueMessage(htmlspecialchars(Text::sprintf($key, $refusal), ENT_QUOTES, 'UTF-8'), 'error');

        return true;
    }

    /**
     * Delete an order payment record.
     *
     * Delegates to PaymentLedger::delete() which handles
     * pre-delete snapshot and activity logging, once the payment's
     * plugin has no objection (onAdminPaymentCancel).
     *
     * @param int $id Payment row PK
     * @param int $id_order Order PK
     *
     * @return bool False when the ledger refused the removal, or it failed ({@see self::ledgerWrite()}).
     *
     * @since  1.0.0
     */
    public function deleteOrderPayment($id, $id_order): bool
    {
        return $this->ledgerWrite(static fn (): bool => PaymentLedger::delete((int) $id, (int) $id_order), what: 'payment', orderId: (int) $id_order);
    }

    /**
     * Load a single payment row by its primary key from #__alfa_order_payments.
     *
     * @param int $id The payment row id.
     *
     * @return object|null The payment row object, or null if not found.
     *
     * @since  1.0.0
     */
    protected function getOrderPayment($id)
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('*')
            ->from($db->quoteName('#__alfa_order_payments'))
            ->where($db->quoteName('id') . ' = ' . (int) $id);

        $db->setQuery($query);
        return $db->loadObject();
    }

    // Shipments

    public function getShipmentData($pk = null)
    {
        if ($pk == null) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('a.*')
            ->from($db->quoteName('#__alfa_order_shipments', 'a'))
            ->where($db->quoteName('a.id') . ' = ' . $db->quote($pk));

        $db->setQuery($query);
        $shipment = $db->loadObject();

        if ($shipment) {
            $shipment->params = MethodRecord::of(kind: MethodState::SHIPMENT, methodId: (int) $shipment->id_shipment_method, for: 'Shipment #' . (int) $shipment->id);

            // A shipping cost is money in its order's currency, and in no other;
            // the popup shows the costs as stored (see getPaymentData()).
            $currency = OrderCurrency::of(orderId: (int) $shipment->id_order);
            $shipment->stored_figures = $this->storedFigures(row: $shipment, columns: ['shipping_cost_tax_incl', 'shipping_cost_tax_excl'], currency: $currency);
            $shipment->shipping_cost_tax_incl = $this->toMoney($shipment->shipping_cost_tax_incl, $currency);
            $shipment->shipping_cost_tax_excl = $this->toMoney($shipment->shipping_cost_tax_excl, $currency);
        }

        return $shipment;
    }

    /**
     * Load all shipment rows for an order from #__alfa_order_shipments.
     *
     * @param int $orderId The order id.
     *
     * @return array An array of shipment row objects.
     *
     * @since  1.0.0
     */
    public function getOrderShipments($orderId)
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('*')
            ->from($db->quoteName('#__alfa_order_shipments'))
            ->where($db->quoteName('id_order') . ' = ' . (int) $orderId);

        $db->setQuery($query);
        return $db->loadObjectList();
    }

    /**
     * Save or update an order shipment record.
     *
     * Delegates to ShipmentLedger for all database operations,
     * item assignment, and activity logging. The parcel popup and the REST
     * shipment verbs save here, so the charge is one an operator entered:
     * the ledger judges it against the entry mode it is entered under.
     *
     * The helper handles:
     *   - the costs as the exact decimal text of the order's Money
     *   - Method name snapshotting
     *   - Auto-fill: added, id_employee, id_currency
     *   - Item assignment via 'items' key
     *   - Change detection and activity logging
     *
     * @param array &$data Form data (by reference, PK set on insert)
     *
     * @return bool False when the ledger refused the write, or it failed ({@see self::ledgerWrite()}).
     *
     * @since  1.0.0
     */
    public function saveOrderShipment(&$data): bool
    {
        return $this->ledgerWrite(function () use (&$data): bool {
            return $this->writeOrderShipment($data);
        }, what: 'parcel', orderId: (int) ($data['id_order'] ?? 0));
    }

    /**
     * The write of {@see self::saveOrderShipment()}.
     *
     * @param array $data The form's data (by reference, its id set on insert).
     *
     * @since  3.0.0
     */
    private function writeOrderShipment(array &$data): bool
    {
        // Strip nested 'shipment' key if present (from form binding)
        $saveData = $data;
        if (isset($saveData['shipment'])) {
            unset($saveData['shipment']);
        }

        if ($this->refusesMethod(kind: MethodKind::Shipment, data: $saveData)) {
            return false;
        }

        $isNew = empty($saveData['id']) || (int) $saveData['id'] === 0;

        if ($isNew) {
            // Create
            $newId = ShipmentLedger::create($saveData, entered: true);

            if ($newId === false) {
                return false;
            }

            $data['id'] = $newId;

            return true;
        }

        // Update
        $id = (int) $saveData['id'];

        $success = $this->askingTheCarrier(
            shipmentId: $id,
            write: static fn (): bool => ShipmentLedger::update($id, $saveData, entered: true),
            save: $saveData,
        );

        if ($success) {
            $data['id'] = $id;
        }

        return $success;
    }

    /**
     * Delete an order shipment record.
     *
     * Delegates to ShipmentLedger::delete() which handles
     * item unassignment, pre-delete snapshot, and activity logging, once the
     * shipment's plugin has no objection ({@see self::askingTheCarrier()}).
     *
     * @param int $id Shipment row PK
     * @param int $id_order Order PK
     *
     * @return bool False when the ledger refused the removal, or it failed ({@see self::ledgerWrite()}).
     *
     * @since  1.0.0
     */
    public function deleteOrderShipment($id, $id_order): bool
    {
        return $this->ledgerWrite(fn (): bool => $this->askingTheCarrier(
            shipmentId: (int) $id,
            write: static fn (): bool => ShipmentLedger::delete((int) $id, (int) $id_order),
        ), what: 'parcel', orderId: (int) $id_order);
    }

    /**
     * Delete one shipment, or save it, once the plugin it records has no objection (onAdminShipmentCancel): a parcel
     * booked with a carrier is not dropped here, by its delete, its change to cancelled or its move to another shipping
     * method, while it stays booked there.
     *
     * Not asked: a shipment that records no plugin, a save that neither cancels nor moves it, a save the ledger refuses
     * for its status ({@see ShipmentLedger::statusRefusal()}), and a delete the ledger refuses itself. The plugin answers with no transaction open, since it may ask its carrier, and under the
     * shipment's booking lock, so no booking of it starts or ends meanwhile. Given another shipping method since, the
     * shipment was never judged on that one: nothing is written.
     *
     * A plugin that is disabled or gone cannot answer: the delete is refused, as an order's is, and the cancel and the
     * move go on and say that the carrier was not asked, so a shop that no longer has the plugin can still close its
     * shipments or give them to another carrier.
     *
     * @param int $shipmentId The shipment.
     * @param Closure(): bool $write The ledger's write.
     * @param array|null $save The fields a save writes; null for a delete.
     *
     * @return bool Whether it was written; a refusal is told as {@see self::refuseOrderItem()} tells one.
     *
     * @throws Throwable What the plugin threw, or the write's own failure.
     *
     * @since  3.0.1
     */
    private function askingTheCarrier(int $shipmentId, Closure $write, ?array $save = null): bool
    {
        $shipment = $shipmentId > 0 ? $this->getOrderShipment($shipmentId) : null;

        // A shipment that is not there is the ledger's to answer, and so is a save it refuses for its status: no
        // carrier is asked about a change that is not written.
        if (!\is_object($shipment) || ($save !== null && ShipmentLedger::statusRefusal(data: $save) !== null)) {
            return $write();
        }

        // A save that keeps the shipment with its carrier waits for no booking of it.
        if ($save !== null && !self::leavesItsCarrier(shipment: $shipment, save: $save)) {
            return $this->writeAsAsked(shipment: $shipment, write: $write);
        }

        $written = false;
        $free = ShipmentBookingLock::run($shipmentId, function () use ($shipmentId, $write, $save, &$written): void {
            $written = $this->writeOnceAsked(shipment: $this->getOrderShipment($shipmentId), write: $write, save: $save);
        });

        if (!$free) {
            $this->refuseOrderItem(Text::sprintf('COM_ALFA_SHIPMENT_CANCEL_BUSY', $shipmentId));
        }

        return $written;
    }

    /**
     * The question of {@see self::askingTheCarrier()} and the write after it, under the shipment's booking lock.
     *
     * @param object|null $shipment The shipment, read under the lock.
     * @param Closure(): bool $write The ledger's write.
     * @param array|null $save The fields a save writes; null for a delete.
     *
     * @return bool Whether it was written.
     *
     * @throws Throwable What the plugin threw, or the write's own failure.
     *
     * @since  3.0.1
     */
    private function writeOnceAsked(?object $shipment, Closure $write, ?array $save): bool
    {
        $type = $shipment !== null ? ActionRegistry::methodType($shipment, 'shipment_method_type') : '';

        if ($type === '' || ($save === null ? OrderEvidence::parcelStays(parcel: $shipment) : !self::leavesItsCarrier(shipment: $shipment, save: $save))) {
            return $shipment === null ? $write() : $this->writeAsAsked(shipment: $shipment, write: $write);
        }

        $deletes = $save === null;
        $newMethod = $deletes ? 0 : self::newMethod(shipment: $shipment, save: $save);
        $unasked = null;
        $refusal = PluginOfRecord::ask(
            group: 'alfa-shipments',
            type: $type,
            event: new AdminShipmentCancelEvent('onAdminShipmentCancel', [
                'subject' => self::getItem((int) $shipment->id_order),
                'method' => $shipment,
                'deletes' => $deletes,
                'newMethod' => $newMethod,
            ]),
            id: (int) $shipment->id,
            words: match (true) {
                $deletes => self::SHIPMENT_DELETE_WORDS,
                $newMethod !== 0 => self::SHIPMENT_MOVE_WORDS,
                default => self::SHIPMENT_CANCEL_WORDS,
            },
            unasked: $unasked,
        );

        if ($refusal !== null && ($deletes || $unasked === null)) {
            $this->refuseOrderItem($refusal);

            return false;
        }

        $written = $this->writeAsAsked(shipment: $shipment, write: $write);

        if ($written && $unasked !== null) {
            WriteWarnings::note(code: WriteWarnings::CARRIER_NOT_ASKED, detail: $unasked, pointer: $newMethod !== 0 ? '/id_shipment_method' : '/status');
            Factory::getApplication()->enqueueMessage(htmlspecialchars($unasked, ENT_QUOTES, 'UTF-8'), 'warning');
        }

        return $written;
    }

    /**
     * Whether a save takes the shipment from its carrier: it sets it to cancelled, or moves it to another shipping method.
     *
     * @param object $shipment The shipment as it stands.
     * @param array $save The fields the save writes.
     *
     * @since  3.0.1
     */
    private static function leavesItsCarrier(object $shipment, array $save): bool
    {
        return self::newMethod(shipment: $shipment, save: $save) !== 0
            || ((string) ($save['status'] ?? '') === ShipmentLedger::STATUS_CANCELLED && $shipment->status !== ShipmentLedger::STATUS_CANCELLED);
    }

    /**
     * The shipping method a save moves the shipment to; 0 when it keeps its own. A save that names none leaves the
     * shipment its plugin.
     *
     * @param object $shipment The shipment as it stands.
     * @param array $save The fields the save writes.
     *
     * @since  3.0.1
     */
    private static function newMethod(object $shipment, array $save): int
    {
        $method = (int) ($save['id_shipment_method'] ?? 0);

        return $method === (int) $shipment->id_shipment_method ? 0 : $method;
    }

    /**
     * The write of {@see self::askingTheCarrier()}, while the shipment still has the shipping method and the plugin it
     * was judged on: compared under the order's lock, which every writer of a shipment takes first.
     *
     * @param object $shipment The shipment as it was judged.
     * @param Closure(): bool $write The ledger's write.
     *
     * @throws Throwable The write's own failure.
     *
     * @since  3.0.1
     */
    private function writeAsAsked(object $shipment, Closure $write): bool
    {
        $db = $this->alfaDriver();
        $db->transactionStart(true);

        try {
            $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_orders')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $shipment->id_order . ' FOR UPDATE')->loadResult();
            $now = $db->setQuery('SELECT ' . $db->quoteName('id_shipment_method') . ', ' . $db->quoteName('shipment_method_type')
                . ' FROM ' . $db->quoteName('#__alfa_order_shipments') . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $shipment->id . ' FOR UPDATE')->loadRow();

            // A shipment that is gone is the ledger's to answer.
            $moved = $now !== null && ((int) $now[0] !== (int) $shipment->id_shipment_method || (string) $now[1] !== (string) $shipment->shipment_method_type);

            if ($moved || !$write()) {
                TransactionState::rollBackLevel($db);

                if ($moved) {
                    $this->refuseOrderItem(Text::sprintf('COM_ALFA_SHIPMENT_CANCEL_CHANGED', (int) $shipment->id));
                }

                return false;
            }
        } catch (Throwable $e) {
            TransactionState::rollBackLevel($db, $e);

            throw $e;
        }

        TransactionState::commitLevel($db);

        return true;
    }

    /**
     * Write one of the order's payments or parcels through its ledger, and tell a write that failed from a refusal. The
     * ledger has told staff why it refused. A failure leaves the model's error a {@see FailedException}, which the REST
     * API answers 500: one the ledger answers is in the log and told already, one it throws is written and told here,
     * as is a refusal it throws ({@see self::orderPartStopped()}).
     *
     * @param Closure(): bool $write The write.
     * @param string $what What it writes, for the log.
     * @param int $orderId The order.
     *
     * @return bool Whether it was written.
     *
     * @since  3.0.0
     */
    private function ledgerWrite(Closure $write, string $what, int $orderId): bool
    {
        $failures = LedgerFailures::count();

        try {
            $written = $write();
        } catch (Throwable $e) {
            $this->orderPartStopped(thrown: $e, refusal: match (true) {
                $e instanceof CreditNoteRefusedException => StaffWords::alone($e->reason()),
                $e instanceof RefusedException, $e instanceof OrderCurrencyException => ErrorText::of($e),
                default => '',
            }, what: 'A ' . $what . ' of order #' . $orderId);

            return false;
        }

        if (!$written && LedgerFailures::count() > $failures) {
            $this->setError(new FailedException(sentence: Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED')));
        }

        return $written;
    }

    /**
     * Get item IDs assigned to a shipment (for form pre-selection).
     *
     * Delegates to ShipmentLedger::getItemIds().
     *
     * @param int $shipmentId Shipment PK
     *
     * @return array Array of order_items.id values
     *
     * @since  1.0.0
     */
    protected function getShipmentItemIds(int $shipmentId): array
    {
        return ShipmentLedger::getItemIds($shipmentId);
    }

    /**
     * Get human-readable item names assigned to a shipment.
     *
     * Delegates to ShipmentLedger::getItemNames().
     *
     * @param int $shipmentId Shipment PK
     *
     * @return string Comma-separated item names, or empty string
     *
     * @since  1.0.0
     */
    protected function getShipmentItemNames(int $shipmentId): string
    {
        return ShipmentLedger::getItemNames($shipmentId);
    }

    /**
     * Load a raw shipment row by PK (for diffs and logging)
     *
     * @param int $id Shipment row PK
     * @return object|null
     * @since  1.0.0
     */
    protected function getOrderShipment($id)
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_order_shipments'))
            ->where($db->quoteName('id') . ' = ' . intval($id));
        $db->setQuery($query);
        return $db->loadObject();
    }

    // ORDER ITEM CONFIGURATION (re-configure a line's item-fields, admin popup)

    /**
     * Load an item hydrated with its item-fields data (fields / options /
     * combinations), the same shape the storefront configures against, so the
     * admin re-configure renders and resolves through identical inputs.
     *
     * @param int $itemId The #__alfa_items row id.
     *
     * @return object|null The hydrated item, or null when not found.
     * @since  2.0.0
     */
    protected function loadConfiguredItem(int $itemId): ?object
    {
        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $itemId),
        );
        $item = $db->loadObject();

        if (!$item) {
            return null;
        }

        $data = ItemFieldsHelper::getDataForItem($itemId);
        $item->fields = $data->fields;
        $item->options = $data->options;
        $item->combinations = $data->combinations;
        $item->informational = $data->informational;

        return $item;
    }

    /**
     * Prepare an order line for the admin re-configure popup: the item with the
     * SAME interactive field surfaces the customer configured on (each field's
     * plugin renders its own input), seeded from the line's frozen snapshot:
     * variant/option selectors pre-selected via the resolved variant, payload
     * plugins via the render event's current value.
     *
     * WHAT WAS SOLD IS A READ-ONLY FACT.
     * A line whose combination the catalogue no longer offers (unpublished
     * or deleted), or whose snapshot no longer resolves to it, cannot be drawn
     * as sold: seeding selectors would draw something else. Such a line is
     * shown read-only (soldReadOnly), with no surfaces, so the popup posts no
     * configuration and a quantity edit rescales the line's own money.
     *
     * Otherwise the seed is the line's frozen snapshot, reconstructed into the
     * same shape the product page's request parser produces, or, for a variant
     * line that froze no snapshot, its stored combination (never the item's
     * default). The seed is built FROM the configured item (variant fields
     * decide the split), so it is handed in as a callback rather than
     * precomputed. It is the SAME selection the save compares a posted one
     * against, so a popup opened and saved unchanged is no reconfigure.
     *
     * A refused save's redisplay seeds the configuration that save posted
     * instead, so the operator's choices come back as they were made; what
     * was sold, and whether it can still be drawn, is decided as above.
     *
     * @param int $orderItemId The #__alfa_order_items row id.
     * @param array|null $keptConfiguration The configuration a refused save posted
     *                                      ({@see self::postedSelection()}), or null for the frozen one.
     *
     * @return object|null {orderItem, item, soldReadOnly}, or null when the line/item is gone.
     * @since  2.0.0
     */
    public function getOrderItemConfig(int $orderItemId, ?array $keptConfiguration = null): ?object
    {
        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_order_items'))
                ->where($db->quoteName('id') . ' = ' . $orderItemId),
        );
        $orderItem = $db->loadObject();

        if (!$orderItem) {
            return null;
        }

        $configured = $this->loadConfiguredItem(itemId: (int) $orderItem->id_item);

        if (!$configured) {
            return null;
        }

        [$offered, $sold] = $this->soldConfigurationOf(row: $orderItem, item: $configured);
        $config = (object) ['orderItem' => $orderItem];
        $config->soldReadOnly = !$offered || !$sold['resolves'];
        $config->item = $config->soldReadOnly ? self::drawnAsSold(item: $configured) : $this->getSeededItemConfig(
            itemId:  (int) $orderItem->id_item,
            seedFor: fn (object $configured): array => $keptConfiguration !== null
                ? self::postedSelection(configuration: $keptConfiguration)
                : $this->frozenSelectionOf(
                    orderItemId:   $orderItemId,
                    item:          $configured,
                    combinationId: (int) ($orderItem->id_combination ?? 0),
                ),
        );

        return $config->item ? $config : null;
    }

    /**
     * A configured item drawn as sold: from the snapshot and the line's frozen name, never seeded, with no
     * surface, so the popup posts nothing and nothing is re-chosen.
     *
     * @param object $item The configured item.
     *
     * @return object The same item, without surfaces.
     *
     * @since  2.0.0
     */
    private static function drawnAsSold(object $item): object
    {
        $item->surfaces = new SurfaceMap();

        return $item;
    }

    /**
     * Whether a line's sold combination is still offered, and whether its frozen configuration still resolves to
     * it.
     *
     * @param object $row The stored order line.
     * @param object $item The configured item.
     *
     * @return array{0: bool, 1: array{resolves: bool, variant: ?VariantSelection}} [offered, the resolution].
     *
     * @since  2.0.0
     */
    private function soldConfigurationOf(object $row, object $item): array
    {
        $stored = (int) ($row->id_combination ?? 0);
        $soldFrozen = $this->frozenSelectionOf(orderItemId: (int) $row->id, item: $item, combinationId: $stored);
        $offered = $stored <= 0 || \in_array($stored, array_map(static fn (object $combination): int => (int) $combination->id, (array) ($item->combinations ?? [])), true);

        return [$offered, $this->resolveSoldConfiguration(row: $row, item: $item, frozen: $soldFrozen, context: OrderHelper::buildOrderPriceContext(orderId: (int) $row->id_order))];
    }

    /**
     * Prepare a catalog item for CONFIGURE-FIRST adding: the same interactive
     * field surfaces as an existing line's re-edit, seeded with the item's
     * defaults (no frozen snapshot yet: the line does not exist until save),
     * or, on a refused save's redisplay, with the configuration that save posted.
     *
     * @param int $itemId The #__alfa_items row id.
     * @param array|null $keptConfiguration The configuration a refused save posted
     *                                      ({@see self::postedSelection()}), or null for the defaults.
     *
     * @return object|null The hydrated item with surfaces, or null.
     * @since  2.0.0
     */
    public function getNewItemConfig(int $itemId, ?array $keptConfiguration = null): ?object
    {
        // Nothing stored yet: the empty seed preselects the DEFAULT combination;
        // a refused save's configuration reopens as it was posted.
        return $this->getSeededItemConfig(
            itemId: $itemId,
            seedFor: $keptConfiguration !== null
                ? static fn (object $item): array => self::postedSelection(configuration: $keptConfiguration)
                : null,
        );
    }

    /**
     * THE ONE configuration-seeding path: a catalog item hydrated with its
     * interactive field surfaces, pre-selected from a stored selection.
     *
     * Every popup that configures a line goes through here: the order line's
     * re-edit (seeded from its frozen snapshot), the order's configure-first add
     * and the cart builder's line popup (seeded from the live cart line), so
     * one item renders one way, whatever screen asked for it. The seed is built
     * from the CONFIGURED item, because splitting variant fields from plain
     * option values needs the item's combinations; that is why the caller hands
     * in a builder rather than a finished array.
     *
     * No price context is applied here: this prepares configuration, and each
     * caller prices the result in ITS own context (the order's currency, or the
     * cart customer's price context).
     *
     * @param int $itemId The #__alfa_items row id.
     * @param callable|null $seedFor fn(object $item): array - the stored
     *                               selection in lineSelection() shape, or null
     *                               for a fresh configure.
     *
     * @return object|null The hydrated item with surfaces, or null.
     * @since  2.0.0
     */
    public function getSeededItemConfig(int $itemId, ?callable $seedFor = null): ?object
    {
        $item = $this->loadConfiguredItem(itemId: $itemId);

        if (!$item) {
            return null;
        }

        $seed = $seedFor !== null ? $seedFor($item) : [];
        $selection = $seed['selection'] ?? [];
        $optionValueIds = array_values($seed['optionValueIds'] ?? []);
        $payloads = $seed['payloads'] ?? [];

        // Resolve the variant so enumerable selectors render pre-selected (the
        // same state the storefront derives from the request). An empty seed
        // resolves to the item's default combination.
        VariantHelper::resolve($item, $selection, $optionValueIds, $payloads);
        $item->selectedOptionValueIds = $optionValueIds;

        // The display name is translatable: resolve it for the popup header.
        $named = MultilingualHelper::getRecordsByIds(
            $this->getDatabase(),
            [$itemId],
            '#__alfa_items',
            'id',
            [],
            '#__alfa_items',
            'id_item',
            ['name'],
        );
        $item->name = $named[$itemId]['name'] ?? ('#' . $itemId);

        $this->dispatchItemConfigSurfaces(item: $item, seed: ['payloads' => $payloads]);

        return $item;
    }

    /**
     * Fire each field plugin's item-view render and harvest the buy-form
     * surfaces onto the item, handing every plugin its stored value (null on
     * a fresh configure) so payload widgets re-open on their composition.
     *
     * @param object $item The hydrated item (fields + variant resolved).
     * @param array $seed lineSelection()-shaped seed (payloads consumed here).
     *
     * @since  2.0.0
     */
    protected function dispatchItemConfigSurfaces(object $item, array $seed): void
    {
        // Collected here and handed to the item as a read-only map after each field, as the storefront does.
        $slots = [];
        $item->surfaces = new SurfaceMap();

        // Conditional visibility: the SAME showon rules + initial-state painting
        // as the storefront, so a field hidden for the customer's selection is
        // hidden for the admin too (the JS engine drives the live toggles).
        $showonBag = StateBagBuilder::fromItem($item);

        // Each field's own plugin, through the plugin helper (targeted).
        $plugins = AlfaPluginHelper::get();

        foreach ($item->fields as $field) {
            try {
                $plugin = $plugins->bootSingle(PluginId::from('alfa-item-fields', (string) $field->type));
            } catch (Throwable $e) {
                continue;
            }

            if (!$plugins->declares($plugin, 'onItemView')) {
                continue;
            }

            $event = new ItemViewEvent('onItemView', [
                'subject' => $item,
                'method' => $field,
                'currentValue' => $seed['payloads'][(int) $field->id] ?? null,
                'selections' => [
                    'sel' => (array) ($seed['selection'] ?? []),
                    'opt' => array_map('intval', (array) ($seed['optionValueIds'] ?? [])),
                ],
            ]);

            // Isolated: a plugin whose handler throws loses this field's part, logged once, and the
            // order's item window renders without it.
            if (!$plugins->dispatchToIsolated($plugin, $event, 'the field #' . (int) $field->id . ' in the order\'s item window')) {
                continue;
            }

            Surfaces::appendTo(
                $slots,
                $event,
                'alfa-item-fields',
                (string) $field->type,
                Surfaces::showonAttr($field) . InitialState::hiddenAttr($field, $showonBag),
                field: $field,
            );
            $item->surfaces = new SurfaceMap($slots);
        }

        // Handed once more after the last field: a plugin that changed the item's surfaces and then failed has
        // its field skipped above, and its change must not outlive it.
        $item->surfaces = new SurfaceMap($slots);
    }

    /**
     * What the posted configuration costs the cart's customer, at the posted
     * quantity, with the edited line's stored custom price: the quote the cart
     * will charge.
     *
     * The admin cart builder's popup asks in the CART CUSTOMER's context. It is
     * the cart line's own pricing call (CartHydrator), so the quote carries every
     * catalogue discount and follows the quantity box. The order-line popup does
     * not ask here: its figures are the save's own dry-run
     * ({@see self::planOrderItemLine()}). The selection is read the storefront's
     * own way, through VariantHelper::requestSelection().
     *
     * @param int $itemId The #__alfa_items row id.
     * @param PriceContext $context The pricing context to answer in.
     * @param int $quantity The quantity to price.
     * @param ExplicitPriceInstruction|null $price The edited line's stored custom price; null for none.
     *
     * @return PriceResult|null The priced line, or null when there is no such item.
     *
     * @throws RuntimeException When the quantity is below 1.
     *
     * @since  2.0.0
     */
    public function priceConfigIn(int $itemId, PriceContext $context, int $quantity, ?ExplicitPriceInstruction $price): ?PriceResult
    {
        // A quote is for a quantity the cart can hold: 0, a negative number or an
        // empty box is refused, never quoted as 1.
        if ($quantity < 1) {
            throw new RuntimeException(Text::_('COM_ALFA_ORDER_ITEM_ERROR_QUANTITY_INVALID'));
        }

        $item = $this->loadConfiguredItem(itemId: $itemId);

        if (!$item) {
            return null;
        }

        $request = VariantHelper::requestSelection();

        // The result as stated: one with no price applying is the caller's to show as such.
        return VariantHelper::resolveAndPrice(
            item: $item,
            selection: $request['selection'],
            context: $context,
            calculator: new PriceCalculator(),
            quantity: $quantity,
            optionValueIds: array_values($request['optionValueIds']),
            payloads: $request['payloads'],
            price: $price,
        );
    }

    // ORDER ITEMS (single-item CRUD, for admin popup)

    /**
     * Get a single order item by PK
     * Mirrors getPaymentData() / getShipmentData() pattern
     *
     * @param int|null $pk Order item row PK
     * @return object|null
     * @since  1.0.0
     */
    public function getOrderItemData($pk = null)
    {
        if ($pk == null) {
            return null;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select('a.*')
            ->from($db->quoteName('#__alfa_order_items', 'a'))
            ->where($db->quoteName('a.id') . ' = ' . intval($pk));

        $db->setQuery($query);
        $item = $db->loadObject();

        if ($item) {
            // Frozen {lang: text} name -> the admin language (legacy plain passes through).
            $item->name = MultilingualHelper::resolveLangMap($item->name);

            // A line's money is its order's: the order's own currency.
            $currency = OrderCurrency::of(orderId: (int) $item->id_order);

            // The stored unit decimals, for the popup's unit rows: a custom rate
            // finer than the currency shows its own precision.
            $item->unit_price_tax_incl_stored = (string) $item->unit_price_tax_incl;
            $item->unit_price_tax_excl_stored = (string) $item->unit_price_tax_excl;

            // Convert prices to Money
            $item->unit_price_tax_incl = $this->toMoney($item->unit_price_tax_incl, $currency);
            $item->unit_price_tax_excl = $this->toMoney($item->unit_price_tax_excl, $currency);
            $item->total_price_tax_incl = $this->toMoney($item->total_price_tax_incl, $currency);
            $item->total_price_tax_excl = $this->toMoney($item->total_price_tax_excl, $currency);
            $item->original_product_price = $this->toMoney($item->original_product_price, $currency);
            $item->currency = $currency;

            // No per-unit `price` alias: it was the stored unit as Money at the
            // currency's scale (a finer unit read 0.00), and nothing reads it.
            $item->total = $item->total_price_tax_incl;
        }

        return $item;
    }

    /**
     * Get order item form (for popup edit)
     * Mirrors getPaymentForm() / getShipmentForm() pattern exactly
     *
     * Loads order_items.xml, binds existing item data for editing.
     *
     * @param array|object $data Existing item data to bind (or empty for new)
     * @param bool $loadData Whether to load data
     * @return \Joomla\CMS\Form\Form|false
     * @since  1.0.0
     */
    public function getOrderItemForm($data = [], $loadData = true)
    {
        $form = $this->loadForm('com_alfa.order', 'order_items', [
            'control' => 'jform',
            'load_data' => false,
        ]);

        if (empty($form)) {
            return false;
        }

        $app = Factory::getApplication();
        $idFromInput = RequestScalar::int($app->getInput(), 'id');
        $orderIdFromInput = RequestScalar::int($app->getInput(), 'id_order');

        $id = (int) $this->getState('order_items.id', $idFromInput);
        $orderId = (int) $this->getState('order.id', $orderIdFromInput);

        if ($id > 0 && empty($data)) {
            $data = $this->getOrderItemData($id);
        }

        // Convert object -> array with Money->float for form binding
        if (is_object($data)) {
            $data = $this->objectToFormData($data);
        }

        // No discount prefill. The popup's manual discount is an INSTRUCTION
        // input that opens empty; the line's stored whole-line saving is
        // shown as a fact beside it and is never bound back as a percent to
        // re-apply, nor inferred as "manual" from its money.

        if (is_array($data)) {
            if (!isset($data['id'])) {
                $data['id'] = $id;
            }
            if (!isset($data['id_order'])) {
                $data['id_order'] = $orderId;
            }
        }

        $form->bind($data);

        // Always hide id_item dropdown; product selection is handled by:
        //   New items:      AJAX search populates the hidden field
        //   Existing items: Pre-filled, shown in header, cannot be changed
        $form->setFieldAttribute('id_item', 'type', 'hidden');

        return $form;
    }

    /**
     * Resolve the identity snapshot (sku/gtin/mpn/weight) of an order line:
     * the combination's own value wins, empty (NULL for weight) inherits the
     * item: the same rule VariantHelper::overlay() applies on the storefront
     * when the line is first frozen.
     *
     * Single source for both writers (the line save and the configuration
     * re-freeze); they used to carry the rule separately, which is how the
     * line save drifted to item-level values and reverted variant identity.
     *
     * @param int $combinationId Combination id; 0 when the line is not a variant.
     * @param object|null $item Catalog item row used as the fallback source.
     *
     * @return object Object carrying sku, gtin, mpn and weight.
     *
     * @since  2.0.0
     */
    private function resolveLineIdentity(int $combinationId, ?object $item): object
    {
        $combo = null;

        if ($combinationId > 0) {
            $db = $this->getDatabase();

            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['sku', 'gtin', 'mpn', 'weight']))
                    ->from($db->quoteName('#__alfa_item_combinations'))
                    ->where($db->quoteName('id') . ' = ' . (int) $combinationId),
            );

            $combo = $db->loadObject();
        }

        // Each code falls back to the item's when the variant leaves it blank:
        // the same inherit rule VariantHelper::SCALARS applies on the storefront,
        // so the line, the product page and any feed agree. Frozen here so a later
        // catalogue edit never rewrites a placed order's identity.
        return (object) [
            'sku' => ($combo->sku ?? '') !== '' ? $combo->sku : (string) ($item->sku ?? ''),
            'gtin' => ($combo->gtin ?? '') !== '' ? $combo->gtin : (string) ($item->gtin ?? ''),
            'mpn' => ($combo->mpn ?? '') !== '' ? $combo->mpn : (string) ($item->mpn ?? ''),
            'weight' => ($combo->weight ?? null) !== null ? (float) $combo->weight : (float) ($item->weight ?? 0),
        ];
    }

    /**
     * A line quantity as the one rule reads it: a whole number from 1 up to
     * what the quantity column holds.
     *
     * The same test at both doors and in the writer. An int, or a
     * string of digits, is a quantity. Zero, a negative, a fraction ("2.9" or
     * 2.9), a boolean, an empty string and text are not, and are refused
     * rather than coerced: (int) "abc" is 0, max(1, 0) is 1, and a line the
     * operator never asked to shrink was rescaled to one unit.
     *
     * @param mixed $value The posted or sent quantity.
     *
     * @return int|null The quantity, or null when the value is not one.
     *
     * @since  2.0.0
     */
    public static function positiveQuantity(mixed $value): ?int
    {
        if (\is_string($value) && preg_match('/^\d{1,10}$/', $value) === 1) {
            $value = (int) $value;
        }

        // 4294967295 is the ceiling of the unsigned INT column the line stores.
        return \is_int($value) && $value >= 1 && $value <= 4294967295 ? $value : null;
    }

    /**
     * A manual discount percentage as the one rule reads it: a number from 0
     * to 100 in whole hundredths, the precision of the column that stores it.
     *
     * The same test at both doors and in the writer. The manual discount is
     * the line's stored setting, so what is accepted is
     * exactly what is stored: 10.005 is refused, never rounded to a 10.01
     * nobody typed. A string must be a plain decimal ("10", "12.5"); "1e1",
     * " 10", text, a boolean and anything outside 0-100 are not percentages.
     *
     * @param mixed $value The posted or sent percentage.
     *
     * @return float|null The percentage, or null when the value is not one.
     *
     * @since  2.0.0
     */
    public static function manualDiscountPercent(mixed $value): ?float
    {
        if (\is_string($value)) {
            if (preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $value) !== 1) {
                return null;
            }

            $value = (float) $value;
        } elseif (\is_int($value)) {
            $value = (float) $value;
        }

        if (!\is_float($value) || !is_finite($value) || $value < 0.0 || $value > 100.0) {
            return null;
        }

        return abs(round($value * 100) - $value * 100) < 1e-6 ? round($value, 2) : null;
    }

    /**
     * The configuration refusals whose storefront sentence speaks to a shopper, and the key that says the
     * same to staff editing an order line. Each takes the storefront key's parameters.
     *
     * @var array<string, string>
     * @since  2.0.0
     */
    private const OPERATOR_CONFIGURATION_WORDING = [
        'COM_ALFA_CART_FIELD_REQUIRED' => 'COM_ALFA_ORDER_ITEM_ERROR_FIELD_REQUIRED',
        'COM_ALFA_CART_CHOOSE_OPTIONS' => 'COM_ALFA_ORDER_ITEM_ERROR_CHOOSE_OPTIONS',
        'COM_ALFA_CART_FIELD_TAKES_NO_COMPOSITION' => 'COM_ALFA_ORDER_ITEM_ERROR_FIELD_TAKES_NO_COMPOSITION',
    ];

    /**
     * What an order-line edit WILL write: for the save and for its dry-run.
     *
     * THE ONE ANSWER, and that is the point of it. The popup's preview
     * calls this and the save calls this, with the same inputs, so a figure the
     * operator was shown is a figure the save commits: the preview is no
     * longer arithmetic of its own. Nothing here writes, and nothing here
     * materialises a payload upload; it reads and it decides.
     *
     * THE PRICE COMMAND DECIDES WHERE THE MONEY COMES FROM:
     *
     *   Leave  an existing line keeps its commercial terms: its authoritative
     *          whole-line money is rescaled to the new quantity
     *          ({@see OrderLineMoney::rescaledForQuantity()}) and NOTHING is
     *          asked of the catalogue, the customer's prices, the promotions or
     *          the taxes. Name, codes, combination, tax, custom price and the
     *          frozen configuration stay the line's own. A line with no
     *          whole-line authority, no quantity, or a changed configuration
     *          is REFUSED, never guessed.
     *   Clear  the explicit reprice: today's canonical price for the line's own
     *          (or newly chosen) configuration, at the POSTED quantity.
     *   Set    the operator's unit price through ExplicitPriceInstruction.
     *
     * A new line has no terms to keep, so Leave and Clear both price it through
     * today's pipeline; Set stays available.
     *
     * A POSTED SELECTION IS NOT A RECONFIGURE. The popup always posts the
     * selection it was seeded with; only one that differs from the line's
     * frozen selection is a configuration change, and a change needs Set or
     * Clear: a price agreed for one configuration is not silently kept for
     * another.
     *
     * THE MANUAL DISCOUNT IS THE LINE'S SETTING: omitted
     * keeps the stored one, a value sets it, 0 clears it, and the same value
     * sent twice changes nothing. It is stored as the operator stated it
     * (manual_discount_percent), beside the per-line tick that says whether
     * it applies to a custom price (manual_discount_scope), and it is
     * always taken off the line's PRE-MANUAL amounts, never off a line it
     * already cut. Under Leave those are the line's own terms
     * ({@see OrderLineMoney::withPreManualTotals()}); under Set or Clear they
     * are the explicit reprice's result.
     *
     * A FIELD THE PRODUCT'S VISIBILITY RULES HIDE for the configuration posted is
     * no part of it ({@see ItemConfigurationHelper::hiddenFields()}): what is posted
     * for it is dropped before the line is priced or frozen, and it is not required.
     *
     * @param array $data id (0 = new), id_order, id_item, quantity; a new
     *                    line may carry id_combination (REST addLine).
     *                    Every other key is ignored: a stored or posted
     *                    money column is never read as an instruction.
     * @param CustomPriceCommand|null $price Leave (null), Set or Clear.
     * @param float|null $manualDiscountPercent The manual discount the request states, 0-100;
     *                                          null = not stated, the stored one stands.
     * @param array|null $configuration The posted configuration in requestSelection()
     *                                  shape plus fullPayloads/files, or null when
     *                                  nothing was posted; on a line's change a
     *                                  part it leaves out (selection,
     *                                  optionValueIds, payloads) is the line's own.
     * @param ManualDiscountScope|null $manualDiscountScope The per-line tick the request states; null = not
     *                                                      stated, the stored one stands.
     *
     * @return array{columns: array<string, mixed>, lineId: int, orderId: int, itemId: int, quantity: int,
     *               oldRow: ?object, currency: Currency, command: string, reconfigured: bool,
     *               combinationChanged: bool, snapshot: ?array, name: string}
     *
     * @throws RefusedException When the edit is refused (409); the sentence is for the operator.
     *
     * @since  2.0.0
     */
    public function planOrderItemLine(
        array $data,
        ?CustomPriceCommand $price = null,
        ?float $manualDiscountPercent = null,
        ?array $configuration = null,
        ?ManualDiscountScope $manualDiscountScope = null,
    ): array {
        $price ??= CustomPriceCommand::leave();

        $lineId = (int) ($data['id'] ?? 0);
        $orderId = (int) ($data['id_order'] ?? 0);
        $itemId = (int) ($data['id_item'] ?? 0);

        if ($orderId <= 0 || $itemId <= 0) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ERROR_INVALID_ORDER_OR_PRODUCT'));
        }

        // A QUANTITY IS REFUSED, NEVER COERCED: max(1, (int) "abc")
        // was 1, and the line was silently rescaled to a single unit.
        $quantity = self::positiveQuantity($data['quantity'] ?? null);

        if ($quantity === null) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_QUANTITY_INVALID'));
        }

        if ($manualDiscountPercent !== null && self::manualDiscountPercent($manualDiscountPercent) === null) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_MANUAL_DISCOUNT_FORMAT'));
        }

        $oldRow = null;

        if ($lineId > 0) {
            $oldRow = $this->loadExistingItemRow($lineId);

            // A posted id that names no line, or another order's line, is
            // refused: it used to be inserted as a new line, or edited across
            // orders.
            if ($oldRow === null) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ERROR_ORDER_ITEM_NOT_FOUND'));
            }

            if ((int) $oldRow->id_order !== $orderId) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ERROR_ORDER_ITEM_NOT_IN_ORDER'));
            }

            // The line carries a frozen snapshot of what was sold. To sell
            // something else, delete it and add the new product: stock, refunds
            // and documents stay attached to the right line.
            if ((int) $oldRow->id_item !== $itemId) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_PRODUCT_CHANGE'));
            }
        }

        // A Set amount is a unit rate: it may be finer than the currency's
        // scale, and the decoder has already refused anything beyond Alfa's
        // unit-rate precision.
        $currency = OrderItemLines::orderCurrency($orderId);

        // The line's manual-discount intent after this request, resolved once:
        // whether it ends with a custom price decides what the tick may say.
        $intent = $this->manualIntentOf(
            row: $oldRow,
            percent: $manualDiscountPercent,
            scope: $manualDiscountScope,
            hasCustomPrice: $price->action === CustomPriceAction::Set
                || ($price->action === CustomPriceAction::Leave && $oldRow !== null && $oldRow->custom_unit_price_tax_incl !== null),
        );

        $plan = [
            'columns' => [],
            'lineId' => $lineId,
            'orderId' => $orderId,
            'itemId' => $itemId,
            'quantity' => $quantity,
            'oldRow' => $oldRow,
            'currency' => $currency,
            'command' => strtolower($price->action->name),
            'reconfigured' => false,
            'combinationChanged' => false,
            'snapshot' => null,
            'name' => $oldRow !== null ? MultilingualHelper::resolveLangMap($oldRow->name ?? '') : '',
        ];

        // The configuration the popup posted, in the shape the freeze path
        // reads ({@see self::postedSelection()}).
        $posted = null;
        $fullPayloads = [];

        if ($configuration !== null) {
            $posted = self::postedSelection(configuration: $configuration);
            $fullPayloads = (array) ($configuration['fullPayloads'] ?? []);
        }

        // The catalogue ITEM (fields and combinations, never a price) is read
        // only when a configuration must be compared or a price resolved.
        $item = null;

        if ($posted !== null || $oldRow === null || $price->mutates()) {
            $item = $this->loadConfiguredItem(itemId: $itemId);

            if (!$item) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::sprintf('COM_ALFA_ERROR_PRODUCT_NOT_FOUND', $itemId));
            }
        }

        $frozen = null;

        if ($oldRow !== null && $posted !== null) {
            $frozen = $this->frozenSelectionOf(
                orderItemId: $lineId,
                item: $item,
                combinationId: (int) ($oldRow->id_combination ?? 0),
            );

            // A part the request leaves out is the line's own: the popup posts all three, a REST change of a line
            // only the parts it changes.
            foreach (['selection', 'optionValueIds', 'payloads'] as $part) {
                if (!\array_key_exists($part, $configuration)) {
                    $posted[$part] = $frozen[$part];
                }
            }

            // A COMPOSITION THE OPERATOR DID NOT TOUCH IS NOT A CHANGE.
            // A payload widget re-serialises its stored composition when it
            // initialises (new keys, re-keyed legacy maps, its live camera),
            // so the bytes it posts differ from the frozen ones although
            // nobody configured anything. The popup posts, per payload field,
            // the value the widget showed before the operator's first
            // interaction; a posted composition equal to that baseline is the
            // FROZEN one, and is neither compared nor written.
            foreach ((array) ($configuration['payloadBaselines'] ?? []) as $fieldId => $baseline) {
                $fieldId = (int) $fieldId;

                if (!isset($posted['payloads'][$fieldId])
                    || self::canonicalPayload($posted['payloads'][$fieldId]) !== self::canonicalPayload($baseline)) {
                    continue;
                }

                if (isset($frozen['payloads'][$fieldId])) {
                    $posted['payloads'][$fieldId] = $frozen['payloads'][$fieldId];
                } else {
                    unset($posted['payloads'][$fieldId]);
                }

                unset($fullPayloads[$fieldId]);
            }

            $plan['reconfigured'] = $this->configurationDiffers(
                item: $item,
                frozen: $frozen,
                posted: $posted,
                files: (array) ($configuration['files'] ?? []),
                filesChosen: (array) ($configuration['filesChosen'] ?? []),
            );
        }

        // LEAVE UNCHANGED: the line's own terms, at the new quantity
        if ($oldRow !== null && $price->action === CustomPriceAction::Leave) {
            // A line the popup cannot draw as sold is shown read-only and posts
            // no configuration, so a
            // posted configuration that differs is a real change.
            if ($plan['reconfigured']) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_RECONFIGURE_NEEDS_PRICE'));
            }

            if ((int) $oldRow->quantity <= 0) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_ZERO_QUANTITY'));
            }

            // NOTHING SAID, NOTHING CHANGED: opening and saving a line writes
            // nothing at all ("Opening and saving an order line must
            // never change its pricing simply because the form was submitted").
            // The manual discount the popup opened on, posted back, is nothing
            // said: it is the stored setting.
            if ($quantity === (int) $oldRow->quantity && !$intent['changed']) {
                return $plan;
            }

            try {
                $money = OrderLineMoney::rescaledForQuantity(row: $oldRow, newQuantity: $quantity, currency: $currency);
            } catch (DomainException) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_NO_PRICE_AUTHORITY'));
            }

            // THE MONEY MOVES ONLY WHEN THE PART OF THE MANUAL DISCOUNT THAT
            // REDUCES THE LINE MOVES. Otherwise the rescale already carries the
            // stored cut. When it moves, the new one is taken off the line's
            // own pre-manual amounts, so 20 replaces 10 and 0 returns the line
            // to them: never a cut on a cut, never today's catalogue.
            if ($intent['effective'] !== $intent['effectiveBefore']) {
                $money = $this->withManualDiscount(
                    preManual: $money->withPreManualTotals(currency: $currency, quantity: $quantity, taxRate: (float) $oldRow->tax_rate),
                    hundredths: $intent['effective'],
                    currency: $currency,
                    quantity: $quantity,
                );
            }

            // No custom-price mutation under Leave: the column is not written.
            $columns = $money->toColumns();
            unset($columns['custom_unit_price_tax_incl']);

            $plan['columns'] = ['quantity' => $quantity] + $columns + $intent['columns'];

            return $plan;
        }

        // SET, CLEAR, OR A NEW LINE: today's pipeline
        $context = OrderHelper::buildOrderPriceContext($orderId);
        $variant = null;
        $combinationId = null;

        if ($posted !== null && ($oldRow === null || $plan['reconfigured'])) {
            // A field the product's visibility rules hide for this configuration is no part of it: its value, its
            // composition and its uploads are dropped before the line is priced or frozen, as the cart drops them.
            $hidden = ItemConfigurationHelper::hiddenFields(item: $item, request: $posted);
            $posted = ItemConfigurationHelper::withoutFields(request: $posted, fieldIds: $hidden);
            $fullPayloads = array_diff_key($fullPayloads, $hidden);
            $files = array_diff_key((array) ($configuration['files'] ?? []), $hidden);

            // The configuration the operator chose now.
            $variant = VariantHelper::resolve(
                $item,
                $posted['selection'],
                array_values($posted['optionValueIds']),
                $posted['payloads'],
                $context,
            );
            $combinationId = ($variant !== null && $variant->combinationId > 0) ? $variant->combinationId : null;

            if (!empty($item->combinations) && $combinationId === null) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_CHOOSE_OPTIONS'));
            }

            $error = ItemConfigurationHelper::validate(
                item: $item,
                combinationId: $combinationId,
                request: $posted,
                quantity: (float) $quantity,
            );

            if ($error !== null) {
                throw RefusedException::conflict(code: 'refused', sentence: ItemConfigurationHelper::refusalText(refusal: $error, wording: self::OPERATOR_CONFIGURATION_WORDING));
            }

            $breakdown = null;

            try {
                if ($variant !== null) {
                    $breakdown = (new PriceCalculator())->breakdownVariant($itemId, $quantity, $variant, $context);
                }
            } catch (Throwable $e) {
                // The configuration still freezes; only its analytical amounts are missing.
                Log::add('Order line configuration pricing failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.orders');
            }

            $plan['snapshot'] = [
                'item' => $item,
                'request' => $posted,
                // Without the untouched compositions: those are the frozen ones.
                'fullPayloads' => $fullPayloads,
                'files' => $files,
                'breakdown' => $breakdown,
            ];
        } elseif ($oldRow !== null) {
            // The line's own configuration, exactly as it was frozen.
            $sold = $this->resolveSoldConfiguration(row: $oldRow, item: $item, frozen: $frozen ?? $this->frozenSelectionOf(orderItemId: $lineId, item: $item, combinationId: (int) ($oldRow->id_combination ?? 0)), context: $context);

            // WHAT WAS SOLD IS A READ-ONLY FACT:
            // a Set on a sale the catalogue can no longer resolve prices it on its own stored terms.
            if (!$sold['resolves'] && $price->action === CustomPriceAction::Set) {
                return $this->planOnStoredTerms(plan: $plan, row: $oldRow, price: $price, intent: $intent, quantity: $quantity, currency: $currency);
            }

            if (!$sold['resolves']) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_CONFIGURATION_UNRESOLVED'));
            }

            $variant = $sold['variant'];
            $combinationId = ($variant !== null && $variant->combinationId > 0) ? $variant->combinationId : null;
        } else {
            // A new line with no posted configuration (REST addLine): the
            // combination it names, which must be one of the product's own.
            $combinationId = (int) ($data['id_combination'] ?? 0) ?: null;

            if ($combinationId !== null) {
                $ownIds = array_map(static fn (object $combo): int => (int) $combo->id, (array) ($item->combinations ?? []));

                if (!\in_array($combinationId, $ownIds, true)) {
                    throw RefusedException::conflict(code: 'refused', sentence: Text::sprintf('COM_ALFA_ORDER_ITEM_ERROR_COMBINATION_NOT_OF_ITEM', $combinationId));
                }

                $variant = new VariantSelection(combinationId: $combinationId);
            } elseif (!empty($item->combinations)) {
                throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_CHOOSE_OPTIONS'));
            }

            // A NEW LINE IS CHECKED AS ADD-TO-CART CHECKS IT:
            // a required option left out is refused, never priced as the bare product.
            $missing = ItemConfigurationHelper::validate(
                item: $item,
                combinationId: $combinationId,
                request: $combinationId !== null
                    ? $this->selectionOfCombination(item: $item, combinationId: $combinationId)
                    : ['selection' => [], 'optionValueIds' => [], 'payloads' => []],
                quantity: (float) $quantity,
            );

            if ($missing !== null) {
                throw RefusedException::conflict(code: 'refused', sentence: ItemConfigurationHelper::refusalText(refusal: $missing, wording: self::OPERATOR_CONFIGURATION_WORDING));
            }
        }

        $result = (new PriceCalculator())->calculate(
            $itemId,
            $quantity,
            $context,
            $variant,
            $price->action === CustomPriceAction::Set ? ExplicitPriceInstruction::perUnitTaxIncl((float) $price->amount) : null,
        );

        if (!$result instanceof PriceResult) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_PRICE_UNAVAILABLE'));
        }

        // A product with no price applying for this order is added only with a custom price, never at zero by
        // accident: the order popup and the REST API's order lines send the custom price with the line.
        if (!$result->isPriced()) {
            // Named as the line would be (the catalogue row carries no name; the names are per language).
            $name = trim(MultilingualHelper::resolveLangMap(ItemFieldsSnapshot::freezeItemName($itemId, $combinationId)));

            throw RefusedException::conflict(code: 'refused', sentence: Text::sprintf('COM_ALFA_ORDER_LINE_NOT_PRICED', $name !== '' ? $name : '#' . $itemId));
        }

        // The explicit reprice IS the line's pre-manual amount; the manual
        // discount that reduces it comes off that, once.
        $money = $this->withManualDiscount(
            preManual: OrderLineMoney::fromPriceResult($result),
            hundredths: $intent['effective'],
            currency: $currency,
            quantity: $quantity,
        );

        $applied = $result->getTaxes()->getApplied();
        $columns = ['quantity' => $quantity] + $money->toColumns() + $intent['columns'] + [
            'tax_rate' => (float) $result->getTaxes()->getEffectiveRate(),
            // The applied tax's name, whole (the order line's column is text).
            'tax_name' => (string) ($applied !== [] ? $applied[0]->name : ''),
        ];

        // IDENTITY FOLLOWS THE SELLABLE UNIT. A new line freezes it; an
        // existing one changes it only when its combination changed. A reprice
        // alone renames nothing.
        $combinationChanged = $oldRow === null
            || (int) ($combinationId ?? 0) !== (int) ($oldRow->id_combination ?? 0);

        if ($combinationChanged) {
            $identity = $this->resolveLineIdentity((int) ($combinationId ?? 0), $item);
            $name = ItemFieldsSnapshot::freezeItemName($itemId, $combinationId);

            $columns += [
                'id_combination' => $combinationId,
                'name' => json_encode($name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'sku' => $identity->sku,
                'gtin' => $identity->gtin,
                'mpn' => $identity->mpn,
                'weight' => $identity->weight,
            ];

            $plan['name'] = MultilingualHelper::resolveLangMap($columns['name']);
        }

        if ($oldRow === null) {
            $columns = ['id_item' => $itemId, 'id_order' => $orderId] + $columns;
        }

        $plan['columns'] = $columns;
        $plan['combinationChanged'] = $oldRow !== null && $combinationChanged;

        return $plan;
    }

    /**
     * The order-line popup's Preview, for the popup and the REST API alike: a dry run of the save
     * ({@see self::saveOrderItem()}), asked the same question ({@see self::planOrderItemLine()}). Nothing is written.
     *
     * @param array $data As planOrderItemLine() takes it.
     * @param CustomPriceCommand|null $price Leave (null), Set or Clear.
     * @param float|null $manualDiscountPercent The manual discount stated, or null.
     * @param array|null $configuration The configuration chosen, or null.
     * @param ManualDiscountScope|null $manualDiscountScope The per-line tick stated, or null.
     *
     * @return array{columns: array<string, mixed>, display: array<string, string|bool>} The columns the save would
     *                                                                                   write (money and units as their exact texts, a rate or a percentage as its decimal text) and the
     *                                                                                   figures the line would show, formatted ({@see self::describeOrderItemPlan()}).
     *
     * @throws RefusedException When the edit is refused (409); the sentence is for the operator.
     *
     * @since  3.0.0
     */
    public function previewOrderItemLine(
        array $data,
        ?CustomPriceCommand $price = null,
        ?float $manualDiscountPercent = null,
        ?array $configuration = null,
        ?ManualDiscountScope $manualDiscountScope = null,
    ): array {
        $plan = $this->planOrderItemLine(
            data: $data,
            price: $price,
            manualDiscountPercent: $manualDiscountPercent,
            configuration: $configuration,
            manualDiscountScope: $manualDiscountScope,
        );

        return [
            'columns' => array_map(
                static fn ($value) => \is_float($value) ? PublishedDecimal::decimal(value: ExactAmount::ofNumber($value)) : $value,
                $plan['columns'],
            ),
            'display' => $this->describeOrderItemPlan($plan),
        ];
    }

    /**
     * The figures an order-line plan leaves on the line, formatted for the popup.
     *
     * The popup does no arithmetic and no formatting of its own: it shows what
     * this returns, which is the stored line overlaid with the columns the save
     * will write.
     *
     * @param array $plan A {@see self::planOrderItemLine()} result.
     *
     * @return array<string, string|bool>
     *
     * @since  2.0.0
     */
    public function describeOrderItemPlan(array $plan): array
    {
        $after = array_merge((array) ($plan['oldRow'] ?? []), $plan['columns']);
        $currency = $plan['currency'];
        $money = static fn (string $column): string => \array_key_exists($column, $after) && $after[$column] !== null
            ? $currency->format((float) $after[$column])
            : '';
        // The custom rate itself shows its own decimals, never fewer than the
        // currency's: it is the agreed rate as data. Totals keep $money.
        $rate = static fn (string $column): string => \array_key_exists($column, $after) && $after[$column] !== null ? $currency->formatRate(rate: (float) $after[$column]) : '';
        // The line's units by the one unit rule, from what the save leaves on the
        // line (the stored price it keeps, else its quantity and totals), at the
        // order's frozen scale; the agreed rate is a gross rate and is passed
        // beside the gross unit only.
        $unit = static fn (string $column, string $storedColumn, string $totalColumn, ?string $rateColumn = null): string => \array_key_exists($column, $after) && $after[$column] !== null
            ? $currency->formatLineUnit(
                unit: $after[$column],
                stored: $after[$storedColumn] ?? null,
                lineTotal: $after[$totalColumn] ?? 0,
                quantity: $after['quantity'] ?? 0,
                rate: $rateColumn !== null ? ($after[$rateColumn] ?? null) : null,
            )
            : '';
        // A percentage as its column will hold it (two places for the saving and the
        // manual discount, three for the tax rate), printed by the one percentage rule.
        $percent = static fn (string $column, int $places): string => AlfaHelper::percentDisplay(
            value: ExactAmount::ofNumber($after[$column] ?? 0)->roundedAt($places),
        );

        return [
            'changed' => $plan['columns'] !== [],
            'command' => $plan['command'],
            'name' => $plan['name'],
            'quantity' => (string) (int) ($after['quantity'] ?? 0),
            'unit_price_tax_incl' => $unit('unit_price_tax_incl', 'stated_unit_tax_incl', 'total_price_tax_incl', 'custom_unit_price_tax_incl'),
            'unit_price_tax_excl' => $unit('unit_price_tax_excl', 'stated_unit_tax_excl', 'total_price_tax_excl'),
            'total_price_tax_incl' => $money('total_price_tax_incl'),
            'total_price_tax_excl' => $money('total_price_tax_excl'),
            'discount_amount_tax_incl' => $money('discount_amount_tax_incl'),
            'discount_percent' => $percent('discount_percent', 2),
            'tax_rate' => $percent('tax_rate', 3),
            'custom_unit_price_tax_incl' => $rate('custom_unit_price_tax_incl'),
            'manual_discount_percent' => $percent('manual_discount_percent', 2),
            // Said only while there is a custom price for the tick to govern.
            'manual_discount_scope' => ($after['custom_unit_price_tax_incl'] ?? null) === null ? '' : Text::_(
                ($after['manual_discount_scope'] ?? '') === ManualDiscountScope::ApplyToCustomPrice->value
                    ? 'COM_ALFA_ORDER_ITEM_MANUAL_SCOPE_APPLIED'
                    : 'COM_ALFA_ORDER_ITEM_MANUAL_SCOPE_NOT_APPLIED',
            ),
        ];
    }

    /**
     * Take the manual discount that reduces a line off its PRE-MANUAL amounts.
     *
     * A custom-priced line with the tick off is handed 0 here and keeps its
     * negotiated price.
     *
     * @param OrderLineMoney $preManual The line at its pre-manual amounts.
     * @param int $hundredths The manual percentage that reduces it, in hundredths (1000 = 10%).
     * @param Currency $currency The order's currency at its frozen scale.
     * @param int $quantity The planned quantity, which the unit columns are derived at.
     *
     *
     * @since  2.0.0
     */
    private function withManualDiscount(OrderLineMoney $preManual, int $hundredths, Currency $currency, int $quantity): OrderLineMoney
    {
        if ($hundredths === 0) {
            return $preManual;
        }

        return $preManual->withManualDiscountPercent(percent: $hundredths / 100, currency: $currency, quantity: $quantity);
    }

    /**
     * The line's manual-discount intent after a request: what is stored, and
     * how much of it reduces the money.
     *
     * Both halves are the operator's stated instructions, stored on the line
     * and never inferred from its money ("Do not infer this later from
     * saved amounts"): a percentage and scope that are not stated keep the
     * stored ones, and an existing line starts from 0.00 and the default
     * scope, which is what every line the ALTER found carries.
     *
     * THE TICK GOVERNS A CUSTOM PRICE, AND ONLY WHILE THERE IS ONE. A line
     * that ends without one (Clear, or a line never overridden) returns to the
     * default, so a custom price set later starts with the box unticked
     * ("setting a custom price does not automatically enable the
     * scope"); a request that ticks it for such a line is refused.
     *
     * @param object|null $row The stored line, or null for a new one.
     * @param float|null $percent The manual discount the request states; null = not stated.
     * @param ManualDiscountScope|null $scope The tick the request states; null = not stated.
     * @param bool $hasCustomPrice Whether the line carries a custom price after the request.
     *
     * @return array{columns: array{manual_discount_percent: float, manual_discount_scope: string},
     *               changed: bool, effective: int, effectiveBefore: int} The effective parts in hundredths.
     *
     * @throws RefusedException When the stored scope is unknown, or the tick is asked for without a custom price.
     *
     * @since  2.0.0
     */
    private function manualIntentOf(?object $row, ?float $percent, ?ManualDiscountScope $scope, bool $hasCustomPrice): array
    {
        $storedHundredths = $row !== null ? (int) round((float) $row->manual_discount_percent * 100) : 0;
        $storedScope = $row !== null
            ? ManualDiscountScope::tryFrom((string) $row->manual_discount_scope)
            : ManualDiscountScope::ExcludeCustomPrice;

        if ($storedScope === null) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_MANUAL_SCOPE_UNKNOWN'));
        }

        if (!$hasCustomPrice && $scope === ManualDiscountScope::ApplyToCustomPrice) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_('COM_ALFA_ORDER_ITEM_ERROR_MANUAL_SCOPE_WITHOUT_CUSTOM_PRICE'));
        }

        $hundredths = $percent !== null ? (int) round($percent * 100) : $storedHundredths;
        $newScope = $hasCustomPrice ? ($scope ?? $storedScope) : ManualDiscountScope::ExcludeCustomPrice;
        $hadCustomPrice = $row !== null && $row->custom_unit_price_tax_incl !== null;

        return [
            'columns' => [
                'manual_discount_percent' => $hundredths / 100,
                'manual_discount_scope' => $newScope->value,
            ],
            'changed' => $hundredths !== $storedHundredths || $newScope !== $storedScope,
            'effective' => (int) round($newScope->effectivePercent(manualPercent: $hundredths / 100, hasCustomPrice: $hasCustomPrice) * 100),
            'effectiveBefore' => (int) round($storedScope->effectivePercent(manualPercent: $storedHundredths / 100, hasCustomPrice: $hadCustomPrice) * 100),
        ];
    }

    /**
     * Does the posted configuration differ from the one the line froze?
     *
     * Both sides are normalised through the freeze path's own row builder, so
     * a fixed dimension the popup did not draw reads the same on both, and a
     * plugin payload is compared as the JSON value it is rather than as bytes,
     * key order aside, and STRICTLY: a loose comparison would call "1" and
     * "01" the same value. An uploaded file is always a change, and so is the
     * preview's "a file is chosen" marker for it: the dry run carries no
     * bytes, and it must reach the verdict the save reaches.
     *
     * @param object $item The configured item.
     * @param array $frozen The line's selection, {@see self::frozenSelectionOf()}.
     * @param array $posted The posted selection, in the same shape.
     * @param array $files Uploaded configuration files.
     * @param array $filesChosen The preview's per-slot markers of a chosen file, field id => slot => flag.
     *
     *
     * @since  2.0.0
     */
    private function configurationDiffers(object $item, array $frozen, array $posted, array $files, array $filesChosen = []): bool
    {
        foreach ($files as $slots) {
            foreach ((array) $slots as $file) {
                if (\is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    return true;
                }
            }
        }

        foreach ($filesChosen as $slots) {
            foreach ((array) $slots as $chosen) {
                if ($chosen !== null && $chosen !== '' && $chosen !== '0') {
                    return true;
                }
            }
        }

        $normalise = static function (array $request) use ($item): array {
            $rows = ItemConfigurationHelper::buildRows(item: $item, request: $request);
            ksort($rows);

            foreach ($rows as &$row) {
                $row['value_id'] = $row['value_id'] === null ? null : (int) $row['value_id'];
                $row['payload'] = $row['payload'] === null ? null : self::canonicalPayload($row['payload']);
            }

            return $rows;
        };

        return $normalise($frozen) !== $normalise($posted);
    }

    /**
     * A payload as the value it states: decoded JSON with its object keys in
     * one order, or the text itself when it is not JSON.
     *
     * Two payloads state the same composition when their canonical values are
     * identical; the save reads a composition equal to its baseline as
     * untouched, and a refused save's kept draft compares them the same way.
     *
     * @param mixed $payload A stored or posted payload.
     *
     *
     * @since  2.0.0
     */
    public static function canonicalPayload(mixed $payload): mixed
    {
        if (!\is_string($payload)) {
            $payload = (string) json_encode($payload);
        }

        $decoded = json_decode($payload, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $payload;
        }

        $order = static function (mixed $value) use (&$order): mixed {
            if (!\is_array($value)) {
                return $value;
            }

            if (!array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return array_map($order, $value);
        };

        return $order($decoded);
    }

    /**
     * A posted configuration as a selection, in {@see ItemFieldsSnapshot::lineSelection()} shape.
     *
     * The one reading of what the popup posted: the save compares it with the
     * frozen selection, and a refused save's redisplay seeds the popup with it.
     * A payload widget posts its full composition beside conf[]; that
     * composition IS the payload.
     *
     * @param array $configuration The posted configuration in requestSelection() shape plus fullPayloads.
     *
     * @return array{selection: array<int, int>, optionValueIds: array, payloads: array}
     *
     * @since  2.0.0
     */
    private static function postedSelection(array $configuration): array
    {
        $posted = [
            'selection' => array_map('intval', (array) ($configuration['selection'] ?? [])),
            'optionValueIds' => (array) ($configuration['optionValueIds'] ?? []),
            'payloads' => (array) ($configuration['payloads'] ?? []),
        ];

        foreach ((array) ($configuration['fullPayloads'] ?? []) as $fieldId => $payload) {
            if ($payload !== null && $payload !== '') {
                $posted['payloads'][(int) $fieldId] = $payload;
            }
        }

        return $posted;
    }

    /**
     * The line's frozen selection, in {@see ItemFieldsSnapshot::lineSelection()} shape.
     *
     * A variant line whose snapshot names none of its item's variant
     * dimensions (a REST-added line, or one placed before configuration
     * snapshots existed) still sold ONE combination: the row's stored
     * id_combination. Its dimensions are read from that combination, so the
     * popup seeds it and the configuration check compares against it (the
     * snapshot's equivalent), never against the item's
     * default combination, which the popup used to seed and the check then
     * read as a reconfigure.
     *
     * @param int $orderItemId The line.
     * @param object $item The configured item (fields and combinations).
     * @param int $combinationId The line's stored combination, or 0.
     *
     * @return array{selection: array, optionValueIds: array, payloads: array}
     *
     * @since  2.0.0
     */
    private function frozenSelectionOf(int $orderItemId, object $item, int $combinationId): array
    {
        $frozen = ItemFieldsSnapshot::lineSelection(orderItemId: $orderItemId, item: $item);

        if ($frozen['selection'] !== [] || $combinationId <= 0) {
            return $frozen;
        }

        $frozen['selection'] = $this->selectionOfCombination(item: $item, combinationId: $combinationId)['selection'];

        return $frozen;
    }

    /**
     * A combination's variant dimensions, in {@see ItemFieldsSnapshot::lineSelection()} shape.
     *
     * The mapping a line that names only its combination needs: the popup's
     * seed for a variant line with no snapshot, and the validator's request for
     * a REST line that names an id_combination.
     *
     * @param object $item The configured item (fields and combinations).
     * @param int $combinationId The combination.
     *
     * @return array{selection: array<int, int>, optionValueIds: array, payloads: array}
     *
     * @since  2.0.0
     */
    private function selectionOfCombination(object $item, int $combinationId): array
    {
        $selection = [];
        $variantFields = ItemFieldsSnapshot::variantFieldIds(item: $item);
        $fieldOfValue = [];

        foreach ($item->fields ?? [] as $field) {
            foreach ($field->values ?? [] as $value) {
                $fieldOfValue[(int) $value->id] = (int) $field->id;
            }
        }

        foreach ($item->combinations ?? [] as $combination) {
            if ((int) $combination->id !== $combinationId) {
                continue;
            }

            foreach ($combination->value_ids ?? [] as $valueId) {
                $fieldId = $fieldOfValue[(int) $valueId] ?? 0;

                if (isset($variantFields[$fieldId])) {
                    $selection[$fieldId] = (int) $valueId;
                }
            }
        }

        return ['selection' => $selection, 'optionValueIds' => [], 'payloads' => []];
    }

    /**
     * Does the line's OWN frozen configuration still resolve, and to what?
     *
     * Resolved from the frozen snapshot and required to land on the line's
     * stored combination: a snapshot that resolves elsewhere (the catalogue has
     * moved) does not resolve, and neither does a stored combination that no
     * longer exists in any state. A variant line with no snapshot carries the
     * selection of its stored combination ({@see self::frozenSelectionOf()}).
     * A sale that does not resolve is never priced as something the line did
     * not sell: Clear refuses it, and Set prices it on its own stored terms.
     *
     * @param object $row The stored line.
     * @param object $item The configured item.
     * @param array $frozen The line's selection, {@see self::frozenSelectionOf()}.
     * @param PriceContext $context The order's pricing context.
     *
     * @return array{resolves: bool, variant: ?VariantSelection}
     *
     * @since  2.0.0
     */
    private function resolveSoldConfiguration(object $row, object $item, array $frozen, PriceContext $context): array
    {
        $stored = (int) ($row->id_combination ?? 0);

        if (!empty($item->combinations) && $stored <= 0) {
            return ['resolves' => false, 'variant' => null];
        }

        if ($stored > 0 && !$this->combinationExists(itemId: (int) $row->id_item, combinationId: $stored)) {
            return ['resolves' => false, 'variant' => null];
        }

        if ($frozen['selection'] === [] && $frozen['optionValueIds'] === [] && $frozen['payloads'] === []) {
            return ['resolves' => true, 'variant' => $stored > 0 ? new VariantSelection(combinationId: $stored) : null];
        }

        $variant = VariantHelper::resolve(
            item: $item,
            selection: $frozen['selection'],
            optionValueIds: array_values($frozen['optionValueIds']),
            payloads: $frozen['payloads'],
            context: $context,
        );
        $resolved = ($variant !== null && $variant->combinationId > 0) ? $variant->combinationId : 0;

        return $resolved === $stored
            ? ['resolves' => true, 'variant' => $variant]
            : ['resolves' => false, 'variant' => null];
    }

    /**
     * Does this combination of this item still exist, in any state?
     *
     * @param int $itemId The item.
     * @param int $combinationId The combination.
     *
     *
     * @since  2.0.0
     */
    private function combinationExists(int $itemId, int $combinationId): bool
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName('#__alfa_item_combinations'))
            ->where($db->quoteName('id') . ' = :c')
            ->where($db->quoteName('item_id') . ' = :i')
            ->bind(':c', $combinationId, ParameterType::INTEGER)
            ->bind(':i', $itemId, ParameterType::INTEGER);

        return (bool) $db->setQuery($query, 0, 1)->loadResult();
    }

    /**
     * A Set on a line the catalogue can no longer resolve, priced on the line's own stored terms.
     *
     * The rate times the quantity, rounded once, split at the line's stored
     * tax rate ({@see OrderLineMoney::customPriceOnStoredTerms()}); no price,
     * discount, tax or rule table is read. Name, codes, combination, tax and
     * the frozen configuration are not written. A line with no whole-line
     * authority writes none of its authority columns, so its reference stays
     * unknown rather than guessed.
     *
     * @param array $plan The plan so far.
     * @param object $row The stored line.
     * @param CustomPriceCommand $price The Set.
     * @param array $intent {@see self::manualIntentOf()}.
     * @param int $quantity The posted quantity.
     * @param Currency $currency The order's currency at its frozen scale.
     *
     * @return array The plan, with its columns.
     *
     * @throws RefusedException When the line has no quantity or only part of its authority.
     *
     * @since  2.0.0
     */
    private function planOnStoredTerms(array $plan, object $row, CustomPriceCommand $price, array $intent, int $quantity, Currency $currency): array
    {
        try {
            $money = OrderLineMoney::customPriceOnStoredTerms(row: $row, rate: ExplicitPriceInstruction::canonicalRate(value: (float) $price->amount), quantity: $quantity, currency: $currency);
        } catch (DomainException) {
            throw RefusedException::conflict(code: 'refused', sentence: Text::_((int) $row->quantity <= 0 ? 'COM_ALFA_ORDER_ITEM_ERROR_ZERO_QUANTITY' : 'COM_ALFA_ORDER_ITEM_ERROR_NO_PRICE_AUTHORITY'));
        }

        $money = $this->withManualDiscount(preManual: $money, hundredths: $intent['effective'], currency: $currency, quantity: $quantity);
        $columns = ['quantity' => $quantity] + $money->toColumns() + $intent['columns'];

        if (!OrderLineMoney::hasAuthority(row: $row)) {
            $columns = array_diff_key($columns, array_flip(OrderLineMoney::AUTHORITY_COLUMNS));
        }

        $plan['columns'] = $columns;

        return $plan;
    }

    /**
     * Refuse the write of an order's part: on the model for the REST caller, in the
     * queue for the popup.
     *
     * @param string $message The operator-facing reason.
     *
     *
     * @since  2.0.0
     */
    private function refuseOrderItem(string $message): void
    {
        // Raw on the model (a REST body is JSON, escaped by its reader);
        // escaped in the queue, which the admin renders as HTML and which can
        // carry a plugin's or the database's words.
        $this->setError($message);
        Factory::getApplication()->enqueueMessage(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), 'error');
    }

    /**
     * The write or the removal of an order's product stopped, told as {@see self::refuseOrderItem()} tells a refusal. A
     * refusal (of the line's own rules, of the stock, of a plugin that answers a stock event) keeps its words.
     *
     * @param Throwable $thrown What stopped it.
     * @param string $carries The language key of the popup's sentence that carries the words; '' for the words alone.
     *
     * @since  3.0.0
     */
    private function orderItemStopped(Throwable $thrown, string $carries = ''): void
    {
        $refusal = $thrown instanceof RefusedException || $thrown instanceof OrderCurrencyException ? ErrorText::of($thrown) : DocumentWords::refused($thrown);

        $this->orderPartStopped(thrown: $thrown, refusal: $refusal, what: 'A product of an order', carries: $carries);
    }

    /**
     * A part of the order was not written. A refusal is told in its words. A failure is written to the log: the popup
     * says its reason, and the REST API that the order was not saved ({@see FailedException}).
     *
     * @param Throwable $thrown What stopped it.
     * @param string $refusal The words of a refusal, plain text; '' for a failure.
     * @param string $what What was not written, for the log.
     * @param string $carries The language key of the popup's sentence that carries the words; '' for the words alone.
     *
     * @since  3.0.0
     */
    private function orderPartStopped(Throwable $thrown, string $refusal, string $what, string $carries = ''): void
    {
        $words = $refusal !== '' ? $refusal : ErrorText::of($thrown);
        $said = $carries !== '' ? Text::sprintf($carries, $words) : $words;

        if ($refusal !== '') {
            $this->refuseOrderItem($said);

            return;
        }

        Log::add($what . ' was not written: ' . $thrown::class . ': ' . $words, Log::ERROR, 'com_alfa.orders');
        // Escaped for the page: a failure's words can quote a value the order holds or was sent.
        $markup = htmlspecialchars($said, ENT_QUOTES, 'UTF-8');
        $this->setError(new FailedException(sentence: Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED'), previous: $thrown, markup: $markup));
        Factory::getApplication()->enqueueMessage($markup, 'error');
    }

    /**
     * Ask the plugins of record of each order's payments, then of its shipments, whether it may be deleted. The first
     * that refuses keeps its order; the others are asked all the same.
     *
     * @param array<int, object> $orders The orders by id, as the model reads them.
     *
     * @return array<int, string> Why each order that is kept is kept, by its id.
     *
     * @throws Throwable What a plugin threw.
     *
     * @since  3.0.0
     */
    private function ordersKeptByPlugins(array $orders): array
    {
        $kept = [];

        foreach ($orders as $pk => $order) {
            foreach ($order->payments as $payment) {
                // A reversal or a chargeback is the ledger's own record of a
                // provider fact: no plugin is ever passed one.
                if (\in_array((string) ($payment->payment_type ?? ''), PaymentLedger::FACT_TYPES, true)) {
                    continue;
                }

                // The row's persisted type: the plugin that took the payment is
                // asked for its veto, its method deleted or not. A row that
                // records no type (written before the snapshot existed) has no
                // plugin to ask, as a store-credit row has none: the core's own
                // refusal (OrderEvidence) still stands.
                $type = ActionRegistry::methodType($payment, 'payment_method_type');

                if ($type === '' || \in_array($type, PaymentLedger::NON_GATEWAY_TYPES, true)) {
                    continue;
                }

                $event = new PaymentBeforeDeleteEvent('onAdminOrderDelete', ['subject' => $order, 'method' => $payment]);
                $refusal = PluginOfRecord::ask(group: 'alfa-payments', type: $type, event: $event, id: $pk, words: self::ORDER_DELETE_WORDS);

                if ($refusal !== null) {
                    $kept[$pk] = $refusal;

                    continue 2;
                }
            }

            foreach ($order->shipments as $shipment) {
                $type = ActionRegistry::methodType($shipment, 'shipment_method_type');

                if ($type === '') {
                    continue;
                }

                $event = new ShipmentBeforeDeleteEvent('onAdminOrderDelete', ['subject' => $order, 'method' => $shipment]);
                $refusal = PluginOfRecord::ask(group: 'alfa-shipments', type: $type, event: $event, id: $pk, words: self::ORDER_DELETE_WORDS);

                if ($refusal !== null) {
                    $kept[$pk] = $refusal;

                    continue 2;
                }
            }
        }

        return $kept;
    }

    /**
     * Save a single order line, from the admin popup or the REST line verbs.
     *
     * One plan ({@see self::planOrderItemLine()}), the same one the popup's
     * preview showed, written in ONE transaction: the line, its frozen
     * configuration, the stock reconciliation and the history event commit
     * together or not at all. A payload upload is materialised before the
     * transaction opens, because a rollback cannot un-write a file.
     *
     * @param array $data id (0 = new), id_order, id_item, quantity
     *                    (id_combination for a REST addLine). The line
     *                    id is written back into it.
     * @param CustomPriceCommand|null $price Leave (null), Set or Clear.
     * @param float|null $manualDiscountPercent The manual discount the request states; null = not stated.
     * @param array|null $configuration The posted configuration, or null.
     * @param ManualDiscountScope|null $manualDiscountScope The per-line tick the request states; null = not stated.
     *
     *
     * @throws Throwable What ended a caller's transaction, when the line was saved inside one.
     *
     * @since  1.0.0
     */
    public function saveOrderItem(
        array &$data,
        ?CustomPriceCommand $price = null,
        ?float $manualDiscountPercent = null,
        ?array $configuration = null,
        ?ManualDiscountScope $manualDiscountScope = null,
    ): bool {
        $db = $this->alfaDriver();
        $app = Factory::getApplication();

        try {
            $plan = $this->planOrderItemLine(
                data: $data,
                price: $price,
                manualDiscountPercent: $manualDiscountPercent,
                configuration: $configuration,
                manualDiscountScope: $manualDiscountScope,
            );
        } catch (Throwable $e) {
            $this->orderItemStopped(thrown: $e);

            return false;
        }

        $isNew = $plan['oldRow'] === null;
        $lineId = $plan['lineId'];
        $orderId = $plan['orderId'];

        if ($plan['columns'] === []) {
            $data['id'] = $lineId;

            return true;
        }

        // A new line, a larger quantity or a moved line is a new stock claim: only a current unit takes one.
        $claims = $isNew || $plan['combinationChanged'] || $plan['quantity'] > (int) $plan['oldRow']->quantity;
        $claimedCombinationId = \array_key_exists(key: 'id_combination', array: $plan['columns'])
            ? (int) ($plan['columns']['id_combination'] ?? 0)
            : (int) ($plan['oldRow']->id_combination ?? 0);
        $keepsPlacement = !$isNew && !$plan['combinationChanged'];

        if ($claims) {
            $refusal = InventoryBridge::claimRefusal(
                lineId: $isNew ? 0 : $lineId,
                itemId: $plan['itemId'],
                combinationId: $claimedCombinationId,
                keepsPlacement: $keepsPlacement,
                beforeCommit: false,
            );

            if ($refusal !== null) {
                $this->refuseOrderItem(message: $refusal);

                return false;
            }
        }

        $rows = null;

        if ($plan['snapshot'] !== null) {
            $prepared = ItemConfigurationHelper::preparePayloads(
                item: $plan['snapshot']['item'],
                request: $plan['snapshot']['request'],
                fullPayloads: $plan['snapshot']['fullPayloads'],
                files: $plan['snapshot']['files'],
                wording: self::OPERATOR_CONFIGURATION_WORDING,
            );

            if (\is_string($prepared)) {
                $this->refuseOrderItem($prepared);

                return false;
            }

            $rows = ItemConfigurationHelper::buildRows(item: $plan['snapshot']['item'], request: $prepared);
        }

        // Savepoint-aware: inside a caller's transaction this nests.
        $totalsBefore = OrderTotalHelper::getBreakdown($orderId);
        $nested = TransactionState::isOpen($db);
        $db->transactionStart(true);

        try {
            if ($isNew) {
                $line = (object) ($plan['columns'] + [
                    'id_shipment_method' => 0,
                    'quantity_refunded' => 0,
                    'quantity_returned' => 0,
                    'refunded_amount_tax_excl' => 0,
                    'refunded_amount_tax_incl' => 0,
                    'total_shipping_price_tax_incl' => 0,
                    'total_shipping_price_tax_excl' => 0,
                    'added' => Factory::getDate('now', 'UTC')->toSql(),
                ]);
                $db->insertObject('#__alfa_order_items', $line, 'id');
                $lineId = (int) $db->insertid();
            } else {
                // updateNulls: a Clear writes its NULL custom price. Only the
                // planned columns are named, so nothing else on the row moves.
                $line = (object) (['id' => $lineId] + $plan['columns']);
                $db->updateObject('#__alfa_order_items', $line, 'id', true);
            }

            // A new or moved line is placed: its identity's stock tracking is recorded with it.
            if ($isNew || $plan['combinationChanged']) {
                InventoryBridge::recordPlacement(orderId: $orderId, lineIds: [$lineId]);
            }

            // The order's lines are what its documents claim against: the kept reconciliation check is out of date once
            // this commits.
            ReconciliationStore::changed(db: $db);

            if ($rows !== null) {
                ItemFieldsSnapshot::freezeSelection(
                    orderItemId: $lineId,
                    orderId: $orderId,
                    rows: $rows,
                    item: $plan['snapshot']['item'],
                    breakdown: $plan['snapshot']['breakdown'],
                    currency: $plan['currency'],
                    replace: !$isNew,
                );
            }

            // STOCK, AS BEFORE: the kernel converges the order's claims to its
            // lines whenever a line's quantity or its unit moved.
            $oldQuantity = $isNew ? 0 : (int) $plan['oldRow']->quantity;

            // The line's part of each cart rule follows its quantity; the rules engine is not asked again.
            if (!$isNew && $plan['quantity'] !== $oldQuantity) {
                OrderRuleShares::rescaleLine(
                    db: $db,
                    orderId: $orderId,
                    lineId: $lineId,
                    oldQuantity: $oldQuantity,
                    newQuantity: (int) $plan['quantity'],
                    currency: $plan['currency'],
                    taxRate: (float) ($plan['columns']['tax_rate'] ?? $plan['oldRow']->tax_rate),
                );
            }

            if ($plan['quantity'] !== $oldQuantity || $plan['combinationChanged']) {
                InventoryBridge::syncOrderLines($orderId);

                // The quantity or the unit moved, so the line's digital capacity
                // may have shrunk; syncForLine() never raises an allowance.
                Entitlements::syncForLine($lineId);

                $this->warnNegativeStock(
                    itemId: $plan['itemId'],
                    combinationId: (int) ($plan['columns']['id_combination'] ?? ($plan['oldRow']->id_combination ?? 0)),
                    lineName: $plan['name'],
                );
            }

            $this->logOrderItemWrite(plan: $plan, lineId: $lineId, totalsBefore: $totalsBefore);

            // Judged again as the last statement before commit, on the identity as last committed, so a change made to it by this save's own transaction or by another one meanwhile is judged too.
            $refusal = $claims
                ? InventoryBridge::claimRefusal(
                    lineId: $lineId,
                    itemId: $plan['itemId'],
                    combinationId: $claimedCombinationId,
                    keepsPlacement: $keepsPlacement,
                    beforeCommit: true,
                )
                : null;

            if ($refusal !== null) {
                TransactionState::rollBackLevel($db);
                $this->refuseOrderItem(message: $refusal);

                return false;
            }

            TransactionState::commitLevel($db);
        } catch (Throwable $e) {
            // A failure that ended a caller's transaction is the caller's to hear.
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {
                throw $e;
            }

            $this->orderItemStopped(thrown: $e, carries: $isNew ? 'COM_ALFA_ORDER_ITEM_INSERT_ERROR' : 'COM_ALFA_ORDER_ITEM_UPDATE_ERROR');

            return false;
        }

        $data['id'] = $lineId;

        return true;
    }

    /**
     * Warn when a saved line left its unit's physical stock below zero.
     *
     * @param int $itemId The product.
     * @param int $combinationId The combination the line sells, or 0.
     * @param string $lineName The line's own name, for the message.
     *
     *
     * @since  2.0.0
     */
    private function warnNegativeStock(int $itemId, int $combinationId, string $lineName): void
    {
        $db = $this->getDatabase();
        $manages = (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('manage_stock'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $itemId),
        )->loadResult();

        if ($manages !== 1) {
            return;
        }

        // The combination when it tracks own stock, else the item.
        $service = new InventoryAvailabilityService();
        $availability = $combinationId > 0
            ? $service->availability(itemId: $itemId, combinationId: $combinationId)
            : null;

        if ($availability === null || ($availability['physical'] === 0.0 && $availability['reserved'] === 0.0)) {
            $availability = $service->availability(itemId: $itemId);
        }

        if ($availability['physical'] < 0) {
            Factory::getApplication()->enqueueMessage(
                Text::sprintf(
                    'COM_ALFA_ORDER_ITEM_STOCK_NEGATIVE',
                    htmlspecialchars($lineName, ENT_QUOTES, 'UTF-8'),
                    number_format($availability['physical'], 0),
                ),
                'warning',
            );
        }
    }

    /**
     * The history event of an order-line write, under the line's OWN name.
     *
     * Inside the write's transaction, so the mutation and its record land or
     * vanish together. An edit that changed nothing records nothing.
     *
     * @param array $plan The written plan.
     * @param int $lineId The line id (new lines: the inserted one).
     * @param object $totalsBefore The order totals before the write.
     *
     *
     * @since  2.0.0
     */
    private function logOrderItemWrite(array $plan, int $lineId, object $totalsBefore): void
    {
        $orderId = $plan['orderId'];
        $totalsAfter = OrderTotalHelper::getBreakdown($orderId);
        $columns = $plan['columns'];
        $context = [
            'price_command' => $plan['command'],
            'reconfigured' => $plan['reconfigured'],
            'totals_before' => [
                'grand_total_tax_incl' => $totalsBefore->grand_total_tax_incl,
                'grand_total_tax_excl' => $totalsBefore->grand_total_tax_excl,
            ],
            'totals_after' => [
                'grand_total_tax_incl' => $totalsAfter->grand_total_tax_incl,
                'grand_total_tax_excl' => $totalsAfter->grand_total_tax_excl,
            ],
        ];

        if ($plan['oldRow'] === null) {
            // The unit as the log keeps it: the Auto form of the one unit rule at
            // the order's frozen scale, plain, so a stored text never depends on
            // a display setting; the stored price the line was priced at where it
            // carries one.
            $stated = $columns['stated_unit_tax_incl'] ?? null;
            $unit = Currency::unitFigure(
                unit: $stated ?? $columns['unit_price_tax_incl'] ?? 0,
                lineTotal: $columns['total_price_tax_incl'] ?? 0,
                quantity: $plan['quantity'],
                scale: $plan['currency']->getDecimalPlaces(),
                rate: $stated === null ? ($columns['custom_unit_price_tax_incl'] ?? null) : null,
                auto: true,
                stated: $stated !== null,
            )['figure'];

            self::logOrderActivityStrict(
                $orderId,
                'item.added',
                "Added \"{$plan['name']}\" x{$plan['quantity']} at {$unit}",
                [
                    'id_item' => $plan['itemId'],
                    'id_combination' => $columns['id_combination'] ?? null,
                    'name' => $plan['name'],
                    'quantity' => $plan['quantity'],
                    'unit' => $unit,
                    'unit_price_tax_incl' => $columns['unit_price_tax_incl'] ?? null,
                    'unit_price_tax_excl' => $columns['unit_price_tax_excl'] ?? null,
                    'custom_unit_price_tax_incl' => $columns['custom_unit_price_tax_incl'] ?? null,
                    'manual_discount_percent' => $columns['manual_discount_percent'] ?? null,
                    'manual_discount_scope' => $columns['manual_discount_scope'] ?? null,
                    'tax_rate' => $columns['tax_rate'] ?? null,
                ] + $context,
                $lineId,
            );

            return;
        }

        $old = $plan['oldRow'];
        // The manual discount and its tick are tracked like the money: a change
        // of intent that moves no money (the tick off) is still an edit.
        $tracked = ['quantity', 'unit_price_tax_incl', 'unit_price_tax_excl', 'total_price_tax_incl',
            'custom_unit_price_tax_incl', 'manual_discount_percent', 'manual_discount_scope', 'tax_rate', 'id_combination', 'name'];
        $before = [];
        $after = [];

        foreach ($tracked as $column) {
            $before[$column] = $column === 'name' ? MultilingualHelper::resolveLangMap($old->name ?? '') : ($old->{$column} ?? null);
            $after[$column] = !\array_key_exists($column, $columns)
                ? $before[$column]
                : ($column === 'name' ? MultilingualHelper::resolveLangMap((string) $columns['name']) : $columns[$column]);
        }

        $changes = AlfaHelper::buildDiff((object) $before, $after, $tracked);

        if ($changes === []) {
            return;
        }

        $parts = [];

        if (isset($changes['quantity'])) {
            $parts[] = "qty {$changes['quantity']['from']}->{$changes['quantity']['to']}";
        }

        if (isset($changes['total_price_tax_incl'])) {
            $parts[] = 'total ' . number_format((float) $changes['total_price_tax_incl']['from'], 2)
                . '->' . number_format((float) $changes['total_price_tax_incl']['to'], 2);
        }

        if ($plan['command'] !== 'leave') {
            $parts[] = $plan['command'] === 'set' ? 'custom price set' : 'repriced';
        }

        if (isset($changes['manual_discount_percent'])) {
            // Stored text: the percentages with a '.' whatever the writer's language.
            $parts[] = 'manual discount ' . AlfaHelper::percentDisplay(value: $changes['manual_discount_percent']['from'] ?? 0, decimalSeparator: '.')
                . '->' . AlfaHelper::percentDisplay(value: $changes['manual_discount_percent']['to'] ?? 0, decimalSeparator: '.');
        }

        if (isset($changes['manual_discount_scope'])) {
            $parts[] = $changes['manual_discount_scope']['to'] === ManualDiscountScope::ApplyToCustomPrice->value
                ? 'manual discount applies to the custom price'
                : 'manual discount does not apply to the custom price';
        }

        if ($plan['reconfigured']) {
            $parts[] = 'reconfigured';
        }

        $lineName = MultilingualHelper::resolveLangMap($old->name ?? '');

        self::logOrderActivityStrict(
            $orderId,
            'item.edited',
            "Edited \"{$lineName}\": " . implode(', ', $parts),
            $changes + ['product' => $lineName] + $context,
            $lineId,
        );
    }

    /**
     * Delete a single order item and restore stock
     *
     * @param int $id Order item row PK
     * @param int $orderId Order ID (for security)
     *
     * @throws Throwable What ended a caller's transaction, when the line was deleted inside one.
     *
     * @since  1.0.0
     */
    public function deleteOrderItem(int $id, int $orderId): bool
    {
        $app = Factory::getApplication();
        $db = $this->alfaDriver();

        // Load item to get quantity and product ID for stock restore
        $item = $this->loadExistingItemRow($id);

        if ($item) {
            // Frozen {lang: text} name -> readable for the message/activity log.
            $item->name = MultilingualHelper::resolveLangMap($item->name);
        }
        if (!$item) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_ERROR_ORDER_ITEM_NOT_FOUND'), 'error');
            return false;
        }

        // Verify order ownership
        if ((int) $item->id_order !== $orderId) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_ERROR_ORDER_ITEM_NOT_IN_ORDER'), 'error');
            return false;
        }

        // Removing a line changes what the order is worth: an order that
        // names no currency is not edited. Refused before anything is read
        // or written, in the words every other refusal of this method uses.
        try {
            $orderCurrency = OrderCurrency::of(orderId: $orderId);
        } catch (OrderCurrencyException $e) {
            $this->refuseOrderItem(message: ErrorText::of($e));

            return false;
        }

        // A LINE ON A SALES DOCUMENT STAYS. The document's line keeps pointing at
        // this row, and once it is gone every later credit naming it is refused for
        // good ("order line #X does not belong to order #Y"). Drafts count, exactly
        // as they do when the whole order is deleted (OrderEvidence). The message
        // is set on the model too: the API's removeLine reads it from there.
        $holding = $this->documentsWithLine($id);

        if ($holding !== []) {
            // Plain text for the REST error; the queued copy renders as HTML,
            // so the frozen document numbers are escaped there.
            $named = StaffWords::few($holding);
            $this->setError(Text::sprintf('COM_ALFA_ORDER_ITEM_ERROR_DELETE_HAS_DOCUMENTS', $named));
            Factory::getApplication()->enqueueMessage(
                Text::sprintf('COM_ALFA_ORDER_ITEM_ERROR_DELETE_HAS_DOCUMENTS', htmlspecialchars($named, ENT_QUOTES, 'UTF-8')),
                'error',
            );

            return false;
        }

        // One transaction: the line, its children (field freezes, tax
        // breakdown, download entitlements), the inventory reconciliation AND
        // the history event commit together or not at all: no orphaned
        // children, no mutation without its record.
        $totalsBefore = OrderTotalHelper::getBreakdown($orderId);
        $nested = TransactionState::isOpen($db);

        $db->transactionStart(true);

        try {
            // Per-line children die with the line (a removed line must not
            // keep serving its files).
            foreach ([
                '#__alfa_order_item_fields' => 'id_order_item',
                '#__alfa_order_downloads' => 'id_order_item',
                // The parcel association outlives the line unless we say so:
                // it used to be an FK ON the line, which died with it.
                '#__alfa_order_shipment_items' => 'id_order_item',
            ] as $childTable => $childColumn) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($childTable))
                        ->where($db->quoteName($childColumn) . ' = ' . $id),
                )->execute();
            }

            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName('#__alfa_order_items'))
                    ->where($db->quoteName('id') . ' = ' . (int) $id)
                    ->where($db->quoteName('id_order') . ' = ' . (int) $orderId),
            )->execute();

            // The line's shares of the cart rules went with it; the rules' rows are their remaining shares' sums.
            OrderRuleShares::resum(db: $db, orderId: $orderId);
            ReconciliationStore::changed(db: $db);

            // Reconcile inventory: the vanished line's deductions return and
            // its holds release (kernel per-line ledger, idempotent).
            if ((int) $item->quantity > 0) {
                InventoryBridge::syncOrderLines($orderId);
            }

            // Activity log: inside the transaction (mutation + history land
            // or vanish together), with before/after total snapshots.
            $totalsAfter = OrderTotalHelper::getBreakdown($orderId);
            // The unit as the log keeps it: the Auto form of the one unit rule at
            // the order's frozen scale, plain; the stored price the line was
            // priced at where it carries one.
            $stated = $item->stated_unit_tax_incl ?? null;
            $priceFormatted = Currency::unitFigure(
                unit: $stated ?? $item->unit_price_tax_incl ?? 0,
                lineTotal: $item->total_price_tax_incl ?? 0,
                quantity: $item->quantity ?? 0,
                scale: $orderCurrency->getDecimalPlaces(),
                rate: $stated === null ? ($item->custom_unit_price_tax_incl ?? null) : null,
                auto: true,
                stated: $stated !== null,
            )['figure'];
            self::logOrderActivityStrict(
                $orderId,
                'item.deleted',
                "Deleted \"{$item->name}\" (qty: {$item->quantity}, price: {$priceFormatted}, stock restored)",
                [
                    'id_item' => (int) $item->id_item,
                    'name' => $item->name ?? '',
                    'quantity' => (int) $item->quantity,
                    'unit' => $priceFormatted,
                    'unit_price_tax_incl' => (float) ($item->unit_price_tax_incl ?? 0),
                    'unit_price_tax_excl' => (float) ($item->unit_price_tax_excl ?? 0),
                    'tax_rate' => (float) ($item->tax_rate ?? 0),
                    'stock_restored' => true,
                    'totals_before' => [
                        'grand_total_tax_incl' => $totalsBefore->grand_total_tax_incl,
                        'grand_total_tax_excl' => $totalsBefore->grand_total_tax_excl,
                    ],
                    'totals_after' => [
                        'grand_total_tax_incl' => $totalsAfter->grand_total_tax_incl,
                        'grand_total_tax_excl' => $totalsAfter->grand_total_tax_excl,
                    ],
                ],
                $id,
            );

            TransactionState::commitLevel($db);
        } catch (Throwable $e) {
            // A failure that ended a caller's transaction is the caller's to hear.
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {
                throw $e;
            }

            $this->orderItemStopped(thrown: $e);

            return false;
        }

        if ((int) $item->quantity > 0) {
            $app->enqueueMessage(
                Text::sprintf('COM_ALFA_ORDER_ITEM_RESTOCKED', (int) $item->quantity, htmlspecialchars((string) $item->name, ENT_QUOTES, 'UTF-8')),
                'message',
            );
        }

        return true;
    }

    /**
     * Load existing order item row from DB (all fields preserved)
     *
     * @param int $itemPK Row PK
     * @since  1.0.0
     */
    protected function loadExistingItemRow(int $itemPK): ?object
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from('#__alfa_order_items')
            ->where('id = ' . intval($itemPK));
        $db->setQuery($query);

        try {
            $row = $db->loadObject();
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    // ORDER HISTORY (reads from unified order_activity_log)

    /**
     * Get order history (full activity log)
     *
     * Status is captured on EVERY row via id_order_status + status_name columns.
     * No need for a separate status query; filter in the UI if needed.
     *
     * @param int $orderId Order ID
     * @return array Activity log entries
     * @since  1.0.0
     */
    public function getOrderHistory($orderId)
    {
        return $this->getOrderActivityLog((int) $orderId);
    }

    // Save & delete

    /**
     * Prepare and sanitize the table data before save
     *
     * Called automatically by AdminModel::save() after bind(), before check()+store().
     * This is the Joomla-standard hook for data sanitization.
     *
     * Handles:
     * - MySQL strict mode: empty strings -> null for nullable int/datetime columns
     * - Default values for required fields
     * - Timestamp management
     *
     * @param \Joomla\CMS\Table\Table $table The table instance
     * @since  1.0.0
     */
    protected function prepareTable($table)
    {
        parent::prepareTable($table);

        // MySQL strict mode: '' -> null for nullable integer columns
        //
        // Joomla forms send '' for empty fields. MySQL strict mode rejects
        // '' for int columns. Convert to null for all nullable FK/meta fields.
        $nullableIntColumns = [
            'checked_out',
            // id_currency is NOT here any more (currency item): an empty posted
            // value used to become NULL, and OrderFacts then resolved no
            // currency and fell through to the shop default, re-deriving the
            // order's money in a DIFFERENT CURRENCY, not merely at a different
            // scale. OrderTable::store() now refuses the clear outright, and
            // leaving it in this list would only turn that refusal into a
            // confusing one.
            'id_user',
            'id_address_delivery', 'id_address_invoice',
            'id_payment_method', 'id_shipment_method', 'id_order_status',
            'id_payment_currency', 'id_language',
            'modified_by', 'created_by',
        ];

        foreach ($nullableIntColumns as $col) {
            if (property_exists($table, $col) && $table->{$col} === '') {
                $table->{$col} = null;
            }
        }

        // Nullable datetime columns
        $nullableDateColumns = ['checked_out_time', 'delivery_date'];

        foreach ($nullableDateColumns as $col) {
            if (property_exists($table, $col) && empty($table->{$col})) {
                $table->{$col} = null;
            }
        }

        // Timestamps
        $now = Factory::getDate()->toSql();
        $user = Factory::getApplication()->getIdentity();

        if (!(int) $table->id) {
            // New record
            if (empty($table->created)) {
                $table->created = $now;
            }
            if (empty($table->created_by)) {
                $table->created_by = $user->id;
            }

            // Default the order status to whichever row admin nominated as
            // is_initial. OrderStatusHelper falls back to the first published
            // row by ordering when no role has been assigned yet, so this
            // never blocks order creation even on a fresh install.
            if (empty($table->id_order_status)) {
                $table->id_order_status = OrderStatusHelper::getInitialId();
            }
        }

        $table->modified = $now;
        $table->modified_by = $user->id;

        // The status is not ordinary order data
        // Table::store() writes the WHOLE row, not the keys that were bound,
        // so leaving id_order_status on the object means every ordinary save
        // re-writes it from a value read before the form was even rendered:
        // an unlocked read-modify-write that silently reverts a Transition a
        // webhook committed in the meantime. Unsetting the property removes
        // the column from the UPDATE altogether (DatabaseDriver::updateObject
        // enumerates get_object_vars), leaving Transition as the one writer,
        // under the one lock.
        //
        // Creation is untouched: a new order still persists the initial status
        // chosen above, because it has no id yet.
        if ((int) $table->id > 0) {
            unset($table->id_order_status);
        }
    }

    /**
     * The origin word this model writes onto an order it creates.
     *
     * save()'s new-record branch is reached by BOTH clients: the admin form
     * controller and, through the API OrderModel that extends this class, a
     * POST to /v1/alfa/orders. It wrote the literal 'admin' either way, so a
     * live, ACL-gated API route was labelling its orders as hand-made in the
     * backend, on the permanent commercial record, with nothing to tell them
     * apart afterwards.
     *
     * A seam rather than an isClient('api') probe: the API model already
     * extends this one, so the client that is running IS the class that is
     * running and nothing has to ask the application. The order screen
     * writes admin whatever its submission carries; the API model reads the
     * source its client sends ({@see OrderSource::ofClient()}).
     *
     * @param array $data The creation's validated data.
     *
     * @return string The order's source: admin here.
     *
     * @throws OrderPartRefusedException When the source a client sends is refused.
     *
     * @since  2.0.0
     */
    protected function newOrderSource(array $data): string
    {
        return 'admin';
    }

    /**
     * Why the payment of an order created in one call was not recorded, in words that never name the order: the
     * creation is rolled back, so the client never sees the order the ledger's sentence names. On a new order no other
     * payment holds anything, so the money rule that refuses a payment is its total: the payment is more than the order
     * owes, said with both figures. Another refusal keeps the ledger's sentence, unless it names the order (the
     * general sentence of a write refused, or of a lock not taken): then the general sentence without it.
     *
     * @param int $orderId The order, written in this transaction.
     * @param Money $amount The payment sent.
     * @param string $sentence What the payments ledger told staff, '' when it told nothing.
     *
     * @since  3.0.0
     */
    private function createdPaymentRefusal(int $orderId, Money $amount, string $sentence): string
    {
        $db = $this->getDatabase();
        $order = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadObject();
        $owed = $order !== null ? PaymentLedger::amountToCollectMoney(order: $order) : null;

        if ($owed === null) {
            return Text::_('COM_ALFA_ORDER_CREATE_PAYMENT_REFUSED');
        }

        if ($amount->greaterThan($owed)) {
            return Text::sprintf('COM_ALFA_ORDER_CREATE_PAYMENT_PAST_TOTAL', $amount->format(), $owed->format());
        }

        $number = EmailService::orderNumber(order: (object) ['id' => $orderId]);

        return $sentence === '' || preg_match('/(?<![0-9])' . preg_quote($number, '/') . '(?![0-9])/u', $sentence) === 1
            ? Text::_('COM_ALFA_ORDER_CREATE_PAYMENT_REFUSED')
            : $sentence;
    }

    /**
     * Refuse an update that changes the order's external_source and external_reference: the pair the update leaves on
     * the order (each half the update states, else the stored one) must be the stored pair when the order has one, and
     * when it has none, both halves or neither, in their shape, held by no other order. An update that states neither
     * passes. The database's unique key refuses a pair another order took at the same moment.
     *
     * @param array $data The update's data.
     * @param object|null $stored The order as stored.
     * @param int $orderId The order.
     *
     * @throws OrderPartRefusedException When the update would change the pair, or the pair is malformed (MALFORMED),
     *                                   or another order holds it (OrderExternalReferenceTakenException).
     *
     * @since  3.0.0
     */
    private function refuseExternalReferenceChange(array $data, ?object $stored, int $orderId): void
    {
        if (!\array_key_exists('external_source', $data) && !\array_key_exists('external_reference', $data)) {
            return;
        }

        $storedPair = ($stored->external_source ?? null) !== null && ($stored->external_reference ?? null) !== null
            ? ['source' => (string) $stored->external_source, 'reference' => (string) $stored->external_reference]
            : null;
        $left = [
            'external_source' => \array_key_exists('external_source', $data) ? $data['external_source'] : ($storedPair['source'] ?? null),
            'external_reference' => \array_key_exists('external_reference', $data) ? $data['external_reference'] : ($storedPair['reference'] ?? null),
        ];

        if ($storedPair !== null) {
            if ($left['external_source'] !== $storedPair['source'] || (string) $left['external_reference'] !== $storedPair['reference']) {
                throw new OrderPartRefusedException(
                    '/external_reference',
                    'the order carries external_source "' . $storedPair['source'] . '" with its external_reference, written once and'
                        . ' never changed',
                    OrderPartRefusedException::MALFORMED,
                    OrderPartRefusedException::NOT_SAVED,
                );
            }

            return;
        }

        try {
            $pair = OrderExternalReference::read(data: $left);
        } catch (OrderPartRefusedException $e) {
            throw new OrderPartRefusedException($e->part, $e->reason, $e->status, OrderPartRefusedException::NOT_SAVED);
        }

        if ($pair === null) {
            return;
        }

        $holder = OrderExternalReference::orderWith(db: $this->getDatabase(), source: $pair['source'], reference: $pair['reference'], except: $orderId);

        if ($holder !== null) {
            throw new OrderExternalReferenceTakenException(existingId: $holder, pair: $pair, outcome: OrderPartRefusedException::NOT_SAVED);
        }
    }

    /**
     * Write the parts of an order created in one call, inside the creation's transaction: each line through the
     * line writer, then the parcel through the shipments ledger, then the payment through the payments ledger, so the
     * payment is judged against the order's lines and its shipping charge. Each writer takes its own locks and claims as
     * on the order operations: a line claims its stock as it is written, the claims of every line held by the one
     * transaction. The first part refused stops the creation: its writer's sentence, naming the part, and the caller
     * rolls the whole creation back.
     *
     * @param int $orderId The order, written in this transaction.
     * @param array $parts The parts as OrderCreateParts::read() answered them.
     *
     * @return int[] The lines written, in the body's order.
     *
     * @throws OrderPartRefusedException When a part is refused.
     *
     * @since  3.0.0
     */
    private function writeCreatedParts(int $orderId, array $parts): array
    {
        $app = Factory::getApplication();
        $lineIds = [];

        foreach ($parts['lines'] as $index => $line) {
            $lineData = OrderCreateParts::lineData(line: $line, orderId: $orderId);
            $told = \count($app->getMessageQueue());

            if (!$this->saveOrderItem($lineData, ...$line['pricing'])) {
                $stopped = $this->getError(null, false);

                throw $stopped instanceof FailedException ? $stopped : new OrderPartRefusedException('/lines/' . $index, PaymentLedger::queuedRefusal(app: $app, told: $told) ?: 'The line was not added.');
            }

            $lineIds[] = (int) $lineData['id'];
        }

        if ($parts['shipment'] !== null) {
            $shipmentData = OrderCreateParts::shipmentData(shipment: $parts['shipment'], orderId: $orderId, lines: $lineIds);
            $told = \count($app->getMessageQueue());

            if (!$this->saveOrderShipment($shipmentData)) {
                $stopped = $this->getError(null, false);

                throw $stopped instanceof FailedException ? $stopped : new OrderPartRefusedException('/shipment', PaymentLedger::queuedRefusal(app: $app, told: $told) ?: 'The parcel was not recorded.');
            }
        }

        if ($parts['payment'] !== null) {
            $paymentData = OrderCreateParts::paymentData(payment: $parts['payment'], orderId: $orderId);
            $told = \count($app->getMessageQueue());

            if (!$this->saveOrderPayment($paymentData)) {
                $stopped = $this->getError(null, false);

                // The sentence of a method the payment may not name names the method, never the order: it is kept as
                // it is, whatever number the new order was given.
                throw $stopped instanceof FailedException ? $stopped : new OrderPartRefusedException(
                    '/payment',
                    $this->methodRefusal(kind: MethodKind::Payment, data: $paymentData) ?? $this->createdPaymentRefusal(
                        orderId: $orderId,
                        amount: $paymentData['amount'],
                        sentence: PaymentLedger::queuedRefusal(app: $app, told: $told),
                    ),
                );
            }
        }

        return $lineIds;
    }

    /**
     * Save an order with stock operation handling.
     *
     * On status change, delegates to StockPolicy::handleStatusTransition()
     * which detects 0<->1 transitions in stock_operation and bulk-adjusts stock.
     *
     * @param array $data The form data.
     * @return bool True on success, false on failure.
     *
     * @throws OrderCurrencyException When the order exists and names no currency: nothing is written.
     * @throws Throwable What ended a caller's transaction, when the order was saved inside one.
     *
     * @since  1.0.0
     */
    public function save($data)
    {
        $app = Factory::getApplication();
        $table = $this->getTable();

        $key = $table->getKeyName();
        $pk = (int) ($data[$key] ?? $this->getState($this->getName() . '.id'));
        $isNew = $pk <= 0;

        // The order as it stands, read in its own currency. An order that
        // names no currency is refused by this read, before anything is
        // written: it is not edited through this screen or through the API.
        $prevOrder = !$isNew ? $this->getItem($pk) : null;

        // What the order screen says about the status change it posts: the note to the customer and whether the
        // customer is e-mailed: 1 for the ticked box, 0 for the unticked one (validate() writes the 0 an unticked
        // box does not post). Absent from a submission that says nothing (the inline list, the API), which leaves
        // the e-mail to the status. Neither is a column, so they are taken off the data here and handed to the
        // change below.
        $customerNote = trim((string) ($data['status_note'] ?? ''));
        $notifyCustomer = \array_key_exists('status_notify', $data) ? !empty($data['status_notify']) : null;
        unset($data['status_note'], $data['status_notify']);

        // The target status is validated before the row is written:
        // parent::save() persists id_order_status itself, so leaving it to
        // Transition would strand the order in an unknown or unpublished
        // status with none of the side effects applied.
        if (array_key_exists('id_order_status', $data)) {
            $candidate = (int) $data['id_order_status'];
            $current = (int) ($prevOrder->id_order_status ?? 0);

            // A new order has no current status to compare against, and an
            // omitted one is legitimate (creation falls back to the initial
            // status), but a status that was actually chosen is checked, so
            // the operator is told rather than silently landing elsewhere.
            // Authorisation first, and before the target is examined at all:
            // a caller who may not move this order must not be able to use the
            // refusal reason as an oracle for which statuses exist.
            //
            // Only an actual move is gated. The edit form posts the current
            // status on every save, so treating "the field is present" as "the
            // status is changing" would turn orders edit.state into a permission
            // to edit an order at all.
            if (!$isNew && $candidate !== $current && !self::mayChangeStatus()) {
                $this->setError(Text::_('COM_ALFA_ERROR_ORDER_STATUS_FORBIDDEN'));

                return false;
            }

            if ($isNew ? $candidate > 0 : $candidate !== $current) {
                // A submitted 0 is not "leave it alone": it would persist a
                // dangling reference that every later status lookup reads as
                // "no status".
                // Creation (no order id) asks whether an order may start in the
                // status, the rule OrderCreator keeps.
                $reason = Transition::refusalReason(orderId: $pk, toStatusId: $candidate);

                if ($reason !== null) {
                    $this->setError(RefusedException::ofModel(refusal: new Refusal(
                        code: 'invalid',
                        sentence: StaffWords::carry('COM_ALFA_ERROR_ORDER_STATUS_REFUSED', $reason),
                        pointer: '/id_order_status',
                    )));

                    return false;
                }
            }
        }

        // Manual creation: the ONE write path. A new order is created through
        // OrderCreator: same defaults, guards and audit trail as the checkout
        // and the renewals. The order screen creates a metadata-only shell
        // (explicit allow_empty) and adds lines, payments and shipments on the
        // edit screen; a REST create may carry them in its one call:
        // each is written by its own writer, the line writer, the shipments
        // ledger and the payments ledger, inside the creation's transaction,
        // so a part refused leaves no order at all. From the first line on,
        // prices are FROZEN (recalculation only via the explicit action).
        if ($isNew) {
            try {
                // The parts' shape, read before anything is written.
                $parts = OrderCreateParts::read(data: $data);

                // The other system's id of the order, both halves or neither, in their shape; the source.
                $external = OrderExternalReference::read(data: $data);
                $source = $this->newOrderSource(data: $data);
                $identity = $app->getIdentity();
                $customerId = (int) ($data['id_user'] ?? 0);

                // The addresses and the order are one act
                //
                // These rows used to be written before OrderCreator opened its
                // transaction, so a creation that failed left them behind with
                // no order to belong to, and nothing collects them:
                // UserInfoHelper::deleteRow() refuses any row an order
                // references, and an orphan references nothing, so no surface
                // can reach it. Measured: one forced failure, one stranded row.
                //
                // OrderCreator already takes `manageTransaction: false` for
                // exactly this: a caller that owns the wider transaction. No
                // new mechanism, just the seam it already offers.
                //
                // The currency the submission names, a published one, is read
                // first: a refusal writes nothing.
                $currencyId = $this->sentCurrencyId(data: $data);
                $db = $this->alfaDriver();
                $db->transactionStart(true);

                try {
                    // The customer's details (dynamic checkout fields) become
                    // the order's delivery address record, owned by the
                    // customer the order is for, the same as the checkout's.
                    $addressId = $this->createUserInfo($data[FieldsHelper::FIELDS_KEY] ?? [], $customerId);

                    // The invoice bucket only survives validation when "different
                    // details" was ticked; absent means the delivery record doubles
                    // as the invoice record: the same default as the checkout.
                    $invoiceId = $this->createUserInfo($data[FieldsHelper::BILLING_FIELDS_KEY] ?? [], $customerId)
                        ?: $addressId;

                    // The customer snapshot: the picked account, or the guest
                    // identity typed into the dynamic fields.
                    $customer = $customerId > 0
                        ? OrderIdentity::snapshotFromUser($customerId)
                        : OrderIdentity::snapshotFromDetails((array) ($data[FieldsHelper::FIELDS_KEY] ?? []));

                    $draft = [
                        'id_user' => $customerId,
                        'customer_name' => $customer['customer_name'],
                        'customer_email' => $customer['customer_email'],
                        'customer_is_guest' => $customer['customer_is_guest'],
                        'id_order_status' => (int) ($data['id_order_status'] ?? 0),
                        'id_address_delivery' => $addressId,
                        'id_address_invoice' => $invoiceId,
                        'source' => $source,
                        'created_by' => (int) ($identity->id ?? 0),
                        'actor_name' => (string) ($identity->name ?? 'System'),
                        // The customer's note to the shop, as a marketplace order brings it.
                        'customer_note' => (string) ($data['customer_note'] ?? ''),
                        // Staff's internal note, typed on the creation screen.
                        'note' => (string) ($data['note'] ?? ''),
                        'allow_empty' => true,
                        'lines' => [],
                    ];

                    // At the rate the checkout places every order at (1.0: each currency has prices of its own);
                    // none named, the shop's default.
                    if ($currencyId !== null) {
                        $draft['id_currency'] = $currencyId;
                        $draft['conversion_rate'] = 1.0;
                    }

                    // One pair names one order: a pair already an order's answers that order, and nothing is written.
                    // A create of the same pair at the same moment is refused by the database's unique key when it
                    // writes its order row, and answered the same way after the rollback below.
                    if ($external !== null) {
                        $existing = OrderExternalReference::orderWith(db: $db, source: $external['source'], reference: $external['reference']);

                        if ($existing !== null) {
                            throw new OrderExternalReferenceTakenException(existingId: $existing, pair: $external);
                        }

                        $draft['external_source'] = $external['source'];
                        $draft['external_reference'] = $external['reference'];
                    }

                    $created = OrderCreator::create(draft: $draft, manageTransaction: false);
                    $lineIds = $this->writeCreatedParts(orderId: $created->orderId, parts: $parts);

                    // The status the order opens in decides its e-mail, as a status change's does: what the
                    // checkout owes with a new order (OrderPlacedFollowUp), sent once the creation has committed, the
                    // customer left out when the creation says silent. An order created with no lines owes nothing: an
                    // order built in steps never mails empty.
                    if ($lineIds !== []) {
                        OrderPlacedFollowUp::owe(
                            orderId: $created->orderId,
                            statusId: (int) $created->statusId,
                            customer: empty($data['silent']),
                        );
                    }

                    // The commit runs what the creation owes; its e-mails are the background's, as at the checkout, so
                    // the system that created the order over the REST API never waits for the mail server.
                    Tasks::mailInBackground(static fn () => TransactionState::commitLevel($db));
                } catch (Throwable $inner) {
                    // \Throwable, not Exception: an Error raised in the
                    // creation must not leave this transaction open, or every
                    // later write in the request commits into nothing.
                    TransactionState::rollBackLevel(db: $db, failure: $inner);

                    // The database refused the pair a create made at the same moment holds: answered with that order.
                    throw ($external !== null ? OrderExternalReference::takenBy(failure: $inner, pair: $external) : null) ?? $inner;
                }

                // OrderCreator writes the order.created activity entry itself.
                $this->setState($this->getName() . '.id', $created->orderId);

                return true;
            } catch (OrderPartRefusedException | FailedException $e) {
                // The refusal itself is the error, so the REST create answers it with its status and the part it names;
                // a product that failed to be written brings its own sentence.
                $this->setError($e);

                return false;
            } catch (RefusedException $e) {
                $this->setError(RefusedException::ofModel(refusal: $e->refusal));

                return false;
            } catch (Exception $e) {
                // What the stock or a plugin refused is answered as a refusal (409), in its words.
                $refusal = DocumentWords::refused($e);

                if ($refusal !== '') {
                    $this->setError(RefusedException::ofModel(refusal: new Refusal(code: 'refused', sentence: $refusal, status: Refusal::CONFLICT)));

                    return false;
                }

                $reason = ErrorText::of($e);
                Log::add('An order was not created; nothing of it was kept: ' . $e::class . ': ' . $reason, Log::ERROR, 'com_alfa.orders');
                $this->setError(new FailedException(
                    sentence: Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED'),
                    previous: $e,
                    markup: htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'),
                ));

                return false;
            }
        }

        // An existing order is saved in phases
        //
        // The order used to be written one statement at a time with no
        // boundary at all, and the status was written FIRST, before the
        // buyer's own details. A status that auto-issues a fiscal document
        // therefore froze the identity the operator had just corrected out of
        // the document, permanently: the buyer block is copied into
        // #__alfa_documents and an issued document is never edited. And a
        // failure anywhere after that left the consequences (stock, a gapless
        // document number, the customer's email) standing against an order
        // whose details had not been saved.
        //
        //   B. every reversible write, together, or none of them
        //   C. commit, so the transition reads a whole order
        //   D. Transition, which alone moves the status
        //   E. report what is actually persisted, not what was asked for
        //   F. best-effort tidying
        //
        // Phase B holds a transaction across parent::save(), which dispatches
        // the admin save events. The before-events run inside it, before the
        // order row is written (no lock of the save's own is held yet), so
        // their listeners must not perform network or filesystem work. The
        // after-events are heard once the save has committed: Alfa's
        // own through PostCommit, Joomla's onContentAfterSave captured and
        // heard again then (AlfaAdminModel::alfaAfterTheCommit()).
        $db = $this->alfaDriver();
        $orderId = $pk;

        // The other system's id of the order is written once: an order without one may be given one that no other
        // order holds; an order with one keeps it.
        try {
            $this->refuseExternalReferenceChange(data: $data, stored: $prevOrder, orderId: $orderId);
        } catch (OrderPartRefusedException $e) {
            $this->setError($e);

            return false;
        }

        // THE DELIVERY RECORD IS THE STORED ORDER'S, whatever the submission carries. The edit form posts its id as a
        // hidden field, and an id sent in its place pointed the order at another customer's record: a guest order then
        // took that record's name and e-mail (refreshGuestSnapshot()), so its status e-mails went to that person, and
        // deleting the order deleted that record when it was a guest's. The details typed into the form are written to this record, or to a
        // new one when the order has none.
        $data['id_address_delivery'] = isset($prevOrder->id_address_delivery) ? (int) $prevOrder->id_address_delivery : null;

        $oldStatusId = (int) ($prevOrder->id_order_status ?? 0);
        $targetStatusId = (int) ($data['id_order_status'] ?? $oldStatusId);

        $userInfoData = $data[FieldsHelper::FIELDS_KEY] ?? [];

        // Whether this submission is the EDIT FORM, which always posts its address
        // section. The inline routes (the orders list's status dropdown, note and
        // bulk actions through OrderController::updateOrder) prefill only the table
        // row and post no section at all. Only a submission that carries the section
        // can say anything about the addresses; one that does not leaves them as they are.
        $hasAddressSection = \array_key_exists(FieldsHelper::FIELDS_KEY, $data);

        // Whether it says anything about the invoice details: the edit form, whose unticked box is the "invoice to the
        // delivery address" choice, or a submission that states invoice_differs (a REST PATCH may send the invoice
        // details without the delivery details). Invoice details sent without invoice_differs are dropped by the
        // validation, as the checkout drops them, and change nothing.
        // invoice_differs 1 with no invoice details, on an update through the API, keeps the order's own invoice details
        // whole: nothing is written for the invoice (keepsStoredInvoice()).
        $hasInvoiceChoice = ($hasAddressSection || \array_key_exists('invoice_differs', $data))
            && !$this->keepsStoredInvoice(data: $data, isNew: $isNew);

        // Rows this save re-points AWAY from. Collected rather than deleted on
        // the spot: the invoice pointer may still be on the delivery row at
        // this point and only settles a few lines below, so a sweep here would
        // read a reference that is about to disappear.
        $superseded = [];

        // Phase B
        $nested = TransactionState::isOpen($db);
        $db->transactionStart(true);

        try {
            if (!parent::save($data)) {
                // parent::save() answers false and sets its own error rather
                // than throwing. Without this the rest of phase B would run on
                // an order that was never written.
                //
                // A refusal keeps its words. A failure (AlfaAdminModel::save()
                // tells the two apart) is logged where it is useful and
                // replaced with a sentence the operator can act on.
                $stopped = $this->getError(null, false);
                Log::add(
                    'Order #' . $orderId . ': the order row was refused: ' . RefusedException::markupOf($stopped),
                    Log::ERROR,
                    'com_alfa.orders',
                );

                if ($stopped instanceof FailedException) {
                    $this->setError(new FailedException(
                        sentence: Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED'),
                        previous: $stopped,
                    ));
                }

                throw new RuntimeException(self::PHASE_B_REFUSED);
            }

            $orderId = $pk > 0 ? $pk : (int) $this->getState($this->getName() . '.id');

            // The customer's details become the order's delivery record (a new one for an order that has none).
            if (!empty($userInfoData)) {
                $currentId = (int) ($data['id_address_delivery'] ?? 0);
                $newId = UserInfoHelper::insertData(
                    // id_user is filter="unset" on edit, so $data never carries it there;
                    // read the customer from the authoritative record, not the form; else
                    // every save runs the guest (userId 0) path. A guest's details that
                    // say exactly what the order's record holds keep that record.
                    userId: (int) ($prevOrder->id_user ?? 0),
                    data: $userInfoData,
                    existingId: $currentId ?: null,
                );

                if ($newId <= 0) {
                    $this->setError(Text::_('COM_ALFA_ERROR_ORDER_ADDRESS_NOT_SAVED'));

                    throw new RuntimeException(self::PHASE_B_REFUSED);
                }

                // insertData snapshots frozen rows: a row referenced by order
                // history is never overwritten: edits land on a NEW row and
                // the order re-points to it.
                if ($newId !== $currentId) {
                    $data['id_address_delivery'] = $newId;
                    $superseded[] = $currentId;

                    $query = $db->getQuery(true)
                        ->update($db->quoteName('#__alfa_orders'))
                        ->set($db->quoteName('id_address_delivery') . ' = ' . $newId)
                        ->where($db->quoteName('id') . ' = ' . $orderId);
                    $db->setQuery($query);
                    $db->execute();
                }
            }

            // The invoice bucket survives validation only when "different
            // details" is ticked, so on a submission that carries the address
            // section its absence is the explicit "invoice to the delivery
            // address" choice: the same contract the checkout uses, and what
            // keeps a de-ticked order from keeping a stale invoice record.
            //
            // A submission that carries neither the section nor invoice_differs
            // made no such choice. Reading its missing bucket as one re-pointed the
            // invoice at the delivery record on every inline note or status change
            // and, for a guest, discarded the separate invoice record for good. The
            // API controller documents the same collapse and restores the pointer
            // around its own saves.
            $previousInvoiceId = (int) ($prevOrder->id_address_invoice ?? 0);

            if ($hasInvoiceChoice) {
                if (
                    !$this->saveInvoiceInfo(
                        orderId: $orderId,
                        data: $data,
                        customerId: (int) ($prevOrder->id_user ?? 0),
                        previousInvoiceId: $previousInvoiceId,
                    )
                ) {
                    $this->setError(Text::_('COM_ALFA_ERROR_ORDER_ADDRESS_NOT_SAVED'));

                    throw new RuntimeException(self::PHASE_B_REFUSED);
                }

                if ((int) ($data['id_address_invoice'] ?? 0) !== $previousInvoiceId) {
                    $superseded[] = $previousInvoiceId;
                }
            }

            // A guest's identity IS the delivery details: a corrected name or
            // email re-derives the order's customer snapshot. An account's
            // snapshot is frozen: the account is the identity.
            $this->refreshGuestSnapshot(
                orderId: $orderId,
                prevOrder: $prevOrder,
                deliveryId: (int) ($data['id_address_delivery'] ?? 0),
            );

            // Inside the transaction on purpose: a save that rolls back must
            // not leave a timeline entry saying it happened.
            $this->logOrderChanges($orderId, $prevOrder, $data, $userInfoData);

            TransactionState::commitLevel($db);
        } catch (Throwable $e) {
            // A failure that ended a caller's transaction is the caller's to hear.
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {
                throw $e;
            }

            if ($e->getMessage() !== self::PHASE_B_REFUSED) {
                // A real fault. The operator gets a sentence, not a driver
                // message; the detail goes where it can be read safely.
                Log::add(
                    'Order #' . (int) $orderId . ': the edit was rolled back: '
                    . ErrorText::of($e) . "\n" . $e->getTraceAsString(),
                    Log::CRITICAL,
                    'com_alfa.orders',
                );

                $this->setError(new FailedException(sentence: Text::_('COM_ALFA_ERROR_ORDER_SAVE_FAILED'), previous: $e));
            }

            return false;
        }

        // Phase D + E
        // Past the commit. The order is whole and correct as it stands, so
        // nothing below may turn this into a failed save.
        if ($targetStatusId !== $oldStatusId) {
            $this->applyStatusChange($orderId, $oldStatusId, $targetStatusId, $customerNote, $notifyCustomer);
        }

        // Phase F
        // Last, and outside the transaction: the replacement rows are already
        // durable, so this is tidying and may never fail a coherent save.
        $this->discardSupersededAddresses($superseded);

        return true;
    }

    /**
     * What a status change did to the order's stock, in the operator's language.
     *
     * One sentence per action, because each says something different: a deduction
     * counts the order lines it fulfilled; a restore returns what the order took out
     * and releases its reservations; a reservation holds the order's lines again. The
     * action's code is never shown. An action the stock policy does not have is not
     * reported: the order is saved either way, and this runs after the commit.
     *
     * @param string $action The stock result's action: 'deducted', 'restored' or 'reserved'.
     * @param int $count The stock result's count: the order lines a deduction fulfilled.
     *
     * @return string|null The message, or null for an action the stock policy does not have.
     *
     * @since  2.1.1
     */
    private static function stockAdjustedMessage(string $action, int $count): ?string
    {
        return match ($action) {
            'deducted' => Text::plural('COM_ALFA_ORDER_STOCK_ADJUSTED_DEDUCTED', $count),
            'restored' => Text::_('COM_ALFA_ORDER_STOCK_ADJUSTED_RESTORED'),
            'reserved' => Text::_('COM_ALFA_ORDER_STOCK_ADJUSTED_RESERVED'),
            default => null,
        };
    }

    /**
     * Say what a status change did to the stock, once it ran: the movement made, or why it was not made (refused
     * for good, waiting for stock other claims reserve, failed and owed, or still to be applied).
     *
     * @param Transition $transition The change, after save() answered true.
     *
     * @since  2.1.4
     */
    protected function reportStockOutcome(Transition $transition): void
    {
        $app = Factory::getApplication();

        $stockResult = $transition->getStockResult();

        if ($stockResult !== null && ($stockResult['action'] ?? 'none') !== 'none') {
            $adjusted = self::stockAdjustedMessage(action: (string) $stockResult['action'], count: (int) $stockResult['count']);

            if ($adjusted !== null) {
                $app->enqueueMessage($adjusted, 'message');
            }
        } elseif ($stockResult === null) {
            // Only reachable now that the transition really ran. A refused
            // effect is not retried: an order line has no stock identity to
            // move against until the operator resolves it, or a stock plugin
            // refused it and staff decide, so the message says that instead of
            // promising an automatic retry. Any other
            // miss is an obligation of this order and is retried until the
            // movement exists; telling the operator to reconcile by hand
            // would invite a double adjustment. A movement that waits for
            // stock other claims reserve names that stock. Each reason is
            // the inventory service's or the drain's own text, escaped here
            // once because the message queue renders HTML.
            $refusal = $transition->getStockRefusal();
            $reserved = $transition->getStockReservedFloor();
            $failure = $transition->getStockFailure();

            $app->enqueueMessage(
                msg:  match (true) {
                    $refusal !== null => Text::sprintf(
                        $transition->stockRefusedByPlugin() ? 'COM_ALFA_ORDER_STOCK_PLUGIN_REFUSED' : 'COM_ALFA_ORDER_STOCK_REFUSED',
                        htmlspecialchars(string: $refusal, flags: ENT_QUOTES, encoding: 'UTF-8'),
                    ),
                    $reserved !== null => Text::sprintf(
                        'COM_ALFA_ORDER_STOCK_RESERVED_ELSEWHERE',
                        htmlspecialchars(string: $reserved, flags: ENT_QUOTES, encoding: 'UTF-8'),
                    ),
                    $failure !== null => Text::sprintf(
                        'COM_ALFA_ORDER_STOCK_NOT_MOVED',
                        htmlspecialchars(string: $failure, flags: ENT_QUOTES, encoding: 'UTF-8'),
                    ),
                    default => Text::_('COM_ALFA_ORDER_STOCK_DEFERRED'),
                },
                type: 'warning',
            );
        }
    }

    /**
     * Move the order, then say what is actually true afterwards.
     *
     * Phase B is committed before this runs, so the order's own details are
     * saved and correct whatever happens here; this can add a warning, never
     * un-save the edit.
     *
     * The old code called Transition, threw the answer away, and then told the
     * operator that a stock movement "is recorded and will be applied
     * automatically". On every refusal that sentence was false: Transition
     * nulls its stock result on entry and no refusal path sets it, so the
     * message fired precisely when nothing had been recorded.
     *
     * What replaces it re-reads the row. A re-read is the only thing that can
     * be honestly reported: it says where the order IS, not who put it there:
     * under concurrency another writer may have reached the same status first,
     * and claiming the credit would be a guess.
     *
     * @param int $orderId The order being moved.
     * @param int $from The status it was in when this save began.
     * @param int $target The status the operator asked for.
     * @param string $customerNote The operator's note to the customer, for the e-mail and the history; '' for none.
     * @param bool|null $notifyCustomer Whether the customer is e-mailed about the change: the operator's choice, or
     *                                  null for the status's own.
     *
     *
     * @since  2.0.0
     */
    protected function applyStatusChange(int $orderId, int $from, int $target, string $customerNote = '', ?bool $notifyCustomer = null): void
    {
        $app = Factory::getApplication();
        $db = $this->getDatabase();

        // What the timeline already holds, so a refusal Transition recorded
        // itself is not written twice.
        $logMark = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COALESCE(MAX(' . $db->quoteName('id') . '), 0)')
                ->from($db->quoteName('#__alfa_order_activity_log'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId),
        )->loadResult();

        // No from(): the row still holds the old status, so Transition reads it
        // under its own lock, writes the new one, and owns the consequences:
        // the same contract every other producer in the tree uses.
        $transition = Transition::for($orderId)->to($target)->force();

        // The operator's note goes into the customer's e-mail and onto the history; the e-mail choice is theirs
        // when they made one, the status's when the submission made none.
        if ($customerNote !== '') {
            $transition->customerNote($customerNote);
        }

        if ($notifyCustomer === true) {
            $transition->tellCustomer();
        } elseif ($notifyCustomer === false) {
            $transition->silentCustomer();
        }

        $threw = false;

        try {
            $moved = $transition->save();
        } catch (Throwable $e) {
            $moved = false;
            $threw = true;

            Log::add(
                'Order #' . $orderId . ': the status transition ' . $from . ' -> ' . $target
                . ' failed after the order itself had been saved: ' . ErrorText::of($e)
                . "\n" . $e->getTraceAsString(),
                Log::CRITICAL,
                'com_alfa.orders',
            );
        }

        if ($moved) {
            $this->reportStockOutcome(transition: $transition);

            // An order moved to a cancelled status keeps its shipments as they are, and no carrier is asked: the ones a
            // carrier may still hold are named.
            $leftOpen = $transition->shipmentsLeftOpen();

            if ($leftOpen !== null) {
                $app->enqueueMessage(htmlspecialchars(StaffWords::read($leftOpen), ENT_QUOTES, 'UTF-8'), 'warning');
            }

            return;
        }

        // The transition did not run. Report the row, not the intention.
        $persisted = self::persistedStatus($orderId);
        $atTarget = $persisted === $target;
        $refusal = $transition->refusal();

        if ($atTarget) {
            $app->enqueueMessage(
                Text::_($threw
                    ? 'COM_ALFA_ORDER_STATUS_REACHED_FOLLOWUP_FAILED'
                    : 'COM_ALFA_ORDER_STATUS_ALREADY_CURRENT'),
                $threw ? 'error' : 'message',
            );
        } else {
            $app->enqueueMessage(
                Text::sprintf(
                    $threw
                        ? 'COM_ALFA_ORDER_STATUS_PROCESSING_FAILED'
                        : 'COM_ALFA_ORDER_STATUS_NOT_CHANGED',
                    htmlspecialchars(OrderStatusHelper::name($persisted), ENT_QUOTES, 'UTF-8'),
                ) . ($refusal === null ? '' : ' ' . htmlspecialchars(StaffWords::alone(StaffWords::read($refusal)), ENT_QUOTES, 'UTF-8')),
                'error',
            );
        }

        // Nothing was refused and nothing failed: the order was already where it
        // was asked to be, so this request has nothing to add to its history.
        if ($atTarget && !$threw) {
            return;
        }

        // The order DID reach the target and the fault came afterwards. Calling
        // that a refusal would put a false record on the timeline: the move
        // happened; what did not finish is the work that follows it.
        if ($atTarget) {
            self::logOrderActivity(
                $orderId,
                'order.status_followup_failed',
                'The order reached status ' . $target . ', but the processing that follows it failed.',
                [
                    'text' => ['key' => 'COM_ALFA_ORDER_HISTORY_STATUS_FOLLOWUP_FAILED', 'args' => [['status' => $target]]],
                    'from' => $from,
                    'to' => $target,
                    'persisted' => $persisted,
                ],
            );

            return;
        }

        // Transition records its own refusal for one of its guards. Only the
        // outcomes it did not put on the timeline are added here.
        $alreadyRecorded = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_order_activity_log'))
                ->where($db->quoteName('id_order') . ' = ' . $orderId)
                ->where($db->quoteName('id') . ' > ' . $logMark)
                ->where($db->quoteName('event') . ' = ' . $db->quote('order.transition_refused')),
        )->loadResult() > 0;

        if ($alreadyRecorded) {
            return;
        }

        self::logOrderActivity(
            $orderId,
            'order.transition_refused',
            $threw
                ? 'The order details were saved; status processing for ' . $from . ' -> ' . $target . ' failed.'
                : 'The order details were saved; the status was not moved ' . $from . ' -> ' . $target . '.',
            [
                'from' => $from,
                'to' => $target,
                'persisted' => $persisted,
                'reason' => NotificationText::pack($refusal ?? NotificationText::of('COM_ALFA_REFUSE_STATUS_LOG')),
                'actor' => 'user:' . (int) $this->getCurrentUser()->id,
            ],
        );
    }

    /**
     * Drop the address rows this save re-pointed away from, when nothing is
     * left holding them.
     *
     * WHY THIS EXISTS. A guest's details are never written over
     * (`UserInfoHelper::insertData()`): details that changed land on a NEW row
     * and the order re-points to it, while details saved as they stand keep
     * their row. The row a correction left behind is then unreachable BY
     * CONSTRUCTION, not by oversight: `getRow()` returns null on its first line
     * for a guest, `getRowsByUser(0)` returns [], and `deleteRow()` gates on
     * `getRow()`, so no surface in the product can ever select it again. It
     * holds a name, a phone number and a postal address, and nothing can reach
     * it to delete it.
     *
     * The product already says what should happen. `deleteRelatedData()` purges
     * the order's `id_user = 0` rows when the order goes. A guest address row
     * lives exactly as long as something points at it; this closes the one
     * path that broke that.
     *
     * What uses a row is said once ({@see UnusedGuestDetails}): a registered
     * customer's superseded row is an entry of their address book and is kept,
     * and so is one another order or a cart names (a renewal draft copies
     * `id_address_delivery` from its origin order).
     *
     * @param int[] $ids Address rows this save re-pointed away from.
     *
     *
     * @since  2.0.0
     */
    private function discardSupersededAddresses(array $ids): void
    {
        try {
            (new UnusedGuestDetails(db: TransactionState::driver(db: $this->getDatabase())))->delete(ids: $ids);
        } catch (Throwable $e) {
            // The order is already saved and correct; a leftover row is
            // untidy, never wrong. Say so instead of failing the save.
            Log::add(
                'Order #' . $this->getState('order.id') . ': the superseded address rows #' . implode(', #', $ids)
                . ' could not be removed - ' . ErrorText::of($e),
                Log::WARNING,
                'com_alfa',
            );
        }
    }

    /**
     * Diff ALL changes from one save and log as a single order.edited event
     *
     * Compares:
     * - Order fields (status, payment method, notes, dates, etc.)
     * - Customer/address info (name, phone, address, etc.)
     *
     * One save = one row in the activity log. The status snapshot columns
     * (id_order_status, status_name) on the log row already capture what
     * status the order is in; no separate status event needed.
     *
     * @param int $orderId Order PK
     * @param object|null $prevOrder Previous order from getItem() (includes user_info)
     * @param array $data New form data
     * @param array $userInfoData New customer/address data (com_alfa fields)
     * @since  1.0.0
     */
    protected function logOrderChanges(int $orderId, ?object $prevOrder, array $data, array $userInfoData = []): void
    {
        if (!$prevOrder) {
            return;
        }

        $changes = [];

        // Order fields
        // id_order_status is deliberately ABSENT: Transition owns the status
        // event ('order.status_changed', one funnel, one row). Diffing it here
        // as well double-logged every admin status change, exactly what
        // this method's docblock promises not to do.
        // id_currency is deliberately ABSENT (currency item): it is write-once
        // and OrderTable::store() refuses a change, so a diff entry for it
        // would document an expectation that can no longer come true.
        $orderFields = [
            'id_address_delivery', 'id_address_invoice',
            'id_payment_method', 'id_shipment_method',
            'customer_note', 'note', 'secure_key',
            'delivery_date',
        ];

        foreach ($orderFields as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            // FK columns: NULL, '' and 0 all mean "no reference"; compare as
            // ints, or a status-only save of an order with a NULL invoice
            // address logs a phantom "Edited: id_address_invoice ''->'0'" row.
            if (str_starts_with($field, 'id_')) {
                $oldId = (int) ($prevOrder->{$field} ?? 0);
                $newId = (int) ($data[$field] ?? 0);

                if ($oldId !== $newId) {
                    $changes[$field] = ['from' => $oldId, 'to' => $newId];
                }

                continue;
            }

            $oldVal = (string) ($prevOrder->{$field} ?? '');
            $newVal = (string) ($data[$field] ?? '');

            if ($oldVal !== $newVal) {
                $changes[$field] = ['from' => $oldVal, 'to' => $newVal];
            }
        }

        // Customer/address fields
        $oldUserInfo = $prevOrder->user_info ?? null;

        if ($oldUserInfo && !empty($userInfoData)) {
            foreach ($userInfoData as $field => $newVal) {
                if ($field === 'id') {
                    continue;
                }

                $oldVal = (string) ($oldUserInfo->{$field} ?? '');
                $newVal = (string) $newVal;

                if ($oldVal !== $newVal) {
                    $changes[$field] = ['from' => $oldVal, 'to' => $newVal];
                }
            }
        }

        // Nothing changed -> no log entry
        if (empty($changes)) {
            return;
        }

        // Build human-readable summary from changed field names
        $summary = 'Edited: ' . implode(', ', array_keys($changes));

        // Inside the edit's transaction: the edit rolls back with its record.
        self::logOrderActivityStrict($orderId, 'order.edited', $summary, $changes);
    }

    /**
     * Change the published state of the selected orders. An order restored from
     * the trash comes back in the status it was trashed in: no status change is
     * made, so nothing else would judge whether that status may still hold it. An
     * order whose status holds a reservation is therefore asked what a move into
     * that status is asked ({@see InventoryBridge::untrashRefusal()}): one with a
     * line that would wait for its stock without a reservation stays in the trash
     * and is named in a warning, and the others are restored; when every order
     * asked stays in the trash, the refusal is the model's error.
     *
     * Only orders the user may change the state of are asked; the others, and
     * every order of a move into the trash, are left to the parent.
     *
     * @param array &$pks The order ids (orders left in the trash are removed in place).
     * @param int $value The published state to set: -2 moves into the trash, any
     *                   other value takes a trashed order out of it.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        $pks = (array) $pks;
        $refusals = [];

        if ((int) $value !== -2) {
            $table = $this->getTable();

            foreach ($pks as $index => $pk) {
                $table->reset();

                if (!$table->load(keys: (int) $pk) || !$this->canEditState(record: $table)) {
                    continue;
                }

                $refusal = InventoryBridge::untrashRefusal(orderId: (int) $pk);

                if ($refusal !== null) {
                    unset($pks[$index]);
                    $refusals[] = Text::sprintf('COM_ALFA_ORDERS_UNTRASH_REFUSED', (int) $pk, $refusal);
                }
            }
        } else {
            // An order whose dispute the bank has not decided stays out of the trash: it is the record of the case.
            foreach ($pks as $index => $pk) {
                $undecided = DisputeLedger::undecidedOf(orderId: (int) $pk);

                if ($undecided !== []) {
                    unset($pks[$index]);
                    $refusals[] = Text::sprintf('COM_ALFA_ORDERS_TRASH_DISPUTE_REFUSED', (int) $pk, '#' . StaffWords::few($undecided, ', #'));
                }
            }
        }

        // With no order left the parent would only say that no row was selected.
        if ($refusals !== [] && !$this->alfaKeepsOut(left: $pks, refusals: $refusals)) {
            return false;
        }

        return parent::publish(pks: $pks, value: $value);
    }

    /**
     * A failed delete of orders, whether a before-delete listener failed or the delete itself inside its transaction:
     * one sentence for staff and for the REST API, the failure's own words in the log.
     *
     * @param Throwable $failure What failed.
     * @param list<int> $pks The orders.
     *
     * @since  3.0.0
     */
    protected function alfaDeleteFailure(Throwable $failure, array $pks): FailedException
    {
        Log::add(
            entry: 'Orders ' . implode(separator: ', ', array: $pks) . ' were not deleted; nothing was changed: ' . ErrorText::of($failure),
            priority: Log::ERROR,
            category: 'com_alfa.orders',
        );

        return new FailedException(sentence: Text::_('COM_ALFA_ERROR_ORDER_DELETE_FAILED'), previous: $failure);
    }

    /**
     * An order that is evidence ({@see OrderEvidence}), or that names no currency, is never deleted: putting it in the
     * trash would not make it deletable.
     *
     * @param int $id The order.
     *
     * @since  3.0.0
     */
    public function keptForGood(int $id): ?DeleteRefusedException
    {
        return OrderEvidence::refusal(orderIds: [$id]) ?? self::withoutCurrency(orderIds: [$id]);
    }

    /**
     * The refusal of a delete of orders among which one names no currency. Deleting asks each payment and shipment
     * plugin about the order's money, and that cannot be said without the order's own currency. An id that names no
     * order is not this refusal's to answer.
     *
     * @param list<int> $orderIds The orders.
     *
     * @return DeleteRefusedException|null Null when each has its currency.
     *
     * @since  3.0.0
     */
    private static function withoutCurrency(array $orderIds): ?DeleteRefusedException
    {
        foreach ($orderIds as $orderId) {
            try {
                OrderCurrency::of(orderId: $orderId);
            } catch (OrderCurrencyException $e) {
                if ($e->orderExists()) {
                    return DeleteRefusedException::of(sentence: ErrorText::of($e));
                }
            }
        }

        return null;
    }

    /**
     * Delete the selected orders, from the trash only. An order that is evidence
     * (a document, a payment that was completed or is authorized, a refund, a
     * dispute, a parcel that left: {@see OrderEvidence}) is never deleted, and
     * one that is not in the trash, as when somebody restored it meanwhile
     * ({@see OrderTrash}), is not either. Each holds back the whole selection:
     * answered before any plugin is asked, and decided again under the order
     * lock. Each order's payment and shipment plugins get
     * the onAdminOrderDelete event; if any plugin vetoes, that order is skipped
     * and said with the plugin's name, and a plugin that throws stops the whole
     * delete. Under the lock the delete is refused when a payment or
     * shipment changed after its plugins were asked. Surviving orders have
     * their related rows removed (deleteRelatedData) before parent::delete runs.
     * A refusal or a failure leaves every selected order as it was and sets the
     * error the operator reads.
     *
     * @param array &$pks The order ids to delete (vetoed ids are removed in place).
     *
     * @return bool True on success.
     *
     * @throws Throwable What ended a caller's transaction, when the orders were deleted inside one.
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        $app = Factory::getApplication();
        $db = $this->alfaDriver();
        $orders = [];

        // The API hands this a SCALAR id (ApiController::delete), while the
        // admin hands it an array. Unnormalised, the scalar made every loop
        // below a no-op and deleteRelatedData()'s array type-hint threw; the
        // throw was swallowed into "return false" and reported as 204.
        $pks = array_values(array_filter(array_map('intval', (array) $pks)));

        // Permission first: the evidence lookup, the plugin vetoes, the stock
        // restore and deleteRelatedData() all run before parent::delete() asks.
        if (!$this->alfaMayDelete(pks: $pks)) {
            return false;
        }

        if ($pks === []) {
            return true;
        }

        // An order that is evidence holds back the whole selection, and the
        // sentence says so when several orders were selected. This early answer
        // spares the payment and shipment plugins a question about an order that
        // will be refused; the check under the order lock decides.
        $selected = \count($pks);
        //
        // Nor is an order deleted that names no currency, or one that is not in
        // the trash: the list deletes from its trash, and an order restored
        // since it was ticked is a live one. The trash is asked about last, so
        // an order that could not be deleted from there either is not first
        // sent there.
        $refused = OrderEvidence::refusal(orderIds: $pks, selected: $selected)
            ?? self::withoutCurrency(orderIds: $pks)
            ?? OrderTrash::refusal(orderIds: $pks, selected: $selected);

        if ($refused !== null) {
            $this->setError(error: $refused);

            return false;
        }

        // A plugin that refuses keeps its order alone; one that throws ends the delete, as a before-delete listener
        // does.
        try {
            foreach ($pks as $pk) {
                // Read as this model stores it (its rows objects), not as a subclass
                // presents it: the API's OrderModel projects payments and shipments
                // into arrays for its answer, which the plugins' vetoes and the
                // method types read here cannot take.
                $orders[$pk] = self::getItem($pk);
            }

            $kept = $this->ordersKeptByPlugins(orders: array_filter($orders));
        } catch (Throwable $e) {
            $this->alfaListenerThrew(thrown: $e, pks: $pks);

            return false;
        }

        $pks = array_values(array_diff($pks, array_keys($kept)));

        // A refused delete is one error, as Joomla's list controllers report a failed delete, and never a success message
        // when nothing was deleted: the refusals are the delete's error when no order is left, else each is said
        // beside the count of the ones deleted. As a refusal of the model's own rule, which the REST delete answers 409
        // with its sentence rather than a bare 500.
        $refusals = array_values(array_unique($kept));

        if ($pks === []) {
            $this->setError(DeleteRefusedException::of(sentence: implode(' ', $refusals)));

            return false;
        }

        foreach ($refusals as $refusal) {
            $app->enqueueMessage(htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'), 'error');
        }

        // The admin delete vetoes, asked here with the plugins', before the
        // transaction and its lock: onAlfaAdminBeforeDelete, then
        // Joomla's onContentBeforeDelete for each order. A veto refuses the
        // whole delete and nothing is written.
        if (!$this->alfaAskBeforeDelete(pks: $pks)) {
            return false;
        }

        // What the plugins were asked about, compared under the lock below.
        $asked = [];

        foreach ($pks as $pk) {
            $asked[$pk] = self::pluginRowFacts(
                payments: $orders[$pk]->payments ?? [],
                shipments: $orders[$pk]->shipments ?? [],
            );
        }

        // Related rows and the order rows must go together: a failure partway
        // through must not leave orphaned items/payments/shipments, or an order
        // with no lines. Wrap both in one transaction. The plugins were asked
        // above, outside it: their logging can create a table, and that
        // commits whatever transaction is open.
        $nested = TransactionState::isOpen($db);
        $db->transactionStart(true);

        try {
            // The orders are locked before anything else is read. Issuing a
            // document, a payment, a refund, a dispute and a parcel lock their
            // order first as well, so the check below sees every one written
            // before this point, and one that comes later waits for this delete
            // and then finds no order.
            $db->setQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_orders')
                . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $pks)) . ')'
                . ' ORDER BY ' . $db->quoteName('id') . ' FOR UPDATE',
            )->loadColumn();

            // A restore waits for this lock too, or was before it and is seen.
            $refused = OrderEvidence::refusal(orderIds: $pks, selected: $selected, locked: true)
                ?? OrderTrash::refusal(orderIds: $pks, selected: $selected, locked: true);

            if ($refused !== null) {
                TransactionState::rollBackLevel($db);
                $this->setError(error: $refused);

                return false;
            }

            // A payment or shipment written or changed since its plugin was
            // asked was never put to that plugin, so its answer no longer holds.
            if ($this->lockedPluginRowFacts(pks: $pks) !== $asked) {
                TransactionState::rollBackLevel($db);
                $this->setError(error: DeleteRefusedException::of(sentence: Text::_('COM_ALFA_ERROR_ORDER_DELETE_CHANGED')));

                return false;
            }

            // INVENTORY RECONCILIATION: deducted stock returns and active
            // reservations release THROUGH the kernel (ledger-written,
            // idempotent by source identity) before the order rows vanish:
            // a deleted order must never keep quantities deducted or
            // reserved_quantity inflated.
            foreach ($pks as $pk) {
                InventoryBridge::restoreOrder((int) $pk);
            }

            $this->deleteRelatedData($pks);

            // The vetoes were asked above; the after-events are heard once the
            // delete has committed.
            $this->alfaDeleteAsked = true;

            if (!parent::delete($pks)) {
                TransactionState::rollBackLevel($db);

                return false;
            }

            TransactionState::commitLevel($db);
        } catch (Throwable $e) {
            // A failure that ended a caller's transaction is the caller's to hear.
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {
                throw $e;
            }

            $this->setError(error: $this->alfaDeleteFailure(failure: $e, pks: $pks));

            return false;
        }

        return true;
    }

    /**
     * The payment and shipment rows a delete's plugins judge, one line per row.
     *
     * A plugin decides on a row's method, type and status, so a change in any
     * of them, or a row that came or went, is a change.
     *
     * @param iterable $payments The order's payment rows.
     * @param iterable $shipments The order's shipment rows.
     *
     * @return string[] Sorted, so two readings of unchanged rows are equal.
     *
     * @since  2.0.0
     */
    private static function pluginRowFacts(iterable $payments, iterable $shipments): array
    {
        $facts = [];

        foreach ($payments as $payment) {
            $facts[] = 'payment ' . (int) $payment->id . ' ' . (string) $payment->payment_method_type
                . ' ' . (string) $payment->payment_type . ' ' . (string) $payment->transaction_status;
        }

        foreach ($shipments as $shipment) {
            $facts[] = 'shipment ' . (int) $shipment->id . ' ' . (string) $shipment->shipment_method_type
                . ' ' . (string) $shipment->status;
        }

        sort($facts);

        return $facts;
    }

    /**
     * The payment and shipment rows of the orders being deleted, read under
     * the orders' lock and locked themselves.
     *
     * The rows are read with a lock of their own, so the reading is the
     * committed one whether or not the row's writer took the order's lock, and
     * a later write to them waits for the delete.
     *
     * @param int[] $pks The order ids, locked by the caller.
     *
     * @return array<int, string[]> Per order id, as pluginRowFacts() states them.
     *
     * @since  2.0.0
     */
    private function lockedPluginRowFacts(array $pks): array
    {
        $db = $this->getDatabase();
        $list = implode(separator: ',', array: array_map('intval', $pks));
        $found = [];

        foreach ($pks as $pk) {
            $found[$pk] = ['payments' => [], 'shipments' => []];
        }

        $payments = $db->setQuery(
            query: 'SELECT ' . implode(separator: ', ', array: $db->quoteName(['id', 'id_order', 'payment_method_type', 'payment_type', 'transaction_status']))
            . ' FROM ' . $db->quoteName('#__alfa_order_payments')
            . ' WHERE ' . $db->quoteName('id_order') . ' IN (' . $list . ')'
            . ' ORDER BY ' . $db->quoteName('id') . ' FOR UPDATE',
        )->loadObjectList() ?: [];

        foreach ($payments as $payment) {
            $found[(int) $payment->id_order]['payments'][] = $payment;
        }

        $shipments = $db->setQuery(
            query: 'SELECT ' . implode(separator: ', ', array: $db->quoteName(['id', 'id_order', 'shipment_method_type', 'status']))
            . ' FROM ' . $db->quoteName('#__alfa_order_shipments')
            . ' WHERE ' . $db->quoteName('id_order') . ' IN (' . $list . ')'
            . ' ORDER BY ' . $db->quoteName('id') . ' FOR UPDATE',
        )->loadObjectList() ?: [];

        foreach ($shipments as $shipment) {
            $found[(int) $shipment->id_order]['shipments'][] = $shipment;
        }

        return array_map(
            static fn (array $rows): array => self::pluginRowFacts(payments: $rows['payments'], shipments: $rows['shipments']),
            $found,
        );
    }

    /**
     * The documents that carry one order line, by number.
     *
     * Drafts count: a draft already holds its number in the series.
     *
     * @param int $orderItemId The order line id.
     *
     * @return string[] Human-readable document identifiers, empty when clear.
     *
     * @since  2.0.0
     */
    private function documentsWithLine(int $orderItemId): array
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('DISTINCT ' . $db->quoteName('d.id') . ', ' . $db->quoteName('d.number_formatted'))
            ->from($db->quoteName('#__alfa_document_items', 'di'))
            ->join('INNER', $db->quoteName('#__alfa_documents', 'd'), $db->quoteName('d.id') . ' = ' . $db->quoteName('di.id_document'))
            ->where($db->quoteName('di.id_order_item') . ' = ' . (int) $orderItemId)
            ->order($db->quoteName('d.id') . ' ASC');

        $rows = $db->setQuery(query: $query)->loadObjectList() ?: [];

        return array_map(
            static fn (object $row): string => (string) $row->number_formatted !== ''
                ? (string) $row->number_formatted
                : '#' . (int) $row->id,
            $rows,
        );
    }

    /**
     * Remove all rows belonging to the given orders: items, payments, shipments,
     * activity log, and the guest (id_user = 0) delivery/invoice user_info records.
     * No document, no money that moved and no dispute is among them, and
     * the customer's credit holds nothing for them: the caller holds the
     * orders' lock and has refused every order that is evidence
     * ({@see OrderEvidence}).
     *
     * @param array $pks The order ids whose related data should be deleted.
     *
     * @since  1.0.0
     */
    protected function deleteRelatedData(array $pks): void
    {
        $db = $this->getDatabase();

        // Per-line children first: their keys are the order item ids, so
        // they must be collected before the lines vanish.
        $lineIdsQuery = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__alfa_order_items'))
            ->whereIn('id_order', $pks);
        $lineIds = array_map('intval', $db->setQuery($lineIdsQuery)->loadColumn() ?: []);

        if ($lineIds !== []) {
            foreach (['#__alfa_order_item_fields' => 'id_order_item'] as $table => $column) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($table))
                        ->whereIn($column, $lineIds),
                )->execute();
            }
        }

        // Order-keyed children: rule/contribution freezes, download
        // entitlements (a deleted order must never keep serving files:
        // serving matches entitlement rows), payment gateway logs.
        foreach ([
            '#__alfa_order_cart_rule',
            '#__alfa_order_contributions',
            '#__alfa_order_downloads',
            '#__alfa_order_shipment_items',
            '#__alfa_payments_standard_logs',
        ] as $table) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName($table))
                    ->whereIn('id_order', $pks),
            )->execute();
        }

        // Delete order items
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_order_items'))
            ->whereIn('id_order', $pks);
        $db->setQuery($query);
        $db->execute();

        // The kept outcomes of the provider refund reports of these orders' payments.
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_refund_report_outcomes'))
            ->whereIn('id_order', $pks);
        $db->setQuery($query);
        $db->execute();

        // Delete payments
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_order_payments'))
            ->whereIn('id_order', $pks);
        $db->setQuery($query);
        $db->execute();

        // Delete shipments
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_order_shipments'))
            ->whereIn('id_order', $pks);
        $db->setQuery($query);
        $db->execute();

        // Delete activity log
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_order_activity_log'))
            ->whereIn('id_order', $pks);
        $db->setQuery($query);
        $db->execute();

        // The details a guest gave, unless another order or a cart names them too (a renewal's).
        $details = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id_address_delivery', 'id_address_invoice']))
                ->from($db->quoteName('#__alfa_orders'))
                ->whereIn($db->quoteName('id'), $pks),
        )->loadRowList() ?: [];
        (new UnusedGuestDetails(db: TransactionState::driver(db: $db)))->delete(ids: array_merge(...$details), besideOrders: $pks);
    }

    // PREFILL DATA: For AJAX partial updates
    //
    // When updating an order via AJAX (e.g. status change from list view),
    // only the changed field(s) are sent. But save() needs a COMPLETE
    // record because $table->bind($data) overwrites everything.
    //
    // prefillData() loads the full current row from the Table object,
    // then overlays only the fields you sent. Result: save() gets
    // a complete record and all its logic fires correctly.
    //
    // We use Table (not getItem) because:
    //   - Table is lightweight: 1 query, raw columns only
    //   - getItem loads items, payments, shipments, Money objects, history
    //   - For a status change we just need the orders row, not the universe

    /**
     * Columns the RAW/inline order-update paths may write.
     *
     * The inline list dropdown and any JSON body reach save() without the
     * form pipeline, so nothing else strips columns; before this allowlist a
     * client with order edit rights could write ANY #__alfa_orders column (secure_key,
     * created_by, id_user, ...) through order.updateOrder. The fat admin form
     * keeps its own richer field set; THIS list is only for raw bodies.
     *
     * @since 2.0.0
     */
    public const INLINE_EDITABLE_COLUMNS = ['id_order_status', 'note', 'customer_note'];

    /**
     * The permission that moving an order between statuses requires.
     *
     * Not alfa.orders.edit. Editing an order's notes and its addresses is ordinary
     * order data; moving it between statuses runs stock movements, issues a
     * fiscal document against a gapless series, emails the customer and
     * dispatches onOrderStatusChange to every listening plugin. The orders list
     * has always said so: it renders a read-only badge and not a select when
     * this action is absent (tmpl/orders/default.php:60, 385), but only the
     * screen enforced it, so a request that did not come from that screen was
     * never asked.
     *
     * @since  2.0.0
     */
    public const STATUS_CHANGE_ACTION = 'alfa.orders.edit.state';

    /**
     * Marks a phase-B abort that has already explained itself.
     *
     * Some of phase B answers false instead of throwing. Those cases still
     * have to unwind to the rollback, so they raise this, and the handler
     * knows not to overwrite the error the caller already set, nor to log a
     * fault where there was none.
     *
     * @since  2.0.0
     */
    private const PHASE_B_REFUSED = 'com_alfa.order.phase_b_refused';

    /**
     * Whether the current actor may move an order between statuses.
     *
     * Fails closed: no identity is not permission, so a context without a user
     * (a task, a CLI run) cannot move an order through this model. The paths
     * that legitimately move orders without an operator (the payment and
     * shipment ledgers, the renewals engine) build a Transition directly and
     * never pass through here.
     *
     * @return bool True when the actor holds STATUS_CHANGE_ACTION on com_alfa.
     *
     * @since  2.0.0
     */
    public static function mayChangeStatus(): bool
    {
        $user = Factory::getApplication()->getIdentity();

        // STATUS_CHANGE_ACTION names alfa.orders.edit.state; asked through the one Alfa check.
        return $user !== null && AlfaHelper::can(section: 'orders', action: 'edit.state', user: $user);
    }

    /**
     * The status an order is actually in, read straight from the row.
     *
     * Deliberately not getItem(): the question is one column, and the caller
     * asking it has not been authorised yet.
     *
     * @param int $orderId Order PK.
     *
     * @return int The persisted status id, or 0 when the order does not exist.
     *
     * @since  2.0.0
     */
    public static function persistedStatus(int $orderId): int
    {
        if ($orderId <= 0) {
            return 0;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)
            ->select($db->quoteName('id_order_status'))
            ->from($db->quoteName('#__alfa_orders'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $orderId, ParameterType::INTEGER);

        return (int) $db->setQuery($query)->loadResult();
    }

    /**
     * Reduce a raw (non-form) order payload to the inline-editable columns.
     *
     * Dropped keys are logged so a tampered request is visible, never silent.
     *
     * @param array $data Raw payload.
     *
     * @return array Only the allowlisted keys.
     *
     * @since 2.0.0
     */
    public static function filterInlineOrderData(array $data): array
    {
        $allowed = array_intersect_key($data, array_flip(self::INLINE_EDITABLE_COLUMNS));
        $dropped = array_diff_key($data, $allowed);

        if ($dropped !== []) {
            Log::add(
                'Inline order update dropped non-allowlisted columns: ' . implode(', ', array_keys($dropped)),
                Log::WARNING,
                'com_alfa.orders',
            );
        }

        return $allowed;
    }

    public function prefillData(int $recordKey, array $data = []): array
    {
        if ($recordKey <= 0) {
            return $data;
        }

        $table = $this->getTable();

        if (!$table->load($recordKey)) {
            return $data;
        }

        // Get all table columns and their current values
        $fields = $table->getFields();

        foreach ($fields as $field) {
            $fieldName = $field->Field;

            // Don't overwrite fields that the caller explicitly set
            if (array_key_exists($fieldName, $data)) {
                continue;
            }

            // Fill from current DB values
            $data[$fieldName] = $table->{$fieldName};
        }

        return $data;
    }

    // Reusable helpers
    //
    // Shared utilities used across payments, shipments, items, and orders.
    // Every method here exists to eliminate duplication.

    /**
     * Wrap a raw database value as a Money object
     *
     * Null-safe: treats null/empty as zero.
     *
     * @param mixed $value Raw DB value (string, float, null)
     * @param Currency $currency Currency for the Money object
     * @since  1.0.0
     */
    protected function toMoney(mixed $value, Currency $currency): Money
    {
        return Money::of($value ?? 0, $currency);
    }

    /**
     * The money columns of a row as stored, as exact decimal texts at the order currency's decimal places.
     *
     * Only a stored figure is written so: a refused Save's draft, bound over the row, is shown as it was typed (the
     * popup's field prints the text it is bound with).
     *
     * @param object $row A row as loaded, before its columns become Money.
     * @param string[] $columns The money columns.
     * @param Currency $currency The order's currency, at the scale the order keeps.
     *
     * @return array<string, string> Column => its figure (e.g. '19.40', or '5.004' when finer than the money); a column
     *                               that states none is left out.
     *
     * @since  2.0.0
     */
    private function storedFigures(object $row, array $columns, Currency $currency): array
    {
        $figures = [];

        foreach ($columns as $column) {
            if (isset($row->{$column}) && \is_string($row->{$column})) {
                $figures[$column] = self::figureAtScale(figure: ExactAmount::of($row->{$column})->text(), scale: $currency->getDecimalPlaces());
            }
        }

        return $figures;
    }

    /**
     * A figure with at least the given decimal places, never rounded: zeros are added, no digit is dropped. 19.4 is
     * 19.40 at two places; 5.004 stays 5.004 (finer than the money: shown as it is, for the rule to refuse on Save).
     *
     * @param string $figure A plain decimal in its normal form (ExactAmount::text()).
     * @param int $scale The decimal places.
     *
     * @return string The figure at the scale.
     *
     * @since  2.1.1
     */
    private static function figureAtScale(string $figure, int $scale): string
    {
        $point = strpos($figure, '.');
        $places = $point === false ? 0 : \strlen($figure) - $point - 1;

        if ($places >= $scale) {
            return $figure;
        }

        return ($point === false ? $figure . '.' : $figure) . str_repeat('0', $scale - $places);
    }

    /**
     * Convert an object (with possible Money values) to a flat array for form binding
     *
     * Forms expect scalar values: Money objects cause empty fields. A Money
     * is handed over as its exact decimal text, never a float (a float prints
     * fourteen digits, and a form saves back what it shows); a column the row
     * kept as stored (stored_figures) is handed over as stored.
     *
     * Used by: getPaymentForm(), getShipmentForm(), getOrderItemForm()
     *
     * @param object $data Object from getPaymentData(), getShipmentData(), etc.
     * @return array Flat array safe for Form::bind()
     * @since  1.0.0
     */
    protected function objectToFormData(object $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if ($key === 'stored_figures') {
                continue;
            }

            if ($value instanceof Money) {
                $result[$key] = ExactAmount::ofMoney($value)->text();
            } elseif (is_object($value)) {
                // Skip nested objects (params, currency, etc.): forms don't bind them
                continue;
            } else {
                $result[$key] = $value;
            }
        }

        foreach ((array) ($data->stored_figures ?? []) as $key => $figure) {
            $result[$key] = $figure;
        }

        return $result;
    }

    /**
     * Save an associative array to a database table
     *
     * Queries actual table columns and strips unknown keys; prevents
     * "Unknown column" errors when form data has extra fields.
     * Uses INSERT for new rows, UPDATE for existing.
     *
     * @param array &$data Form data (by ref, PK is set on insert)
     * @param string $tableName Full table name with #__ prefix
     * @param string $pkColumn Primary key column name
     * @since  1.0.0
     */
    protected function saveDataOnTable(&$data, $tableName, $pkColumn = 'id'): bool
    {
        $db = $this->getDatabase();

        // Filter to actual DB columns; prevents "Unknown column" errors
        $tableColumns = $db->getTableColumns($tableName);
        $filteredData = array_intersect_key($data, $tableColumns);

        if (empty($filteredData)) {
            Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_ERROR_NO_VALID_COLUMNS'), 'error');
            return false;
        }

        $isNew = empty($filteredData[$pkColumn]) || (int) $filteredData[$pkColumn] === 0;

        try {
            if ($isNew) {
                unset($filteredData[$pkColumn]);
                $obj = (object) $filteredData;
                $db->insertObject($tableName, $obj, $pkColumn);
                $data[$pkColumn] = $obj->{$pkColumn} ?? $db->insertid();
            } else {
                $obj = (object) $filteredData;
                $db->updateObject($tableName, $obj, $pkColumn);
                $data[$pkColumn] = $filteredData[$pkColumn];
            }
        } catch (Exception $e) {
            Factory::getApplication()->enqueueMessage(ErrorText::of($e), 'error');
            return false;
        }

        return true;
    }

    /**
     * Delete a single row from a table by PK
     *
     * @param string $tableName Full table name with #__ prefix
     * @param int $id Row PK value
     * @param string $pkColumn Primary key column name
     * @since  1.0.0
     */
    protected function deleteTableEntry($tableName, $id, $pkColumn = 'id'): bool
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName($tableName))
            ->where($db->quoteName($pkColumn) . ' = ' . intval($id));

        try {
            $db->setQuery($query);
            $db->execute();
        } catch (Exception $e) {
            Factory::getApplication()->enqueueMessage(ErrorText::of($e), 'error');
            return false;
        }

        return true;
    }

    // ORDER ACTIVITY LOG (Unified Event System)
    //
    // Single table: #__alfa_order_activity_log
    // ONE timeline for everything that happens to an order.
    //
    // Event format: "entity.action"
    //
    // Who writes what (one funnel per event, no double-logging):
    //   order.created         OrderCreator (the placement funnel; admin "new
    //                         order" goes through it too)
    //   order.edited          this model's save diff, NEVER re-records
    //                         id_order_status (Transition owns that)
    //   order.status_changed  Service\Order\Transition, exactly once
    //   item.added/edited/deleted  this model's item CRUD, logged inside the
    //                         item transaction; context carries
    //                         totals_before/totals_after snapshots
    //   payment.added/edited/deleted  PaymentLedger; a refund row lands as
    //                         payment.refunded, never as payment.added
    //   payment.refund_reversed / payment.charged_back / payment.chargeback_reversed
    //                         PaymentLedger's verbs
    //   shipment.added/edited/deleted  shipment CRUD
    //
    // Plugins write (gateway/carrier events):
    //   payment.captured, payment.failed
    //   shipment.tracking_updated, shipment.delivered
    //
    // The History tab says core's own events in the reader's language, from the event and its context
    // (OrderHistoryHelper::line(), where a new event of core gets its line too); a plugin's event shows its summary
    // as stored, so a plugin writes it as staff should read it.
    //
    // Plugin usage (public static, callable from anywhere):
    //   OrderModel::logOrderActivity($orderId, 'payment.captured', 'Gateway captured €50', [
    //       'transaction_id' => 'ch_3MqBE2...', 'gateway' => 'mygateway', 'amount' => 50.00
    //   ], $paymentId);
    //
    // Status snapshot on EVERY row: always know the order state
    // when an event happened.

    /**
     * Record an activity entry, or fail loudly.
     *
     * The strict sibling of {@see logOrderActivity}: it lets a write failure
     * propagate so a caller whose mutation is still open can roll back. Use
     * it inside a transaction: an item edit that commits without its history
     * entry leaves a changed order nobody can account for. Anywhere the
     * mutation has already happened (a gateway callback, a status change
     * whose side effects ran) use the best-effort method instead: undoing is
     * not on the table there, and throwing would only lose more.
     *
     * @api DURABLE: writes the entry or throws, so a caller whose own write is still open rolls back with it.
     *
     * @param int $orderId Order PK.
     * @param string $event Dot-notation event.
     * @param string $summary Human-readable summary.
     * @param array|null $context Structured data.
     * @param int|null $entityId Related entity PK.
     * @param int|null $actorId The acting user, stated by the caller: 0 = System;
     *                          null = the current identity.
     * @param bool $refuseOversize Refuse a context above ACTIVITY_CONTEXT_MAX_BYTES
     *                             instead of storing it truncated.
     * @param bool $byHand A payment or parcel a person wrote, told to the listeners
     *                     ({@see OrderActivityEvent::byHand()}).
     *
     *
     * @throws Throwable When the entry cannot be written.
     *
     * @since  2.0.0
     */
    public static function logOrderActivityStrict(
        int $orderId,
        string $event,
        string $summary,
        ?array $context = null,
        ?int $entityId = null,
        ?int $actorId = null,
        bool $refuseOversize = false,
        bool $byHand = false,
    ): void {
        $failure = null;

        self::writeActivity($orderId, $event, $summary, $context, $entityId, $failure, actorId: $actorId, refuseOversize: $refuseOversize, byHand: $byHand);

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * The most context an activity row stores: the column is TEXT (64 KB).
     *
     * @since  2.0.0
     */
    private const ACTIVITY_CONTEXT_MAX_BYTES = 60000;

    /**
     * Write one activity row; a failure is handed back in $failure, never thrown.
     *
     * @param int $orderId Order PK.
     * @param string $event Dot-notation event.
     * @param string $summary Human-readable summary.
     * @param array|null $context Structured data.
     * @param int|null $entityId Related entity PK.
     * @param Throwable|null $failure Set to what stopped the write.
     * @param int|null $actorId The acting user; 0 = System; null = the current identity.
     * @param bool $refuseOversize Refuse an oversize context instead of truncating it.
     * @param bool $byHand A payment or parcel a person wrote, told to the listeners.
     *
     * @return int|null The new row's id; null when nothing was written.
     *
     * @since  2.0.0
     */
    private static function writeActivity(
        int $orderId,
        string $event,
        string $summary,
        ?array $context,
        ?int $entityId,
        ?Throwable &$failure,
        ?int $actorId = null,
        bool $refuseOversize = false,
        bool $byHand = false,
    ): ?int {
        try {
            $db = Factory::getContainer()->get('DatabaseDriver');
            $user = null;
            $actorName = 'System';

            if ($actorId === null) {
                // The identity is decoration on an audit row: a context without an
                // application (CLI, a task run) must not cost the record, still
                // less roll back the mutation it belongs to.
                try {
                    $user = Factory::getApplication()->getIdentity();
                } catch (Throwable $e) {
                    $user = null;
                }
            } elseif ($actorId !== 0) {
                // An actor the caller states is the record's author
                // and it must be a user.
                $actor = Factory::getContainer()->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById($actorId);

                if ((int) $actor->id !== $actorId) {
                    throw new RuntimeException("activity actor #{$actorId} is not a user.");
                }

                $actorName = (string) $actor->name;
            }

            // Get current order status for snapshot. The status name is resolved
            // in the active language from the per-language tables (aliased `name`).
            $statusQuery = $db->getQuery(true)
                ->select('o.id_order_status')
                ->from('#__alfa_orders AS o')
                ->join('LEFT', '#__alfa_orders_statuses AS s ON s.id = o.id_order_status')
                ->where('o.id = ' . intval($orderId));

            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $statusQuery,
                mainAlias:         's',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_orders_statuses',
                langPrimaryColumn: 'id_orderstatus',
                fields:            ['name'],
            );

            $db->setQuery($statusQuery);
            $status = $db->loadObject();

            $log = new stdClass();
            $log->id_order = $orderId;
            $log->id_employee = $actorId ?? ($user->id ?? 0);
            // Every snapshot column is bounded; a long customer name, status
            // name or event must never be the reason an order cannot be
            // saved. summary is cut below.
            // No identity (a guest placing, a CLI run): the event's own actor,
            // so a guest's placement reads as the customer, not "System".
            $log->employee_name = mb_substr(
                $actorId !== null ? $actorName : (string) ($user->name ?? ($context['actor_name'] ?? 'System')),
                0,
                100,
            );
            $log->event = mb_substr($event, 0, 64);
            $log->id_order_status = $status->id_order_status ?? null;
            $log->status_name = mb_substr((string) ($status->name ?? ''), 0, 100);
            $log->entity_id = $entityId;
            $log->summary = mb_substr($summary, 0, 500);
            // context is TEXT (64KB). An unusually large payload must not be
            // the reason a mutation rolls back, so it is bounded here and the
            // truncation is recorded rather than hidden.
            // INVALID_UTF8_SUBSTITUTE: a gateway payload with a stray byte
            // would otherwise make json_encode return false and store an empty
            // context: the structured half of the record lost without a word.
            $encoded = $context
                ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)
                : null;

            if ($encoded === false) {
                $encoded = json_encode(['unencodable' => true, 'keys' => array_slice(array_keys($context), 0, 50)]);
            }

            if ($encoded !== null && $encoded !== false && strlen($encoded) > self::ACTIVITY_CONTEXT_MAX_BYTES) {
                // A record that must survive whole is refused, not truncated:
                // nothing is stored, and a strict caller rolls back with it.
                if ($refuseOversize) {
                    throw new RuntimeException(
                        "the activity record {$event} is " . \strlen($encoded) . ' bytes; at most '
                        . self::ACTIVITY_CONTEXT_MAX_BYTES . ' are stored, so it is refused rather than truncated.',
                    );
                }

                $encoded = json_encode([
                    'truncated' => true,
                    'original_bytes' => strlen($encoded),
                    'keys' => array_slice(array_keys($context), 0, 50),
                ], JSON_UNESCAPED_UNICODE);
            }

            $log->context = $encoded;
            $log->created = Factory::getDate('now', 'UTC')->toSql();

            $db->insertObject('#__alfa_order_activity_log', $log, 'id');
            self::tellActivity(orderId: $orderId, event: $event, actorId: (int) $log->id_employee, context: $context ?? [], entityId: (int) $entityId, byHand: $byHand);

            return (int) $log->id;
        } catch (Throwable $e) {
            $failure = $e;

            return null;
        }
    }

    /**
     * Tell the listeners of onAlfaOrderActivity an entry of the timeline, once the write it belongs to has committed
     * ({@see OrderActivityEvent}). The entry stands whatever a listener does: a failure is logged.
     *
     * @param int $orderId Order PK.
     * @param string $event Dot-notation event.
     * @param int $actorId The acting user, 0 for the system.
     * @param array $context The entry's structured data.
     * @param int $entityId The line, payment or parcel it is about, 0 for the order itself.
     * @param bool $byHand Whether a person wrote the payment or parcel.
     *
     * @since  3.0.0
     */
    private static function tellActivity(int $orderId, string $event, int $actorId, array $context, int $entityId, bool $byHand): void
    {
        try {
            $plugins = AlfaPluginHelper::get();
            $plugins->importGroup('alfa');

            if (!$plugins->hasListeners(OrderActivityEvent::NAME)) {
                return;
            }

            PostCommit::defer(
                db: TransactionState::driver(db: Factory::getContainer()->get('DatabaseDriver')),
                label: OrderActivityEvent::NAME . ' of order #' . $orderId,
                work: static function () use ($plugins, $orderId, $event, $actorId, $context, $entityId, $byHand): void {
                    $plugins->dispatchIsolated(new OrderActivityEvent(OrderActivityEvent::NAME, [
                        'orderId' => $orderId, 'activity' => $event, 'actorId' => $actorId, 'facts' => $context,
                        'entityId' => $entityId, 'byHand' => $byHand,
                    ]));
                },
            );
        } catch (Throwable $e) {
            Log::add(OrderActivityEvent::NAME . ' of order #' . $orderId . ' was not told: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.orders');
        }
    }

    /**
     * Record an activity entry; never break the operation that caused it.
     *
     * The mutation this describes has already happened: a gateway callback,
     * a status change whose side effects ran, stock that already moved, so
     * the write cannot be undone and must not throw. A missing audit record
     * is still never a warning: it is logged CRITICAL and raised as a backend
     * notification, because a timeline with a hole in it is a thing an
     * operator has to know about. The notification stays until staff dismiss
     * it, and a later lost record raises it again, unread (a
     * later record does not retract it, as the timeline stays incomplete).
     * The one failure that does reach the caller is one that ended the
     * caller's transaction (a deadlock): its work is gone with it and must not
     * go on writing outside any transaction.
     *
     * Callers whose mutation is still open (inside a transaction) must use
     * {@see logOrderActivityStrict} instead, so the mutation rolls back with
     * its record.
     *
     * @api BEST EFFORT: answers the entry's id or null; a lost entry is logged CRITICAL and raised as a notification,
     *      and only a failure that ended the caller's transaction is thrown.
     *
     * @param int $orderId Order PK.
     * @param string $event Dot-notation event.
     * @param string $summary Human-readable summary.
     * @param array|null $context Structured data.
     * @param int|null $entityId Related entity PK.
     * @param int|null $actorId The acting user; 0 = System; null = the current identity.
     * @param bool $byHand A payment or parcel a person wrote, told to the listeners
     *                     ({@see OrderActivityEvent::byHand()}).
     *
     * @return int|null The record's id; null when it could not be written.
     *
     * @since  1.0.0
     */
    public static function logOrderActivity(
        int $orderId,
        string $event,
        string $summary,
        ?array $context = null,
        ?int $entityId = null,
        ?int $actorId = null,
        bool $byHand = false,
    ): ?int {
        $failure = null;

        $recordId = self::writeActivity($orderId, $event, $summary, $context, $entityId, $failure, actorId: $actorId, byHand: $byHand);

        if ($failure === null) {
            return $recordId;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        if (TransactionState::endedBy(db: $db, failure: $failure)) {
            throw $failure;
        }

        Log::add(
            'Activity log failed for order ' . $orderId . ' (' . $event . '): ' . ErrorText::of($failure),
            Log::CRITICAL,
            'com_alfa.orders',
        );

        try {
            NotificationHelper::push(
                'orders.activitylog.' . $orderId,
                NotificationText::of('COM_ALFA_NOTIFY_ACTIVITY_LOST_TITLE', $orderId),
                [
                    'severity' => 'danger',
                    'group' => NotificationHelper::GROUP_ORDERS,
                    'message' => NotificationText::of('COM_ALFA_NOTIFY_ACTIVITY_LOST_MSG'),
                    'url' => 'index.php?option=com_alfa&task=order.edit&id=' . $orderId,
                    // Seen by who may view orders; linked only for who may open the edit screen.
                    'view' => ['action' => 'alfa.orders.view', 'asset' => 'com_alfa'],
                    'link' => ['action' => 'alfa.orders.edit', 'asset' => 'com_alfa'],
                    // Each lost record raises it again, unread, even when staff dismissed it before.
                    'constant' => true,
                ],
            );
        } catch (Throwable $e) {
            // The notifier is itself best-effort; the CRITICAL above stands. A failure that ended the caller's
            // transaction reaches the caller, whose work is gone with it.
            if (TransactionState::endedBy(db: $db, failure: $e)) {
                throw $e;
            }
        }

        return null;
    }

    /**
     * Get activity log entries for an order, newest first.
     *
     * `created` holds whole seconds, so entries of one second are ordered by
     * their id, the order they were written in.
     *
     * @param int $orderId Order ID
     * @param string $eventFilter Filter by event prefix: 'item', 'payment', 'status', '' = all
     * @param int $limit Max entries: by default the display limit of the order's history,
     *                   {@see self::HISTORY_SHOWN}, whose total countOrderActivity() gives
     * @since  1.0.0
     */
    public function getOrderActivityLog(int $orderId, string $eventFilter = '', int $limit = self::HISTORY_SHOWN): array
    {
        $db = $this->getDatabase();

        $query = $db->getQuery(true)
            ->select('*')
            ->from('#__alfa_order_activity_log')
            ->where('id_order = ' . intval($orderId))
            ->order(['created DESC', 'id DESC']);

        if (!empty($eventFilter)) {
            $query->where('event LIKE ' . $db->quote($eventFilter . '.%'));
        }

        $query->setLimit($limit);
        $db->setQuery($query);

        try {
            return $db->loadObjectList() ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * The history entries of the given events for an order, newest first, all of them: no display limit, for a reader
     * that wants every entry of those events and not the screen's newest few.
     *
     * @param int $orderId The order.
     * @param string[] $events Exact event names, for example order.status_changed.
     *
     * @since  3.0.0
     */
    public function getOrderActivityByEvents(int $orderId, array $events): array
    {
        if ($events === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('*')
            ->from($db->quoteName('#__alfa_order_activity_log'))
            ->where($db->quoteName('id_order') . ' = :order')
            ->whereIn($db->quoteName('event'), $events, ParameterType::STRING)
            ->order(['created DESC', 'id DESC'])
            ->bind(':order', $orderId, ParameterType::INTEGER);

        try {
            return $db->setQuery($query)->loadObjectList() ?: [];
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * How many history entries an order has: the total the order screen's newest {@see self::HISTORY_SHOWN} are of, so
     * the screen says when it shows fewer than the order has.
     *
     * @param int $orderId The order.
     *
     * @since  3.0.0
     */
    public function countOrderActivity(int $orderId): int
    {
        $db = $this->getDatabase();

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_order_activity_log'))
                ->where($db->quoteName('id_order') . ' = :order')
                ->bind(':order', $orderId, ParameterType::INTEGER),
        )->loadResult();
    }

    /**
     * Populate the model state, additionally seeding the record id from the
     * `id_order` request variable when present.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function populateState()
    {
        parent::populateState();

        $input = Factory::getApplication()->getInput();
        $id_order = RequestScalar::read($input, 'id_order', null, 'string');

        if ($id_order !== null) {
            $this->setState($this->getName() . '.id', $id_order);
        }
    }
}

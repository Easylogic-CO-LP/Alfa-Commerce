<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Order Shipment Helper: Unified CRUD Engine + Fluent Builder
 *
 *  TWO APIs, ONE CLASS, for core's own code. A carrier plugin writes only
 *  through ShipmentsPlugin's shipment(), shipmentUpdate() (the PLUGIN lines),
 *  deleteShipment() and assignShipmentItems(), which name it as the writer, so
 *  its own-parcels check runs; a direct create(), update(), delete() or
 *  assignItems() here names no writer and skips it.
 *
 *  HIGH-LEVEL - Fluent Builder (recommended):
 *
 *    CREATE:  ShipmentLedger::for($order)->pending()->withAllItems()->cost(12.50)->save();
 *    TAXED:   ShipmentLedger::for($order)->pending()->withAllItems()->cost(10.00, 8.06, 24)->save();
 *    UPDATE:  ShipmentLedger::load($id)->shipped()->trackingNumber('TRACK123')->save();
 *    PLUGIN:  $this->shipment($order)->pending()->withAllItems()->cost(5)->save();
 *    PLUGIN:  $this->shipmentUpdate($id)->shipped()->trackingNumber('TRACK123')->save();
 *    ADMIN:   ShipmentLedger::for($order)->pending()->withItems([101])->cost(8)->save();
 *    CLI:     ShipmentLedger::load($id)->delivered()->save();
 *
 *  LOW-LEVEL - Static CRUD (escape hatch, batch operations):
 *
 *    ShipmentLedger::create(['id_order' => 1, 'status' => 'pending', ...]);
 *    ShipmentLedger::update(5, ['status' => 'shipped', 'tracking_number' => 'T123']);
 *    ShipmentLedger::delete(5, 1);
 *    ShipmentLedger::get(5);
 *    ShipmentLedger::byReference('T123', 'standard');
 *    ShipmentLedger::getByOrder(1);
 *    ShipmentLedger::assignItems(5, 1, [101, 102]);
 *
 *  Auto-filled values:
 *
 *   By Builder (from $order):
 *     id_order, id_shipment_method, weight (SUM of items.weight x quantity)
 *
 *   By Status Shortcuts:
 *     ->shipped()   -> auto-sets 'shipped' timestamp
 *     ->delivered() -> auto-sets 'shipped' + 'delivered' timestamps
 *
 *   By static::create() (at DB save):
 *     added, id_employee, id_currency, shipment_method_name snapshot
 *
 * Path: administrator/components/com_alfa/src/Service/Order/ShipmentLedger.php
 *
 * @since  1.0.0
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\ShipmentAutomation;
use Alfa\Component\Alfa\Site\Service\Cart\MethodCategoryScope;
use Alfa\Component\Alfa\Site\Service\Data\ValueException;
use Alfa\Component\Alfa\Site\Service\Order\Order;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedTax;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use Alfa\Component\Alfa\Site\Service\Shipping\ShipmentPricingContext;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingCharge;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingChargeBasis;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingPriceEntryMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingPriceEntryModeResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxModeResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxPart;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxSplit;
use Closure;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\ParameterType;
use LogicException;
use RuntimeException;
use stdClass;
use Throwable;

final class ShipmentLedger
{
    use LedgerSupport;
    use LedgerPluginData;

    //  CONSTANTS: Shipment Status
    //
    //  The ONLY valid values for #__alfa_order_shipments.status.
    //  Use builder shortcut methods for IDE autocomplete.

    /** @var string Created, not yet dispatched */
    public const STATUS_PENDING = 'pending';

    /** @var string Package dispatched to carrier */
    public const STATUS_SHIPPED = 'shipped';

    /** @var string Package received by customer */
    public const STATUS_DELIVERED = 'delivered';

    /** @var string Shipment cancelled before dispatch */
    public const STATUS_CANCELLED = 'cancelled';

    /** @var string Paused (stock issue, address verification, etc.) */
    public const STATUS_ON_HOLD = 'on_hold';

    /** @var string Package returned by customer or carrier */
    public const STATUS_RETURNED = 'returned';

    // Conditional-write verdicts ({@see self::updateIfStatus()})
    // Same vocabulary as PaymentLedger's, because the question is the same one:
    // did MY write land, or had the row already moved?

    /** @var int The write landed. */
    public const WRITE_OK = 1;

    /** @var int Another actor changed the status first; nothing was written. */
    public const WRITE_RACED = 0;

    /** @var int The write itself failed. */
    public const WRITE_FAILED = -1;

    //  CONSTANTS: Table Configuration

    /** @var string Database table for shipments */
    private const TABLE = '#__alfa_order_shipments';

    /** @var string Order lines, joined to parcels through SHIPMENT_ITEMS_TABLE */
    private const ITEMS_TABLE = '#__alfa_order_items';

    /** @var string Which lines ride in which parcel, and how many of each */
    private const SHIPMENT_ITEMS_TABLE = '#__alfa_order_shipment_items';

    /** @var string Primary key column */
    private const PK = 'id';

    /** @var string Between the names of the rules of one chain, as the pricing engine joins combined rules */
    private const CHAIN_NAME_JOIN = ' + ';

    /**
     * The most shipments read for one reference by {@see self::byReference()}: the rows its key finds for it with
     * letter case set aside, newest first, of which the first holding it exactly answers.
     *
     * @var int
     * @since 3.0.0
     */
    private const REFERENCE_CANDIDATES = 20;

    /**
     * Nullable integer columns: form sends '', MySQL rejects for int.
     * Sanitized to null in saveToTable().
     */
    private const NULLABLE_INT_COLUMNS = ['id_employee'];

    /**
     * Nullable datetime columns: empty/zero -> null in saveToTable().
     */
    private const NULLABLE_DATE_COLUMNS = ['shipped', 'delivered'];

    /**
     * Nullable enum columns: none on shipments; declared for the
     * LedgerSupport persistence contract.
     */
    private const NULLABLE_ENUM_COLUMNS = [];

    //  BUILDER STATE (instance properties)

    /** @var array Data accumulator */
    protected array $data = [];

    /** @var Order|null Order context (null in update mode) */
    protected ?Order $order = null;

    /** @var string 'create' or 'update' */
    protected string $mode = 'create';

    /** @var int|null Existing shipment PK (update mode) */
    protected ?int $shipmentId = null;

    /**
     * Item IDs to assign to this shipment.
     *   null  -> no item operation (default)
     *   []    -> explicitly empty (withNoItems)
     *   [1,2] -> specific items
     */
    protected ?array $itemQuantities = null;

    /**
     * The row's existing 'shipped' stamp, remembered by load() so
     * delivered() cannot overwrite it, WITHOUT putting it in $data,
     * which would defeat the no-op short-circuit in doBuilderUpdate().
     */
    protected ?string $existingShipped = null;

    /** @var string ->writtenBy(): the element of the shipment plugin writing a new row; '' for core's own writes */
    protected string $writer = '';

    //  Fluent builder API

    /**
     * CREATE mode: build a new shipment for an order.
     *
     * Auto-fills: id_order, id_shipment_method, weight (from items).
     *
     * Usage:
     *   ShipmentLedger::for($order)->pending()->withAllItems()->cost(12.50)->save();
     *   ShipmentLedger::for($order)->delivered()->withAllItems()->cost(0)->save();
     *
     * @param object $order The order: a loaded row, or the reader a plugin was handed.
     *
     * @return static Builder in create mode
     *
     * @since  1.0.0
     */
    public static function for(object $order): static
    {
        // READ THROUGH THE ORDER READER, NOT OFF THE ROW. A plugin is handed an
        // Order by $event->getOrder() and the admin hands a loaded row; both
        // arrive here, and reading `->id` off the first silently wrote every
        // shipment against order 0: a row nothing could find and no carriage
        // on the order it belonged to.
        $order = Order::of($order);

        $builder = new static();
        $builder->mode = 'create';
        $builder->order = $order;
        $builder->data = [
            'id_order' => $order->id(),
            'id_shipment_method' => $order->shipmentMethodId(),
            'weight' => self::calculateWeight($order),
        ];

        // At placement the order states how its carriage figures were formed;
        // the parcel the carrier writes from them keeps that. A parcel written
        // from an order that states none is the carrier's own statement.
        if ($order->shipmentChargeBasis() !== null) {
            $builder->data['shipping_charge_basis'] = $order->shipmentChargeBasis()->value;
        }

        // And the ordered rates its charge was calculated with.
        if ($order->shipmentTaxChain() !== null) {
            $builder->data['shipping_tax_chain'] = $order->shipmentTaxChain();
        }

        // And how its tax was decided, with its parts at each rate when it was split over several.
        if ($order->shipmentTaxMode() !== null) {
            $builder->data['shipping_tax_mode'] = $order->shipmentTaxMode();
        }

        if ($order->shipmentTaxParts() !== null) {
            $builder->data['shipping_tax_parts'] = $order->shipmentTaxParts();
        }

        return $builder;
    }

    /**
     * UPDATE mode: modify an existing shipment.
     *
     * Loads existing shipment from DB to validate existence and get id_order.
     *
     * Usage:
     *   ShipmentLedger::load($id)->shipped()->trackingNumber('TRACK123')->save();
     *   ShipmentLedger::load($id)->delivered()->save();
     *
     * @param int $shipmentId Existing shipment row PK
     *
     * @return static Builder in update mode
     *
     * @throws RuntimeException If shipment not found
     *
     * @since  1.0.0
     */
    public static function load(int $shipmentId): static
    {
        $existing = self::getRaw($shipmentId);

        if (!$existing) {
            throw new RuntimeException(
                "ShipmentLedger::load(): Shipment #{$shipmentId} not found",
            );
        }

        $builder = new static();
        $builder->mode = 'update';
        $builder->shipmentId = $shipmentId;
        $builder->existingShipped = $existing->shipped ?? null;
        $builder->data = [
            'id_order' => (int) ($existing->id_order ?? 0),
        ];

        return $builder;
    }

    // Status Setters

    /**
     * Set status to PENDING: created, not dispatched.
     * @since  1.0.0
     */
    public function pending(): static
    {
        $this->data['status'] = self::STATUS_PENDING;
        return $this;
    }

    /**
     * Set status to SHIPPED: auto-sets 'shipped' timestamp.
     * @since  1.0.0
     */
    public function shipped(): static
    {
        $this->data['status'] = self::STATUS_SHIPPED;

        if (empty($this->data['shipped'])) {
            $this->data['shipped'] = Factory::getDate('now', 'UTC')->toSql();
        }

        return $this;
    }

    /**
     * Set status to DELIVERED: auto-sets 'shipped' + 'delivered' timestamps.
     *
     * Use for: digital products (instant delivery), local pickup.
     * @since  1.0.0
     */
    public function delivered(): static
    {
        $this->data['status'] = self::STATUS_DELIVERED;

        $now = Factory::getDate('now', 'UTC')->toSql();

        // Only stamp 'shipped' when the parcel never had one: going
        // straight to delivered (pickup, digital) is the case this covers.
        // In UPDATE mode the row's own stamp is the one that counts:
        // restamping it would rewrite when the parcel actually left.
        if (empty($this->data['shipped']) && empty($this->existingShipped)) {
            $this->data['shipped'] = $now;
        }
        if (empty($this->data['delivered'])) {
            $this->data['delivered'] = $now;
        }

        return $this;
    }

    /**
     * Set status to CANCELLED.
     * @since  1.0.0
     */
    public function cancelled(): static
    {
        $this->data['status'] = self::STATUS_CANCELLED;
        return $this;
    }

    /**
     * Set status to ON_HOLD.
     * Use for: waiting for stock, address verification, customs hold.
     * @since  1.0.0
     */
    public function onHold(): static
    {
        $this->data['status'] = self::STATUS_ON_HOLD;
        return $this;
    }

    /**
     * Set status to RETURNED.
     * @since  1.0.0
     */
    public function returned(): static
    {
        $this->data['status'] = self::STATUS_RETURNED;
        return $this;
    }

    // Item Assignment

    /**
     * Put every still-unshipped unit of the order in this parcel.
     *
     * "Still unshipped" is the whole point: on a fresh order that is
     * everything, and on an order that already has parcels it is only
     * what is left, so calling this on a second shipment cannot
     * double-ship a line.
     *
     * Works in UPDATE mode too. It used to silently clear every
     * assignment there, because load() carries no order object.
     *
     * @since  1.0.0
     */
    public function withAllItems(): static
    {
        $orderId = (int) ($this->data['id_order'] ?? ($this->order?->id() ?? 0));

        $this->itemQuantities = self::remainingQuantities(
            orderId: $orderId,
            exceptShipmentId: (int) ($this->shipmentId ?? 0),
        );

        return $this;
    }

    /**
     * Assign specific order LINES to this parcel, optionally with quantities.
     *
     * Two accepted shapes:
     *   ->withItems([101, 102])          - those lines, every unit still unshipped
     *   ->withItems([101 => 3, 102 => 1]) - exactly these many units of each
     *
     * A line may appear on several parcels, which is what makes
     * "3 now, 2 Monday" representable. Quantities are clamped to what is
     * actually left on the line, so an over-assignment is corrected, not
     * recorded.
     *
     * IDs are #__alfa_order_items.id: the ORDER LINE, not the product.
     *
     * @param array $items List of line PKs, or a [linePK => quantity] map
     * @since  1.0.0
     */
    public function withItems(array $items): static
    {
        $this->itemQuantities = self::normaliseItemMap($items);
        return $this;
    }

    /**
     * Create the parcel empty; lines get assigned later from the admin.
     * @since  1.0.0
     */
    public function withNoItems(): static
    {
        $this->itemQuantities = [];
        return $this;
    }

    // Data Setters

    /**
     * Set the shipping charge: its gross, its net and the VAT rate it was taxed at.
     *
     * A Money in the order's currency, or a decimal text, is written exactly;
     * a float is read as Money reads one. A charge stated without its net is
     * untaxed (the net is the gross, at rate 0). A taxed charge (gross above
     * net) names the rate it was taxed at, or it is refused when saved: the
     * rate cannot be recovered from the rounded amounts.
     *
     * @param Money|string|int|float $taxIncl Cost including tax
     * @param Money|string|int|float|null $taxExcl Cost excluding tax; null = untaxed (the gross)
     * @param string|int|float $taxRate VAT rate in percent, at most three places (24 = 24%)
     * @since  1.0.0
     */
    public function cost(Money|string|int|float $taxIncl, Money|string|int|float|null $taxExcl = null, string|int|float $taxRate = 0): static
    {
        $this->data['shipping_cost_tax_incl'] = $taxIncl;
        $this->data['shipping_cost_tax_excl'] = $taxExcl ?? $taxIncl;
        $this->data['shipping_tax_rate'] = $taxRate;
        return $this;
    }

    /**
     * Set carrier tracking number.
     *
     * @param string $number Carrier tracking reference
     * @since  1.0.0
     */
    public function trackingNumber(string $number): static
    {
        $this->data['tracking_number'] = $number;
        return $this;
    }

    // NOTE: there is deliberately no trackingUrl() setter, and no
    // tracking_url column. A tracking link is DERIVED from the carrier's URL
    // template (a shipment-method param) plus the stored tracking_number;
    // storing the built URL would leave every historic shipment holding a
    // dead link the day the carrier moves its endpoint. See the standard
    // shipment plugin's resolveTrackingUrl().

    /**
     * Set the carrier actually handling the parcel.
     *
     * Free text, independent of the shipment METHOD: one method ("Courier")
     * may hand parcels to one carrier today and another tomorrow, and the label on the
     * order has to say which.
     *
     * @param string $name Carrier name, e.g. 'Carrier A'
     * @since  2.0.0
     */
    public function carrier(string $name): static
    {
        $this->data['carrier_name'] = $name;
        return $this;
    }

    /**
     * Override the auto-calculated weight.
     *
     * @param float $weight Total weight in configured units
     * @since  1.0.0
     */
    public function weight(float $weight): static
    {
        $this->data['weight'] = $weight;
        return $this;
    }

    /**
     * The shipment plugin writing this new row: ShipmentsPlugin::shipment() names it, a carrier never does.
     * The row then records that plugin's element as its shipment_method_type, never the live type of a method row,
     * which an edit can change; the create refuses a method that is not one of the writer's own. Named once: another
     * element afterwards is refused.
     *
     * @param string $element The writing plugin's element.
     *
     * @throws LogicException When the builder already names another writer.
     *
     * @since  2.2.0
     */
    public function writtenBy(string $element): static
    {
        if ($this->writer !== '' && $this->writer !== $element) {
            throw new LogicException('ShipmentLedger::writtenBy(): this row is already written by ' . $this->writer . '.');
        }

        $this->writer = $element;

        return $this;
    }

    /**
     * Override the shipment method (normally from order).
     *
     * @param int $methodId Shipment method PK
     * @since  1.0.0
     */
    public function method(int $methodId): static
    {
        $this->data['id_shipment_method'] = $methodId;
        return $this;
    }

    /**
     * Escape hatch: set any column value directly.
     *
     * @param string $key Column name
     * @param mixed $value Value to set
     * @since  1.0.0
     */
    public function set(string $key, mixed $value): static
    {
        if ($key === 'plugin_data') {
            // Straight past the merge, the validation and the lock, and as a
            // pre-encoded string, which the next merge would double-encode.
            throw new ValueException(
                'ShipmentLedger::set(): write the payload with ->pluginData([...]) '
                . 'and clear keys with ->removePluginData([...]).',
            );
        }

        $this->data[$key] = $value;
        return $this;
    }

    // Terminal Operation

    /**
     * Validate and persist the shipment record.
     *
     * @return int|false Shipment ID on success, false on failure
     *
     * @throws RuntimeException If status not set (create mode)
     *
     * @since  1.0.0
     */
    public function save(): int|false
    {
        if ($this->mode === 'update') {
            return $this->doBuilderUpdate();
        }

        return $this->doBuilderCreate();
    }

    /**
     * Save, but ONLY while the row still holds an expected status.
     *
     * The conditional twin of {@see self::save()}, and the builder-side door
     * to {@see self::updateIfStatus()}. Answers a verdict rather than an id,
     * because "did my write land?" is the question a carrier webhook is
     * really asking: a redelivered notification must be able to tell
     * "I did it" from "someone already had".
     *
     * Staged ->pluginData() / ->removePluginData() travel with the verdict:
     * they are merged against the stored payload under the row lock the
     * compare-and-set holds and go out in the SAME conditional UPDATE as the
     * status, so a lost race or a refusal writes none of them.
     *
     * @param string $expectedStatus The status the row must still hold.
     *
     * @return int WRITE_OK | WRITE_RACED | WRITE_FAILED
     *
     * @since  2.0.0
     */
    public function saveVerdict(string $expectedStatus): int
    {
        if ($this->mode !== 'update' || !$this->shipmentId) {
            self::warn('saveVerdict(): only an update builder can compare-and-set');

            return self::WRITE_FAILED;
        }

        return self::updateIfStatusWrite(
            id: (int) $this->shipmentId,
            data: $this->toArray(),
            expectedStatus: $expectedStatus,
            writer: $this->writer,
            payloadMerge: $this->payloadMergeFor((int) $this->shipmentId),
        );
    }

    // Introspection

    /**
     * Get all valid shipment status values.
     *
     * @return array ['pending', 'shipped', 'delivered', 'cancelled', 'on_hold', 'returned']
     * @since  1.0.0
     */
    public static function allStatuses(): array
    {
        return [
            self::STATUS_PENDING, self::STATUS_SHIPPED, self::STATUS_DELIVERED,
            self::STATUS_CANCELLED, self::STATUS_ON_HOLD, self::STATUS_RETURNED,
        ];
    }

    /**
     * Why a write names a status that is none of the shipment's own, letter for letter ({@see self::allStatuses()});
     * null when it names one of them, or leaves the status out.
     *
     * Every write is refused for it first, and the order model asks it before it asks a carrier about a save
     * (OrderModel::askingTheCarrier()): the column is text and holds whatever it is given, so "CANCELLED" was written
     * as it came, a status no rule of the ledger knows, and the carrier was not asked.
     *
     * @param array $data The write.
     *
     * @return string|null The refusal, in plain English for the orders log.
     *
     * @since  3.0.1
     */
    public static function statusRefusal(array $data): ?string
    {
        return self::wordRefusal(data: $data, words: ['status' => self::allStatuses()]);
    }

    /**
     * Get current builder mode.
     *
     * @return string 'create' or 'update'
     * @since  1.0.0
     */
    public function getMode(): string
    {
        return $this->mode;
    }

    /**
     * Preview data without saving.
     * @since  1.0.0
     */
    public function toArray(): array
    {
        $data = $this->data;

        if ($this->itemQuantities !== null) {
            $data['items'] = $this->itemQuantities;
        }

        return $data;
    }

    // Builder Internal Methods

    /**
     * Execute CREATE flow.
     * @since  1.0.0
     */
    protected function doBuilderCreate(): int|false
    {
        if (empty($this->data['status'])) {
            throw new RuntimeException(
                'ShipmentLedger: status is required. '
                . 'Call ->pending(), ->shipped(), ->delivered(), ->cancelled(), '
                . '->onHold(), or ->returned() before ->save(). '
                . 'Valid values: ' . implode(', ', self::allStatuses()),
            );
        }

        // Attach item assignments for create()
        if ($this->itemQuantities !== null) {
            $this->data['items'] = $this->itemQuantities;
        }

        // No row to merge with yet, so the staged keys are the whole payload.
        $this->stagePluginDataForCreate();

        return static::create($this->data, writer: $this->writer);
    }

    /**
     * Execute UPDATE flow.
     * @since  1.0.0
     */
    protected function doBuilderUpdate(): int|false
    {
        if (!$this->shipmentId) {
            throw new RuntimeException(
                'ShipmentLedger: No shipment ID for update. Use ::load($id) first.',
            );
        }

        // Attach items to data so update() handles assignment + logging
        if ($this->itemQuantities !== null) {
            $this->data['items'] = $this->itemQuantities;
        }

        $changes = array_diff_key($this->data, ['id_order' => true]);

        // A save whose only change is a payload key is still a save: the staged
        // keys are not in $this->data yet, because they are merged against the
        // stored row at write time rather than at build time.
        if (empty($changes) && !$this->hasStagedPluginData()) {
            return $this->shipmentId; // No-op
        }

        return $this->writeWithPluginData(
            $this->shipmentId,
            fn (): int|false => static::update($this->shipmentId, $this->data, writer: $this->writer)
                ? $this->shipmentId
                : false,
        );
    }

    /**
     * Sum weight x quantity from order items.
     *
     * @param Order $order The order being shipped.
     * @since  1.0.0
     */
    protected static function calculateWeight(Order $order): float
    {
        $weight = 0.0;

        foreach ($order->items() as $item) {
            $weight += (float) ($item->weight ?? 0) * (int) ($item->quantity ?? 1);
        }

        return round($weight, 4);
    }

    //  Static CRUD engine

    /**
     * Create a new order shipment record.
     *
     * If 'items' key is present, assigns those order items after creation.
     *
     * The parcel records how its charge's figures were formed and the ordered
     * rates they were calculated with. A charge an operator or a REST client
     * enters is taxed with the shipping taxes the canonical resolver gives for
     * the order (as checkout resolves them); its stated rate must be exactly
     * their combined rate, and an untaxed entry stands only where none applies.
     * It is read under its method's entry mode at that moment (tax included: the
     * gross is the input; tax excluded: the net is), and it must be exactly the
     * charge that input makes through that chain: 10.00 entered with tax
     * included at 24% is 8.06 + 1.94, and 8.07 or 8.05 excluding tax is
     * refused. The mode and the chain are frozen with it; such a writer never
     * chooses either. A carrier's write is taken as stated: with what its order
     * froze at placement, or as the carrier's own statement.
     *
     * Where the method's Shipping tax follows the order's goods (proportional
     * or highest), an entered charge is taxed by them instead of the method's
     * rules: the input under the entry mode makes the charge by the one
     * calculation (ShippingTaxSplit), a figure left out is taken from it, and a
     * figure stated must be exactly it. The parcel freezes the mode and, for a
     * charge split over several rates, its parts; a carrier's write carries the
     * parts its order froze, checked against the charge it states.
     *
     * @param array $data Shipment data. 'id_order' is REQUIRED.
     * @param bool $entered True for a charge an operator or a REST client entered.
     * @param string $writer The element of the shipment plugin writing the row ({@see self::writtenBy()}); '' for
     *                       core's own rows, which keep their own classification.
     *
     * @return int|false New shipment row ID, or false on failure
     *
     * @throws OrderCurrencyException When the order names no currency: nothing is written.
     *
     * @since  1.0.0
     */
    public static function create(array $data, bool $entered = false, string $writer = ''): int|false
    {
        $orderId = (int) ($data['id_order'] ?? 0);

        if ($orderId <= 0) {
            self::warn('create(): id_order is required');
            return false;
        }

        // A shipment's cost is money in its order's currency: an order that
        // names none takes no shipment row.
        OrderCurrency::of(orderId: $orderId);

        // The ledger reads a parcel's status exactly and the database compares it without regard to letter case: one
        // that is none of the ledger's words is refused before anything reads it.
        $unknown = self::statusRefusal(data: $data);

        if ($unknown !== null) {
            self::warn(message: $unknown, context: 'create()');

            return false;
        }

        // Extract item assignments (not a DB column)
        $selectedItems = $data['items'] ?? [];
        unset($data['items']);

        // Ensure insert; an operator or a REST client never states how a charge was formed or taxed.
        unset($data[self::PK]);

        if ($entered) {
            unset($data['shipping_charge_basis'], $data['shipping_tax_chain'], $data['shipping_tax_mode'], $data['shipping_tax_parts']);
        }

        $methodId = (int) ($data['id_shipment_method'] ?? 0);

        // How the charge's tax is decided: an entered charge by its method's Shipping tax at this moment, a carrier's
        // write as its order froze it at placement, or as the carrier's own one rate.
        $taxMode = $entered
            ? ShippingTaxModeResolver::ofMethod(methodId: $methodId)
            : ShippingTaxMode::tryFrom((string) ($data['shipping_tax_mode'] ?? ShippingTaxMode::Fixed->value));

        if ($taxMode === null) {
            self::warn(message: self::taxModeRefusal(data: $data), context: 'create()');
            return false;
        }

        // An entered charge is read under its method's entry mode at this moment, which the parcel freezes.
        $entry = $entered ? self::entryMode(methodId: $methodId, orderId: $orderId) : null;

        // An entered charge whose tax follows the order's goods is the charge its input makes over them, by the one
        // calculation (ShippingTaxSplit); a figure left out is taken from it.
        $itemsCharge = null;

        if ($entry !== null && $taxMode->followsItems()) {
            $itemsCharge = self::itemsCharge(
                data: $data,
                stored: null,
                orderId: $orderId,
                entry: $entry,
                mode: $taxMode,
                frozen: [],
            );

            if ($itemsCharge === null) {
                return false;
            }

            self::takeFromCharge(data: $data, charge: $itemsCharge, absentToo: true);
        }

        // A charge stated without its net is untaxed; the rate is read as a rate. A method does not carry a line in a
        // category it does not serve, nor one whose product's own shipping list leaves it out.
        $refusal = self::readCharge(data: $data, stored: null)
            ?? self::methodRefusal(orderId: $orderId, methodId: $methodId, items: (array) $selectedItems);

        if ($refusal !== null) {
            self::warn(message: $refusal, context: 'create()');
            return false;
        }

        // Money -> the column's decimal, refusing a currency the order is not in
        foreach (['shipping_cost_tax_incl', 'shipping_cost_tax_excl'] as $costField) {
            $stored = self::moneyForStorage(value: $data[$costField] ?? 0, orderId: $orderId, field: $costField);

            if ($stored === false) {
                return false;
            }

            $data[$costField] = $stored;
        }

        // The charge is judged as it was stated, before the charged-once rule
        // below can set it to nothing: an inexact entered charge is refused even
        // on a parcel that would go out at zero.
        $basis = $entry !== null ? ShippingChargeBasis::ofMode($entry) : self::carrierBasis(data: $data);
        $data['shipping_charge_basis'] = $basis?->value;
        // A carrier's write states the parts its order froze, or none; an entered charge's are the calculation's.
        $parts = $entered
            ? ($itemsCharge->parts ?? [])
            : ShippingTaxPart::listOf(value: $data['shipping_tax_parts'] ?? null, currency: OrderCurrency::of(orderId: $orderId));

        // A further parcel a carrier writes at no charge on an order whose charge was split (cost(0, 0, the order's
        // rate)) is the same split of nothing: its parts at zero, worked out by the one calculation, so the parcel
        // still says how a charge given to it later is split.
        if (!$entered && $parts !== null && $parts !== [] && $basis?->mode() !== null
            && ExactAmount::of((string) $data['shipping_cost_tax_incl'])->isZero()
            && ExactAmount::of((string) $data['shipping_cost_tax_excl'])->isZero()) {
            $parts = ShippingTaxSplit::again(entered: Money::zero(OrderCurrency::of(orderId: $orderId)), entry: $basis->mode(), parts: $parts)->parts;
        }
        $chain = match (true) {
            $itemsCharge !== null => $itemsCharge->chain,
            $entered => self::resolvedChain(methodId: $methodId, orderId: $orderId),
            // A charge split over several rates names no chain of its own.
            $parts !== null && $parts !== [] => self::chainOf(value: $data['shipping_tax_chain'] ?? []) === [] ? [] : null,
            default => self::carrierChain(data: $data),
        };
        $data['shipping_tax_chain'] = $chain === null ? null : self::chainText(chain: $chain);
        $data['shipping_tax_mode'] = $taxMode->value;
        $data['shipping_tax_parts'] = $parts === null ? null : ShippingTaxPart::listText(parts: $parts);

        // A parcel entered with no charge states no tax rate: whatever rate it carries, or none, it is frozen
        // with the shipping tax that applies and that tax's combined rate, so a charge given to it later is judged on
        // that chain, as any change of an entered parcel's charge is: the method alone, 0.00 alone or a rate of 0
        // is taken on a taxed order. One whose tax follows the goods is frozen with the goods' split, its parts
        // at nothing, so a charge given to it later is split as they were.
        $free = $entered && $chain !== null
            && ExactAmount::of((string) $data['shipping_cost_tax_incl'])->isZero()
            && ExactAmount::of((string) $data['shipping_cost_tax_excl'])->isZero();

        if ($free) {
            $data['shipping_tax_rate'] = $itemsCharge !== null ? self::chargeRateText(charge: $itemsCharge) : self::chainRateText(chain: $chain);
        }

        $refusal = ($basis === null ? self::basisRefusal(data: $data) : null)
            ?? ($parts === null ? self::partsRefusal(data: $data) : null)
            ?? ($chain === null ? self::chainRefusal(data: $data) : null)
            ?? (!$entered && $parts !== [] ? self::carrierPartsRefusal(data: $data, parts: $parts, mode: $taxMode, orderId: $orderId) : null)
            ?? ($entered && !$free ? ($itemsCharge !== null ? self::itemsRateRefusal(data: $data, charge: $itemsCharge) : self::resolvedRateRefusal(data: $data, chain: $chain)) : null)
            ?? self::chargeRefusal(data: $data, orderId: $orderId)
            ?? ($itemsCharge !== null ? self::itemsChargeRefusal(data: $data, charge: $itemsCharge, orderId: $orderId) : null)
            ?? ($entered && $itemsCharge === null ? self::enteredChargeRefusal(data: $data, mode: $basis->mode(), chain: $chain, orderId: $orderId) : null);

        if ($refusal !== null) {
            self::warn(message: $refusal, context: 'create()');
            return false;
        }

        // Shipping is quoted ONCE per order
        // Order totals SUM the cost of every shipment row, so a second parcel
        // that carries the charge again silently raises the grand total and
        // flips a paid order back to 'partial'. Splitting a delivery is a
        // logistics decision, not a second sale; the charge rides the first
        // parcel and later ones go out at zero.
        //
        // Only create() is guarded. update() is a deliberate human edit in
        // the admin form, where the admin can see every row's cost and may
        // legitimately be correcting one.
        if (
            ($data['shipping_cost_tax_incl'] > 0 || $data['shipping_cost_tax_excl'] > 0)
            && self::orderAlreadyChargesShipping($orderId)
        ) {
            $data['shipping_cost_tax_incl'] = self::moneyForStorage(value: 0, orderId: $orderId, field: 'shipping_cost_tax_incl');
            $data['shipping_cost_tax_excl'] = self::moneyForStorage(value: 0, orderId: $orderId, field: 'shipping_cost_tax_excl');
            $data['shipping_tax_rate'] = StoredDecimal::of(ExactAmount::of('0'), precision: 10, scale: 3);
            $data['shipping_tax_chain'] = self::chainText(chain: []);
            $data['shipping_tax_mode'] = ShippingTaxMode::Fixed->value;
            $data['shipping_tax_parts'] = ShippingTaxPart::listText(parts: []);

            self::warn(message: Text::sprintf('COM_ALFA_SHIPMENT_CHARGED_ONCE', $orderId), context: 'create()');

            // Said to the caller too: the REST answer carries it in meta.warnings.
            WriteWarnings::note(
                code: WriteWarnings::SHIPPING_CHARGED_ONCE,
                detail: Text::sprintf('COM_ALFA_SHIPMENT_CHARGED_ONCE', $orderId),
                pointer: '/shipping_cost_tax_incl',
            );
        }

        // Snapshot method name (survives deletion)
        if (!empty($data['id_shipment_method']) && empty($data['shipment_method_name'])) {
            $data['shipment_method_name'] = self::resolveMethodName(
                'Shipment',
                (int) $data['id_shipment_method'],
            );
        }

        // Snapshot the plugin element. Identity, not a label: always from
        // the id, so a stale posted field can never name the wrong plugin.
        if (!empty($data['id_shipment_method'])) {
            $data['shipment_method_type'] = self::resolveMethodType(
                'Shipment',
                (int) $data['id_shipment_method'],
            );
        }

        // The writer's identity. A row a shipment plugin writes records that plugin's element, compared byte for
        // byte with the method row's type, never stamped from a type an edit could have changed: a method that is not
        // one of the writer's own is a contract error, and nothing is written.
        if ($writer !== '') {
            $named = (int) ($data['id_shipment_method'] ?? 0);
            $refusal = match (true) {
                $named <= 0 => sprintf('the row names no method of %s', $writer),
                (string) ($data['shipment_method_type'] ?? '') !== $writer => sprintf('method #%d is not a method of %s', $named, $writer),
                default => null,
            };

            if ($refusal !== null) {
                self::warn(message: 'create(): ' . $refusal . '; nothing was written.');

                return false;
            }
        }

        // Auto-fill defaults
        if (empty($data['added'])) {
            $data['added'] = Factory::getDate('now', 'UTC')->toSql();
        }
        if (empty($data['id_employee'])) {
            $data['id_employee'] = self::getCurrentUserId();
        }
        if (empty($data['id_currency'])) {
            $data['id_currency'] = OrderCurrency::idOf(orderId: $orderId);
        }

        // One transaction: the row, its item assignments and its timeline row commit together, as update()'s.
        $db = self::db();
        $db->transactionStart(true);

        try {
            // The order row first, as every writer of an order takes it: this write moves the order's shipping
            // method (OrderMethods), and the order's delete locks the order before its parcels.
            self::lockOrderRow(orderId: $orderId);
            $success = self::saveToTable($data);

            if (!$success) {
                TransactionState::rollBackLevel($db);

                return false;
            }

            $newId = (int) $data[self::PK];

            // A parcel whose lines are not written is not written.
            if (!empty($selectedItems) && !self::assignItems($newId, $orderId, $selectedItems)) {
                TransactionState::rollBackLevel($db);

                return false;
            }

            // Log activity
            $methodName = $data['shipment_method_name'] ?? '';
            $costIncl = number_format((float) $data['shipping_cost_tax_incl'], 2);
            $itemNames = self::getItemNames($newId);
            $logSuffix = $itemNames ? " [{$itemNames}]" : '';

            OrderModel::logOrderActivity(
                $orderId,
                'shipment.added',
                "Added shipment: {$methodName} - {$costIncl}{$logSuffix}",
                [
                    'shipping_cost_tax_incl' => (float) $data['shipping_cost_tax_incl'],
                    'shipping_cost_tax_excl' => (float) $data['shipping_cost_tax_excl'],
                    'shipping_tax_rate' => (string) $data['shipping_tax_rate'],
                    'shipping_charge_basis' => (string) $data['shipping_charge_basis'],
                    'shipping_tax_chain' => (string) $data['shipping_tax_chain'],
                    'shipping_tax_mode' => (string) $data['shipping_tax_mode'],
                    'shipping_tax_parts' => (string) $data['shipping_tax_parts'],
                    'shipment_method_name' => $methodName,
                    'tracking_number' => $data['tracking_number'] ?? '',
                    // What was actually recorded (post-clamp), as [linePK => qty];
                    // $selectedItems may carry requested quantities, not line ids.
                    'assigned_items' => self::getItemQuantities($newId),
                ],
                $newId,
                byHand: $entered,
            );

            // The order's shipping method follows its latest live parcel (OrderMethods), in this transaction.
            OrderMethods::followShipments(orderId: $orderId);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel($db, $e);

            throw $e;
        }

        TransactionState::commitLevel($db);

        return $newId;
    }

    /**
     * Why a method may not carry a parcel's lines, as the checkout's method list would refuse it: a line in a category
     * the method does not serve ({@see self::categoryRefusal()}), else a line whose product or variant has a shipping
     * list of its own that leaves the method out ({@see self::itemListRefusal()}); null when it may.
     *
     * @param int $orderId The order.
     * @param int $methodId The parcel's method; none judges nothing.
     * @param array $items The parcel's lines as a call names them (ids, a line => quantity map, or the REST objects).
     *
     * @since  3.0.0
     */
    private static function methodRefusal(int $orderId, int $methodId, array $items): ?string
    {
        return self::categoryRefusal(orderId: $orderId, methodId: $methodId, items: $items)
            ?? self::itemListRefusal(orderId: $orderId, methodId: $methodId, items: $items);
    }

    /**
     * Why a method may not carry a parcel's lines by the products' own shipping lists: the sentence naming the method
     * and the products (or variants) whose list leaves it out (ItemMethods, the reader the checkout's method list
     * asks), or null when it may.
     *
     * @param int $orderId The order.
     * @param int $methodId The parcel's method; none judges nothing.
     * @param array $items The parcel's lines as a call names them (ids, a line => quantity map, or the REST objects).
     *
     * @since  3.0.0
     */
    private static function itemListRefusal(int $orderId, int $methodId, array $items): ?string
    {
        if ($methodId <= 0 || $items === []) {
            return null;
        }

        $refused = ItemMethods::refused(MethodKind::Shipment, $methodId, ItemMethods::ofOrderLines(
            db: self::db(),
            kind: MethodKind::Shipment,
            orderId: $orderId,
            orderLineIds: array_keys(self::normaliseItemMap($items)),
        ));

        if ($refused === []) {
            return null;
        }

        return Text::sprintf(
            'COM_ALFA_SHIPMENT_ITEM_REFUSED',
            self::resolveMethodName('Shipment', $methodId),
            implode(', ', array_values(array_unique(array_column($refused, 'name')))),
        );
    }

    /**
     * Why a method may not carry a parcel's lines: the sentence naming the method and the products in a category it
     * does not serve (MethodCategoryScope, the reader the checkout's method list asks), or null when it may.
     *
     * @param int $orderId The order.
     * @param int $methodId The parcel's method; none judges nothing.
     * @param array $items The parcel's lines as a call names them (ids, a line => quantity map, or the REST objects).
     *
     * @since  3.0.0
     */
    private static function categoryRefusal(int $orderId, int $methodId, array $items): ?string
    {
        if ($methodId <= 0 || $items === []) {
            return null;
        }

        $scope = MethodCategoryScope::ofShipment(methodId: $methodId);

        if (!$scope->restricts()) {
            return null;
        }

        $refused = $scope->refused(MethodCategoryScope::orderLines(orderId: $orderId, orderLineIds: array_keys(self::normaliseItemMap($items))));

        if ($refused === []) {
            return null;
        }

        return Text::sprintf(
            'COM_ALFA_SHIPMENT_CATEGORY_REFUSED',
            self::resolveMethodName('Shipment', $methodId),
            implode(', ', array_values(array_unique(array_column($refused, 'name')))),
        );
    }

    /**
     * Read the charge a call states: net, gross and VAT rate, completed.
     *
     * A gross stated on a new parcel with no net beside it, or beside a net
     * left blank, is an untaxed charge: the net is the gross and the rate 0 (a
     * rate stated with no net is refused, there being no net to tax). On an
     * update a figure the call omits is the row's own, so what is judged is the
     * whole charge the row will hold; a figure stated as 0 is 0, never omitted.
     * The rate is read as a percentage of at most three places and written as
     * the column holds it. A call that carries none of the three changes no
     * charge.
     *
     * @param array $data The call's fields, completed in place.
     * @param object|null $stored The row being updated; null on create.
     *
     * @return string|null Why the charge cannot be stored, as the operator reads it; null when it can.
     *
     * @since  2.0.0
     */
    private static function readCharge(array &$data, ?object $stored): ?string
    {
        $carried = static fn (string $field): bool => \array_key_exists($field, $data);
        $blank = static fn (string $field): bool => $carried($field) && ($data[$field] === null || $data[$field] === '');

        if ($stored !== null && !$carried('shipping_cost_tax_incl') && !$carried('shipping_cost_tax_excl') && !$carried('shipping_tax_rate')) {
            return null;
        }

        $rate = $carried('shipping_tax_rate')
            ? self::rateText(value: $data['shipping_tax_rate'])
            : self::rateText(value: $stored !== null ? (string) ($stored->shipping_tax_rate ?? '0') : 0);

        if ($rate === null) {
            return Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_RATE_INVALID',
                \is_scalar($data['shipping_tax_rate']) ? (string) $data['shipping_tax_rate'] : get_debug_type($data['shipping_tax_rate']),
            );
        }

        $grossStated = $carried('shipping_cost_tax_incl') && !$blank('shipping_cost_tax_incl');

        if (!$grossStated && $stored !== null) {
            $data['shipping_cost_tax_incl'] = (string) ($stored->shipping_cost_tax_incl ?? '0');
        }

        if ($blank('shipping_cost_tax_excl') || ($stored === null && $grossStated && !$carried('shipping_cost_tax_excl'))) {
            if ($carried('shipping_tax_rate') && ExactAmount::of($rate)->isPositive()) {
                return Text::sprintf('COM_ALFA_SHIPMENT_CHARGE_RATE_WITHOUT_NET', ExactAmount::of($rate)->text());
            }

            $data['shipping_cost_tax_excl'] = $data['shipping_cost_tax_incl'] ?? 0;
            $rate = self::rateText(value: 0);
        } elseif (!$carried('shipping_cost_tax_excl') && $stored !== null) {
            $data['shipping_cost_tax_excl'] = (string) ($stored->shipping_cost_tax_excl ?? '0');
        }

        $data['shipping_tax_rate'] = $rate;

        return null;
    }

    /**
     * Whether a call changes the row's charge.
     *
     * @param array $data The call's fields, as they will be written.
     * @param object|null $stored The row being updated.
     *
     *
     * @since  2.0.0
     */
    private static function chargeChanges(array $data, ?object $stored): bool
    {
        if ($stored === null) {
            return true;
        }

        foreach (['shipping_cost_tax_incl', 'shipping_cost_tax_excl', 'shipping_tax_rate'] as $field) {
            if (!\array_key_exists($field, $data)) {
                continue;
            }

            if (ExactAmount::of((string) $data[$field])->compare(ExactAmount::of((string) ($stored->{$field} ?? '0'))) !== 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Why a shipping charge may not be stored, or null when it may.
     *
     * Whoever states the figures (an operator, a carrier, a REST client), what
     * is refused is a charge that cannot be one: a net above its gross, or a
     * taxed charge (gross above net) that names no rate, whose invoice line
     * would state a tax at 0%.
     *
     * @param array $data The charge as it will be written (decimal texts).
     * @param int $orderId Its order, whose money the figures are shown in.
     *
     * @return string|null The refusal as the operator reads it; null when the charge may be stored.
     *
     * @since  2.0.0
     */
    private static function chargeRefusal(array $data, int $orderId): ?string
    {
        if (!isset($data['shipping_cost_tax_incl'], $data['shipping_cost_tax_excl'], $data['shipping_tax_rate'])) {
            return null;
        }

        $currency = OrderCurrency::of(orderId: $orderId);
        $incl = Money::of((string) $data['shipping_cost_tax_incl'], $currency);
        $excl = Money::of((string) $data['shipping_cost_tax_excl'], $currency);

        return match (true) {
            $excl->greaterThan($incl) => Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_NET_ABOVE_GROSS',
                self::shown(money: $excl),
                self::shown(money: $incl),
            ),
            $incl->greaterThan($excl) && !ExactAmount::of((string) $data['shipping_tax_rate'])->isPositive() => Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_TAXED_WITHOUT_RATE',
                self::shown(money: $incl),
                self::shown(money: $excl),
            ),
            default => null,
        };
    }

    /**
     * Why a charge an operator or a REST client entered is not the charge its
     * input makes, or null when it is.
     *
     * The charge is derived again from its input under the entry mode it is
     * entered on, through the ordered rates it is taxed with, by the
     * calculation that makes every shipping charge (ShippingTaxSplit, under a
     * Fixed shipping tax), and compared exactly: tax included, the
     * gross is the input, the net is the gross over the chain's factor rounded
     * once, and the VAT is what remains; tax excluded, the net is the input and
     * each rate charges once, rounded, on the exact running amount. Never the
     * combined rate. No entered charge is exempt.
     *
     * @param array $data The charge as it will be written.
     * @param ShippingPriceEntryMode $mode The entry mode it is entered on.
     * @param array<int, array{rate: string, name: string}> $chain The rates it is taxed with, in order; empty when untaxed.
     * @param int $orderId Its order, whose money the figures are.
     *
     * @return string|null The refusal as the operator reads it, naming the figures the input makes; null when exact.
     *
     * @since  2.0.0
     */
    private static function enteredChargeRefusal(array $data, ShippingPriceEntryMode $mode, array $chain, int $orderId): ?string
    {
        $currency = OrderCurrency::of(orderId: $orderId);
        $gross = Money::of((string) $data['shipping_cost_tax_incl'], $currency);
        $net = Money::of((string) $data['shipping_cost_tax_excl'], $currency);
        $expected = ShippingTaxSplit::charge(
            entered: $mode === ShippingPriceEntryMode::TaxIncluded ? $gross : $net,
            entry: $mode,
            mode: ShippingTaxMode::Fixed,
            chain: self::applied(chain: $chain),
            goods: [],
        );

        if ($expected->taxExcl->equals($net) && $expected->taxIncl->equals($gross)) {
            return null;
        }

        return $mode === ShippingPriceEntryMode::TaxIncluded
            ? Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_NOT_EXACT_INCLUDED',
                self::chainShown(chain: $chain),
                self::shown(money: $gross),
                self::shown(money: $expected->taxExcl),
                self::shown(money: $expected->tax),
                self::shown(money: $net),
            )
            : Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_NOT_EXACT_EXCLUDED',
                self::chainShown(chain: $chain),
                self::shown(money: $net),
                self::shown(money: $expected->tax),
                self::shown(money: $expected->taxIncl),
                self::shown(money: $gross),
            );
    }

    /**
     * The ordered rates a carrier's write says its charge was calculated with:
     * the chain its order froze at placement when the write carries it, and
     * otherwise the one rate the carrier states. Null when the write names a
     * chain that is none, or one whose combined rate is not the rate it states.
     *
     * @param array $data The carrier's write.
     *
     * @return array<int, array{rate: string, name: string}>|null
     *
     * @since  2.0.0
     */
    private static function carrierChain(array $data): ?array
    {
        $rate = (string) $data['shipping_tax_rate'];

        // The carrier's one rate names no rule.
        if (!\array_key_exists('shipping_tax_chain', $data)) {
            return ExactAmount::of($rate)->isPositive() ? [['rate' => ExactAmount::of($rate)->text(), 'name' => '']] : [];
        }

        $chain = self::chainOf(value: $data['shipping_tax_chain']);

        return $chain !== null && ($chain === [] ? !ExactAmount::of($rate)->isPositive() : self::chainRateText(chain: $chain) === $rate)
            ? $chain
            : null;
    }

    /**
     * The shipping taxes that apply to a new parcel of an order: the one
     * canonical resolver checkout taxes a carriage with
     * (ShippingTaxResolver::resolve()), asked with the context checkout builds.
     *
     * The same method; its destination read from the order's delivery address
     * by the cart's own address API (AddressView::places(), on the field the
     * method names, or the shop's); and the audience an operator placement
     * prices with (CartSubject::operator()->withMoneyContext()->priceContext():
     * the customer's groups and user, at this moment) in the order's currency.
     *
     * @param int $methodId The parcel's shipping method.
     * @param int $orderId Its order.
     *
     * @return array<int, array{rate: string, name: string}> Exact decimal rate texts, in the order they apply, each with the name of the
     *                                                       rule that applies it; empty when no shipping tax applies.
     *
     * @since  2.0.0
     */
    private static function resolvedChain(int $methodId, int $orderId): array
    {
        $db = self::db();
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = ' . $orderId),
        )->loadObject();
        $params = $methodId > 0 ? $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__alfa_shipments'))
                ->where($db->quoteName('id') . ' = ' . $methodId),
        )->loadResult() : null;

        if ($row === null) {
            return [];
        }

        $order = Order::of($row);
        $destination = $order->delivery()->places(
            fieldId: FieldsHelper::methodDestinationFieldId(method: (object) ['params' => (array) json_decode((string) $params, true)]),
        );
        $currency = OrderCurrency::of(orderId: $orderId);
        $users = Factory::getContainer()->get(UserFactoryInterface::class);
        $audience = CartSubject::operator(
            customer: $users->loadUserById($order->customerId()),
            actor: Factory::getApplication()->getIdentity() ?? $users->loadUserById(0),
        )->withMoneyContext(currencyId: (int) $currency->getId(), placeId: $destination[0] ?? null)->priceContext();

        $chain = (new ShippingTaxResolver())->resolve(new ShipmentPricingContext(
            methodId: $methodId,
            destination: $destination,
            audience: $audience,
            currency: $currency,
        ));

        return array_map(
            static fn (AppliedTax $tax): array => ['rate' => ExactAmount::ofNumber($tax->rate)->text(), 'name' => $tax->name],
            array_values($chain),
        );
    }

    /**
     * Why an operator's change of an existing parcel's charge cannot be taxed
     * as the parcel was, or null when it can: its rate is the one it holds
     * (its frozen chain is not changed by an edit), and a taxed parcel holds
     * the chain it was calculated with.
     *
     * A parcel whose charge was split over several rates holds its parts
     * instead of a chain, and keeps them: its rate is their weighted rate, and
     * no edit changes it.
     *
     * @param int $id The parcel.
     * @param array $data The charge as it will be written.
     * @param object $stored The parcel as it stands.
     * @param array<int, array{rate: string, name: string}> $chain Its frozen chain.
     * @param ShippingTaxPart[] $parts Its frozen parts; empty for a charge at one rate.
     *
     * @return string|null The refusal as the operator reads it.
     *
     * @since  2.0.0
     */
    private static function frozenRateRefusal(int $id, array $data, object $stored, array $chain, array $parts = []): ?string
    {
        $stated = (string) $data['shipping_tax_rate'];
        $frozen = (string) $stored->shipping_tax_rate;

        if ($stated !== $frozen) {
            return Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_RATE_FROZEN',
                $id,
                match (true) {
                    $parts !== [] => self::splitRatesShown(parts: $parts),
                    $chain === [] => ExactAmount::of($frozen)->text() . '%',
                    default => self::chainShown(chain: $chain),
                },
                ExactAmount::of($stated)->text(),
            );
        }

        return $chain === [] && $parts === [] && ExactAmount::of($frozen)->isPositive()
            ? Text::sprintf('COM_ALFA_SHIPMENT_CHARGE_NO_CHAIN', $id, ExactAmount::of($frozen)->text())
            : null;
    }

    /**
     * Why a new charge an operator or a REST client enters does not state the
     * tax that applies, or null when it does: its rate is only an input and
     * must be exactly the combined rate of the resolved chain, and an untaxed
     * entry stands only where no shipping tax applies. One rate is named as
     * itself; a chain by its rates in order and their combined rate.
     *
     * @param array $data The charge as it will be written.
     * @param array<int, array{rate: string, name: string}> $chain The resolved chain.
     *
     * @return string|null The refusal as the operator reads it, naming the tax that applies.
     *
     * @since  2.0.0
     */
    private static function resolvedRateRefusal(array $data, array $chain): ?string
    {
        $stated = (string) $data['shipping_tax_rate'];
        $resolved = $chain === [] ? (string) self::rateText(value: 0) : self::chainRateText(chain: $chain);

        if ($stated === $resolved) {
            return null;
        }

        return match (\count($chain)) {
            0 => Text::sprintf('COM_ALFA_SHIPMENT_CHARGE_NO_TAX_APPLIES', ExactAmount::of($stated)->text()),
            1 => Text::sprintf('COM_ALFA_SHIPMENT_CHARGE_TAX_APPLIES_ONE', $chain[0]['rate'], ExactAmount::of($stated)->text()),
            default => Text::sprintf('COM_ALFA_SHIPMENT_CHARGE_TAX_APPLIES', self::chainShown(chain: $chain), ExactAmount::of($resolved)->text(), ExactAmount::of($stated)->text()),
        };
    }

    /**
     * Whether a call carries any figure of the charge: a cost or the rate.
     *
     * @param array $data The call's fields.
     *
     * @since  3.0.0
     */
    private static function chargeCarried(array $data): bool
    {
        return \array_key_exists('shipping_cost_tax_incl', $data)
            || \array_key_exists('shipping_cost_tax_excl', $data)
            || \array_key_exists('shipping_tax_rate', $data);
    }

    /**
     * The charge an operator's or a REST client's input makes when the parcel's
     * tax follows the order's goods, by the one calculation (ShippingTaxSplit):
     * the input is the figure the entry mode names (the gross with tax included,
     * the net with tax excluded), as the call states it, or the parcel's own, or
     * nothing for a new parcel that states none. A new parcel's charge is split
     * over the order's shipped goods as they stand (or taxed at their highest
     * rate); a parcel already split is split again by the parts it froze.
     *
     * @param array $data The call's fields.
     * @param object|null $stored The parcel as it stands; null on create.
     * @param int $orderId Its order.
     * @param ShippingPriceEntryMode $entry The entry mode the charge is entered under.
     * @param ShippingTaxMode $mode Proportional or Highest.
     * @param ShippingTaxPart[] $frozen The parts the parcel froze; empty for a new parcel.
     *
     * @return ShippingCharge|null Null when the input is not an amount of the order's money (said to staff).
     *
     * @since  3.0.0
     */
    private static function itemsCharge(array $data, ?object $stored, int $orderId, ShippingPriceEntryMode $entry, ShippingTaxMode $mode, array $frozen): ?ShippingCharge
    {
        $field = $entry === ShippingPriceEntryMode::TaxIncluded ? 'shipping_cost_tax_incl' : 'shipping_cost_tax_excl';
        $given = \array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '';
        $text = self::moneyForStorage(
            value: $given ? $data[$field] : ($stored !== null ? (string) ($stored->{$field} ?? '0') : 0),
            orderId: $orderId,
            field: $field,
        );

        if ($text === false) {
            return null;
        }

        $currency = OrderCurrency::of(orderId: $orderId);
        $input = Money::of($text, $currency);

        return $frozen !== []
            ? ShippingTaxSplit::again(entered: $input, entry: $entry, parts: $frozen)
            : ShippingTaxSplit::charge(entered: $input, entry: $entry, mode: $mode, chain: [], goods: self::orderGoods(orderId: $orderId, currency: $currency));
    }

    /**
     * The order's shipped goods a charge follows: each line with a quantity whose
     * product is not virtual (a line whose product is gone counts as shipped),
     * with the rate and the tax rule's name it froze and its net after its own
     * discounts, in line order, as the cart hands them at checkout.
     *
     * @param int $orderId The order.
     * @param Currency $currency Its money.
     *
     * @return array<int, array{rate: string, name: string, net: Money}>
     *
     * @since  3.0.0
     */
    private static function orderGoods(int $orderId, Currency $currency): array
    {
        $db = self::db();
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['oi.tax_rate', 'oi.tax_name', 'oi.total_price_tax_excl']))
                ->from($db->quoteName(self::ITEMS_TABLE, 'oi'))
                ->join('LEFT', $db->quoteName('#__alfa_items', 'i') . ' ON ' . $db->quoteName('i.id') . ' = ' . $db->quoteName('oi.id_item'))
                ->where($db->quoteName('oi.id_order') . ' = :orderId')
                ->where($db->quoteName('oi.quantity') . ' > 0')
                ->where('COALESCE(' . $db->quoteName('i.is_virtual') . ', 0) = 0')
                ->order($db->quoteName('oi.id') . ' ASC')
                ->bind(':orderId', $orderId, ParameterType::INTEGER),
        )->loadObjectList() ?: [];

        return array_map(
            static fn (object $row): array => [
                'rate' => (string) $row->tax_rate,
                'name' => (string) $row->tax_name,
                'net' => Money::of((string) $row->total_price_tax_excl, $currency),
            ],
            $rows,
        );
    }

    /**
     * Take the figures a call leaves out from the charge its input makes: a cost
     * or a rate sent blank, or not sent at all. A figure the call states is kept,
     * and judged against the charge afterwards.
     *
     * @param array $data The call's fields, completed in place.
     * @param ShippingCharge $charge The charge the input makes.
     * @param bool $absentToo True when a figure not sent is one left out, false when it is a stored figure's to keep.
     *
     * @since  3.0.0
     */
    private static function takeFromCharge(array &$data, ShippingCharge $charge, bool $absentToo): void
    {
        $figures = [
            'shipping_cost_tax_incl' => $charge->taxIncl,
            'shipping_cost_tax_excl' => $charge->taxExcl,
            'shipping_tax_rate' => self::chargeRateText(charge: $charge),
        ];

        foreach ($figures as $field => $figure) {
            $carried = \array_key_exists($field, $data);

            if (($carried && ($data[$field] === null || $data[$field] === '')) || (!$carried && $absentToo)) {
                $data[$field] = $figure;
            }
        }
    }

    /**
     * A charge's rate as the rate column holds it: its chain's combined rate, or,
     * split over several rates, its parts' weighted rate.
     *
     * @param ShippingCharge $charge The charge.
     *
     * @since  3.0.0
     */
    private static function chargeRateText(ShippingCharge $charge): string
    {
        return $charge->parts !== [] ? ShippingTaxSplit::rateOf(parts: $charge->parts) : self::chainRateText(chain: $charge->chain);
    }

    /**
     * Why an entered charge whose tax follows the order's goods states another
     * rate than the goods give, or null when it states theirs.
     *
     * @param array $data The charge as it will be written.
     * @param ShippingCharge $charge The charge the input makes.
     *
     * @return string|null The refusal as the operator reads it, naming the split.
     *
     * @since  3.0.0
     */
    private static function itemsRateRefusal(array $data, ShippingCharge $charge): ?string
    {
        $stated = (string) $data['shipping_tax_rate'];
        $applies = self::chargeRateText(charge: $charge);

        return $stated === $applies ? null : Text::sprintf(
            'COM_ALFA_SHIPMENT_CHARGE_ITEMS_RATE',
            self::splitShown(charge: $charge),
            ExactAmount::of($applies)->text(),
            ExactAmount::of($stated)->text(),
        );
    }

    /**
     * Why an entered charge whose tax follows the order's goods is not the charge
     * its input makes over them, or null when it is: the other figure must be
     * exactly the calculation's.
     *
     * @param array $data The charge as it will be written.
     * @param ShippingCharge $charge The charge the input makes.
     * @param int $orderId Its order, whose money the figures are.
     *
     * @return string|null The refusal as the operator reads it, naming the figures and the split.
     *
     * @since  3.0.0
     */
    private static function itemsChargeRefusal(array $data, ShippingCharge $charge, int $orderId): ?string
    {
        $currency = OrderCurrency::of(orderId: $orderId);
        $gross = Money::of((string) $data['shipping_cost_tax_incl'], $currency);
        $net = Money::of((string) $data['shipping_cost_tax_excl'], $currency);

        if ($charge->taxExcl->equals($net) && $charge->taxIncl->equals($gross)) {
            return null;
        }

        return $charge->basis === ShippingChargeBasis::TaxIncluded
            ? Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_ITEMS_NOT_EXACT_INCLUDED',
                self::shown(money: $gross),
                self::shown(money: $charge->taxExcl),
                self::shown(money: $charge->tax),
                self::splitShown(charge: $charge),
                self::shown(money: $net),
            )
            : Text::sprintf(
                'COM_ALFA_SHIPMENT_CHARGE_ITEMS_NOT_EXACT_EXCLUDED',
                self::shown(money: $net),
                self::shown(money: $charge->tax),
                self::splitShown(charge: $charge),
                self::shown(money: $charge->taxIncl),
                self::shown(money: $gross),
            );
    }

    /**
     * Why a carrier's write of a charge split over several rates is not one, or
     * null when it is: the parts its order froze at placement belong to a
     * Proportional charge, add up to the net and the tax it states, and the rate
     * it states is their weighted rate.
     *
     * @param array $data The write, its costs as decimal texts.
     * @param ShippingTaxPart[] $parts The parts it states.
     * @param ShippingTaxMode $mode The shipping tax it states.
     * @param int $orderId Its order.
     *
     * @since  3.0.0
     */
    private static function carrierPartsRefusal(array $data, array $parts, ShippingTaxMode $mode, int $orderId): ?string
    {
        if ($mode !== ShippingTaxMode::Proportional) {
            return 'the tax parts belong to a charge split by the goods (proportional), and the write states the shipping tax '
                . $mode->value . '; nothing was written';
        }

        $currency = OrderCurrency::of(orderId: $orderId);
        $gross = Money::of((string) $data['shipping_cost_tax_incl'], $currency);
        $net = Money::of((string) $data['shipping_cost_tax_excl'], $currency);
        $partsNet = Money::zero($currency);
        $partsTax = Money::zero($currency);

        foreach ($parts as $part) {
            $partsNet = $partsNet->add($part->net);
            $partsTax = $partsTax->add($part->tax);
        }

        if (!$partsNet->equals($net) || !$partsTax->equals($gross->subtract($net))) {
            return sprintf(
                'the tax parts add up to %s net and %s tax, not to the charge stated (%s net, %s gross); nothing was written',
                self::shown(money: $partsNet),
                self::shown(money: $partsTax),
                self::shown(money: $net),
                self::shown(money: $gross),
            );
        }

        $rate = ShippingTaxSplit::rateOf(parts: $parts);

        return (string) $data['shipping_tax_rate'] === $rate
            ? null
            : 'the rate stated (' . (string) $data['shipping_tax_rate'] . ') is not the tax parts\' weighted rate (' . $rate . '); nothing was written';
    }

    /**
     * The refusal of a write that names tax parts that are none.
     *
     * @param array $data The write.
     *
     * @since  3.0.0
     */
    private static function partsRefusal(array $data): string
    {
        return 'the tax parts ' . var_export($data['shipping_tax_parts'] ?? null, true)
            . ' are not a list of two parts or more of the order\'s money, each at a rate of its own; nothing was written';
    }

    /**
     * The refusal of a write that names a shipping tax that is none.
     *
     * @param array $data The write.
     *
     * @since  3.0.0
     */
    private static function taxModeRefusal(array $data): string
    {
        return 'the shipping tax ' . var_export($data['shipping_tax_mode'] ?? null, true)
            . ' is none of fixed, proportional and highest; nothing was written';
    }

    /**
     * How a charge was taxed, as an operator reads it: its parts, each its net and
     * tax at its rate ('0.83 + 0.05 tax at 6%, 4.17 + 1.00 tax at 24%'), or its
     * chain ('24%', '10% then 5%', '0%').
     *
     * @param ShippingCharge $charge The charge.
     *
     * @since  3.0.0
     */
    private static function splitShown(ShippingCharge $charge): string
    {
        if ($charge->parts === []) {
            return self::chainShown(chain: $charge->chain);
        }

        return implode(', ', array_map(
            static fn (ShippingTaxPart $part): string => Text::sprintf('COM_ALFA_SHIPMENT_TAX_PART_SHOWN', self::shown(money: $part->net), self::shown(money: $part->tax), $part->rate),
            $charge->parts,
        ));
    }

    /**
     * The rates of a split charge, as an operator reads them: '6%, 24% by the
     * order's items, 21% in all'.
     *
     * @param ShippingTaxPart[] $parts The parts.
     *
     * @since  3.0.0
     */
    private static function splitRatesShown(array $parts): string
    {
        return Text::sprintf(
            'COM_ALFA_SHIPMENT_TAX_SPLIT_RATES',
            implode(', ', array_map(static fn (ShippingTaxPart $part): string => $part->rate . '%', $parts)),
            ExactAmount::of(ShippingTaxSplit::rateOf(parts: $parts))->text(),
        );
    }

    /**
     * A chain as written: a list of entries, each an exact decimal rate text
     * above zero with the name of the tax rule that applied it
     * ({"rate": "24", "name": "VAT"}). A chain frozen without names holds the
     * rate texts alone ("24"); each such entry is read as a rate no rule is
     * named for.
     *
     * @param mixed $value A list, or its JSON text.
     *
     * @return array<int, array{rate: string, name: string}>|null Null when it is not one.
     *
     * @since  2.0.0
     */
    private static function chainOf(mixed $value): ?array
    {
        $entries = \is_string($value) ? json_decode($value, true) : $value;

        if (!\is_array($entries) || !array_is_list($entries)) {
            return null;
        }

        $chain = [];

        foreach ($entries as $entry) {
            $named = \is_array($entry);
            $rate = $named ? ($entry['rate'] ?? null) : $entry;
            $name = $named ? ($entry['name'] ?? null) : '';

            if (
                ($named && \count($entry) !== 2)
                || !\is_string($rate) || preg_match('/^\d+(?:\.\d+)?$/D', $rate) !== 1 || !ExactAmount::of($rate)->isPositive()
                || !\is_string($name)
            ) {
                return null;
            }

            $chain[] = ['rate' => ExactAmount::of($rate)->text(), 'name' => $name];
        }

        return $chain;
    }

    /**
     * A parcel's stored tax chain as its entries, in the order they apply: each the rate as exact decimal text and the
     * name of the tax rule that applied it ('' for a chain that holds the rates alone). What the
     * REST order resource publishes of a parcel.
     *
     * @param string $stored The parcel's shipping_tax_chain as stored.
     *
     * @return array<int, array{rate: string, name: string}>|null Null when the stored text is not a chain.
     *
     * @since  2.2.1
     */
    public static function chainEntries(string $stored): ?array
    {
        return self::chainOf(value: $stored);
    }

    /**
     * The tax name a document line freezes for a parcel's charge: the names of
     * the rules its chain was calculated with, in the order they apply, joined
     * as the pricing engine joins combined rules. Empty when the chain names
     * none: one that holds the rates alone, a carrier's own rate, or an untaxed
     * charge.
     *
     * @param string $stored The parcel's shipping_tax_chain as stored.
     *
     * @return string The names; '' when there are none.
     *
     * @since  2.2.0
     */
    public static function chainTaxName(string $stored): string
    {
        $names = array_filter(
            array_column(self::chainOf(value: $stored) ?? [], 'name'),
            static fn (string $name): bool => $name !== '',
        );

        return implode(self::CHAIN_NAME_JOIN, $names);
    }

    /**
     * A chain as the column holds it: a JSON list of its entries, each its rate
     * and the name of its rule, whole (the column is text: a name on a fiscal
     * document is never shortened).
     *
     * @param array<int, array{rate: string, name: string}> $chain The entries, in order.
     *
     *
     * @since  2.0.0
     */
    private static function chainText(array $chain): string
    {
        return (string) json_encode(
            array_map(
                static fn (array $entry): array => ['rate' => (string) $entry['rate'], 'name' => (string) $entry['name']],
                array_values($chain),
            ),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * A chain's rates as the tax calculation is handed them, in order.
     *
     * @param array<int, array{rate: string, name: string}> $chain The entries, in order.
     *
     * @return AppliedTax[]
     *
     * @since  2.0.0
     */
    private static function applied(array $chain): array
    {
        return array_map(
            static fn (array $entry): AppliedTax => new AppliedTax(id: 0, name: $entry['name'], rate: (float) $entry['rate'], jurisdiction: 'national'),
            $chain,
        );
    }

    /**
     * A chain's combined rate as the rate column holds it ('15.500' for 10%
     * then 5%), for display, reporting and reconciliation only.
     *
     * @param array<int, array{rate: string, name: string}> $chain The entries, in order.
     *
     *
     * @since  2.0.0
     */
    private static function chainRateText(array $chain): string
    {
        return (string) self::rateText(value: round(PriceComputationEngine::chainRate(appliedTaxes: self::applied(chain: $chain)), 3));
    }

    /**
     * A chain as an operator reads it: '24%', or '10% then 5%'.
     *
     * @param array<int, array{rate: string, name: string}> $chain The entries, in order.
     *
     *
     * @since  2.0.0
     */
    private static function chainShown(array $chain): string
    {
        $shown = '';

        foreach (array_column($chain, 'rate') as $rate) {
            $shown = $shown === '' ? $rate . '%' : Text::sprintf('COM_ALFA_SHIPMENT_TAX_CHAIN_THEN', $shown, $rate . '%');
        }

        return $shown === '' ? '0%' : $shown;
    }

    /**
     * The refusal of a write that names a chain that is none.
     *
     * @param array $data The write.
     *
     *
     * @since  2.0.0
     */
    private static function chainRefusal(array $data): string
    {
        return 'the tax chain ' . var_export($data['shipping_tax_chain'] ?? null, true)
            . ' is not an ordered list of rates whose combined rate is the rate stated; nothing was written';
    }

    /**
     * The entry mode a charge is entered under when the parcel holds none of
     * its own: its method's, at this moment; frozen with it.
     *
     * @param int $methodId The parcel's shipping method.
     * @param int $orderId Its order.
     *
     *
     * @since  2.0.0
     */
    private static function entryMode(int $methodId, int $orderId): ShippingPriceEntryMode
    {
        $currency = OrderCurrency::of(orderId: $orderId);

        return (new ShippingPriceEntryModeResolver())->resolve(new ShipmentPricingContext(
            methodId: $methodId,
            destination: [],
            audience: PriceContext::forIndex(currencyId: (int) $currency->getId(), placeId: 0, usergroupId: 0),
            currency: $currency,
        ));
    }

    /**
     * How a carrier's write says its figures were formed: the basis the order
     * froze at placement when the write carries it, and otherwise the carrier's
     * own statement. Null when the write names a basis that is none.
     *
     * @param array $data The carrier's write.
     *
     *
     * @since  2.0.0
     */
    private static function carrierBasis(array $data): ?ShippingChargeBasis
    {
        return \array_key_exists('shipping_charge_basis', $data)
            ? ShippingChargeBasis::tryFrom((string) $data['shipping_charge_basis'])
            : ShippingChargeBasis::CarrierStated;
    }

    /**
     * The refusal of a write that names a basis that is none.
     *
     * @param array $data The write.
     *
     *
     * @since  2.0.0
     */
    private static function basisRefusal(array $data): string
    {
        return 'the charge basis ' . var_export($data['shipping_charge_basis'] ?? null, true)
            . ' is none of tax_included, tax_excluded or carrier_stated; nothing was written';
    }

    /**
     * An amount as an operator reads it: at its money's places.
     *
     * @param Money $money The amount.
     *
     *
     * @since  2.0.0
     */
    private static function shown(Money $money): string
    {
        return number_format($money->getAmount(), $money->getCurrency()->getDecimalPlaces(), '.', '');
    }

    /**
     * A VAT rate as the column holds it, or null when the value is not one.
     *
     * @param mixed $value A rate as stated: a number or a decimal text; blank = 0.
     *
     * @return string|null The rate at three places ('24.000'); null when it is not a
     *                     percentage of zero or more with at most three decimal places.
     *
     * @since  2.0.0
     */
    private static function rateText(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            $value = 0;
        }

        if ((\is_float($value) && !is_finite($value))
            || !(\is_int($value) || \is_float($value) || (\is_string($value) && preg_match('/^\d+(?:\.\d+)?$/D', $value) === 1))) {
            return null;
        }

        $exact = ExactAmount::ofNumber($value);

        if ($exact->isNegative() || StoredDecimal::refusal(value: $exact, precision: 10, scale: 3) !== null) {
            return null;
        }

        return StoredDecimal::of($exact, precision: 10, scale: 3);
    }

    /**
     * Update an existing order shipment record.
     *
     * If 'items' key is present, item assignments are updated.
     *
     * A charge an operator or a REST client changes is judged whole: a figure
     * the call omits is the row's own, and the charge is checked through the
     * ordered rates the parcel froze, under the entry mode it froze (the
     * shop's, which it then keeps, when it held a carrier's statement); its
     * rate cannot change, and a taxed parcel with no frozen rates refuses the
     * change. A charge split over several rates is split again by the parts it
     * froze, and the figures the call leaves out are that split's. A change of
     * nothing in the charge (tracking, status) is not judged and leaves it as it
     * stands. A carrier's change is taken as stated and makes the parcel's
     * charge carrier-stated, at its one rate.
     *
     * @param int $id Shipment row PK
     * @param array $data Fields to update. 'id_order' is REQUIRED.
     * @param bool $entered True for a change an operator or a REST client entered.
     * @param string $writer The shipping plugin updating through its builder: only a parcel recorded as its own,
     *                       moved only to another method of its own ({@see self::writerRefusal()}).
     *
     * @return bool True on success
     *
     * @throws OrderCurrencyException When the order names no currency: nothing is written.
     *
     * @since  1.0.0
     */
    public static function update(int $id, array $data, bool $entered = false, string $writer = ''): bool
    {
        if ($id <= 0) {
            self::warn('update(): invalid shipment ID');
            return false;
        }

        $orderId = (int) ($data['id_order'] ?? 0);

        if ($orderId <= 0) {
            self::warn('update(): id_order is required for activity logging');
            return false;
        }

        // No shipment row of an order that names no currency is written.
        OrderCurrency::of(orderId: $orderId);

        // As create(): a status that is none of the ledger's words is refused before anything reads it.
        $unknown = self::statusRefusal(data: $data);

        if ($unknown !== null) {
            self::warn(message: $unknown, context: 'update()');

            return false;
        }

        // One transaction: the row, its item assignments, its timeline row and the automation it owes commit
        // together, as in updateIfStatus().
        $db = self::db();
        $db->transactionStart(true);

        try {
            // The order row first, as every writer of an order takes it (see create()).
            self::lockOrderRow(orderId: $orderId);
            $written = self::writeUpdate(id: $id, orderId: $orderId, data: $data, entered: $entered, writer: $writer);

            if ($written === null) {
                TransactionState::rollBackLevel($db);

                return false;
            }

            self::writeConsequences(orderId: $orderId, written: $written, byHand: self::byHand(staff: $entered, writer: $writer));
        } catch (Throwable $e) {
            TransactionState::rollBackLevel($db, $e);

            throw $e;
        }

        TransactionState::commitLevel($db);

        return true;
    }

    /**
     * The row half of an update: the shipment row and its item assignments.
     *
     * {@see self::updateIfStatus()} runs it under the row lock, so the status
     * it checked is the status it replaces.
     *
     * @param int $id Shipment row PK.
     * @param int $orderId Its order.
     * @param array $data Fields to update; 'items' re-assigns the parcel's lines.
     * @param bool $entered True for a change an operator or a REST client entered.
     * @param string $writer The shipping plugin updating through its builder or its compare-and-set: held to
     *                       {@see self::writerRefusal()}.
     *
     * @return array|null What writeConsequences() reports on, or null when nothing was written.
     *
     * @since  2.0.0
     */
    private static function writeUpdate(int $id, int $orderId, array $data, bool $entered = false, string $writer = ''): ?array
    {
        // Extract items before DB save; how a charge was formed and taxed, and
        // with which rates, is decided below, never by a caller.
        $selectedItems = $data['items'] ?? null;
        unset($data['items'], $data['shipping_charge_basis'], $data['shipping_tax_chain'], $data['shipping_tax_mode'], $data['shipping_tax_parts']);

        $data[self::PK] = $id;

        $oldSnapshot = self::getRaw($id);

        // A row's charge is completed and judged from the row itself.
        if ($oldSnapshot === null) {
            self::warn(message: Text::sprintf('COM_ALFA_SHIPMENT_NOT_FOUND', $id), context: 'update()');
            return null;
        }

        // A shipping plugin's update (the writer named): its own parcels only, moved only to its own methods.
        $notTheirs = $writer !== '' ? self::writerRefusal(stored: $oldSnapshot, data: $data, writer: $writer) : null;

        if ($notTheirs !== null) {
            self::warn(message: $notTheirs, context: 'update()');
            return null;
        }

        // The ledger decides the plugin a parcel records; a caller's value is never read.
        unset($data['shipment_method_type']);

        // A parcel stays with the order it was recorded on: no screen or API call offers the move, and a parcel that
        // left would leave its order with no trace of it.
        if ($entered && (int) ($data['id_order'] ?? 0) !== (int) $oldSnapshot->id_order) {
            self::warn(message: Text::sprintf('COM_ALFA_SHIPMENT_OF_ANOTHER_ORDER', $id, (int) $oldSnapshot->id_order), context: 'update()');
            return null;
        }

        $oldItemQuantities = self::getItemQuantities($id);

        // A change an operator or a REST client enters to a charge split over several rates is split again as it was
        // split, by the goods' value each part was frozen with (ShippingTaxSplit::again()), under the entry mode the
        // parcel froze. A figure it leaves blank or does not send is taken from that split: the parcel's own figure
        // would belong to its old charge, and a split charge is never stated whole by hand.
        $frozenParts = ShippingTaxPart::listOf(value: (string) ($oldSnapshot->shipping_tax_parts ?? '[]'), currency: OrderCurrency::of(orderId: $orderId)) ?? [];
        $itemsCharge = null;

        if ($entered && $frozenParts !== [] && self::chargeCarried(data: $data)) {
            $itemsCharge = self::itemsCharge(
                data: $data,
                stored: $oldSnapshot,
                orderId: $orderId,
                entry: ShippingChargeBasis::from((string) $oldSnapshot->shipping_charge_basis)->mode()
                    ?? self::entryMode(methodId: (int) ($data['id_shipment_method'] ?? $oldSnapshot->id_shipment_method), orderId: $orderId),
                mode: ShippingTaxMode::Proportional,
                frozen: $frozenParts,
            );

            if ($itemsCharge === null) {
                return null;
            }

            self::takeFromCharge(data: $data, charge: $itemsCharge, absentToo: true);
        }

        // A net left blank is untaxed; a figure this call does not carry is the row's own. A parcel moved to another
        // method, or given other lines, is judged by the method's categories and the products' shipping lists as a new
        // one is.
        $methodChanges = \array_key_exists('id_shipment_method', $data) && (int) $data['id_shipment_method'] !== (int) $oldSnapshot->id_shipment_method;
        $refusal = self::readCharge(data: $data, stored: $oldSnapshot)
            ?? ($methodChanges || \is_array($selectedItems) ? self::methodRefusal(
                orderId: $orderId,
                methodId: (int) ($data['id_shipment_method'] ?? $oldSnapshot->id_shipment_method),
                items: \is_array($selectedItems) ? $selectedItems : $oldItemQuantities,
            ) : null);

        if ($refusal !== null) {
            self::warn(message: $refusal, context: 'update()');
            return null;
        }

        // Money -> the column's decimal, refusing a currency the order is not in
        foreach (['shipping_cost_tax_incl', 'shipping_cost_tax_excl'] as $costField) {
            if (!array_key_exists($costField, $data)) {
                continue;
            }

            $stored = self::moneyForStorage(value: $data[$costField], orderId: $orderId, field: $costField);

            if ($stored === false) {
                return null;
            }

            $data[$costField] = $stored;
        }

        // A charge is judged when this call changes it: an edit of the tracking
        // or the status leaves the row's charge as it stands.
        if (self::chargeChanges(data: $data, stored: $oldSnapshot)) {
            // An operator's change is judged on the entry mode the parcel froze,
            // and on the shop's when the parcel holds a carrier's statement: a
            // changed charge is no longer the carrier's. A carrier's change is
            // its own statement. A change of nothing in the charge keeps it,
            // and its basis, as they stand.
            $frozen = ShippingChargeBasis::from((string) $oldSnapshot->shipping_charge_basis);
            $mode = $frozen->mode() ?? self::entryMode(methodId: (int) ($data['id_shipment_method'] ?? $oldSnapshot->id_shipment_method), orderId: $orderId);
            $data['shipping_charge_basis'] = $entered ? ShippingChargeBasis::ofMode($mode)->value : ShippingChargeBasis::CarrierStated->value;
            // An operator's change is taxed with the ordered rates the parcel
            // froze, never the combined rate and never today's rules, and it
            // cannot change them: its rate stays. A carrier's change is taxed at
            // the one rate it states.
            $frozenChain = self::chainOf(value: (string) $oldSnapshot->shipping_tax_chain) ?? [];
            $chain = $entered ? $frozenChain : self::carrierChain(data: $data);
            $data['shipping_tax_chain'] = self::chainText(chain: $chain ?? []);

            // A charge split over several rates keeps its split, its parts worked out again for the new figures; a
            // carrier's change is its own statement at its one rate, so the parcel then holds no parts and is fixed.
            if ($itemsCharge !== null) {
                $data['shipping_tax_parts'] = ShippingTaxPart::listText(parts: $itemsCharge->parts);
            } elseif (!$entered) {
                $data['shipping_tax_parts'] = ShippingTaxPart::listText(parts: []);
                $data['shipping_tax_mode'] = ShippingTaxMode::Fixed->value;
            }

            $refusal = ($entered ? self::frozenRateRefusal(id: $id, data: $data, stored: $oldSnapshot, chain: $frozenChain, parts: $frozenParts) : null)
                ?? self::chargeRefusal(data: $data, orderId: $orderId)
                ?? ($itemsCharge !== null
                    ? self::itemsChargeRefusal(data: $data, charge: $itemsCharge, orderId: $orderId)
                    : ($entered ? self::enteredChargeRefusal(data: $data, mode: $mode, chain: $chain, orderId: $orderId) : null));

            if ($refusal !== null) {
                self::warn(message: $refusal, context: 'update()');
                return null;
            }
        }

        // Re-snapshot when the method CHANGES: the old guard filled a
        // BLANK name only, so an edit that re-pointed the method kept the
        // previous one's name against the new id.
        if (!empty($data['id_shipment_method'])) {
            $movedTo = (int) $data['id_shipment_method'];
            $movedFrom = (int) ($oldSnapshot->id_shipment_method ?? 0);

            if ($movedFrom !== $movedTo || empty($data['shipment_method_name'])) {
                $data['shipment_method_name'] = self::resolveMethodName('Shipment', $movedTo);
            }

            // The type records the plugin the parcel was booked with: it moves with the id only (or fills a row that
            // records none), never with a later edit of the method's own type. A shipping plugin's update (the
            // writer named) never changes it: writerRefusal() let through only a move to another method of its own.
            if ($writer === '' && ($movedFrom !== $movedTo || (string) ($oldSnapshot->shipment_method_type ?? '') === '')) {
                $data['shipment_method_type'] = self::resolveMethodType('Shipment', $movedTo);
            }
        }

        $success = self::saveToTable($data);

        if (!$success) {
            return null;
        }

        // A parcel whose lines are not written is not changed: the caller rolls its row back.
        if ($selectedItems !== null && !self::assignItems($id, $orderId, $selectedItems)) {
            return null;
        }

        return ['data' => $data, 'old' => $oldSnapshot, 'oldItems' => $oldItemQuantities, 'items' => $selectedItems];
    }

    /**
     * Why a shipping plugin may not make this write, or null. Asked by writeUpdate(), assignItems() and delete()
     * when the write names its writer (ShipmentsPlugin::shipmentUpdate(), settleAttempt(), assignShipmentItems(),
     * deleteShipment()): a plugin acts only on the parcels recorded as its own, moves one only to another method of its
     * own, and never names another plugin for it. A parcel that records no plugin is no plugin's, as the action registry reads it. Staff
     * writes and core's name no writer and are not asked.
     *
     * @param object $stored The parcel as stored.
     * @param array $data The update payload.
     * @param string $writer The shipping plugin's element.
     *
     * @return string|null Why the write is refused, or null when it may proceed.
     *
     * @since  2.2.0
     */
    private static function writerRefusal(object $stored, array $data, string $writer): ?string
    {
        $id = (int) ($stored->id ?? 0);
        $recorded = (string) ($stored->shipment_method_type ?? '');

        if ($recorded !== $writer) {
            return sprintf(
                'shipment #%d is not a parcel of the %s plugin (%s): a shipping plugin acts only on its own parcels; nothing was changed',
                $id,
                $writer,
                $recorded !== '' ? $recorded : 'no plugin',
            );
        }

        if (array_key_exists('shipment_method_type', $data) && (string) $data['shipment_method_type'] !== $writer) {
            return sprintf(
                'shipment #%d is written by %s and keeps it: a shipping plugin cannot record %s for it; nothing was changed',
                $id,
                $writer,
                (string) $data['shipment_method_type'] !== '' ? (string) $data['shipment_method_type'] : 'no plugin',
            );
        }

        $movedTo = (int) ($data['id_shipment_method'] ?? 0);

        if ($movedTo > 0 && $movedTo !== (int) ($stored->id_shipment_method ?? 0)) {
            $target = self::resolveMethodType('Shipment', $movedTo);

            if ($target !== $writer) {
                return sprintf(
                    'shipment #%d is written by %s and keeps it: method #%d is a method of %s, so the shipment cannot move to it; nothing was changed',
                    $id,
                    $writer,
                    $movedTo,
                    $target !== '' ? $target : 'no plugin',
                );
            }
        }

        return null;
    }

    /**
     * Whether a write is a person's, which the timeline's entry tells its listeners: one of core's staff entry points
     * ($staff), or a button of the Standard method, whose parcels only staff move. Another shipping plugin's write is
     * the plugin's own.
     *
     * @param bool $staff The write of a staff entry point.
     * @param string $writer The shipping plugin writing, '' for none.
     *
     * @since  3.0.0
     */
    private static function byHand(bool $staff, string $writer): bool
    {
        return $staff || $writer === 'standard';
    }

    /**
     * What a written update owes, written inside its transaction before the commit, so it commits with the row:
     * its timeline entry, then, when the write changed the status and the method maps the new one, the
     * shipment.automation single, run once the outermost transaction committed and Alfa's named locks are released
     * ({@see ShipmentAutomation}). The order's status in its payload is the transaction's read of it: this ledger
     * takes no order lock.
     *
     * @param int $orderId The shipment's order.
     * @param array $written What writeUpdate() answered.
     * @param bool $byHand Whether a person wrote it ({@see self::byHand()}).
     *
     * @since  2.2.0
     */
    private static function writeConsequences(int $orderId, array $written, bool $byHand): void
    {
        $id = (int) $written['data'][self::PK];
        $data = $written['data'];
        $oldSnapshot = $written['old'];
        $oldItemQuantities = $written['oldItems'];
        $selectedItems = $written['items'];

        // Diff ONLY the fields this call actually carries. The builder sends just
        // what was set, so diffing the whole list would read every absent column
        // as '' (buildDiff defaults a miss to '') and log a phantom change.
        $trackFields = array_intersect([
            'shipping_cost_tax_incl', 'shipping_cost_tax_excl', 'shipping_tax_rate', 'shipping_charge_basis', 'shipping_tax_chain',
            'shipping_tax_mode', 'shipping_tax_parts',
            'id_shipment_method', 'shipment_method_name',
            'tracking_number', 'carrier_name', 'weight', 'status',
            'shipped', 'delivered',
        ], array_keys($data));

        $changes = AlfaHelper::buildDiff($oldSnapshot, $data, $trackFields);

        if ($selectedItems !== null) {
            // Diff [linePK => qty] maps of what was actually recorded, so a
            // split-quantity change on the same lines is visible too.
            $newItemQuantities = self::getItemQuantities($id);
            ksort($oldItemQuantities);
            ksort($newItemQuantities);

            if ($oldItemQuantities !== $newItemQuantities) {
                $changes['assigned_items'] = [
                    'from' => $oldItemQuantities,
                    'to' => $newItemQuantities,
                ];
            }
        }

        if (!empty($changes)) {
            $changedKeys = implode(', ', array_keys($changes));
            OrderModel::logOrderActivity(
                $orderId,
                'shipment.edited',
                "Edited shipment #{$id}: {$changedKeys}",
                $changes,
                $id,
                byHand: $byHand,
            );
        }

        // Method-mapped order automation: AFTER the activity log so the edit
        // row exists before the transition writes its own entries. The map is
        // read from the snapshot's method, as the automation reads it.
        $from = (string) ($oldSnapshot->status ?? '');
        $to = (string) ($data['status'] ?? $from);
        $methodId = (int) ($oldSnapshot->id_shipment_method ?? 0);

        if (\array_key_exists('status', $data) && $to !== $from && self::automationMethod(methodId: $methodId, status: $to) !== null) {
            BackgroundWork::core()->task(ShipmentAutomation::NAME)->about('order', $orderId)->with([
                'shipment' => $id,
                'method' => $methodId,
                'from' => $from,
                'to' => $to,
                'order_status' => self::orderStatus(orderId: $orderId),
            ])->enqueue();
        }

        // The order's shipping method follows its latest live parcel (OrderMethods): a parcel cancelled, returned
        // or moved to another method moves the order's.
        OrderMethods::followShipments(orderId: $orderId);
    }

    /**
     * Shipment-method automation: move the ORDER when a shipment entered a
     * phase the method has mapped. What the shipment.automation single runs
     * once the write committed and Alfa's named locks are released, after its
     * guards ({@see ShipmentAutomation}).
     *
     * The map is PLUGIN-DECLARED: each shipment plugin's params/params.xml
     * exposes only the phases its lifecycle reaches, as fields named
     * `status_on_<status>` (stored in the method's params JSON), read when it
     * runs. This helper executes through Transition, so stock, downloads,
     * emails and the activity log can never diverge from a manual admin
     * change. Guards inherited from the builder: same-status = no-op
     * (duplicate callbacks harmless) and no automatic exit from the cancelled
     * family (no force() here, ever).
     *
     * Drives ONLY #__alfa_orders.id_order_status via Transition; fulfilment
     * fields derive from the shipment status write itself (OrdersModel) and
     * must never be touched here. update()-only, like payments: create()
     * stays clean. A failure is logged and reaches the task, which retries it.
     *
     * @param int $orderId Order PK.
     * @param int $shipmentId The shipment row.
     * @param int $methodId The row's method, as the write read it.
     * @param string $oldStatus Previous status.
     * @param string $newStatus New status.
     * @param int|null $expectedOrderStatus The status the order must still be in, checked under the order row lock
     *                                      (Transition::expectStatus()); null for none.
     *
     * @return string What the ask came to: one of Transition's OUTCOME_ constants (busy: asking again may move it;
     *                superseded: the order was no longer in the expected status, nothing moved).
     *
     * @since  2.0.0
     */
    public static function applyStatusAutomation(int $orderId, int $shipmentId, int $methodId, string $oldStatus, string $newStatus, ?int $expectedOrderStatus = null): string
    {
        try {
            $method = $newStatus !== $oldStatus && $orderId > 0 ? self::automationMethod(methodId: $methodId, status: $newStatus) : null;

            if ($method === null) {
                return Transition::OUTCOME_UNMOVED;
            }

            $transition = Transition::for($orderId)
                ->to($method['target'])
                ->byPlugin($method['type'])
                ->note('Shipment #' . $shipmentId . ' -> ' . $newStatus);

            if ($expectedOrderStatus !== null) {
                $transition->expectStatus($expectedOrderStatus);
            }

            $outcome = $transition->outcome(moved: $transition->save());

            if ($outcome === Transition::OUTCOME_UNMOVED) {
                self::reportMoveNotMade(
                    orderId:        $orderId,
                    targetStatusId: $method['target'],
                    cause:          'shipment #' . $shipmentId . ' -> ' . $newStatus,
                );
            }

            return $outcome;
        } catch (Throwable $e) {
            // Throwable, not Exception: the shipment row is committed by the time this runs. The failure is logged here,
            // as before, and reaches the task, which retries it.
            Log::add(
                entry:    'Shipment status automation failed for order ' . $orderId . ': ' . ErrorText::of($e),
                priority: Log::ERROR,
                category: 'com_alfa.orders',
            );

            throw $e;
        }
    }

    /**
     * The order status a shipment method's map moves the order to when a shipment of the method reaches a status, with
     * the method's type; null when the map moves nothing (no such method, or no status_on_<status>).
     *
     * @param int $methodId The shipment method.
     * @param string $status The status reached.
     *
     * @return array{type: string, target: int}|null
     *
     * @since  2.2.0
     */
    private static function automationMethod(int $methodId, string $status): ?array
    {
        if ($methodId <= 0 || $status === '') {
            return null;
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['type', 'params']))
            ->from($db->quoteName('#__alfa_shipments'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $methodId, ParameterType::INTEGER);
        $method = $db->setQuery(query: $query)->loadObject();

        if ($method === null) {
            return null;
        }

        $params = json_decode((string) $method->params, true) ?: [];
        $target = (int) ($params['status_on_' . $status] ?? 0);

        return $target > 0 ? ['type' => (string) $method->type, 'target' => $target] : null;
    }

    /**
     * The order's status as the open transaction reads it.
     *
     * @param int $orderId The order.
     *
     * @since  2.2.0
     */
    private static function orderStatus(int $orderId): int
    {
        $db = self::db();

        return (int) $db->setQuery(
            'SELECT ' . $db->quoteName('id_order_status') . ' FROM ' . $db->quoteName('#__alfa_orders')
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $orderId,
        )->loadResult();
    }

    /**
     * The status a shipment row holds now, or null when the row no longer exists: what the guards of the automation a
     * write owes compare with the status the write left.
     *
     * @param int $id Shipment row PK.
     *
     * @since  2.2.0
     */
    public static function statusOf(int $id): ?string
    {
        $db = self::db();
        $status = $db->setQuery(
            'SELECT ' . $db->quoteName('status') . ' FROM ' . $db->quoteName(self::TABLE)
            . ' WHERE ' . $db->quoteName(self::PK) . ' = ' . $id,
        )->loadResult();

        return $status === null ? null : (string) $status;
    }

    /**
     * Record that a status automation's move was not made.
     *
     * The transition refused it (the reason is on the order's timeline and in
     * the log) or another writer held the order. An order that already stands
     * in the target status lost nothing, and is not reported.
     *
     * @param int $orderId The order.
     * @param int $targetStatusId The status the automation asked for.
     * @param string $cause What asked for it.
     *
     *
     * @since  2.0.0
     */
    private static function reportMoveNotMade(int $orderId, int $targetStatusId, string $cause): void
    {
        try {
            $db = self::db();
            $db->setQuery(
                'SELECT ' . $db->quoteName('id_order_status') . ' FROM ' . $db->quoteName('#__alfa_orders')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $orderId,
            );

            if ((int) $db->loadResult() === $targetStatusId) {
                return;
            }

            Log::add(
                entry:    "Status automation did not move order {$orderId} to status {$targetStatusId} ({$cause}).",
                priority: Log::WARNING,
                category: 'com_alfa.orders',
            );
        } catch (Throwable) {
            // A report that cannot be written changes nothing that happened.
        }
    }

    /**
     * Compare-and-set: apply this update ONLY while the row still holds an
     * expected status.
     *
     * The shipment answer to "did my write land, or had the row already
     * moved?". Carriers redeliver webhooks: a second 'delivered' push, or one
     * racing an admin who marked it delivered by hand, must not run the
     * delivered automation twice: the customer gets two emails, and on an
     * order carrying downloads the grant fires again.
     *
     * NOT a general "update with a guard": the expected status is the whole
     * point, so a caller that does not care what it is replacing wants
     * {@see self::update()} instead.
     *
     * @param int $id Shipment row PK
     * @param array $data Update payload; must carry id_order
     * @param string $expectedStatus The status the row must still hold
     * @param string $writer The shipping plugin writing through this door (its builder's saveVerdict(),
     *                       settleAttempt()): held to the plain update's rule ({@see self::writerRefusal()}), so a
     *                       refused write is WRITE_FAILED. '' for staff and for core.
     *
     * @return int WRITE_OK | WRITE_RACED (row moved, nothing written) | WRITE_FAILED
     *
     * @throws OrderCurrencyException When the order names no currency: nothing is written.
     *
     * @since  2.0.0
     */
    public static function updateIfStatus(int $id, array $data, string $expectedStatus, string $writer = ''): int
    {
        return self::updateIfStatusWrite(id: $id, data: $data, expectedStatus: $expectedStatus, writer: $writer);
    }

    /**
     * The compare-and-set of {@see self::updateIfStatus()}, and of the builder's saveVerdict(), which hands it the
     * staged payload's merge.
     *
     * @param int $id Shipment row PK
     * @param array $data Update payload; must carry id_order
     * @param string $expectedStatus The status the row must still hold
     * @param string $writer The shipping plugin writing, or '' for staff and for core
     * @param ?Closure $payloadMerge fn(): string, the builder's staged payload merged against the stored one
     *                               ({@see self::payloadMergeFor()}): run with the row held and its status confirmed,
     *                               its answer written as plugin_data in the same UPDATE. null writes no payload.
     *
     * @return int WRITE_OK | WRITE_RACED (row moved, nothing written) | WRITE_FAILED
     *
     * @throws OrderCurrencyException When the order names no currency: nothing is written.
     *
     * @since  3.0.0
     */
    private static function updateIfStatusWrite(int $id, array $data, string $expectedStatus, string $writer = '', ?Closure $payloadMerge = null): int
    {
        $orderId = (int) ($data['id_order'] ?? 0);

        if ($id <= 0 || $orderId <= 0) {
            self::warn('updateIfStatus(): id and id_order are required');

            return self::WRITE_FAILED;
        }

        // No shipment row of an order that names no currency is written.
        OrderCurrency::of(orderId: $orderId);

        // As create(): a status that is none of the ledger's words is refused before anything reads it.
        $unknown = self::statusRefusal(data: $data);

        if ($unknown !== null) {
            self::warn(message: $unknown, context: 'updateIfStatus()');

            return self::WRITE_FAILED;
        }

        $db = self::db();
        $nested = TransactionState::isOpen($db);

        $db->transactionStart(true);

        try {
            // The order row first, as every writer of an order takes it (see create()), then the parcel.
            self::lockOrderRow(orderId: $orderId);

            // Read the CURRENT status inside the transaction, with the row
            // held. Read outside it and a carrier's second delivery
            // notification can pass the check while the first is still
            // committing: both then fire the delivered automation.
            $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName('status'))
                    ->from($db->quoteName(self::TABLE))
                    ->where($db->quoteName(self::PK) . ' = ' . $id)
                . ' FOR UPDATE',
            );

            $current = (string) $db->loadResult();

            if ($current !== $expectedStatus) {
                TransactionState::rollBackLevel($db);

                return self::WRITE_RACED;
            }

            // A builder's staged payload is merged now, with the row held and
            // its status confirmed, and goes out in this UPDATE with the status.
            if ($payloadMerge !== null) {
                $data['plugin_data'] = $payloadMerge();
            }

            // The row is written while it is still held, the same write
            // update() makes: a second delivery queued on the lock then reads
            // the status this one wrote, and is the lost race.
            $written = self::writeUpdate(id: $id, orderId: $orderId, data: $data, writer: $writer);

            if ($written === null) {
                TransactionState::rollBackLevel($db);

                return self::WRITE_FAILED;
            }

            // What the write owes commits with it.
            self::writeConsequences(orderId: $orderId, written: $written, byHand: self::byHand(staff: false, writer: $writer));
        } catch (Throwable $e) {
            // A failure that ended the caller's transaction too is the
            // caller's to hear: a refusal would let it commit work the server
            // has already discarded.
            if (TransactionState::rollBackLevel($db, $e) && $nested) {
                throw $e;
            }

            LedgerFailures::note();
            self::warnFailure(message: 'updateIfStatus() failed', failure: $e, shown: StaffWords::of('COM_ALFA_REFUSE_NOT_SAVED'));

            return self::WRITE_FAILED;
        }

        // After the try: a COMMIT that fails is closed by commitLevel() itself,
        // and reaches the caller. The automation's single runs once the
        // outermost transaction committed and Alfa's named locks are released.
        TransactionState::commitLevel($db);

        return self::WRITE_OK;
    }

    /**
     * Delete a shipment row.
     *
     * A parcel that left (shipped, delivered or returned), whatever its status was changed to since, stays on its
     * order as its record ({@see self::deleteRefusal()}), judged under the order's lock. One recorded by mistake is set
     * to cancelled.
     *
     * @param int $id Shipment row PK
     * @param int $orderId Order PK (for activity log)
     * @param string $writer The shipping plugin deleting (ShipmentsPlugin::deleteShipment()): only a parcel
     *                       recorded as its own ({@see self::writerRefusal()}). '' for staff and for core.
     *
     * @return bool True on success
     *
     * @throws OrderCurrencyException When the order names no currency: nothing is removed.
     *
     * @since  1.0.0
     */
    public static function delete(int $id, int $orderId, string $writer = ''): bool
    {
        $shipment = self::getRaw($id);

        // No shipment row of an order that names no currency is removed.
        OrderCurrency::of(orderId: (int) ($shipment->id_order ?? $orderId));

        // A shipping plugin deletes only its own parcels: another plugin's parcel, or one that records none, is
        // refused.
        if ($writer !== '') {
            $notTheirs = $shipment ? self::writerRefusal(stored: $shipment, data: [], writer: $writer) : Text::sprintf('COM_ALFA_SHIPMENT_NOT_FOUND', $id);

            if ($notTheirs !== null) {
                self::warn(message: $notTheirs, context: 'delete()');

                return false;
            }
        }

        // The item assignments, the row and its timeline row go together.
        $db = self::db();
        $db->transactionStart(true);

        try {
            // The order row first, as every writer of an order takes it (see create()), and the parcel as it stands
            // under that lock.
            self::lockOrderRow(orderId: (int) ($shipment->id_order ?? $orderId));
            $shipment = self::getRaw($id);
            $refusal = $shipment !== null ? self::deleteRefusal(parcel: $shipment) : null;

            if ($refusal !== null) {
                TransactionState::rollBackLevel($db);
                self::warn(message: $refusal, context: 'delete()');

                return false;
            }

            // Clear item assignments first (FK integrity)
            self::clearItemAssignments($id, $orderId);

            if (!self::deleteFromTable($id)) {
                TransactionState::rollBackLevel($db);

                return false;
            }

            // The order's shipping method follows the parcels that are left (OrderMethods).
            OrderMethods::followShipments(orderId: $orderId);

            if ($shipment) {
                $methodName = $shipment->shipment_method_name ?? '';
                $costIncl = number_format((float) ($shipment->shipping_cost_tax_incl ?? 0), 2);

                OrderModel::logOrderActivity(
                    $orderId,
                    'shipment.deleted',
                    "Deleted shipment: {$methodName} - {$costIncl}",
                    [
                        'shipping_cost_tax_incl' => (float) ($shipment->shipping_cost_tax_incl ?? 0),
                        'shipment_method_name' => $methodName,
                        'id_shipment_method' => (int) ($shipment->id_shipment_method ?? 0),
                        'tracking_number' => $shipment->tracking_number ?? '',
                    ],
                    $id,
                    // A plugin names itself; only staff's doors delete without a name.
                    byHand: self::byHand(staff: $writer === '', writer: $writer),
                );
            }
        } catch (Throwable $e) {
            TransactionState::rollBackLevel($db, $e);

            throw $e;
        }

        TransactionState::commitLevel($db);

        return true;
    }

    /**
     * Why a parcel is not deleted, in the reader's language, or null when it may be
     * ({@see OrderEvidence::parcelStays()}). Read under the order's lock.
     *
     * What to do is said only where it helps: a parcel recorded by mistake is set to cancelled, which one cancelled
     * already is, and a status this ledger does not write does not say whether the parcel left.
     *
     * @param object $parcel The row as it stands.
     *
     * @since  3.0.0
     */
    private static function deleteRefusal(object $parcel): ?string
    {
        if (!OrderEvidence::parcelStays(parcel: $parcel)) {
            return null;
        }

        $id = (int) $parcel->id;
        $status = (string) ($parcel->status ?? '');

        return match ($status) {
            self::STATUS_SHIPPED, self::STATUS_DELIVERED, self::STATUS_RETURNED,
            self::STATUS_PENDING, self::STATUS_ON_HOLD => Text::sprintf('COM_ALFA_SHIPMENT_DELETE_LEFT', $id, OrderEvidence::statusName(status: $status)),
            self::STATUS_CANCELLED => Text::sprintf('COM_ALFA_SHIPMENT_DELETE_LEFT_CANCELLED', $id),
            '' => Text::sprintf('COM_ALFA_SHIPMENT_DELETE_STATUS_NONE', $id),
            default => Text::sprintf('COM_ALFA_SHIPMENT_DELETE_STATUS_UNKNOWN', $id, $status),
        };
    }

    //  Static read API

    /**
     * Load a single shipment with method params.
     *
     * ->params is the shipment method's record, or null when the shipment names no method, the method's row is gone,
     * or it cannot be read (logged): never Joomla's blank new record for id 0, and never the model's false
     * ({@see MethodRecord::of()}, the one reader of both kinds).
     *
     * @param int $id Shipment row PK
     *
     * @return object|null Shipment with ->params, or null
     *
     * @since  1.0.0
     */
    public static function get(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select('a.*')
            ->from($db->quoteName(self::TABLE, 'a'))
            ->where($db->quoteName('a.id') . ' = ' . (int) $id);

        $db->setQuery($query);
        $shipment = $db->loadObject();

        if (!$shipment) {
            return null;
        }

        $shipment->params = MethodRecord::of(kind: MethodState::SHIPMENT, methodId: (int) $shipment->id_shipment_method, for: 'Shipment #' . $id);

        return $shipment;
    }

    /**
     * One shipping plugin's shipment holding a reference in its tracking number: the parcel a carrier's message names
     * by the number its booking recorded.
     *
     * Only a shipment recorded as that plugin's own (its shipment_method_type, which stays when its method is changed
     * or deleted) answers, so a number another carrier also uses never names that carrier's parcel. The tracking
     * number's key finds the rows, newest first and at most REFERENCE_CANDIDATES of them; the value is then compared
     * whole and byte for byte, letter case and trailing spaces included. When several of the plugin's shipments hold
     * it, the newest answers.
     *
     * @param string $reference The reference, whole.
     * @param string $element The plugin's element, as its shipments record it.
     *
     * @return object|null The shipment with ->params, as {@see self::get()} loads it; null when no shipment of the
     *                     plugin holds the reference, or either is empty.
     *
     * @since  3.0.0
     */
    public static function byReference(string $reference, string $element): ?object
    {
        if ($reference === '' || $element === '') {
            return null;
        }

        $db = self::db();
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'tracking_number']))
                ->from($db->quoteName(self::TABLE))
                ->where($db->quoteName('tracking_number') . ' = :reference')
                ->where($db->quoteName('shipment_method_type') . ' = :element')
                ->order($db->quoteName('id') . ' DESC')
                ->bind(':reference', $reference)
                ->bind(':element', $element),
            0,
            self::REFERENCE_CANDIDATES,
        )->loadObjectList() ?: [];

        foreach ($rows as $row) {
            if ((string) $row->tracking_number === $reference) {
                return self::get((int) $row->id);
            }
        }

        return null;
    }

    /**
     * Load all shipments for an order (lightweight).
     *
     * @param int $orderId Order PK
     *
     * @return array Array of shipment row objects
     *
     * @since  1.0.0
     */
    public static function getByOrder(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select('*')
            ->from(self::TABLE)
            ->where('id_order = ' . (int) $orderId);

        $db->setQuery($query);

        return $db->loadObjectList() ?: [];
    }

    /**
     * The order's shipments a carrier may still hold: the ones that left the shop and are neither delivered nor
     * returned (shipped), and the ones still in the shop (pending or on hold) that carry a tracking number, so a parcel
     * was booked for them. A shipment in the shop without a tracking number is none of them: an order placed with a
     * shipping method has one from its first moment.
     *
     * Read when the order moves into the cancelled family, a move that cancels no shipment and asks no carrier
     * ({@see Transition::shipmentsLeftOpen()}).
     *
     * @param int $orderId The order.
     *
     * @return list<object> The shipment rows, oldest first.
     *
     * @since  3.0.1
     */
    public static function openWithCarrier(int $orderId): array
    {
        $open = array_values(array_filter(
            self::getByOrder(orderId: $orderId),
            static fn (object $shipment): bool => match ((string) ($shipment->status ?? '')) {
                self::STATUS_SHIPPED => true,
                self::STATUS_PENDING, self::STATUS_ON_HOLD => trim((string) ($shipment->tracking_number ?? '')) !== '',
                default => false,
            },
        ));

        usort($open, static fn (object $one, object $other): int => (int) $one->id <=> (int) $other->id);

        return $open;
    }

    //  Static item assignment API

    /**
     * Put order lines in a parcel, replacing whatever was in it.
     *
     * Accepts a plain list of line PKs (every unit still unshipped) or a
     * [linePK => quantity] map. Quantities are CLAMPED to what is actually
     * left on the line across all other parcels, so an over-assignment is
     * corrected rather than recorded; the same line can legitimately appear
     * on several parcels, but never for more units than were ordered.
     *
     * Scoped to the order: a line belonging to another order is ignored.
     *
     * All the lines are written or none: a failure leaves the parcel with the
     * lines it had.
     *
     * A shipping plugin's lines are judged by its parcel's method as a parcel an operator adds or moves is: a line in a
     * category the method does not deliver, or whose product's or variant's own shipping list leaves the method out,
     * refuses the call with the same sentence, and nothing is written. Core's create() and update() judge their lines
     * before they call here.
     *
     * @param int $shipmentId Shipment PK
     * @param int $orderId Order PK (security scope)
     * @param array $items List of line PKs, a [linePK => quantity] map, or
     *                     the published API body's [{id_order_item, quantity}] list
     * @param string $writer The shipping plugin assigning (ShipmentsPlugin::assignShipmentItems()): only a
     *                       parcel recorded as its own, only lines its method may carry; '' for staff and for core.
     *
     * @return bool True on success
     *
     * @since  1.0.0
     */
    public static function assignItems(int $shipmentId, int $orderId, array $items, string $writer = ''): bool
    {
        if ($shipmentId <= 0 || $orderId <= 0) {
            self::warn('assignItems(): shipment and order are both required');
            return false;
        }

        // A shipping plugin assigns lines only to its own parcels, and only lines its parcel's method may carry.
        $parcel = $writer !== '' ? self::getRaw($shipmentId) : null;
        $refusal = $writer === '' ? null : ($parcel === null
            ? Text::sprintf('COM_ALFA_SHIPMENT_NOT_FOUND', $shipmentId)
            : self::writerRefusal(stored: $parcel, data: [], writer: $writer)
                ?? self::methodRefusal(orderId: $orderId, methodId: (int) $parcel->id_shipment_method, items: $items));

        if ($refusal !== null) {
            self::warn(message: $refusal, context: 'assignItems()');
            return false;
        }

        // All its lines or none: one that is not written leaves the parcel with the lines it had.
        $db = self::db();
        $nested = TransactionState::isOpen($db);
        $db->transactionStart(true);

        try {
            // What is left on each line once THIS parcel is set aside: the
            // ceiling every requested quantity is clamped to.
            $remaining = self::remainingQuantities(
                orderId: $orderId,
                exceptShipmentId: $shipmentId,
            );

            // What the parcel holds RIGHT NOW. A plain list carries no
            // quantities (the admin form posts one), so a line already in the
            // parcel must keep the quantity it has; otherwise saving the form
            // to change a tracking number would silently swallow the units
            // being held back for a later parcel.
            $current = self::getItemQuantities($shipmentId);

            self::clearItemAssignments($shipmentId, $orderId);

            $lines = self::lineIdsOf(orderId: $orderId);

            foreach (self::normaliseItemMap($items) as $itemId => $quantity) {
                // Not a line of this order, or nothing left to ship on it; a line of the order asked for an exact
                // number is said cut to nothing.
                if (!isset($remaining[$itemId])) {
                    if ($quantity > 0 && \in_array($itemId, $lines, true)) {
                        self::noteCut(itemId: $itemId, asked: $quantity, assigned: 0);
                    }

                    continue;
                }

                // A map asks for an exact number. A plain list means "leave
                // this line as it is", or (for a line being added now) "all
                // of it that is still unshipped".
                $asked = $quantity;
                $quantity = $quantity > 0
                    ? min($quantity, $remaining[$itemId])
                    : min($current[$itemId] ?? $remaining[$itemId], $remaining[$itemId]);

                // An exact number cut to what the line still has to send is said to the caller: the REST answer
                // carries it in meta.warnings.
                if ($asked > $quantity) {
                    self::noteCut(itemId: $itemId, asked: $asked, assigned: $quantity);
                }

                if ($quantity <= 0) {
                    continue;
                }

                $row = (object) [
                    'id_order_shipment' => $shipmentId,
                    'id_order_item' => $itemId,
                    'id_order' => $orderId,
                    'quantity' => $quantity,
                ];

                $db->insertObject(self::SHIPMENT_ITEMS_TABLE, $row, 'id');
            }
        } catch (Throwable $e) {
            // A failure that ended the caller's transaction too is the caller's to hear.
            if (TransactionState::rollBackLevel($db, $e) && $nested) {
                throw $e;
            }

            LedgerFailures::note();
            self::warnFailure(message: 'assignItems() failed', failure: $e, shown: StaffWords::of('COM_ALFA_REFUSE_PARCEL_ITEMS', $shipmentId));

            return false;
        }

        TransactionState::commitLevel($db);

        return true;
    }

    /**
     * Lock an order's row for the transaction that writes one of its parcels: the parcel's write moves the
     * order's shipping method, and every writer of an order takes the order's row before its rows (the payments ledger,
     * the order's delete), so two of them never wait on each other in turn.
     *
     * @param int $orderId Order PK
     *
     * @since  3.0.0
     */
    private static function lockOrderRow(int $orderId): void
    {
        $db = self::db();
        $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = ' . (int) $orderId)
            . ' FOR UPDATE',
        )->loadResult();
    }

    /**
     * The ids of an order's lines.
     *
     * @param int $orderId Order PK
     *
     * @return int[]
     *
     * @since  3.0.0
     */
    private static function lineIdsOf(int $orderId): array
    {
        $db = self::db();

        return array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(self::ITEMS_TABLE))
                ->where($db->quoteName('id_order') . ' = ' . (int) $orderId),
        )->loadColumn() ?: []);
    }

    /**
     * Note, for the caller, a line's quantity in a parcel cut to what the order still has to send of it:
     * the REST answer carries it in meta.warnings.
     *
     * @param int $itemId The order line.
     * @param int $asked The units asked for.
     * @param int $assigned The units the parcel carries now.
     *
     * @since  3.0.0
     */
    private static function noteCut(int $itemId, int $asked, int $assigned): void
    {
        WriteWarnings::note(
            code: WriteWarnings::QUANTITY_CUT,
            detail: Text::sprintf('COM_ALFA_SHIPMENT_QUANTITY_CUT', $itemId, $asked, $assigned),
            pointer: '/items',
        );
    }

    /**
     * Order-line PKs carried by a parcel.
     *
     * @param int $shipmentId Shipment PK
     *
     * @return array Array of #__alfa_order_items.id values
     *
     * @since  1.0.0
     */
    public static function getItemIds(int $shipmentId): array
    {
        return array_keys(self::getItemQuantities($shipmentId));
    }

    /**
     * How many units of each order line a parcel carries.
     *
     * @param int $shipmentId Shipment PK
     *
     * @return array [ orderItemId => quantity ]
     *
     * @since  2.0.0
     */
    public static function getItemQuantities(int $shipmentId): array
    {
        if ($shipmentId <= 0) {
            return [];
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id_order_item'), $db->quoteName('quantity')])
            ->from($db->quoteName(self::SHIPMENT_ITEMS_TABLE))
            ->where($db->quoteName('id_order_shipment') . ' = ' . (int) $shipmentId);

        $db->setQuery($query);

        $map = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $map[(int) $row->id_order_item] = (int) $row->quantity;
        }

        return $map;
    }

    /**
     * How many units of each order line every parcel of an order carries, in one statement: what the REST
     * order read publishes as each parcel's lines.
     *
     * @param int $orderId Order PK
     *
     * @return array<int, array<int, int>> [ shipmentId => [ orderItemId => quantity ] ], the lines in id order; a parcel
     *                                     that carries no line is absent.
     *
     * @since  3.0.0
     */
    public static function itemQuantitiesOfOrder(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id_order_shipment'), $db->quoteName('id_order_item'), $db->quoteName('quantity')])
            ->from($db->quoteName(self::SHIPMENT_ITEMS_TABLE))
            ->where($db->quoteName('id_order') . ' = ' . (int) $orderId)
            ->order([$db->quoteName('id_order_shipment'), $db->quoteName('id_order_item')]);

        $map = [];

        foreach ($db->setQuery($query)->loadObjectList() ?: [] as $row) {
            $map[(int) $row->id_order_shipment][(int) $row->id_order_item] = (int) $row->quantity;
        }

        return $map;
    }

    /**
     * Get human-readable names of assigned items.
     *
     * Format: "T-Shirt x2, Jeans x1"; the xN is the quantity in THIS
     * parcel, not the quantity ordered.
     *
     * @param int $shipmentId Shipment PK
     *
     * @return string Comma-separated names, or empty string
     *
     * @since  1.0.0
     */
    public static function getItemNames(int $shipmentId): string
    {
        if ($shipmentId <= 0) {
            return '';
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select([$db->quoteName('oi.name'), $db->quoteName('si.quantity')])
            ->from($db->quoteName(self::SHIPMENT_ITEMS_TABLE, 'si'))
            ->join(
                'INNER',
                $db->quoteName(self::ITEMS_TABLE, 'oi'),
                $db->quoteName('si.id_order_item') . ' = ' . $db->quoteName('oi.id'),
            )
            ->where($db->quoteName('si.id_order_shipment') . ' = ' . (int) $shipmentId);

        $db->setQuery($query);
        $items = $db->loadObjectList();

        if (empty($items)) {
            return '';
        }

        $parts = [];

        foreach ($items as $item) {
            // Frozen names are {lang:text} snapshots; resolve to the current
            // language (raw JSON would also break the comma-separated format).
            $name = MultilingualHelper::resolveLangMap($item->name ?? '');
            $parts[] = ($name !== '' ? $name : 'Item') . ' x' . (int) ($item->quantity ?? 1);
        }

        return implode(', ', $parts);
    }

    /**
     * Units of each order line not yet in any parcel.
     *
     * The ceiling for every assignment. One parcel may be set aside (the one
     * being written), so that re-saving it sees its own units as available
     * instead of as already taken.
     *
     * Lines with nothing left are omitted entirely, so the result doubles as
     * "what may still be shipped".
     *
     * @param int $orderId Order PK
     * @param int $exceptShipmentId Parcel to ignore (0 = count them all)
     *
     * @return array [ orderItemId => unitsLeft ], omitting fully-shipped lines
     *
     * @since  2.0.0
     */
    public static function remainingQuantities(int $orderId, int $exceptShipmentId = 0): array
    {
        if ($orderId <= 0) {
            return [];
        }

        $db = self::db();

        // Ordered units per line.
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('quantity')])
            ->from($db->quoteName(self::ITEMS_TABLE))
            ->where($db->quoteName('id_order') . ' = ' . (int) $orderId);

        $db->setQuery($query);

        $remaining = [];

        foreach ($db->loadObjectList() ?: [] as $row) {
            $remaining[(int) $row->id] = (int) $row->quantity;
        }

        if (empty($remaining)) {
            return [];
        }

        // Units already in other parcels. A cancelled or returned parcel will
        // never move, so its units go back in the pool: the same rule
        // OrderTotalHelper applies to shipping cost, which is what makes
        // cancel-and-replace work. The INNER JOIN also drops rows orphaned by
        // a shipment that no longer exists.
        $query = $db->getQuery(true)
            ->select([
                $db->quoteName('si.id_order_item'),
                'SUM(' . $db->quoteName('si.quantity') . ') AS ' . $db->quoteName('taken'),
            ])
            ->from($db->quoteName(self::SHIPMENT_ITEMS_TABLE, 'si'))
            ->join(
                'INNER',
                $db->quoteName(self::TABLE, 'os'),
                $db->quoteName('si.id_order_shipment') . ' = ' . $db->quoteName('os.id'),
            )
            ->where($db->quoteName('si.id_order') . ' = ' . (int) $orderId)
            ->where(
                $db->quoteName('os.status') . ' NOT IN ('
                . $db->quote(self::STATUS_CANCELLED) . ', ' . $db->quote(self::STATUS_RETURNED) . ')',
            )
            ->group($db->quoteName('si.id_order_item'));

        if ($exceptShipmentId > 0) {
            $query->where($db->quoteName('si.id_order_shipment') . ' <> ' . (int) $exceptShipmentId);
        }

        $db->setQuery($query);

        foreach ($db->loadObjectList() ?: [] as $row) {
            $itemId = (int) $row->id_order_item;

            if (isset($remaining[$itemId])) {
                $remaining[$itemId] -= (int) $row->taken;
            }
        }

        return array_filter($remaining, static fn ($left) => $left > 0);
    }

    /**
     * Accept any of the three item shapes and return a [linePK => quantity] map.
     *
     * A plain list carries no quantities, so each entry maps to 0, which every
     * caller reads as "whatever is left on that line". An entry that names its
     * own quantity is honoured exactly, whichever shape carried it, so a
     * `{id_order_item, quantity}` element and a `[linePK => quantity]` pair
     * mean the same thing, including when the quantity is 0.
     *
     * @param array $items One of:
     *                     - [linePK, linePK, ...]                  (the admin form)
     *                     - [linePK => quantity, ...]              (internal callers)
     *                     - [{id_order_item, quantity}, ...]       (the published API body)
     *
     * @return array [ orderItemId => quantity ]
     *
     * @since  2.0.0
     */
    private static function normaliseItemMap(array $items): array
    {
        $map = [];

        if (array_is_list($items)) {
            foreach ($items as $entry) {
                // THE PUBLISHED API BODY IS A LIST OF OBJECTS, NOT OF IDS.
                //
                // OrderopsController documents
                // `items?: [{id_order_item, quantity}]` and forwards the body
                // verbatim, so it arrives here as a list whose elements are
                // arrays. `(int)` on an array is 1, so every element used to
                // collapse onto line PK 1 with quantity 0, which assignItems()
                // reads as "all of line 1 that is still unshipped". A caller
                // who named two lines and exact quantities got the whole of a
                // line it never mentioned, or (when line 1 belongs to another
                // order) an empty parcel.
                //
                // On UPDATE that was destructive rather than merely wrong:
                // assignItems() clears the parcel BEFORE this loop, and PATCH
                // forwards the same body, so a documented update EMPTIED a
                // live parcel and re-added only the phantom line.
                if (\is_array($entry) || $entry instanceof stdClass) {
                    $entry = (array) $entry;
                    $lineId = (int) ($entry['id_order_item'] ?? 0);

                    if ($lineId > 0) {
                        $map[$lineId] = max(0, (int) ($entry['quantity'] ?? 0));
                    }

                    continue;
                }

                if ((int) $entry > 0) {
                    $map[(int) $entry] = 0;
                }
            }

            return $map;
        }

        foreach ($items as $id => $quantity) {
            if ((int) $id > 0) {
                $map[(int) $id] = max(0, (int) $quantity);
            }
        }

        return $map;
    }

    //  INTERNAL: Database Operations

    /**
     * Does this order already have a shipment row carrying the shipping charge?
     *
     * @param int $orderId Order PK
     *
     * @return bool True when some parcel already charges for shipping
     *
     * @since  2.0.0
     */
    private static function orderAlreadyChargesShipping(int $orderId): bool
    {
        if ($orderId <= 0) {
            return false;
        }

        $db = self::db();
        $query = $db->getQuery(true)
            ->select('1')
            ->from($db->quoteName(self::TABLE))
            ->where($db->quoteName('id_order') . ' = ' . (int) $orderId)
            // A cancelled or returned parcel's cost is excluded from the order
            // total (OrderTotalHelper), so it is NOT charging anything; if it
            // blocked the replacement parcel the order would lose the charge
            // from both rows.
            ->where(
                $db->quoteName('status') . ' NOT IN ('
                . $db->quote(self::STATUS_CANCELLED) . ', ' . $db->quote(self::STATUS_RETURNED) . ')',
            )
            ->where(
                '(' . $db->quoteName('shipping_cost_tax_incl') . ' <> 0'
                . ' OR ' . $db->quoteName('shipping_cost_tax_excl') . ' <> 0)',
            )
            ->setLimit(1);

        $db->setQuery($query);

        return (bool) $db->loadResult();
    }

    /**
     * Empty a parcel: delete its lines from the join table.
     *
     * Used before delete and before reassignment. The order scope is a
     * security bound, not a filter: a shipment id from another order finds
     * nothing rather than clearing someone else's parcel. A failure is the
     * caller's to hear: nothing is put in a parcel that was not emptied.
     *
     * @param int $shipmentId Shipment PK
     * @param int $orderId Order PK (scope)
     *
     *
     * @since  1.0.0
     */
    private static function clearItemAssignments(int $shipmentId, int $orderId): void
    {
        $db = self::db();
        $query = $db->getQuery(true)
            ->delete($db->quoteName(self::SHIPMENT_ITEMS_TABLE))
            ->where($db->quoteName('id_order') . ' = ' . (int) $orderId)
            ->where($db->quoteName('id_order_shipment') . ' = ' . (int) $shipmentId);

        $db->setQuery($query)->execute();
    }

    //  INTERNAL: Utilities
}

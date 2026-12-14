<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\CalculateItemPriceEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\ItemConfigurationHelper;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SelectionRules;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockVisibilityPolicy;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\QuantityDecimal;
use Alfa\Component\Alfa\Site\Service\Pricing\ExplicitPriceInstruction;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContribution;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Alfa\Component\Alfa\Site\Service\Pricing\VariantSelection;
use Alfa\Component\Alfa\Site\Service\Variant\CombinationResolver;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use Throwable;

/**
 * VariantHelper: the ONE place that turns a loaded item + a buyer's selection
 * into a priced, data-overwritten variant. Used by the product page
 * (ItemModel::getItem) and every catalog card (ItemsModel) so both behave
 * identically: resolve the chosen combination (default when none), price it,
 * then overwrite the item's own data with the combination's where set.
 *
 * The item passed in MUST already carry ->fields and ->combinations (from the
 * shared ItemFieldsHelper cache, loaded once per request).
 *
 * @since  2.0.0
 */
final class VariantHelper
{
    /**
     * Combination scalar columns that overwrite the item's ('' / NULL = inherit).
     *
     * The stock figures are not among them: the item's public stock and
     * available quantity are the active unit's ledger figures, set by resolve().
     *
     * @var string[]
     */
    private const SCALARS = [
        'sku', 'gtin', 'mpn',
        'manage_stock', 'stock_action', 'stock_low',
        'backorder', 'min_qty',
        'weight', 'width', 'height', 'depth',
        'quantity_min', 'quantity_max', 'quantity_step',
    ];

    /**
     * The quantity rules among the SCALARS. A combination value of exactly zero
     * is no rule of its own: the combination inherits the item's, as the cart
     * reads the rules ({@see \Alfa\Component\Alfa\Administrator\Service\Cart\CartQuantityPolicy::ruleValue()}).
     *
     * @var string[]
     */
    private const QUANTITY_RULES = ['quantity_min', 'quantity_max', 'quantity_step'];

    /**
     * Combination translated columns (from #__alfa_item_combinations_<lang>).
     *
     * @var string[]
     */
    private const TRANSLATABLE = [
        'name', 'short_desc', 'full_desc', 'stock_low_message', 'stock_zero_message',
    ];

    /**
     * Resolve the item's variant for $selection (the resolver's default selection
     * when $selection is empty; see resolve()), price it, and overwrite the
     * item's data with the active combination's. A plain product (no
     * combinations) just gets its base price.
     *
     * @param object $item The item, with ->fields + ->combinations loaded.
     * @param array $selection fieldId => valueId from the request (empty = default).
     * @param PriceContext|null $context Pricing context; session when null.
     * @param PriceCalculator $calculator The pricing service.
     * @param int $quantity Quantity (1 for catalog/detail display).
     * @param int[] $optionValueIds The chosen option value ids.
     * @param array $payloads fieldId => opaque buyer payload (plugin pricing).
     * @param ExplicitPriceInstruction|null $price An operator's explicit price for THIS line. Only a
     *                                             caller that HAS a cart line can have one; a catalogue
     *                                             card and a product page pass null, always.
     * @param int[]|null $shownFieldIds The fields a listing card draws (null = every field; see resolve()).
     *
     * @return PriceResult The result as the calculator states it, for a caller that judges it (the cart): the item
     *                     itself carries it only when a price applies ({@see self::priceOnto()}).
     *
     * @since  2.0.0
     */
    public static function resolveAndPrice(object $item, array $selection, ?PriceContext $context, PriceCalculator $calculator, int $quantity = 1, array $optionValueIds = [], array $payloads = [], ?ExplicitPriceInstruction $price = null, ?array $shownFieldIds = null): PriceResult
    {
        $variantSelection = self::resolve($item, $selection, $optionValueIds, $payloads, $context, $shownFieldIds);
        $result = $calculator->calculate((int) $item->id, $quantity, $context, $variantSelection, $price);
        self::priceOnto(item: $item, result: $result);

        self::overlay($item, $item->variant->activeCombination ?? null);

        return $result;
    }

    /**
     * Resolve the item's variant as resolveAndPrice() does, and overwrite the item's data with the active combination's,
     * without pricing it: the storefront in catalogue-only mode ({@see ShopMode}), where no price is computed and
     * the item's price is null. The cart and the administrator price through resolveAndPrice(), whatever the mode.
     *
     * @param object $item The item, with ->fields + ->combinations loaded.
     * @param array $selection fieldId => valueId from the request (empty = default).
     * @param int[] $optionValueIds The chosen option value ids.
     * @param array $payloads fieldId => opaque buyer payload.
     * @param PriceContext|null $context The visitor's context; session when null.
     * @param int[]|null $shownFieldIds The fields a listing card draws (null = every field; see resolve()).
     *
     * @since  2.3.0
     */
    public static function resolveWithoutPrice(object $item, array $selection, array $optionValueIds = [], array $payloads = [], ?PriceContext $context = null, ?array $shownFieldIds = null): void
    {
        self::resolve($item, $selection, $optionValueIds, $payloads, $context, $shownFieldIds);
        self::priceOnto(item: $item, result: null);
        self::overlay($item, $item->variant->activeCombination ?? null);
    }

    /**
     * Give an item its price as every template reads it: the result when a price applies at the quantity it was
     * priced at, null when none does, so the price block and the sale badge draw nothing and no zero is shown. The
     * item also carries pricedFrom: for an item with no price there, the smallest quantity above it from which one
     * applies, else null. The one place the product page, the card, the single-card reload and the cart give an item
     * its price.
     *
     * @param object $item The item.
     * @param PriceResult|null $result The calculator's result; null when the item was not priced.
     *
     * @since  2.3.0
     */
    public static function priceOnto(object $item, ?PriceResult $result): void
    {
        $item->price = $result !== null && $result->isPriced() ? $result : null;
        $item->pricedFrom = $result !== null && !$result->isPriced() ? $result->pricedFrom() : null;
        self::settleNotify(item: $item);
    }

    /**
     * Resolve the item's variant for $selection (when it is empty, the resolver's
     * default selection: the configured default combination when it can be
     * bought, else the first buyable one in canonical order; see
     * {@see CombinationResolver::defaultSelection()}) WITHOUT pricing: sets
     * $item->variant and returns the pricing selection (combination + chosen
     * option values), or null when nothing is selected (plain base price).
     * The catalog list calls this in a
     * first in-PHP pass (combinations already loaded -> zero queries) so every
     * item's price can then be computed in ONE batched pass
     * (PriceCalculator::calculateBatch); single-item callers go through
     * resolveAndPrice() above. Pair with overlay() after pricing.
     *
     * Options are independent "extras": an item may carry option deltas with no
     * combinations at all, so a selection is returned whenever a combination OR
     * an option value is chosen.
     *
     * A non-empty selection gets its FIXED dimensions (one value across the
     * combinations) filled first, so leaving one out never makes it partial. A
     * listing card passes the fields it draws: a dimension it hides constrains
     * nothing and takes the displayed combination's value
     * ({@see CombinationResolver::resolve()}).
     *
     * It also sets the item's stock verdict and public stock figures from the
     * displayed unit's ledger facts: ->stockStatus (in_stock, backorder or
     * out_of_stock; null while the selection is incomplete), ->stockSalable and
     * ->stockLowAt (tracked units only), ->stock and ->available_quantity, and
     * ->cartState.
     *
     * @param object $item The item, with ->fields + ->combinations loaded.
     * @param array $selection fieldId => valueId from the request (empty = default combination).
     * @param int[] $optionValueIds The chosen option value ids (empty on the default list cards).
     * @param array $payloads fieldId => opaque buyer payload for plugin pricing (empty on default cards).
     * @param PriceContext|null $context Pricing context, passed to onCalculateItemPrice.
     * @param int[]|null $shownFieldIds The fields a listing card draws (null = every field: product page, cart).
     *
     * @return VariantSelection|null The pricing selection, or null (nothing selected -> base price).
     * @since  2.0.0
     */
    public static function resolve(object $item, array $selection, array $optionValueIds = [], array $payloads = [], ?PriceContext $context = null, ?array $shownFieldIds = null): ?VariantSelection
    {
        $optionValueIds = array_values(array_filter(array_map('intval', $optionValueIds)));

        // Expose the chosen option values so each field plugin can mark them
        // selected when it renders its option selector (the variant selection on
        // $item->variant only covers combination fields).
        $item->selectedOptionValueIds = $optionValueIds;

        $combinationId = 0;

        if (!empty($item->combinations)) {
            $selection = $selection
                ? CombinationResolver::withFixedDimensions($item->fields, $item->combinations, $selection)
                : CombinationResolver::defaultSelection($item->fields, $item->combinations);

            $item->variant = CombinationResolver::resolve($item->fields, $item->combinations, $selection, $shownFieldIds);
            $active = $item->variant->activeCombination ?? null;
            $combinationId = $active !== null ? (int) $active->id : 0;
        } else {
            $item->variant = null;
        }

        // The stock verdict and the public stock figures, from the ledger facts of
        // the unit the shopper is looking at (the plain item, or the displayed
        // combination), so the card, its reload, the product page and the cart
        // line all state what the cart enforces. Null while a variant selection is
        // incomplete; out of stock when the item has no sellable unit here (the
        // item level of a product with current combinations, no published
        // combination).
        $unit = self::activeUnitStock(item: $item);
        $status = self::selectionIncomplete(item: $item)
            ? null
            : ($unit !== null ? self::publicStatus(unit: $unit) : InventoryAvailabilityService::STATUS_OUT_OF_STOCK);

        $item->stockStatus = $status;
        $item->stockSalable = $unit !== null && $unit->managed ? $unit->ledgerSalable : null;
        $item->stockLowAt = $unit !== null && $unit->managed ? $unit->stockLowAt : null;

        self::applyPublicFigures(item: $item, unit: $unit);

        // The whole cart-button state is the MODEL's answer, computed once here, so
        // the cart layout only RENDERS it: no stock/policy/required logic in the
        // template, and the product page, its card and the cart all read the same
        // decision.
        self::buildCartState(item: $item, status: $status);

        // Plugin price contributions: only when a configuration payload exists
        // (the default list cards submit none, so no plugin booting there).
        $contributions = $payloads !== []
            ? self::collectContributions(
                item: $item,
                payloads: $payloads,
                context: $context,
                selections: ['sel' => $selection, 'opt' => $optionValueIds],
            )
            : [];

        if ($combinationId <= 0 && $optionValueIds === [] && $contributions === []) {
            return null;
        }

        return new VariantSelection($combinationId, $optionValueIds, $contributions);
    }

    /**
     * The COMPLETE state the add-to-cart button renders, resolved in the model so
     * the layout computes nothing. Two independent gates, both decided here:
     *
     *   - STOCK: `salable` (can the shopper add this right now) and the "notify me"
     *     button. `salable` is the unit's stock verdict read as a yes/no
     *     ({@see InventoryAvailabilityService::sellableStatus()}): the one ledger rule the
     *     cart write paths, the catalogue predicate and the kernel ceiling also apply. No
     *     verdict (an incomplete variant selection) is not salable; the layout reads
     *     `->variant->complete` only to word the hint (out of stock vs choose options).
     *     The button is the unit's: the plain product, or the variant a complete
     *     selection names. `notifyStock` says the unit cannot be bought now and its own
     *     stock action (the variant's, else the product's) is Notify; `showNotify`, the
     *     one the layouts read, adds that the unit could be bought once in stock: the shop
     *     sells online and a price applies to the visitor ({@see self::settleNotify()}).
     *     `mayNotify` says the product offers the button for some unit, so the page draws
     *     the request window once ({@see StockAlertDialog}); `notifyCombination` and
     *     `notifySelection` name the unit the request is for.
     *
     *   - REQUIRED FIELDS: `required` carries which configuration fields must be
     *     answered before adding ({@see ItemConfigurationHelper::requiredState()}):
     *     the ids/labels the client re-checks live and `ready` for the initial render.
     *
     * Sets $item->cartState: {salable: bool, notifyStock: bool, showNotify: bool, mayNotify: bool,
     * notifyCombination: int, notifySelection: array<int, int>, required: object}.
     *
     * @param object $item The resolved item (->variant and ->fields set).
     * @param string|null $status The item's stock verdict, or null while the selection is incomplete.
     *
     * @since  2.0.0
     */
    private static function buildCartState(object $item, ?string $status): void
    {
        $hasVariants = $item->variant && !empty($item->variant->variantFieldIds);
        $salable = $status !== null && InventoryAvailabilityService::sellableStatus(status: $status);

        $policy = new StockVisibilityPolicy();
        $active = $hasVariants ? ($item->variant->activeCombination ?? null) : null;
        // The product's own stored action: the overlay keeps it while a variant's stands on the item.
        $own = $item->_pristineOverlayBase['stock_action'] ?? ($item->stock_action ?? null);
        // A variant's stock action: its own, NULL or empty inheriting the product's.
        $actionOf = static fn (?object $combination): int => $policy->effectiveAction(
            stored: $combination !== null && ($combination->stock_action ?? null) !== null && (string) $combination->stock_action !== '' ? $combination->stock_action : $own,
        );
        $mayNotify = $hasVariants
            ? array_filter((array) ($item->combinations ?? []), static fn (object $combination): bool => $actionOf($combination) === StockVisibilityPolicy::ACTION_NOTIFY) !== []
            : $actionOf(null) === StockVisibilityPolicy::ACTION_NOTIFY;

        $required = ItemConfigurationHelper::requiredState(item: $item, payloadLabel: Text::_('COM_ALFA_CART_CONFIGURATION'));
        $required['ready'] = $required['missing'] === [];

        $item->cartState = (object) [
            'salable' => $salable,
            'notifyStock' => $status !== null && !$salable && (!$hasVariants || $active !== null) && $actionOf($active) === StockVisibilityPolicy::ACTION_NOTIFY,
            'showNotify' => false,
            'mayNotify' => $mayNotify,
            'notifyCombination' => $active !== null ? (int) $active->id : 0,
            'notifySelection' => $active !== null ? array_map('intval', (array) ($item->variant->selection ?? [])) : [],
            'required' => (object) $required,
        ];
        self::settleNotify(item: $item);
    }

    /**
     * The notify button's last word, given where both of its facts are set: the unit's stock (resolve()) and its price
     * (priceOnto()), whichever comes last. The button shows only where the unit could be bought once in stock: the shop
     * sells online and a price applies to the visitor (at the quantity priced, or from a larger one). Without a price
     * there is no add to cart, and in catalogue-only mode none; the request window is drawn only while the shop sells.
     *
     * @param object $item The item, its cart state set.
     *
     * @since  2.3.0
     */
    private static function settleNotify(object $item): void
    {
        $state = $item->cartState ?? null;

        if (!\is_object($state) || !isset($state->notifyStock)) {
            return;
        }

        $sells = ShopMode::sellsOnline();
        $state->showNotify = $sells && $state->notifyStock && (($item->price ?? null) !== null || ($item->pricedFrom ?? null) !== null);
        $state->mayNotify = $sells && $state->mayNotify;
    }

    /**
     * The largest quantity of the item's displayed unit a cart may hold, from
     * the same ledger facts and the same rule as the inventory kernel's
     * purchasable ceiling. No query: the facts were loaded with the item.
     *
     * Null means no stock ceiling (an untracked unit, or backorders accepted).
     * 0.0 while the variant selection is incomplete or the item has no unit here
     * (the item level of a product with current combinations, an unpublished,
     * archived or deleted combination), and while an integrity hold keeps the
     * unit off sale. The merchant's quantity rules are not part of it: the cart
     * applies them to the ceiling.
     *
     * @param object $item The resolved item (->variant and ->combinations set).
     *
     * @return float|null The ceiling, or null for none.
     *
     * @since  2.0.0
     */
    public static function ceilingFor(object $item): ?float
    {
        if (self::selectionIncomplete(item: $item)) {
            return 0.0;
        }

        $unit = self::activeUnitStock(item: $item);

        if ($unit === null) {
            return 0.0;
        }

        return InventoryAvailabilityService::ceilingFrom(
            salable:           $unit->ledgerSalable,
            managed:           $unit->managed,
            ledgerPresent:     $unit->ledgerRows > 0,
            projectionNonZero: $unit->projectionNonZero,
            integrityHold:     $unit->held,
            backorder:         $unit->backorder,
            minQty:            $unit->minQty,
        );
    }

    /**
     * Whether a cart line's unit may be sold now, by the stock verdict the card
     * and the product page show for it.
     *
     * False when the pair is not a sellable unit of the item as loaded: a
     * combination that is unpublished, archived, deleted or another item's, or
     * the bare item of a product with current combinations. Publication is a
     * catalogue gate the inventory kernel does not apply, so a cart write asks
     * this before the kernel ceiling is consulted.
     *
     * @param object $item The item (its facts are loaded with it).
     * @param int|null $combinationId The line's combination, or null for the item itself.
     *
     *
     * @since  2.0.0
     */
    public static function unitSellable(object $item, ?int $combinationId): bool
    {
        $unit = ItemFieldsHelper::unitStockFor(itemId: (int) ($item->id ?? 0), combinationId: (int) ($combinationId ?? 0));

        return $unit !== null && InventoryAvailabilityService::sellableStatus(status: self::unitStatus(unit: $unit));
    }

    /**
     * The stock status the storefront shows for one unit of an item, as {@see self::resolve()} gives the displayed
     * unit's: for a page that states every variant of the product, not only the one it displays. No query: the facts
     * were loaded with the item.
     *
     * @param object $item The item (its facts are loaded with it).
     * @param int|null $combinationId The combination, or null for the item itself.
     *
     * @return string STATUS_IN_STOCK, STATUS_BACKORDER or STATUS_OUT_OF_STOCK; out of stock for a pair that is no unit.
     *
     * @since  2.3.0
     */
    public static function stockStatusOf(object $item, ?int $combinationId): string
    {
        $unit = ItemFieldsHelper::unitStockFor(itemId: (int) ($item->id ?? 0), combinationId: (int) ($combinationId ?? 0));

        return $unit !== null ? self::publicStatus(unit: $unit) : InventoryAvailabilityService::STATUS_OUT_OF_STOCK;
    }

    /**
     * The stock facts of the unit the item currently displays: the item itself
     * when it offers no combination, else the resolved active combination.
     *
     * @param object $item The resolved item.
     *
     * @return object|null The facts, or null when no unit is displayed or the
     *                     displayed pair is not a unit.
     *
     * @since  2.0.0
     */
    private static function activeUnitStock(object $item): ?object
    {
        $itemId = (int) ($item->id ?? 0);

        if (empty($item->combinations)) {
            return ItemFieldsHelper::unitStockFor(itemId: $itemId, combinationId: 0);
        }

        $active = $item->variant->activeCombination ?? null;

        return $active !== null
            ? ItemFieldsHelper::unitStockFor(itemId: $itemId, combinationId: (int) $active->id)
            : null;
    }

    /**
     * Whether the item offers variant choices and the current selection does not
     * name one combination yet.
     *
     * @param object $item The resolved item.
     *
     *
     * @since  2.0.0
     */
    private static function selectionIncomplete(object $item): bool
    {
        $variant = $item->variant ?? null;

        if (!$variant || empty($variant->variantFieldIds)) {
            return false;
        }

        return empty($variant->complete) || empty($variant->activeCombination);
    }

    /**
     * The shared stock rule's status for a unit's facts.
     *
     * @param object $unit The unit's facts (see ItemFieldsHelper::unitStockFor()).
     *
     * @return string One of the InventoryAvailabilityService STATUS_* constants.
     *
     * @since  2.0.0
     */
    private static function unitStatus(object $unit): string
    {
        return InventoryAvailabilityService::statusFrom(
            salable:           $unit->ledgerSalable,
            managed:           $unit->managed,
            ledgerPresent:     $unit->ledgerRows > 0,
            projectionNonZero: $unit->projectionNonZero,
            integrityHold:     $unit->held,
            backorder:         $unit->backorder,
            minQty:            $unit->minQty,
            saleMinimum:       $unit->saleMinimum,
        );
    }

    /**
     * The status a storefront shows for a unit: the rule's status, with a
     * missing-ledger defect shown as out of stock (the defect itself is an
     * administration matter and is reported there, never on a storefront render).
     *
     * @param object $unit The unit's facts.
     *
     * @return string STATUS_IN_STOCK, STATUS_BACKORDER or STATUS_OUT_OF_STOCK.
     *
     * @since  2.0.0
     */
    private static function publicStatus(object $unit): string
    {
        $status = self::unitStatus(unit: $unit);

        return $status === InventoryAvailabilityService::STATUS_LEDGER_MISSING
            ? InventoryAvailabilityService::STATUS_OUT_OF_STOCK
            : $status;
    }

    /**
     * Set the item's public stock figures from the ledger: the displayed unit's
     * physical and salable quantity. A product with current combinations and no
     * displayed combination shows the physical total of its published
     * combinations and the salable total of those that are tracked. Null when
     * there are no facts.
     *
     * @param object $item The resolved item.
     * @param object|null $unit The displayed unit's facts, or null.
     *
     *
     * @since  2.0.0
     */
    private static function applyPublicFigures(object $item, ?object $unit): void
    {
        if ($unit !== null) {
            $item->stock = $unit->ledgerPhysical;
            $item->available_quantity = $unit->ledgerSalable;

            return;
        }

        $physical = null;
        $salable = null;

        foreach ($item->combinations ?? [] as $combination) {
            $facts = ItemFieldsHelper::unitStockFor(itemId: (int) ($item->id ?? 0), combinationId: (int) $combination->id);

            if ($facts === null) {
                continue;
            }

            $physical = ($physical ?? 0.0) + $facts->ledgerPhysical;
            $salable = ($salable ?? 0.0) + ($facts->managed ? $facts->ledgerSalable : 0.0);
        }

        $item->stock = $physical;
        $item->available_quantity = $salable;
    }

    /**
     * Boot each of the item's field plugins (boot-direct per field, the same
     * pattern as onItemView) and gather their declarative price lines from
     * onCalculateItemPrice, given the buyer's per-field payload + the field's
     * config. A plain field's handler is a no-op and adds nothing. Sorted by
     * sortOrder for a stable fold. A failing pricing plugin never breaks the
     * price.
     *
     * @param object $item The item (carries ->fields).
     * @param array $payloads fieldId => opaque buyer payload.
     * @param PriceContext|null $context Pricing context (passed to the event).
     * @param array $selections Sibling selections ['sel' => fieldId=>valueId, 'opt' => valueIds] (HasSelections).
     *
     * @return PriceContribution[] The collected lines, ordered by sortOrder.
     * @since  2.0.0
     */
    private static function collectContributions(object $item, array $payloads, ?PriceContext $context = null, array $selections = []): array
    {
        if (empty($item->fields)) {
            return [];
        }

        // Each field's own plugin, through the plugin helper (targeted).
        $plugins = AlfaPluginHelper::get();
        $contributions = [];

        foreach ($item->fields as $field) {
            // A field whose plugin is unavailable takes no part: unavailability, logged once per
            // request per plugin and never rethrown, so the cart page always loads; the cart refuses a line that
            // needs the field (ItemConfigurationHelper::unpricedFields()).
            $plugin = ItemConfigurationHelper::fieldPlugin(field: $field);

            if ($plugin instanceof PluginUnavailable) {
                continue;
            }

            try {
                if (!$plugins->declares($plugin, 'onCalculateItemPrice')) {
                    continue;
                }

                $event = new CalculateItemPriceEvent('onCalculateItemPrice', [
                    'subject' => $item,
                    'method' => $field,
                    'payload' => $payloads[(int) $field->id] ?? null,
                    // The field's EFFECTIVE per-item config (areas + prices), batch-loaded
                    // onto $field->config, so pricing reads it with no per-item query.
                    'config' => $field->config ?? new Registry($field->params_decoded ?? []),
                    'context' => $context,
                    'selections' => $selections,
                ]);

                $plugins->dispatchTo($plugin, $event);

                foreach ($event->getContributions() as $contribution) {
                    // The collector knows the invoked plugin and the field: an unset source becomes the field's
                    // plugin element, and the line is the field's whatever the plugin says.
                    $contributions[] = $contribution->withSource(
                        source: $contribution->source !== '' ? $contribution->source : (string) $field->type,
                        fieldId: (int) $field->id,
                    );
                }
            } catch (Throwable $e) {
                // Loud in development (a half-written contribution throws with
                // its code named); in production a failing pricing plugin must
                // not break the price; log and move on.
                if (\defined('JDEBUG') && JDEBUG) {
                    throw $e;
                }

                \Joomla\CMS\Log\Log::add(
                    'Item price contribution failed (' . ($field->type ?? '?') . '): ' . ErrorText::of($e),
                    \Joomla\CMS\Log\Log::WARNING,
                    'com_alfa.pricing',
                );
            }
        }

        usort($contributions, static fn ($a, $b) => $a->sortOrder <=> $b->sortOrder);

        return $contributions;
    }

    /**
     * Parse the buyer's field selection from the request: the ONE place that
     * reads the sel[] (combination), opt[] (option values) and conf[] (opaque
     * plugin payloads) inputs, so both the product page (ItemModel) and the card
     * reload (ItemsModel) parse them identically and the views stay thin.
     *
     * @return array{selection: array, optionValueIds: int[], payloads: array}
     * @since  2.0.0
     */
    public static function requestSelection(): array
    {
        $input = Factory::getApplication()->getInput();

        return self::selectionOf(
            selected: (array) $input->get('sel', [], 'array'),
            options: (array) $input->get('opt', [], 'array'),
            payloads: (array) $input->get('conf', [], 'array'),
        );
    }

    /**
     * A selection as the product's controls name it, read the one way: the variant values chosen (sel[fieldId] =
     * valueId), the option values chosen (opt[fieldId] = valueId) and the plugins' payloads (conf[fieldId] = payload),
     * each by field id. The request's (requestSelection()) and the REST API's order line's (its selection, options and
     * payloads) are read here alike.
     *
     * @param array $selected The variant values, by field id.
     * @param array $options The option values, by field id.
     * @param array $payloads The payloads, by field id.
     *
     * @return array{selection: array<int, int>, optionValueIds: array<int, int>, payloads: array}
     *
     * @since  2.3.0
     */
    public static function selectionOf(array $selected, array $options, array $payloads): array
    {
        $selection = [];

        foreach ($selected as $fieldId => $valueId) {
            $selection[(int) $fieldId] = (int) $valueId;
        }

        $byField = [];

        foreach ($payloads as $fieldId => $payload) {
            $byField[(int) $fieldId] = $payload;
        }

        return [
            'selection' => $selection,
            'optionValueIds' => array_map('intval', $options),
            'payloads' => $byField,
        ];
    }

    /**
     * A parsed selection reduced to what the product itself offers.
     *
     * A request names fields and values by id; what is resolved, priced and
     * stored for a product is its own configuration only. Kept are: a variant
     * pair when its field is a dimension of the product's combinations (the
     * value stays as posted: one that is not the dimension's resolves no
     * combination, so nothing is chosen on the buyer's behalf); an option pair
     * when the product offers the value as an option and the pair names that
     * value's own field, which is no dimension, so an option field holds at
     * most the one value chosen for it; a payload when its field takes one
     * ({@see self::payloadFields()}). Everything else is dropped. A request
     * the storefront's own controls post comes back as it was. The rule is
     * {@see SelectionRules}, the one the related links are judged by.
     *
     * @param object $item The product, with its fields, options and combinations.
     * @param array $request The selection, as requestSelection() returns it.
     *
     * @return array{selection: array<int, int>, optionValueIds: array<int, int>, payloads: array}
     *
     * @since  2.0.0
     */
    public static function offeredSelection(object $item, array $request): array
    {
        $rules = SelectionRules::forItem(item: $item);
        $selection = [];

        foreach ((array) ($request['selection'] ?? []) as $fieldId => $valueId) {
            if ($rules->isDimension(fieldId: (int) $fieldId)) {
                $selection[(int) $fieldId] = (int) $valueId;
            }
        }

        $optionValueIds = [];

        foreach ((array) ($request['optionValueIds'] ?? []) as $fieldId => $valueId) {
            if ($rules->offersOption(fieldId: (int) $fieldId, valueId: (int) $valueId)) {
                $optionValueIds[(int) $fieldId] = (int) $valueId;
            }
        }

        return [
            'selection' => $selection,
            'optionValueIds' => $optionValueIds,
            'payloads' => array_intersect_key((array) ($request['payloads'] ?? []), self::payloadFields(item: $item)),
        ];
    }

    /**
     * The product's fields a buyer answers with a composition (a payload, its
     * full form, its uploads), as field id => true.
     *
     * The core rule, {@see ItemConfigurationHelper::payloadFields()}: a field
     * takes one only when its field plugin implements the payload handler, and
     * a dimension that offers a choice takes none. Its type decides nothing.
     * Reducing a selection drops a composition posted for any other field; an
     * add refuses one ({@see ItemConfigurationHelper::compositionRefusal()}).
     *
     * @param object $item The product, with its fields and combinations.
     *
     * @return array<int, true>
     *
     * @since  2.0.0
     */
    public static function payloadFields(object $item): array
    {
        return ItemConfigurationHelper::payloadFields(item: $item);
    }

    /**
     * Overlay lookups already resolved for this request.
     *
     * `$overlayTranslations` is keyed "lang|combinationId", `$overlayMedia` by
     * combination id. Both were per-call memos inside {@see self::overlay()};
     * they are class-level so {@see self::warmOverlay()} can fill them for a whole
     * page in one query each.
     *
     * @since  2.0.0
     */
    private static array $overlayTranslations = [];

    /** @since 2.0.0 */
    private static array $overlayMedia = [];

    /**
     * Resolve the overlay lookups for a whole page of variant cards at once.
     *
     * WHY THIS EXISTS. {@see self::overlay()} needs two things per card (the
     * combination's translated fields and its own gallery). Fetched one card at a
     * time, the storefront's highest-traffic query would grow with the number of
     * variant cards on the page (an N+1), while the listing model batches every
     * OTHER data kind for the page (media, item fields, prices).
     *
     * Calling this is an OPTIMISATION, never a requirement: overlay() still falls
     * back to its own single-row read for any combination it was not warmed with,
     * so a caller that does not warm is slower and never wrong.
     *
     * @param int[] $combinationIds The active combinations about to be overlaid.
     *
     *
     * @since  2.0.0
     */
    public static function warmOverlay(array $combinationIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $combinationIds), static fn (int $i): bool => $i > 0)));

        if ($ids === []) {
            return;
        }

        // Every requested id is remembered, a combination with no translation as an
        // empty row: it must count as "looked up and has none", or it would fall
        // through to a per-card query on every render pass: the very thing this
        // method exists to prevent.
        self::ownTexts($ids);

        $needMedia = array_values(array_filter($ids, static fn (int $id): bool => !isset(self::$overlayMedia[$id])));

        if ($needMedia !== []) {
            // One grouped read for the page. getMediaData() returns
            // [itemId => [media, ...]] for an array argument.
            $grouped = MediaHelper::getMediaData(origin: 'combination', itemIDs: $needMedia);

            foreach ($needMedia as $id) {
                self::$overlayMedia[$id] = $grouped[$id] ?? [];
            }
        }
    }

    /**
     * The texts several combinations write over their product's, as {@see self::overlay()} lays them on it: each in the
     * visitor's language, else in the default language's. One query for all of them, kept for the request.
     *
     * @param int[] $combinationIds The combinations.
     *
     * @return array<int, array<string, string>> Combination id => [name, short_desc, ... => text], only what it writes.
     *
     * @since  2.3.0
     */
    public static function ownTexts(array $combinationIds): array
    {
        $prefix = self::overlayLangSuffix() . '|';
        $ids = array_values(array_unique(array_filter(array_map('intval', $combinationIds), static fn (int $id): bool => $id > 0)));
        $missing = array_values(array_filter($ids, static fn (int $id): bool => !isset(self::$overlayTranslations[$prefix . $id])));

        foreach ($missing === [] ? [] : self::readOverlayTranslations(ids: $missing) as $id => $row) {
            self::$overlayTranslations[$prefix . $id] = $row;
        }

        $texts = [];

        foreach ($ids as $id) {
            $texts[$id] = self::$overlayTranslations[$prefix . $id] ?? [];
        }

        return $texts;
    }

    /**
     * The visitor's language as the per-language table suffix.
     *
     * @since  2.0.0
     */
    private static function overlayLangSuffix(): string
    {
        return MultilingualHelper::getCurrentLanguageTag();
    }

    /**
     * The translated overrides of these combinations, each field in the visitor's language,
     * else in the default language, as every translatable read
     * ({@see MultilingualHelper::getRecordsByIds()}, one query). A field neither overrides
     * is left out, so the item's own text shows.
     *
     * @param int[] $ids Combination ids.
     *
     * @return array<int, array<string, string>> Combination id => [field => text], every id present.
     *
     * @since  2.1.1
     */
    private static function readOverlayTranslations(array $ids): array
    {
        $translations = array_fill_keys($ids, []);

        try {
            $rows = MultilingualHelper::getRecordsByIds(
                db:                Factory::getContainer()->get('DatabaseDriver'),
                ids:               $ids,
                table:             '#__alfa_item_combinations',
                langTableBase:     '#__alfa_item_combinations',
                langPrimaryColumn: 'id_item_combination',
                langFields:        self::TRANSLATABLE,
            );
        } catch (Throwable $e) {
            // A missing per-language table means "no translations", exactly as
            // the per-card read has always treated it. The empty rows stand.
            return $translations;
        }

        foreach ($rows as $id => $row) {
            foreach (self::TRANSLATABLE as $field) {
                if ((string) ($row[$field] ?? '') !== '') {
                    $translations[(int) $id][$field] = (string) $row[$field];
                }
            }
        }

        return $translations;
    }

    /**
     * Overwrite the item's data (scalars + current-language text + gallery) with
     * the active combination's, where the combination sets them.
     *
     * RE-ENTRANT: the first call memorises the item's PRISTINE catalog values
     * and every later call restores them before applying, so overlaying a
     * different combination (a cloned cart line, a variant reload) can never
     * inherit a PREVIOUS combination's values. A combination that does not set
     * a field genuinely inherits the ITEM's own value, not the default
     * combination's; a translated field it sets in the default language only is
     * shown in that language, as every untranslated text is. A quantity rule the combination stores as exactly zero
     * counts as not set, as the cart reads it.
     *
     * @param object $item The item being assembled.
     * @param object|null $active The resolved combination, or null.
     *
     * @since  2.0.0
     */
    public static function overlay(object $item, ?object $active): void
    {
        if (!isset($item->_pristineOverlayBase)) {
            $pristine = [];

            foreach (array_merge(self::SCALARS, self::TRANSLATABLE) as $field) {
                $pristine[$field] = $item->$field ?? null;
            }

            $item->_pristineOverlayBase = $pristine;
        } else {
            foreach ($item->_pristineOverlayBase as $field => $value) {
                $item->$field = $value;
            }
        }

        if ($active !== null) {
            foreach (self::SCALARS as $field) {
                $value = $active->$field ?? null;

                // NULL is always "not overridden": the combination inherits.
                if ($value === null) {
                    continue;
                }

                // EMPTY IS "NOT OVERRIDDEN" FOR EVERY SCALAR BUT ONE.
                //
                // For sku, dimensions, quantities and the rest, a blank column
                // means the variant said nothing, and treating it as an
                // override would erase the product's value.
                //
                // `backorder` is the exception, and the schema says so: NULL
                // inherits the item, '' means "skip the item and follow the
                // shop default", and anything else is that exact policy. It is
                // the only column carrying that sentinel; min_qty's comment
                // contrasts itself with it explicitly ("Two-level by design:
                // no skip-the-item sentinel").
                //
                // Folding '' in with NULL discarded a decision the merchant
                // had made about this variant, and it only showed when the
                // product's own policy differed from the shop's: a variant set
                // to follow a shop that DENIES backorders inherited the
                // product's "allow" and offered the customer a backorder the
                // shop does not accept.
                if ($value === '' && $field !== 'backorder') {
                    continue;
                }

                // A quantity rule of exactly zero is inherited, as the cart
                // reads it: writing it over the item's would leave the
                // displayed unit with no rule where the product has one.
                if (\in_array(needle: $field, haystack: self::QUANTITY_RULES, strict: true)
                    && QuantityDecimal::isZero(a: QuantityDecimal::canonical(value: $value))) {
                    continue;
                }

                $item->$field = $value;
            }
        }

        // stock_action is the one SCALAR carrying a sentinel: a combination may store
        // -1 ("from configuration"), and the pristine restore above puts the item's own
        // raw value back on every later pass. Resolved here, at the single point both
        // the overridden and the un-overridden path go through, so nothing downstream
        // ever compares an unresolved -1.
        $item->stock_action = (new StockVisibilityPolicy())->effectiveAction(stored: $item->stock_action ?? null);

        if ($active === null) {
            return;
        }

        // Translated overrides in the visitor's current language, else the default
        // language's; a field neither overrides inherits the item. Memo per (lang,
        // combination): the same active combination is resolved in several render
        // passes per page.
        $langSuffix = self::overlayLangSuffix();
        $transKey = $langSuffix . '|' . (int) $active->id;

        if (isset(self::$overlayTranslations[$transKey])) {
            $translation = self::$overlayTranslations[$transKey];
        } else {
            $translation = self::readOverlayTranslations(ids: [(int) $active->id])[(int) $active->id];
            self::$overlayTranslations[$transKey] = $translation;
        }

        foreach (self::TRANSLATABLE as $field) {
            if (($translation[$field] ?? '') !== '') {
                $item->$field = $translation[$field];
            }
        }

        // The combination's own gallery replaces the item's when it has one.
        $media = self::$overlayMedia[(int) $active->id]
            ?? MediaHelper::getMediaData(origin: 'combination', itemIDs: (int) $active->id);

        if ($media) {
            $item->medias = $media;
        }
    }
}

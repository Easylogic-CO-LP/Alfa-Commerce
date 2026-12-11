<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Model;

// No direct access.
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemViewEvent;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
use Alfa\Component\Alfa\Administrator\Event\Items\ItemDisplayEvent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper as AdminAlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\ItemField;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\ReadOnlyFields;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\Cart\CartService;
use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Alfa\Component\Alfa\Site\Service\FieldState\StateBagBuilder;
use Alfa\Component\Alfa\Site\Service\Pricing;
use Alfa\Component\Alfa\Site\Service\ShowOn\InitialState;
use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\ItemModel as BaseItemModel;
use Joomla\CMS\Router\Route;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Alfa model.
 *
 * @since  1.0.0
 */
class ItemModel extends BaseItemModel
{
    /**
     * Model context string.
     *
     * @var string
     */
    protected $_context = 'com_alfa.item';

    /**
     * Method to auto-populate the model state.
     *
     * Note. Calling getState in this method will result in recursion.
     *
     *
     * @throws Exception
     * @since  1.0.0
     */
    protected function populateState(): void
    {
        $app = Factory::getApplication();

        // Get the item ID from the request
        $id = RequestScalar::int($app->getInput(), 'id', 0);
        $this->setState('item.id', $id);
    }

    /**
     * Method to get an object.
     *
     * @param int|null $pk The id of the object to get.
     *
     * @return mixed Object on success, false on failure.
     *
     * @throws Exception
     * @since  1.0.0
     */
    public function getItem($pk = null): mixed
    {
        $user = $this->getCurrentUser();
        $pk = (int) ($pk ?: $this->getState('item.id'));

        if ($this->_item === null) {
            $this->_item = [];
        }

        if (!isset($this->_item[$pk])) {
            $db = $this->getDatabase();
            $query = $db->getQuery(true);

            $query->select(
                $this->getState(
                    'item.select',
                    ['a.*'],
                ),
            )
                ->from($db->quoteName('#__alfa_items', 'a'))
                ->where($db->quoteName('a.id') . ' = :pk')
                ->bind(':pk', $pk, ParameterType::INTEGER);

            // A draft, and a product whose categories are all unpublished, render for whoever may edit products:
            // the preview from the back office, while the listings and the search keep showing what a visitor sees.
            $editor = AdminAlfaHelper::can(section: 'items', action: 'edit');

            // A restricted product must be PRIVATE, not merely unlisted: without this
            // its own URL still served it to anyone who had the link. Judged for the
            // model's visitor: the identity on a page, the visitor a section's Try on a
            // product sets. A product none of whose categories opens to him is refused
            // too, as the listing hides it (Products of an unpublished category); for an
            // editor the categories' states are not asked, who may see them still is.
            $this->accessPolicy()->applyToItems(
                $query,
                'a',
                $editor ? CatalogAccessPolicy::CATEGORIES_ANY_STATE : CatalogAccessPolicy::CATEGORIES_PUBLISHED,
            );

            // Published state + active publish window: a draft, scheduled or expired
            // product must 404 by direct URL, exactly as the listing hides it. Empty
            // dates are stored NULL. The moment is the shared UTC clock (see
            // ActiveDateCondition::now()), never the DB's local-time NOW().
            $now = $db->quote(Pricing\ActiveDateCondition::now());
            $states = $editor ? '(0, 1)' : '(1)';

            $query->where($db->quoteName('a.state') . ' IN ' . $states)
                ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= ' . $now . ')')
                ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= ' . $now . ')');

            // Resolve translatable fields in the active language (current ->
            // default -> '') from the per-language tables. No main-table fallback.
            MultilingualHelper::addMultilingualJoinToQuery(
                query:             $query,
                mainAlias:         'a',
                mainPrimaryColumn: 'id',
                langTableBase:     '#__alfa_items',
                langPrimaryColumn: 'id_item',
                fields:            ['name', 'alias', 'short_desc', 'full_desc', 'meta_title', 'meta_desc', 'stock_low_message', 'stock_zero_message'],
            );

            $db->setQuery($query);
            $data = $db->loadObject();

            if (!$data) {
                throw new Exception(Text::_('COM_ALFA_ERROR_ITEM_NOT_FOUND'), 404);
            }

            // Setting correct stock action settings
            $settings = AlfaHelper::getGeneralSettings();

            if ($data->stock_action == -1) {
                $data->stock_action = $settings->get('stock_action', 0);
            }

            // The product's own stock messages, else the shop's: the stock action decides what the page does at no
            // stock, not which text it shows.
            if (empty($data->stock_low_message)) {
                $data->stock_low_message = $settings->get('stock_low_message');
            }

            if (empty($data->stock_zero_message)) {
                $data->stock_zero_message = $settings->get('stock_zero_message');
            }

            // Get categories
            $categories = $this->getItemCategories($pk);
            $categoryIDs = array_column($categories, 'id');
            $categoryMedia = !empty($categoryIDs)
                ? MediaHelper::getMediaData(origin: 'category', itemIDs: $categoryIDs)
                : [];

            $data->categories = [];

            foreach ($categories as $category) {
                $data->categories[$category['id']] = [
                    'name' => $category['name'],
                    'media' => $categoryMedia[$category['id']] ?? [],
                    'layouts' => json_decode($category['layouts'] ?: '{}', true) ?: [],
                ];
            }

            // Decoded once for the view's layout chain (item -> category -> params).
            $data->layouts = json_decode($data->layouts ?: '{}', true) ?: [];

            // Get manufacturers
            $manufacturers = $this->getItemManufacturers($pk);
            $manufacturerIDs = array_column($manufacturers, 'id');
            $manufacturerMedia = !empty($manufacturerIDs)
                ? MediaHelper::getMediaData(origin: 'manufacturer', itemIDs: $manufacturerIDs)
                : [];

            $data->manufacturers = [];

            foreach ($manufacturers as $manufacturer) {
                $data->manufacturers[$manufacturer['id']] = [
                    'name' => $manufacturer['name'],
                    'media' => $manufacturerMedia[$manufacturer['id']] ?? [],
                ];
            }

            // Get the item's fields, options, combinations and informational specs.
            $fieldData = ItemFieldsHelper::getDataForItem($pk);
            $data->fields = $fieldData->fields;
            $data->options = $fieldData->options;
            $data->combinations = $fieldData->combinations;
            $data->informational = $fieldData->informational;

            // The shipping and payment lists of the product and its combinations (ItemMethods), for its page and for a
            // cart line of it.
            foreach (MethodKind::cases() as $kind) {
                $data->{$kind->scopeProperty()} = ItemMethods::forItems($this->getDatabase(), $kind, [$pk])[$pk] ?? null;
            }

            // The page sections the visitor is shown on the product's page now: those its categories admit, whose
            // access level is one of the visitor's and whose publishing dates hold the moment, read once per request
            // whatever their dates and levels; the next moment one of them begins or ends, which the page's caching
            // follows; and the product's own sections, title and body in the page's language (PageSections draws them).
            $levels = array_map('intval', $user->getAuthorisedViewLevels());
            $moment = Pricing\ActiveDateCondition::now();
            $data->pageSections = PageSectionRecords::forItem(db: $this->getDatabase(), categoryIds: array_keys($data->categories), levels: $levels, now: $moment);
            $data->pageSectionsChangeAt = PageSectionRecords::nextChange(db: $this->getDatabase(), categoryIds: array_keys($data->categories), levels: $levels, now: $moment);
            $data->sections = ItemSections::forDisplay($this->getDatabase(), $pk);

            // Item gallery: the fallback the variant overlay may replace.
            $data->medias = MediaHelper::getMediaData(origin: 'item', itemIDs: $pk);

            // Resolve the buyer's request selection (combination sel[] + option
            // opt[] + plugin payloads conf[]), price the variant and overwrite the
            // item data: the SAME logic + parser the catalog cards use.
            $request = VariantHelper::requestSelection();

            // Selection SOURCE switch: a re-edit of an existing cart line seeds
            // the INITIAL render from the stored line (ownership-checked in
            // the service). Any live interaction (sel[]/opt[]/conf[] already in
            // the request) takes precedence, so the buyer's on-page changes
            // always win over the stored line. edit_line is a pure server-side
            // pointer; the configuration never rides the URL.
            $editLine = RequestScalar::int(Factory::getApplication()->getInput(), 'edit_line', 0);
            $hasRequest = $request['selection'] || $request['optionValueIds'] || $request['payloads'];

            if ($editLine > 0 && !$hasRequest) {
                $lineSelection = CartService::ambient()->lineConfiguration($data, $editLine);

                if ($lineSelection !== null) {
                    $request = $lineSelection;
                } else {
                    $editLine = 0; // absent / not owned -> a plain product page
                }
            }

            if ($editLine > 0) {
                $data->editLine = $editLine; // wrapper: "Update" + hidden edit_line
            }

            // Catalogue only: the storefront sells nothing, so no price is computed and the item says so; every
            // template reads $data->sellsOnline, never a view (the cards carry it too).
            $data->sellsOnline = ShopMode::sellsOnline();

            // The quantity the page opens with: the product's minimum, as a listing card prices it, or the quantity
            // the request states (recalculate() sets it), never under the minimum. The item says it ($data->pricedQuantity)
            // for a caller that draws beside the price (recalculate()'s stock line).
            $opening = Pricing\PricingIntent::catalog()->getQuantityForItem($data);
            $stated = $this->getState('quantity');
            $data->pricedQuantity = $stated === null ? $opening : max((int) $stated, $opening);

            if ($data->sellsOnline) {
                VariantHelper::resolveAndPrice(
                    $data,
                    $request['selection'],
                    Pricing\PriceContext::fromSession(),
                    new Pricing\PriceCalculator(),
                    $data->pricedQuantity,
                    $request['optionValueIds'],
                    $request['payloads'],
                );
            } else {
                VariantHelper::resolveWithoutPrice(
                    $data,
                    $request['selection'],
                    $request['optionValueIds'],
                    $request['payloads'],
                    Pricing\PriceContext::fromSession(),
                );
            }

            // Per-field payloads exposed for the render: the current-value
            // source a payload plugin seeds from, alongside where the variant/
            // option selection already lives on the resolved item.
            $data->fieldPayloads = $request['payloads'];

            // Sibling-selections snapshot for the field events (HasSelections):
            // a field reacting to ANOTHER field's choice (e.g. the configurator
            // sizing its pages from the chosen "Size" value) reads this instead
            // of re-parsing the request.
            $data->fieldSelections = [
                'sel' => $request['selection'],
                'opt' => $request['optionValueIds'],
            ];

            // Buy-form URLs. Unconditional: every addable item needs a form action,
            // whether or not it has interactive fields. The reload URL inside is the
            // one that stays conditional.
            $this->buildBuyUrls($data);

            // Get payment and shipment methods, for the groups the visitor is priced with: the product page lists what
            // the cart will offer, the product being the one line of the methods' scope (its page shows the shipping
            // methods it ships with).
            $customerGroups = Pricing\PriceContext::customerGroups(customer: $user);

            foreach (['payment', 'shipment'] as $kind) {
                $data->{$kind . '_methods'} = AlfaHelper::getFilteredMethods(
                    categories:    [],
                    manufacturers: [],
                    usergroups:    $customerGroups,
                    userId:        $user->id,
                    baseTable:     $kind,
                    lines:         [ProductMethods::line($data)],
                );
            }

            // The labels the product carries (Labels::carried()): the New label, the shop's labels ticked for it, its
            // own labels between their dates. One Not shown automatically on the product page is among them, drawn
            // nowhere by itself, for an override to print from $this->item->labels. Read whether or not the page draws
            // them: the REST resource states the ones the page shows.
            $data->labels = Labels::carried(item: $data);

            // Field display surfaces (selectors + cart slot). Opt-out via
            // setState('plugin.layouts', false) for data-only consumers (cart,
            // search autocomplete). Pricing/validation plugins are NOT gated here
            // (they always run via VariantHelper / the cart service).
            if ($this->getState('plugin.layouts', true)) {
                $this->dispatchFieldSurfaces($data);
            }

            // The fields as a template reads them: by number, each with its label, the values the item carries and
            // render(); every property of the definition stays on the entry.
            $byId = [];

            foreach ((array) $data->fields as $field) {
                $byId[(int) $field->id] = ItemField::of($field, $data);
            }

            $data->fields = $byId;

            $this->_item[$pk] = $data;
        }

        return $this->_item[$pk];
    }

    /**
     * Boot each field's plugin and harvest its product-page display surfaces: the
     * surface descriptors onto $field->surfaces (per slot) and the cart MAIN
     * slot replacement / CHILD siblings ($item->cart / $item->cartChildren). The
     * listing card does the same in ItemsModel via onItemListPrepare; this is the
     * product-page (onItemView) twin. A plain field's handler is a no-op. The
     * cart region and its children are kept here, changed only from the setters
     * of a field event that succeeded, and handed to the item after each field:
     * a write to $item->cart or $item->cartChildren from onItemView is not
     * kept, and a plugin that throws loses what it set.
     *
     * @param object $item The loaded item (carries ->fields).
     *
     * @since  2.0.0
     */
    protected function dispatchFieldSurfaces(object $item): void
    {
        // A product with no price applying offers no add to cart: core's main slot is no layout, which the
        // wrapper renders as nothing. One priced from a larger quantity keeps it, and the cart says from which quantity.
        // A field plugin that sets its own slot decides for itself, and the cart refuses the add in any case.
        $cart = [
            'layout' => ($item->price ?? null) === null && ($item->pricedFrom ?? null) === null ? '' : 'cart.add',
            'layoutData' => [],
            'layoutPluginType' => '',
            'layoutPluginName' => '',
        ];
        $cartChildren = [];
        $item->cart = $cart;
        $item->cartChildren = $cartChildren;

        // The page's surfaces are collected here and handed to the item as a read-only map after each contribution:
        // a plugin holding the item reads what the others contributed and cannot change it.
        $slots = [];
        $item->surfaces = new SurfaceMap();

        // One input-state bag for the whole product; the PHP RuleEvaluator paints the
        // initial visibility so a hidden field is emitted hidden (no FOUC); the JS
        // engine then owns every live toggle from the identical rule + state.
        $showonBag = StateBagBuilder::fromItem($item);

        // Each field's own plugin, through the plugin helper (targeted): booted through Joomla's list (a disabled
        // or missing one, or another family's, takes no part), asked only when it declares the hook.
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
                'currentValue' => $item->fieldPayloads[(int) $field->id] ?? null,
                'selections' => $item->fieldSelections ?? [],
            ]);

            // Isolated: a plugin whose handler throws loses this field's part, logged once, and the
            // product page renders without it.
            if (!$plugins->dispatchToIsolated($plugin, $event, 'the field #' . (int) $field->id . ' on the product page')) {
                // What the failed plugin wrote on the item's cart is not kept.
                $item->cart = $cart;
                $item->cartChildren = $cartChildren;

                continue;
            }

            // Contract guard: the surface's selector kind must match the field's
            // combination role (variant->sel[]/item, option->opt[]/price). Loud in dev.
            Surfaces::assertSelectorRole(
                $event->getSurfaces(),
                \in_array((int) $field->id, $item->variant->variantFieldIds ?? [], true),
                (int) $field->id,
                (string) $field->type,
            );

            // Cart MAIN slot: last field that sets one wins (REPLACE).
            if ($event->hasCartLayout()) {
                $cart = [
                    'layout' => $event->getCartLayout(),
                    'layoutData' => $event->getCartLayoutData(),
                    'layoutPluginType' => $event->getCartLayoutPluginType() ?: 'alfa-item-fields',
                    'layoutPluginName' => $event->getCartLayoutPluginName() ?: (string) $field->type,
                ];
            }

            // Cart CHILD slot: same granular contract as MAIN, but APPEND (sibling).
            if ($event->hasCartChild()) {
                $cartChildren[] = [
                    'layout' => $event->getCartChildLayout(),
                    'layoutData' => $event->getCartChildLayoutData(),
                    'layoutPluginType' => $event->getCartChildLayoutPluginType() ?: 'alfa-item-fields',
                    'layoutPluginName' => $event->getCartChildLayoutPluginName() ?: (string) $field->type,
                ];
            }

            // Handed after each field: what a plugin wrote on the item's cart outside the setters is not kept.
            $item->cart = $cart;
            $item->cartChildren = $cartChildren;

            // Aggregate this field's surfaces onto the page slot map (insertion
            // order); showon rides along.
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

        // Feature plugins (onItemDisplay): one event on the shared dispatcher after the
        // field surfaces (broadcast, a display phase, isolated), so their contributions land on
        // the same slot map, each owner defaulted to the plugin it names.
        $plugins = AlfaPluginHelper::get();
        $plugins->importGroup('alfa');
        $displayEvent = new ItemDisplayEvent('onItemDisplay', ['item' => $item]);
        $plugins->dispatchIsolated($displayEvent);
        $displayEvent->harvestInto($slots);
        $item->surfaces = new SurfaceMap($slots);

        // The labels and the sale tags onto the product-page slots (Labels), one stack per slot and corner.
        // Appended AFTER the surface reset above and once the price/discounts are
        // known (set by resolveAndPrice before this runs).
        Labels::contribute(item: $item, isListing: false);

        // Catalogue only, core's last word, after every pass that can change the buy area (the field events, the
        // feature plugins, the badges): the buy form's slots lose what anyone contributed to them but the informational
        // fields, each field the customer chooses that drew a surface there is a plain read-only row of the
        // Specifications section, and the cart main slot is none, whatever a plugin set.
        if (!($item->sellsOnline ?? true)) {
            $slots = ReadOnlyFields::replace(
                slots: $item->surfaces instanceof SurfaceMap ? $item->surfaces->toArray() : (array) ($item->surfaces ?? []),
                fields: (array) $item->fields,
                buySlots: [ItemSurface::BuyForm->value, ItemSurface::NearAddToCart->value, ItemSurface::Manual->value],
                into: ItemSurface::SpecificationsSection->value,
            );
            $item->cart = ReadOnlyFields::NO_CART;
            $item->surfaces = new SurfaceMap($slots);
        }
    }

    /**
     * Build the buy-form URLs on $data: the add-to-cart endpoint the form posts to, and the
     * canonical SEF reload URL (single 200; the active Itemid keeps the re-render inside the
     * current menu route), empty for an item that has nothing to re-render.
     *
     * @param object $data The item.
     *
     * @since  2.0.0
     */
    protected function buildBuyUrls(object $data): void
    {
        // The form's action, always: without it the buy form posts to the current page and a
        // shopper without JavaScript adds nothing at all.
        $data->addToCartUrl = Route::_('index.php?option=com_alfa&task=cart.addToCart');

        // Empty unless there is something to re-render: the template always prints it as the
        // buy form's data-action, and variant.js reads an empty one as nothing to reload.
        $data->reloadUrl = '';

        if (empty($data->fields)) {
            return;
        }

        $input = Factory::getApplication()->getInput();
        $reloadQuery = 'index.php?option=com_alfa&view=item&tmpl=component&id=' . (int) $data->id;

        if ($categoryId = RequestScalar::int($input, 'catid', 0)) {
            $reloadQuery .= '&category_id=' . $categoryId;
        }

        if ($activeItemid = RequestScalar::read($input, 'Itemid', null, 'int')) {
            $reloadQuery .= '&Itemid=' . $activeItemid;
        }

        // Keep the re-edit pointer across live reloads so the "Update" context
        // survives an on-page selection change (the submit still verifies it).
        if ($editLine = RequestScalar::int($input, 'edit_line', 0)) {
            $reloadQuery .= '&edit_line=' . $editLine;
        }

        $data->reloadUrl = Route::_($reloadQuery, false);
    }

    /**
     * The catalogue's access lists as they admit the model's visitor ({@see self::getCurrentUser()}): the identity of the
     * request on a page, or the visitor a page section's Try on a product reads the page for.
     *
     * @since  2.3.0
     */
    private function accessPolicy(): CatalogAccessPolicy
    {
        $user = $this->getCurrentUser();

        return new CatalogAccessPolicy(userId: (int) $user->id, groups: array_map('intval', $user->getAuthorisedGroups()));
    }

    /**
     * Get item categories
     *
     * @param int $pk Item ID
     *
     *
     * @since  1.0.0
     */
    protected function getItemCategories(int $pk): array
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select($db->quoteName(['c.id', 'c.layouts']))
            ->from($db->quoteName('#__alfa_categories', 'c'))
            ->join(
                'INNER',
                $db->quoteName('#__alfa_items_categories', 'ic'),
                $db->quoteName('c.id') . ' = ' . $db->quoteName('ic.category_id'),
            )
            ->where($db->quoteName('ic.item_id') . ' = :pk')
            ->where($db->quoteName('c.state') . ' = 1')
            ->bind(':pk', $pk, ParameterType::INTEGER);

        // A restricted category must not be named here either. Category restriction
        // deliberately does not hide the products inside it, so a public product can
        // legitimately sit under one, and this strip would then publish its name,
        // link and image to everyone who can see that product.
        $this->accessPolicy()->applyToCategories($query, 'c');

        // Resolve the category name in the active language from the per-language tables.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'c',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
            fields:            ['name'],
        );

        $db->setQuery($query);

        return $db->loadAssocList() ?: [];
    }

    /**
     * Get item manufacturers
     *
     * @param int $pk Item ID
     *
     *
     * @since  1.0.0
     */
    protected function getItemManufacturers(int $pk): array
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true);

        $query->select($db->quoteName('m.id'))
            ->from($db->quoteName('#__alfa_manufacturers', 'm'))
            ->join(
                'INNER',
                $db->quoteName('#__alfa_items_manufacturers', 'im'),
                $db->quoteName('m.id') . ' = ' . $db->quoteName('im.manufacturer_id'),
            )
            ->where($db->quoteName('im.item_id') . ' = :pk')
            ->bind(':pk', $pk, ParameterType::INTEGER);

        // Resolve the manufacturer name in the active language from the lang tables.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'm',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_manufacturers',
            langPrimaryColumn: 'id_manufacturer',
            fields:            ['name'],
        );

        $db->setQuery($query);

        return $db->loadAssocList() ?: [];
    }
}

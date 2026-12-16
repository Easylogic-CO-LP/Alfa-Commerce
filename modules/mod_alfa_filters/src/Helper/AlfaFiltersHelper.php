<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaFilters\Site\Helper;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Module\AlfaFilters\Site\Section\FilterSections;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Response\JsonResponse;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

class AlfaFiltersHelper
{
    /**
     * The sections that read the price index, which catalogue-only mode leaves out.
     *
     * @var string[]
     */
    private const PRICE_SECTIONS = ['price', 'on_sale', 'discount', 'discount_amount', 'discount_percent'];

    /**
     * The storefront Items model the filters read the listing's state from, made on first use.
     */
    private static ?ItemsModel $itemsModel = null;
    private static array $paramsCache = [];

    /**
     * The settings of the module that asks, read once a request: com_ajax calls this helper with no module of its own,
     * and the module's number comes in the X-Module-Id header. It is read among the published ones this visitor may see;
     * any other number, or none, has the settings of the first filters module Joomla gives the page, or the default ones.
     */
    private static function getParams(): Registry
    {
        $moduleId = (int) ($_SERVER['HTTP_X_MODULE_ID'] ?? 0);

        if (isset(self::$paramsCache[$moduleId])) {
            return self::$paramsCache[$moduleId];
        }

        if ($moduleId > 0) {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $now = Factory::getDate()->toSql();
            $query = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__modules'))
                ->where([
                    $db->quoteName('id') . ' = :id',
                    $db->quoteName('module') . ' = ' . $db->quote('mod_alfa_filters'),
                    $db->quoteName('published') . ' = 1',
                    $db->quoteName('client_id') . ' = 0',
                    '(' . $db->quoteName('publish_up') . ' IS NULL OR ' . $db->quoteName('publish_up') . ' <= :up)',
                    '(' . $db->quoteName('publish_down') . ' IS NULL OR ' . $db->quoteName('publish_down') . ' >= :down)',
                ])
                ->bind(':id', $moduleId, ParameterType::INTEGER)
                ->bind([':up', ':down'], $now)
                ->whereIn($db->quoteName('access'), array_map('intval', Factory::getApplication()->getIdentity()->getAuthorisedViewLevels()));
            $params = $db->setQuery($query)->loadResult();

            if ($params !== null) {
                return self::$paramsCache[$moduleId] = new Registry($params);
            }
        }

        $module = ModuleHelper::getModule('mod_alfa_filters');
        return self::$paramsCache[0] = new Registry($module->params);
    }

    /**
     * AJAX endpoint: render the filter form content (available/active filters, price range,
     * form fields) and return it as JSON. Reads the module id and dynamic-filtering flag from request
     * headers, then closes the application.
     *
     * @return void
     */
    public function getFiltersAjax()
    {
        $app = Factory::getApplication();
        $app->getLanguage()->load('com_alfa', JPATH_SITE);
        $app->getLanguage()->load('mod_alfa_filters', JPATH_SITE);

        $params = self::getParams();

        $alfa_filters = self::getAvailableFilters($params);
        $alfa_active_filters = self::getActiveFilters();
        $priceRange = self::getMinMaxPrice();

        // Read from header, consistent with X-Dynamic-Filtering
        $moduleId = (int) ($_SERVER['HTTP_X_MODULE_ID'] ?? 0);

        // The form's content as the module's page draws it: the template's override of default_form_content
        // (html/mod_alfa_filters) first, else the module's own, as ModuleHelper::getLayoutPath() finds it.
        $path = ModuleHelper::getLayoutPath('mod_alfa_filters', 'default_form_content');
        $layout = new FileLayout(basename($path, '.php'), \dirname($path));

        // Read dynamic_filtering from custom header (avoids polluting the URL)
        // JS sends X-Dynamic-Filtering header with the value set by the Dispatcher on page load
        $dynamic = (bool) ((int) ($_SERVER['HTTP_X_DYNAMIC_FILTERING'] ?? 0));

        $layoutData = [
            'alfa_filters' => $alfa_filters,
            'alfa_active_filters' => $alfa_active_filters,
            'moduleId' => $moduleId,
            'minimum_price' => $priceRange['min'],
            'maximum_price' => $priceRange['max'],
            'form_fields' => self::getFormFields($moduleId),
            'dynamic_filtering' => $dynamic,
            'sectionOrder' => self::getSectionOrder($params, $alfa_filters),
            'groupSettings' => self::getGroupSettings($params),
            'resultCount' => self::getResultCount(),
        ];

        $html = $layout->render($layoutData);

        $data = [
            'html' => $html,
            'priceRange' => $priceRange,
        ];

        $response = new JsonResponse($data, 'DONE', false);
        echo $response;

        Factory::getApplication()->close();
    }

    /**
     * Build the available filter options: the category tree (depth/product-count from params), and what the current
     * item filters leave of the manufacturers, the labels, the discount rules (when the module shows them), the item
     * fields' values and availability, counted once for a filter state and context and stored ({@see FacetStore}).
     *
     * @param Registry $params The module parameters.
     *
     * @return array ['category' => category tree, 'manufacturer' => available manufacturers, 'label' => available labels,
     *               'discount' => available discount rules, 'fields' => item field facets, 'stock' => availability].
     */
    public static function getAvailableFilters(Registry $params): array
    {
        $subcategory_depth = (int) $params->get('subcatecory_depth', 2);
        $productCount = (bool) $params->get('product_count', 1);

        // category_filter_subtree: when on AND we're browsing inside a category,
        // scope the category facet to THAT category's subtree (its descendants),
        // not the whole tree (a drill-down aid). Off (or at the catalog root) it
        // builds from the root as before.
        $treeRoot = 0;

        if ((int) ComponentHelper::getParams('com_alfa')->get('category_filter_subtree', 0) === 1) {
            $currentCategoryId = (int) self::getItemsModel()->getState('filter.category_id');

            if ($currentCategoryId > 0) {
                $treeRoot = $currentCategoryId;
            }
        }

        $allCategories = CategoryHelper::getCategoryTree(
            parentId: $treeRoot,
            maxDepth: $subcategory_depth,
            includeCount: $productCount,
        );

        $counted = self::counted(params: $params);

        return [
            'category' => $allCategories,
            'manufacturer' => $counted['manufacturer'],
            'label' => $counted['label'],
            'discount' => $counted['discount'],
            'fields' => $counted['fields'],
            'stock' => $counted['stock'],
        ];
    }

    /**
     * Whether the panel has the Discount section: the module's own Show or Hide, else (Use Global, the default) the
     * shop's Discount filter (Options, General, Catalog; Show where the Options were never saved). The module's own
     * choice wins over the Options. A module stored by a 2.3.0 build keeps its Yes or No as its own Show or Hide.
     *
     * @param Registry $params The module parameters.
     *
     * @since  3.0.0
     */
    public static function showsDiscount(Registry $params): bool
    {
        $own = (string) $params->get('show_discount', '');

        return $own === ''
            ? (int) ComponentHelper::getParams('com_alfa')->get('discount_filter', 1) === 1
            : $own === '1';
    }

    /**
     * What the current item filters leave, counted once for a filter state and context: stored, and served while
     * the catalogue and the stock are as they were counted ({@see FacetStore}).
     *
     * @param Registry $params The module parameters: whether counts and discount rules are shown.
     *
     * @return array{manufacturer: array, label: array, discount: array, fields: array, stock: array, price: array{min: float|null, max: float|null}, total: int}
     */
    private static function counted(Registry $params): array
    {
        $model = self::getItemsModel();
        $productCount = (bool) $params->get('product_count', 1);
        $showDiscount = self::showsDiscount(params: $params);

        return FacetStore::counted(model: $model, counts: [$productCount, $showDiscount], count: static function () use ($model, $productCount, $showDiscount): array {
            $allManufacturers = $model->getAvailableManufacturers();

            // The labels the result reaches, of those the shop offers as filters; with how many products tick each when
            // the merchant shows counts.
            $allLabels = $model->getAvailableLabels(withCounts: $productCount);

            // The discount rules that price products of the result now, when the module shows them; OR between several.
            $allDiscounts = $showDiscount ? $model->getAvailableDiscounts(withCounts: $productCount) : [];

            // Item-field value facets (Size, Color, ...), grouped per filterable field.
            $itemFields = $model->getAvailableItemFieldValues();

            // WHETHER A FIELD GROUPS IS THE FIELD'S OWN DECISION, made once in its type
            // settings. There is deliberately no module-level override: a blanket switch here
            // would stomp every field's setting at once (turning grouping on for fields a
            // merchant had explicitly left ungrouped), which is worse than having no override
            // at all. If per-module variation is ever needed it belongs per FIELD, not blanket.
            //
            // The group COUNTS are the one extra query the feature costs, so they are fetched
            // only for the fields that actually group. A catalogue with grouping off nowhere
            // queries exactly what it did before the feature existed.
            foreach ($itemFields as $fieldId => $facet) {
                $itemFields[$fieldId]['group_active'] = (bool) ($facet['group_default'] ?? false);

                if (empty($itemFields[$fieldId]['group_active']) || empty($facet['groups']['groups'])) {
                    continue;
                }

                $counts = $model->getFacetGroupCounts((int) $fieldId);

                foreach ($itemFields[$fieldId]['groups']['groups'] as $token => $group) {
                    $itemFields[$fieldId]['groups']['groups'][$token]['count'] = (int) ($counts[$token] ?? 0);
                }
            }

            $range = $model->getAvailablePriceRange();

            return [
                'manufacturer' => $allManufacturers,
                'label' => $allLabels,
                'discount' => $allDiscounts,
                'fields' => $itemFields,
                // Availability: how many sellable / not, under the other active filters.
                // Two counts, so only when the merchant shows counts at all.
                'stock' => $productCount ? $model->getAvailableStockCounts() : [],
                'price' => [
                    'min' => $range['min'] !== null ? floor($range['min']) : null,
                    'max' => $range['max'] !== null ? ceil($range['max']) : null,
                ],
                'total' => (int) $model->getTotal(),
            ];
        });
    }

    /**
     * The sections this module renders, in the order it renders them.
     *
     * ONE resolution for both render paths (the dispatcher on a page load and the com_ajax
     * refresh) because a panel that reordered itself the moment a shopper ticked a box
     * would be a bug nobody could reproduce from the configuration alone.
     *
     * The natural order comes from the item fields themselves: the facets arrive already
     * sorted by their backend `ordering`, and that is the sequence the panel follows unless
     * this module was explicitly rearranged. {@see FilterSections::resolve()} for how an
     * override is reconciled rather than obeyed.
     *
     * @param Registry $params The module parameters.
     * @param array $filters The available filters, as getAvailableFilters() built them.
     *
     * @return string[] Section keys in render order.
     */
    public static function getSectionOrder(Registry $params, array $filters): array
    {
        $fieldIds = array_map('intval', array_keys((array) ($filters['fields'] ?? [])));

        $sections = FilterSections::resolve(
            FilterSections::natural($fieldIds),
            $params->get('filter_sections', ''),
        );

        // The discount rules only where the module shows them.
        if (!self::showsDiscount(params: $params)) {
            $sections = array_values(array_diff($sections, ['discount']));
        }

        // Catalogue only: no price is read, so the panel draws no price range and no sale, saving or discount rule filter.
        return ShopMode::sellsOnline()
            ? $sections
            : array_values(array_diff($sections, self::PRICE_SECTIONS));
    }

    /**
     * How many products the current filters leave: the number the panel's foot shows, read
     * by the same items model as the facets, so it is the listing's own total. On the
     * listing's page the items model answers with the count the view already made for its
     * pagination, so the panel does not count the products a second time.
     */
    public static function getResultCount(): int
    {
        $model = self::getItemsModel();

        // Counted with the panel's other figures when the panel was asked for first, as both render paths do.
        return (int) (FacetStore::answered(model: $model)['total'] ?? $model->getTotal());
    }

    /**
     * How the panel's option groups (the categories, the manufacturers, each item field)
     * behave, read once for the page and for every refresh alike.
     *
     * @param Registry $params The module parameters.
     *
     * @return array{icon: string, turn: bool, search: int, length: int, lengths: array<string, int>}
     *                                                                                                icon: the opener's icon (chevron, caret, plus or none); turn:
     *                                                                                                whether it turns while its group is open; search: the fewest
     *                                                                                                options a group holds to get a search box, 0 when no group gets
     *                                                                                                one; length: how many options a group shows before Show more,
     *                                                                                                0 for all; lengths: a group's own length by its section key, the
     *                                                                                                number on its row in the sections composer ({@see FilterSections::decode()}).
     */
    public static function getGroupSettings(Registry $params): array
    {
        $icon = (string) $params->get('group_icon', 'chevron');
        $lengths = FilterSections::decode($params->get('filter_sections', ''))['lengths'];

        return [
            'icon' => \in_array($icon, ['chevron', 'caret', 'plus', 'none'], true) ? $icon : 'chevron',
            'turn' => (int) $params->get('group_icon_turn', 1) === 1,
            'search' => (int) $params->get('group_search', 1) === 1 ? max(1, (int) $params->get('group_search_min', 8)) : 0,
            'length' => max(0, (int) $params->get('group_length', 8)),
            'lengths' => $lengths,
        ];
    }

    /**
     * Get the currently active filters (those set in the request/state) from the items model.
     *
     * @return array The active filters.
     */
    public static function getActiveFilters(): array
    {
        $model = self::getItemsModel();

        return $model->getActiveFilters();
    }

    /**
     * Get the shared com_alfa Items model instance, instantiating and caching it on first call.
     *
     * @return ItemsModel The Items model.
     */
    private static function getItemsModel(): ItemsModel
    {
        return self::$itemsModel ??= Models::create(ItemsModel::class, ['ignore_request' => false]);
    }

    /**
     * Get rendered HTML for list and filter fields
     * Strips onchange attribute to prevent page reload
     * since the module uses AJAX filtering instead
     *
     * @param int $moduleId - The module's id
     */
    public static function getFormFields(int $moduleId): array
    {
        $model = self::getItemsModel();
        $filterForm = $model->getFilterForm();

        // 1. Remove onchange to prevent page reload
        $filterForm->setFieldAttribute('fullordering', 'onchange', '', 'list');
        $filterForm->setFieldAttribute('limit', 'onchange', '', 'list');
        $filterForm->setFieldAttribute('on_sale', 'onchange', '', 'filter');
        $filterForm->setFieldAttribute('new', 'onchange', '', 'filter');

        // 2. Set unique IDs using the module ID
        $filterForm->setFieldAttribute('fullordering', 'id', 'alfa_filters_ordering_' . $moduleId, 'list');
        $filterForm->setFieldAttribute('limit', 'id', 'alfa_filters_limit_' . $moduleId, 'list');
        $filterForm->setFieldAttribute('on_sale', 'id', 'alfa_filters_on_sale_' . $moduleId, 'filter');
        $filterForm->setFieldAttribute('new', 'id', 'alfa_filters_new_' . $moduleId, 'filter');
        $filterForm->setFieldAttribute('discount_amount_min', 'id', 'alfa_filters_discount_amount_min_' . $moduleId, 'filter');
        $filterForm->setFieldAttribute('discount_percent_min', 'id', 'alfa_filters_discount_percent_min_' . $moduleId, 'filter');

        // 3. Render the fields; one the form left out (the price and saving filters in catalogue-only mode)
        //    renders as nothing.
        $render = static function (string $name, string $group) use ($filterForm): string {
            $field = $filterForm->getField($name, $group);

            return $field ? (string) $field->input : '';
        };
        $orderingHtml = $render('fullordering', 'list');
        $limitHtml = $render('limit', 'list');
        $onSaleHtml = $render('on_sale', 'filter');
        $newHtml = $render('new', 'filter');
        $discountAmountMinHtml = $render('discount_amount_min', 'filter');
        $discountPercentMinHtml = $render('discount_percent_min', 'filter');

        return [
            'ordering' => $orderingHtml,
            'limit' => $limitHtml,
            'on_sale' => $onSaleHtml,
            'new' => $newHtml,
            'discount_amount_min' => $discountAmountMinHtml,
            'discount_percent_min' => $discountPercentMinHtml,
        ];
    }

    private static ?array $priceRange = null;

    /**
     * Get the available price range (floored min / ceiled max) for the current filters, cached per request.
     *
     * @return array ['min' => float|null, 'max' => float|null].
     */
    public static function getMinMaxPrice(): array
    {
        if (self::$priceRange === null) {
            $model = self::getItemsModel();
            $answered = FacetStore::answered(model: $model);

            // Counted with the panel's other figures when the panel was asked for first, as both render paths do.
            if ($answered !== null) {
                return self::$priceRange = $answered['price'];
            }

            $priceRange = $model->getAvailablePriceRange();

            self::$priceRange = [
                'min' => $priceRange['min'] !== null ? floor($priceRange['min']) : null,
                'max' => $priceRange['max'] !== null ? ceil($priceRange['max']) : null,
            ];
        }

        return self::$priceRange;
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\Database\ParameterType;

/**
 * The items list's cells a change made from the list paints again in place ([data-inline-cell][data-id]): each drawn by
 * the layout the list draws it with, from the product's row as stored now, so a refreshed cell and a listed one never
 * disagree.
 *
 * @since  2.3.0
 */
final class ItemListCells
{
    /**
     * Display bound: the most variants the list's SKU editor shows, a box each, as many as the price window edits
     * together (PriceWindow::GRID_VARIANTS); a product with more changes its variants' SKUs in its stock window or in
     * the product.
     *
     * @since  2.3.0
     */
    public const SKU_VARIANTS = PriceWindow::GRID_VARIANTS;

    /**
     * The Stock cell that opens a product's stock window (layout inventory.stock): the total of its stock, with how many
     * variants hold it when it has variants, and the way into the window for a user who may change it.
     *
     * @param int $itemId The product.
     * @param bool $canEdit Whether the user may change the product.
     *
     * @return string The cell markup.
     *
     * @since  2.3.0
     */
    public static function stock(int $itemId, bool $canEdit): string
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('a.stock'))
                ->select(
                    '(SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_item_combinations', 'cc')
                    . ' WHERE ' . $db->quoteName('cc.item_id') . ' = ' . $db->quoteName('a.id')
                    . ' AND ' . CombinationState::currentSql(column: $db->quoteName('cc.state'))
                    . ') AS ' . $db->quoteName('combination_count'),
                )
                ->from($db->quoteName('#__alfa_items', 'a'))
                ->where($db->quoteName('a.id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadObject();

        return LayoutHelper::render(layoutFile: 'inventory.stock', displayData: [
            'id'       => $itemId,
            'name'     => ItemModel::nameForStaff(itemId: $itemId),
            'stock'    => InventoryAvailabilityService::formatQuantity(value: (float) ($row->stock ?? 0)),
            'variants' => (int) ($row->combination_count ?? 0),
            'url'      => $canEdit ? Route::_('index.php?option=com_alfa&view=item&layout=stock&id=' . $itemId, false) : '',
        ], options: [
            'component' => 'com_alfa',
            'client' => 1,
        ]);
    }

    /**
     * A product's Available cell through the SAME layout the list uses, so a
     * stock change made from the list (the inline stock edit, the stock window)
     * does not leave a derived figure contradicting the one just saved.
     *
     * Server-rendered rather than assembled in JS: the cell's badge rules are
     * policy (low / backorder / out of stock / missing stock records / safety
     * stock), and a second implementation in the browser is a second place for
     * them to go wrong. The row facts are selected with the same expressions the
     * items list uses, so the refreshed cell and the listed one agree: the figure
     * is the product's salable projection, only combinations still in the
     * catalogue make it a product with combinations (an archived one is kept only
     * as the stock identity of order history), and a plain product's figure is
     * judged against the smallest quantity its quantity rules let the cart sell.
     *
     * @param int $itemId The product.
     *
     * @return string The cell markup.
     *
     * @since  2.0.0
     */
    public static function availability(int $itemId): string
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        $row = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName([
                    'a.manage_stock', 'a.available_quantity', 'a.stock_low', 'a.min_qty', 'a.backorder',
                    'a.quantity_min', 'a.quantity_step', 'a.quantity_max',
                ]))
                ->select(InventoryAvailabilityService::ledgerMissingSql(alias: 'a') . ' AS ' . $db->quoteName('ledger_missing'))
                ->select(
                    '(SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_item_combinations', 'cc')
                    . ' WHERE ' . $db->quoteName('cc.item_id') . ' = ' . $db->quoteName('a.id')
                    . ' AND ' . CombinationState::currentSql(column: $db->quoteName('cc.state'))
                    . ') AS ' . $db->quoteName('combination_count'),
                )
                ->select(
                    '(SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_item_combinations', 'tu')
                    . ' WHERE ' . $db->quoteName('tu.item_id') . ' = ' . $db->quoteName('a.id')
                    . ' AND ' . CombinationState::currentSql(column: $db->quoteName('tu.state'))
                    . ' AND COALESCE(' . $db->quoteName('tu.manage_stock') . ', ' . $db->quoteName('a.manage_stock')
                    . ', 0) = 1) AS ' . $db->quoteName('tracked_units'),
                )
                ->from($db->quoteName('#__alfa_items', 'a'))
                ->where($db->quoteName('a.id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadObject();

        $hasVariants = (int) ($row->combination_count ?? 0) > 0;

        // The smallest quantity the cart sells of a plain product, each rule resolved
        // as the cart resolves it: the figure is out of stock while it cannot reach
        // that quantity, and null means the rules accept no quantity at all. A product
        // with combinations is judged against one unit, as the list judges it; its
        // combinations carry their own rules.
        $quantityPolicy = \Alfa\Component\Alfa\Administrator\Service\Cart\CartQuantityPolicy::class;
        $saleMinimum = $hasVariants ? 1 : $quantityPolicy::saleMinimum(
            min:  $quantityPolicy::ruleValue(combination: null, item: $row->quantity_min ?? null),
            step: $quantityPolicy::ruleValue(combination: null, item: $row->quantity_step ?? null),
            max:  $quantityPolicy::ruleValue(combination: null, item: $row->quantity_max ?? null),
        );

        // The component and client are named rather than read from the request, so
        // the layout resolves from the back-end layouts in any caller, and an
        // administrator template override applies here exactly as it does to the
        // list's own cell.
        return LayoutHelper::render(layoutFile: 'inventory.availability', displayData: [
            'id' => $itemId,
            // A product with combinations tracks stock when any of its units does.
            'manageStock' => $hasVariants
                ? (int) ($row->tracked_units ?? 0) > 0
                : (int) ($row->manage_stock ?? 0) === 1,
            'hasVariants' => $hasVariants,
            // The same column the list passes (items.available_quantity).
            'available' => (float) ($row->available_quantity ?? 0),
            // Also set while the product is held unavailable until its stock figures
            // are repaired, so the hold itself is not passed a second time.
            'ledgerMissing' => (bool) ($row->ledger_missing ?? false),
            'integrityHold' => false,
            'saleMinimum' => $saleMinimum,
            // The EFFECTIVE threshold, not the raw column: a product left on
            // "Use Global" has one, and passing null here meant the list never
            // badged it as low. Same chain the notification and the dashboard
            // card resolve.
            'stockLow' => InventoryAvailabilityService::lowStockThreshold(
                combination: null,
                item: ($row->stock_low ?? null) === null ? null : (float) $row->stock_low,
            ) ?: null,
            'minQty' => (float) ($row->min_qty ?? 0),
            'backorder' => (string) ($row->backorder ?? ''),
        ], options: [
            'component' => 'com_alfa',
            'client' => 1,
        ]);
    }
}

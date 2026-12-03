<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * What the items list's stock window shows for one product (view item, layout stock): its own stock in the product
 * form's stock field (one figure for each location on a shop with several) and, below it, its variants.
 *
 *   one enabled location        each variant's cell as the product form's variants grid draws it
 *   several ($perLocation)      each variant's figure at each location ($locations), as its Edit window edits them
 *   past CELLS                  the first LISTED_VARIANTS variants, each with its stock on hand, read only, and how many
 *                               more there are; they are changed in the product
 *
 * CELLS bounds the cells the window edits, a variant's at each location: up to $editableVariants variants. Every change
 * is a stock instruction the item save hands to the stock ledger, as the product form's and the variant's Edit window's
 * are, never a write of a stock column. The window takes no check-out of its own, as the list's other quick edits: a
 * product another user holds checked out opens read only ($heldBy), and its save is refused while the other user holds
 * it. The stock is read with its state ({@see StockState}): a save made on stock that moved since, at any location, is
 * refused whole.
 *
 * @since  2.3.0
 */
final class StockWindow
{
    /**
     * Display bound: the most stock cells the window edits, a variant's at each location (variants times locations);
     * past it the window lists the variants. Work bound of its save too: a post with more figures is refused.
     *
     * @since  2.3.0
     */
    public const CELLS = 100;

    /**
     * Display bound: the most variants the window lists, with their stock, past the grid's bound.
     *
     * @since  2.3.0
     */
    public const LISTED_VARIANTS = PriceWindow::LISTED_VARIANTS;

    /**
     * No variant.
     *
     * @since  2.3.0
     */
    public const VARIANTS_NONE = 'none';

    /**
     * The variants grid's stock cells.
     *
     * @since  2.3.0
     */
    public const VARIANTS_GRID = 'grid';

    /**
     * The variants listed with their stock.
     *
     * @since  2.3.0
     */
    public const VARIANTS_LIST = 'list';

    /**
     * The product form's tab of a product's variants (the tab ids of tmpl/item/edit.php): Prices & variants.
     *
     * @since  2.3.0
     */
    public const PRODUCT_TAB_VARIANTS = 'combinations';

    /**
     * The product form's tab of a product's own stock: Stock.
     *
     * @since  2.3.0
     */
    public const PRODUCT_TAB_STOCK = 'logistics';

    /**
     * @param int $itemId The product.
     * @param bool $exists Whether it exists.
     * @param string $name Its name, for staff.
     * @param int $heldBy Another user who holds it checked out; 0 for none.
     * @param string $heldByName That user's name.
     * @param string $heldSince Since when, as stored (UTC).
     * @param string $stockState The state of its stock ({@see StockState}).
     * @param mixed $tracking Its own tracking setting (manage_stock), a variant's when it has none of its own.
     * @param bool $perLocation Whether the shop has several enabled locations: a variant's stock is edited at each.
     * @param list<array{id: int, title: string, enabled: bool}> $locations The locations a variant's stock is edited at
     *                                                                       on such a shop: every enabled one, then each
     *                                                                       disabled one a variant still holds stock at.
     * @param string $variants VARIANTS_NONE, VARIANTS_GRID or VARIANTS_LIST.
     * @param int $editableVariants The most variants the window edits: CELLS over the locations they are edited at.
     * @param int $variantCount Its current variants.
     * @param array $combinations The variants shown: every one for the grid, the first LISTED_VARIANTS for the list.
     * @param array<int, array<int, array{physical: float, reserved: float}>> $stockByCombination The shown variants'
     *                                                                                             stock by location.
     * @param int[] $enabledLocationIds The enabled locations.
     * @param array<int, string> $locationTitles Location titles by id.
     * @param string $sku The product's own SKU, what a variant's empty SKU box shows.
     *
     * @since  2.3.0
     */
    private function __construct(
        public readonly int $itemId,
        public readonly bool $exists,
        public readonly string $name,
        public readonly int $heldBy,
        public readonly string $heldByName,
        public readonly string $heldSince,
        public readonly string $stockState,
        public readonly mixed $tracking,
        public readonly bool $perLocation,
        public readonly array $locations,
        public readonly string $variants,
        public readonly int $editableVariants,
        public readonly int $variantCount,
        public readonly array $combinations,
        public readonly array $stockByCombination,
        public readonly array $enabledLocationIds,
        public readonly array $locationTitles,
        public readonly string $sku = '',
    ) {
    }

    /**
     * The window of a product, for the user who opens it.
     *
     * @param int $itemId The product.
     * @param int $userId The user.
     *
     * @since  2.3.0
     */
    public static function open(int $itemId, int $userId): self
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $product = $itemId <= 0 ? null : $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['a.id', 'a.checked_out', 'a.checked_out_time', 'a.manage_stock', 'a.sku']))
                ->select($db->quoteName('u.name', 'editor'))
                ->from($db->quoteName('#__alfa_items', 'a'))
                ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('a.checked_out'))
                ->where($db->quoteName('a.id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadObject();

        if ($product === null) {
            return new self(
                itemId: max(0, $itemId),
                exists: false,
                name: '#' . max(0, $itemId),
                heldBy: 0,
                heldByName: '',
                heldSince: '',
                stockState: '',
                tracking: null,
                perLocation: false,
                locations: [],
                variants: self::VARIANTS_NONE,
                editableVariants: 0,
                variantCount: 0,
                combinations: [],
                stockByCombination: [],
                enabledLocationIds: [],
                locationTitles: [],
            );
        }

        $checkedOut = (int) ($product->checked_out ?? 0);
        $heldBy = $checkedOut > 0 && $checkedOut !== $userId ? $checkedOut : 0;

        // The state first: what the window then shows is never older than the state its save is judged on.
        $state = StockState::of(itemId: $itemId);

        $enabledLocationIds = LocationPolicy::enabledIds(db: $db);
        $perLocation = \count($enabledLocationIds) > 1;
        $locations = $perLocation ? self::locationsOf(db: $db, itemId: $itemId, enabledLocationIds: $enabledLocationIds) : [];
        $editableVariants = intdiv(self::CELLS, max(1, \count($locations)));

        // One more than the window edits tells the cells from the list without counting them all.
        $first = ItemFieldsAdminHelper::getCombinations(itemId: $itemId, limit: $editableVariants + 1);
        $variants = $first === [] ? self::VARIANTS_NONE : (\count($first) > $editableVariants ? self::VARIANTS_LIST : self::VARIANTS_GRID);
        $combinations = $first;
        $count = \count($first);

        if ($variants === self::VARIANTS_LIST) {
            $combinations = ItemFieldsAdminHelper::getCombinations(itemId: $itemId, limit: self::LISTED_VARIANTS);
            $count = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__alfa_item_combinations'))
                    ->where($db->quoteName('item_id') . ' = :id')
                    ->where(CombinationState::currentSql(column: $db->quoteName('state')))
                    ->bind(':id', $itemId, ParameterType::INTEGER),
            )->loadResult();
        }

        // The shown variants' stock records, read once, as the grid reads them.
        $stockByCombination = ItemFieldsAdminHelper::combinationStockByLocation(
            itemId: $itemId,
            combinationIds: array_map(static fn (object $combination): int => (int) $combination->id, $combinations),
        );

        return new self(
            itemId: $itemId,
            exists: true,
            name: ItemModel::nameForStaff(itemId: $itemId),
            heldBy: $heldBy,
            heldByName: $heldBy > 0 ? (string) ($product->editor ?? ('#' . $heldBy)) : '',
            heldSince: $heldBy > 0 ? (string) ($product->checked_out_time ?? '') : '',
            stockState: $state,
            tracking: $product->manage_stock,
            perLocation: $perLocation,
            locations: $locations,
            variants: $variants,
            editableVariants: $editableVariants,
            variantCount: $count,
            combinations: array_values($combinations),
            stockByCombination: $stockByCombination,
            enabledLocationIds: $enabledLocationIds,
            locationTitles: KeyedColumn::read(
                db: $db,
                query: $db->getQuery(true)
                    ->select($db->quoteName(['id', 'title']))
                    ->from($db->quoteName('#__alfa_inventory_locations')),
                key: 'id',
                column: 'title',
            ),
            sku: trim((string) ($product->sku ?? '')),
        );
    }

    /**
     * The locations a variant's stock is edited at on a shop with several: every enabled location, then each disabled
     * one a variant of the product still holds stock at (it can be drained there, never filled), in the order the
     * variant's Edit window lists them (the default first, then by title).
     *
     * @param DatabaseInterface $db The connection.
     * @param int $itemId The product.
     * @param int[] $enabledLocationIds The enabled locations.
     *
     * @return list<array{id: int, title: string, enabled: bool}>
     *
     * @since  2.3.0
     */
    private static function locationsOf(DatabaseInterface $db, int $itemId, array $enabledLocationIds): array
    {
        $holding = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select('DISTINCT ' . $db->quoteName('location_id'))
                ->from($db->quoteName('#__alfa_inventory_stock'))
                ->where($db->quoteName('item_id') . ' = :id')
                ->where($db->quoteName('combination_id') . ' > 0')
                ->where('ABS(' . $db->quoteName('quantity') . ') > ' . sprintf('%.8F', InventoryAvailabilityService::QUANTITY_TOLERANCE))
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadColumn() ?: []);
        $locations = [];

        foreach ($db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'title']))
                ->from($db->quoteName('#__alfa_inventory_locations'))
                ->order($db->quoteName('is_default') . ' DESC, ' . $db->quoteName('title') . ' ASC'),
        )->loadObjectList() ?: [] as $location) {
            $id = (int) $location->id;
            $enabled = \in_array($id, $enabledLocationIds, true);

            if ($enabled || \in_array($id, $holding, true)) {
                $locations[] = ['id' => $id, 'title' => (string) $location->title, 'enabled' => $enabled];
            }
        }

        return $locations;
    }

    /**
     * Whether the window may save: the product exists and no other user holds it.
     *
     * @since  2.3.0
     */
    public function editable(): bool
    {
        return $this->exists && $this->heldBy === 0;
    }

    /**
     * The address of the product form opened on the tab the window is about, raw: the variants' tab for a product with
     * variants, else the tab of its own stock. Joomla's tabs open the tab its fragment names. Back from the form to the
     * products list.
     *
     * @since  2.3.0
     */
    public function productLink(): string
    {
        return Route::link('administrator', AlfaHelper::withReturn(
            url: 'index.php?option=com_alfa&task=item.edit&id=' . $this->itemId,
            return: base64_encode('index.php?option=com_alfa&view=items'),
        ), false) . '#' . ($this->variants === self::VARIANTS_NONE ? self::PRODUCT_TAB_STOCK : self::PRODUCT_TAB_VARIANTS);
    }

    /**
     * A listed variant's stock on hand, summed over its locations; '' for one that does not track it.
     *
     * @param object $combination The variant.
     *
     * @since  2.3.0
     */
    public function onHand(object $combination): string
    {
        if ((int) ($combination->manage_stock ?? $this->tracking ?? 0) !== 1) {
            return '';
        }

        return InventoryAvailabilityService::formatQuantity(
            value: array_sum(array_column($this->stockByCombination[(int) $combination->id] ?? [], 'physical')),
        );
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * What the items list's stock window shows for one product (view item, layout stock): its own stock in the product
 * form's stock field and, below it, its variants.
 *
 *   up to GRID_VARIANTS variants   the variants grid's stock cells, as the product form draws them
 *   more                           the first LISTED_VARIANTS variants, each with its stock on hand, read only, and how
 *                                  many more there are; they are changed in the product
 *
 * The bounds are the price window's ({@see PriceWindow}). Every change is a stock instruction the item save hands to
 * the stock ledger, as the product form's are, never a write of a stock column. The window takes no check-out of its
 * own, as the list's other quick edits: a product another user holds checked out opens read only ($heldBy), and its
 * save is refused while the other user holds it. The stock is read with its state ({@see StockState}): a save made on
 * stock that moved since is refused whole.
 *
 * @since  2.3.0
 */
final class StockWindow
{
    /**
     * Display bound: the most variants the window edits in the variants grid; past it the window lists them.
     *
     * @since  2.3.0
     */
    public const GRID_VARIANTS = PriceWindow::GRID_VARIANTS;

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
     * @param int $itemId The product.
     * @param bool $exists Whether it exists.
     * @param string $name Its name, for staff.
     * @param int $heldBy Another user who holds it checked out; 0 for none.
     * @param string $heldByName That user's name.
     * @param string $heldSince Since when, as stored (UTC).
     * @param string $stockState The state of its stock ({@see StockState}).
     * @param mixed $tracking Its own tracking setting (manage_stock), a variant's when it has none of its own.
     * @param string $variants VARIANTS_NONE, VARIANTS_GRID or VARIANTS_LIST.
     * @param int $variantCount Its current variants.
     * @param array $combinations The variants shown: every one for the grid, the first LISTED_VARIANTS for the list.
     * @param array<int, array<int, array{physical: float, reserved: float}>> $stockByCombination The shown variants'
     *                                                                                             stock by location.
     * @param int[] $enabledLocationIds The enabled locations.
     * @param array<int, string> $locationTitles Location titles by id.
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
        public readonly string $variants,
        public readonly int $variantCount,
        public readonly array $combinations,
        public readonly array $stockByCombination,
        public readonly array $enabledLocationIds,
        public readonly array $locationTitles,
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
                ->select($db->quoteName(['a.id', 'a.checked_out', 'a.checked_out_time', 'a.manage_stock']))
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
                variants: self::VARIANTS_NONE,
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

        // One more than the grid holds tells the grid from the list without counting them all.
        $first = ItemFieldsAdminHelper::getCombinations(itemId: $itemId, limit: self::GRID_VARIANTS + 1);
        $variants = $first === [] ? self::VARIANTS_NONE : (\count($first) > self::GRID_VARIANTS ? self::VARIANTS_LIST : self::VARIANTS_GRID);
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
        $shown = array_flip(array_map(static fn (object $combination): int => (int) $combination->id, $combinations));
        $stockByCombination = array_intersect_key(ItemFieldsAdminHelper::combinationStockByLocation(itemId: $itemId), $shown);

        return new self(
            itemId: $itemId,
            exists: true,
            name: ItemModel::nameForStaff(itemId: $itemId),
            heldBy: $heldBy,
            heldByName: $heldBy > 0 ? (string) ($product->editor ?? ('#' . $heldBy)) : '',
            heldSince: $heldBy > 0 ? (string) ($product->checked_out_time ?? '') : '',
            stockState: $state,
            tracking: $product->manage_stock,
            variants: $variants,
            variantCount: $count,
            combinations: array_values($combinations),
            stockByCombination: $stockByCombination,
            enabledLocationIds: LocationPolicy::enabledIds(db: $db),
            locationTitles: $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'title']))
                    ->from($db->quoteName('#__alfa_inventory_locations')),
            )->loadAssocList('id', 'title') ?: [],
        );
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

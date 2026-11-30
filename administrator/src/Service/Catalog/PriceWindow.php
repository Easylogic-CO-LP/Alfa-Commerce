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
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * What the items list's price window shows for one product (view item, layout prices): its own price rows in the
 * product form's editor and, below them, its variants.
 *
 *   up to GRID_VARIANTS variants   the variants grid's price cells, as the product form draws them
 *   more                           the first LISTED_VARIANTS variants, each with the price a visitor pays, read only,
 *                                  and how many more there are; they are changed in the product
 *
 * The window takes no check-out of its own, as the list's other quick edits: a product another user holds checked out
 * opens read only ($heldBy), and its save is refused while the other user holds it.
 *
 * @since  2.3.0
 */
final class PriceWindow
{
    /**
     * Display bound: the most variants the window edits in the variants grid; past it the window lists them.
     *
     * @since  2.3.0
     */
    public const GRID_VARIANTS = 20;

    /**
     * Display bound: the most variants the window lists, with their prices, past the grid's bound.
     *
     * @since  2.3.0
     */
    public const LISTED_VARIANTS = 100;

    /**
     * The user-state key of a refused save's price rows, shown again for this product only (KeptPost).
     *
     * @since  2.3.0
     */
    public const KEPT_POST = 'com_alfa.edit.item.prices.data';

    /**
     * No variant.
     *
     * @since  2.3.0
     */
    public const VARIANTS_NONE = 'none';

    /**
     * The variants grid's price cells.
     *
     * @since  2.3.0
     */
    public const VARIANTS_GRID = 'grid';

    /**
     * The variants listed with their prices.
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
     * @param string $pricesState The state of its own stored price rows ({@see PricesState}).
     * @param string $variants VARIANTS_NONE, VARIANTS_GRID or VARIANTS_LIST.
     * @param int $variantCount Its current variants.
     * @param array $combinations The variants shown: every one for the grid, the first LISTED_VARIANTS for the list.
     * @param array<int, ItemPriceFigure> $figures The listed variants' prices, by variant id.
     * @param array<int, string> $stock The grid's variants' stock, by variant id; '' for one that does not track it.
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
        public readonly string $pricesState,
        public readonly string $variants,
        public readonly int $variantCount,
        public readonly array $combinations,
        public readonly array $figures,
        public readonly array $stock,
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
                pricesState: '',
                variants: self::VARIANTS_NONE,
                variantCount: 0,
                combinations: [],
                figures: [],
                stock: [],
            );
        }

        $checkedOut = (int) ($product->checked_out ?? 0);
        $heldBy = $checkedOut > 0 && $checkedOut !== $userId ? $checkedOut : 0;

        // One more than the grid holds tells the grid from the list without counting them all.
        $first = ItemFieldsAdminHelper::getCombinations(itemId: $itemId, limit: self::GRID_VARIANTS + 1);
        $variants = $first === [] ? self::VARIANTS_NONE : (\count($first) > self::GRID_VARIANTS ? self::VARIANTS_LIST : self::VARIANTS_GRID);
        $combinations = $first;
        $count = \count($first);
        $figures = [];
        $stock = [];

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
            $figures = ItemListPrices::forVariants(itemId: $itemId, combinationIds: array_map(static fn (object $combination): int => (int) $combination->id, $combinations));
        }

        if ($variants === self::VARIANTS_GRID) {
            // The figure the grid shows in its own Stock column: the physical quantity, summed over the locations.
            $byLocation = ItemFieldsAdminHelper::combinationStockByLocation(itemId: $itemId);

            foreach ($combinations as $combination) {
                $tracks = (int) ($combination->manage_stock ?? $product->manage_stock ?? 0) === 1;
                $stock[(int) $combination->id] = $tracks
                    ? InventoryAvailabilityService::formatQuantity(value: array_sum(array_column($byLocation[(int) $combination->id] ?? [], 'physical')))
                    : '';
            }
        }

        return new self(
            itemId: $itemId,
            exists: true,
            name: ItemModel::nameForStaff(itemId: $itemId),
            heldBy: $heldBy,
            heldByName: $heldBy > 0 ? (string) ($product->editor ?? ('#' . $heldBy)) : '',
            heldSince: $heldBy > 0 ? (string) ($product->checked_out_time ?? '') : '',
            pricesState: PricesState::ofItems(itemIds: [$itemId])[$itemId] ?? '',
            variants: $variants,
            variantCount: $count,
            combinations: array_values($combinations),
            figures: $figures,
            stock: $stock,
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
}

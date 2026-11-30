<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Alfa\Component\Alfa\Site\Service\Pricing\PricingIntent;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * The Price column of the items list and the variants' prices in the price window: what an anonymous visitor pays a
 * piece, with tax, in the shop's default currency ({@see AlfapricesField::anyContext()}), at the product's opening
 * quantity, its minimum, by the rule the shop's cards and its price index price a product at
 * (PricingIntent::catalog()), so the list and the shop never differ. Read from the price rows by the shop's own engine,
 * never from the storefront's price index, so a save shows at once.
 *
 * The units of a product are those the shop sells: the product itself when it has no published variant or a published
 * variant priced as the product (no price row of its own, no discount switch of its own and no discount rule naming
 * it), and each published variant priced on its own. Two variants with the same own price rows, the same discount
 * switch and the same discount rules naming them are priced the same in every context (every other discount and the
 * taxes are the product's), so one of them is priced for all: the engine runs once for each different price, never
 * for each variant. A page's products are loaded in one batch.
 *
 * Display bound ({@see self::VARIANT_PRICES}): a product whose published variants have more different prices than that
 * is not summed up in the list; its cell says so and its price window lists them. So the list never runs the engine
 * more than VARIANT_PRICES + 1 times for one product, whatever its number of variants.
 *
 * Work bound ({@see self::PAGE_PRODUCTS}): a page prices its first PAGE_PRODUCTS products, whatever its list limit (All,
 * 200, 500); each product past them is not worked out and opens its price window, which prices it there. So one page
 * runs the engine at most VARIANT_PRICES + 1 times for each of PAGE_PRODUCTS products, whatever the catalogue and the
 * list limit.
 *
 * @since  2.3.0
 */
final class ItemListPrices
{
    /**
     * Display bound: the most different variant prices one product's figure is computed from in the list. The same
     * number as the variants the price window edits in its grid (PriceWindow::GRID_VARIANTS).
     *
     * @since  2.3.0
     */
    public const VARIANT_PRICES = 20;

    /**
     * Work bound: the most products one list page prices. Past it a product's cell opens its price window instead of
     * showing a figure, and the page says so once.
     *
     * @since  2.3.0
     */
    public const PAGE_PRODUCTS = 100;

    /**
     * The columns of a price row that decide what it charges: two variants whose own rows agree on these, in the same
     * order, with the same discount switch and the same discount rules naming them, have the same price.
     *
     * @since  2.3.0
     */
    private const PRICING_COLUMNS = [
        'mode', 'value', 'operation', 'override_value', 'override_type',
        'currency_id', 'country_id', 'usergroup_id', 'user_id',
        'quantity_start', 'quantity_end', 'publish_up', 'publish_down',
    ];

    /**
     * The figures of a list page under the page's work bound: its first PAGE_PRODUCTS products priced (forItems()), each
     * product past them not worked out (ItemPriceFigure::deferred()), at no cost.
     *
     * @param int[] $itemIds The page's products, in the list's order.
     *
     * @return array<int, ItemPriceFigure> By product id, in the order given.
     *
     * @since  2.3.0
     */
    public static function forPage(array $itemIds): array
    {
        $itemIds = self::ids(ids: $itemIds);
        $figures = self::forItems(itemIds: \array_slice($itemIds, 0, self::PAGE_PRODUCTS));

        foreach (\array_slice($itemIds, self::PAGE_PRODUCTS) as $itemId) {
            $figures[$itemId] = ItemPriceFigure::deferred();
        }

        return $figures;
    }

    /**
     * The figure of each product of a list page.
     *
     * @param int[] $itemIds The products.
     *
     * @return array<int, ItemPriceFigure> By product id, in the order asked.
     *
     * @since  2.3.0
     */
    public static function forItems(array $itemIds): array
    {
        $plan = self::plan(itemIds: $itemIds);
        $results = self::price(units: $plan['units'], quantities: $plan['quantities']);
        $figures = [];

        foreach (array_keys($plan['products']) as $itemId) {
            $figures[$itemId] = isset($plan['beyond'][$itemId])
                ? ItemPriceFigure::beyond(prices: $plan['beyond'][$itemId])
                : self::figure(results: $results[$itemId] ?? [], weights: $plan['weights'][$itemId] ?? [], quantity: $plan['quantities'][$itemId] ?? 1);
        }

        return $figures;
    }

    /**
     * What a page's figures are computed from, before anything is priced: for each product the units the engine prices
     * (0 for the product itself, else one variant for each different price of its published variants), how many
     * variants each unit stands for, the quantity it is priced at (its opening quantity), and the products past the
     * display bound with their number of different prices, which are not priced at all.
     *
     * @api READ ONLY: the work the Price column of a list page asks of the pricing engine.
     *
     * @param int[] $itemIds The products.
     *
     * @return array{products: array<int, true>, units: array<int, int[]>, weights: array<int, array<int, int>>, beyond: array<int, int>, quantities: array<int, int>}
     *
     * @since  2.3.0
     */
    public static function plan(array $itemIds): array
    {
        $itemIds = self::ids(ids: $itemIds);
        $plan = ['products' => array_fill_keys($itemIds, true), 'units' => [], 'weights' => [], 'beyond' => [], 'quantities' => []];

        if ($itemIds === []) {
            return $plan;
        }

        $variants = self::signatures(itemIds: $itemIds, combinationIds: null, publishedOnly: true);
        $plan['quantities'] = self::openingQuantities(itemIds: $itemIds);

        foreach ($itemIds as $itemId) {
            $own = $variants[$itemId] ?? [];
            $groups = [];
            $asProduct = 0;

            foreach ($own as $combinationId => $signature) {
                if ($signature === null) {
                    $asProduct++;

                    continue;
                }

                $groups[$signature] ??= ['unit' => $combinationId, 'count' => 0];
                $groups[$signature]['count']++;
            }

            if (\count($groups) > self::VARIANT_PRICES) {
                $plan['beyond'][$itemId] = \count($groups);

                continue;
            }

            // The product itself is a unit when it sells as itself: with no published variant, or with one priced as it.
            if ($own === [] || $asProduct > 0) {
                $plan['units'][$itemId][] = 0;
                $plan['weights'][$itemId][0] = $asProduct;
            }

            foreach ($groups as $group) {
                $plan['units'][$itemId][] = $group['unit'];
                $plan['weights'][$itemId][$group['unit']] = $group['count'];
            }
        }

        return $plan;
    }

    /**
     * The figure of each of some variants of one product: what a visitor pays for that variant, the variants priced
     * once for each different price.
     *
     * @param int $itemId The product.
     * @param int[] $combinationIds Its variants; one that is not a current variant of it is left out.
     *
     * @return array<int, ItemPriceFigure> By variant id, in the order asked.
     *
     * @since  2.3.0
     */
    public static function forVariants(int $itemId, array $combinationIds): array
    {
        $combinationIds = self::ids(ids: $combinationIds);

        if ($itemId <= 0 || $combinationIds === []) {
            return [];
        }

        $signatures = self::signatures(itemIds: [$itemId], combinationIds: $combinationIds, publishedOnly: false)[$itemId] ?? [];
        $unitOf = [];
        $representative = [];

        foreach ($combinationIds as $combinationId) {
            if (!\array_key_exists($combinationId, $signatures)) {
                continue;
            }

            $signature = $signatures[$combinationId];
            $unitOf[$combinationId] = $signature === null ? 0 : ($representative[$signature] ??= $combinationId);
        }

        if ($unitOf === []) {
            return [];
        }

        $quantity = self::openingQuantities(itemIds: [$itemId])[$itemId] ?? 1;
        $results = self::price(units: [$itemId => array_values(array_unique($unitOf))], quantities: [$itemId => $quantity])[$itemId] ?? [];
        $figures = [];

        foreach ($unitOf as $combinationId => $unit) {
            $figures[$combinationId] = self::figure(results: [$unit => $results[$unit] ?? null], weights: [$unit => 1], quantity: $quantity);
        }

        return $figures;
    }

    /**
     * What decides each variant's price: for every variant asked, the digest of its own published price rows (their
     * pricing columns, in id order) with its discount switch and the discount rules that name it (DiscountUnits); null
     * for a variant priced as its product. In the grid's order. Four reads for all the products: their variants, their
     * variants' own rows, and the rules naming them in each of the two lists.
     *
     * @param int[] $itemIds The products.
     * @param int[]|null $combinationIds Only these variants; null for every one.
     * @param bool $publishedOnly Only the published variants (the list); every current one otherwise (the window).
     *
     * @return array<int, array<int, string|null>> By product, then by variant.
     *
     * @since  2.3.0
     */
    private static function signatures(array $itemIds, ?array $combinationIds, bool $publishedOnly): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'item_id', 'discount_rules']))
            ->from($db->quoteName('#__alfa_item_combinations'))
            ->whereIn($db->quoteName('item_id'), $itemIds)
            ->where($publishedOnly
                ? $db->quoteName('state') . ' = ' . CombinationState::PUBLISHED
                : CombinationState::currentSql(column: $db->quoteName('state')))
            ->order($db->quoteName('item_id') . ' ASC, ' . $db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        if ($combinationIds !== null) {
            $query->whereIn($db->quoteName('id'), $combinationIds);
        }

        $variants = $db->setQuery($query)->loadObjectList() ?: [];

        if ($variants === []) {
            return [];
        }

        $rows = [];
        $prices = $db->getQuery(true)
            ->select($db->quoteName(array_merge(['combination_id'], self::PRICING_COLUMNS)))
            ->from($db->quoteName('#__alfa_items_prices'))
            ->whereIn($db->quoteName('item_id'), $itemIds)
            ->where($db->quoteName('state') . ' = 1')
            ->order($db->quoteName('combination_id') . ' ASC, ' . $db->quoteName('id') . ' ASC');

        if ($combinationIds !== null) {
            $prices->whereIn($db->quoteName('combination_id'), $combinationIds);
        } else {
            $prices->where($db->quoteName('combination_id') . ' IS NOT NULL');
        }

        foreach ($db->setQuery($prices)->loadAssocList() ?: [] as $row) {
            $combinationId = (int) $row['combination_id'];
            unset($row['combination_id']);
            $rows[$combinationId][] = array_values($row);
        }

        $named = DiscountUnits::rulesNaming(db: $db, combinationIds: array_map(static fn (object $variant): int => (int) $variant->id, $variants));
        $signatures = [];

        foreach ($variants as $variant) {
            $own = $rows[(int) $variant->id] ?? [];
            $switch = $variant->discount_rules === null ? null : (int) $variant->discount_rules;
            $rules = $named[(int) $variant->id] ?? null;

            $signatures[(int) $variant->item_id][(int) $variant->id] = $own === [] && $switch === null && $rules === null
                ? null
                : md5((string) json_encode([$switch, $own, $rules]));
        }

        return $signatures;
    }

    /**
     * Price units of some products in one batch, each product's at its opening quantity, under the price card's context.
     *
     * @param array<int, int[]> $units Variant ids by product id, 0 for the product itself.
     * @param array<int, int> $quantities The opening quantity of each product.
     *
     * @return array<int, array<int, PriceResult>> By product, then by unit.
     *
     * @since  2.3.0
     */
    private static function price(array $units, array $quantities): array
    {
        if ($units === []) {
            return [];
        }

        return (new PriceCalculator())->calculateUnits(
            units: $units,
            quantities: array_replace(array_fill_keys(array_keys($units), 1), array_intersect_key($quantities, $units)),
            context: AlfapricesField::anyContext(),
        );
    }

    /**
     * The quantity each product opens with, its minimum, by the rule the shop's cards and its price index price it at
     * (PricingIntent::catalog()): one read for all of them.
     *
     * @param int[] $itemIds The products.
     *
     * @return array<int, int> By product id, every id given.
     *
     * @since  2.3.0
     */
    private static function openingQuantities(array $itemIds): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'quantity_min']))
                ->from($db->quoteName('#__alfa_items'))
                ->whereIn($db->quoteName('id'), $itemIds),
        )->loadObjectList('id') ?: [];
        $intent = PricingIntent::catalog();
        $quantities = [];

        foreach ($itemIds as $itemId) {
            $quantities[$itemId] = $intent->getQuantityForItem($rows[$itemId] ?? (object) ['id' => $itemId]);
        }

        return $quantities;
    }

    /**
     * The figure of priced units: one figure when they all cost the same (with the price a sale was taken off when every
     * one of them is that same sale), else the lowest to the highest; none when no unit has a price.
     *
     * @param array<int, PriceResult|null> $results By unit.
     * @param array<int, int> $weights How many variants each unit stands for, by unit (0 for the product with no variant).
     * @param int $quantity The quantity the units were priced at.
     *
     * @since  2.3.0
     */
    private static function figure(array $results, array $weights, int $quantity): ItemPriceFigure
    {
        $priced = [];
        $unpriced = 0;

        foreach ($weights as $unit => $weight) {
            $result = $results[$unit] ?? null;

            if (!$result instanceof PriceResult || !$result->isPriced()) {
                $unpriced += $weight;

                continue;
            }

            $priced[] = $result;
        }

        if ($priced === []) {
            return ItemPriceFigure::none();
        }

        $low = $priced[0]->getPrice();
        $high = $low;

        foreach ($priced as $result) {
            $price = $result->getPrice();
            $low = $price->lessThan($low) ? $price : $low;
            $high = $price->greaterThan($high) ? $price : $high;
        }

        if (!$low->equals($high)) {
            // A sale on some of the variants: the range says it, never which of its ends it moved.
            $sale = array_filter($priced, static fn (PriceResult $result): bool => $result->isReduced() && $result->getBasePriceWithTax()->greaterThan($result->getPrice())) !== [];

            return ItemPriceFigure::range(low: $low, high: $high, unpriced: $unpriced, quantity: $quantity, sale: $sale);
        }

        return ItemPriceFigure::price(price: $low, from: self::saleFrom(results: $priced), unpriced: $unpriced, quantity: $quantity);
    }

    /**
     * The price a sale was taken off, when every unit is reduced from the same price, above what it charges.
     *
     * @param PriceResult[] $results The priced units, all charging the same.
     *
     * @since  2.3.0
     */
    private static function saleFrom(array $results): ?Money
    {
        $from = null;

        foreach ($results as $result) {
            $before = $result->getBasePriceWithTax();

            if (!$result->isReduced() || !$before->greaterThan($result->getPrice()) || ($from !== null && !$before->equals($from))) {
                return null;
            }

            $from = $before;
        }

        return $from;
    }

    /**
     * Positive ids, each once, in the order given.
     *
     * @param array $ids The ids.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }
}

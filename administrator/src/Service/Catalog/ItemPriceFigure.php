<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Pricing\Money;

/**
 * The price a product, or one of its variants, shows in the items list and in its price window
 * ({@see ItemListPrices}): what an anonymous visitor pays a piece, with tax, in the shop's default currency, at the
 * product's opening quantity (its minimum), as the product's card in the shop shows it.
 *
 *   PRICE   one figure; with a sale, the price it was taken off ($from)
 *   RANGE   the lowest to the highest, when the variants are priced differently; $sale when some of them are on sale
 *   NONE    no price applies
 *   BEYOND  more different variant prices than the list sums up ({@see ItemListPrices::VARIANT_PRICES}): no figure
 *   DEFERRED not worked out on this page, a product past the page's work bound ({@see ItemListPrices::PAGE_PRODUCTS})
 *
 * @since  2.3.0
 */
final class ItemPriceFigure
{
    /**
     * One figure.
     *
     * @since  2.3.0
     */
    public const PRICE = 'price';

    /**
     * The lowest to the highest.
     *
     * @since  2.3.0
     */
    public const RANGE = 'range';

    /**
     * No price applies.
     *
     * @since  2.3.0
     */
    public const NONE = 'none';

    /**
     * More different variant prices than the list sums up.
     *
     * @since  2.3.0
     */
    public const BEYOND = 'beyond';

    /**
     * Not worked out on this page: a product past the page's work bound.
     *
     * @since  2.3.0
     */
    public const DEFERRED = 'deferred';

    /**
     * @param string $kind PRICE, RANGE, NONE, BEYOND or DEFERRED.
     * @param Money|null $low The figure, or the lowest of a range.
     * @param Money|null $high The highest of a range; the figure itself otherwise.
     * @param Money|null $from The price a sale was taken off: a single figure only, null without a sale.
     * @param int $unpriced How many of the variants summed up have no price.
     * @param int $prices How many different variant prices a BEYOND product has.
     * @param int $quantity The quantity the figure is priced at, the product's opening quantity: a piece's price when
     *                      that many are bought.
     * @param bool $sale Whether some of a range's variants are on sale (a single figure says it by $from).
     *
     * @since  2.3.0
     */
    private function __construct(
        public readonly string $kind,
        public readonly ?Money $low = null,
        public readonly ?Money $high = null,
        public readonly ?Money $from = null,
        public readonly int $unpriced = 0,
        public readonly int $prices = 0,
        public readonly int $quantity = 1,
        public readonly bool $sale = false,
    ) {
    }

    /**
     * One figure, with the price it was taken off when a sale gives it.
     *
     * @param Money $price What the visitor pays.
     * @param Money|null $from The price before the sale; null without one.
     * @param int $unpriced How many of the variants summed up have no price.
     * @param int $quantity The quantity it is priced at.
     *
     * @since  2.3.0
     */
    public static function price(Money $price, ?Money $from = null, int $unpriced = 0, int $quantity = 1): self
    {
        return new self(kind: self::PRICE, low: $price, high: $price, from: $from, unpriced: $unpriced, quantity: max(1, $quantity));
    }

    /**
     * The lowest to the highest.
     *
     * @param Money $low The lowest.
     * @param Money $high The highest.
     * @param int $unpriced How many of the variants summed up have no price.
     * @param int $quantity The quantity they are priced at.
     * @param bool $sale Whether some of the variants are on sale.
     *
     * @since  2.3.0
     */
    public static function range(Money $low, Money $high, int $unpriced = 0, int $quantity = 1, bool $sale = false): self
    {
        return new self(kind: self::RANGE, low: $low, high: $high, unpriced: $unpriced, quantity: max(1, $quantity), sale: $sale);
    }

    /**
     * No price applies.
     *
     * @since  2.3.0
     */
    public static function none(): self
    {
        return new self(kind: self::NONE);
    }

    /**
     * More different variant prices than the list sums up.
     *
     * @param int $prices How many different prices.
     *
     * @since  2.3.0
     */
    public static function beyond(int $prices): self
    {
        return new self(kind: self::BEYOND, prices: $prices);
    }

    /**
     * Not worked out on this page: its price window prices it.
     *
     * @since  2.3.0
     */
    public static function deferred(): self
    {
        return new self(kind: self::DEFERRED);
    }
}

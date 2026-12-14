<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Cart;

use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Closure;

defined('_JEXEC') or die;

/**
 * The outcome of adding a product, and what the confirmation shows.
 *
 * The add answers with a line and two running totals rather than a cart,
 * because that is all the confirmation card and the drawer counter display.
 * Handing over the cart instead would let a layout ask it anything, and the
 * card would be one question away from re-pricing the whole basket mid-render.
 *
 * THE LINE IS THE ONE THE SHOPPER JUST GOT. It is re-read after the write, so
 * it carries the price the cart charges with it in place rather than the price
 * quoted before it existed.
 *
 * THE GRAND TOTAL IS COMPUTED WHEN IT IS READ. It holds the carriage, so the
 * chosen carrier is asked for it: an add whose caller shows no total (a
 * confirmation that is off, an order bought again) asks no carrier.
 *
 * @since  2.0.0
 */
final class CartAddResult
{
    /**
     * @var Money|null The grand total, once read.
     * @since 2.3.0
     */
    private ?Money $total = null;

    /**
     * @param bool $added Whether a line was stored.
     * @param int $lineId The line it landed on; 0 when nothing was stored.
     * @param object|null $line That line, priced in the cart it now belongs to.
     * @param int $itemCount Distinct lines in the cart afterwards; 0 when
     *                       nothing was added, unless the cart already held
     *                       the available quantity.
     * @param int $quantity Units in the cart afterwards, the same way.
     * @param (Closure(): Money)|null $grandTotal What the cart comes to
     *                                            afterwards, computed when
     *                                            grandTotal() is first read, or
     *                                            null when nothing was added
     *                                            and there is nothing to show.
     * @param StockLimit|null $stockLimit What the shelf said: the cart
     *                                    already held the available quantity, so
     *                                    nothing more of that stock went in (an
     *                                    edit still re-configures its line), or
     *                                    now holds it, the request cut to it;
     *                                    null when it said nothing.
     *
     * @since  2.0.0
     */
    public function __construct(
        public readonly bool $added,
        public readonly int $lineId,
        public readonly ?object $line,
        public readonly int $itemCount,
        public readonly int $quantity,
        private ?Closure $grandTotal = null,
        public readonly ?StockLimit $stockLimit = null,
    ) {
    }

    /**
     * What the cart comes to after the add, computed the first time it is read; null when nothing was added.
     *
     * @since  2.3.0
     */
    public function grandTotal(): ?Money
    {
        if ($this->grandTotal !== null) {
            $this->total = ($this->grandTotal)();
            $this->grandTotal = null;
        }

        return $this->total;
    }
}

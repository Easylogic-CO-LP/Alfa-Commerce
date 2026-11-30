<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use RuntimeException;

/**
 * A write of a product's stock refused because the stock it was made on changed since it was read
 * ({@see StockState::assertUnchanged()}): nothing of the write is kept, and the writer reads the stock again.
 *
 * @since  2.3.0
 */
final class StockStateChanged extends RuntimeException
{
    /**
     * @param int $itemId The product.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly int $itemId)
    {
        parent::__construct('stock: the product\'s stock changed since you read it (stock_state). Read it again. Nothing was saved.');
    }
}

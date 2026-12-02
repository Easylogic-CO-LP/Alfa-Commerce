<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {aitem} variable in a text: the product's card, as the shop's lists draw it (the listing's card, with its price
 * and its add to cart, opening on the variant named), in the listing's grid, so it is as wide as a card of the shop's
 * lists. The card itself is the listing's (html/com_alfa/items/default_item.php when the template overrides it).
 *
 * Overridable as html/layouts/com_alfa/tokens/aitem.php.
 *
 * @var array{itemId: int, variantId: int, card: string} $displayData
 *      itemId     The product.
 *      variantId  The variant its card opens on, 0 for the product's own.
 *      card       Its card, HTML, drawn by the shop's listing; never empty.
 */

\defined('_JEXEC') or die;

?>
<div class="alfa-products">
    <div class="list-container">
        <?php echo $displayData['card']; ?>
    </div>
</div>

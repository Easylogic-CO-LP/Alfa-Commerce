<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * One {alfaitem} token in a text: the product's card, as the shop's lists draw it (the listing's card, with its price
 * and its add to cart), in the listing's grid, so it is as wide as a card of the shop's lists. A template overrides it
 * as html/plg_content_alfaitems/item.php.
 *
 * @var array{itemId: int, card: string} $displayData
 *      itemId  The product.
 *      card    Its card, HTML, drawn by the shop's listing; never empty.
 */

\defined('_JEXEC') or die;

?>
<div class="alfa-products">
    <div class="list-container">
        <?php echo $displayData['card']; ?>
    </div>
</div>

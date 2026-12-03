<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One {aitem 12 show=...} variable in a text: only the parts of the product it asks for, in the order written. The
 * picture, the name, the SKU and the price sit in one link to the product's page (a span for link=0); the button sits
 * outside the link, after it, or before it when it is written before every other part. For example
 * {aitem 12 show=image,name,price,button} draws:
 *
 *   div.product-parts
 *     a.product-parts-link > span.product-parts-image (img), span.product-parts-name, span.product-parts-price
 *     div.product-parts-buy (the card's button)
 *
 * The price is the card's price block, with its tax display, its discount and a price from a larger quantity, at the
 * quantity the card opens with; its breakdown, a control that opens, is left out, since nothing that is pressed may sit
 * inside a link. The button is the card's buy area, Add to cart or Choose options, a buy box of its own for the shop's
 * scripts (data-item-id): its quantity goes to the cart with the product, the price in the link stays as drawn.
 *
 * Overridable as html/layouts/com_alfa/tokens/aitem_parts.php.
 *
 * @var array{
 *     itemId: int, variantId: int, parts: list<string>, link: string, name: string, sku: string, image: string,
 *     imageAlt: string, price: string, button: string, action: string
 * } $displayData
 *      itemId     The product.
 *      variantId  The variant shown, 0 for the product's own.
 *      parts      The parts to draw, in the order written, each with something to show: image, name, sku, price,
 *                 button; never empty.
 *      link       The product page's address, on the variant shown, not escaped; '' for link=0.
 *      name       The name its card shows.
 *      sku        Its SKU, the variant's own when it has one.
 *      image      Its first picture's address (the variant's own first), not escaped.
 *      imageAlt   The picture's alt: the name when the name part is not drawn, '' when it is.
 *      price      Its price block, HTML.
 *      button     Its card's buy area, HTML.
 *      action     The buy form's address, not escaped.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;

$data = $displayData;
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$inLink = array_values(array_diff($data['parts'], ['button']));
$button = \in_array('button', $data['parts'], true);
$buttonFirst = $button && $data['parts'][0] === 'button';
$tag = $data['link'] !== '' ? 'a' : 'span';

ob_start();
?>
<?php if ($button): ?>
<div class="product-parts-buy" data-item-id="<?php echo (int) $data['itemId']; ?>">
    <form class="product-parts-form" data-item-form action="<?php echo $escape($data['action']); ?>" method="post">
        <input type="hidden" name="item_id" value="<?php echo (int) $data['itemId']; ?>">
        <?php echo HTMLHelper::_('form.token'); ?>
        <?php echo $data['button']; ?>
    </form>
</div>
<?php endif; ?>
<?php
$buy = ob_get_clean();
?>
<div class="product-parts" data-product="<?php echo (int) $data['itemId']; ?>" data-variant="<?php echo (int) $data['variantId']; ?>">
    <?php echo $buttonFirst ? $buy : ''; ?>
    <?php if ($inLink !== []): ?>
    <<?php echo $tag; ?> class="product-parts-link"<?php echo $tag === 'a' ? ' href="' . $escape($data['link']) . '"' : ''; ?>>
        <?php foreach ($inLink as $part): ?>
            <?php if ($part === 'image'): ?>
        <span class="product-parts-image"><img src="<?php echo $escape($data['image']); ?>" alt="<?php echo $escape($data['imageAlt']); ?>" loading="lazy"></span>
            <?php elseif ($part === 'name'): ?>
        <span class="product-parts-name"><?php echo $escape($data['name']); ?></span>
            <?php elseif ($part === 'sku'): ?>
        <span class="product-parts-sku"><?php echo $escape($data['sku']); ?></span>
            <?php elseif ($part === 'price'): ?>
        <span class="product-parts-price"><?php echo $data['price']; ?></span>
            <?php endif; ?>
        <?php endforeach; ?>
    </<?php echo $tag; ?>>
    <?php endif; ?>
    <?php echo $buttonFirst ? '' : $buy; ?>
</div>

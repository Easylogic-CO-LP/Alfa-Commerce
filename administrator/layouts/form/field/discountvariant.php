<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A discount rule's product row, its variant cell (DiscountVariantField): the whole product, or one of its current
 * variants. A row with no product yet, or a product with no variant, says so and posts the whole product. A variant the
 * row names that is no longer the product's stays the selected choice, marked, so that the save refuses it. When the
 * row's product changes, discount-variants.js asks $url for the cell of the new product and swaps it in. A template
 * overrides this layout at html/layouts/com_alfa/form/field/discountvariant.php.
 *
 * Receives Joomla's field layout data and: $itemId (the row's product, 0 for none), $combinations (its current
 * variants: id, label, state), $combinationId (the variant the row names, 0 for the whole product), $known (whether
 * that variant is one of $combinations) and $url (the address that draws the cell again).
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

extract($displayData);

$e = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
$selected = static fn (bool $is): string => $is ? ' selected' : '';
?>
<div class="discount-variant" data-discount-variant data-url="<?php echo $e($url); ?>">
    <?php if ($itemId <= 0 || ($combinations === [] && $known)) : ?>
        <p class="form-text mb-0"><?php echo Text::_($itemId <= 0 ? 'COM_ALFA_DISCOUNT_UNIT_PICK_FIRST' : 'COM_ALFA_DISCOUNT_UNIT_NO_VARIANTS'); ?></p>
        <input type="hidden" name="<?php echo $e($name); ?>" value="">
    <?php else : ?>
        <select id="<?php echo $e($id); ?>" name="<?php echo $e($name); ?>" class="form-select">
            <option value=""<?php echo $selected($combinationId === 0); ?>><?php echo Text::_('COM_ALFA_DISCOUNT_UNIT_WHOLE'); ?></option>
            <?php foreach ($combinations as $combination) : ?>
                <option value="<?php echo (int) $combination['id']; ?>"<?php echo $selected($combinationId === (int) $combination['id']); ?>>
                    <?php echo $e((int) $combination['state'] === 1 ? $combination['label'] : Text::sprintf('COM_ALFA_DISCOUNT_UNIT_UNPUBLISHED', $combination['label'])); ?>
                </option>
            <?php endforeach; ?>
            <?php if (!$known) : ?>
                <option value="<?php echo (int) $combinationId; ?>" selected><?php echo $e(Text::sprintf('COM_ALFA_DISCOUNT_UNIT_GONE', $combinationId)); ?></option>
            <?php endif; ?>
        </select>
    <?php endif; ?>
</div>

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The Image cell of the variants grid: the variant's first image as a thumbnail, with how many more it has, or a
 * small drop zone for a variant without one. A file dropped or chosen there stays in the cell's own file input, which
 * the product's form posts with its Save: the image is stored then, with the product, as the variant's image
 * (ItemModel::saveCombinationImages()), and a form closed without saving sends nothing. Until the Save the cell shows
 * the chosen file, says when it is stored and offers to take it back out; combinations.js fills and shows these parts
 * only, so no markup is made by the script.
 *
 * Layout variables:
 * @var  int          $combinationId The variant.
 * @var  int          $mediaCount    How many images the variant has.
 * @var  object|null  $first         Its first image (thumbnail_url, alt), null for none.
 * @var  string       $label         The variant's label, for the control's title and the image's alt.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

extract($displayData, EXTR_OVERWRITE);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$first ??= null;
$mediaCount = (int) ($mediaCount ?? 0);
$label = (string) ($label ?? '');
$imageOf = Text::sprintf('COM_ALFA_COMBINATION_IMAGE_FOR', $label);
?>
<div class="variant-image" data-variant-image data-combination-id="<?php echo (int) $combinationId; ?>">
<?php if ($first !== null) : ?>
    <button type="button" class="variant-image-open" data-studio-images
            title="<?php echo $escape(Text::sprintf('COM_ALFA_COMBINATION_IMAGE_OPEN', $label)); ?>">
        <img src="<?php echo $escape((string) $first->thumbnail_url); ?>"
             alt="<?php echo $escape((string) ($first->alt ?: $label)); ?>" width="56" height="56" loading="lazy">
        <?php if ($mediaCount > 1) : ?>
            <span class="variant-image-more"><?php echo $escape(Text::sprintf('COM_ALFA_COMBINATION_IMAGE_MORE', $mediaCount - 1)); ?></span>
        <?php endif; ?>
    </button>
<?php else : ?>
    <label class="variant-image-drop" data-variant-image-drop title="<?php echo $escape(Text::_('COM_ALFA_COMBINATION_IMAGE_DROP')); ?>">
        <input type="file" name="jform[combination_images][<?php echo (int) $combinationId; ?>]" accept="image/*"
               class="visually-hidden" data-variant-image-file aria-label="<?php echo $escape($imageOf); ?>">
        <span class="variant-image-empty" data-variant-image-empty>
            <span class="icon-upload" aria-hidden="true"></span>
            <span class="variant-image-drop-text"><?php echo Text::_('COM_ALFA_COMBINATION_IMAGE_DROP_SHORT'); ?></span>
        </span>
        <img class="variant-image-picked" data-variant-image-preview data-variant-image-picked alt="<?php echo $escape($imageOf); ?>"
             width="56" height="56" hidden>
    </label>
    <button type="button" class="variant-image-clear" data-variant-image-clear data-variant-image-picked hidden
            title="<?php echo $escape(Text::_('COM_ALFA_COMBINATION_IMAGE_CLEAR')); ?>"
            aria-label="<?php echo $escape(Text::_('COM_ALFA_COMBINATION_IMAGE_CLEAR')); ?>">
        <span class="icon-times" aria-hidden="true"></span>
    </button>
    <span class="variant-image-note" data-variant-image-picked hidden><?php echo Text::_('COM_ALFA_COMBINATION_IMAGE_ON_SAVE'); ?></span>
<?php endif; ?>
</div>

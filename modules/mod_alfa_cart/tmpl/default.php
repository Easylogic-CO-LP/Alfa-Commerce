<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

$imageType = $params->get('imageType', '3');
$imageFile = $params->get('imageFile', '');
$imageInline = $params->get('imageInline', '');
$animation = $params->get('animation', 'zoomIn');
// What the module does when a product is added anywhere on the page (cart.js reads it).
$onAdd = $params->get('on_add', 'refresh') === 'open' ? 'open' : 'refresh';

?>

<?php // The toggler is a button, so the keyboard reaches it and Enter or Space opens the drawer; the
      // script keeps aria-expanded in step with the drawer. Its name says what its counter shows, and the
      // script writes it again from data-label-counted when the counter changes; its picture is hidden
      // from screen readers, as the name says it all. ?>
<?php $countedLabel = Text::_($togglerCounterMode === 'items' ? 'MOD_ALFA_CART_TOGGLER_ITEMS' : 'MOD_ALFA_CART_TOGGLER_QUANTITY'); ?>
<div class="alfa-app mod-alfa-cart mod-alfa-cart-<?php echo (int) $module->id; ?> <?php echo $animation?>" data-mod-cart-outer data-module-id="<?php echo (int) $module->id; ?>" data-on-add="<?php echo $onAdd; ?>">
    <button type="button" class="cart-toggler" aria-label="<?php echo htmlspecialchars(sprintf($countedLabel, (int) $togglerCounter), ENT_QUOTES, 'UTF-8'); ?>" data-label-counted="<?php echo htmlspecialchars($countedLabel, ENT_QUOTES, 'UTF-8'); ?>" aria-haspopup="dialog" aria-expanded="false" aria-controls="mod-alfa-cart-drawer-<?php echo (int) $module->id; ?>" data-counter="<?php echo $togglerCounter; ?>" data-counter-mode="<?php echo $togglerCounterMode; ?>">
        <?php if ($imageType == '0' && !empty($imageFile)) {
            echo HtmlHelper::image($imageFile, '', ['aria-hidden' => 'true']);
        } elseif ($imageType == '1' && !empty($imageInline)) {
            echo '<span aria-hidden="true">' . $imageInline . '</span>';
        } elseif ($imageType == '3') {?>
        <svg fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="50" height="50" aria-hidden="true" focusable="false">
            <path d="M95.34,94,31.42,89.36,29,75.25H10.66v4h15L35.5,137a9.82,9.82,0,1,0,11.35,3.36h29.4a9.8,9.8,0,1,0,7.89-4H39.44l-1.5-8.73H86.11ZM44.77,146.16a5.81,5.81,0,1,1-5.8-5.82h0A5.82,5.82,0,0,1,44.77,146.16Zm45.17,0a5.81,5.81,0,1,1-5.81-5.81h0A5.82,5.82,0,0,1,89.94,146.16ZM37.26,123.61,32.12,93.43l58.07,4.18-7.13,26Z" transform="translate(-10.66 -75.25)"/>
        </svg>
    <?php }?>
    </button>

    <?php // A dialog the script opens as a modal: the browser draws it in its top layer,
          // placed against the screen, so a page header that slides away with a transform
          // cannot carry the drawer off the screen with it. ?>
    <dialog class="mod-alfa-cart-data" id="mod-alfa-cart-drawer-<?php echo (int) $module->id; ?>" aria-label="<?php echo htmlspecialchars(Text::_('MOD_ALFA_CART_TOGGLER'), ENT_QUOTES, 'UTF-8'); ?>">
        <?php require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_items'); ?>
    </dialog>
</div>
<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Cart region: the NOTIFY slot. The "notify me when available" button of a unit (the product, or the variant a complete
 * selection names) that cannot be bought now, whose stock action is Notify and that could be bought once in stock: the
 * shop sells online and a price applies to the visitor (the model's $item->cartState->showNotify, set in
 * VariantHelper).
 * Drawn by the wrapper beside the MAIN slot, not inside it, so a plugin's replacement of the add to cart keeps it. The
 * button opens the request window (cart.notify_dialog), which a product that offers the button for any of its units
 * owes the page once ($item->cartState->mayNotify, StockAlertDialog::owe()); the script attaches through
 * data-action="cart-notify" and reads the unit from the button's data-item-id, data-combination-id and data-selection
 * (the variant's field => value, JSON). No inline handler ships to the storefront.
 *
 * @var object $displayData The item (carries ->cartState).
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\StockAlertDialog;
use Joomla\CMS\Language\Text;

$item = $displayData;
$state = $item->cartState ?? null;

if (!empty($state->mayNotify)) {
    StockAlertDialog::owe();
}

if (empty($state->showNotify)) {
    return;
}

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<div class="item-cart-notify">
    <button type="button" class="action primary" data-action="cart-notify" aria-haspopup="dialog"
            data-item-id="<?php echo (int) $item->id; ?>"
            data-combination-id="<?php echo (int) $state->notifyCombination; ?>"
            data-selection="<?php echo $esc((string) json_encode((object) $state->notifySelection)); ?>"
            data-product-name="<?php echo $esc((string) ($item->name ?? '')); ?>"
            data-product-url="<?php echo $esc((string) ($item->link ?? '')); ?>"><?php echo Text::_('COM_ALFA_NOTIFY_ME_BUTTON_TEXT'); ?></button>
</div>

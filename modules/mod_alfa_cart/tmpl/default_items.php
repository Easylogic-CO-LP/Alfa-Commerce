<?php

/**
 * @package        Alfa Commerce
 * @author         Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license        GNU General Public License version 3 or later; see LICENSE
 */

use Alfa\Component\Alfa\Site\Helper\CartShows;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Module\AlfaCart\Site\Helper\AlfaCartHelper;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

if (isset($displayData)) {
    extract($displayData);
}

// The reading of the visitor's cart is what this layout renders from, once the visitor opened the drawer. The page
// hands none, only how much the cart holds (counts, from its rows): a cart that holds lines is drawn waiting for its
// reading, which the module's script asks for when the drawer is opened. A visitor who has no cart, or an empty one, is
// drawn the empty drawer, read from nothing.
$snapshot = ($snapshot ?? null);
$counts = ($counts ?? null);

$priceSettings = ($priceSettings ?? null);

// The amounts the cart shows, as the Options' switches set them for the cart page (CartShows): a line's prices here,
// the totals' rows in default_totals.php.
$shows = CartShows::options();

$items = $snapshot === null ? [] : $snapshot->lines;
$itemsCount = $snapshot === null ? (int) ($counts['lines'] ?? 0) : count($items);
$pending = $snapshot === null && $itemsCount > 0;

?>

<div class="mod-alfa-cart-data-inner" data-cart-items="<?php echo $itemsCount; ?>"<?php echo $pending ? ' data-cart-pending aria-busy="true"' : ''; ?>>
    <div class="cart-header">
        <div class="cart-quantity">
			<?php if ($itemsCount > 0): ?>
                <span class="cart-quantity-number"><?php echo $itemsCount; ?></span>
			<?php endif; ?>
            <span class="cart-quantity-label">
                <?php echo Text::plural('MOD_ALFA_CART_NUMBER_OF_ITEMS', $itemsCount); ?>
            </span>
        </div>
        <button type="button" class="close-btn" aria-label="<?php echo Text::_('MOD_ALFA_CART_CLOSE'); ?>">
            <svg
                    aria-hidden="true"
                    focusable="false"
                    fill="currentColor"
                    height="24"
                    width="24"
                    viewBox="0 0 320.591 320.591"
                    xmlns="http://www.w3.org/2000/svg">
                <path d="m30.391 318.583c-7.86.457-15.59-2.156-21.56-7.288-11.774-11.844-11.774-30.973 0-42.817l257.812-257.813c12.246-11.459 31.462-10.822 42.921 1.424 10.362 11.074 10.966 28.095 1.414 39.875l-259.331 259.331c-5.893 5.058-13.499 7.666-21.256 7.288z"/>
                <path d="m287.9 318.583c-7.966-.034-15.601-3.196-21.257-8.806l-257.813-257.814c-10.908-12.738-9.425-31.908 3.313-42.817 11.369-9.736 28.136-9.736 39.504 0l259.331 257.813c12.243 11.462 12.876 30.679 1.414 42.922-.456.487-.927.958-1.414 1.414-6.35 5.522-14.707 8.161-23.078 7.288z"/>
            </svg>
        </button>
    </div>
    <div class="cart-body">
		<?php // What the cart said about the change just made: the drawer answers a change with it inside.?>
		<?php echo Layout::render('cart.messages', ['messages' => $messages ?? []]); ?>

		<?php if (!empty($items)): ?>
            <ul class="cart-list">
				<?php // Each line as default_line.php draws it, its picture read once for every line. ?>
				<?php $pictures = AlfaCartHelper::pictures(lines: $items); ?>
				<?php foreach ($items as $cartItem): ?>
					<?php require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_line'); ?>
				<?php endforeach; ?>
            </ul>

		<?php elseif ($pending): ?>
            <span class="cart-loading"><?php echo Text::_('MOD_ALFA_CART_LOADING'); ?></span>
		<?php else: ?>
            <span class="cart-empty"><?php echo Text::_('MOD_ALFA_CART_EMPTY_MSG'); ?></span>
		<?php endif; ?>
    </div>

    <!-- Footer -->
	<?php if (!empty($items)): ?>
        <div class="cart-footer">

            <?php // The totals: the cart page's rows and amounts, from the same reading (default_totals.php). ?>
            <?php require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_totals'); ?>

            <!-- Checkout Button -->
            <a href="<?php echo Route::_('index.php?option=com_alfa&view=cart'); ?>"
               class="cart-checkout">
				<?php echo Text::_('MOD_ALFA_CART_COMPLETE_ORDER_BUTTON'); ?>
            </a>

        </div>
	<?php endif; ?>
</div>
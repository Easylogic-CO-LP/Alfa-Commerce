<?php

/**
 * @package        Alfa Commerce
 * @author         Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license        GNU General Public License version 3 or later; see LICENSE
 */

use Alfa\Component\Alfa\Administrator\Event\ItemFields\CartSurface;
use Alfa\Component\Alfa\Site\Helper\CartShows;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Helper\PriceDisplay;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

defined('_JEXEC') or die;

if (isset($displayData)) {
    extract($displayData);
}

// The reading of the visitor's cart is what this layout renders from. A visitor
// who has no cart yet is handed none: the empty drawer, read from nothing.
$snapshot = ($snapshot ?? null);

$priceSettings = ($priceSettings ?? null);

// The amounts the cart shows, as the Options' switches set them for the cart page (CartShows): a line's price, the
// shipping row and the total row.
$shows = CartShows::options();

$items = $snapshot === null ? [] : $snapshot->lines;
$itemsCount = count($items);

?>

<div class="mod-alfa-cart-data-inner" data-cart-items="<?php echo $itemsCount; ?>">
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
				<?php foreach ($items as $cartItem): ?>
					<?php
                    // AN UNAVAILABLE LINE IS REMOVE-ONLY HERE TOO.
                    // Its product left the catalogue or its unit is out of stock. The
                    // drawer reads the same lines the cart page does, so the line is
                    // shown, named and explained, its quantity is a number rather than
                    // a control, and the only thing still offered on it is taking it
                    // out. Its money is not in the cart total, so its total is a dash:
                    // a withdrawn line has no price, and a line out of stock keeps its
                    // price, shows the unit and is labelled out of stock, as on the
                    // cart page.
                    $unavailable = !empty($cartItem->unavailable);
				    // A line refused only for its quantity names the smallest one that
				    // is charged, and keeps its stepper so the shopper can set it.
				    $requantify = $unavailable && isset($cartItem->chargeable_from);
				    $outOfStock = $unavailable && \is_object($cartItem->data->price ?? null);
				    ?>
                    <li class="cart-item-outer<?php echo $unavailable ? ' cart-item-unavailable' : ''; ?>" data-item-id="<?= (int) $cartItem->id_item; ?>" data-line-id="<?= (int) $cartItem->id; ?>">
                        <div class="cart-item-details">
                            <div class="cart-item-name">
								<?php echo htmlspecialchars($cartItem->data->name); ?>
                            </div>
							<?php if ($unavailable): ?>
                                <p class="cart-item-unavailable-reason"><?php echo htmlspecialchars((string) ($cartItem->unavailable_reason ?? '')); ?></p>
							<?php endif; ?>
							<?php $cartFieldSurfaces = $cartItem->surfaces[CartSurface::Main->value] ?? []; ?>
							<?php if ($cartFieldSurfaces): ?>
                                <ul class="cart-item-fields">
									<?php foreach ($cartFieldSurfaces as $surface): ?>
                                        <li><?php echo Layout::render($surface['layout'], $surface['layoutData'], $surface['layoutPluginType'], $surface['layoutPluginName']); ?></li>
									<?php endforeach; ?>
                                </ul>
							<?php endif; ?>
                            <?php if ($shows->linePrice || $unavailable): ?>
                            <div class="cart-item-price">
								<?php if ($unavailable): ?>
									<?php if ($outOfStock && $shows->linePrice): ?>
										<?php
				                        // One unit figure, the one the cart page prints for the line:
				                        // the unit price with tax, before discounts. The module's price
				                        // settings are not applied, since a total or a breakdown they
				                        // switch on would print line money the cart does not count.
				                        echo LayoutHelper::render(
				                            layoutFile: 'item.price',
				                            displayData: [
				                                'item' => $cartItem->data,
				                                'settings' => ['base_price_with_tax_show' => 1],
				                                'options' => ['show_totals' => false],
				                            ],
				                            options: ['component' => 'com_alfa', 'client' => 'site'],
				                        );
									    ?>
									<?php endif; ?>
									<?php if ($outOfStock): ?>
										<span class="cart-item-out-of-stock"><?php echo Text::_(string: 'MOD_ALFA_CART_OUT_OF_STOCK'); ?></span>
									<?php endif; ?>
								<?php else: ?>
									<?php
                                    echo LayoutHelper::render('item.price', [
									    'item' => $cartItem->data,  // Pass item data
									    'settings' => $priceSettings,
									    'options' => ['show_totals' => true],
                                    ], null, ['component' => 'com_alfa', 'client' => 'site']);
								    ?>
								<?php endif; ?>
                            </div>
                            <?php endif; ?>

                        </div>

                        <div class="item-quantity-controls-wrapper">
							<?php if ($unavailable && !$requantify): ?>
                                <span class="cart-item-quantity-static"><?php echo (int) $cartItem->quantity; ?></span>
							<?php else: ?>
                            <?php // The stepper and the remove button are the shop's own, as on the cart page: the line's
                                  // smallest sale, step and canonical maximum in whole units, as the hydrator states them. ?>
                            <?php echo Layout::render('cart.stepper', [
                                'line' => true,
                                'name' => (string) $cartItem->data->name,
                                'value' => (int) $cartItem->quantity,
                                'min' => (int) ($cartItem->sale_minimum ?? 1),
                                'max' => $cartItem->quantity_limit ?? '',
                                'step' => (int) ($cartItem->sale_increment ?? 1),
                            ]); ?>
							<?php endif; ?>

                            <?php echo Layout::render('cart.line_remove', ['name' => (string) $cartItem->data->name]); ?>
                        </div>
                    </li>
				<?php endforeach; ?>
            </ul>

		<?php else: ?>
            <span class="cart-empty"><?php echo Text::_('MOD_ALFA_CART_EMPTY_MSG'); ?></span>
		<?php endif; ?>
    </div>

    <!-- Footer -->
	<?php if (!empty($items)): ?>
        <div class="cart-footer">

            <!-- Totals Summary -->
            <div class="cart-totals">

                <!-- Shipping Row -->
				<?php if ($shows->shipping): ?>
                <div class="totals-row shipping-row">
                    <div class="totals-label">
                        <strong><?php echo Text::_('MOD_ALFA_CART_SHIPPING'); ?>:</strong>
                    </div>
                    <div class="totals-value">
						<?php // Before a shipping method is chosen, the words, never a zero that reads as free.?>
						<?php if ($snapshot->shippingAwaitsChoice()) : ?>
                        <span class="cart-shipping-later"><?php echo Text::_('MOD_ALFA_CART_SHIPPING_LATER'); ?></span>
						<?php else : ?>
						<?php echo $snapshot->totals->shipment->format(); ?>
						<?php endif; ?>
                    </div>
                </div>
				<?php endif; ?>

                <!-- Grand Total Row: a total of zero the Options hide is not drawn -->
				<?php $grandShown = $shows->total ? PriceDisplay::price(price: $snapshot->totals->grand) : ''; ?>
				<?php if ($grandShown !== ''): ?>
                <div class="totals-row grand-total-row">
                    <div class="totals-label">
                        <strong><?php echo Text::_('MOD_ALFA_CART_TOTAL_PRICE_TEXT'); ?>:</strong>
                    </div>
                    <div class="totals-value">
                        <strong><?php echo $grandShown; ?></strong>
                    </div>
                </div>
				<?php endif; ?>

            </div>

            <!-- Checkout Button -->
            <a href="<?php echo Route::_('index.php?option=com_alfa&view=cart'); ?>"
               class="cart-checkout">
				<?php echo Text::_('MOD_ALFA_CART_COMPLETE_ORDER_BUTTON'); ?>
            </a>

        </div>
	<?php endif; ?>
</div>
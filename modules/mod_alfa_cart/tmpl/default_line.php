<?php

/**
 * @package        Alfa Commerce
 * @author         Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license        GNU General Public License version 3 or later; see LICENSE
 */

/**
 * One line of the drawer: its picture at the start, then its name linked to the product's page, the choices made on
 * it (the shop's own look for them, cart.field), and a row of its quantity with minus and plus and its remove button
 * (the shop's own controls, cart.stepper and cart.line_remove) beside its prices (default_price.php).
 *
 * AN UNAVAILABLE LINE IS REMOVE-ONLY HERE TOO. Its product left the catalogue or its unit is out of stock. The drawer
 * reads the same lines the cart page does, so the line is shown, named and explained, its quantity is a number rather
 * than a control, and the only thing still offered on it is taking it out. A line refused only for its quantity names
 * the smallest one that is charged, and keeps its stepper so the shopper can set it.
 *
 * Display data (from default_items.php): $cartItem, the line; $pictures, each line's picture by line id
 * (AlfaCartHelper::pictures()); $priceSettings and $shows, as default_price.php reads them.
 */

use Alfa\Component\Alfa\Administrator\Event\ItemFields\CartSurface;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Joomla\CMS\Helper\ModuleHelper;

defined('_JEXEC') or die;

$unavailable = !empty($cartItem->unavailable);
$requantify = $unavailable && isset($cartItem->chargeable_from);
$outOfStock = $unavailable && \is_object($cartItem->data->price ?? null);
$name = (string) ($cartItem->data->name ?? '');
$link = (string) ($cartItem->data->link ?? '');
$picture = (string) ($pictures[(int) $cartItem->id] ?? '');
$surfaces = $cartItem->surfaces[CartSurface::Main->value] ?? [];
?>
<li class="cart-item-outer<?php echo $unavailable ? ' cart-item-unavailable' : ''; ?>" data-item-id="<?php echo (int) $cartItem->id_item; ?>" data-line-id="<?php echo (int) $cartItem->id; ?>">
    <?php // The picture says nothing the name beside it does not: it is not read out, and it is no second link. ?>
    <?php if ($picture !== ''): ?>
    <img class="cart-item-thumb" src="<?php echo htmlspecialchars($picture, ENT_QUOTES, 'UTF-8'); ?>" alt="" width="64" height="64" loading="lazy" decoding="async">
    <?php else: ?>
    <span class="cart-item-thumb" aria-hidden="true"></span>
    <?php endif; ?>
    <div class="cart-item-main">
        <div class="cart-item-details">
            <?php if ($link !== ''): ?>
            <a class="cart-item-name" href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></a>
            <?php else: ?>
            <span class="cart-item-name"><?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <?php if ($unavailable): ?>
            <p class="cart-item-unavailable-reason"><?php echo htmlspecialchars((string) ($cartItem->unavailable_reason ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if ($surfaces): ?>
            <ul class="cart-item-fields">
                <?php foreach ($surfaces as $surface): ?>
                <li><?php echo Layout::render($surface['layout'], $surface['layoutData'], $surface['layoutPluginType'], $surface['layoutPluginName']); ?></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
        <div class="cart-item-foot">
            <div class="item-quantity-controls-wrapper">
                <?php if ($unavailable && !$requantify): ?>
                <span class="cart-item-quantity-static"><?php echo (int) $cartItem->quantity; ?></span>
                <?php else: ?>
                <?php // The stepper and the remove button are the shop's own, as on the cart page: the line's
                      // smallest sale, step and canonical maximum in whole units, as the hydrator states them. ?>
                <?php echo Layout::render('cart.stepper', [
                    'line' => true,
                    'name' => $name,
                    'value' => (int) $cartItem->quantity,
                    'min' => (int) ($cartItem->sale_minimum ?? 1),
                    'max' => $cartItem->quantity_limit ?? '',
                    'step' => (int) ($cartItem->sale_increment ?? 1),
                ]); ?>
                <?php endif; ?>
                <?php echo Layout::render('cart.line_remove', ['name' => $name]); ?>
            </div>
            <?php if ($shows->linePrice || $unavailable): ?>
            <div class="cart-item-price">
                <?php require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_price'); ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</li>

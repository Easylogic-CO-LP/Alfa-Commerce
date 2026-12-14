<?php

/**
 * @package        Alfa Commerce
 * @author         Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license        GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The drawer's totals: the cart page's rows and amounts, in its words. The rows are the cart's own summary
 * (CartSummary::rows(): the subtotal, the discount, the tax, the shipping, the method contributions, the rules and the
 * total, as the Options' Cart switches show them), from the drawer's reading, which is the cart page's settled one
 * (AlfaCartHelper::reading()), so no figure can differ from the cart page's. A coded rule's remove button stays on the
 * cart page. Under them, where the cart page says it, the place the goods are priced at.
 *
 * Display data (from default_items.php): $snapshot, the drawer's reading, with lines.
 */

use Alfa\Component\Alfa\Site\Helper\CartPricedAt;
use Alfa\Component\Alfa\Site\Helper\PriceDisplay;
use Alfa\Component\Alfa\Site\Service\Cart\CartSummary;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$rows = CartSummary::rows(
    totals: $snapshot->totals,
    rules: $snapshot->rules,
    currency: $snapshot->currency,
    shippingAwaitsChoice: $snapshot->shippingAwaitsChoice(),
);
$pricedAt = CartPricedAt::place($snapshot->placeId);
?>
<?php if ($rows !== []): ?>
<section class="cart-totals" aria-label="<?php echo $escape(Text::_('COM_ALFA_CART_SUMMARY_LABEL')); ?>">
    <dl class="totals-rows">
        <?php foreach ($rows as $row): ?>
        <div class="totals-row totals-<?php echo $escape($row->type); ?>">
            <dt class="totals-label"><?php echo $escape($row->label); ?></dt>
            <dd class="totals-value">
                <?php if ($row->was !== null): ?>
                <del class="totals-was"><?php echo $row->was->format(); ?></del>
                <?php endif; ?>
                <?php if ($row->free): ?>
                <strong class="totals-free"><?php echo Text::_('COM_ALFA_FREE_SHIPPING'); ?></strong>
                <?php elseif ($row->later): ?>
                <span class="cart-shipping-later"><?php echo Text::_('COM_ALFA_CART_SUMMARY_SHIPPING_LATER'); ?></span>
                <?php else: ?>
                <span class="totals-amount"><?php echo $row->reduction ? "\u{2212}" : ''; ?><?php echo PriceDisplay::isPrice(row: $row) ? PriceDisplay::price(price: $row->amount) : $row->amount->format(); ?></span>
                <?php endif; ?>
            </dd>
        </div>
        <?php endforeach; ?>
    </dl>
</section>
<?php endif; ?>
<?php if ($pricedAt !== null): ?>
<p class="cart-priced-at"><?php echo Text::sprintf('COM_ALFA_CART_PRICED_AT', $escape($pricedAt)); ?></p>
<?php endif; ?>

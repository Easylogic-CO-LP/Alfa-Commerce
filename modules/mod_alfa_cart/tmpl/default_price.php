<?php

/**
 * @package        Alfa Commerce
 * @author         Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license        GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A line's prices in the drawer: the figures the instance's settings show (AlfaCartHelper::buildPriceSettings(): the
 * visitor's user group, with the instance's own Show or Hide over it), per unit as the product page shows them, from
 * the line's own priced result (the cart's reading: nothing is computed here), printed by the shop's own formatting
 * (PriceUnits::page(), PriceDisplay) and its saving rule (PriceSettings::netSaving(): the saving on the basis of the
 * figures beside it). The block adapts to what is shown:
 *
 *   - one figure: the amount alone (its label shown only where its setting shows it, and read out always);
 *   - the price before the discount and after it, on one basis (with tax: Base + tax and Final; without: Base and
 *     Subtotal): the old one struck through beside the new, read out as the price before the discount;
 *   - more: a row each, the label at the start and the amount at the end;
 *   - a discount the line does not have, or a figure that says nothing, draws no row;
 *   - a line of more than one piece: its total apart, labelled, under the unit figures, while the final price shows.
 *
 * A line that cannot be bought shows the one figure the cart page prints for it (the unit with tax before discounts)
 * when it is out of stock, and its words; a withdrawn line shows none. A line with no price, or a total of zero the
 * Options print as text or hide, shows what the Options say.
 *
 * Display data (from default_line.php): $cartItem, the line; $priceSettings, the instance's settings; $unavailable and
 * $outOfStock, the line's state; $shows, the Options' Cart switches.
 */

use Alfa\Component\Alfa\Site\Helper\PriceDisplay;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Helper\PriceUnits;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$price = $cartItem->data->price ?? null;
$wordsOnly = static function (string $words) use ($escape): void {
    if ($words !== '') {
        echo '<div class="cart-line-price"><span class="cart-line-words">' . $escape($words) . '</span></div>';
    }
};

if ($unavailable) {
    if ($outOfStock && $shows->linePrice && $price instanceof PriceResult) {
        $unit = PriceUnits::page(price: $price, figures: ['base_with_tax'])['base_with_tax'];
        echo '<div class="cart-line-price"><dl class="cart-line-figures"><div class="cart-line-row cart-line-base_with_tax">'
            . '<dt class="cart-line-sr">' . Text::_('COM_ALFA_PRICE_WITH_TAX') . '</dt><dd><span class="cart-line-amount">' . PriceDisplay::figure(formatted: $unit, zero: $price->getBaseTotalWithTax()->isZero()) . '</span>'
            . '</dd></div></dl></div>';
    }

    if ($outOfStock) {
        echo '<span class="cart-item-out-of-stock">' . Text::_('MOD_ALFA_CART_OUT_OF_STOCK') . '</span>';
    }

    return;
}

if (!$price instanceof PriceResult) {
    $wordsOnly(PriceDisplay::unpriced());

    return;
}

if ($price->getTotal()->isZero() && PriceDisplay::zero() !== null) {
    $wordsOnly((string) PriceDisplay::zero());

    return;
}

$settings = $priceSettings;
$discountShown = !empty($settings['discount_amount_show']) && $price->hasDiscount();
$showBase = !empty($settings['base_price_show']);
$showSubtotal = !empty($settings['base_price_with_discounts_show']);
$showWithTax = !empty($settings['base_price_with_tax_show']);
// The saving on the basis of the figures beside it, as the product page's block shows it.
$netSaving = $discountShown && PriceSettings::netSaving(settings: $settings);
$grossSaving = $discountShown && ($showWithTax || (!$showBase && !$showSubtotal));
$bothSavings = $netSaving && $grossSaving;
$shown = array_keys(array_filter([
    'base' => $showBase,
    'discount' => $netSaving,
    'subtotal' => $showSubtotal,
    'tax' => !empty($settings['tax_amount_show']),
    'base_with_tax' => $showWithTax,
    'discount_with_tax' => $grossSaving,
    'final' => !empty($settings['final_price_show']),
]));
$units = $shown === [] ? [] : PriceUnits::page(price: $price, figures: $shown);
$percent = $price->getSavingsPercent();
$labelOf = [
    'base' => [!empty($settings['base_price_show_label']), 'COM_ALFA_PRICE_BASE'],
    'discount' => [!empty($settings['discount_amount_show_label']), $bothSavings ? 'COM_ALFA_PRICE_DISCOUNT_EXCL_TAX' : 'COM_ALFA_PRICE_DISCOUNT'],
    'subtotal' => [!empty($settings['base_price_with_discounts_show_label']), 'COM_ALFA_PRICE_SUBTOTAL'],
    'tax' => [!empty($settings['tax_amount_show_label']), 'COM_ALFA_PRICE_TAX'],
    'base_with_tax' => [!empty($settings['base_price_with_tax_show_label']), 'COM_ALFA_PRICE_WITH_TAX'],
    'discount_with_tax' => [!empty($settings['discount_amount_show_label']), $bothSavings ? 'COM_ALFA_PRICE_DISCOUNT_INCL_TAX' : 'COM_ALFA_PRICE_DISCOUNT'],
    'final' => [!empty($settings['final_price_show_label']), 'COM_ALFA_PRICE_FINAL'],
];

// The rows: a figure, its label where its setting shows one, and a struck figure where the old price stands beside the
// new one.
$rows = [];

foreach ($shown as $figure) {
    $text = (string) ($units[$figure] ?? '');

    if ($text === '') {
        continue;
    }

    if ($figure === 'discount' || $figure === 'discount_with_tax') {
        $text = '-' . $text . ($percent > 0 ? ' <span class="discount-percent">(-' . $percent . '%)</span>' : '');
    }

    $rows[$figure] = ['label' => Text::_($labelOf[$figure][1]), 'shown' => $labelOf[$figure][0], 'text' => $text, 'was' => ''];
}

// The price before the discount and after it, on one basis and nothing else: the new one with the old struck beside it,
// or, with no discount, the one figure they both are.
foreach ([['base_with_tax', 'final'], ['base', 'subtotal']] as [$before, $after]) {
    if (array_keys($rows) === [$before, $after]) {
        $rows = $price->hasDiscount()
            ? [$after => ['was' => $rows[$before]['text']] + $rows[$after]]
            : ($rows[$before]['text'] === $rows[$after]['text'] ? [$after => $rows[$after]] : $rows);
    }
}

// A line of more than one piece: its total, apart and labelled, while its final price is shown.
$lineTotal = isset($rows['final']) && $price->getQuantity() > 1 ? PriceDisplay::price(price: $price->getTotal()) : '';

if ($rows === [] && $lineTotal === '' && empty($settings['price_breakdown_show'])) {
    return;
}
?>
<div class="cart-line-price" data-figures="<?php echo \count($rows); ?>">
    <?php if ($rows !== [] || $lineTotal !== ''): ?>
    <dl class="cart-line-figures">
        <?php foreach ($rows as $figure => $row): ?>
        <div class="cart-line-row cart-line-<?php echo $figure; ?>">
            <?php // A label its setting hides is still read out, so the amount is never a bare number.?>
            <dt<?php echo $row['shown'] ? '' : ' class="cart-line-sr"'; ?>><?php echo $escape($row['label']); ?></dt>
            <dd>
                <?php if ($row['was'] !== ''): ?>
                <del class="cart-line-was"><span class="cart-line-sr"><?php echo Text::_('MOD_ALFA_CART_PRICE_BEFORE'); ?></span> <?php echo $row['was']; ?></del>
                <?php endif; ?>
                <span class="cart-line-amount"><?php echo $row['text']; ?></span>
            </dd>
        </div>
        <?php endforeach; ?>
        <?php if ($lineTotal !== ''): ?>
        <div class="cart-line-row cart-line-total">
            <dt><?php echo Text::sprintf('MOD_ALFA_CART_LINE_TOTAL', $price->getQuantity()); ?></dt>
            <dd><span class="cart-line-amount"><?php echo $lineTotal; ?></span></dd>
        </div>
        <?php endif; ?>
    </dl>
    <?php endif; ?>
    <?php if (!empty($settings['price_breakdown_show'])): ?>
    <details class="cart-line-breakdown">
        <summary><?php echo Text::_('COM_ALFA_PRICE_BREAKDOWN'); ?></summary>
        <ol>
            <?php foreach ($price->getBreakdown()->toArray()['steps'] ?? [] as $step): ?>
            <?php
            $operation = (string) ($step['operation'] ?? 'set');
                $amount = (string) ($step['amount']['formatted'] ?? '');
                $sign = $amount === '' ? '' : ($operation === 'subtract' ? "\u{2212}" : ($operation === 'add' ? '+' : ''));
                ?>
            <li><span><?php echo $escape((string) ($step['description'] ?? '')); ?></span> <span><?php echo $sign . $amount; ?></span></li>
            <?php endforeach; ?>
        </ol>
    </details>
    <?php endif; ?>
</div>

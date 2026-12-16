<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemListPrices;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemPriceFigure;
use Joomla\CMS\Language\Text;

/**
 * A product's price as the items list shows it (ItemListPrices): one figure; on sale, the price before the sale struck
 * through, then the price paid ("50,00 39,00", the first struck); "12,40 to 28,00" for variants priced differently,
 * with a small sale mark when some of them are on sale; "no price"; or, past the list's display bound, how many
 * different prices its variants have ("34 different prices"). The word sale is said in words to screen readers (visually
 * hidden) and in the title, never shown. A product whose minimum is more than one piece says so under its figure. A
 * product past the page's work bound (ItemListPrices::PAGE_PRODUCTS) is not worked out: its cell is a plain "Price" link
 * into its window. With the window's address it is a link that opens the product's price
 * window in the shared action frame (actions.js, data-action-frame-link); without it, plain text.
 *
 * The price window sends this same markup back to the list after a save, and the list puts it in place of the cell
 * (data-inline-cell="price", as the list's other refreshed cells). An administrator template overrides it in
 * html/layouts/com_alfa/prices/figure.php.
 *
 * @var array $displayData
 *   - int                  $id     The product.
 *   - ItemPriceFigure|null $figure Its figure; null reads as no price.
 *   - string               $name   Its name, for the window's title.
 *   - string               $url    The price window's address; '' when the operator may not change its prices.
 *   - bool                 $cell   Whether it is the list's cell of the product (the default); false for a figure shown
 *                                  anywhere else, a variant's in the price window.
 */
$id = (int) $displayData['id'];
$cell = (bool) ($displayData['cell'] ?? true);
$figure = $displayData['figure'] ?? null;
$figure = $figure instanceof ItemPriceFigure ? $figure : ItemPriceFigure::none();
$url = (string) ($displayData['url'] ?? '');
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$amount = static fn ($money): string => $money->format(false);

// A sale in words: what screen readers read in place of the struck figures, and the first line of the title.
$sale = match (true) {
    $figure->kind === ItemPriceFigure::PRICE && $figure->from !== null => $amount($figure->low) . ' ' . Text::sprintf('COM_ALFA_ITEMS_PRICE_SALE_FROM', $amount($figure->from)),
    $figure->kind === ItemPriceFigure::RANGE && $figure->sale => Text::sprintf('COM_ALFA_ITEMS_PRICE_RANGE', $amount($figure->low), $amount($figure->high)) . ' ' . Text::_('COM_ALFA_ITEMS_PRICE_RANGE_SALE'),
    default => '',
};
$hint = match ($figure->kind) {
    ItemPriceFigure::BEYOND => Text::sprintf('COM_ALFA_ITEMS_PRICE_BEYOND_HINT', ItemListPrices::VARIANT_PRICES),
    default => '',
};

if ($url !== '') {
    $hint = trim($hint . ' ' . Text::_('COM_ALFA_ITEMS_PRICE_CHANGE'));
}

$hint = implode("\n", array_filter([$sale, $hint], static fn (string $line): bool => $line !== ''));
?>
<span class="item-price"<?php echo $cell ? ' data-inline-cell="price" data-id="' . $id . '"' : ''; ?>>
    <?php if ($url !== '') : ?>
        <a href="<?php echo $esc($url); ?>" class="text-nowrap<?php echo \in_array($figure->kind, [ItemPriceFigure::NONE, ItemPriceFigure::BEYOND], true) ? ' fst-italic' : ''; ?>"
           data-action-frame-link data-frame-title="<?php echo $esc(Text::sprintf('COM_ALFA_PRICE_WINDOW_TITLE', (string) ($displayData['name'] ?? ''))); ?>"
           title="<?php echo $esc($hint); ?>">
    <?php else : ?>
        <span class="text-nowrap<?php echo \in_array($figure->kind, [ItemPriceFigure::NONE, ItemPriceFigure::BEYOND, ItemPriceFigure::DEFERRED], true) ? ' fst-italic text-muted' : ''; ?>"<?php echo $hint !== '' ? ' title="' . $esc($hint) . '"' : ''; ?>>
    <?php endif; ?>
    <?php if ($figure->kind === ItemPriceFigure::PRICE && $figure->from !== null) : ?>
        <del class="price-was" aria-hidden="true"><?php echo $esc($amount($figure->from)); ?></del>
        <span class="price-now" aria-hidden="true"><?php echo $esc($amount($figure->low)); ?></span>
        <span class="visually-hidden"><?php echo $esc($sale); ?></span>
    <?php elseif ($figure->kind === ItemPriceFigure::PRICE) : ?>
        <?php echo $esc($amount($figure->low)); ?>
    <?php elseif ($figure->kind === ItemPriceFigure::RANGE && $figure->sale) : ?>
        <span aria-hidden="true"><?php echo $esc(Text::sprintf('COM_ALFA_ITEMS_PRICE_RANGE', $amount($figure->low), $amount($figure->high))); ?></span>
        <span class="price-sale-mark" aria-hidden="true">%</span>
        <span class="visually-hidden"><?php echo $esc($sale); ?></span>
    <?php elseif ($figure->kind === ItemPriceFigure::RANGE) : ?>
        <?php echo $esc(Text::sprintf('COM_ALFA_ITEMS_PRICE_RANGE', $amount($figure->low), $amount($figure->high))); ?>
    <?php elseif ($figure->kind === ItemPriceFigure::BEYOND) : ?>
        <?php echo $esc(Text::sprintf('COM_ALFA_ITEMS_PRICE_BEYOND', $figure->prices)); ?>
    <?php elseif ($figure->kind === ItemPriceFigure::DEFERRED) : ?>
        <?php echo $esc(Text::_($url !== '' ? 'COM_ALFA_ITEMS_PRICE_OPEN' : 'COM_ALFA_ITEMS_PRICE_NOT_SHOWN')); ?>
    <?php else : ?>
        <?php echo $esc(Text::_('COM_ALFA_ITEMS_PRICE_NONE')); ?>
    <?php endif; ?>
    <?php if ($url !== '') : ?>
        </a>
    <?php else : ?>
        </span>
    <?php endif; ?>
    <?php if (\in_array($figure->kind, [ItemPriceFigure::PRICE, ItemPriceFigure::RANGE], true) && $figure->quantity > 1) : ?>
        <?php // A piece's price when the product's minimum is bought, as its card in the shop says it. ?>
        <small class="d-block text-muted"><?php echo $esc(Text::sprintf('COM_ALFA_ITEMS_PRICE_MINIMUM', $figure->quantity)); ?></small>
    <?php endif; ?>
    <?php if ($figure->unpriced > 0) : ?>
        <?php // Some of the variants summed up sell at no price: the figure leaves them out and says so. ?>
        <small class="d-block text-warning"><?php echo $esc(Text::plural('COM_ALFA_ITEMS_PRICE_UNPRICED', $figure->unpriced)); ?></small>
    <?php endif; ?>
</span>

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Router\Route;

/**
 * The price window's variants: up to PriceWindow::GRID_VARIANTS of them, the variants grid's own price cells
 * (combinations/quickprice.php, driven by combinations.js as in the product form) with each variant's SKU and stock to
 * know it by; past that bound, the first PriceWindow::LISTED_VARIANTS with the price a visitor pays for each, read only,
 * and the way into the product, where they are all changed.
 *
 * The cells post under jform[combination_price_cells]: the item save writes the price cells alone, nothing else of a
 * variant.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Item\HtmlView $this
 */
$window = $this->priceWindow;
// The cells and the figures are com_alfa's administrator layouts, read as Joomla reads a component's layouts: the
// administrator template's html/layouts/com_alfa override first.
$layouts = ['component' => 'com_alfa', 'client' => 1];
$unpublished = static fn (object $combination): bool => (int) ($combination->state ?? 0) !== CombinationState::PUBLISHED;
?>
<fieldset id="fieldset-variant-prices" class="options-form">
    <legend><?php echo Text::_('COM_ALFA_PRICE_WINDOW_VARIANTS'); ?></legend>

<?php if ($window->variants === PriceWindow::VARIANTS_GRID) : ?>
    <?php
    $this->getDocument()->getWebAssetManager()
        ->useStyle('com_alfa.combinations')
        ->useScript('com_alfa.combinations');

    // The cells' live Final and "after discounts" figures: the product's any-context coefficients and base, and one
    // set for each discount rules switch these variants hold, once for the whole grid, as the product form's grid has them.
    $priceCoef = AlfapricesField::gridCoefficients(itemId: $window->itemId, combinations: $window->combinations);
    $this->getDocument()->addScriptOptions('com_alfa.combinations.priceCoef', $priceCoef);

    $quickPriceLayout = new FileLayout('combinations.quickprice', null, $layouts);
    ?>
    <p class="text-muted small"><?php echo Text::_('COM_ALFA_PRICE_WINDOW_VARIANTS_HINT'); ?></p>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <th class="w-10"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK'); ?></th>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_ADJUST'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($window->combinations as $combination) : ?>
                <?php $combinationId = (int) $combination->id; ?>
                <tr data-combination-id="<?php echo $combinationId; ?>">
                    <td>
                        <span class="variant-label"><?php echo $this->escape($combination->label); ?></span>
                        <?php if ($unpublished($combination)) : ?>
                            <span class="badge bg-secondary fw-normal"><?php echo Text::_('JUNPUBLISHED'); ?></span>
                        <?php endif; ?>
                        <div class="signature"><?php echo $this->escape($combination->signature); ?></div>
                    </td>
                    <td><?php echo $this->escape((string) $combination->sku); ?></td>
                    <td>
                        <?php if (($window->stock[$combinationId] ?? '') === '') : ?>
                            <span class="text-muted"><?php echo Text::_('COM_ALFA_COMBI_STOCK_NOT_TRACKED'); ?></span>
                        <?php else : ?>
                            <?php echo $this->escape($window->stock[$combinationId]); ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php echo $quickPriceLayout->render([
                            'combination'  => $combination,
                            'itemId'       => $window->itemId,
                            'base'         => 'jform[combination_price_cells][' . $combinationId . ']',
                            'priceCoef'    => $priceCoef,
                            'openEdit'     => false,
                        ]); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else : ?>
    <?php $figureLayout = new FileLayout('prices.figure', null, $layouts); ?>
    <p>
        <?php echo Text::sprintf('COM_ALFA_PRICE_WINDOW_LISTED', $window->variantCount, PriceWindow::GRID_VARIANTS); ?>
        <a href="<?php echo Route::_(\Alfa\Component\Alfa\Administrator\Helper\AlfaHelper::withReturn(
            url: 'index.php?option=com_alfa&task=item.edit&id=' . $window->itemId,
            return: base64_encode('index.php?option=com_alfa&view=items'),
        )); ?>" target="_top"><?php echo Text::_('COM_ALFA_PRICE_WINDOW_OPEN_PRODUCT'); ?></a>
    </p>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <th><?php echo Text::_('COM_ALFA_ITEMS_PRICE'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($window->combinations as $combination) : ?>
                <?php $combinationId = (int) $combination->id; ?>
                <tr data-combination-id="<?php echo $combinationId; ?>">
                    <td>
                        <span class="variant-label"><?php echo $this->escape($combination->label); ?></span>
                        <?php if ($unpublished($combination)) : ?>
                            <span class="badge bg-secondary fw-normal"><?php echo Text::_('JUNPUBLISHED'); ?></span>
                        <?php endif; ?>
                        <div class="signature"><?php echo $this->escape($combination->signature); ?></div>
                    </td>
                    <td><?php echo $this->escape((string) $combination->sku); ?></td>
                    <td>
                        <?php echo $figureLayout->render([
                            'id'     => $window->itemId,
                            'figure' => $window->figures[$combinationId] ?? null,
                            'url'    => '',
                            'cell'   => false,
                        ]); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($window->variantCount > \count($window->combinations)) : ?>
        <p class="text-muted small mt-2">
            <?php echo Text::sprintf('COM_ALFA_PRICE_WINDOW_MORE', $window->variantCount - \count($window->combinations)); ?>
        </p>
    <?php endif; ?>
<?php endif; ?>
</fieldset>

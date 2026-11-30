<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Router\Route;

/**
 * The stock window's variants, each with its SKU to know it by, while their cells (a variant's at each location) fit
 * StockWindow::CELLS: on a shop with one enabled location the variants grid's own stock cells
 * (combinations/quickstock.php, as in the product form), posted under jform[combination_stock_cells]; on a shop with
 * several, the variant's figure at each location as its Edit window edits them (combinations/locationstock.php),
 * posted under jform[combination_location_stock]. Past that bound, the first StockWindow::LISTED_VARIANTS with their
 * stock on hand, read only, and the way into the product, where they are all changed.
 *
 * The item save writes the cells alone, through the stock ledger, nothing else of a variant.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Item\HtmlView $this
 */
$window = $this->stockWindow;
$unpublished = static fn (object $combination): bool => (int) ($combination->state ?? 0) !== CombinationState::PUBLISHED;
$productLink = Route::_(AlfaHelper::withReturn(
    url: 'index.php?option=com_alfa&task=item.edit&id=' . $window->itemId,
    return: base64_encode('index.php?option=com_alfa&view=items'),
));
?>
<fieldset id="fieldset-variant-stock" class="options-form">
    <legend><?php echo Text::_('COM_ALFA_STOCK_WINDOW_VARIANTS'); ?></legend>

<?php if ($window->variants === StockWindow::VARIANTS_GRID && $window->perLocation) : ?>
    <?php
    // The grid's own look for its chips, as the product form loads it.
    $this->getDocument()->getWebAssetManager()->useStyle('com_alfa.combinations');

    $locationStockLayout = new FileLayout('combinations.locationstock', JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    ?>
    <p class="text-muted small"><?php echo Text::_('COM_ALFA_STOCK_WINDOW_LOCATIONS_HINT'); ?></p>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <?php foreach ($window->locations as $location) : ?>
                    <th class="text-end">
                        <?php echo $this->escape($location['title']); ?>
                        <?php if (!$location['enabled']) : ?>
                            <span class="badge bg-secondary fw-normal"><?php echo Text::_('COM_ALFA_LOCATION_BADGE_DISABLED'); ?></span>
                        <?php endif; ?>
                    </th>
                <?php endforeach; ?>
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
                    <?php if ((int) ($combination->manage_stock ?? $window->tracking ?? 0) !== 1) : ?>
                        <?php // No stock is counted for this variant; tracking is switched on in its Edit, in the product. ?>
                        <td colspan="<?php echo \count($window->locations); ?>"><span class="chip"><?php echo Text::_('COM_ALFA_COMBI_STOCK_NOT_TRACKED'); ?></span></td>
                    <?php else : ?>
                        <?php foreach ($window->locations as $location) : ?>
                            <td class="text-end">
                                <?php echo $locationStockLayout->render([
                                    'locationId' => $location['id'],
                                    'enabled'    => $location['enabled'],
                                    'figures'    => $window->stockByCombination[$combinationId][$location['id']] ?? null,
                                    'base'       => 'jform[combination_location_stock][' . $combinationId . ']',
                                    'label'      => $combination->label . ', ' . $location['title'],
                                ]); ?>
                            </td>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php elseif ($window->variants === StockWindow::VARIANTS_GRID) : ?>
    <?php
    // The grid's own look for its cells (chips, the locked summary), as the product form loads it.
    $this->getDocument()->getWebAssetManager()->useStyle('com_alfa.combinations');

    $quickStockLayout = new FileLayout('combinations.quickstock', JPATH_ADMINISTRATOR . '/components/com_alfa/layouts');
    ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <th class="w-25"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK'); ?></th>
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
                        <?php echo $quickStockLayout->render([
                            'combination'        => $combination,
                            'itemTracking'       => $window->tracking,
                            'unitStock'          => $window->stockByCombination[$combinationId] ?? [],
                            'enabledLocationIds' => $window->enabledLocationIds,
                            'locationTitles'     => $window->locationTitles,
                            'base'               => 'jform[combination_stock_cells][' . $combinationId . ']',
                            'openEdit'           => false,
                        ]); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php else : ?>
    <p>
        <?php echo Text::sprintf('COM_ALFA_STOCK_WINDOW_LISTED', $window->variantCount, $window->editableVariants); ?>
        <a href="<?php echo $productLink; ?>" target="_top"><?php echo Text::_('COM_ALFA_STOCK_WINDOW_OPEN_PRODUCT'); ?></a>
    </p>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($window->combinations as $combination) : ?>
                <?php $onHand = $window->onHand($combination); ?>
                <tr data-combination-id="<?php echo (int) $combination->id; ?>">
                    <td>
                        <span class="variant-label"><?php echo $this->escape($combination->label); ?></span>
                        <?php if ($unpublished($combination)) : ?>
                            <span class="badge bg-secondary fw-normal"><?php echo Text::_('JUNPUBLISHED'); ?></span>
                        <?php endif; ?>
                        <div class="signature"><?php echo $this->escape($combination->signature); ?></div>
                    </td>
                    <td><?php echo $this->escape((string) $combination->sku); ?></td>
                    <td>
                        <?php if ($onHand === '') : ?>
                            <span class="text-muted"><?php echo Text::_('COM_ALFA_COMBI_STOCK_NOT_TRACKED'); ?></span>
                        <?php else : ?>
                            <?php echo $this->escape($onHand); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($window->variantCount > \count($window->combinations)) : ?>
        <p class="text-muted small mt-2">
            <?php echo Text::sprintf('COM_ALFA_STOCK_WINDOW_MORE', $window->variantCount - \count($window->combinations)); ?>
        </p>
    <?php endif; ?>
<?php endif; ?>
</fieldset>

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\FileLayout;

/**
 * The stock window's variants, each named as the variants grid names it (combinations/variant.php), while their cells
 * (a variant's at each location) fit StockWindow::CELLS: each variant's SKU box (combinations/sku.php), posted under
 * jform[combination_sku_cells] with the SKU it drew, and on a shop with one enabled location the variants grid's own
 * stock cells (combinations/quickstock.php, as in the product form), posted under jform[combination_stock_cells]; on a
 * shop with several, the variant's figure at each location as its Edit window edits them (combinations/locationstock.php),
 * posted under jform[combination_location_stock]. Past that bound, the first StockWindow::LISTED_VARIANTS with their SKU
 * and their stock on hand, read only, and the way into the product's Variants tab, where they are all changed.
 *
 * The item save writes the cells alone, the stock through the stock ledger, and a changed SKU, nothing else of a
 * variant.
 *
 * @var \Alfa\Component\Alfa\Administrator\View\Item\HtmlView $this
 */
$window = $this->stockWindow;
// The variants' names and SKU boxes are the variants grid's own layouts, an administrator template's override first.
$variantLayout = new FileLayout('combinations.variant', null, ['component' => 'com_alfa', 'client' => 1]);
$skuLayout = new FileLayout('combinations.sku', null, ['component' => 'com_alfa', 'client' => 1]);
$skuCell = static fn (object $combination): string => $skuLayout->render([
    'combination' => $combination,
    'base'        => 'jform[combination_sku_cells][' . (int) $combination->id . ']',
    'placeholder' => $window->sku,
    'baseline'    => true,
]);
?>
<fieldset id="fieldset-variant-stock" class="options-form">
    <legend><?php echo Text::_('COM_ALFA_STOCK_WINDOW_VARIANTS'); ?></legend>

<?php if ($window->variants === StockWindow::VARIANTS_GRID && $window->perLocation) : ?>
    <?php
    // The grid's own look for its chips, as the product form loads it.
    $this->getDocument()->getWebAssetManager()->useStyle('com_alfa.combinations');

    $locationStockLayout = new FileLayout('combinations.locationstock', null, ['component' => 'com_alfa', 'client' => 1]);
    ?>
    <p class="text-muted small"><?php echo Text::_('COM_ALFA_STOCK_WINDOW_LOCATIONS_HINT'); ?></p>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <?php foreach ($window->locations as $location) : ?>
                    <th class="has-context text-wrap text-end">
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
                    <td><?php echo $variantLayout->render(['combination' => $combination]); ?></td>
                    <td><?php echo $skuCell($combination); ?></td>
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

    $quickStockLayout = new FileLayout('combinations.quickstock', null, ['component' => 'com_alfa', 'client' => 1]);

    // A variant still holding stock at another location than the shop's one has no box, only its card: the heading
    // says once where such stock is changed.
    $heldElsewhere = array_filter(
        $window->combinations,
        static fn (object $combination): bool => (int) ($combination->manage_stock ?? $window->tracking ?? 0) === 1
            && \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::gridStockLocation(
                unitRows: $window->stockByCombination[(int) $combination->id] ?? [],
                enabledLocationIds: $window->enabledLocationIds,
            ) === null,
    );
    ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 combinations">
            <thead>
            <tr>
                <th><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_VARIANT'); ?></th>
                <th class="w-15"><?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU'); ?></th>
                <th class="w-25">
                    <?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK'); ?>
                    <?php if ($heldElsewhere) : ?>
                        <span class="icon-lock quick-info" aria-hidden="true" title="<?php echo $this->escape(Text::_('COM_ALFA_STOCK_WINDOW_CELL_LOCKED_DESC')); ?>"></span>
                        <span class="visually-hidden"><?php echo Text::_('COM_ALFA_STOCK_WINDOW_CELL_LOCKED_DESC'); ?></span>
                    <?php endif; ?>
                </th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($window->combinations as $combination) : ?>
                <?php $combinationId = (int) $combination->id; ?>
                <tr data-combination-id="<?php echo $combinationId; ?>">
                    <td><?php echo $variantLayout->render(['combination' => $combination]); ?></td>
                    <td><?php echo $skuCell($combination); ?></td>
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
        <a href="<?php echo $this->escape($window->productLink()); ?>" target="_top"><?php echo Text::_('COM_ALFA_STOCK_WINDOW_OPEN_PRODUCT'); ?></a>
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
                    <td><?php echo $variantLayout->render(['combination' => $combination]); ?></td>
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

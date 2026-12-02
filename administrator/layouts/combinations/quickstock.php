<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Joomla\CMS\Language\Text;

/**
 * The stock cell of one variant in the variants grid. Every figure comes from the stock records. A variant that tracks
 * stock gets an input only when one figure can express its stock (one enabled location, stock held nowhere else): the
 * input posts back with the figure it was drawn with, so an untouched figure moves nothing on save, and a changed one
 * is converged to through the stock ledger (ItemFieldsAdminHelper::applyCombinationStockEdit()). Otherwise the cell is a
 * read-only summary (on hand, available, reserved, each location's figure in its title): stock kept at several
 * locations is changed in the variant's Edit window, per location. In the product form's grid the summary opens that
 * window on its Stock tab, and each location's figure under it opens it at that location's box (data-open-tab,
 * data-open-location, read by combinations.js). The product form's grid and the items list's stock window draw the cell
 * here.
 *
 * Posted under $base: [stock] and [stock_baseline].
 *
 * @var array $displayData
 *   - object     $combination        The variant: its id and its own tracking setting (manage_stock).
 *   - mixed      $itemTracking       The product's tracking setting, the variant's when it has none of its own.
 *   - array      $unitStock          The variant's stock by location (ItemFieldsAdminHelper::combinationStockByLocation()).
 *   - int[]      $enabledLocationIds The enabled locations.
 *   - array      $locationTitles     Location titles by id.
 *   - string     $base               The row's POST base, e.g. 'jform[combinations][12]'.
 *   - bool       $openEdit           Whether a read-only cell opens the variant's Edit window (the product form's grid);
 *                                    false draws it as a plain note.
 */
$combination = $displayData['combination'];
$itemTracking = $displayData['itemTracking'] ?? null;
$unitStock = (array) ($displayData['unitStock'] ?? []);
$enabledLocationIds = array_map('intval', (array) ($displayData['enabledLocationIds'] ?? []));
$locationTitles = (array) ($displayData['locationTitles'] ?? []);
$base = (string) $displayData['base'];
$openEdit = (bool) ($displayData['openEdit'] ?? true);
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
// The variant's Edit window opens on its Stock tab, where tracking and the figures by location are changed.
$opens = $openEdit ? ' data-open-edit data-open-tab="combo-logistics" role="button" tabindex="0"' : '';

// The variant's own tracking setting when it has one, else the product's; no setting at all means not tracked.
$tracksStock = (int) ($combination->manage_stock ?? $itemTracking ?? 0) === 1;
$gridLocationId = $tracksStock
    ? ItemFieldsAdminHelper::gridStockLocation(unitRows: $unitStock, enabledLocationIds: $enabledLocationIds)
    : null;
?>
<?php if (!$tracksStock) : ?>
    <?php // No stock is counted for this variant; tracking is switched on in its Edit, together with the quantity on hand. ?>
    <span class="chip"<?php echo $opens; ?>><?php echo Text::_('COM_ALFA_COMBI_STOCK_NOT_TRACKED'); ?></span>
<?php elseif ($gridLocationId !== null) : ?>
    <?php $gridFigure = InventoryAvailabilityService::formatQuantity(value: (float) ($unitStock[$gridLocationId]['physical'] ?? 0.0)); ?>
    <input type="number" step="any" class="form-control form-control-sm" name="<?php echo $esc($base); ?>[stock]"
           value="<?php echo $esc($gridFigure); ?>">
    <input type="hidden" name="<?php echo $esc($base); ?>[stock_baseline]"
           value="<?php echo $esc($gridFigure); ?>">
<?php else : ?>
    <?php
    // Stock at several locations: the quantities live in the variant's Edit window; the cell shows the totals
    // (physical / available / reserved) and the split by location rides the title.
    $chipPhysical = 0.0;
    $chipAvailable = 0.0;
    $chipReserved = 0.0;
    $parts = [];
    $places = [];

    foreach ($unitStock as $locId => $figures) {
        $chipPhysical += $figures['physical'];
        $chipReserved += $figures['reserved'];

        if (\in_array((int) $locId, $enabledLocationIds, true)) {
            $chipAvailable += $figures['physical'] - $figures['reserved'];
        }
    }

    foreach (array_unique(array_merge($enabledLocationIds, array_keys($unitStock))) as $locId) {
        $place = [
            'id'     => (int) $locId,
            'title'  => (string) ($locationTitles[$locId] ?? ('#' . $locId)),
            'figure' => InventoryAvailabilityService::formatQuantity(value: (float) ($unitStock[$locId]['physical'] ?? 0.0)),
        ];
        $places[] = $place;
        $parts[] = $place['title'] . ': ' . $place['figure'];
    }

    $where = Text::_($openEdit ? 'COM_ALFA_ITEM_COMBINATIONS_STOCK_LOCKED_DESC' : 'COM_ALFA_STOCK_WINDOW_CELL_LOCKED_DESC');
    ?>
    <?php // Per-location quantities: the cell must not clobber them; in the grid it opens this row's Edit. ?>
    <span class="quick-adjust is-locked"<?php echo $opens; ?>
          title="<?php echo $esc(implode(' - ', $parts) . ' - ' . $where); ?>">
        <span class="icon-lock" aria-hidden="true"></span>
        <strong><?php echo $esc(InventoryAvailabilityService::formatQuantity(value: $chipPhysical)); ?></strong>
        <small class="text-muted">
            <?php echo Text::_('COM_ALFA_INVENTORY_ABBR_AVAILABLE'); ?> <?php echo $esc(InventoryAvailabilityService::formatQuantity(value: $chipAvailable)); ?>
            - <?php echo Text::_('COM_ALFA_INVENTORY_ABBR_RESERVED'); ?> <?php echo $esc(InventoryAvailabilityService::formatQuantity(value: $chipReserved)); ?>
        </small>
    </span>
    <?php if ($openEdit) : ?>
        <?php // Each location's figure: a click opens the variant's Edit window at that location's box. ?>
        <span class="stock-places">
            <?php foreach ($places as $place) : ?>
                <button type="button" class="stock-place" data-open-edit data-open-tab="combo-logistics"
                        data-open-location="<?php echo $place['id']; ?>"
                        title="<?php echo $esc(Text::sprintf('COM_ALFA_COMBI_STOCK_OPEN_LOCATION', $place['title'])); ?>">
                    <?php echo $esc($place['title']); ?> <strong><?php echo $esc($place['figure']); ?></strong>
                </button>
            <?php endforeach; ?>
        </span>
    <?php endif; ?>
<?php endif; ?>

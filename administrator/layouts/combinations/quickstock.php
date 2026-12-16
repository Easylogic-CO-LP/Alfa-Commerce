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
 * The stock cell of one variant in the variants grid. Every figure comes from the stock records.
 *
 * In the product form's grid (openEdit) a variant that tracks stock shows a small card of what it holds, and the card
 * opens the variant's Edit window on its Stock tab, where stock is changed through the stock ledger. The card's shape
 * follows the shop's count of enabled stock locations, so every row of the table has the same shape:
 *
 *   one location (or none)    Available   Reserved          one row, no location named, a click opens its stock
 *                                    10          2
 *
 *   several locations         Location    Available   Reserved
 *                             Default location   10          2      each location a row (0 included), the row
 *                             Store A             2                 a button opening its stock at that location
 *                             Total              12          2
 *
 * Available is on hand less reserved, at an enabled location (at a disabled one nothing is available); a reserved
 * figure of 0 is left empty. The column's heading says, once, that stock is changed in the variant.
 *
 * The items list's stock window (openEdit false, drawn only on a shop with one location) keeps a box where one figure
 * can express the variant's stock (ItemFieldsAdminHelper::gridStockLocation()): it posts back with the figure it was
 * drawn with, so an untouched figure moves nothing on save, and a changed one is converged to through the stock ledger
 * (ItemFieldsAdminHelper::applyCombinationStockEdit()). Stock held at another location too shows the card there, as a
 * plain note.
 *
 * Posted under $base, the stock window's box only: [stock] and [stock_baseline].
 *
 * @var array $displayData
 *   - object     $combination        The variant: its id, label and its own tracking setting (manage_stock).
 *   - mixed      $itemTracking       The product's tracking setting, the variant's when it has none of its own.
 *   - array      $unitStock          The variant's stock by location (ItemFieldsAdminHelper::combinationStockByLocation()).
 *   - int[]      $enabledLocationIds The enabled locations.
 *   - array      $locationTitles     Location titles by id.
 *   - string     $base               The row's POST base, e.g. 'jform[combinations][12]'.
 *   - bool       $openEdit           Whether the cell opens the variant's Edit window (the product form's grid); false
 *                                    draws the stock window's cell.
 */
$combination = $displayData['combination'];
$itemTracking = $displayData['itemTracking'] ?? null;
$unitStock = (array) ($displayData['unitStock'] ?? []);
$enabledLocationIds = array_map('intval', (array) ($displayData['enabledLocationIds'] ?? []));
$locationTitles = (array) ($displayData['locationTitles'] ?? []);
$base = (string) $displayData['base'];
$openEdit = (bool) ($displayData['openEdit'] ?? true);
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$quantity = static fn (float $value): string => InventoryAvailabilityService::formatQuantity(value: $value);
// A reserved figure of 0 is left empty, so the figures that matter stand out.
$reservedText = static fn (float $value): string => abs($value) > InventoryAvailabilityService::QUANTITY_TOLERANCE ? InventoryAvailabilityService::formatQuantity(value: $value) : '';

// The variant's own tracking setting when it has one, else the product's; no setting at all means not tracked.
$tracksStock = (int) ($combination->manage_stock ?? $itemTracking ?? 0) === 1;
$gridLocationId = $tracksStock && !$openEdit
    ? ItemFieldsAdminHelper::gridStockLocation(unitRows: $unitStock, enabledLocationIds: $enabledLocationIds)
    : null;
?>
<?php if (!$tracksStock) : ?>
    <?php // No stock is counted for this variant; tracking is switched on in its Edit, together with the quantity on hand. ?>
    <span class="chip"<?php echo $openEdit ? ' data-open-edit data-open-tab="combo-logistics" role="button" tabindex="0"' : ''; ?>><?php echo Text::_('COM_ALFA_COMBI_STOCK_NOT_TRACKED'); ?></span>
<?php elseif ($gridLocationId !== null) : ?>
    <?php $gridFigure = $quantity((float) ($unitStock[$gridLocationId]['physical'] ?? 0.0)); ?>
    <input type="number" step="any" class="form-control form-control-sm" name="<?php echo $esc($base); ?>[stock]"
           value="<?php echo $esc($gridFigure); ?>">
    <input type="hidden" name="<?php echo $esc($base); ?>[stock_baseline]"
           value="<?php echo $esc($gridFigure); ?>">
<?php else : ?>
    <?php
    // Every enabled location, then any other the variant still holds stock at; at each, what is on hand less what open
    // orders reserve, available only at an enabled location.
    $single = \count($enabledLocationIds) <= 1;
    $places = [];
    $totalAvailable = 0.0;
    $totalReserved = 0.0;

    foreach (array_unique(array_merge($enabledLocationIds, array_map('intval', array_keys($unitStock)))) as $locId) {
        $physical = (float) ($unitStock[$locId]['physical'] ?? 0.0);
        $reserved = (float) ($unitStock[$locId]['reserved'] ?? 0.0);
        $available = \in_array($locId, $enabledLocationIds, true) ? $physical - $reserved : 0.0;
        $totalAvailable += $available;
        $totalReserved += $reserved;
        $places[] = ['id' => $locId, 'title' => (string) ($locationTitles[$locId] ?? ('#' . $locId)), 'available' => $available, 'reserved' => $reserved];
    }

    // One row: the shop's location (or none), named nowhere, as it adds nothing.
    if ($single) {
        $places = [['id' => $enabledLocationIds[0] ?? 0, 'title' => '', 'available' => $totalAvailable, 'reserved' => $totalReserved]];
    }

    $tag = $openEdit ? 'button' : 'span';
    ?>
    <div class="stock-card<?php echo $single ? ' is-single' : ''; ?>">
        <span class="stock-card-head">
            <?php if (!$single) : ?>
                <span><?php echo Text::_('COM_ALFA_COMBI_STOCK_CARD_LOCATION'); ?></span>
            <?php endif; ?>
            <span><?php echo Text::_('COM_ALFA_COMBI_STOCK_CARD_AVAILABLE'); ?></span>
            <span><?php echo Text::_('COM_ALFA_COMBI_STOCK_CARD_RESERVED'); ?></span>
        </span>
        <?php foreach ($places as $place) : ?>
            <?php
            $available = $quantity($place['available']);
            $reserved = $quantity($place['reserved']);
            // A row that opens the stock has its whole name for a screen reader, which reads no heading over a button:
            // where, what, and what a click does.
            $name = $single
                ? Text::sprintf('COM_ALFA_COMBI_STOCK_CARD_OPEN_SINGLE', $available, $reserved)
                : Text::sprintf('COM_ALFA_COMBI_STOCK_CARD_OPEN', $place['title'], $available, $reserved);
            ?>
            <<?php echo $tag; ?> class="stock-card-row"<?php echo $openEdit ? ' type="button" data-open-edit data-open-tab="combo-logistics"' . ($place['id'] > 0 ? ' data-open-location="' . (int) $place['id'] . '"' : '') . ' aria-label="' . $esc($name) . '"' : ''; ?>>
                <?php if (!$single) : ?>
                    <span class="stock-card-name" title="<?php echo $esc($place['title']); ?>"><?php echo $esc($place['title']); ?></span>
                <?php endif; ?>
                <span><?php echo $esc($available); ?></span>
                <span class="stock-card-reserved"><?php echo $esc($reservedText($place['reserved'])); ?></span>
            </<?php echo $tag; ?>>
        <?php endforeach; ?>
        <?php if (!$single) : ?>
            <span class="stock-card-total">
                <span><?php echo Text::_('COM_ALFA_COMBI_STOCK_CARD_TOTAL'); ?></span>
                <span><?php echo $esc($quantity($totalAvailable)); ?></span>
                <span><?php echo $esc($reservedText($totalReserved)); ?></span>
            </span>
        <?php endif; ?>
    </div>
<?php endif; ?>

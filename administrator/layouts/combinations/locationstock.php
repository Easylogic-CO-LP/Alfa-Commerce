<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Joomla\CMS\Language\Text;

/**
 * One variant's stock at one location: the figure on hand, posted with the figure it was drawn with, so an untouched
 * figure moves nothing on save and a changed one is converged to through the stock ledger
 * (ItemFieldsAdminHelper::applyCombinationLocationStock()); under it, what open orders reserve there, which the figure
 * cannot go below. A disabled location the variant holds nothing at takes no figure: stock is never put there. The
 * variant's Edit window (its Stock tab) and the items list's stock window, on a shop with several locations, draw it
 * here, so a change made here shows in both. The box carries its location (data-stock-location): the variants grid
 * opens the Edit window at it.
 *
 * Posted under $base: [stock][location] and [stock_baseline][location]; the Edit window names its own two keys
 * ($name, $baselineName).
 *
 * @var array $displayData
 *   - int        $locationId   The location.
 *   - bool       $enabled      Whether the location is enabled.
 *   - array|null $figures      The variant's stock record there (physical, reserved); null for none.
 *   - string     $base         The variant's POST base, e.g. 'jform[combination_location_stock][12]'.
 *   - string     $name         The figure's own POST key, the location's id appended; default $base . '[stock]'.
 *   - string     $baselineName The drawn figure's own POST key; default $base . '[stock_baseline]'.
 *   - bool       $reserved     Whether the reserved quantity is written under the figure; false where the screen shows
 *                              it in a column of its own (the Edit window).
 *   - string     $label        The variant and the location, the input's accessible name.
 *   - string     $align        The figure's alignment class: 'text-end' in a column of figures (the default), '' where
 *                              the box stands alone under its label.
 */
$locationId = (int) $displayData['locationId'];
$enabled = (bool) ($displayData['enabled'] ?? true);
$figures = $displayData['figures'] ?? null;
$physical = (float) ($figures['physical'] ?? 0.0);
$reserved = (float) ($figures['reserved'] ?? 0.0);
$base = (string) ($displayData['base'] ?? '');
$name = (string) ($displayData['name'] ?? ($base . '[stock]'));
$baselineName = (string) ($displayData['baselineName'] ?? ($base . '[stock_baseline]'));
$showReserved = (bool) ($displayData['reserved'] ?? true);
$align = (string) ($displayData['align'] ?? 'text-end');
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

if (!$enabled && abs($physical) <= InventoryAvailabilityService::QUANTITY_TOLERANCE) {
    return;
}

$figure = InventoryAvailabilityService::formatQuantity(value: $physical);
?>
<input type="number" step="any" class="form-control form-control-sm<?php echo $align !== '' ? ' ' . $esc($align) : ''; ?>" name="<?php echo $esc($name); ?>[<?php echo $locationId; ?>]"
       value="<?php echo $esc($figure); ?>" aria-label="<?php echo $esc((string) ($displayData['label'] ?? '')); ?>"
       data-stock-location="<?php echo $locationId; ?>">
<input type="hidden" name="<?php echo $esc($baselineName); ?>[<?php echo $locationId; ?>]" value="<?php echo $esc($figure); ?>">
<?php if ($showReserved && $reserved > InventoryAvailabilityService::QUANTITY_TOLERANCE) : ?>
    <small class="d-block text-muted"><?php echo Text::_('COM_ALFA_INVENTORY_ABBR_RESERVED'); ?> <?php echo $esc(InventoryAvailabilityService::formatQuantity(value: $reserved)); ?></small>
<?php endif; ?>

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
 * One variant's stock at one location, on a shop with several (the items list's stock window): the figure on hand as
 * the variant's Edit window edits it, posted with the figure it was drawn with, so an untouched figure moves nothing on
 * save and a changed one is converged to through the stock ledger (ItemFieldsAdminHelper::applyCombinationLocationStock());
 * under it, what open orders reserve there, which the figure cannot go below. A disabled location the variant holds
 * nothing at takes no figure: stock is never put there.
 *
 * Posted under $base: [stock][location] and [stock_baseline][location].
 *
 * @var array $displayData
 *   - int        $locationId The location.
 *   - bool       $enabled    Whether the location is enabled.
 *   - array|null $figures    The variant's stock record there (physical, reserved); null for none.
 *   - string     $base       The variant's POST base, e.g. 'jform[combination_location_stock][12]'.
 *   - string     $label      The variant and the location, the input's accessible name.
 */
$locationId = (int) $displayData['locationId'];
$enabled = (bool) ($displayData['enabled'] ?? true);
$figures = $displayData['figures'] ?? null;
$physical = (float) ($figures['physical'] ?? 0.0);
$reserved = (float) ($figures['reserved'] ?? 0.0);
$base = (string) $displayData['base'];
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

if (!$enabled && abs($physical) <= InventoryAvailabilityService::QUANTITY_TOLERANCE) {
    return;
}

$figure = InventoryAvailabilityService::formatQuantity(value: $physical);
?>
<input type="number" step="any" class="form-control form-control-sm text-end" name="<?php echo $esc($base); ?>[stock][<?php echo $locationId; ?>]"
       value="<?php echo $esc($figure); ?>" aria-label="<?php echo $esc((string) ($displayData['label'] ?? '')); ?>">
<input type="hidden" name="<?php echo $esc($base); ?>[stock_baseline][<?php echo $locationId; ?>]" value="<?php echo $esc($figure); ?>">
<?php if ($reserved > InventoryAvailabilityService::QUANTITY_TOLERANCE) : ?>
    <small class="d-block text-muted"><?php echo Text::_('COM_ALFA_INVENTORY_ABBR_RESERVED'); ?> <?php echo $esc(InventoryAvailabilityService::formatQuantity(value: $reserved)); ?></small>
<?php endif; ?>

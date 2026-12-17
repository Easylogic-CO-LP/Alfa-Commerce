<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Joomla\CMS\Language\Text;

/**
 * One variant's SKU box. The product form's variants grid, the variant's Edit window and the items list's price and
 * stock windows draw it here, so a change made here shows on all of them. Left empty, the variant has no SKU of its own
 * and the box shows the product's as its placeholder. Each screen's save keeps the SKU registry: a SKU another product
 * or variant holds is refused there, as the product form refuses it. An administrator template overrides it in
 * html/layouts/com_alfa/combinations/sku.php.
 *
 * Posted under $base: [sku], and with $baseline also [sku_baseline], the SKU as drawn, so the save writes only a SKU
 * changed on the page and never puts back one changed elsewhere while the page was open.
 *
 * @var array $displayData
 *   - object $combination The variant: its sku and label.
 *   - string $base        The variant's POST base, e.g. 'jform[combinations][12]'.
 *   - string $placeholder What an empty box shows: the product's SKU, else a dash.
 *   - bool   $baseline    Whether the box posts the SKU it was drawn with (the items list's windows).
 *   - string $id          The box's id when a label names it; without one the box is named by the variant's label.
 */
$combination = $displayData['combination'];
$base = (string) $displayData['base'];
$placeholder = (string) ($displayData['placeholder'] ?? '');
$baseline = (bool) ($displayData['baseline'] ?? false);
$id = (string) ($displayData['id'] ?? '');
$sku = (string) ($combination->sku ?? '');
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<input type="text" class="form-control form-control-sm" name="<?php echo $esc($base); ?>[sku]"
       value="<?php echo $esc($sku); ?>" maxlength="<?php echo SkuIndex::MAX_LENGTH; ?>"
       placeholder="<?php echo $esc($placeholder !== '' ? $placeholder : '-'); ?>"
       <?php echo $id !== ''
           ? 'id="' . $esc($id) . '"'
           : 'aria-label="' . $esc(($combination->label ?? '') . ', ' . Text::_('COM_ALFA_ITEM_COMBINATIONS_SKU')) . '"'; ?>>
<?php if ($baseline) : ?>
    <input type="hidden" name="<?php echo $esc($base); ?>[sku_baseline]" value="<?php echo $esc($sku); ?>">
<?php endif; ?>

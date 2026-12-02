<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * Inline variant SKU editor: one box per variant of a product with variants, rendered on demand
 * (task=item.inlineLoad, element sku) and swapped into the items list's SKU cell by
 * media/com_alfa/js/admin/inline-edit.js. Same .ml-field markup as inline/locations.php: the variant's name takes the
 * place the location's name takes there.
 *
 * Each box carries the variant's SKU as stored; data-name is the variant's id and data-baseline the SKU as drawn, so
 * the save writes only the SKUs changed in the editor and never puts back one changed elsewhere meanwhile. An empty box
 * leaves the variant without a SKU of its own; the placeholder shows the product's.
 *
 * @var array $displayData
 *   - variants    array<int, array{id:int,label:string,sku:string}>
 *   - placeholder string  What an empty box shows: the product's SKU, else a dash.
 *   - hint        string  Optional explanation printed under the boxes.
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;

$variants    = $displayData['variants'] ?? [];
$placeholder = (string) ($displayData['placeholder'] ?? '');
$hint        = (string) ($displayData['hint'] ?? '');
$esc         = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="ml-field-stack">
    <?php foreach ($variants as $variant) : ?>
        <div class="ml-field-item">
            <input type="text" class="form-control form-control-sm inline-input"
                   data-name="<?php echo (int) $variant['id']; ?>"
                   data-baseline="<?php echo $esc($variant['sku']); ?>"
                   value="<?php echo $esc($variant['sku']); ?>"
                   maxlength="<?php echo SkuIndex::MAX_LENGTH; ?>"
                   placeholder="<?php echo $esc($placeholder); ?>"
                   aria-label="<?php echo $esc($variant['label']); ?>">
            <span class="ml-field-flag ml-field-flag--text inline-location" title="<?php echo $esc($variant['label']); ?>">
                <?php echo $esc($variant['label']); ?>
            </span>
        </div>
    <?php endforeach; ?>
</div>
<?php if ($hint !== '') : ?>
    <div class="inline-hint"><?php echo $esc($hint); ?></div>
<?php endif; ?>

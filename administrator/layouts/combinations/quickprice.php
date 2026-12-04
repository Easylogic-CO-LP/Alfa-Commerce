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
use Alfa\Component\Alfa\Administrator\Helper\CycleButton;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\Text;

/**
 * The price cell of one variant in the variants grid: its quick edit, a full price or a +/-/% adjustment of the item
 * price, written to the variant's single any-context price row (ItemFieldsAdminHelper::upsertQuickRow()). Two or more
 * price rows, or one bound to a currency, place, group, customer, quantity or period, belong to the variant's Edit
 * window: the cell is then locked and never posts. The product form's grid and the items list's price window draw the
 * cell here, and combinations.js drives it the same way in both. An administrator template overrides it in
 * html/layouts/com_alfa/combinations/quickprice.php.
 *
 * Posted under $base: [quick] (mode, operation, value, target) and [quick_baseline], the cell as it was drawn, so a save
 * writes only what was changed on the page.
 *
 * @var array $displayData
 *   - object $combination   The variant: its id and price_rows (ItemFieldsAdminHelper::getCombinations()).
 *   - int    $itemId        The product.
 *   - string $base          The row's POST base, e.g. 'jform[combinations][12]'.
 *   - array  $priceCoef     The grid's coefficients (AlfapricesField::gridCoefficients()): the cell names the set of the
 *                           discount rules its variant takes (data-quick-rules), and shows the "after discounts" figure
 *                           while that set runs a discount.
 *   - bool   $openEdit      Whether a locked cell opens the variant's Edit window (the product form's grid); false
 *                           draws it as a plain note.
 */
$combination = $displayData['combination'];
$itemId = (int) ($displayData['itemId'] ?? 0);
$base = (string) $displayData['base'];
$priceCoef = (array) ($displayData['priceCoef'] ?? []);
$openEdit = (bool) ($displayData['openEdit'] ?? true);
$combinationId = (int) $combination->id;
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

// The side a NEW quick adjustment applies on, net or with tax (the shop's setting).
$adjustTargetDefault = ComponentHelper::getParams('com_alfa')->get('combination_adjust_target', 'final');
$adjustTargetDefault = in_array($adjustTargetDefault, ['start', 'final'], true) ? $adjustTargetDefault : 'final';

// Quick edit owns at most ONE simple (any-context) row, of either mode (price or adjust). Two or more rows (or a
// single CONDITIONED row) are the Edit window's business and lock the cell (it must never clobber or confuse them).
$priceRows = (array) ($combination->price_rows ?? []);
$isAnyContext = static fn (array $r): bool => !(int) ($r['currency_id'] ?? 0)
    && !(int) ($r['country_id'] ?? 0)
    && !(int) ($r['usergroup_id'] ?? 0)
    && !(int) ($r['user_id'] ?? 0)
    && trim((string) ($r['quantity_start'] ?? '')) === ''
    && trim((string) ($r['quantity_end'] ?? '')) === ''
    && empty($r['publish_up'])
    && empty($r['publish_down']);

$quickRow = null;
$quickLocked = false;

if (count($priceRows) >= 2) {
    $quickLocked = true;
} elseif (count($priceRows) === 1) {
    $single = (array) $priceRows[array_key_first($priceRows)];

    if ($isAnyContext($single)) {
        $quickRow = $single;
    } else {
        $quickLocked = true;
    }
}

$quickMode = (($quickRow['_mode'] ?? 'adjust') === 'price') ? 'price' : 'adjust';
$quickOperation = in_array($quickRow['operation'] ?? null, CycleButton::OPERATIONS, true) ? $quickRow['operation'] : '+';
$quickTarget = in_array($quickRow['override_type'] ?? '', ['start', 'final'], true)
    ? $quickRow['override_type'] : $adjustTargetDefault;
// A 'price' row carrying its own sale is charged the sale (the engine's sale rule); the "after discounts" figure
// follows it.
$quickSaleValue = ($quickMode === 'price' && $quickRow !== null) ? trim((string) ($quickRow['override_value'] ?? '')) : '';
$quickSaleType = $quickSaleValue === '' ? '' : ((($quickRow['override_type'] ?? '') === 'final') ? 'final' : 'start');
// The coefficient set of the rules this variant takes; while one of them runs, the read-only "after discounts" figure is
// drawn beside the final (as on the Prices panel).
$quickRules = AlfapricesField::rulesSet(combination: $combination);
$quickDiscounts = !empty(($priceCoef['sets'][$quickRules] ?? $priceCoef)['discounts'] ?? []);
?>
<?php if ($quickLocked && $openEdit) : ?>
    <!-- 2+ price rows: the grid must not clobber them; the chip opens
         this row's Edit on its Prices tab, where the full price matrix is managed. -->
    <span class="quick-adjust is-locked" data-open-edit data-open-tab="combo-pricing" role="button" tabindex="0"
          title="<?php echo $esc(Text::_('COM_ALFA_ITEM_COMBINATIONS_QUICK_LOCKED_DESC')); ?>">
        <span class="icon-lock" aria-hidden="true"></span>
        <?php echo Text::_('COM_ALFA_ITEM_COMBINATIONS_QUICK_LOCKED'); ?>
    </span>
<?php elseif ($quickLocked) : ?>
    <?php // 2+ price rows, or a conditioned one, with no Edit window at hand: they are changed in the product. ?>
    <span class="quick-adjust is-locked" title="<?php echo $esc(Text::_('COM_ALFA_PRICE_WINDOW_CELL_LOCKED_DESC')); ?>">
        <span class="icon-lock" aria-hidden="true"></span>
        <?php echo Text::_('COM_ALFA_PRICE_WINDOW_CELL_LOCKED'); ?>
    </span>
<?php else : ?>
    <!-- Quick edit of the single any-context row: a full price
         OR a +/-/% adjust on the item price. The op-cycle and
         the net/final target show only in adjust mode. All three
         are the same cycle-button chrome. Three parts that each
         stay whole: the mode, the amount (operation, value, target)
         and the figures (final, after discounts). They sit on one
         line where the column has the room, and the parts go under
         one another where it has not (combinations.css), so the
         table fits its panel without a control left out. -->
    <span class="quick-adjust" data-quick-sale-type="<?php echo $esc($quickSaleType); ?>" data-quick-sale-value="<?php echo $esc($quickSaleValue); ?>"
          data-quick-rules="<?php echo $esc($quickRules); ?>">
        <?php echo CycleButton::values($base . '[quick][mode]', $quickMode, [
            'adjust' => Text::_('COM_ALFA_PRICES_MODE_ADJUST'),
            'price' => Text::_('COM_ALFA_PRICES_MODE_PRICE'),
        ], 'data-quick-mode'); ?>
        <span class="quick-part">
            <span class="adjust-only"<?php echo $quickMode === 'price' ? ' hidden' : ''; ?>>
                <?php echo CycleButton::operation($base . '[quick][operation]', $quickOperation); ?>
            </span>
            <input type="number" step="0.00000001" class="form-control form-control-sm quick-value" data-quick-value
                   name="<?php echo $base; ?>[quick][value]"
                   value="<?php echo $quickRow !== null ? $esc($quickRow['value']) : ''; ?>"
                   placeholder="-">
            <span class="adjust-only"<?php echo $quickMode === 'price' ? ' hidden' : ''; ?>>
                <?php echo CycleButton::values($base . '[quick][target]', $quickTarget, [
                    'final' => Text::_('COM_ALFA_PRICES_TARGET_GROSS'),
                    'start' => Text::_('COM_ALFA_PRICES_TARGET_NET'),
                ]); ?>
            </span>
        </span>
        <span class="quick-part">
            <!-- Final (gross, BEFORE discounts), editable: typing here
                 back-computes the net value/adjust. Not posted (the net
                 value is the source). Same meaning as the Prices panel. -->
            <input type="number" step="any" class="form-control form-control-sm quick-final"
                   id="combi-final-<?php echo $combinationId; ?>" data-quick-final
                   title="<?php echo $esc(Text::_('COM_ALFA_PRICES_FINAL')); ?>"
                   placeholder="<?php echo $esc(Text::_('COM_ALFA_PRICES_FINAL')); ?>">
            <?php if ($quickDiscounts) : ?>
                <!-- Read-only "after discounts" figure (JS-filled value),
                     label over price like the Prices panel. Shown only while
                     discounts run for the variant. Informational, never posted. -->
                <span class="quick-after" data-quick-after hidden>
                    <span class="quick-after-label"><?php echo $esc(Text::_('COM_ALFA_PRICES_DISCOUNTED')); ?></span>
                    <strong class="quick-after-value" data-quick-after-value></strong>
                </span>
            <?php endif; ?>
        </span>
    </span>
    <!-- The cell as rendered: the save writes only the fields
         changed on this page. -->
    <input type="hidden" name="<?php echo $base; ?>[quick_baseline][mode]" value="<?php echo $esc($quickMode); ?>">
    <input type="hidden" name="<?php echo $base; ?>[quick_baseline][operation]" value="<?php echo $esc($quickOperation); ?>">
    <input type="hidden" name="<?php echo $base; ?>[quick_baseline][value]" value="<?php echo $quickRow !== null ? $esc($quickRow['value']) : ''; ?>">
    <input type="hidden" name="<?php echo $base; ?>[quick_baseline][target]" value="<?php echo $esc($quickTarget); ?>">
    <?php $quickCharged = $quickSaleValue !== '' ? AlfapricesField::chargedPrice(itemId: $itemId, combinationId: $combinationId) : null; ?>
    <?php if ($quickCharged !== null) : ?>
        <!-- The row's custom discount, kept by every grid save: what the
             shop charges for the variant, from the engine's own price. -->
        <small class="d-block text-muted" data-quick-sale-charged>
            <?php echo Text::sprintf('COM_ALFA_COMBI_QUICK_SALE_CHARGED', $esc($quickCharged->format())); ?>
        </small>
    <?php endif; ?>
<?php endif; ?>

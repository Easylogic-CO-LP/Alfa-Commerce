<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceRowDates;
use Joomla\CMS\Language\Text;

/**
 * One price rule as a card, everything always visible:
 *
 *   grid     AMOUNT (mode/operation/price/sale) | CONDITIONS (quantity
 *            range over active window, stacked) | APPLIES TO (scope selects,
 *            one per line); corner: Enabled switch + delete, top right
 *
 * Class names are plain (price-row, price-cluster, ...) because all styling
 * and behavior is scoped under the .prices root. Both modes share the
 * FULL dimension set; only the sale-price cell is price-mode-only. Input
 * names are the exact ItemModel::setPrices() contract.
 *
 * @var array $displayData
 *   - string $base       POST base of the row, e.g. 'jform[prices][0]'
 *   - array  $row        Row values (empty = new row defaults)
 *   - bool   $showModify Offer the price/adjust mode (combination context)
 *   - array  $options    Select option lists
 */
$base = (string) $displayData['base'];
$row = (array) $displayData['row'];
$showModify = (bool) ($displayData['showModify'] ?? false);
$options = (array) $displayData['options'];
$preview = (array) ($displayData['preview'] ?? []);

$esc = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

// The row's control ids, made from its POST base as Joomla makes a field id (the row's calendar fields carry the
// same prefix), so the template's __PIDX__ is renumbered in the ids along with the names.
$idBase = preg_replace('#\W#', '_', $base);
$mode = (string) ($row['_mode'] ?? 'price');
$operation = (string) ($row['operation'] ?? '+');
$active = !isset($row['state']) || (int) $row['state'] === 1;
// A stored figure is exact decimal text (DECIMAL(24,8)): shown as typed, without the column's padding zeros.
$typed = static fn (string $figure): string => preg_match('/^-?\d+\.\d+$/', $figure) === 1 ? (rtrim(rtrim($figure, '0'), '.') ?: '0') : $figure;
$value = $typed(trim((string) ($row['value'] ?? '')));
$override = $typed(trim((string) ($row['override_value'] ?? '')));
$overrideType = in_array($row['override_type'] ?? '', ['start', 'final'], true) ? $row['override_type'] : 'start';

// Adjust target (net/gross): for an adjust row, override_type is repurposed as
// where the delta applies. New rows take the global default. Posted as a
// SEPARATE key so it never collides with the override's override_type radios.
$adjustTarget = ($mode === 'adjust' && in_array($row['override_type'] ?? '', ['start', 'final'], true))
    ? $row['override_type']
    : \Joomla\CMS\Component\ComponentHelper::getParams('com_alfa')->get('combination_adjust_target', 'final');
$adjustTarget = in_array($adjustTarget, ['start', 'final'], true) ? $adjustTarget : 'final';

// The editable pair is net <-> net*tax ONLY: discounts are time-varying, so
// the stored prices must not depend on whichever discount runs today. The
// engine's full result (final = a*net + b, discounts included, from two real
// engine runs under this row's dimensions) renders as a read-only
// "after discounts" figure beside the applied chips.
$calcA = (float) ($preview['a'] ?? 1.0);
$calcB = (float) ($preview['b'] ?? 0.0);
$taxFactor = (float) ($preview['taxFactor'] ?? 1.0);
// A new item has no tax stored: its taxes follow its categories. A price typed
// with tax cannot be worked back to its base, so the with-tax box is rendered
// shut; prices.js opens it once item.pricePreview has answered for the
// categories the item form holds.
$taxKnown = (int) ($displayData['itemId'] ?? 0) > 0;
// The item base an ADJUST row applies its delta to, resolved by the storefront
// engine under this row's own dimensions and quantity tier, like the tax factor.
$baseNet = (float) ($preview['baseNet'] ?? 0.0);
// The row's currency dictates precision (EUR 2, JPY 0, BTC 8): gross money
// uses its decimal places, nets carry two guard digits more so every final
// price stays reachable by back-computation. Server formatting matches the
// live JS toFixed exactly, so a copied row reads identically.
$decimals = (int) ($preview['decimals'] ?? 2);
$netDecimals = $decimals + 2;
$money = static fn (float $amount, int $places): string => number_format($amount, $places, '.', '');
// A figure the row shows as text (after discounts, the other end of a sale, the price a sale is taken off), as the
// shop writes the row currency's amounts: its decimal and thousands separators. An input's value stays $money's, the
// dot it posts. prices.js writes the live figures the same way, from the row's data-decimal-separator and
// data-thousand-separator.
$decimalSeparator = (string) ($preview['decimalSeparator'] ?? '.');
$thousandSeparator = (string) ($preview['thousandSeparator'] ?? '');
$figure = static fn (float $amount, int $places): string => number_format($amount, $places, $decimalSeparator, $thousandSeparator);
$stepOf = static fn (int $places): string => $places > 0 ? '0.' . str_repeat('0', $places - 1) . '1' : '1';
// A stored price or sale is shown and posted as stored, to the catalogue's
// eight places: the browser never shortens it, the save judges it.
$storedStep = $stepOf(8);

// Operation cycler (adjust mode): the current op as a prefix button, click
// cycles + / - / +% / -%; same component as the grid quick-adjust and the
// options rows (combinations.js [data-op-cycle] handler).
$opCycle = static function (string $name, ?string $current): string {
    $current = in_array($current, ['+', '-', '%', '-%'], true) ? $current : '+';
    $labels = ['+' => '+', '-' => "\u{2212}", '%' => '+%', '-%' => "\u{2212}%"];

    return '<span class="op-cycle">'
        . '<button type="button" data-op-cycle title="' . $labels[$current] . '">' . $labels[$current] . '</button>'
        . '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($current, ENT_QUOTES, 'UTF-8') . '">'
        . '</span>';
};

// Mode cycler (set <-> adjust): a single cycle button, same chrome as the grid's
// outer toggle. The hidden input keeps data-price-mode so existing JS resolves
// the value; prices.js cycles it on click.
$modeCycle = static function (string $name, string $current): string {
    $current = $current === 'adjust' ? 'adjust' : 'price';
    $labels = ['price' => Text::_('COM_ALFA_PRICES_MODE_PRICE'), 'adjust' => Text::_('COM_ALFA_PRICES_MODE_ADJUST')];
    $label = htmlspecialchars($labels[$current], ENT_QUOTES, 'UTF-8');

    return '<span class="op-cycle mode-cycle">'
        . '<button type="button" data-price-mode-cycle'
        . ' data-label-price="' . htmlspecialchars($labels['price'], ENT_QUOTES, 'UTF-8') . '"'
        . ' data-label-adjust="' . htmlspecialchars($labels['adjust'], ENT_QUOTES, 'UTF-8') . '"'
        . ' title="' . $label . '">' . $label . '</button>'
        . '<input type="hidden" name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" value="' . $current . '" data-price-mode>'
        . '</span>';
};

// Price mode renders the final/after server-side (value IS the net). An adjust
// row's value is a delta, so its final depends on the item base; prices.js
// fills those on load from the row's own data-base-net.
$finalValue = ($taxKnown && $mode === 'price' && $value !== '') ? $money((float) $value * $taxFactor, $decimals) : '';
$appliedTaxes = (array) ($preview['taxes'] ?? []);
$appliedDiscounts = (array) ($preview['discounts'] ?? []);

// The tax/discount pipeline chips, built once in APPLICATION order (before-tax
// discounts -> taxes -> after-tax discounts). Rendered in the header for the
// combination popup, or under the final price for the item; prices.js refreshes
// whichever [data-price-pipeline] element by selector.
$discountChip = static fn (array $d): string => '<span class="applied-discount">' . htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8')
    . ($d['type'] === 'percentage' ? " \u{2212}" . rtrim(rtrim(number_format((float) $d['percent'], 2, '.', ''), '0'), '.') . '%' : '') . '</span>';
$taxChip = static fn (array $t): string => '<span class="applied-tax">' . htmlspecialchars($t['name'], ENT_QUOTES, 'UTF-8')
    . ' +' . rtrim(rtrim(number_format((float) $t['rate'], 2, '.', ''), '0'), '.') . '%</span>';

$pipelineChips = '';

foreach ($appliedDiscounts as $pipelineDiscount) {
    $pipelineChips .= ($pipelineDiscount['timing'] ?? 'before_tax') === 'before_tax' ? $discountChip((array) $pipelineDiscount) : '';
}

foreach ($appliedTaxes as $pipelineTax) {
    $pipelineChips .= $taxChip((array) $pipelineTax);
}

foreach ($appliedDiscounts as $pipelineDiscount) {
    $pipelineChips .= ($pipelineDiscount['timing'] ?? 'before_tax') === 'after_tax' ? $discountChip((array) $pipelineDiscount) : '';
}

// The sentence under the after-discounts figure: the rules applied now, or, once the row carries a sale, the rules the
// sale replaces and what they would give (a*net + b, never below zero). Each rule as the chips name it: its name, and
// the rate the engine applied when it has one. prices.js keeps the sentence live from the names kept on the element.
$ruleNames = implode(', ', array_map(
    static fn (array $d): string => (string) $d['name'] . ((float) ($d['percent'] ?? 0) > 0 ? " \u{2212}" . rtrim(rtrim(number_format((float) $d['percent'], 2, '.', ''), '0'), '.') . '%' : ''),
    array_map(static fn ($d): array => (array) $d, $appliedDiscounts),
));
// The product's own switch comes first: excluded from every discount rule, whatever the rules say.
$rulesExcluded = !empty($preview['excluded']);
$rulesNote = '';

if ($rulesExcluded) {
    $rulesNote = Text::_('COM_ALFA_PRICES_RULES_EXCLUDED');
} elseif ($ruleNames !== '') {
    $rulesNote = ($mode === 'price' && $override !== '' && $value !== '')
        ? Text::sprintf('COM_ALFA_PRICES_SALE_REPLACES_RULES', $ruleNames, $figure(max(0.0, ((float) $value * $calcA) + $calcB), $decimals))
        : Text::sprintf('COM_ALFA_PRICES_RULES_APPLIED', $ruleNames);
}

// Custom discount: the computed other end - Starting pins the net, so show
// the resulting final (taxes on top); Final pins the gross, show the net.
$overrideOn = $override !== '' ? $overrideType : '';
$overrideHint = '';

if ($overrideOn === 'final') {
    $overrideHint = Text::_('COM_ALFA_PRICES_PRICE') . ': ' . $figure((float) $override / max($taxFactor, 0.000001), $netDecimals);
} elseif ($overrideOn === 'start') {
    $overrideHint = Text::_('COM_ALFA_PRICES_FINAL') . ': ' . $figure((float) $override * $taxFactor, $decimals);
}

// The discount a sale gives, as a share of the price it replaces: the net price when the sale pins the net, the
// price with taxes when it pins the final. It fills the percent input and the figure after the amount; the percent
// input's name and the figure's tip name the price it is taken off. The figure warns when the sale takes more than
// half the price, or when the sale is above the price (a net sale above the net is what the save refuses). The
// percent is a helper for typing: the amount is what is stored, so a later change of the price does not move the
// sale. Without a price to take it off (a pinned final price while the item's tax is not known yet) there is no
// share, and the name is plain.
$salePercent = '';
$salePercentLabel = Text::_('COM_ALFA_PRICES_SALE_BY_PERCENT');
$salePercentWarns = false;

if (\in_array($overrideOn, ['start', 'final'], true) && $value !== '' && (float) $value > 0 && ($overrideOn === 'start' || $taxKnown)) {
    $replaced = $overrideOn === 'final' ? (float) $value * $taxFactor : (float) $value;
    $share = (($replaced - (float) $override) / $replaced) * 100;
    $salePercent = $typed(number_format($share, 2, '.', ''));
    $salePercentLabel = Text::sprintf('COM_ALFA_PRICES_SALE_PERCENT_OF', $figure($replaced, $decimals));
    $salePercentWarns = $share > 50 || $share < 0;
}

// The figure after the input typed in: a row opens on the amount, so it shows the percent.
$saleFigure = $salePercent !== '' ? '= ' . str_replace('.', $decimalSeparator, $salePercent) . '%' : '';

// "After discounts" is the engine's result for the row: a row carrying its own
// sale is charged the sale, with no regular discount, and a sale below zero is
// charged as zero, as the engine floors it. Any other row is a*net + b, never
// below zero: a fixed amount is capped at what the line holds, so a unit below
// it is charged nothing.
$discountedValue = '';

if ($mode === 'price' && $value !== '') {
    $discountedValue = match ($overrideOn) {
        'final' => $figure(max(0.0, (float) $override), $decimals),
        'start' => $figure(max(0.0, (float) $override) * $taxFactor, $decimals),
        default => $figure(max(0.0, ((float) $value * $calcA) + $calcB), $decimals),
    };
}

// The account the row holds; 0 for any.
$rowUser = (int) ($row['user_id'] ?? 0);

$selectHtml = static function (string $name, string $id, array $list, $current, string $anyLabel) use ($esc) {
    $current = (string) (int) $current;
    $html = '<select name="' . $esc($name) . '" id="' . $esc($id) . '" class="form-select form-select-sm">';
    $html .= '<option value="0">' . $esc($anyLabel) . '</option>';

    foreach ($list as $id => $label) {
        $html .= '<option value="' . (int) $id . '"' . ($current === (string) $id ? ' selected' : '') . '>' . $esc($label) . '</option>';
    }

    return $html . '</select>';
};

// REAL Joomla calendar fields: clone-safe because prices.js dispatches
// `joomla:updated` on inserted rows (core's re-init contract). The row's period as PriceRowDates declares it: the
// stored UTC moment shown in the user's time zone, and the same fields read what is posted back.
$calendarForm = PriceRowDates::form(control: $base, row: $row);
?>
<div class="price-row" data-mode="<?php echo $esc($mode); ?>"
     data-override="<?php echo $override !== '' ? $esc($overrideType) : ''; ?>" data-sale-by="amount"
     data-calc-a="<?php echo $esc($calcA); ?>" data-calc-b="<?php echo $esc($calcB); ?>"
     data-tax-factor="<?php echo $esc($taxFactor); ?>" data-decimals="<?php echo $decimals; ?>"
     data-decimal-separator="<?php echo $esc($decimalSeparator); ?>" data-thousand-separator="<?php echo $esc($thousandSeparator); ?>"
     data-base-net="<?php echo $esc($baseNet); ?>"
     data-base-sale="<?php echo !empty($preview['baseSale']) ? '1' : '0'; ?>">
    <input type="hidden" name="<?php echo $esc($base); ?>[id]" value="<?php echo (int) ($row['id'] ?? 0); ?>">

    <!-- Header strip: mode + pipeline chips (combination only) + status + delete -->
    <div class="price-head">
        <?php if ($showModify) : ?>
            <?php echo $modeCycle($base . '[_mode]', $mode); ?>
            <div class="chip-line price-head-chips" data-price-pipeline><?php echo $pipelineChips; ?></div>
        <?php endif; ?>
        <label class="price-active">
            <input type="hidden" name="<?php echo $esc($base); ?>[price_status]" value="0">
            <input type="checkbox" class="form-check-input" name="<?php echo $esc($base); ?>[price_status]" value="1" <?php echo $active ? 'checked' : ''; ?>>
            <span><?php echo Text::_('COM_ALFA_PRICES_ROW_ENABLED'); ?></span>
        </label>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-price-copy
                title="<?php echo Text::_('COM_ALFA_PRICES_COPY_DESC'); ?>" aria-label="<?php echo Text::_('COM_ALFA_PRICES_COPY'); ?>">
            <span class="icon-copy" aria-hidden="true"></span>
        </button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-price-remove aria-label="<?php echo Text::_('JACTION_DELETE'); ?>">
            <span class="icon-trash" aria-hidden="true"></span>
        </button>
    </div>

    <div class="price-line">
        <div class="price-cluster price-cluster-amount" data-caption="<?php echo Text::_('COM_ALFA_PRICES_GROUP_AMOUNT'); ?>">
            <div class="price-cell">
                <?php if (!$showModify) : ?>
                    <label for="<?php echo $esc($idBase . '_value'); ?>">
                        <span class="price-only"><?php echo Text::_('COM_ALFA_PRICES_PRICE'); ?></span>
                        <span class="adjust-only"><?php echo Text::_('COM_ALFA_PRICES_AMOUNT'); ?></span>
                    </label>
                <?php endif; ?>
                <div class="amount-line">
                    <?php if ($showModify) : ?>
                        <span class="adjust-only"><?php echo $opCycle($base . '[operation]', $operation); ?></span>
                    <?php endif; ?>
                    <input type="number" step="<?php echo $storedStep; ?>" name="<?php echo $esc($base); ?>[value]"
                           id="<?php echo $esc($idBase . '_value'); ?>" value="<?php echo $esc($value); ?>" class="form-control form-control-sm" data-price-value required>
                </div>
            </div>

            <?php if ($showModify) : ?>
                <!-- Adjust target as a clickable cycle (like the grid quick edit):
                     apply the +/-/% on the net (pre-tax) or the final (gross). -->
                <?php
                $targetLabels = ['final' => Text::_('COM_ALFA_PRICES_TARGET_GROSS'), 'start' => Text::_('COM_ALFA_PRICES_TARGET_NET')];
                $targetLabel = $esc($targetLabels[$adjustTarget] ?? $targetLabels['final']);
                ?>
                <div class="price-cell price-cell-sm adjust-only">
                    <span class="price-cell-caption"><?php echo Text::_('COM_ALFA_PRICES_ADJUST_ON'); ?></span>
                    <span class="op-cycle">
                        <button type="button" data-price-target-cycle
                                data-label-final="<?php echo $esc($targetLabels['final']); ?>"
                                data-label-start="<?php echo $esc($targetLabels['start']); ?>"
                                title="<?php echo $targetLabel; ?>"><?php echo $targetLabel; ?></button>
                        <input type="hidden" name="<?php echo $esc($base); ?>[adjust_target]" value="<?php echo $esc($adjustTarget); ?>" data-price-target>
                    </span>
                </div>
            <?php endif; ?>

            <!-- Tax-inclusive twin of the net price (taxes ONLY; discounts
                 are time-varying and must not bend the stored price).
                 Two-way: typing here back-computes the net. Never posted.
                 The tax chips below explain the Price -> Final gap. -->
            <!-- ONE pipeline line, in APPLICATION order exactly like the
                 frontend breakdown: before-tax discounts -> taxes -> after-tax
                 discounts. No discounts running = just the tax chips. -->
            <div class="price-cell">
                <label for="<?php echo $esc($idBase . '_final'); ?>"><?php echo Text::_('COM_ALFA_PRICES_FINAL'); ?></label>
                <input type="number" step="<?php echo $stepOf($decimals); ?>" id="<?php echo $esc($idBase . '_final'); ?>" value="<?php echo $esc($finalValue); ?>"
                       class="form-control form-control-sm" data-price-final placeholder="-"
                       <?php echo $taxKnown ? '' : 'disabled title="' . $esc(Text::_('COM_ALFA_PRICES_FINAL_CATEGORY_FIRST')) . '"'; ?>>
                <?php if (!$showModify) : ?>
                    <div class="chip-line" data-price-pipeline><?php echo $pipelineChips; ?></div>
                <?php endif; ?>
            </div>

            <!-- TODAY's selling price: the engine result with the currently
                 running discounts. Read-only: it comes and goes with the
                 calendar, the stored prices above do not. -->
            <div class="price-cell" data-price-discounts <?php echo $appliedDiscounts ? '' : 'hidden'; ?>>
                <label for="<?php echo $esc($idBase . '_current'); ?>"><?php echo Text::_('COM_ALFA_PRICES_DISCOUNTED'); ?></label>
                <div class="chip-line">
                    <output class="fw-bold" id="<?php echo $esc($idBase . '_current'); ?>" data-price-current><?php echo $esc($discountedValue); ?></output>
                </div>
            </div>

            <!-- The sentence on the rules: which apply now, which the sale replaces, or that the product's own switch
                 excludes it from every rule. Its own cell, so it shows when no rule reaches the row. -->
            <div class="price-cell" data-price-rules-note data-rule-names="<?php echo $esc($ruleNames); ?>"
                 data-rules-excluded="<?php echo $rulesExcluded ? '1' : ''; ?>" <?php echo $rulesNote === '' ? 'hidden' : ''; ?>>
                <span class="override-hint<?php echo $rulesExcluded ? ' text-warning' : ''; ?>" data-price-rules-text><?php echo $esc($rulesNote); ?></span>
            </div>

            <!-- Custom discount: replaces every regular discount with one
                 fixed price. Segmented: Off / pins the starting (net)
                 price (taxes still apply on top) / pins the final gross
                 (tax carved out at runtime, customer pays exactly this). -->
            <div class="price-cell price-only">
                <label for="<?php echo $esc($idBase . '_override_value'); ?>"><?php echo Text::_('COM_ALFA_PRICES_OVERRIDE'); ?></label>
                <div class="seg-group">
                    <label class="seg" title="<?php echo Text::_('COM_ALFA_PRICES_OVERRIDE_OFF_DESC'); ?>">
                        <input type="radio" name="<?php echo $esc($base); ?>[override_type]" value="" data-price-override-type <?php echo $overrideOn === '' ? 'checked' : ''; ?>>
                        <span><?php echo Text::_('COM_ALFA_PRICES_OVERRIDE_OFF'); ?></span>
                    </label>
                    <label class="seg" title="<?php echo Text::_('COM_ALFA_PRICES_OVERRIDE_START_DESC'); ?>">
                        <input type="radio" name="<?php echo $esc($base); ?>[override_type]" value="start" data-price-override-type <?php echo $overrideOn === 'start' ? 'checked' : ''; ?>>
                        <span><?php echo Text::_('COM_ALFA_PRICES_OVERRIDE_START'); ?></span>
                    </label>
                    <label class="seg" title="<?php echo Text::_('COM_ALFA_PRICES_OVERRIDE_FINAL_DESC'); ?>">
                        <input type="radio" name="<?php echo $esc($base); ?>[override_type]" value="final" data-price-override-type <?php echo $overrideOn === 'final' ? 'checked' : ''; ?>>
                        <span><?php echo Text::_('COM_ALFA_PRICES_OVERRIDE_FINAL'); ?></span>
                    </label>
                </div>
                <!-- The sale, typed as an amount or as a percent off the price it
                     replaces, on one line as in the variants grid: the cycle button,
                     right after it the one input it names, then the other figure as
                     text. The two follow each other on every change. Only the amount
                     is posted: the percent is a helper, never stored. The input not
                     typed in is not shown (the row's data-sale-by) and is read-only.
                     The whole block shows only while the discount is on. -->
                <div class="sale-by" data-price-sale<?php echo $overrideOn === '' ? ' hidden' : ''; ?>>
                    <div class="sale-line">
                        <span class="op-cycle sale-by-cycle">
                            <button type="button" data-price-sale-by-cycle
                                    data-label-amount="<?php echo $esc(Text::_('COM_ALFA_PRICES_SALE_BY_AMOUNT')); ?>"
                                    data-label-percent="<?php echo $esc(Text::_('COM_ALFA_PRICES_SALE_BY_PERCENT')); ?>"
                                    title="<?php echo $esc(Text::_('COM_ALFA_PRICES_SALE_BY_AMOUNT')); ?>"><?php echo Text::_('COM_ALFA_PRICES_SALE_BY_AMOUNT'); ?></button>
                        </span>
                        <!-- Posted as typed, to eight places: the save judges it. -->
                        <input type="number" step="<?php echo $storedStep; ?>"
                               name="<?php echo $esc($base); ?>[override_value]" id="<?php echo $esc($idBase . '_override_value'); ?>"
                               value="<?php echo $esc($override); ?>" class="form-control form-control-sm sale-amount"
                               data-price-override placeholder="-" min="0" <?php echo $overrideOn === '' ? 'disabled' : ''; ?>>
                        <input type="number" step="0.01" min="0" max="100" id="<?php echo $esc($idBase . '_sale_percent'); ?>"
                               value="<?php echo $esc($salePercent); ?>" class="form-control form-control-sm sale-percent"
                               aria-label="<?php echo $esc($salePercentLabel); ?>" data-price-sale-percent placeholder="-" readonly>
                        <output class="sale-figure" for="<?php echo $esc($idBase . '_override_value ' . $idBase . '_sale_percent'); ?>"
                                title="<?php echo $esc($salePercentLabel); ?>"<?php echo $salePercentWarns ? ' data-warns' : ''; ?> data-price-sale-figure><?php echo $esc($saleFigure); ?></output>
                    </div>
                    <div class="override-hint" data-price-override-hint <?php echo $overrideHint === '' ? 'hidden' : ''; ?>><?php echo $esc($overrideHint); ?></div>
                    <div class="override-hint" data-price-sale-by-hint hidden><?php echo Text::_('COM_ALFA_PRICES_SALE_BY_PERCENT_HINT'); ?></div>
                    <?php // A sale below zero, more than 100% off: said here, and refused by the save. ?>
                    <div class="override-hint text-danger" data-price-sale-limit <?php echo $salePercent !== '' && (float) $salePercent > 100 ? '' : 'hidden'; ?>><?php echo Text::_('COM_ALFA_PRICES_SALE_LIMIT'); ?></div>
                </div>
            </div>

        </div>

        <div class="price-cluster price-cluster-col" data-caption="<?php echo Text::_('COM_ALFA_PRICES_GROUP_CONDITIONS'); ?>">
            <div class="price-cell">
                <label for="<?php echo $esc($idBase . '_quantity_start'); ?>"><?php echo Text::_('COM_ALFA_PRICES_QTY'); ?></label>
                <div class="range-pair">
                    <input type="number" step="any" min="0" name="<?php echo $esc($base); ?>[quantity_start]" id="<?php echo $esc($idBase . '_quantity_start'); ?>"
                           value="<?php echo $esc($row['quantity_start'] ?? ''); ?>" class="form-control form-control-sm"
                           placeholder="<?php echo Text::_('COM_ALFA_PRICES_QTY_FROM'); ?>">
                    <span aria-hidden="true">-</span>
                    <input type="number" step="any" min="0" name="<?php echo $esc($base); ?>[quantity_end]" id="<?php echo $esc($idBase . '_quantity_end'); ?>"
                           value="<?php echo $esc($row['quantity_end'] ?? ''); ?>" class="form-control form-control-sm"
                           placeholder="<?php echo Text::_('COM_ALFA_PRICES_QTY_TO'); ?>">
                </div>
            </div>
            <div class="price-cell">
                <label for="<?php echo $esc($idBase . '_publish_up'); ?>"><?php echo Text::_('COM_ALFA_PRICES_ACTIVE'); ?></label>
                <div class="range-pair">
                    <?php echo $calendarForm->getField('publish_up')->input; ?>
                    <span aria-hidden="true">&rarr;</span>
                    <?php echo $calendarForm->getField('publish_down')->input; ?>
                </div>
            </div>
        </div>

        <div class="price-cluster price-cluster-col" data-caption="<?php echo Text::_('COM_ALFA_PRICES_GROUP_SCOPE'); ?>">
            <div class="price-inline">
                <label for="<?php echo $esc($idBase . '_currency_id'); ?>"><?php echo Text::_('COM_ALFA_PRICES_CURRENCY'); ?></label>
                <?php echo $selectHtml($base . '[currency_id]', $idBase . '_currency_id', $options['currencies'], $row['currency_id'] ?? 0, Text::_('COM_ALFA_PRICES_ANY')); ?>
            </div>
            <div class="price-inline">
                <label for="<?php echo $esc($idBase . '_country_id'); ?>"><?php echo Text::_('COM_ALFA_PRICES_COUNTRY'); ?></label>
                <?php echo $selectHtml($base . '[country_id]', $idBase . '_country_id', $options['places'], $row['country_id'] ?? 0, Text::_('COM_ALFA_PRICES_ANY')); ?>
                <?php // A row of a place that is not published, or was deleted, keeps its place and is saved as stored; it says so. ?>
                <?php if (!empty($options['placeNotes'][(int) ($row['country_id'] ?? 0)])) : ?>
                    <small class="form-text text-warning" data-price-place-note><?php echo Text::_($options['placeNotes'][(int) ($row['country_id'] ?? 0)]); ?></small>
                <?php endif; ?>
            </div>
            <div class="price-inline">
                <label for="<?php echo $esc($idBase . '_usergroup_id'); ?>" title="<?php echo Text::_('COM_ALFA_PRICES_GROUP_DESC'); ?>"><?php echo Text::_('COM_ALFA_PRICES_GROUP'); ?></label>
                <?php echo $selectHtml($base . '[usergroup_id]', $idBase . '_usergroup_id', $options['usergroups'], $row['usergroup_id'] ?? 0, Text::_('COM_ALFA_PRICES_ANY')); ?>
            </div>
            <div class="price-inline">
                <label for="<?php echo $esc($idBase . '_user_id'); ?>"><?php echo Text::_('COM_ALFA_PRICES_USER'); ?></label>
                <?php // Joomla's fancy select searching the accounts as typed, a page at a time (AccountSearch, users.search),
                      // never every account of the site; it offers the account the row holds, named. A search refused
                      // (the page outlived the session) says why under it (data-alfa-search, com_alfa.prices loads it). ?>
                <joomla-field-fancy-select remote-search data-alfa-search term-key="like" min-term-length="<?php echo AccountSearch::MIN_TERM; ?>"
                                           url="<?php echo $esc(AccountSearch::url()); ?>"
                                           search-placeholder="<?php echo $esc(Text::sprintf('COM_ALFA_PRICES_USER_SEARCH', AccountSearch::MIN_TERM)); ?>">
                    <?php echo $selectHtml($base . '[user_id]', $idBase . '_user_id', $rowUser > 0 ? [$rowUser => $options['users'][$rowUser] ?? Text::sprintf('COM_ALFA_SCOPE_ENTITY_DELETED', $rowUser)] : [], $rowUser, Text::_('COM_ALFA_PRICES_ANY')); ?>
                </joomla-field-fancy-select>
            </div>
        </div>
    </div>
</div>

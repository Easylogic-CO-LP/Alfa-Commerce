<?php

/**
 * THE PRODUCT'S VARIANTS TABLE FITS ITS PANEL AND READS PLAINLY.
 *
 * Findings of the build 55 walk on Product > Prices and variants > Variants:
 *
 *   [V1] the table was 1576px wide in a 1468px panel, so it scrolled sideways on a wide screen. Atum draws a form
 *        control in a table cell at its own width (td .form-control: inline-size auto, about 163px for a text box) and
 *        keeps every heading on one line (.table thead th: nowrap); the columns took fixed shares of the width (w-5,
 *        w-10, w-15) and the quick price edit, the locked notes and the chips never wrapped. In CSS and the table's
 *        head: a box fills its column, headings, chips and locked notes wrap between words (a long heading word with
 *        a hyphen where the language allows it), the quick price edit's three parts (the mode, the amount, the
 *        figures) go under one another where the column is narrow, each kept whole, and no column takes a fixed
 *        share. Nothing is left out; on a narrow screen the table still scrolls in its own box.
 *
 *   [V2] the stock cell is one card (G25): its shape follows the shop's count of enabled locations (one: Available and
 *        Reserved only; several: a row each with the location, the total under a line), each row the button opening
 *        the variant's stock there, a reserved 0 left empty, the lock said once in the heading.
 *   [V3] the row's controls come first and compact (G26): drag, select, default (a house heading, a radio named with
 *        the variant), status (Joomla's published button over the posted field), each a narrow column.
 *   [V4] the price cell in three lines (G28): the mode, the amount as one joined group, the figures.
 *   [V5] Edit and Delete are two named icon buttons in one group that never stacks; the label opens the Edit (G29).
 *
 * Reads files only: nothing is written. Checked in headless Chrome too, with Atum's stylesheets and the real cell
 * layouts (Greek and English, three variants, one and two locations): the table needed 1673px before and fits a
 * 1148px panel after (1280 wide), with every control shown.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variants-table-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The product's variants table fits its panel and reads plainly\n" . str_repeat('=', 70) . "\n";

/** The declarations of the rule whose selector list holds $selector, white space made single, '' when none does. */
$ruleOf = static function (string $css, string $selector): string {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

    foreach (preg_split('/}/', $css) ?: [] as $block) {
        [$selectors, $body] = array_pad(explode('{', $block, 2), 2, '');

        foreach (explode(',', $selectors) as $one) {
            if (trim((string) preg_replace('/\s+/', ' ', $one)) === $selector) {
                return (string) preg_replace('/\s+/', ' ', trim($body));
            }
        }
    }

    return '';
};

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa/';
$media = JPATH_ROOT . '/media/com_alfa/';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$css = $read($media . 'css/admin/combinations.css');
$cssMin = $read($media . 'css/admin/combinations.min.css');
$grid = $read($admin . 'tmpl/item/edit_combinations.php');
$price = $read($admin . 'layouts/combinations/quickprice.php');

if ($css === '' || $grid === '' || $price === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

// ── V1 ──────────────────────────────────────────────────────────────────────
echo "V1 the table fits its panel\n";
$scope = ':where(.alfa-app) .combinations';
$check('[V1] a box fills its column, down to a width a code or figure reads in', $ruleOf($css, $scope . ' td > input.form-control'), 'display: block; inline-size: 100%; min-inline-size: 5.5rem;');
$check('[V1] the name box too', str_contains($ruleOf($css, $scope . ' .variant-name input.form-control'), 'min-width: 5.5rem;'), true);
$check('[V1] headings wrap, a long word with a hyphen', str_contains($ruleOf($css, $scope . ' thead th'), 'white-space: normal; hyphens: auto;'), true);
$check('[V1] chips and locked notes wrap', [$ruleOf($css, $scope . ' td .chip'), $ruleOf($css, $scope . ' td .quick-adjust.is-locked')], ['white-space: normal;', 'white-space: normal;']);
$check('[V1] the after discounts label may wrap, its figure not', [str_contains($ruleOf($css, $scope . ' .quick-after'), 'flex: 0 1 auto;'), str_contains($ruleOf($css, $scope . ' .quick-after'), 'nowrap'), str_contains($ruleOf($css, $scope . ' .quick-after-value'), 'white-space: nowrap;')], [true, false, true]);
preg_match('/<table class="table table-sm align-middle mb-0 combinations">.*?<\/thead>/s', $grid, $head);
$check('[V1] no column of the table takes a fixed share of its width', isset($head[0]) ? preg_match_all('/class="[^"]*\bw-(5|10|15|20|25)\b/', $head[0]) : -1, 0);
$check('[V1] the table still scrolls in its own box on a narrow screen', str_contains($grid, "<div class=\"table-responsive\">\n                            <table class=\"table table-sm align-middle mb-0 combinations\">"), true);
$check('[V1] the minified stylesheet has the rules', str_contains($cssMin, '.combinations td>input.form-control{display:block;inline-size:100%;min-inline-size:5.5rem}') || str_contains($cssMin, '.combinations td > input.form-control{display:block;inline-size:100%;min-inline-size:5.5rem}'), true);

$stock = $read($admin . 'layouts/combinations/quickstock.php');
$variant = $read($admin . 'layouts/combinations/variant.php');
$window = $read($admin . 'tmpl/item/stock_variants.php');
$js = $read($media . 'js/admin/combinations.js');

// ── V2 ──────────────────────────────────────────────────────────────────────
echo "\nV2 the stock card\n";
$check('[V2] the card\'s shape follows the shop\'s count of enabled locations, not the row', str_contains($stock, '$single = \\count($enabledLocationIds) <= 1;'), true);
$check('[V2] the product form\'s grid shows the card for every tracked variant (a box only in the stock window)', str_contains($stock, '$gridLocationId = $tracksStock && !$openEdit'), true);
$check('[V2] several locations: Location, Available, Reserved heading, a row each, the total', [str_contains($stock, "Text::_('COM_ALFA_COMBI_STOCK_CARD_LOCATION')"), str_contains($stock, "Text::_('COM_ALFA_COMBI_STOCK_CARD_AVAILABLE')"), str_contains($stock, "Text::_('COM_ALFA_COMBI_STOCK_CARD_RESERVED')"), str_contains($stock, "Text::_('COM_ALFA_COMBI_STOCK_CARD_TOTAL')")], [true, true, true, true]);
$check('[V2] one location: no location named, one row', str_contains($stock, "\$places = [['id' => \$enabledLocationIds[0] ?? 0, 'title' => '', 'available' => \$totalAvailable, 'reserved' => \$totalReserved]];"), true);
$check('[V2] a row is a button opening the variant\'s stock at its location, named whole for a screen reader', str_contains($stock, "' type=\"button\" data-open-edit data-open-tab=\"combo-logistics\"' . (\$place['id'] > 0 ? ' data-open-location=\"'") && str_contains($stock, "'COM_ALFA_COMBI_STOCK_CARD_OPEN'"), true);
$check('[V2] a reserved 0 is left empty', str_contains($stock, '<span class="stock-card-reserved"><?php echo $esc($reservedText($place[\'reserved\'])); ?></span>'), true);
$check('[V2] no tip repeating the figures; a long name has its whole name in its tip', [str_contains($stock, 'implode(\' - \', $parts)'), str_contains($stock, '<span class="stock-card-name" title="<?php echo $esc($place[\'title\']); ?>">')], [false, true]);
$check('[V2] a grid of three columns (two for one location) in native CSS, figures aligned', [$ruleOf($css, $scope . ' .stock-card.is-single'), str_contains($ruleOf($css, $scope . ' .stock-card'), 'grid-template-columns: minmax(3.5rem, 1fr) auto auto;'), str_contains($ruleOf($css, $scope . ' .stock-card'), 'font-variant-numeric: tabular-nums;'), str_contains($ruleOf($css, $scope . ' .stock-card-row'), 'grid-template-columns: subgrid;')], ['grid-template-columns: auto auto;', true, true, true]);
$check('[V2] a long name ends in an ellipsis; hover shows on a row, focus as the template\'s ring', [str_contains($ruleOf($css, $scope . ' .stock-card-name'), 'text-overflow: ellipsis;'), $ruleOf($css, $scope . ' button.stock-card-row:hover') !== '', str_contains($ruleOf($css, $scope . ' button.stock-card-row:focus-visible'), 'box-shadow: var(--combi-focus);')], [true, true, true]);
$check('[V2] the lock and where stock is changed, once in the column heading', substr_count($grid, "Text::_('COM_ALFA_ITEM_COMBINATIONS_STOCK_LOCKED_DESC')") === 2 && !str_contains($stock, 'COM_ALFA_ITEM_COMBINATIONS_STOCK_LOCKED_DESC'), true);
$check('[V2] the stock window says it in its heading when a row has a card', str_contains($window, "Text::_('COM_ALFA_STOCK_WINDOW_CELL_LOCKED_DESC')") && str_contains($window, '$heldElsewhere'), true);
$check('[V2] the old summary and its links are gone', [str_contains($stock, 'stock-places'), str_contains($css, '.stock-place')], [false, false]);

// ── V3 ──────────────────────────────────────────────────────────────────────
echo "\nV3 the row's controls first, compact\n";
preg_match_all('/<th class="([^"]*)"(?: title="<\?php echo \$this->escape\(Text::_\(\'(\w+)\'\)\); \?>")?/', $head[0] ?? '', $ths, PREG_SET_ORDER);
$check('[V3] drag, select, default, status first, each a narrow control column', array_map(static fn (array $th): string => trim($th[1] . ' ' . ($th[2] ?? '')), array_slice($ths, 0, 4)), ['w-1', 'combi-control', 'combi-control COM_ALFA_COMBI_DEFAULT_HEADING', 'combi-control JSTATUS']);
$check('[V3] the default heading is the house, the status heading Joomla\'s published icon, each with its words hidden for a screen reader', str_contains($head[0] ?? '', '<span class="icon-home" aria-hidden="true"></span>') && str_contains($head[0] ?? '', '<span class="icon-publish" aria-hidden="true"></span>') && substr_count($head[0] ?? '', 'class="visually-hidden"') >= 2 && !str_contains($head[0] ?? '', 'icon-star'), true);
$check('[V3] the default stays a radio, named with the variant', str_contains($grid, "aria-label=\"<?php echo \$this->escape(Text::sprintf('COM_ALFA_COMBI_DEFAULT_RADIO', \$combination->label)); ?>\""), true);
$check('[V3] the state is Joomla\'s published button over a field the row posts, not a checkbox', [str_contains($grid, 'name="<?php echo $base; ?>[state]" value="<?php echo $published ? \'1\' : \'0\'; ?>" data-published-value'), str_contains($grid, 'class="tbody-icon" data-published-toggle aria-pressed='), str_contains($grid, 'type="checkbox" class="form-check-input" name="<?php echo $base; ?>[state]"')], [true, true, false]);
$check('[V3] the script turns it, and the bulk menu sets it, through one function that tells the form', str_contains($js, "setRowState(stateToggle.closest('tr'), stateToggle.getAttribute('aria-pressed') !== 'true');") && str_contains($js, "setRowState(row, bulkState.dataset.bulkState === '1');") && str_contains($js, "field.dispatchEvent(new Event('change', { bubbles: true }));"), true);
$check('[V3] the control columns are narrow', $ruleOf($css, $scope . ' .combi-control'), 'inline-size: 2.5rem; padding-inline: 0.25rem; text-align: center;');

// ── V4 ──────────────────────────────────────────────────────────────────────
echo "\nV4 the price cell in three lines\n";
$check('[V4] the mode, then the amount as one group, then the figures', [substr_count($price, '<span class="quick-part is-group">'), substr_count($price, '<span class="quick-part">')], [1, 1]);
$check('[V4] the lines stack, each the cell\'s width', $ruleOf($css, $scope . ' .quick-adjust:not(.is-locked)'), 'flex-direction: column; align-items: stretch; row-gap: 0.25rem;');
$check('[V4] the group is joined, with no gap where a part does not apply', [$ruleOf($css, $scope . ' .quick-part.is-group'), $ruleOf($css, $scope . ' .quick-part.is-group > [hidden] + .form-control') !== ''], ['gap: 0;', true]);
$check('[V4] the boxes take the rest of their line', $ruleOf($css, $scope . ' .quick-adjust .quick-value'), 'inline-size: 5.5rem; min-inline-size: 4rem; flex: 1 1 5.5rem;');

// ── V5 ──────────────────────────────────────────────────────────────────────
echo "\nV5 the row's buttons\n";
$check('[V5] Edit and Delete are icons, named and tipped with the variant', str_contains($grid, "aria-label=\"<?php echo \$this->escape(\$editName); ?>\" title=\"<?php echo \$this->escape(\$editName); ?>\"") && str_contains($grid, "aria-label=\"<?php echo \$this->escape(\$deleteName); ?>\" title=\"<?php echo \$this->escape(\$deleteName); ?>\"") && !str_contains($grid, "<span class=\"icon-edit\" aria-hidden=\"true\"></span> <?php echo Text::_('JACTION_EDIT'); ?>"), true);
$check('[V5] one group with a gap that never stacks', $ruleOf($css, $scope . ' .combi-row-actions'), 'display: inline-flex; flex-wrap: nowrap; gap: 0.25rem;');
$check('[V5] the label opens the row\'s Edit window, one window trigger a row kept', str_contains($variant, '<button type="button" class="variant-label variant-open" data-open-edit>') && !str_contains($variant, 'data-studio-open') && str_contains($grid, "'badge' => false, 'open' => true]"), true);

echo "\nvariants table: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

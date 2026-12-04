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
 * Reads files only: nothing is written. Checked in headless Chrome too, with Atum's stylesheets and the real cell
 * layouts (Greek, three variants, two and three locations): the table needed 1673px before and fits a 1148px panel
 * after (1280 wide), with every control shown.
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
$check('[V1] the quick price edit wraps its parts', $ruleOf($css, $scope . ' .quick-adjust:not(.is-locked)'), 'flex-wrap: wrap; row-gap: 0.25rem;');
$check('[V1] each part stays whole', $ruleOf($css, $scope . ' .quick-part'), 'display: inline-flex; align-items: stretch; gap: 0.25rem;');
$check('[V1] the value box is as wide as the final price box', $ruleOf($css, $scope . ' .quick-adjust .quick-value'), 'inline-size: 5.5rem; flex: 0 0 auto;');
$check('[V1] the after discounts label may wrap, its figure not', [str_contains($ruleOf($css, $scope . ' .quick-after'), 'flex: 0 1 auto;'), str_contains($ruleOf($css, $scope . ' .quick-after'), 'nowrap'), str_contains($ruleOf($css, $scope . ' .quick-after-value'), 'white-space: nowrap;')], [true, false, true]);
$check('[V1] the price cell holds two parts: the amount, the figures', substr_count($price, '<span class="quick-part">'), 2);
$check('[V1] its value box is named for its width', str_contains($price, 'class="form-control form-control-sm quick-value" data-quick-value'), true);
preg_match('/<table class="table table-sm align-middle mb-0 combinations">.*?<\/thead>/s', $grid, $head);
$check('[V1] no column of the table takes a fixed share of its width', isset($head[0]) ? preg_match_all('/class="[^"]*\bw-(5|10|15|20|25)\b/', $head[0]) : -1, 0);
$check('[V1] the table still scrolls in its own box on a narrow screen', str_contains($grid, "<div class=\"table-responsive\">\n                            <table class=\"table table-sm align-middle mb-0 combinations\">"), true);
$check('[V1] the minified stylesheet has the rules', str_contains($cssMin, '.combinations td>input.form-control{display:block;inline-size:100%;min-inline-size:5.5rem}') || str_contains($cssMin, '.combinations td > input.form-control{display:block;inline-size:100%;min-inline-size:5.5rem}'), true);

echo "\nvariants table: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

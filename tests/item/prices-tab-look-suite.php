<?php

/**
 * THE PRODUCT'S PRICES AND VARIANTS TAB READS AS ONE FORM.
 *
 * Findings of the build 55 walk on the Prices and variants tab of a product:
 *
 *   [P1] the User select of a price row's Applies to column (Joomla's fancy select, choices.js) was taller than the
 *        Currency, Country and Customer group selects beside it, in a larger font, its clear button against the name.
 *        It takes their small select's look in CSS: the same border, corners, padding and font size, one line high,
 *        the name stopping before the clear button.
 *   [P2] a figure the tab works out and shows as text (After discounts, the other end of a sale, the price a sale is
 *        taken off, the share it takes, the variants table's after-discounts figure) was written with a dot, 11.16
 *        beside a final price of 12,40. It is written as the shop writes the row currency's amounts, its decimal and
 *        thousands separators (Currency::format()), drawn on the server and worked out live alike; an input keeps the
 *        dot it posts.
 *
 * Reads files only: nothing is written. Checked in headless Chrome too, with Atum's stylesheets: the fancy select is
 * as high as the small select beside it (29.2 px), in its font size (12.8 px), with its corners, and a long name stops
 * 12 px before the clear button, at 1280 and 500 wide. The live writer gives what PHP's number_format() gives:
 * 11,16, 1.234,50, 1.234.567,89, -12,40, 0,00 for -0.001, 12 with no decimals, and 11.16 where the currency writes a dot.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/prices-tab-look-suite.php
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

echo "The product's prices and variants tab reads as one form\n" . str_repeat('=', 70) . "\n";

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

$media = JPATH_ROOT . '/media/com_alfa/';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$prices = $read($media . 'css/admin/prices.css');
$pricesMin = $read($media . 'css/admin/prices.min.css');
$row = $read(JPATH_ADMINISTRATOR . '/components/com_alfa/layouts/prices/row.php');
$field = $read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Field/AlfapricesField.php');
$pricesJs = $read($media . 'js/admin/prices.js');
$gridJs = $read($media . 'js/admin/combinations.js');

if ($prices === '' || $row === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

// ── P1 ──────────────────────────────────────────────────────────────────────
echo "P1 the User select\n";
$scope = ':where(.alfa-app) .prices .price-inline';
// The fancy select's own attributes, each a word of its own: never read by the attribute beside it.
preg_match('~<joomla-field-fancy-select\b([^>]*)>~', $row, $userSelect);
$check('[P1] the row\'s User select is Joomla\'s fancy select searching as typed', preg_match('~(?<![\w-])remote-search(?![\w-])~', $userSelect[1] ?? ''), 1);
$check('[P1] it takes the same place in the row as the selects beside it', $ruleOf($prices, $scope . ' > joomla-field-fancy-select') !== '' && $ruleOf($prices, $scope . ' > joomla-field-fancy-select') === $ruleOf($prices, $scope . ' .form-select'), true);
$check('[P1] the box has the small select\'s border, corners and font size', $ruleOf($prices, $scope . ' .choices'), 'margin-bottom: 0; border: var(--border-width, 1px) solid var(--input-border-color, #ced4da); border-radius: var(--border-radius-sm, 0.2rem); font-size: 0.8rem;');
$check('[P1] its inner box the small select\'s padding and one line\'s height', $ruleOf($prices, $scope . ' .choices .choices__inner'), 'min-block-size: 0; padding: 0.25rem 3rem 0.25rem 0.5rem; border-radius: 0; font-size: 0.8rem; line-height: 1.5;');
$check('[P1] the chosen name is a block that stops before the clear button', str_contains($ruleOf($prices, $scope . ' .choices .choices__list--single'), 'display: block; padding: 0; padding-inline-end: 1.5rem;'), true);
$check('[P1] a long name ends in an ellipsis', $ruleOf($prices, $scope . ' .choices[data-type*="select-one"] .choices__list--single .choices__item'), 'display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;');
$check('[P1] the clear button is sized to the text, clear of the arrow', $ruleOf($prices, $scope . ' .choices[data-type*="select-one"] .choices__button_joomla'), 'inline-size: 1rem; block-size: 1rem; margin-block-start: -0.5rem; margin-inline-end: 2.75rem;');
$check('[P1] the minified stylesheet has the rules', str_contains($pricesMin, '.price-inline .choices .choices__inner{min-block-size:0;padding:0.25rem 3rem 0.25rem 0.5rem'), true);

// ── P2 ──────────────────────────────────────────────────────────────────────
echo "\nP2 figures in the shop's number format\n";
$check('[P2] the preview names the row currency\'s separators', str_contains($field, "...self::figureFormat(currency: \$rowCurrency),")
    && str_contains($field, "return ['decimalSeparator' => \$currency->getDecimalSeparator(), 'thousandSeparator' => \$currency->getThousandSeparator()];"), true);
$check('[P2] a product not saved yet has them too (the shop\'s default currency\'s)', str_contains($field, "+ self::figureFormat(currency: null);"), true);
$check('[P2] the row writes its text figures with them', str_contains($row, '$figure = static fn (float $amount, int $places): string => number_format($amount, $places, $decimalSeparator, $thousandSeparator);'), true);
preg_match('/\$discountedValue = match \(\$overrideOn\) \{(.*?)\};/s', $row, $after);
$check('[P2] After discounts is one of them', isset($after[1]) && substr_count($after[1], '$figure(') === 3 && !str_contains($after[1], '$money('), true);
$check('[P2] the sale\'s other end and the price it is taken off too', substr_count($row, "' . \$figure((float) \$override") === 2 && str_contains($row, "Text::sprintf('COM_ALFA_PRICES_SALE_PERCENT_OF', \$figure(\$replaced, \$decimals))"), true);
$check('[P2] the share a sale takes too', str_contains($row, "'= ' . str_replace('.', \$decimalSeparator, \$salePercent) . '%'"), true);
$check('[P2] an input keeps the dot it posts', str_contains($row, "\$finalValue = (\$taxKnown && \$mode === 'price' && \$value !== '') ? \$money("), true);
$check('[P2] the row hands them to the script', str_contains($row, 'data-decimal-separator="<?php echo $esc($decimalSeparator); ?>" data-thousand-separator="<?php echo $esc($thousandSeparator); ?>"'), true);
$check('[P2] the script reads them, and a changed currency\'s preview brings its own', str_contains($pricesJs, "dsep: row.dataset.decimalSeparator ?? '.',")
    && str_contains($pricesJs, 'row.dataset.decimalSeparator = preview.decimalSeparator;'), true);
preg_match_all('/\.textContent\s*=([^;]*);/', $pricesJs, $writes);
$dotted = array_filter($writes[1], static fn (string $write): bool => str_contains(str_replace(".toFixed(2))).replace('.', c.dsep)", '', $write), 'toFixed('));
$check('[P2] no live figure is written with toFixed()\'s dot', array_values($dotted), []);
$check('[P2] the variants table\'s after-discounts figure too', str_contains($gridJs, 'value.textContent = quickFigure(figure);') && str_contains($gridJs, "(QUICK_COEF.decimalSeparator ?? '.')"), true);
$check('[P2] the minified scripts have the change', str_contains($read($media . 'js/admin/prices.min.js'), 'decimalSeparator') && str_contains($read($media . 'js/admin/combinations.min.js'), 'decimalSeparator'), true);

echo "\nprices tab look: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

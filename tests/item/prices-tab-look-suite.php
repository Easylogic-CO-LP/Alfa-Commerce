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
 *
 * Reads files only: nothing is written. Checked in headless Chrome too, with Atum's stylesheets: the fancy select is
 * as high as the small select beside it (29.2 px), in its font size (12.8 px), with its corners, and a long name stops
 * 12 px before the clear button, at 1280 and 500 wide.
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

if ($prices === '' || $row === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

// ── P1 ──────────────────────────────────────────────────────────────────────
echo "P1 the User select\n";
$scope = ':where(.alfa-app) .prices .price-inline';
$check('[P1] the row\'s User select is Joomla\'s fancy select', str_contains($row, '<joomla-field-fancy-select remote-search'), true);
$check('[P1] it takes the same place in the row as the selects beside it', $ruleOf($prices, $scope . ' > joomla-field-fancy-select') !== '' && $ruleOf($prices, $scope . ' > joomla-field-fancy-select') === $ruleOf($prices, $scope . ' .form-select'), true);
$check('[P1] the box has the small select\'s border, corners and font size', $ruleOf($prices, $scope . ' .choices'), 'margin-bottom: 0; border: var(--border-width, 1px) solid var(--input-border-color, #ced4da); border-radius: var(--border-radius-sm, 0.2rem); font-size: 0.8rem;');
$check('[P1] its inner box the small select\'s padding and one line\'s height', $ruleOf($prices, $scope . ' .choices .choices__inner'), 'min-block-size: 0; padding: 0.25rem 3rem 0.25rem 0.5rem; border-radius: 0; font-size: 0.8rem; line-height: 1.5;');
$check('[P1] the chosen name is a block that stops before the clear button', str_contains($ruleOf($prices, $scope . ' .choices .choices__list--single'), 'display: block; padding: 0; padding-inline-end: 1.5rem;'), true);
$check('[P1] a long name ends in an ellipsis', $ruleOf($prices, $scope . ' .choices[data-type*="select-one"] .choices__list--single .choices__item'), 'display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;');
$check('[P1] the clear button is sized to the text, clear of the arrow', $ruleOf($prices, $scope . ' .choices[data-type*="select-one"] .choices__button_joomla'), 'inline-size: 1rem; block-size: 1rem; margin-block-start: -0.5rem; margin-inline-end: 2.75rem;');
$check('[P1] the minified stylesheet has the rules', str_contains($pricesMin, '.price-inline .choices .choices__inner{min-block-size:0;padding:0.25rem 3rem 0.25rem 0.5rem'), true);

echo "\nprices tab look: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

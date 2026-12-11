<?php

/**
 * A PAYMENT OR SHIPPING METHOD'S DESCRIPTION IN THE CART STARTS UNDER ITS TITLE, NOT UNDER ITS RADIO.
 *
 * The cart's choices drew each method as a radio, its label and a paragraph one after the other in a plain block, so a
 * description began at the radio's left edge, under it. Each method is now a two-column grid in CSS only: the radio in
 * a column of its own, the label, the description and what the method's plugin adds in the second, under the title,
 * as the product page's methods block reads. The label stays the radio's click target.
 *
 *   [M1] the payment and the shipping choices draw each method as a .cart-method row, its description a
 *        .cart-method-desc paragraph after the label, printed as every place prints a method's description
 *        (ProductMethods::descriptionHtml()), the label still for the radio.
 *   [M2] the row is a grid of two columns, the radio alone in the first and everything else in the second, on the
 *        title's first line; the description is sized as the product page's.
 *   [M3] the minified stylesheet the cart loads has the rules.
 *
 * Reads files only: nothing is written. Checked in headless Chrome too, with no template: the description's left edge
 * is the label's at 1280 and 500 wide, below the label, and a click on the label checks the radio.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/method-rows-suite.php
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

echo "A method's description in the cart starts under its title\n" . str_repeat('=', 70) . "\n";

/** The declarations of the rule whose selector list holds $selector, '' when none does. */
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

$tmpl = JPATH_SITE . '/components/com_alfa/tmpl/cart/';

foreach (['payment' => '$payment', 'shipment' => '$shipment'] as $kind => $var) {
    $source = is_file($tmpl . "default_select_{$kind}.php") ? (string) preg_replace('/\s+/', ' ', (string) file_get_contents($tmpl . "default_select_{$kind}.php")) : '';
    $check("[M1] the {$kind} choice draws each method as a row", str_contains($source, '?> <div class="cart-method"> <input type="radio" required id="' . $kind . '_method_<?php echo ' . $var . '->id; ?>"'), true);
    $check("[M1] its label is still for the radio", str_contains($source, '<label for="' . $kind . '_method_<?php echo ' . $var . '->id; ?>">'), true);
    // The description as every place prints it beside a method's title (ProductMethods::descriptionHtml(): escaped, its
    // line breaks kept), in the row's description paragraph.
    $check("[M1] its description is the row's description paragraph, as every place prints it", [
        str_contains($source, '<?php $description = ProductMethods::descriptionHtml(' . $var . '); ?>'),
        str_contains($source, '<?php if ($description !== \'\') : ?><p class="cart-method-desc"><?php echo $description; ?></p><?php endif; ?>'),
    ], [true, true]);
}

$css = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/css/site/cart.css');
$check('[M2] the row is a grid: the radio\'s column, then the rest', $ruleOf($css, ':where(.alfa-app) .cart-method'), 'display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 0.5em; align-items: baseline;');
$check('[M2] everything but the radio is in the second column, under the title', $ruleOf($css, ':where(.alfa-app) .cart-method > :not(input[type="radio"])'), 'grid-column: 2;');
$check('[M2] the description is sized as the product page\'s', $ruleOf($css, ':where(.alfa-app) .cart-method-desc'), 'margin: 0.25rem 0 0; font-size: 0.875rem;');
$item = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/css/site/item.css');
$check('[M2] (the product page\'s, for comparison)', $ruleOf($item, ':where(.alfa-app) :where(.method-item-description)'), 'margin: 0.25rem 0 0; font-size: 0.875rem;');

$min = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/css/site/cart.min.css');
$check('[M3] the minified stylesheet has the row\'s grid', str_contains($min, '.cart-method{display:grid;grid-template-columns:auto minmax(0,1fr)'), true);
$check('[M3] and the second column', str_contains($min, '.cart-method>:not(input[type="radio"]){grid-column:2}'), true);

echo "\nmethod rows: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

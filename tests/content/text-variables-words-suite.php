<?php

/**
 * WHAT THE SHOP'S CODES DRAW OUTSIDE A PRODUCT'S PAGE, SAID AS THE CODE DOES IT.
 *
 * TextVariables' class docblock said that in a text of any other context (an article, a category's description) the
 * codes name no product and print nothing. The code draws {apayment} and {ashipping} there all the same: the methods
 * that apply to every product and to the visitor (ProductMethods::of() without a product). The docblock now says so;
 * the behaviour is as it was.
 *
 *   [TW1] ★ the docblock: {afield} and {aproduct} print nothing outside a product's page, {apayment} and {ashipping}
 *         draw the methods that apply to every product, with an example; the old sentence is gone.
 *   [TW2] the code it describes: the page's product only in the context of a product's page, the methods read with
 *         that product or none, a field or a detail drawn only for a product; ProductMethods says the same of a text of
 *         no product.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/text-variables-words-suite.php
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

echo "What the shop's codes draw outside a product's page, said as the code does it\n" . str_repeat('=', 70) . "\n";

$site = JPATH_SITE . '/components/com_alfa/src';
$variables = (string) @file_get_contents($site . '/Service/Content/TextVariables.php');
$methods = (string) @file_get_contents($site . '/Service/Catalog/ProductMethods.php');

if ($variables === '' || $methods === '') {
    fwrite(STDERR, "The component's site files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

$class = substr($variables, 0, (int) strpos($variables, 'final class TextVariables'));
$words = (string) preg_replace('/\s*\n\s*\*\s*/', ' ', $class);

echo "TW1 the docblock\n";
$check('[TW1] ★ the old sentence, every code printing nothing outside a product\'s page, is gone', str_contains($words, 'these codes name no product and print nothing'), false);
$check('[TW1] ★ {afield} and {aproduct} print nothing there, {apayment} and {ashipping} draw the methods that apply to every product', [
    str_contains($words, 'there is no product: {afield} and {aproduct} print nothing, and {apayment} and {ashipping} draw the methods that apply to every product and to the visitor'),
    str_contains($words, '({@see ProductMethods::of()} without a product)'),
], [true, true]);
$check('[TW1] with an example of each', str_contains($words, 'An article with {ashipping show=label} lists the names of the shipping methods every product can use; the same article with {afield 3} shows nothing there.'), true);

echo "\nTW2 the code it describes\n";
$check('[TW2] the page\'s product only on a product\'s page; the methods read with it, or with none', [
    str_contains($variables, '$page = $context === self::PRODUCT_CONTEXT ? PageProduct::get() : null;'),
    str_contains($variables, "'shipment' => isset(\$methods[TextTokens::SHIPPING]) ? ProductMethods::of(kind: ProductMethods::SHIPMENT, item: \$page) : [],"),
    (bool) preg_match('/private static function productData\(TextToken \$token, array \$read\): string\s*\{\s*\$itemId = \(int\) \$read\[\'page\'\];\s*if \(\$itemId <= 0\) \{\s*return \'\';/', $variables),
], [true, true, true]);
$check('[TW2] ProductMethods says the same of a text of no product', str_contains((string) preg_replace('/\s*\n\s*\*\s*/', ' ', $methods), 'In any other text, which names no product: the methods that apply to every product and to the visitor'), true);

echo "\ntext variables words: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

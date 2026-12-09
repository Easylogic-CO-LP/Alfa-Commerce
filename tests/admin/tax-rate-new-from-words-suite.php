<?php

/**
 * THE TAX RATE'S HELP SAYS HOW A RATE IS TYPED, AND COUNTED FROM SAYS WHICH PRODUCTS HAVE NO DAY TO COUNT FROM.
 *
 * The tax form's Value and Name showed no help: their words were empty in the administrator's file (the site's file
 * had Value's). Counted from (Options, General, Products) ended in a sentence that said nothing ("A product made before the day
 * it was made was kept ..."); the code counts a product without the day stored (NewProducts::date()) as new only with
 * its own choice or its own date.
 *
 *   [W1] ★ the tax rate's help is in the administrator's file, says that a rate is typed as the number alone, without
 *        the % sign, in general words with no example, and the site's file keeps no copy of it: the tax form is read
 *        on the administrator's screens only, which load the administrator's file.
 *   [W2] ★ Counted from says that a product with no such day stored is new only when its New label is Yes or it has
 *        a New until date; the garbled sentence is gone.
 *   [W3] Counted from says it in general words: no example, no date, no number of days.
 *   [W4] NewProducts says the same of a product with no day stored.
 *   [W5] ★ the tax's Name has its help (it was empty): what the name is for and where it shows, beside a product's
 *        prices and on an order's invoices and other documents.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/tax-rate-new-from-words-suite.php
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

echo "The tax rate's help and Counted from say what the code does\n" . str_repeat('=', 70) . "\n";

/** The first of the files that is there, read as Joomla reads a language file; [] when none is. */
$words = static function (array $paths): array {
    foreach ($paths as $path) {
        if (is_file($path)) {
            return (array) (parse_ini_file($path, false, INI_SCANNER_RAW) ?: []);
        }
    }

    return [];
};
$admin = $words([JPATH_ADMINISTRATOR . '/components/com_alfa/languages/en-GB/com_alfa.ini', JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini']);
$site = $words([JPATH_SITE . '/language/en-GB/com_alfa.ini', JPATH_SITE . '/components/com_alfa/languages/en-GB/com_alfa.ini']);
$newProducts = (string) @file_get_contents(JPATH_SITE . '/components/com_alfa/src/Service/Catalog/NewProducts.php');

if ($admin === [] || $site === [] || $newProducts === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

echo "W1 the tax rate's help\n";
$tax = (string) ($admin['COM_ALFA_FORM_DESC_TAX_VALUE'] ?? '');
$check(
    '[W1] ★ the administrator\'s file has it, and it says a rate is typed as the number alone, with no example',
    [$tax !== '', str_contains($tax, 'typed as the number alone, without the % sign'), (bool) preg_match('/\\d\\s*%|example|e\\.g\\./i', $tax)],
    [true, true, false],
);
$check('[W1] ★ the site\'s file keeps no copy of it', array_key_exists('COM_ALFA_FORM_DESC_TAX_VALUE', $site), false);

echo "\nW2 Counted from\n";
$from = (string) ($admin['COM_ALFA_CONFIG_NEW_PRODUCT_FROM_DESC'] ?? '');
$check(
    '[W2] ★ a product with no such day stored is new only with its New label Yes or a New until date; the garbled sentence is gone',
    [
        str_ends_with($from, ' A product with no such day is new only by its New label or a New until date.'),
        str_contains($from, 'was kept'),
    ],
    [true, false],
);
$check(
    '[W3] it says it in general words: no example, no date, no number of days',
    (bool) preg_match('/example|e\\.g\\.|\\b(march|april)\\b|\\b\\d+ days\\b/i', $from),
    false,
);

echo "\nW4 the code says the same\n";
$check(
    '[W4] NewProducts: a product with no day stored has no date, and is new only by its choice or a date of its own',
    [
        (bool) preg_match('/A product with no day stored to count from \(no day it was made, and, counted from the day it was published, no\s+\* publish-up date either\) has no date, and is new only when it chose to be or has a date of its own\./', $newProducts),
        str_contains($newProducts, 'began to be kept'),
    ],
    [true, false],
);

echo "\nW5 the tax's name\n";
$name = (string) ($admin['COM_ALFA_FORM_DESC_TAX_NAME'] ?? '');
$check(
    '[W5] ★ the tax\'s Name has its help: its name in each language, shown with a product\'s prices and on an order\'s documents',
    [$name !== '', str_contains($name, 'in each language'), str_contains($name, 'shown with a product\'s prices'), str_contains($name, 'invoices and other documents')],
    [true, true, true, true],
);

echo "\ntax rate and counted from words: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

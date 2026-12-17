<?php

/**
 * A STOREFRONT PRODUCT LIST WITH NO PRODUCTS SAYS SO, NEVER "1 - 0 / 0 ITEMS".
 *
 * Joomla's pagination layout (joomla.pagination.links) prints the counter of a range whatever the total, so a list with
 * no products showed "1 - 0 / 0 items" above and under it (seen on an Items menu item whose discount preset matches
 * nothing). The products list now prints its pagination only when it has products, and its own sentence for none
 * otherwise, the one the results region is named by.
 *
 *   [E1] Joomla's layout prints the counter for a total of 0 (the cause; if Joomla stops doing so, this says it).
 *   [E2] the products list prints its two pagination footers only when it has products.
 *   [E3] with none it prints the list's sentence for none (JGLOBAL_NO_MATCHING_RESULTS), the one its results region
 *        is named by (Items HtmlView), styled as the list's notices.
 *   [E4] no other storefront list prints Joomla's list footer unguarded.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/empty-list-counter-suite.php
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

echo "A storefront product list with no products says so\n" . str_repeat('=', 70) . "\n";

$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$core = $read(JPATH_ROOT . '/layouts/joomla/pagination/links.php');
$template = $read(JPATH_SITE . '/components/com_alfa/tmpl/items/default.php');
$view = $read(JPATH_SITE . '/components/com_alfa/src/View/Items/HtmlView.php');
$styles = $read(JPATH_ROOT . '/media/com_alfa/css/site/list.css');

if ($template === '' || $view === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

$check('[E1] Joomla\'s layout prints the range counter with no test of the total', str_contains($core, "Text::sprintf('JLIB_HTML_PAGINATION_NUMBERS', \$first, \$last, \$total)") && !str_contains($core, '$total > 0'), true);

preg_match_all('/getListFooter\(\)/', $template, $footers);
$check('[E2] the products list has its two footers', \count($footers[0]), 2);
$check('[E2] the footer above the list prints only with products (else the sentence for none)', (bool) preg_match('/if \(\(int\) \$this->pagination->total === 0\) : \?>\s*<p class="list-empty" data-list-empty><\?php echo Text::_\(\'JGLOBAL_NO_MATCHING_RESULTS\'\); \?><\/p>\s*<\?php else : \?>\s*<\?php echo \$this->pagination->getListFooter\(\); \?>\s*<\?php endif; \?>/', $template), true);
$check('[E2] the footer under the list prints only with products', (bool) preg_match('/if \(\(int\) \$this->pagination->total > 0\) : \?>\s*<\?php echo \$this->pagination->getListFooter\(\); \?>\s*<\?php endif; \?>\s*<\/section>/', $template), true);
$check('[E3] the sentence for none is the one the results region is named by', str_contains($view, "\$this->resultsCounter = Text::_('JGLOBAL_NO_MATCHING_RESULTS');"), true);
$check('[E3] it is spaced as the list\'s notices', str_contains($styles, ':where(.alfa-app) .list-empty {'), true);

$unguarded = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(JPATH_SITE . '/components/com_alfa/tmpl', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php' || $file->getPathname() === JPATH_SITE . '/components/com_alfa/tmpl/items/default.php') {
        continue;
    }

    if (str_contains((string) file_get_contents($file->getPathname()), 'getListFooter()')) {
        $unguarded[] = basename(\dirname($file->getPathname())) . '/' . $file->getFilename();
    }
}

$check('[E4] no other storefront list prints Joomla\'s list footer', $unguarded, []);

echo "\nempty list counter: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * AN EDIT SCREEN'S LAST BUTTON IS CANCEL ON A NEW RECORD AND CLOSE ON AN EXISTING ONE, ON EVERY SCREEN, FROM ONE PLACE.
 *
 * Joomla's rule, which its own screens and the product's follow: Cancel while nothing is saved, Close once the record
 * exists. Payment method 1, shipping method 82 and category 337 said Cancel on an existing record; the product said
 * Close even on a new one. Each screen chose its own words; now one helper (Toolbar\CloseButton) chooses them.
 *
 *   [E1] ★ the helper: Cancel for a new record, Close for an existing one, as the button it adds.
 *   [E2] ★ no view of the component names the button's words itself: no cancel() given JTOOLBAR_CANCEL or
 *        JTOOLBAR_CLOSE, no ToolbarHelper::cancel(); the words JTOOLBAR_CANCEL appear only in the helper.
 *   [E3] ★ every edit screen (each view with an edit layout), and each record form an order or a cart opens (a
 *        payment, a shipment, an order line, a cart line) and a plugin's panel, adds it through the helper, told
 *        whether its record is new.
 *   [E4] the only fixed answers are the ones that cannot be new: document types (never created here) and an order
 *        shown without its currency (an order that exists).
 *   [E5] the windows that run an action rather than edit a record (void a document, replace, correct or issue one)
 *        keep Joomla's own Close, named here so a new one is a choice.
 *
 * Reads files and runs the helper's choice of words: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/edit-close-button-suite.php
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

echo "An edit screen's last button: Cancel on a new record, Close on an existing one\n" . str_repeat('=', 70) . "\n";

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$helperFile = $admin . '/src/Toolbar/CloseButton.php';

if (!is_dir($admin . '/src/View')) {
    fwrite(STDERR, "The component's views are not where an installed com_alfa keeps them.\n");
    exit(2);
}

echo "E1 the helper\n";
$helper = is_file($helperFile) ? (string) file_get_contents($helperFile) : '';
$check('[E1] ★ it is there', $helper !== '', true);

if ($helper !== '') {
    require_once $helperFile;
    $closeButton = 'Alfa\\Component\\Alfa\\Administrator\\Toolbar\\CloseButton';
    $check('[E1] ★ a new record: Cancel; an existing one: Close', [$closeButton::label(true), $closeButton::label(false)], ['JTOOLBAR_CANCEL', 'JTOOLBAR_CLOSE']);
    $check('[E1] the button it adds carries those words', str_contains($helper, 'return $toolbar->cancel($task, self::label($isNew));'), true);
}

$views = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($admin . '/src/View', FilesystemIterator::SKIP_DOTS)) as $file) {
    if (str_ends_with($file->getFilename(), '.php')) {
        $views[substr($file->getPathname(), \strlen($admin . '/src/View/'))] = (string) file_get_contents($file->getPathname());
    }
}

ksort($views);

echo "\nE2 no screen names the words itself\n";
$named = [];

foreach ($views as $path => $source) {
    foreach (preg_split('/\r\n|\r|\n/', $source) ?: [] as $index => $line) {
        if (preg_match("/->cancel\\([^)]*'JTOOLBAR_(CANCEL|CLOSE)'|ToolbarHelper::cancel\\(|'JTOOLBAR_CANCEL'/", $line)) {
            $named[] = $path . ':' . ($index + 1);
        }
    }
}

$check('[E2] ★ no cancel() given its words, no ToolbarHelper::cancel(), no JTOOLBAR_CANCEL in a view', $named, []);

echo "\nE3 every record form adds it through the helper, told whether its record is new\n";
$edits = [];

foreach (glob($admin . '/tmpl/*/edit.php') ?: [] as $layout) {
    $edits[] = basename(\dirname($layout));
}

$check('[E3] the edit screens are found', \count($edits) >= 20, true);
$through = static fn (string $source, string $task): bool => (bool) preg_match("/CloseButton::add\\(toolbar: [^,]+, task: '" . preg_quote($task, '/') . "', isNew: [^)]+\\);/", $source);
$missing = [];

foreach ($edits as $view) {
    $file = ucfirst($view) . '/HtmlView.php';

    if (!$through($views[$file] ?? '', $view . '.cancel')) {
        $missing[] = $file;
    }
}

$check('[E3] ★ every edit screen', $missing, []);
$check('[E3] ★ an order\'s payment, shipment and line, a cart\'s line, a plugin\'s panel', [
    $through($views['Order/HtmlView.php'] ?? '', 'order.cancelPayment'),
    $through($views['Order/HtmlView.php'] ?? '', 'order.cancelShipment'),
    $through($views['Order/HtmlView.php'] ?? '', 'order.cancelOrderItem'),
    $through($views['Cart/HtmlView.php'] ?? '', 'cart.cancelLine'),
    str_contains($views['Panel/HtmlView.php'] ?? '', "CloseButton::add(toolbar: \$bar, task: 'panel.cancel', isNew: RequestScalar::int(Factory::getApplication()->getInput(), 'id') === 0);"),
], [true, true, true, true, true]);

echo "\nE4 fixed answers only where a record cannot be new\n";
$fixed = [];

foreach ($views as $path => $source) {
    preg_match_all("/CloseButton::add\\(toolbar: [^,]+, task: '([a-z.A-Z]+)', isNew: (true|false)\\);/", $source, $found, PREG_SET_ORDER);

    foreach ($found as $call) {
        $fixed[] = $path . ' ' . $call[1] . ' ' . $call[2];
    }
}

$check('[E4] document types and an order without its currency, both Close', $fixed, ['Documenttype/HtmlView.php documenttype.cancel false', 'Order/HtmlView.php order.cancel false']);

echo "\nE5 action windows keep Joomla's Close\n";
$plain = [];

foreach ($views as $path => $source) {
    preg_match_all("/->cancel\\('([a-zA-Z.]+)'\\)/", $source, $found);

    foreach ($found[1] as $task) {
        $plain[] = $path . ' ' . $task;
    }
}

$check('[E5] only the action windows add Joomla\'s button themselves', $plain, [
    'Documents/HtmlView.php documents.cancelVoid',
    'Order/HtmlView.php order.cancelReplacement',
    'Order/HtmlView.php order.cancelCorrection',
    'Order/HtmlView.php order.cancelDocument',
]);

echo "\nedit close button: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

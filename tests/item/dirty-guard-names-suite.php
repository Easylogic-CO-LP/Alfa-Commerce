<?php

/**
 * THE PRODUCT'S UNSAVED-CHANGES DIALOG NAMES EACH CHANGED FIELD AS THE FORM LABELS IT.
 *
 * The dialog that opens when a variant editor is asked for while the product form has unsaved changes lists what
 * changed (combinations.js, changedFieldLabels). It named a price row's field by the name it posts under ("prices 0
 * value"), since the price rows sit under a Joomla label hidden from view. It now names a field by its own label, the
 * caption around it, the block and row it sits in, and its language.
 *
 *   [D1] the script never shows a posted name: no fallback that turns jform[...] into words.
 *   [D2] it knows the blocks of rows of the product form (the price rows, a subform's rows, a table's rows, the
 *        pictures), reads Joomla's label hidden from view, a column's heading, the flag and the editor tab of a
 *        translation, and says a row added, a row removed and rows moved.
 *   [D3] the words it uses are sent to the page by the product's variants tab and exist in en-GB with the
 *        placeholders the script fills.
 *   [D4] the minified script the page loads is made from this source (the same words in it).
 *
 * Reads files only: nothing is written. The behaviour itself was checked in a browser against a form holding each
 * kind of block (headless Chrome, see the hand-back of build 56).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/dirty-guard-names-suite.php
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

echo "The product's unsaved-changes dialog names each changed field as the form labels it\n" . str_repeat('=', 70) . "\n";

$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$script = $read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.js');
$minified = $read(JPATH_ROOT . '/media/com_alfa/js/admin/combinations.min.js');
$template = $read(JPATH_ADMINISTRATOR . '/components/com_alfa/tmpl/item/edit_combinations.php');
$strings = @parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini', false, INI_SCANNER_RAW) ?: [];

if ($script === '' || $template === '' || $strings === []) {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

// The naming, from its heading to the end of changedFieldLabels.
$start = strpos($script, 'THE NAME OF A CHANGED FIELD');
$end = strpos($script, 'const reopenKey');
$naming = $start !== false && $end !== false ? substr($script, $start, $end - $start) : '';
$check('[D1] the naming is in the script', $naming !== '', true);
$check('[D1] no fallback turns a posted name into words', preg_match('/replace\(\/\^jform/', $naming), 0);

$check('[D2] the blocks of rows: price rows, subform rows, table rows, pictures', str_contains($naming, "const ROW = '.price-row, .subform-repeatable-group, tbody > tr, [data-media-id]'"), true);
$check('[D2] Joomla\'s label hidden from view is read', str_contains($naming, ":scope > .control-label, :scope > .visually-hidden"), true);
$check('[D2] a group\'s legend is read', str_contains($naming, ":scope > legend"), true);
$check('[D2] a column\'s heading is read', str_contains($naming, 'tHead.rows[0].cells'), true);
$check('[D2] a radio button is named by its group, not by its choice', str_contains($naming, "element.type === 'radio'"), true);
$check('[D2] a translation says its flag or its editor tab', str_contains($naming, ".ml-field-flag") && str_contains($naming, "'mlEditor_'"), true);
$check('[D2] a row added, a row removed, rows moved are said', preg_match_all('/DIRTY_(ROW_ADDED|ROW_REMOVED|ORDER)\'/', $naming), 3);

// The words and the placeholders the script fills in each.
$keys = [
    'COM_ALFA_COMBINATION_DIRTY_ROW'         => ['%1$s', '%2$s'],
    'COM_ALFA_COMBINATION_DIRTY_ROW_FIELD'   => ['%1$s', '%2$s', '%3$s'],
    'COM_ALFA_COMBINATION_DIRTY_ROW_ADDED'   => ['%1$s', '%2$s'],
    'COM_ALFA_COMBINATION_DIRTY_ROW_REMOVED' => ['%1$s'],
    'COM_ALFA_COMBINATION_DIRTY_ORDER'       => ['%1$s'],
    'COM_ALFA_COMBINATION_DIRTY_LANGUAGE'    => ['%1$s', '%2$s'],
    'COM_ALFA_COMBINATION_DIRTY_OTHER'       => [],
];

foreach ($keys as $key => $placeholders) {
    $check("[D3] {$key} is sent to the page", str_contains($template, "Text::script('{$key}');"), true);
    $check("[D3] {$key} is used by the script", str_contains($naming, "'{$key}'"), true);
    $text = (string) ($strings[$key] ?? '');
    preg_match_all('/%\d\$s/', $text, $found);
    $check("[D3] {$key} in en-GB holds " . ($placeholders === [] ? 'no placeholder' : implode(' ', $placeholders)), $found[0], $placeholders);
    $check("[D4] {$key} is in the minified script", str_contains($minified, $key), true);
}

echo "\ndirty guard names: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

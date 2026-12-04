<?php

/**
 * THE VARIANT WINDOW'S IMAGES TAB NEVER FREEZES THE PAGE.
 *
 * A picture added to a variant's gallery (from the library, one or several, uploaded or dropped) froze the whole page:
 * the Images tab's preview watched the gallery's cards, their class among them, and the preview itself took the
 * previewed card's class off and put it back on every call, so the watcher answered its own change without end, as
 * microtasks, and the page never drew again. The product's and a category's galleries have no preview, so they never
 * froze.
 *
 *   [P1] ★ the watcher answers only what it is for: a card added or removed, a card's deleted mark switched (read from
 *        the class it had before); never the previewed class.
 *   [P2] ★ the preview writes only what changes: the previewed class off the other cards only, on the card only when it
 *        is missing, the picture, its description and the empty note only when they differ.
 *   [P3] no other script of the shop watches what it writes itself: each watcher of attributes either filters its
 *        records as P1 or only schedules a later scan that writes no attribute it watches (tours.js); the charts'
 *        size watchers resize the chart inside the box they watch, never the box (charts.js).
 *
 * Reads files only: nothing is written. Checked in headless Chrome too, the Images tab's script on a gallery and its
 * preview: a card added, two at once, a click, a description typed and a card marked deleted, the preview following
 * each and the page answering; the earlier script, on the same page, was still running 15 seconds later.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/variant-image-preview-suite.php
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

echo "The variant window's Images tab never freezes the page\n" . str_repeat('=', 70) . "\n";

$js = JPATH_ROOT . '/media/com_alfa/js/';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$grid = $read($js . 'admin/combinations.js');

if ($grid === '') {
    fwrite(STDERR, "The component's scripts are not where an installed com_alfa keeps them.\n");
    exit(2);
}

preg_match('/const previewCard = \(card\) => \{.*?\n    \};/s', $grid, $preview);
$preview = $preview[0] ?? '';

echo "P1 the watcher\n";
$check('[P1] ★ it reads the class a card had before', str_contains($grid, "attributeFilter: ['class'], attributeOldValue: true });"), true);
$check('[P1] ★ it answers a card added or removed, or its deleted mark switched, nothing else', str_contains($grid, "const meant = (record) => record.type === 'childList'")
    && str_contains($grid, "isDeleted(record.oldValue) !== record.target.classList.contains('is-deleted'));")
    && str_contains($grid, "if (!records.some(meant)) {\n                    return;"), true);

echo "\nP2 the preview\n";
$check('[P2] ★ the previewed class leaves the other cards only, and is put on only when missing', str_contains($preview, "if (other !== card) {\n                other.classList.remove('is-previewed');")
    && str_contains($preview, "if (!card.classList.contains('is-previewed')) {\n            card.classList.add('is-previewed');"), true);
$check('[P2] ★ no class taken off and put back on the same card', str_contains($preview, "forEach((other) => other.classList.remove('is-previewed'));\n        card.classList.add('is-previewed');"), false);
$check('[P2] the picture, description and notes are written only when they differ', str_contains($preview, "if (img.getAttribute('src') !== src) {") && str_contains($preview, 'if (img.alt !== text) {')
    && str_contains($preview, 'if (figure.hidden) {') && str_contains($preview, 'if (figure && !figure.hidden) {'), true);

echo "\nP3 the shop's other watchers\n";
$watchers = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($js, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'js' || str_ends_with($file->getFilename(), '.min.js')) {
        continue;
    }

    $source = (string) file_get_contents($file->getPathname());
    $count = preg_match_all('/new (Mutation|Resize)Observer\(/', $source);

    if ($count > 0) {
        $watchers[substr($file->getPathname(), \strlen($js))] = $count;
    }
}

ksort($watchers);
$check('[P3] the watchers the shop\'s scripts hold, each read for this', $watchers, ['admin/charts.js' => 2, 'admin/combinations.js' => 1, 'admin/tours.js' => 2]);
$tours = $read($js . 'admin/tours.js');
$check('[P3] the tours\' step watcher only schedules a scan, once per burst, by a timer', str_contains($tours, 'var stepObserver = new MutationObserver(schedule);') && str_contains($tours, "if (scheduled) { return; }\n        scheduled = true;\n        window.setTimeout(scan, 0);"), true);
$check('[P3] the tours\' page watcher watches added steps, writing no step it reads', str_contains($tours, "}).observe(document.body, { childList: true, subtree: true });"), true);
$charts = $read($js . 'admin/charts.js');
$check('[P3] the charts\' watchers resize the chart in its box, or wait for the box once', str_contains($charts, "new ResizeObserver(function () {\n            instance.resize();\n        }).observe(host);") && str_contains($charts, "watcher.disconnect();\n            callback();"), true);
$check('[P3] the minified script has the fix', str_contains($read($js . 'admin/combinations.min.js'), 'attributeOldValue:!0'), true);

echo "\nvariant image preview: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

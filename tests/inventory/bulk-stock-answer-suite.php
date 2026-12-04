<?php

/**
 * THE VARIANTS GRID'S BULK SET STOCK SAYS EVERY VARIANT IT DID NOT SET, COUNTS ONLY THOSE IT SET, AND ALWAYS ANSWERS JSON.
 *
 * A variant that stopped keeping stock while the save waited for the product's stock lock was not set: the writer
 * enqueued its warning, which the grid's JSON answer never showed, and the answer still counted it as set. Anything
 * thrown that was not a runtime exception came back as an HTML error page under a JSON content type, which the script
 * could not read. Now the writer returns the variants it did not apply, by variant, for its caller to say; the bulk
 * Set stock counts the variants set alone and returns the others' sentences, which the script shows; and the endpoint
 * answers every failure as JSON with a plain sentence, the detail in the log alone.
 *
 *   [A1] ★ the counts are of the variants set: those whose figures moved less those not applied, at the locations
 *         their figures moved (11 at 1 and 2, 12 at 2, 13 at 3, 13 not applied: 2 variants at 2 locations).
 *   [A2] ★ the writer returns the variants it did not apply, by variant, and enqueues nothing itself; the bulk Set stock
 *         returns their sentences (notApplied) and counts through A1; the product form's save says each as a warning.
 *   [A3] ★ the endpoint: the driver's own exceptions (mysqli, PDO) go to the database refusal before the runtime catch,
 *         so their text never reaches the answer; anything else is caught, logged and answered as JSON with the plain
 *         sentence, no exception text; "no stock changed" is said only when no variant was left unapplied either.
 *   [A4] the script shows the not applied sentences: as warnings once the page is drawn again, in the popup when
 *         nothing was set; its own words escaped, the server's sentences as the markup they are.
 *   [A5] the plain sentence is in the administrator's English words.
 *
 * Reads the component's files and runs A1 on the helper's own function: nothing is written.
 *
 *   php tests/inventory/bulk-stock-answer-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/bulk-stock-answer-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

// The component's own files: beside this suite in the repository, in the component's folders on a site.
$locate = static function (string $inRepository, string $onSite) use ($docroot): string {
    $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

    return is_file($file) ? $file : '';
};
$files = [
    'helper' => $locate('administrator/src/Helper/ItemFieldsAdminHelper.php', 'administrator/components/com_alfa/src/Helper/ItemFieldsAdminHelper.php'),
    'model' => $locate('administrator/src/Model/ItemModel.php', 'administrator/components/com_alfa/src/Model/ItemModel.php'),
    'controller' => $locate('administrator/src/Controller/ItemController.php', 'administrator/components/com_alfa/src/Controller/ItemController.php'),
    'script' => $locate('media/js/admin/combinations.js', 'media/com_alfa/js/admin/combinations.js'),
    'words' => $locate('administrator/languages/en-GB/com_alfa.ini', 'administrator/language/en-GB/com_alfa.ini'),
];

if (\in_array('', $files, true)) {
    fwrite(STDERR, 'Not found: ' . implode(', ', array_keys($files, '', true)) . "\n");
    exit(2);
}

$read = static fn (string $key): string => (string) file_get_contents($files[$key]);

/** One function's body in a PHP or script source: from its declaration to the line that closes it at its indent. */
$body = static function (string $source, string $declaration): string {
    $start = strpos($source, $declaration);

    if ($start === false) {
        return '';
    }

    $lineStart = (int) strrpos(substr($source, 0, $start), "\n") + 1;
    $indent = substr($source, $lineStart, $start - $lineStart);
    $indent = preg_match('/^[ \t]*/', $indent, $m) === 1 ? $m[0] : '';
    $end = preg_match('/\n' . preg_quote($indent, '/') . '\}/', $source, $close, PREG_OFFSET_CAPTURE, $start) === 1 ? $close[0][1] : \strlen($source);

    return substr($source, $start, $end - $start);
};

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The variants grid's bulk Set stock: what it did not set, what it counts, how it answers\n" . str_repeat('=', 70) . "\n";

$helper = $read('helper');
$model = $read('model');
$controller = $read('controller');
$script = $read('script');
$words = (array) parse_ini_string($read('words'), false, INI_SCANNER_RAW);

// ── A1 ──────────────────────────────────────────────────────────────────────
echo "A1 the counts\n";
require_once $files['helper'];

$counts = null;

try {
    $counts = new ReflectionMethod('Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper', 'bulkStockCounts');
} catch (ReflectionException) {
    $check('[A1] ★ the bulk Set stock counts through one function of the variants set', 'no bulkStockCounts()', 'bulkStockCounts()');
}

if ($counts !== null) {
    $moved = [11 => [1, 2], 12 => [2], 13 => [3]];
    $check('[A1] ★ a variant not applied is not counted, nor the locations only it moved', $counts->invoke(null, $moved, [13 => 'not applied']), ['variants' => 2, 'locations' => 2]);
    $check('[A1] every variant applied: all counted', $counts->invoke(null, $moved, []), ['variants' => 3, 'locations' => 3]);
    $check('[A1] none applied: nothing counted', $counts->invoke(null, $moved, [11 => 'a', 12 => 'b', 13 => 'c']), ['variants' => 0, 'locations' => 0]);
}

// ── A2 ──────────────────────────────────────────────────────────────────────
echo "A2 the writer and its callers\n";
$writer = $body($helper, 'public static function saveLocationStockCells(');
$bulk = $body($helper, 'public static function bulkLocationStock(');
$check('[A2] ★ the writer returns the variants it did not apply, by variant, and enqueues nothing', [
    str_contains($writer, 'saveLocationStockCells(int $itemId, array $cells): array'),
    str_contains($writer, '$notApplied[(int) $combinationId] = implode(\' \', $said);'),
    str_contains($writer, 'return $notApplied;'),
    str_contains($writer, 'enqueueMessage'),
], [true, true, true, false]);
$check('[A2] ★ the bulk Set stock counts the variants set and returns the others\' sentences', [
    str_contains($bulk, '$notApplied = self::saveLocationStockCells(itemId: $itemId, cells: $cells);'),
    str_contains($bulk, "return self::bulkStockCounts(moved: \$moved, notApplied: \$notApplied) + ['notApplied' => array_values(\$notApplied)] + \$report;"),
    str_contains($bulk, "'untracked' => [], 'notApplied' => []]"),
    str_contains($bulk, "'variants' => \\count(\$cells)"),
], [true, true, true, false]);
$check('[A2] the product form\'s save says each one it did not apply as a warning', (bool) preg_match(
    '~foreach \(ItemFieldsAdminHelper::saveLocationStockCells\(itemId: \$currentId, cells: \$locationCells\) as \$notApplied\) \{\s*Factory::getApplication\(\)->enqueueMessage\(\$notApplied, \'warning\'\);~',
    $model,
), true);

// ── A3 ──────────────────────────────────────────────────────────────────────
echo "A3 the endpoint\n";
$endpoint = $body($controller, 'public function bulkStock(): void');
$driverCatch = strpos($endpoint, 'catch (ExecutionFailureException | ConnectionFailureException | \mysqli_sql_exception | \PDOException $e)');
$runtimeCatch = strpos($endpoint, 'catch (RuntimeException $e)');
$anyCatch = strpos($endpoint, 'catch (Throwable $e)');
$anyBranch = $anyCatch === false ? '' : substr($endpoint, $anyCatch, (int) strpos($endpoint, '$app->close();', $anyCatch) - $anyCatch);
$check('[A3] ★ the driver\'s own exceptions go to the database refusal, before the runtime catch', [
    $driverCatch !== false && $runtimeCatch !== false && $driverCatch < $runtimeCatch,
    str_contains($endpoint, "echo \$this->databaseRefused(endpoint: 'bulkStock', itemId: \$itemId, failure: \$e);"),
], [true, true]);
$check('[A3] ★ anything else is caught after them, logged, and answered as JSON with the plain sentence, no exception text', [
    $anyCatch !== false && $runtimeCatch !== false && $anyCatch > $runtimeCatch,
    str_contains($anyBranch, "Log::add(sprintf('bulkStock of item #%d failed: %s: %s', \$itemId, \$e::class, ErrorText::of(\$e)), Log::ERROR, 'com_alfa.items');"),
    str_contains($anyBranch, "echo new \\Joomla\\CMS\\Response\\JsonResponse(new RuntimeException(Text::_('COM_ALFA_COMBI_BULK_STOCK_FAILED')));"),
    str_contains($anyBranch, 'getMessage()'),
], [true, true, true, false]);
$check('[A3] "no stock changed" only when no variant was left unapplied either', str_contains($endpoint, "\$result['untracked'] === [] && \$result['notApplied'] === [] => Text::_('COM_ALFA_COMBI_BULK_STOCK_SAME'),"), true);

// ── A4 ──────────────────────────────────────────────────────────────────────
echo "A4 the script\n";
$setBulk = $body($script, 'const setBulkStock = async (button, rows) => {');
$check('[A4] the popup, when nothing was set, shows the not applied sentences as markup beside its escaped words', [
    str_contains($setBulk, 'const notApplied = Array.isArray(answer.notApplied) ? answer.notApplied : [];'),
    str_contains($setBulk, "Alfa.alert([answer.said ? escapeText(answer.said) : '', answer.passed ? escapeText(answer.passed) : ''].concat(notApplied), { title, html: true });"),
], [true, true]);
$check('[A4] after the page is drawn again, they are warnings beside the variants passed over', [
    str_contains($setBulk, 'JSON.stringify({ said: answer.said, passed: answer.passed, notApplied })'),
    str_contains($script, 'const warnings = (passed ? [escapeText(passed)] : []).concat(Array.isArray(notApplied) ? notApplied : []);'),
    str_contains($script, 'messages.warning = warnings;'),
], [true, true, true]);

// ── A5 ──────────────────────────────────────────────────────────────────────
echo "A5 the words\n";
$check('[A5] the plain sentence is in the administrator\'s English words', $words['COM_ALFA_COMBI_BULK_STOCK_FAILED'] ?? null, "The stock could not be set because of an error on the server. Reload the page to see each variant's stock as it is now; the details are in the site's log.");

echo "\nbulk stock answer: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

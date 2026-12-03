<?php

/**
 * A LATER PAGE OR A FILTER OPENS THE PRODUCT LIST AT ITS TOP, ITS SEARCH, SORT AND NUMBER PER PAGE INCLUDED, RIGHT UNDER
 * WHAT THE STICKY HEADER SHOWS.
 *
 * On the demo's Chameleon template, page 2 of /en/katastema opened with the list's sort and size selects behind the
 * sticky menu: the header (.tpl-sticky, sticky at top -74px, 138 px tall) shows down to 64 px, the selects sat at about
 * 10 to 45 px. The results region ([data-results], the pagination and the list) was brought under the header, and the
 * listing's form with those selects stands just above it. list-form.js now brings the top of the list under the
 * header: the form when it stands right above the results, else the region (headOf()). The header is measured at
 * scroll time by its visible bottom edge (header-offset.js), never by its height.
 *
 * The page is laid out in memory and the shop's own header-offset.js and list-form.js run on it in node
 * (tests/listing/results-reveal-browser.js): a window 800 px high, the header, the wrapper (#alfa-app) with the form
 * (48 px high, at 560 px in the page) and the region (at 616 px).
 *
 *   [RR1] ★ page 2 opened (a marked page): the page glides until the form's top is at the header's visible bottom edge,
 *         64 px, not at its height, 138; the selects are no longer behind the header, the region is just under the
 *         form, and the region takes the focus.
 *   [RR2] ★ a filter swap with the page scrolled below the list: the same place, the form at 64 px; the focus stays
 *         where the shopper is.
 *   [RR3] a filter swap with the form in view already (under the header, in the upper 40% of the window): nothing
 *         moves.
 *   [RR4] no form (the listing shows none): the region's top at the header's bottom, 64 px, as before.
 *   [RR5] a form far above the results (more than 40% of the window): the region alone is brought, so the list does not
 *         open below the fold.
 *   [RR6] a header fixed by the template, 80 px: the form at 80 px.
 *   [RR7] a template that states the header's height (--alfa-scroll-offset: 100px): the form at 100 px, nothing
 *         measured.
 *   [RR8] a form a template makes sticky is part of the header: the region is brought, under it.
 *   [RR9] reduced motion: the same place as [RR1], at once.
 *   [RR10] the listing's form is found inside the listing's own root, the element of the shop's class (.alfa-app) the
 *         region is in, whether that is the component's wrapper or a module's outer element without the wrapper's id:
 *         a listing in such a root that shows no form, with a form#adminForm of another part of the page 160 px above
 *         it, brings its region to 64 px, as [RR4]; read by the wrapper's id, the other form was taken for its own.
 *
 * Needs node. Nothing is read from or written to a site or a database: the scripts are the repository's
 * (media/js/site), the page is in memory.
 *
 *   php tests/listing/results-reveal-suite.php     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$repository = \dirname(__DIR__, 2);
$scripts = [$repository . '/media/js/site/header-offset.js', $repository . '/media/js/site/list-form.js'];

foreach ($scripts as $script) {
    if (!is_file($script)) {
        fwrite(STDERR, "{$script} was not found: run the suite from the repository.\n");
        exit(2);
    }
}

$node = trim((string) shell_exec('command -v node 2>/dev/null'));

if ($node === '') {
    fwrite(STDERR, "node is needed: the page's half runs the listing's own scripts.\n");
    exit(2);
}

// The page of every case: a window 800 px high, a page 3400 px long, the form 48 px high at 560 px and the region at
// 616 px, Chameleon's sticky header (top -74px, 138 px high, so 64 px of it show once it sticks).
$chameleon = ['position' => 'sticky', 'top' => -74, 'height' => 138];
$base = [
    'innerHeight' => 800, 'pageHeight' => 3400, 'scrollY' => 0, 'trigger' => 'load', 'reduced' => false, 'stated' => null,
    'header' => $chameleon, 'form' => ['docTop' => 560, 'height' => 48], 'region' => ['docTop' => 616, 'height' => 2400],
    'root' => 'component', 'stray' => null,
];
$cases = [
    ['id' => 'RR1'] + $base,
    ['id' => 'RR2', 'trigger' => 'swap', 'scrollY' => 2000] + $base,
    ['id' => 'RR3', 'trigger' => 'swap', 'scrollY' => 450] + $base,
    ['id' => 'RR4', 'form' => null, 'region' => ['docTop' => 560, 'height' => 2400]] + $base,
    ['id' => 'RR5', 'form' => ['docTop' => 200, 'height' => 48], 'region' => ['docTop' => 900, 'height' => 2400]] + $base,
    ['id' => 'RR6', 'header' => ['position' => 'fixed', 'top' => 0, 'height' => 80]] + $base,
    ['id' => 'RR7', 'stated' => 100] + $base,
    ['id' => 'RR8', 'form' => ['docTop' => 560, 'height' => 48, 'position' => 'sticky']] + $base,
    ['id' => 'RR9', 'reduced' => true] + $base,
    ['id' => 'RR10', 'root' => 'module', 'stray' => ['docTop' => 400, 'height' => 48], 'form' => null, 'region' => ['docTop' => 560, 'height' => 2400]] + $base,
];

$process = proc_open([$node, __DIR__ . '/results-reveal-browser.js'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

if (!\is_resource($process)) {
    fwrite(STDERR, "node could not be started.\n");
    exit(2);
}

fwrite($pipes[0], (string) json_encode(['scripts' => $scripts, 'cases' => $cases]));
fclose($pipes[0]);
$out = (string) stream_get_contents($pipes[1]);
$err = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exit = proc_close($process);
$results = json_decode($out, true);

if ($exit !== 0 || !\is_array($results) || \count($results) !== \count($cases)) {
    fwrite(STDERR, "The page's half failed (exit {$exit}):\n{$err}\n");
    exit(1);
}

$results = array_column($results, null, 'id');
$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};
// What a case shows, at the pixel: where the header ends, the form's top, the region's top.
$shown = static fn (array $result): array => [
    'header' => $result['headerBottom'] === null ? null : (int) round($result['headerBottom']),
    'form' => $result['formTop'] === null ? null : (int) round($result['formTop']),
    'region' => (int) round($result['regionTop']),
];

echo "The list opens at its top, its controls included, under the sticky header\n" . str_repeat('=', 70) . "\n";

$check('[RR1] page 2: the form\'s top at the header\'s visible bottom edge, 64 px (not its height, 138), the region under the form', $shown($results['RR1']), ['header' => 64, 'form' => 64, 'region' => 120]);
$check('[RR1] the page glided there, and the region took the focus', [$results['RR1']['moved'], $results['RR1']['frames'] > 1, $results['RR1']['focused']], [true, true, true]);
$check('[RR2] a filter swap from below the list: the form at 64 px; the focus stays with the shopper', [$shown($results['RR2']), $results['RR2']['focused']], [['header' => 64, 'form' => 64, 'region' => 120], false]);
$check('[RR3] a filter swap with the form in view already: nothing moves', [$results['RR3']['moved'], $results['RR3']['scrollY']], [false, 450]);
$check('[RR4] no form: the region\'s top at the header\'s bottom, 64 px', $shown($results['RR4']), ['header' => 64, 'form' => null, 'region' => 64]);
$check('[RR5] a form far above the results: the region alone is brought, at 64 px', $shown($results['RR5'])['region'], 64);
$check('[RR6] a fixed header of 80 px: the form at 80 px', $shown($results['RR6']), ['header' => 80, 'form' => 80, 'region' => 136]);
$check('[RR7] the template states 100px: the form at 100 px', $shown($results['RR7'])['form'], 100);
$check('[RR8] a sticky form is part of the header: the region is brought under it', [$shown($results['RR8'])['region'] >= 64 + 48, $shown($results['RR8'])['form'] >= 0], [true, true]);
$check('[RR9] reduced motion: the same place as [RR1], in one frame', [$shown($results['RR9']), $results['RR9']['frames'] <= 15], [['header' => 64, 'form' => 64, 'region' => 120], true]);
$check('[RR10] a listing in a root of the shop\'s class without the wrapper\'s id, a form of another part above it: its region at 64 px, the other form not taken for its own', $shown($results['RR10']), ['header' => 64, 'form' => null, 'region' => 64]);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

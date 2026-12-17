<?php

/**
 * THE PRICES AND VARIANTS SCREENS ARE DRAWN IN THE ADMIN TEMPLATE'S OWN COLOURS: NO GOLD, NOTHING OF THEIR OWN.
 *
 * The Prices & variants tab and the variant's Edit window had a colour of their own, a gold (#b3873a, with a light
 * #e7d9bd), on the section captions, the tags, the hover of buttons and toggles, the drop zone, the drag and the focus
 * outlines; in a dark Atum it stayed gold. Each now takes Atum's own variable, named once at the top of each stylesheet.
 *
 *   [A1] ★ no gold anywhere in the component: no #b3873a, no #e7d9bd, no --alfa-gold or --price-gold, nor the gold's
 *        warm tints (#7d5e23, #fbf7ee), in a stylesheet, a minified one, a layout or a script.
 *   [A2] each stylesheet names its colours at its top, every one an Atum variable (a plain value only as the fallback
 *        a var() carries), and the variants' are set on the wrapper, so a dark Atum reaches them.
 *   [A3] ★ the section captions (the generator's, the price row's AMOUNT, CONDITIONS, APPLIES TO) are the body text,
 *        uppercase, small, weight 600.
 *   [A4] ★ the tags (a variant's, the generator's labels', the applied discount and tax) are a light Joomla badge: its
 *        grey, its border, the body text, the template's corner, never a pill; the warning tag keeps Atum's warning.
 *   [A5] ★ hover and pressed are the template's blue: the cycle buttons (+ -, Price/Final), the segment toggles, the
 *        window's previous and next, the drop zone, a row or group being dragged.
 *   [A6] ★ focus is the template's ring (its box shadow), never an outline of the screen's own.
 *   [A7] the boxes, buttons and the price row take the template's corner.
 *   [A8] ★ a field's "+ New value" button in the Generate, Options and Specifications windows takes the shape of the
 *        value pills on its row from the pills' own tokens (padding, corner, size), with no margin and the row's line
 *        height; it is the template's grey, its hover and focus that grey toward the text, every colour a template
 *        variable; its focus is the pills' ring, and Atum's modal button shadow is left to it.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/atum-colours-suite.php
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

echo "The prices and variants screens are drawn in the admin template's own colours\n" . str_repeat('=', 70) . "\n";

/** The declarations of every rule whose selector list holds $selector, '' when none does. */
$ruleOf = static function (string $css, string $selector): string {
    $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
    $rules = '';

    foreach (preg_split('/}/', $css) ?: [] as $block) {
        [$selectors, $body] = array_pad(explode('{', $block, 2), 2, '');

        foreach (explode(',', $selectors) as $one) {
            if (trim((string) preg_replace('/\s+/', ' ', $one)) === $selector) {
                $rules .= $body;
            }
        }
    }

    return $rules;
};

$media = JPATH_ROOT . '/media/com_alfa';
$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$combinations = $read($media . '/css/admin/combinations.css');
$prices = $read($media . '/css/admin/prices.css');

if ($combinations === '' || $prices === '') {
    fwrite(STDERR, "The component's stylesheets are not where an installed com_alfa keeps them.\n");
    exit(2);
}

echo "A1 no gold\n";
$gold = '/#b3873a|#e7d9bd|--alfa-gold|--price-gold|#7d5e23|#fbf7ee/i';
$found = [];

foreach ([$media, $admin . '/layouts', $admin . '/tmpl', $admin . '/src'] as $root) {
    if (!is_dir($root)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/\.(css|js|php)$/', $file->getFilename()) && preg_match($gold, (string) file_get_contents($file->getPathname()))) {
            $found[] = substr($file->getPathname(), \strlen(JPATH_ROOT) + 1);
        }
    }
}

$check('[A1] ★ no gold in a stylesheet, a minified one, a layout, a template, a class or a script', $found, []);

echo "\nA2 named once, each Atum's\n";
$tokens = static function (string $css, string $selector) use ($ruleOf): array {
    preg_match_all('/^\s*(--[a-z-]+):\s*([^;]+);/m', $ruleOf($css, $selector), $found, PREG_SET_ORDER);

    return array_column($found, 2, 1);
};
$combinationTokens = $tokens($combinations, ':where(.alfa-app)');
$priceTokens = $tokens($prices, ':where(.alfa-app) .prices');
$colour = static fn (string $value): bool => (bool) preg_match('/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $value);
$own = static fn (array $tokens): array => array_keys(array_filter($tokens, static fn (string $value): bool => $colour($value) && !str_starts_with($value, 'var(--')
    && !str_starts_with($value, '0 0 0 var(--'))) ;
$check('[A2] the variants\' colours are set on the wrapper, not :root', [$combinationTokens !== [], $ruleOf($combinations, ':root')], [true, '']);
$check('[A2] every variants colour is an Atum variable', $own($combinationTokens), []);
$check('[A2] every prices colour is an Atum variable', $own($priceTokens), []);
$check('[A2] the named ones', [$combinationTokens['--combi-heading'] ?? '', $combinationTokens['--combi-tag-bg'] ?? '', $combinationTokens['--combi-accent-fill'] ?? '', $combinationTokens['--combi-radius'] ?? ''],
    ['var(--body-color, #212529)', 'var(--secondary-bg, #e8e8e8)', 'var(--btn-primary-bg, var(--primary, #132f53))', 'var(--border-radius, 0.25rem)']);

echo "\nA3 section captions\n";

foreach ([[$combinations, ':where(.alfa-app) .combi-tools .tools-caption', '--combi-heading', 'the generator\'s'], [$prices, ':where(.alfa-app) .prices .price-cluster::before', '--price-heading', 'the price row\'s']] as [$css, $selector, $token, $what]) {
    $rule = $ruleOf($css, $selector);
    $check("[A3] ★ {$what} caption: body text, uppercase, small, 600", [str_contains($rule, "color: var({$token});"), str_contains($rule, 'text-transform: uppercase;'), (bool) preg_match('/font-size: 0\.6\d?rem;/', $rule), str_contains($rule, 'font-weight: 600;')], [true, true, true, true]);
}

echo "\nA4 tags\n";

foreach ([[$combinations, ':where(.alfa-app) .combinations .chip', '--combi-tag', 'a variant\'s tag'], [$combinations, ':where(.alfa-app) .combi-tools .tools-label .chip', '--combi-tag', 'the generator label\'s tag'], [$prices, ':where(.alfa-app) .prices .chip-line .applied-discount', '--price-tag', 'the applied discount']] as [$css, $selector, $token, $what]) {
    $rule = $ruleOf($css, $selector);
    $check("[A4] ★ {$what}: Joomla's grey, its border, the body text, the template's corner", [str_contains($rule, "background: var({$token}-bg);"), str_contains($rule, "border: 1px solid var({$token}-line);"), str_contains($rule, "color: var({$token}-text);"), str_contains($rule, 'border-radius: var(' . ($token === '--price-tag' ? '--price-radius' : '--combi-tag-radius') . ');'), str_contains($rule, '999px')], [true, true, true, true, false]);
}

$warning = $ruleOf($combinations, ':where(.alfa-app) .combinations .chip.is-warning');
$check('[A4] the warning tag keeps Atum\'s warning colours', [str_contains($warning, 'var(--warning-border-subtle'), str_contains($warning, 'var(--warning-bg-subtle'), str_contains($warning, 'var(--warning-text-emphasis')], [true, true, true]);
$check('[A4] no highlighted tag left: the class is gone from the rules and the markup', [str_contains($combinations, '.is-set'), str_contains($read($admin . '/tmpl/item/edit_combinations.php'), 'is-set')], [false, false]);

echo "\nA5 hover and pressed\n";
$states = [
    [$prices, ':where(.alfa-app) .prices .op-cycle button:hover', 'background: var(--price-accent-fill, var(--combi-accent-fill));', 'a cycle button on hover'],
    [$prices, ':where(.alfa-app) .combinations .op-cycle button:active', 'background: var(--price-accent-fill, var(--combi-accent-fill));', 'a cycle button pressed'],
    [$prices, ':where(.alfa-app) .prices .seg input:checked + span', 'background: var(--price-accent-fill, var(--combi-accent-fill));', 'the chosen segment'],
    [$combinations, ':where(.alfa-app) #combinationStudioModal .studio-nav button:hover:not(:disabled)', 'background: var(--combi-accent-fill);', 'the window\'s previous and next'],
    [$combinations, ':where(.alfa-app) .combinations .variant-image-drop:hover', 'border-color: var(--combi-accent);', 'the drop zone'],
    [$combinations, ':where(.alfa-app) .combinations tr.sortable-chosen', 'background: var(--combi-accent-soft);', 'a row being dragged'],
    [$combinations, ':where(.alfa-app) .combi-tools .settings-group.sortable-chosen', 'background: var(--combi-accent-soft);', 'a group being dragged'],
    [$combinations, ':where(.alfa-app) .combinations .sortable-handler:hover', 'color: var(--combi-accent);', 'the drag handle'],
];

foreach ($states as [$css, $selector, $declaration, $what]) {
    $check("[A5] ★ {$what}: the template's blue", str_contains($ruleOf($css, $selector), $declaration), true);
}

echo "\nA6 focus\n";
$outlines = preg_match_all('/outline: \d+px solid/', $combinations . $prices);
$check('[A6] ★ no outline of the screens\' own', $outlines, 0);

foreach ([
    [$combinations, ':where(.alfa-app) .combi-tools .value-pill input:focus-visible + label', '--combi-focus'],
    [$combinations, ':where(.alfa-app) .combinations .variant-open:focus-visible', '--combi-focus'],
    [$combinations, ':where(.alfa-app) .combinations button.chip:focus-visible', '--combi-focus'],
    [$combinations, ':where(.alfa-app) .combinations .variant-image-open:focus-visible', '--combi-focus'],
    [$combinations, ':where(.alfa-app) .combinations button.stock-card-row:focus-visible', '--combi-focus'],
    [$prices, ':where(.alfa-app) .prices .seg-group:has(input:focus-visible)', '--price-focus, var(--combi-focus)'],
    [$prices, ':where(.alfa-app) .prices .op-cycle button:focus-visible', '--price-focus, var(--combi-focus)'],
] as [$css, $selector, $token]) {
    $check("[A6] ★ the template's ring on {$selector}", str_contains($ruleOf($css, $selector), "box-shadow: var({$token})"), true);
}

echo "\nA7 corners\n";
$check('[A7] the price row: the template\'s corner', [str_contains($ruleOf($prices, ':where(.alfa-app) .prices .price-row'), 'border-radius: var(--price-radius);'), $priceTokens['--price-radius'] ?? ''], [true, 'var(--border-radius, 0.25rem)']);
$check('[A7] the generator\'s panels and the window\'s buttons: the template\'s corner', [str_contains($ruleOf($combinations, ':where(.alfa-app) .combi-tools .tools-panel'), 'border-radius: var(--combi-radius);'), str_contains($ruleOf($combinations, ':where(.alfa-app) #combinationStudioModal .studio-nav button'), 'border-radius: var(--combi-radius);')], [true, true]);
$check('[A7] the minified stylesheets are made from these', [str_contains($read($media . '/css/admin/combinations.min.css'), '--combi-focus'), str_contains($read($media . '/css/admin/prices.min.css'), '--price-focus')], [true, true]);

echo "\nA8 the new value button on the pills' row\n";
$pillRule = $ruleOf($combinations, ':where(.alfa-app) .combi-tools .value-pill label');
$newValue = $ruleOf($combinations, ':where(.alfa-app) .combi-tools .btn[data-field-new-value]');
$newValueHover = $ruleOf($combinations, ':where(.alfa-app) .combi-tools .btn[data-field-new-value]:hover');
$newValueFocus = $ruleOf($combinations, ':where(.alfa-app) .combi-tools .btn[data-field-new-value]:focus-visible');
$pillShape = static fn (string $rule): array => [
    str_contains($rule, 'padding: var(--combi-pill-padding);'), str_contains($rule, 'border-radius: var(--combi-pill-radius);'), str_contains($rule, 'font-size: var(--combi-pill-font);'),
];
$check('[A8] ★ the "+ New value" button takes the pills\' shape from their own tokens, and lines up on their row: no margin, the row\'s line height', [
    $pillShape($pillRule), $pillShape($newValue), str_contains($newValue, 'margin: 0;'), str_contains($newValue, 'line-height: inherit;'),
], [[true, true, true], [true, true, true], true, true]);
$check('[A8] ★ the template\'s grey, its hover and focus that grey toward the text, every colour a template variable', [
    str_contains($newValue, 'background: var(--secondary-bg);'),
    str_contains($newValueHover, 'background: color-mix(in srgb, var(--secondary-bg) 85%, var(--body-color));'),
    str_contains($newValueFocus, 'background: color-mix(in srgb, var(--secondary-bg) 85%, var(--body-color));'),
    $colour($newValue . $newValueHover . $newValueFocus),
], [true, true, true, false]);
$check('[A8] its focus is the pills\' ring, and Atum\'s modal button shadow is left to it', [
    str_contains($newValueFocus, 'box-shadow: var(--combi-focus);'), str_contains($newValue . $newValueHover, 'box-shadow'),
], [true, false]);

echo "\natum colours: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

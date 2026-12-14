<?php

/**
 * THE STOREFRONT PAINTS FROM ITS PALETTE, A SWATCH'S NAME STAYS IN ITS SWATCH, THE CART DRAWER SHOWS ITS CORNER RADIUS
 * AND EVERY CART CONTROL HAS A NAME.
 * Found on the storefront of build 71, in light and dark: the listing card's border was black whatever the shop's
 * Lines and borders; the variant swatches and cards had colours of their own; a swatch was as wide as its chip, so
 * longer names ran into each other (SQUARE, LANDSCAPE, PORTRAIT read as one word); the cart drawer's header and footer
 * painted square corners over the panel's rounded ones; the cart module's remove button was an icon with no name, and
 * its - and + had none either.
 *   [SL1] ★ every colour of the storefront's stylesheets (media/css/site) comes from the palette (tokens.css): no literal
 *         colour but the print block of the order's page and the two shadows (the added-to-cart card, the search
 *         panel); the listing card's border is the Lines colour, an empty chip's stripes are the lines on the panel,
 *         the chosen swatch, card and thumbnail take the chosen mark; the listing's stylesheet loads the palette.
 *         Measured in headless Chrome: the card's border, the empty chip's stripes and the chosen swatch's ring are the
 *         palette's colours on a light page and on a dark one; and with no theme declared, the device's appearance set
 *         dark or light as Chrome's Developer Tools set it, a template that follows the device paints the dark palette
 *         on a dark device and the light one on a light device, and one that says nothing stays light.
 *   [SL2] ★ a swatch is as wide as its name, at least its chip's room and at most its row, and a name longer than the
 *         row wraps inside its swatch. Measured in headless Chrome at a phone's, a tablet's and a desktop's width (375,
 *         768 and 1280), the choice plugin's own swatches drawn with SQUARE, LANDSCAPE, PORTRAIT, with sixteen options
 *         of short and long names (Greek too), with names longer than any row, and in a side column 160 wide: no name
 *         outside its swatch, no swatch over another, none wider than its row.
 *   [SL3] ★ the drawer's panel owns its corner radius and the parts that paint at its edges follow it: the header and
 *         the footer take the panel's radius on the corners they share with it, and the panel clips nothing (the
 *         scroll area, the focus rings and the price breakdown draw as before). Measured in headless Chrome at a Corner
 *         radius of 16 and 40, the drawer from the right and zooming in: the pixel just inside each rounded corner is
 *         the overlay's, not the header's or the footer's.
 *   [SL4] ★ one quantity stepper and one remove button: a product's add to cart, the cart page and the cart module
 *         draw them through the component's cart.stepper and cart.line_remove, with no copy of their own; drawn, each
 *         control is named with the product's name, escaped, its buttons are buttons (not a form's submit) and its icon
 *         is hidden from screen readers; no button of the module's drawer or the cart page's lines is left unnamed.
 *   [SL5] ★ the drawer's Complete Order keeps its own words in every state: a template colours links on hover, focus
 *         and visited (a:hover, a:focus, which outrank the button's one class; the owner's demo turned them navy on the
 *         button's dark background), so the module names the button's colour and no underline for those states, one
 *         class and one state, still inside :where(). And the footer sits at the panel's one inner spacing, as the
 *         rows do. Measured in headless Chrome under such a template's link colours, light, dark, and light with the
 *         shop's own dark button: hovered by the mouse and focused, the words keep their colour, read on the button
 *         at a contrast of at least 4.5 to 1 and are not underlined; the footer's padding is the rows' on every side,
 *         and the button starts where a row's content does.
 *   [SL6] ★ the other links drawn as buttons keep their look in every state too: Choose options (.item-cart-btn)
 *         names its words' colour and no underline for hover, focus, visited and active; the actions (.action, Back
 *         to orders, View cart, Edit) no underline, their colours held by their two classes. Measured in headless
 *         Chrome under the same template's link colours, light and dark: hovered and focused, each keeps the colour of
 *         its words at rest and is not underlined.
 * The measurements run where Chrome is (tests/harness/HeadlessChrome.php); where it is not, the rest of each arm
 * still runs, and the suite's last line says "skipped: environment" with the checks not measured, exit 2 (skipped,
 * never passed), unless a check failed (exit 1). Nothing is written but the measured pages, in the system temp
 * folder, removed.
 *   php tests/listing/storefront-look-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/storefront-look-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$shopMedia = $installed ? $docroot . '/media/com_alfa' : $component . '/media';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$siteTmpl = $installed ? $docroot . '/components/com_alfa/tmpl' : $component . '/site/tmpl';
// Joomla installs a plugin under the site's plugins folder and a module's media under media/<module>.
$choice = ($installed ? $docroot : $component) . '/plugins/alfa-item-fields/choice';
$cartTmpl = ($installed ? $docroot : $component) . '/modules/mod_alfa_cart/tmpl';
$cartSheet = $installed ? $docroot . '/media/mod_alfa_cart/css/cart.min.css' : $component . '/modules/mod_alfa_cart/media/css/cart.min.css';
$cartLanguage = $installed ? $docroot . '/language/en-GB/mod_alfa_cart.ini' : $component . '/modules/mod_alfa_cart/language/en-GB/mod_alfa_cart.ini';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_dir($shopMedia . '/css/site')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no storefront stylesheets: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
\JLoader::registerNamespace('Alfa\\Plugin\\AlfaItemFields\\Choice', $choice . '/src');

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

/** A stylesheet with its comments blanked out and its white space made single spaces. */
$flat = static fn (string $file): string => (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file)));

/** The declarations of one rule, found by its exact selector in a flattened stylesheet ('' when it has none). */
$rule = static fn (string $sheet, string $selector): string => preg_match('/(?:^|\}) ?' . preg_quote($selector, '/') . ' ?\{([^}]*)\}/', $sheet, $match) === 1 ? trim($match[1]) : '';

// Headless Chrome, where there is one: the suites' one helper for it.
require_once __DIR__ . '/../harness/HeadlessChrome.php';
$browser = HeadlessChrome::binary();

/**
 * A page opened in headless Chrome, at one pixel a point: its DOM after its scripts ran, or its picture as a GD image.
 *
 * @return string|\GdImage|null The DOM, the picture, or null when Chrome gave nothing.
 */
$open = static fn (string $html, bool $picture, int $width = 1280): string|\GdImage|null => $picture ? HeadlessChrome::picture($html, $width) : HeadlessChrome::dom($html, $width);

/** The text of a page's <pre id="out"> once loaded, the device's appearance set as Chrome's Developer Tools set it. */
$openAs = static fn (string $html, string $scheme): ?string => HeadlessChrome::session(
    $html,
    static fn (HeadlessChromeTab $tab): mixed => $tab->evaluate("document.getElementById('out').textContent"),
    $scheme,
);

/** The JSON a measured page writes into its <pre id="out">, decoded. */
$measured = static function (?string $dom): ?array {
    if ($dom === null || preg_match('~<pre id="out">(.*?)</pre>~s', $dom, $match) !== 1) {
        return null;
    }

    $data = json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

    return \is_array($data) ? $data : null;
};

/** The checks that need Chrome, where there is none: said once, on the suite's last line. */
$unmeasured = [];
$noBrowser = static function (string $arm) use (&$unmeasured): void {
    $unmeasured[] = $arm;
};

$sheetLink = static fn (string $file): string => '<link rel="stylesheet" href="file://' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '">';

// SL1
echo "SL1 the storefront's colours come from its palette\n";
$literal = '/#[0-9a-fA-F]{3,8}\b|\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\(|(?<![-\w#.])(?:black|white|red|blue|green|gr[ae]y|silver|yellow|orange|purple|navy|maroon|teal|olive|lime|aqua|fuchsia|pink|brown|gold)(?![-\w])/';
// The only colours of their own: the order page's print block (paper is white and ink black), and the two shadows.
$allowed = [
    'cart-added.css' => ['box-shadow: 0 8px 28px rgba(0, 0, 0, 0.14)'],
    'search.css' => ['box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12)'],
];
$found = [];

foreach (glob($shopMedia . '/css/site/*.css') ?: [] as $file) {
    $name = basename($file);

    if (str_ends_with($name, '.min.css') || $name === 'tokens.css') {
        continue;
    }

    $sheet = $flat($file);

    if ($name === 'order-completed.css') {
        // The print block, braces balanced, set aside.
        $at = strpos($sheet, '@media print');

        if ($at !== false) {
            $depth = 0;

            for ($i = strpos($sheet, '{', $at); $i < \strlen($sheet); $i++) {
                $depth += $sheet[$i] === '{' ? 1 : ($sheet[$i] === '}' ? -1 : 0);

                if ($depth === 0) {
                    $sheet = substr($sheet, 0, $at) . substr($sheet, $i + 1);

                    break;
                }
            }
        }
    }

    foreach (preg_split('/[{};]/', $sheet) ?: [] as $declaration) {
        $declaration = trim($declaration);

        // A declaration only: a selector (#alfa-app, a class named like a colour) is no colour.
        if (!str_contains($declaration, ':') || preg_match('/^[a-z-]+\s*:/', $declaration) !== 1) {
            continue;
        }

        if (preg_match($literal, $declaration) === 1 && !\in_array($declaration, $allowed[$name] ?? [], true)) {
            $found[] = $name . ': ' . $declaration;
        }
    }
}

$check('[SL1] ★ no literal colour in the storefront\'s stylesheets but the order page\'s print block and the two shadows', $found, []);

$item = $flat($shopMedia . '/css/site/item.css');
$stripes = 'background: repeating-linear-gradient(45deg, var(--alfa-hairline), var(--alfa-hairline) 4px, var(--alfa-surface) 4px, var(--alfa-surface) 8px)';
$assets = json_decode((string) file_get_contents($shopMedia . '/joomla.asset.json'), true)['assets'] ?? [];
$listAsset = array_values(array_filter($assets, static fn (array $asset): bool => ($asset['name'] ?? '') === 'com_alfa.list' && ($asset['type'] ?? '') === 'style'))[0] ?? [];
$check('[SL1] ★ the card\'s border is the Lines colour; an empty chip\'s stripes are the lines on the panel; the chosen swatch, card and thumbnail take the chosen mark; the listing\'s stylesheet loads the palette', [
    str_contains($rule($flat($shopMedia . '/css/site/list.css'), ':where(.alfa-app) .list-item'), 'border: 1px solid var(--alfa-hairline);'),
    str_contains($rule($item, ':where(.alfa-app) .variant-swatch-chip[data-empty="1"]'), $stripes),
    str_contains($rule($item, ':where(.alfa-app) .variant-card-media'), $stripes),
    $rule($item, ':where(.alfa-app) .variant-swatch:has(> input:checked) .variant-swatch-chip'),
    $rule($item, ':where(.alfa-app) .variant-card:has(> input:checked)'),
    $rule($item, ':where(.alfa-app) .thumbnail-images .active'),
    \in_array('com_alfa.tokens', (array) ($listAsset['dependencies'] ?? []), true),
], [
    true, true, true,
    'border-color: var(--alfa-selected); box-shadow: 0 0 0 2px var(--alfa-selected);',
    'border-color: var(--alfa-selected); box-shadow: 0 0 0 2px color-mix(in srgb, var(--alfa-selected) 25%, transparent);',
    'border: 2px solid var(--alfa-selected);',
    true,
]);

/**
 * The choice plugin's swatches, drawn by its own template, with one empty chip, coloured ones and the second chosen.
 *
 * @param int $fieldId The field's id: each group drawn on a page has its own, as each field has on a product page.
 * @param string[] $names The values' names, in order.
 */
$swatches = static function (int $fieldId, array $names) use ($choice): string {
    $values = [];

    foreach ($names as $index => $name) {
        $values[] = (object) [
            'id' => $index + 1,
            'display_name' => $name,
            'params_decoded' => $index === 0 ? [] : ['swatch_colors' => [['code' => '#3366cc']]],
        ];
    }

    $ids = array_fill_keys(range(1, \count($values)), true);
    $displayData = [
        'field' => (object) ['id' => $fieldId, 'display_name' => 'Shape'],
        'values' => $values,
        'inputName' => 'sel[' . $fieldId . ']',
        'selected' => 2,
        'available' => $ids,
        'inStock' => $ids,
        'reloadScope' => 'item',
    ];
    ob_start();
    (static function (array $displayData, string $template): void {
        include $template;
    })($displayData, $choice . '/tmpl/item-swatches.php');

    return (string) ob_get_clean();
};

$page = static fn (string $head, string $body, string $script): string => '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">' . $head
    . '<style>body { margin: 0; font: 16px/1.4 Arial, Helvetica, sans-serif; } .row { margin: 10px; }</style></head><body>'
    . $body . '<pre id="out"></pre><script>' . $script . '</script></body></html>';

$swatchHead = $sheetLink($shopMedia . '/css/site/tokens.min.css') . $sheetLink($shopMedia . '/css/site/item.min.css') . $sheetLink($shopMedia . '/css/site/list.min.css');
$many = ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', 'Extra long sleeve', 'Midnight blue', 'SQUARE', 'LANDSCAPE', 'PORTRAIT',
    'Βαθύ μπλε του ωκεανού', 'Forest green with white stripes', 'Ε', 'Ultramarine'];
$long = ['SQUAREANDLANDSCAPEANDPORTRAITANDPANORAMICANDSQUARE', 'Ένα πολύ μεγάλο όνομα επιλογής που δεν χωράει σε καμία γραμμή', 'M'];
$swatchBody = '<div id="alfa-app" class="alfa-app" style="width: {width}px">'
    . '<div class="row" id="three">' . $swatches(7, ['SQUARE', 'LANDSCAPE', 'PORTRAIT']) . '</div>'
    . '<div class="row" id="many">' . $swatches(8, $many) . '</div>'
    . '<div class="row" id="long">' . $swatches(9, $long) . '</div>'
    . '<div class="row" id="side" style="width: 160px">' . $swatches(10, ['SQUARE', ...$long]) . '</div>'
    . '<div class="row list-item" id="card">A product</div>'
    . '<div class="row thumbnail-images"><div class="item-image active" id="thumb"></div></div>'
    . '</div>';
$swatchScript = <<<'JS'
const colourOf = (token) => {
    const probe = document.createElement('span');
    probe.style.color = 'var(' + token + ')';
    document.body.appendChild(probe);
    const colour = getComputedStyle(probe).color;
    probe.remove();
    return colour;
};
const judge = (id) => {
    const row = document.querySelector('#' + id + ' .variant-swatches').getBoundingClientRect();
    const boxes = [...document.querySelectorAll('#' + id + ' .variant-swatch')].map((label) => {
        const own = label.getBoundingClientRect();
        const name = label.querySelector('.variant-swatch-name').getBoundingClientRect();
        return { l: own.left, r: own.right, t: own.top, b: own.bottom, nl: name.left, nr: name.right, nt: name.top, nb: name.bottom };
    });
    const apart = (a1, a2, b1, b2) => Math.min(a2, b2) - Math.max(a1, b1) <= 0.5;
    let spilled = 0, over = 0, wider = 0;
    boxes.forEach((box, i) => {
        if (box.nl < box.l - 0.5 || box.nr > box.r + 0.5) spilled++;
        if (box.r > row.right + 0.5 || box.l < row.left - 0.5) wider++;
        boxes.forEach((other, j) => {
            if (j <= i) return;
            if (!(apart(box.l, box.r, other.l, other.r) || apart(box.t, box.b, other.t, other.b))) over++;
            if (!(apart(box.nl, box.nr, other.nl, other.nr) || apart(box.nt, box.nb, other.nt, other.nb))) over++;
        });
    });
    return { swatches: boxes.length, spilled, over, wider };
};
const paints = () => {
    const card = getComputedStyle(document.getElementById('card'));
    const empty = getComputedStyle(document.querySelector('#three .variant-swatch-chip[data-empty="1"]'));
    const chosen = getComputedStyle(document.querySelector('#three .variant-swatch:has(> input:checked) .variant-swatch-chip'));
    const thumb = getComputedStyle(document.getElementById('thumb'));
    return [
        card.borderTopColor === colourOf('--alfa-hairline'),
        empty.backgroundImage.includes(colourOf('--alfa-hairline')) && empty.backgroundImage.includes(colourOf('--alfa-surface')),
        chosen.boxShadow.includes(colourOf('--alfa-selected')) && chosen.borderTopColor === colourOf('--alfa-selected'),
        thumb.borderTopColor === colourOf('--alfa-selected'),
    ];
};
const light = paints();
const lightLine = colourOf('--alfa-hairline');
document.documentElement.setAttribute('data-theme', 'dark');
const dark = paints();
const darkLine = colourOf('--alfa-hairline');
document.getElementById('out').textContent = JSON.stringify({ width: document.getElementById('alfa-app').clientWidth, rows: ['three', 'many', 'long', 'side'].map(judge), light, dark, turned: lightLine !== darkLine });
JS;

$swatchMeasure = [];

foreach ($browser === '' ? [] : ['phone' => 375, 'tablet' => 768, 'desktop' => 1280] as $screen => $width) {
    // Chrome keeps a window at least 500 wide: the shop's wrapper is the screen's width, as a template's column is.
    $swatchMeasure[$screen] = $measured($open($page($swatchHead, str_replace('{width}', (string) $width, $swatchBody), $swatchScript), false, 1280));
}

if ($browser === '') {
    $noBrowser('[SL1]');
} else {
    $check('[SL1] ★ measured: the card\'s border, an empty chip\'s stripes, the chosen swatch\'s ring and the chosen thumbnail are the palette\'s colours, light and dark', [
        $swatchMeasure['desktop']['light'] ?? null, $swatchMeasure['desktop']['dark'] ?? null, $swatchMeasure['desktop']['turned'] ?? null,
    ], [[true, true, true, true], [true, true, true, true], true]);
}

// No theme declared, the device dark: a template that follows the device (data-theme-default="auto") and a visitor who
// has not chosen; and one that says nothing, which stays light, since the palette never answers the device alone.
$deviceScript = <<<'JS'
const colourOf = (token) => {
    const probe = document.createElement('span');
    probe.style.color = 'var(' + token + ')';
    document.body.appendChild(probe);
    const colour = getComputedStyle(probe).color;
    probe.remove();
    return colour;
};
const tokens = ['--alfa-hairline', '--alfa-surface', '--alfa-selected', '--alfa-cart-surface', '--alfa-cart-hairline'];
const read = () => {
    const card = getComputedStyle(document.getElementById('card'));
    const chosen = getComputedStyle(document.querySelector('#three .variant-swatch:has(> input:checked) .variant-swatch-chip'));
    const panel = getComputedStyle(document.querySelector('.mod-alfa-cart-data-inner'));
    return JSON.stringify([tokens.map((token) => colourOf(token)), card.borderTopColor, chosen.borderTopColor, panel.backgroundColor]);
};
const root = document.documentElement;
const asLoaded = read();
root.setAttribute('data-theme', 'dark');
const declaredDark = read();
root.setAttribute('data-theme', 'light');
const declaredLight = read();
document.getElementById('out').textContent = JSON.stringify({
    device: matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light',
    dark: asLoaded === declaredDark,
    light: asLoaded === declaredLight,
    turns: declaredDark !== declaredLight,
});
JS;
$deviceBody = '<div id="alfa-app" class="alfa-app" style="width: 1280px">'
    . '<div class="row" id="three">' . $swatches(11, ['SQUARE', 'LANDSCAPE', 'PORTRAIT']) . '</div>'
    . '<div class="row list-item" id="card">A product</div></div>'
    . '<div class="alfa-app mod-alfa-cart fromRight"><div class="mod-alfa-cart-data"><div class="mod-alfa-cart-data-inner">Cart</div></div></div>';
$deviceHead = $swatchHead . $sheetLink($cartSheet);

if ($browser === '') {
    $noBrowser('[SL1] device');
} else {
    $device = [];

    foreach (['follows the device' => ' data-theme-default="auto"', 'says nothing' => ''] as $template => $attribute) {
        foreach (['dark', 'light'] as $scheme) {
            $text = $openAs(str_replace('<html lang="en">', '<html lang="en"' . $attribute . '>', $page($deviceHead, $deviceBody, $deviceScript)), $scheme);
            $device[$template][$scheme] = \is_string($text) ? json_decode($text, true) : null;
        }
    }

    $check('[SL1] ★ measured with no theme declared, the device\'s appearance set by Chrome\'s Developer Tools: a template that follows the device paints the dark palette on a dark device (the card\'s border, the chosen swatch, the cart panel) and the light one on a light device; one that says nothing stays light', $device, [
        'follows the device' => [
            'dark' => ['device' => 'dark', 'dark' => true, 'light' => false, 'turns' => true],
            'light' => ['device' => 'light', 'dark' => false, 'light' => true, 'turns' => true],
        ],
        'says nothing' => [
            'dark' => ['device' => 'dark', 'dark' => false, 'light' => true, 'turns' => true],
            'light' => ['device' => 'light', 'dark' => false, 'light' => true, 'turns' => true],
        ],
    ]);
}

// SL2
echo "SL2 a swatch's name stays in its swatch\n";
$check('[SL2] ★ a swatch: no fixed width, at least the chip\'s room, at most its row; its name wraps anywhere', [
    $rule($item, ':where(.alfa-app) .variant-swatch'),
    $rule($item, ':where(.alfa-app) .variant-swatch-name'),
], [
    'display: inline-flex; flex-direction: column; align-items: center; gap: 0.25rem; min-inline-size: 3rem; max-inline-size: 100%; text-align: center; cursor: pointer;',
    'font-size: 0.8rem; overflow-wrap: anywhere;',
]);

if ($browser === '') {
    $noBrowser('[SL2]');
} else {
    $rows = static fn (int $width): array => ['width' => $width, 'rows' => [
        ['swatches' => 3, 'spilled' => 0, 'over' => 0, 'wider' => 0],
        ['swatches' => 16, 'spilled' => 0, 'over' => 0, 'wider' => 0],
        ['swatches' => 3, 'spilled' => 0, 'over' => 0, 'wider' => 0],
        ['swatches' => 4, 'spilled' => 0, 'over' => 0, 'wider' => 0],
    ]];
    $check('[SL2] ★ measured at a phone\'s, a tablet\'s and a desktop\'s width: three names, sixteen of every length, names longer than any row, a side column: no name outside its swatch, no swatch over another, none wider than its row', array_map(
        static fn (?array $measure): ?array => $measure === null ? null : ['width' => $measure['width'] ?? null, 'rows' => $measure['rows'] ?? null],
        $swatchMeasure,
    ), ['phone' => $rows(375), 'tablet' => $rows(768), 'desktop' => $rows(1280)]);
}

// SL3
echo "SL3 the cart drawer shows its corner radius\n";
$cart = $flat(substr($cartSheet, 0, -\strlen('.min.css')) . '.css');
$check('[SL3] ★ the header and the footer take the panel\'s radius on the corners they share with it; the panel clips nothing', [
    str_contains($rule($cart, ':where(.mod-alfa-cart) .cart-header'), 'border-start-start-radius: inherit; border-start-end-radius: inherit;'),
    str_contains($rule($cart, ':where(.mod-alfa-cart) .cart-footer'), 'border-end-start-radius: inherit; border-end-end-radius: inherit;'),
    str_contains($rule($cart, ':where(.mod-alfa-cart) .mod-alfa-cart-data-inner'), 'overflow'),
], [true, true, false]);

if ($browser === '') {
    $noBrowser('[SL3]');
} else {
    $corners = [];

    foreach ([16, 40] as $radius) {
        foreach (['fromRight', 'zoomIn'] as $mode) {
            $html = $page(
                $sheetLink($shopMedia . '/css/site/tokens.min.css') . $sheetLink($cartSheet) . '<style>body { background: rgb(0, 160, 0); }</style>',
                '<div class="alfa-app mod-alfa-cart ' . $mode . '" style="--alfa-cart-radius: ' . $radius . 'px; --alfa-cart-radius-panel: ' . $radius . 'px;">'
                . '<dialog class="mod-alfa-cart-data cart--visible"><div class="mod-alfa-cart-data-inner">'
                . '<div class="cart-header"><span>Cart</span><button class="close-btn" aria-label="Close">x</button></div>'
                . '<div class="cart-body"><ul class="cart-list"><li>A product</li></ul></div>'
                . '<div class="cart-footer"><a class="cart-checkout" href="#">Checkout</a></div>'
                . '</div></dialog></div>',
                "document.querySelector('dialog').showModal();",
            );
            $picture = $open($html, true);

            if ($picture === null) {
                $corners[$mode . ' ' . $radius] = 'not measured';

                continue;
            }

            $rgb = static function (int $x, int $y) use ($picture): array {
                $colour = imagecolorat($picture, $x, $y);

                return [($colour >> 16) & 0xFF, ($colour >> 8) & 0xFF, $colour & 0xFF];
            };
            $near = static fn (array $a, array $b): bool => max(array_map(static fn (int $x, int $y): int => abs($x - $y), $a, $b)) <= 24;
            // The panel's edges, found in the picture: from the window's left edge (the overlay) along the middle row,
            // then up and down a column inside the panel, to the first pixel that is not the overlay.
            $overlay = $rgb(2, intdiv(imagesy($picture), 2));
            $box = ['l' => 0, 'r' => imagesx($picture) - 1, 't' => 0, 'b' => imagesy($picture) - 1];
            $middle = intdiv(imagesy($picture), 2);

            while ($box['l'] < imagesx($picture) - 1 && $near($rgb($box['l'], $middle), $overlay)) {
                $box['l']++;
            }

            while ($box['r'] > $box['l'] && $near($rgb($box['r'], $middle), $overlay)) {
                $box['r']--;
            }

            $column = $box['l'] + 60;

            while ($box['t'] < imagesy($picture) - 1 && $near($rgb($column, $box['t']), $overlay)) {
                $box['t']++;
            }

            while ($box['b'] > $box['t'] && $near($rgb($column, $box['b']), $overlay)) {
                $box['b']--;
            }

            // The header and the footer inside the panel, and the pixel two in from each rounded corner.
            $inside = ['top' => $rgb($box['l'] + 30, $box['t'] + 10), 'bottom' => $rgb($box['l'] + 30, $box['b'] - 10)];
            $rounded = $mode === 'fromRight' ? ['top left', 'bottom left'] : ['top left', 'top right', 'bottom left', 'bottom right'];
            $square = [];

            foreach ($rounded as $corner) {
                $x = str_ends_with($corner, 'left') ? $box['l'] + 2 : $box['r'] - 2;
                $y = str_starts_with($corner, 'top') ? $box['t'] + 2 : $box['b'] - 2;
                $edge = str_starts_with($corner, 'top') ? 'top' : 'bottom';

                if (!$near($rgb($x, $y), $overlay) || $near($rgb($x, $y), $inside[$edge])) {
                    $square[] = $corner;
                }
            }

            $corners[$mode . ' ' . $radius] = $box['l'] > 0 && $box['t'] < $box['b'] ? $square : 'no panel found';
            imagedestroy($picture);
        }
    }

    $check('[SL3] ★ measured at a Corner radius of 16 and 40, from the right and zooming in: no rounded corner shows the header or the footer square', $corners, [
        'fromRight 16' => [], 'zoomIn 16' => [], 'fromRight 40' => [], 'zoomIn 40' => [],
    ]);
}

// SL4
echo "SL4 every cart control has a name\n";

/**
 * The buttons of a template that show no word, and the icons inside buttons, that a screen reader would read with no
 * name: each button that shows no letter and carries no aria-label, and each svg in a button without aria-hidden.
 *
 * @return array{unnamed: int, icons: int, buttons: int}
 */
$unnamed = static function (string $template): array {
    $code = (string) file_get_contents($template);
    $result = ['unnamed' => 0, 'icons' => 0, 'buttons' => 0];

    preg_match_all('~<button\b(.*?)>(.*?)</button>~s', $code, $buttons, PREG_SET_ORDER);

    foreach ($buttons as [, $attributes, $content]) {
        $result['buttons']++;
        // What the button shows: its content without its icons, tags and PHP; what PHP echoes is a word.
        $shown = (string) preg_replace('~<svg\b.*?</svg>|<\?php.*?\?>|<[^>]+>~s', '', (string) preg_replace('~<\?(?:php\s+echo\b|=).*?\?>~s', 'Word', $content));

        if (preg_match('/\p{L}/u', $shown) !== 1 && !str_contains($attributes, 'aria-label=')) {
            $result['unnamed']++;
        }

        preg_match_all('~<svg\b([^>]*)>~s', $content, $icons);

        foreach ($icons[1] as $icon) {
            if (!str_contains($icon, 'aria-hidden="true"')) {
                $result['icons']++;
            }
        }
    }

    return $result;
};

$siteLayouts = $installed ? $docroot . '/components/com_alfa/layouts' : $component . '/site/layouts';
// The module's line is its own layout (default_line.php), which draws the line's controls.
$module = (string) file_get_contents($cartTmpl . '/default_line.php');
$cartPage = (string) file_get_contents($siteTmpl . '/cart/default_cart_items.php');
$productPage = (string) file_get_contents($siteLayouts . '/cart/quantity.php');
$check('[SL4] ★ one stepper and one remove button: the product page, the cart page and the cart module draw them through cart.stepper and cart.line_remove only, with no copy of their own; a product\'s stepper names the product, as a listing shows one on each card', [
    'product page' => [substr_count($productPage, "Layout::render('cart.stepper'"), substr_count($productPage, 'class="stepper'), substr_count($productPage, 'stepper-btn'), substr_count($productPage, "'name' => (string) (\$item->name ?? '')")],
    'cart page' => [substr_count($cartPage, "Layout::render('cart.stepper'"), substr_count($cartPage, "Layout::render('cart.line_remove'"), substr_count($cartPage, 'stepper-btn'), substr_count($cartPage, 'class="cart-item-remove')],
    'cart module' => [substr_count($module, "Layout::render('cart.stepper'"), substr_count($module, "Layout::render('cart.line_remove'"), substr_count($module, 'stepper-btn'), substr_count($module, 'class="cart-item-remove')],
], ['product page' => [1, 0, 0, 1], 'cart page' => [1, 1, 0, 0], 'cart module' => [1, 1, 0, 0]]);

// The two layouts drawn, with a name a screen reader must read whole and markup must not break on.
$siteLanguage = parse_ini_file($installed ? $docroot . '/language/en-GB/com_alfa.ini' : $component . '/site/languages/en-GB/com_alfa.ini') ?: [];
// The site's words as Joomla loads them: from the site once installed; from the repository's file, laid out in a folder
// of the run's own as Joomla's language folder (the repository keeps it under site/languages), removed after.
$wordsRoot = $installed ? $docroot : sys_get_temp_dir() . '/alfa-look-words-' . bin2hex(random_bytes(4));

if (!$installed) {
    mkdir($wordsRoot . '/language/en-GB', 0700, true);
    copy($component . '/site/languages/en-GB/com_alfa.ini', $wordsRoot . '/language/en-GB/com_alfa.ini');
}

\Joomla\CMS\Factory::getLanguage()->load('com_alfa', $wordsRoot);

if (!$installed) {
    require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
    ProcessEnd::removeTree($wordsRoot);
}
$draw = static function (string $layout, array $displayData) use ($siteLayouts): string {
    ob_start();
    (static function (array $displayData, string $file): void {
        include $file;
    })($displayData, $siteLayouts . '/cart/' . $layout . '.php');

    return (string) ob_get_clean();
};
$name = 'Tee "Blue" & Co';
$lineStepper = $draw('stepper', ['line' => true, 'name' => $name, 'value' => 5, 'min' => 1, 'max' => 5, 'step' => 1]);
$pageStepper = $draw('stepper', ['line' => false, 'name' => '', 'value' => 1, 'min' => 1, 'max' => '', 'step' => 1]);
$remove = $draw('line_remove', ['name' => $name]);
$labels = static fn (string $html): array => preg_match_all('~aria-label="([^"]*)"~', $html, $found) ? array_map(static fn (string $label): string => html_entity_decode($label, ENT_QUOTES, 'UTF-8'), $found[1]) : [];
$check('[SL4] ★ drawn: a cart line\'s -, box and + and its remove name the line\'s product (escaped); one given no product is named plainly; buttons are buttons, not a form\'s submit; the icon is hidden', [
    $labels($lineStepper),
    $labels($pageStepper),
    $labels($remove),
    preg_match('~title="Remove from the cart: Tee &quot;Blue&quot; &amp; Co"~', $remove),
    substr_count($lineStepper . $pageStepper . $remove, 'type="button"'),
    [str_contains($lineStepper, 'data-action="cart-item-decrement"'), str_contains($lineStepper, 'data-action="cart-item-quantity"'), str_contains($lineStepper, ' disabled'), str_contains($pageStepper, 'data-action="cart-decrement"'), str_contains($pageStepper, 'data-action="cart-item')],
    preg_match('~<svg [^>]*aria-hidden="true"~', $remove),
    array_map(static fn (string $key): bool => str_contains((string) ($siteLanguage[$key] ?? ''), '%s'), ['COM_ALFA_QUANTITY_DECREMENT_OF', 'COM_ALFA_QUANTITY_LABEL_OF', 'COM_ALFA_QUANTITY_INCREMENT_OF', 'COM_ALFA_CART_LINE_REMOVE']),
], [
    ['Decrease the quantity: ' . $name, 'Quantity: ' . $name, 'Increase the quantity: ' . $name],
    ['Decrease quantity', 'Quantity', 'Increase quantity'],
    ['Remove from the cart: ' . $name],
    1,
    5,
    [true, true, true, true, false],
    1,
    [true, true, true, true],
]);

$check('[SL4] ★ no button of the cart module\'s drawer or the cart page\'s lines without a name, and no icon in a button read out', [
    'cart module' => $unnamed($cartTmpl . '/default_items.php'),
    'cart page' => array_intersect_key($unnamed($siteTmpl . '/cart/default_cart_items.php'), ['unnamed' => 0, 'icons' => 0]),
], ['cart module' => ['unnamed' => 0, 'icons' => 0, 'buttons' => 1], 'cart page' => ['unnamed' => 0, 'icons' => 0]]);

// SL5
echo "SL5 the cart's Complete Order keeps its words in every state, and the footer lines up with the rows\n";
$check('[SL5] ★ the button names its colour and no underline for every state a template colours links in, one class and one state inside :where(); the rows, the header\'s sides and the footer keep the panel\'s one inner spacing', [
    $rule($cart, ':where(.mod-alfa-cart) .cart-checkout:is(:hover, :focus, :visited, :active)'),
    str_contains($rule($cart, ':where(.mod-alfa-cart)'), '--alfa-cart-inset:'),
    str_contains($rule($cart, ':where(.mod-alfa-cart) .cart-item-outer'), 'padding: var(--alfa-cart-inset);'),
    str_contains($rule($cart, ':where(.mod-alfa-cart) .cart-header'), 'padding: 30px var(--alfa-cart-inset);'),
    str_contains($rule($cart, ':where(.mod-alfa-cart) .cart-footer'), 'padding: var(--alfa-cart-inset);'),
], ['color: var(--alfa-cart-cta-color); text-decoration: none;', true, true, true, true]);

if ($browser === '') {
    $noBrowser('[SL5]');
} else {
    /** The contrast of two colours as Chrome computes them (rgb(), rgba() or color(srgb ...)), as WCAG counts it. */
    $contrast = static function (string $a, string $b): float {
        $luminance = static function (string $colour): float {
            if (preg_match('/color\(srgb ([\d.]+) ([\d.]+) ([\d.]+)/', $colour, $m) === 1) {
                $rgb = [(float) $m[1], (float) $m[2], (float) $m[3]];
            } elseif (preg_match('/rgba?\((\d+), (\d+), (\d+)/', $colour, $m) === 1) {
                $rgb = [(int) $m[1] / 255, (int) $m[2] / 255, (int) $m[3] / 255];
            } else {
                return -1.0;
            }

            $linear = array_map(static fn (float $c): float => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);

            return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
        };
        [$x, $y] = [$luminance($a), $luminance($b)];

        return $x < 0 || $y < 0 ? 0.0 : (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    };
    // A template's links as Chameleon colours them: its own colours, light and dark (a light blue on the dark scheme,
    // the owner's second case on the light grey button), and an underline on hover and focus.
    $template = '<style>:root { --tpl-link-color: rgb(37, 99, 235); --tpl-link-hover-color: rgb(30, 58, 138); }'
        . ' :root[data-theme="dark"] { --tpl-link-color: rgb(147, 197, 253); --tpl-link-hover-color: rgb(191, 219, 254); }'
        . ' a, a:visited { color: var(--tpl-link-color); } a:hover, a:focus { color: var(--tpl-link-hover-color); text-decoration: underline; }</style>';
    $read = <<<'JS'
(() => {
    const button = document.querySelector('.cart-checkout');
    const style = getComputedStyle(button);
    return JSON.stringify({hover: button.matches(':hover'), focus: button.matches(':focus'), colour: style.color, background: style.backgroundColor, underline: style.textDecorationLine});
})()
JS;
    $lines = <<<'JS'
(() => {
    const pad = (selector) => { const s = getComputedStyle(document.querySelector(selector)); return [s.paddingTop, s.paddingRight, s.paddingBottom, s.paddingLeft]; };
    const left = (selector) => Math.round(document.querySelector(selector).getBoundingClientRect().left);
    return JSON.stringify({footer: pad('.cart-footer'), row: pad('.cart-item-outer'), button: left('.cart-checkout'), content: left('.cart-item-details')});
})()
JS;
    $states = [];

    foreach (['light' => ['light', ''], 'dark' => ['dark', ''], 'light, the shop\'s own dark button' => ['light', ' style="--mod-alfa-cart-checkout-color: rgb(31, 41, 55);"']] as $case => [$theme, $style]) {
        $html = $page(
            $sheetLink($shopMedia . '/css/site/tokens.min.css') . $template . $sheetLink($cartSheet),
            '<div class="alfa-app mod-alfa-cart fromRight"' . $style . '>'
            . '<dialog class="mod-alfa-cart-data cart--visible"><div class="mod-alfa-cart-data-inner">'
            . '<div class="cart-header"><span>Cart</span><button class="close-btn" aria-label="Close">x</button></div>'
            . '<div class="cart-body"><ul class="cart-list"><li class="cart-item-outer"><div class="cart-item-details"><span class="cart-item-name">A product</span></div></li></ul></div>'
            . '<div class="cart-footer"><div class="totals-row"><span>Total</span><span>10.00</span></div><a class="cart-checkout" href="#checkout">Complete Order</a></div>'
            . '</div></dialog></div>',
            "document.documentElement.setAttribute('data-theme', '{$theme}');",
        );
        $states[$case] = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab) use ($read, $lines, $contrast): array {
            // Opened as the module opens it, nothing focused and the mouse away: the button at rest.
            $tab->evaluate("document.querySelector('dialog').showModal(); document.activeElement && document.activeElement.blur(); true");
            $rest = json_decode((string) $tab->evaluate($read), true);
            $box = json_decode((string) $tab->evaluate("JSON.stringify(document.querySelector('.cart-checkout').getBoundingClientRect())"), true);
            $tab->call('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => $box['x'] + $box['width'] / 2, 'y' => $box['y'] + $box['height'] / 2]);
            $tab->wait(50);
            $hovered = json_decode((string) $tab->evaluate($read), true);
            $tab->call('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => 1, 'y' => 1]);
            $tab->evaluate("document.querySelector('.cart-checkout').focus(); true");
            $tab->wait(50);
            $focused = json_decode((string) $tab->evaluate($read), true);
            $sides = json_decode((string) $tab->evaluate($lines), true);
            $state = static fn (array $now, string $which): array => [
                $now[$which], $now['colour'] === $rest['colour'], $contrast($now['colour'], $now['background']) >= 4.5, $now['underline'],
            ];

            return [
                'hovered' => $state($hovered, 'hover'),
                'focused' => $state($focused, 'focus'),
                'footer' => [$sides['footer'] === $sides['row'], $sides['button'] === $sides['content']],
            ];
        }, $theme) ?? 'not measured';
    }

    $want = ['hovered' => [true, true, true, 'none'], 'focused' => [true, true, true, 'none'], 'footer' => [true, true]];
    $check('[SL5] ★ measured under a template\'s link colours: hovered and focused, the button keeps its words\' colour, readable on it (4.5 to 1) and not underlined; the footer\'s padding is the rows\' on every side and the button starts where a row\'s content does; light, dark, and light with the shop\'s own dark button', $states, [
        'light' => $want, 'dark' => $want, 'light, the shop\'s own dark button' => $want,
    ]);
}

// SL6
echo "SL6 the other links drawn as buttons keep their look in every state\n";
$generalSheet = $flat($shopMedia . '/css/site/general.css');
$itemSheet = $flat($shopMedia . '/css/site/item.css');
$check('[SL6] ★ Choose options names its words\' colour and no underline for hover, focus, visited and active; the actions no underline, one class and one state inside :where()', [
    $rule($itemSheet, ':where(.alfa-app) .item-cart-btn:is(:hover, :focus, :visited, :active)'),
    $rule($itemSheet, ':where(.alfa-app) .item-cart-btn:hover'),
    $rule($generalSheet, ':where(.alfa-app) .action:is(:hover, :focus, :visited, :active)'),
    $rule($generalSheet, ':where(.alfa-app) .action.primary:hover'),
], [
    'color: var(--alfa-action-primary-color); text-decoration: none;',
    'background-color: var(--alfa-action-primary-bg-hover);',
    'text-decoration: none;',
    'background-color: var(--alfa-action-primary-bg-hover); color: var(--alfa-action-primary-color);',
]);

if ($browser === '') {
    $noBrowser('[SL6]');
} else {
    // A template's links, as SL5's: its own colours light and dark, an underline on hover and focus.
    $links = '<style>:root { --tpl-link-color: rgb(37, 99, 235); --tpl-link-hover-color: rgb(30, 58, 138); }'
        . ' :root[data-theme="dark"] { --tpl-link-color: rgb(147, 197, 253); --tpl-link-hover-color: rgb(191, 219, 254); }'
        . ' a, a:visited { color: var(--tpl-link-color); } a:hover, a:focus { color: var(--tpl-link-hover-color); text-decoration: underline; }</style>';
    $look = <<<'JS'
((selector) => {
    const style = getComputedStyle(document.querySelector(selector));
    return JSON.stringify([style.color, style.textDecorationLine]);
})
JS;
    $buttons = ['options' => '.item-cart-btn', 'primary' => '.action.primary', 'secondary' => '.action.secondary'];
    $kept = [];

    foreach (['light', 'dark'] as $theme) {
        $html = $page(
            $sheetLink($shopMedia . '/css/site/tokens.min.css') . $links . $sheetLink($shopMedia . '/css/site/general.min.css') . $sheetLink($shopMedia . '/css/site/item.min.css'),
            '<div class="alfa-app" style="padding: 40px; display: flex; gap: 24px;">'
            . '<a class="item-cart-btn" href="#options">Choose options</a>'
            . '<a class="action primary" href="#cart">View cart</a>'
            . '<a class="action secondary small" href="#edit">Edit</a></div>',
            "document.documentElement.setAttribute('data-theme', '{$theme}');",
        );
        $kept[$theme] = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab) use ($look, $buttons): array {
            $states = [];

            foreach ($buttons as $name => $selector) {
                $read = static fn (): array => json_decode((string) $tab->evaluate('(' . $look . ')(' . json_encode($selector) . ')'), true);
                $tab->call('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => 1, 'y' => 1]);
                $tab->evaluate('document.activeElement && document.activeElement.blur(); true');
                $rest = $read();
                $box = json_decode((string) $tab->evaluate('JSON.stringify(document.querySelector(' . json_encode($selector) . ').getBoundingClientRect())'), true);
                $tab->call('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => $box['x'] + $box['width'] / 2, 'y' => $box['y'] + $box['height'] / 2]);
                $tab->wait(50);
                $hovered = $read();
                $tab->call('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => 1, 'y' => 1]);
                $tab->evaluate('document.querySelector(' . json_encode($selector) . ').focus(); true');
                $tab->wait(50);
                $focused = $read();
                $states[$name] = [$hovered[0] === $rest[0], $hovered[1], $focused[0] === $rest[0], $focused[1]];
            }

            return $states;
        }, $theme) ?? 'not measured';
    }

    $same = ['options' => [true, 'none', true, 'none'], 'primary' => [true, 'none', true, 'none'], 'secondary' => [true, 'none', true, 'none']];
    $check('[SL6] ★ measured under a template\'s link colours: hovered and focused, Choose options and the actions keep their words\' colour and are not underlined; light and dark', $kept, [
        'light' => $same, 'dark' => $same,
    ]);
}

echo "\nstorefront look: {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

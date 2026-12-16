<?php

/**
 * THE STOREFRONT'S SHARED CONTROLS CAN BE USED WITHOUT A MOUSE AND WITHOUT SIGHT.
 * Found on the storefront of build 71: the cart module's drawer had no name and its button did not say its count; a
 * change of quantity or a removal, on the cart page and in the drawer, drew the cart anew and dropped the keyboard's
 * focus to the page's start, and nothing told a screen reader what the cart said; the added-to-cart card closed with
 * the focus lost; the product's lightbox spoke English whatever the page's language, took no focus and gave none
 * back; the gallery's dots were mouse-only; a value out of stock was only struck through, and a hidden radio showed
 * no focus; a payment or shipping method's name was read twice, its list had no name; the filters' counts sat
 * outside their labels, every group's Reset and every subcategory opener had the same name, the dropdown's remove
 * buttons spoke English, a refresh applied on submit was silent; the search box had no name, its Escape threw the
 * focus away and its count was never said; the sliders did not say which dot is current; the cart rules' goals drew
 * in fixed colours. Found later (G99e): the customer's orders put Joomla's page navigation, a named region of its own,
 * inside a second one of the same name; the component's search never said how many results it found, and its
 * no-results notice sat inside its list of results, where only options belong; the filters' price thumbs were read as
 * bare numbers, and nothing said the filters were loading.
 *   [SA1] ★ every control drawn as the shop's layouts draw it has a name and hides its icon: the cart module's
 *         button (its name with its count) and drawer, the card's name, the method lists and their images, the
 *         option templates (out of stock said), the filters (counts in labels, named resets and openers, icons
 *         hidden, the status line in both modes, the dropdown's remove buttons named), the search (box, results,
 *         status line, spinner, a maker's link, the suggestions a plain group), the sliders' current dot, the cart
 *         rules' goals from the palette, the customer's orders' pages in Joomla's one navigation region; and each new
 *         word is in the language files.
 *   [SA2] ★ measured in headless Chrome: Alfa.cartRedraw keeps the keyboard's focus on the control that had it
 *         (its line found again by its id, a removed line's place taken by the next, a control now off handing it
 *         to its line's first, a radio found by its value), leaves focus outside alone, and Alfa.cartRefill gives
 *         it to the emptied cart; Alfa.cartSay reads out through one region there from the start.
 *   [SA3] ★ measured in headless Chrome, the cart module's own script on the shop's own stepper and remove button:
 *         the drawer is a dialog named Cart; + keeps the focus on the line's +, the cart's words are said and the
 *         button's name says the new count; removing a line hands the focus to the next line's remove button;
 *         Escape closes the drawer and gives the focus back to the button.
 *   [SA4] ★ measured in headless Chrome: the added-to-cart card says its name and, closed from inside, gives the
 *         focus back to the Add button; the lightbox is a modal dialog named in the page's language, takes the focus
 *         on its close button and gives it back to the image on Escape; the gallery's dots are buttons named with
 *         their image, the current one marked; the search box keeps the focus when Escape closes its results.
 *   [SA5] ★ measured in headless Chrome, the component's search as its layout draws it: a region beside the input,
 *         outside the panel, says how many results the list shows, or that nothing matched (a completion offered
 *         alone is no result); with no match the notice shows beside the list, never in it, the list is hidden and
 *         the input not expanded; Escape empties the words. An override made before keeps working as it did.
 *   [SA6] ★ the filters' price slider says each thumb's price as the shop writes it: a context's currency is the one
 *         it names (PriceContext::currency(), the price engine's too); the component's Alfa.formatMoney writes an
 *         amount as Currency::format() does, for every rounding, separator and pattern; the module passes the
 *         visitor's currency and its script needs the component's. Measured in headless Chrome, the module's own
 *         script: each thumb says its price, moved too, the single price's extra unit read as the price; while the
 *         filters load, the facets and the results say they are busy, until the last answer is in.
 * The measurements run where Chrome is (tests/harness/HeadlessChrome.php); where it is not, the rest runs, and the
 * suite's last line says "skipped: environment" with the checks not measured, exit 2 (skipped, never passed), unless a
 * check failed (exit 1). Nothing is written but the measured pages, in the system temp folder, removed.
 *   php tests/listing/storefront-access-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/storefront-access-suite.php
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
$root = $installed ? $docroot : $component;
$site = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
$shopMedia = $installed ? $docroot . '/media/com_alfa' : $component . '/media';
// A module's files: its templates where Joomla installs the module, its media under media/<module>.
$module = static fn (string $name, string $path): string => str_starts_with($path, 'media/')
    ? ($installed ? $docroot . '/media/' . $name . '/' . substr($path, 6) : $component . '/modules/' . $name . '/' . $path)
    : $root . '/modules/' . $name . '/' . $path;
$choice = $root . '/plugins/alfa-item-fields/choice';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_dir($shopMedia . '/js/site')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no storefront scripts: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
// The component's classes, from this copy: the shop's prices and currencies (SA6).
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $site . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $installed ? $docroot . '/administrator/components/com_alfa/src' : $component . '/administrator/src');

require_once __DIR__ . '/../harness/HeadlessChrome.php';
require_once __DIR__ . '/../harness/InstallCompare.php';
$browser = HeadlessChrome::binary();
// The en-GB files the package's manifests list, where this copy holds them: on a site where Joomla installs them, a
// site module's under language/, a plugin's under administrator/language/.
$languageFiles = InstallCompare::ownLanguageFiles(root: $root, repository: !$installed);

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
/** The checks that need Chrome, where there is none: said once, on the suite's last line. */
$unmeasured = [];
$noBrowser = static function (string $arm) use (&$unmeasured): void {
    $unmeasured[] = $arm;
};
$read = static fn (string $file): string => is_file($file) ? (string) file_get_contents($file) : '';
$has = static fn (string $text, string $pattern): bool => preg_match($pattern, $text) === 1;

// The words of the en-GB files, as a shop's language reads them: the component's site file and each extension's own.
$english = [
    'component' => $installed ? $docroot . '/language/en-GB/com_alfa.ini' : $component . '/site/languages/en-GB/com_alfa.ini',
    'cart' => 'mod_alfa_cart.ini',
    'filters' => 'mod_alfa_filters.ini',
    'search' => 'mod_alfa_search.ini',
    'choice' => 'plg_alfa-item-fields_choice.ini',
];
$english = array_map(static fn (string $file): string => str_contains($file, '/') ? $file : (string) current(array_filter($languageFiles, static fn (string $path): bool => basename($path) === $file)), $english);
$words = array_map(static fn (string $file): array => is_file($file) ? (parse_ini_file($file) ?: []) : [], $english);

// SA1
echo "SA1 every shared control is named and hides its icon\n";
$check('[SA1] the words are read from the en-GB files the manifests list, where this copy holds them', array_keys(array_filter($english, static fn (string $file): bool => !is_file($file))), []);

$cartButton = $read($module('mod_alfa_cart', 'tmpl/default.php'));
$cartScript = $read($module('mod_alfa_cart', 'media/js/cart.js'));
$check('[SA1] ★ the cart module: its button\'s name says its count and the script writes it again; its picture is hidden; the drawer is named Cart', [
    $has($cartButton, '~class="cart-toggler" aria-label="<\?php echo htmlspecialchars\(sprintf\(\$countedLabel, \(int\) \$togglerCounter\)~'),
    $has($cartButton, '~data-label-counted=~'),
    $has($cartButton, '~HtmlHelper::image\(\$imageFile, \'\', \[\'aria-hidden\' => \'true\'\]\)~'),
    $has($cartButton, '~<span aria-hidden="true">\' \. \$imageInline~'),
    $has($cartButton, '~<svg fill="currentColor"[^>]*aria-hidden="true"~'),
    $has($cartButton, '~<dialog class="mod-alfa-cart-data"[^\n]*aria-label="<\?php echo htmlspecialchars\(Text::_\(\'MOD_ALFA_CART_TOGGLER\'\)~'),
    $has($cartScript, "~cartToggler\.setAttribute\('aria-label', counted\.replace\('%d'~"),
    [$words['cart']['MOD_ALFA_CART_TOGGLER_ITEMS'] ?? null, $words['cart']['MOD_ALFA_CART_TOGGLER_QUANTITY'] ?? null],
], [true, true, true, true, true, true, true, ['Cart, products: %d', 'Cart, pieces: %d']]);

$card = $read($site . '/layouts/cart/added.php');
$messages = $read($site . '/layouts/cart/messages.php');
$check('[SA1] ★ the added-to-cart card is named by its title in each outcome, a notice says it through the page\'s one region (no live region drawn with its words), a rejection is an alert; the cart\'s message slot is no live region either', [
    substr_count($card, 'aria-labelledby="alfa-cart-added-title"'),
    substr_count($card, 'id="alfa-cart-added-title"'),
    substr_count($card, 'role="status"') + substr_count($card, 'aria-live'),
    substr_count($card, 'role="alert"'),
    $has($messages, '~data-cart-messages role=~'),
], [3, 3, 0, 1, false]);

$methodImage = $read($site . '/layouts/methods/image.php');
$shipments = $read($site . '/tmpl/cart/default_select_shipment.php');
$payments = $read($site . '/tmpl/cart/default_select_payment.php');
$cartForm = $read($site . '/tmpl/cart/default_cart_form.php');
$check('[SA1] ★ a method\'s name is read once (its image says only what the shop wrote on it); each list of methods is a radio group named by its heading', [
    $has($methodImage, '~\$alt = trim\(\(string\) \(\$image->alt \?\? \'\'\)\);~'),
    $has($methodImage, "~displayData\['title'\]~"),
    $has($shipments, '~data-cart-shipments role="radiogroup" aria-labelledby="cart-shipment-heading"~') && $has($cartForm, '~<h4 id="cart-shipment-heading">~'),
    $has($payments, '~data-cart-payments role="radiogroup" aria-labelledby="cart-payment-heading"~') && $has($cartForm, '~<h4 id="cart-payment-heading">~'),
], [true, false, true, true]);

$itemSheet = $read($shopMedia . '/css/site/item.css');
$optionTemplates = array_map(static fn (string $name): string => $read($choice . '/tmpl/' . $name . '.php'), ['item-swatches', 'item-cards', 'item-radio']);
$check('[SA1] ★ a value out of stock is said, not only struck through, in the swatches, the cards and the radios and buttons; a hidden radio shows the keyboard\'s focus on what draws it', [
    array_map(static fn (string $template): int => substr_count($template, "Text::sprintf('PLG_ALFA_ITEM_FIELDS_CHOICE_OUT_OF_STOCK_OF', \$value->display_name)"), $optionTemplates),
    str_contains((string) ($words['choice']['PLG_ALFA_ITEM_FIELDS_CHOICE_OUT_OF_STOCK_OF'] ?? ''), '%s'),
    $has($itemSheet, '~\.variant-options--buttons \.variant-option:has\(> input:focus-visible\),\s*:where\(\.alfa-app\) \.variant-swatch:has\(> input:focus-visible\) \.variant-swatch-chip,\s*:where\(\.alfa-app\) \.variant-card:has\(> input:focus-visible\) \{\s*outline: 2px solid var\(--alfa-selected\);~'),
], [[1, 1, 1], true, true]);

$filtersPanel = $read($module('mod_alfa_filters', 'tmpl/default.php'));
$filtersGroups = $read($module('mod_alfa_filters', 'tmpl/default_filters.php'));
$filtersField = $read($module('mod_alfa_filters', 'tmpl/default_field.php'));
$filtersForm = $read($module('mod_alfa_filters', 'tmpl/default_form_content.php'));
$filtersScript = $read($module('mod_alfa_filters', 'media/js/filters.js'));
$filtersAll = $filtersPanel . $filtersGroups . $filtersField . $filtersForm;
$check('[SA1] ★ the filters: every count inside its label, each Reset and each subcategory opener named with its group or category, the icons hidden, the status line in both modes, the dropdown\'s remove buttons named in the page\'s language', [
    'counts outside a label' => preg_match_all('~</label>\s*(?:<\?php[^?]*\?>\s*)?<span class="af-count">|\'</label>\';\s*\n\s*if \(!empty\(\$product_count\)\)~', $filtersAll),
    // The category tree, the field's checkboxes and chips, the stock, the makers.
    'counts inside a label' => preg_match_all('~ <span class="af-count">\((?:<\?= \(int\) \$(?:value|optionCountShown|stockCounts)|\' \. \$product_count)~', $filtersAll),
    'resets named' => [$has($filtersGroups, "~Text::sprintf\('MOD_ALFAFILTERS_FILTER_RESET_OF', \\\$groupLabel\)~"), $has($filtersForm, "~class=\"af-price-reset\" aria-label=\"<\?= htmlspecialchars\(Text::sprintf\('MOD_ALFAFILTERS_FILTER_RESET_OF', Text::_\('MOD_ALFAFILTERS_FILTER_PRICE'\)\)~")],
    'opener named' => [$has($filtersGroups, "~Text::sprintf\('MOD_ALFAFILTERS_TOGGLE_SUBCATEGORIES_OF', \\\$category->name\)~"), $has($filtersGroups, '~aria-controls="\' \. \$inputId \. \'-children"~'), $has($filtersGroups, '~class="af-children" id="\' \. \$inputId \. \'-children"~')],
    'icons hidden' => [$has($read($module('mod_alfa_filters', 'tmpl/default_arrow.php')), '~<svg class="af-arrow-icon"[^>]*aria-hidden="true"~'), $has($filtersPanel, '~<svg viewBox="0 0 24 24"[^>]*aria-hidden="true"~'), $has($filtersPanel, '~<img src="<\?=htmlspecialchars\(\$imageFile, ENT_QUOTES, \'UTF-8\'\)\?>" alt="">~'), $has($filtersPanel, '~<span aria-hidden="true"><\?= \$svg_close_button \?></span>~')],
    'status line in both modes' => [$has($filtersPanel, '~<\?php if \(\$dynamic_filtering\) : \?>\s*<p class="af-results-status"~'), $has($filtersPanel, '~<p class="af-results-status" role="status" data-af-results-status></p>~'), $has($filtersScript, '~!this\.config\?\.dynamicFiltering && this\.resultsStatus~')],
    'dropdown remove named' => [$has($filtersField, "~data-remove-label=\"<\?= \\\$esc\(Text::_\('MOD_ALFAFILTERS_FILTER_SELECT_REMOVE'\)\) \?>\"~"), $has($filtersScript, '~removeItemLabelText: select\.dataset\.removeLabel~')],
    'words' => array_map(static fn (string $key): bool => str_contains((string) ($words['filters'][$key] ?? ''), '%s'), ['MOD_ALFAFILTERS_FILTER_RESET_OF', 'MOD_ALFAFILTERS_TOGGLE_SUBCATEGORIES_OF', 'MOD_ALFAFILTERS_FILTER_SELECT_REMOVE']),
], [
    'counts outside a label' => 0,
    'counts inside a label' => 5,
    'resets named' => [true, true],
    'opener named' => [true, true, true],
    'icons hidden' => [true, true, true, true],
    'status line in both modes' => [false, true, true],
    'dropdown remove named' => [true, true],
    'words' => [true, true, true],
]);

$searchBox = $read($module('mod_alfa_search', 'tmpl/default.php'));
$searchResults = $read($module('mod_alfa_search', 'tmpl/result.php'));
$searchScript = $read($module('mod_alfa_search', 'media/js/searchbar.js'));
$check('[SA1] ★ the search: the box named, its results a named region, a status line that says the count or the error in the page\'s language, the spinner and the marks hidden, a maker\'s result a link, the suggestions a group of buttons', [
    $has($searchBox, '~class="searchbar".*?aria-label="<\?php echo htmlspecialchars\(Text::_\(\'MOD_ALFA_SEARCH_SEARCHBAR_PLACEHOLDER\'\)~s'),
    $has($searchBox, '~class="searchbar-popup"[^\n]*role="region"\s+aria-label="<\?php echo htmlspecialchars\(Text::_\(\'MOD_ALFA_SEARCH_RESULTS_LABEL\'\)~s'),
    $has($searchBox, '~<p class="search-status" role="status" data-search-status></p>~'),
    $has($searchBox, '~class="loading-img"[^\n]*aria-hidden="true"~'),
    $has($searchScript, "~this\.say\(data\.message~") && $has($searchScript, '~this\.say\(message\);~'),
    preg_match_all("~showError\('[A-Z]~", $searchScript),
    $has($searchResults, '~search-no-results-icon" aria-hidden="true"~') && $has($searchScript, '~search-error-icon" aria-hidden="true"~'),
    $has($searchResults, '~<a class="search-manufacturer-item" href="~'),
    [$has($searchResults, '~role="listbox"|role="option"~'), $has($searchResults, '~class="search-suggestions" role="group"~')],
    $has($searchScript, '~closeSearch\(\) \{[^}]*searchInput\.blur\(\)~'),
    isset($words['search']['MOD_ALFA_SEARCH_RESULTS_LABEL']),
], [true, true, true, true, true, 0, true, true, [false, true], false, true]);

$orders = $read($site . '/tmpl/orders/default.php');
$check('[SA1] ★ the customer\'s orders: its pages in the one navigation region Joomla\'s pagination prints, named, and none of ours around it', [
    substr_count($orders, '<nav'),
    substr_count($orders, '$this->pagination->getPagesLinks()'),
    $has($read($docroot . '/layouts/joomla/pagination/links.php'), "~<nav class=\"pagination__wrapper\" aria-label=\"<\\?php echo Text::_\\('JLIB_HTML_PAGINATION'\\)~"),
], [0, 1, true]);

$sliders = [
    'catalog' => $read($module('mod_alfa_catalog', 'media/js/catalog.js')),
    'easy articles' => $read($module('mod_easy_articles', 'media/js/articles.js')),
];
$progress = $read($site . '/layouts/cart/rules_progress.php');
$check('[SA1] ★ the sliders mark their current dot for a screen reader; the cart rules\' goals draw from the palette, their marks and bar hidden as the words say it all', [
    array_map(static fn (string $script): int => substr_count($script, "dot.setAttribute('aria-current', 'true')") + substr_count($script, "dot.removeAttribute('aria-current')"), $sliders),
    preg_match_all('~#[0-9a-fA-F]{3,6}\b~', $progress),
    [substr_count($progress, '<span aria-hidden="true">'), $has($progress, '~class="cart-rule-goal-bar" aria-hidden="true"~')],
    $has($read($shopMedia . '/css/site/cart.css'), '~\.cart-rule-goal-checklist > li\[data-done\] \{\s*color: var\(--alfa-success-color\);~'),
], [['catalog' => 2, 'easy articles' => 2], 0, [2, true], true]);

$check('[SA1] ★ the component\'s new words are in its language file', array_map(
    static fn (string $key): bool => isset($words['component'][$key]),
    ['COM_ALFA_LIGHTBOX_LABEL', 'COM_ALFA_CARD_IMAGES_SHOW', 'COM_ALFA_CLOSE', 'COM_ALFA_CART_LINE_REMOVE', 'COM_ALFA_QUANTITY_DECREMENT_OF'],
), [true, true, true, true, true]);

// The pages the measurements open: the shop's own scripts in them, Joomla's script options and words stood in for.
$script = static fn (string $file, bool $module = false): string => '<script' . ($module ? ' type="module"' : '') . '>' . $read($file) . '</script>';
$joomla = static fn (array $text): string => '<script>window.Joomla = { getOptions: (key, fallback) => ({ "system.paths": { base: "" }, "csrf.token": "t" })[key] ?? fallback, Text: { _: (key) => (' . json_encode($text) . ')[key] ?? key } };</script>';
$page = static fn (string $head, string $body): string => '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">' . $head . '</head><body>' . $body . '</body></html>';

// The shop's own stepper and remove button, as its layouts draw them.
\Joomla\CMS\Factory::getLanguage();
$draw = static function (string $layout, array $displayData) use ($site): string {
    ob_start();
    (static function (array $displayData, string $file): void {
        include $file;
    })($displayData, $site . '/layouts/cart/' . $layout . '.php');

    return (string) ob_get_clean();
};
$line = static fn (int $id, string $name, int $quantity, int $max, string $tag = 'li'): string => '<' . $tag . ' class="cart-item-outer" data-item-id="' . $id . '" data-line-id="' . $id . '">'
    . ($tag === 'tr' ? '<td>' : '') . '<span class="cart-item-name">' . $name . '</span>'
    . $draw('stepper', ['line' => true, 'name' => $name, 'value' => $quantity, 'min' => 1, 'max' => $max, 'step' => 1])
    . $draw('line_remove', ['name' => $name]) . ($tag === 'tr' ? '</td>' : '') . '</' . $tag . '>';

// SA2
echo "SA2 the cart keeps the keyboard's focus and says its words\n";

if ($browser === '') {
    $noBrowser('[SA2]');
} else {
    $lines = static fn (array $rows, string $said = ''): string => '<div class="cart-lines" data-cart-items><table><tbody>'
        . implode('', array_map(static fn (array $row): string => $line($row[0], $row[1], $row[2], $row[3], 'tr'), $rows)) . '</tbody></table>'
        . '<div class="cart-messages" data-cart-messages>' . $said . '</div></div>';
    $all = [[11, 'Tee', 2, 5], [12, 'Mug', 1, 5], [13, 'Cap', 1, 5]];
    $methods = static fn (): string => '<div class="cart-methods" data-cart-shipments role="radiogroup"><input type="radio" name="shipment_method" value="4"><input type="radio" name="shipment_method" value="5"></div>';
    $states = [
        'same' => $lines($all, 'The quantity was limited.'),
        'gone' => $lines([[11, 'Tee', 2, 5], [13, 'Cap', 1, 5]]),
        'off' => $lines([[11, 'Tee', 2, 5], [12, 'Mug', 5, 5], [13, 'Cap', 1, 5]]),
        'methods' => $methods(),
    ];
    $html = $page(
        $script($shopMedia . '/js/site/cart/redraw.min.js'),
        '<button id="outside">Outside</button><div data-cart-outer>' . $lines($all) . $methods() . '</div>'
        . '<script>window.STATES = ' . json_encode($states) . ';</script>',
    );
    $measured = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $where = <<<'JS'
            (() => { const at = document.activeElement; const line = at.closest('[data-line-id]');
              return (line ? line.getAttribute('data-line-id') + ' ' : '') + (at.getAttribute('data-action') || at.getAttribute('name') + '=' + at.value || at.tagName); })()
            JS;
        $redraw = static fn (string $focus, string $state, string $part = '[data-cart-items]'): string => "(() => { document.querySelector('" . $focus . "').focus();"
            . " Alfa.cartRedraw(document.querySelector('" . $part . "'), STATES['" . $state . "']); return " . $where . '; })()';
        $out = [
            'region there from the start' => $tab->evaluate("(() => { const live = document.querySelector('[data-cart-said]'); return live ? live.getAttribute('role') + ' ' + JSON.stringify(live.textContent) : 'none'; })()"),
            'the same line' => $tab->evaluate($redraw('[data-line-id=\"12\"] [data-action=\"cart-item-increment\"]', 'same')),
            'a removed line' => $tab->evaluate($redraw('[data-line-id=\"12\"] [data-action=\"cart-item-remove\"]', 'gone')),
        ];
        $tab->evaluate("Alfa.cartRedraw(document.querySelector('[data-cart-items]'), STATES['same'])");
        $out['a control now off'] = $tab->evaluate($redraw('[data-line-id=\"12\"] [data-action=\"cart-item-increment\"]', 'off'));
        $out['a radio'] = $tab->evaluate($redraw('[name=\"shipment_method\"][value=\"5\"]', 'methods', '[data-cart-shipments]'));
        $out['focus outside'] = $tab->evaluate("(() => { document.getElementById('outside').focus(); Alfa.cartRedraw(document.querySelector('[data-cart-items]'), STATES['same']); return document.activeElement.id; })()");
        $out['an emptied cart'] = $tab->evaluate("(() => { document.querySelector('[data-action=\"cart-item-remove\"]').focus(); Alfa.cartRefill(document.querySelector('[data-cart-outer]'), '<p>Empty</p>'); return document.activeElement.hasAttribute('data-cart-outer') + ' ' + document.activeElement.getAttribute('tabindex'); })()");
        $tab->evaluate("Alfa.cartSay('The quantity was limited.')");
        $tab->wait(150);
        $out['said'] = $tab->evaluate("document.querySelector('[data-cart-said]').textContent");

        return $out;
    });
    $check('[SA2] ★ measured: the focus stays on its control after the cart is drawn anew, goes to the line that took a removed one\'s place, to its line\'s first control when its own is off, to the same radio; focus outside stays; an emptied cart takes it; the words are said through one region there from the start', $measured, [
        'region there from the start' => 'status ""',
        'the same line' => '12 cart-item-increment',
        'a removed line' => '13 cart-item-remove',
        'a control now off' => '12 cart-item-decrement',
        'a radio' => 'shipment_method=5',
        'focus outside' => 'outside',
        'an emptied cart' => 'true -1',
        'said' => 'The quantity was limited.',
    ]);
}

// SA3
echo "SA3 the cart module's drawer\n";

if ($browser === '') {
    $noBrowser('[SA3]');
} else {
    $drawer = static fn (array $rows, int $count, string $said = ''): string => '<div class="mod-alfa-cart-data-inner" data-cart-items="' . $count . '">'
        . '<div class="cart-header"><span class="cart-quantity-label">' . $count . ' Items</span><button type="button" class="close-btn" aria-label="Close">x</button></div>'
        . '<div class="cart-messages" data-cart-messages>' . $said . '</div>'
        . '<ul class="cart-list">' . implode('', array_map(static fn (array $row): string => $line($row[0], $row[1], $row[2], $row[3]), $rows)) . '</ul></div>';
    $answers = [
        '11:3' => ['tmpl' => $drawer([[11, 'Tee', 3, 5], [12, 'Mug', 1, 5], [13, 'Cap', 1, 5]], 3, 'Only 3 left.'), 'total_items' => 3, 'total_quantity' => 5],
        '12:0' => ['tmpl' => $drawer([[11, 'Tee', 3, 5], [13, 'Cap', 1, 5]], 2), 'total_items' => 2, 'total_quantity' => 4],
    ];
    $html = $page(
        $joomla([]) . '<link rel="stylesheet" href="file://' . $shopMedia . '/css/site/tokens.min.css"><link rel="stylesheet" href="file://' . $module('mod_alfa_cart', 'media/css/cart.min.css') . '">'
        . '<script>window.ANSWERS = ' . json_encode($answers) . '; window.fetch = async (url, options) => { const body = new URLSearchParams(options && options.body ? options.body : "");'
        . ' const answer = ANSWERS[body.get("id_line") + ":" + body.get("quantity")]; return { ok: !!answer, statusText: "", json: async () => ({ success: true, data: answer }) }; };</script>'
        . $script($shopMedia . '/js/site/cart/redraw.min.js') . $script($module('mod_alfa_cart', 'media/js/cart.min.js'), true),
        '<div class="alfa-app mod-alfa-cart mod-alfa-cart-1 fromRight" data-mod-cart-outer data-on-add="refresh">'
        . '<button type="button" class="cart-toggler" aria-label="Cart, products: 3" data-label-counted="Cart, products: %d" aria-haspopup="dialog" aria-expanded="false" aria-controls="mod-alfa-cart-drawer-1" data-counter="3" data-counter-mode="items">Cart</button>'
        . '<dialog class="mod-alfa-cart-data" id="mod-alfa-cart-drawer-1" aria-label="Cart">' . $drawer([[11, 'Tee', 2, 5], [12, 'Mug', 1, 5], [13, 'Cap', 1, 5]], 3) . '</dialog></div>',
    );
    $measured = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $at = "(() => { const at = document.activeElement; const line = at.closest('[data-line-id]'); return (line ? line.getAttribute('data-line-id') + ' ' : '') + (at.getAttribute('data-action') || at.className); })()";
        $tab->evaluate("(() => { const toggler = document.querySelector('.cart-toggler'); toggler.focus(); toggler.click(); })()");
        $tab->wait(400);
        $out = ['open' => $tab->evaluate("(() => { const drawer = document.querySelector('dialog'); return drawer.open + ' ' + drawer.getAttribute('aria-label'); })()")];
        $tab->evaluate("(() => { const plus = document.querySelector('[data-line-id=\"11\"] [data-action=\"cart-item-increment\"]'); plus.focus(); plus.click(); })()");
        $tab->wait(500);
        $out['after +'] = $tab->evaluate($at);
        $out['said'] = $tab->evaluate("document.querySelector('[data-cart-said]').textContent");
        $out['button'] = $tab->evaluate("document.querySelector('.cart-toggler').getAttribute('aria-label')");
        $tab->evaluate("(() => { const remove = document.querySelector('[data-line-id=\"12\"] [data-action=\"cart-item-remove\"]'); remove.focus(); remove.click(); })()");
        $tab->wait(500);
        $out['after remove'] = $tab->evaluate($at);
        $out['count'] = $tab->evaluate("document.querySelector('.cart-toggler').getAttribute('aria-label')");
        $tab->key('Escape');
        $tab->wait(1200);
        $out['after Escape'] = $tab->evaluate("document.querySelector('dialog').open + ' ' + document.activeElement.className");

        return $out;
    });
    $check('[SA3] ★ measured: the drawer is a dialog named Cart; + keeps the focus on the line\'s +, the cart\'s words are said, the button says the new count; a removed line hands the focus to the next line\'s remove; Escape closes the drawer and gives the focus back to the button', $measured, [
        'open' => 'true Cart',
        'after +' => '11 cart-item-increment',
        'said' => 'Only 3 left.',
        'button' => 'Cart, products: 3',
        'after remove' => '13 cart-item-remove',
        'count' => 'Cart, products: 2',
        'after Escape' => 'false cart-toggler',
    ]);
}

// SA4
echo "SA4 the card, the lightbox, the gallery's dots and the search box\n";

if ($browser === '') {
    $noBrowser('[SA4]');
} else {
    $cardHtml = '<div class="alfa-app cart-added" data-cart-added data-outcome="added" data-timeout="0" aria-labelledby="alfa-cart-added-title" tabindex="-1">'
        . '<div class="cart-added-card"><div class="cart-added-header"><span class="cart-added-title" id="alfa-cart-added-title">Added to your cart</span>'
        . '<button type="button" class="cart-added-close" data-action="cart-added-close" aria-label="Close">x</button></div></div></div>';
    $html = $page(
        $joomla([]) . '<script>window.fetch = async () => ({ ok: true, redirected: false, headers: { get: () => "application/json" }, json: async () => ({ success: true, data: { added: ' . json_encode($cardHtml) . ' } }) });</script>'
        . $script($shopMedia . '/js/site/cart/redraw.min.js') . $script($shopMedia . '/js/site/cart/addtocart.min.js'),
        '<div data-item-id="7"><form data-item-form><input type="number" name="quantity" value="1"></form>'
        . '<button class="item-cart-btn" data-action="cart-add" data-add-url="file:///index.php?option=com_alfa&amp;task=cart.addtocart" data-label-adding="Adding..." data-label-added="Added">Add to cart</button></div>',
    );
    $cardMeasured = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $tab->evaluate("(() => { const add = document.querySelector('[data-action=\"cart-add\"]'); add.focus(); add.click(); })()");
        $tab->wait(400);
        $out = ['said' => $tab->evaluate("document.querySelector('[data-cart-said]').textContent")];
        $tab->evaluate("(() => { const close = document.querySelector('.cart-added-close'); close.focus(); close.click(); })()");
        $tab->wait(700);
        $out['after close'] = $tab->evaluate("(document.querySelector('[data-cart-added]') ? 'card ' : '') + document.activeElement.getAttribute('data-action')");

        return $out;
    });

    $images = '<div class="alfa-app" id="alfa-app" data-view="item"><div class="item-images-wrapper"><div class="main-images navigation-controls">'
        . '<a class="item-image" href="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2240%22 height=%2240%22/%3E"><img alt="Tee, image 1" width="40" height="40" src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2240%22 height=%2240%22/%3E"></a>'
        . '<a class="item-image" href="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2241%22 height=%2241%22/%3E"><img alt="Tee, image 2" width="40" height="40" src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2241%22 height=%2241%22/%3E"></a>'
        . '</div><div class="thumbnail-images keen-slider"><img class="item-image" alt="Tee, image 1" width="20" height="20"><img class="item-image" alt="Tee, image 2" width="20" height="20"></div></div></div>';
    $html = $page(
        $joomla(['COM_ALFA_LIGHTBOX_LABEL' => 'Εικόνες', 'COM_ALFA_CLOSE' => 'Κλείσιμο', 'COM_ALFA_CARD_IMAGES_PREVIOUS' => 'Προηγούμενη', 'COM_ALFA_CARD_IMAGES_NEXT' => 'Επόμενη', 'COM_ALFA_CARD_IMAGES_SHOW' => 'Εικόνα %1$d από %2$d'])
        . '<link rel="stylesheet" href="file://' . $shopMedia . '/css/libraries/glightbox.min.css">'
        . $script($shopMedia . '/js/libraries/keen-slider.min.js') . $script($shopMedia . '/js/libraries/glightbox.min.js') . $script($shopMedia . '/js/site/item/item.min.js'),
        $images,
    );
    $galleryMeasured = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $out = ['dots' => $tab->evaluate("[...document.querySelectorAll('.dots .dot')].map((dot) => dot.tagName + ' ' + dot.getAttribute('type') + ' ' + dot.getAttribute('aria-label') + ' ' + (dot.getAttribute('aria-current') || '-'))")];
        $tab->evaluate("(() => { const opener = document.querySelector('.main-images .item-image'); opener.focus(); opener.click(); })()");
        $tab->wait(900);
        $out['open'] = $tab->evaluate("(() => { const box = document.getElementById('glightbox-body'); return box ? [box.getAttribute('role'), box.getAttribute('aria-modal'), box.getAttribute('aria-label'), box.querySelector('.gclose').getAttribute('aria-label'), box.querySelector('.gnext').getAttribute('aria-label'), document.activeElement.classList.contains('gclose')] : null; })()");
        $tab->key('Escape');
        $tab->wait(1200);
        $out['after Escape'] = $tab->evaluate("(document.getElementById('glightbox-body') ? 'open ' : '') + (document.activeElement.matches('.main-images .item-image') ? 'the image' : document.activeElement.tagName)");

        return $out;
    });

    $html = $page(
        $script($module('mod_alfa_search', 'media/js/searchbar.min.js')),
        '<div class="alfa-app alfasearch-wrapper"><form data-minchars="2" data-action="/search" data-error="Error" data-too-long="Too long"><div class="search-container">'
        . '<input type="search" class="searchbar" aria-label="Search" value="tee"></div></form>'
        . '<div class="searchbar-popup active" tabindex="-1" role="region" aria-label="Search results"><button type="button" class="search-suggestion">tee shirt</button></div>'
        . '<p class="search-status" role="status" data-search-status></p></div>',
    );
    $searchMeasured = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $tab->evaluate("document.querySelector('.search-suggestion').focus()");
        $tab->key('Escape');
        $tab->wait(200);

        return [$tab->evaluate("document.activeElement.className + ' ' + document.querySelector('.searchbar-popup').classList.contains('active')")];
    });

    $check('[SA4] ★ measured: the added-to-cart card says its name and, closed from inside, gives the focus back to the Add button', $cardMeasured, [
        'said' => 'Added to your cart',
        'after close' => 'cart-add',
    ]);
    $check('[SA4] ★ measured: the gallery\'s dots are buttons named with their image, the current one marked; the lightbox is a modal dialog named in the page\'s language, its focus on its close button, and Escape gives the focus back to the image', $galleryMeasured, [
        'dots' => ['BUTTON button Εικόνα 1 από 2 true', 'BUTTON button Εικόνα 2 από 2 -'],
        'open' => ['dialog', 'true', 'Εικόνες', 'Κλείσιμο', 'Επόμενη', true],
        'after Escape' => 'the image',
    ]);
    $check('[SA4] ★ measured: Escape on the search\'s results closes them and puts the focus back in the search box', $searchMeasured, ['searchbar false']);
}

// SA5
echo "SA5 the component's search says what it found\n";

if ($browser === '') {
    $noBrowser('[SA5]');
} else {
    // The layout as the shop draws it, its words from the component's en-GB file.
    $searchTemplates = strtr((static function (string $file): string {
        ob_start();
        include $file;

        return (string) ob_get_clean();
    })($site . '/layouts/search/enhance_templates.php'), array_map(static fn (mixed $word): string => htmlspecialchars((string) $word, ENT_QUOTES, 'UTF-8'), $words['component']));
    $answers = [
        'tee' => ['query' => 'tee', 'sections' => ['products' => [['name' => 'Tee', 'url' => '#1', 'description' => 'Cotton'], ['name' => 'Tee two', 'url' => '#2']]], 'suggestions' => [['text' => 'tee shirt']], 'redirect' => null],
        'zzz' => ['query' => 'zzz', 'sections' => [], 'suggestions' => [], 'redirect' => null],
        'teee' => ['query' => 'teee', 'sections' => [], 'suggestions' => [['text' => 'tee']], 'redirect' => null],
    ];
    $html = $page(
        '<script>window.Joomla = { getOptions: (key) => key === "com_alfa.search" ? { url: "file:///search", minChars: 2 } : null };'
        . ' window.ANSWERS = ' . json_encode($answers) . '; window.fetch = async (url) => ({ json: async () => ({ data: ANSWERS[decodeURIComponent(url.split("q=")[1])] }) });</script>'
        . '<link rel="stylesheet" href="file://' . $shopMedia . '/css/site/tokens.min.css"><link rel="stylesheet" href="file://' . $shopMedia . '/css/site/search.min.css">'
        . $script($shopMedia . '/js/site/search/enhance.min.js'),
        '<form><div class="search-host"><input type="text" name="filter[search]" aria-label="Search" data-search-enhance="1"></div></form>' . $searchTemplates,
    );
    $searchSays = static fn (string $html): mixed => HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $state = "(() => { const input = document.querySelector('[data-search-enhance]'); const status = document.querySelector('[role=\"status\"]');"
            . " const panel = document.querySelector('.search-enhance'); const list = document.getElementById(input.getAttribute('aria-controls') || '-'); const notice = document.querySelector('.search-empty');"
            . " return { said: status ? status.textContent : null, beside: status ? !(panel && panel.contains(status)) : null, expanded: input.getAttribute('aria-expanded'),"
            . " list: list ? list.getAttribute('role') + (list.hidden || (panel && panel.hidden) ? ' hidden' : ' shown') : null, options: list ? list.querySelectorAll('[role=\"option\"]').length : 0,"
            . " notice: notice ? (notice.closest('[role=\"listbox\"]') ? 'in the list' : 'beside it') + (notice.offsetParent ? ' shown' : ' hidden') : null }; })()";
        $type = static fn (string $words): string => "(() => { const input = document.querySelector('[data-search-enhance]'); input.focus(); input.value = '{$words}'; input.dispatchEvent(new Event('input', { bubbles: true })); })()";
        $tab->evaluate($type('tee'));
        $tab->wait(700);
        $out = ['found' => $tab->evaluate($state)];
        $tab->evaluate($type('teee'));
        $tab->wait(700);
        $out['offered'] = $tab->evaluate($state);
        $tab->evaluate($type('zzz'));
        $tab->wait(700);
        $out['nothing'] = $tab->evaluate($state);
        $tab->key('Escape');
        $tab->wait(200);
        $out['closed'] = $tab->evaluate($state);

        return $out;
    });
    $searchSaid = $searchSays($html);
    // An override of the layout made before the list had a slot of its own: its panel is the list, it has no region
    // for the words, and it keeps working as it did.
    $before = (string) preg_replace(
        ['~<template data-search-enhance-template="panel">.*?</template>~s', '~<template data-search-enhance-template="status">.*?</template>~s'],
        ['<template data-search-enhance-template="panel"><div class="alfa-app search-enhance" role="listbox" aria-label="Search results" hidden></div></template>', ''],
        $html,
    );
    $check('[SA5] the page of an override made before: the panel the list, no slot for it, no status fragment', [
        substr_count($before, 'role="listbox" aria-label="Search results" hidden></div>'), substr_count($before, 'data-search-enhance-slot="options"'), substr_count($before, 'data-search-enhance-template="status"'),
    ], [1, 0, 0]);
    $searchBefore = $searchSays($before);
    $check('[SA5] ★ measured: the count said beside the input, out of the panel (a completion alone is no result); with no match the notice beside the list, not in it, the list hidden and the input not expanded; Escape empties the words', $searchSaid, [
        'found' => ['said' => 'Results: 2', 'beside' => true, 'expanded' => 'true', 'list' => 'listbox shown', 'options' => 3, 'notice' => null],
        'offered' => ['said' => 'Nothing matched your search.', 'beside' => true, 'expanded' => 'true', 'list' => 'listbox shown', 'options' => 1, 'notice' => null],
        'nothing' => ['said' => 'Nothing matched your search.', 'beside' => true, 'expanded' => 'false', 'list' => 'listbox hidden', 'options' => 0, 'notice' => 'beside it shown'],
        'closed' => ['said' => '', 'beside' => true, 'expanded' => 'false', 'list' => 'listbox hidden', 'options' => 0, 'notice' => 'beside it hidden'],
    ]);
    $check('[SA5] measured: an override made before keeps its panel as the list, the notice in it, and says nothing', array_map(
        static fn (?array $state): ?array => $state === null ? null : array_intersect_key($state, ['said' => 0, 'expanded' => 0, 'list' => 0, 'notice' => 0]),
        (array) $searchBefore,
    ), [
        'found' => ['said' => null, 'expanded' => 'true', 'list' => 'listbox shown', 'notice' => null],
        'offered' => ['said' => null, 'expanded' => 'true', 'list' => 'listbox shown', 'notice' => null],
        'nothing' => ['said' => null, 'expanded' => 'true', 'list' => 'listbox shown', 'notice' => 'in the list shown'],
        'closed' => ['said' => null, 'expanded' => 'false', 'list' => 'listbox hidden', 'notice' => 'in the list hidden'],
    ]);
}

// SA6
echo "SA6 the filters' price slider says its prices, and the filters say they load\n";

// Currencies as #__alfa_currencies holds them: a comma for decimals, a symbol first, none, three, no thousands mark.
$currencyRows = [
    7 => ['id' => 7, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => '€', 'decimal_place' => '2', 'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number} {symbol}'],
    8 => ['id' => 8, 'name' => 'Dollar', 'code' => 'USD', 'number' => 840, 'symbol' => '$', 'decimal_place' => '2', 'decimal_separator' => '.', 'thousand_separator' => ',', 'format_pattern' => '{symbol}{number}'],
    9 => ['id' => 9, 'name' => 'Yen', 'code' => 'JPY', 'number' => 392, 'symbol' => '¥', 'decimal_place' => '0', 'decimal_separator' => '.', 'thousand_separator' => ',', 'format_pattern' => '{symbol}{number}'],
    10 => ['id' => 10, 'name' => 'Dinar', 'code' => 'KWD', 'number' => 414, 'symbol' => 'KD', 'decimal_place' => '3', 'decimal_separator' => '.', 'thousand_separator' => ' ', 'format_pattern' => '{number} {symbol}'],
    11 => ['id' => 11, 'name' => 'Franc', 'code' => 'CHF', 'number' => 756, 'symbol' => 'CHF', 'decimal_place' => '2', 'decimal_separator' => '.', 'thousand_separator' => '', 'format_pattern' => '{symbol} {number}'],
];
$currencies = array_map(static fn (array $row): \Alfa\Component\Alfa\Site\Service\Pricing\Currency => \Alfa\Component\Alfa\Site\Service\Pricing\Currency::fromDatabase((object) $row), $currencyRows);
// Known to the currencies' own store by their ids, as a page that read them has them: no database is asked.
$currencyStore = new ReflectionProperty(\Alfa\Component\Alfa\Site\Service\Pricing\Currency::class, 'cache');
$currencyStore->setValue(null, array_combine(array_map(static fn (int $id): string => 'id_' . $id, array_keys($currencies)), $currencies) + $currencyStore->getValue());
$context = \Alfa\Component\Alfa\Site\Service\Pricing\PriceContext::forIndex(currencyId: 8, placeId: 0, usergroupId: 0);
$engineCurrency = new ReflectionMethod(\Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine::class, 'getCurrency');
$check('[SA6] ★ a context\'s currency is the one it names, for the price engine too', [
    $context->currency()->getCode(),
    $context->withCurrency(9)->currency()->getCode(),
    $engineCurrency->invoke((new ReflectionClass(\Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine::class))->newInstanceWithoutConstructor(), $context)->getCode(),
], ['USD', 'JPY', 'USD']);

$filtersDispatcher = $read($root . '/modules/mod_alfa_filters/src/Dispatcher/Dispatcher.php');
$filtersAssets = json_decode($read($module('mod_alfa_filters', 'media/joomla.asset.json')), true) ?: [];
$shopAssets = json_decode($read($shopMedia . '/joomla.asset.json'), true) ?: [];
$assetOf = static fn (array $registry, string $name, string $type): ?array => array_values(array_filter($registry['assets'] ?? [], static fn (array $asset): bool => $asset['name'] === $name && $asset['type'] === $type))[0] ?? null;
$check('[SA6] ★ the module passes the visitor\'s currency to its script, which needs the component\'s money script', [
    $has($filtersDispatcher, '~\$currency = PriceContext::fromSession\(\)->currency\(\)->toArray\(\);~'),
    $has($filtersDispatcher, "~'    currency:         ' \. json_encode\(\\\$currency, JSON_HEX_TAG~"),
    $assetOf($filtersAssets, 'mod_alfa_filters', 'script')['dependencies'] ?? null,
    $assetOf($shopAssets, 'com_alfa.site.money', 'script')['uri'] ?? null,
], [true, true, ['com_alfa.site.money'], 'com_alfa/site/money.min.js']);

if ($browser === '') {
    $noBrowser('[SA6]');
} else {
    $amounts = [0, 12, 0.5, 1.005, 2.675, 999.995, -0.004, -0.005, -1234.5, 1234567.891];
    $cases = [];
    $written = [];

    foreach ($currencies as $currency) {
        foreach ($amounts as $amount) {
            $cases[] = [$amount, $currency->toArray()];
            $written[] = $currency->format((float) $amount);
        }
    }

    $euro = $currencies[7]->toArray();
    $priceBlock = static fn (int $id, int $min, int $max): string => '<div class="mod-alfa-filters-wrapper" data-module-id="' . $id . '"><div class="filters-loading-overlay"></div>'
        . '<form name="alfaFilterForm" data-filters-action="file:///filters" data-action="file:///items"><div class="af-form-content"><div class="af-price"><fieldset class="af-price-fieldset">'
        . '<button type="button" class="af-price-reset">Reset</button><div class="af-range"><div class="af-range-track"></div><div class="af-range-highlight"></div>'
        . '<input type="range" class="af-range-min" name="filter[price_min]" aria-label="Minimum price" min="' . $min . '" max="' . $max . '" value="' . $min . '">'
        . '<input type="range" class="af-range-max" name="filter[price_max]" aria-label="Maximum price" min="' . $min . '" max="' . $max . '" value="' . $max . '"></div>'
        . '<input type="number" class="af-price-min" min="' . $min . '" max="' . $max . '" value="' . $min . '" step="0.01"><input type="number" class="af-price-max" min="' . $min . '" max="' . $max . '" value="' . $max . '" step="0.01">'
        . '</fieldset></div></div></form></div>';
    $html = $page(
        '<script>window.alfaFiltersModules = { 5: { dynamicFiltering: true, responsiveChange: 800, fixedPos: 0, currency: ' . json_encode($euro) . ' },'
        . ' 6: { dynamicFiltering: true, responsiveChange: 800, fixedPos: 0, currency: ' . json_encode($euro) . ' } };'
        . ' window.CASES = ' . json_encode($cases) . '; window.PENDING = [];'
        . ' window.fetch = (url, options) => new Promise((resolve, reject) => { options?.signal?.addEventListener("abort", () => reject(new DOMException("aborted", "AbortError"))); PENDING.push({ url, resolve }); });'
        . ' window.answer = () => { while (PENDING.length) { const asked = PENDING.shift(); asked.resolve(asked.url.startsWith("file:///filters")'
        . ' ? { ok: true, json: async () => ({ success: true, data: { html: document.querySelector("[data-module-id=\'5\'] .af-form-content").innerHTML, priceRange: { min: 10, max: 1500 } } }) }'
        . ' : { ok: true, text: async () => "<div id=\'alfa-app\' data-view=\'items\'>new</div>" }); } };</script>'
        . $script($shopMedia . '/js/site/money.min.js') . $script($module('mod_alfa_filters', 'media/js/filters.min.js')),
        $priceBlock(5, 10, 1500) . $priceBlock(6, 40, 40) . '<div class="alfa-app" id="alfa-app" data-view="items">old</div>',
    );
    $sliderSaid = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab): array {
        $thumbs = "(id) => [...document.querySelectorAll('[data-module-id=\"' + id + '\"] input[type=range]')].map((thumb) => thumb.getAttribute('aria-valuetext'))";
        $busy = "(() => [document.querySelector('[data-module-id=\"5\"] .af-form-content').getAttribute('aria-busy'), document.getElementById('alfa-app').getAttribute('aria-busy'),"
            . " document.querySelector('[data-module-id=\"5\"] .filters-loading-overlay').classList.contains('is-active')])()";
        $out = [
            'written' => $tab->evaluate('CASES.map(([amount, currency]) => Alfa.formatMoney(amount, currency))'),
            'first' => $tab->evaluate("({$thumbs})(5)"),
            'single' => $tab->evaluate("({$thumbs})(6)"),
        ];
        $tab->evaluate("(() => { const thumb = document.querySelector('[data-module-id=\"5\"] .af-range-min'); thumb.value = 25; thumb.dispatchEvent(new Event('input', { bubbles: true })); })()");
        $out['moved'] = $tab->evaluate("({$thumbs})(5)");
        $change = "document.querySelector('[data-module-id=\"5\"] .af-range-min').dispatchEvent(new Event('change', { bubbles: true }))";
        $tab->evaluate($change);
        $tab->wait(100);
        $out['loading'] = $tab->evaluate($busy);
        $tab->evaluate($change);
        $tab->wait(200);
        $out['the first ended, the second loads'] = $tab->evaluate($busy);
        $tab->evaluate('answer()');
        $tab->wait(300);
        $out['answered'] = $tab->evaluate($busy);
        $out['answered, the results'] = $tab->evaluate("document.getElementById('alfa-app').textContent");

        return $out;
    });
    $check('[SA6] ★ measured: Alfa.formatMoney writes each amount as Currency::format() does, in every currency', ($sliderSaid['written'] ?? null) === $written ? 'as the server' : ($sliderSaid['written'] ?? null), 'as the server');
    $check('[SA6] ★ measured: each thumb says its price in the shop\'s writing, moved too, the single price\'s extra unit read as the price; loading, the facets and the results are busy until the last answer is in', array_diff_key((array) $sliderSaid, ['written' => 0]), [
        'first' => ['10,00 €', '1.500,00 €'],
        'single' => ['40,00 €', '40,00 €'],
        'moved' => ['25,00 €', '1.500,00 €'],
        'loading' => ['true', 'true', true],
        'the first ended, the second loads' => ['true', 'true', true],
        'answered' => [null, null, false],
        'answered, the results' => 'new',
    ]);
}

echo "\nstorefront access: {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

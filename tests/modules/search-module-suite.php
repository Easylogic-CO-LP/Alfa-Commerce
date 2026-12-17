<?php

/**
 * THE SHOP'S SEARCH BOXES AND THE ESCAPE KEY: THE FIRST PRESS CLOSES THE OPEN RESULTS AND GOES NO FURTHER, EVERY OTHER
 * BELONGS TO THE PAGE.
 *
 * A box may stand in a window of the page's own, a native dialog or popover (a header whose search opens in a panel),
 * or one a script makes, which hears the key on its element. Such a window closes on Escape, unless the key is stopped.
 * The search module stopped it whenever its box held the focus, with nothing of its own open, so the window never
 * closed; the product list's suggestions never stopped it, so one press closed them and the window together, and the
 * browser emptied a search field.
 *
 *   [SM1] ★ the module's own layout and script in headless Chrome, inside a page's dialog and inside its popover, the
 *         box holding the focus and no results open: the key is left alone and the window closes, at the first press.
 *   [SM2] ★ with results open: the first press closes them, the window and what was typed stay, the focus is in the
 *         box; the next press is left to the page; with the focus on a result, the first press closes them and brings
 *         the focus back to the box.
 *   [SM3] ★ the shop's other windows on the same page, none of them open (the cart module's drawer, the stock alert
 *         window, the added to cart card): none stops the key. The drawer, open, closes on it with its own movement,
 *         and a second press while it closes does not open it again; the card leaves on it and stops nothing.
 *   [SM4] ★ the same rule for the suggestions of the product list's search (media com_alfa, search/enhance.js), drawn
 *         by the shop's own fragments (layout search.enhance_templates), the notice that nothing matched among them.
 *   [SM5] ★ and for a template's own box and fragments: a search field, which the browser empties on Escape, and a
 *         panel that is the list itself, as an override made before the list had a part of its own.
 *
 * The measurements run where Chrome is (tests/harness/HeadlessChrome.php); where it is not, the suite's last line says
 * "skipped: environment", exit 2 (skipped, never passed). Joomla is not booted: the words are their keys (a stand-in of
 * Text), the search is answered by the page, and nothing is written but the measured page, in the system temp folder,
 * removed.
 *
 *   php tests/modules/search-module-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/search-module-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Joomla\CMS\Language {
    // The words: each key as itself.
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }
    }
}

namespace {
    PHP_SAPI === 'cli' or exit;
    \define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    require_once $docroot . '/libraries/vendor/autoload.php';
    require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';

    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $component = \dirname(__DIR__, 2);
    $installed = !is_dir($component . '/administrator/src');
    $place = $installed
        ? ['layout' => $docroot . '/modules/mod_alfa_search/tmpl/default.php', 'search' => $docroot . '/media/mod_alfa_search/js/searchbar.js',
            'cart' => $docroot . '/media/mod_alfa_cart/js/cart.js', 'media' => $docroot . '/media/com_alfa',
            'fragments' => $docroot . '/components/com_alfa/layouts/search/enhance_templates.php', 'form' => $docroot . '/components/com_alfa/src/Helper/GetForm.php']
        : ['layout' => $component . '/modules/mod_alfa_search/tmpl/default.php', 'search' => $component . '/modules/mod_alfa_search/media/js/searchbar.js',
            'cart' => $component . '/modules/mod_alfa_cart/media/js/cart.js', 'media' => $component . '/media',
            'fragments' => $component . '/site/layouts/search/enhance_templates.php', 'form' => $component . '/site/src/Helper/GetForm.php'];
    require_once $place['form'];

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

    echo "The shop's search boxes and the Escape key\n" . str_repeat('=', 70) . "\n";

    // One box as the module's layout draws it.
    $box = static function (int $id) use ($place): string {
        $module = (object) ['id' => $id];
        $params = new \Joomla\Registry\Registry();
        $formAction = '#results';
        $ajaxAction = '/search';
        $currentSearch = '';
        ob_start();
        include $place['layout'];

        return (string) ob_get_clean();
    };
    $script = static fn (string $file): string => '<script src="file://' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '"></script>';
    // A page with its own two windows, each with a search box and a button that opens it, and what else stands on the
    // page. Every Escape is noted once the page is done with it: stopped or not, and how many of the two windows heard
    // it on their own element, as a window made by a script listens for it.
    $page = static fn (string $inDialog, string $inPopover, string $more): string => '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Search</title>'
        . '<script>window.Joomla = { getOptions: (name, fallback) => name === "com_alfa.search" ? { url: "/search?format=json", minChars: 2 } : fallback }; window.stopped = []; window.heard = 0;'
        . 'window.fetch = async (url) => { const q = new URL(url, "https://shop.example").searchParams.get("q");'
        . ' const said = q === null ? { success: true, message: "1 product", data: { html: "<a class=\"search-product-item\" href=\"#tee\">Tee</a>" } }'
        . ' : { success: true, data: { query: q, redirect: null, suggestions: [], sections: q === "zzz" ? {} : { products: [{ name: "Tee", url: "#tee", description: "A tee" }] } } };'
        . ' return new Response(JSON.stringify(said), { status: 200, headers: { "Content-Type": "application/json" } }); };'
        . 'window.addEventListener("keydown", (event) => { if (event.key === "Escape") { setTimeout(() => window.stopped.push(event.defaultPrevented)); } }, true);</script>'
        . '</head><body>'
        . '<button id="open-dialog" type="button">Dialog</button><button id="open-popover" type="button">Popover</button>'
        . '<dialog id="page-dialog">' . $inDialog . '</dialog><div id="page-popover" popover>' . $inPopover . '</div>' . $more
        . '<script>document.getElementById("open-dialog").addEventListener("click", () => document.getElementById("page-dialog").showModal());'
        . 'document.getElementById("open-popover").addEventListener("click", () => document.getElementById("page-popover").showPopover());'
        . 'for (const name of ["page-dialog", "page-popover"]) { document.getElementById(name).addEventListener("keydown", (event) => { if (event.key === "Escape") { window.heard++; } }); }</script>'
        . '</body></html>';
    // A box walked in both windows: nothing open; results found; the first press; the next; and one from a result. A
    // box is named by its field, its results while they are open, and one of them.
    $walk = static function (HeadlessChromeTab $tab, string $field, string $results, string $result): array {
        $state = <<<JS
(() => {
    const dialog = document.getElementById('page-dialog'), popover = document.getElementById('page-popover');
    const root = popover.matches(':popover-open') || !dialog.open && window.which === 'popover' ? popover : dialog;
    const input = root.querySelector('{$field}');
    const heard = window.heard;
    window.heard = 0;
    return JSON.stringify({
        window: dialog.open || popover.matches(':popover-open'),
        results: root.querySelector('{$results}') !== null,
        typed: input.value,
        inBox: document.activeElement === input,
        stopped: window.stopped.splice(0),
        heard,
    });
})()
JS;
        $read = static fn (): array => (array) json_decode((string) $tab->evaluate($state), true);
        $escape = static function () use ($tab, $read): array {
            $tab->key('Escape');
            $tab->wait(80);

            return $read();
        };
        // The button that opens the window pressed as a person does, then the empty box given the focus.
        $open = static function (string $which) use ($tab, $field): void {
            $tab->evaluate("window.which = '{$which}'; document.getElementById('open-{$which}').focus(); true");
            $tab->key('Enter');
            $tab->evaluate("(() => { const input = document.querySelector('#page-{$which} {$field}'); input.value = ''; input.focus(); return true; })()");
            $tab->wait(80);
        };
        $type = static function (string $word) use ($tab): void {
            foreach (str_split($word) as $letter) {
                $tab->key($letter);
            }

            // A box waits up to 300 ms for the typing to end.
            $tab->wait(700);
        };
        $seen = [];

        foreach (['dialog', 'popover'] as $which) {
            $open($which);
            $seen[$which]['opened'] = $read();
            $seen[$which]['nothing open'] = $escape();
            $open($which);
            $type('tee');
            $seen[$which]['found'] = $read();
            $seen[$which]['first'] = $escape();
            $seen[$which]['next'] = $escape();
            // The browser may take a press to empty a search field: the window closes at the one after at the latest.
            $seen[$which]['last'] = $seen[$which]['next']['window'] ? $escape() : $seen[$which]['next'];
            $tab->evaluate("document.getElementById('page-dialog').close(); document.getElementById('page-popover').hidePopover(); true");
            $open($which);
            $type('tee');
            $tab->evaluate("document.querySelector('#page-{$which} {$result}').focus(); true");
            $seen[$which]['from a result'] = $escape();
            $tab->evaluate("document.getElementById('page-dialog').close(); document.getElementById('page-popover').hidePopover(); true");
            $open($which);
            $type('zzz');
            $seen[$which]['nothing found'] = [$read(), $escape()];
            $tab->evaluate("document.getElementById('page-dialog').close(); document.getElementById('page-popover').hidePopover(); true");
            $tab->wait(80);
        }

        return $seen;
    };
    $of = static fn (array $one, string ...$names): array => array_map(static fn (string $name): mixed => $one[$name] ?? null, $names);
    $judge = static function (string $arm, string $whose, array $seen) use ($check, $of): void {
        foreach (['dialog', 'popover'] as $which) {
            $one = $seen[$which];
            $check("[{$arm}] ★ {$whose}, in the page's {$which}, the box holding the focus and nothing open: the key is the page's, and the {$which} closes at the first press", [
                $of($one['opened'], 'window', 'results', 'inBox'), $of($one['nothing open'], 'window', 'stopped', 'heard'),
            ], [[true, false, true], [false, [false], 1]]);
            $check("[{$arm}] ★ {$whose}, in the page's {$which}, results open: the first press closes them and goes no further, and the {$which}, the words typed and the focus stay", [
                $of($one['found'], 'window', 'results', 'typed'), $of($one['first'], 'window', 'results', 'typed', 'inBox', 'stopped', 'heard'),
            ], [[true, true, 'tee'], [true, false, 'tee', true, [true], 0]]);
            $check("[{$arm}] ★ {$whose}: the next press is the page's, and the {$which} closes", [$of($one['next'], 'stopped', 'heard'), $one['last']['window']], [[[false], 1], false]);
            $check("[{$arm}] ★ {$whose}, from a result inside the {$which}: the first press closes the results, goes no further, and the focus is back in the box", $of($one['from a result'], 'window', 'results', 'inBox', 'stopped', 'heard'), [true, false, true, [true], 0]);
        }
    };
    $unmeasured = [];
    $measurable = HeadlessChrome::binary() !== '';

    // The module's box, with the shop's other windows on the page, closed.
    $moduleSeen = $measurable ? HeadlessChrome::session($page($box(1), $box(2), '<div class="alfa-app mod-alfa-cart zoomIn" data-mod-cart-outer data-module-id="3">'
        . '<button type="button" class="cart-toggler" data-counter="0" data-counter-mode="items">Cart</button>'
        . '<dialog class="mod-alfa-cart-data"><div class="mod-alfa-cart-data-inner" data-cart-items="0"></div></dialog></div>'
        . $script($place['search']) . $script($place['media'] . '/js/site/cart/redraw.js') . $script($place['cart'])
        . $script($place['media'] . '/js/site/cart/notify.js') . $script($place['media'] . '/js/site/cart/addtocart.js')), static function (HeadlessChromeTab $tab) use ($walk): array {
        $seen = $walk($tab, '.searchbar', '.searchbar-popup.active', '.search-product-item');

        // The cart's drawer open: Escape closes it with its own movement, and a second press while it closes does not
        // open it again (a browser that asks before every close says cancel each time).
        $drawer = <<<'JS'
(() => {
    const drawer = document.querySelector('.mod-alfa-cart dialog');
    return JSON.stringify({ open: drawer.open, visible: drawer.classList.contains('cart--visible') });
})()
JS;
        $tab->evaluate("document.querySelector('.mod-alfa-cart').insertAdjacentHTML('beforeend', '<style>.mod-alfa-cart dialog { opacity: 0; transition: opacity 300ms } .mod-alfa-cart dialog.cart--visible { opacity: 1 }</style>'); document.querySelector('.cart-toggler').focus(); true");
        $tab->key('Enter');
        $tab->wait(400);
        $seen['drawer'][] = json_decode((string) $tab->evaluate($drawer), true);
        $tab->key('Escape');
        $tab->evaluate("document.querySelector('.mod-alfa-cart dialog').dispatchEvent(new Event('cancel', { cancelable: true })); true");
        $tab->wait(500);
        $seen['drawer'][] = json_decode((string) $tab->evaluate($drawer), true);
        $tab->evaluate('window.stopped.splice(0); true');
        // An added to cart card on the page: Escape takes it away, and the key goes on to the page.
        $tab->evaluate("document.body.insertAdjacentHTML('beforeend', '<div data-cart-added data-state=\"open\">Added</div>'); true");
        $tab->key('Escape');
        $tab->wait(700);
        $seen['card'] = json_decode((string) $tab->evaluate("JSON.stringify([document.querySelector('[data-cart-added]') === null, window.stopped.splice(0)])"), true);

        return $seen;
    }) : null;

    if ($moduleSeen === null) {
        $unmeasured = ['[SM1]', '[SM2]', '[SM3]'];
    } else {
        $judge('SM1, SM2', 'the module', $moduleSeen);
        $check('[SM3] ★ the cart\'s drawer, open, closes on Escape, and a second press while it closes does not open it again', $moduleSeen['drawer'], [
            ['open' => true, 'visible' => true], ['open' => false, 'visible' => false],
        ]);
        $check('[SM3] the added to cart card leaves on Escape and stops nothing', $moduleSeen['card'], [true, [false]]);
    }

    // The product list's search with the shop's own fragments, its field as the list's filter form draws it; then a
    // template's own field and fragments.
    $fragments = static function () use ($place): string {
        ob_start();
        include $place['fragments'];

        return (string) ob_get_clean();
    };
    $enhance = $script($place['media'] . '/js/site/search/enhance.js');
    $own = static fn (int $id): string => '<form action="#results"><div class="filter-search-bar"><input type="text" name="filter[search]" id="filter_search_' . $id . '" class="form-control js-stools-search-string" data-search-enhance="true"></div></form>';
    $theirs = static fn (int $id): string => '<form action="#results"><label>Find <input type="search" class="their-field" id="their-field-' . $id . '" data-search-enhance="1"></label></form>';
    $theirFragments = '<template data-search-enhance-template="panel"><ul class="their-panel" role="listbox" hidden></ul></template>'
        . '<template data-search-enhance-template="section-products"><li role="presentation"><div data-search-enhance-slot="rows" role="presentation"></div></li></template>'
        . '<template data-search-enhance-template="row"><a class="their-row" role="option" data-search-enhance-slot="link"><b data-search-enhance-slot="title"></b></a></template>'
        . '<template data-search-enhance-template="empty"><li class="their-empty">Nothing</li></template>';

    foreach ([
        'SM4' => ['the list\'s own search', $page($own(1), $own(2), $fragments() . $enhance), '.js-stools-search-string', '.search-enhance:not([hidden])', '.search-row'],
        'SM5' => ['a template\'s own search', $page($theirs(1), $theirs(2), $theirFragments . $enhance), '.their-field', '.their-panel:not([hidden])', '.their-row'],
    ] as $arm => [$whose, $html, $field, $results, $result]) {
        $seen = $measurable ? HeadlessChrome::session($html, static fn (HeadlessChromeTab $tab): array => $walk($tab, $field, $results, $result)) : null;

        if ($seen === null) {
            $unmeasured[] = "[{$arm}]";

            continue;
        }

        $judge($arm, $whose, $seen);
        $check("[{$arm}] ★ {$whose}, the notice that nothing matched: the first press closes it, the window and the words typed stay", array_map(
            static fn (string $which): array => [$of($seen[$which]['nothing found'][0], 'window', 'results', 'typed'), $of($seen[$which]['nothing found'][1], 'window', 'results', 'typed', 'stopped', 'heard')],
            ['dialog', 'popover'],
        ), array_fill(0, 2, [[true, true, 'zzz'], [true, false, 'zzz', [true], 0]]));
    }

    echo "\nsearch module: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}

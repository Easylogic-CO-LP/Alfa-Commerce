<?php

/**
 * THE SEARCH MODULE'S BOX AND THE ESCAPE KEY: THE FIRST PRESS CLOSES THE OPEN RESULTS, EVERY OTHER BELONGS TO THE PAGE.
 *
 * The box may stand in a window of the page's own, a native dialog or popover (a header whose search opens in a
 * panel). Such a window closes on Escape by the browser, unless a script on the page stops the key. The module stopped
 * it whenever its box held the focus, with nothing of its own open, so the window never closed.
 *
 *   [SM1] ★ the module's own layout and script in headless Chrome, inside a page's dialog and inside its popover, the
 *         box holding the focus and no results open: the key is left alone and the window closes, at the first press.
 *   [SM2] ★ with results open: the first press closes them, the window and what was typed stay, the focus is in the
 *         box; the next press is left to the page; with the focus on a result, the first press closes them and brings
 *         the focus back to the box.
 *   [SM3] ★ the shop's other windows on the same page, none of them open (the cart module's drawer, the stock alert
 *         window, the added to cart card): none stops the key. The drawer, open, closes on it with its own movement,
 *         and a second press while it closes does not open it again; the card leaves on it and stops nothing.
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
            'cart' => $docroot . '/media/mod_alfa_cart/js/cart.js', 'media' => $docroot . '/media/com_alfa']
        : ['layout' => $component . '/modules/mod_alfa_search/tmpl/default.php', 'search' => $component . '/modules/mod_alfa_search/media/js/searchbar.js',
            'cart' => $component . '/modules/mod_alfa_cart/media/js/cart.js', 'media' => $component . '/media'];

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

    echo "The search module and the Escape key\n" . str_repeat('=', 70) . "\n";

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
    // A page with its own two windows, each with a search box, a button that opens each, and the shop's other windows
    // closed. Every Escape is noted as the page finds it once every script heard it: stopped or not.
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Search</title>'
        . '<script>window.Joomla = { getOptions: (name, fallback) => fallback }; window.stopped = [];'
        . 'window.fetch = async () => new Response(JSON.stringify({ success: true, message: "1 product", data: { html: "<a class=\"search-product-item\" href=\"#tee\">Tee</a>" } }), { status: 200, headers: { "Content-Type": "application/json" } });'
        . 'window.addEventListener("keydown", (event) => { if (event.key === "Escape") { window.stopped.push(event.defaultPrevented); } });</script>'
        . '</head><body>'
        . '<button id="open-dialog" type="button">Dialog</button><button id="open-popover" type="button">Popover</button>'
        . '<dialog id="page-dialog">' . $box(1) . '</dialog><div id="page-popover" popover>' . $box(2) . '</div>'
        . '<div class="alfa-app mod-alfa-cart zoomIn" data-mod-cart-outer data-module-id="3"><button type="button" class="cart-toggler" data-counter="0" data-counter-mode="items">Cart</button>'
        . '<dialog class="mod-alfa-cart-data"><div class="mod-alfa-cart-data-inner" data-cart-items="0"></div></dialog></div>'
        . $script($place['search']) . $script($place['media'] . '/js/site/cart/redraw.js') . $script($place['cart'])
        . $script($place['media'] . '/js/site/cart/notify.js') . $script($place['media'] . '/js/site/cart/addtocart.js')
        . '<script>document.getElementById("open-dialog").addEventListener("click", () => document.getElementById("page-dialog").showModal());'
        . 'document.getElementById("open-popover").addEventListener("click", () => document.getElementById("page-popover").showPopover());</script>'
        . '</body></html>';
    $state = <<<'JS'
(() => {
    const dialog = document.getElementById('page-dialog'), popover = document.getElementById('page-popover');
    const root = popover.matches(':popover-open') ? popover : dialog;
    const input = root.querySelector('.searchbar');
    return JSON.stringify({
        window: dialog.open || popover.matches(':popover-open'),
        results: root.querySelector('.searchbar-popup').classList.contains('active'),
        typed: input.value,
        inBox: document.activeElement === input,
        stopped: window.stopped.splice(0),
    });
})()
JS;
    $unmeasured = [];
    $seen = HeadlessChrome::binary() === '' ? null : HeadlessChrome::session($html, static function (HeadlessChromeTab $tab) use ($state): array {
        $read = static fn (): array => (array) json_decode((string) $tab->evaluate($state), true);
        $escape = static function () use ($tab, $read): array {
            $tab->key('Escape');
            $tab->wait(80);

            return $read();
        };
        $open = static function (string $which) use ($tab): void {
            // The button that opens it pressed as a person does, then the box given the focus.
            $tab->evaluate("document.getElementById('open-{$which}').focus(); true");
            $tab->key('Enter');
            $tab->evaluate("document.querySelector('#page-{$which} .searchbar').focus(); true");
            $tab->wait(80);
        };
        $type = static function () use ($tab): void {
            foreach (['t', 'e', 'e'] as $letter) {
                $tab->key($letter);
            }

            // The module waits 300 ms for the typing to end.
            $tab->wait(700);
        };
        $seen = [];

        foreach (['dialog', 'popover'] as $which) {
            $open($which);
            $seen[$which]['opened'] = $read();
            $seen[$which]['nothing open'] = $escape();
            $open($which);
            $type();
            $seen[$which]['found'] = $read();
            $seen[$which]['first'] = $escape();
            $seen[$which]['next'] = $escape();

            // The browser may take a press to empty a search box: the window closes at the one after at the latest.
            $seen[$which]['last'] = $seen[$which]['next']['window'] ? $escape() : $seen[$which]['next'];
            $open($which);
            $tab->evaluate("document.querySelector('#page-{$which} .searchbar').value = ''; true");
            $type();
            $tab->evaluate("document.querySelector('#page-{$which} .search-product-item').focus(); true");
            $seen[$which]['from a result'] = $escape();
            $tab->evaluate("document.getElementById('page-dialog').close(); document.getElementById('page-popover').hidePopover(); true");
            $tab->wait(80);
        }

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
    });

    if ($seen === null) {
        $unmeasured = ['[SM1]', '[SM2]', '[SM3]'];
    } else {
        $of = static fn (array $one, string ...$names): array => array_map(static fn (string $name): mixed => $one[$name] ?? null, $names);

        foreach (['dialog', 'popover'] as $which) {
            $one = $seen[$which];
            $check("[SM1] [SM3] ★ in the page's {$which}, the box holding the focus and nothing open, with the shop's other windows on the page: the key is stopped by none, and the {$which} closes at the first press", [
                $of($one['opened'], 'window', 'results', 'inBox'), $of($one['nothing open'], 'window', 'stopped'),
            ], [[true, false, true], [false, [false]]]);
            $check("[SM2] ★ in the page's {$which}, results open: the first press closes them, and the {$which}, the words typed and the focus stay", [
                $of($one['found'], 'window', 'results', 'typed'), $of($one['first'], 'window', 'results', 'typed', 'inBox', 'stopped'),
            ], [[true, true, 'tee'], [true, false, 'tee', true, [true]]]);
            $check("[SM2] ★ the next press is the page's: stopped by none, and the {$which} closes", [$one['next']['stopped'], $one['last']['window']], [[false], false]);
            $check("[SM2] ★ from a result inside the {$which}: the first press closes the results and the focus is back in the box", $of($one['from a result'], 'window', 'results', 'inBox', 'stopped'), [true, false, true, [true]]);
        }

        $check('[SM3] ★ the cart\'s drawer, open, closes on Escape, and a second press while it closes does not open it again', $seen['drawer'], [
            ['open' => true, 'visible' => true], ['open' => false, 'visible' => false],
        ]);
        $check('[SM3] the added to cart card leaves on Escape and stops nothing', $seen['card'], [true, [false]]);
    }

    echo "\nsearch module: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}

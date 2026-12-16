<?php

/**
 * THE PRODUCTS LIST'S WINDOWS CLOSE AFTER THEIR SAVE & CLOSE, AND ONLY THEN.
 *
 * The price window and the stock window open over the items list in the shared action frame (actions.js). After a save
 * the window's page carries the list's cells of the product, which its script (item-window.js) sends to the list; back
 * from Save & Close it carries the mark that closes it as well. Both buttons read "Save & Close" once and kept the
 * window open. What each button asks of the server: pricing/list-price-suite.php [LW12],
 * inventory/stock-window-suite.php
 * [SW14].
 *
 *   [IW1] ★ back from Save: the list shows the new cells and the window stays open.
 *   [IW2] ★ back from Save & Close: the list has the new cells by the time the window closes, and is not loaded again.
 *   [IW3] ★ back from a refused save, with no cells and no mark: the list is as it was and the window stays open.
 *   [IW4] the window's Close button closes it.
 *   [IW5] ★ a window opened on a page of its own goes to the products after Save & Close, and stays after Save.
 *   [IW6] both windows' pages carry the mark when their view asks for it, and the view asks on a save's way back alone.
 *
 * The list and the windows are pages of the run's own with the shop's two scripts, served from a folder of the run's
 * own on a free local port and opened in headless Chrome: frames send messages only between pages of one address. No
 * Joomla and no database.
 *
 *   php tests/admin/list-windows-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/list-windows-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);

require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
require_once \dirname(__DIR__) . '/harness/SourceFile.php';

// The repository's root, or the installed component's administrator folder, which holds the tests.
$root = \dirname(__DIR__, 2);
$installed = !is_dir($root . '/administrator/src');
$scripts = $installed ? \dirname($root, 3) . '/media/com_alfa/js/admin' : $root . '/media/js/admin';
$component = $installed ? $root : $root . '/administrator';

$pass = 0;
$fail = 0;
$unmeasured = [];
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

echo "The products list's windows close after their Save & Close, and only then\n", str_repeat('=', 70), "\n";

// The pages: the list with one product's cells and the shared frame, and the window as each way back draws it.
$dir = rtrim(sys_get_temp_dir(), '/') . '/alfa-list-windows-suite-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
ProcessEnd::folder($dir);

foreach (['actions.js', 'item-window.js'] as $script) {
    file_put_contents($dir . '/' . $script, SourceFile::read($scripts . '/' . $script));
}

$cells = '<template data-item-window-cell="price" data-id="7"><span data-inline-cell="price" data-id="7">new price</span></template>'
    . '<template data-item-window-cell="stock" data-id="7"><span data-inline-cell="stock" data-id="7">new stock</span></template>';
$mark = '<span data-item-window-done hidden></span>';
$close = '<button type="button" data-item-window-close="products.html">Close</button>';
$page = static fn (string $title, string $body): string => '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . $title . '</title></head><body>'
    . $body . '</body></html>';
$window = static fn (string $body): string => $page('window', $body . $close . '<script src="item-window.js"></script>');

foreach ([
    'window.html' => $window(''),
    'saved.html' => $window($cells),
    'closed.html' => $window($cells . $mark),
    'products.html' => $page('products', ''),
    // Bootstrap's modal, told to hide: what the list's price reads by then is kept.
    'list.html' => $page('list', '<span data-inline-cell="price" data-id="7">old price</span><span data-inline-cell="stock" data-id="7">old stock</span>'
        . '<div id="action-frame-modal"><iframe class="action-frame" src="window.html"></iframe></div>'
        . '<script>window.closedOn = null; window.bootstrap = { Tooltip: function () {}, Modal: { getInstance: () => ({ hide: () => {'
        . ' window.closedOn = document.querySelector(\'[data-inline-cell="price"]\').textContent; } }) } };</script>'
        . '<script src="actions.js"></script><script src="item-window.js"></script>'),
] as $name => $html) {
    file_put_contents($dir . '/' . $name, $html);
}

/** The pages served on a free local port, until the suite ends: that port. */
$serve = static function () use ($dir): int {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorText);

    if ($socket === false) {
        fwrite(STDERR, "No free local port: {$errorText}\n");
        exit(2);
    }

    $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);
    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $dir],
        [0 => ['pipe', 'r'], 1 => ['file', $dir . '/server.log', 'a'], 2 => ['file', $dir . '/server.log', 'a']],
        $pipes,
        $dir,
    );

    if (!\is_resource($server)) {
        fwrite(STDERR, "The pages' server could not be started.\n");
        exit(2);
    }

    ProcessEnd::last('the list windows suite\'s pages', static function () use ($server): void {
        proc_terminate($server);
        proc_close($server);
    });
    $listening = false;

    for ($try = 0; $try < 50 && !$listening; $try++) {
        $probe = @fsockopen('127.0.0.1', $port, $errorCode, $errorText, 0.2);

        if ($probe !== false) {
            fclose($probe);
            $listening = true;
        } else {
            usleep(100000);
        }
    }

    if (!$listening) {
        fwrite(STDERR, "The pages' server did not listen on 127.0.0.1:{$port}.\n");
        exit(2);
    }

    return $port;
};

$chrome = HeadlessChrome::binary() !== '';
$base = $chrome ? 'http://127.0.0.1:' . $serve() . '/' : '';
$seen = !$chrome ? null : HeadlessChrome::session('<p>list windows</p>', static function (HeadlessChromeTab $tab) use ($base): array {
    $until = static function (string $condition) use ($tab): bool {
        for ($try = 0; $try < 100; $try++) {
            if ($tab->evaluate($condition) === true) {
                return true;
            }

            $tab->wait(50);
        }

        return false;
    };
    $open = static function (string $file) use ($tab, $until, $base): bool {
        $tab->call('Page.navigate', ['url' => $base . $file]);

        return $until('location.href === ' . json_encode($base . $file) . ' && document.readyState === "complete"');
    };
    $frame = 'document.querySelector(".action-frame")';
    // The list with the window on one of its ways back: its cells, and the price it showed when the window was closed.
    $list = static function (string $back) use ($tab, $until, $open, $frame): array {
        $ready = $open('list.html');
        $tab->evaluate($frame . '.src = ' . json_encode($back) . ';window.stayed = true;');
        $ready = $ready && $until($frame . '.contentWindow.location.href.endsWith(' . json_encode($back) . ') && ' . $frame . '.contentDocument.readyState === "complete"');
        $tab->wait(300);

        return [
            'ready' => $ready,
            'cells' => $tab->evaluate('[...document.querySelectorAll("[data-inline-cell]")].map((cell) => cell.textContent).join(", ")'),
            'closedOn' => $tab->evaluate('window.closedOn'),
            'stayed' => $tab->evaluate('window.stayed === true'),
        ];
    };
    $seen = ['saved' => $list('saved.html'), 'closed' => $list('closed.html'), 'refused' => $list('window.html')];
    $tab->evaluate($frame . '.contentDocument.querySelector("[data-item-window-close]").click()');
    $seen['button'] = $until('window.closedOn !== null');
    $open('saved.html');
    $tab->wait(300);
    $seen['own saved'] = $tab->evaluate('document.title');
    $tab->call('Page.navigate', ['url' => $base . 'closed.html']);
    $seen['own closed'] = $until('document.title === "products"');

    return $seen;
});

if (!$chrome) {
    $unmeasured[] = '[IW1] to [IW5]';
} elseif (!\is_array($seen)) {
    $check('[IW1] to [IW5] Chrome opened the pages', false, true);
} else {
    $check('[IW1] ★ back from Save the list shows the new cells and the window stays open',
        $seen['saved'], ['ready' => true, 'cells' => 'new price, new stock', 'closedOn' => null, 'stayed' => true]);
    $check('[IW2] ★ back from Save & Close the list has the new cells by the time the window closes, and is not loaded again',
        $seen['closed'], ['ready' => true, 'cells' => 'new price, new stock', 'closedOn' => 'new price', 'stayed' => true]);
    $check('[IW3] ★ back from a refused save the list is as it was and the window stays open',
        $seen['refused'], ['ready' => true, 'cells' => 'old price, old stock', 'closedOn' => null, 'stayed' => true]);
    $check('[IW4] the window\'s Close button closes it', $seen['button'], true);
    $check('[IW5] ★ a window on a page of its own goes to the products after Save & Close, and stays after Save',
        [$seen['own closed'], $seen['own saved']], [true, 'window']);
}

$view = SourceFile::read($component . '/src/View/Item/HtmlView.php');
$marked = static fn (string $file): bool => preg_match(
    '~<\?php if \(\$this->windowCloses\) : \?>\s*<span data-item-window-done hidden></span>\s*<\?php endif; \?>~',
    SourceFile::read($component . '/tmpl/item/' . $file),
) === 1;
$onSave = static function (string $method) use ($view): bool {
    $body = (string) strstr((string) strstr((string) strstr($view, 'function ' . $method . '('), "'saved') === 1)"), "\n        }", true);

    return str_contains($body, '$this->windowCloses = ') && str_contains($body, "'close') === 1;");
};
$check('[IW6] both windows\' pages carry the mark when their view asks for it, and the view asks on a save\'s way back alone',
    [$marked('prices.php'), $marked('stock.php'), $onSave('initializePriceWindow'), $onSave('initializeStockWindow'), substr_count($view, '$this->windowCloses = ')],
    [true, true, true, true, 2]);

echo "\nlist windows: {$pass} passed, {$fail} failed\n";

exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

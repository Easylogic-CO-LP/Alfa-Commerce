<?php

/**
 * THE WINDOW OF A SUBMITTED ACTION THAT ANSWERS WITH A FILE REFRESHES THE PAGE BEHIND WHEN IT CLOSES.
 *
 * A plugin's action opens in the shared action window (actions.js). Its own page says how the window closes: the
 * result notice's OK posts {reload} and the page behind is refreshed. An action that answers with a file (the first
 * print of a voucher, which also sets the shipment to shipped) can post nothing: the window was closed and the page
 * behind kept showing the shipment as it was before, with the buttons of before. The frame is now marked when an
 * action is submitted, from the page's button (Alfa.openAction with mutates) or from inside the window
 * (AlfaAction.run, the Yes of a confirm), until an action page says that it arrived (action-page.js); a window closed
 * while the mark stands refreshes the page behind.
 *
 *   [AW1] ★ a submitted action that answers with a file: the window's close refreshes the page behind, once. A file
 *         shown in the window, a PDF, a file the browser saves, and another address the action sends staff to.
 *   [AW2] ★ a submitted action that answers with its result notice decides itself, as before: the close alone
 *         refreshes nothing, its OK refreshes once, its Close refreshes nothing.
 *   [AW3] ★ an action opened to read (not submitted) that answers with a file refreshes nothing on close.
 *   [AW4] ★ an action page that submits another action from inside the window: when that one answers with a file the
 *         close refreshes the page behind, also when the browser saves the file and the page of before, still in the
 *         window, is the one that closes it; when it answers with a notice, the notice decides.
 *   [AW5] the mark does not outlive its window: after an unanswered close, a window opened to read closes without a
 *         refresh.
 *   [AW6] the two scripts carry the mark, the two messages and the one refresh (measured without a browser too).
 *
 * The page behind and the action's answers are pages of the run's own with the shop's two scripts, served from a
 * folder of the run's own on a free local port and opened in headless Chrome. No Joomla and no database.
 *
 *   php tests/admin/action-window-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/action-window-suite.php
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

echo "The window of a submitted action that answers with a file refreshes the page behind when it closes\n", str_repeat('=', 70), "\n";

$dir = rtrim(sys_get_temp_dir(), '/') . '/alfa-action-window-suite-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
ProcessEnd::folder($dir);

$actionsJs = SourceFile::read($scripts . '/actions.js');
$actionPageJs = SourceFile::read($scripts . '/action-page.js');
file_put_contents($dir . '/actions.js', $actionsJs);
file_put_contents($dir . '/action-page.js', $actionPageJs);

// The page behind: Bootstrap's modal as far as actions.js asks it (hidden.bs.modal follows a hide, as after the
// real one's transition), and a refresh of the page's own that counts instead of loading the page again.
file_put_contents($dir . '/behind.html', '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>behind</title></head><body>'
    . '<script>window.refreshed = 0;'
    . 'window.Joomla = { getOptions: function (name) { return name === "csrf.token" ? "tok" : null; } };'
    . '(function () { var made = new Map();'
    . 'function Modal(el) { this.el = el; made.set(el, this); }'
    . 'Modal.prototype.show = function () { this.el.dataset.open = "1"; };'
    . 'Modal.prototype.hide = function () { var el = this.el; el.dataset.open = "";'
    . ' setTimeout(function () { el.dispatchEvent(new Event("hidden.bs.modal")); }, 0); };'
    . 'Modal.getInstance = function (el) { return made.get(el) || null; };'
    . 'window.bootstrap = { Modal: Modal, Tooltip: function () {} }; }());</script>'
    . '<script src="actions.js"></script>'
    . '<script>Alfa.actionReload = function () { window.refreshed++; };</script>'
    . '</body></html>');

// The action's own page: a result notice with its OK and its Close, and two buttons that submit another action.
file_put_contents($dir . '/notice.html', '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>notice</title>'
    . '<script>window.Joomla = { getOptions: function (name) { return name === "alfa.action.context"'
    . ' ? { group: "alfa-shipments", shipment_id: 5, token: "tok" } : null; } };</script></head><body><p>Done</p>'
    . '<button type="button" data-action-reload>OK</button><button type="button" data-action-close>Close</button>'
    . '<button type="button" data-action-run="file">Print</button><button type="button" data-action-run="saved">Save</button>'
    . '<button type="button" data-action-run="again">Again</button>'
    . '<script src="action-page.js"></script></body></html>');

// What the shop's index.php answers an action with, by the action's name: a file shown in the window, a PDF, a file
// the browser saves, another address (a page that is no action page), or the action's own page. Every request is
// written down, for the suite to wait on.
file_put_contents($dir . '/elsewhere.html', '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>elsewhere</title></head><body><p>Elsewhere</p></body></html>');
file_put_contents($dir . '/index.php', <<<'PHP'
<?php
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
file_put_contents(__DIR__ . '/asked.log', $_SERVER['REQUEST_METHOD'] . ' ' . $action . "\n", FILE_APPEND | LOCK_EX);

switch ($action) {
    case 'file':
        header('Content-Type: text/plain; charset=utf-8');
        echo 'voucher';
        break;
    case 'pdf':
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="voucher.pdf"');
        echo "%PDF-1.1\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
            . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 72 72]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        break;
    case 'saved':
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="voucher.bin"');
        echo 'voucher';
        break;
    case 'elsewhere':
        header('Location: elsewhere.html', true, 303);
        break;
    default:
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/notice.html');
}
PHP);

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

    ProcessEnd::last('the action window suite\'s pages', static function () use ($server): void {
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
$seen = !$chrome ? null : HeadlessChrome::session('<p>action window</p>', static function (HeadlessChromeTab $tab) use ($base, $dir): array {
    $until = static function (string $condition) use ($tab): bool {
        for ($try = 0; $try < 100; $try++) {
            if ($tab->evaluate($condition) === true) {
                return true;
            }

            $tab->wait(50);
        }

        return false;
    };
    /** Whether the server was asked the request, the times given, since the suite began. */
    $asked = static function (string $request, int $times) use ($tab, $dir): bool {
        for ($try = 0; $try < 100; $try++) {
            if (substr_count((string) @file_get_contents($dir . '/asked.log'), $request . "\n") >= $times) {
                return true;
            }

            $tab->wait(50);
        }

        return false;
    };
    $counts = [];
    /** The request counted once more: how many times the server has to have been asked it by now. */
    $next = static function (string $request) use (&$counts): int {
        return $counts[$request] = ($counts[$request] ?? 0) + 1;
    };
    $frame = 'document.querySelector(".action-frame")';
    $modal = 'document.getElementById("action-frame-modal")';
    $behind = static function () use ($tab, $until, $base): bool {
        $tab->call('Page.navigate', ['url' => $base . 'behind.html']);

        return $until('location.href === ' . json_encode($base . 'behind.html') . ' && document.readyState === "complete" && typeof Alfa === "object" && typeof Alfa.openAction === "function"');
    };
    /** Press an action's button on the page behind: submitted (it changes something) or opened to read. */
    $press = static function (string $action, bool $mutates) use ($tab, $asked, $next): bool {
        $tab->evaluate('Alfa.openAction({ context: "shipment", id: 5, action: ' . json_encode($action) . ', mutates: ' . ($mutates ? 'true' : 'false') . ', title: "Voucher" })');
        $request = ($mutates ? 'POST ' : 'GET ') . $action;
        $arrived = $asked($request, $next($request));
        $tab->wait(400);

        return $arrived;
    };
    /** The action's own page is in the window and has said so. */
    $notice = static fn (): bool => $until($frame . '.contentDocument && ' . $frame . '.contentDocument.title === "notice" && ' . $frame . '.contentDocument.readyState === "complete" && ' . $frame . '.dataset.unanswered === ""');
    /** Close the window as its X does, and read what the page behind did: how often it refreshed, and the frame after. */
    $close = static function () use ($tab, $until, $frame, $modal): array {
        $tab->evaluate('bootstrap.Modal.getInstance(' . $modal . ').hide()');
        $closed = $until($modal . '.dataset.open === "" && ' . $frame . '.getAttribute("src") === "about:blank"');
        $tab->wait(300);

        return ['closed' => $closed, 'refreshed' => $tab->evaluate('window.refreshed'), 'mark' => $tab->evaluate($frame . '.dataset.unanswered')];
    };
    /** Press a button of the action's own page in the window. */
    $inside = static function (string $selector) use ($tab, $frame): void {
        $tab->evaluate($frame . '.contentDocument.querySelector(' . json_encode($selector) . ').click()');
    };
    $seen = [];

    // [AW1] A submitted action that answers with a file.
    foreach (['file' => 'a file shown in the window', 'pdf' => 'a PDF', 'saved' => 'a file the browser saves', 'elsewhere' => 'another address'] as $action => $what) {
        $ready = $behind();
        $arrived = $press($action, true);
        $mark = $tab->evaluate($frame . '.dataset.unanswered');
        $seen['AW1'][$what] = ['ready' => $ready, 'asked' => $arrived, 'marked' => $mark] + $close();
    }

    // [AW2] A submitted action that answers with its result notice.
    $ready = $behind();
    $arrived = $press('notice', true);
    $seen['AW2']['the close alone'] = ['ready' => $ready, 'asked' => $arrived, 'notice' => $notice()] + $close();
    $behind();
    $press('notice', true);
    $shown = $notice();
    $inside('[data-action-reload]');
    $closed = $until($modal . '.dataset.open === "" && ' . $frame . '.getAttribute("src") === "about:blank"');
    $tab->wait(300);
    $seen['AW2']['its OK'] = ['notice' => $shown, 'closed' => $closed, 'refreshed' => $tab->evaluate('window.refreshed')];
    $behind();
    $press('notice', true);
    $shown = $notice();
    $inside('[data-action-close]');
    $closed = $until($modal . '.dataset.open === "" && ' . $frame . '.getAttribute("src") === "about:blank"');
    $tab->wait(300);
    $seen['AW2']['its Close'] = ['notice' => $shown, 'closed' => $closed, 'refreshed' => $tab->evaluate('window.refreshed')];

    // [AW3] An action opened to read that answers with a file.
    $ready = $behind();
    $arrived = $press('file', false);
    $mark = $tab->evaluate($frame . '.dataset.unanswered');
    $seen['AW3'] = ['ready' => $ready, 'asked' => $arrived, 'marked' => $mark] + $close();

    // [AW4] An action page that submits another action from inside the window.
    $behind();
    $press('notice', false);
    $shown = $notice();
    $inside('[data-action-run="file"]');
    $arrived = $asked('POST file', $next('POST file'));
    $tab->wait(400);
    $mark = $tab->evaluate($frame . '.dataset.unanswered');
    $seen['AW4']['answered with a file'] = ['notice' => $shown, 'asked' => $arrived, 'marked' => $mark] + $close();
    foreach (['[data-action-close]' => 'a file the browser saves, closed by the page of before', '' => 'a file the browser saves, closed by the window'] as $closer => $what) {
        $behind();
        $press('notice', false);
        $shown = $notice();
        $inside('[data-action-run="saved"]');
        $arrived = $asked('POST saved', $next('POST saved'));
        $tab->wait(400);
        $mark = $tab->evaluate($frame . '.dataset.unanswered');
        $still = $tab->evaluate($frame . '.contentDocument.title');

        if ($closer === '') {
            $seen['AW4'][$what] = ['notice' => $shown, 'asked' => $arrived, 'marked' => $mark, 'page' => $still] + $close();

            continue;
        }

        $inside($closer);
        $closed = $until($modal . '.dataset.open === "" && ' . $frame . '.getAttribute("src") === "about:blank"');
        $tab->wait(300);
        $seen['AW4'][$what] = ['notice' => $shown, 'asked' => $arrived, 'marked' => $mark, 'page' => $still, 'closed' => $closed,
            'refreshed' => $tab->evaluate('window.refreshed'), 'mark' => $tab->evaluate($frame . '.dataset.unanswered')];
    }

    $behind();
    $press('notice', false);
    $shown = $notice();
    $inside('[data-action-run="again"]');
    $arrived = $asked('POST again', $next('POST again'));
    $tab->wait(400);
    $seen['AW4']['answered with a notice'] = ['notice' => $shown, 'asked' => $arrived, 'again' => $notice()] + $close();

    // [AW5] The mark does not outlive its window.
    $behind();
    $press('file', true);
    $first = $close();
    $press('notice', false);
    $shown = $notice();
    $seen['AW5'] = ['first' => $first['refreshed'], 'notice' => $shown] + $close();

    return $seen;
});

if (!$chrome) {
    $unmeasured[] = '[AW1] to [AW5]';
} elseif (!\is_array($seen)) {
    $check('[AW1] to [AW5] Chrome opened the pages', false, true);
} else {
    $refreshedOnce = ['ready' => true, 'asked' => true, 'marked' => '1', 'closed' => true, 'refreshed' => 1, 'mark' => ''];
    $check('[AW1] ★ (changelog: the window of a submitted action that answers with a file refreshes the page behind when it is closed) a file shown in the window, a PDF, a file the browser saves and another address: the close refreshes the page behind, once',
        $seen['AW1'], ['a file shown in the window' => $refreshedOnce, 'a PDF' => $refreshedOnce, 'a file the browser saves' => $refreshedOnce, 'another address' => $refreshedOnce]);
    $check('[AW2] ★ a submitted action that answers with its result notice decides itself: the close alone refreshes nothing, its OK refreshes once, its Close nothing',
        $seen['AW2'], [
            'the close alone' => ['ready' => true, 'asked' => true, 'notice' => true, 'closed' => true, 'refreshed' => 0, 'mark' => ''],
            'its OK' => ['notice' => true, 'closed' => true, 'refreshed' => 1],
            'its Close' => ['notice' => true, 'closed' => true, 'refreshed' => 0],
        ]);
    $check('[AW3] ★ an action opened to read that answers with a file refreshes nothing on close',
        $seen['AW3'], ['ready' => true, 'asked' => true, 'marked' => '', 'closed' => true, 'refreshed' => 0, 'mark' => '']);
    $check('[AW4] ★ (changelog: the window of a submitted action that answers with a file refreshes the page behind when it is closed) an action submitted from inside the window: answered with a file the close refreshes, whoever closes; answered with a notice the notice decides',
        $seen['AW4'], [
            'answered with a file' => ['notice' => true, 'asked' => true, 'marked' => '1', 'closed' => true, 'refreshed' => 1, 'mark' => ''],
            'a file the browser saves, closed by the page of before' => ['notice' => true, 'asked' => true, 'marked' => '1', 'page' => 'notice', 'closed' => true, 'refreshed' => 1, 'mark' => ''],
            'a file the browser saves, closed by the window' => ['notice' => true, 'asked' => true, 'marked' => '1', 'page' => 'notice', 'closed' => true, 'refreshed' => 1, 'mark' => ''],
            'answered with a notice' => ['notice' => true, 'asked' => true, 'again' => true, 'closed' => true, 'refreshed' => 0, 'mark' => ''],
        ]);
    $check('[AW5] the mark does not outlive its window: a window opened to read after an unanswered close refreshes nothing more',
        $seen['AW5'], ['first' => 1, 'notice' => true, 'closed' => true, 'refreshed' => 1, 'mark' => '']);
}

// [AW6] The scripts, read: measured on a host with no browser too.
$flat = static fn (string $source): string => (string) preg_replace('/\s+/', ' ', $source);
$window = $flat($actionsJs);
$page = $flat($actionPageJs);
$check('[AW6] the two scripts carry the mark, the two messages and the one refresh', [
    'marked when submitted' => str_contains($window, "frame.dataset.unanswered = fields ? '1' : '';"),
    'the close refreshes while marked' => (bool) preg_match("~addEventListener\\('hidden\\.bs\\.modal', function \\(\\) \\{ var unanswered = frame\\.dataset\\.unanswered === '1'; frame\\.dataset\\.unanswered = '';.*?if \\(unanswered\\) \\{ Alfa\\.refreshAfterAction\\(\\); \\}~", $window),
    'the page\'s messages move the mark' => str_contains($window, "shown.dataset.unanswered = msg.messageType === 'alfa:action-submitted' ? '1' : '';")
        && str_contains($window, 'event.source === shown.contentWindow'),
    'a close the page asked for refreshes once' => (bool) preg_match("~var unanswered = !!shown && shown\\.dataset\\.unanswered === '1'; if \\(shown\\) \\{ shown\\.dataset\\.unanswered = ''; \\}.*?inst\\.hide\\(\\);.*?if \\(msg\\.reload \\|\\| unanswered\\) \\{ Alfa\\.refreshAfterAction\\(\\); \\}~", $window),
    'one refresh' => substr_count($window, 'window.location.reload();') === 1 && substr_count($window, 'Alfa.actionReload();') === 1,
    'the page says that it arrived' => substr_count($page, "tellOpener('alfa:action-page');") === 1,
    'and that it submits' => str_contains($page, "tellOpener('alfa:action-submitted'); form.submit();"),
], [
    'marked when submitted' => true, 'the close refreshes while marked' => true, 'the page\'s messages move the mark' => true,
    'a close the page asked for refreshes once' => true, 'one refresh' => true, 'the page says that it arrived' => true, 'and that it submits' => true,
]);

echo "\naction window: {$pass} passed, {$fail} failed\n";

exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

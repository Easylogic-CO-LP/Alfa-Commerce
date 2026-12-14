<?php

/**
 * THE ADMINISTRATOR SAYS WHAT A PERSON READS IN WORDS OF THE SITE'S LANGUAGE, NEVER IN ENGLISH WRITTEN INTO ITS CODE.
 *
 * Some sentences a person reads were English written into the scripts and controllers, so a Greek administrator read
 * them in English: the orders list after a status change from the list (Order #12 -> Shipped, Failed to update status,
 * Network error: status not saved, Server error: and the server's own text) and when the list could not be drawn
 * again; Request failed, or the browser's own words for an answer it could not read, after the variants' Set stock and
 * the downloads' Upload, Replace and Delete, in quick edit and on the Tools screen; the media zone's address checks
 * (Invalid URL format, Only HTTP/HTTPS URLs are allowed, HTTP 404, Connection failed:); a document's PDF that is gone
 * (Document #5 does not exist.), and an item field's action whose field is gone. Each now says it with a word of the
 * site's language.
 *
 *   [V1] ★ the orders list: its status change and its refresh say every sentence with a word (saved, not saved, no
 *        answer, the list not drawn again), registered by the orders page; it reads the answer whatever its status, and
 *        an answer it cannot read says so, never the server's own text.
 *   [V2] ★ the sweep: each English sentence found in the administrator's scripts and controllers is gone, its word in
 *        its place.
 *   [V3] ★ no administrator script (media/js/admin and the scripts of the administrator's templates, layouts and
 *        fields) shows English of its own: no English message given to Alfa's notice or dialogs, no English fallback
 *        after a message, no English written into the page, no caught error's own message (the browser's words) unless
 *        the script made that error with the site's words.
 *   [V4] ★ no administrator controller answers, refuses or throws to the screen an English sentence of its own; the
 *        few that only a broken install or a programming slip can reach are listed with why no person reads them.
 *   [V5] the words: every word used exists in en-GB; the loader's name and the unreadable answer's sentence are on
 *        every Alfa page; every word a script reads with an English fallback is registered by a page of ours (or is
 *        Joomla's, registered by Joomla).
 *
 * Nothing is run: the files are read.
 *
 *   php tests/admin/visible-english-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/visible-english-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * The English sentences the sweep found, by file (as the repository keeps it): the text that is gone, and the text in
 * its place.
 */
const FOUND = [
    ['media/js/admin/orders-list.js', "Alfa.notify('List refresh failed; reload the page manually', 'warning');", "Alfa.notify(Joomla.Text._('COM_ALFA_ORDERS_REFRESH_FAILED'), 'warning');"],
    ['media/js/admin/orders-list.js', "Alfa.notify('Server error: ' + (cleanMsg || 'Invalid response'), 'error');", '.then(Alfa.refusal.read, function () { return null; })'],
    ['media/js/admin/orders-list.js', "Alfa.notify('Order #' + orderId + ' -> ' + statusName, 'success', 'medium');", "Alfa.notify(words('COM_ALFA_ORDERS_STATUS_SAVED', [orderId, statusName]), 'success', 'medium');"],
    ['media/js/admin/orders-list.js', "Alfa.notify(result.message || 'Failed to update status', 'error');", "? result.message || Joomla.Text._('COM_ALFA_ORDERS_STATUS_NOT_SAVED')"],
    ['media/js/admin/orders-list.js', "Alfa.notify('Network error: status not saved', 'error');", ": Joomla.Text._('COM_ALFA_ORDERS_STATUS_NO_ANSWER'), 'error');"],
    ['media/js/admin/combinations.js', "Alfa.alert(error.message || 'Request failed', { title });", "Alfa.alert(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), { title });"],
    ['media/js/admin/sync-tools.js', "throw new Error((json && json.message) || 'Request failed');", "throw new Error((json && json.message) || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"],
    ['media/js/admin/inline-edit.js', "text('COM_ALFA_INLINE_LOAD_FAILED', 'Something went wrong')", "var err = new Error((res && res.message) || text('COM_ALFA_ANSWER_UNREADABLE', ''));"],
    ['administrator/tmpl/item/edit_downloads.php', "Alfa.alert(error.message || 'Request failed');", "Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"],
    ['administrator/tmpl/item/edit_combination.php', "Alfa.alert(e.message || 'Request failed');", "Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"],
    ['administrator/src/Controller/MediaController.php', "'message' => 'Invalid request',", "echo new JsonResponse(null, Text::_('COM_ALFA_MEDIA_REQUEST_INCOMPLETE'), true);"],
    ['administrator/src/Controller/MediaController.php', "'Invalid URL format'", "Text::_('COM_ALFA_MEDIA_URL_INVALID')"],
    ['administrator/src/Controller/MediaController.php', "'Only HTTP/HTTPS URLs are allowed'", "Text::_('COM_ALFA_MEDIA_URL_NOT_WEB')"],
    ['administrator/src/Controller/MediaController.php', '"HTTP {$httpResponse->getStatusCode()}"', "Text::sprintf('COM_ALFA_MEDIA_URL_STATUS', \$httpResponse->getStatusCode())"],
    ['administrator/src/Controller/MediaController.php', "'Connection failed: ' . ErrorText::of(\$e)", "Text::sprintf('COM_ALFA_MEDIA_URL_UNREACHABLE', ErrorText::of(\$e))"],
    ['administrator/src/Controller/MediaController.php', "'URL is accessible'", "\$response['message'] = \$valid ? '' :"],
    ['administrator/src/Controller/DocumentsController.php', 'throw new RuntimeException("Document #{$id} does not exist.", 404);', "throw new RuntimeException(Text::_('COM_ALFA_DOCUMENTS_NOT_FOUND'), 404);"],
    ['administrator/src/Controller/DocumentsController.php', 'throw new RuntimeException($e->getMessage()', 'throw new RuntimeException(ErrorText::of($e), 404);'],
    ['administrator/src/Controller/ItemController.php', 'throw new RuntimeException("Item field #{$fieldId} not found.");', "throw new RuntimeException(Text::_('COM_ALFA_ITEMFIELD_NOT_FOUND'));"],
];

/**
 * English in the controllers that no person reads, with why: Controller file => [the sentence's first words => why].
 */
const UNSEEN = [
    'CartController.php' => ["'Cart '" => 'a cart that names no currency: the product search reads the error page as an answer it cannot read, and says that in words'],
    'DisplayController.php' => ["'The record screen '" => 'a programming slip: thrown only for a record screen without its form controller, which no shipped screen lacks'],
    'ItemController.php' => ["'/* not found */'" => 'the body of a script file the studio asks for (a JavaScript comment), read by no person'],
    'PagesectionController.php' => ["'The section form could not be loaded.'" => 'caught by the trial itself, which logs it and says COM_ALFA_PAGESECTION_TRIAL_FAILED'],
    'TasksController.php' => ["'The Tools page is drawn by '" => 'a programming slip: thrown only when the Tools page is drawn by another view than its own'],
];

/**
 * Words a script reads with an English fallback that a page of ours does not register, because Joomla does.
 */
const JOOMLA_REGISTERS = [
    'PLG_SYSTEM_GUIDEDTOURS_NEXT' => 'Joomla\'s Guided Tours plugin registers its own words on every page with a tour',
];

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) : $docroot . '/administrator/components/com_alfa';
$installed = !is_dir($component . '/administrator/src');

/**
 * A file as the repository keeps it, read where this copy keeps it (the repository, or an installed site).
 */
$read = static function (string $file) use ($component, $docroot, $installed): string {
    if (!$installed) {
        return is_file($component . '/' . $file) ? (string) file_get_contents($component . '/' . $file) : '';
    }

    $place = match (true) {
        str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
        str_starts_with($file, 'administrator/languages/') => $docroot . '/administrator/language/' . substr($file, \strlen('administrator/languages/')),
        str_starts_with($file, 'administrator/') => $component . '/' . substr($file, \strlen('administrator/')),
        default => $component . '/' . $file,
    };

    return is_file($place) ? (string) file_get_contents($place) : '';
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

echo "The administrator says what a person reads in words of the site's language\n" . str_repeat('=', 70) . "\n";

$ini = $read('administrator/languages/en-GB/com_alfa.ini');
$hasWord = static fn (string $key): bool => preg_match('/^' . preg_quote($key, '/') . '\s*=\s*"[^"]+"/m', $ini) === 1;

// ── V1 ──────────────────────────────────────────────────────────────────────
echo "V1 the orders list\n";
$list = $read('media/js/admin/orders-list.js');
$page = $read('administrator/tmpl/orders/default.php');
$listWords = ['COM_ALFA_ORDERS_STATUS_SAVED', 'COM_ALFA_ORDERS_STATUS_NOT_SAVED', 'COM_ALFA_ORDERS_STATUS_NO_ANSWER', 'COM_ALFA_ORDERS_REFRESH_FAILED'];
$check('[V1] ★ the status change and the refresh say each sentence with a word, in en-GB and registered by the orders page', array_values(array_filter(
    $listWords,
    static fn (string $key): bool => !str_contains($list, "'{$key}'") || !$hasWord($key) || !str_contains($page, "Text::script('{$key}');"),
)), []);
$check('[V1] ★ it reads the answer whatever its status, says one it cannot read in words (never the server\'s own text), and says no answer at all', [
    str_contains($list, '.then(Alfa.refusal.read, function () { return null; })'),
    str_contains($list, 'cleanMsg'),
    str_contains($list, "JSON.parse(raw.text)"),
], [true, false, false]);
$check('[V1] the saved notice fills its word: Order #%1$s is now %2$s.', [
    preg_match('/^COM_ALFA_ORDERS_STATUS_SAVED="Order #%1\$s is now %2\$s\."$/m', $ini),
    str_contains($list, "return sentence.split('%' + (index + 1) + '\$s').join(String(value));"),
], [1, true]);

// ── V2 ──────────────────────────────────────────────────────────────────────
echo "V2 the sweep\n";
$left = [];

foreach (FOUND as [$file, $gone, $instead]) {
    $source = $read($file);

    if ($source === '' || str_contains($source, $gone) || !str_contains($source, $instead)) {
        $left[] = $file . ': ' . $gone;
    }
}

$check('[V2] ★ each English sentence the sweep found is gone, its word in its place (' . \count(FOUND) . ')', $left, []);

// ── V3 ──────────────────────────────────────────────────────────────────────
echo "V3 the scripts\n";
$scripts = [];

foreach (glob(($installed ? $docroot . '/media/com_alfa' : $component . '/media') . '/js/admin/*.js') ?: [] as $file) {
    if (!str_ends_with($file, '.min.js')) {
        $scripts['media/js/admin/' . basename($file)] = (string) file_get_contents($file);
    }
}

$adminRoot = $installed ? $component : $component . '/administrator';
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS));

foreach ($walk as $file) {
    $path = (string) $file;

    if (!str_ends_with($path, '.php') || str_contains($path, '/tests/')) {
        continue;
    }

    if (preg_match_all('~<script\b[^>]*>(.*?)</script>~s', (string) file_get_contents($path), $blocks) > 0) {
        $scripts['administrator/' . ltrim(substr($path, \strlen($adminRoot)), '/')] = implode("\n", $blocks[1]);
    }
}

// The places a script makes its own error with the site's words and shows that error's message: file => count.
$ownErrors = ['media/js/admin/inline-edit.js' => 1];
$english = [];

foreach ($scripts as $file => $code) {
    // Comments out, so a comment's example is not read as code.
    $code = (string) preg_replace_callback('~/\*.*?\*/~s', static fn (array $m): string => (string) preg_replace('~[^\n]~', ' ', $m[0]), $code);
    $code = (string) preg_replace('~(?<![:\'"\\\\])//[^\n]*~', '', $code);
    $kinds = [
        'an English message given to a notice or dialog' => '~Alfa\.(?:notify|alert|confirm|prompt|refused)\(\s*([\'"`])[A-Za-z][^\'"`]*\1~',
        'an English fallback after a message' => '~\|\|\s*([\'"`])[A-Z][a-z]+(?:\s+[a-z]+)+[^\'"`]*\1~',
        'English written into the page' => '~(?:textContent|innerText|innerHTML)\s*\+?=\s*([\'"`])(?:<[^>]+>)?[A-Z][a-z]+\s+[a-z][^\'"`]*\1~',
    ];

    foreach ($kinds as $kind => $pattern) {
        if (preg_match_all($pattern, $code, $found) > 0) {
            foreach ($found[0] as $text) {
                $english[] = "{$file}: {$kind}: {$text}";
            }
        }
    }

    $caught = preg_match_all('~\.catch\(\s*(?:function\s*)?\(?\s*(\w+)\s*\)?\s*(?:=>)?\s*\{?[^{}]*?\b\1\.message~', $code, $found);

    if ($caught !== ($ownErrors[$file] ?? 0)) {
        $english[] = "{$file}: a caught error's own message shown {$caught} time(s), " . ($ownErrors[$file] ?? 0) . ' made with the site\'s words';
    }
}

$check('[V3] ★ no administrator script shows English of its own (' . \count($scripts) . ' scripts read)', $english, []);

$inline = $read('media/js/admin/inline-edit.js');
$check('[V3] quick edit makes its errors with the site\'s words: an answer it cannot read, or none, says the unreadable answer\'s sentence', [
    substr_count($inline, ".then(function (r) { return r.json(); })\n            // An answer that cannot be read, or none at all: said in the site's words, never the browser's.\n            .catch(function () { return null; })"),
    str_contains($inline, "text(res ? 'COM_ALFA_INLINE_LOAD_FAILED' : 'COM_ALFA_ANSWER_UNREADABLE', '')"),
], [2, true]);

// ── V4 ──────────────────────────────────────────────────────────────────────
echo "V4 the controllers\n";
$sentences = [];
$controllers = glob(($installed ? $component : $component . '/administrator') . '/src/Controller/{*,Traits/*}.php', GLOB_BRACE) ?: [];

foreach ($controllers as $file) {
    $tokens = token_get_all((string) file_get_contents($file));
    $before = '';

    foreach ($tokens as $token) {
        // A comment is no part of a statement.
        if (\is_array($token) && \in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        $text = \is_array($token) ? $token[1] : $token;

        if (\is_array($token) && \in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
            // The words, without markup: whole tags, and the pieces of a tag a heredoc's value cut (a page's HTML).
            $plain = $token[0] === T_CONSTANT_ENCAPSED_STRING ? substr($text, 1, -1) : $text;
            $plain = trim((string) preg_replace(['~<[^>]*>~', '~^[^<>]*>~', '~<[^<>]*$~'], ' ', $plain));
            // A sentence: two words or more, or one that ends in a full stop. A log line, a query or a header is no one's.
            $sentence = preg_match('~[A-Za-z]{2,} [A-Za-z]{2,}~', $plain) === 1 || preg_match('~^[A-Z][a-z]+.*\.$~', $plain) === 1;
            // The statement the sentence is in, from its start: a sentence built of pieces is judged as one, and a log
            // line's is the log's however long it is.
            $statement = (string) preg_replace('~^.*[;{}]~s', '', $before) . $text;
            $nobodys = preg_match('~^\s*Log::add\(~', $statement) === 1
                || preg_match('~(Log::add\(|entry:\s*|->where\(|->select\(|->order\(|quoteName\(|setHeader\(|status:\s*)[^;]*$~', substr($before, -240)) === 1;

            if ($sentence && !$nobodys && preg_match('~^[A-Z0-9_]+$~', $plain) !== 1) {
                $name = basename($file);
                $unseen = array_filter(array_keys(UNSEEN[$name] ?? []), static fn (string $start): bool => str_contains($statement, $start));

                if ($unseen === []) {
                    $sentences[] = $name . ': ' . substr($text, 0, 90);
                }
            }
        }

        $before = substr($before . $text, -2000);
    }
}

$check('[V4] ★ no controller answers, refuses or throws to the screen an English sentence of its own (' . \count($controllers) . ' controllers read)', $sentences, []);
echo '        (unseen by any person, with why: ' . implode('; ', array_map(
    static fn (string $name, array $why): string => $name . ' ' . implode(', ', array_map(static fn (string $start, string $reason): string => "{$start}: {$reason}", array_keys($why), $why)),
    array_keys(UNSEEN),
    UNSEEN,
)) . ")\n";

// ── V5 ──────────────────────────────────────────────────────────────────────
echo "V5 the words\n";
$used = [
    'COM_ALFA_ORDERS_STATUS_SAVED', 'COM_ALFA_ORDERS_STATUS_NOT_SAVED', 'COM_ALFA_ORDERS_STATUS_NO_ANSWER', 'COM_ALFA_ORDERS_REFRESH_FAILED',
    'COM_ALFA_ANSWER_UNREADABLE', 'COM_ALFA_INLINE_LOAD_FAILED', 'COM_ALFA_LOADING',
    'COM_ALFA_MEDIA_REQUEST_INCOMPLETE', 'COM_ALFA_MEDIA_URL_INVALID', 'COM_ALFA_MEDIA_URL_NOT_WEB', 'COM_ALFA_MEDIA_URL_STATUS', 'COM_ALFA_MEDIA_URL_UNREACHABLE',
    'COM_ALFA_DOCUMENTS_NOT_FOUND', 'COM_ALFA_ITEMFIELD_NOT_FOUND',
];
$check('[V5] every word used exists in en-GB', array_values(array_filter($used, static fn (string $key): bool => !$hasWord($key))), []);

$dispatcher = $read('administrator/src/Dispatcher/Dispatcher.php');
$check('[V5] the loader\'s name and the unreadable answer\'s sentence are on every Alfa administrator page', [
    str_contains($dispatcher, "Text::script('COM_ALFA_ANSWER_UNREADABLE');"),
    str_contains($dispatcher, "Text::script('COM_ALFA_LOADING');"),
], [true, true]);

// Every Text::script of ours, by key.
$registered = [];
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS));

foreach ($walk as $file) {
    if (str_ends_with((string) $file, '.php') && preg_match_all('~Text::script\(\s*\'([A-Z0-9_]+)\'~', (string) file_get_contents((string) $file), $keys) > 0) {
        $registered += array_fill_keys($keys[1], true);
    }
}

// Dialogs::strings() registers its words from a list.
if (preg_match_all("~'(COM_ALFA_DIALOG_[A-Z0-9_]+|J[A-Z]+)'~", $read('administrator/src/Helper/Dialogs.php'), $keys) > 0) {
    $registered += array_fill_keys($keys[1], true);
}

// TourHelper registers its words from a list.
if (preg_match_all("~'(COM_ALFA_TOUR_[A-Z0-9_]+)'~", $read('administrator/src/Helper/TourHelper.php'), $keys) > 0) {
    $registered += array_fill_keys($keys[1], true);
}

$unregistered = [];

foreach ($scripts as $file => $code) {
    if (preg_match_all("~(?:Text\._|\btext|getText)\(\s*'([A-Z0-9_]+)'\s*,\s*'[^']+'~", $code, $keys) > 0) {
        foreach ($keys[1] as $key) {
            if (!isset($registered[$key]) && !isset(JOOMLA_REGISTERS[$key])) {
                $unregistered[] = "{$file}: {$key}";
            }
        }
    }
}

$check('[V5] every word a script reads with an English fallback is registered by a page of ours, or by Joomla', array_values(array_unique($unregistered)), []);

echo "\nvisible english: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

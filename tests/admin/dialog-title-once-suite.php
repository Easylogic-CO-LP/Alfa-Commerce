<?php

/**
 * A CONFIRMATION SAYS ITS QUESTION ONCE, IN THE DIALOG'S HEADER; ITS BODY SAYS ONLY WHAT FOLLOWS. A DELETE THAT
 * REMOVED NOTHING SAYS WHY, AS INFORMATION, NOT AS A SUCCESS OF 0.
 *
 * Tools > Media maintenance, Delete: the header asked "Delete selected media?" and the body asked it again, red and
 * bold, before the consequence. The same in every dialog of the component (the shared popup behind Alfa.confirm(),
 * Alfa.alert() and Alfa.prompt(), and each list's own dialog body). And a delete whose files another tab had already
 * taken said "0 files deleted from disk" under a green success.
 *
 *   [D1] ★ the shared popup (media/js/admin/dialogs.js) puts its title in the dialog's header only, never in the body.
 *   [D2] ★ no dialog body of a list (each <template id="joomla-dialog-...">, its own or loaded from a _body template)
 *        has a heading, nor the words of its toolbar button's header.
 *   [D3] ★ a popup given a title has a message that does not say it again: it does not hold the title's words, and
 *        a title that asks has a message that does not ask too.
 *   [D4] ★ media maintenance: a delete of the selection (files or records) or of all of a kind says how many went, as
 *        a success, when one or more did; when none did, why, as information, in words of its own for each.
 *   [D5] the minified popup script is made from its source.
 *   [D6] a prompt can ask several things at once (the variants' bulk Set stock: a box per stock location), each box
 *        labelled above it, the answer each box's value by its key.
 *   [D7] ★ a number box the browser cannot read is refused where it stands: it answers such a box as empty, so the
 *        bulk Set stock passed that location over and said "at 1 location". The popup stays open (Set and Enter alike),
 *        names the box by its label under the boxes, marks it and puts the cursor in it; the words are the page's.
 *
 * Reads files only: nothing is written.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/dialog-title-once-suite.php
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

echo "A confirmation says its question once\n" . str_repeat('=', 70) . "\n";

$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$media = JPATH_ROOT . '/media/com_alfa';
$read = static fn (string $path): string => is_file($path) ? (string) file_get_contents($path) : '';
$popup = $read($media . '/js/admin/dialogs.js');
$words = $read($admin . '/languages/en-GB/com_alfa.ini') ?: $read(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini');

if ($popup === '' || $words === '') {
    fwrite(STDERR, "The component's files are not where an installed com_alfa keeps them.\n");
    exit(2);
}

preg_match_all('/^([A-Z0-9_]+)="(.*)"$/m', $words, $found);
$english = array_combine($found[1], $found[2]);

/** Every file under $root whose name matches $pattern, by its path. */
$files = static function (string $root, string $pattern): array {
    $paths = [];

    if (is_dir($root)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match($pattern, $file->getFilename())) {
                $paths[] = $file->getPathname();
            }
        }
    }

    sort($paths);

    return $paths;
};

echo "D1 the shared popup\n";
preg_match('/const open = \(kind, message, options\) => .*?\n    \}\)\);/s', $popup, $open);
$open = $open[0] ?? '';
$check('[D1] ★ its title goes to the header', str_contains($open, 'dialog.textHeader = title;'), true);
$check('[D1] ★ and nowhere in the body: the title is made, then read once, for the header', preg_match_all('/(?<![.\w])title(?!\w)/', $open), 2);
$check('[D1] no heading in the body', (bool) preg_match("/node\\('h[1-6]'/", $open), false);

echo "\nD2 each list's dialog body\n";
$bodies = [];

foreach ($files($admin . '/tmpl', '/_body\.php$/') as $path) {
    $bodies[substr($path, \strlen($admin) + 1)] = (string) file_get_contents($path);
}

foreach (array_merge($files($admin . '/tmpl', '/\.php$/'), $files($admin . '/src/View', '/\.php$/')) as $path) {
    preg_match_all('~<template id="[^"]*joomla-dialog-[^"]*">(.*?)</template>~s', (string) file_get_contents($path), $inline);

    foreach ($inline[1] as $index => $markup) {
        if (!str_contains($markup, 'loadTemplate(')) {
            $bodies[substr($path, \strlen($admin) + 1) . '#' . $index] = $markup;
        }
    }
}

$check('[D2] the bodies are found (the _body templates and the inline ones)', \count($bodies) >= 12, true);
$headed = array_keys(array_filter($bodies, static fn (string $markup): bool => (bool) preg_match('/<h[1-6][\s>]/', $markup)));
$check('[D2] ★ no body has a heading', $headed, []);

$headers = [];

foreach ($files($admin . '/src/View', '/\.php$/') as $path) {
    $source = (string) file_get_contents($path);
    preg_match_all("/textHeader(?:\\(Text::_\\(|' => Text::_\\()'([A-Z0-9_]+)'/", $source, $keys);
    preg_match_all("/'(COM_ALFA_[A-Z0-9_]+_HEADER)'/", $source, $listed);
    $headers = array_merge($headers, $keys[1], $listed[1]);
}

$headers = array_values(array_unique($headers));
$repeating = [];

foreach ($bodies as $where => $markup) {
    foreach ($headers as $key) {
        if (str_contains($markup, "'{$key}'")) {
            $repeating[] = "{$where}: {$key}";
        }
    }
}

$check('[D2] the toolbar headers are found', \count($headers) >= 10, true);
$check('[D2] ★ no body says its header\'s words again', $repeating, []);

echo "\nD3 a popup given a title\n";
$scripts = array_merge($files($media . '/js/admin', '/^(?!.*\.min\.js$).*\.js$/'), $files($admin . '/tmpl', '/\.php$/'));
$pairs = [];

foreach ($scripts as $path) {
    preg_match_all("/Alfa\\.(?:confirm|alert|prompt)\\(\\[?Joomla\\.Text\\._\\('([A-Z0-9_]+)'\\)[^{]{0,200}\\{\\s*title: Joomla\\.Text\\._\\('([A-Z0-9_]+)'\\)/s", (string) file_get_contents($path), $calls, PREG_SET_ORDER);

    foreach ($calls as $call) {
        $pairs[] = [$call[1], $call[2]];
    }
}

$check('[D3] the titled popups are found (the variant window\'s unsaved changes, the bulk delete, the refusals)', \count($pairs) >= 3, true);
$saidTwice = [];

foreach ($pairs as [$messageKey, $titleKey]) {
    $message = strtolower($english[$messageKey] ?? '');
    $title = strtolower(rtrim($english[$titleKey] ?? '', '?.'));

    if ($message === '' || $title === '' || str_contains($message, $title) || (str_ends_with($english[$titleKey], '?') && str_contains($message, '?'))) {
        $saidTwice[] = "{$messageKey} under {$titleKey}";
    }
}

$check('[D3] ★ none says its title again, nor asks a second question', $saidTwice, []);
$check('[D3] the variant window\'s unsaved changes: the body says only what follows', $english['COM_ALFA_COMBINATION_NAV_DIRTY'] ?? '', 'Opening another variant discards them.');

echo "\nD4 media maintenance: a delete of none\n";
$controller = $read($admin . '/src/Controller/ToolsmediaController.php');
preg_match('/private function sayDeleted\(int \$deleted, string \$done, string \$none\): void\s*\{(.*?)\n    \}/s', $controller, $say);
$say = $say[1] ?? '';
$check('[D4] ★ one or more: the count, as a success', str_contains($say, "if (\$deleted > 0) {\n            \$this->setMessage(Text::sprintf(\$done, \$deleted));"), true);
$check('[D4] ★ none: why, as information', str_contains($say, "\$this->setMessage(Text::_(\$none), 'info');"), true);
$check('[D4] ★ the selection of files, of records, and each Delete all say it so', [
    str_contains($controller, "\$this->sayDeleted(deleted: \$deleted, done: 'COM_ALFA_TOOLSMEDIA_N_FILES_DELETED', none: 'COM_ALFA_TOOLSMEDIA_NONE_FILES_DELETED');"),
    str_contains($controller, "\$this->sayDeleted(deleted: \$deleted, done: 'COM_ALFA_TOOLSMEDIA_N_DELETED', none: 'COM_ALFA_TOOLSMEDIA_NONE_DELETED');"),
    str_contains($controller, "'untracked' => 'COM_ALFA_TOOLSMEDIA_NONE_UNTRACKED_DELETED',") && str_contains($controller, "'missing'   => 'COM_ALFA_TOOLSMEDIA_NONE_MISSING_DELETED',") && str_contains($controller, "default     => 'COM_ALFA_TOOLSMEDIA_NONE_ORPHAN_DELETED',"),
], [true, true, true]);
$check('[D4] no count said any other way', preg_match_all("/setMessage\\(Text::sprintf\\('COM_ALFA_TOOLSMEDIA_N_/", $controller), 0);

foreach (['COM_ALFA_TOOLSMEDIA_NONE_FILES_DELETED', 'COM_ALFA_TOOLSMEDIA_NONE_DELETED', 'COM_ALFA_TOOLSMEDIA_NONE_UNTRACKED_DELETED', 'COM_ALFA_TOOLSMEDIA_NONE_ORPHAN_DELETED', 'COM_ALFA_TOOLSMEDIA_NONE_MISSING_DELETED'] as $key) {
    $check("[D4] {$key} is in the language file", isset($english[$key]) && $english[$key] !== '', true);
}

echo "\nD6 a prompt of several boxes\n";
$check('[D6] each box labelled above it and tied to it, the answer each box\'s value by its key', [
    str_contains($open, "const label = node('label', 'form-label mb-1' + (index > 0 ? ' mt-2' : ''), String(field.label));"),
    str_contains($open, 'label.htmlFor = box.id;'),
    str_contains($open, ': (boxes[0][0] === null ? input.value : Object.fromEntries(boxes.map(([key, box]) => [key, box.value])));'),
], [true, true, true]);

echo "\nD7 a number the browser cannot read\n";
$check('[D7] ★ Set refuses a number box the browser could not read, before any answer, and the popup stays open', [
    str_contains($open, "const bad = boxes.filter(([, box]) => box.type === 'number' && box.validity && box.validity.badInput);"),
    (bool) preg_match("/go\.addEventListener\('click', \(\) => \{\s*if \(kind === 'prompt' && unreadable\(\)\) \{\s*return;\s*\}\s*answer = /", $open),
    str_contains($open, "go.click();"),
], [true, true, true]);
$check('[D7] ★ it names the box by its label, marks it, and puts the cursor in it', [
    str_contains($open, "boxes.push([field ? String(field.key) : null, box, field ? String(field.label) : '']);"),
    str_contains($open, "text('COM_ALFA_DIALOG_PROMPT_NOT_NUMBER', 'Not a number: %s. Write it with digits and a point, for example 5 or 5.5.').replace('%s', named.join(', '))"),
    str_contains($open, "box.classList.toggle('is-invalid', bad.some(([, other]) => other === box))"),
    str_contains($open, 'bad[0][1].focus();'),
], [true, true, true, true]);
$dialogs = $read($admin . '/src/Helper/Dialogs.php');
$check('[D7] the words are in the language file and every page\'s scripts have them', [
    $english['COM_ALFA_DIALOG_PROMPT_NOT_NUMBER'] ?? '',
    $english['COM_ALFA_DIALOG_PROMPT_NOT_NUMBER_ONE'] ?? '',
    str_contains($dialogs, "'COM_ALFA_DIALOG_PROMPT_NOT_NUMBER', 'COM_ALFA_DIALOG_PROMPT_NOT_NUMBER_ONE'"),
], ['Not a number: %s. Write it with digits and a point, for example 5 or 5.5.', 'Not a number. Write it with digits and a point, for example 5 or 5.5.', true]);

echo "\nD5 built\n";
$check('[D5] the minified popup has no heading in its body', [str_contains($read($media . '/js/admin/dialogs.min.js'), 'textHeader'), (bool) preg_match('/\(\s*"h4"|\(\s*\'h4\'/', $read($media . '/js/admin/dialogs.min.js'))], [true, false]);

echo "\ndialog title once: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

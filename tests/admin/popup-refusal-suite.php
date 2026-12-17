<?php

/**
 * A POPUP SAYS ITS REFUSALS AND ERRORS INSIDE ITSELF, NEVER ON THE PAGE BEHIND IT.
 *
 * Try on a product (a page section's popup) said every refusal or error of its trial in Joomla's message area of the
 * page behind it, under the popup's backdrop, where nobody reads it, and the popup showed nothing: no product chosen,
 * a visitor's group gone, the form's token or the right refused (status 403), a server error, the network gone. It now
 * says each in its answer box, in the place of the result. The Insert from URL popup of the media zone said its "the
 * limit is reached" behind it too, and greyed its button without a word; it now says it under the address, as its
 * other errors. The variants' Generate, Options, Information and Visibility popups said nothing when the answer could
 * not be read or did not come; they now say it. Every other popup of the administrator is listed with how it shows its
 * answers.
 *
 *   [P1] ★ Try on a product: its script never writes to Joomla's message area; a refusal or error is written into its
 *         answer box ([data-section-trial-answer]) in place of what the box showed, with the answer's own sentence
 *         (the trial's, or the token's or the right's from JsonRefusalTrait) or the trial's failure sentence; it reads
 *         the answer whatever its status (Alfa.refusal.read, an answer that is not JSON at all says
 *         COM_ALFA_ANSWER_UNREADABLE), and its asset loads the reader.
 *   [P2] ★ the popups: every popup the administrator draws with Joomla's bootstrap.renderModal is listed here with how
 *         it shows its answers. frame: its own page in a frame (its body is an iframe, or the popup is given an
 *         address), whose messages are drawn inside the frame; form: it submits the page, whose next page says the
 *         answer; script: a script asks in the background while it is open. A popup drawn and not listed fails, and
 *         one listed and no longer drawn fails.
 *   [P3] ★ each script popup says what its script is told inside itself, or in the administrator's own dialog over it
 *         (Alfa.alert(), Alfa.refused(): Joomla's dialog, in the browser's top layer above the popup): each request it
 *         makes, and each check before one, holds its place to say it; each reads the answer whatever its status, so
 *         an answer that cannot be read (a server error's page) is said too, as is no answer at all (the network),
 *         where the variant popups said nothing; and none writes to Joomla's message area (Joomla.renderMessages(), or
 *         the media zone's showError() and showWarning(), which write there).
 *
 * Nothing is run: the files are read. Runs from the repository or from the installed component.
 *
 *   php tests/admin/popup-refusal-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/popup-refusal-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * Every popup drawn with bootstrap.renderModal: file (as the repository keeps it), the popup's id as the file writes
 * it, how it shows its answers, and what it is.
 */
const POPUPS = [
    ['administrator/layouts/discount/try.php', "\$displayData['popup']", 'script', 'a discount rule\'s Try on a product'],
    ['administrator/layouts/mediazone/grid.php', "\$fieldId . '-url-modal'", 'script', 'the media zone\'s Insert from URL'],
    ['administrator/layouts/pagesection/try.php', "\$displayData['popup']", 'script', 'a page section\'s Try on a product'],
    ['administrator/tmpl/cart/default_customer.php', '$modalId', 'frame', 'a cart address, Edit'],
    ['administrator/tmpl/cart/default_customer.php', "'builderAddressAddModal'", 'frame', 'a cart address, Add'],
    ['administrator/tmpl/cart/default_lines.php', '$modalId', 'frame', 'a cart line, Edit'],
    ['administrator/tmpl/cart/default_lines.php', "'addCartLineModal'", 'frame', 'a cart line, Add'],
    ['administrator/tmpl/carts/default.php', "'newBuilderCartModal'", 'form', 'Carts, New cart'],
    ['administrator/tmpl/documents/default.php', "'voidDocumentModal-' . \$voidId", 'frame', 'Documents, Void'],
    ['administrator/tmpl/item/edit.php', "\$alfaPanel['id']", 'frame', 'a product\'s panels'],
    ['administrator/tmpl/item/edit_combinations.php', "'combinationGeneratorModal'", 'script', 'the variants\' Generate'],
    ['administrator/tmpl/item/edit_combinations.php', "'combinationStudioModal'", 'frame', 'a variant, Edit (the studio)'],
    ['administrator/tmpl/item/edit_combinations.php', "'itemInfoModal'", 'script', 'the variants\' Information'],
    ['administrator/tmpl/item/edit_combinations.php', "'itemOptionsModal'", 'script', 'the variants\' Options'],
    ['administrator/tmpl/item/edit_combinations.php', "'itemVisibilityModal'", 'script', 'a field\'s Visibility'],
    ['administrator/tmpl/order/edit_documents.php', '$correctModalId', 'frame', 'an order\'s document, Correct'],
    ['administrator/tmpl/order/edit_documents.php', '$replaceModalId', 'frame', 'an order\'s document, Replace'],
    ['administrator/tmpl/order/edit_documents.php', '$voidModalId', 'frame', 'an order\'s document, Void'],
    ['administrator/tmpl/order/edit_documents.php', "'issueDocumentModal'", 'frame', 'an order\'s document, Issue'],
    ['administrator/tmpl/order/edit_order_items.php', '$modalId', 'frame', 'an order line, Edit'],
    ['administrator/tmpl/order/edit_order_items.php', "'addOrderItemModal'", 'frame', 'an order line, Add'],
    ['administrator/tmpl/order/edit_payments.php', '$modalId', 'frame', 'an order\'s payment, Edit'],
    ['administrator/tmpl/order/edit_payments.php', "'addPaymentModal'", 'frame', 'an order\'s payment, Add'],
    ['administrator/tmpl/order/edit_reconciliation.php', "'correctionModal'", 'frame', 'an order\'s reconciliation, Correct'],
    ['administrator/tmpl/order/edit_shipments.php', '$modalId', 'frame', 'an order\'s shipment, Edit'],
    ['administrator/tmpl/order/edit_shipments.php', "'addShipmentModal'", 'frame', 'an order\'s shipment, Add'],
    ['administrator/tmpl/orderstatus/edit.php', '"alfaEmailPreviewModal_" . $rcpt', 'frame', 'an order status, the e-mail Preview'],
    ['administrator/tmpl/orderstatus/edit.php', '"alfaEmailSendTestModal_" . $rcpt', 'frame', 'an order status, the e-mail Send a test'],
    ['administrator/tmpl/user/edit.php', '$modalId', 'frame', 'a customer\'s address, Edit'],
    ['administrator/tmpl/user/edit.php', "'userinfoAddModal'", 'frame', 'a customer\'s address, Add'],
    ['administrator/tmpl/user/edit_user_popup.php', "'joomlaUserModal'", 'frame', 'a customer\'s Joomla account'],
];

/**
 * What each script popup's script does while it is open, by the popup's name in POPUPS: the script, where a request
 * (or a check before one) starts and where its handling ends, the place it says a refusal or an error, as the text
 * that must be there.
 */
const ASKS = [
    'a page section\'s Try on a product' => [
        ['media/js/admin/section-trial.js', "fetch(opener.getAttribute('data-address')", '});', ['.then(Alfa.refusal.read)', 'failed(reply.message);', ".catch(() => failed(''))"]],
        ['media/js/admin/section-trial.js', 'const failed = (message) => {', '};', ['answer.replaceChildren(said);', "said.textContent = message || Joomla.Text._('COM_ALFA_PAGESECTION_TRIAL_FAILED');"]],
    ],
    'a discount rule\'s Try on a product' => [
        ['media/js/admin/discount-trial.js', "fetch(trial.getAttribute('data-address')", '});', ['.then(Alfa.refusal.read)', 'failed(reply.message);', ".catch(() => failed(''))"]],
        ['media/js/admin/discount-trial.js', 'const failed = (message) => {', '};', ['answer.replaceChildren(said);', "said.textContent = message || Joomla.Text._('COM_ALFA_DISCOUNT_TRIAL_FAILED');"]],
    ],
    'the media zone\'s Insert from URL' => [
        ['media/js/admin/mediazone.js', 'const sayUnder = (message) => {', 'mediaErrorHandler() {', ['urlError.innerText = message;', 'this.checkMediaSlotAvailability(sayUnder)', '.then(Alfa.refusal.read)', 'urlError.innerText = data.message;']],
    ],
    'the variants\' Generate' => [
        ['media/js/admin/combinations.js', 'task=item.fieldsPopup', 'const updateAddOptionsState', ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(container, json.message);', "Alfa.refusal.show(container, Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"]],
        ['media/js/admin/combinations.js', 'task=item.generateCombinations', "refusedDialog(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);", ['await Alfa.refusal.read(response);', 'refusedDialog(json.message, !!json.data && json.data.markup === true);', '} catch (error) {']],
    ],
    'the variants\' Options' => [
        ['media/js/admin/combinations.js', 'task=item.fieldsPopup', 'const updateAddOptionsState', ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(container, json.message);', "Alfa.refusal.show(container, Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"]],
        ['media/js/admin/combinations.js', 'task=item.addOptions', "refusedDialog(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);", ['await Alfa.refusal.read(response);', 'refusedDialog(json.message, false);', '} catch (error) {']],
    ],
    'the variants\' Information' => [
        ['media/js/admin/combinations.js', 'task=item.fieldsPopup', 'const updateAddOptionsState', ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(container, json.message);', "Alfa.refusal.show(container, Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"]],
        ['media/js/admin/combinations.js', 'task=item.addInfoValues', "refusedDialog(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);", ['await Alfa.refusal.read(response);', 'refusedDialog(json.message, false);', '} catch (error) {']],
    ],
    'a field\'s Visibility' => [
        ['media/js/admin/combinations.js', "const modal = document.getElementById('itemVisibilityModal');", 'task=item.saveVisibility', ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(body, json.message);', "Alfa.refusal.show(body, Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"]],
        ['media/js/admin/combinations.js', 'task=item.saveVisibility', "Alfa.refused(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);", ['await Alfa.refusal.read(response);', 'Alfa.refused(json.message, false);', '} catch (error) {']],
    ],
];

/** What writes to Joomla's message area of the page. */
const PAGE_MESSAGES = ['Joomla.renderMessages(', 'this.showError(', 'this.showWarning('];

$root = dirname(__DIR__, 2);
$installed = !is_dir($root . '/administrator/src');
$docroot = $installed ? dirname($root, 3) : null;

// A file as the repository names it, read from the repository or from the installed component and its media.
$path = static function (string $file) use ($root, $installed, $docroot): string {
    if (!$installed) {
        return $root . '/' . $file;
    }

    return match (true) {
        str_starts_with($file, 'administrator/') => $root . '/' . substr($file, strlen('administrator/')),
        str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, strlen('media/')),
        default => $root . '/' . $file,
    };
};

if (!is_file($path('media/js/admin/section-trial.js')) || !is_file($path('administrator/layouts/pagesection/try.php'))) {
    fwrite(STDERR, "The component's files are not found: run it from the repository or from the installed component.\n");
    exit(2);
}

$read = static fn (string $file): string => is_file($path($file)) ? (string) file_get_contents($path($file)) : '';

// A script's text without its comments, so that a word in a comment is not read as code.
$code = static function (string $js): string {
    $js = (string) preg_replace('#/\*.*?\*/#s', '', $js);

    return (string) preg_replace('#(^|[^:\'"\\\\])//[^\n]*#', '$1', $js);
};

// The text from the first $from to the first $to after it (both included); null when either is not there.
$between = static function (string $text, string $from, string $to): ?string {
    $start = strpos($text, $from);

    if ($start === false) {
        return null;
    }

    $end = strpos($text, $to, $start + strlen($from));

    return $end === false ? null : substr($text, $start, $end + strlen($to) - $start);
};

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n";

    foreach ((array) $got as $line) {
        echo '       ' . (is_string($line) ? $line : json_encode($line, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "\n";
    }
};

echo "A popup says its refusals and errors inside itself\n" . str_repeat('=', 70) . "\n";

// P1: Try on a product.
$trial = $read('media/js/admin/section-trial.js');
$trialCode = $code($trial);
$failed = $between($trialCode, 'const failed = (message) => {', '};') ?? '';
$asked = $between($trialCode, "fetch(opener.getAttribute('data-address')", '});') ?? '';
$assets = json_decode($read('media/joomla.asset.json'), true);
$assetOf = static function (string $name) use ($assets): array {
    foreach ($assets['assets'] ?? [] as $asset) {
        if (($asset['name'] ?? '') === $name && ($asset['type'] ?? '') === 'script') {
            return $asset;
        }
    }

    return [];
};

echo "P1 Try on a product\n";
$check('[P1] its script never writes to Joomla\'s message area', array_values(array_filter(PAGE_MESSAGES, static fn (string $writer): bool => str_contains($trialCode, $writer))), []);
$check('[P1] a refusal or error is written into the answer box, in place of what it showed', [
    'the answer box' => str_contains($trialCode, "const answer = trial.querySelector('[data-section-trial-answer]');"),
    'in its place' => str_contains($failed, 'answer.replaceChildren(said);'),
    'said as an alert, as text' => str_contains($failed, "said.setAttribute('role', 'alert');") && str_contains($failed, 'said.textContent = '),
], ['the answer box' => true, 'in its place' => true, 'said as an alert, as text' => true]);
$check('[P1] with the answer\'s own sentence, else the trial\'s failure sentence', [
    str_contains($failed, "message || Joomla.Text._('COM_ALFA_PAGESECTION_TRIAL_FAILED')"),
    str_contains($asked, 'failed(reply.message);'),
    str_contains($asked, ".catch(() => failed(''))"),
], [true, true, true]);
$check('[P1] it reads the answer whatever its status, and its asset loads the reader', [
    'read' => str_contains($asked, '.then(Alfa.refusal.read)') && !str_contains($asked, 'response.json()'),
    'loaded' => in_array('com_alfa.admin.refusal', $assetOf('com_alfa.section-trial')['dependencies'] ?? [], true),
], ['read' => true, 'loaded' => true]);
$check('[P1] its words are on the page: the trial\'s failure sentence (the field) and the unreadable answer\'s (every Alfa page)', [
    str_contains($read('administrator/src/Field/SectiontrialField.php'), "'COM_ALFA_PAGESECTION_TRIAL_FAILED'"),
    str_contains($read('administrator/src/Dispatcher/Dispatcher.php'), "Text::script('COM_ALFA_ANSWER_UNREADABLE');"),
], [true, true]);

// P2: every popup, listed.
echo "\nP2 every popup the administrator draws\n";
$found = [];
$base = $installed ? $root : $root . '/administrator';
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS));

foreach ($files as $file) {
    $name = $file->getPathname();

    if (!str_ends_with($name, '.php') || str_contains($name, '/tests/') || str_contains($name, '/vendor/')) {
        continue;
    }

    // The file's code without its comments, its markup kept.
    $text = '';

    foreach (token_get_all((string) file_get_contents($name)) as $token) {
        $text .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token;
    }

    $offset = 0;

    while (preg_match('/[\'"]bootstrap\.renderModal[\'"]\s*,\s*/', $text, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
        $at = $m[0][1] + strlen($m[0][0]);
        $next = preg_match('/[\'"]bootstrap\.renderModal[\'"]/', $text, $n, PREG_OFFSET_CAPTURE, $at) === 1 ? $n[0][1] : strlen($text);
        $call = substr($text, $at, min($next - $at, 2500));
        $id = preg_match('/^(.*?),\s*(\[|array\()/s', $call, $i) === 1 ? trim($i[1]) : '?';
        $repoName = 'administrator/' . ltrim(substr($name, strlen($base)), '/');
        $found[$repoName . ' ' . $id] = preg_match('/[\'"]url[\'"]\s*=>|<iframe/', $call) === 1 ? 'frame' : 'drawn here';
        $offset = $at;
    }
}

$listed = [];

foreach (POPUPS as [$file, $id, $kind, $what]) {
    $listed[$file . ' ' . $id] = $kind;
}

ksort($found);
$check('[P2] every popup drawn is listed', array_values(array_diff(array_keys($found), array_keys($listed))), []);
$check('[P2] every popup listed is drawn', array_values(array_diff(array_keys($listed), array_keys($found))), []);
$check('[P2] a popup listed as a frame is one (its body is an iframe, or it is given an address), and no other is', array_values(array_filter(
    array_keys($listed),
    static fn (string $key): bool => isset($found[$key]) && (($listed[$key] === 'frame') !== ($found[$key] === 'frame')),
)), []);
$check('[P2] each script popup names what its script does while it is open (ASKS)', array_values(array_diff(
    array_column(array_filter(POPUPS, static fn (array $popup): bool => $popup[2] === 'script'), 3),
    array_keys(ASKS),
)), []);

// P3: what each script popup's script does while it is open.
echo "\nP3 a script popup says what it is told inside itself, or in Alfa's dialog over it\n";

foreach (ASKS as $what => $asks) {
    $problems = [];

    foreach ($asks as [$file, $from, $to, $holds]) {
        $handling = $between($code($read($file)), $from, $to);

        if ($handling === null) {
            $problems[] = "{$file}: {$from} ... {$to} not found";

            continue;
        }

        foreach ($holds as $text) {
            if (!str_contains($handling, $text)) {
                $problems[] = "{$file} ({$from}): lacks {$text}";
            }
        }

        foreach (PAGE_MESSAGES as $writer) {
            if (str_contains($handling, $writer)) {
                $problems[] = "{$file} ({$from}): writes to the page's message area: {$writer}";
            }
        }
    }

    $check("[P3] {$what}", $problems, []);
}

$mediazone = $code($read('media/js/admin/mediazone.js'));
$check('[P3] the media zone\'s slot check says the limit where it is asked to (the page for a drop, the popup for an address)', [
    str_contains($mediazone, 'checkMediaSlotAvailability(say = (message) => this.showError(message)) {'),
    str_contains((string) $between($mediazone, 'checkMediaSlotAvailability(say', 'return availableSlots;'), "say(this.getText('COM_ALFA_MEDIA_LIMIT_REACHED'"),
], [true, true]);

echo "\npopup refusals: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

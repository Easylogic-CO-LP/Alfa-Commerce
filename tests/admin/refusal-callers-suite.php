<?php

/**
 * EVERY ADMINISTRATOR SCRIPT THAT ASKS A JSON ENDPOINT SHOWS ITS REFUSAL WHERE THE PERSON ACTED.
 *
 * The administrator's JSON endpoints refuse in one way (JsonRefusalTrait, tests/admin/json-refusal-suite.php): status
 * 403 with Joomla's JSON error and a plain sentence. Some of the scripts that ask them read an answer only when its
 * status was ok, or not at all, or said a refusal only in the console: the discount rule's and the Related tab's
 * variant cells, the SEO preview, the variant popups, the price preview, the order and cart product searches, the
 * Dashboard's line, the bell's Mark read and Dismiss, an order's actions, the setup card, the background work card, and
 * Joomla's fancy selects that search places, accounts and a cart rule's values. Each now reads the answer whatever its
 * status and shows the sentence beside what was pressed or typed in, mostly through the one shared reader
 * (media/js/admin/refusal.js, Alfa.refusal).
 *
 *   [R0] ★ the list: every request the administrator's scripts make (media/js/admin, and the scripts of the
 *         administrator's templates, layouts and fields) is listed here, by its file and its place in it, with the
 *         endpoint it asks or what else it asks (a page, a raw answer); and each of the JSON endpoints the refusal
 *         suite posts to is asked by a listed request, by one of Joomla's fancy selects, or by no administrator script
 *         (with the reason). A request added later and not listed fails.
 *   [R1] ★ each request to a JSON endpoint reads the answer whatever its status: none takes the JSON only when the
 *         status is ok, throws on a status before reading it, or leaves the answer unread.
 *   [R2] ★ each shows the refusal's sentence where the person acted: in the cell, row, list, panel, popup or card the
 *         request was made for (Alfa.refusal.show(), or the script's own place for its errors), or in the
 *         administrator's own dialog or notice right after the click (Alfa.alert(), Alfa.refused(), Alfa.notify()).
 *   [R3] ★ none says it in the browser's alert() or in the console.
 *   [R4] ★ every one of Joomla's fancy selects that searches an endpoint as typed (remote-search) in the
 *         administrator's templates, layouts and fields is listed (places, a price row's account, the account pickers,
 *         a cart rule's values); each is marked data-alfa-search, the mark counted as an attribute of its own and never
 *         by the attributes beside it, and its page loads the shared reader, which reads the field's own request when
 *         it ends; Joomla's field still asks in requestLookup() through Joomla.request() held in activeXHR, which that
 *         reading needs.
 *   [R5] the shared reader: Alfa.refusal.read(), show() and clear(); an answer that cannot be read says
 *         COM_ALFA_ANSWER_UNREADABLE, a word every Alfa administrator page has; the asset is registered, and every
 *         script or template that uses it loads it.
 *
 * Nothing is run: the scripts are read as files. Joomla's own fancy select is read from the docroot given.
 *
 *   php tests/admin/refusal-callers-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/refusal-callers-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/**
 * The requests to a JSON endpoint: endpoint, file (as the repository keeps it), the text that finds the request, which
 * one of that text in the file, what its handling holds (from the request to the next request of the file), and what
 * its file holds (the place a helper of the script writes the sentence).
 */
const CALLERS = [
    ['Cart::priceLineConfig', 'media/js/admin/cart-builder-line.js', 'fetch(options.quoteUrl', 1,
        ["showError((answer && answer.message) || options.failed || '');"], ['error.textContent = message;']],
    ['Cart::searchProducts', 'administrator/tmpl/cart/builder_line.php', 'fetch(searchUrl.value', 1,
        ['.then(Alfa.refusal.read)', 'Alfa.refusal.show(searchResults, payload.message);'], []],
    ['Category::inlineLoad', 'media/js/admin/inline-edit.js', "return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })", 1,
        ['return r.json();', '.catch(function () { return null; })', "throw new Error((res && res.message) || text(res ? 'COM_ALFA_INLINE_LOAD_FAILED' : 'COM_ALFA_ANSWER_UNREADABLE', ''));"], ["notify(err.message, 'error');"]],
    ['Category::inlineSave', 'media/js/admin/inline-edit.js', "return fetch(taskUrl(view, 'inlineSave')", 1,
        ['return r.json();', '.catch(function () { return null; })', "var err = new Error((res && res.message) || text('COM_ALFA_ANSWER_UNREADABLE', ''));"], ["notify(err.message, 'error');"]],
    ['Dashboard::follow', 'media/js/admin/dashboard-follow.js', "fetch(current.getAttribute('data-url')", 1,
        ['Alfa.refusal.show(current, reply.message);'], []],
    ['Discount::reach', 'media/js/admin/discount-reach.js', "fetch(card.getAttribute('data-url')", 1,
        ['fail(reply && reply.message);'], ["body.textContent = text || card.getAttribute('data-failed') || '';"]],
    // Where the trial's refusal is drawn (inside its popup) is tests/admin/popup-refusal-suite.php's.
    ['Discount::trial', 'media/js/admin/discount-trial.js', "fetch(trial.getAttribute('data-address')", 1,
        ['.then(Alfa.refusal.read)', 'failed(reply.message);'], ['answer.replaceChildren(said);']],
    ['Discount::variantCell', 'media/js/admin/discount-variants.js', 'fetch(address.toString()', 1,
        ['.then(Alfa.refusal.read)', 'Alfa.refusal.show(current, answer.message);'], []],
    ['Item::combinationDeleteCheck', 'media/js/admin/combinations.js', 'task=item.combinationDeleteCheck', 1,
        ['refusedDialog(json.message, false);'], ["Alfa.alert(message, { title: Joomla.Text._('COM_ALFA_COMBI_REFUSED_TITLE'), html: !!markup });"]],
    ['Item::generateCombinations', 'media/js/admin/combinations.js', 'task=item.generateCombinations', 1,
        ["refusedDialog(json.message, !!json.data && json.data.markup === true);"], []],
    ['Item::fieldsPopup', 'media/js/admin/combinations.js', 'task=item.fieldsPopup', 1,
        ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(container, json.message);'], []],
    ['Item::addOptions', 'media/js/admin/combinations.js', 'task=item.addOptions', 1,
        ['refusedDialog(json.message, false);'], []],
    ['Item::addInfoValues', 'media/js/admin/combinations.js', 'task=item.addInfoValues', 1,
        ['refusedDialog(json.message, false);'], []],
    ['Item::bulkStock', 'media/js/admin/combinations.js', 'task=item.bulkStock', 1,
        ['await Alfa.refusal.read(response);', "refusedDialog(json.message || '', !!json.data && json.data.markup === true);"], []],
    ['Item::fieldsPopup', 'media/js/admin/combinations.js', 'task=item.fieldsPopup', 2,
        ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(body, json.message);'], []],
    // A field's place drawn again after its New value window: said in that place.
    ['Item::fieldsPopup', 'media/js/admin/field-new-value.js', 'fetch(button.dataset.valueRefresh', 1,
        ['.then(Alfa.refusal.read)', 'Alfa.refusal.show(place, answer.message);'], []],
    ['Item::saveVisibility', 'media/js/admin/combinations.js', 'task=item.saveVisibility', 1,
        ['Alfa.refused(json.message, false);'], ['Alfa.refused = refusedDialog;']],
    ['Item::pricePreview', 'media/js/admin/prices.js', 'task=item.pricePreview', 1,
        ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(row, json.message);'], []],
    ['Item::relatedVariant', 'media/js/admin/related-products.js', 'fetch(address.toString()', 1,
        ['.then(Alfa.refusal.read)', 'Alfa.refusal.show(cell, answer.message);'], []],
    ['Itemdownloads::upload', 'administrator/tmpl/item/edit_downloads.php', "fetch('index.php?option=com_alfa&task=itemdownloads.' + task", 1,
        ['.then(Alfa.refusal.read)', "Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"], []],
    ['Itemdownloads::upload', 'administrator/tmpl/item/edit_combination.php', "fetch('index.php?option=com_alfa&task=itemdownloads.' + task", 1,
        ['.then(Alfa.refusal.read)', "Alfa.alert(json.message || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));"], []],
    ['Media::getSource', 'media/js/admin/mediazone.js', 'fetch(this.config.ajaxEndpoint', 1,
        ['.then(Alfa.refusal.read)', 'urlError.innerText = data.message;'], []],
    ['Media::getSource', 'media/js/admin/mediazone.js', 'fetch(this.config.ajaxEndpoint', 2,
        ['response.json().catch(', "this.showError(data.message || this.getText(this.config.messages.loadPreviewError, 'Error'));"], []],
    ['Notifications::markRead', 'media/js/admin/notifications.js', 'fetch(url, {', 1,
        ['.then(Alfa.refusal.read)', 'Alfa.refusal.show(panel(), answer.message);'], []],
    ['Order::updateOrder', 'media/js/admin/orders-list.js', 'fetch(url, {', 1,
        ['.then(Alfa.refusal.read, function () { return null; })', "? result.message || Joomla.Text._('COM_ALFA_ORDERS_STATUS_NOT_SAVED')"], []],
    ['Order::getOrderActions', 'media/js/admin/orders-list.js', 'fetch(url)', 1,
        ['.then(Alfa.refusal.read)', 'said(result.message);'], ['Alfa.refusal.show(el, message);']],
    // The orders list's Delete Permanently: said in the popup, which then has no red button.
    ['Orders::deleteCheck', 'media/js/admin/delete-button.js', 'fetch(popup.check', 1,
        ['.then(Alfa.refusal.read)', 'return Alfa.alert(answer.message, { title: popup.title });'], []],
    ['Order::searchProducts', 'media/js/admin/order-item.js', "fetch(searchUrl + '&q='", 1,
        ['.then(Alfa.refusal.read)', 'Alfa.refusal.show(searchResults, data.message);'], []],
    ['Order::previewOrderItem', 'media/js/admin/order-item.js', 'fetch(options.previewUrl', 1,
        ['show(answer);'], ["error.textContent = ok ? '' : String((answer && answer.message) || options.failed || '');"]],
    // Where the trial's refusal is drawn (inside its popup) is tests/admin/popup-refusal-suite.php's.
    ['Pagesection::trial', 'media/js/admin/section-trial.js', "fetch(opener.getAttribute('data-address')", 1,
        ['.then(Alfa.refusal.read)', 'failed(reply.message);'], ['answer.replaceChildren(said);']],
    ['Pagesection::variables', 'media/js/admin/section-variables.js', "fetch(panel.getAttribute('data-refresh')", 1,
        ["failed(panel, answer && answer.message, 'COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED');", 'Alfa.refusal.clear(panel);'], ['Alfa.refusal.show(panel, message || Joomla.Text._(key));']],
    // The product form's refresh of the Variables panel under each of its own sections: said in every row's panel.
    ['Item::sectionVariables', 'media/js/admin/section-variables.js', "fetch(all[0].getAttribute('data-refresh')", 1,
        ["current.forEach((panel) => failed(panel, answer && answer.message, 'COM_ALFA_ITEM_SECTION_VARIABLES_REFRESH_FAILED'));", 'Alfa.refusal.clear(panel);'], ['Alfa.refusal.show(panel, message || Joomla.Text._(key));']],
    ['Seo::getPreview', 'media/js/admin/seo.js', 'const response = await fetch(url, {', 1,
        ['await Alfa.refusal.read(response);', 'Alfa.refusal.show(said, responseData.message);'], ["const said = this.container.querySelector('[data-seo-preview-search]') || this.container;"]],
    ['Setup::state', 'media/js/admin/setup-dashboard.js', 'fetch(opts.stateUrl', 1,
        ['.then(Alfa.refusal.read)', "Alfa.notify(answer.message, 'error');"], []],
    ['Tasks::backgroundCard', 'media/js/admin/runner-kick.js', 'fetch(options.cardUrl', 1,
        ['Alfa.refusal.show(node, reply.message);'], []],
    ['Tasks::process', 'media/js/admin/task-progress.js', "fetch(card.getAttribute('data-url')", 1,
        ["error.textContent = (reply && reply.message) || '';", 'error.hidden = false;'], []],
    ['Toolaction::run', 'media/js/admin/sync-tools.js', 'return fetch(url, options)', 1,
        ['throw new Error((json && json.message) || failedText(r.status));'], ['ctx.status.textContent = errPrefix;']],
    ['User::deleteUserinfo', 'administrator/tmpl/user/edit.php', 'task=user.deleteUserinfo', 1,
        ["Alfa.alert((json && json.message) || Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));", ".catch(function () { Alfa.alert(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE')); });"], []],
];

/**
 * The other endpoints a listed request asks, beside the one it is listed with: the same script, the same handling.
 */
const SAME_REQUEST = [
    'Category::inlineLoad' => ['Manufacturer::inlineLoad', 'Item::inlineLoad'],
    'Category::inlineSave' => ['Manufacturer::inlineSave', 'Item::inlineSave'],
    'Itemdownloads::upload' => ['Itemdownloads::replace', 'Itemdownloads::delete'],
    'Notifications::markRead' => ['Notifications::dismiss'],
    'Toolaction::run' => ['Toolaction::plan', 'Toolaction::chunk'],
];

/**
 * The requests of the administrator's scripts that ask no JSON endpoint: file, the text that finds it, which one, what
 * it asks.
 */
const OTHER_REQUESTS = [
    ['media/js/admin/notifications.js', 'fetch(url, {', 2, 'the bell drawn again (notifications.panel, a piece of page)'],
    ['media/js/admin/orders-list.js', 'fetch(refreshUrl.toString()', 1, 'the orders list drawn again (the list page)'],
    ['media/js/admin/setup-dashboard.js', "fetch(body ? url : url + '&' + opts.token + '=1', init)", 1, 'the setup card drawn again (setup.card, a piece of page)'],
    ['media/js/admin/runner-kick.js', 'fetch(options.url', 1, 'a staff tick of the runner (runner.tick, a raw 204)'],
    ['media/js/admin/setup-dashboard.js', 'fetch(opts.tickUrl', 1, 'a staff tick of the runner that works the check the setup card follows (runner.tick, a raw 204, its answer not read: the card asked right after it says a refusal)'],
    ['media/js/admin/payment-checkup.js', 'fetch(button.dataset.url', 1, "a payment method's checkup (paymentcheckup, the payments session's)"],
    ['administrator/src/Service/Media/MediaFetch.php', '$this->maxBytes ??= MediaLimits::fetch();', 1, "no request: PHP's own method, MediaLimits::fetch(), the most bytes an image fetched by its address may hold (Joomla's Media limit, decision 8), which the scan reads as a script's fetch()"],
    ['media/js/admin/field-new-value.js', 'fetch(button.dataset.valueCheckin', 1, "a field checked in after its New value window closed by X or Esc (itemfields.checkin, Joomla's task, as Joomla's modals send it; its answer is not read)"],
];

/**
 * Joomla's fancy selects searching a JSON endpoint as staff type: endpoint, the file that draws the field, and how
 * that file loads the shared reader ('' for one whose page script depends on it).
 */
const FANCY_SEARCHES = [
    ['Cartrule::conditionValues', 'administrator/src/Field/CartruleGroupsField.php', "->useScript('com_alfa.admin.refusal')"],
    ['Places::search', 'administrator/layouts/places/picker.php', "->useScript('com_alfa.admin.refusal')"],
    // com_alfa.prices, which the price editor loads, depends on the shared reader.
    ['Users::search', 'administrator/layouts/prices/row.php', ''],
    // The account pickers: ScopeusersField (a rule's or a method's accounts), StaffusersField (an order status's
    // administrator recipients).
    ['Users::search', 'administrator/layouts/form/field/accounts.php', "->useScript('com_alfa.admin.refusal')"],
];

/**
 * The JSON endpoints no administrator script asks, and why.
 */
const NO_SCRIPT = [
    'Cart::addLine' => "a form of the cart builder's page; a refused form comes back to its page with the sentence",
    'Cart::applyCoupon' => "a form of the cart builder's page",
    'Cart::choosePayment' => "a form of the cart builder's page",
    'Cart::chooseShipment' => "a form of the cart builder's page",
    'Cart::createBuilderCart' => "a form of the carts list",
    'Cart::pointAddress' => "a form of the cart builder's page",
    'Cart::removeCoupon' => "a form of the cart builder's page",
    'Cart::removeLine' => "a form of the cart builder's page",
    'Cart::setLinePrice' => 'no administrator script asks it (asked from outside, as JSON)',
    'Cart::setQuantity' => "a form of the cart builder's page",
    'Cart::snapshot' => 'no administrator script asks it (asked from outside, as JSON)',
    'Cart::takeOver' => "a form of the cart builder's page",
    'Item::executeFieldAction' => "the item field plugins' own scripts (Configurator 3D, Subscription), packages of their own",
    'User::saveUserinfo' => "the customer details are saved by the page's form (user.saveUserinfoForm)",
];

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$root = \dirname(__DIR__, 2);
$installed = !is_dir($root . '/administrator/src');
$fancySelect = $docroot . '/media/system/js/fields/joomla-field-fancy-select.js';

if (!is_file($fancySelect)) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

// Where a file named by its place in the repository is: there, or where Joomla installs it.
$path = static function (string $file) use ($root, $installed, $docroot): string {
    if (!$installed) {
        return $root . '/' . $file;
    }

    return match (true) {
        str_starts_with($file, 'administrator/languages/') => $docroot . '/administrator/language/' . substr($file, \strlen('administrator/languages/')),
        str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
        str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
        default => $root . '/' . $file,
    };
};
$read = static fn (string $file): string => is_file($path($file)) ? (string) file_get_contents($path($file)) : '';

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

echo "Every administrator script that asks a JSON endpoint shows its refusal where the person acted\n" . str_repeat('=', 70) . "\n";

// The JSON endpoints, as the refusal suite posts to them.
$refusalSuite = $read('tests/admin/json-refusal-suite.php');
preg_match('/const JSON_ENDPOINTS = \[(.*?)\];/s', $refusalSuite, $block);
preg_match_all("/'([A-Za-z]+::[A-Za-z]+)'/", $block[1] ?? '', $named);
$endpoints = $named[1];
sort($endpoints);

/**
 * Script without its comments (block comments, and line comments that are not part of an address).
 */
$code = static fn (string $script): string => (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:\'"\w\\\\])//[^\n]*#'], '', $script);

/**
 * The places of the file's requests (fetch(), Joomla.request(), an XMLHttpRequest), comment lines and PHP's own
 * fetch() methods left out.
 *
 * @return list<int> Offsets in the file.
 */
$requestsOf = static function (string $source): array {
    $found = [];
    $offset = 0;

    foreach (preg_split('/(?<=\n)/', $source) as $line) {
        $trimmed = ltrim($line);

        if (!str_starts_with($trimmed, '//') && !str_starts_with($trimmed, '*') && !str_starts_with($trimmed, '/*')
            && preg_match_all('/(?<![\w$>.])fetch\(|Joomla\.request\(|new XMLHttpRequest\b/', $line, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as [$text, $at]) {
                if (!preg_match('/function\s+$/', substr($line, 0, $at))) {
                    $found[] = $offset + $at;
                }
            }
        }

        $offset += \strlen($line);
    }

    return $found;
};

/**
 * The offset of the request the text finds (the nth one), the start of the request it sits in.
 */
$placeOf = static function (string $source, string $anchor, int $nth) use ($requestsOf): ?int {
    $at = -1;

    for ($i = 0; $i < $nth; $i++) {
        $at = strpos($source, $anchor, $at + 1);

        if ($at === false) {
            return null;
        }
    }

    // The request the text is in or just after: the last request starting at or before the text's end.
    $requests = array_filter($requestsOf($source), static fn (int $request): bool => $request <= $at + \strlen($anchor));

    return $requests === [] ? null : max($requests);
};

/**
 * A request's handling: from it to the next request of the file, the next function or method declared, the end of its
 * script, or 3000 characters; its comments left out.
 */
$handlingOf = static function (string $source, int $start) use ($requestsOf, $code): string {
    $next = array_filter($requestsOf($source), static fn (int $request): bool => $request > $start);
    $end = min($next === [] ? \strlen($source) : min($next), $start + 3000);

    foreach (['</script>'] as $stop) {
        $at = strpos($source, $stop, $start);
        $end = $at === false ? $end : min($end, $at);
    }

    if (preg_match('/\n[ \t]*(?:async\s+)?(?:function\s+\w+\s*\(|(?!if\b|for\b|while\b|switch\b|catch\b)[A-Za-z_$][\w$]*\s*\([^)\n]*\)\s*\{[ \t]*\n)/', $source, $declared, PREG_OFFSET_CAPTURE, $start) === 1) {
        $end = min($end, $declared[0][1]);
    }

    return $code(substr($source, $start, $end - $start));
};

// ── R0 ──────────────────────────────────────────────────────────────────────
echo "R0 the list\n";
$scanned = [];

foreach (glob($path('media/js/admin') . '/*.js') ?: [] as $file) {
    if (!str_ends_with($file, '.min.js')) {
        $scanned['media/js/admin/' . basename($file)] = (string) file_get_contents($file);
    }
}

foreach (['administrator/tmpl', 'administrator/layouts', 'administrator/src'] as $folder) {
    $base = $path($folder);

    if (!is_dir($base)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $scanned[$folder . substr($file->getPathname(), \strlen($base))] = (string) file_get_contents($file->getPathname());
        }
    }
}

$madeRequests = [];

foreach ($scanned as $file => $source) {
    foreach ($requestsOf($source) as $at) {
        $madeRequests[] = $file . ' @' . $at;
    }
}

$listedRequests = [];
$unfound = [];

foreach ([...array_map(static fn (array $caller): array => [$caller[1], $caller[2], $caller[3]], CALLERS), ...OTHER_REQUESTS] as [$file, $anchor, $nth]) {
    $at = isset($scanned[$file]) ? $placeOf($scanned[$file], $anchor, $nth) : null;

    if ($at === null) {
        $unfound[] = "{$file}: {$anchor} ({$nth})";

        continue;
    }

    $listedRequests[] = $file . ' @' . $at;
}

sort($madeRequests);
sort($listedRequests);
$check('[R0] ★ every listed request is found in its file', $unfound, []);
$check('[R0] ★ every request of the administrator\'s scripts is listed, once (' . \count($madeRequests) . ' requests)', [
    'not listed' => array_values(array_diff($madeRequests, $listedRequests)),
    'listed twice' => array_values(array_unique(array_diff_assoc($listedRequests, array_unique($listedRequests)))),
], ['not listed' => [], 'listed twice' => []]);

$accounted = [];

foreach (CALLERS as [$endpoint]) {
    $accounted[] = $endpoint;
    array_push($accounted, ...(SAME_REQUEST[$endpoint] ?? []));
}

foreach (FANCY_SEARCHES as [$endpoint]) {
    $accounted[] = $endpoint;
}

array_push($accounted, ...array_keys(NO_SCRIPT));
$accounted = array_values(array_unique($accounted));
sort($accounted);
$check('[R0] ★ each of the ' . \count($endpoints) . ' JSON endpoints is asked by a listed request, a fancy select, or no script (with the reason)', [
    'not accounted for' => array_values(array_diff($endpoints, $accounted)),
    'not an endpoint' => array_values(array_diff($accounted, $endpoints)),
], ['not accounted for' => [], 'not an endpoint' => []]);

// ── R1, R2, R3 ──────────────────────────────────────────────────────────────
$unread = [];
$unshown = [];
$console = [];

foreach (CALLERS as [$endpoint, $file, $anchor, $nth, $inHandling, $inFile]) {
    $source = $scanned[$file] ?? '';
    $at = $placeOf($source, $anchor, $nth);
    $handling = $at === null ? '' : $handlingOf($source, $at);
    $label = "{$endpoint} ({$file})";

    if ($handling === ''
        || preg_match('/\.ok\s*\?\s*\w+\.(?:json|text)\(\)\s*:\s*null/', $handling)
        || preg_match('/if\s*\(\s*!\s*\w+\.ok\s*\)\s*\{?\s*throw\b/', $handling)
        || preg_match('/^[^;]*?\)\s*\.then\(\s*(?:function\s*\(\s*\)|\(\s*\)\s*=>)/s', $handling)) {
        $unread[] = $label;
    }

    foreach ($inHandling as $text) {
        if (!str_contains($handling, $text)) {
            $unshown[] = "{$label}: {$text}";
        }
    }

    foreach ($inFile as $text) {
        if (!str_contains($source, $text)) {
            $unshown[] = "{$label}, its file: {$text}";
        }
    }

    if (preg_match('/(?<![\w.])alert\(|\bconsole\./', $handling)) {
        $console[] = $label;
    }
}

echo "R1 read whatever the status\n";
$check('[R1] ★ each request to a JSON endpoint reads the answer whatever its status (' . \count(CALLERS) . ' requests)', $unread, []);

echo "R2 shown where the person acted\n";
$check('[R2] ★ each shows the refusal\'s sentence in the place it was asked for, or in the administrator\'s own dialog or notice', $unshown, []);

echo "R3 no alert(), no console\n";
$check('[R3] ★ none says it in the browser\'s alert() or in the console', $console, []);

// ── R4 ──────────────────────────────────────────────────────────────────────
echo "R4 Joomla's fancy selects\n";

/**
 * A PHP file without its comments, so a docblock that names an attribute does not count as drawing it.
 */
$phpCode = static function (string $source): string {
    $kept = '';

    foreach (token_get_all($source) as $token) {
        if (!\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $kept .= \is_array($token) ? $token[1] : $token;
        }
    }

    return $kept;
};
// An attribute, as a word of its own: never read by the attribute before or after it.
$attribute = static fn (string $name): string => '/(?<![\w-])' . preg_quote($name, '/') . '(?![\w-])/';
$drawers = [];

foreach ($scanned as $file => $source) {
    if (str_ends_with($file, '.php') && preg_match($attribute('remote-search'), $phpCode($source)) === 1) {
        $drawers[] = $file;
    }
}

$listed = array_values(array_unique(array_column(FANCY_SEARCHES, 1)));
sort($drawers);
sort($listed);
$check('[R4] ★ every fancy select searching as typed (remote-search) in the templates, layouts and fields is drawn by a listed file (' . \count($drawers) . ' files)', [
    'not listed' => array_values(array_diff($drawers, $listed)),
    'draws none' => array_values(array_diff($listed, $drawers)),
], ['not listed' => [], 'draws none' => []]);
$unmarked = [];

foreach (FANCY_SEARCHES as [$endpoint, $file, $loads]) {
    $drawn = $phpCode($read($file));
    $searches = preg_match_all($attribute('remote-search'), $drawn);
    $marks = preg_match_all($attribute('data-alfa-search'), $drawn);

    if ($searches === 0 || $marks !== $searches) {
        $unmarked[] = "{$endpoint} ({$file}): {$marks} of {$searches} searches marked data-alfa-search";
    }

    if ($loads !== '' && !str_contains($drawn, $loads)) {
        $unmarked[] = "{$endpoint} ({$file}): the reader not loaded ({$loads})";
    }
}

$check('[R4] ★ each is marked data-alfa-search, as an attribute of its own, and loads the shared reader', $unmarked, []);
$joomlaField = (string) file_get_contents($fancySelect);
$assets = json_decode($read('media/joomla.asset.json'), true)['assets'] ?? [];
$pricesScript = array_values(array_filter($assets, static fn (array $asset): bool => $asset['name'] === 'com_alfa.prices' && $asset['type'] === 'script'))[0] ?? [];
$check('[R4] ★ Joomla\'s fancy select asks in requestLookup() through Joomla.request() held in activeXHR; the price editor\'s script loads the reader', [
    (bool) preg_match('/\n  requestLookup\(\) \{/', $joomlaField),
    str_contains($joomlaField, 'this.activeXHR = Joomla.request({'),
    str_contains($joomlaField, "this.select.addEventListener('search', () => {"),
    \in_array('com_alfa.admin.refusal', $pricesScript['dependencies'] ?? [], true),
], [true, true, true, true]);

// ── R5 ──────────────────────────────────────────────────────────────────────
echo "R5 the shared reader\n";
$reader = $read('media/js/admin/refusal.js');
$readerCode = $code($reader);
$check('[R5] the reader: the JSON whatever the status, an unreadable answer\'s sentence, one note per place, the fancy selects\' own request read', [
    str_contains($reader, 'const read = (response) => response.json().then((answer) => {'),
    str_contains($reader, "const unreadable = () => ({ success: false, message: Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), data: null });"),
    str_contains($reader, 'if (!response.ok && answer.success !== false) {'),
    str_contains($reader, "note.setAttribute('role', 'alert');"),
    str_contains($reader, "window.customElements.get('joomla-field-fancy-select').prototype.requestLookup.call(this);"),
    str_contains($reader, "request.addEventListener('loadend', () => {"),
    str_contains($reader, "const SEARCH = 'joomla-field-fancy-select[data-alfa-search]';"),
    str_contains($reader, 'window.Alfa.refusal = { read, show, clear };'),
    (bool) preg_match('/(?<![\w.])alert\(|\bconsole\./', $readerCode),
], [true, true, true, true, true, true, true, true, false]);

$missing = [];
$registered = false;

foreach ($assets as $asset) {
    if ($asset['name'] === 'com_alfa.admin.refusal' && $asset['type'] === 'script') {
        $registered = ($asset['uri'] ?? '') === 'com_alfa/admin/refusal.min.js' && ($asset['dependencies'] ?? []) === ['core'];
    }

    if ($asset['type'] !== 'script' || !preg_match('#^com_alfa/admin/(.+)\.min\.js$#', (string) ($asset['uri'] ?? ''), $m) || $m[1] === 'refusal') {
        continue;
    }

    if (str_contains($read('media/js/admin/' . $m[1] . '.js'), 'Alfa.refusal.') && !\in_array('com_alfa.admin.refusal', $asset['dependencies'] ?? [], true)) {
        $missing[] = $asset['name'];
    }
}

foreach ($scanned as $file => $source) {
    if (str_ends_with($file, '.php') && str_contains($source, 'Alfa.refusal.') && !str_contains($source, "useScript('com_alfa.admin.refusal')")) {
        $missing[] = $file;
    }
}

$words = (array) parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'), false, INI_SCANNER_RAW);
$check('[R5] the asset is registered, every script and template using the reader loads it; the word is there and every Alfa page has it', [
    $registered,
    $missing,
    isset($words['COM_ALFA_ANSWER_UNREADABLE']),
    str_contains($read('administrator/src/Dispatcher/Dispatcher.php'), "Text::script('COM_ALFA_ANSWER_UNREADABLE');"),
], [true, [], true, true]);

echo "\nrefusal callers: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

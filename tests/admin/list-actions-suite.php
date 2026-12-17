<?php

/**
 * A LIST'S BUTTONS SAY WHAT EACH ONE DOES, AND EVERY DELETE ASKS IN ALFA'S OWN POPUP.
 *
 * The trash of the orders showed two buttons called Restore in Greek, both with a tick: one brought the orders back, the
 * other released their edit locks (Joomla's Check-in, the same word in its Greek pack). Empty Trash deleted the ticked
 * rows, not the trash, and asked in Joomla's plain dialog. Now the words and the icons are Alfa's (Toolbar\ListActions,
 * Button\RowLock), and the one delete button asks in the administrator's own popup (Toolbar\DeleteButton,
 * delete-button.js).
 *
 *   [LA1] ★ the 17 lists that lock their records, with and without the trash shown: Move to trash, Restore from the trash
 *         (orders), Unlock and Delete Permanently, each with its icon, its task and its wait for a ticked row; no list
 *         offers Delete Permanently outside the trash, nor Move to trash in it.
 *   [LA2] ★ no two buttons of a list share a word or an icon, in English and in Greek.
 *   [LA3] ★ every Delete of the lists and of the order's and the cart's windows: what its popup asks and says, the red
 *         button's word, how many are selected for a list alone. No question stands in the body, and what cannot be undone
 *         is said once. The products' says that the files of their images go with them while Complete Media Deletion
 *         is on, and that they stay on the server while it is off.
 *   [LA4] ★ the sweep: no view draws a delete, a check-in, a trash or a restore another way, or with Joomla's words, and
 *         no list draws Joomla's lock.
 *   [LA5] ★ in Chrome, on a list: the button waits for a tick; its popup has the question in the header, the count and
 *         what it says in the body, Cancel on the left and the red button, with the bin, on the right; Cancel and
 *         Escape post nothing, the red button posts the task and the ticked rows, once.
 *   [LA6] ★ in Chrome, on the orders: the press asks the server with the token and the ticked orders. Some can be
 *         deleted: the red button posts those alone. None: there is only Close. The server refuses or does not answer:
 *         the popup says so, and nothing is posted. A header is text, whatever is in it.
 *   [LA7] ★ the lock of a row: Unlock for who may release it, Locked for who may not, with who has it open and since
 *         when, the name as text.
 *   [LA8] ★ what is said after: Unlock says unlocked, and why not in words of its own; the orders speak of orders, and one
 *         restored is not said to be published; Feature and Unfeature count the records that changed. No count leaves
 *         a language key on the page.
 *   [LA10] ★ every list of the component's: each task its page offers has a text for each of its answers, with nothing
 *         ticked, one or more done, refused, refused after a part was done, and refused without a word; no language key
 *         is shown.
 *   [LA11] ★ Unlock on records of the run: it says how many were locked and are released, not how many were ticked, and
 *         none when none was; one another user has open stays locked and the ones after it are released, and both are
 *         said; for a user with Global Check-in all are released. Without the permission, or with an id that is no
 *         record, nothing is released, and why.
 *   [LA12] ★ a plugin that says no, to a change of state and to a delete, on every list: the records are as they were,
 *         no number is said, and that the plugin gave no reason is. A list's own rule is said once.
 *   [LA13] ★ what the lists' own rules keep: the default location, the default currency, a system field, a consumer
 *         that is no webhook, an archived product. Refused whole, the reason alone is said; with others ticked, those
 *         that changed are counted beside it, also when a plugin says no after the change. A user without the
 *         permission is told so. A failed write is said without the database's own words.
 *   [LA9] every table of the shop holds the rows it held, and no statement of the run named one.
 *
 * The screens are whole pages of the administrator on a run of its own tables, with two records of the run's own in
 * every list (harness AdminPages, ScreenRows, IsolatedRun), dropped with it. The component's options are those of a new
 * installation, never the shop's, and an arm that follows one gives it itself. Which orders the server lets be deleted
 * is tests/orders/order-delete-check-suite.php's.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/list-actions-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd() . '/administrator');

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

if (!is_file(JPATH_BASE . '/includes/defines.php')) {
    echo "skipped: no Joomla here, run it from a docroot\n";
    exit(2);
}

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

$harness = \dirname(__DIR__) . '/harness/';

foreach (['IsolatedRun', 'BackgroundTables', 'Languages', 'ApiCall', 'AdminPages', 'HeadlessChrome', 'OwnShop', 'ScreenRows', 'SiteTemplate', 'SourceFile'] as $part) {
    require_once $harness . $part . '.php';
}

use Alfa\Component\Alfa\Administrator\Button\RowLock;
use Alfa\Component\Alfa\Administrator\Controller\ItemsController;
use Alfa\Component\Alfa\Administrator\Controller\LabelsController;
use Alfa\Component\Alfa\Administrator\Controller\OrdersController;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Model\LabelModel;
use Alfa\Component\Alfa\Administrator\Service\ListUnlock;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Administrator\Table\LabelTable;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\Event;
use Joomla\Input\Input;
use Joomla\Session\SessionInterface;

/** The lists whose records are locked while somebody edits them, each with a trash of its own. */
const LOCKING = ['cartrules', 'categories', 'currencies', 'discounts', 'formfieldgroups', 'formfields', 'itemfields', 'items', 'labels', 'manufacturers', 'orders', 'orderstatuses',
    'pagesections', 'payments', 'places', 'shipments', 'taxes'];

/** Every Delete: its task, the question, and the key of what the popup says besides that it cannot be undone. */
const DELETES = [
    'cartrules.delete' => ['Delete the selected cart rules permanently?', 'COM_ALFA_DELETE_SAYS_CARTRULES'],
    'categories.delete' => ['Delete the selected categories permanently?', 'COM_ALFA_DELETE_SAYS_CATEGORIES'],
    'currencies.delete' => ['Delete the selected currencies permanently?', 'COM_ALFA_DELETE_SAYS_CURRENCIES'],
    'discounts.delete' => ['Delete the selected discounts permanently?', 'COM_ALFA_DELETE_SAYS_DISCOUNTS'],
    'formfieldgroups.delete' => ['Delete the selected field groups permanently?', 'COM_ALFA_FORMFIELDGROUP_DELETE_CONFIRM'],
    'formfields.delete' => ['Delete the selected form fields permanently?', 'COM_ALFA_FORMFIELD_DELETE_CONFIRM'],
    'itemfields.delete' => ['Delete the selected fields permanently?', 'COM_ALFA_ITEMFIELD_DELETE_CONFIRM'],
    'items.delete' => ['Delete the selected products permanently?', 'COM_ALFA_DELETE_SAYS_ITEMS'],
    'labels.delete' => ['Delete the selected labels permanently?', 'COM_ALFA_DELETE_SAYS_LABELS'],
    'manufacturers.delete' => ['Delete the selected manufacturers permanently?', 'COM_ALFA_DELETE_SAYS_MANUFACTURERS'],
    'orderstatuses.delete' => ['Delete the selected order statuses permanently?', ''],
    'pagesections.delete' => ['Delete the selected sections permanently?', 'COM_ALFA_DELETE_SAYS_PAGESECTIONS'],
    'payments.delete' => ['Delete the selected payment methods permanently?', ''],
    'places.delete' => ['Delete the selected countries and regions permanently?', 'COM_ALFA_DELETE_SAYS_PLACES'],
    'shipments.delete' => ['Delete the selected shipping methods permanently?', ''],
    'taxes.delete' => ['Delete the selected taxes permanently?', 'COM_ALFA_DELETE_SAYS_TAXES'],
    'documentseries.delete' => ['Delete the selected document series permanently?', ''],
    'documenttypes.delete' => ['Delete the selected document types permanently?', ''],
    'locations.delete' => ['Delete the selected stock locations permanently?', ''],
    'outbound.delete' => ['Delete the selected entries permanently?', 'COM_ALFA_TASKS_DELETE_CONFIRM'],
    'stockalerts.delete' => ['Delete the selected requests permanently?', 'COM_ALFA_DELETE_SAYS_STOCKALERTS'],
    'tasks.delete' => ['Delete the selected entries permanently?', 'COM_ALFA_TASKS_DELETE_CONFIRM'],
    'webhooks.delete' => ['Delete the selected webhooks permanently?', 'COM_ALFA_DELETE_SAYS_WEBHOOKS'],
    'order.deletePayment' => ['Delete this payment permanently?', ''],
    'order.deleteShipment' => ['Delete this shipment permanently?', 'COM_ALFA_DELETE_SAYS_SHIPMENT'],
    'order.deleteOrderItem' => ['Delete this product from the order?', 'COM_ALFA_DELETE_SAYS_ORDER_ITEM'],
    'cart.removeLine' => ['Delete this product from the cart?', ''],
];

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

echo "A list's buttons say what each one does, and every delete asks in Alfa's own popup\n", str_repeat('=', 70), "\n";

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$run = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zactions', settings: []);
$run->heldOrders();
$run->shopTables(['menu', 'menu_types', 'modules', 'modules_menu']);
$run->siteTables();
$db = $run->db;
$p = $db->getPrefix();
$oracle = BackgroundTables::second();
$shop = (string) IsolatedRun::site();
$before = BackgroundTables::census(db: $oracle, prefix: $shop);
/** The component's options on the run: a new installation's with these over them, and the run's own folders. */
$options = static function (array $own) use ($db): void {
    $db->setQuery('UPDATE `#__extensions` SET params = ' . $db->quote(json_encode([
        'media_save_location' => IsolatedRun::uploadFolder(), 'downloads_storage_path' => IsolatedRun::downloadStore(),
    ] + $own + ComponentOptions::defaults(), JSON_THROW_ON_ERROR)) . " WHERE type = 'component' AND element = 'com_alfa'")->execute();
};
$options(['media_full_deletion' => 1]);
$db->setQuery("UPDATE `#__extensions` SET enabled = 1 WHERE (folder = 'api-authentication' AND element = 'token') OR (folder IN ('user', 'webservices') AND element IN ('token', 'alfa'))")->execute();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
$app->loadDocument();
SiteTemplate::pin($app, $db);

$api = ApiCall::open($db, (string) $app->get('secret'));
$ids = ScreenRows::fill(db: $db, post: static function (string $resource, array $body) use ($api): int {
    $answer = $api->request('POST', 'v1/alfa/' . $resource, $body);

    if ($answer['status'] !== 201) {
        throw new RuntimeException('The run\'s own record was refused: ' . $resource . ' ' . $answer['status'] . ' ' . substr($answer['body'], 0, 400));
    }

    return (int) ($answer['json']['data']['id'] ?? 0);
});
$db->setQuery('UPDATE `#__alfa_orders` SET state = -2')->execute();

// The pages: the 17 lists with and without the trash shown, the lists that have none, and the windows with a Delete.
$alfa = 'option=com_alfa&view=';
$queries = [];

foreach (LOCKING as $list) {
    $queries[$list] = $alfa . $list . ($list === 'orders' ? '&filter[show_trashed]=0' : '&filter[state]=');
    $queries[$list . ' trash'] = $alfa . $list . ($list === 'orders' ? '&filter[show_trashed]=1' : '&filter[state]=-2');
}

foreach (['documentseries', 'documenttypes', 'locations', 'outbound', 'stockalerts', 'tasks', 'usergroups', 'users', 'webhooks'] as $list) {
    $queries[$list] = $alfa . $list;
}

$order = $ids['orders'][0];
$queries['the payment window'] = $alfa . 'order&tmpl=component&layout=edit_payment&id=' . $ids['order_payments'][0] . '&id_order=' . $order;
$queries['the shipment window'] = $alfa . 'order&tmpl=component&layout=edit_shipment&id=' . $ids['order_shipments'][0] . '&id_order=' . $order;
$queries['the order product window'] = $alfa . 'order&tmpl=component&layout=edit_order_item&id=' . $ids['lines'][0] . '&id_order=' . $order;
$queries['the cart product window'] = $alfa . 'cart&tmpl=component&layout=builder_line&cart_id=' . $ids['carts'][0] . '&line_id=' . $ids['cart_items'][0];

/**
 * The buttons of a page's toolbar, by the task each posts: its word, its icon, whether it waits for a ticked row, and
 * what a Delete's popup says. A page that was not drawn may be empty, and has none.
 */
$buttonsOf = static function (string $file): array {
    $markup = (string) file_get_contents($file);
    $page = new DOMDocument();
    $markup === '' || $page->loadHTML($markup, LIBXML_NOERROR);
    $found = [];

    foreach ($page->getElementsByTagName('joomla-toolbar-button') as $element) {
        $button = $element->getElementsByTagName('button')->item(0);

        if (!$button instanceof DOMElement) {
            continue;
        }

        $popup = json_decode($button->getAttribute('data-alfa-delete'), true);
        $task = $element->getAttribute('task') ?: (string) ($popup['task'] ?? '');

        if ($task === '') {
            continue;
        }

        $icon = $button->getElementsByTagName('span')->item(0);
        $found[$task] = [
            'word' => trim($button->textContent),
            'icon' => $icon instanceof DOMElement ? $icon->getAttribute('class') : '',
            'waits' => $element->hasAttribute('list-selection'),
            'red' => str_contains($button->getAttribute('class'), 'btn-danger'),
            'popup' => $popup,
        ];
    }

    return $found;
};

/** The tasks on ticked rows that a list's page offers, in its toolbar or on a row: labels.unpublish is unpublish. */
$tasksOf = static function (string $file, string $list): array {
    preg_match_all('/\b' . $list . '\.(publish|unpublish|archive|trash|delete|checkin|featured|unfeatured)\b/', (string) file_get_contents($file), $found);

    return array_values(array_unique($found[1]));
};

$pages = AdminPages::serve(userId: $api->userId);
$languages = array_values(array_filter(['en-GB', 'el-GR'], static fn (string $tag): bool => $tag === 'en-GB' || Languages::packInstalled($tag)));
$drawn = [];
$broken = [];

foreach ($languages as $language) {
    foreach ($pages->make(queries: $language === 'en-GB' ? $queries : array_filter($queries, static fn (string $name): bool => \in_array(strtok($name, ' '), LOCKING, true), ARRAY_FILTER_USE_KEY), language: $language) as $name => $page) {
        $page['problem'] === '' || $broken[] = $language . ' ' . $name . ': ' . $page['problem'];
        $drawn[$language][$name] = ['address' => $page['address'], 'buttons' => $buttonsOf($page['file']), 'tasks' => $tasksOf($page['file'], strtok($name, ' '))];
    }
}

$check('every page is drawn', $broken, []);

// [LA1]
$wrong = [];

foreach (LOCKING as $list) {
    $plain = $drawn['en-GB'][$list]['buttons'];
    $trash = $drawn['en-GB'][$list . ' trash']['buttons'];
    $as = static fn (?array $button): ?array => $button === null ? null : [$button['word'], $button['icon'], $button['waits'], $button['red']];
    $got = [
        $as($plain[$list . '.trash'] ?? null), $as($plain[$list . '.checkin'] ?? null), $as($plain[$list . '.delete'] ?? null),
        $as($trash[$list . '.trash'] ?? null), $as($trash[$list . '.checkin'] ?? null), $as($trash[$list . '.delete'] ?? null),
        $list === 'orders' ? $as($trash['orders.publish'] ?? null) : null,
    ];
    $unlock = ['Unlock', 'fas fa-lock-open', true, false];
    $want = [
        ['Move to trash', 'icon-trash', true, false], $unlock, null, null, $unlock, ['Delete Permanently', 'icon-delete', true, true],
        $list === 'orders' ? ['Restore from the trash', 'fas fa-trash-arrow-up', true, false] : null,
    ];
    $got === $want || $wrong[$list] = $got;
}

$check('[LA1] ★ the 17 lists: Move to trash, Unlock, Delete Permanently in the trash alone, and the orders\' Restore from the trash, each with its icon', $wrong, []);

// [LA2]
$shared = [];

foreach ($drawn as $language => $screens) {
    foreach ($screens as $name => $screen) {
        foreach (['word', 'icon'] as $what) {
            $twice = array_keys(array_filter(array_count_values(array_column($screen['buttons'], $what)), static fn (int $times): bool => $times > 1));
            $twice === [] || $shared[] = $language . ' ' . $name . ': ' . implode(', ', $twice);
        }
    }
}

$check('[LA2] ★ no two buttons of a list share a word or an icon (' . implode(' and ', $languages) . ')', $shared, []);

// [LA3]
$popups = [];

foreach ($drawn['en-GB'] as $screen) {
    foreach ($screen['buttons'] as $task => $button) {
        $button['popup'] === null || $popups[$task] = $button;
    }
}

$wrong = [];
$undone = 'This cannot be undone.';

foreach (DELETES as $task => [$asks, $says]) {
    $ofList = !str_starts_with($task, 'order.') && !str_starts_with($task, 'cart.');
    $word = \in_array(strtok($task, '.'), LOCKING, true) ? 'Delete Permanently' : 'Delete';
    $want = ['task' => $task, 'title' => $asks, 'says' => $says === '' ? [$undone] : [Text::_($says), $undone], 'count' => $ofList ? 'Selected: %d' : '', 'confirm' => $word];
    $got = $popups[$task]['popup'] ?? null;
    $got === $want && $popups[$task]['waits'] === $ofList && $popups[$task]['word'] === $word || $wrong[$task] = $got;
}

$check('[LA3] ★ every Delete asks its question and says what goes or stays (' . \count(DELETES) . ')', [$wrong, array_values(array_diff(array_keys($popups), array_keys(DELETES)))], [[], ['orders.delete']]);
$sentences = array_filter(array_map(static fn (array $delete): string => $delete[1] === '' ? '' : Text::_($delete[1]), DELETES));
$check('[LA3] ★ what a popup says is a sentence of its own: no question, not the end of every popup, no language key',
    array_keys(array_filter($sentences, static fn (string $says): bool => preg_match('/\?|undone|COM_ALFA/', $says) === 1)), []);
$check('[LA3] ★ the orders\' Delete asks the server first', $popups['orders.delete']['popup'] ?? null, [
    'task' => 'orders.delete', 'check' => 'index.php?option=com_alfa&task=orders.deleteCheck&format=json', 'title' => 'Nothing was deleted',
    'unanswered' => 'The server did not say which of the selected records can be deleted. Try again.',
]);

// The products' trash with Complete Media Deletion on, as every page above, and made again with it off.
$options(['media_full_deletion' => 0]);
$kept = $pages->make(queries: ['items trash' => $queries['items trash']], language: 'en-GB')['items trash'];
$options(['media_full_deletion' => 1]);
$check('[LA3] ★ the products\' popup: with Complete Media Deletion on the files of their images go with them, with it off they stay on the server', [
    $popups['items.delete']['popup']['says'] ?? null, $buttonsOf($kept['file'])['items.delete']['popup']['says'] ?? null,
], [[
    'Their variants, prices, texts, images and files go with them, and the carts that hold them lose them. A product that was sold on an order is not deleted: it is archived.', $undone,
], [
    'Their variants, prices, texts and downloadable files go with them, and the carts that hold them lose them. The files of their images stay on the server. A product that was sold on an order is not deleted: it is archived.', $undone,
]]);

// [LA4]
$component = JPATH_ADMINISTRATOR . '/components/com_alfa';
$own = ['src/Toolbar/DeleteButton.php', 'src/Toolbar/ListActions.php', 'src/Button/RowLock.php'];
$elsewhere = [];

foreach (['src', 'tmpl', 'layouts'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($component . '/' . $folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = substr((string) $file, \strlen($component) + 1);

        if (!str_ends_with($path, '.php') || \in_array($path, $own, true)) {
            continue;
        }

        preg_match_all('/JTOOLBAR_(?:CHECKIN|UNTRASH|EMPTY_TRASH|TRASH)\b|jgrid\.checkedout|ToolbarHelper::(?:deleteList|trash|checkin)\(|\$(?:toolbar|childBar|bar|this->toolbar)->(?:delete|trash|checkin)\(/', SourceFile::code((string) $file), $found);

        foreach ($found[0] as $call) {
            $elsewhere[] = $path . ': ' . $call;
        }
    }
}

$check('[LA4] ★ no view draws a delete, a check-in, a trash or a lock another way, or with Joomla\'s words', $elsewhere, []);

// [LA5] [LA6]
$chrome = HeadlessChrome::binary() !== '';
$deletable = $ids['orders'][1];
$answer = static fn (array $deletable): array => ['success' => true, 'message' => null, 'messages' => null, 'data' => [
    'deletable' => $deletable, 'title' => 'Delete <b>1</b> order?', 'confirm' => $deletable === [] ? '' : 'Delete 1 order permanently', 'html' => '<p>The <b>orders</b></p>',
]];
$seen = !$chrome ? null : HeadlessChrome::session('<p>list actions</p>', static function (HeadlessChromeTab $tab) use ($drawn, $answer, $deletable): array {
    $until = static function (string $condition) use ($tab): bool {
        for ($try = 0; $try < 160; $try++) {
            if ($tab->evaluate($condition) === true) {
                return true;
            }

            $tab->wait(25);
        }

        return false;
    };
    // The page opened anew, its posts kept instead of sent, its requests answered by the suite.
    $open = static function (string $name) use ($tab, $until, $drawn): bool {
        $tab->evaluate('window.before = true');
        $tab->call('Page.navigate', ['url' => $drawn['en-GB'][$name]['address']]);
        $ready = $until('window.before !== true && document.readyState === "complete" && customElements.get("joomla-dialog") !== undefined');
        $tab->evaluate('window.posts = []; window.asked = [];'
            . 'document.addEventListener("submit", (event) => { event.preventDefault(); const sent = new FormData(event.target); window.posts.push([sent.get("task"), sent.getAll("cid[]"), sent.get("boxchecked")]); }, true);');

        return $ready;
    };
    $tick = static fn (string $which): mixed => $tab->evaluate('document.querySelectorAll("input[name=\'cid[]\']").forEach((box) => { if (' . $which . ') { box.click(); } })');
    $press = static fn (): mixed => $tab->evaluate('document.querySelector("#toolbar-delete button").click()');
    $popup = 'document.querySelector("joomla-dialog[open], joomla-dialog dialog[open]")?.closest("joomla-dialog")';
    /** The popup as the reader has it: its header, its body's paragraphs, its buttons from left to right. */
    $read = static function () use ($tab, $until, $popup): mixed {
        if (!$until($popup . ' !== undefined && ' . $popup . ' !== null')) {
            return null;
        }

        return $tab->evaluate('(() => { const box = ' . $popup . '; const buttons = [...box.querySelectorAll(".btn-toolbar button")].sort((a, b) => a.getBoundingClientRect().left - b.getBoundingClientRect().left);'
            . ' return { header: box.querySelector(".joomla-dialog-header").textContent.trim(), marks: box.querySelectorAll(".joomla-dialog-header b").length,'
            . ' body: [...box.querySelectorAll(".joomla-dialog-body p")].map((part) => part.textContent.trim()),'
            . ' buttons: buttons.map((button) => [button.textContent.trim(), button.classList.contains("btn-danger"), button.querySelector("span")?.className || ""]) }; })()');
    };
    $click = static function (bool $red) use ($tab, $until, $popup): bool {
        $tab->evaluate($popup . '.querySelector(".btn-toolbar ' . ($red ? '.btn-danger' : 'button:not(.btn-danger)') . '").click()');

        return $until('document.querySelector("joomla-dialog") === null');
    };
    $posts = static fn (): mixed => $tab->evaluate('window.posts');
    $answers = static fn (string $script): mixed => $tab->evaluate('window.fetch = (address, request) => { window.asked.push([address, request.method, request.body.getAll("cid[]"), request.body.get(Joomla.getOptions("csrf.token"))]); return ' . $script . '; }');
    $json = static fn (array $said, int $status = 200): string => 'Promise.resolve(new Response(' . json_encode(json_encode($said)) . ', { status: ' . $status . ' }))';

    // [LA5]
    $seen = ['opened' => [$open('locations')]];
    $press();
    $tab->wait(300);
    $seen['no tick'] = $tab->evaluate('document.querySelector("joomla-dialog") === null');
    $tick('true');
    $seen['ticked'] = $tab->evaluate('document.querySelectorAll("input[name=\'cid[]\']:checked").length');
    $press();
    $seen['popup'] = $read();
    $seen['cancel'] = [$click(false), $posts()];
    $press();
    $read();
    $tab->key('Escape');
    $seen['escape'] = [$until('document.querySelector("joomla-dialog") === null'), $posts()];
    $press();
    $read();
    $seen['red'] = [$click(true), $posts()];
    $seen['boxes'] = $tab->evaluate('[...document.querySelectorAll("input[name=\'cid[]\']")].map((box) => box.value)');

    // [LA6]
    $seen['opened'][] = $open('orders trash');
    $answers($json($answer([$deletable])));
    $tick('true');
    $press();
    $seen['orders popup'] = $read();
    $seen['orders asked'] = $tab->evaluate('window.asked');
    $seen['orders red'] = [$click(true), $posts()];
    $seen['opened'][] = $open('orders trash');
    $tick('true');

    foreach (['none' => $json($answer([])), 'refused' => $json(['success' => false, 'message' => 'The token did not match.', 'messages' => null, 'data' => null], 403), 'silent' => 'Promise.reject(new Error("gone"))'] as $how => $script) {
        $answers($script);
        $press();
        $seen[$how] = [$read(), $click(false), $posts()];
    }

    return $seen;
});

if (!$chrome) {
    $unmeasured[] = '[LA5] and [LA6], the popups in a browser';
} elseif (!\is_array($seen)) {
    $check('[LA5] [LA6] Chrome opened the lists', false, true);
} else {
    $check('[LA5] the pages are ready', $seen['opened'], [true, true, true]);
    $check('[LA5] ★ with no row ticked the button opens nothing', $seen['no tick'], true);
    $check('[LA5] ★ the popup asks in its header, says how many and that it cannot be undone, Cancel on the left, the red button on the right', $seen['popup'], [
        'header' => 'Delete the selected stock locations permanently?', 'marks' => 0, 'body' => ['Selected: ' . $seen['ticked'], $undone],
        'buttons' => [['Cancel', false, ''], ['Delete', true, 'icon-trash']],
    ]);
    $check('[LA5] ★ Cancel and Escape close it and post nothing', [$seen['cancel'], $seen['escape']], [[true, []], [true, []]]);
    $check('[LA5] ★ the red button posts the task and the ticked rows, once', [$seen['ticked'] >= 2, $seen['red']], [true, [true, [['locations.delete', $seen['boxes'], (string) $seen['ticked']]]]]);
    $asked = $seen['orders asked'][0] ?? [];
    sort($asked[2]);
    $check('[LA6] ★ the press asks the server once, by a POST with the token and the ticked orders', [\count($seen['orders asked'] ?? []), $asked], [
        1, ['index.php?option=com_alfa&task=orders.deleteCheck&format=json', 'POST', array_map(strval(...), $ids['orders']), '1'],
    ]);
    $check('[LA6] ★ its answer is the popup, a header\'s markup read as text', $seen['orders popup'], [
        'header' => 'Delete <b>1</b> order?', 'marks' => 0, 'body' => ['The orders'], 'buttons' => [['Cancel', false, ''], ['Delete 1 order permanently', true, 'icon-trash']],
    ]);
    $check('[LA6] ★ the red button posts only the orders that can be deleted', $seen['orders red'], [true, [['orders.delete', [(string) $deletable], '1']]]);
    $closed = [['Close', false, '']];
    $check('[LA6] ★ none can be deleted: there is only Close, and nothing is posted', $seen['none'], [['header' => 'Delete <b>1</b> order?', 'marks' => 0, 'body' => ['The orders'], 'buttons' => $closed], true, []]);
    $check('[LA6] ★ refused, or no answer: the popup says why under Nothing was deleted, and nothing is posted', [$seen['refused'], $seen['silent']], [
        [['header' => 'Nothing was deleted', 'marks' => 0, 'body' => ['The token did not match.'], 'buttons' => $closed], true, []],
        [['header' => 'Nothing was deleted', 'marks' => 0, 'body' => ['The server did not say which of the selected records can be deleted. Try again.'], 'buttons' => $closed], true, []],
    ]);
}

// [LA7]
$reader = static fn (array $rights): User => new class ($rights) extends User {
    /** @param list<string> $rights */
    public function __construct(private array $rights)
    {
        parent::__construct();
        $this->id = 5;
        $this->guest = 0;
    }

    public function authorise($action, $assetname = null)
    {
        return \in_array($assetname === 'com_checkin' ? 'checkin ' . $action : $action, $this->rights, true);
    }
};
$locked = (object) ['checked_out' => 7, 'checked_out_time' => '2026-03-04 09:30:00', 'uEditor' => 'Ann <i>B</i> & "C"'];
$reads = static function (string $markup): array {
    $page = new DOMDocument();
    $page->loadHTML('<?xml encoding="utf-8"?><body>' . $markup . '</body>', LIBXML_NOERROR);
    $tip = null;

    foreach ((new DOMXPath($page))->query('//*[@role="tooltip"]') ?: [] as $node) {
        $tip = $node;
    }

    return ['tip' => $tip === null ? '' : implode('|', array_map(static fn (string $line): string => html_entity_decode(strip_tags($line), ENT_QUOTES, 'UTF-8'), preg_split('/<br\s*\/?>/', (string) $page->saveHTML($tip)) ?: [])),
        'names' => $page->getElementsByTagName('i')->length, 'task' => preg_match("/'cb3'\s*,\s*'labels\.checkin'|labels\.checkin/", $markup) === 1, 'icon' => str_contains($markup, 'icon-checkedout')];
};
$day = HTMLHelper::_('date', $locked->checked_out_time, Text::_('DATE_FORMAT_LC')) . '|' . HTMLHelper::_('date', $locked->checked_out_time, 'H:i');
$may = $reads(RowLock::icon(index: 3, row: $locked, list: 'labels', user: $reader(['core.manage', 'alfa.labels.edit', 'alfa.labels.edit.state', 'checkin core.manage'])));
$mayNot = $reads(RowLock::icon(index: 3, row: $locked, list: 'labels', user: $reader(['core.manage', 'alfa.labels.edit', 'alfa.labels.edit.state'])));
$check('[LA7] ★ the lock of a row: Unlock and its task for who may, Locked for who may not, with who has it open and since when; the name is text', [$may, $mayNot], [
    ['tip' => 'Unlock|Ann <i>B</i> & "C"|' . $day, 'names' => 0, 'task' => true, 'icon' => true],
    ['tip' => 'Locked|Ann <i>B</i> & "C"|' . $day, 'names' => 0, 'task' => false, 'icon' => true],
]);

// [LA8]
/**
 * A model that answers as it is told, in place of the record's own: error, what it says (nothing: it goes well);
 * refused, it answers no even so; thrown, it throws its error; changed, how many of the records it changes all the
 * same, none when it refuses; featured, the ones of records 1 to 3 that are featured already.
 */
$model = static fn (array $answers): AlfaAdminModel => new class ($db, $answers) extends LabelModel {
    /** @var array<int, int> The state the records have, when it is the task's. */
    private array $states = [];

    /** @var list<int> The records deleted. */
    private array $gone = [];

    /** @param array{error: string, refused?: bool, changed?: int, thrown?: bool, featured?: list<int>} $answers */
    public function __construct(private readonly DatabaseInterface $tables, private readonly array $answers)
    {
        $this->states = isset($answers['featured']) ? array_fill_keys($answers['featured'], 1) + array_fill_keys(range(1, 3), 0) : [];
    }

    /** @param list<int> $ids */
    public function unlock(array $ids): ListUnlock
    {
        return $this->answers['error'] === '' ? new ListUnlock(released: \count($ids)) : new ListUnlock(refused: $this->answers['error']);
    }

    public function publish(&$pks, $value = 1): bool
    {
        $this->states = array_fill_keys($this->changedOf($pks), (int) $value);

        return !$this->refuses();
    }

    public function delete(&$pks): bool
    {
        $this->gone = $this->changedOf($pks);

        return !$this->refuses();
    }

    public function listValues(array $ids, string $column): array
    {
        return $column === 'id' ? array_diff(array_combine($ids, $ids), $this->gone) : $this->states + array_fill_keys($ids, -9);
    }

    public function getTable($name = '', $prefix = '', $options = []): LabelTable
    {
        return new LabelTable($this->tables);
    }

    public function getError($i = null, $toString = true): string|false
    {
        return $this->answers['error'] === '' ? false : $this->answers['error'];
    }

    public function featured(array $pks, int $value): bool
    {
        $this->states = array_fill_keys($this->changedOf($pks), $value) + $this->states;

        return !$this->refuses();
    }

    private function refuses(): bool
    {
        if ($this->answers['thrown'] ?? false) {
            throw new RuntimeException($this->answers['error']);
        }

        return $this->answers['error'] !== '' || ($this->answers['refused'] ?? false);
    }

    /** @return list<int> */
    private function changedOf(array $ids): array
    {
        return \array_slice($ids, 0, $this->answers['changed'] ?? ($this->answers['error'] !== '' || isset($this->answers['refused']) ? 0 : \count($ids)));
    }
};
/** Joomla's warnings to the operator (its "jerror" log), which the site shows with the page's messages. */
$warnings = new class () extends \Psr\Log\AbstractLogger {
    /** @var list<string> */
    public array $said = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->said[] = (string) $message;
    }
};
/**
 * What a list's task says of so many rows, or of the ones named: the warnings, the messages it queued and the one it
 * redirects with. The model answers as told, or is the one given.
 */
$says = static function (string $class, string $task, array|object $answers, int|array $rows = 2) use ($app, $model, $warnings): string {
    $factory = new class (\is_array($answers) ? $model($answers) : $answers) extends \Joomla\CMS\MVC\Factory\MVCFactory {
        public function __construct(private object $told)
        {
            parent::__construct('Alfa\\Component\\Alfa');
        }

        public function createModel($name, $prefix = '', array $config = [])
        {
            return $this->told;
        }
    };
    $app->getInput()->post->set(Session::getFormToken(), '1');
    $app->getMessageQueue(true);
    $warnings->said = [];
    $controller = new $class(['option' => 'com_alfa', 'base_path' => JPATH_ADMINISTRATOR . '/components/com_alfa'], $factory, $app, new Input(['cid' => \is_array($rows) ? $rows : ($rows === 0 ? [] : range(1, $rows))]));
    $controller->setLogger($warnings);
    $controller->execute($task);
    $redirected = (string) (new ReflectionProperty(\Joomla\CMS\MVC\Controller\BaseController::class, 'message'))->getValue($controller);

    return implode(' ', array_filter([...$warnings->said, ...array_column($app->getMessageQueue(true), 'message'), $redirected]));
};
$fine = ['error' => ''];
$heldOne = 'Not unlocked: another user has a selected record open. Only that user, or one with access to Joomla\'s Global Check-in, can unlock it.';
$heldTwo = 'Not unlocked: 2 selected records that another user has open. Only the user who has a record open, or one with access to Joomla\'s Global Check-in, can unlock it.';
$check('[LA8] ★ Unlock says unlocked, of the list\'s own records', [
    $says(LabelsController::class, 'checkin', $fine), $says(LabelsController::class, 'checkin', $fine, 1), $says(OrdersController::class, 'checkin', $fine), $says(OrdersController::class, 'checkin', $fine, 1),
], ['2 items unlocked.', '1 item unlocked.', '2 orders unlocked.', '1 order unlocked.']);
$check('[LA8] ★ a lock not released says why, in the button\'s words', [
    $says(OrdersController::class, 'checkin', ['error' => 'the row is gone']), (new ListUnlock(released: 2, held: [9], refused: 'the row is gone'))->sentence(textPrefix: 'COM_ALFA_ORDERS'),
], ['Not unlocked: the row is gone', '2 orders unlocked. ' . $heldOne . ' Not unlocked: the row is gone']);
$check('[LA8] ★ the orders speak of orders: moved to the trash, restored from it, deleted; a change refused says why, and no number', [
    $says(OrdersController::class, 'trash', $fine), $says(OrdersController::class, 'trash', $fine, 1), $says(OrdersController::class, 'publish', $fine), $says(OrdersController::class, 'publish', $fine, 1),
    $says(OrdersController::class, 'publish', ['error' => 'kept']), $says(OrdersController::class, 'delete', $fine), $says(OrdersController::class, 'delete', $fine, 1),
], ['2 orders moved to the trash.', '1 order moved to the trash.', '2 orders restored from the trash.', '1 order restored from the trash.', 'kept', '2 orders deleted.', '1 order deleted.']);
$check('[LA8] ★ Feature and Unfeature count the records that changed, not the ones ticked; a refusal says why, or that a plugin gave no reason', [
    $says(ItemsController::class, 'featured', $fine, 3), $says(ItemsController::class, 'featured', $fine + ['featured' => [1, 2]], 3), $says(ItemsController::class, 'unfeatured', $fine + ['featured' => [2]], 3),
    $says(ItemsController::class, 'featured', ['error' => 'kept']), $says(ItemsController::class, 'featured', ['error' => '', 'refused' => true]),
], ['3 items featured.', '1 item featured.', '1 item unfeatured.', 'kept', Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON')]);
$raw = [];

foreach (['COM_ALFA_ORDERS_N_ITEMS_PUBLISHED', 'COM_ALFA_ORDERS_N_ITEMS_TRASHED', 'COM_ALFA_ORDERS_N_ITEMS_CHECKED_IN', 'COM_ALFA_ORDERS_N_ITEMS_DELETED',
    'COM_ALFA_N_ITEMS_CHECKED_IN'] as $key) {
    foreach ([0, 1, 2, 21] as $count) {
        $sentence = Text::plural($key, $count);
        str_contains($sentence, 'COM_ALFA') && $raw[] = $sentence . ' ' . $count;
        str_contains($key, '_ORDERS_') && preg_match('/\border/', $sentence) !== 1 && $raw[] = $key . ' ' . $count;
    }
}

$check('[LA8] ★ no count leaves a language key on the page, and the orders\' messages all name orders', $raw, []);

// [LA10]
$lists = [];

foreach (glob($component . '/src/Controller/*Controller.php') ?: [] as $file) {
    $class = 'Alfa\\Component\\Alfa\\Administrator\\Controller\\' . basename($file, '.php');

    if (is_subclass_of($class, AdminController::class)) {
        $lists[strtolower(basename($file, 'Controller.php'))] = $class;
    }
}

$raw = [];
$silent = [];
$asked = 0;

foreach ($lists as $list => $class) {
    $offered = array_unique(array_merge($drawn['en-GB'][$list]['tasks'] ?? [], $drawn['en-GB'][$list . ' trash']['tasks'] ?? []));

    foreach ($offered as $task) {
        foreach (['nothing ticked' => [$fine, 0], 'one' => [$fine, 1], 'several' => [$fine, 2], 'refused' => [['error' => 'why'], 2], 'refused, one changed' => [['error' => 'why', 'changed' => 1], 2],
            'refused without a word' => [['error' => '', 'refused' => true], 2]] as $how => [$answers, $rows]) {
            $sentence = $says($class, $task, $answers, $rows);
            $asked++;
            str_contains($sentence, 'COM_ALFA') && $raw[] = "{$list}.{$task}, {$how}: {$sentence}";
            $sentence === '' && $silent[] = "{$list}.{$task}, {$how}";
        }
    }
}

$check('[LA10] ★ every list of the component\'s is drawn, and its tasks say what they did in words, whatever they answer (' . $asked . ')', [
    array_values(array_filter(array_keys($lists), static fn (string $list): bool => !isset($drawn['en-GB'][$list]))), $raw, $silent, $asked > 400,
], [[], [], [], true]);

// [LA11]
$labels = [];

foreach (range(1, 5) as $n) {
    $label = (object) ['state' => 1, 'modified' => '2026-03-04 09:00:00', 'ordering' => 900 + $n];
    $db->insertObject('#__alfa_labels', $label, 'id');
    $labels[] = (int) $label->id;
}

$records = implode(',', $labels);
/** Who has each of the five labels open, 0 for nobody: set, and read back. */
$holders = static function (array $set = []) use ($db, $labels, $records): array {
    foreach ($set as $at => $holder) {
        $db->setQuery('UPDATE `#__alfa_labels` SET checked_out = ' . ($holder ?: 'NULL') . ', checked_out_time = ' . ($holder === 0 ? 'NULL' : "'2026-03-04 09:30:00'") . ' WHERE id = ' . $labels[$at])->execute();
    }

    return array_map('intval', $db->setQuery("SELECT COALESCE(checked_out, 0) FROM `#__alfa_labels` WHERE id IN ({$records}) ORDER BY id")->loadColumn());
};
/** The list's Unlock of these labels by a user with these rights (the reader, number 5). */
$unlocks = static function (array $rights, array $ids) use ($app, $reader, $says): string {
    $own = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Label', 'Administrator', ['ignore_request' => true]);

    if (!$own instanceof LabelModel) {
        throw new RuntimeException('The labels\' model is not there.');
    }

    // The controller gives its model the person signed in.
    $was = $app->getIdentity();
    $app->loadIdentity($reader($rights));
    $said = $says(LabelsController::class, 'checkin', $own, $ids);
    $app->loadIdentity($was);

    return $said;
};
$edits = ['core.manage', 'alfa.labels.edit'];
$holders([5, 0, 7, 0, 5]);
$check('[LA11] ★ five ticked: the two of this user\'s own are released, also the one after a record another user has open, which stays locked; both are said', [$unlocks($edits, $labels), $holders()], ['2 items unlocked. ' . $heldOne, [0, 0, 7, 0, 0]]);
$check('[LA11] ★ only records another user has open: none is released, and how many', [$unlocks($edits, $labels), $holders([7]), $unlocks($edits, $labels), $holders()], [$heldOne, [7, 0, 7, 0, 0], $heldTwo, [7, 0, 7, 0, 0]]);
$check('[LA11] ★ ticked records nobody has open: none was unlocked, and no reason is made up', $unlocks($edits, [$labels[1], $labels[3]]), 'No items unlocked.');
$check('[LA11] ★ a user with Global Check-in releases another user\'s, and the number is the locked ones\'', [$unlocks([...$edits, 'checkin core.manage'], $labels), $holders()], ['2 items unlocked.', [0, 0, 0, 0, 0]]);
$holders([5]);
$check('[LA11] ★ without the permission, or with an id that is no record: nothing is released, and why', [
    $unlocks(['core.manage'], $labels), $unlocks($edits, [$labels[0], $labels[4] + 1000]), $holders(),
], ['Not unlocked: ' . Text::_('JERROR_ALERTNOAUTHOR'), 'Not unlocked: there is no record ' . ($labels[4] + 1000) . ' to name here.', [5, 0, 0, 0, 0]]);

// [LA12]
$said = ['publish' => 1, 'unpublish' => 0, 'archive' => 2, 'trash' => -2];
$noReason = Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON');
/** The record model of a list, as its controller makes it. */
$modelOf = static function (string $class) use ($app): AlfaAdminModel {
    $own = $app->bootComponent('com_alfa')->getMVCFactory()->createModel((new ReflectionMethod($class, 'getModel'))->getParameters()[0]->getDefaultValue(), 'Administrator', ['ignore_request' => true]);

    return $own instanceof AlfaAdminModel ? $own : throw new RuntimeException('No record model of ' . $class);
};
/** Give records of a list a state. */
$stand = static function (AlfaAdminModel $own, array $records, int $state) use ($db): void {
    $table = $own->getTable();
    $db->setQuery('UPDATE ' . $db->quoteName($table->getTableName()) . ' SET ' . $db->quoteName($table->getColumnAlias('published')) . ' = ' . $state . ' WHERE id IN (' . implode(',', $records) . ')')->execute();
};
/** The states records of a list have, by id, in the order the records are named; a record that is gone has none. */
$states = static function (AlfaAdminModel $own, array $records): array {
    $held = $own->listValues(ids: $records, column: $own->getTable()->getColumnAlias('published'));

    return array_intersect_key(array_replace(array_fill_keys($records, 0), $held), $held);
};
$saysNo = static function (Event $event): void {
    $event->setArgument('result', [...$event->getArgument('result', []), false]);
};
$app->loadIdentity(new User($api->userId));
// Two records of each list, the run's own; the document types are the component's.
$two = $ids + ['documenttypes' => array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_document_types` ORDER BY id LIMIT 2')->loadColumn())];
$wrong = [];
$asked = 0;

foreach ($lists as $list => $class) {
    $own = $modelOf($class);

    foreach ($own::listStates() as $state) {
        $stand($own, $two[$list], $state === 1 ? 0 : 1);
        $was = $states($own, $two[$list]);
        $app->getDispatcher()->addListener('onContentBeforeChangeState', $saysNo);
        $sentence = $says($class, (string) array_search($state, $said, true), $modelOf($class), $two[$list]);
        $app->getDispatcher()->removeListener('onContentBeforeChangeState', $saysNo);
        $asked++;
        [$sentence, $states($own, $two[$list])] === [$noReason, $was] || $wrong["{$list} {$state}"] = $sentence;
    }
}

preg_match('/^Product #(\d+) cannot be archived while it still holds stock/', $wrong['items 2'] ?? '', $holding);
$check('[LA12] ★ a plugin that says no to a change of state: every list says that it was not done, no list says a number, and the records are as they were (' . $asked . '); products that hold stock stay out of the archive by their own rule', [
    array_keys($wrong), \in_array((int) ($holding[1] ?? 0), $two['items'], true), $asked > 60,
], [['items 2'], true, true]);
$wrong = [];
$ruled = [];

foreach (array_filter($lists, static fn (string $list): bool => isset($drawn['en-GB'][$list]) && \in_array('delete', [...$drawn['en-GB'][$list]['tasks'], ...($drawn['en-GB'][$list . ' trash']['tasks'] ?? [])], true), ARRAY_FILTER_USE_KEY) as $list => $class) {
    $own = $modelOf($class);
    $was = $states($own, $two[$list]);
    $app->getDispatcher()->addListener('onContentBeforeDelete', $saysNo);
    $sentence = $says($class, 'delete', $modelOf($class), $two[$list]);
    $app->getDispatcher()->removeListener('onContentBeforeDelete', $saysNo);
    $once = $sentence !== '' && substr_count($sentence, mb_substr($sentence, 0, 30)) === 1 && preg_match('/\b(items?|orders?|locations?|webhooks?) deleted\./', $sentence) !== 1;
    $sentence === $noReason || $ruled[] = $list;
    [$once, $states($own, $two[$list])] === [true, $was] || $wrong[$list] = $sentence;
}

$check('[LA12] ★ a plugin that says no to a delete: every list says once why nothing was deleted, and the records are there; the lists whose own rule keeps these records say that rule', [$wrong, $ruled], [[], [
    'categories', 'documentseries', 'documenttypes', 'itemfields', 'items', 'locations', 'orders', 'payments', 'shipments',
]]);

// [LA13]
/** What a list says of a task on these records, and the states they have after it. */
$does = static function (string $list, string $task, array $records) use ($lists, $modelOf, $says, $states): array {
    $own = $modelOf($lists[$list]);

    return [$says($lists[$list], $task, $own, $records), array_values($states($own, $records))];
};
$one = static fn (string $query): int => (int) $db->setQuery($query)->loadResult();
$default = $one('SELECT id FROM `#__alfa_inventory_locations` WHERE is_default = 1');
$free = (int) ($api->request('POST', 'v1/alfa/locations', ['title' => 'Free', 'state' => 1, 'capabilities' => ['storage'], 'kind' => 'warehouse'])['json']['data']['id'] ?? 0);
$stand($modelOf($lists['locations']), $two['locations'], 1);
$kept = Text::_('COM_ALFA_LOCATION_ERROR_DISABLE_DEFAULT');
$check('[LA13] ★ the default location disabled, alone and with others: the reason alone, and every one is as it was; the others by themselves are disabled and enabled, and counted', [
    $does('locations', 'unpublish', [$default]), $does('locations', 'unpublish', [$default, ...$two['locations']]), $does('locations', 'unpublish', $two['locations']), $does('locations', 'publish', [$default, ...$two['locations']]),
], [[$kept, [1]], [$kept, [1, 1, 1]], ['2 locations disabled.', [0, 0]], ['2 locations enabled.', [1, 1, 1]]]);
$check('[LA13] ★ a location and the default one deleted: the one that is gone is counted, and why the other is there', $does('locations', 'delete', [$free, $default]), [Text::_('COM_ALFA_LOCATION_ERROR_DELETE_DEFAULT') . ' 1 item deleted.', [1]]);

$euro = $one('SELECT id FROM `#__alfa_currencies` WHERE number = 978');
$stand($modelOf($lists['currencies']), [$euro, $two['currencies'][0]], 1);
$kept = Text::sprintf('COM_ALFA_CURRENCY_ERR_DEFAULT_PROTECTED', $db->setQuery('SELECT CONCAT(name, " (", code, ")") FROM `#__alfa_currencies` WHERE id = ' . $euro)->loadResult());
$check('[LA13] ★ the default currency: alone it is refused with the reason; beside another, the other is unpublished and counted', [
    html_entity_decode($does('currencies', 'unpublish', [$euro])[0], ENT_QUOTES), html_entity_decode($does('currencies', 'delete', [$euro])[0], ENT_QUOTES), html_entity_decode($does('currencies', 'unpublish', [$euro, $two['currencies'][0]])[0], ENT_QUOTES),
    array_values($states($modelOf($lists['currencies']), [$euro, $two['currencies'][0]])),
], [$kept, $kept, $kept . ' 1 item unpublished.', [1, 0]]);

$system = $one('SELECT MIN(id) FROM `#__alfa_form_fields` WHERE is_system = 1');
$stand($modelOf($lists['formfields']), [$system, $two['formfields'][0]], 1);
$check('[LA13] ★ a system field: alone it is refused with the reason; beside another, the other is trashed and counted, and only then is it said that the selection was applied to others', [
    html_entity_decode($does('formfields', 'trash', [$system])[0], ENT_QUOTES), html_entity_decode($does('formfields', 'delete', [$system])[0], ENT_QUOTES), html_entity_decode($does('formfields', 'trash', [$system, $two['formfields'][0]])[0], ENT_QUOTES),
    array_values($states($modelOf($lists['formfields']), [$system, $two['formfields'][0]])),
], [Text::_('COM_ALFA_FORMFIELD_SYSTEM_KEPT'), Text::_('COM_ALFA_FORMFIELD_SYSTEM_KEPT'), Text::_('COM_ALFA_FORMFIELD_SYSTEM_LOCKED') . ' 1 item moved to the trash.', [1, -2]]);

$plugins = (object) ['kind' => OutboundConsumers::KIND_PLUGIN, 'name' => 'a plugin\'s', 'url' => '', 'created' => '2026-03-04 09:00:00', 'modified' => '2026-03-04 09:00:00'];
$db->insertObject('#__alfa_outbound_consumers', $plugins, 'id');
$kept = Text::_('COM_ALFA_WEBHOOK_ERROR_NOT_WEBHOOK');
$stand($modelOf($lists['webhooks']), [$two['webhooks'][0]], 1);
$check('[LA13] ★ a consumer that is no webhook: paused, enabled or deleted here, the reason is said and nothing changes', [
    $does('webhooks', 'unpublish', [$two['webhooks'][0], (int) $plugins->id])[0], $does('webhooks', 'publish', [$two['webhooks'][0], (int) $plugins->id])[0], $does('webhooks', 'delete', [$two['webhooks'][0], (int) $plugins->id])[0], $does('webhooks', 'unpublish', [$two['webhooks'][0]]),
], [$kept, $kept, $kept, ['1 webhook paused.', [0]]]);

$stand($modelOf($lists['items']), [$two['items'][0]], 2);
$stand($modelOf($lists['items']), [$two['items'][1]], 1);
$check('[LA13] ★ an archived product: the reason once, and the product ticked with it stays as it was', $does('items', 'unpublish', $two['items']), [Text::sprintf('COM_ALFA_ITEM_ARCHIVED_RESTORE_FIRST', $two['items'][0]), [2, 1]]);

$stand($modelOf($lists['labels']), $two['labels'], 1);
$app->getDispatcher()->addListener('onContentChangeState', $saysNo);
$after = $does('labels', 'unpublish', $two['labels']);
$app->getDispatcher()->removeListener('onContentChangeState', $saysNo);
$check('[LA13] ★ a plugin that says no after the change was made: what changed is counted', $after, ['2 items unpublished.', [0, 0]]);

$app->loadIdentity($reader(['core.manage', 'alfa.labels.view']));
$check('[LA13] ★ without the permission: it says so, and no number', $does('labels', 'publish', $two['labels']), [Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), [0, 0]]);
$app->loadIdentity(new User($api->userId));

$failure = "Access denied for user 'shop_7'@'10.0.0.5' (using password: YES)";
$check('[LA13] ★ a failed write, as the model\'s error or thrown: said with nothing of the database\'s own in it, beside what changed before it', [
    $says(LabelsController::class, 'unpublish', ['error' => $failure]), $says(LabelsController::class, 'delete', ['error' => $failure, 'thrown' => true, 'changed' => 1]),
], ["Access denied for user '<user>'@'<host>' (using password: YES)", "1 item deleted. Access denied for user '<user>'@'<host>' (using password: YES)"]);

// [LA9]
$counted = BackgroundTables::judge(before: $before, after: BackgroundTables::census(db: $oracle, prefix: $shop), prefix: $shop);
$check('[LA9] every table of the shop holds the rows it held, and no statement of the run named one' . $counted['which'], [$counted['moved'], $counted['left'], IsolatedRun::refused()], [[], [], []]);

echo \in_array('el-GR', $languages, true) ? '' : "  not measured: the buttons in Greek, Joomla's Greek pack is not installed here\n";
echo "\nlist actions: {$pass} passed, {$fail} failed\n";

exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

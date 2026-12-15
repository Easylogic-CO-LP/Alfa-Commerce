<?php

/**
 * NO ADMINISTRATOR SCREEN IS WIDER THAN ITS WINDOW.
 *
 * The products list pushed the whole page sideways, its toolbar and filters cut off at the right. Four rules of
 * admin.css that keep a list inside its window were written ":where(.alfa-app) .com_alfa ...", but com_alfa is a class
 * of the body and the template's main column stands outside the wrapper .alfa-app, so none of them matched anything; 25
 * lists had no scrolling box at all. So every screen is opened in a browser, as staff open it: the whole page with the
 * template's header, menu and toolbar, at the width of a large desktop, a laptop, a small laptop, a tablet and a phone,
 * in English and in Greek, with a name of many words and a name of one very long word in every list.
 *
 *   [SW1] every view of the administrator is among the screens opened
 *   [SW2] every screen opens, in each language, and every list shows its two records
 *   [SW3] ★ no screen is wider than its window, at any of the widths, in any of its tabs, its folds open
 *   [SW4] ★ a name of one very long word breaks in its cell and never widens its table, and the cell that names a
 *         record keeps room for a few words on a line at every width
 *   [SW5] ★ every table of the administrator's lists and forms stands in the box that scrolls it: in the code, and in
 *         the screens as drawn
 *   [SW6] ★ no rule scoped to the component's wrapper names what stands outside it: a rule that matches nothing in any
 *         screen, and would without the scope, is named
 *   [SW7] ★ nothing a script adds to the page's body is styled by a rule scoped to the wrapper, which the body is
 *         outside of
 *   [SW8] ★ the box cuts nothing off: on lists of one to four rows Joomla's Columns menu opens whole, and every tip
 *         of a row's icons is inside the box
 *   [SW9] ★ every entry of every list's Columns menu has a name: Joomla's script leaves the select-all box out of the
 *         menu when its heading is a td, as in Joomla's own lists, and lists it with no name when it is a th
 *   [SW10] ★ an e-mail address in a list's cell breaks after its @, its domain whole on a line
 *   [SW11] ★ every table with a Columns menu names itself (data-name), the same in every language, and no two share a
 *         name: Joomla's script keeps a person's hidden columns under it, else under the page's title with every letter
 *         but a to z made a dash, which is one name for many titles in Greek
 *
 * The pages are made on a run of the suite's own tables (harness IsolatedRun), filled by harness ScreenRows, by
 * Joomla's administrator application in processes of their own (harness AdminPages). SW1, SW5's code and SW7 read the
 * code; the rest needs the installed copy and headless Chrome. Greek is read where Joomla's Greek pack is installed.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/screen-widths-suite.php
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/screen-widths-suite.php only=items,options
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\define('_JEXEC', 1);

require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
require_once \dirname(__DIR__) . '/harness/SourceFile.php';

/** The widths of the window: a large desktop, a laptop, a small laptop, a tablet, a phone. */
const WIDTHS = [1920, 1410, 1180, 820, 390];

/** The lists whose Columns menu and tips are opened: the ones with both, and few columns or many. */
const CUT = ['labels', 'currencies', 'categories', 'discounts'];

// The repository's root, or the installed component's administrator folder, which holds the tests.
$root = \dirname(__DIR__, 2);
$installed = !is_dir($root . '/administrator/src');
$component = $installed ? $root : $root . '/administrator';
$docroot = \dirname($root, 3);
$media = $installed ? $docroot . '/media/com_alfa' : $root . '/media';

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};
/** The files under a folder whose name ends as said, by their path below it. */
$files = static function (string $folder, string $ending): array {
    $found = [];

    foreach (is_dir($folder) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) : [] as $file) {
        $path = substr((string) $file, \strlen($folder) + 1);

        if (str_ends_with($path, $ending) && !str_contains('/' . $path, '/tests/')) {
            $found[$path] = SourceFile::read((string) $file);
        }
    }

    ksort($found);

    return $found;
};

/**
 * The screens, by name, each with what follows administrator/index.php? in its address. $ids is what ScreenRows::fill()
 * answers; the records opened are the ones named with one very long word. A list names itself with its view alone.
 */
$screens = static function (array $ids): array {
    $id = static fn (string $list): int => (int) ($ids[$list][1] ?? 0);
    $alfa = 'option=com_alfa&view=';
    $screens = [];

    foreach (['dashboard', 'items', 'categories', 'manufacturers', 'labels', 'itemfields', 'pagesections', 'orders', 'carts', 'documents', 'users', 'usergroups', 'cartrules', 'discounts',
        'taxes', 'currencies', 'payments', 'shipments', 'places', 'formfields', 'formfieldgroups', 'orderstatuses', 'documentseries', 'documenttypes', 'locations', 'inventorymovements', 'reservations',
        'stockalerts', 'notifications', 'webhooks', 'webhookdeliveries', 'outbound', 'tasks', 'tools', 'toolsmedia', 'extensions', 'apiroutes', 'cleardata', 'resetdefaults', 'inventoryaudit', 'priceaudit'] as $view) {
        $screens[$view] = $alfa . $view;
    }

    foreach (['item' => 'items', 'category' => 'categories', 'manufacturer' => 'manufacturers', 'label' => 'labels', 'itemfield' => 'itemfields', 'pagesection' => 'pagesections', 'order' => 'orders',
        'user' => 'users', 'cartrule' => 'cartrules', 'discount' => 'discounts', 'tax' => 'taxes', 'currency' => 'currencies', 'payment' => 'payments', 'shipment' => 'shipments', 'place' => 'places',
        'formfield' => 'formfields', 'formfieldgroup' => 'formfieldgroups', 'orderstatus' => 'orderstatuses', 'series' => 'documentseries', 'location' => 'locations', 'webhook' => 'webhooks'] as $view => $list) {
        $screens[$view . ' form'] = $alfa . $view . '&layout=edit&id=' . $id($list);
    }

    $order = $id('orders');
    $item = $id('items');
    $window = static fn (string $address): string => $alfa . $address . '&tmpl=component';

    return $screens + [
        'documenttype form' => $alfa . 'documenttype&layout=edit&id=1',
        'usergroup form' => $alfa . 'usergroup&layout=edit&id=1',
        'cart form' => $alfa . 'cart&id=' . $id('carts'),
        'options' => 'option=com_config&view=component&component=com_alfa',
        'window: products' => $window('items&layout=modal'),
        'window: categories' => $window('categories&layout=modal'),
        'window: manufacturers' => $window('manufacturers&layout=modal'),
        'window: products a rule reaches' => $window('items&layout=reach&reach=categories&ids=' . $id('categories')),
        'window: prices' => $window('item&layout=prices&id=' . $item),
        'window: stock' => $window('item&layout=stock&id=' . $item),
        'window: order line' => $window('order&layout=edit_order_item&id=' . $id('lines') . '&id_order=' . $order),
        'window: new order line' => $window('order&layout=edit_order_item&id=0&id_order=' . $order),
        'window: order payment' => $window('order&layout=edit_payment&id=' . $id('order_payments') . '&id_order=' . $order),
        'window: new order payment' => $window('order&layout=edit_payment&id=0&id_order=' . $order),
        'window: order shipment' => $window('order&layout=edit_shipment&id=' . $id('order_shipments') . '&id_order=' . $order),
        'window: new order shipment' => $window('order&layout=edit_shipment&id=0&id_order=' . $order),
        'window: issue a document' => $window('order&layout=edit_document&id_order=' . $order),
        'window: void a document' => $window('documents&layout=void&id=' . $id('documents')),
        'window: customer address' => $window('user&layout=edit_userinfo&user_id=' . $id('users') . '&info_id=' . $id('addresses')),
        'window: cart line' => $window('cart&layout=builder_line&cart_id=' . $id('carts') . '&line_id=' . $id('cart_items')),
        'window: webhook deliveries' => $window('webhookdeliveries&modal=1&webhook_id=' . $id('webhooks')),
        'window: movements of a product' => $window('inventorymovements&modal=1&filter[search]=id:' . $item),
        'window: orders of a product' => $window('orders&modal=1&filter[item_id]=' . $item),
        'window: alerts of a product' => $window('stockalerts&modal=1&filter[item_id]=' . $item),
    ];
};

/**
 * In the page: how many points it is wider than its window, and the tab it is so in. Every tab is shown in turn, the
 * folds of the component's screen open, as staff may have them.
 */
const OVER = <<<'JS'
    (() => {
        const page = document.documentElement;
        const over = () => page.scrollWidth - page.clientWidth;
        const show = (panel) => {
            const tabs = panel.closest('joomla-tab');
            const outer = tabs && tabs.parentElement.closest('joomla-tab-element');
            outer && show(outer);
            tabs && !panel.hasAttribute('active') && typeof tabs.activateTab === 'function' && tabs.activateTab(panel, false);
        };
        document.querySelectorAll('.alfa-app details').forEach((fold) => { fold.open = true; });
        document.querySelectorAll('.alfa-app .collapse').forEach((fold) => fold.classList.add('show'));
        let most = [over(), ''];
        for (const panel of document.querySelectorAll('joomla-tab-element')) {
            show(panel);
            most = over() > most[0] ? [over(), panel.id] : most;
        }
        return most;
    })()
    JS;

/** In the page, with the tab that is too wide shown: the outermost element past the window's edge. */
const PAST = <<<'JS'
    ((tab) => {
        const panel = tab === '' ? null : document.getElementById(tab);
        panel && panel.closest('joomla-tab').activateTab(panel, false);
        const named = (one) => one.tagName.toLowerCase() + (one.id ? '#' + one.id : '') + [...one.classList].slice(0, 4).map((name) => '.' + name).join('');
        const past = [...document.querySelectorAll('body *')].filter((one) => one.getBoundingClientRect().right + scrollX > document.documentElement.clientWidth + 0.5 && one.getBoundingClientRect().width > 0)
            .sort((a, b) => b.getBoundingClientRect().right - a.getBoundingClientRect().right);
        return past.length === 0 ? '' : named(past[0]) + ' in ' + named(past[0].parentElement);
    })
    JS;

/**
 * In the page: the widest cell of the tables that are wider than their box, 0 when none is, the narrowest cell that
 * names a record, and the headings whose words lie over the next column. A table narrower than its box shares the room
 * left over, so a cell of it may be as wide as it likes.
 */
const CELLS = <<<'JS'
    (() => {
        const wide = (cell) => Math.floor(cell.getBoundingClientRect().width);
        const boxes = [...document.querySelectorAll('.alfa-app .table-responsive')].filter((box) => box.scrollWidth > box.clientWidth);
        const cells = boxes.flatMap((box) => [...box.querySelectorAll(':scope > .table > :is(thead, tbody) > tr > :is(td, th):not([colspan])')]).map(wide);
        const names = [...document.querySelectorAll('.alfa-app .has-context')].map(wide).filter((width) => width > 0);
        const over = [...document.querySelectorAll('.alfa-app .table-responsive > .table > thead > tr > th')].filter((cell) => cell.clientWidth > 0 && cell.scrollWidth > cell.clientWidth + 1);
        return [Math.max(0, ...cells), Math.min(9999, ...names), over.map((cell) => cell.textContent.trim().slice(0, 40)).join(', ')];
    })()
    JS;

/**
 * In the page: what the box of the list cuts off, on one row, then on two, three and four: the Columns menu opened, and
 * each tip shown as Joomla shows it when its icon is pointed at.
 */
const CUTS = <<<'JS'
    (async () => {
        const rest = (time) => new Promise((done) => setTimeout(done, time));
        const box = document.querySelector('.alfa-app .table-responsive');
        if (box === null) {
            return ['the table stands in no box'];
        }
        const body = box.querySelector('tbody');
        const rows = [...body.children];
        const cut = [];
        for (const count of [1, 2, 3, 4]) {
            body.replaceChildren(...rows.slice(0, count));
            for (const tip of body.querySelectorAll('[role="tooltip"]')) {
                tip.style.cssText = 'display: block; position: absolute';
                const [at, inside] = [tip.getBoundingClientRect(), box.getBoundingClientRect()];
                at.top < inside.top || at.bottom > inside.bottom ? cut.push(count + ' rows: the tip ' + tip.textContent.trim().slice(0, 30)) : null;
                tip.style.cssText = '';
            }
        }
        body.replaceChildren(...rows.slice(0, 1));
        const button = box.querySelector(':scope > .dropdown > button');
        button.scrollIntoView({ block: 'start' });
        scrollBy(0, -200);
        button.click();
        await rest(400);
        const menu = box.querySelector('.dropdown-menu.show');
        const last = menu && [...menu.querySelectorAll('li, label')].pop().getBoundingClientRect();
        menu && menu.contains(document.elementFromPoint(last.left + last.width / 2, last.top + last.height / 2)) || cut.push('the Columns menu');
        document.documentElement.scrollWidth > document.documentElement.clientWidth && cut.push('the page is wider with the Columns menu open');
        button.click();
        body.replaceChildren(...rows);
        return cut;
    })()
    JS;

/** In the page: the names of the entries of the Columns menus above its lists, none where a list has no menu. */
const COLUMNS = <<<'JS'
    [...document.querySelectorAll('.alfa-app .table-responsive > .dropdown [id="columnList"] label')].map((entry) => entry.textContent.trim())
    JS;

/** In the page: the name each table with a Columns menu gives itself, '' where it gives none. */
const NAMED = <<<'JS'
    [...document.querySelectorAll('[id="columnList"]')].map((menu) => menu.closest('.dropdown').nextElementSibling?.dataset.name ?? '')
    JS;

/**
 * In the page: the e-mail addresses in the cells of the lists, how many there are, and what is wrong with each: printed
 * in one piece, so it breaks at any letter, or its domain on two lines (a domain with a hyphen may break after it).
 */
const ADDRESSES = <<<'JS'
    (() => {
        const wrong = [];
        let count = 0;
        for (const cell of document.querySelectorAll('.alfa-app .table-responsive > .table > tbody > tr > :is(td, th)')) {
            const texts = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
            while (texts.nextNode()) {
                const text = texts.currentNode;
                if (/^[^\s@]+@[^\s@]+$/.test(text.data.trim())) {
                    count++;
                    wrong.push('printed in one piece: ' + text.data.trim().slice(-30));
                } else if (text.previousSibling?.nodeName === 'WBR') {
                    count++;
                    const range = document.createRange();
                    range.selectNodeContents(text);
                    new Set([...range.getClientRects()].map((line) => Math.round(line.top))).size > 1 && !text.data.includes('-') && wrong.push('the domain on two lines: ' + text.data.trim());
                }
            }
        }
        return [count, wrong];
    })()
    JS;

/**
 * In the page: the selectors scoped to the wrapper, each with whether it matches and whether what follows the scope
 * matches on its own, in the wrapper (what it names above its element is then outside) or out of it. A state (hovered,
 * open, shown) and a drawn part are read as the element at rest. The content of a dialog the page holds in a template
 * is put outside the wrapper, as Joomla's dialog does.
 */
const SCOPED = <<<'JS'
    (() => {
        const aside = document.createElement('div');
        document.querySelectorAll('template[id^="joomla-dialog"]').forEach((held) => aside.append(held.content.cloneNode(true)));
        document.body.append(aside);
        const scope = ':where(.alfa-app)';
        const apart = (list) => {
            const parts = [''];
            let depth = 0;
            for (const letter of list) {
                depth += '(['.includes(letter) ? 1 : (')]'.includes(letter) ? -1 : 0);
                letter === ',' && depth === 0 ? parts.push('') : parts[parts.length - 1] += letter;
            }
            return parts.map((part) => part.trim());
        };
        const rest = (selector) => selector.replace(/::[a-z-]+(\([^()]*\))?/g, '')
            .replace(/:(hover|focus|focus-visible|focus-within|active|checked|disabled|enabled|open|popover-open|target|indeterminate|invalid|valid|placeholder-shown|autofill)(?![a-z-])/g, '')
            .replace(/\.show(?![\w-])/g, '').replace(/:(is|where|not)\(\)/g, '');
        const read = {};
        const walk = (rules, sheet) => [...rules].forEach((rule) => {
            rule.cssRules && walk(rule.cssRules, sheet);
            (rule.selectorText ? apart(rule.selectorText) : []).filter((one) => one.startsWith(scope)).forEach((selector) => {
                const within = rest(selector.slice(scope.length).replace(/^\s*>?\s*/, ''));
                if (within === '' || read[sheet + ' ' + selector]) { return; }
                try {
                    read[sheet + ' ' + selector] = [document.querySelector(rest(selector)) !== null, document.querySelector(within) !== null];
                } catch (e) { read[sheet + ' ' + selector] = [false, false]; }
            });
        });
        for (const sheet of document.styleSheets) {
            const name = /\/media\/(com_alfa|plg_alfa[^/]*|mod_alfa[^/]*)\/(.*?)(\?|$)/.exec(sheet.href || '');
            name && walk(sheet.cssRules, name[1] + '/' + name[2]);
        }
        aside.remove();
        return read;
    })()
    JS;

echo "No administrator screen is wider than its window\n", str_repeat('=', 70), "\n";

// [SW1] Every view of the administrator is opened by a screen.
$opened = [];

foreach ($screens([]) as $address) {
    parse_str($address, $named);
    $opened[strtolower((string) ($named['view'] ?? ''))] = true;
}

$views = [];

foreach (glob($component . '/src/View/*/HtmlView.php') ?: [] as $file) {
    $views[] = strtolower(basename(\dirname($file)));
}

// The windows' own end page (action) says one sentence and closes itself; it is no screen.
$check('[SW1] every view of the administrator is among the screens opened', [\count($views) > 60, array_values(array_diff($views, array_keys($opened), ['action', 'panel']))], [true, []]);

// [SW5] In the code: the box is the table's own parent.
$boxless = [];
$tables = 0;

foreach ($files($component, '.php') as $path => $source) {
    $markup = (string) preg_replace('~<\?(?:php|=).*?\?>|<!--.*?-->~s', '', $source);
    preg_match_all('~<table\b[^>]*\bclass="(?:[\w-]+ )*table[ "]~', $markup, $found, PREG_OFFSET_CAPTURE);

    foreach ($found[0] as [, $at]) {
        $tables++;
        $before = substr($markup, 0, $at);

        // Between the box and its table: nothing but the end of one echoed string and the start of the next.
        if (preg_match('~<div class="(?:[\w-]+ )*table-responsive[ "][^<>]*>[\s\';.]*(?:echo\s*\')?$~', $before) !== 1) {
            $boxless[] = $path . ': ' . trim(substr($markup, $at, 70));
        }
    }
}

$check('[SW5] ★ in the code, every table of the lists and the forms stands in the box that scrolls it', [$tables > 60, $boxless], [true, []]);

// [SW7] What a script adds to the body: its classes and its id, as the script gives them.
$styles = $files($media . '/css', '.css');
$scoped = [];
$added = 0;

foreach ($files($media . '/js', '.js') as $path => $script) {
    if (str_ends_with($path, '.min.js')) {
        continue;
    }

    preg_match_all('~document\.body\.append(?:Child)?\((\w+)\)~', $script, $found);

    foreach (array_unique($found[1]) as $name) {
        preg_match_all('~\b' . $name . '\.(className|id)\s*=\s*[\'"]([^\'"]+)[\'"]~', $script, $given, PREG_SET_ORDER);

        foreach ($given as [, $kind, $words]) {
            foreach (explode(' ', $words) as $word) {
                $added++;
                $selector = ':where(.alfa-app) ' . ($kind === 'id' ? '#' : '.') . $word;

                foreach ($styles as $style => $css) {
                    if (!str_ends_with($style, '.min.css') && preg_match('~' . preg_quote($selector, '~') . '(?![\w-])~', $css) === 1) {
                        $scoped[] = 'css/' . $style . ' ' . $selector . ', added to the body by js/' . $path;
                    }
                }
            }
        }
    }
}

$check('[SW7] ★ nothing a script adds to the page\'s body is styled by a rule scoped to the wrapper', [$added > 3, $scoped], [true, []]);

$unmeasured = HeadlessChrome::binary() === '' ? ['[SW2] to [SW6], [SW8] to [SW11]'] : [];

if (!$installed) {
    echo "\n  {$pass} passed, {$fail} failed\n", "skipped: environment, the screens are made by an installed copy: not measured [SW2] to [SW6] and [SW8] to [SW11]\n";
    exit($fail > 0 ? 1 : 2);
}

if ($unmeasured !== []) {
    echo "\n  {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode($fail, $unmeasured));
}

\define('JPATH_BASE', $docroot . '/administrator');
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/Languages.php';
require_once \dirname(__DIR__) . '/harness/ApiCall.php';
require_once \dirname(__DIR__) . '/harness/AdminPages.php';
require_once \dirname(__DIR__) . '/harness/ScreenRows.php';

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run: the shop's configuration with its rows, people's and orders' tables empty, the administrator's menu and
// modules as the site has them, the header's tours and messages with them, and Joomla's other tables empty.
$run = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zwidths', settings: []);
$run->heldOrders();
$run->shopTables(['menu', 'menu_types', 'modules', 'modules_menu', 'guidedtours', 'guidedtour_steps', 'postinstall_messages']);
$run->siteTables();
$db = $run->db;
$db->setQuery("UPDATE `#__extensions` SET enabled = 1 WHERE (folder = 'api-authentication' AND element = 'token') OR (folder IN ('user', 'webservices') AND element IN ('token', 'alfa'))")->execute();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();

$api = ApiCall::open($db, (string) $app->get('secret'));
$ids = ScreenRows::fill(db: $db, post: static function (string $resource, array $body) use ($api): int {
    $answer = $api->request('POST', 'v1/alfa/' . $resource, $body);

    if ($answer['status'] !== 201) {
        throw new RuntimeException('The run\'s own record was refused: ' . $resource . ' ' . $answer['status'] . ' ' . substr($answer['body'], 0, 400));
    }

    return (int) ($answer['json']['data']['id'] ?? 0);
});

$only = array_filter(explode(',', (string) preg_replace('/^only=/', '', (string) ($argv[1] ?? ''))));
$queries = array_filter($screens($ids), static fn (string $name): bool => $only === [] || \in_array($name, $only, true), ARRAY_FILTER_USE_KEY);
$languages = array_values(array_filter(['en-GB', 'el-GR'], static fn (string $tag): bool => $tag === 'en-GB' || Languages::packInstalled($tag)));

// So many rows a page that the run's own records stand among the shop's configuration (its countries, its statuses).
$pages = AdminPages::serve(userId: $api->userId, rows: 200);
$broken = [];
$wide = [];
$rows = [];
$cells = [];
$cutOff = [];
$drawn = [];
$menus = [];
$nameless = [];
$named = [];
$addressed = [];
$split = [];
$rules = [];
$read = 0;
$began = microtime(true);

foreach ($languages as $language) {
    $made = $pages->make(queries: $queries, language: $language);

    foreach ($made as $name => $page) {
        $page['problem'] === '' || $broken[] = $language . ' ' . $name . ': ' . $page['problem'];
    }

    $seen = HeadlessChrome::session('<p>screens</p>', static function (HeadlessChromeTab $tab) use ($made): array {
        $seen = [];
        $size = static fn (int $width) => $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);

        foreach (array_filter($made, static fn (array $page): bool => $page['problem'] === '') as $name => $page) {
            $one = [];

            // Opened anew at each width, as a person opens it: the template folds its menu when a window is made
            // narrower, and lays its header out by what stands in it as the page opens.
            foreach (WIDTHS as $width) {
                $size($width);
                $tab->evaluate('window.before = true');
                $tab->call('Page.navigate', ['url' => $page['address']]);

                for ($try = 0; $try < 400 && $tab->evaluate('window.before !== true && document.readyState === "complete"') !== true; $try++) {
                    usleep(25000);
                }

                $tab->wait(60);
                $over = (array) $tab->evaluate(OVER);

                // The template's own scripts answer a new width a moment later: only what stays is too wide.
                for ($try = 0; $try < 8 && ($over[0] ?? 0) > 0; $try++) {
                    $tab->wait(80);
                    $over = (array) $tab->evaluate(OVER);
                }

                $one['over'][$width] = [(int) ($over[0] ?? -1), ($over[0] ?? 0) > 0 ? (string) $tab->evaluate(PAST . '(' . json_encode((string) $over[1]) . ')') : ''];

                $one['cells'][$width] = (array) $tab->evaluate(CELLS);
                $one['addresses'][$width] = $tab->evaluate(ADDRESSES);

                // Joomla's script makes the menu where the window is wider than a tablet's.
                if ($width === 1410) {
                    $one['columns'] = $tab->evaluate(COLUMNS);
                    $one['named'] = $tab->evaluate(NAMED);
                }

                if ($width === 1410 && \in_array($name, CUT, true)) {
                    $cut = $tab->evaluate(CUTS);
                    $one['cut'] = \is_array($cut) ? $cut : ['the list could not be read'];
                }
            }

            $one['app'] = $tab->evaluate('document.querySelectorAll(".alfa-app, body.com_config").length > 0');
            $one['text'] = $tab->evaluate('[' . json_encode(ScreenRows::WORDS) . ', ' . json_encode(ScreenRows::WORD) . '].map((name) => (document.querySelector(".alfa-app") || document.body).textContent.includes(name.slice(0, 40)))');
            // Joomla's calendar draws its months as a table in a picker of its own.
            $one['boxless'] = $tab->evaluate('[...document.querySelectorAll(".alfa-app table.table")].filter((table) => !table.closest(".table-responsive, .calendar-container")).map((table) => table.className)');
            $one['rules'] = (array) $tab->evaluate(SCOPED);

            $seen[$name] = $one;
        }

        return $seen;
    });

    if (!\is_array($seen)) {
        $broken[] = $language . ': Chrome closed before the screens were read';

        continue;
    }

    foreach ($seen as $name => $one) {
        $read++;
        $one['app'] === true || $broken[] = $language . ' ' . $name . ': the component\'s screen is not in the page';

        foreach ($one['over'] as $width => [$over, $past]) {
            $over === 0 || $wide[] = "{$language} {$name} at {$width}: {$over} too wide, {$past}";
        }

        // A list of the run's own records shows both.
        if (isset($ids[$name]) && $one['text'] !== [true, true]) {
            $rows[] = $language . ' ' . $name;
        }

        foreach ($one['cells'] as $width => [$widest, $narrowest, $over]) {
            $widest <= 320 && $narrowest >= 160 && $over === '' || $cells[] = "{$language} {$name} at {$width}: the widest cell {$widest}, the narrowest name {$narrowest}, over the next column: {$over}";
        }

        foreach ((array) ($one['columns'] ?? []) as $place => $entry) {
            $menus[$name] = true;
            $entry !== '' || $nameless[] = $language . ' ' . $name . ': entry ' . ($place + 1);
        }

        foreach (\is_array($one['named'] ?? null) ? $one['named'] : [''] as $place => $own) {
            $named[$own][$name . ' ' . ($place + 1)] = true;
        }

        foreach ($one['addresses'] as $width => $found) {
            [$count, $wrong] = \is_array($found) ? $found : [0, ['the cells could not be read']];
            $count === 0 || $addressed[$name] = true;

            foreach (array_unique($wrong) as $address) {
                $split[] = "{$language} {$name} at {$width}: {$address}";
            }
        }

        foreach ($one['cut'] ?? [] as $cut) {
            $cutOff[] = $language . ' ' . $name . ' ' . $cut;
        }

        foreach ($one['boxless'] ?? ['the screen could not be read'] as $class) {
            $drawn[$name . ': ' . $class] = true;
        }

        foreach ($one['rules'] as $selector => [$scoped, $alone]) {
            $rules[$selector] = [($rules[$selector][0] ?? false) || $scoped, ($rules[$selector][1] ?? false) || $alone];
        }
    }
}

echo '  (', $read, ' pages at ', \count(WIDTHS), ' widths, ', implode(' and ', $languages), ', ', round(microtime(true) - $began), " seconds)\n";

$check('[SW2] every screen opens, in each language', [$read === \count($queries) * \count($languages), $broken], [true, []]);
$check('[SW2] every list shows its two records', $rows, []);
$check('[SW3] ★ no screen is wider than its window, at any of the widths, in any of its tabs', $wide, []);
$check('[SW4] ★ a name of one very long word breaks in its cell, and the cell that names a record keeps its room', $cells, []);
$check('[SW5] ★ as drawn, every table of the lists and the forms stands in the box that scrolls it', array_keys($drawn), []);
$dead = array_keys(array_filter($rules, static fn (array $rule): bool => !$rule[0] && $rule[1]));

// A rule is judged by every screen: with a few of them opened, it may well name a part of another one.
if ($only === []) {
    $check('[SW6] ★ no rule scoped to the component\'s wrapper names what stands outside it', [\count($rules) > 100, $dead], [true, []]);
} else {
    echo "  not judged: [SW6], which reads every screen\n";
}

$check('[SW8] ★ the box cuts off no Columns menu and no tip, on lists of one to four rows', $cutOff, []);
// The lists that load Joomla's script for the menu, by their folder.
$asking = array_unique(array_map(static fn (string $path): string => \dirname($path), array_keys(array_filter($files($component . '/tmpl', '.php'), static fn (string $code): bool => str_contains($code, "useScript('table.columns')")))));
$check('[SW9] ★ every entry of every list\'s Columns menu has a name', [array_values(array_diff(array_intersect($asking, array_keys($queries)), array_keys($menus))), $nameless], [[], []]);
$check('[SW10] ★ an e-mail address in a list\'s cell breaks after its @, its domain whole on a line', [array_values(array_diff(array_intersect(['users', 'orders', 'carts', 'stockalerts'], array_keys($queries)), array_keys($addressed))), $split], [[], []]);
$unnamed = array_keys($named[''] ?? []);
$shared = array_map(array_keys(...), array_filter(array_diff_key($named, ['' => true]), static fn (array $tables): bool => \count($tables) > 1));
// A table that names itself otherwise in another language stands under two names.
$tables = array_merge([], ...array_map(array_keys(...), array_values($named)));
$check('[SW11] ★ every table with a Columns menu names itself, the same in every language, and no two share a name', [$unnamed, $shared, array_keys(array_filter(array_count_values($tables), static fn (int $names): bool => $names > 1))], [[], [], []]);

echo \in_array('el-GR', $languages, true) ? '' : "  not measured: the screens in Greek, Joomla's Greek pack is not installed here\n", "\n  {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode($fail, $unmeasured));

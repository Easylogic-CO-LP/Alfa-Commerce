<?php

/**
 * THE STOREFRONT'S GET FORMS OPEN THE PAGE THEY NAME, whatever the site's addresses are.
 *
 * A browser drops the query of a GET form's address and sends the form's own fields in its place. With Joomla's Search
 * Engine Friendly URLs off the query is what names the page (index.php?option=com_alfa&view=items), and a form that
 * does not send it opens the site's home page. Each form is drawn here by its own layout, with such URLs off and on, with
 * a language in the address and without, sent by its button in Chrome, and the address the browser is about to open is
 * read back by the site's router.
 *
 *   [GF1] ★ the filters module's panel, its results applied on submit: the products for what is ticked, of the shop
 *         and of a category on their own pages, of the shop from any other page.
 *   [GF2] ★ the panel applied live: each request, for the products and for the panel, is answered by the address the
 *         layout prints for it, with the filters and nothing else of the form's; the address bar holds the filters
 *         alone; a button of the page that opens the panel as a column puts the focus on its first control.
 *   [GF3] ★ the list's own form, of the products, of a category's and of the manufacturers: the same list, for what is
 *         typed; drawn again by a filters module's request (tmpl=component) too, and then it names no template.
 *   [GF4] ★ the source: every GET form of the component's site part and of the modules sends its address's query, by
 *         the one helper (GetForm). The search module's form is measured by search-module-answers-suite.php.
 *   [GF5] ★ the filters module's settings by its number: those of a module the visitor is served, the first one of the
 *         page for one not published, for other visitors, not begun, over, or of another kind.
 *
 * Joomla's own application, router, menu and language filter, on a site with its database in memory
 * (tests/harness/MemorySite.php) that has one category and no product. The measurements run where Chrome is
 * (tests/harness/HeadlessChrome.php).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/get-forms-suite.php
 *   php tests/modules/get-forms-suite.php joomla=<docroot>     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\Views;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Module\AlfaFilters\Site\Helper\AlfaFiltersHelper;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\Registry\Registry;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
require_once \dirname(__DIR__) . '/harness/MemorySite.php';
ThisCopy::orRefuse(docroot: $docroot, parts: ['component', 'site', 'media', 'module:mod_alfa_filters']);

/** The settings of the site's modules, by their number: each says which it is by its subcategory depth. */
const MODULES = [
    21 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'params' => ['subcatecory_depth' => '1']],
    22 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'params' => ['subcatecory_depth' => '2']],
    23 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'published' => 0, 'params' => ['subcatecory_depth' => '3']],
    24 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'access' => 3, 'params' => ['subcatecory_depth' => '4']],
    25 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'publish_up' => '2999-01-01 00:00:00', 'params' => ['subcatecory_depth' => '5']],
    26 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'publish_down' => '2020-01-01 00:00:00', 'params' => ['subcatecory_depth' => '6']],
    27 => ['module' => 'mod_custom', 'menuid' => 0, 'params' => ['subcatecory_depth' => '7']],
    28 => ['module' => 'mod_alfa_filters', 'menuid' => 0, 'publish_up' => '2020-01-01 00:00:00', 'publish_down' => '2999-01-01 00:00:00', 'params' => ['subcatecory_depth' => '8']],
];

/** One category, open to every visitor: /shop/tops. */
const TABLES = [
    'alfa_categories' => ['id INTEGER PRIMARY KEY, parent_id INTEGER, state INTEGER, list_options TEXT', [['id' => 5, 'parent_id' => 0, 'state' => 1, 'list_options' => '']]],
    'alfa_categories_en_gb' => ['id_category INTEGER PRIMARY KEY, name TEXT, alias TEXT', [['id_category' => 5, 'name' => 'Tops', 'alias' => 'tops']]],
    'alfa_categories_users' => ['category_id INTEGER, user_id INTEGER', []],
    'alfa_categories_usergroups' => ['category_id INTEGER, usergroup_id INTEGER', []],
    'alfa_items_users' => ['item_id INTEGER, user_id INTEGER', []],
];

if (($request = MemorySite::requested()) !== null) {
    $site = MemorySite::start(docroot: $docroot, request: $request, modules: MODULES, tables: TABLES);

    MemorySite::answer(match ($request['do']) {
        'open' => $site->page,
        // The module's layout with what its dispatcher hands it, the products' part empty.
        'panel' => (static function () use ($request): string {
            $module = (object) ['id' => 21, 'module' => 'mod_alfa_filters', 'params' => '{}', 'title' => 'Filters'];
            $params = new Registry();
            $getMinMax = ['min' => 0, 'max' => 0];
            $alfa_filters = ['fields' => [], 'stock' => ['in' => 3, 'out' => 1]];
            $alfa_active_filters = $form_fields = [];
            $dynamic_filtering = $request['live'] ?? false;
            $sectionOrder = ['stock'];
            $groupSettings = AlfaFiltersHelper::getGroupSettings($params);
            $resultCount = 3;
            ob_start();
            require ModuleHelper::getLayoutPath('mod_alfa_filters');

            return (string) ob_get_clean();
        })(),
        // The list's form as its page prints it: its own view and model, a search box and a sort in the bar.
        'list' => (static function () use ($site): string {
            $name = ucfirst((string) $site->page['view']);
            $view = Views::create('Alfa\\Component\\Alfa\\Site\\View\\' . $name . '\\HtmlView', ['base_path' => JPATH_SITE . '/components/com_alfa']);
            $view->setModel(Models::create('Alfa\\Component\\Alfa\\Site\\Model\\' . $name . 'Model'), true);
            $view->setDocument($site->app->getDocument());
            $view->filterForm = new Form('filter');
            $view->filterForm->load('<form><fields name="filter"><field name="search" type="text"/></fields><fields name="list"><field name="fullordering" type="text"/></fields></form>');

            return Layout::render('list.filter_form', ['view' => $view]);
        })(),
        'settings' => (static function () use ($request): string {
            $_SERVER['HTTP_X_MODULE_ID'] = $request['module'];

            return (string) (new ReflectionMethod(AlfaFiltersHelper::class, 'getParams'))->invoke(null)->get('subcatecory_depth');
        })(),
        default => 'no such request',
    });
    exit(0);
}

require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

$pass = 0;
$fail = 0;
$unmeasured = [];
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

echo "The storefront's GET forms open the page they name\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-get-forms-' . bin2hex(random_bytes(4));
ProcessEnd::folder($run);
mkdir($run);
$request = static fn (array $what): mixed => MemorySite::ask(docroot: $docroot, request: $what, folder: $run);

/** The sites a form is drawn on, each with the address a page of it has: its path, and its query with such URLs off. */
$sites = [
    'friendly URLs off' => [['sef' => 0], static fn (string $path, string $query): string => '/index.php?' . $query],
    'friendly URLs off, a language in the address' => [['sef' => 0, 'languages' => true], static fn (string $path, string $query): string => '/index.php?' . $query . '&lang=en'],
    'friendly URLs on' => [['sef' => 1], static fn (string $path, string $query): string => $path],
    'friendly URLs on, a language in the address' => [['sef' => 1, 'languages' => true], static fn (string $path, string $query): string => '/en' . $path],
];
/** A page on a site: what it is, as the site reads its address. */
$page = static function (mixed $read): mixed {
    if (!\is_array($read)) {
        return $read;
    }

    ksort($read);

    return array_map(static fn (mixed $value): mixed => \is_scalar($value) ? (string) $value : $value, $read);
};
/** The page wanted: its language is the address's own word for it, or the one its path stands for. */
$wanted = static fn (array $site, array $read): mixed => $page($read + (isset($site['languages']) ? ['lang' => $site['sef'] === 0 ? 'en' : 'en-GB'] : []));
/** The page a form is on in Chrome: what the form opens and what its script asks for are noted, neither is done. */
$opening = static fn (string $html, string $script): string => '<!doctype html><meta charset="utf-8"><title>Form</title><script>window.asked = []; window.shown = "";'
    . ' navigation.addEventListener("navigate", (event) => { window.opened = event.destination.url; event.preventDefault(); });'
    . ' history.replaceState = (state, title, address) => { window.shown = address; };'
    . ' window.fetch = async (address) => { window.asked.push(address); return new Response(address.includes("ajax") ? JSON.stringify({ success: true, data: {} }) : "<p></p>"); };'
    . ' window.alfaFiltersModules = { 21: { dynamicFiltering: ' . (str_contains($html, 'data-af-applies="live"') ? 'true' : 'false') . ', responsiveChange: 0 } };</script>'
    . '<div id="alfa-app" class="alfa-app" data-view="items"></div>' . $html
    . '<script>' . str_replace('</script', '<\\/script', (string) file_get_contents($docroot . '/media/' . $script)) . '</script>';
/** An address on the site, as Chrome says it, from the site's root. */
$address = static fn (mixed $opened): string => (string) preg_replace('~^(?:file://|http://shop\.example)~', '', (string) $opened);
$products = ['option' => 'com_alfa', 'view' => 'items', 'category_id' => '0', 'Itemid' => '102'];
$category = ['category_id' => '5'] + $products;
$makers = ['option' => 'com_alfa', 'view' => 'manufacturers', 'Itemid' => '103'];

if (HeadlessChrome::binary() === '') {
    $unmeasured = ['[GF1]', '[GF2]', '[GF3]'];
} else {
    foreach ($sites as $place => [$site, $at]) {
        // GF1: the panel, applied on submit.
        $seen = [];

        foreach ([
            'the shop' => $at('/shop', 'option=com_alfa&view=items&Itemid=102'),
            'a category' => $at('/shop/tops', 'option=com_alfa&view=items&category_id=5&Itemid=102'),
            'another page' => $at('/', 'option=com_content&view=featured&Itemid=101'),
        ] as $on => $from) {
            $html = $request(['do' => 'panel', 'page' => $from] + $site);
            $opened = HeadlessChrome::session($opening((string) $html, 'mod_alfa_filters/js/filters.min.js'), static function (HeadlessChromeTab $tab): string {
                $tab->evaluate('document.getElementById("af-21-stock-in").click(); document.querySelector("button[type=submit]").click(); true');
                $tab->wait(200);

                return (string) $tab->evaluate('window.opened');
            });
            $seen[$on] = $page($request(['do' => 'open', 'page' => $address($opened)] + $site));
        }

        $ticked = ['filter' => ['stock' => ['in']]];
        $check("[GF1] ★ the filters panel, {$place}: the products for what is ticked, of the shop, of the category on its page, of the shop from another page", $seen, [
            'the shop' => $wanted($site, $products + $ticked), 'a category' => $wanted($site, $category + $ticked), 'another page' => $wanted($site, $products + $ticked),
        ]);

        // GF2: the panel, applied live in a category.
        $html = $request(['do' => 'panel', 'live' => true, 'page' => $at('/shop/tops', 'option=com_alfa&view=items&category_id=5&Itemid=102')] + $site);
        [$asked, $shown, $focused] = HeadlessChrome::session($opening((string) $html, 'mod_alfa_filters/js/filters.min.js'), static function (HeadlessChromeTab $tab): array {
            $tab->evaluate('document.getElementById("af-21-stock-in").click(); true');
            $tab->wait(200);

            return [$tab->evaluate('window.asked'), $tab->evaluate('window.shown.replace(/^[^?]*/, "")'), $tab->evaluate('window.AlfaFilters.open(21), document.activeElement.id')];
        });
        // With friendly URLs off the page's menu item names its view beside the module's request.
        $check("[GF2] ★ the panel applied live, {$place}: the panel's and the products' requests are each answered by their own address, the address bar holds the filters alone; opened as a column, its first control has the focus", [
            array_map(static fn (string $one): mixed => $page($request(['do' => 'open', 'page' => $address($one)] + $site)), $asked), $shown, $focused,
        ], [[
            $wanted($site, ['option' => 'com_ajax', 'module' => 'alfa_filters', 'method' => 'getFilters', 'format' => 'json', 'category_id' => '5', 'Itemid' => '102'] + $ticked + ($site['sef'] === 0 ? ['view' => 'items'] : [])),
            $wanted($site, $category + ['tmpl' => 'component'] + $ticked),
        ], '?filter%5Bstock%5D%5B%5D=in', 'af-21-stock-in']);

        // GF3: the list's form, on its page and as a filters module's request draws it again.
        $seen = [];
        $lists = [
            'the shop' => ['/shop', 'option=com_alfa&view=items&Itemid=102', $products],
            'a category' => ['/shop/tops', 'option=com_alfa&view=items&category_id=5&Itemid=102', $category],
            'the manufacturers' => ['/brands', 'option=com_alfa&view=manufacturers&Itemid=103', $makers],
        ];

        foreach ($lists as $on => [$path, $query]) {
            foreach (['' => '', ', drawn again' => 'tmpl=component&filter[stock][]=in&start=20'] as $again => $more) {
                $from = $at($path, $query);
                $html = $request(['do' => 'list', 'page' => $from . ($more === '' ? '' : (str_contains($from, '?') ? '&' : '?') . $more)] + $site);
                $opened = HeadlessChrome::session($opening((string) $html, 'com_alfa/js/site/list-form.min.js'), static function (HeadlessChromeTab $tab): string {
                    $tab->evaluate('document.querySelector("[name=\'filter[search]\']").value = "red & tée"; document.querySelector("[name=\'filter[search]\']").focus(); true');
                    $tab->key('Enter');
                    $tab->wait(200);

                    return (string) $tab->evaluate('window.opened');
                });
                $seen[$on . $again] = $page($request(['do' => 'open', 'page' => $address($opened)] + $site));
            }
        }

        $same = [];

        foreach ($lists as $on => [, , $list]) {
            $same += array_fill_keys([$on, $on . ', drawn again'], $wanted($site, $list + ['filter' => ['search' => 'red & tée']]));
        }

        $check("[GF3] ★ the list's form, {$place}: the same list for what is typed, of the products, of a category's and of the manufacturers, also once a filters module has drawn it again", $seen, $same);
    }
}

// GF4
$manifest = simplexml_load_file(\dirname(__DIR__, 2) . '/alfa.xml');
$folders = ['components/com_alfa/tmpl', 'components/com_alfa/layouts', ...array_map(static fn (SimpleXMLElement $module): string => 'modules/' . $module['module'] . '/tmpl', $manifest->xpath('/extension/modules/module'))];
$forms = [];

foreach ($folders as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($docroot . '/' . $folder, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS)) as $file) {
        $code = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
        $count = preg_match_all('~\bmethod=(["\'])get\1~i', $code);

        if ($count > 0) {
            $forms[substr($file->getPathname(), \strlen($docroot) + 1)] = $count - substr_count($code, 'GetForm::addressFields(');
        }
    }
}

ksort($forms);
$check('[GF4] ★ every GET form of the component\'s site part and of the modules sends its address\'s query, by the one helper', $forms, [
    'components/com_alfa/layouts/list/filter_form.php' => 0, 'modules/mod_alfa_filters/tmpl/default.php' => 0, 'modules/mod_alfa_search/tmpl/default.php' => 0,
]);

// GF5
$settings = static fn (array $numbers): array => array_map(static fn (string $number): mixed => $request(['do' => 'settings', 'module' => $number]), $numbers);
$check('[GF5] ★ the filters module\'s settings by its number: each module the visitor is served by its own', $settings(['21', '22', '28']), ['1', '2', '8']);
$check('[GF5] ★ one not published, for other visitors, not begun, over, of another kind, and no number: the first one of the page', $settings(['23', '24', '25', '26', '27', '99', '']), array_fill(0, 7, '1'));

echo "\nstorefront GET forms: {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

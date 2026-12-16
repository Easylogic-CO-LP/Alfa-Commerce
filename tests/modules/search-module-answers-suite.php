<?php

/**
 * THE SEARCH MODULE'S TWO WAYS TO AN ANSWER: ITS REQUEST AS THE SHOPPER TYPES, AND ITS FORM ON ENTER.
 *
 * A site may hold several search modules, a box in the header and one for phones, each with settings of its own. Their
 * request named no module, so every one of them was answered by the settings of the first on the home page, or by the
 * defaults. Enter sends the box's form, a GET, and a browser drops the query of such a form's address: with friendly
 * URLs off that query is the whole address, and the home page opened. What the module refuses (nothing typed that
 * can be searched, too short, too long) was answered as a failure of the server and logged as one.
 *
 *   [SQ1] ★ each module's own address, as its page prints it, is answered by its own settings, on no page of the menu
 *         too; a module not published, over, for other visitors, or of another kind is not answered, nor is a number
 *         that is none.
 *   [SQ2] ★ a request that names no module, as a template override with an address of its own sends it, is answered by
 *         the first search module of the page, and by the default settings where there is none.
 *   [SQ3] ★ Enter in the box, in headless Chrome: with friendly URLs off and on, with a language in the address and
 *         without, the address the browser opens is read by the site's router as the shop's products for the words
 *         typed.
 *   [SQ4] ★ a refusal answers its own sentence with its own status and writes no line in the log; a failure answers
 *         500 in plain words, its reason in the module's log.
 *   [SQ5] ★ in headless Chrome, the module's script says a refusal's sentence, and the layout's words for a failure.
 *   [SQ6] ★ a template override made from the layout of 2.2: its request names its module, its results show, and the
 *         refusals are said.
 *
 * Joomla's own application, router, menu, language filter and modules from the docroot, on a database in memory: no
 * shop, nothing of one read or written. The catalogue's tables are not there, so a search that is let through finds
 * nothing. Each request runs in a process of its own (--request), since an answer ends it. The measurements run where
 * Chrome is (tests/harness/HeadlessChrome.php).
 *
 *   php tests/modules/search-module-answers-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/search-module-answers-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

/** What stands before a process's answer. */
const ANSWER = '@@ANSWER@@';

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
ThisCopy::orRefuse(docroot: $docroot, parts: ['component', 'site', 'module:mod_alfa_search']);

/** The settings of the site's modules, by their number. */
const MODULES = [
    // The header's box, on every page; a phone's, on the page of the menu item 102 alone; one for every page after it.
    11 => ['module' => 'mod_alfa_search', 'menuid' => 0, 'params' => ['minCharacters' => '3']],
    12 => ['module' => 'mod_alfa_search', 'menuid' => 102, 'params' => ['minCharacters' => '5']],
    13 => ['module' => 'mod_alfa_search', 'menuid' => 0, 'published' => 0, 'params' => ['minCharacters' => '7']],
    14 => ['module' => 'mod_alfa_search', 'menuid' => 0, 'access' => 3, 'params' => ['minCharacters' => '8']],
    15 => ['module' => 'mod_alfa_search', 'menuid' => 0, 'publish_down' => '2020-01-01 00:00:00', 'params' => ['minCharacters' => '9']],
    16 => ['module' => 'mod_custom', 'menuid' => 0, 'params' => ['minCharacters' => '6']],
];

if (isset($options['request'])) {
    // ONE REQUEST: a visitor who is not signed in, on a site of the suite's own. What it does: draw the modules, answer
    // the module's address, or read an address with the site's router.
    $request = (array) json_decode((string) base64_decode($options['request'], true), true);

    final class JConfig
    {
        public $dbtype = 'sqlite';
        public $host = '';
        public $user = '';
        public $password = '';
        public $db = ':memory:';
        public $dbprefix = 'x_';
        public $secret = 'search-module-answers-suite';
        public $live_site = '';
        public $debug = false;
        public $session_handler = 'none';
        public $lifetime = 15;
        public $offset = 'UTC';
        public $caching = 0;
        public $cache_handler = 'file';
        public $error_reporting = 'default';
        public $sitename = 'Shop';
        public $access = 1;
        public $sef_rewrite = true;
    }

    $_SERVER['HTTP_HOST'] = 'shop.example';
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';

    define('_JEXEC', 1);
    define('JDEBUG', false);
    define('JPATH_BASE', $docroot);
    require $docroot . '/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    require_once \dirname(__DIR__) . '/harness/Components.php';
    require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';
    JLoader::registerNamespace('Alfa\\Module\\AlfaSearch\\Site', $docroot . '/modules/mod_alfa_search/src');
    JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $docroot . '/administrator/components/com_alfa/src');
    JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $docroot . '/components/com_alfa/src');
    JLoader::registerNamespace('Joomla\\Component\\Content\\Administrator', $docroot . '/administrator/components/com_content/src');
    JLoader::registerNamespace('Joomla\\Component\\Content\\Site', $docroot . '/components/com_content/src');
    JLoader::registerNamespace('Joomla\\Plugin\\System\\LanguageFilter', $docroot . '/plugins/system/languagefilter/src');

    $db = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);

    foreach ([
        'extensions' => 'extension_id INTEGER PRIMARY KEY, type TEXT, element TEXT, folder TEXT, client_id INTEGER, enabled INTEGER, state INTEGER, access INTEGER, params TEXT, custom_data TEXT, manifest_cache TEXT, name TEXT, ordering INTEGER',
        'session' => 'session_id TEXT PRIMARY KEY, guest INTEGER, time INTEGER, userid INTEGER, username TEXT, client_id INTEGER, data TEXT',
        'modules' => 'id INTEGER PRIMARY KEY, title TEXT, module TEXT, position TEXT, content TEXT, showtitle INTEGER, params TEXT, published INTEGER, client_id INTEGER, access INTEGER, language TEXT, ordering INTEGER, publish_up TEXT, publish_down TEXT',
        'modules_menu' => 'moduleid INTEGER, menuid INTEGER',
        'menu' => 'id INTEGER PRIMARY KEY, menutype TEXT, title TEXT, alias TEXT, note TEXT, path TEXT, link TEXT, type TEXT, level INTEGER, language TEXT, browserNav INTEGER, access INTEGER, params TEXT, home INTEGER, img TEXT, template_style_id INTEGER, component_id INTEGER, parent_id INTEGER, published INTEGER, client_id INTEGER, lft INTEGER, publish_up TEXT, publish_down TEXT',
        'languages' => 'lang_id INTEGER PRIMARY KEY, lang_code TEXT, title TEXT, title_native TEXT, sef TEXT, image TEXT, sitename TEXT, published INTEGER, access INTEGER, ordering INTEGER',
        'viewlevels' => 'id INTEGER PRIMARY KEY, title TEXT, ordering INTEGER, rules TEXT',
        'usergroups' => 'id INTEGER PRIMARY KEY, parent_id INTEGER, lft INTEGER, rgt INTEGER, title TEXT',
    ] as $table => $columns) {
        $db->setQuery('CREATE TABLE ' . $db->quoteName('#__' . $table) . ' (' . $columns . ')')->execute();
    }

    $add = static function (string $table, array $row) use ($db): void {
        $row = (object) $row;
        $db->insertObject('#__' . $table, $row);
    };

    foreach (['com_alfa' => 1, 'com_content' => 2, 'com_languages' => 3, 'com_ajax' => 4] as $element => $id) {
        $add('extensions', ['extension_id' => $id, 'type' => 'component', 'element' => $element, 'folder' => '', 'client_id' => 1, 'enabled' => 1, 'access' => 1, 'params' => '{}']);
    }

    foreach (['mod_alfa_search' => 11, 'mod_custom' => 12] as $element => $id) {
        $add('extensions', ['extension_id' => $id, 'type' => 'module', 'element' => $element, 'folder' => '', 'client_id' => 0, 'enabled' => 1, 'access' => 1, 'params' => '{}']);
    }

    foreach (['en-GB' => 21, 'el-GR' => 22] as $element => $id) {
        $add('extensions', ['extension_id' => $id, 'type' => 'language', 'element' => $element, 'folder' => '', 'client_id' => 0, 'enabled' => 1, 'state' => 0, 'access' => 1, 'params' => '{}', 'name' => $element]);
    }

    foreach (MODULES as $id => $one) {
        $add('modules', ['id' => $id, 'title' => 'Module ' . $id, 'module' => $one['module'], 'position' => 'top', 'content' => '', 'showtitle' => 0, 'params' => (string) json_encode($one['params']),
            'published' => $request['published'] ?? $one['published'] ?? 1, 'client_id' => 0, 'access' => $one['access'] ?? 1, 'language' => '*', 'ordering' => $id, 'publish_up' => null, 'publish_down' => $one['publish_down'] ?? null]);
        $add('modules_menu', ['moduleid' => $id, 'menuid' => $one['menuid']]);
    }

    $pages = [101 => ['home', 'index.php?option=com_content&view=featured', 2, 1], 102 => ['shop', 'index.php?option=com_alfa&view=items&category_id=0', 1, 0]];

    foreach (($request['noShop'] ?? false) ? [101 => $pages[101]] : $pages as $id => [$alias, $link, $component, $home]) {
        $add('menu', ['id' => $id, 'menutype' => 'main', 'title' => $alias, 'alias' => $alias, 'note' => '', 'path' => $alias, 'link' => $link, 'type' => 'component', 'level' => 1, 'language' => '*',
            'browserNav' => 0, 'access' => 1, 'params' => '{}', 'home' => $home, 'img' => '', 'template_style_id' => 0, 'component_id' => $component, 'parent_id' => 1, 'published' => 1, 'client_id' => 0, 'lft' => $id]);
    }

    foreach ([1 => ['en-GB', 'en'], 2 => ['el-GR', 'el']] as $id => [$tag, $sef]) {
        $add('languages', ['lang_id' => $id, 'lang_code' => $tag, 'title' => $tag, 'title_native' => $tag, 'sef' => $sef, 'image' => '', 'sitename' => '', 'published' => 1, 'access' => 1, 'ordering' => $id]);
    }

    $add('viewlevels', ['id' => 1, 'title' => 'Public', 'ordering' => 0, 'rules' => '[1]']);
    $add('viewlevels', ['id' => 3, 'title' => 'Special', 'ordering' => 1, 'rules' => '[8]']);
    $add('usergroups', ['id' => 1, 'parent_id' => 0, 'lft' => 1, 'rgt' => 4, 'title' => 'Public']);
    $add('usergroups', ['id' => 8, 'parent_id' => 1, 'lft' => 2, 'rgt' => 3, 'title' => 'Special']);

    $container = \Joomla\CMS\Factory::getContainer();
    $resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
    $resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
        $container,
        $db,
        \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
    )] + $resources->getValue($container));
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    $app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
    \Joomla\CMS\Factory::$application = $app;
    $app->set('sef', (int) ($request['sef'] ?? 1));
    $app->set('log_path', (string) $request['logs']);
    $components = ['com_alfa' => 1, 'com_content' => 2, 'com_languages' => 3, 'com_ajax' => 4];
    Components::set(array_combine(array_keys($components), array_map(static fn (string $option): \Joomla\CMS\Component\ComponentRecord => new \Joomla\CMS\Component\ComponentRecord(
        ['id' => $components[$option], 'option' => $option, 'enabled' => 1, 'params' => '{"site":"en-GB"}'],
    ), array_keys($components))));
    $app->loadIdentity(new \Joomla\CMS\User\User());
    $app->loadLanguage();
    $app->loadDocument();
    SiteTemplate::pin(app: $app, db: $db);
    $router = $container->get(\Joomla\CMS\Router\SiteRouter::class);

    if ($request['languages'] ?? false) {
        // Joomla's own language filter, its rules on the site's router as it puts them there.
        $app->setLanguageFilter(true);
        $filter = new \Joomla\Plugin\System\LanguageFilter\Extension\LanguageFilter(['params' => new \Joomla\Registry\Registry()], $app, $container->get(\Joomla\CMS\Language\LanguageFactoryInterface::class));
        (new ReflectionProperty($filter, 'current_lang'))->setValue($filter, 'en-GB');
        $filter->setSiteRouter($router);
        $filter->onAfterInitialise(new \Joomla\CMS\Event\Application\AfterInitialiseEvent('onAfterInitialise', ['subject' => $app]));
        $router->detachRule('parse', [$filter, 'setLanguageApplicationState'], \Joomla\CMS\Router\Router::PROCESS_BEFORE);
    }

    // An address as the site reads it; index.php is the file the web server runs.
    $read = static function (string $address) use ($router): array {
        $uri = new \Joomla\CMS\Uri\Uri('http://shop.example' . preg_replace('~^/index\.php~', '/', $address));

        return $router->parse($uri);
    };

    if ($request['do'] === 'open') {
        echo ANSWER . json_encode($read($request['address']));
        exit(0);
    }

    if ($request['do'] === 'draw') {
        $row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__modules') . ' WHERE id = ' . (int) $request['module'])->loadObject();

        if (!isset($request['layout'])) {
            echo ANSWER . json_encode(\Joomla\CMS\Helper\ModuleHelper::renderRawModule($row, new \Joomla\Registry\Registry($row->params)));
            exit(0);
        }

        // A template's own layout, with what the module's dispatcher hands every layout.
        $dispatcher = $app->bootModule($row->module, 'site')->getDispatcher($row, $app);
        $data = (new ReflectionMethod($dispatcher, 'getLayoutData'))->invoke($dispatcher);
        ob_start();
        (static function (string $layout, array $data): void {
            extract($data);
            include $layout;
        })($request['layout'], $data);
        echo ANSWER . json_encode(ob_get_clean());
        exit(0);
    }

    // The module's request, answered by com_ajax: the answer ends the process, and is read as it ends.
    foreach ($read($request['address']) + ['query' => $request['query']] as $name => $value) {
        $app->getInput()->set($name, $value);
    }

    if ($request['broken'] ?? false) {
        $db->setQuery('DROP TABLE ' . $db->quoteName('#__modules'))->execute();
    }

    register_shutdown_function(static function () use ($request): void {
        $body = (string) ob_get_clean();
        $log = $request['logs'] . '/mod_alfa_search.php';
        echo ANSWER . json_encode(['status' => http_response_code() ?: 200, 'body' => $body, 'log' => is_file($log) ? preg_grep('~^\d{4}-~', file($log)) : []]);
    });
    ob_start();
    require JPATH_SITE . '/components/com_ajax/ajax.php';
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

echo "The search module's answers and its form\n" . str_repeat('=', 70) . "\n";

$run = sys_get_temp_dir() . '/alfa-search-answers-' . bin2hex(random_bytes(4));
ProcessEnd::folder($run);
mkdir($run);

/** One request in a process of its own: its answer, or what the process said when it gave none. */
$request = static function (array $what) use ($docroot, $run): mixed {
    static $made = 0;

    $logs = $run . '/' . ++$made;
    mkdir($logs);
    $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'request=' . base64_encode((string) json_encode($what + ['logs' => $logs]))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $said = (string) stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($process);

    return str_contains($said, ANSWER) ? json_decode(substr($said, strpos($said, ANSWER) + \strlen(ANSWER)), true) : 'no answer: ' . substr($said, 0, 400);
};
/** An attribute of the form a layout draws. */
$attribute = static fn (mixed $html, string $name): string => preg_match('~<form\b[^>]*\s' . $name . '="([^"]*)"~', (string) $html, $found) === 1 ? html_entity_decode($found[1], ENT_QUOTES) : 'none';
$ask = static fn (string $address, mixed $query, array $more = []): mixed => $request($more + ['do' => 'ask', 'address' => $address, 'query' => $query]);
/** An answer as the script reads it: its status, whether it succeeded, and its sentence. */
$answer = static function (mixed $given): mixed {
    $body = \is_array($given) ? json_decode((string) $given['body'], true) : null;

    return \is_array($body) ? [$given['status'], $body['success'], $body['message']] : $given;
};

// The words the docroot's module speaks.
$file = is_file($docroot . '/language/en-GB/mod_alfa_search.ini') ? $docroot . '/language/en-GB/mod_alfa_search.ini' : $docroot . '/modules/mod_alfa_search/language/en-GB/mod_alfa_search.ini';
$words = (array) parse_ini_file($file, false, INI_SCANNER_RAW);
$word = static fn (string $key): string => (string) ($words['MOD_ALFA_SEARCH_' . $key] ?? 'MOD_ALFA_SEARCH_' . $key);
$short = static fn (int $count): array => [400, false, sprintf($word('ERROR_TOO_SHORT'), $count)];
$nothing = [200, true, $word('NO_RESULTS')];
$plain = '/index.php?option=com_ajax&module=alfa_search&method=get&format=json';

// SQ1
$drawn = [];

foreach ([11, 12] as $id) {
    $drawn[$id] = $request(['do' => 'draw', 'module' => $id]);
}

$own = array_map(static fn (mixed $html): string => $attribute($html, 'data-action'), $drawn);
$check('[SQ1] ★ each module is answered by its own settings, at the address its page prints: one asks for three characters, one for five', [
    $answer($ask($own[11], 'ab')), $answer($ask($own[12], 'ab')), $answer($ask($own[11], 'abcd')), $answer($ask($own[12], 'abcd')), $answer($ask($own[12], 'abcde')),
], [$short(3), $short(5), $nothing, $short(5), $nothing]);
$named = static fn (string $id): string => $plain . '&module_id=' . $id;
$check('[SQ1] ★ a module not published, one for other visitors, one whose time is over, one of another kind and a number that is none are not answered', array_map(
    static fn (string $id): mixed => $answer($ask($named($id), 'abcdefghijk', ['sef' => 0])),
    ['13', '14', '15', '16', '99', '-1'],
), array_fill(0, 6, [404, false, $word('ERROR_MODULE_NOT_FOUND')]));

// SQ2
$check('[SQ2] ★ a request that names no module: the first one of the page; the default settings, two characters, where none is published', [
    $answer($ask($plain, 'ab', ['sef' => 0])), $answer($ask($plain, 'a', ['sef' => 0, 'published' => 0])), $answer($ask($plain, 'ab', ['sef' => 0, 'published' => 0])),
], [$short(3), $short(2), $nothing]);

// SQ3
$places = [
    'friendly URLs off' => ['sef' => 0],
    'friendly URLs off, a language in the address' => ['sef' => 0, 'languages' => true],
    'friendly URLs on' => ['sef' => 1],
    'friendly URLs on, a language in the address' => ['sef' => 1, 'languages' => true],
    'friendly URLs on, no page of the menu for the products' => ['sef' => 1, 'noShop' => true],
    'friendly URLs off, no page of the menu for the products' => ['sef' => 0, 'noShop' => true],
];

if (HeadlessChrome::binary() === '') {
    $unmeasured[] = '[SQ3]';
} else {
    foreach ($places as $place => $site) {
        $html = $request(['do' => 'draw', 'module' => 11] + $site);
        // The address the browser is about to open, as the browser itself says it.
        $opened = HeadlessChrome::session('<!doctype html><meta charset="utf-8"><title>Search</title><script>navigation.addEventListener("navigate", (event) => { window.opened = event.destination.url; event.preventDefault(); });</script>' . $html, static function (HeadlessChromeTab $tab): string {
            $tab->evaluate("document.querySelector('.searchbar').value = 'red & tée'; document.querySelector('.searchbar').focus(); true");
            $tab->key('Enter');
            $tab->wait(200);

            return (string) $tab->evaluate('window.opened');
        });
        $read = $request(['do' => 'open', 'address' => str_replace('file://', '', (string) $opened)] + $site);
        $check("[SQ3] ★ Enter in the box, {$place}: the shop's products for the words typed", \is_array($read) ? [$read['option'] ?? '', $read['view'] ?? '', (string) ($read['category_id'] ?? '0'), $read['filter'] ?? null, $read['lang'] ?? ''] : $read, [
            'com_alfa', 'items', '0', ['search' => 'red & tée'], isset($site['languages']) ? 'en-GB' : '',
        ]);
    }
}

// SQ4
$refusals = ['<b>' => $word('ERROR_EMPTY'), '' => $word('ERROR_EMPTY'), '<b' => $short(3)[2], str_repeat('a', 101) => $word('ERROR_TOO_LONG')];
$given = array_map(static fn (int|string $query): mixed => $ask($own[11], (string) $query), array_keys($refusals));
$check('[SQ4] ★ nothing typed that can be searched, too short, too long: each refusal in its own sentence, status 400', array_map($answer, $given), array_map(static fn (string $sentence): array => [400, false, $sentence], array_values($refusals)));
$list = [$ask($own[11], ['ab']), $ask($plain . '&module_id[]=11', 'abcd', ['sef' => 0])];
$check('[SQ4] a list where one value is expected, the words or the module: the same', array_map($answer, $list), array_fill(0, 2, [400, false, $word('ERROR_REQUEST_VALUE')]));
$check('[SQ4] ★ and none of them is an error in the module\'s log', array_merge(...array_map(static fn (mixed $one): array => (array) ($one['log'] ?? [$one]), [...$given, ...$list, $ask($named('99'), 'abcd', ['sef' => 0])])), []);
$broken = $ask($own[11], 'abcd', ['broken' => true]);
$check('[SQ4] ★ a failure: 500 in plain words, nothing of the server in them, its reason one line of the log', [$answer($broken), \count($broken['log'] ?? []), str_contains(implode('', $broken['log'] ?? []), 'AJAX request failed')], [[500, false, $word('ERROR_GENERAL')], 1, true]);

// The layout of 2.2, as a template's override made from it: the parts its script read, under their old ids.
file_put_contents($run . '/override.php', <<<'LAYOUT'
    <?php defined('_JEXEC') or die; ?>
    <div class="alfasearch-wrapper alfasearch-wrapper-<?php echo (int) $module->id; ?>">
        <form method="get" action="<?php echo $formAction; ?>" data-minchars="<?php echo max(2, (int) $params->get('minCharacters', '2')); ?>" data-action="<?php echo $ajaxAction; ?>">
            <div class="search-container">
                <input type="search" name="filter[search]" class="searchbar" id="search-container-input" autocomplete="off" value="<?php echo htmlspecialchars($currentSearch, ENT_COMPAT, 'UTF-8'); ?>">
                <div class="loading-img" id="search-container-loading-img"></div>
                <button type="submit" class="search-submit-button">Search</button>
            </div>
        </form>
        <div class="searchbar-popup" id="search-container-popup" tabindex="-1"></div>
    </div>
    LAYOUT);
$override = $request(['do' => 'draw', 'module' => 12, 'layout' => $run . '/override.php']);
$check('[SQ6] ★ an override made from the layout of 2.2: its request names its module, and is answered by its settings', [$attribute($override, 'data-action') === $own[12], $answer($ask($attribute($override, 'data-action'), 'abcd'))], [true, $short(5)]);

// SQ5, SQ6: the script with the answers the module gave, and a firewall's page.
if (HeadlessChrome::binary() === '') {
    $unmeasured = [...$unmeasured, '[SQ5]', '[SQ6]'];
} else {
    $found = ['status' => 200, 'body' => json_encode(['success' => true, 'message' => '1 results found', 'data' => ['html' => '<a class="search-product-item" href="#tee">Tee</a>']])];
    $answers = ['<b><i>' => $given[0], 'abcdef' => $broken, 'firewall' => ['status' => 403, 'body' => '<html>Forbidden</html>'], 'tee shirt' => $found];
    $script = '<script>window.asked = []; window.fetch = async (address, sent) => { const said = ' . str_replace('</', '<\\/', (string) json_encode($answers)) . '[new URLSearchParams(sent.body).get("query")];'
        . ' window.asked.push(address); return new Response(said.body, { status: said.status }); };</script>'
        . '<script>' . str_replace('</script', '<\\/script', (string) file_get_contents($docroot . '/media/mod_alfa_search/js/searchbar.min.js')) . '</script>';
    $typed = static fn (string $html): mixed => HeadlessChrome::session('<!doctype html><meta charset="utf-8"><title>Search</title>' . $html . $script, static function (HeadlessChromeTab $tab) use ($answers): array {
        $seen = [];

        foreach (array_keys($answers) as $query) {
            $tab->evaluate('(() => { const box = document.querySelector(".searchbar"); box.value = ' . json_encode($query) . '; box.dispatchEvent(new Event("input", { bubbles: true })); return true; })()');
            $tab->wait(500);
            $seen[] = $tab->evaluate('[document.querySelector(".searchbar-popup.active .search-error-text, .searchbar-popup.active .search-product-item")?.textContent, document.querySelector("[data-search-status]")?.textContent]');
        }

        return [$seen, array_unique($tab->evaluate('window.asked'))];
    });
    $twice = static fn (string $words): array => [$words, $words];
    $check('[SQ5] ★ the script says a refusal in its own sentence, a failure and an answer that is not the module\'s in the layout\'s words, and shows what was found', $typed((string) $drawn[12]), [
        [$twice($word('ERROR_EMPTY')), $twice($word('ERROR_GENERAL')), $twice($word('ERROR_GENERAL')), ['Tee', '1 results found']], [$own[12]],
    ]);
    $check('[SQ6] ★ with the override of 2.2: the refusal is said and the results show; it holds no words for a failure and no status line', $typed((string) $override), [
        [[$word('ERROR_EMPTY'), null], ['', null], ['', null], ['Tee', null]], [$own[12]],
    ]);
}

echo "\nsearch module's answers: {$pass} passed, {$fail} failed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

<?php

/**
 * TEST ONLY: one request on a Joomla site of the suite's own, with its database in memory.
 *
 * Joomla's own site application, router, menu, modules and language filter, from the docroot, on a site that is made for
 * the request and gone with it: no shop, nothing of one read or written. The site has a home page (menu item 101), the
 * shop's products (102, at /shop), its manufacturers (103, at /brands), two languages, two view levels, and the modules
 * and tables the suite names. The catalogue's tables are not there unless it does. The visitor is not signed in.
 *
 * An answer may end the process, and Joomla keeps what it read for the life of one, so each request runs in a process
 * of its own: the suite calls itself.
 *
 *   if (($request = MemorySite::requested()) !== null) {                          // in the request's process
 *       $site = MemorySite::start(docroot: $docroot, request: $request, modules: MODULES);
 *       MemorySite::answer($site->page);
 *   }
 *
 *   $read = MemorySite::ask(docroot: $docroot, request: ['page' => '/shop'], folder: $run);   // in the suite's own
 *
 * WHAT A REQUEST SAYS OF THE SITE, beside what the suite adds for itself:
 *   sef         1, Joomla's Search Engine Friendly URLs, or 0
 *   languages   true: Joomla's language filter runs, and the visitor reads English at /en
 *   page        the address the visitor is on, "/" unless said: read by the router, as Joomla reads the page's request
 *   menu        the menu items there are, by number: 101 to 103 unless said
 *   published   0: no module is published
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Router;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\Database\StatementInterface;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;
use Joomla\Registry\Registry;

if (!class_exists('JConfig', false)) {
    /** The configuration of the site in memory. */
    final class JConfig
    {
        public $dbtype = 'sqlite';
        public $host = '';
        public $user = '';
        public $password = '';
        public $db = ':memory:';
        public $dbprefix = 'x_';
        public $secret = 'memory-site';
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
        public $list_limit = 20;
        public $sef_rewrite = true;
    }
}

final readonly class MemorySite
{
    /** What stands before a process's answer. */
    private const ANSWER = '@@ANSWER@@';

    /** The site's address. */
    private const HOST = 'http://shop.example';

    /** The site's components, by name, each with its number. */
    private const COMPONENTS = ['com_alfa' => 1, 'com_content' => 2, 'com_languages' => 3, 'com_ajax' => 4];

    /** The tables Joomla reads for a page, with the columns it names. */
    private const TABLES = [
        'extensions' => 'extension_id INTEGER PRIMARY KEY, type TEXT, element TEXT, folder TEXT, client_id INTEGER, enabled INTEGER, state INTEGER, access INTEGER, params TEXT, custom_data TEXT, manifest_cache TEXT, name TEXT, ordering INTEGER',
        'session' => 'session_id TEXT PRIMARY KEY, guest INTEGER, time INTEGER, userid INTEGER, username TEXT, client_id INTEGER, data TEXT',
        'modules' => 'id INTEGER PRIMARY KEY, title TEXT, module TEXT, position TEXT, content TEXT, showtitle INTEGER, params TEXT, published INTEGER, client_id INTEGER, access INTEGER, language TEXT, ordering INTEGER, publish_up TEXT, publish_down TEXT',
        'modules_menu' => 'moduleid INTEGER, menuid INTEGER',
        'menu' => 'id INTEGER PRIMARY KEY, menutype TEXT, title TEXT, alias TEXT, note TEXT, path TEXT, link TEXT, type TEXT, level INTEGER, language TEXT, browserNav INTEGER, access INTEGER, params TEXT, home INTEGER, img TEXT, template_style_id INTEGER, component_id INTEGER, parent_id INTEGER, published INTEGER, client_id INTEGER, lft INTEGER, publish_up TEXT, publish_down TEXT',
        'languages' => 'lang_id INTEGER PRIMARY KEY, lang_code TEXT, title TEXT, title_native TEXT, sef TEXT, image TEXT, sitename TEXT, metadesc TEXT, published INTEGER, access INTEGER, ordering INTEGER',
        'viewlevels' => 'id INTEGER PRIMARY KEY, title TEXT, ordering INTEGER, rules TEXT',
        'usergroups' => 'id INTEGER PRIMARY KEY, parent_id INTEGER, lft INTEGER, rgt INTEGER, title TEXT',
    ];

    /** The menu: number => alias, link, component, home. */
    private const MENU = [
        101 => ['home', 'index.php?option=com_content&view=featured', 2, 1],
        102 => ['shop', 'index.php?option=com_alfa&view=items&category_id=0', 1, 0],
        103 => ['brands', 'index.php?option=com_alfa&view=manufacturers', 1, 0],
    ];

    /**
     * @param SiteApplication $app Joomla's site application, as Factory gives it.
     * @param SiteRouter $router The site's router.
     * @param DatabaseInterface $db The database in memory.
     * @param array<string, mixed> $page The request of the page the visitor is on, as Joomla reads its address.
     */
    private function __construct(public SiteApplication $app, public SiteRouter $router, public DatabaseInterface $db, public array $page)
    {
    }

    /**
     * The request this process was started for, or null in the suite's own process.
     *
     * @return array<string, mixed>|null
     */
    public static function requested(): ?array
    {
        foreach (\array_slice($_SERVER['argv'], 1) as $argument) {
            if (str_starts_with($argument, 'request=')) {
                return (array) json_decode((string) base64_decode(substr($argument, 8), true), true);
            }
        }

        return null;
    }

    /**
     * One request, in a process of its own running the suite's own file.
     *
     * @param string $docroot The docroot Joomla is in.
     * @param array<string, mixed> $request The request.
     * @param string $folder A folder of the suite's run; the request's logs and its cache get one of their own in it.
     *
     * @return mixed Its answer, or what the process said when it gave none.
     */
    public static function ask(string $docroot, array $request, string $folder): mixed
    {
        $logs = $folder . '/' . bin2hex(random_bytes(6));
        mkdir($logs);
        $process = proc_open(
            [PHP_BINARY, $_SERVER['SCRIPT_FILENAME'], 'joomla=' . $docroot, 'request=' . base64_encode((string) json_encode($request + ['logs' => $logs]))],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $said = (string) stream_get_contents($pipes[1]);
        $problems = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        return str_contains($said, self::ANSWER)
            ? json_decode(substr($said, strpos($said, self::ANSWER) + \strlen(self::ANSWER)), true)
            : 'no answer: ' . substr($said . $problems, 0, 600);
    }

    /**
     * Say the request's answer. The process may end after it.
     *
     * @param mixed $answer Anything JSON holds.
     */
    public static function answer(mixed $answer): void
    {
        echo self::ANSWER . json_encode($answer);
    }

    /**
     * The site, with the visitor on the request's page.
     *
     * @param string $docroot The docroot Joomla is in.
     * @param array<string, mixed> $request The request (WHAT A REQUEST SAYS above).
     * @param array<int, array<string, mixed>> $modules The site's modules by number: module, menuid (0 every page) and
     *        params, and published, access, publish_up and publish_down where they are not 1, 1, none and none.
     * @param array<string, array{string, list<array<string, mixed>>}> $tables The tables the suite adds, by name, without
     *        the prefix: the columns as SQL names them, and the rows.
     */
    public static function start(string $docroot, array $request, array $modules, array $tables = []): self
    {
        $page = (string) ($request['page'] ?? '/');
        $_SERVER['HTTP_HOST'] = (string) parse_url(self::HOST, PHP_URL_HOST);
        $_SERVER['REQUEST_URI'] = $page;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
        $_SERVER['SCRIPT_FILENAME'] = $docroot . '/index.php';

        \define('_JEXEC', 1);
        \define('JDEBUG', false);
        \define('JPATH_BASE', $docroot);
        require $docroot . '/includes/defines.php';
        require JPATH_LIBRARIES . '/bootstrap.php';
        require_once __DIR__ . '/Components.php';
        require_once __DIR__ . '/SiteTemplate.php';

        // On the command line Joomla takes the request's path for the folder the site is in: it is in none.
        (new ReflectionProperty(Uri::class, 'base'))->setValue(null, ['prefix' => self::HOST, 'path' => '']);

        $namespaces = [
            'Alfa\\Component\\Alfa\\Administrator' => 'administrator/components/com_alfa',
            'Alfa\\Component\\Alfa\\Site' => 'components/com_alfa',
            'Joomla\\Component\\Content\\Administrator' => 'administrator/components/com_content',
            'Joomla\\Component\\Content\\Site' => 'components/com_content',
            'Joomla\\Plugin\\System\\LanguageFilter' => 'plugins/system/languagefilter',
        ];

        foreach (array_unique(array_column($modules, 'module')) as $module) {
            $manifest = simplexml_load_file($docroot . '/modules/' . $module . '/' . $module . '.xml');
            $namespaces[$manifest->namespace . '\\Site'] = 'modules/' . $module;
        }

        foreach ($namespaces as $namespace => $folder) {
            \JLoader::registerNamespace($namespace, $docroot . '/' . $folder . '/src');
        }

        $db = self::database(request: $request, modules: $modules, tables: $tables);
        $app = self::application(request: $request, db: $db);
        $router = Factory::getContainer()->get(SiteRouter::class);

        if ($request['languages'] ?? false) {
            self::filterLanguages(app: $app, router: $router);
        }

        // The page's request, as Joomla's own routing puts it: the address's query, then what the router reads in the
        // rest of it, in the input, and its menu item active. An address of index.php is the site's root to the router,
        // as the web server runs that file.
        $address = new Uri(self::HOST . preg_replace('~^/index\.php~', '/', $page));
        $values = $address->getQuery(true) + $router->parse($address);

        foreach ($values as $name => $value) {
            $app->getInput()->set($name, $value);
        }

        return new self(app: $app, router: $router, db: $db, page: $values);
    }

    /**
     * The database: Joomla's tables and the site's own rows.
     *
     * @param array<string, mixed> $request The request.
     * @param array<int, array<string, mixed>> $modules The site's modules.
     * @param array<string, array{string, list<array<string, mixed>>}> $tables The suite's own tables.
     */
    private static function database(array $request, array $modules, array $tables): DatabaseInterface
    {
        // What the shop says in MySQL's own words, in SQLite's: the tables, a table's columns, a HAVING with no GROUP BY.
        // Said as the statement is prepared, so a query keeps the values bound to it.
        $db = new class (['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']) extends SqliteDriver {
            protected function prepareStatement(string $query): StatementInterface
            {
                if ($query === 'SHOW TABLES') {
                    $query = "SELECT name FROM sqlite_master WHERE type = 'table'";
                } elseif (str_starts_with($query, 'SHOW COLUMNS FROM ')) {
                    $query = $this->columnNames(table: trim(substr($query, 18), '`'));
                } elseif (str_contains($query, 'HAVING') && !str_contains($query, 'GROUP BY')) {
                    $query = str_replace('HAVING', 'GROUP BY 1 HAVING', $query);
                }

                return parent::prepareStatement($query);
            }

            /**
             * The statement that answers a table's columns by their names alone, as MySQL's first column gives them.
             * They are read by PRAGMA table_info, which every SQLite has; pragma_table_info() needs 3.16.0.
             *
             * @param string $table The table's name.
             */
            private function columnNames(string $table): string
            {
                $names = $this->connection->query('PRAGMA table_info(' . $this->quote($table) . ')')->fetchAll(\PDO::FETCH_COLUMN, 1);

                return $names === []
                    ? 'SELECT name FROM sqlite_master WHERE 0'
                    : implode(' UNION ALL ', array_map(fn (string $name): string => 'SELECT ' . $this->quote($name) . ' AS name', $names));
            }
        };

        foreach (self::TABLES + array_map(static fn (array $one): string => $one[0], $tables) as $table => $columns) {
            $db->setQuery('CREATE TABLE ' . $db->quoteName('#__' . $table) . ' (' . $columns . ')')->execute();
        }

        $add = static function (string $table, array $row) use ($db): void {
            $row = (object) $row;
            $db->insertObject('#__' . $table, $row);
        };
        $extension = ['folder' => '', 'enabled' => 1, 'state' => 0, 'access' => 1, 'params' => '{}'];

        foreach (self::COMPONENTS as $element => $id) {
            $add('extensions', ['extension_id' => $id, 'type' => 'component', 'element' => $element, 'client_id' => 1] + $extension);
        }

        foreach (['en-GB' => 21, 'el-GR' => 22] as $element => $id) {
            $add('extensions', ['extension_id' => $id, 'type' => 'language', 'element' => $element, 'client_id' => 0, 'name' => $element] + $extension);
        }

        foreach (array_values(array_unique(array_column($modules, 'module'))) as $index => $element) {
            $add('extensions', ['extension_id' => 31 + $index, 'type' => 'module', 'element' => $element, 'client_id' => 0] + $extension);
        }

        foreach ($modules as $id => $one) {
            $add('modules', ['id' => $id, 'title' => 'Module ' . $id, 'module' => $one['module'], 'position' => 'top', 'content' => '', 'showtitle' => 0, 'params' => (string) json_encode($one['params']),
                'published' => $request['published'] ?? $one['published'] ?? 1, 'client_id' => 0, 'access' => $one['access'] ?? 1, 'language' => '*', 'ordering' => $id, 'publish_up' => $one['publish_up'] ?? null, 'publish_down' => $one['publish_down'] ?? null]);
            $add('modules_menu', ['moduleid' => $id, 'menuid' => $one['menuid']]);
        }

        foreach (array_intersect_key(self::MENU, array_flip($request['menu'] ?? array_keys(self::MENU))) as $id => [$alias, $link, $component, $home]) {
            $add('menu', ['id' => $id, 'menutype' => 'main', 'title' => $alias, 'alias' => $alias, 'note' => '', 'path' => $alias, 'link' => $link, 'type' => 'component', 'level' => 1, 'language' => '*',
                'browserNav' => 0, 'access' => 1, 'params' => '{}', 'home' => $home, 'img' => '', 'template_style_id' => 0, 'component_id' => $component, 'parent_id' => 1, 'published' => 1, 'client_id' => 0, 'lft' => $id]);
        }

        foreach ([1 => ['en-GB', 'en'], 2 => ['el-GR', 'el']] as $id => [$tag, $sef]) {
            $add('languages', ['lang_id' => $id, 'lang_code' => $tag, 'title' => $tag, 'title_native' => $tag, 'sef' => $sef, 'image' => '', 'sitename' => '', 'metadesc' => '', 'published' => 1, 'access' => 1, 'ordering' => $id]);
        }

        // A visitor is in the Public group, which sees the Public level and not the Special one.
        $add('viewlevels', ['id' => 1, 'title' => 'Public', 'ordering' => 0, 'rules' => '[1]']);
        $add('viewlevels', ['id' => 3, 'title' => 'Special', 'ordering' => 1, 'rules' => '[8]']);
        $add('usergroups', ['id' => 1, 'parent_id' => 0, 'lft' => 1, 'rgt' => 4, 'title' => 'Public']);
        $add('usergroups', ['id' => 8, 'parent_id' => 1, 'lft' => 2, 'rgt' => 3, 'title' => 'Special']);

        foreach ($tables as $table => [, $rows]) {
            foreach ($rows as $row) {
                $add($table, $row);
            }
        }

        return $db;
    }

    /**
     * Joomla's site application on that database, with a document to draw on.
     *
     * @param array<string, mixed> $request The request.
     * @param DatabaseInterface $db The database.
     */
    private static function application(array $request, DatabaseInterface $db): SiteApplication
    {
        $container = Factory::getContainer();
        $resources = new ReflectionProperty(Container::class, 'resources');
        $resources->setValue($container, [DatabaseInterface::class => new ContainerResource(
            $container,
            $db,
            ContainerResource::SHARE | ContainerResource::PROTECT,
        )] + $resources->getValue($container));
        $container->alias('session', 'session.cli')
            ->alias('JSession', 'session.cli')
            ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
            ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
        $app = $container->get(SiteApplication::class);
        Factory::$application = $app;
        $app->set('sef', (int) ($request['sef'] ?? 1));
        // What the shop keeps between requests stays in the request's own folder, never in the docroot's cache.
        $app->set('cache_path', (string) $request['logs']);
        $app->set('log_path', (string) $request['logs']);
        Components::set(array_combine(array_keys(self::COMPONENTS), array_map(static fn (string $option): ComponentRecord => new ComponentRecord(
            ['id' => self::COMPONENTS[$option], 'option' => $option, 'enabled' => 1, 'params' => '{"site":"en-GB"}'],
        ), array_keys(self::COMPONENTS))));
        $app->loadIdentity(new User());
        $app->loadLanguage();
        $app->loadDocument();
        SiteTemplate::pin(app: $app, db: $db);

        return $app;
    }

    /**
     * Joomla's own language filter, its rules on the site's router as it puts them there.
     *
     * @param SiteApplication $app The application.
     * @param SiteRouter $router The site's router.
     */
    private static function filterLanguages(SiteApplication $app, SiteRouter $router): void
    {
        $app->setLanguageFilter(true);
        $filter = new \Joomla\Plugin\System\LanguageFilter\Extension\LanguageFilter(
            ['params' => new Registry()],
            $app,
            Factory::getContainer()->get(\Joomla\CMS\Language\LanguageFactoryInterface::class),
        );
        (new ReflectionProperty($filter, 'current_lang'))->setValue($filter, 'en-GB');
        $filter->setSiteRouter($router);
        $filter->onAfterInitialise(new \Joomla\CMS\Event\Application\AfterInitialiseEvent('onAfterInitialise', ['subject' => $app]));
        $router->detachRule('parse', [$filter, 'setLanguageApplicationState'], Router::PROCESS_BEFORE);
    }
}

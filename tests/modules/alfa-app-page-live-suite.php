<?php

/**
 * THE PRODUCT PAGE WITH THE SHOP'S MODULES ON IT: ONE PAGE ID, THE SHARED CLASS ON EVERY ROOT, NO ID TWICE.
 *
 * The component's wrapper is <div id="alfa-app" class="alfa-app ...">: the id names the component's page once, the
 * class is the shared scope, carried by every module that draws the shop's parts. This suite puts two catalogue
 * modules (one with two tabs, one with one), two cart modules and two search modules on every page of the site, in a
 * position the template draws, opens the page of a product of the run's own as a visitor who is not logged in, and reads
 * what the visitor gets: the whole page, drawn by the site's own application, router, template and modules, in a
 * process of its own. It all runs on a run of the suite's own tables (harness IsolatedRun, word zapppage): the shop's
 * configuration and catalogue with their rows, the site's menus and modules with theirs (shopTables()), Joomla's other
 * tables empty. The six modules are this run's own rows there, dropped with the run; nothing of the shop's is written.
 *
 *   [AP1] ★ the page carries the id alfa-app exactly once: the component's wrapper, with the class alfa-app and the
 *         product page's view.
 *   [AP2] ★ the six modules are on the page, each root by its own class, and every root of the shop's modules on the
 *         page (this run's and the site's own: catalogue, cart, filters, search) carries the class alfa-app.
 *   [AP3] ★ no id repeats anywhere in the page.
 *   [AP4] every label's for, and every aria-controls, aria-labelledby and aria-describedby, inside the shop's class
 *         names an id the page has.
 *   [AP5] the page answered 200 and logged no PHP error, from a process on the run's tables (IsolatedRun::adoption()).
 *   [T1]  every table of the shop's holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile and those another writer added (harness BackgroundTables); no statement of the
 *         run, in any of its processes, named a table outside its prefix (IsolatedRun::refused()); no row of the run's
 *         tables changed outside this process's copies (ProcessSeam::untouched()).
 *
 * The position: --position=<name>, else the position of the site's published cart module, else the position most
 * modules shown on every page use. The product: one of the run's own, published, public, in a published category of
 * the run's own (harness OwnCatalogue), named in every language, in this process's copies of the run's catalogue
 * tables (harness ProcessSeam), the work sealed after it: a statement that would reach a table no copy holds is
 * refused and named. The page process adopts the run (IsolatedRun::adopt()) and the copies (ProcessSeam::adopt()),
 * so the site draws the run's product, and no shop product is read for it. Its page is opened at the component's
 * address; every redirect is followed as a browser follows it, up to five: the language's prefix, the address the
 * router writes.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/alfa-app-page-live-suite.php [--position=<name>]
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since      2.3.0
 */

PHP_SAPI === 'cli' or exit;

const AP_MARK = '@@ALFA-APP-PAGE@@';

// THE PAGE PROCESS: one storefront page, as index.php runs it, for a visitor who is not logged in. It sets the request
// a web server hands PHP for a GET of the address below the site's root, runs Joomla's site application whole, and
// prints after AP_MARK the status, the redirect's address, the body and the PHP errors logged.
if (($argv[1] ?? '') === '--page') {
    [, , $site, $target] = $argv + [null, null, '', ''];
    $parts = parse_url((string) $site) ?: [];
    $base = rtrim((string) ($parts['path'] ?? ''), '/');
    [$path, $query] = array_pad(explode('?', (string) $target, 2), 2, '');
    $cwd = (string) getcwd();

    $_SERVER['HTTP_HOST'] = (string) ($parts['host'] ?? 'localhost');
    $_SERVER['SERVER_NAME'] = (string) ($parts['host'] ?? 'localhost');
    $_SERVER['SERVER_PORT'] = ($parts['scheme'] ?? 'https') === 'https' ? '443' : '80';
    $_SERVER['HTTPS'] = ($parts['scheme'] ?? 'https') === 'https' ? 'on' : 'off';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $base . '/' . $target;
    $_SERVER['SCRIPT_NAME'] = $base . '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $cwd . '/index.php';
    $_SERVER['PHP_SELF'] = $base . '/' . $path;
    $_SERVER['QUERY_STRING'] = $query;
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'alfa-app-page-live-suite';
    parse_str($query, $_GET);
    $_POST = [];
    $_REQUEST = $_GET;

    \define('_JEXEC', 1);
    \define('JPATH_BASE', $cwd);
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', JPATH_ADMINISTRATOR . '/components/com_alfa/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', JPATH_SITE . '/components/com_alfa/src');
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
    // The suite's run, which this process inherits, before anything reads the database (harness IsolatedRun).
    IsolatedRun::adopt();
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
    CliSessionRow::watch();

    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    $errorLog = JPATH_ROOT . '/tmp/alfa-app-page-' . bin2hex(random_bytes(6)) . '.log';
    ini_set('log_errors', '1');
    ini_set('error_log', $errorLog);

    $container = \Joomla\CMS\Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    $container->get('config')->set('live_site', (string) $site);
    // The suite's copies, the run's product in them, before the application reads anything.
    ProcessSeam::adopt($container->get('DatabaseDriver'));

    $app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
    \Joomla\CMS\Factory::$application = $app;
    $app->loadIdentity(new \Joomla\CMS\User\User(0));
    $app->createExtensionNamespaceMap();

    $level = ob_get_level();
    ob_start();

    register_shutdown_function(static function () use ($app, $level, $errorLog): void {
        $body = '';

        while (ob_get_level() > $level) {
            $body = (string) ob_get_clean() . $body;
        }

        $headers = [];

        foreach ($app->getHeaders() as $header) {
            $headers[strtolower((string) $header['name'])] = (string) $header['value'];
        }

        $logged = is_file($errorLog) ? (string) file_get_contents($errorLog) : '';
        is_file($errorLog) && unlink($errorLog);
        $error = error_get_last();

        echo "\n" . AP_MARK . json_encode([
            'status' => (int) ($headers['status'] ?? 200),
            'location' => $headers['location'] ?? null,
            'body' => base64_encode($body),
            'fatal' => \in_array($error['type'] ?? 0, [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true) ? (string) strtok((string) $error['message'], "\n") : '',
            'log' => $logged,
            'isolated' => IsolatedRun::adoption(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    });

    $app->execute();

    exit(0);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', (string) getcwd());

if (!is_file(JPATH_BASE . '/includes/defines.php')) {
    fwrite(STDERR, "Run from the site's root.\n");
    exit(2);
}

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
// The component's classes, as Joomla's namespace map names them: this process makes no application to load it, and
// the copies (ProcessSeam) read the runner's names.
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', JPATH_ADMINISTRATOR . '/components/com_alfa/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', JPATH_SITE . '/components/com_alfa/src');
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';

// The run, before anything reads the database: the shop's configuration and catalogue under a prefix of its own with
// their rows, the site's menus and modules with theirs (the page is the site's page), Joomla's other tables empty
// (harness IsolatedRun); the page process adopts it. The shop's tables are read once more, on a connection of their
// own under the site's prefix, for [T1].
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zapppage', settings: []);
$isolated->heldOrders();
$isolated->shopTables(['menu', 'menu_types', 'modules', 'modules_menu']);
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();
CliSessionRow::watch();

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

foreach (['mod_alfa_catalog', 'mod_alfa_cart', 'mod_alfa_search'] as $module) {
    if (!is_file(JPATH_SITE . '/modules/' . $module . '/' . $module . '.xml')) {
        fwrite(STDERR, "{$module} is not installed on this site.\n");
        exit(2);
    }
}

$options = getopt('', ['position:']);
$db = Factory::getContainer()->get(DatabaseInterface::class);
$config = Factory::getContainer()->get('config');
$live = rtrim(trim((string) $config->get('live_site')), '/');
$site = ($live !== '' ? $live : 'https://alfa.demosites.gr') . '/';
$run = bin2hex(random_bytes(4));
$pass = 0;
$fail = 0;

/**
 * One check: what is got against what is wanted.
 *
 * @param string $what What the check proves.
 * @param mixed $got What the page says.
 * @param mixed $want What it must say.
 *
 * @return void
 */
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

/**
 * An address on the site (a full address, or a path from the domain's root as a link or a redirect gives it) as the
 * address below the site's root the page process takes.
 *
 * @param string $site The site's root address.
 * @param string $address The address.
 *
 * @return string The address below the site's root, its query kept.
 */
function target_of(string $site, string $address): string
{
    $path = (string) parse_url($address, PHP_URL_PATH);
    $query = (string) parse_url($address, PHP_URL_QUERY);
    $basePath = rtrim((string) parse_url($site, PHP_URL_PATH), '/');

    if ($basePath !== '' && str_starts_with($path, $basePath)) {
        $path = substr($path, \strlen($basePath));
    }

    return ltrim($path, '/') . ($query !== '' ? '?' . $query : '');
}

/**
 * One storefront page, read in a process of its own (the page process above), its redirects followed as a browser
 * follows them, up to five (on a site with a language filter the component's address takes three: the language's
 * prefix, the slash after it, the address the router writes).
 *
 * @param string $site The site's root address.
 * @param string $target The address below the root.
 *
 * @return array{status: int, location: ?string, body: string, fatal: string, log: string}|null The answer, null when
 *         the process did not answer.
 */
function page(string $site, string $target): ?array
{
    $answer = null;

    for ($hop = 0; $hop <= 5; $hop++) {
        $process = proc_open([PHP_BINARY, __FILE__, '--page', $site, $target], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, JPATH_BASE);

        if (!\is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $at = strrpos($output, AP_MARK);
        $answer = $at === false ? null : json_decode(trim(substr($output, $at + \strlen(AP_MARK))), true);

        if (!\is_array($answer)) {
            echo '  note the page process did not answer: ', trim(substr($output, 0, 1500)), "\n";

            return null;
        }

        $answer['body'] = (string) base64_decode((string) $answer['body']);
        $location = (string) ($answer['location'] ?? '');

        if ($answer['status'] < 300 || $answer['status'] >= 400 || $location === '') {
            return $answer;
        }

        // The redirect's address, below the site's root; one that leads back to the same address ends the walk.
        $next = target_of($site, $location);

        if ($next === $target) {
            return $answer;
        }

        $target = $next;
    }

    return $answer;
}

/**
 * A page's markup as a document to query.
 *
 * @param string $html The page.
 *
 * @return DOMXPath The document's query.
 */
function document_of(string $html): DOMXPath
{
    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/** An XPath test for one class in an element's class list. */
$class = static fn (string $name): string => "contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')";

// The position the six modules go to.
$position = (string) ($options['position'] ?? '');

if ($position === '') {
    $position = (string) $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName('position'))
            ->from($db->quoteName('#__modules'))
            ->where([$db->quoteName('client_id') . ' = 0', $db->quoteName('published') . ' = 1', $db->quoteName('module') . ' = ' . $db->quote('mod_alfa_cart'), $db->quoteName('position') . ' <> ' . $db->quote('')])
            ->order($db->quoteName('id')),
        0,
        1,
    )->loadResult();
}

if ($position === '') {
    $position = (string) $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName('m.position'))
            ->from($db->quoteName('#__modules', 'm'))
            ->join('INNER', $db->quoteName('#__modules_menu', 'mm'), $db->quoteName('mm.moduleid') . ' = ' . $db->quoteName('m.id') . ' AND ' . $db->quoteName('mm.menuid') . ' = 0')
            ->where([$db->quoteName('m.client_id') . ' = 0', $db->quoteName('m.published') . ' = 1', $db->quoteName('m.position') . ' <> ' . $db->quote('')])
            ->group($db->quoteName('m.position'))
            ->order('COUNT(*) DESC'),
        0,
        1,
    )->loadResult();
}

if ($position === '') {
    fwrite(STDERR, "No position found that the site shows on every page: give one as --position=<name>.\n");
    exit(2);
}

// Every table of the shop's, its row count on a connection of the census's own under the site's prefix, before the
// run's first row (BackgroundTables).
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();

// The six modules of this run, on every page.
$modules = [
    'catalog-two-tabs' => ['mod_alfa_catalog', ['tabs' => [['kind' => 'products', 'limit' => 4], ['kind' => 'categories', 'cat_limit' => 4]], 'owncache' => 0]],
    'catalog-one-tab' => ['mod_alfa_catalog', ['tabs' => [['kind' => 'products', 'limit' => 4]], 'owncache' => 0]],
    'cart-one' => ['mod_alfa_cart', []],
    'cart-two' => ['mod_alfa_cart', []],
    'search-one' => ['mod_alfa_search', []],
    'search-two' => ['mod_alfa_search', []],
];
$ids = [];

try {
    // The six modules, rows of the run's own tables, dropped with the run.
    foreach ($modules as $name => [$module, $params]) {
        $row = (object) [
            'title' => 'alfa-app suite ' . $run . ' ' . $name,
            'note' => 'alfa-app-page-live-suite, dropped with the run',
            'content' => '',
            'ordering' => 99,
            'position' => $position,
            'published' => 1,
            'module' => $module,
            'access' => 1,
            'showtitle' => 0,
            'params' => json_encode((object) $params),
            'client_id' => 0,
            'language' => '*',
        ];
        $db->insertObject('#__modules', $row, 'id');
        $ids[$name] = (int) $row->id;
        $db->setQuery(
            $db->getQuery(true)
                ->insert($db->quoteName('#__modules_menu'))
                ->columns([$db->quoteName('moduleid'), $db->quoteName('menuid')])
                ->values(':moduleid, 0')
                ->bind(':moduleid', $ids[$name], ParameterType::INTEGER),
        )->execute();
    }

    // The run's product, in this process's copies of the run's catalogue: a published category of the run's own and
    // the product in it, named in every language (the name tables are listed before their copies are made). The page
    // process adopts them. The work is sealed from here.
    $now = gmdate('Y-m-d H:i:s');
    $itemNames = ProcessSeam::languageTables($db, 'alfa_items');
    $shelf = OwnCatalogue::category($db, name: 'alfa-app page shelf ' . $run);
    ProcessSeam::engage($db, 'alfa_items', 'alfa_items_categories', ...array_keys($itemNames));
    $product = ProcessSeam::insert('alfa_items', ['id_category_default' => $shelf, 'state' => 1, 'manage_stock' => 0, 'modified' => $now, 'created' => $now]);

    foreach ($itemNames as $table => $columns) {
        ProcessSeam::link($table, ['id_item' => $product, 'name' => 'alfa-app page product ' . $run] + (\in_array('alias', $columns, true) ? ['alias' => 'alfa-app-page-product-' . $run] : []));
    }

    ProcessSeam::link('alfa_items_categories', ['item_id' => $product, 'category_id' => $shelf]);
    echo "fixture ids: alfa_categories={$shelf} alfa_items={$product} (in this process's copies)\n";
    ProcessSeam::seal();

    // The product's page, with this run's mark in its query, so a page cache serves no copy drawn before the six
    // modules were there.
    $answer = page($site, 'index.php?option=com_alfa&view=item&id=' . $product . '&alfaapp=' . $run);
} finally {
    $shown = $ids;
    ProcessSeam::unseal();
}

$touched = ProcessSeam::untouched();

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);

if ($answer === null) {
    $check('[AP5] the product page answered', false, true);
} else {
    $check('[AP5] the product page answered 200 and logged no PHP error, from a process on the run\'s tables', [$answer['status'], $answer['fatal'], trim($answer['log']), $answer['isolated'] ?? null], [200, '', '', IsolatedRun::adoption()]);

    $x = document_of($answer['body']);

    // [AP1] The page's id.
    $wrappers = $x->query('//*[@id="alfa-app"]');
    $wrapper = $wrappers->item(0);
    $check('[AP1] ★ the id alfa-app is on the page exactly once', $wrappers->length, 1);
    $check(
        '[AP1] ★ it is the component\'s wrapper: the class alfa-app, the product page\'s view',
        $wrapper instanceof DOMElement ? [\in_array('alfa-app', preg_split('/\s+/', $wrapper->getAttribute('class')), true), $wrapper->getAttribute('data-view')] : null,
        [true, 'item'],
    );

    // [AP2] The modules' roots.
    $own = [];

    foreach ($shown as $name => $id) {
        $root = str_starts_with($name, 'catalog') ? 'mod-alfa-catalog-' . $id : (str_starts_with($name, 'cart') ? 'mod-alfa-cart-' . $id : 'alfasearch-wrapper-' . $id);
        $found = $x->query('//*[' . $class($root) . ']');
        $own[$name] = $found->length === 1 && $found->item(0) instanceof DOMElement && \in_array('alfa-app', preg_split('/\s+/', $found->item(0)->getAttribute('class')), true);
    }

    $check('[AP2] ★ the six modules are on the page, each root once and carrying alfa-app (position ' . $position . ')', $own, array_fill_keys(array_keys($modules), true));

    $without = [];

    foreach (['mod-alfa-catalog', 'mod-alfa-cart', 'mod-alfa-filters-wrapper', 'alfasearch-wrapper'] as $root) {
        foreach ($x->query('//*[' . $class($root) . ' and not(' . $class('alfa-app') . ')]') as $element) {
            $without[] = $root . ': ' . ($element instanceof DOMElement ? $element->getAttribute('class') : '');
        }
    }

    $check('[AP2] ★ every root of the shop\'s modules on the page carries alfa-app', $without, []);

    // [AP3] No id twice.
    $seen = [];

    foreach ($x->query('//*[@id]') as $element) {
        if ($element instanceof DOMElement) {
            $seen[$element->getAttribute('id')] = ($seen[$element->getAttribute('id')] ?? 0) + 1;
        }
    }

    $check('[AP3] the page has ids to compare', \count($seen) > 10, true);
    $check('[AP3] ★ no id repeats in the page', array_filter($seen, static fn (int $times): bool => $times > 1), []);

    // [AP4] The pairs inside the shop's class.
    $broken = [];

    foreach ($x->query('//*[' . $class('alfa-app') . ']//*[@for or @aria-controls or @aria-labelledby or @aria-describedby]') as $element) {
        if (!$element instanceof DOMElement) {
            continue;
        }

        foreach (['for', 'aria-controls', 'aria-labelledby', 'aria-describedby'] as $attribute) {
            foreach (preg_split('/\s+/', trim($element->getAttribute($attribute)), -1, PREG_SPLIT_NO_EMPTY) as $named) {
                if (!isset($seen[$named])) {
                    $broken[] = $attribute . '=' . $named;
                }
            }
        }
    }

    $check('[AP4] every for and aria reference inside the shop\'s class names an id the page has', array_values(array_unique($broken)), []);
}

// [T1] Every table of the shop's holds the rows it held, and nothing of the run reached one.
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'],
    [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] ★ no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);
$check('[T1] no row of the run\'s tables changed outside this process\'s copies', $touched, []);

echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";

exit($fail ? 1 : 0);

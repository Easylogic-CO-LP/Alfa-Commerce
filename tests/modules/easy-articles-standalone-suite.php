<?php

/**
 * EASY ARTICLES NEEDS NOTHING OF ALFA COMMERCE.
 *
 * The owner's ruling of 9 Dec: Easy Articles is an extension of its own and must not depend on Alfa Commerce. Three of
 * its files had come to use two helpers of com_alfa (a check that the application serves a web request, and a maker of
 * models), so on a site without Alfa Commerce the module stopped with "Class not found" on every page it was on and on
 * its edit screen. It now asks Joomla itself: the web application for the document's asset manager, the input and the
 * session, and com_content's MVC factory for the Articles model.
 *
 *   [EA1] ★ no file of the module names Alfa\ or com_alfa: its code, layouts, templates, scripts, styles, manifest and
 *         language files, each read where Joomla puts it by the module's manifest (on a site its media in
 *         media/mod_easy_articles and its language in language/<tag>), none of them missing.
 *   [EA2] ★ with Alfa Commerce absent (Joomla lists no com_alfa, and every Alfa\ class is refused as on a site without
 *         it), Joomla boots the module through its own service provider on an article page, and its dispatcher runs to
 *         its end: the article read is recorded in the visitor's session, the module with nothing to list draws
 *         nothing, and no Alfa class is asked for.
 *   [EA3] ★ its listing model is com_content's Articles model, made by com_content's MVC factory, in the state the
 *         module sets (published, visible to the visitor, no tags).
 *   [EA4] ★ its assets go to the document's web asset manager: its style and script, and the rule of a colour chosen.
 *   [EA5] its card look editor loads its own style and script the same way, and draws.
 *   [EA6] off a web request (a command-line application) the module stops with the error that says so.
 *   [EA7] ★ its two error lines (articles and subcategories it could not read) land in its own log file,
 *         mod_easy_articles.php: the module registers its own category before it writes, with nothing else registering
 *         it.
 *
 * Joomla's site application, with a database that holds nothing: the module and com_content load from the docroot.
 *
 *   php tests/modules/easy-articles-standalone-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/easy-articles-standalone-suite.php
 *
 * In repository mode the docroot's modules/mod_easy_articles must be this copy (a link to this copy's module), and its
 * media/mod_easy_articles a link to the module's media folder, since Joomla reads the module and its assets from there.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$module = $installed ? $docroot . '/modules/mod_easy_articles' : $component . '/modules/mod_easy_articles';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($module . '/mod_easy_articles.xml')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no Easy Articles: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!$installed && (realpath($docroot . '/modules/mod_easy_articles') !== realpath($module)
    || realpath($docroot . '/media/mod_easy_articles') !== realpath($module . '/media'))) {
    fwrite(STDERR, "The docroot's modules/mod_easy_articles and media/mod_easy_articles are not this copy's: link them to this copy's module and its media folder, or run the installed copy.\n");
    exit(2);
}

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

echo "Easy Articles needs nothing of Alfa Commerce\n" . str_repeat('=', 70) . "\n";

// EA1
echo "EA1 no file of the module names Alfa Commerce\n";
// The module's files, where Joomla puts them by its manifest: its folders and the manifest in modules/, its media in
// media/<destination>, its language in the site's language/<tag>; in this repository all are in the module's folder.
$manifest = simplexml_load_file($module . '/mod_easy_articles.xml');
$places = [$module . '/mod_easy_articles.xml'];

foreach ($manifest->files->children() as $part) {
    $places[] = $module . '/' . $part;
}

foreach ($manifest->media->children() as $part) {
    $places[] = ($installed ? $docroot . '/media/' . $manifest->media['destination'] : $module . '/' . $manifest->media['folder']) . '/' . $part;
}

foreach ($manifest->languages->children() as $part) {
    $places[] = $installed ? $docroot . '/language/' . $part['tag'] . '/' . basename((string) $part) : $module . '/' . $manifest->languages['folder'] . '/' . $part;
}

// On a site, the module's words in every other language installed there are its files too.
foreach ($installed ? (glob($docroot . '/language/*/mod_easy_articles*.ini') ?: []) : [] as $more) {
    $places[] = $more;
}

$files = 0;
$named = [];
$absent = [];
$short = static fn (string $path): string => str_starts_with($path, $docroot . '/') ? substr($path, \strlen($docroot) + 1)
    : (str_starts_with($path, $component . '/') ? substr($path, \strlen($component) + 1) : $path);

foreach (array_unique($places) as $place) {
    $found = is_dir($place) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($place, FilesystemIterator::SKIP_DOTS)) : (is_file($place) ? [new SplFileInfo($place)] : []);

    if ($found === []) {
        $absent[] = $short($place);

        continue;
    }

    foreach ($found as $file) {
        if (!$file->isFile() || preg_match('/\.(gz|png|jpe?g|gif|webp|svg|woff2?)$/', $file->getFilename()) === 1) {
            continue;
        }

        $files++;
        $text = (string) file_get_contents($file->getPathname());

        if (preg_match_all('/Alfa\\\\|com_alfa/', $text, $alfa) > 0) {
            $named[$short($file->getPathname())] = \count($alfa[0]);
        }
    }
}

$check('[EA1] the module\'s files are read where Joomla puts them: its code, layouts, templates, manifest, media and language (' . $files . ' files)', [$absent, $files > 20], [[], true]);
$check('[EA1] ★ none names Alfa\\ or com_alfa', $named, []);

// The site's configuration as this run names it: a database no one listens on, so nothing reaches one.
final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'easy_articles_suite';
    public $password = '';
    public $db = 'easy_articles_suite';
    public $dbprefix = 'x_';
    public $secret = 'easy-articles-suite';
    public $live_site = '';
    public $debug = false;
    public $session_handler = 'none';
    public $lifetime = 15;
    public $offset = 'UTC';
    public $caching = 0;
    public $cache_handler = 'file';
    public $error_reporting = 'default';
    public $sitename = 'Site';
}

// A web request for an article's page: the "recently read" record is made there.
$_SERVER['HTTP_HOST'] = 'site.example';
$_SERVER['REQUEST_URI'] = '/index.php?option=com_content&view=article&id=7';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_GET = $_REQUEST = ['option' => 'com_content', 'view' => 'article', 'id' => '7'];

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot);
require $docroot . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';
require_once \dirname(__DIR__) . '/harness/Components.php';

// Alfa Commerce absent: every class of it is refused, as on a site where none is installed, and each one asked for is
// written down. Joomla's own loader would find the docroot's com_alfa; this one stands before it.
$askedAlfa = [];
spl_autoload_register(static function (string $class) use (&$askedAlfa): void {
    if (str_starts_with($class, 'Alfa\\')) {
        $askedAlfa[] = $class;

        throw new Error('Class "' . $class . '" not found: Alfa Commerce is not on this site.');
    }
}, true, true);
\JLoader::registerNamespace('Easy\\Module\\EasyArticles\\Site', $module . '/src');

use Easy\Module\EasyArticles\Site\Dispatcher\Dispatcher as EasyArticlesDispatcher;
use Easy\Module\EasyArticles\Site\Field\CardlookField;
use Easy\Module\EasyArticles\Site\Helper\EasyArticlesHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\Component\Content\Site\Model\ArticlesModel;

/**
 * A site's database that holds nothing: every read answers no rows, every write is taken; set to fail, every read of
 * the articles and the categories fails.
 */
final class EasyArticlesSuiteDatabase extends \Joomla\Database\Mysqli\MysqliDriver
{
    public static bool $fails = false;

    public function connect()
    {
    }

    public function connected()
    {
        return true;
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        $this->sql = $query;

        return $this;
    }

    public function execute()
    {
        return true;
    }

    public function getVersion()
    {
        return '8.0.0';
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        self::$fails && preg_match('/#__(?:content|categories)\b/', (string) $this->sql) === 1 && throw new Error('The read failed.');

        return [];
    }

    public function loadObject($class = \stdClass::class)
    {
        return null;
    }

    public function loadAssocList($key = null, $column = null)
    {
        return [];
    }

    public function loadAssoc()
    {
        return null;
    }

    public function loadColumn($offset = 0)
    {
        self::$fails && preg_match('/#__(?:content|categories)\b/', (string) $this->sql) === 1 && throw new Error('The read failed.');

        return [];
    }

    public function loadResult()
    {
        return null;
    }

    public function loadRow()
    {
        return null;
    }

    public function loadRowList($index = null)
    {
        return [];
    }
}

$container = Factory::getContainer();
// Joomla's database service is protected from being set again: the stand-in takes its place in the container's map.
$resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
$resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
    $container,
    new EasyArticlesSuiteDatabase(['host' => '127.0.0.1:1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => 'x_']),
    \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
)] + $resources->getValue($container));
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
// The extensions' namespaces, as Joomla maps them when it serves a request (com_content's among them).
$app->createExtensionNamespaceMap();
// The components Joomla reads from the database: com_content, and no com_alfa.
Components::set(['com_content' => new ComponentRecord(['id' => 22, 'option' => 'com_content', 'enabled' => 1, 'params' => '{}'])]);
$app->loadLanguage();
$app->loadDocument();
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

// EA2
echo "EA2 the module boots and runs with Alfa Commerce absent\n";
$check('[EA2] Alfa Commerce is absent: Joomla lists no com_alfa, and an Alfa class cannot load', [
    ComponentHelper::isInstalled('com_alfa'),
    (static function (): string {
        try {
            class_exists('Alfa\\Component\\Alfa\\Administrator\\Helper\\WebApp');

            return 'loaded';
        } catch (Error) {
            return 'refused';
        }
    })(),
], [0, 'refused']);
$askedAlfa = [];
$instance = (object) ['id' => 5, 'title' => 'Articles', 'module' => 'mod_easy_articles', 'position' => 'sidebar-right', 'content' => '', 'showtitle' => 1, 'params' => '{}', 'menuid' => 0, 'style' => 'none'];
$booted = null;
$drawn = null;

try {
    $dispatcher = $app->bootModule('mod_easy_articles', 'site')->getDispatcher($instance, $app);
    $booted = get_class($dispatcher);
    ob_start();
    $dispatcher->dispatch();
    $drawn = ob_get_clean();
} catch (Throwable $e) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $booted ??= 'failed';
    $drawn = $e::class . ': ' . $e->getMessage();
}

$check('[EA2] ★ Joomla boots the module through its own service provider: its dispatcher', $booted, EasyArticlesDispatcher::class);
$check('[EA2] ★ the dispatcher runs to its end; with nothing to list it draws nothing', $drawn, '');
$check('[EA2] ★ the article on screen is recorded in the visitor\'s session', $app->getSession()->get(EasyArticlesHelper::READ_SESSION_KEY), [7]);
$check('[EA2] ★ no Alfa class was asked for', $askedAlfa, []);

// EA3
echo "EA3 the listing model is com_content's own\n";
$model = null;

try {
    $model = (new ReflectionMethod(EasyArticlesHelper::class, 'createModel'))->invoke(null);
} catch (Throwable $e) {
    $model = $e::class . ': ' . $e->getMessage();
}

$check('[EA3] ★ com_content\'s Articles model, made by its MVC factory', \is_object($model) ? $model::class : $model, ArticlesModel::class);
$check('[EA3] in the state the module sets: published, visible to the visitor, no tags', $model instanceof ArticlesModel
    ? [$model->getState('filter.published'), $model->getState('filter.access'), $model->getState('load_tags')]
    : null, [1, true, false]);

// EA4
$askedAlfa = [];
echo "EA4 the assets go to the document's web asset manager\n";
$wa = $app->getDocument()->getWebAssetManager();
$assets = null;

try {
    $instance->params = json_encode(['style_accent' => '#123456']);
    $runner = $app->bootModule('mod_easy_articles', 'site')->getDispatcher($instance, $app);
    // One tab to show, as dispatch() resolves it before it registers the assets.
    (new ReflectionProperty($runner, 'groups'))->setValue($runner, [['key' => 'tab0', 'label' => 'Articles', 'items' => [], 'lazy' => false, 'first' => true, 'link' => '', 'look' => []]]);
    (new ReflectionMethod($runner, 'registerAssets'))->invoke($runner, new \Joomla\Registry\Registry($instance->params), 5);
    $inline = array_map(static fn ($asset): string => (string) $asset->getOption('content'), array_filter($wa->getAssets('style', true), static fn ($asset): bool => (bool) $asset->getOption('inline')));
    $assets = [
        $wa->isAssetActive('style', 'mod_easy_articles.articles'),
        $wa->isAssetActive('script', 'mod_easy_articles.articles'),
        (bool) array_filter($inline, static fn (string $css): bool => str_contains($css, '.mod-easy-articles-5{--mod-easy-articles-accent:#123456;}')),
    ];
} catch (Throwable $e) {
    $assets = $e::class . ': ' . $e->getMessage();
}

$check('[EA4] ★ its style and script are used, and a colour chosen is written for the module', $assets, [true, true, true]);
$check('[EA4] and no Alfa class was asked for', $askedAlfa, []);

// EA5
$askedAlfa = [];
echo "EA5 the card look editor loads its own assets\n";
$editor = null;

try {
    $html = CardlookField::editor('jform_params_card', 'jform[params][card]', '', 'module', ['display']);
    $editor = [$html !== '', $wa->isAssetActive('style', 'mod_easy_articles.look-editor'), $wa->isAssetActive('script', 'mod_easy_articles.look-editor')];
} catch (Throwable $e) {
    $editor = $e::class . ': ' . $e->getMessage();
}

$check('[EA5] the editor draws, with its own style and script', $editor, [true, true, true]);
$check('[EA5] and no Alfa class was asked for', $askedAlfa, []);

// EA6
echo "EA6 off a web request the module says why it stops\n";
$console = (new ReflectionClass(\Joomla\CMS\Application\ConsoleApplication::class))->newInstanceWithoutConstructor();

try {
    EasyArticlesHelper::webApplication($console);
    $stopped = 'went on';
} catch (LogicException $e) {
    $stopped = $e->getMessage();
}

$check('[EA6] a command-line application: an error that says the module runs while a web request is served', $stopped, 'This runs while a web request is served; the application is ' . \Joomla\CMS\Application\ConsoleApplication::class . '.');
$check('[EA6] the site\'s application is one', EasyArticlesHelper::webApplication($app) === $app, true);

// EA7
$askedAlfa = [];
echo "EA7 its error lines land in its own log file\n";
// The run's own log folder, a log with nothing registered, subcategories included, and the reads of the articles and
// the categories failing. com_content
// keeps a refusal of the database to itself (its list model takes a RuntimeException), so the module's line there is
// for any other failure: the stand-in fails with an Error.
$logs = sys_get_temp_dir() . '/easy-articles-logs-' . bin2hex(random_bytes(4));
mkdir($logs);
$app->set('log_path', $logs);
// Joomla's logger made again, on the run's folder: what Log::setInstance(null) does, whose docblock takes a Log alone.
(new ReflectionProperty(\Joomla\CMS\Log\Log::class, 'instance'))->setValue(null, null);
Components::set(['com_content' => new ComponentRecord(['id' => 22, 'option' => 'com_content', 'enabled' => 1, 'params' => '{"show_subcategory_content":1}'])]);
EasyArticlesSuiteDatabase::$fails = true;

try {
    $listed = EasyArticlesHelper::getItems([5], EasyArticlesHelper::SOURCE_ARTICLES, 3, 'latest');
} catch (Throwable $e) {
    $listed = $e::class . ': ' . $e->getMessage();
}

EasyArticlesSuiteDatabase::$fails = false;
$written = is_file($logs . '/mod_easy_articles.php') ? (string) file_get_contents($logs . '/mod_easy_articles.php') : '';
$check('[EA7] ★ both lines are in mod_easy_articles.php, and the tab lists nothing', [
    str_contains($written, 'mod_easy_articles could not read subcategories: The read failed.'),
    str_contains($written, 'mod_easy_articles could not read articles: The read failed.'),
    $listed,
], [true, true, []]);
$check('[EA7] and no Alfa class was asked for', $askedAlfa, []);

if (is_file($logs . '/mod_easy_articles.php')) {
    unlink($logs . '/mod_easy_articles.php');
}

rmdir($logs);

echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";
exit($fail ? 1 : 0);

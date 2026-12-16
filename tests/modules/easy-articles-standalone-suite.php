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
 *   [EA8] ★ its list of screens is its own: a module that holds none writes the rules, the slider's settings and the
 *         markup it wrote before there was a list, to the byte, and so does one that holds the same two in another
 *         order under other names; another width keeps what was set for the screen; an emptied list is no other
 *         screens; a From screen follows All screens and may have more columns and cards; a row that cannot be used
 *         is left out; two modules of different lists name their own rules alone; the dispatcher puts the rules on
 *         the page; the form draws the list and gives a new row its key. No Alfa class is asked for.
 *   [EA9] ★ the help of the Custom CSS is true, in headless Chrome: a rule of the form it shows, for the card or a part
 *         of it, shows over whatever the card settings set; and every card setting still shows over the module's
 *         stylesheet, on every screen, as if it were written on the card itself.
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

require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
ThisCopy::orRefuse(docroot: $docroot, parts: ['module:mod_easy_articles']);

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
use Easy\Module\EasyArticles\Site\Helper\CardLook;
use Easy\Module\EasyArticles\Site\Helper\EasyArticlesHelper;
use Easy\Module\EasyArticles\Site\Helper\Screens;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\User;
use Joomla\Component\Content\Site\Model\ArticlesModel;
use Joomla\Registry\Registry;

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

    public function getIterator($column = null, $class = \stdClass::class)
    {
        // An iterator over no result.
        return new class () extends \Joomla\Database\DatabaseIterator {
            public function __construct()
            {
            }
        };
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
    (new ReflectionMethod($runner, 'registerAssets'))->invoke($runner, new Registry($instance->params), 5);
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

// EA8
$askedAlfa = [];
echo "EA8 its list of screens is its own\n";
$row = static fn (string $key, string $name, string $side, mixed $width): array => ['key' => $key, 'name' => $name, 'side' => $side, 'width' => $width];
$list = static fn (array ...$rows): array => ['screens' => $rows === [] ? [] : array_combine(array_map(static fn (int $index): string => 'screens' . $index, array_keys($rows)), $rows)];
// The module's tabs over three articles, as getGroups() hands them to the layouts.
$groupsOf = static fn (array $settings): array => array_map(static fn (int $index): array => [
    'key' => 'tab-' . $index,
    'label' => 'Articles',
    'items' => array_map(static fn (int $id): object => (object) ['id' => $id, 'title' => 'Article ' . $id, 'alias' => 'article-' . $id, 'catid' => 2, 'language' => '*', 'introtext' => 'Text', 'images' => '', 'publish_up' => '', 'category_title' => 'News', 'author' => ''], [1, 2, 3]),
    'lazy' => false,
    'first' => true,
    'link' => '',
    'look' => CardLook::level($settings['tabs'][$index]),
], array_keys($settings['tabs']));
// What a module writes for the page: the grids' rules, the sliders', the cards', and the opening tag of its slider.
$written = static function (array $settings, int $id = 42) use ($groupsOf): array {
    $params = new Registry($settings);
    $groups = $groupsOf($settings);
    preg_match('/<div class="slider".*?>/s', EasyArticlesHelper::renderGroup((object) ['id' => $id], $params, $groups[1]), $found);

    return [
        'grid' => EasyArticlesHelper::responsiveCss($id, $params, $groups),
        'slider' => EasyArticlesHelper::sliderCss($id, $params),
        'cards' => EasyArticlesHelper::lookCss($id, $params, $groups),
        'markup' => (string) preg_replace('/\s+/', ' ', html_entity_decode($found[0] ?? '')),
    ];
};
$two = ['tabs' => [['card' => ''], ['card' => '{"base":{"display":"slider"}}']]];
$set = $two + ['card' => json_encode(['base' => ['radius' => 8, 'columns' => 5, 'dots' => '1', 'date' => '0'], 'bp' => ['tablet' => ['columns' => 3, 'shadow' => 'none', 'arrows' => '0'], 'mobile' => ['gap' => 8, 'perView' => 2, 'arrows' => '1', 'dots' => '0', 'showIntro' => '0']]])];
$before = [
    'grid' => '.mod-easy-articles-42 > [data-panel="tab-0"],.mod-easy-articles-42 > [data-panel="tab-1"]{--mod-easy-articles-gap:16px;--mod-easy-articles-columns:4}'
        . '@media (max-width:1023px){.mod-easy-articles-42 > [data-panel="tab-0"],.mod-easy-articles-42 > [data-panel="tab-1"]{--mod-easy-articles-columns:2}}'
        . '@media (max-width:767px){.mod-easy-articles-42 > [data-panel="tab-0"],.mod-easy-articles-42 > [data-panel="tab-1"]{--mod-easy-articles-columns:1}}',
    'cards' => '',
    'markup' => '<div class="slider" data-slider data-no-arrows="desktop" data-state="idle" data-bands="[{"max":0,"perView":3,"spacing":16,"autoplay":0,"loop":false},{"max":1023,"perView":2,"spacing":16,"autoplay":0,"loop":false},{"max":767,"perView":1,"spacing":16,"autoplay":0,"loop":false}]">',
];
$beforeSet = [
    'grid' => '.mod-easy-articles-42 > [data-panel="tab-0"],.mod-easy-articles-42 > [data-panel="tab-1"]{--mod-easy-articles-gap:16px;--mod-easy-articles-columns:5}'
        . '@media (max-width:1023px){.mod-easy-articles-42 > [data-panel="tab-0"],.mod-easy-articles-42 > [data-panel="tab-1"]{--mod-easy-articles-columns:3}}'
        . '@media (max-width:767px){.mod-easy-articles-42 > [data-panel="tab-0"],.mod-easy-articles-42 > [data-panel="tab-1"]{--mod-easy-articles-gap:8px;--mod-easy-articles-columns:1}}',
    'cards' => '.mod-easy-articles .teaser:where(:is([data-look="42-tab-0"],[data-look="42-tab-1"])){--easy-articles-card-radius:8px 8px 8px 8px}'
        . '@media (max-width:1023px){.mod-easy-articles .teaser:where(:is([data-look="42-tab-0"],[data-look="42-tab-1"])){--easy-articles-card-shadow:none}.mod-easy-articles .slider:where(:has(.teaser:is([data-look="42-tab-0"],[data-look="42-tab-1"]))) .track{padding-block:12px}}'
        . '@media (max-width:767px){.mod-easy-articles :where(.teaser:is([data-look="42-tab-0"],[data-look="42-tab-1"])) .teaser-intro{display:none}}',
    'markup' => '<div class="slider" data-slider data-no-arrows="desktop tablet" data-no-dots="desktop mobile" data-state="idle" data-bands="[{"max":0,"perView":3,"spacing":16,"autoplay":0,"loop":false},{"max":1023,"perView":2,"spacing":16,"autoplay":0,"loop":false},{"max":767,"perView":2,"spacing":16,"autoplay":0,"loop":false}]">',
];
$without = static fn (array $output): array => array_diff_key($output, ['slider' => 1]);
$hidden = static fn (string $name, int $id = 42): string => '.mod-easy-articles-' . $id . '[data-mod-easy-articles] .slider[data-no-arrows~="' . $name . '"]:where(:has([data-look^="' . $id . '-"])) > .arrow,'
    . '.mod-easy-articles-' . $id . '[data-mod-easy-articles] .slider[data-no-dots~="' . $name . '"]:where(:has([data-look^="' . $id . '-"])) > .dots{display:none}';

$check('[EA8] ★ a module that holds no list, nothing set: the rules and the markup of before there was one', $without($written($two)), $before);
$check('[EA8] ★ with settings kept under tablet and mobile, and saved with the same two screens in another order under other names: the same again', [
    $without($written($set)),
    $without($written($set + $list($row('mobile', 'Phones', 'smaller', '767'), $row('tablet', 'Tablets', 'smaller', '1023')))),
], [$beforeSet, $beforeSet]);
$check('[EA8] ★ the arrows and the dots are hidden on the widths the stylesheet hid them on, which itself names no screen', [
    $written($two)['slider'],
    preg_match('/data-no-(arrows|dots)/', (string) file_get_contents(JPATH_ROOT . '/media/mod_easy_articles/css/articles.min.css')),
], [
    '@media (min-width:1024px){' . $hidden('desktop') . '}@media (max-width:1023px) and (min-width:768px){' . $hidden('tablet') . '}@media (max-width:767px){' . $hidden('mobile') . '}',
    0,
]);
$check('[EA8] ★ another name and width keep what was set for the screen', $without($written($set + $list($row('tablet', 'Small laptops', 'smaller', 1100), $row('mobile', 'Mobile', 'smaller', 767)))), str_replace('1023', '1100', $beforeSet));
$none = $written($set + $list());
$check('[EA8] ★ an emptied list is no other screens', [str_contains($none['grid'] . $none['slider'] . $none['cards'], '@media'), substr_count($none['markup'], '"max"'), str_contains($none['markup'], 'data-no-')], [false, 1, false]);
$wide = $list($row('screen-0000000b', 'Wall', 'larger', 2200), $row('screen-0000000a', 'Wide', 'larger', 1600), $row('mobile', 'Mobile', 'smaller', 767));
$more = $written($two + ['card' => json_encode(['base' => ['columns' => 5], 'bp' => ['screen-0000000a' => ['columns' => 6, 'perView' => 5], 'screen-0000000b' => ['gap' => 24]]])] + $wide);
$check('[EA8] ★ a From screen follows All screens and the narrower From one, and may have more columns and cards', [
    preg_replace(['/\.mod-[^{]*\{/', '/--mod-easy-articles-/'], ['{', ''], $more['grid']),
    preg_match_all('/"perView":(\d+)/', $more['markup'], $views) ? $views[1] : [],
    preg_match_all('/"min":(\d+)/', $more['markup'], $starts) ? $starts[1] : [],
], ['{gap:16px;columns:5}@media (max-width:767px){{columns:1}}@media (min-width:1600px){{columns:6}}@media (min-width:2200px){{gap:24px}}', ['3', '1', '5', '5'], ['1600', '2200']]);
$check('[EA8] ★ a row that cannot be used is left out and the rest of the list stands', array_map(
    static fn (mixed $bad): bool => $without($written($set + ['screens' => ['screens0' => $row('tablet', 'Tablet', 'smaller', 1023), 'screens1' => $row('mobile', 'Mobile', 'smaller', 767), 'screens2' => $bad]])) === $beforeSet,
    [$row('a', ' ', 'smaller', 900), $row('a', 'A', 'smaller', ''), $row('a', 'A', 'smaller', 1023), $row('a', 'A', 'larger', 1024), $row('a"]{}</style>', 'A', 'smaller', 900), 'nonsense'],
), array_fill(0, 6, true));
$other = $written($set + $list($row('mobile', 'Mobile', 'smaller', 500)), 43);
$check('[EA8] ★ two modules of different lists: the sliders\' rules of each name no other, on its own widths', [
    preg_match_all('/mod-easy-articles-(\d+)\[|data-look\^="(\d+)-/', $other['slider'], $names) > 0 ? array_values(array_unique(array_filter(array_merge($names[1], $names[2])))) : [],
    str_contains($other['slider'], '767'),
    str_contains($other['slider'], '(max-width:500px)'),
], [['43'], false, true]);

$runner = $app->bootModule('mod_easy_articles', 'site')->getDispatcher($instance, $app);
(new ReflectionProperty($runner, 'groups'))->setValue($runner, $groupsOf($set));
(new ReflectionMethod($runner, 'registerAssets'))->invoke($runner, new Registry($set + $wide), 42);
$inline = array_map(static fn ($asset): string => (string) $asset->getOption('content'), array_filter($wa->getAssets('style', true), static fn ($asset): bool => (bool) $asset->getOption('inline')));
$there = $written($set + $wide);
$check('[EA8] ★ the dispatcher puts the three on the page', array_map(static fn (string $css): bool => \in_array($css, $inline, true), [$there['grid'], $there['slider'], $there['cards']]), [true, true, true]);

$app->loadIdentity(new User());
$form = new Form('easy-articles-suite', ['control' => 'jform']);
$form->load('<form><fields name="params"><fieldset name="advanced">' . $manifest->xpath('//fieldset[@name="advanced"]/field[@name="screens"]')[0]->asXML() . '</fieldset></fields></form>');
$form->bind(['params' => []]);
$drawn = (string) $form->getInput('screens', 'params');
$saved = $form->process(['params' => ['screens' => ['screens0' => $row('', 'Wide', 'larger', '1600')]]]);
$check('[EA8] the form draws its two default rows and gives a new row a key of its own', [
    substr_count((string) preg_replace('#<template.*?</template>#s', '', $drawn), 'data-group="screens'),
    preg_match('/^screen-[0-9a-f]{8}$/', (string) ($saved['params']['screens']['screens0']['key'] ?? '')),
], [2, 1]);
$check('[EA8] and no Alfa class was asked for', $askedAlfa, []);

// [EA9] The Custom CSS over the card settings, and the card settings over the stylesheet.
echo "EA9 the custom CSS and the card settings\n";
require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
$unmeasured = [];

if (HeadlessChrome::binary() === '') {
    $unmeasured[] = '[EA9]';
} else {
    $all = ['category' => '1', 'author' => '1'];
    $looks = [
        ['base' => $all + ['titleSize' => '30px', 'titleWeight' => '800', 'titleLines' => 1, 'metaSize' => '20px', 'introSize' => '21px', 'introLines' => 2, 'moreSize' => '22px', 'bodyPadding' => 9, 'border' => 3, 'radius' => 11, 'imageRadius' => 5, 'shadow' => '0 1px 2px red', 'fit' => 'contain', 'ratio' => '1-1'],
            'bp' => ['mobile' => ['titleSize' => '19px', 'titleLines' => 0, 'showIntro' => '0', 'date' => '0', 'image' => 'none']]],
        ['base' => $all + ['style' => 'overlay', 'textPosition' => 'middle', 'overlayBackground' => 'rgb(1 2 3 / 0.5)'], 'bp' => ['mobile' => ['style' => 'standard', 'readmore' => '0']]],
        ['base' => $all + ['imagePosition' => 'left', 'imageWidth' => 30, 'fit' => 'natural', 'imageHeight' => 60], 'bp' => ['mobile' => ['imagePosition' => 'bottom', 'fit' => 'cover', 'focus' => 'left']]],
    ];
    $screens = Screens::of(new Registry());
    $places = $declared = $cards = [];

    foreach ($looks as $index => $look) {
        $places['7-tab-' . $index] = CardLook::resolve(levels: [CardLook::fromValue($look)], screens: $screens);
        $declared[$index] = [1400 => CardLook::declarations($places['7-tab-' . $index]['']), 500 => CardLook::declarations($places['7-tab-' . $index]['mobile'])];

        // The card under the module's rules, and the same card with its settings written on its elements instead: the
        // wide screen's first, then the phone's over them, as the rules are.
        foreach (['7-tab-' . $index, 'written'] as $place) {
            $cards[] = '<div class="slider"><div class="track" data-part="@track"><article class="teaser" data-part="" data-look="' . $place . '"><div class="teaser-image"><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="400" height="300" alt="">'
                . '</div><div class="teaser-body"><h3 class="teaser-title"><a href="#">A title of some words</a></h3><p class="teaser-meta"><time class="teaser-date">1 May</time><span class="teaser-category">News</span><span class="teaser-author">Ann</span></p>'
                . '<p class="teaser-intro">' . str_repeat('Words of the text. ', 20) . '</p><span class="teaser-more">Read more</span></div></article></div></div>';
        }
    }

    $page = static fn (string $custom): string => '<!doctype html><meta charset="utf-8"><style>' . file_get_contents($docroot . '/media/mod_easy_articles/css/articles.min.css') . '</style><style>'
        . CardLook::css(places: $places, screens: $screens) . '</style><style>.teaser { transition: none !important; }' . $custom . '</style><div class="mod-easy-articles mod-easy-articles-7">' . implode('', $cards) . '</div>';
    $measured = HeadlessChrome::session($page(''), static function (HeadlessChromeTab $tab) use ($declared): array {
        $told = [];

        foreach ([1400, 500] as $width) {
            $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
            $tab->wait(100);
            $told[] = $tab->evaluate('((looks) => { const told = []; let properties = 0; const sliders = [...document.querySelectorAll(".slider")];'
                . ' const of = (slider, selector) => selector === "@track" ? [slider.querySelector(".track")] : selector === "" ? [slider.querySelector(".teaser")] : [...slider.querySelectorAll(selector === " > *" ? ".teaser > *" : ".teaser" + selector)];'
                . ' looks.forEach((look, index) => { const [ruled, written] = sliders.slice(index * 2, index * 2 + 2);'
                . ' for (const [selector, rules] of Object.entries(look)) { for (const element of of(written, selector)) { for (const [property, value] of Object.entries(rules)) { element.style.setProperty(property, value); } } }'
                . ' const here = [...ruled.querySelectorAll("*")], there = [...written.querySelectorAll("*")];'
                . ' here.forEach((element, at) => { const one = getComputedStyle(element), other = getComputedStyle(there[at]); for (const property of one) { if (property.startsWith("--")) { continue; } properties++; if (one.getPropertyValue(property) !== other.getPropertyValue(property)) { told.push([index, element.className, property, one.getPropertyValue(property), other.getPropertyValue(property)].join(" ")); } } }); });'
                . ' return [told.slice(0, 5), properties > 9000]; })(' . json_encode(array_map(static fn (array $widths): array => $widths[$width], $declared)) . ')');
        }

        return $told;
    });
    $check('[EA9] ★ every card setting shows over the stylesheet, on a wide screen and on a phone: as it would if it were written on the card itself', $measured, [[[], true], [[], true]]);

    $wanted = ['font-size' => '33px', 'color' => 'rgb(4, 5, 6)', 'background-color' => 'rgb(1, 2, 3)', 'padding-top' => '7px', 'display' => 'table', 'opacity' => '0.5', 'align-self' => 'baseline', 'max-height' => '777px'];
    $parts = ['.teaser', '.teaser-image', '.teaser-image img', '.teaser-body', '.teaser-title', '.teaser-meta', '.teaser-date', '.teaser-intro', '.teaser-more'];
    $custom = implode('', array_map(static fn (string $part): string => '.mod-easy-articles-7 ' . $part . '{' . implode(';', array_map(static fn (string $property, string $value): string => $property . ':' . $value, array_keys($wanted), $wanted)) . '}', $parts));
    $lost = HeadlessChrome::session($page($custom), static function (HeadlessChromeTab $tab) use ($parts, $wanted): array {
        $lost = [];

        foreach ([1400, 500] as $width) {
            $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
            $tab->wait(100);
            $lost[] = $tab->evaluate('(() => { const lost = new Set(); for (const part of ' . json_encode($parts) . ') { for (const element of document.querySelectorAll("[data-look^=\'7-\']" + (part === ".teaser" ? "" : " " + part))) { const style = getComputedStyle(element); for (const [property, value] of Object.entries(' . json_encode($wanted) . ')) { if (style.getPropertyValue(property) !== value) { lost.add(part + " " + property); } } } } return [...lost]; })()');
        }

        return $lost;
    });
    $check('[EA9] ★ a rule of the form the help of the Custom CSS shows, for the card and each part of it, shows over the card settings', $lost, [[], []]);
}

ProcessEnd::removeTree($logs);

echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";
exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));

<?php

/**
 * THE CORE KNOWS NO MODULE BY ITS NAME: A MODULE REGISTERS ITS OWN LOG, AND ALFA'S CODE AND EXTENSIONS ARE FOUND BY THE
 * PACKAGE'S OWN LIST AND BY NAMESPACE.
 *
 * By the owner's ruling of 9 Dec the core must not know specific modules; modules may use the core's shared code, and
 * the package's own list (its manifest) is excepted. Three places of the core knew modules by their names: the log
 * kept a category for the search module, the error record took a frame for Alfa's when its folder was named like a
 * module of ours, and Options > About, Tools > Extensions and the extension checks took a module for Alfa's when its
 * name began mod_alfa. Now:
 *
 *   [OE1] ★ the log: the categories the core registers name no module; the search module registers its own category
 *         before it writes, so its error line lands in its own file on a request where the core registered nothing.
 *   [OE2] ★ the error record: a frame is Alfa's in the component's folder, in a plugin of an alfa group, and in a
 *         plugin or a module the package's manifest bundles (the installed manifest, read with no database); a module
 *         named like ours that the manifest does not bundle, and a plugin of another group, are not.
 *   [OE3] ★ the installed Alfa extensions: a module is Alfa's by an Alfa\ namespace, as a plugin of another group is;
 *         a module named mod_alfa of another namespace is not, nor one whose namespace only begins with the letters.
 *   [OE4] ★ the words: no file of the core (its code, forms, layouts, media, language and SQL; the manifest and the
 *         installer script are the package's own list) writes the code name of a module the manifest bundles, or
 *         speaks of one as the cart, filters, catalogue, search or articles module.
 *   [OE5] ★ the column comments of an updated shop: the 3.0.0 step restates the item fields' filterable column byte
 *         for byte as the install SQL defines it, so an updated shop's comment is a fresh one's; and no column comment
 *         of the install SQL or an update step names a module.
 *
 * Joomla's administrator application on SQLite in memory, with the manifest where Joomla installs it
 * (administrator/components/com_alfa/alfa.xml), which the code reads (SchemaRecreator::bundled()). Installed, that is
 * the installed copy's, and the docroot must be the copy's own (tests/harness/ThisCopy.php). From the repository,
 * which keeps the manifest and the installer script at its root, Joomla runs from a view of the docroot of the run's
 * own, laid out as Joomla installs this copy: the docroot's files and folders as links, and its
 * administrator/components/com_alfa a folder of links to what the manifest installs there from this copy's
 * administrator folder, to the manifest and to the installer script. The docroot gives Joomla alone, so any docroot
 * does. The view and the log lines are in folders of the run's own, removed at the end.
 *
 *   php tests/setup/package-own-extensions-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/package-own-extensions-suite.php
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
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$searchSrc = $installed ? $docroot . '/modules/mod_alfa_search/src' : $component . '/modules/mod_alfa_search/src';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

if ($installed) {
    require_once \dirname(__DIR__) . '/harness/ThisCopy.php';
    ThisCopy::orRefuse(docroot: $docroot, parts: ['component']);
} else {
    // The view of the docroot this copy runs in, as Joomla installs it: every entry of the docroot a link, but for the
    // component's folder, which holds what the manifest installs there (its administration files, from this copy's
    // administrator folder), the manifest and the installer script, which the repository keeps at its root.
    $view = sys_get_temp_dir() . '/alfa-own-extensions-root-' . bin2hex(random_bytes(4));
    ProcessEnd::folder($view);
    $mirror = static function (string $from, string $to, array $except): void {
        mkdir($to, 0700, true);

        foreach (array_diff(scandir($from) ?: [], ['.', '..'], $except) as $entry) {
            symlink($from . '/' . $entry, $to . '/' . $entry);
        }
    };
    $mirror($docroot, $view, ['administrator']);
    $mirror($docroot . '/administrator', $view . '/administrator', ['components']);
    $mirror($docroot . '/administrator/components', $view . '/administrator/components', ['com_alfa']);
    $installs = is_file($component . '/alfa.xml') ? simplexml_load_file($component . '/alfa.xml') : false;
    $own = $view . '/administrator/components/com_alfa';
    mkdir($own, 0700);

    foreach ($installs instanceof SimpleXMLElement ? $installs->xpath('/extension/administration/files/*') ?: [] : [] as $entry) {
        symlink($component . '/administrator/' . (string) $entry, $own . '/' . (string) $entry);
    }

    foreach ($installs instanceof SimpleXMLElement ? ['alfa.xml', (string) $installs->scriptfile] : [] as $file) {
        symlink($component . '/' . $file, $own . '/' . $file);
    }

    $docroot = $view;
}

if (!is_file($docroot . '/administrator/components/com_alfa/alfa.xml')) {
    fwrite(STDERR, "The package's manifest is not where Joomla installs it (administrator/components/com_alfa/alfa.xml)" . ($installed ? '' : ", from the repository's root") . ".\n");
    exit(2);
}

if (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PHP's pdo_sqlite is needed: the extensions table is made on SQLite in memory.\n");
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
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The core knows no module by its name\n" . str_repeat('=', 70) . "\n";

final class JConfig
{
    public $dbtype = 'sqlite';
    public $host = '';
    public $user = '';
    public $password = '';
    public $db = ':memory:';
    public $dbprefix = 'x_';
    public $secret = 'package-own-extensions-suite';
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
}

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Module\\AlfaSearch\\Site', $searchSrc);

use Alfa\Component\Alfa\Administrator\Service\ClearData\ClearDataExtensions;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Log\ErrorRecorder;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\SchemaRecreator;
use Alfa\Module\AlfaSearch\Site\Helper\AlfaSearchHelper;
use Joomla\CMS\Log\Log;

$db = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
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
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;

// The run's own log folder.
$logs = sys_get_temp_dir() . '/alfa-own-extensions-' . bin2hex(random_bytes(4));
mkdir($logs);
ProcessEnd::folder($logs);
$app->set('log_path', $logs);

echo "\nOE1 the log\n";

$check('[OE1] ★ the categories the core registers name no module', array_values(array_filter(
    array_keys(AlfaLog::categories()),
    static fn (string $category): bool => str_starts_with($category, 'mod_'),
)), []);

// A request where the core registered nothing: a log of its own, then the search module's error. Joomla's logger is
// made again by its property, as Log::setInstance(null) does, whose docblock takes a Log alone.
$freshLog = static fn () => (new ReflectionProperty(Log::class, 'instance'))->setValue(null, null);
$freshLog();
(new ReflectionMethod(AlfaSearchHelper::class, 'logError'))->invoke(null, 'The search could not answer.', ['q' => 'wool']);
$line = is_file($logs . '/mod_alfa_search.php') ? (string) file_get_contents($logs . '/mod_alfa_search.php') : '';
$check('[OE1] ★ the search module registers its own category: its error lands in its own file with nothing of the core registered', [
    str_contains($line, 'The search could not answer. | {"q":"wool"}'),
    str_contains($line, 'mod_alfa_search'),
], [true, true]);

// The core registering its categories does not take the module's.
$freshLog();
AlfaLog::register();
Log::add('Not the core\'s to place.', Log::ERROR, 'mod_alfa_search');
$check('[OE1] the core registering its own does not place a line of the module\'s category', substr_count((string) file_get_contents($logs . '/mod_alfa_search.php'), 'Not the core\'s to place.'), 0);

echo "\nOE2 the error record\n";

$frame = new ReflectionMethod(ErrorRecorder::class, 'alfaFrame');
$fileOf = new ReflectionProperty(Exception::class, 'file');
$lineOf = new ReflectionProperty(Exception::class, 'line');
$traceOf = new ReflectionProperty(Exception::class, 'trace');
$at = static function (string $path) use ($frame, $fileOf, $lineOf, $traceOf): ?string {
    $error = new RuntimeException('Thrown.');
    $fileOf->setValue($error, JPATH_ROOT . '/' . $path);
    $lineOf->setValue($error, 7);
    $traceOf->setValue($error, []);

    return $frame->invoke(null, $error);
};
$where = [
    'administrator/components/com_alfa/src/Model/ItemModel.php',
    'components/com_alfa/src/Model/ItemsModel.php',
    'plugins/alfapayments/standard/src/Extension/Standard.php',
    'plugins/system/alfasync/src/Extension/Alfasync.php',
    'plugins/webservices/alfa/src/Extension/Alfa.php',
    'modules/mod_alfa_cart/src/Dispatcher/Dispatcher.php',
    'modules/mod_easy_articles/src/Helper/EasyArticlesHelper.php',
    'modules/mod_alfa_lookalike/src/Dispatcher/Dispatcher.php',
    'plugins/system/lookalike/src/Extension/Lookalike.php',
];
$check('[OE2] ★ Alfa\'s frames are the component\'s, an alfa group\'s plugins and what the manifest bundles; a module named like ours and a plugin of another group are not', array_combine($where, array_map($at, $where)), [
    'administrator/components/com_alfa/src/Model/ItemModel.php' => 'administrator/components/com_alfa/src/Model/ItemModel.php:7',
    'components/com_alfa/src/Model/ItemsModel.php' => 'components/com_alfa/src/Model/ItemsModel.php:7',
    'plugins/alfapayments/standard/src/Extension/Standard.php' => 'plugins/alfapayments/standard/src/Extension/Standard.php:7',
    'plugins/system/alfasync/src/Extension/Alfasync.php' => 'plugins/system/alfasync/src/Extension/Alfasync.php:7',
    'plugins/webservices/alfa/src/Extension/Alfa.php' => 'plugins/webservices/alfa/src/Extension/Alfa.php:7',
    'modules/mod_alfa_cart/src/Dispatcher/Dispatcher.php' => 'modules/mod_alfa_cart/src/Dispatcher/Dispatcher.php:7',
    'modules/mod_easy_articles/src/Helper/EasyArticlesHelper.php' => 'modules/mod_easy_articles/src/Helper/EasyArticlesHelper.php:7',
    'modules/mod_alfa_lookalike/src/Dispatcher/Dispatcher.php' => null,
    'plugins/system/lookalike/src/Extension/Lookalike.php' => null,
]);
$check('[OE2] the error record\'s code names no module', preg_match('/mod_(?:alfa|easy)/', (string) file_get_contents($adminSrc . '/Service/Log/ErrorRecorder.php')), 0);

echo "\nOE3 the installed Alfa extensions\n";

$db->setQuery('CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER NOT NULL DEFAULT 0, `name` TEXT, `type` TEXT, `element` TEXT, `folder` TEXT NOT NULL DEFAULT \'\', '
    . '`client_id` INTEGER NOT NULL DEFAULT 0, `enabled` INTEGER NOT NULL DEFAULT 1, `locked` INTEGER NOT NULL DEFAULT 0, `manifest_cache` TEXT, `state` INTEGER NOT NULL DEFAULT 0)')->execute();
$namespaced = static fn (string $namespace): string => json_encode(['version' => '1.0.0', 'namespace' => $namespace]);

foreach ([
    [1, 'component', 'com_alfa', '', 0, $namespaced('Alfa\\Component\\Alfa')],
    [2, 'plugin', 'standard', 'alfapayments', 0, $namespaced('Mine\\Plugin\\Standard')],
    [3, 'plugin', 'alfasync', 'system', 0, $namespaced('Alfa\\Plugin\\System\\Alfasync')],
    [4, 'plugin', 'lookalike', 'system', 0, $namespaced('Lookalike\\Plugin\\System\\Lookalike')],
    [5, 'module', 'mod_alfa_cart', '', 0, $namespaced('Alfa\\Module\\AlfaCart')],
    [6, 'module', 'mod_easy_articles', '', 0, $namespaced('Easy\\Module\\EasyArticles')],
    [7, 'module', 'mod_alfa_lookalike', '', 0, $namespaced('Lookalike\\Module\\Lookalike')],
    [8, 'module', 'mod_mywidget', '', 0, $namespaced('Alfa\\Module\\Mywidget')],
    [9, 'module', 'mod_alfabet', '', 0, $namespaced('Alfabet\\Module\\Letters')],
    [10, 'module', 'mod_menu', '', 0, $namespaced('Joomla\\Module\\Menu')],
] as [$id, $type, $element, $folder, $package, $cache]) {
    $db->setQuery($db->createQuery()->insert($db->quoteName('#__extensions'))
        ->columns($db->quoteName(['extension_id', 'package_id', 'name', 'type', 'element', 'folder', 'manifest_cache']))
        ->values(implode(',', [$id, $package, $db->quote($element), $db->quote($type), $db->quote($element), $db->quote($folder), $db->quote($cache)])))->execute();
}

$listed = ClearDataExtensions::installed(db: $db);
$check('[OE3] ★ a module is Alfa\'s by an Alfa namespace: of mod_alfa_cart, mod_easy_articles, mod_alfa_lookalike, mod_mywidget, mod_alfabet and mod_menu, the first and mod_mywidget', array_values(array_map(
    static fn (array $entry): string => $entry['element'],
    array_filter($listed, static fn (array $entry): bool => $entry['type'] === 'module'),
)), ['mod_alfa_cart', 'mod_mywidget']);
$check('[OE3] the component and the plugins as before: the alfa group\'s plugin whatever its namespace, another group\'s by its Alfa namespace', array_values(array_map(
    static fn (array $entry): string => $entry['key'],
    array_filter($listed, static fn (array $entry): bool => $entry['type'] !== 'module'),
)), ['com_alfa', 'plg_alfapayments_standard', 'plg_system_alfasync']);
$check('[OE3] the extensions\' code names no module', preg_match('/mod_alfa/', (string) file_get_contents($adminSrc . '/Service/ClearData/ClearDataExtensions.php')), 0);

echo "\nOE4 the words\n";

// The core's own files: in the repository its four folders; on a site where Joomla put them, with the language files.
$roots = $installed
    ? [JPATH_ADMINISTRATOR . '/components/com_alfa', JPATH_SITE . '/components/com_alfa', JPATH_API . '/components/com_alfa', JPATH_ROOT . '/media/com_alfa']
    : [$component . '/administrator', $component . '/site', $component . '/api', $component . '/media'];
$files = [];

foreach ($roots as $root) {
    if (!is_dir($root)) {
        continue;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = str_replace('\\', '/', $file->getPathname());

        if (\in_array($file->getExtension(), ['php', 'xml', 'js', 'css', 'ini', 'sql', 'json'], true)
            && !str_contains($path, '/tests/') && !\in_array($file->getFilename(), ['alfa.xml', 'script.php'], true)) {
            $files[] = $path;
        }
    }
}

foreach ([JPATH_ADMINISTRATOR . '/language/en-GB', JPATH_SITE . '/language/en-GB'] as $folder) {
    foreach ($installed ? (glob($folder . '/com_alfa*.ini') ?: []) : [] as $file) {
        $files[] = $file;
    }
}

$modules = array_values(array_map(
    static fn (array $extension): string => $extension['element'],
    array_filter(SchemaRecreator::bundled(), static fn (array $extension): bool => $extension['type'] === 'module'),
));
$named = [];
$spoken = [];

foreach ($files as $file) {
    $text = (string) file_get_contents($file);
    $where = substr($file, \strlen($installed ? JPATH_ROOT : $component) + 1);

    foreach ($modules as $element) {
        if (stripos($text, $element) !== false) {
            $named[] = $where . ': ' . $element;
        }
    }

    if (preg_match('/\bthe (?:cart|search|filters?|catalogue|catalog|mini-cart|articles) modules?\b/i', $text, $said) === 1) {
        $spoken[] = $where . ': ' . $said[0];
    }
}

$check('[OE4] the core\'s files are read, and the manifest bundles modules', [\count($files) > 1000, \count($modules) > 0], [true, true]);
$check('[OE4] ★ no file of the core writes the code name of a module the manifest bundles', $named, []);
$check('[OE4] ★ none speaks of one as the cart, filters, catalogue, search or articles module', $spoken, []);

echo "\nOE5 the column comments of an updated shop\n";

$sql = $installed ? $component . '/sql' : $component . '/administrator/sql';
$install = (string) file_get_contents($sql . '/install.mysql.utf8.sql');
$updates = [];

foreach (glob($sql . '/updates/mysql/*.sql') ?: [] as $file) {
    $updates[basename($file)] = (string) file_get_contents($file);
}

preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_item_fields` \((.*?)\n\)[^;]*;/s', $install, $table);
preg_match('/^\s*(`filterable` .*?),?$/m', $table[1] ?? '', $fresh);
preg_match_all('/^ALTER TABLE `#__alfa_item_fields` MODIFY (`filterable` .*?)\s*;$/m', $updates['3.0.0.sql'] ?? '', $updated);
$check('[OE5] ★ the 3.0.0 step restates the item fields\' filterable column, once, byte for byte as the install SQL defines it', [
    $updated[1],
    str_contains($fresh[1] ?? '', 'COMMENT'),
], [[$fresh[1] ?? 'the install SQL holds no such column'], true]);

$comments = [];

foreach (['install.mysql.utf8.sql' => $install] + $updates as $name => $text) {
    preg_match_all("/COMMENT\\s*=?\\s*'((?:[^']|'')*)'/i", $text, $found);

    foreach ($found[1] as $comment) {
        $comments[] = [$name, $comment];
    }
}

$check('[OE5] ★ no column comment of the install SQL or an update step names a module', array_values(array_map(
    static fn (array $one): string => $one[0] . ': ' . $one[1],
    array_filter($comments, static fn (array $one): bool => preg_match('/\bthe (?:cart|search|filters?|catalogue|catalog|mini-cart|articles) modules?\b/i', $one[1]) === 1
        || array_filter($modules, static fn (string $element): bool => stripos($one[1], $element) !== false) !== []),
)), []);
$check('[OE5] the comments are read: the install SQL\'s and the update steps\'', [\count($comments) > 300, isset($updates['3.0.0.sql'])], [true, true]);

echo "\n" . str_repeat('=', 70) . "\npackage own extensions: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

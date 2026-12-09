<?php

/**
 * WHETHER JOOMLA CACHES A MODULE OF THE PACKAGE IS DECIDED BY WHAT THE RELEASE DECLARES, NEVER BY A VALUE STORED BEFORE.
 *
 * Joomla reads "cache", "cache_time" and "cachemode" from a module's own parameters where it draws the module, and
 * "owncache" and "cache_time" where a module caches through ModuleHelper::moduleCache(), whatever the module's form
 * shows. The filters and the search modules declared Joomla's cache setting until 2.3.0 (Use Global by default): with
 * the site's cache on, Joomla kept one copy of each and showed it on every page. Their manifests declare none now, and
 * the update drops from every module of the package each cache setting its manifest in the release no longer declares
 * (script.php uncacheModules()).
 *
 *   [MC1] ★ a filters module saved by 2.2.x loses cache and cache_time, a search module also cachemode; every other
 *         setting is kept; the maintenance log names the module and how many, never a value
 *   [MC2] ★ before the step Joomla's renderer caches them with the site's cache on; after it, not
 *   [MC3] a module whose manifest declares its cache settings (the catalog's, the articles') keeps them
 *   [MC4] a module of no cache setting or of settings not readable is not written; a module not of the package is
 *         neither read nor written
 *   [MC5] a database that refuses: said in the maintenance log, the update goes on
 *   [MC6] the update cleans the filters module's cache group once, the group its facet counts are kept in
 *
 * A database of its own in memory: nothing connects, nothing is written. The manifests are the package's own: in the
 * repository its modules folder, on a site the modules of the installed release, which Joomla keeps under the site's
 * modules folder laid as the package lays them (build 73 gave the step the component's folder, where no module is, and
 * the step found nothing to drop).
 *
 *   php tests/setup/module-cache-settings-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/module-cache-settings-suite.php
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
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$repository = \dirname(__DIR__, 2);

if (!is_file($docroot . '/administrator/includes/defines.php') || !is_file($repository . '/script.php') || !is_file($repository . '/alfa.xml')) {
    fwrite(STDERR, "Run from the repository with joomla=<docroot>, or installed from the docroot: the package's script.php, alfa.xml and modules are read.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once $repository . '/script.php';

// The package's modules: the repository's own, or on a site the installed release's.
$moduleRoot = is_dir($repository . '/administrator/src') ? $repository : JPATH_SITE;

use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\Database\Mysqli\MysqliDriver;
use Joomla\Registry\Registry;

$pass = 0;
$fail = 0;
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

/** The module instances in memory: their type and settings, and every statement run, in order. */
final class Modules extends MysqliDriver
{
    /** @var list<string> */
    public array $ran = [];

    /**
     * @param array<int, array{module: string, params: string}> $rows
     */
    public function __construct(public array $rows, public bool $refuse = false)
    {
        parent::__construct(['prefix' => 'jos_']);
    }

    public function connect()
    {
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        $this->sql = $query;

        return $this;
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        $sql = $this->replacePrefix((string) $this->sql);
        $this->ran[] = $sql;
        $out = [];

        foreach ($this->rows as $id => $row) {
            if (str_contains($sql, "`module` = '{$row['module']}'")) {
                $out[] = (object) ['id' => $id, 'params' => $row['params']];
            }
        }

        return $out;
    }

    public function execute()
    {
        $sql = $this->replacePrefix((string) $this->sql);
        $this->ran[] = $sql;

        if ($this->refuse) {
            throw new RuntimeException('UPDATE command denied');
        }

        if (preg_match("/^UPDATE `jos_modules`\\s+SET `params` = '((?:[^'\\\\]|\\\\.)*)'\\s+WHERE `id` = (\\d+)$/s", $sql, $m) === 1) {
            $this->rows[(int) $m[2]]['params'] = stripslashes($m[1]);
        }

        return true;
    }
}

/** The maintenance log, in memory. */
final class LogLines extends Log
{
    /** @var list<string> */
    public array $lines = [];

    public function __construct()
    {
    }

    protected function addLoggerInternal(array $options, $priorities = self::ALL, $categories = [], $exclude = false)
    {
    }

    protected function addLogEntry(LogEntry $entry)
    {
        if ($entry->category === 'com_alfa.maintenance') {
            $this->lines[] = $entry->message;
        }
    }
}

$log = new LogLines();
Log::setInstance($log);

/** The installer as Joomla hands it to the script: the package's manifest, and its source folder, where its modules are. */
$parent = new class ($repository, $moduleRoot) {
    public function __construct(private string $root, private string $source)
    {
    }

    public function getManifest(): \SimpleXMLElement
    {
        return simplexml_load_file($this->root . '/alfa.xml');
    }

    public function getParent(): object
    {
        return new class ($this->source) {
            public function __construct(private string $root)
            {
            }

            public function getPath(string $name): string
            {
                return $name === 'source' ? $this->root : '';
            }
        };
    }
};

$script = new ReflectionClass('com_alfaInstallerScript');

/** One update's step on these modules: the rows after it, the statements and the log lines. */
$uncache = static function (Modules $db) use ($script, $parent, $log): array {
    $container = new \Joomla\DI\Container();
    $container->share('DatabaseDriver', $db);
    Factory::$container = $container;
    $installer = $script->newInstanceWithoutConstructor();
    $db->ran = [];
    $log->lines = [];
    $script->getMethod('uncacheModules')->invoke($installer, $parent);

    return ['rows' => $db->rows, 'ran' => $db->ran, 'log' => $log->lines];
};
$params = static fn (array $run, int $id): array => json_decode($run['rows'][$id]['params'], true) ?? [];
$writes = static fn (array $run): array => array_values(array_filter($run['ran'], static fn (string $sql): bool => !str_starts_with($sql, 'SELECT')));
// Joomla's renderer: a module is cached where its "cache" is 1, the site's cache is on and its cachemode is neither
// "id" nor "safeuri" (Document\Renderer\Html\ModuleRenderer::render()).
$cachedByJoomla = static function (string $json): bool {
    $registry = new Registry($json);
    $mode = $registry->get('cachemode', 'static');

    return $registry->get('cache', 0) == 1 && $mode !== 'id' && $mode !== 'safeuri';
};

echo "Whether Joomla caches a module of the package is what the release declares\n" . str_repeat('=', 70) . "\n";

$saved = [
    1 => ['module' => 'mod_alfa_filters', 'params' => '{"dynamic_filtering":"1","animation":"fromLeft","cache":"1","cache_time":"900","layout":"_:default"}'],
    2 => ['module' => 'mod_alfa_search', 'params' => '{"minCharacters":"3","cache":"1","cache_time":"900","cachemode":"static"}'],
    3 => ['module' => 'mod_alfa_catalog', 'params' => '{"bestsellers_days":"30","owncache":"0","cache_time":"300"}'],
    4 => ['module' => 'mod_alfa_filters', 'params' => '{"animation":"fromRight"}'],
    5 => ['module' => 'mod_alfa_search', 'params' => 'not settings'],
    6 => ['module' => 'mod_custom', 'params' => '{"cache":"1","cache_time":"900"}'],
];

// ── MC1, MC2 ────────────────────────────────────────────────────────────────
echo "MC1 the filters and the search modules saved by 2.2.x\n";
$run = $uncache(new Modules($saved));
$check('[MC1] ★ the filters module loses cache and cache_time, the search module also cachemode; every other setting is kept',
    [$params($run, 1), $params($run, 2)],
    [['dynamic_filtering' => '1', 'animation' => 'fromLeft', 'layout' => '_:default'], ['minCharacters' => '3']]);
$logged = $run['log'];
sort($logged);
$check('[MC1] ★ the maintenance log names each module and how many of it, never a value',
    $logged,
    ['Update to 2.3.0: the cache settings mod_alfa_filters no longer declares were dropped from 1 of its modules.', 'Update to 2.3.0: the cache settings mod_alfa_search no longer declares were dropped from 1 of its modules.']);

echo "MC2 Joomla's renderer\n";
$check('[MC2] ★ before the step Joomla caches both with the site\'s cache on; after it, neither',
    [$cachedByJoomla($saved[1]['params']), $cachedByJoomla($saved[2]['params']), $cachedByJoomla($run['rows'][1]['params']), $cachedByJoomla($run['rows'][2]['params'])],
    [true, true, false, false]);

// ── MC3, MC4 ────────────────────────────────────────────────────────────────
echo "MC3 a module whose manifest declares its cache settings\n";
$check('[MC3] the catalog module keeps its owncache and cache_time', $run['rows'][3]['params'], $saved[3]['params']);

echo "MC4 nothing else\n";
$check('[MC4] a module of no cache setting and one of settings not readable are not written; a module not of the package is neither read nor written',
    [$run['rows'][4]['params'], $run['rows'][5]['params'], $run['rows'][6]['params'], \count($writes($run)), \count(array_filter($run['ran'], static fn (string $sql): bool => str_contains($sql, "'mod_custom'")))],
    [$saved[4]['params'], 'not settings', $saved[6]['params'], 2, 0]);
$again = $uncache(new Modules($run['rows']));
$check('[MC4] run again: nothing written, nothing logged', [$writes($again), $again['log']], [[], []]);

// ── MC5 ─────────────────────────────────────────────────────────────────────
echo "MC5 a database that refuses\n";

try {
    $run = $uncache(new Modules($saved, refuse: true));
    $check('[MC5] said in the maintenance log, the update goes on', [\count(array_filter($run['log'], static fn (string $line): bool => str_contains($line, 'could not be dropped'))), $run['rows'][1]['params']], [1, $saved[1]['params']]);
} catch (Throwable $e) {
    $check('[MC5] said in the maintenance log, the update goes on', \get_class($e), 'nothing thrown');
}

// ── MC6 ─────────────────────────────────────────────────────────────────────
echo "MC6 the filters module's cache group\n";
$store = (string) file_get_contents($moduleRoot . '/modules/mod_alfa_filters/src/Helper/FacetStore.php');
$group = preg_match("/public const GROUP = '([^']+)';/", $store, $m) === 1 ? $m[1] : '';
$check('[MC6] the update cleans the group of the facet counts, mod_alfa_filters, once', [$group, \in_array($group, $script->getConstant('UPDATE_CACHE_GROUPS'), true)], ['mod_alfa_filters', true]);

echo "\nmodule cache settings: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

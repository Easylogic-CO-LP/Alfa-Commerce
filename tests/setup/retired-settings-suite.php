<?php

/**
 * A SETTING THAT GOES IS DROPPED WHERE THE RELEASE NO LONGER DECLARES IT: THE OPTIONS, THE MENU ITEMS, THE MODULES.
 *
 * The update drops each setting of script.php's RETIRED_SETTINGS from every row of its place where the release no
 * longer declares it (script.php retireSettings()): the component's Options against config.xml, the product and
 * product list menu items against their view's default.xml, the modules of the package against their manifests. A key
 * still declared stays, so a setting goes in the release that takes its field away and never before.
 *
 *   [RT1] ★ the Options lose a retired key their config.xml no longer declares and keep one it still declares and every
 *         other setting; the product and the product list menu items likewise, each against its own view's file; a
 *         menu item of another view, or of another component, is not read or written; the log names the place and
 *         how many, never a value
 *   [RT2] the places' lists: what goes from the Options (the methods on the product page, the image fetch's time and
 *         largest size), from the menus (the methods), from the modules (Joomla's cache settings, the filters' options
 *         per group); and run again, nothing is written
 *   [RT3] ★ a module switch that is now Use Global, Show or Hide (the filters module's Discount rules, decision 6):
 *         a Yes or No a module stored (true or false, 1 or 0) becomes its own Show ('1') or Hide ('0'), its other
 *         settings kept; one stored as a choice already, one that holds none, and a module of another type are not
 *         written; the log names the module and how many; run again, nothing is written
 *   [RT4] ★ the filters module's options per group (group_lengths, decision 7) move onto their rows of its sections
 *         composer (filter_sections lengths), its arrangement kept; a row without a group or a number is not moved, a
 *         module without the list is not written; the module reads each moved number as the group's own; run again,
 *         nothing is written; the step that drops the settings that go then drops the list
 *
 * The modules' cache settings, the first of them:
 *
 * Joomla reads "cache", "cache_time" and "cachemode" from a module's own parameters where it draws the module, and
 * "owncache" and "cache_time" where a module caches through ModuleHelper::moduleCache(), whatever the module's form
 * shows. The filters and the search modules declared Joomla's cache setting until 2.3.0 (Use Global by default): with
 * the site's cache on, Joomla kept one copy of each and showed it on every page. Their manifests declare none now, and
 * the update drops from every module of the package each cache setting its manifest in the release no longer declares
 * (script.php retireSettings()).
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
 *   php tests/setup/retired-settings-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/retired-settings-suite.php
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
require_once __DIR__ . '/../harness/ProcessEnd.php';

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
    $script->getMethod('retireSettings')->invoke($installer, $parent);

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

echo "A setting that goes is dropped where the release no longer declares it\n" . str_repeat('=', 70) . "\n";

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
    ['Update to 2.3.0: the settings the modules mod_alfa_filters no longer declare were dropped from 1 of them.', 'Update to 2.3.0: the settings the modules mod_alfa_search no longer declare were dropped from 1 of them.']);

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

// ── RT1 ─────────────────────────────────────────────────────────────────────
echo "RT1 the Options and the menu items\n";

/** The Options and the menu items in memory: by id, the table, what names the row, and its settings. */
final class Places extends MysqliDriver
{
    /** @var list<string> */
    public array $ran = [];

    /**
     * @param array<int, array{table: string, names: string, params: string}> $rows
     */
    public function __construct(public array $rows)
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
            $named = match ($row['table']) {
                'extensions' => str_contains($sql, 'FROM `jos_extensions`') && str_contains($sql, "`element` = '{$row['names']}'"),
                // The menu item's link, as the step asks for it: the view's own, or with more after it.
                'menu' => str_contains($sql, 'FROM `jos_menu`') && (str_contains($sql, "`link` = '{$row['names']}'")
                    || preg_match("/`link` LIKE '([^']+)&%'/", $sql, $like) === 1 && str_starts_with($row['names'], $like[1] . '&')),
                default => false,
            };

            if ($named) {
                $out[] = (object) ['id' => $id, 'params' => $row['params']];
            }
        }

        return $out;
    }

    public function execute()
    {
        $sql = $this->replacePrefix((string) $this->sql);
        $this->ran[] = $sql;

        if (preg_match("/^UPDATE `jos_(extensions|menu)`\\s+SET `params` = '((?:[^'\\\\]|\\\\.)*)'\\s+WHERE `(?:extension_id|id)` = (\\d+)$/s", $sql, $m) === 1) {
            $this->rows[(int) $m[3]]['params'] = stripslashes($m[2]);
        }

        return true;
    }
}

// A release of its own, in a folder of its own: its Options declare the image fetch's time alone, its product view
// declares none of the retired keys, its product list view still declares the methods; no module.
$release = sys_get_temp_dir() . '/alfa-retired-settings-' . bin2hex(random_bytes(3));
ProcessEnd::folder($release);

foreach ([
    'administrator/config.xml' => '<config><fieldset name="media"><field name="media_fetch_timeout" type="number"/><field name="kept" type="text"/></fieldset></config>',
    'site/tmpl/item/default.xml' => '<metadata><fields name="params"><fieldset name="basic"><field name="show_title" type="radio"/></fieldset></fields></metadata>',
    'site/tmpl/items/default.xml' => '<metadata><fields name="params"><fieldset name="basic"><field name="item_methods" type="list"/></fieldset></fields></metadata>',
] as $path => $xml) {
    @mkdir(\dirname($release . '/' . $path), 0700, true);
    file_put_contents($release . '/' . $path, $xml);
}

$ownRelease = new class ($release) {
    public function __construct(private string $root)
    {
    }

    public function getManifest(): \SimpleXMLElement
    {
        return new \SimpleXMLElement('<extension><modules/></extension>');
    }

    public function getParent(): object
    {
        return new class ($this->root) {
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
$stored = [
    10 => ['table' => 'extensions', 'names' => 'com_alfa', 'params' => '{"item_methods":"1","media_fetch_timeout":"20","media_fetch_max_size":"8","kept":"yes"}'],
    11 => ['table' => 'menu', 'names' => 'index.php?option=com_alfa&view=item&id=5', 'params' => '{"item_methods":"0","show_title":"1"}'],
    12 => ['table' => 'menu', 'names' => 'index.php?option=com_alfa&view=items', 'params' => '{"item_methods":"1","layout":"grid"}'],
    13 => ['table' => 'menu', 'names' => 'index.php?option=com_alfa&view=itemsx', 'params' => '{"item_methods":"1"}'],
    14 => ['table' => 'menu', 'names' => 'index.php?option=com_content&view=item', 'params' => '{"item_methods":"1"}'],
];
$retire = static function (Places $db) use ($script, $ownRelease, $log): array {
    $container = new \Joomla\DI\Container();
    $container->share('DatabaseDriver', $db);
    Factory::$container = $container;
    $db->ran = [];
    $log->lines = [];
    $script->getMethod('retireSettings')->invoke($script->newInstanceWithoutConstructor(), $ownRelease);

    return ['rows' => $db->rows, 'ran' => $db->ran, 'log' => $log->lines];
};
$retired = $retire(new Places($stored));
$settings = static fn (array $run, int $id): array => json_decode($run['rows'][$id]['params'], true) ?? [];
$check('[RT1] ★ the Options lose the methods and the largest image fetched, which their config.xml no longer declares, and keep the fetch\'s time, which it still declares, and every other setting', $settings($retired, 10), ['media_fetch_timeout' => '20', 'kept' => 'yes']);
$check('[RT1] ★ a product menu item loses the methods its view no longer declares; a product list one keeps them, its view still declares them; another view\'s, another component\'s, not written', [
    $settings($retired, 11), $settings($retired, 12), $retired['rows'][13]['params'], $retired['rows'][14]['params'],
], [['show_title' => '1'], ['item_methods' => '1', 'layout' => 'grid'], $stored[13]['params'], $stored[14]['params']]);
$rtLogged = $retired['log'];
sort($rtLogged);
$check('[RT1] the maintenance log names the place and how many, never a value', $rtLogged, [
    'Update to 2.3.0: the settings the Options of com_alfa no longer declare were dropped from 1 of them.',
    'Update to 2.3.0: the settings the item menu items of com_alfa no longer declare were dropped from 1 of them.',
]);

// ── RT2 ─────────────────────────────────────────────────────────────────────
echo "RT2 the places' lists\n";
$check('[RT2] what goes from the Options, the menus and the modules', $script->getConstant('RETIRED_SETTINGS'), [
    'options' => ['item_methods', 'media_fetch_timeout', 'media_fetch_max_size'],
    'menus' => ['item_methods'],
    'modules' => ['cache', 'cache_time', 'cachemode', 'owncache', 'group_lengths'],
]);
$retiredAgain = $retire(new Places($retired['rows']));
$check('[RT2] run again: nothing written, nothing logged', [array_values(array_filter($retiredAgain['ran'], static fn (string $sql): bool => str_starts_with($sql, 'UPDATE'))), $retiredAgain['log']], [[], []]);

// ── RT3 ─────────────────────────────────────────────────────────────────────
echo "RT3 a switch that is now a choice\n";
$switches = static function (Modules $db) use ($script, $log): array {
    $container = new \Joomla\DI\Container();
    $container->share('DatabaseDriver', $db);
    Factory::$container = $container;
    $db->ran = [];
    $log->lines = [];
    $script->getMethod('switchesToChoices')->invoke($script->newInstanceWithoutConstructor());

    return ['rows' => $db->rows, 'ran' => $db->ran, 'log' => $log->lines];
};
$heldSwitches = [
    21 => ['module' => 'mod_alfa_filters', 'params' => '{"show_discount":true,"animation":"fromLeft"}'],
    22 => ['module' => 'mod_alfa_filters', 'params' => '{"show_discount":false}'],
    23 => ['module' => 'mod_alfa_filters', 'params' => '{"show_discount":1}'],
    24 => ['module' => 'mod_alfa_filters', 'params' => '{"show_discount":"0"}'],
    25 => ['module' => 'mod_alfa_filters', 'params' => '{"animation":"fromRight"}'],
    26 => ['module' => 'mod_custom', 'params' => '{"show_discount":true}'],
];
$kept = $switches(new Modules($heldSwitches));
$check('[RT3] ★ a Yes or No a filters module stored becomes its own Show or Hide, its other settings kept', [$params($kept, 21), $params($kept, 22), $params($kept, 23)], [
    ['show_discount' => '1', 'animation' => 'fromLeft'], ['show_discount' => '0'], ['show_discount' => '1'],
]);
$check('[RT3] ★ one stored as a choice already, one that holds none and a module of another type are not written; the log names the module and how many', [
    $kept['rows'][24]['params'], $kept['rows'][25]['params'], $kept['rows'][26]['params'], \count($writes($kept)), $kept['log'],
], [$heldSwitches[24]['params'], $heldSwitches[25]['params'], $heldSwitches[26]['params'], 3, ['Update to 2.3.0: the switches of mod_alfa_filters that are now a choice were kept as their own in 3 of its modules.']]);
$keptAgain = $switches(new Modules($kept['rows']));
$check('[RT3] run again: nothing written, nothing logged', [$writes($keptAgain), $keptAgain['log']], [[], []]);
$check('[RT3] the update runs it before the step that drops the settings that go', preg_match('/\$this->switchesToChoices\(\);\s*\$this->moveGroupLengths\(\);\s*\$this->retireSettings\(\$parent\);/', (string) file_get_contents($repository . '/script.php')), 1);

// ── RT4 ─────────────────────────────────────────────────────────────────────
echo "RT4 the options per group move onto the composer's rows\n";
$move = static function (Modules $db) use ($script, $log): array {
    $container = new \Joomla\DI\Container();
    $container->share('DatabaseDriver', $db);
    Factory::$container = $container;
    $db->ran = [];
    $log->lines = [];
    $script->getMethod('moveGroupLengths')->invoke($script->newInstanceWithoutConstructor());

    return ['rows' => $db->rows, 'ran' => $db->ran, 'log' => $log->lines];
};
$perGroup = [
    31 => ['module' => 'mod_alfa_filters', 'params' => '{"group_lengths":{"group_lengths0":{"group":"category","length":"5"},"group_lengths1":{"group":"field:3","length":"0"}},"filter_sections":"","animation":"fromLeft"}'],
    32 => ['module' => 'mod_alfa_filters', 'params' => '{"group_lengths":{"group_lengths0":{"group":"manufacturer","length":"12"}},"filter_sections":"{\\"order\\":[\\"label\\",\\"category\\"],\\"hidden\\":[\\"price\\"]}"}'],
    33 => ['module' => 'mod_alfa_filters', 'params' => '{"group_lengths":{"group_lengths0":{"group":"","length":"4"},"group_lengths1":{"group":"label","length":"many"}}}'],
    34 => ['module' => 'mod_alfa_filters', 'params' => '{"animation":"fromRight"}'],
    35 => ['module' => 'mod_custom', 'params' => '{"group_lengths":{"group_lengths0":{"group":"category","length":"5"}}}'],
];
$moved = $move(new Modules($perGroup));
$composerOf = static fn (array $run, int $id): array => json_decode((string) ($params($run, $id)['filter_sections'] ?? ''), true) ?? [];
$check('[RT4] ★ each group\'s number moves onto its row of the composer, the arrangement and the other settings kept', [
    $composerOf($moved, 31), $params($moved, 31)['animation'] ?? null, $composerOf($moved, 32),
], [['lengths' => ['category' => 5, 'field:3' => 0]], 'fromLeft', ['order' => ['label', 'category'], 'hidden' => ['price'], 'lengths' => ['manufacturer' => 12]]]);
$check('[RT4] ★ a row without a group or a number is not moved; a module without the list and a module of another type are not written; the log names how many', [
    $moved['rows'][33]['params'], $moved['rows'][34]['params'], $moved['rows'][35]['params'], \count($writes($moved)), $moved['log'],
], [$perGroup[33]['params'], $perGroup[34]['params'], $perGroup[35]['params'], 2, ['Update to 2.3.0: the options per group of 2 filters modules were moved onto their sections composer.']]);
require_once $moduleRoot . '/modules/mod_alfa_filters/src/Section/FilterSections.php';
$check('[RT4] ★ the module reads each moved number as the group\'s own', [
    \Alfa\Module\AlfaFilters\Site\Section\FilterSections::decode($params($moved, 31)['filter_sections'])['lengths'],
    \Alfa\Module\AlfaFilters\Site\Section\FilterSections::decode($params($moved, 32)['filter_sections'])['lengths'],
], [['category' => 5, 'field:3' => 0], ['manufacturer' => 12]]);
$movedAgain = $move(new Modules($moved['rows']));
$check('[RT4] run again: nothing written, nothing logged', [$writes($movedAgain), $movedAgain['log']], [[], []]);
$retiredLists = $uncache(new Modules($moved['rows']));
$check('[RT4] ★ the step that drops the settings that go then drops the list, which the manifest no longer declares; the composer stays', [
    array_key_exists('group_lengths', $params($retiredLists, 31)), array_key_exists('group_lengths', $params($retiredLists, 32)), array_key_exists('group_lengths', $params($retiredLists, 33)),
    $params($retiredLists, 31)['filter_sections'] ?? null,
], [false, false, false, $params($moved, 31)['filter_sections']]);
$check('[RT4] the update moves the numbers before that step', preg_match('/\$this->moveGroupLengths\(\);\s*\$this->retireSettings\(\$parent\);/', (string) file_get_contents($repository . '/script.php')), 1);

echo "\nretired settings: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

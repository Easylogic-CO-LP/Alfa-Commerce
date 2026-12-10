<?php

/**
 * A MAP OF ONE COLUMN BY ANOTHER READS A NULL AS NULL, EVERYWHERE THE SHOP READS ONE.
 *
 * Joomla's loadAssocList($key, $column) answers the whole row in place of a NULL value: read as a number it is 1, read
 * as text it is "Array" with a warning. KeyedColumn::read() is the one way the shop reads such a map, a NULL kept as
 * NULL. These arms pin the helper, that no shipped code calls loadAssocList() with a column any more, and the two
 * readings whose column may hold NULL and whose answer the helper changed.
 *
 * Every database arm runs on disposable fixtures of this run's own, written by SQL in this process's copies of the
 * tables they go to (tests/harness/ProcessSeam.php), the process sealed around the work.
 *
 *   [KC1] the helper: a NULL value is NULL where loadAssocList() answers the row; every other value, the keys, their
 *         order and a later row of the same key replacing an earlier one are as loadAssocList() gives them; a NULL key
 *         is the empty key; no row is an empty map; a query object reads as its text does.
 *   [KC2] no file the package ships (PackageHelper::enumerateShippedFiles()), tests aside, calls loadAssocList() with a
 *         column.
 *   [KC3] ★ the Categories list: a category whose parent is NULL stands at the top, depth 0, its path its own name,
 *         and the one inside it under it; loadAssocList() read the NULL parent as category 1.
 *   [KC4] ★ the Countries/Regions list: a place without a currency of its own, inside a place whose currency has no
 *         name, shows an empty inherited currency and raises no warning; loadAssocList() showed "Array".
 *   [T1]  ★ no row of the shop's changed and nothing was written outside this process's copies
 *         (ProcessSeam::untouched()); every table of the schema holds exactly the rows it held, read on a second
 *         connection, but those the shop writes on its own meanwhile (harness BackgroundTables), and no table of the
 *         run is left.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/catalog/keyed-column-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', dirname(__DIR__, 5));
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$skip = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

echo "A map of one column by another reads a NULL as NULL\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();

// [KC1] The helper over rows written in the query itself, in a fixed order: key 1 twice (the later value stands), key
// 2 with a NULL value, a NULL key.
echo "\nthe helper\n";
$rows = static fn (bool $nullKey): string => 'SELECT k, v FROM (SELECT 1 AS o, 1 AS k, ' . $db->quote('a') . ' AS v'
    . ' UNION ALL SELECT 2, 2, NULL UNION ALL SELECT 3, 1, ' . $db->quote('b')
    . ($nullKey ? ' UNION ALL SELECT 4, NULL, ' . $db->quote('c') : '') . ') AS t ORDER BY o';
$read = KeyedColumn::read(db: $db, query: $rows(true), key: 'k', column: 'v');
check('[KC1] a NULL value is NULL; a later row of a key replaces its value in its place; a NULL key is the empty key',
    [array_keys($read), array_values($read)], [[1, 2, ''], ['b', null, 'c']]);
$joomla = $db->setQuery($rows(false))->loadAssocList('k', 'v');
check('[KC1] where Joomla\'s loadAssocList() answers the whole row for the NULL value (why the helper is), every other value is the same',
    [\is_array($joomla[2] ?? null), $joomla[1] ?? null, KeyedColumn::read(db: $db, query: $rows(false), key: 'k', column: 'v')[1] ?? null], [true, 'b', 'b']);
check('[KC1] no row is an empty map; a query object reads as its text does',
    [
        KeyedColumn::read(db: $db, query: 'SELECT 1 AS k, 2 AS v FROM DUAL WHERE 1 = 0', key: 'k', column: 'v'),
        KeyedColumn::read(db: $db, query: $db->getQuery(true)->select(['1 AS ' . $db->quoteName('k'), 'NULL AS ' . $db->quoteName('v')]), key: 'k', column: 'v'),
    ],
    [[], [1 => null]]);

// [KC2] The shipped code, read with the PHP tokenizer: a call of loadAssocList() whose parentheses hold a comma at
// their own level, or a named column, is a call with a column.
echo "\nthe shipped code\n";
$withColumn = [];

try {
    foreach (array_keys(PackageHelper::enumerateShippedFiles(installRoot: JPATH_ROOT)) as $relative) {
        if (!str_ends_with($relative, '.php') || str_contains($relative, '/tests/')) {
            continue;
        }

        $tokens = token_get_all((string) file_get_contents(JPATH_ROOT . '/' . $relative));
        $count = \count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (!(\is_array($tokens[$i]) && $tokens[$i][0] === T_STRING && $tokens[$i][1] === 'loadAssocList')) {
                continue;
            }

            $depth = 0;
            $named = false;
            $comma = false;

            for ($j = $i + 1; $j < $count; $j++) {
                $text = \is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];

                if ($text === '(' || $text === '[') {
                    $depth++;
                } elseif ($text === ')' || $text === ']') {
                    $depth--;

                    if ($depth === 0) {
                        break;
                    }
                } elseif ($depth === 1 && $text === ',') {
                    $comma = true;
                } elseif ($depth === 1 && $text === 'column') {
                    $named = true;
                }
            }

            if ($comma || $named) {
                $withColumn[] = $relative . ':' . $tokens[$i][2];
            }
        }
    }
} catch (\Throwable $e) {
    $withColumn = ['error' => \get_class($e) . ': ' . $e->getMessage()];
}

check('[KC2] no shipped file calls loadAssocList() with a column: KeyedColumn::read() reads every such map', $withColumn, []);

$result = ['error' => 'not run'];
$warnings = [];
// The categories with their name tables, the currencies and the places, in this process's copies, sealed: the run's
// rows are written there alone. The name tables are listed before any copy exists.
ProcessSeam::engage($db, 'alfa_categories', 'alfa_currencies', 'alfa_places', ...array_keys(ProcessSeam::languageTables($db, 'alfa_categories')));
ProcessSeam::seal();

try {
    $run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
    $now = Factory::getDate()->toSql();

    // [KC3] A category of the run with a NULL parent (written NULL by SQL: the column takes it, a form never writes
    // it) and one inside it, named in every language table.
    $nameIn = static function (int $id, string $name) use ($db, $p, $run): void {
        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_categories\\_%'")->loadColumn() as $table) {
            if (preg_match('/^' . preg_quote($p, '/') . 'alfa_categories_[a-z]{2,3}_[a-z]{2,3}$/', $table) === 1) {
                $row = (object) ['id_category' => $id, 'name' => $name, 'alias' => 'kc-' . $id . '-' . $run];
                $db->insertObject($table, $row);
            }
        }
    };
    $outerRow = (object) ['parent_id' => 0, 'state' => 1, 'modified' => $now, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}'];
    $db->insertObject('#__alfa_categories', $outerRow, 'id');
    $outer = (int) $outerRow->id;
    $innerRow = (object) ['parent_id' => $outer, 'state' => 1, 'modified' => $now, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}'];
    $db->insertObject('#__alfa_categories', $innerRow, 'id');
    $inner = (int) $innerRow->id;

    if ($outer <= 0 || $inner <= 0) {
        throw new \RuntimeException('the run\'s categories were not written');
    }

    $nameIn($outer, 'KC outer ' . $run);
    $nameIn($inner, 'KC inner ' . $run);
    $db->setQuery("UPDATE `{$p}alfa_categories` SET parent_id = NULL WHERE id = {$outer}")->execute();
    $hasOne = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_categories` WHERE id = 1")->loadResult() === 1;
    $stamped = AlfaHelper::stampTreeRows(
        [(object) ['id' => $outer, 'name' => 'KC outer ' . $run], (object) ['id' => $inner, 'name' => 'KC inner ' . $run]],
        '#__alfa_categories',
        'name',
        '#__alfa_categories',
        'id_category',
    );
    $tree = array_map(static fn (object $row): array => [$row->depth, $row->path], $stamped);

    // [KC4] A currency of the run without a name, a place of the run with it, and a place inside that one without a
    // currency of its own; the Countries/Regions list's model reads the second by its id, in the order of the ids.
    $currencyRow = (object) ['decimal_separator' => ',', 'thousand_separator' => '.', 'state' => 1];
    $db->insertObject('#__alfa_currencies', $currencyRow, 'id');
    $currency = (int) $currencyRow->id;
    $countryRow = (object) ['code2' => 'QK', 'code3' => 'QKC', 'currency_id' => $currency, 'parent_id' => 0, 'state' => 1];
    $db->insertObject('#__alfa_places', $countryRow, 'id');
    $country = (int) $countryRow->id;
    $regionRow = (object) ['code2' => 'QK', 'code3' => 'QKR', 'currency_id' => 0, 'parent_id' => $country, 'state' => 1];
    $db->insertObject('#__alfa_places', $regionRow, 'id');
    $region = (int) $regionRow->id;

    if ($currency <= 0 || $country <= 0 || $region <= 0) {
        throw new \RuntimeException('the run\'s currency and places were not written');
    }

    $places = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Places', 'Administrator', ['ignore_request' => true]);
    $places->setState('filter.search', 'id:' . $region);
    $places->setState('list.ordering', 'id');
    $places->setState('list.direction', 'ASC');
    $places->setState('list.start', 0);
    $places->setState('list.limit', 0);
    // The warning a row read as text raises; any other passes on to PHP's own handling.
    set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
        if (!str_contains($message, 'Array to string conversion')) {
            return false;
        }

        $warnings[] = $message;

        return true;
    }, E_WARNING);

    try {
        $listed = $places->getItems() ?: [];
    } finally {
        restore_error_handler();
    }

    $inherited = array_map(static fn (object $row): array => [(int) $row->id, $row->currency_inherited ?? 'unset'], $listed);
    $result = ['tree' => $tree, 'hasOne' => $hasOne, 'run' => $run, 'inherited' => $inherited, 'region' => $region];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
}

if (isset($result['error'])) {
    check('the fixtures and the readings', $result, 'readings');
} else {
    echo "\nthe Categories list\n";
    echo '  note the shop ' . ($result['hasOne'] ? 'has' : 'has no') . " category 1, the one loadAssocList() put the category under\n";
    check('[KC3] ★ a category whose parent is NULL stands at the top, its path its own name; the one inside it under it',
        $result['tree'], [[0, 'KC outer ' . $result['run']], [1, 'KC outer ' . $result['run'] . ' / KC inner ' . $result['run']]]);

    echo "\nthe Countries/Regions list\n";
    check('[KC4] ★ a place inside a place whose currency has no name shows no inherited currency, not "Array"',
        $result['inherited'], [[$result['region'], '']]);
    check('[KC4] ★ and the read raises no "Array to string conversion" warning', $warnings, []);
}

echo "\nthe tables as they were\n";
check('[T1] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nkeyed column: {$pass} passed, {$fail} failed, {$skip} skipped\n";
exit($fail > 0 ? 1 : 0);

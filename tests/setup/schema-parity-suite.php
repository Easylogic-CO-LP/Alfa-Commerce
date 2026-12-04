<?php

/**
 * AN UPGRADED SHOP'S TABLES ARE THE TABLES A FRESH INSTALL MAKES.
 *
 * A column the install SQL changed without an update statement stayed as it was on every shop installed before: the
 * variants' weight, width, height and depth kept a default of 0 where the install SQL says NULL (inherit the product),
 * so every variant made there took four values of 0 of its own. This suite makes the install SQL's tables in the same
 * database under a scratch prefix and compares them with the shop's, every Alfa table, every column and every key, so
 * a drift is found on the shop it is on and cannot come back unseen.
 *
 *   [S1] ★ every table the install SQL makes is on the shop; the shop holds no Alfa table the install SQL does not make
 *        (the per-language tables a language adds are left out of both).
 *   [S2] ★ every column has the install SQL's type, nullability, default and extra (auto increment, on update).
 *   [S3] ★ every key has the install SQL's columns, order, uniqueness and prefix lengths.
 *   [S4] the variants' weight, width, height and depth are NULL by default; a new variant written by the generator
 *        holds NULL in every override in the statement itself, whatever the column's default.
 *
 * Writes only the scratch tables, removed at the end whatever happens. Run on a shop after an update (the demo):
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/schema-parity-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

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

echo "An upgraded shop's tables are the tables a fresh install makes\n" . str_repeat('=', 70) . "\n";

$db = Factory::getContainer()->get(DatabaseInterface::class);
$admin = JPATH_ADMINISTRATOR . '/components/com_alfa/';
$install = is_file($admin . 'sql/install.mysql.utf8.sql') ? (string) file_get_contents($admin . 'sql/install.mysql.utf8.sql') : '';

if ($install === '') {
    fwrite(STDERR, "The install SQL is not where an installed com_alfa keeps it.\n");
    exit(2);
}

$shopPrefix = $db->getPrefix();
$scratch = 'zzparity' . substr(bin2hex(random_bytes(3)), 0, 5) . '_';
$schema = (string) $db->setQuery('SELECT DATABASE()')->loadResult();
// A language's own copy of a table (#__alfa_items_en_gb) is made when the language is added, not by the install SQL.
$perLanguage = '/_[a-z]{2,3}_[a-z]{2,4}$/';

/** The Alfa tables under a prefix, their names without it. */
$tablesOf = static function (string $prefix) use ($db, $schema, $perLanguage): array {
    $names = $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName('TABLE_NAME'))
            ->from($db->quoteName('information_schema.TABLES'))
            ->where($db->quoteName('TABLE_SCHEMA') . ' = ' . $db->quote($schema))
            ->where($db->quoteName('TABLE_NAME') . ' LIKE ' . $db->quote(str_replace('_', '\_', $prefix) . 'alfa\_%')),
    )->loadColumn() ?: [];
    $names = array_map(static fn (string $name): string => substr($name, \strlen($prefix)), $names);
    $names = array_values(array_filter($names, static fn (string $name): bool => preg_match($perLanguage, $name) !== 1));
    sort($names);

    return $names;
};

/** A table's columns: name => type, nullability, default, extra. */
$columnsOf = static function (string $table) use ($db, $schema): array {
    $rows = $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName(['COLUMN_NAME', 'COLUMN_TYPE', 'IS_NULLABLE', 'COLUMN_DEFAULT', 'EXTRA']))
            ->from($db->quoteName('information_schema.COLUMNS'))
            ->where($db->quoteName('TABLE_SCHEMA') . ' = ' . $db->quote($schema))
            ->where($db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table)),
    )->loadAssocList() ?: [];
    $columns = [];

    foreach ($rows as $row) {
        $columns[$row['COLUMN_NAME']] = $row['COLUMN_TYPE'] . ' ' . ($row['IS_NULLABLE'] === 'YES' ? 'NULL' : 'NOT NULL')
            . ' DEFAULT ' . ($row['COLUMN_DEFAULT'] ?? 'NULL') . ($row['EXTRA'] !== '' ? ' ' . strtoupper($row['EXTRA']) : '');
    }

    ksort($columns);

    return $columns;
};

/** A table's keys: name => unique, its columns in order with their prefix lengths. */
$keysOf = static function (string $table) use ($db, $schema): array {
    $rows = $db->setQuery(
        $db->getQuery(true)
            ->select($db->quoteName(['INDEX_NAME', 'NON_UNIQUE', 'SEQ_IN_INDEX', 'COLUMN_NAME', 'SUB_PART']))
            ->from($db->quoteName('information_schema.STATISTICS'))
            ->where($db->quoteName('TABLE_SCHEMA') . ' = ' . $db->quote($schema))
            ->where($db->quoteName('TABLE_NAME') . ' = ' . $db->quote($table))
            ->order($db->quoteName(['INDEX_NAME', 'SEQ_IN_INDEX'])),
    )->loadAssocList() ?: [];
    $keys = [];

    foreach ($rows as $row) {
        $keys[$row['INDEX_NAME']] ??= ((int) $row['NON_UNIQUE'] === 0 ? 'UNIQUE ' : '') . '(';
        $keys[$row['INDEX_NAME']] .= ((int) $row['SEQ_IN_INDEX'] > 1 ? ', ' : '') . $row['COLUMN_NAME'] . ($row['SUB_PART'] !== null ? '(' . $row['SUB_PART'] . ')' : '');
    }

    $keys = array_map(static fn (string $key): string => $key . ')', $keys);
    ksort($keys);

    return $keys;
};

$drift = ['tables' => [], 'columns' => [], 'keys' => []];

try {
    // The install SQL's tables, and only its tables, under the scratch prefix: its rows and its statements on Joomla's
    // own tables are left out.
    foreach ($db->splitSql($install) as $statement) {
        if (preg_match('/^\s*CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?`#__alfa_/i', $statement) === 1) {
            $db->setQuery($db->replacePrefix($statement, $scratch))->execute();
        }
    }

    $fresh = $tablesOf($scratch);
    $shop = $tablesOf($shopPrefix);
    $drift['tables'] = ['missing on the shop' => array_values(array_diff($fresh, $shop)), 'only on the shop' => array_values(array_diff($shop, $fresh))];

    foreach (array_intersect($fresh, $shop) as $table) {
        $want = $columnsOf($scratch . $table);
        $got = $columnsOf($shopPrefix . $table);

        foreach (array_unique(array_merge(array_keys($want), array_keys($got))) as $column) {
            if (($want[$column] ?? null) !== ($got[$column] ?? null)) {
                $drift['columns'][] = "#__{$table}.{$column}: fresh " . ($want[$column] ?? '(none)') . ', shop ' . ($got[$column] ?? '(none)');
            }
        }

        $want = $keysOf($scratch . $table);
        $got = $keysOf($shopPrefix . $table);

        foreach (array_unique(array_merge(array_keys($want), array_keys($got))) as $key) {
            if (($want[$key] ?? null) !== ($got[$key] ?? null)) {
                $drift['keys'][] = "#__{$table} key {$key}: fresh " . ($want[$key] ?? '(none)') . ', shop ' . ($got[$key] ?? '(none)');
            }
        }
    }

    echo "S1 the tables\n";
    $check('[S1] ★ every table the install SQL makes is on the shop, and no other Alfa table', $drift['tables'], ['missing on the shop' => [], 'only on the shop' => []]);
    echo "\nS2 the columns\n";
    $check('[S2] ★ every column as a fresh install makes it', $drift['columns'], []);
    echo "\nS3 the keys\n";
    $check('[S3] ★ every key as a fresh install makes it', $drift['keys'], []);

    echo "\nS4 a variant's weight and sizes\n";
    $sizes = array_intersect_key($columnsOf($shopPrefix . 'alfa_item_combinations'), array_flip(['weight', 'width', 'height', 'depth']));
    $check('[S4] the variants\' weight and sizes are NULL by default', array_map(static fn (string $column): bool => str_contains($column, ' NULL DEFAULT NULL'), $sizes), ['depth' => true, 'height' => true, 'weight' => true, 'width' => true]);
    $writer = (string) file_get_contents($admin . 'src/Helper/ItemFieldsAdminHelper.php');
    $check('[S4] a new variant holds NULL in every override in the statement itself', str_contains($writer, "...array_fill(0, \\count(\$overrides), 'NULL'),") && str_contains($writer, '$overrides = array_keys(self::COMBINATION_OVERRIDE_CASTS);'), true);
} finally {
    foreach ($tablesOf($scratch) as $table) {
        $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($scratch . $table))->execute();
    }

    foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\_', $scratch) . '%'))->loadColumn() ?: [] as $left) {
        $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($left))->execute();
    }
}

echo "\nschema parity: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

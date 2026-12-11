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
 *        (left out of both: the per-language tables a language of the shop adds, by its code, such as _en_gb; and
 *        left out of the shop's: the tables an installed Alfa plugin's own SQL makes, those its own code names, as the
 *        Demo Pack makes #__alfa_demopack_notes when it first runs, and the log table the plugin base makes for an
 *        installed payment or shipment plugin, #__alfa_payments_<plugin>_logs).
 *   [S2] ★ every column has the install SQL's type, nullability, default and extra (auto increment, on update). The
 *        customer details (#__alfa_user_info) are the shop's own checkout fields beside their id and id_user: each
 *        field (#__alfa_form_fields, whatever its state) has its column, of the type its settings name, and no other
 *        column is there. A shop that deleted the Phone field and added a Surname field has no phone column and an
 *        epitheto one, as it should.
 *   [S3] ★ every key has the install SQL's columns, order, uniqueness and prefix lengths.
 *   [S4] the variants' weight, width, height and depth are NULL by default; a new variant written by the generator
 *        holds NULL in every override in the statement itself, whatever the column's default.
 *
 * The scratch tables are made through a second connection whose table prefix is the scratch one, so every #__ of a
 * statement, its REFERENCES too, names a scratch table; a named foreign key takes the scratch prefix as well, since its
 * name is unique in the whole database. Writes only the scratch tables, removed at the end whatever happens. Run on a
 * shop after an update (the demo):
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DefaultSeal.php';

// The default seal on Joomla's driver from its first statement: no class Joomla's own loaders do not know comes before
// this suite's first statement, so SuiteStart would attach it late (build 92: "seal began late after 2 statements").
\Joomla\CMS\Factory::getContainer();
DefaultSeal::begin();

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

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
// The install SQL's statements run through a connection of their own whose prefix is the scratch one: the shop's
// connection would put the shop's prefix in place of every #__ when the statement runs, whatever was done to it before.
$config = Factory::getContainer()->get('config');
// Watched by the default seal as every connection of the process's own (DefaultSeal::watched()): the scratch tables
// are its own, under a prefix of their own, never the shop's.
$scratchDb = DefaultSeal::watched((new DatabaseFactory())->getDriver((string) $config->get('dbtype'), [
    'host' => (string) $config->get('host'), 'user' => (string) $config->get('user'), 'password' => (string) $config->get('password'),
    'database' => (string) $config->get('db'), 'prefix' => $scratch,
]));
// A language's own copy of a table (#__alfa_items_en_gb) is made when the language is added, not by the install SQL:
// known by the codes of the shop's languages, content and installed (a name such as alfa_api_keys is not one).
$languageCodes = array_merge(
    $db->setQuery($db->getQuery(true)->select($db->quoteName('lang_code'))->from($db->quoteName('#__languages')))->loadColumn() ?: [],
    array_map('basename', glob(JPATH_SITE . '/language/*', GLOB_ONLYDIR) ?: []),
    array_map('basename', glob(JPATH_ADMINISTRATOR . '/language/*', GLOB_ONLYDIR) ?: []),
);
$suffixes = array_values(array_unique(array_filter(array_map(
    static fn (string $code): string => strtolower(str_replace('-', '_', trim($code))),
    $languageCodes,
), static fn (string $suffix): bool => preg_match('/^[a-z]{2,3}(_[a-z0-9]{2,8})+$/', $suffix) === 1)));
$perLanguage = $suffixes === [] ? '/(?!)/' : '/_(' . implode('|', array_map(static fn (string $suffix): string => preg_quote($suffix, '/'), $suffixes)) . ')$/';

// The Alfa tables of other extensions on the shop: those an installed Alfa plugin's own SQL makes, and the log table
// the plugin base (Plugin::getLogTableName()) makes for each installed payment or shipment plugin.
$othersTables = [];

foreach (glob(JPATH_PLUGINS . '/alfa-*/*/sql/{*.sql,*/*.sql}', GLOB_BRACE) ?: [] as $file) {
    preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?#__(alfa_\w+)`?/i', (string) file_get_contents($file), $made);
    array_push($othersTables, ...$made[1]);
}

foreach ($db->setQuery(
    $db->getQuery(true)
        ->select($db->quoteName(['folder', 'element']))
        ->from($db->quoteName('#__extensions'))
        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
        ->whereIn($db->quoteName('folder'), ['alfa-payments', 'alfa-shipments'], ParameterType::STRING),
)->loadAssocList() ?: [] as $plugin) {
    $othersTables[] = str_replace('-', '_', $plugin['folder']) . '_' . $plugin['element'] . '_logs';
}

// The tables an installed Alfa plugin's own code makes when it runs (the Demo Pack's #__alfa_demopack_notes): every
// #__alfa_ table its code names. A table of Alfa Commerce's own that a plugin names is in the install SQL already, so
// only the plugin's own are left out by this.
foreach ($db->setQuery(
    $db->getQuery(true)
        ->select($db->quoteName(['folder', 'element']))
        ->from($db->quoteName('#__extensions'))
        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
        ->where('(' . $db->quoteName('folder') . ' = ' . $db->quote('alfa') . ' OR ' . $db->quoteName('folder') . ' LIKE ' . $db->quote('alfa-%') . ')'),
)->loadAssocList() ?: [] as $plugin) {
    foreach (['src', 'services'] as $part) {
        $folder = JPATH_PLUGINS . '/' . $plugin['folder'] . '/' . $plugin['element'] . '/' . $part;

        if (!is_dir($folder)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all('/[\'"`]#__(alfa_[a-z0-9_]+)[\'"`]/', (string) file_get_contents($file->getPathname()), $named);
                array_push($othersTables, ...$named[1]);
            }
        }
    }
}

/**
 * The customer details' columns that are not the shop's checkout fields: a field without its column or with a column of
 * another type, and a column no field has. A field's column holds its settings' sql_type and takes NULL
 * (FormfieldModel); an integer type is compared without its display width, which MySQL 8 does not report.
 *
 * @param array<string, string> $columns The table's columns but id and id_user, as $columnsOf gives them.
 * @param list<array{field_name: string, params: string}> $fields The shop's checkout fields.
 *
 * @return list<string> One line per difference.
 */
$fieldColumnsDrift = static function (array $columns, array $fields): array {
    $type = static fn (string $definition): string => (string) preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', strtolower(trim($definition)));
    $drift = [];
    $named = [];

    foreach ($fields as $field) {
        $name = (string) $field['field_name'];
        $sqlType = (string) (json_decode((string) $field['params'], true)['sql_type'] ?? 'text');
        $named[$name] = true;
        $column = $columns[$name] ?? null;

        if ($column === null) {
            $drift[] = "#__alfa_user_info.{$name}: the checkout field {$name} has no column";
        } elseif (!str_starts_with($type($column), $type($sqlType) . ' null ')) {
            $drift[] = "#__alfa_user_info.{$name}: the checkout field {$name} is {$sqlType} NULL, its column {$column}";
        }
    }

    foreach (array_diff_key($columns, $named) as $name => $column) {
        $drift[] = "#__alfa_user_info.{$name}: a column no checkout field has, {$column}";
    }

    return $drift;
};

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
    $made = 0;

    foreach ($db->splitSql($install) as $statement) {
        if (preg_match('/^\s*CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?`#__alfa_/i', $statement) === 1) {
            $scratchDb->setQuery(preg_replace('/\bCONSTRAINT\s+`([^`]+)`/i', 'CONSTRAINT `' . $scratch . '$1`', $statement))->execute();
            $made++;
        }
    }

    $scratchMade = \count($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\_', $scratch) . '%'))->loadColumn() ?: []);
    $fresh = $tablesOf($scratch);
    $shop = $tablesOf($shopPrefix);
    $drift['tables'] = [
        'missing on the shop' => array_values(array_diff($fresh, $shop)),
        'only on the shop' => array_values(array_diff($shop, $fresh, $othersTables)),
    ];

    foreach (array_intersect($fresh, $shop) as $table) {
        $want = $columnsOf($scratch . $table);
        $got = $columnsOf($shopPrefix . $table);

        // The customer details beside their id and id_user are the shop's checkout fields, judged by those fields.
        if ($table === 'alfa_user_info') {
            $fields = $db->setQuery(
                $db->getQuery(true)->select($db->quoteName(['field_name', 'params']))->from($db->quoteName('#__alfa_form_fields')),
            )->loadAssocList() ?: [];
            array_push($drift['columns'], ...$fieldColumnsDrift(array_diff_key($got, ['id' => 0, 'id_user' => 0]), $fields));
            $want = array_intersect_key($want, ['id' => 0, 'id_user' => 0]);
            $got = array_intersect_key($got, ['id' => 0, 'id_user' => 0]);
        }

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
    $check('[S1] every table the install SQL makes is made under the scratch prefix, none under the shop\'s', [$made > 100, $scratchMade], [true, $made]);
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
    $scratchDb->disconnect();
    // A scratch table another one's foreign key names drops only with the checks off, on this connection alone.
    $db->setQuery('SET FOREIGN_KEY_CHECKS = 0')->execute();

    try {
        foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\_', $scratch) . '%'))->loadColumn() ?: [] as $left) {
            $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($left))->execute();
        }
    } finally {
        $db->setQuery('SET FOREIGN_KEY_CHECKS = 1')->execute();
    }
}

echo "\nschema parity: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

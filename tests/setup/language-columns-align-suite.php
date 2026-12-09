<?php

/**
 * EVERY LANGUAGE TABLE HOLDS THE COLUMNS THIS RELEASE MAKES, ON AN UPDATED SHOP AS ON A NEW ONE.
 *
 * Build 72's comparison of a new shop with an updated one: the statuses' en-GB table, which the install SQL makes,
 * held its two names NULL by default on the new shop, where the language sync makes them '' and NOT NULL, as it made
 * them on the updated shop; and the checkout fields' en-GB table of the updated shop, made before 2.0.0, held a meta
 * title and a meta description no release has (build 73: the item fields' en-GB table an alias). The language sync now
 * leaves every language table with exactly the columns the release makes (MultilingualHelper::alignLangSchema(), from
 * SyncHelper::syncLanguageSchema()), with no list of names, and the install SQL writes each language column as the
 * sync does.
 *
 *   [LA1] ★ a name NULL by default becomes VARCHAR(255) NOT NULL DEFAULT '', its empty values '' first; a description
 *         that is a VARCHAR becomes LONGTEXT NULL; a column already right is not touched, in MySQL's words and
 *         MariaDB's
 *   [LA2] ★ a column the release does not make goes from every language table of its base, whatever its language,
 *         when it holds no value; one holding a value of the shop's is kept as it is and named in the result and the
 *         maintenance log, and so is one of the table's primary key; a column the base declares stays
 *   [LA3] ★ a name holding a text longer than 255 characters is kept as it is and named, never cut
 *   [LA4] run again: nothing changes
 *   [LA5] another base's language tables, and the base itself, are not touched
 *   [LA6] inside an open transaction: refused before any change, nothing changes
 *   [LA7] the language sync runs it for every base it makes language tables of, with the key and the fields it makes
 *         them with, and names no column of its own: the checkout fields' meta title and meta description, which no
 *         form declares, go as any other column the release does not make
 *   [LA8] ★ the install SQL writes each column of its language tables as the language sync makes it
 *
 * A database of its own in memory: nothing connects, nothing is written.
 *
 *   php tests/setup/language-columns-align-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/language-columns-align-suite.php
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

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';

// The component's classes: the repository's, or the site's.
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) . '/administrator/src' : JPATH_ADMINISTRATOR . '/components/com_alfa/src');

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\Database\Mysqli\MysqliDriver;

$locate = static function (string $inRepository, string $onSite) use ($docroot): string {
    $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

    return is_file($file) ? $file : '';
};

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

/**
 * Tables in memory: each column's type, nullability and default as information_schema states them, the rows, and what
 * was run, in order. Joomla's own driver quotes and puts in the prefix; nothing connects. A column made NOT NULL while
 * a row holds NULL, or narrower than a text it holds, is refused, as MySQL refuses it.
 */
final class LanguageTables extends MysqliDriver
{
    /** @var list<string> */
    public array $ran = [];

    /**
     * @param array<string, array{cols: array<string, array{0: string, 1: string, 2: ?string, 3?: string}>, rows: list<array<string, ?string>>}> $tables
     *        Table => its columns (column => [COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY]) and rows.
     */
    public function __construct(public array $tables)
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

    public function loadColumn($offset = 0)
    {
        return str_starts_with((string) $this->sql, 'SHOW TABLES') ? array_keys($this->tables) : [];
    }

    public function loadAssocList($key = '', $column = null)
    {
        preg_match("/TABLE_NAME = '(\\w+)'/", (string) $this->sql, $m);
        $out = [];

        foreach ($this->tables[$m[1] ?? '']['cols'] ?? [] as $name => $column) {
            $out[] = ['COLUMN_NAME' => $name, 'COLUMN_TYPE' => $column[0], 'IS_NULLABLE' => $column[1], 'COLUMN_DEFAULT' => $column[2], 'COLUMN_KEY' => $column[3] ?? ''];
        }

        return $out;
    }

    public function loadResult()
    {
        preg_match('/CHAR_LENGTH\(`(\w+)`\)\), 0\) FROM `(\w+)`/', (string) $this->sql, $m);

        return (string) max([0, ...array_map(static fn (array $row): int => mb_strlen((string) ($row[$m[1]] ?? '')), $this->tables[$m[2]]['rows'] ?? [])]);
    }

    public function execute()
    {
        $sql = $this->replacePrefix((string) $this->sql);
        $this->ran[] = $sql;

        if (preg_match("/^UPDATE `(\\w+)` SET `(\\w+)` = '' WHERE `\\w+` IS NULL$/", $sql, $m) === 1) {
            foreach ($this->tables[$m[1]]['rows'] as $i => $row) {
                $this->tables[$m[1]]['rows'][$i][$m[2]] ??= '';
            }

            return true;
        }

        if (preg_match('/^ALTER TABLE `(\w+)` DROP COLUMN `(\w+)`$/', $sql, $m) === 1) {
            unset($this->tables[$m[1]]['cols'][$m[2]]);

            foreach ($this->tables[$m[1]]['rows'] as $i => $row) {
                unset($this->tables[$m[1]]['rows'][$i][$m[2]]);
            }

            return true;
        }

        if (preg_match('/^ALTER TABLE `(\w+)` MODIFY `(\w+)` (.+)$/', $sql, $m) === 1) {
            if (!isset($this->tables[$m[1]]['cols'][$m[2]])) {
                throw new RuntimeException('Unknown column');
            }


            if ($m[3] === 'LONGTEXT NULL') {
                $this->tables[$m[1]]['cols'][$m[2]] = ['longtext', 'YES', null];

                return true;
            }

            if ($m[3] === "VARCHAR(255) NOT NULL DEFAULT ''") {
                foreach ($this->tables[$m[1]]['rows'] as $row) {
                    if (($row[$m[2]] ?? null) === null) {
                        throw new RuntimeException('Invalid use of NULL value');
                    }

                    if (mb_strlen((string) $row[$m[2]]) > 255) {
                        throw new RuntimeException('Data too long for column');
                    }
                }

                $this->tables[$m[1]]['cols'][$m[2]] = ['varchar(255)', 'NO', ''];

                return true;
            }
        }

        throw new RuntimeException('Not a statement of the language tables: ' . $sql);
    }
}

/** The log, in memory: what the helper wrote to it. */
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
        $this->lines[] = $entry->message;
    }
}

$log = new LogLines();
Log::setInstance($log);

/** One run of the alignment over these tables: what it returned, ran and logged, and the tables after it. */
$align = static function (LanguageTables $db, string $base, string $key, array $fields, int $depth = 0) use ($log): array {
    $container = new \Joomla\DI\Container();
    $container->share('DatabaseDriver', $db);
    Factory::$container = $container;
    (new ReflectionProperty(MultilingualHelper::class, 'tableList'))->setValue(null, null);
    (new ReflectionProperty(MysqliDriver::class, 'transactionDepth'))->setValue($db, $depth);
    $db->ran = [];
    $log->lines = [];

    try {
        $summary = MultilingualHelper::alignLangSchema(tableName: $base, primaryColumnName: $key, fields: $fields);
    } catch (RuntimeException $e) {
        $summary = ['refused' => str_contains($e->getMessage(), 'open transaction')];
    }

    return ['summary' => $summary, 'ran' => $db->ran, 'log' => $log->lines, 'tables' => $db->tables];
};

echo "Every language table holds the columns this release makes\n" . str_repeat('=', 70) . "\n";

$long = str_repeat('x', 300);
$shop = static fn (): LanguageTables => new LanguageTables([
    'jos_alfa_orders_statuses' => ['cols' => ['id' => ['int(11) unsigned', 'NO', null]], 'rows' => []],
    // As the install SQL made it on every shop installed from a release: the names NULL by default, one of them empty.
    'jos_alfa_orders_statuses_en_gb' => ['cols' => [
        'id_orderstatus' => ['int(11) unsigned', 'NO', null],
        'name' => ['varchar(255)', 'YES', null],
        'email_positions_customer' => ['longtext', 'YES', null],
        'name_customer' => ['varchar(255)', 'YES', 'NULL'],
    ], 'rows' => [
        ['id_orderstatus' => '1', 'name' => 'Pending', 'email_positions_customer' => null, 'name_customer' => null],
        ['id_orderstatus' => '2', 'name' => null, 'email_positions_customer' => null, 'name_customer' => 'Sent'],
    ]],
    // As the language sync made it, MariaDB's words: nothing to do.
    'jos_alfa_orders_statuses_el_gr' => ['cols' => [
        'id_orderstatus' => ['int(11) unsigned', 'NO', null],
        'name' => ['varchar(255)', 'NO', "''"],
        'email_positions_customer' => ['longtext', 'YES', 'NULL'],
        'name_customer' => ['varchar(255)', 'NO', "''"],
    ], 'rows' => [['id_orderstatus' => '1', 'name' => 'Σε αναμονή', 'email_positions_customer' => null, 'name_customer' => '']]],
    'jos_alfa_form_fields' => ['cols' => ['id' => ['int(11) unsigned', 'NO', null], 'meta_title' => ['varchar(255)', 'YES', null]], 'rows' => []],
    // Made before 2.0.0: a meta title and description no release has, both empty, a description made VARCHAR, and a
    // column no release makes that holds a value of the shop's.
    'jos_alfa_form_fields_en_gb' => ['cols' => [
        'id_formfield' => ['int(11) unsigned', 'NO', null],
        'name' => ['varchar(255)', 'NO', ''],
        'field_label' => ['varchar(1000)', 'NO', ''],
        'field_description' => ['varchar(255)', 'NO', ''],
        'meta_title' => ['varchar(255)', 'NO', ''],
        'meta_desc' => ['text', 'YES', null],
        'plugin_hint' => ['varchar(255)', 'NO', ''],
    ], 'rows' => [['id_formfield' => '1', 'name' => 'Full name', 'field_label' => $long, 'field_description' => 'Help', 'meta_title' => '', 'meta_desc' => null, 'plugin_hint' => 'kept']]],
    // A language no longer published: its table is aligned all the same. An empty column no release makes is part of
    // its primary key.
    'jos_alfa_form_fields_de_de' => ['cols' => [
        'id_formfield' => ['int(11) unsigned', 'NO', null, 'PRI'],
        'name' => ['varchar(255)', 'NO', ''],
        'meta_title' => ['varchar(255)', 'NO', ''],
        'legacy_key' => ['int(11)', 'NO', null, 'PRI'],
    ], 'rows' => []],
    // Another base whose name begins the same.
    'jos_alfa_form_fields_usergroups' => ['cols' => ['field_id' => ['int(11)', 'NO', null], 'meta_title' => ['varchar(255)', 'YES', null]], 'rows' => []],
    'jos_alfa_form_field_groups_en_gb' => ['cols' => ['id_formfieldgroup' => ['int(11) unsigned', 'NO', null], 'name' => ['varchar(255)', 'YES', null]], 'rows' => []],
]);

// ── LA1 ─────────────────────────────────────────────────────────────────────
echo "LA1 a column of another definition takes the language tables' own\n";
$statusFields = ['name', 'name_customer', 'email_positions_customer'];
$run = $align($shop(), '#__alfa_orders_statuses', 'id_orderstatus', $statusFields);
$check('[LA1] ★ the names become VARCHAR(255) NOT NULL DEFAULT \'\', their empty values \'\' first; the positions stay LONGTEXT NULL',
    [$run['tables']['jos_alfa_orders_statuses_en_gb']['cols'], array_column($run['tables']['jos_alfa_orders_statuses_en_gb']['rows'], 'name'), array_column($run['tables']['jos_alfa_orders_statuses_en_gb']['rows'], 'name_customer')],
    [['id_orderstatus' => ['int(11) unsigned', 'NO', null], 'name' => ['varchar(255)', 'NO', ''], 'email_positions_customer' => ['longtext', 'YES', null], 'name_customer' => ['varchar(255)', 'NO', '']], ['Pending', ''], ['', 'Sent']]);
$check('[LA1] ★ said in the result and the maintenance log, each column of each table once; the table already right is not touched',
    [$run['summary'], \count($run['log']), array_values(array_filter($run['ran'], static fn (string $sql): bool => str_contains($sql, '_el_gr')))],
    [['aligned' => ['jos_alfa_orders_statuses_en_gb.name', 'jos_alfa_orders_statuses_en_gb.name_customer'], 'dropped' => [], 'kept' => []], 2, []]);

// ── LA2, LA3 ────────────────────────────────────────────────────────────────
echo "LA2 a column the release does not make goes, from every language, unless a value would be lost\n";
$fieldFields = ['name', 'field_label', 'field_description'];
$run = $align($shop(), '#__alfa_form_fields', 'id_formfield', $fieldFields);
$check('[LA2] ★ the empty meta title and description go from the en-GB and the de-DE tables; the column holding the shop\'s value and the one of the primary key stay',
    [array_keys($run['tables']['jos_alfa_form_fields_en_gb']['cols']), array_keys($run['tables']['jos_alfa_form_fields_de_de']['cols']), $run['summary']['dropped'], $run['tables']['jos_alfa_form_fields_en_gb']['rows'][0]['plugin_hint']],
    [['id_formfield', 'name', 'field_label', 'field_description', 'plugin_hint'], ['id_formfield', 'name', 'legacy_key'], ['jos_alfa_form_fields_en_gb.meta_title', 'jos_alfa_form_fields_en_gb.meta_desc', 'jos_alfa_form_fields_de_de.meta_title'], 'kept']);
$named = static fn (array $run, string $column): int => \count(array_filter($run['log'], static fn (string $line): bool => str_contains($line, '"' . $column . '"') && str_contains($line, 'no longer has the column')));
$check('[LA2] ★ each column kept is named in the result and once in the maintenance log; each dropped one is logged',
    [$run['summary']['kept'], $named($run, 'plugin_hint'), $named($run, 'legacy_key'), \count(array_filter($run['log'], static fn (string $line): bool => str_contains($line, '] Dropped column') && str_contains($line, 'held no value')))],
    [['jos_alfa_form_fields_en_gb.plugin_hint', 'jos_alfa_form_fields_en_gb.field_label', 'jos_alfa_form_fields_de_de.legacy_key'], 1, 1, 3]);
$declared = $align($shop(), '#__alfa_form_fields', 'id_formfield', [...$fieldFields, 'meta_title']);
$check('[LA2] a column the base declares stays, in every language',
    [isset($declared['tables']['jos_alfa_form_fields_en_gb']['cols']['meta_title']), array_keys($declared['tables']['jos_alfa_form_fields_de_de']['cols']), $declared['summary']['dropped'] ?? null],
    [true, ['id_formfield', 'name', 'meta_title', 'legacy_key'], ['jos_alfa_form_fields_en_gb.meta_desc']]);
$check('[LA2] the description that was a VARCHAR becomes LONGTEXT NULL, its text kept',
    [$run['tables']['jos_alfa_form_fields_en_gb']['cols']['field_description'], $run['tables']['jos_alfa_form_fields_en_gb']['rows'][0]['field_description']],
    [['longtext', 'YES', null], 'Help']);

echo "LA3 a longer text is never cut\n";
$check('[LA3] ★ a label of 300 characters keeps its column as it is and its text whole, and is named in the result and the log',
    [$run['tables']['jos_alfa_form_fields_en_gb']['cols']['field_label'], mb_strlen($run['tables']['jos_alfa_form_fields_en_gb']['rows'][0]['field_label']), $run['summary']['kept'], \count(array_filter($run['log'], static fn (string $line): bool => str_contains($line, 'field_label') && str_contains($line, 'longer than 255')))],
    [['varchar(1000)', 'NO', ''], 300, ['jos_alfa_form_fields_en_gb.plugin_hint', 'jos_alfa_form_fields_en_gb.field_label', 'jos_alfa_form_fields_de_de.legacy_key'], 1]);

// ── LA4, LA5 ────────────────────────────────────────────────────────────────
echo "LA4 run again\n";
$db = $shop();
$align($db, '#__alfa_orders_statuses', 'id_orderstatus', $statusFields);
$align($db, '#__alfa_form_fields', 'id_formfield', $fieldFields);
$again = [$align($db, '#__alfa_orders_statuses', 'id_orderstatus', $statusFields), $align($db, '#__alfa_form_fields', 'id_formfield', $fieldFields)];
$check('[LA4] nothing more changes: no statement but the reads, the columns kept still kept and named',
    [array_values(array_filter([...$again[0]['ran'], ...$again[1]['ran']], static fn (string $sql): bool => !str_starts_with($sql, 'SELECT'))), $again[0]['summary']['aligned'], $again[1]['summary']['dropped'], $again[1]['summary']['kept']],
    [[], [], [], ['jos_alfa_form_fields_en_gb.plugin_hint', 'jos_alfa_form_fields_en_gb.field_label', 'jos_alfa_form_fields_de_de.legacy_key']]);

echo "LA5 nothing of another base\n";
$check('[LA5] the base table, the usergroups table and the field groups\' language table are as they were',
    [$db->tables['jos_alfa_form_fields'], $db->tables['jos_alfa_form_fields_usergroups'], $db->tables['jos_alfa_form_field_groups_en_gb']],
    [$shop()->tables['jos_alfa_form_fields'], $shop()->tables['jos_alfa_form_fields_usergroups'], $shop()->tables['jos_alfa_form_field_groups_en_gb']]);

// ── LA6 ─────────────────────────────────────────────────────────────────────
echo "LA6 inside an open transaction\n";
$run = $align($shop(), '#__alfa_orders_statuses', 'id_orderstatus', $statusFields, 1);
$check('[LA6] refused before any change: nothing ran but the reads, the table as it was',
    [$run['summary'], array_values(array_filter($run['ran'], static fn (string $sql): bool => !str_starts_with($sql, 'SELECT'))), $run['tables']['jos_alfa_orders_statuses_en_gb']],
    [['refused' => true], [], $shop()->tables['jos_alfa_orders_statuses_en_gb']]);

// ── LA7 ─────────────────────────────────────────────────────────────────────
echo "LA7 the language sync runs it\n";
$sync = (string) file_get_contents((string) (new ReflectionClass(SyncHelper::class))->getFileName());
$body = substr($sync, (int) strpos($sync, 'public static function syncLanguageSchema('), 4000);
$form = (string) file_get_contents($locate('administrator/forms/formfield.xml', 'administrator/components/com_alfa/forms/formfield.xml'));
$check('[LA7] every base the sync makes language tables of is aligned in the same loop, with its key and its fields, and no column named by the sync',
    [preg_match('/foreach \(\$schema as \$table => \$definition\) \{.*?ensureLangSchema\(.*?\+ MultilingualHelper::alignLangSchema\(\s*tableName:\s+\$table,\s*primaryColumnName: \$definition\[\'pk\'\],\s*fields:\s+\$definition\[\'fields\'\],\s*\);/s', $body), \defined(SyncHelper::class . '::REMOVED_LANGUAGE_COLUMNS')],
    [1, false]);
$check('[LA7] no form declares the checkout fields\' meta title or description', [str_contains($form, 'name="meta_title"'), str_contains($form, 'name="meta_desc"')], [false, false]);

// ── LA8 ─────────────────────────────────────────────────────────────────────
echo "LA8 the install SQL writes them as the sync does\n";
$install = (string) file_get_contents($locate('administrator/sql/install.mysql.utf8.sql', 'administrator/components/com_alfa/sql/install.mysql.utf8.sql'));
$typeOf = new ReflectionMethod(MultilingualHelper::class, 'columnTypeForField');
$differ = [];
$seen = 0;

preg_match_all('/CREATE TABLE IF NOT EXISTS `(#__alfa_\w+_[a-z]{2,3}_[a-z]{2,4})` \((.*?)\n\) ENGINE/s', $install, $tables, PREG_SET_ORDER);

foreach ($tables as [, $table, $create]) {
    preg_match('/PRIMARY KEY \(`(\w+)`\)/', $create, $key);
    preg_match_all('/^  `(\w+)` ([^\n]*?),?$/m', $create, $columns, PREG_SET_ORDER);

    foreach ($columns as [, $column, $definition]) {
        if ($column === ($key[1] ?? '')) {
            continue;
        }

        $seen++;
        $want = strtolower((string) $typeOf->invoke(null, $column));
        $got = strtolower((string) preg_replace('/^longtext DEFAULT NULL$/i', 'longtext null', $definition));

        if ($got !== $want) {
            $differ[] = "{$table}.{$column}: {$definition}";
        }
    }
}

$check('[LA8] ★ every column of the install SQL\'s language tables (the checkout fields\' and the statuses\', 7) is written as the sync makes it', [$seen, $differ], [7, []]);

echo "\nlanguage columns align: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

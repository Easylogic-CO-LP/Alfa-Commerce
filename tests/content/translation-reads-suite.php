<?php

/**
 * A RECORD'S TEXT THAT CANNOT BE READ IS AN ERROR THAT NAMES IT; A LANGUAGE THE SYNC HAS NOT REACHED READS AS ONE WITH NO TEXTS.
 *
 * MultilingualHelper reads one text of one record two ways: getTranslatedValue(), in the page's language and then the
 * default language's, in one statement (the links the router builds, an order's and a payment's method names, the
 * REST API, the names the administrator shows), and getFieldTranslations(), in every content language as stored (the
 * boxes of the lists' inline editor, every one of which Save writes back). A read the database refused was taken for a
 * text that is not there: the links to the record were built with its number, an order kept "Payment Method 5" as its
 * method's name, and the inline editor showed an empty box that Save wrote over the stored text. Now a refused read is
 * an error that names the field, the record and the tables, and nothing of it is remembered. A language whose table, or
 * whose table's column, the language sync has not made yet is still read as one with no texts, quietly, as before. A
 * field the default language's own table has no column for is an error that names the table and the field: no
 * language can hold a text of it.
 *
 *   [TR1] ★ a read the database refuses (getTranslatedValue): an error that names the field, the record and the tables
 *         it reads, not an empty text; and nothing is remembered of it: once the database answers, the same read gives
 *         the text.
 *   [TR2] ★ the inline editor's boxes (getFieldTranslations) when one language's read is refused: an error that names
 *         the table, not an empty box that Save would write over the stored text.
 *   [TR3] ★ a language's table without the column yet (the sync has not added it there): its box is empty and the read
 *         moves on to the default language's text, with no error and no log line.
 *   [TR4] ★ the default language's own table without the column: an error that names the table and the field, from
 *         both reads, for a field the table translates whose column the sync never added and for a field no table
 *         translates.
 *   [TR5] ★ a content language added later, whose tables the sync has not made yet: its names and aliases read as the
 *         default language's and its boxes are empty, with no error and no log line.
 *   [TR6] a message that names a record (recordLabel()): a refused read names it by its number and writes the failure
 *         to the log.
 *   [TR7] ★ a column the language sync adds in the same request is read: the columns read before it are read again.
 *   [TR8] ★ the two readers that kept an empty name: a payment's method name in the ledger, and a document type's
 *         label, are an error when the read is refused, not an empty name stored with the payment or a label made up
 *         from the type's alias.
 *   [TR9] ★ a document type's names as a notification carries them (DocumentHelper::typeText()): a refused read is an
 *         error that names the table, not a name made up from the type's alias in their place.
 *   [TR10] ★ a quick edit of a product's name into a content language whose tables the sync has not made yet makes
 *         that language's table whole, with every field the products translate (the one schema the sync makes the
 *         tables from), not a table with the name's columns alone; the name is stored in it.
 *
 * Joomla's administrator application. On a site whose database is MySQL (an installed copy), the site's own database
 * server: the run makes its tables under a table prefix of its own (ztrans, six letters and digits of its own, and _)
 * and drops them when it ends; tables a stopped run left are dropped first. No table of the shop is read or written.
 * The log lines of the run go to a folder of its own, removed when it ends. In this repository, SQLite 3.24 or later in
 * memory, with the statements of MySQL's the reads and the quick edit's save speak (SHOW TABLES, SHOW COLUMNS, the
 * column list of information_schema, a language table's CREATE TABLE and the row's INSERT ... ON DUPLICATE KEY UPDATE)
 * said in SQLite's words. Both are the run kept apart of tests/harness/IsolatedRun.php.
 *
 *   php tests/content/translation-reads-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/translation-reads-suite.php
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
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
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

echo "A record's texts read in a language\n" . str_repeat('=', 70) . "\n";

// The run's configuration: on a site the site's own, for its database server, with the values below set over it.
$settings = ['secret' => 'translation-reads-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'session_metadata' => false];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=items';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasInlineEditTrait;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualAliasConfig;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Log\LogEntry;
use Joomla\Database\QueryMonitorInterface;

/**
 * The database refusing the statements that match a pattern, as a server refuses one it cannot run: the statement
 * fails when it is sent, the others run.
 */
final class RefusedStatements implements QueryMonitorInterface
{
    public function __construct(private readonly string $pattern)
    {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if (preg_match($this->pattern, trim($sql)) === 1) {
            throw new RuntimeException('Refused by the run: ' . substr(trim($sql), 0, 60));
        }
    }

    public function stopQuery(): void
    {
    }
}

// The run's database and configuration, the run's values over the site's (IsolatedRun).
$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'ztrans', settings: $settings);
$db = $run->db;
$container = \Joomla\CMS\Factory::getContainer();

// The run's records. Three content languages: English, the default, Greek, and French, added later: the sync has not
// made its tables. Products: 1 Wool scarf, in English and in Greek; 2 Felt hat, in English only. Manufacturer 1, whose
// Greek table has no alias column yet. Category 1, whose English table, the default language's, has no alias column:
// the sync never gave it one. Payment 1, Bank transfer. Tax 1, VAT, before its description is translated. Document
// type 1, sales.invoice. The products' own table, as far as a quick edit's save reads it. On MySQL in its utf8mb4, as
// Joomla makes its own tables.
$own = $run->options;
$texts = static fn (string $table, string $key, array $columns): string => 'CREATE TABLE `#__' . $table . '` (`' . $key . '` INTEGER NOT NULL, '
    . implode(', ', array_map(static fn (string $column): string => '`' . $column . '` VARCHAR(255) NULL', $columns))
    . ', PRIMARY KEY (`' . $key . '`))' . $own;
$rows = static fn (string $table, array $values): string => 'INSERT INTO `#__' . $table . '` VALUES '
    . implode(', ', array_map(static fn (array $row): string => '(' . implode(', ', array_map(
        static fn (int|string $value): string => \is_int($value) ? (string) $value : $db->quote($value),
        $row,
    )) . ')', $values));

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `type` VARCHAR(20), `element` VARCHAR(100), `params` TEXT)' . $own,
    'CREATE TABLE `#__alfa_document_types` (`id` INTEGER PRIMARY KEY, `alias` VARCHAR(100), `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__alfa_items` (`id` INTEGER PRIMARY KEY)' . $own,
    $texts('alfa_items_en_gb', 'id_item', ['name', 'alias']),
    $texts('alfa_items_el_gr', 'id_item', ['name', 'alias']),
    $texts('alfa_manufacturers_en_gb', 'id_manufacturer', ['name', 'alias']),
    $texts('alfa_manufacturers_el_gr', 'id_manufacturer', ['name']),
    $texts('alfa_categories_en_gb', 'id_category', ['name']),
    $texts('alfa_categories_el_gr', 'id_category', ['name', 'alias']),
    $texts('alfa_payments_en_gb', 'id_payment', ['name']),
    $texts('alfa_taxes_en_gb', 'id_tax', ['name']),
    $texts('alfa_taxes_el_gr', 'id_tax', ['name']),
    $texts('alfa_taxes_fr_fr', 'id_tax', ['name']),
    $texts('alfa_document_types_en_gb', 'id_document_type', ['name']),
    $rows('languages', [[1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1],
        [2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2], [3, 0, 'fr-FR', 'French', 'Français', 'fr', 'fr_fr', '', '', '', '', 1, 1, 3]]),
    $rows('extensions', [[1, 'component', 'com_languages', json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]]),
    $rows('alfa_document_types', [[1, 'sales.invoice', 1]]),
    $rows('alfa_items', [[1], [2]]),
    $rows('alfa_items_en_gb', [[1, 'Wool scarf', 'wool-scarf'], [2, 'Felt hat', 'felt-hat']]),
    $rows('alfa_items_el_gr', [[1, 'Μάλλινο κασκόλ', 'mallino-kaskol']]),
    $rows('alfa_manufacturers_en_gb', [[1, 'Northwind', 'northwind']]),
    $rows('alfa_manufacturers_el_gr', [[1, 'Βόρειος Άνεμος']]),
    $rows('alfa_categories_en_gb', [[1, 'Hats']]),
    $rows('alfa_categories_el_gr', [[1, 'Καπέλα', 'kapela']]),
    $rows('alfa_payments_en_gb', [[1, 'Bank transfer']]),
    $rows('alfa_taxes_en_gb', [[1, 'VAT']]),
    $rows('alfa_document_types_en_gb', [[1, 'Invoice of sale']]),
] as $statement) {
    $db->setQuery($statement)->execute();
}

// Every other table of the site (Joomla's own, what its code reads during a request), the run's own and empty.
$run->siteTables();

// Joomla on that database.
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadLanguage();
// Joomla's components, as a suite of a run sets them: the component's settings take the run's folders too.
IsolatedRun::components([
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

// Every line written to Joomla's log while the run reads, whatever its category, but Joomla's notes of its own
// deprecated calls.
$logged = [];
Log::addLogger(['logger' => 'callback', 'callback' => static function (LogEntry $entry) use (&$logged): void {
    $logged[] = $entry->category . ': ' . $entry->message;
}], Log::ALL, ['deprecated'], true);

// What the helper keeps for the request, forgotten before each arm: the tables, the columns, the values read.
$fresh = static function (): void {
    foreach (['tableList' => null, 'valueMemo' => [], 'columnList' => []] as $name => $empty) {
        if (property_exists(MultilingualHelper::class, $name)) {
            (new ReflectionProperty(MultilingualHelper::class, $name))->setValue(null, $empty);
        }
    }
};
/** A read, with the database refusing the statements that match a pattern while it runs. */
$refused = static fn (string $pattern, callable $read): mixed => ProcessSeam::monitored($db, new RefusedStatements($pattern), $read);
$table = static fn (string $name): string => $db->replacePrefix('#__' . $name);
// A read's outcome: the error, and whether it names each of the words, or the answer it gave.
$outcome = static function (callable $read, array $words): array {
    try {
        $answer = $read();
    } catch (\Throwable $e) {
        return ['thrown', array_values(array_filter($words, static fn (string $word): bool => !str_contains($e->getMessage(), $word))) === [] ? true : $e->getMessage()];
    }

    return ['answered', $answer];
};
$boxes = static fn (string $base, string $key, string $field, int $id = 1): array => array_column(
    MultilingualHelper::getFieldTranslations(id: $id, tableName: '#__' . $base, primaryColumnName: $key, field: $field),
    'value',
    'tag',
);
$value = static fn (string $base, string $key, string $field, string $language, int $id = 1): string => MultilingualHelper::getTranslatedValue(
    id: $id,
    tableName: '#__' . $base,
    primaryColumnName: $key,
    field: $field,
    langTag: $language,
);

echo "\n[TR1] a read the database refuses\n";
$fresh();
$check(
    '[TR1] ★ the product\'s Greek alias, its statement refused: an error that names the field, the product and both tables it reads, not an empty alias (the link then built with the number)',
    $refused('/^SELECT COALESCE\(/', static fn (): array => $outcome(static fn (): string => $value('alfa_items', 'id_item', 'alias', 'el-GR'), ['"alias"', '#1', $table('alfa_items_el_gr'), $table('alfa_items_en_gb')])),
    ['thrown', true],
);
$check(
    '[TR1] ★ nothing is remembered of the refused read: once the database answers, the same read gives the alias',
    $outcome(static fn (): string => $value('alfa_items', 'id_item', 'alias', 'el-GR'), []),
    ['answered', 'mallino-kaskol'],
);

echo "\n[TR2] the inline editor's boxes\n";
$fresh();
$check(
    '[TR2] the boxes of the product\'s name hold each language as stored: English, Greek, and French empty (no table yet)',
    $boxes('alfa_items', 'id_item', 'name'),
    ['en-GB' => 'Wool scarf', 'el-GR' => 'Μάλλινο κασκόλ', 'fr-FR' => ''],
);
$fresh();
$check(
    '[TR2] ★ the Greek read refused: an error that names the field, the product and the Greek table, not an empty Greek box that Save would write over the Greek name',
    $refused('/^SELECT\s+`name`\s+FROM\s+`' . $table('alfa_items_el_gr') . '`/', static fn (): array => $outcome(static fn (): array => $boxes('alfa_items', 'id_item', 'name'), ['"name"', '#1', $table('alfa_items_el_gr')])),
    ['thrown', true],
);

echo "\n[TR3] a language's table without the column yet\n";
$fresh();
$logged = [];
$check(
    '[TR3] ★ the manufacturer\'s alias boxes: the Greek table has no alias column yet, so the Greek box is empty, with no error',
    $outcome(static fn (): array => $boxes('alfa_manufacturers', 'id_manufacturer', 'alias'), []),
    ['answered', ['en-GB' => 'northwind', 'el-GR' => '', 'fr-FR' => '']],
);
$check(
    '[TR3] ★ its alias read in Greek moves on to the default language\'s',
    $outcome(static fn (): string => $value('alfa_manufacturers', 'id_manufacturer', 'alias', 'el-GR'), []),
    ['answered', 'northwind'],
);
$check('[TR3] ★ and nothing is written to the log', $logged, []);

echo "\n[TR4] the default language's own table without the column\n";
$fresh();
$check(
    '[TR4] ★ the category\'s alias, which the English table, the default language\'s, has no column for (the sync never added it): an error that names the table and the field, though the Greek table has one',
    $outcome(static fn (): string => $value('alfa_categories', 'id_category', 'alias', 'el-GR'), ['"alias"', $table('alfa_categories_en_gb')]),
    ['thrown', true],
);
$check(
    '[TR4] ★ the same field\'s boxes in the inline editor: the same error',
    $outcome(static fn (): array => $boxes('alfa_categories', 'id_category', 'alias'), ['"alias"', $table('alfa_categories_en_gb')]),
    ['thrown', true],
);
$check(
    '[TR4] ★ a field no table of the products translates (a caller asking for a column that is not there): an error that names the table and the field, not an empty text',
    $outcome(static fn (): string => $value('alfa_items', 'id_item', 'colour', 'en-GB'), ['"colour"', $table('alfa_items_en_gb')]),
    ['thrown', true],
);

echo "\n[TR5] a content language added later, its tables not made yet\n";
$fresh();
$logged = [];
$check(
    '[TR5] ★ in French the product\'s name and the hat\'s alias read as the default language\'s, with no error',
    [$outcome(static fn (): string => $value('alfa_items', 'id_item', 'name', 'fr-FR'), []), $outcome(static fn (): string => $value('alfa_items', 'id_item', 'alias', 'fr-FR', 2), [])],
    [['answered', 'Wool scarf'], ['answered', 'felt-hat']],
);
$check(
    '[TR5] ★ its French box is empty',
    $outcome(static fn (): array => $boxes('alfa_items', 'id_item', 'alias'), []),
    ['answered', ['en-GB' => 'wool-scarf', 'el-GR' => 'mallino-kaskol', 'fr-FR' => '']],
);
$check('[TR5] ★ and nothing is written to the log', $logged, []);

echo "\n[TR6] a message that names a record\n";
$fresh();
$logged = [];
$label = $refused('/^SELECT COALESCE\(/', static fn (): string => MultilingualHelper::recordLabel(id: 1, tableName: '#__alfa_items', primaryColumnName: 'id_item'));
$check(
    '[TR6] its name read refused: the message names the product by its number, and one log line says why, naming the table',
    [$label, \count(array_filter($logged, static fn (string $line): bool => str_contains($line, '#1') && str_contains($line, $table('alfa_items_en_gb'))))],
    ['#1', 1],
);
$check(
    '[TR6] read again: its name and number',
    MultilingualHelper::recordLabel(id: 1, tableName: '#__alfa_items', primaryColumnName: 'id_item'),
    '"Wool scarf" (#1)',
);

echo "\n[TR7] a column the sync adds in the same request\n";
$fresh();
$taxName = $value('alfa_taxes', 'id_tax', 'name', 'en-GB');
MultilingualHelper::ensureLangSchema(tableName: '#__alfa_taxes', primaryColumnName: 'id_tax', fields: ['name', 'desc']);
$db->setQuery('UPDATE `#__alfa_taxes_en_gb` SET `desc` = ' . $db->quote('On goods sold in the shop') . ' WHERE `id_tax` = 1')->execute();
$check(
    '[TR7] ★ the tax\'s name read, then the sync adds its description column: the description just written is read, not an error or an empty text',
    [$taxName, $outcome(static fn (): string => $value('alfa_taxes', 'id_tax', 'desc', 'en-GB'), [])],
    ['VAT', ['answered', 'On goods sold in the shop']],
);

echo "\n[TR8] the readers that kept an empty name\n";
$fresh();
$methodName = new ReflectionMethod(PaymentLedger::class, 'resolveMethodName');
$check(
    '[TR8] ★ a payment\'s method name in the ledger, its read refused: an error that names the table, not an empty name stored with the payment',
    $refused('/^SELECT COALESCE\(/', static fn (): array => $outcome(static fn (): string => $methodName->invoke(null, 'Payment', 1), ['"name"', $table('alfa_payments_en_gb')])),
    ['thrown', true],
);
$check(
    '[TR8] ★ a document type\'s label, its read refused: an error that names the table, not a label made up from the type\'s alias',
    $refused('/^SELECT COALESCE\(/', static fn (): array => $outcome(static fn (): string => DocumentHelper::typeLabel('sales.invoice'), ['"name"', $table('alfa_document_types_en_gb')])),
    ['thrown', true],
);
$check(
    '[TR8] read again: the method\'s name and the type\'s',
    [$methodName->invoke(null, 'Payment', 1), DocumentHelper::typeLabel('sales.invoice', 'en-GB')],
    ['Bank transfer', 'Invoice of sale'],
);

echo "\n[TR9] a document type's names in a notification\n";
$fresh();
$check(
    '[TR9] ★ the names read refused: an error that names the table, not a name made up from the type\'s alias',
    $refused('/^SELECT\s+\*\s+FROM\s+`' . $table('alfa_document_types_en_gb') . '`/', static fn (): array => $outcome(static fn (): array|string => DocumentHelper::typeText('sales.invoice'), [$table('alfa_document_types_en_gb')])),
    ['thrown', true],
);
$check(
    '[TR9] read again: its name in English, the language it has one in',
    DocumentHelper::typeText('sales.invoice'),
    ['ml' => ['en_gb' => 'Invoice of sale']],
);

echo "\n[TR10] a quick edit into a language without tables\n";
$fresh();
// The products list's quick edit of a name, as ItemController saves it: the shared trait, the products' alias fields.
$quickEdit = new class () {
    use HasInlineEditTrait;

    public function name(int $id, array $values): string
    {
        return $this->saveInlineMultilingualField(
            id: $id,
            table: '#__alfa_items',
            primaryColumn: 'id_item',
            field: 'name',
            values: $values,
            aliasFields: MultilingualAliasConfig::FIELDS['#__alfa_items'],
            aliasScope: MultilingualAliasConfig::SCOPE['#__alfa_items'],
        );
    }
};
$french = $table('alfa_items_fr_fr');
$saved = $outcome(static fn (): string => $quickEdit->name(1, ['fr-FR' => 'Écharpe en laine']), []);
$made = \in_array($french, $db->getTableList(), true) ? array_keys($db->getTableColumns($french, true)) : [];
sort($made);
$whole = array_merge(['id_item'], MultilingualHelper::declaredFields(tableName: '#__alfa_items') ?? []);
sort($whole);
$check(
    '[TR10] ★ the French name saved (the cell shows the English one): the French table is made with every field the products translate, its descriptions, meta texts and stock messages among them, not the name\'s columns alone',
    [$saved, $made === $whole, array_values(array_diff(['name', 'alias', 'short_desc', 'full_desc', 'meta_title', 'meta_desc', 'stock_low_message', 'stock_zero_message'], $made))],
    [['answered', 'Wool scarf'], true, []],
);
$check(
    '[TR10] ★ and the French name is stored in it',
    $made === [] ? null : (string) $db->setQuery('SELECT `name` FROM ' . $db->quoteName($french) . ' WHERE `id_item` = 1')->loadResult(),
    'Écharpe en laine',
);

echo "\n" . str_repeat('=', 70) . "\ntranslation reads: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

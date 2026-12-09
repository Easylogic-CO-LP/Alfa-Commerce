<?php

/**
 * AN ITEM FIELD'S VALUES ARE JOOMLA'S SUBFORM, ON THE STORAGE THEY HAD.
 *
 * The Values tab of an item field is the form's own field `values`, Joomla's repeatable subform: one row per value, a
 * plus button that adds one, a minus button that removes one, arrows that move one, in the order the shop shows them.
 * A row holds the value's name in each language, its code and, for a type with settings of its own per value (its
 * params/value.xml), those settings, on every row, a new one too. The subform posts the whole list (with no row, its
 * empty input), so the save writes the rows in their order and removes the stored values the list leaves out; a save
 * that leaves the list out, a REST one, keeps the values as they are. The values are stored as before, through
 * ItemFieldValueService: the rows read from it are the rows the form draws, and the rows the form posts are the
 * fields it writes.
 *
 *   [FV1] ★ the tab is the form's fieldset `values`: Joomla's subform, repeatable, buttons add, remove and move; a row is
 *         the id, the name in each language (a {language: name} map) and the code; the screen draws the fieldset, and
 *         no template, script or stylesheet of the component's own is left for it.
 *   [FV2] ★ the type's settings of a value join the row: the choice type's swatch colours and swatch image on every
 *         row, the template row of a new one included; a type with none adds none; a form asked for again holds them
 *         once.
 *   [FV3] ★ drawn the Joomla way: Joomla's subform element with its add, remove and move buttons, one group per value,
 *         the template of a new row, and the empty input in front that makes a list with no row a list.
 *   [FV4] ★ save and reload: values read from the service, drawn, posted as a browser posts the drawn page and passed
 *         through the form's filter, give back the fields the service wrote: the names per language, the code, the
 *         type's settings and the place; a moved row takes its new place, a new row with a name is created, a new
 *         blank row is skipped, a removed row's value is left out and removed, a list with no row removes every value,
 *         and a save without the list keeps them.
 *   [FV5] ★ type change: the reload binds the posted rows to the form of the new type, every row kept with its names
 *         and code, the new type's settings on each and a type with none showing none.
 *   [FV6] the REST API: a write that carries `values` is refused, a PATCH no longer sends the stored values back, and
 *         the old list of removed values is gone from the shipped code.
 *   [FV7] the words: the code says what it is for, where it is used and what an empty one means, with no example; the
 *         name and the tab's help in plain words; the old editor's sentences gone; no long dash.
 *
 * Joomla's administrator application, with a database that answers two languages and nothing else. The forms are the
 * component's own files, drawn and filtered by Joomla's Form; nothing is written to a shop.
 *
 *   php tests/admin/field-values-subform-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/field-values-subform-suite.php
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
$formsDir = $installed ? $component . '/forms' : $component . '/administrator/forms';
$adminTmpl = $installed ? $component . '/tmpl' : $component . '/administrator/tmpl';
$choice = $installed ? $docroot . '/plugins/alfa-item-fields/choice' : $component . '/plugins/alfa-item-fields/choice';
$apiSrc = $installed ? $docroot . '/api/components/com_alfa/src' : $component . '/api/src';
$installSql = $installed ? $component . '/sql/install.mysql.utf8.sql' : $component . '/administrator/sql/install.mysql.utf8.sql';
// Joomla installs the component's language in the administrator's language folder, not in the component's own.
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';
$choiceLanguage = $installed ? $docroot . '/administrator/language/en-GB/plg_alfa-item-fields_choice.ini' : $choice . '/language/en-GB/plg_alfa-item-fields_choice.ini';
// An installed copy runs on the site's own database server when the site's database is MySQL.
$siteConfig = $docroot . '/configuration.php';
$onSite = $installed && is_file($siteConfig) && preg_match('/\\$dbtype\\s*=\\s*[\'"](mysqli|mysql|pdomysql)[\'"]/i', (string) file_get_contents($siteConfig)) === 1;

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!is_file($adminLanguage) || !is_file($choiceLanguage) || !is_file($choice . '/params/value.xml')) {
    fwrite(STDERR, "The administrator's language files or the choice type's value settings are not where this copy keeps them.\n");
    exit(2);
}

if (!$onSite && (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true))) {
    fwrite(STDERR, "PHP's pdo_sqlite is needed: the field and its values are made on SQLite in memory.\n");
    exit(2);
}

// SHOW COLUMNS is said by SQLite's pragma_table_info(), which SQLite has from 3.16 on, and ON DUPLICATE KEY UPDATE by
// its ON CONFLICT ... DO UPDATE, from 3.24 on.
if (!$onSite && version_compare((string) (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn(), '3.24.0', '<')) {
    fwrite(STDERR, "SQLite 3.24 or later is needed: the run says MySQL's SHOW COLUMNS by its pragma_table_info() and ON DUPLICATE KEY UPDATE by its ON CONFLICT.\n");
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

echo "An item field's values are Joomla's subform, on the storage they had\n" . str_repeat('=', 70) . "\n";

// The log lines of the run, in a folder of its own: none reaches the site's logs.
$logFolder = sys_get_temp_dir() . '/field-values-' . bin2hex(random_bytes(3));

if (!mkdir($logFolder, 0700)) {
    fwrite(STDERR, "The run's log folder {$logFolder} cannot be made.\n");
    exit(2);
}

register_shutdown_function(static function () use ($logFolder): void {
    foreach (scandir($logFolder) ?: [] as $file) {
        if ($file !== '.' && $file !== '..') {
            unlink($logFolder . '/' . $file);
        }
    }

    rmdir($logFolder);
});

// The run's configuration: on a site the site's own, for its database server, with the values below set over it.
$settings = ['secret' => 'field-values-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1,
    'log_path' => $logFolder, 'session_metadata' => false];

if ($onSite) {
    require $siteConfig;
} else {
    // In this repository no site's database is reached: SQLite in memory, made below.
    final class JConfig
    {
        public $dbtype = 'sqlite';
        public $host = '';
        public $user = '';
        public $password = '';
        public $db = ':memory:';
        public $dbprefix = 'x_';
    }
}

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=itemfield&layout=edit&id=3';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Model\ItemfieldModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemFieldValueService;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;

/**
 * SQLite, with the statements of MySQL's the save's path speaks said in its words: the list of tables, a table's
 * columns, a table's columns as information_schema lists them (the language sync reads them before it adds one), a
 * language table made with MySQL's column words and table options, and a language row written or updated in one
 * statement, and the time to the microsecond a product is marked for its rebuild with. A new record's key written
 * as 0, as Joomla's Table writes it, takes the next number, as MySQL's AUTO_INCREMENT gives it; SQLite would keep the 0.
 */
final class FieldValuesSqlite extends \Joomla\Database\Sqlite\SqliteDriver
{
    public function insertObject($table, &$object, $key = null)
    {
        if (\is_string($key) && isset($object->$key) && (string) $object->$key === '0') {
            unset($object->$key);
        }

        return parent::insertObject($table, $object, $key);
    }

    public function replacePrefix($sql, $prefix = '#__')
    {
        $sql = str_replace('UTC_TIMESTAMP(6)', "strftime('%Y-%m-%d %H:%M:%f', 'now')", trim((string) parent::replacePrefix($sql, $prefix)));

        if ($sql === 'SHOW TABLES') {
            return "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name";
        }

        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $sql, $table) === 1) {
            return "SELECT name FROM pragma_table_info('" . $table[1] . "')";
        }

        if (preg_match("/^SELECT COLUMN_NAME FROM information_schema\\.COLUMNS WHERE TABLE_SCHEMA = DATABASE\\(\\) AND TABLE_NAME = '([a-z0-9_]+)'$/", (string) preg_replace('/\s+/', ' ', $sql), $table) === 1) {
            return "SELECT name FROM pragma_table_info('" . $table[1] . "')";
        }

        if (str_starts_with($sql, 'CREATE TABLE IF NOT EXISTS ')) {
            return (string) preg_replace(['/\s+UNSIGNED\b/', '/\)\s*ENGINE=\w+ DEFAULT CHARSET=\w+ COLLATE=\w+$/'], ['', ')'], $sql);
        }

        if (preg_match('/^(INSERT INTO \S+ \((`\w+`).*?\) VALUES \(.*\)) ON DUPLICATE KEY UPDATE (.*)$/s', $sql, $upsert) === 1) {
            return $upsert[1] . ' ON CONFLICT(' . $upsert[2] . ') DO UPDATE SET ' . preg_replace('/VALUES\((`\w+`)\)/', 'excluded.$1', $upsert[3]);
        }

        return $sql;
    }
}

// Joomla, its configuration with the run's values over it.
$container = \Joomla\CMS\Factory::getContainer();
$config = $container->get('config');

foreach ($settings as $name => $value) {
    $config->set($name, $value);
}

if ($onSite) {
    // The site's database server, connected as Joomla connects the site, under the run's own table prefix.
    $prefix = 'zvalue' . bin2hex(random_bytes(3)) . '_';
    $config->set('dbprefix', $prefix);
    $db = $container->get(\Joomla\Database\DatabaseInterface::class);
    $runTables = static fn (string $pattern): array => array_values(array_filter(
        $db->getTableList(),
        static fn (string $table): bool => preg_match($pattern, $table) === 1,
    ));
    $drop = static function (array $names) use ($db): void {
        foreach ($names as $name) {
            $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($name))->execute();
        }
    };

    // The tables of a run that was stopped before it ended, then this run's when it ends, however it ends.
    try {
        $drop($runTables('/^zvalue[0-9a-f]{6}_/'));
    } catch (\Throwable $e) {
        fwrite(STDERR, "The site's database cannot be reached: " . ErrorText::of($e) . "\n");
        exit(2);
    }

    register_shutdown_function(static fn () => $drop($runTables('/^' . preg_quote($prefix, '/') . '/')));
} else {
    $db = new FieldValuesSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
    $resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
    $resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
        $container,
        $db,
        \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
    )] + $resources->getValue($container));
}

// The component's own tables the field's save and its values' write reach, from its install SQL: on MySQL its own
// statements, on SQLite in SQLite's words (no keys, comments or engine options). No table of the shop is read or
// written, and no stock moves.
$tables = ['alfa_meta', 'alfa_maintenance', 'alfa_cart', 'alfa_cart_items', 'alfa_cart_item_fields', 'alfa_categories', 'alfa_categories_usergroups', 'alfa_categories_users', 'alfa_currencies', 'alfa_discounts', 'alfa_discount_categories', 'alfa_discount_manufacturers', 'alfa_discount_places', 'alfa_discount_usergroups', 'alfa_discount_users', 'alfa_discount_items', 'alfa_discount_excluded_items', 'alfa_discount_excluded_categories', 'alfa_form_field_groups', 'alfa_form_fields', 'alfa_form_fields_en_gb', 'alfa_form_fields_usergroups', 'alfa_form_fields_users', 'alfa_inventory_effect_outbox', 'alfa_inventory_locations', 'alfa_inventory_stock', 'alfa_inventory_reservations', 'alfa_inventory_operations', 'alfa_inventory_line_resolutions', 'alfa_inventory_integrity_holds', 'alfa_item_combination_values', 'alfa_item_combinations', 'alfa_item_option_values', 'alfa_item_field_overrides', 'alfa_item_combination_field_params', 'alfa_item_field_categories', 'alfa_item_field_values', 'alfa_item_fields', 'alfa_item_downloads', 'alfa_items', 'alfa_search_words', 'alfa_items_categories', 'alfa_item_info_values', 'alfa_items_manufacturers', 'alfa_items_shipments', 'alfa_items_links', 'alfa_items_link_values', 'alfa_labels', 'alfa_item_labels', 'alfa_page_sections', 'alfa_page_section_categories', 'alfa_page_section_excluded_categories', 'alfa_item_sections', 'alfa_skus', 'alfa_items_prices', 'alfa_price_contexts', 'alfa_items_price_index_discounts', 'alfa_price_group_sets', 'alfa_item_field_value_index', 'alfa_search_rebuilds', 'alfa_search_rebuild_items', 'alfa_items_usergroups', 'alfa_items_users', 'alfa_manufacturers', 'alfa_media', 'alfa_orders_statuses', 'alfa_orders_statuses_en_gb', 'alfa_orderstatus_recipients', 'alfa_order_cart_rule', 'alfa_order_downloads', 'alfa_order_item_fields', 'alfa_inventory_line_provenance', 'alfa_order_item_cart_rule', 'alfa_order_shipments', 'alfa_order_shipment_items', 'alfa_payment_references', 'alfa_payments', 'alfa_payments_standard_logs', 'alfa_payment_categories', 'alfa_payment_fee_taxes', 'alfa_payment_manufacturers', 'alfa_payment_places', 'alfa_payment_shipments', 'alfa_payment_usergroups', 'alfa_payment_users', 'alfa_places', 'alfa_places_tree', 'alfa_shipments', 'alfa_shipment_categories', 'alfa_shipment_excluded_categories', 'alfa_shipment_manufacturers', 'alfa_shipment_places', 'alfa_shipment_usergroups', 'alfa_shipment_users', 'alfa_shipment_taxes', 'alfa_taxes', 'alfa_tax_categories', 'alfa_tax_manufacturers', 'alfa_tax_places', 'alfa_tax_usergroups', 'alfa_tax_users', 'alfa_tax_items', 'alfa_usergroups', 'alfa_users', 'alfa_user_info', 'alfa_notifications', 'alfa_order_contributions', 'alfa_cart_rules', 'alfa_cart_rule_groups', 'alfa_cart_rule_conditions', 'alfa_cart_rule_condition_values', 'alfa_cart_rules_users', 'alfa_cart_rules_usergroups', 'alfa_document_types', 'alfa_document_items', 'alfa_document_taxes', 'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions', 'alfa_action_once', 'alfa_api_keys', 'alfa_tasks', 'alfa_task_slots', 'alfa_work_declarations', 'alfa_outbound_consumers', 'alfa_outbound_deliveries'];
preg_match_all('/CREATE TABLE IF NOT EXISTS `#__([a-z0-9_]+)` \((.*?)\n\)[^;]*;/s', (string) file_get_contents($installSql), $found, PREG_SET_ORDER);
$made = [];

// On MySQL, the statements split as Joomla's installer splits the file, comments left out.
foreach ($onSite ? \Joomla\Database\DatabaseDriver::splitSql((string) file_get_contents($installSql)) : [] as $statement) {
    if (preg_match('/^CREATE TABLE IF NOT EXISTS `#__([a-z0-9_]+)`/', trim($statement), $named) === 1 && \in_array($named[1], $tables, true)) {
        $db->setQuery(rtrim(trim($statement), ';'))->execute();
        $made[] = $named[1];
    }
}

foreach ($onSite ? [] : $found as [, $table, $body]) {
    if (!\in_array($table, $tables, true)) {
        continue;
    }

    $columns = [];
    // A column that numbers itself is SQLite's INTEGER PRIMARY KEY; its PRIMARY KEY line then goes.
    $numbered = preg_match('/^\s*`(\w+)`[^\n]*AUTO_INCREMENT/m', $body, $own) === 1 ? $own[1] : null;

    foreach (explode("\n", $body) as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '--') || preg_match('/^(UNIQUE |FULLTEXT |SPATIAL )?(KEY|INDEX|CONSTRAINT|FOREIGN KEY)\b/', $line) === 1
            || ($numbered !== null && str_starts_with($line, 'PRIMARY KEY'))) {
            continue;
        }

        if ($numbered !== null && str_starts_with($line, '`' . $numbered . '`')) {
            $columns[] = '`' . $numbered . '` INTEGER PRIMARY KEY';

            continue;
        }

        $line = (string) preg_replace(["/\\s+COMMENT\\s+'(?:[^']|'')*'/", '/\b(UNSIGNED|AUTO_INCREMENT)\b/i', "/\\benum\\((?:[^)']|'(?:[^']|'')*')*\\)/i",
            '/\s+(CHARACTER SET|COLLATE)\s+\w+/i', '/\s+ON UPDATE\s+\w+(\(\d*\))?/i', "/DEFAULT \\(('(?:[^']|'')*')\\)/"], ['', '', 'TEXT', '', '', 'DEFAULT $1'], $line);
        $columns[] = rtrim($line, ',');
    }

    $db->setQuery('CREATE TABLE `#__' . $table . '` (' . implode(', ', $columns) . ')')->execute();
    $made[] = $table;
}

if (array_diff($tables, $made) !== []) {
    fwrite(STDERR, 'Not in the install SQL: ' . implode(', ', array_diff($tables, $made)) . "\n");
    exit(2);
}

// Joomla's own tables, as far as the save reads them: two content languages, English the default and Greek, the
// groups and access levels a shop has, no user and no plugin. On MySQL in its utf8mb4, as Joomla makes its own.
$own = $onSite ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

foreach ([
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `package_id` INTEGER, `name` VARCHAR(100), `type` VARCHAR(20), `element` VARCHAR(100), `changelogurl` TEXT, `folder` VARCHAR(100), `client_id` INTEGER, `enabled` INTEGER, `access` INTEGER, `protected` INTEGER, `locked` INTEGER, `manifest_cache` TEXT, `params` TEXT, `custom_data` TEXT, `checked_out` INTEGER, `checked_out_time` DATETIME, `ordering` INTEGER, `state` INTEGER, `note` VARCHAR(255))' . $own,
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` VARCHAR(100))' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` VARCHAR(100), `ordering` INTEGER, `rules` VARCHAR(5120))' . $own,
    'CREATE TABLE `#__user_usergroup_map` (`user_id` INTEGER, `group_id` INTEGER)' . $own,
    'CREATE TABLE `#__users` (`id` INTEGER PRIMARY KEY, `name` VARCHAR(400), `username` VARCHAR(150), `email` VARCHAR(100), `block` INTEGER, `params` TEXT)' . $own,
    'CREATE TABLE `#__assets` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `level` INTEGER, `name` VARCHAR(50), `title` VARCHAR(100), `rules` VARCHAR(5120))' . $own,
    'INSERT INTO `#__assets` VALUES (1, 0, 0, 3, 0, \'root.1\', \'Root Asset\', \'{"core.admin":{"8":1}}\'), (2, 1, 1, 2, 1, \'com_alfa\', \'com_alfa\', \'{}\')',
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2)",
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 6, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 5, 'Registered')",
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2]'), (5, 'Guest', 1, '[9]')",
] as $statement) {
    $db->setQuery($statement)->execute();
}

// Joomla on that database, with its library's words loaded as the administrator loads them when it starts.
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadLanguage();
(new ReflectionMethod(\Joomla\CMS\Application\CMSApplication::class, 'loadLibraryLanguage'))->invoke($app);
$language = $app->getLanguage();
$readIni = static fn (string $file): array => array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($file, false, INI_SCANNER_RAW) ?: []);
$english = $readIni($adminLanguage);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $english + $readIni($choiceLanguage) + $strings->getValue($language));
$app->loadDocument();
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');
(new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    'com_media' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_media', 'enabled' => 1, 'params' => '{"image_extensions":"jpg,png,webp","restrict_uploads_extensions":"jpg,png,webp"}']),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

// The model's own steps, by reflection: the type's settings added to the row, a value read as a row, a row as the
// fields the service writes, and the values a posted list leaves out.
$method = static fn (string $name): ReflectionMethod => new ReflectionMethod(ItemfieldModel::class, $name);
$addValueSettings = static fn (Form $form, ?string $folder): mixed => $method('addValueSettings')->invoke(null, $form, $folder);
$describeRowOnce = static fn (Form $form): mixed => $method('describeRowOnce')->invoke(null, $form);
$formRow = static fn (array $value): array => $method('formRow')->invoke(null, $value);
$serviceFields = static fn (array $row, int $ordering): ?array => $method('serviceFields')->invoke(null, $row, $ordering);
$leftOut = static fn (array $storedIds, array $rows): array => $method('leftOut')->invoke(null, $storedIds, $rows);

/**
 * The item field's form, as the model builds it for a type's folder. Joomla keeps a subform's row form by its name for
 * the request, where one form is built for one type; each form here is another request's, so the kept ones go.
 */
$formFor = static function (?string $folder, string $name = 'com_alfa.itemfield.suite') use ($formsDir, $addValueSettings, $describeRowOnce): Form {
    static $made = 0;
    (new ReflectionProperty(Form::class, 'forms'))->setValue(null, []);
    $form = new Form($name . '.' . ++$made, ['control' => 'jform']);
    $form->loadFile($formsDir . '/itemfield.xml');
    $addValueSettings($form, $folder);
    $describeRowOnce($form);

    return $form;
};

/** What a browser posts for a drawn form: every named control outside a template, in the page's order. */
$posted = static function (DOMDocument $document): array {
    $xpath = new DOMXPath($document);
    $pairs = [];

    foreach ($xpath->query('//*[self::input or self::select or self::textarea][@name]') as $control) {
        if ($xpath->query('ancestor::template', $control)->length > 0 || $control->hasAttribute('disabled')) {
            continue;
        }

        $type = strtolower($control->getAttribute('type'));

        if (\in_array($type, ['checkbox', 'radio'], true) && !$control->hasAttribute('checked')) {
            continue;
        }

        $value = match ($control->nodeName) {
            'textarea' => $control->textContent,
            'select' => (string) ($xpath->query('.//option[@selected]', $control)->item(0) ?? $xpath->query('.//option', $control)->item(0))?->getAttribute('value'),
            default => $control->getAttribute('value'),
        };
        $pairs[] = rawurlencode($control->getAttribute('name')) . '=' . rawurlencode($value);
    }

    parse_str(implode('&', $pairs), $out);

    return (array) ($out['jform'] ?? []);
};
$dom = static function (string $html): DOMDocument {
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><form>' . $html . '</form>');

    return $document;
};

// The values a field holds, as ItemFieldValueService::read() gives them.
$read = [
    ['id' => 11, 'item_field_id' => 3, 'code' => 'navy', 'state' => 1, 'ordering' => 0,
        'params' => ['swatch_colors' => ['swatch_colors0' => ['code' => '#000080', 'label' => 'Navy']], 'swatch_image' => 'images/navy.png'],
        'translations' => ['en_gb' => ['name' => 'Navy', 'alias' => 'navy'], 'el_gr' => ['name' => 'Μπλε', 'alias' => 'mple']]],
    ['id' => 12, 'item_field_id' => 3, 'code' => null, 'state' => 0, 'ordering' => 1,
        'params' => [],
        'translations' => ['en_gb' => ['name' => 'White', 'alias' => 'white'], 'el_gr' => ['name' => '', 'alias' => '']]],
];

// [FV1]
echo "FV1 the tab is Joomla's subform\n";
$xml = simplexml_load_file($formsDir . '/itemfield.xml');
$values = $xml->xpath('//fieldset[@name="values"]/field[@name="values"]')[0] ?? null;
$rowFields = array_map(static fn (SimpleXMLElement $field): array => array_filter([
    'name' => (string) $field['name'], 'type' => (string) $field['type'], 'filter' => (string) $field['filter'],
    'maxlength' => (string) $field['maxlength'], 'multilingual_table' => (string) $field['multilingual_table'],
], static fn (string $value): bool => $value !== ''), $values?->xpath('form/field') ?: []);
$check('[FV1] ★ the field values: Joomla\'s subform, repeatable, add, remove and move; a row of the id, the name per language, the code and Joomla\'s published switch', [
    (string) ($values['type'] ?? ''), (string) ($values['multiple'] ?? ''), (string) ($values['layout'] ?? ''), (string) ($values['buttons'] ?? ''),
    $rowFields,
], ['subform', 'true', 'joomla.form.field.subform.repeatable', 'add,remove,move', [
    ['name' => 'id', 'type' => 'hidden', 'filter' => 'integer'],
    ['name' => 'name', 'type' => 'MultilingualText', 'filter' => 'safehtml', 'maxlength' => '255'],
    ['name' => 'code', 'type' => 'text', 'maxlength' => '64'],
    ['name' => 'state', 'type' => 'radio', 'filter' => 'integer'],
]]);
$switch = $values?->xpath('form/field[@name="state"]')[0] ?? null;
$check('[FV1] ★ the published switch: Joomla\'s radio switcher on the state the values have, No 0 and Yes 1, a new value published', [
    (string) ($switch['layout'] ?? ''), (string) ($switch['label'] ?? ''), (string) ($switch['default'] ?? ''),
    array_map(static fn (SimpleXMLElement $option): array => [(string) $option['value'], (string) $option], $switch?->xpath('option') ?: []),
], ['joomla.form.field.radio.switcher', 'JPUBLISHED', '1', [['0', 'JNO'], ['1', 'JYES']]]);
$screen = (string) file_get_contents($adminTmpl . '/itemfield/edit.php');
$view = (string) file_get_contents($adminSrc . '/View/Itemfield/HtmlView.php');
$check('[FV1] ★ the screen draws the form\'s fieldset; no template, script, stylesheet or view data of its own is left for the values', [
    str_contains($screen, "<?php echo \$this->form->renderFieldset('values'); ?>"),
    str_contains($screen, "\$ignoreFieldsets = ['general', 'publish', 'showon', 'values'];"),
    str_contains($screen, "loadTemplate('values')"),
    is_file($adminTmpl . '/itemfield/edit_values.php'),
    preg_match('/valueXmlPath|contentLanguages|value-row|deleted-value-ids/', $view . $screen),
], [true, true, false, false, 0]);

// [FV2]
echo "FV2 the type's settings of a value join the row\n";
$noSettings = sys_get_temp_dir() . '/field-values-suite-type-' . getmypid();
@mkdir($noSettings . '/params', 0700, true);
file_put_contents($noSettings . '/params/params.xml', '<?xml version="1.0" encoding="utf-8"?><form/>');
$rowOf = static fn (Form $form): array => array_map(
    static fn (SimpleXMLElement $field): string => (string) $field['name'] . ':' . (string) $field['type'],
    $form->getXml()->xpath('//field[@name="values"]/form/fields[@name="valueparams"]//fieldset/field') ?: [],
);
$choiceForm = $formFor($choice);
$addValueSettings($choiceForm, $choice);
$check('[FV2] ★ the choice type\'s swatch colours and swatch image on the row, once however often the form is asked for; a type with none adds none', [
    $rowOf($choiceForm),
    \count($choiceForm->getXml()->xpath('//field[@name="values"]/form/fields[@name="valueparams"]') ?: []),
    $rowOf($formFor($noSettings)),
    $rowOf($formFor(null)),
], [['swatch_colors:subform', 'swatch_image:media'], 1, [], []]);

// [FV3]
echo "FV3 drawn the Joomla way\n";
$choiceForm->bind(['id' => 3, 'type' => 'choice', 'values' => array_map($formRow, $read)]);
$drawn = $choiceForm->renderFieldset('values');
$page = $dom($drawn);
$xpath = new DOMXPath($page);
// The values' own subform; a type's setting may be a subform of its own inside a row.
$outer = '//joomla-field-subform[@name="jform[values]"]';
$element = $xpath->query($outer)->item(0);
$groups = $xpath->query($outer . '/div[contains(@class, "subform-repeatable-group")]');
$template = $xpath->query($outer . '/template/div[contains(@class, "subform-repeatable-group")]')->item(0);
$names = static fn (?DOMNode $scope): array => $scope === null ? [] : array_values(array_unique(array_map(
    static fn (DOMElement $control): string => (string) preg_replace('/^jform\[values\]\[values(\d+|X)\]/', '', $control->getAttribute('name')),
    iterator_to_array((new DOMXPath($scope->ownerDocument))->query('.//*[self::input or self::select or self::textarea][@name]', $scope)),
)));
$check('[FV3] ★ Joomla\'s subform element with its buttons, the empty input in front, one group per value with its buttons', [
    $element?->getAttribute('name'),
    [$element?->getAttribute('button-add'), $element?->getAttribute('button-remove'), $element?->getAttribute('button-move')],
    $xpath->query('//input[@type="hidden"][@name="jform[values]"][@value=""]')->length,
    $groups->length,
    array_map(static fn (DOMElement $group): array => array_map(
        static fn (DOMElement $button): string => (string) preg_replace('/^(group-[a-z-]+).*$/', '$1', $button->getAttribute('class')),
        iterator_to_array((new DOMXPath($group->ownerDocument))->query('./div[contains(@class, "btn-toolbar")]//button', $group)),
    ), iterator_to_array($groups)),
], ['jform[values]', ['.group-add', '.group-remove', '.group-move'], 1, 2, array_fill(0, 2, ['group-add', 'group-remove', 'group-move', 'group-move-up', 'group-move-down'])]);
$wanted = ['[id]', '[name][en_gb]', '[name][el_gr]', '[code]', '[valueparams][swatch_colors]', '[valueparams][swatch_colors][swatch_colors0][code]', '[valueparams][swatch_colors][swatch_colors0][label]', '[valueparams][swatch_image]'];
$check('[FV3] ★ a saved row and a new row\'s template carry the same controls: the id, the name in each language, the code and the type\'s settings', [
    array_values(array_intersect($names($groups->item(0)), $wanted)),
    array_values(array_intersect($names($template), ['[id]', '[name][en_gb]', '[name][el_gr]', '[code]', '[valueparams][swatch_colors]', '[valueparams][swatch_image]'])),
], [$wanted, ['[id]', '[name][en_gb]', '[name][el_gr]', '[code]', '[valueparams][swatch_colors]', '[valueparams][swatch_image]']]);

// [FV4]
echo "FV4 save and reload\n";
$filtered = static fn (array $post): array => $formFor($choice)->filter($post);
$fieldsOf = static function (array $data) use ($serviceFields): array {
    $out = [];
    $ordering = 0;

    foreach (array_values(array_map(static fn (mixed $row): array => (array) $row, (array) ($data['values'] ?? []))) as $row) {
        $fields = $serviceFields($row, $ordering);

        if ($fields !== null) {
            $out[] = ['id' => (int) ($row['id'] ?? 0)] + $fields;
            $ordering++;
        }
    }

    return $out;
};
$navy = ['id' => 11, 'ordering' => 0, 'name_en_gb' => 'Navy', 'name_el_gr' => 'Μπλε', 'code' => 'navy', 'state' => 1,
    'valueparams' => ['swatch_colors' => ['swatch_colors0' => ['code' => '#000080', 'label' => 'Navy']], 'swatch_image' => 'images/navy.png']];
$white = ['id' => 12, 'ordering' => 1, 'name_en_gb' => 'White', 'name_el_gr' => '', 'code' => '', 'state' => 0];
$saved = $fieldsOf($filtered($posted($page)));
$check('[FV4] ★ drawn from the service\'s values and posted unchanged, the rows give back the fields it wrote: the names, the code, the published state as the switch shows it (White unpublished), the type\'s settings and the place', [
    array_map(static fn (array $fields): array => array_diff_key($fields, ['valueparams' => true]), $saved),
    $saved[0]['valueparams'] ?? null,
], [[array_diff_key($navy, ['valueparams' => true]), $white], $navy['valueparams']]);
$switched = $dom($drawn);
$switchedPath = new DOMXPath($switched);

foreach (['jform[values][values0][state]' => '0', 'jform[values][values1][state]' => '1'] as $name => $on) {
    foreach (iterator_to_array($switchedPath->query('//input[@name="' . $name . '"]')) as $radio) {
        $radio->getAttribute('value') === $on ? $radio->setAttribute('checked', 'checked') : $radio->removeAttribute('checked');
    }
}

$check('[FV4] ★ switched: Navy set to No and White to Yes, each saved with the state its switch shows', array_map(
    static fn (array $fields): array => [$fields['id'], $fields['state']],
    $fieldsOf($filtered($posted($switched))),
), [[11, 0], [12, 1]]);

// The browser's changes, made on the drawn page as Joomla's subform script makes them: the second row moved above
// the first, a new row from the template with a name, another left blank, then the first value's row removed.
$moved = $dom($drawn);
$movedPath = new DOMXPath($moved);
$rows = $movedPath->query($outer . '/div[contains(@class, "subform-repeatable-group")]');
$rows->item(0)->parentNode->insertBefore($rows->item(1), $rows->item(0));
$check('[FV4] ★ moved: the second value is saved first, the first second', array_map(
    static fn (array $fields): array => [$fields['id'], $fields['ordering']],
    $fieldsOf($filtered($posted($moved))),
), [[12, 0], [11, 1]]);
$added = $dom($drawn);
$addedPath = new DOMXPath($added);
$templateHtml = $added->saveHTML($addedPath->query($outer . '/template/div[contains(@class, "subform-repeatable-group")]')->item(0));

foreach (['values2' => 'Red', 'values3' => ''] as $group => $name) {
    $fresh = $dom(str_replace('valuesX', $group, $templateHtml));
    $node = $added->importNode((new DOMXPath($fresh))->query('//div[contains(@class, "subform-repeatable-group")]')->item(0), true);
    $addedPath->query($outer)->item(0)->insertBefore($node, $addedPath->query($outer . '/template')->item(0));
    (new DOMXPath($added))->query('//input[@name="jform[values][' . $group . '][name][en_gb]"]')->item(0)?->setAttribute('value', $name);
}

$check('[FV4] ★ added: a new row with a name is created after the others, published as its switch starts, a new row left blank is not saved', array_map(
    static fn (array $fields): array => [$fields['id'], $fields['ordering'], $fields['name_en_gb'], $fields['code'] ?? null, $fields['state'] ?? null],
    $fieldsOf($filtered($posted($added))),
), [[11, 0, 'Navy', 'navy', 1], [12, 1, 'White', '', 0], [0, 2, 'Red', '', 1]]);
$removed = $dom($drawn);
$removedPath = new DOMXPath($removed);
$first = $removedPath->query($outer . '/div[contains(@class, "subform-repeatable-group")]')->item(0);
$first->parentNode->removeChild($first);
$afterRemoval = $filtered($posted($removed));
$check('[FV4] ★ removed: the value whose row is gone is left out and removed, the other moves to the first place', [
    $leftOut([11, 12], array_values((array) $afterRemoval['values'])),
    array_map(static fn (array $fields): array => [$fields['id'], $fields['ordering']], $fieldsOf($afterRemoval)),
], [[11], [[12, 0]]]);
$emptied = $dom($drawn);
$emptiedPath = new DOMXPath($emptied);

foreach (iterator_to_array($emptiedPath->query($outer . '/div[contains(@class, "subform-repeatable-group")]')) as $group) {
    $group->parentNode->removeChild($group);
}

$none = $filtered($posted($emptied));
$check('[FV4] ★ a list with no row still posts the list, so every stored value is left out; a write without the list carries none (FV10 saves both)', [
    \array_key_exists('values', $none),
    $none['values'] ?? null,
    $leftOut([11, 12], (array) ($none['values'] ?? [])),
    \array_key_exists('values', $filtered(['id' => 3, 'type' => 'choice'])),
], [true, [], [11, 12], false]);

// [FV5]
echo "FV5 type change\n";
$kept = $filtered($posted($added));
$reloaded = static function (?string $folder) use ($formFor, $kept): DOMXPath {
    $form = $formFor($folder);
    $form->bind(['id' => 0, 'type' => 'choice'] + $kept);
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><form>' . $form->renderFieldset('values') . '</form>');

    return new DOMXPath($document);
};
$withSettings = $reloaded($choice);
$without = $reloaded($noSettings);
$valuesOf = static fn (DOMXPath $path, string $control): array => array_values(array_map(
    static fn (DOMElement $input): string => $input->getAttribute('value'),
    array_filter(
        iterator_to_array($path->query($outer . '/div//input[@name]')),
        static fn (DOMElement $input): bool => preg_match('/^jform\[values\]\[values\d+\]' . preg_quote($control, '/') . '$/', $input->getAttribute('name')) === 1,
    ),
));
$check('[FV5] ★ the reload keeps every posted row with its names and code; the new type\'s settings on each row, none for a type that has none', [
    $valuesOf($withSettings, '[name][en_gb]'),
    $valuesOf($withSettings, '[code]'),
    $withSettings->query($outer . '/div//*[contains(@name, "[valueparams][swatch_image]")]')->length,
    $valuesOf($without, '[name][en_gb]'),
    $without->query('//*[contains(@name, "[valueparams]")]')->length,
], [['Navy', 'White', 'Red', ''], ['navy', '', '', ''], 4, ['Navy', 'White', 'Red', ''], 0]);
@unlink($noSettings . '/params/params.xml');
@rmdir($noSettings . '/params');
@rmdir($noSettings);

// [FV6]
echo "FV6 the REST API\n";
$api = (string) file_get_contents($apiSrc . '/Controller/ItemfieldsController.php');
$shipped = '';

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($installed ? $component : $component . '/administrator', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile() && \in_array($file->getExtension(), ['php', 'xml', 'js'], true) && !str_contains($file->getPathname(), '/tests/')) {
        $shipped .= (string) file_get_contents($file->getPathname());
    }
}

$check('[FV6] ★ a write that carries values, or the old list of removed values, is refused with the same message as before; a PATCH keeps only the categories it leaves out; no save reads the old list', [
    str_contains($api, "return ['values', 'deleted_value_ids'];"),
    str_contains($api, "return 'an item field\\'s values are written through their own routes (v1/alfa/itemfields/{id}/values) or on its page in'"),
    str_contains($api, "return [\n            'categories',\n        ];"),
    str_contains($shipped, 'deleted_value_ids'),
], [true, true, true, false]);

// [FV7]
echo "FV7 the words\n";
$words = static fn (string $text): int => (int) preg_match_all("/\\p{L}[\\p{L}']*/u", $text);
$rowTexts = [
    'COM_ALFA_ITEMFIELD_VALUES_HELP' => $english['COM_ALFA_ITEMFIELD_VALUES_HELP'] ?? '',
    'COM_ALFA_ITEMFIELDVALUES_NAME_DESC' => $english['COM_ALFA_ITEMFIELDVALUES_NAME_DESC'] ?? '',
    'COM_ALFA_ITEMFIELDVALUES_CODE_DESC' => $english['COM_ALFA_ITEMFIELDVALUES_CODE_DESC'] ?? '',
    'COM_ALFA_ITEMFIELDVALUES_STATE_DESC' => $english['COM_ALFA_ITEMFIELDVALUES_STATE_DESC'] ?? '',
    'PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_COLORS_DESC' => Text::_('PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_COLORS_DESC'),
    'PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_IMAGE_DESC' => Text::_('PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_IMAGE_DESC'),
    'PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_LABEL_DESC' => Text::_('PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_LABEL_DESC'),
];
$check('[FV7] ★ the code says what it is, who uses it, that the shop never shows it and what an empty one means, in four short sentences', $english['COM_ALFA_ITEMFIELDVALUES_CODE_DESC'] ?? '',
    'A fixed name for the value, for programs that connect to the shop through the REST API or an extension. The shop never shows it. Left empty, they use the value\'s ID. Lowercase letters a to z, digits, - and _.');
$check('[FV7] ★ the published switch says what No does, as the shop does it: no longer added to a product, out of the filters and the search, kept and sold where products have it', [
    str_contains($rowTexts['COM_ALFA_ITEMFIELDVALUES_STATE_DESC'], 'can no longer be added to a product'),
    str_contains($rowTexts['COM_ALFA_ITEMFIELDVALUES_STATE_DESC'], 'leaves the filters and the search'),
    str_contains($rowTexts['COM_ALFA_ITEMFIELDVALUES_STATE_DESC'], 'Products that already have it keep showing and selling it.'),
    str_contains($english['COM_ALFA_ITEMFIELD_VALUE_DELETE_IN_USE'] ?? '', 'set its Published to No'),
    str_contains($english['COM_ALFA_ITEMFIELD_VALUES_HELP'] ?? '', 'cannot be removed: set its Published to No instead'),
], [true, true, true, true, true]);
$check('[FV7] every text of a row short and plain: at most 40 words, British spelling, no example, no long dash; the old editor\'s sentences gone', [
    array_keys(array_filter($rowTexts, static fn (string $text): bool => $words($text) > 40 || preg_match('/\bcolor\b|for example|e\.g\.|such as|\x{2014}|--|\x{00B7}/u', $text) === 1)),
    array_values(array_intersect(['COM_ALFA_ITEMFIELD_VALUES_ADD', 'COM_ALFA_ITEMFIELDVALUE_PLUGIN_SETTINGS', 'COM_ALFA_ITEMFIELDVALUE_SAVE_FOR_PLUGIN_SETTINGS'], array_keys($english))),
], [[], []]);

// [FV8]
echo "FV8 each description once\n";
$tab = $formFor($choice);
$tab->bind(['id' => 3, 'type' => 'choice', 'values' => array_map($formRow, $read)]);
$tabHtml = $tab->renderFieldset('values');
$tabPath = new DOMXPath($dom($tabHtml));
$list = $tabPath->query($outer)->item(0);
$listHtml = $list === null ? '' : (string) $list->ownerDocument->saveHTML($list);
$above = iterator_to_array($tabPath->query($outer . '/preceding::div[contains(@class, "control-group")]'));
$plain = static fn (string $html): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES)));
$descriptions = ['COM_ALFA_ITEMFIELDVALUES_NAME_DESC', 'COM_ALFA_ITEMFIELDVALUES_CODE_DESC', 'COM_ALFA_ITEMFIELDVALUES_STATE_DESC', 'PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_COLORS_DESC', 'PLG_ALFA_ITEM_FIELDS_CHOICE_SWATCH_IMAGE_DESC'];
$check('[FV8] ★ above the list, once: the tab\'s help, then a Joomla note per part of a row with its own label and description, in the row\'s order, the type\'s settings included', [
    array_map(static fn (DOMElement $group): string => trim((string) ($group->getElementsByTagName('h4')->item(0)?->textContent ?? '')), $above),
    array_map(static fn (DOMElement $group): string => $plain((string) $group->ownerDocument->saveHTML($group)), $above),
], [
    ['', 'Name', 'Code', 'Published', 'Swatch colours', 'Swatch image'],
    array_merge([$plain(Text::_('COM_ALFA_ITEMFIELD_VALUES_HELP'))], array_map(
        static fn (string $label, string $key): string => $plain($label . ' ' . Text::_($key)),
        ['Name', 'Code', 'Published', 'Swatch colours', 'Swatch image'],
        $descriptions,
    )),
]);
$rowGroups = $tabPath->query($outer . '/div[contains(@class, "subform-repeatable-group")] | ' . $outer . '/template/div[contains(@class, "subform-repeatable-group")]');
$check('[FV8] ★ the rows, the new row\'s template too, hold only their labels and inputs: no description of a part in any row, each row with its labels', [
    array_map(static fn (string $key): int => substr_count($plain($listHtml), $plain(Text::_($key))), $descriptions),
    array_map(static fn (DOMElement $group): int => (new DOMXPath($group->ownerDocument))->query('./div[contains(@class, "control-group")]/div[@class="control-label"]', $group)->length, iterator_to_array($rowGroups)),
], [[0, 0, 0, 0, 0], [5, 5, 5]]);
$describeRowOnce($tab);
$check('[FV8] a form asked for again holds each note once', \count($tab->getXml()->xpath('//fieldset[@name="values"]/field[@type="note"]') ?: []), 6);

// [FV9]
echo "FV9 Joomla's own words in the row\n";
$check('[FV9] the media field\'s words are Joomla\'s library words, translated once the administrator has loaded them as it does when it starts', [
    str_contains($plain($listHtml), 'No image selected.'),
    str_contains($plain($listHtml), 'Select'),
    preg_match('/JLIB_[A-Z_]+/', $listHtml),
    str_contains((string) file_get_contents(JPATH_LIBRARIES . '/src/Application/CMSApplication.php'), "\$this->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);"),
], [true, true, 0, true]);

// [FV10]
echo "FV10 save and reload through the model, on the database\n";

// The texts' tables of the categories, the fields and their values in each content language, made by the language
// sync's own step and definitions, as the component's installer makes them.
$schema = \Alfa\Component\Alfa\Administrator\Helper\SyncHelper::languageSchema();

foreach (['#__alfa_categories', '#__alfa_item_fields', '#__alfa_item_field_values'] as $table) {
    \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::ensureLangSchema(tableName: $table, primaryColumnName: $schema[$table]['pk'], fields: $schema[$table]['fields']);
}

// The choice type's plugin, installed and enabled as on a shop: a field's save refuses a type no plugin answers for.
$db->setQuery("INSERT INTO `#__extensions` (`extension_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `params`) VALUES (900, 'plg_alfa-item-fields_choice', 'plugin', 'choice', 'alfa-item-fields', 0, 1, 1, '{}')")->execute();

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$stateKey = 'com_alfa.edit.itemfield.data';
$base = ['name' => 'Colour', 'name_en_gb' => 'Colour', 'name_el_gr' => 'Χρώμα', 'type' => 'choice'];

/** A save as the field's controller makes it: the post validated by the model's form, saved, and kept for the form when refused. */
$save = static function (array $post) use ($factory, $app, $stateKey): array {
    $app->getInput()->post->set('jform', $post);
    $model = $factory->createModel('Itemfield', 'Administrator', ['ignore_request' => true]);
    $model->setState('itemfield.id', (int) ($post['id'] ?? 0));
    $valid = $model->validate($model->getForm($post, false), $post);

    if ($valid === false) {
        return ['saved' => false, 'error' => implode(' ', array_map(static fn (mixed $error): string => $error instanceof \Throwable ? $error->getMessage() : (string) $error, $model->getErrors()))];
    }

    $saved = $model->save($valid);
    $app->setUserState($stateKey, $saved ? null : $valid);

    return ['saved' => $saved, 'id' => (int) $model->getState('itemfield.id'), 'error' => $saved ? '' : (string) $model->getError()];
};

/** The form the edit screen draws for the field, the kept post first when there is one, and the values it holds. */
$screen = static function (int $id) use ($factory): array {
    $model = $factory->createModel('Itemfield', 'Administrator', ['ignore_request' => true]);
    $model->setState('itemfield.id', $id);
    $form = $model->getForm([], true);

    return array_values(array_map(static fn (mixed $row): array => (array) $row, (array) $form->getValue('values')));
};

/** The values as the shop holds them: name in English, code, state, in their order. */
$stored = static fn (int $id): array => array_map(
    static fn (array $value): array => [$value['translations']['en_gb']['name'] ?? '', $value['code'], $value['state']],
    ItemFieldValueService::read(fieldId: $id),
);
$row = static fn (int $id, string $en, string $el, string $code, int $state): array => ['id' => $id, 'name' => ['en_gb' => $en, 'el_gr' => $el], 'code' => $code, 'state' => $state];

$first = $save($base + ['id' => 0, 'values' => ['values0' => $row(0, 'Navy', 'Μπλε', 'navy', 1), 'values1' => $row(0, 'White', '', '', 0), 'values2' => $row(0, '', '', '', 1)]]);
$fieldId = $first['id'] ?? 0;
$check('[FV10] ★ a new field saved with its rows: each value with its names, code and published state in its order, the blank row skipped', [
    $first['saved'], $first['error'], $fieldId > 0, $stored($fieldId),
], [true, '', true, [['Navy', 'navy', 1], ['White', null, 0]]]);

// Reloaded as the edit screen draws it, posted as the browser posts it, then changed: White moved first and switched
// on, Red added.
$reload = $screen($fieldId);
$ids = array_column($reload, 'id');
$changed = $reload;
[$changed[0], $changed[1]] = [$changed[1], $changed[0]];
$changed[0]['state'] = 1;
$changed[] = $row(0, 'Red', 'Κόκκινο', 'red', 1);
$second = $save($base + ['id' => $fieldId, 'values' => array_combine(array_map(static fn (int $n): string => 'values' . $n, array_keys($changed)), $changed)]);
$check('[FV10] ★ reloaded and saved again: the rows the screen drew carry ids, names, codes and states; moved, switched and added as posted', [
    array_map(static fn (array $value): array => [$value['name']['en_gb'] ?? '', $value['code'], (int) $value['state']], $reload),
    $second['saved'], $stored($fieldId),
], [[['Navy', 'navy', 1], ['White', '', 0]], true, [['White', null, 1], ['Navy', 'navy', 1], ['Red', 'red', 1]]]);
$asStored = static fn (int $id): array => array_combine(
    array_map(static fn (int $n): string => 'values' . $n, array_keys($screen($id))),
    $screen($id),
);
$withoutRed = array_filter($asStored($fieldId), static fn (array $value): bool => ($value['name']['en_gb'] ?? '') !== 'Red');
$third = $save($base + ['id' => $fieldId, 'values' => $withoutRed]);
$check('[FV10] ★ removed: the value whose row is gone is removed', [$third['saved'], $stored($fieldId)], [true, [['White', null, 1], ['Navy', 'navy', 1]]]);

// Navy offered as an option of a product: it cannot be removed.
$navyId = (int) (ItemFieldValueService::byCode(fieldId: $fieldId, code: 'navy') ?? 0);
$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_option_values') . ' (' . $db->quoteName('item_id') . ', ' . $db->quoteName('value_id') . ') VALUES (1, ' . $navyId . ')')->execute();
$typed = array_filter($asStored($fieldId), static fn (array $value): bool => (int) $value['id'] !== $navyId);
$typed = array_map(static fn (array $value): array => ['name' => ['en_gb' => 'Snow', 'el_gr' => 'Χιόνι']] + $value, $typed);
$refused = $save(['name' => 'Colours', 'name_en_gb' => 'Colours'] + $base + ['id' => $fieldId, 'values' => $typed]);
$again = $screen($fieldId);
$check('[FV10] ★ a value a product uses left out: the save is refused before anything is written, with the reason; the form shows again what was typed, the value back at the end of the list', [
    $refused['saved'],
    $refused['error'] === Text::sprintf('COM_ALFA_ITEMFIELD_VALUE_DELETE_IN_USE', 1, 1),
    $stored($fieldId),
    (string) $db->setQuery('SELECT ' . $db->quoteName('name') . ' FROM ' . $db->quoteName('#__alfa_item_fields_en_gb') . ' WHERE ' . $db->quoteName('id_item_field') . ' = ' . $fieldId)->loadResult(),
    array_map(static fn (array $value): array => [(int) $value['id'], $value['name']['en_gb'] ?? ''], $again),
], [false, true, [['White', null, 1], ['Navy', 'navy', 1]], 'Colour', [[(int) $typed[array_key_first($typed)]['id'], 'Snow'], [$navyId, 'Navy']]]);
$keptSave = $save($base + ['id' => $fieldId, 'values' => array_combine(array_map(static fn (int $n): string => 'values' . $n, array_keys($again)), $again)]);
$check('[FV10] ★ saved again as shown: the typing is kept and the value in use stays', [$keptSave['saved'], $stored($fieldId)], [true, [['Snow', null, 1], ['Navy', 'navy', 1]]]);
$taken = $asStored($fieldId);
$taken['values0']['code'] = 'navy';
$codeRefused = $save($base + ['id' => $fieldId, 'values' => $taken]);
$check('[FV10] ★ a code another value has: refused before anything is written, the reason said, the values as they were', [
    $codeRefused['saved'], $codeRefused['error'], $stored($fieldId),
], [false, Text::sprintf('COM_ALFA_ITEMFIELD_VALUE_CODE_IN_USE', 'navy', $navyId), [['Snow', null, 1], ['Navy', 'navy', 1]]]);
$app->setUserState($stateKey, null);
$withoutList = $save($base + ['id' => $fieldId]);
$check('[FV10] ★ a save without the list, as a REST one, keeps the values as they are', [$withoutList['saved'], $stored($fieldId)], [true, [['Snow', null, 1], ['Navy', 'navy', 1]]]);
$db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_item_option_values'))->execute();
$emptyList = $save($base + ['id' => $fieldId, 'values' => []]);
$check('[FV10] ★ a list with no row, once no product uses a value: every value removed', [$emptyList['saved'], $stored($fieldId)], [true, []]);

// [FV11]
echo "FV11 a value not published\n";

// A product that offers Navy, as an option; the other product offers nothing yet. Navy is then set to No on the
// field's screen, and to Yes again.
$made = $save($base + ['id' => 0, 'values' => ['values0' => $row(0, 'Navy', 'Μπλε', 'navy', 1), 'values1' => $row(0, 'White', 'Λευκό', 'white', 1)]]);
$fieldId = $made['id'] ?? 0;
[$navyId, $whiteId] = array_map('intval', array_column(ItemFieldValueService::read(fieldId: $fieldId), 'id')) + [0, 0];

foreach ([501, 502] as $itemId) {
    $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_items') . ' (' . $db->quoteName('id') . ', ' . $db->quoteName('id_category_default') . ', ' . $db->quoteName('modified') . ') VALUES (' . $itemId . ", 0, '2026-12-01 00:00:00')")->execute();
}

$db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_option_values') . ' (' . $db->quoteName('item_id') . ', ' . $db->quoteName('value_id') . ') VALUES (501, ' . $navyId . ')')->execute();

/** The values a product's filter and search rows are built from. */
$indexed = static fn (int $itemId): array => array_map(static fn (object $reference): int => $reference->valueId, (new \Alfa\Component\Alfa\Administrator\Service\Projection\ItemFieldValueCollector())->collect($itemId));
/** The codes of the refusals a new option of a value meets on a product. */
$offer = static fn (int $itemId, int $valueId): array => array_map(static fn (object $refusal): string => $refusal->code, \Alfa\Component\Alfa\Administrator\Service\Catalog\ItemOptionService::of($itemId)->add(valueId: $valueId)->save()->refusals);
/** The products marked for their filter and search rows to be made again. */
$owed = static fn (): array => array_map('intval', $db->setQuery('SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $db->quoteName('projection_dirty_at') . ' IS NOT NULL ORDER BY ' . $db->quoteName('id'))->loadColumn() ?: []);
/** The field's screen posted back with Navy's switch set. */
$navySet = static function (int $state) use ($screen, $fieldId, $navyId): array {
    $rows = [];

    foreach ($screen($fieldId) as $at => $value) {
        $rows['values' . $at] = ['state' => (int) $value['id'] === $navyId ? $state : (int) $value['state']] + $value;
    }

    return $rows;
};

$check('[FV11] published: Navy is in the filter and search rows of the product that offers it', $indexed(501), [$navyId]);
$off = $save($base + ['id' => $fieldId, 'values' => $navySet(0)]);
$check('[FV11] ★ set to No: no longer added to a product, out of the filter and search rows, kept and listed where a product offers it', [
    $off['saved'], $stored($fieldId), $offer(502, $navyId), $indexed(501), array_column(\Alfa\Component\Alfa\Administrator\Service\Catalog\ItemOptionService::options(itemId: 501), 'value_id'),
], [true, [['Navy', 'navy', 0], ['White', 'white', 1]], ['value_invalid'], [], [$navyId]]);
$db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('projection_dirty_at') . ' = NULL')->execute();
$on = $save($base + ['id' => $fieldId, 'values' => $navySet(1)]);
$check('[FV11] ★ set to Yes again: the products that offer it are owed their filter and search rows, which then hold it again', [
    $on['saved'], $stored($fieldId), $owed(), $indexed(501),
], [true, [['Navy', 'navy', 1], ['White', 'white', 1]], [501], [$navyId]]);

echo "\nfield values subform: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

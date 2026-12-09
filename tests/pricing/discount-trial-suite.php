<?php

/**
 * A DISCOUNT RULE'S TRY ON A PRODUCT ANSWERS AS THE STOREFRONT CHARGES, AND NAMES EVERY REASON IT DOES NOT.
 *
 * By the owner's yes of 9 Dec a saved discount rule can be tried on one product, for a visitor who is not logged in or
 * a customer of a user group, in a language: whether it lowers the product's price now and, if not, why
 * (DiscountTrial, the task discount.trial, the Reach menu's Try on a product). The answer is the price engine's: the
 * storefront's own calculator prices the product for the visitor, and the reasons come from what the engine was given
 * and did and from the conditions its reach is built of (RuleReach::parts()). Each arm runs the real engine and the
 * real trial on the same records, and holds them to each other.
 *
 *   [DT1] ★ a rule that applies lowers the price: the trial says so with what it takes off, the price without it and
 *         with it, the price the calculator charges, and the name the product page gives it in the language tried
 *         (its name for shoppers in English, then in Greek).
 *   [DT2] ★ the product side, each reason alone and the engine leaving the rule out: not in its categories, not of
 *         its manufacturers, not among its products, under Except, new, the product set to take no rule, only some
 *         variants of it named (by their names).
 *   [DT3] ★ the shopper side: a rule for Wholesale is not for a visitor who is not logged in and lowers the price for
 *         a customer of Wholesale; a rule for some places, or for some customers by their accounts, is for neither.
 *   [DT4] ★ the rule itself: not published, its period ended, its period not started.
 *   [DT5] ★ what the engine did: an amount of zero; another rule that applies alone (Only this discount), named; the
 *         stacking, the rule applying after one that takes the whole price; a product whose price is zero; a product
 *         with no price for the visitor.
 *   [DT6] ★ the trial agrees with the engine on every arm: the price it says is the calculator's; it says the rule
 *         lowers the price exactly when the engine applies it and the price is lower than with the rule unpublished
 *         (for every rule that does not apply alone); and no arm is left without a reason.
 *   [DT7] the answer as the popup shows it: the sentence of each kind, the reasons written as text, a note of the
 *         variants the rule leaves out.
 *   [DT8] ★ a language whose texts cannot be read: the columns of its table cannot be read, and the trial stops with
 *         an error that names the table, never an answer that takes its texts for missing (the rule's name then
 *         empty, or another language's).
 *
 * Joomla's administrator application. On a site whose database is MySQL (an installed copy), the site's own database
 * server, as the shop has it: the run makes its tables under a table prefix of its own (ztrial, six letters and digits
 * of its own, and _) from the component's install SQL as MySQL runs it, and drops them when it ends; tables a stopped
 * run left are dropped first. No table of the shop is read or written and no stock moves. In this repository, SQLite
 * 3.16 or later in memory: the component's own tables from its install SQL, and the three statements of MySQL's the
 * engine's path speaks (SHOW TABLES, SHOW COLUMNS, DATE_ADD with INTERVAL) said in SQLite's words by the suite's
 * database.
 *
 *   php tests/pricing/discount-trial-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/discount-trial-suite.php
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
$adminLayouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';
$installSql = $installed ? $component . '/sql/install.mysql.utf8.sql' : $component . '/administrator/sql/install.mysql.utf8.sql';
// Joomla installs the component's language in the administrator's language folder, not in the component's own.
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';
// An installed copy runs on the site's own database server when the site's database is MySQL.
$siteConfig = $docroot . '/configuration.php';
$onSite = $installed && is_file($siteConfig) && preg_match('/\\$dbtype\\s*=\\s*[\'"](mysqli|mysql|pdomysql)[\'"]/i', (string) file_get_contents($siteConfig)) === 1;

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!is_file($adminLanguage)) {
    fwrite(STDERR, "The administrator's language file is not at {$adminLanguage}: the words cannot be read.\n");
    exit(2);
}

if (realpath($docroot . '/administrator/components/com_alfa/layouts') !== realpath($adminLayouts)) {
    fwrite(STDERR, "The docroot's administrator/components/com_alfa is not this copy: Joomla would draw its layouts, not these. Link it to this copy's administrator folder, or run the installed copy.\n");
    exit(2);
}

if (!$onSite && (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true))) {
    fwrite(STDERR, "PHP's pdo_sqlite is needed: the shop is made on SQLite in memory.\n");
    exit(2);
}

// SHOW COLUMNS is said by SQLite's pragma_table_info(), which SQLite has from 3.16 on: an older one fails it, and the
// trial's reads with it.
if (!$onSite && version_compare((string) (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn(), '3.16.0', '<')) {
    fwrite(STDERR, "SQLite 3.16 or later is needed: the run says MySQL's SHOW COLUMNS by its pragma_table_info().\n");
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

echo "A discount rule's Try on a product\n" . str_repeat('=', 70) . "\n";

// The run's configuration: on a site the site's own, for its database server, with the values below set over it.
$settings = ['secret' => 'discount-trial-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none', 'lifetime' => 15,
    'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default', 'sitename' => 'Shop', 'access' => 1];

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
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=discount&layout=edit';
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

use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrialVisitor;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountTrial;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\AppliedDiscount;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Layout\LayoutHelper;

/**
 * SQLite, with the three statements of MySQL's the engine's path speaks said in its words: the list of tables and of
 * a table's columns (MultilingualHelper reads them to join the texts of a language), and a date some days on
 * (NewProducts, a product's new period).
 */
final class TrialSqlite extends \Joomla\Database\Sqlite\SqliteDriver
{
    public function replacePrefix($sql, $prefix = '#__')
    {
        $sql = trim((string) parent::replacePrefix($sql, $prefix));

        if ($sql === 'SHOW TABLES') {
            return "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name";
        }

        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $sql, $table) === 1) {
            return "SELECT name FROM pragma_table_info('" . $table[1] . "')";
        }

        return (string) preg_replace_callback(
            '/DATE_ADD\((.+?), INTERVAL (.+?) DAY\)/',
            static fn (array $m): string => 'datetime(' . $m[1] . ", '+' || (" . $m[2] . ") || ' days')",
            $sql,
        );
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
    $prefix = 'ztrial' . bin2hex(random_bytes(3)) . '_';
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
        $drop($runTables('/^ztrial[0-9a-f]{6}_/'));
    } catch (\Throwable $e) {
        fwrite(STDERR, "The site's database cannot be reached: " . \Alfa\Component\Alfa\Administrator\Helper\ErrorText::of($e) . "\n");
        exit(2);
    }

    register_shutdown_function(static fn () => $drop($runTables('/^' . preg_quote($prefix, '/') . '/')));
} else {
    $db = new TrialSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
    $resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
    $resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
        $container,
        $db,
        \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
    )] + $resources->getValue($container));
}

// The component's own tables, from its install SQL: on MySQL its own statements, on SQLite in SQLite's words (no keys,
// comments or engine options).
$tables = [
    'alfa_discounts', 'alfa_discount_categories', 'alfa_discount_manufacturers', 'alfa_discount_places', 'alfa_discount_usergroups',
    'alfa_discount_users', 'alfa_discount_items', 'alfa_discount_excluded_items', 'alfa_discount_excluded_categories',
    'alfa_taxes', 'alfa_tax_categories', 'alfa_tax_manufacturers', 'alfa_tax_places', 'alfa_tax_usergroups', 'alfa_tax_users', 'alfa_tax_items',
    'alfa_currencies', 'alfa_items', 'alfa_items_categories', 'alfa_items_manufacturers', 'alfa_items_prices', 'alfa_item_combinations',
    'alfa_item_combination_values', 'alfa_item_fields', 'alfa_item_field_values', 'alfa_item_field_overrides', 'alfa_item_option_values',
    'alfa_places', 'alfa_places_tree',
];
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

// Joomla's own tables, as far as the trial reads them, and the texts of the languages: the shop's two, and a third whose
// columns DT8 cannot read. On MySQL in its utf8mb4, as Joomla makes its own.
$own = $onSite ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

foreach ([
    'CREATE TABLE `#__usergroups` (`id` INTEGER PRIMARY KEY, `parent_id` INTEGER, `lft` INTEGER, `rgt` INTEGER, `title` TEXT)' . $own,
    'CREATE TABLE `#__viewlevels` (`id` INTEGER PRIMARY KEY, `title` TEXT, `ordering` INTEGER, `rules` TEXT)' . $own,
    'CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` TEXT, `title` TEXT, `title_native` TEXT, `sef` TEXT, `image` TEXT, `description` TEXT, `metakey` TEXT, `metadesc` TEXT, `sitename` TEXT, `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $own,
    'CREATE TABLE `#__alfa_discounts_en_gb` (`id_discount` INTEGER, `name` TEXT, `name_customer` TEXT)' . $own,
    'CREATE TABLE `#__alfa_discounts_el_gr` (`id_discount` INTEGER, `name` TEXT, `name_customer` TEXT)' . $own,
    'CREATE TABLE `#__alfa_discounts_fr_fr` (`id_discount` INTEGER, `name` TEXT, `name_customer` TEXT)' . $own,
    'CREATE TABLE `#__alfa_items_en_gb` (`id_item` INTEGER, `name` TEXT, `alias` TEXT)' . $own,
    'CREATE TABLE `#__alfa_items_el_gr` (`id_item` INTEGER, `name` TEXT, `alias` TEXT)' . $own,
    'CREATE TABLE `#__alfa_item_fields_en_gb` (`id_item_field` INTEGER, `name` TEXT)' . $own,
    'CREATE TABLE `#__alfa_item_field_values_en_gb` (`id_item_field_value` INTEGER, `name` TEXT)' . $own,
    // Joomla's groups as a shop has them: Wholesale and Retail under Registered.
    "INSERT INTO `#__usergroups` VALUES (1, 0, 1, 12, 'Public'), (9, 1, 2, 3, 'Guest'), (2, 1, 4, 9, 'Registered'), (10, 2, 5, 6, 'Wholesale'), (11, 2, 7, 8, 'Retail'), (8, 1, 10, 11, 'Super Users')",
    "INSERT INTO `#__viewlevels` VALUES (1, 'Public', 0, '[1]'), (2, 'Registered', 2, '[2,8]'), (5, 'Guest', 1, '[9]')",
    "INSERT INTO `#__languages` VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1), (2, 0, 'el-GR', 'Greek', 'Ελληνικά', 'el', 'el_gr', '', '', '', '', 1, 1, 2)",
    "INSERT INTO `#__alfa_currencies` (`id`, `name`, `code`, `number`, `symbol`, `decimal_place`, `decimal_separator`, `thousand_separator`, `format_pattern`, `ordering`, `state`) VALUES (1, 'Euro', 'EUR', 978, '€', 2, ',', '.', '{number}{symbol}', 0, 1)",
] as $statement) {
    $db->setQuery($statement)->execute();
}

// Joomla on that database.
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadLanguage();
$language = $app->getLanguage();
$english = array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $english + $strings->getValue($language));
$app->loadDocument();
(new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
    ->setValue($app, (object) ['template' => 'atum', 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
$app->set('themeInherits', '');
(new ReflectionProperty(\Joomla\CMS\Component\ComponentHelper::class, 'components'))->setValue(null, [
    'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => json_encode(['default_currency' => 978, 'new_days' => 30])]),
    'com_users' => new \Joomla\CMS\Component\ComponentRecord(['id' => 2, 'option' => 'com_users', 'enabled' => 1, 'params' => json_encode(['guest_usergroup' => 9, 'new_usertype' => 2])]),
    'com_languages' => new \Joomla\CMS\Component\ComponentRecord(['id' => 3, 'option' => 'com_languages', 'enabled' => 1, 'params' => json_encode(['site' => 'en-GB', 'administrator' => 'en-GB'])]),
]);

$now = ActiveDateCondition::now();
$ago = gmdate('Y-m-d H:i:s', time() - 90 * 86400);

// The catalogue, in a demo's shape: Clothes 3 with Knitwear 7, Furniture 30; Woolworks 5 and Oakline 6.
//   101 Sweater (Knitwear, Woolworks) 50.00      102 Scarf (Knitwear, Woolworks) 20.00, set to take no discount rule
//   103 Table (Furniture, Oakline) 300.00        104 Jacket (Clothes, Woolworks) 80.00, made today
//   105 T-shirt (Clothes, Woolworks) 25.00, its variants 501 Red and 502 Blue
//   106 Sample (Clothes, Woolworks) 0.00         107 Poster (Clothes, Woolworks), no price
$products = [
    101 => ['Sweater', 'Πουλόβερ', 7, 5, '50', 1, $ago], 102 => ['Scarf', 'Κασκόλ', 7, 5, '20', 0, $ago], 103 => ['Table', 'Τραπέζι', 30, 6, '300', 1, $ago],
    104 => ['Jacket', 'Μπουφάν', 3, 5, '80', 1, $now], 105 => ['T-shirt', 'Μπλουζάκι', 3, 5, '25', 1, $ago], 106 => ['Sample', 'Δείγμα', 3, 5, '0', 1, $ago],
    107 => ['Poster', 'Αφίσα', 3, 5, null, 1, $ago],
];

foreach ($products as $id => [$en, $el, $category, $maker, $price, $rules, $created]) {
    $db->setQuery("INSERT INTO `#__alfa_items` (`id`, `id_category_default`, `discount_rules`, `state`, `created`, `modified`, `meta_data`, `layouts`) VALUES ({$id}, {$category}, {$rules}, 1, '{$created}', '{$created}', '{}', '{}')")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_categories` (`item_id`, `category_id`) VALUES ({$id}, {$category})")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_manufacturers` (`item_id`, `manufacturer_id`) VALUES ({$id}, {$maker})")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_en_gb` VALUES ({$id}, '{$en}', '')")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_el_gr` VALUES ({$id}, '{$el}', '')")->execute();

    if ($price !== null) {
        $db->setQuery("INSERT INTO `#__alfa_items_prices` (`value`, `item_id`, `mode`, `currency_id`, `usergroup_id`, `user_id`, `country_id`, `state`) VALUES ({$price}, {$id}, 'price', 0, 0, 0, 0, 1)")->execute();
    }
}

// The T-shirt's variants are made of the values of its Colour field, Red and Blue, as the variants grid names them.
foreach ([
    "INSERT INTO `#__alfa_item_combinations` (`id`, `item_id`, `signature`, `state`) VALUES (501, 105, 'red', 1), (502, 105, 'blue', 1)",
    "INSERT INTO `#__alfa_item_fields` (`id`, `type`) VALUES (60, 'choice')",
    "INSERT INTO `#__alfa_item_fields_en_gb` VALUES (60, 'Colour')",
    'INSERT INTO `#__alfa_item_field_values` (`id`, `item_field_id`, `ordering`) VALUES (61, 60, 1), (62, 60, 2)',
    "INSERT INTO `#__alfa_item_field_values_en_gb` VALUES (61, 'Red'), (62, 'Blue')",
    'INSERT INTO `#__alfa_item_combination_values` (`combination_id`, `value_id`) VALUES (501, 61), (502, 62)',
] as $statement) {
    $db->setQuery($statement)->execute();
}

// The rules, one for each case: id => [name, name for shoppers in English and in Greek, value, behavior, ordering,
// start, end, new products, new days, and its scope].
$rules = [
    1 => ['Knitwear 10%', 'Knitwear sale', 'Προσφορά πλεκτών', '10', 2, 2, null, null, 0, 0, ['categories' => [7]]],
    2 => ['Woolworks 5%', '', '', '5', 2, 0, null, null, 0, 0, ['manufacturers' => [5]]],
    3 => ['Sweater 15%', '', '', '15', 2, 0, null, null, 0, 0, ['items' => [[101, null]]]],
    4 => ['Knitwear but the sweater', '', '', '10', 2, 0, null, null, 0, 0, ['categories' => [7], 'excluded_items' => [[101, null]]]],
    5 => ['Clothes, not new', '', '', '10', 2, 0, null, null, 2, 30, ['categories' => [3]]],
    6 => ['Knitwear, kept back', '', '', '10', 2, 0, null, null, 0, 0, ['categories' => [7]]],
    7 => ['Ended', '', '', '10', 2, 0, null, '2020-01-01 00:00:00', 0, 0, ['categories' => [7]]],
    8 => ['Upcoming', '', '', '10', 2, 0, '2099-01-01 00:00:00', null, 0, 0, ['categories' => [7]]],
    9 => ['Wholesale 20%', '', '', '20', 2, 0, null, null, 0, 0, ['usergroups' => [10]]],
    10 => ['One place', '', '', '10', 2, 0, null, null, 0, 0, ['places' => [77]]],
    11 => ['One customer', '', '', '10', 2, 0, null, null, 0, 0, ['users' => [42]]],
    12 => ['Nothing off', '', '', '0', 2, 0, null, null, 0, 0, ['categories' => [7]]],
    13 => ['Knitwear 30% alone', '', '', '30', 0, 9, null, null, 0, 0, ['categories' => [7]]],
    14 => ['All off', '', '', '100', 2, 1, null, null, 0, 0, ['categories' => [7]]],
    15 => ['Red T-shirt', '', '', '10', 2, 0, null, null, 0, 0, ['items' => [[105, 501]]]],
    16 => ['T-shirt but blue', '', '', '10', 2, 0, null, null, 0, 0, ['items' => [[105, null]], 'excluded_items' => [[105, 502]]]],
];
$scopeTables = ['categories' => ['alfa_discount_categories', 'category_id'], 'manufacturers' => ['alfa_discount_manufacturers', 'manufacturer_id'],
    'usergroups' => ['alfa_discount_usergroups', 'usergroup_id'], 'places' => ['alfa_discount_places', 'place_id'], 'users' => ['alfa_discount_users', 'user_id']];

foreach ($rules as $id => [$name, $customerEn, $customerEl, $value, $behavior, $ordering, $up, $down, $newProducts, $newDays, $scope]) {
    $date = static fn (?string $moment): string => $moment === null ? 'NULL' : "'{$moment}'";
    $db->setQuery("INSERT INTO `#__alfa_discounts` (`id`, `value`, `is_amount`, `behavior`, `state`, `publish_up`, `publish_down`, `modified`, `ordering`, `apply_before_tax`, `new_products`, `new_days`) VALUES ({$id}, {$value}, 0, {$behavior}, 0, {$date($up)}, {$date($down)}, '{$ago}', {$ordering}, 1, {$newProducts}, {$newDays})")->execute();
    $db->setQuery("INSERT INTO `#__alfa_discounts_en_gb` VALUES ({$id}, " . $db->quote($name) . ', ' . $db->quote($customerEn) . ')')->execute();
    $db->setQuery("INSERT INTO `#__alfa_discounts_el_gr` VALUES ({$id}, " . $db->quote($name) . ', ' . $db->quote($customerEl) . ')')->execute();

    foreach ($scope as $part => $values) {
        foreach ($values as $one) {
            if ($part === 'items' || $part === 'excluded_items') {
                $db->setQuery('INSERT INTO `#__alfa_discount_' . $part . "` (`discount_id`, `item_id`, `combination_id`) VALUES ({$id}, {$one[0]}, " . ($one[1] ?? 'NULL') . ')')->execute();
            } else {
                [$table, $column] = $scopeTables[$part];
                $db->setQuery('INSERT INTO `#__' . $table . "` (`discount_id`, `{$column}`) VALUES ({$id}, {$one})")->execute();
            }
        }
    }
}

/** Only these rules are published. */
$publish = static function (array $ids) use ($db): void {
    $db->setQuery('UPDATE `#__alfa_discounts` SET `state` = CASE WHEN `id` IN (' . (implode(',', array_map('intval', $ids)) ?: '0') . ') THEN 1 ELSE 0 END')->execute();
};

/** The visitor: 0 not logged in, else a customer of that group. */
$visitorOf = static fn (int $group): \Joomla\CMS\User\User => SectionTrialVisitor::of(db: $db, groupId: $group);

/** The storefront's price for the visitor, by the calculator itself, and the rules it applied. */
$storefront = static function (int $itemId, int $group) use ($visitorOf): array {
    PriceDataLoader::forgetLoaded();
    $context = PriceContext::forIndex(currencyId: Currency::getDefault()->getId(), placeId: 0, usergroupId: 0)->withCustomer(customer: $visitorOf($group));
    $result = (new PriceCalculator())->calculate($itemId, 1, $context);

    return $result->isPriced()
        ? ['price' => $result->getTotal()->format(), 'cents' => $result->getTotal()->getMinorUnits(), 'applied' => array_map(static fn (AppliedDiscount $one): int => $one->id, $result->getDiscounts()->getApplied())]
        : ['price' => '', 'cents' => null, 'applied' => []];
};

/** The trial of a rule on a product, the rules published as given, with what the storefront charges then. */
$arms = [];
$try = static function (string $arm, int $ruleId, int $itemId, array $published, int $group = 0, string $tag = 'en_gb') use ($db, $publish, $visitorOf, $storefront, &$arms): array {
    $publish($published);

    try {
        $answer = DiscountTrial::run(db: $db, discountId: $ruleId, itemId: $itemId, visitor: $visitorOf($group), visitorName: $group > 0 ? 'Group ' . $group : 'Not logged in', language: $tag);
    } catch (\Throwable $e) {
        $answer = ['error' => $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'lowers' => null, 'reasons' => [], 'price' => '', 'notes' => []];
    }

    $shop = $storefront($itemId, $group);
    // The same shop without the rule: what the storefront charges when it is not published.
    $publish(array_diff($published, [$ruleId]));
    $without = $storefront($itemId, $group);
    $arms[$arm] = ['rule' => $ruleId, 'answer' => $answer, 'shop' => $shop, 'without' => $without];

    return $answer;
};
$said = static fn (array $answer): array => ['lowers' => $answer['lowers'], 'reasons' => $answer['reasons']] + (isset($answer['error']) ? ['error' => $answer['error']] : []);

// [DT1]
echo "DT1 a rule that applies lowers the price\n";
$english = $try('applies, English', 1, 101, [1]);
$check('[DT1] ★ it lowers the price: 5,00€ off, 50,00€ without it, 45,00€ with it, named as the product page names it in English', [
    $english['lowers'] ?? null, $english['took'] ?? null, $english['without'] ?? null, $english['price'] ?? null, $english['named'] ?? null, $english['reasons'] ?? null, $english['error'] ?? null,
], [true, '5,00€', '50,00€', '45,00€', 'Knitwear sale', [], null]);
$greek = $try('applies, Greek', 1, 101, [1], 0, 'el_gr');
$check('[DT1] in Greek the product page names it by its Greek name for shoppers; the price is the same', [$greek['named'] ?? null, $greek['price'] ?? null], ['Προσφορά πλεκτών', '45,00€']);

// [DT2]
echo "DT2 the product side\n";
$check('[DT2] ★ not in its categories', $said($try('categories', 1, 103, [1])), ['lowers' => false, 'reasons' => ['The product is not in its categories.']]);
$check('[DT2] ★ not of its manufacturers', $said($try('manufacturers', 2, 103, [2])), ['lowers' => false, 'reasons' => ['The product is not of its manufacturers.']]);
$check('[DT2] ★ not among its products', $said($try('products', 3, 103, [3])), ['lowers' => false, 'reasons' => ['It names other products, not this one.']]);
$check('[DT2] ★ left out under Except', $said($try('excluded', 4, 101, [4])), ['lowers' => false, 'reasons' => ['It leaves this product out, under Except: products or Except: categories.']]);
$check('[DT2] ★ new, for a rule that leaves new products out for its own days', $said($try('new', 5, 104, [5])), ['lowers' => false, 'reasons' => ['It leaves newly added products out, and this product counts as new now.']]);
$check('[DT2] ★ the product set to take no discount rule', $said($try('switched off', 1, 102, [1])), ['lowers' => false, 'reasons' => ['The product is set to Excluded from all rules, under Discount rules on its form.']]);
$check('[DT2] ★ only some variants of it named, by their names', $said($try('variants', 15, 105, [15])), ['lowers' => false, 'reasons' => ['It names only some variants of this product, not the product itself: Red.']]);

// [DT3]
echo "DT3 the shopper side\n";
$check('[DT3] ★ a rule for Wholesale is not for a visitor who is not logged in', $said($try('group, guest', 9, 101, [9])), ['lowers' => false, 'reasons' => ['It is not for this visitor\'s user group.']]);
$wholesale = $try('group, Wholesale', 9, 101, [9], 10);
$check('[DT3] ★ and lowers the price for a customer of Wholesale', [$wholesale['lowers'] ?? null, $wholesale['took'] ?? null, $wholesale['price'] ?? null], [true, '10,00€', '40,00€']);
$check('[DT3] a rule for some places only is not for a visitor whose place is not known', $said($try('places', 10, 101, [10])), ['lowers' => false, 'reasons' => ['It is for some places only, and a visitor whose place is not known is not in them.']]);
$check('[DT3] a rule for some customers by their accounts is not for a customer of a group', $said($try('users', 11, 101, [11], 10)), ['lowers' => false, 'reasons' => ['It is for some customers only, chosen one by one, and a visitor of a user group is not one of them.']]);

// [DT4]
echo "DT4 the rule itself\n";
$check('[DT4] ★ not published', $said($try('unpublished', 6, 101, [])), ['lowers' => false, 'reasons' => ['The rule is not published.']]);
$check('[DT4] ★ its period ended', $said($try('ended', 7, 101, [7])), ['lowers' => false, 'reasons' => ['Its period has ended.']]);
$check('[DT4] ★ its period not started', $said($try('upcoming', 8, 101, [8])), ['lowers' => false, 'reasons' => ['Its period has not started yet.']]);

// [DT5]
echo "DT5 what the engine did\n";
$check('[DT5] ★ an amount of zero', $said($try('zero', 12, 101, [12])), ['lowers' => false, 'reasons' => ['Its amount is zero or less, so it lowers no price.']]);
$check('[DT5] ★ another rule that applies alone, named', $said($try('alone', 1, 101, [1, 13])), ['lowers' => false, 'reasons' => ['Another rule, Knitwear 30% alone, applies alone on this product (Only this discount), so this one does not apply with it.']]);
$check('[DT5] ★ the stacking: it applies after a rule that takes the whole price', $said($try('stacking', 1, 101, [1, 14])), ['lowers' => false, 'reasons' => ['It applies, but the rules applied with it already take the whole price, so it takes nothing more.']]);
$check('[DT5] a product whose price is zero', $said($try('zero price', 2, 106, [2])), ['lowers' => false, 'reasons' => ['It applies, but the product\'s price is zero without it, so there is nothing for it to take.']]);
$check('[DT5] a product with no price for the visitor', $said($try('no price', 2, 107, [2])), ['lowers' => false, 'reasons' => ['The product has no price for this visitor, so no rule lowers it.']]);
$but = $try('note', 16, 105, [16]);
$check('[DT5] a rule naming the product and leaving a variant out lowers the product\'s price and notes the variant', [$but['lowers'] ?? null, $but['notes'] ?? null], [true, ['It leaves out these variants of the product: Blue.']]);

// [DT6]
echo "DT6 the trial agrees with the engine on every arm\n";
$disagree = [];

foreach ($arms as $arm => ['rule' => $ruleId, 'answer' => $answer, 'shop' => $shop, 'without' => $without]) {
    $alone = (int) $db->setQuery('SELECT `behavior` FROM `#__alfa_discounts` WHERE `id` = ' . $ruleId)->loadResult() === 0;
    $engineLowers = \in_array($ruleId, $shop['applied'], true) && ($alone || ($shop['cents'] !== null && $without['cents'] !== null && $shop['cents'] < $without['cents']));

    if (($answer['price'] ?? '') !== $shop['price'] || ($answer['lowers'] ?? null) !== $engineLowers || \in_array('The price engine gives this product no lower price by it, for a reason the trial cannot name.', $answer['reasons'] ?? [], true)) {
        $disagree[$arm] = ['said' => [$answer['price'] ?? '', $answer['lowers'] ?? null], 'engine' => [$shop['price'], $engineLowers]];
    }
}

$check('[DT6] ★ on every arm (' . \count($arms) . ') the price said is the calculator\'s, the rule lowers it exactly when the engine applies it and charges less than without it, and no arm is left without a reason', $disagree, []);
$check('[DT6] among them, the four that lower the price and the eighteen that do not', [
    \count(array_filter($arms, static fn (array $one): bool => ($one['answer']['lowers'] ?? null) === true)),
    \count(array_filter($arms, static fn (array $one): bool => ($one['answer']['lowers'] ?? null) === false)),
], [4, 18]);

// [DT7]
echo "DT7 the answer as the popup shows it\n";
$layout = static fn (array $answer): string => LayoutHelper::render('discount.trial', $answer + ['rule' => 'R', 'product' => 'P', 'visitor' => 'V', 'language' => 'English'], null, ['component' => 'com_alfa', 'client' => 1]);
$lowered = $layout($english);
$refused = $layout(['lowers' => false, 'price' => '50,00€', 'without' => '', 'took' => '', 'named' => '', 'reasons' => ['<b>It names</b> no one.'], 'notes' => ['It leaves out these variants of the product: #502.']]);
$check('[DT7] the answer of a rule that lowers the price says so, with what it takes off and its name on the page', [
    str_contains($lowered, 'data-discount-trial-lowers="1"'), str_contains($lowered, 'It lowers this product\'s price now.'),
    str_contains($lowered, 'It takes 5,00€ off: 50,00€ without it, 45,00€ with it.'), str_contains($lowered, 'The product page names it: Knitwear sale'),
], [true, true, true, true]);
$check('[DT7] the answer of one that does not says what the visitor pays, its reasons as text, and the variants it leaves out', [
    str_contains($refused, 'data-discount-trial-lowers="0"'), str_contains($refused, 'The visitor pays 50,00€.'),
    str_contains($refused, '&lt;b&gt;It names&lt;/b&gt; no one.'), str_contains($refused, 'It leaves out these variants of the product: #502.'),
], [true, true, true, true]);

// [DT8]
echo "DT8 a language whose texts cannot be read\n";
// The database refuses to say the columns of the third language's table, as SQLite before 3.16 refuses the statement
// that says them, while the table itself is read as any other: the trial is the first to ask for them.
$publish([1]);
$french = $db->replacePrefix('#__alfa_discounts_fr_fr');
$db->setMonitor(new class ($french) implements \Joomla\Database\QueryMonitorInterface {
    public function __construct(private string $table)
    {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if (preg_match('/^(SHOW COLUMNS FROM `|SELECT name FROM pragma_table_info\(\')' . preg_quote($this->table, '/') . '[`\']/', $sql) === 1) {
            throw new \RuntimeException('The database cannot say the columns of ' . $this->table . '.');
        }
    }

    public function stopQuery(): void
    {
    }
});

try {
    $unread = DiscountTrial::run(db: $db, discountId: 1, itemId: 101, visitor: $visitorOf(0), visitorName: 'Not logged in', language: 'fr_fr');
    $stopped = ['answered', $unread['lowers'], $unread['named']];
} catch (\RuntimeException $e) {
    $stopped = ['stopped', str_contains($e->getMessage(), 'Could not read the columns of "' . $french . '"')];
} finally {
    $db->setMonitor(null);
}

$check('[DT8] ★ the columns of its table cannot be read: the trial stops with an error that names the table, and does not answer as if the language had no texts', $stopped, ['stopped', true]);

echo "\ndiscount trial: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

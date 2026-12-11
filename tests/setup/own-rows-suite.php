<?php

/**
 * ON A RUN THE KITS OF THE RUN'S OWN WRITE THE RUN'S TABLES AND HOLD NO COPY; OFF A RUN THEY NEVER WRITE THE SHOP'S.
 *
 * tests/harness/OwnRows.php is the one rule of the kits (OwnShop, OwnStatuses, OwnMethods, OwnCatalogue,
 * OwnCurrencies, OwnTaxes, HeldRules, HeldPlaces): on a run of its own tables (harness IsolatedRun) the run's tables
 * are the process's own, so nothing is held in the seam's copies there and the rows are written in the run's tables;
 * off a run they are written in this process's copies (harness ProcessSeam), and a table the seam does not hold is
 * never written (build 88: the kits held copies on the run's driver, temporary tables under the run's own names,
 * which hid the run's rows from its workers and which the run's drop took in place of its tables). This suite is on
 * a run: its database is SQLite in memory, the run's tables, and IsolatedRun says so (its run set as a site's run
 * records itself).
 *
 *   [OR1] ★ OwnStatuses on a run: alone() unpublishes the statuses the run laid and takes their singleton roles away,
 *         make() writes a quiet status of the run's own in the run's status table with its name in every language
 *         table, no table is held in a copy, and ours() knows the run's status and not one the run laid
 *   [OR2] ★ OwnMethods on a run: engage() unpublishes the methods the run laid and writes one payment and one shipping
 *         method of the run's own in the run's tables, each with its name and the 0 row of every scope, the shipping
 *         method's tax Fixed; shipment() adds one more; no table is held in a copy
 *   [OR3] ★ off a run, a table the seam does not hold is never written: insert(), link(), update() and delete()
 *         refuse before any statement, the table as it was
 *   [OR4] ★ HeldRules on a run: engage() holds no copy, quiet() switches the run's published rules off in its table
 *   [OR5] ★ HeldPlaces on a run: engage() names the run's tables of the places and holds none of them
 *   [OR6] ★ OwnCatalogue on a run: a category of the run's own in the run's table, its name and alias in every language
 *         table, no copy held
 *   [OR7] ★ OwnCurrencies on a run: a currency of the run's own in the run's table, its code one the table does not
 *         use, no copy held
 *   [OR8] ★ OwnTaxes on a run: a tax of the run's own in the run's tables, its name, its categories and the 0 row of
 *         every other scope, no copy held
 *   [OR9] ★ one rule: no kit calls the seam's writers itself, and OwnShop has no run test of its own
 *         (OwnRows::onRun()); no suite under tests/ that starts a run calls ProcessSeam::engage() or
 *         ProcessSeam::insert(), but the seam's and the run's own suites (process-seam, default-seal, isolated-run,
 *         and row-sums, whose RW3 measures the seam and ShopChanges on 100,000 rows) and own-shop-rows, whose seam
 *         case runs off a run in its parent process
 *   [OR10] ★ delete() on a run removes the rows named in the run's table, a list matching any of its values; a removal
 *          that names no row is refused
 *
 *   php tests/setup/own-rows-suite.php joomla=<docroot>     (from the repository)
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

if (!is_file($docroot . '/administrator/includes/defines.php') || !\extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Run with joomla=<docroot> and PHP's pdo_sqlite: the suite's database is SQLite in memory.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';
require_once \dirname(__DIR__) . '/harness/OwnRows.php';
require_once \dirname(__DIR__) . '/harness/OwnStatuses.php';
require_once \dirname(__DIR__) . '/harness/OwnMethods.php';
require_once \dirname(__DIR__) . '/harness/OwnCatalogue.php';
require_once \dirname(__DIR__) . '/harness/OwnCurrencies.php';
require_once \dirname(__DIR__) . '/harness/OwnTaxes.php';
require_once \dirname(__DIR__) . '/harness/HeldRules.php';
require_once \dirname(__DIR__) . '/harness/HeldPlaces.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', is_dir($component . '/site/src') ? $component . '/site/src' : \dirname($component, 3) . '/components/com_alfa/src');

use Joomla\Database\Sqlite\SqliteDriver;

/**
 * SQLite answering the two listings the kits read as MySQL says them: a run's tables by a pattern, a table's columns.
 * Only the forms SQLite 3.7.17 knows (the build's server): a table's columns come from PRAGMA table_info, whose rows
 * name a column 'name', answered as MySQL's 'Field' (no pragma_table_info(), a table-valued function of 3.16).
 */
final class OwnRowsSqlite extends SqliteDriver
{
    /** Whether the statement asked last is a listing of a table's columns. */
    private bool $columns = false;

    public function replacePrefix($sql, $prefix = '#__')
    {
        $sql = trim((string) parent::replacePrefix($sql, $prefix));
        $this->columns = false;

        if (preg_match("/^SHOW TABLES LIKE ('(?:[^']|'')*')$/", $sql, $like) === 1) {
            return "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE " . $like[1] . " ESCAPE '\\'";
        }

        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $sql, $table) === 1) {
            $this->columns = true;

            return "PRAGMA table_info('" . $table[1] . "')";
        }

        return $sql;
    }

    public function loadAssocList($key = '', $column = '')
    {
        $rows = parent::loadAssocList($key, $column);

        return $this->columns ? array_map(static fn (array $row): array => ['Field' => $row['name']] + $row, $rows) : $rows;
    }
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n    want "
        . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "The kits of the run's own, on a run and off one\n" . str_repeat('=', 70) . "\n";

/** The run this process is on, as IsolatedRun keeps it (a site's run records itself so): set, or none. */
$onRun = static function (?array $state): void {
    (new ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, $state);
};
$onRun(['prefix' => 'or_', 'site' => 'os_', 'log' => sys_get_temp_dir()]);

/** The run's tables in memory: the statuses and the methods as the run lays them, with the rows it laid. */
$db = new OwnRowsSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'or_']);
$db->connect();
$statusColumns = implode(', ', array_map(
    static fn (string $column): string => '`' . $column . '` ' . (\in_array($column, ['color', 'bg_color', 'email_layout_customer', 'email_layout_admin', 'issues_doc_rules'], true) ? 'TEXT' : 'INTEGER'),
    array_keys(OwnStatuses::QUIET),
));
$methodColumns = '`type` TEXT NOT NULL, `color` TEXT, `bg_color` TEXT, `params` TEXT, `show_on_product` INTEGER, `ordering` INTEGER,'
    . ' `created_by` INTEGER, `modified_by` INTEGER, `state` INTEGER';
$statements = [
    'CREATE TABLE `#__alfa_orders_statuses` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `modified` TEXT, ' . $statusColumns . ')',
    'CREATE TABLE `#__alfa_orders_statuses_en_gb` (`id_orderstatus` INTEGER NOT NULL, `name` TEXT, `name_customer` TEXT, `email_positions_customer` TEXT, `email_positions_admin` TEXT)',
    'CREATE TABLE `#__alfa_orders_statuses_el_gr` (`id_orderstatus` INTEGER NOT NULL, `name` TEXT)',
    'CREATE TABLE `#__alfa_orderstatus_recipients` (`id_orderstatus` INTEGER NOT NULL, `user_id` INTEGER NOT NULL)',
    "INSERT INTO `#__alfa_orders_statuses` (`id`, `state`, `is_initial`, `is_customer_cancel`) VALUES (1, 1, 1, 0), (2, 1, 0, 1), (3, 0, 0, 0)",
    'CREATE TABLE `#__alfa_payments` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, ' . $methodColumns . ')',
    'CREATE TABLE `#__alfa_shipments` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, ' . $methodColumns . ', `shipping_tax_mode` TEXT)',
    'CREATE TABLE `#__alfa_payments_en_gb` (`id_payment` INTEGER NOT NULL, `name` TEXT, `description` TEXT)',
    'CREATE TABLE `#__alfa_shipments_en_gb` (`id_shipment` INTEGER NOT NULL, `name` TEXT, `description` TEXT)',
    "INSERT INTO `#__alfa_payments` (`id`, `type`, `state`) VALUES (1, 'standard', 1)",
    "INSERT INTO `#__alfa_shipments` (`id`, `type`, `state`) VALUES (1, 'standard', 1)",
];

// Every scope, rule and list table of a method: its method's column and the one it names.
$named = ['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'users' => 'user_id', 'usergroups' => 'usergroup_id',
    'places' => 'place_id', 'shipments' => 'shipment_id', 'taxes' => 'tax_id', 'fee_taxes' => 'tax_id', 'excluded_categories' => 'category_id'];

foreach (OwnMethods::tables() as $table) {
    if (preg_match('/^alfa_(payment|shipment)_([a-z_]+)$/', $table, $part) === 1) {
        $statements[] = 'CREATE TABLE `#__' . $table . '` (`' . $part[1] . '_id` INTEGER NOT NULL, `' . $named[$part[2]] . '` INTEGER NOT NULL)';
    }
}

// The rules, the places, the catalogue, the currencies and the taxes, as the run lays them.
array_push(
    $statements,
    'CREATE TABLE `#__alfa_discounts` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `state` INTEGER)',
    'CREATE TABLE `#__alfa_discounts_en_gb` (`id_discount` INTEGER NOT NULL, `name` TEXT)',
    'CREATE TABLE `#__alfa_discount_places` (`discount_id` INTEGER NOT NULL, `place_id` INTEGER NOT NULL)',
    'INSERT INTO `#__alfa_discounts` (`id`, `state`) VALUES (1, 1), (2, 1), (3, 0)',
    'CREATE TABLE `#__alfa_places` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `code2` TEXT)',
    'CREATE TABLE `#__alfa_places_en_gb` (`id_place` INTEGER NOT NULL, `name` TEXT)',
    'CREATE TABLE `#__alfa_categories` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `parent_id` INTEGER, `state` INTEGER, `modified` TEXT)',
    'CREATE TABLE `#__alfa_categories_en_gb` (`id_category` INTEGER NOT NULL, `name` TEXT, `alias` TEXT)',
    "INSERT INTO `#__alfa_categories` (`id`, `parent_id`, `state`) VALUES (1, 0, 1)",
    'CREATE TABLE `#__alfa_currencies` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `name` TEXT, `code` TEXT, `number` INTEGER, `symbol` TEXT,'
    . ' `decimal_place` INTEGER, `decimal_separator` TEXT, `thousand_separator` TEXT, `format_pattern` TEXT, `ordering` INTEGER, `state` INTEGER,'
    . ' `created_by` INTEGER, `modified_by` INTEGER)',
    "INSERT INTO `#__alfa_currencies` (`id`, `name`, `code`, `number`) VALUES (1, 'Euro', 'EUR', 978), (2, 'An earlier run''s', 'QMA', NULL)",
    'CREATE TABLE `#__alfa_taxes` (`id` INTEGER PRIMARY KEY AUTOINCREMENT, `value` TEXT, `behavior` INTEGER, `state` INTEGER, `created_by` INTEGER,'
    . ' `modified` TEXT, `modified_by` INTEGER, `ordering` INTEGER)',
    'CREATE TABLE `#__alfa_taxes_en_gb` (`id_tax` INTEGER NOT NULL, `name` TEXT)',
    "INSERT INTO `#__alfa_taxes` (`id`, `value`, `state`) VALUES (1, '24.000', 1)",
);

foreach (['categories' => 'category_id', 'manufacturers' => 'manufacturer_id', 'places' => 'place_id', 'usergroups' => 'usergroup_id', 'users' => 'user_id'] as $scope => $column) {
    $statements[] = 'CREATE TABLE `#__alfa_tax_' . $scope . '` (`tax_id` INTEGER NOT NULL, `' . $column . '` INTEGER NOT NULL)';
}

foreach ($statements as $statement) {
    $db->setQuery($statement)->execute();
}

$rows = static fn (string $sql): array => $db->setQuery($sql)->loadRowList();
$held = static fn (array $tables): array => array_values(array_filter($tables, static fn (string $table): bool => ProcessSeam::holds($table)));

// ── OR1 ─────────────────────────────────────────────────────────────────────
echo "OR1 the statuses on a run\n";
$statuses = static function () use ($db, $rows, $held): array|string {
    try {
        OwnStatuses::alone($db);
        $own = OwnStatuses::make($db, 'Own rows quiet');

        return [
            $held([...OwnStatuses::HELD, 'alfa_orders_statuses_en_gb', 'alfa_orders_statuses_el_gr']),
            $rows('SELECT `id`, `state`, `is_initial`, `is_customer_cancel` FROM `#__alfa_orders_statuses` WHERE `id` <= 3 ORDER BY `id`'),
            $rows('SELECT `state`, `notify_customer`, `issues_doc_rules` FROM `#__alfa_orders_statuses` WHERE `id` = ' . $own),
            $rows('SELECT `name`, `name_customer` FROM `#__alfa_orders_statuses_en_gb` WHERE `id_orderstatus` = ' . $own),
            $rows('SELECT `name` FROM `#__alfa_orders_statuses_el_gr` WHERE `id_orderstatus` = ' . $own),
            OwnStatuses::ours($own), OwnStatuses::ours(1),
        ];
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    }
};
$check('[OR1] ★ OwnStatuses on a run: the laid statuses unpublished without their roles, the run\'s own written in the run\'s tables with its names, no copy held, ours() knows it', $statuses(), [
    [],
    [[1, 0, 0, 0], [2, 0, 0, 0], [3, 0, 0, 0]],
    [[1, 0, null]],
    [['Own rows quiet', 'Own rows quiet']],
    [['Own rows quiet']],
    true, false,
]);

// ── OR2 ─────────────────────────────────────────────────────────────────────
echo "OR2 the methods on a run\n";
$methods = static function () use ($db, $rows, $held): array|string {
    try {
        [$payment, $shipment] = OwnMethods::engage($db,
            payment: ['type' => 'standard', 'name' => 'Own rows payment', 'params' => []],
            shipment: ['type' => 'standard', 'name' => 'Own rows shipment', 'params' => OwnMethods::charging('5.00')]);
        $another = OwnMethods::shipment(['type' => 'standard', 'name' => 'Own rows carriage', 'params' => [], 'ordering' => 1]);

        return [
            $held([...OwnMethods::tables(), 'alfa_payments_en_gb', 'alfa_shipments_en_gb']),
            $rows('SELECT `id`, `state` FROM `#__alfa_payments` ORDER BY `id`'),
            $rows('SELECT `id`, `state`, `shipping_tax_mode` FROM `#__alfa_shipments` ORDER BY `id`'),
            $rows('SELECT `name` FROM `#__alfa_payments_en_gb` WHERE `id_payment` = ' . $payment),
            $rows('SELECT `id_shipment`, `name` FROM `#__alfa_shipments_en_gb` ORDER BY `id_shipment`'),
            $rows('SELECT `category_id` FROM `#__alfa_payment_categories` WHERE `payment_id` = ' . $payment),
            $rows('SELECT `usergroup_id` FROM `#__alfa_shipment_usergroups` WHERE `shipment_id` = ' . $shipment),
            [$payment, $shipment, $another],
        ];
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    }
};
$check('[OR2] ★ OwnMethods on a run: the laid methods unpublished, the run\'s own written in the run\'s tables with their names and the 0 row of each scope, one more added, no copy held', $methods(), [
    [],
    [[1, 0], [2, 1]],
    [[1, 0, null], [2, 1, 'fixed'], [3, 1, 'fixed']],
    [['Own rows payment']],
    [[2, 'Own rows shipment'], [3, 'Own rows carriage']],
    [[0]],
    [[0]],
    [2, 2, 3],
]);

/** What a kit answered, or what it threw. */
$attempt = static function (callable $call): mixed {
    try {
        return $call();
    } catch (Throwable $e) {
        return 'threw ' . $e::class . ': ' . $e->getMessage();
    }
};

// ── OR4 ─────────────────────────────────────────────────────────────────────
echo "OR4 the rules on a run\n";
$check('[OR4] ★ HeldRules on a run: engage() holds no copy, quiet() switches the run\'s published discounts off in its table', $attempt(static function () use ($db, $rows, $held): array {
    HeldRules::engage($db, 'discount');

    return [$held(HeldRules::tables('discount')), HeldRules::quiet('discount'), $rows('SELECT `id`, `state` FROM `#__alfa_discounts` ORDER BY `id`')];
}), [[], 2, [[1, 0], [2, 0], [3, 0]]]);

// ── OR5 ─────────────────────────────────────────────────────────────────────
echo "OR5 the places on a run\n";
$check('[OR5] ★ HeldPlaces on a run: engage() names the run\'s tables of the places and holds none of them', $attempt(static function () use ($db, $held): array {
    $tables = HeldPlaces::engage($db);

    return [$tables, $held($tables)];
}), [['alfa_discount_places', 'alfa_payment_places', 'alfa_places', 'alfa_places_en_gb', 'alfa_shipment_places', 'alfa_tax_places'], []]);

// ── OR6 ─────────────────────────────────────────────────────────────────────
echo "OR6 the catalogue on a run\n";
$check('[OR6] ★ OwnCatalogue on a run: a category of the run\'s own in the run\'s table with its name and alias, no copy held', $attempt(static function () use ($db, $rows, $held): array {
    $category = OwnCatalogue::category($db, name: 'Own rows shelf');

    return [
        $held(['alfa_categories', 'alfa_categories_en_gb']), $category,
        $rows('SELECT `parent_id`, `state` FROM `#__alfa_categories` WHERE `id` = ' . $category),
        $rows('SELECT `name`, `alias` FROM `#__alfa_categories_en_gb` WHERE `id_category` = ' . $category),
    ];
}), [[], 2, [[0, 1]], [['Own rows shelf', 'own-rows-shelf']]]);

// ── OR7 ─────────────────────────────────────────────────────────────────────
echo "OR7 the currencies on a run\n";
$check('[OR7] ★ OwnCurrencies on a run: a currency of the run\'s own in the run\'s table, a code the table does not use, no copy held', $attempt(static function () use ($db, $rows, $held): array {
    $currency = OwnCurrencies::make($db, name: 'Own rows money', decimals: 3);

    return [$held(['alfa_currencies']), $rows('SELECT `id`, `code`, `symbol`, `decimal_place`, `number` FROM `#__alfa_currencies` WHERE `id` = ' . $currency)];
}), [[], [[3, 'QMB', 'QMB', 3, null]]]);

// ── OR8 ─────────────────────────────────────────────────────────────────────
echo "OR8 the taxes on a run\n";
$check('[OR8] ★ OwnTaxes on a run: a tax of the run\'s own in the run\'s tables, its name, its category and the 0 row of every other scope, no copy held', $attempt(static function () use ($db, $rows, $held): array {
    $tax = OwnTaxes::make($db, name: 'Own rows 13', value: 13.0, behavior: 1, categories: [5]);

    return [
        $held(['alfa_taxes', 'alfa_taxes_en_gb', 'alfa_tax_categories', 'alfa_tax_users']), $tax,
        $rows('SELECT `value`, `behavior`, `state` FROM `#__alfa_taxes` WHERE `id` = ' . $tax),
        $rows('SELECT `name` FROM `#__alfa_taxes_en_gb` WHERE `id_tax` = ' . $tax),
        $rows('SELECT `category_id` FROM `#__alfa_tax_categories` WHERE `tax_id` = ' . $tax),
        $rows('SELECT `manufacturer_id` FROM `#__alfa_tax_manufacturers` WHERE `tax_id` = ' . $tax),
        $rows('SELECT `user_id` FROM `#__alfa_tax_users` WHERE `tax_id` = ' . $tax),
    ];
}), [[], 2, [['13.000', 1, 1]], [['Own rows 13']], [[5]], [[0]], [[0]]]);

// ── OR9 ─────────────────────────────────────────────────────────────────────
echo "OR9 one rule\n";
/** A file's code, its comments left out. */
$codeOf = static function (string $file): string {
    $kept = '';

    foreach (token_get_all((string) file_get_contents($file)) as $token) {
        $kept .= \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token;
    }

    return $kept;
};
/** A harness file's code, its comments left out. */
$code = static fn (string $kit): string => $codeOf(\dirname(__DIR__) . '/harness/' . $kit . '.php');
$kits = ['OwnShop', 'OwnStatuses', 'OwnMethods', 'OwnCatalogue', 'OwnCurrencies', 'OwnTaxes', 'HeldRules', 'HeldPlaces', 'InventoryFixtures', 'OwnProduct'];
$writers = [];

foreach ($kits as $kit) {
    if (preg_match_all('/ProcessSeam::(engage|insert|link|update|delete|group)\(/', $code($kit), $found) > 0) {
        $writers[$kit] = $found[1];
    }
}

$ownShop = $code('OwnShop');
$check('[OR9] ★ one rule: no kit calls the seam\'s writers itself, and OwnShop asks OwnRows whether it is on a run, with no run test of its own', [
    $writers, str_contains($ownShop, 'function onRun('), str_contains($ownShop, 'if (OwnRows::onRun()) {'),
], [[], false, true]);
// Every suite under tests/ that starts a run, and engages or writes through the seam itself.
$tests = \dirname(__DIR__);
$onRunSeam = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tests, FilesystemIterator::SKIP_DOTS)) as $file) {
    $relative = substr((string) $file, \strlen($tests) + 1);

    if (!str_ends_with($relative, '.php') || str_starts_with($relative, 'harness/')) {
        continue;
    }

    $suite = $codeOf((string) $file);

    if (str_contains($suite, 'IsolatedRun::start(') && preg_match('/ProcessSeam::(engage|insert)\(/', $suite) === 1) {
        $onRunSeam[] = $relative;
    }
}

sort($onRunSeam);
// Allowed, by name: the seam's and the run's own suites, which test the seam itself (row-sums' RW3 measures the seam
// and ShopChanges on 100,000 rows), and own-shop-rows, whose seam case runs off a run in its parent process.
$check('[OR9] ★ no suite that starts a run engages or writes through the seam itself, but the seam\'s and the run\'s own suites (row-sums among them) and own-shop-rows (its seam case off a run)', $onRunSeam, [
    'setup/default-seal-suite.php', 'setup/isolated-run-suite.php', 'setup/own-shop-rows-suite.php', 'setup/process-seam-suite.php', 'setup/row-sums-suite.php',
]);

// ── OR10 ────────────────────────────────────────────────────────────────────
echo "OR10 a removal on a run\n";
$check('[OR10] ★ delete() on a run removes the rows named in the run\'s table, a list matching any of its values; a removal naming no row refused', $attempt(static function () use ($db, $rows): array {
    $db->setQuery('INSERT INTO `#__alfa_payment_places` (`payment_id`, `place_id`) VALUES (91, 1), (91, 2), (91, 3), (92, 1)')->execute();
    $removed = OwnRows::delete($db, 'alfa_payment_places', ['payment_id' => 91, 'place_id' => [1, 3]]);

    try {
        OwnRows::delete($db, 'alfa_payment_places', []);
        $refused = 'removed';
    } catch (InvalidArgumentException $e) {
        $refused = $e->getMessage();
    }

    return [$removed, $rows('SELECT `payment_id`, `place_id` FROM `#__alfa_payment_places` WHERE `payment_id` IN (91, 92) ORDER BY `payment_id`, `place_id`'), $refused];
}), [2, [[91, 2], [92, 1]], 'a removal names the rows it removes']);

// ── OR3 ─────────────────────────────────────────────────────────────────────
echo "OR3 off a run\n";
$onRun(null);
$before = $rows('SELECT * FROM `#__alfa_payments` ORDER BY `id`');
$refused = static function (callable $write): string {
    try {
        $write();

        return 'written';
    } catch (LogicException $e) {
        return $e->getMessage();
    }
};
$refusal = 'OwnRows: alfa_payments is held in no copy of this process\'s and the process is on no run: hold() it first, the shop\'s own table is never written';
$check('[OR3] ★ off a run, a table the seam does not hold is never written: insert(), link(), update() and delete() refuse, the table as it was', [
    $refused(static fn (): int => OwnRows::insert($db, 'alfa_payments', ['type' => 'standard', 'state' => 1])),
    $refused(static function () use ($db): void {
        OwnRows::link($db, 'alfa_payments', ['type' => 'standard', 'state' => 1]);
    }),
    $refused(static fn (): int => OwnRows::update($db, 'alfa_payments', ['state' => 1], [])),
    $refused(static fn (): int => OwnRows::delete($db, 'alfa_payments', ['id' => 1])),
    $rows('SELECT * FROM `#__alfa_payments` ORDER BY `id`') === $before,
], [$refusal, $refusal, $refusal, $refusal, true]);

echo "\nown rows: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

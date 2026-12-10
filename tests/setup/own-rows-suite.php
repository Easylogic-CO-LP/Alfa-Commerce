<?php

/**
 * ON A RUN THE KITS OF THE RUN'S OWN WRITE THE RUN'S TABLES AND HOLD NO COPY; OFF A RUN THEY NEVER WRITE THE SHOP'S.
 *
 * tests/harness/OwnRows.php is the one rule of the kits that make rows of the run's own (OwnStatuses, OwnMethods): on
 * a run of its own tables (harness IsolatedRun) the run's tables are the process's own, so nothing is held in the
 * seam's copies there and the rows are written in the run's tables; off a run they are written in this process's
 * copies (harness ProcessSeam), and a table the seam does not hold is never written (build 88: the kits held copies on
 * the run's driver, temporary tables under the run's own names, which hid the run's rows from its workers and which
 * the run's drop took in place of its tables). This suite is on a run: its database is SQLite in memory, the run's
 * tables, and IsolatedRun says so (its run set as a site's run records itself).
 *
 *   [OR1] ★ OwnStatuses on a run: alone() unpublishes the statuses the run laid and takes their singleton roles away,
 *         make() writes a quiet status of the run's own in the run's status table with its name in every language
 *         table, no table is held in a copy, and ours() knows the run's status and not one the run laid
 *   [OR2] ★ OwnMethods on a run: engage() unpublishes the methods the run laid and writes one payment and one shipping
 *         method of the run's own in the run's tables, each with its name and the 0 row of every scope, the shipping
 *         method's tax Fixed; shipment() adds one more; no table is held in a copy
 *   [OR3] ★ off a run, a table the seam does not hold is never written: insert(), link() and update() refuse before
 *         any statement, the table as it was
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
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

// The component's classes, from the repository or from an installed component.
$component = \dirname(__DIR__, 2);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src');

use Joomla\Database\Sqlite\SqliteDriver;

/** SQLite answering the two listings the kits read as MySQL says them: a run's tables by a pattern, a table's columns. */
final class OwnRowsSqlite extends SqliteDriver
{
    public function replacePrefix($sql, $prefix = '#__')
    {
        $sql = trim((string) parent::replacePrefix($sql, $prefix));

        if (preg_match("/^SHOW TABLES LIKE ('(?:[^']|'')*')$/", $sql, $like) === 1) {
            return "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE " . $like[1] . " ESCAPE '\\'";
        }

        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $sql, $table) === 1) {
            return "SELECT name AS Field FROM pragma_table_info('" . $table[1] . "')";
        }

        return $sql;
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
$check('[OR3] ★ off a run, a table the seam does not hold is never written: insert(), link() and update() refuse, the table as it was', [
    $refused(static fn (): int => OwnRows::insert($db, 'alfa_payments', ['type' => 'standard', 'state' => 1])),
    $refused(static function () use ($db): void {
        OwnRows::link($db, 'alfa_payments', ['type' => 'standard', 'state' => 1]);
    }),
    $refused(static fn (): int => OwnRows::update($db, 'alfa_payments', ['state' => 1], [])),
    $rows('SELECT * FROM `#__alfa_payments` ORDER BY `id`') === $before,
], [$refusal, $refusal, $refusal, true]);

echo "\nown rows: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

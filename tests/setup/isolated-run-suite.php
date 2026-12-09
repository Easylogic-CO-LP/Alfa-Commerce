<?php

/**
 * THE ISOLATED RUN'S TABLES STAND BESIDE THE SHOP'S OWN ON ITS DATABASE.
 *
 * On a site, tests/harness/IsolatedRun.php makes the component's tables from its install SQL under a prefix of the
 * run's own. InnoDB keeps a constraint's name once per database, so a copy of a table keeping the name of the shop's
 * own foreign key was refused (build 72: errno 121 on the copy of the cart's coupons, fk_cart_coupons_cart), and the two
 * suites that make every table stopped before their first arm. The run names each constraint with its prefix.
 *
 *   [IR1] ★ every CREATE TABLE of the install SQL, as the run sends it to MySQL: each named constraint carries the
 *         run's prefix, no name is one of the shop's, each is one of its own, within MySQL's 64 characters under the
 *         longest prefix a run makes; every foreign key is kept, referencing the run's own tables
 *   [IR2] nothing else of a statement changes: without the prefix it is the install SQL's own
 *
 * Reads the package's install SQL; no database is reached.
 *
 *   php tests/setup/isolated-run-suite.php joomla=<docroot>     (from the repository)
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
$installSql = is_file($repository . '/administrator/sql/install.mysql.utf8.sql')
    ? $repository . '/administrator/sql/install.mysql.utf8.sql'
    : $repository . '/sql/install.mysql.utf8.sql';

if (!is_file($docroot . '/administrator/includes/defines.php') || !is_file($installSql)) {
    fwrite(STDERR, "Run with joomla=<docroot>: Joomla's database classes and the component's install SQL are read.\n");
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Joomla\Database\DatabaseDriver;
use Joomla\Database\Mysqli\MysqliDriver;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The isolated run's tables beside the shop's own\n" . str_repeat('=', 70) . "\n";

// The longest prefix a run makes: z and ten letters, six hex digits, _.
$prefix = 'zabcdefghij' . 'a1b2c3' . '_';
// Joomla's MySQL driver, never connected: it replaces #__ as it does on the site.
$mysql = new MysqliDriver(['prefix' => $prefix]);
$shop = new MysqliDriver(['prefix' => 'jos_']);
$creates = array_values(array_filter(DatabaseDriver::splitSql((string) file_get_contents($installSql)), static fn (string $statement): bool => str_starts_with(trim($statement), 'CREATE TABLE IF NOT EXISTS `#__')));
$names = static function (string $sql): array {
    preg_match_all('/\bCONSTRAINT\s+`(\w+)`/i', $sql, $found);

    return $found[1];
};
$references = static function (string $sql): array {
    preg_match_all('/\bREFERENCES\s+`(\w+)`/i', $sql, $found);

    return $found[1];
};
$run = [];
$shops = [];
$kept = [];
$restored = [];

foreach ($creates as $statement) {
    $statement = rtrim(trim($statement), ';');
    $sent = $mysql->replacePrefix(IsolatedRun::ownConstraints(statement: $statement, prefix: $prefix));
    $run = [...$run, ...$names($sent)];
    $shops = [...$shops, ...$names($shop->replacePrefix($statement))];
    $kept = [...$kept, ...$references($sent)];
    $restored[] = str_replace(['CONSTRAINT `' . $prefix, $prefix], ['CONSTRAINT `', '#__'], $sent) === $statement;
}

// ── IR1 ─────────────────────────────────────────────────────────────────────
echo "IR1 the constraints of " . \count($creates) . " tables\n";
$check('[IR1] ★ each named constraint carries the run\'s prefix, none is one of the shop\'s, each is one of its own, within 64 characters',
    [
        \count($run) > 0 && \count($run) === \count($shops),
        array_values(array_filter($run, static fn (string $name): bool => !str_starts_with($name, $prefix))),
        array_values(array_intersect($run, $shops)),
        \count($run) === \count(array_unique($run)),
        array_values(array_filter($run, static fn (string $name): bool => \strlen($name) > 64)),
    ],
    [true, [], [], true, []]);
$check('[IR1] every foreign key is kept, referencing the run\'s own tables', [\count($kept) >= \count($run), array_values(array_filter($kept, static fn (string $table): bool => !str_starts_with($table, $prefix)))], [true, []]);
$check('[IR1] the install SQL\'s named constraints are those the run names: the cart\'s coupons, the price index\'s three, the provenance\'s and the rule shares\'',
    array_map(static fn (string $name): string => substr($name, \strlen($prefix)), $run),
    ['fk_cart_coupons_cart', 'fk_price_index_item', 'fk_price_index_context', 'fk_price_index_discounts_row', 'fk_provenance_order_item', 'fk_rule_share_order_item']);

// ── IR2 ─────────────────────────────────────────────────────────────────────
echo "IR2 nothing else changes\n";
$check('[IR2] without the run\'s prefix, each statement is the install SQL\'s own', array_unique($restored), [true]);

echo "\nisolated run: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

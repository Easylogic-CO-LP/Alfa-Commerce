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
 * The server refuses to drop a table another references (build 73: field-values-subform and field-values-save-reach
 * ended on errno 1451 when the run dropped its tables, the cart before its coupons), and a request of Joomla's own reads
 * tables the run did not make (build 73: field-new-value, #__template_styles under the run's prefix).
 *
 *   [IR3] ★ the drop order: every table of the install SQL before each table it references, a made chain child first,
 *         a table that references itself no reason to wait, a ring last
 *   [IR4] ★ on a site's MySQL (the installed copy): a run of the cart and its coupons, a row in each, ended and one
 *         stopped by an error, leaves no table of its own; the run holds Joomla's tables, empty, and none of the
 *         component's it did not make
 *
 * IR1 to IR3 read the package's install SQL, no database is reached; IR4 runs only on a site (SKIP elsewhere).
 *
 *   php tests/setup/isolated-run-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/isolated-run-suite.php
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
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($repository . '/administrator/src') ? $repository . '/administrator/src' : $repository . '/src');
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Joomla\Database\DatabaseDriver;
use Joomla\Database\Mysqli\MysqliDriver;

$installed = !is_dir($repository . '/administrator/src');

// [IR4]'s run, in a process of its own: the cart and its coupons, a row in each, every other table of Joomla's, then
// its end, as asked. What it holds is printed for the suite, which judges it.
if (isset($options['child'])) {
    $child = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zir' . $options['child'], settings: []);
    $child->componentTables(installSql: $installSql, tables: ['alfa_cart', 'alfa_cart_coupons']);
    $child->siteTables();
    $cdb = $child->db;
    $cdb->setQuery("INSERT INTO `#__alfa_cart` (`id`, `id_user_info_delivery`, `id_user_info_invoice`, `id_currency`, `id_customer`, `added`, `updated`, `recognize_key`) VALUES (1, 0, 0, 0, 0, '2026-01-01 00:00:00', '2026-01-01 00:00:00', '" . str_repeat('a', 64) . "')")->execute();
    $cdb->setQuery("INSERT INTO `#__alfa_cart_coupons` (`id_cart`, `code`) VALUES (1, 'RUN')")->execute();
    $prefix = $cdb->getPrefix();
    $tables = $cdb->getTableList();
    echo json_encode([
        'prefix' => $prefix,
        'extensions' => \in_array($prefix . 'extensions', $tables, true) ? (int) $cdb->setQuery('SELECT COUNT(*) FROM `#__extensions`')->loadResult() : null,
        'items' => \in_array($prefix . 'alfa_items', $tables, true),
        'coupons' => (int) $cdb->setQuery('SELECT COUNT(*) FROM `#__alfa_cart_coupons`')->loadResult(),
    ]) . "\n";

    if ($options['child'] === 'dies') {
        throw new RuntimeException('the run stops here, as [IR4] asks');
    }

    exit(0);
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

// ── IR3 ─────────────────────────────────────────────────────────────────────
echo "IR3 the drop order\n";
$graph = [];

foreach ($creates as $statement) {
    preg_match('/^CREATE TABLE IF NOT EXISTS `#__(\w+)`/', trim($statement), $made);

    preg_match_all('/\bREFERENCES\s+`#__(\w+)`/i', $statement, $parents);

    foreach ($parents[1] as $parent) {
        $graph[] = [$made[1], $parent];
    }
}

$tables = array_map(static fn (string $statement): string => preg_match('/`#__(\w+)`/', $statement, $made) === 1 ? $made[1] : '', $creates);
// The tables as a listing could give them: each parent first.
$listed = [...array_column($graph, 1), ...$tables];
$order = IsolatedRun::dropOrder(tables: $listed, references: $graph);
$position = array_flip($order);
$check('[IR3] ★ every table of the install SQL once, each before every table it references, whatever the listing\'s order', [
    \count($graph) > 0, \count($order) === \count(array_unique($listed)),
    array_values(array_filter($graph, static fn (array $edge): bool => $edge[0] !== $edge[1] && $position[$edge[0]] > $position[$edge[1]])),
], [true, true, []]);
$check('[IR3] a chain child first, a table referencing itself and one referencing nothing at once, a ring last', [
    IsolatedRun::dropOrder(tables: ['parent', 'child', 'grandchild', 'itself', 'alone'], references: [['child', 'parent'], ['grandchild', 'child'], ['itself', 'itself']]),
    IsolatedRun::dropOrder(tables: ['a', 'b', 'alone'], references: [['a', 'b'], ['b', 'a']]),
], [['grandchild', 'itself', 'alone', 'child', 'parent'], ['alone', 'a', 'b']]);

// ── IR4 ─────────────────────────────────────────────────────────────────────
echo "IR4 a run on a site's MySQL ends with nothing of its own left\n";
$site = $installed ? IsolatedRun::start(docroot: $docroot, installed: true, word: 'zirsuite', settings: []) : null;

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR4] the run's end on MySQL needs a site: run the installed copy\n";
} else {
    $ends = [];

    foreach (['ends', 'dies'] as $how) {
        $process = proc_open([PHP_BINARY, __FILE__, 'child=' . $how], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $held = json_decode(trim(strtok($said, "\n") ?: ''), true) ?: [];
        $left = array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => ($held['prefix'] ?? '') !== '' && str_starts_with($table, $held['prefix'])));
        $ends[$how] = [$code === 0, $held['coupons'] ?? null, $held['extensions'] ?? 'absent', $held['items'] ?? null, $left];

        if (($held['prefix'] ?? '') === '') {
            echo '    the run of ' . $how . ' said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
        }
    }

    $check('[IR4] ★ ended, and stopped by an error: the coupon held in the run, Joomla\'s extensions there empty, no product table of the component it did not make, no table of the run left', $ends, [
        'ends' => [true, 1, 0, false, []],
        'dies' => [false, 1, 0, false, []],
    ]);
}

echo "\nisolated run: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

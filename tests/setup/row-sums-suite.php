<?php

/**
 * A TABLE'S ROWS ARE KEPT AND COMPARED IN THE DATABASE: A RUN'S MEMORY DOES NOT GROW WITH THE SHOP'S ROWS.
 *
 * Build 85: on the demo, whose tables hold far more rows than a clean site's, 32 suites stopped at PHP's memory limit
 * (1.5 GB) while ProcessSeam and ShopChanges read every row of the tables they watch into PHP, before the run and after
 * it. tests/harness/RowSums.php keeps each row's key and a checksum of each column in a table of its own, and compares
 * in SQL; ProcessSeam::untouched() and ShopChanges judge with it.
 *
 *   [RW1] ★ what a comparison finds, on a table of the suite's own: the row gone, each row changed with the column
 *         that changed, the row added when asked, and nothing of the rows that did not change; a comparison of which
 *         rows are there finds no change of content
 *   [RW2] ★ the memory a comparison takes is the same for 1,000 rows and for 100,000, while reading the rows into PHP,
 *         as the seam and ShopChanges did, grows with them
 *   [RW3] ★ the seam (engage(), then untouched()) and ShopChanges (start(), then failures()) on 100,000 rows: a row
 *         another connection changes is named, and the memory each takes is what it takes for 1,000 rows
 *   [RW4] ★ a process that kept rows leaves none of its tables once it has ended
 *
 * The tables are the suite's own, made on a run of its own tables (harness IsolatedRun) under the run's prefix, never
 * among the shop's (build 90: made under the site's prefix, the default seal refused them), and the run's drop takes
 * them; no row of the shop's is read or written. Every arm needs the site's MySQL: run the installed copy.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/row-sums-suite.php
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

if (is_dir(\dirname(__DIR__, 2) . '/administrator/src')) {
    echo "skipped: environment, every arm needs the site's MySQL (run the installed copy): not measured [RW1], [RW2], [RW3], [RW4]\n";
    exit(2);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', getcwd());
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';
require_once \dirname(__DIR__) . '/harness/RowSums.php';
require_once \dirname(__DIR__) . '/harness/ShopChanges.php';

use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The suite's run, before anything reads the database; a process it starts (RW4) reads the run's table by its name.
if (!isset($options['child'])) {
    // The component's tables and Joomla's configuration with the shop's rows first, the runner's tables the seam holds
    // among them (build 92, RW3: siteTables() alone laid no table of the component), then Joomla's other tables.
    $isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zsumsrun', settings: []);
    $isolated->heldOrders();
    $isolated->siteTables();
}

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
$db = $container->get('DatabaseDriver');

// [RW4]'s process: it keeps the rows of the table it is given and answers the name of the table it kept them in, and
// whether that table stands, then ends.
// It keeps them on a connection of its own, as every take of the harness does (RowSums reads the tables it keeps outside
// the process's work; build 88: taken on the process's own driver, the default seal's record read it as the process's).
if (isset($options['child'])) {
    $own = BackgroundTables::second();
    $sums = RowSums::take(db: $own, from: (string) $options['child'], keys: ['id'], columns: ['qty']);
    echo json_encode(['kept' => $sums->name, 'stands' => $own->setQuery('SHOW TABLES LIKE ' . $own->quote($sums->name))->loadResult() !== null]), "\n";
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

echo "A table's rows kept and compared in the database\n" . str_repeat('=', 70) . "\n";

$census = BackgroundTables::second();
$run = bin2hex(random_bytes(3));
$small = '#__alfa_rowsums_probe_' . $run . '_s';
$large = '#__alfa_rowsums_probe_' . $run . '_l';
$columns = ['part', 'qty', 'note'];

/** Make a table of the suite's own with as many rows as asked, written by the server from a row of digits. */
$make = static function (string $table, int $rows) use ($census): void {
    $census->setQuery('CREATE TABLE ' . $census->quoteName($table) . ' (`id` INT UNSIGNED NOT NULL PRIMARY KEY, `part` INT NOT NULL, `qty` DECIMAL(12,4) NOT NULL, `note` VARCHAR(64) NULL) ENGINE=InnoDB')->execute();
    $digits = '(SELECT 0 AS d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
    $census->setQuery(
        'INSERT INTO ' . $census->quoteName($table) . ' (`id`, `part`, `qty`, `note`) SELECT n, n % 7, n, CONCAT(\'row \', n) FROM (SELECT a.d + b.d * 10 + c.d * 100 + e.d * 1000 + f.d * 10000 + 1 AS n FROM '
        . $digits . ' AS a, ' . $digits . ' AS b, ' . $digits . ' AS c, ' . $digits . ' AS e, ' . $digits . ' AS f) AS numbers WHERE n <= ' . $rows,
    )->execute();
};

/** The memory a piece of work took above what the process held before it, at its peak. */
$growth = static function (callable $work): int {
    gc_collect_cycles();
    $before = memory_get_usage();
    memory_reset_peak_usage();
    $work();

    return memory_get_peak_usage() - $before;
};
$mb = static fn (int $bytes): string => number_format($bytes / 1048576, 2) . ' MB';

try {
    $make($small, 1000);
    $make($large, 100000);

    // ── RW1 ─────────────────────────────────────────────────────────────────
    echo "RW1 what a comparison finds\n";
    $sums = RowSums::take(db: $census, from: $small, keys: ['id'], columns: $columns);
    $presence = RowSums::take(db: $census, from: $small, keys: ['id'], columns: []);
    $census->setQuery('UPDATE ' . $census->quoteName($small) . ' SET `qty` = `qty` + 1 WHERE `id` = 10')->execute();
    $census->setQuery('UPDATE ' . $census->quoteName($small) . " SET `note` = NULL WHERE `id` = 11")->execute();
    $census->setQuery('DELETE FROM ' . $census->quoteName($small) . ' WHERE `id` = 20')->execute();
    $census->setQuery('INSERT INTO ' . $census->quoteName($small) . " (`id`, `part`, `qty`, `note`) VALUES (5000, 1, 1, 'added')")->execute();
    $found = static fn (array $differences): array => array_map(static fn (array $d): array => [$d['kind'], $d['key'], $d['columns'], $d['row']['qty'] ?? null], $differences);
    $check('[RW1] ★ the row gone, each row changed with the column that changed, and the row added when asked; nothing of the rows that did not change', [
        $found($sums->differences(db: $census, table: $small, added: true)), $found($sums->differences(db: $census, table: $small)),
    ], [
        [['gone', '20', [], null], ['changed', '10', ['qty'], '11.0000'], ['changed', '11', ['note'], '11.0000'], ['added', '5000', [], '1.0000']],
        [['gone', '20', [], null], ['changed', '10', ['qty'], '11.0000'], ['changed', '11', ['note'], '11.0000']],
    ]);
    $check('[RW1] a comparison of which rows are there finds the row gone and the row added, no change of content', $found($presence->differences(db: $census, table: $small, added: true)), [
        ['gone', '20', [], null], ['added', '5000', [], '1.0000'],
    ]);

    // ── RW2 ─────────────────────────────────────────────────────────────────
    echo "RW2 the memory a comparison takes\n";
    $compare = static function (string $table) use ($census, $columns): void {
        $kept = RowSums::take(db: $census, from: $table, keys: ['id'], columns: $columns);
        $census->setQuery('UPDATE ' . $census->quoteName($table) . ' SET `qty` = `qty` + 1 WHERE `id` = 3')->execute();
        $kept->differences(db: $census, table: $table, added: true);
        $census->setQuery('UPDATE ' . $census->quoteName($table) . ' SET `qty` = `qty` - 1 WHERE `id` = 3')->execute();
    };
    $kept = [$growth(static fn () => $compare($small)), $growth(static fn () => $compare($large))];
    $read = [
        $growth(static fn () => $census->setQuery('SELECT * FROM ' . $census->quoteName($small))->loadAssocList()),
        $growth(static fn () => $census->setQuery('SELECT * FROM ' . $census->quoteName($large))->loadAssocList()),
    ];
    echo '  note [RW2] kept and compared: ' . $mb($kept[0]) . ' for 1,000 rows, ' . $mb($kept[1]) . ' for 100,000; read into PHP: ' . $mb($read[0]) . ', ' . $mb($read[1]) . "\n";
    $check('[RW2] ★ kept and compared, 100,000 rows take no more than 1,000 do (within 256 KB); read into PHP, they take 20 MB more at least', [
        $kept[1] - $kept[0] <= 262144, $read[1] - $read[0] >= 20 * 1048576,
    ], [true, true]);

    // ── RW3 ─────────────────────────────────────────────────────────────────
    echo "RW3 the seam and ShopChanges on 100,000 rows\n";
    ProcessSeam::engage($db);
    $bare = static fn (string $table): string => substr($table, 3);
    $seamLines = [];
    $seam = static function (string $table, int $row) use ($db, $census, $bare, &$seamLines): void {
        ProcessSeam::engage($db, $bare($table));
        $census->setQuery('UPDATE ' . $census->quoteName($table) . " SET `note` = 'changed by another' WHERE `id` = {$row}")->execute();
        ob_start();

        try {
            $seamLines[$table] = [ProcessSeam::untouched(), (string) ob_get_contents()];
        } finally {
            ob_end_clean();
        }
    };
    $shopLines = [];
    $shop = static function (string $table, int $row) use ($census, $bare, &$shopLines): void {
        $changes = ShopChanges::start([$bare($table)]);
        $census->setQuery('UPDATE ' . $census->quoteName($table) . " SET `qty` = `qty` + 5 WHERE `id` = {$row}")->execute();
        ob_start();

        try {
            $shopLines[$table] = [$changes->failures(), $changes->environment()];
        } finally {
            ob_end_clean();
        }
    };
    $seamGrowth = [$growth(static fn () => $seam($small, 30)), $growth(static fn () => $seam($large, 30))];
    $shopGrowth = [$growth(static fn () => $shop($small, 40)), $growth(static fn () => $shop($large, 40))];
    echo '  note [RW3] the seam: ' . $mb($seamGrowth[0]) . ' for 1,000 rows, ' . $mb($seamGrowth[1]) . ' for 100,000; ShopChanges: ' . $mb($shopGrowth[0]) . ', ' . $mb($shopGrowth[1]) . "\n";
    $named = static fn (string $text, string $table, int $row, string $column): bool => str_contains($text, $bare($table) . ' ' . $row . ': ' . $column . ' changed in the shop');
    $check('[RW3] ★ the seam names the row another connection changed, as another writer\'s, and counts nothing; ShopChanges names it too', [
        $seamLines[$large][0], $named($seamLines[$large][1], $large, 30, 'note'),
        $shopLines[$large][0], \count(array_filter($shopLines[$large][1], static fn (string $line): bool => str_contains($line, $bare($large) . ' 40 changed'))),
    ], [[], true, [], 1]);
    $check('[RW3] ★ the memory each takes for 100,000 rows is what it takes for 1,000 (within 512 KB)', [
        $seamGrowth[1] - $seamGrowth[0] <= 524288, $shopGrowth[1] - $shopGrowth[0] <= 524288,
    ], [true, true]);

    // ── RW4 ─────────────────────────────────────────────────────────────────
    echo "RW4 a process's kept rows end with it\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=' . $census->replacePrefix($small)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $answer = json_decode(trim((string) strtok($said, "\n")), true) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    $check('[RW4] ★ the process kept the rows in a table of its own, which stood while it ran and is gone once it ended', [
        $code, str_starts_with((string) ($answer['kept'] ?? ''), RowSums::PREFIX), $answer['stands'] ?? $answer,
        $census->setQuery('SHOW TABLES LIKE ' . $census->quote((string) ($answer['kept'] ?? '')))->loadResult(),
    ], [0, true, true, null]);
} catch (\Throwable $e) {
    $check('[RW0] the arms reached their end', $e::class . ': ' . $e->getMessage(), 'no Throwable');
}

echo "\nrow sums: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

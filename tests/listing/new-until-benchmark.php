<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The cost of what makes a product new on a storefront list page: the catalogue list model (the page a category menu
 * item draws, 24 products, its count for the pagination) read over a disposable catalogue of 2,000 products, with and
 * without the New arrivals filter, timed and its statements counted. Run it on the code before a change and on the code
 * after it, over the same database: the fixture is the same each time, so the two runs compare.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/new-until-benchmark.php [label] [products] [runs]
 *
 * The fixture, in this process's copies of the catalogue (harness HeldCatalogue), the work sealed (ProcessSeam::seal():
 * a write of any other table is refused), so nothing of it reaches the shop's tables and the copies go with the
 * connection: four categories of the run's own (120 days, 14 days, as the
 * shop, 0 days, where the database has the categories' days column), 2,000 published products spread over them and
 * over the last 400 days, one in ten with a date of its own where the database has that column, one in fifty always
 * new and one in fifty never new, each with a price row, its names in every language table and its rows in the price
 * index (written by the price index writer, a budget no run reaches). The days the categories give each product are
 * written onto it as the shop keeps them, where the database has that column. The shop counts 30 days from the day a
 * product was made, set in this process.
 *
 * What it reports for each read: the statements it ran, the median, the fastest and the 90th percentile of its time
 * in milliseconds over the runs (after three runs to warm the caches), the products on the page and in the count. It
 * prints one JSON line at the end, beginning with BENCH, for the two runs to be compared.
 *
 *   [B1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile and those another writer added (harness BackgroundTables), and no table of the
 *         run is left; no row of the shop's changed and nothing was written outside this process's copies
 *         (ProcessSeam::untouched()).
 */

PHP_SAPI === 'cli' or exit;
define('_JEXEC', 1);
// The docroot from this file's place: administrator/components/com_alfa/tests/listing, five levels down.
define('JPATH_BASE', \dirname(__DIR__, 5));
\defined('JDEBUG') or \define('JDEBUG', false);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexWorkPolicy;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

$label = preg_replace('/[^a-z0-9_-]/i', '', (string) ($argv[1] ?? 'run')) ?: 'run';
$count = max(1, (int) ($argv[2] ?? 2000));
$runs = max(3, (int) ($argv[3] ?? 15));

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
};

echo "What makes a product new, on a list page of {$count} products ({$label})\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (harness BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

/** Whether the database has a column. */
$hasColumn = static fn (string $table, string $column): bool => (int) $db->setQuery(
    'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($p . $table) . ' AND COLUMN_NAME = ' . $db->quote($column),
)->loadResult() === 1;
$columns = [
    'category days' => $hasColumn('alfa_categories', 'new_days'),
    'own date' => $hasColumn('alfa_items', 'new_until'),
    'product category days' => $hasColumn('alfa_items', 'category_new_days'),
];
printf("the database: categories' days %s, a product's own date %s, a product's categories' days %s\n", ...array_values(array_map(static fn (bool $has): string => $has ? 'yes' : 'no', $columns)));

$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$now = ActiveDateCondition::now();
$at = static fn (float $days): string => gmdate('Y-m-d H:i:s', (int) (strtotime($now . ' UTC') + $days * 86400));
$itemTables = array_values(array_filter(
    $db->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "alfa\\_items\\_%'")->loadColumn() ?: [],
    static fn (string $table): bool => preg_match('/^' . preg_quote($p, '/') . 'alfa_items_[a-z]{2,3}_[a-z]{2,3}$/', $table) === 1,
));
$categoryTables = array_values(array_filter(
    $db->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "alfa\\_categories\\_%'")->loadColumn() ?: [],
    static fn (string $table): bool => preg_match('/^' . preg_quote($p, '/') . 'alfa_categories_[a-z]{2,3}_[a-z]{2,3}$/', $table) === 1,
));

$result = ['error' => 'not run'];
// The catalogue, this process's copies from here, the work sealed.
HeldCatalogue::engage($db);
ProcessSeam::seal();

// The New label's Options, set once the copies are made: making them has Joomla read the components again (harness
// ProcessSeam, Components::set()), so a record taken before is not the one the product reads (build 88: five suites
// so, 798b65712).
$params = ComponentHelper::getParams('com_alfa');
$kept = ['days' => $params->get('new_product_days'), 'from' => $params->get('new_product_from')];
$params->set('new_product_days', 30);
$params->set('new_product_from', 'created');

try {
    // The four categories: 120 days, 14 days, as the shop, 0 days.
    $categories = [];

    foreach (['phones' => 120, 'clothes' => 14, 'plain' => null, 'parts' => 0] as $name => $days) {
        $row = (object) ['parent_id' => 0, 'state' => 1, 'modified' => $now, 'meta_data' => '{}', 'layouts' => '{}', 'list_options' => '{}'];

        if ($columns['category days'] && $days !== null) {
            $row->new_days = $days;
        }

        $db->insertObject('#__alfa_categories', $row, 'id');

        foreach ($categoryTables as $table) {
            $langRow = (object) ['id_category' => (int) $row->id, 'name' => 'NB ' . $name . ' ' . $run, 'alias' => 'nb-' . $name . '-' . $run];
            $db->insertObject($table, $langRow);
        }

        $categories[$name] = ['id' => (int) $row->id, 'days' => $days];
    }

    $kinds = array_values($categories);

    // The products, five hundred rows a statement.
    $started = hrtime(true);

    foreach (array_chunk(range(0, $count - 1), 500) as $chunk) {
        $tuples = [];

        foreach ($chunk as $i) {
            $kind = $kinds[$i % 4];
            $created = $at(-($i * 400 / max(1, $count)));
            $own = $columns['own date'] && $i % 10 === 3 ? $db->quote($at(($i % 60) - 30)) : 'NULL';
            $choice = $i % 50 === 7 ? '1' : ($i % 50 === 11 ? '0' : 'NULL');
            $tuple = $kind['id'] . ', ' . $db->quote('NB-' . strtoupper($run) . '-' . $i) . ', 1, 0, ' . $db->quote($created) . ', ' . $db->quote($now) . ', ' . $choice;

            if ($columns['own date']) {
                $tuple .= ', ' . $own;
            }

            if ($columns['product category days']) {
                $tuple .= ', ' . ($kind['days'] === null ? 'NULL' : (int) $kind['days']);
            }

            $tuples[] = $tuple;
        }

        $db->setQuery(
            "INSERT INTO `{$p}alfa_items` (id_category_default, sku, state, manage_stock, created, modified, new_label"
            . ($columns['own date'] ? ', new_until' : '') . ($columns['product category days'] ? ', category_new_days' : '') . ') VALUES (' . implode('), (', $tuples) . ')',
        )->execute();
    }

    // Each product with the category it was made in, the one its row names.
    $homes = array_map('intval', $db->setQuery(
        "SELECT id, id_category_default FROM `{$p}alfa_items` WHERE sku LIKE " . $db->quote('NB-' . strtoupper($run) . '-%') . ' ORDER BY id',
    )->loadAssocList('id', 'id_category_default') ?: []);
    $ids = array_map('intval', array_keys($homes));

    if (\count($ids) !== $count) {
        throw new \RuntimeException('the fixture holds ' . \count($ids) . ' products, not ' . $count);
    }

    foreach (array_chunk($ids, 500) as $chunk) {
        $pivot = [];
        $prices = [];
        $names = [];

        foreach ($chunk as $id) {
            $pivot[] = $id . ', ' . $homes[$id];
            $prices[] = $id . ", 'price', " . $db->quote((string) (10 + ($id % 90))) . ", 'start', 0, 0, 0, 0, 1";
            $names[] = $id . ', ' . $db->quote('NB product ' . $id . ' ' . $run) . ', ' . $db->quote('nb-product-' . $id . '-' . $run);
        }

        $db->setQuery("INSERT INTO `{$p}alfa_items_categories` (item_id, category_id) VALUES (" . implode('), (', $pivot) . ')')->execute();
        $db->setQuery(
            "INSERT INTO `{$p}alfa_items_prices` (item_id, mode, value, override_type, currency_id, country_id, usergroup_id, user_id, state) VALUES ("
            . implode('), (', $prices) . ')',
        )->execute();

        foreach ($itemTables as $table) {
            $db->setQuery("INSERT INTO `{$table}` (id_item, name, alias) VALUES (" . implode('), (', $names) . ')')->execute();
        }
    }

    // Their rows in the price index, as the writer writes them.
    PriceDataLoader::forgetLoaded();
    $written = (new PriceIndexSyncService(policy: new PriceIndexWorkPolicy(rows: 1_000_000_000, seconds: 3600.0)))->syncItems($ids);
    printf("the fixture: %d products in 4 categories, %d price index rows, made in %.1f s\n\n", \count($ids), $written, (hrtime(true) - $started) / 1e9);

    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $categoryIds = array_column($kinds, 'id');

    /** One list page: the catalogue model's page of 24 and its count, as a category page reads them. */
    $page = static function (bool $new) use ($factory, $categoryIds): array {
        $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
        $model->setState('filter.category', $categoryIds);
        $model->setState('plugin.layouts', false);
        $model->setState('list.media', false);
        $model->setState('list.limit', 24);
        $model->setState('list.start', 0);

        if ($new) {
            $model->setState('filter.new', 1);
        }

        $items = $model->getItems() ?: [];

        return [\count($items), (int) $model->getTotal()];
    };

    $measured = [];

    foreach (['list' => false, 'new arrivals' => true] as $name => $new) {
        for ($i = 0; $i < 3; $i++) {
            $page($new);
        }

        $times = [];
        $statements = null;
        $shown = null;

        for ($i = 0; $i < $runs; $i++) {
            $monitor = new DebugMonitor();
            $started = hrtime(true);

            try {
                $shown = ProcessSeam::monitored($db, $monitor, static fn (): mixed => $page($new));
            } finally {
                $times[] = (hrtime(true) - $started) / 1e6;
            }

            $statements = \count($monitor->getLogs());
        }

        sort($times);
        $measured[$name] = [
            'statements' => $statements,
            'median_ms' => round($times[intdiv(\count($times), 2)], 2),
            'min_ms' => round($times[0], 2),
            'p90_ms' => round($times[(int) floor(0.9 * (\count($times) - 1))], 2),
            'page' => $shown[0],
            'total' => $shown[1],
        ];
        printf("  %-13s  %3d statements  median %8.2f ms  fastest %8.2f ms  p90 %8.2f ms  page %2d  count %4d\n",
            $name, $statements, $measured[$name]['median_ms'], $measured[$name]['min_ms'], $measured[$name]['p90_ms'], $shown[0], $shown[1]);
    }

    $result = ['measured' => $measured];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    $params->set('new_product_days', $kept['days']);
    $params->set('new_product_from', $kept['from']);
}

if (isset($result['error'])) {
    $check('the fixture and the measures', $result, 'measures');
} else {
    echo 'BENCH ' . json_encode(['label' => $label, 'products' => $count, 'runs' => $runs, 'columns' => $columns, 'measured' => $result['measured']], JSON_UNESCAPED_UNICODE) . "\n";
}

echo "\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'B1');
$check('[B1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'],
    [$counted['moved'], $counted['left']], [[], []]);
$check('[B1] no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nnew until benchmark: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

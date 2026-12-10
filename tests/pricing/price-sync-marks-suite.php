<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The price index writer leaves nothing behind when a request stops between its chunks: every product of a write is
 * marked owed a rebuild before the first chunk, and each chunk clears its marks once it committed, as the item save
 * does, so a request that dies between two chunks leaves the products of the chunks not written marked for the
 * catalogue rebuild job.
 *
 * Fixtures: one chunk of products and one more (the writer's chunk is 50 products), written through the item screen's
 * model in a published category of the run's own (harness OwnCatalogue), all in this process's copies of the catalogue
 * and of what the shop derives from its prices (harness HeldCatalogue), the work sealed (ProcessSeam::seal()): a
 * statement that would reach a table no copy holds is refused and named. Nothing is rolled back. A query monitor on the
 * connection watches the writer's asks of its products' locks (IndexRebuildLock, by their names): when it asks the lock
 * of the second chunk's product it reads the marks on the same connection and stops the writer with an exception, the
 * way a request dying between chunks stops it. Any other lock the shop's work asks meanwhile (a notice's, a task's) is
 * not a chunk's (build 85: on the demo the watch, then stopping the writer at the second lock asked of any kind,
 * stopped it before the first chunk was written).
 *
 *   [M1] ★ when the second chunk asks its locks, the first chunk's products are written and no longer marked, and
 *          the product of the second chunk is still marked: marked before the first chunk, cleared chunk by chunk.
 *          Every run says, on a note line, what the writer ran under (its chunk size and the work policy's budget, the
 *          contexts, the units and whether the run's products fit), what was read at the second chunk's lock, and the
 *          writer's lock asks before it (the chunks they named, and the first that named no product of the run).
 *   [M2] ★ after the interrupted write the product left is still owed: its mark stands.
 *   [M3]   a write that runs to its end clears every mark and reports nothing pending.
 *   [T1]   every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *          own meanwhile (harness BackgroundTables), and no table of the run is left; nothing of the run's products is
 *          in the shop's tables, in those tables either; no row of the shop's changed (ProcessSeam::untouched()).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/price-sync-marks-suite.php
 */

PHP_SAPI === 'cli' or exit;
define('_JEXEC', 1);
define('JPATH_BASE', getcwd());
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexWorkPolicy;
use Alfa\Component\Alfa\Administrator\Service\Projection\IndexRebuildLock;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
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
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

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

echo "The price index writer leaves the rest owed when it stops between chunks\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$like = str_replace('_', '\\_', $p);
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

// The category the products live in: the run's own, made in the copies once they are held (below).
$category = 0;

$tags = $db->setQuery("SELECT lang_code FROM `{$p}languages` WHERE published = 1")->loadColumn() ?: [MultilingualHelper::getDefaultLanguageTag()];
$named = static function (string $base, string $alias) use ($tags): array {
    $data = [];

    foreach ($tags as $tag) {
        $key = MultilingualHelper::normaliseTag(tag: (string) $tag);
        $data['name_' . $key] = $base;
        $data['alias_' . $key] = $alias . '-' . $key;
    }

    return $data;
};

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$itemModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
$itemController = $factory->createController('Item', 'Administrator', [], $app, $app->getInput());
$hook = new \ReflectionMethod($itemController, 'preSaveHook');
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));

/** The item screen's save: the posted data validated, passed through the controller's hook and saved. */
$saveItem = static function (array $data) use ($app, $itemModel, $itemController, $hook): int {
    $app->getInput()->post->set('jform', $data);
    $form = $itemModel->getForm($data, false);
    $valid = $form ? $itemModel->validate($form, $data) : false;

    if ($valid === false) {
        throw new \RuntimeException('item validate refused: ' . implode(' ', array_map('strval', $itemModel->getErrors())));
    }

    $valid = $hook->invoke($itemController, $itemModel, $valid);

    if (!$itemModel->save($valid)) {
        throw new \RuntimeException('item save refused: ' . $itemModel->getError());
    }

    return (int) $itemModel->getState('item.id');
};

/** A published product of this run with one price row. */
$product = static function (int $n) use ($saveItem, $named, $run, &$category): int {
    return $saveItem([
        'id' => 0, 'state' => 1, 'sku' => 'PM-' . strtoupper($run) . '-' . $n,
        'id_category_default' => $category, 'categories' => [$category], 'manufacturers' => [],
        'prices' => [[
            'id' => 0, 'value' => '10.00000000', 'override_value' => '', 'override_type' => 'start', 'price_status' => '1',
            'country_id' => 0, 'usergroup_id' => 0, 'user_id' => 0, 'currency_id' => 0, 'quantity_start' => '', 'quantity_end' => '',
            'publish_up' => '', 'publish_down' => '',
        ]],
    ] + $named('PM disposable ' . $n . ' ' . $run, 'pm-disposable-' . $n . '-' . $run));
};

/**
 * Watches the writer's asks of its products' locks on the connection, by their names (IndexRebuildLock::name()): when
 * it asks the lock of the second chunk's product it reads, on the same connection, its copies and the writer's own
 * transaction, which of the run's products are still marked and how many of the first chunk's have index rows, then
 * stops the writer with an exception. Every lock ask before it is counted by the chunks it names.
 */
final class LockWatch implements QueryMonitorInterface
{
    /** @var array<int, true> The chunks whose products' locks were asked, by the chunk's number (0 the first). */
    public array $chunks = [];

    /** @var array{marked: int[], written: int}|null What was read at the second chunk's lock ask. */
    public ?array $seen = null;

    /** How many lock asks the writer sent before the second chunk's, or in all when it sent none. */
    public int $asks = 0;

    /** @var list<string> The first lock asks that named no product of the run, each by its first 160 characters. */
    public array $unnamed = [];

    /**
     * @param array<string, int> $lockNames Each of the run's products' lock name => its chunk's number.
     * @param string $secondLock The lock name of the second chunk's product.
     */
    public function __construct(
        private readonly \mysqli $connection,
        private readonly string $prefix,
        private readonly array $itemIds,
        private readonly array $firstChunk,
        private readonly array $lockNames,
        private readonly string $secondLock,
    ) {
    }

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        if ($this->seen !== null || !str_contains($sql, 'GET_LOCK(')) {
            return;
        }

        $named = false;

        foreach ($this->lockNames as $name => $chunk) {
            if (str_contains($sql, "'" . $name . "'")) {
                $this->chunks[$chunk] = true;
                $named = true;
            }
        }

        if (!str_contains($sql, "'" . $this->secondLock . "'")) {
            $this->asks++;

            if (!$named && \count($this->unnamed) < 3) {
                $this->unnamed[] = substr($sql, 0, 160);
            }

            return;
        }

        // The driver's own statement is prepared and not run yet: the raw connection is asked, so its state is kept.
        $marked = [];
        $result = $this->connection->query("SELECT id FROM `{$this->prefix}alfa_items` WHERE projection_dirty_at IS NOT NULL AND id IN (" . implode(',', $this->itemIds) . ') ORDER BY id');

        foreach ($result->fetch_all() as $row) {
            $marked[] = (int) $row[0];
        }

        $written = (int) $this->connection->query("SELECT COUNT(DISTINCT item_id) FROM `{$this->prefix}alfa_items_price_index` WHERE item_id IN (" . implode(',', $this->firstChunk) . ')')->fetch_row()[0];
        $this->seen = ['marked' => $marked, 'written' => $written];

        throw new \RuntimeException('the request died between two chunks');
    }

    public function stopQuery(): void
    {
    }
}

$result = ['error' => 'not run'];
$runIds = [];
// The catalogue and what the shop derives from its prices, this process's copies from here, the work sealed.
HeldCatalogue::engage($db);
ProcessSeam::seal();

$runSuperUser = OwnShop::superUser($db, 'price-sync-marks');
// The operator: a super user.
$super = $runSuperUser;
$app->loadIdentity(new User($super));
$category = OwnCatalogue::category($db, name: 'PM category ' . $run);

try {
    for ($n = 1; $n <= 51; $n++) {
        $runIds[] = $product($n);
    }

    sort($runIds);
    $firstChunk = \array_slice($runIds, 0, 50);
    $last = $runIds[50];

    // Each save committed and left its mark, or its rebuilt index rows, as its work policy has it: both cleared first, in
    // the copies, so what the arms read is the writer's own marking and writing.
    $db->setQuery("UPDATE `{$p}alfa_items` SET projection_dirty_at = NULL WHERE id IN (" . implode(',', $runIds) . ')')->execute();
    ProcessSeam::delete('alfa_items_price_index', ['item_id' => $runIds]);
    PriceDataLoader::forgetLoaded();

    $locks = new IndexRebuildLock($db);
    $lockNames = [];

    foreach ($runIds as $position => $itemId) {
        $lockNames[$locks->name(itemId: $itemId)] = intdiv($position, 50);
    }

    // What the writer runs under, read before it runs (build 86: M1 and M2 red on the demo alone): its chunk size, and
    // the work policy's budget, the contexts it divides, the units it leaves each product's write, the run's products'
    // units and whether they fit, the one judgement that writes them now or marks them owed.
    $policy = new PriceIndexWorkPolicy();
    $contexts = $policy->contexts();
    $ranUnder = [
        'chunk size' => (int) (new \ReflectionClassConstant(PriceIndexSyncService::class, 'CHUNK_SIZE'))->getValue(),
        'rows' => $policy->rows, 'seconds' => $policy->seconds, 'contexts' => $contexts, 'units' => $policy->units($contexts),
        'run units' => PriceIndexSyncService::unitsUpTo(itemIds: $runIds, limit: \count($runIds) * 4), 'fits' => $policy->fits($runIds, $contexts),
    ];
    $watch = new LockWatch(connection: $db->getConnection(), prefix: $p, itemIds: $runIds, firstChunk: $firstChunk, lockNames: $lockNames, secondLock: $locks->name(itemId: $last));
    $service = new PriceIndexSyncService();
    ProcessSeam::monitored($db, $watch, static fn (): mixed => $service->syncItems($runIds));

    $interrupted = $service->outcome();
    $markedAfter = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_items` WHERE projection_dirty_at IS NOT NULL AND id IN (" . implode(',', $runIds) . ') ORDER BY id')->loadColumn() ?: []);
    $writtenAfter = (int) $db->setQuery("SELECT COUNT(DISTINCT item_id) FROM `{$p}alfa_items_price_index` WHERE item_id IN (" . implode(',', $firstChunk) . ')')->loadResult();

    // The same write run to its end.
    PriceDataLoader::forgetLoaded();
    $whole = new PriceIndexSyncService();
    $whole->syncItems($runIds);
    $completed = $whole->outcome();
    $markedWhole = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE projection_dirty_at IS NOT NULL AND id IN (" . implode(',', $runIds) . ')')->loadResult();

    $result = [
        'seen' => $watch->seen,
        'chunks' => array_keys($watch->chunks),
        'asks' => $watch->asks,
        'unnamed' => $watch->unnamed,
        'last' => $last,
        'interrupted' => ['products' => $interrupted->products, 'pending' => $interrupted->pending],
        'markedAfter' => $markedAfter,
        'writtenAfter' => $writtenAfter,
        'completed' => ['products' => $completed->products, 'pending' => $completed->pending],
        'markedWhole' => $markedWhole,
        'ranUnder' => $ranUnder,
        'firstChunk' => \count($firstChunk),
        'ids' => ['first' => $firstChunk],
    ];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
}

if (isset($result['error'])) {
    $check('the fixtures and the writes', $result, 'writes');
} else {
    echo "\nbetween two chunks\n";
    // What the arm read at the second chunk's lock, said whatever M1 and M2 decide.
    $seenAt = $result['seen'];
    echo '  note [M1] the writer ran under ', json_encode($result['ranUnder']), '; the first chunk named ', $result['firstChunk'], ' products; ',
        $seenAt === null ? 'the second chunk\'s lock was never asked' : 'at the second chunk\'s lock ' . $seenAt['written'] . ' of them were written and '
        . \count(array_diff($result['ids']['first'], $seenAt['marked'])) . ' unmarked, ' . \count($seenAt['marked']) . ' of the run\'s products still marked',
        '; the chunks whose locks were asked: ', json_encode($result['chunks']), ', in ', $result['asks'], ' lock asks before the second chunk\'s',
        $result['unnamed'] === [] ? '' : ', the first naming no product of the run: ' . json_encode($result['unnamed'], JSON_UNESCAPED_SLASHES), "\n";
    $check('[M1] ★ at the second chunk\'s lock ask the first chunk is written and unmarked, the product left is still marked',
        [$result['seen']['written'] ?? null, $result['seen']['marked'] ?? null], [50, [$result['last']]]);
    $check('[M1] the writer asked the locks of two chunks, the first and the second', $result['chunks'], [0, 1]);

    echo "\nafter the interruption\n";
    $check('[M2] ★ the product of the chunk not written is still owed, and the first chunk\'s rows stand', [\in_array($result['last'], $result['markedAfter'], true), $result['writtenAfter']], [true, 50]);
    $check('[M2] the writer reports the interrupted write as pending', $result['interrupted']['pending'], true);

    echo "\nthe write run to its end\n";
    $check('[M3] every mark is cleared and nothing is pending', [$result['markedWhole'], $result['completed']['products'], $result['completed']['pending']], [0, 51, false]);
}

// [T1] The run's products, by the ids it knows, in every table that references them, then every table as it was.
$after = $census();
$moved = array_filter($before, static fn (int $count, string $table): bool => ($after[$table] ?? null) !== $count, ARRAY_FILTER_USE_BOTH);
$columns = [];

foreach ($oracle->setQuery("SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '" . $like . "%' AND COLUMN_NAME IN ('id', 'item_id', 'id_item')")->loadRowList() ?: [] as [$table, $column]) {
    $columns[$table][] = $column;
}

$outlived = [];

foreach (array_keys($moved) as $table) {
    if ($runIds === []) {
        break;
    }

    $where = [];

    foreach ($columns[$table] ?? [] as $column) {
        if ($column !== 'id' || $table === $p . 'alfa_items') {
            $where[] = "`{$column}` IN (" . implode(',', $runIds) . ')';
        }
    }

    if ($where === []) {
        continue;
    }

    $found = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}` WHERE " . implode(' OR ', $where))->loadResult();

    if ($found > 0) {
        $oracle->setQuery("DELETE FROM `{$table}` WHERE " . implode(' OR ', $where))->execute();
        $outlived[$table] = $found;
    }
}

$check('[T1] ★ nothing of the run is in the shop\'s tables, by the ids it knows (a row found is removed and named)', $outlived, []);
// The tables the census leaves out (BackgroundTables), read by the run's products whether their count moved or not.
$check('[T1] no row of the run\'s products is in a table the shop writes on its own', BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: ['item_id' => $runIds, 'id_item' => $runIds]), []);
// Every other table as it was, counted again once what left the copies is removed.
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no row of the shop\'s changed and nothing was written outside this process\'s copies', ProcessSeam::untouched(), []);

echo "\nprice sync marks: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

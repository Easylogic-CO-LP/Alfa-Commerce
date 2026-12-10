<?php

/**
 * THE DASHBOARD'S FIGURES ARE A STORED RESULT: ITS JOB COMPUTES THEM ONE FIGURE A STEP, CORE'S CARDS READ WHAT IT KEPT,
 * AND THE BEST SELLER AND PROMOTION SIGNALS JUDGE EVERYTHING, NOT THE FIRST EIGHT.
 *
 *   DF1  ★ the job is core's, under its name, light, every hour, labelled for staff;
 *   DF2  ★ never computed: the tiles say a dash, no takings chart, and a Dashboard opened now owes a run;
 *   DF3  ★ the job, run one figure a chunk in this process, keeps every tile, every period's takings and every signal
 *        as the services answer them when asked directly;
 *   DF4  ★ core's cards read the kept figures: the tiles, the takings hero of the viewer's period, and the alert strip
 *        from the kept signals with the stored results' own; no live path reads every signal in a request (the stats
 *        service has no attention() left, nothing outside core called it);
 *   DF5  ★ the best seller running low is looked for among every product sold in the window and the bleeding promotion
 *        among every rule used in it; the eight a list shows is a display limit only;
 *   DF6  ★ out of date: a change marked after the run, a stock command journaled after it, or the shop's new day; a
 *        Dashboard opened on figures out of date for longer than the refresh minutes owes a run, a newer one does not;
 *   DF7  ★ the writes the figures read mark them: an admin save the cards watch, an order placed, a status moved, a
 *        payment or a document (through the reconciliation mark);
 *   DF8  ★ Refresh twice queues one job;
 *   DF9  ★ the top line says the oldest moment of the checks the page reads (how long ago in whole minutes, hours or
 *        days, then when in the short date format), then the changes made since and a check that failed, and Update
 *        all after a dot, with what it does as its title; a check never computed is not dated; while a check runs it
 *        counts the checks done, offers nothing and names the runs the page follows;
 *   DF10 ★ every attention tile has one shape: the Stock tile of nine kinds is its figure, the three largest kinds and
 *        "and 6 more", then its foot: when its data was taken, its own Check again (back to the Dashboard; none while
 *        its check runs or waits, due, to be picked up), and its link last with the arrow every tile's link has; the
 *        strip renders no tile wider than another;
 *   DF11 ★ the strip's columns are the most that fit its width at a tile's least width (16.25rem and the gaps), chosen
 *        among the counts that keep the rows balanced for its number of tiles (one or two, every count that fills all
 *        rows, half the number rounded up, all of them), for any number: the layout gives the counts, the stylesheet
 *        has one rule a column count; read for 1 to 20 tiles at widths from a phone's to the widest screen's; one
 *        column keeps natural heights, two and up equal ones; nothing spans a row; the minified copy in step;
 *   DF12 ★ counts are grouped as the reader's language groups numbers, on a tile's figure and inside its lines
 *        (6,382 in English, 6.382 in Greek where the shop has the Greek pack);
 *   DF13 ★ a stored check that runs after the figures shows on its tile at once: the strip is read live, never from the
 *        Dashboard's cache, which turns with the figures alone;
 *   DF14 ★ core's tiles are declared through the tile API in their places (CoreCardProvider::TILES), and every tile is
 *        drawn in its place, tiles of one place by contributor, then id;
 *   DF15 ★ a tile's Check again finds the tile among those the viewer may see and runs the check it reads and no other,
 *        a second ask joining the run; the tile shows its check due, waiting to be picked up, and offers no Check
 *        again until it ends; the button's work (DashboardChecks::recheck(), which the action and the REST API's
 *        tile route run) joins that run and makes it due now, a tile not seen running nothing, and the action goes
 *        back to the page it was pressed on;
 *   DF16 ★ Update all queues every check the Dashboard reads once, a second Update all joins every one; the update is
 *        kept as one, which the background-work card says as one entry and Background marks on each of its checks;
 *        the open page's follow says when one of them has ended;
 *   DF17 ★ a plugin's tile goes through the same API: drawn in its place in core's shape, counted in the strip's balance,
 *        run by Update all; a tile that fails and a contributor that fails are left out, the strip drawn without them;
 *   DF18 ★ the Example plugin's tile, when the plugin is installed: its own result, its job run as the plugin;
 *   DF19 ★ a check whose job waits for a start ahead is said with when it starts, on its tile and on its page (which
 *        follows it from that start and offers Check now), one due is said to wait to start, one running how far;
 *   DF20 ★ the top line does not count a waiting check as updating, names its run and waits for its start
 *        (data-starts-in) when that comes within the page's stretch, a later one left to the next page load;
 *   DF21 ★ the next start an open page waits for (Runner::startsIn()): a core check owed ahead within the stretch,
 *        none past it, none of a job its extension cannot run; the kick asks at once, at a start, or never;
 *   DF22 ★ the background-work words: a job waiting ahead says when it starts, a due one that it waits, and one its
 *        extension cannot run says why, promising no start;
 *   DF23 ★ a tile whose check waits offers Check now, which joins the waiting job and makes it due now, with no second
 *        job, and the tile then says its check waits to be picked up.
 *
 * The runner's tables are this process's own copies (harness ProcessSeam): the queue and the bells start empty, its
 * slots and its own rows (the kept figures, checks and marks) are held whole. The catalogue and the inventory's tables
 * are copies too (harness HeldCatalogue), so the stock command the suite journals, the run's own row, and whatever a
 * check run here writes are the copies'. Every job asked, joined, emptied or moved and every kept row cleared below is
 * the copies', never the shop's; the work is sealed (ProcessSeam::seal()), so a statement that would reach a table no
 * copy holds is refused and named. Nothing is rolled back; a census of the rows the run reaches is taken before and
 * after on a second connection: the figures' kept rows and marks (the last Update all
 * among them) and their jobs, counted by their names, since the runner writes the rest of those tables meanwhile
 * (harness BackgroundTables), the stock command the suite journals, and the rows of the suite's own stored result;
 * every table's row count, but those the shop writes on its own; and no row of the shop's changed
 * (ProcessSeam::untouched()). An arm that throws is a failure, and the census still runs.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/dashboard/dashboard-figures-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldCatalogue.php';

use Alfa\Component\Alfa\Administrator\Card\AttentionStrip;
use Alfa\Component\Alfa\Administrator\Card\AttentionTile;
use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Card\DashboardSurface;
use Alfa\Component\Alfa\Administrator\Event\Card\CollectCardsEvent;
use Alfa\Component\Alfa\Administrator\Service\Card\AttentionColumns;
use Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Order\ReconciliationStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardChecks;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFigures;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredMoment;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\DashboardFiguresJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\TasksPruneJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();
// The document an administrator page has, with the component's assets known to it, as the application's dispatch gives
// every page: the layouts the arms draw (a stored check's block following its job) ask it for their scripts.
$app->loadDocument();
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

// The administrator's layouts render here as a page draws them, asking the application for its template; a suite runs
// from the site docroot, where the administrator's template is not among the installed templates, so an installed one
// is pinned, as the suites that already draw the administrator's layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

// A Super User, the run's own (OwnShop), never a person of the shop: made before the first count.
$superId = OwnShop::superUser($db, 'dashboard-figures');
$app->loadIdentity(new User($superId));

$pass = 0;
$fail = 0;
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

// A second connection: the census reads what is committed, never the run's own rows.
$oracle = BackgroundTables::second();
// The rows the run reaches, by their names: the tables hold the runner's other work too.
$reached = [
    'the figures\' kept rows and marks' => "SELECT COUNT(*) FROM `#__alfa_meta` WHERE name LIKE 'dashboard\\_figures.%'",
    'their jobs' => 'SELECT COUNT(*) FROM `#__alfa_tasks` WHERE handler = ' . $oracle->quote(DashboardFiguresJob::NAME),
    'the stock command the suite journals' => "SELECT COUNT(*) FROM `#__alfa_inventory_operations` WHERE operation_id LIKE 'suite-%' AND command = 'suite'",
    'the suite tile\'s kept rows' => "SELECT COUNT(*) FROM `#__alfa_meta` WHERE name LIKE 'suite\\_tile.%'",
    'the suite\'s waiting result\'s kept rows' => "SELECT COUNT(*) FROM `#__alfa_meta` WHERE name LIKE 'suite\\_wait.%'",
];
$census = static function () use ($oracle, $reached): array {
    $counts = [];

    foreach ($reached as $what => $sql) {
        $counts[$what] = (int) $oracle->setQuery($sql)->loadResult();
    }

    return $counts;
};
$before = $census();
// And every table's row count but those the shop writes on its own (BackgroundTables), without the rows of the run's own
// users: the stock commands among them.
$shopCensus = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$shopBefore = $shopCensus();

/** The attention strip's tiles for this viewer, as the Dashboard draws them: every tile declared on the card event. */
$stripRows = static fn (): array => (array) (AttentionStrip::rows(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD))['rows'] ?? []);

/** A card of core's for the viewer's period, built as the provider builds it. */
$card = static function (string $method): mixed {
    $provider = new CoreCardProvider();

    return (new \ReflectionMethod($provider, $method))->invoke($provider, ...\array_slice(\func_get_args(), 1));
};

// Floats read back from the kept JSON are compared as numbers: a whole float is kept as a whole number.
$numbers = static function (mixed $value) use (&$numbers): mixed {
    if (\is_array($value)) {
        return array_map($numbers, $value);
    }

    return \is_float($value) || \is_int($value) ? round((float) $value, 6) : $value;
};

/**
 * A stored result as a plugin keeps one for its tile: its own key, the job it names, its own counts. Its job is core's
 * pruning of old task rows, which nothing on the Dashboard reads, so Update all asking for it is seen alone.
 */
final class SuiteTileResult extends StoredResult
{
    public static function key(): string
    {
        return 'suite_tile';
    }

    public static function handler(): string
    {
        return TasksPruneJob::NAME;
    }

    public static function sections(): array
    {
        return ['found'];
    }

    public static function counts(array $summary): array
    {
        $found = (int) ($summary['sections']['found']['count'] ?? 0);

        return $found > 0 ? ['found' => $found] : [];
    }
}

/**
 * A stored result whose job is the orders' reconciliation check: a tile reading it waits for that job's start.
 */
final class SuiteWaitResult extends StoredResult
{
    public static function key(): string
    {
        return 'suite_wait';
    }

    public static function handler(): string
    {
        return ReconciliationJob::NAME;
    }

    public static function sections(): array
    {
        return ['found'];
    }

    public static function counts(array $summary): array
    {
        $found = (int) ($summary['sections']['found']['count'] ?? 0);

        return $found > 0 ? ['found' => $found] : [];
    }
}

// The runner's tables, this process's copies: the queue and the bells empty, its slots and kept rows whole; the
// catalogue and the inventory's tables whole beside them. Then the seal.
HeldCatalogue::engage($db);
ProcessSeam::seal();

try {
    $store = new DashboardFiguresStore(db: $db);
    // The shop's kept figures, taken away in the copy (its queue's copy holds no job of the shop's).
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'dashboard\\_figures.%'")->execute();

    // ── DF1 ───────────────────────────────────────────────────────────────────
    echo "DF1 the job\n";
    $policy = Runner::handler(name: DashboardFiguresJob::NAME)?->policy();
    $check('DF1 ★ the handler is core\'s, under its name, declared', [Runner::handler(name: DashboardFiguresJob::NAME) instanceof DashboardFiguresJob, \in_array(DashboardFiguresJob::NAME, Runner::coreHandlerNames(), true)], [true, true]);
    $check('DF1 ★ light, every hour, labelled', [$policy?->weight, $policy?->everyMinutes, $policy?->label], [JobPolicy::LIGHT, 60, 'COM_ALFA_TASKS_HANDLER_DASHBOARD_FIGURES']);

    // ── DF2 ───────────────────────────────────────────────────────────────────
    echo "DF2 never computed\n";
    $never = $store->status();
    $check('DF2 ★ the tiles say a dash and there is no takings hero', [$card('tile', 'orders_today'), $card('takingsTile'), $card('trendCard')], ['-', '-', []]);
    $check('DF2 ★ a Dashboard opened now owes a run', [$never['state'], DashboardFiguresStore::owedOnOpening(status: $never)], [StoredResult::STATE_NEVER, true]);

    // ── DF3 ───────────────────────────────────────────────────────────────────
    echo "DF3 the job keeps every figure\n";
    $job = new DashboardFiguresJob();
    $run = new JobRun(id: 0, handler: DashboardFiguresJob::NAME, scopeKey: DashboardFiguresJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
    $chunks = 0;

    do {
        $chunk = $job->chunk($run, 1);
        $chunks++;
        $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
    } while (!$chunk->finished && $chunks < 1000);

    $figures = (array) $store->figures();
    $check('DF3 ★ one figure a chunk', $chunks, 4 + \count(DashboardStatsService::SIGNALS_ANY_PERIOD) + \count(DashboardPeriod::OPTIONS) * (1 + \count(DashboardStatsService::SIGNALS_OF_PERIOD)));
    $check('DF3 ★ the tiles as read directly', $numbers($figures['tiles'] ?? null), $numbers([
        'orders_today' => DashboardFigures::ordersToday(),
        'orders_awaiting' => DashboardFigures::ordersAwaiting(),
        'takings_today' => DashboardFigures::takingsToday(),
        'low_stock' => DashboardFigures::lowStockUnits(),
    ]));
    $periods = [];

    foreach (array_keys(DashboardPeriod::OPTIONS) as $days) {
        $service = new DashboardStatsService($days);
        $signals = [];

        foreach (DashboardStatsService::SIGNALS_OF_PERIOD as $key) {
            $signals[] = $service->signal(key: $key);
        }

        $periods[$days] = [
            $numbers($figures['periods'][$days]['money'] ?? null) === $numbers($service->money()),
            $numbers($figures['periods'][$days]['signals'] ?? null) === $numbers(array_values(array_filter($signals))),
        ];
    }

    $any = array_values(array_filter(array_map(static fn (string $key): ?array => (new DashboardStatsService())->signal(key: $key), DashboardStatsService::SIGNALS_ANY_PERIOD)));
    $check('DF3 ★ each period\'s takings and signals as read directly', array_filter($periods, static fn (array $pair): bool => $pair !== [true, true]), []);
    $check('DF3 ★ the signals of no window as read directly', $numbers($figures['any'] ?? null), $numbers($any));
    $check('DF3 the day and the inventory version the run read', [$figures['date'] ?? null, \is_int($store->summary()['version'] ?? null)], [DashboardFiguresStore::shopDay(), true]);

    // ── DF4 ───────────────────────────────────────────────────────────────────
    echo "DF4 the cards read the kept figures\n";
    $days = DashboardPeriod::days();
    $kept = (array) $store->summary();
    $kept['figures']['tiles']['orders_today'] = 98765;
    $kept['figures']['any'] = [['key' => 'unfulfilled', 'count' => 4321, 'money' => 1.0, 'extra' => ['hours' => 48, 'others' => 0, 'noCurrency' => 0]]];
    $store->store(summary: $kept, rowsBySection: []);
    $attention = $stripRows();
    $unfulfilled = array_values(array_filter($attention, static fn (array $row): bool => ($row['kind'] ?? '') === Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_UNFULFILLED')));
    $check('DF4 ★ a tile shows the kept figure', $card('tile', 'orders_today'), number_format(98765));
    $check('DF4 ★ the alert strip shows the kept signal', $unfulfilled[0]['value'] ?? null, number_format(4321));
    $check('DF4 ★ the takings hero is the kept takings of the viewer\'s period', $numbers($card('trendCard')), $numbers((new StatsCards(new DashboardStatsService($days)))->trendOf(money: (array) $kept['figures']['periods'][$days]['money'])));
    $check('DF4 ★ no live path reads every signal in a request: the stats service has no attention()', method_exists(DashboardStatsService::class, 'attention'), false);

    // ── DF5 ───────────────────────────────────────────────────────────────────
    echo "DF5 every product, every rule\n";
    $stats = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/Stats/DashboardStatsService.php');
    $best = substr($stats, (int) strpos($stats, 'private function bestSellerLow()'), 4000);
    $promo = substr($stats, (int) strpos($stats, 'private function promoBleed()'), 1500);
    $check('DF5 ★ the best seller running low reads no best-sellers list', [str_contains($best, 'topProducts('), str_contains($best, 'TOP_LIMIT')], [false, false]);
    $check('DF5 ★ the bleeding promotion reads every rule of the window', [str_contains($promo, 'promoImpact(0)'), str_contains($promo, 'PROMO_LIMIT')], [true, false]);
    $service = new DashboardStatsService($days);
    $bleeding = array_values(array_filter($service->promoImpact(0), static fn (array $rule): bool => $rule['class'] !== 'shipping' && $rule['discount'] > 0.0 && $rule['discount'] >= $rule['revenue']));
    $signal = $service->signal(key: 'promo');
    $check('DF5 ★ the promotion signal names the worst of all that bleed and counts the others', $signal === null ? [] : [$signal['extra']['id'], $signal['extra']['more']], $bleeding === [] ? [] : [$bleeding[0]['id'], \count($bleeding) - 1]);

    // ── DF6 ───────────────────────────────────────────────────────────────────
    echo "DF6 out of date\n";
    $runJob = static function () use ($job): void {
        $run = new JobRun(id: 0, handler: DashboardFiguresJob::NAME, scopeKey: DashboardFiguresJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');

        do {
            $chunk = $job->chunk($run, 100);
            $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
        } while (!$chunk->finished);
    };
    $runJob();
    $fresh = $store->status();
    sleep(1);
    DashboardFiguresStore::markStale(db: $db);
    $marked = $store->status();
    $check('DF6 ★ complete, then out of date after a change marked', [$fresh['state'], $marked['state']], [StoredResult::STATE_COMPLETE, StoredResult::STATE_STALE]);
    $check('DF6 ★ figures just computed are not owed again by an opening', DashboardFiguresStore::owedOnOpening(status: $marked), false);
    $older = $marked;
    $older['summary']['finished_at'] = gmdate('Y-m-d H:i:s', time() - (DashboardFiguresStore::REFRESH_MINUTES + 1) * 60);
    $check('DF6 ★ figures out of date for longer than the refresh minutes are owed by an opening', DashboardFiguresStore::owedOnOpening(status: $older), true);
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(DashboardFiguresStore::key() . '.stale'))->execute();
    $yesterday = (array) $store->summary();
    $yesterday['figures']['date'] = date('Y-m-d', strtotime(DashboardFiguresStore::shopDay() . ' -1 day'));
    $store->store(summary: $yesterday, rowsBySection: []);
    $check('DF6 ★ figures of another day are out of date', $store->status()['state'], StoredResult::STATE_STALE);
    $runJob();
    ProcessSeam::insert('alfa_inventory_operations', [
        'operation_id' => 'suite-' . bin2hex(random_bytes(8)), 'command' => 'suite', 'source_type' => 'suite', 'source_id' => 0,
        'status' => 'completed', 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0,
    ]);
    $check('DF6 ★ a stock command journaled after the figures makes them out of date', $store->status()['state'], StoredResult::STATE_STALE);

    // ── DF7 ───────────────────────────────────────────────────────────────────
    echo "DF7 the writes mark them\n";
    $marks = [
        'an admin save the cards watch' => ['src/Card/CardRegistry.php', 'DashboardFiguresStore::markStaleAfterCommit()'],
        'an order placed' => ['src/Service/Order/OrderCreator.php', 'DashboardFiguresStore::markStaleAfterCommit('],
        'a status moved' => ['src/Service/Order/Transition.php', 'DashboardFiguresStore::markStaleAfterCommit('],
        'a payment, a document, a line (with the reconciliation mark)' => ['src/Service/Order/ReconciliationStore.php', 'DashboardFiguresStore::markStale(db: $db)'],
    ];

    foreach ($marks as $what => [$file, $needle]) {
        $check('DF7 ★ marked by ' . $what, str_contains((string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/' . $file), $needle), true);
    }

    // ── DF8 ───────────────────────────────────────────────────────────────────
    echo "DF8 Refresh\n";
    $first = DashboardFiguresJob::enqueue();
    $second = DashboardFiguresJob::enqueue();
    $check('DF8 ★ running while a job waits; a second ask joins it', [$store->status()['state'], $second->id, $second->joined], [StoredResult::STATE_RUNNING, $first->id, true]);

    // ── DF9 ───────────────────────────────────────────────────────────────────
    echo "DF9 how a stored line says its moment\n";
    $now = time();
    $ago = static fn (int $seconds): string => gmdate('Y-m-d H:i:s', $now - $seconds);
    $check(
        'DF9 ★ how long ago, in whole minutes, hours or days',
        [StoredMoment::ago(utc: $ago(30), now: $now), StoredMoment::ago(utc: $ago(61), now: $now), StoredMoment::ago(utc: $ago(7200), now: $now), StoredMoment::ago(utc: $ago(3 * 86400 + 5), now: $now)],
        [Text::_('COM_ALFA_STORED_AGO_NOW'), Text::plural('COM_ALFA_STORED_AGO_MINUTES', 1), Text::plural('COM_ALFA_STORED_AGO_HOURS', 2), Text::plural('COM_ALFA_STORED_AGO_DAYS', 3)],
    );
    $when = StoredMoment::when(utc: $ago(540), now: $now);
    $check('DF9 ★ then when, in the short date format, no stray full stop', [$when, str_contains($when, '.)')], [Text::plural('COM_ALFA_STORED_AGO_MINUTES', 9) . ' (' . HTMLHelper::_('date', $ago(540), Text::_('COM_ALFA_STORED_DATE_FORMAT')) . ')', false]);
    // The Dashboard's top line as its layout draws it from the checks the page reads, read as its words and as its
    // runs. A check's status as the stores answer it: its state, when its result was kept, its run.
    $checkOf = static fn (string $label, string $state, ?int $secondsAgo, int $job = 0, string $failure = ''): array => ['label' => $label, 'status' => [
        'state' => $state,
        'summary' => $secondsAgo === null ? null : ['finished_at' => $ago($secondsAgo)],
        'stale_since' => null,
        'job' => $job > 0 ? ['id' => $job, 'percent' => 40] : null,
        'failure' => $failure,
        'scheduled' => false,
    ]];
    $topLine = static function (array $checks): array {
        $html = LayoutHelper::render('dashboard.checks', ['checks' => $checks], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
        preg_match('/data-running="([^"]*)"/', $html, $running);

        return [trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), $running[1] ?? null];
    };
    $updateAll = ' · ' . Text::_('COM_ALFA_DASHBOARD_UPDATE_ALL');
    $oldest = Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_AS_OF', StoredMoment::when(utc: $ago(3600)));
    $check(
        'DF9 ★ the top line: the oldest moment of the checks the page reads, then Update all after a dot',
        $topLine([$checkOf('Figures', StoredResult::STATE_COMPLETE, 120), $checkOf('Stock', StoredResult::STATE_COMPLETE, 3600)]),
        [$oldest . $updateAll, ''],
    );
    $check(
        'DF9 ★ changes made since and a check that failed are said after the moment; a check never computed is not dated',
        [
            $topLine([$checkOf('Figures', StoredResult::STATE_STALE, 120), $checkOf('Stock', StoredResult::STATE_COMPLETE, 3600)])[0],
            $topLine([$checkOf('Figures', StoredResult::STATE_COMPLETE, 3600), $checkOf('Stock', StoredResult::STATE_FAILED, 120, 0, 'Suite failure')])[0],
            $topLine([$checkOf('Figures', StoredResult::STATE_COMPLETE, 120), $checkOf('Prices', StoredResult::STATE_NEVER, null)])[0],
            $topLine([$checkOf('Figures', StoredResult::STATE_NEVER, null)])[0],
        ],
        [
            $oldest . ' ' . Text::_('COM_ALFA_DASHBOARD_CHECKS_CHANGED') . $updateAll,
            $oldest . ' ' . Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_FAILED', 'Stock', 'Suite failure') . $updateAll,
            Text::_('COM_ALFA_DASHBOARD_CHECKS_SOME_NEVER') . $updateAll,
            Text::_('COM_ALFA_DASHBOARD_CHECKS_NEVER') . $updateAll,
        ],
    );
    $check(
        'DF9 ★ while a check runs the line counts the checks done, offers nothing and names the runs the page follows; no dot without what follows it',
        $topLine([$checkOf('Figures', StoredResult::STATE_RUNNING, 120, 901), $checkOf('Stock', StoredResult::STATE_COMPLETE, 3600), $checkOf('Prices', StoredResult::STATE_RUNNING, null, 902)]),
        [Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_RUNNING', 1, 3), '901 902'],
    );
    $layout = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/layouts/dashboard/checks.php');
    $check(
        'DF9 ★ Update all says what it does as its title, and posts with the token and the page to return to',
        [str_contains($layout, 'title="<?php echo $e($help); ?>"'), str_contains($layout, "task=dashboard.updateAll"), str_contains($layout, 'name="return"'), Text::_('COM_ALFA_DASHBOARD_UPDATE_ALL_HELP') !== 'COM_ALFA_DASHBOARD_UPDATE_ALL_HELP'],
        [true, true, true, true],
    );

    // ── DF10 ──────────────────────────────────────────────────────────────────
    echo "DF10 every attention tile has one shape\n";
    // A kept stock check of nine kinds, in the copies: its tile on the strip as the provider builds it.
    $kinds = \array_slice(InventoryIntegrityReader::CATEGORIES, 0, 9);
    $kindCounts = array_combine($kinds, [5, 6382, 12, 3, 40, 1, 2, 7, 9]);
    $stockStore = new StockAuditStore(db: $db);
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'stock\\_audit.%'")->execute();
    // No stock check waiting or running from the shop's own queue: the tile shows its kept result and its Check again.
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND state IN ('pending', 'running') AND handler = " . $db->quote(StockAuditJob::NAME))->execute();
    $stockStore->store(summary: ['run' => 'suite', 'now' => $ago(600), 'finished_at' => $ago(540), 'version' => PHP_INT_MAX, 'sections' => array_map(static fn (int $count): array => ['count' => $count], $kindCounts)], rowsBySection: []);
    $strip = $stripRows();
    $stockTile = null;

    foreach ($strip as $row) {
        if (($row['kind'] ?? '') === Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_STOCK')) {
            $stockTile = $row;
        }
    }

    $largest = $kindCounts;
    arsort($largest);
    $categoryOf = static fn (string $kind): string => Text::_('COM_ALFA_INVENTORY_AUDIT_CATEGORY_' . strtoupper($kind));
    $lineTexts = array_column((array) ($stockTile['lines'] ?? []), 'text');
    $check('DF10 ★ the Stock tile: its figure, and when its data was taken', [$stockTile['value'] ?? null, $stockTile['when'] ?? null], [StatsCards::count(array_sum($kindCounts)), Text::sprintf('COM_ALFA_STORED_CHECKED', StoredMoment::when(utc: $ago(540)))]);
    $check(
        'DF10 ★ the three largest kinds, then "and 6 more" to the page; Check again its own, of its tile, back to the Dashboard',
        [\count($lineTexts), array_map(static fn (string $text): bool => true, \array_slice($lineTexts, 0, 3)), str_starts_with((string) ($lineTexts[0] ?? ''), $categoryOf((string) array_key_first($largest))), $lineTexts[3] ?? null, (string) ($stockTile['action']['label'] ?? ''), str_contains((string) ($stockTile['action']['url'] ?? ''), 'task=dashboard.recheck&tile=' . rawurlencode(CoreCardProvider::ID . ':stock')), base64_decode((string) ($stockTile['action']['return'] ?? ''))],
        [AttentionStrip::LINES + 1, [true, true, true], true, Text::plural('COM_ALFA_DASHCARD_ATTENTION_LINES_MORE', 6), Text::_('COM_ALFA_STORED_RECHECK'), true, AttentionStrip::PAGE],
    );
    $check(
        'DF10 ★ every tile says when its data was taken, and has its own Check again unless its check runs or waits, due, to be picked up',
        [\count(array_filter($strip, static fn (array $row): bool => (string) ($row['when'] ?? '') !== '')), \count(array_filter($strip, static fn (array $row): bool => (string) ($row['action']['url'] ?? '') !== ''))],
        [\count($strip), \count(array_filter($strip, static fn (array $row): bool => !str_starts_with((string) ($row['when'] ?? ''), strstr(Text::_('COM_ALFA_STORED_STATE_RUNNING_PERCENT'), '%', true))
            && (string) ($row['when'] ?? '') !== Text::_('COM_ALFA_STORED_STATE_WAITING')))],
    );
    $stripHtml = LayoutHelper::render('card.attention', ['title' => 'COM_ALFA_DASHCARD_ATTENTION', 'data' => ['rows' => $strip]], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
    $withAction = \count(array_filter($strip, static fn (array $row): bool => (string) ($row['action']['url'] ?? '') !== ''));
    $check(
        'DF10 ★ every tile its kind, a figure and one foot; none wider than another; a form for each secondary action; the strip carries its count',
        [substr_count($stripHtml, 'class="attention-tile"'), substr_count($stripHtml, 'class="attention-figure"'), substr_count($stripHtml, 'class="attention-foot"'), substr_count($stripHtml, 'attention-tile-wide'), substr_count($stripHtml, '<form'), str_contains($stripHtml, 'data-tiles="' . \count($strip) . '" data-columns="' . implode(' ', AttentionColumns::choices(tiles: \count($strip))) . '"')],
        [\count($strip), \count($strip), \count($strip), 0, $withAction, true],
    );
    // In each foot: when its data was taken first, then Check again, then the link last.
    $feet = array_slice(explode('class="attention-foot"', $stripHtml), 1);
    $inOrder = array_map(static function (string $foot): bool {
        $foot = substr($foot, 0, (int) strpos($foot, '</div>'));
        $when = strpos($foot, 'attention-when');
        $form = strpos($foot, '<form');
        $go = strrpos($foot, 'attention-go');

        return $when !== false && ($form === false || $form > $when) && ($go === false || $go > (int) $form);
    }, $feet);
    $check('DF10 ★ every foot: when its data was taken, then Check again, then the link with its arrow last', array_unique($inOrder), [true]);

    // ── DF11 ──────────────────────────────────────────────────────────────────
    echo "DF11 the strip's grid\n";
    $css = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/css/admin/charts.css');
    $min = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/css/admin/charts.min.css');
    // The balanced counts for n tiles, said here on their own: one or two, every count that fills all rows, half the
    // number rounded up, all of them.
    $balanced = static function (int $tiles): array {
        $counts = $tiles <= 1 ? [1] : [1, 2, $tiles, intdiv($tiles + 1, 2)];

        for ($count = 3; $count < $tiles; $count++) {
            if ($tiles % $count === 0) {
                $counts[] = $count;
            }
        }

        $counts = array_values(array_unique($counts));
        sort($counts);

        return $counts;
    };
    $layoutCounts = [];
    $ownCounts = [];

    foreach (range(1, 20) as $tiles) {
        $layoutCounts[$tiles] = AttentionColumns::choices(tiles: $tiles);
        $ownCounts[$tiles] = $balanced($tiles);
    }

    $check('DF11 ★ the counts the layout gives the strip are the balanced ones, for 1 to 20 tiles', $layoutCounts, $ownCounts);

    // The stylesheet's rules a column count: the width it starts at, the count it reads, the columns it gives.
    preg_match_all('/@container \(min-width: ([\d.]+)rem\) \{\s*:where\(\.alfa-app\) \.attention\[data-columns~="(\d+)"\] \{\s*grid-template-columns: repeat\((\d+), minmax\(0, 1fr\)\);/', $css, $rules, PREG_SET_ORDER);
    $columnsAt = static function (array $counts, float $widthPx) use ($rules): int {
        $columns = 1;

        foreach ($rules as [, $rem, $listed, $repeat]) {
            if ($widthPx >= (float) $rem * 16 && \in_array((int) $listed, $counts, true)) {
                $columns = (int) $repeat;
            }
        }

        return $columns;
    };
    // What should show: the most of the balanced counts that fit, a tile taking 16.25rem at least and a gap 0.75rem.
    $widths = [380, 560, 600, 820, 1000, 1100, 1400, 1700, 1900, 2600, 4400];
    $shown = [];
    $want = [];

    foreach (range(1, 20) as $tiles) {
        foreach ($widths as $width) {
            $fit = min(16, intdiv($width + 12, 272));
            $shown[$tiles . '@' . $width] = $columnsAt(AttentionColumns::choices(tiles: $tiles), $width);
            $want[$tiles . '@' . $width] = max(array_filter($balanced($tiles), static fn (int $count): bool => $count <= $fit));
        }
    }

    $check('DF11 ★ the columns are the most balanced count that fits, for 1 to 20 tiles at widths from 380 to 4400 pixels', $shown, $want);
    $check(
        'DF11 ★ for example six tiles go 1, 2, 3, 6 and seven go 1, 2, 4, 7 as the strip widens',
        [array_map(static fn (int $width): int => $columnsAt(AttentionColumns::choices(tiles: 6), $width), [380, 600, 1000, 1900]), array_map(static fn (int $width): int => $columnsAt(AttentionColumns::choices(tiles: 7), $width), [380, 600, 1400, 1900])],
        [[1, 2, 3, 6], [1, 2, 4, 7]],
    );
    $base = substr($css, (int) strpos($css, ':where(.alfa-app) .attention {'), 200);
    $base = substr($base, 0, (int) strpos($base, '}'));
    $two = substr($css, (int) strpos($css, '.attention[data-columns~="2"]'), 200);
    $check(
        'DF11 ★ one column keeps natural heights, two and up equal ones; nothing spans a row; the card is the container; the minified copy in step',
        [str_contains($base, 'grid-auto-rows'), str_contains(substr($two, 0, (int) strpos($two, '}')), 'grid-auto-rows: 1fr;'), str_contains($css, 'grid-column'), str_contains($css, 'container-type: inline-size;'), substr_count($min, '.attention[data-columns~=')],
        [false, true, false, true, \count($rules)],
    );

    // ── DF12 ──────────────────────────────────────────────────────────────────
    echo "DF12 counts in the reader's language\n";
    $sixThousand = $categoryOf((string) array_key_first($largest)) . ': ' . StatsCards::count(6382);
    $check('DF12 ★ grouped on the figure and inside the lines (English)', [StatsCards::count(6382), $lineTexts[0] ?? null], ['6,382', $sixThousand]);

    if (!is_file(JPATH_ADMINISTRATOR . '/language/el-GR/com_alfa.ini')) {
        echo "  skip  DF12 Greek: the shop has no Greek pack of the component\n";
    } else {
        $greek = new Language('el-GR', false);
        $greek->load('joomla', JPATH_ADMINISTRATOR);
        $greek->load('com_alfa', JPATH_ADMINISTRATOR);
        $english = $app->getLanguage();
        $app->loadLanguage($greek);
        Factory::$language = $greek;

        try {
            $greekCount = StatsCards::count(6382);
        } finally {
            $app->loadLanguage($english);
            Factory::$language = $english;
        }

        $check('DF12 ★ grouped as Greek groups numbers for a Greek reader', $greekCount, number_format(6382, 0, $greek->_('DECIMALS_SEPARATOR'), $greek->_('THOUSANDS_SEPARATOR')));
    }
    // ── DF13 ──────────────────────────────────────────────────────────────────
    echo "DF13 a stored check after the figures\n";
    // The Dashboard's top cards as the screen reads them, cached under a scope of the suite's own (no real request
    // reads it): the Stock tile's when line.
    $scope = 'suite.' . bin2hex(random_bytes(4));
    $stockSentence = static function () use ($scope): ?string {
        foreach (CardRegistry::forSurface(CardRegistry::SCREEN_DASHBOARD, DashboardSurface::Top, $scope) as $topCard) {
            foreach ((array) ($topCard['data']['rows'] ?? []) as $row) {
                if (($row['kind'] ?? '') === Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_STOCK')) {
                    return (string) ($row['when'] ?? '');
                }
            }
        }

        return null;
    };
    $keptStock = static function (string $run, string $finishedAt) use ($stockStore, $kindCounts): void {
        $stockStore->store(summary: ['run' => $run, 'now' => $finishedAt, 'finished_at' => $finishedAt, 'version' => PHP_INT_MAX, 'sections' => array_map(static fn (int $count): array => ['count' => $count], $kindCounts)], rowsBySection: []);
    };
    $keptStock('suite-first', $ago(3600));
    $first = $stockSentence();
    $keptStock('suite-again', $ago(10));
    $again = $stockSentence();
    $check(
        'DF13 ★ the Stock tile follows a stock check run after the figures, the figures and the cache scope unchanged',
        [$first, $again],
        [Text::sprintf('COM_ALFA_STORED_CHECKED', StoredMoment::when(utc: $ago(3600))), Text::sprintf('COM_ALFA_STORED_CHECKED', StoredMoment::when(utc: $ago(10)))],
    );

    // ── DF14 ──────────────────────────────────────────────────────────────────
    echo "DF14 every tile has its place\n";
    $coreTiles = array_values(array_filter(CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD), static fn (AttentionTile $tile): bool => $tile->owner === CoreCardProvider::ID));
    $corePlaces = [];

    foreach ($coreTiles as $tile) {
        $corePlaces[$tile->id] = $tile->place();
    }

    $check('DF14 ★ core\'s tiles are declared through the tile API, each in its place, a hundred apart', $corePlaces, CoreCardProvider::TILES);
    $check('DF14 ★ each reads a stored result and says how', array_values(array_unique(array_map(static fn (AttentionTile $tile): bool => $tile->isValid() && $tile->result() instanceof StoredResult, $coreTiles))), [true]);
    $suiteResult = new SuiteTileResult(db: $db);
    $suiteResult->store(summary: ['run' => 'suite', 'now' => $ago(60), 'finished_at' => $ago(60), 'sections' => ['found' => ['count' => 3]]], rowsBySection: []);
    $suiteShows = static function (AttentionTile $tile, array $status): void {
        $found = SuiteTileResult::counts(summary: (array) ($status['summary'] ?? []))['found'] ?? 0;

        if ($found > 0) {
            $tile->kind('Suite finding')->figure((string) $found)->sentence('Found by the suite.')->line('The first one')->link('Open', 'index.php?option=com_alfa&view=dashboard');
        }
    };
    $suiteTile = static fn (string $owner, string $id, int $place): AttentionTile => (new AttentionTile(owner: $owner, id: $id))->reads($suiteResult)->ordering($place)->shows($suiteShows);
    $check(
        'DF14 ★ the tiles in their places, ascending; tiles of one place by contributor, then id',
        array_column((array) (AttentionStrip::rows(tiles: [$suiteTile('alfa.suiteb', 'x', 550), $suiteTile(CoreCardProvider::ID, 'suite600', 600), $suiteTile('alfa.suitea', 'y', 550), $suiteTile('alfa.suitea', 'b', 550), $suiteTile(CoreCardProvider::ID, 'suite500', 500)])['rows'] ?? []), 'tile'),
        [CoreCardProvider::ID . ':suite500', 'alfa.suitea:b', 'alfa.suitea:y', 'alfa.suiteb:x', CoreCardProvider::ID . ':suite600'],
    );

    // ── DF15 ──────────────────────────────────────────────────────────────────
    echo "DF15 Check again of one tile\n";
    // The checks' runs waiting or running, by job, from none: those of the suite's copy of the queue only.
    $checkJobs = [StockAuditJob::NAME, PriceAuditJob::NAME, ReconciliationJob::NAME, TasksPruneJob::NAME];
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND state IN ('pending', 'running') AND handler IN (" . implode(', ', array_map([$db, 'quote'], $checkJobs)) . ')')->execute();
    $jobsOf = static fn (string $handler, string $owner = 'com_alfa'): int => (int) $db->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE type = 'job' AND state IN ('pending', 'running') AND owner = " . $db->quote($owner) . ' AND handler = ' . $db->quote($handler),
    )->loadResult();
    $tiles = CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD);
    $stockDeclared = AttentionStrip::find(tiles: $tiles, key: CoreCardProvider::ID . ':stock');
    $stockResult = $stockDeclared?->result();
    $first = $stockResult === null ? null : $stockResult::owe();
    $check(
        'DF15 ★ a tile\'s Check again finds its tile and runs the check it reads, and no other',
        [$stockResult instanceof StockAuditStore, $jobsOf(StockAuditJob::NAME), $jobsOf(PriceAuditJob::NAME), $jobsOf(ReconciliationJob::NAME)],
        [true, 1, 0, 0],
    );
    $second = $stockResult === null ? null : $stockResult::owe();
    $check('DF15 ★ asked again while it waits, it joins that run', [$second?->id, $second?->joined, $jobsOf(StockAuditJob::NAME)], [$first?->id, true, 1]);
    $hidden = (new AttentionTile(owner: 'alfa.suitea', id: 'hidden'))->reads($suiteResult)->when(static fn (): bool => false)->shows($suiteShows);
    $check('DF15 ★ a tile no one declared, or one the viewer may not see, is not found, so not run', [AttentionStrip::find(tiles: $tiles, key: CoreCardProvider::ID . ':nothing'), AttentionStrip::find(tiles: [$hidden], key: 'alfa.suitea:hidden')], [null, null]);
    $stockRow = array_values(array_filter($stripRows(), static fn (array $row): bool => ($row['tile'] ?? '') === CoreCardProvider::ID . ':stock'))[0] ?? [];
    $check(
        'DF15 ★ the tile shows its check due, waiting to be picked up, and offers no Check again until it ends',
        [$stockRow['when'] ?? null, $stockRow['action'] ?? null],
        [Text::_('COM_ALFA_STORED_STATE_WAITING'), []],
    );
    // The button's work, as the Dashboard's action and the REST API's tile route run it: the tile found among those the
    // viewer may see, its result's job joined and made due now; a tile not seen runs nothing.
    $rechecked = DashboardChecks::recheck(tile: CoreCardProvider::ID . ':stock');
    $dueNow = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE id = " . (int) ($rechecked['job'] ?? 0)
        . " AND state = 'pending' AND run_after <= UTC_TIMESTAMP(3)")->loadResult();
    $controller = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Controller/DashboardController.php');
    $check(
        'DF15 ★ the action finds the tile among those the viewer may see, runs its result\'s job due now, and goes back to the page it was pressed on',
        [
            $rechecked['job'] ?? null, $rechecked['joined'] ?? null, ($rechecked['result'] ?? null) instanceof StockAuditStore, $dueNow, $jobsOf(StockAuditJob::NAME),
            DashboardChecks::recheck(tile: CoreCardProvider::ID . ':nothing'), $jobsOf(StockAuditJob::NAME),
            str_contains($controller, 'DashboardChecks::recheck(tile: RequestScalar::string($this->input, \'tile\'))'), str_contains($controller, 'AlfaHelper::returnAddress(input: $this->input)'),
        ],
        [$first?->id, true, true, 1, 1, null, 1, true, true],
    );

    // ── DF16 ──────────────────────────────────────────────────────────────────
    echo "DF16 Update all\n";
    $sources = DashboardChecks::sources();
    // Each check's runs waiting or running, under the job's owner: core's, or a plugin's for a plugin's tile.
    $runsOf = static fn (): array => array_values(array_unique(array_map(static fn (StoredResult $source): int => $jobsOf($source::handler(), $source::owner()), $sources)));
    $update = DashboardChecks::updateAll();
    $check(
        'DF16 ★ every check the Dashboard reads is queued once: its figures and each tile\'s check',
        [$update['queued'], $update['failed'], $runsOf(), isset($sources[DashboardFiguresStore::class])],
        [\count($sources), 0, [1], true],
    );
    $again = DashboardChecks::updateAll();
    $check('DF16 ★ Update all again while they wait joins every one, doubling none', [$again['joined'], $runsOf()], [\count($sources), [1]]);
    $group = (new DashboardFiguresStore(db: $db))->update();
    $groupJobs = (array) ($group['jobs'] ?? []);
    $check('DF16 ★ the update is kept as one: its checks, none ended yet', [$group['total'] ?? null, $group['done'] ?? null], [\count($sources), 0]);
    $entries = (array) (CoreCardProvider::backgroundWork()['jobs'] ?? []);
    $listedAlone = array_filter($entries, static function (array $entry) use ($groupJobs): bool {
        foreach ($groupJobs as $id) {
            if (str_contains((string) ($entry['url'] ?? ''), 'job=' . $id)) {
                return true;
            }
        }

        return false;
    });
    $check(
        'DF16 ★ the background-work card says the update as one entry leading to the Dashboard, its checks not listed again',
        [$entries[0]['text'] ?? null, $entries[0]['url'] ?? null, \count($listedAlone)],
        [Text::sprintf('COM_ALFA_DASHCARD_RUNNER_UPDATE', 0, \count($sources)), Route::_(AttentionStrip::PAGE, false), 0],
    );
    $groupRows = $groupJobs === [] ? [] : ($db->setQuery("SELECT * FROM `{$p}alfa_tasks` WHERE id IN (" . implode(',', array_map('intval', $groupJobs)) . ')')->loadAssocList() ?: []);
    $check('DF16 ★ Background lists each of its checks, marked as part of the update', array_values(array_unique(array_column(TaskStaff::describe(rows: $groupRows)['rows'], 'part'))), [Text::_('COM_ALFA_TASKS_PART_OF_UPDATE')]);
    $check('DF16 ★ the open page\'s follow: no run ended yet', DashboardChecks::ended(jobs: $groupJobs), false);
    $db->setQuery("UPDATE `{$p}alfa_tasks` SET state = 'done', finished_at = UTC_TIMESTAMP() WHERE id = " . (int) end($groupJobs))->execute();
    $check('DF16 ★ one ended: the follow says so, and the update counts it', [DashboardChecks::ended(jobs: $groupJobs), (new DashboardFiguresStore(db: $db))->update()['done'] ?? null], [true, 1]);

    // ── DF17 ──────────────────────────────────────────────────────────────────
    echo "DF17 a plugin's tile, through the same API\n";
    $contributor = static function (CollectCardsEvent $event) use ($suiteResult, $suiteShows): void {
        if ($event->screen() !== CardRegistry::SCREEN_DASHBOARD) {
            return;
        }

        $event->attention('alfa.suitetile', 'found')->reads($suiteResult)->ordering(550)->shows($suiteShows);
        $event->attention('alfa.suitetile', 'fails')->reads($suiteResult)->ordering(560)->shows(static function (): void {
            throw new \RuntimeException('The suite\'s tile that fails.');
        });
    };
    $broken = static function (CollectCardsEvent $event): void {
        throw new \RuntimeException('The suite\'s contributor that fails.');
    };
    $dispatcher = $app->getDispatcher();
    $dispatcher->addListener(CollectCardsEvent::NAME, $contributor);
    $dispatcher->addListener(CollectCardsEvent::NAME, $broken);

    try {
        $rows = $stripRows();
        $keys = array_column($rows, 'tile');
        $at = array_search('alfa.suitetile:found', $keys, true);
        // Each tile's place as its contributor declared it: core's, this suite's (550, between core's 500 and 600), and
        // any other plugin's on the site (the Example plugin's, once DF18 has given it a result, is drawn too).
        $placeOf = [];

        foreach (CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD) as $tile) {
            $placeOf[$tile->key()] = $tile->place();
        }

        $places = array_map(static fn (string $key): int => $placeOf[$key] ?? -1, $keys);
        $sorted = $places;
        sort($sorted);
        $check(
            'DF17 ★ the plugin\'s tile is drawn in its place among core\'s, in core\'s shape: its when line and its own Check again',
            [
                $at !== false,
                $placeOf['alfa.suitetile:found'] ?? null,
                // The strip's order, named tile by tile when it is not the places' order.
                $places === $sorted ? true : array_map(static fn (string $key): string => $key . ' ' . ($placeOf[$key] ?? '?'), $keys),
                $at === false ? null : ($rows[$at]['when'] ?? null),
                str_contains((string) ($at === false ? '' : ($rows[$at]['action']['url'] ?? '')), 'tile=' . rawurlencode('alfa.suitetile:found')),
            ],
            [true, 550, true, Text::sprintf('COM_ALFA_STORED_CHECKED', StoredMoment::when(utc: $ago(60))), true],
        );
        $check('DF17 ★ a tile that fails and a contributor that fails are left out, the strip drawn without them', [\in_array('alfa.suitetile:fails', $keys, true), $rows !== []], [false, true]);
        $html = LayoutHelper::render('card.attention', ['title' => 'COM_ALFA_DASHCARD_ATTENTION', 'data' => ['rows' => $rows]], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
        $check('DF17 ★ the strip\'s balance counts the plugin\'s tile', str_contains($html, 'data-tiles="' . \count($rows) . '" data-columns="' . implode(' ', AttentionColumns::choices(tiles: \count($rows))) . '"'), true);
        $withPlugin = DashboardChecks::updateAll();
        $check('DF17 ★ Update all runs the plugin\'s tile\'s check too, once', [$withPlugin['failed'], $jobsOf(SuiteTileResult::handler())], [0, 1]);
    } finally {
        $dispatcher->removeListener(CollectCardsEvent::NAME, $contributor);
        $dispatcher->removeListener(CollectCardsEvent::NAME, $broken);
    }

    // ── DF18 ──────────────────────────────────────────────────────────────────
    echo "DF18 the Example plugin's tile\n";
    $exampleTile = AttentionStrip::find(tiles: CardRegistry::tiles(screen: CardRegistry::SCREEN_DASHBOARD), key: 'alfa.example:lowstock');

    if ($exampleTile === null) {
        echo "  skip  DF18: the Example plugin with its tile is not installed and enabled here\n";
    } else {
        $exampleResult = $exampleTile->result();
        $exampleUpdate = DashboardChecks::updateAll();
        $check(
            'DF18 ★ the Example plugin\'s tile reads its own result, and Update all runs its job as the plugin',
            [$exampleResult::owner(), $exampleUpdate['failed'], $jobsOf($exampleResult::handler(), 'alfa.example')],
            ['alfa.example', 0, 1],
        );
    }

    // ── DF19 ──────────────────────────────────────────────────────────────────
    echo "DF19 a check that waits for its start\n";
    // A check's status with its job: waiting for a start two minutes ahead, waiting while due, or running.
    $ahead = gmdate('Y-m-d H:i:s', time() + 120) . '.000';
    $due = gmdate('Y-m-d H:i:s', time() - 5) . '.000';
    $withJob = static fn (string $jobState, string $runAfter, int $percent = 0): array => [
        'state' => StoredResult::STATE_RUNNING,
        'summary' => ['finished_at' => $ago(600)],
        'stale_since' => $ago(300),
        'job' => ['id' => 9, 'label' => 'COM_ALFA_TASKS_HANDLER_ORDER_RECONCILIATION', 'heavy' => false, 'state' => $jobState, 'done' => 0, 'total' => 0,
            'percent' => $percent, 'error' => '', 'run_after' => $runAfter, 'started_at' => null, 'finished_at' => null, 'reportLines' => []],
        'failure' => '',
        'error' => '',
        'next_run_at' => null,
        'scheduled' => false,
    ];
    $waitingAhead = $withJob('pending', $ahead);
    $waitingDue = $withJob('pending', $due);
    $runningNow = $withJob('running', $due, 40);
    $check(
        'DF19 ★ a tile says when a waiting check starts, that a due one starts shortly, how far a running one is',
        [AttentionStrip::when(status: $waitingAhead), AttentionStrip::when(status: $waitingDue), AttentionStrip::when(status: $runningNow), StoredResult::startsAt(status: $waitingAhead), StoredResult::startsAt(status: $waitingDue)],
        [Text::sprintf('COM_ALFA_STORED_STATE_WAITING_AT', StoredMoment::date(utc: $ahead)), Text::_('COM_ALFA_STORED_STATE_WAITING'), Text::sprintf('COM_ALFA_STORED_STATE_RUNNING_PERCENT', 40), $ahead, null],
    );
    // The page's block, as the stock check page draws it for this Tools user: its words, its button and its follow.
    $block = static function (array $status): array {
        $html = LayoutHelper::render('stored.state', ['status' => $status, 'recheck' => 'index.php?option=com_alfa&task=inventoryaudit.recheck'], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
        preg_match('/data-starts-in="(\d+)"/', $html, $startsIn);

        return [
            'words' => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
            'startsIn' => (int) ($startsIn[1] ?? -1),
        ];
    };
    $pageAhead = $block($waitingAhead);
    $pageDue = $block($waitingDue);
    $check(
        'DF19 ★ the page says when a waiting check starts and follows it from then; a due one is said to wait to start and is followed at once',
        [
            str_contains($pageAhead['words'], Text::sprintf('COM_ALFA_STORED_STATE_QUEUED_AT', StoredMoment::date(utc: $ahead))),
            str_contains($pageAhead['words'], Text::sprintf('COM_ALFA_STORED_STATE_WAITING_AT', StoredMoment::date(utc: $ahead))),
            $pageAhead['startsIn'] > 110000 && $pageAhead['startsIn'] <= 122000,
            str_contains($pageDue['words'], Text::_('COM_ALFA_STORED_STATE_QUEUED')),
            $pageDue['startsIn'],
        ],
        [true, true, true, true, 0],
    );
    $check(
        'DF19 ★ the page offers a waiting check to start now (Check now), a due one Check again',
        [str_contains($pageAhead['words'], Text::_('COM_ALFA_STORED_CHECK_NOW')), str_contains($pageDue['words'], Text::_('COM_ALFA_STORED_CHECK_NOW')), str_contains($pageDue['words'], Text::_('COM_ALFA_STORED_RECHECK'))],
        [true, false, true],
    );

    // ── DF20 ──────────────────────────────────────────────────────────────────
    echo "DF20 the top line and a waiting check\n";
    $waitingLine = static function (array $waiting) use ($checkOf): array {
        $html = LayoutHelper::render('dashboard.checks', ['checks' => [$checkOf('Figures', StoredResult::STATE_COMPLETE, 120), ['label' => 'Reconciliation', 'status' => $waiting]]], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
        preg_match('/data-starts-in="(\d+)"/', $html, $startsIn);
        preg_match('/data-running="([^"]*)"/', $html, $running);

        return [trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), $running[1] ?? null, (int) ($startsIn[1] ?? -1)];
    };
    [$lineWords, $lineRuns, $lineStartsIn] = $waitingLine($waitingAhead);
    $check(
        'DF20 ★ a check waiting for its start is not counted as updating: the line keeps its moment, the changes since and Update all',
        $lineWords,
        Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_AS_OF', StoredMoment::when(utc: $ago(600))) . ' ' . Text::_('COM_ALFA_DASHBOARD_CHECKS_CHANGED') . ' · ' . Text::_('COM_ALFA_DASHBOARD_UPDATE_ALL'),
    );
    $check('DF20 ★ the page follows the waiting check from its start: its run named, data-starts-in a second after it', [$lineRuns, $lineStartsIn > 110000 && $lineStartsIn <= 122000], ['9', true]);
    $beyond = $withJob('pending', gmdate('Y-m-d H:i:s', time() + Runner::STAFF_REPEAT_CAP_SECONDS + 600) . '.000');
    [, $beyondRuns, $beyondStartsIn] = $waitingLine($beyond);
    $check('DF20 ★ one starting beyond the page\'s stretch is left to the next page load: no run named, no start to wait for', [$beyondRuns, $beyondStartsIn], ['', -1]);
    [$dueWords] = $waitingLine($waitingDue);
    $check('DF20 ★ a due one is counted as updating', $dueWords, Text::sprintf('COM_ALFA_DASHBOARD_CHECKS_RUNNING', 1, 2));

    // ── DF21 ──────────────────────────────────────────────────────────────────
    echo "DF21 the next start an open page waits for\n";
    // The queue's waiting starts, from none, and no reconciliation check waiting or running for a new ask to join:
    // only the suite's own, in the copy of the queue.
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND state = 'pending' AND run_after > UTC_TIMESTAMP(3)")->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND state IN ('pending', 'running') AND handler = " . $db->quote(ReconciliationJob::NAME))->execute();
    $check('DF21 ★ nothing waits: no start', Runner::startsIn(), null);
    $owedLater = ReconciliationStore::owe(minutes: 2);
    $inside = Runner::startsIn();
    $check('DF21 ★ a core check owed two minutes ahead starts within the stretch, in about 120 seconds', [$inside !== null && $inside >= 110 && $inside <= 120], [true]);
    $db->setQuery("UPDATE `{$p}alfa_tasks` SET run_after = UTC_TIMESTAMP(3) + INTERVAL " . (Runner::STAFF_REPEAT_CAP_SECONDS + 60) . ' SECOND WHERE id = ' . (int) $owedLater->id)->execute();
    $check('DF21 ★ past the stretch: no start a page waits for', Runner::startsIn(), null);
    $db->setQuery(
        "INSERT INTO `{$p}alfa_tasks` (type, owner, handler, scope_key, weight, priority, payload, run_after, max_failures, origin, created_by, created_at, updated_at)"
        . " VALUES ('job', 'alfa.suitenoplugin', 'suite.count', 'suite.count', " . $db->quote(JobPolicy::LIGHT) . ", 5, '{}', UTC_TIMESTAMP(3) + INTERVAL 60 SECOND, 3, 'cli', 0, UTC_TIMESTAMP(6), UTC_TIMESTAMP(3))",
    )->execute();
    $strayId = (int) $db->insertid();
    $check('DF21 ★ a job its extension cannot run (not installed, or disabled) is no start a page waits for', Runner::startsIn(), null);
    $check(
        'DF21 ★ the kick asks at once while work is due, a second after a start within the stretch, never when none',
        [Runner::kickDelayMs(remains: true, startsIn: 30), Runner::kickDelayMs(remains: false, startsIn: 120), Runner::kickDelayMs(remains: false, startsIn: 0), Runner::kickDelayMs(remains: false, startsIn: null)],
        [0, 121000, 1000, null],
    );
    $alfasync = (string) file_get_contents(JPATH_ROOT . '/plugins/system/alfasync/src/Extension/Alfasync.php');
    $runnerController = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Controller/RunnerController.php');
    $kickScript = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/admin/runner-kick.js');
    $check(
        'DF21 ★ a page loaded when nothing is due but a start comes asks at it; a tick that leaves nothing due says when the next start comes, and the page asks again then',
        [
            str_contains($alfasync, 'Runner::kickDelayMs(remains: $remains, startsIn: $remains ? null : Runner::startsIn())'),
            str_contains($alfasync, "'startInMs' => \$delay"),
            str_contains($alfasync, "'startsHeader' => RunnerTrigger::STARTS_HEADER"),
            str_contains($runnerController, 'RunnerTrigger::STARTS_HEADER'),
            str_contains($kickScript, 'options.startsHeader') && str_contains($kickScript, 'nextAt = Date.now() + startsIn'),
        ],
        [true, true, true, true, true],
    );

    // ── DF22 ──────────────────────────────────────────────────────────────────
    echo "DF22 the background-work words of a waiting job\n";
    $db->setQuery("UPDATE `{$p}alfa_tasks` SET run_after = UTC_TIMESTAMP(3) + INTERVAL 120 SECOND WHERE id = " . (int) $owedLater->id)->execute();
    $described = static function (int $id) use ($db, $p): array {
        $rows = TaskStaff::describe(rows: $db->setQuery("SELECT * FROM `{$p}alfa_tasks` WHERE id = " . $id)->loadAssocList() ?: [])['rows'];

        return [(string) ($rows[0]['progressText'] ?? ''), (string) ($rows[0]['waits'] ?? '')];
    };
    $laterRunAfter = (string) $db->setQuery("SELECT run_after FROM `{$p}alfa_tasks` WHERE id = " . (int) $owedLater->id)->loadResult();
    $check('DF22 ★ a job waiting for a start ahead says when it starts', $described((int) $owedLater->id), [Text::sprintf('COM_ALFA_STORED_STATE_WAITING_AT', StoredMoment::date(utc: $laterRunAfter)), '']);
    $db->setQuery("UPDATE `{$p}alfa_tasks` SET run_after = UTC_TIMESTAMP(3) - INTERVAL 5 SECOND WHERE id = " . (int) $owedLater->id)->execute();
    $check('DF22 ★ a due one says it waits, the progress shown once it starts', $described((int) $owedLater->id), [Text::_('COM_ALFA_TASKS_PROGRESS_WAITING'), '']);
    [$strayProgress, $strayWaits] = $described($strayId);
    $check('DF22 ★ one its extension cannot run promises no start, and says why it waits', [$strayProgress, $strayWaits !== ''], [Text::_('COM_ALFA_TASKS_PROGRESS_WAITING'), true]);
    $provider = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/Card/CoreCardProvider.php');
    $check('DF22 ★ the background-work card says why such a job waits, in place of its progress', str_contains($provider, "(string) (\$row['waits'] ?? '') !== '' ? \$row['waits'] : \$row['progressText']"), true);

    // ── DF23 ──────────────────────────────────────────────────────────────────
    echo "DF23 Check now on a waiting tile\n";
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id IN (" . (int) $owedLater->id . ', ' . $strayId . ')')->execute();
    $waitResult = new SuiteWaitResult(db: $db);
    $waitResult->store(summary: ['run' => 'suite', 'now' => $ago(600), 'finished_at' => $ago(600), 'sections' => ['found' => ['count' => 2]]], rowsBySection: []);
    $waitTile = (new AttentionTile(owner: 'alfa.suitetile', id: 'waits'))->reads($waitResult)->shows($suiteShows);
    $owed = SuiteWaitResult::owe(minutes: 10);
    $waitRow = (array) (AttentionStrip::rows(tiles: [$waitTile])['rows'][0] ?? []);
    $check(
        'DF23 ★ a tile whose check waits for its start offers Check now, the same action as Check again',
        [$waitRow['action']['label'] ?? null, str_contains((string) ($waitRow['action']['url'] ?? ''), 'task=dashboard.recheck&tile=' . rawurlencode('alfa.suitetile:waits'))],
        [Text::_('COM_ALFA_STORED_CHECK_NOW'), true],
    );
    // What the action does: the tile's result owed again (DashboardController::recheck()), joining the waiting job.
    $now = SuiteWaitResult::owe();
    TaskStaff::dueNow(id: $now->id);
    $dueAt = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE id = " . (int) $owed->id . " AND state = 'pending' AND run_after <= UTC_TIMESTAMP(3)")->loadResult();
    $check(
        'DF23 ★ Check now joins the waiting job and makes it due now: the same job, no second one',
        [$now->id, $now->joined, $dueAt, $jobsOf(SuiteWaitResult::handler())],
        [$owed->id, true, 1, 1],
    );
    $dueRow = (array) (AttentionStrip::rows(tiles: [$waitTile])['rows'][0] ?? []);
    $check('DF23 ★ the tile then says its check waits to be picked up, and offers nothing more', [$dueRow['when'] ?? null, $dueRow['action'] ?? null], [Text::_('COM_ALFA_STORED_STATE_WAITING'), []]);
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    ProcessSeam::unseal();
}

echo "census\n";
$check('every row the run reaches is as it was (second connection)', $census(), $before);
$counted = BackgroundTables::judge(before: $shopBefore, after: $shopCensus(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'census');
$check('every table holds exactly the rows it held (' . \count($shopBefore) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('no shop row was changed and nothing was written outside this process\'s copies: the runner\'s, the catalogue\'s and the inventory\'s', ProcessSeam::untouched(), []);

echo "\ndashboard figures: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

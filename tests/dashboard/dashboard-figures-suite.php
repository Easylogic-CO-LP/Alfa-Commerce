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
 *   DF9  ★ a stored line says its moment plainly: how long ago in whole minutes, hours or days, then when in the short
 *        date format, never Joomla's relative sentence with its full stop; the Dashboard's figures line reads "The
 *        figures were updated 1 minute ago (30/11, 12:39) · Refresh now";
 *   DF10 ★ every attention tile has one shape: the Stock tile of nine kinds is its figure, one sentence (where the
 *        check stands), the three largest kinds and "and 6 more", then its foot, Check again first and its link last
 *        with the arrow every tile's link has; the strip renders no tile wider than another, and every tile's link last;
 *   DF11 ★ the strip's columns are the most that fit its width at a tile's least width (16.25rem and the gaps), chosen
 *        among the counts that keep the rows balanced for its number of tiles (one or two, every count that fills all
 *        rows, half the number rounded up, all of them), for any number: the layout gives the counts, the stylesheet
 *        has one rule a column count; read for 1 to 20 tiles at widths from a phone's to the widest screen's; one
 *        column keeps natural heights, two and up equal ones; nothing spans a row; the minified copy in step;
 *   DF12 ★ counts are grouped as the reader's language groups numbers, on a tile's figure and inside its lines
 *        (6,382 in English, 6.382 in Greek where the shop has the Greek pack);
 *   DF13 ★ a stored check that runs after the figures shows on its tile at once: the strip is read live, never from the
 *        Dashboard's cache, which turns with the figures alone.
 *
 * Everything runs inside one transaction that is rolled back; a census of the rows the run reaches is taken before
 * and after on a second connection: the figures' kept rows and marks and their jobs, counted by their names, since the
 * runner writes the rest of those tables meanwhile (harness BackgroundTables), and the stock command the suite
 * journals. An arm that throws is a failure, and the census still runs.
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

use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Card\DashboardSurface;
use Alfa\Component\Alfa\Administrator\Service\Card\AttentionColumns;
use Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityReader;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFigures;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredMoment;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\DashboardFiguresJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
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

$superGroups = array_values(array_filter(
    array_map('intval', $db->setQuery("SELECT id FROM `{$p}usergroups`")->loadColumn() ?: []),
    static fn (int $groupId): bool => (bool) Access::checkGroup($groupId, 'core.admin'),
));
$superId = $superGroups === [] ? 0 : (int) $db->setQuery(
    "SELECT m.user_id FROM `{$p}user_usergroup_map` m JOIN `{$p}users` u ON u.id = m.user_id
      WHERE u.block = 0 AND m.group_id IN (" . implode(',', $superGroups) . ') ORDER BY m.user_id',
    0,
    1,
)->loadResult();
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

$config = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($config->get('dbtype'), [
    'host' => $config->get('host'), 'user' => $config->get('user'), 'password' => $config->get('password'),
    'database' => $config->get('db'), 'prefix' => $p,
]);
// The rows the run reaches, by their names: the tables hold the runner's other work too.
$reached = [
    'the figures\' kept rows and marks' => "SELECT COUNT(*) FROM `#__alfa_meta` WHERE name LIKE 'dashboard\\_figures.%'",
    'their jobs' => 'SELECT COUNT(*) FROM `#__alfa_tasks` WHERE handler = ' . $oracle->quote(DashboardFiguresJob::NAME),
    'the stock command the suite journals' => "SELECT COUNT(*) FROM `#__alfa_inventory_operations` WHERE operation_id LIKE 'suite-%' AND command = 'suite'",
];
$census = static function () use ($oracle, $reached): array {
    $counts = [];

    foreach ($reached as $what => $sql) {
        $counts[$what] = (int) $oracle->setQuery($sql)->loadResult();
    }

    return $counts;
};
$before = $census();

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

$db->transactionStart();

try {
    $store = new DashboardFiguresStore(db: $db);
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'dashboard\\_figures.%'")->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE type = 'job' AND owner = 'com_alfa' AND handler = " . $db->quote(DashboardFiguresJob::NAME))->execute();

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
    $attention = (array) ($card('attentionCard')['rows'] ?? []);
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
    $db->setQuery(
        "INSERT INTO `{$p}alfa_inventory_operations` (operation_id, command, source_type, source_id, status, created, created_by) VALUES ("
        . $db->quote('suite-' . bin2hex(random_bytes(8))) . ", 'suite', 'suite', 0, 'completed', " . $db->quote(gmdate('Y-m-d H:i:s')) . ', 0)',
    )->execute();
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
    $figuresLine = LayoutHelper::render('stored.state', [
        'status' => ['state' => StoredResult::STATE_COMPLETE, 'summary' => ['finished_at' => $ago(60)], 'stale_since' => null, 'job' => null, 'failure' => '', 'scheduled' => false],
        'recheck' => 'index.php?option=com_alfa&task=dashboard.refreshFigures',
        'compact' => true,
        'follow' => false,
        'words' => ['never' => 'COM_ALFA_DASHBOARD_FIGURES_NEVER', 'running' => 'COM_ALFA_DASHBOARD_FIGURES_RUNNING', 'complete' => 'COM_ALFA_DASHBOARD_FIGURES_AS_OF', 'stale' => 'COM_ALFA_DASHBOARD_FIGURES_STALE', 'recheck' => 'COM_ALFA_DASHBOARD_FIGURES_REFRESH'],
    ], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
    $said = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($figuresLine), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $check('DF9 ★ the figures line says plainly what it is, then Refresh now', $said, Text::sprintf('COM_ALFA_DASHBOARD_FIGURES_AS_OF', StoredMoment::when(utc: $ago(60))) . ' · ' . Text::_('COM_ALFA_DASHBOARD_FIGURES_REFRESH'));

    // ── DF10 ──────────────────────────────────────────────────────────────────
    echo "DF10 every attention tile has one shape\n";
    // A kept stock check of nine kinds, inside the transaction: its tile on the strip as the provider builds it.
    $kinds = \array_slice(InventoryIntegrityReader::CATEGORIES, 0, 9);
    $kindCounts = array_combine($kinds, [5, 6382, 12, 3, 40, 1, 2, 7, 9]);
    $stockStore = new StockAuditStore(db: $db);
    $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name LIKE 'stock\\_audit.%'")->execute();
    $stockStore->store(summary: ['run' => 'suite', 'now' => $ago(600), 'finished_at' => $ago(540), 'version' => PHP_INT_MAX, 'sections' => array_map(static fn (int $count): array => ['count' => $count], $kindCounts)], rowsBySection: []);
    $strip = (array) ($card('attentionCard')['rows'] ?? []);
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
    $check('DF10 ★ the Stock tile: its figure and one sentence, where the check stands', [$stockTile['value'] ?? null, $stockTile['text'] ?? null], [StatsCards::count(array_sum($kindCounts)), Text::sprintf('COM_ALFA_STORED_CHECKED', StoredMoment::when(utc: $ago(540)))]);
    $check(
        'DF10 ★ the three largest kinds, then "and 6 more" to the page; Check again its secondary action',
        [\count($lineTexts), array_map(static fn (string $text): bool => true, \array_slice($lineTexts, 0, 3)), str_starts_with((string) ($lineTexts[0] ?? ''), $categoryOf((string) array_key_first($largest))), $lineTexts[3] ?? null, (string) ($stockTile['action']['label'] ?? '')],
        [CoreCardProvider::TILE_LINES + 1, [true, true, true], true, Text::plural('COM_ALFA_DASHCARD_ATTENTION_LINES_MORE', 6), Text::_('COM_ALFA_STORED_RECHECK')],
    );
    $stripHtml = LayoutHelper::render('card.attention', ['title' => 'COM_ALFA_DASHCARD_ATTENTION', 'data' => ['rows' => $strip]], JPATH_COMPONENT_ADMINISTRATOR . '/layouts');
    $withAction = \count(array_filter($strip, static fn (array $row): bool => (string) ($row['action']['url'] ?? '') !== ''));
    $check(
        'DF10 ★ every tile its kind, a figure and one foot; none wider than another; a form for each secondary action; the strip carries its count',
        [substr_count($stripHtml, 'class="attention-tile"'), substr_count($stripHtml, 'class="attention-figure"'), substr_count($stripHtml, 'class="attention-foot"'), substr_count($stripHtml, 'attention-tile-wide'), substr_count($stripHtml, '<form'), str_contains($stripHtml, 'data-tiles="' . \count($strip) . '" data-columns="' . implode(' ', AttentionColumns::choices(tiles: \count($strip))) . '"')],
        [\count($strip), \count($strip), \count($strip), 0, $withAction, true],
    );
    // In each foot, the secondary action first and the link last.
    $feet = array_slice(explode('class="attention-foot"', $stripHtml), 1);
    $lastIsLink = array_map(static function (string $foot): bool {
        $foot = substr($foot, 0, (int) strpos($foot, '</div>'));
        $form = strpos($foot, '<form');

        return $form === false || $form < (int) strrpos($foot, 'attention-go');
    }, $feet);
    $check('DF10 ★ every foot: the secondary action first, the link with its arrow last', array_unique($lastIsLink), [true]);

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
    preg_match_all('/@container \(min-width: ([\d.]+)rem\) \{\s*:where\(#alfa-app\) \.attention\[data-columns~="(\d+)"\] \{\s*grid-template-columns: repeat\((\d+), minmax\(0, 1fr\)\);/', $css, $rules, PREG_SET_ORDER);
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
    $base = substr($css, (int) strpos($css, ':where(#alfa-app) .attention {'), 200);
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
    // reads it): the Stock tile's sentence.
    $scope = 'suite.' . bin2hex(random_bytes(4));
    $stockSentence = static function () use ($scope): ?string {
        foreach (CardRegistry::forSurface(CardRegistry::SCREEN_DASHBOARD, DashboardSurface::Top, $scope) as $topCard) {
            foreach ((array) ($topCard['data']['rows'] ?? []) as $row) {
                if (($row['kind'] ?? '') === Text::_('COM_ALFA_DASHCARD_ATTENTION_KIND_STOCK')) {
                    return (string) ($row['text'] ?? '');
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
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    $db->transactionRollback();
}

echo "census\n";
$check('every row the run reaches is as it was (second connection)', $census(), $before);

echo "\ndashboard figures: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

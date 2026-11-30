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
 *   DF8  ★ Refresh twice queues one job.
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

use Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFigures;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardPeriod;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardStatsService;
use Alfa\Component\Alfa\Administrator\Service\Stats\StatsCards;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\DashboardFiguresJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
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
} catch (\Throwable $e) {
    $check('the arms ran to their end', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no error');
} finally {
    $db->transactionRollback();
}

echo "census\n";
$check('every row the run reaches is as it was (second connection)', $census(), $before);

echo "\ndashboard figures: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

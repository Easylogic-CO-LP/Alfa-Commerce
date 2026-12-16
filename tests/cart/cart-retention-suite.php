<?php

/**
 * CART RETENTION IS THE SHOP'S OWN BACKGROUND WORK: A DAILY JOB WALKS THE EXPIRED CARTS IN BITES WITH THE EXISTING
 * WINDOWS, AND THE CARTS SCREEN'S PURGE ASKS FOR IT NOW.
 *
 *   CR1  ★ the job is core's, under its name, light, once a day, after the shop's correctness work, labelled;
 *   CR2  ★ run in bites of two in this process, it deletes every cart past its window (empty ones after 7 days, ones
 *        with items after 90) and none inside it; no total cuts the walk: more expired carts than one bite holds all
 *        go in one run; its result says what it deleted, left and examined, and the Background screen words it;
 *   CR3  ★ a cart a shopper touches while the run is on is left alone and never offered again in the same run: the
 *        walk goes on after the last cart of each bite;
 *   CR4  ★ the count of expired carts is the carts a walk with no bound finds;
 *   CR5  the Carts screen's Purge queues the job (no request deletes carts), and the bound of 200 a request is gone.
 *
 * Disposable carts of this run's own, past and inside their windows, in this process's copies of the cart tables
 * (harness ProcessSeam), which hold the shop's carts too: the run deletes expired carts of the shop's only there. The
 * process is sealed while the job runs: a statement that would write a table it holds no copy of is refused before it
 * runs, so no table of the shop's is written or locked, not for a moment. untouched() finds no row of the shop's
 * changed and nothing written outside the copies; every table's row count is taken before and after on a second
 * connection, but the tables the shop writes on its own meanwhile (harness BackgroundTables). The shop purges its own
 * carts meanwhile, so in the queue among those a job of the run's is told from the shop's by what names it (harness
 * RunnerRows): none is there.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/cart-retention-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RunnerRows.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRetention;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CartRetentionJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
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

\define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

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
$oracle = BackgroundTables::second();
// Every table's row count but those the shop writes on its own meanwhile (BackgroundTables).
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();

/** A disposable cart, quiet since that many days ago. */
$cart = static function (int $daysQuiet) use ($db, $p): int {
    $moment = gmdate('Y-m-d H:i:s', time() - $daysQuiet * 86400);
    $db->setQuery(
        "INSERT INTO `{$p}alfa_cart` (id_payment, id_shipment, id_user_info_delivery, id_user_info_invoice, id_currency, id_customer, added, updated, recognize_key, source)"
        . ' VALUES (0, 0, 0, 0, 0, 0, ' . $db->quote($moment) . ', ' . $db->quote($moment) . ', ' . $db->quote(hash('sha256', 'cart-retention-suite-' . bin2hex(random_bytes(8)))) . ", 'storefront')",
    )->execute();

    return (int) $db->insertid();
};
$exists = static fn (array $ids): array => $ids === [] ? [] : array_map('intval', $db->setQuery(
    "SELECT id FROM `{$p}alfa_cart` WHERE id IN (" . implode(',', $ids) . ') ORDER BY id',
)->loadColumn() ?: []);

// ── CR1 ──────────────────────────────────────────────────────────────────────
echo "CR1 the job\n";
$policy = Runner::handler(name: CartRetentionJob::NAME)?->policy();
$check('CR1 ★ the handler is core\'s, under its name, declared', [Runner::handler(name: CartRetentionJob::NAME) instanceof CartRetentionJob, \in_array(CartRetentionJob::NAME, Runner::coreHandlerNames(), true)], [true, true]);
$check('CR1 ★ light, once a day, after the correctness work, labelled', [$policy?->weight, $policy?->everyMinutes, $policy?->priority, $policy?->label], [JobPolicy::LIGHT, 1440, 1, 'COM_ALFA_TASKS_HANDLER_CART_RETENTION']);
$check('CR1 the windows are the existing ones', (new CartRetention())->windows(), ['empty' => CartRetention::EMPTY_RETENTION_DAYS, 'lines' => CartRetention::LINES_RETENTION_DAYS, 'floor' => CartRetention::MINIMUM_RETENTION_DAYS]);

// The carts, their lines, their lines' choices and their codes, in this process's copies, outside a transaction: the
// job's purge deletes from each (ProcessSeam).
// The details visitors typed are the shop's own rows, which no copy holds and the seal keeps: no cart of the copies
// names one, and the seam's queue holds no earlier run, so this run looks for none left behind. What becomes of them
// is cart/guest-details-suite.php's.
ProcessSeam::engage($db, 'alfa_cart', 'alfa_cart_items', 'alfa_cart_item_fields', 'alfa_cart_coupons');
$db->setQuery("UPDATE `{$p}alfa_cart` SET id_user_info_delivery = 0, id_user_info_invoice = 0")->execute();
ProcessSeam::seal();
// The queue, the bells and the facts, which the shop writes too: the run's rows told from the shop's (RunnerRows).
$runner = RunnerRows::open(shop: $oracle, copies: $db);
// A Super User, the run's own (OwnShop), in this process's copies: a job the run queues names it.
$app->loadIdentity(new User(OwnShop::superUser($db, 'cart-retention')));

try {
    // ── CR2, CR3, CR4 ─────────────────────────────────────────────────────────
    echo "CR2 a run deletes every expired cart, CR3 a cart in use stays, CR4 the count\n";
    $expired = [];

    for ($n = 0; $n < 5; $n++) {
        $expired[] = $cart(CartRetention::EMPTY_RETENTION_DAYS + 3);
    }

    $kept = [$cart(1), $cart(CartRetention::EMPTY_RETENTION_DAYS - 2)];
    $touched = $cart(CartRetention::EMPTY_RETENTION_DAYS + 3);
    $retention = new CartRetention();
    $now = gmdate('Y-m-d H:i:s');
    $repository = new CartRepository($db);
    $count = $repository->countExpiredCarts(emptyBefore: $retention->emptyExpiredBefore($now), linesBefore: $retention->linesExpiredBefore($now));
    $all = $repository->findExpiredCartIds($retention->emptyExpiredBefore($now), $retention->linesExpiredBefore($now), PHP_INT_MAX);
    $check('CR4 ★ the count is the carts an unbounded walk finds', $count, \count($all));

    $job = new CartRetentionJob();
    $run = new JobRun(id: 0, handler: CartRetentionJob::NAME, scopeKey: CartRetentionJob::NAME, payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
    $chunks = 0;

    do {
        // The touched cart comes back to life before its bite reaches it: a shopper adds to it.
        if ($chunks === 1) {
            $db->setQuery("UPDATE `{$p}alfa_cart` SET updated = UTC_TIMESTAMP() WHERE id = " . $touched)->execute();
        }

        $chunk = $job->chunk($run, 2);
        $chunks++;
        $run = $run->at(checkpoint: $chunk->checkpoint, doneUnits: $run->doneUnits + $chunk->units, totalUnits: $run->totalUnits);
    } while (!$chunk->finished && $chunks < 1000000);

    $result = json_decode((string) $chunk->result, true);
    $check('CR2 ★ every expired cart of the run is gone, in more than one bite', [$exists($expired), $chunks > 1], [[], true]);
    $check('CR2 ★ the carts inside their window stay', $exists($kept), $kept);
    $check('CR3 ★ the cart touched meanwhile stays', $exists([$touched]), [$touched]);
    $check('CR2 ★ the result counts every expired cart the walk met', [(int) ($result['purged'] ?? -1) + (int) ($result['skipped'] ?? 0) >= \count($expired), (int) ($result['examined'] ?? 0) <= \count($all), \is_array($result['windows'] ?? null)], [true, true, true]);
    $report = CartRetentionJob::reportOf(row: ['result' => (string) $chunk->result]);
    $check('CR2 the Background screen words it', Text::sprintf('COM_ALFA_TASKS_CART_RETENTION_REPORT', $report['purged'], $report['skipped'], $report['examined'], CartRetention::EMPTY_RETENTION_DAYS, CartRetention::LINES_RETENTION_DAYS, $report['details']) !== 'COM_ALFA_TASKS_CART_RETENTION_REPORT', true);

    $jobs = static fn (): array => $db->setQuery("SELECT handler FROM `{$p}alfa_tasks` ORDER BY id")->loadColumn() ?: [];
    $ranQueued = $jobs();
    CartRetentionJob::enqueue();
    $runner->note();
    $check('CR5 ★ a run queues no work of its own; what Purge calls queues one job, the retention\'s', [$ranQueued, $jobs()], [[], [CartRetentionJob::NAME]]);
} finally {
    ProcessSeam::unseal();
}

// ── CR5 ──────────────────────────────────────────────────────────────────────
echo "CR5 the Carts screen\n";
$controller = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Controller/CartsController.php');
$check('CR5 ★ Purge queues the job and deletes nothing itself', [str_contains($controller, 'CartRetentionJob::enqueue()'), str_contains($controller, 'new CartPurge('), str_contains($controller, 'PURGE_LIMIT')], [true, false, false]);
$staff = (string) file_get_contents(JPATH_COMPONENT_ADMINISTRATOR . '/src/Service/Task/TaskStaff.php');
$check('CR5 the Background screen reads the job\'s report', str_contains($staff, 'CartRetentionJob::reportOf(row: $row)'), true);
unset($staff, $controller);

echo "census\n";
$check('no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'census');
$check('every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('the run\'s rows are found where they are, in its copies of these tables, by the read of the shop\'s below', $runner->found(), ['alfa_tasks']);
$check('★ no row of the run\'s is in the shop\'s queue, its bells or its facts, which the shop writes too', $runner->left(arm: 'census'), []);

echo "\ncart retention: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

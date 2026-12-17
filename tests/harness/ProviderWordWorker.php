<?php

/**
 * A second actor for provider-word-race-suite (round 8d): a CLI process of its own, with its own database connection,
 * that boots the site and delivers one provider word per line it reads on STDIN, answering one JSON line per word on
 * STDOUT. Never run by the gate runner; started by the suite with proc_open().
 *
 * Each line is a JSON object: 'op' and its arguments, and optionally 'at' (a unix time with microseconds: the word
 * starts no earlier, so words queue behind a lock holder in a known order). Operations:
 *   word      entry (settle|hold|release|moved|record), row, payment, amount|null, provider|null, key|null, final:
 *             the provider word, exactly as the suite delivers it in its own process (the stub gateway's plugin name)
 *   holdorder order, seconds: holds the order's row lock (SELECT ... FOR UPDATE) that long, then commits; answers
 *             {phase: held} once it holds it
 *   holdlog   seconds: holds a READ lock on the order activity log that long (writes to it wait, reads go on: a row
 *             written before its mark would be seen without it); answers {phase: held} once it holds it
 *   exit
 * The answer: {op, outcome, refund_id, reason, t0, t1, error}. Nothing is printed but the answers. A worker that cannot
 * start answers {ready: false, error} instead of {ready: true}, so its suite says why.
 *
 * usage (site root): php administrator/components/com_alfa/tests/harness/ProviderWordWorker.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

// A start that fails is said on the line the suite waits for: an exception below is caught, a fatal error is read here.
$started = false;
$notStarted = static function (string $why): void {
    echo json_encode(['ready' => false, 'error' => $why], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    fflush(STDOUT);
};
register_shutdown_function(static function () use (&$started, $notStarted): void {
    $last = error_get_last();

    if (!$started && $last !== null && ($last['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)) !== 0) {
        $notStarted($last['message'] . ' (' . basename($last['file']) . ':' . $last['line'] . ')');
    }
});

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
// On the tables of the run that started this process, if one did (IsolatedRun), before anything reads the database.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
IsolatedRun::adopt();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DebugMonitorOff.php';
\DebugMonitorOff::apply();
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

try {
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(Session::class, 'session.cli')
        ->alias(SessionInterface::class, 'session.cli');

    $app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
    Factory::$application = $app;
    $app->loadLanguage();
    $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
    $app->createExtensionNamespaceMap();
    $app->loadDocument();

    \defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
    \defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
    \defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

    Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

    $app->loadIdentity(new User(0));
    $db = $container->get('DatabaseDriver');

    // The suite's copies of shop tables, its stub gateway's #__extensions row among them, held on this connection
    // too, so Joomla lists the stub as an installed, enabled plugin here as in the suite. Nothing when it holds none.
    ProcessSeam::adopt($db);

    /** The suite's stub gateway as this process knows it: the same element, listing nothing of its own. */
    final class P262WorkerStubGateway extends PaymentsPlugin
    {
        public function unbookedProviderRefunds(int $paymentId): array
        {
            return [];
        }

        public function onOrderProcessView($event): void
        {
        }

        public function onOrderCompleteView($event): void
        {
        }

        public function onCartView($event): void
        {
        }

        public function onItemView($event): void
        {
        }
    }

    $stub = new P262WorkerStubGateway(['name' => 'p262stub', 'type' => 'alfa-payments', 'params' => '{}']);
    $stub->setApplication($app);
    ExtensionHelper::$extensions[PluginInterface::class]['p262stub:alfa-payments'] = $stub;
    $db->setQuery('SET SESSION innodb_lock_wait_timeout = 20')->execute();
} catch (\Throwable $e) {
    $notStarted($e::class . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');

    exit(1);
}

$answer = static function (array $out): void {
    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    fflush(STDOUT);
};

$started = true;
echo json_encode(['ready' => true, 'seam' => ProcessSeam::adoption(), 'isolated' => IsolatedRun::adoption()]), "\n";
fflush(STDOUT);

while (($line = fgets(STDIN)) !== false) {
    $in = json_decode(trim($line), true);

    if (!\is_array($in) || ($in['op'] ?? '') === 'exit') {
        break;
    }

    if (isset($in['at'])) {
        $wait = (float) $in['at'] - microtime(true);

        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
    }

    $out = ['op' => $in['op'], 'outcome' => '', 'refund_id' => 0, 'reason' => '', 't0' => microtime(true), 't1' => 0.0, 'error' => ''];

    try {
        if ($in['op'] === 'holdorder') {
            $db->transactionStart();
            $db->setQuery('SELECT id FROM #__alfa_orders WHERE id = ' . (int) $in['order'] . ' FOR UPDATE')->loadResult();
            $answer($out + ['phase' => 'held']);
            usleep((int) (((float) ($in['seconds'] ?? 0)) * 1e6));
            $db->transactionCommit();
            $out['outcome'] = 'released';
        } elseif ($in['op'] === 'holdlog') {
            $db->setQuery('LOCK TABLES ' . $db->quoteName('#__alfa_order_activity_log') . ' READ')->execute();
            $answer($out + ['phase' => 'held']);
            usleep((int) (((float) ($in['seconds'] ?? 0)) * 1e6));
            $db->setQuery('UNLOCK TABLES')->execute();
            $out['outcome'] = 'released';
        } elseif ($in['op'] === 'word') {
            $paymentId = (int) $in['payment'];
            $orderId = (int) $db->setQuery('SELECT id_order FROM #__alfa_order_payments WHERE id = ' . $paymentId)->loadResult();
            $money = static fn (?string $amount): ?Money => $amount === null ? null : Money::of($amount, OrderCurrency::of(orderId: $orderId));
            $plugin = ['plugin' => 'p262stub'];
            $row = (int) $in['row'];
            $provider = isset($in['provider']) ? (string) $in['provider'] : null;
            $r = match ((string) $in['entry']) {
                'settle' => PaymentLedger::settleRefund(reservationId: $row, amount: $money((string) $in['amount']), providerRefundId: $provider, options: ['final' => (bool) ($in['final'] ?? false)] + $plugin),
                'hold' => PaymentLedger::holdRefund(reservationId: $row, providerRefundId: $provider, amount: $money($in['amount'] ?? null), options: $plugin),
                'release' => PaymentLedger::releaseRefund(reservationId: $row, reason: 'p262 race: the provider reports it failed', options: $plugin + ($provider !== null ? ['provider_refund_id' => $provider] : [])),
                'moved' => PaymentLedger::refundPayment($paymentId, $money((string) $in['amount']), ['gateway_moved' => true] + $plugin + array_filter(['transaction_id' => $provider, 'request_key' => isset($in['key']) ? (string) $in['key'] : null], static fn ($v): bool => $v !== null)),
                'record' => PaymentLedger::recordReportedRefund($paymentId, PaymentLedger::REPORT_RESERVATION_PREFIX . $row),
            };
            $out['outcome'] = (string) $r['outcome'];
            $out['refund_id'] = (int) ($r['refund_id'] ?? 0);
            $out['reason'] = (string) ($r['reason'] ?? '');
        } else {
            $out['error'] = 'unknown op';
        }
    } catch (\Throwable $e) {
        $out['error'] = \get_class($e) . ': ' . $e->getMessage();
    }

    $out['t1'] = microtime(true);
    $answer($out);
}

<?php

/**
 * A second actor for refund-start-reservation-suite: a CLI process of its own, with its own database
 * connection, that boots the site and runs one money operation per line it reads on STDIN, answering one
 * JSON line per operation on STDOUT. Never run by the gate runner; started by the suite with proc_open().
 *
 * Each line is a JSON object: 'op' and its arguments, and optionally 'at' (a unix time with microseconds:
 * the operation starts no earlier, so two workers can be started together) and 'sleep' (seconds to wait
 * after the operation's first step, the provider's latency, holding nothing). Operations:
 *   reserve   payment, amount|null, then (settle|hold|release|none), provider, sleep: PaymentLedger::reserveRefund(),
 *             then after the sleep the outcome given (the gateway's flow, reserve -> provider -> outcome)
 *   oldflow   payment, amount, provider, sleep: a gateway that does NOT reserve (the 2.0 flow): it reads
 *             refundStartRefusal() and refundableNow(), waits for its provider, then books with gateway_moved
 *   refund    payment, amount|null: PaymentLedger::refundPayment() with no gateway_moved (Standard, REST, credit)
 *   moved     payment, amount, provider|null, request_key|null: PaymentLedger::refundPayment() with gateway_moved (a
 *             gateway booking money its provider moved, under a request key when given)
 *   typed     order, amount, method: a refund typed in the order's payment form (OrderModel::saveOrderPayment())
 *   revive    row, order: a failed refund brought back through PaymentLedger::update()
 *   settle    row, amount, provider|null, final: PaymentLedger::settleRefund() of a reservation
 *   update    row, order, status: a staff status change through PaymentLedger::update()
 *   holdorder order, seconds: holds the order's row lock (SELECT ... FOR UPDATE) that long, then commits; answers
 *             {phase: held} once it holds it
 *   count     table: the rows of a table named in full, its prefix with it (isolated-run-suite [IR5]: the shop's own,
 *             which the guard of the run this process is on refuses)
 *   mail      subject: a message to test@easylogic.gr through the container's mailer, as the product sends one
 *             (isolated-run-suite [IR5]: the run's processes reach no mailer): answers its outcome, sent or why not
 *   notices   keys, prefixes: each key's notification, and each one whose key begins with a prefix
 *             (NotificationHelper::keys()), as it stands in this process's copies of the bells and the queue
 *             (JournalNotices::row(), null for none), which the suite never reads: answers {rows: {key: row|null}}
 *   exit
 * The answer: {op, outcome, reason, id, t0, t1, error}. Nothing is printed but the answers.
 *
 * usage (site root): php administrator/components/com_alfa/tests/harness/RefundStartWorker.php <super user id>
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/JournalNotices.php';
\DebugMonitorOff::apply();

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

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

$superId = (int) ($argv[1] ?? 0);
$app->loadIdentity(new User(0));
$db = $container->get('DatabaseDriver');
$db->setQuery('SET SESSION innodb_lock_wait_timeout = 20')->execute();

// The suite's copies of shop tables (the payment method and the order status of its own, a stub plugin row), held on
// this connection too, so this process reads the method and status the suite's orders name. Nothing when it holds none.
ProcessSeam::adopt($db);

$money = static function ($amount, int $paymentId) use ($db): ?Money {
    if ($amount === null) {
        return null;
    }

    $orderId = (int) $db->setQuery('SELECT id_order FROM #__alfa_order_payments WHERE id = ' . $paymentId)->loadResult();

    return Money::of((string) $amount, \Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency::of(orderId: $orderId));
};

$answer = static function (array $out): void {
    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    fflush(STDOUT);
};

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

    $out = ['op' => $in['op'], 'outcome' => '', 'reason' => '', 'id' => 0, 't0' => microtime(true), 't1' => 0.0, 'error' => ''];

    try {
        switch ($in['op']) {
            case 'reserve':
                $paymentId = (int) $in['payment'];
                $r = PaymentLedger::reserveRefund(paymentId: $paymentId, amount: $money($in['amount'] ?? null, $paymentId));
                $out['outcome'] = $r['outcome'];
                $out['reason'] = $r['reason'];
                $out['id'] = $r['reservation'];
                $out['amount'] = $r['amount'] === null ? null : $r['amount']->getAmount();

                if ($r['outcome'] !== PaymentLedger::OUTCOME_RESERVED) {
                    break;
                }

                // The provider's latency: nothing is held.
                $answer($out + ['phase' => 'reserved']);
                usleep((int) (((float) ($in['sleep'] ?? 0)) * 1e6));
                $then = (string) ($in['then'] ?? 'none');
                $figure = Money::of((string) $r['amount']->getAmount(), $r['amount']->getCurrency());
                $result = match ($then) {
                    'settle' => PaymentLedger::settleRefund(reservationId: $r['reservation'], amount: $figure, providerRefundId: (string) $in['provider'], options: ['final' => true]),
                    'hold' => PaymentLedger::holdRefund(reservationId: $r['reservation'], providerRefundId: (string) $in['provider']),
                    'release' => PaymentLedger::releaseRefund(reservationId: $r['reservation'], reason: 'the provider declined it'),
                    default => ['outcome' => 'none', 'reason' => ''],
                };
                $out['then'] = $then;
                $out['thenOutcome'] = $result['outcome'];
                $out['thenReason'] = $result['reason'];

                break;

            case 'oldflow':
                $paymentId = (int) $in['payment'];
                $orderId = (int) $db->setQuery('SELECT id_order FROM #__alfa_order_payments WHERE id = ' . $paymentId)->loadResult();
                $figure = $money($in['amount'], $paymentId);
                $refusal = PaymentLedger::refundStartRefusal(orderId: $orderId);
                $fits = $refusal === null && !$figure->greaterThan(PaymentLedger::refundableNow(orderId: $orderId));
                $answer($out + ['phase' => 'checked', 'fits' => $fits]);

                if (!$fits) {
                    $out['outcome'] = 'refused-before';

                    break;
                }

                usleep((int) (((float) ($in['sleep'] ?? 0)) * 1e6));
                $r = PaymentLedger::refundPayment($paymentId, $figure, ['gateway_moved' => true, 'transaction_id' => (string) $in['provider']]);
                $out['outcome'] = $r['outcome'];
                $out['reason'] = $r['reason'];
                $out['id'] = (int) $r['refund_id'];

                break;

            case 'refund':
                $paymentId = (int) $in['payment'];
                $r = PaymentLedger::refundPayment($paymentId, $money($in['amount'] ?? null, $paymentId), ['reason' => 'refund-start-reservation worker']);
                $out['outcome'] = $r['outcome'];
                $out['reason'] = $r['reason'];
                $out['id'] = (int) $r['refund_id'];

                break;

            case 'moved':
                $paymentId = (int) $in['payment'];
                $r = PaymentLedger::refundPayment($paymentId, $money($in['amount'] ?? null, $paymentId), array_filter([
                    'gateway_moved' => true,
                    'transaction_id' => isset($in['provider']) ? (string) $in['provider'] : null,
                    'request_key' => isset($in['request_key']) ? (string) $in['request_key'] : null,
                ], static fn ($v): bool => $v !== null));
                $out['outcome'] = $r['outcome'];
                $out['reason'] = $r['reason'];
                $out['id'] = (int) $r['refund_id'];

                break;

            case 'typed':
                $app->getMessageQueue(true);
                $app->loadIdentity(new User($superId));

                try {
                    $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
                    $data = ['id' => 0, 'id_order' => (int) $in['order'], 'payment_type' => 'refund', 'transaction_status' => 'refunded', 'amount' => (string) $in['amount'], 'id_payment_method' => (int) $in['method'], 'refund_reason' => 'refund-start-reservation worker: typed'];
                    $saved = $model->saveOrderPayment($data);
                } finally {
                    $app->loadIdentity(new User(0));
                }

                $out['outcome'] = $saved ? 'saved' : 'refused';
                $out['reason'] = implode(' | ', array_map(static fn (array $m): string => (string) $m['message'], $app->getMessageQueue(true)));
                $out['id'] = (int) ($data['id'] ?? 0);

                break;

            case 'settle':
                $rowId = (int) $in['row'];
                $r = PaymentLedger::settleRefund(reservationId: $rowId, amount: $money($in['amount'], $rowId), providerRefundId: isset($in['provider']) ? (string) $in['provider'] : null, options: ['final' => (bool) ($in['final'] ?? false)]);
                $out['outcome'] = $r['outcome'];
                $out['reason'] = $r['reason'];
                $out['id'] = (int) $r['refund_id'];

                break;

            case 'update':
                $ok = PaymentLedger::update((int) $in['row'], ['id_order' => (int) $in['order'], 'transaction_status' => (string) $in['status']]);
                $out['outcome'] = $ok ? 'saved' : 'refused';

                break;

            case 'holdorder':
                $db->transactionStart();
                $db->setQuery('SELECT id FROM #__alfa_orders WHERE id = ' . (int) $in['order'] . ' FOR UPDATE')->loadResult();
                $answer($out + ['phase' => 'held']);
                usleep((int) (((float) ($in['seconds'] ?? 0)) * 1e6));
                $db->transactionCommit();
                $out['outcome'] = 'released';

                break;

            case 'revive':
                $ok = PaymentLedger::update((int) $in['row'], ['id_order' => (int) $in['order'], 'transaction_status' => 'refunded']);
                $out['outcome'] = $ok ? 'saved' : 'refused';

                break;

            case 'count':
                $out['id'] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName((string) $in['table']))->loadResult();
                $out['outcome'] = 'counted';

                break;

            case 'mail':
                try {
                    $mailer = Factory::getContainer()->get(\Joomla\CMS\Mail\MailerFactoryInterface::class)->createMailer();
                    $mailer->addRecipient('test@easylogic.gr');
                    $mailer->setSubject((string) $in['subject']);
                    $mailer->setBody('isolated run');
                    $out['outcome'] = $mailer->Send() === false ? 'not sent' : 'sent';
                } catch (\Joomla\CMS\Mail\Exception\MailDisabledException) {
                    $out['outcome'] = 'refused';
                }

                break;

            case 'notices':
                $out['rows'] = [];
                $keys = array_map('strval', (array) ($in['keys'] ?? []));

                foreach ((array) ($in['prefixes'] ?? []) as $prefix) {
                    $keys = [...$keys, ...NotificationHelper::keys((string) $prefix)];
                }

                foreach (array_unique($keys) as $key) {
                    $out['rows'][$key] = JournalNotices::row($db, $key);
                }

                $out['outcome'] = 'read';

                break;

            default:
                $out['error'] = 'unknown op';
        }
    } catch (\Throwable $e) {
        $out['error'] = \get_class($e) . ': ' . $e->getMessage();
    }

    $out['t1'] = microtime(true);
    $answer($out);
}

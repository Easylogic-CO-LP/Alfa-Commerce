<?php

/**
 * THE CUSTOMER NEVER WAITS FOR THE MAIL SERVER: THE PLACEMENT'S E-MAILS ARE THE BACKGROUND'S.
 *
 * An order's placement runs what its commit owes in the request the customer waits for. Its e-mails are left to the
 * background there: pending, due for the runner at once, sent by the next tick with everything a single has.
 *
 *   [E0] ★ the placement releases its hold inside Tasks::mailInBackground(), on its own path and on its last net; the
 *        REST API's creation commits inside it, and the payment provider's return, the carrier's return, their
 *        webhooks and the order pages' gateway hand their handler's work to it;
 *   [E1] the placement, status and dispute e-mails say they send mail; the download access does not;
 *   [E2] nothing runs at the commit while the hold keeps it, and within the grace the e-mail is its request's: the due
 *        rule recovery reserves by does not take it;
 *   [E3] ★ the release runs the order's other work (its download access is done) and does not send the e-mail: it is
 *        pending, never claimed, with nothing in its history, left to the background and held by no run;
 *   [E4] ★ the runner takes it at once: the due rule recovery reserves by matches it now, not after the grace, and the
 *        triggers' read of due work counts it;
 *   [E5] ★ recovery's run sends it, as the runner: each recipient recorded with its outcome under the runner's name, the
 *        order's history notes it (sent, or failed for mail off), as for every status e-mail;
 *   [E6] ★ never twice: the same due rule reserves nothing more, and the history is as it was;
 *   [E7] the hand-off is the placement's alone and ends with it, even when its work throws: an e-mail sent again by
 *        staff afterwards is attempted by its own request;
 *   [E8] ★ a process that sends no mail (Send Mail: No, or a suite's own switch) hands nothing to the background: the
 *        placement's e-mail runs in its request as before and records that nothing was sent, so no other process, whose
 *        mail may be on, sends it in its place;
 *   [E9] ★ the customer's pages say of it what happened: the confirmation will be sent while the background holds it and
 *        the site sends mail, it has been sent once a run recorded it (settled, still going, or failed for another
 *        recipient), to the address it went to, and nothing when none goes (mail off, refused, a status that tells
 *        nobody, a creation made silent); the links of its downloads are said sent only when an e-mail went after they
 *        were granted;
 *   [T1] every table of the site holds exactly the rows it held, counted on a connection of its own; of the queue,
 *        the bells and the action log, which the shop writes meanwhile (harness BackgroundTables), none of the run's
 *        own rows is left; no shop row changed.
 *
 * Fixtures: disposable guest orders of this run's own, with no lines, whose customer address is
 * test@easylogic.gr, written as the placement writes them: in a transaction, the download access and the e-mail owed
 * with each, the commit's work held until the release. The first is released with this process's mail on (nothing is
 * sent by the release itself: its e-mail is left to the background), the second with it off, and those of [E9] with it
 * on; what a run that reached the customer leaves is written there by the e-mail's own record. The orders start in an
 * initial status of the run's own and their e-mails are owed for another status of the run's own, which tells the
 * customer with the shipped texts and names no staff, so a recipient other than test@easylogic.gr is never written to;
 * the shop's statuses are unpublished and hold no role beside them (harness OwnStatuses, in this process's copies). The
 * orders, their history and the action log are this process's copies too (harness HeldOrders), and the process is
 * sealed while they are written and released: a statement that would write a table it holds no copy of is refused and
 * counted ([T1]). Their singles and the notices they raise (the staff notice a failed single raises among them) are
 * this process's copies of the queue and the bells (harness ProcessSeam): the shop's runner, a cron or a visitor never
 * takes them, the shop's notices are never touched, and they go with the connection. No shop stock is touched.
 * Mail is off for the run, but for those releases and the pages read as a site that sends mail reads them, and nothing
 * reaches the mailer in any case (harness MailOff): an e-mail the run would send is proved by its attempt, recorded with
 * the reason.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/placement-email-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderPlacedFollowUp;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDisputeEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderEntitlements;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderPlacementEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\Task\DueRead;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettlement;
use Alfa\Component\Alfa\Site\Service\Order\OrderConfirmation;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Layout\FileLayout;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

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

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

MailOff::engage();

/** This process's Send Mail, as MailOff sets it: the container's configuration and the application's. */
$mailOn = static function (bool $on) use ($app): void {
    Factory::getContainer()->get('config')->set('mailonline', $on);
    $app->set('mailonline', $on);
};

$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted.
 * @param mixed  $got  What happened.
 * @param mixed  $want What had to happen.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '    got  ', var_export($got, true), "\n";
    echo '    want ', var_export($want, true), "\n";
};

echo "Placement e-mails: the background's\n", str_repeat('=', 70), "\n\n";
echo "  mail: OFF for this run, the attempt is recorded (would send)\n\n";

// The census: every table of the site, on a connection of its own, which never counts this process's copies.
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$opening = $census();
$began = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();

// The statuses, the run's own and the only published ones (OwnStatuses::alone): the initial status the orders start in,
// and the status their e-mail is owed for, which tells the customer with the shipped texts and names no staff.
OwnStatuses::alone($db);
$initial = OwnStatuses::make($db, 'placement-email initial', ['is_initial' => 1]);
$statusId = OwnStatuses::make($db, 'placement-email placed', ['notify_customer' => 1], [
    'email_positions_customer' => (string) json_encode(EmailService::defaultsForLanguage(layoutId: 'emails.order.default', langTag: 'en-GB')),
]);
// A status that tells nobody.
$quietId = OwnStatuses::make($db, 'placement-email quiet');

echo '  the e-mail is owed for status #', $statusId, ' (it tells the customer, with its texts, and no staff)', "\n\n";

$task = static function (int $orderId, string $handler) use ($db, $p): ?array {
    $row = $db->setQuery(
        "SELECT * FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId} AND handler = " . $db->quote($handler) . ' ORDER BY id DESC',
        0,
        1,
    )->loadAssoc();

    if (!\is_array($row)) {
        return null;
    }

    $row['history'] = Tasks::decodeHistory($row['history']);

    return $row;
};

/** Whether the due rule (and, asked for, the reservation rule) recovery reserves by matches a single now. */
$due = static function (int $id, bool $unreserved) use ($db, $p): bool {
    return (bool) $db->setQuery(
        "SELECT 1 FROM `{$p}alfa_tasks` WHERE id = {$id} AND type = 'single' AND state = 'pending' AND " . DueRead::singleDue(db: $db)
        . ($unreserved ? ' AND ' . DueRead::unreserved(db: $db) : ''),
    )->loadResult();
};

/** The order's history rows of one event. */
$rowsOf = static function (int $orderId, string $event) use ($db, $p): array {
    return $db->setQuery(
        "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = " . $db->quote($event) . ' ORDER BY id DESC',
    )->loadObjectList() ?: [];
};

/** Recovery's run of one batch: what sweepSingles() does for a stranded batch, reserving it by the due rule. */
$recover = static function (string $batch) use ($db): int {
    $lease = bin2hex(random_bytes(16));
    $reserved = (int) (new \ReflectionMethod(Tasks::class, 'reserve'))->invoke(null, $db, $batch, $lease, DueRead::singleDue(db: $db));

    if ($reserved > 0) {
        $counts = ['claimed' => 0, 'done' => 0, 'retried' => 0, 'failed' => 0, 'held' => 0, 'lost' => 0];
        $args = [$db, $batch, $lease, 'runner', 0, &$counts];
        (new \ReflectionMethod(Tasks::class, 'runReserved'))->invokeArgs(null, $args);
    }

    return $reserved;
};

$hold = 'placement e-mail suite';
$held = false;
$orders = [];
$customerUnit = 'customer:test@easylogic.gr';

/**
 * A disposable order written as the placement writes it: in a transaction, its download access and its e-mail owed
 * with it (for the status that tells the customer, unless another is given; to the customer, unless made silent), the
 * commit's work held until the release. Its id; the hold stays on until the release.
 */
$write = static function (?int $owed = null, bool $customer = true) use ($db, $initial, $statusId, $hold, &$held, &$orders): int {
    $db->transactionStart(true);

    try {
        $created = OrderCreator::create(draft: [
            'id_user' => 0,
            'customer_name' => 'Placement e-mail suite',
            'customer_email' => 'test@easylogic.gr',
            'customer_is_guest' => 1,
            'id_order_status' => $initial,
            'id_address_delivery' => 0,
            'id_address_invoice' => 0,
            'source' => 'storefront',
            'created_by' => 0,
            'actor_name' => 'Placement e-mail suite',
            'allow_empty' => true,
            'lines' => [],
        ], manageTransaction: false);
        $orders[] = (int) $created->orderId;
        OrderPlacedFollowUp::owe(orderId: (int) $created->orderId, statusId: $owed ?? $statusId, customer: $customer);
        PostCommit::hold(db: $db, name: $hold);
        $held = true;
        TransactionState::commitLevel($db);
    } catch (\Throwable $e) {
        TransactionState::rollBackLevel($db, $e);

        throw $e;
    }

    return (int) $created->orderId;
};

/** The release, as the placement makes it, with this process's mail on or off. */
$release = static function (bool $mail) use ($db, $hold, &$held, $mailOn): void {
    $mailOn($mail);
    $held = false;

    try {
        Tasks::mailInBackground(static fn () => PostCommit::resume(db: $db, name: $hold));
    } finally {
        $mailOn(false);
    }
};

// The orders, their history and what follows them, with the catalogue they reach, in this process's copies; from here
// the process writes only its copies.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldOrders.php';
HeldOrders::engage($db);
ProcessSeam::seal();

$operatorId = OwnShop::superUser($db, 'placement-email');

try {
    // E0 and E1: the placement and the policies
    $placement = SourceFile::read(JPATH_SITE . '/components/com_alfa/src/Service/Checkout/OrderPlacement.php');
    $check('[E0] the placement releases its hold inside Tasks::mailInBackground(), on its path and on its net',
        substr_count($placement, 'Tasks::mailInBackground(fn () => PostCommit::resume(db: $this->db, name: self::HOLD))'), 2);
    $check('[E0] and nowhere outside it', substr_count($placement, 'PostCommit::resume('), 2);
    $check('[E0] the REST API\'s creation commits inside it', str_contains(
        SourceFile::read(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php'),
        'Tasks::mailInBackground(static fn () => TransactionState::commitLevel($db));',
    ), true);
    $check('[E0] the payment provider\'s return hands its handler\'s work to it', str_contains(
        SourceFile::read(JPATH_SITE . '/components/com_alfa/src/Controller/PaymentController.php'),
        'Tasks::mailInBackground(static fn () => $plugins->dispatchTo($paymentPlugin, $paymentEvent));',
    ), true);
    $check('[E0] ★ the carrier\'s return hands its handler\'s work to it too: a status its handler moves the order to sends no e-mail in the shopper\'s request', str_contains(
        SourceFile::read(JPATH_SITE . '/components/com_alfa/src/Controller/ShipmentController.php'),
        'Tasks::mailInBackground(static fn () => $plugins->dispatchTo($shipmentPlugin, $shipmentEvent));',
    ), true);
    $check('[E0] and so do the providers\' webhooks and the order pages\' gateway', [
        str_contains(SourceFile::read(JPATH_SITE . '/components/com_alfa/src/Controller/ProviderCallbacks.php'), 'Tasks::mailInBackground(static fn () => $plugins->dispatchTo($plugin, $event));'),
        str_contains(SourceFile::read(JPATH_SITE . '/components/com_alfa/src/Service/Order/GatewayOfRecord.php'), 'Tasks::mailInBackground(static fn () => $plugins->dispatchTo($gateway, $event));'),
    ], [true, true]);

    $policy = static fn (string $name): bool => Tasks::handler(name: $name)?->policy()->sendsMail ?? false;
    $check('[E1] the placement, status and dispute e-mails send mail',
        [$policy(OrderPlacementEmail::NAME), $policy(OrderStatusEmail::NAME), $policy(OrderDisputeEmail::NAME)], [true, true, true]);
    $check('[E1] the download access does not', $policy(OrderEntitlements::NAME), false);

    // The first order, released with this process's mail on: the release itself sends nothing
    $orderId = $write();
    $email = $task($orderId, OrderPlacementEmail::NAME);
    $access = $task($orderId, OrderEntitlements::NAME);
    $check('[E2] the order owes its download access and its e-mail', [$email !== null, $access !== null], [true, true]);
    $check('[E2] nothing ran at the commit: the hold keeps both', [$email['state'] ?? null, $access['state'] ?? null], ['pending', 'pending']);
    $check('[E2] within the grace the e-mail is its request\'s: recovery\'s due rule does not take it', $email !== null && $due((int) $email['id'], false), false);

    $release(true);

    $email = $task($orderId, OrderPlacementEmail::NAME);
    $access = $task($orderId, OrderEntitlements::NAME);
    $check('[E3] the request ran the order\'s download access', $access['state'] ?? null, 'done');
    $check('[E3] it did not send the e-mail: pending, never claimed, nothing in its history',
        [$email['state'] ?? null, (int) ($email['claims'] ?? -1), $email['history'] ?? null], ['pending', 0, []]);
    $check('[E3] left to the background and held by no run', [(int) ($email['background'] ?? 0), $email === null ? 'no single' : $email['lease_owner']], [1, null]);

    // E4: due at once
    $check('[E4] the due rule recovery reserves by takes it now, not after the grace', $due((int) $email['id'], true), true);
    $check('[E4] the triggers\' read of due work counts it', Runner::due(), true);

    // E5: recovery sends it
    $reserved = $recover((string) $email['batch']);
    $email = $task($orderId, OrderPlacementEmail::NAME);
    $customer = array_values(array_filter($email['history'], static fn (array $entry): bool => ($entry['unit'] ?? '') === $customerUnit));
    $byRequest = array_values(array_filter($email['history'], static fn (array $entry): bool => ($entry['trigger'] ?? '') === 'request'));
    echo '    single #', (int) $email['id'], ': state ', $email['state'], ', claims ', (int) $email['claims'], ', last error: ', $email['last_error'] !== '' ? $email['last_error'] : 'none', "\n";
    $check('[E5] recovery reserved it', $reserved, 1);
    $check('[E5] and ran it as the runner, never as the request', [(string) $email['last_trigger'], $byRequest], ['runner', []]);
    $check('[E5] it is no longer waiting', $email['state'] !== 'pending', true);

    $check('[E5] would send: the customer\'s attempt failed for mail off, with the reason',
        str_starts_with((string) ($customer[0]['error'] ?? ''), 'Sending mail is switched off'), true);
    $check('[E5] the failure is on the order\'s history', \count($rowsOf($orderId, 'order.email_failed')) >= 1, true);

    $check('[E5] no staff recipient is attempted: the status names none', array_values(array_filter(
        $email['history'],
        static fn (array $entry): bool => str_starts_with((string) ($entry['unit'] ?? ''), 'admin:'),
    )), []);

    // E6: never twice
    $history = $email['history'];
    $check('[E6] the due rule reserves nothing more', $recover((string) $email['batch']), 0);
    $check('[E6] and its history is as it was', $task($orderId, OrderPlacementEmail::NAME)['history'], $history);

    // E7: the hand-off is the placement's alone, and ends with it even when its work throws
    try {
        Tasks::mailInBackground(static function (): void {
            throw new \RuntimeException('The work of the hand-off failed.');
        });
    } catch (\RuntimeException) {
        // What the hand-off's work threw reaches its caller.
    }

    $again = OrderStatusEmail::sendAgain(orderId: $orderId, statusId: $statusId, note: '', userId: $operatorId);
    $resent = $db->setQuery("SELECT * FROM `{$p}alfa_tasks` WHERE id = {$again}")->loadAssoc() ?: [];
    $resentHistory = Tasks::decodeHistory($resent['history'] ?? null);
    $check('[E7] an e-mail sent again afterwards is not left to the background', (int) ($resent['background'] ?? -1), 0);
    $check('[E7] its own request attempted the customer', \count(array_filter(
        $resentHistory,
        static fn (array $entry): bool => ($entry['trigger'] ?? '') === 'request' && ($entry['unit'] ?? '') === $customerUnit,
    )) >= 1, true);

    // E8: the second order, released with this process's mail off
    $quiet = $write();
    $release(false);
    $quietEmail = $task($quiet, OrderPlacementEmail::NAME);
    // The recipients it sends to: one that can no longer log in to the administrator is recorded as not sent, with no
    // send for mail off to stop.
    $quietAttempts = array_values(array_filter(
        $quietEmail['history'] ?? [],
        static fn (array $entry): bool => isset($entry['unit']) && ($entry['trigger'] ?? '') === 'request'
            && !str_starts_with((string) $entry['unit'], EmailService::UNIT_SKIPPED),
    ));
    $check('[E8] with mail off nothing is left to the background', (int) ($quietEmail['background'] ?? -1), 0);
    $check('[E8] the e-mail ran in its request as before', [(string) ($quietEmail['last_trigger'] ?? ''), ($quietEmail['state'] ?? 'pending') !== 'pending'], ['request', true]);

    $check('[E8] and each recipient records that mail is off', array_values(array_unique(array_map(
        static fn (array $entry): bool => str_starts_with((string) ($entry['error'] ?? ''), 'Sending mail is switched off'),
        $quietAttempts,
    ))), [true]);

    // E9: what the customer's pages say of the e-mail, and of the download links that go with it
    $app->getLanguage()->load('com_alfa', JPATH_SITE, 'en-GB', true);
    $says = static function (int $orderId, bool $mail = true) use ($mailOn): array {
        $mailOn($mail);

        try {
            $order = OrderConfirmation::read(orderId: $orderId);
        } finally {
            $mailOn(false);
        }

        $html = (new FileLayout('order.detail', JPATH_SITE . '/components/com_alfa/layouts'))->render(['order' => $order, 'email' => $order->email]);
        preg_match_all('~<p class="order-(?:confirmation|downloads)-notice">(.*?)</p>~s', $html, $lines);

        return array_map('html_entity_decode', $lines[1]);
    };
    /** A download of the order ready to serve, granted so many seconds from now. */
    $grant = static function (int $orderId, int $seconds) use ($db): void {
        $token = bin2hex(random_bytes(32));
        $row = (object) [
            'id_order' => $orderId, 'id_order_item' => 0, 'token_prefix' => substr($token, 0, 8), 'token_hash' => hash('sha256', $token),
            'storage_key' => hash('sha256', $token . 'file'), 'display_filename' => 'placement-email.pdf', 'status' => 1,
            'granted_at' => gmdate('Y-m-d H:i:s', time() + $seconds),
        ];
        $db->insertObject('#__alfa_order_downloads', $row);
    };
    /** What a run of the order's e-mail leaves once it reached an address: its history, and as it ended when it did. */
    $went = static function (int $orderId, string $address, string $ended = '') use ($db, $task): void {
        $row = $task($orderId, OrderPlacementEmail::NAME);
        $history = [...$row['history'], Tasks::entry('runner', 0, TaskRun::DONE, 'customer:' . $address)];
        $handler = Tasks::handler(name: OrderPlacementEmail::NAME);

        if ($ended === '') {
            $running = (object) ['id' => (int) $row['id'], 'state' => Tasks::STATE_RUNNING, 'history' => Tasks::encodeHistory($history)];
            $db->updateObject('#__alfa_tasks', $running, 'id');

            return;
        }

        $settlement = new TaskSettlement(
            taskId: (int) $row['id'],
            handler: OrderPlacementEmail::NAME,
            subjectType: 'order',
            subjectId: $orderId,
            payload: json_decode((string) $row['payload'], true),
            event: TaskSettlement::RUN,
            state: $ended,
            units: $ended === Tasks::STATE_DONE ? [] : ['failed' => ['admin:staff@example.com']],
            history: $history,
        );
        $ended === Tasks::STATE_DONE ? $handler->recordDone($settlement) : $handler->settled($settlement);
        $settled = (object) ['id' => (int) $row['id'], 'state' => $ended, 'history' => Tasks::encodeHistory($history)];
        $db->updateObject('#__alfa_tasks', $settled, 'id');
    };
    $coming = ['A confirmation will be sent to test@easylogic.gr shortly.', 'Your purchase includes downloadable files; the download links will be sent to your email address shortly.'];
    $sent = ['A confirmation has been sent to test@easylogic.gr.', 'Your purchase includes downloadable files; the download links have been sent to your email address.'];

    $told = $write();
    $grant($told, -60);
    $release(true);
    $check('[E9] ★ while the background holds it, the pages say the confirmation and the download links will be sent', $says($told), $coming);
    $check('[E9] ★ on a site that sends no mail they say nothing of either', $says($told, false), []);
    $recover((string) $task($told, OrderPlacementEmail::NAME)['batch']);
    $check('[E9] ★ refused, they say nothing of either', [$task($told, OrderPlacementEmail::NAME)['state'], $says($told)], ['failed', []]);
    $went($told, 'test@easylogic.gr', Tasks::STATE_DONE);
    $check('[E9] ★ once it went, they say both have been sent', $says($told), $sent);
    $moved = (object) ['id' => $told, 'customer_email' => 'moved@example.com'];
    $db->updateObject('#__alfa_orders', $moved, 'id');
    $check('[E9] ★ and name the address it went to, not the one the order has since', $says($told), $sent);
    $grant($told, 60);
    $check('[E9] ★ a download granted after it went: its links are not said sent', $says($told), [$sent[0]]);

    $partly = $write();
    $release(true);
    $went($partly, 'test@easylogic.gr');
    $check('[E9] ★ sent by a run still going: said sent', $says($partly), [$sent[0]]);
    $went($partly, 'test@easylogic.gr', Tasks::STATE_FAILED);
    $check('[E9] ★ sent by a run that failed for another recipient: said sent', $says($partly), [$sent[0]]);

    $silent = [$write($quietId), $write(null, false)];
    $release(true);
    array_walk($silent, static fn (int $orderId) => $grant($orderId, -60));
    $check('[E9] ★ a status that tells nobody, and a creation made silent for the customer: they say nothing', array_map($says, $silent), [[], []]);
} finally {
    if ($held) {
        $mailOn(false);
        PostCommit::resume(db: $db, name: $hold);
    }

    ProcessSeam::unseal();
}

$counted = BackgroundTables::judge(before: $opening, after: $census(), prefix: $p);
$residue = [];

// The queue, the bells and the action log are written by the shop meanwhile: the run's own rows in them are counted. The
// run's tasks and notices (the staff notice its failed singles raise among them) are this process's copies of the queue
// and the bells (ProcessSeam), so none may be in the shop's.
$runOrders = array_values(array_filter(array_map('intval', $orders)));

if ($runOrders !== []) {
    $list = implode(',', $runOrders);
    $left = [
        'tasks about the run\'s orders in the shop\'s queue' => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->loadResult(),
        'notifications about the run\'s orders in the shop\'s bells' => OrderNotifications::left($oracle, $runOrders),
        'action log rows of the run\'s orders in the shop\'s action log' => (int) $oracle->setQuery(
            "SELECT COUNT(*) FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND log_date >= " . $db->quote($began),
        )->loadResult(),
    ];

    foreach (array_filter($left) as $what => $rows) {
        $residue[] = $what . ': ' . $rows;
    }
}

BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held, no table of this run is left, and none of the run\'s own rows is left in the tables the shop writes meanwhile' . $counted['which'],
    [$counted['moved'], $counted['left'], $residue], [[], [], []]);
$check('[T1] no shop row changed, and nothing written outside this process\'s copies: the run\'s orders and their history, its statuses, and the shop\'s unpublished, were this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\n", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);

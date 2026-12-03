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
 *   [T1] every table touched holds exactly the rows it held; of the queue, the bells and the action log, which the
 *        shop writes meanwhile (harness BackgroundTables), none of the run's own rows is left.
 *
 * Fixtures: two disposable guest orders of this run's own, with no lines, whose customer address is
 * host@easylogic.gr, written as the placement writes them: in a transaction, the download access and the e-mail owed
 * with each, the commit's work held until the release. The first is released with this process's mail on (nothing is
 * sent by the release itself: its e-mail is left to the background), the second with it off. The e-mails are owed for a
 * status that e-mails no staff when the shop has one, so a recipient other than host@easylogic.gr is never written to:
 * the first e-mail is due for any runner from its release until this run reserves it a moment later. Every row written
 * about the orders is removed before the census: their history, their singles, the staff notice their failed singles
 * raised when none stood before. A pending placement e-mail single of an order that no longer exists (what a run that
 * ended before its teardown leaves) is removed before the opening census and named. No shop stock is touched.
 * Mail is off for the run, but for the first release, unless --mail is given AND the site sends mail: only then is the
 * e-mail really sent, to host@easylogic.gr alone.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/placement-email-suite.php [--mail]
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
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
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAttention;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
CliSessionRow::watch();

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

// The e-mail's field tokens render through the field plugins' layouts, which ask an administrator application for
// its template; a suite runs from the site docroot, so an installed template is pinned, as the suites that compose
// e-mails do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$sendsMail = \in_array('--mail', $argv, true) && (bool) $app->get('mailonline', 1);

if (!$sendsMail) {
    MailOff::engage();
}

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
echo $sendsMail ? "  mail: ON, the e-mail goes to host@easylogic.gr\n\n" : "  mail: OFF for this run, the attempt is recorded (would send)\n\n";

$tables = [
    'alfa_orders', 'alfa_order_activity_log', 'alfa_tasks', 'alfa_notifications', 'alfa_user_info',
    'alfa_inventory_operations', 'alfa_inventory_effect_outbox', 'alfa_outbound_deliveries', 'action_logs',
];

$census = static function () use ($db, $p, $tables): array {
    $counts = [];

    foreach ($tables as $table) {
        $counts[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM `' . $p . $table . '`')->loadResult();
    }

    return $counts;
};

// A placement e-mail single still pending for an order that no longer exists is what an earlier run of this suite left
// when it ended before its teardown: removed before the census, and named. A single of an order the shop has is never
// touched.
$stale = array_map('intval', $db->setQuery(
    "SELECT t.id FROM `{$p}alfa_tasks` t LEFT JOIN `{$p}alfa_orders` o ON o.id = t.subject_id"
    . " WHERE t.subject_type = 'order' AND t.handler = " . $db->quote(OrderPlacementEmail::NAME) . " AND t.state = 'pending' AND o.id IS NULL",
)->loadColumn() ?: []);

if ($stale !== []) {
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id IN (" . implode(',', $stale) . ')')->execute();
    echo '  removed ', \count($stale), ' stale placement e-mail single(s) of orders that no longer exist: #', implode(', #', $stale), "\n\n";
}

$attentionBefore = (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(TaskAttention::KEY),
)->loadResult();

$opening = $census();
$began = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
// When the run began: a committed write of an order's facts owes the shop's checks a delayed run that no id of the run
// names, and the teardown withdraws those owed since then (DelayedRuns).
$since = DelayedRuns::since(db: $db);

$operatorId = (int) $db->setQuery(
    "SELECT u.id FROM `{$p}users` u INNER JOIN `{$p}user_usergroup_map` m ON m.user_id = u.id WHERE m.group_id = 8 AND u.block = 0 ORDER BY u.id LIMIT 1",
)->loadResult();

// The status the e-mail is owed for: one that tells the customer and names no staff recipient, else one that names no
// staff recipient, else the initial status (said out loud: its staff may be written to while the e-mail is due for any
// runner). A recipient that can no longer log in to the administrator is not written to, but the e-mail names it on the
// order's history, so a status naming one is not taken while another names none.
$noStaff = ['send' => [], 'skip' => []];
$statuses = $db->setQuery(
    "SELECT id, notify_customer FROM `{$p}alfa_orders_statuses` WHERE state = 1 ORDER BY ordering, id",
)->loadObjectList() ?: [];
$chosen = null;

foreach ([true, false] as $wantsCustomer) {
    foreach ($statuses as $status) {
        if (EmailService::adminRecipients(statusId: (int) $status->id) === $noStaff && (!$wantsCustomer || (int) $status->notify_customer === 1)) {
            $chosen ??= $status;
        }
    }
}

$initial = (int) OrderStatusHelper::getInitialId();
$statusId = (int) ($chosen->id ?? $initial);

if ($statusId <= 0 || $initial <= 0 || $operatorId <= 0) {
    echo "  the shop has no published status, no initial status or no Super User; nothing run\n";
    exit(1);
}

// Who the status's e-mail is for: the customer when the status tells the customer, and the staff it is sent to.
$tellsCustomer = (int) $db->setQuery("SELECT notify_customer FROM `{$p}alfa_orders_statuses` WHERE id = {$statusId}")->loadResult() === 1;
$staff = EmailService::adminRecipients(statusId: $statusId)['send'];
$defaultTag = strtolower(str_replace('-', '_', (string) MultilingualHelper::getDefaultLanguageCode()));
$hasTexts = (bool) $db->setQuery(
    "SELECT 1 FROM `{$p}alfa_orders_statuses_{$defaultTag}` WHERE id_orderstatus = {$statusId}"
    . " AND email_positions_customer IS NOT NULL AND email_positions_customer NOT IN ('', '[]', '{}')",
)->loadResult();

echo '  the e-mail is owed for status #', $statusId, $chosen === null ? ' (every status e-mails staff: they may be written to)' : '',
    $tellsCustomer ? ' (it tells the customer' . ($hasTexts ? ', with its texts)' : ', with no texts in the default language)') : ' (it does not tell the customer by itself)', "\n\n";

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
$customerUnit = 'customer:host@easylogic.gr';

/**
 * A disposable order written as the placement writes it: in a transaction, its download access and its e-mail owed
 * with it, the commit's work held until the release. Its id; the hold stays on until the release.
 */
$write = static function () use ($db, $initial, $statusId, $hold, &$held, &$orders): int {
    $db->transactionStart(true);

    try {
        $created = OrderCreator::create(draft: [
            'id_user' => 0,
            'customer_name' => 'Placement e-mail suite',
            'customer_email' => 'host@easylogic.gr',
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
        OrderPlacedFollowUp::owe(orderId: (int) $created->orderId, statusId: $statusId);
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
$release = static function (bool $mail) use ($db, $hold, &$held, $mailOn, $sendsMail): void {
    $mailOn($mail);
    $held = false;

    try {
        Tasks::mailInBackground(static fn () => PostCommit::resume(db: $db, name: $hold));
    } finally {
        $mailOn($sendsMail);
    }
};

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

    if ($tellsCustomer && $sendsMail && $hasTexts) {
        $check('[E5] the customer was sent to', $customer[0]['outcome'] ?? null, 'done');
        $sent = $rowsOf($orderId, 'order.email_sent')[0] ?? null;
        $context = $sent ? (json_decode((string) $sent->context, true) ?: []) : [];
        $check('[E5] the order\'s history notes the e-mail and its recipient', $context['sent'][0]['unit'] ?? null, $customerUnit);
    } elseif ($tellsCustomer && $sendsMail) {
        $check('[E5] a status without customer texts says so for the customer', str_contains((string) ($customer[0]['error'] ?? ''), 'has no customer e-mail texts'), true);
    } elseif ($tellsCustomer) {
        $check('[E5] would send: the customer\'s attempt failed for mail off, with the reason',
            str_starts_with((string) ($customer[0]['error'] ?? ''), 'Sending mail is switched off'), true);
        $check('[E5] the failure is on the order\'s history', \count($rowsOf($orderId, 'order.email_failed')) >= 1, true);
    } else {
        $check('[E5] a status that does not tell the customer writes nothing to the customer', $customer, []);
    }

    foreach ($staff as $address) {
        $staffUnit = array_values(array_filter($email['history'], static fn (array $entry): bool => ($entry['unit'] ?? '') === 'admin:' . $address));
        $check('[E5] each staff recipient is attempted once, by the runner', [\count($staffUnit), $staffUnit[0]['trigger'] ?? null], [1, 'runner']);
    }

    if (!$tellsCustomer && $staff === []) {
        $check('[E5] a status that tells nobody sends nothing, and the single ends done', $email['state'], 'done');
    }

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

    if ($tellsCustomer || $staff !== []) {
        $check('[E8] and each recipient records that mail is off', array_values(array_unique(array_map(
            static fn (array $entry): bool => str_starts_with((string) ($entry['error'] ?? ''), 'Sending mail is switched off'),
            $quietAttempts,
        ))), [true]);
    }
} finally {
    if ($held) {
        $mailOn(false);
        PostCommit::resume(db: $db, name: $hold);
        $mailOn($sendsMail);
    }

    foreach ($orders as $orderId) {
        foreach (['alfa_order_activity_log' => 'id_order', 'alfa_inventory_effect_outbox' => 'order_id'] as $table => $column) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE `{$column}` = {$orderId}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id = {$orderId}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = {$orderId}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = {$orderId}")->execute();
    }

    OrderNotifications::forget($db, $orders);

    if ($orders !== [] && $attentionBefore === 0) {
        $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(TaskAttention::KEY))->execute();
    }

    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);
}

$closing = $census();
$residue = [];

foreach ($opening as $table => $count) {
    if ($closing[$table] !== $count && !BackgroundTables::owns(table: $table, prefix: $p)) {
        $residue[] = $table . ': ' . $count . ' -> ' . $closing[$table];
    }
}

// The queue, the bells and the action log are written by the shop meanwhile: the run's own rows in them are counted.
$runOrders = array_values(array_filter(array_map('intval', $orders)));

if ($runOrders !== []) {
    $list = implode(',', $runOrders);
    $left = [
        'tasks about the run\'s orders' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id IN ({$list})")->loadResult(),
        'notifications about the run\'s orders' => OrderNotifications::left($db, $runOrders),
        'the attention notice the run raised' => $attentionBefore === 0
            ? (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(TaskAttention::KEY))->loadResult()
            : 0,
        'action log rows of the run\'s orders' => (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND log_date >= " . $db->quote($began),
        )->loadResult(),
    ];

    foreach (array_filter($left) as $what => $rows) {
        $residue[] = $what . ': ' . $rows;
    }
}

$busy = BackgroundTables::movedLine(before: $opening, after: $closing, prefix: $p);

if ($busy !== '') {
    echo '  note [T1] ', $busy, "\n";
}

$check('[T1] every table touched holds exactly the rows it held', $residue, []);
$check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\n", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);

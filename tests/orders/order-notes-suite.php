<?php

/**
 * ORDER NOTES: THREE NOTES, ONE HISTORY.
 *
 * A status change made on the order screen carries a note to the customer and the choice whether the customer is
 * e-mailed; the status e-mail can be sent again with a note; the internal note is staff's own. Every one of them is on
 * the order's history, and the internal note is never in an e-mail; the API publishes it in one order's answer, to staff,
 * as the order screen shows it.
 *
 *   [P1] the e-mail layout's discovery lists intro and outro and never the note position: no editor is offered for
 *        a note that is typed per send.
 *   [P2] a send with a note fills the note position, escaped, with its label; the shipped layout prints it after the
 *        intro and before the outro.
 *   [S1] ★ a status change saved with a note and the e-mail box ticked moves the order, records the move with the
 *        note and "the customer is e-mailed", and writes the e-mail single with the note and the ask; the History
 *        line says the note.
 *   [S2] ★ the e-mail single attempted the customer at host@easylogic.gr: sent when this run may send mail, else the
 *        attempt is recorded with its reason (would send); its record on the history carries the note when sent.
 *        Each single's state, last error and attempted units are printed, so a run that ends elsewhere says where.
 *   [S3] a status change that says nothing about the e-mail (the inline list, the API) leaves the choice to the
 *        status: its record carries neither a note nor the e-mail fact.
 *   [A1] ★ the status e-mail sent again by staff with a note: recorded in the operator's name with the note, a new
 *        single carrying the note and the ask, and the History line says the note.
 *   [I1] ★ the internal note saved on the order is stored, its save reads as "Internal note saved" on the History,
 *        and the text is in no e-mail. The REST API keeps the order screen's contract: one order's answer carries the
 *        note (GET v1/alfa/orders/{id}, Orders: View, as the screen opens it), the list does not, and an update writes
 *        it (PATCH, Orders: Edit, as the screen saves it). small-parity-rest-suite SP5 writes and reads it over HTTP.
 *   [I2] the API's history for the order lists the status changes with their notes to the customer and the e-mail
 *        sent again with its note, and nothing of the internal note.
 *   [S4] ★ the order screen's form posted with the e-mail box unticked (a tick box that is not ticked posts nothing):
 *        validation hands save() an explicit no, the order moves, its record says the customer is not e-mailed, and
 *        no e-mail single of the change is for the customer. Ticked, the same posting hands save() a yes.
 *   [S5] the API's order model validates a posting without the key and leaves it out: the status decides.
 *   [T1] every table touched holds exactly the rows it held; of the queue, the bells and the action log, which the
 *        shop writes meanwhile (harness BackgroundTables), none of the run's own rows is left.
 *
 * Fixtures: one disposable guest order of this run's own, with no lines, whose customer address is
 * host@easylogic.gr; it and every row written about it are removed before the census: its history, its singles, the
 * staff notice its failed singles raised when none stood before. A pending status e-mail single of an order that no
 * longer exists (what a run that ended before its teardown leaves) is removed before the opening census and named.
 * No shop stock is touched.
 * Mail is off for the run unless --mail is given AND the site sends mail: only then is the e-mail really sent, to
 * host@easylogic.gr alone.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-notes-suite.php [--mail]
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

use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAttention;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OrderNotifications.php';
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
// its template; a suite runs from the site docroot, where the admin's template is out of reach, so an installed
// template is pinned, as the other suites that compose e-mails do. The e-mail wrapper itself reads the administrator
// template from the database (EmailLayouts) and needs nothing here.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

// The e-mail goes out only when asked for and the site sends mail; otherwise the attempt is recorded as it would be
// on a site with mail off, which is the "would send" record.
$sendsMail = \in_array('--mail', $argv, true) && (bool) $app->get('mailonline', 1);

if (!$sendsMail) {
    MailOff::engage();
}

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

echo "Order notes: three notes, one history\n", str_repeat('=', 70), "\n\n";
echo $sendsMail ? "  mail: ON, the e-mail goes to host@easylogic.gr\n\n" : "  mail: OFF for this run, the attempt is recorded (would send)\n\n";

// The census, for the no-side-effect proof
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

// A status e-mail single still pending for an order that no longer exists is what an earlier run of this suite left
// when it ended before its teardown: removed before the census, and named. A single of an order the shop has is
// never touched.
$stale = array_map('intval', $db->setQuery(
    "SELECT t.id FROM `{$p}alfa_tasks` t LEFT JOIN `{$p}alfa_orders` o ON o.id = t.subject_id"
    . " WHERE t.subject_type = 'order' AND t.handler = " . $db->quote(OrderStatusEmail::NAME) . " AND t.state = 'pending' AND o.id IS NULL",
)->loadColumn() ?: []);

if ($stale !== []) {
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id IN (" . implode(',', $stale) . ')')->execute();
    echo '  removed ', \count($stale), ' stale status e-mail single(s) of orders that no longer exist: #', implode(', #', $stale), "\n\n";
}

// The staff notice a failed single raises (one row, by its key): when it does not stand before this run, the run's own
// failed singles raise it, and it is removed with them.
$attentionBefore = (int) $db->setQuery(
    "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(TaskAttention::KEY),
)->loadResult();

$opening = $census();
$began = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();

// The operator: the first Super User, who may edit and move orders.
$operatorId = (int) $db->setQuery(
    "SELECT u.id FROM `{$p}users` u INNER JOIN `{$p}user_usergroup_map` m ON m.user_id = u.id WHERE m.group_id = 8 AND u.block = 0 ORDER BY u.id LIMIT 1",
)->loadResult();

if ($operatorId <= 0) {
    echo "  no Super User to act as; nothing run\n";
    exit(1);
}

$app->loadIdentity(new User($operatorId));

// The statuses: where the order starts, and a published status to move it to, one with customer e-mail texts in the
// default language when the shop has one, so the e-mail has something to carry.
$initial = (int) OrderStatusHelper::getInitialId();
$defaultTag = strtolower(str_replace('-', '_', (string) \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::getDefaultLanguageCode()));
$withTexts = (int) $db->setQuery(
    "SELECT s.id FROM `{$p}alfa_orders_statuses` s INNER JOIN `{$p}alfa_orders_statuses_{$defaultTag}` l ON l.id_orderstatus = s.id"
    . " WHERE s.state = 1 AND s.id <> {$initial} AND l.email_positions_customer IS NOT NULL AND l.email_positions_customer <> '' AND l.email_positions_customer <> '[]' AND l.email_positions_customer <> '{}' ORDER BY s.ordering LIMIT 1",
)->loadResult();
$target = $withTexts ?: (int) $db->setQuery(
    "SELECT s.id FROM `{$p}alfa_orders_statuses` s WHERE s.state = 1 AND s.id <> {$initial} ORDER BY s.ordering LIMIT 1",
)->loadResult();

if ($initial <= 0 || $target <= 0) {
    echo "  the shop has no initial status or no second published status; nothing run\n";
    exit(1);
}

echo '  statuses: from #', $initial, ' to #', $target, $withTexts ? ' (has customer e-mail texts)' : ' (no customer e-mail texts: the customer unit fails and says so)', "\n\n";

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$model = static fn (): OrderModel => $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** The order's history rows of one event, newest first. */
$rowsOf = static function (int $orderId, string $event) use ($db, $p): array {
    return $db->setQuery(
        "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = " . $db->quote($event) . ' ORDER BY id DESC',
    )->loadObjectList() ?: [];
};

/** The order's e-mail singles, newest first, each with its decoded payload and history. */
$emailTasks = static function (int $orderId) use ($db, $p): array {
    $rows = $db->setQuery(
        "SELECT * FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId} AND handler = " . $db->quote(OrderStatusEmail::NAME) . ' ORDER BY id DESC',
    )->loadAssocList() ?: [];

    foreach ($rows as &$row) {
        $row['payload'] = json_decode((string) $row['payload'], true) ?: [];
        $row['history'] = Tasks::decodeHistory($row['history']);
    }

    return $rows;
};

/** A task history's entry for one unit, or null. */
$unitOf = static function (array $task, string $unit): ?array {
    foreach (array_reverse($task['history']) as $entry) {
        if (($entry['unit'] ?? '') === $unit) {
            return $entry;
        }
    }

    return null;
};

/** What a single did, for the record of the run: its state, failures, last error and every unit it attempted. */
$taskReport = static function (array $task): string {
    $lines = ['    single #' . (int) $task['id'] . ': state ' . (string) $task['state'] . ', claims ' . (int) $task['claims'] . ', failures ' . (int) $task['failures']
        . ((string) $task['last_error'] !== '' ? ', last error: ' . $task['last_error'] : '')];

    foreach ($task['history'] as $entry) {
        $lines[] = '      ' . (string) ($entry['outcome'] ?? '?') . (isset($entry['unit']) ? ' ' . $entry['unit'] : ' (no unit)')
            . (($entry['error'] ?? '') !== '' ? ': ' . $entry['error'] : '');
    }

    return implode("\n", $lines) . "\n";
};

/**
 * The newest e-mail single of the order, run by this process when its request left it pending and due (a batch a
 * command-line run does not get to run is recovery's), and read again. Said out loud when it happens.
 */
$settledEmailTask = static function (int $orderId) use ($db, $emailTasks): ?array {
    $task = $emailTasks($orderId)[0] ?? null;

    if ($task === null) {
        return null;
    }

    $due = (string) $task['state'] === 'pending' && (int) $db->setQuery(
        'SELECT ' . $db->quoteName('run_after') . ' <= UTC_TIMESTAMP(3) FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE id = ' . (int) $task['id'],
    )->loadResult() === 1;

    if ($due) {
        echo '    NOTE single #', (int) $task['id'], " was left pending and due by its request; this run runs its batch\n";
        Tasks::runBatch($db, (string) $task['batch'], 'cli');
        $task = $emailTasks($orderId)[0] ?? $task;
    }

    return $task;
};

$customerUnit = 'customer:host@easylogic.gr';
$orderId = 0;

try {
    // P1 and P2: the layout and the position
    $positions = EmailService::discoverPositions('emails.order.default');
    $check('[P1] the shipped layout asks for intro and outro', \in_array('intro', $positions, true) && \in_array('outro', $positions, true), true);
    $check('[P1] and never offers an editor for the note position', \in_array(EmailService::NOTE_POSITION, $positions, true), false);

    $withNote = new \ReflectionMethod(EmailService::class, 'withNote');
    $render = new \ReflectionMethod(EmailService::class, 'renderEmailHtml');
    $defaults = EmailService::defaultsForLanguage(layoutId: 'emails.order.default', langTag: 'en-GB');
    $noteText = "Your parcel leaves tomorrow <before> noon.\n\nAsk for Maria at the desk.";
    $filled = $withNote->invoke(null, $defaults, $noteText, 'en-GB');

    $check('[P2] a send with a note fills the note position', isset($filled[EmailService::NOTE_POSITION]), true);
    $check('[P2] the note is escaped and split into paragraphs',
        str_contains((string) ($filled['note'] ?? ''), '<p>Your parcel leaves tomorrow &lt;before&gt; noon.</p><p>Ask for Maria at the desk.</p>'), true);
    $check('[P2] the note carries its label', str_contains((string) ($filled['note'] ?? ''), '<h3>A note from the shop</h3>'), true);
    $check('[P2] no note leaves the positions as they are', $withNote->invoke(null, $defaults, '', 'en-GB') === $defaults, true);
    $check('[P2] empty positions stay empty: there is no e-mail to put the note in', $withNote->invoke(null, [], $noteText, 'en-GB'), []);

    $emptyContext = ['items' => [], 'payments' => [], 'shipments' => [], 'downloads' => [], 'totals' => [], 'langTag' => 'en-GB'];
    $html = (string) $render->invoke(null, $filled, [], 'emails.order.default', $emptyContext);
    $introAt = strpos($html, 'Your order <strong>');
    $noteAt = strpos($html, 'Ask for Maria at the desk.');
    $outroAt = strpos($html, 'Thank you for shopping with');
    $check('[P2] the shipped layout prints the note after the intro', $introAt !== false && $noteAt !== false && $introAt < $noteAt, true);
    $check('[P2] and before the outro', $noteAt !== false && $outroAt !== false && $noteAt < $outroAt, true);
    $check('[P2] a send without a note prints no note block',
        str_contains((string) $render->invoke(null, $defaults, [], 'emails.order.default', $emptyContext), 'A note from the shop'), false);

    // The disposable order
    $created = OrderCreator::create(draft: [
        'id_user' => 0,
        'customer_name' => 'Order notes suite',
        'customer_email' => 'host@easylogic.gr',
        'customer_is_guest' => 1,
        'id_order_status' => $initial,
        'id_address_delivery' => 0,
        'id_address_invoice' => 0,
        'source' => 'backend',
        'created_by' => $operatorId,
        'actor_name' => 'Order notes suite',
        'allow_empty' => true,
        'lines' => [],
    ]);
    $orderId = (int) $created->orderId;
    $check('fixture: the order exists in the initial status', OrderModel::persistedStatus($orderId), $initial);

    // S1 and S2: the status change with a note and the e-mail asked
    $statusNote = 'Your order is being prepared; the courier picks it up on Monday.';
    $subject = $model();
    $saved = $subject->save($subject->prefillData($orderId, ['id_order_status' => $target, 'status_note' => $statusNote, 'status_notify' => 1]));
    $app->getMessageQueue(true);
    $check('[S1] the save is accepted', (bool) $saved, true);
    $check('[S1] the order moved', OrderModel::persistedStatus($orderId), $target);

    $moves = $rowsOf($orderId, 'order.status_changed');
    $move = $moves[0] ?? null;
    $moveContext = $move ? (json_decode((string) $move->context, true) ?: []) : [];
    $check('[S1] one status change is recorded', \count($moves), 1);
    $check('[S1] it records the note to the customer', $moveContext['note_to_customer'] ?? null, $statusNote);
    $check('[S1] and that the customer is e-mailed', $moveContext['customer_emailed'] ?? null, true);
    $check('[S1] by the operator', $move ? (int) $move->id_employee : 0, $operatorId);
    $check('[S1] the stored summary names the note', $move ? str_contains((string) $move->summary, 'Note to the customer: ' . $statusNote) : false, true);

    $order = $model()->getItem($orderId);
    $line = $move ? OrderHistoryHelper::line($move, $order) : '';
    $check('[S1] the History line says the note', str_contains($line, 'Note to the customer: ' . $statusNote), true);
    $check('[S1] and that the customer is e-mailed', str_contains($line, 'The customer is e-mailed about it.'), true);

    $emailTask = $settledEmailTask($orderId);
    $check('[S1] the e-mail single was written for the status entered', (int) ($emailTask['payload']['status'] ?? 0), $target);
    $check('[S1] it carries the note', $emailTask['payload']['note'] ?? null, $statusNote);
    $check('[S1] and the ask for the customer', $emailTask['payload']['customer_asked'] ?? null, true);

    if ($emailTask !== null) {
        echo $taskReport($emailTask);
    }

    $unit = $emailTask ? $unitOf($emailTask, $customerUnit) : null;
    $check('[S2] the single attempted the customer at host@easylogic.gr', $unit !== null, true);

    if ($sendsMail && $withTexts) {
        $check('[S2] the customer was sent to', $unit['outcome'] ?? null, 'done');
        $sent = $rowsOf($orderId, 'order.email_sent');
        $sentContext = isset($sent[0]) ? (json_decode((string) $sent[0]->context, true) ?: []) : [];
        $check('[S2] the e-mail record carries the note', $sentContext['note_to_customer'] ?? null, $statusNote);
        $check('[S2] and names the customer reached', ($sentContext['sent'][0]['unit'] ?? null), $customerUnit);
    } elseif (!$sendsMail) {
        $check('[S2] would send: the attempt failed for mail off, with the reason', str_starts_with((string) ($unit['error'] ?? ''), 'Sending mail is switched off'), true);
        $check('[S2] the failure is on the History', \count($rowsOf($orderId, 'order.email_failed')) >= 1, true);
    } else {
        $check('[S2] a status without customer texts says so', str_contains((string) ($unit['error'] ?? ''), 'has no customer e-mail texts'), true);
    }

    // S3: a change that says nothing about the e-mail
    $subject = $model();
    $saved = $subject->save($subject->prefillData($orderId, ['id_order_status' => $initial]));
    $app->getMessageQueue(true);
    $check('[S3] the move back is accepted', (bool) $saved, true);
    $back = $rowsOf($orderId, 'order.status_changed')[0] ?? null;
    $backContext = $back ? (json_decode((string) $back->context, true) ?: []) : [];
    $check('[S3] it is a new record', $back && (int) $back->id !== (int) ($move->id ?? 0), true);
    $check('[S3] with no note to the customer', \array_key_exists('note_to_customer', $backContext), false);
    $check('[S3] and no e-mail fact: the status decides', \array_key_exists('customer_emailed', $backContext), false);

    // A1: the status e-mail sent again
    $againNote = 'Sent again on request; the tracking number follows by SMS.';
    $tasksBefore = \count($emailTasks($orderId));
    $againTask = OrderStatusEmail::sendAgain(orderId: $orderId, statusId: $initial, note: $againNote, userId: $operatorId);
    $check('[A1] a new single is written', $againTask > 0 && \count($emailTasks($orderId)) === $tasksBefore + 1, true);

    $again = $rowsOf($orderId, 'order.email_resent')[0] ?? null;
    $againContext = $again ? (json_decode((string) $again->context, true) ?: []) : [];
    $check('[A1] the ask is recorded in the operator\'s name', $again ? (int) $again->id_employee : 0, $operatorId);
    $check('[A1] with the note', $againContext['note_to_customer'] ?? null, $againNote);
    $check('[A1] naming the single', (int) ($againContext['task'] ?? 0), $againTask);
    $check('[A1] the History line says the note', $again ? str_contains(OrderHistoryHelper::line($again, $order), $againNote) : false, true);

    $againRow = $settledEmailTask($orderId);
    $check('[A1] the single is the one named', (int) ($againRow['id'] ?? 0), $againTask);
    $check('[A1] it carries the note and the ask', ($againRow['payload']['note'] ?? null) === $againNote && ($againRow['payload']['customer_asked'] ?? null) === true, true);

    if ($againRow !== null) {
        echo $taskReport($againRow);
    }

    // The single's own record about this send: sent, or failed (mail off); the one naming this task.
    $ownRecord = null;

    foreach ([...$rowsOf($orderId, 'order.email_sent'), ...$rowsOf($orderId, 'order.email_failed'), ...$rowsOf($orderId, 'order.email_held')] as $candidate) {
        if ((int) ((json_decode((string) $candidate->context, true) ?: [])['task'] ?? 0) === $againTask) {
            $ownRecord = $candidate;
        }
    }

    $check('[A1] the single left its own record on the History', $ownRecord !== null, true);
    $check('[A1] the ask is recorded before the single\'s own record', $again && $ownRecord ? (int) $again->id < (int) $ownRecord->id : false, true);
    $againUnit = $againRow ? $unitOf($againRow, $customerUnit) : null;
    $check('[A1] the single attempted the customer at host@easylogic.gr', $againUnit !== null, true);

    // I1: the internal note
    $internal = 'Internal: customer called twice, prefers afternoon delivery.';
    $subject = $model();
    $saved = $subject->save($subject->prefillData($orderId, ['note' => $internal]));
    $app->getMessageQueue(true);
    $check('[I1] the save is accepted', (bool) $saved, true);
    $check('[I1] the note is stored on the order', (string) $db->setQuery("SELECT note FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult(), $internal);

    $edit = $rowsOf($orderId, 'order.edited')[0] ?? null;
    $editContext = $edit ? (json_decode((string) $edit->context, true) ?: []) : [];
    $check('[I1] its save is one history entry naming the note alone', array_keys($editContext), ['note']);
    $check('[I1] the History line reads as the internal note saved', $edit ? OrderHistoryHelper::line($edit, $order) : '', 'Internal note saved: ' . $internal);

    $statusRow = $db->setQuery("SELECT email_positions_customer FROM `{$p}alfa_orders_statuses_{$defaultTag}` WHERE id_orderstatus = {$initial}")->loadResult();
    $statusPositions = json_decode((string) $statusRow, true) ?: $defaults;
    $mail = (string) $render->invoke(null, $withNote->invoke(null, $statusPositions, $againNote, 'en-GB'), [], 'emails.order.default', $emptyContext);
    $check('[I1] the internal note is in no e-mail', str_contains($mail, $internal), false);
    $check('[I1] while the note to the customer is', str_contains($mail, $againNote), true);

    $view = new \ReflectionProperty(\Alfa\Component\Alfa\Api\View\Orders\JsonapiView::class, 'fieldsToRenderItem');
    $check('[I1] the API renders the note for one order, as the order screen shows it', \in_array('note', $view->getDefaultValue(), true), true);
    $list = new \ReflectionProperty(\Alfa\Component\Alfa\Api\View\Orders\JsonapiView::class, 'fieldsToRenderList');
    $check('[I1] not in the list', \in_array('note', $list->getDefaultValue(), true), false);
    $apiOrders = new \ReflectionClass(\Alfa\Component\Alfa\Api\Controller\OrdersController::class);
    $check('[I1] the API writes the key on a create and an update', \in_array('note', (array) $apiOrders->getMethod('unwrittenKeys')->invoke($apiOrders->newInstanceWithoutConstructor()), true), false);
    $orderRoutes = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if ($entry['route']->getPattern() === 'v1/alfa/orders/:id') {
            foreach (array_intersect($entry['route']->getMethods(), ['GET', 'PATCH']) as $method) {
                $orderRoutes[$method] = $entry['access']?->permissions;
            }
        }
    }

    ksort($orderRoutes);
    $check('[I1] read under Orders: View and written under Orders: Edit, as the order screen', $orderRoutes, [
        'GET' => ['alfa.orders.view'], 'PATCH' => ['alfa.orders.edit'],
    ]);

    // I2: the API's history
    $apiModel = $factory->createModel('Order', 'Api', ['ignore_request' => true]);
    $apiItem = $apiModel->getApiItem($orderId);
    $history = \is_array($apiItem->history ?? null) ? $apiItem->history : [];
    $kinds = array_count_values(array_column($history, 'kind'));
    $check('[I2] two status changes are published', $kinds['status_change'] ?? 0, 2);
    $check('[I2] and the e-mail sent again', $kinds['status_email_again'] ?? 0, 1);
    $notes = array_values(array_filter(array_column($history, 'note')));
    $check('[I2] with the notes to the customer', $notes, [$againNote, $statusNote]);
    $firstMove = array_values(array_filter($history, static fn (array $h): bool => $h['kind'] === 'status_change' && $h['note'] === $statusNote))[0] ?? [];
    $check('[I2] the change says it e-mailed the customer', $firstMove['customer_emailed'] ?? null, true);
    $check('[I2] and its statuses by id and name', ($firstMove['from_status']['id'] ?? 0) === $initial && ($firstMove['to_status']['id'] ?? 0) === $target && ($firstMove['to_status']['name'] ?? '') !== '', true);
    $check('[I2] the internal note is nowhere in the history', str_contains(json_encode($history, JSON_UNESCAPED_UNICODE), $internal), false);
    $check('[I2] no entry names who on staff did it', str_contains(json_encode($history), '"actor"') || str_contains(json_encode($history), 'employee'), false);

    // S4: the order screen's form, posted as a browser posts it with the e-mail box unticked: the key is not there.
    $screen = static function () use ($model, $orderId): array {
        $subject = $model();
        $subject->setState('order.id', $orderId);

        return [$subject, $subject->getForm([], false)];
    };
    $posted = ['id' => $orderId, 'id_order_status' => (string) $target, 'status_note' => ''];

    [$subject, $form] = $screen();
    $check('[S4] the order screen\'s form carries the e-mail box', $form !== false && $form->getField('status_notify') !== false, true);
    $valid = $form !== false ? $subject->validate($form, $posted) : false;
    $app->getMessageQueue(true);
    $check('[S4] a posting without the box is valid', \is_array($valid), true);
    $check('[S4] and reaches save() as an explicit no', \is_array($valid) && \array_key_exists('status_notify', $valid) ? $valid['status_notify'] : null, 0);

    [$ticked, $tickedForm] = $screen();
    $tickedValid = $tickedForm !== false ? $ticked->validate($tickedForm, $posted + ['status_notify' => '1']) : false;
    $app->getMessageQueue(true);
    $check('[S4] the ticked box reaches save() as a yes', \is_array($tickedValid) ? ($tickedValid['status_notify'] ?? null) : null, 1);

    $tasksBefore = array_map('intval', array_column($emailTasks($orderId), 'id'));
    $saved = \is_array($valid) && $subject->save($subject->prefillData($orderId, $valid));
    $app->getMessageQueue(true);
    $check('[S4] the save is accepted', $saved, true);
    $check('[S4] the order moved', OrderModel::persistedStatus($orderId), $target);

    $quiet = $rowsOf($orderId, 'order.status_changed')[0] ?? null;
    $quietContext = $quiet ? (json_decode((string) $quiet->context, true) ?: []) : [];
    $check('[S4] it is a new record', $quiet && (int) $quiet->id !== (int) ($back->id ?? 0), true);
    $check('[S4] that says the customer is not e-mailed', $quietContext['customer_emailed'] ?? null, false);
    $check('[S4] the History line says so', $quiet ? str_contains(OrderHistoryHelper::line($quiet, $order), 'The customer is not e-mailed about it.') : false, true);

    $forCustomer = [];

    foreach ($emailTasks($orderId) as $task) {
        if (\in_array((int) $task['id'], $tasksBefore, true)) {
            continue;
        }

        echo $taskReport($task);

        if (!empty($task['payload']['customer']) || !empty($task['payload']['customer_asked']) || $unitOf($task, $customerUnit) !== null) {
            $forCustomer[] = (int) $task['id'];
        }
    }

    $check('[S4] no e-mail single of the change is for the customer', $forCustomer, []);

    // S5: the API's model, the same posting: a key left out says nothing.
    $apiSubject = $factory->createModel('Order', 'Api', ['ignore_request' => true]);
    $apiSubject->setState('order.id', $orderId);
    $apiForm = $apiSubject->getForm([], false);
    $apiValid = $apiForm !== false ? $apiSubject->validate($apiForm, ['id' => $orderId, 'id_order_status' => (string) $initial]) : false;
    $app->getMessageQueue(true);
    $check('[S5] the API\'s posting without the key is valid', \is_array($apiValid), true);
    $check('[S5] and the key stays out: the status decides', \is_array($apiValid) && \array_key_exists('status_notify', $apiValid), false);
} finally {
    // Teardown: only this run's own rows.
    if ($orderId > 0) {
        foreach (['alfa_order_activity_log' => 'id_order', 'alfa_inventory_effect_outbox' => 'order_id'] as $table => $column) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE `{$column}` = {$orderId}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_outbound_deliveries` WHERE topic LIKE 'order.%' AND subject_id = {$orderId}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id = {$orderId}")->execute();
        OrderNotifications::forget($db, [$orderId]);
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = {$orderId}")->execute();

        // The staff notice this run's failed singles raised, when none stood before; a notice that stood stays.
        if ($attentionBefore === 0) {
            $db->setQuery("DELETE FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(TaskAttention::KEY))->execute();
        }
    }

    $app->loadIdentity(new User(0));
}

$closing = $census();
$residue = [];

foreach ($opening as $table => $count) {
    if ($closing[$table] !== $count && !BackgroundTables::owns(table: $table, prefix: $p)) {
        $residue[] = $table . ': ' . $count . ' -> ' . $closing[$table];
    }
}

// The queue, the bells and the action log are written by the shop meanwhile: the run's own rows in them are counted.
if ((int) $orderId > 0) {
    $left = [
        'tasks about the run\'s order' => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = " . (int) $orderId)->loadResult(),
        'notifications about the run\'s order' => OrderNotifications::left($db, [(int) $orderId]),
        'the attention notice the run raised' => $attentionBefore === 0
            ? (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote(TaskAttention::KEY))->loadResult()
            : 0,
        'action log rows of the run\'s order' => (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id = " . (int) $orderId . ' AND log_date >= ' . $db->quote($began),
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

echo "\n", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);

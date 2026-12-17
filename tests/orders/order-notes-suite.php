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
 *   [S2] ★ the e-mail single attempted the customer at test@easylogic.gr, mail being off for the run: the attempt is
 *        recorded with its reason (would send), and the failure is on the History.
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
 *   [T1] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under
 *        the shop's prefix, no table was made there, and the media folders and the download store hold the files they
 *        held; no statement of the run named a table outside its prefix (IsolatedRun::refused()).
 *
 * Fixtures: two order statuses of the run's own, the initial one and the one the order is moved to, with the shipped
 * customer e-mail texts, the statuses the run took from the shop unpublished beside them (harness OwnStatuses, in the
 * run's status tables; the e-mail singles are run in this process); one disposable guest order of this run's own,
 * with no lines, whose customer address is test@easylogic.gr. Its singles and the notices they raise (the staff notice
 * a failed single raises among them) are rows of the run's queue and bells: no visitor takes them. No stock is touched.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows, the accounts, the addresses, the orders and the queue empty; Joomla's other
 * tables empty. A statement that names a table outside the run's prefix is refused and counted. The order, its
 * history and the run's Super User are written to the run's tables; the run's drop takes them, the one end there is.
 * Mail is off for the run, and nothing reaches the mailer (harness MailOff): the e-mail the run would send is proved by
 * its attempt, recorded with the reason.
 *
 * Every entry the run's orders are given is read as the order's History tab reads it: [HL], none is left in the
 * words it was stored with (harness HistoryLines).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-notes-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDocuments;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEvent;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStock;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HistoryLines.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: every table an order reaches under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows, the rest empty;
// Joomla's other tables empty. The configuration names the run's prefix from here.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zordernotes', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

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

// Mail off: the attempt is recorded as on a site with mail off, which is the "would send" record.
MailOff::engage();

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
echo "  mail: OFF for this run, the attempt is recorded (would send)\n\n";

// The census, for the no-side-effect proof: every table of the shop's and its files, on a connection of its own, by
// the shop's own prefix.
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);

$opening = $census();

// The operator: a Super User of the run's own, who may edit and move orders.
$operatorId = OwnShop::superUser($db, 'order-notes');

if ($operatorId <= 0) {
    echo "  no Super User to act as; nothing run\n";
    exit(1);
}

$app->loadIdentity(new User($operatorId));

// The statuses, the run's own and the only published ones (OwnStatuses::alone): where the order starts, the initial
// status, and the one it is moved to, with the shipped customer e-mail texts so the e-mail has something to carry.
OwnStatuses::alone($db);
$initial = OwnStatuses::make($db, 'order-notes initial', ['is_initial' => 1]);
$target = OwnStatuses::make($db, 'order-notes moved', [], [
    'email_positions_customer' => (string) json_encode(EmailService::defaultsForLanguage(layoutId: 'emails.order.default', langTag: 'en-GB')),
]);
$defaultTag = strtolower(str_replace('-', '_', (string) \Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper::getDefaultLanguageCode()));

echo '  statuses: from #', $initial, ' to #', $target, "\n\n";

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

$customerUnit = 'customer:test@easylogic.gr';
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
        'customer_email' => 'test@easylogic.gr',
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
    $check('[S2] the single attempted the customer at test@easylogic.gr', $unit !== null, true);

    $check('[S2] would send: the attempt failed for mail off, with the reason', str_starts_with((string) ($unit['error'] ?? ''), 'Sending mail is switched off'), true);
    $check('[S2] the failure is on the History', \count($rowsOf($orderId, 'order.email_failed')) >= 1, true);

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
    $statusNames = AlfaHelper::getOrderStatuses();
    $check('[A1] ★ the History line says who sent what again, to the status by its name, with the note', $again ? OrderHistoryHelper::line($again, $order) : '', sprintf(
        'Staff sent the e-mail for the status %s again, with the note: %s (task #%d).',
        $statusNames[$initial]->name,
        $againNote,
        $againTask,
    ));

    // H1: the pieces of a task's sentence that name a status
    $pieces = [
        OrderStock::class => ['the stock movement for the status %s', ['to' => $target]],
        OrderDocuments::class => ['the documents for the status %s', ['status' => $target]],
        OrderStatusEvent::class => ['the plugin reactions to the status %s', ['to' => $target]],
    ];
    $lineOf = static fn (array $piece): string => OrderHistoryHelper::line((object) [
        'id' => 1,
        'event' => 'order.task_resolved',
        'summary' => 'the stored summary',
        'context' => json_encode(['task' => 7, 'text' => ['key' => 'COM_ALFA_ORDER_TASK_RESOLVED', 'args' => [$piece, 7, 'done by hand']]]),
    ], $order);

    foreach ($pieces as $class => [$said, $payload]) {
        $piece = (new \ReflectionMethod($class, 'what'))->invoke((new \ReflectionClass($class))->newInstanceWithoutConstructor(), $payload);
        $line = static fn (string $status): string => 'Task #7 (' . sprintf($said, $status) . ') was marked resolved: done by hand';
        $check('[H1] ★ ' . $piece['key'] . ': the status by its name, read when the line is shown; in a line kept before, which holds its number, too; by its number once it is gone', [
            $lineOf($piece),
            $lineOf(['args' => [$target]] + $piece),
            $lineOf(['args' => [['status' => 999999999]]] + $piece),
            $lineOf(['args' => [999999999]] + $piece),
        ], [$line($statusNames[$target]->name), $line($statusNames[$target]->name), $line('#999999999'), $line('#999999999')]);
    }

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
    $check('[A1] the single attempted the customer at test@easylogic.gr', $againUnit !== null, true);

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

    // The view by the name its file has, which the autoloader finds it by (the class is declared JsonApiView).
    $orderView = 'Alfa\\Component\\Alfa\\Api\\View\\Orders\\JsonapiView';
    $view = new \ReflectionProperty($orderView, 'fieldsToRenderItem');
    $check('[I1] the API renders the note for one order, as the order screen shows it', \in_array('note', $view->getDefaultValue(), true), true);
    $list = new \ReflectionProperty($orderView, 'fieldsToRenderList');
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
    $app->loadIdentity(new User(0));
}

$counted = BackgroundTables::judge(before: $opening, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($opening) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[HL] ★ every entry the run\'s orders were given reads on the History tab in the reader\'s language, none in its stored words (harness HistoryLines)', HistoryLines::unsaid(db: $db), []);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\n", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);

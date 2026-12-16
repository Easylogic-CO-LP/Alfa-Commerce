<?php

/**
 * A STATUS AN ORDER MAY NOT ENTER IS SAID TO STAFF IN THEIR OWN LANGUAGE: THE STATUS BY ITS NAME, THE AMOUNT IN THE
 * ORDER'S MONEY AND WHAT TO DO, WHEREVER THE CHANGE IS ASKED.
 *
 *   [F0] the fixtures: an order of 12.40 in the run's own open status, nothing paid.
 *   [R1] ★ a status that requires payment, while money is due: refused naming the status, the amount due and the two
 *        ways out; before the order is saved (the order form and the orders list's status select, which save the order
 *        through the same model), and over REST (409). The order keeps its status.
 *   [R2] ★ the same, met by the move itself once the order was saved: the message says the status was not changed, names
 *        the status the order is in, and adds the reason as a sentence of its own.
 *   [R3] ★ a status that is not published, one that no longer exists and none at all: each its own sentence, for an
 *        order and for an order that is being created; that one may not start in a status that requires payment either,
 *        and no order is made.
 *   [R4] ★ an order that is gone and one that is busy: the move keeps the reason for its caller.
 *   [R5] a move that has nothing to refuse (the order is in the status already) keeps no reason; a status that asks for
 *        nothing is entered, and no reason stays from the refusal before it.
 *   [H1] ★ the order's history keeps the refusal as a text each reader reads in his own language: the status's name in
 *        the reader's language, whatever language the one who met it reads. An entry of an earlier version, which kept
 *        the reason as words, reads those words. The Details box shows words, never the stored keys. The reading in
 *        Greek needs Joomla's Greek pack; without it that one arm is a SKIP line.
 *   [H2] ★ a stock movement that was not made reads on the history with its reason and what brings the movement: still
 *        owed, refused for a line with no stock identity, refused by a stock plugin. An entry of an earlier version,
 *        which kept the reason as written, shows its stored summary.
 *   [H3] ★ the work that follows a change and failed reads on the history with the status by its name.
 *   [N1] ★ a status is named to staff by the name they gave it (the status tables keep it per language), and by its
 *        number only when it has none or is gone.
 *   [T1] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under the
 *        shop's prefix, and no statement of the run named a table outside its prefix (IsolatedRun::refused()).
 *
 * THE RUN. The suite and its REST requests run on tables of their own (harness IsolatedRun; ApiCallWorker adopts the
 * run): every table an order reaches under the run's prefix, the configuration with the shop's rows, the orders empty.
 * Greek is a content language of the run whatever the shop's are: its row in the run's languages, its tables made by
 * the component's Resync languages. The statuses (OwnStatuses, quiet), the product (OwnProduct, tracking no stock), the
 * order and the Super User are rows of the run; the run's drop takes them. Mail is off (MailOff).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/status-refusals-suite.php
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
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

foreach (['IsolatedRun', 'OwnShop', 'OwnStatuses', 'OwnProduct', 'BackgroundTables', 'MailOff', 'ApiCall', 'Languages'] as $harness) {
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/' . $harness . '.php';
}

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\OrderHistoryHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\SyncHelper;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun).
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zstatusref', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

// Greek, a published content language of the run, before anything reads the languages.
$runDb = $container->get('DatabaseDriver');
$runDb->setQuery(
    'INSERT INTO #__languages (asset_id, lang_code, title, title_native, sef, image, description, metakey, metadesc, sitename, published, access, ordering)'
    . " SELECT 0, 'el-GR', 'Greek', 'Ελληνικά', 'zs" . bin2hex(random_bytes(3)) . "', '', '', '', '', '', 1, 1, COALESCE(MAX(ordering), 0) + 1 FROM #__languages"
    . ' ON DUPLICATE KEY UPDATE published = 1',
)->execute();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
MailOff::engage();

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    $said = static fn (mixed $value): string => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo "  FAIL  {$what}\n        got  ", $said($got), "\n        want ", $said($want), "\n";
};

echo "A status an order may not enter, said to staff\n", str_repeat('=', 70), "\n";

$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$opening = $census();

// The run's own Super User, who makes the requests as well.
$operator = OwnShop::superUser($db, 'status-refusals');
$app->loadIdentity(new User($operator));
$api = ApiCall::signedIn($isolated->db, (string) $app->get('secret'), $operator);
$actor = (string) (new User($operator))->name;

$synced = SyncHelper::syncLanguageSchema();
$check('fixture: Greek is a content language of the run, with its table of the statuses\' names', [
    $synced['errors'], \in_array('el_gr', MultilingualHelper::getLanguageTags(), true), MultilingualHelper::hasLanguageTable(tableName: '#__alfa_orders_statuses', langTag: 'el-GR'),
], [[], true, true]);

// The statuses: where the order starts; one that asks for a paid order, its Greek name its own; one not published; one
// that asks for nothing.
$run = 'SR' . strtoupper(bin2hex(random_bytes(3)));
OwnStatuses::alone($db);
$open = OwnStatuses::make($db, $run . ' open', ['is_initial' => 1]);
$paid = OwnStatuses::make($db, $run . ' paid "first"', ['requires_paid' => 1]);
$hidden = OwnStatuses::make($db, $run . ' hidden', ['state' => 0]);
$free = OwnStatuses::make($db, $run . ' free');
$missing = 2000000000;
$db->setQuery("UPDATE `{$p}alfa_orders_statuses_el_gr` SET name = " . $db->quote($run . ' πληρωμένη') . ' WHERE id_orderstatus = ' . $paid)->execute();

$factory = $app->bootComponent('com_alfa')->getMVCFactory();
$model = static fn (): OrderModel => $factory->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** The words the operator is told by what is run: the message queue's texts, by their type. */
$told = static function (callable $work) use ($app): array {
    $app->getMessageQueue(true);
    $answer = $work();

    return [$answer, array_map(static fn (array $one): string => $one['type'] . ': ' . $one['message'], $app->getMessageQueue(true))];
};
/** A save of the order model: its answer, the model's error, which the form and the list print, and what it queued. */
$saves = static function (array $data) use ($told, $model): array {
    $orders = $model();
    [$saved, $messages] = $told(static fn (): bool => (bool) $orders->save($data));
    $error = (string) $orders->getError();

    return [$saved, $error !== '' ? ['error: ' . $error, ...$messages] : $messages];
};
/** One status asked of an order as the order form and the orders list save it. */
$save = static fn (int $order, int $status): array => $saves($model()->prefillData($order, ['id_order_status' => $status]));
/** The order's entries of one event, newest first. */
$entries = static fn (int $order, string $event): array => $db->setQuery(
    "SELECT * FROM `{$p}alfa_order_activity_log` WHERE id_order = {$order} AND event = " . $db->quote($event) . ' ORDER BY id DESC',
)->loadObjectList() ?: [];
/** What a move keeps for its caller, in words; null when it keeps no reason. */
$kept = static fn (Transition $move): ?string => $move->refusal() === null ? null : NotificationText::read($move->refusal());
$html = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

try {
    $product = OwnProduct::make($db, $run);
    $order = (int) OrderCreator::create(draft: [
        'id_user' => 0, 'customer_name' => $run, 'customer_email' => 'test@easylogic.gr', 'customer_is_guest' => 1, 'id_order_status' => $open,
        'id_address_delivery' => 0, 'id_address_invoice' => 0, 'source' => 'backend', 'created_by' => $operator, 'actor_name' => $run,
        'allow_empty' => true, 'lines' => [],
    ])->orderId;
    $line = $api->request('POST', "v1/alfa/orders/{$order}/lines", ['id_item' => $product, 'quantity' => 1, 'custom_unit_price_tax_incl' => '12.40'], raw: true);
    $due = Money::of(12.4, Currency::loadById((int) $db->setQuery("SELECT id_currency FROM `{$p}alfa_orders` WHERE id = {$order}")->loadResult()))->format();

    $check('[F0] the order of 12.40 is in the run\'s open status, and the whole of it is due', [
        (int) $line['status'], OrderModel::persistedStatus($order), round((float) OrderFacts::forOrder($order)->balance, 2),
    ], [200, $open, 12.4]);

    // ── R1 ──────────────────────────────────────────────────────────────────
    echo "R1 a status that requires payment\n";
    $reason = 'the status "' . $run . ' paid "first"" requires payment, and ' . $due . ' is still due. Record the payment, or choose another status';

    $check('[R1] ★ the order form and the orders list\'s status select: the order is not saved, the reason names the status, the amount and what to do', $save($order, $paid), [
        false, ['error: ' . $html('The order was not saved: ' . $reason . '.')],
    ]);

    $refused = $api->request('POST', "v1/alfa/orders/{$order}/status", ['id_order_status' => $paid], raw: true);
    $check('[R1] ★ over REST: 409, the order and both statuses by their names, then the same reason', [
        (int) $refused['status'], ApiCall::errorTitle($refused), OrderModel::persistedStatus($order),
    ], [409, 'Order #' . $order . ' was not moved from ' . $run . ' open to ' . $run . ' paid "first": ' . $reason . '.', $open]);

    // ── R2 ──────────────────────────────────────────────────────────────────
    echo "R2 the same, met by the move itself\n";
    $subject = $model();
    [, $messages] = $told(static fn (): mixed => (new ReflectionMethod($subject, 'applyStatusChange'))->invoke($subject, $order, $open, $paid));
    $check('[R2] ★ the order details were saved, the status was not changed: the status the order is in by its name, then the reason as a sentence', $messages, [
        'error: The order details were saved, but the status was NOT changed. The order is currently in ' . $run . ' open. ' . $html('The' . substr($reason, 3) . '.'),
    ]);

    // ── R3 ──────────────────────────────────────────────────────────────────
    echo "R3 a status no order can be in\n";
    $unpublished = 'the status "' . $run . ' hidden" is not published. Publish it, or choose another status';
    $gone = 'order status #' . $missing . ' no longer exists; choose another status';
    $none = 'no status was chosen; choose the order\'s status';

    $check('[R3] ★ one that is not published, one that no longer exists, none at all, asked of the order', [
        $save($order, $hidden), $save($order, $missing), $save($order, 0),
    ], array_map(static fn (string $why): array => [false, ['error: ' . $html('The order was not saved: ' . $why . '.')]], [$unpublished, $gone, $none]));
    $unpaidNew = 'the status "' . $run . ' paid "first"" requires payment, and an order that is being created has none yet. Choose another status, and change it once the payment is recorded';
    $check('[R3] ★ the same for an order that is being created, and one that requires payment: the order has none yet; one that asks for nothing is accepted', [
        Transition::refusalReason(orderId: 0, toStatusId: $hidden), Transition::refusalReason(orderId: 0, toStatusId: $missing),
        Transition::refusalReason(orderId: 0, toStatusId: 0), Transition::refusalReason(orderId: 0, toStatusId: $paid), Transition::refusalReason(orderId: 0, toStatusId: $free),
    ], [$unpublished, $gone, $none, $unpaidNew, null]);
    $held = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_orders`")->loadResult();
    $before = $held();
    $check('[R3] ★ an order created on the order form in a status that requires payment: refused with that reason, and no order is made (over REST: order-one-call-rest-suite OC22)', [
        $saves(['id' => 0, 'id_order_status' => $paid]), $held() - $before,
    ], [[false, ['error: ' . $html('The order was not saved: ' . $unpaidNew . '.')]], 0]);
    $check('[R3] a status is a valid target by the same rule', array_map(Transition::isValidTarget(...), [$open, $paid, $hidden, $missing, 0]), [true, true, false, false, false]);
    $refused = $api->request('POST', "v1/alfa/orders/{$order}/status", ['id_order_status' => $hidden], raw: true);
    $check('[R3] ★ over REST the one that is not published: 409 with the same reason', [(int) $refused['status'], ApiCall::errorTitle($refused)], [
        409, 'Order #' . $order . ' was not moved from ' . $run . ' open to ' . $run . ' hidden: ' . $unpublished . '.',
    ]);

    // ── R4 ──────────────────────────────────────────────────────────────────
    echo "R4 an order that is gone, and one that is busy\n";
    $lost = Transition::for($missing)->to($free);
    $moved = $lost->save();
    $check('[R4] ★ an order that is gone: the move keeps the reason', [$moved, $kept($lost)], [false, 'order #' . $missing . ' no longer exists']);

    $busy = Transition::for($order)->to($free);
    (new ReflectionMethod($busy, 'busy'))->invoke($busy, new ExecutionFailureException('UPDATE', 'Lock wait timeout exceeded', 1205), true, $open);
    $check('[R4] ★ a busy order: the move keeps the sentence the payments and the shipments of a busy order use', [$kept($busy), $busy->refusedBusy()], [
        NotificationText::read(NotificationText::of('COM_ALFA_REFUSE_ORDER_BUSY', $order)), true,
    ]);

    // ── H1 ──────────────────────────────────────────────────────────────────
    echo "H1 the refusal on the order's history\n";
    $shown = $model()->getItem($order);
    $record = array_values(array_filter($entries($order, 'order.transition_refused'), static fn (object $one): bool => (int) (json_decode((string) $one->context, true)['to'] ?? 0) === $paid));
    $lineWant = 'Status change from ' . $run . ' open to ' . $run . ' paid "first" by ' . $actor . ' refused: ' . $reason . '.';
    $check('[H1] ★ two refusals are on the history, the REST call\'s and the move\'s: each with both statuses by their names, who asked and the reason', array_map(
        static fn (object $one): string => OrderHistoryHelper::line(entry: $one, order: $shown),
        $record,
    ), [$lineWant, $lineWant]);
    $check('[H1] the stored summary keeps the statuses\' numbers and the reason in the record\'s English', (string) ($record[0]->summary ?? ''), 'Refused ' . $open . ' -> ' . $paid . ': ' . $reason);

    $context = json_decode((string) ($record[0]->context ?? '{}'), true) ?: [];
    $names = [];

    foreach (MultilingualHelper::getLanguageTags() as $code) {
        $language = MultilingualHelper::normaliseTag($code);
        $names[$language] = $language === 'el_gr' ? $run . ' πληρωμένη' : $run . ' paid "first"';
    }

    $stored = (array) ($context['reason']['nt'] ?? []);
    $storedNames = (array) ($stored['args'][0]['ml'] ?? []);
    ksort($names);
    ksort($storedNames);
    $check('[H1] ★ the entry keeps the reason as its language key with the status\'s name in every content language of the shop and the amount, so each reader reads it in his own', [
        $stored['key'] ?? null, $storedNames, $stored['args'][1] ?? null,
    ], ['COM_ALFA_REFUSE_STATUS_UNPAID', $names, $due]);

    $details = OrderHistoryHelper::details($context);
    $check('[H1] ★ the Details box says the reason in words, with no stored key', [
        \in_array($reason, array_column($details, 1), true), str_contains((string) json_encode($details), 'COM_ALFA_REFUSE'),
    ], [true, false]);

    // A Language of this process reads its pack where the process booted: the site's root.
    if (Languages::packInstalled('el-GR', JPATH_BASE)) {
        $was = $app->getLanguage();
        $reader = new Language('el-GR', false);
        $reader->load('com_alfa', JPATH_ADMINISTRATOR);
        $app->loadLanguage($reader);
        Factory::$language = $reader;

        try {
            $read = NotificationText::read(NotificationText::unpack($context['reason'] ?? null));
        } finally {
            $app->loadLanguage($was);
            Factory::$language = $was;
        }

        $check('[H1] ★ a Greek reader reads the status by its Greek name, though the one who met the refusal reads English', [str_contains($read, $run . ' πληρωμένη'), str_contains($read, 'paid "first"')], [true, false]);
    } else {
        echo "  SKIP [H1] the reading in Greek: Joomla's Greek pack is not installed here\n";
    }

    $earlier = (object) ['id' => 0, 'id_employee' => $operator, 'event' => 'order.transition_refused', 'summary' => 'Refused', 'created' => gmdate('Y-m-d H:i:s'), 'context' => (string) json_encode([
        'from' => $open, 'to' => $paid, 'reason' => 'status ' . $paid . ' requires payment and 12.40 is still due', 'actor' => 'user:' . $operator,
    ])];
    $check('[H1] an entry that kept the reason as words reads those words', OrderHistoryHelper::line(entry: $earlier, order: $shown),
        'Status change from ' . $run . ' open to ' . $run . ' paid "first" by ' . $actor . ' refused: status ' . $paid . ' requires payment and 12.40 is still due.');

    // ── H2, H3 ──────────────────────────────────────────────────────────────
    echo "H2, H3 the stock movement that was not made, and the work that failed after a change\n";
    $report = new ReflectionMethod(Transition::class, 'reportStockDeferred');
    $why = NotificationText::key('COM_ALFA_INVENTORY_FAILED_DATABASE');
    $said = NotificationText::readParameter($why);
    $between = 'from ' . $run . ' open to ' . $run . ' free: ';
    $lines = [];

    foreach ([
        'COM_ALFA_NOTIFY_STOCK_ORDER_MSG' => [false, false],
        'COM_ALFA_NOTIFY_STOCK_ORDER_REFUSED_MSG' => [true, false],
        'COM_ALFA_NOTIFY_STOCK_ORDER_LISTENER_REFUSED_MSG' => [true, true],
    ] as $noticeKey => [$forGood, $byListener]) {
        $report->invokeArgs(null, [
            'orderId' => $order, 'oldStatusId' => $open, 'toStatusId' => $free, 'reason' => 'Inventory: in the record\'s words', 'refused' => $forGood,
            'notice' => $why, 'noticeKey' => $noticeKey, 'byListener' => $byListener,
        ]);
        $entry = $entries($order, 'order.stock_failed')[0];
        $lines[] = OrderHistoryHelper::line(entry: $entry, order: $shown);
    }

    $check('[H2] ★ still owed; refused for a line with no stock identity; refused by a stock plugin: each with the reason and what brings the movement', $lines, [
        'Stock was not moved for the change ' . $between . $said . ' The order still owes the movement: Apply outstanding stock movements, in Background, applies it.',
        'Stock was not moved for the change ' . $between . $said . ' If a stock identity can still be recorded for the product on the Inventory audit page, the movement is queued again once it is.',
        'A stock plugin refused the stock movement of the change ' . $between . $said . ' Once the plugin allows it, a new status that changes the order\'s stock claim queues it again.',
    ]);
    $check('[H2] the stored summary keeps the stock service\'s own words', str_contains((string) $entries($order, 'order.stock_failed')[0]->summary, 'Inventory: in the record\'s words'), true);

    $earlier = (object) ['id' => 0, 'id_employee' => 0, 'event' => 'order.stock_failed', 'summary' => 'Stock effect as an earlier version wrote it', 'created' => gmdate('Y-m-d H:i:s'),
        'context' => (string) json_encode(['from' => $open, 'to' => $free, 'error' => 'Inventory: as written', 'refused' => false])];
    $check('[H2] an entry that kept the reason as written shows its stored summary', OrderHistoryHelper::line(entry: $earlier, order: $shown), 'Stock effect as an earlier version wrote it');

    OrderModel::logOrderActivity($order, 'order.status_followup_failed', 'The order reached status ' . $free . ', but the processing that follows it failed.', [
        'text' => ['key' => 'COM_ALFA_ORDER_HISTORY_STATUS_FOLLOWUP_FAILED', 'args' => [['status' => $free]]], 'from' => $open, 'to' => $free, 'persisted' => $free,
    ]);
    $check('[H3] ★ the work after a change failed: the status by its name and where the reason is', OrderHistoryHelper::line(entry: $entries($order, 'order.status_followup_failed')[0], order: $shown),
        'The order entered the status ' . $run . ' free, but the work that follows the change failed. The reason is in the orders log.');

    // ── R5, N1 ──────────────────────────────────────────────────────────────
    echo "R5, N1 nothing to refuse, and the names\n";
    $move = Transition::for($order)->to($paid);
    $first = [$move->save(), $kept($move) !== null];
    $same = Transition::for($order)->to($open);
    $second = [$same->save(), $kept($same)];
    $move->to($free);
    $third = [$move->save(), $kept($move), OrderModel::persistedStatus($order)];
    $check('[R5] a refusal, then the status the order is in already, then one that asks for nothing: only the first keeps a reason, and the order moves', [$first, $second, $third], [[false, true], [false, null], [true, null, $free]]);
    $check('[N1] ★ a status by the name staff gave it; gone, by its number', [OrderStatusHelper::name($paid), OrderStatusHelper::name($missing)], [$run . ' paid "first"', '#' . $missing]);
} catch (Throwable $e) {
    $fail++;
    echo '  FAIL  stopped: ', $e::class, ': ', $e->getMessage(), ' (', basename($e->getFile()), ':', $e->getLine(), ")\n";
} finally {
    $app->loadIdentity(new User(0));
}

$counted = BackgroundTables::judge(before: $opening, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held, and no table was made there' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nstatus refusals: ", $pass, ' passed, ', $fail, " failed\n";
exit($fail > 0 ? 1 : 0);

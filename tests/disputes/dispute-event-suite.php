<?php

/**
 * onAlfaDisputeChanged is told once for each committed save of a dispute of a live order, and never for an order
 * deleted before its task ran; no waiting task of a deleted order does its work.
 *
 * [E1] a dispute recorded on a live order writes order.dispute_event, which calls the listener once with the record and
 *      ends done
 * [E2] the same task waiting while its order is deleted (the order and its dispute removed in the transaction that
 *      wrote it, as the order's delete removes them) ends done without calling the listener, one line in its history
 *      saying the order no longer exists, said so in English
 * [E3] every task an order's change owes, each waiting while its order is deleted, ends the same way: done, one line in
 *      its history that the order no longer exists, and nothing done: the order's timeline, payments, downloads, stock
 *      obligations, notices and other tasks read as before, and no status or dispute listener is called
 *
 * The suite runs whole on tables of its own (DisputeKit on a run, word zdev, harness IsolatedRun): its orders, their
 * disputes, tasks and history, and the two transactions of its own that write a task and delete its order, are on the
 * run's tables, dropped at its end; the census reads every table of the shop on the shop's prefix, and no statement of
 * the run may name one. The listeners are closures of the run's own on the shared dispatcher, there only for this
 * process. Run where the disputes suites run (tests/disputes, with DisputeKit.php), as the site user, from the site's
 * root:
 *
 *   php administrator/components/com_alfa/tests/disputes/dispute-event-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require_once __DIR__ . '/DisputeKit.php';

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Event\Payments\DisputeChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDisputeEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDisputeEvent;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDocuments;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDocumentStock;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderEntitlements;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderPlacementEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEvent;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStock;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderTaskHandler;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\PaymentAutomation;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\PaymentRefundFlip;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\ShipmentAutomation;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;

$k = new DisputeKit('dispute-event', run: 'zdev');
$db = $k->db;
$p = $k->p;

/** @var list<array{0: int, 1: int, 2: string}> $heard Each call: [order, dispute, the record's state]. */
$heard = [];
Factory::getApplication()->getDispatcher()->addListener(DisputeChangedEvent::NAME, static function (DisputeChangedEvent $event) use (&$heard): void {
    $heard[] = [$event->getOrderId(), $event->getDisputeId(), (string) $event->getDispute()->state];
});

// A task as stored, with its history as [outcome, unit] lines.
$task = static function (int $id) use ($db, $p): array {
    $row = $db->setQuery("SELECT state, history FROM `{$p}alfa_tasks` WHERE id = {$id}")->loadAssoc();

    return $row === null ? [] : [
        (string) $row['state'],
        array_map(static fn (array $entry): array => [(string) ($entry['outcome'] ?? ''), $entry['unit'] ?? null], Tasks::decodeHistory($row['history'])),
    ];
};

// [E1]
[$order, $payment] = $k->paidOrder();
$verdict = DisputeKit::attempt(static fn () => DisputeLedger::for(paymentId: $payment, reference: '', writer: $k->staff())
    ->open()
    ->amount(amount: '10.00', currency: $k->code())
    ->save());
$disputeId = $verdict instanceof DisputeVerdict ? $verdict->disputeId : 0;
$told = $k->tasks($order, OrderDisputeEvent::NAME);
$toldId = (int) ($told[0]['id'] ?? 0);
$k->check('[E1] a dispute recorded on a live order: its order.dispute_event calls the listener once with the record and ends done', [
    $disputeId > 0, \count($told), $heard, $task($toldId),
], [
    true, 1, [[$order, $disputeId, 'open']], ['done', [['done', 'closure'], ['done', null]]],
]);

// Without E1's task there is no payload to wait with: the run ends on E1's red.
if ($toldId <= 0) {
    $k->finish();
}

// [E2]
$payload = json_decode((string) $told[0]['payload'], true) ?: [];
$waiting = DisputeKit::attempt(static function () use ($db, $p, $order, $payload): int {
    $db->transactionStart(true);

    try {
        $id = BackgroundWork::core()->task(OrderDisputeEvent::NAME)->about('order', $order)->with($payload)->enqueue()->id;
        $db->setQuery("DELETE FROM `{$p}alfa_order_disputes` WHERE id_order = {$order}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = {$order}")->execute();
        TransactionState::commitLevel($db);
    } catch (\Throwable $e) {
        TransactionState::rollBackLevel(db: $db, failure: $e);

        throw $e;
    }

    return $id;
});
$english = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage('en-GB');
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$k->check('[E2] the task waiting while its order is deleted ends done without calling the listener, one history line saying why', [
    \is_int($waiting) && $waiting > $toldId,
    $task(\is_int($waiting) ? $waiting : 0),
    $heard,
    $english->_('COM_ALFA_TASKS_OUTCOME_' . strtoupper(OrderTaskHandler::OUTCOME_ORDER_GONE)),
], [
    true,
    ['done', [[OrderTaskHandler::OUTCOME_ORDER_GONE, null], ['done', null]]],
    [[$order, $disputeId, 'open']],
    'not run, the order no longer exists',
]);

// [E3]
$heardStatus = 0;
Factory::getApplication()->getDispatcher()->addListener('onOrderStatusChange', static function () use (&$heardStatus): void {
    $heardStatus++;
});
[$gone, $gonePayment, $goneMethod] = $k->paidOrder();
$quiet = $k->status;
// What each task is written with by the change that owes it: enough for its work, were the order there.
$waitingOf = [
    OrderStatusEmail::NAME => ['status' => $quiet],
    OrderPlacementEmail::NAME => ['status' => $quiet],
    OrderStatusEvent::NAME => ['from' => $quiet, 'to' => $quiet],
    OrderStock::NAME => ['from' => $quiet, 'to' => $quiet],
    OrderDocuments::NAME => ['status' => $quiet],
    OrderEntitlements::NAME => [],
    OrderDocumentStock::NAME => ['document' => 0],
    PaymentAutomation::NAME => ['payment' => $gonePayment, 'method' => $goneMethod, 'from' => 'pending', 'to' => 'completed', 'order_status' => $quiet],
    ShipmentAutomation::NAME => ['shipment' => 0, 'method' => 0, 'from' => '', 'to' => 'shipped', 'order_status' => $quiet],
    PaymentRefundFlip::NAME => ['payment' => $gonePayment],
    OrderDisputeEmail::NAME => ['dispute' => $disputeId, 'state' => 'open'],
    OrderDisputeEvent::NAME => $payload,
];
// What the order's tasks could have done: read before they are written and after they ran.
$traces = static function (array $ours) use ($db, $p, $gone): array {
    $count = static fn (string $sql): int => (int) $db->setQuery($sql)->loadResult();
    $notOurs = $ours === [] ? '' : ' AND id NOT IN (' . implode(',', array_map('intval', $ours)) . ')';

    return [
        'timeline' => $count("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$gone}"),
        'payments' => $db->setQuery("SELECT id, transaction_status FROM `{$p}alfa_order_payments` WHERE id_order = {$gone} ORDER BY id")->loadAssocList() ?: [],
        'downloads' => $count("SELECT COUNT(*) FROM `{$p}alfa_order_downloads` WHERE id_order = {$gone}"),
        'stock' => $count("SELECT COUNT(*) FROM `{$p}alfa_inventory_effect_outbox` WHERE order_id = {$gone}"),
        'notices' => $count("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote('order:' . $gone)
            . ' OR url = ' . $db->quote('index.php?option=com_alfa&task=order.edit&id=' . $gone)),
        'tasks' => $count("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$gone}" . $notOurs),
    ];
};
$before = $traces([]);
$waitingIds = DisputeKit::attempt(static function () use ($db, $p, $gone, $waitingOf): array {
    $db->transactionStart(true);

    try {
        $ids = [];

        foreach ($waitingOf as $name => $data) {
            $ids[$name] = BackgroundWork::core()->task($name)->about('order', $gone)->with($data)->enqueue()->id;
        }

        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = {$gone}")->execute();
        TransactionState::commitLevel($db);
    } catch (\Throwable $e) {
        TransactionState::rollBackLevel(db: $db, failure: $e);

        throw $e;
    }

    return $ids;
});
$written = isset($waitingIds['threw']) ? [] : $waitingIds;
$k->check('[E3] every order task is written waiting for the order the run deletes', isset($waitingIds['threw']) ? $waitingIds : array_keys($written), array_keys($waitingOf));

foreach ($written as $name => $id) {
    $k->check('[E3] ' . $name . ' waiting while its order is deleted ends done without its work, one history line saying why', $task($id), [
        'done', [[OrderTaskHandler::OUTCOME_ORDER_GONE, null], ['done', null]],
    ]);
}

$k->check('[E3] nothing was done for the deleted order: its timeline, payments, downloads, stock obligations, notices and other tasks as before, no status or dispute listener called', [
    $traces(array_values($written)), $heardStatus, \count($heard),
], [
    $before, 0, 1,
]);

$k->finish();

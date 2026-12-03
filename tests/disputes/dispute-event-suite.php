<?php

/**
 * onAlfaDisputeChanged is told once for each committed save of a dispute of a live order, and never for an order
 * deleted before its task ran.
 *
 * [E1] a dispute recorded on a live order writes order.dispute_event, which calls the listener once with the record and
 *      ends done
 * [E2] the same task waiting while its order is deleted (the order and its dispute removed in the transaction that
 *      wrote it, as the order's delete removes them) ends done without calling the listener, one line in its history
 *      saying the order no longer exists, said so in English
 *
 * The listener is a closure of the run's own on the shared dispatcher, there only for this process. Run where the
 * disputes suites run (tests/disputes, with DisputeKit.php), as the site user, from the site's root:
 *
 *   php administrator/components/com_alfa/tests/disputes/dispute-event-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

require __DIR__ . '/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
MailOff::engage();

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Event\Payments\DisputeChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderDisputeEvent;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderTaskHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;

$k = new DisputeKit('dispute-event');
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

$k->finish();

<?php

/**
 * A PAYMENT IS NOT DELETED, OR SET TO CANCELLED OR FAILED, BY HAND BEFORE ITS PAYMENT PLUGIN IS ASKED.
 *
 * A payment its provider could still take the money for, deleted or set to cancelled or failed on the order alone, was
 * paid later and nobody was told. The payments ledger, at the doors staff write a payment through (the payment form's
 * save, the delete, the settle of the REST API and of an extension), now asks the plugin the payment records
 * (onAdminPaymentCancel), which may refuse with its reason.
 *
 *   [PC1] ★ a delete the plugin refuses: the payment and the plugin are named, with its reason or that it gave none;
 *         the payment stays. The plugin is handed the order, the payment as it stands and that it is a delete, with no
 *         transaction open.
 *   [PC2] ★ a change to cancelled or to failed the plugin refuses: nothing of the save is written, its other fields
 *         included; the plugin is handed the status the payment would take. A payment whose money came in is asked
 *         about as well, and stays completed.
 *   [PC3] ★ with no objection all three go on, asked once each, an authorized payment's change included.
 *   [PC4] ★ not asked: another field or status saved, a payment cancelled or failed already saved again, a new
 *         payment, a refund, a payment the ledger keeps itself (its money came in), and the plugin's own cancel and
 *         delete.
 *   [PC5] ★ a plugin that fails while it is asked: nothing is written, a plain sentence, its reason in the log.
 *   [PC6] ★ a payment that changed while its plugin was asked (its status, its provider's reference, its plugin) is
 *         not written, and staff are told to open the order again. A save of a payment the plugin set to cancelled
 *         itself meanwhile goes on: it ends nothing any more.
 *   [PC7] ★ a plugin that writes its own notes on the payment while it is asked, then allows: the change goes on.
 *   [PC8] ★ the settle asks as the form does: refused it answers kept_by_plugin with the plugin's reason, a payment
 *         that changed meanwhile is a lost race, a move to completed asks nothing.
 *   [PC9] ★ a plugin that allows with a sentence of its own (setNotice): the change is written, and staff read the
 *         sentence beside the payment and the plugin, the REST answer's warnings as gateway_notice. A refusal carries
 *         its reason and no sentence.
 *   [PC10] ★ a plugin that is disabled: the delete is refused with what to do; the change to cancelled goes on and
 *         says that the provider was not asked; over REST 409, and 200 with the warning gateway_not_asked.
 *   [PC11] ★ a change the ledger's own rules refuse reaches no plugin (a link only the ledger writes, a wallet link,
 *         another order, an amount that is none; by the form, by the ledger's update and by its compare-and-set), and
 *         neither does a settle of a payment that left the status it was read in.
 *   [PC12] ★ a settle with a note longer than the note's column is written with the note's first 255 characters;
 *         the database refused the whole write before, after the plugin was asked. A refund's reason likewise: the
 *         refund was not recorded before.
 *   [PC13] ★ a status or a type that is not one of the ledger's own words, letter for letter, is refused for that
 *         word (the orders log names it): in another letter case, with a space after it or as its number in the list
 *         the database took it for the word itself, so the payment was cancelled or failed with its plugin not asked,
 *         and a refund or a provider's fact was entered as a new payment. A change by the form and by the staff's
 *         compare-and-set asks no plugin; the status a compare-and-set expects is taken as exactly; a plugin's own
 *         write is answered unknown_word; over REST 422 at the field.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/payment-cancel-check-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

use Alfa\Component\Alfa\Administrator\Event\Payments\AdminPaymentCancelEvent;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\StaffSettleResult;
use Alfa\Component\Alfa\Administrator\Service\Order\WriteWarnings;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;

/** The Standard payment plugin, which keeps what it was asked and answers what the arm sets. */
final class PaymentCancelCheckGateway extends PaymentsPlugin
{
    /** @var list<array> */
    public array $asked = [];

    public ?Closure $answers = null;

    public function onAdminPaymentCancel(AdminPaymentCancelEvent $event): void
    {
        $this->asked[] = [
            $event->getOrder()->id(), $event->getPayment()->id(), $event->getPayment()->status(), $event->isDelete(), $event->getNewStatus(),
            TransactionState::isOpen(Factory::getContainer()->get('DatabaseDriver')),
        ];
        parent::onAdminPaymentCancel($event);
        $this->answers?->__invoke($event);
    }

    public function cancelMine(int $id): bool
    {
        return (bool) $this->paymentUpdate($id)->cancelled()->save();
    }

    public function noteMine(int $id, string $note): bool
    {
        return (bool) $this->paymentUpdate($id)->pluginData(['voided' => $note])->save();
    }

    /** The plugin's own change of a payment's status to a word it did not take from the ledger: [the verdict's kind, its code]. */
    public function setMine(int $id, string $status): array
    {
        $verdict = $this->paymentUpdate($id)->set('transaction_status', $status)->saveWithVerdict();

        return [$verdict->kind, $verdict->code];
    }

    /** The plugin's own cancel of a payment it expects in a status it did not take from the ledger: [the verdict's kind, its code]. */
    public function cancelMineFrom(int $id, string $expected): array
    {
        $verdict = $this->paymentUpdate($id)->expectStatus($expected)->cancelled()->saveWithVerdict();

        return [$verdict->kind, $verdict->code];
    }

    /** The plugin's own refund of a payment with a reason: [the outcome, the reason the refund's row holds]. */
    public function refundMine(int $id, string $reason, array $options = []): array
    {
        $result = $this->refundPayment($id, null, ['reason' => $reason] + $options);
        $db = Factory::getContainer()->get('DatabaseDriver');
        $query = $db->getQuery(true)->select($db->quoteName('refund_reason'))->from($db->quoteName('#__alfa_order_payments'))->where($db->quoteName('id') . ' = ' . (int) $result['refund_id']);

        return [$result['outcome'], (string) $db->setQuery($query)->loadResult()];
    }

    public function deleteMine(int $id, int $order): bool
    {
        return $this->deletePayment($id, $order);
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }

    public function onOrderProcessView($event): void
    {
    }

    public function onOrderCompleteView($event): void
    {
    }
}

$k = new DisputeKit('payment cancel check', run: 'zpaycancel');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$method = $k->method();
$order = $k->order($method, 1000.0);
$gateway = new PaymentCancelCheckGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
$name = AlfaPluginHelper::get()->storedName('alfa-payments', 'standard');
$real = $app->bootPlugin('standard', 'alfa-payments');
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-payments'] = $gateway;

$payment = static fn (string $status = 'pending', array $more = []): int => (int) PaymentLedger::create($more + [
    'id_order' => $order, 'payment_type' => 'payment', 'transaction_status' => $status, 'amount' => 5.0, 'id_payment_method' => $method,
    'transaction_id' => 'pc_' . $k->run . '_' . bin2hex(random_bytes(3)),
]);
$row = static fn (int $id): ?array => $db->setQuery("SELECT transaction_status, COALESCE(note, '') AS note FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadRow();
$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** One act: [done, what staff read, how often the plugin was asked]. */
$act = static function (callable $do, ?Closure $answers = null) use ($app, $gateway, $model): array {
    $app->getMessageQueue(true);
    $gateway->asked = [];
    $gateway->answers = $answers;

    try {
        $done = $do($model());
    } finally {
        $gateway->answers = null;
    }

    return [$done, html_entity_decode(implode(' ', array_column($app->getMessageQueue(true), 'message')), ENT_QUOTES, 'UTF-8'), count($gateway->asked)];
};
$delete = static fn (int $id): Closure => static fn ($m): bool => $m->deleteOrderPayment($id, $order);
$save = static fn (int $id, array $fields): Closure => static function ($m) use ($id, $fields, $order): bool {
    $data = ['id' => $id, 'id_order' => $order] + $fields;

    return $m->saveOrderPayment($data);
};
$reason = 'The payment "' . $k->run . '" can still be paid & <b>waits</b>.';
$refuses = static fn ($event) => $event->setError($reason);
$why = static fn (int $id): string => "Payment #{$id} was not changed. The plugin {$name} refused: {$reason}";
$changed = static fn (int $id): string => StaffWords::alone(StaffWords::of('COM_ALFA_REFUSE_PAYMENT_CHANGED', $id));

// [PC1]
$a = $payment();
$got = [$act($delete($a), $refuses), $gateway->asked, $act($delete($a), static fn ($event) => $event->setResult(false)), $row($a)];
$k->check('[PC1] ★ a refused delete names the payment, the plugin and its reason, or that it gave none; the payment stays; asked with no transaction open', $got, [
    [false, $why($a), 1], [[$order, $a, 'pending', true, '', false]], [false, "Payment #{$a} was not changed. The plugin {$name} refused and gave no reason.", 1], ['pending', ''],
]);

// [PC2]
$got = [
    $act($save($a, ['transaction_status' => 'cancelled', 'note' => 'PC2']), $refuses), $gateway->asked,
    $act($save($a, ['transaction_status' => 'failed', 'note' => 'PC2']), $refuses), $gateway->asked, $row($a),
];
$k->check('[PC2] ★ a refused change to cancelled or to failed writes nothing of the save; the plugin is handed the new status', $got, [
    [false, $why($a), 1], [[$order, $a, 'pending', false, 'cancelled', false]], [false, $why($a), 1], [[$order, $a, 'pending', false, 'failed', false]], ['pending', ''],
]);
$paid = $payment('completed');
$got = [$act($save($paid, ['transaction_status' => 'cancelled', 'note' => 'PC2']), $refuses), $gateway->asked, $row($paid)];
$k->check('[PC2] ★ a payment whose money came in, set to cancelled by hand, is asked about too and stays completed', $got, [
    [false, $why($paid), 1], [[$order, $paid, 'completed', false, 'cancelled', false]], ['completed', ''],
]);

// [PC3]
$b = $payment();
$c = $payment();
$held = $payment('authorized');
$got = [
    $act($save($a, ['transaction_status' => 'cancelled', 'note' => 'PC3'])), $row($a), $act($save($b, ['transaction_status' => 'failed'])), $row($b),
    $act($delete($c)), $row($c), $act($save($held, ['transaction_status' => 'cancelled'])), $gateway->asked, $row($held),
];
$k->check('[PC3] ★ with no objection the cancel, the fail and the delete go on, asked once each, an authorized payment too', $got, [
    [true, '', 1], ['cancelled', 'PC3'], [true, '', 1], ['failed', ''], [true, '', 1], null,
    [true, '', 1], [[$order, $held, 'authorized', false, 'cancelled', false]], ['cancelled', ''],
]);

// [PC4]
$d = $payment();
$e = $payment();
$f = $payment();
$refund = $payment('pending', ['payment_type' => 'refund', 'amount' => 2.0, 'id_refunded_payment' => $payment('completed')]);
$got = [
    'a note' => $act($save($d, ['note' => 'PC4']), $refuses),
    'completed' => $act($save($d, ['transaction_status' => 'completed']), $refuses),
    'cancelled again' => $act($save($a, ['transaction_status' => 'cancelled', 'note' => 'again']), $refuses),
    'cancelled to failed' => $act($save($a, ['transaction_status' => 'failed']), $refuses),
    'a new one' => $act(static function ($m) use ($order, $method): bool {
        $data = ['id' => 0, 'id_order' => $order, 'id_payment_method' => $method, 'payment_type' => 'payment', 'transaction_status' => 'cancelled', 'amount' => 5.0];

        return $m->saveOrderPayment($data);
    }, $refuses),
    'a refund cancelled' => $act($save($refund, ['transaction_status' => 'cancelled']), $refuses),
    'its own cancel' => $act(static fn (): bool => $gateway->cancelMine($e), $refuses),
    'its own delete' => $act(static fn (): bool => $gateway->deleteMine($f, $order), $refuses),
];
$k->check('[PC4] ★ another change, one ended already, a new payment, a refund and the plugin\'s own cancel and delete ask nothing', $got, array_fill_keys(array_keys($got), [true, '', 0]));
$kept = $act($delete($d), $refuses);
$k->check('[PC4] ★ a payment whose money came in is kept by the ledger, in its own words, and no plugin is asked', [$kept[0], str_contains($kept[1], "Payment #{$d} was not deleted: its money came in"), $kept[2], $row($d)[0]], [false, true, 0, 'completed']);

// [PC5]
$g = $payment();
$raw = 'provider down ' . $k->run;
$log = $app->get('log_path') . '/com_alfa_orders.php';
$from = is_file($log) ? (int) filesize($log) : 0;
$fails = static function () use ($raw): void {
    throw new RuntimeException($raw);
};
$got = [$act($delete($g), $fails), $act($save($g, ['transaction_status' => 'cancelled']), $fails), $row($g)];
clearstatcache();
$plain = [false, $got[0][1], 1];
$k->check('[PC5] ★ a plugin that fails while it is asked: nothing is written, and its reason is in the log, once each', [$got, $got[0][1] !== '', substr_count((string) file_get_contents($log, offset: $from), $raw)], [[$plain, $plain, ['pending', '']], true, 2]);

// [PC6]
$sets = static fn (int $id, string $column, string $value): Closure => static fn () => $db->setQuery("UPDATE `{$p}alfa_order_payments` SET `{$column}` = " . $db->quote($value) . " WHERE id = {$id}")->execute();
$told = static fn (int $id): array => [false, $changed($id), 1];
$reference = (string) $db->setQuery("SELECT transaction_id FROM `{$p}alfa_order_payments` WHERE id = {$g}")->loadResult();
$got = ['its status' => [$act($save($g, ['transaction_status' => 'cancelled', 'note' => 'PC6']), $sets($g, 'transaction_status', 'authorized')), $row($g)]];
$sets($g, 'transaction_status', 'pending')();
$got['its status, deleted'] = [$act($delete($g), $sets($g, 'transaction_status', 'failed')), $row($g)];
$sets($g, 'transaction_status', 'pending')();
$got += [
    'its reference' => [$act($save($g, ['transaction_status' => 'failed', 'note' => 'PC6']), $sets($g, 'transaction_id', 'another reference')), $row($g)],
    'its reference, deleted' => [$act($delete($g), $sets($g, 'transaction_id', $reference)), $row($g)],
    'its plugin' => [$act($save($g, ['transaction_status' => 'cancelled', 'note' => 'PC6']), $sets($g, 'payment_method_type', 'another')), $row($g)],
];
$sets($g, 'payment_method_type', 'standard')();
$cancels = static fn ($event) => $gateway->cancelMine($event->getPayment()->id());
$own = $payment();
$got['deleted, cancelled by the plugin itself'] = [$act($delete($own), $cancels), $row($own)];
$k->check('[PC6] ★ a payment that changed while its plugin was asked is not written, and staff are told to open the order again', $got, [
    'its status' => [$told($g), ['authorized', '']],
    'its status, deleted' => [$told($g), ['failed', '']],
    'its reference' => [$told($g), ['pending', '']],
    'its reference, deleted' => [$told($g), ['pending', '']],
    'its plugin' => [$told($g), ['pending', '']],
    'deleted, cancelled by the plugin itself' => [$told($own), ['cancelled', '']],
]);
$got = [$act($save($g, ['transaction_status' => 'cancelled', 'note' => 'PC6']), $cancels), $row($g)];
$k->check('[PC6] ★ a save of a payment its plugin set to cancelled itself while it was asked goes on: it ends nothing any more', $got, [[true, '', 1], ['cancelled', 'PC6']]);

// [PC7]
$h = $payment();
$i = $payment();
$notes = static fn ($event) => $gateway->noteMine($event->getPayment()->id(), 'at the provider');
$got = [$act($save($h, ['transaction_status' => 'cancelled', 'note' => 'PC7']), $notes), $row($h), $act($delete($i), $notes), $row($i)];
$k->check('[PC7] ★ a plugin that writes its own notes on the payment while it is asked, then allows: the change goes on', $got, [[true, '', 1], ['cancelled', 'PC7'], [true, '', 1], null]);

// [PC8]
$j = $payment();
$settle = static fn (int $id, string $to): Closure => static function () use ($id, $to, $order): array {
    $result = PaymentLedger::staffSettle(payment: PaymentLedger::get($id), orderId: $order, toStatus: $to);

    return [$result->outcome, $result->sentence];
};
$got = [
    'refused' => [$act($settle($j, 'cancelled'), $refuses), $gateway->asked, $row($j)],
    'changed meanwhile' => [$act($settle($j, 'failed'), $sets($j, 'transaction_id', 'another reference')), $row($j)],
    'completed' => [$act($settle($j, 'completed'), $refuses), $row($j)],
];
$k->check('[PC8] ★ the settle asks as the form does: kept_by_plugin with the reason, a lost race for a payment that changed, nothing asked for completed', $got, [
    'refused' => [[[StaffSettleResult::KEPT_BY_PLUGIN, $why($j)], $why($j), 1], [[$order, $j, 'pending', false, 'cancelled', false]], ['pending', '']],
    'changed meanwhile' => [[[StaffSettleResult::RACED, $changed($j)], '', 1], ['pending', '']],
    'completed' => [[[StaffSettleResult::SETTLED, ''], '', 0], ['completed', '']],
]);
$l = $payment();
$got = [$act($settle($l, 'failed')), $gateway->asked, $row($l)];
$k->check('[PC8] ★ with no objection the settle goes on, asked once', $got, [[[StaffSettleResult::SETTLED, ''], '', 1], [[$order, $l, 'pending', false, 'failed', false]], ['failed', '']]);

// [PC9]
$q = $payment();
$r = $payment();
$s = $payment();
$t = $payment();
$sentence = 'The page of "' . $k->run . '" may stay open until 14:20 & money that comes in is <b>recorded</b>.';
$says = static fn ($event) => $event->setNotice($sentence);
$said = static fn (int $id): string => sprintf(Text::_('COM_ALFA_PAYMENT_PLUGIN_NOTICE'), $id, $name, $sentence);
$noted = static fn (int $id): array => [['code' => 'gateway_notice', 'detail' => $said($id), 'pointer' => '']];
$both = static function ($event) use ($sentence, $reason): void {
    $event->setNotice($sentence);
    $event->setError($reason);
};
WriteWarnings::take();
$got = [
    'the form' => [$act($save($q, ['transaction_status' => 'cancelled']), $says), WriteWarnings::take(), $row($q)],
    'the delete' => [$act($delete($r), $says), WriteWarnings::take(), $row($r)],
    'the settle' => [$act($settle($s, 'failed'), $says), WriteWarnings::take(), $row($s)],
    'refused' => [$act($save($t, ['transaction_status' => 'cancelled']), $both), WriteWarnings::take(), $row($t)],
];
$k->check('[PC9] ★ a plugin that allows with a sentence: the change is written, staff and the REST warnings carry the sentence; a refusal carries none', $got, [
    'the form' => [[true, $said($q), 1], $noted($q), ['cancelled', '']],
    'the delete' => [[true, $said($r), 1], $noted($r), null],
    'the settle' => [[[StaffSettleResult::SETTLED, ''], $said($s), 1], $noted($s), ['failed', '']],
    'refused' => [[false, $why($t), 1], [], ['pending', '']],
]);

// [PC11] A plugin may end the payment at its provider on its answer, so it is not asked about a change the ledger's
// own rules refuse. Each plugin here would refuse with its own reason: none is asked, and none of its words is read.
$elsewhere = $k->order($method, 1000.0);
$u = $payment();
$w = $payment();
$x = $payment();
$y = $payment();
$z = $payment();
$v = $payment();
$read = PaymentLedger::get($v);
$sets($v, 'transaction_status', 'authorized')();

/** One refused write: [done, the plugin's reason among what staff read, how often the plugin was asked]. */
$kept = static function (callable $do) use ($act, $refuses, $reason): array {
    [$done, $told, $asked] = $act($do, $refuses);

    return [$done, str_contains($told, $reason), $asked];
};
$asStaff = static fn (int $id, array $fields): Closure => static fn (): int => PaymentLedger::updateIfStatus(id: $id, data: ['id_order' => $order, 'transaction_status' => 'cancelled'] + $fields, expectedStatus: 'pending', staff: true);
$toAnotherOrder = $act(static fn (): bool => PaymentLedger::update($x, ['id_order' => $elsewhere, 'transaction_status' => 'cancelled'], staff: true), $refuses);
$leftItsStatus = $act(static function () use ($read, $order): array {
    $result = PaymentLedger::staffSettle(payment: $read, orderId: $order, toStatus: 'cancelled');

    return [$result->outcome, $result->sentence];
}, $refuses);
$k->check('[PC11] ★ a change the ledger refuses itself, and a settle of a payment that left the status it was read in, reach no plugin', [
    'the form: a link the ledger writes itself' => [$kept($save($u, ['transaction_status' => 'cancelled', 'id_dispute' => 77])), $row($u)],
    'the form: a wallet link' => [$kept($save($w, ['transaction_status' => 'cancelled', 'id_credit_transaction' => 77])), $row($w)],
    'saved as staff to another order' => [$toAnotherOrder[0], str_contains($toAnotherOrder[1], sprintf(Text::_('COM_ALFA_PAYMENT_OF_ANOTHER_ORDER'), $x, $order)), $toAnotherOrder[2], $row($x)],
    'the compare-and-set: a link the ledger writes itself' => [$kept($asStaff($y, ['id_dispute' => 77])), $row($y)],
    'the compare-and-set: an amount that is none' => [$kept($asStaff($z, ['amount' => 'five'])), $row($z)],
    'settled after it left its status' => [$leftItsStatus, $row($v)],
], [
    'the form: a link the ledger writes itself' => [[false, false, 0], ['pending', '']],
    'the form: a wallet link' => [[false, false, 0], ['pending', '']],
    'saved as staff to another order' => [false, true, 0, ['pending', '']],
    'the compare-and-set: a link the ledger writes itself' => [[PaymentLedger::WRITE_FAILED, false, 0], ['pending', '']],
    'the compare-and-set: an amount that is none' => [[PaymentLedger::WRITE_FAILED, false, 0], ['pending', '']],
    'settled after it left its status' => [[[StaffSettleResult::RACED, $changed($v)], '', 0], ['authorized', '']],
]);

// [PC12] A note longer than its column: the database refused the whole write, after the plugin was asked.
$long = $payment();
$note = str_repeat('n', 250) . str_repeat('é', 50);
$got = [$act(static function () use ($long, $order, $note): array {
    $result = PaymentLedger::staffSettle(payment: PaymentLedger::get($long), orderId: $order, toStatus: 'cancelled', note: $note);

    return [$result->outcome, $result->sentence];
}), $row($long)];
$k->check('[PC12] ★ a settle with a note longer than the note\'s column is written with its first 255 characters, the plugin asked once', $got, [
    [[StaffSettleResult::SETTLED, ''], '', 1],
    ['cancelled', mb_substr($note, 0, 255)],
]);

// [PC12] A refund's reason has the same column: a plugin's refund with a longer one was not recorded, the one its
// provider had already paid out included.
$reason = str_repeat('r', 250) . str_repeat('é', 50);
$k->check('[PC12] ★ a plugin\'s refund with a reason longer than the reason\'s column is recorded with its first 255 characters, money its provider moved too', [
    'a refund it books' => $gateway->refundMine($payment('completed'), $reason),
    'money its provider moved' => $gateway->refundMine($payment('completed'), $reason, ['gateway_moved' => true, 'transaction_id' => 'PC12-' . $k->run]),
], [
    'a refund it books' => [PaymentLedger::OUTCOME_OK, mb_substr($reason, 0, 255)],
    'money its provider moved' => [PaymentLedger::OUTCOME_OK, mb_substr($reason, 0, 255)],
]);

// [PC13] The ledger reads a payment's status and type exactly, and the database does not: a word in another letter
// case, with a space after it, or its number in the list was stored as the word itself. Each plugin here would refuse.
$general = sprintf(Text::_('COM_ALFA_PAYMENT_WRITE_REFUSED'), EmailService::orderNumber(order: (object) ['id' => $order]));
$statuses = 'pending, authorized, completed, failed, cancelled, refunded';
$types = 'payment, refund, authorization, reversal, chargeback';

/**
 * One refused write: [done, the ledger's own sentence among what staff read, the refusal for that word in the orders
 * log (how often), how often the plugin was asked].
 */
$noWord = static function (callable $do, string $detail) use ($act, $refuses, $general, $log): array {
    clearstatcache();
    $from = is_file($log) ? (int) filesize($log) : 0;
    [$done, $told, $asked] = $act($do, $refuses);
    clearstatcache();

    return [$done, str_contains($told, $general), substr_count((string) file_get_contents($log, offset: $from), '[PaymentLedger] ' . $detail), $asked];
};
$entered = static fn (string $type, string $status): Closure => static function ($m) use ($order, $method, $type, $status): bool {
    $data = ['id' => 0, 'id_order' => $order, 'id_payment_method' => $method, 'payment_type' => $type, 'transaction_status' => $status, 'amount' => 4.0];

    return $m->saveOrderPayment($data);
};
$rows = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_payments` WHERE id_order = {$order}")->loadResult();
$got = [];
$want = [];

// A change of a payment that waits: the plugin would be asked about the word itself, and is not.
foreach (['CANCELLED', 'Failed', 'cancelled ', '5'] as $word) {
    $id = $payment();
    $got['the form: ' . json_encode($word)] = [$noWord($save($id, ['transaction_status' => $word, 'note' => 'PC13']), 'update(): transaction_status ' . json_encode($word) . ' is none of: ' . $statuses), $row($id)];
    $want['the form: ' . json_encode($word)] = [[false, true, 1, 0], ['pending', '']];
}

$cas = $payment();
$expected = $payment();
$got += [
    'the compare-and-set as staff' => [$noWord(static fn (): int => PaymentLedger::updateIfStatus(id: $cas, data: ['id_order' => $order, 'transaction_status' => 'CANCELLED'], expectedStatus: 'pending', staff: true), 'updateIfStatus(): transaction_status "CANCELLED" is none of: ' . $statuses), $row($cas)],
    'the compare-and-set as staff, the status it expects' => [$noWord(static fn (): int => PaymentLedger::updateIfStatus(id: $expected, data: ['id_order' => $order, 'transaction_status' => 'cancelled'], expectedStatus: 'Pending', staff: true), 'updateIfStatus(): expectedStatus "Pending" is none of: ' . $statuses), $row($expected)],
];
$want += [
    'the compare-and-set as staff' => [[PaymentLedger::WRITE_FAILED, true, 1, 0], ['pending', '']],
    'the compare-and-set as staff, the status it expects' => [[PaymentLedger::WRITE_FAILED, true, 1, 0], ['pending', '']],
];
$k->check('[PC13] ★ a change to a status that is not the ledger\'s own word, letter for letter, is refused for that word, and the plugin is not asked', $got, $want);

// A new row, and a plugin's own writes: no plugin is asked about these in any case; they are refused for the word.
$held = $rows();
$own = $payment();
$raced = $payment();
$got = [
    'the form: a new row as a provider\'s fact' => $noWord($entered('Chargeback', 'completed'), 'create(): payment_type "Chargeback" is none of: ' . $types),
    'the form: a new row as a refund' => $noWord($entered('Refund', 'completed'), 'create(): payment_type "Refund" is none of: ' . $types),
    'the form: a new payment as "Completed"' => $noWord($entered('payment', 'Completed'), 'create(): transaction_status "Completed" is none of: ' . $statuses),
    'rows the three added' => $rows() - $held - 2,
    'a plugin\'s own write' => [$gateway->setMine($own, 'Cancelled'), $row($own)],
    'a plugin\'s own compare-and-set, the status it expects' => [$gateway->cancelMineFrom($raced, 'Pending'), $row($raced)],
];
$k->check('[PC13] ★ a new row, and a plugin\'s own write, with a type or a status that is not the ledger\'s own word is refused for that word; a plugin is answered unknown_word', $got, [
    'the form: a new row as a provider\'s fact' => [false, true, 1, 0],
    'the form: a new row as a refund' => [false, true, 1, 0],
    'the form: a new payment as "Completed"' => [false, true, 1, 0],
    'rows the three added' => 0,
    'a plugin\'s own write' => [[PaymentLedger::VERDICT_REFUSED, PaymentLedger::REFUSAL_UNKNOWN_WORD], ['pending', '']],
    'a plugin\'s own compare-and-set, the status it expects' => [[PaymentLedger::VERDICT_REFUSED, PaymentLedger::REFUSAL_UNKNOWN_WORD], ['pending', '']],
]);

// [PC10] The plugin as the site has it, disabled in the run's own #__extensions; REST in processes of their own.
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-payments'] = $real;
$m = $payment();
$n = $payment();
$o = $payment();
$db->setQuery("UPDATE `{$p}extensions` SET enabled = 0 WHERE type = 'plugin' AND element = 'standard' AND folder = 'alfa-payments'")->execute();
(new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
$state = Text::_('COM_ALFA_PLUGIN_STATE_DISABLED');
$notDeleted = static fn (int $id): string => sprintf(Text::_('COM_ALFA_PAYMENT_DELETE_PLUGIN_UNAVAILABLE'), $id, $name, $state);
$unasked = static fn (int $id): string => sprintf(Text::_('COM_ALFA_PAYMENT_ENDED_UNASKED'), $id, $name, $state);
$got = [$act($delete($m)), $row($m), $act($save($m, ['transaction_status' => 'cancelled'])), $row($m), $act($settle($n, 'failed')), $row($n)];
$k->check('[PC10] ★ a disabled plugin: the delete is refused with what to do, the change goes on and says the provider was not asked, by the form and by the settle', $got, [
    [false, $notDeleted($m), 0], ['pending', ''], [true, $unasked($m), 0], ['cancelled', ''], [[StaffSettleResult::SETTLED, ''], $unasked($n), 0], ['failed', ''],
]);
$api = ApiCall::open($db, (string) $app->get('secret'));
$path = 'v1/alfa/orders/' . $order . '/payments/' . $o;
$refused = $api->request('DELETE', $path, raw: true);
$stood = $row($o);
$done = $api->request('POST', $path . '/settle', ['to_status' => 'cancelled'], raw: true);
$body = json_decode((string) $done['body'], true);
$k->check('[PC10] ★ over REST: the delete 409 with the sentence, the settle 200 with the warning gateway_not_asked', [
    (int) $refused['status'], ApiCall::errorTitle($refused), $stood, (int) $done['status'], $body['meta']['warnings'] ?? null, $row($o),
], [409, $notDeleted($o), ['pending', ''], 200, [['code' => 'gateway_not_asked', 'detail' => $unasked($o), 'pointer' => '']], ['cancelled', '']]);

// [PC13] over REST: the door answers for the field, and no row is written.
$held = $rows();
$posted = static function (array $body) use ($api, $order, $method): array {
    $answer = $api->request('POST', 'v1/alfa/orders/' . $order . '/payments', ['amount' => '4.00', 'id_payment_method' => $method] + $body, raw: true);

    return [(int) $answer['status'], ApiCall::errorTitle($answer), (string) ($answer['json']['errors'][0]['source']['pointer'] ?? '')];
};
$noType = [422, 'payment_type must be one of: payment, authorization. Nothing was saved.', '/payment_type'];
$noStatus = [422, 'transaction_status must be one of: ' . $statuses . '. Nothing was saved.', '/transaction_status'];
$k->check('[PC13] ★ over REST a type or a status that is not the ledger\'s word, letter for letter, answers 422 at its field, and no row is written', [
    'a provider\'s fact' => $posted(['payment_type' => 'Chargeback']),
    'a refund' => $posted(['payment_type' => 'REFUND']),
    'a status' => $posted(['transaction_status' => 'Completed']),
    'a number of the list' => $posted(['transaction_status' => 3]),
    'rows added' => $rows() - $held,
], [
    'a provider\'s fact' => $noType,
    'a refund' => $noType,
    'a status' => $noStatus,
    'a number of the list' => $noStatus,
    'rows added' => 0,
]);

$k->finish();

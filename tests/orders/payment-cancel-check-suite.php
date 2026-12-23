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

$k->finish();

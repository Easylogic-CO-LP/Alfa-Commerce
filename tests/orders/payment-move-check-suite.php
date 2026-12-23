<?php

/**
 * A PAYMENT IS NOT MOVED TO ANOTHER PAYMENT METHOD BY HAND BEFORE THE PAYMENT PLUGIN IT RECORDS IS ASKED.
 *
 * A gateway's payment that waits, with no reference of its provider yet, may be given another payment method on the
 * order screen or over the REST API. Nobody asked the plugin that opened it, where a parcel's move asks its carrier:
 * its provider's page could still take the money, and from then on the payment's cancel and delete asked the plugin
 * of the new method. The payments ledger's staff question (onAdminPaymentCancel) now covers the move too, told by
 * getNewMethodId(). An authorization was held by neither the method lock nor the lock of its provider's reference:
 * one that carried the reference could be moved and then cancelled with its gateway never asked.
 *
 *   [PM1] ★ a move the plugin refuses: nothing of the save is written, its other fields included; the payment and
 *         the plugin are named, with its reason or that it gave none. The plugin is handed the order, the payment as
 *         it stands, that it is no delete, no new status and the method the payment would move to, with no
 *         transaction open.
 *   [PM2] ★ with no objection the move goes on, asked once: the payment records the new method, its name and its
 *         plugin. From then on its cancel asks the plugin of the new method, with no method to move to.
 *   [PM3] ★ a save that moves the payment and sets it to cancelled or failed asks once, and the one question carries
 *         both; a move that completes the payment carries the method alone.
 *   [PM4] ★ a move to another method of the same plugin asks too.
 *   [PM5] ★ not asked: a save that repeats the payment's own method, a new payment, a refund, the plugin's own move
 *         to another method of its own, and a move the ledger refuses itself (a payment its gateway collected keeps
 *         its method, in the ledger's own words).
 *   [PM6] ★ an authorization that carries its provider's reference keeps its method and that reference, in the
 *         ledger's own words, and no plugin is asked; one with no reference may move once its plugin has no
 *         objection.
 *   [PM7] ★ a payment that changed while its plugin was asked about a move (another method of its plugin, its
 *         status) is not written, and staff are told to open the order again; a cancel of a payment that was given
 *         another method of its plugin meanwhile likewise.
 *   [PM8] ★ a plugin that allows the move with a sentence of its own (setNotice): the move is written, and staff
 *         read the sentence beside the payment and the plugin, the REST answer's warnings as gateway_notice.
 *   [PM9] ★ the ledger's compare-and-set as staff asks as the form does. The order's money rules still judge the
 *         save after the answer: a move that also raises the amount past the order's total is asked about, then
 *         refused, and nothing is written.
 *   [PM10] ★ a plugin that is disabled: the move goes on and says that the provider was not asked, in the move's
 *         own words; over REST 200 with the warning gateway_not_asked.
 *   [PM11] ★ the Standard method's plugin is asked as any other when a payment of its own moves away.
 *   [PM12] ★ a plugin that is enabled, with an Access the account does not hold, cannot be asked and is not gone: the
 *         move is refused on the page and over REST (409) with what to change, and nothing is written.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. The stand-in
 * gateway is a plugin of the run's own #__extensions and of this process; mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/payment-move-check-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Cart\OperatorPaymentPolicy;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\WriteWarnings;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;

/** The stand-in gateway's element: a plugin of the run's own, which no shop has. */
const PM_GATEWAY = 'pmstubgateway';

/**
 * A payment plugin that keeps what it was asked and answers what the arm sets. One stands in for a gateway, one for
 * the Standard method's plugin; each question is kept with the name of the plugin that was asked.
 */
final class PaymentMoveCheckPlugin extends PaymentsPlugin
{
    /** @var list<array> */
    public static array $asked = [];

    public static ?Closure $answers = null;

    public function onAdminPaymentCancel(AdminPaymentCancelEvent $event): void
    {
        self::$asked[] = [
            $this->_name, $event->getOrder()->id(), $event->getPayment()->id(), $event->getPayment()->status(), $event->isDelete(), $event->getNewStatus(),
            $event->getNewMethodId(), TransactionState::isOpen(Factory::getContainer()->get('DatabaseDriver')),
        ];
        parent::onAdminPaymentCancel($event);
        (self::$answers)?->__invoke($event);
    }

    /** The plugin's own move of a payment of its own to another method. */
    public function moveMine(int $id, int $method): bool
    {
        return (bool) $this->paymentUpdate($id)->method($method)->save();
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

$k = new DisputeKit('payment move check', run: 'zpaymove');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;

// THE STAND-IN GATEWAY: installed and enabled on the run's tables, for this process and the REST request of [PM10].
// Alfa boots a payment plugin only when Joomla lists it as enabled; Joomla's plugin list and the payment policy's
// memo are read again.
$standIn = (object) [
    'package_id' => 0, 'name' => PM_GATEWAY, 'type' => 'plugin', 'element' => PM_GATEWAY, 'folder' => 'alfa-payments',
    'client_id' => 0, 'enabled' => 1, 'access' => 1, 'protected' => 0, 'locked' => 0,
    'manifest_cache' => json_encode(['name' => PM_GATEWAY, 'type' => 'plugin', 'version' => '1.0.0']),
    'params' => '{}', 'custom_data' => '', 'ordering' => 0, 'state' => 0,
];
$db->insertObject('#__extensions', $standIn, 'extension_id');
(new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
OperatorPaymentPolicy::forget();

$gateway = new PaymentMoveCheckPlugin(['name' => PM_GATEWAY, 'type' => 'alfa-payments', 'params' => new Registry()]);
$standard = new PaymentMoveCheckPlugin(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
ExtensionHelper::$extensions[PluginInterface::class][PM_GATEWAY . ':alfa-payments'] = $gateway;
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-payments'] = $standard;

// Two methods of the gateway, as two accounts of its provider, and one of the Standard method's plugin; the order is
// on the gateway's first.
$names = [];
$types = [];

foreach (['A' => PM_GATEWAY, 'B' => PM_GATEWAY] as $letter => $type) {
    $id = OwnMethods::payment(['type' => $type, 'name' => 'Move ' . $letter . ' ' . $k->run, 'params' => [], 'state' => 0]);
    $names[$id] = 'Move ' . $letter . ' ' . $k->run;
    $types[$id] = $type;
    ${'gateway' . $letter} = $id;
}

$std = $k->method();
$names[$std] = 'Dispute suite ' . $k->run;
$types[$std] = 'standard';
$order = $k->order($gatewayA, 1000.0);
$name = AlfaPluginHelper::get()->storedName('alfa-payments', PM_GATEWAY);

/** A payment of the order on the gateway's first method, with no reference of its provider unless one is given. */
$pay = static fn (string $status = 'pending', array $more = []): int => (int) PaymentLedger::create($more + [
    'id_order' => $order, 'payment_type' => 'payment', 'transaction_status' => $status, 'amount' => 5.0, 'id_payment_method' => $gatewayA,
]);
/** A payment as its row holds it: [method, plugin, the method's name, status, note]. */
$row = static function (int $id) use ($db, $p): ?array {
    $held = $db->setQuery("SELECT id_payment_method, payment_method_type, payment_method, transaction_status, COALESCE(note, '') FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadRow();

    return $held === null ? null : [(int) $held[0], (string) $held[1], (string) $held[2], (string) $held[3], (string) $held[4]];
};
/** The same, as a payment on a method reads. */
$on = static fn (int $method, string $status = 'pending', string $note = ''): array => [$method, $types[$method], $names[$method], $status, $note];
$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** One act: [done, what staff read, how often a plugin was asked]. */
$act = static function (callable $do, ?Closure $answers = null) use ($app, $model): array {
    $app->getMessageQueue(true);
    PaymentMoveCheckPlugin::$asked = [];
    PaymentMoveCheckPlugin::$answers = $answers;

    try {
        $done = $do($model());
    } finally {
        PaymentMoveCheckPlugin::$answers = null;
    }

    return [$done, html_entity_decode(implode(' ', array_column($app->getMessageQueue(true), 'message')), ENT_QUOTES, 'UTF-8'), count(PaymentMoveCheckPlugin::$asked)];
};
$save = static fn (int $id, array $fields): Closure => static function ($m) use ($id, $fields, $order): bool {
    $data = ['id' => $id, 'id_order' => $order] + $fields;

    return $m->saveOrderPayment($data);
};
$reason = 'The page of "' . $k->run . '" is still open & <b>waits</b>.';
$refuses = static fn ($event) => $event->setError($reason);
$why = static fn (int $id, string $plugin): string => "Payment #{$id} was not changed. The plugin {$plugin} refused: {$reason}";
$changed = static fn (int $id): string => StaffWords::alone(StaffWords::of('COM_ALFA_REFUSE_PAYMENT_CHANGED', $id));
/** A question as the stand-in keeps it. */
$question = static fn (string $plugin, int $id, string $status, string $newStatus, int $newMethod): array => [$plugin, $order, $id, $status, false, $newStatus, $newMethod, false];
$sets = static fn (int $id, string $column, string $value): Closure => static fn () => $db->setQuery("UPDATE `{$p}alfa_order_payments` SET `{$column}` = " . $db->quote($value) . " WHERE id = {$id}")->execute();

/** One write the ledger refuses itself: [done, the ledger's sentence among what staff read, the plugin's reason among it, how often a plugin was asked]. */
$kept = static function (callable $do, string $sentence) use ($act, $refuses, $reason): array {
    [$done, $told, $asked] = $act($do, $refuses);

    return [$done, str_contains($told, $sentence), str_contains($told, $reason), $asked];
};

// [PM1]
$a = $pay();
$got = [
    $act($save($a, ['id_payment_method' => $std, 'note' => 'PM1']), $refuses), PaymentMoveCheckPlugin::$asked,
    $act($save($a, ['id_payment_method' => $std, 'note' => 'PM1']), static fn ($event) => $event->setResult(false)), $row($a),
];
$k->check('[PM1] ★ (changelog: a payment\'s plugin is asked before the payment is moved to another payment method) a refused move writes nothing of the save and names the payment, the plugin and its reason, or that it gave none; the plugin is handed the method the payment would move to, with no transaction open', $got, [
    [false, $why($a, $name), 1], [$question(PM_GATEWAY, $a, 'pending', '', $std)],
    [false, "Payment #{$a} was not changed. The plugin {$name} refused and gave no reason.", 1], $on($gatewayA),
]);

// [PM2]
$standardName = AlfaPluginHelper::get()->storedName('alfa-payments', 'standard');
$got = [
    $act($save($a, ['id_payment_method' => $std, 'note' => 'PM2'])), PaymentMoveCheckPlugin::$asked, $row($a),
    $act($save($a, ['transaction_status' => 'cancelled']), $refuses), PaymentMoveCheckPlugin::$asked, $row($a),
];
$k->check('[PM2] ★ with no objection the move goes on, asked once: the payment records the new method, its name and its plugin; its cancel then asks that plugin, with no method to move to', $got, [
    [true, '', 1], [$question(PM_GATEWAY, $a, 'pending', '', $std)], $on($std, 'pending', 'PM2'),
    [false, $why($a, $standardName), 1], [$question('standard', $a, 'pending', 'cancelled', 0)], $on($std, 'pending', 'PM2'),
]);

// [PM3]
$b = $pay();
$c = $pay();
$d = $pay();
$got = [
    'refused' => [$act($save($b, ['id_payment_method' => $std, 'transaction_status' => 'cancelled', 'note' => 'PM3']), $refuses), PaymentMoveCheckPlugin::$asked, $row($b)],
    'moved and cancelled' => [$act($save($b, ['id_payment_method' => $std, 'transaction_status' => 'cancelled', 'note' => 'PM3'])), PaymentMoveCheckPlugin::$asked, $row($b)],
    'moved and failed' => [$act($save($c, ['id_payment_method' => $std, 'transaction_status' => 'failed'])), PaymentMoveCheckPlugin::$asked, $row($c)],
    'moved and completed' => [$act($save($d, ['id_payment_method' => $std, 'transaction_status' => 'completed'])), PaymentMoveCheckPlugin::$asked, $row($d)],
];
$k->check('[PM3] ★ a save that moves the payment and sets it to cancelled or failed asks once, the one question carrying both; a move that completes the payment carries the method alone', $got, [
    'refused' => [[false, $why($b, $name), 1], [$question(PM_GATEWAY, $b, 'pending', 'cancelled', $std)], $on($gatewayA)],
    'moved and cancelled' => [[true, '', 1], [$question(PM_GATEWAY, $b, 'pending', 'cancelled', $std)], $on($std, 'cancelled', 'PM3')],
    'moved and failed' => [[true, '', 1], [$question(PM_GATEWAY, $c, 'pending', 'failed', $std)], $on($std, 'failed')],
    'moved and completed' => [[true, '', 1], [$question(PM_GATEWAY, $d, 'pending', '', $std)], $on($std, 'completed')],
]);

// [PM4]
$e = $pay();
$got = [$act($save($e, ['id_payment_method' => $gatewayB])), PaymentMoveCheckPlugin::$asked, $row($e)];
$k->check('[PM4] ★ a move to another method of the same plugin asks too', $got, [[true, '', 1], [$question(PM_GATEWAY, $e, 'pending', '', $gatewayB)], $on($gatewayB)]);

// [PM5]
$f = $pay();
$own = $pay();
$paid = $pay('completed');
$referenced = $pay('pending', ['transaction_id' => 'pm_' . $k->run . '_ref']);
$refund = $pay('pending', ['payment_type' => 'refund', 'amount' => 2.0, 'id_refunded_payment' => $pay('completed')]);
$got = [
    'its own method again' => $act($save($f, ['id_payment_method' => $gatewayA, 'note' => 'PM5']), $refuses),
    'a new payment' => $act(static function ($m) use ($order, $gatewayB): bool {
        $data = ['id' => 0, 'id_order' => $order, 'id_payment_method' => $gatewayB, 'payment_type' => 'payment', 'transaction_status' => 'pending', 'amount' => 5.0];

        return $m->saveOrderPayment($data);
    }, $refuses),
    'the plugin\'s own move' => $act(static fn (): bool => $gateway->moveMine($own, $gatewayB), $refuses),
];
$k->check('[PM5] ★ a save that repeats the payment\'s own method, a new payment and the plugin\'s own move to another method of its own ask nothing', [$got, $row($f), $row($own)], [
    array_fill_keys(array_keys($got), [true, '', 0]), $on($gatewayA, 'pending', 'PM5'), $on($gatewayB),
]);
$fixed = static fn (int $id): string => sprintf(Text::_('COM_ALFA_PAYMENT_METHOD_GATEWAY_FIXED'), $id, PM_GATEWAY);
$asRefund = $act($save($refund, ['id_payment_method' => $std]), $refuses);
$k->check('[PM5] ★ a payment its gateway collected keeps its method, in the ledger\'s own words, and no plugin is asked; a refund\'s save asks none either', [
    'its money came in' => [$kept($save($paid, ['id_payment_method' => $std]), $fixed($paid)), $row($paid)],
    'it carries its provider\'s reference' => [$kept($save($referenced, ['id_payment_method' => $std]), $fixed($referenced)), $row($referenced)],
    'a refund' => [$refund > 0, str_contains($asRefund[1], $reason), $asRefund[2]],
], [
    'its money came in' => [[false, true, false, 0], $on($gatewayA, 'completed')],
    'it carries its provider\'s reference' => [[false, true, false, 0], $on($gatewayA)],
    'a refund' => [true, false, 0],
]);

// [PM6]
$reference = 'pm_' . $k->run . '_auth';
$held = $pay('authorized', ['payment_type' => 'authorization', 'transaction_id' => $reference]);
$free = $pay('authorized', ['payment_type' => 'authorization']);
$stored = static fn (int $id): string => (string) $db->setQuery("SELECT COALESCE(transaction_id, '') FROM `{$p}alfa_order_payments` WHERE id = {$id}")->loadResult();
$k->check('[PM6] ★ (changelog: an authorization keeps its method and its provider\'s reference as a payment does) an authorization that carries its provider\'s reference keeps its method and that reference, in the ledger\'s own words, and no plugin is asked', [
    'its method' => [$kept($save($held, ['id_payment_method' => $std]), $fixed($held)), $row($held)],
    'its reference' => [$kept($save($held, ['transaction_id' => 'another reference']), sprintf(Text::_('COM_ALFA_PAYMENT_PROVIDER_ID_FIXED'), $held, PM_GATEWAY, $reference)), $stored($held)],
], [
    'its method' => [[false, true, false, 0], $on($gatewayA, 'authorized')],
    'its reference' => [[false, true, false, 0], $reference],
]);
$got = [
    $act($save($free, ['id_payment_method' => $std]), $refuses), PaymentMoveCheckPlugin::$asked, $row($free),
    $act($save($free, ['id_payment_method' => $std])), $row($free),
];
$k->check('[PM6] ★ an authorization with no reference of its provider moves once its plugin has no objection', $got, [
    [false, $why($free, $name), 1], [$question(PM_GATEWAY, $free, 'authorized', '', $std)], $on($gatewayA, 'authorized'),
    [true, '', 1], $on($std, 'authorized'),
]);

// [PM7] Its name is the row's own: the change made meanwhile is made in the row alone.
$g = $pay();
$h = $pay();
$told = static fn (int $id): array => [false, $changed($id), 1];
$got = ['another method of its plugin' => [$act($save($g, ['id_payment_method' => $std, 'note' => 'PM7']), $sets($g, 'id_payment_method', (string) $gatewayB)), $row($g)]];
$sets($g, 'id_payment_method', (string) $gatewayA)();
$got['its status'] = [$act($save($g, ['id_payment_method' => $std, 'note' => 'PM7']), $sets($g, 'transaction_status', 'authorized')), $row($g)];
$got['a cancel, another method of its plugin'] = [$act($save($h, ['transaction_status' => 'cancelled', 'note' => 'PM7']), $sets($h, 'id_payment_method', (string) $gatewayB)), $row($h)];
$k->check('[PM7] ★ a payment that changed while its plugin was asked is not written, and staff are told to open the order again: its method or its status during a move, its method during a cancel', $got, [
    'another method of its plugin' => [$told($g), [$gatewayB, PM_GATEWAY, $names[$gatewayA], 'pending', '']],
    'its status' => [$told($g), $on($gatewayA, 'authorized')],
    'a cancel, another method of its plugin' => [$told($h), [$gatewayB, PM_GATEWAY, $names[$gatewayA], 'pending', '']],
]);

// [PM8]
$q = $pay();
$sentence = 'The page of "' . $k->run . '" stays open until 14:20 & money that comes in is <b>recorded</b>.';
$said = sprintf(Text::_('COM_ALFA_PAYMENT_PLUGIN_NOTICE'), $q, $name, $sentence);
WriteWarnings::take();
$got = [$act($save($q, ['id_payment_method' => $std]), static fn ($event) => $event->setNotice($sentence)), WriteWarnings::take(), $row($q)];
$k->check('[PM8] ★ a plugin that allows the move with a sentence of its own: the move is written, and staff and the REST warnings carry the sentence', $got, [
    [true, $said, 1], [['code' => 'gateway_notice', 'detail' => $said, 'pointer' => '']], $on($std),
]);

// [PM9]
$r = $pay();
$s = $pay();
$asStaff = static fn (int $id): Closure => static fn (): int => PaymentLedger::updateIfStatus(id: $id, data: ['id_order' => $order, 'id_payment_method' => $std, 'transaction_status' => 'cancelled'], expectedStatus: 'pending', staff: true);
$refused = $act($asStaff($r), $refuses);
$got = [[$refused[0], str_contains($refused[1], $reason), $refused[2]], PaymentMoveCheckPlugin::$asked, $row($r), $act($asStaff($r)), $row($r)];
$k->check('[PM9] ★ the ledger\'s compare-and-set as staff asks as the form does: refused it writes nothing, allowed it moves and cancels', $got, [
    [PaymentLedger::WRITE_FAILED, true, 1], [$question(PM_GATEWAY, $r, 'pending', 'cancelled', $std)], $on($gatewayA),
    [PaymentLedger::WRITE_OK, '', 1], $on($std, 'cancelled'),
]);
$past = $act($save($s, ['id_payment_method' => $std, 'amount' => 5000.0]));
$k->check('[PM9] ★ the order\'s money rules still judge the save after the answer: a move that also raises the amount past the order\'s total is asked about, then refused, and nothing is written', [
    $past[0], $past[1] !== '', $past[2], PaymentMoveCheckPlugin::$asked, $row($s),
], [false, true, 1, [$question(PM_GATEWAY, $s, 'pending', '', $std)], $on($gatewayA)]);

// [PM11]
$t = $pay('pending', ['id_payment_method' => $std]);
$got = [$act($save($t, ['id_payment_method' => $gatewayA])), PaymentMoveCheckPlugin::$asked, $row($t)];
$k->check('[PM11] ★ the Standard method\'s plugin is asked as any other when a payment of its own moves away', $got, [
    [true, '', 1], [$question('standard', $t, 'pending', '', $gatewayA)], $on($gatewayA),
]);

// [PM12] The gateway's Access set to a view level of the run's own, which no account holds; REST in a process of its
// own. Joomla keeps the plugins a request loads, so this process reads them again once the Access has changed.
$u = $pay();
$v = $pay();
$api = ApiCall::open($db, (string) $app->get('secret'));
$level = (object) ['title' => $k->run, 'ordering' => 0, 'rules' => '[]'];
$db->insertObject('#__viewlevels', $level, 'id');
$access = static function (int $to) use ($db, $p): void {
    $db->setQuery("UPDATE `{$p}extensions` SET access = {$to} WHERE type = 'plugin' AND element = " . $db->quote(PM_GATEWAY) . " AND folder = 'alfa-payments'")->execute();
    (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
};
$notLoaded = static fn (int $id): string => sprintf(Text::_('COM_ALFA_PAYMENT_CANCEL_PLUGIN_NOT_LOADED'), $id, $name);
$access((int) $level->id);

try {
    $onPage = $act($save($u, ['id_payment_method' => $std]));
    $overRest = $api->request('PATCH', 'v1/alfa/orders/' . $order . '/payments/' . $v, ['id_payment_method' => $std], raw: true);
} finally {
    $access(1);
}

$k->check('[PM12] ★ a plugin whose Access is a view level the account does not hold: the move is refused on the page and over REST (409), naming the payment and the plugin and saying that a move asks it, and nothing is written', [
    $onPage, (int) $overRest['status'], ApiCall::errorTitle($overRest), $row($u), $row($v), str_contains($notLoaded($u), 'or moved to another payment method'),
], [[false, $notLoaded($u), 0], 409, $notLoaded($v), $on($gatewayA), $on($gatewayA), true]);

// [PM10] The gateway disabled in the run's own #__extensions; REST in a process of its own.
$m = $pay();
$n = $pay();
$db->setQuery("UPDATE `{$p}extensions` SET enabled = 0 WHERE type = 'plugin' AND element = " . $db->quote(PM_GATEWAY) . " AND folder = 'alfa-payments'")->execute();
(new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
$unasked = static fn (int $id): string => sprintf(Text::_('COM_ALFA_PAYMENT_MOVED_UNASKED'), $id, $name, Text::_('COM_ALFA_PLUGIN_STATE_DISABLED'));
WriteWarnings::take();
$got = [$act($save($m, ['id_payment_method' => $std])), WriteWarnings::take(), $row($m)];
$k->check('[PM10] ★ a disabled plugin: the move goes on and says that the provider was not asked, in the move\'s own words', $got, [
    [true, $unasked($m), 0], [['code' => 'gateway_not_asked', 'detail' => $unasked($m), 'pointer' => '']], $on($std),
]);
$done = $api->request('PATCH', 'v1/alfa/orders/' . $order . '/payments/' . $n, ['id_payment_method' => $std], raw: true);
$body = json_decode((string) $done['body'], true);
$k->check('[PM10] ★ over REST: the move answers 200 with the warning gateway_not_asked', [(int) $done['status'], $body['meta']['warnings'] ?? null, $row($n)], [
    200, [['code' => 'gateway_not_asked', 'detail' => $unasked($n), 'pointer' => '']], $on($std),
]);

$k->finish();

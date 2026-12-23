<?php

/**
 * A SHIPMENT IS NOT DELETED, CANCELLED OR MOVED TO ANOTHER SHIPPING METHOD BY HAND BEFORE ITS CARRIER'S PLUGIN IS ASKED.
 *
 * A parcel booked with a carrier and then deleted, set to cancelled or moved to another shipping method on the order
 * alone stayed booked at the carrier and nobody was told. The order model, where the order screen and the REST API write
 * a shipment, now asks the plugin the shipment records (onAdminShipmentCancel), which may refuse with its reason.
 *
 *   [SC1] ★ a delete the plugin refuses: the shipment and the plugin are named, with its reason or that it gave none;
 *         the shipment stays. The plugin is handed the order, the shipment as it stands and that it is a delete, with
 *         no transaction open.
 *   [SC2] ★ a change to cancelled the plugin refuses: nothing of the save is written, its other fields included.
 *   [SC3] ★ with no objection both go on, asked once each.
 *   [SC4] ★ not asked: another field or status saved, a shipment cancelled already saved again, a new shipment, a
 *         shipment the ledger keeps itself (it left), and the plugin's own cancel and delete.
 *   [SC5] ★ a plugin that fails while it is asked: nothing is written, a plain sentence, its reason in the log.
 *   [SC6] ★ a plugin that is disabled: the delete is refused with what to do; the change to cancelled goes on and says
 *         that the carrier was not asked; over REST 409, and 200 with the warning carrier_not_asked.
 *   [SC7] ★ while the shipment is being booked in another window nothing is asked and nothing is written.
 *   [SC8] ★ a shipment moved to another plugin's method while its plugin was asked is not written.
 *   [SC9] ★ a plugin that cancels the parcel at its carrier and records it, then allows: the change goes on.
 *   [SC10] ★ a move the plugin refuses: nothing of the save is written; the plugin is handed the shipment as it stands
 *         and the method it would move to.
 *   [SC11] ★ with no objection the move goes on, asked once, of the plugin the shipment leaves: to another plugin's
 *         method, to another method of the same plugin, and with a change to cancelled in the same save.
 *   [SC12] ★ not asked: the shipment's own method sent again with another field, and no method sent; written also while
 *         the shipment is being booked in another window, where a move is neither asked nor written.
 *   [SC13] ★ a plugin that is disabled: the move goes on and says that the former carrier was not asked; over REST 200
 *         with the warning carrier_not_asked at /id_shipment_method.
 *   [SC14] ★ a shipment given another method while its plugin was asked is not written, the same plugin's included.
 *   [SC15] ★ a status that is not one of the ledger's own words, letter for letter, is refused for that word: the
 *         column holds any text, so "CANCELLED" was written as it came, a status the ledger does not know, and the
 *         carrier was not asked. A change by the form asks no carrier, about a move in the same save either; a new
 *         shipment, the ledger's compare-and-set and a plugin's own write are refused the same; over REST 422 at the
 *         field.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php): tables of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/shipment-cancel-check-suite.php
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

use Alfa\Component\Alfa\Administrator\Event\Shipments\AdminShipmentCancelEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentBookingLock;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;

/** The Standard carrier's plugin, which keeps what it was asked and answers what the arm sets. */
final class ShipmentCancelCheckCarrier extends ShipmentsPlugin
{
    /** @var list<array> */
    public array $asked = [];

    public ?Closure $answers = null;

    public function onAdminShipmentCancel(AdminShipmentCancelEvent $event): void
    {
        $this->asked[] = [
            $event->getOrder()->id(), $event->getShipment()->id(), $event->getShipment()->status(), $event->isDelete(),
            TransactionState::isOpen(Factory::getContainer()->get('DatabaseDriver')),
        ];
        parent::onAdminShipmentCancel($event);
        $this->answers?->__invoke($event);
    }

    public function cancelMine(int $id, int $order): bool
    {
        return (bool) $this->shipmentUpdate($id)->set('id_order', $order)->cancelled()->save();
    }

    public function deleteMine(int $id, int $order): bool
    {
        return $this->deleteShipment($id, $order);
    }

    /** The plugin's own change of a shipment's status to a word it did not take from the ledger. */
    public function setMine(int $id, int $order, string $status): bool
    {
        return (bool) $this->shipmentUpdate($id)->set('id_order', $order)->set('status', $status)->save();
    }

    public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
    {
    }

    public function onCartView($event): void
    {
    }

    public function onItemView($event): void
    {
    }
}

$k = new DisputeKit('shipment cancel check', run: 'zshcancel');
MailOff::engage();

$app = Factory::getApplication();
$db = $k->db;
$p = $k->p;
$order = $k->order($k->method());
$carrier = new ShipmentCancelCheckCarrier(['name' => 'standard', 'type' => 'alfa-shipments', 'params' => new Registry()]);
$name = AlfaPluginHelper::get()->storedName('alfa-shipments', 'standard');
$real = $app->bootPlugin('standard', 'alfa-shipments');
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-shipments'] = $carrier;

$parcel = static fn (string $status = 'pending'): int => (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => $status]);
$row = static fn (int $id): ?array => $db->setQuery("SELECT status, COALESCE(tracking_number, '') AS tracking FROM `{$p}alfa_order_shipments` WHERE id = {$id}")->loadRow();
$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

/** One act on the order model: [done, what staff read, how often the plugin was asked]. */
$act = static function (callable $do, ?Closure $answers = null) use ($app, $carrier, $model): array {
    $app->getMessageQueue(true);
    $carrier->asked = [];
    $carrier->answers = $answers;

    try {
        $done = $do($model());
    } finally {
        $carrier->answers = null;
    }

    return [$done, html_entity_decode(implode(' ', array_column($app->getMessageQueue(true), 'message')), ENT_QUOTES, 'UTF-8'), count($carrier->asked)];
};
$delete = static fn (int $id): Closure => static fn ($m): bool => $m->deleteOrderShipment($id, $order);
$save = static fn (int $id, array $fields): Closure => static function ($m) use ($id, $fields, $order): bool {
    $data = ['id' => $id, 'id_order' => $order] + $fields;

    return $m->saveOrderShipment($data);
};
$reason = 'The parcel "' . $k->run . '" is booked & <b>waits</b>.';
$refuses = static fn ($event) => $event->setError($reason);
$why = static fn (int $id): string => "Shipment #{$id} was not changed. The plugin {$name} refused: {$reason}";

// [SC1]
$a = $parcel();
$got = [$act($delete($a), $refuses), $carrier->asked, $act($delete($a), static fn ($event) => $event->setResult(false)), $row($a)];
$k->check('[SC1] ★ a refused delete names the shipment, the plugin and its reason, or that it gave none; the shipment stays; asked with no transaction open', $got, [
    [false, $why($a), 1], [[$order, $a, 'pending', true, false]], [false, "Shipment #{$a} was not changed. The plugin {$name} refused and gave no reason.", 1], ['pending', ''],
]);

// [SC2]
$got = [$act($save($a, ['status' => 'cancelled', 'tracking_number' => 'SC2']), $refuses), $carrier->asked, $row($a)];
$k->check('[SC2] ★ a refused change to cancelled writes nothing of the save', $got, [[false, $why($a), 1], [[$order, $a, 'pending', false, false]], ['pending', '']]);

// [SC3]
$b = $parcel();
$got = [$act($save($a, ['status' => 'cancelled'])), $row($a), $act($delete($b)), $row($b)];
$k->check('[SC3] ★ with no objection the cancel and the delete go on, asked once each', $got, [[true, '', 1], ['cancelled', ''], [true, '', 1], null]);

// [SC4]
$c = $parcel();
$d = $parcel();
$left = $parcel();
$got = [
    'a tracking number' => $act($save($c, ['tracking_number' => 'SC4']), $refuses),
    'shipped' => $act($save($left, ['status' => 'shipped']), $refuses),
    'cancelled again' => $act($save($a, ['status' => 'cancelled', 'tracking_number' => 'again']), $refuses),
    'a new one' => $act(static function ($m) use ($order, $k): bool {
        $data = ['id' => 0, 'id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'cancelled'];

        return $m->saveOrderShipment($data);
    }, $refuses),
    'its own cancel' => $act(static fn (): bool => $carrier->cancelMine($c, $order), $refuses),
    'its own delete' => $act(static fn (): bool => $carrier->deleteMine($d, $order), $refuses),
];
$k->check('[SC4] ★ another change, one cancelled already, a new shipment and the plugin\'s own cancel and delete ask nothing', $got, array_fill_keys(array_keys($got), [true, '', 0]));
$kept = $act($delete($left), $refuses);
$k->check('[SC4] ★ a shipment that left is kept by the ledger, in its own words, and no plugin is asked', [$kept[0], str_contains($kept[1], "Shipment #{$left} was not deleted: it left the shop"), $kept[2], $row($left)[0]], [false, true, 0, 'shipped']);

// [SC5]
$e = $parcel();
$raw = 'carrier down ' . $k->run;
$log = $app->get('log_path') . '/com_alfa_orders.php';
$from = is_file($log) ? (int) filesize($log) : 0;
$fails = static function () use ($raw): void {
    throw new RuntimeException($raw);
};
$got = [$act($delete($e), $fails), $act($save($e, ['status' => 'cancelled']), $fails), $row($e)];
clearstatcache();
$plain = [false, $got[0][1], 1];
$k->check('[SC5] ★ a plugin that fails while it is asked: nothing is written, and its reason is in the log, once each', [$got, $got[0][1] !== '', substr_count((string) file_get_contents($log, offset: $from), $raw)], [[$plain, $plain, ['pending', '']], true, 2]);

// [SC7]
$other = BackgroundTables::second();
$other->setQuery('SELECT GET_LOCK(' . $db->quote(ShipmentBookingLock::name($db, $e)) . ', 0)')->loadResult();
$busy = [false, sprintf(Text::_('COM_ALFA_SHIPMENT_CANCEL_BUSY'), $e), 0];

try {
    $got = [$act($delete($e)), $act($save($e, ['status' => 'cancelled'])), $row($e)];
} finally {
    $other->disconnect();
}

$k->check('[SC7] ★ while it is being booked in another window: not asked, not written, and said so', $got, [$busy, $busy, ['pending', '']]);

// [SC8]
$moves = static fn () => $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET shipment_method_type = 'another' WHERE id = {$e}")->execute();
$got = [$act($delete($e), $moves), $row($e)];
$db->setQuery("UPDATE `{$p}alfa_order_shipments` SET shipment_method_type = 'standard' WHERE id = {$e}")->execute();
$k->check('[SC8] ★ moved to another plugin\'s method while its plugin was asked: not written, and said so', $got, [[false, sprintf(Text::_('COM_ALFA_SHIPMENT_CANCEL_CHANGED'), $e), 1], ['pending', '']]);

// [SC9]
$f = $parcel();
$records = static fn ($event) => $carrier->cancelMine($event->getShipment()->id(), $order);
$got = [$act($save($e, ['status' => 'cancelled', 'tracking_number' => 'SC9']), $records), $row($e), $act($delete($f), $records), $row($f)];
$k->check('[SC9] ★ a plugin that cancels at its carrier and records it, then allows: the change goes on', $got, [[true, '', 1], ['cancelled', 'SC9'], [true, '', 1], null]);

// [SC10] to [SC14]: the move, to a second method of the same plugin and to one of another plugin.
$second = OwnMethods::shipment(['type' => 'standard', 'name' => 'Second ' . $k->run, 'params' => []]);
$foreign = OwnMethods::shipment(['type' => 'another', 'name' => 'Another ' . $k->run, 'params' => []]);
$ofRow = static fn (int $id): ?array => array_map('strval', $db->setQuery("SELECT id_shipment_method, shipment_method_type, shipment_method_name, COALESCE(tracking_number, ''), status FROM `{$p}alfa_order_shipments` WHERE id = {$id}")->loadRow() ?? []);
$told = [];
$tells = static function ($event) use (&$told): void {
    $told[] = [$event->getShipment()->methodId(), $event->isDelete(), $event->getNewMethodId()];
};
$m = $parcel();
$as = $ofRow($m);
$got = [$act($save($m, ['id_shipment_method' => $foreign, 'status' => 'pending', 'tracking_number' => 'SC10']), static function ($event) use ($tells, $refuses): void {
    $tells($event);
    $refuses($event);
}), $told, $ofRow($m)];
$k->check('[SC10] ★ a refused move writes nothing of the save; the plugin is handed the shipment as it stands and the method it would move to', $got, [[false, $why($m), 1], [[$k->carrier, false, $foreign]], $as]);

$told = [];
$got = [
    'the same plugin\'s other method' => [$act($save($m, ['id_shipment_method' => $second, 'tracking_number' => 'SC11']), $tells), $ofRow($m)],
    'another plugin\'s' => [$act($save($m, ['id_shipment_method' => $foreign]), $tells), $ofRow($m)],
];
$both = $parcel();
$got['cancelled too'] = [$act($save($both, ['id_shipment_method' => $second, 'status' => 'cancelled']), $tells), $ofRow($both)];
$k->check('[SC11] ★ with no objection the move goes on, asked once, of the plugin the shipment leaves', [$got, $told], [[
    'the same plugin\'s other method' => [[true, '', 1], [(string) $second, 'standard', 'Second ' . $k->run, 'SC11', 'pending']],
    'another plugin\'s' => [[true, '', 1], [(string) $foreign, 'another', 'Another ' . $k->run, 'SC11', 'pending']],
    'cancelled too' => [[true, '', 1], [(string) $second, 'standard', 'Second ' . $k->run, '', 'cancelled']],
], [[$k->carrier, false, $second], [$second, false, $foreign], [$k->carrier, false, $second]]]);

$n = $parcel();
$got = [
    'its own method again' => [$act($save($n, ['id_shipment_method' => $k->carrier, 'status' => 'pending', 'tracking_number' => 'SC12']), $refuses), $row($n)],
    'no method' => [$act($save($n, ['tracking_number' => 'SC12b']), $refuses), $row($n)],
];
$other = BackgroundTables::second();
$other->setQuery('SELECT GET_LOCK(' . $db->quote(ShipmentBookingLock::name($db, $n)) . ', 0)')->loadResult();

try {
    $got['while it is booked'] = [
        $act($save($n, ['id_shipment_method' => $k->carrier, 'tracking_number' => 'SC12c'])), $row($n),
        $act($save($n, ['id_shipment_method' => $second, 'tracking_number' => 'moved'])), $row($n),
    ];
} finally {
    $other->disconnect();
}

$k->check('[SC12] ★ the shipment\'s own method sent again asks nothing and waits for no booking; a move waits', $got, [
    'its own method again' => [[true, '', 0], ['pending', 'SC12']],
    'no method' => [[true, '', 0], ['pending', 'SC12b']],
    'while it is booked' => [[true, '', 0], ['pending', 'SC12c'], [false, sprintf(Text::_('COM_ALFA_SHIPMENT_CANCEL_BUSY'), $n), 0], ['pending', 'SC12c']],
]);

$moves = static fn () => $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET id_shipment_method = {$second} WHERE id = {$n}")->execute();
$got = [$act($save($n, ['id_shipment_method' => $foreign, 'tracking_number' => 'SC14']), $moves), $row($n), $act($delete($n), static fn () => $db->setQuery("UPDATE `{$p}alfa_order_shipments` SET id_shipment_method = {$k->carrier} WHERE id = {$n}")->execute()), $row($n)];
$changed = [false, sprintf(Text::_('COM_ALFA_SHIPMENT_CANCEL_CHANGED'), $n), 1];
$k->check('[SC14] ★ given another method of the same plugin while its plugin was asked: not written, and said so', $got, [$changed, ['pending', 'SC12c'], $changed, ['pending', 'SC12c']]);

// [SC15] The ledger reads a shipment's status exactly, and its column holds any text. Each carrier here would refuse.
$words = 'pending, shipped, delivered, cancelled, on_hold, returned';

/** One refused write: [done, the ledger's reason for that word among what staff read, how often the plugin was asked]. */
$noWord = static function (callable $do, string $word) use ($act, $refuses, $words): array {
    [$done, $read, $asked] = $act($do, $refuses);

    return [$done, str_contains($read, 'status ' . json_encode($word) . ' is none of: ' . $words), $asked];
};
$held = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order = {$order}")->loadResult();
$got = [];
$want = [];

// A change by the form: the carrier would be asked about "cancelled", and about a move to another method.
foreach (['CANCELLED', 'Cancelled', 'cancelled ', 'nonsense', ''] as $word) {
    $id = $parcel();
    $got['the form: ' . json_encode($word)] = [$noWord($save($id, ['status' => $word, 'tracking_number' => 'SC15']), $word), $row($id)];
    $want['the form: ' . json_encode($word)] = [[false, true, 0], ['pending', '']];
}

$moved = $parcel();
$stood = $ofRow($moved);
$got['the form: "CANCELLED" and another shipping method'] = [$noWord($save($moved, ['status' => 'CANCELLED', 'id_shipment_method' => $foreign]), 'CANCELLED'), $ofRow($moved) === $stood];
$want['the form: "CANCELLED" and another shipping method'] = [[false, true, 0], true];
$k->check('[SC15] ★ a change to a status that is not the ledger\'s own word, letter for letter, is refused for that word, and the carrier is not asked, about a move in the same save either', $got, $want);

// A new shipment, the ledger's compare-and-set and a plugin's own write ask no carrier in any case: refused for the word.
$cas = $parcel();
$own = $parcel();
$before = $held();
$k->check('[SC15] ★ a new shipment, the compare-and-set and a plugin\'s own write with such a status are refused for that word, and nothing is written', [
    'the form: a new shipment as "DELIVERED"' => array_slice($noWord(static function ($m) use ($order, $k): bool {
        $data = ['id' => 0, 'id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'DELIVERED'];

        return $m->saveOrderShipment($data);
    }, 'DELIVERED'), 0, 2),
    'rows it added' => $held() - $before,
    'the compare-and-set' => [array_slice($noWord(static fn (): int => ShipmentLedger::updateIfStatus(id: $cas, data: ['id_order' => $order, 'status' => 'Delivered'], expectedStatus: 'pending'), 'Delivered'), 0, 2), $row($cas)],
    'a plugin\'s own write' => [array_slice($noWord(static fn (): bool => $carrier->setMine($own, $order, 'SHIPPED'), 'SHIPPED'), 0, 2), $row($own)],
], [
    'the form: a new shipment as "DELIVERED"' => [false, true],
    'rows it added' => 0,
    'the compare-and-set' => [[ShipmentLedger::WRITE_FAILED, true], ['pending', '']],
    'a plugin\'s own write' => [[false, true], ['pending', '']],
]);

// [SC6] and [SC13] The plugin as the site has it, disabled in the run's own #__extensions; REST in processes of their own.
ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-shipments'] = $real;
$g = $parcel();
$h = $parcel();
$db->setQuery("UPDATE `{$p}extensions` SET enabled = 0 WHERE type = 'plugin' AND element = 'standard' AND folder = 'alfa-shipments'")->execute();
(new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
$state = Text::_('COM_ALFA_PLUGIN_STATE_DISABLED');
$notDeleted = static fn (int $id): string => sprintf(Text::_('COM_ALFA_SHIPMENT_DELETE_PLUGIN_UNAVAILABLE'), $id, $name, $state);
$unasked = static fn (int $id): string => sprintf(Text::_('COM_ALFA_SHIPMENT_CANCELLED_UNASKED'), $id, $name, $state);
$got = [$act($delete($g)), $row($g), $act($save($g, ['status' => 'cancelled'])), $row($g)];
$k->check('[SC6] ★ a disabled plugin: the delete is refused with what to do, the cancel goes on and says the carrier was not asked', $got, [[false, $notDeleted($g), 0], ['pending', ''], [true, $unasked($g), 0], ['cancelled', '']]);
$api = ApiCall::open($db, (string) $app->get('secret'));
$path = 'v1/alfa/orders/' . $order . '/shipments/' . $h;
$refused = $api->request('DELETE', $path, raw: true);
$stood = $row($h);
$done = $api->request('PATCH', $path, ['status' => 'cancelled'], raw: true);
$body = json_decode((string) $done['body'], true);
$k->check('[SC6] ★ over REST: the delete 409 with the sentence, the cancel 200 with the warning carrier_not_asked', [
    (int) $refused['status'], ApiCall::errorTitle($refused), $stood, (int) $done['status'], $body['meta']['warnings'] ?? null, $row($h),
], [409, $notDeleted($h), ['pending', ''], 200, [['code' => 'carrier_not_asked', 'detail' => $unasked($h), 'pointer' => '/status']], ['cancelled', '']]);

// [SC13]
$i = $parcel();
$j = $parcel();
$unmoved = static fn (int $id): string => sprintf(Text::_('COM_ALFA_SHIPMENT_MOVED_UNASKED'), $id, $name, $state);
$moved = [(string) $foreign, 'another', 'Another ' . $k->run, '', 'pending'];
$got = [$act($save($i, ['id_shipment_method' => $foreign])), $ofRow($i)];
$done = $api->request('PATCH', 'v1/alfa/orders/' . $order . '/shipments/' . $j, ['id_shipment_method' => $foreign], raw: true);
$body = json_decode((string) $done['body'], true);
$k->check('[SC13] ★ a disabled plugin: the move goes on and says the former carrier was not asked, over REST with the warning carrier_not_asked', [
    $got, (int) $done['status'], $body['meta']['warnings'] ?? null, $ofRow($j),
], [[[true, $unmoved($i), 0], $moved], 200, [['code' => 'carrier_not_asked', 'detail' => $unmoved($j), 'pointer' => '/id_shipment_method']], $moved]);

// [SC15] over REST: the door answers for the field, and nothing is written.
$q = $parcel();
$before = $held();
$answered = static fn (array $answer): array => [(int) $answer['status'], ApiCall::errorTitle($answer), (string) ($answer['json']['errors'][0]['source']['pointer'] ?? '')];
$k->check('[SC15] ★ over REST a status that is not the ledger\'s word, letter for letter, answers 422 at its field, and nothing is written', [
    'a change' => $answered($api->request('PATCH', 'v1/alfa/orders/' . $order . '/shipments/' . $q, ['status' => 'CANCELLED'], raw: true)),
    'a new shipment' => $answered($api->request('POST', 'v1/alfa/orders/' . $order . '/shipments', ['id_shipment_method' => $k->carrier, 'status' => 'Shipped'], raw: true)),
    'the shipment' => $row($q),
    'rows added' => $held() - $before,
], [
    'a change' => [422, 'status must be one of: ' . $words . '. Nothing was saved.', '/status'],
    'a new shipment' => [422, 'status must be one of: ' . $words . '. Nothing was saved.', '/status'],
    'the shipment' => ['pending', ''],
    'rows added' => 0,
]);

$k->finish();

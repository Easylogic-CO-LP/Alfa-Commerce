<?php

/**
 * THE ORDERS LIST'S DELETE SAYS WHAT IT WILL DO, AND DOES WHAT IT SAID.
 *
 * The list's Delete Permanently asks the server about the ticked orders before it opens its popup (the task
 * orders.deleteCheck, OrderDeleteCheck): which of them will be deleted, which are kept and by what, and what goes with an
 * order. The popup's red button posts the ones that can be deleted, so one kept order no longer holds back the others.
 * The rule is read once (OrderEvidence::records()): the popup and the delete say the same of an order.
 *
 *   [OD1] ★ one rule: for an order kept by each kind of record, and for free ones, the popup keeps exactly the orders the
 *         model refuses, and names the records the model's own refusal names. An order that names no currency is kept in
 *         both, by OrderCurrency's sentence.
 *   [OD2] ★ several orders, some of them kept: the header and the red button count those that will be deleted; each order
 *         with its number, date, customer, total with its currency and status, the kept ones with their records; what
 *         goes with an order, its stock, and that it cannot be undone.
 *   [OD3] ★ what the popup sends is what the delete takes: the orders it named are deleted, every row of them gone and
 *         their stock back; the kept one stays.
 *   [OD4] ★ none can be deleted: no red button's word, the header says so, and nothing is said to go.
 *   [OD5] a guest's details are named when a guest's order goes, the account when a customer's does.
 *   [OD6] ★ a name is the customer's own text: printed escaped, in both lists.
 *   [OD7] ★ the question itself: every table of the run reads the same after it, and no payment plugin is asked; the
 *         delete asks it once.
 *   [OD8] ★ bounded: of many orders each group names its first ten, then how many more, and all that can be deleted are
 *         still sent; the queries are as many for a few orders as for many, their totals too (OrderTotalHelper reads
 *         the same total for one order and for several).
 *   [OD9] ★ the task: with the token, by a user who may view and delete orders, it answers the popup; with a bad token,
 *         or without either right, it is refused (403); orders that are gone, or none, delete nothing; when the orders
 *         cannot be read it says so (500), with none of the database's words.
 *   [OD10] ★ an order is deleted from the trash only: one that somebody restored after it was ticked is kept by the
 *         popup and by the delete, which says that it is no longer in the trash and deletes none of the selection;
 *         over REST too. One restored between the question and the orders' lock is kept under the lock, also when the
 *         delete runs in a transaction that began before the restore. Records that keep an order are named first, in
 *         the trash or not.
 *   [OD11] ★ a plugin that refuses the delete of an order it took the payment or the parcel of: the order and the
 *         plugin are named, with the reason the plugin gave (setError()) or that it gave none (setResult(false)), on
 *         the page and over REST (409). It keeps its order alone. One that fails while it is asked ends the delete:
 *         nothing is deleted, a plain sentence on the page and over REST (500), its reason in the log; a refusal it
 *         throws as one is a refusal. The refusals of several plugins asked before a delete are all said, each once.
 *         One enabled for a view level the account does not hold cannot be asked: the order and the plugin are named,
 *         with what to change, on the page and over REST (409), and the order stays.
 *   [census] every table of the shop's holds the rows it held, and no statement of the run named one.
 *
 * What the list's page does with the answer (the popup, the ticks, the post) is tests/admin/list-actions-suite.php's.
 *
 * THE RUN. The disputes kit's (tests/disputes/DisputeKit.php), as tests/orders/order-evidence-suite.php has it: tables
 * of its own, dropped with it. Mail is off.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/order-delete-check-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

require_once __DIR__ . '/../disputes/DisputeKit.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/AccountColumns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

use Alfa\Component\Alfa\Administrator\Event\Admin\AdminBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Payments\AdminOrderDeleteEvent as PaymentDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\AdminOrderDeleteEvent as ShipmentDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderTotalHelper;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCurrency;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderDeleteCheck;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Api\Controller\OrdersController as ApiOrdersController;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Joomla\Session\Storage\RuntimeStorage;

/** How many statements a piece of work sends to the database. */
final class OrderDeleteCheckStatements implements QueryMonitorInterface
{
    public int $sent = 0;

    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        $this->sent++;
    }

    public function stopQuery(): void
    {
    }
}

/** The end of a request: the application's close(), which ends the process on a site. */
final class OrderDeleteCheckClosed extends Exception
{
}

/** The administrator on one request of the suite's own: its account with the rights given, its session in memory. */
final class OrderDeleteCheckRequest extends AdministratorApplication
{
    private ?Session $memory = null;

    /** @param list<string> $rights The permissions the account holds. */
    public function holding(array $rights): self
    {
        $this->identity = new class ($rights) extends User {
            /** @param list<string> $rights */
            public function __construct(private array $rights)
            {
                parent::__construct();
                $this->id = 1;
                $this->guest = 0;
            }

            public function authorise($action, $assetname = null)
            {
                return \in_array($action, $this->rights, true);
            }
        };

        return $this;
    }

    public function getSession()
    {
        if ($this->memory === null) {
            $this->memory = new Session(new RuntimeStorage());
            $this->memory->start();
            $this->memory->set('session.counter', 2);
        }

        return $this->memory;
    }

    public function close($code = 0): void
    {
        throw new OrderDeleteCheckClosed();
    }
}

/** A plugin asked before an order is deleted: how often, and what it answers then ([OD11]; by default as its base). */
trait OrderDeleteCheckAsked
{
    public int $asked = 0;

    public ?Closure $answers = null;

    public function onAdminOrderDelete($event): void
    {
        $this->asked++;
        parent::onAdminOrderDelete($event);
        $this->answers?->__invoke($event);
    }
}

/** The Standard payment method's plugin. */
final class OrderDeleteCheckGateway extends DisputeKitGateway
{
    use OrderDeleteCheckAsked;
}

/** The Standard carrier's plugin. */
final class OrderDeleteCheckCarrier extends ShipmentsPlugin
{
    use OrderDeleteCheckAsked;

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

$k = new DisputeKit('order delete check', run: 'zdelcheck', stock: 5000.0);
MailOff::engage();

$app = Factory::getContainer()->get(AdministratorApplication::class);
// The popup's layout is drawn as Joomla draws a component's, through the template.
SiteTemplate::pin($app, $k->db);
$db = $k->db;
$p = $k->p;
$standard = $k->method();
$reserving = OwnStatuses::make($db, 'Check reserves ' . $k->run, ['stock_operation' => 1]);
$taking = OwnStatuses::make($db, 'Check takes <' . $k->run . '>', ['stock_operation' => 0]);

$model = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
$scalar = static fn (string $sql): mixed => $db->setQuery($sql)->loadResult();
$exists = static fn (int $order): bool => (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$order}") === 1;

/** An order of two units of the kit's product, in the trash: a customer's, or a guest's. */
$order = static function (int $status, float $total = 100.0, string $name = 'Customer', bool $guest = false) use ($k, $db, $p, $standard): int {
    $made = OrderCreator::create(draft: [
        'id_payment_method' => $standard,
        'id_user' => $guest ? 0 : $k->member,
        'customer_is_guest' => $guest ? 1 : 0,
        'customer_name' => $name,
        'customer_email' => 'check.' . strtolower($k->run) . '@example.invalid',
        'id_currency' => (int) $k->currency->getId(),
        'conversion_rate' => 1.0,
        'id_order_status' => $status,
        'source' => 'backend',
        'created_by' => 0,
        'actor_name' => $k->name . ' ' . $k->run,
        'lines' => [['id_item' => $k->item, 'quantity' => 2, 'total_price_tax_excl' => $total, 'total_price_tax_incl' => $total]],
    ]);
    $id = FixtureIds::id('alfa_orders', (int) $made->orderId);
    $db->setQuery("UPDATE `{$p}alfa_orders` SET state = -2 WHERE id = {$id}")->execute();

    return $id;
};

$pay = static fn (int $order, string $status, float $amount = 100.0): int => (int) PaymentLedger::create([
    'id_order' => $order, 'payment_type' => 'payment', 'transaction_status' => $status, 'amount' => $amount, 'id_payment_method' => $standard,
    'transaction_id' => 'od_' . $k->run . '_' . bin2hex(random_bytes(3)),
]);
$parcel = static function (int $order, string $status) use ($k): int {
    $id = (int) ShipmentLedger::create(['id_order' => $order, 'id_shipment_method' => $k->carrier, 'status' => 'pending']);

    return $status === 'pending' || ShipmentLedger::update($id, ['id_order' => $order, 'status' => $status]) ? $id : 0;
};
$document = static fn (int $order, string $number): string => AccountColumns::plant($db, 'alfa_documents', [
    'id_order' => $order, 'doc_type' => 'invoice', 'status' => DocumentHelper::STATUS_ISSUED, 'number_formatted' => $number, 'id_currency' => (int) $k->currency->getId(),
]);

/** What the model's delete answered: [deleted, its refusal as text]. */
$delete = static function (array $orders) use ($app, $model): array {
    $app->getMessageQueue(true);
    $m = $model();
    $pks = $orders;
    $done = $m->delete($pks);
    $error = (string) $m->getError();
    $app->getMessageQueue(true);

    return [$done, html_entity_decode($error, ENT_QUOTES, 'UTF-8')];
};

/** A popup's body as the reader reads it: its text, each run of spaces one, what the lists hold apart. */
$read = static function (string $html): array {
    $page = new DOMDocument();
    $page->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR);
    $text = static fn (DOMNode $node): string => trim((string) preg_replace('/\s+/u', ' ', $node->textContent));
    $lists = [];
    $says = [];

    foreach ($page->getElementsByTagName('ul') as $list) {
        $rows = array_map($text, iterator_to_array($list->getElementsByTagName('li'), false));
        str_contains($list->getAttribute('class'), 'list-group') ? $lists[] = $rows : $says = $rows;
    }

    return ['words' => array_map($text, iterator_to_array($page->getElementsByTagName('p'), false)), 'lists' => $lists, 'says' => $says, 'tags' => $page->getElementsByTagName('b')->length];
};

/** The checksum of every table of the component's in the run. */
$tables = array_map(static fn (string $table): string => '`' . $table . '`', $db->setQuery('SHOW TABLES LIKE ' . $db->quote(str_replace('_', '\\_', $p . 'alfa_') . '%'))->loadColumn());
$shop = static fn (): array => array_column($db->setQuery('CHECKSUM TABLE ' . implode(', ', $tables))->loadRowList(), 1, 0);
$stock = static fn (): array => $db->setQuery("SELECT quantity, reserved_quantity FROM `{$p}alfa_inventory_stock` WHERE item_id = {$k->item}")->loadRowList();

$records = 'An order\'s products, payments, shipments, notes and history go with it, and its files can no longer be downloaded.';
$guests = 'The details a guest gave go too, unless another order or a cart uses them.';
$stocks = 'The stock an order still holds goes back: what was taken for it returns, and what is reserved for it is released.';
$accounts = 'The customer\'s account stays.';
$why = 'An order with such records is kept. It can be cancelled, not deleted.';
$undone = 'This cannot be undone.';

// [OD1]
$cases = [
    'no payment' => static fn (int $o): string => '',
    'a payment pending' => static fn (int $o): string => $pay($o, 'pending') > 0 ? '' : 'no payment',
    'a parcel not sent' => static fn (int $o): string => $parcel($o, 'pending') > 0 ? '' : 'no parcel',
    'a payment that came in' => static fn (int $o): string => 'payment #' . $pay($o, 'completed') . ' (Completed)',
    'a payment authorized, its parcel shipped' => static fn (int $o): string => 'payment #' . $pay($o, 'authorized') . ' (Authorized), shipment #' . $parcel($o, 'shipped') . ' (Shipped)',
    'seven documents' => static function (int $o) use ($document): string {
        array_map(static fn (int $at): string => $document($o, 'OD-' . $o . '-' . $at), range(1, 7));

        return implode(', ', array_map(static fn (int $at): string => 'document OD-' . $o . '-' . $at, range(1, 5))) . ' and 2 more';
    },
    'no currency' => static function (int $o) use ($db, $p): string {
        $db->setQuery("UPDATE `{$p}alfa_orders` SET id_currency = 0 WHERE id = {$o}")->execute();

        return 'no currency';
    },
];

foreach ($cases as $what => $build) {
    $id = $order($taking);
    $kept = DisputeKit::attempt(static fn () => $build($id));
    $answer = OrderDeleteCheck::answer([$id]);
    $row = $read($answer['html'])['lists'][0][0] ?? '';
    $refused = $delete([$id]);
    $sentence = match ($kept) {
        '' => '',
        'no currency' => OrderCurrency::refusal(),
        default => 'Order #' . $id . ' has ' . $kept . '.',
    };
    $k->check('[OD1] ★ ' . $what . ': the popup and the delete judge it the same, and name the same records', [
        $answer['deletable'], $kept === '' ? '' : str_ends_with($row, $kept === 'no currency' ? $sentence : ucfirst($kept) . '.'),
        $refused[0], $sentence === '' ? $refused[1] : str_contains($refused[1], $sentence),
    ], $kept === '' ? [[$id], '', true, ''] : [[], true, false, true]);
}

// [OD2] [OD6]
$was = $stock();
$mine = $order($taking, 124.5, 'Maria <b>Pa</b> & "Co"');
$guest = $order($reserving, 39.9, 'George', guest: true);
$paid = $order($taking, 1250.0, 'Eleni <b>D</b>');
$payment = $pay($paid, 'completed', 1250.0);
$document($paid, 'OD-<b>1</b>');
$day = static fn (int $o): string => \Joomla\CMS\HTML\HTMLHelper::_('date', (string) $scalar("SELECT created FROM `{$p}alfa_orders` WHERE id = {$o}"), \Joomla\CMS\Language\Text::_('DATE_FORMAT_LC2'));
$reference = static fn (int $o): string => (string) $scalar("SELECT IFNULL(reference, '') FROM `{$p}alfa_orders` WHERE id = {$o}");
$row = static fn (int $o, string $customer, string $total, string $status, string $more = ''): string => trim((string) preg_replace('/\s+/u', ' ', implode(' ', array_filter([
    '#' . $o, $reference($o), $customer, $k->money($total)->format(), $day($o), $status, $more,
], static fn (string $part): bool => $part !== ''))));
$takes = 'Check takes <' . $k->run . '>';
$before = $shop();
$standIn = new OrderDeleteCheckGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
$answer = $k->withStandard($standIn, static fn (): array => OrderDeleteCheck::answer([$paid, $mine, $guest, 999999999, $mine]));
$said = $read($answer['html']);
$k->check('[OD2] ★ some of several are kept: the orders that will be deleted are counted and sent, in the list\'s order, one that is gone left out', [
    $answer['title'], $answer['confirm'], $answer['deletable'],
], ['Delete 2 orders permanently?', 'Delete 2 orders permanently', [$mine, $guest]]);
$k->check('[OD2] ★ [OD6] ★ each order is shown with its number, customer, total, date and status, the kept one with its records; a name is text', [$said['lists'], $said['tags']], [[
    [$row($mine, 'Maria <b>Pa</b> & "Co"', '124.50', $takes), $row($guest, 'George', '39.90', 'Check reserves ' . $k->run)],
    [$row($paid, 'Eleni <b>D</b>', '1250.00', $takes, 'Payment #' . $payment . ' (Completed), document OD-<b>1</b>.')],
], 0]);
$k->check('[OD2] ★ [OD5] it says how many of each, why one is kept, what goes with an order, and that it cannot be undone, first', [$said['words'], $said['says']], [
    [$undone, 'Will be deleted: 2', 'Cannot be deleted: 1', $why], [$records, $guests, $stocks, $accounts],
]);

// [OD7] the question, then [OD3] the delete of what it named.
$k->check('[OD7] ★ the question changes no table of the run and asks no payment plugin', [array_keys(array_diff_assoc($before, $shop())), $standIn->asked], [[], 0]);
$pending = $pay($mine, 'pending');
$deleted = $k->withStandard($standIn, static fn (): array => $delete($answer['deletable']));
$left = static fn (int $o): int => array_sum(array_map(static fn (string $table): int => (int) $scalar("SELECT COUNT(*) FROM `{$p}{$table}` WHERE id_order = {$o}"), [
    'alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_downloads',
]));
$k->check('[OD3] ★ the orders it named are deleted, every row of them gone, and the delete asks the plugin; the kept one stays', [
    $pending > 0, $deleted, [$exists($mine), $exists($guest), $exists($paid)], [$left($mine), $left($guest)], $standIn->asked,
], [true, [true, ''], [false, false, true], [0, 0], 1]);
$db->setQuery("DELETE FROM `{$p}alfa_order_payments` WHERE id_order = {$paid}")->execute();
$db->setQuery("DELETE FROM `{$p}alfa_documents` WHERE id_order = {$paid}")->execute();
$db->setQuery("DELETE FROM `{$p}alfa_order_activity_log` WHERE id_order = {$paid}")->execute();
$k->check('[OD3] ★ the stock they held is back: once the kept one is free and goes too, the stock is as it was', [$delete([$paid]), $stock()], [[true, ''], $was]);

// [OD4]
$one = $order($taking);
$two = $order($taking);
$pay($one, 'completed');
$alone = OrderDeleteCheck::answer([$one]);
$parcel($two, 'delivered');
$both = OrderDeleteCheck::answer([$one, $two]);
$said = $read($both['html']);
$k->check('[OD4] ★ none can be deleted: the header says so, there is no red button\'s word, and nothing is said to go', [
    [$alone['title'], $alone['confirm'], $alone['deletable']], [$both['title'], $both['confirm'], $both['deletable']], $said['words'], $said['says'], \count($said['lists']),
], [['The selected order cannot be deleted', '', []], ['None of the 2 selected orders can be deleted', '', []], ['Cannot be deleted: 2', $why], [], 1]);
$broken = $order($taking);
$db->setQuery("UPDATE `{$p}alfa_orders` SET id_currency = 0 WHERE id = {$broken}")->execute();
$said = $read(OrderDeleteCheck::answer([$broken])['html']);
$k->check('[OD4] an order that names no currency says that in the place of its total, and is not told to be cancelled', [
    $said['words'], str_contains($said['lists'][0][0] ?? '', OrderCurrency::notice()),
], [['Cannot be deleted: 1'], true]);

// [OD5]
$guestOnly = $read(OrderDeleteCheck::answer([$order($taking, guest: true)])['html'])['says'];
$memberOnly = $read(OrderDeleteCheck::answer([$order($taking)])['html'])['says'];
$k->check('[OD5] a guest\'s order names the guest\'s details and no account; a customer\'s the account and no details', [$guestOnly, $memberOnly], [[$records, $guests, $stocks], [$records, $stocks, $accounts]]);

// [OD8]
$many = [];

for ($at = 0; $at < 14; $at++) {
    $many[] = $order($taking, 10.0 + $at);
    $kept = $order($taking, 50.0 + $at);
    $pay($kept, 'completed', 10.0);
    $many[] = $kept;
}

/** The statements one answer takes, the languages, the statuses and the currency read before. */
$statements = static function (callable $work) use ($db): int {
    $work();
    $monitor = new OrderDeleteCheckStatements();
    $had = $db->getMonitor();
    $db->setMonitor($monitor);

    try {
        $work();
    } finally {
        $db->setMonitor($had);
    }

    return $monitor->sent;
};
$answer = OrderDeleteCheck::answer($many);
$lists = $read($answer['html'])['lists'];
$free = array_values(array_filter($many, static fn (int $at): bool => $at % 2 === 0, ARRAY_FILTER_USE_KEY));
$k->check('[OD8] ★ of fourteen that go and fourteen that stay, each list names ten and says 4 more; all fourteen are sent', [
    $answer['title'], $answer['deletable'], array_map(\count(...), $lists), [$lists[0][10] ?? '', $lists[1][10] ?? ''], str_starts_with($lists[0][9] ?? '', '#' . $free[9] . ' '),
], ['Delete 14 orders permanently?', $free, [11, 11], ['and 4 more', 'and 4 more'], true]);
$few = $statements(static fn () => OrderDeleteCheck::answer(\array_slice($many, 0, 2)));
$all = $statements(static fn () => OrderDeleteCheck::answer($many));
$k->check('[OD8] ★ twenty-eight orders take as many queries as two', [$few > 0, $all], [true, $few]);
$totals = OrderTotalHelper::getExactTotals(orderIds: $many);
$k->check('[OD8] ★ the totals read together are the ones each order reads alone', array_map(static fn (string $total): string => $k->money($total)->format(), $totals),
    array_combine($many, array_map(static fn (int $o): string => OrderTotalHelper::getOrderTotal(orderId: $o)->format(), $many)));

// [OD9]
/** One request of the task: [status, the answer's success, its message, its data]. */
$request = static function (array $orders, array $rights, bool $token = true) use ($app): array {
    $input = new Input([]);
    $asking = (new OrderDeleteCheckRequest($input, new Registry(['secret' => 'order-delete-check', 'live_site' => '', 'session_handler' => 'none', 'offset' => $app->get('offset')]), null, Factory::getContainer()))->holding($rights);
    $asking->loadLanguage($app->getLanguage());
    SiteTemplate::pin($asking);
    Factory::$application = $asking;
    $posted = [$token ? Session::getFormToken() : str_repeat('0', 32) => '1', 'cid' => array_map(strval(...), $orders)];
    $_POST = $posted;
    $input = new Input($posted);
    ob_start();

    try {
        $controller = new \Alfa\Component\Alfa\Administrator\Controller\OrdersController(['option' => 'com_alfa'], $app->bootComponent('com_alfa')->getMVCFactory(), $asking, $input);
        $controller->execute('deleteCheck');
    } catch (OrderDeleteCheckClosed) {
        // The request ended, as close() ends it.
    } finally {
        $body = (string) ob_get_clean();
        Factory::$application = $app;
        $_POST = [];
    }

    $status = array_column($asking->getHeaders(), 'value', 'name')['status'] ?? '200';
    $said = json_decode($body, true);

    return [(int) $status, $said['success'] ?? null, (string) ($said['message'] ?? ''), $said['data'] ?? null, $body];
};
$both = ['alfa.orders.view', 'alfa.orders.delete', 'core.manage'];
$id = $order($taking);
$good = $request([$id, $one], $both);
$k->check('[OD9] ★ the task answers the popup of the ticked orders', [$good[0], $good[1], $good[3]], [200, true, OrderDeleteCheck::answer([$id, $one])]);
$refusals = [
    'a bad token' => $request([$id], $both, token: false),
    'no right to delete' => $request([$id], ['alfa.orders.view', 'core.manage']),
    'no right to view' => $request([$id], ['alfa.orders.delete', 'core.manage']),
];
$k->check('[OD9] ★ a bad token, no right to delete and no right to view are refused', array_map(static fn (array $answer): array => [$answer[0], $answer[1], $answer[2] !== '', $answer[3]], $refusals),
    array_fill_keys(array_keys($refusals), [403, false, true, null]));
$nothing = ['deletable' => [], 'title' => 'Nothing was deleted', 'confirm' => '', 'html' => 'The selected orders are no longer there.'];
$k->check('[OD9] orders that are gone, or none at all, delete nothing', [$request([999999998], $both)[3], $request([], $both)[3]], [$nothing, $nothing]);
$db->setQuery("RENAME TABLE `{$p}alfa_order_payments` TO `{$p}alfa_order_payments_away`")->execute();

try {
    $failed = $request([$id], $both);
} finally {
    $db->setQuery("RENAME TABLE `{$p}alfa_order_payments_away` TO `{$p}alfa_order_payments`")->execute();
}

$k->check('[OD9] ★ orders that cannot be read: 500, said in plain words, none of the database\'s', [$failed[0], $failed[1], $failed[2], $failed[3], preg_match('/SELECT |alfa_order|SQLSTATE/', $failed[4])],
    [500, false, 'The server did not say which of the selected records can be deleted. Try again.', null, 0]);
$k->check('[OD9] the task writes nothing: its order is still there', $exists($id), true);

// [OD10]
$restore = static fn (int $o): bool => $db->setQuery("UPDATE `{$p}alfa_orders` SET state = 1 WHERE id = {$o}")->execute() !== false;
$gone = static fn (int ...$o): string => \count($o) === 1 ? "Order #{$o[0]} is no longer in the trash." : 'Orders #' . implode(', #', $o) . ' are no longer in the trash.';
$stays = $order($taking);
$live = $order($taking);
$held = $stock();
$restore($live);
$before = $shop();
$answer = OrderDeleteCheck::answer([$stays, $live]);
$said = $read($answer['html']);
$k->check('[OD10] ★ an order restored meanwhile: the popup keeps it and says that it is no longer in the trash, and offers the other', [
    $answer['title'], $answer['deletable'], str_ends_with($said['lists'][1][0] ?? '', ' ' . $gone($live)), $said['words'],
], ['Delete 1 order permanently?', [$stays], true, [$undone, 'Will be deleted: 1', 'Cannot be deleted: 1']]);
$k->check('[OD10] ★ the delete says the same of it, alone and in a selection, of which it deletes none; nothing is written', [
    $delete([$live]), $delete([$stays, $live]), array_keys(array_diff_assoc($before, $shop())),
], [[false, $gone($live)], [false, 'None of the selected orders were deleted. ' . $gone($live)], []]);
$outside = array_map(static fn (int $at): int => $order($taking), range(1, 7));
array_map($restore, $outside);
$k->check('[OD10] of seven restored, five are named and how many more', $delete($outside), [false, 'None of the selected orders were deleted. Orders #' . implode(', #', \array_slice($outside, 0, 5)) . ' and 2 more are no longer in the trash.']);
$payment = $pay($live, 'completed');
$k->check('[OD10] ★ restored, and kept by its records: the records are what both name', [
    str_ends_with($read(OrderDeleteCheck::answer([$live])['html'])['lists'][0][0] ?? '', ' Payment #' . $payment . ' (Completed).'), str_contains($delete([$live])[1], 'Order #' . $live . ' has payment #' . $payment . ' (Completed).'),
], [true, true]);

// Joomla's onContentBeforeDelete is asked after the first judgement and before the orders' lock: the restore lands
// there.
$late = $order($taking);
$held = $stock();
$restores = static function () use ($restore, $late): void {
    $restore($late);
};
$app->getDispatcher()->addListener('onContentBeforeDelete', $restores);
$answered = $delete([$late]);
$app->getDispatcher()->removeListener('onContentBeforeDelete', $restores);
$k->check('[OD10] ★ restored between the question and the lock: kept under the lock, its stock as it was', [$answered, $exists($late), $stock() === $held], [[false, $gone($late)], true, true]);

// A transaction that read before the restore still sees the order in the trash: the judgement under the lock does not.
$late = $order($taking);
$other = BackgroundTables::second();
$db->transactionStart();

try {
    $seen = (int) $scalar("SELECT state FROM `{$p}alfa_orders` WHERE id = {$late}");
    $other->setQuery("UPDATE `{$p}alfa_orders` SET state = 1 WHERE id = {$late}")->execute();
    $still = (int) $scalar("SELECT state FROM `{$p}alfa_orders` WHERE id = {$late}");
    $answered = $delete([$late]);
} finally {
    $db->transactionRollback();
    $other->disconnect();
}

$k->check('[OD10] ★ the same in a transaction that began before the restore and still reads the order in the trash', [$seen, $still, $answered, $exists($late)], [-2, -2, [false, $gone($late)], true]);
$api = ApiCall::open($db, (string) $app->get('secret'));
$rest = $api->request('DELETE', 'v1/alfa/orders/' . $late, raw: true);
$k->check('[OD10] over REST it is refused too (409)', [(int) $rest['status'], $exists($late)], [409, true]);

// [OD11] The plugins are stood in for in this process, so the API's controller runs here too.
$app->loadIdentity(new User($api->userId));
$gateway = new OrderDeleteCheckGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
$carrier = new OrderDeleteCheckCarrier(['name' => 'standard', 'type' => 'alfa-shipments', 'params' => new Registry()]);
$withCarrier = static function (callable $act) use ($app, $carrier): mixed {
    $real = $app->bootPlugin('standard', 'alfa-shipments');
    ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-shipments'] = $carrier;

    try {
        return $act();
    } finally {
        ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-shipments'] = $real;
    }
};
/** A delete on the page: [deleted, the model's error and the messages beside it, as the page prints them]. */
$page = static function (array $orders) use ($app, $model): array {
    $app->getMessageQueue(true);
    $m = $model();
    $pks = $orders;

    try {
        $done = $m->delete($pks);
    } catch (Throwable $e) {
        return ['thrown', $e->getMessage()];
    }

    return [$done, trim($m->getError() . ' ' . implode(' ', array_column($app->getMessageQueue(true), 'message')))];
};
/** A DELETE over REST: the status and the sentence it answers, or 'deleted'. */
$rest = static function (int $order) use ($app): string {
    try {
        (new ApiOrdersController(['option' => 'com_alfa'], $app->bootComponent('com_alfa')->getMVCFactory(), $app, new Input(['id' => $order])))->delete($order);

        return 'deleted';
    } catch (Throwable $e) {
        return $e->getCode() . ' ' . $e->getMessage();
    } finally {
        $app->getMessageQueue(true);
    }
};
$escaped = static fn (string $sentence): string => htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8');
$reason = 'The contract "' . $k->run . '" still runs & <b>bills</b>.';
$paid = $order($taking);
$pay($paid, 'pending');
$sent = $order($taking);
$parcel($sent, 'pending');
$free = $order($taking);

foreach (['a payment' => [$gateway, 'alfa-payments', $paid], 'a parcel' => [$carrier, 'alfa-shipments', $sent]] as $what => [$plugin, $group, $id]) {
    $name = AlfaPluginHelper::get()->storedName($group, 'standard');
    $said = [];

    foreach ([
        'no reason' => static fn ($event) => $event->setResult(false),
        'its reason' => static fn ($event) => $event->setError($reason),
        'a blank reason' => static fn ($event) => $event->setError(' '),
        'a reason taken back' => static function ($event) use ($reason): void {
            $event->setError($reason);
            $event->setResult(true);
        },
    ] as $how => $answers) {
        $plugin->answers = $answers;
        $said[$how] = $how === 'a reason taken back'
            ? (static function ($event) use ($answers): array {
                $answers($event);

                return [$event->getResult(), $event->getError()];
            })($group === 'alfa-payments' ? new PaymentDeleteEvent('onAdminOrderDelete', ['subject' => (object) [], 'method' => (object) []]) : new ShipmentDeleteEvent('onAdminOrderDelete', ['subject' => (object) [], 'method' => (object) []]))
            : $k->withStandard($gateway, static fn (): array => $withCarrier(static fn (): array => [$page([$id]), $rest($id)]));
    }

    $plugin->answers = null;
    $none = "Order #{$id} was not deleted. The plugin {$name} refused and gave no reason.";
    $why = "Order #{$id} was not deleted. The plugin {$name} refused: {$reason}";
    $k->check('[OD11] ★ the plugin of ' . $what . ' refuses the delete: the order and the plugin are named, with the reason it gave or that it gave none, on the page and over REST', [$said, $exists($id)], [[
        'no reason' => [[false, $escaped($none)], '409 ' . $none],
        'its reason' => [[false, $escaped($why)], '409 ' . $why],
        'a blank reason' => [[false, $escaped($none)], '409 ' . $none],
        'a reason taken back' => [true, ''],
    ], true]);
}

$other = $order($taking);
$pay($other, 'pending');
$gateway->answers = static fn ($event) => $event->getOrder()->id() === $paid ? $event->setError($reason) : null;
$name = AlfaPluginHelper::get()->storedName('alfa-payments', 'standard');
$k->check('[OD11] ★ of two orders the plugin refuses one: the other is deleted, and the page says which is kept, by whom and why', [
    $k->withStandard($gateway, static fn (): array => $page([$other, $paid])), $exists($other), $exists($paid),
], [[true, $escaped("Order #{$paid} was not deleted. The plugin {$name} refused: {$reason}")], false, true]);

$log = $app->get('log_path') . '/com_alfa_orders.php';
$raw = "Table '{$k->run}.gone' doesn't exist";
$plain = \Joomla\CMS\Language\Text::_('COM_ALFA_ERROR_ORDER_DELETE_FAILED');
$failed = [];

foreach (['a payment' => [$gateway, $paid], 'a parcel' => [$carrier, $sent]] as $what => [$plugin, $id]) {
    $from = is_file($log) ? (int) filesize($log) : 0;
    $gateway->answers = null;
    $plugin->answers = static function () use ($raw): void {
        throw new RuntimeException($raw);
    };
    $said = $k->withStandard($gateway, static fn (): array => $withCarrier(static fn (): array => [$page([$free, $id]), $rest($id)]));
    $plugin->answers = null;
    clearstatcache();
    $failed[$what] = [$said, [$exists($free), $exists($id)], substr_count((string) file_get_contents($log, offset: $from), $raw)];
}

$k->check('[OD11] ★ a plugin that fails while it is asked ends the delete: nothing is deleted, a plain sentence on the page and over REST (500), its reason in the log', $failed,
    array_fill_keys(['a payment', 'a parcel'], [[[false, $plain], '500 ' . $plain], [true, true], 2]));
$gateway->answers = static function () use ($reason): void {
    throw DeleteRefusedException::of(sentence: $reason);
};
$k->check('[OD11] a refusal the plugin throws as one is a refusal in its words', [
    $k->withStandard($gateway, static fn (): array => [$page([$paid]), $rest($paid)]), $exists($paid),
], [[[false, $escaped($reason)], '409 ' . $reason], true]);

// Joomla keeps the plugins a request loads, so this process reads them again once the plugin's Access has changed.
$access = static function (string $group, int $level) use ($db, $p): void {
    $db->setQuery("UPDATE `{$p}extensions` SET access = {$level} WHERE type = 'plugin' AND element = 'standard' AND folder = " . $db->quote($group))->execute();
    (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, null);
};
$level = (object) ['title' => $k->run, 'ordering' => 0, 'rules' => '[]'];
$db->insertObject('#__viewlevels', $level, 'id');
$notHeld = [];
$wanted = [];

foreach (['a payment' => ['alfa-payments', $paid], 'a parcel' => ['alfa-shipments', $sent]] as $what => [$group, $id]) {
    $name = AlfaPluginHelper::get()->storedName($group, 'standard');
    $had = (int) $scalar("SELECT access FROM `{$p}extensions` WHERE type = 'plugin' AND element = 'standard' AND folder = " . $db->quote($group));
    $access($group, (int) $level->id);

    try {
        $answer = $api->request('DELETE', 'v1/alfa/orders/' . $id, raw: true);
        $notHeld[$what] = [$page([$id]), (int) $answer['status'], ApiCall::errorTitle($answer), $exists($id)];
    } finally {
        $access($group, $had);
    }

    $says = sprintf(\Joomla\CMS\Language\Text::_('COM_ALFA_ORDER_DELETE_PLUGIN_NOT_LOADED'), $id, $name);
    $wanted[$what] = [[false, $escaped($says)], 409, $says, true];
}

$k->check('[OD11] ★ a plugin whose Access is a view level the account does not hold: the order and the plugin are named, with what to change, on the page and over REST, and the order stays', [$notHeld, str_starts_with($says, "Order #{$sent} was not deleted.")], [$wanted, true]);

/** Run a callable with listeners that refuse a delete, one for each text. */
$refusing = static function (array $texts, callable $act) use ($app): mixed {
    $listeners = array_map(static fn (string $text): Closure => static function (AdminBeforeDeleteEvent $event) use ($text): void {
        $event->getAdminContext()->addError($text);
    }, $texts);
    array_map(static fn (Closure $listener) => $app->getDispatcher()->addListener('onAlfaAdminBeforeDelete', $listener), $listeners);

    try {
        return $act();
    } finally {
        array_map(static fn (Closure $listener) => $app->getDispatcher()->removeListener('onAlfaAdminBeforeDelete', $listener), $listeners);
    }
};
$first = 'The order is in a contract.';
$second = 'The order is in a return &amp; waits.';
$k->check('[OD11] ★ several plugins refuse one delete: every one\'s words are said, each once, on the page and over REST', [
    $refusing([$first, $second, '', $first], static fn (): array => [$page([$free]), $rest($free)]), $exists($free),
], [[[false, $first . ' ' . $second], '409 ' . $first . ' The order is in a return & waits.'], true]);

$k->finish();

<?php

/**
 * TEST ONLY: what every card-dispute suite shares. Required first by each suite, it boots the administrator
 * application as the suites of the release do (CLI session, com_alfa's language, the extension namespaces, the
 * document, a Super User as the identity) and gives the suite its fixtures, its checks and its teardown.
 *
 * Every row a suite makes hangs off disposable orders it creates; all are removed by their ids on every exit path
 * (dispute records, money rows, timeline, action log rows, stock commands, one-time keys), and once they are, with the
 * kit's product, every table of the site must hold the rows it held before the run's first row
 * (harness/BackgroundTables.php, on a connection of the census's own); of the queue, the bells and the action log,
 * which the shop writes meanwhile, none of the run's own rows may be left in the shop's (the run's jobs, its stock
 * obligations, what it owes the shop's receivers and its notices are this process's copies, harness/ProcessSeam.php,
 * and go with them). No shop customer is used: the
 * orders are placed for an account the kit makes and removes. No shop product is used: the orders are placed, with
 * deduct_stock off, with a product of the run's own (harness/OwnProduct.php) that tracks no stock unless the suite asks
 * the kit for stock of its own; finish() removes it last, with its whole stock ledger and location, and every inventory
 * table must then read as it did before the product was made. The orders stand in a quiet status of the run's own and
 * are paid with Standard methods of its own (harness/OwnStatuses.php, harness/OwnMethods.php), in this process's copies
 * of their tables, which the REST requests adopt (ApiCallWorker); the kit's shipping method ($carrier) is there too. No
 * shop status or method is read or written.
 *
 * A suite that runs in this process alone asks for its orders held (new DisputeKit(name, held: true)): its orders,
 * their money rows, disputes, history and action log rows, and the kit's product, are then this process's copies
 * (harness/HeldOrders.php) and go with the connection, and the process is sealed from the moment the customer is made:
 * a statement that would write a table it holds no copy of is refused and counted. The teardown then removes only the
 * customer, the one real row of the run's. The REST suites do not ask for it: their requests run in other processes,
 * which never see this process's copies of the orders.
 *
 * A REST suite asks for a run of its own tables (new DisputeKit(name, run: 'zword'), harness/IsolatedRun.php): the kit
 * starts the run before anything reads the database, its orders, customer, product, status and methods are rows of the
 * run's tables, every REST request works on them (ApiCallWorker adopts the run) and every table of the shop is read by
 * the census on the shop's prefix; the run's tables are dropped at its end, and no statement of the run may name a
 * table of the shop's (IsolatedRun::refused()).
 *
 * The REST suites that share the kit also need harness/ApiCall.php and harness/ApiCallWorker.php; ApiCall::open() on the
 * kit's driver makes the run's own Super User and token.
 *
 * Run against a real install, as the site user, from the site's root:
 *
 *   php administrator/components/com_alfa/tests/disputes/<name>-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'alfa.demosites.gr';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldOrders.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeVerdict;
use Alfa\Component\Alfa\Administrator\Service\Order\DisputeWriter;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderFacts;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

final class DisputeKit
{
    public int $pass = 0;

    public int $fail = 0;

    public \Joomla\Database\DatabaseDriver $db;

    public string $p;

    public string $run;

    public User $super;

    public Currency $currency;

    /**
     * The product the kit's orders are placed with: a product of the run's own (OwnProduct), made from nothing the shop
     * holds. It tracks no stock unless the suite asks the kit for stock of its own, received at a location of the run's
     * own.
     */
    public int $item = 0;

    /** The customer the kit's orders are placed for: an account of the run's own, made by the kit and removed with it. */
    public int $member = 0;

    /** The account the kit made, by its id: what the teardown removes, whatever a suite sets $member to. */
    private int $memberMade = 0;

    /** The quiet status of the run's own the kit's orders stand in. */
    public int $status = 0;

    /** The run's own standard shipping method, open to everybody: the parcels a suite books name it. */
    public int $carrier = 0;

    /** @var array{orders: list<int>, once: list<array{0: int, 1: string}>} */
    public array $owned = ['orders' => [], 'once' => []];

    /** The census's own connection: the real tables, never this process's copies. */
    private \Joomla\Database\DatabaseInterface $oracle;

    /** The shop's table prefix, which the census reads: the site's, or on a run of its own tables the shop's beside it. */
    private string $shop;

    /** @var array<string, int> */
    private array $before = [];

    /** @var array<string, int> */
    private array $lastIds = [];

    /** @var array{disputes: list<int>, payments: list<int>} The run's disputes and payments, as the teardown found them. */
    private array $gone = ['disputes' => [], 'payments' => []];

    private bool $torn = false;

    /**
     * @param string $name The suite's name, printed above its checks and on its closing line.
     * @param float|null $stock Null: the kit's product tracks no stock. A quantity: it tracks stock, this much received
     *                          at a location of the run's own, removed with the product.
     * @param bool $held True: the suite runs in this process alone, and its orders and product are this process's
     *                   copies, sealed once the customer is made. False: the orders are real rows, removed by their
     *                   ids, for the suites whose requests run in other processes.
     * @param string|null $run The word of a run of the suite's own tables (IsolatedRun) its rows and its requests are
     *                         on; null for none.
     */
    public function __construct(public readonly string $name, ?float $stock = null, public readonly bool $held = false, ?string $run = null)
    {
        // The run's tables first, before anything reads the database: every process of the run is on them from here.
        if ($run !== null) {
            $isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: $run, settings: []);
            $isolated->heldOrders();
            $isolated->siteTables();
        }

        $app = self::boot();
        $this->db = Factory::getContainer()->get('DatabaseDriver');
        $this->p = $this->db->getPrefix();
        $this->shop = IsolatedRun::site() ?? $this->p;
        $this->run = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $superId = OwnShop::superUser($this->db, 'disputes');
        $this->super = new User($superId);
        $app->loadIdentity($this->super);
        $this->currency = Currency::getDefault();
        // The census of every table, before the first row of the run: the kit's product below is made after it and
        // removed before the closing count (finish()), so neither count holds it. The run's Super User is left out by
        // the census itself (OwnShop); the status and the methods live in this process's copies, which it never reads.
        $this->oracle = BackgroundTables::second();
        $this->before = $this->census();

        if ($held) {
            // The orders and what follows them, with the catalogue they reach, in this process's copies.
            HeldOrders::engage($this->db);
        }

        // The run's own status and methods, in this process's copies, outside a transaction and before the first order;
        // the payment method engage() makes is not used: each order is paid with a method of its own (method()).
        $this->status = OwnStatuses::make($this->db, $name . ' quiet');
        [, $this->carrier] = OwnMethods::engage(
            $this->db,
            payment: ['type' => 'standard', 'name' => $name . ' payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
            shipment: ['type' => 'standard', 'name' => $name . ' carrier', 'params' => []],
        );
        $this->lastIds = $this->lastIds();
        register_shutdown_function(fn () => $this->teardown());

        // The customer of the run's orders: a registered account of the run alone, with no password, so it cannot sign
        // in; made once the teardown that removes it is registered.
        $member = (object) [
            'name' => 'Dispute Suite Member', 'username' => 'alfa.dispute.member.' . strtolower($this->run),
            'email' => 'dispute-member-' . strtolower($this->run) . '@example.invalid', 'password' => '',
            'block' => 0, 'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
        ];
        $this->db->insertObject('#__users', $member, 'id');
        $this->memberMade = (int) ($member->id ?? 0);
        $this->member = $this->memberMade;

        if ($this->memberMade > 0) {
            $this->db->setQuery("INSERT INTO `{$this->p}user_usergroup_map` (user_id, group_id) VALUES ({$this->memberMade}, " . OwnShop::registeredGroup() . ")")->execute();
        }

        if ($held) {
            // Every real row of the run's is made: from here the process writes only its copies.
            ProcessSeam::seal();
        }

        try {
            // Made from nothing the shop holds (OwnProduct).
            $this->item = OwnProduct::make(db: $this->db, tag: 'DK' . $this->run, stock: $stock);
        } catch (\Throwable $e) {
            echo '  note [0] the product of the run\'s own was not made: ', $e->getMessage(), "\n";
        }

        echo $name, "\n", str_repeat('=', 70), "\n\n";

        if ($superId <= 0 || $this->memberMade <= 0 || $this->item <= 0 || $this->status <= 0) {
            $this->check('[0] fixtures: a Super User, a customer and a product of the run\'s own and a quiet status', [$superId > 0, $this->memberMade > 0, $this->item > 0, $this->status > 0], [true, true, true, true]);
            $this->finish();
        }
    }

    /**
     * The administrator application, as the suites of the release boot it (CLI session, com_alfa's language, the
     * extension namespaces, the document): once, after a run of the suite's own tables is started.
     */
    private static function boot(): \Joomla\CMS\Application\AdministratorApplication
    {
        if (Factory::$application instanceof \Joomla\CMS\Application\AdministratorApplication) {
            return Factory::$application;
        }

        CliSessionRow::watch();
        $container = Factory::getContainer();
        $container->alias('session', 'session.cli')
            ->alias('JSession', 'session.cli')
            ->alias(Session::class, 'session.cli')
            ->alias(SessionInterface::class, 'session.cli');

        $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
        Factory::$application = $app;
        $app->loadLanguage();
        $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
        $app->createExtensionNamespaceMap();
        $app->loadDocument();

        \defined('JPATH_COMPONENT') or \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
        \defined('JPATH_COMPONENT_SITE') or \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
        \defined('JPATH_COMPONENT_ADMINISTRATOR') or \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

        return $app;
    }

    public function check(string $label, mixed $got, mixed $want): void
    {
        if ($got === $want) {
            $this->pass++;

            return;
        }

        $this->fail++;
        echo "  FAIL {$label}\n";
        echo '    got  ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
        echo '    want ', json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    }

    /**
     * The census, the teardown, the closing line and the exit code. The queue, the bells and the action log are written
     * by the shop meanwhile, so their counts are not judged (BackgroundTables): the run's own rows in them are, by what
     * names them.
     */
    public function finish(): never
    {
        $this->teardown();
        // The kit's product last, after the orders that named it: its rows, its stock ledger and its location by their
        // ids; then every inventory table, by its checksum, as it was before the product was made.
        $this->check('[census] the kit\'s own product is gone, and every inventory table reads as it did before the run', [OwnProduct::cleanup(db: $this->db), OwnProduct::asFound()], [[], []]);
        $counted = BackgroundTables::judge(before: $this->before, after: $this->census(), prefix: $this->shop);
        $this->check('[census] every table ' . ($this->shop !== $this->p ? 'of the shop, read on the shop\'s prefix (' . $this->shop . '), ' : '') . 'holds exactly the rows it held, and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
        BackgroundTables::say(judged: $counted, arm: 'census');

        if (IsolatedRun::site() !== null) {
            $this->check('[census] no statement of the run named a table of the shop\'s, in any of its processes (IsolatedRun::refused() is empty)', IsolatedRun::refused(), []);
        }

        $this->check($this->held
            ? '[census] no shop row changed, and nothing written outside this process\'s copies: the run\'s orders, product, status and methods were this process\'s copies alone'
            : '[census] no shop row changed: the run\'s status and methods were this process\'s copies alone', ProcessSeam::untouched(), []);
        $this->check('[census] the run\'s customer is gone, with its credit rows, its addresses and its group', $this->memberMade <= 0 ? [] : array_filter([
            'alfa_customer_credit_transactions' => $this->countOf("SELECT COUNT(*) FROM `{$this->p}alfa_customer_credit_transactions` WHERE id_user = " . $this->memberMade),
            'alfa_customer_credit_accounts' => $this->countOf("SELECT COUNT(*) FROM `{$this->p}alfa_customer_credit_accounts` WHERE id_user = " . $this->memberMade),
            'alfa_user_info' => $this->countOf("SELECT COUNT(*) FROM `{$this->p}alfa_user_info` WHERE id_user = " . $this->memberMade),
            'user_usergroup_map' => $this->countOf("SELECT COUNT(*) FROM `{$this->p}user_usergroup_map` WHERE user_id = " . $this->memberMade),
            'users' => $this->countOf("SELECT COUNT(*) FROM `{$this->p}users` WHERE id = " . $this->memberMade),
        ]), []);
        $left = $this->leftOfRun();
        $this->check('[census] nothing of the run is left in the queue, the bells or the action log', $left, []);

        if ($left !== []) {
            // What the run left: rows of the two queues written after the run began, read only, so the cause is named.
            foreach (['alfa_tasks' => 'id, type, handler, subject_type, subject_id, scope_key, state', 'alfa_notifications' => 'id, dedup_key, url'] as $table => $columns) {
                foreach ($this->oracle->setQuery("SELECT {$columns} FROM `{$this->p}{$table}` WHERE id > " . (int) ($this->lastIds[$table] ?? 0) . ' ORDER BY id')->loadAssocList() ?: [] as $row) {
                    echo '    written in ', $table, ' since the run began: ', json_encode($row, JSON_UNESCAPED_SLASHES), "\n";
                }
            }
        }

        echo "\n{$this->name}: {$this->pass} passed, {$this->fail} failed\n";

        exit($this->fail === 0 ? 0 : 1);
    }

    /** One count, read by the census. */
    private function countOf(string $sql): int
    {
        return (int) $this->db->setQuery($sql)->loadResult();
    }

    /**
     * The run's own rows still in the tables the shop writes meanwhile, by what names them: the tasks about its orders
     * and its disputes' reminders, the notices of its disputes, payments and orders, the action log rows of its
     * orders' disputes.
     *
     * @return array<string, int> By table, only those that hold some.
     */
    private function leftOfRun(): array
    {
        $orders = array_values(array_unique(array_filter(array_map('intval', $this->owned['orders']))));

        // On a run of its own tables the queue, the bells and the action log the run wrote are the run's, dropped with
        // it, and no statement of the run reached the shop's (IsolatedRun::refused(), which finish() checks); the run's
        // ids, numbered in its own tables, name nothing of the shop's.
        if ($orders === [] || IsolatedRun::site() !== null) {
            return [];
        }

        $db = $this->db;
        $p = $this->p;
        $list = implode(',', $orders);
        $keys = array_map(static fn (int $id): string => $db->quote('order:' . $id), $orders);
        $tasks = "(subject_type = 'order' AND subject_id IN ({$list}))";
        $notices = 'url IN (' . implode(',', array_map(static fn (int $id): string => $db->quote('index.php?option=com_alfa&task=order.edit&id=' . $id), $orders)) . ')';

        foreach ($this->gone['disputes'] as $id) {
            $keys[] = $db->quote(DisputeLedger::NOTICE_PREFIX . $id);
            $tasks .= " OR (type = 'job' AND handler = " . $db->quote(\Alfa\Component\Alfa\Administrator\Service\Task\Job\DisputeRemindJob::NAME)
                . ' AND scope_key LIKE ' . $db->quote(\Alfa\Component\Alfa\Administrator\Service\Task\Job\DisputeRemindJob::NAME . ':' . $id . ':%') . ')';
        }

        foreach ($this->gone['payments'] as $id) {
            $keys[] = $db->quote('payments.refund.reversed.' . $id);
            $notices .= ' OR dedup_key LIKE ' . $db->quote(DisputeLedger::NOTICE_PREFIX . 'refused.' . $id . '.%');
        }

        return array_filter([
            // The queue and the bells on the census's connection: the run's jobs and notices are this process's copies,
            // so none may be in the shop's.
            'alfa_tasks' => (int) $this->oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_tasks` WHERE {$tasks}")->loadResult(),
            'alfa_notifications' => (int) $this->oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key IN (" . implode(',', $keys) . ") OR {$notices}")->loadResult(),
            'action_logs' => (int) $this->oracle->setQuery(
                "SELECT COUNT(*) FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND message_language_key LIKE 'COM_ALFA_ACTIONLOG_DISPUTE_%'",
            )->loadResult(),
        ]);
    }

    /** An unpublished standard method of the run's own (OwnMethods::payment(), in this process's copies), named in every language table. */
    public function method(array $params = []): int
    {
        return OwnMethods::payment(['type' => 'standard', 'name' => 'Dispute suite ' . $this->run, 'params' => $params, 'state' => 0]);
    }

    /** A disposable order in the shop currency, its payment method given, placed without touching stock. */
    public function order(int $methodId, float $total = 100.0): int
    {
        $made = OrderCreator::create(draft: [
            'id_payment_method' => $methodId,
            'id_user' => $this->member,
            'customer_is_guest' => 0,
            'customer_name' => 'Dispute suite ' . $this->run,
            'customer_email' => 'dispute.suite.' . strtolower($this->run) . '@example.test',
            'id_currency' => (int) $this->currency->getId(),
            'conversion_rate' => 1.0,
            'id_order_status' => $this->status,
            'source' => 'backend',
            'created_by' => 0,
            'actor_name' => $this->name . ' ' . $this->run,
            'deduct_stock' => false,
            'lines' => [[
                'id_item' => $this->item,
                'quantity' => 1,
                'total_price_tax_excl' => $total,
                'total_price_tax_incl' => $total,
            ]],
        ]);
        $this->owned['orders'][] = FixtureIds::id('alfa_orders', (int) $made->orderId);

        return (int) $made->orderId;
    }

    /** A payment row of the order, through the ledger. */
    public function pay(int $orderId, float $amount, int $methodId, string $status = 'completed'): int
    {
        return (int) PaymentLedger::create([
            'id_order' => $orderId,
            'payment_type' => 'payment',
            'transaction_status' => $status,
            'amount' => $amount,
            'id_payment_method' => $methodId,
            'transaction_id' => 'pay_' . $this->run . '_' . bin2hex(random_bytes(3)),
            'note' => 'DS' . $this->run,
        ]);
    }

    /** An order of 100.00 with a completed standard payment of the amount given: [order, payment, method]. */
    public function paidOrder(float $amount = 100.0, float $total = 100.0): array
    {
        $method = $this->method();
        $order = $this->order($method, $total);

        return [$order, $this->pay($order, $amount, $method), $method];
    }

    public function money(float|string $amount): Money
    {
        return Money::of($amount, $this->currency);
    }

    public function code(): string
    {
        return $this->currency->getCode();
    }

    public function staff(): DisputeWriter
    {
        return DisputeWriter::staff(user: $this->super);
    }

    /** A test gateway: a payments plugin of the element given whose dispute() the suite calls as the plugin would. */
    public function gateway(string $element = 'standard', bool $answers = false): PaymentsPlugin
    {
        $config = ['name' => $element, 'type' => 'alfa-payments', 'params' => new Registry()];

        return $answers ? new DisputeKitAnsweringGateway($config) : new DisputeKitGateway($config);
    }

    /** Run a callable with the standard plugin swapped for another instance, then put it back. */
    public function withStandard(PaymentsPlugin $stand, callable $act): mixed
    {
        $key = 'standard:alfa-payments';
        $real = Factory::getApplication()->bootPlugin('standard', 'alfa-payments');
        ExtensionHelper::$extensions[PluginInterface::class][$key] = $stand;

        try {
            return $act();
        } finally {
            ExtensionHelper::$extensions[PluginInterface::class][$key] = $real;
        }
    }

    /** A record as stored, as an array, or null. */
    public function record(int $id): ?array
    {
        $row = DisputeLedger::get(disputeId: $id);

        return $row === null ? null : (array) $row;
    }

    /** The money rows a case booked: [type, amount at the order's scale, reference], oldest first. */
    public function rows(int $disputeId): array
    {
        return array_map(
            fn (array $row): array => [(string) $row['payment_type'], $this->money((string) $row['amount'])->abs()->format(false), (string) $row['transaction_id']],
            $this->db->setQuery("SELECT payment_type, amount, transaction_id FROM `{$this->p}alfa_order_payments` WHERE id_dispute = {$disputeId} ORDER BY id")->loadAssocList() ?: [],
        );
    }

    /** The order's money as OrderFacts reads it. */
    public function facts(int $orderId): array
    {
        $f = OrderFacts::forOrder($orderId);

        return ['charged_back' => (float) ($f->charged_back ?? 0), 'still_held' => (float) $f->still_held, 'balance' => (float) $f->balance, 'is_paid' => (bool) $f->is_paid, 'payment_status' => (string) $f->payment_status];
    }

    /** A verdict as [kind, code]. */
    public static function said(DisputeVerdict $verdict): array
    {
        return [$verdict->kind, $verdict->code];
    }

    /** The order's timeline events after a mark. */
    public function events(int $orderId, int $after = 0): array
    {
        return array_map('strval', $this->db->setQuery("SELECT event FROM `{$this->p}alfa_order_activity_log` WHERE id_order = {$orderId} AND id > {$after} ORDER BY id")->loadColumn() ?: []);
    }

    public function mark(int $orderId): int
    {
        return (int) $this->db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$this->p}alfa_order_activity_log` WHERE id_order = {$orderId}")->loadResult();
    }

    /** The tasks of a handler written for an order. */
    public function tasks(int $orderId, string $handler): array
    {
        return $this->db->setQuery("SELECT id, state, payload FROM `{$this->p}alfa_tasks` WHERE subject_type = 'order' AND subject_id = {$orderId} AND handler = " . $this->db->quote($handler) . ' ORDER BY id')->loadAssocList() ?: [];
    }

    public function notice(string $key): ?array
    {
        return $this->db->setQuery("SELECT severity, title_key, message_key FROM `{$this->p}alfa_notifications` WHERE dedup_key = " . $this->db->quote($key))->loadAssoc() ?: null;
    }

    /** Run a callable and answer its value, or what it threw as ['threw' => ...]. */
    public static function attempt(callable $f): mixed
    {
        try {
            return $f();
        } catch (\Throwable $e) {
            return ['threw' => $e::class . ': ' . $e->getMessage()];
        }
    }

    /** @return array<string, int> The highest id of the shop's two queues before the run, read on the census's connection. */
    private function lastIds(): array
    {
        return [
            'alfa_tasks' => (int) $this->oracle->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$this->p}alfa_tasks`")->loadResult(),
            'alfa_notifications' => (int) $this->oracle->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$this->p}alfa_notifications`")->loadResult(),
        ];
    }

    /** @return array<string, int> Every table of the shop by its rows, read on the census's own connection. */
    private function census(): array
    {
        return BackgroundTables::census(db: $this->oracle, prefix: $this->shop);
    }

    public function teardown(): void
    {
        if ($this->torn) {
            return;
        }

        $this->torn = true;
        $db = $this->db;
        $p = $this->p;
        $exec = static function (string $sql) use ($db): void {
            try {
                $db->setQuery($sql)->execute();
            } catch (\Throwable $e) {
                echo '  teardown: ', $e->getMessage(), "\n";
            }
        };

        try {
            $property = new \ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'transactionDepth');

            for ($guard = 0; $guard < 8 && (int) $property->getValue($db) > 0; $guard++) {
                $db->transactionRollback(true);
            }
        } catch (\Throwable $e) {
            echo '  teardown: rollback: ', $e->getMessage(), "\n";
        }

        ProcessSeam::unseal();
        $orders = array_values(array_unique(array_filter(array_map('intval', $this->owned['orders']))));
        $list = implode(',', $orders);

        if ($orders !== []) {
            $disputes = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_order_disputes` WHERE id_order IN ({$list})")->loadColumn() ?: []);
            $payments = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_order_payments` WHERE id_order IN ({$list})")->loadColumn() ?: []);
            $this->gone = ['disputes' => $disputes, 'payments' => $payments];
        }

        // Held, the orders and everything about them, their one-time keys among them, are this process's copies and go
        // with the connection.
        if ($orders !== [] && !$this->held) {
            $exec("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND message_language_key LIKE 'COM_ALFA_ACTIONLOG_DISPUTE_%'");
            $exec("DELETE FROM `{$p}alfa_order_disputes` WHERE id_order IN ({$list})");

            foreach (['alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
                $exec("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})");
            }

            // The stock commands of the run's orders: their stock ledger goes by product, with the kit's product, so a
            // movement of theirs on a product that is not the run's is left for the census to name.
            $exec("DELETE FROM `{$p}alfa_inventory_operations` WHERE source_type = 'order' AND source_id IN ({$list})");

            $addresses = array_map('intval', $db->setQuery("SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list}) UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})")->loadColumn() ?: []);
            $exec("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})");
            $addresses = array_values(array_filter($addresses));

            if ($addresses !== []) {
                $exec("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')');
            }
        }

        foreach ($this->held ? [] : $this->owned['once'] as [$userId, $hash]) {
            $exec("DELETE FROM `{$p}alfa_action_once` WHERE id_user = " . (int) $userId . ' AND key_hash = ' . $db->quote($hash));
        }

        // The run's customer, after the orders that named it: its credit rows, its addresses, its group and the account.
        if ($this->memberMade > 0) {
            foreach (['alfa_customer_credit_transactions', 'alfa_customer_credit_accounts', 'alfa_user_info'] as $table) {
                $exec("DELETE FROM `{$p}{$table}` WHERE id_user = " . $this->memberMade);
            }

            $exec("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = " . $this->memberMade);
            $exec("DELETE FROM `{$p}users` WHERE id = " . $this->memberMade);
        }
    }
}

/** A test gateway: dispute() as its own plugin calls it. */
class DisputeKitGateway extends PaymentsPlugin
{
    public function word(int $paymentId, string $reference): DisputeLedger
    {
        return $this->dispute(paymentId: $paymentId, reference: $reference);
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

/** A test gateway with the two dispute handlers: Ask again applies the provider's open word, Accept applies lost. */
final class DisputeKitAnsweringGateway extends DisputeKitGateway
{
    /** @var list<string> */
    public array $asked = [];

    public function onAlfaDisputeRefresh(\Alfa\Component\Alfa\Administrator\Event\Payments\DisputeRefreshEvent $event): void
    {
        $this->asked[] = 'refresh:' . $event->getReference();
        $event->setVerdict($this->dispute(paymentId: $event->getPaymentId(), reference: $event->getReference())->note(text: 'Read again at the provider')->save());
    }

    public function onAlfaDisputeAccept(\Alfa\Component\Alfa\Administrator\Event\Payments\DisputeAcceptEvent $event): void
    {
        $this->asked[] = 'accept:' . $event->getReference();
        $event->setVerdict($this->dispute(paymentId: $event->getPaymentId(), reference: $event->getReference())->lost()->save());
    }
}

<?php

/**
 * TEST ONLY: what every card-dispute suite shares. Required first by each suite, it boots the administrator
 * application as the suites of the release do (CLI session, com_alfa's language, the extension namespaces, the
 * document, a Super User as the identity) and gives the suite its fixtures and its checks.
 *
 * Every suite of the kit runs on a run of its own tables (new DisputeKit(name, run: 'zword'), harness/IsolatedRun.php):
 * the kit starts the run before anything reads the database, and its orders, customer, product, status and methods
 * (harness/OwnShop.php, OwnProduct.php, OwnStatuses.php, OwnMethods.php) are rows of the run's tables; every REST
 * request works on them (ApiCallWorker adopts the run). No shop customer, product, status or method is read or
 * written. The run's tables are dropped at its end, the one end of every row the suite makes; finish() reads every
 * table of the shop on a connection of the census's own, under the shop's prefix (harness/BackgroundTables.php), and
 * no statement of the run, in any of its processes, may name a table of the shop's (IsolatedRun::refused()).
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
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

// The component's classes reachable before this file declares its gateways below, which extend the component's
// PaymentsPlugin: a suite requires this kit before its application would make them reachable (build 88, five suites
// stopped here, the class not found). The harness's one way of it (ProcessSeam::extensionClasses()).
ProcessSeam::extensionClasses();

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

    /** The customer the kit's orders are placed for: an account of the run's own, made by the kit. */
    public int $member = 0;

    /** The quiet status of the run's own the kit's orders stand in. */
    public int $status = 0;

    /** The run's own standard shipping method, open to everybody: the parcels a suite books name it. */
    public int $carrier = 0;

    /** @var array{orders: list<int>} The run's orders, as the kit and the suite placed them. */
    public array $owned = ['orders' => []];

    /** The census's own connection, on the shop's tables. */
    private \Joomla\Database\DatabaseInterface $oracle;

    /** The shop's table prefix, which the census reads, beside the run's. */
    private string $shop;

    /** @var array<string, int> */
    private array $before = [];

    /**
     * @param string $name The suite's name, printed above its checks and on its closing line.
     * @param float|null $stock Null: the kit's product tracks no stock. A quantity: it tracks stock, this much received
     *                          at a location of the run's own, removed with the product.
     * @param string $run The word of the run of the suite's own tables (IsolatedRun) its rows and its requests are on.
     */
    public function __construct(public readonly string $name, string $run, ?float $stock = null)
    {
        // The run's tables first, before anything reads the database: every process of the run is on them from here.
        $isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: $run, settings: []);
        $isolated->heldOrders();
        $isolated->siteTables();

        $app = self::boot();
        $this->db = Factory::getContainer()->get('DatabaseDriver');
        $this->p = $this->db->getPrefix();
        $this->shop = (string) IsolatedRun::site();
        $this->run = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $superId = OwnShop::superUser($this->db, 'disputes');
        $this->super = new User($superId);
        $app->loadIdentity($this->super);
        $this->currency = Currency::getDefault();
        // The census of every table of the shop's, before the first row of the run.
        $this->oracle = BackgroundTables::second();
        $this->before = $this->census();

        // The run's own status and methods, outside a transaction and before the first order;
        // the payment method engage() makes is not used: each order is paid with a method of its own (method()).
        $this->status = OwnStatuses::make($this->db, $name . ' quiet');
        [, $this->carrier] = OwnMethods::engage(
            $this->db,
            payment: ['type' => 'standard', 'name' => $name . ' payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
            shipment: ['type' => 'standard', 'name' => $name . ' carrier', 'params' => []],
        );

        // The customer of the run's orders: a registered account of the run alone, with no password, so it cannot sign
        // in.
        $member = (object) [
            'name' => 'Dispute Suite Member', 'username' => 'alfa.dispute.member.' . strtolower($this->run),
            'email' => 'dispute-member-' . strtolower($this->run) . '@example.invalid', 'password' => '',
            'block' => 0, 'sendEmail' => 0, 'registerDate' => gmdate('Y-m-d H:i:s'), 'params' => '{}', 'authProvider' => '',
        ];
        $this->db->insertObject('#__users', $member, 'id');
        $this->member = (int) ($member->id ?? 0);

        if ($this->member > 0) {
            $this->db->setQuery("INSERT INTO `{$this->p}user_usergroup_map` (user_id, group_id) VALUES ({$this->member}, " . OwnShop::registeredGroup() . ")")->execute();
        }

        try {
            // Made from nothing the shop holds (OwnProduct).
            $this->item = OwnProduct::make(db: $this->db, tag: 'DK' . $this->run, stock: $stock);
        } catch (\Throwable $e) {
            echo '  note [0] the product of the run\'s own was not made: ', $e->getMessage(), "\n";
        }

        echo $name, "\n", str_repeat('=', 70), "\n\n";

        if ($superId <= 0 || $this->member <= 0 || $this->item <= 0 || $this->status <= 0) {
            $this->check('[0] fixtures: a Super User, a customer and a product of the run\'s own and a quiet status', [$superId > 0, $this->member > 0, $this->item > 0, $this->status > 0], [true, true, true, true]);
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
     * The census, the closing line and the exit code: every table of the shop holds the rows it held, and no statement
     * of the run named one. The run's own rows go with its tables, dropped at its end.
     */
    public function finish(): never
    {
        $counted = BackgroundTables::judge(before: $this->before, after: $this->census(), prefix: $this->shop);
        $this->check('[census] every table of the shop, read on the shop\'s prefix (' . $this->shop . '), holds exactly the rows it held, and none was made' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
        BackgroundTables::say(judged: $counted, arm: 'census');
        $this->check('[census] no statement of the run named a table of the shop\'s, in any of its processes (IsolatedRun::refused() is empty)', IsolatedRun::refused(), []);

        echo "\n{$this->name}: {$this->pass} passed, {$this->fail} failed\n";

        exit($this->fail === 0 ? 0 : 1);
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
    public function gateway(string $element = 'standard', bool $answers = false): DisputeKitGateway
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

    /** @return array<string, int> Every table of the shop by its rows, read on the census's own connection. */
    private function census(): array
    {
        return BackgroundTables::census(db: $this->oracle, prefix: $this->shop);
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

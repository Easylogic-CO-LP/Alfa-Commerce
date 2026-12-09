<?php

/**
 * A CUSTOMER'S JOOMLA ACCOUNT DELETED: THE CUSTOMER'S DATA GOES, THE BOOKS KEEP THEIRS.
 *
 * The account is deleted the way Users deletes one (com_users' own model, as a Super User), so Joomla raises
 * onUserAfterDelete and the system plugin runs AccountDeletion::forget(), the one path.
 *
 * THE QUEUE. The singles and jobs the run's writes queued in the shop's queue, as its Super User or as the account,
 * and those about the run's order whoever queued them (a task names its record by subject_type and subject_id,
 * BackgroundTables::aboutRun()), are the run's, in any state: the shop's runner may run them on the run's rows, and
 * the Super User's go with it (ApiCall::close()). The end arm reads that none is left; a job of the run's Super User
 * and a single of no user about the run's order, each left behind for a moment, turn it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [AD1] ★ before: the credit account reads as the live account's, over the ledger and over REST
 *         (GET v1/alfa/credit-accounts/:id), its balance 25.00.
 *   [AD2] ★ Users deletes the account: the model answers true and the account is gone.
 *   [AD3] ★ the saved address no order names is deleted; the one an order names stays as that order's record, no
 *         longer the customer's (id_user 0); the order keeps its customer and its account link is cleared.
 *   [AD4] ★ the customer profile, the cart with its line and the one-time key are deleted.
 *   [AD5] ★ the credit account and its two entries stay as they were, and the account keeps the customer's name and
 *         e-mail address and when the account was deleted.
 *   [AD6] ★ the ledger still reads them: the balance 25.00, the two entries, the holder of kind deleted.
 *   [AD7] ★ REST reads the kept account as a deleted customer's (200, holder kind deleted with the name and address,
 *         the balance, the entries); a number with no account and no credit account answers 404.
 *   [AD8] ★ the kept account takes no new entry: a manual entry, a payment from credit of the order and a credit
 *         note of the order into the credit account are refused with the sentence that says the account was deleted
 *         (never as a guest's order), and the balance stays 25.00.
 *   [AD9] every table holds exactly the rows it held, read on a second connection, but those the shop writes on its
 *         own meanwhile (harness BackgroundTables), and no table of the run is left; nor is a line of the run's Super
 *         User or of the deleted account in the action log, which the count leaves out, or a single or job either
 *         queued, or one about the run's order whoever queued it, in the shop's queue; a line of the run's Super User,
 *         a job it queued and a single of no user about the run's order, each left behind for a moment, turn it red
 *
 * Fixtures: a Joomla account of the run's own (Registered), its customer profile, two saved addresses, an order of
 * its own naming the second (no lines), a cart with one line of no product, a one-time key, and 30.00 added and 5.00
 * deducted on its credit account. Mail is off. Everything is removed by id on every exit path; no shop stock is read
 * or moved. What Joomla's action log wrote of the deletion, as the run's Super User, goes with that user
 * (ApiCall::close()); the account is named by no rule, method or price row, so the deletion raises no bell.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/orders/account-deletion-suite.php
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

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/FixtureIds.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Service\Credit\CreditNoteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Credit\CustomerCreditLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_users', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

// The system plugin hears onUserAfterDelete: subscribed as a web request subscribes it.
PluginHelper::importPlugin('system', 'alfasync');
MailOff::engage();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
// The census's own connection: the real tables, what is committed, never a copy this process holds.
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

echo "A customer's account deleted: the addresses go, the credit stays and reads\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
$run = 'AD' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
// Users deletes as the Super User the requests run as.
$app->loadIdentity(new User($api->userId));

// The run's rows, removed by id on every exit path; the run's order is also kept for the census after the teardown.
$owned = ['user' => 0, 'addresses' => [], 'order' => 0, 'cart' => 0];
// The run's account, kept after the teardown for [AD9].
$runAccount = 0;
$orders = [];
$teardown = static function () use (&$owned, $db, $p, $since): void {
    $user = (int) $owned['user'];

    if ($user > 0) {
        foreach (['alfa_customer_credit_transactions', 'alfa_customer_credit_accounts', 'alfa_users', 'alfa_action_once', 'alfa_user_info'] as $table) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_user = {$user}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}user_usergroup_map` WHERE user_id = {$user}")->execute();
        $db->setQuery("DELETE FROM `{$p}user_profiles` WHERE user_id = {$user}")->execute();
        // The singles and jobs it queued, in any state, by its id, as the run's own users' go (OwnShop::remove()).
        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE created_by = {$user}")->execute();
        $db->setQuery("DELETE FROM `{$p}users` WHERE id = {$user}")->execute();
        // What Joomla's action log wrote of the deletion, if it was listening.
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE item_id = {$user} AND extension = 'com_users' AND log_date >= " . $db->quote($since))->execute();
        $owned['user'] = 0;
    }

    $addresses = array_values(array_filter(array_map('intval', $owned['addresses'])));

    if ($addresses !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute();
        $owned['addresses'] = [];
    }

    if ((int) $owned['cart'] > 0) {
        $db->setQuery("DELETE FROM `{$p}alfa_cart_items` WHERE id_cart = " . (int) $owned['cart'])->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_cart` WHERE id = " . (int) $owned['cart'])->execute();
        $owned['cart'] = 0;
    }

    if ((int) $owned['order'] > 0) {
        // The work the order's changes owed after their commit, in any state, goes with the order.
        OrderTasks::remove(db: $db, orderIds: [(int) $owned['order']]);
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id = " . (int) $owned['order'])->execute();
        $owned['order'] = 0;
    }
};
register_shutdown_function($teardown);

$count = static fn (string $table, string $where): int => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}{$table}` WHERE {$where}")->loadResult();
$decimal = static fn ($value): ?string => $value === null ? null : number_format((float) $value, 2, '.', '');
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
$wallet = Currency::getDefault();

try {
    $now = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
    $name = $run . ' customer';
    $email = 'test+' . strtolower($run) . '@easylogic.gr';

    // The account, a customer of the Registered group.
    $account = (object) [
        'name' => $name, 'username' => strtolower($run) . '-customer', 'email' => $email,
        'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'block' => 0, 'sendEmail' => 0,
        'registerDate' => $now, 'params' => '{}',
    ];
    $db->insertObject('#__users', $account, 'id');
    $owned['user'] = $runAccount = $user = (int) $account->id;
    $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$user}, " . OwnShop::registeredGroup() . ")")->execute();

    $db->setQuery("INSERT INTO `{$p}alfa_users` (id_user, note) VALUES ({$user}, " . $db->quote($run . ' note') . ')')->execute();

    $home = (object) ['id_user' => $user, 'name' => $run . ' home'];
    $db->insertObject('#__alfa_user_info', $home, 'id');
    $delivered = (object) ['id_user' => $user, 'name' => $run . ' delivered'];
    $db->insertObject('#__alfa_user_info', $delivered, 'id');
    $owned['addresses'] = [(int) $home->id, (int) $delivered->id];

    $order = (object) [
        'id_user' => $user, 'customer_is_guest' => 0, 'customer_name' => $name, 'customer_email' => $email,
        'id_address_delivery' => (int) $delivered->id, 'id_address_invoice' => (int) $delivered->id,
        'id_currency' => $wallet->getId(), 'created' => $now, 'modified' => $now,
    ];
    $db->insertObject('#__alfa_orders', $order, 'id');
    $owned['order'] = (int) $order->id;
    $orders[] = (int) $order->id;
    FixtureIds::record('alfa_orders', (int) $order->id);

    $cart = (object) [
        'id_customer' => $user, 'id_user_info_delivery' => (int) $home->id, 'id_user_info_invoice' => (int) $home->id,
        'id_currency' => $wallet->getId(), 'added' => $now, 'updated' => $now, 'recognize_key' => hash('sha256', $run),
    ];
    $db->insertObject('#__alfa_cart', $cart, 'id');
    $owned['cart'] = (int) $cart->id;
    $db->setQuery("INSERT INTO `{$p}alfa_cart_items` (id_cart, id_item, quantity) VALUES (" . (int) $cart->id . ', 0, 1)')->execute();
    $db->setQuery("INSERT INTO `{$p}alfa_action_once` (id_user, key_hash, claimed) VALUES ({$user}, " . $db->quote(hash('sha256', $run . ' key')) . ', ' . $db->quote($now) . ')')->execute();

    CustomerCreditLedger::manualEntry(userId: $user, add: true, amount: Money::of('30.00', $wallet), reason: $run . ' goodwill');
    CustomerCreditLedger::manualEntry(userId: $user, add: false, amount: Money::of('5.00', $wallet), reason: $run . ' correction');
    $entries = static fn (): array => array_map(
        static fn (array $row): array => [(int) $row['id'], number_format((float) $row['amount'], 2, '.', ''), (string) $row['note']],
        $oracle->setQuery("SELECT id, amount, note FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$user} ORDER BY id")->loadAssocList() ?: [],
    );
    $entriesBefore = $entries();
    check('fixture: the credit account holds 30.00 added and 5.00 deducted',
        array_map(static fn (array $entry): array => [$entry[1], $entry[2]], $entriesBefore), [['30.00', $run . ' goodwill'], ['-5.00', $run . ' correction']]);

    // [AD1]
    $live = $api->request('GET', 'v1/alfa/credit-accounts/' . $user);
    check('[AD1] ★ before: the account reads as the live account\'s, over the ledger and over REST, its balance 25.00', [
        CustomerCreditLedger::holder(userId: $user),
        [(int) $live['status'], $attributes($live)['holder']['kind'] ?? null, $decimal($attributes($live)['balance'] ?? null), \count((array) ($attributes($live)['entries'] ?? [])), $live['log']],
    ], [
        ['kind' => 'account', 'name' => $name, 'email' => $email, 'deleted' => null],
        [200, 'account', '25.00', 2, []],
    ]);

    // [AD2]
    $users = $app->bootComponent('com_users')->getMVCFactory()->createModel('User', 'Administrator', ['ignore_request' => true]);
    $pks = [$user];
    $deleted = (bool) $users->delete($pks);
    check('[AD2] ★ Users deletes the account: the model answers true and the account is gone',
        [$deleted, (string) $users->getError(), $count('users', "id = {$user}")], [true, '', 0]);

    // [AD3]
    $orderRow = $oracle->setQuery("SELECT id_user, customer_name, customer_email FROM `{$p}alfa_orders` WHERE id = " . (int) $order->id)->loadAssoc();
    // The kept address's id_user as the column defines it, a number: one driver answers it as a string, another
    // (mysqli with native types) as an int. A missing row stays null, so it still fails.
    $deliveredOwner = $oracle->setQuery("SELECT id_user FROM `{$p}alfa_user_info` WHERE id = " . (int) $delivered->id)->loadResult();
    check('[AD3] ★ the address no order names is deleted, the one the order names stays no longer the customer\'s, the order keeps its customer and its link is cleared', [
        $count('alfa_user_info', 'id = ' . (int) $home->id),
        $deliveredOwner === null ? null : (int) $deliveredOwner,
        $orderRow,
    ], [0, 0, ['id_user' => null, 'customer_name' => $name, 'customer_email' => $email]]);

    // [AD4]
    check('[AD4] ★ the profile, the cart, its line and the one-time key are deleted', [
        $count('alfa_users', "id_user = {$user}"), $count('alfa_cart', 'id = ' . (int) $cart->id),
        $count('alfa_cart_items', 'id_cart = ' . (int) $cart->id), $count('alfa_action_once', "id_user = {$user}"),
    ], [0, 0, 0, 0]);

    // [AD5]
    $kept = $oracle->setQuery("SELECT customer_name, customer_email, holder_deleted FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$user}")->loadAssocList() ?: [];
    check('[AD5] ★ the credit account and its entries stay as they were; the account keeps the name, the address and when', [
        $entries(), \count($kept), $kept[0]['customer_name'] ?? null, $kept[0]['customer_email'] ?? null, ($kept[0]['holder_deleted'] ?? null) !== null && $kept[0]['holder_deleted'] >= $since,
    ], [$entriesBefore, 1, $name, $email, true]);

    // [AD6]
    $holder = CustomerCreditLedger::holder(userId: $user);
    check('[AD6] ★ the ledger still reads them: the balance, the two entries, the holder of kind deleted', [
        CustomerCreditLedger::balanceMoney($user)->format(false) === Money::of('25.00', $wallet)->format(false),
        array_map(static fn (object $row): string => (string) $row->note, CustomerCreditLedger::transactions($user)),
        [$holder['kind'], $holder['name'], $holder['email'], $holder['deleted'] === ($kept[0]['holder_deleted'] ?? '')],
    ], [true, [$run . ' correction', $run . ' goodwill'], ['deleted', $name, $email, true]]);

    // [AD7]
    $read = $api->request('GET', 'v1/alfa/credit-accounts/' . $user);
    $nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}users`")->loadResult();
    $missing = $api->request('GET', 'v1/alfa/credit-accounts/' . $nobody);
    $readHolder = (array) ($attributes($read)['holder'] ?? []);
    check('[AD7] ★ REST reads the kept account as a deleted customer\'s; a number with nothing under it answers 404', [
        (int) $read['status'], $readHolder['kind'] ?? null, $readHolder['name'] ?? null, $readHolder['email'] ?? null,
        $decimal($attributes($read)['balance'] ?? null),
        array_map(static fn (array $entry): string => (string) ($entry['note'] ?? ''), (array) ($attributes($read)['entries'] ?? [])),
        $read['log'], (int) $missing['status'],
    ], [200, 'deleted', $name, $email, '25.00', [$run . ' correction', $run . ' goodwill'], [], 404]);

    // [AD8]
    $refusal = static function (callable $write): string {
        try {
            $write();

            return 'written';
        } catch (CreditNoteRefusedException $e) {
            return $e->reason();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
    };
    $manual = $refusal(static fn () => CustomerCreditLedger::manualEntry(userId: $user, add: true, amount: Money::of('1.00', $wallet), reason: $run . ' late'));
    $spend = $refusal(static fn () => CustomerCreditLedger::payOrder(orderId: (int) $order->id, amount: Money::of('1.00', $wallet)));
    // A credit note into the account asks the ledger with the customer the order names now, as the issue does.
    $note = (string) CustomerCreditLedger::creditNoteRefusal(
        userId: (int) $db->setQuery('SELECT id_user FROM `' . $p . 'alfa_orders` WHERE id = ' . (int) $order->id)->loadResult(),
        orderId: (int) $order->id,
        currencyId: $wallet->getId(),
        currencyCode: $wallet->getCode(),
        amount: 1.0,
    );
    check('[AD8] ★ the kept account takes no new entry: a manual entry, a payment from credit and a credit note into it are refused as a deleted account\'s, the balance 25.00', [
        str_contains($manual, 'was deleted'), str_contains($spend, 'was deleted'), str_contains($note, 'was deleted') && !str_contains($note, 'guest'), $entries() === $entriesBefore,
    ], [true, true, true, true]);
} catch (\Throwable $e) {
    check('[AD0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [AD9]
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runUsers = array_values(array_filter([$api->userId, $runAccount]));
$runIds = ['user_id' => $runUsers, 'created_by' => $runUsers];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'AD9', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[AD9] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the lines of the run's Super User and
// of the deleted account in the action log and the singles and jobs either queued, in any state (the Super User's go
// with it, ApiCall::close()), and a price context of either, which nothing here makes.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[AD9] nor in the tables the count leaves out: no line of the run\'s Super User or of the deleted account in Joomla\'s action log, and no single or job either queued or about the run\'s order, in any state, in the shop\'s queue', $runLeft(), []);
check('[AD9] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a line of the run\'s Super User in the action log, a job it queued, a single of no user about the run\'s order', [
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_users', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'subject_type' => 'order', 'subject_id' => (int) (FixtureIds::of('alfa_orders')[0] ?? 0)]]),
], [[], [], []]);

echo "\naccount deletion: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

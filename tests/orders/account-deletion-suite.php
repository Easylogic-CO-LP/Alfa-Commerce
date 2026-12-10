<?php

/**
 * A CUSTOMER'S JOOMLA ACCOUNT DELETED: THE CUSTOMER'S DATA GOES, THE BOOKS KEEP THEIRS.
 *
 * The account is deleted the way Users deletes one (com_users' own model, as a Super User), so Joomla raises
 * onUserAfterDelete and the system plugin runs AccountDeletion::forget(), the one path.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the extensions and the user groups among them), the accounts, the addresses,
 * the orders and the queue empty; Joomla's other tables empty. Every request's process adopts the run
 * (ApiCallWorker). A statement that names a table outside the run's prefix is refused and counted. The account, its
 * rows, the run's Super User and what the deletion writes (Joomla's action log, the queue) are all in the run's
 * tables; the run's drop takes them, the one end there is.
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
 *   [AD9] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under
 *         the shop's prefix, no table was made there, and the media folders and the download store hold the files
 *         they held; no statement of the run, in any of its processes, named a table outside its prefix
 *         (IsolatedRun::refused())
 *
 * Fixtures: a Joomla account of the run's own (Registered), its customer profile, two saved addresses, an order of
 * its own naming the second (no lines), a cart with one line of no product, a one-time key, and 30.00 added and 5.00
 * deducted on its credit account, all in the run's tables. Mail is off. No stock is read or moved; the account is
 * named by no rule, method or price row, so the deletion raises no bell.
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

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

// The run, before anything reads the database: every table an order reaches under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows, the rest empty;
// Joomla's other tables empty. The configuration names the run's prefix from here.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zaccountdel', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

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
// The census's own connection, by the configuration's prefix, the run's: what is committed; the shop's tables are
// counted on it by the shop's prefix.
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "A customer's account deleted: the addresses go, the credit stays and reads\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its files, on the census's own connection, by the shop's own prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'AD' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
// The run's Super User and its token, rows of the run's: every request signs in on the run.
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));
// Users deletes as the Super User the requests run as.
$app->loadIdentity(new User($api->userId));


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
    $user = (int) $account->id;
    $db->setQuery("INSERT INTO `{$p}user_usergroup_map` (user_id, group_id) VALUES ({$user}, " . OwnShop::registeredGroup() . ")")->execute();

    $db->setQuery("INSERT INTO `{$p}alfa_users` (id_user, note) VALUES ({$user}, " . $db->quote($run . ' note') . ')')->execute();

    $home = (object) ['id_user' => $user, 'name' => $run . ' home'];
    $db->insertObject('#__alfa_user_info', $home, 'id');
    $delivered = (object) ['id_user' => $user, 'name' => $run . ' delivered'];
    $db->insertObject('#__alfa_user_info', $delivered, 'id');

    $order = (object) [
        'id_user' => $user, 'customer_is_guest' => 0, 'customer_name' => $name, 'customer_email' => $email,
        'id_address_delivery' => (int) $delivered->id, 'id_address_invoice' => (int) $delivered->id,
        'id_currency' => $wallet->getId(), 'created' => $now, 'modified' => $now,
    ];
    $db->insertObject('#__alfa_orders', $order, 'id');

    $cart = (object) [
        'id_customer' => $user, 'id_user_info_delivery' => (int) $home->id, 'id_user_info_invoice' => (int) $home->id,
        'id_currency' => $wallet->getId(), 'added' => $now, 'updated' => $now, 'recognize_key' => hash('sha256', $run),
    ];
    $db->insertObject('#__alfa_cart', $cart, 'id');
    $db->setQuery("INSERT INTO `{$p}alfa_cart_items` (id_cart, id_item, quantity) VALUES (" . (int) $cart->id . ', 0, 1)')->execute();
    $db->setQuery("INSERT INTO `{$p}alfa_action_once` (id_user, key_hash, claimed) VALUES ({$user}, " . $db->quote(hash('sha256', $run . ' key')) . ', ' . $db->quote($now) . ')')->execute();

    CustomerCreditLedger::manualEntry(userId: $user, add: true, amount: Money::of('30.00', $wallet), reason: $run . ' goodwill');
    CustomerCreditLedger::manualEntry(userId: $user, add: false, amount: Money::of('5.00', $wallet), reason: $run . ' correction');
    $entries = static fn (): array => array_map(
        static fn (array $row): array => [(int) $row['id'], number_format((float) $row['amount'], 2, '.', ''), (string) $row['note']],
        $oracle->setQuery("SELECT id, amount, note FROM `{$p}alfa_customer_credit_transactions` WHERE id_user = {$user} ORDER BY id")->loadAssocList() ?: [],
    );
    $entriesBefore = $entries();
    $check('fixture: the credit account holds 30.00 added and 5.00 deducted',
        array_map(static fn (array $entry): array => [$entry[1], $entry[2]], $entriesBefore), [['30.00', $run . ' goodwill'], ['-5.00', $run . ' correction']]);

    // [AD1]
    $live = $api->request('GET', 'v1/alfa/credit-accounts/' . $user);
    $check('[AD1] ★ before: the account reads as the live account\'s, over the ledger and over REST, its balance 25.00', [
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
    $check('[AD2] ★ Users deletes the account: the model answers true and the account is gone',
        [$deleted, (string) $users->getError(), $count('users', "id = {$user}")], [true, '', 0]);

    // [AD3]
    $orderRow = $oracle->setQuery("SELECT id_user, customer_name, customer_email FROM `{$p}alfa_orders` WHERE id = " . (int) $order->id)->loadAssoc();
    // The kept address's id_user as the column defines it, a number: one driver answers it as a string, another
    // (mysqli with native types) as an int. A missing row stays null, so it still fails.
    $deliveredOwner = $oracle->setQuery("SELECT id_user FROM `{$p}alfa_user_info` WHERE id = " . (int) $delivered->id)->loadResult();
    $check('[AD3] ★ the address no order names is deleted, the one the order names stays no longer the customer\'s, the order keeps its customer and its link is cleared', [
        $count('alfa_user_info', 'id = ' . (int) $home->id),
        $deliveredOwner === null ? null : (int) $deliveredOwner,
        $orderRow,
    ], [0, 0, ['id_user' => null, 'customer_name' => $name, 'customer_email' => $email]]);

    // [AD4]
    $check('[AD4] ★ the profile, the cart, its line and the one-time key are deleted', [
        $count('alfa_users', "id_user = {$user}"), $count('alfa_cart', 'id = ' . (int) $cart->id),
        $count('alfa_cart_items', 'id_cart = ' . (int) $cart->id), $count('alfa_action_once', "id_user = {$user}"),
    ], [0, 0, 0, 0]);

    // [AD5]
    $kept = $oracle->setQuery("SELECT customer_name, customer_email, holder_deleted FROM `{$p}alfa_customer_credit_accounts` WHERE id_user = {$user}")->loadAssocList() ?: [];
    $check('[AD5] ★ the credit account and its entries stay as they were; the account keeps the name, the address and when', [
        $entries(), \count($kept), $kept[0]['customer_name'] ?? null, $kept[0]['customer_email'] ?? null, ($kept[0]['holder_deleted'] ?? null) !== null && $kept[0]['holder_deleted'] >= $since,
    ], [$entriesBefore, 1, $name, $email, true]);

    // [AD6]
    $holder = CustomerCreditLedger::holder(userId: $user);
    $check('[AD6] ★ the ledger still reads them: the balance, the two entries, the holder of kind deleted', [
        CustomerCreditLedger::balanceMoney($user)->format(false) === Money::of('25.00', $wallet)->format(false),
        array_map(static fn (object $row): string => (string) $row->note, CustomerCreditLedger::transactions($user)),
        [$holder['kind'], $holder['name'], $holder['email'], $holder['deleted'] === ($kept[0]['holder_deleted'] ?? '')],
    ], [true, [$run . ' correction', $run . ' goodwill'], ['deleted', $name, $email, true]]);

    // [AD7]
    $read = $api->request('GET', 'v1/alfa/credit-accounts/' . $user);
    $nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}users`")->loadResult();
    $missing = $api->request('GET', 'v1/alfa/credit-accounts/' . $nobody);
    $readHolder = (array) ($attributes($read)['holder'] ?? []);
    $check('[AD7] ★ REST reads the kept account as a deleted customer\'s; a number with nothing under it answers 404', [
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
    $check('[AD8] ★ the kept account takes no new entry: a manual entry, a payment from credit and a credit note into it are refused as a deleted account\'s, the balance 25.00', [
        str_contains($manual, 'was deleted'), str_contains($spend, 'was deleted'), str_contains($note, 'was deleted') && !str_contains($note, 'guest'), $entries() === $entriesBefore,
    ], [true, true, true, true]);
} catch (\Throwable $e) {
    $check('[AD0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
}

// [AD9]
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'AD9');
$check('[AD9] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders and the download store hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[AD9] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\naccount deletion: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

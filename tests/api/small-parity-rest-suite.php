<?php

/**
 * The administrator's small buttons and reads over REST, each run by the code the screen runs (the API parity audit's
 * area 4): the reads of the checkout field, method and order status forms, and (as each part of the work lands) the
 * order screen's small buttons, the queued checks, the reservations, the notifications bell, the setup checklist and
 * the tools and system pages.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed: a checkout field of the run's own (unpublished, hidden
 * in every section, its column in the customers' table made by its first save and dropped after, on a site laid fresh
 * for the run alone) and an order of the
 * run's own (a guest's, its address test@easylogic.gr, one line of a product of the run's own that tracks no stock,
 * placed without touching stock). Its payment and shipping methods are the run's own, in this process's copies of the
 * method tables (harness/OwnMethods.php), and so are its two order statuses (unpublished, no role, no e-mail on), in
 * its copies of the status tables (harness/OwnStatuses.php); its requests adopt the copies (ApiCallWorker). What a
 * request writes to the statuses is read back from it and held for the suite and the next request
 * (ProcessSeam::readBack(), carry()). Everything is removed by id on every exit path, with what the shop derives from
 * it: the product's search words and price index rows (OwnProduct::cleanup()), the fields' columns, and the lines the
 * API's writes left in Joomla's action log, which go with the run's user (ApiCall::close()); what the runner owed for
 * the run's writes stays in the copies of its tables this process and its requests hold. Every table is counted again
 * after on a connection of its own (harness/BackgroundTables.php), and every inventory table must read as it did
 * before.
 *
 * THE QUEUE. The run's requests and this process hold the runner's tables as copies (ProcessSeam), so what they owed
 * the background never reached the shop's queue; the end arm reads that the shop's queue holds no single or job of the
 * run's user, nor one about the run's orders whoever queued it (a task names its record by subject_type and
 * subject_id, BackgroundTables::aboutRun()), in any state; a job of the run's user and a single of no user about the
 * run's order, each written there for a moment on the census's connection, turn it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [SP1]  ★ gap 15, a checkout field: its layout and its visibility rule written by PATCH and read back by name
 *          (display_layout, showon), its type's settings kept; a PATCH of another key keeps all three (it emptied the
 *          field's settings before); showon null removes the rule alone; a layout name that cannot be one refused
 *          (422), nothing saved. On a site laid fresh for the run alone (harness/DisposableSite.php), SKIP elsewhere:
 *          the field's first save adds its column to the customers' details
 *   [SP2]  ★ gap 16, a payment method's read carries its shipping methods (shipments, as its pivot holds them) and
 *          its description; a shipping method's read its description
 *   [SP3]  ★ gap 17, an order status's Documents and Emails tabs: written by PATCH (the rules, the switches, the
 *          layouts, a language's e-mail parts) and read back; a PATCH of one part keeps the others; parts of a
 *          language the shop does not have refused (422), nothing saved
 *   [SP4]  ★ gap 18, the order status form's e-mail tools: Preview draws the run's status's customer e-mail with its
 *          parts (200, html); a recipient that is not one refused (400). Send test, mail off in the request's process
 *          (MailOff, carried to it by the harness): the message for the run's own order (SP5's) is composed and the
 *          mailer refuses it, 409 mail_off with Joomla's sentence; an address that is not one and an order id that is
 *          not one refused at their pointers (422); the staff's e-mail, which has no parts, refused (409 at
 *          /recipient). Nothing is sent: the destination is test@easylogic.gr all the same
 *   [SP5]  ★ gap 22, the order's internal note: written by the order's update (PATCH note) through the order screen's
 *          save and read back in the order's answer (note); an update of another key keeps it
 *   [SP6]  ★ gap 27, the Status e-mail card's Send again, mail off in the request's process: 201 with its task
 *          (Location), composed for the order's address and refused by the mailer (failed, mail off), the ask and its
 *          note on the order's history, a row in Joomla's User Actions Log; a note that is not text refused (422 /note),
 *          an order that does not exist 404; an order with no customer address asked all the same, with the card's
 *          warning (no_address)
 *   [SP7]  ★ gap 26, Send payment link: with a published method of the run's own whose gateway (a payment plugin the
 *          site has enabled) opens a new payment, mail off, refused
 *          by the mail-off rule (409, the screen's sentence), nothing logged, and with no customer address refused
 *          (409); with none, the gateway's refusal (409)
 *   [SP8]  ★ gap 30, a waiting credit note's Pay in: a document that is not such a note of the order refused (409, the
 *          screen's sentence); an order that does not exist 404 (the pay-in itself is the one Issue Document's credit
 *          to the account runs, order-parity-rest-suite OP7)
 *   [SP10] ★ gap 24, the order line popup's Preview: a dry run of an add (POST .../lines/preview) and of a change of
 *          the run's line (POST .../lines/{lineId}/preview) answers the columns the save would write and the figures
 *          the line would show, nothing written; refused as the add and the change refuse (a quantity of 0 400, another
 *          order's line 404, an add without its product 400). The run's line carries the whole-line authority and the
 *          payable unit a placed line carries; the add names a product of the run's own, a copy of a shop product
 *          without combinations, that the order model's own Preview prices for the order. A refusal is printed with its
 *          sentence
 *   [SP11] ★ gap 32, the orders list's Recheck reconciliation: 202 with the job queued or joined (Location names the
 *          task), meta.message saying which. The carts list's Purge (gap 34) deletes the shop's expired carts, so it
 *          is not asked: SP0 checks its route and its permission. The price check (gap 39) is tools-parity-rest-suite
 *          TP6's
 *   [SP13] ★ gap 19, Load regions: a place of the run's own that is not a country of the list refused (409, the
 *          screen's sentence naming it), nothing added; a place that does not exist 404. A real country's regions are
 *          downloaded and added to the shop, so that is not asked
 *   [SP14] ★ gap 37, the reservations: listed newest first with what each holds and for what, as the Reservations
 *          screen lists them; filter[state] keeps that state only
 *   [SP15] ★ gap 42, a new web-cron address: answered once, the web-cron task with the key the request now keeps (by
 *          its hash), and whether one was replaced. The request keeps it in its own copy of the runner's rows
 *          (ProcessSeam), so the shop's own key, and its address, are never replaced
 *   [SP16] ★ gap 44, the Tools page's Security buttons: Recheck answers the verdict checked now (status, sentence, the
 *          files by kind, when); the download store's Check again its result (the warning and the server rule only for
 *          a store exposed or unverified), each kept in the request's own copy of the runner's rows, so the shop's own
 *          results are never replaced; Export package the archive, and the changed-only export the archive or the
 *          page's refusal (409)
 *   [SP17] ★ gap 47, the bell: two notifications of the run's own (in the copies of the bells, ProcessSeam) listed as
 *          the bell shows them; Mark read records the reader, Dismiss sends one to the history, one that cannot be
 *          dismissed refused (409) and kept; the bell no longer lists the dismissed one, its history does; a scope that
 *          is not one 400, no notification 404
 *   [SP18] ★ gap 48, the setup checklist: read as the card shows it; Check again 202 with its job; a step that is not
 *          done ignored and shown again; refused: a step not on the checklist, none named, a fix no step has (422), a
 *          required step ignored (409). The stored list of ignored steps is the requests' own copy, so the shop's is
 *          never written; no fix is run
 *   [SP19] ★ gap 50, a payment method's Check connection on the run's Standard method (offline, writes nothing): its steps
 *          or the notice; refused: a variant that is not one (422), a method that does not exist (404)
 *   [SP20] ★ gap 51, the API routes page: its report (counts, sources, endpoints with their permissions), its
 *          filters, a filter that is a list refused (400)
 *   [SP21] ★ gap 53, Reset to default: the list it shows before its confirmation; refused without a confirmation of
 *          true (422). The reset itself is not run
 *   [SP22] ★ gap 54, the Options' Permissions tab read: the rules stored (what PATCH v1/config/com_alfa takes),
 *          every permission once with its title, each group with what it holds
 *   [SP23] ★ gap 56, a list's Check-in: the run's order status, locked as its form locks it, released (one
 *          checked in, the list's sentence), asked again nothing to release; refused with nothing released: an id
 *          that is not one, a record that does not exist (its sentence names it), cid not a list (422 at their
 *          pointers). Every list with a Check-in has the route, asking Edit as its button; the lists without one
 *          (customers, customer groups, stock locations, webhooks) have none. It is Joomla's check-in, as an
 *          article's: a record locked by someone else is released for a user who may use Global Check-in (the run's
 *          user, a Super User, releases a lock another user holds); for any other user the loop stops at that record.
 *          A list's padlock is clickable by the same rule (AlfaHelper::canCheckin()), never for a user without Edit.
 *          ★ System > Global Check-in covers Alfa Commerce: every Alfa table with both checked_out and
 *          checked_out_time, one row of each locked by another user, is listed by com_checkin's model and released
 *          by it, in this process's copies of those tables (ProcessSeam), made last, once the teardown and the census
 *          are done: no lock of the shop's is set or released; every list with a Check-in is on such a table. A table
 *          with a lock column but not both is named (com_checkin passes it over)
 *   [SP24] ★ two checkout fields named alike, the name ending in a number (Field <run> 2026), made by POST: the first
 *          has the column field-<run>-2026, the second field-<run>-2026-2 after it, never field-<run>-2027; both
 *          columns are in the customers' table. ★ A field whose column name is left empty takes it from its name, cut
 *          to the column's 64 characters, never refused; the same long name typed as the column name is refused, the
 *          sentence naming 64. On a site laid fresh for the run alone, SKIP elsewhere, as SP1
 *   [SP0]  every route this suite drives is routed to its task, asking what its screen asks
 *   [SP9]  no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *          held, counted on a second connection, no table of the run is left, and the run's columns are gone from the
 *          customers' table; no line of the run's user is left in the action log, which the count leaves out, and no
 *          single or job the run's user queued, or about the run's orders whoever queued it, in the shop's queue; no
 *          shop row changed (its methods and statuses were this process's copies alone); a search word of the run's
 *          product, a line of the run's user, a job the run's user queued and a single of no user about the run's
 *          order, each left behind for a moment, turn it red
 *
 * Run from the site root: php administrator/components/com_alfa/tests/api/small-parity-rest-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnProduct.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DisposableSite.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Download\StoreProtection;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerCronKey;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SetupChecklistJob;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Event\Payments\PaymentCheckupEvent;
use Alfa\Component\Alfa\Administrator\Setup\SetupCheck;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Order\Task\OrderStatusEmail;
use Alfa\Component\Alfa\Site\Service\Order\PayAgain;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Model\AlfaAdminModel;
use Alfa\Component\Alfa\Administrator\Model\FormfieldModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\User\User;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

MailOff::engage();

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// Joomla's own words, as the administrator loads them when it starts (CMSApplication::loadLibraryLanguage()).
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);
// SP1 and SP24 add columns to the customers' details, which only a site laid fresh for the run may take.
$notFresh = DisposableSite::refusal(root: JPATH_ROOT, database: (string) $conf->get('db'), prefix: $p);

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

echo "The administrator's small buttons and reads over REST\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables::census()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
$run = 'SP' . strtoupper(bin2hex(random_bytes(3)));
$logSince = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
// The run's payment and shipping methods, its own, in this process's copies of the method tables (OwnMethods), every
// shop method unpublished there; its requests adopt the copies. Made before the first request, outside a transaction.
[$ownPayment, $ownCarrier] = OwnMethods::engage(
    $db,
    payment: ['type' => 'standard', 'name' => $run . ' payment', 'params' => ['status_on_completed' => '', 'status_on_cancelled' => '', 'status_on_refunded' => '']],
    shipment: ['type' => 'standard', 'name' => $run . ' carrier', 'params' => []],
);
// The payment method is offered with the run's carrier alone, so its read carries a shipping method by its id ([SP2]).
ProcessSeam::delete('alfa_payment_shipments', ['payment_id' => $ownPayment]);
ProcessSeam::link('alfa_payment_shipments', ['payment_id' => $ownPayment, 'shipment_id' => $ownCarrier]);
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
$defaultTag = MultilingualHelper::getDefaultLanguageTag();

/** The language tables of a record kind: <table>_<language> holding its key. */
$languageTables = static function (string $table, string $key) use ($db): array {
    return array_values(array_filter($db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . str_replace('_', '\\_', $table) . "\\_%'")->loadColumn() ?: [], static function (string $one) use ($db, $key): bool {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $one)) {
            return false;
        }

        return \in_array($key, $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($one))->loadColumn() ?: [], true);
    }));
};
$fieldTexts = $languageTables('alfa_form_fields', 'id_formfield');
$placeTexts = $languageTables('alfa_places', 'id_place');

// The run's two order statuses (OwnStatuses), unpublished, no role, nothing e-mailed, named in every language, in this
// process's copies of the status tables, made before the first request, outside a transaction: the first is the one
// the requests write ([SP3], [SP23]), the run's order is placed in the second ([SP5]). What a request writes to the
// status tables is read back from it and held here, so the suite and the next request read it.
$statusId = OwnStatuses::make($db, $run . ' status', ['bg_color' => '#123456', 'issues_doc_rules' => '[]', 'state' => 0]);
$quietId = OwnStatuses::make($db, $run . ' quiet', ['bg_color' => '#654321', 'issues_doc_rules' => '[]', 'state' => 0]);
$statusTables = ['alfa_orders_statuses', ...array_keys(ProcessSeam::languageTables($db, 'alfa_orders_statuses'))];
ProcessSeam::readBack(...$statusTables);

$logs = [];

/** One request as a REST client sends it, its PHP problems kept, what it wrote to the status tables held. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs, $statusTables): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    foreach ($statusTables as $table) {
        ProcessSeam::carry($answer['runner'], $table);
    }

    return $answer;
};

$userInfoColumns = static fn (): array => array_map('strval', $oracle->setQuery('SHOW COLUMNS FROM ' . $oracle->quoteName($p . 'alfa_user_info'))->loadColumn() ?: []);
$fieldColumn = 'sp_' . strtolower($run) . '_note';
// The run's columns in the customers' table: its field's, and every one its fields named "Field <run> 2026" made.
$numberedStem = 'field-' . strtolower($run) . '-';
$runColumns = static fn (): array => array_values(array_filter(
    $userInfoColumns(),
    static fn (string $column): bool => $column === $fieldColumn || str_starts_with($column, $numberedStem),
));

// The run's rows, removed by id on every exit path. An empty list skips its statement.
$owned = ['fields' => [], 'statuses' => [$statusId, $quietId], 'orders' => [], 'places' => []];
// The run's orders, kept after the teardown has emptied its list, for the census.
$runOrders = [];
$teardown = static function () use (&$owned, $db, $p, $fieldTexts, $placeTexts, $logSince, $api, $runColumns): void {
    $logged = [];

    foreach (array_map('intval', $owned['places']) as $place) {
        foreach ($placeTexts as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_place = {$place}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_places_tree` WHERE id_place = {$place}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_places` WHERE id = {$place}")->execute();
    }

    $owned['places'] = [];
    $orders = array_values(array_filter(array_map('intval', $owned['orders'])));

    // The run's orders and what their requests wrote: lines, history. The tasks and notices about them were each
    // request's own copies of the queue and the bells (ProcessSeam).
    if ($orders !== []) {
        $list = implode(',', $orders);

        foreach (['alfa_order_items', 'alfa_order_payments', 'alfa_order_shipments', 'alfa_order_activity_log', 'alfa_order_cart_rule'] as $table) {
            $db->setQuery("DELETE FROM `{$p}{$table}` WHERE id_order IN ({$list})")->execute();
        }

        $addresses = array_values(array_filter(array_map('intval', $db->setQuery(
            "SELECT id_address_delivery FROM `{$p}alfa_orders` WHERE id IN ({$list}) UNION SELECT id_address_invoice FROM `{$p}alfa_orders` WHERE id IN ({$list})",
        )->loadColumn() ?: [])));
        $db->setQuery("DELETE FROM `{$p}alfa_orders` WHERE id IN ({$list})")->execute();

        if ($addresses !== []) {
            $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute();
        }

        $logged = $orders;
    }

    $owned['orders'] = [];

    // The run's product, after the order that named it: its rows, its stock ledger and its location, by their ids.
    OwnProduct::cleanup(db: $db);

    foreach (array_map('intval', $owned['fields']) as $field) {
        foreach ($fieldTexts as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_formfield = {$field}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_form_fields_users` WHERE field_id = {$field}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_form_fields_usergroups` WHERE field_id = {$field}")->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_form_fields` WHERE id = {$field}")->execute();
        $logged[] = $field;
    }

    $owned['fields'] = [];

    // The columns the run's fields made in the customers' table.
    foreach ($runColumns() as $made) {
        $db->setQuery('ALTER TABLE ' . $db->quoteName($p . 'alfa_user_info') . ' DROP COLUMN ' . $db->quoteName($made))->execute();
    }

    // The statuses themselves lived in the copies; what their saves wrote beside them, the recipients and the action
    // log, is the shop's.
    foreach (array_map('intval', $owned['statuses']) as $status) {
        $db->setQuery("DELETE FROM `{$p}alfa_orderstatus_recipients` WHERE id_orderstatus = {$status}")->execute();
        $logged[] = $status;
    }

    $owned['statuses'] = [];

    // What the API's writes wrote to Joomla's action log as the run's user.
    if ($logged !== []) {
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $api->userId
            . ' AND log_date >= ' . $db->quote($logSince))->execute();
    }

};
register_shutdown_function($teardown);

$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
// A key's value as the answer carries it: null when it is there as null, 'absent' when the answer leaves it out.
$keyed = static fn (array $values, string $key): mixed => \array_key_exists($key, $values) ? $values[$key] : 'absent';
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
$count = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();

/**
 * A key's sentence in each language the site has the component's words in: a request answers in the language its own
 * application loads, so a refusal is matched against every one.
 */
$sentences = static function (string $key): array {
    $out = [];

    foreach (array_merge(glob(JPATH_ADMINISTRATOR . '/language/*/com_alfa.ini') ?: [], glob(JPATH_ADMINISTRATOR . '/components/com_alfa/language/*/com_alfa.ini') ?: []) as $file) {
        $strings = LanguageHelper::parseIniFile($file);

        if (isset($strings[$key])) {
            $out[] = (string) $strings[$key];
        }
    }

    return array_values(array_unique($out));
};
/** Whether an answer's refusal says the key's sentence, in whichever language it answered. */
$refusedWith = static fn (array $answer, string $key): bool => \in_array(preg_replace('/ Nothing was saved\.$/', '', ApiCall::errorTitle($answer)), $sentences($key), true);

// The run's product, kept after the teardown for [SP9].
$runItem = 0;

try {
    // SP1's field has no column yet: its first save adds one to the customers' details, on the product's own
    // connection, in the request's own process.
    if ($notFresh !== null) {
        echo "  SKIP [SP1] the first save of a checkout field adds its column to the customers' details: {$notFresh}\n";
    } else {
        // [SP1] A checkout field of the run's own: a text field, unpublished, hidden in every section, named in every
        // language, with a setting of its type's.
        $field = (object) ['group_id' => 0, 'type' => 'text', 'params' => (string) json_encode(['maxlength' => '40', 'display_layout' => '', 'showon' => '']),
            'field_name' => $fieldColumn, 'registration' => 0, 'billing' => 0, 'shipping' => 0, 'unique' => 0, 'ordering' => 0, 'created_by' => 0, 'state' => 0];
        $db->insertObject('#__alfa_form_fields', $field, 'id');
        $owned['fields'][] = $fieldId = (int) $field->id;

        foreach ($fieldTexts as $table) {
            $db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (id_formfield, name, field_label) VALUES (' . $fieldId . ', ' . $db->quote($run . ' note') . ', ' . $db->quote($run . ' note') . ')')->execute();
        }

        $fieldRoute = 'v1/alfa/formfields/' . $fieldId;
        $storedParams = static fn (): array => json_decode((string) $oracle->setQuery("SELECT params FROM `{$p}alfa_form_fields` WHERE id = {$fieldId}")->loadResult(), true) ?: [];
        $rule = ['action' => 'show', 'match' => 'all', 'rules' => [['operand' => $fieldId . '.value', 'operator' => '=', 'value' => ['yes']]]];
        $written = $ask('PATCH', $fieldRoute, ['display_layout' => 'suite', 'showon' => $rule]);
        $read = $attributes($ask('GET', $fieldRoute));
        check('[SP1] ★ the layout and the rule written by name and read back; the type\'s setting kept', [
            $written['status'], $errors($written), $read['display_layout'] ?? 'absent', $read['showon'] ?? 'absent', (string) ($read['params']['maxlength'] ?? ''),
        ], [200, [], 'suite', $rule, '40']);

        $other = $ask('PATCH', $fieldRoute, ['ordering' => 3]);
        $kept = $storedParams();
        check('[SP1] ★ a PATCH of another key keeps the layout, the rule and the type\'s setting', [
            $other['status'], $kept['display_layout'] ?? 'absent', json_decode((string) ($kept['showon'] ?? ''), true), $kept['maxlength'] ?? 'absent',
        ], [200, 'suite', $rule, '40']);

        $ruleOff = $ask('PATCH', $fieldRoute, ['showon' => null]);
        $badLayout = $ask('PATCH', $fieldRoute, ['display_layout' => 'no such/layout']);
        $after = $storedParams();
        check('[SP1] showon null removes the rule alone; a layout name that cannot be one refused (422), nothing saved', [
            $ruleOff['status'], $after['showon'] ?? 'absent', $after['display_layout'] ?? 'absent', $badLayout['status'], ApiCall::errorTitle($badLayout) !== '',
        ], [200, '', 'suite', 422, true]);
    }

    // [SP2] The run's own payment method and shipping method, read as they stand: the payment method's pivot holds the
    // run's carrier alone.
    $method = $attributes($ask('GET', 'v1/alfa/paymentmethods/' . $ownPayment));
    $shipments = array_map('intval', (array) ($method['shipments'] ?? []));
    check('[SP2] ★ a payment method\'s read: its shipping methods as its pivot holds them, its description', [
        $shipments, \is_string($method['description'] ?? null),
    ], [[$ownCarrier], true]);
    check('[SP2] ★ a shipping method\'s read: its description', \is_string($attributes($ask('GET', 'v1/alfa/shipmentmethods/' . $ownCarrier))['description'] ?? null), true);

    // [SP3] The run's first order status (made above), which the requests write (PATCH) and read back.
    $statusRoute = 'v1/alfa/orderstatuses/' . $statusId;
    $parts = ['subject' => $run . ' subject', 'intro' => '<p>' . $run . ' intro</p>'];
    $settings = ['requires_paid' => 1, 'allow_unpaid_exception' => 1, 'documents_require_paid' => 1, 'attach_document_pdf' => 1, 'grants_downloads' => 1, 'issues_delivery_note' => 1];
    $patched = $ask('PATCH', $statusRoute, $settings + ['email_layout_admin' => 'emails.order.default', 'email_positions_customer' => [$defaultTag => $parts]]);
    $statusRead = $attributes($ask('GET', $statusRoute));
    // The switches are compared by name: the order of an answer's attributes is not part of it.
    $byName = static function (array $values): array {
        ksort($values);

        return $values;
    };
    check('[SP3] ★ the Documents tab\'s switches, the layouts and a language\'s e-mail parts written by PATCH and read back', [
        $patched['status'], $errors($patched), $byName(array_map('intval', array_intersect_key($statusRead, $settings))), $statusRead['issues_doc_rules'] ?? 'absent',
        [$statusRead['email_layout_customer'] ?? 'absent', $statusRead['email_layout_admin'] ?? 'absent'], $statusRead['email_positions_customer'][$defaultTag] ?? 'absent',
        \is_array($statusRead['email_positions_admin'] ?? null),
    ], [200, [], $byName($settings), [], ['emails.order.default', 'emails.order.default'], $parts, true]);

    $onePart = $ask('PATCH', $statusRoute, ['email_positions_customer' => [$defaultTag => ['subject' => $run . ' changed']]]);
    $foreign = $ask('PATCH', $statusRoute, ['email_positions_customer' => ['xx_yy' => ['subject' => 'x']]]);
    $flat = $ask('PATCH', $statusRoute, ['email_positions_customer' => ['subject' => 'x']]);
    check('[SP3] ★ a PATCH of one part keeps the others; a language the shop does not have, or parts without a language, refused (422)', [
        $onePart['status'], $attributes($ask('GET', $statusRoute))['email_positions_customer'][$defaultTag] ?? 'absent', $foreign['status'], $flat['status'],
    ], [200, ['subject' => $run . ' changed', 'intro' => '<p>' . $run . ' intro</p>'], 422, 422]);

    // [SP4] The run's status's e-mail tools.
    $previewTag = str_replace('_', '-', $defaultTag);
    $preview = $ask('GET', $statusRoute . '/email-preview?recipient=customer&lang=' . rawurlencode($previewTag));
    $badPreview = $ask('GET', $statusRoute . '/email-preview?recipient=nobody');
    check('[SP4] ★ Preview draws the customer\'s e-mail with the run\'s parts; a recipient that is not one refused (400)', [
        $preview['status'], str_contains((string) ($attributes($preview)['html'] ?? ''), $run . ' intro'), $attributes($preview)['recipient'] ?? '', $badPreview['status'],
    ], [200, true, 'customer', 400]);

    // Send test composes its message from the order it names: it is asked below for the run's own order, once that is
    // placed, never for an order of the shop's.

    // [SP5] An order of the run's own, placed without touching stock: a guest's (the address test@easylogic.gr, its
    // own), one line of a product of the run's own, in an order status of the run's own that does nothing (unpublished,
    // no role, nothing e-mailed, no document, no stock operation, no staff told).
    // The line's product: a copy of the catalogue presence of the shop's first published, priced product that tracks no
    // stock (OwnProduct). The shop's product is only read.
    $shopProduct = (int) $db->setQuery(
        "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1 AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id) ORDER BY i.id",
        0,
        1,
    )->loadResult();
    $product = $runItem = $shopProduct > 0 ? OwnProduct::copyOf(db: $db, shopItemId: $shopProduct, tag: $run) : 0;

    if ($product <= 0) {
        echo "  note [SP5] the shop has no priced product; the order screen's arms and Send test [SP4] are not run\n";
    } else {
        $made = OrderCreator::create(draft: [
            'id_payment_method' => $ownPayment,
            'payment_method_type' => 'standard',
            'id_user' => 0,
            'customer_is_guest' => 1,
            'customer_name' => $run . ' guest',
            'customer_email' => 'test@easylogic.gr',
            'id_currency' => (int) Currency::getDefault()->getId(),
            'conversion_rate' => 1.0,
            'id_order_status' => $quietId,
            'source' => 'admin',
            'created_by' => 0,
            'actor_name' => 'small parity ' . $run,
            'deduct_stock' => false,
            // The line states what it charges; OrderCreator gives it the whole-line authority and the unit a piece is
            // paid, which a change of its quantity is judged by, as the order screen's lines carry them.
            'lines' => [['id_item' => $product, 'quantity' => 1, 'total_price_tax_excl' => 25.0, 'total_price_tax_incl' => 25.0]],
        ]);
        $owned['orders'][] = $runOrders[] = $orderId = (int) $made->orderId;
        FixtureIds::record('alfa_orders', $orderId);
        $orderRoute = 'v1/alfa/orders/' . $orderId;
        $stored = static fn (string $columnName): string => (string) $oracle->setQuery('SELECT ' . $oracle->quoteName($columnName) . " FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult();

        // [SP4] gap 18, the run's status's Send test, for the run's own order.
        $testRoute = $statusRoute . '/test-email';
        $offline = $ask('POST', $testRoute, ['order_id' => $orderId, 'destination' => 'test@easylogic.gr', 'recipient' => 'customer', 'lang' => $previewTag]);
        $badAddress = $ask('POST', $testRoute, ['order_id' => $orderId, 'destination' => 'not an address']);
        $badOrder = $ask('POST', $testRoute, ['order_id' => 'x', 'destination' => 'test@easylogic.gr']);
        $noParts = $ask('POST', $testRoute, ['order_id' => $orderId, 'destination' => 'test@easylogic.gr', 'recipient' => 'admin']);
        check('[SP4] ★ Send test with mail off: composed, then refused by the mailer (409 mail_off); an address and an order id that are not one 422 at their pointers; the staff\'s e-mail without parts 409', [
            $errors($offline), ApiCall::errorTitle($offline) !== '', $errors($badAddress), $errors($badOrder), $errors($noParts),
        ], [['409 '], true, ['422 /destination'], ['422 /order_id'], ['409 /recipient']]);

        // [SP5] gap 22, the internal note.
        $noted = $ask('PATCH', $orderRoute, ['note' => $run . ' internal']);
        $otherKey = $ask('PATCH', $orderRoute, ['customer_note' => $run . ' customer']);
        check('[SP5] ★ gap 22: the internal note written by the order\'s update (200) and read in its answer; an update of another key keeps it', [
            $noted['status'], $errors($noted), $stored('note'), $attributes($noted)['note'] ?? 'absent', $otherKey['status'], $stored('note'),
            $attributes($ask('GET', $orderRoute))['note'] ?? 'absent', $stored('customer_note'),
        ], [200, [], $run . ' internal', $run . ' internal', 200, $run . ' internal', $run . ' internal', $run . ' customer']);

        // [SP6] gap 27, the Status e-mail card's Send again, mail off in the request's process.
        $resent = $ask('POST', $orderRoute . '/status-email', ['note' => $run . ' to the customer']);
        $sent = $attributes($resent);
        $history = $oracle->setQuery("SELECT context FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = 'order.email_resent' ORDER BY id DESC", 0, 1)->loadResult();
        check('[SP6] ★ gap 27: Send again answers 201 with its task (Location), composed for the order\'s address and refused by the mailer (failed, mail off); the ask and its note on the history', [
            $resent['status'], (int) ($sent['task_id'] ?? 0) > 0, str_ends_with((string) ($resent['headers']['location'] ?? ''), '/' . (int) ($sent['task_id'] ?? 0)),
            $sent['state'] ?? 'absent', str_starts_with((string) ($sent['failure'] ?? ''), OrderStatusEmail::MAIL_OFF), $sent['recipient'] ?? 'absent',
            (json_decode((string) $history, true) ?: [])['note_to_customer'] ?? 'absent', $count("SELECT COUNT(*) FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id = {$orderId} AND message_language_key = 'COM_ALFA_ACTIONLOG_ORDER_STATUS_EMAIL_RESENT'"),
        ], [201, true, true, 'failed', true, 'test@easylogic.gr', $run . ' to the customer', 1]);

        $badNote = $ask('POST', $orderRoute . '/status-email', ['note' => ['not' => 'text']]);
        $noOrder = $ask('POST', 'v1/alfa/orders/' . ($orderId + 1000000) . '/status-email', []);
        check('[SP6] gap 27 refused: a note that is not text (422 /note, its sentence led by the field once), an order that does not exist (404); nothing more on the history', [
            $errors($badNote), (string) ($badNote['json']['errors'][0]['title'] ?? ''), $noOrder['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = 'order.email_resent'"),
        ], [['422 /note'], 'note: send text, or leave it out. Nothing was saved.', 404, 1]);

        // [SP7] gap 26, Send payment link: the order pointed at a published method of the run's own of each payment
        // plugin the site has enabled, until one whose gateway opens a new payment, if the site has one; the verdict is
        // the confirmation page's. The plugins are only read.
        $open = false;
        $gateways = $db->setQuery("SELECT element FROM `{$p}extensions` WHERE type = 'plugin' AND folder = 'alfa-payments' AND enabled = 1 ORDER BY element")->loadColumn() ?: [];

        foreach ($gateways as $gateway) {
            $gatewayMethod = OwnMethods::payment(['type' => (string) $gateway, 'name' => $run . ' ' . $gateway, 'params' => []]);
            $db->setQuery("UPDATE `{$p}alfa_orders` SET id_payment_method = {$gatewayMethod}, payment_method_type = " . $db->quote((string) $gateway) . " WHERE id = {$orderId}")->execute();

            if (PayAgain::verdict(orderId: $orderId) === PayAgain::OPEN) {
                $open = true;

                break;
            }
        }

        $link = $ask('POST', $orderRoute . '/payment-link');
        $linkLogged = static fn (): int => $count("SELECT COUNT(*) FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id = {$orderId} AND message_language_key = 'COM_ALFA_ACTIONLOG_ORDER_PAYMENT_LINK_SENT'");

        if ($open) {
            check('[SP7] ★ gap 26: an order its customer may pay again, mail off: refused by the mail-off rule (409, the screen\'s sentence), nothing sent or logged', [
                $errors($link), $refusedWith($link, 'COM_ALFA_ORDER_PAYMENT_LINK_MAIL_OFF'), $linkLogged(),
            ], [['409 '], true, 0]);
        } else {
            echo "  note [SP7] no payment plugin the site has enabled opens a new payment; the order may not be paid again\n";
            check('[SP7] ★ gap 26: an order its customer may not pay again (its gateway): refused 409 with the screen\'s sentence, nothing sent or logged', [
                $errors($link), $refusedWith($link, 'COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_GATEWAY'), $linkLogged(),
            ], [['409 '], true, 0]);
        }

        // [SP8] gap 30, a waiting credit note's Pay in: a document that is not such a note of the order is refused
        // with the screen's sentence; an order that does not exist 404.
        $notNote = $ask('POST', $orderRoute . '/documents/' . ((int) $db->setQuery("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_documents`")->loadResult() + 1000000) . '/pay-in');
        $noOrderPayIn = $ask('POST', 'v1/alfa/orders/' . ($orderId + 1000000) . '/documents/1/pay-in');
        check('[SP8] ★ gap 30: Pay in of a document that is not a waiting credit note of the order refused (409, the screen\'s sentence); an order that does not exist 404', [
            $errors($notNote), $refusedWith($notNote, 'COM_ALFA_DOCUMENTS_CREDIT_PAY_IN_NOT_WAITING'), $noOrderPayIn['status'],
        ], [['409 '], true, 404]);

        // [SP10] gap 24, the order line popup's Preview: a dry run of a line's add and of a change of the run's line.
        // The add names a product of the run's own that the order screen can add as it stands: a copy (OwnProduct) of a
        // shop product without combinations to choose from, which the order model's own Preview prices for this order
        // (asked here in the process, a dry run too). The shop's products are only read, and a copy that cannot be
        // added is removed with the run's other products. A shop with none is judged by the change and the refusals.
        $line = $db->setQuery("SELECT id, id_combination, quantity FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id", 0, 1)->loadObject();
        $lineRows = static fn (): array => $oracle->setQuery("SELECT id, quantity FROM `{$p}alfa_order_items` WHERE id_order = {$orderId} ORDER BY id")->loadRowList() ?: [];
        $linesBefore = $lineRows();
        $screenModel = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);
        $addable = 0;

        foreach ($db->setQuery(
            "SELECT i.id FROM `{$p}alfa_items` i WHERE i.state = 1 AND COALESCE(i.sku, '') NOT LIKE 'OWNP-%'"
            . " AND EXISTS (SELECT 1 FROM `{$p}alfa_items_prices` pr WHERE pr.item_id = i.id)"
            . " AND NOT EXISTS (SELECT 1 FROM `{$p}alfa_item_combinations` c WHERE c.item_id = i.id) ORDER BY i.id",
            0,
            20,
        )->loadColumn() ?: [] as $candidate) {
            try {
                $copy = OwnProduct::copyOf(db: $db, shopItemId: (int) $candidate, tag: $run);
                $screenModel->previewOrderItemLine(data: ['id' => 0, 'id_order' => $orderId, 'id_item' => $copy, 'quantity' => 2, 'id_combination' => 0]);
                $addable = $copy;

                break;
            } catch (\RuntimeException) {
                // Not addable as it stands (a required option, no price for this order): the next one.
            }
        }

        $refusal = static fn (array $answer): ?string => $answer['status'] === 200 ? null : $answer['status'] . ' ' . ApiCall::errorTitle($answer);
        $changePreview = $ask('POST', $orderRoute . '/lines/' . (int) ($line->id ?? 0) . '/preview', ['quantity' => 3]);
        check('[SP10] ★ gap 24: Preview of a change answers the columns the save would write and the figures the line would show; nothing written', [
            $refusal($changePreview), (int) ($attributes($changePreview)['columns']['quantity'] ?? 0), $attributes($changePreview)['line_id'] ?? 'absent', ($attributes($changePreview)['display'] ?? []) !== [],
            $lineRows() === $linesBefore,
        ], [null, 3, (int) ($line->id ?? 0), true, true]);

        if ($addable > 0) {
            $addPreview = $ask('POST', $orderRoute . '/lines/preview', ['id_item' => $addable, 'quantity' => 2]);
            check('[SP10] ★ gap 24: Preview of an add answers the columns the save would write and the figures the line would show; nothing written', [
                $refusal($addPreview), (int) ($attributes($addPreview)['columns']['quantity'] ?? 0), (int) ($attributes($addPreview)['columns']['id_item'] ?? 0),
                $keyed($attributes($addPreview), 'line_id'), ($attributes($addPreview)['display'] ?? []) !== [], $lineRows() === $linesBefore,
            ], [null, 2, $addable, null, true, true]);
        } else {
            echo "  note [SP10] no published product without combinations is priced for the run's order; the add's Preview is judged by its refusals\n";
        }

        $zero = $ask('POST', $orderRoute . '/lines/' . (int) ($line->id ?? 0) . '/preview', ['quantity' => 0]);
        $notOurs = $ask('POST', $orderRoute . '/lines/' . ((int) ($line->id ?? 0) + 1000000) . '/preview', ['quantity' => 2]);
        $noProduct = $ask('POST', $orderRoute . '/lines/preview', ['quantity' => 1]);
        check('[SP10] gap 24 refused as the add and the change refuse: a quantity of 0 (400), a line that is not the order\'s (404), an add without its product (400)', [
            $zero['status'], $notOurs['status'], $noProduct['status'], $lineRows() === $linesBefore,
        ], [400, 404, 400, true]);

        // [SP6, SP7] The order's customer without an address: Send again still asks it (the staff the status tells get
        // theirs; this status tells none) with the card's warning; Send payment link is refused.
        $db->setQuery("UPDATE `{$p}alfa_orders` SET customer_email = '' WHERE id = {$orderId}")->execute();
        $noAddress = $ask('POST', $orderRoute . '/status-email');
        $noAddressLink = $ask('POST', $orderRoute . '/payment-link');
        $noAddressWarnings = array_column((array) ($noAddress['json']['meta']['warnings'] ?? []), 'code');
        check('[SP6] an order with no customer e-mail address: Send again asked all the same (201, no recipient), with the card\'s warning (no_address)', [
            $noAddress['status'], $attributes($noAddress)['recipient'] ?? 'absent', $noAddressWarnings,
            $count("SELECT COUNT(*) FROM `{$p}alfa_order_activity_log` WHERE id_order = {$orderId} AND event = 'order.email_resent'"),
        ], [201, '', ['no_address'], 2]);

        if ($open) {
            check('[SP7] an order with no customer e-mail address: Send payment link refused (409, the screen\'s sentence)', [
                $errors($noAddressLink), $refusedWith($noAddressLink, 'COM_ALFA_ORDER_PAYMENT_LINK_NO_ADDRESS'),
            ], [['409 '], true]);
        }
    }

    // [SP11] The background checks asked for now: each answers 202 with the task it queued or joined. The check reads
    // the shop and keeps what it finds among the shop's derived facts, which its schedule writes anyway; the carts
    // purge deletes the shop's expired carts, so it is not asked here (its route and permission are SP0's).
    $queuedAnswer = static fn (array $answer, string $handler): array => [
        $answer['status'], $attributes($answer)['handler'] ?? 'absent', \is_bool($attributes($answer)['joined'] ?? null),
        str_ends_with((string) ($answer['headers']['location'] ?? ''), '/tasks/' . (int) ($answer['json']['data']['id'] ?? 0)),
        (string) ($answer['json']['meta']['message'] ?? '') !== '',
    ];
    check('[SP11] ★ gap 32: Recheck reconciliation answers 202 with the job it queued or joined (Location), and says which', $queuedAnswer($ask('POST', 'v1/alfa/orders/reconciliation'), ReconciliationJob::NAME), [202, ReconciliationJob::NAME, true, true, true]);

    // [SP13] gap 19, Load regions: a place of the run's own, unpublished and at the top, that is not a country of the
    // countries and regions list. Loading a real country's regions downloads them and adds them to the shop, so it is
    // not asked here.
    $place = (object) ['code2' => 'ZZ', 'code3' => 'ZZZ', 'currency_id' => 0, 'parent_id' => 0, 'state' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0];
    $db->insertObject('#__alfa_places', $place, 'id');
    $owned['places'][] = $placeId = (int) $place->id;

    foreach ($placeTexts as $table) {
        $db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (id_place, name) VALUES (' . $placeId . ', ' . $db->quote($run . ' place') . ')')->execute();
    }

    $placesBefore = $count("SELECT COUNT(*) FROM `{$p}alfa_places`");
    $notCountry = $ask('POST', 'v1/alfa/places/' . $placeId . '/regions');
    $noPlace = $ask('POST', 'v1/alfa/places/' . ($placeId + 1000000) . '/regions');
    check('[SP13] ★ gap 19: Load regions of a place that is not a country of the list refused (409, the screen\'s sentence naming it), nothing added; a place that does not exist 404', [
        $errors($notCountry), str_contains(ApiCall::errorTitle($notCountry), $run . ' place'), $count("SELECT COUNT(*) FROM `{$p}alfa_places`"), $noPlace['status'],
    ], [['409 '], true, $placesBefore, 404]);

    // [SP14] gap 37, the reservations as the Reservations screen lists them, read as they stand.
    $reservations = $ask('GET', 'v1/alfa/inventory/reservations');
    $activeOnes = $ask('GET', 'v1/alfa/inventory/reservations?filter[state]=active');
    $rows = (array) ($reservations['json']['data'] ?? []);
    $activeRows = (array) ($activeOnes['json']['data'] ?? []);
    $ids = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows);
    $newestFirst = $ids;
    rsort($newestFirst);
    check('[SP14] ★ gap 37: the reservations, newest first, with what each holds and for what; filter[state] keeps that state only', [
        $reservations['status'], $activeOnes['status'], $ids === $newestFirst,
        $rows === [] ? [] : array_values(array_intersect(['quantity', 'fulfilled_quantity', 'released_quantity', 'state', 'source_type', 'source_id', 'item_sku'], array_keys((array) ($rows[0]['attributes'] ?? [])))),
        array_values(array_unique(array_map(static fn (array $row): string => (string) ($row['attributes']['state'] ?? ''), $activeRows))),
    ], [200, 200, true, $rows === [] ? [] : ['quantity', 'fulfilled_quantity', 'released_quantity', 'state', 'source_type', 'source_id', 'item_sku'], $activeRows === [] ? [] : ['active']]);

    // [SP15] gap 42, a new web-cron address. The shop keeps only its key's hash, among the runner's own rows, which each
    // request holds a copy of (ProcessSeam): the request answers what it kept there, and the shop's row, read on the
    // census's connection, is never replaced.
    $metaValue = static fn (string $name): ?string => ($value = $oracle->setQuery('SELECT value FROM ' . $oracle->quoteName($p . 'alfa_meta') . ' WHERE name = ' . $oracle->quote($name))->loadResult()) === null ? null : (string) $value;
    $keptBy = static fn (array $answer, string $name): ?string => isset($answer['runner']['alfa_meta'][$name]['value']) ? (string) $answer['runner']['alfa_meta'][$name]['value'] : null;
    $keptHash = $metaValue(RunnerCronKey::META);
    $made = $ask('POST', 'v1/alfa/runner/cron-key');
    $madeHash = $keptBy($made, RunnerCronKey::META);

    parse_str((string) parse_url((string) ($attributes($made)['address'] ?? ''), PHP_URL_QUERY), $cronQuery);
    check('[SP15] ★ gap 42: a new web-cron address, answered once: the web-cron task with the key now kept (by its hash), and whether one was replaced', [
        $made['status'], $cronQuery['option'] ?? '', $cronQuery['task'] ?? '', $madeHash !== null && hash('sha256', (string) ($cronQuery['key'] ?? '')) === $madeHash,
        $attributes($made)['replaced'] ?? null, (string) ($made['json']['meta']['message'] ?? '') !== '',
    ], [200, 'com_alfa', 'runner.cron', true, $keptHash !== null, true]);
    check('[SP15] the shop\'s own key is untouched', $metaValue(RunnerCronKey::META), $keptHash);

    // [SP16] gap 44, the Tools page's Security buttons. Each keeps its result among the runner's own rows, in the
    // request's own copy (ProcessSeam): the shop's results are never replaced, which matters for the download store's
    // check, as it asks the web server from this run's own process, which may not reach the site as a browser does.
    $integrity = $ask('POST', 'v1/alfa/integrity/recheck');
    $verdict = $attributes($integrity);
    check('[SP16] ★ gap 44: Recheck answers the verdict checked now: its status, the Security tab\'s sentence, the files by kind, when', [
        $integrity['status'], \in_array($verdict['status'] ?? '', ['official', 'modified', 'ahead', 'unreachable', 'bad_signature'], true),
        (string) ($verdict['sentence'] ?? '') !== '', \is_array($verdict['modified'] ?? null) && \is_array($verdict['missing'] ?? null) && \is_array($verdict['injected'] ?? null),
        ($verdict['checked_at'] ?? null) !== null,
    ], [200, true, true, true, true]);

    $keptGuard = $metaValue(StoreProtection::META_RESULT);
    $guarded = $ask('POST', 'v1/alfa/downloads/protection/check');

    $guard = $attributes($guarded);
    $safe = \in_array($guard['state'] ?? '', [StoreProtection::STATE_VERIFIED, StoreProtection::STATE_OUTSIDE], true);
    check('[SP16] ★ the download store\'s Check again answers the result: its state, and the warning and the server rule only for a store exposed or unverified', [
        $guarded['status'], \in_array($guard['state'] ?? '', [StoreProtection::STATE_VERIFIED, StoreProtection::STATE_EXPOSED, StoreProtection::STATE_UNVERIFIED, StoreProtection::STATE_OUTSIDE], true),
        ($guard['warning'] ?? null) === null, ($guard['rule'] ?? null) === null,
    ], [200, true, $safe, $safe]);
    check('[SP16] the shop\'s own result is untouched', $metaValue(StoreProtection::META_RESULT), $keptGuard);

    $package = $ask('GET', 'v1/alfa/package');
    $changedOnly = $ask('GET', 'v1/alfa/package?changed=1');
    $nothingToExport = array_merge($sentences('COM_ALFA_TOOLS_CHANGED_NONE'), $sentences('COM_ALFA_TOOLS_CHANGED_UNVERIFIED'), $sentences('COM_ALFA_TOOLS_CHANGED_NOT_IN_PACKAGE'));
    check('[SP16] ★ Export package: the archive (application/zip, a zip\'s bytes); the changed files only, an archive too or 409 with the page\'s sentence', [
        $package['status'], $package['headers']['content-type'] ?? '', str_starts_with($package['body'], "PK\x03\x04"),
        $changedOnly['status'] === 200 ? str_starts_with($changedOnly['body'], "PK\x03\x04") : \in_array(preg_replace('/ Nothing was saved\.$/', '', ApiCall::errorTitle($changedOnly)), $nothingToExport, true),
    ], [200, 'application/zip', true, true]);
    check('[SP16] a changed-only export is the archive or the page\'s refusal', \in_array($changedOnly['status'], [200, 409], true), true);

    // [SP17] gap 47, the bell: two notifications of the run's own, shown to every manager, one that can be dismissed
    // and one that cannot. They are rows of this process's copy of the bells, handed down to every request (ProcessSeam);
    // what a request writes to them is in its own copy, so it is held here (carry()) for the requests after it.
    $notice = static fn (int $dismissible): int => ProcessSeam::insert('alfa_notifications', [
        'dedup_key' => 'sp-' . strtolower($run) . '-' . $dismissible, 'notify_group' => '', 'severity' => 'info', 'title' => $run . ' notice ' . $dismissible,
        'message' => $run . ' message', 'url' => 'index.php?option=com_alfa&view=dashboard', 'dismissible' => $dismissible, 'created' => gmdate('Y-m-d H:i:s'),
    ]);
    $dismissibleNotice = $notice(1);
    $lastingNotice = $notice(0);
    $carried = static function (array $answer) use ($dismissibleNotice, $lastingNotice): array {
        ProcessSeam::carry($answer['runner'], 'alfa_notifications', [$dismissibleNotice, $lastingNotice]);

        return $answer;
    };
    // The run's two, by id: both are made in the same second, so the bell's order (severity, then the newest) is not
    // what is judged here.
    $mine = static function (array $answer) use ($dismissibleNotice, $lastingNotice, $keyed): array {
        $rows = array_map(
            static fn (array $row): array => [(int) $row['id'], (string) ($row['attributes']['title'] ?? ''), $row['attributes']['dismissible'] ?? null, $keyed((array) ($row['attributes'] ?? []), 'read')],
            array_values(array_filter((array) ($answer['json']['data'] ?? []), static fn (array $row): bool => \in_array((int) ($row['id'] ?? 0), [$dismissibleNotice, $lastingNotice], true))),
        );
        sort($rows);

        return $rows;
    };
    $bell = $ask('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
    check('[SP17] ★ gap 47: the bell lists the run\'s notifications as it shows them: title, whether each can be dismissed, unread', [$bell['status'], $mine($bell)], [200, [
        [$dismissibleNotice, $run . ' notice 1', true, null], [$lastingNotice, $run . ' notice 0', false, null],
    ]]);

    $readAnswer = $carried($ask('POST', 'v1/alfa/notifications/' . $dismissibleNotice . '/read'));
    $refusedDismiss = $carried($ask('POST', 'v1/alfa/notifications/' . $lastingNotice . '/dismiss'));
    $dismissed = $carried($ask('POST', 'v1/alfa/notifications/' . $dismissibleNotice . '/dismiss'));
    $stateOf = static fn (int $id): array => (array) $db->setQuery("SELECT readed IS NOT NULL AS was_read, readed_by > 0 AS reader, dismissed IS NOT NULL AS gone FROM `{$p}alfa_notifications` WHERE id = {$id}")->loadAssoc();
    check('[SP17] ★ Mark read records the reader; Dismiss sends one to the history; one that cannot be dismissed refused (409, its sentence), kept', [
        $readAnswer['status'], ($attributes($readAnswer)['read'] ?? null) !== null, $dismissed['status'], ($attributes($dismissed)['dismissed'] ?? null) !== null,
        $errors($refusedDismiss), $refusedWith($refusedDismiss, 'COM_ALFA_API_NOTIFICATION_NOT_DISMISSIBLE'),
        array_map('intval', $stateOf($dismissibleNotice)), array_map('intval', $stateOf($lastingNotice)),
    ], [200, true, 200, true, ['409 '], true, ['was_read' => 1, 'reader' => 1, 'gone' => 1], ['was_read' => 0, 'reader' => 0, 'gone' => 0]]);

    $active = $ask('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
    $history = $ask('GET', 'v1/alfa/notifications?filter[scope]=history&filter[search]=' . rawurlencode($run . ' notice'));
    $badScope = $ask('GET', 'v1/alfa/notifications?filter[scope]=nothing');
    $noNotice = $ask('POST', 'v1/alfa/notifications/' . ($lastingNotice + 1000000) . '/read');
    check('[SP17] the bell no longer lists the dismissed one, its history does; a scope that is not one 400, a notification that does not exist 404', [
        array_column($mine($active), 0), array_column($mine($history), 0), $badScope['status'], $noNotice['status'],
    ], [[$lastingNotice], [$dismissibleNotice, $lastingNotice], 400, 404]);

    // [SP18] gap 48, the setup checklist. Its Check again queues its job in the request's own copy of the queue. A step
    // ignored is shown again: each request keeps the list of ignored steps among the runner's own rows, in its own copy
    // (ProcessSeam), so what the ignore kept is held here (carry()) for the request that shows the step again, and what
    // that one kept after it; the shop's own list is never written. No fix is run: a fix makes site menu items and the
    // like.
    $checklist = $ask('GET', 'v1/alfa/setup');
    $setup = $attributes($checklist);
    $steps = (array) ($setup['steps'] ?? []);
    check('[SP18] ★ gap 48: the checklist as the card shows it: where it stands, the counts, each step named and judged', [
        $checklist['status'], \in_array($setup['state'] ?? '', ['never', 'running', 'complete', 'stale', 'failed'], true),
        array_keys((array) ($setup['counts'] ?? [])),
        array_values(array_filter($steps, static fn (array $step): bool => (string) ($step['label'] ?? '') === '' || !str_contains((string) ($step['owner'] ?? ''), '.')
            || !\in_array($step['state'] ?? '', [SetupCheck::STATE_PASS, SetupCheck::STATE_WARN, SetupCheck::STATE_FAIL], true))),
    ], [200, true, ['total', 'done', 'required', 'required_missing', 'recommended_missing', 'optional_missing', 'ignored'], []]);
    check('[SP18] ★ Check again answers 202 with the job it queued or joined (Location), and says which', $queuedAnswer($ask('POST', 'v1/alfa/setup/check'), SetupChecklistJob::NAME), [202, SetupChecklistJob::NAME, true, true, true]);

    $ignorable = array_values(array_filter($steps, static fn (array $step): bool => !empty($step['ignorable']) && empty($step['ignored']) && ($step['state'] ?? '') !== SetupCheck::STATE_PASS))[0] ?? null;
    $required = array_values(array_filter($steps, static fn (array $step): bool => ($step['tier'] ?? '') === SetupCheck::TIER_REQUIRED))[0] ?? null;
    $keptIgnored = $metaValue(SetupHelper::IGNORED_META);
    $stepOf = static fn (array $answer, array $step): ?array => array_values(array_filter(
        (array) ($attributes($answer)['steps'] ?? []),
        static fn (array $row): bool => $row['owner'] === $step['owner'] && $row['id'] === $step['id'],
    ))[0] ?? null;

    if ($ignorable !== null) {
        $ignoredAnswer = $ask('POST', 'v1/alfa/setup/ignore', ['owner' => $ignorable['owner'], 'check' => $ignorable['id']]);
        ProcessSeam::carry($ignoredAnswer['runner'], 'alfa_meta', [SetupHelper::IGNORED_META]);
        $shownAnswer = $ask('POST', 'v1/alfa/setup/show-again', ['owner' => $ignorable['owner'], 'check' => $ignorable['id']]);
        ProcessSeam::carry($shownAnswer['runner'], 'alfa_meta', [SetupHelper::IGNORED_META]);
        check('[SP18] ★ a step that is not done ignored, then shown again: each answers the checklist with the step so', [
            $ignoredAnswer['status'], $stepOf($ignoredAnswer, $ignorable)['ignored'] ?? null, $keptBy($ignoredAnswer, SetupHelper::IGNORED_META) !== null,
            $shownAnswer['status'], $stepOf($shownAnswer, $ignorable)['ignored'] ?? null,
        ], [200, true, true, 200, false]);
    } else {
        echo "  note [SP18] no step of the checklist can be ignored now (every one is done, required or ignored); Ignore is judged by its refusals\n";
    }

    $unknownStep = $ask('POST', 'v1/alfa/setup/ignore', ['owner' => 'core.com_alfa', 'check' => 'sp.' . strtolower($run)]);
    $emptyIgnore = $ask('POST', 'v1/alfa/setup/ignore', ['owner' => '']);
    $unknownFix = $ask('POST', 'v1/alfa/setup/provision', ['check' => 'sp.' . strtolower($run)]);
    $requiredIgnore = $required === null ? null : $ask('POST', 'v1/alfa/setup/ignore', ['owner' => $required['owner'], 'check' => $required['id']]);
    check('[SP18] refused: a step not on the checklist (422 /check), no step named (an empty owner and no check: 422 /owner, /check), a fix no step has (422 /check), a required step ignored (409, the card\'s sentence)', [
        $errors($unknownStep), $errors($emptyIgnore), $errors($unknownFix), $requiredIgnore === null ? true : $refusedWith($requiredIgnore, 'COM_ALFA_SETUP_IGNORE_REQUIRED'),
    ], [['422 /check'], ['422 /owner', '422 /check'], ['422 /check'], true]);
    check('[SP18] the shop\'s stored list of ignored steps is untouched', $metaValue(SetupHelper::IGNORED_META), $keptIgnored);

    // [SP19] gap 50, a payment method's Check connection, on the run's own method of the Standard plugin: offline, it
    // asks no provider and writes nothing.
    $checkup = $ask('POST', 'v1/alfa/paymentmethods/' . $ownPayment . '/checkup');
    $card = $attributes($checkup);
    $cardSteps = (array) ($card['steps'] ?? []);
    check('[SP19] ★ gap 50: Check connection answers the card: its steps, each titled and judged, or the notice shown instead', [
        $checkup['status'], $card['id'] ?? null, $card['variant'] ?? null,
        $cardSteps === [] ? (string) ($card['notice'] ?? '') !== '' : $card['notice'] === null,
        array_values(array_filter($cardSteps, static fn (array $step): bool => (string) ($step['title'] ?? '') === ''
            || !\in_array($step['status'] ?? '', [PaymentCheckupEvent::DONE, PaymentCheckupEvent::TODO, PaymentCheckupEvent::FAILED, PaymentCheckupEvent::MANUAL, PaymentCheckupEvent::UNAVAILABLE], true)
            || str_contains((string) ($step['help'] ?? ''), '<'))),
    ], [200, $ownPayment, 'general', true, []]);
    $badVariant = $ask('POST', 'v1/alfa/paymentmethods/' . $ownPayment . '/checkup', ['variant' => 'production']);
    check('[SP19] a variant that is not one refused (422 /variant)', $errors($badVariant), ['422 /variant']);

    $noMethod = $ask('POST', 'v1/alfa/paymentmethods/' . ((int) $db->setQuery("SELECT MAX(id) FROM `{$p}alfa_payments`")->loadResult() + 1000000) . '/checkup');
    check('[SP19] a method that does not exist 404', $noMethod['status'], 404);

    // [SP20] gap 51, the API routes page: every endpoint and who may call it, read only.
    $routesReport = $ask('GET', 'v1/alfa/api-routes');
    $report = $attributes($routesReport);
    $ownRoute = array_values(array_filter((array) ($report['endpoints'] ?? []), static fn (array $endpoint): bool => ($endpoint['pattern'] ?? '') === 'v1/alfa/api-routes'))[0] ?? null;
    check('[SP20] ★ gap 51: the page\'s report: its counts, core first among the sources, and this route among the endpoints asking Use Maintenance Tools', [
        $routesReport['status'], ($report['summary']['addresses'] ?? 0) > 0, $report['filtered'] ?? null, $report['sources'][0]['source'] ?? null,
        $ownRoute === null ? null : [$ownRoute['methods'], array_column($ownRoute['permissions'], 'name')],
        \count((array) ($report['endpoints'] ?? [])) === (int) ($report['summary']['addresses'] ?? -1),
    ], [200, true, false, 'core', [['GET'], ['alfa.tools']], true]);
    $searched = $attributes($ask('GET', 'v1/alfa/api-routes?filter[search]=API-ROUTES&filter[source]=core'));
    $listFilter = $ask('GET', 'v1/alfa/api-routes?filter[search][]=x');
    check('[SP20] the page\'s filters keep the endpoints (search any case, one source), the counts stay of every one; a filter that is a list 400', [
        $searched['filtered'] ?? null, array_column((array) ($searched['endpoints'] ?? []), 'pattern'), $searched['summary']['addresses'] ?? null, $listFilter['status'],
    ], [true, ['v1/alfa/api-routes'], $report['summary']['addresses'] ?? null, 400]);

    // [SP21] gap 53, Reset to default: what it would change, and its refusals. The reset itself is not run: it gives the
    // shop's Options back their defaults through Options save, which the catalogue follows.
    $optionsBefore = (string) $oracle->setQuery("SELECT params FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'")->loadResult();
    $resetPreview = $ask('GET', 'v1/alfa/reset-defaults');
    $resetList = $attributes($resetPreview);
    check('[SP21] ★ gap 53: the list Reset to default shows before its confirmation: each Option by its key, now and after; each customer group with its display', [
        $resetPreview['status'], \is_array($resetList['options'] ?? null), \is_array($resetList['groups'] ?? null),
        array_values(array_filter((array) ($resetList['options'] ?? []), static fn (array $option): bool => (string) ($option['key'] ?? '') === '' || !\array_key_exists('current', $option) || !\array_key_exists('default', $option))),
        array_values(array_filter((array) ($resetList['groups'] ?? []), static fn (array $group): bool => (int) ($group['id'] ?? 0) <= 0 || !\is_array($group['default']['display'] ?? null) || (int) ($group['default']['enable'] ?? -1) !== 0)),
    ], [200, true, true, [], []]);
    $noConfirm = $ask('POST', 'v1/alfa/reset-defaults', ['confirm' => 'yes']);
    $emptyConfirm = $ask('POST', 'v1/alfa/reset-defaults', []);
    check('[SP21] refused without a confirmation of true (422 /confirm), the Options as they were', [
        $errors($noConfirm), $errors($emptyConfirm),
        (string) $oracle->setQuery("SELECT params FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'")->loadResult() === $optionsBefore,
    ], [['422 /confirm'], ['422 /confirm'], true]);

    // [SP22] gap 54, the Options' Permissions tab read: the rules as Alfa Commerce stores them, the shape Joomla's PATCH
    // v1/config/com_alfa takes; every permission of the tab; each group and what it holds. Nothing is written.
    $permissionsAnswer = $ask('GET', 'v1/alfa/permissions');
    $tab = $attributes($permissionsAnswer);
    $storedRules = json_decode((string) $oracle->setQuery("SELECT rules FROM `{$p}assets` WHERE name = 'com_alfa'")->loadResult(), true) ?: [];
    $tabNames = array_column((array) ($tab['permissions'] ?? []), 'name');
    $superGroups = array_values(array_filter((array) ($tab['groups'] ?? []), static fn (array $group): bool => !empty($group['super_users'])));
    check('[SP22] ★ gap 54: the tab as it stands: the rules stored, every permission once with its title, each group with what it holds (a Super Users group every one)', [
        $permissionsAnswer['status'], (array) ($tab['rules'] ?? []) == $storedRules,
        \in_array('alfa.orders.view', $tabNames, true) && \in_array('alfa.tools', $tabNames, true), \count($tabNames) === \count(array_unique($tabNames)),
        array_values(array_filter((array) ($tab['permissions'] ?? []), static fn (array $row): bool => (string) ($row['title'] ?? '') === '')),
        $superGroups !== [] && array_values(array_filter($superGroups, static fn (array $group): bool => \count((array) $group['holds']) !== \count($tabNames))) === [],
    ], [200, true, true, true, [], true]);

    // [SP23] gap 56, a list's Check-in, on the run's own order status: locked as its form locks it (checked out by the
    // run's user), then released through the Order Statuses list's Check-in. Each refusal comes first and releases
    // nothing.
    // The lock is read in this process's copy, where each request's write is held ($ask), and set there through the
    // seam, so the requests started after it read it too.
    $lockOf = static fn (): int => (int) $db->setQuery("SELECT COALESCE(checked_out, 0) FROM `{$p}alfa_orders_statuses` WHERE id = {$statusId}")->loadResult();
    ProcessSeam::update('alfa_orders_statuses', ['checked_out' => (int) $api->userId, 'checked_out_time' => gmdate('Y-m-d H:i:s')], ['id' => $statusId]);
    $missingStatus = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_orders_statuses`")->loadResult();
    $checkinNotId = $ask('POST', 'v1/alfa/orderstatuses/checkin', ['cid' => [$statusId, 'x']]);
    $checkinNoRecord = $ask('POST', 'v1/alfa/orderstatuses/checkin', ['cid' => [$statusId, $missingStatus]]);
    $checkinNoList = $ask('POST', 'v1/alfa/orderstatuses/checkin', ['cid' => $statusId]);
    $lockedAfterRefusals = $lockOf();
    $checkedIn = $ask('POST', 'v1/alfa/orderstatuses/checkin', ['cid' => [$statusId]]);
    $lockedAfterCheckin = $lockOf();
    $checkedInAgain = $ask('POST', 'v1/alfa/orderstatuses/checkin', ['cid' => [$statusId]]);
    check('[SP23] ★ gap 56: the list\'s Check-in releases the run\'s locked status (200, one checked in, the list\'s sentence); asked again, there is nothing to release (0)', [
        $checkedIn['status'], $checkedIn['json']['meta']['checkin'] ?? null, (string) ($checkedIn['json']['meta']['message'] ?? '') !== '', $lockedAfterCheckin,
        $checkedInAgain['status'], $checkedInAgain['json']['meta']['checkin']['checked_in'] ?? null,
    ], [200, ['cid' => [$statusId], 'checked_in' => 1], true, 0, 200, 0]);
    check('[SP23] refused with nothing released: an id that is not one (422 /cid/1), a record that does not exist (422 /cid/1, named), cid not a list (422 /cid)', [
        $errors($checkinNotId), $errors($checkinNoRecord), str_contains(ApiCall::errorTitle($checkinNoRecord), (string) $missingStatus), $errors($checkinNoList), $lockedAfterRefusals,
    ], [['422 /cid/1'], ['422 /cid/1'], true, ['422 /cid'], (int) $api->userId]);

    if ($checkinNoRecord['status'] !== 422) {
        echo '  note [SP23] a record that does not exist: ' . $checkinNoRecord['status'] . ' ' . ApiCall::errorTitle($checkinNoRecord) . "\n";
    }

    // A lock another user holds: released for the run's user, who may use Global Check-in, as Joomla releases an article.
    $otherUser = (int) $api->userId + 1000000;
    $apiUser = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById((int) $api->userId);
    ProcessSeam::update('alfa_orders_statuses', ['checked_out' => $otherUser, 'checked_out_time' => gmdate('Y-m-d H:i:s')], ['id' => $statusId]);
    $othersReleased = $ask('POST', 'v1/alfa/orderstatuses/checkin', ['cid' => [$statusId]]);
    check('[SP23] ★ a lock another user holds is released for a user who may use Global Check-in (one checked in), as Joomla releases an article\'s', [
        $apiUser->authorise('core.manage', 'com_checkin'), $othersReleased['status'], $othersReleased['json']['meta']['checkin']['checked_in'] ?? null, $lockOf(),
    ], [true, 200, 1, 0]);
    check('[SP23] the list\'s padlock of another user\'s lock is clickable for that user, as on Joomla\'s articles list; never for a visitor without Edit', [
        AlfaHelper::canCheckin(section: 'orderstatuses', holder: $otherUser, user: $apiUser), AlfaHelper::canCheckin(section: 'orderstatuses', holder: 0, user: new User()),
    ], [true, false]);

    // Every list with a Check-in has its route, and no other resource has one.
    $checkinLists = [
        'cartrules' => 'cartrules', 'categories' => 'categories', 'currencies' => 'currencies', 'discounts' => 'discounts',
        'formfieldgroups' => 'formfields', 'formfields' => 'formfields', 'itemfields' => 'itemfields', 'items' => 'items',
        'labels' => 'labels', 'manufacturers' => 'manufacturers', 'orders' => 'orders', 'orderstatuses' => 'orderstatuses',
        'pagesections' => 'pagesections', 'paymentmethods' => 'payments', 'places' => 'places', 'shipmentmethods' => 'shipments',
        'taxes' => 'taxes',
    ];
    $checkinRoutes = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_ends_with($entry['route']->getPattern(), '/checkin')) {
            $checkinRoutes[] = $entry['route']->getPattern();
        }
    }

    $checkinWanted = array_map(static fn (string $resource): string => 'v1/alfa/' . $resource . '/checkin', array_keys($checkinLists));
    sort($checkinRoutes);
    sort($checkinWanted);
    check('[SP23] every list with a Check-in has POST <resource>/checkin, and no other resource (customers, customer groups, stock locations, webhooks)', $checkinRoutes, $checkinWanted);

    if ($notFresh !== null) {
        echo "  SKIP [SP24] a checkout field made by POST adds its column to the customers' details: {$notFresh}\n";
    } else {
        // [SP24] Two checkout fields of one name that ends in a number, made by POST as the list's New makes them.
        $numbered = 'Field ' . $run . ' 2026';
        $numberedField = static function () use ($ask, $errors, $languages, $numbered, &$owned, $oracle, $p): array {
            $made = $ask('POST', 'v1/alfa/formfields', [
                'translations' => array_fill_keys($languages, ['name' => $numbered, 'field_label' => $numbered]),
                'type' => 'text', 'field_name' => $numbered, 'state' => 0, 'registration' => 0, 'billing' => 0, 'shipping' => 0,
            ]);
            $id = (int) ($made['json']['data']['id'] ?? 0);

            if ($id > 0) {
                $owned['fields'][] = $id;
            }

            return [$made['status'], $errors($made), (string) $oracle->setQuery("SELECT field_name FROM `{$p}alfa_form_fields` WHERE id = {$id}")->loadResult()];
        };
        $firstNumbered = $numberedField();
        $secondNumbered = $numberedField();
        check('[SP24] ★ two checkout fields named "Field <run> 2026": the second\'s column takes -2 after the name, never the next year; both columns made', [
            $firstNumbered, $secondNumbered, array_values(array_intersect([$numberedStem . '2026', $numberedStem . '2026-2', $numberedStem . '2027'], $userInfoColumns())),
        ], [[201, [], $numberedStem . '2026'], [201, [], $numberedStem . '2026-2'], [$numberedStem . '2026', $numberedStem . '2026-2']]);

        // [SP24] A field whose name box is left empty takes its column from its name: a long name is cut to the column's
        // length, never refused; a long name typed in the box is refused, the sentence naming the length.
        $longLabel = 'Field ' . $run . ' ' . trim(str_repeat('delivery note ', 8));
        $longColumn = rtrim(substr($numberedStem . trim(str_repeat('delivery-note-', 8), '-'), 0, FormfieldModel::COLUMN_NAME_MAX), '-');
        $fromLabel = $ask('POST', 'v1/alfa/formfields', [
            'translations' => array_fill_keys($languages, ['name' => $longLabel, 'field_label' => $longLabel]),
            'type' => 'text', 'state' => 0, 'registration' => 0, 'billing' => 0, 'shipping' => 0,
        ]);
        $fromLabelId = (int) ($fromLabel['json']['data']['id'] ?? 0);

        if ($fromLabelId > 0) {
            $owned['fields'][] = $fromLabelId;
        }

        $typedLong = $ask('POST', 'v1/alfa/formfields', [
            'translations' => array_fill_keys($languages, ['name' => $longLabel, 'field_label' => $longLabel]),
            'type' => 'text', 'field_name' => $longLabel, 'state' => 0, 'registration' => 0, 'billing' => 0, 'shipping' => 0,
        ]);
        $typedLongId = (int) ($typedLong['json']['data']['id'] ?? 0);

        if ($typedLongId > 0) {
            $owned['fields'][] = $typedLongId;
        }

        check('[SP24] ★ a field of a ' . mb_strlen($longLabel) . '-character name and no column name: made, its column the name cut to ' . FormfieldModel::COLUMN_NAME_MAX . '; the same name typed as the column name is refused, the sentence naming ' . FormfieldModel::COLUMN_NAME_MAX, [
            $fromLabel['status'], $errors($fromLabel), (string) $oracle->setQuery("SELECT field_name FROM `{$p}alfa_form_fields` WHERE id = {$fromLabelId}")->loadResult(),
            \in_array($longColumn, $userInfoColumns(), true), $typedLongId, str_contains(ApiCall::errorTitle($typedLong), (string) FormfieldModel::COLUMN_NAME_MAX),
        ], [201, [], $longColumn, true, 0, true]);

        if ($typedLongId > 0 || $typedLong['status'] === 201) {
            echo '  note [SP24] the typed long name: ' . $typedLong['status'] . ' ' . ApiCall::errorTitle($typedLong) . "\n";
        }
    }

    // [SP0] The routes the suite drives, each to its task, asking what its screen asks.
    $want = [
        'GET v1/alfa/orderstatuses/:id/email-preview' => ['orderstatuses.emailPreview', ['alfa.orderstatuses.edit', 'alfa.orders.view']],
        'POST v1/alfa/orderstatuses/:id/test-email' => ['orderstatuses.testEmail', ['alfa.orderstatuses.edit', 'alfa.orders.view']],
        'POST v1/alfa/orders/:id/payment-link' => ['orderscreen.paymentLink', ['alfa.orders.edit']],
        'POST v1/alfa/orders/:id/status-email' => ['orderscreen.statusEmail', ['alfa.orders.edit']],
        'POST v1/alfa/orders/:id/documents/:documentId/pay-in' => ['orderscreen.payIn', ['alfa.orders.edit', 'alfa.documents.create']],
        'POST v1/alfa/orders/:id/lines/preview' => ['orderops.previewNewLine', ['alfa.orders.edit']],
        'POST v1/alfa/orders/:id/lines/:lineId/preview' => ['orderops.previewLine', ['alfa.orders.edit']],
        'POST v1/alfa/orders/reconciliation' => ['checks.reconciliation', ['alfa.orders.view']],
        'POST v1/alfa/carts/purge' => ['checks.purgeCarts', ['alfa.carts.delete']],
        'POST v1/alfa/places/:id/regions' => ['places.loadRegions', ['alfa.places.create']],
        'GET v1/alfa/inventory/reservations' => ['reservations.displayList', ['alfa.inventorymovements.view']],
        'POST v1/alfa/runner/cron-key' => ['maintenance.cronKey', ['alfa.tools']],
        'POST v1/alfa/integrity/recheck' => ['maintenance.recheckIntegrity', ['alfa.tools']],
        'POST v1/alfa/downloads/protection/check' => ['maintenance.checkDownloadStore', ['alfa.tools']],
        'GET v1/alfa/package' => ['maintenance.exportPackage', ['alfa.tools']],
        'GET v1/alfa/notifications' => ['notifications.displayList', ['alfa.notifications.view']],
        'POST v1/alfa/notifications/:id/read' => ['notifications.markRead', ['alfa.notifications.view', 'alfa.notifications.edit.state']],
        'POST v1/alfa/notifications/:id/dismiss' => ['notifications.dismiss', ['alfa.notifications.view', 'alfa.notifications.edit.state']],
        'GET v1/alfa/setup' => ['setup.checklist', ['core.manage']],
        'POST v1/alfa/setup/check' => ['checks.setupChecklist', ['core.manage']],
        'POST v1/alfa/setup/ignore' => ['setup.ignore', ['core.admin']],
        'POST v1/alfa/setup/show-again' => ['setup.showAgain', ['core.admin']],
        'POST v1/alfa/setup/provision' => ['setup.provision', ['core.admin']],
        'POST v1/alfa/paymentmethods/:id/checkup' => ['paymentcheckup.check', ['alfa.payments.edit']],
        'GET v1/alfa/api-routes' => ['maintenance.apiRoutes', ['alfa.tools']],
        'GET v1/alfa/reset-defaults' => ['maintenance.resetPreview', ['alfa.tools', 'core.admin']],
        'POST v1/alfa/reset-defaults' => ['maintenance.resetDefaults', ['alfa.tools', 'core.admin']],
        'GET v1/alfa/permissions' => ['permissions.rules', ['core.admin']],
        'PATCH v1/alfa/orders/:id' => ['orders.edit', ['alfa.orders.edit']],
    ];

    foreach ($checkinLists as $resource => $section) {
        $want['POST v1/alfa/' . $resource . '/checkin'] = [$resource . '.checkin', ['alfa.' . $section . '.edit']];
    }

    $routed = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        foreach ($entry['route']->getMethods() as $method) {
            $key = $method . ' ' . $entry['route']->getPattern();

            if (\array_key_exists($key, $want)) {
                $routed[$key] = [(string) $entry['route']->getController(), $entry['access']?->permissions];
            }
        }
    }

    ksort($routed);
    ksort($want);
    check('[SP0] every route the suite drives is routed to its task, asking what its screen asks', $routed, $want);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [SP9]
check('[SP9] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId]];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
check('[SP9] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
BackgroundTables::say(judged: $counted, arm: 'SP9', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[SP9] no shop row changed: the run\'s methods and statuses were this process\'s copies alone', ProcessSeam::untouched(), []);
check('[SP9] the run\'s columns are gone from the customers\' table', $runColumns(), []);
check('[SP9] every inventory table reads as it did before the run\'s product was made', OwnProduct::asFound(), []);
// What the shop derives from the run's rows in the tables the count leaves out, beside the runner's own, which this
// process and its requests held as copies: the run's user's lines in the action log (and a price context of it, which
// none of its writes makes).
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[SP9] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued or about the run\'s orders, in any state, in the shop\'s queue', $runLeft(), []);
check('[SP9] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued in the shop\'s queue, a single of no user about the run\'s order', [
    BackgroundTables::planted(db: $db, left: static fn (): array => BackgroundTables::judge(before: $before, after: $census(), prefix: $p)['moved'],
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => $runItem]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'subject_type' => 'order', 'subject_id' => (int) (FixtureIds::of('alfa_orders')[0] ?? 0)]]),
], [[], [], [], []]);

// [SP23] System > Global Check-in over the Alfa tables: com_checkin's own model, on this process's copies of every Alfa
// table it covers (ProcessSeam), so no lock of the shop's is set or released. Run last: the teardown has removed the
// run's rows from the real tables and the census has read them, and no request of the run reads these copies.
$globalCheckin = [];
$listTables = [];
$lockedRows = [];
$listed = [];
$stillLocked = [];
$releasedCount = -1;
$unheld = [];

try {
    $lockTables = [];

    foreach ($db->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "alfa\\_%'")->loadColumn() ?: [] as $table) {
        $lockColumns = array_values(array_filter(array_keys($db->getTableColumns($table, false)), static fn (string $column): bool => preg_match('/check(ed)?_?(out|in)/i', $column) === 1));

        if ($lockColumns !== []) {
            $lockTables[$table] = $lockColumns;
        }
    }

    $globalCheckin = array_keys(array_filter($lockTables, static fn (array $columns): bool => \in_array('checked_out', $columns, true) && \in_array('checked_out_time', $columns, true)));
    $passedOver = array_diff_key($lockTables, array_flip($globalCheckin));
    $mvc = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory();

    foreach (glob(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/*Model.php') ?: [] as $file) {
        $class = 'Alfa\\Component\\Alfa\\Administrator\\Model\\' . basename($file, '.php');

        if (is_subclass_of($class, AlfaAdminModel::class) && $class::hasCheckin()) {
            $listTables[basename($file, 'Model.php')] = $db->replacePrefix($mvc->createModel(basename($file, 'Model.php'), 'Administrator', ['ignore_request' => true])->getTable()->getTableName());
        }
    }

    ksort($listTables);
    // The tables are listed before any copy exists: a listing never shows a copy.
    $bare = array_map(static fn (string $table): string => substr($table, \strlen($p)), $globalCheckin);
    ProcessSeam::engage($db, ...$bare);
    $unheld = array_values(array_filter($bare, static fn (string $table): bool => !ProcessSeam::holds($table)));
    $otherUser = (int) $api->userId + 1000000;

    foreach ($unheld === [] ? $globalCheckin : [] as $table) {
        $db->setQuery('UPDATE ' . $db->quoteName($table) . " SET checked_out = {$otherUser}, checked_out_time = UTC_TIMESTAMP() LIMIT 1")->execute();

        if ($db->getAffectedRows() > 0) {
            $lockedRows[] = $table;
        }
    }

    $checkinModel = Factory::getApplication()->bootComponent('com_checkin')->getMVCFactory()->createModel('Checkin', 'Administrator', ['ignore_request' => true]);
    $checkinModel->setState('filter.search', '');
    $checkinModel->setState('list.ordering', 'table');
    $checkinModel->setState('list.direction', 'asc');
    $checkinModel->setState('list.start', 0);
    $checkinModel->setState('list.limit', 0);
    $listed = array_values(array_intersect($lockedRows, array_keys((array) $checkinModel->getItems())));
    $releasedCount = $lockedRows === [] ? -1 : (int) $checkinModel->checkin($lockedRows);

    foreach ($lockedRows as $table) {
        if ((int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table) . " WHERE checked_out = {$otherUser}")->loadResult() > 0) {
            $stillLocked[] = $table;
        }
    }

    echo '  note [SP23] Alfa tables with a lock column, ' . \count($lockTables) . ': ' . \count($globalCheckin) . ' covered by Global Check-in, '
        . \count($lockedRows) . ' with a row to lock; passed over (a column missing or named otherwise): '
        . ($passedOver === [] ? 'none' : implode('; ', array_map(static fn (string $table, array $columns): string => $table . ' (' . implode(', ', $columns) . ')', array_keys($passedOver), $passedOver))) . "\n";
} catch (\Throwable $e) {
    check('[SP23] Global Check-in ran in this process\'s copies', $e::class . ': ' . $e->getMessage(), 'no Throwable');
}

check('[SP23] ★ Global Check-in covers Alfa Commerce: every Alfa table with checked_out and checked_out_time, a row of it locked by another user in this process\'s copy, is listed by com_checkin and released by it', [
    $unheld, $lockedRows !== [], $listed === $lockedRows, $releasedCount >= \count($lockedRows), $stillLocked,
], [[], true, true, true, []]);
check('[SP23] ★ every list with a Check-in is on a table Global Check-in covers', array_diff($listTables, $globalCheckin), []);
check('[SP23] no shop row changed: the locks were set and released in this process\'s copies alone', ProcessSeam::untouched(), []);

echo "\nsmall parity rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

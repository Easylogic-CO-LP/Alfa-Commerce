<?php

/**
 * Over REST, a place a customer's address uses is not deleted, and the answer says why; an unused place is.
 *
 * The REST delete of a place runs the places' delete (PlaceModel::delete(), as the back office does), which refuses a
 * place an order or a customer's address uses and names it with how many use it (catalog/places-guard-suite.php). Over
 * REST the refusal is 409 with that sentence as text, and nothing is deleted.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed: two trashed places of the run's own (a place is deleted
 * from the trash only) and a customer's address of the run's own holding one of them in the first place column of the
 * addresses. Everything is removed by id on every exit path, with the places' names in each language and their order
 * rows (alfa_places_tree, which the places' order job writes for every place while it builds a language's order); the
 * lines the API's deletes left in Joomla's action log go with the run's user (ApiCall::close()).
 *
 * THE QUEUE. The singles and jobs the run's requests queued in the shop's queue are the run's, in any state: the
 * shop's runner may run them on the run's rows, and they go with the run's user (ApiCall::close()). The end arm reads
 * that none is left, and a job of the run's user left behind for a moment turns it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [PR1] ★ a DELETE of a place a customer's address uses: 409, the error names the place, and the place and the
 *         address stay
 *   [PR2] ★ a DELETE of an unused place: 204, and the place is gone
 *   [PR3] nothing of the run is left: every table holds exactly the rows it held, read on a second connection, and no
 *         table of the run is left; nor is a line of the run's user in the action log, which the count leaves out; a
 *         line of the run's user left behind for a moment turns it red
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/places-delete-rest-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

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

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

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

echo "Over REST, a place a customer's address uses is not deleted\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
$run = 'PR' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());

// The run's rows, removed by id on every exit path.
$owned = ['places' => [], 'addresses' => [], 'user' => $api->userId];
$teardown = static function () use (&$owned, $db, $p, $since): void {
    $addresses = array_values(array_filter(array_map('intval', $owned['addresses'])));
    $places = array_values(array_filter(array_map('intval', $owned['places'])));

    if ($addresses !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_user_info` WHERE id IN (" . implode(',', $addresses) . ')')->execute();
        $owned['addresses'] = [];
    }

    if ($places === []) {
        return;
    }

    $list = implode(',', $places);
    $db->setQuery("DELETE FROM `{$p}alfa_places` WHERE id IN ({$list})")->execute();

    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_places\\_%'")->loadColumn() as $table) {
        if (preg_match('/^' . preg_quote($p, '/') . 'alfa_places_[a-z]{2,3}_[a-z]{2,3}$/', (string) $table) === 1) {
            $db->setQuery('DELETE FROM ' . $db->quoteName((string) $table) . " WHERE id_place IN ({$list})")->execute();
        }
    }

    // Their order rows: the places' order job writes one a place and language for every place while it builds a
    // language's order (PlaceOrder::rebuild()), so a build the shop owes (a new install's) that runs meanwhile writes the
    // run's places too; the API's delete of a place removes its own.
    $db->setQuery('DELETE FROM ' . $db->quoteName(PlaceOrder::TABLE) . " WHERE id_place IN ({$list})")->execute();
    // What the API's deletes of these places wrote to Joomla's action log as the run's user.
    $db->setQuery(
        "DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND user_id = " . (int) $owned['user']
        . ' AND log_date >= ' . $db->quote($since),
    )->execute();
    $owned['places'] = [];
};
register_shutdown_function($teardown);

/** A trashed country of the run's own: its id and the label a refusal names it by. */
$place = static function (string $label) use ($db, $p, $run, &$owned): array {
    $name = $run . ' place ' . $label;
    $row = (object) ['code2' => 'ZZ', 'code3' => 'ZZZ', 'parent_id' => 0, 'state' => -2, 'currency_id' => 0, 'ordering' => 0];
    $db->insertObject('#__alfa_places', $row, 'id');
    $owned['places'][] = (int) $row->id;

    // Its name in every language table of the places: the refusal names it in the request's language.
    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_places\\_%'")->loadColumn() as $table) {
        if (preg_match('/^' . preg_quote($p, '/') . 'alfa_places_[a-z]{2,3}_[a-z]{2,3}$/', (string) $table) === 1) {
            $named = (object) ['id_place' => (int) $row->id, 'name' => $name];
            $db->insertObject((string) $table, $named);
        }
    }

    return [(int) $row->id, '#' . (int) $row->id . ' ' . $name];
};
$placeExists = static fn (int $id): bool => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_places` WHERE id = {$id}")->loadResult() === 1;

/** A DELETE of one place, as a REST client sends it: the status, the first error and the PHP problems it raised. */
$delete = static function (int $id) use ($api): array {
    $answer = $api->request('DELETE', 'v1/alfa/places/' . $id);

    return ['status' => (int) $answer['status'], 'error' => ApiCall::errorTitle($answer), 'log' => $answer['log']];
};

try {
    $columns = AddressPlaces::columns(db: $db);
    check('[PR0] the addresses have a place column', $columns !== [], true);
    [$used, $usedLabel] = $place('used');
    [$free, ] = $place('free');
    $address = (object) ['id_user' => 0, 'name' => $run . ' customer'];
    $address->{(string) ($columns[0] ?? 'country')} = $used;
    $db->insertObject('#__alfa_user_info', $address, 'id');
    $owned['addresses'][] = (int) $address->id;

    // [PR1]
    $refused = $delete($used);
    check('[PR1] ★ a DELETE of a place a customer\'s address uses answers 409 and names the place',
        [$refused['status'], str_contains($refused['error'], $usedLabel), $refused['log']], [409, true, []]);
    check('[PR1] ★ the place and the address stay',
        [$placeExists($used), (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id = " . (int) $address->id)->loadResult()], [true, 1]);

    // [PR2]
    $deleted = $delete($free);
    check('[PR2] ★ a DELETE of an unused place answers 204, and the place is gone', [$deleted['status'], $deleted['error'], $placeExists($free), $deleted['log']], [204, '', false, []]);
} catch (\Throwable $e) {
    check('[PR0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [PR3]
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId]];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'PR3', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[PR3] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the run's user's lines in the action
// log and the singles and jobs it queued, in any state (ApiCall::close() removes both), and a price context of it,
// which none of its writes makes.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[PR3] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued, in any state, in the shop\'s queue', $runLeft(), []);
check('[PR3] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a line of the run\'s user in the action log, a job the run\'s user queued', [
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], []]);

echo "\nplaces delete rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

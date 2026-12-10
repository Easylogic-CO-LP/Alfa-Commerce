<?php

/**
 * Over REST, a place a customer's address uses is not deleted, and the answer says why; an unused place is.
 *
 * The REST delete of a place runs the places' delete (PlaceModel::delete(), as the back office does), which refuses a
 * place an order or a customer's address uses and names it with how many use it (catalog/places-guard-suite.php). Over
 * REST the refusal is 409 with that sentence as text, and nothing is deleted.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another
 * process reads only what is committed, so the fixtures are committed: two trashed places of the run's own (a place is
 * deleted from the trash only) and a customer's address of the run's own holding one of them in the first place column
 * of the addresses.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the places, the checkout form's fields, the languages, the permissions), the
 * accounts, the addresses and the queue empty; Joomla's other tables empty. Every request's process adopts the run
 * (ApiCallWorker), so its reads and writes are the run's too. The run's drop takes every row the suite and its requests
 * wrote (the places, their names and order rows, the address, the run's user and its token, the action log's lines,
 * the queue's tasks), the one end there is.
 *
 *   [PR1] ★ a DELETE of a place a customer's address uses: 409, the error names the place, and the place and the
 *         address stay
 *   [PR2] ★ a DELETE of an unused place: 204, and the place is gone
 *   [PR3] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under
 *         the shop's prefix, no table was made there, and the media folders hold the files they held; no statement of
 *         the run, in any of its processes, named a table outside its prefix (IsolatedRun::refused())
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';

use Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database (harness IsolatedRun): every table an order reaches under a prefix of its
// own, the configuration with the shop's rows, the rest empty; Joomla's other tables empty. The session's row, if any,
// is the run's own, dropped with its tables.
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zpdrest', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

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
// The census's own connection; the shop's tables are counted on it by the shop's prefix.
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

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'PR' . strtoupper(bin2hex(random_bytes(3)));
// The run's Super User and its token, rows of the run's: every request signs in on the run.
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));

/** A trashed country of the run's own: its id and the label a refusal names it by. */
$place = static function (string $label) use ($db, $p, $run): array {
    $name = $run . ' place ' . $label;
    $row = (object) ['code2' => 'ZZ', 'code3' => 'ZZZ', 'parent_id' => 0, 'state' => -2, 'currency_id' => 0, 'ordering' => 0];
    $db->insertObject('#__alfa_places', $row, 'id');

    // Its name in every language table of the places: the refusal names it in the request's language.
    foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa\\_places\\_%'")->loadColumn() as $table) {
        if (preg_match('/^' . preg_quote($p, '/') . 'alfa_places_[a-z]{2,3}_[a-z]{2,3}$/', (string) $table) === 1) {
            $named = (object) ['id_place' => (int) $row->id, 'name' => $name];
            $db->insertObject((string) $table, $named);
        }
    }

    return [(int) $row->id, '#' . (int) $row->id . ' ' . $name];
};
$placeExists = static fn (int $id): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_places` WHERE id = {$id}")->loadResult() === 1;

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

    // [PR1]
    $refused = $delete($used);
    check('[PR1] ★ a DELETE of a place a customer\'s address uses answers 409 and names the place',
        [$refused['status'], str_contains($refused['error'], $usedLabel), $refused['log']], [409, true, []]);
    check('[PR1] ★ the place and the address stay',
        [$placeExists($used), (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_user_info` WHERE id = " . (int) $address->id)->loadResult()], [true, 1]);

    // [PR2]
    $deleted = $delete($free);
    check('[PR2] ★ a DELETE of an unused place answers 204, and the place is gone', [$deleted['status'], $deleted['error'], $placeExists($free), $deleted['log']], [204, '', false, []]);
} catch (\Throwable $e) {
    check('[PR0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
}

// [PR3]
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'PR3');
check('[PR3] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[PR3] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nplaces delete rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

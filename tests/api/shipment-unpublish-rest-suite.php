<?php

/**
 * Over REST, taking a shipping method out of the published state while products' shipping lists keep no other
 * published method is made at once, and the answer says it.
 *
 * The back office warns before such a change (the list asks for a confirmation, the method's form shows the warning
 * under its status: cart/item-shipments-suite.php [IS9], [IS15]). A REST client has no screen to be warned on: its PATCH
 * is made, and the answer's meta.warnings names how many products cannot be shipped until one of their methods is
 * published again or they are given another, {code: no_published_method, title}. No product's list changes. The list's
 * Unpublish over REST (POST v1/alfa/shipmentmethods/state) runs what the list runs and asks what it asks: such a change
 * waits for its confirmation, force=1, as the list's button sends it again.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed: two published shipping methods of the run's own, offered
 * to no customer (their customers scope names an account that does not exist), and an unpublished product of the run's
 * own limited to one of them. Everything is removed by id on every exit path, with what the shop derives from it: the
 * product's search words, written once the shop's runner ran the work its changes owed (WordIndex::remove()), and its
 * price index rows, which go with it (the index's foreign key); the lines the API's writes left in Joomla's action log
 * go with the run's user (ApiCall::close()).
 *
 * THE QUEUE. The singles and jobs the run's requests queued in the shop's queue are the run's, in any state: the
 * shop's runner may run them on the run's rows, and they go with the run's user (ApiCall::close()). The end arm reads
 * that none is left, and a job of the run's user left behind for a moment turns it red.
 * Every other row made there while the run ran is printed as an ENV line, never counted and never removed
 * (BackgroundTables::others()): nothing proves it the run's.
 *
 *   [UR1] ★ a PATCH unpublishing the only method of a product: 200 at once, no confirmation asked; its answer's
 *         meta.warnings says one product cannot be shipped now; the product's list is unchanged
 *   [UR2] a PATCH publishing it again: 200, no warning
 *   [UR3] a PATCH unpublishing a method no list needs: 200, no warning
 *   [UR5] ★ the Shipping methods list's Unpublish over REST (POST v1/alfa/shipmentmethods/state) asks the confirmation
 *         the list asks: unpublishing the only method of a product answers 409 with the list's sentence and the way to
 *         confirm, nothing changed; sent again with force=1 it is made; Publish of both needs none
 *   [UR4] nothing of the run is left: every table holds exactly the rows it held, read on a second connection, and no
 *         table of the run is left; nor is a line of the run's user in the action log, which the count leaves out; a
 *         search word of the run's product and a line of the run's user, each left behind for a moment, turn it red
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/shipment-unpublish-rest-suite.php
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

use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemShipments;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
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

echo "Over REST, unpublishing a product's only shipping method is made and said\n", str_repeat('=', 70), "\n";

/** Every table's rows but those of the run's own users (BackgroundTables::census()), on the census's own connection. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

// The queue's highest id before the run's first write: every row after it was made while the run ran (BackgroundTables::others()).
$queueOpened = BackgroundTables::opens(db: $oracle);
$before = $census();
$run = 'UR' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());

// The API answers in the site's configured language, as its application loads it: the expected sentence is read there.
$apiLanguage = $container->get(LanguageFactoryInterface::class)->createLanguage((string) $app->get('language'), false);
$apiLanguage->load('com_alfa', JPATH_ADMINISTRATOR);
$leavesOne = sprintf($apiLanguage->_('COM_ALFA_SHIPMENT_UNPUBLISH_LEAVES_NONE_1'), 1);

/** The shipping methods' language tables that hold their names. */
$nameTables = array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$p}alfa_shipments\\_%'")->loadColumn() ?: [], static function (string $table) use ($db): bool {
    if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
        return false;
    }

    $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

    return \in_array('id_shipment', $columns, true) && \in_array('name', $columns, true);
}));

// The run's rows, removed by id on every exit path.
$owned = ['methods' => [], 'item' => 0, 'user' => $api->userId];
// The run's product, kept after the teardown for [UR4].
$runItem = 0;
$teardown = static function () use (&$owned, $db, $p, $nameTables, $since): void {
    $methods = array_values(array_filter(array_map('intval', $owned['methods'])));

    if ((int) $owned['item'] > 0) {
        $db->setQuery("DELETE FROM `{$p}alfa_items_shipments` WHERE item_id = " . (int) $owned['item'])->execute();
        $db->setQuery("DELETE FROM `{$p}alfa_items` WHERE id = " . (int) $owned['item'])->execute();
        // Its search words, written from its changes once the shop's runner ran their work (build 78: two left behind):
        // the product is gone, and nothing owes them again.
        WordIndex::remove(itemIds: [(int) $owned['item']]);
        $owned['item'] = 0;
    }

    if ($methods === []) {
        return;
    }

    $list = implode(',', $methods);

    foreach (['alfa_shipment_categories', 'alfa_shipment_excluded_categories', 'alfa_shipment_manufacturers', 'alfa_shipment_places',
        'alfa_shipment_usergroups', 'alfa_shipment_users', 'alfa_shipment_taxes'] as $table) {
        $db->setQuery("DELETE FROM `{$p}{$table}` WHERE shipment_id IN ({$list})")->execute();
    }

    foreach ($nameTables as $table) {
        $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_shipment IN ({$list})")->execute();
    }

    $db->setQuery("DELETE FROM `{$p}alfa_media` WHERE origin = 'shipment' AND item_id IN ({$list})")->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_shipments` WHERE id IN ({$list})")->execute();
    // What the API's saves of these methods wrote to Joomla's action log as the run's user.
    $db->setQuery(
        "DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN ({$list}) AND user_id = " . (int) $owned['user']
        . ' AND log_date >= ' . $db->quote($since),
    )->execute();
    $owned['methods'] = [];
};
register_shutdown_function($teardown);

/**
 * A published shipping method of the run's own, offered to no customer: every scope admits all but its customers
 * scope, which names an account that does not exist. Its name in every language table.
 */
$nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}users`")->loadResult();
$carrier = static function (string $label) use ($db, $p, $run, $nameTables, $nobody, &$owned): int {
    $row = (object) [
        'type' => 'standard', 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)', 'params' => '{}', 'price_entry_mode' => 'tax_included',
        'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1,
    ];
    $db->insertObject('#__alfa_shipments', $row, 'id');
    $id = (int) $row->id;
    $owned['methods'][] = $id;

    foreach (['alfa_shipment_categories' => ['category_id', 0], 'alfa_shipment_manufacturers' => ['manufacturer_id', 0],
        'alfa_shipment_places' => ['place_id', 0], 'alfa_shipment_usergroups' => ['usergroup_id', 0], 'alfa_shipment_users' => ['user_id', $nobody]] as $table => [$column, $value]) {
        $db->setQuery("INSERT INTO `{$p}{$table}` (shipment_id, {$column}) VALUES ({$id}, {$value})")->execute();
    }

    foreach ($nameTables as $table) {
        $name = (object) ['id_shipment' => $id, 'name' => $run . ' carrier ' . $label];
        $db->insertObject($table, $name);
    }

    return $id;
};
$stateOf = static fn (int $id): int => (int) $oracle->setQuery("SELECT state FROM `{$p}alfa_shipments` WHERE id = {$id}")->loadResult();

/** A PATCH of one method's state, as a REST client sends it: the status, the answer's warnings and its first error. */
$patch = static function (int $id, int $state) use ($api): array {
    $answer = $api->request('PATCH', 'v1/alfa/shipmentmethods/' . $id, ['state' => $state], raw: true);

    return [
        'status' => (int) $answer['status'],
        'warnings' => (array) ($answer['json']['meta']['warnings'] ?? []),
        'error' => (string) ($answer['json']['errors'][0]['title'] ?? ''),
        'log' => $answer['log'],
    ];
};

try {
    $only = $carrier('only');
    $free = $carrier('free');
    $item = (object) [
        'id_category_default' => 0, 'sku' => $run, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $owned['item'] = $runItem = (int) $item->id;
    ItemShipments::replace(db: $db, itemId: (int) $item->id, combinationId: 0, shipmentIds: [$only]);
    $listOf = static fn (): array => ItemShipments::allowed(ItemShipments::forItems($db, [(int) $item->id])[(int) $item->id] ?? null, null);

    // [UR1]
    $off = $patch($only, 0);
    check('[UR1] ★ a PATCH unpublishing the only method of a product is made at once, no confirmation asked', [$off['status'], $off['error'], $stateOf($only), $off['log']], [200, '', 0, []]);
    check('[UR1] ★ its answer\'s meta.warnings says one product cannot be shipped now', $off['warnings'], [['code' => 'no_published_method', 'title' => $leavesOne]]);
    check('[UR1] ★ the product\'s list is unchanged', $listOf(), [$only]);

    // [UR2]
    $on = $patch($only, 1);
    check('[UR2] a PATCH publishing it again is made and warns of nothing', [$on['status'], $on['error'], $stateOf($only), $on['warnings']], [200, '', 1, []]);

    // [UR3]
    $freeOff = $patch($free, 0);
    check('[UR3] a PATCH unpublishing a method no list needs is made and warns of nothing', [$freeOff['status'], $freeOff['error'], $stateOf($free), $freeOff['warnings']], [200, '', 0, []]);

    // [UR5] The list's Change status, as its Unpublish and its confirmation button send it.
    $listed = static function (array $ids, int $state, bool $force) use ($api): array {
        $answer = $api->request('POST', 'v1/alfa/shipmentmethods/state' . ($force ? '?force=1' : ''), ['cid' => $ids, 'state' => $state], raw: true);

        return [
            'status' => (int) $answer['status'],
            'changed' => $answer['json']['meta']['state']['changed'] ?? null,
            'error' => (string) ($answer['json']['errors'][0]['title'] ?? ''),
            'log' => $answer['log'],
        ];
    };
    $asked = $listed([$only], 0, false);
    check('[UR5] ★ the list\'s Unpublish of a product\'s only method: 409, the list\'s sentence and force=1 to confirm, nothing changed', [
        $asked['status'], str_starts_with($asked['error'], sprintf($apiLanguage->_('COM_ALFA_SHIPMENT_UNPUBLISH_CONFIRM_1'), 1)),
        str_ends_with($asked['error'], $apiLanguage->_('COM_ALFA_SHIPMENT_UNPUBLISH_CONFIRM_REST')), $stateOf($only), $listOf(), $asked['log'],
    ], [409, true, true, 1, [$only], []]);
    $confirmed = $listed([$only], 0, true);
    check('[UR5] ★ sent again with force=1: 200, the method unpublished, the product\'s list unchanged', [$confirmed['status'], $confirmed['error'], $confirmed['changed'], $stateOf($only), $listOf(), $confirmed['log']], [200, '', [$only], 0, [$only], []]);
    $both = $listed([$only, $free], 1, false);
    check('[UR5] the list\'s Publish of both asks no confirmation: 200, both published', [$both['status'], $both['error'], $both['changed'], $stateOf($only), $stateOf($free), $both['log']], [200, '', [$only, $free], 1, 1, []]);
} catch (\Throwable $e) {
    check('[UR0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [UR4]
// The run's ids: what names its rows in the tables the count leaves out (rowsOf()), beside the tasks about a record
// the run made (BackgroundTables::aboutRun()); a row of the queue made meanwhile that neither names is printed as the
// environment (others()), never counted, never removed.
$runIds = ['user_id' => [$api->userId], 'created_by' => [$api->userId]];
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'UR4', others: BackgroundTables::others(db: $oracle, prefix: $p, after: $queueOpened, ids: $runIds));
check('[UR4] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
// What the shop derives from the run's rows in the tables the count leaves out: the run's user's lines in the action
// log and the singles and jobs it queued, in any state (ApiCall::close() removes both), and a price context of it,
// which none of its writes makes.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: $runIds);
check('[UR4] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued, in any state, in the shop\'s queue', $runLeft(), []);
check('[UR4] a row of each kind the run\'s rows give rise to, left behind, turns these checks red: a search word of the run\'s product, a line of the run\'s user in the action log, a job the run\'s user queued', [
    BackgroundTables::planted(db: $db, left: static fn (): array => BackgroundTables::judge(before: $before, after: $census(), prefix: $p)['moved'],
        rows: ['#__alfa_search_words' => ['lang' => 'en_gb', 'word' => strtolower($run), 'item_id' => $runItem]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $db, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], [], []]);

echo "\nshipment unpublish rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

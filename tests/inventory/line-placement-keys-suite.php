<?php

/**
 * AN ORDER LINE'S PLACEMENT RECORD GOES WITH THE LINE, BY THE DATABASE'S OWN KEY.
 *
 * Each order line has a placement record (#__alfa_inventory_line_provenance: whether its stock identity tracked stock
 * when it was placed). The record is removed with its line by the database: its foreign key on the order line
 * deletes it in cascade (fk_provenance_order_item), so a line deleted by any path takes its record with it, and a
 * record for a line that does not exist is refused. No code removes one itself.
 *
 *   [LK1] neither the order model nor the order bridge removes a placement record itself (their code, comments
 *         stripped)
 *   [LK2] ★ deleting an order line (OrderModel::deleteOrderItem()) removes the line and its placement record; the
 *         order's other line and the other orders keep theirs
 *   [LK3] ★ a placement record for an order line that no longer exists is refused by the database's foreign key, and
 *         none is written
 *   [LK4] ★ deleting an order (OrderModel::delete()) removes the order and the placement records of all its lines;
 *         the other orders keep theirs
 *   [LK5] ★ [LK3] is not vacuous: with the key dropped from the run's table, the same record is written
 *   [T1]  every table of the shop holds exactly the rows it held, read on a connection of the census's own under the
 *         shop's prefix, no table was made there, and the media folders hold the files they held; no statement of
 *         the run named a table outside its prefix (IsolatedRun::refused())
 *
 * These were effect-refusal's [E16] until they could run here: that suite works in this process's copies of the
 * tables (ProcessSeam), and a copy carries no foreign key, so neither the cascade nor the refusal could be seen there.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's own definition with its keys,
 * the configuration with the shop's rows, the accounts, the addresses and the orders empty; Joomla's other tables
 * empty. A statement that names a table outside the run's prefix is refused and counted. The tables are dropped when
 * the run ends, the one end there is.
 *
 * Fixtures, all the run's own, in the run's tables: a product that tracks nothing; three orders of it (two of two
 * lines, one of one), each line placed with its record (InventoryFixtures, written to the run's tables, no copies);
 * a cancelling status of the run's own (OwnStatuses), so the order model's reconciliation has nothing to move; the
 * Super User the model acts as (OwnShop).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/line-placement-keys-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\define('_JEXEC', 1);
\define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/DebugMonitorOff.php';
\DebugMonitorOff::apply();

use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnStatuses.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SourceFile.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

// The run, before anything reads the database: every table an order reaches under a prefix of its own, laid from the
// shop's definition with its keys (harness IsolatedRun), the configuration with the shop's rows, the rest empty;
// Joomla's other tables empty. The shop's tables are read once more, on a connection of their own under the site's
// prefix, for [T1].
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zlinekeys', settings: []);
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

echo "An order line's placement record goes with the line, by the database's own key\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();

// The Super User the order model acts as, and the fixtures' operator, in the run's tables.
$runSuperUser = OwnShop::superUser($db, 'line-placement-keys');
$app->loadIdentity(new User($runSuperUser));
$token = bin2hex(random_bytes(4));
// The fixtures write to the run's tables (no copies: on a run they queue no end of their own, the run's drop is it).
$fx = new InventoryFixtures(db: $db, token: $token, superUserId: $runSuperUser);
$cancelling = OwnStatuses::make($db, 'Cancelled ' . $token, ['is_cancelled' => 1]);

$scalar = static fn (string $sql): mixed => $db->setQuery($sql)->loadResult();

/** An order line's placement record as [order, item, combination, tracked], or null when the line has none. */
$placement = static function (int $lineId) use ($db, $p): ?array {
    $row = $db->setQuery("SELECT order_id, item_id, combination_id, tracked FROM `{$p}alfa_inventory_line_provenance` WHERE order_item_id = {$lineId}")->loadObject();

    return $row === null ? null : [(int) $row->order_id, (int) $row->item_id, (int) $row->combination_id, (int) $row->tracked];
};

/** How many placement records the given order lines have. */
$placementCount = static fn (array $lineIds): int => $lineIds === [] ? 0 : (int) $scalar(
    "SELECT COUNT(*) FROM `{$p}alfa_inventory_line_provenance` WHERE order_item_id IN (" . implode(',', array_map('intval', $lineIds)) . ')',
);

/** A record for a line, as the inventory service writes one: the exception the database answered, or null when written. */
$recordFor = static function (int $lineId, int $orderId, int $itemId) use ($db): ?\Throwable {
    $row = (object) [
        'order_item_id' => $lineId, 'order_id' => $orderId, 'item_id' => $itemId, 'combination_id' => 0, 'tracked' => 0,
        'created' => Factory::getDate(time: 'now', tzOffset: 'UTC')->toSql(), 'created_by' => 0,
    ];

    try {
        $db->insertObject('#__alfa_inventory_line_provenance', $row, 'id');
    } catch (\Throwable $e) {
        return $e;
    }

    return null;
};
$refusedByKey = static fn (?\Throwable $e): bool => $e !== null && ((int) $e->getCode() === 1452 || stripos($e->getMessage(), 'foreign key') !== false);

try {
    // [LK1] no code removes a record: the key on its order line does.
    $squash = static fn (string $code): string => (string) preg_replace('/\s+/', '', $code);
    $orderModelCode = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Model/OrderModel.php');
    $bridgeCode = SourceFile::code(JPATH_ADMINISTRATOR . '/components/com_alfa/src/Service/Order/InventoryBridge.php');
    $check('[LK1] neither the order model nor the order bridge removes a placement record itself (comments stripped)', [
        str_contains($squash($orderModelCode), 'forgetPlacement'), str_contains($squash($bridgeCode), 'forgetPlacement'),
        (bool) preg_match('/function\s+forgetPlacement\s*\(/', $bridgeCode),
    ], [false, false, false]);

    // A product that tracks nothing, and orders in a cancellation status: the models' own reconciliation of what
    // remains has nothing to move. Each order names the shop's currency, as a placed order does: the order model edits
    // no order that names none.
    $item = $fx->item(columns: ['manage_stock' => 0]);
    $edited = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1], ['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $removed = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1], ['item_id' => $item, 'combination_id' => null, 'quantity' => 2]]);
    $bystander = $fx->order(lines: [['item_id' => $item, 'combination_id' => null, 'quantity' => 1]]);
    $currency = Currency::getDefault();

    foreach ([$edited['order_id'], $removed['order_id'], $bystander['order_id']] as $orderId) {
        $db->setQuery(
            "UPDATE `{$p}alfa_orders` SET id_order_status = {$cancelling}, id_currency = " . (int) $currency->getId()
            . ', currency_scale = ' . (int) $currency->getDecimalPlaces() . " WHERE id = {$orderId}",
        )->execute();
    }

    [$goneLine, $keptLine] = $edited['line_ids'];
    $bystanderLine = $bystander['line_ids'][0];
    $check('fixture: every line of the three orders has its placement record', $placementCount([...$edited['line_ids'], ...$removed['line_ids'], $bystanderLine]), 5);

    $orderModel = static fn () => $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Order', 'Administrator', ['ignore_request' => true]);

    // [LK2] an order line deleted.
    $app->getMessageQueue(true);
    $lineDeleted = (bool) $orderModel()->deleteOrderItem(id: $goneLine, orderId: $edited['order_id']);
    $app->getMessageQueue(true);
    $check('[LK2] ★ deleteOrderItem removes the line and its placement record; the order\'s other line and the other orders keep theirs', [
        $lineDeleted, (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_order_items` WHERE id = {$goneLine}"), $placement($goneLine), $placement($keptLine),
        $placementCount([...$removed['line_ids'], $bystanderLine]),
    ], [true, 0, null, [$edited['order_id'], $item, 0, 0], 3]);

    // [LK3] a record naming the line just deleted.
    $check('[LK3] ★ a placement record for an order line that no longer exists is refused by the database\'s foreign key, and none is written', [
        $refusedByKey($recordFor($goneLine, $edited['order_id'], $item)), $placement($goneLine),
    ], [true, null]);

    // [LK4] an order deleted, from the trash as every order is.
    $db->setQuery("UPDATE `{$p}alfa_orders` SET state = -2 WHERE id = {$removed['order_id']}")->execute();
    $pks = [$removed['order_id']];
    $orderDeleted = (bool) $orderModel()->delete($pks);
    $app->getMessageQueue(true);
    $check('[LK4] ★ OrderModel::delete removes the order and the placement records of all its lines; the other orders keep theirs', [
        $orderDeleted, (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_orders` WHERE id = {$removed['order_id']}"),
        (int) $scalar("SELECT COUNT(*) FROM `{$p}alfa_inventory_line_provenance` WHERE order_id = {$removed['order_id']}"),
        $placementCount($removed['line_ids']), $placement($keptLine), $placement($bystanderLine),
    ], [true, 0, 0, 0, [$edited['order_id'], $item, 0, 0], [$bystander['order_id'], $item, 0, 0]]);

    // [LK5] the same record with the key dropped from the run's table (its name is the run's, laid from the shop's).
    $create = (string) ($db->setQuery('SHOW CREATE TABLE ' . $db->quoteName('#__alfa_inventory_line_provenance'))->loadRow()[1] ?? '');
    preg_match('/CONSTRAINT `([^`]+)` FOREIGN KEY \(`order_item_id`\) REFERENCES/', $create, $key);

    if (($key[1] ?? '') !== '') {
        $db->setQuery('ALTER TABLE ' . $db->quoteName('#__alfa_inventory_line_provenance') . ' DROP FOREIGN KEY ' . $db->quoteName($key[1]))->execute();
    }

    $check('[LK5] ★ [LK3] is not vacuous: with the key dropped from the run\'s table, the same record is written', [
        ($key[1] ?? '') !== '', $recordFor($goneLine, $edited['order_id'], $item) === null, $placement($goneLine),
    ], [true, true, [$edited['order_id'], $item, 0, 0]]);
} catch (\Throwable $e) {
    $check('the fixtures and the readings', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), 'readings');
}

// [T1]
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[T1] no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nline placement keys: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

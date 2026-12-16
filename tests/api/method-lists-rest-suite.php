<?php

/**
 * Over REST, a shipping or a payment method that products' own lists name is unpublished and deleted as the back
 * office does it: what would leave a product without a method waits for its confirmation, force=1, and what is made is
 * said.
 *
 * The back office warns before such a change (the list asks for a confirmation, the method's form shows the warning
 * under its status: cart/item-shipments-suite.php [IS9], [IS15], cart/item-payments-suite.php [PL6], [PL7]). A REST
 * client has no screen to be warned on: its PATCH is made, and the answer's meta.warnings names how many products
 * cannot be shipped, or paid for, until one of their methods is published again or they are given another,
 * {code: no_published_method, title}. No product's list changes. The list's Change status over REST (POST
 * v1/alfa/shipmentmethods/state, v1/alfa/paymentmethods/state) runs what the list runs and asks what it asks: such a
 * change waits for its confirmation, force=1, as the list's button sends it again. A DELETE of a method a list names
 * beside another waits for force=1 too; one a list names alone is refused whatever is sent. One mechanism serves both
 * kinds (ConfirmsMethodLists, HasProductMethodListsTrait), so every arm runs for each kind, shipping first.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another
 * process reads only what is committed, so the fixtures are committed: per kind, four published methods of the run's
 * own, offered to no customer (their customers scope names an account that does not exist), an unpublished product of
 * the run's own limited to the first, and one limited to the third and the fourth.
 *
 * THE RUN. The suite runs whole on tables of its own (harness IsolatedRun), started before anything reads the
 * database: every table an order reaches under the run's prefix, laid from the shop's definition with its keys, the
 * configuration with the shop's rows (the catalogue, the languages, the permissions), the accounts, the shipping
 * methods and the queue empty; Joomla's other tables empty. Every request's process adopts the run (ApiCallWorker), so
 * what one request writes is there for the next; the run's runner gates are shut, so no request runs the work its
 * writes owe. The run's drop takes every row the suite and its requests wrote (the methods, their scopes and names,
 * the products and their lists, the run's user and its token, the action log's lines, the queue's tasks), the one end
 * there is.
 *
 *   [UR1] ★ a PATCH unpublishing the only method of a product: 200 at once, no confirmation asked; its answer's
 *         meta.warnings says one product cannot be shipped, or paid for, now; the product's list is unchanged
 *   [UR2] a PATCH publishing it again: 200, no warning
 *   [UR3] a PATCH unpublishing a method no list needs: 200, no warning
 *   [UR5] ★ the list's Unpublish over REST (POST .../state) asks the confirmation the list asks: unpublishing the only
 *         method of a product answers 409 with the list's sentence and the way to confirm, nothing changed; sent again
 *         with force=1 it is made; Publish of both needs none
 *   [UR6] ★ a method a product's list names beside another, moved to the trash first by the list's Trash (POST
 *         .../state, -2: a DELETE takes a method from the trash only, as the refusal says, HasApiGuards::
 *         refuseUntrashed()), which asks nothing while the product keeps its other method published: its DELETE
 *         answers 409 with the sentence, the count and the way to confirm, nothing deleted; sent again with force=1 it
 *         answers 204, the method is gone and the product keeps its other method
 *   [UR7] ★ the only method of a product, moved to the trash with force=1 (the product is left with no published
 *         method, so the Trash is confirmed as UR5's Unpublish): its DELETE answers 409 with the count, with force=1 as
 *         without it; the method and the list stay
 *   [UR4] every table of the shop's holds exactly the rows it held, read on a connection of the census's own under
 *         the shop's prefix, no table was made there, and the media folders hold the files they held; no statement of
 *         the run, in any of its processes, named a table outside its prefix (IsolatedRun::refused())
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/method-lists-rest-suite.php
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

use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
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
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zmethlists', settings: []);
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

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "Over REST, a method products' lists name is unpublished and deleted as the back office does it\n", str_repeat('=', 70), "\n";

/** Every table of the shop's and its media files, on the census's own connection under the shop's prefix. */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
$run = 'UR' . strtoupper(bin2hex(random_bytes(3)));
// The run's Super User and its token, rows of the run's: every request signs in on the run.
$api = ApiCall::open($isolated->db, (string) $app->get('secret'));

// The API answers in the site's configured language, as its application loads it: what is expected is read there.
$apiLanguage = $container->get(LanguageFactoryInterface::class)->createLanguage((string) $app->get('language'), false);
$apiLanguage->load('com_alfa', JPATH_ADMINISTRATOR);
/** A sentence of a kind in the API's words: {KIND} in its key is the kind's, a count fills its %d. */
$said = static fn (MethodKind $kind, string $key, int $count = 1): string => sprintf($apiLanguage->_($kind->textKey($key)), $count);

// No customer is offered the run's methods: their customers scope names an account that does not exist.
$nobody = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000000 FROM `{$p}users`")->loadResult();

/** The language tables that hold a kind's names. */
$nameTablesOf = static function (MethodKind $kind) use ($db, $p): array {
    $base = $p . 'alfa_' . $kind->value . 's';

    return array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$base}\\_%'")->loadColumn() ?: [], static function (string $table) use ($db, $kind): bool {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
            return false;
        }

        $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

        return \in_array($kind->languageKey(), $columns, true) && \in_array('name', $columns, true);
    }));
};

/**
 * A published method of a kind of the run's own, offered to no customer: every scope admits all (its 0 row) but its
 * customers scope, which names an account that does not exist. Its name in every language table.
 */
$method = static function (MethodKind $kind, string $label) use ($db, $p, $run, $nameTablesOf, $nobody): int {
    $row = (object) [
        'type' => 'standard', 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)', 'params' => '{}',
        'show_on_product' => 0, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1,
    ];

    if ($kind === MethodKind::Shipment) {
        $row->price_entry_mode = 'tax_included';
    }

    $db->insertObject($kind->methodTable(), $row, 'id');
    $id = (int) $row->id;
    $scopes = ['categories' => ['category_id', 0], 'manufacturers' => ['manufacturer_id', 0], 'places' => ['place_id', 0],
        'usergroups' => ['usergroup_id', 0], 'users' => ['user_id', $nobody]];

    // A payment method's carriers: every one.
    if ($kind === MethodKind::Payment) {
        $scopes['shipments'] = ['shipment_id', 0];
    }

    foreach ($scopes as $scope => [$column, $value]) {
        $db->setQuery("INSERT INTO `{$p}alfa_{$kind->value}_{$scope}` ({$kind->value}_id, {$column}) VALUES ({$id}, {$value})")->execute();
    }

    foreach ($nameTablesOf($kind) as $table) {
        $name = (object) [$kind->languageKey() => $id, 'name' => $run . ' ' . $kind->value . ' ' . $label];
        $db->insertObject($table, $name);
    }

    return $id;
};

/** An unpublished product of the run's own, limited to the methods of a kind given. */
$limited = static function (MethodKind $kind, array $methodIds) use ($db, $run): int {
    $item = (object) [
        'id_category_default' => 0, 'sku' => $run . '-' . $kind->value . '-' . implode('-', $methodIds), 'quantity_min' => 1, 'quantity_step' => 1,
        'manage_stock' => 0, 'low_stock_notify' => 0, 'weight' => 0, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    ItemMethods::replace(db: $db, kind: $kind, itemId: (int) $item->id, combinationId: 0, methodIds: $methodIds);

    return (int) $item->id;
};

/** A method's state and whether it exists, read on the census's connection, which sees what the requests committed. */
$stateOf = static fn (MethodKind $kind, int $id): int => (int) $oracle->setQuery("SELECT state FROM `{$p}alfa_{$kind->value}s` WHERE id = {$id}")->loadResult();
$exists = static fn (MethodKind $kind, int $id): bool => (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$p}alfa_{$kind->value}s` WHERE id = {$id}")->loadResult() === 1;
/** A product's own list of a kind. */
$listOf = static fn (MethodKind $kind, int $itemId): array => ItemMethods::allowed(ItemMethods::forItems($db, $kind, [$itemId])[$itemId] ?? null, null);

/** A request on a kind's methods, as a REST client sends it: the status, the answer's warnings and changes, its first error. */
$send = static function (string $verb, MethodKind $kind, string $path, ?array $body = null) use ($api): array {
    $answer = $api->request($verb, 'v1/alfa/' . $kind->value . 'methods' . $path, $body, raw: true);

    return [
        'status' => (int) $answer['status'],
        'warnings' => (array) ($answer['json']['meta']['warnings'] ?? []),
        'changed' => $answer['json']['meta']['state']['changed'] ?? null,
        'error' => (string) ($answer['json']['errors'][0]['title'] ?? ''),
        'log' => $answer['log'],
    ];
};

foreach ([MethodKind::Shipment, MethodKind::Payment] as $kind) {
    $named = $kind->value . 'methods';
    echo "\nv1/alfa/{$named}\n";

    try {
        $only = $method($kind, 'only');
        $free = $method($kind, 'free');
        $beside = $method($kind, 'beside');
        $other = $method($kind, 'other');
        $onlyItem = $limited($kind, [$only]);
        $bothItem = $limited($kind, [$beside, $other]);

        // [UR1]
        $off = $send('PATCH', $kind, '/' . $only, ['state' => 0]);
        $check("[UR1] ★ {$named}: a PATCH unpublishing the only method of a product is made at once, no confirmation asked", [$off['status'], $off['error'], $stateOf($kind, $only), $off['log']], [200, '', 0, []]);
        $check("[UR1] ★ {$named}: its answer's meta.warnings says one product is left with no published method", $off['warnings'], [['code' => 'no_published_method', 'title' => $said($kind, 'COM_ALFA_{KIND}_UNPUBLISH_LEAVES_NONE_1')]]);
        $check("[UR1] ★ {$named}: the product's list is unchanged", $listOf($kind, $onlyItem), [$only]);

        // [UR2]
        $on = $send('PATCH', $kind, '/' . $only, ['state' => 1]);
        $check("[UR2] {$named}: a PATCH publishing it again is made and warns of nothing", [$on['status'], $on['error'], $stateOf($kind, $only), $on['warnings']], [200, '', 1, []]);

        // [UR3]
        $freeOff = $send('PATCH', $kind, '/' . $free, ['state' => 0]);
        $check("[UR3] {$named}: a PATCH unpublishing a method no list needs is made and warns of nothing", [$freeOff['status'], $freeOff['error'], $stateOf($kind, $free), $freeOff['warnings']], [200, '', 0, []]);

        // [UR5] The list's Change status, as its Unpublish and its confirmation button send it.
        $asked = $send('POST', $kind, '/state', ['cid' => [$only], 'state' => 0]);
        $check("[UR5] ★ {$named}: the list's Unpublish of a product's only method: 409, the list's sentence and force=1 to confirm, nothing changed", [
            $asked['status'], str_starts_with($asked['error'], $said($kind, 'COM_ALFA_{KIND}_UNPUBLISH_CONFIRM_1')),
            str_ends_with($asked['error'], $said($kind, 'COM_ALFA_{KIND}_UNPUBLISH_CONFIRM_REST')), $stateOf($kind, $only), $listOf($kind, $onlyItem), $asked['log'],
        ], [409, true, true, 1, [$only], []]);
        $confirmed = $send('POST', $kind, '/state?force=1', ['cid' => [$only], 'state' => 0]);
        $check("[UR5] ★ {$named}: sent again with force=1: 200, the method unpublished, the product's list unchanged", [$confirmed['status'], $confirmed['error'], $confirmed['changed'], $stateOf($kind, $only), $listOf($kind, $onlyItem), $confirmed['log']], [200, '', [$only], 0, [$only], []]);
        $both = $send('POST', $kind, '/state', ['cid' => [$only, $free], 'state' => 1]);
        $check("[UR5] {$named}: the list's Publish of both asks no confirmation: 200, both published", [$both['status'], $both['error'], $both['changed'], $stateOf($kind, $only), $stateOf($kind, $free), $both['log']], [200, '', [$only, $free], 1, 1, []]);

        // [UR6] A DELETE takes a method from the trash only: it goes there first by the list's Trash, as the refusal
        // says. The product keeps its other method published, so the Trash asks nothing.
        $trashed = $send('POST', $kind, '/state', ['cid' => [$beside], 'state' => -2]);
        $check("[UR6] {$named}: the list's Trash of a method a list names beside another is made at once: 200, the method in the trash", [
            $trashed['status'], $trashed['error'], $trashed['changed'], $stateOf($kind, $beside), $listOf($kind, $bothItem), $trashed['log'],
        ], [200, '', [$beside], -2, [$beside, $other], []]);
        $waiting = $send('DELETE', $kind, '/' . $beside);
        $check("[UR6] ★ {$named}: a DELETE of a method a list names beside another: 409, the sentence with the count and force=1 to confirm, nothing deleted", [
            $waiting['status'], $waiting['error'], $exists($kind, $beside), $listOf($kind, $bothItem), $waiting['log'],
        ], [409, $said($kind, 'COM_ALFA_{KIND}_DELETE_CONFIRM_1') . ' ' . $said($kind, 'COM_ALFA_{KIND}_DELETE_CONFIRM_REST'), true, [$beside, $other], []]);
        $deleted = $send('DELETE', $kind, '/' . $beside . '?force=1');
        $check("[UR6] ★ {$named}: sent again with force=1: 204, the method is gone and the product keeps its other method", [
            $deleted['status'], $deleted['error'], $exists($kind, $beside), $listOf($kind, $bothItem), $deleted['log'],
        ], [204, '', false, [$other], []]);

        // [UR7] The only method of a product goes to the trash too: the product is left with no published method, so
        // the Trash is confirmed, as UR5's Unpublish.
        $trashedOnly = $send('POST', $kind, '/state?force=1', ['cid' => [$only], 'state' => -2]);
        $check("[UR7] {$named}: the list's Trash of the only method of a product, confirmed: 200, the method in the trash, the list unchanged", [
            $trashedOnly['status'], $trashedOnly['error'], $trashedOnly['changed'], $stateOf($kind, $only), $listOf($kind, $onlyItem), $trashedOnly['log'],
        ], [200, '', [$only], -2, [$only], []]);
        $refusedOnly = $send('DELETE', $kind, '/' . $only . '?force=1');
        $check("[UR7] ★ {$named}: a DELETE of the only method of a product is refused with force=1 as without it: 409 with the count; the method and the list stay", [
            $refusedOnly['status'], $refusedOnly['error'], $exists($kind, $only), $listOf($kind, $onlyItem), $refusedOnly['log'],
        ], [409, $said($kind, 'COM_ALFA_{KIND}_DELETE_ONLY_METHOD_1'), true, [$only], []]);
    } catch (\Throwable $e) {
        $check("[UR0] {$named}: the run reached its arms", \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
    }
}

// [UR4]
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'UR4');
$check('[UR4] every table of the shop\'s holds exactly the rows it held (' . \count($before) . ' read on a connection of the census\'s own, by the shop\'s prefix), no table was made there, and the media folders hold the files they held' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('[UR4] no statement of the run, in any of its processes, named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);

echo "\nmethod lists rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

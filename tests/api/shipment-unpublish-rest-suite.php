<?php

/**
 * Over REST, taking a shipping method out of the published state while products' shipping lists keep no other
 * published method is made at once, and the answer says it.
 *
 * The back office warns before such a change (the list asks for a confirmation, the method's form shows the warning
 * under its status: cart/item-shipments-suite.php [IS9], [IS15]). A REST client has no screen to be warned on: its PATCH
 * is made, and the answer's meta.warnings names how many products cannot be shipped until one of their methods is
 * published again or they are given another, {code: no_published_method, title}. No product's list changes.
 *
 * WHAT IT DRIVES. The real REST controller of the resource (ShipmentmethodsController, its model, core
 * ApiController::edit() with its PATCH merge of the stored row), in the real API application, as a Super User; only
 * the rendering of the answer is stubbed: the probe keeps the warnings the answer would carry (stateWarnings()). Every
 * request runs inside one transaction that is rolled back.
 *
 *   [UR1] ★ a PATCH that unpublishes the only method of a product is made at once, no confirmation asked; its answer's
 *         warnings say one product cannot be shipped now; the product's list is unchanged
 *   [UR2] a PATCH that publishes it again is made and warns of nothing
 *   [UR3] a PATCH that unpublishes a method no list needs is made and warns of nothing
 *   [UR4] the rollback left no row of the run, and no transaction open
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/shipment-unpublish-rest-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);

// The API application's own base, as api/index.php sets it.
define('JPATH_BASE', \dirname(__DIR__, 5) . '/api');

$_SERVER['HTTP_HOST']      = 'localhost';
$_SERVER['REQUEST_URI']    = '/api/index.php/v1/alfa/shipmentmethods';
$_SERVER['SCRIPT_NAME']    = '/api/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemShipments;
use Alfa\Component\Alfa\Api\Controller\ShipmentmethodsController;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\ApiMVCFactory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(ApiApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
(function (): void {
    $this->initialiseApp();
})->call($app);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
Form::addFormPath(JPATH_ADMINISTRATOR . '/components/com_alfa/forms');

// What Joomla's component dispatch defines for a request of com_alfa in the API application.
\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_API . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

// Declared once the extension namespace map exists: its parent autoloads from it.
/** The shipping methods controller, the rendering of its answer stubbed: it keeps the warnings the answer would carry. */
final class UnpublishRestProbeController extends ShipmentmethodsController
{
    /** @var string */
    protected $name = 'shipmentmethods';

    /** @var list<array{code: string, title: string}> */
    public array $answered = [];

    public function displayItem($id = null)
    {
        $this->answered = $this->stateWarnings();

        return $this;
    }
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;

/**
 * One assertion, reported with both sides when it disagrees.
 *
 * @param string $what What is being asserted.
 * @param mixed  $got  What happened.
 * @param mixed  $want What had to happen.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n";
    echo '    got  ', json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    echo '    want ', json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "Over REST, unpublishing a product's only shipping method is made and said\n", str_repeat('=', 70), "\n\n";

$superId = 0;

foreach ($db->setQuery("SELECT id FROM `{$p}users` WHERE block = 0 ORDER BY id ASC")->loadColumn() ?: [] as $candidate) {
    if (Access::check((int) $candidate, 'core.admin')) {
        $superId = (int) $candidate;

        break;
    }
}

if ($superId <= 0) {
    $check('[UR0] this install can host the suite (a Super User)', $superId, 'positive');
    echo "\nshipment unpublish rest: {$pass} passed, {$fail} failed\n";

    exit(1);
}

$app->loadIdentity($container->get(UserFactoryInterface::class)->loadUserById($superId));

$factory = new ApiMVCFactory('Alfa\\Component\\Alfa');
$factory->setFormFactory($container->get(FormFactoryInterface::class));
$factory->setDispatcher($container->get(DispatcherInterface::class));
$factory->setDatabase($db);

$run = 'UR' . strtoupper(bin2hex(random_bytes(3)));

/** The method's name in every content language. */
$names = static function (string $name): array {
    $out = ['name' => $name];

    foreach (MultilingualHelper::getLanguageTags() as $tag) {
        $out['name_' . $tag] = $name;
    }

    return $out;
};

/**
 * One PATCH through the resource's real controller, on the application's own input: the error it raised (empty when
 * none) and the warnings its answer would carry.
 */
$patch = static function (int $id, array $body) use ($factory, $app): array {
    $_SERVER['REQUEST_METHOD'] = 'PATCH';
    $input = $app->getInput();

    foreach (['data', 'id', 'jform', 'model'] as $key) {
        $input->set($key, null);
    }

    $input->post->set('jform', null);
    $input->server->set('REQUEST_METHOD', 'PATCH');
    $input->set('data', $body);
    $input->set('id', $id);
    $controller = new UnpublishRestProbeController([], $factory, $app, $input);

    try {
        $controller->execute('edit');
        $error = '';
    } catch (\Throwable $e) {
        $error = \get_class($e) . ': ' . $e->getMessage();
    } finally {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $input->server->set('REQUEST_METHOD', 'GET');
    }

    return ['error' => $error, 'warnings' => $controller->answered];
};

/** The shipping methods' language tables that hold their names. */
$nameTables = array_values(array_filter($db->setQuery("SHOW TABLES LIKE '{$p}alfa_shipments\\_%'")->loadColumn() ?: [], static function (string $table) use ($db): bool {
    if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
        return false;
    }

    $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn() ?: [];

    return \in_array('id_shipment', $columns, true) && \in_array('name', $columns, true);
}));

/** A published shipping method of the run's own, admitted to everyone (the wildcard row on each scope), with its names. */
$carrier = static function (string $label) use ($db, $p, $run, $nameTables): int {
    $row = (object) [
        'type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}', 'price_entry_mode' => 'tax_included',
        'show_on_product' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1,
    ];
    $db->insertObject('#__alfa_shipments', $row, 'id');
    $id = (int) $row->id;

    foreach (['alfa_shipment_categories' => 'category_id', 'alfa_shipment_manufacturers' => 'manufacturer_id',
        'alfa_shipment_users' => 'user_id', 'alfa_shipment_places' => 'place_id', 'alfa_shipment_usergroups' => 'usergroup_id'] as $table => $column) {
        $db->setQuery("INSERT INTO `{$p}{$table}` (shipment_id, {$column}) VALUES ({$id}, 0)")->execute();
    }

    foreach ($nameTables as $table) {
        $name = (object) ['id_shipment' => $id, 'name' => $run . ' carrier ' . $label];
        $db->insertObject($table, $name);
    }

    return $id;
};
$stateOf = static fn (int $id): int => (int) $db->setQuery("SELECT state FROM `{$p}alfa_shipments` WHERE id = {$id}")->loadResult();

$db->transactionStart(false);

try {
    $only = $carrier('only');
    $free = $carrier('free');
    $item = (object) [
        'id_category_default' => 0, 'sku' => $run, 'quantity_min' => 1, 'quantity_step' => 1, 'manage_stock' => 0,
        'low_stock_notify' => 0, 'weight' => 0, 'is_virtual' => 0, 'state' => 0, 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $db->insertObject('#__alfa_items', $item, 'id');
    $itemId = (int) $item->id;
    ItemShipments::replace(db: $db, itemId: $itemId, combinationId: 0, shipmentIds: [$only]);
    $listOf = static fn (): array => ItemShipments::allowed(ItemShipments::forItems($db, [$itemId])[$itemId] ?? null, null);

    // [UR1]
    $off = $patch($only, $names($run . ' carrier only') + ['state' => 0]);
    $check('[UR1] ★ a PATCH unpublishing the only method of a product is made at once, no confirmation asked', [$off['error'], $stateOf($only)], ['', 0]);
    $check('[UR1] ★ its answer\'s warnings say one product cannot be shipped now', $off['warnings'],
        [['code' => 'no_published_method', 'title' => Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_LEAVES_NONE', 1)]]);
    $check('[UR1] ★ the product\'s list is unchanged', $listOf(), [$only]);

    // [UR2]
    $on = $patch($only, $names($run . ' carrier only') + ['state' => 1]);
    $check('[UR2] a PATCH publishing it again is made and warns of nothing', [$on['error'], $stateOf($only), $on['warnings']], ['', 1, []]);

    // [UR3]
    $freeOff = $patch($free, $names($run . ' carrier free') + ['state' => 0]);
    $check('[UR3] a PATCH unpublishing a method no list needs is made and warns of nothing', [$freeOff['error'], $stateOf($free), $freeOff['warnings']], ['', 0, []]);
} finally {
    $db->transactionRollback(false);
}

// [UR4]
$check('[UR4] the rollback left no row of the run, and no transaction open', [
    (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items` WHERE sku = " . $db->quote($run))->loadResult(),
    array_sum(array_map(static fn (string $table): int => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table) . ' WHERE name LIKE ' . $db->quote($run . '%'))->loadResult(), $nameTables)),
    TransactionState::isOpen($db),
], [0, 0, false]);

echo "\nshipment unpublish rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

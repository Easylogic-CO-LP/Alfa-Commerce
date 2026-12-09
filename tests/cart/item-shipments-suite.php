<?php

/**
 * A CART IS OFFERED THE SHIPPING METHODS EVERY LINE ALLOWS.
 *
 * A product names the shipping methods it ships with on its item screen (every method, or the chosen ones), a variant
 * its own in its window (as the product, every method, or the chosen ones); both live in #__alfa_items_shipments and
 * are read by ItemShipments. The method list (AlfaHelper::getFilteredMethods(), through each cart line's scope) offers
 * a shipping method only when every line allows it; the checkout names the products that keep a method off
 * (CartMethods::shipmentRefusals()) and, when the lists leave nothing at all, the products that restrict them
 * (CartMethods::shipmentNotSharedNotice()). The storefront, the REST cart and the order builder read the same list.
 *
 *   [IS1] ★ a product that ships with carrier A only: a cart of it is offered A and not B, and no sentence about the
 *         lists is shown.
 *   [IS2] ★ with a product that ships with every method beside it: still A and not B, and B's refusal names the
 *         restricted product alone.
 *   [IS3] ★ with a product that ships with B only beside it: nothing is offered, each carrier's refusal names the
 *         product that keeps it off, and the empty list's sentence names both products.
 *   [IS4] ★ the reader: a variant with rows of its own ships with them, one with the wildcard row with every method,
 *         one with no row as its product; the product's page scope (one line, its own list) lists A and not B.
 *   [IS5] ★ a shipping method no list names is deleted, alone and with another in one delete.
 *   [IS6] ★ a method a product allows beside another is not deleted until the delete is confirmed; confirmed, it is
 *         deleted, its row leaves the product's list and the product keeps its other method.
 *   [IS7] ★ a method that is the only one a product, or a variant, allows is refused whatever is confirmed, with the
 *         count; the method and the lists stay, and the product is still limited.
 *   [IS8] ★ a delete of several methods is judged as a whole: two methods that are each other's only alternative on
 *         a product are each confirmable alone and refused together.
 *   [IS9] ★ unpublishing the only method of products is warned of before it is made: nothing changes until it is
 *         confirmed, the operator is told how many products it would leave with no published method, with the link
 *         to exactly them and the button that sends the same change again, confirmed (archive and trash alike, each
 *         with its own button); confirmed, it is done, changes no list and says nothing after; their cart is offered
 *         nothing and names them; the Products list's filter lists exactly them; published again at once, the cart
 *         is offered the method with no list changed. Unpublishing several methods is judged as a whole too.
 *   [IS10] ★ a confirmed delete that leaves a product with only unpublished methods on its list is done, and says so.
 *   [IS11] ★ a method an order names is not deleted: the order keeps naming it and the method stays.
 *   [IS12] ★ the REST resource's model refuses the same deletes with the sentence and the count the API answers 409
 *         with, and takes the confirmation from force.
 *   [IS13] ★ "only these" with no method chosen is refused by the forms' rule and by the writer; a list is never
 *         written naming a method that does not exist; an unpublished method is offered to the form, marked.
 *   [IS14] the Products list's filters: limited to a method, limited to methods alone.
 *   [IS15] ★ the method's form says it before the save: under its status, shown while another status is chosen,
 *         how many products the change would leave with no published method, with the link to them; a method no list
 *         needs has no such note. Its save is refused when the form did not show the warning (the products came to
 *         name the method since), and done when it did, saying nothing after; the count it left is kept for the REST
 *         answer (tests/api/shipment-unpublish-rest-suite.php drives the REST side).
 *   [IS16] ★ a parcel added to an order after its placement is judged by the lists as the cart was: each line's
 *         list is its variant's own, else its product's (ItemShipments::ofOrderLines()); a parcel by a method a line's
 *         list leaves out is refused, naming the method and the line, and nothing is written; a line whose list takes
 *         the method, or that has no list, is not refused for it.
 *   [IS17] ★ a shipping plugin giving its own parcel lines (ShipmentsPlugin::assignShipmentItems()) is judged as an
 *         operator's parcel is: lines a list leaves out, or in a category the method does not deliver, are refused
 *         with the sentence an operator's parcel is refused with, naming the method and the line, and the parcel keeps
 *         what it held; lines whose lists and categories take the method are given to it.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection,
 *         but those the shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: two published carriers of this run's own, admitted to everyone (the wildcard row on each scope), three
 * published, priced products in no category that do not track stock, one product with three variant rows, two carts of this run's
 * own and, for [IS17], a category of this run, a carrier that does not deliver it and a product in it, all written
 * inside the fixture transaction and rolled back. Nothing survives the run and no shop stock is read or moved. The
 * first two carriers are made before the first question about methods: the method set is read once per process. The
 * carts are opened as an operator placement, which keeps the scoped list without asking the carriers for a price (the
 * lists are the question here, not a quote).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/item-shipments-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemShipments;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderCreator;
use Alfa\Component\Alfa\Administrator\Service\Order\ShipmentLedger;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/DelayedRuns.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/background/OrderTasks.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

// The method forms and their layouts ask the application for its template; a suite runs from the site docroot, where
// the administrator's template is out of reach, so an installed template is pinned, as the other suites do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$app->loadDocument();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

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
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
}

echo "A cart is offered the shipping methods every line allows\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

/** A product's name in the request's language, as a cart line and a sentence name it. */
$nameOf = static fn (int $itemId): string => (string) MultilingualHelper::getTranslatedValue(
    id:                $itemId,
    tableName:         '#__alfa_items',
    primaryColumnName: 'id_item',
    field:             'name',
);

$before = $census();
// When the run began: a committed parcel owes the shop's reconciliation check a delayed run that no id of the run names.
// The fixture transaction rolls the parcels back with what they owed; what a run that stops before its rollback
// committed is withdrawn from then (DelayedRuns).
$since = DelayedRuns::since(db: $db);
// The run's orders, for the census: the fixture transaction rolls them back with the tasks they owed.
$runOrders = [];
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'IS' . $run);
// Registered after the fixtures' own teardown, so at shutdown it runs after it, outside any transaction.
register_shutdown_function(static fn () => DelayedRuns::withdraw(db: $db, since: $since));
$fx->begin();

try {
    $currency = (int) Currency::getDefault()->getId();

    // A published carrier of this run's own, admitted to everyone: every scope a method has must admit the cart, and a
    // scope with no row admits nobody, so each gets its wildcard row. Its name lives only in the per-language tables
    // and the method list joins them.
    $carrier = static function (string $label) use ($db, $p, $run): int {
        $row = (object) [
            'type' => 'standard', 'color' => '', 'bg_color' => '', 'params' => '{}',
            'show_on_product' => 1, 'ordering' => 0, 'created_by' => 0, 'modified_by' => 0, 'state' => 1,
        ];
        $db->insertObject('#__alfa_shipments', $row, 'id');
        $id = (int) $row->id;

        foreach (['alfa_shipment_categories' => 'category_id', 'alfa_shipment_manufacturers' => 'manufacturer_id',
            'alfa_shipment_users' => 'user_id', 'alfa_shipment_places' => 'place_id', 'alfa_shipment_usergroups' => 'usergroup_id'] as $table => $column) {
            $db->setQuery("INSERT INTO `{$p}{$table}` (shipment_id, {$column}) VALUES ({$id}, 0)")->execute();
        }

        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}alfa_shipments\\_%'")->loadColumn() as $table) {
            if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (\in_array('id_shipment', $columns, true) && \in_array('name', $columns, true)) {
                $name = (object) ['id_shipment' => $id, 'name' => 'ALFA IS carrier ' . $label . ' ' . $run];
                $db->insertObject($table, $name);
            }
        }

        return $id;
    };

    $a = $carrier('A');
    $b = $carrier('B');
    check('fixture: two carriers of this run were made', $a > 0 && $b > 0 && $a !== $b, true);

    // A published, priced product that does not track stock, on sale now. In no category: the harness's own is
    // unpublished, and a product all of whose categories are unpublished is hidden (Products of an unpublished
    // category), its cart line unavailable.
    $product = static function () use ($fx): int {
        $itemId = $fx->item(columns: [
            'state' => 1, 'manage_stock' => 0, 'is_virtual' => 0, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
            'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
            'id_category_default' => 0,
        ]);
        $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

        return $itemId;
    };

    $onlyA = $product();
    $onlyB = $product();
    $any = $product();
    ItemShipments::replace(db: $db, itemId: $onlyA, combinationId: 0, shipmentIds: [$a]);
    ItemShipments::replace(db: $db, itemId: $onlyB, combinationId: 0, shipmentIds: [$b]);

    // The operator placement keeps the scoped list without asking the carriers for a price.
    $operatorId = (int) $db->setQuery(
        "SELECT m.user_id FROM `{$p}user_usergroup_map` m"
        . " INNER JOIN `{$p}usergroups` g ON g.id = m.group_id AND g.title = 'Super Users'"
        . " INNER JOIN `{$p}users` u ON u.id = m.user_id AND u.block = 0"
        . ' ORDER BY m.user_id LIMIT 1',
    )->loadResult();
    check('fixture: an operator to open the carts as', $operatorId > 0, true);

    $cartOf = static function (array $itemIds) use ($db, $currency): int {
        $row = (object) [
            'id_payment' => 0, 'id_shipment' => 0,
            'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => $currency, 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $row, 'id');

        foreach ($itemIds as $itemId) {
            $line = (object) ['id_cart' => (int) $row->id, 'id_item' => $itemId, 'id_combination' => null, 'quantity' => 1];
            $db->insertObject('#__alfa_cart_items', $line, 'id');
        }

        return (int) $row->id;
    };

    $methodsOf = static function (array $itemIds) use ($cartOf, $operatorId): array {
        $opened = CartInternals::open($cartOf($itemIds), CartSubject::operator(new User(0), new User($operatorId)));
        $methods = $opened->computation->methods();

        return [
            'offered' => array_map('intval', array_keys($methods->shipments())),
            'refusals' => $methods->shipmentRefusals(),
            'notice' => $methods->shipmentNotSharedNotice(),
        ];
    };

    // [IS1]
    $one = $methodsOf([$onlyA]);
    check('[IS1] ★ a product shipping with A only: its cart is offered A', \in_array($a, $one['offered'], true), true);
    check('[IS1] ★ and not B', \in_array($b, $one['offered'], true), false);
    check('[IS1] no sentence about the lists while something is offered', $one['notice'], '');

    // [IS2]
    $two = $methodsOf([$onlyA, $any]);
    check('[IS2] ★ with a product shipping with every method beside it: A is offered', \in_array($a, $two['offered'], true), true);
    check('[IS2] ★ and B is not', \in_array($b, $two['offered'], true), false);
    check('[IS2] ★ B\'s refusal names the restricted product', str_contains((string) ($two['refusals'][$b] ?? ''), $nameOf($onlyA)), true);
    check('[IS2] and not the one that ships with everything', str_contains((string) ($two['refusals'][$b] ?? ''), $nameOf($any)), false);
    check('[IS2] A, offered, has no refusal', isset($two['refusals'][$a]), false);

    // [IS3]
    $three = $methodsOf([$onlyA, $onlyB]);
    check('[IS3] ★ two products sharing no method: nothing is offered', $three['offered'], []);
    check('[IS3] ★ A\'s refusal names the product that ships with B only', str_contains((string) ($three['refusals'][$a] ?? ''), $nameOf($onlyB)), true);
    check('[IS3] ★ B\'s refusal names the product that ships with A only', str_contains((string) ($three['refusals'][$b] ?? ''), $nameOf($onlyA)), true);
    check('[IS3] ★ the empty list\'s sentence names both products',
        $three['notice'] !== '' && str_contains($three['notice'], $nameOf($onlyA)) && str_contains($three['notice'], $nameOf($onlyB)), true);

    // [IS4] the reader, on rows of a product with variants
    $variants = $product();
    $own = $fx->combination(itemId: $variants, columns: []);
    $every = $fx->combination(itemId: $variants, columns: []);
    $asProduct = $fx->combination(itemId: $variants, columns: []);
    ItemShipments::replace(db: $db, itemId: $variants, combinationId: 0, shipmentIds: [$a]);
    ItemShipments::replace(db: $db, itemId: $variants, combinationId: $own, shipmentIds: [$b]);
    ItemShipments::replace(db: $db, itemId: $variants, combinationId: $every, shipmentIds: [ItemShipments::EVERY_METHOD]);
    $scope = ItemShipments::forItems($db, [$variants])[$variants] ?? null;
    check('[IS4] ★ the product ships with its own list', ItemShipments::allowed($scope, null), [$a]);
    check('[IS4] ★ a variant with rows of its own ships with them', ItemShipments::allowed($scope, $own), [$b]);
    check('[IS4] ★ a variant with the wildcard row ships with every method', ItemShipments::allowed($scope, $every), []);
    check('[IS4] ★ a variant with no row ships as its product', ItemShipments::allowed($scope, $asProduct), [$a]);

    $page = array_map('intval', array_keys(AlfaHelper::getFilteredMethods(
        categories:    [],
        manufacturers: [],
        usergroups:    [1],
        userId:        0,
        baseTable:     'shipment',
        lines:         [['categories' => [], 'manufacturers' => [], 'shipments' => ItemShipments::allowed($scope, null)]],
    )));
    check('[IS4] ★ the product page\'s scope lists A', \in_array($a, $page, true), true);
    check('[IS4] ★ and not B', \in_array($b, $page, true), false);

    // The deletes and the state changes below go through the models, as the lists, the forms and the REST resource
    // send them. Every carrier made from here on is made after the method set was read, which only the cart reads;
    // where a cart is asked again, the set is read again.
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $app->loadIdentity(new User($operatorId));
    $app->getMessageQueue(true);

    $forgetMethodSet = static function (): void {
        (new \ReflectionProperty(AlfaHelper::class, 'loaded'))->setValue(null, []);
    };
    $exists = static fn (int $id): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_shipments` WHERE id = {$id}")->loadResult() === 1;
    $rowsOf = static fn (int $shipmentId): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_shipments` WHERE shipment_id = {$shipmentId}")->loadResult();
    $listOf = static fn (int $itemId, ?int $combinationId = null): array => ItemShipments::allowed(ItemShipments::forItems($db, [$itemId])[$itemId] ?? null, $combinationId);

    /** A delete through a model: whether it was done, the refusal's sentence as the REST answer carries it, and what the operator was told. */
    $delete = static function (array $ids, bool $confirmed = false, string $name = 'Shipment', string $side = 'Administrator') use ($app, $factory): array {
        $model = $factory->createModel($name, $side, ['ignore_request' => true]);
        $model->setState('delete.confirmed', $confirmed);
        $pks = $ids;
        $done = (bool) $model->delete($pks);
        $error = $model->getError(null, false);

        return [
            'done' => $done,
            'refusal' => $error instanceof DeleteRefusedException ? $error->plain : (\is_string($error) ? $error : ''),
            'told' => array_column($app->getMessageQueue(true), 'message'),
        ];
    };

    /**
     * A change of state through the model, as the list sends it, confirmed or not: whether it was done, the model's
     * error and what the operator was told.
     */
    $setState = static function (array $ids, int $state, bool $confirmed = false) use ($app, $factory): array {
        $model = $factory->createModel('Shipment', 'Administrator', ['ignore_request' => true]);
        $model->setState('unpublish.confirmed', $confirmed);
        $pks = $ids;
        $done = (bool) $model->publish($pks, $state);
        $error = $model->getError(null, false);

        return ['done' => $done, 'error' => \is_string($error) ? $error : '', 'told' => array_column($app->getMessageQueue(true), 'message')];
    };
    $stateOf = static fn (int $id): int => (int) $db->setQuery("SELECT state FROM `{$p}alfa_shipments` WHERE id = {$id}")->loadResult();

    /** Whether the operator was told a sentence: the message starts with it, the link to the products follows. */
    $toldOf = static function (array $told, string $sentence): bool {
        foreach ($told as $message) {
            if (str_starts_with((string) $message, $sentence)) {
                return true;
            }
        }

        return false;
    };

    /** The Products list filtered by shipping list, every state: the product ids, ascending. */
    $listed = static function (array $ids, string $list) use ($factory): array {
        try {
            $model = $factory->createModel('Items', 'Administrator', ['ignore_request' => true]);
            $model->setState('filter.state', '*');
            $model->setState('filter.shipment', $ids);
            $model->setState('filter.shipment_list', $list);
            $model->setState('list.ordering', 'a.id');
            $model->setState('list.direction', 'ASC');
            $model->setState('list.start', 0);
            $model->setState('list.limit', 0);

            return array_map(static fn (object $row): int => (int) $row->id, $model->getItems() ?: []);
        } catch (\Throwable $e) {
            return ['error' => \get_class($e) . ': ' . $e->getMessage()];
        }
    };
    $sorted = static function (array $ids): array {
        sort($ids);

        return $ids;
    };

    $confirmHint = ' ' . Text::_('COM_ALFA_SHIPMENT_DELETE_CONFIRM_REST');

    try {
        // [IS5] methods no list names.
        $c = $carrier('C');
        $h = $carrier('H');
        $i = $carrier('I');
        $unused = $delete([$c]);
        check('[IS5] ★ a method no list names is deleted without a confirmation', [$unused['done'], $unused['refusal'], $exists($c)], [true, '', false]);
        $unusedTwo = $delete([$h, $i]);
        check('[IS5] ★ two such methods are deleted in one delete', [$unusedTwo['done'], $exists($h), $exists($i)], [true, false, false]);

        // [IS6] one of several.
        $d = $carrier('D');
        $e = $carrier('E');
        $both = $product();
        ItemShipments::replace(db: $db, itemId: $both, combinationId: 0, shipmentIds: [$d, $e]);
        $asked = $delete([$d]);
        check('[IS6] ★ a method a product allows beside another is not deleted unconfirmed', [$asked['done'], $exists($d), $rowsOf($d)], [false, true, 1]);
        check('[IS6] ★ the refusal says one product names it and how to confirm', $asked['refusal'], Text::plural('COM_ALFA_SHIPMENT_DELETE_CONFIRM', 1) . $confirmHint);
        check('[IS6] the Products list limited to the method lists that product', $listed([$d], ItemShipments::LIST_ANY), [$both]);
        $confirmed = $delete([$d], true);
        check('[IS6] ★ confirmed, it is deleted and leaves the list', [$confirmed['done'], $exists($d), $rowsOf($d)], [true, false, 0]);
        check('[IS6] ★ the product keeps its other method', $listOf($both), [$e]);

        // [IS7] the only method of a product, and of a variant.
        $refused = $delete([$e], true);
        check('[IS7] ★ the only method a product allows is not deleted, confirmed or not', [$refused['done'], $exists($e), $rowsOf($e)], [false, true, 1]);
        check('[IS7] ★ the refusal says one product would lose its restriction', $refused['refusal'], Text::plural('COM_ALFA_SHIPMENT_DELETE_ONLY_METHOD', 1));
        check('[IS7] ★ the product is still limited to it', $listOf($both), [$e]);
        $refusedTwo = $delete([$b], true);
        check('[IS7] ★ the only method of a product and of another product\'s variant is refused for both products',
            [$refusedTwo['done'], $refusedTwo['refusal'], $exists($b)], [false, Text::plural('COM_ALFA_SHIPMENT_DELETE_ONLY_METHOD', 2), true]);
        check('[IS7] ★ the product\'s list and the variant\'s list stand', [$listOf($onlyB), $listOf($variants, $own)], [[$b], [$b]]);
        check('[IS14] the Products list limited to that method alone lists the two products', $listed([$b], ItemShipments::LIST_ONLY), $sorted([$onlyB, $variants]));

        // [IS8] the whole selection is judged.
        $f = $carrier('F');
        $g = $carrier('G');
        $pair = $product();
        ItemShipments::replace(db: $db, itemId: $pair, combinationId: 0, shipmentIds: [$f, $g]);
        $alone = $delete([$f]);
        check('[IS8] ★ one of the two alone waits for a confirmation', [$alone['done'], $alone['refusal']], [false, Text::plural('COM_ALFA_SHIPMENT_DELETE_CONFIRM', 1) . $confirmHint]);
        $together = $delete([$f, $g], true);
        check('[IS8] ★ the two together are refused: they would leave the product no method', [$together['done'], $together['refusal']], [false, Text::plural('COM_ALFA_SHIPMENT_DELETE_ONLY_METHOD', 1)]);
        check('[IS8] ★ both methods and the list stand', [$exists($f), $exists($g), $listOf($pair)], [true, true, [$f, $g]]);
        check('[IS14] the Products list limited to the two alone lists the product; to one of them alone, nothing', [$listed([$f, $g], ItemShipments::LIST_ONLY), $listed([$f], ItemShipments::LIST_ONLY)], [[$pair], []]);

        // [IS9] unpublishing the only method of two products (the product that ships with A only, and the product
        // with variants, whose own list is A), then publishing it again.
        $warning = htmlspecialchars(Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_CONFIRM', 2), ENT_QUOTES, 'UTF-8');
        $asked = $setState([$a], 0);
        check('[IS9] ★ unpublishing the only method of two products waits for a confirmation: nothing is changed', [$asked['done'], $stateOf($a)], [false, 1]);
        check('[IS9] ★ the operator is warned before, with how many products, and the model says why', [$toldOf($asked['told'], $warning), $asked['error']],
            [true, Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_CONFIRM', 2)]);
        $button = implode("\n", $asked['told']);
        check('[IS9] ★ the warning carries the button that sends the same change again, confirmed, for the method chosen',
            [str_contains($button, 'name="task" value="shipments.unpublish"'), str_contains($button, 'name="confirm" value="1"'), str_contains($button, 'name="cid[]" value="' . $a . '"')],
            [true, true, true]);
        check('[IS9] ★ the Products list it links to lists exactly those two products, before the change', $listed([$a], ItemShipments::LIST_LEAVING), $sorted([$onlyA, $variants]));
        $archive = $setState([$a], 2);
        $trash = $setState([$a], -2);
        check('[IS9] archiving or trashing it waits for the same confirmation, each with its own button',
            [$archive['done'], str_contains(implode("\n", $archive['told']), 'value="shipments.archive"'), $trash['done'], str_contains(implode("\n", $trash['told']), 'value="shipments.trash"'), $stateOf($a)],
            [false, true, false, true, 1]);
        $off = $setState([$a], 0, true);
        check('[IS9] ★ confirmed, unpublishing the only method of two products is done', [$off['done'], $stateOf($a)], [true, 0]);
        check('[IS9] ★ and nothing is said after it: the warning came before', [$toldOf($off['told'], $warning), $toldOf($off['told'], Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_LEAVES_NONE', 2))], [false, false]);
        check('[IS9] ★ no list changed', [$listOf($onlyA), $listOf($variants)], [[$a], [$a]]);
        check('[IS9] ★ the Products list of the method\'s products with no published method lists exactly them', $listed([$a], ItemShipments::LIST_NONE), $sorted([$onlyA, $variants]));
        $forgetMethodSet();
        $stranded = $methodsOf([$onlyA, $any]);
        check('[IS9] ★ a cart of such a product beside one that ships with everything is offered nothing', $stranded['offered'], []);
        check('[IS9] ★ and the empty list\'s sentence names the limited product', str_contains($stranded['notice'], $nameOf($onlyA)), true);
        $offered = ItemShipments::listed($db, [$a, $b]);
        check('[IS13] ★ the unpublished method of a list is offered to its form, marked by the one rule of the pickers; the published one plainly',
            [(string) ($offered[$a]->name ?? ''), (string) ($offered[$b]->name ?? '')],
            [RecordPickerPolicy::label(text: 'ALFA IS carrier A ' . $run, reason: RecordPickerPolicy::UNPUBLISHED), 'ALFA IS carrier B ' . $run]);
        $on = $setState([$a], 1);
        check('[IS9] ★ published again at once, nothing is said and no list changed', [$on['done'], $toldOf($on['told'], $warning), $listOf($onlyA)], [true, false, [$a]]);
        $forgetMethodSet();
        $back = $methodsOf([$onlyA, $any]);
        check('[IS9] ★ and the same cart is offered the method again', \in_array($a, $back['offered'], true), true);

        $oneOff = $setState([$f], 0);
        check('[IS9] unpublishing one of a product\'s two methods is done at once and warns of nothing',
            [$oneOff['done'], $toldOf($oneOff['told'], htmlspecialchars(Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_CONFIRM', 1), ENT_QUOTES, 'UTF-8'))], [true, false]);
        $setState([$f], 1);
        $bothAsked = $setState([$f, $g], 0);
        check('[IS9] ★ unpublishing the two together waits: they would leave the product with none', [$bothAsked['done'], $bothAsked['error'], $stateOf($f), $stateOf($g)],
            [false, Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_CONFIRM', 1), 1, 1]);
        $bothOff = $setState([$f, $g], 0, true);
        check('[IS9] ★ confirmed, both are unpublished', [$bothOff['done'], $stateOf($f), $stateOf($g)], [true, 0, 0]);

        // [IS15] the method's form, before the save: the only method of two products, and a method no list names.
        $formOf = static function (int $id) use ($factory): array {
            $model = $factory->createModel('Shipment', 'Administrator', ['ignore_request' => true]);
            $model->setState('shipment.id', $id);
            $form = $model->getForm([], true);

            return [
                'note' => $form && $form->getField('unpublish_warning') !== false,
                'text' => $form ? (string) $form->getFieldAttribute('unpublish_warning', 'description') : '',
                'showon' => $form ? (string) $form->getFieldAttribute('unpublish_warning', 'showon') : '',
                'warned' => $form ? (int) $form->getValue('unpublish_warned') : -1,
            ];
        };
        $formA = $formOf($a);
        $formWarning = htmlspecialchars(Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_WARNING', 2), ENT_QUOTES, 'UTF-8');
        check('[IS15] ★ the form of the only method of two products warns under its status, while another status is chosen, and posts back that it did',
            [$formA['note'], str_starts_with($formA['text'], $formWarning), str_contains($formA['text'], '<a '), $formA['showon'], $formA['warned']],
            [true, true, true, 'state!:1', 2]);
        $free = $carrier('K');
        $formFree = $formOf($free);
        check('[IS15] the form of a method no list needs has no such note', [$formFree['note'], $formFree['warned']], [false, 0]);

        /** The method's form saved with a status, as the form posts it, and whether the form showed the warning. */
        $saveForm = static function (int $id, int $state, int $warned) use ($factory, $app, $run): array {
            $model = $factory->createModel('Shipment', 'Administrator', ['ignore_request' => true]);
            $form = $model->getForm([], false);
            $post = ['id' => $id, 'type' => 'standard', 'state' => $state, 'color' => 'rgba(0, 0, 0, 1)', 'bg_color' => 'rgba(214, 214, 214, 1)',
                'show_on_product' => 1, 'price_entry_mode' => 'tax_included', 'unpublish_warned' => $warned];

            foreach (MultilingualHelper::getLanguageTags() as $tag) {
                $post['name_' . $tag] = 'ALFA IS carrier A ' . $run;
            }

            $valid = $form ? $model->validate($form, $post) : false;
            $saved = \is_array($valid) && $model->save($valid);
            $error = $model->getError(null, false);

            return [
                'saved' => $saved, 'error' => \is_string($error) ? $error : '', 'left' => $model->leftWithoutPublished(),
                'told' => array_column($app->getMessageQueue(true), 'message'),
            ];
        };
        $unwarned = $saveForm($a, 0, 0);
        check('[IS15] ★ a save from a form that did not show the warning is not made: the form comes back to show it', [$unwarned['saved'], $unwarned['error'], $stateOf($a)],
            [false, Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_SAVE_FIRST', 2), 1]);
        $warnedSave = $saveForm($a, 0, 2);
        check('[IS15] ★ from a form that showed it, the save is made and says nothing after; the count it left is kept for the REST answer',
            [$warnedSave['saved'], $stateOf($a), $toldOf($warnedSave['told'], Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_LEAVES_NONE', 2)), $warnedSave['left'], $listOf($onlyA)],
            [true, 0, false, 2, [$a]]);
        $setState([$a], 1);

        // [IS10] F published again, G still unpublished: the confirmed delete of F leaves the product limited to G alone.
        $setState([$f], 1);
        $last = $delete([$f], true);
        check('[IS10] ★ the confirmed delete is done and the product keeps its unpublished method', [$last['done'], $exists($f), $listOf($pair)], [true, false, [$g]]);
        check('[IS10] ★ the operator is told one product is left without an available method', $toldOf($last['told'], Text::plural('COM_ALFA_SHIPMENT_DELETE_LEAVES_NONE', 1)), true);
        check('[IS10] the Products list of products with no published method lists it', \in_array($pair, $listed([], ItemShipments::LIST_NONE), true), true);

        // [IS11] a method an order names.
        $o = $carrier('O');
        $historical = null;

        try {
            $order = OrderCreator::create(draft: [
                'id_user' => 0, 'customer_name' => 'Item shipments suite', 'customer_email' => 'test@easylogic.gr', 'customer_is_guest' => 1,
                'id_order_status' => (int) OrderStatusHelper::getInitialId(), 'id_address_delivery' => 0, 'id_address_invoice' => 0,
                'source' => 'backend', 'created_by' => $operatorId, 'actor_name' => 'Item shipments suite', 'allow_empty' => true, 'lines' => [],
            ], manageTransaction: false);
            $orderId = $runOrders[] = (int) $order->orderId;
            $db->setQuery("UPDATE `{$p}alfa_orders` SET id_shipment_method = {$o} WHERE id = {$orderId}")->execute();
            $kept = $delete([$o], true);
            $historical = [
                $kept['done'],
                $kept['refusal'] === Text::sprintf('COM_ALFA_SHIPMENT_DELETE_HAS_ORDERS', $o, 1, 0),
                $exists($o),
                (int) $db->setQuery("SELECT id_shipment_method FROM `{$p}alfa_orders` WHERE id = {$orderId}")->loadResult() === $o,
            ];
        } catch (\Throwable $e) {
            $historical = \get_class($e) . ': ' . $e->getMessage();
        }

        check('[IS11] ★ a method an order names is not deleted, the refusal counts the order, the method stays and the order still names it', $historical, [false, true, true, true]);

        // [IS12] the REST resource's model: the refusals the API answers 409 with, and its confirmation.
        $restOnly = $delete([$e], false, 'Shipmentmethod', 'Api');
        check('[IS12] ★ the REST model refuses the only method of a product with the count', [$restOnly['done'], $restOnly['refusal'], $exists($e)], [false, Text::plural('COM_ALFA_SHIPMENT_DELETE_ONLY_METHOD', 1), true]);
        $j = $carrier('J');
        ItemShipments::replace(db: $db, itemId: $both, combinationId: 0, shipmentIds: [$e, $j]);
        $restAsk = $delete([$j], false, 'Shipmentmethod', 'Api');
        check('[IS12] ★ and asks for force on a method a product allows beside another', [$restAsk['done'], $restAsk['refusal']], [false, Text::plural('COM_ALFA_SHIPMENT_DELETE_CONFIRM', 1) . $confirmHint]);
        $restForced = $delete([$j], true, 'Shipmentmethod', 'Api');
        check('[IS12] ★ forced, it is deleted and the product keeps the other', [$restForced['done'], $exists($j), $listOf($both)], [true, false, [$e]]);
        $apiController = (string) file_get_contents(JPATH_ROOT . '/api/components/com_alfa/src/Controller/ShipmentmethodsController.php');
        check('[IS12] the REST controller hands the model force as the confirmation', str_contains($apiController, "setState('delete.confirmed', RequestScalar::bool(\$this->input, 'force'))"), true);
        $guards = (string) file_get_contents(JPATH_ROOT . '/api/components/com_alfa/src/Controller/HasApiGuards.php');
        check('[IS12] and a refused delete is answered 409 with the sentence', str_contains($guards, 'throw new Save($refusal->plain, 409);'), true);

        // [IS13] the rule of the forms and of the writer.
        check('[IS13] ★ "only these" with no method chosen is refused, with methods or as "all methods" it is not',
            [ItemShipments::choiceRefusal($db, ItemShipments::ONLY, [], []), ItemShipments::choiceRefusal($db, ItemShipments::ONLY, [$e], []), ItemShipments::choiceRefusal($db, ItemShipments::ALL, [], [])],
            [Text::_('COM_ALFA_ITEM_SHIPMENTS_ONLY_NEEDS_METHOD'), null, null]);
        $threw = static function (callable $call): bool {
            try {
                $call();
            } catch (\RuntimeException) {
                return true;
            }

            return false;
        };
        check('[IS13] ★ the writer refuses it too, for a product and for a variant',
            [$threw(static fn () => ItemShipments::posted(ItemShipments::ONLY, [], false)), $threw(static fn () => ItemShipments::posted(ItemShipments::ONLY, ['0', ''], true))], [true, true]);
        $missing = (int) $db->setQuery("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_shipments`")->loadResult();
        check('[IS13] ★ a list is not written naming a method that does not exist, and the list stays as it was',
            [$threw(static fn () => ItemShipments::replace(db: $db, itemId: $both, combinationId: 0, shipmentIds: [$missing])), $listOf($both)], [true, [$e]]);

        // [IS16] a parcel added after the placement: an order of this run with a line of each kind, written as rows.
        $parcels = ['error' => null];

        try {
            $placed = OrderCreator::create(draft: [
                'id_user' => 0, 'customer_name' => 'Item shipments suite', 'customer_email' => 'test@easylogic.gr', 'customer_is_guest' => 1,
                'id_order_status' => (int) OrderStatusHelper::getInitialId(), 'id_address_delivery' => 0, 'id_address_invoice' => 0,
                'source' => 'admin', 'created_by' => $operatorId, 'actor_name' => 'Item shipments suite', 'allow_empty' => true, 'lines' => [],
            ], manageTransaction: false);
            $parcelOrder = $runOrders[] = (int) $placed->orderId;
            $line = static function (int $itemId, ?int $combinationId, string $name) use ($db, $parcelOrder): int {
                $row = (object) ['id_item' => $itemId, 'id_order' => $parcelOrder, 'id_combination' => $combinationId, 'id_shipment_method' => 0, 'name' => $name, 'quantity' => 1];
                $db->insertObject('#__alfa_order_items', $row, 'id');

                return (int) $row->id;
            };
            $lineA = $line($onlyA, null, 'IS line A ' . $run);
            $lineAny = $line($any, null, 'IS line any ' . $run);
            $lineOwn = $line($variants, $own, 'IS line own ' . $run);
            $lineAsProduct = $line($variants, $asProduct, 'IS line as product ' . $run);
            $lineEvery = $line($variants, $every, 'IS line every ' . $run);
            $parcels['lists'] = array_map(static fn (array $one): array => $one['shipments'], ItemShipments::ofOrderLines(db: $db, orderId: $parcelOrder, orderLineIds: [$lineA, $lineAny, $lineOwn, $lineAsProduct, $lineEvery]));
            $parcels['other order'] = ItemShipments::ofOrderLines(db: $db, orderId: $parcelOrder + 1000000, orderLineIds: [$lineA]);

            $methodName = static fn (int $id): string => (string) (new \ReflectionMethod(ShipmentLedger::class, 'resolveMethodName'))->invoke(null, 'Shipment', $id);
            $refusal = static fn (int $method, string $names): string => htmlspecialchars(Text::sprintf('COM_ALFA_SHIPMENT_ITEM_REFUSED', $methodName($method), $names), ENT_QUOTES, 'UTF-8');
            $listSentence = htmlspecialchars(explode('%2$s', Text::_('COM_ALFA_SHIPMENT_ITEM_REFUSED'))[1] ?? '', ENT_QUOTES, 'UTF-8');
            /** A parcel of some lines by a method, as a carrier writes one: what came back, what the operator was told, whether a list refused it. */
            $parcel = static function (int $method, array $lines) use ($app, $parcelOrder, $listSentence): array {
                $app->getMessageQueue(true);
                $written = ShipmentLedger::create(['id_order' => $parcelOrder, 'id_shipment_method' => $method, 'status' => ShipmentLedger::STATUS_PENDING, 'items' => array_fill_keys($lines, 1)]);
                $told = array_column($app->getMessageQueue(true), 'message');

                return [
                    'written' => $written !== false,
                    'told' => $told,
                    'byList' => array_values(array_filter($told, static fn (string $message): bool => $listSentence !== '' && str_contains($message, $listSentence))) !== [],
                ];
            };
            $parcels['refused'] = [$parcel($b, [$lineA]), $parcel($a, [$lineOwn]), $parcel($b, [$lineAsProduct, $lineAny])];
            $parcels['sentences'] = [$refusal($b, 'IS line A ' . $run), $refusal($a, 'IS line own ' . $run), $refusal($b, 'IS line as product ' . $run)];
            $parcels['rows'] = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_order_shipments` WHERE id_order = {$parcelOrder}")->loadResult();
            $parcels['taken'] = [$parcel($a, [$lineA, $lineAsProduct]), $parcel($b, [$lineOwn, $lineAny, $lineEvery])];
        } catch (\Throwable $thrown) {
            $parcels['error'] = \get_class($thrown) . ': ' . $thrown->getMessage() . ' @ ' . basename($thrown->getFile()) . ':' . $thrown->getLine();
        }

        if ($parcels['error'] !== null) {
            check('[IS16] the parcels of an order after its placement are judged', $parcels['error'], null);
        } else {
            check('[IS16] ★ the lines\' lists: the product\'s own, the variant\'s own before its product\'s, the wildcard and none as every method',
                $parcels['lists'], [$lineA => [$a], $lineAny => [], $lineOwn => [$b], $lineAsProduct => [$a], $lineEvery => []]);
            check('[IS16] a line of another order is none', $parcels['other order'], []);
            check('[IS16] ★ a parcel by a method a line\'s list leaves out is refused, naming the method and the line: the product\'s own list, the variant\'s own, the variant as its product',
                [
                    [$parcels['refused'][0]['written'], \in_array($parcels['sentences'][0], $parcels['refused'][0]['told'], true)],
                    [$parcels['refused'][1]['written'], \in_array($parcels['sentences'][1], $parcels['refused'][1]['told'], true)],
                    [$parcels['refused'][2]['written'], \in_array($parcels['sentences'][2], $parcels['refused'][2]['told'], true)],
                ],
                [[false, true], [false, true], [false, true]]);
            check('[IS16] ★ nothing of a refused parcel is written', $parcels['rows'], 0);
            check('[IS16] ★ a parcel whose lines\' lists take its method, or that have none, is not refused for them',
                [$parcels['taken'][0]['byList'], $parcels['taken'][1]['byList']], [false, false]);
        }

        // [IS17] a shipping plugin giving lines to its own parcels, on lines of the same order no parcel holds yet: a
        // carrier that does not deliver a category of this run beside B, and a product in that category.
        $given = ['error' => $parcels['error'] === null ? null : 'the order of [IS16] was not made'];

        try {
            if ($given['error'] === null) {
                // The shipping plugin base with nothing of a carrier but its element: the carriers' type, so their
                // parcels are its own.
                $shippingPlugin = new class (['name' => 'standard', 'type' => 'alfa-shipments', 'params' => '{}']) extends ShipmentsPlugin {
                    public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
                    {
                    }

                    public function onCartView($event): void
                    {
                    }

                    public function onItemView($event): void
                    {
                    }

                    public function give(int $shipmentId, int $orderId, array $itemIds): bool
                    {
                        return $this->assignShipmentItems($shipmentId, $orderId, $itemIds);
                    }
                };

                $category = (object) ['parent_id' => 0, 'state' => 1, 'modified' => gmdate('Y-m-d H:i:s')];
                $db->insertObject('#__alfa_categories', $category, 'id');
                $c = $carrier('C');
                $db->setQuery("INSERT INTO `{$p}alfa_shipment_excluded_categories` (shipment_id, category_id) VALUES ({$c}, " . (int) $category->id . ')')->execute();
                $inCategory = $product();
                $db->setQuery("INSERT INTO `{$p}alfa_items_categories` (item_id, category_id) VALUES ({$inCategory}, " . (int) $category->id . ')')->execute();

                $giveA = $line($onlyA, null, 'IS give A ' . $run);
                $giveOwn = $line($variants, $own, 'IS give own ' . $run);
                $giveAny = $line($any, null, 'IS give any ' . $run);
                $giveEvery = $line($variants, $every, 'IS give every ' . $run);
                $giveCategory = $line($inCategory, null, 'IS give category ' . $run);
                $parcelB = (int) ShipmentLedger::create(['id_order' => $parcelOrder, 'id_shipment_method' => $b, 'status' => ShipmentLedger::STATUS_PENDING]);
                $parcelC = (int) ShipmentLedger::create(['id_order' => $parcelOrder, 'id_shipment_method' => $c, 'status' => ShipmentLedger::STATUS_PENDING]);
                $app->getMessageQueue(true);

                /** The plugin gives its parcel lines: what came back, what the operator was told, the lines it holds after. */
                $give = static function (int $parcelId, array $lines) use ($app, $shippingPlugin, $parcelOrder): array {
                    $done = $shippingPlugin->give($parcelId, $parcelOrder, $lines);
                    $holds = array_keys(ShipmentLedger::getItemQuantities($parcelId));
                    sort($holds);

                    return ['done' => $done, 'told' => array_column($app->getMessageQueue(true), 'message'), 'holds' => $holds];
                };
                $categorySentence = htmlspecialchars(Text::sprintf('COM_ALFA_SHIPMENT_CATEGORY_REFUSED', $methodName($c), 'IS give category ' . $run), ENT_QUOTES, 'UTF-8');

                $given['parcels'] = [$parcelB > 0, $parcelC > 0];
                $given['taken'] = [$give($parcelB, [$giveOwn, $giveAny]), $give($parcelC, [$giveEvery])];
                $given['byList'] = $give($parcelB, [$giveOwn, $giveAny, $giveA]);
                $given['byCategory'] = $give($parcelC, [$giveEvery, $giveCategory]);
                $given['sentences'] = [$refusal($b, 'IS give A ' . $run), $categorySentence];
                // An operator's parcel of the same line by the same method: the sentence the plugin's call was refused with.
                $given['operator'] = $parcel($c, [$giveCategory]);
                $given['expected'] = [[$giveOwn, $giveAny], [$giveEvery]];
                sort($given['expected'][0]);
            }
        } catch (\Throwable $thrown) {
            $given['error'] = \get_class($thrown) . ': ' . $thrown->getMessage() . ' @ ' . basename($thrown->getFile()) . ':' . $thrown->getLine();
        }

        if ($given['error'] !== null) {
            check('[IS17] a shipping plugin\'s lines are judged', $given['error'], null);
        } else {
            check('[IS17] fixture: a parcel of each carrier, made by an operator with no lines', $given['parcels'], [true, true]);
            check('[IS17] ★ lines whose lists and categories take the method are given to the plugin\'s parcel',
                [
                    [$given['taken'][0]['done'], $given['taken'][0]['holds']],
                    [$given['taken'][1]['done'], $given['taken'][1]['holds']],
                ],
                [[true, $given['expected'][0]], [true, $given['expected'][1]]]);
            check('[IS17] ★ a line its list leaves out refuses the call with the sentence naming the method and the line; the parcel keeps what it held',
                [$given['byList']['done'], \in_array($given['sentences'][0], $given['byList']['told'], true), $given['byList']['holds']],
                [false, true, $given['expected'][0]]);
            check('[IS17] ★ a line in a category the method does not deliver refuses the call with the categories\' sentence; the parcel keeps what it held',
                [$given['byCategory']['done'], \in_array($given['sentences'][1], $given['byCategory']['told'], true), $given['byCategory']['holds']],
                [false, true, $given['expected'][1]]);
            check('[IS17] ★ an operator\'s parcel of that line by that method is refused with the same sentence',
                [$given['operator']['written'], \in_array($given['sentences'][1], $given['operator']['told'], true)],
                [false, true]);
        }
    } finally {
        $app->getMessageQueue(true);
        $app->loadIdentity(new User(0));
        $forgetMethodSet();
    }
} finally {
    $fx->rollback();
    // The delayed runs of the shop's checks that the run's committed writes owed and that have not started.
    DelayedRuns::withdraw(db: $db, since: $since);
}

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);
check('[T1] no task of the run\'s orders is left, in any state', OrderTasks::left(db: $db, orderIds: $runOrders), []);
check('[T1] no delayed run of the shop\'s checks that the run\'s writes owed is left', DelayedRuns::left(db: $db, since: $since), []);

echo "\nitem shipments: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

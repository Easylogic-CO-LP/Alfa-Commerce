<?php

/**
 * A CART IS OFFERED THE PAYMENT METHODS EVERY LINE ALLOWS.
 *
 * A product names the payment methods it is paid with on its item screen (every method, or the chosen ones), a variant
 * its own in its window (as the product, every method, or the chosen ones); both live in #__alfa_items_payments and are
 * read by ItemMethods, the one base of the shipping lists (MethodKind::Payment): the same rows, the same meaning of 0,
 * the same calls. The method list (AlfaHelper::getFilteredMethods(), through each cart line's scope) offers a payment
 * method only when every line allows it; the checkout names the products that keep a method off
 * (CartMethods::refusals()) and, when the lists leave nothing at all, the products that restrict them
 * (CartMethods::notSharedNotice()). The payment method's model warns of what its unpublish and its delete would do to
 * the lists, as the shipping method's does (HasProductMethodListsTrait).
 *
 *   [PL1] ★ a product paid with method A only: a cart of it is offered A and not B, and no sentence about the lists.
 *   [PL2] ★ with a product paid with every method beside it: still A and not B, and B's refusal names the restricted
 *         product alone.
 *   [PL3] ★ with a product paid with B only beside it: nothing is offered, each method's refusal names the product that
 *         keeps it off, and the empty list's sentence names both products.
 *   [PL4] ★ the reader and a variant's row: a variant with rows of its own is paid with them, one with the wildcard row
 *         (0) with every method, one with no row as its product; a cart of the variant with rows of its own is offered
 *         its method and not its product's.
 *   [PL5] ★ a virtual product's own list limits its cart too: the payment lists are not the shipping lists, which a
 *         product that ships nothing has no use for.
 *   [PL6] ★ unpublishing the only method of a product is warned of before it is made: nothing changes until it is
 *         confirmed, with the count; the Products list's filter lists exactly that product; confirmed, it is done and
 *         changes no list, and the product cannot be bought: its cart must name a payment method and none serves it
 *         (Unavailable), the checkout says why under its payment section, naming the product, and placement's payment
 *         check refuses it. The method's form says it under its status before the save.
 *   [PL7] ★ the method's delete: refused when a list names it alone, whatever is confirmed; waiting for its
 *         confirmation when a list names it beside another; confirmed, deleted, its row leaves the list and the product
 *         keeps its other method.
 *   [PL8] ★ the deletes of a product and of a variant take their rows of both kinds with them.
 *   [PL9] ★ PL3's cart as the storefront reads it, for a guest: it must name a payment method and none serves it
 *         (Unavailable, never NotApplicable); the checkout shows its payment section, the plain sentence first and then
 *         the products' sentence naming both, nothing about the shipping method; placement's payment check refuses it
 *         with no method named, naming the products.
 *   [PL10] ★ a shop whose published payment methods all serve other categories: the same, the checkout naming the
 *          method and the product it cannot pay for, and placement's refusal too.
 *   [PL11] ★ a shop whose published payment methods are all only for a customer group the guest is not in: the same,
 *          with the plain sentences, for no product is the reason.
 *   [PL12] ★ a payment method chosen before the cart came to hold a product not paid with it is dropped, and the
 *          notice names it, not its number.
 *   [PL13] ★ a guest's first look, no address given yet, in a shop whose payment methods and shipping methods are all
 *          limited to a place: both lists ask for the delivery country, by the one rule (CartMethods::needs()), and
 *          neither says that no method is available.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean: no row of the shop's
 *         changed and nothing was written outside this process's copies (InventoryFixtures::end()).
 *
 * Fixtures: the methods' tables in this process's copies, the shop's methods unpublished there, with a payment and a
 * shipping method of the kit's own (OwnMethods); published payment methods of this run's own, admitted to everyone (the
 * 0 row of each scope); published, priced products in no category that do not track stock, a product with three variant
 * rows and carts of this run's own; for PL10 and PL11 the payment methods taken out of the published state in the
 * copies, a category of this run's, a payment method serving it alone and then one only for the Registered group; for
 * PL13 the shipping methods taken out of the published state too, and a payment and a shipping method limited to the
 * shop's first place; the methods published again after; all written in this process's copies, the work sealed
 * (InventoryFixtures, ProcessSeam::seal()): a statement that would reach a table no copy holds is refused and named.
 * The carts of PL1 to PL5 are opened as an operator placement; those of PL6 and PL9 to PL13 as a guest's storefront
 * visit, settled as the cart page settles them, with the checkout form drawn by its own templates and placement's own
 * payment check asked where an arm reads them (harness CheckoutPage); nothing is placed. Nothing survives the run and
 * no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/item-payments-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnMethods.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CartInternals.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CheckoutPage.php';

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

// The site's default template style, which the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);

$app->loadDocument();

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
    echo "  FAIL {$what}\n    got  ", json_encode($got), "\n    want ", json_encode($want), "\n";
};

echo "A cart is offered the payment methods every line allows\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

/** A product's name in the request's language, as a cart line and a sentence name it. */
$nameOf = static fn (int $itemId): string => (string) MultilingualHelper::getTranslatedValue(
    id:                $itemId,
    tableName:         '#__alfa_items',
    primaryColumnName: 'id_item',
    field:             'name',
);

$before = $census();
$run = bin2hex(random_bytes(3));
// The methods' tables in this process's copies, the shop's methods unpublished there, with a payment and a shipping
// method of the kit's own (OwnMethods). Then the fixtures' copies and the seal.
OwnMethods::engage($db,
    payment: ['type' => 'standard', 'name' => 'PL kit payment', 'params' => []],
    shipment: ['type' => 'standard', 'name' => 'PL kit shipment', 'params' => []]);
$fx = new InventoryFixtures(db: $db, token: 'PL' . $run);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();
// The run's own Super User, made by begin() in this process's copies now that the work is sealed.
$operatorId = $fx->operator();

try {
    $currency = (int) Currency::getDefault()->getId();

    // A published payment method of this run's own, admitted to everyone (OwnMethods: the 0 row of every scope).
    $method = static fn (string $label): int => OwnMethods::payment(['type' => 'standard', 'name' => 'ALFA PL method ' . $label . ' ' . $run, 'params' => []]);

    $a = $method('A');
    $b = $method('B');
    $check('fixture: two payment methods of this run were made', $a > 0 && $b > 0 && $a !== $b, true);

    // A published, priced product that does not track stock, on sale now, in no category (the harness's own is
    // unpublished, and a product all of whose categories are unpublished is hidden).
    $product = static function (bool $virtual = false) use ($fx): int {
        $itemId = $fx->item(columns: [
            'state' => 1, 'manage_stock' => 0, 'is_virtual' => $virtual ? 1 : 0, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
            'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
            'id_category_default' => 0,
        ]);
        $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

        return $itemId;
    };

    $onlyA = $product();
    $onlyB = $product();
    $any = $product();
    ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $onlyA, combinationId: 0, methodIds: [$a]);
    ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $onlyB, combinationId: 0, methodIds: [$b]);

    /** A cart of this run's own with one line of each unit given: [product id, combination id or null]. */
    $cartOf = static function (array $units) use ($db, $currency): int {
        $row = (object) [
            'id_payment' => 0, 'id_shipment' => 0,
            'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => $currency, 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $row, 'id');

        foreach ($units as [$itemId, $combinationId]) {
            $line = (object) ['id_cart' => (int) $row->id, 'id_item' => $itemId, 'id_combination' => $combinationId, 'quantity' => 1];
            $db->insertObject('#__alfa_cart_items', $line, 'id');
        }

        return (int) $row->id;
    };

    /** What the checkout offers a cart of the units given, and what it says about the payment methods it keeps off. */
    $paymentsOf = static function (array $units) use ($cartOf, $operatorId): array {
        $opened = CartInternals::open($cartOf($units), CartSubject::operator(new User(0), new User($operatorId)));
        $methods = $opened->computation->methods();

        return [
            'offered' => array_map('intval', array_keys($methods->payments())),
            'refusals' => $methods->refusals(MethodKind::Payment),
            'notice' => $methods->notSharedNotice(MethodKind::Payment),
        ];
    };
    $mine = static fn (array $offered): array => array_values(array_intersect($offered, [$a, $b]));

    // [PL1]
    $one = $paymentsOf([[$onlyA, null]]);
    $check('[PL1] ★ a product paid with A only: its cart is offered A and not B', $mine($one['offered']), [$a]);
    $check('[PL1] no sentence about the lists while something is offered', $one['notice'], '');

    // [PL2]
    $two = $paymentsOf([[$onlyA, null], [$any, null]]);
    $check('[PL2] ★ with a product paid with every method beside it: A is offered and B is not', $mine($two['offered']), [$a]);
    $check('[PL2] ★ B\'s refusal names the restricted product and not the one paid with everything', [
        str_contains((string) ($two['refusals'][$b] ?? ''), $nameOf($onlyA)),
        str_contains((string) ($two['refusals'][$b] ?? ''), $nameOf($any)),
        isset($two['refusals'][$a]),
    ], [true, false, false]);

    // [PL3]
    $three = $paymentsOf([[$onlyA, null], [$onlyB, null]]);
    $check('[PL3] ★ two products sharing no method: nothing of theirs is offered', $mine($three['offered']), []);
    $check('[PL3] ★ each method\'s refusal names the product that keeps it off', [
        str_contains((string) ($three['refusals'][$a] ?? ''), $nameOf($onlyB)),
        str_contains((string) ($three['refusals'][$b] ?? ''), $nameOf($onlyA)),
    ], [true, true]);
    $check('[PL3] the empty list\'s sentence names both products, when nothing else is offered',
        $three['offered'] !== [] || (str_contains($three['notice'], $nameOf($onlyA)) && str_contains($three['notice'], $nameOf($onlyB))), true);

    // [PL4] the reader and a variant's row
    $variants = $product();
    $own = $fx->combination(itemId: $variants, columns: []);
    $every = $fx->combination(itemId: $variants, columns: []);
    $asProduct = $fx->combination(itemId: $variants, columns: []);
    $fx->price(itemId: $variants, combinationId: $own, value: 10.0);
    ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $variants, combinationId: 0, methodIds: [$a]);
    ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $variants, combinationId: $own, methodIds: [$b]);
    ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $variants, combinationId: $every, methodIds: [ItemMethods::EVERY_METHOD]);
    $scope = ItemMethods::forItems($db, MethodKind::Payment, [$variants])[$variants] ?? null;
    $check('[PL4] ★ the product is paid with its own list; a variant with rows of its own with them, the wildcard row (0) with every method, no row as its product', [
        ItemMethods::allowed($scope, null), ItemMethods::allowed($scope, $own), ItemMethods::allowed($scope, $every), ItemMethods::allowed($scope, $asProduct),
    ], [[$a], [$b], [], [$a]]);
    $check('[PL4] ★ the rows as stored: the product\'s, the variant\'s own and the wildcard, in the payments\' table alone', [
        array_map('intval', $db->setQuery("SELECT payment_id FROM `{$p}alfa_items_payments` WHERE item_id = {$variants} ORDER BY combination_id, payment_id")->loadColumn() ?: []),
        (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_shipments` WHERE item_id = {$variants}")->loadResult(),
    ], [[$a, $b, ItemMethods::EVERY_METHOD], 0]);
    $variantCart = $paymentsOf([[$variants, $own]]);
    $check('[PL4] ★ a cart of the variant with rows of its own is offered its method and not its product\'s', $mine($variantCart['offered']), [$b]);

    // [PL5]
    $virtual = $product(virtual: true);
    ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $virtual, combinationId: 0, methodIds: [$b]);
    $check('[PL5] ★ a virtual product paid with B only: its cart is offered B and not A', $mine($paymentsOf([[$virtual, null]])['offered']), [$b]);

    // [PL9] A guest's storefront visit (harness CheckoutPage): the cart settled as the cart page settles it, its
    // checkout form drawn with the payment list, and placement's own payment check with no method named.
    $guest = new User(0);
    $bought = static function (array $units) use ($cartOf, $guest): array {
        [$opened, $snapshot] = CheckoutPage::settle($cartOf($units), $guest);

        return [
            'requirement' => $snapshot->offers->paymentRequirement->value,
            'section' => $snapshot->offers->hasPayments,
            'page' => CheckoutPage::form($snapshot, [MethodKind::Payment]),
            'notShared' => $snapshot->offers->notSharedFor('payment'),
            'placement' => CheckoutPage::check($opened, MethodKind::Payment, 0, $guest),
        ];
    };
    /** Whether the page says a sentence under the empty payment list, as the list writes it. */
    $says = static fn (string $page, string $class, string $sentence): bool => $sentence !== ''
        && str_contains($page, '<p class="' . $class . '">' . htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8') . '</p>');
    /** The payment section on the page: its heading and its list. */
    $section = static fn (string $page): bool => str_contains($page, '<h4 id="cart-payment-heading">' . Text::_('COM_ALFA_FORM_PAYMENT') . '</h4>')
        && str_contains($page, 'data-cart-payments');
    /** The sentences that blame the shipping method. */
    $blamesShipping = static fn (string $page): bool => str_contains($page, Text::_('COM_ALFA_CART_NO_PAYMENT_FOR_SHIPMENT'))
        || str_contains($page, Text::_('COM_ALFA_CART_PAYMENT_CHOOSE_SHIPMENT_FIRST'));
    $disjoint = $bought([[$onlyA, null], [$onlyB, null]]);
    $check('[PL9] ★ two products sharing no payment method: the cart must name one and none serves it (Unavailable), so its section is on the page',
        [$disjoint['requirement'], $disjoint['section']], ['unavailable', true]);
    $check('[PL9] ★ the checkout shows its payment section: the plain sentence, then the products\' sentence naming both, nothing about the shipping method', [
        $section($disjoint['page']),
        $says($disjoint['page'], 'cart-methods-empty', Text::_('COM_ALFA_CART_NO_PAYMENT_AVAILABLE')),
        $says($disjoint['page'], 'cart-methods-empty', $disjoint['notShared']),
        str_contains($disjoint['notShared'], $nameOf($onlyA)) && str_contains($disjoint['notShared'], $nameOf($onlyB)),
        $blamesShipping($disjoint['page']),
    ], [true, true, true, true, false]);
    $check('[PL9] ★ placement\'s payment check refuses it with no method named, naming the products, not the shipping method', $disjoint['placement'], [
        'passed' => false,
        'failures' => [['code' => 'COM_ALFA_ORDER_NO_PAYMENT_FOR_PRODUCTS', 'params' => ['reasons' => $disjoint['notShared']]]],
        'told' => [Text::sprintf('COM_ALFA_ORDER_NO_PAYMENT_FOR_PRODUCTS', $disjoint['notShared'])],
    ]);

    // [PL12] The guest chose A, then the cart holds only a product paid with B.
    $dropping = $cartOf([[$onlyB, null]]);
    $db->setQuery("UPDATE `{$p}alfa_cart` SET id_payment = {$a} WHERE id = {$dropping}")->execute();
    [, $dropped] = CheckoutPage::settle($dropping, $guest);
    $droppedNotices = $dropped->offers->notices('payment');
    $check('[PL12] ★ the chosen method the product is not paid with is dropped, and the notice names it, not its number', [
        $dropped->offers->selectedPaymentId === $a,
        \in_array(Text::sprintf('COM_ALFA_CART_PAYMENT_NO_LONGER_AVAILABLE', 'ALFA PL method A ' . $run), $droppedNotices, true),
        array_values(array_filter($droppedNotices, static fn (string $notice): bool => str_contains($notice, '#' . $a))),
    ], [false, true, []]);

    // The state changes and the deletes below go through the payment method's model, as its list, its form and its
    // REST resource send them.
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $app->loadIdentity(new User($operatorId));
    $app->getMessageQueue(true);
    $forgetMethodSet = static function (): void {
        (new \ReflectionProperty(AlfaHelper::class, 'loaded'))->setValue(null, []);
    };
    $listOf = static fn (int $itemId): array => ItemMethods::allowed(ItemMethods::forItems($db, MethodKind::Payment, [$itemId])[$itemId] ?? null, null);
    $stateOf = static fn (int $id): int => (int) $db->setQuery("SELECT state FROM `{$p}alfa_payments` WHERE id = {$id}")->loadResult();
    $exists = static fn (int $id): bool => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_payments` WHERE id = {$id}")->loadResult() === 1;

    try {
        // [PL6]
        $setState = static function (array $ids, int $state, bool $confirmed) use ($app, $factory): array {
            $model = $factory->createModel('Payment', 'Administrator', ['ignore_request' => true]);
            $model->setState('unpublish.confirmed', $confirmed);
            $pks = $ids;
            $done = (bool) $model->publish($pks, $state);
            $error = $model->getError(null, false);

            return ['done' => $done, 'error' => \is_string($error) ? $error : '', 'told' => array_column($app->getMessageQueue(true), 'message')];
        };
        /** The Products list filtered by payment list, every state: the product ids, ascending. */
        $listed = static function (array $ids, string $list) use ($factory): array {
            $model = $factory->createModel('Items', 'Administrator', ['ignore_request' => true]);
            $model->setState('filter.state', '*');
            $model->setState('filter.payment', $ids);
            $model->setState('filter.payment_list', $list);
            $model->setState('list.ordering', 'a.id');
            $model->setState('list.direction', 'ASC');
            $model->setState('list.start', 0);
            $model->setState('list.limit', 0);

            return array_map(static fn (object $row): int => (int) $row->id, $model->getItems() ?: []);
        };
        // A's only products: the product paid with A alone and the product with variants, whose own list names A alone.
        $leaving = [$onlyA, $variants];
        sort($leaving);
        $check('[PL6] ★ the Products list it links to lists exactly A\'s only products, before the change', $listed([$a], ItemMethods::LIST_LEAVING), $leaving);
        $waiting = $setState([$a], 0, false);
        $check('[PL6] ★ unpublishing A waits for its confirmation, says how many products it would leave with no published method, and changes nothing', [
            $waiting['done'], $waiting['error'], \count($waiting['told']), str_starts_with($waiting['told'][0] ?? '', htmlspecialchars(Text::plural('COM_ALFA_PAYMENT_UNPUBLISH_CONFIRM', \count($leaving)), ENT_QUOTES, 'UTF-8')), $stateOf($a),
        ], [false, '', 1, true, 1]);
        $form = $factory->createModel('Payment', 'Administrator', ['ignore_request' => true]);
        $form->setState('payment.id', $a);
        $app->getInput()->set('id', $a);
        $drawn = $form->getForm([], true);
        $check('[PL6] ★ the method\'s form says it under its status before the save', [
            $drawn !== false && str_contains((string) $drawn->getFieldAttribute('unpublish_warning', 'description'), Text::plural('COM_ALFA_PAYMENT_UNPUBLISH_WARNING', \count($leaving))),
            $drawn !== false ? (int) $drawn->getValue('unpublish_warned') : 0,
        ], [true, \count($leaving)]);
        $app->getInput()->set('id', 0);
        $confirmed = $setState([$a], 0, true);
        $check('[PL6] ★ confirmed, it is done and no list changes', [$confirmed['done'], $stateOf($a), $listOf($onlyA)], [true, 0, [$a]]);
        $check('[PL6] the Products list of A\'s products with no published method lists them', $listed([$a], ItemMethods::LIST_NONE), $leaving);
        $forgetMethodSet();
        $stranded = $bought([[$onlyA, null]]);
        $check('[PL6] ★ and the product cannot be bought: its cart must name a payment method and none serves it, the checkout says why under its payment section, naming the product, and placement\'s payment check refuses it', [
            $stranded['requirement'], $stranded['section'], $section($stranded['page']),
            $says($stranded['page'], 'cart-methods-empty', Text::_('COM_ALFA_CART_NO_PAYMENT_AVAILABLE')),
            $says($stranded['page'], 'cart-methods-empty', $stranded['notShared']), str_contains($stranded['notShared'], $nameOf($onlyA)),
            $stranded['placement'],
        ], ['unavailable', true, true, true, true, true, [
            'passed' => false,
            'failures' => [['code' => 'COM_ALFA_ORDER_NO_PAYMENT_FOR_PRODUCTS', 'params' => ['reasons' => $stranded['notShared']]]],
            'told' => [Text::sprintf('COM_ALFA_ORDER_NO_PAYMENT_FOR_PRODUCTS', $stranded['notShared'])],
        ]]);
        $republished = $setState([$a], 1, false);
        $check('[PL6] published again at once: no confirmation asked', [$republished['done'], $stateOf($a)], [true, 1]);
        $forgetMethodSet();

        // [PL7]
        $delete = static function (array $ids, bool $confirmed) use ($app, $factory): array {
            $model = $factory->createModel('Payment', 'Administrator', ['ignore_request' => true]);
            $model->setState('delete.confirmed', $confirmed);
            $pks = $ids;
            $done = (bool) $model->delete($pks);
            $error = $model->getError(null, false);
            $app->getMessageQueue(true);

            return ['done' => $done, 'refusal' => $error instanceof DeleteRefusedException ? $error->plain : (\is_string($error) ? $error : '')];
        };
        $onlyRefused = $delete([$a], true);
        $check('[PL7] ★ a method a list names alone is refused, whatever is confirmed, with the count; it stays and the lists keep it', [
            $onlyRefused['done'], $onlyRefused['refusal'], $exists($a), $listOf($onlyA),
        ], [false, Text::plural('COM_ALFA_PAYMENT_DELETE_ONLY_METHOD', \count($leaving)), true, [$a]]);
        $c = $method('C');
        $both = $product();
        ItemMethods::replace(db: $db, kind: MethodKind::Payment, itemId: $both, combinationId: 0, methodIds: [$b, $c]);
        $waitingDelete = $delete([$c], false);
        $check('[PL7] ★ a method a list names beside another waits for its confirmation, with the count; nothing is deleted', [
            $waitingDelete['done'], str_starts_with($waitingDelete['refusal'], Text::plural('COM_ALFA_PAYMENT_DELETE_CONFIRM', 1)), $exists($c), $listOf($both),
        ], [false, true, true, [$b, $c]]);
        $confirmedDelete = $delete([$c], true);
        $check('[PL7] ★ confirmed, it is deleted, its row leaves the list and the product keeps its other method', [
            $confirmedDelete['done'], $exists($c), $listOf($both), (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_payments` WHERE payment_id = {$c}")->loadResult(),
        ], [true, false, [$b], 0]);

        // [PL8] the deletes of a variant and of a product, with rows of both kinds.
        $gone = $product();
        $left = $fx->combination(itemId: $gone, columns: []);
        $kept = $fx->combination(itemId: $gone, columns: []);
        $shippingMethod = (int) $db->setQuery("SELECT id FROM `{$p}alfa_shipments` ORDER BY id DESC LIMIT 1")->loadResult();

        foreach ([[MethodKind::Payment, $b], [MethodKind::Shipment, $shippingMethod]] as [$kind, $methodId]) {
            foreach ([0, $left, $kept] as $unit) {
                ItemMethods::replace(db: $db, kind: $kind, itemId: $gone, combinationId: $unit, methodIds: [$methodId]);
            }
        }

        $rowsOf = static fn (int $itemId, string $table): array => array_map('intval', $db->setQuery("SELECT combination_id FROM `{$p}{$table}` WHERE item_id = {$itemId} ORDER BY combination_id")->loadColumn() ?: []);
        $sku = static fn (int $combinationId): string => (string) $db->setQuery("SELECT sku FROM `{$p}alfa_item_combinations` WHERE id = {$combinationId}")->loadResult();
        ItemFieldsAdminHelper::saveCombinations(itemId: $gone, payload: [$kept => ['sku' => $sku($kept), 'state' => '1']], defaultId: (string) $kept, deletedCombinationIds: (string) $left);
        $check('[PL8] ★ a variant\'s delete takes its rows of both kinds and leaves the others', [$rowsOf($gone, 'alfa_items_payments'), $rowsOf($gone, 'alfa_items_shipments')], [[0, $kept], [0, $kept]]);
        $deleteModel = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
        $pks = [$gone];
        $deleted = (bool) $deleteModel->delete($pks);
        $check('[PL8] ★ a product\'s delete takes its rows of both kinds, its variants\' included', [$deleted, (string) $deleteModel->getError(), $rowsOf($gone, 'alfa_items_payments'), $rowsOf($gone, 'alfa_items_shipments')], [true, '', [], []]);

        // [PL10] [PL11] [PL13] A shop whose published payment methods all leave the cart out for its category, then
        // for the guest's groups, then until the guest gives the delivery country: the run's published methods are
        // taken out of the published state in the copies (for PL13 the shipping methods too), and methods of the run's
        // own are published for each arm; all as they were after.
        $published = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_payments` WHERE state = 1")->loadColumn() ?: []);
        $carriers = array_map('intval', $db->setQuery("SELECT id FROM `{$p}alfa_shipments` WHERE state = 1")->loadColumn() ?: []);
        $db->setQuery("UPDATE `{$p}alfa_payments` SET state = 0 WHERE state = 1")->execute();

        try {
            $plain = $product();
            $elsewhereName = 'ALFA PL method elsewhere ' . $run;
            $elsewhere = OwnMethods::payment(['type' => 'standard', 'name' => $elsewhereName, 'params' => [], 'categories' => [$fx->category(state: 1)]]);
            $forgetMethodSet();
            $byCategory = $bought([[$plain, null]]);
            $refused = Text::sprintf('COM_ALFA_CART_PAYMENT_CATEGORY_REFUSED', $elsewhereName, $nameOf($plain));
            $check('[PL10] ★ every published payment method serving another category: the cart must name one and none serves it, its section is on the page with the plain sentence and the method\'s refusal naming the product, nothing about the shipping method', [
                $byCategory['requirement'], $byCategory['section'], $section($byCategory['page']),
                $says($byCategory['page'], 'cart-methods-empty', Text::_('COM_ALFA_CART_NO_PAYMENT_AVAILABLE')),
                $says($byCategory['page'], 'cart-methods-refused', $refused), $blamesShipping($byCategory['page']),
            ], ['unavailable', true, true, true, true, false]);
            $check('[PL10] ★ placement\'s payment check refuses it, naming the method and the product', $byCategory['placement'], [
                'passed' => false,
                'failures' => [['code' => 'COM_ALFA_ORDER_NO_PAYMENT_FOR_PRODUCTS', 'params' => ['reasons' => $refused]]],
                'told' => [Text::sprintf('COM_ALFA_ORDER_NO_PAYMENT_FOR_PRODUCTS', $refused)],
            ]);

            $db->setQuery("UPDATE `{$p}alfa_payments` SET state = 0 WHERE id = {$elsewhere}")->execute();
            OwnMethods::payment(['type' => 'standard', 'name' => 'ALFA PL method members ' . $run, 'params' => [], 'usergroups' => [OwnShop::registeredGroup()]]);
            $forgetMethodSet();
            $byGroup = $bought([[$plain, null]]);
            $check('[PL11] ★ every published payment method only for a group the guest is not in: the cart must name one and none serves it, its section is on the page with the plain sentence and no product named', [
                $byGroup['requirement'], $byGroup['section'], $section($byGroup['page']),
                $says($byGroup['page'], 'cart-methods-empty', Text::_('COM_ALFA_CART_NO_PAYMENT_AVAILABLE')),
                $byGroup['notShared'], str_contains($byGroup['page'], 'cart-methods-refused'), $blamesShipping($byGroup['page']),
            ], ['unavailable', true, true, true, '', false, false]);
            $check('[PL11] ★ placement\'s payment check refuses it with the plain sentence', $byGroup['placement'], [
                'passed' => false,
                'failures' => [['code' => 'COM_ALFA_ORDER_NO_PAYMENT_AVAILABLE', 'params' => []]],
                'told' => [Text::_('COM_ALFA_ORDER_NO_PAYMENT_AVAILABLE')],
            ]);

            // [PL13] Every payment method and every carrier limited to the shop's first place; the guest has given no
            // address yet.
            $db->setQuery("UPDATE `{$p}alfa_payments` SET state = 0 WHERE state = 1")->execute();
            $db->setQuery("UPDATE `{$p}alfa_shipments` SET state = 0 WHERE state = 1")->execute();
            $place = (int) $db->setQuery("SELECT id FROM `{$p}alfa_places` ORDER BY id LIMIT 1")->loadResult();
            OwnMethods::payment(['type' => 'standard', 'name' => 'ALFA PL method placed ' . $run, 'params' => [], 'places' => [$place]]);
            OwnMethods::shipment(['type' => 'standard', 'name' => 'ALFA PL carrier placed ' . $run, 'params' => [], 'places' => [$place]]);
            $forgetMethodSet();
            [, $firstLook] = CheckoutPage::settle($cartOf([[$plain, null]]), $guest);
            $firstPage = CheckoutPage::form($firstLook, [MethodKind::Shipment, MethodKind::Payment]);
            $check('fixture: the shop\'s checkout can ask the delivery country, the shop has a place, and the guest\'s cart has no destination yet', [
                \in_array(FieldsHelper::deliveryPlaceFieldState(), [FieldsHelper::DESTINATION_CONFIGURED, FieldsHelper::DESTINATION_INFERRED], true),
                $place > 0, $firstLook->placeId,
            ], [true, true, null]);
            $check('[PL13] ★ methods limited to places and no address yet: the cart must name a payment method and none serves it yet, its section on the page', [
                $firstLook->offers->paymentRequirement->value, $firstLook->offers->hasPayments, $section($firstPage),
            ], ['unavailable', true, true]);
            $check('[PL13] ★ the payment list asks for the delivery country, as the shipping list does, and neither says that no method is available', [
                $says($firstPage, 'cart-methods-empty', Text::_('COM_ALFA_CART_PAYMENT_NEEDS_COUNTRY')),
                $says($firstPage, 'cart-methods-empty', Text::_('COM_ALFA_CART_SHIPMENT_NEEDS_COUNTRY')),
                str_contains($firstPage, Text::_('COM_ALFA_CART_NO_PAYMENT_AVAILABLE')),
                str_contains($firstPage, Text::_('COM_ALFA_CART_NO_SHIPMENT_AVAILABLE')),
                $blamesShipping($firstPage),
            ], [true, true, false, false, false]);
        } finally {
            $db->setQuery("UPDATE `{$p}alfa_payments` SET state = 0 WHERE state = 1")->execute();
            $db->setQuery("UPDATE `{$p}alfa_shipments` SET state = 0 WHERE state = 1")->execute();

            foreach (['alfa_payments' => $published, 'alfa_shipments' => $carriers] as $table => $ids) {
                if ($ids !== []) {
                    $db->setQuery("UPDATE `{$p}{$table}` SET state = 1 WHERE id IN (" . implode(',', $ids) . ')')->execute();
                }
            }

            $forgetMethodSet();
        }
    } finally {
        $app->getMessageQueue(true);
        $app->loadIdentity(new User(0));
        $forgetMethodSet();
    }
} catch (\Throwable $e) {
    $check('the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nitem payments: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

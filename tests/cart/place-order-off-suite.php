<?php

/**
 * A PAYMENT METHOD'S PLUGIN THAT CANNOT TAKE AN ORDER NOW TURNS THE CART'S PLACE ORDER BUTTON OFF.
 *
 * A payment method without its keys stayed a method like any other in the cart: the buyer chose it, pressed Place Order
 * and was refused. The plugin now decides what the buyer reads: its panel under the method says what is wrong, and its
 * cart view event's disablePlaceOrder() turns the button off beside it, while that method is the chosen one. The method
 * stays on the list; the buyer who chooses another has the button back.
 *
 *   [PO1] ★ the method chosen: the cart's reading says the button is off, the page draws it disabled and marked as
 *         held by the cart, the method's radio carries the mark the page's script reads, and the method is still
 *         offered.
 *   [PO2] ★ another method chosen: the button is on; the method's radio still carries the mark (the script turns the
 *         button off the moment the buyer chooses it), the other's carries none.
 *   [PO3] ★ a plugin that turns the button off and draws no panel: the button stays on, no radio is marked, and the
 *         cart's log names the plugin and the method.
 *   [PO4] ★ a plugin that only draws its panel turns nothing off.
 *   [PO5] the page's script, in both its forms, turns the button off while a checked method's radio carries the mark:
 *         it reads the mark as the page loads (a layout of the site's own may not draw the button off), when a radio
 *         changes, and where the server's answer draws the methods again, with no watcher of the page.
 *   [PO6] ★ the hold is the cart's own and only its own is lifted: the server draws the mark of the hold on the button
 *         with disabled ([PO1]), the script sets it with every hold it puts on, and turns the button on in one place
 *         only, where the button carries that mark. A button another script turned off (a carrier's picker with no
 *         pickup point chosen) carries none and stays off when the buyer chooses another payment method; before, the
 *         script set the button from the payment mark alone and turned it on again.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean (InventoryFixtures::end()).
 *
 * Fixtures: the methods' tables in this process's copies, the shop's methods unpublished there, with a payment and a
 * shipping method of the kit's own (OwnMethods); two published payment methods of this run's own, admitted to everyone;
 * a published, priced product that does not track stock and carts of this run's own, all written in this process's
 * copies, the work sealed (InventoryFixtures, ProcessSeam::seal()). The Standard payment plugin is stood in for by one
 * that does in the cart what an arm sets. The carts are a guest's storefront visit, settled as the cart page settles
 * them, with the checkout form drawn by its own templates (harness CheckoutPage); nothing is placed. Nothing survives
 * the run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/place-order-off-suite.php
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

use Alfa\Component\Alfa\Administrator\Plugin\PaymentsPlugin;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Extension\ExtensionHelper;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;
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

/** The Standard payment plugin, which does in the cart what the arm sets for each method. */
final class PlaceOrderOffGateway extends PaymentsPlugin
{
    /** @var array<int, string> By method id: 'draws' its panel, 'off' (draws it and turns the button off), 'bare' (turns the button off and draws nothing). */
    public array $does = [];

    public function onCartView($event): void
    {
        $does = $this->does[$event->getMethod()->id()] ?? '';

        if ($does === 'draws' || $does === 'off') {
            $event->paymentMethods()->setLayout('default_cart_view')->setData([]);
        }

        if ($does === 'off' || $does === 'bare') {
            $event->disablePlaceOrder();
        }
    }

    public function onItemView($event): void
    {
    }

    public function onOrderProcessView($event): void
    {
    }

    public function onOrderCompleteView($event): void
    {
    }
}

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

echo "A payment method's plugin turns the cart's Place Order button off\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$run = bin2hex(random_bytes(3));
OwnMethods::engage($db,
    payment: ['type' => 'standard', 'name' => 'PO kit payment', 'params' => []],
    shipment: ['type' => 'standard', 'name' => 'PO kit shipment', 'params' => []]);
$fx = new InventoryFixtures(db: $db, token: 'PO' . $run);
// What the sealed work's end finds outside this process's copies (InventoryFixtures::end()), said by [T1].
$endRefused = '';
$fx->begin();

try {
    // The stand-in takes the Standard payment plugin's place before the first cart is read.
    $gateway = new PlaceOrderOffGateway(['name' => 'standard', 'type' => 'alfa-payments', 'params' => new Registry()]);
    $app->bootPlugin('standard', 'alfa-payments');
    ExtensionHelper::$extensions[PluginInterface::class]['standard:alfa-payments'] = $gateway;

    $currency = (int) Currency::getDefault()->getId();
    $method = static fn (string $label): int => OwnMethods::payment(['type' => 'standard', 'name' => 'ALFA PO method ' . $label . ' ' . $run, 'params' => []]);
    $a = $method('A');
    $b = $method('B');
    $check('fixture: two payment methods of this run were made', $a > 0 && $b > 0 && $a !== $b, true);

    $itemId = $fx->item(columns: [
        'state' => 1, 'manage_stock' => 0, 'is_virtual' => 0, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
        'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
        'id_category_default' => 0,
    ]);
    $fx->price(itemId: $itemId, combinationId: null, value: 10.0);

    /** A guest's cart of this run's own with one line of the product, its payment method chosen. */
    $cartOf = static function (int $chosen) use ($db, $currency, $itemId): int {
        $row = (object) [
            'id_payment' => $chosen, 'id_shipment' => 0,
            'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
            'id_currency' => $currency, 'id_customer' => 0,
            'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'),
            'recognize_key' => bin2hex(random_bytes(32)),
        ];
        $db->insertObject('#__alfa_cart', $row, 'id');
        $line = (object) ['id_cart' => (int) $row->id, 'id_item' => $itemId, 'id_combination' => null, 'quantity' => 1];
        $db->insertObject('#__alfa_cart_items', $line, 'id');

        return (int) $row->id;
    };

    $guest = new User(0);
    /** The radio of a method on the page: whether it is there, checked, and marked. */
    $radio = static function (string $page, int $id): array {
        if (!preg_match('/<input\b[^>]*\bid="payment_method_' . $id . '"[^>]*>/s', $page, $found)) {
            return ['there' => false, 'checked' => false, 'marked' => false];
        }

        return ['there' => true, 'checked' => (bool) preg_match('/\schecked[\s>]/', $found[0]), 'marked' => str_contains($found[0], 'data-cart-place-order-off')];
    };
    /** The Place Order button on the page: whether it is there, drawn disabled, and marked as held by the cart itself. */
    $button = static function (string $page): array {
        if (!preg_match('/<button\b[^>]*\bdata-cart-place-order\b[^>]*>/s', $page, $found)) {
            return ['there' => false, 'disabled' => false, 'held' => false];
        }

        return ['there' => true, 'disabled' => (bool) preg_match('/\sdisabled[\s>]/', $found[0]), 'held' => (bool) preg_match('/\sdata-cart-place-order-held[\s>=]/', $found[0])];
    };
    /** A guest's visit of a cart whose chosen method is given, the stand-in doing what is set: what the reading and the page say. */
    $visit = static function (int $chosen, array $does) use ($gateway, $cartOf, $guest, $a, $b, $radio, $button): array {
        $gateway->does = $does;
        [, $snapshot] = CheckoutPage::settle($cartOf($chosen), $guest);
        $page = CheckoutPage::form($snapshot, [MethodKind::Payment]);

        return [
            'chosen' => $snapshot->offers->selectedPaymentId,
            'off' => $snapshot->offers->placeOrderDisabled(),
            'button' => $button($page),
            'a' => $radio($page, $a),
            'b' => $radio($page, $b),
        ];
    };
    $on = ['there' => true, 'disabled' => false, 'held' => false];
    $plain = static fn (bool $checked): array => ['there' => true, 'checked' => $checked, 'marked' => false];
    $marked = static fn (bool $checked): array => ['there' => true, 'checked' => $checked, 'marked' => true];

    // [PO1]
    $check('[PO1] ★ the method that turned the button off, chosen: the reading says off, the button is drawn disabled and marked as held by the cart, its radio is marked, and it is still offered', $visit($a, [$a => 'off', $b => 'draws']), [
        'chosen' => $a, 'off' => true, 'button' => ['there' => true, 'disabled' => true, 'held' => true], 'a' => $marked(true), 'b' => $plain(false),
    ]);

    // [PO2]
    $check('[PO2] ★ another method chosen: the button is on, the method\'s radio keeps its mark and the other\'s has none', $visit($b, [$a => 'off', $b => 'draws']), [
        'chosen' => $b, 'off' => false, 'button' => $on, 'a' => $marked(false), 'b' => $plain(true),
    ]);

    // [PO3]
    $log = $app->get('log_path') . '/com_alfa_cart.php';
    $size = is_file($log) ? (int) filesize($log) : 0;
    $bare = $visit($a, [$a => 'bare']);
    clearstatcache();
    $written = is_file($log) ? (string) file_get_contents($log, false, null, $size) : '';
    $check('[PO3] ★ a plugin that turns the button off and draws no panel: the button stays on, no radio is marked, and the cart\'s log names the plugin and the method', [
        $bare,
        str_contains($written, 'Cart: alfa-payments/standard turned the Place Order button off for method #' . $a . ' and drew no panel in onCartView; the button stays on.'),
    ], [
        ['chosen' => $a, 'off' => false, 'button' => $on, 'a' => $plain(true), 'b' => $plain(false)],
        true,
    ]);

    // [PO4]
    $check('[PO4] ★ a plugin that only draws its panel turns nothing off', $visit($a, [$a => 'draws', $b => 'draws']), [
        'chosen' => $a, 'off' => false, 'button' => $on, 'a' => $plain(true), 'b' => $plain(false),
    ]);

    // [PO5] The page's script: the rule in the source and in the minified form the page loads with debug off, and
    // the rule read again where the server's answer draws the methods again (no watcher of the page does it).
    $rule = 'input[type="radio"][data-cart-place-order-off]:checked';
    $script = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/site/cart/cart.js');
    $minified = (string) file_get_contents(JPATH_ROOT . '/media/com_alfa/js/site/cart/cart.min.js');
    $redraw = (string) strstr($script, 'function applyMethodsResponse(');
    $redraw = substr($redraw, 0, (int) strpos($redraw, "\n    }\n"));
    $check('[PO5] the page\'s script, in both its forms, reads the button and the mark of a checked method: as the page loads, when a radio changes, and after the methods are drawn again', [
        str_contains($script, "querySelector('[data-cart-place-order]')"), str_contains($script, $rule),
        str_contains($minified, 'data-cart-place-order]'), str_contains($minified, $rule),
        str_contains($redraw, 'Alfa.cartRedraw(cartPayment,') && str_contains($redraw, 'syncPlaceOrder();'),
        // The three readings: in the radios' change listener, once after it as the page loads, and after a redraw.
        substr_count($script, 'syncPlaceOrder();'),
        (bool) preg_match('/if \(event\.target\.type === \'radio\'\) \{\s+syncPlaceOrder\(\);\s+\}\s+\}\);\s+syncPlaceOrder\(\);/', $script),
        str_contains($script, 'MutationObserver'),
    ], [true, true, true, true, true, 3, true, false]);

    // [PO6] The rule itself, as the script holds it, run on a button of this suite's own: what it does to a button
    // nobody holds, to one it holds itself, and to one another script turned off.
    $body = (string) strstr($script, 'function syncPlaceOrder() {');
    $body = substr($body, 0, (int) strpos($body, "\n    }\n") + 7);
    $lifts = preg_match_all('/button\.disabled = false;/', $body);
    $guarded = (bool) preg_match('/\} else if \(button\.hasAttribute\(\'data-cart-place-order-held\'\)\) \{\s+button\.removeAttribute\(\'data-cart-place-order-held\'\);\s+button\.disabled = false;\s+\}/', $body);
    $holds = (bool) preg_match('/:checked\'\) !== null\) \{\s+button\.disabled = true;\s+button\.setAttribute\(\'data-cart-place-order-held\', \'\'\);/', $body);
    $check('[PO6] ★ (changelog: the cart lifts only its own hold of the Place Order button) the script marks the hold it puts on the button and turns the button on in one place only, where the button carries that mark; the minified form holds the mark too', [
        $holds, $lifts, $guarded, str_contains($body, 'button.disabled = cartContainer'), substr_count($minified, 'data-cart-place-order-held') >= 3,
    ], [true, 1, true, false, true]);
} catch (\Throwable $e) {
    $check('the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $app->getMessageQueue(true);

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

echo "\nplace order off: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

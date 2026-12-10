<?php

/**
 * A CHECKOUT LINE WITH NO PRICE IS A REFUSAL, NEVER AN ORDER LINE AT NOTHING.
 *
 * The cart marks a line it cannot price unavailable (its product gone, a field whose plugin cannot answer, no price at
 * its quantity) and the placement's checks refuse it by name before the order is begun. A line that reaches the
 * order's freeze with no price all the same (OrderPlacement::freezeLineFromCartItem()) refuses the placement: the
 * transaction rolls back, the shopper reads what an unavailable line says, naming the product, and the log names the
 * product and the combination. It was written with every price at 0 before, so the customer paid nothing for it.
 *
 *   [U1] ★ through the seam (a hydrated line whose price is gone when buildOrderDraft() freezes it): the placement is
 *        refused with the unavailable line's failure, naming the product, and the shopper is shown its sentence
 *   [U2] ★ nothing is written: no order, no order line, payment, shipment or history, no address; the cart and its
 *        line are as they were; no stock moved (every table as this process reads it, its copies and the shop's own
 *        tables, as it was)
 *   [U3] the orders log names the line's product and combination, at error level
 *   [U4] nothing of the run reached the shop: every table of the shop's holds exactly the rows it held before the run's
 *        first row, read on a second connection under the site's prefix, but those the shop writes on its own
 *        meanwhile and those another writer added (harness BackgroundTables); no statement of the run named a table
 *        outside its prefix (IsolatedRun::refused()); no row of the run's tables changed outside this process's copies
 *        (ProcessSeam::untouched())
 *
 * THE SEAM. A placement whose three checks before the order pass (the line is priced when they run, so they would)
 * and whose buildOrderDraft() takes the price off the cart's hydrated line before the freeze reads it: a line that
 * lost its price between the checks and the order. The guest's address is the run's own, a row of the run's address
 * table made before the seal (no copy can hold the addresses), and the placement's saveUserInfo() answers it in place
 * of writing the posted one. Everything
 * else from the transaction on is the placement's own code.
 *
 * THE RUN. All of it is on a run of the suite's own tables (harness IsolatedRun, word zunpriced): the shop's
 * configuration and catalogue under a prefix of its own with their rows, people's and orders' data empty, Joomla's
 * other tables empty, dropped when it ends; mail is off in it. Fixtures: a product of this run's own
 * (InventoryFixtures: published for half an hour, priced, managing no stock, in no category) and a guest cart of
 * this run's own holding one line of it, in this process's copies of the run's catalogue and orders
 * (InventoryFixtures, HeldOrders), the work sealed (ProcessSeam::seal()): a statement that would reach a table no
 * copy holds is refused and named. The address is a row of the run's own address table
 * (InventoryFixtures::address(), which makes one on a run alone). No shop product is sold and no shop stock is read
 * or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/checkout/unpriced-line-suite.php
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
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';

use Alfa\Component\Alfa\Administrator\Helper\UserInfoHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCart;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCommand;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

// The run, before anything reads the database: the shop's configuration and catalogue under a prefix of its own with
// their rows, people's and orders' data empty, Joomla's other tables empty (harness IsolatedRun), mail off in it. The
// shop's tables are read once more, on a connection of their own under the site's prefix, for [U4].
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zunpriced', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->loadIdentity(new User(0));

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();

$pass = 0;
$fail = 0;

$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

/**
 * The placement as the storefront runs it, its three checks before the order passed, the guest's address the run's own,
 * with the price taken off the cart's hydrated lines when buildOrderDraft() freezes them.
 */
final class PriceLostAtFreeze extends OrderPlacement
{
    /** @var list<array{item: int, combination: int, name: string}> The lines whose price was taken off. */
    public array $stripped = [];

    /** @var int The run's own address, made before the seal: answered in place of saving the posted one. */
    public int $address = 0;

    protected function saveUserInfo(array $data): object
    {
        return (object) ['id' => $this->address];
    }

    protected function validateOrderPrerequisites(): bool
    {
        return true;
    }

    protected function totalAsShown(): bool
    {
        return true;
    }

    protected function triggerBeforePlaceEvents(int $paymentMethodId, int $shipmentMethodId): bool
    {
        return true;
    }

    protected function buildOrderDraft(int $paymentMethodId, int $shipmentMethodId): array
    {
        foreach ($this->cart->lines() as $line) {
            $this->stripped[] = ['item' => (int) $line->id_item, 'combination' => (int) ($line->combination_id ?? 0), 'name' => (string) ($line->data->name ?? '')];
            $line->data->price = null;
        }

        return parent::buildOrderDraft($paymentMethodId, $shipmentMethodId);
    }
}

echo "A checkout line with no price is a refusal\n", str_repeat('=', 70), "\n";

// Every table of the shop's, counted on the second connection under the site's prefix (BackgroundTables): before the
// run's first row and at its end [U4].
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$runBefore = $census();

$fx = new InventoryFixtures(db: $db, token: 'UL' . bin2hex(random_bytes(5)));
// The guest's details, and their address: a row of the run's own address table, written as the placement writes a
// guest's (its columns only), made before the seal.
$delivery = ['name' => 'Unpriced', 'epitheto' => 'Line', 'email' => 'test@easylogic.gr', 'tilefono' => '+306900000000'];
$addressId = $fx->address(['id_user' => 0] + UserInfoHelper::normalizeFieldValues($delivery, 0));
// The catalogue and the orders in this process's copies, then the seal: the product, the cart and what the placement
// writes are written there.
$fx->begin();
// The run's own Super User, made by begin() in this process's copies now that the work is sealed.
$runSuperUser = $fx->operator();
$reached = '';

try {
    // In no category: the harness's own is unpublished, and a product all of whose categories are unpublished is hidden
    // (Products of an unpublished category), its line unavailable before the freeze is reached.
    $itemId = $fx->item(columns: [
        'state' => 1, 'manage_stock' => 0, 'is_virtual' => 0, 'quantity_min' => 1, 'quantity_step' => 1, 'weight' => 0,
        'publish_up' => gmdate('Y-m-d H:i:s', time() - 60), 'publish_down' => gmdate('Y-m-d H:i:s', time() + 1800),
        'id_category_default' => 0,
    ]);
    $fx->price(itemId: $itemId, combinationId: null, value: 30.0);

    $cart = (object) [
        'id_payment' => 0, 'id_shipment' => 0, 'id_user_info_delivery' => 0, 'id_user_info_invoice' => 0,
        'id_currency' => (int) Currency::getDefault()->getId(), 'id_customer' => 0,
        'added' => gmdate('Y-m-d H:i:s'), 'updated' => gmdate('Y-m-d H:i:s'), 'recognize_key' => bin2hex(random_bytes(32)),
    ];
    $db->insertObject('#__alfa_cart', $cart, 'id');
    $cartId = (int) $cart->id;
    $line = (object) ['id_cart' => $cartId, 'id_item' => $itemId, 'id_combination' => null, 'quantity' => 2];
    $db->insertObject('#__alfa_cart_items', $line, 'id');
    $lineId = (int) $line->id;
    echo "fixture ids: product {$itemId}, cart {$cartId}, cart line {$lineId}, address {$addressId}\n";

    // What a placement writes, counted before and after as this process reads every table: its copies (the order and
    // its parts, the cart, the stock) and the run's own tables (the addresses).
    $here = static fn (): array => BackgroundTables::census(db: $db, prefix: $p);
    $logFile = rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/') . '/com_alfa_orders.php';
    $logSize = is_file($logFile) ? (int) filesize($logFile) : 0;
    $before = $here();

    $app->getMessageQueue(true);
    $placement = new PriceLostAtFreeze(PlacementCart::named($cartId, CartSubject::ambient()), new User(0));
    $placement->address = $addressId;
    $placed = $placement->place(new PlacementCommand(
        delivery: $delivery,
        billing: [],
        paymentMethodId: 0,
        shipmentMethodId: 0,
    ));
    $counted = BackgroundTables::judge(before: $before, after: $here(), prefix: $p);
    $named = ($placement->stripped[0]['name'] ?? '') !== '' ? $placement->stripped[0]['name'] : '#' . $itemId;

    // [U1]
    $check('[U1] ★ the seam reached the freeze with the run\'s line, its price taken off', array_map(static fn (array $row): int => $row['item'], $placement->stripped), [$itemId]);
    $check('[U1] ★ the placement is refused with the unavailable line\'s failure, naming the product', [$placed, $placement->getFailures()], [false, [['code' => 'COM_ALFA_ORDER_PLACE_LINE_UNAVAILABLE', 'params' => ['line' => $named]]]]);
    $check('[U1] ★ the shopper is shown its sentence, as a warning', array_map(
        static fn (array $message): array => [(string) $message['message'], (string) $message['type']],
        $app->getMessageQueue(true),
    ), [[Text::sprintf('COM_ALFA_ORDER_PLACE_LINE_UNAVAILABLE', $named), 'warning']]);

    // [U2]
    BackgroundTables::say(judged: $counted, arm: 'U2');
    $check('[U2] ★ nothing is written: no order, line, payment, shipment, history or address; the cart and its line kept; no stock moved (' . \count($before) . ' tables read as this process reads them)' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
    $check('[U2] the cart\'s line is as it was', array_map('intval', (array) $db->setQuery("SELECT id_item, quantity FROM `{$p}alfa_cart_items` WHERE id = {$lineId}")->loadRow()), [$itemId, 2]);

    // [U3]
    $logged = is_file($logFile) ? (string) file_get_contents($logFile, false, null, $logSize) : '';
    $check('[U3] the orders log names the line\'s product and combination, at error level', (bool) preg_match(
        '/ERROR.*A cart line reached the order with no price: product #' . $itemId . ', combination #0\./',
        $logged,
    ), true);
} catch (\Throwable $e) {
    $check('the fixtures and the placement', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine(), 'run');
} finally {
    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $reached = $e->getMessage();
    }
}

// [U4]
$left = BackgroundTables::judge(before: $runBefore, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $left, arm: 'U4');
$check('[U4] nothing of the run reached the shop: every table of the shop\'s holds exactly the rows it held before the run\'s first row (' . \count($runBefore) . ' read on a second connection), and no table of this run is left' . $left['which'], [$left['moved'], $left['left']], [[], []]);
$check('[U4] ★ no statement of the run named a table outside its prefix (each refused before it ran)', IsolatedRun::refused(), []);
$check('[U4] no row of the run\'s tables changed and nothing was written outside this process\'s copies', $reached, '');

echo str_repeat('=', 70), "\nunpriced line: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

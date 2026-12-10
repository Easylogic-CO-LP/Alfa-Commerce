<?php

/**
 * A LINE WITH NO PRICE ASKS FOR A CUSTOM PRICE ONLY WHERE ONE MAY BE ENTERED.
 *
 * On a customer's cart taken over (Sales > Carts, Take over and edit), a product no price row prices for the customer
 * was added and its line said "Enter a custom price for this line", while no custom price can be entered there: the
 * right to price a line by hand belongs to the carts the administrator creates (CartTakeover::mayPriceCustom()). The
 * line and the item window's quote now ask one question, CartTakeover::mayPriceCustomCart(), and say:
 *
 *   an administrator-created cart, the operator with Carts: Set custom prices -> COM_ALFA_CART_LINE_ENTER_PRICE
 *   any other cart (a customer's, taken over)                                  -> COM_ALFA_CART_LINE_NO_PRICE_FOR_CUSTOMER
 *
 *   [N1] the cart's own line (CartHydrator), the custom price write (NamedCartEditor) and the item window's quote (its
 *        page and its endpoint) all ask CartTakeover::mayPriceCustomCart().
 *   [N2] ★ on carts of the run's own in this process's copy of the carts (harness ProcessSeam), the process sealed: a
 *        statement that would write a table it holds no copy of is refused before it runs. On an administrator-created
 *        cart a Super User may enter one; on a customer's cart, taken over or not, nobody may; on a cart that does not
 *        exist, nobody may.
 *   [N3] ★ the quote says the custom price sentence where one may be entered, the no-price-for-this-customer sentence
 *        elsewhere, and the two differ.
 *   [N4] the new sentence is in the administrator's language file.
 *   [T1] no row of the shop's changed and nothing written outside the copy (untouched()); no cart is left behind: every
 *        table holds exactly the rows it held, read on a second connection, but those
 *        the shop writes on its own meanwhile (harness BackgroundTables), and no table of the run is left.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/cart/no-price-line-words-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';

use Alfa\Component\Alfa\Administrator\Service\Cart\CartTakeover;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->loadIdentity(new User(0));
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR . '/components/com_alfa');

// The layouts ask the application for its template, and a command line run has none: one installed under the docroot
// the suite runs from is pinned, as the other live suites do (from the site's root that is a site template, so the
// administrator's atum is not one Joomla can find there).
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new \Joomla\Registry\Registry(), 'parent' => '', 'inheritable' => 0]);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$config = $app->getConfig();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "A line with no price asks for a custom price only where one may be entered\n", str_repeat('=', 70), "\n";

// ── N1 ──────────────────────────────────────────────────────────────────────
echo "N1 one question\n";
$flat = static fn (string $path): string => (string) preg_replace('/\s+/', ' ', is_file($path) ? (string) file_get_contents($path) : '');
$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$site = JPATH_SITE . '/components/com_alfa';
$check('[N1] the cart\'s line asks it, once per cart read', str_contains($flat($site . '/src/Service/Cart/CartHydrator.php'), "\$subject->isOperatorPlacement() => Text::_((\$customPrice ??= CartTakeover::mayPriceCustomCart(actor: \$subject->actor(), cartId: \$cartId)) ? 'COM_ALFA_CART_LINE_ENTER_PRICE' : 'COM_ALFA_CART_LINE_NO_PRICE_FOR_CUSTOMER'),"), true);
$check('[N1] the custom price write asks it', str_contains($flat($site . '/src/Service/Cart/NamedCartEditor.php'), "if (\$command->mutates() && !CartTakeover::mayPriceCustomCart(actor: \$actor, cartId: \$cartId)) {"), true);
$check('[N1] the item window asks it', str_contains($flat($admin . '/src/View/Cart/HtmlView.php'), "\$this->builderCustomPrice = CartTakeover::mayPriceCustomCart(actor: \$actor, cartId: \$this->builderCartId);"), true);
$check('[N1] and hands it to the quote', str_contains($flat($admin . '/tmpl/cart/builder_line.php'), "['price' => \$item->price ?? null, 'customPrice' => \$this->builderCustomPrice]"), true);
$check('[N1] the quote\'s endpoint asks it too', str_contains($flat($admin . '/src/Controller/CartController.php'), "'customPrice' => CartTakeover::mayPriceCustomCart(actor: Factory::getApplication()->getIdentity() ?? new User(0), cartId: \$cartId),"), true);

// ── N2 ──────────────────────────────────────────────────────────────────────
echo "N2 who may enter one\n";
$p = $db->getPrefix();
// Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()).
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
$superUser = OwnShop::superUser($db, 'no-price-line-words');
$currency = (int) $db->setQuery("SELECT id FROM {$p}alfa_currencies ORDER BY id LIMIT 1")->loadResult();
// The run's carts are rows of this process's copy of the carts, outside a transaction (ProcessSeam).
ProcessSeam::engage($db, 'alfa_cart');
ProcessSeam::seal();

try {
    $cart = static function (string $source) use ($db, $p, $currency): int {
        $db->setQuery("INSERT INTO {$p}alfa_cart (id_user_info_delivery, id_user_info_invoice, id_currency, id_customer, added, updated, recognize_key, source)"
            . " VALUES (0, 0, {$currency}, 0, NOW(), NOW(), '" . hash('sha256', 'n2-' . $source . microtime()) . "', " . $db->quote($source) . ')')->execute();

        return (int) $db->insertid();
    };
    $adminCart = $cart('admin');
    $customerCart = $cart('storefront');
    $operator = $superUser > 0 ? new User($superUser) : null;

    if ($operator === null) {
        echo "  skip  the site has no Super User to act as\n";
    } else {
        $check('[N2] ★ an administrator-created cart: a Super User may enter a custom price', CartTakeover::mayPriceCustomCart(actor: $operator, cartId: $adminCart), true);
        $check('[N2] ★ a customer\'s cart: not even a Super User', CartTakeover::mayPriceCustomCart(actor: $operator, cartId: $customerCart), false);
        $check('[N2] a cart that does not exist: nobody', CartTakeover::mayPriceCustomCart(actor: $operator, cartId: 2147483646), false);
    }

    $check('[N2] a visitor signed in as nobody: not on any cart', CartTakeover::mayPriceCustomCart(actor: new User(0), cartId: $adminCart), false);
} catch (Throwable $e) {
    $fail++;
    echo '  FAIL  [N2] stopped: ' . $e::class . ': ' . $e->getMessage() . "\n";
} finally {
    ProcessSeam::unseal();
}

// ── N3, N4 ──────────────────────────────────────────────────────────────────
echo "N3 the quote's words\n";
$quote = static fn (bool $customPrice): string => trim(strip_tags(LayoutHelper::render('cart.builder_quote', ['price' => null, 'customPrice' => $customPrice], null, ['component' => 'com_alfa', 'client' => 1])));
$enter = Text::_('COM_ALFA_CART_LINE_ENTER_PRICE');
$none = Text::_('COM_ALFA_CART_LINE_NO_PRICE_FOR_CUSTOMER');
$check('[N3] ★ where a custom price may be entered, the quote asks for it', $quote(true), htmlspecialchars($enter, ENT_QUOTES, 'UTF-8'));
$check('[N3] ★ elsewhere it says the product has no price for this customer', $quote(false), htmlspecialchars($none, ENT_QUOTES, 'UTF-8'));
$check('[N3] the two sentences differ', $enter !== $none, true);
$english = (array) (@parse_ini_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini') ?: []);
$check('[N4] the new sentence is in the administrator\'s language file', $english['COM_ALFA_CART_LINE_NO_PRICE_FOR_CUSTOMER'] ?? null, 'This product has no price for this customer, so it cannot be bought until a price row of the product covers them. Delete the line, or add such a price row to the product.');

echo "census\n";
$check('[T1] no row of the shop\'s changed, and nothing written outside this process\'s copy', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] no cart is left behind: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\nno price line words: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

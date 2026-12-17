<?php

/**
 * THE CART MODULE SHOWS PRICES AS THE VISITOR'S USER GROUP SEES THEM, UNLESS AN INSTANCE SAYS SHOW OR HIDE.
 *
 * The owner's plan of 14 Dec: each of the module's price settings gains a third choice, "As the visitor's user group",
 * the default, beside Show and Hide. With it the module shows what the visitor's group sees on the product page. The
 * resolution is the shop's own: PriceSettings::get() for the visitor, and the instance's own Show or Hide over it,
 * setting by setting, by PriceSettings::merge(), the rule a customer group's own display goes over the Options by. No
 * second logic in the module.
 *
 *   [CM1] ★ the module's thirteen price settings are the shop's (PriceSettings::FIELDS), each a list whose first
 *         choice, and default, is "As the visitor's user group" (stored empty), then Show and Hide; a label setting
 *         shows while its price is not hidden; the choice has its words.
 *   [CM2] ★ the one rule (PriceSettings::merge()): an own 0 or 1 goes over the display inherited, an empty or missing
 *         value takes it, other keys are ignored; the module's settings are that rule over PriceSettings::get(), in
 *         the module's one place, and every AJAX answer draws with the settings of the instance that asked (module_id,
 *         sent by the module's script from its root).
 *   [CM3] ★ on a site, in this process's copies of the groups' displays and of the modules (sealed): a guest sees the
 *         guest group's display in the module, a signed-in customer of Registered sees Registered's; an instance's
 *         own Show or Hide goes over them for that setting alone, and empty choices follow the group; two instances on
 *         one page, each read by its id as its AJAX answer reads it, keep their own; T1 nothing of the shop's changed.
 *   [CM4] ★ the drawer's totals are the cart page's: the drawer reads the cart's money as the cart page settles it
 *         (opened for checkout, the delivery place the checkout holds for this visitor bound, CheckoutAddress::place()
 *         of the visitor's account as the cart page's model asks it, and the chosen methods reconciled: settleMoney(),
 *         which starts as settle() does and takes the same totals), when the drawer is opened and after a quantity
 *         change in it, and the page itself reads no money; its totals are the cart's own summary rows
 *         (CartSummary::rows() of that reading) with the place note where the cart page prints it, and no coded rule's
 *         remove button. Drawn from one reading made in memory (a discount, tax, chosen shipping, a method's fee and a
 *         rule; shipping still to choose; free shipping), the drawer's rows and the cart page's summary hold the same
 *         rows, labels, struck figures and amounts.
 *   [CM5] ★ the drawer runs no display event of a method (the owner's decision 1d: a plugin's display events run only
 *         where its surfaces are shown): its reading settles the money and asks no method plugin what to show
 *         (onCartView) or to declare its assets, as the cart page's settle() does; the module asks for no other
 *         reading; the display events its reading does run are its lines' own surfaces, which the drawer draws.
 *         tests/modules/cart-module-open-suite.php proves that a page whose drawer stays closed reads nothing but the
 *         cart's rows, and that the drawer is read when it is opened.
 *
 *   php tests/modules/cart-module-suite.php joomla=<docroot>   (from the repository: CM1, CM2, CM4, CM5; CM3 SKIPs)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/cart-module-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
}

// The code the arms read and run: the repository's, or the installed copies this suite belongs to.
$sources = $installed
    ? ['admin' => $component, 'site' => JPATH_SITE . '/components/com_alfa', 'module' => JPATH_SITE . '/modules/mod_alfa_cart',
        'script' => JPATH_ROOT . '/media/mod_alfa_cart/js/cart.js']
    : ['admin' => $component . '/administrator', 'site' => $component . '/site', 'module' => $component . '/modules/mod_alfa_cart',
        'script' => $component . '/modules/mod_alfa_cart/media/js/cart.js'];
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $sources['admin'] . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $sources['site'] . '/src');
\JLoader::registerNamespace('Alfa\\Module\\AlfaCart\\Site', $sources['module'] . '/src');
$moduleLanguage = $installed ? JPATH_SITE . '/language/en-GB/mod_alfa_cart.ini' : $sources['module'] . '/language/en-GB/mod_alfa_cart.ini';

use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Module\AlfaCart\Site\Helper\AlfaCartHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

$pass = 0;
$fail = 0;
$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ",
        json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
};

echo "The cart module's prices follow the visitor's user group\n", str_repeat('=', 70), "\n";

// ── CM1 ─────────────────────────────────────────────────────────────────────
echo "CM1 the settings\n";
$manifest = simplexml_load_file($sources['module'] . '/mod_alfa_cart.xml');
$words = parse_ini_file($moduleLanguage, false, INI_SCANNER_RAW) ?: [];
$settings = [];
$shapes = [];

foreach ($manifest ? $manifest->xpath('//fieldset[@name="price_display"]//field[@name]') : [] as $field) {
    $name = (string) $field['name'];
    $settings[] = $name;
    $choices = [];

    foreach ($field->option as $option) {
        $choices[] = [(string) $option['value'], (string) $option];
    }

    $shapes[$name] = [(string) $field['type'], (string) $field['default'], $choices, (string) ($field['showon'] ?? '')];
}

$check('[CM1] ★ the module\'s price settings are the shop\'s thirteen, by name', [count($settings), array_values(array_diff(PriceSettings::FIELDS, $settings)), array_values(array_diff($settings, PriceSettings::FIELDS))], [13, [], []]);
$want = [];

foreach (PriceSettings::FIELDS as $name) {
    $price = str_ends_with($name, '_label') ? substr($name, 0, -\strlen('_label')) : '';
    $want[$name] = ['list', '', [['', 'MOD_ALFA_CART_PRICE_AS_GROUP'], ['1', 'JSHOW'], ['0', 'JHIDE']], $price === '' ? '' : $price . '!:0'];
}

ksort($shapes);
ksort($want);
$check('[CM1] ★ each a list: "As the visitor\'s user group" first and by default (stored empty), then Show and Hide; a label setting shows while its price is not hidden', $shapes, $want);
$check('[CM1] the choice and the settings\' note say it in words', [
    $words['MOD_ALFA_CART_PRICE_AS_GROUP'] ?? '',
    str_contains((string) ($words['MOD_ALFA_CART_PRICE_NOTE_DESC'] ?? ''), 'user group'),
], ['As the visitor\'s user group', true]);

// ── CM2 ─────────────────────────────────────────────────────────────────────
echo "CM2 the one rule\n";
$base = array_fill_keys(PriceSettings::FIELDS, 1);
$base['tax_amount_show'] = 0;
$own = ['base_price_show' => '', 'tax_amount_show' => '1', 'final_price_show' => '0', 'final_price_show_label' => 0, 'discount_amount_show' => null, 'other' => '0'];
$merged = PriceSettings::merge(own: $own, base: $base);
$check('[CM2] ★ an own 0 or 1 goes over the inherited display; an empty, null or missing value takes it; other keys are ignored', [
    $merged['base_price_show'], $merged['tax_amount_show'], $merged['final_price_show'], $merged['final_price_show_label'],
    $merged['discount_amount_show'], $merged['price_breakdown_show'], array_keys($merged) === PriceSettings::FIELDS,
], [1, 1, 0, 0, 1, 1, true]);
$helper = (string) file_get_contents($sources['module'] . '/src/Helper/AlfaCartHelper.php');
$script = (string) file_get_contents($sources['script']);
$root = (string) file_get_contents($sources['module'] . '/tmpl/default.php');
$check('[CM2] ★ the module\'s settings are that rule over the visitor\'s display, in one place; no builder of its own', [
    substr_count($helper, 'PriceSettings::merge(own: $params->toArray(), base: PriceSettings::get())'),
    substr_count($helper, 'PriceSettings::make('),
], [1, 0]);
$check('[CM2] ★ every AJAX answer (the reading, the count and the quantity change) draws with the asking instance\'s settings: the script sends its root\'s id with each request', [
    substr_count($helper, 'self::instanceParams('),
    substr_count($helper, "ModuleHelper::getModule('mod_alfa_cart')"),
    substr_count($script, "&module_id=' + moduleId"),
    str_contains($script, "const moduleId = encodeURIComponent(cartOuter.dataset.moduleId || '0');"),
    str_contains($root, 'data-module-id="<?php echo (int) $module->id; ?>"'),
], [3, 1, 2, true, true]);

// ── CM4 ─────────────────────────────────────────────────────────────────────
echo "CM4 the drawer's totals are the cart page's\n";
$view = (string) file_get_contents($sources['site'] . '/src/View/Cart/HtmlView.php');
$model = (string) file_get_contents($sources['site'] . '/src/Model/CartModel.php');
$dispatcher = (string) file_get_contents($sources['module'] . '/src/Dispatcher/Dispatcher.php');
$totalsLayout = (string) file_get_contents($sources['module'] . '/tmpl/default_totals.php');
$itemsLayout = (string) file_get_contents($sources['module'] . '/tmpl/default_items.php');
$checkout = (string) file_get_contents($sources['site'] . '/src/Service/Cart/CheckoutCart.php');
$service = (string) file_get_contents($sources['site'] . '/src/Service/Cart/CartService.php');
$factory = (string) file_get_contents($sources['site'] . '/src/Service/Cart/CartSnapshotFactory.php');
$check('[CM4] ★ the drawer reads the cart\'s money as the cart page settles it: opened for checkout, the same place bound and the chosen methods reconciled, at the place the checkout holds for the visitor\'s account', [
    str_contains($view, "CartService::ambient()->openCheckout()") && str_contains($view, '$reading->settle($model->getDeliveryPlaceId())'),
    str_contains($model, 'return CheckoutAddress::place(userId: $this->currentUserId());') && str_contains($model, 'return (int) Factory::getApplication()->getIdentity()?->id;'),
    str_contains($helper, '$checkout = $service->openCheckout();') && str_contains($helper, 'return $checkout->isEmpty() ? null : $checkout->settleMoney(self::place());'),
    str_contains($helper, 'return CheckoutAddress::place(userId: (int) Factory::getApplication()->getIdentity()?->id);'),
    // settle() and settleMoney() start alike (the place bound, the methods reconciled), and both readings take the one
    // set of totals: from() and plain() are the same reading, with offers or without.
    substr_count($checkout, '$this->bind(placeId: $placeId);'),
    str_contains($checkout, '$this->cart->computation->bindDeliveryPlace($placeId);') && str_contains($checkout, '$this->cart->reconciliation->reconcile();'),
    [substr_count($factory, 'return $this->reading($state, $computation, true, $paymentViews, $shipmentViews);'), substr_count($factory, 'return $this->reading($state, $computation, false);')],
], [true, true, true, true, 2, true, [1, 1]]);
$check('[CM4] ★ when the drawer is opened and after a quantity change in it; the page itself reads no money', [
    substr_count($helper, '$snapshot = self::reading();'),
    str_contains($helper, 'setLineQuantity((int) $lineId, (int) $quantity, self::place());') && str_contains($helper, '$snapshot = $outcome->snapshot;'),
    str_contains($service, 'snapshot: $checkout->isEmpty() ? null : $checkout->settleMoney($placeId),'),
    str_contains($dispatcher, "\$data['counts'] = AlfaCartHelper::counts();") && str_contains($dispatcher, "\$data['snapshot'] = null;"),
    substr_count($dispatcher . $helper, '->summary('),
], [1, true, true, true, 0]);
$check('[CM4] ★ its totals are the cart\'s own summary rows of that reading, with the place note, and no remove button', [
    str_contains($itemsLayout, "require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_totals');"),
    str_contains($totalsLayout, 'CartSummary::rows(') && str_contains($totalsLayout, 'totals: $snapshot->totals,') && str_contains($totalsLayout, 'shippingAwaitsChoice: $snapshot->shippingAwaitsChoice(),'),
    str_contains($totalsLayout, 'CartPricedAt::place($snapshot->placeId)') && str_contains($totalsLayout, "Text::sprintf('COM_ALFA_CART_PRICED_AT'"),
    str_contains($totalsLayout, 'removeCoupon') || str_contains($totalsLayout, '<form'),
], [true, true, true, false]);

// One reading made in memory, drawn by the drawer's totals and by the cart page's summary layout.
\Joomla\CMS\Factory::$language = \Joomla\CMS\Language\Language::getInstance('en-GB');
require_once \dirname(__DIR__) . '/harness/Components.php';
$shopOptions = new \Joomla\CMS\Component\ComponentRecord(['option' => 'com_alfa', 'enabled' => 1]);
$shopOptions->setParams(new Registry([]));
Components::set(['com_alfa' => $shopOptions]);
$euro = \Alfa\Component\Alfa\Site\Service\Pricing\Currency::fromDatabase((object) [
    'id' => 0, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => '€', 'decimal_place' => 2,
    'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number} {symbol}',
]);
$money = static fn (string $amount): \Alfa\Component\Alfa\Site\Service\Pricing\Money => \Alfa\Component\Alfa\Site\Service\Pricing\Money::of($amount, $euro);
$reading = static function (int $shipmentId, string $benefit) use ($money, $euro): \Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot {
    $fee = (object) ['label' => 'Cash on delivery fee', 'amount_tax_incl_money' => $money('2.00')];
    $rule = new \Alfa\Component\Alfa\Site\Service\CartRules\AppliedCartRule(
        // A rule with no code: a coded rule's row carries the cart page's remove form, whose address only a site's
        // router writes; the drawer's layout holds no form at all (checked above).
        id: 1, name: 'Spring offer', code: null, discountClass: 'cart', action: 'percent', discountTaxIncl: $money('3.00'), discountTaxExcl: $money('2.42'),
    );

    return new \Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot(
        cartId: 7, lines: [(object) ['id' => 1]], itemCount: 1, quantity: 2, isVirtual: false, currency: $euro,
        totals: new \Alfa\Component\Alfa\Site\Service\Cart\CartTotalsView(
            goods: $money('100.00'), goodsExcl: $money('80.65'), beforeDiscount: $money('120.00'), tax: $money('19.35'), discount: $money('20.00'),
            shipment: $money($benefit === 'free_shipping' ? '0.00' : '5.00'), shipmentGross: $money('5.00'),
            shippingBenefit: (object) ['benefit' => $benefit, 'cost' => '5.00'],
            contributions: [$fee], grand: $money('104.00'), grandExcl: $money('83.87'),
        ),
        rules: new \Alfa\Component\Alfa\Site\Service\Cart\CartRulesView(applied: [$rule], codes: [], progress: [], total: $money('3.00')),
        offers: null, customer: new User(), placeId: null, shipmentId: $shipmentId,
    );
};
/** The rows a drawing holds: type, label, struck figure and amount, the words of a form left out. */
$rowsOf = static function (string $html, string $prefix): array {
    $dom = new \DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    $xpath = new \DOMXPath($dom);
    $rows = [];

    foreach ($xpath->query('//form') ?: [] as $form) {
        $form->parentNode?->removeChild($form);
    }

    foreach ($xpath->query("//div[contains(concat(' ', @class, ' '), ' {$prefix}-row ')]") ?: [] as $row) {
        $class = $row instanceof \DOMElement ? $row->getAttribute('class') : '';
        $type = preg_replace('/^.*\b' . $prefix . '-(?!row\b)([\w-]+).*$/', '$1', $class);
        $was = trim((string) $xpath->evaluate('string(.//del)', $row));
        $amount = trim(str_replace($was, '', (string) $xpath->evaluate('string(.//dd)', $row)));
        $rows[] = [$type, trim((string) $xpath->evaluate('string(.//dt)', $row)), $was, preg_replace('/\s+/u', ' ', $amount)];
    }

    return $rows;
};
$drawn = [];

foreach (['chosen' => [3, 'none'], 'to choose' => [0, 'none'], 'free' => [3, 'free_shipping']] as $case => [$shipmentId, $benefit]) {
    $snapshot = $reading($shipmentId, $benefit);
    $drawer = (static function (\Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot $snapshot, string $file): string {
        ob_start();
        include $file;

        return (string) ob_get_clean();
    })($snapshot, $sources['module'] . '/tmpl/default_totals.php');
    $cartPage = (static function (array $displayData, string $file): string {
        ob_start();
        include $file;

        return (string) ob_get_clean();
    })(['rows' => \Alfa\Component\Alfa\Site\Service\Cart\CartSummary::rows(
        totals: $snapshot->totals,
        rules: $snapshot->rules,
        currency: $snapshot->currency,
        shippingAwaitsChoice: $snapshot->shippingAwaitsChoice(),
    ), 'label' => 'Cart totals'], $sources['site'] . '/layouts/cart/summary.php');
    $drawn[$case] = [$rowsOf($drawer, 'totals'), $rowsOf($cartPage, 'summary')];
}

$check('[CM4] ★ drawn from one reading, the drawer\'s totals and the cart page\'s summary hold the same rows, labels, struck figures and amounts (chosen shipping, shipping still to choose, free shipping)',
    array_map(static fn (array $one): array => [$one[0] === $one[1], \count($one[0])], $drawn),
    ['chosen' => [true, 7], 'to choose' => [true, 7], 'free' => [true, 7]]);
echo '  note the rows drawn (chosen shipping): ', json_encode($drawn['chosen'][0], JSON_UNESCAPED_UNICODE), "\n";

// ── CM5 ─────────────────────────────────────────────────────────────────────
echo "CM5 the drawer runs no display event of a method\n";
$body = static function (string $class, string $method): string {
    $reflection = new \ReflectionMethod($class, $method);
    $lines = file((string) $reflection->getFileName()) ?: [];

    return implode('', \array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
};
$money = $body(\Alfa\Component\Alfa\Site\Service\Cart\CheckoutCart::class, 'settleMoney');
$settled = $body(\Alfa\Component\Alfa\Site\Service\Cart\CheckoutCart::class, 'settle');
$module = '';

foreach (array_merge([$sources['module'] . '/src/Helper/AlfaCartHelper.php', $sources['module'] . '/src/Dispatcher/Dispatcher.php'], glob($sources['module'] . '/tmpl/*.php') ?: []) as $file) {
    $module .= (string) file_get_contents($file);
}

$check('[CM5] ★ the drawer\'s reading settles the money only: the place bound and the methods reconciled, then the plain reading; the methods\' plugins are not asked what to show (onCartView) and declare nothing (assets), as the cart page\'s settle() asks them', [
    str_contains($money, '$this->bind(placeId: $placeId);') && str_contains($money, 'return $this->snapshots->plain($this->cart->hydrator->current(), $this->cart->computation);'),
    preg_match('/plugins|methodViews|declareAssets|->from\(/', $money),
    [substr_count($settled, "methodViews('payment'"), substr_count($settled, "methodViews('shipment'")],
], [true, 0, [1, 1]]);
$check('[CM5] ★ the module asks for no other reading: no settle(), checkout(), read() or summary(), no method assets declared, no method views', array_map(
    static fn (string $call): int => substr_count($module, $call),
    ['->settle(' => '->settle(', '->checkout(' => '->checkout(', '->read(' => '->read(', '->summary(' => '->summary(', 'declareAssets' => 'declareAssets', 'methodViews' => 'methodViews'],
), ['->settle(' => 0, '->checkout(' => 0, '->read(' => 0, '->summary(' => 0, 'declareAssets' => 0, 'methodViews' => 0]);
$presenter = (string) file_get_contents($sources['site'] . '/src/Service/Cart/CartLinePresenter.php');
$hydrator = (string) file_get_contents($sources['site'] . '/src/Service/Cart/CartHydrator.php');
$line = (string) file_get_contents($sources['module'] . '/tmpl/default_line.php');
$check('[CM5] ★ the display events a reading does run are its lines\' own surfaces (a field\'s onCartItemView, a feature\'s onCartItemDisplay), which the drawer draws on each line; its products are read with no display event (plugin.layouts off)', [
    str_contains($presenter, "new CartItemViewEvent('onCartItemView'") && str_contains($presenter, "new CartItemDisplayEvent('onCartItemDisplay'"),
    str_contains($line, '$surfaces = $cartItem->surfaces[CartSurface::Main->value] ?? [];') && str_contains($line, "Layout::render(\$surface['layout'], \$surface['layoutData'], \$surface['layoutPluginType'], \$surface['layoutPluginName'])"),
    str_contains($hydrator, "\$itemsModel->setState(property: 'plugin.layouts', value: false);"),
], [true, true, true]);

// ── CM3 ─────────────────────────────────────────────────────────────────────
if (!$installed) {
    echo "  SKIP [CM3] the groups' displays and two instances need a site: run the installed copy\n";
    echo "\ncart module: {$pass} passed, {$fail} failed\n";
    exit($fail > 0 ? 1 : 0);
}

echo "CM3 the visitor's group, and the instance's own choice\n";
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
MailOff::engage();

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);
$before = $census();
$guestGroup = (int) ComponentHelper::getParams('com_users')->get('guest_usergroup', 9);
$memberGroup = (int) ComponentHelper::getParams('com_users')->get('new_usertype', 2);
$public = 1;

// A display for each group, every setting stated, so what a visitor sees is that display whatever the Options say.
$guestDisplay = array_combine(PriceSettings::FIELDS, [1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 1, 0, 0]);
$memberDisplay = array_combine(PriceSettings::FIELDS, [0, 0, 1, 1, 1, 1, 0, 0, 1, 1, 0, 1, 1]);
$result = ['error' => 'not run'];

// The groups' displays and the modules in this process's copies, sealed: the run's rows are written there alone.
ProcessSeam::engage($db, 'alfa_usergroups', 'modules');
ProcessSeam::seal();

try {
    $display = static function (int $groupId, ?array $settings) use ($db): void {
        $enable = $settings === null ? '0' : '1';
        $json = json_encode((object) ($settings ?? []));
        $exists = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_usergroups') . ' WHERE usergroup_id = ' . $groupId)->loadResult() > 0;

        if ($exists) {
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_usergroups') . ' SET prices_enable = ' . $db->quote($enable)
                . ', prices_display = ' . $db->quote($json) . ' WHERE usergroup_id = ' . $groupId)->execute();
        } else {
            $row = (object) ['usergroup_id' => $groupId, 'prices_enable' => $enable, 'prices_display' => $json];
            $db->insertObject('#__alfa_usergroups', $row);
        }
    };
    // Only the two groups have displays of their own; every other group follows the Options, Public among them.
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_usergroups') . " SET prices_enable = '0'")->execute();
    $display($public, null);
    $display($guestGroup, $guestDisplay);
    $display($memberGroup, $memberDisplay);

    // A signed-in customer of the members' group: an account object holding that group and Public, as Joomla
    // authorises a member (its id is the run's own and never stored).
    $member = new class ($memberGroup, $public) extends User {
        public function __construct(private readonly int $memberGroup, private readonly int $publicGroup)
        {
            parent::__construct();
            $this->id = 900000000 + random_int(1, 99999);
            $this->guest = 0;
        }

        public function getAuthorisedGroups()
        {
            return [$this->publicGroup, $this->memberGroup];
        }
    };
    $as = static function (User $visitor, array $params) use ($app): array {
        $app->loadIdentity($visitor);

        return AlfaCartHelper::buildPriceSettings(new Registry($params));
    };
    $inheritAll = array_fill_keys(PriceSettings::FIELDS, '');

    // Two instances of the module, as Joomla stores them: one leaving every setting to the group, one hiding the final
    // price and showing the tax.
    $instance = static function (string $title, array $params) use ($db): int {
        $row = (object) [
            'title' => $title, 'note' => '', 'content' => '', 'ordering' => 0, 'position' => 'cm3-run',
            'published' => 1, 'module' => 'mod_alfa_cart', 'access' => 1, 'showtitle' => 0,
            'params' => json_encode($params), 'client_id' => 0, 'language' => '*',
        ];
        $db->insertObject('#__modules', $row, 'id');

        return (int) $row->id;
    };
    $first = $instance('CM3 inherit', $inheritAll);
    $second = $instance('CM3 own', ['final_price_show' => '0', 'tax_amount_show' => '1'] + $inheritAll);
    $askedBy = static function (int $id): array {
        return AlfaCartHelper::buildPriceSettings(AlfaCartHelper::instanceParams(new Input(['module_id' => (string) $id])) ?? new Registry());
    };
    $app->loadIdentity(new User(0));

    $result = [
        'guest' => $as(new User(0), []),
        'guestEmpty' => $as(new User(0), $inheritAll),
        'guestOwn' => $as(new User(0), ['tax_amount_show' => '0', 'final_price_show_label' => '1', 'base_price_show' => ''] + $inheritAll),
        'member' => $as($member, $inheritAll),
        'memberOwn' => $as($member, ['final_price_show' => '1'] + $inheritAll),
        'firstAsked' => (static function () use ($app, $askedBy, $first): array {
            $app->loadIdentity(new User(0));

            return $askedBy($first);
        })(),
        'secondAsked' => $askedBy($second),
    ];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
} finally {
    ProcessSeam::unseal();
    $app->loadIdentity(new User(0));
}

// A display is a map: its settings by name, in whatever order each was made.
$map = static function (array $display): array {
    ksort($display);

    return $display;
};

if (isset($result['error'])) {
    $check('[CM3] the run reached its arms', $result['error'], 'no Throwable');
} else {
    $check('[CM3] ★ a guest sees the guest group\'s display in the module, every setting left to the group', $map($result['guest']), $map($guestDisplay));
    $check('[CM3] ★ settings saved as "As the visitor\'s user group" (empty) follow the group', $map($result['guestEmpty']), $map($guestDisplay));
    $check('[CM3] ★ an instance\'s own Hide and Show go over the group for those settings alone', $map($result['guestOwn']),
        $map(['tax_amount_show' => 0, 'final_price_show_label' => 1] + $guestDisplay));
    $check('[CM3] ★ a signed-in customer of Registered sees Registered\'s display', $map($result['member']), $map($memberDisplay));
    $check('[CM3] ★ and the instance\'s own Show over it', $map($result['memberOwn']), $map(['final_price_show' => 1] + $memberDisplay));
    $check('[CM3] ★ two instances on one page, each read by its id as its AJAX answer reads it, keep their own', [$map($result['firstAsked']), $map($result['secondAsked'])],
        [$map($guestDisplay), $map(['final_price_show' => 0, 'tax_amount_show' => 1] + $guestDisplay)]);
}

$check('[T1] ★ no row of the shop\'s changed, and nothing written outside this process\'s copies', ProcessSeam::untouched(), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\ncart module: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

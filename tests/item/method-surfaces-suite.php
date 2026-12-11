<?php

/**
 * THE PRODUCT PAGE'S PAYMENT AND SHIPPING METHODS BLOCKS: CORE DRAWS EACH METHOD'S ROW, ITS PLUGIN ADDS BELOW IT.
 *
 * MethodSurfaces::collect() builds the product page's methods blocks into the page's slots: for each method of a
 * block, core's row (the layout methods.item: its image, its title, the description the shop wrote), then what its
 * plugin adds below it in the place its onItemView event offers, and the other places the event offers (beside the
 * title, next to add to cart). The owner's decision 1 of 11 Dec, its e (the administrator's description shows
 * wherever the title shows) and the ruling G2: a plugin adds to a method's row, never in place of it.
 *
 *   [MS1] ★ each method of the block, in order: core's row (methods.item, the method and its image), then what its
 *         plugin added in the methods place, right below it; a plugin that sets the methods place does not take the
 *         row's place, and a plugin that sets nothing leaves the row alone; payment and shipping alike.
 *   [MS2] ★ the other places a plugin asked for (beside the title, next to add to cart) go to their own slots; while
 *         the product sells nothing online, the buy area's places (next to add to cart, the buy form) take nothing
 *         of a plugin, and the title's still does.
 *   [MS3] ★ the item holds the slots as a read-only map after each method, so the next method's plugin reads what the
 *         earlier ones contributed; the slots the page had before (the fields') are kept, first.
 *   [MS4] a plugin that asks for a redirect stops the collection: the redirect is answered, nothing after it is
 *         asked.
 *   [MS5] the product view collects through it, once for both kinds, with no loop or row of its own; the two
 *         events say core draws the row and the plugin adds below it, and so does the layout of a row.
 *   [MS6] ★ a plugin declares where it draws by implementing the display handler in its own class (the owner's
 *         decision 1d, the ruling on the declaration): AlfaPluginHelper::implementsOwn() answers yes for a handler
 *         its class implements, one a base of its own implements, an anonymous plugin's, and no for the empty
 *         defaults of Alfa's bases, which the core therefore never asks; the product view asks through draws().
 *   [MS7] ★ a method's switch for the product page governs the block alone (the ruling R2): the block, and a code
 *         without a number on a product page, keep to the methods set to show there; a code that names a method by its
 *         number shows it whatever its switch, while it applies; a number no method that applies has shows nothing;
 *         in a text of no product every method that applies shows; a switched-off method gets no row in the block
 *         and its plugin is not asked; the text codes and ProductMethods::of() read it so.
 *   [MS8] ★ a method's description goes where its title goes on the storefront (the ruling R4): core's row of a block
 *         prints its image, its title and its description; the codes print it ({apayment 2} through the row,
 *         show=content alone), and so do the checkout's choice of methods and the order builder's; every one of these
 *         prints it through ProductMethods::descriptionHtml(), escaped, its line breaks kept, nothing for a method
 *         without one.
 *   [MS9] ★ the item's lists of methods hold the block's, as before 2.3.0 (the ruling on F4 of the display's review):
 *         the product model judges every method that applies, keyed by number (ProductMethods::judge()); the page keeps
 *         the block's in $item->payment_methods, still keyed by number, before any plugin is asked; a code that names
 *         a switched-off method by its number finds it, with its image, through ProductMethods::of(), which reads what
 *         the model judged and never the item's lists; a product the model did not read has no methods there.
 *
 * Joomla's libraries with no database: the methods, the images and the plugins are stand-ins given to the one call; the
 * events, the places and the descriptors are the component's own.
 *
 *   php tests/item/method-surfaces-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/method-surfaces-suite.php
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
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
// The repository's root, or the installed component's administrator folder, which holds the tests.
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$siteRoot = $installed ? $docroot . '/components/com_alfa' : $component . '/site';
$adminRoot = $installed ? $component : $component . '/administrator';

if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($siteRoot . '/src/Service/Catalog/MethodSurfaces.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}, or no component's sources: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot);
require $docroot . '/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminRoot . '/src');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteRoot . '/src');

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Event\Payments\ItemViewEvent as PaymentsItemViewEvent;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Service\Catalog\MethodSurfaces;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

/** A method that applies to the product: its number, its plugin, and its own switch for the product page. */
$method = static fn (int $id, string $type, bool $shown = true): object => (object) ['id' => $id, 'type' => $type, 'name' => 'Method ' . $id, 'description' => 'Said of ' . $id, 'show_on_product' => (int) $shown];

/** A product with these methods, and the slots its fields filled before. */
$product = static fn (array $payments, array $shipments, array $slots = []): object => (object) [
    'id' => 7,
    'payment_methods' => array_combine(array_map(static fn (object $m): int => $m->id, $payments), $payments),
    'shipment_methods' => array_combine(array_map(static fn (object $m): int => $m->id, $shipments), $shipments),
    'surfaces' => new SurfaceMap($slots),
];

/**
 * What a slot holds, in short: core's row as row:<method id>, a plugin's part as <plugin>:<layout>, anything else as its
 * layout.
 *
 * @return list<string>
 */
$slot = static function (array $slots, ItemSurface $place): array {
    return array_map(static function (array $descriptor): string {
        if (($descriptor['layout'] ?? '') === 'methods.item') {
            return 'row:' . (int) ($descriptor['layoutData']['method']->id ?? 0);
        }

        return ($descriptor['layoutPluginName'] ?? '') !== '' ? $descriptor['layoutPluginName'] . ':' . $descriptor['layout'] : (string) $descriptor['layout'];
    }, $slots[$place->value] ?? []);
};

/** The plugins as the page asks them: what each element draws, the elements asked in order, the slots each saw. */
$asked = [];
$seen = [];
$plugins = static function (array $draws) use (&$asked, &$seen): Closure {
    return static function (string $group, string $type, object $event) use ($draws, &$asked, &$seen): void {
        $asked[] = $group . '/' . $type . '#' . (int) $event->getMethod()->id;
        $seen[] = array_map('count', (array) $event->getItem()->surfaces);

        foreach ($draws[$type] ?? [] as $place => $layout) {
            if ($place === 'redirect') {
                $event->setRedirectUrl('https://example.com/pay');

                continue;
            }

            $event->{$place}()->setLayout($layout)->setData(['method' => (int) $event->getMethod()->id]);
        }
    };
};

echo "The product page's payment and shipping methods blocks\n" . str_repeat('=', 70) . "\n";

// ── MS1 ─────────────────────────────────────────────────────────────────────
echo "MS1 core's row, then what the plugin adds below it\n";
$item = $product([$method(1, 'card'), $method(2, 'standard'), $method(3, 'card')], [$method(5, 'courier'), $method(6, 'standard')]);
$images = ['payment' => [1 => (object) ['path' => 'images/card.png']], 'shipment' => []];
$collected = MethodSurfaces::collect(
    item: $item,
    slots: [],
    images: $images,
    ask: $plugins(['card' => ['paymentMethods' => 'default_item_view'], 'courier' => ['shipmentMethods' => 'eta']]),
    sellsOnline: true,
);
$check('[MS1] ★ the payment block: each method\'s row, then its plugin\'s part right below it; a plugin that draws nothing leaves the row alone', $slot($collected['slots'], ItemSurface::PaymentMethods), [
    'row:1', 'card:default_item_view', 'row:2', 'row:3', 'card:default_item_view',
]);
$check('[MS1] ★ the shipping block likewise', $slot($collected['slots'], ItemSurface::ShipmentMethods), ['row:5', 'courier:eta', 'row:6']);
$first = $collected['slots'][ItemSurface::PaymentMethods->value][0] ?? [];
$check('[MS1] core\'s row is the layout methods.item with the method and its image, none for a method without one', [
    $first['layout'] ?? null, (int) ($first['layoutData']['method']->id ?? 0), $first['layoutData']['image'] ?? null,
    \array_key_exists('image', $collected['slots'][ItemSurface::PaymentMethods->value][2]['layoutData'] ?? []) ? $collected['slots'][ItemSurface::PaymentMethods->value][2]['layoutData']['image'] : 'none',
], ['methods.item', 1, $images['payment'][1], null]);

// ── MS2 ─────────────────────────────────────────────────────────────────────
echo "MS2 the other places a plugin asks for\n";
$draws = ['card' => ['title' => 'badge', 'nearAddToCart' => 'instalments', 'paymentMethods' => 'default_item_view']];
$selling = MethodSurfaces::collect(item: $product([$method(1, 'card')], []), slots: [], images: [], ask: $plugins($draws), sellsOnline: true);
$check('[MS2] ★ beside the title and next to add to cart, each in its own slot', [$slot($selling['slots'], ItemSurface::Title), $slot($selling['slots'], ItemSurface::NearAddToCart)], [['card:badge'], ['card:instalments']]);
$catalogue = MethodSurfaces::collect(item: $product([$method(1, 'card')], []), slots: [], images: [], ask: $plugins($draws), sellsOnline: false);
$check('[MS2] ★ selling nothing online, the buy area takes nothing of a plugin; the title and the method\'s row with its part stay', [
    $slot($catalogue['slots'], ItemSurface::NearAddToCart), $slot($catalogue['slots'], ItemSurface::Title), $slot($catalogue['slots'], ItemSurface::PaymentMethods),
], [[], ['card:badge'], ['row:1', 'card:default_item_view']]);

// ── MS3 ─────────────────────────────────────────────────────────────────────
echo "MS3 the item's map after each method\n";
$asked = [];
$seen = [];
$item = $product([$method(1, 'card'), $method(2, 'card')], [], [ItemSurface::Title->value => [['layout' => 'field.badge', 'layoutPluginName' => '', 'layoutPluginType' => '', 'layoutData' => [], 'showon' => '']]]);
$mapped = MethodSurfaces::collect(item: $item, slots: (array) $item->surfaces, images: [], ask: $plugins(['card' => ['paymentMethods' => 'part']]), sellsOnline: true);
$check('[MS3] ★ the next method\'s plugin reads what the earlier ones contributed; the fields\' slots are kept, first', [
    $seen,
    $item->surfaces instanceof SurfaceMap,
    $slot($mapped['slots'], ItemSurface::Title),
    $slot((array) $item->surfaces, ItemSurface::PaymentMethods),
], [
    [[ItemSurface::Title->value => 1], [ItemSurface::Title->value => 1, ItemSurface::PaymentMethods->value => 2]],
    true,
    ['field.badge'],
    ['row:1', 'card:part', 'row:2', 'card:part'],
]);

// ── MS4 ─────────────────────────────────────────────────────────────────────
echo "MS4 a redirect\n";
$asked = [];
$redirected = MethodSurfaces::collect(item: $product([$method(1, 'gateway'), $method(2, 'card')], [$method(5, 'courier')]), slots: [], images: [], ask: $plugins(['gateway' => ['redirect' => '']]), sellsOnline: true);
$check('[MS4] a plugin that asks for a redirect stops the collection: the redirect is answered, nothing after it is asked', [
    $redirected['redirect'] instanceof PaymentsItemViewEvent ? $redirected['redirect']->getRedirectUrl() : null,
    $asked,
], ['https://example.com/pay', ['alfa-payments/gateway#1']]);

// ── MS5 ─────────────────────────────────────────────────────────────────────
echo "MS5 the view, the events and the row's layout\n";
$view = (string) file_get_contents($siteRoot . '/src/View/Item/HtmlView.php');
$check('[MS5] the product view collects through MethodSurfaces once, for both kinds, with no loop or row of its own', [
    substr_count($view, 'MethodSurfaces::collect('),
    str_contains($view, "foreach (\$this->item->payment_methods") || str_contains($view, "foreach (\$this->item->shipment_methods"),
    str_contains($view, 'function methodDescriptor(') || str_contains($view, 'function appendMethodSurfaces('),
], [1, false, false]);
$events = [
    (string) file_get_contents($adminRoot . '/src/Event/Payments/ItemViewEvent.php'),
    (string) file_get_contents($adminRoot . '/src/Event/Shipments/ItemViewEvent.php'),
];
$row = (string) file_get_contents($siteRoot . '/layouts/methods/item.php');
$check('[MS5] the two events say core draws the row and the plugin adds below it, never in its place; so does the row\'s layout', [
    array_map(static fn (string $text): bool => str_contains($text, 'Core always draws the row') && !str_contains($text, 'in place of core'), $events),
    str_contains($row, 'never takes its place') && !str_contains($row, 'this one is not drawn for it'),
], [[true, true], true]);

// ── MS6 ─────────────────────────────────────────────────────────────────────
echo "MS6 a plugin draws where its own class implements the handler\n";
// Probes of the run's own, made when this arm runs: one that draws nowhere, one that draws on the product page, one
// whose own base draws in the cart.
eval(<<<'PHP'
    namespace MethodSurfacesProbes;

    use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
    use Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin;

    final class Quiet extends ShipmentsPlugin
    {
        public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
        {
        }
    }

    final class DrawsOnPage extends ShipmentsPlugin
    {
        public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
        {
        }

        public function onItemView($event): void
        {
        }
    }

    abstract class VendorBase extends ShipmentsPlugin
    {
        public function onCartView($event): void
        {
        }
    }

    final class FromVendor extends VendorBase
    {
        public function onCalculateShippingCost(CalculateShippingCostEvent $event): void
        {
        }
    }
    PHP);
$probe = static fn (string $class): \Joomla\CMS\Extension\PluginInterface => (new ReflectionClass($class))->newInstanceWithoutConstructor();
$anonymous = new class () extends \Alfa\Component\Alfa\Administrator\Plugin\ShipmentsPlugin {
    public function __construct()
    {
    }

    public function onCalculateShippingCost(\Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent $event): void
    {
    }

    public function onItemView($event): void
    {
    }
};
$own = static fn (\Joomla\CMS\Extension\PluginInterface $instance): array => array_map(
    static fn (string $event): bool => \Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper::implementsOwn($instance, $event),
    ['onItemView' => 'onItemView', 'onCartView' => 'onCartView', 'onCartViewAssets' => 'onCartViewAssets', 'onCalculateShippingCost' => 'onCalculateShippingCost'],
);
$check('[MS6] ★ its own class implements: none, the product page\'s, its own base\'s cart panel, an anonymous plugin\'s product page; never a base\'s empty default', [
    $own($probe('MethodSurfacesProbes\\Quiet')), $own($probe('MethodSurfacesProbes\\DrawsOnPage')), $own($probe('MethodSurfacesProbes\\FromVendor')), $own($anonymous),
], [
    ['onItemView' => false, 'onCartView' => false, 'onCartViewAssets' => false, 'onCalculateShippingCost' => true],
    ['onItemView' => true, 'onCartView' => false, 'onCartViewAssets' => false, 'onCalculateShippingCost' => true],
    ['onItemView' => false, 'onCartView' => true, 'onCartViewAssets' => false, 'onCalculateShippingCost' => true],
    ['onItemView' => true, 'onCartView' => false, 'onCartViewAssets' => false, 'onCalculateShippingCost' => true],
]);
$check('[MS6] the product view asks a method\'s plugin through draws()', [str_contains($view, '$plugins->draws($plugin, $event->getName())'), str_contains($view, '->declares(')], [true, false]);

// ── MS7 ─────────────────────────────────────────────────────────────────────
echo "MS7 the switch governs the block alone\n";
$applying = [$method(1, 'card'), $method(2, 'bank', false), $method(3, 'cod')];
$ids = static fn (array $methods): array => array_values(array_map(static fn (object $m): int => (int) $m->id, $methods));
$check('[MS7] ★ the block keeps to the methods set to show on the product page', $ids(ProductMethods::inBlock($applying)), [1, 3]);
$check('[MS7] ★ a code: by its number the method whatever its switch, a number that applies to none nothing; without a number the block\'s on a product page, every one in a text of no product', [
    $ids(ProductMethods::forCode(methods: $applying, id: 2, onProductPage: true)),
    $ids(ProductMethods::forCode(methods: $applying, id: 7, onProductPage: true)),
    $ids(ProductMethods::forCode(methods: $applying, id: 0, onProductPage: true)),
    $ids(ProductMethods::forCode(methods: $applying, id: 0, onProductPage: false)),
], [[2], [], [1, 3], [1, 2, 3]]);
$asked = [];
$switched = MethodSurfaces::collect(item: $product($applying, []), slots: [], images: [], ask: $plugins(['bank' => ['paymentMethods' => 'part']]), sellsOnline: true);
$check('[MS7] ★ a switched-off method gets no row in the block and its plugin is not asked', [$slot($switched['slots'], ItemSurface::PaymentMethods), $asked], [['row:1', 'row:3'], ['alfa-payments/card#1', 'alfa-payments/cod#3']]);
$variables = (string) file_get_contents($siteRoot . '/src/Service/Content/TextVariables.php');
$productMethods = (string) file_get_contents($siteRoot . '/src/Service/Catalog/ProductMethods.php');
$check('[MS7] the text codes choose through forCode(); ProductMethods::of() gives a product page every method that applies as the model judged them, with no switch of its own', [
    str_contains($variables, 'ProductMethods::forCode(methods: $methods, id: $token->id, onProductPage: $page !== null)'),
    str_contains($productMethods, 'return self::withImages(kind: $kind, methods: array_values($judged[$kind] ?? []));'),
    str_contains($productMethods, '$item->{$kind . \'_methods\'}'),
], [true, true, false]);

// ── MS8 ─────────────────────────────────────────────────────────────────────
echo "MS8 the description goes where the title goes\n";
$check('[MS8] ★ the description as every place prints it: escaped, its line breaks kept, its spaces around it dropped; nothing for none', [
    ProductMethods::descriptionHtml((object) ['description' => "  Pay on delivery.\nCash & <b>card</b>.  "]),
    ProductMethods::descriptionHtml((object) ['description' => '   ']),
    ProductMethods::descriptionHtml((object) []),
], ["Pay on delivery.<br />\nCash &amp; &lt;b&gt;card&lt;/b&gt;.", '', '']);
$printers = [
    'core\'s row' => $siteRoot . '/layouts/methods/item.php',
    'the codes' => $siteRoot . '/layouts/tokens/methods.php',
    'the checkout\'s payments' => $siteRoot . '/tmpl/cart/default_select_payment.php',
    'the checkout\'s shipping' => $siteRoot . '/tmpl/cart/default_select_shipment.php',
    'the order builder' => $adminRoot . '/tmpl/cart/default_methods.php',
];
$printing = [];

foreach ($printers as $where => $file) {
    $text = (string) file_get_contents($file);
    // One of its own: the description escaped by the file itself, whatever the call.
    $own = str_contains($text, 'htmlspecialchars($description') || preg_match('/(?:escape|htmlspecialchars)\(\s*(?:\(string\)\s*)?\(?\$[a-z]+->description/i', $text) === 1;
    $printing[$where] = [str_contains($text, 'ProductMethods::descriptionHtml('), $own];
}

$check('[MS8] ★ core\'s row, the codes, the checkout\'s choice and the order builder\'s each print the description through that one call, none on its own', $printing, array_fill_keys(array_keys($printers), [true, false]));
$row = (string) file_get_contents($printers['core\'s row']);
$check('[MS8] core\'s row prints the method\'s image, its title and its description', [
    str_contains($row, "Layout::render('methods.image', ['image' => \$displayData['image'] ?? null])"),
    str_contains($row, "htmlspecialchars(\$title, ENT_QUOTES, 'UTF-8')"),
    str_contains($row, '<p class="method-item-description"><?php echo $description; ?></p>'),
], [true, true, true]);

// ── MS9 ─────────────────────────────────────────────────────────────────────
echo "MS9 the item's lists hold the block's methods, the codes every method that applies\n";
// The request's published payment methods, as AlfaHelper's own cache holds them, open to every product and visitor:
// card and cod set to show on the product page, bank switched off. Bank's picture, as MediaHelper's memo of the request
// holds it.
$published = static fn (int $id, string $type, bool $shown): object => (object) [
    'id' => $id, 'type' => $type, 'name' => 'Method ' . $id, 'description' => '', 'show_on_product' => (int) $shown,
    'manufacturers' => '0', 'categories' => '0', 'excluded_categories' => '', 'usergroups' => '0', 'users' => '0',
    'places' => '0', 'shipments' => '0',
];
(new ReflectionProperty(AlfaHelper::class, 'loaded'))->setValue(null, [
    'payment' => [1 => $published(1, 'card', true), 2 => $published(2, 'bank', false), 3 => $published(3, 'cod', true)],
]);
// The block's two alone too, so a reading of the block in place of what applies fails here, not at the database.
(new ReflectionProperty(MediaHelper::class, 'mediaRead'))->setValue(null, ['payment|1,2,3|0|0' => [2 => [(object) ['path' => 'bank.webp']]], 'payment|1,3|0|0' => []]);
ProductMethods::forget();
$page = (object) ['id' => 7, 'categories' => [], 'manufacturers' => []];
$judged = ProductMethods::judge(item: $page, kind: 'payment', groups: [1], userId: 0);
// What the product model and then the page's view do with the lists.
$page->payment_methods = $judged;
$page->payment_methods = ProductMethods::inBlock($page->payment_methods);
$read = ProductMethods::of(kind: 'payment', item: $page);
$check('[MS9] ★ the model judges every method that applies, keyed by number; the page keeps the block\'s in its list, keyed by number', [
    array_keys($judged), array_keys($page->payment_methods),
], [[1, 2, 3], [1, 3]]);
$check('[MS9] ★ a code that names the switched-off method finds it, with its image, in what the model judged; the block\'s code keeps to the list\'s', [
    $ids($read),
    $ids(ProductMethods::forCode(methods: $read, id: 2, onProductPage: true)),
    $ids(ProductMethods::forCode(methods: $read, id: 0, onProductPage: true)),
    $read[1]->image->path ?? null,
], [[1, 2, 3], [2], [1, 3], 'bank.webp']);
$check('[MS9] a product the model did not read has no methods there, whatever its lists hold', ProductMethods::of(kind: 'payment', item: (object) ['id' => 8, 'payment_methods' => $judged]), []);
$model = (string) file_get_contents($siteRoot . '/src/Model/ItemModel.php');
$narrows = strpos($view, '$this->item->{$kind . \'_methods\'} = ProductMethods::inBlock(');
$check('[MS9] the model judges the lists; the view keeps the block\'s in them before the plugins are asked', [
    str_contains($model, '$data->{$kind . \'_methods\'} = ProductMethods::judge(item: $data, kind: $kind, groups: $customerGroups, userId: (int) $user->id);'),
    $narrows !== false && $narrows < (int) strpos($view, 'MethodSurfaces::collect('),
], [true, true]);
ProductMethods::forget();

echo "\nmethod surfaces: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

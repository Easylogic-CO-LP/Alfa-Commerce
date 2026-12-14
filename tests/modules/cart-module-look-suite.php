<?php

/**
 * THE CART MODULE'S LINE: ITS PICTURE, ITS NAME LINKED, ITS CHOICES, ITS CONTROLS, AND PRICES THAT ADAPT TO WHAT IS SHOWN.
 *
 * The owner's plan of 14 Dec, item 2: the module's own line layout and price block, in the module (tmpl/default_line.php
 * and tmpl/default_price.php): the picture at the start, the name linked to the product, the choices under it, the
 * shop's quantity and remove controls, and the prices: one figure when one is shown; the old price struck through
 * beside the new when discounted; labels at the start and amounts at the end when more are shown; no empty rows; unit
 * amounts as on the product page, and the line's total apart, labelled. Its own CSS, the module's variables, light and
 * dark.
 *
 *   [CL1] ★ the line and the price block are the module's own, found through ModuleHelper::getLayoutPath(); the
 *         quantity and remove are the shop's (cart.stepper, cart.line_remove) and nothing of them is copied; the
 *         block prints from the line's priced result with the shop's own unit figures, formatting and saving rule, its
 *         percent from getSavingsPercent(); a label its setting hides is still read out, and the struck figure is read
 *         as the price before the discount.
 *   [CL2] ★ drawn from results the shop's own engine prices in memory (10% off, 24% tax): one price shows one figure
 *         and no label; the price with tax before the discount and the final one show the old struck beside the new
 *         in one row; every setting shows a row each, labelled, the line's total apart for three pieces, and the
 *         breakdown; a discount the line does not have draws no row; a seven-digit amount for two pieces shows the
 *         final and the line's total; the picture is not read out, and the name is a link.
 *   [CL3] ★ measured in headless Chrome at 800 and 320 wide, light, dark and in a template that declares no scheme
 *         (the drawer from the right): no amount wraps, no line is wider than the drawer, a long one-word name wraps
 *         inside its column, the amounts of a line end at one edge, which is where its content ends, and every amount
 *         reads on the panel at 4.5 to 1 or more (a label and a struck figure at 3 to 1).
 *
 *   [CL4] ★ the whole panel, drawn by the module's own layout from a reading made in memory and measured in headless
 *         Chrome at 1280 wide and 700, 900 and 1200 high, with one, two and eight products, light and dark, opened in
 *         the middle (Zoom in and From top): as high as what it holds, up to nine tenths of the screen, and only past
 *         that its list scrolls; the header, the total and the checkout button are inside it and in sight, and the
 *         last product is reached. On a phone, upright or on its side, and opened from a side, the whole height. While
 *         it waits for the reading it keeps room for it, and an empty cart is as high as its words.
 *
 * The measurements run where Chrome is (tests/harness/HeadlessChrome.php); where it is not, CL1 and CL2 run, and the
 * suite's last line says "skipped: environment", exit 2 (skipped, never passed), unless a check failed (exit 1). No
 * database is read: the Options are the form's defaults (harness Components), the language files are read from the
 * repository or the site, and nothing is written but the measured pages, in the system temp folder, removed.
 *
 *   php tests/modules/cart-module-look-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/cart-module-look-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// The shop's layout helper and Joomla's module layout finder, standing in for the ones that ask a site's template:
// each draws the file this copy holds, as a site with no override of it does.

namespace Alfa\Component\Alfa\Site\Helper {
    final class Layout
    {
        /**
         * A shop layout (cart.stepper), drawn from this copy's site/layouts.
         *
         * @param string $layout The layout, dotted.
         * @param array|object $data Its display data.
         */
        public static function render(string $layout, array|object $data = [], string $pluginType = '', string $pluginName = ''): string
        {
            $displayData = (array) $data;
            ob_start();
            include \ALFA_LOOK_SITE_LAYOUTS . '/' . str_replace('.', '/', $layout) . '.php';

            return (string) ob_get_clean();
        }
    }
}

// The pictures and the checkout's address, which only a site's files and router give.

namespace Alfa\Module\AlfaCart\Site\Helper {
    final class AlfaCartHelper
    {
        /**
         * A picture for each line.
         *
         * @param list<object> $lines The cart's lines.
         *
         * @return array<int, string>
         */
        public static function pictures(array $lines): array
        {
            $picture = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" fill="#888"/></svg>');

            return array_fill_keys(array_map(static fn (object $line): int => (int) $line->id, $lines), $picture);
        }
    }
}

namespace Joomla\CMS\Router {
    final class Route
    {
        public static function _(string $url): string
        {
            return $url;
        }
    }
}

namespace Joomla\CMS\Helper {
    final class ModuleHelper
    {
        /** The module's own sub-layout, from this copy's module folder. */
        public static function getLayoutPath(string $module, string $layout = 'default'): string
        {
            return \ALFA_LOOK_MODULE_TMPL . '/' . $layout . '.php';
        }
    }
}

namespace {
    PHP_SAPI === 'cli' or exit;
    \define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/bootstrap.php') || !is_file($docroot . '/includes/defines.php')) {
        fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot);
    require_once $docroot . '/includes/defines.php';
    require_once JPATH_LIBRARIES . '/bootstrap.php';
    require_once \dirname(__DIR__) . '/harness/Components.php';
    require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
    require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';

    // The repository's root, or the installed component's administrator folder, which holds the tests.
    $component = \dirname(__DIR__, 2);
    $installed = !is_dir($component . '/administrator/src');
    $place = $installed
        ? ['admin' => $component, 'site' => $docroot . '/components/com_alfa', 'module' => $docroot . '/modules/mod_alfa_cart',
            'media' => $docroot . '/media/com_alfa', 'moduleMedia' => $docroot . '/media/mod_alfa_cart',
            'siteWords' => $docroot . '/language/en-GB/com_alfa.ini', 'moduleWords' => $docroot . '/language/en-GB/mod_alfa_cart.ini']
        : ['admin' => $component . '/administrator', 'site' => $component . '/site', 'module' => $component . '/modules/mod_alfa_cart',
            'media' => $component . '/media', 'moduleMedia' => $component . '/modules/mod_alfa_cart/media',
            'siteWords' => $component . '/site/languages/en-GB/com_alfa.ini', 'moduleWords' => $component . '/modules/mod_alfa_cart/language/en-GB/mod_alfa_cart.ini'];
    \define('ALFA_LOOK_SITE_LAYOUTS', $place['site'] . '/layouts');
    \define('ALFA_LOOK_MODULE_TMPL', $place['module'] . '/tmpl');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $place['admin'] . '/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $place['site'] . '/src');

    // The words, as Joomla loads them: the site's and the module's files, laid out as Joomla's language folder in a
    // folder of the run's own, removed after.
    $words = sys_get_temp_dir() . '/alfa-cart-look-words-' . bin2hex(random_bytes(4));
    mkdir($words . '/language/en-GB', 0700, true);
    copy($place['siteWords'], $words . '/language/en-GB/com_alfa.ini');
    copy($place['moduleWords'], $words . '/language/en-GB/mod_alfa_cart.ini');
    $language = \Joomla\CMS\Language\Language::getInstance('en-GB');
    \Joomla\CMS\Factory::$language = $language;
    $language->load('com_alfa', $words);
    $language->load('mod_alfa_cart', $words);
    ProcessEnd::removeTree($words);

    // The Options: the form's defaults, and the unit figures as the shop prints them.
    $shopOptions = new \Joomla\CMS\Component\ComponentRecord(['option' => 'com_alfa', 'enabled' => 1]);
    $shopOptions->setParams(new \Joomla\Registry\Registry(['unit_display_precision' => 'auto']));
    Components::set(['com_alfa' => $shopOptions]);

    $pass = 0;
    $fail = 0;
    $check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
        if ($got === $want) {
            $pass++;
            echo "  ok   {$label}\n";

            return;
        }

        $fail++;
        echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    };

    echo "The cart module's line and its prices\n" . str_repeat('=', 70) . "\n";

    // ── CL1 ─────────────────────────────────────────────────────────────────────
    echo "CL1 the module's own line and price block\n";
    $items = (string) file_get_contents($place['module'] . '/tmpl/default_items.php');
    $lineFile = (string) file_get_contents($place['module'] . '/tmpl/default_line.php');
    $priceFile = (string) file_get_contents($place['module'] . '/tmpl/default_price.php');
    $check('[CL1] ★ the line and its prices are the module\'s own, found through ModuleHelper::getLayoutPath(); the quantity and remove are the shop\'s, nothing of them copied', [
        str_contains($items, "require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_line');"),
        str_contains($lineFile, "require ModuleHelper::getLayoutPath('mod_alfa_cart', 'default_price');"),
        substr_count($lineFile, "Layout::render('cart.stepper'"), substr_count($lineFile, "Layout::render('cart.line_remove'"),
        substr_count($lineFile . $priceFile, 'stepper-btn'), substr_count($items . $lineFile . $priceFile, "'item.price'"),
    ], [true, true, 1, 1, 0, 0]);
    $check('[CL1] ★ the block prints the line\'s priced result with the shop\'s unit figures, formatting and saving rule, its percent from getSavingsPercent()', [
        str_contains($priceFile, '$price = $cartItem->data->price ?? null;'),
        str_contains($priceFile, 'PriceUnits::page(price: $price, figures: $shown)'),
        str_contains($priceFile, 'PriceSettings::netSaving(settings: $settings)'),
        str_contains($priceFile, '$percent = $price->getSavingsPercent();'),
        str_contains($priceFile, 'PriceDisplay::price(price: $price->getTotal())') && str_contains($priceFile, 'PriceDisplay::unpriced()') && str_contains($priceFile, 'PriceDisplay::zero()'),
    ], [true, true, true, true, true]);
    $check('[CL1] a label its setting hides is still read out; the struck figure is read as the price before the discount; the picture is not read out', [
        str_contains($priceFile, "<dt<?php echo \$row['shown'] ? '' : ' class=\"cart-line-sr\"'; ?>>"),
        str_contains($priceFile, "<span class=\"cart-line-sr\"><?php echo Text::_('MOD_ALFA_CART_PRICE_BEFORE'); ?></span>"),
        str_contains($lineFile, 'class="cart-item-thumb" src=') && str_contains($lineFile, 'alt=""'),
    ], [true, true, true]);

    // ── CL2 ─────────────────────────────────────────────────────────────────────
    echo "CL2 the prices adapt to what is shown\n";
    $site = 'Alfa\\Component\\Alfa\\Site\\';
    $euro = ($site . 'Service\\Pricing\\Currency')::fromDatabase((object) [
        'id' => 0, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => '€', 'decimal_place' => 2,
        'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number} {symbol}',
    ]);
    // The shop's engine, answering the run's currency instead of reading it from the database; every figure is its own.
    $engine = new class ($euro) extends \Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine {
        public function __construct(private readonly \Alfa\Component\Alfa\Site\Service\Pricing\Currency $runCurrency)
        {
        }

        protected function getCurrency(\Alfa\Component\Alfa\Site\Service\Pricing\PriceContext $context): \Alfa\Component\Alfa\Site\Service\Pricing\Currency
        {
            return $this->runCurrency;
        }
    };
    $context = ($site . 'Service\\Pricing\\PriceContext')::forIndex(0, 0, 0);
    $row = static fn (string $value): object => (object) [
        'value' => $value, 'quantity_start' => null, 'quantity_end' => null, 'override_value' => null,
        'override_type' => 'start', 'publish_up' => null, 'publish_down' => null,
    ];
    $tenOff = [(object) ['id' => 990001, 'name' => 'Ten off', 'name_customer' => '', 'value' => '10', 'is_amount' => 0, 'apply_before_tax' => 1, 'behavior' => 2]];
    $vat = [(object) ['id' => 1, 'name' => 'VAT', 'value' => 24.0, 'behavior' => 1]];
    $priced = static fn (string $value, bool $discounted, int $quantity): object => $engine->compute(1, $quantity, [$row($value)], $discounted ? $tenOff : [], $vat, $context);
    $settingsOf = static function (array $on): array {
        $settings = array_fill_keys(\Alfa\Component\Alfa\Site\Helper\PriceSettings::FIELDS, 0);

        foreach ($on as $field) {
            $settings[$field] = 1;
        }

        return $settings;
    };
    $everything = $settingsOf(\Alfa\Component\Alfa\Site\Helper\PriceSettings::FIELDS);
    $picture = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64"><rect width="64" height="64" fill="#888"/></svg>');
    $longName = 'SQUAREANDLANDSCAPEANDPORTRAITANDPANORAMICANDSQUAREANDLANDSCAPE';
    $lines = [
        'one price' => ['Tee', $priced('25.00', false, 1), $settingsOf(['final_price_show'])],
        'discount' => ['Tee on sale', $priced('25.00', true, 1), $settingsOf(['base_price_with_tax_show', 'final_price_show'])],
        'every setting' => ['Tee, every figure', $priced('25.338', true, 3), $everything],
        'no discount, every setting' => ['Tee at its price', $priced('25.338', false, 1), $everything],
        'long name' => [$longName, $priced('9.90', false, 1), $settingsOf(['final_price_show'])],
        'seven digits' => ['A boat', $priced('995617.65', false, 2), $settingsOf(['final_price_show', 'final_price_show_label'])],
    ];
    $shows = \Alfa\Component\Alfa\Site\Helper\CartShows::options();
    $drawn = [];
    $lineId = 0;

    foreach ($lines as $case => [$name, $result, $priceSettings]) {
        $lineId++;
        $cartItem = (object) [
            'id' => $lineId, 'id_item' => $lineId, 'combination_id' => null, 'quantity' => $result->getQuantity(),
            'data' => (object) ['name' => $name, 'link' => '#product-' . $lineId, 'price' => $result, 'medias' => []],
            'surfaces' => [], 'sale_minimum' => 1, 'sale_increment' => 1, 'quantity_limit' => '',
        ];
        $pictures = [$lineId => $picture];
        $drawn[$case] = (static function (object $cartItem, array $pictures, array $priceSettings, object $shows): string {
            ob_start();
            require \ALFA_LOOK_MODULE_TMPL . '/default_line.php';

            return (string) ob_get_clean();
        })($cartItem, $pictures, $priceSettings, $shows);
    }

    /** What a drawn line holds: its rows, the labels shown, a struck figure, the line's total, a breakdown, the link. */
    $holds = static function (string $html): array {
        preg_match_all('~<div class="cart-line-row cart-line-([a-z_]+)">~', $html, $rows);
        preg_match_all('~<dt>~', $html, $shownLabels);

        return [
            'rows' => $rows[1],
            'labels' => \count($shownLabels[0]),
            'struck' => substr_count($html, 'class="cart-line-was"'),
            'breakdown' => str_contains($html, 'class="cart-line-breakdown"'),
        ];
    };
    $check('[CL2] ★ one price: one figure, no label shown', $holds($drawn['one price']), ['rows' => ['final'], 'labels' => 0, 'struck' => 0, 'breakdown' => false]);
    $check('[CL2] ★ the price with tax before the discount and the final one: one row, the old struck beside the new', $holds($drawn['discount']), ['rows' => ['final'], 'labels' => 0, 'struck' => 1, 'breakdown' => false]);
    $check('[CL2] ★ every setting: a row each, labelled, both savings, the line\'s total apart for three pieces, and the breakdown', $holds($drawn['every setting']), [
        'rows' => ['base', 'discount', 'subtotal', 'tax', 'base_with_tax', 'discount_with_tax', 'final', 'total'], 'labels' => 8, 'struck' => 0, 'breakdown' => true,
    ]);
    $check('[CL2] ★ a discount the line does not have draws no row; one piece draws no line total', $holds($drawn['no discount, every setting']), [
        'rows' => ['base', 'subtotal', 'tax', 'base_with_tax', 'final'], 'labels' => 5, 'struck' => 0, 'breakdown' => true,
    ]);
    $boat = $lines['seven digits'][1];
    $boatUnit = \Alfa\Component\Alfa\Site\Helper\PriceUnits::page(price: $boat, figures: ['final'])['final'];
    $boatTotal = \Alfa\Component\Alfa\Site\Helper\PriceDisplay::price(price: $boat->getTotal());
    $check('[CL2] ★ a seven-digit amount for two pieces: the final, labelled, and the line\'s total (' . $boatUnit . ', ' . $boatTotal . ')', [
        $holds($drawn['seven digits']), str_contains($drawn['seven digits'], $boatUnit), str_contains($drawn['seven digits'], $boatTotal), \strlen((string) $boat->getTotal()->getMinorUnits()) >= 9,
    ], [['rows' => ['final', 'total'], 'labels' => 2, 'struck' => 0, 'breakdown' => false], true, true, true]);
    $check('[CL2] the name is a link to the product; the picture is not read out', [
        str_contains($drawn['one price'], '<a class="cart-item-name" href="#product-1">Tee</a>'),
        (bool) preg_match('~<img class="cart-item-thumb" src="[^"]+" alt=""~', $drawn['one price']),
        substr_count($drawn['every setting'], '(-10%)'),
    ], [true, true, 2]);

    // ── CL3 ─────────────────────────────────────────────────────────────────────
    echo "CL3 the line measured\n";
    $unmeasured = [];

    if (HeadlessChrome::binary() === '') {
        $unmeasured[] = '[CL3]';
    } else {
        $sheet = static fn (string $file): string => '<link rel="stylesheet" href="file://' . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . '">';
        $head = $sheet($place['media'] . '/css/site/tokens.min.css') . $sheet($place['media'] . '/css/site/stepper.min.css')
            . $sheet($place['media'] . '/css/site/cart-field.min.css') . $sheet($place['moduleMedia'] . '/css/cart.min.css');
        $measure = <<<'JS'
(() => {
    const panel = document.querySelector('.mod-alfa-cart-data-inner');
    const inPanel = getComputedStyle(panel).backgroundColor;
    const lum = (c) => { const m = c.match(/[\d.]+/g).map(Number); const v = m.slice(0, 3).map((x) => { x /= 255; return x <= 0.04045 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4; }); return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2]; };
    const contrast = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
    const lines = [...document.querySelectorAll('.cart-item-outer')].map((line) => {
        const box = line.getBoundingClientRect();
        const padEnd = parseFloat(getComputedStyle(line).paddingRight);
        const amounts = [...line.querySelectorAll('.cart-line-amount')];
        const rights = [...line.querySelectorAll('.cart-line-row dd')].map((dd) => Math.round(dd.getBoundingClientRect().right));
        const name = line.querySelector('.cart-item-name').getBoundingClientRect();
        const main = line.querySelector('.cart-item-main').getBoundingClientRect();
        const muted = [...line.querySelectorAll('.cart-line-row dt:not(.cart-line-sr), .cart-line-was')];
        return {
            oneLine: amounts.every((a) => new Set([...a.getClientRects()].map((r) => Math.round(r.top))).size === 1),
            inside: line.scrollWidth <= line.clientWidth && box.right <= panel.getBoundingClientRect().right + 0.5,
            nameInside: name.right <= main.right + 0.5,
            oneEdge: rights.length === 0 || (Math.max(...rights) - Math.min(...rights) <= 1 && Math.abs(Math.max(...rights) - (box.right - padEnd)) <= 1.5),
            readable: amounts.every((a) => contrast(getComputedStyle(a).color, inPanel) >= 4.5) && muted.every((m) => contrast(getComputedStyle(m).color, inPanel) >= 3),
        };
    });
    return JSON.stringify(lines);
})()
JS;
        $results = [];

        foreach (['light' => 'light', 'dark' => 'dark', 'no scheme' => ''] as $case => $theme) {
            foreach ([800, 320] as $width) {
                $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">' . $head
                    . '<style>body { margin: 0; font: 16px/1.4 Arial, Helvetica, sans-serif; }</style></head><body>'
                    . '<div class="alfa-app mod-alfa-cart fromRight"><dialog class="mod-alfa-cart-data cart--visible"><div class="mod-alfa-cart-data-inner">'
                    . '<div class="cart-body"><ul class="cart-list">' . implode('', $drawn) . '</ul></div></div></dialog></div>'
                    . '<script>' . ($theme === '' ? '' : "document.documentElement.setAttribute('data-theme', '{$theme}');") . '</script></body></html>';
                $results[$case . ' ' . $width] = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab) use ($width, $measure): ?array {
                    $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => $width < 600]);
                    $tab->evaluate("document.querySelector('dialog').showModal(); true");
                    $tab->wait(400);
                    $lines = json_decode((string) $tab->evaluate($measure), true);

                    return \is_array($lines) ? array_map(static fn (array $line): array => array_keys(array_filter($line, static fn (bool $ok): bool => !$ok)), $lines) : null;
                }) ?? 'not measured';
            }
        }

        $none = array_fill(0, \count($drawn), []);
        $check('[CL3] ★ at 800 and 320, light, dark and with no scheme declared: no amount wraps, no line is wider than the drawer, a long name wraps in its column, a line\'s amounts end at one edge where its content ends, every figure reads on the panel', $results, [
            'light 800' => $none, 'light 320' => $none, 'dark 800' => $none, 'dark 320' => $none, 'no scheme 800' => $none, 'no scheme 320' => $none,
        ]);
    }

    // ── CL4 ─────────────────────────────────────────────────────────────────────
    echo "CL4 the panel's height\n";

    if (HeadlessChrome::binary() === '') {
        $unmeasured[] = '[CL4]';
    } else {
        $money = static fn (string $amount): \Alfa\Component\Alfa\Site\Service\Pricing\Money => \Alfa\Component\Alfa\Site\Service\Pricing\Money::of($amount, $euro);
        // A reading with so many products, each priced with every figure, and the totals' seven rows.
        $everyFigure = $lines['every setting'][1];
        $reading = static fn (int $products): \Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot => new \Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot(
            cartId: 7,
            lines: array_map(static fn (int $id): object => (object) [
                'id' => $id, 'id_item' => $id, 'combination_id' => null, 'quantity' => 3,
                'data' => (object) ['name' => 'Tee ' . $id, 'link' => '#product-' . $id, 'price' => $everyFigure, 'medias' => []],
                'surfaces' => [], 'sale_minimum' => 1, 'sale_increment' => 1, 'quantity_limit' => '',
            ], $products > 0 ? range(1, $products) : []),
            itemCount: $products, quantity: $products * 3, isVirtual: false, currency: $euro,
            totals: new \Alfa\Component\Alfa\Site\Service\Cart\CartTotalsView(
                goods: $money('100.00'), goodsExcl: $money('80.65'), beforeDiscount: $money('120.00'), tax: $money('19.35'), discount: $money('20.00'),
                shipment: $money('5.00'), shipmentGross: $money('5.00'), shippingBenefit: (object) ['benefit' => 'none', 'cost' => '5.00'],
                contributions: [(object) ['label' => 'Cash on delivery fee', 'amount_tax_incl_money' => $money('2.00')]], grand: $money('104.00'), grandExcl: $money('83.87'),
            ),
            rules: new \Alfa\Component\Alfa\Site\Service\Cart\CartRulesView(applied: [new \Alfa\Component\Alfa\Site\Service\CartRules\AppliedCartRule(
                id: 1, name: 'Spring offer', code: null, discountClass: 'cart', action: 'percent', discountTaxIncl: $money('3.00'), discountTaxExcl: $money('2.42'),
            )], codes: [], progress: [], total: $money('3.00')),
            offers: null, customer: new \Joomla\CMS\User\User(), placeId: null, shipmentId: 3,
        );
        // The panel as the module's layout draws it: from a reading, or from the counts alone, waiting for one.
        $panel = static function (?int $products, array $priceSettings) use ($reading): string {
            $snapshot = $products === null ? null : $reading($products);
            $counts = ['lines' => 2];
            ob_start();
            require \ALFA_LOOK_MODULE_TMPL . '/default_items.php';

            return (string) ob_get_clean();
        };
        // Every panel waits in the one page, and each case puts its own in the drawer: one Chrome measures them all.
        $cases = [];

        foreach (['light', 'dark'] as $theme) {
            foreach ([700, 900, 1200] as $height) {
                foreach ([1, 2, 8] as $products) {
                    $cases["{$theme} {$height} {$products}"] = ['zoomIn', 1280, $height, $products, $theme];
                }
            }
        }

        $cases += [
            'phone, one' => ['zoomIn', 390, 844, 1, 'light'], 'phone, eight from the top' => ['fromTop', 390, 844, 8, 'dark'], 'from the right, one' => ['fromRight', 1280, 900, 1, 'light'],
            'phone, eight from the left' => ['fromLeft', 390, 844, 8, 'dark'], 'phone on its side, eight' => ['zoomIn', 844, 390, 8, 'light'],
            'waiting' => ['zoomIn', 1280, 900, 'waiting', 'light'], 'empty' => ['fromTop', 1280, 900, 0, 'light'],
        ];
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">' . $head
            . '<style>body { margin: 0; font: 16px/1.4 Arial, Helvetica, sans-serif; }</style></head><body>'
            . '<div class="alfa-app mod-alfa-cart"><dialog class="mod-alfa-cart-data cart--visible"></dialog></div>'
            . implode('', array_map(static fn (int|string $holds): string => '<template id="holds-' . $holds . '">' . $panel(\is_int($holds) ? $holds : null, $everything) . '</template>', [0, 1, 2, 8, 'waiting']))
            . '</body></html>';
        $measure = <<<'JS'
(() => {
    const box = (selector) => document.querySelector(selector)?.getBoundingClientRect() ?? null;
    const panel = box('.mod-alfa-cart-data-inner');
    const inSight = (b) => b !== null && b.height > 0 && b.top >= panel.top - 0.5 && b.bottom <= panel.bottom + 0.5 && b.top >= -0.5 && b.bottom <= innerHeight + 0.5;
    const body = document.querySelector('.cart-body');
    const last = [...document.querySelectorAll('.cart-item-outer')].pop();
    const scrolls = body.scrollHeight > body.clientHeight + 1;
    body.scrollTop = body.scrollHeight;
    const listEnd = body.getBoundingClientRect().bottom;
    return JSON.stringify({
        height: Math.round(panel.height), share: Math.round(panel.height / innerHeight * 100), scrolls,
        parts: ['.cart-header', '.totals-row:last-child', '.cart-checkout'].map((part) => inSight(box(part))),
        lastReached: last === undefined || last.getBoundingClientRect().bottom <= listEnd + 1,
    });
})()
JS;
        // The pictures the measures are read beside, kept only where the run is given a folder for them.
        $pictures = (string) ($options['pictures'] ?? '');
        $is = HeadlessChrome::session($html, static function (HeadlessChromeTab $tab) use ($cases, $measure, $pictures): array {
            $tab->evaluate("document.querySelector('dialog').showModal(); true");
            $measured = [];

            foreach ($cases as $case => [$opening, $width, $height, $holds, $theme]) {
                $tab->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => $height, 'deviceScaleFactor' => 1, 'mobile' => min($width, $height) < 600]);
                $tab->evaluate("document.documentElement.setAttribute('data-theme', '{$theme}'); document.querySelector('.mod-alfa-cart').className = 'alfa-app mod-alfa-cart {$opening}';"
                    . " document.querySelector('dialog').innerHTML = document.getElementById('holds-{$holds}').innerHTML; true");
                $tab->wait(400);

                if ($pictures !== '') {
                    file_put_contents($pictures . '/' . str_replace([' ', ','], ['-', ''], $case) . '.png', base64_decode((string) ($tab->call('Page.captureScreenshot')['data'] ?? '')));
                }

                $measured[$case] = json_decode((string) $tab->evaluate($measure), true);
            }

            return $measured;
        }) ?? [];
        $wrong = [];
        /** @var array<string, array<int, array<int, int|null>>> $heights The panel's height by appearance, screen and products. */
        $heights = ['light' => [], 'dark' => []];

        foreach ($cases as $case => [$opening, $width, $height, $holds, $theme]) {
            $one = $is[$case] ?? [];

            if ($opening === 'zoomIn' && $width === 1280 && \is_int($holds)) {
                $heights[$theme][$height][$holds] = $one['height'] ?? null;
                // Past nine tenths of the screen its list scrolls; else it is as high as what it holds.
                $fits = ($one['scrolls'] ?? null) === true ? $one['share'] === 90 : ($one['share'] ?? 100) <= 90;

                if (!$fits || $one['parts'] !== [true, true, true] || $one['lastReached'] !== true) {
                    $wrong[$case] = $one;
                }
            }
        }

        $tall = $heights['light'][1200] ?? [];
        $check('[CL4] ★ in the middle of the screen, 700, 900 and 1200 high, one, two and eight products, light and dark: as high as what it holds up to nine tenths of the screen, its list scrolling only past that, the header, the total and the button in sight, the last product reached', [
            $wrong, $heights['light'] === $heights['dark'], ($tall[2] ?? 0) > ($tall[1] ?? 0) && ($tall[1] ?? 0) > 0, $tall[8] ?? null,
        ], [[], true, true, 1080]);
        echo '  note the panel\'s height by screen and products: ', json_encode($heights['light']), "\n";
        $whole = static fn (string $case): array => [$is[$case]['share'] ?? null, $is[$case]['parts'] ?? null, $is[$case]['lastReached'] ?? null];
        $check('[CL4] ★ the whole height on a phone, upright and on its side, whatever the opening, and from a side on any screen', array_map($whole, [
            'phone, one', 'phone, eight from the top', 'phone, eight from the left', 'phone on its side, eight', 'from the right, one',
        ]), array_fill(0, 5, [100, [true, true, true], true]));
        $check('[CL4] while it waits for the reading it keeps room for it; an empty cart is as high as its words', [
            $is['waiting']['height'] ?? null, ($is['empty']['height'] ?? 900) < 300, $is['empty']['scrolls'] ?? null,
        ], [600, true, false]);
    }

    echo "\ncart module look: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}

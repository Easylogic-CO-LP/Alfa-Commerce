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

    echo "\ncart module look: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}

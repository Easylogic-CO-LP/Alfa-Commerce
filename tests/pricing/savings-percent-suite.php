<?php

/**
 * THE PERCENT BESIDE A SAVING IS THE RATE THE LINE'S DISCOUNTS TOOK, NEVER ONE WORKED BACK FROM ROUNDED MONEY.
 *
 * A rule of 10% on a product of 25.338 with 24% tax was shown as "(-9.99%)" on the price block's Discount excl. tax and
 * Discount incl. tax lines, while the breakdown under it said "(-10%)": the percent was worked back from the two
 * amounts rounded to cents (31.42 and 28.28). PriceResult::getSavingsPercent() now measures the exact gross before
 * any discount against the exact gross after every discount, as the engine took them, so it reads the rules' own rate,
 * composed as the engine applies them. Each arm prices lines with the shop's own engine, on prices, rules and taxes of
 * the run's own handed to it in memory.
 *
 *   [SP1] ★ one rule of 10% before tax on 25.338 with 24% tax reads 10, where the percent worked back from the rounded
 *         money reads 9.99 (the defect, measured on the same result); the breakdown's step says the same 10.
 *   [SP2] ★ one rule of 10%, before tax and after it, reads 10 on every price of a list of awkward ones (0.99 to
 *         149.50, 9.95 and 25.338 among them), with no tax, 13% and 24%; the rounded money misses 10 on several.
 *   [SP3] ★ several percentage rules read what the engine makes of them: two combined in one pool (10% and 5%) their
 *         sum, 15; a pool past 100% is 100; two sequential rules of 10% compound to 19, not 20; 50% before tax with 5%
 *         after tax is 52.5, not 55. The stages: 50 before tax, 5 after it, 52.5 in all.
 *   [SP4] ★ a fixed amount reads the exact share it takes of the price: 2.00 before tax off 25.338 is 7.89, 2.00 after
 *         tax off 31.41912 is 6.37, 10% then 2.00 is 17.89.
 *   [SP5] ★ a sale reads the share it takes off its list: 22.8042 typed on the price, and 28.277208 typed on the final
 *         price, of 25.338 with 24% tax, are each 10.
 *   [SP6] ★ the quantity changes nothing: three pieces at 10% read 10; and a line with no discount reads 0, in all and
 *         by stage.
 *   [SP7] ★ the price block (layouts/item/price.php) shows the rule's rate on both its saving lines, Discount excl.
 *         tax and Discount incl. tax: "(-10%)" per piece (product page, product lists, cart module's card) and for a
 *         whole line (the cart), beside the breakdown's "(−10%)".
 *   [SP8] ★ one way: every storefront surface that prices a product draws the one price block (the product page, the
 *         product list's card, the Alfa Catalog module's card and list, the cart module, the added-to-cart window and
 *         the cart's price swap), the block alone prints a discount percent, and it takes it from getSavingsPercent(),
 *         as the price index (the saving filter and sort), the catalogue search payload and an order line do; an order
 *         line placed from the cart stores the same 10 (OrderLineMoney::fromPriceResult()).
 *   [SP9] the percent of money is gone from DiscountSummary: no getPercentBreakdown(); the stages are
 *         PriceResult::getSavingsPercentBreakdown().
 *   [SP10] ★ an order line reads one rate however it is written: a custom price of 0.125 a piece against 15.50 reads
 *         99.19 at 3 and at 1000 when the engine prices it, when it is re-extended from 1000 to 3, and when it is set
 *         on the line's stored terms, where the saving worked back from the 0.38 rounded to cents reads 99.18; a 10%
 *         cut on it reads 99.27 taken off a freshly priced line and off a re-extended one, and taking the cut off
 *         again returns 99.19.
 *   [SP11] ★ a stored order line keeps the exact figures of a piece beside its cents, and an edit measures on them: a
 *         piece of 25.338 with 24% tax and a rule of 10% keeps 31.41912 before any discount and 28.277208 after it; a
 *         manual 10% on the line keeps 25.4494872 and reads 19; cleared again the line reads 10, where the cents read
 *         9.99 (28.28 of 31.42); a quantity edit keeps the three as they are. A custom 24.00 a piece set on the line's
 *         stored terms reads 23.61, as the same price set on a freshly priced line does, where the cents of the base
 *         read 23.62. A line written before the figures were kept is read from its money per piece, as the update
 *         fills it.
 *   [SP12] the install SQL, the 3.0.0 update and the installer's NEW_COLUMNS state the three columns alike, each after
 *         the one before it, so a new shop, an update and an installation run again give the same columns.
 *
 * Reads only, and no database: the engine is the shop's own, asked through a subclass that answers the run's currency
 * (Euro, two decimals) instead of reading it, and the Options it reads are the run's, in memory. No product, rule or
 * row of the shop is read or written, so no table is touched.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/pricing/savings-percent-suite.php
 *   php tests/pricing/savings-percent-suite.php joomla=<docroot>     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
namespace {
    PHP_SAPI === 'cli' or exit;
    define('_JEXEC', 1);
    $options = [];
    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }
    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
    if (!is_file($docroot . '/libraries/vendor/autoload.php') || !is_file($docroot . '/includes/defines.php')) {
        fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }
    define('JPATH_BASE', $docroot);
    require_once $docroot . '/includes/defines.php';
    // Joomla's own bootstrap, its class loader among what it sets up: a site's configuration makes the harness that
    // every suite process starts with (SuiteStart, MailOff) ask Joomla's container for it, whose provider needs that
    // loader (build 86 to 88: exit 255 on both sites, "Class JLoader not found", with only Composer's loader here).
    require_once JPATH_LIBRARIES . '/bootstrap.php';
    require_once \dirname(__DIR__) . '/harness/Components.php';

    // Where each part is: beside this suite in the repository (tests/pricing, two folders below the repository's root),
    // in the component's and the modules' folders on a site. The first that exists is read.
    $repository = \dirname(__DIR__, 2);
    $inRepository = is_dir($repository . '/administrator/src') && is_dir($repository . '/site/src');
    $first = static function (string $what, array $candidates): string {
        foreach ($candidates as $candidate) {
            if (file_exists($candidate)) {
                return $candidate;
            }
        }
        fwrite(STDERR, "{$what} was not found: looked in " . implode(', ', $candidates) . ".\n");
        exit(2);
    };
    // A file of the storefront as the repository holds it (site/..., modules/..., administrator/src/...) and where an
    // installation puts it.
    $source = static function (string $relative) use ($first, $repository, $docroot, $inRepository): string {
        if ($inRepository) {
            return $first($relative, [$repository . '/' . $relative]);
        }
        $installed = preg_replace(
            ['#^site(/|$)#', '#^administrator/src(/|$)#'],
            ['components/com_alfa$1', 'administrator/components/com_alfa/src$1'],
            $relative,
        );

        return $first($relative, [$docroot . '/' . $installed]);
    };
    $component = [
        'Alfa\\Component\\Alfa\\Site\\' => $source('site/src'),
        'Alfa\\Component\\Alfa\\Administrator\\' => $source('administrator/src'),
    ];
    spl_autoload_register(static function (string $class) use ($component): void {
        foreach ($component as $prefix => $folder) {
            if (str_starts_with($class, $prefix)) {
                $file = $folder . '/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }

                return;
            }
        }
    });

    // The language Text reads (the breakdown's first step and the block's labels), and the component Options the
    // price block's unit figures read (Currency::unitPrecisionIsAuto()): the run's own, in memory, so no database is
    // asked for them.
    \Joomla\CMS\Factory::$language = new \Joomla\CMS\Language\Language('en-GB');
    $alfaOptions = new \Joomla\CMS\Component\ComponentRecord(['option' => 'com_alfa', 'enabled' => 1]);
    $alfaOptions->setParams(new \Joomla\Registry\Registry(['unit_display_precision' => 'auto']));
    Components::set(['com_alfa' => $alfaOptions]);

    $pass = 0;
    $fail = 0;
    $check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
        if ($got === $want) {
            $pass++;
            echo "  ok   {$label}\n";

            return;
        }

        $fail++;
        echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION)
            . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";
    };

    $site = 'Alfa\\Component\\Alfa\\Site\\';
    $currencyClass = $site . 'Service\\Pricing\\Currency';
    $contextClass = $site . 'Service\\Pricing\\PriceContext';
    $moneyClass = $site . 'Service\\Pricing\\Money';
    $euro = $currencyClass::fromDatabase((object) [
        'id' => 0, 'name' => 'Euro', 'code' => 'EUR', 'number' => 978, 'symbol' => '€', 'decimal_place' => 2,
        'decimal_separator' => ',', 'thousand_separator' => '.', 'format_pattern' => '{number} {symbol}',
    ]);

    // The shop's engine, answering the run's currency instead of reading it from the database. Nothing else of it is
    // changed: every figure below is the engine's own.
    $engine = new class ($euro) extends \Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine {
        /**
         * @param \Alfa\Component\Alfa\Site\Service\Pricing\Currency $runCurrency The run's currency.
         */
        public function __construct(private readonly \Alfa\Component\Alfa\Site\Service\Pricing\Currency $runCurrency)
        {
        }

        /**
         * The run's currency, whatever the context names.
         *
         * @param \Alfa\Component\Alfa\Site\Service\Pricing\PriceContext $context Unused.
         */
        protected function getCurrency(\Alfa\Component\Alfa\Site\Service\Pricing\PriceContext $context): \Alfa\Component\Alfa\Site\Service\Pricing\Currency
        {
            return $this->runCurrency;
        }
    };
    $context = $contextClass::forIndex(0, 0, 0);

    // A price row as the loader hands it: its value, and a sale (override_value, typed on the price or on the final
    // price) when one is given.
    $row = static fn (string $value, ?string $sale = null, string $saleOn = 'start'): object => (object) [
        'value' => $value, 'quantity_start' => null, 'quantity_end' => null, 'override_value' => $sale,
        'override_type' => $saleOn, 'publish_up' => null, 'publish_down' => null,
    ];
    // A discount rule as the loader hands it: a percentage or a fixed amount, before or after tax, combined in a pool
    // (behavior 1) or sequential (behavior 2).
    $ruleIds = 0;
    $rule = static function (string $name, string $value, bool $amount = false, bool $beforeTax = true, int $behavior = 2) use (&$ruleIds): object {
        return (object) [
            'id' => 990000 + ++$ruleIds, 'name' => $name, 'name_customer' => '', 'value' => $value,
            'is_amount' => $amount ? 1 : 0, 'apply_before_tax' => $beforeTax ? 1 : 0, 'behavior' => $behavior,
        ];
    };
    $tax = static fn (float $rate): array => $rate > 0 ? [(object) ['id' => 1, 'name' => 'VAT', 'value' => $rate, 'behavior' => 1]] : [];
    $price = static fn (array $rows, array $rules, float $rate, int $quantity = 1): object => $engine->compute(1, $quantity, $rows, $rules, $tax($rate), $context);

    // The percent as it was worked out before: from the struck gross and the total, both rounded to cents.
    $fromRoundedMoney = static fn (object $result): float => $moneyClass::percentOf(
        part: $result->getBaseTotalWithTax()->subtract($result->getTotal())->getMinorUnits(),
        whole: $result->getBaseTotalWithTax()->getMinorUnits(),
    );
    // The breakdown's steps, by what each says.
    $steps = static fn (object $result): array => array_map(
        static fn (array $step): string => (string) ($step['description'] ?? ''),
        $result->getBreakdown()->toArray()['steps'] ?? [],
    );

    echo "The percent beside a saving is the rate the discounts took\n" . str_repeat('=', 70) . "\n";

    // == [SP1] the defect, and its fix, on the line it was seen on ==========================================
    $p1 = $price([$row('25.338')], [$rule('aaa', '10')], 24.0);
    $check('[SP1] 25.338 with 24% tax, 10% before tax: struck 31,42, total 28,28', [$p1->getBaseTotalWithTax()->format(false), $p1->getTotal()->format(false)], ['31,42', '28,28']);
    $check('[SP1] the percent worked back from those rounded amounts reads 9.99 (the defect)', $fromRoundedMoney($p1), 9.99);
    $check('[SP1] getSavingsPercent() reads the rule\'s own 10', $p1->getSavingsPercent(), 10.0);
    $check('[SP1] the breakdown\'s step says the same rate', \in_array("aaa (\u{2212}10%)", $steps($p1), true), true);

    // == [SP2] one rule of 10% on awkward prices ==============================================================
    $prices = ['0.99', '1.15', '2.49', '9.95', '12.34', '19.90', '25.338', '99.99', '149.50'];
    $missed = 0;
    $read = [];
    foreach ($prices as $value) {
        foreach ([0.0, 13.0, 24.0] as $rate) {
            foreach ([true, false] as $beforeTax) {
                $result = $price([$row($value)], [$rule('ten', '10', beforeTax: $beforeTax)], $rate);
                $read[$result->getSavingsPercent() === 10.0 ? 'ten' : $value . ' at ' . $rate . '% ' . ($beforeTax ? 'before' : 'after') . ' tax: ' . $result->getSavingsPercent()] = true;
                $missed += $fromRoundedMoney($result) === 10.0 ? 0 : 1;
            }
        }
    }
    $check('[SP2] every one of 54 lines (9 prices, no tax, 13% and 24%, before and after tax) reads 10', array_keys($read), ['ten']);
    $check('[SP2] the rounded money misses 10 on several of them, so the arm tells the two apart', $missed >= 10, true);

    // == [SP3] several percentage rules =======================================================================
    $pool = $price([$row('25.338')], [$rule('a', '10', behavior: 1), $rule('b', '5', behavior: 1)], 24.0);
    $check('[SP3] two rules combined in one pool, 10% and 5%: their sum, 15', $pool->getSavingsPercent(), 15.0);
    $capped = $price([$row('25.338')], [$rule('a', '70', behavior: 1), $rule('b', '50', behavior: 1)], 24.0);
    $check('[SP3] a pool of 70% and 50% takes the whole price: 100', $capped->getSavingsPercent(), 100.0);
    $sequential = $price([$row('25.338')], [$rule('a', '10'), $rule('b', '10')], 24.0);
    $check('[SP3] two sequential rules of 10%: the second takes its cut of what the first left, 19', $sequential->getSavingsPercent(), 19.0);
    $stages = $price([$row('25.338')], [$rule('half', '50'), $rule('five', '5', beforeTax: false)], 24.0);
    $check('[SP3] 50% before tax and 5% after it: 52.5, not 55', $stages->getSavingsPercent(), 52.5);
    $check('[SP3] by stage: 50 before tax, 5 after it, 52.5 in all', $stages->getSavingsPercentBreakdown(), ['before_tax' => 50.0, 'after_tax' => 5.0, 'total' => 52.5]);

    // == [SP4] fixed amounts ==================================================================================
    $check('[SP4] 2.00 off before tax, on 25.338: its exact share, 7.89', $price([$row('25.338')], [$rule('two', '2', amount: true)], 24.0)->getSavingsPercent(), 7.89);
    $check('[SP4] 2.00 off after tax, on the gross 31.41912: 6.37', $price([$row('25.338')], [$rule('two', '2', amount: true, beforeTax: false)], 24.0)->getSavingsPercent(), 6.37);
    $check('[SP4] 10% then 2.00, before tax: 17.89', $price([$row('25.338')], [$rule('ten', '10'), $rule('two', '2', amount: true)], 24.0)->getSavingsPercent(), 17.89);

    // == [SP5] a sale =========================================================================================
    $check('[SP5] a sale of 22.8042 typed on the price, of 25.338: 10', $price([$row('25.338', '22.8042')], [], 24.0)->getSavingsPercent(), 10.0);
    $check('[SP5] a sale of 28.277208 typed on the final price, of 25.338 with 24% tax: 10', $price([$row('25.338', '28.277208', 'final')], [], 24.0)->getSavingsPercent(), 10.0);

    // == [SP6] the quantity, and no discount ==================================================================
    $three = $price([$row('25.338')], [$rule('aaa', '10')], 24.0, 3);
    $check('[SP6] three pieces at 10%: 10', $three->getSavingsPercent(), 10.0);
    $plain = $price([$row('25.338')], [], 24.0);
    $check('[SP6] no discount: 0, in all and by stage, and no discount stated', [$plain->getSavingsPercent(), $plain->getSavingsPercentBreakdown(), $plain->hasDiscount()], [0.0, ['before_tax' => 0.0, 'after_tax' => 0.0, 'total' => 0.0], false]);

    // == [SP7] the price block ================================================================================
    // Every figure of the block shown, both saving lines among them, and the breakdown.
    $settings = [];
    foreach (['base_price', 'base_price_with_discounts', 'discount_amount', 'tax_amount', 'base_price_with_tax', 'final_price', 'price_breakdown'] as $figure) {
        $settings[$figure . '_show'] = 1;
        $settings[$figure . '_show_label'] = 1;
    }
    $layout = $source('site/layouts/item/price.php');
    $render = static function (object $result, bool $totals) use ($layout, $settings): string {
        $displayData = ['item' => (object) ['price' => $result], 'settings' => $settings, 'options' => ['show_totals' => $totals]];
        ob_start();
        try {
            (static function (array $displayData) use ($layout): void {
                include $layout;
            })($displayData);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    };
    $percents = static function (string $html): array {
        preg_match_all('#<span class="discount-percent">\(-([^)]*)%\)</span>#', $html, $found);

        return $found[1];
    };
    $piece = $render($p1, false);
    $line = $render($three, true);
    $check('[SP7] a piece (product page, lists, cart module): both saving lines say (-10%)', $percents($piece), ['10', '10']);
    $check('[SP7] a whole line (the cart): both saving lines say (-10%)', $percents($line), ['10', '10']);
    $check('[SP7] the block\'s breakdown says (−10%) for the rule', str_contains($piece, "aaa (\u{2212}10%)"), true);

    // == [SP8] one way ========================================================================================
    $surfaces = [
        'site/tmpl/item/default.php',
        'site/tmpl/items/default_item.php',
        'modules/mod_alfa_catalog/tmpl/default_card_product.php',
        'modules/mod_alfa_catalog/tmpl/default_list_product.php',
        'site/layouts/cart/added.php',
        'site/src/Controller/CartController.php',
    ];
    $drawing = [];
    foreach ($surfaces as $surface) {
        $drawing[$surface] = (bool) preg_match('#\'item\.price\'#', (string) file_get_contents($source($surface)));
    }
    $check('[SP8] every storefront surface that prices a product draws the one price block (item.price), but the cart module\'s lines, whose own block the owner asked for (14 Dec)', $drawing, array_fill_keys($surfaces, true));

    // Every PHP file of the storefront and of the modules that prints a discount percent, and every file of the
    // component that reads getSavingsPercent().
    $phpFiles = static function (string $folder): array {
        $found = [];
        if (!is_dir($folder)) {
            return $found;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $found[] = $file->getPathname();
            }
        }
        sort($found);

        return $found;
    };
    $named = static fn (string $path): string => basename(\dirname($path)) . '/' . basename($path);
    $printing = [];
    foreach ([$source('site'), $source('modules/mod_alfa_catalog'), $source('modules/mod_alfa_cart')] as $folder) {
        foreach ($phpFiles($folder) as $file) {
            if (str_contains((string) file_get_contents($file), 'discount-percent')) {
                $printing[] = $named($file);
            }
        }
    }
    $check('[SP8] the price block alone prints a discount percent, and the cart module\'s own block for its lines', $printing, ['item/price.php', 'tmpl/default_price.php']);
    $check('[SP8] the cart module\'s block takes its percent from getSavingsPercent() too, and prints it as the block does', [
        substr_count((string) file_get_contents($source('modules/mod_alfa_cart/tmpl/default_price.php')), '$percent = $price->getSavingsPercent();'),
        substr_count((string) file_get_contents($source('modules/mod_alfa_cart/tmpl/default_price.php')), "' <span class=\"discount-percent\">(-' . \$percent . '%)</span>'"),
    ], [1, 1]);
    $blockSource = (string) file_get_contents($layout);
    $check('[SP8] the block takes its one percent from getSavingsPercent(), for both lines', [
        preg_match_all('#\$discountPercent\s*=\s*\$prices->getSavingsPercent\(\);#', $blockSource),
        preg_match_all('#\(-<\?php echo \$discountPercent; \?>%\)#', $blockSource),
    ], [1, 2]);
    $readers = [];
    foreach ([$source('site/src'), $source('administrator/src')] as $folder) {
        foreach ($phpFiles($folder) as $file) {
            if (preg_match('#->getSavingsPercent\(\)#', (string) file_get_contents($file))) {
                $readers[] = $named($file);
            }
        }
    }
    sort($readers);
    $check('[SP8] the price index, the search payload, an order line and the result\'s own payload read the same method', $readers, [
        'Helper/OrderHelper.php', 'Order/OrderLineMoney.php', 'Pricing/PriceResult.php', 'Search/CatalogSearchPayload.php', 'Service/PriceIndexSyncService.php',
    ]);
    $lineMoney = 'Alfa\\Component\\Alfa\\Administrator\\Service\\Order\\OrderLineMoney';
    $check('[SP8] an order line placed from the cart stores the rate the cart showed: 10, and 0 with no discount', [
        (float) $lineMoney::fromPriceResult($p1)->toColumns()['discount_percent'],
        (float) $lineMoney::fromPriceResult($three)->toColumns()['discount_percent'],
        (float) $lineMoney::fromPriceResult($plain)->toColumns()['discount_percent'],
    ], [10.0, 10.0, 0.0]);

    // == [SP9] the percent of money is gone ===================================================================
    $check('[SP9] DiscountSummary has no getPercentBreakdown(); PriceResult::getSavingsPercentBreakdown() is public', [
        method_exists($site . 'Service\\Pricing\\DiscountSummary', 'getPercentBreakdown'),
        (new ReflectionMethod($site . 'Service\\Pricing\\PriceResult', 'getSavingsPercentBreakdown'))->isPublic(),
    ], [false, true]);

    // == [SP10] an order line's custom price ===================================================================
    // A product of 12.50 with 24% tax, 15.50 a piece, sold at a custom 0.125 a piece. The row a stored line is read
    // from is the line's own columns, with the quantity, the stored rate and the manual setting its writer keeps.
    $explicit = $site . 'Service\Pricing\ExplicitPriceInstruction';
    $custom = static fn (int $quantity): object => $engine->compute(1, $quantity, [$row('12.5')], [], $tax(24.0), $context, price: $explicit::perUnitTaxIncl('0.125'));
    $stored = static fn (object $money, int $quantity, string $manual): object => (object) ($money->toColumns() + [
        'quantity' => $quantity, 'tax_rate' => '24', 'manual_discount_percent' => $manual, 'manual_discount_scope' => 'apply_to_custom_price',
    ]);
    $percentOf = static fn (object $money): string => (string) $money->toColumns()['discount_percent'];
    $fresh3 = $lineMoney::fromPriceResult($custom(3));
    $at1000 = $stored($lineMoney::fromPriceResult($custom(1000)), 1000, '0');
    $check('[SP10] 0.125 against 15.50: 99.19 priced at 3 and at 1000, re-extended 1000 -> 3, and set on stored terms at 3', [
        $percentOf($fresh3), (string) $at1000->discount_percent,
        $percentOf($lineMoney::rescaledForQuantity($at1000, 3, $euro)),
        $percentOf($lineMoney::customPriceOnStoredTerms($at1000, '0.125', 3, $euro)),
    ], ['99.19', '99.19', '99.19', '99.19']);
    $check('[SP10] the saving worked back from the money at 3, 46.12 of 46.50, reads 99.18, so the arm tells the two apart', $fromRoundedMoney($custom(3)), 99.18);
    $cut1000 = $stored($lineMoney::fromPriceResult($custom(1000))->withManualDiscountPercent(10, $euro, 1000), 1000, '10');
    $check('[SP10] a 10% cut on the custom price: 99.27 off the line priced at 3 and off the one re-extended 1000 -> 3; taken off again at 1000, 99.19', [
        $percentOf($fresh3->withManualDiscountPercent(10, $euro, 3)),
        $percentOf($lineMoney::rescaledForQuantity($cut1000, 3, $euro)),
        $percentOf($lineMoney::rescaledForQuantity($cut1000, 1000, $euro)->withPreManualTotals($euro, 1000, 24.0)),
    ], ['99.27', '99.27', '99.19']);

    // == [SP11] the exact figures a stored line keeps ===========================================================
    // The line of SP1: one piece of 25.338 with 24% tax and a rule of 10% before tax, charged 28.28 of 31.42. A stored line is read as its
    // columns, so a row is what toColumns() wrote, with the quantity and the manual setting beside it.
    $kept = static fn (object $money, int $quantity, string $manual): object => (object) ($money->toColumns() + [
        'quantity' => $quantity, 'tax_rate' => '24', 'manual_discount_percent' => $manual, 'manual_discount_scope' => 'exclude_custom_price',
    ]);
    $exactOf = static fn (object $money): array => array_map(
        static fn (string $column): string => (string) $money->toColumns()[$column],
        ['exact_base_unit_tax_incl', 'exact_reference_unit_tax_incl', 'exact_final_unit_tax_incl'],
    );
    $ruled = static fn (?string $customRate = null): object => $engine->compute(1, 1, [$row('25.338')], [$rule('ten', '10')], $tax(24.0), $context, price: $customRate === null ? null : $explicit::perUnitTaxIncl($customRate));
    $ruledLine = $lineMoney::fromPriceResult($ruled());
    $manualLine = $ruledLine->withManualDiscountPercent(10, $euro, 1);
    $cleared = $lineMoney::rescaledForQuantity($kept($manualLine, 1, '10'), 1, $euro)->withPreManualTotals($euro, 1, 24.0);
    $check('[SP11] the line keeps a piece exactly: 31.41912 before any discount, 28.277208 as the rule leaves it and as it is charged', $exactOf($ruledLine), ['31.41912000', '28.27720800', '28.27720800']);
    $check('[SP11] a manual 10% keeps 25.4494872 as charged, the base and the reference as they were, and reads 19', [$exactOf($manualLine), $percentOf($manualLine)], [['31.41912000', '28.27720800', '25.44948720'], '19']);
    $check('[SP11] ★ the manual discount cleared, the rule reads 10 again: 28.277208 of 31.41912, never the 9.99 of the cents', [$percentOf($cleared), $exactOf($cleared)], ['10', ['31.41912000', '28.27720800', '28.27720800']]);
    $check('[SP11] the cents of the cleared line, 28.28 of 31.42, read 9.99, so the arm tells the two apart', $moneyClass::percentOf(part: 314, whole: 3142), 9.99);
    $check('[SP11] a quantity edit 1 -> 1000 reprices nothing: the three are kept, and so is the rate', [$exactOf($moved = $lineMoney::rescaledForQuantity($kept($ruledLine, 1, '0'), 1000, $euro)), $percentOf($moved)], [['31.41912000', '28.27720800', '28.27720800'], '10']);
    $check('[SP11] ★ a custom 24.00 a piece reads 23.61 set on a freshly priced line and set on the line\'s stored terms alike', [
        $percentOf($lineMoney::fromPriceResult($ruled('24'))),
        $percentOf($onTerms = $lineMoney::customPriceOnStoredTerms($kept($ruledLine, 1, '0'), '24', 1, $euro)),
        $exactOf($onTerms),
    ], ['23.61', '23.61', ['31.41912000', '28.27720800', '24.00000000']]);
    $check('[SP11] the cents of the base, 24.00 against 31.42, read 23.62, so the arm tells the two apart', $moneyClass::percentOf(part: 3142 - 2400, whole: 3142), 23.62);
    $before = (object) [
        'quantity' => 3, 'tax_rate' => '24', 'manual_discount_percent' => '0', 'manual_discount_scope' => 'exclude_custom_price',
        'base_total_tax_excl' => '76.01', 'base_total_tax_incl' => '94.26', 'reference_total_tax_excl' => '68.41', 'reference_total_tax_incl' => '84.83',
        'total_price_tax_excl' => '68.41', 'total_price_tax_incl' => '84.83', 'discount_amount_tax_excl' => '7.60', 'discount_amount_tax_incl' => '9.43',
        'discount_percent' => '10.00', 'payable_unit' => '31.42',
    ];
    $check('[SP11] a line written before the figures were kept is read from its money per piece, 94.26 and 84.83 over 3, as the update fills it; its rate stays its own', [
        $exactOf($legacy = $lineMoney::rescaledForQuantity($before, 1000, $euro)), $percentOf($legacy),
    ], [['31.42000000', '28.27666667', '28.27666667'], '10']);

    // == [SP12] the three columns, stated alike ================================================================
    // Read as files: in the repository, and where an installation keeps them.
    $text = static fn (string $repositoryPath, string $installedPath): string => (string) file_get_contents($first($repositoryPath, [
        $inRepository ? $repository . '/' . $repositoryPath : $docroot . '/administrator/components/com_alfa/' . $installedPath,
    ]));
    $installSql = $text('administrator/sql/install.mysql.utf8.sql', 'sql/install.mysql.utf8.sql');
    $updateSql = $text('administrator/sql/updates/mysql/3.0.0.sql', 'sql/updates/mysql/3.0.0.sql');
    $installer = $text('script.php', 'script.php');
    $created = preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_order_items` \((.*?)\n\) ENGINE/s', $installSql, $create) === 1 ? $create[1] : '';
    $alike = [];

    foreach (['exact_base_unit_tax_incl' => 'stated_unit_tax_incl', 'exact_reference_unit_tax_incl' => 'exact_base_unit_tax_incl', 'exact_final_unit_tax_incl' => 'exact_reference_unit_tax_incl'] as $column => $follows) {
        $definition = preg_match("/\n  `{$column}` ([^\n]*),\n/", $created, $stated) === 1 ? $stated[1] : '';
        $alike[$column] = [
            'install' => $definition !== '' && preg_match("/\n  `{$follows}` [^\n]*\n  `{$column}` /", $created) === 1,
            'update' => $definition !== '' && substr_count($updateSql, "ALTER TABLE `#__alfa_order_items` ADD COLUMN `{$column}` {$definition} AFTER `{$follows}` /** CAN FAIL **/;") === 1,
            'installer' => $definition !== '' && str_contains($installer, "'{$column}' => [\"{$definition}\", '{$follows}'],"),
        ];
    }

    $same = ['install' => true, 'update' => true, 'installer' => true];
    $check('[SP12] the install SQL, the 3.0.0 update and NEW_COLUMNS state the three alike, each after the one before', $alike, [
        'exact_base_unit_tax_incl' => $same, 'exact_reference_unit_tax_incl' => $same, 'exact_final_unit_tax_incl' => $same,
    ]);

    echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

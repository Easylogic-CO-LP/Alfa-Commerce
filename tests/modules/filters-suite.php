<?php

/**
 * THE FILTERS MODULE'S PANEL: AS A COLUMN BESIDE THE PRODUCTS AND OVER THE PAGE, AND ITS FORM.
 *
 * mod_alfa_filters draws its panel as a column beside the products on wide screens (without the floating button)
 * and over the page otherwise. This suite proves what the module's own code writes for the column from the module's
 * settings, what its stylesheet holds by default, and what its form offers. The component is not in the run: the
 * dispatcher is the module's own, made without its constructor, and the asset manager it writes to is a stand-in that
 * records every inline style; Joomla is not booted (its Registry comes from the docroot's vendor folder). So the suite
 * needs no database and writes nothing anywhere.
 *
 *   [FS1] no Background colour: the column gets no background, padding or margin of its own (no token is written,
 *         the stylesheet's defaults hold), and its rule reads the three tokens; its Clear all bar takes no inset.
 *   [FS2] a Background colour: the column is painted with the panel's surface and gets its padding, 1rem unless set;
 *         a number set for the padding and the margin is written in pixels, bounded; a padding set without a colour
 *         is not written; a margin is written whatever the colour.
 *   [FS3] a dark Background alone paints the column in dark mode only: its tokens are in the dark rule (under both of
 *         its selectors), not in the instance rule.
 *   [FS4] the floating button: the panel is never a column, and no column rule is written.
 *   [FS5] the stylesheet declares the column's defaults (transparent, 0, 0) on the module's root at no weight of its
 *         own, and keeps the panel's own surface and padding for the panel over the page.
 *   [FS6] the form: each padding and margin box shows its default as its hint; the column's padding is offered only
 *         while a Background colour is chosen and the column exists; the Layout field is a form-select with the
 *         moduleLayout rule, as in every Alfa module; every language key the manifest names is defined.
 *   [FS7] the counts, stored: asked three times in a request the panel is counted once; a later request of the same
 *         state and context is served from the store, the price range and the number of products with it; the
 *         catalogue revision or the inventory version moving, the entry's age passing MAX_AGE, another state, other
 *         settings that change what is counted: counted again; an entry is served only to its own key; the store never
 *         holds more than SLOTS entries; with the shop's caching off nothing is stored; the key and the stamp are the
 *         items model's, every filter it applies is a facet state, and the catalogue revision moves at every change
 *         point of the catalogue, the Featured actions included.
 *   [FS8] the Discount option (the owner's decision 6 of 11 Dec): Use Global by default, Joomla's pattern on the
 *         component's one base for it (InheritsGlobalParam), its first choice naming what the Options hold, the
 *         Options form's default where they were never saved; Use Global follows the Options' Discount filter (Show where never saved)
 *         and the module's own Show or Hide wins over it; hidden, neither counted nor drawn; shown, its section stands
 *         after On sale, the rules are read once with their counts when counts are shown, and stored with the rest;
 *         never in catalogue-only mode; the rules are ticked as filter[discount][] (several read as OR), reset with the
 *         others, and the items model reads them as the listing's discount filter does, the module's choice deciding
 *         and not the Options. The panel's built-in sections are the same in every edition (the labels and New
 *         arrivals included).
 *   [FS9] the two switches of the discount filter: a rule's own In the shop's filters (Yes by default), and the Options'
 *         Discount filter (Show by default), which governs the list's own filters and the modules set to Use Global;
 *         the facet reads only the rules set to show; the list's bar shows the rules that narrow the list only while
 *         the Options show the filter and it may show every one of them, and otherwise carries them as one hidden
 *         value, drawn bare.
 *   [FS10] the Checkbox Disabled Color, a part's colour (the owner's ruling of 9 Dec): empty, nothing is written and
 *         the stylesheet draws a checkbox that cannot be ticked as it always has (the panel's line colour around its
 *         light fill), in light and dark; a colour is written on the instance rule only and paints that checkbox's
 *         border and fill in both modes, since the stylesheet's dark look leaves the token alone; the dark one is
 *         written in the dark rule, under both of its selectors; no stored default.
 *   [FS11] a group's own number of options before Show more is on its row of the sections composer (the owner's
 *         decision 7 of 11 Dec): the composer keeps it by section key beside the order and the hidden set (0 shows
 *         all, anything else is not kept), the order is not touched by it, and the panel's Show more point is it, else
 *         the module's number; the composer draws a box on every group row and on no other, the module's number its
 *         placeholder, and its script stores the numbers of the rows drawn, so a deleted field's number goes with its
 *         row; the Per group list, its picker and its words are gone.
 *   [FS12] the "Your own button" field (opener), the attribute a button of the site's template carries to open the
 *         filters, is with the module's advanced settings (the owner's answer 25 of 11 Dec): in the Advanced fieldset,
 *         once, and in no other.
 *   [FS13] a value chosen in a group drawn as a dropdown has a button that takes it out, named with the value: it is a
 *         line high, so its cross is drawn whole, under Joomla's own stylesheet of the dropdown and Cassiopeia's.
 *         Measured where Chrome is (tests/harness/HeadlessChrome.php).
 *   [FS14] the category list, drawn by the module's own layout: with Show the number of products on No the tree holds
 *         no counts, so a category shows its name alone and PHP raises no warning; with counts, the number is the one
 *         of the Options' choice, with the subcategories' products or without.
 *
 * The components of the shop that [FS7] and [FS8] call are stand-ins declared in this file: the items model records
 * every facet it is asked for, Joomla's cache is an array, the shop's options and its selling mode are set by the case,
 * the Options form's defaults are read from the component's config.xml, and Joomla's select option is an object of
 * its value and text. The component's InheritsGlobalParam is its own, read from the repository or the site.
 *
 * It runs in the repository and on a site alike: in the repository the module's language file and media are in its
 * own folder; on a site the installer has put them in the site's language and media folders. module=<folder> runs it
 * on another filters module of the same build (its manifest's namespace and strings are read from it).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/filters-suite.php
 *   php tests/modules/filters-suite.php joomla=<docroot>     (from the repository)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace {
    use Alfa\Component\Alfa\Site\Model\ItemsModel as StandInItemsModel;

    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

    if (!is_file($docroot . '/libraries/vendor/autoload.php')) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    require_once $docroot . '/libraries/vendor/autoload.php';
    define('JPATH_SITE', $docroot);

    $module = rtrim((string) ($options['module'] ?? ''), '/');

    $filtersName = '';

    foreach ([$module, \dirname(__DIR__, 2) . '/modules/mod_alfa_filters', $docroot . '/modules/mod_alfa_filters'] as $candidate) {
        $manifests = $candidate === '' ? [] : (glob($candidate . '/mod_alfa_filters*.xml') ?: []);

        if ($manifests !== []) {
            define('FILTERS_MODULE', $candidate);
            $filtersName = basename($manifests[0], '.xml');

            break;
        }
    }

    if (!\defined('FILTERS_MODULE')) {
        fwrite(STDERR, "mod_alfa_filters was not found: pass module=<its folder>.\n");
        exit(2);
    }

    define('FILTERS_NAME', $filtersName);

    // The module's namespace and the prefix of its strings, as its manifest names them.
    $filtersManifest = simplexml_load_file(FILTERS_MODULE . '/' . FILTERS_NAME . '.xml');
    define('FILTERS_NS', trim((string) $filtersManifest->namespace) . '\\Site\\');
    define('FILTERS_PREFIX', preg_replace('/DESC$/', '', trim((string) $filtersManifest->description)));

    // The component's administrator folder: in the repository, or where a site installs it. Its Options form and its
    // one base for Use Global, which the module's field uses.
    $componentAdmin = is_dir(\dirname(__DIR__, 2) . '/administrator/src') ? \dirname(__DIR__, 2) . '/administrator' : \dirname(__DIR__, 2);
    define('COMPONENT_CONFIG', $componentAdmin . '/config.xml');
    require_once $componentAdmin . '/src/Field/InheritsGlobalParam.php';

    spl_autoload_register(static function (string $class): void {
        if (str_starts_with($class, FILTERS_NS)) {
            $file = FILTERS_MODULE . '/src/' . str_replace('\\', '/', substr($class, \strlen(FILTERS_NS))) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        }
    });

    /** A file of the module wherever it lives: its own folder, else the site's language or media folder. */
    function filters_path(string $relative): string
    {
        global $docroot;

        $own = FILTERS_MODULE . '/' . $relative;

        if (file_exists($own)) {
            return $own;
        }

        if (str_starts_with($relative, 'language/')) {
            return $docroot . '/' . $relative;
        }

        if (str_starts_with($relative, 'media/')) {
            return $docroot . '/media/' . FILTERS_NAME . substr($relative, 5);
        }

        return $own;
    }

    foreach (['src/Dispatcher/Dispatcher.php', FILTERS_NAME . '.xml', 'media/css/filters.css', 'media/js/filters.js', 'language/en-GB/' . FILTERS_NAME . '.ini'] as $needed) {
        if (!is_file(filters_path($needed))) {
            fwrite(STDERR, "The module's {$needed} was not found at " . filters_path($needed) . ".\n");
            exit(2);
        }
    }

    require_once filters_path('src/Dispatcher/Dispatcher.php');

    $pass = 0;
    $fail = 0;

    function is_true(string $what, bool $got): void
    {
        global $pass, $fail;

        if ($got) {
            $pass++;

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n";
    }

    /**
     * The checks passed and failed so far.
     *
     * @return array{0: int, 1: int}
     */
    function tally(): array
    {
        global $pass, $fail;

        return [(int) $pass, (int) $fail];
    }

    function is_same(string $what, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
    }

    /**
     * What the dispatcher writes for a module of these settings: its inline styles, the instance rule, the dark rule
     * and the column's rules, each as text.
     *
     * @return array{styles: list<string>, instance: string, dark: string, column: string, bar: string}
     */
    function written(array $settings, int $moduleId = 12): array
    {
        $class = new \ReflectionClass(FILTERS_NS . 'Dispatcher\\Dispatcher');
        $dispatcher = $class->newInstanceWithoutConstructor();
        $wa = new \Joomla\CMS\WebAsset\WebAssetManager();
        $class->getProperty('wa')->setValue($dispatcher, $wa);
        $class->getMethod('registerCss')->invoke($dispatcher, new \Joomla\Registry\Registry($settings), $moduleId);

        $instance = '';
        $dark = '';
        $column = '';
        $bar = '';

        foreach ($wa->styles as $style) {
            if (str_contains($style, 'data-theme')) {
                $dark = $style;
            } elseif (str_contains($style, '@media (min-width:')) {
                $column = preg_match('/\.filters-wrapper-inner \{([^}]*)\}/', $style, $rule) ? $rule[1] : '';
                $bar = preg_match('/\.filters-actions \{([^}]*)\}/', $style, $rule) ? $rule[1] : '';
            } elseif (preg_match('/^\s*\.mod-alfa-filters-' . $moduleId . ' \{/', $style)) {
                $instance = $style;
            }
        }

        return ['styles' => $wa->styles, 'instance' => $instance, 'dark' => $dark, 'column' => $column, 'bar' => $bar];
    }

    /** The column tokens a piece of CSS writes, as token => value. */
    function column_tokens(string $css): array
    {
        preg_match_all('/(--alfa-filters-column-[a-z]+)\s*:\s*([^;]+);/', $css, $found, PREG_SET_ORDER);

        $tokens = [];

        foreach ($found as [, $token, $value]) {
            $tokens[$token] = trim($value);
        }

        return $tokens;
    }

    // [FS1] No Background colour.
    $plain = written([]);
    is_same('[FS1] ★ no Background colour: no column token is written, so the stylesheet\'s defaults hold', column_tokens($plain['instance'] . $plain['dark']), []);
    is_same('[FS1] the column\'s rule reads its background, padding and margin from the three tokens', [
        (bool) preg_match('/background:\s*var\(--alfa-filters-column-surface\);/', $plain['column']),
        (bool) preg_match('/padding:\s*var\(--alfa-filters-column-padding\);/', $plain['column']),
        (bool) preg_match('/margin:\s*var\(--alfa-filters-column-margin\);/', $plain['column']),
        str_contains($plain['column'], 'var(--alfa-filters-surface)'),
    ], [true, true, true, false]);
    is_same('[FS1] the column\'s Clear all bar takes no inset of its own (the column\'s padding holds the bar and the form)', [str_contains($plain['bar'], 'display: flex'), (bool) preg_match('/padding/', $plain['bar'])], [true, false]);
    is_same('[FS1] the column\'s rule forces nothing, so a template\'s own rule still wins', str_contains($plain['column'], '!important'), false);

    // [FS2] A Background colour.
    $light = written(['style_surface' => '#f5f5f5']);
    is_same('[FS2] ★ a Background colour paints the column with the panel\'s surface and gives it its padding, 1rem unless set', column_tokens($light['instance']), ['--alfa-filters-column-surface' => 'var(--alfa-filters-surface)', '--alfa-filters-column-padding' => '1rem']);
    is_same('[FS2] the colour itself is the panel\'s surface token', (bool) preg_match('/--alfa-filters-surface:#f5f5f5;/', $light['instance']), true);
    is_same('[FS2] a padding and a margin set are written in pixels', column_tokens(written(['style_surface' => '#f5f5f5', 'column_padding' => '5', 'column_margin' => '10'])['instance']), ['--alfa-filters-column-margin' => '10px', '--alfa-filters-column-surface' => 'var(--alfa-filters-surface)', '--alfa-filters-column-padding' => '5px']);
    is_same('[FS2] within 0 to 80', column_tokens(written(['style_surface' => '#f5f5f5', 'column_padding' => '500', 'column_margin' => '-4'])['instance']), ['--alfa-filters-column-margin' => '0px', '--alfa-filters-column-surface' => 'var(--alfa-filters-surface)', '--alfa-filters-column-padding' => '80px']);
    is_same('[FS2] a padding set without a colour is not written; a margin is', column_tokens(written(['column_padding' => '5', 'column_margin' => '10'])['instance']), ['--alfa-filters-column-margin' => '10px']);

    // [FS3] A dark Background alone.
    $dark = written(['style_surface_dark' => '#202020']);
    is_same('[FS3] ★ a dark Background alone writes no column token on the instance rule', column_tokens($dark['instance']), []);
    is_same('[FS3] it paints the column in dark mode, under both of the dark rule\'s selectors', [column_tokens($dark['dark']), substr_count($dark['dark'], '--alfa-filters-column-surface:var(--alfa-filters-surface);')], [['--alfa-filters-column-surface' => 'var(--alfa-filters-surface)', '--alfa-filters-column-padding' => '1rem'], 2]);
    is_same('[FS3] a light colour alone leaves the dark rule unwritten (the module\'s own dark surface paints the column there)', $light['dark'], '');

    // [FS4] The floating button.
    $fixed = written(['fixed_btn' => 1, 'style_surface' => '#f5f5f5']);
    is_same('[FS4] with the floating button the panel is never a column: no column rule', [$fixed['column'], \count(array_filter($fixed['styles'], static fn (string $style): bool => str_contains($style, '@media (min-width:')))], ['', 0]);

    // [FS5] The stylesheet.
    $css = (string) file_get_contents(filters_path('media/css/filters.css'));
    $root = preg_match('/:where\(\.mod-alfa-filters-wrapper\) \{(.*?)\n\}/s', $css, $block) ? $block[1] : '';
    is_same('[FS5] ★ the column\'s defaults are declared on the module\'s root at no weight of its own', [
        (bool) preg_match('/--alfa-filters-column-surface:\s*transparent;/', $root),
        (bool) preg_match('/--alfa-filters-column-padding:\s*0;/', $root),
        (bool) preg_match('/--alfa-filters-column-margin:\s*0;/', $root),
    ], [true, true, true]);
    is_same('[FS5] the panel over the page keeps its own surface and its own padding', [
        (bool) preg_match('/\.filters-offcanvas:modal \.filters-wrapper-inner \{\s*background: var\(--alfa-filters-surface\);/', $css),
        (bool) preg_match('/\.filters-offcanvas:modal \.mod-alfa-filters \{\s*padding: var\(--alfa-filters-panel-padding\);/', $css),
    ], [true, true]);

    // [FS6] The form.
    $manifest = simplexml_load_file(filters_path(FILTERS_NAME . '.xml'));
    $field = static fn (string $name): ?\SimpleXMLElement => $manifest->xpath('//field[@name="' . $name . '"]')[0] ?? null;
    is_same('[FS6] ★ each padding and margin box shows its default as its hint', [(string) $field('column_margin')['hint'], (string) $field('column_padding')['hint'], (string) $field('panel_padding')['hint']], ['0', '16', '16']);
    is_same('[FS6] the column\'s padding is offered while a Background colour is chosen, light or dark, and the column exists; its margin while the column exists', [(string) $field('column_padding')['showon'], (string) $field('column_margin')['showon']], ['style_surface!:[OR]style_surface_dark!:[AND]fixed_btn:0', 'fixed_btn:0']);
    is_same('[FS6] the boxes are numbers from 0 to 80 with nothing stored by default (Joomla\'s number field, with its CSS variable on a line under it)', array_map(static fn (string $name): array => [(string) $field($name)['type'], (string) $field($name)['min'], (string) $field($name)['max'], (string) $field($name)['default']], ['column_margin', 'column_padding']), [['number', '0', '80', ''], ['number', '0', '80', '']]);
    is_same('[FS6] ★ the Layout field is a form-select with the moduleLayout rule', [(string) $field('layout')['type'], (string) $field('layout')['class'], (string) $field('layout')['validate']], ['modulelayout', 'form-select', 'moduleLayout']);

    $defined = array_keys(parse_ini_file(filters_path('language/en-GB/' . FILTERS_NAME . '.ini'), false, INI_SCANNER_RAW) ?: []);
    preg_match_all('/' . FILTERS_PREFIX . '[A-Z0-9_]*[A-Z0-9]/', (string) file_get_contents(filters_path(FILTERS_NAME . '.xml')), $named);
    $sys = array_keys(parse_ini_file(filters_path('language/en-GB/' . FILTERS_NAME . '.sys.ini'), false, INI_SCANNER_RAW) ?: []);
    is_same('[FS6] every language key the manifest names is defined', array_values(array_diff(array_unique($named[0]), $defined, $sys)), []);

    // The shop's core files the module reads through, from the repository or from the site.
    $core = static function (string $repository, string $site) use ($docroot): string {
        $own = \dirname(__DIR__, 2) . '/' . $repository;

        return (string) file_get_contents(is_file($own) ? $own : $docroot . '/' . $site);
    };

    // The module's helper (the class with getAvailableFilters()) and its store.
    $helperFile = array_values(array_filter(
        glob(FILTERS_MODULE . '/src/Helper/*Helper.php') ?: [],
        static fn (string $file): bool => str_contains((string) file_get_contents($file), 'public static function getAvailableFilters('),
    ))[0] ?? '';
    $helper = FILTERS_NS . 'Helper\\' . basename($helperFile, '.php');
    $store = FILTERS_NS . 'Helper\\FacetStore';
    $histogram = method_exists($helper, 'getPriceHistogram');
    $labels = str_contains((string) file_get_contents($helperFile), 'getAvailableLabels(');

    // Joomla's cache: an array, kept by the callback controller the store is made with.
    StandInCacheFactory::$controller = new class () extends \Joomla\CMS\Cache\Controller\CallbackController {
        public function __construct()
        {
            // The controller's cache, stood in by reflection: what the store asks of it is get() alone.
            (new \ReflectionProperty(\Joomla\CMS\Cache\CacheController::class, 'cache'))->setValue($this, new class () {
                public function get($id, $group = null): mixed
                {
                    return \StandInCacheFactory::$entries[$id] ?? false;
                }
            });
        }

        public function store($data, $id, $group = null, $wrkarounds = true)
        {
            \StandInCacheFactory::$entries[$id] = serialize($data);

            return true;
        }
    };

    /** A new request: the request's answers, the price range it kept and the cache it made go; the store stays. */
    $request = static function (array $state = [], array $alfa = [], bool $online = true) use ($store, $helper): void {
        foreach ([[$store, 'answers', []], [$store, 'cache', null], [$helper, 'priceRange', null]] as [$class, $property, $value]) {
            (new ReflectionProperty($class, $property))->setValue(null, $value);
        }

        StandInItemsModel::$calls = [];
        StandInItemsModel::$state = $state;
        \Joomla\CMS\Component\ComponentHelper::$alfa = $alfa + ['enable_cache' => 1];
        \Alfa\Component\Alfa\Site\Helper\ShopMode::$online = $online;
    };
    $asked = static fn (): array => (static function (array $counts): array {
        ksort($counts);

        return $counts;
    })(array_count_values(StandInItemsModel::$calls));
    $once = static fn (array $facets): array => (static function (array $counts): array {
        ksort($counts);

        return $counts;
    })(array_fill_keys($facets, 1));
    $facets = array_merge(['fields', 'manufacturers', 'price', 'stamp', 'stock', 'total'], $labels ? ['labels'] : [], $histogram ? ['histogram'] : []);
    // The Discount section hidden by the module's own choice: what is counted here is the panel's other facets.
    $settings = new \Joomla\Registry\Registry(['product_count' => 1, 'show_discount' => '0']);

    // [FS7] The counts, stored.
    $request();
    $first = $helper::getAvailableFilters($settings);
    $helper::getAvailableFilters($settings);
    $helper::getAvailableFilters($settings);
    is_same('[FS7] ★ asked three times in a request (the dispatcher\'s two checks and its layout), the panel is counted once', $asked(), $once($facets));
    is_same('[FS7] the price range and the number of products come with the same answer, rounded out as the slider reads it', [$helper::getMinMaxPrice(), $helper::getResultCount(), $asked()], [['min' => 9.0, 'max' => 121.0], 6, $once($facets)]);

    $request();
    is_same('[FS7] ★ a later request of the same state and context is served from the store: only the stamp is read', [$helper::getAvailableFilters($settings), $helper::getMinMaxPrice(), $helper::getResultCount(), $asked()], [$first, ['min' => 9.0, 'max' => 121.0], 6, ['stamp' => 1]]);

    StandInItemsModel::$stamp = [2, 1];
    $request();
    $helper::getAvailableFilters($settings);
    $revision = $asked();
    StandInItemsModel::$stamp = [2, 2];
    $request();
    $helper::getAvailableFilters($settings);
    is_same('[FS7] the catalogue revision moving, or the inventory version: counted again', [$revision, $asked()], [$once($facets), $once($facets)]);

    $age = static function (int $seconds): void {
        foreach (StandInCacheFactory::$entries as $id => $stored) {
            $entry = unserialize($stored);
            $entry['built'] = time() - $seconds;
            StandInCacheFactory::$entries[$id] = serialize($entry);
        }
    };
    $age($store::MAX_AGE - 5);
    $request();
    $helper::getAvailableFilters($settings);
    $young = $asked();
    $age($store::MAX_AGE + 1);
    $request();
    $helper::getAvailableFilters($settings);
    is_same('[FS7] served while it is at most MAX_AGE old, counted again past it', [$young, $asked()], [['stamp' => 1], $once($facets)]);

    $request(['filter.manufacturer' => [3]]);
    $helper::getAvailableFilters($settings);
    $other = $asked();
    $request(['filter.manufacturer' => [3]]);
    $helper::getAvailableFilters(new \Joomla\Registry\Registry(['product_count' => 0, 'show_discount' => '0']));
    is_same('[FS7] another filter state, other settings that change what is counted: counted again', [$other, $asked()], [$once($facets), $once(array_diff($facets, ['stock']))]);

    // Two states whose keys share a place.
    $slot = static fn (array $counts, array $state): int => hexdec(substr(md5(serialize([md5(serialize($state)), $counts])), 0, 6)) % $store::SLOTS;
    $shared = null;

    for ($a = 1, $places = []; $shared === null && $a < 5000; $a++) {
        $place = $slot([true, false], ['filter.manufacturer' => [$a]]);

        if (isset($places[$place])) {
            $shared = [$places[$place], $a];
        }

        $places[$place] = $a;
    }

    $request(['filter.manufacturer' => [$shared[0]]]);
    $helper::getAvailableFilters($settings);
    $request(['filter.manufacturer' => [$shared[1]]]);
    $helper::getAvailableFilters($settings);
    $request(['filter.manufacturer' => [$shared[0]]]);
    $helper::getAvailableFilters($settings);
    is_same('[FS7] an entry is served only to its own key: a state whose place another took is counted again', $asked(), $once($facets));

    StandInCacheFactory::$entries = [];

    for ($a = 1; $a <= 3 * $store::SLOTS; $a++) {
        $request(['filter.manufacturer' => [$a]]);
        $helper::getAvailableFilters($settings);
    }

    is_same('[FS7] ★ the store never holds more than SLOTS entries, however many states are reached', [\count(StandInCacheFactory::$entries) <= $store::SLOTS, \count(StandInCacheFactory::$entries) > $store::SLOTS / 2], [true, true]);

    StandInCacheFactory::$entries = [];
    $request([], ['enable_cache' => 0]);
    $helper::getAvailableFilters($settings);
    $helper::getAvailableFilters($settings);
    $off = $asked();
    $request([], ['enable_cache' => 0]);
    $helper::getAvailableFilters($settings);
    is_same('[FS7] the shop\'s caching off: nothing stored, counted once a request', [$off, $asked(), StandInCacheFactory::$entries], [$once(array_diff($facets, ['stamp'])), $once(array_diff($facets, ['stamp'])), []]);

    $made = array_values(array_filter(StandInCacheFactory::$made, static fn (array $made): bool => ($made[1]['defaultgroup'] ?? '') === $store::GROUP))[0] ?? [];
    is_same('[FS7] the store is Joomla\'s cache, the module\'s own group, kept MAX_AGE, on whatever the site\'s caching', [$made[0] ?? '', $store::GROUP, $made[1]['caching'] ?? null, $made[1]['lifetime'] ?? null], ['callback', FILTERS_NAME, true, (int) ceil($store::MAX_AGE / 60)]);
    is_same('[FS7] MAX_AGE is the category tree\'s own (the panel\'s figures and the tree\'s are never apart for longer)', preg_match('/COUNT_TREE_MAX_AGE = (\d+);/', $core('site/src/Helper/CategoryHelper.php', 'components/com_alfa/src/Helper/CategoryHelper.php'), $tree) ? (int) $tree[1] : null, $store::MAX_AGE);

    $model = $core('site/src/Model/ItemsModel.php', 'components/com_alfa/src/Model/ItemsModel.php');
    is_same('[FS7] the key and the stamp are the items model\'s: the facet states it copies, the visitor\'s context and the Options, and [catalogue revision, inventory version]', [
        substr_count($model, 'foreach (self::FACET_STATES as $key) {'),
        (bool) preg_match('/public function getFacetKey\(\): string\s*\{.*?MultilingualHelper::getCurrentLanguageTag\(\),\s*\(new CatalogAccessPolicy\(\)\)->cacheKey\(\),.*?PriceIndexSyncService::readContext\(context: PriceContext::fromSession\(\)\).*?PriceIndexSyncService::isBuilding\(\),\s*\(new StockVisibilityPolicy\(\)\)->cacheKey\(\),\s*ComponentHelper::getParams\(\'com_alfa\'\)->toString\(\),/s', $model),
        str_contains($model, 'return [CatalogueRevision::current(db: $db), InventoryAvailabilityService::inventoryVersion(db: $db)];'),
    ], [2, true, true]);

    $revisionFile = $core('administrator/src/Service/Catalog/CatalogueRevision.php', 'administrator/components/com_alfa/src/Service/Catalog/CatalogueRevision.php');
    is_same('[FS7] ★ the catalogue revision moves after the commit at every change point: the administrator\'s saves, state changes and deletes of the catalogue\'s records, every write of the price index, the products\' visibility, categories and manufacturers, products owed a rebuild', [
        substr_count($core('administrator/src/Model/AlfaAdminModel.php', 'administrator/components/com_alfa/src/Model/AlfaAdminModel.php'), 'CatalogueRevision::changedFor($this->alfaEntity);'),
        (bool) preg_match("/private const ENTITIES = \['item', 'category', 'manufacturer', 'itemfield', 'label', 'discount'\];/", $revisionFile),
        (bool) preg_match('/self::\$announcement = null;\s*\/\/[^\n]*\n\s*CatalogueRevision::moved\(\);/', $core('administrator/src/Service/PriceIndexSyncService.php', 'administrator/components/com_alfa/src/Service/PriceIndexSyncService.php')),
        substr_count($core('administrator/src/Service/Catalog/VisibilityNotifier.php', 'administrator/components/com_alfa/src/Service/Catalog/VisibilityNotifier.php'), 'CatalogueRevision::moved();'),
        substr_count($core('administrator/src/Service/Catalog/EntityChangeNotifier.php', 'administrator/components/com_alfa/src/Service/Catalog/EntityChangeNotifier.php'), 'CatalogueRevision::moved();'),
        substr_count($core('administrator/src/Service/Projection/ProjectionManager.php', 'administrator/components/com_alfa/src/Service/Projection/ProjectionManager.php'), 'CatalogueRevision::moved();'),
        str_contains($revisionFile, "PostCommit::defer(db: \$db, label: 'the catalogue revision moved'") && str_contains($revisionFile, " ON DUPLICATE KEY UPDATE ' . \$db->quoteName('value') . ' = CAST(' . \$db->quoteName('value') . ' AS UNSIGNED) + 1'"),
    ], [3, true, true, 1, 1, 2, true]);

    // Every filter state the items model reads is one its facets are read under, and so one the key holds.
    preg_match('/public const FACET_STATES = \[(.*?)\];/s', $model, $declared);
    preg_match_all("/'((?:filter|search)\.[a-z_]+)'/", $declared[1] ?? '', $facetStates);
    preg_match_all("/getState\('(filter\.[a-z_]+)'/", $model, $read);
    is_same('[FS7] ★ every filter the items model applies is a facet state, so the stored counts and the facet sub-models follow it (Only featured included)', [array_values(array_diff(array_unique($read[1]), $facetStates[1])), \in_array('filter.featured', $facetStates[1], true)], [[], true]);

    $featuredTrait = $core('administrator/src/Model/Traits/HasFeaturedTrait.php', 'administrator/components/com_alfa/src/Model/Traits/HasFeaturedTrait.php');
    is_same('[FS7] ★ the Featured and Unfeatured actions (and the star) move the catalogue revision after their commit, in the transaction that writes the flag, only when a record changed', [
        (bool) preg_match('/if \(\$changing !== \[\]\) \{.*?\$this->featuredChanged\(ids: \$changing\);\s*(?:\/\/[^\n]*\n\s*)*CatalogueRevision::changedFor\(entity: \$this->alfaEntity, db: \$db\);[^{}]*\}\s*TransactionState::commitLevel\(db: \$db\);/s', $featuredTrait),
        str_contains($revisionFile, 'public static function changedFor(string $entity, ?DatabaseDriver $db = null): void'),
    ], [true, true]);

    // [FS8] The Discount option.
    $natural = FILTERS_NS . 'Section\\FilterSections';
    $discountField = $field('show_discount');
    is_same('[FS8] ★ Use Global by default, Joomla\'s pattern: the module\'s own Show or Hide after it, the Options\' Discount filter named, with no default of the field\'s own', $discountField === null ? null : [
        (string) $discountField['type'], (string) $discountField['default'], (string) $discountField['globalparam'], isset($discountField['shopdefault']), (string) $discountField['validate'],
        array_map(static fn (\SimpleXMLElement $option): array => [(string) $option['value'], (string) $option], $discountField->xpath('option')),
    ], ['ShopOption', '', 'discount_filter', false, 'options', [['1', 'JSHOW'], ['0', 'JHIDE']]]);
    is_same('[FS8] ★ the field is the component\'s one base for Use Global (InheritsGlobalParam), whose fallback is the Options form\'s default', \in_array(
        'Alfa\\Component\\Alfa\\Administrator\\Field\\InheritsGlobalParam',
        class_uses(FILTERS_NS . 'Field\\ShopOptionField') ?: [],
        true,
    ), true);
    /** The choices the module's field offers while the Options hold the values given. */
    $choices = static function (array $alfa) use ($discountField): array {
        \Joomla\CMS\Component\ComponentHelper::$alfa = $alfa;
        $class = FILTERS_NS . 'Field\\ShopOptionField';
        $input = new $class();
        $input->setup($discountField, '');

        return array_map(static fn (object $option): array => [$option->value, $option->text], (new ReflectionMethod($class, 'getOptions'))->invoke($input));
    };
    is_same('[FS8] ★ its first choice, Use Global, names what the Options hold: the Options form\'s default, Show, where they were never saved, Show, Hide', [$choices([]), $choices(['discount_filter' => 1])[0], $choices(['discount_filter' => 0])[0]], [
        [['', 'JGLOBAL_USE_GLOBAL (JSHOW)'], ['1', 'JSHOW'], ['0', 'JHIDE']], ['', 'JGLOBAL_USE_GLOBAL (JSHOW)'], ['', 'JGLOBAL_USE_GLOBAL (JHIDE)'],
    ]);

    /** Whether the Discount section is counted and drawn, for the module's settings and the shop's Options. */
    $section = static function (array $own, array $alfa) use ($request, $helper, $asked): array {
        // Each case counted afresh: what an earlier case stored is not served to it.
        StandInCacheFactory::$entries = [];
        $request([], $alfa);
        $settings = new \Joomla\Registry\Registry(['product_count' => 1] + $own);
        $filters = $helper::getAvailableFilters($settings);

        return [\in_array('discount', $helper::getSectionOrder($settings, $filters), true), isset($asked()['discounts:counts']) || isset($asked()['discounts:names']), $filters['discount'] !== []];
    };
    $shown = [true, true, true];
    $hidden = [false, false, false];
    is_same('[FS8] ★ Use Global follows the Options\' Discount filter: counted and drawn where they were never saved and with Show; neither with Hide', [
        $section([], []), $section(['show_discount' => ''], ['discount_filter' => 1]), $section([], ['discount_filter' => 0]),
    ], [$shown, $shown, $hidden]);
    is_same('[FS8] ★ the module\'s own choice wins over the Options: its Show with the Options at Hide, its Hide with the Options at Show', [
        $section(['show_discount' => '1'], ['discount_filter' => 0]), $section(['show_discount' => '0'], ['discount_filter' => 1]),
    ], [$shown, $hidden]);
    is_same('[FS8] a Yes or No a 2.3.0 build stored, which the update keeps as the module\'s own Show or Hide (script.php switchesToChoices(), the retired-settings suite\'s RT3), follows it whatever the Options hold', [
        $section(['show_discount' => '1'], ['discount_filter' => 0]), $section(['show_discount' => '0'], []),
    ], [$shown, $hidden]);
    StandInCacheFactory::$entries = [];

    $on = new \Joomla\Registry\Registry(['product_count' => 1, 'show_discount' => 1]);
    $request();
    $with = $helper::getAvailableFilters($on);
    $order = $helper::getSectionOrder($on, $with);
    is_same('[FS8] ★ on: its section stands right after On sale, and the rules are read once, with their counts, and handed to the panel', [
        array_search('discount', $order, true) === array_search('on_sale', $order, true) + 1,
        $asked()['discounts:counts'] ?? 0,
        $with['discount'],
    ], [true, 1, StandInItemsModel::$rules]);

    $request();
    $helper::getAvailableFilters($on);
    $stored = $asked();
    $request();
    $helper::getAvailableFilters(new \Joomla\Registry\Registry(['product_count' => 0, 'show_discount' => 1]));
    is_same('[FS8] stored with the panel\'s other counts; with counts hidden the rules are read without them', [$stored, $asked()['discounts:names'] ?? 0], [['stamp' => 1], 1]);

    $request([], [], false);
    is_same('[FS8] never in catalogue-only mode, whatever the switch', \in_array('discount', $helper::getSectionOrder($on, $helper::getAvailableFilters($on)), true), false);

    is_same('[FS8] ★ the panel\'s built-in sections, in their natural order, the same in every edition of the module: the labels before the item fields, the discount rules and New arrivals among the sale controls', [$natural::FIXED_BEFORE, $natural::FIXED_AFTER], [['category', 'manufacturer', 'label'], ['stock', 'price', 'ordering', 'limit', 'on_sale', 'discount', 'new', 'discount_amount', 'discount_percent']]);
    is_same('[FS8] the labels are counted with the panel, and New arrivals is the shop\'s own filter field, drawn in its section', [
        $labels,
        str_contains((string) file_get_contents($helperFile), "\$newHtml = \$render('new', 'filter');"),
        (bool) preg_match("/<\?php case 'new': \?>.*?<\?= \\\$form_fields\['new'\]; \?>/s", (string) file_get_contents(filters_path('tmpl/default_form_content.php'))),
    ], [true, true, true]);

    $template = (string) file_get_contents(filters_path('tmpl/default_filters.php'));
    $composer = (string) file_get_contents(filters_path('tmpl/default_form_content.php'));
    $script = (string) file_get_contents(filters_path('media/js/filters.js'));
    is_same('[FS8] ★ the rules are a flat list of checkboxes named filter[discount][] (several read as OR), each with its count, ticked from the request, and reset with the others', [
        (bool) preg_match('/\$isCatalogueSection = static fn \(string \$key\): bool => \\\\in_array\(\$key, \[[^\]]*\'discount\'[^\]]*\], true\)/', $composer),
        str_contains($template, 'name="filter[<?= $afSectionKey ?>][]"'),
        str_contains($template, '$isChecked = in_array($optionId, $alfa_active_filters[$afSectionKey] ?? []);'),
        str_contains($template, '<span class="af-count">(<?= (int) $optionCountShown ?>)</span>'),
        substr_count($script, "['manufacturer', 'label', 'discount'].forEach((section) => {"),
    ], [true, true, true, true, 2]);

    $strings = [];

    foreach (glob(\dirname(filters_path('language/en-GB/' . FILTERS_NAME . '.ini'), 2) . '/*/' . FILTERS_NAME . '.ini') ?: [] as $file) {
        $strings[basename(\dirname($file))] = parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];
    }

    is_same('[FS8] its section is named in every language the module ships', array_keys(array_filter($strings, static fn (array $keys): bool => !isset($keys[FILTERS_PREFIX . 'FILTER_DISCOUNT'], $keys[FILTERS_PREFIX . 'SHOW_DISCOUNT_LABEL'], $keys[FILTERS_PREFIX . 'SHOW_DISCOUNT_DESC']))), []);
    is_same('[FS8] the panel\'s composer lists it by that name', str_contains((string) file_get_contents(FILTERS_MODULE . '/src/Section/FilterSections.php'), "'discount' => '" . FILTERS_PREFIX . "FILTER_DISCOUNT',"), true);
    is_same('[FS8] ★ the items model reads the rules as the listing\'s discount filter does: without its own selection, from the rules the index recorded beside the visitor\'s row, published and in the shop\'s filters, one grouped count; none when no price is read, the module\'s choice deciding and not the Options; the customer\'s name first', [
        (bool) preg_match('/public function getAvailableDiscounts\(bool \$withCounts = false\): array\s*\{\s*if \(!ShopMode::sellsOnline\(\) \|\| !\$this->pricesReadable\(\) \|\| PriceIndexSyncService::isBuilding\(\)\) \{\s*return \[\];\s*\}\s*\$model = \$this->createFilterSubModel\(\[\'filter\.discount\'\]\);/', $model),
        str_contains($model, "->join('INNER', \$db->quoteName(PriceIndexSyncService::DISCOUNTS_TABLE, 'pd') . ' ON ' . implode(' AND ', array_map(\$row, ['context_id', 'item_id', 'combination_id', 'valid_from'])))"),
        str_contains($model, "' AND ' . \$db->quoteName('dr.state') . ' = 1 AND ' . \$db->quoteName('dr.filterable') . ' = 1')"),
        str_contains($model, "->select(\$db->quoteName('pd.discount_id') . ', COUNT(DISTINCT ' . \$db->quoteName('a.id') . ') AS ' . \$db->quoteName('cnt'))"),
        str_contains($model, "\$name = trim((string) (\$rule->name_customer ?? '')) ?: trim((string) (\$rule->name ?? ''));"),
    ], [true, true, true, true, true]);

    // [FS9] The two switches of the discount filter: a rule's own, and the Options' of the list's own filters and the modules set to Use Global.
    $shown = (bool) preg_match('/private static function discountFilterShown\(\): bool\s*\{\s*return \(int\) ComponentHelper::getParams\(\'com_alfa\'\)->get\(\'discount_filter\', 1\) === 1;\s*\}/', $model);
    $options = simplexml_load_string($core('administrator/config.xml', 'administrator/components/com_alfa/config.xml'));
    $option = $options ? ($options->xpath('//fieldset[@name="general_catalog"]/field[@name="discount_filter"]')[0] ?? null) : null;
    $discountForm = simplexml_load_string($core('administrator/forms/discount.xml', 'administrator/components/com_alfa/forms/discount.xml'));
    $ruleSwitch = $discountForm ? ($discountForm->xpath('//field[@name="filterable"]')[0] ?? null) : null;
    is_same('[FS9] ★ the Options offer Discount filter (Catalog, a Hide or Show switch, Show by default), read by the items model for the list\'s own filters, its bar, and by the module\'s helper for a module set to Use Global', [
        $option === null ? null : [(string) $option['type'], (string) $option['layout'], (string) $option['default'], array_map(static fn ($node): string => (string) $node, $option->xpath('option'))],
        $shown,
        substr_count($model, 'self::discountFilterShown()'), // the bar alone
        (bool) preg_match("/public static function showsDiscount\\(Registry \\\$params\\): bool\\s*\\{\\s*\\\$own = \\(string\\) \\\$params->get\\('show_discount', ''\\);\\s*return \\\$own === ''\\s*\\? \\(int\\) ComponentHelper::getParams\\('com_alfa'\\)->get\\('discount_filter', 1\\) === 1\\s*: \\\$own === '1';/", (string) file_get_contents($helperFile)),
    ], [['radio', 'joomla.form.field.radio.switcher', '1', ['JHIDE', 'JSHOW']], true, 1, true]);
    is_same('[FS9] ★ a rule\'s own switch, In the shop\'s filters (Yes by default, a whole number), and the facet reads only the rules set to it', [
        $ruleSwitch === null ? null : [(string) $ruleSwitch['type'], (string) $ruleSwitch['layout'], (string) $ruleSwitch['default'], (string) $ruleSwitch['filter']],
        str_contains($model, "\$db->quoteName('dr.filterable') . ' = 1')"),
    ], [['radio', 'joomla.form.field.radio.switcher', '1', 'integer'], true]);
    $bar = $core('site/layouts/joomla/searchtools/default/filters.php', 'components/com_alfa/layouts/joomla/searchtools/default/filters.php');
    is_same('[FS9] ★ the list\'s bar shows the rules that narrow the list only while the Options show the filter and every one of them is in the shop\'s filters; otherwise it carries them unseen, as one hidden value, so a submit keeps the list a menu item made, and the bar draws a hidden filter bare', [
        (bool) preg_match('/\} elseif \(self::discountFilterShown\(\) && \$this->offeredDiscounts\(\$discountIds\) === \$discountIds\) \{\s*\$form->setFieldAttribute\(\'discount\', \'only\', implode\(\',\', \$discountIds\), \'filter\'\);\s*\} else \{\s*foreach \(\[\'type\' => \'hidden\', \'layout\' => \'joomla\.form\.field\.hidden\', \'multiple\' => \'false\'\] as \$attribute => \$value\) \{\s*\$form->setFieldAttribute\(\'discount\', \$attribute, \$value, \'filter\'\);\s*\}\s*\$form->setValue\(\'discount\', \'filter\', implode\(\',\', \$discountIds\)\);/', $model),
        (bool) preg_match("/->whereIn\(\\\$db->quoteName\('id'\), \\\$ids\)\s*->where\(\\\$db->quoteName\('filterable'\) \. ' = 1'\),/", $model),
        (bool) preg_match('/<\?php if \(\$field->hidden\) : \?>\s*<\?php echo \$field->input; \?>\s*<\?php elseif \(\$fieldName !== \'filter_search\'\) : \?>/', $bar),
    ], [true, true, true]);

    // [FS10] The Checkbox Disabled Color.
    $disabledToken = '--mod-alfa-filters-checkbox-color-disabled';
    /** The value a piece of CSS gives the disabled checkbox's token, each time it gives one. */
    $disabledValues = static function (string $css) use ($disabledToken): array {
        preg_match_all('/' . preg_quote($disabledToken, '/') . '\s*:\s*([^;}]+)/', $css, $found);

        return array_map('trim', $found[1]);
    };
    $none = written([]);
    $chosen = written(['checkbox_color_disabled' => '#aa1122']);
    $both = written(['checkbox_color_disabled' => '#aa1122', 'checkbox_color_disabled_dark' => '#33cc44']);
    $darkOnly = written(['checkbox_color_disabled_dark' => '#33cc44']);
    is_same('[FS10] ★ empty: the token is written nowhere, so the stylesheet\'s own look holds', $disabledValues(implode("\n", $none['styles'])), []);
    is_same('[FS10] ★ a colour is written on the instance rule, and only there', [$disabledValues($chosen['instance']), $disabledValues($chosen['dark'])], [['#aa1122'], []]);
    is_same('[FS10] ★ the dark colour is written in the dark rule, under both of its selectors, the light one on the instance rule', [$disabledValues($both['instance']), $disabledValues($both['dark'])], [['#aa1122'], ['#33cc44', '#33cc44']]);
    is_same('[FS10] a dark colour alone writes nothing on the instance rule', [$disabledValues($darkOnly['instance']), \count($disabledValues($darkOnly['dark']))], [[], 2]);
    $flat = preg_replace('/\s+/', ' ', (string) preg_replace('~/\*.*?\*/~s', '', $css));
    $disabledRule = preg_match('/:where\(\.mod-alfa-filters-wrapper\) \.mod-alfa-filters input\[type="checkbox"\]:disabled \{([^}]*)\}/', $flat, $rule) ? trim($rule[1]) : '';
    is_same('[FS10] ★ the disabled checkbox\'s rule reads the token for its border and its fill, today\'s look as the fallback of each', $disabledRule,
        'border-color: var(' . $disabledToken . ', var(--alfa-filters-border)); background: var(' . $disabledToken . ', var(--alfa-filters-surface-hover)); cursor: not-allowed;');
    is_same('[FS10] the rule matches the panel\'s checkboxes: the checkbox the template draws in the module\'s form', [
        (bool) preg_match('/<form\b(?:[^>]|\?>)*?\sclass="mod-alfa-filters"/s', (string) file_get_contents(filters_path('tmpl/default.php'))),
        (bool) preg_match('/type="checkbox"/', implode('', array_map('file_get_contents', glob(filters_path('tmpl') . '/*.php') ?: []))),
    ], [true, true]);
    $darkBlocks = [];

    foreach ([
        '/:is\(:root\[data-theme="dark"\], :root\[data-theme-default="dark"\]:not\(\[data-theme\]\)\) \.mod-alfa-filters-wrapper \{([^}]*)\}/',
        '/@media \(prefers-color-scheme: dark\) \{ :is\(:root\[data-theme="auto"\], :root\[data-theme-default="auto"\]:not\(\[data-theme\]\)\) \.mod-alfa-filters-wrapper \{([^}]*)\}/',
    ] as $pattern) {
        $darkBlocks[] = preg_match($pattern, $flat, $block) ? $disabledValues($block[1]) : null;
    }

    is_same('[FS10] ★ the stylesheet\'s dark look, under both dark selectors, leaves the token alone, so a light colour carries into dark and, with none, the fallback draws the dark look', $darkBlocks, [[], []]);
    $disabledField = $field('checkbox_color_disabled');
    $disabledDark = $field('checkbox_color_disabled_dark');
    is_same('[FS10] the two settings store nothing by default, as hex colours, and show the token on their line', [
        [(string) $disabledField['type'], (string) $disabledField['format'], (string) $disabledField['default'], (string) $disabledField['cssvariables']],
        [(string) $disabledDark['type'], (string) $disabledDark['format'], (string) $disabledDark['default'], (string) $disabledDark['cssvariables']],
    ], [['color', 'hex', '', $disabledToken], ['color', 'hex', '', $disabledToken]]);

    // [FS11] A group's own number on its row of the composer.
    $sectionsClass = FILTERS_NS . 'Section\\FilterSections';
    $stored = '{"order":["label","category"],"hidden":["price"],"lengths":{"category":5,"field:3":0," manufacturer ":"12","label":-1,"field:9":"many","":4}}';
    is_same('[FS11] ★ the composer keeps a group\'s own number by its section key beside the order and the hidden set: 0 shows all, a negative or non-number is not kept', $sectionsClass::decode($stored), [
        'order' => ['label', 'category'], 'hidden' => ['price'], 'lengths' => ['category' => 5, 'field:3' => 0, 'manufacturer' => 12],
    ]);
    is_same('[FS11] the numbers leave the order and the shown sections as they were', [
        $sectionsClass::resolve(['category', 'manufacturer', 'label', 'price'], $stored),
        $sectionsClass::resolve(['category', 'manufacturer', 'label', 'price'], '{"order":["label","category"],"hidden":["price"]}'),
    ], [['label', 'category', 'manufacturer'], ['label', 'category', 'manufacturer']]);
    $groups = $helper::getGroupSettings(new \Joomla\Registry\Registry(['group_length' => 8, 'filter_sections' => $stored, 'group_lengths' => [['group' => 'label', 'length' => 3]]]));
    $groupsTemplate = (string) file_get_contents(filters_path('tmpl/default_filters.php'));
    is_same('[FS11] ★ the panel\'s Show more point is the group\'s own number, else the module\'s; a list the module no longer has is not read', [
        $groups['lengths'], $groups['length'],
        substr_count($groupsTemplate, "(\$groupSettings['lengths'][\$sectionKey] ?? \$groupSettings['length'])") + substr_count($groupsTemplate, "(\$groupSettings['lengths'][\$afSectionKey] ?? \$groupSettings['length'])"),
    ], [['category' => 5, 'field:3' => 0, 'manufacturer' => 12], 8, 2]);
    $composerField = (string) file_get_contents(FILTERS_MODULE . '/src/Field/FilterSectionsField.php');
    $composerScript = (string) file_get_contents(filters_path('media/js/sections-admin.js'));
    is_same('[FS11] ★ the composer draws a number box on every group row (the categories, the manufacturers, the labels, an item field) and on no other, the module\'s number its placeholder, its stored number its value', [
        str_contains($composerField, "if (\$isField || \\in_array(\$key, FilterSections::FIXED_BEFORE, true)) {"),
        str_contains($composerField, "' value=\"' . \$esc(\$saved['lengths'][\$key] ?? '') . '\"'"),
        str_contains($composerField, "' placeholder=\"' . \$esc(\$moduleLength) . '\"'"),
        str_contains($composerField, "\$moduleLength = max(0, (int) (\$this->form ? \$this->form->getValue('group_length', 'params', 8) : 8));"),
    ], [true, true, true, true]);
    is_same('[FS11] ★ its script stores the numbers of the rows drawn only, so a deleted field\'s number goes with its row, and stores again as a box changes', [
        (bool) preg_match("/rows\(\)\.forEach\(\(li\) => \{\s*const box = li\.querySelector\('\[data-afx-length\]'\);.*?lengths\[li\.dataset\.key\] = length;/s", $composerScript),
        str_contains($composerScript, 'payload.lengths = lengths;'),
        (bool) preg_match("/list\.addEventListener\('input', \(event\) => \{\s*if \(event\.target\.closest\('\[data-afx-length\]'\)\) \{\s*sync\(\);/", $composerScript),
    ], [true, true, true]);
    $groupStrings = parse_ini_file(filters_path('language/en-GB/' . FILTERS_NAME . '.ini'), false, INI_SCANNER_RAW) ?: [];
    is_same('[FS11] the Per group list, its picker and its words are gone; the row\'s box has its words', [
        $field('group_lengths'), \count($manifest->xpath('//field[@type="FilterGroup"]') ?: []), is_file(FILTERS_MODULE . '/src/Field/FilterGroupField.php'),
        array_values(array_filter(array_keys($groupStrings), static fn (string $key): bool => str_contains($key, 'GROUP_LENGTHS'))),
        isset($groupStrings[FILTERS_PREFIX . 'SECTIONS_LENGTH']),
    ], [null, 0, false, [], true]);

    // The counts as the checks left them (read through a function: they are written by is_true() and is_same()).
    // [FS12] the opener field with the advanced settings.
    is_same('[FS12] the "Your own button" field is with the module\'s advanced settings, once, and in no other fieldset', [
        array_map(static fn (\SimpleXMLElement $set): string => (string) $set['name'], $manifest->xpath('//fieldset[field[@name="opener"]]') ?: []),
        \count($manifest->xpath('//field[@name="opener"]') ?: []),
        (string) ($field('opener')['type'] ?? ''),
    ], [['advanced'], 1, 'FiltersOpener']);

    // [FS13] the button of a chosen value, dressed by the module's own script and stylesheet.
    require_once \dirname(__DIR__) . '/harness/HeadlessChrome.php';
    $unmeasured = [];

    if (\HeadlessChrome::binary() === '') {
        $unmeasured[] = '[FS13]';
    } else {
        $sheets = ['Joomla' => $docroot . '/media/vendor/choicesjs/css/choices.min.css', 'Cassiopeia' => $docroot . '/media/templates/site/cassiopeia/css/vendor/choicesjs/choices.min.css'];
        $script = static fn (string $file): string => '<script>' . str_replace('</script', '<\\/script', (string) file_get_contents($file)) . '</script>';
        $buttons = array_map(static fn (string $sheet): mixed => \HeadlessChrome::session(
            '<!doctype html><meta charset="utf-8"><style>' . file_get_contents($sheet) . '</style><style>' . file_get_contents(filters_path('media/css/filters.min.css')) . '</style>'
            . '<div class="mod-alfa-filters-wrapper" data-module-id="7"><form class="mod-alfa-filters" name="alfaFilterForm"><div class="af-form-content">'
            . '<select class="af-field-select" multiple data-remove-label="Remove: %s"><option selected>Red</option><option>Blue</option></select></div></form></div>'
            . $script($docroot . '/media/vendor/choicesjs/js/choices.min.js') . $script(filters_path('media/js/filters.min.js')),
            static fn (\HeadlessChromeTab $tab): mixed => $tab->evaluate('[...document.querySelectorAll(".choices__button")].map((button) => [button.getAttribute("aria-label"), button.textContent, button.getBoundingClientRect().height >= parseFloat(getComputedStyle(button).fontSize)])'),
        ), $sheets);
        is_same('[FS13] ★ the button that takes a chosen value out is named with it, has no words and is a line high', $buttons, array_fill_keys(array_keys($sheets), [['Remove: Red', '', true]]));
    }

    // [FS14] the category list, with its products counted and not.
    $categories = static function (bool $counted, int $subcategories): array {
        $one = static fn (int $id, string $name, array $counts, array $children = []): object => (object) (['id' => $id, 'name' => $name, 'children' => $children]
            + ($counted ? array_combine(['product_count', 'direct_product_count'], $counts) : []));
        \Joomla\CMS\Component\ComponentHelper::$alfa = ['include_subcategories' => $subcategories];
        $alfa_filters = ['category' => [$one(5, 'Tops', [12, 4], [$one(6, 'Shirts', [8, 8])])]];
        $groupSettings = ['icon' => 'none', 'turn' => false, 'search' => 0, 'length' => 0, 'lengths' => []];
        $afSectionKeys = ['category'];
        $moduleId = 7;
        $raised = [];
        set_error_handler(static function (int $level, string $message) use (&$raised): bool {
            $raised[] = $message;

            return true;
        });
        ob_start();
        require filters_path('tmpl/default_filters.php');
        preg_match_all('~<label class="af-label"[^>]*>(.*?)</label>~s', (string) ob_get_clean(), $labels);
        restore_error_handler();

        return [array_map(static fn (string $label): string => trim(strip_tags($label)), $labels[1]), $raised];
    };
    is_same('[FS14] ★ Show the number of products on No: a category is drawn with its name alone, and PHP raises no warning', [$categories(false, 1), $categories(false, 0)], array_fill(0, 2, [['Tops', 'Shirts'], []]));
    is_same('[FS14] with counts, a category\'s number is with its subcategories\' products or without, as the Options say', [$categories(true, 1), $categories(true, 0)], [[['Tops (12)', 'Shirts (8)'], []], [['Tops (4)', 'Shirts (8)'], []]]);

    [$passed, $failed] = tally();
    echo ($failed > 0 ? "  {$failed} FAILED, " : '  ') . "{$passed}/" . ($passed + $failed) . " passed\n";

    exit(\HeadlessChrome::exitCode(fail: $failed, unmeasured: $unmeasured));
}

namespace Joomla\CMS\Dispatcher {
    /** The parent the module's dispatcher extends; nothing of it runs here. */
    abstract class AbstractModuleDispatcher
    {
    }
}

namespace Joomla\CMS\WebAsset {
    /** Records the inline styles and scripts a dispatcher adds. */
    class WebAssetManager
    {
        /** @var list<string> */
        public array $styles = [];

        /** @var list<string> */
        public array $scripts = [];

        public function addInlineStyle(string $content): static
        {
            $this->styles[] = $content;

            return $this;
        }

        public function addInlineScript(string $content): static
        {
            $this->scripts[] = $content;

            return $this;
        }
    }
}

namespace Joomla\CMS {
    /** The application and the container, as far as the module's helper and its store ask them. */
    final class Factory
    {
        public static function getApplication(): object
        {
            return new class () {
                public function getLanguage(): object
                {
                    return new class () {
                        public function load(string $extension = 'joomla', string $basePath = ''): bool
                        {
                            return true;
                        }
                    };
                }

                public function bootComponent(string $component): object
                {
                    return new class () {
                        public function getMVCFactory(): object
                        {
                            return new class () {
                                public function createModel(string $name, string $prefix = '', array $config = []): object
                                {
                                    return \Alfa\Component\Alfa\Site\Model\ItemsModel::$instance ??= new \Alfa\Component\Alfa\Site\Model\ItemsModel();
                                }
                            };
                        }
                    };
                }
            };
        }

        public static function getContainer(): object
        {
            return new class () {
                public function get(string $id): object
                {
                    return $id === 'DatabaseDriver' ? new \StandInDatabase() : \StandInCacheFactory::$instance ??= new \StandInCacheFactory();
                }
            };
        }
    }
}

namespace Joomla\CMS\Language {
    /** Joomla's words, as their keys: a key put in words with figures shows them after it, KEY(figure). */
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }

        public static function alt(string $key, string $alt): string
        {
            return $key;
        }

        public static function sprintf(string $key, string ...$figures): string
        {
            return $key . '(' . implode(',', $figures) . ')';
        }
    }
}

namespace Joomla\CMS\Helper {
    /** Where a module's layout is: no template has one of its own here. */
    final class ModuleHelper
    {
        public static function getLayoutPath(string $module, string $layout = 'default'): string
        {
            return filters_path('tmpl/' . $layout . '.php');
        }
    }
}

namespace Joomla\CMS\Component {
    /** The shop's Options, as the case sets them. */
    final class ComponentHelper
    {
        /** @var array<string, mixed> */
        public static array $alfa = [];

        public static function getParams(string $option): \Joomla\Registry\Registry
        {
            return new \Joomla\Registry\Registry($option === 'com_alfa' ? self::$alfa : []);
        }
    }
}

namespace Alfa\Component\Alfa\Site\Helper {
    /** The category tree keeps its own store; nothing of it is under test here. */
    final class CategoryHelper
    {
        public static function getCategoryTree(int $parentId = 0, int $maxDepth = 0, bool $includeCount = false): array
        {
            return [];
        }
    }

    /** Whether the shop sells online, as the case sets it. */
    final class ShopMode
    {
        public static bool $online = true;

        public static function sellsOnline(): bool
        {
            return self::$online;
        }
    }
}

namespace Alfa\Component\Alfa\Site\Model {
    /**
     * The items model: every facet it is asked for is recorded, over a state and a stamp the case sets. It is the class
     * the module asks Models for, so it carries that name; the cases call it StandInItemsModel.
     */
    final class ItemsModel
    {
        public static ?self $instance = null;

        /** @var list<string> */
        public static array $calls = [];

        /** @var array<string, mixed> The listing's filter state. */
        public static array $state = [];

        /** @var array{0: int, 1: int} [catalogue revision, inventory version]. */
        public static array $stamp = [1, 1];

        /** @var array<int, array{id: int, name: string, count: int}> */
        public static array $rules = [14 => ['id' => 14, 'name' => 'Black Friday', 'count' => 3], 9 => ['id' => 9, 'name' => 'Spring', 'count' => 1]];

        public function getState($key, $default = null)
        {
            return self::$state[$key] ?? $default;
        }

        public function getFacetKey(): string
        {
            return md5(serialize(self::$state));
        }

        public function getFacetStamp(): array
        {
            self::$calls[] = 'stamp';

            return self::$stamp;
        }

        public function getAvailableManufacturers(): array
        {
            self::$calls[] = 'manufacturers';

            return [3 => ['id' => 3, 'name' => 'Acme']];
        }

        public function getAvailableLabels(bool $withCounts = false): array
        {
            self::$calls[] = 'labels';

            return [2 => ['id' => 2, 'name' => 'Eco'] + ($withCounts ? ['count' => 4] : [])];
        }

        public function getAvailableDiscounts(bool $withCounts = false): array
        {
            self::$calls[] = 'discounts:' . ($withCounts ? 'counts' : 'names');

            return $withCounts ? self::$rules : array_map(static fn (array $rule): array => ['id' => $rule['id'], 'name' => $rule['name']], self::$rules);
        }

        public function getAvailableItemFieldValues(): array
        {
            self::$calls[] = 'fields';

            return [];
        }

        public function getFacetGroupCounts(int $fieldId): array
        {
            self::$calls[] = 'groups';

            return [];
        }

        public function getAvailableStockCounts(): array
        {
            self::$calls[] = 'stock';

            return ['in' => 5, 'out' => 1];
        }

        public function getAvailablePriceRange(): array
        {
            self::$calls[] = 'price';

            return ['min' => 9.5, 'max' => 120.2];
        }

        public function getTotal(): int
        {
            self::$calls[] = 'total';

            return 6;
        }

        /** The price histogram's sub-model (a filters module that draws one). */
        public function createFilterSubModel(array $excludeKeys): self
        {
            self::$calls[] = 'histogram';

            return $this;
        }

        public function getListQuery(): object
        {
            return new class () {
                public function __call(string $name, array $arguments): static
                {
                    return $this;
                }
            };
        }
    }
}

namespace Alfa\Component\Alfa\Administrator\Service\Setup {
    /** The Options form's defaults, read from the component's config.xml as the real one reads them. */
    final class ComponentOptions
    {
        public static function defaults(): array
        {
            $form = simplexml_load_file(\defined('COMPONENT_CONFIG') ? COMPONENT_CONFIG : '') ?: new \SimpleXMLElement('<config/>');
            $defaults = [];

            foreach ($form->xpath('//field[@name and @default]') ?: [] as $field) {
                $defaults[(string) $field['name']] = (string) $field['default'];
            }

            return $defaults;
        }
    }
}

namespace Joomla\CMS\HTML {
    /** Joomla's select option: an object of its value and its text. */
    final class HTMLHelper
    {
        public static function _(string $key, mixed ...$arguments): mixed
        {
            return $key === 'select.option' ? (object) ['value' => $arguments[0] ?? '', 'text' => $arguments[1] ?? ''] : null;
        }
    }
}

namespace Alfa\Component\Alfa\Administrator\Helper {
    /**
     * The component's model lookup, as the module calls it: the class names the model (ItemsModel::class of the Site
     * namespace is createModel('Items', 'Site')), and what comes back must be that class. The component's own Models
     * checks Joomla's MVC factory interfaces and returns a BaseDatabaseModel, which this suite's stand-ins are not, so
     * it is stood in with the same contract.
     */
    final class Models
    {
        public static function create(string $class, array $config = [], ?object $factory = null): object
        {
            if (!preg_match('/^Alfa\\\\Component\\\\Alfa\\\\(Administrator|Site|Api)\\\\Model\\\\(\w+)Model$/', $class, $parts)) {
                throw new \InvalidArgumentException($class . ' is not a model of com_alfa.');
            }

            return self::of(($factory ?? \Joomla\CMS\Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory())->createModel($parts[2], $parts[1], $config), $class);
        }

        public static function of(mixed $model, string $class): object
        {
            if ($model instanceof $class) {
                return $model;
            }

            throw new \UnexpectedValueException(\sprintf('The model %s was asked for; %s came.', $class, get_debug_type($model)));
        }
    }
}

namespace {
    /** Joomla's cache controller factory: records what it was asked for, hands the case's controller. */
    final class StandInCacheFactory
    {
        public static ?self $instance = null;

        public static ?object $controller = null;

        /** @var list<array{0: string, 1: array}> */
        public static array $made = [];

        /** @var array<string, string> The stored entries by id, serialized as Joomla's callback controller stores them. */
        public static array $entries = [];

        public function createCacheController($type = 'output', $options = []): object
        {
            self::$made[] = [$type, $options];

            return self::$controller;
        }
    }

    /** The connection a price histogram reads its buckets from: none. */
    final class StandInDatabase
    {
        public function setQuery($query): static
        {
            return $this;
        }

        public function loadObjectList(): array
        {
            return [];
        }

        public function loadResult(): int
        {
            return 0;
        }
    }
}

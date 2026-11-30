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
 *
 * It runs in the repository and on a site alike: in the repository the module's language file and media are in its
 * own folder; on a site the installer has put them in the site's language and media folders.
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

    $module = rtrim((string) ($options['module'] ?? ''), '/');

    foreach ([$module, \dirname(__DIR__, 2) . '/modules/mod_alfa_filters', $docroot . '/modules/mod_alfa_filters'] as $candidate) {
        if ($candidate !== '' && is_file($candidate . '/mod_alfa_filters.xml')) {
            define('FILTERS_MODULE', $candidate);

            break;
        }
    }

    if (!\defined('FILTERS_MODULE')) {
        fwrite(STDERR, "mod_alfa_filters was not found: pass module=<its folder>.\n");
        exit(2);
    }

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
            return $docroot . '/media/mod_alfa_filters' . substr($relative, 5);
        }

        return $own;
    }

    foreach (['src/Dispatcher/Dispatcher.php', 'mod_alfa_filters.xml', 'media/css/filters.css', 'language/en-GB/mod_alfa_filters.ini'] as $needed) {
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
        $class = new \ReflectionClass(\Alfa\Module\AlfaFilters\Site\Dispatcher\Dispatcher::class);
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
    $manifest = simplexml_load_file(filters_path('mod_alfa_filters.xml'));
    $field = static fn (string $name): ?\SimpleXMLElement => $manifest->xpath('//field[@name="' . $name . '"]')[0] ?? null;
    is_same('[FS6] ★ each padding and margin box shows its default as its hint', [(string) $field('column_margin')['hint'], (string) $field('column_padding')['hint'], (string) $field('panel_padding')['hint']], ['0', '16', '16']);
    is_same('[FS6] the column\'s padding is offered while a Background colour is chosen, light or dark, and the column exists; its margin while the column exists', [(string) $field('column_padding')['showon'], (string) $field('column_margin')['showon']], ['style_surface!:[OR]style_surface_dark!:[AND]fixed_btn:0', 'fixed_btn:0']);
    is_same('[FS6] the boxes are numbers from 0 to 80 with nothing stored by default', array_map(static fn (string $name): array => [(string) $field($name)['type'], (string) $field($name)['min'], (string) $field($name)['max'], (string) $field($name)['default']], ['column_margin', 'column_padding']), [['number', '0', '80', ''], ['number', '0', '80', '']]);
    is_same('[FS6] ★ the Layout field is a form-select with the moduleLayout rule', [(string) $field('layout')['type'], (string) $field('layout')['class'], (string) $field('layout')['validate']], ['modulelayout', 'form-select', 'moduleLayout']);

    $defined = array_keys(parse_ini_file(filters_path('language/en-GB/mod_alfa_filters.ini'), false, INI_SCANNER_RAW) ?: []);
    preg_match_all('/MOD_ALFAFILTERS_[A-Z0-9_]*[A-Z0-9]/', (string) file_get_contents(filters_path('mod_alfa_filters.xml')), $named);
    $sys = array_keys(parse_ini_file(filters_path('language/en-GB/mod_alfa_filters.sys.ini'), false, INI_SCANNER_RAW) ?: []);
    is_same('[FS6] every language key the manifest names is defined', array_values(array_diff(array_unique($named[0]), $defined, $sys)), []);

    echo ($fail ? "  {$fail} FAILED, " : '  ') . "{$pass}/" . ($pass + $fail) . " passed\n";

    exit($fail ? 1 : 0);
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

<?php

/**
 * EVERY ALFA MODULE'S TITLE, AND ITS TABS' LABELS, IN THE PAGE'S LANGUAGE.
 *
 * An Alfa module has a Title per language: the param title_i18n, Alfa's MultilingualText field in JSON mode (a
 * {language: text} map kept in the module's params, no table). Its dispatcher puts the page's language's title on the
 * module before the module is drawn, and Joomla's chrome prints it. A language left empty keeps Joomla's own title,
 * which stays the module's name in the list of modules and is the field's hint. A module with tabs keeps each tab's
 * label per language too, and reads it as Alfa reads every text kept per language (MultilingualHelper::resolveLangMap()):
 * the page's language's, else the default language's, else another language's; a tab with no label in any language
 * shows what it shows.
 *
 * The suite reads the modules' files and runs the code that reads the texts, each module's own, on stand-ins of the
 * page's language. Joomla is not booted (its Registry and form fields come from the docroot's vendor folder and
 * libraries); nothing is read from a database and nothing is written.
 *
 *   [MT1] the form: each module's basic options open with the Title per language, Alfa's field in JSON mode, its hint
 *         Joomla's title; the field puts another field's value in its placeholder, as it is written, where it is told
 *         to (hint_from), ahead of its own hint.
 *   [MT2] the strings: the field's label and description are in every language file the module ships.
 *   [MT3] the dispatcher reads the title in dispatch(), before the module is drawn, through Alfa's one reader of a
 *         text kept per language that falls back to another value (MultilingualHelper::textOrFallback()).
 *   [MT4] that reader, run on the stand-ins: with two content languages the page's language's title; Joomla's title
 *         where that language is empty, where the module was saved before the field existed and where the value is no
 *         map; spaces around a title are not kept; with one content language Joomla's title, whatever is saved.
 *   [MT6] ★ the owner's decision 9 of 11 Dec, one rule: a field that falls back to another value (hint_from, the
 *         module's Title per language falls back to Joomla's title) is not shown on a site of one content language: each
 *         module's field draws no label and no box, only hidden inputs that carry what it holds, every language's (a
 *         language not published now included), so a save keeps it; with two languages it is shown.
 *   [MT5] a tab's label, read by each module that has tabs through Alfa's reader, the module keeping no reader of its
 *         own; that reader, run on the stand-ins with English the site's default language: the page's language's
 *         label; where that language is empty the default language's, else another language's; nothing where no
 *         language has one (the tab then shows what it shows); a label written as one text, before the labels were
 *         kept per language, stands for every language.
 *
 * Which modules: the ones the component's manifest installs whose name starts with mod_alfa_, from the repository's
 * modules folder or, on a site, the site's. module=<folder>[,<folder>...] names the module folders to check instead. A
 * module's language files are read from its own folder, else from the site's language folders.
 *
 *   php tests/modules/module-title-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/modules/module-title-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Joomla\CMS {
    /** The application, as far as the code read here asks it: the page's language. */
    final class Factory
    {
        /** The page's language, as Joomla tags it. */
        public static string $language = 'en-GB';

        public static function getApplication(): object
        {
            return new \StandInApplication(self::$language);
        }
    }
}

namespace Joomla\CMS\Language {
    /** A language key, marked so a pin can tell it was translated. */
    final class Text
    {
        public static function _(string $key): string
        {
            return '[' . $key . ']';
        }
    }

    /** The site's published content languages, as the case sets them: two (English and Greek) by default. */
    final class LanguageHelper
    {
        /** @var list<string> */
        public static array $published = ['en-GB', 'el-GR'];

        /**
         * @return array<string, object>
         */
        public static function getLanguages(string $key = 'default'): array
        {
            $languages = [];

            foreach (self::$published as $tag) {
                $languages[$tag] = (object) ['lang_code' => $tag, 'sef' => substr($tag, 0, 2), 'image' => '', 'title_native' => $tag];
            }

            return $languages;
        }
    }
}

namespace {
    use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
    use Joomla\CMS\Factory;

    PHP_SAPI === 'cli' or exit;

    define('_JEXEC', 1);

    $options = [];

    foreach (\array_slice($argv, 1) as $argument) {
        [$name, $value] = explode('=', $argument, 2) + [1 => ''];
        $options[$name] = $value;
    }

    $docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
    $vendor = $docroot . '/libraries/vendor/autoload.php';

    if (!is_file($vendor)) {
        fwrite(STDERR, "No Joomla vendor folder under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
        exit(2);
    }

    require_once $vendor;

    define('JPATH_SITE', $docroot);
    define('JPATH_ROOT', $docroot);

    /** An application that knows the page's language. */
    final class StandInApplication
    {
        public function __construct(private string $tag)
        {
        }

        public function getLanguage(): object
        {
            return new class ($this->tag) {
                public function __construct(private string $tag)
                {
                }

                public function getTag(): string
                {
                    return $this->tag;
                }
            };
        }
    }

    // The component: the repository's root, or on a site its administrator folder. Both hold its manifest; the form
    // fields are in administrator/src in the one and in src in the other.
    $component = \dirname(__DIR__, 2);
    $fieldsFolder = is_dir($component . '/administrator/src') ? $component . '/administrator/src' : $component . '/src';

    foreach ([$component . '/alfa.xml', $fieldsFolder . '/Field/MultilingualTextField.php'] as $needed) {
        if (!is_file($needed)) {
            fwrite(STDERR, "The component's {$needed} was not found: the suite reads the repository or an installed site.\n");
            exit(2);
        }
    }

    spl_autoload_register(static function (string $class) use ($fieldsFolder): void {
        $prefix = 'Alfa\\Component\\Alfa\\Administrator\\';

        if (str_starts_with($class, $prefix)) {
            $file = $fieldsFolder . '/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        }
    });

    $folders = [];

    if (($options['module'] ?? '') !== '') {
        $folders = array_map(static fn (string $folder): string => rtrim($folder, '/'), explode(',', $options['module']));
    } else {
        foreach (simplexml_load_file($component . '/alfa.xml')->xpath('//modules/module') as $entry) {
            $name = (string) $entry['module'];

            if (str_starts_with($name, 'mod_alfa_')) {
                $folders[] = is_dir($component . '/modules/' . $name) ? $component . '/modules/' . $name : $docroot . '/modules/' . $name;
            }
        }
    }

    foreach ($folders as $folder) {
        if (!is_file($folder . '/' . basename($folder) . '.xml') || !is_file($folder . '/src/Dispatcher/Dispatcher.php')) {
            fwrite(STDERR, "No module with a dispatcher at {$folder}.\n");
            exit(2);
        }
    }

    $pass = 0;
    $fail = 0;
    $tabbed = 0;

    function is_same(string $label, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;

            return;
        }

        $fail++;
        echo "  FAIL $label\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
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

    function is_true(string $label, bool $condition): void
    {
        is_same($label, $condition, true);
    }

    /**
     * The language files a module ships: its own folder's, else the site's, by language tag.
     *
     * @return array<string, string>
     */
    function language_files(string $folder, string $name): array
    {
        $files = [];

        foreach (glob(is_dir($folder . '/language') ? $folder . '/language/*/' . $name . '.ini' : JPATH_SITE . '/language/*/' . $name . '.ini') ?: [] as $file) {
            $files[basename(\dirname($file))] = $file;
        }

        return $files;
    }

    // [MT1] The field: another field's value as its placeholder, as it is written, ahead of its own hint.
    $field = (string) file_get_contents($fieldsFolder . '/Field/MultilingualTextField.php');
    is_true(
        '[MT1] the field reads the value of the field hint_from names, from its own form, once per form',
        str_contains($field, "\$hintFrom = (string) (\$this->element['hint_from'] ?? '');")
            && str_contains($field, "\$this->hintText = \$hintFrom !== '' ? trim((string) \$this->form->getValue(\$hintFrom)) : '';"),
    );

    $class = \Alfa\Component\Alfa\Administrator\Field\MultilingualTextField::class;
    $input = static function (string $hintText, string $hint) use ($class): string {
        $instance = (new ReflectionClass($class))->newInstanceWithoutConstructor();

        foreach (['hintText' => $hintText, 'hint' => $hint, 'class' => 'form-control'] as $property => $value) {
            (new ReflectionProperty($instance, $property))->setValue($instance, $value);
        }

        return (string) (new ReflectionMethod($class, 'buildInputHtml'))->invoke($instance, 'jform_params_title_i18n_el_gr', 'jform[params][title_i18n][el_gr]', '', false);
    };
    is_same(
        '[MT1] its placeholder is that value as it is written, escaped; without one, its own hint, translated',
        [
            str_contains($input('Shop & "more"', 'MOD_X_HINT'), ' placeholder="Shop &amp; &quot;more&quot;"'),
            str_contains($input('', 'MOD_X_HINT'), ' placeholder="[MOD_X_HINT]"'),
            str_contains($input('', ''), 'placeholder'),
        ],
        [true, true, false],
    );

    foreach ($folders as $folder) {
        $name = basename($folder);
        $manifest = simplexml_load_file($folder . '/' . $name . '.xml');
        $basic = $manifest->xpath('//config/fields[@name="params"]/fieldset[@name="basic"]')[0] ?? null;
        $first = $basic?->field[0];

        // [MT1] The form.
        is_same(
            "[MT1] {$name}: the basic options open with the Title per language, Alfa's field in JSON mode, its hint Joomla's title",
            [
                (string) ($first['name'] ?? ''),
                (string) ($first['type'] ?? ''),
                (string) ($first['addfieldprefix'] ?? $basic['addfieldprefix'] ?? ''),
                isset($first['multilingual_table']),
                (string) ($first['hint_from'] ?? ''),
            ],
            ['title_i18n', 'MultilingualText', 'Alfa\\Component\\Alfa\\Administrator\\Field', false, 'title'],
        );

        // [MT2] The strings.
        $files = language_files($folder, $name);
        $missing = [];

        foreach ($files as $tag => $file) {
            $strings = parse_ini_file($file, false, INI_SCANNER_RAW) ?: [];

            foreach (['label', 'description'] as $attribute) {
                $key = (string) ($first[$attribute] ?? '');

                if ($key === '' || !isset($strings[$key])) {
                    $missing[] = $tag . ' ' . $attribute;
                }
            }
        }

        is_true("[MT2] {$name}: the module ships its strings", isset($files['en-GB']));
        is_same("[MT2] {$name}: the field's label and description are in every language file the module ships", $missing, []);

        // [MT3] The dispatcher.
        $dispatcher = (string) file_get_contents($folder . '/src/Dispatcher/Dispatcher.php');
        $method = strpos($dispatcher, 'public function dispatch(');
        $read = strpos($dispatcher, "\$this->module->title = MultilingualHelper::textOrFallback(map: (new Registry(\$this->module->params))->get('title_i18n'), fallback: (string) \$this->module->title);");
        $draw = strpos($dispatcher, 'parent::dispatch();');
        is_true(
            "[MT3] {$name}: the title is read once, in dispatch(), before the module is drawn, through Alfa's one reader",
            $method !== false && $read !== false && $draw !== false && $method < $read && $read < $draw
                && substr_count($dispatcher, 'title_i18n') === 1
                && !str_contains(substr($dispatcher, $method + 10, $read - $method - 10), 'function '),
        );

        // [MT6] The field on a site of one content language, and of two.
        (new ReflectionProperty(MultilingualHelper::class, 'defaultLanguage'))->setValue(null, ['configured' => 'en_gb', 'used' => 'en_gb', 'valid' => true, 'read' => true, 'published' => true]);
        $saved = ['en_gb' => 'Shop & "more"', 'el_gr' => 'Κατάστημα', 'de_de' => 'Laden'];
        $setUp = static function (array $published) use ($first, $saved): \Alfa\Component\Alfa\Administrator\Field\MultilingualTextField {
            \Joomla\CMS\Language\LanguageHelper::$published = $published;
            $instance = new \Alfa\Component\Alfa\Administrator\Field\MultilingualTextField();
            $instance->setup($first, json_encode($saved), 'params');

            return $instance;
        };
        $single = $setUp(['en-GB']);
        $carried = (string) (new ReflectionMethod($single, 'getInput'))->invoke($single);
        preg_match_all('/<input type="hidden" name="([^"]*)" value="([^"]*)" \/>/', $carried, $inputs, PREG_SET_ORDER);
        is_same(
            "[MT6] ★ {$name}: on a site of one content language its Title per language is not shown: no label and no box, only hidden inputs carrying every language's title, so a save keeps them",
            [
                (bool) (new ReflectionProperty($single, 'hidden'))->getValue($single),
                (string) $single->renderField() === $carried,
                str_contains($carried, 'type="text"'),
                array_map(static fn (array $input): array => [substr($input[1], -7), html_entity_decode($input[2], ENT_COMPAT, 'UTF-8')], $inputs),
            ],
            [true, true, false, [['[en_gb]', 'Shop & "more"'], ['[el_gr]', 'Κατάστημα'], ['[de_de]', 'Laden']]],
        );
        $double = $setUp(['en-GB', 'el-GR']);
        is_same("[MT6] ★ {$name}: with two content languages it is shown", (bool) (new ReflectionProperty($double, 'hidden'))->getValue($double), false);
        \Joomla\CMS\Language\LanguageHelper::$published = ['en-GB', 'el-GR'];

        // [MT5] A tab's label, where the module has tabs.
        $tabForm = $folder . '/forms/tab.xml';
        $tabLabel = is_file($tabForm) ? (simplexml_load_file($tabForm)->xpath('//field[@name="label"]')[0] ?? null) : null;

        if ($tabLabel === null) {
            continue;
        }

        is_same("[MT5] {$name}: a tab's label is Alfa's field in JSON mode", [(string) $tabLabel['type'], isset($tabLabel['multilingual_table'])], ['MultilingualText', false]);

        $tabbed++;
        $readers = [];
        $ownReaders = [];

        foreach (glob($folder . '/src/Helper/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);

            if (str_contains($source, "MultilingualHelper::resolveLangMap(map: \$row['label'] ?? '')")) {
                $readers[] = basename($file);
            }

            if (str_contains($source, 'function inLanguage(') || preg_match("/\\(string\\) \\(\\\$row\\['label'\\]/", $source)) {
                $ownReaders[] = basename($file);
            }
        }

        is_same("[MT5] {$name}: one helper reads the tabs' labels, through Alfa's reader of a text kept per language", \count($readers), 1);
        is_same("[MT5] {$name}: the module keeps no reader of its own", $ownReaders, []);
    }

    // [MT4] The one reader of the modules' titles, run on the stand-ins of the page's language.
    $titled = static function (string $tag, mixed $saved, array $published = ['en-GB', 'el-GR']): string {
        Factory::$language = $tag;
        \Joomla\CMS\Language\LanguageHelper::$published = $published;
        $params = new \Joomla\Registry\Registry(\is_string($saved) ? $saved : json_encode($saved));

        return MultilingualHelper::textOrFallback(map: $params->get('title_i18n'), fallback: 'Joomla title');
    };
    $map = ['title_i18n' => ['en_gb' => 'Shop', 'el_gr' => 'Κατάστημα']];
    is_same('[MT4] with two content languages, the page\'s language\'s title', [$titled('el-GR', $map), $titled('en-GB', $map)], ['Κατάστημα', 'Shop']);
    is_same(
        '[MT4] Joomla\'s title where that language is empty, where the module was saved before the field and where the value is no map',
        [
            $titled('el-GR', ['title_i18n' => ['en_gb' => 'Shop', 'el_gr' => '  ']]),
            $titled('el-GR', ['title_i18n' => ['en_gb' => 'Shop']]),
            $titled('el-GR', ['layout' => '_:default']),
            $titled('el-GR', ''),
            $titled('el-GR', ['title_i18n' => 'Shop']),
            $titled('el-GR', ['title_i18n' => ['el_gr' => ['Shop']]]),
        ],
        array_fill(0, 6, 'Joomla title'),
    );
    is_same('[MT4] spaces around a title are not kept', $titled('el-GR', ['title_i18n' => ['el_gr' => '  Κατάστημα ']]), 'Κατάστημα');
    is_same('[MT4] ★ with one content language, Joomla\'s title, whatever is saved; saved titles are read again with a second language', [
        $titled('en-GB', $map, ['en-GB']), $titled('el-GR', $map, ['el-GR']), $titled('el-GR', $map),
    ], ['Joomla title', 'Joomla title', 'Κατάστημα']);
    \Joomla\CMS\Language\LanguageHelper::$published = ['en-GB', 'el-GR'];

    // [MT5] The reader the tabs' labels go through, run on the stand-ins of the page's language, with English the
    // site's default language (the language the helper would read from the site's configuration).
    if ($tabbed > 0) {
        (new ReflectionProperty(MultilingualHelper::class, 'defaultLanguage'))->setValue(null, ['configured' => 'en_gb', 'used' => 'en_gb', 'valid' => true, 'read' => true, 'published' => true]);
        $labelled = static function (string $tag, mixed $value): string {
            Factory::$language = $tag;

            return trim(MultilingualHelper::resolveLangMap(map: $value));
        };
        $kept = (object) ['en_gb' => 'New', 'el_gr' => 'Νέα'];
        is_same(
            "[MT5] the page's language's label, from the params' object or an array",
            [$labelled('el-GR', $kept), $labelled('en-GB', $kept), $labelled('el-GR', (array) $kept)],
            ['Νέα', 'New', 'Νέα'],
        );
        is_same(
            "[MT5] where that language is empty, the default language's label, else another language's",
            [$labelled('el-GR', ['en_gb' => 'New', 'el_gr' => '']), $labelled('el-GR', ['en_gb' => 'New']), $labelled('en-GB', ['en_gb' => '', 'el_gr' => 'Νέα'])],
            ['New', 'New', 'Νέα'],
        );
        is_same(
            "[MT5] a box of spaces alone is empty and falls back the same way; a label of 0 is a label",
            [$labelled('el-GR', ['en_gb' => 'New', 'el_gr' => '  ']), $labelled('en-GB', ['en_gb' => ' ', 'el_gr' => 'Νέα']), $labelled('el-GR', ['en_gb' => 'New', 'el_gr' => '0'])],
            ['New', 'Νέα', '0'],
        );
        is_same(
            "[MT5] nothing where no language has a label, so the tab shows what it shows",
            [$labelled('el-GR', ['en_gb' => '', 'el_gr' => '']), $labelled('el-GR', []), $labelled('el-GR', null), $labelled('el-GR', '')],
            ['', '', '', ''],
        );
        is_same("[MT5] a label written as one text before stands for every language", [$labelled('el-GR', ' New '), $labelled('en-GB', 'New')], ['New', 'New']);
    }

    Factory::$language = 'en-GB';

    is_true('[MT1] the modules were read', \count($folders) > 0);

    // The counts as the checks left them (read through a function: is_same() writes them).
    [$passed, $failed] = tally();
    echo ($failed > 0 ? "  {$failed} FAILED, " : '  ') . "{$passed}/" . ($passed + $failed) . " passed\n";

    exit($failed > 0 ? 1 : 0);
}

<?php

/**
 * A SECTION IS PRINTED BY ITS CODE, WHATEVER ITS PLACEMENT; ONE PLACED NOT SHOWN AUTOMATICALLY ONLY THERE.
 *
 * A product's text prints a section where it writes its code, {asection 164} by its number, {asection delivery} by its
 * key or {asection own-5} for the product's own section 5, as a block of its title and its text, on a product it
 * applies to, whatever the section's placement, as {afield 3} prints a field whatever its placement: one placed
 * elsewhere shows at its place and where its code is written, the shop's choice. A section placed Not shown
 * automatically (manual) goes nowhere by itself: only where its code or a template override prints it. A section
 * printed by its code prints no other section's code, so a code never leads back to itself. A template override prints
 * any section that applies, whatever its placement, with PageSections::one($this->item, 164). The section's form shows,
 * under the placement, for every placement, a box with the section's ID, its code and the call, and the help of the
 * section's screens says what each field does in general words, with no example case.
 *
 *   [SC1] ★ the code: {asection 164} names section 164, {asection Warranty} the key warranty, {asection own-5} the
 *         product's own section 5; a code naming nothing, {asection 0}, {asection}, a key the page cannot write or an
 *         option, is not recognised; the code a screen gives, {asection 164}, is built in one place; the codes are taken
 *         out with the line they leave empty.
 *   [SC2] ★ the key: never digits alone, since digits alone are a number: 164 is kept as section-164 (at most 64
 *         characters), Delivery 2026 as delivery-2026; the save warns when it made a typed key valid, and the screen's
 *         own key preview does the same.
 *   [SC3] ★ the placement and REST: manual is a placement, no slot, the only one not drawn by itself; the placement
 *         list offers every placement, so v1/alfa/pagesections takes manual; a product's own row placed manual is kept
 *         and not refused, so v1/alfa/items takes it; no page of the template leaves it out; the stored columns say so
 *         alike in the install SQL, the 3.0.0 update and the installer.
 *   [SC4] ★ the product page: a section placed manual is neither under the product nor at a place, and never takes the
 *         methods block out of the buy form; the code in the description prints the section's block where it stands,
 *         taking its paragraph's place, its field variable filled; by its key the same; the code of a section placed
 *         elsewhere prints it there too, by number and by key, and a section placed under the price whose code the
 *         description writes shows in both places; a section printed by its code prints no other section's code
 *         (nesting), and one that writes its own code ends (no loop), placed manual or with the sections; a section
 *         that does not apply, one the product hides and one with nothing to show print nothing; the product's own
 *         text in the section's place is printed; the product's own section by own-<id>, whatever its placement; on a
 *         page of no product the code prints nothing.
 *   [SC5] ★ the helper for template overrides: PageSections::one($this->item, 164) gives the section ready to print,
 *         by its number or its key, whatever its placement, the codes in its text drawn as the page draws them; null
 *         when it does not apply, the product hides it or it has nothing to show; own-<id> too; its docblock shows the
 *         call.
 *   [SC6] ★ the screens: under the placement, Joomla's note that a section placed manual appears only where it is
 *         printed (shown by the placement), then the section's note for every placement, the one the fields and the
 *         labels have (RecordnoteField): three lines apart, the ID with the key that works in its place but may change,
 *         the code for a product's text and where it shows, the call of a template override, each selected whole by a
 *         click; before its first save one line that they come with it; the checks below hold only what the product
 *         pages would leave out. A product's own row has the same note by own-<id>, and the manual note by its own
 *         showon, no field or stylesheet rule of its own; the list shows every section's code beside its placement;
 *         Try on a product gives the code for every placement, and says whether a manual section applies.
 *   [SC7] ★ Try on a product, the codes: each section's code that prints nothing says why (no such section, does not
 *         apply, hidden by the product, nothing to show), a code of a section placed elsewhere prints; a product's text
 *         that writes the code of the section tried is named, by number and by key, whatever its placement.
 *   [SC8] the words: the placement's name is the item fields' own; the help of the section's screens, the product's
 *         Sections tab and Try says what each field does, with no example case; the key's help says it is never a
 *         number alone, so it never matches an ID; each sentence the screens use exists and the removed ones are gone,
 *         none holds a long dash; the changelog tells it.
 *
 * Joomla is not booted and no database is read: the content plugins are played by a stand-in of ContentPrepare that
 * runs the component's own TextVariables::prepare() as the system plugin does, layouts are the component's own files
 * included by a stand-in of Layout, a field's values come from a stand-in of FieldValues, and Text answers the shop's
 * English words. The published sections Try on a product weighs are given to PageSectionRecords' own read of the
 * request. Reads the component's files where the repository keeps them, or where an installed site does.
 *
 *   php tests/item/section-code-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/section-code-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper {
    // The shop's languages: one, English.
    final class MultilingualHelper
    {
        public static function getDefaultLanguageTag(): string
        {
            return 'en-GB';
        }

        public static function getCurrentLanguageTag(): string
        {
            return 'en-GB';
        }

        public static function contentTextFallsBack(): bool
        {
            return true;
        }

        public static function normaliseTag(string $tag): string
        {
            return trim($tag);
        }
    }
}

namespace Alfa\Component\Alfa\Site\Helper {
    // Joomla's content plugins on a product's text: the system plugin draws the codes, as onContentPrepare does.
    final class ContentPrepare
    {
        /** How deep the plugins run inside one another now, and the deepest they went. */
        public static int $depth = 0;

        public static int $deepest = 0;

        public static function text(string $text, string $context = 'com_alfa.item'): string
        {
            // A code that leads back to itself would run without end: stop it, so the check says so.
            if (self::$depth >= 6) {
                throw new \RuntimeException('The content plugins ran six deep: a code leads back to itself.');
            }

            self::$depth++;
            self::$deepest = max(self::$deepest, self::$depth);

            try {
                return \Alfa\Component\Alfa\Site\Service\Content\TextVariables::prepare(text: $text, context: $context);
            } finally {
                self::$depth--;
            }
        }
    }

    // The component's own layouts, included as Joomla's layout file would include them.
    final class Layout
    {
        /** @var \Closure(string): string Where a file named by its place in the repository is. */
        public static \Closure $path;

        public static function render(string $layout, array|object $data = [], string $pluginType = '', string $pluginName = ''): string
        {
            $file = (self::$path)('site/layouts/' . str_replace('.', '/', $layout) . '.php');

            return is_file($file) ? self::draw($file, (array) $data) : '';
        }

        public static function draw(string $file, array $displayData): string
        {
            ob_start();
            include $file;

            return (string) ob_get_clean();
        }
    }

    // No slot holds anything here.
    final class Surface
    {
        public static function render(object $owner, \BackedEnum $slot, array $only = [], array $except = [], string $tag = 'div'): string
        {
            return '';
        }

        public static function has(object $owner, \BackedEnum $slot, array $only = [], array $except = []): bool
        {
            return false;
        }
    }
}

namespace Alfa\Component\Alfa\Site\Service\Catalog {
    // Field 3, Colour: the page's product has Red and Blue.
    final class FieldValues
    {
        public static function of(array $itemIds, array $fieldIds, int $pageItemId = 0): array
        {
            return \in_array(3, $fieldIds, true) ? [$pageItemId => [3 => ['Red', 'Blue']]] : [];
        }

        public static function labels(array $fieldIds): array
        {
            return [3 => 'Colour'];
        }
    }
}

namespace Joomla\CMS {
    // The application, for the language file the codes load.
    final class Factory
    {
        public static function getApplication(): object
        {
            return new class () {
                public function getLanguage(): object
                {
                    return new class () {
                        public function load(string $extension, string $path): bool
                        {
                            return true;
                        }
                    };
                }
            };
        }
    }
}

namespace Joomla\CMS\Language {
    // The words, the shop's English ones.
    class Text
    {
        public static array $words = [];

        public static function _($key, $jsSafe = false, $interpretBackSlashes = true, $script = false)
        {
            return self::$words[$key] ?? $key;
        }

        public static function sprintf($string, ...$args)
        {
            return vsprintf(self::$words[$string] ?? $string, $args);
        }
    }
}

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

    define('JPATH_SITE', $docroot);

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests and script.php.
    $root = \dirname(__DIR__, 2);
    $installed = !is_dir($root . '/administrator/src');
    // Where a file named by its place in the repository is: there, or where Joomla installs it ('' for a file a site
    // does not hold, the changelog).
    $path = static function (string $file) use ($root, $installed, $docroot): string {
        if (!$installed) {
            return $root . '/' . $file;
        }

        return match (true) {
            str_starts_with($file, 'administrator/languages/') => $docroot . '/administrator/language/' . substr($file, \strlen('administrator/languages/')),
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            str_starts_with($file, 'api/') => $docroot . '/api/components/com_alfa/' . substr($file, \strlen('api/')),
            str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
            $file === 'changelog.xml' => '',
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    \Alfa\Component\Alfa\Site\Helper\Layout::$path = \Closure::fromCallable($path);

    $read = static fn (string $file): string => $path($file) !== '' && is_file($path($file)) ? (string) file_get_contents($path($file)) : '';

    if ($read('administrator/sql/install.mysql.utf8.sql') === '' || $read('script.php') === '') {
        fwrite(STDERR, "The component's files are neither where the repository nor where an installed site keeps them.\n");
        exit(2);
    }

    \Joomla\CMS\Language\Text::$words = (array) parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'), false, INI_SCANNER_RAW);

    use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
    use Alfa\Component\Alfa\Site\Helper\ContentPrepare;
    use Alfa\Component\Alfa\Site\Helper\Layout;
    use Alfa\Component\Alfa\Site\Helper\PageProduct;
    use Alfa\Component\Alfa\Site\Helper\PageSections;
    use Alfa\Component\Alfa\Site\Service\Content\TextVariables;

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
    // What a check reads, or why it could not be read: a build without the feature fails the check, it does not stop
    // the run.
    $try = static function (callable $read): mixed {
        try {
            return $read();
        } catch (\Throwable $e) {
            return 'threw ' . $e::class . ': ' . $e->getMessage();
        }
    };
    $words = \Joomla\CMS\Language\Text::$words;
    $manual = static fn (): mixed => \constant(PageSectionPlacement::class . '::Manual');

    echo "A section printed by its code whatever its placement, or by a template override\n" . str_repeat('=', 70) . "\n";

    // ── SC1 ─────────────────────────────────────────────────────────────────
    echo "SC1 the code\n";
    $named = static fn (string $text): mixed => array_map(
        static fn (TextToken $token): array => [$token->name, $token->id, $token->detail],
        TextTokens::of(text: $text, names: [\constant(TextTokens::class . '::SECTION')]),
    );
    $check('[SC1] ★ by number, by key (as the page writes keys), the product\'s own by own-<id>', $try(static fn (): array => [
        $named('{asection 164}'), $named('{asection Warranty}'), $named('{asection own-5}'),
    ]), [[['asection', 164, '']], [['asection', 0, 'warranty']], [['asection', 0, 'own-5']]]);
    $check('[SC1] ★ a code naming nothing is not recognised: 0, nothing, a key the page cannot write, an option', $try(static fn (): array => [
        $named('{asection 0}'), $named('{asection}'), $named('{asection deli_very}'), $named('{asection 164 show=label}'),
    ]), [[], [], [], []]);
    $check('[SC1] ★ it is one of the shop\'s codes, and the code a screen gives is built in one place', $try(static fn (): array => [
        TextTokens::has('<p>{asection 164}</p>', TextTokens::NAMES),
        TextTokens::sectionCode(section: 164),
        TextTokens::sectionCode(section: 'own-5'),
    ]), [true, '{asection 164}', '{asection own-5}']);
    $check('[SC1] taken out, the code goes with the line it leaves empty', $try(static fn (): string => TextTokens::strip(text: '<p>Before.</p><p>{asection 164}</p>', names: ['asection'])), '<p>Before.</p>');

    // ── SC2 ─────────────────────────────────────────────────────────────────
    echo "SC2 the key\n";
    $check('[SC2] ★ never digits alone: 164 is section-164, 2026 typed with spaces section-2026; words and digits stay', [
        PageSectionRecords::key('164'), PageSectionRecords::key(' 2026 '), PageSectionRecords::key('Delivery 2026'), PageSectionRecords::key('Warranty'),
    ], ['section-164', 'section-2026', 'delivery-2026', 'warranty']);
    $long = PageSectionRecords::key(str_repeat('9', 80));
    $check('[SC2] a number too long for a key still takes section- and keeps 64 characters', [str_starts_with($long, 'section-'), \strlen($long)], [true, 64]);
    $check('[SC2] ★ which typed keys read as a number', $try(static fn (): array => [
        PageSectionRecords::readsAsNumber('164'), PageSectionRecords::readsAsNumber('--12--'), PageSectionRecords::readsAsNumber('Delivery 2026'), PageSectionRecords::readsAsNumber(''),
    ]), [true, true, false, false]);
    $model = $read('administrator/src/Model/PagesectionModel.php');
    $check('[SC2] ★ the save warns when it made a typed key valid, with the key typed and the key saved', [
        str_contains($model, 'PageSectionRecords::readsAsNumber($typedKey)'),
        str_contains($model, "Text::sprintf('COM_ALFA_PAGESECTION_KEY_NOT_A_NUMBER', htmlspecialchars(\$typedKey, ENT_QUOTES, 'UTF-8'), \$data['section_key'])"),
    ], [true, true]);
    $check('[SC2] the screen\'s key preview gives a title of digits alone the same prefix', str_contains($read('administrator/tmpl/pagesection/edit.php'), ".replace(/^(\\d+)$/, '<?php echo PageSectionRecords::NUMBER_KEY_PREFIX; ?>\$1')"), true);
    $check('[SC2] own-<id> is no page section\'s key, so {asection own-5} is the product\'s own', PageSectionRecords::reserved('own-5'), true);

    // ── SC3 ─────────────────────────────────────────────────────────────────
    echo "SC3 the placement and REST\n";
    $check('[SC3] ★ manual is a placement, no slot, the only one not drawn by itself', $try(static fn (): array => [
        $manual()->value,
        $manual()->surface(),
        array_values(array_map(static fn (PageSectionPlacement $placement): string => $placement->value, array_filter(PageSectionPlacement::cases(), static fn (PageSectionPlacement $placement): bool => !$placement->drawnByItself()))),
        PageSectionPlacement::tryOf('manual')?->value,
    ]), ['manual', null, ['manual'], 'manual']);
    $check('[SC3] ★ the placement list offers every placement (v1/alfa/pagesections takes manual through it)', [
        str_contains($read('administrator/src/Field/PagesectionplacementField.php'), 'foreach (PageSectionPlacement::cases() as $placement)'),
        str_contains($read('administrator/forms/pagesection.xml'), '<field name="placement" type="pagesectionplacement" default="sections" validate="options"'),
    ], [true, true]);
    $check('[SC3] ★ a product\'s own row placed manual is kept and not refused (v1/alfa/items takes it)', $try(static fn (): array => [
        array_column(ItemSections::posted([['id' => 0, 'page_section_id' => 0, 'placement' => 'manual', 'title' => ['en-GB' => 'Engraving'], 'body' => ['en-GB' => '<p>Name engraved.</p>']]]), 'placement'),
        ItemSections::refusedPlacements([['page_section_id' => 0, 'placement' => 'manual'], ['page_section_id' => 0, 'placement' => 'by-the-gallery']]),
    ]), [['manual'], [2]]);
    $check('[SC3] ★ no page of the template leaves it out', $try(static fn (): array => SectionTemplateCheck::gaps(placements: [$manual()])), []);
    $comment = static fn (string $sql, string $table): string => preg_match('/CREATE TABLE IF NOT EXISTS `#__' . $table . '` \((.*?)\n\) ENGINE/s', $sql, $m) === 1
        && preg_match("/\n  `placement` (varchar\\(32\\) NOT NULL DEFAULT 'sections' COMMENT '.*?'),\n/s", $m[1], $c) === 1 ? $c[1] : '';
    $install = $read('administrator/sql/install.mysql.utf8.sql');
    $update = $read('administrator/sql/updates/mysql/3.0.0.sql');
    $script = $read('script.php');
    $stored = [];

    foreach (['alfa_page_sections', 'alfa_item_sections'] as $table) {
        $column = $comment($install, $table);
        $stored[$table] = [str_contains($column, 'or manual ('), $column !== '' && $comment($update, $table) === $column, $column !== '' && str_contains($script, "'placement' => [\"" . $column . '"')];
    }

    $check('[SC3] the stored columns say manual, alike in the install SQL, the 3.0.0 update and the installer', $stored, [
        'alfa_page_sections' => [true, true, true],
        'alfa_item_sections' => [true, true, true],
    ]);
    $check('[SC3] the REST view tells manual among the placements, and that the code prints a section of any placement', [
        str_contains($read('api/src/View/Pagesections/JsonapiView.php'), 'specifications, or manual for Not shown automatically'),
        str_contains($read('api/src/View/Pagesections/JsonapiView.php'), 'the code and an override print a'),
    ], [true, true]);

    // ── SC4 ─────────────────────────────────────────────────────────────────
    echo "SC4 the product page\n";
    $general = static fn (int $id, string $key, string $placement, string $title, string $body): array => [
        'id' => $id, 'key' => $key, 'placement' => $placement, 'title' => $title, 'body' => $body, 'default_title' => '', 'default_body' => '',
    ];
    $row = static fn (int $id, int $replaces, string $placement, string $title, string $body, int $hidden = 0): object => (object) [
        'id' => $id, 'page_section_id' => $replaces, 'hidden' => $hidden, 'placement' => $placement,
        'title' => $title, 'body' => $body, 'default_title' => '', 'default_body' => '',
    ];
    // The sections that apply to product 41, as its page reads them; 169 is published but not for this product.
    $item = (object) [
        'id' => 41,
        'full_desc' => '',
        'short_desc' => '',
        'surfaces' => [],
        'fields' => [],
        'pageSections' => [
            $general(164, 'warranty', 'manual', 'Warranty', '<p>Two years, in {afield 3 show=value}.</p>'),
            $general(165, 'delivery', 'price', 'Delivery', '<p>In 2 days.</p>'),
            $general(166, 'see-also', 'manual', 'See also', '<p>Before.</p><p>{asection 164}</p>'),
            $general(167, 'loop', 'manual', 'Loop', '<p>Me again:</p><p>{asection 167}</p>'),
            $general(168, 'hidden-here', 'manual', 'Hidden', '<p>Hidden text.</p>'),
            $general(170, 'empty-one', 'manual', 'Empty', ''),
            $general(171, 'replaced', 'manual', 'Replaced', '<p>The shop\'s text.</p>'),
            $general(172, 'shipping', 'manual', 'Shipping', '<p>{ashipping}</p>'),
            $general(173, 'care', 'sections', 'Care', '<p>Wipe dry.</p>'),
        ],
        'sections' => [
            $row(5, 0, 'manual', 'Engraving', '<p>Name engraved.</p>'),
            $row(6, 0, 'sections', 'Gift wrap', '<p>Wrapped.</p>'),
            $row(7, 168, 'sections', '', '', 1),
            $row(8, 171, 'sections', '', '<p>This product\'s own text.</p>'),
        ],
    ];
    PageProduct::set($item);
    $prepare = static fn (string $text, string $context = 'com_alfa.item'): string => trim(TextVariables::prepare(text: $text, context: $context));
    $block = static fn (string $html, string $key): bool => str_contains($html, '<section class="section-block" id="section-' . $key . '" data-section-key="' . $key . '" data-place="code">');

    $check('[SC4] ★ a section placed manual is neither under the product nor at a place; one placed with the sections is', $try(static function () use ($item): array {
        $copy = clone $item;

        return [array_column(PageSections::collect($copy), 'key'), array_map(static fn (array $sections): array => array_column($sections, 'key'), PageSections::placed($copy))];
    }), [['173', 'own-6'], ['price' => ['165']]]);
    $check('[SC4] ★ a section of {ashipping} placed manual leaves the methods block in the buy form', $try(static fn (): bool => PageSections::holds($item, 'ashipping')), false);

    $described = $try(static fn (): string => $prepare('<p>Our offer.</p><p>{asection 164}</p>'));
    $check('[SC4] ★ the code in the description prints the block where it stands, in its paragraph\'s place, its field variable filled', [
        \is_string($described) && str_starts_with($described, '<p>Our offer.</p>'),
        \is_string($described) && $block($described, '164'),
        \is_string($described) && str_contains($described, '<h2 class="section-block-title">Warranty</h2>'),
        \is_string($described) && str_contains($described, 'Two years, in <span class="afield" data-field-id="3"><span class="afield-values">Red, Blue</span></span>.'),
        \is_string($described) && !str_contains($described, '<p><section'),
    ], [true, true, true, true, true]);
    $check('[SC4] ★ by its key, the same', $try(static fn (): bool => $prepare('<p>{asection warranty}</p>') === $prepare('<p>{asection 164}</p>') && $prepare('<p>{asection 164}</p>') !== ''), true);
    $placedCode = $try(static fn (): string => $prepare('<p>Intro.</p><p>{asection 165}</p>'));
    $check('[SC4] ★ the code of a section placed elsewhere prints it there too, by number and by key; one with the sections too', [
        \is_string($placedCode) && str_starts_with($placedCode, '<p>Intro.</p>') && $block($placedCode, '165') && str_contains($placedCode, 'In 2 days.'),
        $try(static fn (): bool => $prepare('<p>{asection delivery}</p>') === $prepare('<p>{asection 165}</p>')),
        $try(static fn (): bool => $block($prepare('<p>{asection 173}</p>'), '173')),
    ], [true, true, true]);
    $check('[SC4] ★ a section placed under the price whose code the description writes shows in both places', $try(static function () use ($item, $block): array {
        $copy = clone $item;
        $copy->full_desc = '<p>{asection 165}</p>';
        $description = (string) (array_column(PageSections::collect($copy), 'body', 'key')['description'] ?? '');

        return [$block($description, '165'), array_column(PageSections::placed($copy)['price'] ?? [], 'key')];
    }), [true, ['165']]);
    $nested = $try(static fn (): string => $prepare('<p>{asection 166}</p>'));
    $check('[SC4] ★ nesting: a section printed by its code prints no other section\'s code, nor leaves it typed', [
        \is_string($nested) && $block($nested, '166'),
        \is_string($nested) && str_contains($nested, 'Before.'),
        \is_string($nested) && !$block($nested, '164'),
        \is_string($nested) && !str_contains($nested, '{asection'),
    ], [true, true, true, true]);
    ContentPrepare::$deepest = 0;
    $looped = $try(static fn (): string => $prepare('<p>{asection 167}</p>'));
    $check('[SC4] ★ a section that writes its own code ends: printed once, the plugins run once inside it', [
        \is_string($looped) && substr_count($looped, 'id="section-167"') === 1,
        \is_string($looped) && str_contains($looped, 'Me again:'),
        ContentPrepare::$deepest,
    ], [true, true, 1]);
    ContentPrepare::$deepest = 0;
    $check('[SC4] ★ one with the sections that writes its own code ends too: drawn there, printed once inside by its code, no deeper', $try(static function () use ($item, $general): array {
        $copy = clone $item;
        $copy->pageSections = [...$item->pageSections, $general(174, 'me-too', 'sections', 'Me too', '<p>Me:</p><p>{asection 174}</p>')];
        PageProduct::set($copy);

        try {
            $body = (string) (array_column(PageSections::collect($copy), 'body', 'key')['174'] ?? '');
        } finally {
            PageProduct::set($item);
        }

        return [substr_count($body, 'id="section-174"'), substr_count($body, 'Me:'), ContentPrepare::$deepest];
    }), [1, 2, 2]);
    $check('[SC4] ★ a section that does not apply, one the product hides, one with nothing to show print nothing', $try(static fn (): array => [
        $prepare('<p>A.</p><p>{asection 169}</p>'),
        $prepare('<p>A.</p><p>{asection 168}</p>'),
        $prepare('<p>A.</p><p>{asection 170}</p>'),
        $prepare('<p>A.</p><p>{asection 999}</p>'),
    ]), ['<p>A.</p>', '<p>A.</p>', '<p>A.</p>', '<p>A.</p>']);
    $replaced = $try(static fn (): string => $prepare('<p>{asection 171}</p>'));
    $check('[SC4] ★ the product\'s own text in the section\'s place is printed, the shop\'s is not', [
        \is_string($replaced) && str_contains($replaced, 'This product\'s own text.'),
        \is_string($replaced) && !str_contains($replaced, 'The shop\'s text.'),
    ], [true, true]);
    $own = $try(static fn (): string => $prepare('<p>{asection own-5}</p>'));
    $check('[SC4] ★ the product\'s own section by own-<id>, whatever its placement; one it does not have prints nothing', [
        \is_string($own) && $block($own, 'own-5') && str_contains($own, 'Name engraved.'),
        $try(static fn (): bool => $block($prepare('<p>{asection own-6}</p>'), 'own-6')),
        $try(static fn (): string => $prepare('<p>A.</p><p>{asection own-99}</p>')),
    ], [true, true, '<p>A.</p>']);
    $check('[SC4] ★ the code in the description as the page draws it, under the product', $try(static function () use ($item, $block): bool {
        $copy = clone $item;
        $copy->full_desc = '<p>Our offer.</p><p>{asection 164}</p>';
        $description = (string) (array_column(PageSections::collect($copy), 'body', 'key')['description'] ?? '');

        return $block($description, '164');
    }), true);
    $check('[SC4] on a page of no product, an article for example, the code prints nothing', $try(static fn (): string => $prepare('<p>A.</p><p>{asection 164}</p>', 'com_content.article')), '<p>A.</p>');

    // ── SC5 ─────────────────────────────────────────────────────────────────
    echo "SC5 the helper for template overrides\n";
    $one = static fn (int|string $section): mixed => PageSections::one($item, $section);
    $check('[SC5] ★ by number and by key, the same section ready to print: its key, title and body', $try(static function () use ($one): array {
        $byNumber = $one(164);
        $byKey = $one('warranty');

        return [$byNumber['key'] ?? null, $byNumber['title'] ?? null, str_contains((string) ($byNumber['body'] ?? ''), 'Red, Blue'), $byNumber === $byKey];
    }), ['164', 'Warranty', true, true]);
    $check('[SC5] ★ whatever its placement: one placed under the price, one with the sections', $try(static fn (): array => [$one(165)['title'] ?? null, $one(173)['title'] ?? null]), ['Delivery', 'Care']);
    $check('[SC5] ★ the codes in its text drawn as the page draws them', $try(static fn (): bool => str_contains((string) ($one(166)['body'] ?? ''), 'id="section-164"')), true);
    $check('[SC5] ★ null when it does not apply, the product hides it, it has nothing to show, or nothing has that number', $try(static fn (): array => [$one(169), $one(168), $one(170), $one(999), $one('')]), [null, null, null, null, null]);
    $check('[SC5] ★ the product\'s own section by own-<id>, whatever its placement', $try(static fn (): array => [$one('own-5')['title'] ?? null, $one('own-6')['title'] ?? null, $one('own-99')]), ['Engraving', 'Gift wrap', null]);
    $check('[SC5] its docblock shows the call for an override, by number and by key', [
        str_contains($read('site/src/Helper/PageSections.php'), '<?php $section = PageSections::one($this->item, 164); ?>'),
        str_contains($read('site/src/Helper/PageSections.php'), "PageSections::one(\$this->item, 'delivery')"),
    ], [true, true]);

    // ── SC6 ─────────────────────────────────────────────────────────────────
    echo "SC6 the screens\n";
    $admin = static fn (string $layout, array $data): string => Layout::draw($path('administrator/layouts/' . $layout . '.php'), $data);
    $copyable = static fn (string $text): string => '<code class="user-select-all">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>';
    $check('[SC6] ★ how a section is printed, with its own number; a product\'s own section by own-<id>', $try(static fn (): array => [PageSectionRecords::printedBy(id: 164), PageSectionRecords::printedBy(id: 5, own: true), PageSectionRecords::printedBy(id: 0)]), [
        ['id' => 164, 'code' => '{asection 164}', 'call' => 'PageSections::one($this->item, 164)'],
        ['id' => 5, 'code' => '{asection own-5}', 'call' => "PageSections::one(\$this->item, 'own-5')"],
        ['id' => 0, 'code' => '', 'call' => ''],
    ]);
    $said = static fn (string $key, mixed ...$args): string => vsprintf((string) ($words[$key] ?? $key . ' has no words'), $args);
    $note = static fn (string $kind, int $id, string $key = ''): mixed => $try(static fn (): array => \Alfa\Component\Alfa\Administrator\Field\RecordnoteField::lines(kind: $kind, id: $id, key: $key));
    $check('[SC6] ★ the section\'s note, for every placement: three lines apart, its ID with its key, its code for a product\'s text, the call of a template override, each selected whole by a click', [
        $note('section', 165, 'delivery'),
        $note('section', 165),
    ], [
        [$said('COM_ALFA_RECORD_NOTE_ID_KEY', $copyable('165'), $copyable('delivery')), $said('COM_ALFA_RECORD_NOTE_TEXT_SECTION', $copyable('{asection 165}')), $said('COM_ALFA_RECORD_NOTE_OVERRIDE_SECTION', $copyable('PageSections::one($this->item, 165)'))],
        [$said('COM_ALFA_RECORD_NOTE_ID', $copyable('165')), $said('COM_ALFA_RECORD_NOTE_TEXT_SECTION', $copyable('{asection 165}')), $said('COM_ALFA_RECORD_NOTE_OVERRIDE_SECTION', $copyable('PageSections::one($this->item, 165)'))],
    ]);
    $check('[SC6] ★ a product\'s own section: its ID, its code in this product\'s texts, the call by own-<id>; before the first save, one line that they come with it', [
        $note('ownsection', 5),
        $note('section', 0),
        $note('ownsection', 0),
    ], [
        [$said('COM_ALFA_RECORD_NOTE_ID', $copyable('5')), $said('COM_ALFA_RECORD_NOTE_TEXT_OWNSECTION', $copyable('{asection own-5}')), $said('COM_ALFA_RECORD_NOTE_OVERRIDE_SECTION', $copyable("PageSections::one(\$this->item, 'own-5')"))],
        [$said('COM_ALFA_RECORD_NOTE_NEW')],
        [$said('COM_ALFA_RECORD_NOTE_NEW_OWN')],
    ]);
    $pageForm = simplexml_load_string($read('administrator/forms/pagesection.xml')) ?: null;
    $rowOf = static fn (?\SimpleXMLElement $field): array => $field === null ? [] : array_filter([
        'type' => (string) $field['type'], 'kind' => (string) $field['kind'], 'class' => (string) $field['class'],
        'showon' => (string) $field['showon'], 'description' => (string) $field['description'],
    ], static fn (string $value): bool => $value !== '');
    $after = array_map(static fn (\SimpleXMLElement $field): string => (string) $field['name'], $pageForm?->xpath('//field[@name="placement"]/following-sibling::field') ?: []);
    $check('[SC6] ★ under the placement, Joomla\'s note that a section Not shown automatically appears only where it is printed, shown by the placement, then the section\'s note for every placement, then the checks', [
        $rowOf($pageForm?->xpath('//field[@name="manual_note"]')[0] ?? null),
        $rowOf($pageForm?->xpath('//field[@name="record_note"]')[0] ?? null),
        \array_slice($after, 0, 3),
        str_contains($read('administrator/tmpl/pagesection/edit.php'), "renderField('placement'); ?>\n                <?php echo \$this->form->renderField('manual_note'); ?>\n                <?php echo \$this->form->renderField('record_note'); ?>\n                <?php echo \$this->form->getInput('checks'); ?>"),
    ], [
        ['type' => 'note', 'class' => 'alert alert-info', 'showon' => 'placement:manual', 'description' => 'COM_ALFA_PAGESECTION_MANUAL_NOTE'],
        ['type' => 'recordnote', 'kind' => 'section', 'class' => 'alert alert-info'],
        ['manual_note', 'record_note', 'checks'],
        true,
    ]);
    $checksBox = $try(static fn (): string => trim($admin('pagesection/checks', ['warnings' => [], 'template' => []])));
    $check('[SC6] ★ the checks hold only what the product pages would leave out: nothing when nothing is, no code or ID, redrawn with no number', [
        $checksBox,
        str_contains($read('administrator/src/Field/SectionchecksField.php'), 'printedBy'),
        str_contains($read('administrator/src/Field/SectionchecksField.php'), "'manual'"),
        str_contains($read('administrator/src/Controller/PagesectionController.php'), "SectionchecksField::checksData(\n                    placement: (string) (\$form['placement'] ?? ''),\n                    texts:"),
    ], ['', false, false, true]);
    $list = $read('administrator/tmpl/pagesections/default.php');
    $check('[SC6] ★ the list shows the code beside the placement of every section', [
        !str_contains($list, '<?php if (!$placement->drawnByItself()) : ?>'),
        str_contains($list, '<code class="user-select-all"><?php echo $this->escape(TextTokens::sectionCode(section: (int) $item->id)); ?></code>'),
    ], [true, true]);
    $form = simplexml_load_string($read('administrator/forms/item.xml')) ?: null;
    $ownRow = static fn (string $name): array => $rowOf($form?->xpath('//field[@name="sections"]/form/field[@name="' . $name . '"]')[0] ?? null);
    $check('[SC6] ★ a product\'s own row: its note whatever its placement, and Joomla\'s note that it shows only where it is printed while placed Not shown automatically, by the row\'s own showon; no code field or stylesheet rule of its own', [
        $ownRow('record_note'),
        $ownRow('manual_note'),
        $ownRow('code'),
        is_file($path('administrator/src/Field/SectioncodeField.php')),
    ], [
        ['type' => 'recordnote', 'kind' => 'ownsection', 'class' => 'alert alert-info', 'showon' => 'page_section_id:0'],
        ['type' => 'note', 'class' => 'alert alert-info', 'showon' => 'page_section_id:0[AND]placement:manual', 'description' => 'COM_ALFA_ITEM_SECTION_MANUAL_NOTE'],
        [],
        false,
    ]);
    $trial = static fn (bool $shown, array $printed, bool $manual = true): string => $admin('pagesection/trial', [
        'product' => 'Mug', 'visitor' => 'Guest', 'language' => 'English', 'opened' => true, 'shown' => $shown, 'reasons' => [],
        'title' => $shown ? 'Warranty' : '', 'body' => $shown ? '<p>Two years.</p>' : '', 'methods' => [], 'notes' => [], 'code' => $printed, 'manual' => $manual,
    ]);
    $check('[SC6] ★ Try on a product: whether the section applies, that it is not placed by itself, and its code', $try(static fn (): array => [
        str_contains($trial(true, PageSectionRecords::printedBy(id: 164)), (string) ($words['COM_ALFA_PAGESECTION_TRIAL_APPLIES'] ?? 'no words')),
        str_contains($trial(false, PageSectionRecords::printedBy(id: 164)), (string) ($words['COM_ALFA_PAGESECTION_TRIAL_NOT_APPLIES'] ?? 'no words')),
        str_contains($trial(false, PageSectionRecords::printedBy(id: 164)), $copyable('{asection 164}')),
        str_contains($trial(true, PageSectionRecords::printedBy(id: 0)), (string) ($words['COM_ALFA_PAGESECTION_TRIAL_MANUAL_NEW'] ?? 'no words')),
    ]), [true, true, true, true]);
    $check('[SC6] ★ Try on a product, a section placed elsewhere: whether the page shows it, and that its code prints it too', $try(static fn (): array => [
        str_contains($trial(true, PageSectionRecords::printedBy(id: 165), false), $said('COM_ALFA_PAGESECTION_TRIAL_SHOWN')),
        str_contains($trial(true, PageSectionRecords::printedBy(id: 165), false), $said('COM_ALFA_PAGESECTION_TRIAL_CODE', $copyable('{asection 165}'), $copyable('PageSections::one($this->item, 165)'))),
        str_contains($trial(true, PageSectionRecords::printedBy(id: 0), false), $said('COM_ALFA_PAGESECTION_TRIAL_CODE_NEW')),
        str_contains($trial(true, PageSectionRecords::printedBy(id: 165), false), 'Not shown automatically'),
    ]), [true, true, true, false]);

    // ── SC7 ─────────────────────────────────────────────────────────────────
    echo "SC7 Try on a product, the codes\n";
    // The published sections of the request, as PageSectionRecords::published() keeps them once read: 169 among them.
    $published = new \ReflectionProperty(PageSectionRecords::class, 'published');
    $published->setValue(null, ['en-GB' => array_map(static fn (array $section): array => $section + [
        'access' => 1, 'publish_up' => null, 'publish_down' => null, 'with_subcategories' => true, 'categories' => [], 'excluded' => [],
    ], [...$item->pageSections, $general(169, 'elsewhere-only', 'manual', 'Not here', '<p>For other products.</p>')])]);
    $db = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'jos_']);
    $note = static fn (string $code): mixed => (new \ReflectionMethod(SectionTrial::class, 'codeNote'))->invoke(null, $db, $item, TextTokens::of(text: $code, names: ['asection'])[0]);
    $check('[SC7] ★ why a code prints nothing: no such section, not for this product, hidden by it, nothing to show; one placed elsewhere prints', $try(static fn (): array => [
        $note('{asection 164}'),
        $note('{asection 999}'),
        $note('{asection 165}'),
        $note('{asection 169}'),
        $note('{asection 168}'),
        $note('{asection 170}'),
        $note('{asection own-6}'),
        $note('{asection own-99}'),
    ]), [
        '',
        $said('COM_ALFA_PAGESECTION_CODE_UNKNOWN', '{asection 999}'),
        '',
        $said('COM_ALFA_PAGESECTION_CODE_NOT_HERE', '{asection 169}'),
        $said('COM_ALFA_PAGESECTION_CODE_HIDDEN', '{asection 168}'),
        $said('COM_ALFA_PAGESECTION_CODE_EMPTY', '{asection 170}'),
        '',
        $said('COM_ALFA_PAGESECTION_CODE_UNKNOWN', '{asection own-99}'),
    ]);
    $check('[SC7] ★ a product\'s text that writes the code of the section tried: found by number and by key, each once, whatever its placement', $try(static function () use ($item): array {
        $copy = clone $item;
        $copy->full_desc = '<p>{asection 165}</p><p>{asection 165}</p><p>{asection warranty}</p>';
        $copy->short_desc = '<p>{asection delivery}</p>';
        $codesOf = new \ReflectionMethod(SectionTrial::class, 'codesOf');

        return [$codesOf->invoke(null, $copy, ['id' => 165, 'key' => 'delivery']), $codesOf->invoke(null, $copy, ['id' => 164, 'key' => 'warranty'])];
    }), [['{asection 165}', '{asection delivery}'], ['{asection warranty}']]);
    $trialSource = $read('administrator/src/Service/Catalog/SectionTrial.php');
    $check('[SC7] ★ the trial draws a manual section as its code does, tells a nested code, names each code of the section a text writes, and never refuses a code for a placement', [
        str_contains($trialSource, '$raw = $manual ? TextTokens::strip(text: $standing[\'raw\'], names: [TextTokens::SECTION]) : $standing[\'raw\'];'),
        str_contains($trialSource, "Text::sprintf('COM_ALFA_PAGESECTION_CODE_NESTED', \$token->typed)"),
        str_contains($trialSource, "Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_CODE_WRITTEN', \$typed)"),
        str_contains($trialSource, 'COM_ALFA_PAGESECTION_TRIAL_CODE_TWICE') || str_contains($trialSource, 'COM_ALFA_PAGESECTION_CODE_PLACED'),
        str_contains($read('site/src/Helper/PageSections.php'), "PageSectionPlacement::of(\$found['placement'])->drawnByItself()"),
    ], [true, true, true, false, false]);

    // ── SC8 ─────────────────────────────────────────────────────────────────
    echo "SC8 the words\n";
    $check('[SC8] the placement\'s name is the item fields\' own', [$words['COM_ALFA_PAGESECTION_PLACEMENT_MANUAL'] ?? null, $words['COM_ALFA_ITEMFIELD_PLACEMENT_MANUAL'] ?? null], ['Not shown automatically', 'Not shown automatically']);
    $check('[SC8] ★ the placement\'s help: where the section shows, manual only where its code or a template override prints it, as the note below says, in plain words', [
        str_contains($words['COM_ALFA_FORM_DESC_PAGESECTION_PLACEMENT'] ?? '', 'Not shown automatically: the section appears only where its code or a template override prints it, as the note below says.'),
        str_contains($words['COM_ALFA_FORM_DESC_ITEM_SECTION_PLACEMENT'] ?? '', 'Not shown automatically: it appears only where its code or a template override prints it, as the note below says.'),
        str_contains($words['COM_ALFA_FORM_DESC_PAGESECTION_PLACEMENT'] ?? '', '{asection'),
        str_contains($words['COM_ALFA_FORM_DESC_ITEM_SECTION_PLACEMENT'] ?? '', '{asection'),
    ], [true, true, false, false]);
    $check('[SC8] ★ the key\'s help: a name for search, made from the title, never a number alone so it never matches an ID; codes and IDs are the note\'s', [
        str_contains($words['COM_ALFA_FORM_DESC_PAGESECTION_KEY'] ?? '', 'to find the section by in the Sections list'),
        str_contains($words['COM_ALFA_FORM_DESC_PAGESECTION_KEY'] ?? '', 'Empty: made from the title.'),
        str_contains($words['COM_ALFA_FORM_DESC_PAGESECTION_KEY'] ?? '', 'Never a number alone, so it never matches a section\'s ID.'),
        str_contains($words['COM_ALFA_FORM_DESC_PAGESECTION_KEY'] ?? '', '{asection'),
        str_contains($words['COM_ALFA_PAGESECTION_KEY_NOT_A_NUMBER'] ?? '', 'would match a section\'s ID'),
    ], [true, true, true, false, true]);
    $check('[SC8] the code\'s syntax keeps its reference', str_contains($words['COM_ALFA_TOKEN_NAMES_NOTHING'] ?? '', '{asection 164}'), true);
    $screens = array_filter($words, static fn (string $key): bool => preg_match('/^COM_ALFA_(FORM_DESC_PAGESECTION_|FORM_DESC_ITEM_SECTION_|ITEM_SECTION_|PAGESECTION_|PAGESECTIONS_)/', $key) === 1, ARRAY_FILTER_USE_KEY);
    $check('[SC8] ★ the help of the section\'s screens, the product\'s Sections tab and Try holds no example case', array_keys(array_filter(
        $screens,
        static fn (string $text): bool => preg_match('/for example|e\.g\.|for instance|such as|Christmas|jumper|\bmug\b|Clothes|Gift wrapping|Gift cards|Shoes|loadmodule/i', $text) === 1,
    )), []);
    $used = [
        'COM_ALFA_PAGESECTION_MANUAL_NOTE', 'COM_ALFA_ITEM_SECTION_MANUAL_NOTE', 'COM_ALFA_RECORD_NOTE_ID', 'COM_ALFA_RECORD_NOTE_ID_KEY', 'COM_ALFA_RECORD_NOTE_NEW',
        'COM_ALFA_RECORD_NOTE_NEW_OWN', 'COM_ALFA_RECORD_NOTE_TEXT_SECTION', 'COM_ALFA_RECORD_NOTE_TEXT_OWNSECTION', 'COM_ALFA_RECORD_NOTE_OVERRIDE_SECTION',
        'COM_ALFA_PAGESECTIONS_CODE', 'COM_ALFA_PAGESECTION_KEY_NOT_A_NUMBER',
        'COM_ALFA_PAGESECTION_TRIAL_APPLIES', 'COM_ALFA_PAGESECTION_TRIAL_NOT_APPLIES', 'COM_ALFA_PAGESECTION_TRIAL_MANUAL', 'COM_ALFA_PAGESECTION_TRIAL_MANUAL_NEW',
        'COM_ALFA_PAGESECTION_TRIAL_CODE', 'COM_ALFA_PAGESECTION_TRIAL_CODE_NEW', 'COM_ALFA_PAGESECTION_TRIAL_CODE_WRITTEN',
        'COM_ALFA_PAGESECTION_CODE_NESTED', 'COM_ALFA_PAGESECTION_CODE_UNKNOWN', 'COM_ALFA_PAGESECTION_CODE_NOT_HERE', 'COM_ALFA_PAGESECTION_CODE_HIDDEN', 'COM_ALFA_PAGESECTION_CODE_EMPTY',
    ];
    $check('[SC8] each sentence the screens use exists, none with a long dash or a double hyphen', array_values(array_filter(
        $used,
        static fn (string $key): bool => !isset($words[$key]) || str_contains($words[$key], "\u{2014}") || str_contains($words[$key], '--'),
    )), []);
    $check('[SC8] ★ the sentences of the refusal, of the box for manual only, of the code box and of the own row\'s code are gone', array_values(array_filter([
        'COM_ALFA_PAGESECTION_CODE_PLACED', 'COM_ALFA_PAGESECTION_TRIAL_CODE_TWICE', 'COM_ALFA_PAGESECTION_MANUAL_HELP', 'COM_ALFA_PAGESECTION_MANUAL_HELP_NEW', 'COM_ALFA_PAGESECTION_MANUAL_APPLIES',
        'COM_ALFA_PAGESECTION_CODEBOX_MANUAL', 'COM_ALFA_PAGESECTION_CODEBOX_ID', 'COM_ALFA_PAGESECTION_CODEBOX_NEW', 'COM_ALFA_PAGESECTION_CODEBOX_KEY', 'COM_ALFA_PAGESECTION_CODEBOX_APPLIES',
        'COM_ALFA_FORM_LBL_ITEM_SECTION_CODE', 'COM_ALFA_FORM_DESC_ITEM_SECTION_CODE', 'COM_ALFA_ITEM_SECTION_CODE_AFTER_SAVE', 'COM_ALFA_ITEM_SECTION_CODE_MANUAL', 'COM_ALFA_ITEM_SECTION_CODE_MANUAL_NEW',
    ], static fn (string $key): bool => isset($words[$key]))), []);
    $changelog = $read('changelog.xml');
    $check('[SC8] the changelog tells the placement, the code and the helper', $changelog === '' ? 'not on a site' : [
        str_contains($changelog, 'A section can be placed Not shown automatically'),
        str_contains($changelog, '{asection 164} by its number or {asection delivery} by its key'),
        str_contains($changelog, 'PageSections::one($this-&gt;item, 164)'),
        str_contains($changelog, 'The code prints a section whatever its placement'),
    ], $changelog === '' ? 'not on a site' : [true, true, true, true]);

    echo "\nsection code: {$pass} passed, {$fail} failed\n";

    exit($fail === 0 ? 0 : 1);
}

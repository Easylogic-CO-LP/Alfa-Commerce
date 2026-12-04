<?php

/**
 * A PRODUCT'S OWN SECTION HAS A PLACE ON THE PAGE.
 *
 * A product's section of its own (its Sections tab, a row that replaces no page section) was always shown under the
 * product, after the page sections there; a page section could be placed under the title, the price and the other
 * places of the buy box, a product's own could not. Now each own row has a Place on the page, the page section's
 * choices, with the sections under the product by default: placed elsewhere, it is drawn at its place as a page
 * section placed there is, a small block after the page sections placed there, in the order of the tab. A row that
 * replaces a page section is shown in that section's place and says that place as text.
 *
 *   [P1] ★ storage: the column is made by the install SQL, by the 2.3.0 update file and, for a shop already at 2.3.0, by
 *         the installer's new columns, all with the same definition (the schema drift gate rebuilds such shops).
 *   [P2] ★ a save: a row of its own keeps its place, none given is with the sections; a row that replaces a page
 *         section keeps the sections whatever is posted; an unknown place on a row of its own is refused by its row's
 *         number, never on a replacing row.
 *   [P3] ★ written and read back (SQLite): a new row and a changed row store their place, and the rows the form and the
 *         REST API read carry it; the page's read carries it too.
 *   [P4] ★ the page: an own section placed Under the price is drawn in the price slot after the page section placed
 *         there, two own ones there in the tab's order, one placed under the title in the title slot; the sections
 *         under the product hold only the own ones placed there.
 *   [P5] the form: the place on a row of its own only, defaulting to the sections; a replacing row shows the replaced
 *         section's place, followed by the stylesheet alone (no script), and posts nothing.
 *   [P6] the words: the place, its help in general words with no example case, the replaced section's place, the refusal.
 *
 * Builds its rows in an SQLite database in memory: nothing is written anywhere else. Reads the component's files where
 * the repository keeps them, or where an installed site does (the administrator part under
 * administrator/components/com_alfa, script.php with it, the site part under components/com_alfa, the words under
 * administrator/language).
 *
 *   php tests/item/own-section-place-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/own-section-place-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper {
    // The shop's languages, as the services read them: one, English, whose texts the suite gives.
    final class MultilingualHelper
    {
        public static function getDefaultLanguageTag(): string
        {
            return 'en-GB';
        }

        public static function normaliseTag(string $tag): string
        {
            return trim($tag);
        }

        public static function contentTextFallsBack(): bool
        {
            return true;
        }

        public static function getMultilingualDataForIds(array $ids, string $primaryColumnName, string $tableName): array
        {
            return [];
        }

        public static function buildLangFieldKey(string $column, string $lang): string
        {
            return $column . '_' . $lang;
        }

        public static function saveMultilingualData(int $currentId, string $primaryColumnName, string $tableName, array $data, array $aliasFields): void
        {
        }

        public static function deleteMultilingualData(array $ids, string $primaryColumnName, string $tableName): void
        {
        }
    }
}

namespace Alfa\Component\Alfa\Site\Helper {
    // Joomla's content plugins: the text as it is.
    final class ContentPrepare
    {
        public static function text(string $text): string
        {
            return $text;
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

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests and script.php.
    $root = \dirname(__DIR__, 2);
    $installed = !is_dir($root . '/administrator/src');
    // Where a file named by its place in the repository is: there, or where Joomla installs it.
    $path = static function (string $file) use ($root, $installed, $docroot): string {
        if (!$installed) {
            return $root . '/' . $file;
        }

        return match (true) {
            str_starts_with($file, 'administrator/languages/') => $docroot . '/administrator/language/' . substr($file, \strlen('administrator/languages/')),
            str_starts_with($file, 'administrator/') => $root . '/' . substr($file, \strlen('administrator/')),
            str_starts_with($file, 'site/') => $docroot . '/components/com_alfa/' . substr($file, \strlen('site/')),
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));

    $read = static fn (string $file): string => is_file($path($file)) ? (string) file_get_contents($path($file)) : '';

    if ($read('administrator/sql/install.mysql.utf8.sql') === '' || $read('script.php') === '') {
        fwrite(STDERR, "The component's files are neither where the repository nor where an installed site keeps them.\n");
        exit(2);
    }
    \Joomla\CMS\Language\Text::$words = (array) parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'), false, INI_SCANNER_RAW);

    use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
    use Alfa\Component\Alfa\Site\Helper\PageSections;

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

    echo "A product's own section has a place on the page\n" . str_repeat('=', 70) . "\n";

    // ── P1 ──────────────────────────────────────────────────────────────────
    echo "P1 storage\n";
    $definition = "`placement` varchar(32) NOT NULL DEFAULT 'sections' COMMENT '";
    $tableOf = static fn (string $sql): string => preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_item_sections` \((.*?)\n\) ENGINE/s', $sql, $m) === 1 ? $m[1] : '';
    $installTable = $tableOf($read('administrator/sql/install.mysql.utf8.sql'));
    $updateTable = $tableOf($read('administrator/sql/updates/mysql/2.3.0.sql'));
    $installColumn = preg_match('/' . preg_quote($definition, '/') . '(.*?)\',\n/s', $installTable, $m) === 1 ? $definition . $m[1] . "'" : '';
    $check('[P1] ★ the install SQL makes the column after hidden', [$installColumn !== '', str_contains($installTable, "\n  " . $installColumn . ",\n  PRIMARY KEY")], [true, true]);
    $check('[P1] ★ the 2.3.0 update file makes it the same', $installColumn !== '' && str_contains($updateTable, "\n  " . $installColumn . ",\n"), true);
    $check('[P1] ★ and the installer adds it to a shop already at 2.3.0, after hidden', $installColumn !== '' && str_contains($read('script.php'), "'placement' => [\"" . substr($installColumn, \strlen('`placement` ')) . "\", 'hidden'],"), true);

    // ── P2 ──────────────────────────────────────────────────────────────────
    echo "P2 a save\n";
    $text = ['en-GB' => 'Gift wrapping'];
    $body = ['en-GB' => '<p>Wrapped for free.</p>'];
    $posted = ItemSections::posted([
        ['id' => 0, 'page_section_id' => 0, 'placement' => 'price', 'title' => $text, 'body' => $body],
        ['id' => 0, 'page_section_id' => 0, 'title' => $text, 'body' => $body],
        ['id' => 0, 'page_section_id' => 7, 'placement' => 'title', 'title' => [], 'body' => []],
    ]);
    $check('[P2] ★ a row of its own keeps its place, none given is the sections, a replacing row the sections', array_column($posted, 'placement'), ['price', 'sections', 'sections']);
    $check('[P2] ★ an unknown place on a row of its own is refused by its number, never on a replacing row', method_exists(ItemSections::class, 'refusedPlacements') ? ItemSections::refusedPlacements([
        ['page_section_id' => 0, 'placement' => 'title'],
        ['page_section_id' => 0, 'placement' => 'beside-the-gallery'],
        ['page_section_id' => 3, 'placement' => 'beside-the-gallery'],
        ['page_section_id' => 0],
        ['page_section_id' => 0, 'placement' => ['price']],
    ]) : 'no ItemSections::refusedPlacements()', [2, 5]);

    // ── P3 ──────────────────────────────────────────────────────────────────
    echo "P3 written and read back\n";
    $db = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'jos_']);
    $db->connect();
    $db->setQuery('CREATE TABLE jos_alfa_item_sections (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INTEGER NOT NULL, page_section_id INTEGER NOT NULL DEFAULT 0, ordering INTEGER NOT NULL DEFAULT 0, hidden INTEGER NOT NULL DEFAULT 0, placement TEXT NOT NULL DEFAULT \'sections\')')->execute();
    ItemSections::replace(db: $db, itemId: 41, rows: $posted);
    $stored = array_map(static fn (array $row): array => [(int) $row[0], (string) $row[1]], $db->setQuery('SELECT page_section_id, placement FROM jos_alfa_item_sections WHERE item_id = 41 ORDER BY ordering')->loadRowList());
    $check('[P3] ★ new rows store their place', $stored, [[0, 'price'], [0, 'sections'], [7, 'sections']]);
    // The rows as the form reads them, their texts given back (the language tables are not part of this database).
    $rows = ItemSections::rows(db: $db, itemId: 41);
    $rows[0]['title'] = $rows[1]['title'] = $text;
    $rows[0]['body'] = $rows[1]['body'] = $body;
    $rows[1]['placement'] = 'near-add-to-cart';
    ItemSections::replace(db: $db, itemId: 41, rows: ItemSections::posted($rows));
    $check('[P3] ★ a changed row stores its new place, the form and the REST API read it back', array_column(ItemSections::rows(db: $db, itemId: 41), 'placement'), ['price', 'near-add-to-cart', 'sections']);

    // ── P4 ──────────────────────────────────────────────────────────────────
    echo "P4 the page\n";
    $own = static fn (int $id, string $title, string $placement): object => (object) [
        'id' => $id, 'page_section_id' => 0, 'hidden' => 0, 'placement' => $placement,
        'title' => $title, 'body' => '<p>' . $title . ' text</p>', 'default_title' => '', 'default_body' => '',
    ];
    $item = (object) [
        'full_desc' => '',
        'surfaces' => [],
        'fields' => [],
        'pageSections' => [
            ['id' => 5, 'placement' => 'price', 'title' => 'Delivery', 'body' => '<p>In 2 days.</p>', 'default_title' => '', 'default_body' => ''],
            ['id' => 6, 'placement' => 'sections', 'title' => 'Warranty', 'body' => '<p>Two years.</p>', 'default_title' => '', 'default_body' => ''],
        ],
        'sections' => [
            $own(11, 'Gift wrapping', 'price'),
            $own(12, 'Care', 'sections'),
            $own(13, 'Made here', 'title'),
            $own(14, 'Engraving', 'price'),
        ],
    ];
    $placed = array_map(static fn (array $sections): array => array_column($sections, 'title', 'key'), PageSections::placed($item));
    $check('[P4] ★ placed under the price: after the page section placed there, in the tab\'s order; under the title its own', $placed, [
        'price' => ['5' => 'Delivery', 'own-11' => 'Gift wrapping', 'own-14' => 'Engraving'],
        'title' => ['own-13' => 'Made here'],
    ]);
    $check('[P4] ★ the sections under the product hold only the own ones placed there', array_column(PageSections::collect($item), 'title', 'key'), ['6' => 'Warranty', 'own-12' => 'Care']);
    PageSections::contribute($item);
    $slots = $item->surfaces instanceof \Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap ? $item->surfaces->toArray() : (array) $item->surfaces;
    $check('[P4] drawn as the small block, in the price slot', array_map(static fn (array $d): string => $d['layout'] . ':' . $d['layoutData']['section']['key'], $slots['price'] ?? []), [
        'item.section_block:5', 'item.section_block:own-11', 'item.section_block:own-14',
    ]);

    // ── P5 ──────────────────────────────────────────────────────────────────
    echo "P5 the form\n";
    $form = simplexml_load_string($read('administrator/forms/item.xml'));
    $row = $form?->xpath('//field[@name="sections"]/form')[0] ?? null;
    $placeField = $row?->xpath('field[@name="placement"]')[0] ?? null;
    $replacedField = $row?->xpath('field[@name="replaced_place"]')[0] ?? null;
    $check('[P5] ★ a row of its own chooses its place, the sections by default', [
        (string) ($placeField['type'] ?? ''), (string) ($placeField['default'] ?? ''), (string) ($placeField['showon'] ?? ''),
    ], ['pagesectionplacement', 'sections', 'page_section_id:0']);
    $check('[P5] ★ a replacing row shows the replaced section\'s place, posting nothing', [
        (string) ($replacedField['type'] ?? ''), (string) ($replacedField['picker'] ?? ''), (string) ($replacedField['filter'] ?? ''), (string) ($replacedField['showon'] ?? ''),
    ], ['sectionplace', 'page_section_id', 'unset', 'page_section_id!:0[AND]hidden:0']);
    $field = $read('administrator/src/Field/SectionplaceField.php');
    $check('[P5] the replaced place follows the picker by the stylesheet alone', [
        str_contains($field, '.subform-repeatable-group:has(select[name'),
        str_contains($field, ':checked) .section-place > [data-place-of="\' . (int) $id . \'"] { display: inline; }'),
        str_contains($field, 'addScript') || str_contains($field, '<script'),
        str_contains($read('administrator/src/Field/PagesectionsField.php'), "return array_column(self::sections(), 'placement', 'id');"),
    ], [true, true, false, true]);

    // ── P6 ──────────────────────────────────────────────────────────────────
    echo "P6 the words\n";
    $words = \Joomla\CMS\Language\Text::$words;
    $check('[P6] the place and its help, in general words with no example case (the owner\'s ruling of 4 Dec)', [
        $words['COM_ALFA_FORM_LBL_ITEM_SECTION_PLACEMENT'] ?? null,
        str_contains($words['COM_ALFA_FORM_DESC_ITEM_SECTION_PLACEMENT'] ?? '', 'Any other place: right there, as a small block.'),
        str_contains($words['COM_ALFA_FORM_DESC_ITEM_SECTION_PLACE_REPLACED'] ?? '', 'The place of the section this row replaces: the row is shown there.'),
        preg_match('/for example|e\.g\./i', ($words['COM_ALFA_FORM_DESC_ITEM_SECTION_PLACEMENT'] ?? '') . ($words['COM_ALFA_FORM_DESC_ITEM_SECTION_PLACE_REPLACED'] ?? '')),
        isset($words['COM_ALFA_SECTION_ROWS_PLACEMENT_REFUSED']),
    ], ['Place on the page', true, true, 0, true]);
    $check('[P6] every place the row offers has its words', array_values(array_filter(
        array_map(static fn (PageSectionPlacement $placement): string => $placement->text(), PageSectionPlacement::cases()),
        static fn (string $key): bool => !isset($words[$key]),
    )), []);

    echo "\nown section place: {$pass} passed, {$fail} failed\n";

    exit($fail === 0 ? 0 : 1);
}

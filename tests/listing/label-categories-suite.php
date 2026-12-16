<?php

/**
 * LABELS BY CATEGORY, ON ONE CATEGORY SCOPE WITH THE PAGE SECTIONS.
 *
 * A label has the page sections' three fields, Categories, And their subcategories and Except in: it shows by itself
 * on the products of those categories, besides the products given it one by one; a label with no category shows only on
 * those, as before. A product given a label one by one always shows it; a product turns off a label its categories
 * would show it with Hide on this product, a row of its own marked hidden, as it hides a page section. The categories'
 * rule is one service, CategoryScope, for the sections and the labels.
 *
 *   [LC1]  ★ one base: CategoryScope serves the sections and the labels; the records of the sections keep none of the
 *          scope's functions; a section that names no category reaches every product, a label none.
 *   [LC2]  ★ a label's categories: with the subcategories a product below them is reached, without them only one of the
 *          categories themselves; Except in wins, a category above the product's too.
 *   [LC3]  ★ the storefront's cards and product page (Labels::carried(), run on SQLite): the products of the label's
 *          categories show it, with and without the subcategories, Except in keeps it off; a product given it one by
 *          one shows it in its own corner, outside its categories and in an excluded one; the product's own hide turns
 *          it off; a label with no category shows only where given; the product's categories as the list's row and as
 *          the product page hold them give the same labels.
 *   [LC4]  ★ the storefront reads them without one query per product: a list page of 3 products and one of 40 send the
 *          same statements, the page's rows in one.
 *   [LC5]  ★ the labels filter (ItemLabels::carriesSql(), as the storefront asks it, on SQLite) finds the products
 *          each label shows on, given or by its categories, never one that hides it, among the categories the visitor
 *          sees as the cards do; the filters' counts (ItemLabels::pairsSql()) count each product once per label.
 *   [LC6]  ★ the Reach of a label, its count and the Labels list's count: the products list's filter by the label (its
 *          stored categories, every category of the product) lists exactly the products whose chips show it; the
 *          products list's chips name them in one read of the page's rows.
 *   [LC7]  ★ REST: a label's categories readable and writable as a section's (the three fields in the item and the
 *          list, ids, a PATCH that leaves a list out keeps it); a product's hidden_labels read and written, a label
 *          sent in both lists given one by one, a PATCH with labels alone keeping the stored hidden ones.
 *   [LC8]  ★ the product's save (ItemLabels::replace(), on SQLite): it writes the labels given and the labels hidden,
 *          one by one winning; a write that says nothing of the hidden keeps them; the batch gives a hidden label,
 *          takes off only labels given one by one and places only those.
 *   [LC9]  ★ two languages: the label a product shows by its categories is named in the request's language, in English
 *          and in Greek, and a name missing in Greek falls back to English; the products are the same.
 *   [LC10] ★ the update from a site without the tables: the install SQL, 3.0.0.sql and the installer's NEW_TABLES and
 *          NEW_COLUMNS state the two tables and the two columns alike, and the installer, on a site that lacks them,
 *          creates both tables from the install SQL and adds both columns after the columns they follow.
 *   [LC11] ★ the screens: the Label form holds the sections' three fields, of the same types and choices, drawn
 *          under By category; the product's Labels tab says whether a label's categories reach it and offers Hide on
 *          this product, which the stylesheet hides while the tick is on; the words are in the administrator's file,
 *          plain; in Chrome, light and dark, the row shows its words and its switch and does not overflow.
 *   [LC12] ★ the single card redrawn after a variant change (the items model's getItem(), its own statement run on
 *          SQLite for a guest) carries only the categories the visitor sees, as the listed card and the product page
 *          do: a label reached only through an unpublished category, or through one open to a user group alone, never
 *          shows on it.
 *   [LC13] ★ the Labels list has a Categories column like the Sections list's: one layout (list.categories) draws
 *          both, and the plugin columns may stand after it; a label that names no category says it shows only on the
 *          products given it, a section that names none that it is on every product.
 *
 * Joomla is not booted. The component's files are loaded from the repository, or from an installed site; the shop's
 * languages come from a stand-in of MultilingualHelper that joins the language tables as the real one does, the clock
 * is one moment (a stand-in of ActiveDateCondition), the words are their keys or, for the browser, their texts (a
 * stand-in of Text); the database is SQLite in memory with the real statements, MySQL's INSERT IGNORE read as SQLite's
 * INSERT OR IGNORE. The installer runs on a database that records its statements. Nothing is written to a shop.
 *
 *   php tests/listing/label-categories-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/label-categories-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper {
    // The shop's languages: English, the default, and Greek; the request's language is the suite's to switch.
    final class MultilingualHelper
    {
        public static string $current = 'en-GB';

        public static function getDefaultLanguageTag(): string
        {
            return 'en-GB';
        }

        public static function getCurrentLanguageTag(): string
        {
            return self::$current;
        }

        public static function resolveLangMap($map, string $lang = ''): string
        {
            return \is_array($map) ? (string) ($map[self::$current] ?? $map['en-GB'] ?? '') : (string) $map;
        }

        public static function resolveTextMap($map, string $lang = ''): string
        {
            return self::resolveLangMap($map, $lang);
        }

        /** The fields in the request's language, else in the default one, as the real join resolves them. */
        public static function addMultilingualJoinToQuery(&$query, string $mainAlias, string $mainPrimaryColumn, string $langTableBase, string $langPrimaryColumn, array $fields = ['name'], ?string $langTag = null): string
        {
            $current = strtolower(str_replace('-', '_', self::$current));
            $query->join('LEFT', $langTableBase . '_' . $current . ' AS cur ON cur.' . $langPrimaryColumn . ' = ' . $mainAlias . '.' . $mainPrimaryColumn);
            $query->join('LEFT', $langTableBase . '_en_gb AS def ON def.' . $langPrimaryColumn . ' = ' . $mainAlias . '.' . $mainPrimaryColumn);

            foreach ($fields as $field) {
                $query->select('COALESCE(cur.' . $field . ', def.' . $field . ') AS ' . $field);
            }

            return '';
        }
    }
}

namespace Alfa\Component\Alfa\Site\Service\Pricing {
    // The clock the labels read: one moment, the run's.
    final class ActiveDateCondition
    {
        public static function now(): string
        {
            return '2026-12-14 12:00:00';
        }
    }
}

namespace Joomla\CMS\Language {
    // The words: each key as itself, a sentence with its values after it; or, given the administrator's file, its text.
    final class Text
    {
        /** @var array<string, string> The texts by key, when a check reads the words themselves. */
        public static array $strings = [];

        public static function _($key, $jsSafe = false, $interpretBackSlashes = true, $script = false): string
        {
            return self::$strings[(string) $key] ?? (string) $key;
        }

        public static function sprintf($key, ...$values): string
        {
            return isset(self::$strings[(string) $key]) ? vsprintf(self::$strings[(string) $key], $values) : $key . ':' . implode('|', array_map('strval', $values));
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

    if (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        fwrite(STDERR, "PHP's pdo_sqlite is needed: the statements are run on SQLite in memory.\n");
        exit(2);
    }

    $loader = require $docroot . '/libraries/vendor/autoload.php';
    // The repository's root, or the installed component's administrator folder, which holds the tests.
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
            str_starts_with($file, 'api/') => $docroot . '/api/components/com_alfa/' . substr($file, \strlen('api/')),
            str_starts_with($file, 'media/') => $docroot . '/media/com_alfa/' . substr($file, \strlen('media/')),
            default => $root . '/' . $file,
        };
    };
    $loader->addPsr4('Alfa\\Component\\Alfa\\Administrator\\', $path('administrator/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Site\\', $path('site/src'));
    $loader->addPsr4('Alfa\\Component\\Alfa\\Api\\', $path('api/src'));
    $read = static fn (string $file): string => is_file($path($file)) ? (string) file_get_contents($path($file)) : '';

    // The installer reads the install SQL where Joomla keeps the component: it must be this copy's.
    \define('JPATH_ROOT', $docroot);
    \define('JPATH_ADMINISTRATOR', $docroot . '/administrator');

    require_once $path('tests/harness/ThisCopy.php');
    ThisCopy::orRefuse(docroot: $docroot, parts: ['component']);

    require_once $path('tests/harness/HeadlessChrome.php');

    use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryScope;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
    use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
    use Alfa\Component\Alfa\Site\Service\Catalog\Label;
    use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
    use Joomla\CMS\Factory;
    use Joomla\Database\DatabaseInterface;
    use Joomla\Database\Monitor\DebugMonitor;
    use Joomla\Database\StatementInterface;

    /**
     * SQLite in memory, reading MySQL's INSERT IGNORE, which the labels' batch writes, as INSERT OR IGNORE, and MySQL's
     * GROUP_CONCAT(x ORDER BY x ASC), the single card's ids, as an aggregate of its own: SQLite reads an ORDER BY there
     * from 3.44 on, and a server may hold an older one (build 102: "near ORDER: syntax error"). While a card is held, the row a read of one object answers is kept and none is handed back: the single card's own statement
     * runs, and its model stops there.
     */
    final class LabelCategoriesDatabase extends \Joomla\Database\Sqlite\SqliteDriver
    {
        public bool $holdCard = false;

        public ?object $card = null;

        public function connect()
        {
            $new = !$this->connection;
            parent::connect();

            if ($new && $this->connection instanceof \PDO) {
                $this->connection->sqliteCreateAggregate(
                    'ORDERED_IDS',
                    static fn (mixed $ids, int $row, mixed $id): array => $id === null ? (array) $ids : [...(array) $ids, (int) $id],
                    static function (mixed $ids, int $rows): ?string {
                        $ids = (array) $ids;
                        sort($ids);

                        return $ids === [] ? null : implode(',', $ids);
                    },
                    1,
                );
            }
        }

        protected function prepareStatement(string $query): StatementInterface
        {
            return parent::prepareStatement((string) preg_replace('/GROUP_CONCAT\(\s*([`\w.]+)\s+ORDER BY\s+\1\s+ASC\s*\)/i', 'ORDERED_IDS($1)', $query));
        }

        /** The row the held read answered, null for none. */
        public function heldCard(): ?object
        {
            return $this->card;
        }

        public function loadObject($class = \stdClass::class)
        {
            if (!$this->holdCard) {
                return parent::loadObject($class);
            }

            $this->card = parent::loadObject($class);

            return null;
        }

        public function setQuery($query, $offset = 0, $limit = 0)
        {
            if (\is_string($query) && str_starts_with(ltrim($query), 'INSERT IGNORE ')) {
                $query = 'INSERT OR IGNORE ' . substr(ltrim($query), \strlen('INSERT IGNORE '));
            }

            return parent::setQuery($query, $offset, $limit);
        }
    }

    /**
     * A shop's database for the installer: it answers which tables and columns the site has, as the test gives them,
     * and records every statement that would change the schema.
     */
    final class LabelCategoriesInstallerDatabase extends \Joomla\Database\Mysqli\MysqliDriver
    {
        /** @var list<string> The statements that would change the schema, in order. */
        public array $changed = [];

        /** @var list<string> The tables the site has, with the prefix. */
        public array $tables = [];

        /** @var array<string, list<string>> The columns of each table the site has, with the prefix. */
        public array $columns = [];

        public function __construct()
        {
            parent::__construct(['prefix' => 'x_']);
        }

        public function connect()
        {
        }

        public function connected()
        {
            return true;
        }

        public function escape($text, $extra = false)
        {
            return addslashes((string) $text);
        }

        public function setQuery($query, $offset = 0, $limit = 0)
        {
            $this->sql = (string) $query;

            return $this;
        }

        public function loadResult()
        {
            preg_match("/TABLE_NAME` = '([^']+)'/", (string) $this->sql, $table);

            return \in_array($table[1] ?? '', $this->tables, true) ? $table[1] : null;
        }

        public function loadColumn($offset = 0)
        {
            preg_match("/TABLE_NAME` = '([^']+)'/", (string) $this->sql, $table);

            return $this->columns[$table[1] ?? ''] ?? [];
        }

        public function execute()
        {
            $this->changed[] = (string) $this->sql;

            return true;
        }
    }

    $pass = 0;
    $fail = 0;
    $unmeasured = [];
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

    echo "Labels by category, on one category scope with the page sections\n" . str_repeat('=', 70) . "\n";

    // The shop, on SQLite. The categories: Clothes 3 > Knitwear 7 > Chunky 8; Gift cards 20 > Digital 21; Furniture 30;
    // Archive 40, unpublished.
    $lite = new LabelCategoriesDatabase(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
    $container = new \Joomla\DI\Container();
    $container->share(DatabaseInterface::class, $lite);
    $container->share('DatabaseDriver', $lite);
    Factory::$container = $container;
    $tree = [3 => 0, 7 => 3, 8 => 7, 20 => 0, 21 => 20, 30 => 0, 40 => 0];
    $seedTree = static fn () => (new \ReflectionProperty(CategoryScope::class, 'parents'))->setValue(null, $tree);
    $seedTree();

    // The labels, in the Labels screen's order. 1 Wool: Clothes with the subcategories, except Gift cards. 2 Clothes
    // only: Clothes without them. 3 Sale: no category. 4 Archived goods: the Archive category, which visitors do not
    // see. The products: 101 Clothes, given Clothes only one by one too; 102 Knitwear; 103 Chunky and Digital; 104
    // Furniture, given Wool in its bottom right corner and Sale; 105 Knitwear, hiding Wool; 106 Digital, given Wool;
    // 108 Archive and Furniture.
    foreach ([
        'CREATE TABLE `x_alfa_labels` (`id` INTEGER PRIMARY KEY, `state` INTEGER, `publish_up` TEXT, `publish_down` TEXT, `bg` TEXT, `color` TEXT,'
        . ' `class` TEXT, `list_slot` TEXT, `item_slot` TEXT, `corner` TEXT, `filterable` INTEGER, `with_subcategories` INTEGER, `ordering` INTEGER)',
        'CREATE TABLE `x_alfa_labels_en_gb` (`id_label` INTEGER, `name` TEXT)',
        'CREATE TABLE `x_alfa_labels_el_gr` (`id_label` INTEGER, `name` TEXT)',
        'CREATE TABLE `x_alfa_label_categories` (`label_id` INTEGER, `category_id` INTEGER, PRIMARY KEY (`label_id`, `category_id`))',
        'CREATE TABLE `x_alfa_label_excluded_categories` (`label_id` INTEGER, `category_id` INTEGER, PRIMARY KEY (`label_id`, `category_id`))',
        'CREATE TABLE `x_alfa_item_labels` (`item_id` INTEGER, `label_id` INTEGER, `corner` TEXT, `list_slot` TEXT, `item_slot` TEXT,'
        . ' `hidden` INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (`item_id`, `label_id`))',
        'CREATE TABLE `x_alfa_items` (`id` INTEGER PRIMARY KEY, `state` INTEGER)',
        'CREATE TABLE `x_alfa_items_categories` (`item_id` INTEGER, `category_id` INTEGER)',
        'CREATE TABLE `x_alfa_categories` (`id` INTEGER PRIMARY KEY, `state` INTEGER)',
        "INSERT INTO `x_alfa_labels` VALUES (1, 1, NULL, NULL, '', '', '', 'image', 'image', 'top-left', 1, 1, 1),"
        . " (2, 1, NULL, NULL, '', '', '', 'image', 'image', 'top-left', 1, 0, 2), (3, 1, NULL, NULL, '', '', '', 'image', 'image', 'top-left', 1, 1, 3),"
        . " (4, 1, NULL, NULL, '', '', '', 'image', 'image', 'top-left', 1, 1, 4)",
        "INSERT INTO `x_alfa_labels_en_gb` VALUES (1, 'Wool'), (2, 'Clothes only'), (3, 'Sale'), (4, 'Archived goods')",
        "INSERT INTO `x_alfa_labels_el_gr` VALUES (1, 'Μαλλί'), (3, 'Προσφορά')",
        'INSERT INTO `x_alfa_label_categories` VALUES (1, 3), (2, 3), (4, 40)',
        'INSERT INTO `x_alfa_label_excluded_categories` VALUES (1, 20)',
        'INSERT INTO `x_alfa_categories` VALUES (3, 1), (7, 1), (8, 1), (20, 1), (21, 1), (30, 1), (40, 0)',
        'INSERT INTO `x_alfa_items` VALUES (101, 1), (102, 1), (103, 1), (104, 1), (105, 1), (106, 1), (108, 1)',
        'INSERT INTO `x_alfa_items_categories` VALUES (101, 3), (102, 7), (103, 8), (103, 21), (104, 30), (105, 7), (106, 21), (108, 40), (108, 30)',
        "INSERT INTO `x_alfa_item_labels` (`item_id`, `label_id`, `corner`, `hidden`) VALUES (101, 2, NULL, 0), (104, 1, 'bottom-right', 0),"
        . ' (104, 3, NULL, 0), (105, 1, NULL, 1), (106, 1, NULL, 0)',
    ] as $statement) {
        $lite->setQuery($statement)->execute();
    }

    $products = [101, 102, 103, 104, 105, 106, 108];
    // A product's categories as the storefront holds them: those the visitor sees (published), as the list's row has
    // them (category_ids) and as the product page does (categories, by id).
    $visible = static function (int $id) use ($lite): array {
        return array_map('intval', $lite->setQuery('SELECT `ic`.`category_id` FROM `x_alfa_items_categories` AS `ic` INNER JOIN `x_alfa_categories` AS `c`'
            . ' ON `c`.`id` = `ic`.`category_id` WHERE `c`.`state` = 1 AND `ic`.`item_id` = ' . $id . ' ORDER BY `ic`.`category_id`')->loadColumn() ?: []);
    };
    $row = static fn (int $id): object => (object) ['id' => $id, 'new_label' => '0', 'label_settings' => null, 'category_ids' => implode(',', $visible($id))];
    $page = static fn (int $id): object => (object) ['id' => $id, 'new_label' => '0', 'label_settings' => null, 'categories' => array_fill_keys($visible($id), [])];
    $keys = static fn (array $labels): array => array_map(static fn (Label $label): string => $label->key . ($label->corner->value !== 'top-left' ? '@' . $label->corner->value : ''), $labels);
    $carried = static fn (object $item): mixed => $try(static fn (): array => $keys(Labels::carried(item: $item)));
    $fresh = static function () use ($seedTree): void {
        Labels::forget();
        $seedTree();
    };

    // ── LC1 ─────────────────────────────────────────────────────────────────
    echo "LC1 one base\n";
    $gone = array_values(array_filter(
        ['reaches', 'refusalOf', 'lineage', 'reachSql', 'storedReach', 'storedReaches', 'links', 'parents', 'children', 'withAncestors', 'withDescendants'],
        static fn (string $method): bool => method_exists(PageSectionRecords::class, $method),
    ));
    $check('[LC1] ★ the sections\' records keep none of the scope\'s functions and no tree of their own: the shared scope has them', [
        $gone,
        property_exists(PageSectionRecords::class, 'parents'),
        array_values(array_filter(['reaches', 'refusalOf', 'reachSql', 'productsSql', 'stored', 'storedOne', 'links', 'lineage'], static fn (string $method): bool => !method_exists(CategoryScope::class, $method))),
    ], [[], false, []]);
    $check('[LC1] ★ one service, two kinds: the sections\' tables and the labels\' new ones, each with the product\'s own row that turns it off', $try(static fn (): array => [
        [CategoryScope::sections()->table, CategoryScope::sections()->categories, CategoryScope::sections()->excluded, CategoryScope::sections()->productRows, CategoryScope::sections()->hidden],
        [CategoryScope::labels()->table, CategoryScope::labels()->categories, CategoryScope::labels()->excluded, CategoryScope::labels()->productRows, CategoryScope::labels()->hidden],
    ]), [
        ['#__alfa_page_sections', '#__alfa_page_section_categories', '#__alfa_page_section_excluded_categories', '#__alfa_item_sections', 'hidden'],
        ['#__alfa_labels', '#__alfa_label_categories', '#__alfa_label_excluded_categories', '#__alfa_item_labels', 'hidden'],
    ]);
    $none = ['categories' => [], 'with_subcategories' => true, 'excluded' => []];
    $check('[LC1] ★ a section that names no category reaches every product, a label none: it shows only where it is given', $try(static fn (): array => [
        CategoryScope::sections()->reaches(record: $none, categoryIds: [30]),
        CategoryScope::labels()->reaches(record: $none, categoryIds: [30]),
        CategoryScope::labels()->reachSql(db: $lite, id: 3, categories: [], withSubcategories: true, excluded: [], itemId: '`a`.`id`'),
    ]), [true, false, '1 = 0']);

    // ── LC2 ─────────────────────────────────────────────────────────────────
    echo "LC2 a label's categories\n";
    $wool = ['categories' => [3], 'with_subcategories' => true, 'excluded' => [20]];
    $clothesOnly = ['categories' => [3], 'with_subcategories' => false, 'excluded' => []];
    $reaches = static fn (array $label, array $categories): bool => CategoryScope::labels()->reaches(record: $label, categoryIds: $categories);
    $check('[LC2] ★ with the subcategories Clothes reaches Clothes, Knitwear and Chunky; without them only Clothes itself; never Furniture', $try(static fn (): array => [
        [$reaches($wool, [3]), $reaches($wool, [7]), $reaches($wool, [8]), $reaches($wool, [30])],
        [$reaches($clothesOnly, [3]), $reaches($clothesOnly, [7]), $reaches($clothesOnly, [8])],
    ]), [[true, true, true, false], [true, false, false]]);
    $check('[LC2] ★ Except in wins: a product of Chunky and of Gift cards > Digital is kept out, whatever its other categories', $try(static fn (): array => [
        $reaches($wool, [8, 21]),
        $reaches($wool, [21]),
        CategoryScope::labels()->refusalOf(record: $wool, categoryIds: [8, 21]),
    ]), [false, false, ['excluded' => [20], 'named' => []]]);

    // ── LC3 ─────────────────────────────────────────────────────────────────
    echo "LC3 the storefront's cards and product page\n";
    $fresh();
    Labels::warm(itemIds: $products);
    $shown = [];

    foreach ($products as $id) {
        $shown[$id] = $carried($row($id));
    }

    $check('[LC3] ★ the products of the label\'s categories show it: Wool on Clothes and Knitwear, Clothes only on Clothes alone', [$shown[101], $shown[102]], [['1', '2'], ['1']]);
    $check('[LC3] ★ Except in keeps Wool off the product of Chunky and Digital', $shown[103], []);
    $check('[LC3] ★ a product given Wool one by one shows it in its own corner outside its categories, and in an excluded one; Sale, with no category, shows only where it is given', [$shown[104], $shown[106]], [['1@bottom-right', '3'], ['1']]);
    $check('[LC3] ★ the product\'s own hide turns Wool off on it alone: the other product of Knitwear keeps it', [$shown[105], $shown[102]], [[], ['1']]);
    $check('[LC3] a category the visitor does not see reaches nothing on the storefront: Archived goods is not on the product of Archive and Furniture', $shown[108], []);
    $fresh();
    $byPage = [];

    foreach ($products as $id) {
        $byPage[$id] = $carried($page($id));
    }

    $check('[LC3] ★ the product page, its categories by id, shows each product the labels its card shows', $byPage, $shown);

    // ── LC4 ─────────────────────────────────────────────────────────────────
    echo "LC4 no query per product\n";

    foreach (range(200, 239) as $id) {
        $lite->setQuery('INSERT INTO `x_alfa_items` VALUES (' . $id . ', 1)')->execute();
        $lite->setQuery('INSERT INTO `x_alfa_items_categories` VALUES (' . $id . ', ' . ($id % 2 === 0 ? 7 : 30) . ')')->execute();
    }

    $counted = static function (array $ids) use ($lite, $fresh, $row, $keys): array {
        $fresh();
        $rows = array_map($row, $ids);
        $monitor = new DebugMonitor();
        $lite->setMonitor($monitor);

        try {
            Labels::warm(itemIds: $ids);
            $labels = array_map(static fn (object $item): array => $keys(Labels::carried(item: $item)), $rows);
        } finally {
            $lite->setMonitor(null);
        }

        return [\count($monitor->getLogs()), \count(array_filter($monitor->getLogs(), static fn (string $sql): bool => str_contains($sql, 'alfa_item_labels'))), $labels];
    };
    $three = $try(static fn (): array => $counted([101, 102, 105]));
    $forty = $try(static fn (): array => $counted(range(200, 239)));
    $check('[LC4] ★ a page of 3 and a page of 40 send the same statements: the page\'s rows in one, the labels and their categories once', [
        $three[0] ?? $three, $forty[0] ?? $forty, $three[1] ?? null, $forty[1] ?? null,
    ], [4, 4, 1, 1]);
    $check('[LC4] the 40 show what their categories give them: Wool on Knitwear, nothing on Furniture', [
        \count(array_filter($forty[2] ?? [], static fn (array $labels): bool => $labels === ['1'])),
        \count(array_filter($forty[2] ?? [], static fn (array $labels): bool => $labels === [])),
    ], [20, 20]);

    // ── LC5 ─────────────────────────────────────────────────────────────────
    echo "LC5 the labels filter and its counts\n";
    $fresh();
    $within = (string) $lite->getQuery(true)->select($lite->quoteName('vc.id'))->from($lite->quoteName('#__alfa_categories', 'vc'))->where($lite->quoteName('vc.state') . ' = 1');
    $filtered = static function (array $labelIds, ?string $within, array $scopes) use ($lite, $products): array {
        return array_map('intval', $lite->setQuery(
            'SELECT `a`.`id` FROM `#__alfa_items` AS `a` WHERE `a`.`id` IN (' . implode(',', $products) . ') AND '
            . ItemLabels::carriesSql(db: $lite, labelIds: $labelIds, scopes: $scopes, itemId: '`a`.`id`', within: $within) . ' ORDER BY `a`.`id`',
        )->loadColumn() ?: []);
    };
    $storefront = $try(static fn (): array => [
        1 => $filtered([1], $within, Labels::scopes()),
        2 => $filtered([2], $within, Labels::scopes()),
        3 => $filtered([3], $within, Labels::scopes()),
        4 => $filtered([4], $within, Labels::scopes()),
        '1 or 3' => $filtered([1, 3], $within, Labels::scopes()),
    ]);
    $check('[LC5] ★ the storefront\'s filter by each label finds the products it shows on: given, or by its categories, never the one that hides it', $storefront, [
        1 => [101, 102, 104, 106], 2 => [101], 3 => [104], 4 => [], '1 or 3' => [101, 102, 104, 106],
    ]);
    $cards = [];

    foreach ([1, 2, 3, 4] as $labelId) {
        $cards[$labelId] = array_values(array_filter($products, static fn (int $id): bool => \in_array((string) $labelId, array_map(static fn (string $key): string => explode('@', $key)[0], (array) $shown[$id]), true)));
    }

    $check('[LC5] ★ the filter and the cards agree, label by label', \is_array($storefront) ? array_intersect_key($storefront, $cards) : $storefront, $cards);
    $counts = $try(static fn (): array => array_map('intval', $lite->setQuery(
        'SELECT `lf`.`label_id`, COUNT(DISTINCT `a`.`id`) AS `cnt` FROM `#__alfa_items` AS `a` INNER JOIN ('
        . ItemLabels::pairsSql(db: $lite, labelIds: [1, 2, 3, 4], scopes: Labels::scopes(), within: $within)
        . ') AS `lf` ON `lf`.`item_id` = `a`.`id` WHERE `a`.`id` IN (' . implode(',', $products) . ') GROUP BY `lf`.`label_id` ORDER BY `lf`.`label_id`',
    )->loadAssocList('label_id', 'cnt') ?: []));
    $check('[LC5] ★ the filters\' counts: each product once per label, Clothes only counted once on the product given it and reached by it', $counts, [1 => 4, 2 => 1, 3 => 1]);
    $siteModel = $read('site/src/Model/ItemsModel.php');
    $check('[LC5] the storefront list asks both, with the categories the visitor sees', [
        str_contains($siteModel, 'ItemLabels::carriesSql(') && str_contains($siteModel, 'ItemLabels::pairsSql('),
        substr_count($siteModel, 'within:   (string) $this->visibleCategories()') + substr_count($siteModel, 'within: (string) $this->visibleCategories()'),
        str_contains($siteModel, "'#__alfa_item_labels', 'lf'"),
    ], [true, 2, false]);

    // ── LC6 ─────────────────────────────────────────────────────────────────
    echo "LC6 the Reach, its count and the Labels list's count\n";
    $fresh();
    $reach = static function (int $labelId) use ($lite, $products): array {
        $scopes = array_filter(CategoryScope::labels()->stored(db: $lite, ids: [$labelId]), static fn (array $scope): bool => $scope['categories'] !== []);

        return array_map('intval', $lite->setQuery(
            'SELECT `a`.`id` FROM `#__alfa_items` AS `a` WHERE `a`.`state` = 1 AND `a`.`id` IN (' . implode(',', $products) . ') AND '
            . ItemLabels::carriesSql(db: $lite, labelIds: [$labelId], scopes: $scopes, itemId: '`a`.`id`') . ' ORDER BY `a`.`id`',
        )->loadColumn() ?: []);
    };
    $every = static fn (int $id): array => array_map('intval', $lite->setQuery('SELECT `category_id` FROM `x_alfa_items_categories` WHERE `item_id` = ' . $id)->loadColumn() ?: []);
    $monitor = new DebugMonitor();
    $lite->setMonitor($monitor);
    $chips = $try(static fn (): array => ItemLabels::chips(
        db: $lite,
        settings: array_fill_keys($products, null),
        now: '2026-12-14 12:00:00',
        categories: array_combine($products, array_map($every, $products)),
    ));
    $lite->setMonitor(null);
    $chipNames = \is_array($chips) ? array_map(static fn (array $list): array => array_column($list, 'name'), $chips) : $chips;
    $byChips = [];

    foreach (['Wool' => 1, 'Clothes only' => 2, 'Sale' => 3, 'Archived goods' => 4] as $name => $labelId) {
        $byChips[$labelId] = array_values(array_filter($products, static fn (int $id): bool => \is_array($chipNames) && \in_array($name, $chipNames[$id] ?? [], true)));
    }

    $check('[LC6] ★ a label\'s Reach lists exactly the products whose chips show it, every category of the product counted: Archived goods on the product of Archive', $try(static fn (): array => [
        1 => $reach(1), 2 => $reach(2), 3 => $reach(3), 4 => $reach(4),
    ]), $byChips);
    $check('[LC6] ★ the chips of the page in one read of its rows', \count(array_filter($monitor->getLogs(), static fn (string $sql): bool => str_contains($sql, 'alfa_item_labels'))), 1);
    $listModel = $read('administrator/src/Model/LabelsModel.php');
    $itemsModel = $read('administrator/src/Model/ItemsModel.php');
    $check('[LC6] the Reach is the products list\'s filter by the label, and the Labels list counts by the same pairs, unpublished products too', [
        str_contains($itemsModel, 'ItemLabels::carriesSql(') && str_contains($itemsModel, 'CategoryScope::labels()->stored('),
        str_contains($listModel, 'ItemLabels::pairsSql(') && str_contains($listModel, "' IN (0, 1)'"),
        str_contains($listModel, "'#__alfa_item_labels', 'il'"),
    ], [true, true, false]);

    // ── LC7 ─────────────────────────────────────────────────────────────────
    echo "LC7 REST\n";
    require_once $path('api/src/View/Labels/JsonapiView.php');
    $labelView = $try(static fn (): object => (new \ReflectionClass(\Alfa\Component\Alfa\Api\View\Labels\JsonApiView::class))->newInstanceWithoutConstructor());
    $fields = $try(static fn (): array => array_intersect_key((new \ReflectionClass(\Alfa\Component\Alfa\Api\View\Labels\JsonApiView::class))->getDefaultProperties(), ['fieldsToRenderItem' => 1, 'fieldsToRenderList' => 1]));
    $three = ['categories', 'with_subcategories', 'excluded_categories'];
    $check('[LC7] ★ a label\'s item and list state its categories, whether they reach their subcategories, and those it is not shown in', \is_array($fields) ? [
        array_values(array_intersect($fields['fieldsToRenderItem'], $three)),
        array_values(array_intersect($fields['fieldsToRenderList'], $three)),
    ] : $fields, [$three, $three]);
    $answered = $try(static fn (): array => (array) (new \ReflectionMethod($labelView, 'prepareItem'))->invoke($labelView, (object) [
        'id' => 1, 'categories' => [['id' => 3, 'name' => 'Clothes']], 'with_subcategories' => '1', 'excluded_categories' => [20],
    ]));
    $check('[LC7] ★ answered as a section\'s: the ids, from the list\'s named rows and the record\'s ids alike, and 1 or 0', $answered, [
        'id' => 1, 'categories' => [3], 'with_subcategories' => 1, 'excluded_categories' => [20],
    ]);
    $kept = $try(static function (): array {
        $controller = (new \ReflectionClass(\Alfa\Component\Alfa\Api\Controller\LabelsController::class))->newInstanceWithoutConstructor();

        return (new \ReflectionMethod($controller, 'preserveOnPatch'))->invoke($controller);
    });
    $check('[LC7] ★ a PATCH that leaves a list of categories out keeps it, as a section\'s', $kept, ['categories', 'excluded_categories']);
    $stored = ItemLabels::formValue(rows: [2 => ['corner' => null, 'list_slot' => null, 'item_slot' => null]], hidden: [1]);
    $folded = static fn (array $data): array => ItemLabels::fromWire(data: $data, body: $data)['labels'];
    $check('[LC7] ★ a product\'s write: hidden_labels folded in; a label sent in both lists is given one by one; labels alone keep the hidden ones a PATCH lays back', $try(static fn (): array => [
        ItemLabels::hiddenPosted(labels: $folded(['labels' => [2], 'hidden_labels' => [1]])),
        ItemLabels::hiddenPosted(labels: $folded(['labels' => [1, 2], 'hidden_labels' => [1]])),
        array_keys(ItemLabels::posted(labels: $folded(['labels' => [1, 2], 'hidden_labels' => [1]]))),
        ItemLabels::hiddenPosted(labels: $folded(['labels' => [2], ItemLabels::HIDDEN_FIELD => [1]])),
        ItemLabels::hiddenPosted(labels: $folded(['labels' => $stored, 'hidden_labels' => []])),
        ItemLabels::hiddenPosted(labels: [2, 3]),
        \in_array(ItemLabels::HIDDEN_FIELD, (array) (new \ReflectionClassConstant(ItemWriteService::class, 'KEPT_WHEN_ABSENT'))->getValue(), true),
    ]), [[1], [], [1, 2], [1], [], null, true]);
    require_once $path('api/src/View/Items/JsonapiView.php');
    $itemFields = $try(static fn (): array => (new \ReflectionClass(\Alfa\Component\Alfa\Api\View\Items\JsonApiView::class))->getDefaultProperties()['fieldsToRenderItem']);
    $check('[LC7] the product\'s REST item states hidden_labels; the storefront\'s REST states the labels its card and page show (Labels::forWire() of carried())', [
        \is_array($itemFields) && \in_array('hidden_labels', $itemFields, true),
        str_contains($read('api/src/Model/SanitisesCatalogPayload.php'), 'Labels::forWire('),
    ], [true, true]);

    // ── LC8 ─────────────────────────────────────────────────────────────────
    echo "LC8 the product's save and the batch\n";
    $rowsOf = static fn (int $id): array => array_map(
        static fn (array $one): string => $one['label_id'] . ($one['hidden'] ? ' hidden' : '') . ($one['corner'] !== null ? ' ' . $one['corner'] : ''),
        $lite->setQuery('SELECT `label_id`, `hidden`, `corner` FROM `x_alfa_item_labels` WHERE `item_id` = ' . $id . ' ORDER BY `label_id`')->loadAssocList() ?: [],
    );
    $given = static fn (array $ids): array => array_fill_keys($ids, ['corner' => null, 'list_slot' => null, 'item_slot' => null]);
    $saves = $try(static function () use ($lite, $rowsOf, $given): array {
        $out = [];
        ItemLabels::replace(db: $lite, itemId: 107, rows: $given([3]), hidden: [1, 2]);
        $out[] = $rowsOf(107);
        ItemLabels::replace(db: $lite, itemId: 107, rows: $given([1, 3]), hidden: [1, 2]);
        $out[] = $rowsOf(107);
        ItemLabels::replace(db: $lite, itemId: 107, rows: $given([3]), hidden: null);
        $out[] = $rowsOf(107);
        ItemLabels::replace(db: $lite, itemId: 107, rows: $given([3]), hidden: [2]);
        $out[] = $rowsOf(107);
        ItemLabels::replace(db: $lite, itemId: 107, rows: [], hidden: []);
        $out[] = $rowsOf(107);

        return $out;
    });
    $check('[LC8] ★ the save writes the given and the hidden; one given is never hidden; nothing said of the hidden keeps them; an empty save empties both', $saves, [
        ['1 hidden', '2 hidden', '3'],
        ['1', '2 hidden', '3'],
        ['2 hidden', '3'],
        ['2 hidden', '3'],
        [],
    ]);
    $batch = $try(static function () use ($lite, $rowsOf, $given): array {
        ItemLabels::replace(db: $lite, itemId: 107, rows: $given([3]), hidden: [1, 2]);
        ItemLabels::place(db: $lite, itemIds: [107], labelIds: [1, 3], corner: 'bottom-left', listSlot: null, itemSlot: null);
        $placed = $rowsOf(107);
        ItemLabels::add(db: $lite, itemIds: [107], rows: $given([1]));
        $added = $rowsOf(107);
        ItemLabels::remove(db: $lite, itemIds: [107], labelIds: [1, 2, 3]);

        return [$placed, $added, $rowsOf(107)];
    });
    $check('[LC8] ★ the batch places only the labels given, gives a hidden one, and takes off only the labels given one by one', $batch, [
        ['1 hidden', '2 hidden', '3 bottom-left'],
        ['1', '2 hidden', '3 bottom-left'],
        ['2 hidden'],
    ]);

    // ── LC9 ─────────────────────────────────────────────────────────────────
    echo "LC9 two languages\n";
    $named = static function (string $language) use ($fresh, $row): mixed {
        MultilingualHelper::$current = $language;
        $fresh();

        try {
            $out = [];

            foreach ([101, 102, 104] as $id) {
                $out[$id] = array_map(static fn (Label $label): string => $label->name, Labels::carried(item: $row($id)));
            }

            return $out;
        } catch (\Throwable $e) {
            return 'threw ' . $e::class . ': ' . $e->getMessage();
        } finally {
            MultilingualHelper::$current = 'en-GB';
        }
    };
    $check('[LC9] ★ in English and in Greek the same products show the labels by their categories, named in the request\'s language, a missing Greek name in English', [
        $named('en-GB'), $named('el-GR'),
    ], [
        [101 => ['Wool', 'Clothes only'], 102 => ['Wool'], 104 => ['Wool', 'Sale']],
        [101 => ['Μαλλί', 'Clothes only'], 102 => ['Μαλλί'], 104 => ['Μαλλί', 'Προσφορά']],
    ]);

    // ── LC10 ────────────────────────────────────────────────────────────────
    echo "LC10 the update from a site without the tables\n";
    $install = $read('administrator/sql/install.mysql.utf8.sql');
    $update = $read('administrator/sql/updates/mysql/3.0.0.sql');
    $create = static fn (string $sql, string $table): string => preg_match('/CREATE TABLE IF NOT EXISTS `' . preg_quote($table, '/') . '` \(.*?\) ENGINE=[^\n]*;[ \t]*$/ms', $sql, $found) === 1 ? $found[0] : '';
    $tables = ['#__alfa_label_categories', '#__alfa_label_excluded_categories'];

    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $path('script.php');
    }

    $constant = static fn (string $name): array => (new \ReflectionClassConstant('com_alfaInstallerScript', $name))->getValue();
    $columns = [['#__alfa_labels', 'with_subcategories', 'filterable'], ['#__alfa_item_labels', 'hidden', 'item_slot']];
    $stated = $try(static function () use ($install, $update, $create, $tables, $constant, $columns): array {
        $out = [];

        foreach ($tables as $table) {
            $out[$table] = [$create($install, $table) !== '', $create($install, $table) === $create($update, $table), \in_array($table, $constant('NEW_TABLES'), true)];
        }

        foreach ($columns as [$table, $column, $after]) {
            [$definition, $follows] = $constant('NEW_COLUMNS')[$table][$column] ?? ['', ''];
            $out[$column] = [
                $follows === $after,
                $definition !== '' && preg_match('/\n  `' . preg_quote($after, '/') . '` [^\n]*\n  `' . $column . '` ' . preg_quote($definition, '/') . ',\n/', $create($install, $table)) === 1,
                $definition !== '' && substr_count($update, 'ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition . ' AFTER `' . $after . '` /** CAN FAIL **/;') === 1,
                $definition !== '' && preg_match('/\n  `' . preg_quote($after, '/') . '` [^\n]*\n  `' . $column . '` ' . preg_quote($definition, '/') . ',\n/', $create($update, $table)) === 1,
            ];
        }

        return $out;
    });
    $check('[LC10] ★ the install SQL and 3.0.0.sql make the two tables alike, NEW_TABLES lists them; the two columns stand alike in the install SQL, 3.0.0.sql\'s CREATE and ALTER and NEW_COLUMNS, after the columns they follow', $stated, [
        '#__alfa_label_categories' => [true, true, true], '#__alfa_label_excluded_categories' => [true, true, true],
        'with_subcategories' => [true, true, true, true], 'hidden' => [true, true, true, true],
    ]);
    $installer = new LabelCategoriesInstallerDatabase();
    $container->share('DatabaseDriver', $installer);
    $ran = $try(static function () use ($installer, $constant, $tables, $create, $install): array {
        $script = (new \ReflectionClass('com_alfaInstallerScript'))->newInstanceWithoutConstructor();
        // A site of an earlier build of this version: every new table but the labels' two, the labels' tables of that
        // build's shape.
        $installer->tables = array_map(static fn (string $table): string => str_replace('#__', 'x_', $table), array_diff($constant('NEW_TABLES'), $tables));
        $installer->columns = [
            'x_alfa_labels' => ['id', 'bg', 'color', 'class', 'list_slot', 'item_slot', 'corner', 'filterable', 'state', 'publish_up', 'publish_down', 'checked_out',
                'checked_out_time', 'created_by', 'modified', 'modified_by', 'ordering'],
            'x_alfa_item_labels' => ['item_id', 'label_id', 'corner', 'list_slot', 'item_slot'],
        ];
        (new \ReflectionMethod($script, 'createMissingTables'))->invoke($script);
        (new \ReflectionMethod($script, 'addMissingColumns'))->invoke($script);
        [$labelsDefinition] = $constant('NEW_COLUMNS')['#__alfa_labels']['with_subcategories'];
        [$hiddenDefinition] = $constant('NEW_COLUMNS')['#__alfa_item_labels']['hidden'];

        return [
            $installer->changed[0] ?? '', $installer->changed[1] ?? '',
            \array_slice($installer->changed, 2),
            [$create($install, $tables[0]), $create($install, $tables[1])],
            ['ALTER TABLE `x_alfa_item_labels` ADD COLUMN `hidden` ' . $hiddenDefinition . ' AFTER `item_slot`', 'ALTER TABLE `x_alfa_labels` ADD COLUMN `with_subcategories` ' . $labelsDefinition . ' AFTER `filterable`'],
        ];
    });
    $container->share('DatabaseDriver', $lite);
    $check('[LC10] ★ on a site without them the installer creates both tables from the install SQL, and adds both columns after the columns they follow, nothing else', \is_array($ran) ? [
        [$ran[0], $ran[1]] === $ran[3],
        $ran[2] === $ran[4] || $ran[2] === array_reverse($ran[4]),
    ] : $ran, [true, true]);

    // ── LC11 ────────────────────────────────────────────────────────────────
    echo "LC11 the screens\n";
    $form = static fn (string $file): \SimpleXMLElement => simplexml_load_string($read($file)) ?: new \SimpleXMLElement('<form/>');
    $attributes = static function (\SimpleXMLElement $xml, string $name): array {
        $field = $xml->xpath('//field[@name="' . $name . '"]')[0] ?? null;

        if ($field === null) {
            return [];
        }

        $out = [];

        foreach ($field->attributes() as $key => $value) {
            if (!\in_array($key, ['label', 'description', 'showon'], true)) {
                $out[$key] = (string) $value;
            }
        }

        $out['options'] = array_map(static fn (\SimpleXMLElement $option): string => (string) $option['value'] . '=' . $option, $field->xpath('option') ?: []);

        return $out;
    };
    $label = $form('administrator/forms/label.xml');
    $section = $form('administrator/forms/pagesection.xml');
    $check('[LC11] ★ the Label form holds the sections\' three fields, of the same types, layouts and choices', array_map(
        static fn (string $name): bool => $attributes($label, $name) !== [] && $attributes($label, $name) === $attributes($section, $name),
        ['categories', 'with_subcategories', 'excluded_categories'],
    ), [true, true, true]);
    $check('[LC11] with no category the label shows only where given, so its subcategories and Except in are shown once a category is chosen', [
        (string) ($label->xpath('//field[@name="with_subcategories"]')[0]['showon'] ?? ''),
        (string) ($label->xpath('//field[@name="excluded_categories"]')[0]['showon'] ?? ''),
    ], ['categories!:', 'categories!:']);
    $edit = $read('administrator/tmpl/label/edit.php');
    $products = strpos($edit, "COM_ALFA_LABEL_FS_PRODUCTS");
    $check('[LC11] ★ the edit screen draws them under By category, after where the label shows, beside the publishing column', [
        $products !== false && $products > (int) strpos($edit, "renderField('record_note')"),
        $products !== false && strpos($edit, "renderField('categories')") > $products && strpos($edit, "renderField('excluded_categories')") > strpos($edit, "renderField('with_subcategories')"),
        $products !== false && $products < (int) strpos($edit, '<div class="col-lg-3">'),
    ], [true, true, true]);
    $english = (array) parse_ini_string($read('administrator/languages/en-GB/com_alfa.ini'));
    $keysOf = ['COM_ALFA_FORM_LBL_LABEL_CATEGORIES', 'COM_ALFA_FORM_DESC_LABEL_CATEGORIES', 'COM_ALFA_FORM_LBL_LABEL_WITH_SUBCATEGORIES',
        'COM_ALFA_FORM_DESC_LABEL_WITH_SUBCATEGORIES', 'COM_ALFA_FORM_LBL_LABEL_EXCLUDED_CATEGORIES', 'COM_ALFA_FORM_DESC_LABEL_EXCLUDED_CATEGORIES',
        'COM_ALFA_LABEL_FS_PRODUCTS', 'COM_ALFA_ITEM_LABELS_BY_CATEGORIES', 'COM_ALFA_ITEM_LABELS_NOT_BY_CATEGORIES', 'COM_ALFA_ITEM_LABELS_HIDE'];
    $words = array_map(static fn (string $key): string => (string) ($english[$key] ?? ''), $keysOf);
    $check('[LC11] ★ the words are in the administrator\'s file, plain: no dash, no ano teleia, no example; the sections\' field names', [
        \count(array_filter($words, static fn (string $text): bool => $text !== '')),
        array_values(array_filter($words, static fn (string $text): bool => preg_match('/\x{2014}|\x{2013}|--|\x{0387}|e\.g\.|for example|such as/iu', $text) === 1)),
        [$english['COM_ALFA_FORM_LBL_LABEL_CATEGORIES'] ?? '', $english['COM_ALFA_FORM_LBL_LABEL_WITH_SUBCATEGORIES'] ?? '', $english['COM_ALFA_FORM_LBL_LABEL_EXCLUDED_CATEGORIES'] ?? ''],
    ], [10, [], [
        $english['COM_ALFA_FORM_LBL_PAGESECTION_CATEGORIES'] ?? '-', $english['COM_ALFA_FORM_LBL_PAGESECTION_WITH_SUBCATEGORIES'] ?? '-', $english['COM_ALFA_FORM_LBL_PAGESECTION_EXCLUDED_CATEGORIES'] ?? '-',
    ]]);

    // The product's Labels tab, as its layout draws three rows: Wool reaching it, Clothes only not, Sale without
    // categories; Wool hidden on it.
    $drawTab = static fn (array $strings): mixed => $try(static function () use ($path, $strings): string {
        \Joomla\CMS\Language\Text::$strings = $strings;
        $displayData = [
            'name' => 'jform[labels]', 'id' => 'jform_labels',
            'rows' => [
                ['id' => 1, 'name' => 'Wool', 'bg' => '', 'color' => '', 'card' => 'image', 'page' => 'image', 'corner' => 'top-left', 'mark' => '', 'reached' => true],
                ['id' => 2, 'name' => 'Clothes only', 'bg' => '', 'color' => '', 'card' => 'image', 'page' => 'image', 'corner' => 'top-left', 'mark' => '', 'reached' => false],
                ['id' => 3, 'name' => 'Sale', 'bg' => '', 'color' => '', 'card' => 'image', 'page' => 'image', 'corner' => 'top-left', 'mark' => '', 'reached' => null],
            ],
            'slots' => ['image' => 'Image'], 'cardSlots' => ['image' => 'Image'], 'corners' => ['top-left' => 'Top left'],
            'value' => [1 => ['on' => 0, 'hidden' => 1, 'corner' => '', 'list_slot' => '', 'item_slot' => '']],
        ];
        ob_start();

        try {
            include $path('administrator/layouts/form/field/itemlabels.php');
        } finally {
            \Joomla\CMS\Language\Text::$strings = [];
        }

        return (string) ob_get_clean();
    });
    $tab = $drawTab([]);
    $tab = \is_string($tab) ? $tab : '';
    // The same rows in the administrator's words, for the browser.
    $worded = $drawTab($english);
    $worded = \is_string($worded) ? $worded : '';
    $rowsHtml = array_pad(preg_split('~<tr>~', $tab) ?: [], 5, '');
    $check('[LC11] ★ the Labels tab says whether a label\'s categories reach the product and offers Hide on this product, checked as stored; none for a label without categories', [
        str_contains($rowsHtml[2], 'COM_ALFA_ITEM_LABELS_BY_CATEGORIES') && str_contains($rowsHtml[2], 'name="jform[labels][1][hidden]" value="1" checked'),
        str_contains($rowsHtml[3], 'COM_ALFA_ITEM_LABELS_NOT_BY_CATEGORIES') && str_contains($rowsHtml[3], 'name="jform[labels][2][hidden]" value="1">'),
        str_contains($rowsHtml[4], '[hidden]') || str_contains($rowsHtml[4], 'BY_CATEGORIES'),
    ], [true, true, false]);
    $adminCss = $read('media/css/admin/admin.css');
    $check('[LC11] the stylesheet hides the switch while the tick is on: a label given one by one always shows', str_contains($adminCss, ":where(.alfa-app) .product-labels tr:has(.label-on:checked) .label-hide {\n    display: none;\n}"), true);

    $atum = $docroot . '/media/templates/administrator/atum/css/template.css';
    $chrome = HeadlessChrome::binary();

    if ($chrome === '' || !is_file($atum) || $worded === '') {
        $unmeasured[] = '[LC11] in the browser';
    } else {
        $sheet = static fn (string $file): string => '<link rel="stylesheet" href="file://' . htmlspecialchars((string) realpath($file), ENT_QUOTES) . '">';
        $drawnTab = static fn (string $scheme, bool $ticked): string => '<!DOCTYPE html><html data-bs-theme="' . $scheme . '"><head><meta charset="utf-8">'
            . $sheet($atum) . $sheet($path('media/css/admin/admin.css')) . '</head><body><div class="alfa-app" style="width:1000px">'
            . ($ticked ? str_replace('name="jform[labels][1][on]" value="1"', 'name="jform[labels][1][on]" value="1" checked', $worded) : $worded)
            . '</div><pre id="tab"></pre><script>'
            . "const table = document.querySelector('.product-labels'), cell = table.querySelector('tr:nth-child(1) td:nth-child(2)');"
            . "const hide = cell.querySelector('.label-hide'), words = cell.querySelector('.small'), text = hide.querySelector('label');"
            . "const shown = (node) => getComputedStyle(node).display !== 'none' && node.getBoundingClientRect().width > 0;"
            . "const ink = getComputedStyle(text).color, ground = getComputedStyle(document.body).backgroundColor;"
            . "document.getElementById('tab').textContent = JSON.stringify([shown(words), shown(hide), ink !== ground, table.scrollWidth <= table.parentElement.clientWidth + 1]);"
            . '</script></body></html>';
        $inChrome = static function (string $html): mixed {
            $dom = (string) HeadlessChrome::dom($html, 1100);

            return preg_match('~<pre id="tab">(.*?)</pre>~s', $dom, $found) === 1 ? json_decode(html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5), true) : null;
        };
        $check('[LC11] ★ in Chrome, Atum light and dark: the row shows its words and its switch, readable, within the table; ticked, the switch is gone', [
            'light' => $inChrome($drawnTab('light', false)),
            'dark' => $inChrome($drawnTab('dark', false)),
            'dark, ticked' => $inChrome($drawnTab('dark', true)),
        ], ['light' => [true, true, true, true], 'dark' => [true, true, true, true], 'dark, ticked' => [true, false, true, true]]);
    }

    // ── LC12 ────────────────────────────────────────────────────────────────
    echo "LC12 the single card redrawn after a variant change\n";
    require_once $path('tests/harness/Components.php');
    Components::set(['com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);

    // Members: a published category open to the user group 9 alone. 109 is in Members and Furniture; 5 Members only is
    // the label of Members.
    foreach ([
        'ALTER TABLE `x_alfa_categories` ADD COLUMN `parent_id` INTEGER NOT NULL DEFAULT 0',
        'ALTER TABLE `x_alfa_categories` ADD COLUMN `ordering` INTEGER NOT NULL DEFAULT 0',
        'ALTER TABLE `x_alfa_categories` ADD COLUMN `layouts` TEXT',
        'ALTER TABLE `x_alfa_items` ADD COLUMN `id_category_default` INTEGER NOT NULL DEFAULT 0',
        'ALTER TABLE `x_alfa_items` ADD COLUMN `layouts` TEXT',
        'CREATE TABLE `x_alfa_categories_en_gb` (`id_category` INTEGER, `name` TEXT, `alias` TEXT)',
        'CREATE TABLE `x_alfa_categories_users` (`category_id` INTEGER, `user_id` INTEGER)',
        'CREATE TABLE `x_alfa_categories_usergroups` (`category_id` INTEGER, `usergroup_id` INTEGER)',
        'CREATE TABLE `x_alfa_items_users` (`item_id` INTEGER, `user_id` INTEGER)',
        'CREATE TABLE `x_alfa_items_usergroups` (`item_id` INTEGER, `usergroup_id` INTEGER)',
        'CREATE TABLE `x_alfa_items_en_gb` (`id_item` INTEGER, `name` TEXT, `alias` TEXT, `short_desc` TEXT, `full_desc` TEXT, `meta_title` TEXT,'
        . ' `meta_desc` TEXT, `stock_low_message` TEXT, `stock_zero_message` TEXT)',
        'INSERT INTO `x_alfa_categories` (`id`, `state`) VALUES (50, 1)',
        'INSERT INTO `x_alfa_categories_usergroups` VALUES (50, 9)',
        'UPDATE `x_alfa_items` SET `id_category_default` = 30 WHERE `id` = 108',
        'INSERT INTO `x_alfa_items` (`id`, `state`, `id_category_default`) VALUES (109, 1, 30)',
        'INSERT INTO `x_alfa_items_categories` VALUES (109, 50), (109, 30)',
        "INSERT INTO `x_alfa_labels` VALUES (5, 1, NULL, NULL, '', '', '', 'image', 'image', 'top-left', 1, 1, 5)",
        "INSERT INTO `x_alfa_labels_en_gb` VALUES (5, 'Members only')",
        'INSERT INTO `x_alfa_label_categories` VALUES (5, 50)',
    ] as $statement) {
        $lite->setQuery($statement)->execute();
    }

    $model = (new \ReflectionClass(\Alfa\Component\Alfa\Site\Model\ItemsModel::class))->newInstanceWithoutConstructor();
    $model->setDatabase($lite);
    /**
     * The card the variant change redraws, as its model reads it for a guest: its categories, and the labels they give
     * it.
     */
    $redrawn = static function (int $id) use ($lite, $model, $keys, $tree): mixed {
        Labels::forget();
        (new \ReflectionProperty(CategoryScope::class, 'parents'))->setValue(null, $tree + [50 => 0]);
        $lite->card = null;
        $lite->holdCard = true;

        try {
            $model->getItem($id);
        } catch (\Throwable $e) {
            return 'threw ' . $e::class . ': ' . $e->getMessage();
        } finally {
            $lite->holdCard = false;
        }

        $card = $lite->heldCard();

        if ($card === null) {
            return 'no card';
        }

        return [(string) $card->category_ids, $keys(Labels::carried(item: (object) ['id' => $id, 'new_label' => '0', 'label_settings' => null, 'category_ids' => $card->category_ids]))];
    };
    $check('[LC12] ★ the redrawn card carries the categories a guest sees, and no label reached only through one he does not: an unpublished category, one open to a user group alone', [
        108 => $redrawn(108),
        109 => $redrawn(109),
        101 => $redrawn(101),
    ], [108 => ['30', []], 109 => ['30', []], 101 => ['3', ['1', '2']]]);

    // ── LC13 ────────────────────────────────────────────────────────────────
    echo "LC13 the Labels list's Categories column\n";
    $lists = ['labels' => $read('administrator/tmpl/labels/default.php'), 'pagesections' => $read('administrator/tmpl/pagesections/default.php')];
    $check('[LC13] ★ both lists draw the column with the one layout, the Labels list after where the label shows, a plugin column free to stand after it', [
        array_map(static fn (string $list): int => substr_count($list, "LayoutHelper::render('list.categories', ["), $lists),
        array_map(static fn (string $list): bool => str_contains($list, 'COM_ALFA_PAGESECTIONS_EXCEPT') || str_contains($list, 'COM_ALFA_LIST_CATEGORIES_EXCEPT'), $lists),
        str_contains($lists['labels'], "Columns::prepare(\$this->pluginColumns ?? [], ['categories', 'item_count'])")
            && str_contains($lists['labels'], "Columns::heads(\$columnsByAnchor, 'categories')") && str_contains($lists['labels'], "Columns::cells(\$columnsByAnchor, 'categories', \$item)"),
        (int) strpos($lists['labels'], "COM_ALFA_FORM_LBL_LABEL_CATEGORIES") > (int) strpos($lists['labels'], "COM_ALFA_LABELS_SHOWN_ON"),
    ], [['labels' => 1, 'pagesections' => 1], ['labels' => false, 'pagesections' => false], true, true]);
    $column = static function (array $displayData) use ($path, $english): string {
        \Joomla\CMS\Language\Text::$strings = $english;
        ob_start();

        try {
            include $path('administrator/layouts/list/categories.php');
        } finally {
            \Joomla\CMS\Language\Text::$strings = [];
        }

        return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ob_get_clean())));
    };
    $check('[LC13] ★ the column says the categories, their subcategories and the categories it is not shown in, else what the list gives for none', $try(static fn (): array => [
        $column(['categories' => [['id' => 3, 'name' => 'Clothes']], 'with_subcategories' => 1, 'excluded' => [['id' => 20, 'name' => 'Gift cards']], 'none' => $english['COM_ALFA_LABELS_GIVEN_ONLY'] ?? '']),
        $column(['categories' => [(object) ['id' => 3, 'name' => 'Clothes']], 'with_subcategories' => 0, 'excluded' => [], 'none' => '']),
        $column(['categories' => [], 'with_subcategories' => 1, 'excluded' => [], 'none' => $english['COM_ALFA_LABELS_GIVEN_ONLY'] ?? '']),
        $column(['categories' => [], 'with_subcategories' => 1, 'excluded' => [], 'none' => $english['COM_ALFA_PAGESECTIONS_ALL_PRODUCTS'] ?? '']),
    ]), ['Clothes and their subcategories Except in Gift cards', 'Clothes', 'Only the products given it', 'Every product']);

    echo "\nlabel categories: {$pass} passed, {$fail} failed\n";
    exit(HeadlessChrome::exitCode(fail: $fail, unmeasured: $unmeasured));
}

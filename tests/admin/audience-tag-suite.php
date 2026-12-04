<?php

/**
 * WHO SEES A PRODUCT OR A CATEGORY, IN THE LISTS: A TAG UNDER ITS NAME AND THE FILTER WHO SEES IT, BOTH FROM THE
 * CATALOGUE'S OWN RULE.
 *
 * The Products and the Categories lists did not say which records only some customers or user groups see: the owner
 * found out by opening each product. Now a small tag under the name says it (Joomla's users icon, the groups by title,
 * the customers by name, two at most, then how many more, the main category when the lists come from it), and the
 * filter Who sees it gives everyone, only some, or one user group.
 *
 *   [A1] ★ the lists that hold, read for a page at once (CatalogAccessPolicy::audiences()): a product's own list on a
 *        dimension wins when it names anyone, else its main category's; a list of sentinel rows (0) names nobody; a
 *        category passes nothing to its subcategories, nor to a product whose main category is a subcategory; a
 *        category holds its own lists only.
 *   [A2] ★ one query for the page's lists, at most one more for the groups, one for the customers, one call for the
 *        categories' names, whatever the rows.
 *   [A3] ★ the filter gives exactly what the tags say: everyone, only some, and each user group, for products (the
 *        main category's lists included) and for categories; only some is exactly what a visitor holding nothing
 *        cannot see by the storefront's own query (applyToItems(), applyToCategories()).
 *   [A4] ★ the tag: nothing for everyone; the users icon hidden from screen readers and the words beside it, never
 *        the lock, which Joomla's lists show for a record checked out; the groups then the customers, two at most then
 *        +N; from the category, or partly from it; every name in the title, list by list, with the both lists line;
 *        names escaped; no emoji anywhere in its markup.
 *   [A5] the lists draw it and filter by it: the models apply the condition and read the tags once for the page, the
 *        templates draw the tag under the name, the filter forms hold Who sees it with its three choices and the
 *        user groups, the words are in the language file, the style (the users icon's too, no lock's) in the stylesheet
 *        and its minified copy; the
 *        trial's explanation reads the same lists.
 *
 * Builds its own catalogue in an SQLite database in memory: nothing is written anywhere else.
 *
 *   php tests/admin/audience-tag-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/audience-tag-suite.php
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

    // The component's own files: beside this suite in the repository, in the component's folders on a site.
    $locate = static function (string $inRepository, string $onSite) use ($docroot): string {
        $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

        return is_file($file) ? $file : '';
    };
    $files = [
        'policy' => $locate('administrator/src/Service/Catalog/CatalogAccessPolicy.php', 'administrator/components/com_alfa/src/Service/Catalog/CatalogAccessPolicy.php'),
        'tags' => $locate('administrator/src/Service/Catalog/AudienceTags.php', 'administrator/components/com_alfa/src/Service/Catalog/AudienceTags.php'),
        'layout' => $locate('administrator/layouts/audience/tag.php', 'administrator/components/com_alfa/layouts/audience/tag.php'),
        'itemsModel' => $locate('administrator/src/Model/ItemsModel.php', 'administrator/components/com_alfa/src/Model/ItemsModel.php'),
        'categoriesModel' => $locate('administrator/src/Model/CategoriesModel.php', 'administrator/components/com_alfa/src/Model/CategoriesModel.php'),
        'itemsList' => $locate('administrator/tmpl/items/default.php', 'administrator/components/com_alfa/tmpl/items/default.php'),
        'categoriesList' => $locate('administrator/tmpl/categories/default.php', 'administrator/components/com_alfa/tmpl/categories/default.php'),
        'itemsFilter' => $locate('administrator/forms/filter_items.xml', 'administrator/components/com_alfa/forms/filter_items.xml'),
        'categoriesFilter' => $locate('administrator/forms/filter_categories.xml', 'administrator/components/com_alfa/forms/filter_categories.xml'),
        'words' => $locate('administrator/languages/en-GB/com_alfa.ini', 'administrator/language/en-GB/com_alfa.ini'),
        'css' => $locate('media/css/admin/admin.css', 'media/com_alfa/css/admin/admin.css'),
        'cssMin' => $locate('media/css/admin/admin.min.css', 'media/com_alfa/css/admin/admin.min.css'),
    ];
    $read = static fn (string $key): string => $files[$key] !== '' ? (string) file_get_contents($files[$key]) : '';

    require_once $files['policy'];

    if ($files['tags'] !== '') {
        require_once $files['tags'];
    }

    // The words the layout says, the shop's English ones.
    \Joomla\CMS\Language\Text::$words = (array) parse_ini_string($read('words'), false, INI_SCANNER_RAW);

    use Alfa\Component\Alfa\Administrator\Service\Catalog\AudienceTags;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;

    $pass = 0;
    $fail = 0;

    function is_same(string $what, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;
            echo "  ok    {$what}\n";

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /** The database: SQLite in memory, counting the queries it is given. */
    final class Counted extends \Joomla\Database\Sqlite\SqliteDriver
    {
        public int $queries = 0;

        public function setQuery($query, $offset = 0, $limit = 0)
        {
            $this->queries++;

            return parent::setQuery($query, $offset, $limit);
        }
    }

    echo "Who sees a product or a category, in the lists: the tag and the filter\n" . str_repeat('=', 70) . "\n";

    $db = new Counted(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'jos_']);
    $db->connect();

    foreach ([
        'CREATE TABLE jos_alfa_items (id INTEGER PRIMARY KEY, id_category_default INTEGER NOT NULL DEFAULT 0)',
        'CREATE TABLE jos_alfa_categories (id INTEGER PRIMARY KEY, parent_id INTEGER NOT NULL DEFAULT 0)',
        'CREATE TABLE jos_alfa_items_users (item_id INTEGER, user_id INTEGER)',
        'CREATE TABLE jos_alfa_items_usergroups (item_id INTEGER, usergroup_id INTEGER)',
        'CREATE TABLE jos_alfa_categories_users (category_id INTEGER, user_id INTEGER)',
        'CREATE TABLE jos_alfa_categories_usergroups (category_id INTEGER, usergroup_id INTEGER)',
        'CREATE TABLE jos_users (id INTEGER PRIMARY KEY, name TEXT)',
        'CREATE TABLE jos_usergroups (id INTEGER PRIMARY KEY, title TEXT)',
    ] as $sql) {
        $db->setQuery($sql)->execute();
    }

    $rows = static function (string $table, array $rows) use ($db): void {
        foreach ($rows as $row) {
            $db->setQuery('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_map(static fn ($value) => \is_int($value) ? (string) $value : $db->quote($value), $row)) . ')')->execute();
        }
    };

    // The groups and the customers; the categories: Clothes 3 for Wholesale, Knitwear 7 under it with no lists, Toys 12
    // for Anna (its groups a sentinel row), Gift cards 20 of sentinel rows only, Pairs 30 for Maria in Trade.
    $rows('jos_usergroups', [[1, 'Public'], [2, 'Registered'], [8, 'Super Users'], [10, 'Wholesale'], [11, 'Trade']]);
    $rows('jos_users', [[41, 'Anna'], [42, 'Maria'], [43, 'Nikos'], [44, 'Zoe <b>'], [45, '']]);
    $rows('jos_alfa_categories', [[3, 0], [7, 3], [12, 0], [20, 0], [30, 0]]);
    $rows('jos_alfa_categories_usergroups', [[3, 10], [12, 0], [20, 0], [30, 11]]);
    $rows('jos_alfa_categories_users', [[12, 41], [20, 0], [30, 42]]);

    // The products: the demo's two Super Users products of Gift cards, and the cases around them.
    $rows('jos_alfa_items', [[149763, 20], [2531, 20], [2530, 20], [100, 3], [101, 3], [102, 3], [103, 7], [104, 12], [105, 0], [106, 30], [107, 999]]);
    $rows('jos_alfa_items_usergroups', [[149763, 8], [2531, 8], [2531, 0], [2530, 0], [101, 11], [101, 0]]);
    $rows('jos_alfa_items_users', [[2531, 0], [2530, 0], [102, 41], [105, 41], [105, 42], [105, 43], [105, 44], [105, 45]]);

    $products = [149763, 2531, 2530, 100, 101, 102, 103, 104, 105, 106, 107];
    $categories = [3, 7, 12, 20, 30];

    if (!method_exists(CatalogAccessPolicy::class, 'audiences') || !class_exists(AudienceTags::class) || $files['layout'] === '') {
        is_same('[A1] ★ the catalogue reads who sees a page of records at once (CatalogAccessPolicy::audiences()), the lists name them (AudienceTags), a tag draws them (audience.tag)', [
            method_exists(CatalogAccessPolicy::class, 'audiences'),
            class_exists(AudienceTags::class),
            $files['layout'] !== '',
        ], [true, true, true]);
        echo "  {$pass}/" . ($pass + $fail) . " passed\n";
        exit(1);
    }

    // [A1] The lists that hold.
    $none = ['from' => 'none', 'ids' => []];
    $list = static fn (string $from, array $ids): array => ['from' => $from, 'ids' => $ids];
    $db->queries = 0;
    $audiences = CatalogAccessPolicy::audiences(db: $db, record: CatalogAccessPolicy::RECORD_ITEM, ids: $products);
    $readLists = $db->queries;

    is_same('[A1] ★ a product\'s own user groups (the demo\'s Super Users products), a sentinel row beside them names nobody', [$audiences[149763], $audiences[2531]], [
        ['category' => 0, 'users' => $none, 'groups' => $list('own', [8])],
        ['category' => 0, 'users' => $none, 'groups' => $list('own', [8])],
    ]);
    is_same('[A1] ★ a product of sentinel rows, in a category of sentinel rows: everyone', $audiences[2530], ['category' => 0, 'users' => $none, 'groups' => $none]);
    is_same('[A1] ★ no lists of its own: the main category\'s, named with the category', $audiences[100], ['category' => 3, 'users' => $none, 'groups' => $list('category', [10])]);
    is_same('[A1] ★ its own user groups win over the main category\'s on that dimension', $audiences[101], ['category' => 0, 'users' => $none, 'groups' => $list('own', [11])]);
    is_same('[A1] ★ each dimension on its own: its own customers, the main category\'s user groups', $audiences[102], ['category' => 3, 'users' => $list('own', [41]), 'groups' => $list('category', [10])]);
    is_same('[A1] ★ a main category passes nothing down: a product of Knitwear, under Clothes, is for everyone', $audiences[103], ['category' => 0, 'users' => $none, 'groups' => $none]);
    is_same('[A1] the main category\'s customers, its sentinel group row naming nobody', $audiences[104], ['category' => 12, 'users' => $list('category', [41]), 'groups' => $none]);
    is_same('[A1] every customer of its own, ascending; a main category that does not exist passes nothing', [$audiences[105], $audiences[107]], [
        ['category' => 0, 'users' => $list('own', [41, 42, 43, 44, 45]), 'groups' => $none],
        ['category' => 0, 'users' => $none, 'groups' => $none],
    ]);
    is_same('[A1] both lists from the main category', $audiences[106], ['category' => 30, 'users' => $list('category', [42]), 'groups' => $list('category', [11])]);

    $categoryAudiences = CatalogAccessPolicy::audiences(db: $db, record: CatalogAccessPolicy::RECORD_CATEGORY, ids: $categories);
    is_same('[A1] ★ a category holds its own lists only: Knitwear is for everyone under a Clothes for Wholesale', $categoryAudiences, [
        3 => ['category' => 0, 'users' => $none, 'groups' => $list('own', [10])],
        7 => ['category' => 0, 'users' => $none, 'groups' => $none],
        12 => ['category' => 0, 'users' => $list('own', [41]), 'groups' => $none],
        20 => ['category' => 0, 'users' => $none, 'groups' => $none],
        30 => ['category' => 0, 'users' => $list('own', [42]), 'groups' => $list('own', [11])],
    ]);

    // [A2] One read per page.
    $asked = [];
    $db->queries = 0;
    $tags = AudienceTags::read(db: $db, record: CatalogAccessPolicy::RECORD_ITEM, ids: $products, categoryNames: static function (array $ids) use (&$asked): array {
        $asked[] = $ids;

        return [3 => 'Clothes', 12 => 'Toys', 30 => 'Pairs'];
    });
    is_same('[A2] ★ one query for the lists of the whole page; then one for the groups, one for the customers, one call for the categories\' names', [$readLists, $db->queries, $asked], [1, 3, [[3, 12, 30]]]);
    is_same('[A2] the names: only the records not everyone sees, the groups by title, the customers by name in name order, one without a name by its number', [
        array_keys($tags),
        $tags[102],
        $tags[105]['users']['names'],
    ], [
        [149763, 2531, 100, 101, 102, 104, 105, 106],
        ['users' => ['from' => 'own', 'names' => ['Anna']], 'groups' => ['from' => 'category', 'names' => ['Wholesale']], 'category' => 'Clothes'],
        ['#45', 'Anna', 'Maria', 'Nikos', 'Zoe <b>'],
    ]);
    $db->queries = 0;
    is_same('[A2] a page of products for everyone asks one query and names nobody', [AudienceTags::read(db: $db, record: CatalogAccessPolicy::RECORD_ITEM, ids: [2530, 103, 107], categoryNames: static fn (array $ids): array => []), $db->queries], [[], 1]);

    // [A3] The filter gives what the tags say.
    $filtered = static function (string $record, string $value) use ($db): array {
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName($record === CatalogAccessPolicy::RECORD_ITEM ? '#__alfa_items' : '#__alfa_categories', 'a'))
            ->order($db->quoteName('a.id'));
        $condition = CatalogAccessPolicy::audienceCondition(db: $db, record: $record, alias: 'a', value: $value);

        if ($condition !== null) {
            $query->where($condition);
        }

        return array_map('intval', (array) $db->setQuery($query)->loadColumn());
    };
    $byTags = static function (array $audiences, string $value): array {
        $ids = [];

        foreach ($audiences as $id => $audience) {
            $restricted = $audience['users']['from'] !== 'none' || $audience['groups']['from'] !== 'none';
            $match = match ($value) {
                'everyone' => !$restricted,
                'restricted' => $restricted,
                default => \in_array((int) $value, $audience['groups']['ids'], true),
            };

            if ($match) {
                $ids[] = (int) $id;
            }
        }

        sort($ids);

        return $ids;
    };

    is_same('[A3] ★ products, only some: the products the tags name, the main category\'s lists included', $filtered(CatalogAccessPolicy::RECORD_ITEM, 'restricted'), [100, 101, 102, 104, 105, 106, 2531, 149763]);

    $values = ['everyone', 'restricted', '1', '2', '8', '10', '11'];
    $agree = [];

    foreach ($values as $value) {
        $agree['items ' . $value] = $filtered(CatalogAccessPolicy::RECORD_ITEM, $value) === $byTags($audiences, $value);
        $agree['categories ' . $value] = $filtered(CatalogAccessPolicy::RECORD_CATEGORY, $value) === $byTags($categoryAudiences, $value);
    }

    is_same('[A3] ★ every choice of the filter, for products and for categories, gives exactly the records the tags say', $agree, array_fill_keys(array_keys($agree), true));
    is_same('[A3] ★ one user group: Wholesale finds the product of Clothes that follows it and the one that takes its groups from Clothes, never the one with its own Trade', [
        $filtered(CatalogAccessPolicy::RECORD_ITEM, '10'),
        $filtered(CatalogAccessPolicy::RECORD_ITEM, '8'),
        $filtered(CatalogAccessPolicy::RECORD_CATEGORY, '10'),
    ], [[100, 102], [2531, 149763], [3]]);
    is_same('[A3] no choice, or one that is not a choice, asks nothing', [
        CatalogAccessPolicy::audienceCondition(db: $db, record: CatalogAccessPolicy::RECORD_ITEM, alias: 'a', value: ''),
        CatalogAccessPolicy::audienceCondition(db: $db, record: CatalogAccessPolicy::RECORD_ITEM, alias: 'a', value: 'x1'),
        CatalogAccessPolicy::audienceCondition(db: $db, record: CatalogAccessPolicy::RECORD_CATEGORY, alias: 'a', value: '0'),
    ], [null, null, null]);

    // Only some is what the storefront's own query keeps from a visitor holding no customer and no group.
    $unseen = static function (string $record) use ($db): array {
        $policy = new CatalogAccessPolicy(userId: 0, groups: [], db: $db);
        $table = $record === CatalogAccessPolicy::RECORD_ITEM ? '#__alfa_items' : '#__alfa_categories';
        $seen = $db->getQuery(true)->select($db->quoteName('a.id'))->from($db->quoteName($table, 'a'));
        $record === CatalogAccessPolicy::RECORD_ITEM
            ? $policy->applyToItems($seen, 'a', CatalogAccessPolicy::CATEGORIES_NOT_ASKED)
            : $policy->applyToCategories($seen, 'a');
        $all = $db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName($table))->order($db->quoteName('id'));
        $ids = array_diff(array_map('intval', (array) $db->setQuery($all)->loadColumn()), array_map('intval', (array) $db->setQuery($seen)->loadColumn()));

        return array_values($ids);
    };
    is_same('[A3] ★ only some is exactly what the storefront\'s own query hides from a visitor holding nothing, for products and for categories', [
        $filtered(CatalogAccessPolicy::RECORD_ITEM, 'restricted') === $unseen(CatalogAccessPolicy::RECORD_ITEM),
        $filtered(CatalogAccessPolicy::RECORD_CATEGORY, 'restricted') === $unseen(CatalogAccessPolicy::RECORD_CATEGORY),
    ], [true, true]);

    // [A4] The tag.
    $draw = static function (?array $audience) use ($files): string {
        $displayData = ['audience' => $audience];
        ob_start();
        include $files['layout'];

        return trim((string) ob_get_clean());
    };
    $words = static fn (string $html): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    $title = static fn (string $html): string => preg_match('/title="([^"]*)"/', $html, $match) ? html_entity_decode($match[1], ENT_QUOTES, 'UTF-8') : '';
    $tagged = [];

    foreach ($products as $id) {
        $tagged[$id] = $draw($tags[$id] ?? null);
    }

    is_same('[A4] ★ a product for everyone shows nothing', [$tagged[2530], $tagged[103], $tagged[107]], ['', '', '']);
    is_same('[A4] ★ the demo\'s Super Users product: the users icon, hidden from screen readers, and the words beside it', [
        substr_count($tagged[149763], '<span class="icon-users" aria-hidden="true"></span>'),
        $words($tagged[149763]),
        $title($tagged[149763]),
    ], [1, 'Seen only by: Super Users', "Seen only by:\nUser groups: Super Users"]);
    is_same('[A4] ★ inherited from the main category, it says so', [$words($tagged[100]), $title($tagged[100])], [
        'Seen only by: Wholesale (from the category Clothes)',
        "Seen only by:\nUser groups: Wholesale (from the category Clothes)",
    ]);
    is_same('[A4] ★ two names at most, then how many more; every name in the title, escaped in the markup', [$words($tagged[105]), $title($tagged[105]), str_contains($tagged[105], 'Zoe &lt;b&gt;')], [
        'Seen only by: #45, Anna +3',
        "Seen only by:\nCustomers: #45, Anna, Maria, Nikos, Zoe <b>",
        true,
    ]);
    is_same('[A4] the groups first, then the customers; a list of its own beside one of the category\'s is partly from it; both lists said to apply', [$words($tagged[102]), $title($tagged[102]), $words($tagged[106])], [
        'Seen only by: Wholesale, Anna (partly from the category Clothes)',
        "Seen only by:\nUser groups: Wholesale (from the category Clothes)\nCustomers: Anna\nBoth lists apply: only a customer of the list who is also in one of the groups sees it.",
        'Seen only by: Trade, Maria (from the category Pairs)',
    ]);
    $markup = implode('', $tagged) . $draw(['users' => ['from' => 'own', 'names' => ['Anna']], 'groups' => ['from' => 'own', 'names' => ['Trade']], 'category' => '']);
    is_same('[A4] ★ no emoji anywhere in the tag\'s markup, the icon is Joomla\'s icon font, as the pencil and the trash: the users icon, never the lock of a checked-out record', [
        (bool) preg_match('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}\x{1F1E6}-\x{1F1FF}]/u', $markup . file_get_contents($files['layout'])),
        str_contains($markup, 'icon-users'),
        str_contains($markup . file_get_contents($files['layout']), 'icon-lock'),
    ], [false, true, false]);

    // [A5] The lists.
    $itemsModel = $read('itemsModel');
    $categoriesModel = $read('categoriesModel');
    is_same('[A5] ★ the models filter by the catalogue\'s condition and read the tags once for the page', [
        str_contains($itemsModel, "CatalogAccessPolicy::audienceCondition(\n            db:     \$db,\n            record: CatalogAccessPolicy::RECORD_ITEM,\n            alias:  'a',\n            value:  (string) \$this->getState('filter.audience', ''),"),
        substr_count($itemsModel, 'AudienceTags::read(db: $db, record: CatalogAccessPolicy::RECORD_ITEM, ids: array_column($items, \'id\'))'),
        str_contains($categoriesModel, "CatalogAccessPolicy::audienceCondition(\n            db:     \$db,\n            record: CatalogAccessPolicy::RECORD_CATEGORY,"),
        substr_count($categoriesModel, 'AudienceTags::read(db: $this->getDatabase(), record: CatalogAccessPolicy::RECORD_CATEGORY, ids: array_column($items, \'id\'))'),
    ], [true, 1, true, 1]);
    is_same('[A5] ★ the templates draw the tag under the name, from the row read for the page', [
        (bool) preg_match("/render\('item\.labels'.*?render\('audience\.tag', \[\s*'audience' => \\\$item->audience \?\? null,/s", $read('itemsList')),
        (bool) preg_match("/'element'  => 'name',.*?render\('audience\.tag', \[\s*'audience' => \\\$item->audience \?\? null,/s", $read('categoriesList')),
    ], [true, true]);
    $filterField = static function (string $xml): array {
        $form = simplexml_load_string($xml);
        $field = $form ? $form->xpath('//fields[@name="filter"]/field[@name="audience"]') : [];

        if ($field === [] || $field === false) {
            return [];
        }

        return [(string) $field[0]['type'], array_map(static fn ($option): string => (string) $option['value'] . '=' . (string) $option, $field[0]->xpath('option'))];
    };
    $choices = ['usergrouplist', ['=COM_ALFA_FILTER_AUDIENCE_ANY', 'everyone=COM_ALFA_FILTER_AUDIENCE_EVERYONE', 'restricted=COM_ALFA_FILTER_AUDIENCE_RESTRICTED']];
    is_same('[A5] ★ both lists\' filters hold Who sees it: any, everyone, only some, then each user group', [$filterField($read('itemsFilter')), $filterField($read('categoriesFilter'))], [$choices, $choices]);
    $wanted = ['COM_ALFA_FILTER_AUDIENCE', 'COM_ALFA_FILTER_AUDIENCE_ANY', 'COM_ALFA_FILTER_AUDIENCE_EVERYONE', 'COM_ALFA_FILTER_AUDIENCE_RESTRICTED', 'COM_ALFA_AUDIENCE_ONLY', 'COM_ALFA_AUDIENCE_GROUPS', 'COM_ALFA_AUDIENCE_USERS', 'COM_ALFA_AUDIENCE_FROM_CATEGORY', 'COM_ALFA_AUDIENCE_PARTLY_FROM_CATEGORY', 'COM_ALFA_AUDIENCE_BOTH'];
    is_same('[A5] the words are in the language file, the style in the stylesheet and its minified copy, the users icon\'s with it and no lock\'s', [
        array_values(array_diff($wanted, array_keys(\Joomla\CMS\Language\Text::$words))),
        str_contains($read('css'), ':where(.alfa-app) .audience-tag {'),
        str_contains($read('cssMin'), '.audience-tag'),
        [str_contains($read('css'), '.audience-tag .icon-users'), str_contains($read('cssMin'), '.audience-tag .icon-users')],
        str_contains($read('css') . $read('cssMin'), '.audience-tag .icon-lock'),
    ], [[], true, true, [true, true], false]);
    is_same('[A5] the trial\'s explanation reads the same lists', (bool) preg_match('/function itemAudience\(.*?self::audiences\(db: \$this->db, record: self::RECORD_ITEM, ids: \[\$itemId\]\)/s', $read('policy')), true);

    echo "  {$pass}/" . ($pass + $fail) . " passed\n";
    exit($fail === 0 ? 0 : 1);
}

namespace Joomla\CMS\Language {
    /** Text says the shop's English words, the values put in them. */
    final class Text
    {
        /** @var array<string, string> */
        public static array $words = [];

        public static function _(string $key): string
        {
            return self::$words[$key] ?? $key;
        }

        public static function sprintf(string $key, mixed ...$values): string
        {
            return vsprintf(self::$words[$key] ?? $key, $values);
        }
    }
}

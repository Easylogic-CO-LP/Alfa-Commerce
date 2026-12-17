<?php

/**
 * A PAGE SECTION'S CHECKS AND ITS TRY ON A PRODUCT: WHAT THE PRODUCT PAGES LEAVE OUT, AND WHY.
 *
 * The section form says, before anything is saved, which payment and shipping methods its text names that no product
 * page shows (SectionMethods), which of the site template's own product pages do not print its placement
 * (SectionTemplateCheck, with the notice that follows the published sections), and, on a product and for a visitor,
 * whether the product's page shows it and why not (SectionTrial). This suite proves the parts of those answers that are
 * rules rather than reads: the one judge of a section's categories, the one judge of a method and its parity with the
 * method lists, the words of every reason, the template's pages and the places they print, the notice's facts, the
 * visitor of a user group, and how the trial reads the posted section. SectionMethods, SectionTemplateCheck,
 * SectionTrial, SectionTrialVisitor, PageSectionRecords, TextTokens, ProductMethods, ItemMethods, MethodCategoryScope
 * and the site's AlfaHelper are the component's own; Joomla is not booted and nothing is read from a database: the
 * database is a stand-in that answers each table's rows as the arm gives them, and the few classes around them are
 * stand-ins declared here (Text answers the key and its values, KEY:value|value; the plugins, the notice, the category
 * names and the group lineage answer what the arm gives). The site template is a folder of files the suite writes and
 * takes away. The task and the product model are read as text.
 *
 *   [ST1] a section's categories: Except in wins, a category above the product's included, and is named; a section of
 *         categories the product is in none of names them, with or without their subcategories; one of no category
 *         reaches every product; reaches() is refusalOf() saying nothing.
 *   [ST2] the methods a text names: a kind whole ({ashipping}, {ashipping show=label}) or by number ({apayment 3}), in
 *         every language, each once; a text that names none names no kind.
 *   [ST3] the form's warnings of the methods: none published with its plugin on, none of those set to show on the
 *         product page (counted), a number no method has, a method not published, or its plugin off; a method named
 *         by its number whose switch for the product page is No says nothing, the page showing it whatever that switch
 *         says (the owner's decision 1, b, ruling R2); a method the page shows says nothing; each warning once, with
 *         its kind's list.
 *   [ST4] the template's pages: the default site template's overrides of the product page, the child's before the
 *         parent's, each read with its parts from both; a part is not a page; the places each prints (the sections
 *         under the product, the description with them, each other place by its slot); the pages that leave a place
 *         out, in words; a template without overrides leaves nothing out.
 *   [ST5] the notice follows the published sections: its facts are file:place for each place a page leaves out, its
 *         words name each page and its places; with none left out its facts are none.
 *   [ST6] the one judge of a method: the method lists offer exactly the methods it refuses nothing, for a visitor not
 *         logged in and for a group's customer; every reason it gives in words, with the categories, manufacturers,
 *         groups and customers named, each reason of a method told; not published, plugin off and not shown on the
 *         product page come first, the last of them only for a method the text names with its kind alone; a payment
 *         method the product's own payment list leaves out is refused for it by the same judge, as a shipping method
 *         its shipping list leaves out.
 *   [ST7] the trial's visitor and section: a visitor not logged in is Joomla's guest; a group's customer holds the
 *         group's line and the access levels whose rules hold one of it, Public among them; a group that does not exist
 *         is no visitor; the posted section is read with its key as the page writes keys, in the language tried and in
 *         the default one, its dates as filtered, its categories as numbers once.
 *   [ST8] the task and the page read as text: the posted section is filtered as a save filters it, the product model is
 *         the storefront's, read for the visitor without the fields' plugins, in the language tried, its content texts
 *         weighed as the storefront weighs them, both put back after, with the storefront's words under the
 *         administrator's, and judges the catalogue's access lists for its visitor; the methods' rows are collected as
 *         the page's view collects them, no plugin asked, and the drawn body settled as the page settles its output
 *         (build 98: without the rows a section of {ashipping} drew nothing); the form's script watches the placement.
 *   [ST9] ★ a product only for some: the answer names whose list turns the visitor away (the product's own, or its
 *         main category's by name) and whom it holds (the groups by title, the customers by name, three then how many
 *         more), each list that refuses him, the groups first; nothing for lists that admit him; the lists are the
 *         catalogue's own (CatalogAccessPolicy::itemAudience(), read with the conditions its queries ask).
 *   [ST10] ★ the language tried: a section without text in it is said to have none (and why the default language's
 *         does not stand in, when the Options leave a missing translation empty), never blamed on its variables; no
 *         title names the languages weighed; only a text of variables that show nothing is blamed on them; the task
 *         reads the language beside the visitor, the answer names it, and a shop of one language is not asked it.
 *   [ST11] ★ an answer of not shown has nothing under its reasons: the trial decides first and returns the reasons
 *         alone, no title, body, method or note; the popup draws the section's card only when the page shows it, so
 *         a section without English text tried in English (section 164) no longer shows its bare Greek title.
 *   [ST12] ★ the names in the language tried: tried in Greek, the categories and the manufacturers the answer names
 *         are named in Greek (a section excluded from Μόδα says Μόδα, not Fashion), a category without a Greek name
 *         in the default language, one with neither by its number; the section's own categories, Except in and the
 *         main category of a product only for some are named so too.
 *
 *   php tests/item/section-trial-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/section-trial-suite.php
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

    // The site the template's pages are read from: a folder of the suite's own, taken away at the end.
    $site = sys_get_temp_dir() . '/alfa-section-trial-' . getmypid();
    define('JPATH_SITE', $site);

    // The component's own files: beside this suite in the repository, in the component's folders on a site.
    $sources = [
        'ItemSurface' => ['administrator/src/Event/ItemFields/ItemSurface.php', 'administrator/components/com_alfa/src/Event/ItemFields/ItemSurface.php'],
        'PageSectionPlacement' => ['administrator/src/Service/Catalog/PageSectionPlacement.php', 'administrator/components/com_alfa/src/Service/Catalog/PageSectionPlacement.php'],
        'TextToken' => ['administrator/src/Service/Catalog/TextToken.php', 'administrator/components/com_alfa/src/Service/Catalog/TextToken.php'],
        'TextTokens' => ['administrator/src/Service/Catalog/TextTokens.php', 'administrator/components/com_alfa/src/Service/Catalog/TextTokens.php'],
        'PageSectionRecords' => ['administrator/src/Service/Catalog/PageSectionRecords.php', 'administrator/components/com_alfa/src/Service/Catalog/PageSectionRecords.php'],
        'CategoryScope' => ['administrator/src/Service/Catalog/CategoryScope.php', 'administrator/components/com_alfa/src/Service/Catalog/CategoryScope.php'],
        'ItemSections' => ['administrator/src/Service/Catalog/ItemSections.php', 'administrator/components/com_alfa/src/Service/Catalog/ItemSections.php'],
        'MethodKind' => ['administrator/src/Service/Catalog/MethodKind.php', 'administrator/components/com_alfa/src/Service/Catalog/MethodKind.php'],
        'ItemMethods' => ['administrator/src/Service/Catalog/ItemMethods.php', 'administrator/components/com_alfa/src/Service/Catalog/ItemMethods.php'],
        'SectionMethods' => ['administrator/src/Service/Catalog/SectionMethods.php', 'administrator/components/com_alfa/src/Service/Catalog/SectionMethods.php'],
        'SectionTemplateCheck' => ['administrator/src/Service/Catalog/SectionTemplateCheck.php', 'administrator/components/com_alfa/src/Service/Catalog/SectionTemplateCheck.php'],
        'SectionTrial' => ['administrator/src/Service/Catalog/SectionTrial.php', 'administrator/components/com_alfa/src/Service/Catalog/SectionTrial.php'],
        'SectionTrialVisitor' => ['administrator/src/Service/Catalog/SectionTrialVisitor.php', 'administrator/components/com_alfa/src/Service/Catalog/SectionTrialVisitor.php'],
        'MethodCategoryScope' => ['site/src/Service/Cart/MethodCategoryScope.php', 'components/com_alfa/src/Service/Cart/MethodCategoryScope.php'],
        'AlfaHelper' => ['site/src/Helper/AlfaHelper.php', 'components/com_alfa/src/Helper/AlfaHelper.php'],
        'ProductMethods' => ['site/src/Service/Catalog/ProductMethods.php', 'components/com_alfa/src/Service/Catalog/ProductMethods.php'],
        'PagesectionController' => ['administrator/src/Controller/PagesectionController.php', 'administrator/components/com_alfa/src/Controller/PagesectionController.php'],
        'ItemModel' => ['site/src/Model/ItemModel.php', 'components/com_alfa/src/Model/ItemModel.php'],
        'SectionVariablesScript' => ['media/js/admin/section-variables.js', 'media/com_alfa/js/admin/section-variables.js'],
    ];

    // The task, the product model and the form's script are read as text (they are not run here): every other file is
    // loaded.
    $read = [];

    foreach ($sources as $name => [$inRepository, $onSite]) {
        $file = is_file(\dirname(__DIR__, 2) . '/' . $inRepository) ? \dirname(__DIR__, 2) . '/' . $inRepository : $docroot . '/' . $onSite;

        if (!is_file($file)) {
            fwrite(STDERR, "The component's {$name} was not found: the suite reads the repository or an installed site.\n");
            exit(2);
        }

        if (\in_array($name, ['PagesectionController', 'ItemModel', 'SectionVariablesScript'], true)) {
            $read[$name] = (string) file_get_contents($file);

            continue;
        }

        require_once $file;
    }

    use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
    use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryScope;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionMethods;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTemplateCheck;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrial;
    use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionTrialVisitor;
    use Alfa\Component\Alfa\Administrator\Service\Setup\ConditionNotice;
    use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
    use Alfa\Component\Alfa\Site\Service\Cart\MethodCategoryScope;
    use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
    use Joomla\CMS\User\User;

    // Counted by is_same() through its globals, which PHPStan does not follow.
    /** @var int $pass */
    $pass = 0;
    /** @var int $fail */
    $fail = 0;

    function is_same(string $what, mixed $got, mixed $want): void
    {
        global $pass, $fail;

        if ($got === $want) {
            $pass++;

            return;
        }

        $fail++;
        echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /**
     * The database: each table's rows as the arm gives them, whatever the query asks of them beyond its table. A query
     * is built by Joomla's own query builder; nothing connects.
     */
    final class TableRows extends \Joomla\Database\Mysqli\MysqliDriver
    {
        /** @param array<string, list<array<string, mixed>>> $tables Rows by table (#__alfa_payments). */
        public function __construct(public array $tables = [])
        {
            parent::__construct(['prefix' => 'jos_']);
        }

        public function connect()
        {
        }

        public function setQuery($query, $offset = 0, $limit = 0)
        {
            $this->sql = $query;

            return $this;
        }

        public function escape($text, $extra = false)
        {
            return addslashes((string) $text);
        }

        public function loadObjectList($key = '', $class = \stdClass::class)
        {
            preg_match('/FROM\s+`?(#__\w+)/i', (string) $this->sql, $match);
            $rows = array_map(static fn (array $row): object => (object) $row, $this->tables[$match[1] ?? ''] ?? []);

            return $key === '' ? $rows : array_column($rows, null, $key);
        }
    }

    // The categories' tree both judges read: Clothes 3 > Knitwear 7; Gift cards 20 > Digital 21; Furniture 30.
    $parents = [3 => 0, 7 => 3, 20 => 0, 21 => 20, 30 => 0];
    (new \ReflectionProperty(CategoryScope::class, 'parents'))->setValue(null, $parents);
    (new \ReflectionProperty(MethodCategoryScope::class, 'parents'))->setValue(null, $parents);

    // [ST1] A section's categories.
    $section = static fn (array $categories = [], bool $with = true, array $excluded = []): array => ['categories' => $categories, 'with_subcategories' => $with, 'excluded' => $excluded];
    is_same('[ST1] ★ Except in wins whatever the section names, and a category above the product\'s holds it: a card of Gift cards > Digital in a section of Gift cards except Gift cards', CategoryScope::sections()->refusalOf(record: $section([20], true, [20]), categoryIds: [21]), ['excluded' => [20], 'named' => []]);
    is_same('[ST1] ★ a product in none of the section\'s categories names them: a mug (Furniture) and a section of Clothes', CategoryScope::sections()->refusalOf(record: $section([3, 20]), categoryIds: [30]), ['excluded' => [], 'named' => [3, 20]]);
    is_same('[ST1] with the subcategories a jumper only in Clothes > Knitwear is reached; without them it is not, and Clothes is named', [CategoryScope::sections()->refusalOf(record: $section([3], true), categoryIds: [7]), CategoryScope::sections()->refusalOf(record: $section([3], false), categoryIds: [7])], [null, ['excluded' => [], 'named' => [3]]]);
    is_same('[ST1] a section of no category reaches every product, one with an exclusion all but those inside it', [CategoryScope::sections()->refusalOf(record: $section(), categoryIds: [30]), CategoryScope::sections()->refusalOf(record: $section([], true, [20]), categoryIds: [30])], [null, null]);
    is_same('[ST1] ★ reaches() is refusalOf() saying nothing, case by case', array_map(
        static fn (array $case): bool => CategoryScope::sections()->reaches(record: $case[0], categoryIds: $case[1]) === (CategoryScope::sections()->refusalOf(record: $case[0], categoryIds: $case[1]) === null),
        [[$section([20], true, [20]), [21]], [$section([3]), [30]], [$section([3], false), [7]], [$section([3]), [7]], [$section(), [30]], [$section([], true, [3]), [7, 30]]],
    ), [true, true, true, true, true, true]);

    // [ST2] The methods a text names.
    is_same('[ST2] ★ a kind whole or by number, in every language, each number once', SectionMethods::named(texts: ['<p>{ashipping show=label}</p><p>{apayment 3}</p>', '<p>{apayment 3} {apayment 4 show=content}</p>']), ['payment' => ['all' => false, 'ids' => [3, 4]], 'shipment' => ['all' => true, 'ids' => []]]);
    is_same('[ST2] a text that names no method names no kind', SectionMethods::named(texts: ['<p>{afield 3}</p>', '']), []);

    // [ST3] The form's warnings.
    $methods = new TableRows([
        '#__alfa_payments' => [
            ['id' => 1, 'state' => 1, 'type' => 'cod', 'show_on_product' => 0, 'name' => 'Cash on delivery'],
            ['id' => 2, 'state' => 1, 'type' => 'card', 'show_on_product' => 0, 'name' => 'Card'],
            ['id' => 3, 'state' => 0, 'type' => 'bank', 'show_on_product' => 1, 'name' => 'Bank transfer'],
            ['id' => 4, 'state' => 1, 'type' => 'gone', 'show_on_product' => 1, 'name' => ''],
        ],
        '#__alfa_shipments' => [
            ['id' => 5, 'state' => 1, 'type' => 'courier', 'show_on_product' => 1, 'name' => 'Courier'],
            ['id' => 6, 'state' => 1, 'type' => 'post', 'show_on_product' => 0, 'name' => 'Post'],
        ],
    ]);
    $texts = static fn (array $warnings): array => array_column($warnings, 'text');
    is_same('[ST3] ★ every payment method named, none of those published with their plugin on set to show on the product page: said once, counted', $texts(SectionMethods::warnings(db: $methods, texts: ['<p>{apayment}</p>', '<p>{apayment show=label}</p>'])), ['COM_ALFA_PAGESECTION_METHODS_NONE_SHOWN_PAYMENT#2:COM_ALFA_PAYMENTS_FORM_LBL_SHOW_ON_PRODUCT']);
    is_same('[ST3] ★ a method by number: missing, not published, plugin off (named by its number without a name), each once; one whose switch for the product page is No says nothing, the page showing it', $texts(SectionMethods::warnings(db: $methods, texts: ['<p>{apayment 9} {apayment 3} {apayment 4} {apayment 1}</p>', '<p>{apayment 3}</p>'])), [
        'COM_ALFA_PAGESECTION_METHOD_MISSING_PAYMENT:{apayment 9}|9',
        'COM_ALFA_PAGESECTION_METHOD_UNPUBLISHED:{apayment 3}|Bank transfer',
        'COM_ALFA_PAGESECTION_METHOD_PLUGIN_OFF:{apayment 4}|#4',
    ]);
    is_same('[ST3] a method the product pages show says nothing, and neither does a kind one of whose methods they show', SectionMethods::warnings(db: $methods, texts: ['<p>{ashipping 5}</p><p>{ashipping}</p>']), []);
    is_same('[ST3] ★ no shipping method published with its plugin on: the whole kind says so, with the list of its kind', SectionMethods::warnings(db: new TableRows(['#__alfa_shipments' => [['id' => 7, 'state' => 0, 'type' => 'courier', 'show_on_product' => 1, 'name' => 'Courier']]]), texts: ['<p>{ashipping show=label}</p>']), [['text' => 'COM_ALFA_PAGESECTION_METHODS_NONE_SHIPMENT', 'link' => 'index.php?option=com_alfa&view=shipments', 'list' => 'COM_ALFA_PAGESECTION_METHODS_LIST_SHIPMENT']]);

    // [ST4] The template's pages: a child template over its parent.
    $write = static function (string $file, string $text) use ($site): void {
        @mkdir(\dirname($site . '/' . $file), 0777, true);
        file_put_contents($site . '/' . $file, $text);
    };
    $child = 'templates/child/html/com_alfa/item/';
    $parent = 'templates/parent/html/com_alfa/item/';
    $write($child . 'default.php', "<?php echo LayoutHelper::render('item.sections', \$sections); echo Surface::render(\$item, ItemSurface::Price); ?>");
    $write($child . 'default_buy.php', '<?php echo Surface::render($item, ItemSurface::NearAddToCart); ?>');
    $write($parent . 'default.php', '<?php echo Surface::render($item, ItemSurface::Title); ?>');
    $write($parent . 'default_extra.php', '<?php echo Surface::render($item, ItemSurface::ShortDescription); ?>');
    $write($parent . 'compact.php', '<?php foreach (PageSections::collect($item) as $section) {} echo Surface::render($item, ItemSurface::Title); ?>');
    $write($parent . 'compact_side.php', '<?php echo Surface::render($item, ItemSurface::Price); ?>');
    \Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper::$templates = ['child', 'parent'];

    $pages = SectionTemplateCheck::pages();
    is_same('[ST4] ★ each layout once, the child\'s before the parent\'s; a part is not a page', array_map(static fn (array $page): string => $page['file'], $pages), ['compact' => $parent . 'compact.php', 'default' => $child . 'default.php']);
    $prints = static fn (string $layout): array => array_values(array_map(static fn (PageSectionPlacement $placement): string => $placement->value, array_filter(PageSectionPlacement::cases(), static fn (PageSectionPlacement $placement): bool => SectionTemplateCheck::prints(text: $pages[$layout]['text'], placement: $placement))));
    is_same('[ST4] ★ the places a page prints, its parts in either folder included: the sections (and the description with them), each other place by its slot', [$prints('default'), $prints('compact')], [
        ['sections', 'price', 'short-description', 'full-description', 'near-add-to-cart'],
        ['sections', 'title', 'price', 'full-description'],
    ]);
    $gaps = static fn (array $placements): array => array_map(static fn (array $gap): array => [$gap['file'], array_map(static fn (PageSectionPlacement $placement): string => $placement->value, $gap['places'])], SectionTemplateCheck::gaps(placements: $placements));
    is_same('[ST4] ★ the pages that leave a place out, each with the places it leaves out', [
        $gaps([PageSectionPlacement::Sections, PageSectionPlacement::Price]),
        $gaps([PageSectionPlacement::Title]),
        $gaps([PageSectionPlacement::ShortDescription, PageSectionPlacement::NearAddToCart, PageSectionPlacement::Specifications]),
    ], [
        [],
        [[$child . 'default.php', ['title']]],
        [[$parent . 'compact.php', ['short-description', 'near-add-to-cart', 'specifications']], [$child . 'default.php', ['specifications']]],
    ]);
    is_same('[ST4] the gaps in words: the file, then the places by their names', SectionTemplateCheck::lines(gaps: SectionTemplateCheck::gaps(placements: [PageSectionPlacement::Title])), ['COM_ALFA_PAGESECTION_TEMPLATE_LEAVES_OUT:' . $child . 'default.php|COM_ALFA_PAGESECTION_PLACEMENT_TITLE']);
    \Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper::$templates = ['plain'];
    is_same('[ST4] a template without overrides of the product page leaves nothing out', [SectionTemplateCheck::pages(), SectionTemplateCheck::gaps(placements: PageSectionPlacement::cases())], [[], []]);
    \Alfa\Component\Alfa\Administrator\Helper\PluginLayoutHelper::$templates = ['child', 'parent'];

    // [ST5] The notice follows the published sections.
    $published = static function (array $placements): void {
        PageSectionRecords::forget();
        (new \ReflectionProperty(CategoryScope::class, 'parents'))->setValue(null, [3 => 0, 7 => 3, 20 => 0, 21 => 20, 30 => 0]);
        (new \ReflectionProperty(PageSectionRecords::class, 'published'))->setValue(null, ['en_gb' => array_map(static fn (string $placement): array => ['placement' => $placement], $placements)]);
        ConditionNotice::$calls = [];
        NotificationHelper::$pushed = [];
    };
    $published(['title', 'near-add-to-cart', 'sections', 'title']);
    SectionTemplateCheck::notify(db: $methods);
    is_same('[ST5] ★ the facts: file:place for each place of a published section a page leaves out, under the notice\'s key', ConditionNotice::$calls, [['alfa.sections.template', [$parent . 'compact.php:near-add-to-cart', $child . 'default.php:title']]]);
    is_same('[ST5] its words name each page and the places it leaves out, in the setup group, opening the sections list', [
        NotificationHelper::$pushed[0]['options']['message']['sentences'] ?? null,
        NotificationHelper::$pushed[0]['options']['group'] ?? null,
        NotificationHelper::$pushed[0]['options']['url'] ?? null,
    ], [
        [
            ['k' => 'COM_ALFA_NOTIFY_SECTIONS_TEMPLATE_MESSAGE', 'a' => []],
            ['k' => 'COM_ALFA_PAGESECTION_TEMPLATE_LEAVES_OUT', 'a' => [$parent . 'compact.php', ['list' => [['k' => 'COM_ALFA_PAGESECTION_PLACEMENT_NEAR_ADD_TO_CART', 'a' => []]], 'sep' => ', ']]],
            ['k' => 'COM_ALFA_PAGESECTION_TEMPLATE_LEAVES_OUT', 'a' => [$child . 'default.php', ['list' => [['k' => 'COM_ALFA_PAGESECTION_PLACEMENT_TITLE', 'a' => []]], 'sep' => ', ']]],
        ],
        'setup',
        'index.php?option=com_alfa&view=pagesections',
    ]);
    $published(['sections', 'price']);
    SectionTemplateCheck::notify(db: $methods);
    is_same('[ST5] ★ no published section at a place a page leaves out: no facts, nothing pushed (the notice is withdrawn)', [ConditionNotice::$calls, NotificationHelper::$pushed], [[['alfa.sections.template', []]], []]);

    // [ST6] The one judge of a method.
    $open = ['categories' => '0', 'manufacturers' => '0', 'usergroups' => '0', 'users' => '0', 'places' => '0', 'excluded_categories' => '', 'show_on_product' => 1];
    $shipping = [
        1 => (object) (['id' => 1, 'name' => 'Courier'] + $open),
        2 => (object) (['id' => 2, 'name' => 'Clothes van', 'categories' => '3'] + $open),
        3 => (object) (['id' => 3, 'name' => 'No gift cards', 'excluded_categories' => '20'] + $open),
        4 => (object) (['id' => 4, 'name' => 'Acme only', 'manufacturers' => '9'] + $open),
        5 => (object) (['id' => 5, 'name' => 'Wholesale freight', 'usergroups' => '8'] + $open),
        6 => (object) (['id' => 6, 'name' => 'Maria\'s', 'users' => '42'] + $open),
        7 => (object) (['id' => 7, 'name' => 'Not on the list'] + $open),
        8 => (object) (['id' => 8, 'name' => 'Two reasons', 'categories' => '3', 'manufacturers' => '9'] + $open),
    ];
    (new \ReflectionProperty(AlfaHelper::class, 'loaded'))->setValue(null, ['shipment' => $shipping]);

    // A digital gift card of manufacturer 5, shipped only with the methods its own shipping list names and paid with
    // the one its own payment list names.
    $card = (object) ['categories' => [21 => []], 'manufacturers' => [5 => []], 'shipment_scope' => (object) ['item' => [1, 2, 3, 4, 5, 6, 8], 'combinations' => []],
        'payment_scope' => (object) ['item' => [7], 'combinations' => []]];
    $line = ProductMethods::line($card);
    is_same('[ST6] the product as one line: its categories, its manufacturers, its own shipping and payment lists', $line, ['categories' => [21], 'manufacturers' => [5], 'shipments' => [1, 2, 3, 4, 5, 6, 8], 'payments' => [7]]);

    $offered = static fn (array $groups): array => array_keys(AlfaHelper::getFilteredMethods(categories: [], manufacturers: [], usergroups: $groups, userId: 0, baseTable: 'shipment', lines: [$line]));
    $refusing = static fn (array $groups): array => array_map(static fn (object $method): array => AlfaHelper::methodRefusals(method: $method, baseTable: 'shipment', lines: [$line], usergroups: $groups, userId: 0), $shipping);
    $judgedFree = static fn (array $groups): array => array_keys(array_filter($refusing($groups), static fn (array $codes): bool => $codes === []));
    is_same('[ST6] ★ the lists offer exactly the methods the judge refuses nothing: a visitor not logged in, then a customer of Wholesale', [$offered([1, 9]), $judgedFree([1, 9]), $offered([1, 2, 8]), $judgedFree([1, 2, 8])], [[1], [1], [1, 5], [1, 5]]);
    is_same('[ST6] ★ every reason of each method, in the order judged', $refusing([1, 9]), [
        1 => [],
        2 => [AlfaHelper::REFUSED_CATEGORIES],
        3 => [AlfaHelper::REFUSED_CATEGORIES],
        4 => [AlfaHelper::REFUSED_MANUFACTURERS],
        5 => [AlfaHelper::REFUSED_USERGROUPS],
        6 => [AlfaHelper::REFUSED_USERS],
        7 => [AlfaHelper::REFUSED_ITEM],
        8 => [AlfaHelper::REFUSED_MANUFACTURERS, AlfaHelper::REFUSED_CATEGORIES],
    ]);

    // The payment methods, judged on the same line: its own payment list names Pay at the shop (7) alone.
    $paying = [
        7 => (object) (['id' => 7, 'name' => 'Pay at the shop'] + $open),
        9 => (object) (['id' => 9, 'name' => 'Card'] + $open),
    ];
    (new \ReflectionProperty(AlfaHelper::class, 'loaded'))->setValue(null, ['shipment' => $shipping, 'payment' => $paying]);
    is_same('[ST6] ★ a payment method the product\'s own payment list leaves out is refused for it by the same judge: the lists offer the one it names', [
        array_keys(AlfaHelper::getFilteredMethods(categories: [], manufacturers: [], usergroups: [1, 9], userId: 0, baseTable: 'payment', lines: [$line])),
        array_map(static fn (object $method): array => AlfaHelper::methodRefusals(method: $method, baseTable: 'payment', lines: [$line], usergroups: [1, 9], userId: 0), $paying),
    ], [[7], [7 => [], 9 => [AlfaHelper::REFUSED_ITEM]]]);

    $names = new TableRows([
        '#__alfa_categories_en_gb' => [['id' => 3, 'name' => 'Clothes'], ['id' => 7, 'name' => 'Knitwear'], ['id' => 20, 'name' => 'Gift cards'], ['id' => 21, 'name' => 'Digital'], ['id' => 30, 'name' => 'Furniture']],
        '#__alfa_manufacturers_en_gb' => [['id' => 9, 'name' => 'Acme'], ['id' => 5, 'name' => 'Other']],
        '#__usergroups' => [['id' => 8, 'name' => 'Wholesale']],
        '#__users' => [['id' => 42, 'name' => 'Maria']],
    ]);
    $reasons = new \ReflectionMethod(SectionTrial::class, 'methodReasons');
    $why = static fn (array $flags, ?object $loaded): array => $reasons->invoke(null, $names, 'shipment', $flags + ['id' => (int) ($loaded->id ?? 0), 'name' => 'x', 'published' => true, 'available' => true, 'show_on_product' => true], $loaded, $line, new User(), [1, 9], 'en_gb');
    $payingWhy = $reasons->invoke(null, $names, 'payment', ['id' => 9, 'name' => 'x', 'published' => true, 'available' => true, 'show_on_product' => true], $paying[9], $line, new User(), [1, 9], 'en_gb');
    is_same('[ST6] ★ and the trial words it as the payment list\'s, not the shipping list\'s', $payingWhy, ['COM_ALFA_PAGESECTION_TRIAL_PAYMENT_ITEM']);
    is_same('[ST6] ★ each reason in words, with what the method names: the categories it serves, those it does not deliver, its manufacturers, groups and customers, the product\'s own list', array_map(static fn (int $id): array => $why([], $shipping[$id]), [2, 3, 4, 5, 6, 7, 8]), [
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_CATEGORIES:Clothes'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_EXCLUDED:Gift cards'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_MANUFACTURERS:Acme'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_GROUPS:Wholesale'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_USERS:Maria'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_ITEM'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_MANUFACTURERS:Acme', 'COM_ALFA_PAGESECTION_TRIAL_METHOD_CATEGORIES:Clothes'],
    ]);
    is_same('[ST6] ★ not published, its plugin off, not shown on the product page: said first, the storefront having no such method to judge', [
        $why(['published' => false], null),
        $why(['available' => false, 'show_on_product' => false], null),
    ], [
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_UNPUBLISHED'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_PLUGIN_OFF', 'COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_SHOWN:COM_ALFA_PAYMENTS_FORM_LBL_SHOW_ON_PRODUCT'],
    ]);
    is_same('[ST6] a row named that has no name is named by its number', $why([], (object) (['id' => 1, 'manufacturers' => '77'] + $open)), ['COM_ALFA_PAGESECTION_TRIAL_METHOD_MANUFACTURERS:#77']);
    $whyByNumber = static fn (array $flags): array => $reasons->invoke(null, $names, 'shipment', $flags + ['id' => 0, 'name' => 'x', 'published' => true, 'available' => true, 'show_on_product' => true], null, $line, new User(), [1, 9], 'en_gb', false);
    is_same('[ST6] ★ a method the text names by its number: its switch for the product page is no reason (R2), the others are', [
        $whyByNumber(['show_on_product' => false]), $whyByNumber(['available' => false, 'show_on_product' => false]),
    ], [['COM_ALFA_PAGESECTION_TRIAL_METHOD_NOT_OFFERED'], ['COM_ALFA_PAGESECTION_TRIAL_METHOD_PLUGIN_OFF']]);

    // [ST7] The trial's visitor and section.
    $levels = new TableRows(['#__viewlevels' => [
        ['id' => 1, 'rules' => '[1]'], ['id' => 2, 'rules' => '[6,2,8]'], ['id' => 3, 'rules' => '[3,4,5,7]'], ['id' => 5, 'rules' => '[9]'], ['id' => 6, 'rules' => '[8]'],
    ]]);
    $guest = SectionTrialVisitor::of(db: $levels, groupId: 0);
    is_same('[ST7] ★ a visitor not logged in is Joomla\'s guest', [$guest::class, (int) $guest->id, (int) $guest->guest], [User::class, 0, 1]);
    $wholesale = SectionTrialVisitor::of(db: $levels, groupId: 8);
    is_same('[ST7] ★ a group\'s customer: no account, logged in, the group\'s line, the levels whose rules hold one of it with Public', [(int) $wholesale?->id, (int) $wholesale?->guest, $wholesale?->getAuthorisedGroups(), $wholesale?->getAuthorisedViewLevels()], [0, 0, [1, 2, 8], [1, 2, 6]]);
    is_same('[ST7] a group that does not exist is no visitor', SectionTrialVisitor::of(db: $levels, groupId: 99), null);

    $postedSection = [
        'id' => '12', 'section_key' => ' Fast Delivery ', 'title_en_gb' => 'Delivery', 'title_el_gr' => 'Αποστολή', 'body_en_gb' => '<p>{ashipping}</p>', 'placement' => 'price', 'state' => '1', 'access' => '2',
        'publish_up' => '2026-12-01 08:00:00', 'publish_down' => '', 'with_subcategories' => '0', 'categories' => ['3', '0', '3'], 'excluded_categories' => ['20'],
    ];
    is_same('[ST7] ★ the posted section, filtered: its key as the page writes keys, its texts in the language tried and in the default one, its dates as filtered (UTC), none for an empty one, its categories as numbers once', SectionTrial::sectionOf(data: $postedSection, language: 'el_gr'), [
        'id' => 12, 'key' => 'fast-delivery', 'placement' => 'price', 'state' => 1, 'access' => 2, 'publish_up' => '2026-12-01 08:00:00', 'publish_down' => null,
        'with_subcategories' => false, 'categories' => [3], 'excluded' => [20], 'title' => 'Αποστολή', 'body' => '',
        'default_title' => 'Delivery', 'default_body' => '<p>{ashipping}</p>',
    ]);
    is_same('[ST7] tried in the default language, its texts are the default\'s twice', array_intersect_key(SectionTrial::sectionOf(data: $postedSection, language: 'en_gb'), ['title' => 0, 'body' => 0, 'default_title' => 0, 'default_body' => 0]), [
        'title' => 'Delivery', 'body' => '<p>{ashipping}</p>', 'default_title' => 'Delivery', 'default_body' => '<p>{ashipping}</p>',
    ]);
    is_same('[ST7] a placement no writer stores reads as the sections under the product, as the page reads it', SectionTrial::sectionOf(data: ['placement' => 'nowhere', 'access' => '1'], language: 'en_gb')['placement'], 'sections');

    // [ST8] The task and the page, read as text.
    $controller = $read['PagesectionController'];
    // A method found by its name, from its declaration to the next one: a method renamed or gone is a failure here,
    // never the whole file read in its place (which other methods could make pass).
    $declared = '~\n    (?:(?:public|protected|private|static|final|abstract) )*function ';
    $methodBody = static function (string $source, string $name) use ($declared): ?string {
        if (preg_match($declared . preg_quote($name, '~') . '\(~', $source, $found, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $found[0][1];
        $next = preg_match($declared . '~', $source, $match, PREG_OFFSET_CAPTURE, $start + \strlen($found[0][0])) === 1 ? $match[0][1] : \strlen($source);

        return substr($source, $start, $next - $start);
    };
    $trialTask = $methodBody($controller, 'trial');
    is_same('[ST8] ★ the task filters the posted section as a save does, then the texts per language, under its token and the section rights', $trialTask === null ? 'trial(): not found' : [
        str_contains($trialTask, 'MultilingualHelper::mergeValidatedFormData((array) $form->filter($posted), $posted, $form)'),
        str_contains($trialTask, "\$this->requireToken('post', postOnly: true);"),
        str_contains($trialTask, "AlfaHelper::can(section: 'pagesections', action: 'edit')"),
    ], [true, true, true]);
    $trialService = (string) file_get_contents((new \ReflectionClass(SectionTrial::class))->getFileName());
    is_same('[ST8] ★ the storefront\'s product model, read for the visitor without the fields\' plugins, in the language tried, the content texts weighed as the storefront weighs them, both put back after', [
        str_contains($trialService, "Models::create(SiteItemModel::class, ['ignore_request' => true])"),
        str_contains($trialService, "setState('plugin.layouts', false)"),
        str_contains($trialService, 'setCurrentUser($visitor)'),
        (bool) preg_match('/setContentLanguage\(\$language\);\s*\n\s*\$storefront = MultilingualHelper::readAsStorefront\(true\);\s*\n\s*try \{.*\} finally \{\s*PageProduct::set\(\$pageProduct\);\s*MultilingualHelper::readAsStorefront\(\$storefront\);\s*MultilingualHelper::setContentLanguage\(\$override\);/s', $trialService),
    ], [true, true, true, true]);
    is_same('[ST8] ★ the methods\' rows the page\'s view collects (MethodSurfaces::collect()), no plugin asked, so a section of {ashipping} draws the block as the page does; the drawn body settled as the page settles its output, its sign gone', [
        str_contains($trialService, '$item->surfaces = new SurfaceMap(MethodSurfaces::collect('),
        (bool) preg_match('/ask: static function \(string \$group, string \$type, object \$event\): void \{\s*\},/', $trialService),
        str_contains($trialService, '$body = $raw === \'\' ? \'\' : PageSections::settle('),
        str_contains($trialService, 'block: static fn (string $variable): string => \'\','),
    ], [true, true, true, true]);
    is_same('[ST8] ★ the product model judges the catalogue\'s access lists for its visitor, never the application\'s identity', [
        substr_count($read['ItemModel'], '$this->accessPolicy()->apply'),
        str_contains($read['ItemModel'], 'new CatalogAccessPolicy()'),
        str_contains($read['ItemModel'], 'new CatalogAccessPolicy(userId: (int) $user->id, groups:'),
    ], [2, false, true]);
    is_same('[ST8] the form\'s script asks again when the placement changes, and posts the editors\' texts', [
        str_contains($read['SectionVariablesScript'], "'jform[placement]'"),
        str_contains($read['SectionVariablesScript'], 'editors.instances[editorId].getValue()'),
    ], [true, true]);
    is_same('[ST8] ★ the page\'s own words are the storefront\'s (a section of {ashipping} alone is titled with the buy box\'s heading, not its key), the administrator\'s put back over them, before the product is read', (bool) preg_match('/->load\(\'com_alfa\', JPATH_SITE\);\s*\n\s*\$words->load\(\'com_alfa\', JPATH_ADMINISTRATOR, null, true\);.*self::item\(/s', $trialService), true);

    // [ST9] A product only for some.
    $people = new TableRows([
        '#__usergroups' => [['id' => 8, 'name' => 'Super Users'], ['id' => 9, 'name' => 'Wholesale']],
        '#__users' => [['id' => 41, 'name' => 'Nikos'], ['id' => 42, 'name' => 'anna'], ['id' => 43, 'name' => 'Maria'], ['id' => 44, 'name' => 'Zoe'], ['id' => 45, 'name' => 'Bill']],
        '#__alfa_categories_en_gb' => [['id' => 3, 'name' => 'Clothes'], ['id' => 20, 'name' => 'Gift cards']],
    ]);
    $refusals = new \ReflectionMethod(SectionTrial::class, 'audienceRefusals');
    $list = static fn (string $from, array $ids, bool $admits): array => ['from' => $from, 'ids' => $ids, 'admits' => $admits];
    $open = $list('none', [], true);
    is_same('[ST9] ★ its own user groups, by title, and the visitor not in them (the owner\'s Super Users product)', $refusals->invoke(null, $people, ['category' => 3, 'users' => $open, 'groups' => $list('own', [8], false)], 'Not logged in', 'en_gb'), [
        'COM_ALFA_PAGESECTION_TRIAL_OWN_GROUPS:Super Users|Not logged in',
    ]);
    is_same('[ST9] ★ its main category\'s user groups, the category by name', $refusals->invoke(null, $people, ['category' => 3, 'users' => $open, 'groups' => $list('category', [9, 8], false)], 'Registered', 'en_gb'), [
        'COM_ALFA_PAGESECTION_TRIAL_CATEGORY_GROUPS:Clothes|Super Users, Wholesale|Registered',
    ]);
    is_same('[ST9] ★ its own customers by name, in name order, three then how many more; one with no name by its number', $refusals->invoke(null, $people, ['category' => 3, 'users' => $list('own', [41, 42, 43, 44, 45, 77], false), 'groups' => $open], 'Wholesale', 'en_gb'), [
        'COM_ALFA_PAGESECTION_TRIAL_OWN_USERS:COM_ALFA_PAGESECTION_TRIAL_MORE:#77, anna, Bill|3|Wholesale',
    ]);
    is_same('[ST9] both lists refusing: the groups first, then the customers, of the main category', $refusals->invoke(null, $people, ['category' => 20, 'users' => $list('category', [43], false), 'groups' => $list('category', [9], false)], 'Not logged in', 'en_gb'), [
        'COM_ALFA_PAGESECTION_TRIAL_CATEGORY_GROUPS:Gift cards|Wholesale|Not logged in',
        'COM_ALFA_PAGESECTION_TRIAL_CATEGORY_USERS:Gift cards|Maria|Not logged in',
    ]);
    is_same('[ST9] lists that admit him, or a product that does not exist, say nothing', [
        $refusals->invoke(null, $people, ['category' => 3, 'users' => $open, 'groups' => $list('own', [8], true)], 'Super Users', 'en_gb'),
        $refusals->invoke(null, $people, null, 'Not logged in', 'en_gb'),
    ], [[], []]);
    $policySource = (string) file_get_contents(\dirname((new \ReflectionClass(SectionTrial::class))->getFileName()) . '/CatalogAccessPolicy.php');
    is_same('[ST9] ★ the lists are the catalogue\'s own: the queries and the one product\'s answer read the same two conditions, the trial asks them and no second rule', [
        str_contains($policySource, 'foreach ($this->itemDimensions(alias: $alias) as $condition) {'),
        str_contains($policySource, "\$dimensions = \$this->itemDimensions(alias: 'a');"),
        substr_count($policySource, "ownTable:   '#__alfa_items_usergroups'"),
        str_contains($trialService, 'self::audienceRefusals(db: $db, audience: $policy->itemAudience($itemId), visitorName: $visitorName, language: $language)'),
        str_contains($trialService, 'PRODUCT_RESTRICTED'),
    ], [true, true, 1, true, false]);

    // [ST10] The language tried.
    $texts = new \ReflectionMethod(SectionTrial::class, 'textReasons');
    $why = static fn (string $language, string $title, bool $hasText, bool $shows, bool $fallsBack, bool $defaultHasText): array => $texts->invoke(null, $language, $title, $hasText, $shows, $fallsBack, $defaultHasText);
    is_same('[ST10] ★ a Greek text only, tried in English, the Options leaving a missing translation empty: no text in English, and why the Greek does not stand in (section 164)', $why('el_gr', 'Δώρο', false, false, false, true), [
        'COM_ALFA_PAGESECTION_TRIAL_NO_TEXT:Greek', 'COM_ALFA_PAGESECTION_TRIAL_NO_TEXT_OPTION:English|COM_ALFA_CONFIG_MISSING_TEXT_TRANSLATION_EMPTY',
    ]);
    is_same('[ST10] ★ no text in either language weighed, or in the default language tried: said so, never its variables', [
        $why('el_gr', 'Δώρο', false, false, true, false), $why('en_gb', 'Gift', false, false, true, false), $why('el_gr', 'Δώρο', false, false, false, false),
    ], [['COM_ALFA_PAGESECTION_TRIAL_NO_TEXT_EITHER:Greek|English'], ['COM_ALFA_PAGESECTION_TRIAL_NO_TEXT:English'], ['COM_ALFA_PAGESECTION_TRIAL_NO_TEXT:Greek']]);
    is_same('[ST10] no title names the languages weighed', [$why('el_gr', '', true, false, true, true), $why('en_gb', '', true, false, true, true)], [
        ['COM_ALFA_PAGESECTION_TRIAL_NO_TITLE_EITHER:Greek|English'], ['COM_ALFA_PAGESECTION_TRIAL_NO_TITLE:English'],
    ]);
    is_same('[ST10] ★ only a text whose variables show nothing is blamed on them; one that shows says nothing', [$why('el_gr', 'Δώρο', true, false, false, true), $why('el_gr', 'Δώρο', true, true, false, true)], [['COM_ALFA_PAGESECTION_TRIAL_EMPTY'], []]);
    $helperSource = (string) @file_get_contents(\dirname(__DIR__, 2) . '/administrator/src/Helper/MultilingualHelper.php') ?: (string) @file_get_contents($docroot . '/administrator/components/com_alfa/src/Helper/MultilingualHelper.php');
    $formSource = (string) @file_get_contents(\dirname(__DIR__, 2) . '/administrator/forms/pagesection.xml') ?: (string) @file_get_contents($docroot . '/administrator/components/com_alfa/forms/pagesection.xml');
    $answerLayout = (string) @file_get_contents(\dirname(__DIR__, 2) . '/administrator/layouts/pagesection/trial.php') ?: (string) @file_get_contents($docroot . '/administrator/components/com_alfa/layouts/pagesection/trial.php');
    $trialSource = (string) @file_get_contents(\dirname(__DIR__, 2) . '/administrator/src/Service/Catalog/SectionTrial.php') ?: (string) @file_get_contents($docroot . '/administrator/components/com_alfa/src/Service/Catalog/SectionTrial.php');
    $trialScript = (string) @file_get_contents(\dirname(__DIR__, 2) . '/media/js/admin/section-trial.js') ?: (string) @file_get_contents($docroot . '/media/com_alfa/js/admin/section-trial.js');
    is_same('[ST10] ★ the task reads the popup\'s Language (the editor tab open when it was opened, chosen at first), the section and the page in it; the answer names it on a line of its own', [
        str_contains($trialTask ?? '', "\$language = SectionTrial::language(posted: (string) (\$posted['trial_language'] ?? ''));"),
        str_contains($trialTask ?? '', 'SectionTrial::sectionOf(data: $data, language: $language)'),
        str_contains($trialTask ?? '', 'visitorName: $visitorName, language: $language)'),
        str_contains($formSource, 'name="trial_language"'),
        str_contains($answerLayout, "Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_WHO', \$esc(\$displayData['product']), \$esc(\$displayData['visitor']))"),
        str_contains($answerLayout, "Text::sprintf('COM_ALFA_PAGESECTION_TRIAL_LANGUAGE_IS', \$esc(\$displayData['language']))"),
        str_contains($trialScript, "data.set('trial_language'"),
        (bool) preg_match('/opener\.addEventListener\(\'click\', \(\) => \{\s*const open = openLanguage\(\);/', $trialScript),
    ], [true, true, true, true, true, true, false, true]);
    is_same('[ST10] the storefront\'s reading pinned while the page is stood, the Options then deciding; a language the site has not, or none, is the default', [
        (bool) preg_match('/function contentTextFallsBack\(\): bool\s*\{\s*if \(self::\$storefrontReading\) \{\s*return self::optionShowsDefault\(\);/', $helperSource),
        str_contains($trialSource, ': MultilingualHelper::getDefaultLanguageTag();'),
        str_contains($trialSource, 'getLanguage()->getTag()'),
        is_file(\dirname(__DIR__, 2) . '/administrator/src/Field/SectiontriallanguageField.php') || is_file($docroot . '/administrator/components/com_alfa/src/Field/SectiontriallanguageField.php'),
    ], [true, true, false, true]);

    // [ST11] Nothing under the reasons of a section not shown.
    $judgeAt = strpos($trialSource, 'private static function judge(');
    $judgeBody = $judgeAt === false ? '' : substr($trialSource, $judgeAt, (int) strpos($trialSource, "\n    }\n", $judgeAt) - $judgeAt);
    $decided = strpos($judgeBody, "\$answer['reasons'] = \$reasons;\n\n        if (!\$answer['shown']) {\n            return \$answer;\n        }");
    $after = static fn (string $needle): bool => $decided !== false && ($at = strpos($judgeBody, $needle)) !== false && $at > $decided;
    is_same('[ST11] ★ the trial decides first and returns the reasons alone: the title, the body, the methods and the notes only for a section shown', [
        $decided !== false,
        $after("\$answer['title'] = \$standing['title'];"),
        $after("\$answer['body'] = \$body;"),
        $after('self::methods(db: $db'),
        $after("Text::_('COM_ALFA_PAGESECTION_TRIAL_PRODUCT_TEXT')"),
        $after("Text::_('COM_ALFA_PAGESECTION_TRIAL_PLUGIN_TAGS')"),
    ], [true, true, true, true, true, true]);
    $layoutFile = is_file(\dirname(__DIR__, 2) . '/administrator/layouts/pagesection/trial.php') ? \dirname(__DIR__, 2) . '/administrator/layouts/pagesection/trial.php' : $docroot . '/administrator/components/com_alfa/layouts/pagesection/trial.php';
    $drawAnswer = static function (array $displayData) use ($layoutFile): string {
        ob_start();
        include $layoutFile;

        return (string) ob_get_clean();
    };
    $answerOf = static fn (bool $shown, string $title, string $body): array => [
        'product' => 'Mug', 'visitor' => 'Not logged in', 'language' => 'English', 'opened' => true, 'shown' => $shown,
        'reasons' => $shown ? [] : ['COM_ALFA_PAGESECTION_TRIAL_NO_TEXT:English'], 'title' => $title, 'body' => $body, 'methods' => [], 'notes' => [],
        'code' => ['id' => 164, 'code' => '{asection 164}', 'call' => 'PageSections::one($this->item, 164)'], 'manual' => false,
    ];
    $notShown = $drawAnswer($answerOf(false, 'κειμενο ενοτητα', ''));
    $shown = $drawAnswer($answerOf(true, 'Delivery', '<p>In 2 days.</p>'));
    is_same('[ST11] ★ the popup draws the card only when the page shows the section: not shown, nothing under the reasons, its bare title never (section 164)', [
        str_contains($notShown, 'κειμενο ενοτητα'),
        str_contains($notShown, 'class="card'),
        // Under the alert, which holds the verdict and the reasons and closes at its first </div>: nothing.
        trim(substr($notShown, (int) strpos($notShown, '</div>') + \strlen('</div>'))),
        str_contains($shown, 'class="card card-body small mb-2"') && str_contains($shown, 'Delivery') && str_contains($shown, '<p>In 2 days.</p>'),
    ], [false, false, '', true]);

    // [ST12] The names in the language tried.
    $named = new TableRows([
        '#__alfa_categories_en_gb' => [['id' => 3, 'name' => 'Clothes'], ['id' => 20, 'name' => 'Gift cards'], ['id' => 21, 'name' => 'Digital']],
        '#__alfa_categories_el_gr' => [['id' => 3, 'name' => 'Ρούχα'], ['id' => 20, 'name' => 'Δωροκάρτες'], ['id' => 21, 'name' => '']],
        '#__alfa_manufacturers_en_gb' => [['id' => 9, 'name' => 'Acme']],
        '#__alfa_manufacturers_el_gr' => [['id' => 9, 'name' => 'Άκμε']],
    ]);
    $inGreek = static fn (object $loaded, string $language): array => $reasons->invoke(null, $named, 'shipment', ['id' => (int) $loaded->id, 'name' => 'x', 'published' => true, 'available' => true, 'show_on_product' => true], $loaded, $line, new User(), [1, 9], $language);
    is_same('[ST12] ★ tried in Greek, the categories a method serves or does not deliver and its manufacturers are named in Greek; in English, in English', [
        $inGreek($shipping[2], 'el_gr'), $inGreek($shipping[3], 'el_gr'), $inGreek($shipping[4], 'el_gr'), $inGreek($shipping[3], 'en_gb'),
    ], [
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_CATEGORIES:Ρούχα'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_EXCLUDED:Δωροκάρτες'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_MANUFACTURERS:Άκμε'],
        ['COM_ALFA_PAGESECTION_TRIAL_METHOD_EXCLUDED:Gift cards'],
    ]);
    $categoryNames = new \ReflectionMethod(SectionTrial::class, 'categoryNames');
    $listed = new \ReflectionMethod(SectionTrial::class, 'list');
    is_same('[ST12] ★ a category without a Greek name is named in the default language, one with neither by its number', [
        $listed->invoke(null, $categoryNames->invoke(null, $named, [21, 20, 99], 'el_gr'), [21, 20, 99]),
        $listed->invoke(null, $categoryNames->invoke(null, $named, [21, 20], 'en_gb'), [21, 20]),
    ], ['Digital, Δωροκάρτες, #99', 'Digital, Gift cards']);
    is_same('[ST12] ★ the section\'s categories and Except in, and the main category of a product only for some, are named in the language tried', [
        substr_count($trialSource, "self::categoryNames(db: \$db, ids: \$refusal['"),
        str_contains($trialSource, 'self::categoryNames(db: $db, ids: [$category], language: $language)'),
        str_contains($trialSource, 'productClosed(db: $db, itemId: $itemId, groups: $groups, visitorName: $visitorName, now: ActiveDateCondition::now(), language: $language)'),
        str_contains($trialSource, 'RecordPickerPolicy::categoryNames'),
    ], [2, true, true, false]);

    // The suite's site is taken away.
    require_once \dirname(__DIR__) . '/harness/ProcessEnd.php';
    ProcessEnd::removeTree($site);

    echo "  {$pass}/" . ($pass + $fail) . " passed\n";
    exit($fail === 0 ? 0 : 1);
}

namespace Joomla\CMS\Language {
    /** Text answers the key, and its values after it: KEY:value|value; a count after #. */
    final class Text
    {
        public static function _(string $key): string
        {
            return $key;
        }

        public static function sprintf(string $key, mixed ...$values): string
        {
            return $key . ':' . implode('|', array_map('strval', $values));
        }

        public static function plural(string $key, int $count, mixed ...$values): string
        {
            return $key . '#' . $count . ($values === [] ? '' : ':' . implode('|', array_map('strval', $values)));
        }
    }
}

namespace Joomla\CMS\Router {
    /** The address as given. */
    final class Route
    {
        public static function _(string $url, bool $xhtml = true): string
        {
            return $url;
        }

        /** An address of the application named, as the administrator's screens build theirs: the address as given. */
        public static function link(string $client, string $url, bool $xhtml = true, int $tls = 0, bool $absolute = false): string
        {
            return $url;
        }
    }
}

namespace Alfa\Component\Alfa\Administrator\Helper {
    /** The shop's default language is English; the languages' tables are not joined. */
    final class MultilingualHelper
    {
        public static function getDefaultLanguageTag(): string
        {
            return 'en_gb';
        }

        public static function getCurrentLanguageTag(): string
        {
            return 'en_gb';
        }

        public static function buildLangFieldKey(string $field, string $tag): string
        {
            return $field . '_' . $tag;
        }

        /** A language named: English, Greek. */
        public static function languageName(string $langCode): string
        {
            return ['en_gb' => 'English', 'el_gr' => 'Greek'][$langCode] ?? $langCode;
        }

        public static function addMultilingualJoinToQuery(mixed $query, string $mainAlias, string $mainPrimaryColumn, string $langTableBase, string $langPrimaryColumn, array $fields): void
        {
        }
    }

    /** The default site template and its parent, as the arm gives them. */
    final class PluginLayoutHelper
    {
        /** @var list<string> */
        public static array $templates = [];

        public static function siteTemplates(): array
        {
            return self::$templates;
        }
    }

    /** The notifications: each push kept. */
    final class NotificationHelper
    {
        public const GROUP_SETUP = 'setup';

        /** @var list<array{key: string, title: mixed, options: array}> */
        public static array $pushed = [];

        public static function push(string $dedupKey, mixed $title, array $options = []): void
        {
            self::$pushed[] = ['key' => $dedupKey, 'title' => $title, 'options' => $options];
        }
    }

    /** A notification's words as their keys and values. */
    final class NotificationText
    {
        public static function key(string $key, mixed ...$args): array
        {
            return ['k' => $key, 'a' => array_values($args)];
        }

        public static function join(array $items, string $separator = ' '): array
        {
            return ['list' => array_values($items), 'sep' => $separator];
        }

        public static function of(string $key, mixed ...$args): array
        {
            return ['k' => $key, 'a' => array_values($args)];
        }

        public static function sentences(mixed ...$sentences): array
        {
            return ['sentences' => array_values($sentences)];
        }
    }
}

namespace Alfa\Component\Alfa\Administrator\Service\Setup {
    /** The notice's condition: each call kept, its notice pushed when it has facts. */
    final class ConditionNotice
    {
        /** @var list<array{0: string, 1: list<string>}> */
        public static array $calls = [];

        public static function follow(string $key, array $facts, callable $push, array $calm = []): void
        {
            self::$calls[] = [$key, $facts];

            if ($facts !== []) {
                $push();
            }
        }
    }
}

namespace Alfa\Component\Alfa\Administrator\Plugin {
    /** A plugin of a method's type. */
    final class PluginId
    {
        private function __construct(public readonly string $group, public readonly string $element)
        {
        }

        public static function from(string $group, string $element): self
        {
            if ($element === '') {
                throw new \InvalidArgumentException('No plugin.');
            }

            return new self($group, $element);
        }
    }

    /** The methods' plugins that are installed and switched on: all but gone. */
    final class AlfaPluginHelper
    {
        public static function get(): self
        {
            return new self();
        }

        public function isAvailable(PluginId $id): bool
        {
            return $id->element !== 'gone';
        }
    }
}

namespace Alfa\Component\Alfa\Site\Service\Pricing {
    /** A group's line: Public 1 > Registered 2 > Wholesale 8. */
    final class PriceContext
    {
        public static function groupLineage(int $groupId): array
        {
            return [8 => [1, 2, 8], 2 => [1, 2]][$groupId] ?? [];
        }
    }
}

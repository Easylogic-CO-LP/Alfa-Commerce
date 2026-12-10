<?php

/**
 * ONE REACH FOR A DISCOUNT RULE, A PAGE SECTION AND A LABEL, COUNTED BY ITS OWN LIST.
 * By the owner's ruling of 9 Dec the three share one design: one Reach button on the saved record's toolbar
 * (ReachButton, proved in tests/forms/toolbar-action-buttons-suite.php), one list in the shared window (the products
 * list's Reach layout, Reach), its count the list's own total, exact: no 2000+ and no second count. A page section's
 * products are those its page shows it on, so a product that hides it on its Sections tab is not among them, as the
 * section's Try on a product says. What is not shown automatically says so, with the way it is placed by hand.
 *
 *   [RC1] ★ one list for the three: the address of each kind is the products list's Reach layout alone in its
 *         document; the list drawn is the products list's own filter of the kind, fixed to the record and to the
 *         published products whatever filters the request sends, kept apart per record; the record's filter and the
 *         state leave the filter bar.
 *   [RC2] ★ the count is the list's own total: with 2345 products, past the 2000 the old count stopped at, the heading
 *         of each kind says 2345, the total the pages are made of; the database is asked for one count, the list's
 *         own, over the list's own condition; with a search the heading says how many match.
 *   [RC3] ★ a page section's products are those its page shows it on, run on SQLite with the real conditions: a
 *         product that hides it is left out of the form's count and of the Reach list, one whose row replaces it with
 *         its own text stays, a new section counts them all; the section's Try on a product (PageSections::section())
 *         says hidden for exactly the products left out.
 *   [RC4] ★ what is not shown automatically says so: a page section placed so applies to its products and shows only
 *         where its code {asection 9} or its call is put; a label with no card position, no page position or neither
 *         says where a template override prints it; on the section's form both sentences are drawn and the form's own
 *         stylesheet rule shows the one the Placement asks for; an own row of a product placed so says it shows only
 *         where it is printed, in Joomla's note on the row's own showon, and its note gives its ID, its code
 *         {asection own-5} and the call, with no stylesheet rule of its own.
 *   [RC5] the words of the Reach and of the forms are in the administrator's language file, plain: no dash, no ano
 *         teleia, no example.
 *
 * Joomla's administrator application, with a database that answers the test's records and counts and records every
 * statement, and SQLite in memory for the conditions run. Nothing is written to a shop and no stock moves.
 *
 *   php tests/admin/reach-suite.php joomla=/path/to/a/joomla/docroot
 *   cd <docroot> && php administrator/components/com_alfa/tests/admin/reach-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$adminLayouts = $installed ? $component . '/layouts' : $component . '/administrator/layouts';
$formsDir = $installed ? $component . '/forms' : $component . '/administrator/forms';
// Joomla installs the component's language in the administrator's language folder, not in the component's own.
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

if (!is_file($adminLanguage)) {
    fwrite(STDERR, "The administrator's language file is not at {$adminLanguage}: the words cannot be read.\n");
    exit(2);
}

if (realpath($docroot . '/administrator/components/com_alfa/layouts') !== realpath($adminLayouts)) {
    fwrite(STDERR, "The docroot's administrator/components/com_alfa is not this copy: Joomla would draw its templates, not these. Link it to this copy's administrator folder, or run the installed copy.\n");
    exit(2);
}

if (!class_exists(PDO::class) || !\in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PHP's pdo_sqlite is needed: the conditions are run on SQLite in memory.\n");
    exit(2);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "One Reach for a discount rule, a page section and a label\n" . str_repeat('=', 70) . "\n";

final class JConfig
{
    public $dbtype = 'mysqli';
    public $host = '127.0.0.1:1';
    public $user = 'reach_suite';
    public $password = '';
    public $db = 'reach_suite';
    public $dbprefix = 'x_';
    public $secret = 'reach-suite';
    public $live_site = '';
    public $debug = false;
    public $session_handler = 'none';
    public $lifetime = 15;
    public $offset = 'UTC';
    public $caching = 0;
    public $cache_handler = 'file';
    public $error_reporting = 'default';
    public $sitename = 'Shop';
}

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php?option=com_alfa&view=items&layout=reach';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JDEBUG', false);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
require_once \dirname(__DIR__) . '/harness/SiteTemplate.php';
require_once \dirname(__DIR__) . '/harness/Components.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);

use Alfa\Component\Alfa\Administrator\Field\SectionreachField;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\Reach;
use Alfa\Component\Alfa\Site\Helper\PageSections;
use Joomla\CMS\Form\Form;

/**
 * A shop's database for the Reach list: the products list answers the test's page of products, its count the test's
 * total, and the record its row; every other read answers nothing. Every statement is kept, with the method that read
 * it.
 */
final class ReachSuiteDatabase extends \Joomla\Database\Mysqli\MysqliDriver
{
    /** @var list<array{0: string, 1: string}> */
    public array $asked = [];

    public int $total = 0;

    /** @var list<object> */
    public array $page = [];

    /** @var array<string, object> The record of each table, by the table's name. */
    public array $records = [];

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

    public function getVersion()
    {
        return '8.0.30';
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        $this->sql = $query;

        return $this;
    }

    public function getTableList()
    {
        return [];
    }

    private function ask(string $method): string
    {
        $sql = (string) preg_replace('/\s+/', ' ', trim((string) $this->sql));
        $this->asked[] = [$method, $sql];

        return $sql;
    }

    public function loadObjectList($key = '', $class = \stdClass::class)
    {
        $sql = $this->ask('objects');

        return str_starts_with($sql, 'SELECT a.*') && str_contains($sql, 'FROM `#__alfa_items` AS a') ? $this->page : [];
    }

    public function loadResult()
    {
        $sql = $this->ask('result');

        return str_contains($sql, 'COUNT(') && str_contains($sql, '#__alfa_items') ? $this->total : null;
    }

    public function loadObject($class = \stdClass::class)
    {
        $sql = $this->ask('object');

        foreach ($this->records as $table => $record) {
            if (str_contains($sql, 'FROM `' . $table . '`')) {
                return clone $record;
            }
        }

        return null;
    }

    public function loadColumn($offset = 0)
    {
        $this->ask('column');

        return [];
    }

    public function loadAssocList($key = null, $column = null)
    {
        $this->ask('assocs');

        return [];
    }

    public function loadAssoc()
    {
        $this->ask('assoc');

        return null;
    }

    public function loadRow()
    {
        $this->ask('row');

        return null;
    }

    public function execute()
    {
        $this->ask('execute');

        return true;
    }
}

$database = new ReachSuiteDatabase();
$container = \Joomla\CMS\Factory::getContainer();
$resources = new ReflectionProperty(\Joomla\DI\Container::class, 'resources');
$resources->setValue($container, [\Joomla\Database\DatabaseInterface::class => new \Joomla\DI\ContainerResource(
    $container,
    $database,
    \Joomla\DI\ContainerResource::SHARE | \Joomla\DI\ContainerResource::PROTECT,
)] + $resources->getValue($container));
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
$app->loadLanguage();
$language = $app->getLanguage();
$language->load('com_alfa', JPATH_ADMINISTRATOR);
$english = array_map(static fn (string $text): string => str_replace('\\"', '"', $text), parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: []);
$strings = new ReflectionProperty(\Joomla\CMS\Language\Language::class, 'strings');
$strings->setValue($language, $english + $strings->getValue($language));
$app->loadDocument();
// The template the layouts draw with (harness SiteTemplate).
SiteTemplate::pin($app);
Components::set(['com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}'])]);
// The categories' tree: Clothes 3 > Knitwear 7; Furniture 30.
(new ReflectionProperty(PageSectionRecords::class, 'parents'))->setValue(null, [3 => 0, 7 => 3, 30 => 0]);

// The records: a published rule in its period, a page section placed under the product, a label shown on cards and page.
$records = [
    'discount' => ['#__alfa_discounts', (object) ['id' => 7, 'state' => 1, 'behavior' => 1, 'publish_up' => null, 'publish_down' => null]],
    'section' => ['#__alfa_page_sections', (object) ['state' => 1, 'placement' => 'sections', 'publish_up' => null, 'publish_down' => null]],
    'label' => ['#__alfa_labels', (object) ['state' => 1, 'list_slot' => 'image', 'item_slot' => 'image', 'publish_up' => null, 'publish_down' => null]],
];
$ids = ['discount' => 7, 'section' => 9, 'label' => 4];

/**
 * The Reach list of a record, drawn as the window draws it: the products list's view, its Reach layout, the request's
 * own parameters, and the filters the request sends (none unless given: the list keeps a visitor's filters per record,
 * as a list does).
 *
 * @return array{html: string, model: object, asked: list<array{0: string, 1: string}>}
 */
$drawList = static function (string $kind, int $id, array $request = []) use ($app, $database): array {
    $input = $app->getInput();

    foreach ($request + ['option' => 'com_alfa', 'view' => 'items', 'layout' => 'reach', 'tmpl' => 'component', 'reach' => $kind, 'id' => $id, 'filter' => []] as $name => $value) {
        $input->set($name, $value);
    }

    $database->asked = [];
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $model = $factory->createModel('Items', 'Administrator');
    $view = $factory->createView('Items', 'Administrator', 'Html', ['base_path' => JPATH_ADMINISTRATOR . '/components/com_alfa']);
    $view->setModel($model, true);
    $view->setLayout('reach');
    $view->setDocument($app->getDocument());
    ob_start();

    try {
        $view->display();
        $html = (string) ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();
        $html = 'drawn with an error: ' . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    return ['html' => $html, 'model' => $model, 'view' => $view, 'asked' => $database->asked];
};
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');

    return new DOMXPath($document);
};
$text = static fn (DOMXPath $xpath, string $query): string => trim((string) preg_replace('/\s+/', ' ', (string) $xpath->query($query)->item(0)?->textContent));
$page = array_map(static fn (int $id): object => (object) ['id' => $id, 'name' => 'Product ' . $id, 'sku' => 'SKU-' . $id, 'state' => 1, 'categories' => []], range(1, 20));
$database->page = $page;
$database->total = 2345;

// [RC1]
echo "RC1 one list for the three\n";
$addresses = [];
$states = [];
$bars = [];

foreach ($ids as $kind => $id) {
    [$table, $record] = $records[$kind];
    $database->records = [$table => $record];
    $addresses[$kind] = Reach::url(kind: $kind, id: $id);
    // The request sends filters of its own for another record and another state: the list does not follow them.
    $drawn = $drawList($kind, $id, ['filter' => ['discount' => 99, 'page_section' => 99, 'label' => [99], 'state' => '0']]);
    $model = $drawn['model'];
    $states[$kind] = [
        'discount' => $model->getState('filter.discount'),
        'page_section' => $model->getState('filter.page_section'),
        'label' => $model->getState('filter.label'),
        'state' => $model->getState('filter.state'),
    ];
    $form = $drawn['view']->filterForm;
    $bars[$kind] = [$form->getField(Reach::FILTERS[$kind], 'filter') === false, $form->getField('state', 'filter') === false];
}

$check('[RC1] ★ each kind\'s address is the products list\'s Reach layout, alone in its document, naming the record', array_map(static fn (string $url): bool => str_contains($url, 'view=items&layout=reach&tmpl=component&reach='), $addresses) + ['ids' => [
    str_ends_with($addresses['discount'], 'reach=discount&id=7'), str_ends_with($addresses['section'], 'reach=section&id=9'), str_ends_with($addresses['label'], 'reach=label&id=4'),
]], ['discount' => true, 'section' => true, 'label' => true, 'ids' => [true, true, true]]);
$check('[RC1] ★ the list is the products list\'s own filter of the kind, fixed to the record and to the published products, whatever the request sends', $states, [
    'discount' => ['discount' => 7, 'page_section' => 99, 'label' => [99], 'state' => '1'],
    'section' => ['discount' => 99, 'page_section' => 9, 'label' => [99], 'state' => '1'],
    'label' => ['discount' => 99, 'page_section' => 99, 'label' => [4], 'state' => '1'],
]);
$check('[RC1] the record\'s filter and the state leave the filter bar', $bars, ['discount' => [true, true], 'section' => [true, true], 'label' => [true, true]]);

// [RC2]
echo "RC2 the count is the list's own total\n";
$headings = [];
$counts = [];
$conditions = [];
$wording = [
    'discount' => 'Reaches 2345 published products.',
    'section' => 'Shown on 2345 published products.',
    'label' => '2345 published products have this label.',
];

foreach ($ids as $kind => $id) {
    [$table, $record] = $records[$kind];
    $database->records = [$table => $record];
    $drawn = $drawList($kind, $id);
    $xpath = $dom($drawn['html']);
    $counted = $xpath->query('//*[@data-reach-count]')->item(0);
    $headings[$kind] = [$counted instanceof DOMElement ? $counted->getAttribute('data-reach-count') : null, $text($xpath, '//*[@data-reach-count]'), $xpath->query('//tbody/tr')->length];
    $countsAsked = array_values(array_filter($drawn['asked'], static fn (array $one): bool => $one[0] === 'result' && str_contains($one[1], 'COUNT(')));
    $counts[$kind] = \count($countsAsked);
    // The list's own count is over the list's own condition: what follows the main WHERE (after the products table and
    // its joins) in the list's statement, its order left out.
    $listed = array_values(array_filter($drawn['asked'], static fn (array $one): bool => $one[0] === 'objects' && str_starts_with($one[1], 'SELECT a.*')));
    $where = static function (string $sql): string {
        $from = substr($sql, (int) strpos($sql, 'FROM `#__alfa_items` AS a'));

        return trim((string) preg_replace('/\s+ORDER BY\s+[^()]*$/', '', substr($from, (int) strpos($from, ' WHERE '))));
    };
    $conditions[$kind] = isset($countsAsked[0], $listed[0]) && $where($countsAsked[0][1]) === $where($listed[0][1]);
}

$check('[RC2] ★ with 2345 products, past the 2000 the old count stopped at, each heading says 2345, the list\'s own total, over its page of 20', $headings, [
    'discount' => ['2345', $wording['discount'], 20],
    'section' => ['2345', $wording['section'], 20],
    'label' => ['2345', $wording['label'], 20],
]);
$check('[RC2] ★ the database is asked for one count, the list\'s own', $counts, ['discount' => 1, 'section' => 1, 'label' => 1]);
$check('[RC2] the count is over the list\'s own condition', $conditions, ['discount' => true, 'section' => true, 'label' => true]);
$database->records = [$records['section'][0] => $records['section'][1]];
$searched = $dom($drawList('section', 9, ['filter' => ['search' => 'wool']])['html']);
$check('[RC2] with a search the heading says how many of its products match', $text($searched, '//*[@data-reach-count]'), '2345 of the products it applies to match the search and filters.');
$check('[RC2] no 2000+ is left: no bound in the Reach, the list, the rule\'s service or the REST API', array_values(array_filter([
    $adminSrc . '/Service/Catalog/Reach.php', $adminSrc . '/Service/Pricing/DiscountReach.php', $adminSrc . '/View/Items/HtmlView.php',
    ($installed ? $component . '/tmpl' : $component . '/administrator/tmpl') . '/items/reach.php',
    ($installed ? $docroot . '/api/components/com_alfa/src' : $component . '/api/src') . '/Controller/DiscountsController.php',
], static fn (string $file): bool => preg_match('/DISPLAY_BOUND|REACH_PRODUCTS_ABOVE|->reached\(/', (string) file_get_contents($file)) === 1)), []);

// [RC3]
echo "RC3 a page section's products are those its page shows it on\n";
$lite = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);

foreach ([
    'CREATE TABLE `x_alfa_items` (`id` INTEGER PRIMARY KEY, `state` INTEGER)',
    'CREATE TABLE `x_alfa_items_categories` (`item_id` INTEGER, `category_id` INTEGER)',
    'CREATE TABLE `x_alfa_item_sections` (`id` INTEGER PRIMARY KEY, `item_id` INTEGER, `page_section_id` INTEGER, `hidden` INTEGER, `placement` TEXT)',
    // 1 plain in Clothes; 2 in Knitwear hides section 9; 3 in Knitwear replaces it with its own text; 4 in Furniture;
    // 5 in Clothes unpublished; 6 in Clothes hides another section, 10.
    'INSERT INTO `x_alfa_items` VALUES (1, 1), (2, 1), (3, 1), (4, 1), (5, 0), (6, 1)',
    'INSERT INTO `x_alfa_items_categories` VALUES (1, 3), (2, 7), (3, 7), (4, 30), (5, 3), (6, 3)',
    "INSERT INTO `x_alfa_item_sections` VALUES (1, 2, 9, 1, 'sections'), (2, 3, 9, 0, 'sections'), (3, 6, 10, 1, 'sections')",
] as $statement) {
    $lite->setQuery($statement)->execute();
}

$listedOn = static fn (int $sectionId): array => array_map('intval', $lite->setQuery(
    'SELECT `a`.`id` FROM `#__alfa_items` AS `a` WHERE `a`.`state` = 1 AND '
    . PageSectionRecords::reachSql(db: $lite, sectionId: $sectionId, categories: [3], withSubcategories: true, excluded: [], itemId: '`a`.`id`')
    . ' ORDER BY `a`.`id`',
)->loadColumn() ?: []);
$check('[RC3] ★ the Reach list and the form\'s count leave out the product that hides it, and keep the one that replaces it with its own text', [
    $listedOn(9),
    PageSectionRecords::reachCount(db: $lite, sectionId: 9, categories: [3], withSubcategories: true, excluded: []),
], [[1, 3, 6], 3]);
$check('[RC3] a section not saved yet, which no product can hide, counts them all; another section\'s hide leaves this one\'s products as they are', [
    PageSectionRecords::reachCount(db: $lite, sectionId: 0, categories: [3], withSubcategories: true, excluded: []),
    $listedOn(10),
], [4, [1, 2, 3]]);

// What the section's Try on a product decides for each of the products in its categories (SectionTrial::judge():
// PageSections::section() null is "this product hides it").
$general = ['id' => 9, 'key' => 'care', 'title' => 'Care', 'body' => '<p>Wash cold.</p>', 'placement' => 'sections', 'state' => 1];
$rowsOf = static fn (int $itemId): array => $lite->setQuery('SELECT `page_section_id`, `hidden`, \'\' AS `title`, \'<p>Ours.</p>\' AS `body` FROM `#__alfa_item_sections` WHERE `item_id` = ' . $itemId)->loadObjectList() ?: [];
$shownBy = [];

foreach ([1, 2, 3, 6] as $itemId) {
    $shownBy[$itemId] = PageSections::section(item: (object) ['id' => $itemId, 'sections' => $rowsOf($itemId)], general: $general) !== null;
}

$check('[RC3] ★ the section\'s Try on a product agrees: it says hidden for exactly the product the Reach leaves out', [array_keys(array_filter($shownBy)), $listedOn(9)], [[1, 3, 6], [1, 3, 6]]);
$database->records = [$records['section'][0] => $records['section'][1]];
$drawn = $drawList('section', 9);
$listed = array_values(array_filter($drawn['asked'], static fn (array $one): bool => $one[0] === 'objects' && str_starts_with($one[1], 'SELECT a.*')));
$check('[RC3] the drawn Reach list of a section asks with the same condition, hidden rows of the section left out', str_contains($listed[0][1] ?? '', 'NOT EXISTS (SELECT 1 FROM `#__alfa_item_sections` AS `hs` WHERE `hs`.`item_id` = `a`.`id` AND `hs`.`page_section_id` = 9 AND `hs`.`hidden` = 1)'), true);

// [RC4]
echo "RC4 what is not shown automatically says so\n";
$database->records = ['#__alfa_page_sections' => (object) ['state' => 1, 'placement' => 'manual', 'publish_up' => null, 'publish_down' => null]];
$manual = $dom($drawList('section', 9)['html']);
$check('[RC4] ★ a section placed Not shown automatically applies to its products and shows only where its code or its call is put', [
    $text($manual, '//*[@data-reach-count]'),
    $text($manual, '//*[@data-reach-manual]'),
], [
    'Applies to 2345 published products.',
    'It is not shown automatically: it shows only where it is placed by hand, its code {asection 9} in a product\'s text, or PageSections::one($this->item, 9) in a template override.',
]);
$labelWords = [];

foreach (['cards' => ['', 'image'], 'page' => ['image', ''], 'both' => ['', ''], 'neither' => ['image', 'image']] as $case => [$card, $pageSlot]) {
    $database->records = ['#__alfa_labels' => (object) ['state' => 1, 'list_slot' => $card, 'item_slot' => $pageSlot, 'publish_up' => null, 'publish_down' => null]];
    $xpath = $dom($drawList('label', 4)['html']);
    $manual = $xpath->query('//*[@data-reach-manual]')->item(0);
    $labelWords[$case] = [$manual instanceof DOMElement ? $manual->getAttribute('data-reach-manual') : null, $text($xpath, '//*[@data-reach-manual]')];
}

$check('[RC4] ★ a label says where it is not shown automatically and that a template override prints it there from the product\'s labels', $labelWords, [
    'cards' => ['cards', 'On the product cards it is not shown automatically: there it shows only where it is placed by hand, by a template override of the card that prints it from the product\'s labels.'],
    'page' => ['page', 'On the product page it is not shown automatically: there it shows only where it is placed by hand, by a template override of the page that prints it from the product\'s labels.'],
    'both' => ['cards page', 'It is not shown automatically, on the product cards or on the product page: it shows only where it is placed by hand, by a template override that prints it from the product\'s labels.'],
    'neither' => [null, ''],
]);
$database->records = ['#__alfa_labels' => (object) ['state' => 0, 'list_slot' => 'image', 'item_slot' => 'image', 'publish_up' => null, 'publish_down' => '2020-01-01 00:00:00']];
$check('[RC4] a label not published says no product shows it', str_contains($drawList('label', 4)['html'], 'The label is not published, so no product shows it.'), true);

// The section's form: both sentences, and the form's own rule shows the one its Placement asks for.
$wa = $app->getDocument()->getWebAssetManager();
$sectionForm = new Form('com_alfa.pagesection.reach', ['control' => 'jform']);
$sectionForm->loadFile($formsDir . '/pagesection.xml');
$sectionForm->bind(['id' => 9, 'placement' => 'manual', 'categories' => [3]]);
$database->total = 12;
$live = $dom((string) $sectionForm->getField('reach')->input);
$inline = static fn (string $name): string => $wa->assetExists('style', $name) ? (string) $wa->getAsset('style', $name)->getOption('content') : '';
$check('[RC4] ★ on the section\'s form both sentences are drawn, the form\'s own rule showing the one the Placement asks for', [
    $text($live, '//*[@data-reach-shown]'),
    $text($live, '//*[@data-reach-applies]'),
    $inline('com_alfa.inline.section-reach'),
], [
    'Shown on 12 products.',
    'Applies to 12 products, but it is not shown automatically: it shows only where its code is put.',
    'form:has(select[name="jform[placement]"] option[value="manual"]:checked) [data-reach-shown], form:not(:has(select[name="jform[placement]"] option[value="manual"]:checked)) [data-reach-applies] { display: none; }',
]);
$check('[RC4] the section\'s form no longer links to the products list: the toolbar\'s Reach lists them', $live->query('//a')->length, 0);

// An own row of a product: Joomla's note that it shows only where it is printed, by the row's own showon, and its
// note, drawn as Joomla draws a note, with no stylesheet rule of its own.
$itemForm = new Form('com_alfa.item.reach', ['control' => 'jform']);
$itemForm->loadFile($formsDir . '/item.xml');
$itemForm->bind(['id' => 5, 'id_category_default' => 3, 'categories' => [3], 'sections' => [['id' => 5, 'page_section_id' => 0, 'placement' => 'manual', 'title' => [], 'body' => []]]]);
$subform = $itemForm->getField('sections');
$rows = $subform instanceof \Joomla\CMS\Form\Field\SubformField ? (new ReflectionMethod($subform, 'loadSubFormData'))->invoke($subform, $subform->loadSubForm()) : [];
$manualNote = $rows[0]->getField('manual_note');
$recordNote = $rows[0]->getField('record_note');
$lines = $dom((string) $recordNote->label);
$check('[RC4] ★ an own row placed Not shown automatically says it shows only where it is printed, by Joomla\'s note on the row\'s own showon; its note gives its ID, its code {asection own-5} and the call', [
    $manualNote instanceof \Joomla\CMS\Form\Field\NoteField ? trim(strip_tags((string) $manualNote->__get('label'))) : null,
    $manualNote ? (string) $manualNote->showon : null,
    array_map(static fn (DOMNode $line): string => trim((string) preg_replace('/\s+/', ' ', $line->textContent)), iterator_to_array($lines->query('//div[@class="alert alert-info"]/p'))),
    $recordNote ? (string) $recordNote->showon : null,
    $recordNote ? (string) $recordNote->input : null,
    $inline('com_alfa.inline.section-code'),
], [
    'Not shown automatically: this section shows only where its code is put in a text of this product, or where a template override prints it.',
    'page_section_id:0[AND]placement:manual',
    [
        'ID: 5',
        'In this product\'s texts: {asection own-5} shows the section where it is written, whatever its placement.',
        "In a template override of the product page: PageSections::one(\$this->item, 'own-5') gives the section, to print where the override wants, whatever its placement.",
    ],
    'page_section_id:0',
    '',
    '',
]);

// [RC5]
echo "RC5 the words\n";
$keys = [];

foreach ([
    ($installed ? $component . '/tmpl' : $component . '/administrator/tmpl') . '/items/reach.php',
    $adminSrc . '/Toolbar/ReachButton.php', $adminLayouts . '/pagesection/reach.php', $adminSrc . '/Field/RecordnoteField.php',
] as $file) {
    preg_match_all('/\'(COM_ALFA_[A-Z0-9_]+)\'/', (string) file_get_contents($file), $found);
    $keys = array_merge($keys, $found[1]);
}

$plural = ['COM_ALFA_DISCOUNT_REACH_PRODUCTS', 'COM_ALFA_REACH_FILTERED', 'COM_ALFA_REACH_SECTION_PRODUCTS', 'COM_ALFA_REACH_SECTION_APPLIES', 'COM_ALFA_REACH_LABEL_PRODUCTS'];
$missing = array_values(array_filter(array_unique($keys), static fn (string $key): bool => !isset($english[$key]) && !(\in_array($key, $plural, true) && isset($english[$key . '_MORE'], $english[$key . '_1'], $english[$key . '_0']))));
$check('[RC5] every key of the Reach list, the button and the forms\' sentences is in the language file', $missing, []);
$said = array_filter($english, static fn (string $text, string $key): bool => str_starts_with($key, 'COM_ALFA_REACH') || str_starts_with($key, 'COM_ALFA_PAGESECTION_REACH') || str_starts_with($key, 'COM_ALFA_RECORD_NOTE') || str_ends_with($key, '_MANUAL_NOTE'), ARRAY_FILTER_USE_BOTH);
$check('[RC5] in plain words: no dash, no ano teleia, no example', array_keys(array_filter($said, static fn (string $text): bool => preg_match('/\x{2014}|\x{2013}| -- |\x{00B7}|\x{0387}|for example|e\.g\./u', $text) === 1)), []);

echo "\nreach: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

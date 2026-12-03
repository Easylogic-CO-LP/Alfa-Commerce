<?php

/**
 * THE STOREFRONT: ONLY FEATURED IN THE ITEMS, CATEGORIES AND MANUFACTURERS MODULES, AN ALT ON EVERY IMAGE, THE TWO SWITCHES
 * OF THE DISCOUNT FILTER, THE PRODUCT PAGE'S CHOICE FOR ITS PAYMENT AND SHIPPING METHODS, AND WHAT THE PAGE SECTIONS'
 * STYLESHEET SAYS.
 *
 *   [SF1] ★ Only featured in the items, categories and manufacturers modules, as the catalogue module has it: an items tab
 *         hands the listing its featured filter whatever the source (the featured products of its category alone, all of
 *         them without it), its best sellers are ranked among the featured products, its View all link keeps to them and
 *         a tab of the whole catalogue with no label of its own is named Featured; the categories module keeps the
 *         featured categories at its first level, each with every category inside it; the manufacturers module keeps the
 *         featured manufacturers, of all or of the chosen ones; each setting is a Joomla switch, No by default, named in
 *         the module's language file.
 *   [SF2] ★ an alt on the four images that had none or an empty one: the manufacturer page's logo, the manufacturers
 *         list's logos, the subcategory strip and the choice field's image cards: the image's own description, else the
 *         record's name; where the name is the control's own text already, the image is kept out of the accessibility
 *         tree.
 *   [SF3] ★ the discount filter's two switches: the column filterable (tinyint(1) NOT NULL, 1 by default, after new_days)
 *         that the install SQL, the 2.3.0 update and the installer's NEW_COLUMNS state alike; a rule written without it
 *         is in the shop's filters; the rule's form offers the switch, Yes by default; the list's bar shows the rules that
 *         narrow the list only while the Options show the filter and each of them is in the shop's filters, and carries
 *         them as one hidden value otherwise, which the bar's layout draws bare; the facet reads no rule while the
 *         Options hide the filter, and leaves out a rule taken out of the shop's filters; the Discounts list shows the
 *         switch and the REST resource reads it.
 *   [SF4] ★ the product page's payment and shipping methods: the menu item offers In a frame or Not shown, or the
 *         Options', and the Options In a frame by default; the view reads the choice, and the buy box draws neither
 *         block when it is Not shown, a page section of {apayment} or {ashipping} still drawing its own, the variable
 *         drawing the same block.
 *   [SF5] the page sections' stylesheet names what the sections hold now, and its minified copy carries no comment.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables).
 *
 * A later page's one call to a search engine is proven by tests/search/later-page-engine-suite.php; the discount filter's
 * module side, which needs no database, by tests/modules/filters-suite.php, arm [FS9].
 *
 * Fixtures: a category of this run's own with three categories inside it (and one more inside the first), three
 * manufacturers, three products and two discount rules, written by SQL inside one transaction that is rolled back. The
 * operator is the first Super User; the facet is read as a guest, whose prices the price index holds.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/listing/storefront-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Module\AlfaCategories\Site\Helper\AlfaCategoriesHelper;
use Alfa\Module\AlfaItems\Site\Helper\AlfaItemsHelper;
use Alfa\Module\AlfaManufacturers\Site\Helper\AlfaManufacturersHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Registry\Registry;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$english = Language::getInstance('en-GB');
Factory::$language = $english;
$app->loadLanguage($english);
$english->load('com_alfa', JPATH_ADMINISTRATOR);
$english->load('com_alfa', JPATH_SITE);

foreach (['mod_alfa_items', 'mod_alfa_categories', 'mod_alfa_manufacturers'] as $moduleName) {
    $english->load($moduleName, JPATH_SITE) || $english->load($moduleName, JPATH_SITE . '/modules/' . $moduleName);
}

$app->createExtensionNamespaceMap();
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$app->loadDocument();

// The site's layouts render here as a page draws them, asking the application for its template; a suite runs from the
// site docroot, where the administrator's template is not among the installed templates, so an installed one is pinned,
// as the suites that already draw layouts do.
$installedTemplates = array_values(array_filter(glob(JPATH_THEMES . '/*') ?: [], static fn (string $dir): bool => is_file($dir . '/index.php')));

if ($installedTemplates !== []) {
    (new \ReflectionProperty(\Joomla\CMS\Application\CMSApplication::class, 'template'))
        ->setValue($app, (object) ['template' => basename($installedTemplates[0]), 'params' => new Registry(), 'parent' => '']);
    $app->set('themeInherits', '');
}

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

/** The first of these files that exists, '' for none: a file in its installed place on a site. */
function first_file(string ...$paths): string
{
    foreach ($paths as $path) {
        if (is_file($path)) {
            return $path;
        }
    }

    return '';
}

/** A file's text, '' when it is not there. */
function text_of(string $path): string
{
    return $path !== '' && is_file($path) ? (string) file_get_contents($path) : '';
}

/** The keys a language file defines, [] when it is not there. */
function keys_of(string $path): array
{
    return $path !== '' && is_file($path) ? array_keys(parse_ini_file($path, false, INI_SCANNER_RAW) ?: []) : [];
}

/** A form field of an XML file: [type, layout, default, filter, its options' values], or null when it is not there. */
function field_of(string $path, string $xpath): ?array
{
    $xml = $path !== '' && is_file($path) ? simplexml_load_file($path) : false;
    $node = $xml ? ($xml->xpath($xpath)[0] ?? null) : null;

    if ($node === null) {
        return null;
    }

    return [
        (string) $node['type'], (string) $node['layout'], (string) $node['default'], (string) $node['filter'],
        array_map(static fn ($option): string => (string) $option['value'], $node->xpath('option') ?: []),
    ];
}

/** Every img of a piece of markup: [its alt or null, its aria-hidden or null]. */
function images_of(string $html): array
{
    $dom = new \DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
    $out = [];

    foreach ($dom->getElementsByTagName('img') as $img) {
        $out[] = [$img->hasAttribute('alt') ? $img->getAttribute('alt') : null, $img->hasAttribute('aria-hidden') ? $img->getAttribute('aria-hidden') : null];
    }

    return $out;
}

echo "The storefront: only featured in the modules, every image's alt, the discount filter's switches, the methods choice\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

$before = $census();
$admin = JPATH_ADMINISTRATOR . '/components/com_alfa';
$site = JPATH_SITE . '/components/com_alfa';
$factory = $app->bootComponent('com_alfa')->getMVCFactory();

// The administrator's forms are found from the start, as the administrator's models add them: the storefront listing
// then puts its own forms ahead of them when it reads its filter form, and its filter_items is the one read, not the
// Products list's of the same name.
\Joomla\CMS\Form\Form::addFormPath($admin . '/forms');
$operatorId = (int) $db->setQuery(
    "SELECT m.user_id FROM `{$p}user_usergroup_map` m INNER JOIN `{$p}users` u ON u.id = m.user_id AND u.block = 0 WHERE m.group_id = 8 ORDER BY m.user_id",
    0,
    1,
)->loadResult();

if ($operatorId <= 0) {
    echo "\nThe site needs a Super User to act as; it has none.\n";
    echo "\nstorefront: {$pass} passed, " . ($fail + 1) . " failed\n";
    exit(1);
}

$operator = new User($operatorId);
$app->loadIdentity($operator);

$options = ComponentHelper::getParams('com_alfa');
$discountFilterBefore = $options->get('discount_filter');
$run = strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
$now = gmdate('Y-m-d H:i:s');
$result = ['error' => 'not run'];
$db->transactionStart();

try {
    /** A record's name in every language table of its entity. */
    $nameIn = static function (string $base, string $langKey, int $id, string $name) use ($db, $p): void {
        foreach ($db->setQuery("SHOW TABLES LIKE '{$p}{$base}\\_%'")->loadColumn() as $table) {
            if (!preg_match('/^' . preg_quote($p . $base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $table)) {
                continue;
            }

            $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn();

            if (\in_array($langKey, $columns, true) && \in_array('name', $columns, true)) {
                $row = (object) [$langKey => $id, 'name' => $name];

                if (\in_array('alias', $columns, true)) {
                    $row->alias = 'sf-' . $id . '-' . bin2hex(random_bytes(3));
                }

                $db->insertObject($table, $row);
            }
        }
    };
    $category = static function (string $label, int $parent, int $featured) use ($db, $now, $nameIn, $run): int {
        $row = (object) ['parent_id' => $parent, 'state' => 1, 'featured' => $featured, 'modified' => $now];
        $db->insertObject('#__alfa_categories', $row, 'id');
        $nameIn('alfa_categories', 'id_category', (int) $row->id, 'SF category ' . $label . ' ' . $run);

        return (int) $row->id;
    };
    $manufacturer = static function (string $label, int $featured) use ($db, $now, $nameIn, $run): int {
        $row = (object) ['state' => 1, 'featured' => $featured, 'modified' => $now];
        $db->insertObject('#__alfa_manufacturers', $row, 'id');
        $nameIn('alfa_manufacturers', 'id_manufacturer', (int) $row->id, 'SF manufacturer ' . $label . ' ' . $run);

        return (int) $row->id;
    };
    // Untracked stock, so the product is listed whatever the shop's stock rule.
    $product = static function (string $label, int $categoryId, int $featured) use ($db, $now, $nameIn, $run): int {
        $row = (object) ['id_category_default' => $categoryId, 'state' => 1, 'featured' => $featured, 'manage_stock' => 0, 'modified' => $now, 'created' => $now];
        $db->insertObject('#__alfa_items', $row, 'id');
        $nameIn('alfa_items', 'id_item', (int) $row->id, 'SF product ' . $label . ' ' . $run);
        $inCategory = (object) ['item_id' => (int) $row->id, 'category_id' => $categoryId];
        $db->insertObject('#__alfa_items_categories', $inCategory);

        return (int) $row->id;
    };
    $discount = static function (int $filterable) use ($db, $now): int {
        $row = (object) ['value' => 10, 'is_amount' => 0, 'behavior' => 0, 'apply_before_tax' => 1, 'state' => 1, 'modified' => $now, 'filterable' => $filterable];
        $db->insertObject('#__alfa_discounts', $row, 'id');

        return (int) $row->id;
    };
    $ids = static fn (array $rows): array => array_values(array_map(static fn (object $row): int => (int) $row->id, $rows));
    $sorted = static function (array $values): array {
        sort($values);

        return $values;
    };

    $c0 = $category('shelf', 0, 0);
    $c1 = $category('one', $c0, 1);
    $c2 = $category('two', $c0, 0);
    $c3 = $category('three', $c0, 1);
    $c4 = $category('inside one', $c1, 0);
    $m1 = $manufacturer('one', 1);
    $m2 = $manufacturer('two', 0);
    $m3 = $manufacturer('three', 1);
    $p1 = $product('one', $c0, 1);
    $p2 = $product('two', $c0, 0);
    $p3 = $product('three', $c0, 1);
    $r1 = $discount(1);
    $r2 = $discount(0);
    echo 'fixture ids: categories=' . implode(',', [$c0, $c1, $c2, $c3, $c4]) . ' manufacturers=' . implode(',', [$m1, $m2, $m3])
        . ' items=' . implode(',', [$p1, $p2, $p3]) . ' rules=' . implode(',', [$r1, $r2]) . " (inside the rolled-back transaction)\n";

    // [SF1] Only featured in the three modules.
    $modules = ['error' => null];

    try {
        $items = static fn (bool $featured, string $source = 'items'): array => $ids(AlfaItemsHelper::getItems(
            params: new Registry(['bestsellers_cache' => 0]),
            contextCategoryId: $c0,
            scopeCategoryIds: [],
            source: $source,
            limit: 10,
            ordering: 'a.id DESC',
            labelIds: [],
            featured: $featured,
        ));
        $modules['items'] = [$items(true), $items(false)];

        // A module's tabs as the module reads them, its own cache off.
        $tabParams = new Registry(['cache' => '0', 'bestsellers_cache' => 0, 'tabs' => [
            ['source' => 'items', 'categories' => [$c0], 'featured' => '1', 'limit' => 10, 'ordering' => 'a.id DESC', 'show_link' => 1],
            ['source' => 'items', 'categories' => [], 'featured' => '1', 'limit' => 4, 'ordering' => 'a.id DESC', 'show_link' => 1],
            ['source' => 'items', 'categories' => [], 'featured' => '0', 'limit' => 4, 'ordering' => 'a.id DESC', 'show_link' => 1],
        ]]);
        $modules['tabs'] = array_map(
            static fn (array $tab): array => [$tab['featured'], $tab['label'], str_contains(urldecode(html_entity_decode((string) $tab['link'])), 'filter[featured]=1')],
            (new \ReflectionMethod(AlfaItemsHelper::class, 'groupDefinitions'))->invoke(null, $tabParams),
        );
        $groups = AlfaItemsHelper::getGroups(params: $tabParams, moduleId: 0);
        $modules['firstTab'] = $ids((array) ($groups[0]['items'] ?? []));

        // Best sellers among the featured products: every product the ranking names is featured.
        $ranked = AlfaItemsHelper::queryBestSellerIds(days: 0, categoryIds: [], limit: 100, featured: true);
        $modules['ranked'] = $ranked === [] ? [] : array_map('intval', $db->setQuery(
            'SELECT id FROM ' . $db->quoteName('#__alfa_items') . ' WHERE featured <> 1 AND id IN (' . implode(',', array_map('intval', $ranked)) . ')',
        )->loadColumn() ?: []);
        $helperSource = text_of(first_file(JPATH_SITE . '/modules/mod_alfa_items/src/Helper/AlfaItemsHelper.php'));
        $modules['rankedApart'] = [
            str_contains($helperSource, "[\$days, \$categoryIds, \$wanted, \$featured],"),
            str_contains($helperSource, "md5(serialize([\$days, \$categoryIds, \$wanted, \$featured])),"),
            (bool) preg_match('/\$ordering,\s*\$labelIds,\s*\$featured,\s*\(int\) \$params->get\(\'bestsellers_days\', 90\),/', $helperSource),
        ];

        // The categories module: its first level, each with every category inside it.
        CategoryHelper::clearCache();
        $nodes = static function (array $settings) use ($c0): array {
            $out = [];

            foreach (AlfaCategoriesHelper::nodes(params: new Registry($settings + ['parent' => $c0, 'levels' => 2, 'open' => 'all']), currentId: 0) as $node) {
                $out[(int) $node->id] = array_map(static fn (object $child): int => (int) $child->id, $node->children);
            }

            ksort($out);

            return $out;
        };
        $modules['categories'] = [$nodes(['featured' => 1]), $nodes(['featured' => 0])];

        // The manufacturers module: of all, or of the chosen ones.
        $entries = static fn (array $settings): array => $sorted(array_map(
            static fn (object $entry): int => (int) $entry->id,
            AlfaManufacturersHelper::entries(new Registry($settings + ['manufacturers' => [$m1, $m2, $m3], 'ordering' => 'ordering'])),
        ));
        $modules['manufacturers'] = [$entries(['featured' => 1]), $entries(['featured' => 0]), $entries(['featured' => 1, 'manufacturers' => [$m2, $m3]])];
    } catch (\Throwable $e) {
        $modules['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }

    // [SF3] The discount filter's two switches.
    $filter = ['error' => null];

    try {
        $table = static function (array $data) use ($factory): array {
            $rule = $factory->createTable('Discount', 'Administrator');
            $rule->bind(['value' => '10', 'is_amount' => 0, 'behavior' => 0, 'apply_before_tax' => 1, 'state' => 1, 'new_products' => 0] + $data);
            $checked = $rule->check();

            return [$checked, (int) $rule->filterable];
        };
        $filter['table'] = [$table([]), $table(['filterable' => '0']), $table(['filterable' => '1']), $table(['filterable' => ''])];

        $discountForm = $factory->createModel('Discount', 'Administrator', ['ignore_request' => true])->getForm([], false);
        $filter['form'] = $discountForm ? [
            $discountForm->getFieldAttribute('filterable', 'type'), $discountForm->getFieldAttribute('filterable', 'layout'),
            $discountForm->getFieldAttribute('filterable', 'default'), $discountForm->getFieldAttribute('filterable', 'filter'),
        ] : null;

        $listing = static function (array $state) use ($factory): object {
            $model = $factory->createModel('Items', 'Site', ['ignore_request' => true]);
            $model->setState('list.limit', 0);
            $model->setState('list.start', 0);

            foreach ($state as $key => $value) {
                $model->setState($key, $value);
            }

            return $model;
        };
        $bar = static function (array $ruleIds) use ($listing): array {
            $form = $listing(['filter.discount' => $ruleIds])->getFilterForm();
            $field = $form ? $form->getField('discount', 'filter') : false;

            if ($field === false) {
                return ['none'];
            }

            return $field->hidden ? ['hidden', (string) $field->value] : ['shown', (string) $field->getAttribute('only')];
        };

        $options->set('discount_filter', 1);
        $siteForm = $listing([])->getFilterForm();
        $filter['siteForm'] = $siteForm ? $siteForm->getFieldAttribute('search', 'data-search-context', '', 'filter') : null;
        $filter['shown'] = [$bar([$r1]), $bar([$r2]), $bar([$r1, $r2]), $bar([])];
        $options->set('discount_filter', 0);
        $filter['hidden'] = [$bar([$r1]), $listing([])->getAvailableDiscounts(withCounts: true)];

        // The bar's layout draws a carried filter bare: a hidden input, no wrapper and no label. The bar is drawn with
        // that filter alone: the other filters read the storefront's own lists, which are not under test here.
        $carriedForm = $listing(['filter.discount' => [$r2]])->getFilterForm();

        foreach ($carriedForm ? $carriedForm->getGroup('filter') : [] as $other) {
            if ($other->fieldname !== 'discount') {
                $carriedForm->removeField($other->fieldname, 'filter');
            }
        }

        $barHtml = $carriedForm ? LayoutHelper::render('joomla.searchtools.default.filters', ['view' => (object) ['filterForm' => $carriedForm]], $site . '/layouts') : '';
        $dom = new \DOMDocument();
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="bar">' . $barHtml . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $carried = (new \DOMXPath($dom))->query('//input[@name="filter[discount]"]')->item(0);
        $filter['drawn'] = $carried === null ? null : [
            $carried->getAttribute('type'), $carried->getAttribute('value'),
            str_contains(' ' . (string) $carried->parentNode?->attributes?->getNamedItem('class')?->nodeValue . ' ', ' filter-field-wrapper '),
        ];
        $options->set('discount_filter', 1);

        // The facet, read as a guest whose prices the index holds: a rule that prices products of the shop now is
        // listed; taken out of the shop's filters it is not, and put back it is again. The facet keeps its answers for a
        // request by the statement it ran, so each later read narrows by a price bound every priced product passes.
        $app->loadIdentity(new User(0));
        $live = $listing([])->getAvailableDiscounts();
        $filter['facet'] = null;

        if ($live !== []) {
            $rule = (int) array_key_first($live);
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_discounts') . ' SET filterable = 0 WHERE id = ' . $rule)->execute();
            $listedOut = array_key_exists($rule, $listing(['filter.price_min' => '0'])->getAvailableDiscounts());
            $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_discounts') . ' SET filterable = 1 WHERE id = ' . $rule)->execute();
            $listedBack = array_key_exists($rule, $listing(['filter.price_max' => '999999999'])->getAvailableDiscounts());
            $filter['facet'] = [$listedOut, $listedBack];
        }

        $app->loadIdentity($operator);

        $restView = 'Alfa\\Component\\Alfa\\Api\\View\\Discounts\\JsonapiView';
        $restFields = class_exists($restView) ? (new \ReflectionClass($restView))->getDefaultProperties() : [];
        $filter['rest'] = [\in_array('filterable', (array) ($restFields['fieldsToRenderItem'] ?? []), true), \in_array('filterable', (array) ($restFields['fieldsToRenderList'] ?? []), true)];
        $listTemplate = text_of($admin . '/tmpl/discounts/default.php');
        $filter['list'] = [
            str_contains($listTemplate, "Text::_('COM_ALFA_DISCOUNTS_FILTERABLE')"),
            str_contains($listTemplate, '(int) ($item->filterable ?? 1) === 1'),
            str_contains(text_of($admin . '/tmpl/discount/edit.php'), "renderField('filterable')"),
        ];
    } catch (\Throwable $e) {
        $filter['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    } finally {
        $options->set('discount_filter', $discountFilterBefore);
        $app->loadIdentity($operator);
    }

    $result = ['ids' => compact('c0', 'c1', 'c2', 'c3', 'c4', 'm1', 'm2', 'm3', 'p1', 'p2', 'p3', 'r1', 'r2'), 'modules' => $modules, 'filter' => $filter];
} catch (\Throwable $e) {
    $result = ['error' => \get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()];
} finally {
    Factory::$application = $app;
    $app->getMessageQueue(true);
    $db->transactionRollback();
    CategoryHelper::clearCache();
    $app->loadIdentity(new User(0));
}

if (isset($result['error'])) {
    check('the fixtures and the readings', $result, 'readings');
} else {
    ['c0' => $c0, 'c1' => $c1, 'c2' => $c2, 'c3' => $c3, 'c4' => $c4, 'm1' => $m1, 'm2' => $m2, 'm3' => $m3, 'p1' => $p1, 'p2' => $p2, 'p3' => $p3, 'r1' => $r1, 'r2' => $r2] = $result['ids'];
    $modules = $result['modules'];
    $filter = $result['filter'];

    echo "\nonly featured in the modules\n";

    if ($modules['error'] !== null) {
        check('[SF1] ★ the modules read in this process', $modules['error'], null);
    } else {
        check('[SF1] ★ an items tab of a category: its featured products alone with Only featured (the newest first), every product without it',
            $modules['items'], [[$p3, $p1], [$p3, $p2, $p1]]);
        check('[SF1] ★ a tab keeps to the featured products, its View all link keeps the filter, and a tab of the whole catalogue with no label is named Featured',
            $modules['tabs'], [
                [true, 'SF category shelf ' . $run, true],
                [true, Text::_('MOD_ALFA_ITEMS_TAB_FEATURED'), true],
                [false, Text::_('MOD_ALFA_ITEMS_SOURCE_ITEMS'), false],
            ]);
        check('[SF1] the module\'s first tab, read through its own path, lists the featured products of its category', $modules['firstTab'], [$p3, $p1]);
        check('[SF1] ★ the best sellers among the featured products name no product that is not featured, and their ranking and the tab\'s stored items are kept apart from the others',
            [$modules['ranked'], $modules['rankedApart']], [[], [true, true, true]]);
        check('[SF1] ★ the categories module: the featured categories at its first level, each with every category inside it; all of them without Only featured',
            $modules['categories'], [[$c1 => [$c4], $c3 => []], [$c1 => [$c4], $c2 => [], $c3 => []]]);
        check('[SF1] ★ the manufacturers module: the featured manufacturers, of all and of the chosen ones; all of them without Only featured',
            $modules['manufacturers'], [[$m1, $m3], [$m1, $m2, $m3], [$m3]]);
    }

    $switch = ['radio', 'joomla.form.field.radio.switcher', '0', 'integer', ['0', '1']];
    check('[SF1] each module\'s setting is a Joomla switch, No by default: the items tab, the categories module, the manufacturers module', [
        field_of(first_file(JPATH_SITE . '/modules/mod_alfa_items/forms/tab.xml'), '//field[@name="featured"]'),
        field_of(first_file(JPATH_SITE . '/modules/mod_alfa_categories/mod_alfa_categories.xml'), '//fieldset[@name="basic"]/field[@name="featured"]'),
        field_of(first_file(JPATH_SITE . '/modules/mod_alfa_manufacturers/mod_alfa_manufacturers.xml'), '//fieldset[@name="basic"]/field[@name="featured"]'),
    ], [$switch, $switch, $switch]);
    $moduleKeys = static fn (string $module): array => keys_of(first_file(JPATH_SITE . '/language/en-GB/' . $module . '.ini', JPATH_SITE . '/modules/' . $module . '/language/en-GB/' . $module . '.ini'));
    check('[SF1] every key of the setting is in the module\'s language file', [
        array_values(array_diff(['MOD_ALFA_ITEMS_FEATURED_LBL', 'MOD_ALFA_ITEMS_FEATURED_DESC', 'MOD_ALFA_ITEMS_TAB_FEATURED'], $moduleKeys('mod_alfa_items'))),
        array_values(array_diff(['MOD_ALFA_CATEGORIES_FEATURED_LBL', 'MOD_ALFA_CATEGORIES_FEATURED_DESC'], $moduleKeys('mod_alfa_categories'))),
        array_values(array_diff(['MOD_ALFA_MANUFACTURERS_FEATURED_LBL', 'MOD_ALFA_MANUFACTURERS_FEATURED_DESC'], $moduleKeys('mod_alfa_manufacturers'))),
    ], [[], [], []]);

    echo "\nthe discount filter's two switches\n";

    if ($filter['error'] !== null) {
        check('[SF3] ★ the discount filter reads in this process', $filter['error'], null);
    } else {
        check('[SF3] ★ a rule written without the switch is in the shop\'s filters; 0 takes it out, 1 and an empty value keep it in',
            $filter['table'], [[true, 1], [true, 0], [true, 1], [true, 1]]);
        check('[SF3] the rule\'s form offers the switch: a Joomla switch, Yes by default, a whole number', $filter['form'], ['radio', 'joomla.form.field.radio.switcher', '1', 'integer']);
        check('[SF3] the listing\'s filter form read here is the storefront\'s (its search box searches the catalogue)', $filter['siteForm'], 'catalogue');
        check('[SF3] ★ the list\'s bar shows a rule that narrows the list while it is in the shop\'s filters; a rule taken out, or a pair with one taken out, is carried unseen as one value; no rule, no field',
            $filter['shown'], [['shown', (string) $r1], ['hidden', (string) $r2], ['hidden', $r1 . ',' . $r2], ['none']]);
        check('[SF3] ★ with the Options hiding the filter, the bar carries even a rule in the filters unseen, and the facet reads no rule at all',
            $filter['hidden'], [['hidden', (string) $r1], []]);
        check('[SF3] ★ the bar\'s layout draws the carried filter bare: a hidden input with the rules, no wrapper around it', $filter['drawn'], ['hidden', (string) $r2, false]);

        if ($filter['facet'] === null) {
            echo "  skip [SF3] the facet's own read of a rule taken out of the filters: no rule prices a product of this site for a guest now\n";
        } else {
            check('[SF3] ★ a rule the facet lists, taken out of the shop\'s filters, is not listed, and put back it is again', $filter['facet'], [false, true]);
        }

        check('[SF3] the REST resource reads the switch, on a rule and on a list row', $filter['rest'], [true, true]);
        check('[SF3] the Discounts list shows the switch in a column of its own, and the rule\'s screen offers it', $filter['list'], [true, true, true]);
    }

    $adminKeys = keys_of(first_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini', $admin . '/language/en-GB/com_alfa.ini'));
    check('[SF3] the Options offer the Discount filter in the Catalog part: Hide or Show, Show by default', field_of($admin . '/config.xml', '//fieldset[@name="general_catalog"]/field[@name="discount_filter"]'),
        ['radio', 'joomla.form.field.radio.switcher', '1', '', ['0', '1']]);
    check('[SF3] every key of the two switches is in the component\'s language file', array_values(array_diff([
        'COM_ALFA_FORM_LBL_DISCOUNT_FILTERABLE', 'COM_ALFA_FORM_DESC_DISCOUNT_FILTERABLE', 'COM_ALFA_DISCOUNTS_FILTERABLE',
        'COM_ALFA_CONFIG_DISCOUNT_FILTER', 'COM_ALFA_CONFIG_DISCOUNT_FILTER_DESC',
    ], $adminKeys)), []);
}

// [SF3] The column, as the update left it, and the three places that state it.
echo "\nthe column of the discount filter\n";
$real = $db->replacePrefix('#__alfa_discounts');
$column = $db->setQuery(
    'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
    . ' AND TABLE_NAME = ' . $db->quote($real) . " AND COLUMN_NAME = 'filterable'",
)->loadAssoc();
$columns = $db->setQuery(
    'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $db->quote($real) . ' ORDER BY ORDINAL_POSITION',
)->loadColumn();
$position = array_search('filterable', $columns, true);
check('[SF3] ★ #__alfa_discounts.filterable is tinyint(1) NOT NULL, 1 by default, after new_days',
    [$column === null ? null : [preg_replace('/\s+unsigned/i', '', (string) $column['COLUMN_TYPE']), $column['IS_NULLABLE'], trim((string) $column['COLUMN_DEFAULT'], "'")], $position === false ? null : ($columns[$position - 1] ?? null)],
    [['tinyint(1)', 'NO', '1'], 'new_days']);

$install = text_of($admin . '/sql/install.mysql.utf8.sql');
$update = text_of($admin . '/sql/updates/mysql/2.3.0.sql');
$stated = ['error' => 'not read'];

try {
    if (!class_exists('com_alfaInstallerScript', false)) {
        require_once $admin . '/script.php';
    }

    [$definition, $follows] = (new \ReflectionClassConstant('com_alfaInstallerScript', 'NEW_COLUMNS'))->getValue()['#__alfa_discounts']['filterable'] ?? ['', ''];
    preg_match('/CREATE TABLE IF NOT EXISTS `#__alfa_discounts` \((.*?)\n\) ENGINE/s', $install, $create);
    $stated = [
        'after' => $follows,
        'install' => $definition !== '' && str_contains($create[1] ?? '', "  `new_days` int(11) NOT NULL DEFAULT 0 COMMENT 'The rule''s own days a product counts as new for, when new_products is 2; else 0',\n  `filterable` " . $definition . ','),
        'update' => $definition !== '' && str_contains($update, 'ALTER TABLE `#__alfa_discounts` ADD COLUMN `filterable` ' . $definition . ' AFTER `new_days` /** CAN FAIL **/;'),
        'once' => substr_count($update, 'ADD COLUMN `filterable`'),
    ];
} catch (\Throwable $e) {
    $stated = ['error' => \get_class($e) . ': ' . $e->getMessage()];
}

check('[SF3] the install SQL, the 2.3.0 update and the installer\'s NEW_COLUMNS state the same column, once', $stated, ['after' => 'new_days', 'install' => true, 'update' => true, 'once' => 1]);

// [SF2] An alt on every image.
echo "\nan alt on every image\n";
$images = ['error' => null];

try {
    $set = static function (object $view, string $name, mixed $value): void {
        if (property_exists($view, $name)) {
            (new \ReflectionProperty($view, $name))->setValue($view, $value);

            return;
        }

        $view->{$name} = $value;
    };
    $siteView = static function (string $name, array $props) use ($factory, $site, $set): object {
        $view = $factory->createView($name, 'Site', 'Html', ['base_path' => $site]);
        $view->addTemplatePath($site . '/tmpl/' . strtolower($name));
        $document = new HtmlDocument();
        $document->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');
        $view->setDocument($document);

        foreach ($props as $key => $value) {
            $set($view, $key, $value);
        }

        return $view;
    };
    $logo = static fn (string $alt): object => (object) ['url' => '/images/sf-logo.png', 'thumbnail_url' => '/images/sf-logo.png', 'alt' => $alt];

    $images['manufacturer'] = [
        images_of($siteView('Manufacturer', ['item' => (object) ['id' => 1, 'name' => 'SF maker', 'desc' => '', 'link' => '#', 'medias' => [$logo('')]]])->loadTemplate()),
        images_of($siteView('Manufacturer', ['item' => (object) ['id' => 1, 'name' => 'SF maker', 'desc' => '', 'link' => '#', 'medias' => [$logo('SF maker logo')]]])->loadTemplate()),
    ];
    $images['manufacturers'] = images_of($siteView('Manufacturers', ['showFilters' => false, 'items' => [
        (object) ['id' => 1, 'name' => 'SF one', 'desc' => '', 'link' => '#', 'details_link' => '#', 'medias' => [$logo('')]],
        (object) ['id' => 2, 'name' => 'SF two', 'desc' => '', 'link' => '#', 'details_link' => '#', 'medias' => [$logo('SF two logo')]],
    ]])->loadTemplate());
    $images['categories'] = images_of($siteView('Items', ['categories' => [
        (object) ['id' => 1, 'name' => 'SF strip one', 'link' => '#', 'medias' => [$logo('')]],
        (object) ['id' => 2, 'name' => 'SF strip two', 'link' => '#', 'medias' => [$logo('SF strip image')]],
    ]])->loadTemplate('categories'));

    // The choice field's cards, its layout fed as the plugin feeds it.
    $cards = first_file(JPATH_PLUGINS . '/alfa-item-fields/choice/tmpl/item-cards.php');
    $images['cards'] = $cards === '' ? null : images_of((static function (string $file, array $displayData): string {
        ob_start();

        try {
            include $file;

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    })($cards, [
        'field' => (object) ['id' => 1, 'display_name' => 'SF cover'],
        'values' => [
            (object) ['id' => 11, 'display_name' => 'SF linen', 'params_decoded' => ['swatch_image' => 'images/sf-linen.png']],
            (object) ['id' => 12, 'display_name' => 'SF leather', 'params_decoded' => []],
        ],
        'inputName' => 'sel[1]',
        'selected' => 11,
        'available' => [11 => true, 12 => true],
        'inStock' => [11 => true, 12 => true],
        'reloadScope' => 'item',
    ]));
} catch (\Throwable $e) {
    $images['error'] = \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
}

if ($images['error'] !== null) {
    check('[SF2] ★ the four images draw in this process', $images['error'], null);
} else {
    check('[SF2] ★ the manufacturer page\'s logo: the manufacturer\'s name, else its own description', $images['manufacturer'], [[['SF maker', null]], [['SF maker logo', null]]]);
    check('[SF2] ★ the manufacturers list\'s logos, each the only content of its link: the name, else the logo\'s own description', $images['manufacturers'], [['SF one', null], ['SF two logo', null]]);
    check('[SF2] ★ the subcategory strip: the category\'s name, else the image\'s description, out of the accessibility tree (the name is the link\'s text)',
        $images['categories'], [['SF strip one', 'true'], ['SF strip image', 'true']]);
    check('[SF2] ★ the choice field\'s image card: the value\'s name, out of the accessibility tree (the name follows in the card); a card without an image draws none',
        $images['cards'], [['SF linen', 'true']]);
}

// [SF4] The product page's payment and shipping methods.
echo "\nthe product page's payment and shipping methods\n";
check('[SF4] ★ the product page menu item offers the choice: Use Global, In a frame, Not shown',
    field_of($site . '/tmpl/item/default.xml', '//fields[@name="params"]//field[@name="item_methods"]'), ['list', '', '', '', ['', 'frame', 'none']]);
check('[SF4] ★ the Options offer it beside the product page\'s other parts, In a frame by default',
    field_of($admin . '/config.xml', '//fieldset[@name="layouts_item"]/field[@name="item_methods"]'), ['list', '', 'frame', '', ['frame', 'none']]);
$itemView = text_of($site . '/src/View/Item/HtmlView.php');
$itemPage = text_of($site . '/tmpl/item/default.php');
check('[SF4] ★ the view reads the menu item\'s choice, else the Options\', In a frame when neither says; the buy box draws neither block when it is Not shown, a page section of {apayment} or {ashipping} still drawing its own', [
    str_contains($itemView, "\$this->methodsShown = (string) \$this->params->get('item_methods', 'frame') !== 'none';"),
    str_contains($itemPage, '<?php if ($this->methodsShown && !PageSections::holds($this->item, TextTokens::PAYMENT)): ?>'),
    str_contains($itemPage, '<?php if ($this->methodsShown && !PageSections::holds($this->item, TextTokens::SHIPPING)): ?>'),
    substr_count(text_of($site . '/src/Service/Content/TextVariables.php'), "Layout::render('item.methods', ["),
], [true, true, true, 1]);
$adminKeys = keys_of(first_file(JPATH_ADMINISTRATOR . '/language/en-GB/com_alfa.ini', $admin . '/language/en-GB/com_alfa.ini'));
check('[SF4] every key of the choice is in the component\'s language file', array_values(array_diff([
    'COM_ALFA_LAYOUT_ITEM_METHODS', 'COM_ALFA_LAYOUT_ITEM_METHODS_DESC', 'COM_ALFA_LAYOUT_ITEM_METHODS_FRAME', 'COM_ALFA_LAYOUT_ITEM_METHODS_NONE',
    'COM_ALFA_CONFIG_LAYOUT_ITEM_METHODS_DESC',
], $adminKeys)), []);

// [SF5] The page sections' stylesheet.
echo "\nthe page sections' stylesheet\n";
$styles = text_of(first_file(JPATH_ROOT . '/media/com_alfa/css/site/item.css'));
$minified = text_of(first_file(JPATH_ROOT . '/media/com_alfa/css/site/item.min.css'));
check('[SF5] the comment over the page sections names what they hold now, and no placement a field no longer has; the minified copy carries no comment', [
    $styles !== '',
    str_contains($styles, "the shop's page sections that apply to the product (a text, a\n   payment or shipping methods block, a field's values), the product's own sections and the plugins' sections"),
    str_contains($styles, 'a section of their own'),
    $minified !== '' && !str_contains($minified, '/*'),
], [true, true, false, true]);

echo "\nthe tables as they were\n";
$after = $census();
$moved = [];

foreach ($after as $table => $count) {
    if (($before[$table] ?? null) !== $count && !BackgroundTables::owns(table: $table, prefix: $p)) {
        $moved[$table] = [$before[$table] ?? null, $count];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

echo "\nstorefront: {$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

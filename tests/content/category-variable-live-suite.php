<?php

/**
 * A SHOP'S CATEGORIES IN A TEXT: {acategory ID}, {acategory ID,ID,ID}, {acategory ID show=children},
 * {acategory ID,ID show=children}, {acategory ID show=products} AND {acategory ID show=path}, ON A LIVE SITE.
 *
 * Alfa Commerce's system plugin draws the shop's variables in a text that runs Joomla's content plugins (TextVariables,
 * through the layouts tokens/acategory.php, tokens/acategory_path.php and tokens/acategory_products.php). A category is
 * drawn as a card (a link to its page holding the categories above it and its name), as the cards of the categories
 * inside it, as its first products, or as the path down to it. Every arm runs the real path: the text through
 * HTMLHelper::_('content.prepare') with the system plugin as installed and enabled, on a page of the site, and every
 * drawing is checked by its markup.
 *
 *   [CV1]  ★ {acategory C}: one ul.category-cards holding one li.category-card[data-category], its a.category-card-link
 *          to the category's page holding span.category-path (the categories above it from the top, each a
 *          span.category-path-part[data-depth], between span.category-path-sep[aria-hidden=true] of the language's
 *          separator, the category itself not among them) then span.category-name; a top-level category's card has
 *          no path; the paragraph holding the variable alone gives way to it; names are escaped.
 *   [CV2]  ★ {acategory C,A,B}: the cards in the order written; a category written twice once; spaces after the
 *          commas allowed.
 *   [CV3]  ★ {acategory B show=children}: the cards of the published categories inside B that the visitor may see, in
 *          the tree's order (not the order of their numbers), each with its path; the unpublished one and the
 *          restricted one are left out.
 *   [CV4]  ★ {acategory B,F show=children}: the children of B, then those of F, in one ul.category-cards; written the
 *          other way round, the other order; a parent written twice counts once.
 *   [CV5]  ★ {acategory C show=products}: the products grid as before, with the link to the category's page.
 *   [CV6]  ★ {acategory C show=path}: nav.category-trail, the categories from the top down to C, C last, each an
 *          a.category-path-part[data-depth] to its page, between separators hidden from screen readers; a top-level
 *          category's path is itself alone.
 *   [CV7]  ★ image=1: span.category-image holding an img of the category's picture, alt="", first in the link; a
 *          category without a picture has none; without image=1 no picture is drawn.
 *   [CV8]  ★ count=1: span.category-count inside span.category-name, the number of products as the category's page
 *          counts them (its subcategories' products too when the shop includes them, else its own); without count=1
 *          none.
 *   [CV9]  ★ not shown: an unpublished category, one under an unpublished category, one restricted to another group
 *          and one that does not exist print nothing as a card, a path or a parent of children, and are left out of a
 *          list.
 *   [CV10] ★ bounded: a text of many category variables reads the category tree, the visitor's reach and the
 *          pictures with one statement each, as a text of one does; the same text again reads none.
 *   [CV11] the display limits: a category beyond TextVariables::CATEGORY_CARDS_PER_TEXT prints nothing as a card or a
 *          path, even when shown to the visitor; the products grids keep their own limit.
 *   [CV12] the search index's context takes the variables out; a variable the parser refuses (a list with
 *          show=path or show=products, an unknown show=, image=2) prints nothing.
 *   [CV13] ★ each filter of a category's page alone (manufacturer=, price_max=, price_min=, on_sale=1, new=1,
 *          featured=1, field<N>=): the grid is the category page's own listing with that filter in its address (the
 *          oracle: ItemsModel read from the request, its first products), and holds the products the fixtures say.
 *   [CV14] ★ two filters together narrow as the page narrows: both apply.
 *   [CV15] ★ {acategory all show=products ...}: the whole shop's first products after the filters, as the shop's
 *          products page lists them, then the link to that page with the filters, worded as the whole shop's; link=0
 *          none.
 *   [CV16] ★ a filter value deleted later: it drops out of its list (manufacturer=M3,M2 with M3 deleted is
 *          manufacturer=M2), and a filter of only deleted values lists what the page lists, nothing, so the grid prints
 *          nothing. A text shows 4 products grids at most, the same category asked with other filters counting again.
 *   [CV17] ★ the link under a filtered grid opens the filtered list: its address is the category's page (or the
 *          shop's products page) with the grid's filters and order in the page's own form (filter[manufacturer][]=,
 *          filter[fields][N][]=, list[fullordering]=), routed; and the page at that address, read from the request as
 *          a visitor's click reads it, lists the grid's products first, then the rest.
 *   [CV18] ★ the variables' stylesheet (com_alfa.variables, media/css/site/variables.css): a page whose variables draw
 *          nothing does not get it; a page that draws a category's cards gets it, registered from the component's
 *          assets, once.
 *   [CV19] ★ the category's own page (the items view's category, read from the request): to the guest it opens for a
 *          published category under published ones, and an unpublished one, one under it, one restricted to another
 *          group, a trashed one and one that does not exist are refused with a 404, as their cards are left out;
 *          whoever may edit categories (a Super User) opens the unpublished one, the one under it and the restricted
 *          one, never the trashed one or one that does not exist; a listing of such a category drawn elsewhere (a
 *          module's tab) still lists.
 *   [T1]   every table of the schema holds exactly the rows it held, read on a second connection, but those the
 *          shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: categories of this run's own, A > B > {C, D} with C after D in the tree's order, an unpublished U inside B
 * and E inside U, a restricted R inside B (Super Users only), F with G inside it, a trashed T inside B (made for
 * [CV19]); a picture of C; a product in C and one in B; their names set in every content language. For the filters: a category K with four products of two
 * manufacturers of the run's own (a third one linked, then deleted with its links), priced 10, 1000, 100 and 300, the
 * first featured, the third new (each other one never new), the 1000 one on sale through a discount on a category S it
 * is filed under too, the first and the fourth carrying a value of a field of the run's own; the field index and, while
 * the visitor's prices can be read, the price index written for them. All written inside the fixture transaction and rolled back.
 * Nothing survives the run and no shop stock is read or moved. The visitor is a guest, but for [CV19]'s editor, the
 * site's first Super User who is not blocked. The categories' cache is not used while the run's categories are read
 * (they are rolled back).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/category-variable-live-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
define('JPATH_BASE', getcwd());

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ItemFieldValueProjection;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\Service\Catalog\CategoryCards;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
CliSessionRow::watch();

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->loadDocument();
$app->getLanguage()->load('com_alfa', JPATH_SITE);

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

if (!PluginHelper::isEnabled('system', 'alfasync')) {
    fwrite(STDERR, "System - Alfa Commerce (plg_system_alfasync) is not installed and enabled on this site.\n");
    exit(2);
}

// The system plugin draws the variables on onContentPrepare: subscribed as a web request subscribes it.
PluginHelper::importPlugin('system', 'alfasync');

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
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE), "\n";
}

echo "A shop's categories in a text\n", str_repeat('=', 70), "\n";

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

/** The request of an article's page. */
$input = $app->getInput();
$input->set('option', 'com_content');
$input->set('view', 'article');
$input->set('id', 1);

/** A text as the content plugins leave it, in a context, with nothing remembered from an earlier arm. */
$prepare = static function (string $text, string $context = 'com_content.article', bool $fresh = true): string {
    if ($fresh) {
        ProductCards::forget();
        CategoryCards::forget();
    }

    return (string) HTMLHelper::_('content.prepare', $text, '', $context);
};

/** The statements a call runs, by what they read: the category tree, the visitor's reach, the categories' pictures. */
$reads = static function (callable $call) use ($db, $p): array {
    $monitor = new DebugMonitor();
    $db->setMonitor($monitor);

    try {
        $result = $call();
    } finally {
        $db->setMonitor(null);
    }

    $logs = array_map(static fn (string $sql): string => ltrim($sql), $monitor->getLogs());
    $count = static fn (callable $is): int => \count(array_filter($logs, $is));

    return [$result, [
        'tree' => $count(static fn (string $sql): bool => str_contains($sql, '`a`.`parent_id`,`a`.`state`,`a`.`ordering`')),
        'reach' => $count(static fn (string $sql): bool => str_starts_with($sql, 'SELECT `a`.`id`')
            && str_contains($sql, '`' . $p . 'alfa_categories` AS `a`') && str_contains($sql, $p . 'alfa_categories_usergroups')),
        'pictures' => $count(static fn (string $sql): bool => str_contains($sql, '`' . $p . 'alfa_media`') && str_contains($sql, "'category'")),
    ]];
};

/** The markup of a text, as a document to query. */
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><div id="text">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
};

$class = static fn (string $name): string => 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")';

$assetActive = static function (string $type, string $name) use ($app): bool {
    $assets = $app->getDocument()->getWebAssetManager();

    return $assets->assetExists($type, $name) && $assets->isAssetActive($type, $name);
};

/** The cards of a text, each as its markup holds it: its category, link, the classes inside the link in order, path, separators, name, number, picture. */
$cards = static function (string $html) use ($dom, $class): array {
    $x = $dom($html);
    $out = [];

    foreach ($x->query('//ul[' . $class('category-cards') . ']/li[' . $class('category-card') . ']') as $li) {
        $link = $x->query('a[' . $class('category-card-link') . ']', $li)->item(0);
        $name = $link ? $x->query('span[' . $class('category-name') . ']', $link)->item(0) : null;
        $count = $name ? $x->query('span[' . $class('category-count') . ']', $name)->item(0) : null;
        $img = $link ? $x->query('span[' . $class('category-image') . ']/img', $link)->item(0) : null;
        $inside = [];

        foreach ($link?->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement) {
                $inside[] = $node->getAttribute('class');
            }
        }

        $out[] = [
            'id' => (int) $li->getAttribute('data-category'),
            'href' => $link?->getAttribute('href'),
            'inside' => $inside,
            'path' => array_map(
                static fn (DOMElement $part): array => [(int) $part->getAttribute('data-depth'), trim($part->textContent)],
                iterator_to_array($link ? $x->query('span[' . $class('category-path') . ']/span[' . $class('category-path-part') . ']', $link) : []),
            ),
            'seps' => array_map(
                static fn (DOMElement $sep): array => [trim($sep->textContent), $sep->getAttribute('aria-hidden')],
                iterator_to_array($link ? $x->query('span[' . $class('category-path') . ']/span[' . $class('category-path-sep') . ']', $link) : []),
            ),
            'name' => $name ? trim((string) $name->firstChild?->textContent) : null,
            'count' => $count ? trim($count->textContent) : null,
            'image' => $img ? [$img->getAttribute('src'), $img->hasAttribute('alt') ? $img->getAttribute('alt') : null] : null,
        ];
    }

    return $out;
};

$cardIds = static fn (string $html): array => array_column($cards($html), 'id');
$lists = static fn (string $html): int => $dom($html)->query('//ul[' . $class('category-cards') . ']')->length;

/** The paths of a text: for each nav.category-trail, its parts (depth, name, link) and its separators. */
$trails = static function (string $html) use ($dom, $class): array {
    $x = $dom($html);
    $out = [];

    foreach ($x->query('//nav[' . $class('category-trail') . ']') as $nav) {
        $out[] = [
            'parts' => array_map(
                static fn (DOMElement $a): array => [(int) $a->getAttribute('data-depth'), trim($a->textContent), $a->getAttribute('href')],
                iterator_to_array($x->query('a[' . $class('category-path-part') . ']', $nav)),
            ),
            'seps' => array_map(
                static fn (DOMElement $sep): array => [trim($sep->textContent), $sep->getAttribute('aria-hidden')],
                iterator_to_array($x->query('span[' . $class('category-path-sep') . ']', $nav)),
            ),
        ];
    }

    return $out;
};

/** The product ids of a products grid's cards, in their order. */
$productIds = static function (string $html): array {
    preg_match_all('/<article class="list-item" data-item-id="(\d+)"/', $html, $ids);

    return array_map('intval', $ids[1]);
};

$link = static fn (int $categoryId): string => Route::_('index.php?option=com_alfa&view=items&category_id=' . $categoryId, false);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'CV' . $run);
$params = ComponentHelper::getParams('com_alfa');
$kept = ['cache_categories' => $params->get('cache_categories')];
$fx->begin();

try {
    // The categories' cache is never filled with this run's categories, which are rolled back.
    $params->set('cache_categories', 0);
    CategoryHelper::clearCache();

    $setColumn = static function (int $categoryId, string $column, int $value) use ($db): void {
        $db->setQuery(
            'UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName($column) . ' = ' . $value
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $categoryId,
        )->execute();
    };

    $tags = [];

    foreach (array_keys(LanguageHelper::getLanguages('lang_code') ?: []) as $code) {
        $tag = MultilingualHelper::normaliseTag(tag: (string) $code);

        if (MultilingualHelper::hasLanguageTable(tableName: '#__alfa_categories', langTag: $tag)) {
            $tags[] = $tag;
        }
    }

    $name = static function (int $categoryId, string $name) use ($db, $tags): void {
        foreach ($tags as $tag) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_categories_' . $tag) . ' SET ' . $db->quoteName('name') . ' = ' . $db->quote($name)
                . ' WHERE ' . $db->quoteName('id_category') . ' = ' . $categoryId,
            )->execute();
        }
    };

    // A > B > {D, C}, C after D in the tree's order though made first; U unpublished and R restricted inside B, before
    // both in the order; E inside U; F > G.
    $a = $fx->category(state: 1);
    $b = $fx->category(state: 1);
    $c = $fx->category(state: 1);
    $d = $fx->category(state: 1);
    $u = $fx->category(state: 0);
    $e = $fx->category(state: 1);
    $r = $fx->category(state: 1);
    $f = $fx->category(state: 1);
    $g = $fx->category(state: 1);

    foreach ([$b => $a, $c => $b, $d => $b, $u => $b, $r => $b, $e => $u, $g => $f] as $child => $parent) {
        $setColumn($child, 'parent_id', $parent);
    }

    $setColumn($c, 'ordering', 2);
    $setColumn($d, 'ordering', 1);
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_categories_usergroups') . ' (' . implode(', ', $db->quoteName(['category_id', 'usergroup_id'])) . ')'
        . ' VALUES (' . $r . ', ' . $fx->superUserGroupId() . ')',
    )->execute();

    $names = [
        $a => 'Alpha & <co> ' . $run, $b => 'Bravo ' . $run, $c => 'Charlie ' . $run, $d => 'Delta ' . $run,
        $u => 'Uniform ' . $run, $e => 'Echo ' . $run, $r => 'Romeo ' . $run, $f => 'Foxtrot ' . $run, $g => 'Golf ' . $run,
    ];

    foreach ($names as $categoryId => $label) {
        $name($categoryId, $label);
    }

    $inC = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $c]);
    $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $b]);
    $picture = 'images/alfa-test-' . $run . '-thumb.jpg';
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_media') . ' (' . implode(', ', $db->quoteName(['item_id', 'type', 'path', 'thumbnail', 'ordering', 'origin'])) . ')'
        . ' VALUES (' . $c . ', ' . $db->quote('image') . ', ' . $db->quote('images/alfa-test-' . $run . '.jpg') . ', ' . $db->quote($picture) . ', 0, ' . $db->quote('category') . ')',
    )->execute();
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_categories'))->loadResult();
    CategoryHelper::clearCache();

    $separator = html_entity_decode(Text::_('COM_ALFA_VARIABLE_CATEGORY_PATH_SEPARATOR'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $pathOfB = [[1, $names[$a]], [2, $names[$b]]];
    $card = static fn (int $id, array $path, array $inside = ['category-path', 'category-name']): array => [
        'id' => $id, 'href' => $link($id), 'inside' => $path === [] ? array_values(array_diff($inside, ['category-path'])) : $inside,
        'path' => $path, 'seps' => array_fill(0, max(0, \count($path) - 1), [$separator, 'true']), 'name' => $names[$id], 'count' => null, 'image' => null,
    ];

    // [CV18] first, on a page that has drawn no variable yet.
    $prepare('[{acategory ' . $missing . '}|{acategory ' . $missing . ' show=path}|{acategory ' . $missing . ' show=children}]');
    $unstyled = $assetActive('style', 'com_alfa.variables');

    // [CV1] One card.
    $one = $prepare('<p>{acategory ' . $c . '}</p>');
    $prepare('{acategory ' . $a . ' show=path}');
    $styles = array_filter(
        $app->getDocument()->getWebAssetManager()->getAssets('style', true),
        static fn (object $asset): bool => $asset->getName() === 'com_alfa.variables',
    );
    check(
        '[CV18] ★ variables that draw nothing add no stylesheet; a category\'s cards bring the variables\' stylesheet from the component\'s assets, once',
        [$unstyled, $assetActive('style', 'com_alfa.variables'), \count($styles), str_contains((string) (reset($styles) ?: null)?->getUri(false), 'com_alfa/site/variables')],
        [false, true, 1, true],
    );
    check(
        '[CV1] ★ {acategory C}: one list of one card, a link to its page holding the categories above it from the top and its name',
        [$lists($one), $cards($one)],
        [1, [$card($c, $pathOfB)]],
    );
    check(
        '[CV1] ★ the paragraph holding the variable alone gives way to the list; a name is escaped',
        [str_starts_with(trim($one), '<ul class="category-cards">'), str_contains($one, htmlspecialchars($names[$a], ENT_QUOTES, 'UTF-8')), str_contains($one, '<co>')],
        [true, true, false],
    );
    check('[CV1] a top-level category\'s card has no path', $cards($prepare('{acategory ' . $a . '}')), [$card($a, [])]);

    // [CV2] A list.
    check(
        '[CV2] ★ {acategory C,A,B}: the cards in the order written, in one list',
        [$lists($list = $prepare('{acategory ' . $c . ',' . $a . ',' . $b . '}')), $cardIds($list)],
        [1, [$c, $a, $b]],
    );
    check(
        '[CV2] a category written twice is drawn once; spaces after the commas are allowed',
        [$cardIds($prepare('{acategory ' . $c . ',' . $a . ',' . $c . '}')), $cardIds($prepare('{acategory ' . $c . ', ' . $a . '}'))],
        [[$c, $a], [$c, $a]],
    );

    // [CV3] The categories inside one.
    $children = $prepare('{acategory ' . $b . ' show=children}');
    check(
        '[CV3] ★ {acategory B show=children}: the categories inside B in the tree\'s order, each with its path; the unpublished and the restricted one left out',
        [$lists($children), $cards($children)],
        [1, [$card($d, [[1, $names[$a]], [2, $names[$b]]]), $card($c, $pathOfB)]],
    );

    // [CV4] The categories inside several.
    check(
        '[CV4] ★ {acategory B,F show=children}: the children of B, then those of F, in one list',
        [$lists($both = $prepare('{acategory ' . $b . ',' . $f . ' show=children}')), $cardIds($both)],
        [1, [$d, $c, $g]],
    );
    check(
        '[CV4] written the other way round, the other order; a parent written twice counts once',
        [$cardIds($prepare('{acategory ' . $f . ',' . $b . ' show=children}')), $cardIds($prepare('{acategory ' . $b . ',' . $f . ',' . $b . ' show=children}'))],
        [[$g, $d, $c], [$d, $c, $g]],
    );

    // [CV5] Its products.
    $grid = $prepare('{acategory ' . $c . ' show=products}');
    preg_match('/<p class="products-more">\s*<a href="([^"]*)"/', $grid, $more);
    check(
        '[CV5] ★ {acategory C show=products}: the products grid as before, then the link to the category\'s page',
        [str_contains($grid, '<div class="alfa-products">'), $productIds($grid), html_entity_decode($more[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), $lists($grid)],
        [true, [$inC], $link($c), 0],
    );

    // [CV10] One read per kind, before any picture of these categories is remembered.
    $few = '{acategory ' . $d . ' image=1}';
    $many = '{acategory ' . $c . ',' . $a . ',' . $b . ' image=1}{acategory ' . $b . ',' . $f . ' show=children}{acategory ' . $c . ' show=path}'
        . '{acategory ' . $g . '}{acategory ' . $u . '}{acategory ' . $r . ' show=path}{acategory ' . $missing . '}';
    [, $fewReads] = $reads(static fn (): string => $prepare($few));
    [$manyText, $manyReads] = $reads(static fn (): string => $prepare($many . $many));
    [$again, $againReads] = $reads(static fn (): string => $prepare($many . $many, 'com_content.article', false));
    check('[CV10] ★ a text of one category variable reads the tree, the reach and the pictures once each', $fewReads, ['tree' => 1, 'reach' => 1, 'pictures' => 1]);
    check('[CV10] ★ and a text of many, each written twice, the same', $manyReads, ['tree' => 1, 'reach' => 1, 'pictures' => 1]);
    check('[CV10] ★ the same text again reads none of them, and reads the same', [$againReads, $again === $manyText], [['tree' => 0, 'reach' => 0, 'pictures' => 0], true]);

    // [CV6] The path.
    $trail = $prepare('<p>{acategory ' . $c . ' show=path}</p>');
    check(
        '[CV6] ★ {acategory C show=path}: the categories from the top down to C, C last, each a link to its page, between hidden separators',
        [str_starts_with(trim($trail), '<nav class="category-trail">'), $trails($trail), $lists($trail)],
        [true, [[
            'parts' => [[1, $names[$a], $link($a)], [2, $names[$b], $link($b)], [3, $names[$c], $link($c)]],
            'seps' => [[$separator, 'true'], [$separator, 'true']],
        ]], 0],
    );
    check('[CV6] a top-level category\'s path is itself alone', $trails($prepare('{acategory ' . $a . ' show=path}')), [['parts' => [[1, $names[$a], $link($a)]], 'seps' => []]]);

    // [CV7] Pictures.
    $pictured = $cards($prepare('{acategory ' . $c . ',' . $a . ' image=1}'));
    check(
        '[CV7] ★ image=1: the category\'s picture first in the link, alt=""; a category without one has none',
        [
            $pictured[0]['inside'] ?? null,
            str_contains((string) ($pictured[0]['image'][0] ?? ''), $picture),
            $pictured[0]['image'][1] ?? 'missing',
            $pictured[1]['inside'] ?? null,
            $pictured[1]['image'] ?? null,
        ],
        [['category-image', 'category-path', 'category-name'], true, '', ['category-name'], null],
    );
    check('[CV7] without image=1 no picture is drawn', array_column($cards($prepare('{acategory ' . $c . '}')), 'image'), [null]);

    // [CV8] Numbers of products.
    $includes = (bool) PageParams::of($app)->get('include_subcategories', 1);
    $counted = $cards($prepare('{acategory ' . $a . ',' . $b . ',' . $c . ' count=1}'));
    $number = static fn (int $n): string => Text::sprintf('COM_ALFA_VARIABLE_CATEGORY_COUNT', $n);
    check(
        '[CV8] ★ count=1: the number of products inside the name, as the category\'s page counts them (subcategories ' . ($includes ? 'included' : 'not included') . ')',
        [array_column($counted, 'count'), array_column($counted, 'name')],
        [$includes ? [$number(2), $number(2), $number(1)] : [$number(0), $number(1), $number(1)], [$names[$a], $names[$b], $names[$c]]],
    );
    check(
        '[CV8] with children too, and without count=1 none',
        [array_column($cards($prepare('{acategory ' . $b . ' show=children count=1}')), 'count'), array_column($cards($prepare('{acategory ' . $c . '}')), 'count')],
        [[$number(0), $number(1)], [null]],
    );

    // [CV9] What the visitor is not shown.
    check(
        '[CV9] ★ an unpublished category, one under it, one restricted and one that does not exist print nothing, as a card, a path or a parent',
        $prepare(
            '[{acategory ' . $u . '}|{acategory ' . $e . '}|{acategory ' . $r . '}|{acategory ' . $missing . '}|{acategory ' . $u . ' show=path}|{acategory ' . $e . ' show=path}'
            . '|{acategory ' . $r . ' show=path}|{acategory ' . $u . ' show=children}|{acategory ' . $r . ' show=children}|{acategory ' . $c . ' show=children}|{acategory ' . $u . ',' . $e . ',' . $r . '}]',
        ),
        '[||||||||||]',
    );
    check(
        '[CV9] ★ and are left out of a list',
        $cardIds($prepare('{acategory ' . $u . ',' . $c . ',' . $r . ',' . $e . ',' . $missing . ',' . $a . '}')),
        [$c, $a],
    );

    // [CV19] The category's own page, as its view reads it from the request: the category, or the error it is refused with.
    $trashed = $fx->category(state: -2);
    $setColumn($trashed, 'parent_id', $b);
    $pageOf = static function (int $categoryId) use ($app): array {
        CategoryCards::forget();
        $input = $app->getInput();
        $before = [];

        foreach (['option' => 'com_alfa', 'view' => 'items', 'id' => null, 'category_id' => $categoryId] as $key => $value) {
            $before[$key] = $input->get($key, null, 'raw');
            $input->set($key, $value);
        }

        try {
            $category = Models::create(ItemsModel::class, [])->getItemsCategory();

            return [\is_object($category) ? (int) $category->id : $category, null];
        } catch (\Throwable $e) {
            return [null, $e->getCode()];
        } finally {
            foreach ($before as $key => $value) {
                $input->set($key, $value);
            }
        }
    };
    /** A listing of the category drawn elsewhere, a module's tab: it lists, whatever the category's own page answers. */
    $tabOf = static function (int $categoryId): string {
        $model = Models::create(ItemsModel::class, ['ignore_request' => true])->setCategoryContext(categoryId: $categoryId);

        foreach (['list.limit' => 0, 'list.start' => 0, 'list.ordering' => 'a.id', 'list.direction' => 'ASC', 'list.fullordering' => 'a.id ASC'] as $key => $value) {
            $model->setState($key, $value);
        }

        try {
            return \is_array($model->getItems()) ? 'listed' : 'not listed';
        } catch (\Throwable $e) {
            return \get_class($e) . ' ' . $e->getCode();
        }
    };
    $guestPages = [$pageOf($c), $pageOf($b), $pageOf($u), $pageOf($e), $pageOf($r), $pageOf($trashed), $pageOf($missing)];
    $guestTabs = [$tabOf($u), $tabOf($e), $tabOf($r), $tabOf($missing)];
    $visitor = $app->getIdentity();
    $editorId = (int) $db->setQuery(
        'SELECT m.user_id FROM ' . $db->quoteName('#__user_usergroup_map', 'm')
        . ' INNER JOIN ' . $db->quoteName('#__users', 'u') . ' ON u.id = m.user_id AND u.block = 0'
        . ' WHERE m.group_id = ' . $fx->superUserGroupId() . ' ORDER BY m.user_id',
        0,
        1,
    )->loadResult();
    $app->loadIdentity(new User($editorId));

    try {
        $editorPages = [$editorId > 0, $pageOf($u), $pageOf($e), $pageOf($r), $pageOf($trashed), $pageOf($missing)];
    } finally {
        $app->loadIdentity($visitor);
        CategoryCards::forget();
    }

    check(
        '[CV19] ★ to the guest, the category\'s page opens for a published category under published ones; an unpublished one, one under it, one restricted to another group, a trashed one and one that does not exist are refused with a 404, as their cards are left out',
        $guestPages,
        [[$c, null], [$b, null], [null, 404], [null, 404], [null, 404], [null, 404], [null, 404]],
    );
    check(
        '[CV19] ★ whoever may edit categories (a Super User) opens the unpublished one, the one under it and the one their group may see; a trashed one and one that does not exist stay refused',
        $editorPages,
        [true, [$u, null], [$e, null], [$r, null], [null, 404], [null, 404]],
    );
    check(
        '[CV19] a listing of such a category drawn elsewhere (a module\'s tab) still lists, to the guest',
        $guestTabs,
        ['listed', 'listed', 'listed', 'listed'],
    );

    // [CV11] The display limits.
    $limit = '{acategory ' . implode(',', range($missing + 101, $missing + 100 + TextVariables::CATEGORY_CARDS_PER_TEXT)) . '}';
    $grids = '';

    for ($i = 1; $i < TextVariables::CATEGORIES_PER_TEXT; $i++) {
        $grids .= '{acategory ' . ($missing + 300 + $i) . ' show=products}';
    }

    check(
        '[CV11] a category beyond the categories a text shows as cards or paths prints nothing as either; a products grid keeps its own limit',
        [
            $prepare($limit . '[{acategory ' . $a . '}|{acategory ' . $c . ' show=path}|{acategory ' . $b . ' show=children}]'),
            $productIds($prepare($limit . $grids . '[{acategory ' . $c . ' show=products}]')),
        ],
        ['[||]', [$inC]],
    );

    // [CV12] Where cards are not drawn, and what is refused.
    check(
        '[CV12] in the search index\'s context the variables are taken out, the paragraph that held one alone with it',
        $prepare('<p>{acategory ' . $c . '}</p><p>Words {acategory ' . $c . ' show=path} stay.</p>', 'com_finder.indexer'),
        '<p>Words  stay.</p>',
    );
    check(
        '[CV12] a list with show=path or show=products, an unknown show= and image=2 print nothing',
        $prepare('[{acategory ' . $c . ',' . $a . ' show=path}|{acategory ' . $c . ',' . $a . ' show=products}|{acategory ' . $c . ' show=tree}|{acategory ' . $c . ' image=2}]'),
        '[|||]',
    );

    // [CV13] to [CV16] A category's products after the filters of its page, and the whole shop's.
    $moment = Factory::getDate()->toSql();
    $manufacturer = static function () use ($db, $moment): int {
        $row = (object) ['state' => 1, 'modified' => $moment];
        $db->insertObject('#__alfa_manufacturers', $row, 'id');

        return (int) $row->id;
    };
    $pairsInto = static function (string $table, array $columns, array $rows) use ($db): void {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', $db->quoteName($columns)) . ') VALUES '
            . implode(', ', array_map(static fn (array $row): string => '(' . implode(', ', array_map('intval', $row)) . ')', $rows)),
        )->execute();
    };
    $m1 = $manufacturer();
    $m2 = $manufacturer();
    $m3 = $manufacturer();
    $k = $fx->category(state: 1);
    $s = $fx->category(state: 1);
    $fx->discount(value: 10.0, name: 'CV sale ' . $run, categoryId: $s);
    $tone = $fx->choiceField(values: ['Red', 'Blue'], categoryId: $k);
    $toneId = (int) $tone['field_id'];
    $red = (int) $tone['values']['Red'];
    $blue = (int) $tone['values']['Blue'];
    $product = static function (int $categoryId, float $price, array $columns) use ($fx): int {
        $itemId = $fx->item(columns: array_replace(['state' => 1, 'manage_stock' => 0, 'id_category_default' => $categoryId, ItemLabels::NEW_COLUMN => ItemLabels::NEW_NEVER], $columns));
        $fx->price(itemId: $itemId, combinationId: null, value: $price);

        return $itemId;
    };
    $q1 = $product($k, 10.0, ['featured' => 1]);
    $q2 = $product($s, 1000.0, []);
    $q3 = $product($k, 100.0, [ItemLabels::NEW_COLUMN => ItemLabels::NEW_ALWAYS]);
    $q4 = $product($k, 300.0, []);
    $pairsInto('#__alfa_items_categories', ['item_id', 'category_id'], [[$q2, $k]]);
    $pairsInto('#__alfa_items_manufacturers', ['item_id', 'manufacturer_id'], [[$q1, $m1], [$q3, $m1], [$q2, $m2], [$q4, $m2], [$q4, $m3]]);
    $pairsInto('#__alfa_item_info_values', ['item_id', 'value_id'], [[$q1, $red], [$q4, $blue]]);
    (new ItemFieldValueProjection())->syncItems([$q1, $q2, $q3, $q4]);
    // M3 deleted as the shop deletes a manufacturer: its row and its products' links.
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_items_manufacturers') . ' WHERE ' . $db->quoteName('manufacturer_id') . ' = ' . $m3)->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_manufacturers') . ' WHERE ' . $db->quoteName('id') . ' = ' . $m3)->execute();
    CategoryHelper::clearCache();

    // The visitor's prices, written for the run's products. As on the page: while the shop sells only from its
    // catalogue no price filter applies and the sale lists nothing; while the visitor's prices cannot be read every price
    // filter lists nothing.
    $sells = ShopMode::sellsOnline();
    $priced = $sells && Models::create(ItemsModel::class, ['ignore_request' => true])->pricesReadable();

    if ($priced && PriceIndexSyncService::readContext(context: PriceContext::fromSession()) !== null) {
        (new PriceIndexSyncService())->syncItems([$q1, $q2, $q3, $q4]);
    }

    echo '  note ', !$sells ? 'the shop sells from its catalogue only: no price filter applies' : ($priced ? 'the visitor\'s prices are read: the price filters narrow' : 'the visitor\'s prices are not read: every price filter lists nothing'), "\n";
    /** What a price filter lists of the run's products: these while prices are read, every one in catalogue mode, else none. */
    $byPrice = static fn (array $ids, array $all): array => $priced ? $ids : ($sells ? [] : $all);

    /** The category page's own first products with these filters in its address: ItemsModel read from the request. */
    $page = static function (int $categoryId, array $filter, int $count) use ($app): array {
        $input = $app->getInput();
        $before = ['option' => $input->get('option'), 'view' => $input->get('view'), 'id' => $input->get('id'), 'category_id' => $input->get('category_id'), 'filter' => $input->get('filter', null, 'array')];
        $input->set('option', 'com_alfa');
        $input->set('view', 'items');
        $input->set('category_id', $categoryId);
        $input->set('filter', $filter);

        try {
            $model = Models::create(ItemsModel::class, []);

            return \array_slice(array_map(static fn (object $row): int => (int) $row->id, array_values(array_filter((array) $model->getItems(), 'is_object'))), 0, $count);
        } finally {
            foreach ($before as $key => $value) {
                $input->set($key, $value);
            }
        }
    };
    $grid = static fn (string $said): array => $productIds($prepare('{acategory ' . $said . '}'));
    $sorted = static function (array $ids): array {
        sort($ids);

        return $ids;
    };
    $field = 'field' . $toneId;

    // [CV13] Each filter alone.
    $alone = [
        'manufacturer=' . $m1 => [['manufacturer' => (string) $m1], [$q1, $q3]],
        'price_max=50' => [['price_max' => '50'], $byPrice([$q1], [$q1, $q2, $q3, $q4])],
        'price_min=500' => [['price_min' => '500'], $byPrice([$q2], [$q1, $q2, $q3, $q4])],
        'on_sale=1' => [['on_sale' => '1'], null],
        'new=1' => [['new' => '1'], [$q3]],
        'featured=1' => [['featured' => '1'], [$q1]],
        $field . '=' . $red => [['fields' => [$toneId => (string) $red]], [$q1]],
    ];
    $asPage = [];
    $asFixtures = [];

    foreach ($alone as $said => [$filter, $want]) {
        $got = $grid($k . ' show=products count=8 ' . $said);
        $asPage[$said] = $got === $page($k, $filter, 8);
        $asFixtures[$said] = $want === null ? (!$priced || \in_array($q2, $got, true)) : $sorted($got) === $sorted($want);
    }

    check('[CV13] ★ each filter alone: the grid is the category page\'s own listing with it in its address', $asPage, array_fill_keys(array_keys($alone), true));
    check('[CV13] ★ and holds the products the fixtures say (on sale: the discounted one among them while prices are read)', $asFixtures, array_fill_keys(array_keys($alone), true));

    // [CV14] Two together.
    $together = [
        'manufacturer=' . $m1 . ' featured=1' => [['manufacturer' => (string) $m1, 'featured' => '1'], [$q1]],
        'manufacturer=' . $m2 . ' price_max=500' => [['manufacturer' => (string) $m2, 'price_max' => '500'], $byPrice([$q4], [$q2, $q4])],
        'new=1 ' . $field . '=' . $red => [['new' => '1', 'fields' => [$toneId => (string) $red]], []],
    ];
    $asPage = [];
    $asFixtures = [];

    foreach ($together as $said => [$filter, $want]) {
        $got = $grid($k . ' show=products count=8 ' . $said);
        $asPage[$said] = $got === $page($k, $filter, 8);
        $asFixtures[$said] = $sorted($got) === $sorted($want);
    }

    check('[CV14] ★ two filters together narrow as the page narrows, both applying', [$asPage, $asFixtures], [array_fill_keys(array_keys($together), true), array_fill_keys(array_keys($together), true)]);

    // [CV15] The whole shop.
    $whole = $prepare('{acategory all show=products count=8 manufacturer=' . $m1 . '}');
    preg_match('/<p class="products-more">\s*<a href="([^"]*)">(.*?)<\/a>/s', $whole, $more);
    check(
        '[CV15] ★ {acategory all show=products manufacturer=M1}: the whole shop\'s products of M1 as its products page lists them, then the link to that page',
        [
            $productIds($whole),
            $sorted($productIds($whole)),
            html_entity_decode($more[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            trim($more[2] ?? ''),
        ],
        [$page(0, ['manufacturer' => (string) $m1], 8), $sorted([$q1, $q3]), Route::_('index.php?option=com_alfa&view=items&filter[manufacturer][]=' . $m1, false), Text::_('COM_ALFA_VARIABLE_ALL_PRODUCTS_LINK')],
    );
    $wholeSale = $grid('all show=products count=8 manufacturer=' . $m2 . ' on_sale=1');
    check(
        '[CV15] with two filters the same; link=0 draws no link',
        [
            $wholeSale === $page(0, ['manufacturer' => (string) $m2, 'on_sale' => '1'], 8),
            !$priced || \in_array($q2, $wholeSale, true),
            str_contains($prepare('{acategory all show=products manufacturer=' . $m1 . ' link=0}'), 'products-more'),
        ],
        [true, true, false],
    );

    // [CV16] A deleted value, and the limit.
    check(
        '[CV16] ★ a deleted manufacturer drops out of its list; one of only deleted values lists nothing, as the page, and prints nothing',
        [
            $grid($k . ' show=products count=8 manufacturer=' . $m3 . ',' . $m2),
            $sorted($grid($k . ' show=products count=8 manufacturer=' . $m2)),
            $page($k, ['manufacturer' => (string) $m3], 8),
            $prepare('[{acategory ' . $k . ' show=products manufacturer=' . $m3 . '}]'),
        ],
        [$grid($k . ' show=products count=8 manufacturer=' . $m2), $sorted([$q2, $q4]), [], '[]'],
    );
    $five = '';

    foreach (['manufacturer=' . $m1, 'manufacturer=' . $m2, 'new=1', 'featured=1'] as $said) {
        $five .= '{acategory ' . $k . ' show=products ' . $said . '}';
    }

    $limited = $prepare($five . '[{acategory ' . $k . ' show=products ' . $field . '=' . $red . '}]');
    check(
        '[CV16] a text shows ' . TextVariables::CATEGORIES_PER_TEXT . ' products grids at most: the same category with other filters counts again',
        [substr_count($limited, '<div class="alfa-products">'), str_ends_with($limited, '[]')],
        [TextVariables::CATEGORIES_PER_TEXT, true],
    );

    // [CV17] The link under a filtered grid.
    /** The page at a not yet routed address, as a visitor's click on its routed form reads it: its products, in order. */
    $pageAt = static function (string $address) use ($app): array {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $vars);
        $input = $app->getInput();
        $keys = ['option', 'view', 'id', 'category_id', 'filter', 'list'];
        $before = [];

        foreach ($keys as $key) {
            $before[$key] = $input->get($key, null, 'raw');
            $input->set($key, $vars[$key] ?? null);
        }

        try {
            return array_map(static fn (object $row): int => (int) $row->id, array_values(array_filter((array) Models::create(ItemsModel::class, [])->getItems(), 'is_object')));
        } finally {
            foreach ($before as $key => $value) {
                $input->set($key, $value);
            }
        }
    };
    /** A grid's products and the address its link leads to, unescaped. */
    $linked = static function (string $said) use ($prepare, $productIds): array {
        $html = $prepare('{acategory ' . $said . '}');
        preg_match('/<p class="products-more">\s*<a href="([^"]*)"/', $html, $more);

        return [$productIds($html), html_entity_decode($more[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    };
    $asked = [
        // The category's two products of M2, the oldest first: the grid shows one.
        $k . ' show=products count=1 manufacturer=' . $m2 . ' order=oldest' => [
            'index.php?option=com_alfa&view=items&category_id=' . $k . '&filter[manufacturer][]=' . $m2 . '&list[fullordering]=a.id%20ASC',
            [$q2, $q4],
        ],
        // Two manufacturers and two values of the field, the newest first.
        $k . ' show=products count=1 manufacturer=' . $m1 . ',' . $m2 . ' ' . $field . '=' . $red . ',' . $blue . ' order=newest' => [
            'index.php?option=com_alfa&view=items&category_id=' . $k . '&filter[manufacturer][]=' . $m1 . '&filter[manufacturer][]=' . $m2
            . '&filter[fields][' . $toneId . '][]=' . $red . '&filter[fields][' . $toneId . '][]=' . $blue . '&list[fullordering]=a.id%20DESC',
            [$q4, $q1],
        ],
        // The whole shop's products of M1, the oldest first.
        'all show=products count=1 manufacturer=' . $m1 . ' order=oldest' => [
            'index.php?option=com_alfa&view=items&filter[manufacturer][]=' . $m1 . '&list[fullordering]=a.id%20ASC',
            [$q1, $q3],
        ],
    ];
    $hrefs = [];
    $opened = [];
    $wanted = [];

    foreach ($asked as $said => [$address, $want]) {
        [$shown, $href] = $linked($said);
        $listed = $pageAt($address);
        $hrefs[$said] = $href === Route::_($address, false);
        $opened[$said] = [$shown, \array_slice($listed, 0, \count($shown)), $listed];
        $wanted[$said] = [[$want[0]], [$want[0]], $want];
    }

    check('[CV17] ★ the link\'s address is the category\'s page, or the shop\'s products page, with the grid\'s filters and order in the page\'s own form, routed', $hrefs, array_fill_keys(array_keys($asked), true));
    check('[CV17] ★ the page at that address lists the grid\'s products first, then the rest', $opened, $wanted);
} finally {
    $fx->rollback();

    foreach ($kept as $key => $value) {
        $value === null ? $params->remove($key) : $params->set($key, $value);
    }

    CategoryHelper::clearCache();
    CategoryCards::forget();
    ProductCards::forget();
}

$after = $census();
$moved = [];

foreach ($before as $key => $count) {
    if (($after[$key] ?? null) !== $count && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$count, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [T1] {$busy}\n";
}

check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

echo "\ncategory variables: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

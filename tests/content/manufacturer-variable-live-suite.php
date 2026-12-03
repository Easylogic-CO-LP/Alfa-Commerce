<?php

/**
 * A SHOP'S MANUFACTURERS IN A TEXT: {amanufacturer ID}, {amanufacturer ID,ID,ID} AND {amanufacturer ID show=products},
 * ON A LIVE SITE.
 *
 * Alfa Commerce's system plugin draws the shop's variables in a text that runs Joomla's content plugins (TextVariables,
 * through the layouts tokens/amanufacturer.php and tokens/amanufacturer_products.php). A manufacturer is drawn as a
 * card (a link to its page holding its logo and its name) or as its first products, of every category, after the
 * filters of a category's products. Every arm runs the real path: the text through HTMLHelper::_('content.prepare')
 * with the system plugin as installed and enabled, on a page of the site, and every drawing is checked by its markup.
 *
 *   [MV1]  ★ bounded: a text of one manufacturer card reads the manufacturers with one statement and their logos with
 *          one more; a text of many cards, each written twice, the same; cards that all leave the logo out (logo=0)
 *          read no logo.
 *   [MV2]  ★ {amanufacturer M1}: one ul.manufacturer-cards holding one li.manufacturer-card[data-manufacturer], its
 *          a.manufacturer-card-link to the manufacturer's page holding span.manufacturer-logo (an img of its logo,
 *          alt="" beside the name) then span.manufacturer-name; the paragraph holding the variable alone gives way to
 *          it; the name is escaped.
 *   [MV3]  ★ {amanufacturer M1,M2}: the cards in the order written, in one list; a manufacturer written twice once;
 *          spaces after the commas allowed; a manufacturer without a logo shows its name alone.
 *   [MV4]  ★ logo=0 leaves the logo out, name=0 the name, the logo's alt then being the name; a manufacturer without a
 *          logo keeps its name under name=0, so a card is never an empty link.
 *   [MV5]  ★ {amanufacturer M1 show=products}: the products of M1 in every category, as the shop's list of all its
 *          products lists them with filter[manufacturer]=M1 in its address (the oracle: ItemsModel read from the
 *          request), then the link to that list, worded "All products of" the name, written as the link under a
 *          category's products is (TextTokens::address(): filter[manufacturer][]=M1, routed); link=0 none.
 *   [MV6]  ★ each filter alone (price_max=, price_min=, on_sale=1, new=1, featured=1, field<N>=): the grid is that list
 *          with the filter in its address too, and holds the products the fixtures say; two filters narrow together;
 *          the link after the grid carries the filters and the sort, each value of a list its own key.
 *   [MV7]  ★ count= and order=: the products in the order asked (oldest, newest), as many as asked.
 *   [MV8]  ★ not shown: an unpublished manufacturer and one that does not exist print nothing, as a card or as
 *          products (the unpublished one's product is published), and are left out of a list.
 *   [MV9]  the display limits: a manufacturer beyond TextVariables::MANUFACTURER_CARDS_PER_TEXT prints nothing as a
 *          card; its products keep the limit of the products grids, shared with the categories' grids.
 *   [MV10] the search index's context takes the variables out, and so do the texts shown without the content plugins
 *          (AlfaHelper::withoutPluginTokens(), a meta description made from a text); a variable the parser refuses (a
 *          list with show=products, show=children, logo=2, a filter on the cards) prints nothing.
 *   [MV11] ★ the variables' stylesheet (com_alfa.variables, media/css/site/variables.css): manufacturer variables that
 *          draw nothing do not bring it; manufacturer cards do, from the component's assets, once.
 *   [MV12] ★ the manufacturer's own page (the site's ManufacturerModel), to the guest: a published manufacturer is read;
 *          an unpublished one, and one that does not exist, are refused with a 404, as its cards leave it out.
 *   [T1]   every table of the schema holds exactly the rows it held, read on a second connection, but those the
 *          shop writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: two categories of this run's own, K1 and K2, a discount on K2; three manufacturers of the run's own, M1
 * with a logo (a picture of origin manufacturer) and a name with characters to escape, M2 without a logo, MU
 * unpublished; products: of M1 one in K1 priced 10 and featured, one in K2 priced 1000 (on sale through K2's
 * discount), one in K1 priced 100 and new; of M2 one in K2 priced 300; of MU one in K1; the first and the third
 * carrying a value of a field of the run's own; never new but the third. The manufacturers' names are set in every
 * content language; the field index and, while the visitor's prices can be read, the price index written for the
 * products. All written inside the fixture transaction and rolled back. Nothing survives the run and no shop stock is
 * read or moved (no product manages its stock). The visitor is a guest.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/manufacturer-variable-live-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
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
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ItemFieldValueProjection;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Alfa\Component\Alfa\Site\Model\ManufacturerModel;
use Alfa\Component\Alfa\Site\Service\Catalog\CategoryCards;
use Alfa\Component\Alfa\Site\Service\Catalog\ManufacturerCards;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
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

echo "A shop's manufacturers in a text\n", str_repeat('=', 70), "\n";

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
$prepare = static function (string $text, string $context = 'com_content.article'): string {
    ProductCards::forget();
    CategoryCards::forget();
    ManufacturerCards::forget();

    return (string) HTMLHelper::_('content.prepare', $text, '', $context);
};

/** The statements a call runs, by what they read: the manufacturers, their logos. */
$reads = static function (callable $call) use ($db, $p): array {
    $monitor = new DebugMonitor();
    $db->setMonitor($monitor);

    try {
        $call();
    } finally {
        $db->setMonitor(null);
    }

    $logs = array_map(static fn (string $sql): string => ltrim($sql), $monitor->getLogs());
    $count = static fn (callable $is): int => \count(array_filter($logs, $is));

    return [
        'manufacturers' => $count(static fn (string $sql): bool => str_contains($sql, '`' . $p . 'alfa_manufacturers` AS `a`') && str_contains($sql, '`a`.`state` = 1')),
        'logos' => $count(static fn (string $sql): bool => str_contains($sql, '`' . $p . 'alfa_media`') && str_contains($sql, "'manufacturer'")),
    ];
};

/** The markup of a text, as a document to query. */
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><div id="text">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
};

$class = static fn (string $name): string => 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")';

/** The cards of a text, each as its markup holds it: its manufacturer, link, the classes inside the link in order, logo, name. */
$cards = static function (string $html) use ($dom, $class): array {
    $x = $dom($html);
    $out = [];

    foreach ($x->query('//ul[' . $class('manufacturer-cards') . ']/li[' . $class('manufacturer-card') . ']') as $li) {
        $link = $x->query('a[' . $class('manufacturer-card-link') . ']', $li)->item(0);
        $name = $link ? $x->query('span[' . $class('manufacturer-name') . ']', $link)->item(0) : null;
        $img = $link ? $x->query('span[' . $class('manufacturer-logo') . ']/img', $link)->item(0) : null;
        $inside = [];

        foreach ($link?->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement) {
                $inside[] = $node->getAttribute('class');
            }
        }

        $out[] = [
            'id' => (int) $li->getAttribute('data-manufacturer'),
            'href' => $link?->getAttribute('href'),
            'inside' => $inside,
            'logo' => $img ? [$img->getAttribute('src'), $img->hasAttribute('alt') ? $img->getAttribute('alt') : null] : null,
            'name' => $name ? trim($name->textContent) : null,
        ];
    }

    return $out;
};

$cardIds = static fn (string $html): array => array_column($cards($html), 'id');
$lists = static fn (string $html): int => $dom($html)->query('//ul[' . $class('manufacturer-cards') . ']')->length;

/** The product ids of a products grid's cards, in their order. */
$productIds = static function (string $html): array {
    preg_match_all('/<article class="list-item" data-item-id="(\d+)"/', $html, $ids);

    return array_map('intval', $ids[1]);
};

/** The link after a products grid: its address, decoded, and its words. */
$more = static function (string $html): ?array {
    if (preg_match('/<p class="products-more">\s*<a href="([^"]*)">(.*?)<\/a>/s', $html, $found) !== 1) {
        return null;
    }

    return [html_entity_decode($found[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), trim($found[2])];
};

$assetActive = static function (string $type, string $name) use ($app): bool {
    $assets = $app->getDocument()->getWebAssetManager();

    return $assets->assetExists($type, $name) && $assets->isAssetActive($type, $name);
};

$pageOf = static fn (int $manufacturerId): string => Route::_('index.php?option=com_alfa&view=manufacturer&id=' . $manufacturerId, false);

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'MV' . $run);
$fx->begin();

try {
    $moment = Factory::getDate()->toSql();
    $tags = [];

    foreach (array_keys(LanguageHelper::getLanguages('lang_code') ?: []) as $code) {
        $tag = MultilingualHelper::normaliseTag(tag: (string) $code);

        if (MultilingualHelper::hasLanguageTable(tableName: '#__alfa_manufacturers', langTag: $tag)) {
            $tags[] = $tag;
        }
    }

    /** A manufacturer of the run's own, named in every content language. */
    $manufacturer = static function (int $state, string $name) use ($db, $moment, $tags, $run): int {
        $row = (object) ['state' => $state, 'modified' => $moment];
        $db->insertObject('#__alfa_manufacturers', $row, 'id');

        foreach ($tags as $tag) {
            $table = '#__alfa_manufacturers_' . $tag;
            $named = (object) ['id_manufacturer' => (int) $row->id, 'name' => $name];

            if (\in_array('alias', $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadColumn(), true)) {
                $named->alias = 'mv-' . (int) $row->id . '-' . $run;
            }

            $db->insertObject($table, $named);
        }

        return (int) $row->id;
    };
    $pairsInto = static function (string $table, array $columns, array $rows) use ($db): void {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName($table) . ' (' . implode(', ', $db->quoteName($columns)) . ') VALUES '
            . implode(', ', array_map(static fn (array $row): string => '(' . implode(', ', array_map('intval', $row)) . ')', $rows)),
        )->execute();
    };

    $names = [];
    $m1 = $manufacturer(1, $names['m1'] = 'Brembo & <co> ' . $run);
    $m2 = $manufacturer(1, $names['m2'] = 'Ferodo ' . $run);
    $mu = $manufacturer(0, $names['mu'] = 'Hidden ' . $run);
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_manufacturers'))->loadResult();
    $missingCategory = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_categories'))->loadResult();
    $logo = 'images/alfa-test-' . $run . '-logo-thumb.png';
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_media') . ' (' . implode(', ', $db->quoteName(['item_id', 'type', 'path', 'thumbnail', 'ordering', 'origin'])) . ')'
        . ' VALUES (' . $m1 . ', ' . $db->quote('image') . ', ' . $db->quote('images/alfa-test-' . $run . '-logo.png') . ', ' . $db->quote($logo) . ', 0, ' . $db->quote('manufacturer') . ')',
    )->execute();

    $k1 = $fx->category(state: 1);
    $k2 = $fx->category(state: 1);
    $fx->discount(value: 10.0, name: 'MV sale ' . $run, categoryId: $k2);
    $tone = $fx->choiceField(values: ['Red', 'Blue'], categoryId: $k1);
    $toneId = (int) $tone['field_id'];
    $red = (int) $tone['values']['Red'];
    $blue = (int) $tone['values']['Blue'];
    $product = static function (int $categoryId, float $price, array $columns) use ($fx): int {
        $itemId = $fx->item(columns: array_replace(['state' => 1, 'manage_stock' => 0, 'id_category_default' => $categoryId, ItemLabels::NEW_COLUMN => ItemLabels::NEW_NEVER], $columns));
        $fx->price(itemId: $itemId, combinationId: null, value: $price);

        return $itemId;
    };
    $q1 = $product($k1, 10.0, ['featured' => 1]);
    $q2 = $product($k2, 1000.0, []);
    $q3 = $product($k1, 100.0, [ItemLabels::NEW_COLUMN => ItemLabels::NEW_ALWAYS]);
    $q4 = $product($k2, 300.0, []);
    $qu = $product($k1, 50.0, []);
    $pairsInto('#__alfa_items_manufacturers', ['item_id', 'manufacturer_id'], [[$q1, $m1], [$q2, $m1], [$q3, $m1], [$q4, $m2], [$qu, $mu]]);
    $pairsInto('#__alfa_item_info_values', ['item_id', 'value_id'], [[$q1, $red], [$q3, $blue]]);
    (new ItemFieldValueProjection())->syncItems([$q1, $q2, $q3, $q4, $qu]);
    CategoryHelper::clearCache();

    // The visitor's prices, written for the run's products. As on the list: while the shop sells only from its
    // catalogue no price filter applies and the sale lists nothing; while the visitor's prices cannot be read every price
    // filter lists nothing.
    $sells = ShopMode::sellsOnline();
    $priced = $sells && Models::create(ItemsModel::class, ['ignore_request' => true])->pricesReadable();

    if ($priced && PriceIndexSyncService::readContext(context: PriceContext::fromSession()) !== null) {
        (new PriceIndexSyncService())->syncItems([$q1, $q2, $q3, $q4, $qu]);
    }

    echo '  note ', !$sells ? 'the shop sells from its catalogue only: no price filter applies' : ($priced ? 'the visitor\'s prices are read: the price filters narrow' : 'the visitor\'s prices are not read: every price filter lists nothing'), "\n";
    /** What a price filter lists of the run's products: these while prices are read, every one in catalogue mode, else none. */
    $byPrice = static fn (array $ids, array $all): array => $priced ? $ids : ($sells ? [] : $all);

    // [MV11] first, on a page that has drawn no variable yet: variables that draw nothing.
    $prepare('[{amanufacturer ' . $mu . '}|{amanufacturer ' . $missing . '}|{amanufacturer ' . $mu . ' show=products}]');
    $unstyled = $assetActive('style', 'com_alfa.variables');

    // [MV1] One read per kind, before any logo of these manufacturers is remembered.
    $noLogos = $reads(static fn (): string => $prepare('{amanufacturer ' . $m1 . ' logo=0}{amanufacturer ' . $m2 . ',' . $m1 . ' logo=0}'));
    $few = $reads(static fn (): string => $prepare('{amanufacturer ' . $m2 . '}'));
    $many = '{amanufacturer ' . $m1 . '}{amanufacturer ' . $m2 . ',' . $m1 . ' logo=0}{amanufacturer ' . $mu . '}{amanufacturer ' . $missing . ' name=0}{amanufacturer ' . $m1 . ',' . $m2 . ',' . $mu . '}';
    $manyReads = $reads(static fn (): string => $prepare($many . $many));
    check('[MV1] ★ cards that all leave the logo out read the manufacturers once and no logo', $noLogos, ['manufacturers' => 1, 'logos' => 0]);
    check('[MV1] ★ a text of one card reads the manufacturers once and their logos once', $few, ['manufacturers' => 1, 'logos' => 1]);
    check('[MV1] ★ and a text of many, each written twice, the same', $manyReads, ['manufacturers' => 1, 'logos' => 1]);
    $styles = array_filter(
        $app->getDocument()->getWebAssetManager()->getAssets('style', true),
        static fn (object $asset): bool => $asset->getName() === 'com_alfa.variables',
    );
    check(
        '[MV11] ★ manufacturer variables that draw nothing add no stylesheet; manufacturer cards bring the variables\' stylesheet from the component\'s assets, once',
        [$unstyled, $assetActive('style', 'com_alfa.variables'), \count($styles), str_contains((string) (reset($styles) ?: null)?->getUri(false), 'com_alfa/site/variables')],
        [false, true, 1, true],
    );

    $card = static fn (int $id, string $name, ?string $alt, array $inside = ['manufacturer-logo', 'manufacturer-name']): array => [
        'id' => $id, 'href' => $pageOf($id), 'inside' => $inside, 'logo' => $alt === null ? null : [true, $alt], 'name' => \in_array('manufacturer-name', $inside, true) ? $name : null,
    ];
    /** The cards with the logo's address told by whether it is M1's logo. */
    $seen = static fn (string $html): array => array_map(
        static fn (array $one): array => array_replace($one, ['logo' => $one['logo'] === null ? null : [str_contains((string) $one['logo'][0], $logo), $one['logo'][1]]]),
        $cards($html),
    );

    // [MV2] One card.
    $one = $prepare('<p>{amanufacturer ' . $m1 . '}</p>');
    check(
        '[MV2] ★ {amanufacturer M1}: one list of one card, a link to its page holding its logo (alt="") and its name',
        [$lists($one), $seen($one)],
        [1, [$card($m1, $names['m1'], '')]],
    );
    check(
        '[MV2] ★ the paragraph holding the variable alone gives way to the list; the name is escaped',
        [str_starts_with(trim($one), '<ul class="manufacturer-cards">'), str_contains($one, htmlspecialchars($names['m1'], ENT_QUOTES, 'UTF-8')), str_contains($one, '<co>')],
        [true, true, false],
    );

    // [MV3] A list.
    check(
        '[MV3] ★ {amanufacturer M2,M1}: the cards in the order written, in one list; M2 without a logo shows its name alone',
        [$lists($list = $prepare('{amanufacturer ' . $m2 . ',' . $m1 . '}')), $seen($list)],
        [1, [$card($m2, $names['m2'], null, ['manufacturer-name']), $card($m1, $names['m1'], '')]],
    );
    check(
        '[MV3] a manufacturer written twice is drawn once; spaces after the commas are allowed',
        [$cardIds($prepare('{amanufacturer ' . $m1 . ',' . $m2 . ',' . $m1 . '}')), $cardIds($prepare('{amanufacturer ' . $m1 . ', ' . $m2 . '}'))],
        [[$m1, $m2], [$m1, $m2]],
    );

    // [MV4] logo=0 and name=0.
    check(
        '[MV4] ★ logo=0 leaves the logo out; name=0 the name, the logo\'s alt then the name; without a logo name=0 keeps the name',
        [
            $seen($prepare('{amanufacturer ' . $m1 . ' logo=0}')),
            $seen($prepare('{amanufacturer ' . $m1 . ' name=0}')),
            $seen($prepare('{amanufacturer ' . $m1 . ',' . $m2 . ' name=0}')),
        ],
        [
            [$card($m1, $names['m1'], null, ['manufacturer-name'])],
            [$card($m1, $names['m1'], $names['m1'], ['manufacturer-logo'])],
            [$card($m1, $names['m1'], $names['m1'], ['manufacturer-logo']), $card($m2, $names['m2'], null, ['manufacturer-name'])],
        ],
    );

    /** The shop's list of all its products with these filters in its address: ItemsModel read from the request, its first products. */
    $page = static function (array $filter, array $list, int $count) use ($app): array {
        $input = $app->getInput();
        $before = ['option' => $input->get('option'), 'view' => $input->get('view'), 'id' => $input->get('id'), 'category_id' => $input->get('category_id'), 'filter' => $input->get('filter', null, 'array'), 'list' => $input->get('list', null, 'array')];
        $input->set('option', 'com_alfa');
        $input->set('view', 'items');
        $input->set('category_id', 0);
        $input->set('filter', $filter);
        $input->set('list', $list);

        try {
            $model = Models::create(ItemsModel::class, []);

            return \array_slice(array_map(static fn (object $row): int => (int) $row->id, array_values(array_filter((array) $model->getItems(), 'is_object'))), 0, $count);
        } finally {
            foreach ($before as $key => $value) {
                $input->set($key, $value);
            }
        }
    };
    $grid = static fn (string $said): array => $productIds($prepare('{amanufacturer ' . $said . '}'));
    $sorted = static function (array $ids): array {
        sort($ids);

        return $ids;
    };
    $productsOf = static fn (int $manufacturerId, string $query = ''): string => Route::_('index.php?option=com_alfa&view=items&filter[manufacturer][]=' . $manufacturerId . $query, false);
    $words = static fn (string $name): string => Text::sprintf('COM_ALFA_VARIABLE_MANUFACTURER_LINK', htmlspecialchars($name, ENT_QUOTES, 'UTF-8'));

    // [MV5] Its products.
    $products = $prepare('<p>{amanufacturer ' . $m1 . ' show=products count=8}</p>');
    check(
        '[MV5] ★ {amanufacturer M1 show=products}: its products of every category, as the list of all the products filtered by M1, then the link to that list',
        [
            str_contains($products, '<div class="alfa-products">'),
            $productIds($products),
            $sorted($productIds($products)),
            $more($products),
            $lists($products),
        ],
        [
            true,
            $page(['manufacturer' => (string) $m1], [], 8),
            $sorted([$q1, $q2, $q3]),
            [$productsOf($m1), $words($names['m1'])],
            0,
        ],
    );
    check(
        '[MV5] link=0 draws no link; M2\'s products are its own',
        [$more($prepare('{amanufacturer ' . $m1 . ' show=products link=0}')), $grid($m2 . ' show=products count=8')],
        [null, [$q4]],
    );

    // [MV6] The filters.
    $field = 'field' . $toneId;
    $alone = [
        'price_max=50' => [['price_max' => '50'], $byPrice([$q1], [$q1, $q2, $q3])],
        'price_min=500' => [['price_min' => '500'], $byPrice([$q2], [$q1, $q2, $q3])],
        'on_sale=1' => [['on_sale' => '1'], null],
        'new=1' => [['new' => '1'], [$q3]],
        'featured=1' => [['featured' => '1'], [$q1]],
        $field . '=' . $red => [['fields' => [$toneId => (string) $red]], [$q1]],
        $field . '=' . $red . ',' . $blue => [['fields' => [$toneId => $red . ',' . $blue]], [$q1, $q3]],
    ];
    $asList = [];
    $asFixtures = [];

    foreach ($alone as $said => [$filter, $want]) {
        $got = $grid($m1 . ' show=products count=8 ' . $said);
        $asList[$said] = $got === $page(['manufacturer' => (string) $m1] + $filter, [], 8);
        $asFixtures[$said] = $want === null ? (!$priced || \in_array($q2, $got, true)) : $sorted($got) === $sorted($want);
    }

    check('[MV6] ★ each filter alone: the grid is the list of all the products with the manufacturer and the filter in its address', $asList, array_fill_keys(array_keys($alone), true));
    check('[MV6] ★ and holds the products the fixtures say (on sale: the discounted one among them while prices are read)', $asFixtures, array_fill_keys(array_keys($alone), true));
    $both = $grid($m1 . ' show=products count=8 new=1 ' . $field . '=' . $red);
    check(
        '[MV6] ★ two filters narrow together, as the list narrows',
        [$both, $both === $page(['manufacturer' => (string) $m1, 'new' => '1', 'fields' => [$toneId => (string) $red]], [], 8), $sorted($grid($m1 . ' show=products count=8 featured=1 ' . $field . '=' . $red))],
        [[], true, [$q1]],
    );
    check(
        '[MV6] ★ the link after the grid carries the filters and the sort, as the list reads them from its address',
        $more($prepare('{amanufacturer ' . $m1 . ' show=products new=1 ' . $field . '=' . $red . ',' . $blue . ' order=newest}'))[0] ?? null,
        $productsOf($m1, '&filter[new]=1&filter[fields][' . $toneId . '][]=' . $red . '&filter[fields][' . $toneId . '][]=' . $blue . '&list[fullordering]=' . rawurlencode(TextTokens::ORDERS['newest'])),
    );

    // [MV7] How many, and the order.
    check(
        '[MV7] ★ order=oldest and order=newest: the products in that order; count=2 the first two of it',
        [$grid($m1 . ' show=products order=oldest'), $grid($m1 . ' show=products order=newest'), $grid($m1 . ' show=products order=newest count=2')],
        [[$q1, $q2, $q3], [$q3, $q2, $q1], [$q3, $q2]],
    );

    // [MV8] What the visitor is not shown.
    check(
        '[MV8] ★ an unpublished manufacturer and one that does not exist print nothing, as a card or as products',
        $prepare(
            '[{amanufacturer ' . $mu . '}|{amanufacturer ' . $missing . '}|{amanufacturer ' . $mu . ' show=products}|{amanufacturer ' . $missing . ' show=products}'
            . '|{amanufacturer ' . $mu . ',' . $missing . '}]',
        ),
        '[||||]',
    );
    check(
        '[MV8] ★ and are left out of a list',
        $cardIds($prepare('{amanufacturer ' . $mu . ',' . $m2 . ',' . $missing . ',' . $m1 . '}')),
        [$m2, $m1],
    );

    // [MV9] The display limits.
    $limit = '{amanufacturer ' . implode(',', range($missing + 101, $missing + 100 + TextVariables::MANUFACTURER_CARDS_PER_TEXT)) . '}';
    $grids = '';

    for ($i = 1; $i <= TextVariables::CATEGORIES_PER_TEXT; $i++) {
        $grids .= '{acategory ' . ($missingCategory + $i) . ' show=products}';
    }

    $lessOne = substr($grids, 0, (int) strrpos($grids, '{acategory'));
    check(
        '[MV9] a manufacturer beyond the cards a text shows prints nothing as a card, its products still shown',
        [$prepare($limit . '[{amanufacturer ' . $m1 . '}]'), $productIds($prepare($limit . '[{amanufacturer ' . $m1 . ' show=products count=8}]')) !== []],
        ['[]', true],
    );
    check(
        '[MV9] its products share the products grids\' limit with the categories\' grids: the ' . TextVariables::CATEGORIES_PER_TEXT . 'th grid is shown, one more is not',
        [$productIds($prepare($lessOne . '{amanufacturer ' . $m1 . ' show=products count=8}')) !== [], $prepare($grids . '[{amanufacturer ' . $m1 . ' show=products}]')],
        [true, '[]'],
    );

    // [MV10] Where cards are not drawn, and what is refused.
    check(
        '[MV10] in the search index\'s context the variables are taken out, the paragraph that held one alone with it',
        $prepare('<p>{amanufacturer ' . $m1 . '}</p><p>Words {amanufacturer ' . $m1 . ' show=products} stay.</p>', 'com_finder.indexer'),
        '<p>Words  stay.</p>',
    );
    check(
        '[MV10] ★ the texts shown without the content plugins drop them through the one helper; a word that only begins as one stays',
        [
            AlfaHelper::withoutPluginTokens(html: '<p>A {amanufacturer 3} B {amanufacturer 3,5 logo=0} C {amanufacturer 3 show=products count=2} D {amanufacturers 3}</p>'),
            AlfaHelper::metaDescription(text: '<p>Made by {amanufacturer 3}Brembo{amanufacturer 3 show=products}.</p>'),
        ],
        ['<p>A  B  C  D {amanufacturers 3}</p>', 'Made by Brembo.'],
    );
    check(
        '[MV10] a list with show=products, show=children, logo=2 and a filter on the cards print nothing',
        $prepare('[{amanufacturer ' . $m1 . ',' . $m2 . ' show=products}|{amanufacturer ' . $m1 . ' show=children}|{amanufacturer ' . $m1 . ' logo=2}|{amanufacturer ' . $m1 . ' on_sale=1}]'),
        '[|||]',
    );

    // [MV12] The manufacturer's own page.
    $pageRead = static function (int $manufacturerId): array {
        try {
            $item = Models::create(ManufacturerModel::class, ['ignore_request' => true])->getItem($manufacturerId);

            return [\is_object($item) ? (int) $item->id : $item, null];
        } catch (\Throwable $e) {
            return [null, $e->getCode()];
        }
    };
    check(
        '[MV12] ★ to the guest, the manufacturer\'s page reads a published manufacturer, and refuses an unpublished one and one that does not exist with a 404',
        [$pageRead($m1), $pageRead($m2), $pageRead($mu), $pageRead($missing)],
        [[$m1, null], [$m2, null], [null, 404], [null, 404]],
    );
} finally {
    $fx->rollback();
    CategoryHelper::clearCache();
    CategoryCards::forget();
    ManufacturerCards::forget();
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

echo "\nmanufacturer variables: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

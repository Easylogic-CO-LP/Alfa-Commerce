<?php

/**
 * A PRODUCT'S PARTS IN A TEXT: {aitem ID show=image,name,sku,price,button}.
 *
 * Alfa Commerce's system plugin draws only the parts of a product a variable asks for, in the order written, through
 * the layout tokens/aitem_parts.php: its picture, its name, its SKU and its price inside one link to its page, and its
 * card's button outside it. Every arm runs the real path: the text through HTMLHelper::_('content.prepare') with the
 * system plugin as installed and enabled, on a page of the site. The oracle of each part is the product's whole card,
 * {aitem ID} drawn in its own text: the same picture, name, price block and link.
 *
 *   [PP1] ★ the assets: a page whose variables draw nothing gets no stylesheet; parts bring the variables' stylesheet
 *         (com_alfa.variables); parts of no price and no button none of the cards' styles or scripts; a price brings
 *         the product's styles; a button, while the shop sells online, the buy form's scripts and the form token.
 *   [PP2] ★ each part alone: image (the card's picture, alt the product's name), name (the card's), sku, price (the
 *         card's price block, but for the breakdown), each inside a.product-parts-link to the card's page; button
 *         (the card's add to cart, in div.product-parts-buy with the buy form, outside the link) while the shop sells
 *         online, nothing in catalogue mode.
 *   [PP3] ★ the order as written: show=price,name,image draws price, name, image; a button written first stands before
 *         the link, written anywhere else after it; the picture's alt is empty when the name is drawn beside it.
 *   [PP4] ★ a variant: variant=ID shows the variant's own picture, SKU and price, its page opened on it; sku= of the
 *         variant's SKU draws the same.
 *   [PP5] ★ link=0: the parts sit in span.product-parts-link, and no address of the product's page is drawn.
 *   [PP6] ★ a part with nothing prints nothing: a product without a SKU draws no sku part, and a variable asking only
 *         for it prints nothing; a product the visitor may not see prints nothing; a part the parser refuses (cart)
 *         prints nothing.
 *   [PP7] ★ a product with choices: its button is Choose options, a link to its page, never an add to cart, while the
 *         shop sells online; the product's whole card in the same text is the card drawn alone (the parts' read is
 *         kept out of the cards' rows).
 *   [PP8] ★ bounded: a text of parts of several products, by number and by SKU, reads the SKUs and the parts with one
 *         statement each, a text of parts and cards one more for the cards; the same text again reads none. (A product
 *         shown on two variants is read once more for the second, as its cards are.)
 *   [PP9] the display limit: parts count toward TextVariables::CARDS_PER_TEXT with the cards; a product's parts
 *         beyond it print nothing.
 *   [T1]  every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *         writes on its own meanwhile (harness BackgroundTables).
 *
 * Fixtures: a category and products of this run's own (a simple one with a picture, one without a SKU, an unpublished
 * one, one with two variants each with its own picture, SKU and price), their SKUs in the shop's SKU registry; all
 * written inside the fixture transaction and rolled back. Nothing survives the run and no shop stock is read or moved.
 * The visitor is a guest. The categories' cache is not used while the run's categories are read.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/product-parts-live-suite.php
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

use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Alfa\Component\Alfa\Site\Service\Content\TextVariables;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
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

echo "A product's parts in a text\n", str_repeat('=', 70), "\n";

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

/** A text as the content plugins leave it, with nothing remembered from an earlier arm unless told. */
$prepare = static function (string $text, bool $fresh = true): string {
    if ($fresh) {
        ProductCards::forget();
    }

    return (string) HTMLHelper::_('content.prepare', $text, '', 'com_content.article');
};

/** The statements a call runs, by what they read: the SKUs, and the listing's reads (the cards' and the parts'). */
$reads = static function (callable $call) use ($db): array {
    $monitor = new DebugMonitor();
    $db->setMonitor($monitor);

    try {
        $result = $call();
    } finally {
        $db->setMonitor(null);
    }

    $logs = $monitor->getLogs();
    $count = static fn (string $marker): int => \count(array_filter($logs, static fn (string $sql): bool => str_contains($sql, $marker)));

    return [$result, ['skus' => $count('`sku` IN ('), 'listing' => $count('GROUP_CONCAT(cat.category_id')]];
};

/** The markup of a text, as a document to query. */
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    $document->loadHTML('<?xml encoding="UTF-8"><div id="text">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
};

$class = static fn (string $name): string => 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")';

/** A price block as HTML, white space folded and its breakdown taken out, '' when there is none. */
$priceHtml = static function (?DOMNode $node): string {
    if ($node === null) {
        return '';
    }

    foreach (iterator_to_array($node->getElementsByTagName('details')) as $details) {
        $details->parentNode->removeChild($details);
    }

    return trim((string) preg_replace('/\s+/', ' ', (string) $node->ownerDocument->saveHTML($node)));
};

/** An address as a browser follows it: the attribute's value with any entity left in it read. */
$address = static fn (?string $href): ?string => $href === null ? null : html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');

/** What a product's whole card shows: its link, name, picture and price block. */
$cardOf = static function (string $html) use ($dom, $class, $priceHtml, $address): array {
    $x = $dom($html);
    $card = $x->query('//article[' . $class('list-item') . ']')->item(0);

    if ($card === null) {
        return [];
    }

    $title = $x->query('.//div[' . $class('item-title') . ']/a', $card)->item(0);
    $image = $x->query('.//div[' . $class('item-image') . ']//img', $card)->item(0);

    return [
        'link' => $address($title?->getAttribute('href') ?? ''),
        'name' => trim((string) $title?->textContent),
        'image' => $image?->getAttribute('src') ?? '',
        'price' => $priceHtml($x->query('.//*[@data-item-prices]', $card)->item(0)),
    ];
};

/**
 * Each block of parts in a text, as the visitor gets it: its product and variant, its children in order (link or buy),
 * the link's address (null for a span, absent when no link part is drawn), its parts in order, and what each holds.
 */
$partsOf = static function (string $html) use ($dom, $class, $priceHtml, $address): array {
    $x = $dom($html);
    $blocks = [];

    foreach ($x->query('//div[' . $class('product-parts') . ']') as $block) {
        $children = [];

        foreach ($x->query('./*', $block) as $child) {
            $children[] = $child->getAttribute('class');
        }

        $link = $x->query('./*[' . $class('product-parts-link') . ']', $block)->item(0);
        $parts = [];

        foreach ($link === null ? [] : $x->query('./span', $link) as $span) {
            $parts[] = $span->getAttribute('class');
        }

        $image = $x->query('.//span[' . $class('product-parts-image') . ']/img', $block)->item(0);
        $buy = $x->query('./div[' . $class('product-parts-buy') . ']', $block)->item(0);
        $choose = $buy === null ? null : $x->query('.//a[' . $class('item-cart-btn') . ']', $buy)->item(0);

        $blocks[] = [
            'product' => (int) $block->getAttribute('data-product'),
            'variant' => (int) $block->getAttribute('data-variant'),
            'children' => $children,
            'tag' => $link?->nodeName,
            'link' => $address($link?->getAttribute('href')),
            'parts' => $parts,
            'image' => $image === null ? null : [$image->getAttribute('src'), $image->getAttribute('alt')],
            'name' => trim((string) $x->query('.//span[' . $class('product-parts-name') . ']', $block)->item(0)?->textContent),
            'sku' => trim((string) $x->query('.//span[' . $class('product-parts-sku') . ']', $block)->item(0)?->textContent),
            'price' => $priceHtml($x->query('.//span[' . $class('product-parts-price') . ']/*[@data-item-prices]', $block)->item(0)),
            'buy' => $buy === null ? null : [
                'item' => (int) $buy->getAttribute('data-item-id'),
                'form' => $x->query('./form[@data-item-form]', $buy)->length,
                'item_id' => (int) $x->query('.//input[@name="item_id"]/@value', $buy)->item(0)?->nodeValue,
                'add' => $x->query('.//button[@data-action="cart-add"]', $buy)->length,
                'choose' => $choose === null ? null : [trim($choose->textContent), $address($choose->getAttribute('href'))],
            ],
            'hrefs' => $x->query('.//a[@href]', $block)->length,
        ];
    }

    return $blocks;
};

$assetActive = static function (string $type, string $name) use ($app): bool {
    $assets = $app->getDocument()->getWebAssetManager();

    return $assets->assetExists($type, $name) && $assets->isAssetActive($type, $name);
};

/** A fixture product's SKU, and its variants', in the shop's SKU registry, as the writers of a SKU keep it. */
$register = static function (string $sku, int $itemId, int $combinationId) use ($db): void {
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_skus') . ' (' . implode(', ', $db->quoteName(['sku', 'item_id', 'combination_id'])) . ')'
        . ' VALUES (' . $db->quote($sku) . ', ' . $itemId . ', ' . $combinationId . ')',
    )->execute();
};

/** A picture of a product (origin item) or of a variant (origin combination), its thumbnail named after it. */
$picture = static function (int $ownerId, string $origin, string $name) use ($db): void {
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName('#__alfa_media') . ' (' . implode(', ', $db->quoteName(['item_id', 'type', 'path', 'thumbnail', 'ordering', 'origin'])) . ')'
        . ' VALUES (' . $ownerId . ', ' . $db->quote('image') . ', ' . $db->quote('images/' . $name . '.jpg') . ', ' . $db->quote('images/' . $name . '-thumb.jpg') . ', 0, ' . $db->quote($origin) . ')',
    )->execute();
};

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'PP' . $run);
$params = ComponentHelper::getParams('com_alfa');
$kept = ['cache_categories' => $params->get('cache_categories')];
$sells = ShopMode::sellsOnline();
$fx->begin();

try {
    // The categories' cache is never filled with this run's categories, which are rolled back.
    $params->set('cache_categories', 0);
    CategoryHelper::clearCache();

    $category = $fx->category(state: 1);
    $sku = 'PP-' . strtoupper($run) . '-OWN';
    $own = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => $sku]);
    $fx->price(itemId: $own, combinationId: null, value: 10.0);
    $register($sku, $own, 0);
    $picture($own, 'item', 'alfa-test-' . $run . '-own');
    $bare = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->price(itemId: $bare, combinationId: null, value: 20.0);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $db->quoteName('sku') . ' = ' . $db->quote('') . ' WHERE ' . $db->quoteName('id') . ' = ' . $bare)->execute();
    $hidden = $fx->item(columns: ['state' => 0, 'manage_stock' => 0, 'id_category_default' => $category]);
    $fx->price(itemId: $hidden, combinationId: null, value: 30.0);

    // Two variants of their own picture, SKU and price.
    $tone = $fx->choiceField(values: ['Grey', 'Navy'], categoryId: $category);
    $toneId = (int) $tone['field_id'];
    $multi = $fx->item(columns: ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category, 'sku' => 'PP-' . strtoupper($run) . '-MULTI']);
    $fx->price(itemId: $multi, combinationId: null, value: 12.0);
    $register('PP-' . strtoupper($run) . '-MULTI', $multi, 0);
    $variantOf = [];

    foreach ([['Grey', 15.0, 'GRY'], ['Navy', 25.0, 'NAV']] as $ordering => [$valueName, $price, $code]) {
        $variantOf[$valueName] = $fx->combination(itemId: $multi, columns: ['state' => 1, 'ordering' => $ordering, 'sku' => 'PP-' . strtoupper($run) . '-' . $code]);
        $fx->linkValues(combinationId: $variantOf[$valueName], valueIds: [$tone['values'][$valueName]]);
        $fx->price(itemId: $multi, combinationId: $variantOf[$valueName], value: $price);
        $register('PP-' . strtoupper($run) . '-' . $code, $multi, $variantOf[$valueName]);
        $picture($variantOf[$valueName], 'combination', 'alfa-test-' . $run . '-' . strtolower($code));
    }

    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(' . $db->quoteName('id') . '), 0) + 1000 FROM ' . $db->quoteName('#__alfa_items'))->loadResult();

    // [PP1] first, on a page that has drawn no card yet.
    $prepare('[{aitem ' . $missing . ' show=name}|{aitem ' . $hidden . ' show=name,price,button}]');
    $unstyled = $assetActive('style', 'com_alfa.variables');
    $prepare('{aitem ' . $own . ' show=image,name,sku}');
    $nothing = [$assetActive('style', 'com_alfa.variables'), $assetActive('style', 'com_alfa.list'), $assetActive('style', 'com_alfa.item'), $assetActive('script', 'com_alfa.item.addtocart')];
    $prepare('{aitem ' . $own . ' show=price}');
    $priced = [$assetActive('style', 'com_alfa.item'), $assetActive('script', 'com_alfa.item.addtocart')];
    $prepare('{aitem ' . $own . ' show=button}');
    check(
        '[PP1] ★ nothing drawn: no stylesheet; parts: the variables\' stylesheet, and with no price and no button nothing else; a price the product\'s styles; a button, while the shop sells online, the buy form\'s scripts and the form token',
        [$unstyled, $nothing, $priced, [$assetActive('script', 'com_alfa.item.addtocart'), $assetActive('script', 'com_alfa.item.recalculate'), ($app->getDocument()->getScriptOptions('csrf.token') ?: '') !== '']],
        [false, [true, false, false, false], [true, false], [$sells, $sells, $sells]],
    );

    // [PP2] Each part alone, against the product's whole card.
    $card = $cardOf($prepare('{aitem ' . $own . '}'));
    check('[PP2] fixture: the whole card shows a picture, a name and a price', [$card['image'] !== '', $card['name'] !== '', $card['price'] !== ''], [true, true, true]);
    $alone = [];

    foreach (['image', 'name', 'sku', 'price', 'button'] as $part) {
        $alone[$part] = $partsOf($prepare('[{aitem ' . $own . ' show=' . $part . '}]'));
    }

    $inLink = static fn (string $part, array $holds): array => [array_replace([
        'product' => $own, 'variant' => 0, 'children' => ['product-parts-link'], 'tag' => 'a', 'link' => $card['link'],
        'parts' => ['product-parts-' . $part], 'image' => null, 'name' => '', 'sku' => '', 'price' => '', 'buy' => null, 'hrefs' => 1,
    ], $holds)];
    check(
        '[PP2] ★ image, name, sku and price alone, each in the link to the card\'s page: the card\'s picture (alt the name), name and price block, the SKU',
        [$alone['image'], $alone['name'], $alone['sku'], $alone['price']],
        [
            $inLink('image', ['image' => [$card['image'], $card['name']]]),
            $inLink('name', ['name' => $card['name']]),
            $inLink('sku', ['sku' => $sku]),
            $inLink('price', ['price' => $card['price']]),
        ],
    );
    check(
        '[PP2] ★ button alone: the card\'s add to cart in its buy form, outside any link, while the shop sells online; nothing in catalogue mode',
        $alone['button'],
        $sells ? [[
            'product' => $own, 'variant' => 0, 'children' => ['product-parts-buy'], 'tag' => null, 'link' => null, 'parts' => [],
            'image' => null, 'name' => '', 'sku' => '', 'price' => '', 'buy' => ['item' => $own, 'form' => 1, 'item_id' => $own, 'add' => 1, 'choose' => null], 'hrefs' => 0,
        ]] : [],
    );

    // [PP3] The order as written.
    $order = static fn (string $show): array => array_map(
        static fn (array $block): array => [$block['children'], $block['parts'], $block['image'][1] ?? null],
        $partsOf($prepare('{aitem ' . $own . ' show=' . $show . '}')),
    );
    check(
        '[PP3] ★ the parts in the order written; a button first stands before the link, elsewhere after it; the alt is empty beside the name',
        [$order('price,name,image'), $order('sku,image'), $order('button,name'), $order('name,button,sku')],
        [
            [[['product-parts-link'], ['product-parts-price', 'product-parts-name', 'product-parts-image'], '']],
            [[['product-parts-link'], ['product-parts-sku', 'product-parts-image'], $card['name']]],
            [[$sells ? ['product-parts-buy', 'product-parts-link'] : ['product-parts-link'], ['product-parts-name'], null]],
            [[$sells ? ['product-parts-link', 'product-parts-buy'] : ['product-parts-link'], ['product-parts-name', 'product-parts-sku'], null]],
        ],
    );

    // [PP4] A variant.
    $navyCard = $cardOf($prepare('{aitem ' . $multi . ' variant=' . $variantOf['Navy'] . '}'));
    $greyCard = $cardOf($prepare('{aitem ' . $multi . ' variant=' . $variantOf['Grey'] . '}'));
    $navyText = '{aitem ' . $multi . ' variant=' . $variantOf['Navy'] . ' show=image,sku,price}';
    $navy = $partsOf($prepare($navyText))[0] ?? [];
    check(
        '[PP4] fixture: the variants\' cards show their own pictures and prices',
        [$navyCard['image'] !== $greyCard['image'], $navyCard['price'] !== $greyCard['price'] || !$sells],
        [true, true],
    );
    check(
        '[PP4] ★ variant=ID: the variant\'s own picture, SKU and price, the link opening its page on it',
        [$navy['variant'] ?? null, $navy['image'][0] ?? null, $navy['sku'] ?? null, $navy['price'] ?? null, $navy['link'] ?? null,
            str_contains((string) ($navy['link'] ?? ''), 'sel[' . $toneId . ']=' . (int) $tone['values']['Navy']) || str_contains(urldecode((string) ($navy['link'] ?? '')), 'sel[' . $toneId . ']=' . (int) $tone['values']['Navy'])],
        [$variantOf['Navy'], $navyCard['image'], 'PP-' . strtoupper($run) . '-NAV', $navyCard['price'], $navyCard['link'], true],
    );
    check(
        '[PP4] ★ sku= of the variant\'s SKU draws the same parts',
        $prepare('{aitem sku=pp-' . $run . '-nav show=image,sku,price}'),
        $prepare($navyText),
    );

    // [PP5] link=0.
    $unlinked = $partsOf($prepare('{aitem ' . $own . ' show=image,name,price link=0}'))[0] ?? [];
    check(
        '[PP5] ★ link=0: the parts in span.product-parts-link, no address of the product\'s page',
        [$unlinked['tag'] ?? null, $unlinked['link'] ?? 'absent', $unlinked['parts'] ?? [], $unlinked['hrefs'] ?? null],
        ['span', '', ['product-parts-image', 'product-parts-name', 'product-parts-price'], 0],
    );

    // [PP6] A part with nothing prints nothing.
    $noSku = $partsOf($prepare('{aitem ' . $bare . ' show=sku,name}'))[0] ?? [];
    check(
        '[PP6] ★ no SKU: the sku part is left out, a variable asking only for it prints nothing; a product the visitor may not see, one that does not exist and a refused part print nothing',
        [
            $noSku['parts'] ?? null,
            $prepare('[{aitem ' . $bare . ' show=sku}]'),
            $prepare('[{aitem ' . $hidden . ' show=name}|{aitem ' . $missing . ' show=name}|{aitem ' . $own . ' show=cart}|{aitem ' . $own . ' link=0}]'),
        ],
        [['product-parts-name'], '[]', '[|||]'],
    );

    // [PP7] A product with choices.
    $multiCard = $cardOf($prepare('{aitem ' . $multi . '}'));
    $choose = $partsOf($prepare('{aitem ' . $multi . ' show=button}'))[0]['buy'] ?? null;
    check(
        '[PP7] ★ a product with choices: the button is Choose options, a link to its page, no add to cart (while the shop sells online)',
        $choose,
        $sells ? ['item' => $multi, 'form' => 1, 'item_id' => $multi, 'add' => 0, 'choose' => [Text::_('COM_ALFA_CART_CHOOSE_OPTIONS_BUTTON'), $multiCard['link']]] : null,
    );
    $cardAlone = $prepare('{aitem ' . $multi . '}');
    $partsAlone = $prepare('{aitem ' . $multi . ' show=name,price,button}');
    check(
        '[PP7] ★ the whole card beside the product\'s parts in one text is the card drawn alone, and the parts the parts drawn alone',
        $prepare('{aitem ' . $multi . '}|{aitem ' . $multi . ' show=name,price,button}'),
        $cardAlone . '|' . $partsAlone,
    );

    // [PP8] Bounded.
    $few = '{aitem ' . $own . ' show=name}';
    // Each product once: a product shown in parts on two variants is read once more for the second, as its cards are.
    $many = '{aitem ' . $own . ' show=name}{aitem ' . $own . ' show=price}{aitem ' . $bare . ' show=name}'
        . '{aitem sku=' . $sku . ' show=sku}{aitem sku=pp-' . $run . '-nav show=image}';
    [, $fewReads] = $reads(static fn (): string => $prepare($few));
    [$manyText, $manyReads] = $reads(static fn (): string => $prepare($many));
    [, $mixedReads] = $reads(static fn (): string => $prepare($many . '{aitem ' . $own . '}{aitem ' . $bare . '}'));
    [$again, $againReads] = $reads(static fn (): string => $prepare($many, false));
    check(
        '[PP8] ★ the parts of several products, by number and by SKU, one read for the SKUs and one for the parts, as for one; with cards one more',
        [$fewReads, $manyReads, $mixedReads],
        [['skus' => 0, 'listing' => 1], ['skus' => 1, 'listing' => 1], ['skus' => 1, 'listing' => 2]],
    );
    check('[PP8] ★ the same text again reads none of them, and reads the same', [$againReads, $again === $manyText], [['skus' => 0, 'listing' => 0], true]);

    // [PP9] The display limit, shared with the cards.
    $limit = '';

    for ($i = 1; $i <= TextVariables::CARDS_PER_TEXT; $i++) {
        $limit .= $i % 2 === 0 ? '{aitem ' . ($missing + 100 + $i) . '}' : '{aitem ' . ($missing + 100 + $i) . ' show=name}';
    }

    check(
        '[PP9] parts count toward ' . TextVariables::CARDS_PER_TEXT . ' with the cards: a product\'s parts or card beyond them print nothing',
        $prepare($limit . '[{aitem ' . $own . ' show=name}|{aitem ' . $own . '}]'),
        '[|]',
    );
} finally {
    $fx->rollback();

    foreach ($kept as $key => $value) {
        $value === null ? $params->remove($key) : $params->set($key, $value);
    }

    CategoryHelper::clearCache();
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

echo "\nproduct parts: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

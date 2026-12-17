<?php

/**
 * WHAT A PRODUCT'S AND A CATEGORY'S PAGE SAYS TO SEARCH ENGINES AND TO SHARED LINKS IS WHAT THE VISITOR READS ON IT.
 *
 * The pages are drawn through their own views, as a guest's request draws them, and the head is written as the request
 * writes it once the page is drawn (PageHead). The shape is the one Google documents for a page where a product can be
 * bought, read on 14 December 2026:
 *   https://developers.google.com/search/docs/appearance/structured-data/merchant-listing
 *   https://developers.google.com/search/docs/appearance/structured-data/product-variants
 *   https://developers.google.com/search/docs/appearance/structured-data/breadcrumb
 * the barcodes refused are those of https://support.google.com/merchants/answer/6324461, and the share tags are those
 * of https://ogp.me with the price tags Facebook and Pinterest document.
 *
 *   [PH1]  ★ a simple product: its name, picture, description, SKU, barcode, brand and one offer, the price digit for
 *          digit the one the page prints, the address the canonical one; and its share tags.
 *   [PH2]  ★ a product with variants: one group by the product's own name, whichever variant the page displays, and
 *          each published variant with its own SKU, picture and address; the page opened at that address prints that
 *          variant's price and shows its stock status. An unpublished variant is not there. What they share stands
 *          once: the group states the product's description and its pictures, a variant its own description or none,
 *          its own pictures or the product's first.
 *   [PH3]  ★ a product no price applies to is not stated as a product, as a search engine takes one with an offer, a
 *          review or a rating: its breadcrumb trail and its share tags stand, with no price tag, nowhere a zero and
 *          nowhere the shop's text. Of variants, one no price applies to is left out, and the others are told; with a
 *          price for none, there is no group.
 *   [PH4]  ★ a shop that shows its catalogue only: no product and no price tag, of one with variants or without.
 *   [PH5]  ★ a visitor whose group is not shown the final price: none, and no variant is priced for it.
 *   [PH6]  ★ a product out of stock and one on backorder say so, as their pages do, and keep their price.
 *   [PH7]  ★ a discount: the price after it; the price before it beside it only where the page prints one.
 *   [PH8]  ★ a price of zero is no offer, and the product is not stated.
 *   [PH19] ★ a currency with no thousands separator: the price of the page, and no warning.
 *   [PH9]  ★ a second language: the names and the texts of that language.
 *   [PH10] ★ a name that closes the script and the tag: the page holds the one script and the tags it should, and they
 *          read back as the name was typed.
 *   [PH11] ★ each of the two Options switches its own part off, both leave the page as it was drawn.
 *   [PH12] ★ the breadcrumb trail: none of Alfa's on a page where Joomla's Breadcrumbs module prints its own, the same
 *          trail where it does not, of a product's and of a category's page, one inside another category. Every
 *          address is whole in Joomla's data and in Alfa's, the same in both, and the link beside the words goes there.
 *   [PH18] ★ the shop's list of every product: the share tags a category's page has, from the page's title,
 *          description and address, and no picture; none with the Option off, and a title the page holds stays.
 *   [PH13] ★ a share tag the page holds already stays, with the tags that belong to it; one in a comment is no tag.
 *   [PH14] the buy form's reload and a page without a head get nothing.
 *   [PH15] ★ twelve variants are told with the queries two are: none is read by itself.
 *   [PH16] a barcode is a GTIN only with the right length and check digit, and never a shop's own number or a coupon's.
 *   [PH17] ★ the variants' galleries are read once, by their own ids, for the page and for its data: a page that opens on
 *          a variant with no picture of its own loads the slider another variant's two pictures need.
 *   [T1]   every table of the schema holds exactly the rows it held, read on a second connection, but those the shop
 *          writes on its own meanwhile (harness BackgroundTables); the sealed work ended clean.
 *
 * Fixtures: two published categories, a manufacturer, and products of the run's own in them with a picture Alfa ships,
 * the shop's own taxes and discounts switched off in this process's copies; all written in those copies, the work
 * sealed (InventoryFixtures, ProcessSeam::seal()). Nothing survives the run and no shop stock is read or moved.
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/item/page-head-suite.php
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

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Helper\PriceSettings;
use Alfa\Component\Alfa\Site\Service\Head\Gtin;
use Alfa\Component\Alfa\Site\Service\Head\PageHead;
use Alfa\Component\Alfa\Site\Service\Head\ProductData;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Joomla\Session\SessionInterface;

require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnShop.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/MailOff.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/InventoryFixtures.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/OwnCatalogue.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/HeldRules.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/SiteTemplate.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(SiteApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->createExtensionNamespaceMap();
$app->getLanguage()->load('com_alfa', JPATH_SITE);
MailOff::engage();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_SITE . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

SiteTemplate::pin($app);
$app->loadDocument();
$app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$oracle = BackgroundTables::second();

$pass = 0;
$fail = 0;

$check = static function (string $what, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR;
    echo "  FAIL {$what}\n    got  ", json_encode($got, $flags), "\n    want ", json_encode($want, $flags), "\n";
};

/** Every table's row count, on the second connection (BackgroundTables). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

/**
 * What a drawn page's head says: its data for search engines by their type, and its share tags, as a reader of the page
 * reads them (the scripts' JSON decoded, the tags' entities as their letters), with how many scripts there are.
 *
 * @return array{data: array<string, array<string, mixed>>, scripts: int, tags: array<string, string>}
 */
$says = static function (string $page): array {
    $dom = new DOMDocument();
    $errors = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $page);
    libxml_clear_errors();
    libxml_use_internal_errors($errors);
    $xpath = new DOMXPath($dom);
    $data = [];
    $tags = [];
    $scripts = 0;

    foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $script) {
        $one = json_decode($script->textContent, true);
        $data[(string) ($one['@type'] ?? '?')] = (array) $one;
        $scripts++;
    }

    foreach ($xpath->query('//meta[@property]') ?: [] as $meta) {
        if ($meta instanceof DOMElement) {
            $tags[$meta->getAttribute('property')] = $meta->getAttribute('content');
        }
    }

    return ['data' => $data, 'scripts' => $scripts, 'tags' => $tags];
};

/** The final price a drawn page prints, as a plain decimal; null when it prints none. */
$printed = static function (string $page): ?string {
    if (preg_match('/price-final-value">\s*([^<]*?)\s*<\/span>/s', $page, $m) !== 1) {
        return null;
    }

    $currency = Currency::getDefault();
    $number = trim(str_replace($currency->getSymbol(), '', html_entity_decode($m[1])), " \u{00A0}");

    return strtr($number, [$currency->getThousandSeparator() => '', $currency->getDecimalSeparator() => '.']);
};

echo "What a page says to search engines and shared links\n", str_repeat('=', 70), "\n";

$before = $census();
$run = bin2hex(random_bytes(3));
$fx = new InventoryFixtures(db: $db, token: 'PH' . $run);
$endRefused = '';
$options = ComponentHelper::getParams('com_alfa');
$kept = $options->toArray();
$siteName = (string) $app->get('sitename');
$picture = 'media/com_alfa/images/placeholders/no-image.webp';
[$width, $height] = (array) getimagesize(JPATH_ROOT . '/' . $picture);

// The shop's own taxes and discounts in this process's copies, switched off, so a price here is the run's; the media
// and the manufacturer's links too. Then the fixtures' copies and the seal.
HeldRules::engage($db, 'tax');
HeldRules::engage($db, 'discount');
HeldRules::quiet('tax');
HeldRules::quiet('discount');
OwnRows::hold($db, 'alfa_media', 'alfa_items_manufacturers');
$brand = OwnCatalogue::manufacturer($db, 'PH Keramos & Co ' . $run);
$fx->begin();

try {
    $factory = $app->bootComponent('com_alfa')->getMVCFactory();
    $tags = MultilingualHelper::getLanguageTags();
    $first = MultilingualHelper::getCurrentLanguageTag();
    $app->loadIdentity(new User());

    foreach (['structured_data' => 1, 'share_tags' => 1, 'catalogue_only' => 0, 'zero_price_display' => 'show', 'unpriced_display' => 'text',
        'final_price_show' => 1, 'base_price_with_tax_show' => 0, 'unit_display_precision' => 'auto'] as $name => $value) {
        $options->set($name, $value);
    }

    $category = $fx->category(state: 1);
    $inside = $fx->category(state: 1);
    $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_categories') . ' SET ' . $db->quoteName('parent_id') . ' = ' . $category . ' WHERE ' . $db->quoteName('id') . ' = ' . $inside)->execute();
    [$categoryName, $insideName] = array_map(static fn (int $id): string => (string) $db->setQuery(
        'SELECT ' . $db->quoteName('name') . ' FROM ' . $db->quoteName('#__alfa_categories_' . $first) . ' WHERE ' . $db->quoteName('id_category') . ' = ' . $id,
    )->loadResult(), [$category, $inside]);

    /** The price settings of the visitor are resolved once a request: each draw is one. */
    $forget = static function (): void {
        (new ReflectionProperty(PriceSettings::class, 'userCache'))->setValue(null, []);
        (new ReflectionProperty(PriceSettings::class, 'globalCache'))->setValue(null, null);
        PriceDataLoader::forgetLoaded();
        ItemFieldsHelper::clearCache();
    };

    /** A published product of the run's, named and described in every content language, with the picture Alfa ships. */
    $product = static function (string $name, ?float $price = 10.0, array $columns = [], string $text = '<p>Soft wool.</p>') use ($fx, $db, $tags, $category, $brand, $picture): int {
        $itemId = $fx->item(columns: $columns + ['state' => 1, 'manage_stock' => 0, 'id_category_default' => $category]);

        if ($price !== null) {
            $fx->price(itemId: $itemId, combinationId: null, value: $price);
        }

        foreach ($tags as $tag) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_items_' . $tag) . ' SET ' . $db->quoteName('name') . ' = ' . $db->quote($name . (\count($tags) > 1 ? ' ' . $tag : ''))
                . ', ' . $db->quoteName('short_desc') . ' = ' . $db->quote($text) . ', ' . $db->quoteName('meta_title') . " = ''"
                . ', ' . $db->quoteName('meta_desc') . " = '' WHERE " . $db->quoteName('id_item') . ' = ' . $itemId,
            )->execute();
        }

        OwnRows::link($db, 'alfa_items_manufacturers', ['item_id' => $itemId, 'manufacturer_id' => $brand]);
        OwnRows::insert($db, 'alfa_media', ['item_id' => $itemId, 'origin' => 'item', 'type' => 'image', 'path' => $picture, 'thumbnail' => $picture, 'ordering' => 1]);

        return $itemId;
    };

    /** The name a product of the run's has in the page's language. */
    $named = static fn (string $name, ?string $tag = null): string => $name . (\count($tags) > 1 ? ' ' . ($tag ?? $first) : '');

    /**
     * A page as a visitor's request draws it, in a document with a head: the view, then what is written once the page
     * is drawn. Returns the page, and the view that drew it.
     *
     * @param array<string, mixed> $query The request, by name.
     * @param string               $head  What the template or another extension has in the head.
     *
     * @return array{0: string, 1: object}
     */
    $draw = static function (string $view, array $query, string $head = '') use ($app, $factory, $forget): array {
        $forget();
        (new ReflectionProperty(PageHead::class, 'writer'))->setValue(null, null);
        $input = $app->getInput();
        $input->set('option', 'com_alfa');
        $input->set('view', strtolower($view));

        foreach ($query + ['id' => 0, 'category_id' => 0, 'tmpl' => '', 'sel' => []] as $name => $value) {
            $input->set($name, $value);
        }

        $app->getPathway()->setPathway([]);
        $model = $factory->createModel($view, 'Site', ['ignore_request' => $view === 'Item']);

        if ($view === 'Item') {
            $model->setState('item.id', (int) $query['id']);
        }

        $page = $factory->createView($view, 'Site', 'Html', ['base_path' => JPATH_SITE . '/components/com_alfa']);
        $page->setModel($model, true);
        $page->setDocument($app->getDocument());
        ob_start();

        try {
            $page->display();
        } finally {
            $html = (string) ob_get_clean();
        }

        $app->setBody('<!DOCTYPE html><html><head><title>x</title>' . $head . '</head><body>' . $html . '</body></html>');
        $writer = (new ReflectionProperty(PageHead::class, 'writer'))->getValue();
        $writer instanceof Closure && $writer();

        return [(string) $app->getBody(), $page];
    };
    $item = static fn (int $id, array $query = [], string $head = ''): array => $draw('Item', ['id' => $id] + $query, $head);

    // [PH1] A simple product.
    $simple = $product('PH mug', 1234.5, ['sku' => 'PH-MUG-' . $run, 'gtin' => '4006381333931', 'mpn' => 'K-7'], '<p>300&nbsp;ml of <b>clay</b>, {afield 3}warm.</p>');
    [$page] = $item($simple);
    $said = $says($page);
    $offer = $said['data']['Product']['offers'] ?? [];
    $address = (string) ($offer['url'] ?? '');
    $image = (string) ($said['data']['Product']['image'][0] ?? '');
    $check('[PH1] fixture: the page prints a price', $printed($page), '1234.50');
    $check('[PH1] ★ a simple product: everything it says, and nothing else', $said['data']['Product'] ?? null, [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $named('PH mug'),
        'image' => [$image],
        'description' => '300 ml of clay, warm.',
        'sku' => 'PH-MUG-' . $run,
        'mpn' => 'K-7',
        'gtin13' => '4006381333931',
        'brand' => ['@type' => 'Brand', 'name' => 'PH Keramos & Co ' . $run],
        'offers' => ['@type' => 'Offer', 'url' => $address, 'price' => $printed($page), 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock'],
    ]);
    $check('[PH1] ★ its address and its picture are whole, the picture\'s file the one the page draws', [
        preg_match('#^https?://[^/]+/.+#', $address),
        (bool) preg_match('#^https?://[^/]+/' . preg_quote($picture, '#') . '\?v=[0-9a-f]+$#', $image),
        str_contains($page, $image),
    ], [1, true, true]);
    $check('[PH1] ★ its share tags', $said['tags'], [
        'og:type' => 'product',
        'og:title' => $named('PH mug'),
        'og:description' => '300 ml of clay, warm.',
        'og:url' => $address,
        'og:site_name' => $siteName,
        'og:image' => $image,
        'og:image:width' => (string) $width,
        'og:image:height' => (string) $height,
        'product:price:amount' => '1234.50',
        'product:price:currency' => 'EUR',
    ]);

    // [PH19] The currency writes 1234,50: the two separators the data takes out and turns are one.
    $separator = new ReflectionProperty(Currency::class, 'thousandSeparator');
    $written = $separator->getValue(Currency::getDefault());
    $separator->setValue(Currency::getDefault(), '');
    $warned = [];
    set_error_handler(static function (int $level, string $message) use (&$warned): bool {
        $warned[] = $message;

        return true;
    }, E_WARNING | E_NOTICE);
    $plain = $says($item($simple)[0]);
    restore_error_handler();
    $separator->setValue(Currency::getDefault(), $written);
    $check('[PH19] ★ a currency with no thousands separator: the same price in the data and in the tags, and no warning',
        [$plain['data']['Product']['offers']['price'] ?? null, $plain['tags']['product:price:amount'] ?? null, $warned], ['1234.50', '1234.50', []]);

    // [PH2] Variants: small in stock at the product's price, large at its own price and with its own name, SKU and
    // picture, medium out of stock, an unpublished one.
    $size = $fx->choiceField(['S', 'L', 'M', 'XS'], $category);
    $tee = $product('PH tee', 20.0, ['sku' => 'PH-TEE-' . $run]);
    $variant = static function (string $label, array $columns) use ($fx, $tee, $size): int {
        $id = $fx->combination($tee, $columns);
        $fx->linkValues($id, [$size['values'][$label]]);

        return $id;
    };
    $small = $variant('S', ['sku' => 'PH-S-' . $run, 'gtin' => '4006381333948', 'ordering' => 1]);
    $large = $variant('L', ['sku' => 'PH-L-' . $run, 'ordering' => 2]);
    $medium = $variant('M', ['sku' => 'PH M ' . $run, 'ordering' => 3, 'manage_stock' => 1]);
    $variant('XS', ['sku' => 'PH-XS-' . $run, 'ordering' => 4, 'state' => 0]);
    $fx->price($tee, $large, 25.0);
    OwnRows::insert($db, 'alfa_media', ['item_id' => $large, 'origin' => 'combination', 'type' => 'image', 'path' => 'media/com_alfa/images/placeholders/url.webp', 'thumbnail' => $picture, 'ordering' => 1]);

    // A second picture of the product's, which the group alone states.
    OwnRows::insert($db, 'alfa_media', ['item_id' => $tee, 'origin' => 'item', 'type' => 'image', 'path' => 'media/com_alfa/images/placeholders/url.webp', 'thumbnail' => $picture, 'ordering' => 2]);

    foreach ($tags as $tag) {
        if (MultilingualHelper::hasLanguageTable(tableName: '#__alfa_item_combinations', langTag: $tag)) {
            $db->setQuery('INSERT INTO ' . $db->quoteName('#__alfa_item_combinations_' . $tag) . ' (' . implode(', ', $db->quoteName(['id_item_combination', 'name', 'short_desc']))
                . ') VALUES (' . $large . ', ' . $db->quote('PH tee, the large one') . ', ' . $db->quote('Cut wide.') . ')')->execute();
        }
    }

    [$page] = $item($tee);
    $group = $says($page)['data']['ProductGroup'] ?? [];
    $told = array_column((array) ($group['hasVariant'] ?? []), null, 'name');
    $check('[PH2] ★ a product with variants is one group, by its own name and SKU', array_diff_key($group, ['hasVariant' => 0, 'url' => 0, 'image' => 0]), [
        '@context' => 'https://schema.org', '@type' => 'ProductGroup', 'name' => $named('PH tee'), 'description' => 'Soft wool.',
        'productGroupID' => 'PH-TEE-' . $run, 'brand' => ['@type' => 'Brand', 'name' => 'PH Keramos & Co ' . $run],
    ]);
    $check('[PH2] ★ each published variant by its own name, else the product\'s and its value, with its own SKU (one that holds spaces is not told) and barcode; the unpublished one is not there',
        array_map(static fn (array $one): array => [$one['sku'] ?? null, $one['gtin13'] ?? null, basename((string) strtok($one['image'][0] ?? '', '?'))], $told), [
            $named('PH tee') . ' - S' => ['PH-S-' . $run, '4006381333948', 'no-image.webp'],
            'PH tee, the large one' => ['PH-L-' . $run, null, 'url.webp'],
            $named('PH tee') . ' - M' => [null, null, 'no-image.webp'],
        ]);

    $files = static fn (array $one): array => array_map(static fn (string $address): string => basename((string) strtok($address, '?')), (array) ($one['image'] ?? []));
    $check('[PH2] ★ what they share stands once: the group has the product\'s text and both its pictures, a variant its own text or none, its own picture or the product\'s first',
        [$files($group), array_map(static fn (array $one): array => [$files($one), $one['description'] ?? null], $told)], [
            ['no-image.webp', 'url.webp'],
            [
                $named('PH tee') . ' - S' => [['no-image.webp'], null],
                'PH tee, the large one' => [['url.webp'], 'Cut wide.'],
                $named('PH tee') . ' - M' => [['no-image.webp'], null],
            ],
        ]);

    $opened = [];
    $stated = [];
    $groups = [];
    $availability = ['in_stock' => 'https://schema.org/InStock', 'backorder' => 'https://schema.org/BackOrder', 'out_of_stock' => 'https://schema.org/OutOfStock'];

    foreach ($told as $name => $one) {
        parse_str((string) parse_url((string) ($one['offers']['url'] ?? ''), PHP_URL_QUERY), $query);
        [$at, $view] = $item($tee, ['sel' => (array) ($query['sel'] ?? [])]);
        $shown = (new ReflectionProperty($view, 'item'))->getValue($view);
        $opened[$name] = [(int) ($shown->variant->activeCombination->id ?? 0), $printed($at), $availability[$shown->stockStatus ?? ''] ?? null];
        $stated[$name] = [$one['offers']['price'] ?? null, $one['offers']['availability'] ?? null];
        $groups[] = $says($at)['data']['ProductGroup'] ?? null;
    }

    $check('[PH2] ★ the page opened at a variant\'s address displays that variant, prints the price its offer states and shows the stock status it states',
        array_map(static fn (array $seen): array => \array_slice($seen, 1), $opened), $stated);
    $check('[PH2] ★ and they are these: three variants, two prices, one out of stock', $opened, [
        $named('PH tee') . ' - S' => [$small, '20.00', 'https://schema.org/InStock'],
        'PH tee, the large one' => [$large, '25.00', 'https://schema.org/InStock'],
        $named('PH tee') . ' - M' => [$medium, '20.00', 'https://schema.org/OutOfStock'],
    ]);
    $check('[PH2] ★ whichever variant the page displays, it tells the same group', array_map(static fn (?array $one): bool => $one === $group, $groups), [true, true, true]);

    // [PH3] No price applies: what is stated beside the breadcrumb trail, the price tags, and the name that is shared.
    $noOffer = static fn (array $said): array => [
        array_keys($said['data']), $said['tags']['product:price:amount'] ?? null, $said['tags']['product:price:currency'] ?? null, $said['tags']['og:title'] ?? null,
    ];
    $trailOnly = static fn (string $name): array => [['BreadcrumbList'], null, null, $named($name)];
    $unpriced = $product('PH unpriced', null);
    [$page] = $item($unpriced);
    $check('[PH3] ★ no price applies: the product is not stated and has no price tag, its trail and its share tags stand', [$noOffer($says($page)), $printed($page), $says($page)['tags']['og:type'] ?? null], [$trailOnly('PH unpriced'), null, 'product']);
    $check('[PH3] the shop\'s text for such a product is in no data and no tag', str_contains((string) strstr($page, '</head>', true), Text::_('COM_ALFA_PRICE_ON_REQUEST')), false);

    // Variants of a product with no price of its own: one with a price and one without, then none with one.
    $partly = $product('PH partly', null);

    foreach (['S', 'L'] as $ordering => $label) {
        $of[$label] = $fx->combination($partly, ['ordering' => $ordering + 1]);
        $fx->linkValues($of[$label], [$size['values'][$label]]);
    }

    $bare = $noOffer($says($item($partly)[0]));
    $fx->price($partly, $of['L'], 25.0);
    $forget();
    $variants = $says($item($partly)[0])['data']['ProductGroup']['hasVariant'] ?? [];
    $check('[PH3] ★ of two variants no price applies to one: the other is told alone; no price applies to either: there is no group', [
        array_map(static fn (array $one): array => [$one['name'] ?? null, $one['offers']['price'] ?? null], $variants), $bare,
    ], [[[$named('PH partly') . ' - L', '25.00']], $trailOnly('PH partly')]);

    // [PH4] The shop shows its catalogue only.
    $options->set('catalogue_only', 1);
    $check('[PH4] ★ catalogue only: no product and no price tag', [$noOffer($says($item($simple)[0])), $noOffer($says($item($tee)[0]))], [$trailOnly('PH mug'), $trailOnly('PH tee')]);
    $options->set('catalogue_only', 0);

    // [PH5] The visitor is not shown the final price: one of its groups' settings, or the shop's.
    $options->set('final_price_show', 0);
    $options->set('base_price_show', 1);
    [$page, $view] = $item($tee);
    $shown = (new ReflectionProperty($view, 'item'))->getValue($view);
    $check('[PH5] ★ a visitor not shown the final price: no product and no price tag, though the product has a price', [
        $noOffer($says($item($simple)[0])), $noOffer($says($page)), ($shown->price ?? null) instanceof PriceResult,
    ], [$trailOnly('PH mug'), $trailOnly('PH tee'), true]);
    $options->set('final_price_show', 1);

    // [PH6] Out of stock, and on backorder.
    $gone = $product('PH gone', 10.0, ['manage_stock' => 1, 'backorder' => 'no']);
    $later = $product('PH later', 10.0, ['manage_stock' => 1, 'backorder' => 'allow']);
    $stock = [];

    foreach ([$gone, $later] as $id) {
        [$page, $view] = $item($id);
        $shown = (new ReflectionProperty($view, 'item'))->getValue($view);
        $said = $says($page)['data']['Product']['offers'] ?? [];
        $stock[] = [$shown->stockStatus ?? null, $said['availability'] ?? null, $said['price'] ?? null];
    }

    $check('[PH6] ★ out of stock and on backorder, as their pages are, each with its price', $stock, [
        ['out_of_stock', 'https://schema.org/OutOfStock', '10.00'], ['backorder', 'https://schema.org/BackOrder', '10.00'],
    ]);

    // [PH7] A discount of 10% on a category of its own.
    $saleCategory = $fx->category(state: 1);
    $onSale = $product('PH on sale', 50.0, ['id_category_default' => $saleCategory]);
    $fx->discount(10.0, 'PH sale ' . $run, $saleCategory);
    $prices = [];

    foreach ([0, 1] as $printsBefore) {
        $options->set('base_price_with_tax_show', $printsBefore);
        [$page] = $item($onSale);
        $said = $says($page);
        $prices[] = [$printed($page), $said['data']['Product']['offers']['price'] ?? null, $said['tags']['product:price:amount'] ?? null, $said['data']['Product']['offers']['priceSpecification'] ?? null];
    }

    $options->set('base_price_with_tax_show', 0);
    $check('[PH7] ★ a discount: the price after it, and the price before it only where the page prints that too', $prices, [
        ['45.00', '45.00', '45.00', null],
        ['45.00', '45.00', '45.00', ['@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/StrikethroughPrice', 'price' => '50.00', 'priceCurrency' => 'EUR']],
    ]);

    // [PH8] A price of zero.
    $free = $product('PH free', 0.0);
    $check('[PH8] ★ a price of zero is no offer, whatever the Options print for it', array_map(static function (string $how) use ($options, $item, $free, $says, $noOffer): array {
        $options->set('zero_price_display', $how);

        return $noOffer($says($item($free)[0]));
    }, ['show', 'hide', 'text']), array_fill(0, 3, $trailOnly('PH free')));
    $options->set('zero_price_display', 'show');

    // [PH9] A second language of the content.
    $second = array_values(array_diff($tags, [$first]))[0] ?? null;

    if ($second === null) {
        echo "  note [PH9] this site has one content language: not measured\n";
    } else {
        $db->setQuery('UPDATE ' . $db->quoteName('#__alfa_items_' . $second) . ' SET ' . $db->quoteName('short_desc') . ' = ' . $db->quote('<p>Μαλακό μαλλί.</p>') . ' WHERE ' . $db->quoteName('id_item') . ' = ' . $simple)->execute();
        MultilingualHelper::setContentLanguage($second);

        try {
            $said = $says($item($simple)[0]);
        } finally {
            MultilingualHelper::setContentLanguage(null);
        }

        $check('[PH9] ★ a second language: its name and its text, in the data and in the tags', [$said['data']['Product']['name'] ?? null, $said['data']['Product']['description'] ?? null, $said['tags']['og:title'] ?? null, $said['tags']['og:description'] ?? null],
            [$named('PH mug', $second), 'Μαλακό μαλλί.', $named('PH mug', $second), 'Μαλακό μαλλί.']);
    }

    // [PH10] A name that closes the script, the attribute and the tag.
    $hostileName = 'PH </script><script>alert("1")</script>\'"><!-- & é';
    $hostile = $product($hostileName);
    [$page] = $item($hostile);
    $said = $says($page);
    $headOnly = (string) strstr($page, '</head>', true);
    $check('[PH10] ★ a name that closes the script and the tag reads back as typed, in the data and in the tag', [$said['data']['Product']['name'] ?? null, $said['tags']['og:title'] ?? null], [$named($hostileName), $named($hostileName)]);
    $check('[PH10] ★ and the head holds the two scripts and the ten tags it should, none of the name\'s', [$said['scripts'], \count($said['tags']), substr_count($headOnly, '<script'), substr_count($headOnly, '</script>'), str_contains($headOnly, 'alert("1")')], [2, 10, 2, 2, false]);

    // [PH11] The two Options.
    $parts = [];

    foreach ([[1, 1], [1, 0], [0, 1], [0, 0]] as [$forSearch, $forSharing]) {
        $options->set('structured_data', $forSearch);
        $options->set('share_tags', $forSharing);
        $said = $says($item($simple)[0]);
        $parts[] = [array_keys($said['data']), \count($said['tags'])];
    }

    $options->set('structured_data', 1);
    $options->set('share_tags', 1);
    $check('[PH11] ★ each Option switches its own part; with both off the page is as it was drawn', $parts, [[['Product', 'BreadcrumbList'], 10], [['Product', 'BreadcrumbList'], 0], [[], 10], [[], 0]]);

    // [PH12] The breadcrumb trail: what Joomla's own module prints for the page, and Alfa's where it prints none.
    $trail = static fn (array $data): array => array_map(static fn (array $part): string => html_entity_decode((string) ($part['name'] ?? $part['item']['name'] ?? ''), ENT_QUOTES), (array) ($data['itemListElement'] ?? []));
    $module = (object) ['id' => 900001, 'module' => 'mod_breadcrumbs', 'title' => 'Breadcrumbs', 'position' => 'breadcrumbs', 'params' => '{"showHome":1}', 'showtitle' => 0, 'style' => '', 'menuid' => 0, 'name' => 'breadcrumbs', 'content' => ''];
    $trails = [];
    $twice = [];
    $addresses = [];
    $origin = Uri::getInstance()->toString(['scheme', 'host', 'port']);

    foreach (['Item' => ['id' => $simple, 'category_id' => $category], 'Items' => ['category_id' => $inside]] as $name => $query) {
        $own = $says($draw($name, $query)[0])['data']['BreadcrumbList'] ?? [];
        ob_start();
        $app->bootModule('mod_breadcrumbs', 'site')->getDispatcher(module: clone $module, application: $app, input: $app->getInput())->dispatch();
        preg_match_all('/<a href="([^"]+)"[^>]*class="pathway"/', (string) ob_get_clean(), $links);
        $asset = $app->getDocument()->getWebAssetManager()->getAsset('script', 'inline.breadcrumbs-schemaorg');
        $joomlas = (array) json_decode((string) $asset->getOption('content'), true);
        $trails[$name] = [\array_slice($trail($own), 1), \array_slice($trail($joomlas), 1), array_column((array) ($own['itemListElement'] ?? []), 'position'),
            array_filter(array_column((array) ($own['itemListElement'] ?? []), 'item'), static fn (string $part): bool => preg_match('#^https?://#', $part) !== 1)];
        // The categories' addresses, the home page's aside: in Joomla's data, in Alfa's, and where the words link to.
        $ids = array_values(array_filter(array_map(static fn (array $part): string => (string) ($part['item']['@id'] ?? ''), \array_slice((array) ($joomlas['itemListElement'] ?? []), 1))));
        $addresses[$name] = [
            array_filter($ids, static fn (string $id): bool => !str_starts_with($id, $origin . '/')),
            \array_slice(array_column((array) ($own['itemListElement'] ?? []), 'item'), 1) === $ids,
            array_map(static fn (string $link): string => $origin . $link, \array_slice($links[1], 1)) === ($name === 'Item' ? $ids : \array_slice($ids, 0, -1)),
            \count($ids),
        ];
        $with = $draw($name, $query, '<script type="application/ld+json">' . $asset->getOption('content') . '</script>')[0];
        $older = $draw($name, $query, '<link data-crumbs="https://schema.org/BreadcrumbList" href="/x">')[0];
        $twice[$name] = [substr_count($with, '"BreadcrumbList"'), $says($older)['data']['BreadcrumbList'] ?? null];
    }

    $check('[PH12] ★ with no module, the trail is the one Joomla\'s module would print after the home page, each address whole', $trails, [
        'Item' => [[$categoryName, $named('PH mug')], [$categoryName, $named('PH mug')], [1, 2, 3], []],
        'Items' => [[$categoryName, $insideName], [$categoryName, $insideName], [1, 2, 3], []],
    ]);
    $check('[PH12] ★ every category\'s address is whole in the module\'s data, the one Alfa states, and the one the words link to', $addresses, ['Item' => [[], true, true, 1], 'Items' => [[], true, true, 2]]);
    $check('[PH12] ★ with the module, its own trail is the only one, printed as data or beside the links', $twice, ['Item' => [1, null], 'Items' => [1, null]]);
    [$page] = $draw('Items', ['category_id' => $category]);
    $said = $says($page);
    $check('[PH12] ★ a category\'s page: its trail and its share tags, no product and no price', [array_keys($said['data']), $said['tags']['og:type'] ?? null, $said['tags']['og:title'] ?? null, isset($said['tags']['product:price:amount']), preg_match('#^https?://#', $said['tags']['og:url'] ?? '')],
        [['BreadcrumbList'], 'website', $categoryName, false, 1]);

    // [PH18] The list of every product, as the menu item that shows it titles and describes it.
    $shown = $app->getParams('com_alfa');
    $shown->set('page_title', 'PH all & more');
    $shown->set('menu-meta_description', 'PH everything');
    [$page] = $draw('Items', []);
    $list = $says($page)['tags'];
    $options->set('share_tags', 0);
    $off = $says($draw('Items', [])[0])['tags'];
    $options->set('share_tags', 1);
    $held = $says($draw('Items', [], '<meta property="og:title" content="Mine">')[0])['tags'];
    $check('[PH18] ★ the list of every product says what a category\'s page does, and has no picture', $list, [
        'og:type' => 'website', 'og:title' => 'PH all & more', 'og:description' => 'PH everything', 'og:url' => $origin . '/', 'og:site_name' => $siteName,
    ]);
    $check('[PH18] ★ none with the Option off, and a title the page holds stays', [$off, $held['og:title'] ?? null, $held['og:type'] ?? null], [[], 'Mine', 'website']);
    $shown->set('page_title', '');
    $shown->set('menu-meta_description', '');

    // [PH13] What the page holds already stays.
    [$page] = $item($simple, head: '<meta content="Mine" property="og:title"><meta name="og:image" content="https://shop.test/mine.jpg"><!-- <meta property="og:url" content="old"> --><meta property=\'product:price:amount\' content="1">');
    $said = $says($page);
    $check('[PH13] ★ a title, a picture and a price the page holds stay, the picture\'s size and the currency with them not added; the tag in a comment is none', [
        $said['tags']['og:title'] ?? null, substr_count($page, 'og:image'), $said['tags']['product:price:amount'] ?? null, isset($said['tags']['product:price:currency']), $said['tags']['og:url'] ?? null, $said['tags']['og:type'] ?? null,
    ], ['Mine', 1, '1', false, $address, 'product']);

    // [PH14] No head.
    $check('[PH14] the buy form\'s reload gets nothing, a page without a head stays as it was', [
        $says($item($simple, ['tmpl' => 'component'])[0])['scripts'], PageHead::write('<div>x</div>', [['@type' => 'Product']], [['og:type' => 'product']], ['@type' => 'BreadcrumbList']),
    ], [0, '<div>x</div>']);

    // [PH15] The queries of the data, over what the page has read: the page drawn with both Options off, then told.
    $read = [];
    $many = $fx->choiceField(array_map(static fn (int $n): string => 'V' . $n, range(1, 12)), $category);

    foreach ([2, 12] as $count) {
        $id = $product('PH many ' . $count, 10.0);

        foreach (\array_slice(array_values($many['values']), 0, $count) as $ordering => $valueId) {
            $combination = $fx->combination($id, ['ordering' => $ordering]);
            $fx->linkValues($combination, [$valueId]);
            $fx->price($id, $combination, 10.0 + $ordering);
        }

        $options->set('structured_data', 0);
        $options->set('share_tags', 0);
        [, $view] = $item($id);
        $options->set('structured_data', 1);
        $options->set('share_tags', 1);
        $shown = (new ReflectionProperty($view, 'item'))->getValue($view);
        $counted = $db->getCount();
        $data = ProductData::of(item: $shown, settings: PriceSettings::get(), address: 'https://shop.test/p');
        $read[$count] = [$db->getCount() - $counted, \count(array_column($data['hasVariant'], 'offers'))];
    }

    echo '  note [PH15] queries the data adds to a page: ', json_encode(array_map(static fn (array $one): int => $one[0], $read)), " by how many variants\n";
    $check('[PH15] ★ twelve variants, each with its price, cost the queries two do, at most three', [$read[2][0] === $read[12][0], $read[12][0] <= 3, $read[2][1], $read[12][1]], [true, true, 2, 12]);
    $options->set('structured_data', 0);
    $options->set('share_tags', 0);
    [, $view] = $item($simple);
    $shown = (new ReflectionProperty($view, 'item'))->getValue($view);
    $counted = $db->getCount();
    ProductData::of(item: $shown, settings: PriceSettings::get(), address: 'https://shop.test/p');
    $check('[PH15] ★ a product without variants costs none', $db->getCount() - $counted, 0);

    // [PH17] The slider for a variant the page does not display.
    $wool = $product('PH wool', 10.0);
    $plain = $fx->combination($wool, ['ordering' => 1]);
    $pictured = $fx->combination($wool, ['ordering' => 2]);
    $fx->linkValues($plain, [$size['values']['S']]);
    $fx->linkValues($pictured, [$size['values']['L']]);

    foreach (['no-image.webp', 'url.webp'] as $ordering => $file) {
        OwnRows::insert($db, 'alfa_media', ['item_id' => $pictured, 'origin' => 'combination', 'type' => 'image', 'path' => 'media/com_alfa/images/placeholders/' . $file, 'thumbnail' => $picture, 'ordering' => $ordering]);
    }

    $wa = $app->getDocument()->getWebAssetManager();
    $slider = [];

    foreach ([$simple, $wool] as $id) {
        $wa->isAssetActive('style', 'com_alfa.keen-slider') && $wa->disableStyle('com_alfa.keen-slider');
        $wa->isAssetActive('script', 'com_alfa.keen-slider') && $wa->disableScript('com_alfa.keen-slider');

        [, $view] = $item($id);
        $shown = (new ReflectionProperty($view, 'item'))->getValue($view);
        $slider[] = [(int) ($shown->variant->activeCombination->id ?? 0), $wa->isAssetActive('style', 'com_alfa.keen-slider'), $wa->isAssetActive('script', 'com_alfa.keen-slider')];
    }

    $check('[PH17] ★ the slider is loaded for the two pictures of a variant the page does not display, and not for a product of one picture', $slider, [[0, false, false], [$plain, true, true]]);

    // [PH16] Barcodes.
    $check('[PH16] a barcode is a GTIN by its length and its check digit, spaces and hyphens aside', array_map(Gtin::property(...), [
        '4006381333931', '400-6381 333931', '96385074', '036000291452', '10012345678902', '4006381333932', '400638133393', '12345', 'ABC4006381333931', '', null,
    ]), [
        ['gtin13' => '4006381333931'], ['gtin13' => '4006381333931'], ['gtin8' => '96385074'], ['gtin12' => '036000291452'], ['gtin14' => '10012345678902'], [], [], [], [], [], [],
    ]);
    $check('[PH16] a number of the shop\'s own (02, 04, 2) and a coupon\'s (05, 98, 99) are none, however right their check digit', array_map(Gtin::property(...), [
        '2000000000008', '0200000000004', '0400000000002', '200000000004', '9900000000004', '9800000000005', '20000004',
    ]), array_fill(0, 7, []));
} catch (\Throwable $e) {
    $check('the run reached its arms', \get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 'no Throwable');
} finally {
    $options->loadObject((object) $kept);
    $app->loadIdentity(new User());

    try {
        $fx->end();
    } catch (\RuntimeException $e) {
        $endRefused = $e->getMessage();
    }
}

$check('[T1] the sealed work ended clean: no row of the shop\'s changed and nothing was written outside this process\'s copies', $endRefused, '');

$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'T1');
$check('[T1] every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);

echo "\npage head: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

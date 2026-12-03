<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Content;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Site\Helper\Layout;
use Alfa\Component\Alfa\Site\Helper\PageProduct;
use Alfa\Component\Alfa\Site\Service\Catalog\CategoryCards;
use Alfa\Component\Alfa\Site\Service\Catalog\FieldValues;
use Alfa\Component\Alfa\Site\Service\Catalog\ManufacturerCards;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductCards;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductDetails;
use Alfa\Component\Alfa\Site\Service\Catalog\ProductMethods;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * The shop's variables inside a text it writes, drawn: what the Alfa Commerce system plugin calls for every text that
 * runs Joomla's content plugins (a product's descriptions and the sections of its page, a category's or a
 * manufacturer's description, a Joomla article, a module that prepares its content). The syntax is
 * {@see TextTokens}'s:
 *
 *   {afield 3}                a field's name and the product's values of it: "Material: Wool, Cashmere"; show=value
 *                             the values only, show=label the name only, item=12 product 12's
 *   {aproduct weight}         a detail of the product that is not a field ({@see TextTokens::DETAILS}), with show= and
 *                             item= as a field's
 *   {apayment}, {ashipping}   the payment or shipping methods that apply to the product, as its buy box shows them;
 *                             show=label their names; {apayment 2} method 2 only, show=label its name, show=content its
 *                             description
 *   {aitem 2531}              the product's card, as the shop's lists draw it; variant=17 opening on variant 17;
 *                             {aitem sku=AB-12} the product or the variant whose SKU is AB-12
 *   {aitem 2531 show=image,name,price,button}
 *                             only those parts of the product, in the order written: its picture, its name, its SKU,
 *                             its price as its card draws it, its card's button (Add to cart, or Choose options for a
 *                             product with choices to make); variant= and sku= as for the card, link=0 without the
 *                             link to its page
 *   {acategory 31}            the category's card: a link to its page with the categories above it and its name;
 *                             {acategory 31,32,33} the cards of several, in the order written; image=1 adds each one's
 *                             picture, count=1 its number of products
 *   {acategory 30 show=children}
 *                             the cards of the categories inside it, in the tree's order; {acategory 30,40
 *                             show=children} those inside 30, then those inside 40, in one list
 *   {acategory 31 show=products}
 *                             the category's first products as cards, with a link to its page; count=, order=,
 *                             link=0, and the filters of its page: manufacturer=3,7, price_min=10, price_max=50,
 *                             on_sale=1, new=1, featured=1, field5=12,13; the link carries the filters and the order,
 *                             so it opens the list the grid shows the start of
 *   {acategory all show=products}
 *                             the whole shop's first products, with the same options, and a link to the shop's
 *                             products page, carrying them the same way
 *   {acategory 31 show=path}  the categories from the top down to it, each a link to its page
 *   {amanufacturer 3}         the manufacturer's card: a link to its page with its logo and its name;
 *                             {amanufacturer 3,5,9} the cards of several, in the order written; logo=0 and name=0 leave
 *                             a part out
 *   {amanufacturer 3 show=products}
 *                             the manufacturer's first products, of every category, as cards, with a link to the list of
 *                             them; the options and filters of a category's products but manufacturer=
 *
 * In a product's own texts and in the sections of its page (the context com_alfa.item) a field, a detail or the methods
 * name the page's product when they name no other ({@see PageProduct}). In any other text a field or a detail needs
 * item=, and the methods are those that apply to every product and to the visitor. Cards are drawn on the site's pages
 * only: any other reader of a text (the search index, a feed, the administrator) gets it without them.
 *
 * A variable with nothing to show prints nothing, its name included, and a line it leaves empty is taken out
 * ({@see TextTokens::replace()}). Each variable is drawn by its layout of the component, layouts/tokens/<name>.php
 * ({@see self::draw()}), which a template overrides as html/layouts/com_alfa/tokens/<name>.php; a category's products and its
 * path have layouts of their own, acategory_products.php and acategory_path.php, a product's parts aitem_parts.php, and a
 * manufacturer's products amanufacturer_products.php. A product card is the listing's card, overridden as the listing's
 * is. The categories' cards, the paths, a product's parts and the manufacturers' cards bring a small stylesheet of
 * their layout (com_alfa.variables, media/css/site/variables.css), once on a page that draws one of them, which a
 * template replaces by Joomla's media override. The data of a text is read once per kind, never once per token: the page's product
 * from what its page already read, the other products, the cards, the categories' products and the categories shown as
 * cards or paths of the text together, each within its display limit.
 *
 * @since  2.3.0
 */
final class TextVariables
{
    /**
     * The most products one text shows fields or details of with item=: a display limit. A text names a few products
     * (a comparison, a buying guide); one that names more is a listing, the catalogue's work. Counted in the order the
     * text first names them; a variable naming a product beyond them prints nothing; the page's product is not counted.
     *
     * @since  2.3.0
     */
    public const PRODUCTS_PER_TEXT = 50;

    /**
     * The most cards one text draws one by one ({aitem}): a display limit, counted as PRODUCTS_PER_TEXT is, each
     * product or variant once as a card and once in parts ({aitem 12 show=name,price}), however many of its parts the
     * text shows where.
     *
     * @since  2.3.0
     */
    public const CARDS_PER_TEXT = 24;

    /**
     * The most products grids one text shows ({acategory 31 show=products}, {acategory all show=products}): a display
     * limit, counted in the order the text first names them, a grid asked twice the same way (the same category, count,
     * order and filters) once.
     *
     * @since  2.3.0
     */
    public const CATEGORIES_PER_TEXT = 4;

    /**
     * The most categories one text shows as cards or as paths ({acategory 31}, {acategory 31,32,33},
     * {acategory 30 show=children}, {acategory 31 show=path}): a display limit, counted in the order the text names
     * them, each category once, the categories inside a show=children counted where it stands. A category beyond them
     * prints nothing; the categories above a card or a path are not counted.
     *
     * @since  2.3.0
     */
    public const CATEGORY_CARDS_PER_TEXT = 50;

    /**
     * The most manufacturers one text shows as cards ({amanufacturer 3}, {amanufacturer 3,5,9}): a display limit,
     * counted in the order the text names them, each manufacturer once. A manufacturer beyond them prints nothing as a
     * card. A manufacturer's products are a products grid, within CATEGORIES_PER_TEXT with the categories' grids.
     *
     * @since  2.3.0
     */
    public const MANUFACTURER_CARDS_PER_TEXT = 50;

    /**
     * The context Alfa Commerce prepares a product page's texts in.
     *
     * @since  2.3.0
     */
    public const PRODUCT_CONTEXT = 'com_alfa.item';

    /**
     * Draw the variables of a text being prepared by the content plugins: its text, and its intro and full text when it
     * carries them apart. When the data cannot be read, the variables are taken out and the reason is logged, so a
     * variable is never printed as it was typed.
     *
     * @param object $item The text's owner, as the content plugins receive it (text, introtext, fulltext).
     * @param string $context Where the text comes from.
     *
     * @since  2.3.0
     */
    public static function prepareItem(object $item, string $context): void
    {
        foreach (['text', 'introtext', 'fulltext'] as $property) {
            $text = $item->{$property} ?? null;

            if (!\is_string($text) || !TextTokens::has($text, TextTokens::NAMES)) {
                continue;
            }

            try {
                $item->{$property} = self::prepare(text: $text, context: $context);
            } catch (Throwable $e) {
                AlfaLog::register();
                Log::add(
                    entry: sprintf('Alfa Commerce: the variables of a text in %s could not be drawn and were taken out: %s', $context, ErrorText::of(failure: $e)),
                    priority: Log::WARNING,
                    category: 'com_alfa.catalog',
                );

                $item->{$property} = self::strip(text: $text);
            }
        }
    }

    /**
     * The text with each variable replaced by what it shows, or taken out. A text without a variable is returned as it
     * is, at the cost of one search per name.
     *
     * @param string $text The text, HTML.
     * @param string $context Where the text comes from, as the content plugins are told.
     *
     * @since  2.3.0
     */
    public static function prepare(string $text, string $context): string
    {
        if (!TextTokens::has($text, TextTokens::NAMES)) {
            return $text;
        }

        $page = $context === self::PRODUCT_CONTEXT ? PageProduct::get() : null;
        $read = self::read(text: $text, page: $page, cards: self::drawsCards(context: $context));

        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_SITE);

        return TextTokens::replace(
            text: $text,
            names: TextTokens::NAMES,
            draw: static fn (TextToken $token): string => self::token(token: $token, read: $read, page: $page),
            // A card, a grid, a block of methods or one method's row takes the place of the paragraph it stands alone in.
            isBlock: static fn (TextToken $token): bool => \in_array($token->name, [TextTokens::ITEM, TextTokens::CATEGORY], true)
                || $token->name === TextTokens::MANUFACTURER
                || (\in_array($token->name, [TextTokens::PAYMENT, TextTokens::SHIPPING], true) && $token->show() === ''),
        );
    }

    /**
     * The text with every variable taken out, and the lines they leave empty: what a reader that draws none gets.
     *
     * @param string $text The text.
     *
     * @since  2.3.0
     */
    public static function strip(string $text): string
    {
        return TextTokens::strip(text: $text);
    }

    /**
     * One variable drawn by its layout of the component (layouts/tokens/<name>.php), or a template's override of it
     * (html/layouts/com_alfa/tokens/<name>.php): the one place a variable's markup comes from.
     *
     * @param string $name The layout's name: afield, aproduct, apayment, ashipping, aitem, aitem_parts, acategory (a
     *                     category's cards), acategory_products or acategory_path, amanufacturer (a manufacturer's
     *                     cards) or amanufacturer_products.
     * @param array<string, mixed> $displayData What the layout draws.
     *
     * @since  2.3.0
     */
    public static function draw(string $name, array $displayData): string
    {
        return Layout::render('tokens.' . $name, $displayData);
    }

    /**
     * Whether a text's cards are drawn: on a page of the site only, never for the search index.
     *
     * @param string $context Where the text comes from.
     *
     * @since  2.3.0
     */
    private static function drawsCards(string $context): bool
    {
        $app = Factory::getApplication();

        return $context !== 'com_finder.indexer' && $app instanceof SiteApplication && $app->getDocument() instanceof HtmlDocument;
    }

    /**
     * Everything the variables of a text name, read once per kind within the display limits.
     *
     * @param string $text The text.
     * @param object|null $page The page's product.
     * @param bool $cards Whether the text's cards are drawn.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function read(string $text, ?object $page, bool $cards): array
    {
        $pageItemId = $page !== null ? (int) ($page->id ?? 0) : 0;
        $named = [];
        $fieldIds = [];
        $details = false;
        $methods = [];
        $units = [];
        $skus = [];
        $parts = [];
        $partSkus = [];
        $categories = [];
        $shownCategories = [];
        $manufacturers = [];

        preg_match_all(TextTokens::pattern(TextTokens::NAMES), $text, $matches, PREG_SET_ORDER);

        foreach ($matches as [$typed, $name, $said]) {
            $token = TextTokens::parse(name: $name, said: $said, typed: $typed);

            if (!$token instanceof TextToken) {
                continue;
            }

            switch ($token->name) {
                case TextTokens::PAYMENT:
                case TextTokens::SHIPPING:
                    $methods[$token->name] = true;
                    break;

                case TextTokens::ITEM:
                    $unit = self::unitKey(token: $token);
                    $inParts = $token->parts() !== [];
                    $seen = $inParts ? isset($parts[$unit]) : isset($units[$unit]);

                    // A card and the parts count alike, a product's card and its parts once each.
                    if (!$cards || $seen || \count($units) + \count($parts) >= self::CARDS_PER_TEXT) {
                        break;
                    }

                    if ($inParts) {
                        $parts[$unit] = true;
                    } else {
                        $units[$unit] = true;
                    }

                    if ($token->id === 0) {
                        if ($inParts) {
                            $partSkus[] = (string) $token->option('sku');
                        } else {
                            $skus[] = (string) $token->option('sku');
                        }
                    }
                    break;

                case TextTokens::CATEGORY:
                    if (!$cards) {
                        break;
                    }

                    if ($token->show() !== TextTokens::SHOW_PRODUCTS) {
                        $shownCategories[] = $token;
                        break;
                    }

                    $category = self::category(token: $token);
                    $key = ProductCards::categoryKey(category: $category);

                    if (!isset($categories[$key]) && \count($categories) < self::CATEGORIES_PER_TEXT) {
                        $categories[$key] = $category;
                    }
                    break;

                case TextTokens::MANUFACTURER:
                    // A manufacturer's products are a products grid, asked as the whole shop's after its manufacturer
                    // and counted with the categories' grids; a grid beyond them reads nothing.
                    if ($cards && $token->show() === TextTokens::SHOW_PRODUCTS) {
                        $grid = self::manufacturerGrid(token: $token);
                        $key = ProductCards::categoryKey(category: $grid);

                        if (!isset($categories[$key]) && \count($categories) >= self::CATEGORIES_PER_TEXT) {
                            break;
                        }

                        $categories[$key] = $grid;
                    }

                    if ($cards) {
                        $manufacturers[] = $token;
                    }
                    break;

                default:
                    $itemId = $token->item() ?: $pageItemId;

                    if ($itemId > 0 && $itemId !== $pageItemId && !isset($named[$itemId]) && \count($named) < self::PRODUCTS_PER_TEXT) {
                        $named[$itemId] = true;
                    }

                    if ($token->name === TextTokens::FIELD) {
                        $fieldIds[$token->id] = true;
                    } else {
                        $details = true;
                    }
            }
        }

        $itemIds = array_keys($named);

        if ($pageItemId > 0) {
            $itemIds[] = $pageItemId;
        }

        $numbered = self::numbered(units: $units);
        $numberedParts = self::numbered(units: $parts);
        $none = ['units' => [], 'skus' => [], 'categories' => [], 'parts' => []];

        return [
            'page' => $pageItemId,
            'named' => $named,
            'units' => $units,
            'parts' => $parts,
            'categories' => $categories,
            'values' => $fieldIds === [] || $itemIds === [] ? [] : FieldValues::of(itemIds: $itemIds, fieldIds: array_keys($fieldIds), pageItemId: $pageItemId),
            'labels' => $fieldIds === [] ? [] : FieldValues::labels(fieldIds: array_keys($fieldIds)),
            'details' => !$details || $itemIds === [] ? [] : ProductDetails::of(itemIds: $itemIds, pageItem: $page),
            'payment' => isset($methods[TextTokens::PAYMENT]) ? ProductMethods::of(kind: ProductMethods::PAYMENT, item: $page) : [],
            'shipment' => isset($methods[TextTokens::SHIPPING]) ? ProductMethods::of(kind: ProductMethods::SHIPMENT, item: $page) : [],
            'cards' => $numbered === [] && $skus === [] && $categories === [] && $numberedParts === [] && $partSkus === []
                ? $none
                : ProductCards::of(units: $numbered, skus: $skus, categories: array_values($categories), parts: $numberedParts, partSkus: $partSkus),
            'categoryCards' => self::readCategoryCards(tokens: $shownCategories),
            'manufacturers' => self::readManufacturers(tokens: $manufacturers),
        ];
    }

    /**
     * The units named by their number, as [product id, variant id]; those named by a SKU are left out.
     *
     * @param array<string, true> $units The units, by {@see self::unitKey()}.
     *
     * @return list<array{0: int, 1: int}>
     *
     * @since  2.3.0
     */
    private static function numbered(array $units): array
    {
        $numbered = [];

        foreach (array_keys($units) as $unit) {
            if (!str_starts_with($unit, 'sku:')) {
                [$itemId, $variantId] = array_map('intval', explode('|', $unit));
                $numbered[] = [$itemId, $variantId];
            }
        }

        return $numbered;
    }

    /**
     * The categories a text shows as cards or as paths, read together: the categories inside those a show=children
     * names, then every category the text draws, within CATEGORY_CARDS_PER_TEXT, with the pictures and the numbers of
     * products when any of its variables asks for them.
     *
     * @param list<TextToken> $tokens The text's category variables shown as cards or paths, in the order they stand.
     *
     * @return array{cards: array<int, array{name: string, link: string, path: list<array{id: int, name: string}>, image: string, count: int|null}>, children: array<int, list<int>>}
     *
     * @since  2.3.0
     */
    private static function readCategoryCards(array $tokens): array
    {
        if ($tokens === []) {
            return ['cards' => [], 'children' => []];
        }

        $parents = [];
        $pictures = false;
        $counts = false;

        foreach ($tokens as $token) {
            if ($token->show() === TextTokens::SHOW_CHILDREN) {
                $parents += array_fill_keys($token->ids, true);
            }

            $pictures = $pictures || (string) $token->option('image', '0') === '1';
            $counts = $counts || (int) $token->option('count', 0) === 1;
        }

        $children = CategoryCards::children(parentIds: array_keys($parents));
        $drawn = [];

        foreach ($tokens as $token) {
            foreach (self::categoriesOf(token: $token, children: $children) as $categoryId) {
                if (\count($drawn) >= self::CATEGORY_CARDS_PER_TEXT) {
                    break 2;
                }

                $drawn[$categoryId] = true;
            }
        }

        return ['cards' => CategoryCards::of(categoryIds: array_keys($drawn), pictures: $pictures, counts: $counts), 'children' => $children];
    }

    /**
     * The manufacturers a text shows, read together: those of its cards within MANUFACTURER_CARDS_PER_TEXT, in the
     * order the text names them, and those of its products grids, with the logos when a card shows them.
     *
     * @param list<TextToken> $tokens The text's manufacturer variables, in the order they stand: each grid's only when
     *                                the grid is within the grids' limit.
     *
     * @return array{cards: array<int, array{name: string, link: string, logo: string}>, drawn: array<int, true>}
     *         The manufacturers shown, by id, and those the cards may draw.
     *
     * @since  2.3.0
     */
    private static function readManufacturers(array $tokens): array
    {
        $drawn = [];
        $grids = [];
        $logos = false;

        foreach ($tokens as $token) {
            if ($token->show() === TextTokens::SHOW_PRODUCTS) {
                $grids[$token->id] = true;

                continue;
            }

            $logos = $logos || (string) $token->option('logo', '1') !== '0';

            foreach ($token->ids as $manufacturerId) {
                if (!isset($drawn[$manufacturerId]) && \count($drawn) < self::MANUFACTURER_CARDS_PER_TEXT) {
                    $drawn[$manufacturerId] = true;
                }
            }
        }

        $ids = array_keys($drawn + $grids);

        return ['cards' => $ids === [] ? [] : ManufacturerCards::of(manufacturerIds: $ids, logos: $logos), 'drawn' => $drawn];
    }

    /**
     * The categories a category variable draws, in order, each once: those it names, or for show=children the ones
     * inside each category it names, parent after parent, each parent's in the tree's order.
     *
     * @param TextToken $token The variable.
     * @param array<int, list<int>> $children The categories inside each parent the text names.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function categoriesOf(TextToken $token, array $children): array
    {
        if ($token->show() !== TextTokens::SHOW_CHILDREN) {
            return $token->ids;
        }

        $ids = [];

        foreach ($token->ids as $parentId) {
            foreach ($children[$parentId] ?? [] as $childId) {
                $ids[$childId] = $childId;
            }
        }

        return array_values($ids);
    }

    /**
     * One variable's markup, '' when it has nothing to show.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name ({@see self::read()}).
     * @param object|null $page The page's product.
     *
     * @since  2.3.0
     */
    private static function token(TextToken $token, array $read, ?object $page): string
    {
        return match ($token->name) {
            TextTokens::PAYMENT, TextTokens::SHIPPING => self::methods(token: $token, methods: $token->name === TextTokens::PAYMENT ? $read['payment'] : $read['shipment'], page: $page),
            TextTokens::ITEM => $token->parts() === [] ? self::card(token: $token, read: $read) : self::parts(token: $token, read: $read),
            TextTokens::CATEGORY => match ($token->show()) {
                TextTokens::SHOW_PRODUCTS => self::grid(token: $token, read: $read),
                TextTokens::SHOW_PATH => self::path(token: $token, read: $read),
                default => self::categoryCards(token: $token, read: $read),
            },
            TextTokens::MANUFACTURER => $token->show() === TextTokens::SHOW_PRODUCTS
                ? self::manufacturerProducts(token: $token, read: $read)
                : self::manufacturerCards(token: $token, read: $read),
            default => self::productData(token: $token, read: $read),
        };
    }

    /**
     * A field's or a detail's markup, '' when the product has no value of it.
     *
     * @param TextToken $token The variable, afield or aproduct.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function productData(TextToken $token, array $read): string
    {
        $itemId = $token->item() ?: (int) $read['page'];

        if ($itemId <= 0 || ($itemId !== $read['page'] && !isset($read['named'][$itemId]))) {
            return '';
        }

        if ($token->name === TextTokens::FIELD) {
            $values = $read['values'][$itemId][$token->id] ?? [];

            return $values === [] ? '' : self::draw(name: TextTokens::FIELD, displayData: [
                'fieldId' => $token->id,
                'itemId' => $itemId,
                'label' => $read['labels'][$token->id] ?? '',
                'values' => $values,
                'show' => $token->show(),
            ]);
        }

        $details = $read['details'][$itemId] ?? null;
        $value = $details === null ? '' : self::detail(detail: $token->detail, details: $details);

        return $value === '' ? '' : self::draw(name: TextTokens::PRODUCT, displayData: [
            'detail' => $token->detail,
            'itemId' => $itemId,
            'label' => Text::_('COM_ALFA_VARIABLE_DETAIL_' . strtoupper($token->detail)),
            'value' => $value,
            'show' => $token->show(),
        ]);
    }

    /**
     * A methods variable's markup: the block of every method (on a product's page, the buy box's own block), one
     * method's row, or their names or descriptions; '' when no method of them applies.
     *
     * @param TextToken $token The variable.
     * @param list<object> $methods The methods that apply.
     * @param object|null $page The page's product.
     *
     * @since  2.3.0
     */
    private static function methods(TextToken $token, array $methods, ?object $page): string
    {
        if ($token->id > 0) {
            $methods = array_values(array_filter($methods, static fn (object $method): bool => (int) $method->id === $token->id));
        }

        if ($methods === []) {
            return '';
        }

        $kind = $token->name === TextTokens::PAYMENT ? ProductMethods::PAYMENT : ProductMethods::SHIPMENT;

        // The whole block on a product's page is the buy box's own, the parts the methods' plugins draw included.
        $box = $page !== null && $token->id === 0 && $token->show() === ''
            ? Layout::render('item.methods', ['item' => $page, 'kind' => $kind, 'heading' => false])
            : '';

        return self::draw(name: $token->name, displayData: [
            'kind' => $kind,
            'methodId' => $token->id,
            'methods' => $methods,
            'show' => $token->show(),
            'box' => $box,
        ]);
    }

    /**
     * A product's card, '' when it is not shown: by its number (on its variant when one is named), or by a SKU, its
     * product's or its variant's.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function card(TextToken $token, array $read): string
    {
        $unit = self::unitKey(token: $token);

        if (!isset($read['units'][$unit])) {
            return '';
        }

        if ($token->id === 0) {
            $unit = (string) ($read['cards']['skus'][mb_strtolower(trim((string) $token->option('sku')))] ?? '');
        }

        $card = $unit === '' ? '' : (string) ($read['cards']['units'][$unit] ?? '');

        if ($card === '') {
            return '';
        }

        [$itemId, $variantId] = array_map('intval', explode('|', $unit));

        return self::draw(name: TextTokens::ITEM, displayData: ['itemId' => $itemId, 'variantId' => $variantId, 'card' => $card]);
    }

    /**
     * A product's parts ({aitem 12 show=image,name,price,button}), '' when the product is not shown or none of the parts
     * asked has anything to show: each part asked that has something, in the order written. The picture's alt is the
     * product's name when the name is not shown beside it, empty when it is (the name says it once). The page gets the
     * variables' stylesheet, the price's looks when a price is drawn, and the buy form's scripts when a button is.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function parts(TextToken $token, array $read): string
    {
        $unit = self::unitKey(token: $token);

        if (!isset($read['parts'][$unit])) {
            return '';
        }

        if ($token->id === 0) {
            $unit = (string) ($read['cards']['skus'][mb_strtolower(trim((string) $token->option('sku')))] ?? '');
        }

        $product = $unit === '' ? null : ($read['cards']['parts'][$unit] ?? null);

        if ($product === null) {
            return '';
        }

        $shown = [
            'image' => $product['image'] !== '',
            'name' => $product['name'] !== '',
            'sku' => $product['sku'] !== '',
            'price' => trim(strip_tags($product['price'])) !== '',
            'button' => $product['cart'] !== '',
        ];
        $asked = array_values(array_filter($token->parts(), static fn (string $part): bool => $shown[$part] ?? false));

        if ($asked === []) {
            return '';
        }

        [$itemId, $variantId] = array_map('intval', explode('|', $unit));
        $button = \in_array('button', $asked, true);

        if ($button || \in_array('price', $asked, true)) {
            ProductCards::partsAssets(buy: $button);
        }

        return self::styled(html: self::draw(name: 'aitem_parts', displayData: [
            'itemId' => $itemId,
            'variantId' => $variantId,
            'parts' => $asked,
            'link' => (string) $token->option('link', '1') === '0' ? '' : $product['link'],
            'name' => $product['name'],
            'sku' => $product['sku'],
            'image' => $product['image'],
            'imageAlt' => \in_array('name', $asked, true) ? '' : $product['name'],
            'price' => $product['price'],
            'button' => $product['cart'],
            'action' => $product['action'],
        ]));
    }

    /**
     * A category variable's cards, '' when none of its categories is shown: the categories it names, or those inside
     * them for show=children, each a card of the categories above it and its name, with its picture and its number of
     * products when the variable asks.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function categoryCards(TextToken $token, array $read): string
    {
        $cards = [];

        foreach (self::categoriesOf(token: $token, children: $read['categoryCards']['children']) as $categoryId) {
            $card = $read['categoryCards']['cards'][$categoryId] ?? null;

            if ($card !== null) {
                $cards[] = ['id' => $categoryId] + $card;
            }
        }

        if ($cards === []) {
            return '';
        }

        return self::styled(html: self::draw(name: TextTokens::CATEGORY, displayData: [
            'show' => $token->show(),
            'categoryIds' => $token->ids,
            'cards' => $cards,
            'image' => (string) $token->option('image', '0') === '1',
            'count' => (int) $token->option('count', 0) === 1,
        ]));
    }

    /**
     * A category's path: the categories from the top down to it, it last, each a link to its page; '' when it is not
     * shown.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function path(TextToken $token, array $read): string
    {
        $category = $read['categoryCards']['cards'][$token->id] ?? null;

        if ($category === null) {
            return '';
        }

        $parts = [];

        foreach ([...$category['path'], ['id' => $token->id, 'name' => $category['name']]] as $part) {
            $parts[] = ['id' => $part['id'], 'name' => $part['name'], 'link' => CategoryCards::link(categoryId: $part['id'])];
        }

        return self::styled(html: self::draw(name: TextTokens::CATEGORY . '_path', displayData: ['categoryId' => $token->id, 'parts' => $parts]));
    }

    /**
     * A variable's markup, its page given the variables' stylesheet (com_alfa.variables, media/css/site/variables.css)
     * when it draws anything: the layout of a category's cards, a path and a product's parts, which a template replaces
     * by Joomla's media override. Asked again by every variable drawn, it is put on the page once.
     *
     * @param string $html The variable's markup, '' when it draws nothing.
     *
     * @since  2.3.0
     */
    private static function styled(string $html): string
    {
        $app = Factory::getApplication();
        $document = $app instanceof SiteApplication ? $app->getDocument() : null;

        if ($html !== '' && $document instanceof HtmlDocument) {
            $assets = $document->getWebAssetManager();
            $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
            $assets->useStyle('com_alfa.variables');
        }

        return $html;
    }

    /**
     * A category's grid of product cards ({acategory 31 show=products}), '' when it is not shown or shows no product.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function grid(TextToken $token, array $read): string
    {
        $grid = $read['cards']['categories'][ProductCards::categoryKey(category: self::category(token: $token))] ?? null;

        if ($grid === null) {
            return '';
        }

        return self::draw(name: TextTokens::CATEGORY . '_products', displayData: [
            'categoryId' => $token->id,
            'name' => $grid['name'],
            'link' => $grid['link'],
            'cards' => $grid['cards'],
            'showLink' => (string) $token->option('link', '1') !== '0',
        ]);
    }

    /**
     * A manufacturer variable's cards, '' when none of its manufacturers is shown: each a link to the manufacturer's
     * page with its logo and its name, less the part logo=0 or name=0 leaves out.
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function manufacturerCards(TextToken $token, array $read): string
    {
        $cards = [];

        foreach ($token->ids as $manufacturerId) {
            $card = isset($read['manufacturers']['drawn'][$manufacturerId]) ? ($read['manufacturers']['cards'][$manufacturerId] ?? null) : null;

            if ($card !== null) {
                $cards[] = ['id' => $manufacturerId] + $card;
            }
        }

        if ($cards === []) {
            return '';
        }

        return self::styled(html: self::draw(name: TextTokens::MANUFACTURER, displayData: [
            'manufacturerIds' => $token->ids,
            'cards' => $cards,
            'logo' => (string) $token->option('logo', '1') !== '0',
            'name' => (string) $token->option('name', '1') !== '0',
        ]));
    }

    /**
     * A manufacturer's grid of product cards ({amanufacturer 3 show=products}), '' when the manufacturer is not shown,
     * its grid is beyond the grids' limit, or it shows no product. The link after it leads to the list of all the
     * manufacturer's products, filtered and sorted as the grid: the grid's own link, the page of all the products with
     * the grid's filters, the manufacturer's first, and its sort ({@see TextTokens::address()}).
     *
     * @param TextToken $token The variable.
     * @param array<string, mixed> $read What the text's variables name.
     *
     * @since  2.3.0
     */
    private static function manufacturerProducts(TextToken $token, array $read): string
    {
        $manufacturer = $read['manufacturers']['cards'][$token->id] ?? null;
        $asked = self::manufacturerGrid(token: $token);
        $grid = $manufacturer === null ? null : ($read['cards']['categories'][ProductCards::categoryKey(category: $asked)] ?? null);

        if ($grid === null) {
            return '';
        }

        return self::draw(name: TextTokens::MANUFACTURER . '_products', displayData: [
            'manufacturerId' => $token->id,
            'name' => $manufacturer['name'],
            'link' => $grid['link'],
            'cards' => $grid['cards'],
            'showLink' => (string) $token->option('link', '1') !== '0',
        ]);
    }

    /**
     * A manufacturer variable's products as the cards read them ({@see ProductCards::of()}): the whole shop's (category
     * 0) after the manufacturer and the filters it names, as the list of the manufacturer's products gives them in its
     * address (filter[manufacturer][]=3 and the rest, {@see TextTokens::manufacturerFilters()}), with the count and the
     * shop's order asked ('' for the shop's own). The whole shop's listing with the manufacturer's filter is the one
     * that lists a manufacturer's products: its page has no list of its own and reads no filter.
     *
     * @param TextToken $token The variable.
     *
     * @return array{id: int, count: int, order: string, filters: array<string, string|array<int, string>>}
     *
     * @since  2.3.0
     */
    private static function manufacturerGrid(TextToken $token): array
    {
        $order = (string) $token->option('order', '');

        return [
            'id' => 0,
            'count' => (int) $token->option('count', 0),
            'order' => $order !== '' ? TextTokens::ORDERS[$order] : '',
            'filters' => TextTokens::manufacturerFilters(token: $token),
        ];
    }

    /**
     * A card variable's unit: "product id|variant id" for one named by its number, "sku:" and the SKU in lower case for
     * one named by its SKU.
     *
     * @param TextToken $token The variable.
     *
     * @since  2.3.0
     */
    private static function unitKey(TextToken $token): string
    {
        return $token->id > 0
            ? $token->id . '|' . (int) $token->option('variant', 0)
            : 'sku:' . mb_strtolower(trim((string) $token->option('sku')));
    }

    /**
     * A category variable as the cards read it: its number (0 for all, the whole shop), the count asked, the shop's
     * order asked ('' for the category's own) and the filters of its page it names, as the page's address gives them
     * ({@see TextTokens::filters()}).
     *
     * @param TextToken $token The variable.
     *
     * @return array{id: int, count: int, order: string, filters: array<string, string|array<int, string>>}
     *
     * @since  2.3.0
     */
    private static function category(TextToken $token): array
    {
        $order = (string) $token->option('order', '');

        return [
            'id' => $token->id,
            'count' => (int) $token->option('count', 0),
            'order' => $order !== '' ? TextTokens::ORDERS[$order] : '',
            'filters' => TextTokens::filters(token: $token),
        ];
    }

    /**
     * One detail of a product as a text shows it, '' when the product has none: a weight, a size or the dimensions with
     * their unit and the page language's decimal mark (0 is none), the manufacturers joined.
     *
     * @param string $detail The detail ({@see TextTokens::DETAILS}).
     * @param array<string, mixed> $details The product's details ({@see ProductDetails}).
     *
     * @since  2.3.0
     */
    private static function detail(string $detail, array $details): string
    {
        return match ($detail) {
            'weight' => $details['weight'] > 0 ? Text::sprintf('COM_ALFA_VARIABLE_UNIT_KG', self::number(value: $details['weight'])) : '',
            'width', 'height', 'depth' => $details[$detail] > 0 ? Text::sprintf('COM_ALFA_VARIABLE_UNIT_CM', self::number(value: $details[$detail])) : '',
            'dimensions' => self::dimensions(details: $details),
            'manufacturer' => implode(', ', (array) $details['manufacturer']),
            default => (string) ($details[$detail] ?? ''),
        };
    }

    /**
     * The sizes the product has, width by height by depth, with their unit; '' when it has none.
     *
     * @param array<string, mixed> $details The product's details.
     *
     * @since  2.3.0
     */
    private static function dimensions(array $details): string
    {
        $sizes = array_values(array_filter([(float) $details['width'], (float) $details['height'], (float) $details['depth']], static fn (float $size): bool => $size > 0));

        return $sizes === [] ? '' : Text::sprintf('COM_ALFA_VARIABLE_UNIT_CM', implode(' x ', array_map(static fn (float $size): string => self::number(value: $size), $sizes)));
    }

    /**
     * A measure as the page's language writes it: its decimal mark, no trailing zeros.
     *
     * @param float $value The measure.
     *
     * @since  2.3.0
     */
    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        return str_replace('.', Text::_('DECIMALS_SEPARATOR'), $text);
    }
}

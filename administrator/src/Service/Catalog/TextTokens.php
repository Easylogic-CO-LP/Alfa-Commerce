<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The variables a shop writes in its texts, the one place that knows how they are written and read: a product's
 * descriptions, a page section's body, a category's or a manufacturer's description, a Joomla article.
 *
 *   {afield 3}                     field 3 of the page's product, its name and its values: "Material: Wool, Cashmere"
 *   {afield 3 show=value}          its values only; show=label its name only
 *   {afield 3 item=2542}           the same for product 2542, in any text
 *   {aproduct weight}              a detail of the product that is not a field ({@see self::DETAILS}), with item= and
 *                                  show= as a field's
 *   {apayment}, {ashipping}        the payment or shipping methods that apply to the product, as the buy box shows them;
 *                                  show=label their names; {apayment 2} method 2 only, show=label its name,
 *                                  show=content its description
 *   {aitem 2531}                   product 2531's card; variant=17 with its variant 17 chosen; {aitem sku=AB-12} the
 *                                  product or the variant whose SKU is AB-12
 *   {aitem 2531 show=image,name}   only those parts of the product ({@see self::PARTS}), in the order written: image,
 *                                  name, sku, price and button; link=0 leaves out the link to its page; variant= and
 *                                  sku= as for the card
 *   {acategory 31}                 category 31's card: a link to its page, with the categories above it and its
 *                                  name; {acategory 31,32,33} the cards of several, in the order written; image=1 adds
 *                                  each one's picture, count=1 the number of its products
 *   {acategory 30 show=children}   the cards of the published categories inside 30, in the tree's order;
 *                                  {acategory 30,40 show=children} those of 30, then those of 40, in one list
 *   {acategory 31 show=products}   category 31's first products as cards; count=, order= ({@see self::ORDERS}) and
 *                                  link=0 change how many, in which order and the link; the filters of a category's
 *                                  page change which ({@see self::filters()}): manufacturer=3,7, price_min=10,
 *                                  price_max=50, on_sale=1, new=1, featured=1, field5=12,13 (field 5's values 12 or
 *                                  13; one option per field)
 *   {acategory all show=products}  the first products of the whole shop, with the same options; "all" names nothing
 *                                  else
 *   {acategory 31 show=path}       the categories from the top down to 31, each a link to its page
 *   {amanufacturer 3}              manufacturer 3's card: a link to its page with its logo and its name;
 *                                  {amanufacturer 3,5,9} the cards of several, in the order written; logo=0 leaves the
 *                                  logo out, name=0 the name (a card with no logo to show keeps its name)
 *   {amanufacturer 3 show=products}
 *                                  manufacturer 3's first products, of every category, as cards; the same options and
 *                                  filters as a category's products, but manufacturer=: count=, order=, link=0,
 *                                  price_min=, price_max=, on_sale=1, new=1, featured=1, field5=12,13
 *
 * Everything is named by its number, never by a key: a key is a label the shop may change. An option is written
 * name=value; a value with spaces stands in quotes. When an option is written twice, or a product is named both by
 * its number and by sku=, the first one written counts and the other is ignored. Several categories are named as one
 * list of numbers joined by commas (31,32,33), for the cards and the subcategories only, and several manufacturers so
 * for their cards (3,5,9); a number written twice in it
 * counts once, and so in a filter's list of numbers (manufacturer=3,7). A variable that says anything else
 * (an option it does not take, a value it does not know) is not recognised: it prints nothing, and the save of a
 * text that holds one says so ({@see self::unrecognised()}).
 *
 * A variable with nothing to show prints nothing, its name included; a line or a paragraph left empty by it is taken
 * out ({@see self::replace()}), so a text lists only what the product has.
 *
 * @since  2.3.0
 */
final class TextTokens
{
    /** A field of the product: its name and its values. */
    public const FIELD = 'afield';

    /** A detail of the product that is not a field. */
    public const PRODUCT = 'aproduct';

    /** The payment methods. */
    public const PAYMENT = 'apayment';

    /** The shipping methods. */
    public const SHIPPING = 'ashipping';

    /** A product's card. */
    public const ITEM = 'aitem';

    /** A category: its card, the cards of the categories inside it, its products or its path. */
    public const CATEGORY = 'acategory';

    /**
     * The parts of a product {aitem 12 show=...} draws, by the words it takes: its picture, its name, its SKU, its price
     * as its card draws it, and its card's button (Add to cart, or Choose options for a product with choices to make).
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const PARTS = ['image', 'name', 'sku', 'price', 'button'];

    /** A category's show= for the cards of the categories inside it. */
    public const SHOW_CHILDREN = 'children';

    /** A category's show= for its first products as cards. */
    public const SHOW_PRODUCTS = 'products';

    /** A category's show= for the path down to it, each category a link. */
    public const SHOW_PATH = 'path';

    /** A manufacturer: its card, or its products (show=products). */
    public const MANUFACTURER = 'amanufacturer';

    /** What {acategory all show=products} names in place of a category: the whole shop. */
    public const ALL = 'all';

    /**
     * The name of a field's filter on a category's products: field5=12,13 for field 5's values 12 or 13.
     *
     * @since  2.3.0
     */
    public const FIELD_FILTER = '/^field([1-9]\d*)$/';

    /**
     * The filters of a category's page {acategory ... show=products} takes, each by the key the page's address gives it
     * (filter[...]), besides the fields' (field5=, filter[fields][5]).
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const PRODUCT_FILTERS = ['manufacturer', 'price_min', 'price_max', 'on_sale', 'new', 'featured'];

    /**
     * The filters of {@see self::PRODUCT_FILTERS} that hold a list of values: the page's address writes each value under
     * the key, filter[manufacturer][]=3&filter[manufacturer][]=7, as a field's values ({@see self::address()}).
     *
     * @var list<string>
     * @since  2.3.0
     */
    private const LIST_FILTERS = ['manufacturer'];

    /**
     * Every variable's name.
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const NAMES = [self::FIELD, self::PRODUCT, self::PAYMENT, self::SHIPPING, self::ITEM, self::CATEGORY, self::MANUFACTURER];

    /**
     * The details of a product {aproduct} names, in the order the variables panel offers them.
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const DETAILS = ['name', 'sku', 'gtin', 'mpn', 'weight', 'width', 'height', 'depth', 'dimensions', 'manufacturer'];

    /**
     * The orders {acategory} takes (order=), each the shop's listing sort it stands for: the sorts a shopper chooses
     * from on a category's page.
     *
     * @var array<string, string>
     * @since  2.3.0
     */
    public const ORDERS = [
        'custom' => 'a.ordering ASC',
        'custom-desc' => 'a.ordering DESC',
        'featured' => 'a.featured DESC',
        'name' => 'name ASC',
        'name-desc' => 'name DESC',
        'newest' => 'a.id DESC',
        'oldest' => 'a.id ASC',
        'sku' => 'a.sku ASC',
        'sku-desc' => 'a.sku DESC',
        'stock' => 'a.stock ASC',
        'stock-desc' => 'a.stock DESC',
        'price' => 'pf.final_price ASC',
        'price-desc' => 'pf.final_price DESC',
        'discount' => 'pf.discount_amount DESC',
        'discount-percent' => 'pf.discount_percent DESC',
    ];

    /**
     * The tokens of Joomla's own content plugins: never taken for a misspelt variable of ours.
     *
     * @var list<string>
     * @since  2.3.0
     */
    public const JOOMLA_TOKENS = ['field', 'fieldgroup', 'loadmodule', 'loadmoduleid', 'loadposition', 'emailcloak'];

    /** Why a token is not recognised: a name that is not a variable. */
    public const NOT_A_VARIABLE = 'COM_ALFA_TOKEN_NOT_A_VARIABLE';

    /** Why: it names nothing it needs (a field without its number, a product detail that does not exist). */
    public const NAMES_NOTHING = 'COM_ALFA_TOKEN_NAMES_NOTHING';

    /** Why: an option the variable does not take. */
    public const UNKNOWN_OPTION = 'COM_ALFA_TOKEN_UNKNOWN_OPTION';

    /** Why: a value an option does not take. */
    public const BAD_VALUE = 'COM_ALFA_TOKEN_BAD_VALUE';

    /** Why: written in a way that cannot be read (two numbers, an unclosed quote). */
    public const UNREADABLE = 'COM_ALFA_TOKEN_UNREADABLE';

    /**
     * What stands for a variable that printed nothing until its line is judged: a character of the private area,
     * which no text holds.
     *
     * @since  2.3.0
     */
    private const EMPTIED = "\u{E000}";

    /**
     * What stands for a line taken out until its paragraph is judged.
     *
     * @since  2.3.0
     */
    private const DROPPED = "\u{E001}";

    /**
     * What stands around the number of a variable's drawn markup while the lines are judged: the markup is put back
     * after, so no line of it is judged as a line of the text.
     *
     * @since  2.3.0
     */
    private const DRAWN = "\u{E002}";

    /**
     * The options each variable takes, with what each accepts: a whole number over 0 (id), a whole number (number),
     * whole numbers over 0 joined by commas (ids), an amount (price: digits, a dot and decimals allowed), a product's
     * parts joined by commas (parts, {@see self::PARTS}), one of a list of words, or any text (a SKU). A category takes
     * a field's filter too ({@see self::FIELD_FILTER}, ids). A category's options are checked again by the way it is
     * shown ({@see self::CATEGORY_SHOWS}); a product's link= goes with its parts only.
     *
     * @var array<string, array<string, string|list<string>>>
     * @since  2.3.0
     */
    private const OPTIONS = [
        self::FIELD => ['item' => 'id', 'show' => ['label', 'value']],
        self::PRODUCT => ['item' => 'id', 'show' => ['label', 'value']],
        self::PAYMENT => ['show' => ['label', 'content']],
        self::SHIPPING => ['show' => ['label', 'content']],
        self::ITEM => ['variant' => 'id', 'sku' => 'text', 'show' => 'parts', 'link' => ['0', '1']],
        self::CATEGORY => [
            'show' => [self::SHOW_CHILDREN, self::SHOW_PRODUCTS, self::SHOW_PATH],
            'image' => ['0', '1'],
            'count' => 'number',
            'order' => 'order',
            'featured' => ['0', '1'],
            'link' => ['0', '1'],
            'manufacturer' => 'ids',
            'price_min' => 'price',
            'price_max' => 'price',
            'on_sale' => ['0', '1'],
            'new' => ['0', '1'],
        ],
        self::MANUFACTURER => [
            'show' => [self::SHOW_PRODUCTS],
            'logo' => ['0', '1'],
            'name' => ['0', '1'],
            'count' => 'number',
            'order' => 'order',
            'featured' => ['0', '1'],
            'link' => ['0', '1'],
            'price_min' => 'price',
            'price_max' => 'price',
            'on_sale' => ['0', '1'],
            'new' => ['0', '1'],
        ],
    ];

    /**
     * What each way of showing a category takes besides show=: its options, what its count= says, whether it takes a
     * list of categories and whether it takes the whole shop (all) and the fields' filters. The cards (no show=) and the
     * subcategories' cards take image= and count=, count=1 adding each card's number of products (a flag, 0 or 1); the
     * products take count= as how many (a whole number over 0), order=, link= and the page's filters; the path takes
     * nothing more. Only the cards and the subcategories take a list, only the products all and the fields' filters.
     *
     * @var array<string, array{options: list<string>, count: string, list: bool, all: bool, fields: bool}>
     * @since  2.3.0
     */
    private const CATEGORY_SHOWS = [
        '' => ['options' => ['image', 'count'], 'count' => 'flag', 'list' => true, 'all' => false, 'fields' => false],
        self::SHOW_CHILDREN => ['options' => ['image', 'count'], 'count' => 'flag', 'list' => true, 'all' => false, 'fields' => false],
        self::SHOW_PRODUCTS => ['options' => ['count', 'order', 'link', ...self::PRODUCT_FILTERS], 'count' => 'id', 'list' => false, 'all' => true, 'fields' => true],
        self::SHOW_PATH => ['options' => [], 'count' => '', 'list' => false, 'all' => false, 'fields' => false],
    ];

    /**
     * What each way of showing a manufacturer takes besides show=, as {@see self::CATEGORY_SHOWS} says it for a
     * category. The cards (no show=) take a list and logo= and name=; the products take one manufacturer, count= as how
     * many, order=, link= and the filters of a category's products but manufacturer= (they are one manufacturer's
     * already), the fields' among them. Neither takes all.
     *
     * @var array<string, array{options: list<string>, count: string, list: bool, all: bool, fields: bool}>
     * @since  2.3.0
     */
    private const MANUFACTURER_SHOWS = [
        '' => ['options' => ['logo', 'name'], 'count' => '', 'list' => true, 'all' => false, 'fields' => false],
        self::SHOW_PRODUCTS => ['options' => ['count', 'order', 'link', 'price_min', 'price_max', 'on_sale', 'new', 'featured'], 'count' => 'id', 'list' => false, 'all' => false, 'fields' => true],
    ];

    /**
     * The variables shown in more than one way, each with its ways: a variable named here takes a list of numbers
     * joined by commas and the fields' filters where a way of it takes them, and is refused by the way it is shown
     * ({@see self::showRefusal()}).
     *
     * @var array<string, array<string, array{options: list<string>, count: string, list: bool, all: bool, fields: bool}>>
     * @since  2.3.0
     */
    private const SHOWS = [self::CATEGORY => self::CATEGORY_SHOWS, self::MANUFACTURER => self::MANUFACTURER_SHOWS];

    /**
     * The elements whose start or end ends a line of text.
     *
     * @since  2.3.0
     */
    private const BLOCKS = 'p|div|li|ul|ol|h[1-6]|dl|dt|dd|blockquote|table|thead|tbody|tfoot|tr|td|th|section|article|header|footer|aside|figure|figcaption|pre|hr';

    /**
     * Whether a text may hold one of these variables: one search per name, so a text without a brace of ours costs
     * nothing more.
     *
     * @param string $text The text.
     * @param list<string> $names The variables' names.
     *
     * @since  2.3.0
     */
    public static function has(string $text, array $names): bool
    {
        foreach ($names as $name) {
            if (stripos($text, '{' . $name) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * The pattern of one of these variables: {name followed by what it says, up to the closing brace.
     *
     * @param list<string> $names The variables' names.
     *
     * @since  2.3.0
     */
    public static function pattern(array $names): string
    {
        return '/\{(' . implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names)) . ')\b([^{}]*)\}/i';
    }

    /**
     * Read one variable: what it names and its options, or why it cannot be read (one of the reasons above, a
     * language key).
     *
     * @param string $name The variable's name as typed.
     * @param string $said What the token holds after its name, up to the closing brace.
     * @param string $typed The whole token as it stands in the text.
     *
     * @return TextToken|string The token, or the reason it is not recognised.
     *
     * @since  2.3.0
     */
    public static function parse(string $name, string $said, string $typed = ''): TextToken|string
    {
        $name = strtolower($name);

        if (!isset(self::OPTIONS[$name])) {
            return self::NOT_A_VARIABLE;
        }

        $said = self::plain($said);

        // The name ends where the word ends: {afield-3} or {afieldx} is not {afield}.
        if ($said !== '' && preg_match('/^\s/u', $said) !== 1) {
            return self::NOT_A_VARIABLE;
        }

        // A list of categories or manufacturers is one word, however it is spaced: {acategory 31, 32} is
        // {acategory 31,32}.
        if (isset(self::SHOWS[$name])) {
            $said = (string) preg_replace('/\s*,\s*/u', ',', $said);
        }

        $words = self::words(said: $said);

        if ($words === null) {
            return self::UNREADABLE;
        }

        $subject = null;
        $options = [];
        $identified = '';

        foreach ($words as [$option, $value]) {
            if ($option === '') {
                // A word of its own: what the variable names. One only.
                if ($subject !== null) {
                    return self::UNREADABLE;
                }

                $subject = $value;
                $identified = $identified === '' ? 'id' : $identified;

                continue;
            }

            $accepts = self::OPTIONS[$name][$option] ?? (isset(self::SHOWS[$name]) && preg_match(self::FIELD_FILTER, $option) === 1 ? 'ids' : null);

            if ($accepts === null) {
                return self::UNKNOWN_OPTION;
            }

            $value = self::accepted(accepts: $accepts, value: $value);

            if ($value === null) {
                return self::BAD_VALUE;
            }

            if ($option === 'sku') {
                $identified = $identified === '' ? 'sku' : $identified;
            }

            // The first one written counts.
            $options[$option] ??= $value;
        }

        $id = 0;
        $ids = [];
        $detail = '';

        if ($name === self::PRODUCT) {
            $detail = strtolower((string) $subject);

            if (!\in_array($detail, self::DETAILS, true)) {
                return self::NAMES_NOTHING;
            }
        } elseif ($name === self::CATEGORY && strtolower((string) $subject) === self::ALL) {
            // The whole shop, in place of a category.
            $detail = self::ALL;
        } elseif ($subject !== null) {
            // One number; a category and a manufacturer take a list of them, joined by commas.
            $numbers = isset(self::SHOWS[$name]) ? explode(',', $subject) : [$subject];

            foreach ($numbers as $number) {
                if (preg_match('/^\d+$/', $number) !== 1 || (int) $number <= 0) {
                    return self::BAD_VALUE;
                }
            }

            $ids = array_values(array_unique(array_map('intval', $numbers)));
            $id = $ids[0];
        }

        if ($name === self::ITEM) {
            // A product by its number or by its SKU: the first one written counts, the other is ignored. A variant
            // belongs to the number.
            if ($identified === 'sku') {
                $id = 0;
                unset($options['variant']);
            } else {
                unset($options['sku']);
            }

            if ($id === 0 && !isset($options['sku'])) {
                return self::NAMES_NOTHING;
            }

            // link= says whether the parts link to the product: the card is the shop's and keeps its own links.
            if (isset($options['link']) && !isset($options['show'])) {
                return self::UNKNOWN_OPTION;
            }
        } elseif (\in_array($name, [self::FIELD, self::CATEGORY, self::MANUFACTURER], true) && $id === 0 && $detail === '') {
            return self::NAMES_NOTHING;
        }

        if (isset(self::SHOWS[$name])) {
            $refused = self::showRefusal(shows: self::SHOWS[$name], options: $options, ids: $ids, all: $detail === self::ALL);

            if ($refused !== null) {
                return $refused;
            }
        }

        return new TextToken(name: $name, typed: $typed, id: $id, detail: $detail, options: $options, ids: $id > 0 ? $ids : []);
    }

    /**
     * The text with each of these variables replaced by what it shows: draw() answers a token with its markup, ''
     * when it has nothing to show; a token that is not recognised shows nothing. A variable that draws a block (a
     * card, a block of methods: isBlock() says which) standing alone in its paragraph takes the paragraph's place, since
     * a paragraph cannot hold a block. Then every line a variable left empty is taken out: a paragraph, a list item or a
     * heading, or one line of a paragraph between line breaks, when nothing of it shows any more. The words the shop
     * wrote around a variable stay with them: "Colour: {afield 7 show=value}" keeps "Colour:". What a variable drew is
     * judged as one thing that shows, never line by line: {aitem 9}{acategory 31 show=path} with product 9 not shown
     * keeps the whole path, its first line of tags included.
     *
     * @param string $text The text, HTML or plain.
     * @param list<string> $names The variables to replace; any other is left as it is.
     * @param callable(TextToken): string $draw The markup of one token.
     * @param (callable(TextToken): bool)|null $isBlock Whether a token draws a block; none does when null.
     *
     * @since  2.3.0
     */
    public static function replace(string $text, array $names, callable $draw, ?callable $isBlock = null): string
    {
        if (!self::has($text, $names)) {
            return $text;
        }

        $pattern = self::pattern($names);

        if ($isBlock !== null) {
            $alone = '/<p\b[^>]*>(?:\s|&nbsp;|\xC2\xA0)*(' . substr($pattern, 1, -2) . ')(?:\s|&nbsp;|\xC2\xA0)*<\/p>/i';
            $text = (string) preg_replace_callback(
                $alone,
                static function (array $match) use ($isBlock): string {
                    $token = self::parse(name: $match[2], said: $match[3], typed: $match[1]);

                    return $token instanceof TextToken && $isBlock($token) ? $match[1] : $match[0];
                },
                $text,
            );
        }

        $emptied = false;
        $drawn = [];
        $text = (string) preg_replace_callback(
            $pattern,
            static function (array $match) use ($draw, &$emptied, &$drawn): string {
                $token = self::parse(name: $match[1], said: $match[2], typed: $match[0]);
                $html = $token instanceof TextToken ? (string) $draw($token) : '';

                if (trim($html) === '') {
                    $emptied = true;

                    return self::EMPTIED;
                }

                $mark = self::DRAWN . \count($drawn) . self::DRAWN;
                $drawn[$mark] = $html;

                return $mark;
            },
            $text,
        );

        return strtr($emptied ? self::dropEmptiedLines(text: $text) : $text, $drawn);
    }

    /**
     * The text with these variables taken out, and the lines they leave empty: what a text shows where its variables
     * are not drawn (a list, a search result, a text of no product).
     *
     * @param string $text The text.
     * @param list<string> $names The variables.
     *
     * @since  2.3.0
     */
    public static function strip(string $text, array $names = self::NAMES): string
    {
        return self::replace(text: $text, names: $names, draw: static fn (TextToken $token): string => '');
    }

    /**
     * The tokens of a text that look like one of the variables and are not recognised, each once, in the order they
     * stand: a variable whose options cannot be read, and a word in braces that is a variable's name misspelt or an
     * old name of one ({alfafield 3}, {afeild 3}). Joomla's own tokens and the shop's own words in braces are not
     * among them.
     *
     * @param string $text The text, HTML.
     *
     * @return list<array{typed: string, reason: string}> The token as typed and why, a language key.
     *
     * @since  2.3.0
     */
    public static function unrecognised(string $text): array
    {
        if (preg_match_all('/\{([a-z][a-z_-]*)([^{}]*)\}/i', $text, $matches, PREG_SET_ORDER) === 0) {
            return [];
        }

        $found = [];

        foreach ($matches as [$typed, $name, $said]) {
            $lower = strtolower($name);

            if (\in_array($lower, self::NAMES, true)) {
                $token = self::parse(name: $lower, said: $said, typed: $typed);

                if (\is_string($token)) {
                    $found[$typed] ??= ['typed' => self::plain($typed), 'reason' => $token];
                }

                continue;
            }

            if (self::looksLikeOurs(name: $lower)) {
                $found[$typed] ??= ['typed' => self::plain($typed), 'reason' => self::NOT_A_VARIABLE];
            }
        }

        return array_values($found);
    }

    /**
     * What the shop is told of the variables of a text that are not recognised ({@see self::unrecognised()}), one line
     * each in the administrator's language: the token as typed and why the page prints nothing for it, or prints it as
     * typed. {afeild 3} is told it may mean {afield 3}; {alfafield yliko} that the variables start with a now.
     *
     * @param string $text The text, HTML.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function notices(string $text): array
    {
        $out = [];

        foreach (self::unrecognised(text: $text) as ['typed' => $typed, 'reason' => $reason]) {
            if ($reason !== self::NOT_A_VARIABLE) {
                $out[] = Text::sprintf($reason, $typed);

                continue;
            }

            $name = preg_match('/^\{([a-z][a-z_-]*)(.*)\}$/is', $typed, $parts) === 1 ? strtolower($parts[1]) : '';
            $meant = self::meant(name: $name);

            if (str_starts_with($name, 'alfa')) {
                $out[] = Text::sprintf('COM_ALFA_TOKEN_NOT_A_VARIABLE_OLD', $typed, '{' . ($meant !== '' ? $meant : self::FIELD) . '}');
            } elseif ($meant !== '' && $meant !== $name) {
                $out[] = Text::sprintf(self::NOT_A_VARIABLE, $typed, '{' . $meant . ($parts[2] ?? '') . '}');
            } else {
                $out[] = Text::sprintf(self::UNREADABLE, $typed);
            }
        }

        return $out;
    }

    /**
     * The one variable a text is made of, with nothing around it that shows ({ashipping} alone in its paragraph): what
     * names a section left without a title. Null for a text of words, of two variables or of none, and for a variable
     * that is not recognised.
     *
     * @param string $text The text, HTML.
     *
     * @since  2.3.0
     */
    public static function single(string $text): ?TextToken
    {
        if (!self::has($text, self::NAMES) || preg_match_all(self::pattern(names: self::NAMES), $text, $matches, PREG_SET_ORDER) !== 1) {
            return null;
        }

        [$typed, $name, $said] = $matches[0];

        if (self::shows(html: str_replace($typed, '', $text))) {
            return null;
        }

        $token = self::parse(name: $name, said: $said, typed: $typed);

        return $token instanceof TextToken ? $token : null;
    }

    /**
     * Whether a text holds the whole block of one kind of methods, {apayment} or {ashipping} with no method's number and
     * no show=: a section that shows it takes it out of the buy box. {ashipping show=label} or {ashipping 2} leaves the
     * block in the buy box.
     *
     * @param string $text The text, HTML.
     * @param string $name {@see self::PAYMENT} or {@see self::SHIPPING}.
     *
     * @since  2.3.0
     */
    public static function holdsBlock(string $text, string $name): bool
    {
        if (!\in_array($name, [self::PAYMENT, self::SHIPPING], true)) {
            return false;
        }

        foreach (self::of(text: $text, names: [$name]) as $token) {
            if ($token->id === 0 && $token->show() === '') {
                return true;
            }
        }

        return false;
    }

    /**
     * The variables of these names a text holds that are recognised, in the order they stand; one not recognised is
     * left out ({@see self::notices()} tells it).
     *
     * @param string $text The text, HTML.
     * @param list<string> $names The variables' names.
     *
     * @return list<TextToken>
     *
     * @since  2.3.0
     */
    public static function of(string $text, array $names): array
    {
        if (!self::has($text, $names)) {
            return [];
        }

        preg_match_all(self::pattern(names: $names), $text, $matches, PREG_SET_ORDER);
        $tokens = [];

        foreach ($matches as [$typed, $name, $said]) {
            $token = self::parse(name: $name, said: $said, typed: $typed);

            if ($token instanceof TextToken) {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    /**
     * The name of ours a misspelt or old name stands for, '' when none: the one nearest to it.
     *
     * @param string $name The name as typed.
     *
     * @since  2.3.0
     */
    public static function meant(string $name): string
    {
        $name = strtolower($name);

        if (str_starts_with($name, 'alfa')) {
            $name = 'a' . substr($name, 4);
        }

        $best = '';
        $distance = PHP_INT_MAX;

        foreach (self::NAMES as $candidate) {
            $d = levenshtein($name, $candidate);

            if ($d < $distance) {
                $best = $candidate;
                $distance = $d;
            }
        }

        return $distance <= 2 ? $best : '';
    }

    /**
     * Whether a word in braces is meant as one of our variables: an old name (alfafield, alfaitem ...), or a name near
     * one of ours, and not one of Joomla's own tokens.
     *
     * @param string $name The word, lower case.
     *
     * @since  2.3.0
     */
    private static function looksLikeOurs(string $name): bool
    {
        if (\in_array($name, self::JOOMLA_TOKENS, true) || \strlen($name) < 4) {
            return false;
        }

        return str_starts_with($name, 'alfa') || self::meant(name: $name) !== '';
    }

    /**
     * What a token says as plain words: the markup an editor put inside the braces taken out, entities read, a
     * non-breaking space a space, and the spaces around it trimmed at the end only, so a leading space still tells
     * the name's end.
     *
     * @param string $said What the token holds.
     *
     * @since  2.3.0
     */
    private static function plain(string $said): string
    {
        return rtrim(str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags($said), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /**
     * The words of what a token says, in their order: [option, value] for name=value, ['', word] for a word of its
     * own; null when something in it cannot be read.
     *
     * @param string $said What the token holds, plain.
     *
     * @return list<array{0: string, 1: string}>|null
     *
     * @since  2.3.0
     */
    private static function words(string $said): ?array
    {
        $said = trim($said);

        if ($said === '') {
            return [];
        }

        $words = [];
        $offset = 0;
        $length = \strlen($said);
        $word = '/\G\s*(?:([a-z][a-z0-9_]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=]+))|([^\s"\'=]+))/iu';

        while ($offset < $length) {
            if (preg_match($word, $said, $match, 0, $offset) !== 1) {
                return null;
            }

            $offset += \strlen($match[0]);

            if (($match[1] ?? '') !== '') {
                $value = ($match[2] ?? '') !== '' ? $match[2] : (($match[3] ?? '') !== '' ? $match[3] : ($match[4] ?? ''));
                $words[] = [strtolower($match[1]), trim($value)];
            } else {
                $words[] = ['', (string) ($match[5] ?? '')];
            }
        }

        return $words;
    }

    /**
     * Why a category or a manufacturer variable is refused by the way it is shown, null when it is not
     * ({@see self::SHOWS}): an option that way does not take, a list where it takes one number, all where it takes a
     * number, a count= it does not take.
     *
     * {acategory 31 image=1 count=1}, {acategory 30,40 show=children}, {acategory 31 show=products count=4 field5=12},
     * {acategory all show=products on_sale=1}, {amanufacturer 3,5 logo=0} and {amanufacturer 3 show=products count=4}
     * are taken; {acategory 31 order=price} (an order without show=products), {acategory 31 manufacturer=3} (a filter
     * without it), {acategory 31,32 show=path} (a list), {acategory all} (all without show=products),
     * {acategory 31 count=4} (a card's count= is 0 or 1), {amanufacturer 3,5 show=products} (a list) and
     * {amanufacturer 3 show=products manufacturer=5} (a filter it does not take) are refused.
     *
     * @param array<string, array{options: list<string>, count: string, list: bool, all: bool, fields: bool}> $shows
     *        The variable's ways of being shown, by show= ('' for none).
     * @param array<string, int|string> $options Its options, each accepted by its option.
     * @param list<int> $ids The numbers it names.
     * @param bool $all Whether it names the whole shop (all) in place of a number.
     *
     * @since  2.3.0
     */
    private static function showRefusal(array $shows, array $options, array $ids, bool $all): ?string
    {
        $shown = $shows[(string) ($options['show'] ?? '')];

        foreach (array_keys($options) as $option) {
            $taken = $option === 'show' || \in_array($option, $shown['options'], true)
                || ($shown['fields'] && preg_match(self::FIELD_FILTER, $option) === 1);

            if (!$taken) {
                return self::UNKNOWN_OPTION;
            }
        }

        if ((\count($ids) > 1 && !$shown['list']) || ($all && !$shown['all'])) {
            return self::BAD_VALUE;
        }

        if (isset($options['count'])) {
            $count = (int) $options['count'];

            if ($shown['count'] === 'id' ? $count < 1 : $count > 1) {
                return self::BAD_VALUE;
            }
        }

        return null;
    }

    /**
     * An option's value as the variable keeps it, or null when the option does not take it.
     *
     * @param string|list<string> $accepts What the option takes: id, number, ids, price, parts, text, order, or a list of
     *                                     words.
     * @param string $value The value as written.
     *
     * @since  2.3.0
     */
    private static function accepted(string|array $accepts, string $value): int|string|null
    {
        if (\is_array($accepts)) {
            $value = strtolower($value);

            return \in_array($value, $accepts, true) ? $value : null;
        }

        return match ($accepts) {
            'id' => preg_match('/^\d+$/', $value) === 1 && (int) $value > 0 ? (int) $value : null,
            'number' => preg_match('/^\d+$/', $value) === 1 ? (int) $value : null,
            'ids' => self::idList(value: $value),
            'parts' => self::partList(value: $value),
            'price' => preg_match('/^\d+(?:\.\d+)?$/', $value) === 1 ? $value : null,
            'order' => isset(self::ORDERS[strtolower($value)]) ? strtolower($value) : null,
            default => $value !== '' ? $value : null,
        };
    }

    /**
     * Whole numbers over 0 joined by commas, as one list: each once, in the order written ("3,7,3" is "3,7"); null when
     * a part is not one.
     *
     * @param string $value The value as written.
     *
     * @since  2.3.0
     */
    private static function idList(string $value): ?string
    {
        $numbers = explode(',', $value);

        foreach ($numbers as $number) {
            if (preg_match('/^\d+$/', $number) !== 1 || (int) $number <= 0) {
                return null;
            }
        }

        return implode(',', array_values(array_unique(array_map('intval', $numbers))));
    }

    /**
     * A product's parts joined by commas, as one list: each a word of {@see self::PARTS} in any letter case, kept in the
     * order written, each once ("name,image,NAME" is "name,image"), spaces around a comma read through in quotes
     * (show="image, name"); null when a part is not one of them or is empty.
     *
     * @param string $value The value as written.
     *
     * @since  2.3.0
     */
    private static function partList(string $value): ?string
    {
        $parts = array_map('trim', explode(',', strtolower($value)));

        foreach ($parts as $part) {
            if (!\in_array($part, self::PARTS, true)) {
                return null;
            }
        }

        return implode(',', array_values(array_unique($parts)));
    }

    /**
     * The filters of a category's page a {acategory ... show=products} variable names, as the page's address gives them
     * (filter[...]), for the listing to read as it reads its address: manufacturer=3,7 is filter[manufacturer]=3,7,
     * price_min= and price_max= the price range, on_sale=1, new=1 and featured=1 the switches, field5=12,13 is
     * filter[fields][5]=12,13. A switch at 0 is no filter. {acategory 31 show=products manufacturer=3 on_sale=1 field5=12}
     * gives ['manufacturer' => '3', 'on_sale' => '1', 'fields' => [5 => '12']].
     *
     * @param TextToken $token The variable, recognised.
     *
     * @return array<string, string|array<int, string>> By the address's key, in a fixed order (the keys above, then the
     *         fields by number), so the same filters are the same array.
     *
     * @since  2.3.0
     */
    public static function filters(TextToken $token): array
    {
        $filters = [];
        $fields = [];

        foreach (self::PRODUCT_FILTERS as $filter) {
            $value = (string) $token->option($filter, '');

            if ($value !== '' && !(\in_array($filter, ['on_sale', 'new', 'featured'], true) && $value === '0')) {
                $filters[$filter] = $value;
            }
        }

        foreach ($token->options as $option => $value) {
            if (preg_match(self::FIELD_FILTER, (string) $option, $match) === 1) {
                $fields[(int) $match[1]] = (string) $value;
            }
        }

        if ($fields !== []) {
            ksort($fields);
            $filters['fields'] = $fields;
        }

        return $filters;
    }

    /**
     * The filters a manufacturer's products ({amanufacturer 3 show=products}) are read with: the list of all the
     * products filtered by the manufacturer, first, then the filters the variable names ({@see self::filters()}), as
     * that list's address gives them. {amanufacturer 3 show=products on_sale=1} gives ['manufacturer' => '3',
     * 'on_sale' => '1'], the list at index.php?option=com_alfa&view=items&filter[manufacturer][]=3&filter[on_sale]=1
     * ({@see self::address()} with category 0).
     *
     * @param TextToken $token The manufacturer variable, recognised.
     *
     * @return array<string, string|array<int, string>> By the address's key, the manufacturer first.
     *
     * @since  2.3.0
     */
    public static function manufacturerFilters(TextToken $token): array
    {
        return ['manufacturer' => (string) $token->id] + self::filters(token: $token);
    }

    /**
     * The address of the page a products grid's link opens, not yet routed: the category's page (category 0: the page
     * of all the products) with the filters and the sort its grid was read with, written as the page's own filters write
     * them in its address and as the editor window's Link writes them (editor-window.js, categoryAddress()): a list one
     * key per value, filter[manufacturer][]=3&filter[manufacturer][]=7 and filter[fields][5][]=12, a single value
     * filter[price_max]=50, the sort list[fullordering]=. The page reads it as the grid read them, so the link opens
     * the list the grid shows the start of.
     *
     * Category 31 with ['manufacturer' => '3,7', 'price_max' => '50', 'fields' => [5 => '12']] and the sort by price
     * is index.php?option=com_alfa&view=items&category_id=31&filter[manufacturer][]=3&filter[manufacturer][]=7
     * &filter[price_max]=50&filter[fields][5][]=12&list[fullordering]=pf.final_price%20ASC.
     *
     * @param int $categoryId The category, 0 for the whole shop.
     * @param array<string, string|array<int, string>> $filters The filters, as {@see self::filters()} gives them.
     * @param string $ordering The shop's sort the grid is in ({@see self::ORDERS}), '' for the category's own.
     *
     * @since  2.3.0
     */
    public static function address(int $categoryId, array $filters, string $ordering = ''): string
    {
        $address = 'index.php?option=com_alfa&view=items' . ($categoryId > 0 ? '&category_id=' . $categoryId : '');

        foreach ($filters as $name => $value) {
            if ($name === 'fields') {
                foreach ((array) $value as $fieldId => $values) {
                    $address .= self::addressList(key: 'filter[fields][' . (int) $fieldId . '][]', values: (string) $values);
                }

                continue;
            }

            $address .= \in_array($name, self::LIST_FILTERS, true)
                ? self::addressList(key: 'filter[' . $name . '][]', values: (string) $value)
                : '&filter[' . $name . ']=' . rawurlencode((string) $value);
        }

        return $address . ($ordering !== '' ? '&list[fullordering]=' . rawurlencode($ordering) : '');
    }

    /**
     * A list of values joined by commas as an address writes it: the key once per value, in their order.
     *
     * @param string $key The key, brackets included: filter[manufacturer][].
     * @param string $values The values joined by commas: 3,7.
     *
     * @since  2.3.0
     */
    private static function addressList(string $key, string $values): string
    {
        $out = '';

        foreach (explode(',', $values) as $value) {
            if ($value !== '') {
                $out .= '&' . $key . '=' . rawurlencode($value);
            }
        }

        return $out;
    }

    /**
     * The text without the lines its variables left empty ({@see self::replace()}), the marks taken out.
     *
     * A line is what stands between two line ends: a line break, the start or the end of a block (a paragraph, a list
     * item, a heading, a table cell), or a line end of a plain text. A line that held a variable that printed nothing,
     * and shows nothing now, is taken out with one line break beside it; a paragraph, a list item, a heading or a
     * definition left with no line is taken out whole. A table cell stays, so a table keeps its shape.
     *
     * @param string $text The text, with the marks of the variables that printed nothing.
     *
     * @since  2.3.0
     */
    private static function dropEmptiedLines(string $text): string
    {
        $parts = preg_split('#(<br\s*/?>|</?(?:' . self::BLOCKS . ')\b[^>]*>|\R)#iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $count = \count($parts);

        // Even parts are the lines, odd parts the line ends between them.
        for ($i = 0; $i < $count; $i += 2) {
            if (!str_contains($parts[$i], self::EMPTIED) || self::shows(html: str_replace(self::EMPTIED, '', $parts[$i]))) {
                continue;
            }

            $parts[$i] = self::DROPPED;

            // One line break beside it goes with it: the one after it, else the one before it.
            if ($i + 1 < $count && self::isLineBreak($parts[$i + 1])) {
                $parts[$i + 1] = '';
            } elseif ($i > 0 && self::isLineBreak($parts[$i - 1])) {
                $parts[$i - 1] = '';
            }
        }

        $text = implode('', $parts);

        // A block left with nothing but dropped lines goes whole.
        $text = (string) preg_replace(
            '#<(p|li|h[1-6]|dt|dd|blockquote)\b[^>]*>(?:\s|&nbsp;|\x{00A0}|' . self::DROPPED . ')*</\1>\R?#iu',
            '',
            $text,
        );

        return str_replace([self::EMPTIED, self::DROPPED], '', $text);
    }

    /**
     * Whether a line end is a line break (a br, or a line end of a plain text), not a block's start or end.
     *
     * @param string $part The line end.
     *
     * @since  2.3.0
     */
    private static function isLineBreak(string $part): bool
    {
        return preg_match('#^(<br\s*/?>|\R)$#i', $part) === 1;
    }

    /**
     * Whether a piece of a text shows anything: words, or an element that shows without words (a picture, a video,
     * an embedded frame). An editor's non-breaking spaces and empty inline elements show nothing.
     *
     * @param string $html The piece.
     *
     * @since  2.3.0
     */
    private static function shows(string $html): bool
    {
        if (preg_match('/<(img|picture|video|audio|iframe|object|embed|svg|input|button|select|textarea)\b/i', $html) === 1) {
            return true;
        }

        return trim(str_replace(["\u{00A0}", self::DROPPED], ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) !== '';
    }
}

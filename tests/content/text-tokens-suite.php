<?php

/**
 * THE SHOP'S VARIABLES IN A TEXT: HOW THEY ARE WRITTEN AND READ, AND THE LINES THEY LEAVE EMPTY.
 *
 * TextTokens is the one reader of {afield 3}, {aproduct weight}, {apayment}, {ashipping}, {aitem 2531},
 * {acategory 31} and {amanufacturer 3}: every caller (the storefront's drawing, the save's warning, the editor's buttons) reads a variable
 * through it. Everything is named by its number, never by a key; an option is name=value; when an option is written
 * twice, or a product is named both by its number and by sku=, the first one written counts and the other is ignored.
 * A variable that prints nothing takes its line with it when nothing else of the line shows.
 *
 * What this pins, without a database:
 *
 *   [TT1] ★ ids: {afield 3}, {apayment 2}, {aitem 2531}, {acategory 5} name their number; {afield} and {acategory}
 *         without one, a number of 0, a word or a decimal name nothing; a second number cannot be read; a key
 *         ({afield colour}) is not a number.
 *   [TT2] ★ show=: a field and a product detail take label or value (left out: both), a method label or content (left
 *         out: the block); show=both, show=name and any other value are refused; letter case does not count.
 *   [TT3] ★ precedence: show=value show=label keeps value; {aitem 2531 sku=AB-12} names product 2531 and ignores the
 *         SKU; {aitem sku=AB-12 2531} names the SKU and ignores the number and its variant=.
 *   [TT4] ★ variant= and sku=: {aitem 2531 variant=17} names variant 17 of product 2531; sku= takes a SKU as written,
 *         in quotes with spaces; a variant= without a product's number is ignored with the SKU's precedence.
 *   [TT5] item= on a field and a product detail; count=, order= (the shop's sorts only), featured= and link= on a
 *         category's products; an option a variable does not take is refused.
 *   [TT6] the name ends where the word ends ({afield-3}, {afieldx 3} are not variables); markup an editor put inside the
 *         braces and a non-breaking space are read as plain words.
 *   [TT7] ★ empty lines: a variable that prints nothing takes its paragraph, its list item or its line between line
 *         breaks with it when nothing else of it shows; the shop's own words around it stay; a table cell stays; a
 *         plain text's line goes; a line with a picture stays. ★ What a variable drew is one thing that shows: beside
 *         a variable that printed nothing, a drawing whose first line is only tags stays whole.
 *   [TT8] ★ a block variable alone in its paragraph takes the paragraph's place; one in a sentence does not.
 *   [TT9] ★ the save's warning: an old name ({alfafield 3}), a misspelt one ({afeild 3}) and a variable that cannot be
 *         read are named, each once, with the reason; Joomla's own tokens ({field 3}, {loadmodule x}) and the shop's
 *         own words in braces ({S M}) are not; the name meant is offered, and the line the shop reads names the token
 *         as typed and the one meant ({afeild 3}: did you mean {afield 3}?).
 *   [TT10] ★ one variable alone: {ashipping} alone in its paragraph, spaces around it, is a text of one variable (a
 *         section of it needs no title); words around it, a second variable, or one not recognised are not. ★ The
 *         block: {ashipping} holds the shipping block, {ashipping show=label} and {ashipping 2} do not, nor does
 *         {apayment} the shipping one.
 *   [TT11] ★ a category's ways: {acategory 31,32,33} names its categories in the order written, spaces around the
 *         commas read through and a number written twice counted once; show=children takes a list too
 *         ({acategory 30,40 show=children}), show=products and show=path one category; show= takes children, products
 *         or path in any letter case. The cards and the subcategories take image= and count= as 0 or 1, the products
 *         count= as how many, order=, featured= and link=, the path nothing more. Refused: a list with show=products or
 *         show=path, a 0 or a word in a list, count=4 on a card, count=0 on the products, order= or link= on a card,
 *         image= on the products or the path, show=grid.
 *   [TT12] ★ a category's products and the filters of its page: manufacturer= takes whole numbers over 0 joined by
 *         commas (each once, spaces after the commas read through), price_min= and price_max= an amount (a dot and
 *         decimals allowed), on_sale=, new= and featured= 0 or 1, field<N>= (N a field's number) whole numbers over 0,
 *         one option per field; TextTokens::filters() gives them as the page's address does (filter[manufacturer],
 *         filter[fields][5]), a switch at 0 none. {acategory all show=products} names the whole shop (id 0, detail
 *         all). Refused: a filter without show=products, a bad value (manufacturer=0, manufacturer=3,,7, price_min=-1,
 *         price_min=1,5, on_sale=2, field5=0, field0=, fieldx=), all without show=products or in a list.
 *   [TT13] ★ the address a products grid links to (TextTokens::address()): the category's page, or the page of all
 *         the products, with the variable's filters and sort in the page's own form, each value of a list its own key
 *         (filter[manufacturer][]=3&filter[manufacturer][]=7, filter[fields][5][]=12) and list[fullordering]=, exactly
 *         as the editor window's Link writes the same choices; no filter and no order is the plain page.
 *   [TT14] ★ a product's parts: {aitem 12 show=image,name,sku,price,button} takes the five words of TextTokens::PARTS
 *         in any order and letter case, kept in the order written, each once, spaces inside quotes read through;
 *         TextToken::parts() lists them, [] for a card; with variant= and sku= as a card; link=0 or 1 with show= only.
 *         A word not a part (cart, the window's old word, among them), an empty part or link=2 is a bad value; link=
 *         without show= an unknown option; the save names each.
 *   [TT15] ★ a manufacturer's ways: {amanufacturer 3} and {amanufacturer 9,3,5} name their manufacturers in the order
 *         written, spaces around the commas read through, a number written twice counted once; the cards take logo=
 *         and name= as 0 or 1; show=products takes one manufacturer, count= as how many, order=, link= and the filters
 *         of a category's products but manufacturer=, field<N>= among them, TextTokens::filters() giving them as an
 *         address does. Refused: no number, 0, a word, all, a list with show=products, show=children or show=path,
 *         count= or a filter on the cards, logo= or name= on the products, count=0, manufacturer=, a bad value. The
 *         save names a refused one with its reason; {amanufacturer} is a variable's name, never taken for a misspelt
 *         one, a misspelt one ({amanufacturr 3}) is offered as it, and the names near the others are offered as before.
 *         Its products are read from the list of all the products filtered by it (TextTokens::manufacturerFilters()),
 *         and their link is that list's address with the filters and sort (filter[manufacturer][]=3 first).
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/content/text-tokens-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 4));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Service\Catalog\TextToken;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->createExtensionNamespaceMap();
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted, in words.
 * @param mixed  $got  What the code did.
 * @param mixed  $want What it had to do.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE) . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n";
};

/** A token as the reader reads it: [id, detail, options], or the reason it is refused. */
$read = static function (string $typed): array|string {
    if (preg_match('/^\{([a-z]+)([^{}]*)\}$/i', $typed, $parts) !== 1) {
        return 'not a token';
    }

    $token = TextTokens::parse(name: $parts[1], said: $parts[2], typed: $typed);

    return $token instanceof TextToken ? [$token->id, $token->detail, $token->options] : $token;
};

echo "The shop's variables in a text\n", str_repeat('=', 70), "\n";

echo "\nids\n";
$check('[TT1] ★ {afield 3}, {apayment 2}, {aitem 2531}, {acategory 5} name their number',
    [$read('{afield 3}'), $read('{apayment 2}'), $read('{aitem 2531}'), $read('{acategory 5}'), $read('{apayment}')],
    [[3, '', []], [2, '', []], [2531, '', []], [5, '', []], [0, '', []]]);
$check('[TT1] ★ a field or a category without its number, 0, a word or a decimal names nothing or is refused',
    [$read('{afield}'), $read('{acategory}'), $read('{afield 0}'), $read('{afield colour}'), $read('{aitem 1.5}'), $read('{aitem}')],
    [TextTokens::NAMES_NOTHING, TextTokens::NAMES_NOTHING, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::NAMES_NOTHING]);
$check('[TT1] two numbers cannot be read', $read('{afield 3 4}'), TextTokens::UNREADABLE);
$check('[TT1] {aproduct weight} names the detail, a detail that does not exist names nothing',
    [$read('{aproduct weight}'), $read('{aproduct Dimensions}'), $read('{aproduct colour}'), $read('{aproduct}')],
    [[0, 'weight', []], [0, 'dimensions', []], TextTokens::NAMES_NOTHING, TextTokens::NAMES_NOTHING]);

echo "\nshow=\n";
$check('[TT2] ★ a field and a product detail take show=label or show=value, in any letter case',
    [$read('{afield 3 show=label}'), $read('{afield 3 show=VALUE}'), $read('{aproduct sku show=value}')],
    [[3, '', ['show' => 'label']], [3, '', ['show' => 'value']], [0, 'sku', ['show' => 'value']]]);
$check('[TT2] ★ show=both, show=name and show=content on a field are refused',
    [$read('{afield 3 show=both}'), $read('{afield 3 show=name}'), $read('{afield 3 show=content}')],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT2] ★ a method takes show=label or show=content, and refuses show=value',
    [$read('{apayment show=label}'), $read('{ashipping 1 show=content}'), $read('{apayment show=value}')],
    [[0, '', ['show' => 'label']], [1, '', ['show' => 'content']], TextTokens::BAD_VALUE]);

echo "\nprecedence\n";
$check('[TT3] ★ an option written twice: the first one counts', $read('{afield 3 show=value show=label}'), [3, '', ['show' => 'value']]);
$check('[TT3] ★ a number before sku=: the number counts, the SKU is ignored', $read('{aitem 2531 sku=AB-12}'), [2531, '', []]);
$check('[TT3] ★ sku= before a number: the SKU counts, the number and its variant are ignored',
    [$read('{aitem sku=AB-12 2531}'), $read('{aitem sku=AB-12 2531 variant=17}')],
    [[0, '', ['sku' => 'AB-12']], [0, '', ['sku' => 'AB-12']]]);

echo "\nvariant= and sku=\n";
$check('[TT4] ★ {aitem 2531 variant=17} names variant 17 of product 2531', $read('{aitem 2531 variant=17}'), [2531, '', ['variant' => 17]]);
$check('[TT4] ★ sku= takes the SKU as written, in quotes with spaces, double or single',
    [$read('{aitem sku=PLK-GRY-M}'), $read('{aitem sku="PLK GRY M"}'), $read("{aitem sku='a b'}")],
    [[0, '', ['sku' => 'PLK-GRY-M']], [0, '', ['sku' => 'PLK GRY M']], [0, '', ['sku' => 'a b']]]);
$check('[TT4] a variant of 0, a quote left open and an empty SKU are refused',
    [$read('{aitem 2531 variant=0}'), $read('{aitem sku="AB}'), $read('{aitem sku=""}')],
    [TextTokens::BAD_VALUE, TextTokens::UNREADABLE, TextTokens::BAD_VALUE]);

echo "\nother options\n";
$check('[TT5] item= on a field and a product detail',
    [$read('{afield 3 item=2542}'), $read('{aproduct weight item=12 show=value}')],
    [[3, '', ['item' => 2542]], [0, 'weight', ['item' => 12, 'show' => 'value']]]);
$check('[TT5] a category\'s products take count=, order= of the shop\'s sorts, featured= and link=',
    $read('{acategory 5 show=products count=4 order=Price-Desc featured=1 link=0}'),
    [5, '', ['show' => 'products', 'count' => 4, 'order' => 'price-desc', 'featured' => '1', 'link' => '0']]);
$check('[TT5] an order the shop does not sort by, and an option a variable does not take, are refused',
    [$read('{acategory 5 order=cheap}'), $read('{afield 3 field=3}'), $read('{aitem 12 item=3}'), $read('{apayment 2 item=12}')],
    [TextTokens::BAD_VALUE, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION]);
$check('[TT5] every order word stands for a sort of the shop\'s listing',
    array_values(array_diff(array_values(TextTokens::ORDERS), ['a.ordering ASC', 'a.ordering DESC', 'a.featured DESC', 'name ASC', 'name DESC', 'a.id ASC', 'a.id DESC', 'a.sku ASC', 'a.sku DESC', 'a.stock ASC', 'a.stock DESC', 'pf.final_price ASC', 'pf.final_price DESC', 'pf.discount_amount DESC', 'pf.discount_percent DESC'])),
    []);

echo "\nhow a token is typed\n";
$check('[TT6] the name ends where the word ends', [$read('{afield-3}'), preg_match(TextTokens::pattern(TextTokens::NAMES), '{afieldx 3}')], [TextTokens::NOT_A_VARIABLE, 0]);
$check('[TT6] markup inside the braces and a non-breaking space are plain words',
    [$read('{aitem&nbsp;<span>12</span>}'), $read("{afield\u{00A0}3 <b>show</b>=value}")],
    [[12, '', []], [3, '', ['show' => 'value']]]);

echo "\nlines a variable leaves empty\n";
$draw = static fn (TextToken $token): string => match ($token->id) {
    3 => 'Wool',
    2 => '<div class="block">B</div>',
    5 => "<nav class=\"trail\">\n<a href=\"#\">Parts</a>\n</nav>",
    default => '',
};
$replace = static fn (string $text): string => TextTokens::replace(
    text: $text,
    names: TextTokens::NAMES,
    draw: $draw,
    isBlock: static fn (TextToken $token): bool => $token->name === TextTokens::PAYMENT,
);
$check('[TT7] ★ a paragraph left empty goes, the others stay',
    $replace("<p>Intro</p>\n<p>{afield 3}</p>\n<p>{afield 9}</p>\n<p>Washing.</p>"),
    "<p>Intro</p>\n<p>Wool</p>\n<p>Washing.</p>");
$check('[TT7] ★ a line between line breaks left empty goes with one line break; the shop\'s own words stay',
    $replace('<p>{afield 3}<br>{afield 9}<br />Fit: {afield 8}</p>'),
    '<p>Wool<br>Fit: </p>');
$check('[TT7] ★ a paragraph whose every line went goes whole',
    $replace('<p>{afield 9}<br>{afield 8}</p><p>Keep</p>'),
    '<p>Keep</p>');
$check('[TT7] a list item and a heading left empty go; a table cell stays',
    [$replace('<ul><li>{afield 3}</li><li><strong>{afield 9}</strong></li></ul>'), $replace('<h3>{afield 9}</h3><p>x</p>'), $replace('<table><tr><td>{afield 9}</td><td>x</td></tr></table>')],
    ['<ul><li>Wool</li></ul>', '<p>x</p>', '<table><tr><td></td><td>x</td></tr></table>']);
$check('[TT7] a plain text\'s line goes; a line with a picture stays; Greek letters are kept whole',
    [$replace("Line one\n{afield 9}\nΤρίτη γραμμή…"), $replace('<p><img src="a.png" alt="">{afield 9}</p>')],
    ["Line one\nΤρίτη γραμμή…", '<p><img src="a.png" alt=""></p>']);
$check('[TT7] ★ a drawing beside a variable that printed nothing stays whole, its first line of tags included',
    [$replace('<p>{afield 9}{afield 5}</p>'), $replace("{afield 9}{afield 5}\n{afield 8}\nEnd")],
    ["<p><nav class=\"trail\">\n<a href=\"#\">Parts</a>\n</nav></p>", "<nav class=\"trail\">\n<a href=\"#\">Parts</a>\n</nav>\nEnd"]);
$check('[TT7] a variable that is not recognised prints nothing and takes its line',
    $replace('<p>{afield 3 show=both}</p><p>{acategory 5 order=cheap}</p><p>Stays</p>'),
    '<p>Stays</p>');

echo "\nblocks\n";
$check('[TT8] ★ a block alone in its paragraph takes the paragraph\'s place; an empty one takes it with it',
    $replace('<p>{apayment 2}</p><p>&nbsp;{apayment 7}&nbsp;</p><p>End</p>'),
    '<div class="block">B</div><p>End</p>');
$check('[TT8] ★ a block inside a sentence stays where it stands', $replace('<p>Pay: {apayment 2}</p>'), '<p>Pay: <div class="block">B</div></p>');

echo "\nthe save's warning\n";
$found = TextTokens::unrecognised('<p>{alfafield 3} {afeild 3} {field 3} {loadmodule x} {S M} {afield 3 shw=x} {aitem} {alfafield 3} {afield 3}</p>');
$check('[TT9] ★ old names, misspelt names and unreadable variables are named once each, with the reason',
    $found,
    [
        ['typed' => '{alfafield 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
        ['typed' => '{afeild 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
        ['typed' => '{afield 3 shw=x}', 'reason' => TextTokens::UNKNOWN_OPTION],
        ['typed' => '{aitem}', 'reason' => TextTokens::NAMES_NOTHING],
    ]);
$check('[TT9] the name meant is offered', [TextTokens::meant('alfafield'), TextTokens::meant('afeild'), TextTokens::meant('alfacategory'), TextTokens::meant('banner')], ['afield', 'afield', 'acategory', '']);
$told = TextTokens::notices('<p>{afeild 3 show=value} {alfafield 3} {afield 3 shw=x} {afield 3}</p>');
$check('[TT9] ★ the line the shop reads names the token as typed and the one meant, one line each',
    [
        \count($told),
        str_contains($told[0] ?? '', '{afeild 3 show=value}') && str_contains($told[0] ?? '', '{afield 3 show=value}'),
        str_contains($told[1] ?? '', '{alfafield 3}') && str_contains($told[1] ?? '', '{afield}'),
        str_contains($told[2] ?? '', '{afield 3 shw=x}'),
    ],
    [3, true, true, true]);

echo "\none variable alone\n";
$single = static function (string $text): ?array {
    $token = TextTokens::single($text);

    return $token === null ? null : [$token->name, $token->id];
};
$check('[TT10] ★ a text of one variable alone, spaces and an empty paragraph around it, names it',
    [$single('<p>{ashipping}</p>'), $single("<p>&nbsp;{afield 3}\u{00A0}</p>\n<p></p>"), $single('{aproduct weight}')],
    [['ashipping', 0], ['afield', 3], ['aproduct', 0]]);
$check('[TT10] ★ words around it, a second variable, one not recognised or none: not a text of one variable',
    [$single('<p>Ships with {ashipping}</p>'), $single('<p>{afield 3}</p><p>{afield 4}</p>'), $single('<p>{afeild 3}</p>'), $single('<p>{afield 3 show=both}</p>'), $single('<p>Words</p>')],
    [null, null, null, null, null]);
$check('[TT10] ★ {ashipping} holds the shipping block; show=label, a method\'s number or {apayment} do not',
    [
        TextTokens::holdsBlock('<p>We ship:</p><p>{ashipping}</p>', TextTokens::SHIPPING),
        TextTokens::holdsBlock('<p>{ashipping show=label}</p>', TextTokens::SHIPPING),
        TextTokens::holdsBlock('<p>{ashipping 2}</p>', TextTokens::SHIPPING),
        TextTokens::holdsBlock('<p>{apayment}</p>', TextTokens::SHIPPING),
        TextTokens::holdsBlock('<p>{apayment}</p>', TextTokens::PAYMENT),
        TextTokens::holdsBlock('<p>{afield 3}</p>', TextTokens::FIELD),
    ],
    [true, false, false, false, true, false]);

echo "\na category's ways\n";
/** The categories a category variable names, in order, or the reason it is refused. */
$ids = static function (string $typed): array|string {
    preg_match('/^\{([a-z]+)([^{}]*)\}$/i', $typed, $parts);
    $token = TextTokens::parse(name: $parts[1], said: $parts[2], typed: $typed);

    return $token instanceof TextToken ? $token->ids : $token;
};
$check('[TT11] ★ a list names its categories in the order written; spaces around the commas are read through; a number written twice counts once',
    [$ids('{acategory 31}'), $ids('{acategory 33,31,32}'), $ids('{acategory 31, 32 ,33}'), $ids('{acategory 31,32,31}'), $read('{acategory 31,32}')[0]],
    [[31], [33, 31, 32], [31, 32, 33], [31, 32], 31]);
$check('[TT11] ★ show=children takes a list too: the subcategories of 30, then those of 40',
    [$ids('{acategory 30,40 show=children}'), $read('{acategory 30,40,30 show=children}')],
    [[30, 40], [30, '', ['show' => 'children']]]);
$check('[TT11] ★ show= takes children, products or path, in any letter case; any other value is refused',
    [$read('{acategory 30 show=Children}'), $read('{acategory 31 show=PRODUCTS}'), $read('{acategory 31 show=path}'), $read('{acategory 31 show=grid}'), $read('{acategory 31 show=card}')],
    [[30, '', ['show' => 'children']], [31, '', ['show' => 'products']], [31, '', ['show' => 'path']], TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT11] ★ the cards and the subcategories take image= and count= as 0 or 1',
    [$read('{acategory 31,32 image=1 count=1}'), $read('{acategory 30 show=children image=1 count=0}')],
    [[31, '', ['image' => '1', 'count' => 1]], [30, '', ['show' => 'children', 'image' => '1', 'count' => 0]]]);
$check('[TT11] ★ a list with show=products or show=path is refused, as a 0 or a word in a list is',
    [$read('{acategory 31,32 show=products}'), $read('{acategory 31,32 show=path}'), $read('{acategory 31,0}'), $read('{acategory 31,x}'), $read('{acategory ,31}')],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT11] ★ a count a way does not take is refused: count=4 on a card or the subcategories, count=0 on the products',
    [$read('{acategory 31 count=4}'), $read('{acategory 30 show=children count=2}'), $read('{acategory 31 show=products count=0}')],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT11] ★ an option a way does not take is refused: order= or link= on a card, image= on the products, anything on the path',
    [$read('{acategory 31 order=price}'), $read('{acategory 31 link=0}'), $read('{acategory 31 show=products image=1}'), $read('{acategory 31 show=path image=1}'), $read('{acategory 31 show=path count=1}')],
    [TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION]);
$check('[TT11] a list is for the category only: {afield 3,4} and {aitem 12,13} are refused',
    [$read('{afield 3,4}'), $read('{aitem 12,13}')],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT11] the save names a refused category variable with its reason',
    TextTokens::unrecognised('<p>{acategory 31 order=price} {acategory 31,32 show=path} {acategory 31,32}</p>'),
    [['typed' => '{acategory 31 order=price}', 'reason' => TextTokens::UNKNOWN_OPTION], ['typed' => '{acategory 31,32 show=path}', 'reason' => TextTokens::BAD_VALUE]]);

echo "\na category's products and the filters of its page\n";
/** The filters of a recognised category variable as the page's address gives them, or the reason it is refused. */
$filters = static function (string $typed): array|string {
    preg_match('/^\{([a-z]+)([^{}]*)\}$/i', $typed, $parts);
    $token = TextTokens::parse(name: $parts[1], said: $parts[2], typed: $typed);

    return $token instanceof TextToken ? TextTokens::filters(token: $token) : $token;
};
$check('[TT12] ★ each filter alone, as the page\'s address gives it',
    [
        $filters('{acategory 31 show=products manufacturer=3,7}'),
        $filters('{acategory 31 show=products price_min=10}'),
        $filters('{acategory 31 show=products price_max=49.90}'),
        $filters('{acategory 31 show=products on_sale=1}'),
        $filters('{acategory 31 show=products new=1}'),
        $filters('{acategory 31 show=products featured=1}'),
        $filters('{acategory 31 show=products field5=12,13}'),
    ],
    [['manufacturer' => '3,7'], ['price_min' => '10'], ['price_max' => '49.90'], ['on_sale' => '1'], ['new' => '1'], ['featured' => '1'], ['fields' => [5 => '12,13']]]);
$check('[TT12] ★ together, in one order whatever the order written; several fields one option each, by their numbers',
    [
        $filters('{acategory 31 show=products field8=40 count=4 on_sale=1 field5=12 manufacturer=3 price_min=10 price_max=50 new=1 featured=1 order=price link=0}'),
        $filters('{acategory 31 show=products manufacturer=3 field8=40 price_max=50 field5=12 featured=1 new=1 price_min=10 on_sale=1}'),
    ],
    array_fill(0, 2, ['manufacturer' => '3', 'price_min' => '10', 'price_max' => '50', 'on_sale' => '1', 'new' => '1', 'featured' => '1', 'fields' => [5 => '12', 8 => '40']]));
$check('[TT12] a list is read through its spaces and holds each number once; a switch at 0 is no filter; the first one written counts',
    [
        $filters('{acategory 31 show=products manufacturer=3, 7,3}'),
        $filters('{acategory 31 show=products on_sale=0 new=0 featured=0}'),
        $filters('{acategory 31 show=products field5=12 field5=13 Field5=14}'),
        $filters('{acategory 31 show=products}'),
    ],
    [['manufacturer' => '3,7'], [], ['fields' => [5 => '12']], []]);
$check('[TT12] ★ a bad value is refused',
    [
        $read('{acategory 31 show=products manufacturer=0}'),
        $read('{acategory 31 show=products manufacturer=3,,7}'),
        $read('{acategory 31 show=products manufacturer=x}'),
        $read('{acategory 31 show=products price_min=-1}'),
        $read('{acategory 31 show=products price_min=1,5}'),
        $read('{acategory 31 show=products price_max=ten}'),
        $read('{acategory 31 show=products on_sale=2}'),
        $read('{acategory 31 show=products new=yes}'),
        $read('{acategory 31 show=products field5=0}'),
        $read('{acategory 31 show=products field5=a}'),
    ],
    array_fill(0, 10, TextTokens::BAD_VALUE));
$check('[TT12] ★ a filter is the products\' only: on a card, the subcategories or the path it is refused, as a field\'s filter of no field is',
    [
        $read('{acategory 31 manufacturer=3}'),
        $read('{acategory 30 show=children on_sale=1}'),
        $read('{acategory 31 show=path field5=12}'),
        $read('{acategory 31 show=products field0=12}'),
        $read('{acategory 31 show=products fieldx=12}'),
        $read('{acategory 31 show=products field=12}'),
        $read('{aitem 12 field5=12}'),
    ],
    array_fill(0, 7, TextTokens::UNKNOWN_OPTION));
$check('[TT12] ★ {acategory all show=products} names the whole shop, in any letter case, with every option the products take',
    [
        $read('{acategory all show=products}'),
        $read('{acategory ALL show=products manufacturer=3 on_sale=1 count=8}'),
        $ids('{acategory all show=products}'),
        $filters('{acategory all show=products manufacturer=3 on_sale=1 count=8}'),
    ],
    [[0, 'all', ['show' => 'products']], [0, 'all', ['show' => 'products', 'manufacturer' => '3', 'on_sale' => '1', 'count' => 8]], [], ['manufacturer' => '3', 'on_sale' => '1']]);
$check('[TT12] ★ all with anything but show=products is refused, and so is all in a list or a list of all',
    [
        $read('{acategory all}'),
        $read('{acategory all show=children}'),
        $read('{acategory all show=path}'),
        $read('{acategory all image=1}'),
        $read('{acategory all,31 show=products}'),
        $read('{acategory 31,all}'),
        $read('{acategory every show=products}'),
    ],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT12] the save names a refused filter with its reason',
    TextTokens::unrecognised('<p>{acategory 31 on_sale=1} {acategory 31 show=products price_min=-1} {acategory all} {acategory all show=products}</p>'),
    [
        ['typed' => '{acategory 31 on_sale=1}', 'reason' => TextTokens::UNKNOWN_OPTION],
        ['typed' => '{acategory 31 show=products price_min=-1}', 'reason' => TextTokens::BAD_VALUE],
        ['typed' => '{acategory all}', 'reason' => TextTokens::BAD_VALUE],
    ]);

echo "\nthe address a products grid links to\n";
/** The address of a recognised {acategory ... show=products} variable's page, as its grid's link writes it before routing. */
$address = static function (string $typed): string {
    preg_match('/^\{([a-z]+)([^{}]*)\}$/i', $typed, $parts);
    $token = TextTokens::parse(name: $parts[1], said: $parts[2], typed: $typed);
    $order = (string) $token->option('order', '');

    return TextTokens::address(categoryId: $token->id, filters: TextTokens::filters(token: $token), ordering: $order !== '' ? TextTokens::ORDERS[$order] : '');
};
$check('[TT13] ★ every filter and the sort, in the page\'s own form, exactly as the editor window\'s Link writes them (editor-window-output [EW5])',
    $address('{acategory 31 show=products manufacturer=3,7 price_min=10 price_max=50 on_sale=1 new=1 featured=1 field5=12,13 count=4 order=price}'),
    'index.php?option=com_alfa&view=items&category_id=31&filter[manufacturer][]=3&filter[manufacturer][]=7&filter[price_min]=10'
    . '&filter[price_max]=50&filter[on_sale]=1&filter[new]=1&filter[featured]=1&filter[fields][5][]=12&filter[fields][5][]=13'
    . '&list[fullordering]=pf.final_price%20ASC');
$check('[TT13] ★ all the products filtered; no filter and no order: the plain page; a switch at 0, count= and link= add nothing',
    [
        $address('{acategory all show=products on_sale=1 count=8}'),
        $address('{acategory 31 show=products}'),
        $address('{acategory 31 show=products count=4 on_sale=0 link=0}'),
        $address('{acategory all show=products}'),
    ],
    [
        'index.php?option=com_alfa&view=items&filter[on_sale]=1',
        'index.php?option=com_alfa&view=items&category_id=31',
        'index.php?option=com_alfa&view=items&category_id=31',
        'index.php?option=com_alfa&view=items',
    ]);
$check('[TT13] several fields by their numbers, each value its own key; the order\'s space written %20',
    $address('{acategory 31 show=products field8=40 field5=12 order=name-desc}'),
    'index.php?option=com_alfa&view=items&category_id=31&filter[fields][5][]=12&filter[fields][8][]=40&list[fullordering]=name%20DESC');

echo "\na product's parts\n";
/** A recognised token's id, variant, parts and link=, or the reason it is refused. */
$parts = static function (string $typed): array|string {
    preg_match('/^\{([a-z]+)([^{}]*)\}$/i', $typed, $said);
    $token = TextTokens::parse(name: $said[1], said: $said[2], typed: $typed);

    return $token instanceof TextToken ? [$token->id, (int) $token->option('variant', 0), $token->parts(), (string) $token->option('link', '')] : $token;
};
$check('[TT14] ★ the five parts, in the order written, whatever their letter case, each once; spaces inside quotes read through',
    [
        $parts('{aitem 12 show=image,name,sku,price,button}'),
        $parts('{aitem 12 show=Price,NAME,image}'),
        $parts('{aitem 12 show=name,image,name}'),
        $parts('{aitem 12 show="image, name"}'),
    ],
    [
        [12, 0, ['image', 'name', 'sku', 'price', 'button'], ''],
        [12, 0, ['price', 'name', 'image'], ''],
        [12, 0, ['name', 'image'], ''],
        [12, 0, ['image', 'name'], ''],
    ]);
$check('[TT14] ★ with variant=, by a SKU, and link=0 or 1; a card has no parts',
    [
        $parts('{aitem 12 show=price variant=17}'),
        $parts('{aitem sku=AB-1 show=sku}'),
        $parts('{aitem 12 show=name link=0}'),
        $parts('{aitem 12 show=name link=1}'),
        $parts('{aitem 12}'),
        $parts('{aitem 12 variant=17}'),
    ],
    [
        [12, 17, ['price'], ''],
        [0, 0, ['sku'], ''],
        [12, 0, ['name'], '0'],
        [12, 0, ['name'], '1'],
        [12, 0, [], ''],
        [12, 17, [], ''],
    ]);
$check('[TT14] ★ a word not a part is refused, the window\'s old word cart among them; an empty part; link=2',
    [
        $parts('{aitem 12 show=cart}'),
        $parts('{aitem 12 show=name,cart}'),
        $parts('{aitem 12 show=image,,name}'),
        $parts('{aitem 12 show=""}'),
        $parts('{aitem 12 show=picture}'),
        $parts('{aitem 12 show=name link=2}'),
    ],
    array_fill(0, 6, TextTokens::BAD_VALUE));
$check('[TT14] link= says whether the parts link: without show= it is an unknown option',
    [$parts('{aitem 12 link=0}'), $parts('{aitem sku=AB-1 link=1}')],
    [TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION]);
$check('[TT14] the save names a refused part with its reason',
    TextTokens::unrecognised('<p>{aitem 12 show=cart} {aitem 12 link=0} {aitem 12 show=name,button link=0}</p>'),
    [
        ['typed' => '{aitem 12 show=cart}', 'reason' => TextTokens::BAD_VALUE],
        ['typed' => '{aitem 12 link=0}', 'reason' => TextTokens::UNKNOWN_OPTION],
    ]);

echo "\na manufacturer's ways\n";
$check('[TT15] ★ {amanufacturer 3} names manufacturer 3; a list names its manufacturers in the order written, spaces around the commas read through, a number written twice once',
    [$read('{amanufacturer 3}'), $ids('{amanufacturer 9,3,5}'), $ids('{amanufacturer 9, 3 ,5}'), $ids('{amanufacturer 3,5,3}'), $read('{AManufacturer 3,5}')[0]],
    [[3, '', []], [9, 3, 5], [9, 3, 5], [3, 5], 3]);
$check('[TT15] ★ the cards take logo= and name= as 0 or 1, in any order',
    [$read('{amanufacturer 3,5 logo=0}'), $read('{amanufacturer 3 name=0 logo=1}'), $read('{amanufacturer 3 logo=2}'), $read('{amanufacturer 3 name=no}')],
    [[3, '', ['logo' => '0']], [3, '', ['name' => '0', 'logo' => '1']], TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT15] ★ show=products takes count= as how many, order=, link= and the filters, field<N>= among them',
    [
        $read('{amanufacturer 3 show=Products count=4 order=Price link=0}'),
        $filters('{amanufacturer 3 show=products field8=40 price_max=50 on_sale=1 price_min=10 new=1 featured=1 field5=12,13}'),
        $filters('{amanufacturer 3 show=products on_sale=0}'),
    ],
    [
        [3, '', ['show' => 'products', 'count' => 4, 'order' => 'price', 'link' => '0']],
        ['price_min' => '10', 'price_max' => '50', 'on_sale' => '1', 'new' => '1', 'featured' => '1', 'fields' => [5 => '12,13', 8 => '40']],
        [],
    ]);
$check('[TT15] ★ no number names nothing; 0, a word, all or a decimal is refused',
    [$read('{amanufacturer}'), $read('{amanufacturer show=products}'), $read('{amanufacturer 0}'), $read('{amanufacturer brembo}'), $read('{amanufacturer all show=products}'), $read('{amanufacturer 1.5}'), $read('{amanufacturer 3,0}')],
    [TextTokens::NAMES_NOTHING, TextTokens::NAMES_NOTHING, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT15] ★ a list with show=products, a show it does not take, count=0, a bad filter value are refused',
    [$read('{amanufacturer 3,5 show=products}'), $read('{amanufacturer 3 show=children}'), $read('{amanufacturer 3 show=path}'), $read('{amanufacturer 3 show=products count=0}'), $read('{amanufacturer 3 show=products price_min=-1}'), $read('{amanufacturer 3 show=products field5=0}')],
    array_fill(0, 6, TextTokens::BAD_VALUE));
$check('[TT15] ★ an option a way does not take is refused: count=, order=, link= or a filter on the cards, logo= or name= on the products, manufacturer= anywhere',
    [
        $read('{amanufacturer 3 count=1}'),
        $read('{amanufacturer 3 order=price}'),
        $read('{amanufacturer 3 link=0}'),
        $read('{amanufacturer 3 on_sale=1}'),
        $read('{amanufacturer 3 field5=12}'),
        $read('{amanufacturer 3 show=products logo=0}'),
        $read('{amanufacturer 3 show=products name=0}'),
        $read('{amanufacturer 3 show=products manufacturer=5}'),
        $read('{amanufacturer 3 image=1}'),
        $read('{amanufacturer 3 item=12}'),
    ],
    array_fill(0, 10, TextTokens::UNKNOWN_OPTION));
$check('[TT15] ★ the save names a refused manufacturer variable with its reason; a recognised one is not named',
    TextTokens::unrecognised('<p>{amanufacturer 3} {amanufacturer 3 show=products count=4 on_sale=1} {amanufacturer 3,5 show=products} {amanufacturer 3 on_sale=1} {amanufacturer}</p>'),
    [
        ['typed' => '{amanufacturer 3,5 show=products}', 'reason' => TextTokens::BAD_VALUE],
        ['typed' => '{amanufacturer 3 on_sale=1}', 'reason' => TextTokens::UNKNOWN_OPTION],
        ['typed' => '{amanufacturer}', 'reason' => TextTokens::NAMES_NOTHING],
    ]);
$check('[TT15] ★ amanufacturer is a variable\'s name, never a misspelt one; a misspelt or an old one is offered as it; the names near the others are offered as before',
    [
        TextTokens::meant('amanufacturer'),
        TextTokens::meant('amanufacturr'),
        TextTokens::meant('alfamanufacturer'),
        TextTokens::meant('afeild'),
        TextTokens::meant('acategroy'),
        TextTokens::meant('aitme'),
        TextTokens::meant('banner'),
        TextTokens::unrecognised('<p>{amanufacturr 3} {alfamanufacturer 3} {afeild 3}</p>'),
    ],
    [
        'amanufacturer', 'amanufacturer', 'amanufacturer', 'afield', 'acategory', 'aitem', '',
        [
            ['typed' => '{amanufacturr 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
            ['typed' => '{alfamanufacturer 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
            ['typed' => '{afeild 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
        ],
    ]);
$check('[TT15] the name ends where the word ends: {amanufacturers 3} is not {amanufacturer 3}',
    [$read('{amanufacturer-3}'), preg_match(TextTokens::pattern(TextTokens::NAMES), '{amanufacturers 3}'), TextTokens::meant('amanufacturers')],
    [TextTokens::NOT_A_VARIABLE, 0, 'amanufacturer']);
$check('[TT15] ★ its products are read from the list of all the products filtered by it, the manufacturer first; their link is that list\'s address with the filters and the sort',
    [
        TextTokens::manufacturerFilters(token: TextTokens::parse(name: 'amanufacturer', said: ' 3 show=products field5=12,13 on_sale=1', typed: '{amanufacturer 3 show=products field5=12,13 on_sale=1}')),
        TextTokens::address(categoryId: 0, filters: TextTokens::manufacturerFilters(token: TextTokens::parse(name: 'amanufacturer', said: ' 3 show=products new=1 field5=12,13', typed: '{amanufacturer 3 show=products new=1 field5=12,13}')), ordering: TextTokens::ORDERS['price']),
        TextTokens::address(categoryId: 0, filters: TextTokens::manufacturerFilters(token: TextTokens::parse(name: 'amanufacturer', said: ' 7 show=products', typed: '{amanufacturer 7 show=products}'))),
    ],
    [
        ['manufacturer' => '3', 'on_sale' => '1', 'fields' => [5 => '12,13']],
        'index.php?option=com_alfa&view=items&filter[manufacturer][]=3&filter[new]=1&filter[fields][5][]=12&filter[fields][5][]=13&list[fullordering]=pf.final_price%20ASC',
        'index.php?option=com_alfa&view=items&filter[manufacturer][]=7',
    ]);

echo "\ntext tokens: {$pass} passed, {$fail} failed\n";

exit($fail > 0 ? 1 : 0);

<?php

/**
 * THE SHOP'S CODES IN A TEXT: HOW THEY ARE WRITTEN AND READ, AND THE LINES THEY LEAVE EMPTY.
 *
 * TextTokens is the one reader of the core's codes, {afield 3}, {aproduct weight}, {apayment} and {ashipping}: every
 * caller (the storefront's drawing, the save's warning, the section's insert panel) reads a code through it, and an
 * extension reads its own codes with the same public syntax (TextTokens::replace() with its own reader). Everything is
 * named by its number, never by a key; an option is name=value; when an option is written twice, the first one
 * written counts and the other is ignored. A code that prints nothing takes its line with it when nothing else of the
 * line shows. The core knows no extension's names: {aitem 12} is neither read nor flagged, and stays as typed.
 *
 * What this pins, without a database:
 *
 *   [TT1] ★ ids: {afield 3}, {apayment 2} name their number; {afield} without one, a number of 0, a word or a
 *         decimal name nothing; a second number cannot be read; a key ({afield colour}) is not a number.
 *   [TT2] ★ show=: a field and a product detail take label or value (left out: both), a method label or content (left
 *         out: the block); show=both, show=name and any other value are refused; letter case does not count.
 *   [TT3] ★ precedence: show=value show=label keeps value.
 *   [TT5] item= on a field and a product detail; an option a code does not take is refused.
 *   [TT6] the name ends where the word ends ({afield-3}, {afieldx 3} are not codes); markup an editor put inside the
 *         braces and a non-breaking space are read as plain words.
 *   [TT7] ★ empty lines: a code that prints nothing takes its paragraph, its list item or its line between line
 *         breaks with it when nothing else of it shows; the shop's own words around it stay; a table cell stays; a
 *         plain text's line goes; a line with a picture stays. ★ What a code drew is one thing that shows: beside a
 *         code that printed nothing, a drawing whose first line is only tags stays whole.
 *   [TT8] ★ a block code alone in its paragraph takes the paragraph's place; one in a sentence does not.
 *   [TT9] ★ the save's warning: an old name ({alfafield 3}), a misspelt one ({afeild 3}) and a code that cannot be
 *         read are named, each once, with the reason; Joomla's own tokens ({field 3}, {loadmodule x}) and the shop's
 *         own words in braces ({S M}) are not; the name meant is offered, and the line the shop reads names the token
 *         as typed and the one meant ({afeild 3}: did you mean {afield 3}?).
 *   [TT10] ★ one code alone: {ashipping} alone in its paragraph, spaces around it, is a text of one code (a section of
 *         it needs no title); words around it, a second code, or one not recognised are not. ★ The block: {ashipping}
 *         holds the shipping block, {ashipping show=label} and {ashipping 2} do not, nor does {apayment} the shipping
 *         one.
 *   [TT11] ★ an extension's codes are not the core's: {aitem 12}, {acategory 5 show=products} and {amanufacturer 3}
 *         are not read, not flagged by the save's warning, not offered as a name meant, and stay as typed when the
 *         core draws its own codes beside them; an extension reads its own names through the same replace() with its
 *         own reader. ★ The sentence the save gives a code that names nothing names the core's own codes only.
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
use Joomla\CMS\Language\Text;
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

echo "The shop's codes in a text\n", str_repeat('=', 70), "\n";

echo "\nids\n";
$check('[TT1] ★ {afield 3}, {apayment 2} name their number; {apayment} none',
    [$read('{afield 3}'), $read('{apayment 2}'), $read('{ashipping 7}'), $read('{apayment}')],
    [[3, '', []], [2, '', []], [7, '', []], [0, '', []]]);
$check('[TT1] ★ a field without its number, 0, a word or a decimal names nothing or is refused',
    [$read('{afield}'), $read('{afield 0}'), $read('{afield colour}'), $read('{afield 1.5}'), $read('{apayment 0}')],
    [TextTokens::NAMES_NOTHING, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);
$check('[TT1] two numbers cannot be read', $read('{afield 3 4}'), TextTokens::UNREADABLE);
$check('[TT1] {aproduct weight} names the detail, a detail that does not exist names nothing',
    [$read('{aproduct weight}'), $read('{aproduct Dimensions}'), $read('{aproduct colour}'), $read('{aproduct}')],
    [[0, 'weight', []], [0, 'dimensions', []], TextTokens::NAMES_NOTHING, TextTokens::NAMES_NOTHING]);
$check('[TT1] a list is no core code\'s: {afield 3,4} and {apayment 2,3} are refused',
    [$read('{afield 3,4}'), $read('{apayment 2,3}')],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE]);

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

echo "\nother options\n";
$check('[TT5] item= on a field and a product detail',
    [$read('{afield 3 item=2542}'), $read('{aproduct weight item=12 show=value}')],
    [[3, '', ['item' => 2542]], [0, 'weight', ['item' => 12, 'show' => 'value']]]);
$check('[TT5] item= of 0 or a word is refused; an option a code does not take is refused',
    [$read('{afield 3 item=0}'), $read('{afield 3 item=x}'), $read('{afield 3 field=3}'), $read('{apayment 2 item=12}'), $read('{afield 3 count=4}')],
    [TextTokens::BAD_VALUE, TextTokens::BAD_VALUE, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION, TextTokens::UNKNOWN_OPTION]);

echo "\nhow a token is typed\n";
$check('[TT6] the name ends where the word ends', [$read('{afield-3}'), preg_match(TextTokens::pattern(TextTokens::NAMES), '{afieldx 3}')], [TextTokens::NOT_A_VARIABLE, 0]);
$check('[TT6] markup inside the braces and a non-breaking space are plain words',
    [$read('{afield&nbsp;<span>12</span>}'), $read("{afield\u{00A0}3 <b>show</b>=value}")],
    [[12, '', []], [3, '', ['show' => 'value']]]);

echo "\nlines a code leaves empty\n";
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
$check('[TT7] ★ a drawing beside a code that printed nothing stays whole, its first line of tags included',
    [$replace('<p>{afield 9}{afield 5}</p>'), $replace("{afield 9}{afield 5}\n{afield 8}\nEnd")],
    ["<p><nav class=\"trail\">\n<a href=\"#\">Parts</a>\n</nav></p>", "<nav class=\"trail\">\n<a href=\"#\">Parts</a>\n</nav>\nEnd"]);
$check('[TT7] a code that is not recognised prints nothing and takes its line',
    $replace('<p>{afield 3 show=both}</p><p>{apayment 2 item=12}</p><p>Stays</p>'),
    '<p>Stays</p>');

echo "\nblocks\n";
$check('[TT8] ★ a block alone in its paragraph takes the paragraph\'s place; an empty one takes it with it',
    $replace('<p>{apayment 2}</p><p>&nbsp;{apayment 7}&nbsp;</p><p>End</p>'),
    '<div class="block">B</div><p>End</p>');
$check('[TT8] ★ a block inside a sentence stays where it stands', $replace('<p>Pay: {apayment 2}</p>'), '<p>Pay: <div class="block">B</div></p>');

echo "\nthe save's warning\n";
$found = TextTokens::unrecognised('<p>{alfafield 3} {afeild 3} {field 3} {loadmodule x} {S M} {afield 3 shw=x} {afield} {alfafield 3} {afield 3}</p>');
$check('[TT9] ★ old names, misspelt names and unreadable codes are named once each, with the reason',
    $found,
    [
        ['typed' => '{alfafield 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
        ['typed' => '{afeild 3}', 'reason' => TextTokens::NOT_A_VARIABLE],
        ['typed' => '{afield 3 shw=x}', 'reason' => TextTokens::UNKNOWN_OPTION],
        ['typed' => '{afield}', 'reason' => TextTokens::NAMES_NOTHING],
    ]);
$check('[TT9] the name meant is offered', [TextTokens::meant('alfafield'), TextTokens::meant('afeild'), TextTokens::meant('apaymnet'), TextTokens::meant('banner')], ['afield', 'afield', 'apayment', '']);
$told = TextTokens::notices('<p>{afeild 3 show=value} {alfafield 3} {afield 3 shw=x} {afield 3}</p>');
$check('[TT9] ★ the line the shop reads names the token as typed and the one meant, one line each',
    [
        \count($told),
        str_contains($told[0] ?? '', '{afeild 3 show=value}') && str_contains($told[0] ?? '', '{afield 3 show=value}'),
        str_contains($told[1] ?? '', '{alfafield 3}') && str_contains($told[1] ?? '', '{afield}'),
        str_contains($told[2] ?? '', '{afield 3 shw=x}'),
    ],
    [3, true, true, true]);

echo "\none code alone\n";
$single = static function (string $text): ?array {
    $token = TextTokens::single($text);

    return $token === null ? null : [$token->name, $token->id];
};
$check('[TT10] ★ a text of one code alone, spaces and an empty paragraph around it, names it',
    [$single('<p>{ashipping}</p>'), $single("<p>&nbsp;{afield 3}\u{00A0}</p>\n<p></p>"), $single('{aproduct weight}')],
    [['ashipping', 0], ['afield', 3], ['aproduct', 0]]);
$check('[TT10] ★ words around it, a second code, one not recognised or none: not a text of one code',
    [$single('<p>Ships with {ashipping}</p>'), $single('<p>{afield 3}</p><p>{afield 4}</p>'), $single('<p>{afeild 3}</p>'), $single('<p>{afield 3 show=both}</p>'), $single('<p>Words</p>'), $single('<p>{aitem 12}</p>')],
    [null, null, null, null, null, null]);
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

echo "\nan extension's codes\n";
$theirs = '{aitem 12} {acategory 5 show=products} {amanufacturer 3}';
$check('[TT11] ★ an extension\'s codes are not read, not flagged, not a name meant',
    [
        TextTokens::has('<p>' . $theirs . '</p>', TextTokens::NAMES),
        TextTokens::of(text: '<p>' . $theirs . '</p>', names: TextTokens::NAMES),
        TextTokens::unrecognised('<p>' . $theirs . '</p>'),
        TextTokens::notices('<p>' . $theirs . '</p>'),
        [TextTokens::meant('aitem'), TextTokens::meant('acategory'), TextTokens::meant('amanufacturer')],
    ],
    [false, [], [], [], ['', '', '']]);
$check('[TT11] ★ beside the core\'s own codes, drawn, they stay as typed, their paragraphs included',
    $replace('<p>{afield 3}</p><p>{aitem 12}</p><p>{afield 9}</p><p>{acategory 5 show=products} and {amanufacturer 3}</p>'),
    '<p>Wool</p><p>{aitem 12}</p><p>{acategory 5 show=products} and {amanufacturer 3}</p>');
$check('[TT11] ★ an extension reads its own names through the same replace(), with its own reader',
    TextTokens::replace(
        text: '<p>{aitem 12}</p><p>{aitem 0}</p><p>{afield 3}</p>',
        names: ['aitem'],
        draw: static fn (TextToken $token): string => $token->id > 0 ? '<article>' . $token->id . '</article>' : '',
        read: static fn (string $name, string $said, string $typed): TextToken|string => (int) trim($said) > 0
            ? new TextToken(name: $name, typed: $typed, id: (int) trim($said), detail: '', options: [])
            : TextTokens::NAMES_NOTHING,
    ),
    '<p><article>12</article></p><p>{afield 3}</p>');

// The sentence a code that names nothing is given: the codes it offers are the core's own, an extension's never.
$namesNothing = Text::sprintf(TextTokens::NAMES_NOTHING, '{afield}');
$check('[TT11] ★ the sentence for a code that names nothing offers the core\'s own codes only',
    [$namesNothing !== TextTokens::NAMES_NOTHING, preg_match_all('/\{(a[a-z]+)[ }]/', $namesNothing, $offered) > 0
        ? array_values(array_diff(array_unique($offered[1]), TextTokens::NAMES)) : null],
    [true, []]);

echo "\ntext tokens: {$pass} passed, {$fail} failed\n";

exit($fail > 0 ? 1 : 0);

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
 * The codes a shop writes in a product's own texts and in the sections of its page, the one place that knows how they
 * are written and read:
 *
 *   {afield 3}                     field 3 of the page's product, its name and its values: "Material: Wool, Cashmere"
 *   {afield 3 show=value}          its values only; show=label its name only
 *   {aproduct weight}              a detail of the product that is not a field ({@see self::DETAILS}), with show= as a
 *                                  field's
 *   {apayment}, {ashipping}        the payment or shipping methods that apply to the product, as the buy box shows them;
 *                                  show=label their names, show=image their pictures; {apayment 2} method 2 only,
 *                                  show=label its name, show=content its description, show=image its picture; with
 *                                  show=label, image=yes puts each method's picture before its name
 *   {asection 164}                 page section 164, whatever its placement, as a block of its title and its text;
 *                                  {asection delivery} the same by its key, own-5 for the product's own section 5.
 *                                  Digits alone are always a number: a key is never digits alone
 *
 * A field or a detail also reads item=, {afield 3 item=2542}: the same of product 2542. That one names a product other
 * than the page's, so the product page leaves it as typed, for an extension that draws it ({@see self::namesAnother()}).
 *
 * Everything is named by its number, never by a key: a key is a label the shop may change. An option is written
 * name=value; a value with spaces stands in quotes. When an option is written twice the first one written counts. A
 * code that says anything else (an option it does not take, a value it does not know) is not recognised: it prints
 * nothing, and the save of a text that holds one says so ({@see self::unrecognised()}).
 *
 * A code with nothing to show prints nothing, its name included; a line or a paragraph left empty by it is taken out
 * ({@see self::replace()}), so a text lists only what the product has. A code inside an HTML comment is no code: it is
 * left as typed, drawn nowhere and counted nowhere, as the comment shows nowhere.
 *
 * The syntax is a public service for an extension with codes of its own in braces: has(), pattern(), plain(), words()
 * and replace() with its own reader of a code read its codes the same way, and their empty lines go the same way.
 *
 * @since  3.0.0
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

    /** A section of the page, whatever its placement. */
    public const SECTION = 'asection';

    /**
     * Every code's name.
     *
     * @var list<string>
     * @since  3.0.0
     */
    public const NAMES = [self::FIELD, self::PRODUCT, self::PAYMENT, self::SHIPPING, self::SECTION];

    /**
     * The details of a product {aproduct} names, in the order the variables panel offers them.
     *
     * @var list<string>
     * @since  3.0.0
     */
    public const DETAILS = ['name', 'sku', 'gtin', 'mpn', 'weight', 'width', 'height', 'depth', 'dimensions', 'manufacturer'];

    /**
     * The tokens of Joomla's own content plugins: never taken for a misspelt variable of ours.
     *
     * @var list<string>
     * @since  3.0.0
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
     * @since  3.0.0
     */
    private const EMPTIED = "\u{E000}";

    /**
     * What stands for a line taken out until its paragraph is judged.
     *
     * @since  3.0.0
     */
    private const DROPPED = "\u{E001}";

    /**
     * What stands around the number of a variable's drawn markup while the lines are judged: the markup is put back
     * after, so no line of it is judged as a line of the text.
     *
     * @since  3.0.0
     */
    private const DRAWN = "\u{E002}";

    /**
     * The options each code takes, with what each accepts: a whole number over 0 (id) or one of a list of words.
     *
     * @var array<string, array<string, string|list<string>>>
     * @since  3.0.0
     */
    private const OPTIONS = [
        self::FIELD => ['item' => 'id', 'show' => ['label', 'value']],
        self::PRODUCT => ['item' => 'id', 'show' => ['label', 'value']],
        self::PAYMENT => ['show' => ['label', 'content', 'image'], 'image' => ['yes', 'no']],
        self::SHIPPING => ['show' => ['label', 'content', 'image'], 'image' => ['yes', 'no']],
        self::SECTION => [],
    ];

    /**
     * The elements whose start or end ends a line of text.
     *
     * @since  3.0.0
     */
    private const BLOCKS = 'p|div|li|ul|ol|h[1-6]|dl|dt|dd|blockquote|table|thead|tbody|tfoot|tr|td|th|section|article|header|footer|aside|figure|figcaption|pre|hr';

    /**
     * Whether a text may hold one of these variables: one search per name, so a text without a brace of ours costs
     * nothing more.
     *
     * @param string $text The text.
     * @param list<string> $names The variables' names.
     *
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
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

        $words = self::words(said: $said);

        if ($words === null) {
            return self::UNREADABLE;
        }

        $subject = null;
        $options = [];

        foreach ($words as [$option, $value]) {
            if ($option === '') {
                // A word of its own: what the code names. One only.
                if ($subject !== null) {
                    return self::UNREADABLE;
                }

                $subject = $value;

                continue;
            }

            $accepts = self::OPTIONS[$name][$option] ?? null;

            if ($accepts === null) {
                return self::UNKNOWN_OPTION;
            }

            $value = self::accepted(accepts: $accepts, value: $value);

            if ($value === null) {
                return self::BAD_VALUE;
            }

            // The first one written counts.
            $options[$option] ??= $value;
        }

        // A method's picture beside its name is a choice of its names alone (show=label).
        if (isset($options['image']) && ($options['show'] ?? '') !== 'label') {
            return self::UNKNOWN_OPTION;
        }

        $id = 0;
        $detail = '';

        if ($name === self::PRODUCT) {
            $detail = strtolower((string) $subject);

            if (!\in_array($detail, self::DETAILS, true)) {
                return self::NAMES_NOTHING;
            }
        } elseif ($name === self::SECTION) {
            // A section by its number, or by its key: digits alone are a number, anything else a key as the page
            // writes keys (lower-case letters, digits and hyphens).
            $subject = strtolower((string) $subject);

            if (preg_match('/^\d+$/', $subject) === 1) {
                $id = (int) $subject;
            } elseif (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $subject) === 1) {
                $detail = $subject;
            }

            if ($id <= 0 && $detail === '') {
                return self::NAMES_NOTHING;
            }
        } elseif ($subject !== null) {
            if (preg_match('/^\d+$/', $subject) !== 1 || (int) $subject <= 0) {
                return self::BAD_VALUE;
            }

            $id = (int) $subject;
        }

        if ($name === self::FIELD && $id === 0) {
            return self::NAMES_NOTHING;
        }

        return new TextToken(name: $name, typed: $typed, id: $id, detail: $detail, options: $options);
    }

    /**
     * The text with each of these variables replaced by what it shows: draw() answers a token with its markup, ''
     * when it has nothing to show; a token that is not recognised shows nothing. A variable that draws a block (a
     * card, a block of methods: isBlock() says which) standing alone in its paragraph takes the paragraph's place, since
     * a paragraph cannot hold a block. Then every line a variable left empty is taken out: a paragraph, a list item or a
     * heading, or one line of a paragraph between line breaks, when nothing of it shows any more. The words the shop
     * wrote around a variable stay with them: "Colour: {afield 7 show=value}" keeps "Colour:". What a variable drew is
     * judged as one thing that shows, never line by line: {afield 7}{apayment} with no value of field 7 keeps the whole
     * block of methods, its first line of tags included.
     *
     * An extension with codes of its own passes its own reader: read() answers each code of its names with a TextToken,
     * or with the reason it is not recognised, as {@see self::parse()} does for these codes.
     *
     * @param string $text The text, HTML or plain.
     * @param list<string> $names The variables to replace; any other is left as it is.
     * @param callable(TextToken): string $draw The markup of one token.
     * @param (callable(TextToken): bool)|null $isBlock Whether a token draws a block; none does when null.
     * @param (callable(string, string, string): (TextToken|string))|null $read The reader of a code, by its name as
     *                                                                          typed, what it says after its name and the whole code; {@see self::parse()} when null.
     *
     * @since  3.0.0
     */
    public static function replace(string $text, array $names, callable $draw, ?callable $isBlock = null, ?callable $read = null): string
    {
        $read ??= static fn (string $name, string $said, string $typed): TextToken|string => self::parse(name: $name, said: $said, typed: $typed);

        if (!self::has($text, $names)) {
            return $text;
        }

        $pattern = self::pattern($names);
        $alone = '/<p\b[^>]*>(?:\s|&nbsp;|\xC2\xA0)*(' . substr($pattern, 1, -2) . ')(?:\s|&nbsp;|\xC2\xA0)*<\/p>/i';
        $emptied = false;
        $drawn = [];
        // The text around its HTML comments is read; a comment is kept whole, the codes inside it as typed.
        $parts = self::aroundComments(text: $text);

        foreach ($parts as $at => $part) {
            if ($at % 2 === 1) {
                continue;
            }

            if ($isBlock !== null) {
                $part = (string) preg_replace_callback(
                    $alone,
                    static function (array $match) use ($isBlock, $read): string {
                        $token = $read($match[2], $match[3], $match[1]);

                        return $token instanceof TextToken && $isBlock($token) ? $match[1] : $match[0];
                    },
                    $part,
                );
            }

            $parts[$at] = (string) preg_replace_callback(
                $pattern,
                static function (array $match) use ($draw, $read, &$emptied, &$drawn): string {
                    $token = $read($match[1], $match[2], $match[0]);
                    $html = $token instanceof TextToken ? (string) $draw($token) : '';

                    if (trim($html) === '') {
                        $emptied = true;

                        return self::EMPTIED;
                    }

                    $mark = self::DRAWN . \count($drawn) . self::DRAWN;
                    $drawn[$mark] = $html;

                    return $mark;
                },
                $part,
            );
        }

        $text = implode('', $parts);

        return strtr($emptied ? self::dropEmptiedLines(text: $text) : $text, $drawn);
    }

    /**
     * A text cut at its HTML comments: the text around them at the even places, each comment whole at the odd ones
     * (one left open runs to the end of the text, as a browser reads it).
     *
     *   'a <!-- {afield 3} --> b' -> ['a ', '<!-- {afield 3} -->', ' b']
     *
     * @param string $text The text.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function aroundComments(string $text): array
    {
        if (!str_contains($text, '<!--')) {
            return [$text];
        }

        $parts = preg_split('/(<!--.*?(?:-->|$))/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        // A text the pattern cannot cut (one past PCRE's limits) is read whole, as it was before comments were kept.
        return $parts === false ? [$text] : $parts;
    }

    /**
     * A text without its HTML comments: what its codes are read from ({@see self::aroundComments()}).
     *
     * @param string $text The text.
     *
     * @since  3.0.0
     */
    private static function outsideComments(string $text): string
    {
        $parts = self::aroundComments(text: $text);

        return implode('', array_filter($parts, static fn (int $at): bool => $at % 2 === 0, ARRAY_FILTER_USE_KEY));
    }

    /**
     * The text with these variables taken out, and the lines they leave empty: what a text shows where its variables
     * are not drawn (a list, a search result, a text of no product).
     *
     * @param string $text The text.
     * @param list<string> $names The variables.
     *
     * @since  3.0.0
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
     * @since  3.0.0
     */
    public static function unrecognised(string $text): array
    {
        if (preg_match_all('/\{([a-z][a-z_-]*)([^{}]*)\}/i', self::outsideComments(text: $text), $matches, PREG_SET_ORDER) === 0) {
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
     * @since  3.0.0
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
     * @since  3.0.0
     */
    public static function single(string $text): ?TextToken
    {
        if (!self::has($text, self::NAMES) || preg_match_all(self::pattern(names: self::NAMES), self::outsideComments(text: $text), $matches, PREG_SET_ORDER) !== 1) {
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
     * @since  3.0.0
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
     * The code that prints a section, whatever its placement, as the shop copies it into a product's text: by its
     * number, the one that never changes, or by its key, or own-<id> for the product's own section.
     *
     *   164 -> {asection 164}, 'delivery' -> {asection delivery}, 'own-5' -> {asection own-5}
     *
     * @param int|string $section The section's number, its key, or own-<id>.
     *
     * @since  3.0.0
     */
    public static function sectionCode(int|string $section): string
    {
        return '{' . self::SECTION . ' ' . $section . '}';
    }

    /**
     * The code that prints a field in a product's text or a section's, by its number, the one that never changes: its
     * name and the product's values, or with show= its values only or its name only.
     *
     *   3 -> {afield 3}, 3 and 'value' -> {afield 3 show=value}
     *
     * @param int $field The field's number.
     * @param string $show '' for the name and the values, value or label for one of them.
     *
     * @since  3.0.0
     */
    public static function fieldCode(int $field, string $show = ''): string
    {
        return '{' . self::FIELD . ' ' . $field . ($show !== '' ? ' show=' . $show : '') . '}';
    }

    /**
     * Whether a field or a detail names a product other than the page's, {afield 3 item=12}: the product page leaves
     * it as typed.
     *
     * @param TextToken $token The code, recognised.
     *
     * @since  3.0.0
     */
    public static function namesAnother(TextToken $token): bool
    {
        return \in_array($token->name, [self::FIELD, self::PRODUCT], true) && $token->item() > 0;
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
     * @since  3.0.0
     */
    public static function of(string $text, array $names): array
    {
        if (!self::has($text, $names)) {
            return [];
        }

        preg_match_all(self::pattern(names: $names), self::outsideComments(text: $text), $matches, PREG_SET_ORDER);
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
     * @since  3.0.0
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
     * Whether a word in braces is meant as one of our variables: an old name (alfafield, alfapayment ...), or a name near
     * one of ours, and not one of Joomla's own tokens.
     *
     * @param string $name The word, lower case.
     *
     * @since  3.0.0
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
     * @since  3.0.0
     */
    public static function plain(string $said): string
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
     * @since  3.0.0
     */
    public static function words(string $said): ?array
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
     * An option's value as the code keeps it, or null when the option does not take it.
     *
     * @param string|list<string> $accepts What the option takes: id (a whole number over 0), or a list of words.
     * @param string $value The value as written.
     *
     * @since  3.0.0
     */
    private static function accepted(string|array $accepts, string $value): int|string|null
    {
        if (\is_array($accepts)) {
            $value = strtolower($value);

            return \in_array($value, $accepts, true) ? $value : null;
        }

        return preg_match('/^\d+$/', $value) === 1 && (int) $value > 0 ? (int) $value : null;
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
     * @since  3.0.0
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
     * @since  3.0.0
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
     * @since  3.0.0
     */
    private static function shows(string $html): bool
    {
        if (preg_match('/<(img|picture|video|audio|iframe|object|embed|svg|input|button|select|textarea)\b/i', $html) === 1) {
            return true;
        }

        return trim(str_replace(["\u{00A0}", self::DROPPED], ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) !== '';
    }
}

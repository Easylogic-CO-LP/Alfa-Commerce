<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Search;

\defined('_JEXEC') or die;

/**
 * The one spelling rule of the shop's word index ({@see WordIndex}): how a product's text becomes the words it is
 * found by, and how a typed search becomes the words it looks for. Both sides go through this class, so a word stored
 * and a word typed meet in exactly one form.
 *
 * FOLDING. Lower case, accents and other marks removed, and the Greek final sigma written as a sigma: a Greek shopper
 * types "καφες" or "ΚΑΦΕΣ" for a product named "Καφές", and both meet the stored "καφεσ". Latin letters with marks lose
 * them the same way ("Crème brûlée" is found by "creme brulee"), with the few letters that are two in plain typing
 * written as two (ß as ss, æ as ae, œ as oe). The table is explicit rather than taken from an extension the server may
 * lack, so a word folds the same on every server, and a changed table changes {@see WordIndex::VERSION}.
 *
 * WORDS. A text is read in pieces between spaces. Each piece gives its runs of letters and digits ("T-Shirt" gives "t"
 * and "shirt"), and a piece with signs inside it is kept whole as well ("t-shirt", "ab-12/x"): a code is found by its
 * beginning as typed, signs included, and by any of its parts. Signs at the ends of a piece belong to the sentence,
 * not to the word, and are dropped ("(red)," is "red").
 *
 * A word longer than {@see self::MAX_LENGTH} characters is kept to its beginning, on both sides alike, so it is still
 * found by what a shopper types of it.
 *
 * @since  2.3.0
 */
final class WordFolding
{
    /**
     * The longest word kept, in characters: the word column's width.
     *
     * @since  2.3.0
     */
    public const MAX_LENGTH = 64;

    /**
     * Every letter with a mark that folds to plain letters, already lower case.
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    private const FOLD = [
        // Greek: the accent and the diaeresis go, and the final sigma is a sigma.
        'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω',
        'ϊ' => 'ι', 'ϋ' => 'υ', 'ΐ' => 'ι', 'ΰ' => 'υ', 'ς' => 'σ',
        // Latin letters with marks.
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a',
        'ç' => 'c', 'ć' => 'c', 'ĉ' => 'c', 'ċ' => 'c', 'č' => 'c',
        'ď' => 'd', 'đ' => 'd', 'ð' => 'd',
        'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e', 'ĕ' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e',
        'ĝ' => 'g', 'ğ' => 'g', 'ġ' => 'g', 'ģ' => 'g',
        'ĥ' => 'h', 'ħ' => 'h',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i', 'ī' => 'i', 'ĭ' => 'i', 'į' => 'i', 'ı' => 'i',
        'ĵ' => 'j', 'ķ' => 'k',
        'ĺ' => 'l', 'ļ' => 'l', 'ľ' => 'l', 'ŀ' => 'l', 'ł' => 'l',
        'ñ' => 'n', 'ń' => 'n', 'ņ' => 'n', 'ň' => 'n', 'ŉ' => 'n',
        'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o', 'ō' => 'o', 'ŏ' => 'o', 'ő' => 'o',
        'ŕ' => 'r', 'ŗ' => 'r', 'ř' => 'r',
        'ś' => 's', 'ŝ' => 's', 'ş' => 's', 'š' => 's', 'ș' => 's',
        'ţ' => 't', 'ť' => 't', 'ŧ' => 't', 'ț' => 't',
        'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ũ' => 'u', 'ū' => 'u', 'ŭ' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u',
        'ŵ' => 'w', 'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y',
        'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
        // Letters typed as two.
        'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'þ' => 'th',
    ];

    /**
     * A text in its folded form: lower case, marks removed, the final sigma a sigma, every run of space one space.
     *
     * @param string $text Any text.
     *
     * @since  2.3.0
     */
    public static function fold(string $text): string
    {
        $text = strtr(PlainText::lower($text), self::FOLD);

        // Marks written apart from their letter (a decomposed accent) go too.
        $text = preg_replace('/\p{Mn}+/u', '', $text) ?? $text;

        return PlainText::collapse($text);
    }

    /**
     * The words a text is stored under: each piece between spaces, folded and without the signs at its ends, gives
     * its runs of letters and digits, and the whole piece too when it has signs inside it. Unique, in the order they
     * first appear.
     *
     * @param string $text Plain text (a name, a code, a description already reduced to its words).
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    public static function terms(string $text): array
    {
        $terms = [];

        foreach (self::pieces(text: self::fold($text)) as $piece) {
            foreach (self::termsOfPiece(piece: $piece) as $term) {
                $terms[$term] = true;
            }
        }

        return array_map('strval', array_keys($terms));
    }

    /**
     * The words of one piece: its runs of letters and digits, and the piece itself before them when it has signs
     * inside it.
     *
     * @param string $piece A folded piece with no space and no sign at its ends.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    public static function termsOfPiece(string $piece): array
    {
        $parts = self::parts(piece: $piece);

        if ($parts === []) {
            return [];
        }

        $terms = [];

        if (\count($parts) > 1 || $parts[0] !== $piece) {
            $terms[] = self::cut(word: $piece);
        }

        foreach ($parts as $part) {
            $terms[] = self::cut(word: $part);
        }

        return array_values(array_unique($terms));
    }

    /**
     * The pieces of a folded text: what lies between spaces, without the signs at its ends; empty pieces left out.
     *
     * @param string $text A folded text.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    public static function pieces(string $text): array
    {
        $pieces = [];

        foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            $piece = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $piece) ?? '';

            if ($piece !== '') {
                $pieces[] = $piece;
            }
        }

        return $pieces;
    }

    /**
     * The runs of letters and digits of a piece.
     *
     * @param string $piece A folded piece.
     *
     * @return string[]
     *
     * @since  2.3.0
     */
    public static function parts(string $piece): array
    {
        return array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', $piece, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            static fn (string $part): bool => $part !== '',
        ));
    }

    /**
     * A word kept to {@see self::MAX_LENGTH} characters.
     *
     * @param string $word A folded word.
     *
     * @since  2.3.0
     */
    public static function cut(string $word): string
    {
        return mb_strlen($word, 'UTF-8') > self::MAX_LENGTH ? mb_substr($word, 0, self::MAX_LENGTH, 'UTF-8') : $word;
    }

    /**
     * Characters in a word.
     *
     * @param string $word A word.
     *
     * @since  2.3.0
     */
    public static function length(string $word): int
    {
        return mb_strlen($word, 'UTF-8');
    }
}

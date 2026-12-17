<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

use Alfa\Component\Alfa\Administrator\Helper\OrderHelper;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * What a customer chose on a line of an order, read one way wherever the order is shown: the variant's values, the
 * options from a list, and what was typed or composed in an extension's field, in the words its plugin said.
 *
 * Read from what the order froze ({@see OrderHelper::attachOrderItemFields()}), in the language the line was read in
 * ({@see OrderHelper::getOrderItems()}, {@see OrderHelper::linesIn()}). Nothing is asked of the catalogue but whether a
 * value is one the line's variant is made of. The texts are plain: customers type some of them, so whoever prints one
 * escapes it.
 *
 * @since  3.0.0
 */
final class LineChoices
{
    /**
     * The most characters a document prints of a line's choices: a row of a document does not go over a page.
     *
     * @since  3.0.0
     */
    private const SENTENCE_LENGTH = 1000;

    /**
     * Every choice of a line, in the order the order keeps them. A field in which nothing was chosen is none of them:
     * its row on the order keeps only what its plugin added to the price, which the staff's screen shows.
     *
     * @param object $line The line, with its name and its fields attached.
     *
     * @return list<object> Each with id_item_field and id_item_field_value (either null once the catalogue lost it),
     *                      label, value (empty for a field with nothing to say), impact_amount (what it added to the
     *                      unit price, a stored decimal) and in_name: whether the line's name says the choice already,
     *                      a value its variant is made of found in the name as words of its own.
     *
     * @since  3.0.0
     */
    public static function of(object $line): array
    {
        $name = (string) ($line->name ?? '');

        return array_map(static fn (object $field): object => (object) [
            'id_item_field' => $field->id_item_field,
            'id_item_field_value' => $field->id_item_field_value,
            'label' => $field->label,
            'value' => $field->value,
            'impact_amount' => $field->impact_amount,
            'in_name' => $field->of_variant && self::says(name: $name, value: $field->value),
        ], array_values(array_filter(
            (array) ($line->fields ?? []),
            static fn (object $field): bool => $field->has_payload || $field->id_item_field_value !== null || $field->value !== '',
        )));
    }

    /**
     * The choices printed under a line's name: those the name does not say already.
     *
     * @param object $line The line, with its name and its fields attached.
     *
     * @return list<string> Each as "Box: Wooden", or the field's name alone when it has nothing to say. Plain text.
     *
     * @since  3.0.0
     */
    public static function printed(object $line): array
    {
        return array_values(array_map(
            static fn (object $choice): string => $choice->label . ($choice->value !== '' ? ': ' . $choice->value : ''),
            array_filter(self::of(line: $line), static fn (object $choice): bool => !$choice->in_name),
        ));
    }

    /**
     * The choices printed under a line's name as one text, for a document's line: "Engraving: Ada, Box: Wooden".
     *
     * @param object $line The line, with its name and its fields attached.
     *
     * @return string|null Plain text on one line, cut with three dots after SENTENCE_LENGTH characters; null for a line
     *                     with no choice to print.
     *
     * @since  3.0.0
     */
    public static function sentence(object $line): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', implode(', ', self::printed(line: $line))));

        if ($text === '') {
            return null;
        }

        return mb_strlen($text) > self::SENTENCE_LENGTH ? rtrim(mb_substr($text, 0, self::SENTENCE_LENGTH - 3)) . '...' : $text;
    }

    /**
     * Whether a name says a value: the value stands in it as words of its own, whatever the case of its letters, so
     * "L" is said by "T-shirt L" and not by "Large T-shirt".
     *
     * @param string $name The line's name.
     * @param string $value The value's name.
     *
     * @since  3.0.0
     */
    private static function says(string $name, string $value): bool
    {
        return $value !== '' && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($value, '/') . '(?![\p{L}\p{N}])/iu', $name) === 1;
    }
}

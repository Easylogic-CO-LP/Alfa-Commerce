<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * The cycle buttons of the variants grid: one button in front of an amount that shows the current choice and walks to
 * the next on a click, with the hidden input that posts it. combinations.js drives both ([data-op-cycle] and
 * [data-cycle]); the variants grid of the product form and the price window of the items list draw them here, so the
 * two never differ.
 *
 * @since  2.3.0
 */
final class CycleButton
{
    /**
     * The operations of an amount, in the order a click walks them.
     *
     * @since  2.3.0
     */
    public const OPERATIONS = ['+', '-', '%', '-%'];

    /**
     * The operation cycle: the current operation of an amount (+, -, +% or -%); a value that is none of them reads as +.
     *
     * @param string $name The hidden input's name.
     * @param string|null $current The operation stored.
     *
     * @since  2.3.0
     */
    public static function operation(string $name, ?string $current): string
    {
        $current = \in_array($current, self::OPERATIONS, true) ? $current : '+';
        $labels = ['+' => '+', '-' => "\u{2212}", '%' => '+%', '-%' => "\u{2212}%"];

        return '<span class="op-cycle">'
            . '<button type="button" data-op-cycle title="' . $labels[$current] . '">' . $labels[$current] . '</button>'
            . '<input type="hidden" name="' . self::escape($name) . '" value="' . self::escape($current) . '">'
            . '</span>';
    }

    /**
     * A value cycle: the current value of a fixed list, labelled, a click walks to the next (the quick mode, Price or
     * Adjust, and the side an adjustment applies on, net or with tax). A value that is not in the list reads as the
     * first.
     *
     * @param string $name The hidden input's name.
     * @param string|null $current The value stored.
     * @param array<string, string> $options Value => label, in the order a click walks them.
     * @param string $extra Attributes added to the wrapper, as markup (data-quick-mode).
     *
     * @since  2.3.0
     */
    public static function values(string $name, ?string $current, array $options, string $extra = ''): string
    {
        $values = array_keys($options);
        $current = \in_array($current, $values, true) ? $current : ($values[0] ?? '');

        return '<span class="op-cycle" data-cycle data-cycle-values="' . self::escape(implode(',', $values)) . '"'
            . ' data-cycle-labels="' . self::escape((string) json_encode($options)) . '"' . ($extra !== '' ? ' ' . $extra : '') . '>'
            . '<button type="button" title="' . self::escape($options[$current] ?? $current) . '">' . self::escape($options[$current] ?? $current) . '</button>'
            . '<input type="hidden" name="' . self::escape($name) . '" value="' . self::escape($current) . '">'
            . '</span>';
    }

    /**
     * A value for an attribute or a text node.
     *
     * @param mixed $value The value.
     *
     * @since  2.3.0
     */
    private static function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

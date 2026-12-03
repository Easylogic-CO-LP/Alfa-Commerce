<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

/**
 * One code a shop wrote in a text, as its reader read it ({@see TextTokens::parse()} for the core's codes, an
 * extension's own reader for its codes): what it names and how it asks to be shown.
 *
 *   {afield 3 item=2542 show=value}   name afield, id 3, options item 2542 and show value
 *   {aproduct weight show=label}      name aproduct, detail weight, option show label
 *   {apayment 2 show=content}         name apayment, id 2, option show content
 *
 * An extension's code of several numbers keeps them all in ids, the first one its id: a code {xcards 31,32} read as
 * name xcards, id 31, ids 31 and 32.
 *
 * Every option a code may carry is checked by its reader, so a token read here is always one the shop may show.
 *
 * @since  2.3.0
 */
final class TextToken
{
    /**
     * @param string $name The code's name, lower case: one of {@see TextTokens::NAMES}, or an extension's own.
     * @param string $typed The token as it stands in the text, braces included.
     * @param int $id The number it names (a field, a method, a product or a category); 0 when it names none.
     * @param string $detail The product detail {aproduct} names, lower case, or a word an extension's code names in
     *                       place of a number; '' otherwise.
     * @param array<string, int|string> $options Its options by name, lower case, each the first one written.
     * @param list<int> $ids Every number it names, in the order written, each once, for an extension's code that
     *                       names several; [] for a code of one number or none. Its id is the first.
     *
     * @since  2.3.0
     */
    public function __construct(
        public readonly string $name,
        public readonly string $typed,
        public readonly int $id,
        public readonly string $detail,
        public readonly array $options,
        public readonly array $ids = [],
    ) {
    }

    /**
     * One of its options, or the default when it does not carry it.
     *
     * @param string $option The option's name, lower case.
     * @param int|string|null $default What to answer without it.
     *
     * @since  2.3.0
     */
    public function option(string $option, int|string|null $default = null): int|string|null
    {
        return $this->options[$option] ?? $default;
    }

    /**
     * The product it names with item=, 0 when it names none (the page's product, where there is one).
     *
     * @since  2.3.0
     */
    public function item(): int
    {
        return (int) ($this->options['item'] ?? 0);
    }

    /**
     * What it asks to show (show=), '' when it does not say: label and value for a field or a product detail, the
     * whole block for payment or shipping methods.
     *
     * @since  2.3.0
     */
    public function show(): string
    {
        return (string) ($this->options['show'] ?? '');
    }
}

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
 * One variable a shop wrote in a text, as {@see TextTokens::parse()} read it: what it names and how it asks to be shown.
 *
 *   {afield 3 item=2542 show=value}   name afield, id 3, options item 2542 and show value
 *   {aproduct weight show=label}      name aproduct, detail weight, option show label
 *   {aitem sku=PLK-GRY-M}             name aitem, id 0, option sku PLK-GRY-M
 *   {aitem 12 show=name,price link=0} name aitem, id 12, options show name,price and link 0: the parts name and price
 *   {acategory 31,32 image=1}         name acategory, id 31, ids 31 and 32, option image 1
 *
 * Every option a variable may carry is checked by the parser, so a token read here is always one the shop may show.
 *
 * @since  2.3.0
 */
final class TextToken
{
    /**
     * @param string $name The variable's name, lower case: one of {@see TextTokens::NAMES}.
     * @param string $typed The token as it stands in the text, braces included.
     * @param int $id The number it names (a field, a method, a product or a category); 0 when it names none.
     * @param string $detail The product detail {aproduct} names, lower case; for {acategory all show=products} all (the
     *                       whole shop, id 0); '' otherwise.
     * @param array<string, int|string> $options Its options by name, lower case, each the first one written.
     * @param list<int> $ids Every number it names, in the order written, each once: {acategory 31,32} names 31 and 32;
     *                       a variable of one number names that one, and one of none names none. Its id is the first.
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
     * whole block for payment or shipping methods, the card for a product.
     *
     * @since  2.3.0
     */
    public function show(): string
    {
        return (string) ($this->options['show'] ?? '');
    }

    /**
     * The parts of a product it shows, in the order written ({@see TextTokens::PARTS}): {aitem 12 show=price,name} shows
     * price then name. [] for a product's whole card, and for any other variable.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public function parts(): array
    {
        return $this->name === TextTokens::ITEM && $this->show() !== '' ? explode(',', $this->show()) : [];
    }
}

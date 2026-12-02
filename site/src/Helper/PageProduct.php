<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

\defined('_JEXEC') or die;

/**
 * The product whose page is being drawn, as its page read it: what the variables of the page's texts name when they
 * name no product of their own ({afield 3}, {aproduct weight}, {apayment}). The product view sets it once the product
 * is complete (its fields, its payment and shipping methods and their parts), before any of its texts runs the content
 * plugins; nothing else sets it, so a text of any other page has no product.
 *
 * @since  2.3.0
 */
final class PageProduct
{
    /**
     * The product, or null.
     *
     * @since  2.3.0
     */
    private static ?object $item = null;

    /**
     * Set the product whose page is drawn; null when the page draws none.
     *
     * @param object|null $item The product as its page read it.
     *
     * @since  2.3.0
     */
    public static function set(?object $item): void
    {
        self::$item = $item;
    }

    /**
     * The product whose page is drawn, or null.
     *
     * @since  2.3.0
     */
    public static function get(): ?object
    {
        return self::$item;
    }
}

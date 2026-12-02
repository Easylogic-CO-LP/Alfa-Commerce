<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Session\Session;

/**
 * The addresses of the modals the editor buttons open, the one place that knows them: as Joomla's own buttons do,
 * each is a screen of the component in tmpl=component, its list kept apart from the full screen's (modal=1), whose
 * rows put a token where the editor's cursor is through Joomla's modal-content-select script.
 *
 *   fields()             the shop's fields, for {afield 3} (the Product field button);
 *   productsForFields()  the products, to choose the one a field variable names (item=) in a text of no product;
 *   products()           the products and their variants, for {aitem 12} and {aitem 12 variant=17} (the Alfa product
 *                        button);
 *   categories()         the categories, for {acategory 5} (the same button).
 *
 * The editor and the screen it writes on travel with every step, so a search, a page of the list or the next step
 * stays in the same dialog for the same editor. Each address is relative (index.php?...), as Joomla's editor script
 * and Route::_() take it.
 *
 * @since  2.3.0
 */
final class EditorModals
{
    /**
     * The screen of a product's own texts (option.view): a field variable there names the page's product, with no item=.
     *
     * @since  2.3.0
     */
    public const PRODUCT_SCREEN = 'com_alfa.item';

    /**
     * The screen of a page section's body: a field variable there names the product of the page the section is drawn
     * on, unless it names one product with item=.
     *
     * @since  2.3.0
     */
    public const SECTION_SCREEN = 'com_alfa.pagesection';

    /**
     * The fields modal: the shop's fields, each put in the text as a variable for the screen it is written on.
     *
     * @param string $screen The editor's screen, as option.view ({@see self::PRODUCT_SCREEN}, ...).
     * @param int $itemId The product: on a product's screen the product being edited (0 while it is new), elsewhere the
     *                    product chosen for item=, 0 for none.
     * @param string $editor The editor's id.
     *
     * @since  2.3.0
     */
    public static function fields(string $screen, int $itemId, string $editor): string
    {
        return self::address(view: 'itemfields', query: ['context' => $screen, 'item' => max(0, $itemId)], editor: $editor);
    }

    /**
     * The products modal of the fields' first step: a product's name opens the fields modal for that product.
     *
     * @param string $screen The editor's screen, as option.view.
     * @param string $editor The editor's id.
     *
     * @since  2.3.0
     */
    public static function productsForFields(string $screen, string $editor): string
    {
        return self::address(view: 'items', query: ['fields' => 1, 'context' => $screen], editor: $editor);
    }

    /**
     * The products modal of the Alfa product button: a product's name puts {aitem 12} in the text, a variant's
     * {aitem 12 variant=17}.
     *
     * @param string $editor The editor's id.
     *
     * @since  2.3.0
     */
    public static function products(string $editor): string
    {
        return self::address(view: 'items', query: [], editor: $editor);
    }

    /**
     * The categories modal of the Alfa product button: a category's name puts {acategory 5} in the text, with the
     * choices made above the list.
     *
     * @param string $editor The editor's id.
     *
     * @since  2.3.0
     */
    public static function categories(string $editor): string
    {
        return self::address(view: 'categories', query: [], editor: $editor);
    }

    /**
     * A modal's address: the view's modal layout in tmpl=component, kept apart from its screen (modal=1), with what the
     * step carries, the editor and the form token.
     *
     * @param string $view The list view.
     * @param array<string, int|string> $query What the step carries.
     * @param string $editor The editor's id.
     *
     * @since  2.3.0
     */
    private static function address(string $view, array $query, string $editor): string
    {
        $query = ['option' => 'com_alfa', 'view' => $view, 'layout' => 'modal', 'tmpl' => 'component', 'modal' => 1]
            + $query
            + ['editor' => $editor, Session::getFormToken() => 1];

        return 'index.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}

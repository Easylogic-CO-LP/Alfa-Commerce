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
 * The links a text's editor puts to the shop's products, categories and manufacturers: Joomla's Link window (TinyMCE's
 * Link, then Browse) lists them in tabs of their own, as it lists articles, and a click puts the record's link in the
 * window's address box. The tabs are offered by System - Alfa Commerce Sync (Alfasync::onEditorButtonsSetup()), each
 * opening the modal layout of its list (tmpl/items/modal.php, tmpl/categories/modal.php, tmpl/manufacturers/modal.php),
 * whose rows carry the link built here.
 *
 * A link is the record's plain address with its number, never its alias, as Joomla's article picker puts an article's:
 * Joomla's System - SEF plugin turns it into the page's address each time the text is shown, so it follows a changed
 * alias, a moved menu item and the visitor's language. The records hold no language of their own (each is translated
 * in every language), so no link names one. A product's link names the category it goes through, as the shop's lists
 * and the product page's canonical address name it ({@see CategoryAncestry::linkCategory()}): its main category when
 * that category's page opens, else the first of its categories whose page opens, else none (0).
 *
 *     EditorLinks::product(itemId: 12, categoryId: 3);   // index.php?option=com_alfa&view=item&id=12&category_id=3
 *     EditorLinks::category(categoryId: 3);              // index.php?option=com_alfa&view=items&category_id=3
 *     EditorLinks::manufacturer(manufacturerId: 5);      // index.php?option=com_alfa&view=manufacturer&id=5
 *
 * @since  2.3.0
 */
final class EditorLinks
{
    /**
     * The tabs, by their key in Joomla's list of link sources (editor-link-providers), in the order the window lists them,
     * after Joomla's own: the administrator list each tab opens in its modal layout, the language key of the tab's name
     * (System - Alfa Commerce Sync's language file) and its icon. The keys are Alfa's own, alfa_ and the record, so they
     * meet none of Joomla's (article, contact, menu, media) nor a key another extension names after itself.
     *
     * @var array<string, array{view: string, title: string, icon: string}>
     *
     * @since  2.3.0
     */
    public const SOURCES = [
        'alfa_product' => ['view' => 'items', 'title' => 'PLG_SYSTEM_ALFASYNC_LINK_PRODUCT', 'icon' => 'cube'],
        'alfa_category' => ['view' => 'categories', 'title' => 'PLG_SYSTEM_ALFASYNC_LINK_CATEGORY', 'icon' => 'folder'],
        'alfa_manufacturer' => ['view' => 'manufacturers', 'title' => 'PLG_SYSTEM_ALFASYNC_LINK_MANUFACTURER', 'icon' => 'briefcase'],
    ];

    /**
     * The address a tab opens: the list's modal layout, in the component's own page frame, with its search, filters and
     * pages kept apart from the list screen's (modal=1). The Link window adds the form token itself.
     *
     * @param string $view The administrator list: items, categories or manufacturers.
     *
     * @since  2.3.0
     */
    public static function pickerAddress(string $view): string
    {
        return 'index.php?option=com_alfa&view=' . rawurlencode($view) . '&layout=modal&tmpl=component&modal=1';
    }

    /**
     * A product's link: its number and the category it goes through (0 for none).
     *
     * @param int $itemId The product.
     * @param int $categoryId The category the link goes through, 0 for none.
     *
     * @since  2.3.0
     */
    public static function product(int $itemId, int $categoryId): string
    {
        return 'index.php?option=com_alfa&view=item&id=' . $itemId . '&category_id=' . max(0, $categoryId);
    }

    /**
     * The category a product's link goes through, read from its row in the products list: its main category
     * (id_category_default) and its categories (categories, keyed by their numbers), as the shop's lists choose it.
     *
     * @param object $row The product's row of the administrator's products list.
     *
     * @since  2.3.0
     */
    public static function productCategory(object $row): int
    {
        return CategoryAncestry::linkCategory(
            default:     (int) ($row->id_category_default ?? 0),
            categoryIds: array_map('intval', array_keys((array) ($row->categories ?? []))),
        );
    }

    /**
     * A category's link: the page of its products.
     *
     * @param int $categoryId The category.
     *
     * @since  2.3.0
     */
    public static function category(int $categoryId): string
    {
        return 'index.php?option=com_alfa&view=items&category_id=' . $categoryId;
    }

    /**
     * A manufacturer's link: its page.
     *
     * @param int $manufacturerId The manufacturer.
     *
     * @since  2.3.0
     */
    public static function manufacturer(int $manufacturerId): string
    {
        return 'index.php?option=com_alfa&view=manufacturer&id=' . $manufacturerId;
    }
}

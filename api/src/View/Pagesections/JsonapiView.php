<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Pagesections;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Api\View\ApiItemView;
use Alfa\Component\Alfa\Api\View\ListsTranslations;

/**
 * The Page sections view: the shop's page sections as the Page sections screen keeps them, in the order the product
 * page shows them, each with its placement on the product page (sections, title, price, short-description,
 * full-description, near-add-to-cart, specifications, or manual for Not shown automatically, printed only where its
 * code {asection 164} stands in a product's text or a template override prints it; the code and an override print a
 * section of any other placement too, besides its place), its publishing dates (UTC, null for no bound), its viewing
 * access level (the id of a Joomla access level, 1 for Public), the ids of the categories it applies to (none for
 * every product), whether they reach their subcategories (with_subcategories, 1 or 0) and the ids of the categories it
 * is not shown in (excluded_categories, with the categories below them). Its body is a text with variables, {afield 3},
 * {ashipping}, as written.
 *
 * @since  2.3.0
 */
class JsonApiView extends ApiItemView
{
    use ListsTranslations;

    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'section_key',
        'title',
        'body',
        'placement',
        'categories',
        'with_subcategories',
        'excluded_categories',
        'state',
        'publish_up',
        'publish_down',
        'access',
        'ordering',
        'modified',
        'translations',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderList = [
        'id',
        'section_key',
        'title',
        'placement',
        'categories',
        'with_subcategories',
        'excluded_categories',
        'state',
        'publish_up',
        'publish_down',
        'access',
        'ordering',
        'modified',
    ];

    /**
     * The translations a list row carries with include=translations (ListsTranslations).
     *
     * @return array{0: string, 1: string, 2: string[]}
     *
     * @since  2.3.0
     */
    protected function translationSource(): array
    {
        return [PageSectionRecords::TABLE, PageSectionRecords::LANG_PK, PageSectionRecords::TEXTS];
    }

    /**
     * A section as it is answered: its categories of both lists as their ids, the list's named rows and the record's
     * ids alike.
     *
     * @param object $item The model item.
     *
     * @return object
     *
     * @since  2.3.0
     */
    protected function prepareItem($item)
    {
        foreach (['categories', 'excluded_categories'] as $list) {
            if (\is_object($item) && isset($item->{$list})) {
                $item->{$list} = array_values(array_map(
                    static fn (mixed $category): int => (int) (\is_array($category) ? ($category['id'] ?? 0) : $category),
                    (array) $item->{$list},
                ));
            }
        }

        if (\is_object($item) && isset($item->with_subcategories)) {
            $item->with_subcategories = (int) $item->with_subcategories;
        }

        return parent::prepareItem($item);
    }
}

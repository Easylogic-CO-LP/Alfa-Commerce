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
use Alfa\Component\Alfa\Api\View\ListsTranslations;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The Page sections view: the shop's page sections as the Page sections screen keeps them, in the order the product
 * page shows them, each with the ids of the categories it applies to (none for every product).
 *
 * @since  2.3.0
 */
class JsonApiView extends BaseApiView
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
        'type',
        'field_id',
        'title',
        'body',
        'categories',
        'state',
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
        'type',
        'field_id',
        'title',
        'categories',
        'state',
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
     * A section as it is answered: its categories as their ids, the list's named rows and the record's ids alike.
     *
     * @param object $item The model item.
     *
     * @return object
     *
     * @since  2.3.0
     */
    protected function prepareItem($item)
    {
        if (\is_object($item) && isset($item->categories)) {
            $item->categories = array_values(array_map(
                static fn (mixed $category): int => (int) (\is_array($category) ? ($category['id'] ?? 0) : $category),
                (array) $item->categories,
            ));
        }

        return parent::prepareItem($item);
    }
}

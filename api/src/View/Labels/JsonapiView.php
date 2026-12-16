<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Labels;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryScope;
use Alfa\Component\Alfa\Api\View\ApiItemView;
use Alfa\Component\Alfa\Api\View\ListsTranslations;

/**
 * The Labels view: the shop's labels as the Labels screen keeps them, each with the ids of the categories whose
 * products show it by themselves (none: only the products given it one by one), whether they reach their
 * subcategories (with_subcategories, 1 or 0) and the ids of the categories it is not shown in (excluded_categories,
 * with the categories below them), as a page section states its own; in the list, how many products show it
 * (item_count).
 *
 * @since  3.0.0
 */
class JsonApiView extends ApiItemView
{
    use ListsTranslations;

    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  3.0.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'name',
        'bg',
        'color',
        'class',
        'list_slot',
        'item_slot',
        'corner',
        'categories',
        'with_subcategories',
        'excluded_categories',
        'filterable',
        'state',
        'publish_up',
        'publish_down',
        'ordering',
        'modified',
        'translations',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  3.0.0
     */
    protected $fieldsToRenderList = [
        'id',
        'name',
        'bg',
        'color',
        'corner',
        'categories',
        'with_subcategories',
        'excluded_categories',
        'filterable',
        'state',
        'publish_up',
        'publish_down',
        'item_count',
        'ordering',
        'modified',
    ];

    /**
     * The translations a list row carries with include=translations (ListsTranslations).
     *
     * @return array{0: string, 1: string, 2: string[]}
     *
     * @since  3.0.0
     */
    protected function translationSource(): array
    {
        return ['#__alfa_labels', 'id_label', ['name']];
    }

    /**
     * A label as it is answered: its categories of both lists as their ids, the list's named rows and the record's
     * ids alike.
     *
     * @param object $item The model item.
     *
     * @return object
     *
     * @since  3.0.0
     */
    protected function prepareItem($item)
    {
        foreach ([CategoryScope::FIELD_CATEGORIES, CategoryScope::FIELD_EXCLUDED] as $list) {
            if (\is_object($item) && isset($item->{$list})) {
                $item->{$list} = array_values(array_map(
                    static fn (mixed $category): int => (int) (\is_array($category) ? ($category['id'] ?? 0) : $category),
                    (array) $item->{$list},
                ));
            }
        }

        if (\is_object($item) && isset($item->{CategoryScope::SUBCATEGORIES})) {
            $item->{CategoryScope::SUBCATEGORIES} = (int) $item->{CategoryScope::SUBCATEGORIES};
        }

        return parent::prepareItem($item);
    }
}

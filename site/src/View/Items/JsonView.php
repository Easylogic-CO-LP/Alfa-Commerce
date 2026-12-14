<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\View\Items;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Alfa\Component\Alfa\Site\Model\ItemsModel;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\View\JsonView as BaseJsonView;
use Joomla\CMS\Response\JsonResponse;

/**
 * JSON View class for a list of Alfa items.
 *
 * @since  1.0.0
 */
class JsonView extends BaseJsonView
{
    /**
     * The items to display
     *
     * @var array
     * @since  1.0.0
     */
    protected $items;

    /**
     * The pagination object
     *
     * @var \Joomla\CMS\Pagination\Pagination
     * @since  1.0.0
     */
    protected $pagination;

    /**
     * The model state
     *
     * @var \Joomla\CMS\Object\CMSObject
     * @since  1.0.0
     */
    protected $state;

    /**
     * The component parameters
     *
     * @var \Joomla\Registry\Registry
     * @since  1.0.0
     */
    protected $params;

    /**
     * The subcategories list
     *
     * @var array
     * @since  1.0.0
     */
    protected $categories;

    /**
     * The current category
     *
     * @var object|null
     * @since  1.0.0
     */
    protected $category;

    /**
     * Display the view
     *
     * @param string $tpl Template name
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        header('Content-Type: application/json; charset=utf-8');

        $app = Factory::getApplication();
        $this->params = PageParams::of($app);

        $itemsModel = Models::of($this->getModel(), ItemsModel::class);

        // The category first: a category whose page does not open to the visitor is refused with a 404 before its
        // products are read, as its page is.
        $this->category = $itemsModel->getItemsCategory();

        // Get data from model
        $this->items = $itemsModel->getItems();
        $this->pagination = $itemsModel->getPagination();
        $this->state = $itemsModel->getState();
        $this->categories = $itemsModel->getItemsCategories();

        // Check for errors from the model
        if (count($errors = $this->get('Errors'))) {
            echo new JsonResponse(null, implode(', ', $errors), true);
            $app->close();
        }

        // THE SAME ATTRIBUTION AS THE LISTING: this read is the listing's, so a provider
        // may mint for it. `event` and `order` for the result set, each item's global position
        // from 1, and no-store when the handle belongs to this response alone.
        $attribution = $itemsModel->getResultAttribution();
        $hasHandle = $attribution !== null && $attribution->hasHandle();
        $offset = $this->pagination->limitstart;

        if ($hasHandle && \is_array($this->items)) {
            foreach (array_values($this->items) as $index => $item) {
                if (\is_object($item)) {
                    $item->position = $offset + $index + 1;
                }
            }
        }

        if ($attribution !== null && $attribution->excludesSharing()) {
            header('Cache-Control: no-store, private');
        }

        // Build response data
        $data = [
            'event' => $hasHandle ? $attribution->handle : null,
            'order' => $hasHandle ? $attribution->order : null,
            'items' => $this->items,
            'pagination' => $this->preparePaginationData(),
            'state' => $this->prepareStateData(),
            'categories' => $this->categories,
        ];

        // Add current category if exists
        if (!empty($this->category)) {
            $data['category'] = $this->prepareCategoryData();
        }

        // Send JSON response
        echo new JsonResponse($data, 'Items fetched successfully', false);

        $app->close();
    }

    /**
     * Prepare pagination data
     *
     * @return array
     *
     * @since  1.0.0
     */
    protected function preparePaginationData()
    {
        $paginationData = [
            'total' => (int) $this->pagination->total,
            'limitstart' => (int) $this->pagination->limitstart,
            'limit' => (int) $this->pagination->limit,
            'pagesTotal' => (int) $this->pagination->pagesTotal,
            'pagesCurrent' => (int) $this->pagination->pagesCurrent,
        ];

        // Add pagination links if multiple pages exist
        if ($this->pagination->pagesTotal > 1) {
            $paginationData['links'] = $this->preparePaginationLinks();
        }

        return $paginationData;
    }

    /**
     * Prepare pagination links
     *
     * @return array
     *
     * @since  1.0.0
     */
    protected function preparePaginationLinks()
    {
        $links = [];
        $paginationDataObj = $this->pagination->getData();
        // Joomla's pagination gives its links as a page prints them; this answer gives the address itself.
        $address = static fn (mixed $link): string => htmlspecialchars_decode((string) $link, ENT_COMPAT);

        // Previous page link
        if ($this->pagination->pagesCurrent > 1 && !empty($paginationDataObj->previous->link)) {
            $links['previous'] = $address($paginationDataObj->previous->link);
        }

        // Next page link
        if ($this->pagination->pagesCurrent < $this->pagination->pagesTotal && !empty($paginationDataObj->next->link)) {
            $links['next'] = $address($paginationDataObj->next->link);
        }

        // First page link
        if (!empty($paginationDataObj->start->link)) {
            $links['first'] = $address($paginationDataObj->start->link);
        }

        // Last page link
        if (!empty($paginationDataObj->end->link)) {
            $links['end'] = $address($paginationDataObj->end->link);
        }

        // Individual page links
        if (!empty($paginationDataObj->pages)) {
            $links['pages'] = [];

            foreach ($paginationDataObj->pages as $page) {
                $links['pages'][] = [
                    'number' => (int) $page->text,
                    'link' => !empty($page->link) ? $address($page->link) : null,
                    'active' => (bool) ($page->active ?? false),
                ];
            }
        }

        return $links;
    }

    /**
     * Prepare state data
     *
     * @return array
     *
     * @since  1.0.0
     */
    protected function prepareStateData()
    {
        return [
            'ordering' => $this->state->get('list.ordering'),
            'direction' => $this->state->get('list.direction'),
            'search' => $this->state->get('filter.search', ''),
            'category_id' => (int) $this->state->get('filter.category_id', 0),
        ];
    }

    /**
     * Prepare category data
     *
     * @return array
     *
     * @since  1.0.0
     */
    protected function prepareCategoryData()
    {
        return [
            'id' => (int) $this->category->id,
            'name' => $this->category->name,
            'alias' => $this->category->alias,
            'desc' => $this->category->desc ?? '',
            'parent_id' => (int) ($this->category->parent_id ?? 0),
        ];
    }
}

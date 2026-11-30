<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchIntent;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The storefront catalogue controller: READ ONLY.
 *
 * Served by the SITE models, so it answers the storefront's question ("what
 * may this visitor buy, at what price?") rather than the back office's ("what
 * rows exist?"). Only published, in-window, access-allowed products appear,
 * and a product set to hide from listings while it has no salable stock
 * (stock_action, StockVisibilityPolicy) is left out of the list until it has.
 *
 * Never gains write routes: the site models have no getForm()/validate()/
 * save(), and back-office editing already lives at v1/alfa/items.
 *
 * @since  2.0.0
 */
class CatalogitemsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.0.0
     */
    protected $contentType = 'catalogitems';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.0.0
     */
    protected $default_view = 'catalogitems';

    /**
     * Gate this tree on the catalogue's own view permission.
     *
     *
     * @since  2.0.0
     */
    protected function aclSection(): string
    {
        return 'items';
    }

    /**
     * Catalogue list view amended to add filtering of data. A page holds at most
     * {@see HasApiGuards::LIST_PAGE_MOST} products, each priced ({@see HasApiGuards::boundListPage()}). A filter[search]
     * is a listing's search, as the storefront's listing runs it ({@see SearchIntent::ofListingPage()}): it reads up to
     * {@see \Alfa\Component\Alfa\Site\Model\ItemsModel::SEARCH_CANDIDATE_LIMIT} matches, read a page at a time
     * with page[offset]; one that matched more says so in meta.warnings, code search_limit, and one that could not read
     * every product while the shop builds its search index, code search_partial
     * ({@see \Alfa\Component\Alfa\Api\View\Catalogitems\JsonApiView::displayList()}).
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
            // A list is a listing, never a type-ahead: its search reads the listing's candidates and declares its pages
            // as the storefront's listing does, the first the search expressed and the next ones that search continued.
            $this->modelState->set('search.intent', SearchIntent::ofListingPage(offset: (int) ($this->input->get('page', [], 'array')['offset'] ?? 0))->value);
        }

        if (\array_key_exists('category', $apiFilterInfo)) {
            $this->modelState->set('filter.category', [RequestScalar::member($apiFilterInfo, 'category', 'INT', 'filter')]);
        }

        if (\array_key_exists('manufacturer', $apiFilterInfo)) {
            $this->modelState->set('filter.manufacturer', [RequestScalar::member($apiFilterInfo, 'manufacturer', 'INT', 'filter')]);
        }

        // New arrivals: filter[new]=1 lists only the products that count as new (NewProducts: each product's own
        // choice, else the shop's days).
        if (\array_key_exists('new', $apiFilterInfo)) {
            $this->modelState->set('filter.new', (int) (bool) RequestScalar::member($apiFilterInfo, 'new', 'INT', 'filter'));
        }

        // Featured: filter[featured]=1 lists only the featured products, as a menu item set to featured products only.
        // The storefront lists no products for not being featured, so 0 is refused rather than read as no filter.
        $featured = $this->featuredFilter(filters: $apiFilterInfo);

        if ($featured === 0) {
            throw new Save('filter[featured] takes 1 here, the featured products only: the catalogue has no list of the others.', 400);
        }

        if ($featured === 1) {
            $this->modelState->set('filter.featured', 1);
        }

        // The products that tick any of the labels: filter[label][]=3&filter[label][]=5, or one id.
        if (\array_key_exists('label', $apiFilterInfo)) {
            $this->modelState->set('filter.label', array_values(array_filter(array_map('intval', (array) $apiFilterInfo['label']))));
        }

        // The products whose price for the caller comes from any of the discount rules now, as the storefront's filter
        // reads it: filter[discount][]=14&filter[discount][]=15, or one id.
        if (\array_key_exists('discount', $apiFilterInfo)) {
            $this->modelState->set('filter.discount', array_values(array_filter(array_map('intval', (array) $apiFilterInfo['discount']))));
        }

        // The storefront never shows anything but published products.
        $this->modelState->set('filter.state', '1');

        $apiListInfo = $this->input->get('list', [], 'array');

        if (\array_key_exists('ordering', $apiListInfo)) {
            $this->modelState->set('list.ordering', RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list'));
        }

        if (\array_key_exists('direction', $apiListInfo)) {
            $this->modelState->set('list.direction', RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'));
        }

        return parent::displayList();
    }
}

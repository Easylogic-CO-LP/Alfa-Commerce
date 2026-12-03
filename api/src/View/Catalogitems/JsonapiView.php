<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Catalogitems;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Alfa\Component\Alfa\Api\Model\CatalogitemsModel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The storefront catalogue view.
 *
 * The list stays deliberately leaner than the item: JsonApiView runs
 * prepareItem() per row, so anything expensive here is paid page-size times.
 *
 * Stock is rendered as the storefront resolves it from the inventory ledger:
 * `stock` and `available_quantity` are the active unit's physical and salable
 * quantities, `stockStatus` the stock verdict (in_stock, backorder or
 * out_of_stock) and `cartState` the add-to-cart verdict. Both lists carry
 * the verdicts, which the site models have already computed per row.
 *
 * `labels` is the list of labels the storefront shows on the product (the product page's for the item, the card's for
 * the list), each {key, name, corner}, read only: the New label, the shop's labels the product ticks, its own labels
 * (custom-1, custom-2 and so on, in the product's order).
 *
 * @since  2.0.0
 */
class JsonApiView extends BaseApiView
{
    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  2.0.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'name',
        'alias',
        'short_desc',
        'full_desc',
        'meta_title',
        'meta_desc',
        'sku',
        'gtin',
        'mpn',
        'stock',
        'available_quantity',
        'stockStatus',
        'manage_stock',
        'stock_action',
        'stock_low_message',
        'stock_zero_message',
        'is_virtual',
        'width',
        'height',
        'depth',
        'weight',
        'quantity_min',
        'quantity_max',
        'quantity_step',
        'price',
        'discount_rules',
        'featured',
        'labels',
        'categories',
        'manufacturers',
        'medias',
        'fields',
        'options',
        'combinations',
        'informational',
        'variant',
        'cartState',
        'payment_methods',
        'shipment_methods',
        'publish_up',
        'publish_down',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  2.0.0
     */
    protected $fieldsToRenderList = [
        'id',
        'name',
        'alias',
        'sku',
        'stock',
        'available_quantity',
        'stockStatus',
        'is_virtual',
        'price',
        'featured',
        'medias',
        'labels',
        'variant',
        'cartState',
    ];

    /**
     * The list, and meta.prices-pending when the caller's own prices are not in the price index yet: the list was then
     * neither sorted nor narrowed by a price or a discount rule (ItemsModel::pricesPending()); the prices it carries are
     * the caller's own.
     *
     * A filter[search] that matched more products than one search reads lists the products of the first matches only
     * (ItemsModel::getSearchLimit()), and meta.warnings says so, {code: search_limit, detail, parameter: filter[search]},
     * beside the answer's other warnings, so a caller narrows the search instead of taking the list for every match. One
     * that could not read every product while the shop builds its search index (ItemsModel::searchPartial()) says so
     * the same way, code search_partial: the list may lack products that match.
     *
     * @param array|null $items The items, prepared; read from the model when null.
     *
     * @return string The document.
     *
     * @since  2.3.0
     */
    public function displayList(?array $items = null)
    {
        $model = Models::of($this->getModel(), CatalogitemsModel::class);

        if ($items === null) {
            $items = [];

            foreach ($model->getItems() ?: [] as $item) {
                $items[] = $this->prepareItem($item);
            }
        }

        if ($model->pricesPending()) {
            ApiDocument::of($this->getDocument())->addMeta('prices-pending', true);
        }

        $searchLimit = $model->getSearchLimit();

        if ($searchLimit !== null) {
            // addMeta() replaces a key: the warnings already given (the page bound's) are kept before this one.
            $document = ApiDocument::of($this->getDocument());
            $document->addMeta('warnings', [...(array) ($document->toArray()['meta']['warnings'] ?? []), [
                'code' => 'search_limit',
                'detail' => Text::sprintf('COM_ALFA_API_SEARCH_LIMIT', $searchLimit),
                'parameter' => 'filter[search]',
            ]]);
        }

        if ($model->searchPartial()) {
            // The same way: after the warnings already given.
            $document = ApiDocument::of($this->getDocument());
            $document->addMeta('warnings', [...(array) ($document->toArray()['meta']['warnings'] ?? []), [
                'code' => 'search_partial',
                'detail' => Text::sprintf('COM_ALFA_ITEMS_LIST_SEARCH_PARTIAL', WordIndex::LIVE_ITEMS),
                'parameter' => 'filter[search]',
            ]]);
        }

        return parent::displayList($items);
    }
}

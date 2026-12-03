<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Shipmentmethods;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Api\View\ListsRequestTasks;
use Alfa\Component\Alfa\Api\View\ListsTranslations;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The Shipments view
 *
 * @since  1.0.0
 */
class JsonApiView extends BaseApiView
{
    use ListsRequestTasks;
    use ListsTranslations;

    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  1.0.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'name',
        'description',
        'type',
        'color',
        'bg_color',
        'show_on_product',
        'price_entry_mode',
        // How the method's charge is taxed: fixed (its own taxes), proportional or highest (by the order's goods).
        'shipping_tax_mode',
        'categories',
        // The categories the method does not deliver; categories are the ones it serves only.
        'excluded_categories',
        'manufacturers',
        'places',
        'users',
        'usergroups',
        'taxes',
        'ordering',
        'state',
        'translations',
        // The method's image, as a manufacturer's: its media rows; a write sends `media` (or `medias`).
        'medias',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  1.0.0
     */
    protected $fieldsToRenderList = [
        'id',
        'name',
        'type',
        'color',
        'bg_color',
        'show_on_product',
        'price_entry_mode',
        'shipping_tax_mode',
        'ordering',
        'state',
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
        return ['#__alfa_shipments', 'id_shipment', []];
    }
}

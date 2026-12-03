<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Paymentmethods;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Api\View\ListsRequestTasks;
use Alfa\Component\Alfa\Api\View\ListsTranslations;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The Payments view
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
        'categories',
        'manufacturers',
        'places',
        'users',
        'usergroups',
        // The shipping methods it may be paid with (0 for every one), as its form's Shipping methods field.
        'shipments',
        // The method's fee: a fixed amount and a percentage, what they mean and the tax rules the fee carries.
        'fee_amount',
        'fee_percent',
        'fee_entry_mode',
        'fee_taxes',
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
        'fee_amount',
        'fee_percent',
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
        return ['#__alfa_payments', 'id_payment', []];
    }
}

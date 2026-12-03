<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Reservations;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The stock reservations, as the Reservations screen lists them: what each holds (quantity, fulfilled_quantity,
 * released_quantity), for which product, variant and location, its state, what made it (source_type, source_id,
 * source_line_id, operation_id, correlation_id), when it expires and the priority it claims its stock with.
 *
 * @since  2.3.0
 */
class JsonApiView extends BaseApiView
{
    /**
     * The fields of a reservation.
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderList = [
        'id',
        'item_id',
        'combination_id',
        'location_id',
        'quantity',
        'fulfilled_quantity',
        'released_quantity',
        'state',
        'source_type',
        'source_id',
        'source_line_id',
        'expires_at',
        'priority',
        'operation_id',
        'correlation_id',
        'note',
        'created',
        'created_by',
        'modified',
        'location_title',
        'item_sku',
        'name',
    ];
}

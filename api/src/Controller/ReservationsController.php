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
use Joomla\CMS\MVC\Controller\ApiController;

/**
 * The stock reservations, read as the Reservations screen lists them (its list model, ReservationsModel), asking what
 * the screen asks (Inventory Movements: View). Reservations are made and let go by the orders they hold stock for,
 * never through this resource.
 *
 * @since  2.3.0
 */
class ReservationsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'reservations';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'reservations';

    /**
     * GET v1/alfa/inventory/reservations: the reservations, newest first, with the screen's filters, each under the name
     * the screen's filter form gives it: filter[search] (id:<product id>, source:<source id>, or a word of the sku, the
     * source type or the note), filter[state] (active, fulfilled, released, expired, cancelled, or partial: active
     * and partly fulfilled), filter[date_start] and filter[date_end] (when it was made; UTC, as every date bound of the
     * API: a bound without a zone is a UTC time, a day the UTC day, and a bound with Z or an offset keeps its own zone).
     * list[ordering] (id, created, state, expires_at) and list[direction] order it.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        foreach (['search' => 'STRING', 'state' => 'CMD', 'date_start' => 'STRING', 'date_end' => 'STRING'] as $name => $filter) {
            if (\array_key_exists($name, $apiFilterInfo)) {
                $this->modelState->set('filter.' . $name, RequestScalar::member($apiFilterInfo, $name, $filter, 'filter'));
            }
        }

        $this->modelState->set('filter.date_zone', 'UTC');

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

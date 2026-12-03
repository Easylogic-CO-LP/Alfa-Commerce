<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\OutboundModel;

/**
 * One change the shop owes or owed a consumer of its changes (GET v1/alfa/outbound/deliveries/:id, and a webhook's
 * GET v1/alfa/webhooks/:id/deliveries/:deliveryId): the outgoing notifications' own reading narrowed to the one change,
 * so the record and the list never read a change differently. A webhook's route pins the reading to its webhook in the
 * model's state, as its list does.
 *
 * @since  2.3.0
 */
class OutbounddeliveryModel extends OutboundModel
{
    /**
     * The change, or false when there is none (or none of the consumer the state pins).
     *
     * @param int|null $pk The change; the state's when null.
     *
     * @return object|false
     *
     * @since  2.3.0
     */
    public function getItem($pk = null)
    {
        $id = (int) ($pk ?? $this->getState($this->getName() . '.id'));

        if ($id <= 0) {
            return false;
        }

        $this->setState('filter.search', '#' . $id);
        $this->setState('list.start', 0);
        $this->setState('list.limit', 1);

        return $this->getItems()[0] ?? false;
    }
}

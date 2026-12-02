<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\WebhookdeliveriesModel;

/**
 * One change a webhook is or was owed (GET v1/alfa/webhooks/:id/deliveries/:deliveryId): the webhook's deliveries read
 * as its Deliveries tab reads them, narrowed to the one change, so the record and the list never read a change
 * differently. The controller pins the reading to the webhook in the model's state.
 *
 * @since  2.3.0
 */
class WebhookdeliveryModel extends WebhookdeliveriesModel
{
    /**
     * The change, or false when the webhook was not owed it.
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

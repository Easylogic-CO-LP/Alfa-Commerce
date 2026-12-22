<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Event\Shipments;

use Alfa\Component\Alfa\Site\Service\Order\Shipment;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * onAdminShipmentCancel: asked before staff or a REST client delete one shipment or set it to cancelled, at the plugin
 * the shipment records, so a parcel booked with a carrier is not dropped here while it stays booked there.
 *
 * Answered as onAdminOrderDelete is: setError() with a reason, or setResult(false) with none, refuses; no answer
 * allows. getOrder() is the order, getShipment() the shipment as it stands, before the change, and isDelete() tells the
 * two changes apart. A change the plugin makes itself does not ask it.
 *
 * @since  3.0.1
 */
class AdminShipmentCancelEvent extends AdminOrderDeleteEvent
{
    /**
     * The shipment that is to be deleted or cancelled, as it stands now.
     *
     * @since  3.0.1
     */
    public function getShipment(): Shipment
    {
        return Shipment::of($this->getMethod());
    }

    /**
     * Whether the shipment is deleted; false when it is set to cancelled and stays on the order.
     *
     * @since  3.0.1
     */
    public function isDelete(): bool
    {
        return (bool) ($this->arguments['deletes'] ?? false);
    }
}

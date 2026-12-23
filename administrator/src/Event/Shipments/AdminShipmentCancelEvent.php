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
 * onAdminShipmentCancel: asked before staff or a REST client delete one shipment, set it to cancelled or move it to
 * another shipping method, at the plugin the shipment records, so a parcel booked with a carrier is not dropped here
 * while it stays booked there.
 *
 * Answered as onAdminOrderDelete is: setError() with a reason, or setResult(false) with none, refuses; no answer
 * allows. getOrder() is the order and getShipment() the shipment as it stands, before the change. isDelete() and
 * getNewMethodId() tell the changes apart: neither, and the shipment is set to cancelled. A change the plugin makes
 * itself does not ask it.
 *
 * @since  3.0.1
 */
class AdminShipmentCancelEvent extends AdminOrderDeleteEvent
{
    /**
     * The shipment that is to be deleted, cancelled or moved, as it stands now: the Shipment reader (id(), status(),
     * trackingNumber(), and row() for the stored row), not the row itself that the action events' getShipment()
     * (onGetActions, onExecuteAction) hands out. The reader has no ->id.
     *
     * @since  3.0.1
     */
    public function getShipment(): Shipment
    {
        return Shipment::of($this->getMethod());
    }

    /**
     * Whether the shipment is deleted; false when it stays on the order, cancelled or with another shipping method.
     *
     * @since  3.0.1
     */
    public function isDelete(): bool
    {
        return (bool) ($this->arguments['deletes'] ?? false);
    }

    /**
     * The shipping method the shipment moves to; 0 when it is not moved. The new method may be one of the same plugin's,
     * with another account of the carrier. A save can set a moved shipment to cancelled too.
     *
     * @since  3.0.1
     */
    public function getNewMethodId(): int
    {
        return (int) ($this->arguments['newMethod'] ?? 0);
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Event\Orders;

\defined('_JEXEC') or die;

use Joomla\CMS\Event\AbstractImmutableEvent;

/**
 * onAlfaOrderActivity: an entry was written on an order's timeline, the one record of everything that happens to an
 * order (OrderModel::logOrderActivity()): created, edited, its status changed, a line, a payment or a parcel added.
 * Raised after the commit of the write it belongs to, in its request, to each listener on its own. Read only.
 *
 * @since  2.3.0
 */
final class OrderActivityEvent extends AbstractImmutableEvent
{
    /**
     * The event's name.
     *
     * @since  2.3.0
     */
    public const NAME = 'onAlfaOrderActivity';

    /**
     * The order.
     *
     * @since  2.3.0
     */
    public function orderId(): int
    {
        return (int) ($this->arguments['orderId'] ?? 0);
    }

    /**
     * What happened, as the timeline names it: order.created, order.edited, order.status_changed, item.added.
     *
     * @since  2.3.0
     */
    public function activity(): string
    {
        return (string) ($this->arguments['activity'] ?? '');
    }

    /**
     * The line, payment or parcel the entry is about, 0 for the order itself.
     *
     * @since  2.3.0
     */
    public function entityId(): int
    {
        return (int) ($this->arguments['entityId'] ?? 0);
    }

    /**
     * Of a payment or a parcel: whether a person wrote it, on a screen of the order or over the REST API. False for
     * what a payment or shipping plugin wrote, and for what followed from another write.
     *
     * @since  2.3.0
     */
    public function byHand(): bool
    {
        return (bool) ($this->arguments['byHand'] ?? false);
    }

    /**
     * Who did it: a user's id, 0 for the system or a customer without an account.
     *
     * @since  2.3.0
     */
    public function actorId(): int
    {
        return (int) ($this->arguments['actorId'] ?? 0);
    }

    /**
     * The entry's facts, as it was written with them; old_status and new_status for a status change.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    public function facts(): array
    {
        return (array) ($this->arguments['facts'] ?? []);
    }
}

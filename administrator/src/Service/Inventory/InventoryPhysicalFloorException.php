<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Inventory;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use RuntimeException;

/**
 * A stock command that would take more from a stock record than it holds, while the shop does not allow a record below
 * zero (Options, General, Stock: Allow negative physical stock). Nothing is written when this is thrown.
 *
 * getMessage() is the English text for logs; noticeText() is the sentence staff read, as its key and values.
 *
 * @since  3.0.0
 */
final class InventoryPhysicalFloorException extends RuntimeException
{
    /**
     * @param int $itemId The item of the refused record.
     * @param int $combinationId The combination of the refused record, 0 for the item unit.
     * @param int $locationId The location of the refused record.
     * @param float $onHand The record's quantity on hand now.
     * @param float $asked The quantity the command would have taken.
     *
     * @since  3.0.0
     */
    public function __construct(
        public readonly int $itemId,
        public readonly int $combinationId,
        public readonly int $locationId,
        public readonly float $onHand,
        public readonly float $asked,
    ) {
        parent::__construct(sprintf(
            'Inventory: %.2f physical at location #%d, %.2f asked; negative physical stock is not permitted.',
            $onHand,
            $locationId,
            $asked,
        ));
    }

    /**
     * The refusal as staff read it, as a parameter ({@see NotificationText}): the unit, the location, what it holds and
     * what was asked of it.
     *
     * @return array{k: string, a: list<mixed>}
     *
     * @since  3.0.0
     */
    public function noticeText(): array
    {
        return NotificationText::key(
            'COM_ALFA_INVENTORY_PHYSICAL_FLOOR_REFUSED',
            InventoryUnitException::labelText(itemId: $this->itemId, combinationId: $this->combinationId),
            InventoryReservedFloorException::locationTitle(locationId: $this->locationId),
            InventoryAvailabilityService::formatQuantity(value: $this->onHand),
            InventoryAvailabilityService::formatQuantity(value: $this->asked),
        );
    }
}

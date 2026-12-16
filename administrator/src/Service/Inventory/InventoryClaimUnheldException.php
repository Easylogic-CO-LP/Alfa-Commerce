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
 * An order's status holds a reservation, and the order has a line that would wait for its stock without one: the line
 * was placed on tracked stock, and its unit does not track stock now. Nothing was reserved and nothing was moved; the
 * order still owes the movement.
 *
 * getMessage() is the English text for logs; noticeText() is the sentence staff read, as its key and values.
 *
 * @see    \Alfa\Component\Alfa\Administrator\Service\Order\InventoryBridge::unheldClaimRefusal()
 * @since  3.0.0
 */
final class InventoryClaimUnheldException extends RuntimeException
{
    /**
     * @param NotificationText $why One sentence per such line.
     *
     * @since  3.0.0
     */
    public function __construct(private readonly NotificationText $why)
    {
        parent::__construct(NotificationText::english($why));
    }

    /**
     * The refusal as staff read it, as a parameter ({@see NotificationText}).
     *
     * @return array{k: string, a: list<mixed>}
     *
     * @since  3.0.0
     */
    public function noticeText(): array
    {
        return $this->why->parameter();
    }
}

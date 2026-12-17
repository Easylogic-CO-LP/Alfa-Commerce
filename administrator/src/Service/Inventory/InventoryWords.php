<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Inventory;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Throwable;

/**
 * What staff read of a stock movement that was refused or that failed: the one reader of what the stock service throws,
 * for a document's refusal, an order's status change, the notice of a movement that was not made and the order's
 * History.
 *
 * Each answer is a parameter of a text ({@see NotificationText}), so a notice and the History keep it as language keys
 * and their values, and every reader reads it in their own language. {@see self::said()} gives its words now.
 *
 * Plain text: the screen that prints it escapes it.
 *
 * @since  3.0.0
 */
final class InventoryWords
{
    /**
     * The stock service's refusal in a failure's chain, as a whole sentence for staff: stock that reservations hold, a
     * record that would go below zero, an order line whose goods are gone, a unit without stock records or one whose
     * stock cannot be moved, a line its status cannot reserve for, or the sentence of a plugin that refused the
     * movement. Null when the failure is none of these.
     *
     * @param Throwable $failure What was thrown.
     *
     * @return array<string, mixed>|string|null
     *
     * @since  3.0.0
     */
    public static function refusal(Throwable $failure): array|string|null
    {
        $listener = InventoryRefusedException::in($failure);

        if ($listener !== null) {
            return StaffWords::alone($listener->sentence());
        }

        for ($step = $failure; $step !== null; $step = $step->getPrevious()) {
            if ($step instanceof InventoryReservedFloorException || $step instanceof InventoryPhysicalFloorException
                || $step instanceof InventoryIntegrityException || $step instanceof InventoryUnitException
                || $step instanceof InventoryClaimUnheldException
                || ($step instanceof InventoryLineUnresolvedException && $step->lines !== [])) {
                return $step->noticeText();
            }
        }

        return null;
    }

    /**
     * Why a movement was not made, as a whole sentence: the stock service's refusal; one sentence for a database
     * failure, whose text names tables and columns, so it goes to the log; anything else in its own words.
     *
     * @param Throwable $failure What was thrown.
     *
     * @return array<string, mixed>|string
     *
     * @since  3.0.0
     */
    public static function failure(Throwable $failure): array|string
    {
        return self::refusal($failure) ?? (MysqlError::stopped($failure)
            ? NotificationText::key('COM_ALFA_INVENTORY_FAILED_DATABASE')
            : StaffWords::alone(ErrorText::of($failure)));
    }

    /**
     * The words of a refusal or a failure in the request's language. The administrator strings are loaded first: a
     * movement runs from any request that moves an order, a storefront payment callback included.
     *
     * @param array|string $text What {@see self::refusal()} or {@see self::failure()} answered.
     *
     * @since  3.0.0
     */
    public static function said(array|string $text): string
    {
        StaffWords::load();

        return NotificationText::readParameter($text);
    }
}

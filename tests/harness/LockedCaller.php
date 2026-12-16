<?php

/**
 * A suite's rolled-back sandbox stands where core's own locked caller stands, for the suite's own orders only.
 *
 * WHY THIS EXISTS. A provider word never runs inside a transaction of its caller's: PaymentLedger::wordLocked()
 * answers OUTCOME_FAILED, nothing written, because the caller's snapshot may predate the order's lock, so a delivery
 * another connection committed meanwhile would be invisible and one provider refund could be booked twice. The one
 * exception is core's own staff verb, whose transaction takes the order's lock before it reads anything: while it
 * decides, its order is in PaymentLedger::$lockedOrders.
 *
 * A suite that runs provider words inside a transaction it rolls back whole (its $isolated arms, a race suite's
 * replay) is one process that commits nothing there: no other connection can write what it builds inside, and it
 * reads its own work. Such a suite adopts each order it makes, so its words run inside its sandbox as a word sent
 * outside any transaction runs. Nothing else changes: a word sent outside any transaction never meets the refusal,
 * the suites' other processes (harness/ProviderWordWorker.php, harness/RefundStartWorker.php) adopt nothing, and an
 * arm that proves the refusal itself uses an order it does not adopt (or releases it first).
 *
 * WHO CALLS IT. A suite's order maker, once the order exists:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/LockedCaller.php';
 *   \LockedCaller::adopt(orderId: $orderId);
 *
 * The orders are adopted for the life of the process, by id, and released when the suite chooses.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;

final class LockedCaller
{
    /**
     * Words about this order may run inside the suite's own rolled-back transactions.
     *
     * @param int $orderId An order the suite made.
     */
    public static function adopt(int $orderId): void
    {
        // A ledger with no such refusal has nothing to stand aside from.
        if ($orderId <= 0 || !property_exists(PaymentLedger::class, 'lockedOrders')) {
            return;
        }

        $orders = self::orders();
        $orders[$orderId] = true;
        self::property()->setValue(null, $orders);
    }

    /**
     * The order is refused inside a caller's transaction again, as any order is.
     *
     * @param int $orderId An order the suite adopted.
     */
    public static function release(int $orderId): void
    {
        if (!property_exists(PaymentLedger::class, 'lockedOrders')) {
            return;
        }

        $orders = self::orders();
        unset($orders[$orderId]);
        self::property()->setValue(null, $orders);
    }

    /**
     * Whether the order is adopted now.
     *
     * @param int $orderId The order.
     */
    public static function adopted(int $orderId): bool
    {
        return property_exists(PaymentLedger::class, 'lockedOrders') && isset(self::orders()[$orderId]);
    }

    /** @return array<int, true> */
    private static function orders(): array
    {
        return (array) self::property()->getValue();
    }

    private static function property(): \ReflectionProperty
    {
        return new \ReflectionProperty(PaymentLedger::class, 'lockedOrders');
    }
}

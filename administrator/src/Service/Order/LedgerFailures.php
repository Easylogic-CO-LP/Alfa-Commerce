<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

defined('_JEXEC') or die;

/**
 * The writes of an order's payments and parcels that failed in this request.
 *
 * The ledgers answer false for a write a rule refused and for one the database did not take, and queue a sentence for
 * both. Who has to tell them apart (the REST API answers a refusal 409 and a failure 500) reads the count before the
 * write and after it: it grew, so the write failed, and its reason is in the log. A lock that was not taken is neither:
 * it is answered as a refusal, to be tried again.
 *
 * @since  3.0.0
 */
final class LedgerFailures
{
    /**
     * @since  3.0.0
     */
    private static int $count = 0;

    /**
     * How many writes failed until now.
     *
     * @since  3.0.0
     */
    public static function count(): int
    {
        return self::$count;
    }

    /**
     * Note one, where a ledger answers it. Whoever notes it has written the reason to the log.
     *
     * @since  3.0.0
     */
    public static function note(): void
    {
        self::$count++;
    }
}

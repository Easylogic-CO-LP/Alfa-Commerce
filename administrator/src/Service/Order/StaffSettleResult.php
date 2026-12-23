<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

/**
 * What a payment's settle by staff came to ({@see PaymentLedger::staffSettle()}): moved (or already in the
 * status asked), refused, or failed, with the outcome that says why and the sentence the caller reads. Each door words
 * the outcome in its own terms: the REST settle verb answers a refusal 409 or 422 and a failure 500.
 *
 * @since  3.0.0
 */
final class StaffSettleResult
{
    /**
     * The payment is in the status asked: moved now, or already there.
     *
     * @since  3.0.0
     */
    public const SETTLED = 'settled';

    /**
     * A reversal or a chargeback: a provider's fact, born completed, with no status to settle.
     *
     * @since  3.0.0
     */
    public const FACT = 'fact';

    /**
     * The status asked is not a payment status.
     *
     * @since  3.0.0
     */
    public const UNKNOWN_STATUS = 'unknown_status';

    /**
     * Refunded was asked: money is returned by the refund, never by a status write.
     *
     * @since  3.0.0
     */
    public const REFUND_VERB = 'refund_verb';

    /**
     * The payment is not in the status the caller said it is in.
     *
     * @since  3.0.0
     */
    public const STALE = 'stale';

    /**
     * The refund block, or what the order's pending provider refunds reserve.
     *
     * @since  3.0.0
     */
    public const REFUND_BLOCKED = 'refund_blocked';

    /**
     * Another writer changed the payment first.
     *
     * @since  3.0.0
     */
    public const RACED = 'raced';

    /**
     * The ledger refused the write (its staff guard).
     *
     * @since  3.0.0
     */
    public const REFUSED = 'refused';

    /**
     * The payment's plugin refused, asked before the payment is set to cancelled or failed.
     *
     * @since  3.0.1
     */
    public const KEPT_BY_PLUGIN = 'kept_by_plugin';

    /**
     * The write failed: nothing was written, and the log says why.
     *
     * @since  3.0.0
     */
    public const FAILED = 'failed';

    /**
     * @param string $outcome One of the constants.
     * @param string $sentence What the caller reads; '' when settled.
     *
     * @since  3.0.0
     */
    public function __construct(
        public readonly string $outcome,
        public readonly string $sentence = '',
    ) {
    }

    /**
     * Whether the payment is in the status asked.
     *
     * @since  3.0.0
     */
    public function settled(): bool
    {
        return $this->outcome === self::SETTLED;
    }
}

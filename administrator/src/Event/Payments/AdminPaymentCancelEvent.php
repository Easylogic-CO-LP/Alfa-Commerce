<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Event\Payments;

use Alfa\Component\Alfa\Site\Service\Order\Payment;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * onAdminPaymentCancel: asked before staff or a REST client delete one payment, set it to cancelled or failed, or move
 * it to another payment method, at the plugin the payment records, so a payment is not ended here, or given to another
 * method, while its provider can still take the money for it.
 *
 * Answered as onAdminOrderDelete is: setError() with a reason, or setResult(false) with none, refuses; no answer
 * allows. A plugin that allows may add a sentence for staff with setNotice(), read once the change is written.
 * getOrder() is the order and getPayment() the payment as it stands, before the change. isDelete(), getNewStatus()
 * and getNewMethodId() tell the changes apart; one save can move a payment and set it to cancelled or failed, and
 * then the one question carries both. A change the plugin makes itself does not ask it, and neither does one the
 * payments ledger's own rules refuse as the payment stands.
 *
 * @since  3.0.1
 */
class AdminPaymentCancelEvent extends AdminOrderDeleteEvent
{
    /**
     * The payment that is to be deleted, set to cancelled or failed, or moved, as it stands now: the Payment reader
     * (id(), status(), transactionId(), and row() for the stored row), not the row itself that the action events
     * (onGetActions, onExecuteAction) and StoreReferenceEvent hand out. The reader has no ->id.
     *
     * @since  3.0.1
     */
    public function getPayment(): Payment
    {
        return Payment::of($this->getMethod());
    }

    /**
     * Whether the payment is deleted; false when it stays on the order, cancelled, failed or with another payment
     * method.
     *
     * @since  3.0.1
     */
    public function isDelete(): bool
    {
        return (bool) ($this->arguments['deletes'] ?? false);
    }

    /**
     * The status the payment is set to, cancelled or failed; '' when it is deleted, and when it is moved to another
     * payment method and not set to either.
     *
     * @since  3.0.1
     */
    public function getNewStatus(): string
    {
        return (string) ($this->arguments['newStatus'] ?? '');
    }

    /**
     * The payment method the payment moves to; 0 when it is not moved. The new method may be one of the same plugin's,
     * with another account of the provider. A save can set a moved payment to cancelled or failed too
     * (getNewStatus()).
     *
     * @since  3.0.1
     */
    public function getNewMethodId(): int
    {
        return (int) ($this->arguments['newMethod'] ?? 0);
    }

    /**
     * Allow the change and tell staff something about it: what stays true at the provider once the payment is ended
     * here. Staff read it once the change is written, beside the payment and the plugin's name; a REST client finds it
     * in meta.warnings (gateway_notice). A refusal carries its reason through setError(), and no notice.
     *
     * @param string $notice Plain text in the reader's language.
     *
     * @since  3.0.1
     */
    public function setNotice(string $notice): void
    {
        $this->arguments['notice'] = $notice;
    }

    /**
     * The sentence of an allowed answer, or '' when the plugin gave none or refused.
     *
     * @since  3.0.1
     */
    public function getNotice(): string
    {
        return $this->getResult() ? (string) ($this->arguments['notice'] ?? '') : '';
    }
}

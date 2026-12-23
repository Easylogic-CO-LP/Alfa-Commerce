<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Payments\AdminPaymentCancelEvent;
use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Model\OrderModel;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Joomla\CMS\Language\Text;
use Throwable;

/**
 * What a payment's plugin answered before staff take the payment from it by hand: delete it, set it to cancelled or
 * failed, or move it to another payment method.
 *
 * A payment its provider can still take the money for, ended on the order alone or given to another method, is paid
 * later with nobody told. So the payments ledger asks the plugin the payment records (onAdminPaymentCancel) at its
 * staff doors ({@see PaymentLedger::askedBeforeEnding()}), with nothing locked, since the plugin may call its provider.
 * It then writes only while the payment is as the plugin was asked about it ({@see self::holds()}).
 *
 * A plugin that is disabled or gone cannot answer: the delete is refused, as an order's is, and the change of status
 * and the move go on and say that the provider was not asked, so a shop that no longer has the plugin can still close
 * its payments or give them to another method. A plugin that allows may add a sentence of its own for staff
 * ({@see AdminPaymentCancelEvent::setNotice()}).
 *
 * @since  3.0.1
 */
final class PaymentCancelQuestion
{
    /**
     * @var list<string> The statuses that end a payment by hand.
     *
     * @since  3.0.1
     */
    private const ENDED = [PaymentLedger::STATUS_CANCELLED, PaymentLedger::STATUS_FAILED];

    /**
     * @var array{unavailable: string, notLoaded: string, refused: string, noReason: string} The sentences of a delete.
     *
     * @since  3.0.1
     */
    private const DELETE_WORDS = [
        'unavailable' => 'COM_ALFA_PAYMENT_DELETE_PLUGIN_UNAVAILABLE',
        'notLoaded' => 'COM_ALFA_PAYMENT_CANCEL_PLUGIN_NOT_LOADED',
        'refused' => 'COM_ALFA_PAYMENT_CANCEL_PLUGIN_REFUSED',
        'noReason' => 'COM_ALFA_PAYMENT_CANCEL_PLUGIN_REFUSED_NO_REASON',
    ];

    /**
     * The sentences of a change to cancelled or failed.
     *
     * @var array{unavailable: string, notLoaded: string, refused: string, noReason: string}
     *
     * @since  3.0.1
     */
    private const CHANGE_WORDS = ['unavailable' => 'COM_ALFA_PAYMENT_ENDED_UNASKED'] + self::DELETE_WORDS;

    /**
     * The sentences of a move to another payment method, which goes on as a change of status does.
     *
     * @var array{unavailable: string, notLoaded: string, refused: string, noReason: string}
     *
     * @since  3.0.1
     */
    private const MOVE_WORDS = ['unavailable' => 'COM_ALFA_PAYMENT_MOVED_UNASKED'] + self::DELETE_WORDS;

    /**
     * @param string|null $refusal Why nothing is written, in the reader's language; null when the write may go on.
     * @param string|null $unasked What staff read once a change of status or a move is written that the plugin could
     *                             not be asked about; null otherwise.
     * @param string|null $notice What staff read once the write is written that the plugin allowed with a sentence
     *                            of its own; null otherwise.
     * @param string $status The status the payment had when its plugin was asked.
     * @param string $reference The provider's reference it had.
     * @param string $plugin The plugin it recorded.
     * @param int $method The payment method it was on.
     *
     * @since  3.0.1
     */
    private function __construct(
        public readonly ?string $refusal,
        public readonly ?string $unasked,
        public readonly ?string $notice,
        private readonly string $status,
        private readonly string $reference,
        private readonly string $plugin,
        private readonly int $method,
    ) {
    }

    /**
     * Whether a write by staff is one its payment's plugin is asked about: the delete, the change to cancelled or
     * failed, or the move to another payment method, of a payment or an authorization that records a plugin. A refund,
     * a provider's fact, the customer's credit and a row that records no plugin have none to ask, and so has a payment
     * that is cancelled or failed already and is saved again on its own method.
     *
     * @param object $payment The payment row as it stands.
     * @param array|null $save The fields a save writes; null for a delete.
     *
     * @since  3.0.1
     */
    public static function asks(object $payment, ?array $save): bool
    {
        $plugin = ActionRegistry::methodType(row: $payment, column: 'payment_method_type');

        if ($plugin === '' || \in_array($plugin, PaymentLedger::NON_GATEWAY_TYPES, true)
            || !\in_array((string) ($payment->payment_type ?? ''), [PaymentLedger::TYPE_PAYMENT, PaymentLedger::TYPE_AUTHORIZATION], true)) {
            return false;
        }

        return $save === null || self::ends(payment: $payment, save: $save) || self::newMethod(payment: $payment, save: $save) !== 0;
    }

    /**
     * Whether a save ends the payment: it sets it to cancelled or failed, and the payment is neither yet.
     *
     * @param object $payment The payment row as it stands.
     * @param array $save The fields the save writes.
     *
     * @since  3.0.1
     */
    private static function ends(object $payment, array $save): bool
    {
        return \in_array((string) ($save['transaction_status'] ?? ''), self::ENDED, true)
            && !\in_array((string) ($payment->transaction_status ?? ''), self::ENDED, true);
    }

    /**
     * The payment method a save moves the payment to; 0 when it keeps its own. What a move is, the ledger says
     * ({@see PaymentLedger::methodMoves()}), and a save that names no method leaves the payment its plugin. The new
     * method may be one of the same plugin's, with another account of its provider.
     *
     * @param object $payment The payment row as it stands.
     * @param array $save The fields the save writes.
     *
     * @since  3.0.1
     */
    private static function newMethod(object $payment, array $save): int
    {
        return PaymentLedger::methodMoves(stored: $payment, data: $save) ? max(0, (int) $save['id_payment_method']) : 0;
    }

    /**
     * Ask the plugin the payment records. Nothing is locked and no transaction is opened here.
     *
     * @param object $payment The payment row as it stands ({@see self::asks()} is true of it).
     * @param array|null $save The fields a save writes; null for a delete.
     *
     * @throws Throwable What the plugin threw: its own failure, which the caller hears.
     *
     * @since  3.0.1
     */
    public static function put(object $payment, ?array $save): self
    {
        $deletes = $save === null;
        $status = (string) ($payment->transaction_status ?? '');
        $reference = (string) ($payment->transaction_id ?? '');
        $plugin = (string) ($payment->payment_method_type ?? '');
        $method = (int) ($payment->id_payment_method ?? 0);
        $order = Models::create(class: OrderModel::class, config: ['ignore_request' => true])->getItem((int) $payment->id_order);

        // A payment whose order is gone has no order to hand over: the ledger refuses it at the order's lock.
        if (!\is_object($order) || (int) ($order->id ?? 0) !== (int) $payment->id_order) {
            return new self(refusal: null, unasked: null, notice: null, status: $status, reference: $reference, plugin: $plugin, method: $method);
        }

        $newMethod = $deletes ? 0 : self::newMethod(payment: $payment, save: $save);
        $event = new AdminPaymentCancelEvent('onAdminPaymentCancel', [
            'subject' => $order,
            // The plugin reads the payment; the row the ledger decides on stays the ledger's.
            'method' => clone $payment,
            'deletes' => $deletes,
            // One question carries both when a save moves the payment and ends it.
            'newStatus' => !$deletes && self::ends(payment: $payment, save: $save) ? (string) $save['transaction_status'] : '',
            'newMethod' => $newMethod,
        ]);
        $unasked = null;
        $refusal = PluginOfRecord::ask(
            group: 'alfa-payments',
            type: $plugin,
            event: $event,
            id: (int) $payment->id,
            words: match (true) {
                $deletes => self::DELETE_WORDS,
                $newMethod !== 0 => self::MOVE_WORDS,
                default => self::CHANGE_WORDS,
            },
            unasked: $unasked,
        );

        // A plugin that cannot be asked keeps its payment from a delete; a change of status and a move go on, and
        // say so.
        $goesOn = !$deletes && $unasked !== null;
        // What a plugin that allowed has to say, beside the payment and its own name.
        $said = $refusal === null ? ErrorText::of($event->getNotice()) : '';

        return new self(
            refusal: $goesOn ? null : $refusal,
            unasked: $goesOn ? $unasked : null,
            notice: $said !== ''
                ? Text::sprintf('COM_ALFA_PAYMENT_PLUGIN_NOTICE', (int) $payment->id, AlfaPluginHelper::get()->storedName('alfa-payments', $plugin), $said)
                : null,
            status: $status,
            reference: $reference,
            plugin: $plugin,
            method: $method,
        );
    }

    /**
     * Whether the payment is as its plugin was asked about it: the same status, the same reference of the provider,
     * the same plugin and the same payment method, since another method of the plugin is another account of its
     * provider. Read under the order's lock, which every writer of a payment takes first.
     *
     * @param object $now The payment row as it stands under the lock.
     *
     * @since  3.0.1
     */
    public function holds(object $now): bool
    {
        return (string) ($now->transaction_status ?? '') === $this->status
            && (string) ($now->transaction_id ?? '') === $this->reference
            && (string) ($now->payment_method_type ?? '') === $this->plugin
            && (int) ($now->id_payment_method ?? 0) === $this->method;
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Helper\PaymentToken;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Order\EmailService;
use Alfa\Component\Alfa\Administrator\Service\Order\OrderLanguage;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Administrator\Service\Order\Transition;
use Alfa\Component\Alfa\Site\Helper\ShopMode;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * Paying an existing order again: whether its buyer may go back to its payment step, and the address that leads there.
 *
 * A payment that failed, that the buyer cancelled at the gateway, or that the shop released leaves the order owed,
 * and nothing in the checkout led back to it. The address this class makes (task cart.pay, the order's id and its
 * payment token, PaymentToken: an HMAC of the order id keyed with the order's own secret, never the secret itself)
 * points the visitor's session at the order and opens the existing payment step; the order is never placed again, so no
 * second order, stock movement or order e-mail. Its gateway opens the attempt as on a first visit.
 *
 * The order may be paid again only while all of this holds, read on every use of the address and again before the
 * gateway is asked:
 * - the order is there and not in the trash;
 * - the shop sells online (ShopMode::sellsOnline()): in catalogue-only mode every storefront cart task is refused,
 *   cart.pay among them (CartController::execute()), so no order is offered Pay now anywhere, on its page, in its
 *   e-mail or in a payment link staff send;
 * - money is still owed (PaymentLedger::amountToCollect());
 * - its status is neither in the cancelled family nor in the completed one;
 * - no payment of it is held (authorized) at a provider;
 * - no money of it may still go back (PaymentLedger::returnOpen()): a refund not settled, or a card dispute the bank
 *   has not decided; either is answered REFUND (the buyer reads COM_ALFA_PAY_AGAIN_REFUND, staff sending the payment
 *   link COM_ALFA_ORDER_PAYMENT_LINK_REFUSED_REFUND);
 * - its payment method is published, and its gateway plugin is available and answers
 *   PaymentsPlugin::supportsPayAgain() true: its process view opens a new attempt for an existing order. A gateway that
 *   does not answer, or fails to, is refused; core's Standard method, paid outside the shop, keeps the default.
 *
 * The visitor who placed the order reaches its payment step without this address, from their own session: there only the
 * trash, a cancel a person made and the money that may still go back are asked ({@see self::checkoutVerdict()}).
 *
 * @since  3.0.0
 */
final class PayAgain
{
    /** The order may be paid again. */
    public const OPEN = 'open';

    /** No such order for this address: not there, in the trash, or the token does not match. */
    public const NOT_AVAILABLE = 'not_available';

    /** The shop shows its catalogue only: nothing is paid online. */
    public const CATALOGUE_ONLY = 'catalogue_only';

    /** Nothing is owed. */
    public const NOTHING_DUE = 'nothing_due';

    /** The order's status is in the cancelled or the completed family; for the visitor who placed it, also an order in the trash. */
    public const CLOSED = 'closed';

    /** A payment of the order is held at a provider. */
    public const HELD = 'held';

    /** A refund of the order is not settled, or a dispute of it is not decided. */
    public const REFUND = 'refund';

    /** The order's payment method or its gateway is not available, or the gateway does not open a new attempt. */
    public const GATEWAY = 'gateway';

    /**
     * The order's row when the address's token is the order's payment token; null otherwise (no such order, an order
     * in the trash, a token that does not match).
     *
     * @param int $orderId The order the address names.
     * @param string $token The token the address carries.
     *
     * @since  3.0.0
     */
    public static function orderFromLink(int $orderId, string $token): ?object
    {
        $order = self::row(orderId: $orderId);

        if ($order === null || self::inTrash(order: $order) || !PaymentToken::verify($orderId, (string) ($order->secure_key ?? ''), $token)) {
            return null;
        }

        return $order;
    }

    /**
     * Whether the order may be paid again, and if not why: one of the constants above.
     *
     * @param int $orderId The order.
     *
     * @since  3.0.0
     */
    public static function verdict(int $orderId): string
    {
        $order = self::row(orderId: $orderId);

        return $order === null ? self::NOT_AVAILABLE : self::verdictFor(order: $order);
    }

    /**
     * Whether the payment page may ask the order's gateway for a visitor who did not open its pay again address: the one
     * who placed the order, or who a gateway's return brought back. Refused for an order in the trash and for one a
     * person cancelled (staff, or the customer from their account), which can no longer be paid (CLOSED, the sentence
     * its buyer reads), and, as {@see self::verdict()} refuses it, while the order owes money and money of it may still
     * go back ({@see PaymentLedger::returnOpen()}).
     *
     * Nothing else is asked: a first visit pays by any method, or owes nothing, and goes on from there; and a payment
     * that failed may have set the order to a cancelled status, which its buyer tries again from the same page: an
     * order plugins alone put in the cancelled family stays open ({@see Transition::cancelledByPluginsAlone()}). An
     * order that is not there is the page's to answer.
     *
     * @param int $orderId The order.
     *
     * @return string self::OPEN, self::CLOSED or self::REFUND.
     *
     * @since  3.0.1
     */
    public static function checkoutVerdict(int $orderId): string
    {
        $order = self::row(orderId: $orderId);

        if ($order === null) {
            return self::OPEN;
        }

        if (self::inTrash(order: $order)) {
            return self::CLOSED;
        }

        // A cancelled order is tried again only when plugins alone put it there, as a failed payment's status map does.
        if (OrderStatusHelper::isCancelled((int) ($order->id_order_status ?? 0)) && !Transition::cancelledByPluginsAlone(orderId: $orderId)) {
            return self::CLOSED;
        }

        return PaymentLedger::returnOpen(orderId: $orderId) && PaymentLedger::amountToCollect($order) > 0 ? self::REFUND : self::OPEN;
    }

    /**
     * {@see self::verdict()} for an order already read.
     *
     * @param object $order The order's row.
     *
     * @since  3.0.0
     */
    public static function verdictFor(object $order): string
    {
        $orderId = (int) ($order->id ?? 0);

        if ($orderId <= 0 || self::inTrash(order: $order)) {
            return self::NOT_AVAILABLE;
        }

        if (!ShopMode::sellsOnline()) {
            return self::CATALOGUE_ONLY;
        }

        $status = (int) ($order->id_order_status ?? 0);

        if (OrderStatusHelper::isCancelled($status) || OrderStatusHelper::isCompleted($status)) {
            return self::CLOSED;
        }

        if (PaymentLedger::amountToCollect($order) <= 0) {
            return self::NOTHING_DUE;
        }

        $db = self::db();
        $held = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_order_payments'))
                ->where($db->quoteName('id_order') . ' = :id')
                ->where($db->quoteName('payment_type') . ' IN (' . $db->quote('payment') . ', ' . $db->quote('authorization') . ')')
                ->where($db->quoteName('transaction_status') . ' = ' . $db->quote(PaymentLedger::STATUS_AUTHORIZED))
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadResult();

        if ($held > 0) {
            return self::HELD;
        }

        if (PaymentLedger::returnOpen(orderId: $orderId)) {
            return self::REFUND;
        }

        return self::gatewayAvailable(order: $order) ? self::OPEN : self::GATEWAY;
    }

    /**
     * The address that takes the order's buyer back to its payment step, absolute, for the confirmation page and the
     * order e-mail.
     *
     * @param object $order The order's row (its id, secure_key and id_language: the page opens in the order's language).
     *
     * @return string '' when the order carries no key.
     *
     * @since  3.0.0
     */
    public static function link(object $order): string
    {
        $orderId = (int) ($order->id ?? 0);
        $key = (string) ($order->secure_key ?? '');

        if ($orderId <= 0 || $key === '') {
            return '';
        }

        return Route::link(
            client:   'site',
            url:      'index.php?option=com_alfa&task=cart.pay&id_order=' . $orderId . '&token=' . PaymentToken::for($orderId, $key) . OrderLanguage::linkSuffix(order: $order),
            xhtml:    false,
            absolute: true,
        );
    }

    /**
     * The sentence a visitor reads when the order may not be paid again.
     *
     * @param string $verdict One of the constants above, not OPEN.
     *
     * @since  3.0.0
     */
    public static function sentence(string $verdict): string
    {
        return Text::_(match ($verdict) {
            self::CATALOGUE_ONLY => 'COM_ALFA_CATALOGUE_ONLY_NOTICE',
            self::NOTHING_DUE => 'COM_ALFA_PAY_AGAIN_NOTHING_DUE',
            self::CLOSED => 'COM_ALFA_PAY_AGAIN_CLOSED',
            self::HELD => 'COM_ALFA_PAY_AGAIN_HELD',
            self::REFUND => 'COM_ALFA_PAY_AGAIN_REFUND',
            self::GATEWAY => 'COM_ALFA_PAY_AGAIN_GATEWAY',
            default => 'COM_ALFA_PAY_AGAIN_NOT_AVAILABLE',
        });
    }

    /**
     * What a visitor reads, after the page's own sentence, when one of the checkout's pages cannot go on with the order
     * their session names: what to do if they have just paid for it, with the order's number. The page cannot tell
     * whether they paid: a payment made at the provider reaches the shop by the provider's own message, whatever this
     * page shows.
     *
     * @param int $orderId The order the session names.
     *
     * @since  3.0.1
     */
    public static function justPaidSentence(int $orderId): string
    {
        return Text::sprintf('COM_ALFA_PAY_AGAIN_JUST_PAID', EmailService::orderNumber(order: (object) ['id' => $orderId]));
    }

    /**
     * Whether the order's payment method is published and its gateway, booted through the plugin helper (the one
     * availability authority), declares that its process view opens a new attempt (PaymentsPlugin::supportsPayAgain()).
     *
     * @param object $order The order's row.
     *
     * @since  3.0.0
     */
    private static function gatewayAvailable(object $order): bool
    {
        $methodId = (int) ($order->id_payment_method ?? 0);
        $element = (string) ($order->payment_method_type ?? '');

        if ($methodId <= 0 || $element === '') {
            return false;
        }

        $db = self::db();
        $published = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_payments'))
                ->where($db->quoteName('id') . ' = :id')
                ->where($db->quoteName('state') . ' = 1')
                ->bind(':id', $methodId, ParameterType::INTEGER),
        )->loadResult();

        if ($published === 0) {
            return false;
        }

        // The gateway's own answer, never assumed: one that is not available, does not answer or fails is refused.
        $plugins = AlfaPluginHelper::get();

        try {
            return (bool) $plugins->invoke($plugins->bootSingle(PluginId::from('alfa-payments', $element)), 'supportsPayAgain');
        } catch (PluginUnavailable|InvalidArgumentException) {
            return false;
        } catch (Throwable $e) {
            Log::add('Pay again: the payment plugin ' . $element . ' failed while answering whether it opens a new attempt: ' . ErrorText::of($e), Log::ERROR, 'com_alfa.payments');

            return false;
        }
    }

    /**
     * The order's row, whatever its state; null when there is no such order. An order in the trash is each caller's to
     * refuse ({@see self::inTrash()}).
     *
     * @param int $orderId The order.
     *
     * @since  3.0.0
     */
    private static function row(int $orderId): ?object
    {
        if ($orderId <= 0) {
            return null;
        }

        $db = self::db();
        $order = $db->setQuery(
            $db->getQuery(true)
                ->select('*')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $orderId, ParameterType::INTEGER),
        )->loadObject();

        return \is_object($order) ? $order : null;
    }

    /**
     * Whether an order's row is in the trash.
     *
     * @param object $order The order's row.
     *
     * @since  3.0.1
     */
    private static function inTrash(object $order): bool
    {
        return (int) ($order->state ?? 1) === -2;
    }

    /**
     * The database driver.
     *
     * @since  3.0.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}

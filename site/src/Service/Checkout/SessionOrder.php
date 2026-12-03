<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Checkout;

use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Site\Service\Cart\CartService;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\Utilities\IpHelper;

defined('_JEXEC') or die;

/**
 * The order the checkout's own pages show this visitor, and where that came from.
 *
 * The process page and the completed page's arrival act on the order the session names: the process page asks the
 * order's gateway for its payment page, the arrival sends the visitor to the order's keyed address. A gateway's
 * browser return writes that order id, and a return is a request anyone can send, so the id alone proves nothing. The
 * session therefore keeps, beside the id, how it got there:
 *
 * - placed: this session placed the order (the storefront's placement writes it);
 * - return: a gateway authenticated a browser return for the order (PaymentsPlugin::authenticatedReturnFor(), in any
 *   session, a fresh one included: a hosted payment page outlives the PHP session);
 * - pay: the buyer opened the order's pay again address (its payment token, PayAgain), which the process page checks
 *   again before it asks the gateway.
 *
 * An order id with none of these marks is refused by both pages: the visitor goes to the cart with one neutral message,
 * the same whether the order exists or not, and nothing of the order is shown. The mark is written and cleared only
 * with the id: a new placement, another authenticated return or a pay again replaces both, the arrival and a refusal
 * clear both.
 *
 * @since  2.2.1
 */
final class SessionOrder
{
    /** The session's order id (user state). */
    public const ID = 'com_alfa.order_id';

    /** Its origin, beside it (user state): "<order id>:<origin>". */
    public const ORIGIN = 'com_alfa.order_origin';

    /** The order was placed in this session. */
    public const PLACED = 'placed';

    /** A gateway authenticated a browser return for the order. */
    public const AUTHENTICATED_RETURN = 'return';

    /** The buyer opened the order's pay again address. */
    public const PAY_AGAIN = 'pay';

    /**
     * This session placed the order: the storefront's placement, the buyer's own flow.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The order just placed.
     *
     * @since  2.2.1
     */
    public static function placed(CMSWebApplicationInterface $app, int $orderId): void
    {
        self::point($app, $orderId, self::PLACED);
    }

    /**
     * A gateway authenticated a browser return for the order. Idempotent: the same order again changes nothing (an
     * order placed in this session keeps that mark); another order replaces the id and its mark.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The order the authenticated return names, 1 or more.
     *
     * @since  2.2.1
     */
    public static function authenticatedReturn(CMSWebApplicationInterface $app, int $orderId): void
    {
        if (self::id($app) === $orderId && self::markedOrder($app) === $orderId) {
            return;
        }

        self::point($app, $orderId, self::AUTHENTICATED_RETURN);
    }

    /**
     * The buyer opened the order's pay again address: the session names the order for the payment step.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The order the address names, 1 or more.
     *
     * @since  2.3.0
     */
    public static function payAgain(CMSWebApplicationInterface $app, int $orderId): void
    {
        self::point($app, $orderId, self::PAY_AGAIN);
    }

    /**
     * Whether the session names the order through its pay again address.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The session's order id.
     *
     * @since  2.3.0
     */
    public static function isPayAgain(CMSWebApplicationInterface $app, int $orderId): bool
    {
        return $orderId > 0 && $app->getUserState(self::ORIGIN) === $orderId . ':' . self::PAY_AGAIN;
    }

    /**
     * The session's order id, 0 when it names none.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     *
     * @since  2.2.1
     */
    public static function id(CMSWebApplicationInterface $app): int
    {
        return (int) $app->getUserState(self::ID);
    }

    /**
     * Whether the session may show this order: it names it with a mark of its origin.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The session's order id.
     *
     * @since  2.2.1
     */
    public static function isEntitled(CMSWebApplicationInterface $app, int $orderId): bool
    {
        return $orderId > 0 && self::markedOrder($app) === $orderId;
    }

    /**
     * Forget the session's order: the id and its mark.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     *
     * @since  2.2.1
     */
    public static function clear(CMSWebApplicationInterface $app): void
    {
        $app->setUserState(self::ID, null);
        $app->setUserState(self::ORIGIN, null);
    }

    /**
     * Refuse the session's order on one of the checkout's pages: the id and its mark forgotten, the neutral message
     * queued, one log line. The caller sends the visitor to the cart.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The order the session names.
     * @param string $page Which page refused it, for the log.
     *
     * @since  2.2.1
     */
    public static function refuse(CMSWebApplicationInterface $app, int $orderId, string $page): void
    {
        // Forgotten first: whatever happens after, the next request finds no order in this session.
        self::clear($app);
        $app->enqueueMessage(Text::_('COM_ALFA_ORDER_SESSION_REFUSED'), 'notice');

        $cart = CartService::ambient()->canHaveCart() ? 'yes' : 'no';

        AlfaLog::register();
        Log::add(
            'Order pages: the ' . $page . ' page refused order ' . $orderId . ', which this session neither placed, nor had a'
            . ' gateway authenticate a return for, nor opened with its pay again address; client ' . IpHelper::getIp() . ', a cart (account or cart key): ' . $cart . '.',
            Log::WARNING,
            'com_alfa.orders',
        );
    }

    /**
     * Write the id and its mark together.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     * @param int $orderId The order.
     * @param string $origin PLACED, AUTHENTICATED_RETURN or PAY_AGAIN.
     *
     * @since  2.2.1
     */
    private static function point(CMSWebApplicationInterface $app, int $orderId, string $origin): void
    {
        $app->setUserState(self::ID, $orderId);
        $app->setUserState(self::ORIGIN, $orderId . ':' . $origin);
    }

    /**
     * The order the session's mark names, 0 when there is no mark or it names no origin this class writes.
     *
     * @param CMSWebApplicationInterface $app The storefront request.
     *
     * @since  2.2.1
     */
    private static function markedOrder(CMSWebApplicationInterface $app): int
    {
        $mark = $app->getUserState(self::ORIGIN);

        if (!\is_string($mark) || !preg_match('/^([1-9][0-9]*):(' . self::PLACED . '|' . self::AUTHENTICATED_RETURN . '|' . self::PAY_AGAIN . ')$/', $mark, $found)) {
            return 0;
        }

        return (int) $found[1];
    }
}

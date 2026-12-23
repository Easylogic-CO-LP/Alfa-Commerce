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

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Alfa\Component\Alfa\Administrator\Event\ItemFields\CheckoutSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\Concern\HasSurfaces;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceBuilder;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\MethodViewRequest;
use Alfa\Component\Alfa\Site\Service\Cart\Cart;
use Alfa\Component\Alfa\Site\Service\Cart\Method;

/**
 * The cart's render hook for one offered payment method (onCartView): what the
 * method's plugin draws under the method in the cart's payment methods, through
 * paymentMethods(). A plugin that draws nothing leaves core's drawing of the method alone.
 *
 * A method that cannot take an order now (its account with the provider is not set up, its keys are refused, the
 * provider is not reached) says so in its panel and turns the cart's Place Order button off beside it, through
 * disablePlaceOrder().
 *
 * @since  1.0.0
 */
class CartViewEvent extends PaymentsLayoutEvent
{
    use HasSurfaces;

    /**
     * Whether the plugin turned the cart's Place Order button off.
     *
     * @since  3.0.1
     */
    private bool $placeOrderDisabled = false;

    /**
     * The method's panel under its row in the cart's payment methods. Fluent:
     * paymentMethods()->setLayout('default_cart_view')->setData([...]).
     *
     * @since  3.0.0
     */
    public function paymentMethods(): SurfaceBuilder
    {
        return $this->surfaceFor(CheckoutSurface::PaymentMethods->value);
    }

    /**
     * Turn the cart's Place Order button off while this method is the one the cart has chosen: for a method that
     * cannot take an order now. The plugin decides what the buyer reads: its panel under the method says what is
     * wrong, in its own words, and this turns the button off beside it. The method stays on the list, and the buyer
     * who chooses another method has the button back.
     *
     * Kept only together with a panel (paymentMethods() given a layout), where the buyer reads why; of a method that
     * is not the chosen one it changes nothing.
     *
     * The button is a part of the page, which a request can be sent without: a plugin that turns it off refuses the
     * placement as well, where placements are refused (onOrderBeforePlace).
     *
     * @since  3.0.1
     */
    public function disablePlaceOrder(): void
    {
        $this->placeOrderDisabled = true;
    }

    /**
     * Whether the plugin turned the Place Order button off: what the cart reads after the plugin has drawn.
     *
     * @since  3.0.1
     */
    public function disablesPlaceOrder(): bool
    {
        return $this->placeOrderDisabled;
    }

    /**
     * Constructor.
     *
     * The method is not a separate argument here: it travels inside the
     * request, as an id, a type and its configuration. A layout event that
     * renders a method still requires one; this one renders what a method
     * asked for, and asks it with facts rather than with a database row.
     *
     * @param string $name The event name.
     * @param array $arguments Must carry the MethodViewRequest as 'subject'.
     *
     * @since  2.0.0
     */
    public function __construct($name, array $arguments = [])
    {
        $arguments['method'] ??= null;

        parent::__construct($name, $arguments);
    }

    /**
     * What this method is being asked to show the shopper.
     *
     * Settled facts: which method, how it is configured, whether it is the
     * chosen one, what the cart comes to, and, on the request, the cart it
     * comes to that on.
     *
     *
     * @since  2.0.0
     */
    public function getRequest(): MethodViewRequest
    {
        return $this->getSubject();
    }

    /**
     * The method being rendered, entire.
     *
     * Its id, type, name, description, configuration and anything else the
     * record carries; see {@see Method}. One accessor rather than five,
     * because a plugin should never be blocked from reading its own method by
     * a getter the component has not written yet.
     *
     *
     * @since  2.0.0
     */
    public function getMethod(): Method
    {
        return $this->getRequest()->method;
    }

    /**
     * The cart being offered.
     *
     * A convenience over `getRequest()->cart`. The payments twin of the
     * shipments hook by design: both draw a method row in the same selector,
     * both are handed the same MethodViewRequest, so both expose the same
     * accessor rather than diverging on the same job.
     *
     * READ ONLY, AND A SNAPSHOT: see the shipments event for the reasoning;
     * Cart cannot mutate the cart and nothing on it recomputes.
     *
     *
     * @since  2.0.0
     */
    public function getCart(): Cart
    {
        return $this->getRequest()->cart;
    }
}

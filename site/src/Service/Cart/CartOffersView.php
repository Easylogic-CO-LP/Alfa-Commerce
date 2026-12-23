<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Cart;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\MethodViewContribution;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;

defined('_JEXEC') or die;

/**
 * What this cart may be shipped and paid by, as of one observation.
 *
 * Read projections, never CartMethods itself, and never the memoised objects
 * the cart-view events graft their layouts onto; a selector that needs those
 * still reads them from the cart, and says so.
 *
 * hasPayments/hasShipments answer "is there a section to render", which is
 * whenever the requirement of its kind is not NotApplicable; the two
 * requirements answer "must one be chosen, and what does its absence mean".
 * They are carried together because placement judges by the second and the
 * back office must state the same verdict rather than a nearby one.
 *
 * @since  2.0.0
 */
final class CartOffersView
{
    /**
     * The offered methods' images, by kind and method id, read on first use ({@see self::imageFor()}).
     *
     * @var array<string, array<int, list<object>>>
     *
     * @since  3.0.0
     */
    private array $images = [];

    /**
     * @param bool $hasPayments The cart names a payment method at all: the shop publishes one.
     * @param bool $hasShipments The cart names a carrier at all: it holds goods that ship.
     * @param MethodRequirement $paymentRequirement Whether a payment method
     *                                              must be named, and why not when not.
     * @param MethodRequirement $shipmentRequirement The same for a carrier.
     * @param array $payments Offered payment methods, keyed by id.
     * @param array $paymentsIgnoringShipping The same, before the carrier narrows them.
     * @param array $shipments Offered carriers, keyed by id.
     * @param int $selectedPaymentId What the cart has chosen, or 0.
     * @param int $selectedShipmentId What the cart has chosen, or 0.
     * @param array $notices Customer-facing notices, keyed by kind.
     * @param array $paymentViews What each payment method asked to show,
     *                            keyed by method id.
     * @param array $shipmentViews The same for carriers.
     * @param array<string, list<string>> $needs By kind (shipment, payment), what the checkout has not given yet that
     *                                           the list waits for, 'country' before 'postcode'
     *                                           ({@see CartMethods::needs()}).
     * @param array<int, Money> $paymentFees The fee each offered payment method would add, tax included, keyed by
     *                                       method id; a method that adds none is not in it ({@see PaymentFee}).
     * @param array<string, array<int, string>> $refusals Why the cart's goods keep a method off the list, by kind
     *                                                    (shipment, payment) and method id
     *                                                    ({@see CartMethods::refusals()}).
     * @param array{id?: int, code?: string} $withdrawnShipment The chosen carrier this settle withdrew for its own
     *                                                          answer, with the code of that refusal; empty when none
     *                                                          ({@see CartMethods::withdrawnChosen()}).
     * @param array<string, string> $notShared By kind (shipment, payment), the sentence naming the products whose own
     *                                         lists leave no method for the cart; '' or absent when the list is empty
     *                                         for another reason or not empty ({@see CartMethods::notSharedNotice()}).
     *
     * @since  2.0.0
     */
    public function __construct(
        public readonly bool $hasPayments,
        public readonly bool $hasShipments,
        public readonly MethodRequirement $paymentRequirement,
        public readonly MethodRequirement $shipmentRequirement,
        public readonly array $payments,
        public readonly array $paymentsIgnoringShipping,
        public readonly array $shipments,
        public readonly int $selectedPaymentId,
        public readonly int $selectedShipmentId,
        public readonly array $notices,
        public readonly array $paymentViews = [],
        public readonly array $shipmentViews = [],
        public readonly array $needs = [],
        public readonly array $paymentFees = [],
        public readonly array $refusals = [],
        public readonly array $withdrawnShipment = [],
        public readonly array $notShared = [],
    ) {
    }

    /**
     * Why the cart's goods keep each method of a kind off the list, by method id: what the list prints below its
     * methods.
     *
     * @param string $kind 'payment' or 'shipment'.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    public function refusalsFor(string $kind): array
    {
        return $this->refusals[$kind] ?? [];
    }

    /**
     * The sentence an empty list of a kind shows when the products' own lists are what leaves nothing; '' otherwise.
     *
     * @param string $kind 'payment' or 'shipment'.
     *
     * @since  3.0.0
     */
    public function notSharedFor(string $kind): string
    {
        return $this->notShared[$kind] ?? '';
    }

    /**
     * The fee a payment method would add to this order, tax included, or null when it adds none: shown beside the
     * method before it is chosen.
     *
     * @param int $methodId The payment method being drawn.
     *
     * @since  3.0.0
     */
    public function feeFor(int $methodId): ?Money
    {
        return $this->paymentFees[$methodId] ?? null;
    }

    /**
     * The sentence a list of a kind shows when nothing is left to choose and it waits for a fact the checkout has not
     * given yet: the language key naming what is needed, '' when nothing waits.
     *
     * @param string $kind 'shipment' or 'payment'.
     *
     * @since  3.0.0
     */
    public function needsKey(string $kind): string
    {
        $key = match ($this->needs[$kind] ?? []) {
            ['country'] => 'COM_ALFA_CART_{KIND}_NEEDS_COUNTRY',
            ['postcode'] => 'COM_ALFA_CART_{KIND}_NEEDS_POSTCODE',
            ['country', 'postcode'] => 'COM_ALFA_CART_{KIND}_NEEDS_COUNTRY_POSTCODE',
            default => '',
        };

        return $key === '' ? '' : MethodKind::from($kind)->textKey($key);
    }

    /**
     * What a method asked to have rendered beside it.
     *
     * BY ID, never by object identity: the selector looks the contribution up
     * against the method it is rendering, so an equivalent method object
     * renders the same page.
     *
     * @param string $kind 'payment' or 'shipment'.
     * @param int $methodId The method being rendered.
     *
     * @return MethodViewContribution|null Nothing when the method said nothing.
     *
     * @since  2.0.0
     */
    public function viewFor(string $kind, int $methodId): ?MethodViewContribution
    {
        $views = $kind === 'payment' ? $this->paymentViews : $this->shipmentViews;

        return $views[$methodId] ?? null;
    }

    /**
     * Whether the cart's Place Order button is drawn off: the plugin of the chosen payment method turned it off with
     * the panel it drew ({@see MethodViewContribution::$disablesPlaceOrder}). A method that is not the chosen one
     * turns nothing off, whatever its plugin said: its radio carries the mark (data-cart-place-order-off), and the
     * page's script keeps the button in step when the buyer chooses it.
     *
     * @since  3.0.1
     */
    public function placeOrderDisabled(): bool
    {
        return $this->viewFor('payment', $this->selectedPaymentId)?->disablesPlaceOrder === true;
    }

    /**
     * The image the shop set for an offered method, or null: its first media row, as a manufacturer's image
     * is read. The images of every offered method of a kind are read together, once, the first time one is asked for,
     * so a page that never draws the selectors reads none.
     *
     * @param string $kind 'payment' or 'shipment'.
     * @param int $methodId The method being drawn.
     *
     * @since  3.0.0
     */
    public function imageFor(string $kind, int $methodId): ?object
    {
        if (!isset($this->images[$kind])) {
            $methods = $kind === 'payment' ? $this->payments : $this->shipments;
            $ids = array_values(array_unique(array_filter(array_map(static fn ($method): int => (int) ($method->id ?? 0), $methods))));
            $this->images[$kind] = $ids === [] ? [] : (array) MediaHelper::getMediaData(origin: $kind, itemIDs: $ids);
        }

        $rows = $this->images[$kind][$methodId] ?? [];

        return \is_array($rows) && isset($rows[0]) && \is_object($rows[0]) ? $rows[0] : null;
    }

    /**
     * @param string $kind 'payment' or 'shipment'.
     *
     * @return string[] What to tell the shopper about that kind.
     *
     * @since  2.0.0
     */
    public function notices(string $kind): array
    {
        return $this->notices[$kind] ?? [];
    }
}

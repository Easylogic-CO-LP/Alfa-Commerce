<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Cart;

use Alfa\Component\Alfa\Administrator\Event\Cart\CartTotalsEvent;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\CheckoutSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
use Alfa\Component\Alfa\Administrator\Event\Payments\CartViewAssetsEvent as PaymentsCartViewAssetsEvent;
use Alfa\Component\Alfa\Administrator\Event\Payments\CartViewEvent as PaymentsCartViewEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\CalculateShippingCostEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\CartViewAssetsEvent as ShipmentsCartViewAssetsEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\CartViewEvent as ShipmentsCartViewEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Model\ShipmentModel;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\CartAssetsRequest;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\ContributionLine;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\ContributionRequest;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\MethodViewContribution;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\MethodViewRequest;
use Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\ShippingCostRequest;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactMoney;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Shipping\CarrierAnswers;
use Alfa\Component\Alfa\Site\Service\Shipping\ShipmentPricingContext;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingCharge;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingPriceEntryModeResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxMode;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxModeResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxResolver;
use Alfa\Component\Alfa\Site\Service\Shipping\ShippingTaxSplit;
use Closure;
use InvalidArgumentException;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Log\Log;
use Joomla\CMS\User\User;
use Throwable;

defined('_JEXEC') or die;

/**
 * The cart's side of the plugin contract.
 *
 * Three questions the cart asks its plugins, each with the readonly request
 * that question carries: what a carrier charges, what the commercial plugins
 * add to the total, and what each offered method wants shown beside it. The
 * requests are built here from the loaded cart and nothing else; no plugin is
 * ever handed the cart.
 *
 * @since  2.0.0
 */
final class CartPluginDispatch
{
    /**
     * Where the current submission says the order is going, or null when it
     * said nothing. Carried so the cart a plugin reads names the same
     * destination the offer filter was run against.
     *
     * @since  2.0.0
     */
    private ?int $boundPlaceId = null;

    /**
     * @param CMSApplicationInterface $app The application the plugins are booted from.
     * @param ShippingPriceEntryModeResolver $entryModes What an entered shipping price means.
     * @param ShippingTaxResolver $shippingTaxes Which tax a shipping charge carries.
     * @param ShippingTaxModeResolver $taxModes How a method decides its shipping tax.
     *
     * @since  2.0.0
     */
    public function __construct(
        private readonly CMSApplicationInterface $app,
        private readonly ShippingPriceEntryModeResolver $entryModes = new ShippingPriceEntryModeResolver(),
        private readonly ShippingTaxResolver $shippingTaxes = new ShippingTaxResolver(),
        private readonly ShippingTaxModeResolver $taxModes = new ShippingTaxModeResolver(),
    ) {
    }

    /**
     * The carrier's own price for this cart.
     *
     * The inputs that cost something (the delivery places and the merchandise
     * total) are asked for only once a carrier is actually chosen.
     *
     * ASKED FOR THE CHOSEN CARRIER AND FOR EACH ONE THE CHECKOUT WOULD LIST:
     * the carrier reads which through its method's isSelected(), true
     * only for the one the cart has chosen (or placement assumes).
     *
     * THE CHARGE IS NORMALISED HERE, ONCE. What the carrier answered becomes
     * the canonical net, tax and gross before anything else reads it: a price
     * is read through the method's entry mode and taxed under the method's
     * Shipping tax (its own rules for the destination, or the goods the cart
     * ships); amounts the carrier stated itself are taken as they are.
     *
     * @param int $shipmentId The carrier to price against; 0 for none.
     * @param HydratedCart $cart The cart.
     * @param Closure $merchandiseTotal (): float - what the goods come to.
     * @param Closure $destination (object $method): int[] - where that method's
     *                             shipment is going, nearest first: the chain the
     *                             offer filter and the carrier use.
     * @param bool $chosen Whether the cart has this carrier chosen (or placement
     *                     assumes it); false for one asked only to be listed.
     *
     * @return ShippingQuote The carrier's answer: a charge, or a refusal.
     *
     * @since  2.0.0
     */
    public function shippingCost(
        int $shipmentId,
        HydratedCart $cart,
        Closure $merchandiseTotal,
        Closure $destination,
        bool $chosen,
    ): ShippingQuote {
        $currentMethod = $this->shipmentRecord($shipmentId);
        $currentType = $currentMethod?->type;

        // NO CARRIER IS NOT A REFUSAL. A cart that has not chosen one yet, or
        // whose method row is gone, is quoted at nothing and stays offerable;
        // refusing here would take every carrier off a cart that simply has not
        // picked one.
        if (!$currentType) {
            return ShippingQuote::free();
        }

        // ONE ANSWER PER CART STATE PER REQUEST. The carrier is asked only for a state this request has not asked it
        // about: a cart module and the page, the offer list and the totals, placement's test and its pricing all
        // read the one answer (CarrierAnswers). The entry mode and the tax are applied below on every reading.
        $subtotal = $merchandiseTotal();
        [$delivery, $invoice] = $this->pending($cart);
        $key = CarrierAnswers::keyOf(
            method:   $currentMethod,
            chosen:   $chosen,
            cart:     $cart->withLines($cart->payableLines()),
            subtotal: (string) $subtotal,
            delivery: $delivery,
            invoice:  $invoice,
        );
        $answer = CarrierAnswers::recall($key) ?? $this->askCarrier(
            type:    (string) $currentType,
            request: $this->shippingCostRequest($currentMethod, $cart, $subtotal, $chosen),
            key:     $key,
        );
        $event = $answer['event'];

        // A carrier that throws is a carrier that cannot price: withdrawn, as askCarrier() logged once.
        if ($answer['failed']) {
            return ShippingQuote::unavailable('COM_ALFA_SHIPMENT_QUOTE_FAILED');
        }

        $asked = $answer['asked'];

        // A refusal outranks anything the plugin may also have set: a carrier
        // that says it cannot carry the cart has not quoted a price, and
        // reading one it left behind would charge for a shipment nobody agreed
        // to make.
        if ($event->isUnavailable()) {
            return ShippingQuote::unavailable($event->getUnavailableReason());
        }

        // And silence is not an answer
        // A hook that ran and set neither a price nor a refusal has told the
        // shop nothing, and the shop must not fill that in for it. Reading the
        // unset cost as 0.00 offered the carrier, let it be selected, and froze
        // the order at no carriage, which is exactly how a carrier shipped free
        // for months with its pricing hook commented out. The same silence now
        // takes the carrier off the cart and says why.
        if ($asked && !$event->hasAnswered()) {
            return ShippingQuote::unanswered();
        }

        // A charge that cannot be normalised prices nothing: a chain that cannot
        // carry the price, stated amounts that do not make one charge, a negative
        // price. The method is withdrawn exactly as for a carrier that throws.
        try {
            $charge = $this->chargeFor(
                event: $event,
                method: Method::of($currentMethod, selected: $chosen),
                cart: $cart,
                destination: $destination,
            );
        } catch (Throwable $e) {
            $this->quoteFailed((string) $currentType, $e);

            return ShippingQuote::unavailable('COM_ALFA_SHIPMENT_QUOTE_FAILED');
        }

        return ShippingQuote::of($charge);
    }

    /**
     * Put the question to the carrier and keep its answer for the request.
     *
     * WAS THE CARRIER ACTUALLY ASKED? Silence only means something if a question was put. A plugin that is switched
     * off, or that does not implement the hook, has not been asked and cannot be said to have stayed silent, and the
     * shop already knows exactly what is wrong with it, which is a better diagnosis than "no answer" and is made by
     * OrderPlacement's own withdrawn-plugin guard and by the offer filter that drops the method on the next request.
     *
     * A CARRIER THAT THROWS CANNOT PRICE. This runs while a shopper is looking at their cart, so a stored value the
     * carrier cannot read (a postcode column holding something that is not a postcode, a payload written by hand) has
     * to come out as "this method is not available", the same as any other refusal, never a white page over a cart
     * with goods in it. Unlike an optional badge beside a method, which is logged and carried on without, this
     * withdraws the method; the failure is logged once and remembered for the state.
     *
     * @param string $type The carrier's plugin element.
     * @param ShippingCostRequest $request The question.
     * @param string $key The question's key ({@see CarrierAnswers::keyOf()}).
     *
     * @return array{event: CalculateShippingCostEvent, asked: bool, failed: bool}
     *
     * @since  3.0.0
     */
    private function askCarrier(string $type, ShippingCostRequest $request, string $key): array
    {
        $eventName = 'onCalculateShippingCost';
        // NO SEEDED COST. A zero here is indistinguishable from a carrier quoting free, and seeding one is what made an
        // unanswered hook look like an answer. The event starts with nothing and the carrier has to put something in it.
        $event = new CalculateShippingCostEvent($eventName, ['subject' => $request]);
        $plugins = AlfaPluginHelper::get();

        // The cart's chosen carrier, through the plugin helper (targeted): disabled, missing or unloadable, not
        // asked; one that declares no quote handler, not asked either.
        try {
            $carrier = $plugins->bootSingle(PluginId::from('alfa-shipments', $type));
        } catch (PluginUnavailable|InvalidArgumentException) {
            $carrier = null;
        }

        if ($carrier === null || !$plugins->declares($carrier, $eventName)) {
            return CarrierAnswers::remember(key: $key, event: $event, asked: false, failed: false);
        }

        try {
            $plugins->dispatchTo($carrier, $event);
        } catch (Throwable $e) {
            $this->quoteFailed($type, $e);

            return CarrierAnswers::remember(key: $key, event: $event, asked: true, failed: true);
        }

        return CarrierAnswers::remember(key: $key, event: $event, asked: true, failed: false);
    }

    /**
     * The carrier's answer in canonical form.
     *
     * STATED AMOUNTS ARE AUTHORITATIVE. A carrier that split the tax itself has
     * answered the tax question: its figures are read exactly in the cart's
     * currency and bypass the entry mode, the Shipping tax and the tax rules.
     * Otherwise the price it quoted is the price as configured, read through
     * the entry mode the resolver names and taxed by the one calculation
     * (ShippingTaxSplit) under the method's Shipping tax: Fixed with the chain
     * the method's taxes give for this destination, Proportional and Highest by
     * the goods the cart ships. Every question is asked of its resolver, never
     * of the component configuration.
     *
     * @param CalculateShippingCostEvent $event The answered event.
     * @param Method $method The method being priced.
     * @param HydratedCart $cart The cart.
     * @param Closure $destination (object $method): int[] - where it is going.
     *
     * @since  2.0.0
     */
    private function chargeFor(CalculateShippingCostEvent $event, Method $method, HydratedCart $cart, Closure $destination): ShippingCharge
    {
        $currency = $cart->currency();
        $stated = $event->statedAmounts();

        if ($stated !== null) {
            return ShippingCharge::explicit(
                taxExcl: ExactMoney::of($stated['taxExcl'], $currency),
                tax: ExactMoney::of($stated['taxAmount'], $currency),
                taxIncl: ExactMoney::of($stated['taxIncl'], $currency),
                taxRate: (float) $stated['taxRate'],
            );
        }

        $context = new ShipmentPricingContext(
            methodId: $method->id(),
            destination: $destination($method),
            audience: $cart->subject()->priceContext(),
            currency: $currency,
        );
        $mode = $this->taxModes->resolve(context: $context);

        return ShippingTaxSplit::charge(
            entered: Money::of($event->getShippingCost(), $currency),
            entry:   $this->entryModes->resolve(context: $context),
            mode:    $mode,
            chain:   $mode === ShippingTaxMode::Fixed ? $this->shippingTaxes->resolve(context: $context) : [],
            goods:   $mode->followsItems() ? self::shippedGoods(cart: $cart) : [],
        );
    }

    /**
     * The goods a cart's shipping charge follows under Proportional and Highest:
     * each payable line that is shipped (a virtual product is not), with the rate
     * its tax charged (the effective rate the order line freezes), the name of
     * its first tax rule (the name the order line freezes) and its net after its
     * own discounts (catalogue discounts, a manual discount, a custom price). A
     * coupon or cart rule on the whole order is not counted: the shipping is
     * priced before the rules are, and the rules read its price.
     *
     * @param HydratedCart $cart The cart.
     *
     * @return array<int, array{rate: float, name: string, net: Money}>
     *
     * @since  3.0.0
     */
    private static function shippedGoods(HydratedCart $cart): array
    {
        $goods = [];

        foreach ($cart->payableLines() as $line) {
            $price = $line->data->price ?? null;

            // Read as CartLine::isVirtual() reads it: the product's explicit flag.
            if (!empty($line->is_virtual) || !empty($line->data->is_virtual) || !\is_object($price)) {
                continue;
            }

            $taxes = $price->getTaxes();
            $applied = $taxes->getApplied();

            $goods[] = [
                'rate' => $taxes->getEffectiveRate(),
                'name' => $applied !== [] ? (string) ($applied[0]->name ?? '') : '',
                'net' => $price->getSubtotal(),
            ];
        }

        return $goods;
    }

    /**
     * The charges the commercial plugins add, as they were contributed:
     * [contributor (group.element), CartContribution] pairs, in delivery order.
     * One event for the whole sequence, each `alfa` plugin
     * the customer's view levels admit called once, in their order, through its
     * own onCartTotals() method; a plugin that throws is logged and the next one
     * runs. Folding the charges into money is the computation's business, and
     * the pricing engine's.
     *
     * A PLUGIN THE CUSTOMER'S LEVELS ADMIT BUT JOOMLA DOES NOT LOAD FOR THE
     * REQUEST'S USER (staff lacking one of the customer's levels) adds its charges
     * when the cart is operated for the customer by staff allowed to place orders
     * for customers: it is booted for the customer with its own configuration.
     * Anywhere else it cannot: it is named in notLoaded, so the cart
     * carries the refusal beside its totals and the placement refuses, rather
     * than total the cart without it.
     *
     * @return array{charges: list<array{0: string, 1: \Alfa\Component\Alfa\Administrator\Service\Cart\Plugin\CartContribution}>, notLoaded: list<string>}
     *
     * @since  2.0.0
     */
    public function contributions(HydratedCart $cart, User $customer, Money $subtotal): array
    {
        $plugins = AlfaPluginHelper::get();
        $event = new CartTotalsEvent('onCartTotals', ['subject' => $this->contributionRequest($cart, $subtotal)]);
        $notLoaded = [];

        foreach ($plugins->dispatchToEachIsolatedFor($cart->subject(), $plugins->admitted($customer, 'alfa'), $event) as $failure) {
            if ($failure->error instanceof PluginUnavailable && $failure->error->reason === PluginUnavailable::NOT_LOADED) {
                $notLoaded[] = $failure->listener;

                continue;
            }

            $this->pluginFailed('Cart totals contribution failed (' . $failure->listener . ')', $failure->error);
        }

        return ['charges' => $event->getContributions(), 'notLoaded' => $notLoaded];
    }

    /**
     * What each offered method drew under itself, keyed by method id: the panel its
     * plugin set through paymentMethods() or shipmentMethods(), its owner the
     * method's own plugin unless the plugin named another. A method whose plugin
     * drew nothing has no entry.
     *
     * THE CART IS PASSED IN, NOT FETCHED. Every method is drawn against the cart
     * the caller has already settled and is about to snapshot (never against a
     * fresh read of the session) so what a shopper is shown and what they are
     * charged are the same cart, and a plugin cannot be handed a different one
     * than its sibling two lines above.
     *
     * @param string $kind 'payment' or 'shipment'.
     * @param array $offered The offered methods.
     * @param int $chosenId The one the cart records as chosen.
     * @param Money $total The merchandise total.
     * @param HydratedCart $cart The settled cart being offered.
     *
     * @return MethodViewContribution[]
     *
     * @since  2.0.0
     */
    public function methodViews(
        string $kind,
        array $offered,
        int $chosenId,
        Money $total,
        HydratedCart $cart,
        ?Money $payable = null,
    ): array {
        $isPayment = $kind === 'payment';
        $group = $isPayment ? 'alfa-payments' : 'alfa-shipments';
        $slot = $isPayment ? CheckoutSurface::PaymentMethods->value : CheckoutSurface::ShipmentMethods->value;
        $plugins = AlfaPluginHelper::get();
        $views = [];

        foreach ($offered as $method) {
            $type = (string) ($method->type ?? '');
            $methodId = (int) ($method->id ?? 0);

            // Each offered method's plugin, through the plugin helper (targeted): its ambient subscriptions
            // engaged once through Joomla's own import (in place of a second registration by hand), the view
            // delivered to its declared handler; a plugin unavailable, or with no view, draws nothing.
            try {
                $id = PluginId::from($group, $type);
                $plugin = $plugins->bootSingle($id);
            } catch (PluginUnavailable|InvalidArgumentException) {
                continue;
            }

            $plugins->importSingle($id);

            // Asked only of a plugin whose own class implements the event (AlfaPluginHelper::draws()).
            if (!$plugins->draws($plugin, 'onCartView')) {
                continue;
            }

            $selected = $methodId === $chosenId;
            $request = $this->methodViewRequest($method, $selected, $total, $cart, $payable);

            $event = $isPayment
                ? new PaymentsCartViewEvent('onCartView', ['subject' => $request])
                : new ShipmentsCartViewEvent('onCartView', ['subject' => $request]);

            // A METHOD'S DECORATION IS NOT ITS ELIGIBILITY. What a carrier or a
            // gateway wants to draw beside itself is optional; whether the cart
            // may use it was decided before this method was called, by the
            // engine, and is not revisited here. So a plugin that throws while
            // drawing loses its markup and nothing else: the method stays
            // offered, the next plugin still runs, and the page still renders.
            // The alternative is the one this catch exists to prevent: one
            // carrier's template bug taking down every cart in the shop.
            try {
                $plugins->dispatchTo($plugin, $event);

                $panel = Surfaces::collect($event, $group, $type)[$slot] ?? null;
                // A payment method's plugin may turn the Place Order button off with its panel (disablePlaceOrder()).
                $buttonOff = $event instanceof PaymentsCartViewEvent && $event->disablesPlaceOrder();

                if ($panel !== null) {
                    $views[$methodId] = new MethodViewContribution(
                        methodId: $methodId,
                        layout: (string) $panel['layout'],
                        layoutData: (array) $panel['layoutData'],
                        pluginType: (string) $panel['layoutPluginType'],
                        pluginName: (string) $panel['layoutPluginName'],
                        disablesPlaceOrder: $buttonOff,
                    );
                } elseif ($buttonOff) {
                    // The button is turned off only beside a panel, where the buyer reads why: a plugin that drew
                    // none leaves it on, and its author finds the reason here.
                    Log::add(
                        'Cart: ' . $group . '/' . $type . ' turned the Place Order button off for method #' . $methodId
                        . ' and drew no panel in onCartView; the button stays on. Set a layout that says why.',
                        Log::WARNING,
                        'com_alfa.cart',
                    );
                }
            } catch (Throwable $e) {
                $this->pluginFailed(
                    $kind . ' view failed (onCartView, ' . $group . '/' . $type . ', method #' . $methodId . ')',
                    $e,
                );

                continue;
            }
        }

        return $views;
    }

    /**
     * Ask each method plugin what code its panel needs on this page.
     *
     * ONCE PER PLUGIN, FROM THE PUBLISHED LIST. The offer is the wrong list
     * to ask from: it narrows as the shopper types an address or removes a
     * line, and a script cannot be added to a page after its head is
     * compiled: a carrier that becomes eligible after a country change would
     * arrive without its script. So every plugin behind a published method is
     * asked, and the offer decides only which panels are drawn.
     *
     * Called by the HTML renders alone. The JSON tasks never call it, because
     * nothing declared inside them could reach the browser.
     *
     * Same isolation as the views: a plugin that throws loses its assets and
     * nothing else.
     *
     * @param string $kind 'payment' or 'shipment'.
     * @param array $published The published methods of that kind, keyed by id.
     * @param HtmlDocument $document The page being built.
     *
     *
     * @since  2.0.0
     */
    public function methodAssets(string $kind, array $published, HtmlDocument $document): void
    {
        $isPayment = $kind === 'payment';
        $group = $isPayment ? 'alfa-payments' : 'alfa-shipments';
        $byType = [];

        foreach ($published as $method) {
            $type = (string) ($method->type ?? '');

            if ($type === '') {
                continue;
            }

            $byType[$type][(int) ($method->id ?? 0)] = Method::of(record: $method);
        }

        $plugins = AlfaPluginHelper::get();

        foreach ($byType as $type => $methods) {
            try {
                $plugin = $plugins->bootSingle(PluginId::from($group, $type));
            } catch (PluginUnavailable|InvalidArgumentException) {
                continue;
            }

            if (!$plugins->draws($plugin, 'onCartViewAssets')) {
                continue;
            }

            $request = new CartAssetsRequest(kind: $kind, methods: $methods, document: $document);

            $event = $isPayment
                ? new PaymentsCartViewAssetsEvent('onCartViewAssets', ['subject' => $request])
                : new ShipmentsCartViewAssetsEvent('onCartViewAssets', ['subject' => $request]);

            try {
                $plugins->dispatchTo($plugin, $event);
            } catch (Throwable $e) {
                $this->pluginFailed(
                    $kind . ' assets failed (onCartViewAssets, ' . $group . '/' . $type . ')',
                    $e,
                );
            }
        }
    }

    /**
     * A carrier failed while being asked what it charges.
     *
     * A POLICY OF ITS OWN, BECAUSE PRICING IS NOT PRESENTATION. The
     * contribution policy next door logs and continues, which is right for a
     * badge beside a method and wrong for the carriage: a carrier that could
     * not price the cart has not priced it, so the caller turns this into
     * ShippingQuote::unavailable() and the method leaves the list with a reason
     * the shopper can read. Nothing is charged, nothing is offered, and nothing
     * is shrugged off.
     *
     * Same two audiences as everywhere else: an error in the cart log for
     * whoever maintains the shop, and a rethrow under JDEBUG so a developer
     * meets the failure instead of a withdrawn method. An error and not a
     * warning: the cart went on, and the carrier is still broken and off the
     * list, so a log read for errors only has to show it.
     *
     * @param string $type The shipment plugin that threw.
     * @param Throwable $e What it threw.
     *
     *
     * @since  2.0.0
     */
    private function quoteFailed(string $type, Throwable $e): void
    {
        if (\defined('JDEBUG') && JDEBUG) {
            throw $e;
        }

        Log::add(
            'Shipping quote failed (' . $type . '), method withdrawn: '
            . $e::class . ' - ' . ErrorText::of($e),
            Log::ERROR,
            'com_alfa.cart',
        );
    }

    /**
     * A plugin failed while being asked to CONTRIBUTE something optional.
     *
     * The policy, stated once because two hooks share it: under JDEBUG the
     * failure is raised, because a developer asked to see it; otherwise it is an
     * error in the cart log and the caller carries on without that plugin's
     * answer. What it deliberately does NOT do is decide anything commercial:
     * a plugin that could not draw its box has not made a method ineligible,
     * and a plugin that could not name a surcharge has not changed the price.
     *
     * AN ERROR, THOUGH THE CART GOES ON. The level is the failure's, not its
     * consequence's: the page drew, and the plugin is still broken, as a field
     * that fails on the product page is, which is written as an error too.
     * Written as a warning, a method whose panel never draws was missing from a
     * log read for errors only.
     *
     * THIS IS FOR PRESENTATION AND COLLECTION HOOKS ONLY. Pricing, transactions,
     * placement and persistence keep the boundaries they have: a failure there
     * means the act did not happen, and pretending otherwise is how a shop
     * ships an order it was never paid for.
     *
     * The message names the plugin, the hook and the method so the log is
     * enough to find the fault; the exception's own text is included and its
     * trace is not.
     *
     * @param string $what The context: which hook, which plugin, which method.
     * @param Throwable $e What it threw.
     *
     *
     * @since  2.0.0
     */
    private function pluginFailed(string $what, Throwable $e): void
    {
        if (\defined('JDEBUG') && JDEBUG) {
            throw $e;
        }

        Log::add(
            $what . ': ' . $e::class . ' - ' . ErrorText::of($e),
            Log::ERROR,
            'com_alfa.cart',
        );
    }

    /**
     * The carrier's record, whatever its state; null for no carrier.
     *
     * @since  2.0.0
     */
    private function shipmentRecord(int $shipmentId): ?object
    {
        if ($shipmentId == 0) {
            return null;
        }

        $shipmentModel = Models::create(ShipmentModel::class, ['ignore_request' => true]);

        // getItem() answers FALSE for a row that is not there, and the caller
        // reads this as "no carrier". Returning it unconverted made the
        // declared ?object a lie and turned a deleted method into a TypeError
        // in the middle of pricing a cart.
        $record = $shipmentModel->getItem($shipmentId);

        return \is_object($record) ? $record : null;
    }

    /**
     * The cart as a plugin reads it, carrying what the checkout currently holds.
     *
     * THE PENDING VALUES ARE READ ONCE, HERE. A plugin asking for the postcode
     * mid-checkout must get what the shopper has just typed, not what an
     * address row saved last week, and must get their DELETION of it too. The
     * facade does not fetch them itself: this dispatcher knows which submission
     * is being evaluated, and a facade that read the session on its own could
     * hand one plugin a different cart than the plugin beside it.
     *
     * An operator placement reads none: the session's checkout values
     * are the storefront's, and with Joomla's Shared Sessions on they are the
     * staff member's own, never the customer's whose order the builder makes.
     *
     * @param HydratedCart $cart The settled cart.
     * @param Money|null $subtotal The settled cart-item amount the caller already has.
     *
     *
     * @since  2.0.0
     */
    private function reader(HydratedCart $cart, ?Money $subtotal = null, ?Money $payable = null): Cart
    {
        [$delivery, $invoice] = $this->pending($cart);

        return Cart::of($cart, $delivery, $invoice, $subtotal, $payable);
    }

    /**
     * The delivery and invoice values the checkout submitted, the delivery ones with this request's destination: what
     * the reader is built with ({@see self::reader()}), and part of the state a carrier's answer is kept for.
     *
     * @param HydratedCart $cart The settled cart.
     *
     * @return array{0: array, 1: array} The delivery values and the invoice values, by column name.
     *
     * @since  3.0.0
     */
    private function pending(HydratedCart $cart): array
    {
        // The checkout form a shopper is filling in lives in the session of a web request; staff placing an order and a
        // run outside a web request have none.
        $form = $cart->subject()->isOperatorPlacement() || !$this->app instanceof CMSWebApplicationInterface
            ? []
            : (array) $this->app->getUserState('com_alfa.cart.form_data', []);

        return [
            $this->withBoundDestination((array) ($form[FieldsHelper::FIELDS_KEY] ?? [])),
            (array) ($form[FieldsHelper::BILLING_FIELDS_KEY] ?? []),
        ];
    }

    /**
     * The destination THIS submission bound, written into the delivery values
     * the reader is built from.
     *
     * WITHOUT THIS THE CART API AND THE CORE WOULD ANSWER DIFFERENTLY, and the
     * difference is not hypothetical. The bound place is resolved from the
     * checkout FORM (typed values, else the shopper's sole saved address, else
     * the field's own default) while the raw user-state array holds only what
     * was actually typed. A guest with one saved address and nothing typed
     * gives a bound place and an empty pending array, so a carrier asking the
     * cart where the order was going would have been told "nobody knows" while
     * the offer filter was already using the country.
     *
     * Overlaid as a PENDING value because that is exactly what it is: this
     * request's answer, which the address view already ranks above the saved
     * row. Nothing is bound when nothing was submitted, and then the reader
     * falls through to the typed values and the row as before.
     *
     * @param array $delivery The submitted delivery values, by column name.
     *
     * @return array The same, with this request's destination in it.
     *
     * @since  2.0.0
     */
    private function withBoundDestination(array $delivery): array
    {
        if ($this->boundPlaceId === null) {
            return $delivery;
        }

        $column = (string) (FieldsHelper::deliveryPlaceField()->field_name ?? '');

        // No mapped destination field is a shop that cannot say where anything
        // is going. There is no column to write the bound place into, and
        // inventing one would be the guess the resolver exists to refuse.
        if ($column === '') {
            return $delivery;
        }

        $delivery[$column] = (string) $this->boundPlaceId;

        return $delivery;
    }

    /**
     * Tell this dispatcher where the current submission says the order is going.
     *
     * Called by the computation, which owns the binding; the dispatcher only
     * has to carry it into the reader so that everything asking the cart gets
     * the same destination the offer filter used.
     *
     * @param int|null $placeId The bound place, or null when none was submitted.
     *
     *
     * @since  2.0.0
     */
    public function bindDeliveryPlace(?int $placeId): void
    {
        $this->boundPlaceId = $placeId !== null && $placeId > 0 ? $placeId : null;
    }

    /**
     * The delivery address as a plugin would read it: pending submission
     * first, saved row behind it.
     *
     * Exposed because the CART needs the same reading when it resolves a
     * method's own destination field: a carrier overriding the destination must
     * be filtered, quoted and placed against what the shopper has just typed,
     * exactly as the postcode it prices by already is. Building a second reader
     * elsewhere would be a second answer to "what did they type".
     *
     * @param HydratedCart $cart The settled cart.
     *
     *
     * @since  2.0.0
     */
    public function deliveryAddress(HydratedCart $cart): AddressView
    {
        return $this->reader($cart)->delivery();
    }

    /**
     * What a carrier is asked to quote against.
     *
     * THE DESTINATION IS THE REQUEST'S, NOT THE ROW'S. Where the order is going
     * is settled by the checkout before this is built and handed in, because
     * the cart row records where a previous submission was going and quoting
     * against that charged the wrong zone.
     *
     * @since  2.0.0
     */
    private function shippingCostRequest(
        object $method,
        HydratedCart $cart,
        float $merchandiseTotal,
        bool $chosen,
    ): ShippingCostRequest {
        // THE CARRIER IS ASKED ABOUT WHAT IS BOUGHT. A line flagged
        // unavailable stays in the cart and on the page, but nobody pays for it
        // and nothing ships it: its units, weight and size are not the
        // parcel's, so the carrier reads the payable lines only.
        $payable = $cart->withLines($cart->payableLines());

        return new ShippingCostRequest(
            // Selected only for the carrier this cart ships with: chosen by the
            // shopper, or assumed while placement tests the method it was
            // submitted with. One asked only to be listed is told it is not.
            method: Method::of($method, selected: $chosen),
            cart: $this->reader($payable, Money::of($merchandiseTotal, $cart->currency())),
        );
    }

    private function contributionRequest(HydratedCart $cart, Money $subtotal): ContributionRequest
    {
        // THE PLUGINS CHARGE FOR WHAT IS BOUGHT. A line flagged unavailable is
        // shown but not paid for, and a per-line charge such as a
        // subscription sign-up fee does not depend on the line's price, so the
        // line list and the cart the plugins read hold the payable lines only.
        $payable = $cart->withLines($cart->payableLines());
        $lines = [];

        foreach ($payable->lines() as $line) {
            $rate = 0.0;

            if (isset($line->data->price) && \is_object($line->data->price)) {
                $rate = (float) $line->data->price->getTaxes()->getEffectiveRate();
            }

            $lines[] = new ContributionLine(
                lineId: (int) ($line->id ?? 0),
                itemId: (int) ($line->id_item ?? 0),
                taxRate: $rate,
            );
        }

        return new ContributionRequest(lines: $lines, cart: $this->reader($payable, $subtotal));
    }

    private function methodViewRequest(
        object $method,
        bool $selected,
        Money $total,
        HydratedCart $cart,
        ?Money $payable = null,
    ): MethodViewRequest {
        return new MethodViewRequest(
            method: Method::of($method, $selected),
            cart: $this->reader($cart, $total, $payable),
        );
    }
}

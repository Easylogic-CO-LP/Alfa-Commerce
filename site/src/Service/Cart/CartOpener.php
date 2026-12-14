<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Cart;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Service\Cart\AdoptionMemory;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartIdentity;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartLocator;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartResolution;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Cart\GuestCartAdoption;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use LogicException;
use Throwable;

defined('_JEXEC') or die;

/**
 * Open a cart for one request.
 *
 * Nothing else: resolve which cart this is (discovery and guest adoption are
 * the locator's) with the adoption failure net; compose the owners that
 * serve it; hold the lines adoption moved to this cart's rules; and read the
 * cart, or count it from its rows (counts()), found the same way. It computes
 * no total, writes no line and speaks to no shopper of its own accord.
 *
 * @since  2.0.0
 */
final class CartOpener
{
    /**
     * @param CartRepository|null $repository The store, or one the caller supplies.
     *
     * @since  2.0.0
     */
    public function __construct(private readonly ?CartRepository $repository = null)
    {
    }

    /**
     * @param int $cartId A named cart, or 0 to discover one.
     * @param CartSubject|null $subject Whose cart; the visitor's own when omitted.
     * @param CartResolution|null $mode What the operation may do; Mutable when omitted.
     *
     * @since  2.0.0
     */
    public function open(int $cartId = 0, ?CartSubject $subject = null, ?CartResolution $mode = null): OpenedCart
    {
        $app = Factory::getApplication();
        $repository = $this->repository();
        $keys = new RecognizeKey($app->getInput());
        $subject ??= CartSubject::ambient();
        $identity = $this->locate($repository, $subject, $mode ?? CartResolution::Mutable, $cartId, (string) $keys->read());
        $cart = $this->compose($repository, $identity, $subject, $keys);

        // ON THE STOREFRONT THE CART IS DELIVERED WHERE THE CHECKOUT SAYS: the place typed in this checkout,
        // else a signed-in customer's saved address the checkout fills in, bound before the cart is read so its goods
        // and its carriage are priced there on every page that reads the cart (the cart page, its re-renders, the
        // cart module's drawer and the placement). A request that binds a place of its own (the checkout form, the
        // submission) binds over it. Staff placing for a customer bind the place the order builder names.
        if (!$subject->isOperatorPlacement() && $app->isClient('site')) {
            $cart->computation->bindDeliveryPlace(CheckoutAddress::place(userId: $subject->customerId()));
        }

        // The lines adoption moved are held to this cart's rules BEFORE the cart is read, so what is read is what the
        // rules left.
        if ($identity->adoption->needsReclamp()) {
            $cart->lines->reclamp($identity->adoption->movedLines);
        }

        $cart->hydrator->reload();

        return $cart;
    }

    /**
     * How many lines and pieces this person's own cart holds, counted from its rows: the cart open() would find under
     * Current, a guest cart this browser left adopted as open() adopts it, and nothing read of the cart but its rows.
     * No product is read, nothing is priced and no plugin is asked, so a page that only says how much the cart holds
     * (a drawer that stays closed) costs one lookup and one count. A person who cannot have a cart costs nothing.
     *
     * Lines a merge has just moved in are held to this cart's rules first, as open() holds them, so the count is what
     * the rules left; that is the one request after a merge, and it reads the moved lines' products to clamp them.
     *
     * @param CartSubject|null $subject Whose cart; the visitor's own when omitted.
     *
     * @return array{lines: int, quantity: int} Both 0 when there is no cart, or it could not be read (logged).
     *
     * @since  3.0.0
     */
    public function counts(?CartSubject $subject = null): array
    {
        $none = ['lines' => 0, 'quantity' => 0];
        $keys = new RecognizeKey(Factory::getApplication()->getInput());
        $subject ??= CartSubject::ambient();
        $recognizeKey = (string) $keys->read();
        $owner = $subject->owner($recognizeKey);

        if (!$owner->isIdentified()) {
            return $none;
        }

        $repository = $this->repository();
        $identity = $this->locate($repository, $subject, CartResolution::Current, 0, $recognizeKey);

        if ($identity->adoption->needsReclamp()) {
            $cart = $this->compose($repository, $identity, $subject, $keys);
            $cart->lines->reclamp($identity->adoption->movedLines);
        }

        try {
            // As the reading finds it: the cart a merge moved the identity to, else the owner's own.
            $cartId = $identity->cartId > 0 ? $identity->cartId : $repository->findCartIdFor($owner);

            return $cartId > 0 ? $repository->lineCounts($cartId) : $none;
        } catch (Throwable $e) {
            AlfaLog::register();
            Log::add('Cart count failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.orders');

            return $none;
        }
    }

    /**
     * The store: the one the caller supplied, else the site's.
     */
    private function repository(): CartRepository
    {
        return $this->repository ?? new CartRepository(Factory::getContainer()->get('DatabaseDriver'));
    }

    /**
     * Which cart is meant (discovery and guest adoption are the locator's), with the adoption failure net: a failed
     * adoption is logged and the cart is found as though none had been tried.
     */
    private function locate(CartRepository $repository, CartSubject $subject, CartResolution $mode, int $namedCartId, string $recognizeKey): CartIdentity
    {
        try {
            return (new CartLocator(
                new GuestCartAdoption($repository, new AdoptionMemory(Factory::getApplication())),
            ))->resolve($subject, $mode, $namedCartId, $recognizeKey);
        } catch (Throwable $e) {
            AlfaLog::register();
            Log::add('Guest cart adoption failed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.orders');

            return CartIdentity::of($namedCartId, $recognizeKey, $mode, $namedCartId);
        }
    }

    /**
     * The owners that serve one cart, composed and begun for the identity found; nothing read yet.
     */
    private function compose(CartRepository $repository, CartIdentity $identity, CartSubject $subject, RecognizeKey $keys): OpenedCart
    {
        $app = Factory::getApplication();
        $db = Factory::getContainer()->get('DatabaseDriver');
        $messaging = new CartMessaging($app);
        $configuration = new CartLineConfiguration($repository);

        // Where the cart is delivered: one binding for its goods and its carriage.
        $delivery = new DeliveryBinding();
        $hydrator = new CartHydrator(
            $repository,
            new CartItemLoader($db),
            $configuration,
            new CartLinePresenter($subject),
            $messaging,
            Models::factory(),
            $delivery,
        );
        $plugins = new CartPluginDispatch($app);

        // The row writer is made after the computation that touches it: the computation's callback reads it when it
        // runs, which is never before it is set below.
        $late = new class () {
            public ?CartRowWriter $rows = null;
        };
        $computation = new CartComputation(
            $repository,
            $plugins,
            static fn (): HydratedCart => $hydrator->current(),
            static function () use ($late): void {
                ($late->rows ?? throw new LogicException('The cart row writer is touched before it is made.'))->touch();
            },
            $delivery,
            static function () use ($hydrator): void {
                $hydrator->reprice();
            },
        );
        $rows = $late->rows = new CartRowWriter($repository, $hydrator, $computation, $messaging, $keys);
        $lines = new CartLineWriter(
            $repository,
            $hydrator,
            new CartItemLoader($db),
            $configuration,
            new LineQuantityClamp($repository, $messaging),
            $rows,
            $messaging,
        );

        $hydrator->begin($identity, $subject);

        return new OpenedCart(
            $hydrator,
            $computation,
            $rows,
            $lines,
            $configuration,
            $plugins,
            new MethodReconciliation($repository, $computation, static fn (): HydratedCart => $hydrator->current(), $rows),
            $messaging,
        );
    }
}

<?php

/**
 * The storefront's checkout as a run reads it: a cart settled as the cart page settles it, its form drawn by the
 * component's own templates, and placement's own check of a method kind on the same cart.
 *
 * WHY THIS EXISTS. Whether a cart can be bought is said in three places that must agree: the requirement of each kind
 * (CartMethods), the checkout page (a section per kind, its list, and the sentences under an empty one) and placement's
 * refusal. A suite that proves one of them proves nothing of the other two; this reads all three where the storefront
 * reaches them.
 *
 * WHAT IT DOES. settle() opens a cart by id for a storefront visitor (CartSubject::shopper) and settles it as the cart
 * page does (CheckoutCart, CartSnapshotFactory). form() draws site/tmpl/cart/default_cart_form.php for that reading,
 * with the method lists of the kinds asked drawn by their own templates (default_select_payment.php,
 * default_select_shipment.php) and no other part of the page's own (the saved addresses' picker); the checkout's fields
 * are a form with no field, its XML an empty <form/>, as they are not the question. check() asks placement's own check
 * of a kind (OrderPlacement::checkPaymentMethod() or checkShipmentMethod()) on that cart, for a storefront visitor, and
 * gives whether it lets the order through, the failures it records and what the visitor is shown. Nothing is placed;
 * the settle writes what it always writes on the cart's own row (a chosen method it drops or takes).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Site\Service\Cart\CartSnapshot;
use Alfa\Component\Alfa\Site\Service\Cart\CartSnapshotFactory;
use Alfa\Component\Alfa\Site\Service\Cart\CheckoutCart;
use Alfa\Component\Alfa\Site\Service\Cart\OpenedCart;
use Alfa\Component\Alfa\Site\Service\Checkout\OrderPlacement;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\User;

\defined('_JEXEC') or die;

require_once __DIR__ . '/CartInternals.php';

final class CheckoutPage
{
    /**
     * A cart opened by id for a storefront visitor and settled as the cart page settles it, with no destination given.
     *
     * @param int $cartId The cart.
     * @param User $visitor The visitor whose cart it is: a guest is User(0).
     *
     * @return array{0: OpenedCart, 1: CartSnapshot} The opened cart and its reading.
     *
     * @since  2.3.0
     */
    public static function settle(int $cartId, User $visitor): array
    {
        $cart = CartInternals::open($cartId, CartSubject::shopper($visitor));

        return [$cart, (new CheckoutCart($cart, new CartSnapshotFactory()))->settle(null)];
    }

    /**
     * The checkout form the storefront draws for a reading, with the method lists of the kinds given.
     *
     * @param CartSnapshot $snapshot The reading (settle()).
     * @param list<MethodKind> $kinds The kinds whose lists are drawn; another kind's section keeps its heading only.
     *
     * @return string The HTML.
     *
     * @since  2.3.0
     */
    public static function form(CartSnapshot $snapshot, array $kinds): string
    {
        $app = self::app();

        if ($app->getDocument() === null) {
            $app->loadDocument();
        }

        // Headless, nothing has dispatched the component, so the asset registry a page loads is asked for by name.
        $app->getDocument()->getWebAssetManager()->getRegistry()->addExtensionRegistryFile('com_alfa');

        $lists = array_map(static fn (MethodKind $kind): string => 'select_' . $kind->value, $kinds);
        $view = new class ($app->getDocument(), $snapshot, $lists) {
            public object $form;
            public array $savedUserInfo = [];
            public bool $invoiceDiffers = false;
            public ?string $pickerRole = null;
            public string $selectUserInfoTpl = 'select_user_info';
            public string $selectShipmentTpl = 'select_shipment';
            public string $selectPaymentTpl = 'select_payment';

            /**
             * @param list<string> $lists The sub-templates drawn.
             */
            public function __construct(private object $document, public CartSnapshot $snapshot, private array $lists)
            {
                // A form with no field: the page reads its fieldsets, which a Form without XML refuses to look for.
                $this->form = new Form('cart');
                $this->form->load('<form/>');
            }

            public function getDocument(): object
            {
                return $this->document;
            }

            public function escape(mixed $value): string
            {
                return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
            }

            public function loadTemplate(?string $tpl = null): string
            {
                if (!\in_array($tpl, $this->lists, true)) {
                    return '';
                }

                return $this->draw('default_' . $tpl . '.php');
            }

            public function draw(string $file): string
            {
                ob_start();

                try {
                    include JPATH_SITE . '/components/com_alfa/tmpl/cart/' . $file;
                } finally {
                    $html = (string) ob_get_clean();
                }

                return $html;
            }
        };

        return $view->draw('default_cart_form.php');
    }

    /**
     * Placement's own check of a kind on a cart, for a storefront visitor: whether it lets the order through with the
     * method given (0 for none), the failures it records, and what the visitor is shown.
     *
     * @param OpenedCart $cart The cart (settle()).
     * @param MethodKind $kind The kind checked.
     * @param int $methodId The method the submission names, 0 for none.
     * @param User $visitor The visitor whose cart it is.
     *
     * @return array{passed: bool, failures: list<array{code: string, params: array}>, told: list<string>}
     *
     * @since  2.3.0
     */
    public static function check(OpenedCart $cart, MethodKind $kind, int $methodId, User $visitor): array
    {
        $app = self::app();
        $app->getMessageQueue(true);
        $placement = new OrderPlacement(CartInternals::placement($cart), null, CartSubject::shopper($visitor));
        $asked = \Closure::bind(
            static fn (OrderPlacement $placement, int $id): bool => $kind === MethodKind::Payment
                ? $placement->checkPaymentMethod($id)
                : $placement->checkShipmentMethod($id),
            null,
            OrderPlacement::class,
        );
        $passed = $asked($placement, $methodId);

        return [
            'passed' => $passed,
            'failures' => $placement->getFailures(),
            'told' => array_map(static fn (array $message): string => (string) $message['message'], $app->getMessageQueue(true)),
        ];
    }

    /**
     * The application the suite runs, whose document draws the page and whose queue holds what the visitor is shown.
     *
     * @since  2.3.0
     */
    private static function app(): CMSApplication
    {
        $app = Factory::getApplication();

        if (!$app instanceof CMSApplication) {
            throw new LogicException('The checkout is read in a CMS application, not ' . $app::class . '.');
        }

        return $app;
    }
}

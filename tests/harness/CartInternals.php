<?php

/**
 * A cart opened through its real owners, for a suite that means to reach them.
 *
 * Production opens a cart only through the application service and the
 * placement cart; a suite proving what the hydrator, the computation or the
 * writers do opens one directly, by cart id and on stated terms, and addresses
 * the owner it is testing.
 *
 * It also says what a buyer posts for a product's default combination: the add
 * gate refuses a combination product unless the request answers every dimension
 * that has a choice, so a suite adding one names the combination it means.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartResolution;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartSubject;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Alfa\Component\Alfa\Site\Service\Cart\CartOpener;
use Alfa\Component\Alfa\Site\Service\Cart\OpenedCart;
use Alfa\Component\Alfa\Site\Service\Checkout\PlacementCart;
use Alfa\Component\Alfa\Site\Service\Variant\CombinationResolver;
use Joomla\CMS\Factory;

\defined('_JEXEC') or die;

final class CartInternals
{
    /**
     * Open a cart by id (0 discovers), on a subject (the visitor's when
     * omitted), under a mode (Mutable when omitted). A repository may be
     * supplied to probe a failure beneath it.
     *
     * @since  1.10.0
     */
    public static function open(int $cartId = 0, ?CartSubject $subject = null, ?CartResolution $mode = null, ?CartRepository $repository = null): OpenedCart
    {
        return (new CartOpener($repository))->open($cartId, $subject, $mode);
    }

    /**
     * A placement cart around exactly this opened cart.
     *
     * @since  1.10.0
     */
    public static function placement(OpenedCart $cart): PlacementCart
    {
        $make = \Closure::bind(
            static fn (OpenedCart $c): PlacementCart => new PlacementCart($c),
            null,
            PlacementCart::class,
        );

        return $make($cart);
    }

    /**
     * The configuration a buyer posts for a product's default combination (the
     * one the storefront preselects): a value for every dimension, in the shape
     * VariantHelper::requestSelection() returns. A plain product answers with an
     * empty selection.
     *
     * @since  1.10.0
     */
    public static function defaultConfiguration(int $itemId): array
    {
        $data = ItemFieldsHelper::getDataForItem($itemId);

        return [
            'selection'      => CombinationResolver::defaultSelection($data->fields, $data->combinations),
            'optionValueIds' => [],
            'payloads'       => [],
        ];
    }

    /**
     * Post that default combination as sel[] on the application input, where the
     * storefront's request reader (VariantHelper::requestSelection()) takes it
     * from — for a suite that adds through AddToCartRequest or a controller.
     *
     * @since  1.10.0
     */
    public static function postDefaultConfiguration(int $itemId): void
    {
        Factory::getApplication()->getInput()->set('sel', self::defaultConfiguration($itemId)['selection']);
    }
}

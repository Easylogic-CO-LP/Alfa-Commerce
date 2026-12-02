<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Factory;

/**
 * The payment or shipping methods a text names ({apayment}, {ashipping}), each with the picture the shop set for it.
 *
 * On a product's page: the methods its buy box lists, those that apply to the product and to the visitor and are set to
 * show on the product page, read once by the page. In any other text, which names no product: the methods that apply
 * to every product and to the visitor (no category, manufacturer or product list of theirs keeps one out), whatever
 * their setting for the product page, since that page is not drawn.
 *
 * @since  2.3.0
 */
final class ProductMethods
{
    /** The payment methods. */
    public const PAYMENT = 'payment';

    /** The shipping methods. */
    public const SHIPMENT = 'shipment';

    /**
     * The methods of a text of no product, read in this request, by kind.
     *
     * @var array<string, list<object>>
     *
     * @since  2.3.0
     */
    private static array $shopWide = [];

    /**
     * The methods of one kind a text names, in the shop's order, each with its picture (image, null without one).
     *
     * @param string $kind {@see self::PAYMENT} or {@see self::SHIPMENT}.
     * @param object|null $item The product whose page is drawn; null for a text of no product.
     *
     * @return list<object> Each method: id, name, description, image and the rest of its row.
     *
     * @since  2.3.0
     */
    public static function of(string $kind, ?object $item): array
    {
        $kind = $kind === self::SHIPMENT ? self::SHIPMENT : self::PAYMENT;

        if ($item !== null) {
            $methods = array_values(array_filter(
                (array) ($item->{$kind . '_methods'} ?? []),
                static fn (mixed $method): bool => \is_object($method) && !empty($method->show_on_product),
            ));

            return self::withImages(kind: $kind, methods: $methods);
        }

        if (!isset(self::$shopWide[$kind])) {
            $user = Factory::getApplication()->getIdentity();
            self::$shopWide[$kind] = $user === null ? [] : self::withImages(kind: $kind, methods: array_values(AlfaHelper::getFilteredMethods(
                categories:    [],
                manufacturers: [],
                usergroups:    PriceContext::customerGroups(customer: $user),
                userId:        (int) $user->id,
                baseTable:     $kind,
                lines:         [],
            )));
        }

        return self::$shopWide[$kind];
    }

    /**
     * Forget what this request read, between the runs of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$shopWide = [];
    }

    /**
     * The methods, each a copy carrying its picture: the first image the shop set for it, read in one call.
     *
     * @param string $kind The kind.
     * @param list<object> $methods The methods.
     *
     * @return list<object>
     *
     * @since  2.3.0
     */
    private static function withImages(string $kind, array $methods): array
    {
        if ($methods === []) {
            return [];
        }

        $media = (array) MediaHelper::getMediaData(origin: $kind, itemIDs: array_map(static fn (object $method): int => (int) $method->id, $methods));
        $out = [];

        foreach ($methods as $method) {
            $rows = $media[(int) $method->id] ?? null;
            $copy = clone $method;
            $copy->image = \is_array($rows) && isset($rows[0]) && \is_object($rows[0]) ? $rows[0] : null;
            $out[] = $copy;
        }

        return $out;
    }
}

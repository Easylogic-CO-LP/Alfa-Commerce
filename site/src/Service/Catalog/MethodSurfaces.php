<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\ItemSurface;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\SurfaceMap;
use Alfa\Component\Alfa\Administrator\Event\ItemFields\Surfaces;
use Alfa\Component\Alfa\Administrator\Event\Payments\ItemViewEvent as PaymentsItemViewEvent;
use Alfa\Component\Alfa\Administrator\Event\Shipments\ItemViewEvent as ShipmentsItemViewEvent;
use Closure;

/**
 * The product page's payment and shipping methods blocks, as the page's slots hold them: for each method of the block,
 * core's row (the layout methods.item: its image, its title, the description the shop wrote), then what the method's
 * plugin adds below it, in the place its product page event offers; and the other places that event offers (beside
 * the title, next to add to cart), each where the page draws it. One loop for both kinds: the same rows, the same
 * event, the same places.
 *
 * Core always draws the row, so the method's image, title and description show wherever the block shows; a plugin
 * adds to it, never in place of it (the owner's decision 1 of 11 Dec, e and the ruling G2).
 *
 * @since  2.3.0
 */
final class MethodSurfaces
{
    /**
     * The two kinds: the plugin group, the block's place on the product page, the event a method's plugin is asked.
     *
     * @var array<string, array{group: string, slot: ItemSurface, event: class-string}>
     *
     * @since  2.3.0
     */
    private const KINDS = [
        'payment' => ['group' => 'alfa-payments', 'slot' => ItemSurface::PaymentMethods, 'event' => PaymentsItemViewEvent::class],
        'shipment' => ['group' => 'alfa-shipments', 'slot' => ItemSurface::ShipmentMethods, 'event' => ShipmentsItemViewEvent::class],
    ];

    /**
     * The page's slots with the methods blocks in them: for each kind, each method of its block (those set to show on
     * the product page by their own switch) in the order every method keeps, core's row then the parts its plugin adds.
     * The buy area's places (the buy form, next to add to cart) take nothing of a plugin while the product sells
     * nothing online: there is no add to cart for them to stand beside.
     *
     * A plugin that redirects (its event asks for one) stops the collection: the page answers the redirect. After each
     * method the item holds the slots as a read-only map (SurfaceMap), so the next plugin, which holds the item, reads
     * what the others contributed and cannot change it.
     *
     * @param object $item The product as its page holds it: payment_methods and shipment_methods, its methods of each
     *                     kind (the page's view keeps the block's in them).
     * @param array<string, list<array<string, mixed>>> $slots The page's slots so far.
     * @param array<string, array<int, object>> $images By kind, each method's image by its id; none for a method
     *                                                  without one.
     * @param Closure(string, string, object): void $ask Asks one method's plugin: its group, its element, the event.
     * @param bool $sellsOnline Whether the product sells online.
     *
     * @return array{
     *     slots: array<string, list<array<string, mixed>>>,
     *     redirect: PaymentsItemViewEvent|ShipmentsItemViewEvent|null,
     * }
     *
     * @since  2.3.0
     */
    public static function collect(object $item, array $slots, array $images, Closure $ask, bool $sellsOnline): array
    {
        $buyArea = [ItemSurface::BuyForm->value, ItemSurface::NearAddToCart->value];

        foreach (self::KINDS as $kind => $spec) {
            foreach (ProductMethods::inBlock((array) ($item->{$kind . '_methods'} ?? [])) as $method) {
                $type = (string) ($method->type ?? '');
                $event = new $spec['event']('onItemView', ['subject' => $item, 'method' => $method]);
                $ask($spec['group'], $type, $event);

                if ($event->hasRedirect()) {
                    return ['slots' => $slots, 'redirect' => $event];
                }

                // Core's row first, then what the plugin adds below it, in the block's place and the others it asked
                // for.
                $slots[$spec['slot']->value][] = self::row(method: $method, image: $images[$kind][(int) ($method->id ?? 0)] ?? null);
                $own = [];
                Surfaces::appendTo(target: $own, event: $event, ownerGroup: $spec['group'], ownerName: $type);

                foreach ($own as $slot => $descriptors) {
                    if (!$sellsOnline && \in_array($slot, $buyArea, true)) {
                        continue;
                    }

                    foreach ($descriptors as $descriptor) {
                        $slots[$slot][] = $descriptor;
                    }
                }

                $item->surfaces = new SurfaceMap($slots);
            }
        }

        return ['slots' => $slots, 'redirect' => null];
    }

    /**
     * Core's row for one method in its block: the layout methods.item (its image, its title, the description the shop
     * wrote).
     *
     * @param object $method The method.
     * @param object|null $image Its image, or null.
     *
     * @return array<string, mixed> The surface descriptor.
     *
     * @since  2.3.0
     */
    private static function row(object $method, ?object $image): array
    {
        return [
            'layout' => 'methods.item',
            'layoutData' => ['method' => $method, 'image' => $image],
            'layoutPluginType' => '',
            'layoutPluginName' => '',
            'showon' => '',
            'fieldId' => null,
            'fieldType' => null,
        ];
    }
}

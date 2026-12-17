<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Head;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Site\Helper\AlfaHelper;
use Alfa\Component\Alfa\Site\Helper\VariantHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceCalculator;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;
use Joomla\CMS\Uri\Uri;

/**
 * A product's page as schema.org data, in the shape the search engines document for a page where the product can be
 * bought (a merchant listing): a Product with its Offer, or for a product with variants a ProductGroup that holds one
 * Product for each published variant, with the address that opens the page on it.
 *
 * It says what the visitor's page says, from what the page has read: the product as the product's model made it, the
 * price its block prints ({@see StatedPrice}) and the stock status the storefront shows. A variant other than the one
 * the page displays is priced by the calculator's own batch, at the page's quantity and for the same visitor, the
 * price the page shows once that variant is chosen. Where the page shows no price nothing is stated: the search
 * engines take a product with an offer, a review or a rating, and the shop holds only the first. So a variant with no
 * price is not among the variants stated.
 *
 * What the variants share stands once, on the group, as the search engines' documentation of product variants has it:
 * the brand, the description and the pictures. A variant states what is its own. A picture is required of each one, so
 * a variant with none of its own states the product's first; the rest of the gallery is the group's.
 *
 * Left out, as the shop holds none of it: ratings and reviews, the return policy, the shipping terms, the item's
 * condition, how long a price holds, and which of a product's fields is its colour or its size (variesBy).
 *
 * @since  3.0.0
 */
final class ProductData
{
    /**
     * The longest description stated, in characters.
     *
     * @since  3.0.0
     */
    private const DESCRIPTION_LENGTH = 1000;

    /**
     * The stock statuses the storefront shows, as schema.org names them.
     *
     * @since  3.0.0
     */
    private const AVAILABILITY = [
        InventoryAvailabilityService::STATUS_IN_STOCK => 'https://schema.org/InStock',
        InventoryAvailabilityService::STATUS_BACKORDER => 'https://schema.org/BackOrder',
        InventoryAvailabilityService::STATUS_OUT_OF_STOCK => 'https://schema.org/OutOfStock',
    ];

    /**
     * The product's data, or null where the page shows no price: of the product, or of any of its variants.
     *
     * @param object $item The product as its page's model reads it, its texts as written (before the content plugins).
     * @param array<string, mixed> $settings The visitor's price settings (PriceSettings::get()).
     * @param string $address The page's canonical address, absolute.
     *
     * @return array<string, mixed>|null
     *
     * @since  3.0.0
     */
    public static function of(object $item, array $settings, string $address): ?array
    {
        $data = (array) ($item->combinations ?? []) === []
            ? self::single(item: $item, settings: $settings, address: $address)
            : self::group(item: $item, settings: $settings, address: $address);

        return $data === null ? null : ['@context' => 'https://schema.org'] + $data;
    }

    /**
     * The addresses of the pictures a page shows, in its order: whole, and encoded, as a file's name may hold spaces
     * or letters of any alphabet.
     *
     * @param iterable<mixed> $medias The media rows as the page has them (MediaHelper::getMediaData()).
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public static function pictures(iterable $medias): array
    {
        $addresses = [];

        foreach ($medias as $media) {
            $address = \is_object($media) && ($media->type ?? '') !== 'placeholder' ? (string) ($media->url ?? '') : '';

            if (preg_match('#^(?:https?:)?//#i', $address) === 1) {
                $addresses[] = (string) preg_replace_callback('/[^\x21-\x7E]/', static fn (array $byte): string => rawurlencode($byte[0]), $address);
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * A product without variants, or null where the page shows no price.
     *
     * @param object $item The product.
     * @param array<string, mixed> $settings The visitor's price settings.
     * @param string $address Its canonical address.
     *
     * @return array<string, mixed>|null
     *
     * @since  3.0.0
     */
    private static function single(object $item, array $settings, string $address): ?array
    {
        $price = StatedPrice::of(price: $item->price ?? null, settings: $settings);

        return $price === null ? null : self::stated([
            '@type' => 'Product',
            'name' => trim((string) ($item->name ?? '')),
            'image' => self::pictures((array) ($item->medias ?? [])),
            'description' => self::description(short: (string) ($item->short_desc ?? ''), full: (string) ($item->full_desc ?? '')),
            'sku' => self::code((string) ($item->sku ?? '')),
            'mpn' => trim((string) ($item->mpn ?? '')),
            ...Gtin::property($item->gtin ?? null),
            'brand' => self::brand($item),
            'offers' => self::offer(price: $price, status: $item->stockStatus ?? null, address: $address),
        ]);
    }

    /**
     * A product with variants: the group by the product's own name and texts, whatever variant the page displays, and
     * each published variant the page shows a price for; null where it shows one for none.
     *
     * @param object $item The product.
     * @param array<string, mixed> $settings The visitor's price settings.
     * @param string $address Its canonical address, the one page of every variant.
     *
     * @return array<string, mixed>|null
     *
     * @since  3.0.0
     */
    private static function group(object $item, array $settings, string $address): ?array
    {
        $prices = self::prices(
            item: $item,
            ids: array_values(array_map(static fn (object $combination): int => (int) $combination->id, (array) $item->combinations)),
            settings: $settings,
        );

        if ($prices === []) {
            return null;
        }

        // The displayed variant's values stand on the item where it sets them; the product's own are kept beside.
        $own = (array) ($item->_pristineOverlayBase ?? []);
        $name = trim((string) ($own['name'] ?? $item->name ?? ''));
        $pictures = self::pictures(MediaHelper::getMediaData(origin: 'item', itemIDs: (int) $item->id));

        return self::stated([
            '@type' => 'ProductGroup',
            'name' => $name,
            'image' => $pictures,
            'description' => self::description(short: (string) ($own['short_desc'] ?? ''), full: (string) ($own['full_desc'] ?? '')),
            'url' => $address,
            'productGroupID' => self::code((string) ($own['sku'] ?? '')) ?: (string) (int) $item->id,
            'brand' => self::brand($item),
            'hasVariant' => self::variants(item: $item, prices: $prices, address: $address, name: $name, picture: \array_slice($pictures, 0, 1)),
        ]);
    }

    /**
     * The published variants that have a price, in the shop's order. A variant is named by its own name, else by the
     * product's and the values it stands for; its pictures are its own, else the product's first; its description, its
     * SKU and its barcode are stated only when they are its own.
     *
     * @param object $item The product.
     * @param array<int, StatedPrice> $prices The price of each variant that has one, by its id.
     * @param string $address The product's canonical address.
     * @param string $name The product's own name.
     * @param list<string> $picture The product's first picture, or none.
     *
     * @return list<array<string, mixed>>
     *
     * @since  3.0.0
     */
    private static function variants(object $item, array $prices, string $address, string $name, array $picture): array
    {
        $ids = array_keys($prices);
        $texts = VariantHelper::ownTexts($ids);
        $galleries = MediaHelper::getMediaData(origin: 'combination', itemIDs: $ids);
        $values = [];

        foreach ((array) ($item->fields ?? []) as $field) {
            foreach ((array) ($field->values ?? []) as $value) {
                $values[(int) $value->id] = [(int) $field->id, trim((string) ($value->display_name ?? ''))];
            }
        }

        $variants = [];

        foreach ((array) $item->combinations as $combination) {
            $id = (int) $combination->id;

            if (!isset($prices[$id])) {
                continue;
            }

            $selection = [];
            $chosen = [];

            foreach ((array) ($combination->value_ids ?? []) as $valueId) {
                if (isset($values[(int) $valueId])) {
                    [$fieldId, $label] = $values[(int) $valueId];
                    $selection[$fieldId] = (int) $valueId;
                    $chosen[] = $label;
                }
            }

            $uri = new Uri($address);
            $uri->setVar('sel', $selection);

            $variants[] = self::stated([
                '@type' => 'Product',
                'name' => trim($texts[$id]['name'] ?? '') ?: implode(' - ', array_filter([$name, implode(', ', array_filter($chosen))])),
                'image' => self::pictures((array) ($galleries[$id] ?? [])) ?: $picture,
                'description' => self::description(short: $texts[$id]['short_desc'] ?? '', full: $texts[$id]['full_desc'] ?? ''),
                'sku' => self::code((string) ($combination->sku ?? '')),
                'mpn' => trim((string) ($combination->mpn ?? '')),
                ...Gtin::property($combination->gtin ?? null),
                'offers' => self::offer(
                    price: $prices[$id],
                    status: VariantHelper::stockStatusOf(item: $item, combinationId: $id),
                    address: strtr($uri->toString(), ['[' => '%5B', ']' => '%5D']),
                ),
            ]);
        }

        return $variants;
    }

    /**
     * The price the page shows for each variant that has one, by its id, and no work at all where the page shows no
     * price. The displayed variant's is the page's own; the others are priced together, at the
     * quantity the page opens with and for the same visitor.
     *
     * @param object $item The product.
     * @param int[] $ids The variants.
     * @param array<string, mixed> $settings The visitor's price settings.
     *
     * @return array<int, StatedPrice>
     *
     * @since  3.0.0
     */
    private static function prices(object $item, array $ids, array $settings): array
    {
        if (!($item->sellsOnline ?? true) || !StatedPrice::isShown($settings)) {
            return [];
        }

        $displayed = (int) ($item->variant->activeCombination->id ?? 0);
        $others = array_values(array_diff($ids, [$displayed]));
        $results = $others === [] ? [] : (new PriceCalculator())->calculateUnits(
            units: [(int) $item->id => $others],
            quantities: (int) ($item->pricedQuantity ?? 1),
            context: PriceContext::fromSession(),
        )[(int) $item->id] ?? [];

        if ($displayed > 0 && ($item->price ?? null) instanceof PriceResult) {
            $results[$displayed] = $item->price;
        }

        return array_filter(array_map(static fn (PriceResult $result): ?StatedPrice => StatedPrice::of(price: $result, settings: $settings), $results));
    }

    /**
     * An offer. A price before the discounts is stated only where the page prints one beside the final price.
     *
     * @param StatedPrice $price The price the page shows.
     * @param string|null $status The stock status the page shows, null for none.
     * @param string $address The address the offer is on.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private static function offer(StatedPrice $price, ?string $status, string $address): array
    {
        return self::stated([
            '@type' => 'Offer',
            'url' => $address,
            'price' => $price->amount,
            'priceCurrency' => $price->currency,
            'priceSpecification' => $price->before === null ? null : [
                '@type' => 'UnitPriceSpecification',
                'priceType' => 'https://schema.org/StrikethroughPrice',
                'price' => $price->before,
                'priceCurrency' => $price->currency,
            ],
            'availability' => self::AVAILABILITY[$status ?? ''] ?? null,
        ]);
    }

    /**
     * The product's brand: its manufacturer, the first one of the page when it has several, as one brand is taken.
     *
     * @param object $item The product.
     *
     * @return array<string, string>|null
     *
     * @since  3.0.0
     */
    private static function brand(object $item): ?array
    {
        foreach ((array) ($item->manufacturers ?? []) as $manufacturer) {
            $name = trim((string) ($manufacturer['name'] ?? ''));

            if ($name !== '') {
                return ['@type' => 'Brand', 'name' => $name];
            }
        }

        return null;
    }

    /**
     * A description as plain text: the short one, which the page shows under the title, else the full one.
     *
     * @param string $short The short description as written.
     * @param string $full The full description as written.
     *
     * @since  3.0.0
     */
    private static function description(string $short, string $full): string
    {
        $text = AlfaHelper::metaDescription(text: $short) ?: AlfaHelper::metaDescription(text: $full);

        // Cut at a word, never inside one.
        return mb_strlen($text) <= self::DESCRIPTION_LENGTH
            ? $text
            : rtrim((string) preg_replace('/\S*$/u', '', mb_substr($text, 0, self::DESCRIPTION_LENGTH + 1)));
    }

    /**
     * A SKU as it may be stated: the search engines take none that holds a space.
     *
     * @param string $sku The SKU.
     *
     * @since  3.0.0
     */
    private static function code(string $sku): string
    {
        $sku = trim($sku);

        return preg_match('/\s/u', $sku) === 1 ? '' : $sku;
    }

    /**
     * Only what there is to say: a property with nothing in it is left out.
     *
     * @param array<string, mixed> $properties The properties.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private static function stated(array $properties): array
    {
        return array_filter($properties, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
    }
}

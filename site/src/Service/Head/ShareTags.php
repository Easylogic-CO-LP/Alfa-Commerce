<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Head;

\defined('_JEXEC') or die;

/**
 * The Open Graph tags of a product's page or of a list of products (ogp.me): what a service that shows a shared link reads of
 * it. The price is the one the page shows ({@see StatedPrice}), in the product:price tags those services document; none
 * where the page shows none. Several tags that only mean something together (a picture and its size, a price and
 * its currency) go out together or not at all.
 *
 * @since  3.0.0
 */
final class ShareTags
{
    /**
     * The tags, in groups: each group's properties with their content, the first the one the others belong to.
     *
     * @param string $type product for a product's page, website for a list's.
     * @param string $title The page's title, without the site's name.
     * @param string $description The page's description.
     * @param string $address The page's canonical address, absolute.
     * @param string $siteName The site's name.
     * @param iterable<mixed> $medias The page's pictures, the first one is shared (MediaHelper::getMediaData()).
     * @param StatedPrice|null $price The price the page shows, null for none.
     *
     * @return list<array<string, string>>
     *
     * @since  3.0.0
     */
    public static function of(string $type, string $title, string $description, string $address, string $siteName, iterable $medias = [], ?StatedPrice $price = null): array
    {
        $groups = [
            ['og:type' => $type],
            ['og:title' => $title],
            ['og:description' => $description],
            ['og:url' => $address],
            ['og:site_name' => $siteName],
            self::picture($medias),
            $price === null ? [] : ['product:price:amount' => $price->amount, 'product:price:currency' => $price->currency],
        ];

        return array_values(array_filter($groups, static fn (array $group): bool => trim((string) reset($group)) !== ''));
    }

    /**
     * The first picture of the page and its size, read from its file; a picture of another site, or a file that states
     * no size (a drawing), goes out without one.
     *
     * @param iterable<mixed> $medias The media rows.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    private static function picture(iterable $medias): array
    {
        foreach ($medias as $media) {
            $address = ProductData::pictures([$media])[0] ?? '';

            if ($address === '') {
                continue;
            }

            $file = ($media->type ?? '') === 'url' ? '' : JPATH_ROOT . '/' . strtok((string) ($media->path ?? ''), '?#');
            $size = $file !== '' && is_file($file) ? @getimagesize($file) : false;

            return ['og:image' => $address] + (!empty($size[0]) && !empty($size[1])
                ? ['og:image:width' => (string) $size[0], 'og:image:height' => (string) $size[1]]
                : []);
        }

        return [];
    }
}

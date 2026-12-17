<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Head;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Closure;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Log\Log;
use Joomla\Event\Priority;
use Throwable;

/**
 * What a product's page, a category's and the shop's list of every product say of themselves in their head, beside
 * Joomla's title, description and the canonical address: the data search engines read ({@see ProductData},
 * {@see BreadcrumbData}; the Option structured_data) and the tags a service that shows a shared link reads
 * ({@see ShareTags}; the Option share_tags).
 *
 * NOTHING TWICE. It is written once the whole page is drawn (onAfterRender, after every other listener), because only
 * then is it known what the page holds already: a share tag the template or an extension wrote stays as it is and
 * Alfa's is not written, and the breadcrumb trail is written only on a page that holds none (Joomla's Breadcrumbs
 * module prints its own, in the page's head or, in an older template's layout, beside the links). Joomla's
 * System - Schema.org plugin writes nothing on Alfa's pages: it writes only for a component that declares itself to it.
 *
 * A page that cannot be described is shown without the description: the failure is logged, never shown.
 *
 * @since  3.0.0
 */
final class PageHead
{
    /**
     * How the data is written, as Joomla writes its own: no text of the shop can close the script element or be read
     * as anything but text. A byte that is no letter of any alphabet is replaced, never a failure.
     *
     * @since  3.0.0
     */
    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    /**
     * The one listener of the request, so a page described twice is written once.
     *
     * @since  3.0.0
     */
    private static ?Closure $writer = null;

    /**
     * Describe a product's page.
     *
     * @param CMSApplication $app The application.
     * @param object $item The product as its page's model reads it, its texts as written (before the content plugins).
     * @param array<string, mixed> $settings The visitor's price settings (PriceSettings::get()).
     * @param string $title The page's title, without the site's name.
     * @param string $description The page's description.
     * @param string $address The page's canonical address, absolute.
     *
     * @since  3.0.0
     */
    public static function ofProduct(CMSApplication $app, object $item, array $settings, string $title, string $description, string $address): void
    {
        self::describe(
            app: $app,
            data: static fn (): ?array => ProductData::of(item: $item, settings: $settings, address: $address),
            tags: static fn (): array => ShareTags::of(
                type: 'product',
                title: $title,
                description: $description,
                address: $address,
                siteName: (string) $app->get('sitename'),
                medias: (array) ($item->medias ?? []),
                price: StatedPrice::of(price: $item->price ?? null, settings: $settings),
            ),
        );
    }

    /**
     * Describe a page that lists products: a category's, or the shop's list of every product.
     *
     * @param CMSApplication $app The application.
     * @param array $medias The category's pictures, none for a list of every product.
     * @param string $title The page's title, without the site's name.
     * @param string $description The page's description.
     * @param string $address The page's canonical address, absolute.
     *
     * @since  3.0.0
     */
    public static function ofList(CMSApplication $app, array $medias, string $title, string $description, string $address): void
    {
        self::describe(
            app: $app,
            data: null,
            tags: static fn (): array => ShareTags::of(
                type: 'website',
                title: $title,
                description: $description,
                address: $address,
                siteName: (string) $app->get('sitename'),
                medias: $medias,
            ),
        );
    }

    /**
     * A drawn page with what it does not say yet added at the end of its head.
     *
     * @param string $page The page, whole.
     * @param list<array<string, mixed>> $data The data to write, each a script of its own.
     * @param list<array<string, string>> $tags The share tags in their groups: a group one of whose tags the page
     *                                          holds is left out.
     * @param array<string, mixed>|null $breadcrumbs The breadcrumb trail, for a page that holds none.
     *
     * @return string The page; as it was when it has no head.
     *
     * @since  3.0.0
     */
    public static function write(string $page, array $data, array $tags, ?array $breadcrumbs): string
    {
        $end = stripos($page, '</head>');

        if ($end === false) {
            return $page;
        }

        $head = (string) preg_replace('/<!--.*?-->/s', '', substr($page, 0, $end));
        $lines = [];

        foreach ($tags as $group) {
            $held = array_filter(array_keys($group), static fn (string $property): bool => preg_match(
                '/<meta\b[^>]*\b(?:property|name)\s*=\s*(["\']?)' . preg_quote($property, '/') . '\1[\s\/>]/i',
                $head,
            ) === 1);

            foreach ($held === [] ? $group : [] as $property => $content) {
                $lines[] = '<meta property="' . $property . '" content="' . htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
            }
        }

        if ($breadcrumbs !== null && preg_match('/["\/]BreadcrumbList\b/', $page) !== 1) {
            $data[] = $breadcrumbs;
        }

        foreach ($data as $one) {
            $lines[] = '<script type="application/ld+json">' . json_encode($one, self::JSON) . '</script>';
        }

        return $lines === [] ? $page : substr($page, 0, $end) . "\t" . implode("\n\t", $lines) . "\n" . substr($page, $end);
    }

    /**
     * Take what the two Options ask for and write it once the page is drawn.
     *
     * @param CMSApplication $app The application.
     * @param (Closure(): (array<string, mixed>|null))|null $data Makes the page's own data, or null for a product with
     *                                                            no price; null for a page with none but its
     *                                                            breadcrumb trail.
     * @param Closure(): list<array<string, string>> $tags Makes the page's share tags.
     *
     * @since  3.0.0
     */
    private static function describe(CMSApplication $app, ?Closure $data, Closure $tags): void
    {
        $options = ComponentHelper::getParams('com_alfa');
        $forSearch = (int) $options->get('structured_data', 1) === 1;
        $forSharing = (int) $options->get('share_tags', 1) === 1;

        if (!$forSearch && !$forSharing) {
            return;
        }

        try {
            // Made now, while the texts are as written and the product as the page reads it.
            $made = $forSearch && $data !== null ? array_filter([$data()]) : [];
            $share = $forSharing ? $tags() : [];
            $plugins = AlfaPluginHelper::get();

            if (self::$writer !== null) {
                $plugins->forget('onAfterRender', self::$writer);
            }

            self::$writer = static function () use ($app, $made, $share, $forSearch): void {
                try {
                    $app->setBody(self::write(
                        page: (string) $app->getBody(),
                        data: $made,
                        tags: $share,
                        breadcrumbs: $forSearch ? BreadcrumbData::of($app) : null,
                    ));
                } catch (Throwable $e) {
                    self::failed($e);
                }
            };
            $plugins->listen('onAfterRender', self::$writer, Priority::MIN);
        } catch (Throwable $e) {
            self::failed($e);
        }
    }

    /**
     * Say in the log that a page goes out without its description.
     *
     * @param Throwable $e Why.
     *
     * @since  3.0.0
     */
    private static function failed(Throwable $e): void
    {
        Log::add('The page is shown without its data for search engines and shared links: ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Head;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/**
 * The page's breadcrumb trail as schema.org data, for a page where nothing prints it: Joomla's Breadcrumbs module
 * prints its own, from the same trail (the application's pathway), so {@see PageHead} asks for this one only on a page
 * that holds none.
 *
 * @since  2.3.0
 */
final class BreadcrumbData
{
    /**
     * The trail: the home page, then the pathway the page's view made (a product's categories and its name, a
     * category's path), as the module lists them. A part with no address is left out but the last one, the page itself,
     * which a search engine takes without one.
     *
     * @param CMSApplication $app The application.
     *
     * @return array<string, mixed>|null Null for a trail of fewer than two parts, which says nothing.
     *
     * @since  2.3.0
     */
    public static function of(CMSApplication $app): ?array
    {
        $menu = $app->getMenu();
        $home = Multilanguage::isEnabled() ? $menu->getDefault($app->getLanguage()->getTag()) : $menu->getDefault();
        $trail = array_values($app->getPathway()->getPathway());
        $parts = [];

        if (\is_object($home)) {
            $parts[] = ['name' => (string) $home->title, 'item' => self::address($home->link . '&Itemid=' . $home->id)];
        }

        foreach ($trail as $place => $crumb) {
            $name = trim((string) ($crumb->name ?? ''));
            $link = trim((string) ($crumb->link ?? ''));

            if ($name !== '' && ($link !== '' || $place === array_key_last($trail))) {
                $parts[] = ['name' => $name] + ($link !== '' ? ['item' => self::address($link)] : []);
            }
        }

        return \count($parts) < 2 ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(
                static fn (array $part, int $place): array => ['@type' => 'ListItem', 'position' => $place + 1] + $part,
                $parts,
                array_keys($parts),
            ),
        ];
    }

    /**
     * A part's address, whole: the pathway holds some routed already (/shop/mugs) and some not (index.php?Itemid=5).
     *
     * @param string $link The part's link.
     *
     * @since  2.3.0
     */
    private static function address(string $link): string
    {
        $address = (string) Route::_(htmlspecialchars_decode($link, ENT_COMPAT), false, Route::TLS_IGNORE, true);

        return str_starts_with($address, '/') && !str_starts_with($address, '//')
            ? Uri::getInstance()->toString(['scheme', 'host', 'port']) . $address
            : $address;
    }
}

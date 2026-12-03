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
use Alfa\Component\Alfa\Administrator\Service\Catalog\CategoryAncestry;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Helper\PageParams;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;

/**
 * The categories a text shows as cards or as a path ({acategory 31}, {acategory 31,32,33},
 * {acategory 30 show=children}, {acategory 31 show=path}): for each, its name in the page's language, the link to its
 * page, the categories above it, and when the text asks, its picture and its number of products.
 *
 * A category is shown when its page would open: it and every category above it published and allowed to the visitor
 * ({@see CategoryAncestry::shown()}). Bounded by kind, whatever the number of variables: the categories, their paths and
 * the categories inside them come from the request's one read of the category tree and its one read of what the
 * visitor may see; the pictures from one read ({@see MediaHelper::getMediaData()}); the numbers from the count tree
 * the shop's navigation counts with ({@see CategoryHelper::getProductCounts()}). A category's link is made once in the
 * request. The caller bounds how many it names.
 *
 * @since  2.3.0
 */
final class CategoryCards
{
    /**
     * The links made in this request, by category id (not escaped).
     *
     * @var array<int, string>
     *
     * @since  2.3.0
     */
    private static array $links = [];

    /**
     * The categories shown inside each of these, in the tree's order (the order of the Categories list).
     *
     * @param list<int> $parentIds The parents.
     *
     * @return array<int, list<int>> By parent id; a parent with none shown inside it, or not shown itself, is absent.
     *
     * @since  2.3.0
     */
    public static function children(array $parentIds): array
    {
        return $parentIds === [] ? [] : CategoryAncestry::shownChildren(parentIds: $parentIds);
    }

    /**
     * The cards of these categories, those the visitor is shown.
     *
     * The number of products is the one the shop's navigation shows the visitor, counted as a category's page lists
     * them: with its subcategories' products when the shop includes them (include_subcategories), else its own. The
     * picture is the first of the category's pictures, its thumbnail; a category without one has none.
     *
     * @param list<int> $categoryIds The categories.
     * @param bool $pictures Whether their pictures are read.
     * @param bool $counts Whether their numbers of products are read.
     *
     * @return array<int, array{name: string, link: string, path: list<array{id: int, name: string}>, image: string, count: int|null}>
     *         By category id, in the order asked; image '' without a picture or when not read, count null when not read.
     *
     * @since  2.3.0
     */
    public static function of(array $categoryIds, bool $pictures, bool $counts): array
    {
        $shown = $categoryIds === [] ? [] : CategoryAncestry::shown(categoryIds: $categoryIds);

        if ($shown === []) {
            return [];
        }

        $ids = array_keys($shown);
        $media = $pictures ? MediaHelper::getMediaData(origin: 'category', itemIDs: $ids) : [];
        $numbers = $counts
            ? CategoryHelper::getProductCounts(categoryIds: $ids, subcategories: (bool) PageParams::of(Factory::getApplication())->get('include_subcategories', 1))
            : [];
        $cards = [];

        foreach ($shown as $categoryId => $category) {
            $picture = $media[$categoryId][0] ?? null;

            $cards[$categoryId] = [
                'name' => trim($category['name']),
                'link' => self::link(categoryId: $categoryId),
                'path' => $category['path'],
                'image' => \is_object($picture) ? trim((string) ($picture->thumbnail_url ?? '')) : '',
                'count' => $counts ? (int) ($numbers[$categoryId] ?? 0) : null,
            ];
        }

        return $cards;
    }

    /**
     * The address of a category's page (not escaped), made once in the request.
     *
     * @param int $categoryId The category.
     *
     * @since  2.3.0
     */
    public static function link(int $categoryId): string
    {
        return self::$links[$categoryId] ??= Route::_('index.php?option=com_alfa&view=items&category_id=' . $categoryId, false);
    }

    /**
     * Forget what this request read, the category tree's read included: for a run that changes the categories and
     * draws them again in the same request.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$links = [];
        CategoryAncestry::forget();
    }
}

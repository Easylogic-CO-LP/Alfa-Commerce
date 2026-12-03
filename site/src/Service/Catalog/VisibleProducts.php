<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogAccessPolicy;
use Alfa\Component\Alfa\Site\Service\Pricing\ActiveDateCondition;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Which products a text may show the visitor values of: those the visitor may open, as the product page decides it
 * (published, inside its publish window by the shared clock, allowed by {@see CatalogAccessPolicy}). Read in one
 * statement for the products not asked yet in the request; the caller bounds how many it asks at once.
 *
 * @since  2.3.0
 */
final class VisibleProducts
{
    /**
     * The answers of this request, by product id.
     *
     * @var array<int, bool>
     *
     * @since  2.3.0
     */
    private static array $visible = [];

    /**
     * Whether the visitor may open each of these products.
     *
     * @param list<int> $itemIds The products.
     *
     * @return array<int, bool> Each product asked, by id.
     *
     * @since  2.3.0
     */
    public static function of(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));
        $pending = array_values(array_filter($itemIds, static fn (int $id): bool => !isset(self::$visible[$id])));

        if ($pending !== []) {
            /** @var DatabaseInterface $db */
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $query = self::published(db: $db, itemIds: $pending);

            (new CatalogAccessPolicy())->applyToItems(query: $query, alias: 'a');

            foreach ($pending as $itemId) {
                self::$visible[$itemId] = false;
            }

            foreach ($db->setQuery($query)->loadColumn() ?: [] as $itemId) {
                self::$visible[(int) $itemId] = true;
            }
        }

        return array_intersect_key(self::$visible, array_flip($itemIds));
    }

    /**
     * Which of these products are out for every visitor: published and inside its publish window by the shared clock,
     * whoever the visitor is. A product that is not prints nothing in any text (a draft the back office previews
     * included); one that is prints for the visitors its access allows ({@see self::of()}). An extension that names a product
     * tells its user so with this answer.
     *
     * @param list<int> $itemIds The products.
     *
     * @return array<int, bool> Each product asked, by id.
     *
     * @since  2.3.0
     */
    public static function out(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($itemIds === []) {
            return [];
        }

        /** @var DatabaseInterface $db */
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $out = array_fill_keys($itemIds, false);

        foreach ($db->setQuery(self::published(db: $db, itemIds: $itemIds))->loadColumn() ?: [] as $itemId) {
            $out[(int) $itemId] = true;
        }

        return $out;
    }

    /**
     * The read of these products that are published and inside their publish window by the shared clock, as the product
     * page decides it for a visitor; the visitor's access is the caller's to add.
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $itemIds The products.
     *
     * @since  2.3.0
     */
    private static function published(DatabaseInterface $db, array $itemIds): QueryInterface
    {
        $now = $db->quote(ActiveDateCondition::now());

        return $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName('#__alfa_items', 'a'))
            ->whereIn($db->quoteName('a.id'), $itemIds)
            ->where($db->quoteName('a.state') . ' = 1')
            ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= ' . $now . ')')
            ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= ' . $now . ')');
    }

    /**
     * Forget what this request answered: after a product changed in the same request, and between the runs of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$visible = [];
    }
}

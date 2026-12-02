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
            $now = $db->quote(ActiveDateCondition::now());
            $query = $db->getQuery(true)
                ->select($db->quoteName('a.id'))
                ->from($db->quoteName('#__alfa_items', 'a'))
                ->whereIn($db->quoteName('a.id'), $pending)
                ->where($db->quoteName('a.state') . ' = 1')
                ->where('(' . $db->quoteName('a.publish_up') . ' IS NULL OR ' . $db->quoteName('a.publish_up') . ' <= ' . $now . ')')
                ->where('(' . $db->quoteName('a.publish_down') . ' IS NULL OR ' . $db->quoteName('a.publish_down') . ' >= ' . $now . ')');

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
     * Forget what this request answered: after a product changed in the same request, and between the runs of a test.
     *
     * @since  2.3.0
     */
    public static function forget(): void
    {
        self::$visible = [];
    }
}

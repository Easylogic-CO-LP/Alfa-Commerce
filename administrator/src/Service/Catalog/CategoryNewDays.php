<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Joomla\Database\DatabaseInterface;

/**
 * The days a category gives its products to count as new for, and the column of each product that carries them.
 *
 * A category sets the days of its products (its new_days column: a number of days, 0 for none by days) or takes its
 * parent's (NULL), up the tree; a category at the top that sets none gives none, and its products take the shop's days
 * (Options > General > Products). A product in several categories takes the longest days any of them gives; a product
 * none of whose categories gives any takes the shop's. A product's own date (New until) and its New choice stand before
 * all of it (NewProducts).
 *
 * The days are kept on the product, its category_new_days column (NULL for the shop's), so the catalogue reads them with
 * the product's row and asks nothing more per product. The product's save writes them in its transaction; the catalogue
 * projections (CategoryNewDaysProjection, first of them, before the price index reads them) write them for every other
 * change that moves them: a category's days, its place in the tree, a category deleted, the categories a batch gives
 * the products. A category's save or move asks the projections for the products it reaches ({@see self::reached()}),
 * now or through the catalogue job by the work policy, as any category change.
 *
 * @since  2.3.0
 */
final class CategoryNewDays
{
    /**
     * The category's column of the days it gives its products: a number of days, 0 for none by days; NULL as its
     * parent.
     *
     * @since  2.3.0
     */
    public const COLUMN = 'new_days';

    /**
     * The most days a category gives: a hundred years, past which a date the database adds them to would leave its
     * calendar.
     *
     * @since  2.3.0
     */
    public const MAX_DAYS = 36500;

    /**
     * Product ids one statement names.
     *
     * @since  2.3.0
     */
    private const CHUNK = 1000;

    /**
     * A category's days as stored from what a write sent: NULL for an empty value (as its parent), else the whole
     * number of days, from 0 to {@see self::MAX_DAYS}. A value that is not one is refused before ({@see self::valid()}).
     *
     * @param mixed $value The days, as posted or stored.
     *
     * @since  2.3.0
     */
    public static function stored(mixed $value): ?int
    {
        if ($value === null || !\is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        return min(self::MAX_DAYS, max(0, (int) $value));
    }

    /**
     * Whether a write's value can be a category's days: empty (as its parent) or a whole number of days, from 0 to
     * {@see self::MAX_DAYS}.
     *
     * @param mixed $value The days, as posted.
     *
     * @since  2.3.0
     */
    public static function valid(mixed $value): bool
    {
        if ($value === null || (\is_string($value) && trim($value) === '')) {
            return true;
        }

        $days = \is_int($value) ? $value : (\is_string($value) && preg_match('/^\s*\d{1,9}\s*$/', $value) === 1 ? (int) $value : -1);

        return $days >= 0 && $days <= self::MAX_DAYS;
    }

    /**
     * The days each category gives its products, its own or its nearest parent's that sets them: category id => days.
     * A category that gives none (neither it nor a parent sets any) is left out; a chain that loops or reaches a parent
     * that no longer exists stops there. One read of every category, while any sets days ({@see self::anySet()}).
     *
     * @param DatabaseInterface $db The database.
     *
     * @return array<int, int>
     *
     * @since  2.3.0
     */
    public static function effective(DatabaseInterface $db): array
    {
        // No category sets days (the shop's usual case): nothing to read.
        if (!self::anySet(db: $db)) {
            return [];
        }

        $parents = [];
        $own = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['id', 'parent_id', self::COLUMN])) . ' FROM ' . $db->quoteName('#__alfa_categories'),
        )->loadObjectList() ?: [] as $row) {
            $parents[(int) $row->id] = (int) $row->parent_id;

            if ($row->{self::COLUMN} !== null) {
                $own[(int) $row->id] = max(0, (int) $row->{self::COLUMN});
            }
        }

        if ($own === []) {
            return [];
        }

        $resolved = [];

        foreach (array_keys($parents) as $categoryId) {
            $walked = [];
            $node = $categoryId;
            $days = null;

            while ($node > 0 && isset($parents[$node]) && !isset($walked[$node])) {
                if (\array_key_exists($node, $resolved)) {
                    $days = $resolved[$node];

                    break;
                }

                $walked[$node] = true;

                if (isset($own[$node])) {
                    $days = $own[$node];

                    break;
                }

                $node = $parents[$node];
            }

            foreach (array_keys($walked) as $walkedId) {
                $resolved[$walkedId] = $days;
            }
        }

        return array_filter($resolved, static fn (?int $days): bool => $days !== null);
    }

    /**
     * The days the categories of some products give each of them: the longest any of its categories gives, or null
     * when none gives any (the shop's days). One read of the categories, one of the products' categories a chunk.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @return array<int, int|null> By product id, every product asked.
     *
     * @since  2.3.0
     */
    public static function forItems(DatabaseInterface $db, array $itemIds): array
    {
        $itemIds = self::positive(ids: $itemIds);
        $days = array_fill_keys($itemIds, null);
        $effective = $itemIds === [] ? [] : self::effective(db: $db);

        if ($effective === []) {
            return $days;
        }

        foreach (array_chunk($itemIds, self::CHUNK) as $chunk) {
            foreach ($db->setQuery(
                'SELECT ' . implode(', ', $db->quoteName(['item_id', 'category_id'])) . ' FROM ' . $db->quoteName('#__alfa_items_categories')
                . ' WHERE ' . $db->quoteName('item_id') . ' IN (' . implode(',', $chunk) . ')',
            )->loadObjectList() ?: [] as $row) {
                $given = $effective[(int) $row->category_id] ?? null;
                $held = $days[(int) $row->item_id] ?? null;

                if ($given !== null && ($held === null || $given > $held)) {
                    $days[(int) $row->item_id] = $given;
                }
            }
        }

        return $days;
    }

    /**
     * Write the days the categories give these products onto them (their category_new_days column), as their categories
     * stand now. Only a product whose value changes is written: a statement for each value, a chunk at a time.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $itemIds The products.
     *
     * @since  2.3.0
     */
    public static function write(DatabaseInterface $db, array $itemIds): void
    {
        $byValue = [];

        foreach (self::forItems(db: $db, itemIds: $itemIds) as $itemId => $days) {
            $byValue[$days === null ? 'NULL' : (string) $days][] = $itemId;
        }

        $column = $db->quoteName(NewProducts::CATEGORY_DAYS_COLUMN);

        foreach ($byValue as $value => $ids) {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $db->setQuery(
                    'UPDATE ' . $db->quoteName('#__alfa_items') . ' SET ' . $column . ' = ' . $value
                    . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $chunk) . ') AND NOT (' . $column . ' <=> ' . $value . ')',
                )->execute();
            }
        }
    }

    /**
     * Whether any category sets days of its own: while none does, no product takes days from its categories and a move
     * in the tree changes none.
     *
     * @param DatabaseInterface $db The database.
     *
     * @since  2.3.0
     */
    public static function anySet(DatabaseInterface $db): bool
    {
        return (int) $db->setQuery(
            'SELECT 1 FROM ' . $db->quoteName('#__alfa_categories') . ' WHERE ' . $db->quoteName(self::COLUMN) . ' IS NOT NULL',
            0,
            1,
        )->loadResult() === 1;
    }

    /**
     * The products a change of some categories' days or places in the tree reaches: those in the categories below
     * them, and those in the categories themselves when asked, as a condition on #__alfa_items (its column names bare)
     * for the work policy (ProjectionManager::syncWhere()). One read of the tree.
     *
     * @param DatabaseInterface $db The database.
     * @param int[] $categoryIds The categories changed.
     * @param bool $themselves Whether the products in the categories themselves are reached too (a move); a save
     *                         rebuilds those already.
     *
     * @return string|null The condition; null when it reaches no category.
     *
     * @since  2.3.0
     */
    public static function reached(DatabaseInterface $db, array $categoryIds, bool $themselves): ?string
    {
        $categoryIds = self::positive(ids: $categoryIds);

        if ($categoryIds === []) {
            return null;
        }

        $children = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['id', 'parent_id'])) . ' FROM ' . $db->quoteName('#__alfa_categories')
            . ' WHERE ' . $db->quoteName('parent_id') . ' > 0',
        )->loadObjectList() ?: [] as $row) {
            $children[(int) $row->parent_id][] = (int) $row->id;
        }

        $reached = $themselves ? array_fill_keys($categoryIds, true) : [];
        $queue = $categoryIds;
        $walked = array_fill_keys($categoryIds, true);

        while ($queue !== []) {
            foreach ($children[array_shift($queue)] ?? [] as $childId) {
                if (!isset($walked[$childId])) {
                    $walked[$childId] = true;
                    $reached[$childId] = true;
                    $queue[] = $childId;
                }
            }
        }

        if ($reached === []) {
            return null;
        }

        return $db->quoteName('id') . ' IN (SELECT ' . $db->quoteName('item_id') . ' FROM ' . $db->quoteName('#__alfa_items_categories')
            . ' WHERE ' . $db->quoteName('category_id') . ' IN (' . implode(',', array_keys($reached)) . '))';
    }

    /**
     * Positive whole ids, each once.
     *
     * @param array $ids The ids.
     *
     * @return int[]
     *
     * @since  2.3.0
     */
    private static function positive(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Joomla\Database\DatabaseInterface;

/**
 * Who sees each record of a page of the Products or the Categories list, in names, for the small tag under its name
 * (layout audience.tag): the lists the catalogue's rule holds on it ({@see CatalogAccessPolicy::audiences()}), the user
 * groups by title, the customers by name, and the main category a list comes from by its name. Read for the whole page
 * at once: the lists in one query, then at most one query for the groups, one for the customers and one for the
 * categories, however many rows the page has.
 *
 *   product 149763, its own user groups Super Users        -> groups: own, [Super Users]
 *   a product with no lists of its own, its main category
 *   Clothes for the group Wholesale                         -> groups: category, [Wholesale], category Clothes
 *   a product for everyone                                  -> no entry
 *
 * @since  3.0.0
 */
final class AudienceTags
{
    /**
     * The names of whom each record's lists hold, for the records that not everyone sees.
     *
     * @param DatabaseInterface $db The database.
     * @param string $record {@see CatalogAccessPolicy::RECORD_ITEM} or {@see CatalogAccessPolicy::RECORD_CATEGORY}.
     * @param int[] $ids The page's records.
     * @param (callable(list<int>): array<int, string>)|null $categoryNames The categories' names by id, in the
     *                                                                      language the list shows its names in; null reads them so.
     *
     * @return array<int, array{users: array{from: string, names: list<string>}, groups: array{from: string, names: list<string>}, category: string}>
     *                                                                                                                                                By record, only the records some list holds on; from is own or category (none for a dimension nobody is
     *                                                                                                                                                named on), the names in name order, a row without a name by its number (#41); category is the main
     *                                                                                                                                                category's name when a list comes from it.
     *
     * @since  3.0.0
     */
    public static function read(DatabaseInterface $db, string $record, array $ids, ?callable $categoryNames = null): array
    {
        $restricted = array_filter(
            CatalogAccessPolicy::audiences(db: $db, record: $record, ids: $ids),
            static fn (array $audience): bool => $audience['users']['from'] !== 'none' || $audience['groups']['from'] !== 'none',
        );

        if ($restricted === []) {
            return [];
        }

        $wanted = ['users' => [], 'groups' => [], 'categories' => []];

        foreach ($restricted as $audience) {
            array_push($wanted['users'], ...$audience['users']['ids']);
            array_push($wanted['groups'], ...$audience['groups']['ids']);

            if ($audience['category'] > 0) {
                $wanted['categories'][] = $audience['category'];
            }
        }

        $users = self::names(db: $db, table: '#__users', column: 'name', ids: $wanted['users']);
        $groups = self::names(db: $db, table: '#__usergroups', column: 'title', ids: $wanted['groups']);
        $categoryIds = array_values(array_unique($wanted['categories']));
        $categories = $categoryIds === [] ? [] : ($categoryNames ?? static fn (array $ids): array => self::categoryNames(db: $db, ids: $ids))($categoryIds);
        $tags = [];

        foreach ($restricted as $id => $audience) {
            $named = static function (array $list, array $names): array {
                $out = array_map(static fn (int $principal): string => ($names[$principal] ?? '') !== '' ? $names[$principal] : '#' . $principal, $list['ids']);
                sort($out, SORT_NATURAL | SORT_FLAG_CASE);

                return ['from' => $list['from'], 'names' => $out];
            };
            $category = $audience['category'];

            $tags[$id] = [
                'users' => $named($audience['users'], $users),
                'groups' => $named($audience['groups'], $groups),
                'category' => $category > 0 ? (($categories[$category] ?? '') !== '' ? $categories[$category] : '#' . $category) : '',
            ];
        }

        return $tags;
    }

    /**
     * The categories' names in the language the administrator's lists show names in (the Categories column's).
     *
     * @param DatabaseInterface $db The database.
     * @param list<int> $ids The categories.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    private static function categoryNames(DatabaseInterface $db, array $ids): array
    {
        $names = [];

        foreach (MultilingualHelper::getRecordsByIds(
            db:                $db,
            ids:               $ids,
            table:             '#__alfa_categories',
            langTableBase:     '#__alfa_categories',
            langPrimaryColumn: 'id_category',
        ) as $id => $row) {
            $names[(int) $id] = trim((string) ($row['name'] ?? ''));
        }

        return $names;
    }

    /**
     * One table's rows named: id => name, one query.
     *
     * @param DatabaseInterface $db The database.
     * @param string $table The table (#__users, #__usergroups).
     * @param string $column The name's column.
     * @param int[] $ids The rows.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    private static function names(DatabaseInterface $db, string $table, string $column, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach ((array) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', $column], ['id', 'name']))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName('id'), $ids),
        )->loadObjectList() as $row) {
            $names[(int) $row->id] = trim((string) $row->name);
        }

        return $names;
    }
}

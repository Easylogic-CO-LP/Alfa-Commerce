<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

\defined('_JEXEC') or die;

/**
 * One column of each row a query reads, keyed by another column of the row: the one way core and every extension read
 * such a map.
 *
 * Joomla's loadAssocList($key, $column) answers the whole row in place of a NULL value ($row[$column] ?? $row): read
 * as a number the row is 1, read as text it is "Array" with a warning, and a check on it finds a value where there is
 * none. Here a NULL is NULL, and every other value is what loadAssocList() gives: as there, a later row of the same key
 * replaces an earlier one, and the map keeps the order the rows come in.
 *
 * @since  2.3.0
 */
final class KeyedColumn
{
    /**
     * Run a query and answer one column of each row by another.
     *
     * @param DatabaseInterface $db The database.
     * @param QueryInterface|string $query The query.
     * @param string $key The column (or alias) whose value keys the map.
     * @param string $column The column (or alias) whose value is read; NULL is read as NULL.
     *
     * @return array<int|string, mixed> By the key's value, as loadAssocList() keys it.
     *
     * @since  2.3.0
     */
    public static function read(DatabaseInterface $db, QueryInterface|string $query, string $key, string $column): array
    {
        $map = [];

        foreach ($db->setQuery($query)->loadAssocList() ?: [] as $row) {
            // A NULL key is the empty key, as loadAssocList() files it (PHP's own reading of a null offset).
            $map[$row[$key] ?? ''] = $row[$column];
        }

        return $map;
    }
}

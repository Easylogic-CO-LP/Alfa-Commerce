<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Generator;
use Joomla\Database\DatabaseInterface;

/**
 * The products' ids in ranges, for one statement a range over the products a condition names (a rebuild owed, the
 * words owed): no statement scans or locks the whole catalogue. Each range starts at the first id there is from the
 * end of the range before it, so ids far apart (products deleted, ids an import gave far above the others) cost no
 * statement for the span between them: the statements follow the products, never the distance between their ids.
 *
 * @since  2.3.0
 */
final class ItemIdRanges
{
    /**
     * The first id of each range, in order: the first id there is, then the first id there is from the end of the range
     * before it. A range is its first id and the size - 1 ids after it; the caller's statement covers that span, and
     * no product is in two ranges.
     *
     * @param DatabaseInterface $db   The connection the caller's statements run on.
     * @param int               $size The ids a range spans, at least 1.
     *
     * @return Generator<int, int> The ranges' first ids.
     *
     * @since  2.3.0
     */
    public static function starts(DatabaseInterface $db, int $size): Generator
    {
        $size = max(1, $size);
        $from = 0;

        while (($start = self::firstFrom(db: $db, from: $from)) > 0) {
            yield $start;
            $from = $start + $size;
        }
    }

    /**
     * The first id there is at or after an id, read on the key: 0 when there is none.
     *
     * @param DatabaseInterface $db   The connection.
     * @param int               $from The id to start from.
     *
     * @return int The id, or 0.
     *
     * @since  2.3.0
     */
    private static function firstFrom(DatabaseInterface $db, int $from): int
    {
        return (int) $db->setQuery(
            'SELECT COALESCE(MIN(' . $db->quoteName('id') . '), 0) FROM ' . $db->quoteName('#__alfa_items')
            . ' WHERE ' . $db->quoteName('id') . ' >= ' . $from,
        )->loadResult();
    }
}

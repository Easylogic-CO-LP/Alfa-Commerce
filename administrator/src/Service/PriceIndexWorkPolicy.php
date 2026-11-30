<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Whether the price work of a change runs in the request that made it or in the background: the one place of its
 * numbers.
 *
 * The work is the price index rows a change rewrites: the units of the products it reaches (each product, and each of
 * its published variants with prices of its own) times the contexts of the sets they are written in. A change estimates
 * it before it works, bounded: the products it reaches are read with a LIMIT of the products the budget leaves plus
 * one ({@see self::reach()}), and their units with a LIMIT of the units it leaves plus one ({@see self::fits()}), so a
 * large change reads no more than that to learn it is large. Within the budget the request works now, a chunk at a
 * time, and starts no chunk once its seconds are spent ({@see self::deadline()}); past the budget the products are
 * marked owed (#__alfa_items.projection_dirty_at) and the catalogue rebuild job works them. A reach past the budget is
 * marked by its own condition, no id read into PHP. A rule over at least half the catalogue is written as generations
 * of every context, each switched whole: prepared now only when the whole catalogue fits the budget, otherwise by their
 * preparation jobs.
 *
 * A customer's contexts are not counted: they hold rows only for the products the customer's own rules touch. The
 * seconds are the safety for them, and for a server slower than the one measured.
 *
 * @since  2.3.0
 */
final class PriceIndexWorkPolicy
{
    /**
     * The index rows a request writes at most: about 0.8 s at the 0.41 ms a row measured on the demo (1,000 products in
     * 2 contexts written in 829 ms).
     *
     * @since  2.3.0
     */
    public const INLINE_ROWS = 2000;

    /**
     * The seconds a request starts chunks of price work for: the chunk under way finishes, the rest is owed to the
     * background work.
     *
     * @since  2.3.0
     */
    public const INLINE_SECONDS = 1.0;

    /**
     * @param int $rows The index rows a request writes at most.
     * @param float $seconds The seconds a request starts chunks for.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly int $rows = self::INLINE_ROWS, public readonly float $seconds = self::INLINE_SECONDS)
    {
    }

    /**
     * The contexts a change's rows are written in: every context of a set not retired (live, being prepared, or
     * complete and waiting for its switch); at least one.
     *
     * @since  2.3.0
     */
    public function contexts(): int
    {
        $db = self::db();

        return max(1, (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName(PriceIndexSyncService::CONTEXTS_TABLE)
            . ' WHERE ' . $db->quoteName('user_id') . ' = 0 AND ' . $db->quoteName('retired_at') . ' IS NULL',
        )->loadResult());
    }

    /**
     * The units a request may write in every context: the rows over the contexts; at least one.
     *
     * @param int $contexts The contexts.
     *
     * @since  2.3.0
     */
    public function units(int $contexts): int
    {
        return max(1, intdiv($this->rows, max(1, $contexts)));
    }

    /**
     * The products a condition on #__alfa_items names, read for the work: their ids when they are at most the units the
     * budget leaves (each product is one unit at least), else null, read no further than one more.
     *
     * @param string $condition An SQL condition on #__alfa_items (its column names bare), from core's own code only.
     * @param int|null $contexts The contexts; read when omitted.
     *
     * @return int[]|null
     *
     * @since  2.3.0
     */
    public function reach(string $condition, ?int $contexts = null): ?array
    {
        $db = self::db();
        $cap = $this->units($contexts ?? $this->contexts());
        $ids = array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_items') . ' WHERE ' . $condition . ' ORDER BY ' . $db->quoteName('id'),
            0,
            $cap + 1,
        )->loadColumn() ?: []);

        return \count($ids) > $cap ? null : $ids;
    }

    /**
     * Whether a request may work some products now: their units, counted no further than the budget plus one, times
     * the contexts are within the rows.
     *
     * @param int[] $itemIds The products.
     * @param int|null $contexts The contexts; read when omitted.
     *
     * @since  2.3.0
     */
    public function fits(array $itemIds, ?int $contexts = null): bool
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $itemId): bool => $itemId > 0)));

        if ($itemIds === []) {
            return true;
        }

        $units = $this->units($contexts ?? $this->contexts());

        return \count($itemIds) <= $units && PriceIndexSyncService::unitsUpTo(itemIds: $itemIds, limit: $units + 1) <= $units;
    }

    /**
     * Whether a rewrite of every published unit fits, as generations of some contexts prepared now.
     *
     * @param int $generations The generations.
     *
     * @since  2.3.0
     */
    public function fitsCatalogue(int $generations): bool
    {
        $units = $this->units($generations);

        return PriceIndexSyncService::unitsUpTo(itemIds: null, limit: $units + 1) <= $units;
    }

    /**
     * The moment, as microtime(true), after which a request starts no chunk of price work.
     *
     * @since  2.3.0
     */
    public function deadline(): float
    {
        return microtime(true) + $this->seconds;
    }

    /**
     * The database.
     *
     * @since  2.3.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }
}

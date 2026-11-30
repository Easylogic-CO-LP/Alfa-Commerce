<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Card;

\defined('_JEXEC') or die;

/**
 * How many tiles a row of the Dashboard's attention strip may hold, for any number of tiles: the counts that keep its
 * rows balanced. The strip carries them (data-columns) and its stylesheet shows the most of them that fit the strip's
 * width at a tile's least width, so a strip of more tiles, today's or a future one's, needs no rule of its own.
 *
 * @since  2.3.0
 */
final class AttentionColumns
{
    /**
     * The counts a row may hold for a number of tiles, the fewest first: one or two a row, as a narrow strip's; every
     * count that fills all of its rows (a divisor of the number); half the number rounded up (two rows, the second one
     * tile shorter at most); and all of them in one row. Six tiles: 1, 2, 3, 6. Five: 1, 2, 3, 5. Seven: 1, 2, 4, 7.
     * Eight: 1, 2, 4, 8.
     *
     * @param int $tiles The number of tiles.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public static function choices(int $tiles): array
    {
        if ($tiles <= 1) {
            return [1];
        }

        $half = intdiv($tiles + 1, 2);
        $choices = [1 => 1, 2 => 2, $half => $half, $tiles => $tiles];

        for ($count = 3; $count < $half; $count++) {
            if ($tiles % $count === 0) {
                $choices[$count] = $count;
            }
        }

        ksort($choices);

        return array_values($choices);
    }
}

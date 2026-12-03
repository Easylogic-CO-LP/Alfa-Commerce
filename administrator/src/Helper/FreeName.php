<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

/**
 * The free name of a record or a file beside the ones already taken: the URL key (alias) of a translated record, the
 * key of a page section, the column of a checkout field, the name of an uploaded file. Each place asks it with its own
 * "is it taken" and its own length limit.
 *
 * @since  2.3.0
 */
final class FreeName
{
    /**
     * The name when it is free, else the first free of name-2, name-3 ...: the counter goes after the whole name, so a
     * number the name ends in (a year, a code) stays the name's own and is never counted on: offers-2026 gives
     * offers-2026-2, never offers-2027. A name at its limit is shortened to make room for its counter.
     *
     *   offers (taken)                    -> offers-2
     *   offers-2026 (taken, -2 taken)     -> offers-2026-3
     *   a 64-character key (taken, 64)    -> its first 62 characters, then -2
     *
     * @param string $name The name wanted, not empty, in the form the place stores it, within its limit.
     * @param callable(string): bool $taken Whether a name is taken where it is used.
     * @param int $limit The longest name the place takes, in characters.
     *
     * @since  2.3.0
     */
    public static function after(string $name, callable $taken, int $limit): string
    {
        $candidate = $name;

        for ($n = 2; $taken($candidate); $n++) {
            $counter = '-' . $n;
            $candidate = rtrim(mb_substr($name, 0, $limit - \strlen($counter)), '-') . $counter;
        }

        return $candidate;
    }
}

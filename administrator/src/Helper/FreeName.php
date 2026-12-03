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
     * offers-2026-2, never offers-2027. The answer is always within the limit, counted in characters (a database
     * column) or in bytes (a file name): a longer name is cut to it, and a name with its counter is cut to make room for
     * the counter, always on whole characters and never leaving a dash at the cut.
     *
     *   offers (taken)                                -> offers-2
     *   offers-2026 (taken, -2 taken)                 -> offers-2026-3
     *   a 300-character name (limit 255)              -> its first 255 characters; taken, its first 253, then -2
     *   200 Greek letters, 400 bytes (limit 255 bytes) -> its first 127 letters (254 bytes)
     *
     * A tail the name must end in (a thumbnail's -thumb) is never cut: the name before it is cut to make room for it,
     * and the counter goes after it (photo-thumb, then photo-thumb-2). Cut with the rest, a long image's thumbnail
     * would lose its -thumb and be named as the image's next file.
     *
     *   a 250-character name, tail -thumb (limit 250) -> its first 244 characters, then -thumb
     *
     * @param string $name The name wanted, not empty, in the form the place stores it.
     * @param callable(string): bool $taken Whether a name is taken where it is used.
     * @param int $limit The longest name the place takes, its tail and counter included.
     * @param bool $inBytes Whether the limit counts bytes (a file name) rather than characters (a column).
     * @param string $tail What the name ends in, kept whole; '' for none.
     *
     * @since  2.3.0
     */
    public static function after(string $name, callable $taken, int $limit, bool $inBytes = false, string $tail = ''): string
    {
        $room = $limit - ($inBytes ? \strlen($tail) : mb_strlen($tail, 'UTF-8'));
        $candidate = self::cut(name: $name, limit: $room, inBytes: $inBytes) . $tail;

        for ($n = 2; $taken($candidate); $n++) {
            $counter = '-' . $n;
            $candidate = self::cut(name: $name, limit: $room - \strlen($counter), inBytes: $inBytes) . $tail . $counter;
        }

        return $candidate;
    }

    /**
     * The name within a limit: as it is when it fits, else as many of its first whole characters as fit, with no dash
     * at the cut.
     *
     * @param string $name The name.
     * @param int $limit The most it may have.
     * @param bool $inBytes Whether the limit counts bytes rather than characters.
     *
     * @since  2.3.0
     */
    private static function cut(string $name, int $limit, bool $inBytes): string
    {
        if ($inBytes) {
            return \strlen($name) <= $limit ? $name : rtrim(mb_strcut($name, 0, $limit, 'UTF-8'), '-');
        }

        return mb_strlen($name, 'UTF-8') <= $limit ? $name : rtrim(mb_substr($name, 0, $limit, 'UTF-8'), '-');
    }
}

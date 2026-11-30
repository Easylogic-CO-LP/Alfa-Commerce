<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stored;

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * A stored result's moments as its lines say them, in the reader's language: how long ago in whole minutes, hours or
 * days, then the moment itself in the component's short date format, "9 minutes ago (30/11, 12:30)". Every line that
 * says where a stored result stands (its page, its Dashboard tile, the Dashboard's figures, the setup card) words its
 * moments here. Joomla's own relative dates are sentences of their own (a capital, a full stop), so they are not used
 * inside these lines.
 *
 * @since  2.3.0
 */
final class StoredMoment
{
    /**
     * How long ago, then the moment: "9 minutes ago (30/11, 12:30)"; '' for none.
     *
     * @param string $utc The moment, UTC (Y-m-d H:i:s).
     * @param int|null $now The time it is said at (a Unix time); null for now.
     *
     * @since  2.3.0
     */
    public static function when(string $utc, ?int $now = null): string
    {
        return $utc === '' ? '' : Text::sprintf('COM_ALFA_STORED_WHEN', self::ago(utc: $utc, now: $now), self::date(utc: $utc));
    }

    /**
     * How long ago, in whole minutes, hours or days: "just now" under a minute, then "1 minute ago", "3 hours ago",
     * "2 days ago"; a moment ahead of now is just now.
     *
     * @param string $utc The moment, UTC (Y-m-d H:i:s).
     * @param int|null $now The time it is said at (a Unix time); null for now.
     *
     * @since  2.3.0
     */
    public static function ago(string $utc, ?int $now = null): string
    {
        $seconds = max(0, ($now ?? time()) - (int) strtotime(substr($utc, 0, 19) . ' UTC'));

        return match (true) {
            $seconds < 60 => Text::_('COM_ALFA_STORED_AGO_NOW'),
            $seconds < 3600 => Text::plural('COM_ALFA_STORED_AGO_MINUTES', intdiv($seconds, 60)),
            $seconds < 86400 => Text::plural('COM_ALFA_STORED_AGO_HOURS', intdiv($seconds, 3600)),
            default => Text::plural('COM_ALFA_STORED_AGO_DAYS', intdiv($seconds, 86400)),
        };
    }

    /**
     * The moment in the reader's time zone and the component's short date format, "30/11, 12:30"; a dash for none.
     *
     * @param string $utc The moment, UTC (Y-m-d H:i:s).
     *
     * @since  2.3.0
     */
    public static function date(string $utc): string
    {
        return $utc === '' ? '-' : HTMLHelper::_('date', $utc, Text::_('COM_ALFA_STORED_DATE_FORMAT'));
    }

    /**
     * Whether a moment is still ahead of now; '' never is.
     *
     * @param string $utc The moment, UTC (Y-m-d H:i:s).
     * @param int|null $now The time it is judged at (a Unix time); null for now.
     *
     * @since  2.3.0
     */
    public static function ahead(string $utc, ?int $now = null): bool
    {
        return $utc !== '' && (int) strtotime(substr($utc, 0, 19) . ' UTC') > ($now ?? time());
    }

    /**
     * Whole seconds from now to a moment, 0 for one that has come; '' is 0.
     *
     * @param string $utc The moment, UTC (Y-m-d H:i:s).
     * @param int|null $now The time it is counted from (a Unix time); null for now.
     *
     * @since  2.3.0
     */
    public static function secondsUntil(string $utc, ?int $now = null): int
    {
        return $utc === '' ? 0 : max(0, (int) strtotime(substr($utc, 0, 19) . ' UTC') - ($now ?? time()));
    }
}

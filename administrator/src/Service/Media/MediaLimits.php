<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Media;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Joomla\CMS\Component\ComponentHelper;

/**
 * THE ONE READER OF THE SIZE AN IMAGE MAY HAVE: Joomla's Media limit (Joomla's Media Options, Maximum Size (in MB),
 * upload_maxsize), read as Joomla reads it, for both ways an image comes into the shop: an upload (a record's Images
 * tab, a variant's cell) and a fetch from the address a REST API client gives. The shop keeps one number for its
 * images, the one its owner already sets for Joomla's own Media.
 *
 *   Joomla's Media limit 2 MB, PHP takes 8 MB   -> an upload takes 2 MB, a fetch 2 MB
 *   Joomla's Media limit 0 (no limit in Joomla) -> an upload takes what PHP takes, a fetch 10 MB
 *
 * @api READ ONLY: the sizes an image may have, in bytes.
 *
 * @since  2.3.0
 */
final class MediaLimits
{
    /**
     * The largest image a fetch takes where Joomla's Media sets no limit, in MB: an image from an outside address needs
     * a limit.
     *
     * @since  2.3.0
     */
    public const FETCH_DEFAULT_MB = 10;

    /**
     * Joomla's Media limit in bytes, as Joomla reads it (its uploads multiply the megabytes and drop the fraction);
     * 0 where it sets none.
     *
     * @since  2.3.0
     */
    public static function joomla(): int
    {
        return max(0, (int) ((float) ComponentHelper::getParams('com_media')->get('upload_maxsize', 0) * 1024 * 1024));
    }

    /**
     * The largest image an upload takes, in bytes: Joomla's Media limit within what PHP takes (the smaller of the two
     * that are set, {@see MediaHelper::maxUploadBytes()}); 0 where neither sets one. The Images tab and a variant's
     * cell refuse a larger file before the save, and the save refuses it again.
     *
     * @since  2.3.0
     */
    public static function upload(): int
    {
        $limits = array_filter([self::joomla(), MediaHelper::maxUploadBytes()]);

        return $limits === [] ? 0 : min($limits);
    }

    /**
     * The largest image a fetch takes, in bytes: Joomla's Media limit, else {@see self::FETCH_DEFAULT_MB}.
     *
     * @since  2.3.0
     */
    public static function fetch(): int
    {
        return self::joomla() ?: self::FETCH_DEFAULT_MB * 1024 * 1024;
    }

    /**
     * A size as the refusals of a file too large say it, in megabytes with one decimal: 1572864 reads "1.5 MB", as the
     * Images tab says it before a save.
     *
     * @param int $bytes The size.
     *
     * @since  2.3.0
     */
    public static function megabytes(int $bytes): string
    {
        return sprintf('%.1f MB', $bytes / 1048576);
    }
}

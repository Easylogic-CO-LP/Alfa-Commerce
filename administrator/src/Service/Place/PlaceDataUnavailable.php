<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Place;

\defined('_JEXEC') or die;

use RuntimeException;
use Throwable;

/**
 * A file of the countries and regions list could not be read: a download that failed or did not bring the exact file
 * the package names, or a file of the package that is not what its manifest says. Nothing was changed. The message
 * says why in plain words for the log; the kind is what a screen says, in the reader's language
 * (COM_ALFA_PLACES_DATA_<KIND>).
 *
 * @since  2.3.0
 */
final class PlaceDataUnavailable extends RuntimeException
{
    /**
     * cdn.alfacommerce.gr could not be reached: no answer, or an answer of its own failure (5xx).
     *
     * @since  2.3.0
     */
    public const UNREACHABLE = 'unreachable';

    /**
     * cdn.alfacommerce.gr answered that the file is not there (4xx, 404 for a file not uploaded).
     *
     * @since  2.3.0
     */
    public const MISSING = 'missing';

    /**
     * What was downloaded is not the file the list names.
     *
     * @since  2.3.0
     */
    public const WRONG_FILE = 'wrong_file';

    /**
     * A file of the list this installation carries is missing or not what its manifest says.
     *
     * @since  2.3.0
     */
    public const PACKAGE = 'package';

    /**
     * The list has no such file.
     *
     * @since  2.3.0
     */
    public const NOT_LISTED = 'not_listed';

    /**
     * @param string $message Why, in plain words, for the log.
     * @param string $kind One of the kinds above.
     * @param Throwable|null $previous What failed underneath.
     *
     * @since  2.3.0
     */
    public function __construct(string $message, public readonly string $kind = self::UNREACHABLE, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The language key of what a screen says for a kind.
     *
     * @param string $kind A kind.
     *
     * @since  2.3.0
     */
    public static function textKey(string $kind): string
    {
        return 'COM_ALFA_PLACES_DATA_' . strtoupper(\in_array($kind, [self::UNREACHABLE, self::MISSING, self::WRONG_FILE, self::PACKAGE, self::NOT_LISTED], true) ? $kind : self::UNREACHABLE);
    }

    /**
     * The language key of the sentence Load regions says for a country whose regions did not come: what happened, that
     * nothing changed, and what to do, press again later or add the regions by hand with New.
     *
     * @param string $kind A kind other than NOT_LISTED.
     *
     * @since  2.3.0
     */
    public static function regionsTextKey(string $kind): string
    {
        return 'COM_ALFA_PLACES_REGIONS_FAILED_' . strtoupper(\in_array($kind, [self::UNREACHABLE, self::MISSING, self::WRONG_FILE, self::PACKAGE], true) ? $kind : self::UNREACHABLE);
    }
}

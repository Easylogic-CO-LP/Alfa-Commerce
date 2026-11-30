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

/**
 * A file of the countries and regions list could not be read: a download that failed or did not bring the exact file
 * the package names, or a file of the package that is not what its manifest says. Nothing was changed; the message
 * says why in plain words.
 *
 * @since  2.3.0
 */
final class PlaceDataUnavailable extends RuntimeException
{
}

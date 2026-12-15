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
 * An e-mail address as a list prints it: the one place that says where it may break.
 *
 * @since  3.0.0
 */
final class EmailAddress
{
    /**
     * The address as markup for a cell of a list, escaped: one longer than its cell breaks after its @, so the name and
     * the domain each stay whole on a line, where they fit one.
     *
     * @param string $address The address as stored.
     *
     * @return string The markup, ready to print.
     *
     * @since  3.0.0
     */
    public static function forCell(string $address): string
    {
        return str_replace('@', '@<wbr>', htmlspecialchars($address, ENT_QUOTES, 'UTF-8'));
    }
}

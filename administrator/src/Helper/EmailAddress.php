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
 * An e-mail address standing by itself on a screen, in a list's cell or on a card: the one place that says where it may
 * break.
 *
 * @since  3.0.0
 */
final class EmailAddress
{
    /**
     * The address as markup, escaped: one longer than its line breaks after its @, so the name and the domain each stay
     * whole on a line, where they fit one. A text with no @ in it is the text escaped, so a username, which may be an
     * address, is printed here too.
     *
     * @param string $address The address, or the username, as stored.
     *
     * @return string The markup, ready to print.
     *
     * @since  3.0.0
     */
    public static function markup(string $address): string
    {
        return str_replace('@', '@<wbr>', htmlspecialchars($address, ENT_QUOTES, 'UTF-8'));
    }
}

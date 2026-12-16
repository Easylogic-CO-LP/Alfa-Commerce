<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;

/**
 * A form sent by GET that opens the page its address names.
 *
 * A browser drops the query of such a form's address and sends the form's own fields in its place. With Joomla's Search
 * Engine Friendly URLs off the query is what names the page, so the form sends it as fields of its own:
 *
 *   <form method="get" action="<?php echo htmlspecialchars($address, ENT_QUOTES, 'UTF-8'); ?>">
 *       <?php echo GetForm::addressFields($address); ?>
 *
 * @since  3.0.0
 */
final class GetForm
{
    /**
     * The query of the form's address as hidden fields, ready to print; '' when it has none.
     *
     * @param string $address The address the form opens, its ampersands plain (Route::_() with false).
     *
     * @since  3.0.0
     */
    public static function addressFields(string $address): string
    {
        $fields = '';

        // Encoded again, a value that is a list has one name for each of its entries.
        foreach (array_filter(explode('&', http_build_query((new Uri($address))->getQuery(true)))) as $pair) {
            [$name, $value] = array_map(
                static fn (string $part): string => htmlspecialchars(urldecode($part), ENT_QUOTES, 'UTF-8'),
                explode('=', $pair, 2),
            );
            $fields .= '<input type="hidden" name="' . $name . '" value="' . $value . '">';
        }

        return $fields;
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Toolbar;

\defined('_JEXEC') or die;

use Joomla\CMS\Toolbar\Button\StandardButton;
use Joomla\CMS\Toolbar\Toolbar;

/**
 * THE LAST BUTTON OF AN EDIT SCREEN, by Joomla's rule, which its own screens follow: Cancel on a record not saved yet
 * (nothing is kept), Close on one that exists (what was saved stays). Every edit screen of the component adds it here,
 * so no screen can say otherwise.
 *
 *   New payment method, nothing saved yet        -> Cancel
 *   Payment method 1, opened to edit             -> Close
 *   The same after Save (the record now exists)  -> Close
 *
 * A window that runs an action rather than editing a record (issue a document, void one, replace or correct an
 * invoice) keeps Joomla's own Close: it has no record of its own to be new or not.
 *
 * @since  2.3.0
 */
final class CloseButton
{
    /**
     * The button's words: Cancel for a new record, Close for an existing one.
     *
     * @param bool $isNew Whether the record is not saved yet.
     *
     * @return string The language key.
     *
     * @since  2.3.0
     */
    public static function label(bool $isNew): string
    {
        return $isNew ? 'JTOOLBAR_CANCEL' : 'JTOOLBAR_CLOSE';
    }

    /**
     * Add the button, last, to an edit screen's toolbar.
     *
     * @param Toolbar $toolbar The screen's toolbar.
     * @param string $task The controller's cancel task (category.cancel).
     * @param bool $isNew Whether the record is not saved yet.
     *
     * @return StandardButton The button, for a form of its own and the like.
     *
     * @since  2.3.0
     */
    public static function add(Toolbar $toolbar, string $task, bool $isNew): StandardButton
    {
        return $toolbar->cancel($task, self::label($isNew));
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/**
 * The Unlock of a list ({@see \Alfa\Component\Alfa\Administrator\Toolbar\ListActions::unlock()} and the lock of a row):
 * Joomla's check-in task, with a refusal in the button's own words. Joomla's says that the check-in failed, and a
 * language pack may call that a restore.
 *
 * Used by a list controller (an AdminController) whose getModel() answers the record model.
 *
 * @since  3.0.0
 */
trait UnlocksRows
{
    /**
     * Release the edit locks of the selected records and say how many, or why not: a POST or the row's own button, with
     * the form token. The record model asks the permission and whose lock it is.
     *
     * @return bool Whether they were released.
     *
     * @since  3.0.0
     */
    public function checkin(): bool
    {
        $this->checkToken();

        $ids = array_filter((array) $this->input->get('cid', [], 'int'));
        $model = $this->getModel();

        if ($model->checkin($ids) === false) {
            $reason = (string) $model->getError();
            $this->setRedirect(
                $this->getRedirectUrlToList(),
                // Joomla's sentence for a lock somebody else holds speaks of a check-in too.
                $reason === Text::_('JLIB_APPLICATION_ERROR_CHECKIN_USER_MISMATCH')
                    ? Text::_('COM_ALFA_UNLOCK_HELD_BY_ANOTHER')
                    : Text::sprintf('COM_ALFA_UNLOCK_FAILED', $reason),
                'error',
            );

            return false;
        }

        $this->setRedirect($this->getRedirectUrlToList(), Text::plural($this->text_prefix . '_N_ITEMS_CHECKED_IN', \count($ids)));

        return true;
    }
}

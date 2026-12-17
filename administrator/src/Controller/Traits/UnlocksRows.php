<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller\Traits;

\defined('_JEXEC') or die;

/**
 * The Unlock of a list ({@see \Alfa\Component\Alfa\Administrator\Toolbar\ListActions::unlock()} and the lock of a row):
 * Joomla's check-in task, answered in the button's own words. Joomla's speak of a check-in, and a language pack may
 * call that a restore.
 *
 * Used by a list controller (an AdminController) whose getModel() answers the record model (AlfaAdminModel).
 *
 * @since  3.0.0
 */
trait UnlocksRows
{
    /**
     * Release the edit locks of the selected records and say how many were released, how many another user keeps, or
     * why none was ({@see \Alfa\Component\Alfa\Administrator\Service\ListUnlock}): a POST or the row's own button, with
     * the form token. The record model asks the permission and whose lock it is.
     *
     * @return bool False when nothing was unlocked and something stood in the way.
     *
     * @since  3.0.0
     */
    public function checkin(): bool
    {
        $this->checkToken();

        $unlock = $this->getModel()->unlock(ids: array_values(array_filter((array) $this->input->get('cid', [], 'int'))));
        $this->setRedirect($this->getRedirectUrlToList(), $unlock->sentence(textPrefix: $this->text_prefix), match (true) {
            $unlock->complete() => 'message',
            $unlock->failed() => 'error',
            default => 'warning',
        });

        return !$unlock->failed();
    }
}

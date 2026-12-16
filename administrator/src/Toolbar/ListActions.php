<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Toolbar;

\defined('_JEXEC') or die;

use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarButton;

/**
 * THE ACTIONS MENU OF A LIST, the three of its buttons that name the trash or the lock, with a word and an icon of their
 * own each, the same in every list:
 *
 *   Move to trash            the trash can
 *   Restore from the trash   the trash can with an arrow out of it
 *   Unlock                   the open lock
 *
 * The words are Alfa's, not Joomla's: a language pack may have one word for Joomla's Check-in and for its restore from
 * the trash (the Greek one does), with a tick for both, so the trash showed the same button twice. The fourth, Delete
 * Permanently, is {@see DeleteButton::fromTrash()}; the lock of a row says Unlock too
 * ({@see \Alfa\Component\Alfa\Administrator\Button\RowLock}).
 *
 * Whether a button is offered at all (the permission, the filter on the trash) is the list's to say.
 *
 * @since  3.0.0
 */
final class ListActions
{
    /**
     * The word for releasing a record's edit lock, in the menu and on the lock of a row.
     *
     * @since  3.0.0
     */
    public const UNLOCK = 'COM_ALFA_TOOLBAR_UNLOCK';

    /**
     * Move the ticked rows to the trash.
     *
     * @param Toolbar $menu The Actions menu.
     * @param string $task The list controller's task (labels.trash).
     *
     * @since  3.0.0
     */
    public static function moveToTrash(Toolbar $menu, string $task): ToolbarButton
    {
        return $menu->trash($task, 'COM_ALFA_TOOLBAR_MOVE_TO_TRASH')->listCheck(true);
    }

    /**
     * Bring the ticked rows back from the trash, for a list that has no states beside it (orders).
     *
     * @param Toolbar $menu The Actions menu.
     * @param string $task The list controller's task (orders.publish).
     *
     * @since  3.0.0
     */
    public static function restoreFromTrash(Toolbar $menu, string $task): ToolbarButton
    {
        return $menu->standardButton('restore', 'COM_ALFA_TOOLBAR_RESTORE_FROM_TRASH', $task)
            ->icon('fas fa-trash-arrow-up')
            ->listCheck(true);
    }

    /**
     * Release the edit locks of the ticked rows, Joomla's Check-in.
     *
     * @param Toolbar $menu The Actions menu.
     * @param string $task The list controller's task (labels.checkin).
     *
     * @since  3.0.0
     */
    public static function unlock(Toolbar $menu, string $task): ToolbarButton
    {
        return $menu->checkin($task, self::UNLOCK)->icon('fas fa-lock-open')->listCheck(true);
    }
}

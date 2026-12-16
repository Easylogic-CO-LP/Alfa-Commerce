<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Button;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Toolbar\ListActions;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

/**
 * THE LOCK OF A LIST'S ROW that somebody has open: Joomla's own (jgrid.checkedout), its button, icon and task, with
 * Alfa's word on it. Its tooltip says Unlock where the reader may release it, Locked where not, and under that who has
 * the record open and since when. The word is the Actions menu's ({@see ListActions::UNLOCK}), since a language pack
 * may call Joomla's Check-in and its restore from the trash the same.
 *
 * @since  3.0.0
 */
final class RowLock
{
    /**
     * The lock of one row.
     *
     * @param int $index The row's place in the list, from 0.
     * @param object $row The record: checked_out, checked_out_time and uEditor, the name of who has it open.
     * @param string $list The list: its controller's name and its permissions' section (orders).
     * @param User $user Who reads the list.
     *
     * @return string The markup.
     *
     * @since  3.0.0
     */
    public static function icon(int $index, object $row, string $list, User $user): string
    {
        $mayUnlock = AlfaHelper::canCheckin(section: $list, holder: (int) ($row->checked_out ?? 0), user: $user);
        $since = (string) ($row->checked_out_time ?? '');
        $lines = [htmlspecialchars((string) ($row->uEditor ?? ''), ENT_QUOTES, 'UTF-8')];

        if ($since !== '') {
            $lines[] = HTMLHelper::_('date', $since, Text::_('DATE_FORMAT_LC'));
            $lines[] = HTMLHelper::_('date', $since, 'H:i');
        }

        $title = '<strong>' . Text::_($mayUnlock ? ListActions::UNLOCK : 'COM_ALFA_ROW_LOCKED') . '</strong><br>'
            . implode('<br>', $lines);

        return HTMLHelper::_('jgrid.action', $index, 'checkin', [
            'prefix' => $list . '.',
            'active_title' => $title,
            'inactive_title' => $title,
            'tip' => true,
            'active_class' => 'checkedout',
            'inactive_class' => 'checkedout',
            'enabled' => $mayUnlock,
            'translate' => false,
        ]);
    }
}

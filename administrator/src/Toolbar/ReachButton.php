<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Toolbar;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\Reach;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\Toolbar;

/**
 * THE REACH BUTTON of a saved discount rule, page section or label, one for the three ({@see Reach}): one dropdown, as
 * Joomla's Actions, its face (Reach, the search icon, the action look) opening its menu. The menu's first item, Products
 * it applies to, opens the products list's Reach layout in the shared window (Alfa.openActionFrame, through the link's
 * data-action-frame-link): the published products the saved record applies to, under their count. A form adds its own
 * items after it on the menu returned (a discount rule's Check again). The window's scripts are asked for here, so
 * every form that has the button has them.
 *
 * @since  2.3.0
 */
final class ReachButton
{
    /**
     * Add the button to a saved record's toolbar.
     *
     * @param Toolbar $toolbar The form's toolbar.
     * @param string $kind One of the kinds of Reach.
     * @param int $id The saved record.
     *
     * @return Toolbar The button's menu, for the form's own items.
     *
     * @since  2.3.0
     */
    public static function add(Toolbar $toolbar, string $kind, int $id): Toolbar
    {
        // The component's own registry is read first, as every helper that asks for one of its assets does.
        $wa = Factory::getApplication()->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('com_alfa');
        $wa->useScript('bootstrap.modal')
            ->useScript('com_alfa.actions');

        $menu = $toolbar->dropdownButton('reach')
            ->text('COM_ALFA_REACH')
            ->toggleSplit(false)
            ->icon('icon-search')
            ->buttonClass('btn btn-action')
            ->getChildToolbar();

        $menu->linkButton('reach-list', 'COM_ALFA_REACH_LIST')
            ->url(Reach::url(kind: $kind, id: $id))
            ->icon('icon-list')
            // The toolbar writes attribute values as given, so the title is escaped here.
            ->attributes(['data-action-frame-link' => '', 'data-frame-title' => htmlspecialchars(Text::_('COM_ALFA_REACH_LIST'), ENT_QUOTES, 'UTF-8')]);

        return $menu;
    }
}

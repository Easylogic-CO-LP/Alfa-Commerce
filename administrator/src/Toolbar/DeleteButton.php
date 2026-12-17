<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Toolbar;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\Toolbar;
use Joomla\CMS\Toolbar\ToolbarButton;

/**
 * THE DELETE BUTTON OF A TOOLBAR, one for every list and window. It is red and it always asks first, in Alfa's own popup
 * (media/js/admin/delete-button.js):
 *
 *   the header     the question, naming what is deleted: Delete the selected labels permanently?
 *   the body       how many rows are ticked, in a list; what goes with them or stays, where something does; and that
 *                  it cannot be undone
 *   the buttons    Cancel on the left, the toolbar button's own word, red, on the right
 *
 * A list that can say what the delete of the ticked rows would do has {@see self::checked()}: the press asks the
 * server, and its answer is the popup.
 *
 * The button carries no task: the popup's red button posts it. With no script running the button does nothing, so
 * nothing is ever deleted unasked.
 *
 * @since  3.0.0
 */
final class DeleteButton
{
    /**
     * Add the button.
     *
     * @param Toolbar $toolbar The list's or the window's toolbar.
     * @param string $task The controller's task (webhooks.delete, order.deletePayment).
     * @param string $asks The question, a language key.
     * @param string $says What goes with them or stays, a language key; '' where nothing is worth saying.
     * @param bool $ofList Whether it deletes the ticked rows of a list: it then waits for a tick and says how many.
     * @param string $text The button's word, a language key.
     *
     * @since  3.0.0
     */
    public static function add(
        Toolbar $toolbar,
        string $task,
        string $asks,
        string $says = '',
        bool $ofList = true,
        string $text = 'JTOOLBAR_DELETE',
    ): ToolbarButton {
        return self::button(toolbar: $toolbar, text: $text, ofList: $ofList, popup: [
            'task' => $task,
            'title' => Text::_($asks),
            'says' => array_values(array_filter([$says === '' ? '' : Text::_($says), Text::_('COM_ALFA_DELETE_NO_UNDO')])),
            'count' => $ofList ? Text::_('COM_ALFA_DELETE_SELECTED') : '',
            'confirm' => Text::_($text),
        ]);
    }

    /**
     * The Delete Permanently of a list whose records go to the trash first, offered in the trash alone: it deletes the
     * ticked rows, not the whole trash.
     *
     * @param Toolbar $toolbar The list's toolbar.
     * @param string $task The list controller's task (labels.delete).
     * @param string $asks The question, a language key.
     * @param string $says What goes with them or stays, a language key; '' where nothing is worth saying.
     *
     * @since  3.0.0
     */
    public static function fromTrash(Toolbar $toolbar, string $task, string $asks, string $says = ''): ToolbarButton
    {
        return self::add(toolbar: $toolbar, task: $task, asks: $asks, says: $says, text: 'COM_ALFA_TOOLBAR_DELETE_PERMANENTLY');
    }

    /**
     * The Delete Permanently of a list that says which of the ticked rows can be deleted, and what goes with them: the
     * press asks $check about them (a POST of cid with the form token) and shows its answer, {deletable, title,
     * confirm, html}, as the popup. The red button deletes the rows in deletable alone; with none there, there is no
     * red button. Without an answer nothing is deleted, and the popup says so.
     *
     * @param Toolbar $toolbar The list's toolbar.
     * @param string $task The list controller's task (orders.delete).
     * @param string $check The address that answers, in JSON.
     *
     * @since  3.0.0
     */
    public static function checked(Toolbar $toolbar, string $task, string $check): ToolbarButton
    {
        return self::button(toolbar: $toolbar, text: 'COM_ALFA_TOOLBAR_DELETE_PERMANENTLY', ofList: true, popup: [
            'task' => $task,
            'check' => $check,
            'title' => Text::_('COM_ALFA_DELETE_NOTHING'),
            'unanswered' => Text::_('COM_ALFA_DELETE_UNANSWERED'),
        ]);
    }

    /**
     * The button itself, with what delete-button.js reads of it.
     *
     * @param Toolbar $toolbar The toolbar.
     * @param string $text The button's word, a language key.
     * @param bool $ofList Whether it waits for a ticked row.
     * @param array<string, string|list<string>> $popup What the script reads, in the reader's language.
     *
     * @since  3.0.0
     */
    private static function button(Toolbar $toolbar, string $text, bool $ofList, array $popup): ToolbarButton
    {
        // The component's own registry is read first, as every helper that asks for one of its assets does.
        $assets = Factory::getApplication()->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useScript('com_alfa.admin.delete-button');

        return $toolbar->standardButton('delete', $text)
            ->onclick('')
            ->listCheck($ofList)
            // The toolbar writes attribute values as given, so the value is escaped here.
            ->attributes(['data-alfa-delete' => htmlspecialchars(
                json_encode($popup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ENT_QUOTES,
                'UTF-8',
            )]);
    }
}

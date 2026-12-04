<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Throwable;

/**
 * The administrator's own popup in place of the browser's confirm(), alert() and prompt(): the layout and buttons of
 * the form fields list's Delete popup (media/js/admin/dialogs.js: Alfa.confirm(), Alfa.alert(), Alfa.prompt()). Its
 * script, its words, and the handler an inline onclick takes to ask first.
 *
 * @since  2.3.0
 */
final class Dialogs
{
    /**
     * The words the popup reads: its titles, its action, its two buttons and its refusal of a number it cannot read.
     *
     * @var string[]
     *
     * @since  2.3.0
     */
    public const STRINGS = ['COM_ALFA_DIALOG_CONFIRM_TITLE', 'COM_ALFA_DIALOG_CONFIRM_GO', 'COM_ALFA_DIALOG_ALERT_TITLE', 'COM_ALFA_DIALOG_PROMPT_NOT_NUMBER', 'COM_ALFA_DIALOG_PROMPT_NOT_NUMBER_ONE', 'JCANCEL', 'JCLOSE'];

    /**
     * The popup's words for the page's scripts. Every Alfa administrator page has them (the dispatcher asks it), so a
     * script that depends on the popup's asset finds them.
     *
     * @since  2.3.0
     */
    public static function strings(): void
    {
        foreach (self::STRINGS as $key) {
            Text::script($key);
        }
    }

    /**
     * The popup's script and words, for a page whose own markup calls it.
     *
     * @since  2.3.0
     */
    public static function load(): void
    {
        try {
            // The popup opens outside the component too (a layout drawn on another page), where the component's asset
            // registry is not read yet.
            $assets = WebApp::of(Factory::getApplication())->getDocument()->getWebAssetManager();
            $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
            $assets->useScript('com_alfa.dialogs');
        } catch (Throwable) {
            // A document with no assets (a JSON answer) shows no popup.
        }

        self::strings();
    }

    /**
     * An inline handler that asks first and runs the given script only when the action is chosen; the click itself
     * does nothing more. The popup's script is loaded with it.
     *
     * @param string $message The question, as shown.
     * @param string $then The script run on yes.
     *
     * @since  2.3.0
     */
    public static function confirmThen(string $message, string $then): string
    {
        self::load();

        return 'Alfa.confirm(' . json_encode($message, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ').then(function (yes) { if (yes) { '
            . $then . ' } }); return false;';
    }

    /**
     * An inline handler that tells something and stops the click.
     *
     * @param string $message The words, as shown.
     *
     * @since  2.3.0
     */
    public static function alertAndStop(string $message): string
    {
        self::load();

        return 'Alfa.alert(' . json_encode($message, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '); return false;';
    }
}

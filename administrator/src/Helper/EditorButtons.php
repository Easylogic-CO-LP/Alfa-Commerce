<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Helper;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * The editor button of Alfa Commerce, "Alfa Commerce", set up for every editor of the administrator by the Alfa
 * Commerce system plugin ({@see self::setup()}). It opens one window ({@see EditorWindow}) with a tab per kind of thing
 * a text can hold: Products (a link to a product, its card {aitem 12}, its parts), Categories (their cards
 * {acategory 31,32}, a category's subcategories, products or path, a link to one), Manufacturers (their cards
 * {amanufacturer 3,5}, a manufacturer's products, a link to one) and Fields ({afield 3}, only on the screens whose
 * texts take a field variable). What the window puts goes where the editor's cursor is, as Joomla's own
 * buttons do.
 *
 * The button opens the window through its own action (ACTION, media/js/admin/editor-button.js), which keeps the words
 * selected in the editor for the window's links and then opens the window as Joomla's modal action does.
 *
 * It is offered to a user with Joomla's access to Alfa Commerce who may open at least one of the window's tabs (the
 * permission to view what the tab lists), and left out where the editor's field leaves out a button of its name
 * (alfacommerce).
 *
 * @since  2.3.0
 */
final class EditorButtons
{
    /** The button's name. */
    public const NAME = 'alfacommerce';

    /** The button's action, registered by the script com_alfa.editor-button. */
    public const ACTION = 'alfacommerce';

    /**
     * The button's picture: a product's box.
     *
     * @since  2.3.0
     */
    private const SVG = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6"'
        . ' stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 20 7.5v9L12 20.5 4 16.5v-9z"/>'
        . '<path d="M4 7.5 12 11.5 20 7.5"/><path d="M12 11.5v9"/></svg>';

    /**
     * Add the button to an editor's buttons where it is offered. A failure to build it leaves the editor without it
     * and is logged.
     *
     * @param EditorButtonsSetupEvent $event The editor's buttons being set up.
     *
     * @since  2.3.0
     */
    public static function setup(EditorButtonsSetupEvent $event): void
    {
        try {
            $button = self::button(editorId: $event->getEditorId(), disabled: $event->getDisabledButtons());

            if ($button !== null) {
                $event->getButtonsRegistry()->add($button);
            }
        } catch (Throwable $e) {
            AlfaLog::register();
            Log::add(
                entry: sprintf('Alfa Commerce: the editor button was left out of an editor: %s', ErrorText::of(failure: $e)),
                priority: Log::WARNING,
                category: 'com_alfa.admin',
            );
        }
    }

    /**
     * The button for one editor, opening the window on its first tab the user may open; null where it is not offered.
     *
     * @param string $editorId The editor's id; the window's addresses name it, as Joomla's buttons do.
     * @param list<string> $disabled The buttons the editor's field leaves out.
     *
     * @since  2.3.0
     */
    private static function button(string $editorId, array $disabled): ?Button
    {
        $app = Factory::getApplication();

        if (!$app->isClient('administrator') || \in_array(self::NAME, $disabled, true)) {
            return null;
        }

        $user = $app->getIdentity();

        if ($user === null || !$user->authorise(action: 'core.manage', assetname: 'com_alfa')) {
            return null;
        }

        $input = $app->getInput();
        $screen = RequestScalar::cmd(input: $input, name: 'option') . '.' . RequestScalar::cmd(input: $input, name: 'view');
        $window = new EditorWindow(
            screen: $screen,
            editor: $editorId,
            ownItem: $screen === EditorWindow::PRODUCT_SCREEN ? max(0, RequestScalar::int(input: $input, name: 'id')) : 0,
        );
        $tabs = $window->tabs(user: $user);

        if ($tabs === []) {
            return null;
        }

        $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
        $text = Text::_('COM_ALFA_EDITOR_BUTTON');
        $assets = WebApp::of($app)->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useScript('com_alfa.editor-button');

        return new Button(
            name: self::NAME,
            props: [
                'action' => self::ACTION,
                'link' => reset($tabs),
                'text' => $text,
                'icon' => 'cube',
                'iconSVG' => self::SVG,
                'name' => self::NAME,
            ],
            // The dialog's options are the Button's own (getOptions()), not one of its properties: Joomla's editors
            // read them from there, and fill them in only for its own modal action. Without popupType the dialog
            // opens inline, as an empty box, instead of loading the window's page.
            options: ['popupType' => 'iframe', 'textHeader' => $text, 'iconHeader' => 'icon-cube'],
        );
    }
}

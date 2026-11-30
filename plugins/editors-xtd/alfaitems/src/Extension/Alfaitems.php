<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\EditorsXtd\Alfaitems\Extension;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EditorModals;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * The editor button Alfa product: opens the shop's products in a modal, found by name or SKU, with a link to its
 * categories, and the one chosen is put where the editor's cursor is as {alfaitem ID} or {alfacategory ID}, which the
 * content plugin plg_content_alfaitems shows as the product's card or the category's first products. A product or a
 * category is named by its id, which never changes; the modals show names, so nobody has to remember one. As Joomla's
 * own buttons: the modals are screens of the component in tmpl=component, whose rows send the token to the editor
 * through Joomla's modal-content-select script ({@see EditorModals}), and this plugin only builds the button.
 *
 * The button is offered on every editor of the administrator, since any text that runs the content plugins shows the
 * tokens (an article, a module that prepares its content, a product's or a category's text), to a user who may open
 * its modal: Joomla's access to Alfa Commerce and Alfa Commerce's permission to view products, the permissions the
 * modal's own screen asks.
 *
 * @since  2.3.0
 */
final class Alfaitems extends CMSPlugin implements SubscriberInterface
{
    /**
     * The button's picture in the editor's menu: a product's box.
     *
     * @since  2.3.0
     */
    private const ICON_SVG = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6"'
        . ' stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 20 7.5v9L12 20.5 4 16.5v-9z"/>'
        . '<path d="M4 7.5 12 11.5 20 7.5"/><path d="M12 11.5v9"/></svg>';

    /**
     * The events this plugin answers.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return ['onEditorButtonsSetup' => 'onEditorButtonsSetup'];
    }

    /**
     * Add the button to an editor's buttons, unless the editor's field leaves it out or the user may not open the
     * modal. A failure to build it leaves the editor without it and is logged.
     *
     * @param EditorButtonsSetupEvent $event The editor's buttons being set up.
     *
     * @since  2.3.0
     */
    public function onEditorButtonsSetup(EditorButtonsSetupEvent $event): void
    {
        if (\in_array($this->_name, $event->getDisabledButtons(), true)) {
            return;
        }

        try {
            $button = $this->button(editorId: $event->getEditorId());
        } catch (Throwable $e) {
            AlfaLog::register();
            Log::add(
                entry: sprintf('plg_editors-xtd_alfaitems: the Alfa product button was left out of an editor: %s', ErrorText::of(failure: $e)),
                priority: Log::WARNING,
                category: 'com_alfa.admin',
            );

            return;
        }

        if ($button !== null) {
            $event->getButtonsRegistry()->add($button);
        }
    }

    /**
     * The button for one editor, or null where it is not offered.
     *
     * @param string $editorId The editor's id; the modal's address names it, as Joomla's buttons do.
     *
     * @since  2.3.0
     */
    private function button(string $editorId): ?Button
    {
        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            return null;
        }

        $user = $app->getIdentity();

        if ($user === null || !$user->authorise(action: 'core.manage', assetname: 'com_alfa') || !AlfaHelper::mayOpenScreen(view: 'items', layout: 'modal', user: $user)) {
            return null;
        }

        $this->loadLanguage();

        return new Button(
            name: $this->_name,
            props: [
                'action' => 'modal',
                'link' => EditorModals::products(editor: $editorId),
                'text' => Text::_('PLG_EDITORS-XTD_ALFAITEMS_BUTTON'),
                'icon' => 'cube',
                'iconSVG' => self::ICON_SVG,
                // The plugin's whole name, as Joomla's buttons give it: an editor names a button's assets by it.
                'name' => $this->_type . '_' . $this->_name,
            ],
        );
    }
}

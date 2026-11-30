<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\EditorsXtd\Alfafields\Extension;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EditorModals;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Joomla\CMS\Editor\Button\Button;
use Joomla\CMS\Event\Editor\EditorButtonsSetupEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use Throwable;

/**
 * The editor button Product field: opens a modal of the shop's specification fields, and the field picked is put
 * where the editor's cursor is as a token, which the content plugin plg_content_alfafields shows as a product's values.
 * As Joomla's own Fields button: the modal is a screen of the component in tmpl=component, whose rows send the token
 * to the editor through Joomla's modal-content-select script, and this plugin only builds the button.
 *
 * The token names the product the text shows the values of. In a product's own texts it is the page's product,
 * {alfafield key}, and the modal shows that product's values beside each field. In a page section's body it is the
 * product of each page the section is drawn on, {alfafield key}, and the modal offers to name one product instead. In
 * any other text (a category's or a manufacturer's description, a Joomla article) there is no product of the page, so
 * the button opens the products first: the one chosen is named by its number, {alfafield key item=12}, and the modal
 * shows its values ({@see EditorModals}).
 *
 * The button is offered in the administrator where a text that runs the content plugins is written: a product's texts
 * (the product screen), a page section's body (its record on the Page sections screen), a category's and a
 * manufacturer's description (their screens) and a Joomla article. It is offered to a user who may open its modals:
 * Joomla's access to Alfa Commerce and Alfa Commerce's permission to view item fields, and in a text of no product the
 * permission to view products too, the permissions the modals' own screens ask.
 *
 * @since  2.3.0
 */
final class Alfafields extends CMSPlugin implements SubscriberInterface
{
    /**
     * The screens, as option.view, where the button is offered: the records of Alfa Commerce whose texts run the content
     * plugins (a product, a page section, a category, a manufacturer), and a Joomla article.
     *
     * @var list<string>
     *
     * @since  2.3.0
     */
    private const SCREENS = ['com_alfa.item', 'com_alfa.pagesection', 'com_alfa.category', 'com_alfa.manufacturer', 'com_content.article'];

    /**
     * The button's picture in the editor's menu: the Item Fields picture of Alfa Commerce's menu.
     *
     * @since  2.3.0
     */
    private const ICON_SVG = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6"'
        . ' stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/>'
        . '<circle cx="7.6" cy="9.2" r="1"/><path d="M10.8 9.2h6"/><circle cx="7.6" cy="14.8" r="1"/><path d="M10.8 14.8h6"/></svg>';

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
     * Add the button to an editor's buttons, unless the editor's field leaves it out, the screen writes no text that
     * runs the content plugins or the user may not open the modal. A failure to build it leaves the editor without it
     * and is logged.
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
                entry: sprintf('plg_editors-xtd_alfafields: the Product field button was left out of an editor: %s', ErrorText::of(failure: $e)),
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

        if (!$app->isClient('administrator') || !$this->writesPreparedText()) {
            return null;
        }

        $user = $app->getIdentity();

        if ($user === null || !$user->authorise(action: 'core.manage', assetname: 'com_alfa') || !AlfaHelper::mayOpenScreen(view: 'itemfields', layout: 'modal', user: $user)) {
            return null;
        }

        $screen = $this->screen();
        $ownProduct = \in_array($screen, [EditorModals::PRODUCT_SCREEN, EditorModals::SECTION_SCREEN], true);

        // A text of no product starts at the products, which its user must be able to open.
        if (!$ownProduct && !AlfaHelper::mayOpenScreen(view: 'items', layout: 'modal', user: $user)) {
            return null;
        }

        $this->loadLanguage();

        // On a product's own screen its texts show its values: the modal names it by the product being edited.
        $link = match ($screen) {
            EditorModals::PRODUCT_SCREEN => EditorModals::fields(screen: $screen, itemId: RequestScalar::int(input: $app->getInput(), name: 'id'), editor: $editorId),
            EditorModals::SECTION_SCREEN => EditorModals::fields(screen: $screen, itemId: 0, editor: $editorId),
            default => EditorModals::productsForFields(screen: $screen, editor: $editorId),
        };

        return new Button(
            name: $this->_name,
            props: [
                'action' => 'modal',
                'link' => $link,
                'text' => Text::_('PLG_EDITORS-XTD_ALFAFIELDS_BUTTON'),
                'icon' => 'list',
                'iconSVG' => self::ICON_SVG,
                // The plugin's whole name, as Joomla's buttons give it: an editor names a button's assets by it.
                'name' => $this->_type . '_' . $this->_name,
            ],
        );
    }

    /**
     * Whether the screen being drawn writes a text that runs the content plugins: a product, a page section, a category,
     * a manufacturer or a Joomla article ({@see self::SCREENS}).
     *
     * @since  2.3.0
     */
    private function writesPreparedText(): bool
    {
        return \in_array($this->screen(), self::SCREENS, true);
    }

    /**
     * The screen being drawn, as option.view.
     *
     * @since  2.3.0
     */
    private function screen(): string
    {
        $input = $this->getApplication()->getInput();

        return RequestScalar::cmd(input: $input, name: 'option') . '.' . RequestScalar::cmd(input: $input, name: 'view');
    }
}

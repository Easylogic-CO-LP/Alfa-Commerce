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
 * The editor's buttons of Alfa Commerce, set up for every editor of the administrator by the Alfa Commerce system
 * plugin ({@see self::setup()}). Each opens a modal of the component whose rows put a variable where the editor's
 * cursor is ({@see EditorModals}), as Joomla's own buttons do:
 *
 *   Product field   the shop's fields: {afield 3}, with show=value or show=label, and item=12 in a text of no product
 *                   (the products are offered first there); offered where a text that runs the content plugins is
 *                   written: a product's texts, a page section's body, a category's or a manufacturer's description, a
 *                   Joomla article
 *   Alfa product    the products and their variants, {aitem 12} or {aitem 12 variant=17}, and the categories,
 *                   {acategory 5} with how many products and in which order; offered on every editor
 *
 * A button is offered to a user who may open its modal (Joomla's access to Alfa Commerce and the permission to view
 * what the modal lists), and left out where the editor's field leaves out a button of its name (alfafield, alfaitem).
 *
 * @since  2.3.0
 */
final class EditorButtons
{
    /** The Product field button's name. */
    public const FIELD = 'alfafield';

    /** The Alfa product button's name. */
    public const PRODUCT = 'alfaitem';

    /**
     * The screens, as option.view, where the Product field button is offered: the records of Alfa Commerce whose texts
     * run the content plugins (a product, a page section, a category, a manufacturer), and a Joomla article.
     *
     * @var list<string>
     *
     * @since  2.3.0
     */
    private const FIELD_SCREENS = [
        EditorModals::PRODUCT_SCREEN,
        EditorModals::SECTION_SCREEN,
        'com_alfa.category',
        'com_alfa.manufacturer',
        'com_content.article',
    ];

    /**
     * The Product field button's picture: the Item Fields picture of Alfa Commerce's menu.
     *
     * @since  2.3.0
     */
    private const FIELD_SVG = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6"'
        . ' stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="4.5" width="17" height="15" rx="2.2"/>'
        . '<circle cx="7.6" cy="9.2" r="1"/><path d="M10.8 9.2h6"/><circle cx="7.6" cy="14.8" r="1"/><path d="M10.8 14.8h6"/></svg>';

    /**
     * The Alfa product button's picture: a product's box.
     *
     * @since  2.3.0
     */
    private const PRODUCT_SVG = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.6"'
        . ' stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 20 7.5v9L12 20.5 4 16.5v-9z"/>'
        . '<path d="M4 7.5 12 11.5 20 7.5"/><path d="M12 11.5v9"/></svg>';

    /**
     * Add the buttons to an editor's buttons, each where it is offered. A failure to build them leaves the editor
     * without them and is logged.
     *
     * @param EditorButtonsSetupEvent $event The editor's buttons being set up.
     *
     * @since  2.3.0
     */
    public static function setup(EditorButtonsSetupEvent $event): void
    {
        try {
            foreach (self::buttons(editorId: $event->getEditorId(), disabled: $event->getDisabledButtons()) as $button) {
                $event->getButtonsRegistry()->add($button);
            }
        } catch (Throwable $e) {
            AlfaLog::register();
            Log::add(
                entry: sprintf('Alfa Commerce: the editor buttons were left out of an editor: %s', ErrorText::of(failure: $e)),
                priority: Log::WARNING,
                category: 'com_alfa.admin',
            );
        }
    }

    /**
     * The buttons for one editor.
     *
     * @param string $editorId The editor's id; the modals' addresses name it, as Joomla's buttons do.
     * @param list<string> $disabled The buttons the editor's field leaves out.
     *
     * @return list<Button>
     *
     * @since  2.3.0
     */
    private static function buttons(string $editorId, array $disabled): array
    {
        $app = Factory::getApplication();

        if (!$app->isClient('administrator')) {
            return [];
        }

        $user = $app->getIdentity();

        if ($user === null || !$user->authorise(action: 'core.manage', assetname: 'com_alfa')) {
            return [];
        }

        $input = $app->getInput();
        $screen = RequestScalar::cmd(input: $input, name: 'option') . '.' . RequestScalar::cmd(input: $input, name: 'view');
        $mayProducts = AlfaHelper::mayOpenScreen(view: 'items', layout: 'modal', user: $user);
        $buttons = [];

        $app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);

        if (
            !\in_array(self::FIELD, $disabled, true)
            && \in_array($screen, self::FIELD_SCREENS, true)
            && AlfaHelper::mayOpenScreen(view: 'itemfields', layout: 'modal', user: $user)
        ) {
            // A text of no product starts at the products, which its user must be able to open.
            $link = match ($screen) {
                EditorModals::PRODUCT_SCREEN => EditorModals::fields(screen: $screen, itemId: RequestScalar::int(input: $input, name: 'id'), editor: $editorId),
                EditorModals::SECTION_SCREEN => EditorModals::fields(screen: $screen, itemId: 0, editor: $editorId),
                default => $mayProducts ? EditorModals::productsForFields(screen: $screen, editor: $editorId) : '',
            };

            if ($link !== '') {
                $buttons[] = self::button(name: self::FIELD, link: $link, text: Text::_('COM_ALFA_EDITOR_BUTTON_FIELD'), icon: 'list', svg: self::FIELD_SVG);
            }
        }

        if (!\in_array(self::PRODUCT, $disabled, true) && $mayProducts) {
            $buttons[] = self::button(name: self::PRODUCT, link: EditorModals::products(editor: $editorId), text: Text::_('COM_ALFA_EDITOR_BUTTON_PRODUCT'), icon: 'cube', svg: self::PRODUCT_SVG);
        }

        return $buttons;
    }

    /**
     * One button that opens a modal.
     *
     * @param string $name The button's name.
     * @param string $link The modal's address.
     * @param string $text The button's words.
     * @param string $icon Joomla's icon of the button.
     * @param string $svg Its picture in the editor's menu.
     *
     * @since  2.3.0
     */
    private static function button(string $name, string $link, string $text, string $icon, string $svg): Button
    {
        return new Button(
            name: $name,
            props: [
                'action' => 'modal',
                'link' => $link,
                'text' => $text,
                'icon' => $icon,
                'iconSVG' => $svg,
                'name' => $name,
            ],
        );
    }
}

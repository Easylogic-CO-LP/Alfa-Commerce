<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\EditorButtons;
use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

/**
 * The Variables panel beside a page section's editor (the layout pagesection.variables): the variables a click puts
 * where the editor's cursor is, the fields among them those that apply to the section's categories as the form holds
 * them. It posts nothing; the form asks for its fields again when the categories change (the task
 * pagesection.variables).
 *
 *   <field name="variables" type="sectionvariables" editor_field="body" filter="unset" ... />
 *
 * editor_field names the form's editor the variables go into, a MultilingualEditor (one editor per language).
 *
 * @since  2.3.0
 */
class SectionvariablesField extends FormField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Sectionvariables';

    /**
     * The data of the panel's fields (the layout pagesection.variables_fields) for a section of these categories.
     *
     * @param list<int> $categories The section's categories.
     * @param bool $withSubcategories Whether they reach their subcategories.
     *
     * @return array{fields: list<array{id: int, name: string, informational: bool}>, scoped: bool}
     *
     * @since  2.3.0
     */
    public static function fieldsData(array $categories, bool $withSubcategories): array
    {
        $categories = array_values(array_filter(array_map('intval', $categories), static fn (int $id): bool => $id > 0));

        return [
            'fields' => SectionVariables::fields(db: Factory::getContainer()->get(DatabaseInterface::class), categories: $categories, withSubcategories: $withSubcategories),
            'scoped' => $categories !== [],
        ];
    }

    /**
     * The panel, drawn by the layout pagesection.variables with the script that keeps it in step with the form.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $user = Factory::getApplication()->getIdentity();
        $editor = $this->formControl . '_' . (string) ($this->element['editor_field'] ?? 'body');
        $pickers = [];

        // The window of the editor's Alfa Commerce button, opened on its Products, its Categories or its Manufacturers tab.
        $tabs = (new EditorWindow(screen: EditorWindow::SECTION_SCREEN, editor: $editor))->tabs(user: $user);
        $openers = [
            EditorWindow::TAB_PRODUCTS => ['COM_ALFA_PAGESECTION_VARIABLES_PICK_PRODUCT', 'cube'],
            EditorWindow::TAB_CATEGORIES => ['COM_ALFA_PAGESECTION_VARIABLES_PICK_CATEGORY', 'folder'],
            EditorWindow::TAB_MANUFACTURERS => ['COM_ALFA_PAGESECTION_VARIABLES_PICK_MANUFACTURER', 'briefcase'],
        ];

        foreach ($openers as $tab => [$key, $icon]) {
            if (isset($tabs[$tab])) {
                $pickers[] = ['text' => Text::_($key), 'icon' => $icon, 'src' => Uri::base(true) . '/' . $tabs[$tab], 'action' => EditorButtons::ACTION];
            }
        }

        WebApp::of(Factory::getApplication())->getDocument()->getWebAssetManager()
            ->useScript('com_alfa.editor-button')
            ->useScript('com_alfa.section-variables')
            ->useStyle('com_alfa.section-variables');
        Text::script('COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED');

        return LayoutHelper::render('pagesection.variables', [
            'id' => $this->id,
            'editor' => $editor,
            'isNew' => (int) $this->form->getValue('id') <= 0,
            'fields' => self::fieldsData(
                categories: (array) $this->form->getValue('categories'),
                withSubcategories: (string) ($this->form->getValue('with_subcategories') ?? '1') !== '0',
            ),
            'payments' => SectionVariables::methods(db: $db, variable: TextTokens::PAYMENT),
            'shipments' => SectionVariables::methods(db: $db, variable: TextTokens::SHIPPING),
            'pickers' => $pickers,
            'refresh' => Route::_('index.php?option=com_alfa&task=pagesection.variables', false),
        ], null, ['component' => 'com_alfa', 'client' => 1]);
    }

    /**
     * No label of its own: the panel carries its heading.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getLabel()
    {
        return '';
    }
}

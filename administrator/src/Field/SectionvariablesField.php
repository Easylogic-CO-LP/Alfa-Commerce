<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SectionVariables;
use Alfa\Component\Alfa\Administrator\Service\Catalog\TextTokens;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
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
 * The same panel beside the editor of each row of a product's Sections tab (scope="product"), closed until opened: the
 * fields among them those of the product's categories (its main one, its others, and the categories above them), which
 * the rows' subform hands it (ItemsectionsField, the attribute categories); a click puts the variable in that row's
 * editor, in its open language tab, in a row added with + or moved too. The product's form asks for its fields again
 * when the product's categories change (the task item.sectionvariables). The panel's data is read once in a request for
 * all the rows.
 *
 *   <field name="variables" type="sectionvariables" scope="product" editor_field="body" filter="unset" ... />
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
     * The scope of the panel of a product's own sections.
     *
     * @var string
     * @since  2.3.0
     */
    public const PRODUCT = 'product';

    /**
     * The panel's data read in this request, by its scope and categories: the rows of a product share it.
     *
     * @var array<string, array>
     * @since  2.3.0
     */
    private static array $read = [];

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
     * The data of the panel's fields for a product's own sections: the fields a product of these categories carries,
     * those of every category and those of its categories and the categories above them, never those of the categories
     * below, under the words of a product.
     *
     * @param list<int> $categories The product's categories.
     *
     * @return array{fields: list<array{id: int, name: string, informational: bool}>, scoped: bool, note: string}
     *
     * @since  2.3.0
     */
    public static function productFieldsData(array $categories): array
    {
        $data = self::fieldsData(categories: $categories, withSubcategories: false);
        $data['note'] = $data['scoped'] ? 'COM_ALFA_ITEM_SECTION_VARIABLES_FIELDS_SCOPED' : 'COM_ALFA_ITEM_SECTION_VARIABLES_FIELDS_ALL';

        return $data;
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
        $editorField = (string) ($this->element['editor_field'] ?? 'body');
        $product = (string) ($this->element['scope'] ?? '') === self::PRODUCT;

        // The field also renders outside the component (the Options screen, a plugin's or a module's form), where
        // the component's asset registry is not read yet.
        $assets = WebApp::of(Factory::getApplication())->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useScript('com_alfa.section-variables')
            ->useStyle('com_alfa.section-variables');
        Text::script($product ? 'COM_ALFA_ITEM_SECTION_VARIABLES_REFRESH_FAILED' : 'COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED');

        if ($product) {
            $categories = array_map('intval', explode(',', (string) ($this->element['categories'] ?? '')));
            $data = self::$read[self::PRODUCT . ':' . implode(',', $categories)] ??= self::read(fields: self::productFieldsData(categories: $categories));

            return LayoutHelper::render('pagesection.variables', $data + [
                'id' => '',
                'scope' => self::PRODUCT,
                'editor' => '',
                'editorField' => $editorField,
                'isNew' => false,
                'collapsed' => true,
                'help' => 'COM_ALFA_ITEM_SECTION_VARIABLES_HELP',
                'refresh' => Route::_('index.php?option=com_alfa&task=item.sectionvariables', false),
            ], null, ['component' => 'com_alfa', 'client' => 1]);
        }

        return LayoutHelper::render('pagesection.variables', self::read(fields: self::fieldsData(
            categories: (array) $this->form->getValue('categories'),
            withSubcategories: (string) ($this->form->getValue('with_subcategories') ?? '1') !== '0',
        )) + [
            'id' => $this->id,
            'scope' => 'section',
            'editor' => $this->formControl . '_' . $editorField,
            'editorField' => $editorField,
            'isNew' => (int) $this->form->getValue('id') <= 0,
            'collapsed' => false,
            'help' => 'COM_ALFA_PAGESECTION_VARIABLES_HELP',
            'refresh' => Route::_('index.php?option=com_alfa&task=pagesection.variables', false),
        ], null, ['component' => 'com_alfa', 'client' => 1]);
    }

    /**
     * The panel's lists: its fields as given, and the published payment and shipping methods.
     *
     * @param array $fields The data of the layout pagesection.variables_fields.
     *
     * @return array{fields: array, payments: list<array{id: int, name: string, show_on_product: bool}>, shipments: list<array{id: int, name: string, show_on_product: bool}>}
     *
     * @since  2.3.0
     */
    private static function read(array $fields): array
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return [
            'fields' => $fields,
            'payments' => SectionVariables::methods(db: $db, variable: TextTokens::PAYMENT),
            'shipments' => SectionVariables::methods(db: $db, variable: TextTokens::SHIPPING),
        ];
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

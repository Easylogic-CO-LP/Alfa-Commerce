<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\Form;

/**
 * A product's sections of its own (its Sections tab): Joomla's repeatable subform, whose rows each hold the Variables
 * panel of the page section screen (SectionvariablesField, scope="product") beside their editor, as that screen lays
 * them out (section-variables.css). A row's form knows only
 * its row, so this field hands each row, and the template a new row is made from, the product's categories as the
 * product's form holds them (its main category and its other ones): the panel offers the fields of those categories.
 *
 *   <field name="sections" type="itemsections" multiple="true" layout="joomla.form.field.subform.repeatable" ...>
 *       <form> ... <field name="variables" type="sectionvariables" scope="product" editor_field="body" .../> </form>
 *   </field>
 *
 * @since  2.3.0
 */
class ItemsectionsField extends SubformField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Itemsections';

    /**
     * The template of a new row, with the product's categories handed to its Variables panel.
     *
     * @return Form
     *
     * @since  2.3.0
     */
    public function loadSubForm()
    {
        return $this->withCategories(parent::loadSubForm());
    }

    /**
     * The rows, each with the product's categories handed to its Variables panel.
     *
     * @param Form $subForm The row's template.
     *
     * @return Form[]
     *
     * @since  2.3.0
     */
    protected function loadSubFormData(Form $subForm)
    {
        return array_map(fn (Form $row): Form => $this->withCategories($row), parent::loadSubFormData($subForm));
    }

    /**
     * The product's categories as its form holds them: its main category first, then its other ones, each once.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public function productCategories(): array
    {
        $ids = array_map('intval', array_merge([$this->form->getValue('id_category_default')], (array) $this->form->getValue('categories')));

        return array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /**
     * A row's form with the product's categories on its Variables panel.
     *
     * @param Form $row The row's form, or the template's.
     *
     * @since  2.3.0
     */
    private function withCategories(Form $row): Form
    {
        $row->setFieldAttribute('variables', 'categories', implode(',', $this->productCategories()));

        return $row;
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\Registry\Registry;
use SimpleXMLElement;

/**
 * A list of products on a discount rule (its product scope, its excluded products): Joomla's repeatable subform of
 * discount_item.xml rows, a product picker and its variant a row (the whole product, or one of its current variants:
 * {@see DiscountVariantField}), added and removed as any subform's rows and drawn by Joomla's own table layout. Its
 * value, read and saved, is a list of units {item_id, combination_id}, combination_id null for the whole product
 * (DiscountUnits): the form posts rows, a REST body or a write built in code gives units or product ids, and this field
 * reads them all (DiscountUnits::parse()); the form is shown the units as rows. A row left empty names nothing and is
 * dropped.
 *
 * @since  2.3.0
 */
class DiscountItemsField extends SubformField
{
    /**
     * The form field type.
     *
     * @var string
     *
     * @since  2.3.0
     */
    protected $type = 'DiscountItems';

    /**
     * A row's form.
     *
     * @since  2.3.0
     */
    public const ROW_FORM = 'administrator/components/com_alfa/forms/discount_item.xml';

    /**
     * The rows: a repeatable subform of discount_item.xml.
     *
     * @param SimpleXMLElement $element The field's XML element.
     * @param mixed $value The record's units, or the posted rows.
     * @param string|null $group The field's group.
     *
     * @since  2.3.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        $element['multiple'] = 'true';
        $element['formsource'] = self::ROW_FORM;
        $element['buttons'] = 'add,remove';

        if ((string) $element['layout'] === '') {
            $element['layout'] = 'joomla.form.field.subform.repeatable-table';
        }

        if (!parent::setup($element, $value, $group)) {
            return false;
        }

        // Each unit as its row binds it: the whole product is the variant select's empty choice.
        $this->value = array_map(
            static fn (array $unit): array => ['item_id' => $unit['item_id'], 'combination_id' => $unit['combination_id'] ?? ''],
            DiscountUnits::parse(value: $this->value),
        );

        return true;
    }

    /**
     * The units the value names, whichever way they came.
     *
     * @param mixed $value The posted value.
     * @param string|null $group The field's group.
     * @param Registry|null $input The whole form's data.
     *
     * @return list<array{item_id: int, combination_id: int|null}>
     *
     * @since  2.3.0
     */
    public function filter($value, $group = null, ?Registry $input = null)
    {
        return DiscountUnits::parse(value: $value);
    }
}

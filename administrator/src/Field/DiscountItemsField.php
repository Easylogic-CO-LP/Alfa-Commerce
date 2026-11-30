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
 * A list of products on a discount rule (its product scope, its excluded products) or on a tax rule (its product
 * scope): Joomla's repeatable subform, one row a product, added and removed as any subform's rows and drawn by Joomla's
 * own table layout.
 *
 * On a discount a row names the product whole or one of its current variants (discount_item.xml: the product picker
 * and {@see DiscountVariantField}), and the value, read and saved, is a list of units {item_id, combination_id},
 * combination_id null for the whole product (DiscountUnits). On a tax (variants="false") a row names a product
 * (tax_item.xml), and the value is a list of product ids, the shape every other scope part has. The form posts rows, a
 * REST body or a write built in code gives units or product ids, and this field reads them all
 * (DiscountUnits::parse()); the form is shown the value as rows. A row left empty names nothing and is dropped.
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
     * A discount's row: a product and its variant.
     *
     * @since  2.3.0
     */
    public const ROW_FORM = 'administrator/components/com_alfa/forms/discount_item.xml';

    /**
     * A tax's row: a product.
     *
     * @since  2.3.0
     */
    public const PRODUCT_ROW_FORM = 'administrator/components/com_alfa/forms/tax_item.xml';

    /**
     * Whether a row may name one variant of its product (a discount's lists); false (the attribute variants="false")
     * names whole products only.
     *
     * @var bool
     *
     * @since  2.3.0
     */
    protected bool $variants = true;

    /**
     * The rows: a repeatable subform of the row form of the list's kind.
     *
     * @param SimpleXMLElement $element The field's XML element.
     * @param mixed $value The record's units or product ids, or the posted rows.
     * @param string|null $group The field's group.
     *
     * @since  2.3.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        $this->variants = (string) $element['variants'] !== 'false';
        $element['multiple'] = 'true';
        $element['formsource'] = $this->variants ? self::ROW_FORM : self::PRODUCT_ROW_FORM;
        $element['buttons'] = 'add,remove';

        if ((string) $element['layout'] === '') {
            $element['layout'] = 'joomla.form.field.subform.repeatable-table';
        }

        if (!parent::setup($element, $value, $group)) {
            return false;
        }

        $units = DiscountUnits::parse(value: $this->value);

        // Each unit or product as its row binds it: the whole product is the variant select's empty choice.
        $this->value = $this->variants
            ? array_map(static fn (array $unit): array => ['item_id' => $unit['item_id'], 'combination_id' => $unit['combination_id'] ?? ''], $units)
            : array_map(static fn (int $id): array => ['item_id' => $id], self::productIds(units: $units));

        return true;
    }

    /**
     * The units, or on a tax the product ids, the value names, whichever way they came.
     *
     * @param mixed $value The posted value.
     * @param string|null $group The field's group.
     * @param Registry|null $input The whole form's data.
     *
     * @return list<array{item_id: int, combination_id: int|null}>|list<int>
     *
     * @since  2.3.0
     */
    public function filter($value, $group = null, ?Registry $input = null)
    {
        $units = DiscountUnits::parse(value: $value);

        return $this->variants ? $units : self::productIds(units: $units);
    }

    /**
     * The products some units name, each once, in their order.
     *
     * @param list<array{item_id: int, combination_id: int|null}> $units The units.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    private static function productIds(array $units): array
    {
        return array_values(array_unique(array_map(static fn (array $unit): int => $unit['item_id'], $units)));
    }
}

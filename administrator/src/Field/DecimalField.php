<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

defined('_JEXEC') or die;

use Joomla\CMS\Form\Field\NumberField;
use SimpleXMLElement;

/**
 * A number with decimals: an amount of money, a measure, a rate.
 *
 *     <field name="cost" type="decimal" min="0" step="any"
 *            addfieldprefix="Alfa\Component\Alfa\Administrator\Field" label="..."/>
 *
 * Joomla's number field reads its step as a number: step="any" becomes 0, which it draws as no step at all, and the
 * browser then takes only the whole steps of 1 from the minimum. From min="0" it refuses 5.25; from min="0.01" it
 * refuses 0 and every whole amount too. This field keeps step="any", its step when none is given, so every number
 * from the minimum up passes; a step given as a number (step="0.001") is drawn as it is written. The input asks a
 * phone for the keyboard with a decimal point, and shows the value as the exact text it holds (form/field/decimal).
 *
 * @since  3.0.0
 */
class DecimalField extends NumberField
{
    /**
     * The form field type.
     *
     * @var string
     *
     * @since  3.0.0
     */
    protected $type = 'Decimal';

    /**
     * The layout: the number input, its value as text.
     *
     * @var string
     *
     * @since  3.0.0
     */
    protected $layout = 'form.field.decimal';

    /**
     * The step as the form wrote it: "any", or a number kept as its text.
     *
     * @since  3.0.0
     */
    private string $stepText = 'any';

    /**
     * Joomla's setup, the step kept as the form wrote it.
     *
     * @param SimpleXMLElement $element The field's element.
     * @param mixed $value The value.
     * @param string|null $group The group.
     *
     * @since  3.0.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        $return = parent::setup($element, $value, $group);

        if ($return) {
            $step = trim((string) ($element['step'] ?? ''));
            $this->stepText = $step !== '' && is_numeric($step) && (float) $step > 0 ? $step : 'any';
        }

        return $return;
    }

    /**
     * The renderer of com_alfa's layout, whichever component the page that draws the form is: the template's
     * html/layouts/com_alfa first, then the component's layouts.
     *
     * @param string $layoutId The layout.
     *
     * @since  3.0.0
     */
    protected function getRenderer($layoutId = 'default')
    {
        $renderer = parent::getRenderer($layoutId);
        $renderer->setComponent('com_alfa');
        $renderer->setClient('admin');

        return $renderer;
    }

    /**
     * The number input's data, its step the form's own.
     *
     * @return array
     *
     * @since  3.0.0
     */
    protected function getLayoutData()
    {
        $data = parent::getLayoutData();
        $data['step'] = $this->stepText;

        return $data;
    }
}

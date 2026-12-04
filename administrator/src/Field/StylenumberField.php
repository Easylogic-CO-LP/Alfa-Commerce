<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\Traits\HasCssVariablesTrait;
use Joomla\CMS\Form\Field\NumberField;

/**
 * Joomla's number field for a style setting (a rounding, a space), with the CSS variables it stands for on a line under
 * its description ({@see HasCssVariablesTrait}): type="Stylenumber" cssvariables="--name".
 *
 * @since  2.3.0
 */
class StylenumberField extends NumberField
{
    use HasCssVariablesTrait;

    /**
     * The form field type.
     *
     * @var string
     * @since 2.3.0
     */
    protected $type = 'Stylenumber';
}

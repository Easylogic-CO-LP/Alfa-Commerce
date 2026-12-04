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
use Joomla\CMS\Form\Field\ColorField;

/**
 * Joomla's colour field for a style setting, with the CSS variables it stands for on a line under its description
 * ({@see HasCssVariablesTrait}): type="Stylecolor" cssvariables="--name".
 *
 * @since  2.3.0
 */
class StylecolorField extends ColorField
{
    use HasCssVariablesTrait;

    /**
     * The form field type.
     *
     * @var string
     * @since 2.3.0
     */
    protected $type = 'Stylecolor';
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\ItemFields\FieldPlacement;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * The places of the product page an item field can be shown at: the XML's own options first, then each
 * {@see FieldPlacement} in its order, by its name. With validate="options" the save refuses any other value.
 *
 *   <field name="placement" type="fieldplacement" default="specifications" validate="options" ... />
 *
 * @since  2.3.0
 */
class FieldplacementField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Fieldplacement';

    /**
     * The options: the XML's, then the placements.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();

        foreach (FieldPlacement::cases() as $placement) {
            $options[] = HTMLHelper::_('select.option', $placement->value, Text::_($placement->text()));
        }

        return $options;
    }
}

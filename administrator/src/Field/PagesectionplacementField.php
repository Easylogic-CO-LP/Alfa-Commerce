<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionPlacement;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * The places of the product page a section can be shown at: the XML's own options first, then each
 * {@see PageSectionPlacement} in its order, by its name. With validate="options" the save refuses any other value.
 *
 *   <field name="placement" type="pagesectionplacement" default="sections" validate="options" ... />
 *
 * @since  2.3.0
 */
class PagesectionplacementField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Pagesectionplacement';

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

        foreach (PageSectionPlacement::cases() as $placement) {
            $options[] = HTMLHelper::_('select.option', $placement->value, Text::_($placement->text()));
        }

        return $options;
    }
}

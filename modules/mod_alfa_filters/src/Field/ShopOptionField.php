<?php
/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaFilters\Site\Field;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;

defined('_JEXEC') or die;

/**
 * A module setting that follows one of the shop's Options until the module chooses its own: Joomla's Use Global
 * pattern, its first choice "Use Global (Show)" naming what the Options hold now, then the field's own choices. Empty
 * (Use Global) is the default. Joomla's own useglobal reads the settings of the screen's component, Modules, so it
 * cannot name the shop's; this field reads com_alfa's setting named by shopoption, shopdefault where the Options were
 * never saved.
 *
 *   <field name="show_discount" type="ShopOption" shopoption="discount_filter" shopdefault="1" default="">
 *       <option value="1">JSHOW</option>
 *       <option value="0">JHIDE</option>
 *   </field>
 *
 * @since  2.3.0
 */
class ShopOptionField extends ListField
{
    /**
     * Field type id: must match the filename and the XML `type` attribute.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'ShopOption';

    /**
     * The field's choices after Use Global, which names the choice the Options hold now.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    protected function getOptions(): array
    {
        $options = parent::getOptions();
        $held = (string) ComponentHelper::getParams('com_alfa')->get((string) $this->element['shopoption'], (string) $this->element['shopdefault']);
        $global = (object) ['value' => '', 'text' => Text::_('JGLOBAL_USE_GLOBAL')];

        foreach ($options as $option) {
            if ($held !== '' && (string) $option->value === $held) {
                $global->text = Text::sprintf('JGLOBAL_USE_GLOBAL_VALUE', $option->text);

                break;
            }
        }

        array_unshift($options, $global);

        return $options;
    }
}

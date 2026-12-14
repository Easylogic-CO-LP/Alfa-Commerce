<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Module\AlfaFilters\Site\Field;

use Alfa\Component\Alfa\Administrator\Field\InheritsGlobalParam;
use Joomla\CMS\Form\Field\ListField;

defined('_JEXEC') or die;

/**
 * A module setting that follows one of the shop's Options until the module chooses its own: Joomla's Use Global
 * pattern on the component's one base for it (InheritsGlobalParam, the shop's listing settings' too), its first choice
 * "Use Global (Show)" naming what the Options hold now, the Options form's default where they were never saved, then
 * the field's own choices. Empty (Use Global) is the default. Joomla's own useglobal reads the settings of the screen's
 * component, Modules, so it cannot name the shop's; globalparam names the shop's setting.
 *
 *   <field name="show_discount" type="ShopOption" globalparam="discount_filter" default="">
 *       <option value="1">JSHOW</option>
 *       <option value="0">JHIDE</option>
 *   </field>
 *
 * @since  3.0.0
 */
class ShopOptionField extends ListField
{
    use InheritsGlobalParam;

    /**
     * Field type id: must match the filename and the XML `type` attribute.
     *
     * @var string
     * @since  3.0.0
     */
    protected $type = 'ShopOption';

    /**
     * The field's choices after Use Global, which names the choice the Options hold now.
     *
     * @return object[]
     *
     * @since  3.0.0
     */
    protected function getOptions(): array
    {
        $options = parent::getOptions();
        array_unshift($options, $this->inheritOption($options));

        return $options;
    }
}

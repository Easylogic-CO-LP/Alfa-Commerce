<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\AlfaFormFields\Choice\Field;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Plugin\AlfaFormFields\Choice\Field\Traits\HasGroupCaptionTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\CheckboxesField;

defined('_JEXEC') or die;

// Multi-select button group. Same DB semantics as checkboxes: value is an
// array. Min/max are stamped onto the element in prepareDom and read by both
// the layout (for the live hint) and ChoiceRule (for server validation).
class ButtonmultiField extends CheckboxesField
{
    use HasGroupCaptionTrait;

    protected $type = 'Buttonmulti';
    protected $layout = 'layouts.buttonmulti';

    public function getLayoutPaths(): array
    {
        $app = WebApp::of(Factory::getApplication());

        $template = $app->getTemplate();

        return array_merge(
            [
                JPATH_THEMES . '/' . $template . '/html/plg_alfa-form-fields_choice',
                JPATH_PLUGINS . '/alfa-form-fields/choice/tmpl',
            ],
            parent::getLayoutPaths(),
        );
    }

    protected function getLayoutData()
    {
        $data = parent::getLayoutData();
        $data['variant'] = (string) ($this->element['button_style'] ?: 'solid');
        $data['layoutMode'] = (string) ($this->element['layout_mode'] ?: 'vertical');
        $data['minSelections'] = (int) ($this->element['data-min-selections'] ?: 0);
        $data['maxSelections'] = (int) ($this->element['data-max-selections'] ?: 0);

        return $data;
    }
}

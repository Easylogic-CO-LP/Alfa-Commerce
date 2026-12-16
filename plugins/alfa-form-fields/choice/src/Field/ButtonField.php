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
use Joomla\CMS\Form\Field\RadioField;

defined('_JEXEC') or die;

// Single-select button group. Same DB semantics as a radio; only the visual
// layout differs. The variant (solid / chip / pill / outline) is read from
// the element's button_style attribute and forwarded to the layout.
class ButtonField extends RadioField
{
    use HasGroupCaptionTrait;

    protected $type = 'Button';
    protected $layout = 'layouts.button';

    // Template plg-tmpl override + plugin tmpl, then parent's defaults
    // (template html/layouts, JPATH_ROOT/layouts, any layoutIncludePath attr).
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

        return $data;
    }
}

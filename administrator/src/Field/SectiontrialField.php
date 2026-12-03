<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/**
 * A page section's Try on a product (the layout pagesection.try): the button that asks whether the product and the
 * visitor chosen above it are shown the section as the form holds it, and the box its answer is put in (the task
 * pagesection.trial, the layout pagesection.trial). It posts nothing with the section.
 *
 *   <field name="trial" type="sectiontrial" editor_field="body" filter="unset" ... />
 *
 * editor_field names the form's editor of the section's text, whose texts are posted as each editor holds them.
 *
 * @since  2.3.0
 */
class SectiontrialField extends FormField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Sectiontrial';

    /**
     * The button and the answer's box, with the script that asks.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        WebApp::of(Factory::getApplication())->getDocument()->getWebAssetManager()->useScript('com_alfa.section-trial');
        Text::script('COM_ALFA_PAGESECTION_TRIAL_FAILED');

        return LayoutHelper::render('pagesection.try', [
            'editor' => $this->formControl . '_' . (string) ($this->element['editor_field'] ?? 'body'),
            'address' => Route::_('index.php?option=com_alfa&task=pagesection.trial', false),
            'token' => Session::getFormToken(),
        ], null, ['component' => 'com_alfa', 'client' => 1]);
    }

    /**
     * No label of its own: the button says what it does.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getLabel()
    {
        return '';
    }
}

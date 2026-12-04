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
 * A page section's Try on a product, above its editor: the button (the layout pagesection.try_open) that opens the
 * trial's popup (the layout pagesection.try, which the edit screen draws after its form, with the product, the
 * visitor and the language in it), as the order status e-mail's Preview opens its own. The popup asks the task
 * pagesection.trial whether the product's page shows the section as the form holds it, in the language chosen
 * (SectiontriallanguageField), which starts on the editor tab open when the button was pressed; its answer is the
 * layout pagesection.trial. It posts nothing with the section.
 *
 *   <field name="trial" type="sectiontrial" editor_field="body" filter="unset" ... />
 *
 * editor_field names the form's editor of the section's text, whose texts are posted as each editor holds them, and
 * whose open language tab is the popup's language at first.
 *
 *   The editor on its English tab, Try on a product   -> the popup's Language is English
 *
 * @since  2.3.0
 */
class SectiontrialField extends FormField
{
    /**
     * The popup's id, the edit screen's and the button's.
     *
     * @since  2.3.0
     */
    public const POPUP = 'alfaSectionTrial';

    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Sectiontrial';

    /**
     * The button that opens the popup, with what the popup's script asks with: the editor, the task's address and
     * the form's token.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        // The field also renders outside the component (the Options screen, a plugin's or a module's form), where
        // the component's asset registry is not read yet.
        $assets = WebApp::of(Factory::getApplication())->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useScript('com_alfa.section-trial');
        Text::script('COM_ALFA_PAGESECTION_TRIAL_FAILED');

        return LayoutHelper::render('pagesection.try_open', [
            'popup' => self::POPUP,
            'editor' => $this->formControl . '_' . (string) ($this->element['editor_field'] ?? 'body'),
            'address' => Route::_('index.php?option=com_alfa&task=pagesection.trial', false),
            'token' => Session::getFormToken(),
        ], null, ['component' => 'com_alfa', 'client' => 1]);
    }

    /**
     * No label: the button says what it does.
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

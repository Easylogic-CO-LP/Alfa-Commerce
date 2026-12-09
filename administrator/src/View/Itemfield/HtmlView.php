<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Itemfield;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Toolbar\CloseButton;
use Alfa\Component\Alfa\Administrator\View\AlfaFormView as FormView;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for a single item-field definition, including its inline value
 * pool (Values tab): every value, its translations and the type plugin's
 * per-value config are managed on this one screen; no separate values view.
 * Pricing and value-pair logic live with the ITEM (wizard + combinations).
 *
 * @since  2.0.0
 */
class HtmlView extends FormView
{
    /**
     * The admin-contract entity a plugin targets with $context->targets('itemfield').
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'itemfield';

    /**
     * Prepare the view: the form's control field for the task. The Values tab is the form's own subform. The window's
     * end page (modalreturn) draws no form.
     *
     * @return void
     *
     * @since  2.0.0
     */
    protected function initializeView()
    {
        parent::initializeView();

        if ($this->getLayout() === 'modalreturn') {
            return;
        }

        // Add form control fields
        $this->form
            ->addControlField('task', '');
    }

    /**
     * Build the edit toolbar according to the current user permissions. In a window (the modal layout) the form ends
     * with Save or Close, which close the window: no Save & New. The window's end page has no toolbar.
     *
     * @return void
     *
     * @since  2.0.0
     */
    protected function addToolbar()
    {
        if ($this->getLayout() === 'modalreturn') {
            return;
        }

        $inModal = $this->getLayout() === 'modal';

        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user = $this->getCurrentUser();
        $userId = $user->id;
        $checkedOut = !(\is_null($this->item->checked_out) || $this->item->checked_out == $userId);

        $canCreate = AlfaHelper::can(section: 'itemfields', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'itemfields', action: 'edit', user: $user);

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_ITEMFIELD'), 'generic');

        $isNew = empty($this->item->id);

        // Apply reopens the saved record, which needs edit even when the record is new.
        if (!$checkedOut && ($isNew ? ($canCreate && $canEdit) : $canEdit)) {
            ToolbarHelper::apply('itemfield.apply', 'JTOOLBAR_APPLY');
        }

        // A new record is saved under create, an existing one under edit (FormController::allowSave()).
        if (!$checkedOut && ($isNew ? $canCreate : $canEdit)) {
            ToolbarHelper::save('itemfield.save', 'JTOOLBAR_SAVE');
        }

        if (!$inModal && !$checkedOut && $canCreate) {
            ToolbarHelper::custom('itemfield.save2new', 'save-new.png', 'save-new_f2.png', 'JTOOLBAR_SAVE_AND_NEW', false);
        }

        CloseButton::add(toolbar: $this->htmlDocument()->getToolbar(), task: 'itemfield.cancel', isNew: $isNew);
    }
}

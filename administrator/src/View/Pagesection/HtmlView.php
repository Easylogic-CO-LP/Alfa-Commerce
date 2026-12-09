<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Pagesection;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\Reach;
use Alfa\Component\Alfa\Administrator\Toolbar\CloseButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ReachButton;
use Alfa\Component\Alfa\Administrator\View\AlfaFormView as FormView;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for one of the shop's page sections.
 *
 * @since  2.3.0
 */
class HtmlView extends FormView
{
    /**
     * @var string The entity a plugin targets with $context->targets('pagesection').
     * @since  2.3.0
     */
    protected string $alfaEntity = 'pagesection';

    /**
     * Prepare the view: add the 'task' control field to the form; the form's layout carries the return address.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function initializeView()
    {
        parent::initializeView();

        $this->form->addControlField('task', '');

        // The title is required in the shop's main language: the star on its label and the browser's check on Save, in
        // that language's box only. The screen's script lifts it while the text there is one variable alone, which
        // titles the section by its own name; the save asks the same rule (PagesectionModel::save()) and has the last
        // word, so the form itself declares nothing a save would refuse first.
        $this->form->setFieldAttribute('title', 'required', 'true');
    }

    /**
     * Build the edit toolbar: lock the main menu and add Apply/Save, Save & New, Save as Copy and Cancel buttons
     * according to the current user permissions.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function addToolbar()
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        $user = $this->getCurrentUser();
        $userId = $user->id;
        $isNew = ($this->item->id == 0);
        $checkedOut = !(\is_null($this->item->checked_out) || $this->item->checked_out == $userId);

        $canCreate = AlfaHelper::can(section: 'pagesections', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'pagesections', action: 'edit', user: $user);

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_PAGESECTION'), 'list');

        // Apply reopens the saved record, which needs edit even when the record is new.
        if (!$checkedOut && ($isNew ? ($canCreate && $canEdit) : $canEdit)) {
            ToolbarHelper::apply('pagesection.apply', 'JTOOLBAR_APPLY');
        }

        // A new record under create, an existing one under edit.
        if (!$checkedOut && ($isNew ? $canCreate : $canEdit)) {
            ToolbarHelper::save('pagesection.save', 'JTOOLBAR_SAVE');
        }

        if (!$checkedOut && $canCreate) {
            ToolbarHelper::custom('pagesection.save2new', 'save-new.png', 'save-new_f2.png', 'JTOOLBAR_SAVE_AND_NEW', false);
        }

        // Save as Copy reopens the new copy, so it needs edit as well as create.
        if (!$isNew && $canCreate && $canEdit) {
            ToolbarHelper::custom('pagesection.save2copy', 'save-copy.png', 'save-copy_f2.png', 'JTOOLBAR_SAVE_AS_COPY', false);
        }

        // Reach: the published products the saved section shows on, in the shared window under their count, and where it is not shown automatically.
        if (!$isNew) {
            ReachButton::add(toolbar: $this->htmlDocument()->getToolbar(), kind: Reach::SECTION, id: (int) $this->item->id);
        }

        CloseButton::add(toolbar: $this->htmlDocument()->getToolbar(), task: 'pagesection.cancel', isNew: $isNew);
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Pagesections;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\PagesectionsModel;
use Alfa\Component\Alfa\Administrator\Toolbar\DeleteButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ListActions;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for the list of the shop's page sections, in the order the product page shows them.
 *
 * @since  3.0.0
 */
class HtmlView extends BaseHtmlView
{
    use HasAdminEvents;

    protected $items;

    protected $pagination;

    protected $state;

    public $filterForm;

    public $activeFilters;

    /**
     * Display the view
     *
     * @param string $tpl The name of the template file to parse; automatically searches through the template paths.
     *
     * @return void
     * @since  3.0.0
     */
    public function display($tpl = null)
    {
        // Assigned, not declared: the trait owns the property.
        $this->alfaEntity = 'pagesection';

        $model = Models::of($this->getModel(), PagesectionsModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        $this->addToolbar();

        $this->filterForm
            ->addControlField('task', '')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }

    /**
     * Add the page title and toolbar.
     *
     * @return void
     *
     * @since  3.0.0
     */
    protected function addToolbar()
    {
        $user = $this->getCurrentUser();
        $canCreate = AlfaHelper::can(section: 'pagesections', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'pagesections', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'pagesections', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'pagesections', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_PAGESECTIONS'), 'list');

        if ($canCreate) {
            $toolbar->addNew('pagesection.add');
        }

        // State changes need edit.state; check-in is editing and needs edit.
        if ($canChange || $canEdit) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('pagesections.publish')->listCheck(true);
                $childBar->unpublish('pagesections.unpublish')->listCheck(true);
                $childBar->archive('pagesections.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    ListActions::moveToTrash(menu: $childBar, task: 'pagesections.trash');
                }
            }

            if ($canEdit) {
                ListActions::unlock(menu: $childBar, task: 'pagesections.checkin');
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            DeleteButton::fromTrash(toolbar: $toolbar, task: 'pagesections.delete', asks: 'COM_ALFA_DELETE_ASKS_PAGESECTIONS', says: 'COM_ALFA_DELETE_SAYS_PAGESECTIONS');
        }

        // Options are com_config's screen, which asks core.admin itself.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        NotificationHelper::toolbarBadge($toolbar);
    }
}

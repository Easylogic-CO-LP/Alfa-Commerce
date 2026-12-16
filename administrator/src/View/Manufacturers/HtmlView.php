<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Manufacturers;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\ManufacturersModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\EditorLinks;
use Alfa\Component\Alfa\Administrator\Toolbar\DeleteButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ListActions;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for a list of Manufacturers.
 *
 * @since  1.0.0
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
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        // Assigned, not declared: the trait owns the property (see the Order view).
        $this->alfaEntity = 'manufacturer';

        $model = Models::of($this->getModel(), ManufacturersModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        // The modal layout picks a manufacturer for the editor's Link window by its name: no toolbar.
        if ($this->getLayout() !== 'modal') {
            $this->addToolbar();
        }

        // Add form control fields
        $this->filterForm
            ->addControlField('task', '')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }

    /**
     * The modal layout's own address, which its search, ordering and pages post to.
     *
     * @since  3.0.0
     */
    public function pickAddress(): string
    {
        return EditorLinks::pickerAddress(view: 'manufacturers') . '&' . Session::getFormToken() . '=1';
    }

    /**
     * Add the page title and toolbar.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        $user = $this->getCurrentUser();
        $canCreate = AlfaHelper::can(section: 'manufacturers', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'manufacturers', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'manufacturers', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'manufacturers', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_MANUFACTURERS'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('manufacturer.add');
        }

        // State changes, featuring among them, need edit.state; check-in are editing and need edit.
        if ($canChange || $canEdit) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('manufacturers.publish')->listCheck(true);
                $childBar->unpublish('manufacturers.unpublish')->listCheck(true);
                $childBar->standardButton('featured', 'COM_ALFA_TOOLBAR_FEATURE', 'manufacturers.featured')->listCheck(true);
                $childBar->standardButton('unfeatured', 'COM_ALFA_TOOLBAR_UNFEATURE', 'manufacturers.unfeatured')->listCheck(true);
                $childBar->archive('manufacturers.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    ListActions::moveToTrash(menu: $childBar, task: 'manufacturers.trash');
                }
            }

            if ($canEdit) {
                ListActions::unlock(menu: $childBar, task: 'manufacturers.checkin');
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            DeleteButton::fromTrash(toolbar: $toolbar, task: 'manufacturers.delete', asks: 'COM_ALFA_DELETE_ASKS_MANUFACTURERS', says: 'COM_ALFA_DELETE_SAYS_MANUFACTURERS');
        }

        // Options are com_config's screen, which asks core.admin itself.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }
}

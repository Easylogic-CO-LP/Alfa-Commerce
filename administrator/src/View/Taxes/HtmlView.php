<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Taxes;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\TaxesModel;
use Alfa\Component\Alfa\Administrator\Toolbar\DeleteButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ListActions;
use Alfa\Component\Alfa\Administrator\View\AlfaHtmlView as BaseHtmlView;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for a list of Taxes.
 *
 * @since  1.0.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var string The entity a plugin targets with $context->targets('tax').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'tax';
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
        $model = Models::of($this->getModel(), TaxesModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        $this->addToolbar();

        // Add form control fields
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
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        $user = $this->getCurrentUser();
        $canCreate = AlfaHelper::can(section: 'taxes', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'taxes', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'taxes', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'taxes', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_TAXES'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('tax.add');
        }

        // Check-in is part of editing, so the status menu opens for either permission.
        if ($canChange || $canEdit) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('taxes.publish')->listCheck(true);
                $childBar->unpublish('taxes.unpublish')->listCheck(true);
                $childBar->archive('taxes.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    ListActions::moveToTrash(menu: $childBar, task: 'taxes.trash');
                }
            }

            if ($canEdit) {
                ListActions::unlock(menu: $childBar, task: 'taxes.checkin');
            }
        }

        // Emptying the trash is a delete: it needs the delete permission alone, not edit.state.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            DeleteButton::fromTrash(toolbar: $toolbar, task: 'taxes.delete', asks: 'COM_ALFA_DELETE_ASKS_TAXES', says: 'COM_ALFA_DELETE_SAYS_TAXES');
        }

        // Options opens com_config, which itself requires core.admin; the price check answers to core.admin only.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->linkButton('price-audit')
                ->text('COM_ALFA_TOOLBAR_PRICE_AUDIT')
                ->url(Route::_('index.php?option=com_alfa&view=priceaudit'))
                ->icon('icon-search');

            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }
}

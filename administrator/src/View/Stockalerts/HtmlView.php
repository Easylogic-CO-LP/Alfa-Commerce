<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Stockalerts;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\StockalertsModel;
use Alfa\Component\Alfa\Administrator\Toolbar\DeleteButton;
use Alfa\Component\Alfa\Administrator\View\AlfaHtmlView as BaseHtmlView;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * The Stock alerts list: the customers' requests to be told when a product can be bought again. Read and deleted,
 * never edited.
 *
 * @since  3.0.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var string The entity a plugin targets with $context->targets('stockalert').
     * @since  3.0.0
     */
    protected string $alfaEntity = 'stockalert';

    protected $items;

    protected $pagination;

    protected $state;

    public $filterForm;

    public $activeFilters;

    /**
     * May the user delete requests.
     *
     * @since  3.0.0
     */
    public bool $canDelete = false;

    /**
     * May the user open a customer's record: a registered customer's name is a link then.
     *
     * @since  3.0.0
     */
    public bool $canEditCustomers = false;

    /**
     * Display the view.
     *
     * @param string $tpl Template name.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public function display($tpl = null)
    {
        $model = Models::of($this->getModel(), StockalertsModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();
        $this->canDelete = StockalertsModel::mayDelete(user: $this->getCurrentUser());
        $this->canEditCustomers = AlfaHelper::can(section: 'users', action: 'edit', user: $this->getCurrentUser());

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
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_STOCKALERTS_TITLE'), 'generic');

        if ($this->canDelete) {
            DeleteButton::add(toolbar: $toolbar, task: 'stockalerts.delete', asks: 'COM_ALFA_DELETE_ASKS_STOCKALERTS', says: 'COM_ALFA_DELETE_SAYS_STOCKALERTS');
        }

        // Options opens com_config, which itself requires core.admin.
        if ($this->getCurrentUser()->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());

        NotificationHelper::toolbarBadge($toolbar);
    }
}

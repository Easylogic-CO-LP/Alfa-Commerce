<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Categories;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\CategoriesModel;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Catalog\FilterChoices;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;

/**
 * View class for a list of Categories.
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
     * The editor button's window the modal layout is a page of, its Categories tab.
     *
     * @since  2.3.0
     */
    public EditorWindow $window;

    /**
     * The tabs of the editor's window the user may open, the tab => its address ({@see EditorWindow::tabs()}).
     *
     * @var array<string, string>
     * @since  2.3.0
     */
    public array $windowTabs = [];

    /**
     * The Filters page's category ({@see EditorWindow::categoryFilters()}): its number, 'all' for all the products,
     * '' on the list of the categories.
     *
     * @since  2.3.0
     */
    public string $filtersFor = '';

    /**
     * The Filters page's category as staff know it: its name in their language, else its number; All products.
     *
     * @since  2.3.0
     */
    public string $filtersName = '';

    /**
     * The Filters page's choices ({@see FilterChoices::of()}).
     *
     * @var array{manufacturers: list<array{id: int, name: string}>, fields: list<array{id: int, name: string, values: list<array{id: int, name: string}>}>, prices: bool}
     * @since  2.3.0
     */
    public array $filterChoices = ['manufacturers' => [], 'fields' => [], 'prices' => false];

    /**
     * Whether the shop has a page of all its products, so All products is offered as a link too
     * ({@see FilterChoices::allProductsPage()}).
     *
     * @since  2.3.0
     */
    public bool $allProductsLink = false;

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
        $this->alfaEntity = 'category';

        $model = Models::of($this->getModel(), CategoriesModel::class);

        $this->items = $model->getItems();
        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        // The modal layout is the Categories tab of the editor's window: no toolbar.
        if ($this->getLayout() === 'modal') {
            $this->prepareWindow();
        } else {
            $this->addToolbar();
        }

        // Add form control fields
        $this->filterForm
            ->addControlField('task', '')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }

    /**
     * The Categories tab of the editor's window: its tabs, whether All products can be a link, and on its Filters page
     * (filters=31, filters=all) the category and the choices a shopper has on its page.
     *
     * @since  2.3.0
     */
    private function prepareWindow(): void
    {
        $input = Factory::getApplication()->getInput();
        $this->window = EditorWindow::fromRequest(input: $input);
        $this->windowTabs = $this->window->tabs(user: $this->getCurrentUser());
        $this->allProductsLink = FilterChoices::allProductsPage(db: Factory::getContainer()->get(DatabaseInterface::class));

        $filters = RequestScalar::cmd(input: $input, name: 'filters');
        $categoryId = ctype_digit($filters) ? (int) $filters : 0;

        if ($filters !== 'all' && $categoryId <= 0) {
            return;
        }

        $this->filtersFor = $categoryId > 0 ? (string) $categoryId : 'all';
        $this->filtersName = $categoryId > 0
            ? ((string) MultilingualHelper::getTranslatedValue(id: $categoryId, tableName: '#__alfa_categories', primaryColumnName: 'id_category', field: 'name') ?: '#' . $categoryId)
            : Text::_('COM_ALFA_EDITOR_WINDOW_ALL_PRODUCTS');
        $this->filterChoices = FilterChoices::of(categoryId: $categoryId);
    }

    /**
     * The sorts the Categories tab offers for its products (order=) and its links (list[fullordering])
     * ({@see FilterChoices::sorts()}).
     *
     * @return array<string, array{label: string, ordering: string}>
     *
     * @since  2.3.0
     */
    public function sorts(): array
    {
        return FilterChoices::sorts();
    }

    /**
     * The modal layout's own address, which its search, ordering and pages post to, for the same editor
     * ({@see EditorWindow::categories()}).
     *
     * @since  2.3.0
     */
    public function pickAddress(): string
    {
        return $this->window->categories();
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
        $canCreate = AlfaHelper::can(section: 'categories', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'categories', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'categories', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'categories', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_CATEGORIES'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('category.add');
        }

        // State changes, featuring among them, need edit.state; batch and check-in are editing and need edit.
        if ($canChange || $canEdit) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('categories.publish')->listCheck(true);
                $childBar->unpublish('categories.unpublish')->listCheck(true);
                $childBar->standardButton('featured', 'COM_ALFA_TOOLBAR_FEATURE', 'categories.featured')->listCheck(true);
                $childBar->standardButton('unfeatured', 'COM_ALFA_TOOLBAR_UNFEATURE', 'categories.unfeatured')->listCheck(true);
                $childBar->archive('categories.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    $childBar->trash('categories.trash')->listCheck(true);
                }
            }

            if ($canEdit) {
                $childBar->popupButton('batch', 'JTOOLBAR_BATCH')
                    ->popupType('inline')
                    ->textHeader(Text::_('COM_ALFA_BATCH_OPTIONS'))
                    ->url('#joomla-dialog-batch')
                    ->modalWidth('800px')
                    ->modalHeight('fit-content')
                    ->listCheck(true);

                $childBar->checkin('categories.checkin')->listCheck(true);
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            $toolbar->delete('categories.delete')
                ->text('JTOOLBAR_EMPTY_TRASH')
                ->message('JGLOBAL_CONFIRM_DELETE')
                ->listCheck(true);
        }

        // Options are com_config's screen, which asks core.admin itself.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }
}

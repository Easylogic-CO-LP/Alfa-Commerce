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
use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\ManufacturersModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\FilterChoices;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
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
     * The editor button's window the modal layout is a page of, its Manufacturers tab.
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
     * The Filters page's manufacturer ({@see EditorWindow::manufacturerFilters()}): its number, 0 on the list of the
     * manufacturers.
     *
     * @since  2.3.0
     */
    public int $filtersFor = 0;

    /**
     * The Filters page's manufacturer as staff know it: its name in their language, else its number.
     *
     * @since  2.3.0
     */
    public string $filtersName = '';

    /**
     * The Filters page's choices ({@see FilterChoices::ofManufacturer()}).
     *
     * @var array{manufacturers: list<array{id: int, name: string}>, fields: list<array{id: int, name: string, values: list<array{id: int, name: string}>}>, prices: bool}
     * @since  2.3.0
     */
    public array $filterChoices = ['manufacturers' => [], 'fields' => [], 'prices' => false];

    /**
     * The logos of the manufacturers listed, by id: the address of each one's thumbnail, for the modal layout.
     *
     * @var array<int, string>
     * @since  2.3.0
     */
    public array $logos = [];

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

        // The modal layout is the Manufacturers tab of the editor's window: no toolbar.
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
     * The Manufacturers tab of the editor's window: its tabs, the logos of the manufacturers listed, and on its Filters
     * page (filters=3) the manufacturer and the choices a shopper has on the list of its products.
     *
     * @since  2.3.0
     */
    private function prepareWindow(): void
    {
        $input = Factory::getApplication()->getInput();
        $this->window = EditorWindow::fromRequest(input: $input);
        $this->windowTabs = $this->window->tabs(user: $this->getCurrentUser());

        $ids = array_map(static fn (object $item): int => (int) $item->id, array_filter((array) $this->items, 'is_object'));

        foreach ($ids === [] ? [] : MediaHelper::getMediaData(origin: 'manufacturer', itemIDs: $ids) as $id => $media) {
            $first = $media[0] ?? null;

            if (\is_object($first) && trim((string) ($first->thumbnail_url ?? '')) !== '') {
                $this->logos[(int) $id] = trim((string) $first->thumbnail_url);
            }
        }

        $manufacturerId = max(0, RequestScalar::int(input: $input, name: 'filters'));

        if ($manufacturerId <= 0) {
            return;
        }

        $this->filtersFor = $manufacturerId;
        $this->filtersName = (string) MultilingualHelper::getTranslatedValue(id: $manufacturerId, tableName: '#__alfa_manufacturers', primaryColumnName: 'id_manufacturer', field: 'name') ?: '#' . $manufacturerId;
        $this->filterChoices = FilterChoices::ofManufacturer(manufacturerId: $manufacturerId);
    }

    /**
     * The sorts the Manufacturers tab offers for a manufacturer's products (order=) ({@see FilterChoices::sorts()}).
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
     * ({@see EditorWindow::manufacturers()}).
     *
     * @since  2.3.0
     */
    public function pickAddress(): string
    {
        return $this->window->manufacturers();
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
                    $childBar->trash('manufacturers.trash')->listCheck(true);
                }
            }

            if ($canEdit) {
                $childBar->checkin('manufacturers.checkin')->listCheck(true);
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            $toolbar->delete('manufacturers.delete')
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

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Items;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemsModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemListPrices;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemPriceFigure;
use Alfa\Component\Alfa\Administrator\Service\Catalog\Reach;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Toolbar\DeleteButton;
use Alfa\Component\Alfa\Administrator\Toolbar\ListActions;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * View class for a list of Items.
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
     * The Reach layout's heading (Reach): the record's kind and id, where it stands (Reach::standing()), the list's own
     * total, which is the count, and whether the search or a filter narrows the list; null on every other layout, and
     * for a record that does not exist.
     *
     * @var array{kind: string, id: int, standing: array{published: bool, period: string, manual: list<string>, printed: array{id: int, code: string, call: string}}, total: int, narrowed: bool}|null
     * @since  3.0.0
     */
    public ?array $reach = null;

    /**
     * The Reach layout's variant notes, for a discount rule's products of the page it names by their variants: the variants it
     * alone reaches and the variants it leaves out, by label (DiscountUnits::variantsOf()).
     *
     * @var array<int, array{only: list<string>, except: list<string>}>
     * @since  3.0.0
     */
    public array $reachVariants = [];

    /**
     * The Price column: each product's figure of the page, by product id (ItemListPrices); null when it could not be
     * computed, and the page then says so once.
     *
     * @var array<int, ItemPriceFigure>|null
     * @since  3.0.0
     */
    public ?array $priceFigures = [];

    /**
     * The code of the shop's default currency, the one the Price column is in; '' when it is not known.
     *
     * @since  3.0.0
     */
    public string $priceCurrency = '';

    /**
     * Whether the page holds more products than it prices (ItemListPrices::PAGE_PRODUCTS): the page then says so once.
     *
     * @since  3.0.0
     */
    public bool $pricesBounded = false;

    /**
     * Whether the shop keeps stock at several enabled locations: a product without variants then opens its stock window
     * from the Stock column, as one with variants does, and the inline stock editor is left to a shop with one.
     *
     * @since  3.0.0
     */
    public bool $stockPerLocation = false;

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
        $this->alfaEntity = 'item';

        $model = Models::of($this->getModel(), ItemsModel::class);

        $this->items = $model->getItems();

        // The search could not read every product (the shop's search index holds some not yet) or read a word to its
        // bound: said above the list.
        if (method_exists($model, 'searchNotice') && $model->searchNotice() !== null) {
            Factory::getApplication()->enqueueMessage(Text::sprintf($model->searchNotice(), WordIndex::LIVE_ITEMS, WordIndex::WORD_ROWS), 'warning');
        }

        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        // The Reach layout is alone in its document, in the shared modal: it has a heading of its own and no toolbar.
        // The modal layout picks a product by its name: no prices and no toolbar either.
        if ($this->getLayout() === 'reach') {
            $this->prepareReach();
        } elseif ($this->getLayout() !== 'modal') {
            $this->preparePrices();
            $this->stockPerLocation = \count(LocationPolicy::enabledIds(db: Factory::getContainer()->get(DatabaseInterface::class))) > 1;
            $this->addToolbar();
        }

        // Add form control fields
        $this->filterForm
            ->addControlField('task', '')
            ->addControlField('boxchecked', '0');

        parent::display($tpl);
    }

    /**
     * The Price column of the page's products, in one batch, under the page's work bound (ItemListPrices::forPage()). A
     * failure of the pricing (its data, its engine) leaves the column empty and says so, never the list unusable.
     *
     * @since  3.0.0
     */
    private function preparePrices(): void
    {
        $itemIds = array_map(static fn (object $item): int => (int) $item->id, \is_array($this->items) ? $this->items : []);
        $this->pricesBounded = \count($itemIds) > ItemListPrices::PAGE_PRODUCTS;

        try {
            $this->priceFigures = ItemListPrices::forPage(itemIds: $itemIds);
            $this->priceCurrency = Currency::getDefault()->getCode();
        } catch (Throwable $e) {
            $this->priceFigures = null;
            Log::add('The Price column of the products list was not computed: ' . ErrorText::of($e), Log::ERROR, 'com_alfa.prices');
            Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_ITEMS_PRICE_FAILED'), 'warning');
        }
    }

    /**
     * The Reach layout: the published products a discount rule, a page section or a label applies to, which the model's
     * state is narrowed to (ItemsModel::populateState()), under where the record stands and their count: the list's own
     * total, the one its pages are made of, read once and exact. The record and the published state are not the
     * visitor's to change, so their filters leave the filter bar and do not open it.
     *
     * @since  3.0.0
     */
    private function prepareReach(): void
    {
        $request = Reach::request();
        $this->filterForm->removeField('state', 'filter');
        unset($this->activeFilters['state']);

        if ($request === null) {
            return;
        }

        $filter = Reach::FILTERS[$request['kind']];
        $this->filterForm->removeField($filter, 'filter');
        unset($this->activeFilters[$filter]);
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $standing = Reach::standing(db: $db, kind: $request['kind'], id: $request['id']);

        if ($standing === null) {
            return;
        }

        $this->reach = $request + [
            'standing' => $standing,
            'total' => (int) $this->pagination->total,
            'narrowed' => $this->activeFilters !== [] || trim((string) $this->state->get('filter.search')) !== '',
        ];

        // The page's products only: what a rule names of them by their variants.
        if ($request['kind'] === Reach::DISCOUNT) {
            $this->reachVariants = DiscountUnits::variantsOf(
                db: $db,
                discountId: $request['id'],
                itemIds: array_map(static fn (object $item): int => (int) $item->id, \is_array($this->items) ? $this->items : []),
            );
        }
    }

    /**
     * The modal layout's own address, which its search, ordering and pages post to.
     *
     * @since  3.0.0
     */
    public function pickAddress(): string
    {
        return 'index.php?option=com_alfa&view=items&layout=modal&tmpl=component&modal=1&' . Session::getFormToken() . '=1';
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
        $canCreate = AlfaHelper::can(section: 'items', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'items', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'items', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'items', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        // Bringing an archived product back is a lifecycle transition, not a state change: it is
        // offered on the Archived filter to those the task itself accepts (core.admin).
        $filterState = $this->state->get(path: 'filter.state');
        $canRestore = is_numeric($filterState) && (int) $filterState === AlfaComponent::CONDITION_ARCHIVED
            && $user->authorise(action: 'core.admin', assetname: 'com_alfa');

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_ITEMS'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('item.add');
        }

        // State changes, featuring among them, need edit.state; batch and check-in are editing and need
        // edit; the restore needs core.admin.
        if ($canChange || $canEdit || $canRestore) {
            $dropdown = $toolbar->dropdownButton('status-group')
                ->text('JTOOLBAR_CHANGE_STATUS')
                ->toggleSplit(false)
                ->icon('fas fa-ellipsis-h')
                ->buttonClass('btn btn-action')
                ->listCheck(true);

            $childBar = $dropdown->getChildToolbar();

            if ($canChange) {
                $childBar->publish('items.publish')->listCheck(true);
                $childBar->unpublish('items.unpublish')->listCheck(true);
                $childBar->standardButton('featured', 'COM_ALFA_TOOLBAR_FEATURE', 'items.featured')->listCheck(true);
                $childBar->standardButton('unfeatured', 'COM_ALFA_TOOLBAR_UNFEATURE', 'items.unfeatured')->listCheck(true);
                $childBar->archive('items.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    ListActions::moveToTrash(menu: $childBar, task: 'items.trash');
                }
            }

            if ($canRestore) {
                $childBar->unarchive(task: 'items.restoreArchived', text: 'COM_ALFA_TOOLBAR_RESTORE_TO_CATALOGUE')->listCheck(true);
            }

            if ($canEdit) {
                $childBar->popupButton('batch', 'JTOOLBAR_BATCH')
                    ->popupType('inline')
                    ->textHeader(Text::_('COM_ALFA_BATCH_OPTIONS'))
                    ->url('#joomla-dialog-batch')
                    ->modalWidth('800px')
                    ->modalHeight('fit-content')
                    ->listCheck(true);

                ListActions::unlock(menu: $childBar, task: 'items.checkin');
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            DeleteButton::fromTrash(toolbar: $toolbar, task: 'items.delete', asks: 'COM_ALFA_DELETE_ASKS_ITEMS', says: MediaHelper::deletesFiles() ? 'COM_ALFA_DELETE_SAYS_ITEMS' : 'COM_ALFA_DELETE_SAYS_ITEMS_IMAGES_STAY');
        }

        // Options are com_config's screen, which asks core.admin itself.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());
        \Alfa\Component\Alfa\Administrator\Helper\NotificationHelper::toolbarBadge($toolbar);
    }
}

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
use Alfa\Component\Alfa\Administrator\Helper\EditorModals;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemsModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemListPrices;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemPriceFigure;
use Alfa\Component\Alfa\Administrator\Service\Inventory\LocationPolicy;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\View\HasAdminEvents;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Alfa\Component\Alfa\Administrator\View\HtmlView as BaseHtmlView;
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
     * The modal layout picks a product for a form's product field (Modal_Item): its name sends the product's id.
     *
     * @since  2.3.0
     */
    public const PICK_RECORD = 'record';

    /**
     * The modal layout is the first step of an editor's Product field button, in a text of no product: a product's name
     * opens the fields modal for that product ({@see EditorModals::fields()}).
     *
     * @since  2.3.0
     */
    public const PICK_FOR_FIELDS = 'fields';

    /**
     * The modal layout is the editor's Alfa product button's: a product's name puts {aitem ID} in the text, and the
     * categories are a link away ({@see EditorModals::categories()}).
     *
     * @since  2.3.0
     */
    public const PICK_TOKEN = 'token';

    /**
     * What choosing a product in the modal layout does, by what opened it ({@see self::preparePicker()}).
     *
     * @since  2.3.0
     */
    public string $pick = self::PICK_RECORD;

    /**
     * Whether the modal layout of the Alfa product button offers the categories: to a user who may open them.
     *
     * @since  2.3.0
     */
    public bool $pickCategories = false;

    /**
     * The published variants of the products of the modal's page, by product id, for the Alfa product button: each
     * variant's number, name and SKU ({@see \Alfa\Component\Alfa\Administrator\Model\ItemsModel::pickerVariants()}).
     *
     * @var array<int, list<array{id: int, label: string, sku: string}>>
     * @since  2.3.0
     */
    public array $pickVariants = [];

    /**
     * The editor the modal layout works for, as the editor button named it; '' for a form's product field.
     *
     * @since  2.3.0
     */
    public string $pickEditor = '';

    /**
     * The screen the editor writes on (option.view), carried to the fields modal of the product chosen.
     *
     * @since  2.3.0
     */
    public string $pickScreen = '';

    /**
     * The Reach layout's heading: the rule, its standing (DiscountReach::standing()) and the bounded live count of the
     * published products it reaches (DiscountReach::reached()); null on every other layout, and for a rule that does
     * not exist.
     *
     * @var array{id: int, standing: array{published: bool, period: string}, count: array{count: int, more: bool}}|null
     * @since  2.3.0
     */
    public ?array $reach = null;

    /**
     * The Reach layout's variant notes, for the products of the page the rule names by their variants: the variants it
     * alone reaches and the variants it leaves out, by label (DiscountUnits::variantsOf()).
     *
     * @var array<int, array{only: list<string>, except: list<string>}>
     * @since  2.3.0
     */
    public array $reachVariants = [];

    /**
     * The Price column: each product's figure of the page, by product id (ItemListPrices); null when it could not be
     * computed, and the page then says so once.
     *
     * @var array<int, ItemPriceFigure>|null
     * @since  2.3.0
     */
    public ?array $priceFigures = [];

    /**
     * The code of the shop's default currency, the one the Price column is in; '' when it is not known.
     *
     * @since  2.3.0
     */
    public string $priceCurrency = '';

    /**
     * Whether the page holds more products than it prices (ItemListPrices::PAGE_PRODUCTS): the page then says so once.
     *
     * @since  2.3.0
     */
    public bool $pricesBounded = false;

    /**
     * Whether the shop keeps stock at several enabled locations: a product without variants then opens its stock window
     * from the Stock column, as one with variants does, and the inline stock editor is left to a shop with one.
     *
     * @since  2.3.0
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
        } elseif ($this->getLayout() === 'modal') {
            $this->preparePicker();
        } else {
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
     * @since  2.3.0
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
     * The Reach layout: the published products a discount rule reaches, which the model's state is narrowed to
     * (ItemsModel::populateState()), under the rule's standing and their bounded live count. The rule and the published
     * state are not the visitor's to change, so their filters leave the filter bar and do not open it.
     *
     * @since  2.3.0
     */
    private function prepareReach(): void
    {
        $discountId = ItemsModel::reachRequest();
        $this->filterForm->removeField('discount', 'filter');
        $this->filterForm->removeField('state', 'filter');
        unset($this->activeFilters['discount'], $this->activeFilters['state']);

        if ($discountId <= 0) {
            return;
        }

        $reach = new DiscountReach(db: Factory::getContainer()->get(DatabaseInterface::class));
        $standing = $reach->standing(discountId: $discountId);

        if ($standing !== null) {
            $this->reach = ['id' => $discountId, 'standing' => $standing, 'count' => $reach->reached(discountId: $discountId)];
            // The page's products only: what the rule names of them by their variants.
            $this->reachVariants = DiscountUnits::variantsOf(
                db: Factory::getContainer()->get(DatabaseInterface::class),
                discountId: $discountId,
                itemIds: array_map(static fn (object $item): int => (int) $item->id, \is_array($this->items) ? $this->items : []),
            );
        }
    }

    /**
     * The modal layout: what choosing a product does, by what opened the modal. A form's product field opens it with
     * no editor; the Product field button opens it with its editor and fields=1, the editor's screen travelling to the
     * fields modal of the product chosen; the Alfa product button opens it with its editor alone.
     *
     * @since  2.3.0
     */
    private function preparePicker(): void
    {
        $input = Factory::getApplication()->getInput();
        $this->pickEditor = RequestScalar::cmd(input: $input, name: 'editor');
        $this->pickScreen = RequestScalar::cmd(input: $input, name: 'context');

        $this->pick = match (true) {
            $this->pickEditor === '' => self::PICK_RECORD,
            RequestScalar::int(input: $input, name: 'fields') === 1 => self::PICK_FOR_FIELDS,
            default => self::PICK_TOKEN,
        };
        $this->pickCategories = $this->pick === self::PICK_TOKEN && AlfaHelper::mayOpenScreen(view: 'categories', layout: 'modal', user: $this->getCurrentUser());

        // The Alfa product button lists each product's variants under it, each its own choice.
        if ($this->pick === self::PICK_TOKEN) {
            $this->pickVariants = Models::of($this->getModel(), ItemsModel::class)->pickerVariants(
                itemIds: array_map(static fn (object $item): int => (int) $item->id, \is_array($this->items) ? $this->items : []),
            );
        }
    }

    /**
     * The modal layout's own address, which its search, ordering and pages post to: what opened it travels with it.
     *
     * @since  2.3.0
     */
    public function pickAddress(): string
    {
        return match ($this->pick) {
            self::PICK_FOR_FIELDS => EditorModals::productsForFields(screen: $this->pickScreen, editor: $this->pickEditor),
            self::PICK_TOKEN => EditorModals::products(editor: $this->pickEditor),
            default => 'index.php?option=com_alfa&view=items&layout=modal&tmpl=component&modal=1&' . Session::getFormToken() . '=1',
        };
    }

    /**
     * The categories modal of the Alfa product button, for the same editor.
     *
     * @since  2.3.0
     */
    public function categoriesAddress(): string
    {
        return EditorModals::categories(editor: $this->pickEditor);
    }

    /**
     * Where a product's name leads in the first step of the Product field button: the fields modal for that product.
     *
     * @param int $itemId The product.
     *
     * @since  2.3.0
     */
    public function fieldsAddress(int $itemId): string
    {
        return EditorModals::fields(screen: $this->pickScreen, itemId: $itemId, editor: $this->pickEditor);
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
                    $childBar->trash('items.trash')->listCheck(true);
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

                $childBar->checkin('items.checkin')->listCheck(true);
            }
        }

        // Emptying the trash is a delete, whatever the user may do to states.
        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            $toolbar->delete('items.delete')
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

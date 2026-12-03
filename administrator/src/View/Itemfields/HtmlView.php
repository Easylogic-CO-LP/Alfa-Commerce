<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Itemfields;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Extension\AlfaComponent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\EditorWindow;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TourHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemfieldsModel;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\View\AlfaHtmlView as BaseHtmlView;
use Alfa\Component\Alfa\Site\Service\Catalog\VisibleProducts;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Toolbar\ToolbarHelper;

/**
 * View class for the list of product item-field definitions.
 *
 * @since  2.0.0
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The admin-contract entity a plugin targets with $context->targets('itemfield').
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'itemfield';

    protected $items;

    protected $pagination;

    protected $state;

    public $filterForm;

    public $activeFilters;

    /**
     * Each field's global ShowOn rules in words, by field id, for the list (server-side, no JS).
     *
     * @var array<int, string>
     *
     * @since  2.3.0
     */
    public array $showonSummaries = [];

    /**
     * The modal for a product's own texts: a field's token names no product, and the page's product shows its values.
     *
     * @since  2.3.0
     */
    public const MODAL_OWN = 'own';

    /**
     * The modal for a page section's body, no product chosen: a field's token names no product, and each product page
     * the section is drawn on shows its own product's values.
     *
     * @since  2.3.0
     */
    public const MODAL_SECTION = 'section';

    /**
     * The modal for a product chosen: a field's token names it with item=.
     *
     * @since  2.3.0
     */
    public const MODAL_PRODUCT = 'product';

    /**
     * The modal for a text of no product with no product chosen yet: a field token would show nothing there, so the
     * modal offers the products first.
     *
     * @since  2.3.0
     */
    public const MODAL_CHOOSE = 'choose';

    /**
     * What a field's token names in the modal ({@see self::prepareModal()}): one of the MODAL_ constants.
     *
     * @since  2.3.0
     */
    public string $modalMode = self::MODAL_CHOOSE;

    /**
     * The editor button's window the modal is a page of: the editor, the screen it writes on, the product being edited
     * on a product's own screen.
     *
     * @since  2.3.0
     */
    public EditorWindow $window;

    /**
     * The tabs of the editor's window the user may open, the tab => its address ({@see EditorWindow::tabs()}).
     *
     * @var array<string, string>
     *
     * @since  2.3.0
     */
    public array $windowTabs = [];

    /**
     * The product whose values the modal shows: the product of the texts on its own screen, or the product chosen; 0
     * for none.
     *
     * @since  2.3.0
     */
    public int $modalItem = 0;

    /**
     * That product's name as staff read it ({@see ItemModel::nameForStaff()}), '' for none.
     *
     * @since  2.3.0
     */
    public string $modalItemName = '';

    /**
     * That product's values of the page's fields, by field id ({@see ItemfieldsModel::productValues()}): what each
     * field's variable prints; none for a product chosen that is not out for visitors.
     *
     * @var array<int, list<string>>
     *
     * @since  2.3.0
     */
    public array $modalValues = [];

    /**
     * Whether the product chosen is out for visitors (published, inside its publish dates, {@see VisibleProducts::out()}):
     * a variable naming one that is not prints nothing, so the window shows no value for it and says why. Always true
     * on a product's own screen, whose texts show on its own page.
     *
     * @since  2.3.0
     */
    public bool $modalOut = true;

    /**
     * The variable the line about the product chosen gives as its example: one of the product's own fields with its
     * real number, {afield 27 item=87776}; '' for none.
     *
     * @since  2.3.0
     */
    public string $modalExample = '';

    /**
     * Whether the user may open the products modal, to choose the product a token names.
     *
     * @since  2.3.0
     */
    public bool $modalMayChoose = false;

    /**
     * Display the view
     *
     * @param string $tpl The name of the template file to parse.
     *
     * @return void
     *
     * @since  2.0.0
     */
    public function display($tpl = null)
    {
        $model = Models::of($this->getModel(), ItemfieldsModel::class);

        // The Fields tab of the editor's Alfa Commerce window: the item fields, informational or chosen by the customer,
        // to put one in a text, as the text's screen and the product it names decide (tmpl/itemfields/modal.php).
        $isSelector = $this->getLayout() === 'modal';

        $this->items = $model->getItems();

        // Per-field global ShowOn rule summaries for the list (server-side, no JS); the modal shows no rules.
        $this->showonSummaries = $isSelector ? [] : ItemFieldsAdminHelper::getGlobalShowonSummaries($this->items ?? []);

        $this->pagination = $model->getPagination();
        $this->state = $model->getState();
        $this->filterForm = $model->getFilterForm();
        $this->activeFilters = $model->getActiveFilters();

        if ($isSelector) {
            $this->prepareModal();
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
     * What a field's token names in the modal, from the screen the editor writes on and the product it carries
     * ({@see EditorWindow::fields()}): on a product's own screen the page's product, with its values beside each
     * field; for a product chosen that product, by item=, with its values; in a page section's body, no product chosen,
     * the product of each page the section is drawn on; in any other text (an article, a category's or a manufacturer's
     * description), no product chosen yet, nothing until one is.
     *
     * @since  2.3.0
     */
    private function prepareModal(): void
    {
        $input = Factory::getApplication()->getInput();
        $this->window = EditorWindow::fromRequest(input: $input);
        $this->windowTabs = $this->window->tabs(user: $this->getCurrentUser());
        $this->modalMayChoose = AlfaHelper::mayOpenScreen(view: 'items', layout: 'modal', user: $this->getCurrentUser());
        $itemId = max(0, RequestScalar::int(input: $input, name: 'item'));

        $this->modalMode = match (true) {
            $this->window->screen === EditorWindow::PRODUCT_SCREEN => self::MODAL_OWN,
            $itemId > 0 => self::MODAL_PRODUCT,
            $this->window->screen === EditorWindow::SECTION_SCREEN => self::MODAL_SECTION,
            default => self::MODAL_CHOOSE,
        };
        $this->modalItem = \in_array($this->modalMode, [self::MODAL_OWN, self::MODAL_PRODUCT], true) ? $itemId : 0;

        if ($this->modalItem > 0) {
            $model = Models::of($this->getModel(), ItemfieldsModel::class);
            $fieldIds = array_map(static fn (object $field): int => (int) $field->id, \is_array($this->items) ? $this->items : []);
            $this->modalItemName = ItemModel::nameForStaff(itemId: $this->modalItem);
            $this->modalOut = $this->modalMode !== self::MODAL_PRODUCT || (VisibleProducts::out(itemIds: [$this->modalItem])[$this->modalItem] ?? false);
            $values = $model->productValues(itemId: $this->modalItem, fieldIds: $fieldIds);
            $this->modalValues = $this->modalOut ? $values : [];

            // The example: a field of this page the product has values of, else the page's first field.
            $exampleField = array_key_first($values) ?? ($fieldIds[0] ?? 0);
            $this->modalExample = $exampleField > 0 ? '{afield ' . $exampleField . ' item=' . $this->modalItem . '}' : '';
        }
    }

    /**
     * The variable a field's button puts in the text: the field by its number, what it shows (show=value, show=label,
     * or its name and its values when none), and the product chosen with item=.
     *
     * @param int $fieldId The field.
     * @param string $show value, label, or '' for both.
     *
     * @since  2.3.0
     */
    public function fieldToken(int $fieldId, string $show = ''): string
    {
        return '{afield ' . $fieldId
            . ($show !== '' ? ' show=' . $show : '')
            . ($this->modalMode === self::MODAL_PRODUCT ? ' item=' . $this->modalItem : '')
            . '}';
    }

    /**
     * The modal's own address, for the product it shows ({@see EditorWindow::fields()}): its search, ordering and pages
     * post to it, and with 0 it is the page's product again.
     *
     * @param int $itemId The product, 0 for none.
     *
     * @since  2.3.0
     */
    public function modalAddress(int $itemId): string
    {
        return $this->window->fields(itemId: $itemId);
    }

    /**
     * The products modal, to choose the product the tokens name ({@see EditorWindow::productsForFields()}).
     *
     * @since  2.3.0
     */
    public function chooserAddress(): string
    {
        return $this->window->productsForFields();
    }

    /**
     * Add the page title and toolbar.
     *
     * @return void
     *
     * @since  2.0.0
     */
    protected function addToolbar()
    {
        $user = $this->getCurrentUser();
        $canCreate = AlfaHelper::can(section: 'itemfields', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'itemfields', action: 'edit', user: $user);
        $canChange = AlfaHelper::can(section: 'itemfields', action: 'edit.state', user: $user);
        $canDelete = AlfaHelper::can(section: 'itemfields', action: 'delete', user: $user);
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_ITEMFIELDS'), 'generic');

        if ($canCreate) {
            $toolbar->addNew('itemfield.add');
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
                $childBar->publish('itemfields.publish')->listCheck(true);
                $childBar->unpublish('itemfields.unpublish')->listCheck(true);
                $childBar->archive('itemfields.archive')->listCheck(true);

                if ($this->state->get('filter.state') != AlfaComponent::CONDITION_TRASHED) {
                    $childBar->trash('itemfields.trash')->listCheck(true);
                }
            }

            if ($canEdit) {
                $childBar->checkin('itemfields.checkin')->listCheck(true);
            }
        }

        if ($this->state->get('filter.state') == AlfaComponent::CONDITION_TRASHED && $canDelete) {
            ToolbarHelper::deleteList('COM_ALFA_ITEMFIELD_DELETE_CONFIRM', 'itemfields.delete', 'JTOOLBAR_EMPTY_TRASH');
        }

        // Options are com_config's screen, which asks core.admin itself.
        if ($user->authorise('core.admin', 'com_alfa')) {
            $toolbar->preferences('com_alfa');
        }

        TourHelper::toolbarHelp($toolbar, $this->getName());

        NotificationHelper::toolbarBadge($toolbar);
    }
}

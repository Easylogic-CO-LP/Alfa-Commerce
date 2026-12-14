<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\View\Item;

// No direct access
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemListCells;
use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemListPrices;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemPriceFigure;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Toolbar\CloseButton;
use Alfa\Component\Alfa\Administrator\View\AlfaFormView as FormView;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Database\DatabaseInterface;

/**
 * View class for a single Category.
 *
 * @since  1.0.0
 */
class HtmlView extends FormView
{
    /**
     * The admin-contract entity of this screen.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'item';

    /**
     * What the items list's price window shows (layout prices); null on the item's other layouts.
     *
     * @since  3.0.0
     */
    public ?PriceWindow $priceWindow = null;

    /**
     * The product's price as the items list shows it, after the price window saved it: sent to the list behind the
     * window. Null otherwise.
     *
     * @since  3.0.0
     */
    public ?ItemPriceFigure $priceFigure = null;

    /**
     * What the items list's stock window shows (layout stock); null on the item's other layouts.
     *
     * @since  3.0.0
     */
    public ?StockWindow $stockWindow = null;

    /**
     * The product's cells as the items list draws them, after the stock window saved it (the cell's name => its
     * markup): sent to the list behind the window. Empty otherwise.
     *
     * @var array<string, string>
     * @since  3.0.0
     */
    public array $stockCells = [];

    /**
     * Whether the items list's window (price, stock) closes as it is drawn, its cells sent first: back from its Save &
     * Close ({@see \Alfa\Component\Alfa\Administrator\Controller\ItemController::savePrices()}).
     *
     * @since  3.0.0
     */
    public bool $windowCloses = false;

    /**
     * The Fields & combinations popup's fields: those of the saved categories, with their pools, and this product's assignments.
     *
     * @var object[]
     *
     * @since  3.0.0
     */
    public array $itemFieldsData = [];

    /**
     * The product's variant combinations, in their order.
     *
     * @var object[]
     *
     * @since  3.0.0
     */
    public array $itemCombinations = [];

    /**
     * The fields a combination may override, read from forms/item.xml (name => descriptor).
     *
     * @var array<string, object>
     *
     * @since  3.0.0
     */
    public array $combinationOverrideFields = [];

    /**
     * The product's downloadable files for the Downloads tab, in display order; none for a new product.
     *
     * @var object[]
     *
     * @since  3.0.0
     */
    public array $itemDownloads = [];

    /**
     * The content languages a combination's translatable overrides are entered in: tag, key and title.
     *
     * @var list<object>
     *
     * @since  3.0.0
     */
    public array $contentLanguages = [];

    /**
     * The requests waiting to be told the product can be bought again, any of its variants, for its Stock tab: 0 for a
     * new product, or for a user who may not open the Stock alerts list.
     *
     * @since  3.0.0
     */
    public int $stockAlertsWaiting = 0;

    /**
     * The buttons of a saved product's Stock tab, each opening a grid in a window: its stock movements, its orders,
     * and, while somebody waits for it, the requests waiting, counted on the button. Grids that already page, sort
     * and filter; nothing is read here.
     *
     * @param int $itemId The product.
     * @param int $waiting The requests waiting for it ({@see self::$stockAlertsWaiting}).
     *
     * @return list<array{id: string, icon: string, text: string, desc: string, url: string}> Each button: the window's
     *                                                                                        id, the icon of the menu's it shows, its words, its title's language key and the grid's address.
     *
     * @since  3.0.0
     */
    public static function logisticsPanels(int $itemId, int $waiting): array
    {
        $panels = [
            [
                'id' => 'alfaItemMovementsModal',
                'icon' => 'inventory.svg',
                'text' => Text::_('COM_ALFA_ITEM_SHOW_MOVEMENTS'),
                'desc' => 'COM_ALFA_ITEM_SHOW_MOVEMENTS_DESC',
                'url' => 'index.php?option=com_alfa&view=inventorymovements&tmpl=component&modal=1&filter[search]=id:' . $itemId,
            ],
            [
                'id' => 'alfaItemOrdersModal',
                'icon' => 'orders.svg',
                'text' => Text::_('COM_ALFA_ITEM_SHOW_ORDERS'),
                'desc' => 'COM_ALFA_ITEM_SHOW_ORDERS_DESC',
                'url' => 'index.php?option=com_alfa&view=orders&tmpl=component&modal=1&filter[item_id]=' . $itemId,
            ],
        ];

        if ($waiting > 0) {
            $panels[] = [
                'id' => 'alfaItemStockAlertsModal',
                'icon' => 'stockalerts.svg',
                'text' => Text::plural('COM_ALFA_ITEM_STOCK_ALERTS_WAITING', $waiting),
                'desc' => 'COM_ALFA_ITEM_STOCK_ALERTS_WAITING_DESC',
                'url' => 'index.php?option=com_alfa&view=stockalerts&tmpl=component&modal=1&filter[item_id]=' . $itemId
                    . '&filter[state]=waiting',
            ];
        }

        return $panels;
    }

    /**
     * Where the outcome of a save made in a variant's Edit window waits for the window drawn after it, in the user
     * state, one key per variant: {@see self::studioUrl()}.
     *
     * @since  3.0.0
     */
    public const STUDIO_OUTCOME = 'com_alfa.studio.outcome';

    /**
     * The one combination the Studio popup edits; null on any other layout.
     *
     * @since  3.0.0
     */
    public ?object $studioCombination = null;

    /**
     * The outcome of the save the Studio popup was drawn after, read once: whether the variant was saved and whether
     * the window then closes (Save & Close); null when the window was opened, not saved.
     *
     * @var array{saved: bool, close: bool}|null
     *
     * @since  3.0.0
     */
    public ?array $studioOutcome = null;

    /**
     * The Studio popup's shipping and payment choices for the combination, by kind (shipment, payment): the choice,
     * the methods it names and the methods it may name.
     *
     * @var array<string, array<string, mixed>>
     *
     * @since  3.0.0
     */
    public array $studioMethods = [];

    /**
     * Render the edit form view.
     *
     * @param string|null $tpl The name of the template file to parse
     *
     * @return void
     *
     * @since  1.0.0
     */
    public function display($tpl = null)
    {
        parent::display($tpl);
    }

    /**
     * Prepare the view: add the 'task' control field to the form; the form's layout carries the return address.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function initializeView()
    {
        // The items list's price window draws the product's prices only: nothing else of the item form is loaded.
        if ($this->getLayout() === 'prices') {
            $this->initializePriceWindow();

            return;
        }

        // The items list's stock window draws the product's stock only, likewise.
        if ($this->getLayout() === 'stock') {
            $this->initializeStockWindow();

            return;
        }

        parent::initializeView();

        $input = Factory::getApplication()->getInput();

        // Add form control fields
        $this->form
            ->addControlField('task', '');

        // "Fields & combinations" popup data: category-scoped fields with pools,
        // this item's assignments/subsets. Availability follows the SAVED
        // categories; after changing categories, save to refresh the list.
        $this->itemFieldsData = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getFieldsPopupData(
            itemId:      (int) ($this->item->id ?? 0),
            categoryIds: (array) ($this->item->categories ?? []),
        );

        // The variant combinations grid (explicitly generated in the popup;
        // variant-toggled fields).
        $this->itemCombinations = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getCombinations(
            itemId: (int) ($this->item->id ?? 0),
        );

        // Overridable-field descriptors derived from forms/item.xml: labels,
        // types, options and multilingual-ness come from the form definitions.
        // A virtual product's variants are offered no weight or sizes: the
        // Edit window draws these fields, and what a variant holds of its own
        // is counted from them (the window's tab badges, the table's tags).
        $this->combinationOverrideFields = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getCombinationOverrideDescriptors(
            virtual: !empty($this->item->is_virtual),
        );

        // Downloadable files for the Downloads tab (empty for new items; the
        // tab asks to save first, uploads need the item id).
        $this->itemDownloads = \Alfa\Component\Alfa\Administrator\Service\Download\Entitlements::getFilesForItem(
            itemId: (int) ($this->item->id ?? 0),
        );

        // The Stock tab's count of the requests waiting for the product, linked to the Stock alerts list: one read on
        // the table's key, for a product saved and a user who may open the list.
        $itemId = (int) ($this->item->id ?? 0);

        if ($itemId > 0 && AlfaHelper::mayOpenScreen(view: 'stockalerts', layout: '', id: 0, user: $this->getCurrentUser())) {
            $this->stockAlertsWaiting = (new StockAlerts(Factory::getContainer()->get(DatabaseInterface::class)))
                ->waitingForProduct(itemId: $itemId);
        }

        // Content languages for the per-combination translatable overrides.
        $this->contentLanguages = [];

        foreach (\Joomla\CMS\Language\LanguageHelper::getLanguages('lang_code') as $code => $language) {
            $this->contentLanguages[] = (object) [
                'tag' => $code,
                'key' => strtolower(str_replace('-', '_', $code)),
                'title' => $language->title,
            ];
        }

        // The Studio popup (layout=edit_combination) edits ONE combination in
        // its own iframe with its own save; load it fully.
        if (RequestScalar::cmd($input, 'layout') === 'edit_combination') {
            $this->studioCombination = \Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper::getCombination(
                itemId:        (int) ($this->item->id ?? 0),
                combinationId: RequestScalar::int($input, 'combination_id'),
            );

            // The outcome of the save this window is drawn after, read once and cleared: a window opened again, or
            // drawn again by the browser, reports nothing.
            $outcomeKey = self::STUDIO_OUTCOME . '.' . RequestScalar::int($input, 'combination_id');
            $outcome = Factory::getApplication()->getUserState($outcomeKey);

            if (\is_array($outcome)) {
                $this->studioOutcome = ['saved' => (bool) ($outcome['saved'] ?? false), 'close' => (bool) ($outcome['close'] ?? false)];
                Factory::getApplication()->setUserState($outcomeKey, null);
            }

            // The variant's own shipping and payment lists (none: as the product), the choice the window shows for
            // each, and the methods it may name, by the one rule of the record pickers: the published and unpublished
            // ones, and the archived or trashed ones its list holds, marked, so a save keeps them unless the operator
            // takes them off.
            $itemId = (int) ($this->item->id ?? 0);
            $combinationId = RequestScalar::int($input, 'combination_id');
            $methodsDb = Factory::getContainer()->get(DatabaseInterface::class);

            foreach (MethodKind::cases() as $kind) {
                $own = (ItemMethods::forItems($methodsDb, $kind, [$itemId])[$itemId] ?? null)?->combinations[$combinationId] ?? null;

                $this->studioMethods[$kind->value] = [
                    'choice' => ItemMethods::combinationChoice($own),
                    'ids' => array_map('intval', $own ?? []),
                    'methods' => ItemMethods::listed($methodsDb, $kind, $own ?? []),
                ];
            }
        }
    }

    /**
     * The items list's price window (layout prices): the product's own price rows in the item form's own field, bound
     * to the rows stored or, after a refused save, to the rows it posted; its variants as PriceWindow gives them; the
     * page shown in the shared action frame (actions.js).
     *
     *
     * @since  3.0.0
     */
    private function initializePriceWindow(): void
    {
        $model = Models::of($this->getModel(), ItemModel::class);
        $this->state = $model->getState();

        $itemId = (int) $this->state->get($model->getName() . '.id');
        $this->priceWindow = PriceWindow::open(itemId: $itemId, userId: (int) $this->getCurrentUser()->id);
        $this->item = (object) ['id' => $this->priceWindow->itemId, 'name' => $this->priceWindow->name];

        // A refused save's rows are shown once, for this product only.
        $app = WebApp::of(Factory::getApplication());
        $kept = KeptPost::forRecord(stateKey: PriceWindow::KEPT_POST, recordId: $itemId);
        $app->setUserState(PriceWindow::KEPT_POST, null);

        $this->form = $model->getForm(data: [], loadData: false);
        $this->form->bind([
            'id' => $itemId,
            'prices' => \is_array($kept['prices'] ?? null) ? $kept['prices'] : $model->getPrices($itemId),
        ]);

        // Back from a save: the product's figure as the list shows it now.
        if ($this->priceWindow->exists && RequestScalar::int($app->getInput(), 'saved') === 1) {
            $this->priceFigure = ItemListPrices::forItems(itemIds: [$itemId])[$itemId] ?? null;
            $this->windowCloses = RequestScalar::int($app->getInput(), 'close') === 1;
        }
    }

    /**
     * The items list's stock window (layout stock): the product's own stock in the item form's own stock field, as the
     * product form draws it (the total of its variants for a product with variants); its variants as StockWindow gives
     * them; the page shown in the shared action frame (actions.js).
     *
     *
     * @since  3.0.0
     */
    private function initializeStockWindow(): void
    {
        $model = Models::of($this->getModel(), ItemModel::class);
        $this->state = $model->getState();

        $itemId = (int) $this->state->get($model->getName() . '.id');
        $this->stockWindow = StockWindow::open(itemId: $itemId, userId: (int) $this->getCurrentUser()->id);
        $this->item = (object) ['id' => $this->stockWindow->itemId, 'name' => $this->stockWindow->name];

        $this->form = $model->getForm(data: [], loadData: false);
        $this->form->bind(['id' => $itemId]);

        // The field is shown whatever the product's tracking: the window draws no tracking switch for its showon to read.
        $this->form->setFieldAttribute('stock', 'showon', '');

        // Back from a save: the product's Stock (the cell that opened the window: a product with variants, or any on a
        // shop with several locations) and Available cells as the list draws them now.
        if ($this->stockWindow->exists && RequestScalar::int(Factory::getApplication()->getInput(), 'saved') === 1) {
            if ($this->stockWindow->variants !== StockWindow::VARIANTS_NONE || $this->stockWindow->perLocation) {
                $this->stockCells['stock'] = ItemListCells::stock(
                    itemId: $itemId,
                    canEdit: AlfaHelper::can(section: 'items', action: 'edit', user: $this->getCurrentUser()),
                );
            }

            $this->stockCells['availability'] = ItemListCells::availability(itemId: $itemId);
            $this->windowCloses = RequestScalar::int(Factory::getApplication()->getInput(), 'close') === 1;
        }
    }

    /**
     * The address of a variant's Edit window (the Studio): the one its row's Edit button opens, its form posts to and
     * its save comes back to, always the same, so the tab Joomla's tab set remembers for the address (by the address,
     * joomla-tab's recall) is the tab the window shows again after an Apply. The outcome of a save travels in the user
     * state ({@see self::STUDIO_OUTCOME}), never in the address.
     *
     *   item 12, variant 34 -> index.php?option=com_alfa&view=item&layout=edit_combination&tmpl=component&id=12&combination_id=34
     *
     * @param int $itemId The product.
     * @param int $combinationId The variant.
     *
     * @return string The address, routed.
     *
     * @since  3.0.0
     */
    public static function studioUrl(int $itemId, int $combinationId): string
    {
        return Route::_(
            'index.php?option=com_alfa&view=item&layout=edit_combination&tmpl=component&id=' . $itemId . '&combination_id=' . $combinationId,
            false,
        );
    }

    /**
     * Build the edit toolbar: lock the main menu and add Apply/Save, Save & New,
     * Save as Copy and Cancel buttons according to the current user permissions.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function addToolbar()
    {
        Factory::getApplication()->getInput()->set('hidemainmenu', true);

        // The Studio popup gets its own native toolbar, never the item's.
        if ($this->getLayout() === 'edit_combination') {
            $this->addCombinationToolbar();

            return;
        }

        if ($this->getLayout() === 'prices') {
            $this->addPriceWindowToolbar();

            return;
        }

        if ($this->getLayout() === 'stock') {
            $this->addStockWindowToolbar();

            return;
        }

        $user = $this->getCurrentUser();
        $userId = $user->id;
        $isNew = ($this->item->id == 0);
        $checkedOut = !(\is_null($this->item->checked_out) || $this->item->checked_out == $userId);

        $canCreate = AlfaHelper::can(section: 'items', action: 'create', user: $user);
        $canEdit = AlfaHelper::can(section: 'items', action: 'edit', user: $user);

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_ITEM'), 'generic');

        // Apply reopens the saved record, which needs edit even when the record is new.
        if (!$checkedOut && ($isNew ? ($canCreate && $canEdit) : $canEdit)) {
            ToolbarHelper::apply('item.apply', 'JTOOLBAR_APPLY');
        }

        // If not checked out, can save the item: a new record under create, an existing one under edit.
        if (!$checkedOut && ($isNew ? $canCreate : $canEdit)) {
            ToolbarHelper::save('item.save', 'JTOOLBAR_SAVE');
        }

        if (!$checkedOut && $canCreate) {
            ToolbarHelper::custom('item.save2new', 'save-new.png', 'save-new_f2.png', 'JTOOLBAR_SAVE_AND_NEW', false);
        }

        // Save as Copy reopens the new copy, so it needs edit as well as create.
        if (!$isNew && $canCreate && $canEdit) {
            ToolbarHelper::custom('item.save2copy', 'save-copy.png', 'save-copy_f2.png', 'JTOOLBAR_SAVE_AS_COPY', false);
        }

        $this->addPreviewButton(isNew: $isNew);

        CloseButton::add(toolbar: $this->htmlDocument()->getToolbar(), task: 'item.cancel', isNew: $isNew);
    }

    /**
     * Preview: the product's storefront page, in a window over this screen or in a new tab, under one control. Only
     * a saved, published product has a page for the shopper, so the control is disabled until then; the save that
     * publishes the product reloads the form with it enabled. The window is the shared modal (Alfa.openActionFrame,
     * through the link's data-action-frame-link), with the Alfa loader while the page loads, 90vh tall, the page shown
     * as the shopper sees it; without the modal's script the link opens the page itself.
     *
     * Disabled is the toolbar's own state: the disabled class on the button, the one the toolbar's web component sets
     * while a list button waits for a selection. The dropdown ignores a toggle that carries it.
     *
     * @param bool $isNew Whether the product has no id yet
     *
     * @since  3.0.0
     */
    private function addPreviewButton(bool $isNew): void
    {
        $canPreview = !$isNew && (int) ($this->item->state ?? 0) === 1;
        $url = $this->previewUrl();

        $dropdown = $this->htmlDocument()->getToolbar()->dropdownButton('preview')
            ->text('JGLOBAL_PREVIEW')
            ->toggleSplit(false)
            ->icon('icon-eye')
            ->buttonClass('btn btn-action' . ($canPreview ? '' : ' disabled'));

        $childBar = $dropdown->getChildToolbar();

        // The storefront page in the shared modal: an iframe of the same site, which the site's frame policy allows.
        if ($canPreview) {
            $this->getDocument()->getWebAssetManager()
                ->useScript('bootstrap.modal')
                ->useScript('com_alfa.actions');
        }

        $childBar->linkButton('preview-window', 'COM_ALFA_PREVIEW_IN_WINDOW')
            ->url($url)
            ->icon('icon-eye')
            // The toolbar writes attribute values as given, so the title is escaped here.
            ->attributes([
                'data-action-frame-link' => '',
                'data-frame-title' => htmlspecialchars(Text::_('JGLOBAL_PREVIEW'), ENT_QUOTES, 'UTF-8'),
                'data-frame-height' => '90vh',
                'data-frame-plain' => '',
            ]);

        $childBar->linkButton('preview-tab', 'COM_ALFA_PREVIEW_IN_NEW_TAB')
            ->url($url)
            ->icon('icon-new-tab')
            ->target('_blank');
    }

    /**
     * The product's storefront address: its page under its default category (its first category when none is
     * marked default), in the site's default language when the shop is multilingual.
     *
     *
     * @since  3.0.0
     */
    private function previewUrl(): string
    {
        $categories = array_values((array) ($this->item->categories ?? []));
        $categoryId = (int) ($this->item->id_category_default ?? 0) ?: (int) ($categories[0] ?? 0);
        $url = 'index.php?option=com_alfa&view=item&id=' . (int) $this->item->id
            . ($categoryId > 0 ? '&category_id=' . $categoryId : '');

        if (Multilanguage::isEnabled()) {
            $url .= '&lang=' . ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        }

        return Route::link(client: 'site', url: $url, xhtml: false, absolute: true);
    }

    /**
     * The price window's toolbar, as Joomla's own windows have it: Save writes the prices through the item save
     * (item.applyPrices) and keeps the window open, Save & Close (item.savePrices) closes it once they are saved; Open
     * in the product leaves the list for the product form, on its Prices & variants tab; Close closes the window
     * (item-window.js). A window shown read only (another user holds the product) has neither Save.
     *
     * @since  3.0.0
     */
    private function addPriceWindowToolbar(): void
    {
        $toolbar = $this->htmlDocument()->getToolbar();
        $window = $this->priceWindow;

        // The title is printed as markup: the product's name is text.
        ToolbarHelper::title(Text::sprintf('COM_ALFA_PRICE_WINDOW_TITLE', $this->escape($window->name)), 'generic');

        // Changing the prices is editing the product.
        if ($window->editable() && AlfaHelper::can(section: 'items', action: 'edit', user: $this->getCurrentUser())) {
            $toolbar->apply('item.applyPrices');
            $toolbar->save('item.savePrices');
        }

        if ($window->exists) {
            // On the product form's tab the window is about.
            $toolbar->linkButton('price-window-product', 'COM_ALFA_PRICE_WINDOW_OPEN_PRODUCT')
                ->url($window->productLink())
                ->icon('icon-edit')
                ->target('_top');
        }

        // Outside the frame (the page opened on its own) Close goes back to the products.
        $toolbar->standardButton('price-window-close', 'JTOOLBAR_CLOSE')
            ->icon('icon-times')
            ->buttonClass('btn btn-danger')
            ->attributes(['data-item-window-close' => Route::_('index.php?option=com_alfa&view=items', false)]);
    }

    /**
     * The stock window's toolbar, as the price window's: Save writes the stock through the item save (item.applyStock)
     * and keeps the window open, Save & Close (item.saveStock) closes it once it is saved; Open in the product leaves the
     * list for the product form, on the tab of its variants or of its own stock; Close closes the window
     * (item-window.js). A window shown read only (another user holds the product) has neither Save.
     *
     * @since  3.0.0
     */
    private function addStockWindowToolbar(): void
    {
        $toolbar = $this->htmlDocument()->getToolbar();
        $window = $this->stockWindow;

        // The title is printed as markup: the product's name is text.
        ToolbarHelper::title(Text::sprintf('COM_ALFA_STOCK_WINDOW_TITLE', $this->escape($window->name)), 'generic');

        // Changing the stock is editing the product.
        if ($window->editable() && AlfaHelper::can(section: 'items', action: 'edit', user: $this->getCurrentUser())) {
            $toolbar->apply('item.applyStock');
            $toolbar->save('item.saveStock');
        }

        if ($window->exists) {
            // On the product form's tab the window is about.
            $toolbar->linkButton('stock-window-product', 'COM_ALFA_STOCK_WINDOW_OPEN_PRODUCT')
                ->url($window->productLink())
                ->icon('icon-edit')
                ->target('_top');
        }

        // Outside the frame (the page opened on its own) Close goes back to the products.
        $toolbar->standardButton('stock-window-close', 'JTOOLBAR_CLOSE')
            ->icon('icon-times')
            ->buttonClass('btn btn-danger')
            ->attributes(['data-item-window-close' => Route::_('index.php?option=com_alfa&view=items', false)]);
    }

    /**
     * Native toolbar for the Combination Studio popup: Apply saves and stays
     * in the dialog, Save saves and closes it (the parent item screen
     * re-renders deferred, when the dialog actually closes), Close just
     * notifies the parent. Mirrors the order-edit shipment popup pattern.
     *
     *
     * @since  2.0.0
     */
    protected function addCombinationToolbar(): void
    {
        $toolbar = $this->htmlDocument()->getToolbar();

        ToolbarHelper::title(Text::_('COM_ALFA_TITLE_COMBINATION_EDIT'), 'generic');

        // Saving a variant is editing its product.
        if (AlfaHelper::can(section: 'items', action: 'edit', user: $this->getCurrentUser())) {
            $toolbar->apply('item.applyCombination');
            $toolbar->save('item.saveCombination');
        }

        $toolbar->standardButton('cancel', 'JTOOLBAR_CLOSE')
            ->icon('icon-times')
            ->onclick('window.alfaStudioCancel();');
    }
}

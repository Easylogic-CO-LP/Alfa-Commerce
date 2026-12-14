<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFailedCopyRedirect;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasFormPermissions;
use Alfa\Component\Alfa\Administrator\Controller\Traits\HasInlineEditTrait;
use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Field\SectionvariablesField;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\ItemListCells;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualAliasConfig;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CombinationService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemOptionService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceRowDates;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesStateChanged;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceWindow;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuInUseException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockStateChanged;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockWindow;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryCommands;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryContext;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryReservedFloorException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockHeldRefusedException;
use Alfa\Component\Alfa\Administrator\Service\ItemFields\ItemFieldActions;
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PricePreview;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\View\Item\HtmlView as ItemHtmlView;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\FormController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Versioning\VersionableControllerTrait;
use Joomla\Database\Exception\ConnectionFailureException;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\ParameterType;
use mysqli_sql_exception;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Item controller class.
 *
 * @since  1.0.0
 */
class ItemController extends FormController
{
    use VersionableControllerTrait;
    use HasFormPermissions;
    use HasFailedCopyRedirect;
    use HasInlineEditTrait;
    use JsonRefusalTrait;

    /**
     * Base table backing the inline quick-edit endpoints.
     *
     * @since  2.0.0
     */
    private const INLINE_TABLE = '#__alfa_items';

    /**
     * Primary column of this entity's per-language aux tables.
     *
     * @since  2.0.0
     */
    private const INLINE_PRIMARY_COLUMN = 'id_item';

    /**
     * Fields the items list may quick-edit. An explicit whitelist: anything
     * else is refused before a single row is read.
     *
     * @since  2.0.0
     */
    private const INLINE_FIELDS = ['name', 'sku', 'stock'];

    /**
     * Maximum SKU length, mirroring #__alfa_items.sku varchar(255). The column
     * carries no uniqueness constraint and the edit form declares none, so the
     * inline editor enforces length only, never a rule the full form permits.
     *
     * @since  2.0.0
     */
    private const SKU_MAX_LENGTH = 255;

    /**
     * The stock editor's figures, as the item form posts them: the plain figure,
     * the per-location figures and the baselines they were rendered with.
     *
     * @since  2.0.0
     */
    private const STOCK_EDITOR_KEYS = ['stock', 'inventory_stock', 'inventory_stock_baseline'];

    protected $view_list = 'items';

    /**
     * Carry the stock editor's raw figures into the validated data, and store the price rows' periods as UTC.
     *
     * The per-location figures and their baselines are not declared form fields,
     * so validation drops them, and the declared plain figure comes back filtered.
     * A failed save keeps the validated data as the form's post; copied raw here,
     * the redisplayed form shows exactly what the operator typed, with the
     * baselines of its first rendering, so the next save still sees the change.
     *
     * The price rows are posted inside one field, so Joomla's filtering never reaches a row's calendar dates: they
     * arrive as typed, in the operator's time zone, and are turned into the stored UTC values here, the one place the
     * item screen's post passes and the REST API's does not.
     *
     * @param BaseDatabaseModel $model The item model.
     * @param array $validData The validated form data.
     *
     * @return array The data to save.
     *
     * @since  2.0.0
     */
    protected function preSaveHook(BaseDatabaseModel $model, array $validData = []): array
    {
        $raw = $this->input->post->get('jform', [], 'array');

        foreach (self::STOCK_EDITOR_KEYS as $key) {
            if (\is_array($raw) && \array_key_exists($key, $raw)) {
                $validData[$key] = $raw[$key];
            }
        }

        $prices = self::postedPriceRows(rows: $validData['prices'] ?? null, form: \is_array($raw) ? $raw : []);

        if ($prices !== null) {
            $validData['prices'] = $prices;
        }

        return parent::preSaveHook(model: $model, validData: $validData);
    }

    /**
     * Posted price rows with their periods as the table stores them: typed in the operator's time zone, stored as UTC.
     *
     * @param array $rows The posted rows.
     *
     * @return array The rows.
     *
     * @since  3.0.0
     */
    private static function storedPriceRows(array $rows): array
    {
        return array_map(static fn ($row) => \is_array($row) ? PriceRowDates::stored(row: $row) : $row, $rows);
    }

    /**
     * The product's own price rows a form posts, as the save writes them: its rows, their periods stored as UTC; none at
     * all when its editor was on the page and held no row (the editor's presence marker, prices_posted), so the save
     * removes every row; null when the form had no editor, so the save keeps them. The product form and the items
     * list's price window read their post by this one rule; a REST or code write that leaves prices out keeps them.
     *
     * @param mixed $rows The rows posted: the validated field's value, or the form's as posted.
     * @param array $form The form as posted (jform).
     *
     * @return array|null The rows to write; null to keep the stored ones.
     *
     * @since  3.0.0
     */
    private static function postedPriceRows(mixed $rows, array $form): ?array
    {
        if (\is_array($rows)) {
            return self::storedPriceRows(rows: $rows);
        }

        return (string) ($form['prices_posted'] ?? '') === '1' ? [] : null;
    }

    /**
     * Method to run batch operations.
     *
     * @param object $model The model.
     *
     * @return bool True if successful, false otherwise and internal error is set.
     *
     * @since  1.0.0
     */
    public function batch($model = null)
    {
        $this->checkToken();

        // Preset the redirect
        $this->setRedirect(Route::_('index.php?option=com_alfa&view=items' . $this->getRedirectToListAppend(), false));

        // Batch rewrites categories, manufacturers and visibility of every selected item, and
        // the model's batch commands check nothing per record: the permission is asked here.
        if (!AlfaHelper::can(section: 'items', action: 'edit', user: $this->app->getIdentity())) {
            $this->setMessage(Text::_('JLIB_APPLICATION_ERROR_BATCH_CANNOT_EDIT'), 'error');

            return false;
        }

        // Set the model
        $model = Models::of($this->getModel('Item', 'Administrator', []), ItemModel::class);

        return parent::batch($model);
    }

    /**
     * Inline quick-edit: render the on-demand editor for one list field.
     *
     *   name   translatable: one input per installed content language,
     *          values exactly as stored (no fallback), so the editor shows
     *          empty where a translation is missing;
     *   sku    a single text input, offered only while the product owns its
     *          identity (no combinations);
     *   stock  one numeric input per location holding the ABSOLUTE on-hand
     *          count from the stock records, each carrying that figure as its
     *          baseline; offered only while the product is current (not
     *          archived) and is one inventory unit (no current combinations,
     *          stock managed).
     *
     *
     * @since  2.0.0
     */
    public function inlineLoad(): void
    {
        $this->assertInlineAuthorised();

        try {
            $id = RequestScalar::int($this->input, 'id');
            $field = RequestScalar::cmd($this->input, 'element');

            if ($id <= 0 || !\in_array($field, self::INLINE_FIELDS, true)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_UNSUPPORTED_FIELD'));
            }

            $this->assertRecordUnlocked(id: $id, table: self::INLINE_TABLE);

            if ($field === 'name') {
                $html = $this->renderInlineMultilingualEditor(
                    id:            $id,
                    table:         self::INLINE_TABLE,
                    primaryColumn: self::INLINE_PRIMARY_COLUMN,
                    field:         $field,
                );

                $this->sendInlineJson(true, '', ['html' => $html]);

                return;
            }

            if ($field === 'sku' && $this->countCombinations(itemId: $id) > 0) {
                // Variants carry their own SKU; the item-level one is inert once they exist, so the editor offers the
                // variants' SKUs, one box each, as the per-location stock editor offers a box per location.
                $variants = $this->inlineSkuVariants(itemId: $id);
                $placeholder = trim((string) $this->loadItemColumn(itemId: $id, column: 'sku'));
                $layouts = ['component' => 'com_alfa', 'client' => 1];

                $inner = LayoutHelper::render(
                    'inline.skus',
                    [
                        'variants' => array_map(static fn (object $variant): array => [
                            'id' => (int) $variant->id,
                            'label' => (string) $variant->label,
                            'sku' => (string) $variant->sku,
                        ], $variants),
                        'placeholder' => $placeholder !== '' ? $placeholder : '-',
                        'hint' => Text::_('COM_ALFA_INLINE_SKU_VARIANTS_HINT'),
                    ],
                    null,
                    $layouts,
                );

                $this->sendInlineJson(true, '', [
                    'html' => LayoutHelper::render('inline.editor', ['inner' => $inner], null, $layouts),
                ]);

                return;
            }

            if ($field === 'sku') {
                $this->sendInlineJson(true, '', [
                    'html' => $this->renderInlineScalarEditor(
                        value:     (string) $this->loadItemColumn(itemId: $id, column: 'sku'),
                        type:      'text',
                        maxlength: self::SKU_MAX_LENGTH,
                        hint:      Text::_('COM_ALFA_INLINE_SKU_HINT'),
                    ),
                ]);

                return;
            }

            // The stock, the last of INLINE_FIELDS.
            $this->assertStockInlineEditable(itemId: $id);

            $availability = new InventoryAvailabilityService();
            $locations = $availability->locationBreakdown(itemId: $id);

            if ($locations === []) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_NO_LOCATION'));
            }

            $layouts = ['component' => 'com_alfa', 'client' => 1];

            // Each input carries its rendered figure as its baseline, so the save
            // below only acts on the figures the operator actually changed.
            $inner = LayoutHelper::render(
                'inline.locations',
                [
                    'locations' => $locations,
                    'single' => \count($locations) <= 1,
                    'hint' => Text::sprintf(
                        'COM_ALFA_INLINE_STOCK_HINT',
                        InventoryAvailabilityService::formatQuantity(
                            value: $availability->availability(itemId: $id)['salable'],
                        ),
                    ),
                ],
                null,
                $layouts,
            );

            $this->sendInlineJson(true, '', [
                'html' => LayoutHelper::render('inline.editor', ['inner' => $inner], null, $layouts),
            ]);

            return;
        } catch (Throwable $e) {
            $this->sendInlineJson(false, ErrorText::of($e));
        }
    }

    /**
     * Inline quick-edit: persist a field edited from the items list. One
     * self-contained branch per field, each responsible for its own guards:
     * the client's markers are a UX affordance, never an authorisation.
     *
     *
     * @since  2.0.0
     */
    public function inlineSave(): void
    {
        $this->assertInlineAuthorised();

        try {
            $payload = $this->readInlineJsonBody();
            $id = (int) ($payload['id'] ?? 0);
            $field = (string) ($payload['field'] ?? '');

            if ($id <= 0) {
                throw new RuntimeException(Text::_('COM_ALFA_ERROR_INVALID_ITEM_ID'));
            }

            if (!\in_array($field, self::INLINE_FIELDS, true)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_UNSUPPORTED_FIELD'));
            }

            $this->assertRecordUnlocked(id: $id, table: self::INLINE_TABLE);

            if ($field === 'name') {
                $values = $payload['values'] ?? [];
                // The search document leads with the item name, so an inline rename
                // rebuilds it, marked first under the item's lock as the full save is.
                $change = ProjectionManager::markChange(itemId: $id);

                try {
                    $display = $this->saveInlineMultilingualField(
                        id:            $id,
                        table:         self::INLINE_TABLE,
                        primaryColumn: self::INLINE_PRIMARY_COLUMN,
                        field:         $field,
                        values:        \is_array($values) ? $values : [],
                        aliasFields:   MultilingualAliasConfig::FIELDS[self::INLINE_TABLE],
                        aliasScope:    MultilingualAliasConfig::SCOPE[self::INLINE_TABLE],
                    );
                } finally {
                    ProjectionManager::rebuildChanged(change: $change);
                }

                $this->sendInlineSaved(entity: 'item', id: $id, display: $display);

                return;
            }

            if ($field === 'sku' && $this->countCombinations(itemId: $id) > 0) {
                $this->sendInlineSaved(entity: 'item', id: $id, display: $this->saveInlineVariantSkus(itemId: $id, payload: $payload));

                return;
            }

            if ($field === 'sku') {
                // An identifier, never markup: tags are stripped outright rather
                // than reusing the form's safehtml, which would let them reach
                // order-line snapshots. A SKU names one product or variant: the
                // registry refuses one another unit holds, as the item save does.
                $value = trim(InputFilter::getInstance()->clean((string) ($payload['value'] ?? ''), 'string'));

                if (mb_strlen($value) > self::SKU_MAX_LENGTH) {
                    throw new RuntimeException(
                        Text::sprintf('COM_ALFA_INLINE_SKU_TOO_LONG', self::SKU_MAX_LENGTH),
                    );
                }

                $db = Factory::getContainer()->get('DatabaseDriver');
                $modified = Factory::getDate()->toSql();
                $userId = (int) $this->app->getIdentity()->id;

                // The search document folds the item SKU into its haystack, so a
                // stale index would keep matching the OLD identifier for ever: the
                // item is marked first under its lock and rebuilt after the write.
                $change = ProjectionManager::markChange(itemId: $id);

                // The row and the registry in one transaction: a SKU in use leaves both as they were.
                $skusBefore = SkuIndex::skusOf(itemId: $id);
                $db->transactionStart(true);

                try {
                    // A targeted three-column UPDATE, never Table::store(): stock and
                    // available_quantity on this row are service-maintained caches and
                    // a load-then-store round trip would rewrite them from a stale read.
                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->quoteName(self::INLINE_TABLE))
                            ->set($db->quoteName('sku') . ' = :sku')
                            ->set($db->quoteName('modified') . ' = :modified')
                            ->set($db->quoteName('modified_by') . ' = :modifiedBy')
                            ->where($db->quoteName('id') . ' = :id')
                            ->bind(':sku', $value)
                            ->bind(':modified', $modified)
                            ->bind(':modifiedBy', $userId, ParameterType::INTEGER)
                            ->bind(':id', $id, ParameterType::INTEGER),
                    )->execute();

                    SkuIndex::keep(itemId: $id, before: $skusBefore);
                    TransactionState::commitLevel(db: $db);
                } catch (Throwable $e) {
                    TransactionState::rollBackLevel(db: $db, failure: $e);

                    throw $e;
                } finally {
                    ProjectionManager::rebuildChanged(change: $change);
                }

                $this->sendInlineSaved(entity: 'item', id: $id, display: $value);

                return;
            }

            // The stock, the last of INLINE_FIELDS.
            $posted = $payload['values'] ?? null;
            $baselines = $payload['baselines'] ?? null;

            if (!\is_array($posted) || $posted === []) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_INVALID'));
            }

            // Re-derived server-side: the cell's marker only decides whether a
            // pencil appears, it never decides whether a write is allowed.
            $this->assertStockInlineEditable(itemId: $id);

            $availability = new InventoryAvailabilityService();
            $offered = [];

            // Offered location id => its title, for the refusal texts.
            foreach ($availability->locationBreakdown(itemId: $id) as $row) {
                $offered[(int) $row['location_id']] = (string) $row['title'];
            }

            // THE WHOLE PAYLOAD IS CHECKED BEFORE ANYTHING MOVES. Every posted
            // figure must come with the figure the editor rendered for it: a
            // figure equal to its baseline is one the operator left alone, and
            // leaving it alone must not undo a movement that happened while the
            // editor was open. "Equal" is decided at display precision, the
            // precision the baseline was rendered at.
            $targets = [];

            foreach ($posted as $rawLocation => $rawValue) {
                $locationId = (int) $rawLocation;

                // A location the editor never offered is not a location this
                // request may write to, whatever the client posted.
                if ($locationId <= 0 || !isset($offered[$locationId])) {
                    throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_NOT_EDITABLE'));
                }

                $raw = \is_scalar($rawValue) ? trim((string) $rawValue) : '';
                $baseline = \is_array($baselines) && \array_key_exists($rawLocation, $baselines)
                    && \is_scalar($baselines[$rawLocation])
                    ? trim((string) $baselines[$rawLocation])
                    : '';

                if ($raw === '' || !is_numeric($raw) || $baseline === '' || !is_numeric($baseline)) {
                    throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_INVALID'));
                }

                if (
                    InventoryAvailabilityService::formatQuantity(value: (float) $raw)
                    === InventoryAvailabilityService::formatQuantity(value: (float) $baseline)
                ) {
                    continue;
                }

                $targets[$locationId] = (float) $raw;
            }

            $applied = 0;

            // EVERY REFUSAL THAT CAN BE KNOWN IS FOUND BEFORE THE FIRST WRITE: a
            // figure that would add stock at a disabled location, one below the
            // floor, one that would lower a location's stock below what open
            // orders have reserved there (or lower it at all while it is already
            // below them), or a product whose figures have no stock records
            // behind them (or which is held until they are repaired) refuses the
            // whole correction, and nothing moves. ONE CORRECTION, ALL OR NOTHING:
            // a changed figure is an absolute target the kernel converges the
            // locked record to, one command per location, so the ledger keeps
            // saying WHERE; a refusal the checks could not foresee (a location
            // disabled, stock moved or reserved in between) rolls back every
            // location already converged.
            $refusals = [];

            if ($targets !== []) {
                $correction = InventoryCommands::adjust()
                    ->source(type: 'catalog_edit', id: $id)
                    ->by(context: new InventoryContext(
                        userId: (int) $this->app->getIdentity()->id,
                        note:   Text::_('COM_ALFA_INLINE_STOCK_NOTE'),
                    ));

                foreach ($targets as $locationId => $target) {
                    $correction->set(itemId: $id, combinationId: null, locationId: $locationId, quantity: $target);
                }

                $outcome = $correction->apply();
                $applied = $outcome->operations();
                $refusals = $outcome->problems === [] ? [] : $this->inlineTargetRefusals(problems: $outcome->problemsAsStated(), titles: $offered);
                $e = $outcome->failure;

                if ($outcome->unapplied || $e !== null) {
                    $locationId = (int) (array_keys($targets)[(int) $outcome->failedLine] ?? 0);

                    // Null means the kernel found no stock unit to converge: the
                    // product was archived, grew variants or stopped tracking since
                    // the gate ran. Read after the rollback, the product's state is
                    // the one the kernel judged, so an archived product is refused
                    // with the reason the dry run gives it.
                    $message = ($e !== null ? ErrorText::of($e) : null) ?? (CombinationState::isCurrent(state: $this->loadItemColumn(itemId: $id, column: 'state'))
                        ? Text::_('COM_ALFA_INLINE_STOCK_NOT_EDITABLE')
                        : Text::_('COM_ALFA_ITEM_STOCK_REASON_ARCHIVED'));

                    // The detail goes to the component log; the merchant gets the
                    // reason in the back office's words where one exists.
                    Log::add(
                        entry: sprintf(
                            'Inline stock correction refused for item %d at location %d, nothing applied: %s',
                            $id,
                            $locationId,
                            $e !== null ? ErrorText::of($e) : 'the product is archived, has variants now or no longer tracks stock',
                        ),
                        priority: Log::WARNING,
                        category: 'com_alfa.inventory',
                    );

                    $refusals[] = match (true) {
                        $e === null => $message,
                        // Stock reserved at a location while the correction waited for
                        // its lock: the figures read under that lock, in the dry run's words.
                        $e instanceof InventoryReservedFloorException => $e->operatorMessage(),
                        // Stock figures with no stock records behind them: nothing may
                        // move until the figures are repaired on the audit page.
                        $e instanceof InventoryIntegrityException => self::ledgerMissingMessage(exception: $e),
                        // The product was archived, or stopped tracking stock, while
                        // waiting for its lock: an archived one with the dry run's reason.
                        $e instanceof InventoryUnitException => $e->reason === InventoryUnitException::ITEM_ARCHIVED
                            ? Text::_('COM_ALFA_ITEM_STOCK_REASON_ARCHIVED')
                            : Text::_('COM_ALFA_INLINE_STOCK_NOT_EDITABLE'),
                        default => ErrorText::of($e),
                    };
                }
            }

            $refusals = array_values(array_unique($refusals));

            // Read back the column the list's Stock cell shows (the stock
            // projection the inventory service keeps with the stock records), so
            // the cell agrees with the refreshed Available cell beside it. Never
            // echo the input, which a concurrent movement may already have shifted.
            $fresh = InventoryAvailabilityService::formatQuantity(
                value: (float) ($this->loadItemColumn(itemId: $id, column: 'stock') ?? 0.0),
            );

            // Available is DERIVED from the figure just written, so it goes
            // stale the moment stock moves. Ship the re-rendered cell with
            // every outcome, including a refusal, where the row must fall
            // back to what the product's figures say now, as the list does.
            $refresh = ['availability' => ItemListCells::availability(itemId: $id)];

            if ($refusals !== []) {
                $this->sendInlineJson(
                    false,
                    Text::sprintf('COM_ALFA_INLINE_STOCK_REFUSED', implode('; ', $refusals)),
                    ['display' => $fresh, 'refresh' => $refresh],
                );

                return;
            }

            if ($applied === 0) {
                $this->sendInlineJson(true, Text::_('COM_ALFA_INLINE_STOCK_UNCHANGED'), [
                    'display' => $fresh,
                    'refresh' => $refresh,
                ]);

                return;
            }

            $this->sendInlineJson(
                true,
                Text::sprintf('COM_ALFA_INLINE_STOCK_SAVED', $fresh),
                ['display' => $fresh, 'refresh' => $refresh],
            );

            return;
        } catch (Throwable $e) {
            $this->sendInlineJson(false, ErrorText::of($e));
        }
    }

    /**
     * Render the shared single-input editor chrome for a scalar inline field.
     *
     * @param string $value Current value, pre-formatted for display.
     * @param string $type Input type: "text" or "number".
     * @param string|null $step Number step (ignored for text).
     * @param int $maxlength Character cap; 0 = none.
     * @param string $hint One-line explanation under the input.
     *
     * @return string The rendered editor (input + Save/Cancel).
     *
     * @since  2.0.0
     */
    private function renderInlineScalarEditor(
        string $value,
        string $type = 'text',
        ?string $step = null,
        int $maxlength = 0,
        string $hint = '',
    ): string {
        $layouts = ['component' => 'com_alfa', 'client' => 1];

        $inner = LayoutHelper::render(
            'inline.text',
            [
                'value' => $value,
                'type' => $type,
                'step' => $step,
                'maxlength' => $maxlength,
                'hint' => $hint,
            ],
            null,
            $layouts,
        );

        return LayoutHelper::render('inline.editor', ['inner' => $inner], null, $layouts);
    }

    /**
     * The merchant's reading of a stock command refused because the product's
     * stock figures have no stock records behind them, or because the product is
     * held until those figures are repaired: the kernel's own translated sentence,
     * with the figure the product shows (or, when held, showed) without records.
     *
     * @param InventoryIntegrityException $exception The kernel's refusal.
     *
     *
     * @since  2.0.0
     */
    private static function ledgerMissingMessage(InventoryIntegrityException $exception): string
    {
        return $exception->operatorMessage();
    }

    /**
     * The merchant's reading of the refusals the inventory service foresees for
     * an inline stock correction ({@see InventoryService::validateTargets()}).
     *
     * A product whose figures have no stock records behind them, or which is held
     * until they are repaired, and a figure that would lower a location's stock
     * below what open orders have reserved there, are worded by the same builders
     * as the kernel's own refusals, with the figures the finding carries. Every
     * text is raw: the items list shows the answer as text, never as markup.
     *
     * @param array<int, array<string, mixed>> $problems The service's findings: location_id and code; the stock
     *                                                   and available figures of an integrity refusal; item_id,
     *                                                   combination_id, on_hand, reserved and requested of a
     *                                                   reservation floor refusal.
     * @param array<int, string> $titles Offered location id => title.
     *
     * @return list<string> One text per distinct refusal.
     *
     * @since  2.0.0
     */
    private function inlineTargetRefusals(array $problems, array $titles): array
    {
        $texts = [];

        foreach ($problems as $problem) {
            $problem = (array) $problem;
            $locationId = (int) ($problem['location_id'] ?? 0);
            $label = $titles[$locationId] ?? ('#' . $locationId);
            $code = (string) ($problem['code'] ?? '');

            $texts[] = match ($code) {
                'location_disabled' => Text::sprintf('COM_ALFA_INVENTORY_TARGET_LOCATION_DISABLED', $label),
                'negative_floor' => Text::sprintf('COM_ALFA_INVENTORY_TARGET_NEGATIVE', $label),
                'not_a_location' => Text::sprintf('COM_ALFA_INVENTORY_TARGET_NOT_A_LOCATION', '#' . $locationId),
                // The figure the product shows (or, when held, showed) without stock
                // records behind it, as the finding reports it.
                'ledger_missing', 'integrity_held' => InventoryIntegrityException::refusalText(
                    stock:     isset($problem['stock']) ? (float) $problem['stock'] : null,
                    available: isset($problem['available']) ? (float) $problem['available'] : null,
                    held:      $code === 'integrity_held',
                ),
                // Open orders hold reserved stock at that location: its on-hand may not
                // be lowered below what they hold, nor lowered at all while it is
                // already below it; the sentence names the smallest figure allowed.
                'reserved_floor' => InventoryReservedFloorException::refusalText(
                    itemId:        (int) ($problem['item_id'] ?? 0),
                    combinationId: (int) ($problem['combination_id'] ?? 0),
                    locationId:    $locationId,
                    onHand:        (float) ($problem['on_hand'] ?? 0.0),
                    reserved:      (float) ($problem['reserved'] ?? 0.0),
                    requested:     (float) ($problem['requested'] ?? 0.0),
                ),
                // The product stopped being one tracked stock unit since the gate ran.
                'not_tracked', 'identity_gone' => Text::_('COM_ALFA_INLINE_STOCK_NOT_EDITABLE'),
                // An archived product is kept only as the stock identity of its order
                // history: its stock takes no corrections, and the reason says so.
                'item_archived' => Text::_('COM_ALFA_ITEM_STOCK_REASON_ARCHIVED'),
                default => $code,
            };
        }

        return array_values(array_unique($texts));
    }

    /**
     * Read one scalar column off an item row.
     *
     * @param int $itemId The product.
     * @param string $column Column name.
     *
     * @return mixed The stored value, or null when the row is gone.
     *
     * @since  2.0.0
     */
    private function loadItemColumn(int $itemId, string $column): mixed
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        return $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName($column))
                ->from($db->quoteName(self::INLINE_TABLE))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadResult();
    }

    /**
     * The variants the list's SKU editor offers for a product: its current variants in the grid's order, with their
     * labels, while they are no more than the editor shows (ItemListCells::SKU_VARIANTS); a product with more changes
     * its variants' SKUs in its windows or in the product.
     *
     * @param int $itemId The product.
     *
     * @return list<object> The variants (id, label, sku).
     *
     * @throws RuntimeException When the product has more variants than the editor shows.
     *
     * @since  3.0.0
     */
    private function inlineSkuVariants(int $itemId): array
    {
        $variants = array_values(ItemFieldsAdminHelper::getCombinations(itemId: $itemId, limit: ItemListCells::SKU_VARIANTS + 1));

        if (\count($variants) > ItemListCells::SKU_VARIANTS) {
            throw new RuntimeException(Text::sprintf('COM_ALFA_INLINE_SKU_VARIANTS_TOO_MANY', ItemListCells::SKU_VARIANTS));
        }

        return $variants;
    }

    /**
     * The list's SKU editor of a product with variants, Save: each variant's SKU as typed (values, by variant id) and as
     * its box was drawn (baselines), only the SKUs changed in the editor written, by the writer the items list's windows
     * use (ItemFieldsAdminHelper::writeSkus()), with the product's SKU registry in one transaction: a SKU another product
     * or variant holds, or that two variants take, refuses the whole edit and nothing is written, as the product form's
     * save refuses it. The search document folds the SKUs into its text, so the product is marked first and rebuilt
     * after the write.
     *
     * @param int $itemId The product.
     * @param array $payload The editor's post: values and baselines.
     *
     * @return string The cell's new display: how many variants carry their own SKU.
     *
     * @throws RuntimeException When the edit is refused; nothing is written.
     *
     * @since  3.0.0
     */
    private function saveInlineVariantSkus(int $itemId, array $payload): string
    {
        $values = $payload['values'] ?? null;
        $baselines = \is_array($payload['baselines'] ?? null) ? $payload['baselines'] : [];

        if (!\is_array($values) || $values === []) {
            throw new RuntimeException(Text::_('COM_ALFA_INLINE_SKU_VARIANT_OWNED'));
        }

        // Only the variants the editor offered: a box for any other id is not one this request may write.
        $offered = array_map(static fn (object $variant): int => (int) $variant->id, $this->inlineSkuVariants(itemId: $itemId));
        $cells = [];

        foreach ($values as $combinationId => $value) {
            if (!\in_array((int) $combinationId, $offered, true) || !\is_scalar($value)) {
                throw new RuntimeException(Text::_('COM_ALFA_INLINE_SKU_VARIANT_OWNED'));
            }

            $baseline = $baselines[$combinationId] ?? null;
            $cells[(int) $combinationId] = ['sku' => (string) $value, 'sku_baseline' => \is_scalar($baseline) ? (string) $baseline : null];
        }

        $skus = ItemFieldsAdminHelper::changedSkus(itemId: $itemId, cells: $cells);
        $refusals = ItemFieldsAdminHelper::skuRefusals(itemId: $itemId, skus: $skus, markup: false);

        if ($refusals !== []) {
            throw new RuntimeException(implode(' ', $refusals));
        }

        $display = Text::plural('COM_ALFA_ITEMS_SKU_VARIANT_COUNT', \count($offered));

        if ($skus === []) {
            return $display;
        }

        $db = Factory::getContainer()->get('DatabaseDriver');
        $change = ProjectionManager::markChange(itemId: $itemId);
        $skusBefore = SkuIndex::skusOf(itemId: $itemId);
        $db->transactionStart(true);

        try {
            ItemFieldsAdminHelper::writeSkus(itemId: $itemId, skus: $skus);
            SkuIndex::keep(itemId: $itemId, before: $skusBefore);
            TransactionState::commitLevel(db: $db);
        } catch (SkuInUseException $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            // The registry's sentence carries the SKU escaped for markup; the list shows it as text.
            throw new RuntimeException(html_entity_decode(ErrorText::of($e), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0, $e);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        } finally {
            ProjectionManager::rebuildChanged(change: $change);
        }

        return $display;
    }

    /**
     * Combinations of a product that are still in the catalogue. An archived
     * combination is kept only as the stock identity of order history, so it
     * neither owns the product's SKU nor its stock: a product whose combinations
     * are all archived is edited as a product without combinations.
     *
     * @param int $itemId The product.
     *
     *
     * @since  2.0.0
     */
    private function countCombinations(int $itemId): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->where($db->quoteName('item_id') . ' = :id')
                ->where(CombinationState::currentSql(column: $db->quoteName('state')))
                ->bind(':id', $itemId, ParameterType::INTEGER),
        )->loadResult();
    }

    /**
     * The AUTHORITATIVE stock gate, for offering the editor and for accepting its
     * save alike. An archived product is refused first: it is kept only as the
     * stock identity of its order history and takes no stock corrections. Then
     * a product that stocks PER VARIANT, whose item-level figure is a read-only
     * aggregate that no single correction can own, or that does not track stock.
     * Spreading a quantity over several locations is NOT ambiguous any more; the
     * editor asks for each location by name.
     *
     * @param int $itemId The product.
     *
     *
     * @throws RuntimeException When this product's stock is not inline-editable.
     *
     * @since  2.0.0
     */
    private function assertStockInlineEditable(int $itemId): void
    {
        if (!CombinationState::isCurrent(state: $this->loadItemColumn(itemId: $itemId, column: 'state'))) {
            throw new RuntimeException(
                Text::sprintf('COM_ALFA_ITEM_STOCK_NOT_APPLIED', Text::_('COM_ALFA_ITEM_STOCK_REASON_ARCHIVED')),
            );
        }

        // Variants next: a variant product's figure is a read-only aggregate,
        // whatever the parent row's manage_stock flag happens to say.
        if (
            $this->countCombinations(itemId: $itemId) > 0
            || (int) $this->loadItemColumn(itemId: $itemId, column: 'manage_stock') !== 1
        ) {
            throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_NOT_EDITABLE'));
        }
    }

    /**
     * The Studio popup's own save: persists ONE combination atomically -
     * identity, logistics overrides, sparse text translations, the price
     * editor rows and the variant's own gallery (#__alfa_media,
     * origin 'combination'). Redirects back to the popup layout; the layout
     * notifies the parent item screen via postMessage.
     *
     *
     * @since  2.0.0
     */
    public function saveCombination(): void
    {
        $this->persistCombination(closeAfter: 1);
    }

    /**
     * The fields of the Variables panel under each of the product's own sections, drawn again for the product's
     * categories as its form holds them now (its main category, jform[id_category_default], and its other ones,
     * jform[categories][]), while it is edited and before anything is saved: the fields of those categories and of the
     * categories above them, and those of every category (SectionvariablesField::productFieldsData()). Answers JSON
     * {fields}, the markup of the layout pagesection.variables_fields.
     *
     * @since  3.0.0
     */
    public function sectionVariables(): void
    {
        $this->requireToken('post', postOnly: true);
        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit') || AlfaHelper::can(section: 'items', action: 'create'));

        $this->app->setHeader('Content-Type', 'application/json', true);

        $form = (array) $this->input->post->get('jform', [], 'array');
        $categories = array_map('intval', array_merge([$form['id_category_default'] ?? 0], (array) ($form['categories'] ?? [])));

        try {
            echo new JsonResponse([
                'fields' => LayoutHelper::render('pagesection.variables_fields', SectionvariablesField::productFieldsData(categories: $categories), null, ['component' => 'com_alfa', 'client' => 1]),
            ]);
        } catch (Throwable $e) {
            Log::add('Product: the fields of the sections\' Variables could not be drawn again: ' . $e::class . ': ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            echo new JsonResponse(null, Text::_('COM_ALFA_ITEM_SECTION_VARIABLES_REFRESH_FAILED'), true);
        }

        $this->app->close();
    }

    /**
     * EXPLICIT combination generation: the admin picks
     * values per variant field in the grid's Generate panel; only the missing
     * tuples are created: additive and idempotent, no orphan handling.
     * Called via AJAX; the page then re-renders through item.reload so any
     * unsaved item-form state survives the round-trip.
     *
     * @return void Emits JSON {created: N} and closes the application.
     *
     * @since  2.0.0
     */
    public function generateCombinations(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $valuesByField = [];

        foreach ((array) $this->input->get('values', [], 'array') as $fieldId => $valueIds) {
            $valuesByField[(int) $fieldId] = array_map('intval', (array) $valueIds);
        }

        $itemId = RequestScalar::int($this->input, 'id');

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        try {
            // The grid's Generate, whole (ItemFieldsAdminHelper::generateFromPanel()): the dimension order is kept
            // ONLY while the set is fresh, and is reported back so the UI reloads even when no NEW rows were created.
            ['created' => $created, 'reordered' => $reordered] = ItemFieldsAdminHelper::generateFromPanel(
                itemId: $itemId,
                valuesByField: $valuesByField,
            );

            echo new \Joomla\CMS\Response\JsonResponse(['created' => $created, 'reordered' => $reordered]);
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            echo $this->databaseRefused(endpoint: 'generateCombinations', itemId: $itemId, failure: $e);
        } catch (StockHeldRefusedException $e) {
            // The product's stock still holds: the refusal as markup, its order lines linked, for the dialog.
            echo new \Joomla\CMS\Response\JsonResponse(['markup' => true], $e->markup, true);
        } catch (RuntimeException $e) {
            // Depth lock and friends: surfaced verbatim in the generator UI.
            echo new \Joomla\CMS\Response\JsonResponse($e);
        }

        $app->close();
    }

    /**
     * The variants grid's bulk Set stock (AJAX, a POST with the form token, for staff who may edit products): the
     * figure typed for each enabled stock location, set for each selected variant that keeps stock, through the stock
     * ledger by the variant's Edit window's own writer (ItemFieldsAdminHelper::bulkLocationStock()). Answered as JSON
     * {figures, variants, locations, untracked, notApplied, said, passed}: the counts of the variants set, what changed
     * in words (else why nothing did), the variants passed over as keeping no stock, and the sentences of those the
     * writer did not apply (markup: a variant that stopped keeping stock while the save waited for its lock); a refusal
     * as the dialog's markup, nothing written. A database failure, or any other, is answered as JSON too, with a plain
     * sentence, its detail in the log (com_alfa.items) and never in the answer. The page is then drawn again through
     * item.reload, so unsaved product changes survive.
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  3.0.0
     */
    public function bulkStock(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $itemId = RequestScalar::int($this->input, 'id');
        $ids = array_values(array_filter(
            array_map('intval', (array) $this->input->get('ids', [], 'array')),
            static fn (int $id): bool => $id > 0,
        ));
        $figures = (array) $this->input->get('stock', [], 'array');

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        try {
            $result = ItemFieldsAdminHelper::bulkLocationStock(itemId: $itemId, combinationIds: $ids, figures: $figures);

            // What changed, in words: the count of variants and of locations, else why nothing did.
            $said = match (true) {
                $result['variants'] > 0 => Text::plural('COM_ALFA_COMBI_BULK_STOCK_DONE', $result['variants'], Text::plural('COM_ALFA_COMBI_BULK_STOCK_AT', $result['locations'])),
                $result['figures'] === 0 => Text::_('COM_ALFA_COMBI_BULK_STOCK_EMPTY'),
                $result['untracked'] === [] && $result['notApplied'] === [] => Text::_('COM_ALFA_COMBI_BULK_STOCK_SAME'),
                default => '',
            };

            echo new \Joomla\CMS\Response\JsonResponse($result + [
                'said' => $said,
                'passed' => $result['untracked'] === [] ? '' : Text::sprintf('COM_ALFA_COMBI_BULK_STOCK_UNTRACKED', implode(', ', $result['untracked'])),
            ]);
        } catch (ExecutionFailureException | ConnectionFailureException | mysqli_sql_exception | PDOException $e) {
            // The driver's own exceptions are runtime ones too: caught first, so their text never reaches the answer.
            echo $this->databaseRefused(endpoint: 'bulkStock', itemId: $itemId, failure: $e);
        } catch (RuntimeException $e) {
            // A figure refused, each naming its variant: the dialog shows it as markup, nothing was written.
            echo new \Joomla\CMS\Response\JsonResponse(['markup' => true], $e->getMessage(), true);
        } catch (Throwable $e) {
            // Anything else still answers JSON, with a plain sentence; the detail goes to the log alone.
            try {
                AlfaLog::register();
                Log::add(sprintf('bulkStock of item #%d failed: %s: %s', $itemId, $e::class, ErrorText::of($e)), Log::ERROR, 'com_alfa.items');
            } catch (Throwable) {
                // The answer below holds whether or not the log can be written.
            }

            echo new \Joomla\CMS\Response\JsonResponse(new RuntimeException(Text::_('COM_ALFA_COMBI_BULK_STOCK_FAILED')));
        }

        $app->close();
    }

    /**
     * The variants grid's delete, asked the moment it is pressed (AJAX, a POST with the form token, for staff who may
     * edit products): whether the variants chosen may be deleted now, by the item save's own rule
     * (ItemFieldsAdminHelper::combinationDeleteAnswer()). Answered as JSON {allowed, refused, html}: the variants
     * nothing holds back, whether any is held back, and then the body of the dialog that says why and what to do
     * (layout combinations.deleterefused). Nothing is written here; the item save judges the same again before it
     * deletes anything, so a variant that took stock since is still refused there.
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  3.0.0
     */
    public function combinationDeleteCheck(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $itemId = RequestScalar::int($this->input, 'id');
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) $this->input->get('ids', [], 'array')),
            static fn (int $id): bool => $id > 0,
        )));

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        try {
            echo new JsonResponse(ItemFieldsAdminHelper::combinationDeleteAnswer(itemId: $itemId, combinationIds: $ids));
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            echo $this->databaseRefused(endpoint: 'combinationDeleteCheck', itemId: $itemId, failure: $e);
        } catch (RuntimeException $e) {
            echo new JsonResponse($e);
        }

        $app->close();
    }

    /**
     * A related row's variant cell (AJAX) for the product picked in it: the cell RelatedVariantField draws for that
     * product under the row's control (jform[related][related<n>]), answered as JSON {html}. A GET carrying the form
     * token, for staff who may edit products; a bad token or a missing permission answers 403, a control of any other
     * shape 400.
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  3.0.0
     */
    public function relatedVariant(): void
    {
        $this->requireToken('get');

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        try {
            $control = (string) $this->input->getString('control', '');

            if (!preg_match('/^jform\[related\]\[related\d+\]$/', $control)) {
                throw new RuntimeException(Text::_('JGLOBAL_VALIDATION_FORM_FAILED'), 400);
            }

            // The row's own form, bound to the product picked: its variant cell is drawn as the tab draws it.
            $row = new Form('com_alfa.related_link', ['control' => $control]);
            $row->loadFile(JPATH_ADMINISTRATOR . '/components/com_alfa/forms/related_link.xml');
            $row->bind(['item_id' => RequestScalar::int($this->input, 'item_id')]);

            echo new JsonResponse(['html' => $row->getInput('variant')]);
        } catch (Throwable $e) {
            $app->setHeader('status', (int) $e->getCode() === 400 ? '400' : '500', true);
            echo new JsonResponse($e);
        }

        $app->close();
    }

    /**
     * Lazy popup bodies (AJAX): the generator / Options / Informational
     * editors render NOTHING on item load; their HTML is fetched on first
     * open (same zero-page-weight idea as the Studio iframe).
     *
     * With field_id, the generator, Options and Informational bodies hold that one field's place only, drawn as the
     * whole body draws it: what a field's "New value" window asks for when it closes (layout itemfield.newvalue). A
     * field that is no longer in that popup is not in the body.
     *
     * @return void Emits JSON {html} and closes the application.
     *
     * @since  2.0.0
     */
    public function fieldsPopup(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $itemId = RequestScalar::int($this->input, 'id');
        $type = RequestScalar::cmd($this->input, 'type', 'generator');
        $fieldId = RequestScalar::int($this->input, 'field_id');

        $fields = ItemFieldsAdminHelper::getFieldsPopupData(
            itemId: $itemId,
            categoryIds: ItemFieldsAdminHelper::getItemCategoryIds(itemId: $itemId),
        );

        // One field's place drawn again: the fields the popup lists, that one only. The visibility popup reads its own
        // field_id below.
        if ($fieldId > 0 && $type !== 'visibility') {
            $fields = array_filter($fields, static fn (object $field): bool => (int) $field->id === $fieldId);
        }

        $comboFieldIds = ItemFieldsAdminHelper::getCombinationFieldIds(itemId: $itemId);

        $choiceFields = array_values(array_filter(
            $fields,
            static fn ($f) => (int) $f->informational !== 1 && !empty($f->values),
        ));

        // A field the item still uses after being unpublished or re-scoped stays
        // in the PICKERS (with only the values its saved rows depend on), so the
        // merchant can still clean those rows up. The GENERATOR never sees it:
        // nothing new may be built on a dimension the catalogue no longer offers.
        $liveChoiceFields = array_values(array_filter($choiceFields, static fn ($f) => empty($f->retired)));

        $layout = new \Joomla\CMS\Layout\FileLayout(
            'combinations.' . (['generator' => 'generator', 'options' => 'options_editor', 'info' => 'info_editor', 'visibility' => 'visibility_editor'][$type] ?? 'generator'),
            null,
            ['component' => 'com_alfa', 'client' => 1],
        );

        $html = $layout->render(match ($type) {
            'options' => [
                'optionFields' => array_values(array_filter(
                    $choiceFields,
                    static fn ($f) => !in_array((int) $f->id, $comboFieldIds, true),
                )),
                'itemId' => $itemId,
            ],
            'info' => [
                'infoFields' => array_values(array_filter(
                    $fields,
                    static fn ($f) => (int) $f->informational === 1 && !empty($f->values),
                )),
                'itemId' => $itemId,
            ],
            'visibility' => ItemFieldsAdminHelper::getShowonPopupData(
                itemId: $itemId,
                fieldId: $fieldId,
            ) ?? ['field' => null, 'itemId' => $itemId, 'rule' => ''],
            default => [
                'choiceFields' => $liveChoiceFields,
                'comboFieldIds' => $comboFieldIds,
                'itemId' => $itemId,
            ],
        });

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();
        echo new \Joomla\CMS\Response\JsonResponse(['html' => $html]);
        $app->close();
    }

    /**
     * GATED delivery of studio (admin authoring) JavaScript. The studio bundle is
     * NOT a public static asset: it is served ONLY here, behind session + ACL, so
     * a buyer (or anyone not an authenticated admin) receives ZERO bytes of admin
     * code: not "hidden", but never delivered. The files also sit behind an
     * .htaccess deny; this controller reads them from disk, bypassing that.
     *
     * mode/composition on the client is a UI hint; THIS is the real boundary,
     * alongside checkToken + authorise on every admin action.
     *
     * @return void Streams `text/javascript` to an admin; 403/404 otherwise.
     *
     * @since  2.0.0
     */
    public function studioAsset(): void
    {
        $app = WebApp::of(Factory::getApplication());

        // Admin only. A script READ, but gated exactly like the studio it powers.
        if (!AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity())) {
            $app->setHeader('status', '403', true)->sendHeaders();
            echo '/* forbidden */';
            $app->close();
        }

        // Whitelist: studio/*.js by a safe relative name; no traversal, no other tree.
        $file = (string) RequestScalar::cmd($app->getInput(), 'file');
        $base = JPATH_ROOT . '/media/plg_alfa-item-fields_configurator3d/js/studio/';
        $path = ($file !== '' && preg_match('#^[a-z0-9][a-z0-9/_-]*$#i', $file) && strpos($file, '..') === false)
            ? realpath($base . $file . '.js')
            : false;

        if ($path === false || strpos($path, realpath($base) . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            $app->setHeader('status', '404', true)->sendHeaders();
            echo '/* not found */';
            $app->close();
        }

        $app->setHeader('Content-Type', 'text/javascript; charset=utf-8', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Cache-Control', 'private, no-cache, must-revalidate', true)
            ->sendHeaders();
        readfile($path);
        $app->close();
    }

    /**
     * Execute a data-submitting item-field action (a save) and return its JSON
     * result. Actions that open a UI go through the action page (view=action)
     * and run once there; this endpoint is only for the command side: a form
     * submission carrying a payload, like the configurator's "configure_save".
     *
     *   1. Read the JSON body (id = FIELD id, action, data)
     *   2. Resolve the scope (item|combination|option|order) + ids
     *   3. Refuse a request that is not a POST, unless the field's plugin
     *      offers the action read-only for that row
     *   4. Boot the field plugin, dispatch onExecuteFieldAction
     *   5. Return the event's JSON response (message / refresh)
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  2.0.0
     */
    public function executeFieldAction(): void
    {
        $this->requireToken('request');

        $app = Factory::getApplication();

        // JSON body (the normal save path), or multipart/form-data when the
        // action carries FILES (e.g. the configurator's asset upload): then the
        // fields arrive as regular POST vars and the files via the input.
        $json = json_decode(file_get_contents('php://input'), true) ?: [];
        $fieldId = (int) ($json['id'] ?? RequestScalar::int($app->getInput(), 'id'));
        $action = (string) ($json['action'] ?? RequestScalar::string($app->getInput(), 'action'));
        $data = (array) ($json['data'] ?? $app->getInput()->post->get('data', [], 'array'));

        try {
            // Scope first (input only), then the permission it asks, the field, and the run through its plugin, the
            // code the REST API's field action routes run too (ItemFieldActions).
            $scope = ItemFieldActions::scopeOf(data: $data);

            $this->requirePermission(ItemFieldActions::mayAct(scope: $scope, user: $app->getIdentity()));

            $field = ItemFieldActions::field(fieldId: $fieldId);

            if (!$field) {
                throw new RuntimeException(Text::_('COM_ALFA_ITEMFIELD_NOT_FOUND'));
            }

            $event = ItemFieldActions::run(
                field: $field,
                action: $action,
                data: $data,
                isPost: strtoupper((string) $app->getInput()->getMethod()) === 'POST',
            );

            header('Content-Type: application/json; charset=utf-8');
            echo $event->toResponseJson();

            $app->close();
        } catch (Throwable $e) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => ErrorText::of($e)]);
            $app->close();
        }
    }

    /**
     * ADD option values (AJAX, picker popup): only missing rows are created,
     * with no delta: additive and idempotent like the generator. The page
     * then re-renders through item.reload.
     *
     * @return void Emits JSON {added: N} and closes the application.
     *
     * @since  2.0.0
     */
    public function addOptions(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $itemId = RequestScalar::int($this->input, 'id');

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        try {
            // Only the values not yet options are added, in the picked order; the service rebuilds the product's
            // catalogue after its commit (the follow-up item.reload never saves).
            $current = array_column(ItemOptionService::options(itemId: $itemId), 'value_id');
            $picked = array_values(array_diff(array_unique(array_map('intval', (array) $this->input->get('values', [], 'array'))), $current, [0]));
            $write = ItemOptionService::of(itemId: $itemId);

            foreach ($picked as $valueId) {
                $write->add(valueId: $valueId);
            }

            $result = $write->save();

            if (!$result->saved) {
                throw new RuntimeException(implode(' ', array_map(static fn ($refusal): string => $refusal->sentence, $result->refusals)));
            }

            echo new \Joomla\CMS\Response\JsonResponse(['added' => \count($result->added)]);
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            echo $this->databaseRefused(endpoint: 'addOptions', itemId: $itemId, failure: $e);
        } catch (RuntimeException $e) {
            // Refused in words meant for staff: its words to the picker, as the generator says them.
            echo new \Joomla\CMS\Response\JsonResponse($e);
        }

        $app->close();
    }

    /**
     * ADD informational values (AJAX, picker popup): only missing rows are
     * created: additive and idempotent like the generator. The page then
     * re-renders through item.reload.
     *
     * @return void Emits JSON {added: N} and closes the application.
     *
     * @since  2.0.0
     */
    public function addInfoValues(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $itemId = RequestScalar::int($this->input, 'id');

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        try {
            // The values not yet specifications of the product are added after its list, in the picked order; the
            // service rebuilds the product's catalogue after its commit (the follow-up item.reload never saves).
            $current = array_column(ItemOptionService::specifications(itemId: $itemId), 'value_id');
            $picked = array_values(array_diff(array_unique(array_map('intval', (array) $this->input->get('values', [], 'array'))), $current, [0]));
            $result = $picked === [] ? null : ItemOptionService::of(itemId: $itemId)->informational(valueIds: array_merge($current, $picked))->save();

            if ($result !== null && !$result->saved) {
                throw new RuntimeException(implode(' ', array_map(static fn ($refusal): string => $refusal->sentence, $result->refusals)));
            }

            echo new \Joomla\CMS\Response\JsonResponse(['added' => \count($picked)]);
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            echo $this->databaseRefused(endpoint: 'addInfoValues', itemId: $itemId, failure: $e);
        } catch (RuntimeException $e) {
            // Refused in words meant for staff: its words to the picker, as the generator says them.
            echo new \Joomla\CMS\Response\JsonResponse($e);
        }

        $app->close();
    }

    /**
     * SAVE a field's per-item ShowOn (visibility) rule (AJAX, visibility popup).
     * A clean dedicated command (no plugin dispatch) mirroring addOptions: the
     * rule rides as a raw JSON string and the helper merges it into the field's
     * item-scoped config.
     *
     * @return void Emits JSON {saved: bool} and closes the application.
     *
     * @since  2.0.0
     */
    public function saveVisibility(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());

        $this->requirePermission(AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity()));

        $itemId = RequestScalar::int($this->input, 'id');
        $fieldId = RequestScalar::int($this->input, 'field_id');

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();

        try {
            // Saved, then the new inline display (state + human summary) answered so the editor swaps it in place: no
            // full reload, no JS re-implementation of the wording. The code the REST API's visibility route runs too.
            echo new \Joomla\CMS\Response\JsonResponse(ItemFieldsAdminHelper::saveVisibility(
                itemId: $itemId,
                fieldId: $fieldId,
                rule: (string) RequestScalar::read($this->input, 'showon', '', 'raw'),
            ));
        } catch (ExecutionFailureException | ConnectionFailureException $e) {
            echo $this->databaseRefused(endpoint: 'saveVisibility', itemId: $itemId, failure: $e);
        } catch (RuntimeException $e) {
            // Refused in words meant for staff: its words to the dialog, which stays open.
            echo new \Joomla\CMS\Response\JsonResponse($e);
        }

        $app->close();
    }

    /**
     * The answer of a combinations popup whose work the database refused: one plain sentence for the page, the
     * detail in the log with the endpoint and the item (category com_alfa.items). A database exception's own text (a
     * failed query's SQL, the schema's and the tables' names) never reaches the administrator; the refusals the
     * generator words for staff (the depth lock, an item still holding stock) are answered by their own catch.
     *
     * @param string $endpoint The endpoint that was refused, as its task is named.
     * @param int $itemId The item the request was for.
     * @param Throwable $failure The database exception.
     *
     * @return JsonResponse A failed answer with the plain sentence.
     *
     * @since  2.2.0
     */
    private function databaseRefused(string $endpoint, int $itemId, Throwable $failure): JsonResponse
    {
        try {
            AlfaLog::register();
            Log::add(
                sprintf('%s of item #%d: the database refused it: %s: %s', $endpoint, $itemId, $failure::class, ErrorText::of($failure)),
                Log::ERROR,
                'com_alfa.items',
            );
        } catch (Throwable) {
            // The answer below holds whether or not the log can be written.
        }

        return new JsonResponse(new RuntimeException(Text::_('COM_ALFA_COMBI_DATABASE_REFUSED')));
    }

    /**
     * LIVE price-preview refresh for the prices editor: returns the engine
     * coefficients (final = a*net + b), the tax factor and the applied
     * tax/discount names for ONE row's dimensions, called by prices.js when
     * a Currency/Country/Group/User select or quantity tier changes, so the
     * editor never shows a stale context.
     *
     * A product that has not been saved yet is asked for without an id, with
     * the default category, categories and manufacturers its item form holds
     * now (prices.js also asks again when one of them changes): the preview is
     * the one the same product gives once saved with them. A saved product
     * whose form holds other memberships than it has stored is asked for with
     * its id and them, and is previewed the same way, the rest of it as stored;
     * a request without them is answered from what is stored, as before.
     * Without a category the form's product is refused with the reason, as a
     * JSON answer; any other failure of the form's product's preview is answered
     * with a fixed sentence and its exception logged (com_alfa.prices). A
     * product not saved yet takes the right to create products, a saved one the
     * right to edit them. Nothing is written.
     *
     * A variant's row, asked from its Studio, names the one variant
     * (combination_id) and the choice its discount rules switch holds now
     * (variant_rules: empty as the product, 1, 0): it is previewed under the
     * discount rules that variant takes (AlfapricesField::rowPreview()).
     *
     * @return void Emits JSON and closes the application.
     *
     * @since  2.0.0
     */
    public function pricePreview(): void
    {
        $this->requireToken();

        $app = WebApp::of(Factory::getApplication());
        $itemId = RequestScalar::int($this->input, 'id');

        // The screen's own permission: a product not saved yet is being created, a saved one edited.
        $this->requirePermission(AlfaHelper::can(section: 'items', action: $itemId > 0 ? 'edit' : 'create', user: $app->getIdentity()));

        // The pricing context of the product as its item form holds it: always for a
        // product not saved yet, for a saved one when the editor sends it.
        $formContext = $itemId <= 0
            || $this->input->exists('id_category_default')
            || $this->input->exists('categories')
            || $this->input->exists('manufacturers')
            || $this->input->exists('discount_rules');

        // The preview, or the refusal the editor shows as such, through the code the REST API's preview route asks too.
        $preview = PricePreview::answer(
            itemId: $itemId,
            row: [
                'currency_id' => RequestScalar::int($this->input, 'currency_id'),
                'country_id' => RequestScalar::int($this->input, 'country_id'),
                'usergroup_id' => RequestScalar::int($this->input, 'usergroup_id'),
                'user_id' => RequestScalar::int($this->input, 'user_id'),
                'quantity_start' => RequestScalar::string($this->input, 'quantity_start'),
                'quantity_end' => RequestScalar::string($this->input, 'quantity_end'),
            ],
            form: !$formContext ? null : [
                'id_category_default' => RequestScalar::string($this->input, 'id_category_default'),
                'categories' => $this->input->get('categories', [], 'array'),
                'manufacturers' => $this->input->get('manufacturers', [], 'array'),
                'discount_rules' => $this->input->exists('discount_rules') ? RequestScalar::string($this->input, 'discount_rules') : 1,
            ],
            combinationId: RequestScalar::int($this->input, 'combination_id'),
            variantRules: $this->input->exists('variant_rules') ? RequestScalar::string($this->input, 'variant_rules') : null,
        );

        $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $app->sendHeaders();
        echo new \Joomla\CMS\Response\JsonResponse($preview);
        $app->close();
    }

    /**
     * The items list's price window, Save: the window stays open on what was saved.
     *
     * @since  3.0.0
     */
    public function applyPrices(): void
    {
        $this->persistPrices(close: false);
    }

    /**
     * The items list's price window, Save & Close: the window closes once the prices are saved.
     *
     * @since  3.0.0
     */
    public function savePrices(): void
    {
        $this->persistPrices(close: true);
    }

    /**
     * The items list's stock window, Save: the window stays open on what was saved.
     *
     * @since  3.0.0
     */
    public function applyStock(): void
    {
        $this->persistStock(close: false);
    }

    /**
     * The items list's stock window, Save & Close: the window closes once the stock is saved.
     *
     * @since  3.0.0
     */
    public function saveStock(): void
    {
        $this->persistStock(close: true);
    }

    /**
     * Back to one of the items list's windows after its save, its cells then sent to the list behind it
     * (item-window.js), which closes the window when asked. A save with something to say besides, of a figure it left
     * as it was, stays open on its messages; a refused one never comes here.
     *
     * @param string $back The window's address.
     * @param bool $close Whether the window closes.
     * @param string $message What was saved.
     *
     * @since  3.0.0
     */
    private function windowSaved(string $back, bool $close, string $message): void
    {
        $closes = $close && Factory::getApplication()->getMessageQueue() === [];
        $this->setRedirect(Route::_($back . '&saved=1' . ($closes ? '&close=1' : ''), false), $message);
    }

    /**
     * The save of the items list's price window: the product's own price rows, its variants' price cells and the SKUs
     * changed in their boxes, written by the item save (ItemWriteService, the product form's model path: the price
     * rows' refusals, the grid's refusals for the cells, the SKU registry's refusal of a SKU another product or variant
     * holds, the catalogue's rebuild marks, one transaction), then back to the window, which sends the list the
     * product's new figure. The window holds no check-out of its own, as the list's other quick edits: a product
     * another user holds checked out is refused. A save made on prices changed elsewhere since the window read them is
     * refused (prices_state). A refused save's rows are shown again, as they were typed. An editor emptied of every row
     * removes them, as on the product form (postedPriceRows()).
     *
     * @param bool $close Whether the window closes once the prices are saved ({@see self::windowSaved()}).
     *
     * @since  3.0.0
     */
    private function persistPrices(bool $close): void
    {
        $this->checkToken();

        $app = WebApp::of(Factory::getApplication());
        $itemId = RequestScalar::int($this->input, 'id');
        $back = 'index.php?option=com_alfa&view=item&layout=prices&id=' . $itemId;

        // Changing the prices is editing the product.
        if (!AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity())) {
            $this->setRedirect(Route::_($back, false), Text::_('JLIB_APPLICATION_ERROR_SAVE_NOT_PERMITTED'), 'error');

            return;
        }

        try {
            $this->assertRecordUnlocked(id: $itemId, table: self::INLINE_TABLE);
        } catch (RuntimeException $held) {
            $this->setRedirect(Route::_($back, false), $held->getMessage(), 'error');

            return;
        }

        $jform = $this->input->post->get('jform', [], 'array');
        $data = [
            'combination_price_cells' => ItemFieldsAdminHelper::priceCells(
                payload: \is_array($jform['combination_price_cells'] ?? null) ? $jform['combination_price_cells'] : [],
            ),
            'combination_sku_cells' => ItemFieldsAdminHelper::skuCells(
                payload: \is_array($jform['combination_sku_cells'] ?? null) ? $jform['combination_sku_cells'] : [],
            ),
        ];

        // Work bound: never more variants than the window draws in its grid (PriceWindow::GRID_VARIANTS).
        if (max(\count($data['combination_price_cells']), \count($data['combination_sku_cells'])) > PriceWindow::GRID_VARIANTS) {
            $this->setRedirect(Route::_($back, false), Text::sprintf('COM_ALFA_PRICE_WINDOW_TOO_MANY', PriceWindow::GRID_VARIANTS), 'error');

            return;
        }

        // The rows by the product form's own rule: their periods stored as UTC, and an editor emptied of every row
        // removes them.
        $prices = self::postedPriceRows(rows: $jform['prices'] ?? null, form: $jform);

        if ($prices !== null) {
            $data['prices'] = $prices;
        }

        $write = ItemWriteService::change(id: $itemId)->with($data);
        $state = RequestScalar::string($this->input, 'prices_state');

        if (preg_match(PricesState::PATTERN, $state) === 1) {
            $write->expectPricesState(state: $state);
        }

        try {
            $result = $write->save();
        } catch (PricesStateChanged) {
            $this->setRedirect(Route::_($back, false), Text::_('COM_ALFA_PRICE_WINDOW_CHANGED'), 'error');

            return;
        }

        if (!$result->saved) {
            foreach ($result->refusals as $refusal) {
                $app->enqueueMessage($refusal, 'error');
            }

            if (isset($data['prices'])) {
                $app->setUserState(PriceWindow::KEPT_POST, ['id' => $itemId, 'prices' => $data['prices']]);
            }

            $this->setRedirect(Route::_($back, false));

            return;
        }

        foreach ($result->warnings as $warning) {
            $app->enqueueMessage($warning['message'], $warning['type']);
        }

        $this->windowSaved(back: $back, close: $close, message: Text::_('COM_ALFA_PRICE_WINDOW_SAVED'));
    }

    /**
     * The save of the items list's stock window: the product's own stock as the product form's stock field posts it
     * (the plain figure, or the figure of each location, with the figures they were drawn with), its variants' stock, a
     * cell each on a shop with one enabled location, a figure at each location on a shop with several, and the SKUs
     * changed in the variants' boxes (refused by the SKU registry when another product or variant holds one), written
     * by the item save (ItemWriteService, the product form's model path: the stock adapter for the product's own stock,
     * the grid's writer for the cells, the variant's Edit window's writer for the figures by location, one
     * transaction). Every change is a stock instruction to the stock ledger (an adjustment converged to the figure
     * typed), never a write of a stock column; a figure posted back as it was drawn moves nothing. The checks are the
     * product form's and the grid's. The window holds no check-out of its own, as the list's other quick edits: a
     * product another user holds checked out is refused. A save made on stock that moved since the window read it is
     * refused whole (stock_state). Then back to the window, which sends the list the product's Stock and Available
     * cells.
     *
     * @param bool $close Whether the window closes once the stock is saved ({@see self::windowSaved()}).
     *
     * @since  3.0.0
     */
    private function persistStock(bool $close): void
    {
        $this->checkToken();

        $app = Factory::getApplication();
        $itemId = RequestScalar::int($this->input, 'id');
        $back = 'index.php?option=com_alfa&view=item&layout=stock&id=' . $itemId;

        // Changing the stock is editing the product.
        if (!AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity())) {
            $this->setRedirect(Route::_($back, false), Text::_('JLIB_APPLICATION_ERROR_SAVE_NOT_PERMITTED'), 'error');

            return;
        }

        try {
            $this->assertRecordUnlocked(id: $itemId, table: self::INLINE_TABLE);
        } catch (RuntimeException $held) {
            $this->setRedirect(Route::_($back, false), $held->getMessage(), 'error');

            return;
        }

        $jform = $this->input->post->get('jform', [], 'array');
        $data = [
            'combination_stock_cells' => ItemFieldsAdminHelper::stockCells(
                payload: \is_array($jform['combination_stock_cells'] ?? null) ? $jform['combination_stock_cells'] : [],
            ),
            'combination_location_stock' => ItemFieldsAdminHelper::locationStockCells(
                payload: \is_array($jform['combination_location_stock'] ?? null) ? $jform['combination_location_stock'] : [],
            ),
            'combination_sku_cells' => ItemFieldsAdminHelper::skuCells(
                payload: \is_array($jform['combination_sku_cells'] ?? null) ? $jform['combination_sku_cells'] : [],
            ),
        ];

        // Work bound: never more figures than the window draws (StockWindow::CELLS), nor more SKU boxes than it has
        // variants, at most one a cell.
        if (
            \count($data['combination_stock_cells']) + ItemFieldsAdminHelper::locationStockFigures(cells: $data['combination_location_stock']) > StockWindow::CELLS
            || \count($data['combination_sku_cells']) > StockWindow::CELLS
        ) {
            $this->setRedirect(Route::_($back, false), Text::sprintf('COM_ALFA_STOCK_WINDOW_TOO_MANY', StockWindow::CELLS), 'error');

            return;
        }

        // The product's own stock, as the product form's stock field posts it.
        foreach (self::STOCK_EDITOR_KEYS as $key) {
            if (\array_key_exists($key, $jform)) {
                $data[$key] = $jform[$key];
            }
        }

        $write = ItemWriteService::change(id: $itemId)->with($data);
        $state = RequestScalar::string($this->input, 'stock_state');

        if (preg_match(StockState::PATTERN, $state) === 1) {
            $write->expectStockState(state: $state);
        }

        try {
            $result = $write->save();
        } catch (StockStateChanged) {
            $this->setRedirect(Route::_($back, false), Text::_('COM_ALFA_STOCK_WINDOW_CHANGED'), 'error');

            return;
        }

        if (!$result->saved) {
            foreach ($result->refusals as $refusal) {
                $app->enqueueMessage($refusal, 'error');
            }

            $this->setRedirect(Route::_($back, false));

            return;
        }

        foreach ($result->warnings as $warning) {
            $app->enqueueMessage($warning['message'], $warning['type']);
        }

        $this->windowSaved(back: $back, close: $close, message: Text::_('COM_ALFA_STOCK_WINDOW_SAVED'));
    }

    /**
     * Studio Apply: save the combination and STAY in the dialog.
     *
     *
     * @since  2.0.0
     */
    public function applyCombination(): void
    {
        $this->persistCombination(closeAfter: 0);
    }

    /**
     * Shared Studio save body.
     *
     * The stock section is planned first and every refusal it can know of is
     * reported before anything is written. The combination is then saved in one
     * transaction, a tracking switch and its opening figures included. Changed
     * tracked figures are applied after the save against the figures the Studio
     * rendered, so stock that moved while the Studio was open is not undone.
     *
     * @param int $closeAfter 1 = the popup tells the parent to close after saving.
     *
     *
     * @since  2.0.0
     */
    protected function persistCombination(int $closeAfter): void
    {
        $this->checkToken();

        $app = Factory::getApplication();
        $itemId = RequestScalar::int($this->input, 'id');
        $combinationId = RequestScalar::int($this->input, 'combination_id');

        if (!AlfaHelper::can(section: 'items', action: 'edit', user: $app->getIdentity())) {
            throw new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_ACCESS_FORBIDDEN'), 403);
        }

        // 'raw' keeps editor HTML and the per-language flat keys intact.
        $jform = $this->input->post->get('jform', [], 'array');
        $row = (array) (($jform['combinations'] ?? [])[$combinationId] ?? []);
        // The window's price rows, their periods typed in the operator's time zone and stored as UTC.
        $priceRows = self::storedPriceRows(rows: (array) (($jform['combination_prices'] ?? [])[$combinationId] ?? []));

        // The Studio's stock section: tracked per-location figures with the figures
        // they were rendered with, or opening figures while tracking is switched on.
        $postedStock = (array) ($jform['combination_inventory_stock'] ?? []);
        $postedBaseline = (array) ($jform['combination_inventory_stock_baseline'] ?? []);
        $postedOpening = (array) ($jform['combination_opening_stock'] ?? []);

        // EVERYTHING KNOWABLE IS REFUSED BEFORE ANYTHING IS WRITTEN: a tracking
        // switch without its opening figures or over open reservations, figures
        // that disagree with the stock records, a stock target the inventory
        // service would refuse. A refused save writes no column, no media and no
        // stock, and says what is required. A thumbnail of the variant's gallery
        // that is not an image file of the media folders is one such refusal
        // (MediaHelper::thumbnailRefusals()).
        $write = CombinationService::change(itemId: $itemId, combinationId: $combinationId)
            ->with(fields: $row)
            ->prices(rows: $priceRows)
            ->stock(figures: $postedStock, read: $postedBaseline)
            ->opening(figures: $postedOpening);
        $refusals = array_merge(
            array_map(static fn (Refusal $refusal): string => $refusal->sentence, $write->refusals()),
            MediaHelper::thumbnailRefusals(mediaData: (array) ($jform['media'] ?? [])),
        );

        if ($refusals !== []) {
            foreach ($refusals as $refusal) {
                $app->enqueueMessage($refusal, 'error');
            }

            $this->redirectToStudio(itemId: $itemId, combinationId: $combinationId, saved: false, closeAfter: $closeAfter);

            return;
        }

        // The combination is saved in one transaction, a tracking switch and its opening figures included; changed
        // tracked figures converge after it, and what could not apply comes back as the result's warnings.
        $result = $write->save();
        $saved = $result->saved;

        foreach ($result->refusals as $refusal) {
            $app->enqueueMessage($refusal->code === 'not_found' ? Text::_('COM_ALFA_COMBINATION_SAVE_FAILED') : $refusal->sentence, 'error');
        }

        if ($saved) {
            // The variant's own gallery: same machinery as the item's media,
            // keyed by the 'combination' origin.
            MediaHelper::saveMedia(
                mediaData:      $jform['media'] ?? [],
                droppedMedia:   $this->input->files->get('jform')['uploads'] ?? [],
                itemId:         $combinationId,
                mediaOrigin:    'combination',
                customFileName: (string) ($row['gtin'] ?? ''),
            );

            foreach ($result->warnings as $warning) {
                $app->enqueueMessage($warning['message'], $warning['type']);
            }

            // Variant downloads metadata (title/limits/state) rides the
            // Studio form like every other surface; bytes go via AJAX.
            Entitlements::saveItemDownloadsMeta(
                itemId:  $itemId,
                payload: (array) ($jform['item_downloads'] ?? []),
            );

            $app->enqueueMessage(Text::_('COM_ALFA_COMBINATION_SAVED'));
        }

        $this->redirectToStudio(itemId: $itemId, combinationId: $combinationId, saved: $saved, closeAfter: $closeAfter);
    }

    /**
     * Send the Studio popup back to the address it was opened with ({@see ItemHtmlView::studioUrl()}), the outcome of
     * the save waiting in the user state for the window drawn after it, which reports it to the item screen and clears
     * it. One address before and after a save keeps the tab the window showed (Joomla's tab set remembers it by the
     * address).
     *
     * @param int $itemId The owning item.
     * @param int $combinationId The combination.
     * @param bool $saved Whether the combination was saved.
     * @param int $closeAfter 1 = the popup tells the parent to close.
     *
     *
     * @since  2.0.0
     */
    private function redirectToStudio(int $itemId, int $combinationId, bool $saved, int $closeAfter): void
    {
        // A refused Save & Close keeps the window open on its refusals; only a save closes it.
        Factory::getApplication()->setUserState(ItemHtmlView::STUDIO_OUTCOME . '.' . $combinationId, ['saved' => $saved, 'close' => $saved && $closeAfter === 1]);
        $this->setRedirect(ItemHtmlView::studioUrl(itemId: $itemId, combinationId: $combinationId));
    }
}

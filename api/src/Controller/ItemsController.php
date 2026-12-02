<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\ItemModel as AdminItemModel;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CommerceChange;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSaveBusyException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemShipments;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesStateChanged;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedLinksRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuInUseException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\UnitBatch;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Site\Helper\ItemFieldsHelper;
use Closure;
use Joomla\CMS\Document\JsonapiDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\Serializer\JoomlaSerializer;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Tobscure\JsonApi\Collection;

/**
 * The Items controller
 *
 * @since  1.0.0
 */
class ItemsController extends ApiController
{
    use HasApiGuards {
        preprocessSaveData as private guardedPreprocessSaveData;
        refuseUnwrittenKeys as private guardedRefuseUnwrittenKeys;
        taskActions as private crudTaskActions;
        displayItem as private guardedDisplayItem;
        add as private guardedAdd;
        edit as private guardedEdit;
    }
    use AnswersFromServices;
    use ReadsCatalogBodies;
    use RunsListBatch;

    /**
     * The keys of a product's graph a write takes with it, written in one transaction with the product
     * ({@see ItemWriteService}): item fields' values, options, specifications and combinations with their stock.
     *
     * @var string[]
     * @since  2.3.0
     */
    private const GRAPH_KEYS = ['field_values', 'options', 'informational', 'combinations'];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'items';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'items';

    /**
     * The item models this request made, so the answer can say what their saves did not apply.
     *
     * @var list<AdminItemModel>
     * @since  2.3.0
     */
    private array $itemModels = [];

    /**
     * The prices_state the update sent with its prices, or null when it sent none.
     *
     * @since  2.3.0
     */
    private ?string $pricesState = null;

    /**
     * The steps of the product's graph the request sends, laid on the item model's write; null for a write without one.
     *
     * @var (Closure(ItemWriteService): void)|null
     * @since  2.3.0
     */
    private ?Closure $graph = null;

    /**
     * The warnings of the graph's keys a part does not take.
     *
     * @var list<array<string, string>>
     * @since  2.3.0
     */
    private array $graphWarnings = [];

    /**
     * The product's shipping list the write sends, as its form posts it (shipments_scope, shipments); null when it sends
     * none, and the list stays as it is.
     *
     * @var array<string, mixed>|null
     * @since  2.3.0
     */
    private ?array $shipping = null;

    /**
     * The product's field order and Required choices the write sends, in the shape its Variants tab posts them
     * (field_order, field_required); empty when it sends neither.
     *
     * @var array<string, mixed>
     * @since  2.3.0
     */
    private array $fieldChoices = [];

    /**
     * The product a copy copies ({@see self::copy()}), laid on the item model's save; 0 for any other write.
     *
     * @since  2.3.0
     */
    private int $copyOf = 0;

    /**
     * The tasks of the items and what each asks: the batch of units writes prices and stock, so it asks edit, as a
     * product's write does; the list's Batch asks edit, as the list asks it; Save as Copy asks create, as the product
     * form's Save as Copy asks it.
     *
     * @return array<string, list<string>>
     *
     * @since  2.3.0
     */
    protected function taskActions(): array
    {
        return ['units' => ['edit'], 'batch' => ['edit'], 'copy' => ['create']] + $this->crudTaskActions();
    }

    /**
     * PATCH v1/alfa/items/units: the prices and stock of many units, products without combinations and combinations,
     * in one request ({@see UnitBatch}). Each unit is written in its own transaction and answered on its own, in the
     * request's order: 200 with its prices_state, stock and available_quantity, or the status it was refused with and
     * why, named by its JSON pointer (/units/3/prices_state); the other units are written. The answer is 200 whenever
     * the request could be read, each unit's status in its answer; a body that is not {"units": [...]} of 1 to
     * UnitBatch::MAX_UNITS units is refused 422 whole, nothing written.
     *
     * @return static
     *
     * @throws Save When the body is not a list of 1 to UnitBatch::MAX_UNITS units (422).
     *
     * @since  2.3.0
     */
    public function units()
    {
        $body = $this->requestBody();
        $units = $body['units'] ?? null;

        if (array_diff(array_keys($body), ['units']) !== [] || !\is_array($units) || !array_is_list($units) || $units === []) {
            throw new Save('units: send {"units": [...]}, a list of units, each {"item_id": 12, "combination_id": 0, "prices": [...], "prices_state": "...", "stock": "5"}. Nothing was saved.', 422);
        }

        if (\count($units) > UnitBatch::MAX_UNITS) {
            throw new Save('units: send at most ' . UnitBatch::MAX_UNITS . ' units a request; ' . \count($units) . ' were sent. Nothing was saved.', 422);
        }

        $answers = (new UnitBatch())->write(units: $units);
        $document = $this->app->getDocument();

        if (!$document instanceof JsonapiDocument) {
            throw new Save('The answer could not be written. The units were written as their answers would have said.', 500);
        }

        $rows = [];

        foreach ($answers as $index => $answer) {
            $rows[] = (object) (['id' => (string) $index] + $answer);
        }

        $document->setData(new Collection($rows, new JoomlaSerializer('units')));
        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * POST v1/alfa/items/batch: the Products list's Batch, {"cid": [12, 14], "batch": {...}}, run by the item model's
     * batch commands as the list's Batch dialog runs them ({@see RunsListBatch}). The dialog's fields, each a list of
     * ids: category_id and manufacturer_id put in place of the ones each product holds; label_add given to each (in the
     * corner and places of label_place, {corner, list_slot, item_slot}, each empty or left out for the label's own) and
     * label_remove taken off; user_id and usergroup_id, who may see and buy them, put in place. A field left out changes
     * nothing. A category newly given must be one the category picker offers, as the dialog's picker offers it.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function batch()
    {
        $body = $this->bodyObject(example: '{"cid": [12, 14], "batch": {"category_id": [3, 5]}}');
        $warnings = $this->unknownKeys(body: $body, keys: ['cid', 'batch'], what: 'a batch');
        [$ids, $fields, $refusals] = $this->batchOf(body: $body, table: '#__alfa_items');
        array_push($warnings, ...$this->unknownKeys(body: $fields, keys: ['category_id', 'manufacturer_id', 'label_add', 'label_place', 'label_remove', 'user_id', 'usergroup_id'], what: 'the Batch dialog of products', pointer: '/batch'));
        $commands = [];
        $changed = [];

        foreach ([
            'category_id' => '#__alfa_categories',
            'manufacturer_id' => '#__alfa_manufacturers',
            'label_add' => '#__alfa_labels',
            'label_remove' => '#__alfa_labels',
            'user_id' => '#__users',
            'usergroup_id' => '#__usergroups',
        ] as $command => $table) {
            if (!\array_key_exists($command, $fields)) {
                continue;
            }

            [$list, $listRefusals] = $this->existingIds(value: $fields[$command], table: $table, pointer: '/batch/' . $command, allowEmpty: false);
            array_push($refusals, ...$listRefusals);
            $commands[$command] = array_map('strval', $list);
            $changed[] = $command;
        }

        if (\array_key_exists('label_place', $fields)) {
            [$place, $placeRefusals] = $this->batchLabelPlace(value: $fields['label_place'], adding: \array_key_exists('label_add', $fields));
            array_push($refusals, ...$placeRefusals);
            $commands['label_place'] = $place;
        }

        if ($changed === [] && $refusals === []) {
            $refusals[] = new Refusal(code: 'invalid', sentence: 'send a field of the Batch dialog: category_id, manufacturer_id, label_add, label_remove, user_id or usergroup_id.', pointer: '/batch');
        }

        if ($refusals !== []) {
            return $this->refuse(refusals: $refusals);
        }

        $model = $this->getModel('Item', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof AdminItemModel) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_MODEL_CREATE'), 500);
        }

        return $this->runBatch(model: $model, commands: $commands, ids: $ids, changed: $changed, context: 'com_alfa.item', warnings: $warnings);
    }

    /**
     * Where the batch puts the labels it adds, label_place {"corner": "top-left", "list_slot": "", "item_slot": ""}: each
     * a corner or a place the Batch dialog offers, or empty (null or left out) for the label's own; taken only beside
     * label_add.
     *
     * @param mixed $value The object sent.
     * @param bool $adding Whether the batch adds labels.
     *
     * @return array{0: array<string, string>, 1: list<Refusal>}
     *
     * @since  2.3.0
     */
    private function batchLabelPlace(mixed $value, bool $adding): array
    {
        if (!$adding) {
            return [[], [new Refusal(code: 'invalid', sentence: 'send it with label_add: it is where the labels added are put.', pointer: '/batch/label_place')]];
        }

        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            return [[], [new Refusal(code: 'invalid', sentence: 'send an object, {"corner": "top-left", "list_slot": "", "item_slot": ""}.', pointer: '/batch/label_place')]];
        }

        $place = ['corner' => '', 'list_slot' => '', 'item_slot' => ''];
        $refusals = [];

        foreach (array_keys($value) as $key) {
            if (!\array_key_exists((string) $key, $place)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'not a key of label_place: send corner, list_slot or item_slot.', pointer: '/batch/label_place/' . $key);
            }
        }

        foreach (array_keys($place) as $key) {
            $sent = $value[$key] ?? null;

            if ($sent === null || $sent === '') {
                continue;
            }

            $kept = \is_string($sent) ? ItemLabels::choice(corner: $sent, listSlot: $sent, itemSlot: $sent)[$key] : null;

            if ($kept === null) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'not a ' . ($key === 'corner' ? 'corner' : 'place') . ' the Batch offers; send null for the label\'s own.', pointer: '/batch/label_place/' . $key);

                continue;
            }

            $place[$key] = $kept;
        }

        return [$place, $refusals];
    }

    /**
     * Relations the admin model clears when the key is absent from a PATCH: the item write's own list.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return ItemWriteService::KEPT_WHEN_ABSENT;
    }

    /**
     * Core's model, kept when it is the item model, for the answer's warnings.
     *
     * @param string $name The model.
     * @param string $prefix Its prefix.
     * @param array $config Its configuration.
     *
     * @return \Joomla\CMS\MVC\Model\BaseDatabaseModel|false
     *
     * @since  2.3.0
     */
    public function getModel($name = '', $prefix = '', $config = [])
    {
        $model = parent::getModel($name, $prefix, $config);

        if ($model instanceof AdminItemModel) {
            if ($this->graph !== null) {
                $model->expectGraph(steps: $this->graph);
            }

            if ($this->pricesState !== null) {
                $model->expectPricesState(state: $this->pricesState);
            }

            if ($this->copyOf > 0) {
                $model->expectCopyOf(originalId: $this->copyOf);
            }

            $this->itemModels[] = $model;
        }

        return $model;
    }

    /**
     * The keys of a product as its form loads it that a copy does not take: its identity and housekeeping, its stock (a
     * copy starts with none; stock comes in through the inventory) and the read-only figures.
     *
     * @since  2.3.0
     */
    private const NOT_COPIED = ['id', 'asset_id', 'checked_out', 'checked_out_time', 'created', 'created_by', 'modified', 'modified_by', 'hits',
        'stock', 'available_quantity', 'inventory_stock', 'inventory_stock_baseline', 'projection_dirty_at', 'commerce_changed_at', 'version', 'typeAlias', 'tagsHelper'];

    /**
     * POST v1/alfa/items/:id/copy: the product form's Save as Copy, the product as stored saved as a new one by the item
     * model's save, told the original it copies (ItemModel::expectCopyOf(), the write's asCopyOf() the form's Save as
     * Copy runs): the copy takes the product's fields, its texts in every language, its categories, manufacturers,
     * prices, labels, related products, sections, shipping list, who may see and buy it, its layouts and its images
     * (its own rows of the same files, in their order with their alt texts; the original's rows are not touched); its
     * addresses (aliases) are made its own, and a SKU the original holds is left empty, said in meta.warnings. Its
     * variants, options, specifications, downloads and stock are not copied. The request takes no body; the copy is
     * then changed with a PATCH. Answered 201 with the copy, its address in Location; asks Products: Create, as the
     * form's Save as Copy.
     *
     * @return static
     *
     * @throws Save When the copy is refused (409) or does not validate (422).
     *
     * @since  2.3.0
     */
    public function copy()
    {
        $originalId = $this->routeId(name: 'id');
        $raw = trim((string) $this->input->json->getRaw());

        if ($raw !== '' && $raw !== '{}' && $raw !== '[]') {
            throw new Save('A copy takes no body: it copies the product as stored; change the copy with a PATCH. Nothing was saved.', 422);
        }

        $reader = $this->getModel('Item', 'Administrator', ['ignore_request' => true]);
        $original = $reader instanceof AdminItemModel && $originalId > 0 ? $reader->getItem($originalId) : null;

        if (!\is_object($original) || (int) ($original->id ?? 0) !== $originalId) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        // The product as its form loads it (the item model's getItem(), the form's data), its texts in every language
        // with it, posted to the item form and saved as the form's Save as Copy saves it: validated by the item form,
        // saved by the item model told the original it copies. The model reads the per-language texts from the form as
        // posted (jform), the API's bridge for them.
        $data = MultilingualHelper::getMultilingualDataFlat(currentId: $originalId, primaryColumnName: 'id_item', tableName: '#__alfa_items')
            + array_diff_key(get_object_vars($original), array_flip(self::NOT_COPIED));
        $data['id'] = 0;

        // Its images as the form's tiles, by the original's row ids (the API's own bridge of a read's images to the
        // form's): the save makes each the copy's own row (MediaHelper::saveMedia(), copiedFrom).
        $data = $this->normaliseMediaPayload(data: $data);
        $this->input->post->set('jform', $data);
        $this->copyOf = $originalId;
        $writer = $this->getModel('Item', 'Administrator', ['ignore_request' => true]);
        $this->copyOf = 0;
        $form = $writer instanceof AdminItemModel ? $writer->getForm($data, false) : false;

        if (!$form) {
            throw new Save(Text::_('JLIB_APPLICATION_ERROR_FORM_CREATE'), 500);
        }

        $valid = $writer->validate($form, $data);

        if ($valid === false) {
            $errors = array_map(static fn (mixed $error): string => $error instanceof \Throwable ? ErrorText::of($error) : (string) $error, \array_slice($writer->getErrors(), 0, 3));

            throw new Save(implode("\n", $errors) . ' Nothing was saved.', 422);
        }

        if (!$writer->save($valid)) {
            $error = $writer->getError();

            throw $this->refusalOf(model: $writer)
                ?? new Save(Text::sprintf('JLIB_APPLICATION_ERROR_SAVE_FAILED', $error instanceof \Throwable ? ErrorText::of($error) : (string) $error), 409);
        }

        $copyId = (int) $writer->getState($writer->getName() . '.id');
        $writer->checkin($copyId);
        $this->displayItem($copyId);
        $this->app->setHeader('status', '201', true);
        $this->app->setHeader('Location', Uri::root() . 'api/index.php/v1/alfa/items/' . $copyId, true);

        return $this;
    }

    /**
     * Answer one product; after a save applied in part (stock or variants refused once the product was written, an
     * address shared with another product), meta.warnings names each thing the save did not apply.
     *
     * @param int|null $id The product.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        $answer = $this->guardedDisplayItem($id);
        $warnings = $this->graphWarnings;
        $written = [];

        foreach ($this->itemModels as $model) {
            foreach ($model->written()->warnings ?? [] as $warning) {
                $warnings[] = ['code' => 'not_applied', 'title' => $warning['message']];
            }

            $written = $model->written()->written ?? [] ?: $written;
        }

        if ($warnings !== []) {
            $this->app->getDocument()->addMeta('warnings', $warnings);
        }

        // What a write with the product's graph wrote, part by part: each with its place in the request, its id and
        // whether it was created.
        if ($written !== []) {
            $this->app->getDocument()->addMeta('written', $written);
        }

        return $answer;
    }

    /**
     * Save the write: prices changed since they were read answer 409 naming prices_state, a SKU another product or variant
     * holds answers 409 with the refusal's sentence, related links the product cannot take answer 422 with each refusal
     * led by its row (related[n]), a refused graph answers its refusals; nothing saved.
     *
     * @param int|null $recordKey The record's key.
     *
     * @return int The record's id.
     *
     * @throws Save When the write's SKU is another unit's (409), its related links are refused (422), another write
     *              held its rows (409, Retry-After), or the save was refused otherwise.
     *
     * @since  2.3.0
     */
    protected function save($recordKey = null)
    {
        try {
            return parent::save($recordKey);
        } catch (PricesStateChanged $e) {
            // The write checked the product out before its save; a refused write gives it back as it found it.
            $model = $this->getModel('item', '', ['ignore_request' => true]);

            if ($model instanceof AdminItemModel) {
                $model->checkin($e->itemId);
            }

            throw new Save(ErrorText::of($e), 409, $e);
        } catch (Save $e) {
            foreach ($this->itemModels as $model) {
                if ($this->graph !== null && ($model->written()->refused ?? []) !== []) {
                    // The write checked the product out before its save; a refused write gives it back as it found it.
                    $model->checkin(RequestScalar::int($this->input, 'id'));

                    if (\in_array('busy', array_column($model->written()->refused, 'code'), true)) {
                        $this->app->setHeader('Retry-After', (string) ItemSaveBusyException::RETRY_AFTER, true);
                    }

                    throw new ItemGraphRefusedException(refusals: $model->written()->refused);
                }

                $refusal = $this->refusalOf(model: $model, previous: $e);

                if ($refusal !== null) {
                    throw $refusal;
                }
            }

            throw $e;
        }
    }

    /**
     * The refusal a product's save was refused with, as the API answers it: a SKU another product or variant holds 409
     * with the refusal's sentence, related links the product cannot take 422 led by their row, another write holding its
     * rows 409 with Retry-After; null for any other.
     *
     * @param AdminItemModel $model The model that saved.
     * @param \Throwable|null $previous The failure that led here.
     *
     * @since  2.3.0
     */
    private function refusalOf(AdminItemModel $model, ?\Throwable $previous = null): ?Save
    {
        foreach ($model->getErrors() as $error) {
            if ($error instanceof SkuInUseException) {
                return new Save($error->refusal->placed(), $error->refusal->status, $previous);
            }

            if ($error instanceof RelatedLinksRefusedException) {
                return new Save($error->placed(), $error->getCode(), $previous);
            }

            if ($error instanceof ItemSaveBusyException) {
                $this->app->setHeader('Retry-After', (string) ItemSaveBusyException::RETRY_AFTER, true);

                return new Save($error->refusal->placed(), $error->refusal->status, $previous);
            }
        }

        return null;
    }

    /**
     * Items list view amended to add filtering of data
     *
     * Each filter goes onto the model state under the name the items screen's filter form gives it, and the list
     * model applies it as it does for the screen (stock: in, low or out; fields: the item field values). A page holds
     * at most {@see HasApiGuards::LIST_PAGE_MOST} items ({@see HasApiGuards::boundListPage()}).
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');
        $filter = InputFilter::getInstance();

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
        }

        if (\array_key_exists('state', $apiFilterInfo)) {
            $this->modelState->set('filter.state', RequestScalar::member($apiFilterInfo, 'state', 'INT', 'filter'));
        }

        // The featured ones (1) or the others (0), as the list's Featured filter.
        $featured = $this->featuredFilter(filters: $apiFilterInfo);

        if ($featured !== null) {
            $this->modelState->set('filter.featured', $featured);
        }

        if (\array_key_exists('sku', $apiFilterInfo)) {
            $sku = trim((string) RequestScalar::member($apiFilterInfo, 'sku', 'STRING', 'filter'));

            if ($sku === '' || mb_strlen($sku) > 255 || preg_match('/[\x00-\x1F\x7F]/', $sku) === 1) {
                throw new Save('filter[sku] must be a SKU of 1 to 255 characters without control characters.', 400);
            }

            $this->modelState->set('filter.sku', $sku);
        }

        if (\array_key_exists('category', $apiFilterInfo)) {
            $this->modelState->set('filter.category', $filter->clean($apiFilterInfo['category'], 'INT'));
        }

        if (\array_key_exists('manufacturer', $apiFilterInfo)) {
            $this->modelState->set('filter.manufacturer', $filter->clean($apiFilterInfo['manufacturer'], 'INT'));
        }

        if (\array_key_exists('stock', $apiFilterInfo)) {
            $this->modelState->set('filter.stock', RequestScalar::member($apiFilterInfo, 'stock', 'CMD', 'filter'));
        }

        if (\array_key_exists('fields', $apiFilterInfo)) {
            $this->modelState->set('filter.fields', $this->fieldsFilter($apiFilterInfo['fields']));
        }

        // The products whose stock, prices or own fields changed at or after a time (commerce_changed_at): UTC, as every
        // date the API publishes, a bound with Z or an offset in its own zone.
        if (\array_key_exists('changed_since', $apiFilterInfo)) {
            $bound = CommerceChange::bound(bound: (string) RequestScalar::member($apiFilterInfo, 'changed_since', 'STRING', 'filter'));

            if ($bound === null) {
                throw new Save('filter[changed_since] must be a date and time, 2026-11-20T10:00:00Z (UTC when it states no zone).', 400);
            }

            $this->modelState->set('filter.changed_since', $bound);
        }

        $apiListInfo = $this->input->get('list', [], 'array');

        if (\array_key_exists('ordering', $apiListInfo)) {
            $this->modelState->set('list.ordering', RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list'));
        }

        if (\array_key_exists('direction', $apiListInfo)) {
            $this->modelState->set('list.direction', RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'));
        }

        return parent::displayList();
    }

    /**
     * The item field filter as the items screen hands it to the model: field id => the value ids asked for (any of
     * them; none asks which items use the field at all), from filter[fields][<field id>][]=<value id> or
     * filter[fields][<field id>]=<value id>. A field id that is not a positive whole number, and a value that is not
     * one value, is left out; a filter[fields] that is not a map narrows nothing, as on the screen.
     *
     * @param mixed $fields The filter's value as the request carries it.
     *
     * @return array<int, int[]>
     *
     * @since  2.2.1
     */
    private function fieldsFilter(mixed $fields): array
    {
        if (!\is_array($fields)) {
            return [];
        }

        $map = [];

        foreach ($fields as $fieldId => $valueIds) {
            $fieldId = (int) $fieldId;

            if ($fieldId <= 0) {
                continue;
            }

            $values = array_map('intval', array_filter((array) $valueIds, 'is_scalar'));
            $map[$fieldId] = array_values(array_filter($values, static fn (int $valueId): bool => $valueId > 0));
        }

        return $map;
    }

    /**
     * The keys the API does not write: the item read's `fields`, and the keys the item edit form's grids and lists post
     * (the variants' grid, the option and specification lists, the field order, the downloads grid), which the item
     * save reads from the request as the form posts them. Options, specifications, combinations and field values are
     * written as the API's own lists, and the related products (`related`) with the item, as the Related tab writes
     * them.
     *
     * @return string[]
     *
     * @since  2.2.1
     */
    protected function unwrittenKeys(): array
    {
        return ['fields', 'combinations_default', 'deleted_combination_ids',
            'deleted_option_value_ids', 'deleted_info_value_ids', 'info_values', 'item_downloads'];
    }

    /**
     * Where they are written instead.
     *
     * @since  2.2.1
     */
    protected function unwrittenReason(): string
    {
        return 'the item screen\'s own lists (the variants\' grid, the option and specification lists, the downloads) are not'
            . ' keys of the API; options, informational, combinations and field_values are sent as the API\'s lists, the'
            . ' downloads through v1/alfa/items/{id}/downloads. Nothing was saved.';
    }

    /**
     * Keep only the stock figures the client actually sent, then apply the shared guards.
     *
     * A stock figure is an instruction to the inventory service, so it counts only
     * when it is in the request body: the value core backfilled from the stored
     * projection is dropped. `available_quantity` is derived by the inventory
     * service and `inventory_stock_baseline` describes a form rendering, so a client
     * can send neither.
     *
     * @param array $data The save data after core's PATCH backfill.
     *
     *
     * @since   2.0.0
     */
    protected function preprocessSaveData(array $data): array
    {
        // The item model's own rule: a stock figure counts only when the body names it.
        $data = AdminItemModel::withoutUnsentStock(data: $data, sent: array_keys($this->requestBody()));

        // The labels as a read states them, and a null for the New label's choice, its corner or the own labels, in the
        // shape of the item form's Labels tab, the only one its form keeps.
        $data = ItemLabels::fromWire(data: $data, body: $this->requestBody());

        // The graph's keys are the write's steps ({@see self::readGraph()}), never the item form's fields.
        foreach (self::GRAPH_KEYS as $key) {
            unset($data[$key]);
        }

        // The shipping list as the item form posts it, its choice and its methods, when the write sends one
        // ({@see self::refuseUnwrittenKeys()}); a write that sends none leaves the list as it is.
        unset($data['shipments'], $data['shipments_scope']);

        if ($this->shipping !== null) {
            $data = $this->shipping + $data;
        }

        // The field order and Required choices as the Variants tab posts them, when the write sends them.
        unset($data['field_order'], $data['field_required']);
        $data = $this->fieldChoices + $data;

        return $this->guardedPreprocessSaveData(data: $data);
    }

    /**
     * The guards' refusal of the keys the write does not take, then the refusal of a stock shape the item does not
     * take ({@see self::refuseStockShapes()}), and of a shipping list the item form would not save
     * ({@see self::readShipping()}): all before core's edit checks the record out and before anything is saved.
     *
     * @param bool $update Whether the write is an update (PATCH) rather than a create (POST).
     *
     * @throws Save When the body carries an unwritten key or a stock shape the item does not take (422).
     * @throws ItemGraphRefusedException When its shipping list or its graph cannot be read (422, at its JSON pointer).
     *
     * @since  2.3.0
     */
    protected function refuseUnwrittenKeys(bool $update): void
    {
        $this->guardedRefuseUnwrittenKeys(update: $update);
        $this->refuseLabelPlacesAlone(body: $this->requestBody());
        $this->refuseStockShapes(body: $this->requestBody());
        $this->pricesState = $this->sentPricesState(body: $this->requestBody(), update: $update);
        $this->readShipping(body: $this->requestBody(), update: $update);
        $this->readFieldChoices(body: $this->requestBody(), update: $update);
        $this->readGraph(body: $this->requestBody());
    }

    /**
     * The product's field order and its Required choices, as its Variants tab posts them with the product's save:
     * field_order, the ids of the product's fields in the order wanted, every one of them once (the tab posts each
     * group's field in its place); field_required, an object of field id to true or false (required here or not), or null
     * to follow the field's own setting. Each id is a field of the product (its fields as a read lists them); a product
     * not saved yet has none, so a create takes neither. Refused 422 at its pointer, nothing saved.
     *
     * @param array $body The body.
     * @param bool $update Whether the write is an update.
     *
     * @throws ItemGraphRefusedException When either cannot be taken.
     *
     * @since  2.3.0
     */
    private function readFieldChoices(array $body, bool $update): void
    {
        $sent = array_values(array_intersect(['field_order', 'field_required'], array_keys($body)));

        if ($sent === []) {
            return;
        }

        if (!$update) {
            throw new ItemGraphRefusedException(refusals: array_map(static fn (string $key): Refusal => new Refusal(
                code: 'invalid',
                sentence: 'a product not saved yet has no fields; send it with a PATCH once the product is saved.',
                pointer: '/' . $key,
            ), $sent));
        }

        $itemId = RequestScalar::int($this->input, 'id');
        $own = array_map(static fn (object $field): int => (int) $field->id, ItemFieldsHelper::getDataForItem(itemId: $itemId)->fields ?? []);
        $refusals = [];
        $choices = [];

        if (\array_key_exists('field_order', $body)) {
            $order = $body['field_order'];
            $ids = \is_array($order) && array_is_list($order) ? array_filter($order, 'is_int') : null;

            if ($ids === null || \count($ids) !== \count($order) || \count(array_unique($ids)) !== \count($ids)
                || array_diff($ids, $own) !== [] || array_diff($own, $ids) !== []) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send the ids of every field of the product, each once, in the order wanted: ' . json_encode($own) . '.', pointer: '/field_order');
            } else {
                $choices['field_order'] = array_values($ids);
            }
        }

        if (\array_key_exists('field_required', $body)) {
            $required = $body['field_required'];

            if (!\is_array($required) || ($required !== [] && array_is_list($required))) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send an object of field id to true, false or null, {"5": true}.', pointer: '/field_required');
            } else {
                $choices['field_required'] = [];

                foreach ($required as $fieldId => $choice) {
                    if (!\in_array((int) $fieldId, $own, true) || (string) (int) $fieldId !== (string) $fieldId) {
                        $refusals[] = new Refusal(code: 'invalid', sentence: 'not a field of the product.', pointer: '/field_required/' . $fieldId);
                    } elseif (!\is_bool($choice) && $choice !== null) {
                        $refusals[] = new Refusal(code: 'invalid', sentence: 'send true (required here), false (not required here) or null (as the field).', pointer: '/field_required/' . $fieldId);
                    } else {
                        // The tab's choice: '1' or '0' pinned for this product, '' as the field.
                        $choices['field_required'][(int) $fieldId] = $choice === null ? '' : ($choice ? '1' : '0');
                    }
                }
            }
        }

        if ($refusals !== []) {
            throw new ItemGraphRefusedException(refusals: $refusals);
        }

        $this->fieldChoices = $choices;
    }

    /**
     * The product's shipping list the write sends, as the item form's Logistics tab posts it: shipments_scope, all (every
     * method) or only, and shipments, the methods of only; shipments alone is read as its scope ([] every method). Read
     * with the form's checks ({@see ReadsCatalogBodies::shippingList()}), a method not published now taken only when
     * the product's list holds it already. A variant's own list is written on its route, one variant at a time.
     *
     * @param array $body The request body.
     * @param bool $update Whether the write is an update (PATCH).
     *
     * @throws ItemGraphRefusedException When the list cannot be saved as sent (422, at its JSON pointer).
     *
     * @since  2.3.0
     */
    private function readShipping(array $body, bool $update): void
    {
        $itemId = $update ? RequestScalar::int($this->input, 'id') : 0;
        $held = $itemId > 0
            ? (ItemShipments::forItems(Factory::getContainer()->get(DatabaseInterface::class), [$itemId])[$itemId]->item ?? [])
            : [];
        [$fields, $refusals] = $this->shippingList(body: $body, held: $held, combination: false);

        if ($refusals !== []) {
            throw new ItemGraphRefusedException(refusals: $refusals);
        }

        $this->shipping = $fields === [] ? null : $fields;
    }

    /**
     * Answer 422 when label_corners, label_list_slots or label_item_slots come without labels: they place the labels a
     * write sends, and a write that sends no labels keeps the product's as they are.
     *
     * @param array $body The request body.
     *
     * @throws Save When they do (422).
     *
     * @since  2.3.0
     */
    private function refuseLabelPlacesAlone(array $body): void
    {
        $alone = array_values(array_intersect(['label_corners', 'label_list_slots', 'label_item_slots'], array_keys($body)));

        if ($alone !== [] && !\array_key_exists('labels', $body)) {
            throw new Save(implode(', ', $alone) . ': send them with labels, the ids of every label the product shows; they place'
                . ' the labels sent there. Nothing was saved.', 422);
        }
    }

    /**
     * The state of the product's own prices the client read and sends back with its prices ({@see PricesState}): the
     * update is refused 409 when the prices changed since, and nothing of it is saved. Without it the prices are
     * written as sent.
     *
     * @param array $body The request body.
     * @param bool $update Whether the write is an update (PATCH).
     *
     * @return string|null The state sent, or null.
     *
     * @throws Save When prices_state is sent on a create, without prices, or in another shape (422).
     *
     * @since  2.3.0
     */
    private function sentPricesState(array $body, bool $update): ?string
    {
        if (!\array_key_exists('prices_state', $body) || $body['prices_state'] === null) {
            return null;
        }

        if (!$update) {
            throw new Save('prices_state: send it on an update, with the prices it was read with. Nothing was saved.', 422);
        }

        if (!\array_key_exists('prices', $body)) {
            throw new Save('prices_state: send it with prices, the state the product\'s prices were read in. Nothing was saved.', 422);
        }

        if (!\is_string($body['prices_state']) || preg_match(PricesState::PATTERN, $body['prices_state']) !== 1) {
            throw new Save('prices_state: send it as the item read gives it, 32 hexadecimal digits. Nothing was saved.', 422);
        }

        return $body['prices_state'];
    }

    /**
     * POST creates a product, with its graph when the body sends one; a refused graph answers its refusals, each with
     * its JSON pointer, nothing saved.
     *
     * @return void
     *
     * @since  2.3.0
     */
    public function add()
    {
        try {
            $this->guardedAdd();
        } catch (ItemGraphRefusedException $e) {
            $this->refuse(refusals: $e->refusals);
        }
    }

    /**
     * PATCH changes a product, with its graph when the body sends one; a refused graph answers its refusals, each with
     * its JSON pointer, nothing saved.
     *
     * @return mixed What core's edit answers, or this controller with the refusals.
     *
     * @since  2.3.0
     */
    public function edit()
    {
        try {
            return $this->guardedEdit();
        } catch (ItemGraphRefusedException $e) {
            return $this->refuse(refusals: $e->refusals);
        }
    }

    /**
     * The product's graph the body sends, read into the write's steps in the order of resolution (values, options and
     * specifications, combinations with their stock; the product itself between the values and the options): each part
     * read as its own route reads it, a value or an option named by its id or by its field and code, a combination's
     * values by field (id or field_name) to value (id or code).
     *
     * @param array $body The request body.
     *
     * @throws ItemGraphRefusedException When a part cannot be read (422, each refusal at its JSON pointer).
     *
     * @since  2.3.0
     */
    private function readGraph(array $body): void
    {
        $sent = array_intersect_key($body, array_flip(self::GRAPH_KEYS));

        if ($sent === []) {
            return;
        }

        $steps = [];
        $refusals = [];
        $warnings = [];
        $list = static function (mixed $value, string $key) use (&$refusals): array {
            if (!\is_array($value) || !array_is_list($value)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send a list.', pointer: '/' . $key);

                return [];
            }

            return $value;
        };
        $reference = static function (mixed $entry, string $at) use (&$refusals): int|array|null {
            if (\is_int($entry) && $entry > 0) {
                return $entry;
            }

            if (\is_array($entry) && (\is_int($entry['field'] ?? null) || \is_string($entry['field'] ?? null)) && \is_string($entry['code'] ?? null)) {
                return ['field' => $entry['field'], 'code' => $entry['code']];
            }

            $refusals[] = new Refusal(code: 'invalid', sentence: 'name a value by its id, or by {"field": "colour", "code": "silver"}.', pointer: $at);

            return null;
        };

        foreach ($list($sent['field_values'] ?? [], 'field_values') as $n => $entry) {
            $at = '/field_values/' . $n;

            if (!\is_array($entry) || !(\is_int($entry['field'] ?? null) || \is_string($entry['field'] ?? null))) {
                $refusals[] = new Refusal(code: 'invalid', sentence: 'send {"field": "colour", "code": "silver", "translations": {"en_gb": {"name": "Silver"}}}.', pointer: $at);

                continue;
            }

            [$fields, $partRefusals, $partWarnings] = $this->valueFields(body: $entry, pointer: $at, alsoTaken: ['field']);
            array_push($refusals, ...$partRefusals);
            array_push($warnings, ...$partWarnings);
            $field = $entry['field'];
            $steps[] = static fn (ItemWriteService $write) => $write->value(field: $field, fields: $fields, pointer: $at);
        }

        foreach ($list($sent['options'] ?? [], 'options') as $n => $entry) {
            $at = '/options/' . $n;
            $entry = \is_array($entry) ? $entry : [];
            array_push($warnings, ...$this->unknownKeys(body: $entry, keys: ['value_id', 'value', 'operation', 'amount', 'apply_on'], what: 'an option', pointer: $at));
            $value = \array_key_exists('value', $entry) ? $reference($entry['value'], $at . '/value') : $reference($entry['value_id'] ?? null, $at . '/value_id');
            [$delta, $partRefusals] = $this->optionDelta(body: $entry, pointer: $at);
            array_push($refusals, ...$partRefusals);

            if ($value !== null) {
                $steps[] = static fn (ItemWriteService $write) => $write->option(
                    value: $value,
                    operation: $delta['operation'] ?? null,
                    amount: $delta['amount'] ?? null,
                    applyOn: $delta['apply_on'] ?? null,
                    pointer: $at,
                );
            }
        }

        if (\array_key_exists('informational', $sent)) {
            $values = [];

            foreach ($list($sent['informational'], 'informational') as $n => $entry) {
                $values[] = $reference($entry, '/informational/' . $n);
            }

            $steps[] = static fn (ItemWriteService $write) => $write->informational(values: $values, pointer: '/informational');
        }

        foreach ($list($sent['combinations'] ?? [], 'combinations') as $n => $entry) {
            $at = '/combinations/' . $n;

            if (!\is_array($entry) || !\is_array($entry['values'] ?? null) || $entry['values'] === [] || array_is_list($entry['values'])) {
                $refusals[] = new Refusal(code: 'values_missing', sentence: 'send values, an object of field (id or field_name) to value (id or code), {"colour": "silver", "6": 23}.', pointer: $at . '/values');

                continue;
            }

            // A variant's shipping list is written as its window writes it, one variant at a time, on its own route.
            foreach (array_intersect(['shipments_scope', 'shipments'], array_keys($entry)) as $key) {
                $refusals[] = new Refusal(code: 'one_variant', sentence: Text::_('COM_ALFA_API_ITEM_GRAPH_SHIPMENTS'), pointer: $at . '/' . $key);
            }

            array_push($warnings, ...$this->unknownKeys(
                body: $entry,
                keys: ['values', 'sku', 'gtin', 'mpn', 'state', 'manage_stock', 'default', 'overrides', 'translations', 'prices', 'stock'],
                what: 'a combination',
                pointer: $at,
            ));
            [$fields, $prices, $partRefusals, $partWarnings] = $this->combinationFields(body: $entry, pointer: $at);
            [$stock, $stockRefusals] = \array_key_exists('stock', $entry) ? $this->stockFigures(lines: $entry['stock'], pointer: $at . '/stock') : [[], []];
            array_push($refusals, ...$partRefusals, ...$stockRefusals);
            array_push($warnings, ...$partWarnings);
            $values = $entry['values'];
            $steps[] = static fn (ItemWriteService $write) => $write->combination(values: $values, fields: $fields, prices: $prices, stock: $stock, pointer: $at);
        }

        if ($refusals !== []) {
            throw new ItemGraphRefusedException(refusals: $refusals);
        }

        $this->graphWarnings = $warnings;
        $this->graph = static function (ItemWriteService $write) use ($steps): void {
            foreach ($steps as $step) {
                $step($write);
            }

            $write->from(origin: 'api');
        };
    }

    /**
     * Answer 422, naming the key and the shape, when the body states stock in a shape the item does not take.
     * `stock` is one figure for a product stocked at one location; `inventory_stock` is an object of location id to
     * figure, {"1": "3", "2": "2"}, each figure absolute, for a product without combinations that tracks stock. A
     * `stock` sent as an object or a list was read as no figure, and an `inventory_stock` keyed by anything but the
     * shop's stock locations wrote nothing: both answered 200. An empty figure ('' or null) is no figure, as before.
     *
     * @param array $body The request body.
     *
     * @throws Save When a stock key has another shape, or inventory_stock names something that is no stock location (422).
     *
     * @since  2.3.0
     */
    private function refuseStockShapes(array $body): void
    {
        $shape = 'for stock per location send inventory_stock, an object of location id to figure, {"1": "3", "2": "2"}.'
            . ' Nothing was saved.';

        if (\array_key_exists('stock', $body) && $body['stock'] !== null && !\is_scalar($body['stock'])) {
            throw new Save('stock: send one figure, a number such as "5", for a product stocked at one location; ' . $shape, 422);
        }

        if (!\array_key_exists('inventory_stock', $body) || $body['inventory_stock'] === null) {
            return;
        }

        $map = $body['inventory_stock'];

        if (!\is_array($map) || ($map !== [] && array_is_list($map))) {
            throw new Save('inventory_stock: send an object of location id to figure, {"1": "3", "2": "2"}, not a list or a single'
                . ' value. Nothing was saved.', 422);
        }

        $ids = [];

        foreach ($map as $key => $figure) {
            if ($figure !== null && !\is_scalar($figure)) {
                throw new Save('inventory_stock.' . $this->shownKey(key: (string) $key) . ': send one figure, a number such as "3", for each location. Nothing was saved.', 422);
            }

            if (preg_match('/^[1-9][0-9]*$/D', (string) $key) !== 1) {
                throw new Save('inventory_stock.' . $this->shownKey(key: (string) $key) . ' is not a stock location: the keys are the ids of the shop\'s stock'
                    . ' locations (GET v1/alfa/locations). Nothing was saved.', 422);
            }

            $ids[] = (int) $key;
        }

        if ($ids === []) {
            return;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $known = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_inventory_locations'))
                ->whereIn($db->quoteName('id'), $ids),
        )->loadColumn() ?: []);

        foreach ($ids as $id) {
            if (!\in_array($id, $known, true)) {
                throw new Save('inventory_stock.' . $id . ' is not a stock location: the keys are the ids of the shop\'s stock'
                    . ' locations (GET v1/alfa/locations). Nothing was saved.', 422);
            }
        }
    }

    /**
     * The note of a product the delete archived instead of deleting it: ItemModel::delete() archives a product that order
     * lines were sold as, whose orders are still fulfilled, cancelled and returned against its stock identity, and the
     * delete answers 200 with the product, archived, and this note.
     *
     * @param int $id The product.
     *
     * @since  2.2.1
     */
    protected function keptNote(int $id): string
    {
        return 'Product ' . $id . ' was archived instead of deleted: order lines were sold as it or its combinations. It is no'
            . ' longer offered or sold, and it stays the stock identity those orders are fulfilled, cancelled and returned against.';
    }

    /**
     * A product is deleted from the trash only, as the administrator's list of products deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}

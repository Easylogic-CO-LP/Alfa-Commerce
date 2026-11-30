<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Catalog;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Model\ItemModel;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Form\FormField;
use RuntimeException;
use Throwable;

/**
 * The one way a product is saved: the item screen, the REST API and an extension's code build the same write and
 * call save(), which runs the item save (ItemModel::write(), one transaction) and answers an ItemWriteResult.
 *
 *     $result = ItemWriteService::create()
 *         ->set('sku', 'SMX-128')
 *         ->set('name_en_gb', 'Smartphone X')
 *         ->set('categories', [3])
 *         ->save();
 *
 *     $result = ItemWriteService::change(42)->set('sku', 'SMX-128-B')->save();
 *
 * The fields are the item form's (administrator/forms/item.xml), a translated one by its language key (name_en_gb).
 * A write built in code is checked by the item form as the screen's is; on a change, what it leaves out keeps its
 * stored value, as a REST PATCH keeps it. The caller checks its own permission: the service writes what it is given.
 *
 * A product's whole graph is written with it in the same save, one transaction, through the services that own each
 * part:
 *
 *     $result = ItemWriteService::create()
 *         ->with(['sku' => 'SMX', 'name_en_gb' => 'Smartphone X', 'categories' => [3], 'manage_stock' => 1])
 *         ->value(field: 'colour', fields: ['code' => 'silver', 'name_en_gb' => 'Silver'])
 *         ->option(value: ['field' => 'warranty', 'code' => '2y'], operation: '+', amount: '49.00')
 *         ->informational(values: [['field' => 'material', 'code' => 'aluminium']])
 *         ->combination(values: ['colour' => 'silver', 'storage' => '512gb'], fields: ['sku' => 'SMX-SLV-512'], stock: [['location_id' => 1, 'quantity' => '5']])
 *         ->from('api')
 *         ->save();
 *
 * The order of resolution is fixed, each part able to name what the one before made: the item fields' values first
 * (ItemFieldValueService: created, or changed when the field already has a value with the code sent), then the product
 * itself (the item save), then its options and specifications (ItemOptionService: an option added, or its price change
 * set when the value is already one), then its combinations (CombinationService: created by their values, or changed
 * when the product already has one with those values), then the combinations' stock (InventoryCommands: each figure set
 * at its location). A value is named by its id or by its field (id or field_name) and code; a combination's values by
 * field (id or field_name) to value (id or code). Nothing is removed by a graph: options, combinations and values go
 * through their own removals. The first refusal of any part rolls the whole write back; the result names each part
 * written ({@see ItemWriteResult::$written}) or each refusal with its JSON pointer ({@see ItemWriteResult::$refused}).
 *
 * @api CHANGE CATALOGUE: save a product with the item save's rules, refusals and transaction.
 *
 * @since  2.3.0
 */
final class ItemWriteService
{
    /**
     * The lists a product's save empties when its data leaves them out; a change built in code, and a REST PATCH, keep
     * the stored list instead.
     *
     * @since  2.3.0
     */
    public const KEPT_WHEN_ABSENT = ['categories', 'manufacturers', 'allowedUsers', 'allowedUserGroups', 'prices', 'robots', 'related', 'sections', 'labels'];

    /**
     * The stored fields a change never lays back when it leaves them out: the stock figures, the images, and the lists
     * the variants and options are written by.
     *
     * @since  2.3.0
     */
    private const NEVER_LAID_BACK = ['stock', 'inventory_stock', 'inventory_stock_baseline', 'available_quantity', 'media', 'options', 'combinations',
        'informational', 'combinations_default', 'deleted_combination_ids', 'deleted_option_value_ids', 'deleted_info_value_ids', 'info_values',
        'field_order', 'field_required', 'item_downloads'];

    /**
     * The fields given, by the item form's names.
     *
     * @var array<string, mixed>
     * @since  2.3.0
     */
    private array $data = [];

    /**
     * The form as posted, when a controller gives the data it validated; null for a write built in code.
     *
     * @var array<string, mixed>|null
     * @since  2.3.0
     */
    private ?array $form = null;

    /**
     * The image files uploaded with the form.
     *
     * @since  2.3.0
     */
    private array $files = [];

    /**
     * The images the variants grid sent with the form, by variant id.
     *
     * @since  2.3.0
     */
    private array $combinationFiles = [];

    /**
     * Whether the write saves a copy, and the product it copies.
     *
     * @since  2.3.0
     */
    private bool $copy = false;

    /**
     * @since  2.3.0
     */
    private int $copyOf = 0;

    /**
     * The parts of the product's graph, in the order given within each part: values, options, specifications,
     * combinations.
     *
     * @var array{values: list<array>, options: list<array>, informational: ?array, combinations: list<array>}
     * @since  2.3.0
     */
    private array $graph = ['values' => [], 'options' => [], 'informational' => null, 'combinations' => []];

    /**
     * Where the write comes from: admin, api or sync (the combinations' event and the stock movements record it).
     *
     * @since  2.3.0
     */
    private string $origin = 'admin';

    /**
     * The warnings the save gives as it goes.
     *
     * @var list<array{message: string, type: string}>
     * @since  2.3.0
     */
    private array $warnings = [];

    /**
     * The state the writer read the product's own prices in ({@see PricesState}), when it sends one.
     *
     * @since  2.3.0
     */
    private ?string $pricesState = null;

    /**
     * The state the writer read the product's stock in, when it sent one ({@see StockState}).
     *
     * @since  2.3.0
     */
    private ?string $stockState = null;

    /**
     * @param int $id The product changed; 0 for a new one.
     *
     * @since  2.3.0
     */
    private function __construct(private readonly int $id)
    {
    }

    /**
     * A new product.
     *
     * @since  2.3.0
     */
    public static function create(): self
    {
        return new self(id: 0);
    }

    /**
     * A change of a product.
     *
     * @param int $id The product.
     *
     * @since  2.3.0
     */
    public static function change(int $id): self
    {
        return new self(id: max(0, $id));
    }

    /**
     * One field, by the item form's name.
     *
     * @param string $field The field (a translated one by its language key, name_en_gb).
     * @param mixed $value Its value.
     *
     * @since  2.3.0
     */
    public function set(string $field, mixed $value): self
    {
        $this->data[$field] = $value;

        return $this;
    }

    /**
     * Several fields, by the item form's names.
     *
     * @param array<string, mixed> $fields The fields.
     *
     * @since  2.3.0
     */
    public function with(array $fields): self
    {
        $this->data = $fields + $this->data;

        return $this;
    }

    /**
     * The data a controller validated through the item form, with the form as posted (its language keys, the stock
     * per location and the figures the screen showed, which the form's filter leaves out).
     *
     * @param array<string, mixed> $data The validated data.
     * @param array<string, mixed> $form The form as posted.
     *
     * @since  2.3.0
     */
    public function validated(array $data, array $form): self
    {
        $this->data = $data;
        $this->form = $form;

        return $this;
    }

    /**
     * Image files uploaded with the form, as it posts them.
     *
     * @param array $files The files.
     *
     * @since  2.3.0
     */
    public function files(array $files): self
    {
        $this->files = $files;

        return $this;
    }

    /**
     * Images for the product's variants, as the variants grid's Image cells post them with the form
     * (jform[combination_images][<variant id>]): each is stored with the save, as that variant's next image. Only a
     * current variant of the product saved takes one; another id stores nothing and is said.
     *
     * @param array $files The files, by variant id.
     *
     * @since  2.3.0
     */
    public function combinationImages(array $files): self
    {
        $this->combinationFiles = $files;

        return $this;
    }

    /**
     * Save a copy of a product: its addresses are made its own.
     *
     * @param int $originalId The product copied.
     *
     * @since  2.3.0
     */
    public function asCopyOf(int $originalId): self
    {
        $this->copy = true;
        $this->copyOf = $originalId;

        return $this;
    }

    /**
     * An item field's value written with the product: created, or changed when the field already has a value with the
     * code sent ({@see ItemFieldValueService}).
     *
     * @param int|string $field The field: its id or its field_name.
     * @param array<string, mixed> $fields The value's fields, by the Values tab's names (code, name_en_gb, state, ordering, valueparams).
     * @param string $pointer Where the value stands in the caller's request, for its refusals.
     *
     * @since  2.3.0
     */
    public function value(int|string $field, array $fields, string $pointer = ''): self
    {
        $this->graph['values'][] = ['field' => $field, 'fields' => $fields, 'pointer' => $pointer];

        return $this;
    }

    /**
     * An option of the product: added, or its price change set when the value is already one ({@see ItemOptionService}).
     *
     * @param int|array{field: int|string, code: string} $value The value: its id, or its field and code.
     * @param string|null $operation +, -, % or -%; null for an option that changes no price.
     * @param string|null $amount The amount.
     * @param string|null $applyOn start, final, or null to follow the shop's setting.
     * @param string $pointer Where the option stands in the caller's request, for its refusals.
     *
     * @since  2.3.0
     */
    public function option(int|array $value, ?string $operation = null, ?string $amount = null, ?string $applyOn = null, string $pointer = ''): self
    {
        $this->graph['options'][] = ['value' => $value, 'operation' => $operation, 'amount' => $amount, 'apply_on' => $applyOn, 'pointer' => $pointer];

        return $this;
    }

    /**
     * The product's specifications, replaced by the values given in their order ({@see ItemOptionService::informational()}).
     *
     * @param list<int|array{field: int|string, code: string}> $values The values: ids, or fields and codes.
     * @param string $pointer Where the list stands in the caller's request, for its refusals.
     *
     * @since  2.3.0
     */
    public function informational(array $values, string $pointer = ''): self
    {
        $this->graph['informational'] = ['values' => array_values($values), 'pointer' => $pointer];

        return $this;
    }

    /**
     * A combination of the product: created by its values, or changed when the product already has one with those
     * values ({@see CombinationService}); its stock figures set after every combination is written.
     *
     * @param array<int|string, int|string> $values Field (id or field_name) to value (id or code).
     * @param array<string, mixed> $fields The variant window's fields (sku, gtin, mpn, overrides, name_en_gb, state, default).
     * @param list<array>|null $prices The price rows as the window writes them; null leaves them as they are.
     * @param list<array{location_id: int, quantity: string}> $stock Each location's figure, set as its stock record's.
     * @param string $pointer Where the combination stands in the caller's request, for its refusals.
     *
     * @since  2.3.0
     */
    public function combination(array $values, array $fields = [], ?array $prices = null, array $stock = [], string $pointer = ''): self
    {
        $this->graph['combinations'][] = ['values' => $values, 'fields' => $fields, 'prices' => $prices, 'stock' => $stock, 'pointer' => $pointer];

        return $this;
    }

    /**
     * The state the writer read the product's own prices in ({@see PricesState::ofItems()}): the save is refused whole,
     * with PricesStateChanged, when they no longer have it, so a write made on prices someone else changed meanwhile
     * never overwrites that change unseen ({@see ItemModel::expectPricesState()}).
     *
     * @param string $state The state read.
     *
     * @since  2.3.0
     */
    public function expectPricesState(string $state): self
    {
        $this->pricesState = $state;

        return $this;
    }

    /**
     * The state the writer read the product's stock in ({@see StockState::of()}): the save is refused whole, with
     * StockStateChanged, when the stock no longer has it, so a figure typed over stock that moved meanwhile (a sale, a
     * return, another screen's change) never undoes that move unseen ({@see ItemModel::expectStockState()}).
     *
     * @param string $state The state read.
     *
     * @since  2.3.0
     */
    public function expectStockState(string $state): self
    {
        $this->stockState = $state;

        return $this;
    }

    /**
     * Where the write comes from, recorded by the combinations' event (admin, api or sync) and the stock movements.
     *
     * @param string $origin admin, api or sync.
     *
     * @since  2.3.0
     */
    public function from(string $origin): self
    {
        $this->origin = $origin;

        return $this;
    }

    /**
     * Save the product.
     *
     * @param ItemModel|null $model The item model of the controller that saves (it keeps the saved id and the errors
     *                              for Joomla's controller); null for a write built in code.
     *
     * @since  2.3.0
     */
    public function save(?ItemModel $model = null): ItemWriteResult
    {
        $this->warnings = [];
        $tasksBefore = Tasks::requestNotes();

        if ($model === null) {
            $model = self::freshModel();

            if ($this->form === null && !$this->prepare(model: $model)) {
                return new ItemWriteResult(saved: false, id: $this->id, refusals: self::errorsOf(model: $model));
            }
        }

        if ($this->pricesState !== null) {
            $model->expectPricesState(state: $this->pricesState);
        }

        if ($this->stockState !== null) {
            $model->expectStockState(state: $this->stockState);
        }

        if ($this->graph !== ['values' => [], 'options' => [], 'informational' => null, 'combinations' => []]) {
            return (new ItemGraphWrite(write: $this, model: $model, graph: $this->graph, origin: $this->origin))->save(tasksBefore: $tasksBefore);
        }

        $saved = $model->write(write: $this);
        $id = $saved ? (int) $model->getState($model->getName() . '.id') : $this->id;

        return new ItemWriteResult(
            saved: $saved,
            id: $id,
            refusals: $saved ? [] : self::errorsOf(model: $model),
            warnings: $this->warnings,
            tasks: array_values(array_map('intval', array_keys(array_diff_key(Tasks::requestNotes(), $tasksBefore)))),
        );
    }

    /**
     * The product changed; 0 for a new one.
     *
     * @internal ItemGraphWrite reads the write.
     *
     * @since  2.3.0
     */
    public function id(): int
    {
        return $this->id;
    }

    /**
     * The warnings given so far.
     *
     * @internal ItemGraphWrite reads the write.
     *
     * @return list<array{message: string, type: string}>
     *
     * @since  2.3.0
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * The data the save writes.
     *
     * @internal ItemModel::write() reads the write.
     *
     * @since  2.3.0
     */
    public function data(): array
    {
        return $this->data;
    }

    /**
     * The form as posted; for a write built in code, its own fields.
     *
     * @internal ItemModel::write() reads the write.
     *
     * @since  2.3.0
     */
    public function form(): array
    {
        return $this->form ?? $this->data;
    }

    /**
     * @internal ItemModel::write() reads the write.
     *
     * @since  2.3.0
     */
    public function uploads(): array
    {
        return $this->files;
    }

    /**
     * The images for the product's variants, by variant id ({@see self::combinationImages()}).
     *
     * @internal ItemModel::write() reads the write.
     *
     * @since  2.3.0
     */
    public function combinationUploads(): array
    {
        return $this->combinationFiles;
    }

    /**
     * @internal ItemModel::write() reads the write.
     *
     * @since  2.3.0
     */
    public function isCopy(): bool
    {
        return $this->copy;
    }

    /**
     * @internal ItemModel::write() reads the write.
     *
     * @since  2.3.0
     */
    public function copyOf(): int
    {
        return $this->copyOf;
    }

    /**
     * Note a warning of the save, for the caller to show.
     *
     * @internal ItemModel::write() reports through it.
     *
     * @param string $msg The sentence.
     * @param string $type warning or error.
     *
     * @since  2.3.0
     */
    public function warn(string $msg, string $type = 'warning'): void
    {
        $this->warnings[] = ['message' => $msg, 'type' => $type];
    }

    /**
     * A write built in code: on a change, what it leaves out taken from the stored product (the lists the save would
     * empty, the translated fields in every language); then checked by the item form as the screen's data is. A stored
     * value laid back keeps its stored text through the form's filter where that filter reads a date as the user's or
     * the server's local time and turns it into UTC (the product's publishing dates, its own labels' periods): the
     * stored date is UTC already, and turning it again would move it by the site's offset.
     *
     * @param ItemModel $model The model the save runs on.
     *
     * @return bool False when the form refuses the data (the model's errors say why).
     *
     * @since  2.3.0
     */
    private function prepare(ItemModel $model): bool
    {
        $data = $this->data;
        $laidBack = [];

        if ($this->id > 0) {
            $stored = $model->getItem($this->id);

            if (!\is_object($stored) || (int) ($stored->id ?? 0) !== $this->id) {
                $model->setError('Product ' . $this->id . ' does not exist.');

                return false;
            }

            $data['id'] = $this->id;

            // The product's own fields as stored, as a REST PATCH takes them: never a translated field, a stock figure (an instruction
            // only when the caller sends it), the images (a row not sent stays) or the variants' and options' lists
            // (written on their own paths).
            $form = $model->getForm(data: [], loadData: false);

            foreach ($form ? $form->getFieldset() : [] as $field) {
                $key = (string) $field->getAttribute('name');

                // A translated field is stored per language; the required ones are taken below.
                if ((string) $field->getAttribute('multilingual_table') !== '') {
                    continue;
                }

                if (!\array_key_exists($key, $data) && !\in_array($key, self::NEVER_LAID_BACK, true) && isset($stored->$key)) {
                    $data[$key] = $stored->$key;
                    $laidBack[] = $key;
                }
            }

            foreach (self::KEPT_WHEN_ABSENT as $key) {
                if (!\array_key_exists($key, $data) && isset($stored->$key)) {
                    $data[$key] = $stored->$key;
                    $laidBack[] = $key;
                }
            }

            // A required translated field left out takes its stored text in every language, as a REST PATCH takes
            // it; the others are left to the save, which keeps what it is not sent.
            $texts = MultilingualHelper::getMultilingualDataFlat(currentId: $this->id, primaryColumnName: 'id_item', tableName: '#__alfa_items');

            foreach ($form ? $form->getXml()->xpath('//field[@multilingual_table and @multilingual_pk]') ?: [] : [] as $element) {
                if (!\in_array((string) $element['required'], ['true', 'required', '1'], true)) {
                    continue;
                }

                foreach (MultilingualHelper::getLanguageTags() as $language) {
                    $key = MultilingualHelper::buildLangFieldKey(field: (string) $element['name'], tag: $language);

                    if (!\array_key_exists($key, $data) && \array_key_exists($key, $texts)) {
                        $data[$key] = $texts[$key];
                    }
                }
            }
        }

        $form = $model->getForm(data: $data, loadData: false);

        if (!$form) {
            return false;
        }

        $valid = $model->validate($form, $data);

        if ($valid === false) {
            return false;
        }

        foreach (array_unique($laidBack) as $key) {
            if (\array_key_exists($key, $valid) && self::holdsUtcDates(field: $form->getField($key))) {
                $valid[$key] = $data[$key];
            }
        }

        $this->data = $valid;
        $this->form = $data;

        return true;
    }

    /**
     * Whether a field of the item form holds a date its filter reads as the user's or the server's local time and turns
     * into UTC (user_utc, server_utc): itself, or a field of its subform's rows, at any depth.
     *
     * @param FormField|false $field The field, false for a name the form has not.
     *
     * @since  2.3.0
     */
    private static function holdsUtcDates(FormField|false $field): bool
    {
        if ($field === false) {
            return false;
        }

        if (\in_array(strtoupper((string) $field->getAttribute('filter')), ['USER_UTC', 'SERVER_UTC'], true)) {
            return true;
        }

        if (!$field instanceof SubformField) {
            return false;
        }

        foreach ($field->loadSubForm()->getFieldset() as $inner) {
            if (self::holdsUtcDates(field: $inner)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The administrator's item model, without the request's state.
     *
     * @since  2.3.0
     */
    private static function freshModel(): ItemModel
    {
        $model = Factory::getApplication()->bootComponent('com_alfa')->getMVCFactory()
            ->createModel('Item', 'Administrator', ['ignore_request' => true]);

        if (!$model instanceof ItemModel) {
            throw new RuntimeException('The item model of Alfa Commerce could not be made.');
        }

        return $model;
    }

    /**
     * The model's errors as sentences.
     *
     * @internal ItemGraphWrite reads them too.
     *
     * @param ItemModel $model The model.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function errorsOf(ItemModel $model): array
    {
        $errors = [];

        foreach ($model->getErrors() as $error) {
            $errors[] = $error instanceof Throwable ? ErrorText::of($error) : (string) $error;
        }

        return array_values(array_filter($errors, static fn (string $error): bool => $error !== ''));
    }
}

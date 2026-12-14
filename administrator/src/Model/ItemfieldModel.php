<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

// No direct access.
defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\FieldParams;
use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemFieldValueService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use SimpleXMLElement;
use Throwable;

/**
 * Item field model.
 *
 * Manages the global product-field definitions (#__alfa_item_fields): the
 * machine key, plugin type, behavior (informational / option / variant),
 * filter/search flags, category scoping and the plugin-specific params.
 * Translatable name/description persist through MultilingualHelper into
 * #__alfa_item_fields_<langtag>.
 *
 * @since  2.0.0
 */
class ItemfieldModel extends AlfaAdminModel
{
    /**
     * The records carry an edit lock: their form takes it and the list's Check-in releases it.
     *
     * @var bool
     * @since  3.0.0
     */
    protected $checks_out = true;

    /**
     * The admin-contract entity of this screen.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'itemfield';

    /**
     * The states its list's Change status sets: Publish, Unpublish, Archive and Trash.
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [1, 0, 2, -2];

    /*
     * CONTRACT COVERAGE NOTES:
     * - save() returns before parent::save() when a new category is not available:
     *   nothing persisted, so the contract's onAlfaAdminValidate/BeforeSave/AfterSave
     *   bracket rightly does not fire.
     * - delete() returns before parent::delete() on an empty id batch and when the
     *   combination-bound guard vetoes the batch: nothing reached the table, so
     *   the delete bracket fires only for batches that actually delete.
     * - the after-save events bracket the field's own row: its Values tab is written
     *   after them (ItemFieldValueService), and the values written are announced on
     *   their own once committed (onAlfaCatalogEntityChanged, entity itemfieldvalue), as
     *   the values a REST write or a write built in code changes are. A field's deletion
     *   announces its values removed the same way.
     */

    /**
     * @var string Alias to manage history control
     */
    public $typeAlias = 'com_alfa.itemfield';

    protected $formName = 'itemfield';

    /**
     * @var object|false|null The record getItem() read for the form, kept for its data; false when it could not be
     *                        read, null until it is read.
     *
     * @since  2.0.0
     */
    protected $item = null;

    /**
     * Build the form and inject the type plugin's params (alfa-item-fields
     * group). Once a field has an id, `type` and `behavior` are locked:
     * changing the type would orphan plugin-owned value params, changing the
     * behavior would invalidate existing combinations. The key stays free: a
     * text and a template name the field by its number.
     *
     * @param array $data Data for the form.
     * @param bool $loadData True to load form data from the model state.
     *
     * @return \Joomla\CMS\Form\Form|false The Form object on success, false on failure.
     *
     * @since  2.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        $app = Factory::getApplication();

        $form = $this->loadForm(
            'com_alfa.' . $this->formName,
            $this->formName,
            [
                'control' => 'jform',
                'load_data' => $loadData,
            ],
        );

        if (empty($form)) {
            return false;
        }

        $idFromInput = RequestScalar::int($app->getInput(), 'id');
        $id = (int) $this->getState($this->formName . '.id', $idFromInput);

        $item = ($this->item === null ? $this->getItem() : $this->item);

        $folder = AlfaHelper::addPluginForm(form: $form, data: (array) $data, values: (array) ($item->params ?? []), type: 'itemfields');
        self::addValueSettings(form: $form, folder: $folder);
        self::describeRowOnce(form: $form);

        if ($id > 0) {
            $form->setFieldAttribute('type', 'readonly', 'true');
        }

        return $form;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return mixed The data for the form.
     *
     * @since  2.0.0
     */
    protected function loadFormData()
    {
        // A post kept for another record never fills this one (KeptPost).
        $data = KeptPost::forRecord(
            stateKey: 'com_alfa.edit.itemfield.data',
            recordId: (int) $this->getState($this->getName() . '.id'),
        );

        // A save refused because the list left out values products use kept the post without them: they are back, after
        // the posted rows, so the next save keeps the rest of what was typed.
        if ($data !== [] && \is_array($data['values'] ?? null)) {
            $data['values'] = self::withValuesInUse(fieldId: (int) ($data['id'] ?? 0), rows: $data['values']);
        }

        if (empty($data)) {
            if ($this->item === null) {
                $this->item = $this->getItem();
            }

            $data = $this->item;

            // A record that could not be read fills nothing.
            if (!\is_object($data)) {
                return [];
            }

            $data->itemfieldsparams = $data->params;

            // VISIBILITY: showon rule / effect / depends_on preset live inside
            // the params JSON; mirror them onto the standalone form fields.
            $p = $data->params;
            if (is_string($p)) {
                $p = json_decode($p, true) ?: [];
            }
            $p = (array) $p;
            $data->showon = (string) ($p['showon'] ?? '');
            $data->showon_effect = (string) ($p['showon_effect'] ?? 'hide');
        }

        return $data;
    }

    /**
     * Load an item field and attach its category scoping ids (read from the
     * #__alfa_item_field_categories junction; empty = available everywhere).
     *
     * @param int|null $pk The id of the field to load (null = state id).
     *
     * @return object|bool The populated field object, or false on failure.
     *
     * @since  2.0.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            $item->categories = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_item_field_categories', 'item_field_id', 'category_id');
            $item->values = (int) $item->id > 0 ? array_map(self::formRow(...), ItemFieldValueService::read(fieldId: (int) $item->id)) : [];
        }

        return $item;
    }

    /**
     * A value as a row of the Values tab holds it: the id, the name in each content language ({language: name}), the
     * code ('' for none), whether it is published and the field type's settings of the value. The inverse of
     * {@see self::serviceFields()}.
     *
     * @param array{id: int, code: ?string, state: int, params: array, translations: array<string, array{name: string, alias: string}>} $value
     *                                                                                                                                         A value as {@see ItemFieldValueService::read()} gives it.
     *
     * @return array{id: int, name: array<string, string>, code: string, state: int, valueparams: array}
     *
     * @since  3.0.0
     */
    private static function formRow(array $value): array
    {
        return [
            'id' => $value['id'],
            'name' => array_map(static fn (array $text): string => $text['name'], $value['translations']),
            'code' => (string) ($value['code'] ?? ''),
            'state' => (int) $value['state'],
            'valueparams' => $value['params'],
        ];
    }

    /**
     * A row of the Values tab as the value's fields {@see ItemFieldValueService} writes: its name in each language
     * (name_en_gb), its code, whether it is published and the field type's settings when the row has them, and its
     * place in the list when one is given. Null for a new row with no name in any language, a blank row that is not
     * saved.
     *
     * @param array $row The row as the form's filter gives it: id (0 for a new one), name, code, state, valueparams.
     * @param int|null $ordering Its place in the list; null to leave the place as it is (a new value goes last).
     *
     * @return array<string, mixed>|null
     *
     * @since  3.0.0
     */
    private static function serviceFields(array $row, ?int $ordering): ?array
    {
        $fields = $ordering === null ? [] : ['ordering' => $ordering];
        $named = false;

        foreach ((array) ($row['name'] ?? []) as $language => $name) {
            $fields[MultilingualHelper::buildLangFieldKey(field: 'name', tag: (string) $language)] = (string) $name;
            $named = $named || trim((string) $name) !== '';
        }

        if ((int) ($row['id'] ?? 0) <= 0 && !$named) {
            return null;
        }

        if (\array_key_exists('code', $row)) {
            $fields['code'] = trim((string) $row['code']);
        }

        if (\array_key_exists('state', $row)) {
            $fields['state'] = $row['state'];
        }

        if (isset($row['valueparams']) && \is_array($row['valueparams'])) {
            $fields['valueparams'] = $row['valueparams'];
        }

        return $fields;
    }

    /**
     * The stored values a posted list leaves out, the ones its save removes.
     *
     * @param list<int> $storedIds The field's values.
     * @param list<array> $rows The posted rows.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private static function leftOut(array $storedIds, array $rows): array
    {
        return array_values(array_diff($storedIds, array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows)));
    }

    /**
     * The field type's settings of a value (the fields under valueparams in its params/value.xml), added to the row
     * of the Values tab's subform, so every value shows them, a new one too. A form asked for again keeps the ones it
     * holds.
     *
     * @param Form $form The field's form.
     * @param string|null $folder The type's plugin folder, null for none.
     *
     * @since  3.0.0
     */
    private static function addValueSettings(Form $form, ?string $folder): void
    {
        $row = $form->getXml()->xpath('//field[@name="values"]/form')[0] ?? null;

        if ($row === null || $folder === null || !is_file($folder . '/params/value.xml') || $row->xpath('fields[@name="valueparams"]') !== []) {
            return;
        }

        $file = simplexml_load_file($folder . '/params/value.xml');

        if (!$file instanceof SimpleXMLElement) {
            return;
        }

        $target = dom_import_simplexml($row);

        foreach ($file->xpath('/form/fields[@name="valueparams"]') ?: [] as $settings) {
            $target->appendChild($target->ownerDocument->importNode(dom_import_simplexml($settings), true));
        }
    }

    /**
     * What each part of a value's row is, said once above the Values tab's list: for every field of the row that has a
     * description (the name, the code, the published switch, the field type's settings), a Joomla note with the
     * field's own label and description before the list, and the description hidden in the rows, which then show only
     * their labels and inputs. A form asked for again keeps the notes it holds.
     *
     * @param Form $form The field's form, the type's settings already in the row.
     *
     * @since  3.0.0
     */
    private static function describeRowOnce(Form $form): void
    {
        $xml = $form->getXml();
        $list = $xml->xpath('//fieldset[@name="values"]/field[@name="values"]')[0] ?? null;
        $row = $list === null ? null : ($list->xpath('form')[0] ?? null);

        if ($row === null) {
            return;
        }

        $before = dom_import_simplexml($list);

        foreach ($row->xpath('field[@description] | fields/field[@description] | fields/fieldset/field[@description]') ?: [] as $field) {
            $note = 'values_about_' . $field['name'];

            if ($xml->xpath('//fieldset[@name="values"]/field[@name="' . $note . '"]') !== []) {
                continue;
            }

            $field['hiddenDescription'] = 'true';
            $element = $before->ownerDocument->createElement('field');

            foreach (['name' => $note, 'type' => 'note', 'label' => (string) $field['label'], 'description' => (string) $field['description']] as $attribute => $value) {
                $element->setAttribute($attribute, $value);
            }

            $before->parentNode->insertBefore($element, $before);
        }
    }

    /**
     * A kept list with the stored values it leaves out that products use put back after its rows, in their order: they
     * cannot be removed, so the save that left them out was refused, and the list the form shows again holds them.
     *
     * @param int $fieldId The field; 0 for a new one, which has no stored values.
     * @param array $rows The kept rows.
     *
     * @return list<array>
     *
     * @since  3.0.0
     */
    private static function withValuesInUse(int $fieldId, array $rows): array
    {
        $rows = array_values(array_map(static fn (mixed $row): array => (array) $row, $rows));
        $leftOut = $fieldId > 0 ? self::leftOut(storedIds: array_column(ItemFieldValueService::read(fieldId: $fieldId), 'id'), rows: $rows) : [];
        $inUse = ItemFieldValueService::usage(valueIds: $leftOut)['ids'];

        return $inUse === [] ? $rows : array_merge($rows, array_map(self::formRow(...), ItemFieldValueService::read(fieldId: $fieldId, valueIds: $inUse)));
    }

    /**
     * The Values tab's list as one write of the field's values ({@see ItemFieldValueService}, the one way values are
     * written): the stored values the list leaves out removed, then the rows in their posted order, changed or created
     * ({@see self::serviceFields()}: a new row without a name in any language is a blank row and skipped). The places
     * are written only when the list's order changed ({@see self::reordered()}); otherwise every value keeps its place
     * and a new one goes last. The service writes of each row only what differs from the value.
     *
     * @param int $fieldId The field; 0 for one not saved yet, for the write's judgement only.
     * @param list<array> $rows The subform's rows: id (0 for a new one), name ({language: name}), code, state,
     *                          valueparams.
     * @param list<int> $storedIds The field's values, in their order.
     *
     * @since  3.0.0
     */
    private static function valuesWrite(int $fieldId, array $rows, array $storedIds): ItemFieldValueService
    {
        $write = ItemFieldValueService::of(fieldId: $fieldId);
        $removed = self::leftOut(storedIds: $storedIds, rows: $rows);

        if ($removed !== []) {
            $write->remove(valueIds: $removed);
        }

        $kept = array_values(array_filter($rows, static fn (array $row): bool => self::serviceFields(row: $row, ordering: null) !== null));
        $placed = self::reordered(rows: $kept, storedIds: array_values(array_diff($storedIds, $removed)));

        foreach ($kept as $place => $row) {
            $fields = (array) self::serviceFields(row: $row, ordering: $placed ? $place : null);
            $valueId = (int) ($row['id'] ?? 0);
            $valueId > 0 ? $write->change(valueId: $valueId, fields: $fields) : $write->create(fields: $fields);
        }

        return $write;
    }

    /**
     * Whether the list's order differs from the values' stored order: the values it keeps stand in another order, or a
     * new row stands before one of them. A new row after all of them changes no order.
     *
     * @param list<array> $rows The rows that are saved, in their posted order.
     * @param list<int> $storedIds The values the list keeps, in their stored order.
     *
     * @since  3.0.0
     */
    private static function reordered(array $rows, array $storedIds): bool
    {
        $ids = array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $rows);
        $firstNew = array_search(0, $ids, true);
        $kept = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));

        return $kept !== array_map('intval', $storedIds)
            || ($firstNew !== false && array_filter(\array_slice($ids, $firstNew), static fn (int $id): bool => $id > 0) !== []);
    }

    /**
     * Why the Values tab's list cannot be saved, judged before anything of the field is written, or null when it can: a
     * value it leaves out that products use (it cannot be removed), or a row the values' rules refuse (a code malformed
     * or taken, a setting that is not an object).
     *
     * @param int $fieldId The field; 0 for a new one.
     * @param list<array> $rows The subform's rows.
     * @param list<int> $storedIds The field's values, in their order.
     *
     * @since  3.0.0
     */
    private static function valuesRefusal(int $fieldId, array $rows, array $storedIds): ?string
    {
        $usage = ItemFieldValueService::usage(valueIds: self::leftOut(storedIds: $storedIds, rows: $rows));

        if ($usage['ids'] !== []) {
            return Text::sprintf('COM_ALFA_ITEMFIELD_VALUE_DELETE_IN_USE', \count($usage['ids']), $usage['items']);
        }

        $sentences = array_map(static fn (Refusal $refusal): string => $refusal->sentence, self::valuesWrite(fieldId: $fieldId, rows: $rows, storedIds: $storedIds)->check());

        return $sentences === [] ? null : implode(' ', array_values(array_unique($sentences)));
    }

    /**
     * Method to save the form data.
     *
     * @param array $data The form data.
     *
     * @return bool True on success, False on error.
     *
     * @since  2.0.0
     */
    public function save($data)
    {
        $app = Factory::getApplication();
        $input = $app->getInput();

        // Recover the per-language flat keys (e.g. name_en_gb) and other undeclared
        // keys the form filter drops, without overwriting any validated field or
        // resurrecting the housekeeping fields the form unsets. Recovered
        // per-language values are safehtml-cleaned like their base field.
        $rawData = $input->post->get('jform', [], 'array');
        $data = MultilingualHelper::mergeValidatedFormData($data, $rawData, $this->getForm($data, false));

        $table = $this->getTable();
        $key = $table->getKeyName();
        $isNew = ($data[$key] ?? 0) <= 0;

        // VISIBILITY: fold the standalone showon rule + effect into the params JSON. Items can override per assignment
        // in their wizard. A write that leaves out the rule, its effect or the plugin's settings (a REST PATCH of other
        // keys; the form always posts the three) keeps the stored ones, the plugin's settings while the field keeps its
        // type: the params column is written whole.
        $stored = [];
        $storedType = '';

        if (!$isNew && (!\array_key_exists('showon', $data) || !\array_key_exists('showon_effect', $data) || !\array_key_exists('itemfieldsparams', $data))
            && $table->load((int) $data[$key])) {
            $stored = json_decode((string) $table->params, true) ?: [];
            $storedType = (string) $table->type;
        }

        if (!isset($data['itemfieldsparams']) || !is_array($data['itemfieldsparams'])) {
            $keepsType = $storedType !== '' && (string) ($data['type'] ?? $storedType) === $storedType;
            $data['itemfieldsparams'] = !\array_key_exists('itemfieldsparams', $data) && $keepsType
                ? array_diff_key($stored, array_flip(['showon', 'showon_effect']))
                : [];
        }

        $data['itemfieldsparams']['showon'] = (string) ($data['showon'] ?? ($stored['showon'] ?? ''));
        $data['itemfieldsparams']['showon_effect'] = (string) ($data['showon_effect'] ?? ($stored['showon_effect'] ?? 'hide'));
        unset($data['showon'], $data['showon_effect']);

        // Persist the plugin's params (itemfieldsparams fieldset) as the JSON
        // params column. Core never interprets the plugin's own contents.
        $data['params'] = json_encode($data['itemfieldsparams'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;

        // A NEW category must be available (not archived or trashed, not inside an archived or trashed category);
        // one the record already holds is kept. Refused before anything is written.
        $categoryRefusal = RecordPickerPolicy::categoryRefusalForSave(
            recordId:     (int) ($data['id'] ?? 0),
            posted:       (array) ($data['categories'] ?? []),
            table:        '#__alfa_item_field_categories',
            recordColumn: 'item_field_id',
        );

        if ($categoryRefusal !== null) {
            return $this->refuseField(pointer: '/categories', sentence: $categoryRefusal);
        }

        // The Values tab's list, which its subform posts whole (with no row, its empty input); a write that leaves it out, a
        // REST one, keeps the values as they are. It is judged before anything is written: a refused list refuses the
        // whole save, and Joomla keeps what was typed for the form, which shows it again with the reason.
        $values = \is_array($data['values'] ?? null) ? array_values(array_map(static fn (mixed $row): array => (array) $row, $data['values'])) : null;
        $storedIds = [];

        if ($values !== null) {
            $storedIds = $isNew ? [] : array_column(ItemFieldValueService::read(fieldId: (int) $data[$key]), 'id');
            $valuesRefusal = self::valuesRefusal(fieldId: $isNew ? 0 : (int) $data[$key], rows: $values, storedIds: $storedIds);

            if ($valuesRefusal !== null) {
                return $this->refuseField(pointer: '/values', sentence: $valuesRefusal);
            }
        }

        // What the field gives its products' search words before this save; a new field gives none.
        $searchedBefore = $isNew ? [] : $this->searched(fieldIds: [(int) $data[$key]]);

        if (!parent::save($data)) {
            return false;
        }

        $currentId = !$isNew ? (int) $data['id'] : (int) $this->getState($this->getName() . '.id');

        // MULTILINGUAL: persist per-language translations (name, description).
        MultilingualHelper::saveMultilingualData(
            currentId:         $currentId,
            primaryColumnName: 'id_item_field',
            tableName:         '#__alfa_item_fields',
            data:              $data,
            aliasFields:       [],
        );

        // Category scoping: NO rows means "available in all categories", so an
        // empty selection must NOT write a zero-id placeholder row.
        AlfaHelper::setAssocsToDb($currentId, $data['categories'] ?? [], '#__alfa_item_field_categories', 'item_field_id', 'category_id', false);

        // The list, judged above, written. Refused here only when the values changed in between (another save): the field
        // is saved, and the reason is said.
        if ($values !== null) {
            foreach (self::valuesWrite(fieldId: $currentId, rows: $values, storedIds: $storedIds)->save()->refusals as $refusal) {
                $app->enqueueMessage($refusal->sentence, 'error');
            }
        }

        // The field's own part of its products' rows: its name in their search words while it is searchable and
        // published. When that changed, every product with a published value of it is rebuilt, through the projection
        // manager, so an index an extension registers hears it too, by the work policy: few enough products are rebuilt
        // now, more are marked and left to the background work. A change of its values reached their own products
        // above. Non-fatal: never block the field save.
        try {
            $reached = $this->searchReached(before: $searchedBefore, after: $this->searched(fieldIds: [$currentId]));

            if ($reached !== [] && !(new ProjectionManager())->syncWhere(condition: $this->usingCondition(fieldIds: $reached), words: true)) {
                $this->alfaSayCatalogueFollows();
            }
        } catch (Throwable $searchException) {
            \Joomla\CMS\Log\Log::add(
                '[ItemfieldModel::save] Search re-sync failed for field ' . $currentId . ': ' . ErrorText::of($searchException),
                \Joomla\CMS\Log\Log::WARNING,
                'com_alfa',
            );
        }

        return true;
    }

    /**
     * Prepare and sanitise the table prior to saving.
     *
     * @param \Joomla\CMS\Table\Table $table Table Object
     *
     * @return void
     *
     * @since  2.0.0
     */
    protected function prepareTable($table)
    {
        $user = $this->getCurrentUser();

        if ($table->id == 0 && empty($table->created_by)) {
            $table->created_by = $user->id;
        }

        // New definitions land at the END of the list: without this every
        // row saves with ordering 0 and the list order is engine-arbitrary.
        if ($table->id == 0 && empty($table->ordering)) {
            $table->ordering = $table->getNextOrder();
        }

        $table->modified_by = $user->id;

        parent::prepareTable($table);
    }

    /**
     * Change the published state of one or more fields, then re-sync the items
     * whose search words that changes.
     *
     * The search document only carries values of fields that are `searchable = 1
     * AND state = 1` (SearchDocumentBuilder::readFieldValues), and that document is
     * STORED, not evaluated at query time. So unpublishing a field leaves its value
     * names searchable (the merchant hides a field and it keeps producing hits)
     * and publishing one leaves its values unfindable until something else happens
     * to re-save each item. The filter rows do not read a field's state: a field
     * that is not searchable reaches no item ({@see self::searched()}).
     *
     * @param array $pks The field ids being changed.
     * @param int $value The new state.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        $fieldIds = array_values(array_filter(array_map('intval', (array) $pks)));
        $before = $this->searched(fieldIds: $fieldIds);

        if (!parent::publish($pks, $value)) {
            return false;
        }

        try {
            $reached = $this->searchReached(before: $before, after: $this->searched(fieldIds: $fieldIds));

            // Through ProjectionManager, NOT ItemSearchProjection directly. Calling
            // the search projection alone would keep the built-in index correct while
            // every third-party projection registered on the seam heard nothing,
            // which is precisely the divergence the seam exists to prevent. By the
            // work policy: few enough items are rebuilt now, more are left to the
            // background work.
            if ($reached !== [] && !(new ProjectionManager())->syncWhere(condition: $this->usingCondition(fieldIds: $reached), words: true)) {
                $this->alfaSayCatalogueFollows();
            }
        } catch (Throwable $e) {
            // Non-fatal, like every other projection failure: the state change itself
            // succeeded and must not be reported as a failure.
            Log::add(
                '[ItemfieldModel::publish] re-sync failed: ' . ErrorText::of($e),
                Log::WARNING,
                'com_alfa',
            );
        }

        return true;
    }

    /**
     * Items carrying a value of any of these fields, as a condition on #__alfa_items (the work policy reads and marks
     * by it).
     *
     * @param int[] $fieldIds The field ids.
     *
     * @since  3.0.0
     */
    private function usingCondition(array $fieldIds): string
    {
        $db = $this->getDatabase();
        $fieldIds = array_values(array_filter(array_map('intval', $fieldIds), static fn (int $id): bool => $id > 0));

        return $fieldIds === [] ? '0 = 1' : $db->quoteName('id') . ' IN (SELECT ' . $db->quoteName('item_id') . ' FROM ' . $db->quoteName('#__alfa_item_field_value_index')
            . ' WHERE ' . $db->quoteName('field_id') . ' IN (' . implode(',', $fieldIds) . '))';
    }

    /**
     * What these fields give their products' search words: each field that is searchable and published, by its id,
     * with its name in each language; a field that gives none is absent. A change of its values reaches their own
     * products ({@see ItemFieldValueService::save()}).
     *
     * @param int[] $fieldIds The fields.
     *
     * @return array<int, array<string, string>>
     *
     * @since  3.0.0
     */
    private function searched(array $fieldIds): array
    {
        $db = $this->getDatabase();
        $fieldIds = array_values(array_filter(array_map('intval', $fieldIds), static fn (int $id): bool => $id > 0));

        if ($fieldIds === []) {
            return [];
        }

        $ids = array_map('intval', $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName('#__alfa_item_fields') . ' WHERE ' . $db->quoteName('searchable') . ' = 1'
            . ' AND ' . $db->quoteName('state') . ' = 1 AND ' . $db->quoteName('id') . ' IN (' . implode(',', $fieldIds) . ')',
        )->loadColumn() ?: []);
        $texts = MultilingualHelper::getMultilingualDataForIds(ids: $ids, primaryColumnName: 'id_item_field', tableName: '#__alfa_item_fields');
        $searched = [];

        foreach ($ids as $id) {
            foreach (MultilingualHelper::getLanguageTags() as $tag) {
                $searched[$id][$tag] = (string) ($texts[$id][$tag]['name'] ?? '');
            }
        }

        return $searched;
    }

    /**
     * The fields whose part of their products' search words a change made different: one that joined or left them
     * (searchable or published, or no longer), or one renamed in a language while in them.
     *
     * @param array<int, array<string, string>> $before What the fields gave before ({@see self::searched()}).
     * @param array<int, array<string, string>> $after What they give now.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private function searchReached(array $before, array $after): array
    {
        $reached = [];

        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $id) {
            if (($before[$id] ?? null) !== ($after[$id] ?? null)) {
                $reached[] = (int) $id;
            }
        }

        return $reached;
    }

    /**
     * Whether any of these fields is searchable: its values are then in the products' search words.
     *
     * @param int[] $fieldIds The fields.
     *
     * @since  3.0.0
     */
    private function searchableAmong(array $fieldIds): bool
    {
        $db = $this->getDatabase();
        $fieldIds = array_values(array_filter(array_map('intval', $fieldIds), static fn (int $id): bool => $id > 0));

        return $fieldIds !== [] && (bool) $db->setQuery(
            'SELECT 1 FROM ' . $db->quoteName('#__alfa_item_fields') . ' WHERE ' . $db->quoteName('searchable') . ' = 1'
            . ' AND ' . $db->quoteName('id') . ' IN (' . implode(',', $fieldIds) . ')',
            0,
            1,
        )->loadResult();
    }

    /**
     * Delete the selected fields with full cascade: their value pool (plus the
     * values' translations, price impacts, per-item subsets and combination
     * links), the per-item assignments, the category scoping and the field
     * translations themselves.
     *
     * Combinations that referenced a deleted variant field keep their rows but
     * lose the link; the item's combination generator flags them for review
     * on the next regenerate.
     *
     * @param array &$pks The ids of the fields to delete.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function delete(&$pks)
    {
        $db = $this->alfaDriver();
        $pks = array_map('intval', (array) $pks);

        // Permission first: the usage guard below reads the value pool and explains which
        // items hold a field, work a user who may not delete fields must not trigger.
        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'delete', user: $this->getCurrentUser())) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            $pks = [];

            return false;
        }

        if (!$pks) {
            return true;
        }

        // Collect the fields' value ids first: their dependents go with them.
        $query = $db->getQuery(true)
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__alfa_item_field_values'))
            ->whereIn($db->quoteName('item_field_id'), $pks);
        $db->setQuery($query);
        $valueIds = array_map('intval', $db->loadColumn());

        // GUARD: a field an item still depends on is not deletable: as a variant
        // dimension it is part of the combination's identity, and as an option or
        // a spec it is a line the product still shows. Unpublishing is the
        // reversible way to retire one; deletion is refused while anything points
        // at it. The question is shared with the Values tab; only the response
        // differs (see ItemFieldValueService::usage()).
        if ($valueIds) {
            $binding = ItemFieldValueService::usage(valueIds: $valueIds);

            if ($binding['items'] > 0) {
                // Only the surfaces that actually hold it: "0 offered options" in a
                // refusal reads like a bug report, not an explanation.
                $via = [];

                foreach (['combinations', 'options', 'informational'] as $surface) {
                    if ($binding[$surface] > 0) {
                        $via[] = Text::plural(
                            'COM_ALFA_ITEMFIELD_DELETE_IN_USE_' . strtoupper($surface),
                            $binding[$surface],
                        );
                    }
                }

                // A model error, not a queued message: the back office prints it, and the REST delete answers 409
                // with the sentence instead of 204 for a field that is still there.
                $this->setError(new DeleteRefusedException(
                    Text::plural('COM_ALFA_ITEMFIELD_DELETE_IN_USE', $binding['items'])
                    . ' ' . Text::sprintf('COM_ALFA_ITEMFIELD_DELETE_IN_USE_VIA', implode(', ', $via))
                    . ' ' . Text::_('COM_ALFA_ITEMFIELD_DELETE_IN_USE_UNPUBLISH'),
                ));

                return false;
            }
        }

        $projections = new ProjectionManager();
        $reached = [];

        // Every delete veto, Alfa's and Joomla's, before the transaction and its locks: no plugin code
        // runs under them.
        if (!$this->alfaAskBeforeDelete(pks: (array) $pks)) {
            return false;
        }

        // The field rows themselves go through the standard pipeline (ACL,
        // checked-out guard, content events); children cascade after, all in
        // one transaction so a mid-way failure leaves nothing orphaned. Closed
        // through TransactionState, so what the delete owes after its commit
        // (its after-events) is heard then, once.
        $nested = TransactionState::isOpen(db: $db);
        $db->transactionStart(true);

        try {
            // Which items carry these fields' values, read NOW because the cascade
            // below deletes #__alfa_item_field_value_index, after which the
            // association is unrecoverable. Without this their search documents keep
            // the dead field's value names (and greeklish aliases) forever. Read by
            // the work policy: few enough are rebuilt after the commit, more are
            // marked here, in this transaction, and left to the background work.
            $reached = $projections->reachBefore(
                condition: $this->usingCondition(fieldIds: array_map('intval', (array) $pks)),
                words:     $this->searchableAmong(fieldIds: array_map('intval', (array) $pks)),
            );
            $this->alfaDeleteAsked = true;

            if (!parent::delete($pks)) {
                TransactionState::rollBackLevel(db: $this->alfaDriver());

                return false;
            }

            if ($valueIds) {
                // The values go with everything that names them, as a value removed on the Values tab goes.
                ItemFieldValueService::cascade(db: $db, valueIds: $valueIds);
            }

            // SELECTION-ONLY, again: the field is gone, the cart lines that
            // referenced it are not. Runs inside the transaction opened above,
            // so the repository nests as a savepoint.
            (new CartRepository($db))->removeSelectionsForFields($pks);

            // The search index and category links of the dead fields.
            foreach (
                [
                    '#__alfa_item_field_value_index' => 'field_id',
                    '#__alfa_item_field_categories' => 'item_field_id',
                ] as $tableName => $column
            ) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($tableName))
                        ->whereIn($db->quoteName($column), $pks),
                )->execute();
            }

            // Plugin configs of the deleted fields (item-level + variant rows).
            FieldParams::deleteForFields(fieldIds: $pks);

            // MULTILINGUAL: remove the fields' per-language rows.
            MultilingualHelper::deleteMultilingualData(
                ids:               $pks,
                primaryColumnName: 'id_item_field',
                tableName:         '#__alfa_item_fields',
            );

            TransactionState::commitLevel(db: $this->alfaDriver());
        } catch (Throwable $e) {
            // A failure that ended the transaction this was called inside is
            // that caller's to hear: answered with a refusal, the caller would
            // commit work the server has already discarded.
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $nested) {
                throw $e;
            }

            Factory::getApplication()->enqueueMessage(ErrorText::of($e), 'error');

            return false;
        }

        // Rebuild the projections of every item that referenced the dead field,
        // now that the cascade is committed. Mirrors save()'s resync; the delete
        // side simply never had one.
        if ($reached !== [] && !$projections->syncReached(itemIds: $reached)) {
            $this->alfaSayCatalogueFollows();
        }

        return true;
    }
}

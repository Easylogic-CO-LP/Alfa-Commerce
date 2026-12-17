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
use Alfa\Component\Alfa\Administrator\Helper\FieldsHelper;
use Alfa\Component\Alfa\Administrator\Helper\FreeName;
use Alfa\Component\Alfa\Administrator\Helper\InstalledLanguage;
use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\RoleRegistry;
use Alfa\Component\Alfa\Administrator\Helper\SchemaChange;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Event\Model;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Table\Table;
use Joomla\String\StringHelper;
use RuntimeException;
use Throwable;

/**
 * Item model.
 *
 * @since  1.0.0
 */
class FormfieldModel extends AlfaAdminModel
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
    protected string $alfaEntity = 'formfield';

    /**
     * The states its list's Change status sets: Publish, Unpublish, Archive and Trash.
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [1, 0, 2, -2];

    /*
     * CONTRACT COVERAGE NOTES:
     * - save() aborts BEFORE parent::save() when the derived field_name is empty or a
     *   posted value exceeds the field's maxlength, so the onAlfaAdminValidate /
     *   BeforeSave / AfterSave bracket fires only for saves that actually reach the
     *   table; those aborts also happen before any #__alfa_user_info DDL.
     * - delete() always routes through parent::delete(), so the contract's delete
     *   bracket fires on every batch; the columns are removed after it, inside the
     *   same transaction's reach (see delete()).
     */

    /**
     * @var string Alias to manage history control
     */
    public $typeAlias = 'com_alfa.formfield';

    protected $formName = 'formfield';

    /**
     * Deferred #__alfa_user_info DDL (column add/rename), captured by
     * manageUserInfoTable() and run by save() after the row is written, inside
     * its transaction, on a connection of its own (SchemaChange::apart()). An
     * ALTER cannot be rolled back, so it runs last, and a failure of it rolls
     * the row back.
     *
     * @var callable|null
     * @since 2.0.0
     */
    protected $pendingUserInfoDdl = null;

    /**
     * What undoes {@see self::$pendingUserInfoDdl}: the column made is removed, the column renamed takes its name
     * back. Run when the transaction's commit fails after the change.
     *
     * @var callable|null
     * @since 3.0.0
     */
    protected $pendingUserInfoUndo = null;

    /**
     * @var object|false|null The record getItem() read for the form, kept for its data; false when it could not be
     *                        read, null until it is read.
     *
     * @since  1.0.0
     */
    protected $item = null;
    protected $orderUserInfoTableName = '#__alfa_user_info';

    /**
     * Joomla's AdminModel::batch() handles copy/move. We only reassign group_id,
     * so disable copy/move and register the custom command. No command name turns
     * it off: AdminModel::batch() copies or moves only under a name.
     */
    protected $batch_copymove = '';

    protected $batch_commands = [
        'group_id' => 'batchGroup',
    ];

    /**
     * Value carrying "No group" through the batch: the dialog posts it as '0', which core's AdminModel::batch() reads
     * as no command at all (it dispatches on `!empty($commands[$identifier])`) and refuses the batch as empty.
     *
     * @since  3.0.0
     */
    private const BATCH_GROUP_NONE = 'none';

    /**
     * The Checkout fields list's Batch value, judged before anything is written: group_id, the id of a group to put the
     * fields in, or 0 ("No group") to take them out of theirs; '' (the dialog's "Select") is left alone, and the batch
     * then changes nothing.
     *
     * @param array $commands The dialog's fields, as posted.
     * @param list<int> $pks The fields.
     *
     * @return array{0: array, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    protected function judgeBatch(array $commands, array $pks): array
    {
        $group = $commands['group_id'] ?? '';

        if ($group === '') {
            return [$commands, []];
        }

        if ($group === 0 || $group === '0' || $group === self::BATCH_GROUP_NONE) {
            $commands['group_id'] = self::BATCH_GROUP_NONE;

            return [$commands, []];
        }

        $id = self::batchId(value: $group);

        if ($id === null) {
            return [$commands, [new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_GROUP_SEND'), pointer: '/batch/group_id')]];
        }

        // Only a group that exists: a field is never put in one that does not.
        if ($this->batchRowsOf(table: '#__alfa_form_field_groups', ids: [$id]) === []) {
            return [$commands, [new Refusal(code: 'not_found', sentence: Text::_('COM_ALFA_FORM_FIELDS_GROUP_INVALID'), pointer: '/batch/group_id')]];
        }

        $commands['group_id'] = (string) $id;

        return [$commands, []];
    }

    /**
     * Batch command: put the selected fields in the group (judgeBatch()), or in none.
     *
     * @param string $value The group's id, or BATCH_GROUP_NONE.
     * @param array $pks The fields.
     * @param array $contexts The context of each field.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    protected function batchGroup($value, $pks, $contexts)
    {
        $groupId = $value === self::BATCH_GROUP_NONE ? 0 : (int) $value;
        $pks = array_map('intval', (array) $pks);

        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__alfa_form_fields'))
                ->set($db->quoteName('group_id') . ' = ' . $groupId)
                ->whereIn($db->quoteName('id'), $pks),
        )->execute();

        Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_FORM_FIELDS_GROUP_SET_SUCCESSFULLY'), 'info');

        return true;
    }

    /**
     * The longest column name MySQL and MariaDB accept: a field name is its #__alfa_user_info column.
     *
     * @since  3.0.0
     */
    public const COLUMN_NAME_MAX = 64;

    /**
     * The sections a field shows in, each its own column of the field's row and its own chip on the list: the
     * registration form, the checkout's delivery details and its invoice details.
     *
     * @var list<string>
     * @since  3.0.0
     */
    public const VISIBILITY_SECTIONS = ['registration', 'shipping', 'billing'];

    /**
     * Unparameterised MySQL types accepted as-is (no size/precision).
     */
    private const ALLOWED_SQL_TYPES_SIMPLE = [
        'tinyint', 'smallint', 'mediumint', 'int', 'bigint',
        'float', 'double', 'real',
        'date', 'datetime', 'timestamp', 'time', 'year',
        'tinytext', 'text', 'mediumtext', 'longtext',
        'json',
        'tinyblob', 'blob', 'mediumblob', 'longblob',
        'boolean', 'bool',
    ];

    /**
     * Regex patterns for parameterised types (varchar(N), decimal(M,N), etc.).
     * Keep sizes capped to reasonable values so nobody passes varchar(99999999).
     */
    private const ALLOWED_SQL_TYPES_PATTERNS = [
        '/^(tiny|small|medium|big)?int\(\d{1,3}\)$/',
        '/^(decimal|numeric)\(\d{1,3},\d{1,3}\)$/',
        '/^(float|double)(\(\d{1,3},\d{1,3}\))?$/',
        '/^(var)?char\(\d{1,5}\)$/',
        '/^(var)?binary\(\d{1,5}\)$/',
    ];

    /**
     * True if $type is a MySQL column type we allow. Trims whitespace and
     * matches case-insensitively. Rejects anything that isn't an exact match
     * (no trailing SQL, no comments, no newlines).
     * @since  1.0.0
     */
    protected static function isAllowedSqlType(string $type): bool
    {
        $t = strtolower(trim($type));

        if ($t === '') {
            return false;
        }

        if (in_array($t, self::ALLOWED_SQL_TYPES_SIMPLE, true)) {
            return true;
        }

        foreach (self::ALLOWED_SQL_TYPES_PATTERNS as $pattern) {
            if (preg_match($pattern, $t)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the form, inject plugin (fields-group) fields, and lock structural
     * attributes on edit. Once a field has an id, `type` and `sql_type` are made
     * readonly because changing them would alter the backing #__alfa_user_info column.
     *
     * @param array $data Data for the form.
     * @param bool $loadData True to load form data from the model state.
     *
     * @return \Joomla\CMS\Form\Form|false The Form object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        // Initialise variables.
        $app = Factory::getApplication();
        // Form::addFieldPath(JPATH_ADMINISTRATOR . '/components/com_users/models/fields');

        // Get the form.
        $form = $this->loadForm(
            'com_alfa.' . $this->formName,
            $this->formName,
            [
                'control' => 'jform',
                'load_data' => $loadData,
            ],
        );

        // Get ID of the article from input
        $idFromInput = RequestScalar::int($app->getInput(), 'id');

        // On edit order, we get ID of order from order.id state, but on save, we use data from input
        $id = (int) $this->getState($this->formName . '.id', $idFromInput);

        if (empty($form)) {
            return false;
        }

        $item = ($this->item === null ? $this->getItem() : $this->item);

        AlfaHelper::addPluginForm(form: $form, data: (array) $data, values: (array) ($item->params ?? []), type: 'formfields');

        if ($id > 0) {
            $form->setFieldAttribute('type', 'readonly', 'true'); // field type cannot change cause the sql type may change also
            $form->setFieldAttribute('sql_type', 'readonly', 'true', 'formfieldsparams'); // sql type can never change
        }

        // A SYSTEM row's definition is the product's; the editor must not offer
        // what save() will refuse. What stays editable is what the merchant
        // owns: the label, the group, the order and where it shows (above its
        // floor). Uniqueness is deliberately absent, not merely fixed: a
        // checkout address is not an account, so the same email may appear on
        // many records (a returning guest, a household); the account's
        // address is what Joomla keeps unique, at registration.
        if ($id > 0 && \is_object($item) && (int) ($item->is_system ?? 0) === 1) {
            $form->setFieldAttribute('field_name', 'readonly', 'true');
            $form->setFieldAttribute('field_name', 'class', 'readonly');
            $form->removeField('unique');
            $form->removeField('users');
            $form->removeField('usergroups');
            $form->removeField('state');

            foreach (['registration', 'shipping', 'billing'] as $section) {
                if (RoleRegistry::floor((string) $item->role, $section) === FieldsHelper::LEVEL_REQUIRED) {
                    // The floor is not a default the merchant can talk down.
                    $form->setFieldAttribute($section, 'readonly', 'true');
                    $form->setFieldAttribute($section, 'filter', 'unset');
                }
            }
        }

        return $form;
    }

    /**
     * Method to get the data that should be injected in the form.
     *
     * @return mixed The data for the form.
     *
     * @since  1.0.0
     */
    protected function loadFormData()
    {
        // A post kept for another record never fills this one (KeptPost).
        $data = KeptPost::forRecord(
            stateKey: 'com_alfa.edit.formfield.data',
            recordId: (int) $this->getState($this->getName() . '.id'),
        );

        if (empty($data)) {
            if ($this->item === null) {
                $this->item = $this->getItem();
            }

            $data = $this->item;

            // A record that could not be read fills nothing.
            if (!\is_object($data)) {
                return [];
            }

            $data->formfieldsparams = $data->params;

            // SHOWON lives inside the params JSON. Mirror it onto the
            // standalone top-level `showon` field so ShowonField hydrates
            // the builder on edit (replaces the old formfieldsparams wrapper).
            $p = $data->params;
            if (is_string($p)) {
                $p = json_decode($p, true) ?: [];
            }
            $p = (array) $p;
            $data->showon = (string) ($p['showon'] ?? '');
        }

        return $data;
    }

    /**
     * Load a form field and attach its assigned user and usergroup ids
     * (read from the #__alfa_form_fields_users / _usergroups join tables).
     *
     * @param int $pk The id of the field to load (null = state id).
     *
     * @return object|bool The populated field object, or false on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            $item->users = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_form_fields_users', 'field_id', 'user_id');
            $item->usergroups = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_form_fields_usergroups', 'field_id', 'usergroup_id');
        }

        return $item;
    }

    /**
     * Method to save the form data.
     *
     * @param array $data The form data.
     *
     * @return bool True on success, False on error.
     *
     * @since  1.0.0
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
        $isNew = $data[$key] <= 0;

        // IDENTITY ROLE + SYSTEM LOCK are written by the seeds, never by a form
        // post: a crafted request must not turn a merchant field into "the
        // email". A SYSTEM row keeps its definition (type, column, role, lock,
        // published, not unique) and its visibility floors; the merchant owns
        // position, group, label and everything above the floor.
        $stored = (!$isNew && $table->load((int) $data[$key])) ? clone $table : null;
        $data['role'] = $stored->role ?? null;
        $data['is_system'] = (int) ($stored->is_system ?? 0);

        // A write that leaves out the field's settings or its visibility rule (a REST PATCH of other keys; the form
        // always posts both) keeps the stored ones: the params column is written whole. The type's own settings are
        // kept while the field keeps its type, its layout and its rule whatever the type.
        if ($stored !== null) {
            $kept = json_decode((string) $stored->params, true) ?: [];

            if (!\array_key_exists('formfieldsparams', $data)) {
                $data['formfieldsparams'] = (string) ($data['type'] ?? $stored->type) === (string) $stored->type
                    ? array_diff_key($kept, ['showon' => true])
                    : array_intersect_key($kept, [FieldsHelper::DISPLAY_LAYOUT => true]);
            }

            if (!\array_key_exists('showon', $data) && isset($kept['showon'])) {
                $data['showon'] = (string) $kept['showon'];
            }
        }

        // The layout its value is shown with, as a REST write sends it (display_layout, beside the field's other
        // keys); the form posts it inside its settings.
        if (\array_key_exists(FieldsHelper::DISPLAY_LAYOUT, $data)) {
            if (!isset($data['formfieldsparams']) || !\is_array($data['formfieldsparams'])) {
                $data['formfieldsparams'] = [];
            }

            $data['formfieldsparams'][FieldsHelper::DISPLAY_LAYOUT] = (string) $data[FieldsHelper::DISPLAY_LAYOUT];
            unset($data[FieldsHelper::DISPLAY_LAYOUT]);
        }

        if ($stored !== null && (int) $stored->is_system === 1) {
            $data['type'] = $stored->type;
            $data['field_name'] = $stored->field_name;
            $data['state'] = 1;
            $data['unique'] = 0;

            foreach (['registration', 'shipping', 'billing'] as $section) {
                $data[$section] = max(
                    (int) ($data[$section] ?? 0),
                    RoleRegistry::floor((string) $stored->role, $section),
                );
            }

            // Shown to EVERY customer: a user/usergroup restriction would hide
            // the identity capture from exactly the guests it exists for.
            $data['users'] = [];
            $data['usergroups'] = [];

            // The definition includes what the value IS: the email row keeps
            // its email validation and both rows stay plain text (filter),
            // whatever the params tab posts.
            if (!isset($data['formfieldsparams']) || !is_array($data['formfieldsparams'])) {
                $data['formfieldsparams'] = [];
            }

            $data['formfieldsparams']['filter'] = 'string';
            $data['formfieldsparams']['validation'] = $stored->role === RoleRegistry::EMAIL ? 'email' : '';
        }

        // A saved field keeps its type: its column in the customers' details holds values of that type, and nothing
        // converts them. The form shows the type read only; a write that sends another is refused before anything is
        // written, so a field's row never names a type its column does not have.
        if ($stored !== null && isset($data['type']) && (string) $data['type'] !== (string) $stored->type) {
            return $this->refuseSave(code: 'type_locked', sentence: Text::sprintf('COM_ALFA_FORMFIELD_TYPE_LOCKED', (string) $stored->field_name));
        }

        // field_name is the machine key / DB column (NOT translatable). When the
        // user leaves it blank, derive it from the name, preferring the default
        // language, then any other language that actually has a value.
        $fromName = empty($data['field_name']);

        if ($fromName) {
            $candidates = [$data['name_' . MultilingualHelper::getDefaultLanguageTag()] ?? ''];

            foreach ($data as $dataKey => $dataValue) {
                if (is_string($dataValue) && str_starts_with($dataKey, 'name_')) {
                    $candidates[] = $dataValue;
                }
            }

            foreach ($candidates as $candidate) {
                if (trim((string) $candidate) !== '') {
                    $data['field_name'] = $candidate;
                    break;
                }
            }
        }

        $typedName = trim((string) $data['field_name']);
        $data['field_name'] = self::columnName($typedName);

        // A name made from the field's name is cut to the column's length, by whole letters, as an address is; a name
        // the merchant typed is his, and a longer one is refused below.
        if ($fromName) {
            $data['field_name'] = FreeName::after(name: $data['field_name'], taken: static fn (string $name): bool => false, limit: self::COLUMN_NAME_MAX);
        }

        // A field_name is mandatory: it becomes the #__alfa_user_info column.
        // Bail out with a friendly message rather than letting an empty
        // "ALTER TABLE ADD ``" blow up (MySQL 1166 Incorrect column name ''),
        // and refuse a name the column cannot carry before anything is saved:
        // the ALTER runs after the row save and must not fail there.
        if ($data['field_name'] === '') {
            return $this->refuseField(pointer: '/field_name', sentence: $typedName === ''
                ? Text::_('COM_ALFA_FORMFIELD_NAME_REQUIRED')
                : Text::sprintf('COM_ALFA_FORMFIELD_NAME_EMPTY', $typedName));
        }

        if (mb_strlen($data['field_name']) > self::COLUMN_NAME_MAX) {
            return $this->refuseField(pointer: '/field_name', sentence: Text::sprintf('COM_ALFA_FORMFIELD_NAME_TOO_LONG', $data['field_name'], mb_strlen($data['field_name']), self::COLUMN_NAME_MAX));
        }

        // A new name for a field a status e-mail names ({field_<name>}) is refused, naming every place: those texts are
        // the merchant's own and change only by his hand, and the rename itself renames a column, which no transaction
        // takes back. A visibility rule names a field by its number, so a rename leaves every rule as it was.
        if ($stored !== null && $data['field_name'] !== (string) $stored->field_name) {
            $uses = $this->usesOfName(name: (string) $stored->field_name);

            if ($uses !== []) {
                return $this->refuseField(pointer: '/field_name', sentence: Text::sprintf('COM_ALFA_FORMFIELD_RENAME_IN_USE', $stored->field_name, $data['field_name'], StaffWords::items($uses)), code: 'in_use');
            }
        }

        // SHOWON: the standalone `showon` field carries the builder's
        // canonical JSON. Fold it into formfieldsparams so it persists in the
        // params JSON (FormFieldsPlugin reads params->get('showon')); no DB
        // column and no formfieldsparams wrapper needed.
        if (array_key_exists('showon', $data)) {
            if (!isset($data['formfieldsparams']) || !is_array($data['formfieldsparams'])) {
                $data['formfieldsparams'] = [];
            }
            $data['formfieldsparams']['showon'] = (string) $data['showon'];
            unset($data['showon']);
        }

        // The column's type (sql_type) of a saved field is the stored one, whatever a write sends: the column keeps it.
        $storedSqlType = $stored !== null ? ((json_decode((string) $stored->params, true) ?: [])['sql_type'] ?? null) : null;

        if (\is_string($storedSqlType) && $storedSqlType !== '') {
            if (!isset($data['formfieldsparams']) || !\is_array($data['formfieldsparams'])) {
                $data['formfieldsparams'] = [];
            }

            $data['formfieldsparams']['sql_type'] = $storedSqlType;
        }

        // Assign plugin field params to our params variable in the database; a field stored without any, saved with
        // none, stays without.
        $data['params'] = (isset($data['formfieldsparams']) && is_array($data['formfieldsparams']) && ($data['formfieldsparams'] !== [] || $stored === null || $stored->params !== null))
            ? (json_encode($data['formfieldsparams'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null) : null;

        // Validate BEFORE any schema change: a too-long value must abort without
        // having altered the backing column. (The cast must wrap the coalesce:
        // `(string) $data['value'] ?? ''` binds the ?? to the cast, so the guard was
        // dead and warned on a missing key.)
        $max = (int) ($data['formfieldsparams']['maxlength'] ?? 0);
        if ($max > 0 && mb_strlen((string) ($data['value'] ?? '')) > $max) {
            return $this->refuseField(pointer: '/value', sentence: Text::sprintf('COM_ALFA_FIELD_VALUE_TOO_LONG', $max));
        }

        // Alfa's before-save is asked before the transaction (its listeners may adjust the data, the column included).
        // Joomla's onContentBeforeSave runs inside it (parent::save()); onContentAfterSave and onAlfaAdminAfterSave wait
        // for its commit.
        $asked = $this->alfaAskSave(data: $data);

        if ($asked === null) {
            return false;
        }

        $data = $asked;

        // The column's type is written into the column's definition, so it must be one a checkout field can have: a type
        // that is not one (the form sends the field type's own, a crafted write may send anything) is refused before
        // anything is written. Checked as Alfa's before-save leaves the data, which may change it.
        if (!self::isAllowedSqlType((string) ($data['formfieldsparams']['sql_type'] ?? 'text'))) {
            return $this->refuseSave(code: 'sql_type_refused', sentence: Text::_('COM_ALFA_FORMFIELD_SQL_TYPE_REFUSED'));
        }

        // The column the field's values are kept in, and its change (made, or renamed), worked out from the customers'
        // details before the transaction: read inside it, they would be held, and the change waits for every reader.
        $data['field_name'] = $this->manageUserInfoTable($data);
        [$change, $undo] = $this->takeColumnChange();

        // The language tables are extended BEFORE the transaction opens: DDL commits implicitly.
        MultilingualHelper::ensureLangSchemaForData(tableName: '#__alfa_form_fields', primaryColumnName: 'id_formfield', data: $data);

        // ONE TRANSACTION for the row, its texts and its visibility, and the column changed last, on a connection of
        // its own (SchemaChange): MySQL commits a transaction before a schema change on the same connection, so a
        // change there committed the row first, and a change that then failed left a row naming a column the
        // customers' details do not have. A change that fails now rolls the row back: a new field is not made, a
        // renamed one keeps its name. The change waits for the customers' details at most SchemaChange::LOCK_WAIT
        // seconds. Inside a caller's transaction a save that changes a column is refused: no rollback of that
        // transaction could undo the change.
        $db = $this->alfaDriver();
        $outer = TransactionState::isOpen($db);
        $changing = false;
        $changed = false;
        $db->transactionStart(true);

        try {
            $this->alfaSaveAsked = $data;

            if (!parent::save($data)) {
                TransactionState::rollBackLevel(db: $db);

                return false;
            }

            $currentId = !$isNew ? (int) $data['id'] : (int) $this->getState($this->getName() . '.id');

            // MULTILINGUAL: persist per-language translations (name, field_label,
            // field_description).
            MultilingualHelper::saveMultilingualData(
                currentId:         $currentId,
                primaryColumnName: 'id_formfield',
                tableName:         '#__alfa_form_fields',
                data:              $data,
                aliasFields:       [],
            );

            // An unposted (empty) visibility multiselect omits its key, hence `?? []`.
            $assignZeroIdIfDataEmpty = true;
            AlfaHelper::setAssocsToDb($currentId, $data['users'] ?? [], '#__alfa_form_fields_users', 'field_id', 'user_id', $assignZeroIdIfDataEmpty);
            AlfaHelper::setAssocsToDb($currentId, $data['usergroups'] ?? [], '#__alfa_form_fields_usergroups', 'field_id', 'usergroup_id', $assignZeroIdIfDataEmpty);

            if ($change !== null) {
                if ($outer) {
                    TransactionState::rollBackLevel(db: $db);

                    return $this->refuseSave(code: 'in_transaction', sentence: Text::sprintf('COM_ALFA_FORMFIELD_SAVE_IN_TRANSACTION', (string) $data['field_name']));
                }

                $changing = true;
                $change();
                $changed = true;
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $outer) {
                // The caller's transaction ended with ours: its work is gone too, and it hears the failure itself.
                throw $e;
            }

            if (!$changing) {
                throw $e;
            }

            $column = (string) $data['field_name'];

            if (!$changed) {
                // The customers' details were in use: nothing was saved, and the save may be sent again.
                if (MysqlError::number($e) === 1205) {
                    return $this->refuseSave(
                        code: 'column_not_changed',
                        sentence: Text::sprintf('COM_ALFA_FORMFIELD_SAVE_COLUMN_FAILED', $column, Text::sprintf('COM_ALFA_FORMFIELD_TABLE_BUSY', SchemaChange::LOCK_WAIT)),
                    );
                }

                return $this->saveFailed(failure: $e, says: static fn (string $reason): string => Text::sprintf('COM_ALFA_FORMFIELD_SAVE_COLUMN_FAILED', $column, $reason));
            }

            // The commit failed after the column changed: the change is undone, so the column agrees with the row
            // the rollback kept.
            try {
                if ($undo !== null) {
                    $undo();
                }
            } catch (Throwable $undoFailure) {
                return $this->saveFailed(
                    failure: $e,
                    says: static fn (string $reason, string $undoReason): string => Text::sprintf('COM_ALFA_FORMFIELD_SAVE_COLUMN_LEFT', $column, $reason, $undoReason),
                    undo: $undoFailure,
                );
            }

            return $this->saveFailed(failure: $e, says: static fn (string $reason): string => Text::sprintf('COM_ALFA_FORMFIELD_SAVE_NOT_COMMITTED', $reason));
        }

        if ($changed) {
            // A place field's column gets its key with it: deleting a place looks up the addresses that hold it there.
            // A column left without one is still read, without the key; the next installation adds it.
            try {
                $keys = SchemaChange::connection();

                try {
                    $unkeyed = AddressPlaces::ensureKeys(db: $keys, table: $this->orderUserInfoTableName);
                } finally {
                    $keys->disconnect();
                }
            } catch (Throwable $e) {
                $unkeyed = [$this->orderUserInfoTableName => ErrorText::of($e)];
            }

            foreach ($unkeyed as $column => $reason) {
                Log::add('A place field\'s column ' . $column . ' was left without its key: ' . $reason, Log::WARNING, 'com_alfa');
            }
        }

        return true;
    }

    /**
     * The column change manageUserInfoTable() worked out, and what undoes it, taken: the model holds them no longer.
     *
     * @return array{0: callable|null, 1: callable|null} The change and its undo; nulls when the column stays as it is.
     *
     * @since  3.0.0
     */
    private function takeColumnChange(): array
    {
        $taken = [$this->pendingUserInfoDdl, $this->pendingUserInfoUndo];
        $this->pendingUserInfoDdl = null;
        $this->pendingUserInfoUndo = null;

        return $taken;
    }

    /**
     * A save refused with its sentence: the model's error, which the edit screen prints and the REST API answers with
     * 409 (the shop's data stands in the way); nothing was saved.
     *
     * @param string $code The refusal's stable code.
     * @param string $sentence The refusal, as text.
     *
     * @return bool False.
     *
     * @since  3.0.0
     */
    private function refuseSave(string $code, string $sentence): bool
    {
        $this->setError(RefusedException::ofModel(refusal: new Refusal(code: $code, sentence: $sentence, status: Refusal::CONFLICT)));

        return false;
    }

    /**
     * A save that failed with the column or the commit: the reason goes to the log, the edit screen prints the sentence
     * with it, and the REST API answers the same sentence, the log saying why in its place.
     *
     * @param Throwable $failure What failed.
     * @param callable(string, string): string $says The sentence, for the reason and for what kept the column from
     *                                               being put back.
     * @param Throwable|null $undo What kept the column from being put back.
     *
     * @return bool False.
     *
     * @since  3.0.0
     */
    private function saveFailed(Throwable $failure, callable $says, ?Throwable $undo = null): bool
    {
        $reasons = [ErrorText::of($failure), $undo === null ? '' : ErrorText::of($undo)];
        $log = Text::_('COM_ALFA_LOG_SAYS_WHY');

        Log::add('A checkout field was not saved: ' . implode('; its column was not put back: ', array_filter($reasons)), Log::ERROR, 'com_alfa');
        $this->setError(new FailedException(
            sentence: $says($log, $log),
            previous: $failure,
            markup: htmlspecialchars($says(...$reasons), ENT_QUOTES, 'UTF-8'),
        ));

        return false;
    }

    // SHOWON compile shim removed: ShowonField is now the single
    // producer of the canonical engine JSON (per-glue recursive schema).

    /**
     * Prepare and sanitise the table prior to saving.
     *
     * @param Table $table Table Object
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function prepareTable($table)
    {
        $user = $this->getCurrentUser();

        if ($table->id == 0 && empty($table->created_by)) {
            $table->created_by = $user->id;
        }

        $table->modified = Factory::getDate()->toSql();
        $table->modified_by = $user->id;

        parent::prepareTable($table);
    }

    /**
     * Delete the selected checkout fields, all or nothing: their rows, their visibility and their texts in every
     * language, and their columns in the customers' details (#__alfa_user_info).
     *
     * A column holding a value of a placed order's address is kept, its field deleted, and a notice names it: the
     * orders keep what was typed. A column already missing is not removed again.
     *
     * The rows are deleted in a transaction, and the columns are removed on a connection of their own
     * ({@see SchemaChange::apart()}): MySQL commits a transaction before a schema change on the same connection, so a
     * column removed there committed the rows first, and a removal that then failed left the field deleted and its
     * column behind. Now a removal that fails rolls the rows back, and the refusal says why in plain words: the fields
     * and their columns are as they were. The customers' details are read before the transaction, so that the removal
     * never waits for it. Only the fields Joomla's delete deleted have their columns removed: a field it left out (no
     * permission on it) keeps its column.
     *
     * Called inside a transaction already open, a field whose column would be removed is refused: no rollback of that
     * transaction could put the column back.
     *
     * @param array &$pks The ids of the fields to delete; on return, those deleted (none when refused).
     *
     * @return bool True when the fields were deleted, false when the deletion was refused or failed (the model's error
     *              says why).
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        // Permission first: the system-row and order-data checks below query the fields and
        // report on them, which a user who may not delete must not be shown.
        if (!$this->alfaMayDelete(pks: $pks)) {
            return false;
        }

        $pks = array_map('intval', (array) $pks);

        if (!$this->leavesSystemRowsOut(pks: $pks, delete: true)) {
            return false;
        }

        $db = $this->alfaDriver();
        $names = $this->fieldNamesById(pks: $pks);
        $present = array_values(array_intersect($names, array_keys($db->getTableColumns($this->orderUserInfoTableName))));
        $kept = $this->columnsOfPlacedOrders(columns: $present);
        $outer = TransactionState::isOpen($db);

        if ($outer && array_diff($present, $kept) !== []) {
            return $this->refuseDelete(pks: $pks, sentence: Text::sprintf('COM_ALFA_FORMFIELD_DELETE_IN_TRANSACTION', implode(', ', array_diff($present, $kept))));
        }

        // Every delete veto, Alfa's and Joomla's, before the transaction: no plugin code runs inside it.
        if (!$this->alfaAskBeforeDelete(pks: $pks)) {
            $pks = [];

            return false;
        }

        $removing = [];
        $removed = false;
        $db->transactionStart(true);

        try {
            // The rows, ACL, checked-out state and content events belong to the standard pipeline, its after-events
            // heard once the transaction commits. It leaves out of $pks a field the user may not delete.
            $this->alfaDeleteAsked = true;

            if (!parent::delete($pks)) {
                TransactionState::rollBackLevel(db: $db);
                $pks = [];

                return false;
            }

            $pks = array_values(array_map('intval', (array) $pks));

            if ($pks !== []) {
                // Visibility pivots of the deleted fields.
                foreach (['#__alfa_form_fields_usergroups', '#__alfa_form_fields_users'] as $pivotTable) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName($pivotTable))
                            ->whereIn($db->quoteName('field_id'), $pks),
                    )->execute();
                }

                // MULTILINGUAL: remove the per-language rows for the deleted fields.
                MultilingualHelper::deleteMultilingualData(
                    ids:               $pks,
                    primaryColumnName: 'id_formfield',
                    tableName:         '#__alfa_form_fields',
                );
            }

            $removing = array_values(array_diff(
                array_intersect(array_values(array_intersect_key($names, array_flip($pks))), $present),
                $kept,
            ));

            if ($removing !== []) {
                SchemaChange::apart(
                    statement: 'ALTER TABLE ' . $db->quoteName($this->orderUserInfoTableName) . ' '
                        . implode(', ', array_map(static fn (string $column): string => 'DROP COLUMN ' . $db->quoteName($column), $removing)),
                );
                $removed = true;
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            if (TransactionState::rollBackLevel(db: $db, failure: $e) && $outer) {
                // The caller's transaction ended with ours: its work is gone too, and it hears the failure itself.
                throw $e;
            }

            $says = static fn (string $reason): string => match (true) {
                $removed => Text::sprintf('COM_ALFA_FORMFIELD_DELETE_NOT_COMMITTED', implode(', ', $removing), $reason),
                $removing !== [] => Text::plural('COM_ALFA_FORMFIELD_DELETE_COLUMNS_FAILED', \count($removing), implode(', ', $removing), $reason),
                default => Text::sprintf('COM_ALFA_FORMFIELD_DELETE_FAILED', $reason),
            };
            $busy = MysqlError::number($e) === 1205;
            $reason = $busy ? Text::sprintf('COM_ALFA_FORMFIELD_TABLE_BUSY', SchemaChange::LOCK_WAIT) : ErrorText::of($e);

            // The customers' details were in use: nothing was deleted, and the delete may be asked for again.
            if ($busy && !$removed) {
                return $this->refuseDelete(pks: $pks, sentence: $says($reason));
            }

            Log::add('Checkout fields ' . implode(', ', array_keys($names)) . ' were not deleted: ' . ErrorText::of($e), Log::ERROR, 'com_alfa');
            $pks = [];
            $this->setError(new FailedException(
                sentence: $says(Text::_('COM_ALFA_LOG_SAYS_WHY')),
                previous: $e,
                markup: htmlspecialchars($says($reason), ENT_QUOTES, 'UTF-8'),
            ));

            return false;
        }

        $keptOfDeleted = array_values(array_intersect($kept, array_values(array_intersect_key($names, array_flip($pks)))));

        if ($keptOfDeleted !== []) {
            Factory::getApplication()->enqueueMessage(
                Text::sprintf('COM_ALFA_FORMFIELD_COLUMNS_PRESERVED', implode(', ', $keptOfDeleted)),
                'notice',
            );
        }

        return true;
    }

    /**
     * A delete refused with its sentence: the model's error, which the back office prints and the REST API answers
     * with 409; nothing was deleted.
     *
     * @param array &$pks The ids asked for, emptied.
     * @param string $sentence The refusal, as text.
     *
     * @return bool False.
     *
     * @since  3.0.0
     */
    private function refuseDelete(array &$pks, string $sentence): bool
    {
        $pks = [];
        $this->setError(DeleteRefusedException::of(sentence: $sentence));

        return false;
    }

    /**
     * Publish state changes: a SYSTEM row is always published (the identity
     * capture it carries is not the merchant's to switch off), so it is taken
     * off the list for anything but "publish" and the rest proceeds.
     *
     * @param array &$pks The primary keys to change.
     * @param int $value The new state value.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        // Permission first: the system-row check below queries the fields and reports on them.
        // Refused the way AdminModel::publish() refuses.
        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'edit.state', user: $this->getCurrentUser())) {
            Log::add(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), Log::WARNING, 'jerror');

            return false;
        }

        $pks = array_map('intval', (array) $pks);

        if ((int) $value !== 1 && !$this->leavesSystemRowsOut(pks: $pks)) {
            return false;
        }

        return parent::publish($pks, $value);
    }

    /**
     * Set one section's visibility level for one field.
     *
     * The same authority the editor uses: a system row cannot go below its
     * floor, so the value stored is what the product allows rather than what
     * was asked for, and the caller is told which one that was.
     *
     * @param int $id The field.
     * @param string $section registration | shipping | billing.
     * @param int $level 0 hidden, 1 optional, 2 required.
     *
     * @return int The level actually stored.
     *
     * @throws RefusedException When the section or the field is not one we know, or another user has the field open.
     *
     * @since  2.0.0
     */
    public function setVisibility(int $id, string $section, int $level): int
    {
        if (!\in_array($section, self::VISIBILITY_SECTIONS, true)) {
            throw RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_FORMFIELD_VISIBILITY_INVALID'));
        }

        $level = max(FieldsHelper::LEVEL_HIDDEN, min(FieldsHelper::LEVEL_REQUIRED, $level));

        $table = $this->getTable();

        if ($id <= 0 || !$table->load($id)) {
            throw RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_FORMFIELD_VISIBILITY_INVALID'));
        }

        // Someone else is editing this row; their save would overwrite this.
        if (!empty($table->checked_out) && (int) $table->checked_out !== (int) $this->getCurrentUser()->id) {
            throw RefusedException::conflict(code: 'locked', sentence: Text::_('COM_ALFA_INLINE_LOCKED'));
        }

        if ((int) $table->is_system === 1) {
            $level = max($level, RoleRegistry::floor((string) $table->role, $section));
        }

        $db = $this->getDatabase();
        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__alfa_form_fields'))
                ->set($db->quoteName($section) . ' = ' . $level)
                ->where($db->quoteName('id') . ' = ' . $id),
        )->execute();

        FieldsHelper::clearFieldsCache();
        RoleRegistry::clearCache();
        SetupHelper::invalidateFor($this->alfaEntity);

        return $level;
    }

    /**
     * What the list says of a field whose visibility in one section was set, as the chip's click and the REST API's
     * visibility route answer it. It names the field, since rows of chips look alike and the click that changed one has
     * to say which: by its name in the operator's language (the name lives only in the per-language tables), its
     * machine key when that language has none. The level said is the one stored, which the floor of a system row can
     * have raised.
     *
     * @param int $id The field.
     * @param string $section registration | shipping | billing.
     * @param int $level The level stored ({@see self::setVisibility()}).
     *
     * @since  3.0.0
     */
    public function visibilitySentence(int $id, string $section, int $level): string
    {
        $name = MultilingualHelper::getTranslatedValue(
            id:                $id,
            tableName:         '#__alfa_form_fields',
            primaryColumnName: 'id_formfield',
            field:             'name',
        );

        if ($name === '') {
            $table = $this->getTable();
            $name = $table->load($id) ? (string) $table->field_name : '';
        }

        return Text::sprintf(
            'COM_ALFA_FORMFIELD_VISIBILITY_SET',
            htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            Text::_('COM_ALFA_FORM_LBL_SHOW_' . strtoupper($section === 'shipping' ? 'delivery' : ($section === 'billing' ? 'invoice' : 'registration'))),
            Text::_('COM_ALFA_FORM_FIELD_LEVEL_' . (['HIDDEN', 'OPTIONAL', 'REQUIRED'][$level] ?? 'HIDDEN')),
        );
    }

    /**
     * Take the SYSTEM rows off a list's change, and say so.
     *
     * @param list<int> $pks The ids; those of system rows are removed in place.
     * @param bool $delete Whether the change is a delete.
     *
     * @return bool Whether fields are left to change.
     *
     * @since  3.0.0
     */
    private function leavesSystemRowsOut(array &$pks, bool $delete = false): bool
    {
        if ($pks === []) {
            return false;
        }

        $locked = $this->systemRowsOf(pks: $pks);
        $pks = array_values(array_diff($pks, $locked));

        return $this->alfaKeepsOut(
            left: $pks,
            refusals: $locked === [] ? [] : [Text::_($pks === [] ? 'COM_ALFA_FORMFIELD_SYSTEM_KEPT' : 'COM_ALFA_FORMFIELD_SYSTEM_LOCKED')],
            delete: $delete,
        );
    }

    /**
     * Which of the fields are SYSTEM rows, which are always published and neither trashed nor deleted.
     *
     * @param list<int> $pks The ids, at least one.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    private function systemRowsOf(array $pks): array
    {
        $db = $this->getDatabase();

        return array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_form_fields'))
                ->where($db->quoteName('is_system') . ' = 1')
                ->whereIn($db->quoteName('id'), $pks),
        )->loadColumn() ?: []);
    }

    /**
     * A SYSTEM row is never deleted, and never moved to the trash either.
     *
     * @param int $id The field.
     *
     * @since  3.0.0
     */
    public function keptForGood(int $id): ?DeleteRefusedException
    {
        return $this->systemRowsOf(pks: [$id]) === [] ? null : DeleteRefusedException::of(sentence: Text::_('COM_ALFA_FORMFIELD_SYSTEM_KEPT'));
    }

    /**
     * Where the shop's settings name a checkout field by its name: the customer and administrator e-mails of every
     * status in every language ({field_<name>} in their texts), each as a phrase staff recognise. The status is named
     * as the Order Statuses list shows it to the staff member (his language, else the shop's default language), the
     * e-mail's language as the status form's language tabs show it (its native title), whatever language the text
     * naming the field is in: "the customer e-mail of the status Επιστροφή χρημάτων (English (United Kingdom))".
     *
     * @param string $name The field's name.
     *
     * @return list<string> The places; empty when nothing names it.
     *
     * @since  3.0.0
     */
    private function usesOfName(string $name): array
    {
        $db = $this->getDatabase();
        $uses = [];
        $token = '{field_' . $name . '}';
        $tables = array_map('strtolower', $db->getTableList());

        foreach (LanguageHelper::getLanguages('lang_code') ?: [] as $code => $language) {
            $table = '#__alfa_orders_statuses_' . MultilingualHelper::normaliseTag((string) $code);

            if (!\in_array(strtolower($db->replacePrefix($table)), $tables, true)) {
                continue;
            }

            $rows = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id_orderstatus', 'email_positions_customer', 'email_positions_admin']))
                    ->from($db->quoteName($table)),
            )->loadObjectList() ?: [];
            $languageName = (string) ($language->title_native ?? '') !== '' ? (string) $language->title_native : (string) $code;

            foreach ($rows as $status) {
                foreach (['email_positions_customer' => 'COM_ALFA_FORMFIELD_RENAME_USED_BY_EMAIL_CUSTOMER', 'email_positions_admin' => 'COM_ALFA_FORMFIELD_RENAME_USED_BY_EMAIL_ADMIN'] as $column => $key) {
                    if (str_contains((string) ($status->{$column} ?? ''), $token)) {
                        $statusName = MultilingualHelper::getTranslatedValue(
                            id: (int) $status->id_orderstatus,
                            tableName: '#__alfa_orders_statuses',
                            primaryColumnName: 'id_orderstatus',
                            field: 'name',
                        );
                        $uses[] = Text::sprintf($key, $statusName !== '' ? $statusName : '#' . (int) $status->id_orderstatus, $languageName);
                    }
                }
            }
        }

        return $uses;
    }

    /**
     * The #__alfa_user_info column a field name gives: lowercase letters, digits, underscores and hyphens, every other
     * run of characters one hyphen, no hyphen at either end. Letters of other alphabets are spelled in Latin letters by
     * the site's default language, so the column is the same whoever saves the field. Every name this rule gives,
     * gives itself again, so saving an existing field never renames its column.
     *
     *   vat_number -> vat_number, VAT Number -> vat-number, Αριθμός ΦΠΑ -> arithmos-fpa (a Greek site)
     *
     * @param string $name The name typed, or the title it is made from.
     *
     * @return string The column name; '' when nothing of the name is left.
     *
     * @since  3.0.0
     */
    public static function columnName(string $name): string
    {
        // The site's default language as Alfa Commerce has it, the one definition (a published content language), when
        // the storefront has it installed; English's letters otherwise, as a language without its files writes them.
        $tag = InstalledLanguage::tag(tag: MultilingualHelper::getDefaultLanguageCode(), client: InstalledLanguage::SITE) ?? 'en-GB';
        $language = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage($tag);

        // As Joomla's own alias rule, with the underscore kept: a hyphen joins words, so it is read as a space first.
        $text = StringHelper::strtolower(trim((string) $language->transliterate(str_replace('-', ' ', $name))));
        $text = str_replace("'", '', $text);
        $text = (string) preg_replace('/(\s|[^a-z0-9_\-])+/', '-', $text);

        return trim($text, '-');
    }

    /**
     * The column a field's values are kept in, and its change in the customers' details, worked out for save() to run
     * after the row is written ({@see self::takeColumnChange()}): a new field, or one whose column is missing, gets a
     * column of its column type; a renamed field's column is renamed, keeping its definition; otherwise nothing
     * changes. A name another column has gets the first free number after it.
     *
     * @param array $data The field as save() has it, its column type already checked ({@see self::isAllowedSqlType()}):
     *                    that type is written into the new column's definition.
     *
     * @return string The column the field's values are kept in.
     *
     * @since  1.0.0
     */
    protected function manageUserInfoTable(array $data): string
    {
        $this->pendingUserInfoDdl = null;
        $this->pendingUserInfoUndo = null;
        $type = (string) ($data['formfieldsparams']['sql_type'] ?? 'text');

        $db = $this->getDatabase();
        $origTable = $this->getTable();
        $tableKey = $origTable->getKeyName();

        $isNew = $data['id'] <= 0;

        $newTableColumnName = $data['field_name'];

        // Get all columns from the user info table
        $tableColumns = $db->getTableColumns($this->orderUserInfoTableName, false);

        // Load the original record by its primary key
        $origTableLoaded = $origTable->load($data[$tableKey]);

        // The column the field had, if it still exists
        $previousColumn = $origTableLoaded ? ($tableColumns[$origTable->field_name] ?? null) : null;
        $previousTableColumnName = $previousColumn ? $previousColumn->Field : '';

        // Check if the field name has changed
        $columnNameChanged = !empty($previousColumn) && ((string) $previousTableColumnName != (string) $newTableColumnName);

        // A column another field has: the first free of the name with -2, -3 ... after it (the name's own number, as in
        // field-2026, is never counted on), within a column name's length.
        $freeColumn = static fn (string $name): string => FreeName::after(
            name: $name,
            taken: static fn (string $candidate): bool => \array_key_exists($candidate, $tableColumns),
            limit: self::COLUMN_NAME_MAX,
        );

        if (
            !$isNew &&                  // Existing record
            $columnNameChanged 		    // Field name has changed
        ) {
            $newTableColumnName = $freeColumn($newTableColumnName);
            // DEFERRED: run the rename only after the row save succeeds (see save()).
            $fromColumn = $origTable->field_name;
            // The column keeps what it is: its type, its collation and its comment, read from it as it stands.
            $definition = self::columnDefinition(column: $previousColumn, db: $db);
            // NOT a static closure: the DDL helpers are instance methods and need $this.
            $this->pendingUserInfoDdl = fn () => $this->updateUserInfoField(
                previousFieldName: $fromColumn,
                newFieldName:      $newTableColumnName,
                fieldType:         $definition,
            );
            $this->pendingUserInfoUndo = fn () => $this->updateUserInfoField(
                previousFieldName: $newTableColumnName,
                newFieldName:      $fromColumn,
                fieldType:         $definition,
            );
        } elseif (
            $isNew ||                   // New record to insert
            empty($previousColumn)      // Previous column was deleted or missing
        ) {
            $newTableColumnName = $freeColumn($newTableColumnName);

            // DEFERRED: create the column only after the row save succeeds (see save()).
            // NOT a static closure: the DDL helpers are instance methods and need $this.
            $this->pendingUserInfoDdl = fn () => $this->insertNewUserInfoField(
                fieldName: $newTableColumnName,
                fieldType: $type,
            );
            $this->pendingUserInfoUndo = fn () => $this->dropUserInfoField(fieldName: $newTableColumnName);
        }

        // Return the final column name (may have been incremented if renamed)
        return $newTableColumnName;
    }

    /**
     * Add a field's column to the customers' details, on a connection of its own ({@see SchemaChange::apart()}): it
     * takes NULL, so a form that leaves the field out (unpublished, hidden) still saves.
     *
     * @param string $fieldName The column.
     * @param string $fieldType Its type, an allowed sql_type.
     *
     * @return void
     *
     * @throws RuntimeException The database's failure; nothing is made.
     *
     * @since  1.0.0
     */
    protected function insertNewUserInfoField($fieldName, $fieldType)
    {
        $db = $this->getDatabase();

        SchemaChange::apart(
            statement: 'ALTER TABLE ' . $db->quoteName($this->orderUserInfoTableName) . ' ADD ' . $db->quoteName($fieldName) . ' ' . $fieldType . ' NULL',
        );
    }

    /**
     * Rename a field's column in the customers' details, keeping its definition and its values, on a connection of its
     * own ({@see SchemaChange::apart()}).
     *
     * @param string $previousFieldName The column's name now.
     * @param string $newFieldName Its new name.
     * @param string $fieldType Its whole definition, as {@see self::columnDefinition()} reads it from the column.
     *
     * @return void
     *
     * @throws RuntimeException The database's failure; nothing is renamed.
     *
     * @since  1.0.0
     */
    protected function updateUserInfoField($previousFieldName, $newFieldName, $fieldType)
    {
        $db = $this->getDatabase();

        SchemaChange::apart(
            statement: 'ALTER TABLE ' . $db->quoteName($this->orderUserInfoTableName) . ' CHANGE '
                . $db->quoteName($previousFieldName) . ' ' . $db->quoteName($newFieldName) . ' ' . $fieldType,
        );
    }

    /**
     * A column's definition as it stands, for a CHANGE that renames it: its type, its collation and its comment, as
     * the table reports them (SHOW FULL COLUMNS), and NULL, which every checkout field's column takes, so a form that
     * leaves the field out still saves.
     *
     * @param object $column The column, as getTableColumns() reads it in full (Type, Collation, Comment).
     * @param \Joomla\Database\DatabaseInterface $db The connection, to quote the comment.
     *
     * @return string The definition, after the column's name.
     *
     * @since  3.0.0
     */
    private static function columnDefinition(object $column, \Joomla\Database\DatabaseInterface $db): string
    {
        $definition = (string) $column->Type;
        $collation = (string) ($column->Collation ?? '');

        if ($collation !== '' && preg_match('/^[A-Za-z0-9_]+$/', $collation) === 1) {
            $definition .= ' COLLATE ' . $collation;
        }

        $definition .= ' NULL';
        $comment = (string) ($column->Comment ?? '');

        return $comment !== '' ? $definition . ' COMMENT ' . $db->quote($comment) : $definition;
    }

    /**
     * Remove a column a save made, when the save could not be committed: it is new, so it holds nothing.
     *
     * @param string $fieldName The column.
     *
     *
     * @throws RuntimeException The database's failure; the column stays.
     *
     * @since  3.0.0
     */
    private function dropUserInfoField(string $fieldName): void
    {
        $db = $this->getDatabase();

        SchemaChange::apart(statement: 'ALTER TABLE ' . $db->quoteName($this->orderUserInfoTableName) . ' DROP COLUMN ' . $db->quoteName($fieldName));
    }

    /**
     *  Checks if a table contains a column with the given name.
     *  Returns the column's data if it does, NULL if not.
     *
     * @param $tableName string the name of the table to get the column from.
     * @param $field string the name of the column to return.
     *
     * @return object|null
     *
     * @since  1.0.0
     */
    protected function getTableField($tableName, $field)
    {
        $db = $this->getDatabase();
        $columns = $db->getTableColumns($tableName, false);

        return !empty($columns[$field]) ? $columns[$field] : null;
    }

    /**
     * The fields' names, which are their columns in the customers' details.
     *
     * @param list<int> $pks The fields.
     *
     * @return array<int, string> Field id => its name, for the fields found.
     *
     * @since  3.0.0
     */
    private function fieldNamesById(array $pks): array
    {
        $db = $this->getDatabase();

        return array_map('strval', KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName(['id', 'field_name']))
                ->from($db->quoteName('#__alfa_form_fields'))
                ->whereIn($db->quoteName('id'), $pks),
            key: 'id',
            column: 'field_name',
        ));
    }

    /**
     * FORENSIC GUARD: the columns holding a value of a placed order's address. They are part of the orders' record:
     * their field may go, the column stays (dormant, recoverable); only the others are removed. Orders name their
     * addresses by their row in the customers' details, so a column is kept when any row an order names holds a value
     * in it.
     *
     * @param list<string> $columns Columns of the customers' details.
     *
     * @return list<string> Those of them to keep.
     *
     * @since  3.0.0
     */
    private function columnsOfPlacedOrders(array $columns): array
    {
        $db = $this->getDatabase();
        $kept = [];

        foreach ($columns as $column) {
            $inOrders = (int) $db->setQuery(
                'SELECT COUNT(*) FROM ' . $db->quoteName($this->orderUserInfoTableName) . ' AS ui'
                . ' WHERE TRIM(COALESCE(ui.' . $db->quoteName($column) . ", '')) != ''"
                . ' AND EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_orders') . ' AS o'
                . ' WHERE o.' . $db->quoteName('id_address_delivery') . ' = ui.' . $db->quoteName('id')
                . ' OR o.' . $db->quoteName('id_address_invoice') . ' = ui.' . $db->quoteName('id') . ')',
            )->loadResult();

            if ($inOrders > 0) {
                $kept[] = $column;
            }
        }

        return $kept;
    }

    // Gets the IDs and names of all available form fields.
    public function getAllFields()
    {
        $db = self::getDatabase();
        $query = $db->getQuery(true);

        $query
            ->select($db->quoteName('a.field_name'))
            ->from($db->quoteName('#__alfa_form_fields', 'a'))
            ->where($db->quoteName('a.state') . ' = 1');  // Published fields.

        // The name is translatable: it lives ONLY in the per-language tables.
        MultilingualHelper::addMultilingualJoinToQuery(
            query:             $query,
            mainAlias:         'a',
            mainPrimaryColumn: 'id',
            langTableBase:     '#__alfa_form_fields',
            langPrimaryColumn: 'id_formfield',
            fields:            ['name'],
        );

        $db->setQuery($query);
        return $db->loadObjectList();
    }
}

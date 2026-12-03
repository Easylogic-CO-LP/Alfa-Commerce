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
use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;

/**
 * Admin model for a single order-status row.
 *
 * Holds the form, the multilingual sync (via MultilingualHelper) and
 * the role-flag invariants on `#__alfa_orders_statuses`:
 *
 *   - is_initial   - singleton: exactly one holder, kept that way by
 *                    the post-save enforcer.
 *   - is_cancelled - multi-row family (Returned, Refunded, Cancelled).
 *   - is_completed - multi-row family (Delivered, Picked up, Paid).
 *   - is_customer_cancel - singleton, optional: the status a customer's
 *                    cancel moves an order to, on a row of the cancelled
 *                    family only; no holder means customers cannot cancel.
 *
 * Guards read state through OrderStatusHelper::getAll() (request-cached),
 * so checks add one DB roundtrip per request, not per call.
 *
 *   canSaveStatus()      -> Save would not (a) put two roles on one row,
 *                           (b) give the customer cancel role to a row
 *                           outside the cancelled family or (c) drop the
 *                           last published holder of a role.
 *   removableStatuses()  -> Bulk delete / unpublish: returns the subset
 *                           of submitted PKs that's safe to remove
 *                           (admin sees a warning per skipped row, the
 *                           rest still process).
 *   clearSingletonStatusOnOtherRows() -> post-save side effect that
 *                           keeps is_initial and is_customer_cancel at one
 *                           holder at most.
 *
 * @since  1.0.0
 */
class OrderstatusModel extends AlfaAdminModel
{
    /**
     * The records carry an edit lock: their form takes it and the list's Check-in releases it.
     *
     * @var bool
     * @since  2.3.0
     */
    protected $checks_out = true;

    /**
     * @var string The entity a plugin targets with $context->targets('orderstatus').
     * @since  2.0.0
     */
    protected string $alfaEntity = 'orderstatus';

    /**
     * The states its list's Change status sets: Publish, Unpublish, Archive and Trash.
     *
     * @var list<int>
     * @since  2.3.0
     */
    protected array $listStates = [1, 0, 2, -2];

    /*
     * CONTRACT COVERAGE NOTES:
     * - save(): the role-invariant guard (canSaveStatus) returns before parent::save(),
     *   so the onAlfaAdminValidate/BeforeSave/AfterSave bracket fires only for saves
     *   that pass the guard: a vetoed save never touches the DB, nothing to observe.
     * - delete(): the last-role-holder and in-use guards return before parent::delete(),
     *   so the contract's delete bracket fires only when rows actually reach the table.
     * - publish() is not a contract seam; its guard stays as-is.
     */

    /**
     * Content-history alias used by Joomla's UCM layer.
     *
     * @var string
     */
    public $typeAlias = 'com_alfa.orderstatus';

    /**
     * @var object|null The record the edit form binds when no kept post fills it.
     * @since  2.3.0
     */
    protected $item = null;

    /**
     * Form id: matches `forms/orderstatus.xml`.
     *
     * @var string
     */
    protected $formName = 'orderstatus';

    /**
     * Role flags. A row may hold at most ONE of these (within-row
     * exclusion); each one is mandatory >=1 published holder once
     * first nominated.
     *
     * @var string[]
     */
    private const EXCLUSIVE_FLAGS = ['is_initial', 'is_cancelled', 'is_completed'];

    /**
     * Role flags at most one row holds. clearSingletonStatusOnOtherRows()
     * clears each on the other rows when this row claims it, so setting
     * one on a status takes it from the status that had it.
     *
     * @var string[]
     */
    private const SINGLETON_FLAGS = ['is_initial', 'is_customer_cancel'];

    /**
     * Role flag -> language key for the human-readable role name,
     * sprintf'd into warning messages so admins see "Cancellation"
     * rather than "is_cancelled".
     *
     * @var array<string, string>
     */
    private const ROLE_LANG_KEYS = [
        'is_initial' => 'COM_ALFA_ORDERSTATUS_ROLE_INITIAL',
        'is_cancelled' => 'COM_ALFA_ORDERSTATUS_ROLE_CANCELLED',
        'is_completed' => 'COM_ALFA_ORDERSTATUS_ROLE_COMPLETED',
    ];

    /**
     * Load the orderstatus edit form.
     *
     * @param array $data Pre-populated form data, or empty array.
     * @param bool $loadData Hydrate from the bound item / user-state.
     *
     * @return Form|false The bound form on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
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

        return $form;
    }

    /**
     * Hydrate the form with session-stashed input or the loaded item row.
     *
     * @return array|object Data the form will bind to.
     *
     * @since  1.0.0
     */
    protected function loadFormData()
    {
        // A post kept for another record never fills this one (KeptPost).
        $data = KeptPost::forRecord(
            stateKey: 'com_alfa.edit.orderstatus.data',
            recordId: (int) $this->getState($this->getName() . '.id'),
        );

        if (empty($data)) {
            if ($this->item === null) {
                $this->item = $this->getItem();
            }

            $data = $this->item;
        }

        return $data;
    }

    /**
     * Load the row and hydrate `admin_recipient_ids` from the
     * `#__alfa_orderstatus_recipients` join table so the multi-select
     * field renders its current selection.
     *
     * @param int|null $pk Row PK or null to use the state.
     *
     * @return object|false Row on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        $item = parent::getItem($pk);

        if ($item && !empty($item->id)) {
            $item->admin_recipient_ids = $this->loadAdminRecipientIds(statusId: (int) $item->id);
        }

        return $item;
    }

    /**
     * Pull the form-submitted admin recipient ids into a clean int list.
     *
     * The recipients picker (a multi-select) can submit the value as an
     * array, a single scalar, or empty. Normalises to int[] dropping zero /
     * negative.
     *
     * @param array $data Submitted form payload.
     *
     * @return int[] Sanitised user ids.
     *
     * @since  1.0.0
     */
    private static function extractAdminRecipientIds(array $data): array
    {
        $raw = $data['admin_recipient_ids'] ?? [];

        if (!is_array($raw)) {
            $raw = $raw === '' ? [] : (array) $raw;
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $raw),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * Read the admin recipient user ids for a status from the join table.
     *
     * @param int $statusId Status PK.
     *
     * @return int[] User ids in stored order.
     *
     * @since  1.0.0
     */
    private function loadAdminRecipientIds(int $statusId): array
    {
        if ($statusId <= 0) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('id_user'))
            ->from($db->quoteName('#__alfa_orderstatus_recipients'))
            ->where($db->quoteName('id_orderstatus') . ' = ' . (int) $statusId);

        $db->setQuery(query: $query);

        return array_map('intval', $db->loadColumn() ?: []);
    }

    /**
     * Replace the admin recipient set for a status with $userIds.
     *
     * Delete-then-insert pattern: simpler than diffing for a small
     * recipient list. PRIMARY KEY (id_orderstatus, id_user) prevents
     * duplicates if $userIds itself contains repeats (extractAdminRecipientIds
     * already de-duplicates, this is just belt-and-suspenders).
     *
     * @param int $statusId Status PK.
     * @param int[] $userIds Sanitised user ids to write.
     *
     *
     * @since  1.0.0
     */
    private function saveAdminRecipients(int $statusId, array $userIds): void
    {
        if ($statusId <= 0) {
            return;
        }

        $db = $this->getDatabase();

        $delete = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_orderstatus_recipients'))
            ->where($db->quoteName('id_orderstatus') . ' = ' . (int) $statusId);

        $db->setQuery(query: $delete);
        $db->execute();

        if (empty($userIds)) {
            return;
        }

        $columns = [$db->quoteName('id_orderstatus'), $db->quoteName('id_user')];
        $values = [];

        foreach ($userIds as $userId) {
            $values[] = (int) $statusId . ', ' . (int) $userId;
        }

        $insert = $db->getQuery(true)
            ->insert($db->quoteName('#__alfa_orderstatus_recipients'))
            ->columns($columns)
            ->values($values);

        $db->setQuery(query: $insert);
        $db->execute();
    }

    /**
     * Bundle the EmailPositionsField's per-position POST keys into one
     * JSON value per language under the key MultilingualHelper expects.
     *
     * The EmailPositionsField in `forms/orderstatus.xml` submits one
     * key per language x position:
     *   jform[email_positions_customer_en_gb_subject]
     *   jform[email_positions_customer_en_gb_header]
     *   jform[email_positions_customer_en_gb_body]
     *   ...
     *
     * MultilingualHelper::saveMultilingualData() recognises per-language
     * keys by the `_<langCode>` suffix (str_ends_with), so we collect
     * the per-position values into a single JSON payload and write it
     * back to `$data` under `<field>_<langCode>`. The helper then
     * persists the JSON string to the per-language column.
     *
     * Per-position keys are removed from `$data` after assembly so
     * downstream code doesn't see two parallel representations of the
     * same data.
     *
     * @param array $data Form payload (modified by reference).
     *
     *
     * @since  1.0.0
     */
    private static function bundleEmailPositionsIntoLanguageKeys(array &$data): void
    {
        $fields = ['email_positions_customer', 'email_positions_admin'];
        $languages = LanguageHelper::getLanguages('lang_code') ?: [];

        foreach ($fields as $field) {
            // Section show/hide flags are NOT per language: they post once as
            // <field>_showstruct_<slug>. Harvest them up front and fan the
            // result into every language's JSON as _show_<slug>, so the flag
            // is present whichever language the email later renders in. (The
            // per-language harvest below can't match these: its prefix carries
            // a real language suffix, never "showstruct".)
            $showFlags = [];
            $showPrefix = $field . '_showstruct_';

            foreach (array_keys($data) as $key) {
                if (!str_starts_with($key, $showPrefix)) {
                    continue;
                }

                $slug = substr($key, strlen($showPrefix));

                if ($slug !== '') {
                    $showFlags['_show_' . $slug] = ((int) $data[$key]) === 1 ? '1' : '0';
                }

                unset($data[$key]);
            }

            foreach ($languages as $langCode => $language) {
                $suffix = strtolower(str_replace('-', '_', (string) $langCode));
                $prefix = $field . '_' . $suffix . '_';
                $perLanguage = [];
                $sawAny = false;

                // Harvest every posted key under this field+language prefix
                // rather than a fixed position list. The remainder after the
                // prefix is the position name; works for any layout's
                // positions AND for stale slots EmailPositionsField re-rendered
                // for migration. (Snapshot the keys first: we unset as we go.)
                foreach (array_keys($data) as $key) {
                    if (!str_starts_with($key, $prefix)) {
                        continue;
                    }

                    $position = substr($key, strlen($prefix));

                    if ($position === '') {
                        continue;
                    }

                    $perLanguage[$position] = (string) $data[$key];
                    $sawAny = true;
                    unset($data[$key]);
                }

                // Merge the (non-per-language) section flags into this
                // language's payload so render-time visibility resolves
                // regardless of the email's language.
                if (!empty($showFlags)) {
                    $perLanguage += $showFlags;
                    $sawAny = true;
                }

                if (!$sawAny) {
                    continue;
                }

                $data[$field . '_' . $suffix] = json_encode($perLanguage, JSON_UNESCAPED_UNICODE);
            }
        }
    }

    /**
     * Save a status row.
     *
     * Guards run before `parent::save()` so a rejected row never
     * touches the DB. On success: sync the per-language tables, enforce
     * the singletons, invalidate the helper cache.
     *
     * @param array $data Submitted form payload.
     *
     * @return bool True on success, false when a guard or the parent
     *              rejects.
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

        $pk = (int) ($data['id'] ?? $this->getState($this->getName() . '.id'));
        $isNew = $pk <= 0;
        $prev = !$isNew ? $this->getItem($pk) : null;

        // The admin recipients live in the `#__alfa_orderstatus_recipients`
        // join table, not on the status row. Strip the field from $data
        // so parent::save() doesn't try to bind it to a non-existent
        // column, then sync the join table after the row is persisted.
        $adminRecipientIds = self::extractAdminRecipientIds(data: $data);
        unset($data['admin_recipient_ids']);

        // Auto-issuance rule rows (subform) -> one JSON column. Normalised
        // whenever the save carries the rules (a REST create or update with or
        // without the delivery-note setting) and on every full form save
        // (the delivery-note radio always posts), so removing the last row
        // clears the stored rules too.
        if (\array_key_exists('issues_doc_rules', $data) || \array_key_exists('issues_delivery_note', $data)) {
            $rules = $data['issues_doc_rules'] ?? [];

            if (!\is_array($rules)) {
                $rules = json_decode((string) $rules, true) ?: [];
            }

            $data['issues_doc_rules'] = json_encode(array_values($rules), JSON_UNESCAPED_UNICODE);
        }

        if (!$this->canSaveStatus(data: $data, prev: $prev)) {
            return false;
        }

        if (!parent::save($data)) {
            return false;
        }

        $currentId = $isNew ? (int) $this->getState($this->getName() . '.id') : $pk;

        // EmailPositionsField submits one flat key per
        // language x position (`<field>_<langCode>_<position>`). Bundle
        // them into one JSON value per language under the `<field>_<langCode>`
        // key MultilingualHelper expects, so the saveMultilingualData
        // call below writes the JSON to the per-language column.
        self::bundleEmailPositionsIntoLanguageKeys($data);

        MultilingualHelper::saveMultilingualData(
            currentId:         $currentId,
            primaryColumnName: 'id_orderstatus',
            tableName:         '#__alfa_orders_statuses',
            data:              $data,
            aliasFields:       [],
        );

        $this->clearSingletonStatusOnOtherRows(currentId: $currentId, data: $data);
        $this->saveAdminRecipients(statusId: $currentId, userIds: $adminRecipientIds);
        OrderStatusHelper::clearCache();

        return true;
    }

    /**
     * Change the published state of one or more rows.
     *
     * Re-publishing (state = 1) always passes: it adds a published
     * holder. Any other target state goes through canRemoveStatuses()
     * with requireState = 1 so a transition that would leave a role
     * without a published holder is refused.
     *
     * @param array $pks Row primary keys (by reference, Joomla).
     * @param int $value 1 published, 0 unpublished, 2 archived,
     *                   -2 trashed.
     *
     * @return bool True on success, false when the guard or the
     *              parent rejects.
     *
     * @since  1.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        // Permission first: the role guard below names the statuses it keeps, which a user who
        // may not change state must not be shown. Refused the way AdminModel::publish() refuses.
        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'edit.state', user: $this->getCurrentUser())) {
            Log::add(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), Log::WARNING, 'jerror');
            $pks = [];

            return false;
        }

        if ((int) $value !== 1) {
            $refusals = [];
            $pks = $this->removableStatuses(
                pks:          $pks,
                messageKey:   'COM_ALFA_ORDERSTATUS_PUBLISH_LAST_ROLE_HOLDER',
                requireState: 1,
                refusals:     $refusals,
            );

            foreach ($refusals as $refusal) {
                Factory::getApplication()->enqueueMessage($refusal, 'warning');
            }

            if (empty($pks)) {
                return false;
            }
        }

        $result = parent::publish($pks, $value);

        if ($result) {
            OrderStatusHelper::clearCache();
        }

        return $result;
    }

    /**
     * Delete one or more rows.
     *
     * Blocks deletions that would orphan any role (>=1 holder must
     * survive, regardless of state: a deleted row is gone) before
     * delegating, then drops the matching per-language rows so the
     * language tables don't keep orphans.
     *
     * @param array $pks Row primary keys (by reference, Joomla).
     *
     * @return bool True on success, false when the guard or the
     *              parent rejects.
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        // Permission first: the role and in-use guards below read the statuses and their order
        // counts and name them in their messages, which a user who may not delete must not see.
        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'delete', user: $this->getCurrentUser())) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            $pks = [];

            return false;
        }

        // ApiController::delete() hands the model a SCALAR id; only
        // parent::delete() normalises, and everything below runs before it.
        $pks = (array) $pks;

        $refusals = [];
        $pks = $this->removableStatuses(
            pks:        $pks,
            messageKey: 'COM_ALFA_ORDERSTATUS_DELETE_LAST_ROLE_HOLDER',
            refusals:   $refusals,
        );

        if (empty($pks)) {
            // Every status asked for is the last holder of a role. A model error, not a queued message: the
            // back office prints it, and the REST delete answers 409 with the sentence instead of 204 for a
            // row that is still there.
            if ($refusals !== []) {
                $this->setError(new DeleteRefusedException(implode(' ', $refusals)));
            }

            return false;
        }

        // Some of them were kept for their role: the others go, and each kept one is named.
        foreach ($refusals as $refusal) {
            Factory::getApplication()->enqueueMessage($refusal, 'warning');
        }

        // IN-USE GUARD: a status referenced by orders is part of their
        // record; reassign those orders first, then delete.
        $db = $this->getDatabase();

        foreach ($pks as $pk) {
            $used = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__alfa_orders'))
                    ->where($db->quoteName('id_order_status') . ' = ' . (int) $pk),
            )->loadResult();

            if ($used > 0) {
                // A model error, not a queued message: the REST delete answers it with 409 and the sentence
                // instead of 204 for a status that is still there.
                $this->setError(new DeleteRefusedException(Text::sprintf('COM_ALFA_ORDERSTATUS_DELETE_IN_USE', (int) $pk, $used)));

                return false;
            }
        }

        $result = parent::delete($pks);

        if ($result && !empty($pks)) {
            MultilingualHelper::deleteMultilingualData(
                ids:               $pks,
                primaryColumnName: 'id_orderstatus',
                tableName:         '#__alfa_orders_statuses',
            );

            $this->dropAdminRecipientsFor(statusIds: $pks);
            OrderStatusHelper::clearCache();
        }

        return $result;
    }

    /**
     * Drop every `#__alfa_orderstatus_recipients` row pointing at any of
     * the deleted status ids.
     *
     * No FK to `#__alfa_orders_statuses` (MyISAM); Joomla won't cascade
     * the rows away for us. Called by delete() once the parent removal
     * succeeded.
     *
     * @param array $statusIds Status PKs that were deleted.
     *
     *
     * @since  1.0.0
     */
    private function dropAdminRecipientsFor(array $statusIds): void
    {
        $ids = array_values(array_filter(
            array_map('intval', $statusIds),
            static fn (int $id): bool => $id > 0,
        ));

        if (empty($ids)) {
            return;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->delete($db->quoteName('#__alfa_orderstatus_recipients'))
            ->whereIn($db->quoteName('id_orderstatus'), $ids);

        $db->setQuery(query: $query);
        $db->execute();
    }

    /**
     * Stamp modified / modified_by before the row is persisted.
     *
     * @param \Joomla\CMS\Table\Table $table Bound table instance.
     *
     * @return void
     *
     * @since  1.0.0
     */
    protected function prepareTable($table)
    {
        $table->modified = Factory::getDate()->toSql();
        $table->modified_by = $this->getCurrentUser()->id;

        parent::prepareTable($table);
    }

    //  Invariant guards: read state via OrderStatusHelper::getAll().

    /**
     * Can this save go through? Combines the three save-time invariants:
     *
     *   1. At most one of Initial, Cancellation and Completed per row
     *      (within-row exclusion).
     *   2. The customer cancel role only on a row of the cancelled
     *      family, as the row will be saved: a new row and an existing
     *      one alike.
     *   3. The save doesn't drop the last published holder of a role
     *      - checked only when $prev is set (existing rows). Catches
     *      both un-ticking the flag and unpublishing the row via the
     *      Status dropdown.
     *
     * @param array $data Submitted form payload.
     * @param object|null $prev Row state before save, or null on insert.
     *
     * @return bool True when the save is legal; false (with a queued
     *              warning) when an invariant would be violated.
     *
     * @since  1.0.0
     */
    protected function canSaveStatus(array $data, ?object $prev): bool
    {
        // Rule 1: within-row exclusion.
        $rolesSet = array_filter(
            self::EXCLUSIVE_FLAGS,
            static fn (string $flag): bool => (int) ($data[$flag] ?? 0) === 1,
        );

        if (count($rolesSet) > 1) {
            Factory::getApplication()->enqueueMessage(
                Text::sprintf(
                    'COM_ALFA_ORDERSTATUS_SAVE_MULTIPLE_ROLES',
                    implode(', ', $rolesSet),
                ),
                'warning',
            );

            return false;
        }

        // Rule 2: the customer cancel role belongs to a cancellation status only. A flag the save leaves out keeps
        // its stored value.
        $customerCancel = (int) ($data['is_customer_cancel'] ?? $prev->is_customer_cancel ?? 0) === 1;
        $cancelled = (int) ($data['is_cancelled'] ?? $prev->is_cancelled ?? 0) === 1;

        if ($customerCancel && !$cancelled) {
            Factory::getApplication()->enqueueMessage(
                Text::_('COM_ALFA_ORDERSTATUS_SAVE_CUSTOMER_CANCEL_NEEDS_CANCELLED'),
                'warning',
            );

            return false;
        }

        // Rule 3: only existing rows can orphan a role.
        if ($prev === null) {
            return true;
        }

        $id = (int) ($prev->id ?? 0);

        if ($id <= 0) {
            return true;
        }

        $wasPublished = (int) ($prev->state ?? 0) === 1;
        $willBePublished = (int) ($data['state'] ?? $prev->state ?? 0) === 1;

        foreach (self::EXCLUSIVE_FLAGS as $flag) {
            $wasHolder = (int) ($prev->{$flag} ?? 0) === 1;
            $willHold = (int) ($data[$flag] ?? $prev->{$flag} ?? 0) === 1;

            // Was this row a published holder, and will it stop being one?
            if (!($wasPublished && $wasHolder)) {
                continue;
            }
            if ($willBePublished && $willHold) {
                continue;
            }

            if ($this->hasAnotherPublishedHolder(flag: $flag, excludeId: $id)) {
                continue;
            }

            $messageKey = $willHold
                ? 'COM_ALFA_ORDERSTATUS_SAVE_LAST_PUBLISHED_HOLDER'
                : 'COM_ALFA_ORDERSTATUS_SAVE_LAST_ROLE_HOLDER';

            Factory::getApplication()->enqueueMessage(
                Text::sprintf($messageKey, Text::_(self::ROLE_LANG_KEYS[$flag])),
                'warning',
            );

            return false;
        }

        return true;
    }

    /**
     * Return the subset of $pks that can be removed without orphaning
     * any role.
     *
     * Shared by delete() and publish(): both remove rows from the
     * "active" set, the only difference is what "active" means:
     *
     *   - delete:  exists at all          -> $requireState = null
     *   - publish: state = 1 (published)  -> $requireState = 1
     *
     * Walks $pks in admin-selection order with a running holder count
     * per flag. If removing a row would drop a role's count to zero,
     * the row is excluded from the returned set and the sentence naming
     * which role saved it is added to $refusals; the caller says it (a
     * warning when other rows go ahead, the delete's refusal when none
     * does). The remaining rows get passed on to `parent::delete()` /
     * `parent::publish()`.
     *
     * @param array $pks Row PKs submitted by the toolbar
     *                   or controller.
     * @param string $messageKey Language key for the per-skip
     *                           warning (sprintf'd with the role
     *                           name).
     * @param int|null $requireState When set, only rows in that state
     *                               count as holders.
     * @param string[] $refusals Filled with one sentence per row kept
     *                           for its role (by reference).
     *
     * @return int[] PKs safe to remove, in admin-selection order.
     *               Empty when every submitted PK would orphan a role.
     *
     * @since  1.0.0
     */
    protected function removableStatuses(array $pks, string $messageKey, ?int $requireState = null, array &$refusals = []): array
    {
        $candidates = array_values(array_filter(
            array_map('intval', $pks),
            static fn (int $id): bool => $id > 0,
        ));

        if (empty($candidates)) {
            return [];
        }

        // Snapshot of remaining holders per flag (filtered by state).
        // Decremented each time we approve a removal so later
        // candidates see the post-removal count.
        $remainingHolders = [];

        foreach (self::EXCLUSIVE_FLAGS as $flag) {
            $remainingHolders[$flag] = 0;

            foreach (OrderStatusHelper::getAll() as $row) {
                if ((int) ($row->{$flag} ?? 0) !== 1) {
                    continue;
                }
                if ($requireState !== null && (int) ($row->state ?? 0) !== $requireState) {
                    continue;
                }
                $remainingHolders[$flag]++;
            }
        }

        $approved = [];

        foreach ($candidates as $pk) {
            $row = OrderStatusHelper::getById($pk);

            if ($row === null) {
                // Phantom PK: let the parent decide how to react.
                $approved[] = $pk;
                continue;
            }

            $orphanFlag = null;

            foreach (self::EXCLUSIVE_FLAGS as $flag) {
                if ((int) ($row->{$flag} ?? 0) !== 1) {
                    continue;
                }
                if ($requireState !== null && (int) ($row->state ?? 0) !== $requireState) {
                    continue;
                }

                if ($remainingHolders[$flag] - 1 <= 0) {
                    $orphanFlag = $flag;
                    break;
                }
            }

            if ($orphanFlag !== null) {
                $refusals[] = Text::sprintf($messageKey, Text::_(self::ROLE_LANG_KEYS[$orphanFlag]));
                continue;
            }

            // Approve: decrement the running counts for every flag
            // this row contributed to.
            foreach (self::EXCLUSIVE_FLAGS as $flag) {
                if ((int) ($row->{$flag} ?? 0) !== 1) {
                    continue;
                }
                if ($requireState !== null && (int) ($row->state ?? 0) !== $requireState) {
                    continue;
                }
                $remainingHolders[$flag]--;
            }

            $approved[] = $pk;
        }

        return $approved;
    }

    /**
     * Clear singleton role flags on every status OTHER than $currentId.
     *
     * Called after `parent::save()` whenever the saved row claims a
     * singleton flag, so no two rows hold it. Multi-row flags are
     * skipped: multiple statuses may carry them.
     *
     * @param int $currentId PK of the status just saved.
     * @param array $data Submitted form payload.
     *
     *
     * @since  1.0.0
     */
    protected function clearSingletonStatusOnOtherRows(int $currentId, array $data): void
    {
        if ($currentId <= 0) {
            return;
        }

        $db = $this->getDatabase();

        foreach (self::SINGLETON_FLAGS as $flag) {
            if ((int) ($data[$flag] ?? 0) !== 1) {
                continue;
            }

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__alfa_orders_statuses'))
                ->set($db->quoteName($flag) . ' = 0')
                ->where($db->quoteName('id') . ' <> ' . (int) $currentId)
                ->where($db->quoteName($flag) . ' = 1');

            $db->setQuery(query: $query);
            $db->execute();
        }
    }

    /**
     * Does any row OTHER than $excludeId carry $flag = 1 AND state = 1?
     *
     * Helper for canSaveStatus's "is this the last published holder?"
     * check. Reads the cached row set, returns early on first hit.
     *
     * @param string $flag Role column name.
     * @param int $excludeId The PK to skip (the row being saved).
     *
     * @return bool True when a sibling published holder exists.
     *
     * @since  1.0.0
     */
    protected function hasAnotherPublishedHolder(string $flag, int $excludeId): bool
    {
        foreach (OrderStatusHelper::getAll() as $row) {
            if ((int) $row->id === $excludeId) {
                continue;
            }
            if ((int) ($row->{$flag} ?? 0) !== 1) {
                continue;
            }
            if ((int) ($row->state ?? 0) !== 1) {
                continue;
            }

            return true;
        }

        return false;
    }
}

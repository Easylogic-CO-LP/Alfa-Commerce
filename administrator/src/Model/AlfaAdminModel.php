<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Card\CardRegistry;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminAfterDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminAfterSaveEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminBeforeDeleteEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminBeforeSaveEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminFormEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminPrepareDataEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AdminValidateEvent;
use Alfa\Component\Alfa\Administrator\Event\Admin\AlfaAdminAware;
use Alfa\Component\Alfa\Administrator\Event\Admin\AlfaAdminContext;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Helper\StoredValues;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\BatchRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueRevision;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\FailedException;
use Alfa\Component\Alfa\Administrator\Service\ListUnlock;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncOutcome;
use Alfa\Component\Alfa\Administrator\Service\RecordChange;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Exception;
use Joomla\CMS\Event\Model\AfterDeleteEvent;
use Joomla\CMS\Event\Model\AfterSaveEvent;
use Joomla\CMS\Event\Model\BeforeDeleteEvent;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\Database\DatabaseDriver;
use LogicException;
use ReflectionClass;
use Throwable;

/**
 * The edit half of com_alfa's admin extension contract: an entity's record model gains the form,
 * data, validate, save and delete hooks by changing ONE word (the class it extends) and
 * declaring its entity name.
 *
 *     final class CurrencyModel extends AlfaAdminModel
 *     {
 *         protected string $alfaEntity = 'currency';
 *         // ...everything else unchanged...
 *     }
 *
 * WHY THESE SEAMS. All 21 com_alfa record models override getForm() and loadFormData(), so
 * wrapping either would put the hook where a subclass has already replaced it. preprocessForm(),
 * loadForm() and validate() are overridden by NONE of them, which is what lets an entity gain the
 * form, data and veto hooks without a line moving inside it. save() and delete() are different:
 * most models do override them, but they all reach their parent, so the wrapper still runs; see
 * WHERE SAVE AND DELETE FIRE below for exactly where that leaves the events.
 *
 *   preprocessForm()  -> onAlfaAdminForm         the funnel every loadForm() passes through, before
 *                       onAlfaAdminPrepareData  the record data is bound: schema first, then the
 *                                               values that fill it.
 *   validate()        -> onAlfaAdminValidate     Joomla's own validation point, so a plugin's veto
 *                                               refuses the save exactly the way a failed field
 *                                               rule does: messages shown, form redisplayed.
 *   save()            -> onAlfaAdminBeforeSave   around the component's own persistence.
 *                       onAlfaAdminAfterSave
 *   delete()          -> onAlfaAdminBeforeDelete
 *                       onAlfaAdminAfterDelete
 *
 * WHERE SAVE AND DELETE FIRE, PRECISELY. A subclass that overrides save() reaches this wrapper at
 * its own parent::save() call, so the pair brackets the RECORD WRITE, not the subclass's
 * surrounding work. That is deliberate and it is the same place Joomla puts its own
 * onContentBeforeSave/onContentAfterSave, but it does mean a model doing significant work after
 * its parent:: call has already done some of it by the time before-save fires and not yet done
 * the rest when after-save does. An entity where that distinction matters says so when it is
 * rolled onto the contract.
 *
 * A veto is data: before-save and before-delete collect every objection and refuse cleanly through
 * setError(), which is what the controller already knows how to redisplay.
 *
 * AFTER THE COMMIT, VETOES BEFORE THE LOCK. The admin events of a save
 * or a delete are moved out of a model's transaction or lock as follows, and no further:
 *   - Heard after the commit: the after-events, Alfa's (onAlfaAdminAfterSave, onAlfaAdminAfterDelete)
 *     and Joomla's (onContentAfterSave, onContentAfterDelete), once the record's write has committed
 *     and Alfa's named locks are released ({@see PostCommit}): at once when no transaction and no
 *     lock scope is open, else at the outermost commit or the release, and never when it rolls back
 *     ({@see self::alfaAfterTheCommit()}).
 *   - Asked before the transaction or lock: every delete veto, Alfa's and Joomla's, by a model that
 *     deletes inside one ({@see self::alfaAskBeforeDelete()}); Alfa's before-save, by a model that
 *     saves inside one ({@see self::alfaAskSave()}).
 *   - Still heard inside: Joomla's onContentBeforeSave, which stays in AdminModel::save() between the
 *     record's check and its store, where Joomla gives its listeners the record to change; for a
 *     location saved under its inventory locks it is therefore heard under those locks (a known
 *     limit). Joomla's Table events (onTableBeforeStore, onTableAfterStore, onTableBeforeDelete,
 *     onTableAfterDelete, and the behaviour plugins on them) run inside the Table's own store() and
 *     delete(), so inside every model's transaction, an item's stock lock included. An order's
 *     before-save events run inside the save's own transaction, which holds no lock of its own.
 *
 * @since  2.0.0
 */
abstract class AlfaAdminModel extends AdminModel
{
    use AlfaAdminAware;

    /**
     * @var array|null Data a contributor changed in the prepare-data phase, waiting for
     *                 {@see self::loadForm()} to bind it over the component's own.
     * @since  2.0.0
     */
    private ?array $alfaPreparedData = null;

    /**
     * @var bool Whether every delete veto was already asked about this delete, Alfa's and Joomla's, before the
     *           model's transaction or lock ({@see self::alfaAskBeforeDelete()}), so delete() does not ask them
     *           again. Set by the model just before its call of delete(), which clears it on entry.
     * @since  2.1.4
     */
    protected bool $alfaDeleteAsked = false;

    /**
     * @var string What the REST API says of a save whose row could not be stored, as a language key: a model that saves
     *             in one transaction of its own says that nothing of it was kept.
     * @since  3.0.0
     */
    protected string $alfaSaveFailed = 'COM_ALFA_API_NOT_FINISHED';

    /**
     * @var bool Whether the caller answers for the records' locks ({@see self::leavesLock()}).
     * @since  3.0.0
     */
    private bool $alfaLeavesLock = false;

    /**
     * @var array|null The data Alfa's before-save gave, asked before the model's transaction or lock
     *                 ({@see self::alfaAskSave()}), so save() does not ask again. Cleared by save().
     * @since  2.1.4
     */
    protected ?array $alfaSaveAsked = null;

    /**
     * The name Joomla's before-delete event is dispatched under while delete() deletes records whose vetoes were asked
     * before the lock: no listener hears this name.
     *
     * @var string
     * @since  2.1.4
     */
    private const ASKED_BEFORE_THE_LOCK = 'onAlfaContentDeleteAskedBeforeTheLock';

    /**
     * The name Joomla's after-events are dispatched under while a record is saved or deleted inside a transaction or a
     * lock scope: captured there, and heard again under Joomla's name once it has committed.
     *
     * @var string
     * @since  2.1.4
     */
    private const AFTER_THE_COMMIT = 'onAlfaContentAfterTheCommit';

    /**
     * The name Joomla's before-save event is dispatched under while a record is stored: heard there, and asked under
     * Joomla's name, so what its listeners answered or threw is known ({@see self::alfaStore()}).
     *
     * @var string
     * @since  3.0.0
     */
    private const BEFORE_THE_STORE = 'onAlfaContentBeforeTheStore';

    /**
     * The commands of the record's list's Batch: a field of its Batch dialog => the method that runs it. None by
     * default: a list has a Batch only when its model declares its commands (Joomla's own access, language and tag
     * commands are not Alfa's). The REST API offers POST <resource>/batch for such a model alone.
     *
     * @var array<string, string>
     * @since  3.0.0
     */
    protected $batch_commands = [];

    /**
     * Whether the records carry an edit lock (checked_out): their form takes it and the list's Check-in releases it.
     * Off by default: a model whose table has the lock says so. The REST API offers POST <resource>/checkin for such a
     * model alone.
     *
     * @var bool
     * @since  3.0.0
     */
    protected $checks_out = false;

    /**
     * Whether this model runs a list's Batch: it declares batch commands of its own. Read from the class, without a
     * model made.
     *
     * @since  3.0.0
     */
    public static function hasBatch(): bool
    {
        return (new ReflectionClass(static::class))->getDefaultProperties()['batch_commands'] !== [];
    }

    /**
     * The states the record's list's Change status sets, as its buttons set them: Publish 1, Unpublish 0, Archive 2,
     * Trash -2, each one its list offers. None by default: a model whose list has a Change status declares its own. The
     * REST API offers POST <resource>/state for such a model alone, taking these values only.
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [];

    /**
     * The states the record's list's Change status sets ({@see self::$listStates}); none for a list without one. Read
     * from the class, without a model made.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    public static function listStates(): array
    {
        return (new ReflectionClass(static::class))->getDefaultProperties()['listStates'];
    }

    /**
     * A list's selection (cid) judged: the records that are the list's ({@see self::listRows()}), and the refusal of each
     * one that is not, at its place in the post (/cid/<n>). The list's Batch, its Check-in and its Change status over the
     * REST API name their records by id.
     *
     * @param list<int> $records The records, as posted.
     *
     * @return array{0: list<int>, 1: list<Refusal>} The rows, and the refusals.
     *
     * @since  3.0.0
     */
    public function judgeSelection(array $records): array
    {
        $found = $this->listRows(ids: $records);
        $refusals = [];

        foreach ($records as $index => $id) {
            if (!\in_array($id, $found, true)) {
                $refusals[] = new Refusal(code: 'not_found', sentence: Text::sprintf('COM_ALFA_BATCH_NO_RECORD', $id), pointer: '/cid/' . $index);
            }
        }

        return [$found, $refusals];
    }

    /**
     * Each record's value of a column of the model's table, by id: what the list's Change status reads before and after
     * it changes the records, to say which it changed and which it kept.
     *
     * @param list<int> $ids The records.
     * @param string $column The column (published, featured).
     *
     * @return array<int, int>
     *
     * @since  3.0.0
     */
    public function listValues(array $ids, string $column): array
    {
        if ($ids === []) {
            return [];
        }

        $table = $this->getTable();
        $db = $this->getDatabase();
        $key = $table->getKeyName();
        $values = KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select([$db->quoteName($key, 'id'), $db->quoteName($column, 'value')])
                ->from($db->quoteName($table->getTableName()))
                ->whereIn($db->quoteName($key), $ids),
            key: 'id',
            column: 'value',
        );

        return array_map('intval', $values);
    }

    /**
     * Whether this model's list has a Check-in: its records carry an edit lock. Read from the class, without a model
     * made.
     *
     * @since  3.0.0
     */
    public static function hasCheckin(): bool
    {
        return (new ReflectionClass(static::class))->getDefaultProperties()['checks_out'] === true;
    }

    /**
     * The fields of the list's Batch dialog: one a command; a model whose commands read a field beside them adds it.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public function batchFields(): array
    {
        return array_keys($this->batch_commands);
    }

    /**
     * Run the list's Batch, as the list's Batch button and the REST API's batch route run it: the records and the values
     * judged first ({@see self::judgeBatch()}), every refusal at its place in the post (/cid/<n>, /batch/<field>) and
     * nothing written; then Joomla's AdminModel::batch() with the commands. A record that is not one of the list's, and
     * a batch that names none of the dialog's fields, are refused.
     *
     * @param array $commands The dialog's fields, as posted.
     * @param array $pks The records, as posted (cid).
     * @param array $contexts The context of each record.
     *
     * @return bool True on success; false with the model's error, a BatchRefusedException for refused values.
     *
     * @since  3.0.0
     */
    public function batch($commands, $pks, $contexts)
    {
        $commands = \is_array($commands) ? $commands : [];
        $fields = $this->batchFields();
        $records = array_values(array_map('intval', (array) $pks));
        [$found, $refusals] = $this->judgeSelection(records: $records);

        if (array_intersect_key($commands, array_flip($fields)) === []) {
            $refusals[] = new Refusal(code: 'invalid', sentence: Text::sprintf('COM_ALFA_BATCH_NO_FIELD', implode(', ', $fields)), pointer: '/batch');
        } else {
            [$commands, $valueRefusals] = $this->judgeBatch(commands: $commands, pks: $found);
            array_push($refusals, ...$valueRefusals);
        }

        if ($refusals !== []) {
            $this->setError(new BatchRefusedException(refusals: $refusals));

            return false;
        }

        if (!parent::batch($commands, $pks, $contexts)) {
            return false;
        }

        RecordChange::tell(entity: $this->alfaEntity, ids: $records, db: $this->getDatabase());

        return true;
    }

    /**
     * The batch's values as its commands take them, and the refusals of the ones that cannot be: a model with batch
     * commands reads each of its dialog's fields here, before anything is written. A value the dialog posts as left
     * alone ('' or ['']) is kept for its command, which says it changed nothing.
     *
     * @param array $commands The dialog's fields, as posted.
     * @param list<int> $pks The records.
     *
     * @return array{0: array, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    protected function judgeBatch(array $commands, array $pks): array
    {
        return [$commands, []];
    }

    /**
     * A batch field that is a list of ids, each a row of the table: the ids as the dialog posts them (strings), and a
     * refusal at the pointer of each one that is not. A list the dialog posts as left alone (['']) is kept as it is.
     *
     * @param mixed $value The field's value.
     * @param string $field The field.
     * @param string $table The table its ids are rows of.
     *
     * @return array{0: mixed, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    protected function batchIdList(mixed $value, string $field, string $table): array
    {
        if ($value === ['']) {
            return [$value, []];
        }

        if (!\is_array($value) || !array_is_list($value) || $value === []) {
            return [$value, [new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_SEND_IDS'), pointer: '/batch/' . $field)]];
        }

        $ids = [];
        $refusals = [];

        foreach ($value as $index => $id) {
            $one = self::batchId(value: $id);

            if ($one === null) {
                $refusals[] = new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_SEND_ID'), pointer: '/batch/' . $field . '/' . $index);

                continue;
            }

            $ids[$index] = $one;
        }

        $found = $this->batchRowsOf(table: $table, ids: $ids);

        foreach ($ids as $index => $id) {
            if (!\in_array($id, $found, true)) {
                $refusals[] = new Refusal(code: 'not_found', sentence: Text::sprintf('COM_ALFA_BATCH_NO_RECORD', $id), pointer: '/batch/' . $field . '/' . $index);
            }
        }

        return [array_map('strval', array_values(array_unique($ids))), $refusals];
    }

    /**
     * An id as a batch sends it, a whole number above 0 (a number, or its digits as the dialog posts them); null for
     * anything else.
     *
     * @param mixed $value The value.
     *
     * @since  3.0.0
     */
    protected static function batchId(mixed $value): ?int
    {
        if (\is_int($value)) {
            return $value > 0 ? $value : null;
        }

        return \is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/D', $value) === 1 ? (int) $value : null;
    }

    /**
     * Which of the ids are records of the list: rows of the model's table. A model whose table also holds rows its list
     * does not show keeps to its own.
     *
     * @param array<int> $ids The ids.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    protected function listRows(array $ids): array
    {
        $table = $this->getTable();

        return $this->batchRowsOf(table: $table->getTableName(), ids: $ids, key: $table->getKeyName());
    }

    /**
     * Which of the ids are rows of the table.
     *
     * @param string $table The table.
     * @param array<int> $ids The ids.
     * @param string $key The table's key.
     *
     * @return list<int>
     *
     * @since  3.0.0
     */
    protected function batchRowsOf(string $table, array $ids, string $key = 'id'): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $db = $this->getDatabase();

        return array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName($key))
                ->from($db->quoteName($table))
                ->whereIn($db->quoteName($key), $ids),
        )->loadColumn() ?: []);
    }

    /**
     * May the current user delete records of this entity: its own section's delete permission,
     * never Joomla's core.delete. Every delete path reaches this: the list, the API, and any
     * subclass whose own canDelete() adds business rules on top of its parent.
     *
     * @param object $record The record to delete.
     *
     * @return bool
     *
     * @since  2.0.0
     */
    protected function canDelete($record)
    {
        return AlfaHelper::can(section: $this->alfaEntity, action: 'delete', user: $this->getCurrentUser());
    }

    /**
     * May the current user change the state of records of this entity: its own section's
     * edit.state permission, never Joomla's core.edit.state. Publish, unpublish, archive, trash,
     * reorder and save-order all reach this, so do featuring and unfeaturing ({@see Traits\HasFeaturedTrait}),
     * and so do the state and featured fields of the edit form ({@see self::preprocessForm()}).
     *
     * @param object $record The record whose state would change.
     *
     * @return bool
     *
     * @since  2.0.0
     */
    protected function canEditState($record)
    {
        return AlfaHelper::can(section: $this->alfaEntity, action: 'edit.state', user: $this->getCurrentUser());
    }

    /**
     * Release edit locks: part of editing, so it needs the entity's edit or create permission
     * ({@see AlfaHelper::mayReleaseLocks()}), then Joomla's own check-in, as an article's.
     *
     * A form closed before its record ever existed has nothing to release and is never refused. A
     * key that is no record of the entity is refused by its place in the keys sent (a
     * RefusedException, at /cid/<n> for the REST API) before any lock is released. Joomla then
     * releases the records in turn: a lock someone else holds is released for a user who may use
     * System > Global Check-in (core.manage on com_checkin), and for anyone else the check-in stops
     * there with Joomla's sentence, the records before it released.
     *
     * @param mixed $pks The primary key or keys to check in.
     *
     * @return int|bool The number checked in, none when the caller holds the locks ({@see self::leavesLock()}), or
     *                  false when refused or failed.
     *
     * @since  2.0.0
     */
    public function checkin($pks = [])
    {
        if ($this->alfaLeavesLock) {
            return 0;
        }

        $keys = array_values(array_map('intval', (array) $pks));

        return array_filter($keys) === [] || $this->mayUnlock(ids: $keys) ? parent::checkin($pks) : false;
    }

    /**
     * Joomla's check-out of a record for editing, unless the caller holds its lock itself ({@see self::leavesLock()}).
     *
     * @param int|null $pk The record.
     *
     * @return bool True when this account holds the record, or the caller answers for its lock.
     *
     * @since  3.0.0
     */
    public function checkout($pk = null)
    {
        return $this->alfaLeavesLock || parent::checkout($pk);
    }

    /**
     * Who has a record open for editing: the account its lock names, 0 for nobody and for a kind of record that is
     * never locked.
     *
     * @param int $id The record.
     *
     * @since  3.0.0
     */
    public function lockHolder(int $id): int
    {
        $table = $this->getTable();

        return $table->hasField('checked_out') ? $this->listValues(ids: [$id], column: $table->getColumnAlias('checked_out'))[$id] ?? 0 : 0;
    }

    /**
     * Leave the records' locks to the caller, who took the record's itself or found that its account already had the
     * record open (the REST API's update): this model checks none out and none in, and a save stores the lock as it
     * stands at that moment, so a lock given back meanwhile does not come back with the row the save read before.
     *
     * @since  3.0.0
     */
    public function leavesLock(): void
    {
        $this->alfaLeavesLock = true;
    }

    /**
     * Lay the record's lock as the database has it now on the table that is about to be stored, its row held until the
     * save's transaction ends ({@see self::leavesLock()}).
     *
     * @param Table $table The table Joomla's save is about to store.
     *
     * @since  3.0.0
     */
    private function storeLockAsItStands(Table $table): void
    {
        $key = $table->getKeyName();
        $id = (int) $table->{$key};

        if ($id <= 0 || !$table->hasField('checked_out')) {
            return;
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName([$table->getColumnAlias('checked_out'), $table->getColumnAlias('checked_out_time')]))
            ->from($db->quoteName($table->getTableName()))
            ->where($db->quoteName($key) . ' = ' . $id);

        foreach ($db->setQuery((string) $query . ' FOR UPDATE')->loadAssoc() ?? [] as $column => $value) {
            $table->{$column} = $value;
        }
    }

    /**
     * Unlock the selected records of a list, as its Unlock button and the REST API's check-in do, by the rules of
     * {@see self::checkin()}: refused whole for a user without the permission and for an id that is no record. A record
     * another user has open stays locked, unless this user may use Global Check-in, and the ones after it are still
     * released.
     *
     * @param list<int> $ids The records.
     *
     * @return ListUnlock How many were released, which another user keeps, and why it stopped; a refusal at its place
     *                    in the selection is the model's error too (a RefusedException).
     *
     * @since  3.0.0
     */
    public function unlock(array $ids): ListUnlock
    {
        $ids = array_values(array_unique($ids));

        if ($ids !== [] && !$this->mayUnlock(ids: $ids)) {
            return new ListUnlock(refused: (string) $this->getError());
        }

        $released = 0;
        $held = [];

        foreach ($ids as $id) {
            $done = parent::checkin([$id]);

            if ($done !== false) {
                $released += (int) $done;

                continue;
            }

            $holder = $this->listValues(ids: [$id], column: 'checked_out')[$id] ?? 0;

            if (AlfaHelper::canCheckin(section: $this->alfaEntity, holder: $holder, user: $this->getCurrentUser())) {
                return new ListUnlock(released: $released, held: $held, refused: (string) $this->getError() ?: Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            $held[] = $id;
        }

        return new ListUnlock(released: $released, held: $held);
    }

    /**
     * Whether this user may release locks of the entity and every id is a record of it; the refusal is the model's
     * error.
     *
     * @param list<int> $ids The records.
     *
     * @since  3.0.0
     */
    private function mayUnlock(array $ids): bool
    {
        if (!AlfaHelper::mayReleaseLocks(section: $this->alfaEntity, user: $this->getCurrentUser())) {
            $this->setError(Text::_('JERROR_ALERTNOAUTHOR'));

            return false;
        }

        [, $refusals] = $this->judgeSelection(records: $ids);

        if ($refusals !== []) {
            $this->setError(RefusedException::ofModel(refusal: $refusals[0]));

            return false;
        }

        return true;
    }

    /**
     * Move records up or down: a state change, refused before Joomla checks the row out.
     *
     * AdminModel::reorder() checks a row out first and asks canEditState() after; on refusal it
     * checks the row back in, which {@see self::checkin()} refuses a user without edit; the row
     * would stay locked. Asking first leaves nothing to undo.
     *
     * @param mixed $pks The primary key or keys to move.
     * @param int $delta Increment, usually +1 or -1.
     *
     * @return bool|null
     *
     * @since  2.0.0
     */
    public function reorder($pks, $delta = 0)
    {
        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'edit.state', user: $this->getCurrentUser())) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));

            return false;
        }

        return parent::reorder($pks, $delta);
    }

    /**
     * The fields that hold a stored record's values, in data this model validates that was written by code rather than
     * typed on its edit screen ({@see self::takesStoredValues()}); null for a screen's post.
     *
     * @var string[]|null
     * @since  3.0.0
     */
    private ?array $alfaLaidBack = null;

    /**
     * Say that the data this model validates is not its edit screen's: code gives it, or lays a record's stored values
     * back. Its dates are then never read in the date order of the operator's language, and a field laid back goes on
     * as the record holds it, whatever the form's filter makes of it for the one who saves ({@see StoredValues}). A
     * field somebody sent is never named here: it is filtered by that person's groups. Said more than once, the fields
     * add up.
     *
     * @param string[] $laidBack The fields that hold the stored record's values, one of a group after the group's name
     *                           (alfa_form_fields.city).
     *
     * @since  3.0.0
     */
    public function takesStoredValues(array $laidBack = []): void
    {
        $this->alfaLaidBack = array_values(array_unique(array_merge($this->alfaLaidBack ?? [], $laidBack)));
    }

    /**
     * Let plugins add fields and tabs to the edit form, and fill them.
     *
     * Runs for the entity's own edit form only: a model may load other forms through the same
     * funnel, and they are not what this contract is about.
     *
     * @param Form $form The form to preprocess.
     * @param mixed $data The data expected for the form.
     * @param string $group The name of the plugin group to import.
     *
     * @return void
     *
     * @since  2.0.0
     */
    protected function preprocessForm(Form $form, $data, $group = 'content')
    {
        parent::preprocessForm($form, $data, $group);

        if ($form->getName() !== 'com_alfa.' . $this->alfaEntity) {
            return;
        }

        $record = \is_object($data) ? $data : null;
        $values = \is_object($data) ? get_object_vars($data) : (array) $data;
        $isNew = empty($values['id']);

        // Changing a record's state is a permission of its own, and featuring a record is a change of
        // state (the list's star asks it too). Without it the field is shown read-only and a posted
        // value is dropped by the form filter before anything is saved; the edit screen and the API
        // validate through this same form.
        $stateFields = array_filter(['state', 'featured'], static fn (string $field): bool => (bool) $form->getField($field));

        if ($stateFields !== [] && !$this->canEditState($record ?? (object) $values)) {
            foreach ($stateFields as $stateField) {
                $form->setFieldAttribute($stateField, 'disabled', 'true');
                $form->setFieldAttribute($stateField, 'filter', 'unset');
            }
        }

        // SCHEMA FIRST. A field must exist before a value can be bound to it, and loadForm() binds
        // immediately after this method returns.
        if ($this->alfaDispatches(AdminFormEvent::NAME)) {
            self::alfaRaise(new AdminFormEvent(new AlfaAdminContext(
                entity: $this->alfaEntity,
                view: $this->alfaView(),
                screen: AlfaAdminContext::SCREEN_EDIT,
                phase: AlfaAdminContext::PHASE_FORM,
                user: $this->alfaUser(),
                token: $this->alfaToken(),
                form: $form,
                item: $record,
                isNew: $isNew,
                data: $values,
            )));
        }

        // The edit screen's calendars follow the operator's language. The REST API has no screen: every date of its
        // bodies, and every stored one a PATCH lays back, keeps Joomla's Date parsing (text with an offset or Z is that
        // moment, text without one is read in the API user's time zone), so what it takes does not change with the
        // shop's language. After the event, so a contributor's calendar is read so too.
        if (Factory::getApplication()->isClient('api')) {
            StoredValues::always(form: $form);
        }

        // LAST, so a translatable field a contributor just added through the form event gets its
        // per-language storage too, and before the early return below, which is where a stock
        // install with no prepare-data listener stops reading this method.
        MultilingualHelper::declareStorageFields(form: $form);

        if (!$this->alfaDispatches(AdminPrepareDataEvent::NAME)) {
            return;
        }

        $context = new AlfaAdminContext(
            entity: $this->alfaEntity,
            view: $this->alfaView(),
            screen: AlfaAdminContext::SCREEN_EDIT,
            phase: AlfaAdminContext::PHASE_PREPARE_DATA,
            user: $this->alfaUser(),
            token: $this->alfaToken(),
            item: $record,
            isNew: $isNew,
            data: $values,
        );

        self::alfaRaise(new AdminPrepareDataEvent($context));

        // Held, not bound here: loadForm() binds the component's own data right after this
        // returns, so a contributor's value has to go on AFTER that or it would be overwritten by
        // the very data it meant to change.
        $this->alfaPreparedData = $context->data === $values ? null : $context->data;
    }

    /**
     * Bind whatever the prepare-data phase changed, after the component's own data is in.
     *
     * @param string $name The name of the form.
     * @param string|null $source The form source.
     * @param array $options Optional array of options for the form creation.
     * @param bool $clear Optional argument to force load a new form.
     * @param string|null $xpath An optional xpath to search for the fields.
     *
     * @return Form
     *
     * @since  2.0.0
     */
    protected function loadForm($name, $source = null, $options = [], $clear = false, $xpath = null)
    {
        $this->alfaPreparedData = null;

        $form = parent::loadForm($name, $source, $options, $clear, $xpath);
        $prepared = $this->takePreparedData();

        if ($prepared !== null) {
            $form->bind($prepared);
        }

        return $form;
    }

    /**
     * The data preprocessForm() prepared while parent::loadForm() ran, taken once: read and cleared.
     *
     * @return array|null Null when preprocessForm() left the data as it was.
     *
     * @since  3.0.0
     */
    private function takePreparedData(): ?array
    {
        $prepared = $this->alfaPreparedData;
        $this->alfaPreparedData = null;

        return $prepared;
    }

    /**
     * The first table this model made since its save began ({@see self::getTable()}): the one Joomla's save binds,
     * checks and stores, so a refusal the table states for one of its fields is the save's ({@see self::alfaStore()}).
     *
     * @since  3.0.0
     */
    private ?Table $alfaTable = null;

    /**
     * The model's table, kept: a refusal its check() states as a RefusedException at a field's JSON pointer is carried
     * into the model's errors when the save fails ({@see self::alfaStore()}).
     *
     * @param string $name The table name.
     * @param string $prefix The class prefix.
     * @param array $options Configuration array for the table.
     *
     * @return Table
     *
     * @throws Exception
     * @since  3.0.0
     */
    public function getTable($name = '', $prefix = '', $options = [])
    {
        $table = parent::getTable($name, $prefix, $options);

        if ($table instanceof Table) {
            $this->alfaTable ??= $table;
        }

        return $table;
    }

    /**
     * Refuse a save for one of its fields: the model's error is the refusal at the field's JSON pointer, the key the
     * write's body sends. The edit screen shows its sentence as the reason the save failed; the REST API answers it
     * with its status, at the field (422 for a value its rules do not take, 409 for one the shop's other records stand
     * in the way of).
     *
     * @param string $pointer The field's JSON pointer: /categories, /translations/en_gb/alias.
     * @param string $sentence Why: plain text, its names as they were typed, unless $escaped.
     * @param int $status Refusal::INVALID or Refusal::CONFLICT.
     * @param string $code The refusal's code.
     * @param bool $escaped Whether the sentence is written for a page, its names already escaped.
     *
     * @return bool Always false.
     *
     * @since  3.0.0
     */
    protected function refuseField(string $pointer, string $sentence, int $status = Refusal::INVALID, string $code = 'invalid', bool $escaped = false): bool
    {
        $this->setError(RefusedException::ofModel(refusal: $escaped
            ? Refusal::fromMarkup(code: $code, markup: $sentence, pointer: $pointer, status: $status)
            : new Refusal(code: $code, sentence: $sentence, pointer: $pointer, status: $status)));

        return false;
    }

    /**
     * Validate submitted data, then let plugins refuse it.
     *
     * Plugins are asked only once the component's own rules have passed: there is nothing useful
     * to say about data that is already invalid.
     *
     * A write built in code has no screen ({@see self::takesStoredValues()}): its dates are read as the REST API's are,
     * whose forms are loaded so ({@see self::preprocessForm()}), and the fields laid back keep what the record holds,
     * which is what the plugins are asked about and what is saved.
     *
     * @param Form $form The form to validate against.
     * @param array $data The data to validate.
     * @param string $group The name of the field group to validate.
     *
     * @return array|bool The filtered data on success, false when the component or a plugin refused.
     *
     * @since  2.0.0
     */
    public function validate($form, $data, $group = null)
    {
        $this->keepStoredAuthor(form: $form, data: (array) $data);
        $validate = fn (): array|bool => parent::validate($form, $data, $group);
        $validated = $this->alfaLaidBack !== null ? StoredValues::read(form: $form, work: $validate) : $validate();

        if (\is_array($validated) && (array) $this->alfaLaidBack !== []) {
            $validated = StoredValues::putBack(form: $form, valid: $validated, stored: (array) $data, laidBack: (array) $this->alfaLaidBack);
        }

        if (!\is_array($validated) || !$this->alfaDispatches(AdminValidateEvent::NAME)) {
            return $validated;
        }

        $context = new AlfaAdminContext(
            entity: $this->alfaEntity,
            view: $this->alfaView(),
            screen: AlfaAdminContext::SCREEN_SAVE,
            phase: AlfaAdminContext::PHASE_VALIDATE,
            user: $this->alfaUser(),
            token: $this->alfaToken(),
            form: $form instanceof Form ? $form : null,
            item: $this->alfaLoadRecord($this->alfaRecordId($validated)),
            isNew: $this->alfaRecordId($validated) <= 0,
            data: $validated,
        );

        try {
            self::alfaRaise(new AdminValidateEvent($context));
        } catch (Throwable $e) {
            // An abortable phase rethrows a handler's exception; a refused save must still look
            // like a refused save to the controller, not like an error page.
            $this->alfaSaveStopped(thrown: $e);

            return false;
        }

        if (!$context->hasErrors()) {
            return $validated;
        }

        foreach ($context->errors as $error) {
            $this->setError($error);
        }

        return false;
    }

    /**
     * The author a record already holds (Created by) is not judged again when it is saved: an account deleted since is
     * no reason to refuse the change somebody makes to the rest of the record, whose author stays the number it has.
     * Another author is judged as the form does, an account that exists.
     *
     * @param mixed $form The form to validate against.
     * @param array $data The data to validate.
     *
     * @since  3.0.0
     */
    private function keepStoredAuthor(mixed $form, array $data): void
    {
        $id = $this->alfaRecordId($data);
        $author = (int) ($data['created_by'] ?? 0);

        if ($id <= 0 || $author <= 0 || !$form instanceof Form || $form->getFieldAttribute('created_by', 'validate') !== 'UserId') {
            return;
        }

        if (($this->listValues(ids: [$id], column: 'created_by')[$id] ?? 0) === $author) {
            $form->setFieldAttribute('created_by', 'validate', '');
        }
    }

    /**
     * Save a record, letting plugins adjust it first and attach to it after.
     *
     * @param array $data The form data.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function save($data)
    {
        $isNew = $this->alfaIsNew($data);
        $asked = $this->alfaSaveAsked;
        $this->alfaSaveAsked = null;
        $data = $asked ?? $this->alfaAskSave(data: (array) $data);

        if ($data === null) {
            return false;
        }

        $result = $this->alfaAfterTheCommit(event: 'event_after_save', name: 'onContentAfterSave', call: fn (): bool => $this->alfaStore(data: $data));

        if ($result) {
            SetupHelper::invalidateFor($this->alfaEntity);
            CardRegistry::invalidateFor($this->alfaEntity);
            CatalogueRevision::changedFor($this->alfaEntity);
        }

        if (!$result || !$this->alfaDispatches(AdminAfterSaveEvent::NAME)) {
            return $result;
        }

        $id = (int) $this->getState($this->getName() . '.id');
        $entity = $this->alfaEntity;
        $view = $this->alfaView();
        $user = $this->alfaUser();
        $token = $this->alfaToken();

        // Heard once the save has committed: the record as it was committed, read then.
        PostCommit::defer(
            db: $this->alfaDriver(),
            label: AdminAfterSaveEvent::NAME . ' of ' . $entity . ' #' . $id,
            work: function () use ($id, $entity, $view, $user, $token, $isNew, $data): void {
                self::alfaRaise(new AdminAfterSaveEvent(new AlfaAdminContext(
                    entity: $entity,
                    view: $view,
                    screen: AlfaAdminContext::SCREEN_SAVE,
                    phase: AlfaAdminContext::PHASE_AFTER_SAVE,
                    user: $user,
                    token: $token,
                    item: $this->alfaLoadRecord($id),
                    ids: $id > 0 ? [$id] : [],
                    isNew: $isNew,
                    data: (array) $data,
                )));
            },
        );

        return $result;
    }

    /**
     * Joomla's save, its model error kept as what it was. Joomla keeps the text alone of whatever stopped a save: what
     * the table's check() refused, what a plugin refused in onContentBeforeSave, and the message of anything thrown,
     * the database's own included. The model's error is a refusal where the save was refused, so the REST API answers
     * it at its field with its words, and a failure where the save failed ({@see self::alfaSaveFailure()}).
     *
     * onContentBeforeSave is heard where Joomla raises it, through a name of its own for the call, so what a listener
     * throws is kept whole and a listener's refusal is told from what the store says after it. A listener that refuses
     * with no words, on the table or in a message of its own, is said to have given none, as one asked before a delete
     * is.
     *
     * @param array $data The form data.
     *
     * @return bool True on success.
     *
     * @since  3.0.0
     */
    private function alfaStore(array $data): bool
    {
        $plugins = AlfaPluginHelper::get();
        $name = $this->event_before_save;
        $refused = false;
        $said = false;
        $thrown = null;
        $ask = function (BeforeSaveEvent $raised) use ($plugins, $name, &$refused, &$said, &$thrown): void {
            $app = Factory::getApplication();
            $told = \count($app->getMessageQueue());

            try {
                $refused = \in_array(false, $plugins->dispatch(new BeforeSaveEvent($name, $raised->getArguments()))->getArgument('result', []), true);
                $said = \count($app->getMessageQueue()) > $told;
            } catch (Throwable $e) {
                $thrown = $e;
            }

            if ($refused || $thrown !== null) {
                $raised->addResult(false);

                return;
            }

            $table = $raised->getItem();

            if ($this->alfaLeavesLock && $table instanceof Table) {
                $this->storeLockAsItStands(table: $table);
            }
        };
        $this->alfaTable = null;
        $this->event_before_save = self::BEFORE_THE_STORE;
        $plugins->listen(self::BEFORE_THE_STORE, $ask);

        try {
            $saved = (bool) parent::save($data);
        } finally {
            $plugins->forget(self::BEFORE_THE_STORE, $ask);
            $this->event_before_save = $name;
        }

        $stated = $this->alfaTableError();

        if ($saved || ($refused && !$stated instanceof RefusedException)) {
            // Saved, or a plugin's refusal in the words it gave the table or the page.
            if (!$saved && !$said && trim(RefusedException::textOf($stated)) === '') {
                $this->setError(Text::_('COM_ALFA_ACTION_REFUSED_NO_REASON'));
            }

            return $saved;
        }

        if ($stated instanceof RefusedException) {
            // Stated at a field by the table's check() or by a plugin.
            $this->setError(RefusedException::ofModel(refusal: $stated->refusal));
        } elseif ($thrown !== null) {
            $this->alfaSaveStopped(thrown: $thrown);
        } else {
            $this->setError($this->alfaSaveFailure(
                failure: (string) $this->getError(),
                what: 'Joomla\'s save stopped',
                sentence: Text::_($this->alfaSaveFailed),
            ));
        }

        return false;
    }

    /**
     * What the table the save stored says stopped it: a refusal, a text, or false for nothing.
     *
     * @since  3.0.0
     */
    private function alfaTableError(): mixed
    {
        return $this->alfaTable?->getError(null, false) ?? false;
    }

    /**
     * A listener asked before a save threw (onAlfaAdminValidate, onAlfaAdminBeforeSave, onContentBeforeSave): nothing
     * is saved, and the model's error says which of the two it was. A refusal thrown as one ({@see RefusedException})
     * stays a refusal at its field; anything else is the listener's failure, as it is before a delete
     * ({@see self::alfaListenerThrew()}).
     *
     * @param Throwable $thrown What the listener threw.
     *
     * @since  3.0.0
     */
    private function alfaSaveStopped(Throwable $thrown): void
    {
        $this->setError($thrown instanceof RefusedException ? RefusedException::ofModel(refusal: $thrown->refusal) : $this->alfaSaveFailure(
            failure: $thrown,
            what: 'a listener asked before it failed',
            sentence: Text::_('COM_ALFA_SAVE_LISTENER_FAILED'),
        ));
    }

    /**
     * The model's error for a save a failure stopped: the reason is written to the log, staff read it on the page and
     * the REST API answers a plain sentence.
     *
     * @param Throwable|string $failure What failed, or the text Joomla kept of it.
     * @param string $what What stopped, for the log.
     * @param string $sentence What the REST API answers.
     *
     * @since  3.0.0
     */
    private function alfaSaveFailure(Throwable|string $failure, string $what, string $sentence): FailedException
    {
        $reason = ErrorText::of($failure);

        try {
            Log::add(
                entry: ucfirst($this->alfaEntity) . ' not saved; ' . $what . ': ' . ($reason !== '' ? $reason : 'no reason was given'),
                priority: Log::ERROR,
                category: 'com_alfa',
            );
        } catch (Throwable) {
            // An unwritable log changes nothing that happened.
        }

        return new FailedException(
            sentence: $sentence,
            previous: $failure instanceof Throwable ? $failure : null,
            markup: $reason !== '' ? htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') : null,
        );
    }

    /**
     * Delete records, letting plugins refuse first and clean up after.
     *
     * @param array $pks The primary keys to delete, by reference; the component narrows this list
     *                   as it goes, so what the after phase sees is what actually went.
     *
     * @return bool True on success.
     *
     * @since  2.0.0
     */
    public function delete(&$pks)
    {
        // The flag belongs to this call alone, so it is cleared before anything can refuse it.
        $asked = $this->alfaDeleteAsked;
        $this->alfaDeleteAsked = false;

        // Permission first: a refused delete must not reach the contributors' before-delete
        // handlers, which may do work of their own. The per-record check in parent::delete()
        // still runs, with each model's business rules.
        if (!$this->alfaMayDelete(pks: $pks)) {
            return false;
        }

        if (!$asked && !$this->alfaAskDelete(pks: (array) $pks)) {
            return false;
        }

        // Joomla's veto was asked with Alfa's, before the lock: the name it is dispatched under in the call is inert.
        $before = $this->event_before_delete;

        if ($asked) {
            $this->event_before_delete = self::ASKED_BEFORE_THE_LOCK;
        }

        try {
            $result = $this->alfaAfterTheCommit(event: 'event_after_delete', name: 'onContentAfterDelete', call: function () use (&$pks): bool {
                return (bool) parent::delete($pks);
            });
        } finally {
            $this->event_before_delete = $before;
        }

        if ($result) {
            SetupHelper::invalidateFor($this->alfaEntity);
            CardRegistry::invalidateFor($this->alfaEntity);
            CatalogueRevision::changedFor($this->alfaEntity);
        }

        if (!$result || !$this->alfaDispatches(AdminAfterDeleteEvent::NAME)) {
            return $result;
        }

        $context = new AlfaAdminContext(
            entity: $this->alfaEntity,
            view: $this->alfaView(),
            screen: AlfaAdminContext::SCREEN_DELETE,
            phase: AlfaAdminContext::PHASE_AFTER_DELETE,
            user: $this->alfaUser(),
            token: $this->alfaToken(),
            ids: array_map('intval', (array) $pks),
        );

        // Heard once the delete has committed.
        PostCommit::defer(
            db: $this->alfaDriver(),
            label: AdminAfterDeleteEvent::NAME . ' of ' . $this->alfaEntity,
            work: static function () use ($context): void {
                self::alfaRaise(new AdminAfterDeleteEvent($context));
            },
        );

        return $result;
    }

    /**
     * Whether the current user may delete records of this entity, asked by every delete() before anything is read of
     * the records or told of them. Refused, the refusal is the model's error and no id is left to delete.
     *
     * @param mixed &$pks The primary keys asked for, emptied by a refusal.
     *
     * @return bool False when the user may not.
     *
     * @since  3.0.0
     */
    protected function alfaMayDelete(mixed &$pks): bool
    {
        if (AlfaHelper::can(section: $this->alfaEntity, action: 'delete', user: $this->getCurrentUser())) {
            return true;
        }

        $pks = [];
        $this->setError(RefusedException::ofModel(refusal: new Refusal(
            code: 'forbidden',
            sentence: Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'),
            status: 403,
        )));

        return false;
    }

    /**
     * Why a record is never deleted, in the trash or out of it, as far as the model's own rules say: what holds it is
     * there for good, or it may not be moved to the trash either. A caller that deletes from the trash only (the REST
     * API) asks this before it sends anybody there. The model's delete() asks the same rule again, and is the guard.
     *
     * @param int $id The record.
     *
     * @return DeleteRefusedException|null Null for a record no such rule keeps, as of every entity without one.
     *
     * @since  3.0.0
     */
    public function keptForGood(int $id): ?DeleteRefusedException
    {
        return null;
    }

    /**
     * Ask every delete veto before the model's transaction or lock: Alfa's (onAlfaAdminBeforeDelete) and Joomla's
     * (onContentBeforeDelete, for each record as AdminModel::delete() asks it). A model that deletes inside a
     * transaction or a lock of its own asks this before it opens it, then sets {@see self::$alfaDeleteAsked} just
     * before its call of delete().
     *
     * @param array $pks The primary keys to delete.
     *
     * @return bool False when a veto refused; the error is set.
     *
     * @since  2.1.4
     */
    protected function alfaAskBeforeDelete(array $pks): bool
    {
        $pks = array_map('intval', $pks);

        return $this->alfaAskDelete(pks: $pks) && $this->alfaAskContentBeforeDelete(pks: $pks);
    }

    /**
     * Ask Joomla's before-delete event about each record, as AdminModel::delete() would: a listener that answers false
     * refuses the whole delete, in the words it set as the record's error or, with none, in no words at all. A listener
     * that throws stops it too ({@see self::alfaListenerThrew()}).
     *
     * @param list<int> $pks The records.
     *
     * @return bool False when a listener refused; the error is set.
     *
     * @since  2.1.4
     */
    protected function alfaAskContentBeforeDelete(array $pks): bool
    {
        try {
            // Joomla's content event with Joomla's semantics, delivered through the plugin helper.
            $table = $this->getTable();
            $plugins = AlfaPluginHelper::get();
            $plugins->importGroup($this->events_map['delete']);

            foreach ($pks as $pk) {
                if (!$table->load($pk) || !$this->canDelete($table)) {
                    continue;
                }

                $event = new BeforeDeleteEvent($this->event_before_delete, ['context' => $this->option . '.' . $this->name, 'subject' => $table]);

                if (\in_array(false, $plugins->dispatch($event)->getArgument('result', []), true)) {
                    $words = (string) $table->getError();

                    if ($words !== '') {
                        $this->setError(DeleteRefusedException::inWords($words));
                    }

                    return false;
                }
            }
        } catch (Throwable $e) {
            $this->alfaListenerThrew(thrown: $e, pks: $pks);

            return false;
        }

        return true;
    }

    /**
     * A plugin asked before a delete threw: nothing is deleted, and the model's error says which of the two it was. A
     * refusal thrown as one ({@see RefusedException}, {@see DeleteRefusedException}) stays a refusal in its own words;
     * anything else is the listener's failure ({@see self::alfaDeleteFailure()}).
     *
     * @param Throwable $thrown What the listener threw.
     * @param list<int> $pks The records.
     *
     * @since  3.0.0
     */
    protected function alfaListenerThrew(Throwable $thrown, array $pks): void
    {
        $this->setError(match (true) {
            $thrown instanceof RefusedException => RefusedException::ofModel(refusal: $thrown->refusal),
            $thrown instanceof DeleteRefusedException => $thrown,
            default => $this->alfaDeleteFailure(failure: $thrown, pks: $pks),
        });
    }

    /**
     * The model's error for a delete that a failure stopped with nothing deleted: the reason is written to the log,
     * staff read it on the page and the REST API answers a plain sentence. A model may say it in its own words.
     *
     * @param Throwable $failure What failed.
     * @param list<int> $pks The records.
     *
     * @since  3.0.0
     */
    protected function alfaDeleteFailure(Throwable $failure, array $pks): FailedException
    {
        try {
            Log::add(
                entry: ucfirst($this->alfaEntity) . ' ' . implode(separator: ', ', array: $pks) . ' not deleted; a before-delete listener failed: ' . ErrorText::of($failure),
                priority: Log::ERROR,
                category: 'com_alfa',
            );
        } catch (Throwable) {
            // An unwritable log changes nothing that happened.
        }

        return new FailedException(
            sentence: Text::_('COM_ALFA_DELETE_LISTENER_FAILED'),
            previous: $failure,
            markup: htmlspecialchars(ErrorText::of($failure), ENT_QUOTES, 'UTF-8'),
        );
    }

    /**
     * Ask Alfa's before-save (onAlfaAdminBeforeSave): the data the contributors give, or null when one refused (the
     * error is set). save() asks it; a model that saves inside a transaction or a lock of its own may ask it before it
     * opens it and set {@see self::$alfaSaveAsked} to the answer for its call of save().
     *
     * @param array $data The form data.
     *
     * @since  2.1.4
     */
    protected function alfaAskSave(array $data): ?array
    {
        if (!$this->alfaDispatches(AdminBeforeSaveEvent::NAME)) {
            return $data;
        }

        $isNew = $this->alfaIsNew($data);
        $context = new AlfaAdminContext(
            entity: $this->alfaEntity,
            view: $this->alfaView(),
            screen: AlfaAdminContext::SCREEN_SAVE,
            phase: AlfaAdminContext::PHASE_BEFORE_SAVE,
            user: $this->alfaUser(),
            token: $this->alfaToken(),
            item: $isNew ? null : $this->alfaLoadRecord($this->alfaRecordId($data)),
            isNew: $isNew,
            data: $data,
        );

        try {
            self::alfaRaise(new AdminBeforeSaveEvent($context));
        } catch (Throwable $e) {
            $this->alfaSaveStopped(thrown: $e);

            return null;
        }

        return (array) $context->data;
    }

    /**
     * Tell the operator what a price index sync the save, the state change or the delete caused did: how many products
     * had their catalogue prices worked out again, or that they follow with the background work. The REST API has no
     * screen for a message.
     *
     * @param PriceIndexSyncOutcome $outcome What the sync did.
     *
     * @since  3.0.0
     */
    protected function alfaSayRepriced(PriceIndexSyncOutcome $outcome): void
    {
        $app = Factory::getApplication();

        if ($app->isClient('api')) {
            return;
        }

        $app->enqueueMessage($outcome->message(), $outcome->type());
    }

    /**
     * Tell the operator that the products a change reaches through a link (a category, a manufacturer, an item field)
     * are brought up to date in the catalogue by the background work: the work policy left them, the change being
     * larger than a request works (PriceIndexWorkPolicy). The REST API has no screen for a message.
     *
     * @since  3.0.0
     */
    protected function alfaSayCatalogueFollows(): void
    {
        $app = Factory::getApplication();

        if ($app->isClient('api')) {
            return;
        }

        $app->enqueueMessage(Text::_('COM_ALFA_CATALOGUE_SYNC_FOLLOWS'), 'info');
    }

    /**
     * Run one of Joomla's save or delete calls with its after-event heard after the commit, when a transaction or a
     * lock scope is open: the model's event name is pointed at a name of its own for the call, each event Joomla builds
     * is captured, with a copy of its record as it is then (Joomla's delete loads every record into one Table), and it
     * is dispatched again under Joomla's name through PostCommit, once the outermost transaction has committed and
     * Alfa's named locks are released, and never after a rollback; in the order Joomla raised them, before Alfa's own
     * after-event. With nothing open the call runs as Joomla runs it.
     *
     * @param string $event The model property that names the event (event_after_save, event_after_delete).
     * @param string $name Joomla's name for it.
     * @param callable(): bool $call The call.
     *
     * @since  2.1.4
     */
    protected function alfaAfterTheCommit(string $event, string $name, callable $call): bool
    {
        $db = $this->alfaDriver();

        if (!TransactionState::isOpen($db) && !PostCommit::inLock($db)) {
            return $call();
        }

        $plugins = AlfaPluginHelper::get();
        $was = $this->{$event};
        $label = $name . ' of ' . $this->alfaEntity;
        $capture = static function ($captured) use ($plugins, $db, $name, $label): void {
            $arguments = $captured->getArguments();

            if (\is_object($arguments['subject'] ?? null)) {
                $arguments['subject'] = clone $arguments['subject'];
            }

            PostCommit::defer(
                db: $db,
                label: $label,
                work: static function () use ($plugins, $name, $arguments): void {
                    $plugins->dispatch($name === 'onContentAfterSave' ? new AfterSaveEvent($name, $arguments) : new AfterDeleteEvent($name, $arguments));
                },
            );
        };
        $this->{$event} = self::AFTER_THE_COMMIT;
        $plugins->listen(self::AFTER_THE_COMMIT, $capture);

        try {
            return $call();
        } finally {
            $plugins->forget(self::AFTER_THE_COMMIT, $capture);
            $this->{$event} = $was;
        }
    }

    /**
     * Ask the contributors whether records may be deleted (onAlfaAdminBeforeDelete): the veto delete() asks before it
     * deletes, unless the model asked every veto before its transaction or lock ({@see self::alfaAskBeforeDelete()}).
     *
     * @param array $pks The primary keys to delete.
     *
     * @return bool False when a contributor refused; the errors are set.
     *
     * @since  2.1.4
     */
    protected function alfaAskDelete(array $pks): bool
    {
        if (!$this->alfaDispatches(AdminBeforeDeleteEvent::NAME)) {
            return true;
        }

        $context = new AlfaAdminContext(
            entity: $this->alfaEntity,
            view: $this->alfaView(),
            screen: AlfaAdminContext::SCREEN_DELETE,
            phase: AlfaAdminContext::PHASE_BEFORE_DELETE,
            user: $this->alfaUser(),
            token: $this->alfaToken(),
            ids: array_map('intval', $pks),
        );

        try {
            self::alfaRaise(new AdminBeforeDeleteEvent($context));
        } catch (Throwable $e) {
            $this->alfaListenerThrew(thrown: $e, pks: $context->ids);

            return false;
        }

        // One refusal for all the objections, in the plugins' words: a model answers with one error.
        if ($context->hasErrors()) {
            $this->setError(DeleteRefusedException::inWords(...$context->errors));

            return false;
        }

        return true;
    }

    /**
     * Say what the model's own rules keep out of a list's change. With records left to change, a warning for each one
     * kept, beside the number of those changed; with none left the whole change is refused, and the refusal is the
     * model's error: the list shows it alone and the REST API answers 409 with it.
     *
     * @param array $left The records left to change.
     * @param list<string> $refusals Why each of the others stays as it is, plain text.
     * @param bool $delete Whether the change is a delete.
     *
     * @return bool Whether records are left to change.
     *
     * @since  3.0.0
     */
    protected function alfaKeepsOut(array $left, array $refusals, bool $delete = false): bool
    {
        if ($left !== []) {
            foreach ($refusals as $refusal) {
                Factory::getApplication()->enqueueMessage(htmlspecialchars($refusal, ENT_QUOTES, 'UTF-8'), 'warning');
            }

            return true;
        }

        if ($refusals !== []) {
            $refusal = new Refusal(code: 'refused', sentence: implode(' ', $refusals), status: Refusal::CONFLICT);
            $this->setError($delete ? DeleteRefusedException::of(sentence: $refusal->sentence) : RefusedException::ofModel(refusal: $refusal));
        }

        return false;
    }

    /**
     * Publish/unpublish/archive/trash from the list screen, keeping the setup
     * checklist honest: a state toggle changes what the detectors see exactly the
     * way a save does, but never passes through save().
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
        $result = parent::publish($pks, $value);

        if ($result) {
            SetupHelper::invalidateFor($this->alfaEntity);
            CardRegistry::invalidateFor($this->alfaEntity);
            CatalogueRevision::changedFor($this->alfaEntity);
        }

        return $result;
    }

    /**
     * The model's connection, as the driver TransactionState and PostCommit take: the one narrowing,
     * {@see TransactionState::driver()}.
     *
     * @throws LogicException When the model holds a connection that is not a database driver.
     *
     * @since  2.1.4
     */
    protected function alfaDriver(): DatabaseDriver
    {
        return TransactionState::driver(db: $this->getDatabase());
    }

    /**
     * Whether this save creates a record.
     *
     * @param array $data The form data.
     *
     *
     * @since  2.0.0
     */
    private function alfaIsNew($data): bool
    {
        return $this->alfaRecordId($data) <= 0;
    }

    /**
     * The record this request is about, read the same way the component reads it.
     *
     * BOTH SOURCES ARE NEEDED. The submitted key is the obvious one, but a form can drop or blank
     * it (a readonly id field, a filter, a form that simply has no id field) and then the only
     * remaining truth is the edit state the controller set. AdminModel::save() consults exactly
     * these two in this order; trusting the payload alone reports every edit as a creation, which
     * is how `isNew` was wrong and the pre-image never loaded.
     *
     * @param array|object $data The form data.
     *
     * @return int The record id, or 0 for a record that does not exist yet.
     *
     * @since  2.0.0
     */
    private function alfaRecordId($data): int
    {
        try {
            $key = $this->getTable()->getKeyName();
        } catch (Throwable) {
            $key = 'id';
        }

        $pk = (int) (((array) $data)[$key] ?? 0);

        return $pk > 0 ? $pk : (int) $this->getState($this->getName() . '.id');
    }

    /**
     * The record as it is STORED right now: the pre-image for validate and before-save (so a
     * handler can compare what was submitted against what is there), and the post-image for
     * after-save (the record as it now is, not as it was submitted).
     *
     * A fresh Table each call, never the model's own cached instance, so a handler cannot disturb
     * the save in progress by writing to it. Loaded only when a contributor is listening.
     *
     * @param int $id The record id (0 for a record that does not exist yet).
     *
     * @return Table|null Null when there is no such record.
     *
     * @since  2.0.0
     */
    private function alfaLoadRecord(int $id): ?Table
    {
        if ($id <= 0) {
            return null;
        }

        try {
            $table = $this->getTable();

            return $table->load($id) ? $table : null;
        } catch (Throwable) {
            return null;
        }
    }
}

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

use Alfa\Component\Alfa\Administrator\Event\Catalog\PricesChangedEvent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeptPost;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CatalogueFacts;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncOutcome;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountReach;
use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditStore;
use Joomla\CMS\Event\Model;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Table\Table;
use Throwable;

/**
 * Discount model.
 *
 * Price index sync hooks
 * The price index (#__alfa_items_price_index) must be kept in sync whenever
 * a discount changes, because discounts directly affect the final_price,
 * discount_amount, and discount_percent stored in the index.
 *
 *   save()    - re-indexes all items that this discount applies to, before and
 *               after the save, AFTER all scope associations (categories, places,
 *               usergroups etc.) are committed. Call order inside save() is
 *               critical: sync is LAST.
 *
 *   publish() - both enabling AND disabling a discount change prices for affected
 *               items, so syncByDiscount() is called in both directions.
 *
 *   delete()  - SPECIAL SEQUENCE (order is critical):
 *               1. Capture each discount's scope BEFORE the delete, while the scope
 *                  tables (discount_categories, discount_items etc.) still exist,
 *                  as a condition naming its categories and products by id.
 *               2. the scope pivots are cascaded explicitly below
 *               3. syncReach() re-indexes what the scopes reach WITHOUT the discount
 *                  (prices may have risen since the discount is now gone).
 *               If syncByDiscount() were called AFTER the delete, the scope tables
 *               would already be gone and we could not determine which items to sync.
 *
 * Every sync runs by the work policy (PriceIndexWorkPolicy): a small change is
 * written now, a larger one is left to the background work and the message says so.
 * All sync operations are non-fatal: logged as warnings, never block the admin save.
 *
 * @since  1.0.0
 */
class DiscountModel extends AlfaAdminModel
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
    protected string $alfaEntity = 'discount';

    /**
     * The states its list's Change status sets: Publish, Unpublish, Archive and Trash.
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [1, 0, 2, -2];

    /**
     * @var string The prefix to use with controller messages.
     *
     * @since  1.0.0
     */
    protected $text_prefix = 'COM_ALFA';

    /**
     * @var string Alias to manage history control
     *
     * @since  1.0.0
     */
    public $typeAlias = 'com_alfa.discount';

    protected $formName = 'discount';

    protected $item = null;

    /**
     * Method to get the record form.
     *
     * @param array $data An optional array of data for the form to interogate.
     * @param bool $loadData True if the form is to load its own data (default case), false if not.
     *
     * @return Form|bool A Form object on success, false on failure
     *
     * @since  1.0.0
     */
    public function getForm($data = [], $loadData = true)
    {
        // $this->formName is item
        // Get the form.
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
            stateKey: 'com_alfa.edit.discount.data',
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
     * Method to get a single record.
     *
     * @param int $pk The id of the primary key.
     *
     * @return mixed Object on success, false on failure.
     *
     * @since  1.0.0
     */
    public function getItem($pk = null)
    {
        if ($item = parent::getItem($pk)) {
            $item->categories = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_discount_categories', 'discount_id', 'category_id');
            $item->manufacturers = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_discount_manufacturers', 'discount_id', 'manufacturer_id');
            // Each a product whole (combination_id null) or one of its variants.
            $item->items = DiscountUnits::read(db: $this->getDatabase(), table: DiscountUnits::ITEMS, discountId: (int) $item->id);
            $item->excluded_items = DiscountUnits::read(db: $this->getDatabase(), table: DiscountUnits::EXCLUDED, discountId: (int) $item->id);
            $item->excluded_categories = array_map('intval', AlfaHelper::getAssocsFromDb($item->id, '#__alfa_discount_excluded_categories', 'discount_id', 'category_id'));
            $item->places = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_discount_places', 'discount_id', 'place_id');

            $item->users = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_discount_users', 'discount_id', 'user_id');
            $item->usergroups = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_discount_usergroups', 'discount_id', 'usergroup_id');
        }

        return $item;
    }

    /**
     * Method to save the form data.
     *
     * Extends the parent save() to also maintain the price index.
     *
     * CALL ORDER: the price index sync MUST be the very last step because
     * it reads the scope associations committed in the step before it:
     *
     *   1. parent::save()           - writes the #__alfa_discounts row
     *   2. setAssocsToDb() x 8     - writes categories, manufacturers, products, places, users, usergroups, the excluded
     *                                products and the excluded categories
     *      (1 and 2, with the translations, in ONE transaction: committed together, and
     *      onAlfaAdminAfterSave announced at that commit)
     *   3. PriceIndexSyncService   - reads the scope above, re-indexes affected items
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

        // Recover the per-language flat keys (e.g. name_en_gb) and other undeclared
        // keys the form filter drops, without overwriting any validated field or
        // resurrecting the housekeeping fields the form unsets. Recovered
        // per-language values are safehtml-cleaned like their base field.
        $rawData = $app->getInput()->post->get('jform', [], 'array');
        $data = MultilingualHelper::mergeValidatedFormData($data, $rawData, $this->getForm($data, false));

        // Step 1: save the main discount row
        // A NEW category must be available (not archived or trashed, not inside an archived or trashed category);
        // one the record already holds is kept. Refused before anything is written.
        $categoryRefusal = RecordPickerPolicy::categoryRefusalForSave(
            recordId:     (int) ($data['id'] ?? 0),
            posted:       (array) ($data['categories'] ?? []),
            table:        '#__alfa_discount_categories',
            recordColumn: 'discount_id',
        );

        if ($categoryRefusal !== null) {
            return $this->refuseField(pointer: '/categories', sentence: $categoryRefusal);
        }

        // A variant named under Products or Except: products must be a current variant of its product. Refused before
        // anything is written, at the first list that names one.
        foreach (['items', 'excluded_items'] as $list) {
            $strangers = DiscountUnits::strangers(db: $this->getDatabase(), units: DiscountUnits::parse(value: $data[$list] ?? []));

            if ($strangers !== []) {
                return $this->refuseField(pointer: '/' . $list, sentence: Text::sprintf('COM_ALFA_DISCOUNT_UNIT_NOT_VARIANT', implode(', ', DiscountUnits::names(db: $this->getDatabase(), units: $strangers))), escaped: true);
            }
        }

        // Alfa's before-save is asked before the transaction: no plugin code runs under it.
        $asked = $this->alfaAskSave(data: $data);

        if ($asked === null) {
            return false;
        }

        // Capture the products this discount reaches under its CURRENT (pre-save)
        // scope, BEFORE Step 2 overwrites the scope pivots. Products that drop OUT
        // of scope on this save must be re-indexed too, or they keep a stale
        // discount in the price index (worst case: global -> specific would
        // strand the discount across the whole catalogue). The scope is kept as a
        // condition naming its categories and products by id (discountScope()), so
        // it still names them after the save; a global scope is every published
        // product.
        $priceIndexSyncService = new PriceIndexSyncService();
        $previousScope = '';
        // What the price index is made from of the rule (its row but the badge, the filter switch and the housekeeping,
        // and its eight scopes), as it is before the save: the prices are worked out again below only when the save
        // changes it (CatalogueFacts). A new rule has none.
        $factsBefore = (int) ($data['id'] ?? 0) > 0 ? CatalogueFacts::discount(db: $this->getDatabase(), id: (int) $data['id']) : null;

        // Only an EXISTING discount has a pre-save footprint to preserve. A brand
        // new record has no scope pivots yet, which reads as "global" (zero rows)
        // and would needlessly re-index the whole catalogue below; its new scope
        // is read back after the save, in Step 3.
        if ((int) ($data['id'] ?? 0) > 0) {
            try {
                $previousScope = $priceIndexSyncService->discountScope((int) $data['id']);
            } catch (Throwable $scopeException) {
                Log::add(
                    '[DiscountModel::save] Could not capture pre-save scope for discount ' . (int) $data['id'] . ': ' . ErrorText::of($scopeException),
                    Log::WARNING,
                    'com_alfa',
                );
            }
        }

        // Translations + the five scope pivots must be atomic: each setAssocsToDb
        // DELETEs then re-INSERTs, and a failure between them would leave zero scope
        // rows, which the engine reads as "applies EVERYWHERE". An unposted (empty)
        // multiselect omits its key, hence `?? []`.
        //
        // The language tables are extended BEFORE the transaction opens: DDL commits
        // implicitly, and inside it that would commit the half-rewritten scope.
        MultilingualHelper::ensureLangSchemaForData(tableName: '#__alfa_discounts', primaryColumnName: 'id_discount', data: $data);

        // ONE TRANSACTION for the discount's row as well: onAlfaAdminAfterSave and onContentAfterSave
        // wait for its commit, so a listener reads the discount as saved, scope included, and a failure anywhere leaves
        // nothing of the save.
        $db = $this->alfaDriver();
        $db->transactionStart(true);

        try {
            $this->alfaSaveAsked = $asked;

            if (!parent::save($data)) {
                TransactionState::rollBackLevel(db: $db);

                return false;
            }

            $currentId = (int) ($data['id'] ?? 0) > 0 ? (int) $data['id'] : (int) $this->getState($this->getName() . '.id');

            // MULTILINGUAL: persist per-language translations (name).
            // Discounts are not URL-routed, so there is no alias slug.
            MultilingualHelper::saveMultilingualData(
                currentId:         $currentId,
                primaryColumnName: 'id_discount',
                tableName:         '#__alfa_discounts',
                data:              $data,
                aliasFields:       [],
            );

            // Step 2: save all scope associations.
            // $assignZeroIdIfDataEmpty = true means: if the admin left a scope field
            // empty (e.g. no specific category selected), insert a row with id=0 which
            // means "applies to ALL" in the pricing engine.
            $assignZeroIdIfDataEmpty = true;
            AlfaHelper::setAssocsToDb($currentId, $data['categories'] ?? [], '#__alfa_discount_categories', 'discount_id', 'category_id', $assignZeroIdIfDataEmpty);
            AlfaHelper::setAssocsToDb($currentId, $data['manufacturers'] ?? [], '#__alfa_discount_manufacturers', 'discount_id', 'manufacturer_id', $assignZeroIdIfDataEmpty);
            // The products, each whole or one of its variants: no row names every product the other parts take in, so an
            // empty list writes none.
            DiscountUnits::write(db: $db, table: DiscountUnits::ITEMS, discountId: $currentId, units: DiscountUnits::parse(value: $data['items'] ?? []));
            // The exclusions: what the rule never reaches, a product whole or one of its variants; an empty list
            // excludes nothing.
            DiscountUnits::write(db: $db, table: DiscountUnits::EXCLUDED, discountId: $currentId, units: DiscountUnits::parse(value: $data['excluded_items'] ?? []));
            AlfaHelper::setAssocsToDb($currentId, $data['excluded_categories'] ?? [], '#__alfa_discount_excluded_categories', 'discount_id', 'category_id');
            AlfaHelper::setAssocsToDb($currentId, $data['places'] ?? [], '#__alfa_discount_places', 'discount_id', 'place_id', $assignZeroIdIfDataEmpty);

            AlfaHelper::setAssocsToDb($currentId, $data['users'] ?? [], '#__alfa_discount_users', 'discount_id', 'user_id', $assignZeroIdIfDataEmpty);
            AlfaHelper::setAssocsToDb($currentId, $data['usergroups'] ?? [], '#__alfa_discount_usergroups', 'discount_id', 'usergroup_id', $assignZeroIdIfDataEmpty);

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        // A save of what the price index never reads (the badge's places, colours or corner, the filter switch, the
        // names) changes no price: nothing is worked out again and no background work is queued.
        if ($factsBefore !== null && $factsBefore === CatalogueFacts::discount(db: $this->getDatabase(), id: (int) $currentId)) {
            $this->sayScopeClash(data: $data);

            return true;
        }

        // Step 3: update the price index. Re-index the NEW scope AND the products
        // that were in scope BEFORE this save (captured above); otherwise a
        // narrowed or changed scope strands a stale discount on the products that
        // left it. MUST be last (reads scope associations committed above).
        // Non-fatal: if the sync fails we log a warning but do NOT block the save.
        //
        // ONE pass over the union, by the work policy (syncReach()): written now
        // when small, as generations when it is at least half the catalogue, else
        // marked and left to the background work. If the new scope cannot be read,
        // what WAS in scope is still re-indexed: that capture exists so a failure
        // cannot strand those products.
        try {
            try {
                $scope = $priceIndexSyncService->discountScope($currentId);
            } catch (Throwable $scopeException) {
                $scope = '';
                Log::add(
                    '[DiscountModel::save] Could not read the saved scope of discount ' . $currentId . ': ' . ErrorText::of($scopeException),
                    Log::WARNING,
                    'com_alfa',
                );
            }

            $priceIndexSyncService->syncReach(conditions: [$scope, $previousScope], cause: PricesChangedEvent::CAUSE_DISCOUNT, causeId: (int) $currentId);
            $outcome = $priceIndexSyncService->outcome();
        } catch (Throwable $syncException) {
            Log::add(
                '[DiscountModel::save] Price index sync failed for discount ' . $currentId . ': ' . ErrorText::of($syncException),
                Log::WARNING,
                'com_alfa',
            );
            $outcome = PriceIndexSyncOutcome::left();
        }

        PriceAuditStore::markStale();
        // The reach check stored was of the rule before this save.
        DiscountReach::forget(discountIds: [(int) $currentId]);
        $this->alfaSayRepriced(outcome: $outcome);
        $this->sayScopeClash(data: $data);

        return true;
        // return parent::save($data);
    }

    /**
     * The products and the categories a save names both as reached and as excepted: the rule is saved as posted, and
     * the administrator is told by name that the exception wins, which is how the engine and the reach read it. A
     * product or a variant under Products is covered when Except: products names it, or names its product whole
     * (DiscountUnits::covered()); a product under Products whose variant is excepted is not: the exception leaves that
     * variant out and the rule keeps the rest.
     *
     * @param array $data The saved data.
     *
     * @since  3.0.0
     */
    private function sayScopeClash(array $data): void
    {
        $app = Factory::getApplication();

        if ($app->isClient('api')) {
            return;
        }

        $positive = static fn (mixed $ids): array => array_values(array_unique(array_filter(array_map('intval', (array) $ids), static fn (int $id): bool => $id > 0)));
        $products = DiscountUnits::covered(included: DiscountUnits::parse(value: $data['items'] ?? []), excluded: DiscountUnits::parse(value: $data['excluded_items'] ?? []));
        $categories = array_values(array_intersect($positive($data['categories'] ?? []), $positive($data['excluded_categories'] ?? [])));

        try {
            if ($products !== []) {
                $app->enqueueMessage(Text::sprintf('COM_ALFA_DISCOUNT_SCOPE_CLASH_PRODUCTS', implode(', ', DiscountUnits::names(db: $this->getDatabase(), units: $products))), 'warning');
            }

            if ($categories !== []) {
                $app->enqueueMessage(Text::sprintf('COM_ALFA_DISCOUNT_SCOPE_CLASH_CATEGORIES', implode(', ', $this->namesOf(table: '#__alfa_categories', langKey: 'id_category', ids: $categories))), 'warning');
            }
        } catch (Throwable $e) {
            Log::add('[DiscountModel::save] The products and categories named in both lists could not be named: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
        }
    }

    /**
     * The names of products or categories in the administrator's language, else the shop's default language; one
     * without a name in either is named by its id. Escaped: the message they go into is shown as markup.
     *
     * @param string $table The records' table.
     * @param string $langKey The key column of its language tables.
     * @param int[] $ids The records, in the order the names are given.
     *
     * @return string[]
     *
     * @since  3.0.0
     */
    private function namesOf(string $table, string $langKey, array $ids): array
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName('a.id'))
            ->from($db->quoteName($table, 'a'))
            ->whereIn($db->quoteName('a.id'), $ids);
        MultilingualHelper::addMultilingualJoinToQuery(query: $query, mainAlias: 'a', mainPrimaryColumn: 'id', langTableBase: $table, langPrimaryColumn: $langKey, fields: ['name']);
        $names = KeyedColumn::read(db: $db, query: $query, key: 'id', column: 'name');

        return array_map(
            static fn (int $id): string => trim((string) ($names[$id] ?? '')) !== '' ? htmlspecialchars((string) $names[$id], ENT_QUOTES, 'UTF-8') : '#' . $id,
            $ids,
        );
    }

    /**
     * Method to change the published state of one or more discounts.
     *
     * Extends the parent publish() to keep the price index in sync.
     *
     * Both enabling AND disabling a discount change the prices of affected items:
     *   - Enabling  a discount  -> final_price goes DOWN,  discount_amount goes UP
     *   - Disabling a discount  -> final_price goes UP,    discount_amount goes DOWN (or 0)
     * So syncByDiscount() must be called in both directions.
     *
     * Non-fatal: sync failures are logged but never block the publish operation.
     *
     * @param array $pks An array of discount primary keys.
     * @param int $value The target state: 1=publish, 0=unpublish.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    public function publish(&$pks, $value = 1)
    {
        // Let Joomla handle the actual state change in the database
        $result = parent::publish($pks, $value);

        if (!$result) {
            return false;
        }

        $priceIndexSyncService = new PriceIndexSyncService();
        $outcome = new PriceIndexSyncOutcome(products: 0, pending: false);

        foreach ($pks as $pk) {
            $pk = (int) $pk;

            if ($pk <= 0) {
                continue;
            }

            // Re-index affected items regardless of direction (enable or disable).
            // Both directions change the final_price stored in the index.
            try {
                $priceIndexSyncService->syncByDiscount($pk);
                $outcome = $outcome->with($priceIndexSyncService->outcome());
            } catch (Throwable $syncException) {
                Log::add(
                    '[DiscountModel::publish] Price index sync failed for discount ' . $pk . ': ' . ErrorText::of($syncException),
                    Log::WARNING,
                    'com_alfa',
                );
                $outcome = $outcome->with(PriceIndexSyncOutcome::left());
            }
        }

        PriceAuditStore::markStale();
        DiscountReach::forget(discountIds: array_map('intval', (array) $pks));
        $this->alfaSayRepriced(outcome: $outcome);

        return true;
    }

    /**
     * Method to delete one or more discount records.
     *
     * Extends the parent delete() to re-index the items that were affected.
     *
     * CRITICAL ORDER: must capture the scopes BEFORE the delete:
     *
     *   Step 1: For each discount, call discountScope() while the scope tables
     *           (discount_categories, discount_items etc.) still exist.
     *
     *   Step 2: the scope pivots are cascaded explicitly below
     *
     *   Step 3: syncReach() re-indexes what the scopes reach. Because the discount
     *           is now deleted, PriceCalculator will compute prices without it:
     *           final_price may rise and discount_amount may drop back to 0.
     *
     * Non-fatal: failures at any step are logged but never block the delete.
     *
     * @param array $pks An array of discount primary keys to delete.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        // ApiController::delete() hands the model a SCALAR id; only
        // parent::delete() normalises, and everything below runs before it.
        $pks = (array) $pks;

        // Permission first: the scope walk below reads every affected item, work a user who
        // may not delete discounts must not trigger.
        if (!AlfaHelper::can(section: $this->alfaEntity, action: 'delete', user: $this->getCurrentUser())) {
            // The same refusal as AlfaAdminModel::delete(): a message the controller shows, and
            // nothing reported as deleted.
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            $pks = [];

            return false;
        }

        $db = $this->getDatabase();
        $priceIndexSyncService = new PriceIndexSyncService();

        // Step 1: capture the scope of each discount BEFORE deleting, while its
        // scope tables exist: a condition naming its categories and products by id
        // (discountScope()), which still names them once the rows are gone.
        $scopes = [];

        foreach ($pks as $pk) {
            $pk = (int) $pk;

            if ($pk <= 0) {
                continue;
            }

            try {
                $scopes[] = $priceIndexSyncService->discountScope($pk);
            } catch (Throwable $collectException) {
                Log::add(
                    '[DiscountModel::delete] Could not collect affected item ids for discount ' . $pk . ': ' . ErrorText::of($collectException),
                    Log::WARNING,
                    'com_alfa',
                );
            }
        }

        // Step 2: perform the actual delete (removes discount rows + scope rows)
        $result = parent::delete($pks);

        if (!$result) {
            return false;
        }

        // MULTILINGUAL: remove the per-language rows for the deleted discounts.
        // Scope/link pivots of the deleted rows.
        foreach ([
            '#__alfa_discount_categories',
            '#__alfa_discount_manufacturers',
            '#__alfa_discount_items',
            '#__alfa_discount_excluded_items',
            '#__alfa_discount_excluded_categories',
            '#__alfa_discount_places',
            '#__alfa_discount_usergroups',
            '#__alfa_discount_users',
        ] as $pivotTable) {
            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName($pivotTable))
                    ->whereIn($db->quoteName('discount_id'), $pks),
            )->execute();
        }

        MultilingualHelper::deleteMultilingualData(
            ids:               $pks,
            primaryColumnName: 'id_discount',
            tableName:         '#__alfa_discounts',
        );

        // Step 3: re-index what the scopes reached, now that the discount is gone,
        // by the work policy (syncReach()). PriceCalculator will compute prices
        // without the deleted discount, so final_price may rise and
        // discount_amount may drop back to 0.
        $outcome = new PriceIndexSyncOutcome(products: 0, pending: false);

        if ($scopes !== []) {
            try {
                $priceIndexSyncService->syncReach(conditions: $scopes, cause: PricesChangedEvent::CAUSE_DISCOUNT, causeId: \count($pks) === 1 ? (int) reset($pks) : 0);
                $outcome = $priceIndexSyncService->outcome();
            } catch (Throwable $syncException) {
                Log::add(
                    '[DiscountModel::delete] Price index re-sync failed after deleting discounts: ' . ErrorText::of($syncException),
                    Log::WARNING,
                    'com_alfa',
                );
                $outcome = PriceIndexSyncOutcome::left();
            }
        }

        PriceAuditStore::markStale();
        DiscountReach::forget(discountIds: array_map('intval', (array) $pks));
        $this->alfaSayRepriced(outcome: $outcome);

        return true;
    }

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
        $table->modified = Factory::getDate()->toSql();
        $table->modified_by = $this->getCurrentUser()->id;

        if (empty($table->publish_up)) {
            $table->publish_up = null;
        }

        if (empty($table->publish_down)) {
            $table->publish_down = null;
        }

        parent::prepareTable($table);
    }
}
